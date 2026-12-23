<?php
/**
 * Preparación del ensayo de fuentes locales y widgets globales con `draft` (paso runPHP del blueprint de
 * elements-fonts-globals.sh): la sonda (mu-plugin que carga /digi-probe/probe.php), DIGITALÍSIMO Elements activo, el
 * tema DIGITALÍSIMO y los elementos atómicos encendidos (el bucle de colección los necesita). El contenido lo crea la
 * sonda en una petición normal (`?digi_fyg=seed`). Deja /digi-probe/setup.json; un fallo queda en setup-error.txt.
 */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$dir = '/digi-probe';
try {
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	if ( ! file_put_contents( WPMU_PLUGIN_DIR . '/digi-fyg-probe.php', "<?php require '/digi-probe/probe.php';" ) ) {
		throw new RuntimeException( 'No se copió la sonda.' );
	}
	$activated = activate_plugin( 'digitalisimo-elements/pro-elements.php' );
	if ( is_wp_error( $activated ) ) {
		throw new RuntimeException( 'No se activó Elements: ' . $activated->get_error_message() );
	}
	switch_theme( 'digitalisimo-theme' );
	update_option( 'elementor_onboarded', true );
	update_option( 'elementor_experiment-e_atomic_elements', 'active' );
	update_option( 'permalink_structure', '' );
	file_put_contents( $dir . '/setup.json', wp_json_encode( array( 'versions' => 'WordPress ' . $GLOBALS['wp_version'] . ' · PHP ' . PHP_VERSION ) ) );
} catch ( Throwable $e ) {
	file_put_contents( $dir . '/setup-error.txt', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
}
