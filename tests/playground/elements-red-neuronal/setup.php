<?php
/**
 * Preparación del ensayo de la Red neuronal (paso runPHP del blueprint de elements-red-neuronal.sh): sonda (mu-plugin),
 * DIGITALÍSIMO Elements activo, el tema DIGITALÍSIMO, el MCP del sitio y los elementos atómicos encendidos. El
 * contenido lo crea la sonda en una petición normal (`?digi_rn=seed`), con todo cargado. Deja /digi-probe/setup.json;
 * un fallo queda en setup-error.txt.
 */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$dir = '/digi-probe';
try {
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	if ( ! copy( $dir . '/probe.php', WPMU_PLUGIN_DIR . '/digi-rn-probe.php' ) ) {
		throw new RuntimeException( 'No se copió la sonda.' );
	}
	$activated = activate_plugin( 'digitalisimo-elements/pro-elements.php' );
	if ( is_wp_error( $activated ) ) {
		throw new RuntimeException( 'No se activó Elements: ' . $activated->get_error_message() );
	}
	switch_theme( 'digitalisimo-theme' );
	update_option( 'elementor_mcp_enabled', true );
	update_option( 'elementor_experiment-e_atomic_elements', 'active' );
	update_option( 'elementor_onboarded', true );
	update_option( 'permalink_structure', '' );
	file_put_contents( $dir . '/setup.json', wp_json_encode( array( 'versions' => 'WordPress ' . $GLOBALS['wp_version'] . ' · PHP ' . PHP_VERSION ) ) );
} catch ( Throwable $e ) {
	file_put_contents( $dir . '/setup-error.txt', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
}
