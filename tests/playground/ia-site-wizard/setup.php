<?php
/**
 * Preparación de «Crear mi sitio» en Playground (paso runPHP de ia-site-wizard.sh): un WordPress VACÍO con
 * DIGITALÍSIMO Elements, IA Tools y SEO activos y el tema DIGITALÍSIMO. Nada de contenido propio: sólo el logo y cuatro
 * fotos en la biblioteca (generados aquí con GD; nada se descarga), como si la persona ya los hubiera subido, y la IA
 * de DIGITALÍSIMO con una clave simulada (la sonda contesta por api.anthropic.com).
 * Deja /digi-sw/ready.json; un fallo queda en setup-error.txt.
 */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
$dir = '/digi-sw';
try {
	file_put_contents( WPMU_PLUGIN_DIR . '/digi-sw-no-autoupdate.php', "<?php\nadd_filter( 'automatic_updater_disabled', '__return_true', PHP_INT_MAX );\nadd_filter( 'auto_update_plugin', '__return_false', PHP_INT_MAX );\n" );
	update_option( 'timezone_string', 'America/Mexico_City' );
	update_option( 'permalink_structure', '/%postname%/' );
	switch_theme( 'digitalisimo-theme' );
	foreach ( array( 'digitalisimo-elements/pro-elements.php', 'digitalisimo.chatbot/digitalisimo-chatbot.php', 'digitalisimo-seo/digitalisimo-integrations.php' ) as $plugin ) {
		$done = activate_plugin( $plugin );
		if ( is_wp_error( $done ) ) {
			throw new RuntimeException( 'No se activó ' . $plugin . ': ' . $done->get_error_message() );
		}
	}
	update_option( 'elementor_onboarded', true );
	update_option( 'elementor_mcp_enabled', true );

	$admin = get_user_by( 'login', 'admin' );
	wp_set_current_user( (int) $admin->ID );
	$upload = wp_upload_dir();
	$make   = function ( $name, $w, $h, callable $draw ) use ( $upload ) {
		$file = trailingslashit( $upload['path'] ) . $name . '.png';
		$im   = imagecreatetruecolor( $w, $h );
		imagefill( $im, 0, 0, imagecolorallocate( $im, 255, 255, 255 ) );
		$draw( $im );
		imagepng( $im, $file );
		imagedestroy( $im );
		$id = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => $name, 'post_status' => 'inherit', 'post_author' => get_current_user_id() ), $file );
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
		return (int) $id;
	};
	// El logo: azul marino y naranja sobre blanco.
	$logo   = $make(
		'logo-plomeria-hidalgo',
		600,
		600,
		function ( $im ) {
			imagefilledellipse( $im, 300, 260, 380, 380, imagecolorallocate( $im, 0x0A, 0x3D, 0x62 ) );
			imagefilledrectangle( $im, 140, 470, 460, 540, imagecolorallocate( $im, 0xF2, 0x8C, 0x28 ) );
		}
	);
	$photos = array();
	foreach ( array( 'fachada' => array( 70, 110, 150 ), 'taller' => array( 120, 90, 60 ), 'equipo' => array( 40, 120, 90 ), 'trabajo' => array( 150, 60, 60 ) ) as $name => $rgb ) {
		$photos[] = $make(
			$name,
			1200,
			800,
			function ( $im ) use ( $rgb ) {
				imagefill( $im, 0, 0, imagecolorallocate( $im, $rgb[0], $rgb[1], $rgb[2] ) );
				imagefilledrectangle( $im, 300, 200, 900, 600, imagecolorallocate( $im, 230, 230, 230 ) );
			}
		);
	}
	update_option(
		'digitalisimo_ai_options',
		array(
			'providers'             => array( 'anthropic' => array( 'enabled' => 1, 'key' => 'sk-ant-simulada-0123456789abcdefABCDEF', 'url' => '' ) ),
			'assistant_rate_minute' => 0,
			'assistant_daily_calls' => 0,
			'assistant_concurrency' => 1,
		),
		false
	);
	file_put_contents(
		$dir . '/ready.json',
		wp_json_encode(
			array(
				'admin'     => (int) $admin->ID,
				'logo'      => $logo,
				'photos'    => $photos,
				'pages'     => (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->posts} WHERE post_type = 'page' AND post_status = 'publish'" ),
				'wp'        => $GLOBALS['wp_version'],
				'php'       => PHP_VERSION,
				'elementor' => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '',
				'abilities' => function_exists( 'wp_register_ability' ),
			)
		)
	);
} catch ( Throwable $e ) {
	file_put_contents( $dir . '/setup-error.txt', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
}
