<?php
/**
 * Preparación del ensayo del widget global con la caché de elementos (paso runPHP del blueprint de
 * elements-global-draft-cache.sh): la sonda (mu-plugin que carga /digi-probe/probe.php), DIGITALÍSIMO Elements activo y
 * el tema DIGITALÍSIMO. El contenido lo crea la sonda en una petición normal (`?digi_gdc=seed`). Deja
 * /digi-probe/setup.json; un fallo queda en setup-error.txt.
 */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$dir = '/digi-probe';
try {
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	if ( ! file_put_contents( WPMU_PLUGIN_DIR . '/digi-gdc-probe.php', "<?php require '/digi-probe/probe.php';" ) ) {
		throw new RuntimeException( 'No se copió la sonda.' );
	}
	$activated = activate_plugin( 'digitalisimo-elements/pro-elements.php' );
	if ( is_wp_error( $activated ) ) {
		throw new RuntimeException( 'No se activó Elements: ' . $activated->get_error_message() );
	}
	switch_theme( 'digitalisimo-theme' );
	update_option( 'elementor_onboarded', true );
	update_option( 'permalink_structure', '' );
	file_put_contents( $dir . '/setup.json', wp_json_encode( array( 'versions' => 'WordPress ' . $GLOBALS['wp_version'] . ' · PHP ' . PHP_VERSION ) ) );
} catch ( Throwable $e ) {
	file_put_contents( $dir . '/setup-error.txt', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
}
