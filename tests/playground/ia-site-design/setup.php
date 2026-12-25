<?php
/**
 * Preparación del ensayo de diseño de «Crear mi sitio» (paso runPHP de ia-site-design.sh): WordPress con DIGITALÍSIMO
 * Elements, IA Tools y SEO activos y el tema DIGITALÍSIMO, y en la biblioteca el logo y las fotos de cada negocio de
 * ejemplo (generados aquí con GD; nada se descarga). Cada foto lleva escrito «FOTO n» y el negocio, para ver en las
 * capturas dónde quedó cada una y si se repite. Deja /digi-sd/ready.json; un fallo queda en setup-error.txt.
 */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once '/digi-sd-src/fixtures.php';
$dir = '/digi-sd';
try {
	file_put_contents( WPMU_PLUGIN_DIR . '/digi-sd-no-autoupdate.php', "<?php\nadd_filter( 'automatic_updater_disabled', '__return_true', PHP_INT_MAX );\nadd_filter( 'auto_update_plugin', '__return_false', PHP_INT_MAX );\nadd_filter( 'intermediate_image_sizes_advanced', function ( \$s ) { return array_intersect_key( \$s, array_flip( array( 'medium', 'medium_large' ) ) ); } );\n" );
	add_filter( 'intermediate_image_sizes_advanced', function ( $s ) { return array_intersect_key( $s, array_flip( array( 'medium', 'medium_large' ) ) ); } );
	update_option( 'timezone_string', 'America/Mexico_City' );
	update_option( 'permalink_structure', '/%postname%/' );
	switch_theme( 'digitalisimo-theme' );
	// SCENARIO=sin-elements: un sitio sin el constructor; las páginas son bloques y el tema pone su encabezado y su título.
	$scenario = trim( (string) @file_get_contents( $dir . '/scenario.txt' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	foreach ( array( 'sin-elements' === $scenario ? '' : 'digitalisimo-elements/pro-elements.php', 'digitalisimo.chatbot/digitalisimo-chatbot.php', 'digitalisimo-seo/digitalisimo-integrations.php' ) as $plugin ) {
		if ( '' === $plugin ) {
			continue;
		}
		$done = activate_plugin( $plugin );
		if ( is_wp_error( $done ) ) {
			throw new RuntimeException( 'No se activó ' . $plugin . ': ' . $done->get_error_message() );
		}
	}
	update_option( 'elementor_onboarded', true );
	$admin = get_user_by( 'login', 'admin' );
	wp_set_current_user( (int) $admin->ID );
	$upload = wp_upload_dir();
	$hex    = function ( $im, $h ) {
		return imagecolorallocate( $im, hexdec( substr( $h, 1, 2 ) ), hexdec( substr( $h, 3, 2 ) ), hexdec( substr( $h, 5, 2 ) ) );
	};
	$label  = function ( $im, $text, $x, $y, $scale, $color ) {
		$w     = imagefontwidth( 5 ) * strlen( $text ) + 4;
		$small = imagecreatetruecolor( $w, 18 );
		imagesavealpha( $small, true );
		imagealphablending( $small, false );
		imagefill( $small, 0, 0, imagecolorallocatealpha( $small, 0, 0, 0, 127 ) );
		imagestring( $small, 5, 2, 1, $text, $color( $small ) );
		imagealphablending( $im, true );
		imagecopyresampled( $im, $small, $x, $y, 0, 0, $w * $scale, 18 * $scale, $w, 18 );
		imagedestroy( $small );
	};
	$save = function ( $im, $name, $mime ) use ( $upload ) {
		$file = trailingslashit( $upload['path'] ) . $name . ( 'image/png' === $mime ? '.png' : '.jpg' );
		'image/png' === $mime ? imagepng( $im, $file ) : imagejpeg( $im, $file, 80 );
		imagedestroy( $im );
		$id = wp_insert_attachment( array( 'post_mime_type' => $mime, 'post_title' => $name, 'post_status' => 'inherit', 'post_author' => get_current_user_id() ), $file );
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
		return (int) $id;
	};
	$ready = array( 'admin' => (int) $admin->ID, 'biz' => array() );
	foreach ( digi_sd_fixtures() as $slug => $f ) {
		// El logo: los dos colores de la marca sobre blanco y las iniciales.
		$im = imagecreatetruecolor( 600, 300 );
		imagefill( $im, 0, 0, imagecolorallocate( $im, 255, 255, 255 ) );
		imagefilledellipse( $im, 150, 150, 240, 240, $hex( $im, $f['logo'][0] ) );
		imagefilledrectangle( $im, 300, 110, 560, 190, $hex( $im, $f['logo'][1] ) );
		$label( $im, $f['initials'], 92, 118, 4, function ( $s ) { return imagecolorallocate( $s, 255, 255, 255 ); } );
		$logo = $save( $im, 'logo-' . $slug, 'image/png' );
		$photos = array();
		for ( $i = 1; $i <= $f['photos']; $i++ ) {
			$im = imagecreatetruecolor( 960, 640 );
			$a  = $f['tones'][ ( $i - 1 ) % count( $f['tones'] ) ];
			$b  = $f['tones'][ $i % count( $f['tones'] ) ];
			for ( $y = 0; $y < 640; $y += 4 ) {
				$t = $y / 640;
				$c = imagecolorallocate( $im, (int) ( hexdec( substr( $a, 1, 2 ) ) * ( 1 - $t ) + hexdec( substr( $b, 1, 2 ) ) * $t ), (int) ( hexdec( substr( $a, 3, 2 ) ) * ( 1 - $t ) + hexdec( substr( $b, 3, 2 ) ) * $t ), (int) ( hexdec( substr( $a, 5, 2 ) ) * ( 1 - $t ) + hexdec( substr( $b, 5, 2 ) ) * $t ) );
				imagefilledrectangle( $im, 0, $y, 959, $y + 3, $c );
			}
			imagefilledellipse( $im, 200 + 90 * $i, 420, 260, 260, imagecolorallocatealpha( $im, 255, 255, 255, 90 ) );
			imagefilledrectangle( $im, 560, 120, 880, 360, imagecolorallocatealpha( $im, 0, 0, 0, 100 ) );
			$label( $im, 'FOTO ' . $i, 60, 60, 6, function ( $s ) { return imagecolorallocate( $s, 255, 255, 255 ); } );
			$label( $im, $f['short'], 60, 190, 3, function ( $s ) { return imagecolorallocate( $s, 255, 255, 255 ); } );
			$photos[] = $save( $im, $slug . '-foto-' . $i, 'image/jpeg' );
		}
		// El caso de danielbutanda.com: versiones del logo y el ícono (con transparencia) subidas como «fotos».
		if ( ! empty( $f['logos_as_photos'] ) ) {
			foreach ( array( 'logo-horizontal-light' => array( 255, 255, 255 ), 'logo-horizontal-dark' => array( 17, 17, 17 ), 'icono-wordpress-dark-512' => array( 17, 17, 17 ) ) as $name => $rgb ) {
				$w  = false !== strpos( $name, 'icono' ) ? 512 : 800;
				$im = imagecreatetruecolor( $w, false !== strpos( $name, 'icono' ) ? 512 : 300 );
				imagesavealpha( $im, true );
				imagealphablending( $im, false );
				imagefill( $im, 0, 0, imagecolorallocatealpha( $im, 0, 0, 0, 127 ) );
				imagealphablending( $im, true );
				imagefilledellipse( $im, 150, 150, 220, 220, imagecolorallocate( $im, $rgb[0], $rgb[1], $rgb[2] ) );
				$photos[] = $save( $im, 'despacho-' . $name, 'image/png' );
			}
		}
		$ready['biz'][ $slug ] = array( 'logo' => $logo, 'photos' => $photos, 'portrait' => ! empty( $f['portrait'] ) ? $photos[0] : 0, 'logos_as_photos' => ! empty( $f['logos_as_photos'] ) );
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
	$ready['wp']  = $GLOBALS['wp_version'];
	$ready['php'] = PHP_VERSION;
	file_put_contents( $dir . '/ready.json', wp_json_encode( $ready ) );
} catch ( Throwable $e ) {
	file_put_contents( $dir . '/setup-error.txt', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
}
