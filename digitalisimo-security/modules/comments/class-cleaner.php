<?php
/**
 * Limpieza de comentarios en un clic, con respaldo y «Deshacer», y «Cerrar comentarios en todo el sitio» reversible.
 *
 * Pensada para sitios con cientos de miles de comentarios basura y hosting modesto (64 MB, 30 s por petición, Redis):
 *  - Trabajo por tramos: cada petición (la barra de progreso, una tarea de fondo o WP-CLI) avanza un tramo con tiempo
 *    tope y nunca hace una consulta gigante ni TRUNCATE. Los tramos leen por ID ascendente, de 500 en 500, hasta ~2,000.
 *  - Primero el respaldo COMPLETO (fase export): cada tramo escribe un archivo comprimido con los comentarios y todas
 *    sus metas, por nombre temporal y renombrado al final (si la petición muere, se rehace). Sólo después se borra (fase
 *    delete), y sólo lo que está en el respaldo: el borrado lee los IDs del propio respaldo y vuelve a comprobar en la
 *    misma consulta el tipo (y el estado, en los filtros por estado). Lo que llegue mientras tanto no se toca.
 *  - Nunca toca tipos internos: notas de pedidos, registros de tareas, entregas de webhooks… (Rules::TYPES en cada
 *    consulta). El filtro «todos los comentarios normales» deja fuera las reseñas y los comentarios de productos.
 *  - Las respuestas a un comentario borrado que se quedan suben al primer nivel (como hace WordPress) y se anota su
 *    padre para devolverlo al deshacer. Después se recalcula el número de comentarios de cada entrada afectada (también
 *    las calificaciones de los productos, por el gancho de WooCommerce) y se vacía la caché (Cache).
 *  - Deshacer restaura desde el respaldo con los mismos IDs si están libres (si un ID ya lo ocupa otro comentario, el
 *    restaurado recibe uno nuevo y sus respuestas lo siguen), sus metas y los padres de las respuestas.
 *  - Un solo trabajo a la vez por sitio (candado en la tabla de opciones), y el candado «mismo sitio» antes de empezar
 *    y en cada tramo: con una caché de objetos que devuelve datos de otro sitio, no se borra nada.
 *  - Los respaldos viven en uploads/digitalisimo-security/<carpeta al azar>/<trabajo>/, con .htaccess, web.config e
 *    index.php; se descargan sólo por el escritorio con permiso y se borran solos a los 30 días.
 */
namespace Digitalisimo\Security\Comments;

defined( 'ABSPATH' ) || exit;

final class Cleaner {
	const JOB    = 'digitalisimo_security_comments_job';
	const RUNS   = 'digitalisimo_security_comments_runs';
	const LOCK   = 'digitalisimo_security_comments_lock';
	const FOLDER = 'digitalisimo_security_comments_folder';
	const HOOK   = 'digitalisimo_security_comments_step';
	const EXPIRE = 'digitalisimo_security_comments_expire';
	const BATCH  = 2000;
	const CHUNK  = 500;
	const KEEP_DAYS = 30;
	const CONFIRM_ALL = 'BORRAR TODOS';
	/** Ejemplos que muestra «Contar» antes de limpiar. */
	const EXAMPLES = 12;
	/** Respaldos que se conservan en la lista (los de más, los más viejos que no estén en uso, se borran con sus archivos). */
	const MAX_RUNS = 30;

	/** Qué limpiar: clave => texto llano. */
	const FILTERS = array(
		'spam'         => 'Spam y papelera',
		'spam_pending' => 'Spam, papelera y pendientes de aprobar',
		'rules'        => 'Los que no pasan las reglas de spam, aunque estén publicados (no los de usuarios registrados)',
		'all'          => 'Todos los comentarios normales, también los buenos (no las reseñas de productos)',
	);

	/** Estados que borra cada filtro por estado. */
	const STATUSES = array( 'spam' => array( 'spam', 'trash' ), 'spam_pending' => array( 'spam', 'trash', '0' ) );

	/* ------------------------------------------------------------------ Consultas */

	private static function types_sql() {
		return "('" . implode( "','", Rules::TYPES ) . "')";
	}

	private static function status_sql( $filter ) {
		if ( ! isset( self::STATUSES[ $filter ] ) ) return '';
		return " AND comment_approved IN ('" . implode( "','", self::STATUSES[ $filter ] ) . "')";
	}

	private static function ids_sql( array $ids ) {
		return implode( ',', array_map( 'intval', $ids ) );
	}

	/** Cuántos borraría $filter: exacto en los filtros por estado y en «todos»; estimado (muestra) en «reglas». */
	public static function preview( $filter, $sample = 5000 ) {
		global $wpdb;
		if ( ! isset( self::FILTERS[ $filter ] ) ) return new \WP_Error( 'digitalisimo_comments_filter', 'Ese filtro no existe.' );
		$c     = $wpdb->comments;
		$types = self::types_sql();
		if ( isset( self::STATUSES[ $filter ] ) ) {
			$n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c} WHERE comment_type IN {$types}" . self::status_sql( $filter ) );
			return array( 'filter' => $filter, 'count' => $n, 'exact' => true, 'sample' => self::examples( $filter ) );
		}
		if ( 'all' === $filter ) {
			$n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c} c LEFT JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE c.comment_type IN ('', 'comment', 'pingback', 'trackback') AND ( p.post_type IS NULL OR p.post_type <> 'product' )" );
			return array( 'filter' => $filter, 'count' => $n, 'exact' => true, 'sample' => array() );
		}
		$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c} WHERE comment_type IN {$types} AND user_id = 0" );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT comment_ID, comment_post_ID, comment_author, comment_author_email, comment_author_url, comment_content, comment_type, comment_approved, user_id FROM {$c} WHERE comment_type IN {$types} AND user_id = 0 ORDER BY comment_ID DESC LIMIT %d", (int) $sample ), ARRAY_A );
		$config = Settings::rules_config();
		$hits   = 0;
		$found  = array();
		foreach ( (array) $rows as $row ) {
			$reasons = self::spam_reasons( $row, $config );
			if ( ! $reasons ) continue;
			$hits++;
			if ( count( $found ) < self::EXAMPLES ) $found[] = self::example( $row, $reasons );
		}
		$n     = count( (array) $rows );
		$exact = $n >= $total;
		return array( 'filter' => $filter, 'count' => $exact ? $hits : (int) round( $total * ( $n ? $hits / $n : 0 ) ), 'exact' => $exact, 'sample' => $found );
	}

	/** Cuenta exacta de «los que no pasan las reglas», por tramos de 1,000 (para WP-CLI: sin tope de tiempo ni de memoria). */
	public static function scan_rules() {
		global $wpdb;
		$config = Settings::rules_config();
		$cursor = 0;
		$hits   = 0;
		do {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT comment_ID, comment_author, comment_author_email, comment_author_url, comment_content, comment_type, user_id FROM {$wpdb->comments} WHERE comment_ID > %d AND comment_type IN " . self::types_sql() . ' AND user_id = 0 ORDER BY comment_ID ASC LIMIT 1000', $cursor ), ARRAY_A );
			foreach ( $rows as $row ) if ( self::spam_reasons( $row, $config ) ) $hits++;
			$cursor = $rows ? (int) $rows[ count( $rows ) - 1 ]['comment_ID'] : $cursor;
		} while ( count( $rows ) === 1000 );
		return $hits;
	}

	private static function examples( $filter ) {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT comment_ID, comment_post_ID, comment_author, comment_author_email, comment_author_url, comment_content, comment_type, comment_approved FROM {$wpdb->comments} WHERE comment_type IN " . self::types_sql() . self::status_sql( $filter ) . ' ORDER BY comment_ID DESC LIMIT ' . self::EXAMPLES, ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $row ) $out[] = self::example( $row, array() );
		return $out;
	}

	private static function example( array $row, array $reasons ) {
		$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $row['comment_content'] ) ) );
		return array(
			'id'      => (int) $row['comment_ID'],
			'author'  => function_exists( 'mb_substr' ) ? mb_substr( (string) $row['comment_author'], 0, 40 ) : substr( (string) $row['comment_author'], 0, 40 ),
			'excerpt' => function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 90 ) : substr( $text, 0, 90 ),
			'why'     => implode( ', ', array_map( array( Rules::class, 'describe' ), $reasons ) ),
		);
	}

	/**
	 * Motivos de spam para limpiar lo ya publicado: más estrictos que al llegar. «El autor dejó una web» no cuenta (frena
	 * lo nuevo, pero no basta para borrar comentarios viejos de personas reales) y una palabra de la lista sólo cuenta con
	 * un enlace; los enlaces de más o un alfabeto que el sitio no usa, sí.
	 */
	public static function spam_reasons( array $row, array $config ) {
		$reasons = array_values( array_diff( Rules::evaluate( $row, $config ), array( 'author_url' ) ) );
		$strong  = false;
		foreach ( $reasons as $reason ) $strong = $strong || 'links' === $reason || 0 === strpos( $reason, 'script:' );
		if ( $strong ) return $reasons;
		// Una palabra sola tampoco basta («prestamos atención», «diplomado»): hace falta además un enlace.
		$word = array_values( array_filter( $reasons, static function ( $r ) { return 0 === strpos( $r, 'word:' ); } ) );
		// El enlace tiene que estar en lo que escribió (texto o nombre), no en el campo «Web» del autor.
		return $word && Rules::count_links( (string) ( $row['comment_content'] ?? '' ) . ' ' . (string) ( $row['comment_author'] ?? '' ) ) > 0 ? $word : array();
	}

	/* ------------------------------------------------------------------ Trabajo */

	public static function job() {
		wp_cache_delete( self::JOB, 'options' );
		$job = get_option( self::JOB, array() );
		return is_array( $job ) ? $job : array();
	}

	private static function save_job( array $job ) {
		$job['updated'] = time();
		update_option( self::JOB, $job, false );
		return $job;
	}

	public static function running( $job = null ) {
		$job = null === $job ? self::job() : $job;
		return ! empty( $job['id'] ) && ! in_array( $job['phase'] ?? '', array( 'done', 'failed' ), true );
	}

	public static function runs() {
		wp_cache_delete( self::RUNS, 'options' );
		$runs = get_option( self::RUNS, array() );
		return is_array( $runs ) ? $runs : array();
	}

	public static function run( $id ) {
		foreach ( self::runs() as $run ) if ( (string) $run['id'] === (string) $id ) return $run;
		return null;
	}

	private static function save_run( array $run ) {
		$runs = self::runs();
		$found = false;
		foreach ( $runs as $i => $row ) {
			if ( (string) $row['id'] === (string) $run['id'] ) { $runs[ $i ] = array_merge( $row, $run ); $found = true; }
		}
		if ( ! $found ) array_unshift( $runs, $run );
		update_option( self::RUNS, $runs, false );
		// Más de MAX_RUNS: se borran (con sus archivos) los más viejos que no estén en uso; nunca se recorta la lista a ciegas.
		if ( count( $runs ) > self::MAX_RUNS ) {
			$old = array_reverse( $runs );
			foreach ( $old as $row ) {
				if ( count( self::runs() ) <= self::MAX_RUNS ) break;
				if ( 'running' !== ( $row['status'] ?? '' ) ) self::forget( $row['id'] );
			}
		}
	}

	/** Un trabajo que terminó sin cambiar nada no deja registro ni carpeta. */
	private static function drop_empty( array $job ) {
		self::remove_run( $job['id'] );
		return $job;
	}

	/**
	 * Detiene un trabajo con su motivo. Una limpieza o un cierre detenidos quedan «Se detuvo» en la lista, con lo hecho
	 * hasta ahí, y se pueden deshacer o borrar; un «Deshacer» detenido deja su respaldo como estaba, para reintentarlo.
	 */
	private static function fail( array $job, $message ) {
		$job['phase'] = 'failed';
		$job['error'] = (string) $message;
		if ( in_array( $job['kind'], array( 'clean', 'close' ), true ) ) self::save_run( array( 'id' => $job['id'], 'status' => 'failed', 'parts' => (int) $job['parts'], 'count' => (int) $job['found'], 'removed' => (int) $job['done'] ) );
		return $job;
	}

	/**
	 * Empieza un trabajo: clean (filter, confirm), undo (run), close (products) o reopen (run). Devuelve el trabajo o
	 * WP_Error. No borra nada todavía: el primer tramo es el respaldo.
	 */
	public static function start( $kind, array $args = array() ) {
		global $wpdb;
		if ( self::running() ) return new \WP_Error( 'digitalisimo_comments_busy', 'Ya hay una limpieza en curso en este sitio. Espera a que termine.' );
		$refusal = self::refusal();
		if ( '' !== $refusal ) return new \WP_Error( 'digitalisimo_comments_same_site', $refusal );
		$job = array( 'id' => gmdate( 'Ymd-His' ) . '-' . strtolower( wp_generate_password( 6, false, false ) ), 'kind' => $kind, 'filter' => '', 'products' => false, 'phase' => '', 'cursor' => 0, 'max_id' => 0, 'part' => 1, 'parts' => 0, 'found' => 0, 'done' => 0, 'scanned' => 0, 'posts' => array(), 'recount_at' => 0, 'line' => 0, 'failed' => 0, 'map' => array(), 'source' => '', 'started' => time(), 'user' => get_current_user_id(), 'error' => '', 'compressed' => function_exists( 'gzopen' ) );
		if ( 'clean' === $kind ) {
			$filter = (string) ( $args['filter'] ?? '' );
			if ( ! isset( self::FILTERS[ $filter ] ) ) return new \WP_Error( 'digitalisimo_comments_filter', 'Elige qué limpiar.' );
			if ( 'all' === $filter && self::CONFIRM_ALL !== trim( (string) ( $args['confirm'] ?? '' ) ) ) return new \WP_Error( 'digitalisimo_comments_confirm', 'Para borrar todos los comentarios normales escribe ' . self::CONFIRM_ALL . ' en la confirmación.' );
			$job['filter'] = $filter;
			$job['phase']  = 'export';
			$job['max_id'] = (int) $wpdb->get_var( "SELECT MAX(comment_ID) FROM {$wpdb->comments}" );
			$estimate      = self::preview( $filter, 500 );
			$job['estimate'] = is_array( $estimate ) ? (int) $estimate['count'] : 0;
			$space = self::space_problem( max( 1, $job['estimate'] ) * 900 );
			if ( '' !== $space ) return new \WP_Error( 'digitalisimo_comments_space', $space );
		} elseif ( 'close' === $kind ) {
			$job['products'] = ! empty( $args['products'] );
			$job['phase']    = 'close';
			$job['max_id']   = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" );
		} elseif ( 'undo' === $kind || 'reopen' === $kind ) {
			$source = self::run( (string) ( $args['run'] ?? '' ) );
			$want   = 'undo' === $kind ? 'clean' : 'close';
			if ( ! $source || $want !== ( $source['kind'] ?? '' ) ) return new \WP_Error( 'digitalisimo_comments_run', 'Ese respaldo no existe en este sitio.' );
			if ( ! in_array( $source['status'] ?? '', array( 'ready', 'failed' ), true ) ) return new \WP_Error( 'digitalisimo_comments_run', 'Ese respaldo ya se restauró o todavía está en curso.' );
			if ( ! is_dir( self::dir( $source['id'], false ) ) ) return new \WP_Error( 'digitalisimo_comments_run', 'Los archivos de ese respaldo ya no están.' );
			$job['source']     = $source['id'];
			$job['parts']      = (int) $source['parts'];
			$job['compressed'] = ! empty( $source['compressed'] );
			$job['phase']      = 'undo' === $kind ? 'restore' : 'reopen';
			$job['estimate']   = (int) $source['count'];
		} else {
			return new \WP_Error( 'digitalisimo_comments_kind', 'Trabajo desconocido.' );
		}
		if ( in_array( $kind, array( 'clean', 'close' ), true ) ) {
			$ready = self::ensure_dir( $job['id'] );
			if ( is_wp_error( $ready ) ) return $ready;
		}
		self::save_job( $job );
		if ( in_array( $kind, array( 'clean', 'close' ), true ) ) self::save_run( array( 'id' => $job['id'], 'kind' => $kind, 'filter' => $job['filter'], 'products' => $job['products'], 'date' => time(), 'count' => 0, 'parts' => 0, 'status' => 'running', 'compressed' => $job['compressed'], 'user' => $job['user'] ) );
		self::schedule( 60 );
		return $job;
	}

	/** Avanza el trabajo en curso durante unos segundos como mucho. Devuelve el trabajo (con 'busy' si otro tramo corre). */
	public static function step( $budget = 8 ) {
		$token = self::lock();
		if ( ! $token ) {
			$job          = self::job();
			$job['busy']  = true;
			return $job;
		}
		try {
			$job = self::job();
			if ( ! self::running( $job ) ) return $job;
			$refusal = self::refusal();
			if ( '' !== $refusal ) {
				$job['error'] = $refusal;
				return self::save_job( $job );
			}
			$job['error'] = '';
			$limit        = (int) ini_get( 'max_execution_time' );
			// Al menos una etapa por llamada (do…while); un tope muy corto avanza un solo tramo.
			$budget       = max( 0.01, $limit > 0 ? min( (float) $budget, $limit * 0.5 ) : (float) $budget );
			$deadline     = microtime( true ) + $budget;
			do {
				$job = self::phase( $job, $deadline );
				$job = self::save_job( $job );
			} while ( self::running( $job ) && microtime( true ) < $deadline );
			if ( self::running( $job ) ) self::schedule( 60 );
			return $job;
		} catch ( \Throwable $e ) {
			$job          = self::job();
			$job['error'] = 'Se detuvo por un error y puede seguir: ' . $e->getMessage();
			return self::save_job( $job );
		} finally {
			self::unlock( $token );
		}
	}

	private static function phase( array $job, $deadline ) {
		switch ( $job['phase'] ) {
			case 'export':
				return self::export( $job, $deadline );
			case 'delete':
				return self::delete( $job, $deadline );
			case 'close':
				return self::close( $job );
			case 'restore':
				return self::restore( $job, $deadline );
			case 'reparent':
				return self::reparent( $job );
			case 'reopen':
				return self::reopen( $job );
			case 'recount':
				return self::recount( $job );
			case 'cache':
				return self::finish( $job );
		}
		return self::fail( $job, 'Etapa desconocida.' );
	}

	/** Respaldo de un tramo: hasta BATCH comentarios que cumplen el filtro, con sus metas. */
	private static function export( array $job, $deadline ) {
		global $wpdb;
		$c      = $wpdb->comments;
		$filter = $job['filter'];
		$config = 'rules' === $filter ? Settings::rules_config() : array();
		$file    = self::part_path( $job['id'], 'part', $job['part'] );
		$buffer  = '';
		$written = 0;
		$cursor  = (int) $job['cursor'];
		$scanned = 0;
		$end     = false;
		while ( $written < self::BATCH ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$c} WHERE comment_ID > %d AND comment_ID <= %d AND comment_type IN " . self::types_sql() . self::status_sql( $filter ) . ' ORDER BY comment_ID ASC LIMIT %d', $cursor, (int) $job['max_id'], self::CHUNK ), ARRAY_A );
			if ( ! $rows ) { $end = true; break; }
			$got      = count( $rows );
			$cursor   = (int) $rows[ $got - 1 ]['comment_ID'];
			$scanned += $got;
			$keep     = self::matching( $rows, $filter, $config );
			if ( $keep ) {
				$metas = self::metas( array_column( $keep, 'comment_ID' ) );
				foreach ( $keep as $row ) {
					$id = (int) $row['comment_ID'];
					$line = self::encode_line( $row, $metas[ $id ] ?? array() );
					if ( false === $line ) continue; // Sin línea en el respaldo, el borrado no lo toca.
					$buffer .= $line . "\n";
					$written++;
				}
			}
			unset( $rows, $keep, $metas );
			if ( $got < self::CHUNK || microtime( true ) >= $deadline ) break;
		}
		if ( $written > 0 ) {
			if ( ! self::put_file( $file, $buffer, $job['compressed'] ) ) {
				return self::fail( $job, 'No se pudo guardar una parte del respaldo: no se borró nada.' );
			}
			$job['parts']++;
			$job['part']++;
			$job['found'] += $written;
		}
		unset( $buffer );
		$job['cursor']   = $cursor;
		$job['scanned'] += $scanned;
		if ( $end || $cursor >= (int) $job['max_id'] ) {
			self::save_run( array( 'id' => $job['id'], 'parts' => $job['parts'], 'count' => $job['found'], 'bytes' => self::size( $job['id'] ) ) );
			$job['phase'] = $job['found'] > 0 ? 'delete' : 'done';
			$job['part']  = 1;
			if ( 'done' === $job['phase'] ) return self::drop_empty( $job );
		}
		return $job;
	}

	/** Las filas que cumplen el filtro (los tipos ya vienen filtrados por la consulta). */
	private static function matching( array $rows, $filter, array $config ) {
		global $wpdb;
		if ( isset( self::STATUSES[ $filter ] ) ) return $rows;
		if ( 'rules' === $filter ) {
			return array_values( array_filter( $rows, static function ( $row ) use ( $config ) { return 0 === (int) $row['user_id'] && self::spam_reasons( $row, $config ); } ) );
		}
		// «Todos los normales»: ni reseñas ni comentarios de productos.
		$posts = array_unique( array_map( 'intval', array_column( $rows, 'comment_post_ID' ) ) );
		$types = $posts ? $wpdb->get_results( 'SELECT ID, post_type FROM ' . $wpdb->posts . ' WHERE ID IN (' . self::ids_sql( $posts ) . ')', OBJECT_K ) : array();
		return array_values( array_filter( $rows, static function ( $row ) use ( $types ) {
			$post = $types[ (int) $row['comment_post_ID'] ] ?? null;
			return 'review' !== $row['comment_type'] && ! ( $post && 'product' === $post->post_type );
		} ) );
	}

	/**
	 * Una línea del respaldo. El spam a veces trae bytes que no son UTF-8 válido: esos campos van en base64 (anotados en
	 * «b64» y «mb64») para restaurarlos byte a byte.
	 */
	public static function encode_line( array $row, array $metas ) {
		$line = array( 'c' => $row, 'm' => $metas );
		$json = function_exists( 'json_encode' ) ? json_encode( $line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : false;
		if ( false !== $json ) return $json;
		foreach ( $row as $key => $value ) {
			if ( is_string( $value ) && ! preg_match( '//u', $value ) ) { $line['c'][ $key ] = base64_encode( $value ); $line['b64'][] = $key; }
		}
		foreach ( $metas as $i => $meta ) {
			foreach ( array( 1, 2 ) as $j ) if ( is_string( $meta[ $j ] ) && ! preg_match( '//u', $meta[ $j ] ) ) { $line['m'][ $i ][ $j ] = base64_encode( $meta[ $j ] ); $line['mb64'][] = $i . ':' . $j; }
		}
		return json_encode( $line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/** Lo contrario de encode_line(): la línea con sus bytes originales. */
	public static function decode_line( array $line ) {
		foreach ( (array) ( $line['b64'] ?? array() ) as $key ) if ( isset( $line['c'][ $key ] ) ) $line['c'][ $key ] = (string) base64_decode( (string) $line['c'][ $key ], true );
		foreach ( (array) ( $line['mb64'] ?? array() ) as $at ) {
			list( $i, $j ) = array_map( 'intval', explode( ':', (string) $at ) );
			if ( isset( $line['m'][ $i ][ $j ] ) ) $line['m'][ $i ][ $j ] = (string) base64_decode( (string) $line['m'][ $i ][ $j ], true );
		}
		return $line;
	}

	/** Metas de unos comentarios: id => lista de filas (meta_id, meta_key, meta_value). */
	private static function metas( array $ids ) {
		global $wpdb;
		$out = array();
		foreach ( array_chunk( $ids, self::CHUNK ) as $chunk ) {
			$rows = $wpdb->get_results( 'SELECT meta_id, comment_id, meta_key, meta_value FROM ' . $wpdb->commentmeta . ' WHERE comment_id IN (' . self::ids_sql( $chunk ) . ')', ARRAY_A );
			foreach ( (array) $rows as $row ) $out[ (int) $row['comment_id'] ][] = array( (int) $row['meta_id'], (string) $row['meta_key'], (string) $row['meta_value'] );
		}
		return $out;
	}

	/** Borra los comentarios de una parte del respaldo que siguen cumpliendo el tipo (y el estado, si el filtro es por estado). */
	private static function delete( array $job, $deadline ) {
		global $wpdb;
		if ( $job['part'] > $job['parts'] ) {
			$job['phase'] = 'recount';
			return $job;
		}
		$rows = self::read_part( $job['id'], 'part', $job['part'], $job['compressed'] );
		if ( null === $rows ) {
			return self::fail( $job, 'Falta una parte del respaldo: se detuvo el borrado para no borrar sin respaldo.' );
		}
		$post_of = array();
		foreach ( $rows as $line ) $post_of[ (int) $line['c']['comment_ID'] ] = (int) $line['c']['comment_post_ID'];
		unset( $rows );
		// Las entradas de toda la parte se anotan (y se guardan) ANTES de borrar: si la petición muere a la mitad, su
		// número de comentarios igual se recalcula al final.
		$job = self::note_posts( $job, array_values( $post_of ) );
		$chunks  = array_chunk( array_keys( $post_of ), self::CHUNK );
		$at      = (int) ( $job['line'] ?? 0 );
		for ( ; $at < count( $chunks ); $at++ ) {
			if ( $at > (int) ( $job['line'] ?? 0 ) && microtime( true ) >= $deadline ) break; // Sigue en el siguiente tramo, desde este bloque.
			$chunk = $chunks[ $at ];
			$eligible = array_map( 'intval', (array) $wpdb->get_col( 'SELECT comment_ID FROM ' . $wpdb->comments . ' WHERE comment_ID IN (' . self::ids_sql( $chunk ) . ') AND comment_type IN ' . self::types_sql() . self::status_sql( $job['filter'] ) ) );
			if ( ! $eligible ) continue;
			$in = self::ids_sql( $eligible );
			// Respuestas que se quedan: suben al primer nivel; su padre se anota para «Deshacer».
			$children = (array) $wpdb->get_results( 'SELECT comment_ID, comment_parent FROM ' . $wpdb->comments . ' WHERE comment_parent IN (' . $in . ')', ARRAY_A );
			$keep     = array_flip( $eligible );
			$moved    = array();
			foreach ( $children as $child ) if ( ! isset( $keep[ (int) $child['comment_ID'] ] ) ) $moved[ (int) $child['comment_ID'] ] = (int) $child['comment_parent'];
			if ( $moved ) {
				if ( ! self::append_reparent( $job['id'], $job['part'], $moved ) ) return self::fail( $job, 'No se pudo anotar el padre de unas respuestas: se detuvo antes de borrar.' );
				$wpdb->query( 'UPDATE ' . $wpdb->comments . ' SET comment_parent = 0 WHERE comment_ID IN (' . self::ids_sql( array_keys( $moved ) ) . ')' );
				Cache::comments( array_keys( $moved ) );
			}
			$wpdb->query( 'DELETE FROM ' . $wpdb->commentmeta . ' WHERE comment_id IN (' . $in . ')' );
			$wpdb->query( 'DELETE FROM ' . $wpdb->comments . ' WHERE comment_ID IN (' . $in . ') AND comment_type IN ' . self::types_sql() . self::status_sql( $job['filter'] ) );
			Cache::comments( $eligible );
			$job['done'] += count( $eligible );
		}
		if ( $at < count( $chunks ) ) {
			$job['line'] = $at;
			return $job;
		}
		$job['line'] = 0;
		$job['part']++;
		return $job;
	}

	/** Restaura una parte de un respaldo: mismos IDs si están libres, sus metas, y los IDs nuevos se anotan. */
	private static function restore( array $job, $deadline ) {
		global $wpdb;
		if ( $job['part'] > $job['parts'] ) {
			$job['phase'] = 'reparent';
			$job['part']  = 1;
			return $job;
		}
		$rows = self::read_part( $job['source'], 'part', $job['part'], $job['compressed'] );
		if ( null === $rows ) {
			// Una parte que falta no detiene lo demás (puede ser la de una limpieza detenida antes de borrarla); se cuenta y
			// el respaldo no queda como «Deshecho».
			$job['failed']++;
			$job['line'] = 0;
			$job['part']++;
			return $job;
		}
		$job    = self::note_posts( $job, array_map( static function ( $line ) { return (int) $line['c']['comment_post_ID']; }, $rows ) );
		$chunks = array_chunk( $rows, 100 );
		unset( $rows );
		$at = (int) ( $job['line'] ?? 0 );
		for ( ; $at < count( $chunks ); $at++ ) {
			if ( $at > (int) ( $job['line'] ?? 0 ) && microtime( true ) >= $deadline ) break; // Sigue en el siguiente tramo, desde este bloque.
			$chunk    = $chunks[ $at ];
			$ids      = array_map( static function ( $line ) { return (int) $line['c']['comment_ID']; }, $chunk );
			$existing = (array) $wpdb->get_results( 'SELECT comment_ID, comment_post_ID, comment_date_gmt, comment_author_email FROM ' . $wpdb->comments . ' WHERE comment_ID IN (' . self::ids_sql( $ids ) . ')', OBJECT_K );
			$free     = array();
			$same     = array();
			foreach ( $chunk as $line ) {
				$row = $line['c'];
				$id  = (int) $row['comment_ID'];
				if ( ! isset( $existing[ $id ] ) ) { $free[] = $line; continue; }
				$there = $existing[ $id ];
				if ( (int) $there->comment_post_ID === (int) $row['comment_post_ID'] && (string) $there->comment_date_gmt === (string) $row['comment_date_gmt'] && (string) $there->comment_author_email === (string) $row['comment_author_email'] ) {
					$same[] = $line; // Ya está (no se borró, o ya se restauró en un intento anterior).
					continue;
				}
				// El ID lo ocupa otro comentario: se restaura con uno nuevo.
				$data = self::row( self::remap_parent( $row, $job['map'] ) );
				unset( $data['comment_ID'] );
				if ( false !== $wpdb->insert( $wpdb->comments, $data ) && $wpdb->insert_id ) {
					$job['map'][ $id ] = (int) $wpdb->insert_id;
					$job['failed']    += self::insert_metas( (int) $wpdb->insert_id, $line['m'] );
					$job['done']++;
				} else {
					$job['failed']++;
				}
			}
			if ( $free ) {
				$map = $job['map'];
				$saved = self::insert_rows( array_map( static function ( $line ) use ( $map ) { return Cleaner::row( Cleaner::remap_parent( $line['c'], $map ) ); }, $free ) );
				foreach ( $free as $line ) {
					$id = (int) $line['c']['comment_ID'];
					if ( ! isset( $saved[ $id ] ) ) { $job['failed']++; continue; }
					$job['failed'] += self::insert_metas( $id, $line['m'] );
					$job['done']++;
				}
			}
			// Un intento anterior pudo restaurar el comentario y morir antes de (todas) sus metas: se reponen las que falten.
			$with_meta = array_filter( $same, static function ( $line ) { return ! empty( $line['m'] ); } );
			if ( $with_meta ) {
				$have = array();
				foreach ( (array) $wpdb->get_results( 'SELECT comment_id, meta_key, meta_value FROM ' . $wpdb->commentmeta . ' WHERE comment_id IN (' . self::ids_sql( array_map( static function ( $line ) { return (int) $line['c']['comment_ID']; }, $with_meta ) ) . ')', ARRAY_A ) as $m ) $have[ (int) $m['comment_id'] . "\0" . $m['meta_key'] . "\0" . md5( (string) $m['meta_value'] ) ] = true;
				foreach ( $with_meta as $line ) {
					$id      = (int) $line['c']['comment_ID'];
					$missing = array_values( array_filter( (array) $line['m'], static function ( $meta ) use ( $have, $id ) { return ! isset( $have[ $id . "\0" . $meta[1] . "\0" . md5( (string) $meta[2] ) ] ); } ) );
					if ( $missing ) $job['failed'] += self::insert_metas( $id, $missing );
				}
			}
			Cache::comments( $ids );
		}
		if ( $at < count( $chunks ) ) {
			$job['line'] = $at;
			return $job;
		}
		$job['line'] = 0;
		$job['part']++;
		return $job;
	}

	/** Devuelve su padre a las respuestas que subieron al primer nivel al borrar. */
	private static function reparent( array $job ) {
		global $wpdb;
		$files = glob( self::dir( $job['source'], false ) . '/reparent-*.php' );
		foreach ( (array) $files as $file ) {
			$moved = json_decode( (string) self::get_file( $file, false ), true );
			$by    = array();
			foreach ( is_array( $moved ) ? $moved : array() as $child => $parent ) {
				$parent = (int) $parent;
				$by[ isset( $job['map'][ $parent ] ) ? (int) $job['map'][ $parent ] : $parent ][] = (int) ( $job['map'][ (int) $child ] ?? $child );
			}
			foreach ( $by as $parent => $children ) {
				foreach ( array_chunk( $children, self::CHUNK ) as $chunk ) $wpdb->query( $wpdb->prepare( 'UPDATE ' . $wpdb->comments . ' SET comment_parent = %d WHERE comment_parent = 0 AND comment_ID IN (' . self::ids_sql( $chunk ) . ')', $parent ) );
				Cache::comments( $children );
			}
		}
		$job['phase'] = 'recount';
		return $job;
	}

	/** Cierra los comentarios de un tramo de contenidos y anota cómo estaban. */
	private static function close( array $job ) {
		global $wpdb;
		$types = self::closable_types( $job['products'] );
		$rows  = $types ? (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, comment_status, ping_status FROM {$wpdb->posts} WHERE ID > %d AND ID <= %d AND post_type IN ('" . implode( "','", array_map( 'esc_sql', $types ) ) . "') AND ( comment_status = 'open' OR ping_status = 'open' ) ORDER BY ID ASC LIMIT %d", (int) $job['cursor'], (int) $job['max_id'], 1000 ), ARRAY_A ) : array();
		if ( ! $rows ) {
			self::save_run( array( 'id' => $job['id'], 'parts' => $job['parts'], 'count' => $job['found'] ) );
			$job['phase'] = $job['found'] ? 'cache' : 'done';
			return $job['found'] ? $job : self::drop_empty( $job );
		}
		// Se anota cómo estaba cada contenido ANTES de cerrarlo. Si un intento anterior murió después de cerrar y antes de
		// avanzar, la parte ya existe: se une con lo nuevo (lo que ese intento cerró ya no sale en la consulta).
		$file  = self::part_path( $job['id'], 'posts', $job['part'] );
		$lines = array();
		foreach ( (array) self::read_part( $job['id'], 'posts', $job['part'], $job['compressed'] ) as $old ) $lines[ (int) $old['id'] ] = wp_json_encode( $old );
		foreach ( $rows as $row ) if ( ! isset( $lines[ (int) $row['ID'] ] ) ) $lines[ (int) $row['ID'] ] = wp_json_encode( array( 'id' => (int) $row['ID'], 'c' => (string) $row['comment_status'], 'p' => (string) $row['ping_status'] ) );
		if ( ! self::put_file( $file, implode( "\n", $lines ) . "\n", $job['compressed'] ) ) {
			return self::fail( $job, 'No se pudo escribir el registro para reabrir: no se cerró nada más.' );
		}
		$ids = array_map( 'intval', array_column( $rows, 'ID' ) );
		$wpdb->query( "UPDATE {$wpdb->posts} SET comment_status = 'closed', ping_status = 'closed' WHERE ID IN (" . self::ids_sql( $ids ) . ')' );
		foreach ( $ids as $id ) clean_post_cache( $id );
		$job['cursor'] = end( $ids );
		$job['parts']++;
		$job['part']++;
		$job['found'] = $job['done'] = (int) $job['found'] + count( $ids );
		$job['posts']  = count( $job['posts'] ) <= Cache::PER_POST_MAX ? array_values( array_unique( array_merge( $job['posts'], $ids ) ) ) : $job['posts'];
		return $job;
	}

	/** Tipos de contenido en los que «Cerrar en todo el sitio» actúa: los que admiten comentarios y los adjuntos. */
	public static function closable_types( $products ) {
		$types = array( 'attachment' );
		foreach ( get_post_types( array(), 'names' ) as $type ) if ( post_type_supports( $type, 'comments' ) ) $types[] = $type;
		$types = array_values( array_unique( $types ) );
		return $products ? $types : array_values( array_diff( $types, array( 'product' ) ) );
	}

	/** Vuelve a abrir lo que cerró «Cerrar en todo el sitio» (sólo lo que sigue cerrado). */
	private static function reopen( array $job ) {
		global $wpdb;
		if ( $job['part'] > $job['parts'] ) {
			$job['phase'] = 'cache';
			return $job;
		}
		$rows = self::read_part( $job['source'], 'posts', $job['part'], $job['compressed'] );
		if ( null === $rows ) {
			// Falta una parte: lo demás se reabre, pero el cierre no queda como «Deshecho».
			$job['failed']++;
			$job['part']++;
			return $job;
		}
		$by   = array();
		foreach ( (array) $rows as $row ) $by[ ( 'open' === $row['c'] ? 'open' : 'closed' ) . '|' . ( 'open' === $row['p'] ? 'open' : 'closed' ) ][] = (int) $row['id'];
		foreach ( $by as $pair => $ids ) {
			list( $c, $p ) = explode( '|', $pair );
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET comment_status = %s, ping_status = %s WHERE comment_status = 'closed' AND ID IN (" . self::ids_sql( $ids ) . ')', $c, $p ) );
			foreach ( $ids as $id ) clean_post_cache( $id );
			$job['done'] += count( $ids );
			if ( count( $job['posts'] ) <= Cache::PER_POST_MAX ) $job['posts'] = array_merge( $job['posts'], $ids );
		}
		$job['part']++;
		return $job;
	}

	/** Recalcula el número de comentarios de las entradas afectadas (de 200 en 200). */
	private static function recount( array $job ) {
		$slice = array_slice( $job['posts'], (int) $job['recount_at'], 200 );
		foreach ( $slice as $post_id ) if ( get_post( $post_id ) ) wp_update_comment_count_now( (int) $post_id );
		$job['recount_at'] += count( $slice );
		if ( $job['recount_at'] >= count( $job['posts'] ) ) $job['phase'] = 'cache';
		return $job;
	}

	private static function finish( array $job ) {
		Cache::comments( array() );
		Cache::purge_pages( $job['posts'] );
		$job['phase'] = 'done';
		if ( 'clean' === $job['kind'] || 'close' === $job['kind'] ) self::save_run( array( 'id' => $job['id'], 'status' => 'ready', 'count' => $job['found'], 'removed' => $job['done'], 'finished' => time() ) );
		elseif ( ! empty( $job['failed'] ) ) {
			// Algo no se pudo restaurar: el respaldo sigue disponible para reintentar (lo ya restaurado no se duplica).
			$job['error'] = sprintf( 'No se pudieron restaurar %d filas; el respaldo sigue disponible para reintentar «Deshacer».', (int) $job['failed'] );
			self::save_run( array( 'id' => $job['source'], 'status' => 'failed', 'restored' => $job['done'] ) );
		} else self::save_run( array( 'id' => $job['source'], 'status' => 'restored', 'restored' => $job['done'], 'restored_at' => time() ) );
		if ( class_exists( __NAMESPACE__ . '\\Stats', false ) ) Stats::schedule_refresh();
		return $job;
	}

	/* ------------------------------------------------------------------ Filas */

	/** Una fila del respaldo lista para insertar (sólo columnas con nombre válido). */
	public static function row( array $row ) {
		$out = array();
		foreach ( $row as $key => $value ) if ( preg_match( '/^[A-Za-z0-9_]+$/', (string) $key ) ) $out[ $key ] = null === $value ? '' : (string) $value;
		return $out;
	}

	/** Una respuesta cuyo padre se restauró con otro ID apunta al ID nuevo (los padres van antes: IDs menores). */
	public static function remap_parent( array $row, array $map ) {
		$parent = (int) ( $row['comment_parent'] ?? 0 );
		if ( $parent && isset( $map[ $parent ] ) ) $row['comment_parent'] = (int) $map[ $parent ];
		return $row;
	}

	/**
	 * Inserta comentarios con su ID de 100 en 100; si la consulta grande falla (max_allowed_packet, una fila rara), los
	 * vuelve a intentar uno por uno. Devuelve los IDs que quedaron guardados.
	 */
	private static function insert_rows( array $rows ) {
		global $wpdb;
		if ( ! $rows ) return array();
		$columns = array_keys( $rows[0] );
		$place   = '(' . implode( ',', array_fill( 0, count( $columns ), '%s' ) ) . ')';
		$values  = array();
		$args    = array();
		foreach ( $rows as $row ) {
			$values[] = $place;
			foreach ( $columns as $column ) $args[] = $row[ $column ] ?? '';
		}
		$ok    = $wpdb->query( $wpdb->prepare( 'INSERT INTO ' . $wpdb->comments . ' (' . implode( ',', $columns ) . ') VALUES ' . implode( ',', $values ), $args ) );
		$saved = array();
		if ( false !== $ok && (int) $ok === count( $rows ) ) {
			foreach ( $rows as $row ) $saved[ (int) $row['comment_ID'] ] = true;
			return $saved;
		}
		$ids      = array_map( static function ( $row ) { return (int) $row['comment_ID']; }, $rows );
		$there    = array_flip( array_map( 'intval', (array) $wpdb->get_col( 'SELECT comment_ID FROM ' . $wpdb->comments . ' WHERE comment_ID IN (' . self::ids_sql( $ids ) . ')' ) ) );
		foreach ( $rows as $row ) {
			$id = (int) $row['comment_ID'];
			if ( isset( $there[ $id ] ) || false !== $wpdb->insert( $wpdb->comments, $row ) ) $saved[ $id ] = true;
		}
		return $saved;
	}

	/** Lleva al trabajo (y lo guarda) las entradas cuyo número de comentarios habrá que recalcular. */
	private static function note_posts( array $job, array $post_ids ) {
		$before       = count( $job['posts'] );
		$job['posts'] = array_values( array_unique( array_merge( $job['posts'], array_map( 'intval', $post_ids ) ) ) );
		return count( $job['posts'] ) !== $before ? self::save_job( $job ) : $job;
	}

	/** Inserta las metas de un comentario; devuelve cuántas no se pudieron guardar (con reintento una por una). */
	private static function insert_metas( $comment_id, $metas ) {
		global $wpdb;
		$failed = 0;
		foreach ( array_chunk( (array) $metas, 200 ) as $chunk ) {
			$values = array();
			$args   = array();
			foreach ( $chunk as $meta ) {
				$values[] = '(%d,%s,%s)';
				array_push( $args, (int) $comment_id, (string) $meta[1], (string) $meta[2] );
			}
			if ( false !== $wpdb->query( $wpdb->prepare( 'INSERT INTO ' . $wpdb->commentmeta . ' (comment_id, meta_key, meta_value) VALUES ' . implode( ',', $values ), $args ) ) ) continue;
			foreach ( $chunk as $meta ) if ( false === $wpdb->insert( $wpdb->commentmeta, array( 'comment_id' => (int) $comment_id, 'meta_key' => (string) $meta[1], 'meta_value' => (string) $meta[2] ) ) ) $failed++;
		}
		return $failed;
	}

	/* ------------------------------------------------------------------ Archivos */

	/**
	 * Carpeta de los respaldos de este sitio (o la de un trabajo). Se elige una vez y se recuerda:
	 *  1. `DIGITALISIMO_SECURITY_BACKUP_DIR` si está definida;
	 *  2. fuera de la carpeta pública: junto a la instalación (`dirname( ABSPATH )`), si se puede escribir y no queda
	 *     dentro de DOCUMENT_ROOT;
	 *  3. si no, dentro de uploads, con un nombre al azar.
	 * En los tres casos cada archivo es un .php que empieza con `exit` y guarda los datos en base64 dentro de un
	 * comentario (el base64 no puede cerrar el comentario ni abrir PHP): aunque el servidor no respete .htaccess
	 * (OpenLiteSpeed, nginx), pedirlo por la web no muestra nada. Además lleva .htaccess, web.config e index.php.
	 */
	public static function dir( $run = '', $create = true ) {
		$base = (string) get_option( self::FOLDER, '' );
		if ( '' === $base || ! is_dir( $base ) ) {
			$base = self::choose_base();
			update_option( self::FOLDER, $base, false );
		}
		$run = preg_replace( '/[^a-z0-9-]/', '', (string) $run );
		return '' === $run ? $base : $base . '/' . $run;
	}

	private static function choose_base() {
		$token = strtolower( wp_generate_password( 24, false, false ) );
		$site  = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;
		if ( defined( 'DIGITALISIMO_SECURITY_BACKUP_DIR' ) && is_string( DIGITALISIMO_SECURITY_BACKUP_DIR ) && '' !== DIGITALISIMO_SECURITY_BACKUP_DIR ) {
			$dir = rtrim( DIGITALISIMO_SECURITY_BACKUP_DIR, '/' ) . '/comentarios-' . $site . '-' . $token;
			if ( wp_mkdir_p( $dir ) ) return $dir;
		}
		$docroot = isset( $_SERVER['DOCUMENT_ROOT'] ) ? realpath( (string) $_SERVER['DOCUMENT_ROOT'] ) : false;
		$parent  = realpath( dirname( rtrim( ABSPATH, '/' ) ) );
		if ( $docroot && $parent && 0 !== strpos( $parent . '/', rtrim( $docroot, '/' ) . '/' ) && @is_writable( $parent ) ) {
			$dir = $parent . '/digitalisimo-security-privado/comentarios-' . $site . '-' . $token;
			if ( wp_mkdir_p( $dir ) ) return $dir;
		}
		$uploads = wp_upload_dir( null, false );
		return rtrim( (string) $uploads['basedir'], '/' ) . '/digitalisimo-security/comentarios-' . $token;
	}

	private static function ensure_dir( $run ) {
		$dir = self::dir( $run );
		if ( ! wp_mkdir_p( $dir ) ) return new \WP_Error( 'digitalisimo_comments_dir', 'No se pudo crear la carpeta del respaldo: no se borró nada.' );
		// La carpeta del trabajo, la de los respaldos del sitio y la de arriba (privada o de uploads): todas con su index.php.
		foreach ( array( dirname( dirname( $dir ) ), dirname( $dir ), $dir ) as $path ) {
			if ( ! file_exists( $path . '/index.php' ) ) @file_put_contents( $path . '/index.php', "<?php\n// Silencio.\n" );
			if ( ! file_exists( $path . '/.htaccess' ) ) @file_put_contents( $path . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
			if ( ! file_exists( $path . '/web.config' ) ) @file_put_contents( $path . '/web.config', "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n" );
		}
		return true;
	}

	public static function part_path( $run, $kind, $n ) {
		return self::dir( $run, false ) . '/' . $kind . '-' . str_pad( (string) (int) $n, 6, '0', STR_PAD_LEFT ) . '.php';
	}

	/** Cabecera de cada archivo del respaldo: corta cualquier ejecución por la web antes de llegar a los datos. */
	const FILE_HEAD = "<?php exit; /* DIGITALÍSIMO Seguridad: respaldo privado.\n";
	const FILE_TAIL = "*/\n";

	/** Escribe un archivo del respaldo (comprimido si se puede) por nombre temporal y renombrado; false si falla. */
	private static function put_file( $path, $data, $compressed ) {
		$payload = $compressed ? gzencode( (string) $data, 6 ) : (string) $data;
		if ( false === $payload ) return false;
		$tmp   = $path . '.tmp';
		$bytes = @file_put_contents( $tmp, self::FILE_HEAD . chunk_split( base64_encode( $payload ), 76, "\n" ) . self::FILE_TAIL );
		if ( false === $bytes || ! @rename( $tmp, $path ) ) {
			@unlink( $tmp );
			return false;
		}
		return true;
	}

	/** Los bytes guardados (el gzip, si $raw) o el texto, de un archivo del respaldo; null si falta o está dañado. */
	private static function get_file( $path, $compressed, $raw = false ) {
		if ( ! is_file( $path ) ) return null;
		$text = (string) file_get_contents( $path );
		if ( 0 !== strpos( $text, self::FILE_HEAD ) ) return null;
		$body    = substr( $text, strlen( self::FILE_HEAD ), - strlen( self::FILE_TAIL ) );
		$payload = base64_decode( str_replace( "\n", '', $body ), true );
		if ( false === $payload ) return null;
		if ( $raw || ! $compressed ) return $payload;
		$data = gzdecode( $payload );
		return false === $data ? null : $data;
	}

	/** Lee una parte entera (unas 2,000 líneas): lista de líneas decodificadas, o null si falta. */
	private static function read_part( $run, $kind, $n, $compressed ) {
		$data = self::get_file( self::part_path( $run, $kind, $n ), $compressed );
		if ( null === $data ) return null;
		$rows = array();
		foreach ( explode( "\n", $data ) as $line ) {
			if ( '' === trim( $line ) ) continue;
			$row = json_decode( $line, true );
			if ( is_array( $row ) ) $rows[] = isset( $row['c'] ) ? self::decode_line( $row ) : $row;
		}
		return $rows;
	}

	private static function append_reparent( $run, $part, array $moved ) {
		$path = self::dir( $run, false ) . '/reparent-' . str_pad( (string) (int) $part, 6, '0', STR_PAD_LEFT ) . '.php';
		$old  = json_decode( (string) self::get_file( $path, false ), true );
		$old  = is_array( $old ) ? $old : array();
		foreach ( $moved as $child => $parent ) if ( ! isset( $old[ $child ] ) ) $old[ $child ] = $parent;
		return self::put_file( $path, wp_json_encode( $old ), false );
	}

	private static function size( $run ) {
		$bytes = 0;
		foreach ( (array) glob( self::dir( $run, false ) . '/*' ) as $file ) $bytes += (int) @filesize( $file );
		return $bytes;
	}

	/** '' si hay espacio para un respaldo de unos $bytes; si no, el motivo. */
	private static function space_problem( $bytes ) {
		if ( ! function_exists( 'disk_free_space' ) ) return '';
		$free = @disk_free_space( dirname( self::dir() ) );
		if ( false === $free || null === $free ) return '';
		$need = (int) ( $bytes / 2 ) + 50 * 1024 * 1024;
		return $free < $need ? sprintf( 'No hay espacio en disco para el respaldo (hacen falta unos %d MB y quedan %d MB): no se borró nada.', (int) ceil( $need / 1048576 ), (int) floor( $free / 1048576 ) ) : '';
	}

	/** Partes del respaldo de una limpieza, en orden. */
	public static function files( $run_id ) {
		$run = self::run( $run_id );
		if ( ! $run || 'clean' !== $run['kind'] ) return array();
		$out = array();
		for ( $n = 1; $n <= (int) $run['parts']; $n++ ) {
			$path = self::part_path( $run['id'], 'part', $n );
			if ( is_file( $path ) ) $out[] = $path;
		}
		return $out;
	}

	/** El respaldo de una limpieza como un solo archivo: los gzip de cada parte, uno tras otro (gunzip los lee juntos). */
	public static function download_bytes( $run_id, $callback ) {
		$run = self::run( $run_id );
		if ( ! $run || 'clean' !== $run['kind'] ) return false;
		foreach ( self::files( $run_id ) as $path ) {
			$bytes = self::get_file( $path, ! empty( $run['compressed'] ), true );
			if ( null !== $bytes ) call_user_func( $callback, $bytes );
		}
		return true;
	}

	/** Manda el respaldo de un trabajo como un solo archivo para descargar. */
	public static function stream( $run_id ) {
		$run = self::run( $run_id );
		if ( ! $run || 'clean' !== $run['kind'] ) return false;
		$compressed = ! empty( $run['compressed'] );
		nocache_headers();
		header( 'Content-Type: ' . ( $compressed ? 'application/gzip' : 'application/x-ndjson' ) );
		header( 'Content-Disposition: attachment; filename="comentarios-' . sanitize_file_name( $run['id'] ) . '.jsonl' . ( $compressed ? '.gz' : '' ) . '"' );
		header( 'X-Robots-Tag: noindex' );
		while ( ob_get_level() > 0 ) ob_end_clean();
		return self::download_bytes( $run_id, static function ( $bytes ) { echo $bytes; } ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- descarga binaria.
	}

	/** Borra un respaldo (sus archivos y su fila), salvo el que usa el trabajo en curso. */
	public static function forget( $run_id ) {
		$job = self::job();
		if ( self::running( $job ) && in_array( $run_id, array( $job['id'], $job['source'] ), true ) ) return false;
		self::remove_run( $run_id );
		return true;
	}

	private static function remove_run( $run_id ) {
		$dir = self::dir( $run_id, false );
		if ( '' !== preg_replace( '/[^a-z0-9-]/', '', (string) $run_id ) && is_dir( $dir ) ) {
			foreach ( (array) glob( $dir . '/*' ) as $file ) @unlink( $file );
			foreach ( array( '.htaccess', 'index.php', 'web.config' ) as $file ) @unlink( $dir . '/' . $file );
			@rmdir( $dir );
		}
		update_option( self::RUNS, array_values( array_filter( self::runs(), static function ( $run ) use ( $run_id ) { return (string) $run['id'] !== (string) $run_id; } ) ), false );
	}

	/** Tarea diaria: borra los respaldos de más de KEEP_DAYS días. */
	public static function expire() {
		// Archivos temporales que dejó una petición que murió a mitad de escribir (más de una hora).
		foreach ( (array) glob( self::dir() . '/*/*.tmp' ) as $tmp ) if ( @filemtime( $tmp ) < time() - HOUR_IN_SECONDS ) @unlink( $tmp );
		foreach ( self::runs() as $run ) if ( 'running' !== ( $run['status'] ?? '' ) && (int) $run['date'] < time() - self::KEEP_DAYS * DAY_IN_SECONDS ) self::forget( $run['id'] );
	}

	/* ------------------------------------------------------------------ Candado y segundo plano */

	private static function refusal() {
		return class_exists( '\\Digitalisimo_Same_Site', false ) ? (string) \Digitalisimo_Same_Site::refusal( 'Limpiar' ) : '';
	}

	/** Candado de un tramo (comparar y cambiar en la tabla de opciones, válido 120 s). Devuelve su ficha o false. */
	private static function lock() {
		global $wpdb;
		$now = time();
		add_option( self::LOCK, '', '', false );
		// get_col y no get_var: wpdb::get_var() devuelve null también para un valor vacío (el candado libre).
		$rows = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
		if ( ! $rows ) return false;
		$current = (string) $rows[0];
		if ( '' !== (string) $current ) {
			$parts = explode( '|', (string) $current );
			if ( (int) ( $parts[1] ?? 0 ) > $now ) return false;
		}
		$mine = wp_generate_password( 12, false, false ) . '|' . ( $now + 120 );
		$ok   = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $mine, self::LOCK, (string) $current ) );
		wp_cache_delete( self::LOCK, 'options' );
		return 1 === (int) $ok ? $mine : false;
	}

	private static function unlock( $token ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = '' WHERE option_name = %s AND option_value = %s", self::LOCK, (string) $token ) );
		wp_cache_delete( self::LOCK, 'options' );
	}

	/** Pide un tramo en segundo plano (la cola de tareas de la tienda si está, o WP-Cron). */
	public static function schedule( $delay = 60 ) {
		if ( function_exists( 'as_schedule_single_action' ) && function_exists( 'as_has_scheduled_action' ) ) {
			if ( ! as_has_scheduled_action( self::HOOK, array(), 'digitalisimo-security' ) ) as_schedule_single_action( time() + (int) $delay, self::HOOK, array(), 'digitalisimo-security' );
			return;
		}
		if ( ! wp_next_scheduled( self::HOOK ) ) wp_schedule_single_event( time() + (int) $delay, self::HOOK );
	}

	/** Tramo de fondo: si la barra de progreso está avanzando (tramo hace menos de 30 s), sólo vuelve a citarse. */
	public static function background() {
		$job = self::job();
		if ( ! self::running( $job ) ) return;
		if ( time() - (int) ( $job['updated'] ?? 0 ) < 30 ) {
			self::schedule( 60 );
			return;
		}
		self::step( 20 );
	}

	/** Progreso para la pantalla, el MCP y WP-CLI. */
	public static function progress( $job = null ) {
		$job = null === $job ? self::job() : $job;
		if ( empty( $job['id'] ) ) return array( 'running' => false, 'phase' => '', 'percent' => 0, 'message' => '' );
		$phase   = (string) $job['phase'];
		$percent = 0;
		if ( 'export' === $phase ) $percent = (int) min( 45, 45 * ( (int) $job['cursor'] / max( 1, (int) $job['max_id'] ) ) );
		elseif ( 'delete' === $phase ) $percent = 45 + (int) ( 45 * ( ( (int) $job['part'] - 1 ) / max( 1, (int) $job['parts'] ) ) );
		elseif ( 'restore' === $phase || 'reopen' === $phase ) $percent = (int) ( 90 * ( ( (int) $job['part'] - 1 ) / max( 1, (int) $job['parts'] ) ) );
		elseif ( 'close' === $phase ) $percent = (int) min( 90, 90 * ( (int) $job['cursor'] / max( 1, (int) $job['max_id'] ) ) );
		elseif ( in_array( $phase, array( 'reparent', 'recount', 'cache' ), true ) ) $percent = 92 + (int) ( 6 * ( (int) $job['recount_at'] / max( 1, count( $job['posts'] ) ) ) );
		elseif ( 'done' === $phase ) $percent = 100;
		$texts = array(
			'export'   => sprintf( 'Respaldando: %s comentarios guardados (revisados %s).', number_format_i18n( (int) $job['found'] ), number_format_i18n( (int) $job['scanned'] ) ),
			'delete'   => sprintf( 'Borrando: %s de %s.', number_format_i18n( (int) $job['done'] ), number_format_i18n( (int) $job['found'] ) ),
			'restore'  => sprintf( 'Restaurando: %s comentarios.', number_format_i18n( (int) $job['done'] ) ),
			'reparent' => 'Devolviendo las respuestas a su lugar.',
			'close'    => sprintf( 'Cerrando: %s contenidos.', number_format_i18n( (int) $job['done'] ) ),
			'reopen'   => sprintf( 'Reabriendo: %s contenidos.', number_format_i18n( (int) $job['done'] ) ),
			'recount'  => 'Recalculando el número de comentarios de cada entrada.',
			'cache'    => 'Vaciando la caché.',
			'done'     => self::done_text( $job ),
			'failed'   => 'Se detuvo: ' . (string) $job['error'],
		);
		return array(
			'running' => self::running( $job ),
			'id'      => (string) $job['id'],
			'kind'    => (string) $job['kind'],
			'filter'  => (string) $job['filter'],
			'phase'   => $phase,
			'percent' => $percent,
			'found'   => (int) $job['found'],
			'done'    => (int) $job['done'],
			'error'   => (string) $job['error'],
			'busy'    => ! empty( $job['busy'] ),
			'message' => $texts[ $phase ] ?? '',
		);
	}

	private static function done_text( array $job ) {
		switch ( $job['kind'] ) {
			case 'clean':
				return $job['found'] ? sprintf( 'Listo: se borraron %s comentarios. El respaldo queda %d días para descargarlo o deshacer.', number_format_i18n( (int) $job['done'] ), self::KEEP_DAYS ) : 'No había comentarios que limpiar con ese filtro.';
			case 'undo':
				return sprintf( 'Listo: se restauraron %s comentarios.', number_format_i18n( (int) $job['done'] ) );
			case 'close':
				return $job['found'] ? sprintf( 'Listo: se cerraron los comentarios de %s contenidos. Puedes reabrirlos desde la lista de respaldos.', number_format_i18n( (int) $job['done'] ) ) : 'No había contenidos con los comentarios abiertos.';
			case 'reopen':
				return sprintf( 'Listo: se reabrieron %s contenidos.', number_format_i18n( (int) $job['done'] ) );
		}
		return 'Listo.';
	}
}
