<?php
/**
 * Preparación del ensayo del enlace de vista previa (paso runPHP del blueprint de elements-mcp-preview.sh): instala la
 * sonda (mu-plugin), activa DIGITALÍSIMO Elements y el MCP del sitio, activa Hello si viene montado y deja
 * /digi-probe/setup.json; un fallo queda en setup-error.txt.
 */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$dir = '/digi-probe';
try {
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	if ( ! copy( $dir . '/probe.php', WPMU_PLUGIN_DIR . '/digi-pv-probe.php' ) ) {
		throw new RuntimeException( 'No se copió la sonda.' );
	}
	$activated = activate_plugin( 'digitalisimo-elements/pro-elements.php' );
	if ( is_wp_error( $activated ) ) {
		throw new RuntimeException( 'No se activó Elements: ' . $activated->get_error_message() );
	}
	update_option( 'elementor_mcp_enabled', true );
	// Editor atómico (V4), como un sitio nuevo de 4.x (las páginas del MCP); enlaces simples hasta el paso `site`.
	update_option( 'elementor_experiment-e_atomic_elements', 'active' );
	update_option( 'permalink_structure', '' );
	$theme = wp_get_theme( 'hello-elementor' );
	if ( $theme->exists() ) {
		switch_theme( 'hello-elementor' );
	}
	file_put_contents(
		$dir . '/setup.json',
		wp_json_encode( array( 'versions' => 'WordPress ' . $GLOBALS['wp_version'] . ' · PHP ' . PHP_VERSION, 'theme' => get_stylesheet() ) )
	);
} catch ( Throwable $e ) {
	file_put_contents( $dir . '/setup-error.txt', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
}
