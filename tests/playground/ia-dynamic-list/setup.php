<?php
/**
 * Preparación del ensayo de la sección que se actualiza sola (paso runPHP del blueprint de ia-dynamic-list.sh): instala
 * la sonda (mu-plugin), activa DIGITALÍSIMO Elements e IA Tools (en una red, en toda la red, y crea el sitio 2), enciende
 * el MCP del sitio y deja un proveedor de IA con una clave de mentira (el modelo va simulado por la sonda y cualquier
 * petición a un proveedor se corta). El contenido lo siembra la sonda en su primera petición (`seed`), ya con el
 * constructor cargado. Deja /digi-probe/setup.json; un fallo queda en setup-error.txt.
 */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$dir = '/digi-probe';
try {
	$cfg = json_decode( (string) file_get_contents( $dir . '/config.json' ), true );
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	if ( ! copy( $dir . '/probe.php', WPMU_PLUGIN_DIR . '/digi-dl-probe.php' ) ) {
		throw new RuntimeException( 'No se copió la sonda.' );
	}
	$network = is_multisite();
	foreach ( array( 'digitalisimo-elements/pro-elements.php', 'digitalisimo.chatbot/digitalisimo-chatbot.php' ) as $plugin ) {
		$done = activate_plugin( $plugin, '', $network );
		if ( is_wp_error( $done ) ) {
			throw new RuntimeException( 'No se activó ' . $plugin . ': ' . $done->get_error_message() );
		}
	}
	$ai    = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => 'sk-ant-ensayo-CLAVE-DE-MENTIRA-0123456789', 'url' => '' ) ) );
	$sites = array( get_current_blog_id() );
	if ( $network ) {
		update_site_option( 'digitalisimo_ai_options', $ai );
		$id = wpmu_create_blog( get_network()->domain, '/sitio2/', 'Sitio 2', 1 );
		if ( is_wp_error( $id ) ) {
			throw new RuntimeException( 'No se creó el sitio 2: ' . $id->get_error_message() );
		}
		$sites[] = (int) $id;
	}
	foreach ( $sites as $site ) {
		if ( $network ) {
			switch_to_blog( $site );
		}
		update_option( 'digitalisimo_ai_options', $ai, false );
		update_option( 'elementor_mcp_enabled', true );
		update_option( 'elementor_onboarded', true );
		update_option( 'permalink_structure', '' );
		// El sitio con muchas entradas, como los que arma hoy el Asistente: con el editor atómico (V4). El blog chico, sin él.
		if ( 'grande' === ( $cfg['site'] ?? '' ) ) {
			update_option( 'elementor_experiment-e_atomic_elements', 'active' );
		}
		if ( $network ) {
			restore_current_blog();
		}
	}
	$theme = wp_get_theme( 'digitalisimo-theme' );
	if ( 'chico' === ( $cfg['site'] ?? '' ) && $theme->exists() ) {
		switch_theme( 'digitalisimo-theme' );
	}
	file_put_contents( $dir . '/setup.json', wp_json_encode( array( 'versions' => 'WordPress ' . $GLOBALS['wp_version'] . ' · PHP ' . PHP_VERSION, 'theme' => get_stylesheet(), 'multisite' => $network, 'sites' => $sites, 'gd' => function_exists( 'imagecreatetruecolor' ) ) ) );
} catch ( Throwable $e ) {
	file_put_contents( $dir . '/setup-error.txt', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
}
