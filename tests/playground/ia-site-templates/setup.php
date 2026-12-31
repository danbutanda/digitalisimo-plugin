<?php
/**
 * Preparación del ensayo de plantillas (paso runPHP del blueprint de ia-site-templates.sh): instala la sonda (mu-plugin),
 * activa los plugins montados y el tema de DIGITALÍSIMO, enciende el MCP del sitio y deja un proveedor de IA con una clave
 * de mentira (no se llama a ningún modelo). Deja /digi-tpl/setup.json; un fallo queda en setup-error.txt.
 */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$dir = '/digi-tpl';
try {
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	if ( ! file_put_contents( WPMU_PLUGIN_DIR . '/digi-tpl-probe.php', "<?php\nrequire '/digi-tpl/probe.php';\n" ) ) {
		throw new RuntimeException( 'No se instaló la sonda.' );
	}
	$active = array();
	foreach ( array( 'woocommerce/woocommerce.php', 'digitalisimo-elements/pro-elements.php', 'digitalisimo.chatbot/digitalisimo-chatbot.php' ) as $plugin ) {
		if ( ! file_exists( WP_PLUGIN_DIR . '/' . $plugin ) ) {
			continue;
		}
		$done = activate_plugin( $plugin );
		if ( is_wp_error( $done ) ) {
			throw new RuntimeException( 'No se activó ' . $plugin . ': ' . $done->get_error_message() );
		}
		$active[] = dirname( $plugin );
	}
	switch_theme( 'digitalisimo-theme' );
	update_option( 'digitalisimo_ai_options', array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => 'sk-ant-ensayo-CLAVE-DE-MENTIRA-0123456789', 'url' => '' ) ) ), false );
	update_option( 'elementor_mcp_enabled', true );
	update_option( 'elementor_onboarded', true );
	update_option( 'permalink_structure', '' );
	update_option( 'blogname', 'Ferretería La Esquina' );
	if ( in_array( 'woocommerce', $active, true ) ) {
		update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );
		update_option( 'woocommerce_coming_soon', 'no' );
	}
	file_put_contents( $dir . '/setup.json', wp_json_encode( array( 'versions' => 'WordPress ' . $GLOBALS['wp_version'] . ' · PHP ' . PHP_VERSION, 'theme' => get_stylesheet(), 'plugins' => $active ) ) );
} catch ( Throwable $e ) {
	file_put_contents( $dir . '/setup-error.txt', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
}
