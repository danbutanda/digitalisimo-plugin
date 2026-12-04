<?php
defined( 'ABSPATH' ) || exit;

/**
 * Fases «pack» y «verify» por tramos (T2), con el escritor de sólo añadir (`Digitalisimo_Backups_Zip_Writer`).
 *
 * «pack» tiene tres etapas, todas con su punto de control en el trabajo y sus listas en el área de trabajo:
 * 1. Inventario por carpetas: una cola de carpetas (`package.<tag>.dirs.jsonl`) que se recorre en anchura; cada carpeta
 *    se lee entera y añade sus subcarpetas a la cola y sus archivos a la lista (`package.<tag>.files.jsonl`).
 * 2. Escritura: `database.sql` y después cada archivo de la lista. Cada entrada terminada se anota con su posición, CRC,
 *    tamaños y SHA-256 (`package.<tag>.entries.jsonl`); una entrada grande puede quedar a medias entre tramos.
 * 3. Cierre: `manifest.json` (manifiesto v3, escrito por partes desde la lista de entradas, con su firma calculada a la
 *    vez), directorio central y fin de archivo con la firma en el comentario.
 * Tras una muerte, cada lista y el ZIP se truncan a su último punto de control: nada escrito antes se reescribe.
 * Si las carpetas de código cambian mientras tanto (una actualización), se empaqueta otra vez una vez y, si siguen
 * cambiando, queda un aviso visible; una entrada cuyo archivo cambia en cada tramo se copia de corrido a la segunda vuelta.
 *
 * «verify» comprueba el archivo terminado por tramos: primero su estructura con ZipArchive (CHECKCONS: cada cabecera
 * local contra el directorio central), el número de entradas, la firma y, si cabe en la memoria libre, el manifiesto
 * como lo lee la restauración (si no, lo declara); después cada entrada, leída con ZipArchive (o, si es enorme, por
 * partes desde el archivo) contra su CRC, sus tamaños y su SHA-256, y `database.sql` contra el SQL comprobado.
 */
final class Digitalisimo_Backups_Packer {
	const VERSION = 2;
	/** Valor de `packer` en el manifiesto. */
	const PACKER = 'digitalisimo-zip/1';
	const REQUIRED = array( 'wordpress/wp-config.php', 'wordpress/wp-load.php', 'wordpress/wp-settings.php', 'wordpress/wp-admin/index.php', 'wordpress/wp-includes/version.php' );
	/** Desde este tamaño una entrada se verifica por partes, retomable entre tramos (PHP 8). */
	const RAW_FROM = 268435456;
	/** Veces que una entrada a medias puede volver a empezar porque su archivo cambió; a la siguiente se copia de corrido. */
	const CHURN_MAX = 2;
	/** Otros sitios que el manifiesto y el historial nombran (se cuentan todos). */
	const SITES_LISTED = 200;
	/** Pasadas del empaquetado: si el código del sitio cambia durante la primera, se empaqueta otra vez una sola vez. */
	const PASSES = 2;
	/** Carpetas de código: si cambian durante el empaquetado, el respaldo podría llevar una versión a medias. */
	const CODE_DIRS = '#^(?:|wp-admin(?:/.*)?|wp-includes(?:/.*)?|wp-content/(?:plugins|themes|mu-plugins)(?:/.*)?)$#sD';
	/** @var array Avisos visibles de la verificación terminada (los recoge la fase «verify»). */
	private static $notices = array();
	/**
	 * @var array|null Incremental en curso (docs/BACKUPS.md, «Incrementales»): plan, índice del padre
	 * (Digitalisimo_Backups_Chain_Lookup) e inventario del punto que se escribe. Sólo vive durante un tramo de «write».
	 */
	private static $chain = null;

	/* ------------------------------------------------------------------ pack */

	public static function pack( array $job, $staging, $sql, array $database ) {
		$warnings = array();
		$previous = (array) ( $job['checkpoint']['pack'] ?? array() );
		$restarts = (int) ( $previous['resume']['restarts'] ?? $previous['restarts'] ?? 0 );
		$passes = (int) ( $previous['resume']['passes'] ?? $previous['passes'] ?? 1 );
		$reason = (string) ( $previous['resume']['reason'] ?? $previous['reason'] ?? '' );
		// Un incremental (cadena): primero el índice del padre, después lo de siempre comparando con él.
		$plan = Digitalisimo_Backups_Chain::job_incremental( $job );
		$cursor = self::resumable( $job, $staging, $plan );
		if ( ! $cursor ) {
			if ( ! empty( $previous['resume'] ) ) { $warnings[] = 'El empaquetado no se pudo retomar desde su punto de control y empezó de nuevo.'; $restarts++; }
			// Empezar de nuevo cuenta como avance (reinicia los intentos): a la tercera vez es un fallo que gasta intentos.
			if ( $restarts >= 3 ) throw new Exception( 'El empaquetado empezó de nuevo tres veces sin poder terminar' . ( '' !== $reason ? ': ' . $reason : '; revisa el registro del trabajo.' ) );
			$cursor = self::fresh( $staging, $plan );
			$cursor['restarts'] = $restarts;
			$cursor['passes'] = $passes;
			$cursor['reason'] = $reason;
		}
		$started = microtime( true );
		$cursor['scale'] = Digitalisimo_Backups_Step_Budget::scale( $job, 'pack', $cursor );
		$deadline = Digitalisimo_Backups_Step_Budget::deadline( $cursor['scale'], Digitalisimo_Backups_Step_Budget::slice_cap() );
		$units = 0;
		try {
			if ( $plan && empty( $cursor['chain']['ready'] ) ) self::chain_parent( $job, $staging, $cursor, $plan, $deadline, $units );
			$parent_ready = ! $plan || ! empty( $cursor['chain']['ready'] );
			if ( $parent_ready && 'inventory' === $cursor['stage'] && ! ( $units > 0 && Digitalisimo_Backups_Step_Budget::exhausted( $deadline, $units ) ) ) self::inventory( $staging, $cursor, $deadline, $units );
			// Con el inventario completo se sabe cuánto pesará: si no cabe con holgura, no se escribe nada (una sola vez).
			// (Un empaquetado que empezó una versión anterior, sin la marca, no se comprueba a mitad.)
			if ( $parent_ready && 'write' === $cursor['stage'] && empty( $cursor['space'] ) && array_key_exists( 'other_sites', $cursor ) ) {
				// Un incremental guarda lo nuevo y lo cambiado: se estima por lo que creció desde el punto anterior (lo que cambia
				// sin crecer no se sabe hasta compararlo; sin el tamaño del anterior, sólo el SQL).
				$parent = (int) ( $cursor['chain']['parent_bytes'] ?? -1 );
				$files = ! $plan ? (int) $cursor['bytes'] : ( $parent >= 0 ? max( 0, (int) $cursor['bytes'] - $parent ) : 0 );
				$cursor['space'] = Digitalisimo_Backups_Space::check_package( $job, (int) @filesize( $sql ), $files, isset( $cursor['other_sites'] ) && ! $cursor['other_sites'] );
				if ( 'unknown' === $cursor['space'] ) $warnings[] = Digitalisimo_Backups_Space::unknown_text();
			}
			if ( $parent_ready && 'write' === $cursor['stage'] && ! ( $units > 0 && Digitalisimo_Backups_Step_Budget::exhausted( $deadline, $units ) ) ) self::write( $staging, $sql, $cursor, $deadline, $units, $warnings, (int) ( $job['attempts']['pack'] ?? 0 ), $plan );
			if ( $parent_ready && 'finish' === $cursor['stage'] && ! ( $units > 0 && Digitalisimo_Backups_Step_Budget::exhausted( $deadline, $units ) ) ) {
				$notices = self::notices( $cursor, $database );
				$final = self::finish( $staging, $job, $database, $cursor, $notices, $plan );
				$final['last'] = Digitalisimo_Backups_Step_Budget::measure( $started, $units + 1, $cursor['scale'] );
				$final['other_sites'] = self::sites_listed( $cursor );
				$final['other_sites_count'] = (int) ( $cursor['sites_count'] ?? 0 );
				foreach ( $notices as $notice ) $warnings[] = $notice;
				return array( 'next' => 'verify', 'checkpoint' => $final, 'message' => 'ZIP escrito; verificando cada entrada…', 'warnings' => $warnings );
			}
		} catch ( Digitalisimo_Backups_Resume_Invalid $e ) {
			self::remove( $staging );
			$again = $e instanceof Digitalisimo_Backups_Tree_Changed;
			return array( 'next' => 'pack', 'checkpoint' => array( 'restarts' => $restarts + 1, 'passes' => $passes + ( $again ? 1 : 0 ), 'reason' => $e->getMessage() ), 'message' => 'Empaquetando otra vez desde el principio…', 'warnings' => array( $e->getMessage() . ' El empaquetado empieza de nuevo.' ) );
		}
		$cursor['last'] = Digitalisimo_Backups_Step_Budget::measure( $started, $units, $cursor['scale'] );
		$message = $plan && empty( $cursor['chain']['ready'] ) ? 'Preparando el inventario del punto anterior de la cadena: ' . number_format( (int) ( $cursor['chain']['records'] ?? 0 ), 0, ',', '.' ) . ' archivos…' : ( 'inventory' === $cursor['stage'] ? 'Inventariando archivos: ' . number_format( (int) $cursor['files'], 0, ',', '.' ) . ' archivos en las carpetas recorridas…' : 'Archivos incluidos: ' . number_format( (int) $cursor['done'], 0, ',', '.' ) . ' de ' . number_format( (int) $cursor['files'], 0, ',', '.' ) . '…' );
		return array( 'next' => 'pack', 'checkpoint' => array( 'resume' => $cursor ), 'message' => $message, 'warnings' => $warnings );
	}
	/** Carpetas de otros sitios que el inventario dejó fuera, con barra final (vacío si ninguna). */
	private static function sites_listed( array $cursor ) {
		return array_values( array_map( function( $relative ) { return rtrim( (string) $relative, '/' ) . '/'; }, (array) ( $cursor['sites'] ?? array() ) ) );
	}
	/** Avisos visibles del empaquetado: archivos que desaparecieron y carpetas de código que cambiaron en la última pasada. */
	private static function notices( array $cursor, array $database ) {
		$notices = array();
		$changed = (array) ( $cursor['changed'] ?? array() );
		$vanished = (array) ( $cursor['vanished'] ?? array() );
		if ( $changed ) $notices[] = array( 'notice' => 'files_changed', 'text' => 'Mientras se respaldaba cambió el código del sitio en ' . count( $changed ) . ' carpeta(s) (' . implode( ', ', array_slice( $changed, 0, 3 ) ) . ( count( $changed ) > 3 ? '…' : '' ) . '), también al empaquetar otra vez: esas carpetas pueden quedar con una versión a medias. Vuelve a respaldar cuando terminen las actualizaciones.' );
		if ( (int) ( $cursor['vanished_count'] ?? 0 ) > 0 ) $notices[] = array( 'notice' => 'files_missing', 'text' => (int) $cursor['vanished_count'] . ' archivo(s) desaparecieron entre el inventario y su copia y no están en el respaldo (' . implode( ', ', array_slice( $vanished, 0, 3 ) ) . ( (int) $cursor['vanished_count'] > 3 ? '…' : '' ) . ').' );
		return $notices;
	}

	private static function paths( $staging, $tag ) {
		$base = $staging . '/package.' . $tag;
		return array( 'zip' => $base . '.zip', 'dirs' => $base . '.dirs.jsonl', 'files' => $base . '.files.jsonl', 'entries' => $base . '.entries.jsonl', 'code' => $base . '.code.jsonl', 'parent' => $base . '.parent.jsonl', 'pidx' => $base . '.parent.idx', 'seen' => $base . '.parent.seen', 'inv' => $base . '.inv.jsonl' );
	}
	private static function resumable( array $job, $staging, $plan = null ) {
		$cursor = $job['checkpoint']['pack']['resume'] ?? null;
		if ( ! is_array( $cursor ) || self::VERSION !== (int) ( $cursor['v'] ?? 0 ) || ( $cursor['host'] ?? '' ) !== Digitalisimo_Backups_Jobs::host() ) return null;
		foreach ( array( 'tag', 'stage', 'dirs_read', 'dirs_size', 'files_size', 'code_size', 'files', 'bytes', 'config', 'files_read', 'done', 'done_bytes', 'zip_size', 'entries_size', 'entries', 'sql', 'partial', 'pending', 'required', 'started_at', 'completed_at' ) as $key ) if ( ! array_key_exists( $key, $cursor ) ) return null;
		if ( ! is_string( $cursor['tag'] ) || ! preg_match( '/^[A-Za-z0-9]{8}$/D', $cursor['tag'] ) || ! in_array( $cursor['stage'], array( 'inventory', 'write', 'finish' ), true ) ) return null;
		$paths = self::paths( $staging, $cursor['tag'] );
		foreach ( array( 'dirs' => 'dirs_size', 'files' => 'files_size', 'code' => 'code_size', 'entries' => 'entries_size', 'zip' => 'zip_size' ) as $file => $size ) {
			clearstatcache( true, $paths[ $file ] );
			if ( is_link( $paths[ $file ] ) || ! is_file( $paths[ $file ] ) || (int) filesize( $paths[ $file ] ) < (int) $cursor[ $size ] ) return null;
		}
		// Un incremental retoma con su inventario y, pasado el primer paso, con el índice del padre en el área de trabajo.
		if ( ( null !== $plan ) !== is_array( $cursor['chain'] ?? null ) ) return null;
		if ( $plan ) {
			$chain = $cursor['chain'];
			foreach ( array( 'step', 'ready', 'count', 'read', 'records', 'inv_size', 'files', 'point_bytes', 'added', 'changed', 'unchanged', 'stored' ) as $key ) if ( ! array_key_exists( $key, $chain ) ) return null;
			clearstatcache( true, $paths['inv'] );
			if ( is_link( $paths['inv'] ) || ! is_file( $paths['inv'] ) || (int) filesize( $paths['inv'] ) < (int) $chain['inv_size'] ) return null;
			if ( 'copy' !== $chain['step'] ) foreach ( array( 'parent', 'pidx', 'seen' ) as $file ) if ( is_link( $paths[ $file ] ) || ! is_file( $paths[ $file ] ) ) return null;
		}
		return $cursor;
	}
	private static function fresh( $staging, $plan = null ) {
		self::remove( $staging );
		Digitalisimo_Backups::job_files_context(); // wp-content dentro de ABSPATH y wp-config.php legible, antes de nada.
		$tag = Digitalisimo_Backups_Jobs::current_owner_tag();
		$paths = self::paths( $staging, $tag );
		$root = self::encode( '' ) . "\n";
		$lists = array( 'dirs' => $root, 'files' => '', 'code' => '', 'entries' => '', 'zip' => '' );
		if ( $plan ) $lists['inv'] = '';
		foreach ( $lists as $file => $contents ) {
			if ( false === @file_put_contents( $paths[ $file ], $contents ) ) throw new Exception( 'No se pudo preparar el empaquetado en el área de trabajo.' );
			if ( DIRECTORY_SEPARATOR === '/' ) @chmod( $paths[ $file ], 0600 );
		}
		$cursor = array( 'v' => self::VERSION, 'host' => Digitalisimo_Backups_Jobs::host(), 'tag' => $tag, 'stage' => 'inventory', 'dirs_read' => 0, 'dirs_size' => strlen( $root ), 'files_size' => 0, 'code_size' => 0, 'files' => 0, 'bytes' => 0, 'config' => false, 'files_read' => 0, 'done' => 0, 'done_bytes' => 0, 'zip_size' => 0, 'entries_size' => 0, 'entries' => 0, 'sql' => false, 'partial' => null, 'pending' => null, 'oneshot' => '', 'churn' => array(), 'vanished' => array(), 'vanished_count' => 0, 'vanished_code' => array(), 'changed' => array(), 'required' => array(), 'started_at' => '', 'completed_at' => '', 'scale' => 1.0, 'other_sites' => ! Digitalisimo_Backups_Space::include_other_sites(), 'sites' => array(), 'sites_count' => 0 );
		if ( $plan ) $cursor['chain'] = array( 'step' => 'copy', 'ready' => false, 'count' => 0, 'read' => 0, 'records' => 0, 'inv_size' => 0, 'files' => 0, 'point_bytes' => 0, 'added' => 0, 'changed' => 0, 'unchanged' => 0, 'stored' => 0 );
		return $cursor;
	}
	private static function remove( $staging ) {
		foreach ( (array) @scandir( $staging ) as $name ) {
			if ( 0 !== strpos( (string) $name, 'package.' ) ) continue;
			$path = $staging . '/' . $name;
			if ( is_link( $path ) || is_file( $path ) ) @unlink( $path );
		}
	}

	/** Etapa 1: carpetas de la cola hasta vaciarla o hasta el plazo. Una carpeta es una unidad: se lee entera. */
	private static function inventory( $staging, array &$cursor, $deadline, &$units ) {
		// Dejar fuera otros sitios o no se fija al empezar el inventario: cambiar el ajuste a mitad no lo parte en dos.
		// Un inventario que empezó una versión anterior (sin la marca) sigue como empezó: con todo.
		$context = Digitalisimo_Backups::job_files_context( array_key_exists( 'other_sites', $cursor ) ? (bool) $cursor['other_sites'] : false );
		$paths = self::paths( $staging, $cursor['tag'] );
		$dirs = self::append_handle( $paths['dirs'], $cursor['dirs_size'] );
		$files = self::append_handle( $paths['files'], $cursor['files_size'] );
		$code = self::append_handle( $paths['code'], $cursor['code_size'] );
		$reader = @fopen( $paths['dirs'], 'rb' );
		try {
			if ( ! $reader ) throw new Exception( 'No se pudo leer el inventario del área de trabajo.' );
			while ( $cursor['dirs_read'] < $cursor['dirs_size'] ) {
				if ( $units > 0 && Digitalisimo_Backups_Step_Budget::exhausted( $deadline, $units ) ) break;
				if ( 0 !== fseek( $reader, (int) $cursor['dirs_read'] ) ) throw new Digitalisimo_Backups_Resume_Invalid( 'La cola de carpetas del inventario no coincide con su punto de control.' );
				$line = fgets( $reader );
				$relative = false === $line ? null : self::decode( $line );
				if ( null === $relative ) throw new Digitalisimo_Backups_Resume_Invalid( 'La cola de carpetas del inventario está dañada.' );
				// La fecha de una carpeta de código se anota antes de leerla: si cambia hasta el final, algo se instaló o quitó.
				if ( preg_match( self::CODE_DIRS, $relative ) ) {
					$mtime = @filemtime( '' === $relative ? rtrim( $context['root'], '/' ) : $context['root'] . $relative );
					$entry = self::encode( $relative ) . "\t" . (int) $mtime . "\n";
					self::put( $code, $entry );
					$cursor['code_size'] += strlen( $entry );
				}
				$found = self::scan( $context, $relative, $dirs, $files );
				$cursor['dirs_read'] += strlen( $line );
				$cursor['dirs_size'] += $found['dirs_bytes'];
				$cursor['files_size'] += $found['files_bytes'];
				$cursor['files'] += $found['files'];
				$cursor['bytes'] += $found['bytes'];
				if ( $found['config'] ) $cursor['config'] = true;
				foreach ( $found['sites'] as $site ) {
					$cursor['sites_count'] = (int) ( $cursor['sites_count'] ?? 0 ) + 1;
					if ( count( (array) ( $cursor['sites'] ?? array() ) ) < self::SITES_LISTED ) $cursor['sites'][] = $site;
				}
				$units++;
				Digitalisimo_Backups_Jobs::progress( 40, 'Inventariando archivos: ' . $cursor['files'] . ' archivos · carpeta ' . ( '' === $relative ? '/' : $relative ) );
			}
			if ( $cursor['dirs_read'] >= $cursor['dirs_size'] ) {
				// wp-config.php fuera de ABSPATH o enlazado: se guarda su contenido y nunca se restaura encima.
				if ( ! $cursor['config'] ) {
					$line = self::encode( 'wp-config.php' ) . "\t" . self::encode( $context['config'] ) . "\n";
					self::put( $files, $line );
					$cursor['files_size'] += strlen( $line );
					$cursor['files']++;
					$cursor['bytes'] += (int) @filesize( $context['config'] );
				}
				$cursor['stage'] = 'write';
			}
			foreach ( array( $dirs, $files, $code ) as $handle ) self::sync( $handle, 'No se pudo guardar el inventario en el área de trabajo.' );
		} finally {
			if ( $reader ) fclose( $reader );
			fclose( $dirs );
			fclose( $files );
			fclose( $code );
		}
	}
	/** Lee una carpeta entera: subcarpetas a la cola, archivos a la lista. Mismas reglas que el empaquetado de un paso. */
	private static function scan( array $context, $relative, $dirs, $files ) {
		$root = $context['root'];
		$directory = '' === $relative ? rtrim( $root, '/' ) : $root . $relative;
		$prefix = '' === $relative ? '' : $relative . '/';
		$handle = @opendir( $directory );
		if ( ! $handle ) throw new Exception( 'No se pudo leer la carpeta ' . ( '' === $prefix ? '/' : $prefix ) . ' de WordPress.' );
		$found = array( 'dirs_bytes' => 0, 'files_bytes' => 0, 'files' => 0, 'bytes' => 0, 'config' => false, 'sites' => array() );
		$dir_lines = '';
		$file_lines = '';
		try {
			while ( false !== ( $name = readdir( $handle ) ) ) {
				if ( '.' === $name || '..' === $name ) continue;
				$path = $directory . '/' . $name;
				$rel = $prefix . $name;
				if ( 0 === strpos( $path . '/', $context['backup'] ) ) continue;
				if ( isset( $context['sqlite'][ $path ] ) ) continue; // database.sql es la copia lógica consistente.
				// El marcador de mantenimiento de una actualización en curso: restaurarlo dejaría el sitio fuera de servicio.
				if ( '' === $prefix && '.maintenance' === $name ) continue;
				// Otro WordPress dentro de la carpeta (su propio wp-config.php o su núcleo): fuera, y anotado para el manifiesto.
				if ( ! is_link( $path ) && is_dir( $path ) && Digitalisimo_Backups_Exclusions::other_site( $rel, (array) ( $context['exclusions'] ?? array() ) ) ) {
					$found['sites'][] = $rel;
					continue;
				}
				// B8: otros plugins de respaldo, la caché de páginas y los registros (declarados en el manifiesto, `excluded`).
				if ( Digitalisimo_Backups_Exclusions::excluded( $rel, is_dir( $path ), (array) ( $context['exclusions'] ?? array() ) ) ) continue;
				if ( is_link( $path ) ) {
					// wp-config.php enlazado (archivos compartidos de un despliegue): se guarda su contenido al final del inventario.
					if ( $root . 'wp-config.php' === $path ) continue;
					throw new Digitalisimo_Backups_Permanent_Error( 'El respaldo completo no puede omitir el enlace simbólico ' . $path . ' (apunta a ' . ( realpath( $path ) ?: (string) @readlink( $path ) ) . '). Sustitúyelo por el archivo o la carpeta real para respaldar la instalación completa.' );
				}
				$is_dir = is_dir( $path );
				if ( ! $is_dir && ! is_file( $path ) ) continue;
				if ( ! preg_match( '//u', $rel ) ) throw new Digitalisimo_Backups_Permanent_Error( 'El nombre de ' . self::shown( $rel ) . ' no es UTF-8 válido y no puede figurar en el manifiesto; renómbralo para respaldar la instalación completa.' );
				if ( $is_dir ) {
					$dir_lines .= self::encode( $rel ) . "\n";
				} else {
					$file_lines .= self::encode( $rel ) . "\n";
					$found['files']++;
					$found['bytes'] += (int) @filesize( $path );
					if ( 'wp-config.php' === $rel ) $found['config'] = true;
				}
				if ( strlen( $dir_lines ) + strlen( $file_lines ) >= 1048576 ) self::flush_lines( $dirs, $files, $dir_lines, $file_lines, $found );
			}
		} finally {
			closedir( $handle );
		}
		self::flush_lines( $dirs, $files, $dir_lines, $file_lines, $found );
		return $found;
	}
	private static function flush_lines( $dirs, $files, &$dir_lines, &$file_lines, array &$found ) {
		if ( '' !== $dir_lines ) { self::put( $dirs, $dir_lines ); $found['dirs_bytes'] += strlen( $dir_lines ); }
		if ( '' !== $file_lines ) { self::put( $files, $file_lines ); $found['files_bytes'] += strlen( $file_lines ); }
		$dir_lines = '';
		$file_lines = '';
	}

	/**
	 * Etapa 2: `database.sql` y los archivos de la lista, con la entrada a medias que dejó el tramo anterior. Al terminar
	 * la lista se comprueba que ninguna carpeta de código cambió mientras tanto (una actualización a mitad): si cambió en
	 * la primera pasada, el empaquetado empieza de nuevo.
	 */
	private static function write( $staging, $sql, array &$cursor, $deadline, &$units, array &$warnings, $attempts, $plan = null ) {
		$context = Digitalisimo_Backups::job_files_context();
		$paths = self::paths( $staging, $cursor['tag'] );

		$partial = $cursor['partial'];
		$committed = (int) $cursor['zip_size'];
		$decided = false;
		if ( is_array( $partial ) && ! self::same_source( $partial ) ) {
			// El archivo de la entrada a medias cambió: se vuelve a escribir desde su cabecera. Si ya pasó varias veces
			// (un registro al que escribe cada petición), se copiará de corrido, sin partirlo, en el tramo siguiente.
			$committed = (int) $partial['o'];
			$name = (string) $partial['n'];
			$cursor['churn'][ $name ] = (int) ( $cursor['churn'][ $name ] ?? 0 ) + 1;
			$cursor['pending'] = array( $name, (string) $partial['src'] );
			if ( $cursor['churn'][ $name ] >= self::CHURN_MAX ) {
				$cursor['oneshot'] = $name;
				$decided = true; // Se guarda antes de leerlo: si la petición muere copiándolo, el tramo siguiente lo sabe.
			}
			$cursor['partial'] = $partial = null;
		}
		$zip = null;
		$entries = null;
		$list = null;
		$chunks = 0;
		try {
			// Incremental: el índice del padre y el inventario del punto, abiertos para este tramo.
			if ( $plan ) {
				$lookup = new Digitalisimo_Backups_Chain_Lookup( $paths['parent'], $paths['pidx'], $paths['seen'], (int) $cursor['chain']['count'] );
				self::$chain = array( 'plan' => $plan, 'lookup' => $lookup, 'inv' => null );
				self::$chain['inv'] = self::append_handle( $paths['inv'], (int) $cursor['chain']['inv_size'] );
			}
			$zip = new Digitalisimo_Backups_Zip_Writer( $paths['zip'], $committed );
			$entries = self::append_handle( $paths['entries'], $cursor['entries_size'] );
			$list = @fopen( $paths['files'], 'rb' );
			if ( ! $list ) throw new Exception( 'No se pudo leer la lista de archivos del área de trabajo.' );
			if ( is_array( $partial ) ) {
				$cursor['partial'] = null;
				$zip->resume( $partial );
				if ( self::stream( $zip, self::source_of( $partial ), (int) $partial['read'], $partial['id'], $cursor, $deadline, $chunks, false ) ) self::entry_done( $entries, $zip->finish(), $cursor, $units, $zip );
			}
			if ( is_array( $cursor['pending'] ) && ! $cursor['partial'] && ! $decided ) {
				list( $name, $encoded ) = $cursor['pending'];
				$oneshot = $name === (string) ( $cursor['oneshot'] ?? '' );
				// Dos peticiones murieron copiándolo de corrido: partido no termina nunca y entero no da tiempo.
				if ( $oneshot && $attempts >= 2 ) throw new Digitalisimo_Backups_Permanent_Error( 'El archivo ' . ( 0 === strpos( $name, 'wordpress/' ) ? substr( $name, 10 ) : $name ) . ' cambia mientras se respalda y no cabe en una petición de este servidor: partido no termina nunca y de corrido no da tiempo. Vacíalo o rótalo (si es un registro) o respalda con WP-CLI o con el cron del sistema.' );
				$cursor['pending'] = null;
				self::add( $zip, $entries, $name, self::decode_source( $encoded ), $cursor, $deadline, $units, $chunks, $oneshot );
				if ( $oneshot && ! $cursor['partial'] ) $cursor['oneshot'] = '';
			}
			if ( ! $decided && ! $cursor['sql'] && ! $cursor['partial'] ) {
				$cursor['sql'] = true;
				self::add( $zip, $entries, 'database.sql', $sql, $cursor, $deadline, $units, $chunks, false );
			}
			while ( ! $decided && ! $cursor['partial'] && $cursor['files_read'] < $cursor['files_size'] ) {
				if ( $units > 0 && Digitalisimo_Backups_Step_Budget::exhausted( $deadline, $units ) ) break;
				if ( 0 !== fseek( $list, (int) $cursor['files_read'] ) ) throw new Digitalisimo_Backups_Resume_Invalid( 'La lista de archivos no coincide con su punto de control.' );
				$line = fgets( $list );
				if ( false === $line || "\n" !== substr( $line, -1 ) ) throw new Digitalisimo_Backups_Resume_Invalid( 'La lista de archivos del inventario está dañada.' );
				$cursor['files_read'] += strlen( $line );
				if ( '' === $cursor['started_at'] ) $cursor['started_at'] = gmdate( 'c' );
				$fields = explode( "\t", rtrim( $line, "\n" ) );
				$relative = self::decode( $fields[0] );
				$source = isset( $fields[1] ) ? self::decode( $fields[1] ) : ( null === $relative ? null : $context['root'] . $relative );
				if ( null === $relative || null === $source ) throw new Digitalisimo_Backups_Resume_Invalid( 'La lista de archivos del inventario está dañada.' );
				// Incremental: un archivo igual al del padre (tamaño y SHA-256) no se copia; el inventario lo hereda.
				if ( self::$chain && self::inherit( 'wordpress/' . $relative, $source, $cursor ) ) {
					$units++;
					continue;
				}
				self::add( $zip, $entries, 'wordpress/' . $relative, $source, $cursor, $deadline, $units, $chunks, false );
				Digitalisimo_Backups_Jobs::progress( 40 + (int) floor( 38 * min( 1, $cursor['done_bytes'] / max( 1, $cursor['bytes'] ) ) ), 'Archivos incluidos: ' . $cursor['done'] . ' de ' . $cursor['files'] . ' · último: ' . $relative );
			}
			if ( ! $decided && ! $cursor['partial'] && ! is_array( $cursor['pending'] ) && $cursor['files_read'] >= $cursor['files_size'] ) {
				foreach ( self::REQUIRED as $required ) if ( ! in_array( $required, (array) $cursor['required'], true ) ) throw new Exception( 'Falta el archivo obligatorio ' . $required . ' en el respaldo.' );
				$cursor['changed'] = self::changed_code( $paths['code'], (int) $cursor['code_size'], $context, (array) $cursor['vanished_code'] );
				if ( $cursor['changed'] && (int) ( $cursor['passes'] ?? 1 ) < self::PASSES ) throw new Digitalisimo_Backups_Tree_Changed( 'El código del sitio cambió mientras se empaquetaba (' . implode( ', ', array_slice( $cursor['changed'], 0, 3 ) ) . '), quizá por una actualización: se empaqueta otra vez para que el respaldo no lleve una versión a medias.' );
				$cursor['completed_at'] = gmdate( 'c' );
				$cursor['stage'] = 'finish';
			}
			self::sync( $entries, 'No se pudo guardar la lista de entradas del ZIP.' );
			if ( self::$chain ) {
				self::sync( self::$chain['inv'], 'No se pudo guardar el inventario del punto.' );
				self::$chain['lookup']->sync();
				$inventory = ftell( self::$chain['inv'] );
				if ( false === $inventory ) throw new Exception( 'No se pudo medir el inventario del punto.' );
				$cursor['chain']['inv_size'] = (int) $inventory;
			}
			$cursor['zip_size'] = $zip->commit();
			$position = ftell( $entries );
			if ( false === $position ) throw new Exception( 'No se pudo medir la lista de entradas del ZIP.' );
			$cursor['entries_size'] = (int) $position;
		} finally {
			if ( $list ) fclose( $list );
			if ( $entries ) fclose( $entries );
			if ( $zip ) $zip->close();
			if ( self::$chain ) {
				self::$chain['lookup']->close();
				if ( is_resource( self::$chain['inv'] ) ) fclose( self::$chain['inv'] );
				self::$chain = null;
			}
		}
	}
	/** Carpetas de código cuya fecha cambió desde que se inventariaron, o con archivos que desaparecieron. */
	private static function changed_code( $path, $size, array $context, array $vanished ) {
		$changed = array_values( array_unique( array_map( 'strval', $vanished ) ) );
		foreach ( self::lines( $path, $size ) as $line ) {
			$fields = explode( "\t", $line );
			$relative = self::decode( $fields[0] );
			if ( null === $relative || ! isset( $fields[1] ) ) continue;
			$directory = '' === $relative ? rtrim( $context['root'], '/' ) : $context['root'] . $relative;
			clearstatcache( true, $directory );
			$mtime = @filemtime( $directory );
			if ( false === $mtime || (int) $mtime !== (int) $fields[1] ) $changed[] = '' === $relative ? '/' : $relative;
			if ( count( $changed ) >= 50 ) break;
		}
		return array_values( array_unique( $changed ) );
	}
	/**
	 * Añade un archivo completo o lo deja a medias (con `$oneshot`, de corrido aunque venza el plazo). Uno que desapareció
	 * tras el inventario se anota: los de carpetas de código cuentan como un cambio del código; todos salen en un aviso.
	 */
	private static function add( $zip, $entries, $name, $source, array &$cursor, $deadline, &$units, &$chunks, $oneshot ) {
		clearstatcache( true, $source );
		if ( is_link( $source ) && ! ( 'wordpress/wp-config.php' === $name ) ) throw new Digitalisimo_Backups_Permanent_Error( 'El respaldo completo no puede omitir el enlace simbólico ' . $source . ' (apunta a ' . ( realpath( $source ) ?: (string) @readlink( $source ) ) . '). Sustitúyelo por el archivo o la carpeta real para respaldar la instalación completa.' );
		if ( ! file_exists( $source ) && 'database.sql' !== $name ) {
			$relative = substr( $name, 10 );
			$cursor['vanished_count'] = (int) ( $cursor['vanished_count'] ?? 0 ) + 1;
			if ( count( (array) $cursor['vanished'] ) < 20 ) $cursor['vanished'][] = $relative;
			$folder = dirname( $relative );
			if ( preg_match( self::CODE_DIRS, '.' === $folder ? '' : $folder ) && count( (array) $cursor['vanished_code'] ) < 20 ) $cursor['vanished_code'][] = '.' === $folder ? '/' : $folder;
			$units++;
			return;
		}
		$stat = @stat( $source );
		if ( ! is_array( $stat ) || ! is_file( $source ) || ! is_readable( $source ) ) throw new Exception( 'No se pudo agregar el archivo ' . $name . ' al respaldo.' );
		$method = Digitalisimo_Backups_Zip_Writer::method_for( $name, (int) $stat['size'] );
		// Incremental: uno grande del mismo tamaño que en el padre se copia sin comprimir (si resulta igual, se retira).
		if ( self::$chain && (int) $stat['size'] >= Digitalisimo_Backups_Chain::HASH_FIRST_MAX ) {
			$parent = self::$chain['lookup']->find( $name );
			if ( $parent && (int) $parent['s'] === (int) $stat['size'] ) $method = 0;
		}
		$zip->begin( $name, (int) $stat['mtime'], (int) $stat['mode'], (int) $stat['size'], $method );
		$identity = self::identity( $stat );
		if ( self::stream( $zip, $source, 0, $identity, $cursor, $deadline, $chunks, $oneshot ) ) self::entry_done( $entries, $zip->finish(), $cursor, $units, $zip );
	}
	/**
	 * Copia el archivo a la entrada abierta desde `$offset`. Devuelve true al terminarlo; si vence el plazo antes, deja
	 * la entrada suspendida en el punto de control y devuelve false. Con `$oneshot` no se suspende nunca.
	 */
	private static function stream( $zip, $source, $offset, array $identity, array &$cursor, $deadline, &$chunks, $oneshot ) {
		$handle = @fopen( $source, 'rb' );
		if ( ! $handle ) throw new Exception( 'No se pudo agregar el archivo ' . basename( $source ) . ' al respaldo.' );
		$size = function_exists( 'apply_filters' ) ? (int) apply_filters( 'digitalisimo_backups_zip_chunk', Digitalisimo_Backups_Zip_Writer::CHUNK ) : Digitalisimo_Backups_Zip_Writer::CHUNK;
		$size = max( 1, $size );
		$cap = Digitalisimo_Backups_Step_Budget::units();
		if ( $oneshot ) Digitalisimo_Backups_Jobs::progress( 40, 'Copiando de corrido ' . basename( $source ) . ' (cambió entre tramos)…', true );
		try {
			if ( $offset > 0 && 0 !== fseek( $handle, $offset ) ) throw new Exception( 'No se pudo retomar la lectura de ' . basename( $source ) . '.' );
			while ( true ) {
				$chunk = fread( $handle, $size );
				if ( false === $chunk ) throw new Exception( 'No se pudo leer ' . basename( $source ) . ' para el respaldo.' );
				if ( '' === $chunk ) {
					if ( feof( $handle ) ) return true;
					throw new Exception( 'No se pudo leer ' . basename( $source ) . ' para el respaldo.' );
				}
				$zip->data( $chunk );
				$chunks++;
				$cursor['done_bytes'] += strlen( $chunk );
				if ( feof( $handle ) ) return true;
				if ( ! $oneshot && ( microtime( true ) >= $deadline || ( $cap && $chunks >= $cap ) || Digitalisimo_Backups_Step_Budget::memory_headroom() <= 0 ) ) {
					// Queda archivo: si lo que falta es sólo el final (EOF sin leer), termina igual.
					$probe = fread( $handle, 1 );
					if ( '' === $probe && feof( $handle ) ) return true;
					if ( false === $probe ) throw new Exception( 'No se pudo leer ' . basename( $source ) . ' para el respaldo.' );
					$cursor['done_bytes'] += 1;
					$state = $zip->suspend( $probe );
					// La ruta va en base64: el estado del trabajo es JSON y una ruta que no es UTF-8 se estropearía.
					$state['src'] = base64_encode( $source );
					$state['read'] = (int) $state['raw'];
					$state['id'] = $identity;
					$cursor['partial'] = $state;
					return false;
				}
				Digitalisimo_Backups_Jobs::progress( 40 + (int) floor( 38 * min( 1, $cursor['done_bytes'] / max( 1, $cursor['bytes'] ) ) ), 'Copiando ' . basename( $source ) . ': ' . self::bytes( (int) $zip->entry_read() ) );
			}
		} finally {
			fclose( $handle );
		}
	}
	private static function entry_done( $entries, array $record, array &$cursor, &$units, $zip = null ) {
		if ( self::$chain && 'database.sql' !== $record['n'] ) {
			$parent = self::$chain['lookup']->find( $record['n'] );
			if ( $parent ) self::$chain['lookup']->seen( (int) $parent['r'] );
			// Igual que en el padre (un archivo grande, o uno que cambió de fecha pero no de contenido): sale del ZIP.
			if ( $parent && $zip && (int) $parent['s'] === (int) $record['s'] && hash_equals( (string) $parent['h'], (string) $record['h'] ) ) {
				$zip->drop( $record );
				self::chain_line( $cursor, $record['n'], (int) $record['s'], (string) $record['h'], (int) $parent['l'], 'unchanged' );
				$cursor['done']++;
				if ( in_array( $record['n'], self::REQUIRED, true ) && ! in_array( $record['n'], (array) $cursor['required'], true ) ) $cursor['required'][] = $record['n'];
				$units++;
				return;
			}
			self::chain_line( $cursor, $record['n'], (int) $record['s'], (string) $record['h'], (int) self::$chain['plan']['sequence'], $parent ? 'changed' : 'added' );
			$cursor['chain']['stored'] += (int) $record['z'];
		}
		self::put( $entries, wp_json_encode( $record ) . "\n" );
		$cursor['entries']++;
		if ( 'database.sql' !== $record['n'] ) $cursor['done']++;
		if ( in_array( $record['n'], self::REQUIRED, true ) && ! in_array( $record['n'], (array) $cursor['required'], true ) ) $cursor['required'][] = $record['n'];
		$units++;
	}
	/* ------------------------------------------------------------------ incremental (cadena) */

	/**
	 * Primer paso de un incremental: el índice lateral del padre (descifrado si la cadena se cifra) al área de trabajo y
	 * su tabla de búsqueda en disco, por tramos. Si el padre ya no sirve (su índice falta o cambió), el trabajo vuelve a
	 * «preflight», que empezará una cadena nueva con un completo.
	 */
	private static function chain_parent( array $job, $staging, array &$cursor, array $plan, $deadline, &$units ) {
		$paths = self::paths( $staging, $cursor['tag'] );
		$state = &$cursor['chain'];
		if ( 'copy' === $state['step'] ) {
			Digitalisimo_Backups_Jobs::progress( 40, 'Abriendo el inventario del punto anterior de la cadena…', true );
			$security = Digitalisimo_Backups::job_security_plan( (array) $job['spec'] );
			try {
				$header = Digitalisimo_Backups_Chain::open_index( Digitalisimo_Backups::storage_directory(), $plan, $security, $paths['parent'] );
			} catch ( Exception $e ) {
				throw new Digitalisimo_Backups_Checkpoint_Invalid( 'El punto anterior de la cadena ya no sirve de base (' . $e->getMessage() . '): el trabajo vuelve a empezar y hará un respaldo completo.', 'preflight' );
			} finally {
				if ( ! empty( $security['root'] ) ) Digitalisimo_Backups_Sodium::memzero( $security['root'] );
			}
			Digitalisimo_Backups_Chain_Lookup::create( $paths['pidx'], $paths['seen'], (int) $header['files'] );
			$state['count'] = (int) $header['files'];
			$state['read'] = (int) $header['header_size'];
			// Lo que pesaba el punto anterior: la comprobación de espacio de un incremental cuenta lo que creció.
			$state['parent_bytes'] = is_numeric( $header['bytes'] ?? null ) ? (int) $header['bytes'] : -1;
			$state['records'] = 0;
			$state['step'] = 'index';
			$units++;
			if ( Digitalisimo_Backups_Step_Budget::exhausted( $deadline, $units ) ) return;
		}
		if ( 'index' !== $state['step'] ) return;
		$per_unit = max( 1, function_exists( 'apply_filters' ) ? (int) apply_filters( 'digitalisimo_backups_chain_index_batch', 1000 ) : 1000 );
		$lookup = new Digitalisimo_Backups_Chain_Lookup( $paths['parent'], $paths['pidx'], $paths['seen'], (int) $state['count'] );
		try {
			$batch = 0;
			foreach ( Digitalisimo_Backups_Chain::records( $paths['parent'], (int) $state['read'] ) as $row ) {
				list( , $record, $at, $next ) = $row;
				if ( ! Digitalisimo_Backups_Chain::valid_inventory_line( $record, (int) $plan['sequence'] - 1 ) || ! empty( $record['x'] ) || (int) $state['records'] >= (int) $state['count'] ) throw new Digitalisimo_Backups_Checkpoint_Invalid( 'El inventario del punto anterior de la cadena está dañado: el trabajo vuelve a empezar y hará un respaldo completo.', 'preflight' );
				$lookup->insert( $record['n'], $at, (int) $state['records'] );
				$state['records']++;
				$state['read'] = $next;
				if ( ++$batch >= $per_unit ) {
					$batch = 0;
					$units++;
					if ( Digitalisimo_Backups_Step_Budget::exhausted( $deadline, $units ) ) return;
				}
			}
			if ( (int) $state['records'] !== (int) $state['count'] ) throw new Digitalisimo_Backups_Checkpoint_Invalid( 'El inventario del punto anterior de la cadena está incompleto: el trabajo vuelve a empezar y hará un respaldo completo.', 'preflight' );
			$state['step'] = 'ready';
			$state['ready'] = true;
			$units++;
		} catch ( Digitalisimo_Backups_Checkpoint_Invalid $e ) {
			throw $e;
		} catch ( Exception $e ) {
			throw new Digitalisimo_Backups_Checkpoint_Invalid( 'El inventario del punto anterior de la cadena no se pudo leer (' . $e->getMessage() . '): el trabajo vuelve a empezar y hará un respaldo completo.', 'preflight' );
		} finally {
			$lookup->sync();
			$lookup->close();
		}
	}
	/**
	 * Un archivo del mismo tamaño que en el padre (y de menos de HASH_FIRST_MAX) se compara por su SHA-256 antes de
	 * copiarlo: si es el mismo, el inventario del punto lo hereda del eslabón que guarda sus bytes y no entra en el ZIP.
	 * Si no se puede decidir aquí (no es un archivo normal, desapareció, es grande), lo decide la copia de siempre.
	 */
	private static function inherit( $name, $source, array &$cursor ) {
		clearstatcache( true, $source );
		if ( is_link( $source ) || ! is_file( $source ) || ! is_readable( $source ) ) return false;
		$size = @filesize( $source );
		if ( false === $size || (int) $size >= Digitalisimo_Backups_Chain::HASH_FIRST_MAX ) return false;
		$parent = self::$chain['lookup']->find( $name );
		if ( ! $parent || (int) $parent['s'] !== (int) $size ) return false;
		$hash = @hash_file( 'sha256', $source );
		if ( false === $hash || ! hash_equals( (string) $parent['h'], $hash ) ) return false;
		self::$chain['lookup']->seen( (int) $parent['r'] );
		self::chain_line( $cursor, $name, (int) $size, $hash, (int) $parent['l'], 'unchanged' );
		if ( '' === $cursor['started_at'] ) $cursor['started_at'] = gmdate( 'c' );
		$cursor['done']++;
		$cursor['done_bytes'] += (int) $size;
		if ( in_array( $name, self::REQUIRED, true ) && ! in_array( $name, (array) $cursor['required'], true ) ) $cursor['required'][] = $name;
		return true;
	}
	/** Una línea del inventario del punto (archivo, tamaño, SHA-256 y eslabón que guarda sus bytes) y sus recuentos. */
	private static function chain_line( array &$cursor, $name, $size, $hash, $link, $kind ) {
		$json = json_encode( array( 'n' => (string) $name, 's' => (int) $size, 'h' => (string) $hash, 'l' => (int) $link ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $json ) ) throw new Digitalisimo_Backups_Permanent_Error( 'El nombre de ' . self::shown( $name ) . ' no es UTF-8 válido y no puede figurar en el inventario.' );
		self::put( self::$chain['inv'], $json . "\n" );
		$cursor['chain']['files']++;
		$cursor['chain']['point_bytes'] += (int) $size;
		$cursor['chain'][ $kind ]++;
	}
	/**
	 * Al cerrar un incremental: la entrada `inventory.jsonl` con el inventario completo del punto y, detrás, los borrados
	 * desde el padre (los registros del padre que ningún archivo del punto marcó). Devuelve su registro y el recuento.
	 */
	private static function chain_inventory( $zip, array $paths, array $cursor ) {
		$chain = $cursor['chain'];
		$zip->begin( Digitalisimo_Backups_Chain::INVENTORY, time(), 0644, (int) $chain['inv_size'] + (int) @filesize( $paths['parent'] ), function_exists( 'deflate_init' ) ? 8 : 0 );
		$handle = @fopen( $paths['inv'], 'rb' );
		if ( ! $handle ) throw new Exception( 'No se pudo leer el inventario del punto.' );
		try {
			$left = (int) $chain['inv_size'];
			while ( $left > 0 ) {
				$bytes = fread( $handle, (int) min( 1048576, $left ) );
				if ( false === $bytes || '' === $bytes ) throw new Digitalisimo_Backups_Resume_Invalid( 'El inventario del punto es más corto que su punto de control.' );
				$left -= strlen( $bytes );
				$zip->data( $bytes );
			}
		} finally {
			fclose( $handle );
		}
		$deleted = 0;
		$sample = array();
		$lookup = new Digitalisimo_Backups_Chain_Lookup( $paths['parent'], $paths['pidx'], $paths['seen'], (int) $chain['count'] );
		try {
			// Los borrados salen del inventario confirmado, no de las marcas de los tramos: uno que murió pudo marcar un
			// archivo que después desapareció antes del reintento.
			$lookup->reset_seen( (int) $chain['count'] );
			if ( (int) $chain['inv_size'] > 0 ) foreach ( Digitalisimo_Backups_Chain::records( $paths['inv'], 0, (int) $chain['inv_size'] ) as $row ) {
				$found = $lookup->find( (string) ( $row[1]['n'] ?? '' ) );
				if ( $found ) $lookup->seen( (int) $found['r'] );
			}
			$number = 0;
			$buffer = '';
			foreach ( Digitalisimo_Backups_Chain::records( $paths['parent'], self::chain_header_size( $paths['parent'] ) ) as $row ) {
				list( , $record ) = $row;
				if ( ! $lookup->was_seen( $number ) ) {
					$buffer .= json_encode( array( 'n' => (string) $record['n'], 'x' => 1 ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
					$deleted++;
					if ( count( $sample ) < 20 ) $sample[] = substr( (string) $record['n'], 10 );
					if ( strlen( $buffer ) >= 262144 ) { $zip->data( $buffer ); $buffer = ''; }
				}
				$number++;
			}
			if ( '' !== $buffer ) $zip->data( $buffer );
		} finally {
			$lookup->close();
		}
		return array( $zip->finish(), $deleted, $sample );
	}
	/** Bytes de la línea de cabecera del índice del padre (lo que hay antes del primer registro). */
	private static function chain_header_size( $path ) {
		$handle = @fopen( $path, 'rb' );
		$line = $handle ? fgets( $handle ) : false;
		if ( $handle ) fclose( $handle );
		if ( false === $line ) throw new Digitalisimo_Backups_Resume_Invalid( 'Falta el inventario del punto anterior en el área de trabajo.' );
		return strlen( $line );
	}

	/** Identidad de un archivo: tamaño, fechas de modificación y de cambio, e inodo. */
	private static function identity( array $stat ) { return array( 'size' => (int) $stat['size'], 'mtime' => (int) $stat['mtime'], 'ctime' => (int) $stat['ctime'], 'ino' => (int) $stat['ino'] ); }
	private static function source_of( array $partial ) { return self::decode_source( (string) ( $partial['src'] ?? '' ) ); }
	private static function decode_source( $encoded ) { $source = base64_decode( (string) $encoded, true ); return false === $source ? '' : $source; }
	/** El archivo de una entrada a medias sigue siendo el mismo que cuando empezó. */
	private static function same_source( array $partial ) {
		$source = self::source_of( $partial );
		clearstatcache( true, $source );
		$stat = '' === $source || is_link( $source ) ? false : @stat( $source );
		if ( ! is_array( $stat ) ) return false;
		foreach ( self::identity( $stat ) as $key => $value ) if ( (int) ( $partial['id'][ $key ] ?? -1 ) !== $value ) return false;
		return true;
	}

	/** Etapa 3: manifiesto, directorio central y fin de archivo. Si muere, se repite entera desde el final de las entradas. */
	private static function finish( $staging, array $job, array $database, array &$cursor, array $notices = array(), $chain = null ) {
		global $wpdb;
		$paths = self::paths( $staging, $cursor['tag'] );
		$plan = Digitalisimo_Backups::job_security_plan( (array) ( $job['spec'] ?? array() ) );
		$zip = null;
		try {
			$zip = new Digitalisimo_Backups_Zip_Writer( $paths['zip'], (int) $cursor['zip_size'] );
			$entries = self::append_handle( $paths['entries'], $cursor['entries_size'] );
			// Incremental: el inventario completo del punto (y los borrados) es una entrada más, cubierta por el manifiesto.
			$chain_stats = null;
			$sample = array();
			if ( $chain ) {
				try {
					list( $inventory, $deleted, $sample ) = self::chain_inventory( $zip, $paths, $cursor );
					self::put( $entries, wp_json_encode( $inventory ) . "\n" );
					if ( ! fflush( $entries ) ) throw new Exception( 'No se pudo guardar la lista de entradas del ZIP.' );
				} finally {
					fclose( $entries );
				}
				$chain_stats = array( 'files' => (int) $cursor['chain']['files'], 'bytes' => (int) $cursor['chain']['point_bytes'], 'added' => (int) $cursor['chain']['added'], 'changed' => (int) $cursor['chain']['changed'], 'unchanged' => (int) $cursor['chain']['unchanged'], 'deleted' => (int) $deleted );
				clearstatcache( true, $paths['entries'] );
				$entries_size = (int) filesize( $paths['entries'] );
			} else {
				fclose( $entries );
				$entries_size = (int) $cursor['entries_size'];
			}
			$totals = array( 'count' => 0, 'bytes' => 0, 'database' => 0 );
			foreach ( self::records( $paths['entries'], $entries_size ) as $record ) {
				$totals['count']++;
				$totals['bytes'] += (int) $record['s'];
				if ( 'database.sql' === $record['n'] ) $totals['database'] = (int) $record['s'];
			}
			if ( $totals['count'] !== (int) $cursor['entries'] + ( $chain ? 1 : 0 ) ) throw new Digitalisimo_Backups_Resume_Invalid( 'La lista de entradas del ZIP no coincide con su punto de control.' );
			$backup_id = wp_generate_uuid4();
			$head = array(
				'format' => 'digitalisimo-backup/v3',
				'backup_format_version' => 3,
				'backup_id' => $backup_id,
				'scope' => 'installation',
				'type' => $chain ? 'incremental' : 'full',
				'created_at' => (string) $database['at'],
				'completed_at' => gmdate( 'c' ),
				'home_url' => home_url(),
				'site_url' => site_url(),
				'wordpress_version' => get_bloginfo( 'version' ),
				'php_version' => PHP_VERSION,
				'database_version' => method_exists( $wpdb, 'db_version' ) ? $wpdb->db_version() : '',
				'database_name' => DB_NAME,
				'database_size' => $totals['database'],
				'database_consistency' => (string) $database['mode'],
				'table_prefix' => $wpdb->base_prefix,
				// Direcciones, rutas del servidor y red del origen (1.0.63): con ellas se restaura en otro dominio o servidor.
				'origin' => Digitalisimo_Backups_Relocate::describe( false ),
				// La identidad de esta instalación (revisión A3 de 1.0.79): firmada con el manifiesto, dice si el respaldo es de
				// este mismo sitio aunque vuelva subido o sin su fila (Digitalisimo_Backups::restore_identity()).
				'installation' => Digitalisimo_Backups::manifest_installation(),
				'database_tables' => (array) $database['tables'],
				'multisite' => is_multisite(),
				'file_count' => $totals['count'] - 1,
				'uncompressed_size' => $totals['bytes'],
				'checksum_algorithm' => 'sha256',
				'plugin_version' => DIGITALISIMO_BACKUPS_VERSION,
				'excluded_secrets' => array( 'options:' . Digitalisimo_Backups_Keys::SECRET_PREFIX . '*', 'sitemeta:' . Digitalisimo_Backups_Keys::SECRET_PREFIX . '*' ),
			);
			$tail = array(
				'job_id' => (string) ( $job['id'] ?? '' ),
				'packer' => self::PACKER,
				'database_snapshot_at' => (string) $database['at'],
				'files_started_at' => (string) $cursor['started_at'],
				'files_completed_at' => (string) $cursor['completed_at'],
			);
			// La base de datos (Digitalisimo_Backups_Db_Compat): sus vistas (van al final del SQL), lo que no viaja
			// (disparadores, rutinas, eventos) y el servidor de origen. Las versiones anteriores lo ignoran.
			if ( ! empty( $database['views'] ) ) $tail['database_views'] = array_values( array_map( 'strval', (array) $database['views'] ) );
			if ( ! empty( $database['objects'] ) ) $tail['database_objects'] = (array) $database['objects'];
			if ( '' !== (string) ( $database['server'] ?? '' ) ) $tail['database_server'] = (string) $database['server'];
			// Lo que faltó o cambió durante el empaquetado queda también en el manifiesto (las versiones anteriores lo ignoran).
			if ( $notices ) $tail['notices'] = array_values( array_map( function( $notice ) { return (string) $notice['text']; }, $notices ) );
			// Exclusiones por defecto (B8): lo que el respaldo no lleva a propósito; la restauración nunca lo retira.
			$excluded = Digitalisimo_Backups_Exclusions::declared( (array) ( Digitalisimo_Backups::job_files_context()['exclusions'] ?? array() ) );
			if ( $excluded ) $tail['excluded'] = $excluded;
			// Otros sitios dentro de la carpeta que el respaldo dejó fuera: la restauración nunca los toca.
			if ( self::sites_listed( $cursor ) ) $tail['other_sites'] = array( 'count' => (int) $cursor['sites_count'], 'folders' => self::sites_listed( $cursor ) );
			// Incremental: su cadena (todos los antecesores por el SHA-256 de su manifiesto) y qué trae este eslabón.
			if ( $chain ) {
				$tail['chain'] = array(
					'version' => Digitalisimo_Backups_Chain::VERSION,
					'id' => (string) $chain['id'],
					'sequence' => (int) $chain['sequence'],
					'links' => array_values( (array) $chain['links'] ),
					'inventory' => array( 'entry' => Digitalisimo_Backups_Chain::INVENTORY, 'files' => $chain_stats['files'], 'bytes' => $chain_stats['bytes'], 'deleted' => $chain_stats['deleted'] ),
					'stats' => array( 'added' => $chain_stats['added'], 'changed' => $chain_stats['changed'], 'unchanged' => $chain_stats['unchanged'], 'deleted' => $chain_stats['deleted'], 'deleted_sample' => $sample ),
				);
			}
			if ( $plan['root'] ) $tail['auth'] = Digitalisimo_Backups_Manifest_Auth::block( $plan['descriptor'], $plan['encrypt'] );
			$mac = null;
			$key_id = '';
			if ( $plan['root'] ) {
				$key_id = Digitalisimo_Backups_Keys::key_id( $plan['root'] );
				$mac = hash_init( 'sha512', HASH_HMAC, Digitalisimo_Backups_Keys::mac_key( $plan['root'] ) );
				hash_update( $mac, Digitalisimo_Backups_Manifest_Auth::PREFIX . "\n" . $key_id . "\n" );
			}
			Digitalisimo_Backups_Jobs::progress( 79, 'Escribiendo el manifiesto del ZIP…', true );
			$zip->begin( 'manifest.json', time(), 0644, 0, function_exists( 'deflate_init' ) ? 8 : 0 );
			$listed = $entries_size;
			foreach ( self::manifest_pieces( $head, $paths['entries'], $listed, $tail ) as $piece ) {
				$zip->data( $piece );
				if ( $mac ) hash_update( $mac, $piece );
			}
			$manifest = $zip->finish();
			$comment = $mac ? Digitalisimo_Backups_Manifest_Auth::PREFIX . ' ' . $key_id . ' ' . Digitalisimo_Backups_Keys::b64url_encode( substr( hash_final( $mac, true ), 0, 32 ) ) : '';
			$entries = self::append_handle( $paths['entries'], $listed );
			try {
				self::put( $entries, wp_json_encode( $manifest ) . "\n" );
				if ( ! fflush( $entries ) ) throw new Exception( 'No se pudo guardar la lista de entradas del ZIP.' );
				$entries_size = (int) ftell( $entries );
			} finally {
				fclose( $entries );
			}
			$count = $zip->close_archive( function() use ( $paths, $entries_size ) { return self::records( $paths['entries'], $entries_size ); }, $comment );
			$zip->commit();
			$zip->close();
			$zip = null;
			if ( $count !== $totals['count'] + 1 ) throw new Exception( 'El directorio central del ZIP no tiene todas las entradas.' );
			return array( 'file' => basename( $paths['zip'] ), 'fp' => Digitalisimo_Backups_Backup_Job::fingerprint( $paths['zip'] ), 'file_count' => $totals['count'] - 1, 'files_started_at' => (string) $cursor['started_at'], 'files_completed_at' => (string) $cursor['completed_at'], 'backup_id' => $backup_id, 'created_at' => (string) $database['at'], 'signed' => (bool) $plan['root'], 'packer' => self::PACKER, 'entries' => basename( $paths['entries'] ), 'entries_size' => $entries_size, 'count' => $count, 'manifest' => array( 'size' => (int) $manifest['s'], 'sha256' => (string) $manifest['h'] ), 'passes' => (int) ( $cursor['passes'] ?? 1 ), 'chain' => $chain_stats ? $chain_stats + array( 'inv' => basename( $paths['inv'] ), 'inv_size' => (int) $cursor['chain']['inv_size'], 'stored' => (int) $cursor['chain']['stored'] ) : null );
		} finally {
			if ( $zip ) $zip->close();
			if ( $plan['root'] ) Digitalisimo_Backups_Sodium::memzero( $plan['root'] );
		}
	}
	/**
	 * Bytes del manifiesto por partes: los mismos que `wp_json_encode( $manifiesto, JSON_PRETTY_PRINT )` del empaquetado
	 * de un paso, sin tener todas las entradas en memoria.
	 */
	public static function manifest_pieces( array $head, $entries_path, $entries_size, array $tail ) {
		$open = wp_json_encode( $head, JSON_PRETTY_PRINT );
		$close = wp_json_encode( $tail, JSON_PRETTY_PRINT );
		if ( ! is_string( $open ) || ! is_string( $close ) ) throw new Exception( 'No se pudo codificar el manifiesto del respaldo.' );
		yield substr( $open, 0, -2 ) . ",\n    \"entries\": {";
		$first = true;
		$buffer = '';
		foreach ( self::records( $entries_path, $entries_size ) as $record ) {
			$name = json_encode( (string) $record['n'] );
			if ( false === $name ) throw new Digitalisimo_Backups_Permanent_Error( 'El nombre de ' . self::shown( (string) $record['n'] ) . ' no es UTF-8 válido y no puede figurar en el manifiesto.' );
			$buffer .= ( $first ? "\n" : ",\n" ) . '        ' . $name . ": {\n            \"size\": " . (int) $record['s'] . ",\n            \"sha256\": \"" . $record['h'] . "\"\n        }";
			$first = false;
			if ( strlen( $buffer ) >= 262144 ) { yield $buffer; $buffer = ''; }
		}
		yield $buffer . "\n    },\n" . substr( $close, 2 );
	}
	/** Registros de la lista de entradas hasta `$size` bytes. */
	public static function records( $path, $size ) {
		$handle = @fopen( $path, 'rb' );
		if ( ! $handle ) throw new Exception( 'No se pudo leer la lista de entradas del ZIP.' );
		try {
			$read = 0;
			while ( $read < $size ) {
				$line = fgets( $handle );
				if ( false === $line ) throw new Digitalisimo_Backups_Resume_Invalid( 'La lista de entradas del ZIP está truncada.' );
				$read += strlen( $line );
				$record = json_decode( $line, true );
				if ( ! is_array( $record ) || ! isset( $record['n'], $record['o'], $record['m'], $record['c'], $record['z'], $record['s'], $record['h'] ) ) throw new Digitalisimo_Backups_Resume_Invalid( 'La lista de entradas del ZIP está dañada.' );
				yield $record;
			}
		} finally {
			fclose( $handle );
		}
	}

	/* ------------------------------------------------------------------ verify */

	/**
	 * Un tramo de la verificación del ZIP de `pack`. Devuelve null si ya se comprobó todo (la fase sigue con el sellado
	 * y el registro) o el resultado de la fase para el tramo siguiente. Un fallo lanza una excepción: el motor vuelve a
	 * empaquetar. Un punto de control de otra versión (sin lista de entradas) se verifica entero como antes.
	 */
	public static function verify_slice( array $job, $path, array $pack ) {
		if ( empty( $pack['entries'] ) || empty( $pack['count'] ) ) {
			Digitalisimo_Backups::job_verify_package( $path, (array) $job['spec'] );
			return null;
		}
		$staging = dirname( $path );
		$list = $staging . '/' . basename( (string) $pack['entries'] );
		clearstatcache( true, $list );
		if ( is_link( $list ) || ! is_file( $list ) || (int) filesize( $list ) !== (int) $pack['entries_size'] ) throw new Exception( 'Falta la lista de entradas del ZIP o cambió.' );
		$cursor = $job['checkpoint']['verify']['resume'] ?? null;
		if ( ! is_array( $cursor ) || self::VERSION !== (int) ( $cursor['v'] ?? 0 ) || ! isset( $cursor['stage'], $cursor['index'], $cursor['offset'] ) || (int) $cursor['offset'] > (int) $pack['entries_size'] || (int) $cursor['index'] > (int) $pack['count'] ) {
			$cursor = array( 'v' => self::VERSION, 'stage' => 'structure', 'index' => 0, 'offset' => 0, 'partial' => null, 'required' => array(), 'notices' => array(), 'scale' => 1.0 );
		}
		self::$notices = array();
		$started = microtime( true );
		$cursor['scale'] = Digitalisimo_Backups_Step_Budget::scale( $job, 'verify', $cursor );
		$deadline = Digitalisimo_Backups_Step_Budget::deadline( $cursor['scale'], Digitalisimo_Backups_Step_Budget::slice_cap() );
		$units = 0;
		$chain = Digitalisimo_Backups_Chain::job_incremental( $job );
		if ( 'structure' === $cursor['stage'] ) {
			Digitalisimo_Backups_Jobs::progress( 81, 'Comprobando la estructura y la firma del ZIP…', true );
			$cursor['notices'] = self::structure( $path, $pack, (array) $job['spec'], $chain );
			$cursor['stage'] = 'content';
			$units++;
		}
		$top = Digitalisimo_Backups::job_encrypts( (array) $job['spec'] ) ? 89 : 98;
		// El database.sql del ZIP tiene que ser el SQL que la exportación comprobó (columnas y claves que se importan).
		$sql = (array) ( $job['checkpoint']['database'] ?? array() );
		$checked = ! empty( $sql['checked'] ) ? (string) ( $sql['sha256'] ?? '' ) : '';
		if ( self::content( $path, $list, $pack, $cursor, $deadline, $units, $top, $checked, $chain ) ) {
			self::$notices = (array) ( $cursor['notices'] ?? array() );
			return null;
		}
		$cursor['last'] = Digitalisimo_Backups_Step_Budget::measure( $started, $units, $cursor['scale'] );
		return array( 'next' => 'verify', 'checkpoint' => array( 'resume' => $cursor ), 'message' => 'Verificando el ZIP: entrada ' . min( (int) $pack['count'], (int) $cursor['index'] + 1 ) . ' de ' . (int) $pack['count'] . '…' );
	}
	/** Avisos visibles de la última verificación terminada, una sola vez (el manifiesto ya no da ninguno: se lee por partes). */
	public static function take_notices() {
		$notices = self::$notices;
		self::$notices = array();
		return $notices;
	}
	/**
	 * CHECKCONS, número de entradas y firma (o su ausencia) con la clave que fijó el trabajo, y el manifiesto como lo lee la
	 * restauración (por partes, con memoria constante). Devuelve los avisos (hoy ninguno: el de la memoria del manifiesto
	 * desapareció al integrarse con la restauración por pasos).
	 */
	private static function structure( $path, array $pack, array $spec, $chain = null ) {
		$notices = array();
		$plan = Digitalisimo_Backups::job_security_plan( $spec );
		$zip = new ZipArchive();
		try {
			if ( true !== $zip->open( $path, ZipArchive::CHECKCONS ) ) throw new Exception( 'El ZIP generado no supera la comprobación estructural.' );
			try {
				if ( (int) $zip->numFiles !== (int) $pack['count'] ) throw new Exception( 'El ZIP no tiene el número de entradas que se escribió.' );
				$stat = $zip->statName( 'manifest.json' );
				if ( ! $stat || (int) $stat['size'] !== (int) $pack['manifest']['size'] || (int) $stat['index'] !== (int) $pack['count'] - 1 ) throw new Exception( 'El manifiesto del ZIP no es el que se escribió.' );
				$comment = (string) $zip->getArchiveComment();
				if ( $plan['root'] ) {
					$key_id = Digitalisimo_Backups_Keys::key_id( $plan['root'] );
					if ( ! preg_match( '/^DIGITALISIMO-AUTH\/1 ([0-9a-f]{32}) ([A-Za-z0-9_-]{43})$/D', $comment, $match ) || ! hash_equals( $key_id, $match[1] ) ) throw new Exception( 'El respaldo no supera la comprobación de su propia firma.' );
					$mac = hash_init( 'sha512', HASH_HMAC, Digitalisimo_Backups_Keys::mac_key( $plan['root'] ) );
					hash_update( $mac, Digitalisimo_Backups_Manifest_Auth::PREFIX . "\n" . $key_id . "\n" );
					$stream = $zip->getStream( 'manifest.json' );
					if ( ! $stream ) throw new Exception( 'No se pudo leer manifest.json del ZIP.' );
					while ( ! feof( $stream ) ) {
						$chunk = fread( $stream, 1048576 );
						if ( false === $chunk ) { fclose( $stream ); throw new Exception( 'No se pudo leer manifest.json del ZIP.' ); }
						hash_update( $mac, $chunk );
					}
					fclose( $stream );
					if ( ! hash_equals( Digitalisimo_Backups_Keys::b64url_encode( substr( hash_final( $mac, true ), 0, 32 ) ), $match[2] ) ) throw new Exception( 'El respaldo no supera la comprobación de su propia firma.' );
				} elseif ( 0 === strpos( $comment, Digitalisimo_Backups_Manifest_Auth::PREFIX ) || ! empty( $pack['signed'] ) ) {
					throw new Exception( 'El respaldo lleva una firma que este trabajo no puede comprobar.' );
				}
				// El manifiesto se comprueba además como lo hace la restauración (firma y esquema estricto, por partes y con
				// memoria constante: `Manifest_Auth::verify()` y `Archive_Inspector::manifest()` de la restauración por pasos),
				// así que «verificado» prueba también que la restauración podrá leerlo en esta misma pila, sea cual sea su tamaño.
				$auth = Digitalisimo_Backups_Manifest_Auth::verify( $zip, '', $plan['root'] );
				$state = $auth['state'];
				unset( $auth );
				if ( $plan['root'] && 'signed' !== $state ) throw new Exception( 'El respaldo no supera la comprobación de su propia firma.' );
				if ( ! $plan['root'] && 'unsigned' !== $state ) throw new Exception( 'El respaldo lleva una firma que este trabajo no puede comprobar.' );
				$manifest = Digitalisimo_Backups_Archive_Inspector::manifest( $zip );
				if ( 'digitalisimo-backup/v3' !== ( $manifest['format'] ?? '' ) || 3 !== ( $manifest['backup_format_version'] ?? null ) || 'installation' !== ( $manifest['scope'] ?? '' ) || ( $chain ? 'incremental' : 'full' ) !== ( $manifest['type'] ?? '' ) || (int) ( $manifest['entries_count'] ?? -1 ) !== (int) $pack['count'] - 1 || (int) $manifest['file_count'] !== (int) $pack['count'] - 2 ) throw new Exception( 'El manifiesto completo no coincide con el ZIP.' );
				// Un incremental lleva su cadena tal cual la fijó el trabajo (los antecesores por el SHA-256 de su manifiesto).
				if ( $chain ) {
					$block = is_array( $manifest['chain'] ?? null ) ? $manifest['chain'] : array();
					if ( Digitalisimo_Backups_Chain::VERSION !== ( $block['version'] ?? null ) || (string) $chain['id'] !== ( $block['id'] ?? null ) || (int) $chain['sequence'] !== ( $block['sequence'] ?? null ) || array_values( (array) $chain['links'] ) !== ( $block['links'] ?? null ) || Digitalisimo_Backups_Chain::INVENTORY !== ( $block['inventory']['entry'] ?? null ) ) throw new Exception( 'La cadena del manifiesto no es la del trabajo.' );
				} elseif ( array_key_exists( 'chain', $manifest ) ) {
					throw new Exception( 'El manifiesto completo no coincide con el ZIP.' );
				}
			} finally {
				$zip->close();
			}
		} finally {
			if ( $plan['root'] ) Digitalisimo_Backups_Sodium::memzero( $plan['root'] );
		}
		return $notices;
	}
	/**
	 * Entradas desde el punto de control: metadatos de ZipArchive contra la lista y contenido (CRC, tamaño y SHA-256).
	 * Devuelve true si comprobó la última.
	 */
	private static function content( $path, $list, array $pack, array &$cursor, $deadline, &$units, $top, $checked = '', $chain = null ) {
		$count = (int) $pack['count'];
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) throw new Exception( 'No se pudo abrir el ZIP para verificarlo.' );
		$handle = @fopen( $list, 'rb' );
		try {
			if ( ! $handle || 0 !== fseek( $handle, (int) $cursor['offset'] ) ) throw new Exception( 'No se pudo leer la lista de entradas del ZIP.' );
			while ( $cursor['index'] < $count ) {
				if ( $units > 0 && Digitalisimo_Backups_Step_Budget::exhausted( $deadline, $units ) ) return false;
				$line = fgets( $handle );
				$record = false === $line ? null : json_decode( $line, true );
				if ( ! is_array( $record ) || ! isset( $record['n'], $record['o'], $record['m'], $record['c'], $record['z'], $record['s'], $record['h'] ) ) throw new Exception( 'La lista de entradas del ZIP está dañada.' );
				$index = (int) $cursor['index'];
				if ( 0 === $index % 25 ) Digitalisimo_Backups_Jobs::progress( 81 + (int) floor( ( $top - 81 ) * $index / max( 1, $count ) ), 'Verificando archivo ' . ( $index + 1 ) . ' de ' . $count );
				$stat = $zip->statIndex( $index );
				if ( ! is_array( $stat ) || $stat['name'] !== $record['n'] || (int) $stat['size'] !== (int) $record['s'] || (int) $stat['comp_size'] !== (int) $record['z'] || (int) $stat['comp_method'] !== (int) $record['m'] || sprintf( '%08x', $stat['crc'] ) !== $record['c'] ) throw new Exception( 'La entrada ' . self::shown( $record['n'] ) . ' del ZIP no es la que se escribió.' );
				if ( 'database.sql' === $record['n'] && '' !== $checked && ! hash_equals( $checked, (string) $record['h'] ) ) throw new Exception( 'El database.sql del ZIP no es el SQL que se exportó y se comprobó.' );
				if ( ! self::entry( $zip, $path, $record, $cursor, $deadline ) ) return false;
				if ( ( 'database.sql' === $record['n'] || Digitalisimo_Backups_Chain::INVENTORY === $record['n'] || in_array( $record['n'], self::REQUIRED, true ) ) && ! in_array( $record['n'], $cursor['required'], true ) ) $cursor['required'][] = $record['n'];
				$cursor['index']++;
				$cursor['offset'] += strlen( $line );
				$units++;
			}
			// Un incremental trae la base de datos y el inventario del punto; los archivos que no cambiaron están en su cadena.
			foreach ( $chain ? array( 'database.sql', Digitalisimo_Backups_Chain::INVENTORY ) : array_merge( array( 'database.sql' ), self::REQUIRED ) as $required ) if ( ! in_array( $required, $cursor['required'], true ) ) throw new Exception( 'Falta el archivo obligatorio ' . $required . ' en el respaldo completo.' );
			return true;
		} finally {
			if ( $handle ) fclose( $handle );
			$zip->close();
		}
	}
	/** Contenido de una entrada. Una enorme se lee por partes y puede quedar a medias entre tramos (PHP 8). */
	private static function entry( $zip, $path, array $record, array &$cursor, $deadline ) {
		$partial = is_array( $cursor['partial'] ) && (int) ( $cursor['partial']['i'] ?? -1 ) === (int) $cursor['index'] ? $cursor['partial'] : null;
		$cursor['partial'] = null;
		$by_parts = function_exists( 'apply_filters' ) ? (int) apply_filters( 'digitalisimo_backups_verify_parts_from', self::RAW_FROM ) : self::RAW_FROM;
		if ( $partial || ( (int) $record['s'] >= $by_parts && Digitalisimo_Backups_Zip_Writer::hash_state_supported() ) ) return self::entry_by_parts( $path, $record, $cursor, $deadline, $partial );
		// Hasta 1 MiB, del ZIP ya abierto (getStream() de PHP 7.4 a 8.1 lo reabre en cada entrada: cuadrático).
		$stream = Digitalisimo_Backups::zip_entry_reader( $zip, $record['n'], (int) $record['s'] );
		if ( ! $stream ) throw new Exception( 'No se pudo leer ' . self::shown( $record['n'] ) . ' del ZIP.' );
		$bytes = 0;
		$crc = hash_init( 'crc32b' );
		$sha = hash_init( 'sha256' );
		try {
			while ( ! feof( $stream ) ) {
				$chunk = @fread( $stream, 1048576 ); // libzip avisa de un CRC erróneo; la comparación de abajo da el motivo.
				if ( false === $chunk || ( '' === $chunk && ! feof( $stream ) ) ) throw new Exception( 'La entrada ' . self::shown( $record['n'] ) . ' está truncada.' );
				$bytes += strlen( $chunk );
				hash_update( $crc, $chunk );
				hash_update( $sha, $chunk );
			}
		} finally {
			fclose( $stream );
		}
		if ( $bytes !== (int) $record['s'] || hash_final( $crc ) !== $record['c'] || ! hash_equals( (string) $record['h'], hash_final( $sha ) ) ) throw new Exception( 'Falló la integridad de ' . self::shown( $record['n'] ) . ' dentro del ZIP.' );
		return true;
	}
	private static function entry_by_parts( $path, array $record, array &$cursor, $deadline, $partial ) {
		$start = Digitalisimo_Backups_Zip_Writer::data_offset( $record );
		if ( ! $partial ) {
			$header = Digitalisimo_Backups_Zip_Writer::local_header( $record );
			$handle = @fopen( $path, 'rb' );
			$bytes = false;
			if ( $handle ) {
				if ( 0 === fseek( $handle, (int) $record['o'] ) ) $bytes = fread( $handle, strlen( $header ) );
				fclose( $handle );
			}
			if ( $bytes !== $header ) throw new Exception( 'La cabecera de ' . self::shown( $record['n'] ) . ' no es la que se escribió.' );
			$partial = array( 'i' => (int) $cursor['index'], 'from' => 0, 'raw' => 0, 'hc' => null, 'hs' => null );
			$contexts = array( hash_init( 'crc32b' ), hash_init( 'sha256' ) );
		} else {
			$contexts = array( @unserialize( (string) base64_decode( (string) $partial['hc'] ), array( 'allowed_classes' => array( 'HashContext' ) ) ), @unserialize( (string) base64_decode( (string) $partial['hs'] ), array( 'allowed_classes' => array( 'HashContext' ) ) ) );
			if ( ! $contexts[0] instanceof HashContext || ! $contexts[1] instanceof HashContext ) throw new Exception( 'No se pudo retomar la verificación de ' . self::shown( $record['n'] ) . '.' );
		}
		$total = (int) $record['z'];
		// Sin comprimir se puede parar en cualquier byte; con deflate, sólo en los límites de bloque del empaquetado.
		$stops = array();
		if ( (int) $record['m'] ) foreach ( (array) ( $record['b'] ?? array() ) as $bound ) $stops[] = (int) $bound[0];
		else for ( $stop = 67108864; $stop < $total; $stop += 67108864 ) $stops[] = $stop;
		$stops[] = $total;
		$stops = array_values( array_unique( array_filter( $stops, function( $stop ) use ( $partial ) { return $stop > (int) $partial['from']; } ) ) );
		sort( $stops );
		$cap = Digitalisimo_Backups_Step_Budget::units();
		foreach ( $stops as $position => $stop ) {
			if ( $position > 0 && ( microtime( true ) >= $deadline || ( $cap && $position >= $cap ) ) && $stop <= $total ) {
				$partial['hc'] = base64_encode( serialize( $contexts[0] ) );
				$partial['hs'] = base64_encode( serialize( $contexts[1] ) );
				$cursor['partial'] = $partial;
				return false;
			}
			list( $contexts[0], $contexts[1], $raw ) = Digitalisimo_Backups_Zip_Writer::hash_region( $path, $start, (int) $record['m'], (int) $partial['from'], $stop, $contexts );
			$partial['from'] = $stop;
			$partial['raw'] += $raw;
			Digitalisimo_Backups_Jobs::progress( 81, 'Verificando ' . self::shown( $record['n'] ) . ': ' . self::bytes( (int) $partial['raw'] ) );
		}
		if ( (int) $partial['raw'] !== (int) $record['s'] || hash_final( $contexts[0] ) !== $record['c'] || ! hash_equals( (string) $record['h'], hash_final( $contexts[1] ) ) ) throw new Exception( 'Falló la integridad de ' . self::shown( $record['n'] ) . ' dentro del ZIP.' );
		return true;
	}

	/* ------------------------------------------------------------------ utilidades */

	/** Una línea por ruta: «%», salto de línea, retorno y tabulador escapados (una ruta puede contenerlos). */
	private static function encode( $path ) { return str_replace( array( '%', "\n", "\r", "\t" ), array( '%25', '%0A', '%0D', '%09' ), (string) $path ); }
	private static function decode( $line ) {
		$line = rtrim( (string) $line, "\n" );
		if ( preg_match( '/%(?!25|0A|0D|09)/', $line ) ) return null;
		return strtr( $line, array( '%25' => '%', '%0A' => "\n", '%0D' => "\r", '%09' => "\t" ) );
	}
	/** Vacía una lista a disco (con fsync, como el ZIP): un corte de luz no deja una lista con basura detrás. */
	private static function sync( $handle, $message ) {
		if ( ! fflush( $handle ) ) throw new Exception( $message );
		if ( function_exists( 'fsync' ) ) @fsync( $handle );
	}
	/** Líneas (sin el salto final) de una lista hasta `$size` bytes. */
	private static function lines( $path, $size ) {
		$handle = @fopen( $path, 'rb' );
		if ( ! $handle ) return;
		try {
			$read = 0;
			while ( $read < $size && false !== ( $line = fgets( $handle ) ) ) {
				$read += strlen( $line );
				yield rtrim( $line, "\n" );
			}
		} finally {
			fclose( $handle );
		}
	}
	private static function append_handle( $path, $size ) {
		$handle = @fopen( $path, 'c+b' );
		if ( ! $handle ) throw new Exception( 'No se pudo abrir ' . basename( $path ) . ' en el área de trabajo.' );
		if ( ! ftruncate( $handle, (int) $size ) || 0 !== fseek( $handle, (int) $size ) ) {
			fclose( $handle );
			throw new Exception( 'No se pudo preparar ' . basename( $path ) . ' en el área de trabajo.' );
		}
		return $handle;
	}
	private static function put( $handle, $bytes ) {
		$length = strlen( $bytes );
		$offset = 0;
		while ( $offset < $length ) {
			$written = fwrite( $handle, 0 === $offset ? $bytes : substr( $bytes, $offset ) );
			if ( false === $written || 0 === $written ) throw new Exception( 'No se pudo escribir en el área de trabajo; revisa el espacio libre del almacén privado.' );
			$offset += $written;
		}
	}
	private static function bytes( $bytes ) { return function_exists( 'size_format' ) ? (string) size_format( (int) $bytes ) : round( $bytes / 1048576, 1 ) . ' MB'; }
	private static function shown( $name ) {
		$name = preg_replace( '/[\x00-\x1F\x7F]/', '?', (string) $name );
		return strlen( $name ) > 120 ? substr( $name, 0, 117 ) . '…' : $name;
	}
}

