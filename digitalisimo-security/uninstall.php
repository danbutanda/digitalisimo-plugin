<?php
/**
 * Desinstalar DIGITALÍSIMO Seguridad (borrar el plugin desde Plugins): quita sus ajustes, contadores, tareas
 * programadas y los respaldos de comentarios de cada sitio. Desactivarlo no borra nada (sólo detiene sus tareas).
 */
defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Limpia el sitio actual. */
function digitalisimo_security_uninstall_site() {
	global $wpdb;
	foreach ( array( 'digitalisimo_security_comments_stats', 'digitalisimo_security_comments_refresh', 'digitalisimo_security_comments_step', 'digitalisimo_security_comments_expire' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
		if ( function_exists( 'as_unschedule_all_actions' ) ) as_unschedule_all_actions( $hook );
	}
	$base = (string) get_option( 'digitalisimo_security_comments_folder', '' );
	// Sólo una carpeta de respaldos de este plugin (por su nombre), nunca otra.
	if ( '' !== $base && is_dir( $base ) && preg_match( '#/comentarios-(?:\d+-)?[a-z0-9]{24}$#', $base ) ) {
		$items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $items as $item ) $item->isDir() ? @rmdir( $item->getPathname() ) : @unlink( $item->getPathname() );
		@rmdir( $base );
	}
	$names = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'digitalisimo_security_' ) . '%' ) );
	foreach ( $names as $name ) delete_option( $name );
}

if ( is_multisite() ) {
	$digitalisimo_security_page = 1;
	do {
		$digitalisimo_security_ids = get_sites( array( 'fields' => 'ids', 'number' => 200, 'offset' => ( $digitalisimo_security_page - 1 ) * 200, 'network_id' => get_current_network_id() ) );
		foreach ( $digitalisimo_security_ids as $digitalisimo_security_id ) {
			switch_to_blog( (int) $digitalisimo_security_id );
			digitalisimo_security_uninstall_site();
			restore_current_blog();
		}
		$digitalisimo_security_page++;
	} while ( count( $digitalisimo_security_ids ) === 200 );
	delete_site_option( 'digitalisimo_security_comments_network' );
	delete_site_option( 'digitalisimo_security_modules_network' );
} else {
	digitalisimo_security_uninstall_site();
}
