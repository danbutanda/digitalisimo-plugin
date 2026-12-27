<?php
/**
 * Al desinstalar DIGITALÍSIMO Elements (borrar el plugin, no desactivarlo): se quita lo que deja la marca propia
 * (docs/MARCA_PROPIA.md), en cada sitio y en la red, con el mismo patrón que IA Tools (uninstall.php, sitio por sitio):
 * - el interruptor: `digitalisimo_elements_marca` (cada sitio) y `digitalisimo_elements_marca_network` (la red);
 * - la cuenta de uso del MCP viejo: `digitalisimo_elements_mcp_legacy`;
 * - el transitorio de complementos de terceros: `digitalisimo_elements_marca_addons`;
 * - del paquete transformado, el registro de despliegues fallidos (`digitalisimo_elements_marca_despliegue`), la versión de la última purga de cachés (`digitalisimo_elements_marca_purga`) y su tarea
 *   de limpieza programada (`digitalisimo_elements_marca_limpiar`);
 * - la tarea diaria que borra las instantáneas vencidas del enlace de vista previa del MCP
 *   (`digitalisimo_elements_preview_limpiar`);
 * - el recuento del uso de las clases globales: las filas `digitalisimo_elements_class_usage*` y su evento;
 * - la carpeta de originales desplegados del paquete transformado (`uploads/digitalisimo-elements/base-*`, una por
 *   instalación, ~30 MB por versión), con sus temporales y cerrojos. Nada más de esa carpeta.
 * Lo demás (páginas, plantillas, ajustes del constructor y de Elements) se conserva, como siempre: volver a instalar el
 * plugin deja el sitio igual. Nunca carga el plugin ni el núcleo.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Lo de la marca propia en el sitio en curso. */
function digitalisimo_elements_marca_uninstall_site() {
	foreach ( array( 'digitalisimo_elements_marca', 'digitalisimo_elements_mcp_legacy', 'digitalisimo_elements_marca_despliegue', 'digitalisimo_elements_marca_purga' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'digitalisimo_elements_marca_addons' );
	wp_clear_scheduled_hook( 'digitalisimo_elements_marca_limpiar' );
	wp_clear_scheduled_hook( 'digitalisimo_elements_preview_limpiar' );
	// El recuento del uso de las clases globales (`Front\Class_Usage`): sus filas, los documentos anotados y su evento.
	wp_clear_scheduled_hook( 'digitalisimo_elements_class_usage_scan' );
	delete_option( 'digitalisimo_elements_class_usage_epoch' ); // Antes del borrado directo: así también sale de la caché de objetos.
	global $wpdb;
	if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'query' ) && ! empty( $wpdb->options ) ) {
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'digitalisimo\\_elements\\_class\\_usage%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}

/** Las carpetas `base-*` de los originales desplegados, sus temporales y sus cerrojos (de la instalación). */
function digitalisimo_elements_marca_uninstall_files() {
	$up = ( defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : ABSPATH . 'wp-content' ) . '/uploads';
	// La carpeta de subidas de la instalación (la del sitio principal), con UPLOADS y upload_path, como Package::base().
	if ( function_exists( 'wp_upload_dir' ) ) {
		$switch = is_multisite() && ! is_main_site();
		if ( $switch ) {
			switch_to_blog( get_main_site_id() );
		}
		$dirs = wp_upload_dir( null, false );
		if ( $switch ) {
			restore_current_blog();
		}
		if ( empty( $dirs['error'] ) && ! empty( $dirs['basedir'] ) ) {
			$up = rtrim( (string) $dirs['basedir'], '/\\' );
		}
	}
	$up .= '/digitalisimo-elements';
	foreach ( (array) glob( $up . '/base-[0-9]*' ) as $path ) {
		$path = (string) $path;
		if ( is_link( $path ) ) {
			continue;
		}
		if ( is_dir( $path ) ) {
			// Una subcarpeta ilegible no deja la desinstalación a medias con un error fatal: se sigue con lo demás.
			try {
				$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
				foreach ( $it as $f ) {
					$f->isDir() && ! $f->isLink() ? @rmdir( (string) $f ) : @unlink( (string) $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
			} catch ( Throwable $e ) {
				continue;
			}
			@rmdir( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		} elseif ( '.lock' === substr( $path, -5 ) ) {
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}
}

digitalisimo_elements_marca_uninstall_files();

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $digitalisimo_elements_blog ) {
		switch_to_blog( (int) $digitalisimo_elements_blog );
		digitalisimo_elements_marca_uninstall_site();
		restore_current_blog();
	}
	delete_site_option( 'digitalisimo_elements_marca_network' );
	delete_site_option( 'digitalisimo_elements_class_usage_epoch' );
} else {
	digitalisimo_elements_marca_uninstall_site();
}
