<?php
/**
 * Preparación del barrido de «cualquier widget» (paso runPHP del blueprint de ia-page-widgets.sh): instala la sonda
 * (mu-plugin), activa los plugins montados (los que estén) y WooCommerce si se montó, enciende el MCP del sitio y deja
 * un proveedor de IA con una clave de mentira (aquí no se llama a ningún modelo). Deja /digi-pw/setup.json; un fallo
 * queda en setup-error.txt.
 */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$dir = '/digi-pw';
try {
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	// La sonda se lee de la carpeta montada en cada petición (se puede corregir con el sitio encendido).
	if ( ! file_put_contents( WPMU_PLUGIN_DIR . '/digi-pw-probe.php', "<?php\nrequire '/digi-pw/probe.php';\n" ) ) {
		throw new RuntimeException( 'No se instaló la sonda.' );
	}
	$wanted = array(
		'woocommerce/woocommerce.php',
		'digitalisimo-elements/pro-elements.php',
		'digitalisimo.chatbot/digitalisimo-chatbot.php',
		'digitalisimo-seo/digitalisimo-integrations.php',
		'digitalisimo-tools/digitalisimo-tools.php',
		'digitalisimo-hosting/digitalisimo-hosting.php',
		'digitalisimo-store/digitalisimo-store.php',
		'digitalisimo-security/digitalisimo-security.php',
		'digitalisimo-migration/digitalisimo-migration.php',
	);
	$active = array();
	foreach ( $wanted as $plugin ) {
		if ( ! file_exists( WP_PLUGIN_DIR . '/' . $plugin ) ) {
			continue;
		}
		$done = activate_plugin( $plugin );
		if ( is_wp_error( $done ) ) {
			throw new RuntimeException( 'No se activó ' . $plugin . ': ' . $done->get_error_message() );
		}
		$active[] = dirname( $plugin );
	}
	update_option( 'digitalisimo_ai_options', array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => 'sk-ant-ensayo-CLAVE-DE-MENTIRA-0123456789', 'url' => '' ) ) ), false );
	update_option( 'elementor_mcp_enabled', true );
	update_option( 'elementor_onboarded', true );
	update_option( 'permalink_structure', '' );
	update_option( 'blogname', 'Ferretería La Esquina' );
	$cfg = json_decode( (string) @file_get_contents( $dir . '/config.json' ), true );
	if ( ! empty( $cfg['atomic'] ) ) {
		update_option( 'elementor_experiment-e_atomic_elements', 'active' );
	}
	if ( in_array( 'woocommerce', $active, true ) ) {
		update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );
		update_option( 'woocommerce_coming_soon', 'no' );
	}
	file_put_contents( $dir . '/setup.json', wp_json_encode( array( 'versions' => 'WordPress ' . $GLOBALS['wp_version'] . ' · PHP ' . PHP_VERSION, 'theme' => get_stylesheet(), 'plugins' => $active ) ) );
} catch ( Throwable $e ) {
	file_put_contents( $dir . '/setup-error.txt', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
}
