<?php
defined( 'ABSPATH' ) || exit;

/**
 * Espacio en el disco y qué entra en el respaldo (docs/BACKUPS.md, «Otros sitios dentro de la carpeta» y «Espacio antes
 * de respaldar»).
 *
 * - Otros sitios: por omisión el respaldo completo deja fuera las subcarpetas que son otra instalación de WordPress
 *   (Digitalisimo_Backups_Exclusions::other_installation()). El ajuste «Incluir otros sitios que están dentro de esta
 *   carpeta» (apagado) las vuelve a meter. Es de toda la instalación: `sitemeta` en una red, `options` en un sitio.
 * - Espacio: antes de crear un respaldo (manual, de una automatización o antes de actualizar) se estima lo que ocupará y
 *   se compara con lo libre en el disco del almacén (y con lo que el hosting diga que queda de la cuota, si lo dice: filtro
 *   `digitalisimo_backups_quota_free`, en bytes). Si no cabe con holgura (FACTOR × estimado + MARGIN) no se crea y el
 *   trabajo falla con el motivo en llano, que también va por el correo de avisos de fallos. Dos momentos: al empezar
 *   (sólo la base de datos, que es lo primero que se escribe) y con el inventario de archivos terminado, antes de escribir
 *   el ZIP (archivos que entran más el SQL ya exportado; el doble si se cifra, porque el ZIP y el DGBK conviven un
 *   momento; un incremental, sólo el SQL, porque sus archivos dependen de lo que cambió). Si el servidor no deja medir
 *   (disk_free_space() deshabilitado o sin respuesta) nunca se bloquea: se anota y la pantalla lo dice. La copia previa
 *   a una restauración no pasa por aquí: tiene su propio mínimo y la restauración, su propia comprobación de espacio.
 * - Ajustes: con lo que guardan las automatizaciones activas y el respaldo antes de actualizar, cuánto ocuparían los
 *   respaldos (según el último) frente a lo libre.
 */
final class Digitalisimo_Backups_Space {
	const OPTION = 'digitalisimo_backups_files';
	const ACTION_SAVE = 'digitalisimo_backups_save_files';
	/** Holgura: 1,2 veces lo estimado más 500 MB que quedan libres para que el sitio siga funcionando. */
	const FACTOR = 1.2;
	const MARGIN = 524288000;

	public static function init() {
		add_action( 'admin_post_' . self::ACTION_SAVE, array( __CLASS__, 'save' ) );
	}

	/* ------------------------------------------------------------------ Otros sitios */

	/** «Incluir otros sitios que están dentro de esta carpeta»: apagado por omisión. */
	public static function include_other_sites() {
		$saved = Digitalisimo_Backups_Keys::get( self::OPTION, array() );
		return is_array( $saved ) && ! empty( $saved['include_other_sites'] );
	}
	/** Las carpetas de otros sitios que dejó fuera un respaldo (fila del historial), en llano; vacío si ninguna. */
	public static function other_sites_text( $row ) {
		$sites = is_array( $row ) && is_array( $row['other_sites'] ?? null ) ? $row['other_sites'] : array();
		$folders = array_values( array_filter( array_map( 'strval', (array) ( $sites['folders'] ?? array() ) ), 'strlen' ) );
		$count = max( count( $folders ), (int) ( $sites['count'] ?? 0 ) );
		if ( ! $count ) return '';
		// En una línea de la pantalla (≤ 140 caracteres): las carpetas que quepan y «…».
		$head = 'Se ' . ( 1 === $count ? 'dejó fuera 1 carpeta porque es otro sitio' : 'dejaron fuera ' . $count . ' carpetas porque son otros sitios' ) . ': ';
		$shown = array();
		foreach ( $folders as $folder ) {
			$next = array_merge( $shown, array( '/' . trim( $folder, '/' ) ) );
			$text = $head . implode( ', ', $next ) . ( $count > count( $next ) ? '…' : '' ) . '.';
			if ( $shown && ( function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text ) ) > 140 ) break;
			$shown = $next;
		}
		return $head . implode( ', ', $shown ) . ( $count > count( $shown ) ? '…' : '' ) . '.';
	}
	/** Lo que el historial guarda de los otros sitios de un trabajo terminado (su punto de control de «pack»). */
	public static function history_value( array $job ) {
		$folders = array_values( array_filter( array_map( 'strval', (array) ( $job['checkpoint']['pack']['other_sites'] ?? array() ) ), 'strlen' ) );
		if ( ! $folders ) return null;
		$count = (int) ( $job['checkpoint']['pack']['other_sites_count'] ?? 0 );
		return array( 'count' => max( $count, count( $folders ) ), 'folders' => $folders );
	}

	/* ------------------------------------------------------------------ Espacio */

	/** Bytes libres para los respaldos en $path (el menor entre el disco y la cuota, si se sabe), o null si no se pudo medir. */
	public static function free_space( $path ) {
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( (string) $path ) : false;
		$free = is_numeric( $free ) ? (float) $free : null;
		if ( function_exists( 'apply_filters' ) ) {
			$free = apply_filters( 'digitalisimo_backups_backup_free_space', $free, $path );
			// Lo que queda de la cuota de la cuenta (bytes), si el hosting sabe decirlo: manda el menor.
			$quota = apply_filters( 'digitalisimo_backups_quota_free', null, $path );
			if ( is_numeric( $quota ) ) $free = is_numeric( $free ) ? min( (float) $free, (float) $quota ) : (float) $quota;
		}
		return is_numeric( $free ) ? max( 0.0, (float) $free ) : null;
	}
	/** Bytes que tienen que quedar libres para crear algo que ocupará $estimate. */
	public static function needed( $estimate ) { return (int) ceil( self::FACTOR * max( 0, (float) $estimate ) ) + self::MARGIN; }
	/**
	 * Al empezar un respaldo (fase «preflight»): cabe al menos la base de datos con holgura. Lanza el error permanente
	 * con el motivo; devuelve 'ok' o 'unknown' (no se pudo medir).
	 */
	public static function check_start( array $spec, $dir ) {
		if ( ! empty( $spec['inline'] ) ) return 'ok';
		$free = self::free_space( $dir );
		if ( null === $free ) return 'unknown';
		$estimate = self::database_estimate();
		if ( $free < self::needed( $estimate ) ) throw new Digitalisimo_Backups_Permanent_Error( self::too_small_text( $estimate, $free, false, true ) );
		return 'ok';
	}
	/**
	 * Con el inventario terminado y antes de escribir el ZIP: lo que entra ($files bytes) más el SQL ya exportado
	 * ($sql bytes), el doble si se cifra. Lanza el error permanente; devuelve 'ok' o 'unknown'.
	 */
	public static function check_package( array $job, $sql, $files, $sites_included = false ) {
		$spec = (array) ( $job['spec'] ?? array() );
		if ( ! empty( $spec['inline'] ) ) return 'ok';
		$free = self::free_space( Digitalisimo_Backups::storage_directory() );
		if ( null === $free ) return 'unknown';
		$estimate = max( 0, (int) $sql ) + max( 0, (int) $files );
		if ( Digitalisimo_Backups::job_encrypts( $spec ) ) $estimate *= 2;
		if ( $free < self::needed( $estimate ) ) throw new Digitalisimo_Backups_Permanent_Error( self::too_small_text( $estimate, $free, (bool) $sites_included, false ) );
		return 'ok';
	}
	public static function unknown_text() { return 'No se pudo medir el espacio libre de este servidor (disk_free_space() está deshabilitado): el respaldo se hizo sin comprobar si cabía.'; }
	private static function too_small_text( $estimate, $free, $sites_included, $database_only ) {
		$text = 'No se creó el respaldo: no cabe en el disco. ' . ( $database_only ? 'Sólo la base de datos ocupará unos ' : 'Ocupará unos ' ) . self::size( $estimate ) . '; con la holgura para que el sitio siga funcionando hacen falta ' . self::size( self::needed( $estimate ) ) . ' libres y quedan ' . self::size( $free ) . '. Libera espacio: borra respaldos viejos, conserva menos en «Ajustes» o guárdalos sólo en un destino remoto.';
		if ( $sites_included ) $text .= ' Además incluyes los otros sitios que están dentro de esta carpeta: puedes dejarlos fuera en «Ajustes → Espacio y qué se respalda».';
		return $text;
	}
	/** Tamaño aproximado de la base de datos que se exportará: sus datos sin los índices, que el volcado no lleva (0 si no se sabe). */
	private static function database_estimate() {
		global $wpdb;
		try {
			// SQLite (Playground y el plugin oficial): el archivo de la base.
			if ( defined( 'DB_ENGINE' ) && 'sqlite' === strtolower( (string) DB_ENGINE ) ) return defined( 'FQDB' ) ? max( 0, (int) @filesize( (string) FQDB ) ) : 0;
			if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'prepare' ) || ! defined( 'DB_NAME' ) ) return 0;
			$like = method_exists( $wpdb, 'esc_like' ) ? $wpdb->esc_like( (string) $wpdb->base_prefix ) . '%' : (string) $wpdb->base_prefix . '%';
			$bytes = $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(DATA_LENGTH) FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME LIKE %s', DB_NAME, $like ) );
			return is_numeric( $bytes ) ? max( 0, (int) $bytes ) : 0;
		} catch ( Throwable $e ) {
			return 0;
		}
	}
	/** «1,2 GB» o «350 MB». */
	public static function size( $bytes ) {
		$bytes = max( 0, (float) $bytes );
		return $bytes >= 1073741824 ? number_format( $bytes / 1073741824, 1, ',', '.' ) . ' GB' : number_format( $bytes / 1048576, 0, ',', '.' ) . ' MB';
	}

	/**
	 * Cuánto ocuparían los respaldos que se guardan: el último respaldo completo de esta instalación por cada uno que
	 * conservan las automatizaciones activas con copia en este servidor y el respaldo antes de actualizar (si está
	 * prendido), frente a lo libre más lo que ya ocupan los respaldos del almacén.
	 * Devuelve `free` (null: no se pudo medir), `kept`, `each`, `total`, `used` y `over`.
	 */
	public static function projection( array $history ) {
		$dir = Digitalisimo_Backups::storage_directory();
		$out = array( 'free' => self::free_space( $dir ), 'kept' => 0, 'each' => 0, 'total' => 0, 'used' => 0, 'over' => false );
		foreach ( $history as $row ) {
			if ( ! is_array( $row ) || ! in_array( (string) ( $row['scope'] ?? '' ), array( 'installation', 'network' ), true ) || Digitalisimo_Backups::is_uploaded_row( $row ) ) continue;
			$chain = Digitalisimo_Backups_Chain::row_chain( $row );
			if ( $chain && $chain['sequence'] > 0 ) continue;
			$out['each'] = max( 0, (int) ( $row['size'] ?? 0 ) );
			break;
		}
		foreach ( Digitalisimo_Backups::policies() as $policy ) {
			if ( 'full' !== ( $policy['type'] ?? '' ) || empty( $policy['enabled'] ) || 'disabled' === ( $policy['schedule'] ?? 'disabled' ) ) continue;
			if ( 'local' !== ( $policy['destination'] ?? 'local' ) && ! empty( $policy['remote_only'] ) ) continue;
			$out['kept'] += max( 1, (int) ( $policy['retain'] ?? 1 ) );
		}
		$pre = Digitalisimo_Backups_Pre_Update::settings();
		foreach ( array_keys( Digitalisimo_Backups_Pre_Update::TYPES ) as $type ) {
			if ( 'off' === ( $pre[ $type ] ?? 'off' ) ) continue;
			$out['kept'] += Digitalisimo_Backups_Pre_Update::RETAIN;
			break;
		}
		foreach ( array( '*.zip', '*.dgbk' ) as $pattern ) foreach ( (array) glob( rtrim( $dir, '/\\' ) . '/' . $pattern ) as $file ) if ( is_file( $file ) && ! is_link( $file ) ) $out['used'] += (int) @filesize( $file );
		$out['total'] = $out['kept'] * $out['each'];
		if ( null !== $out['free'] && $out['each'] > 0 ) $out['over'] = $out['total'] + self::MARGIN > $out['free'] + $out['used'];
		return $out;
	}
	/** La línea de espacio de «Ajustes», en llano. */
	public static function projection_text( array $projection ) {
		if ( null === $projection['free'] ) return 'No se pudo medir el espacio libre (disk_free_space() deshabilitado): los respaldos se crean sin comprobar si caben.';
		if ( $projection['each'] <= 0 || $projection['kept'] <= 0 ) return 'Quedan ' . self::size( $projection['free'] ) . ' libres en el disco de los respaldos.';
		$text = 'Con lo que guardas, los respaldos ocuparían unos ' . self::size( $projection['total'] ) . ' y te quedan ' . self::size( $projection['free'] ) . ' libres (' . $projection['kept'] . ' como el último).';
		if ( $projection['over'] ) $text .= ' No alcanza: conserva menos o libera espacio.';
		return $text;
	}

	/* ------------------------------------------------------------------ Ajustes */

	public static function panel( $network, array $history ) {
		echo '<section class="digitalisimo-backups-card" id="digitalisimo-backups-section-space"><h2>Espacio y qué se respalda</h2>';
		if ( is_multisite() && ! $network && ! is_main_site() ) { echo '<p>Lo que entra en los respaldos es de toda la red: se configura desde la administración de red o desde el sitio principal.</p></section>'; return; }
		$projection = self::projection( $history );
		// Sobre el límite: un aviso que se ve entero; si no, una línea (plegada si fuera larga).
		echo $projection['over'] ? '<p class="notice notice-warning inline digitalisimo-backups-space-over">' . esc_html( self::projection_text( $projection ) ) . '</p>' : Digitalisimo_Backups::help_html( self::projection_text( $projection ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- help_html() escapa.
		$last = null;
		foreach ( $history as $row ) if ( is_array( $row ) && in_array( (string) ( $row['scope'] ?? '' ), array( 'installation', 'network' ), true ) && ! Digitalisimo_Backups::is_uploaded_row( $row ) ) { $last = $row; break; }
		$sites = $last ? self::other_sites_text( $last ) : '';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION_SAVE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_SAVE ) . '">' . Digitalisimo_Backups::return_field( 'settings', 'space' );
		if ( $network ) echo '<input type="hidden" name="digitalisimo_backups_network" value="1">';
		echo '<p><label><input type="checkbox" name="digitalisimo_backups_files[include_other_sites]" value="1"' . checked( self::include_other_sites(), true, false ) . '> Incluir otros sitios que están dentro de esta carpeta</label></p>';
		echo '<p class="description">Apagado, se dejan fuera las subcarpetas que son otro WordPress; restaurar nunca las toca.</p>';
		if ( '' !== $sites ) echo '<p class="description">' . esc_html( $sites ) . '</p>';
		echo '<p><button class="button button-primary">Guardar</button></p></form></section>';
	}
	public static function save() {
		if ( ! Digitalisimo_Backups::can_manage_backups() ) wp_die( 'No autorizado.' );
		check_admin_referer( self::ACTION_SAVE );
		if ( is_multisite() && ! is_main_site() ) Digitalisimo_Backups::redirect( false, 'Lo que entra en los respaldos se configura desde la administración de red o el sitio principal.', null, 'settings' );
		$input = isset( $_POST['digitalisimo_backups_files'] ) && is_array( $_POST['digitalisimo_backups_files'] ) ? wp_unslash( $_POST['digitalisimo_backups_files'] ) : array();
		$include = ! empty( $input['include_other_sites'] );
		Digitalisimo_Backups_Keys::put( self::OPTION, array( 'include_other_sites' => $include ) );
		Digitalisimo_Backups::redirect( true, $include ? 'Guardado: los respaldos incluirán los otros sitios que están dentro de esta carpeta.' : 'Guardado: los respaldos dejarán fuera los otros sitios que están dentro de esta carpeta.' );
	}
}
