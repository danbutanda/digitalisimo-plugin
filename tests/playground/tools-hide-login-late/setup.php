<?php
/**
 * Sólo Playground (tools-hide-login-late.sh), por pasos (DIGI_STEP):
 *  config  pone en wp-config.php las constantes de Redis DESPUÉS del require de wp-settings.php, como en el .lat;
 *  site    Tools con la ruta privada «entrar», enlaces bonitos, «admin» con contraseña y el mu-plugin de la prueba;
 *  cache   el drop-in de la caché con prefijo tardío y, con las dos copias de las metas de la cuenta 1 (sin prefijo, la
 *          de init; con prefijo, la de después), el estado del .lat antes de entrar.
 */
$step = getenv( 'DIGI_STEP' );
$fail = function ( $why ) { file_put_contents( '/digi-x/setup-error.txt', $why ); exit( 1 ); };
if ( 'config' === $step ) {
	$file   = '/wordpress/wp-config.php';
	$config = (string) file_get_contents( $file );
	if ( ! preg_match( "/^[^\\n]*require_once\\s*\\(?\\s*ABSPATH\\s*\\.\\s*'wp-settings\\.php'\\s*\\)?\\s*;[^\\n]*$/m", $config, $m, PREG_OFFSET_CAPTURE ) ) $fail( "wp-config.php sin el require de wp-settings.php:\n" . $config );
	$at   = $m[0][1] + strlen( $m[0][0] );
	$late = "\n\n/* Redis Object Cache, como en el .lat: después de wp-settings.php */\ndefine( 'WP_REDIS_PREFIX', 'lat-prueba:' );\ndefine( 'WP_REDIS_IGBINARY', true );\n";
	$config = substr( $config, 0, $at ) . $late . substr( $config, $at );
	// Claves y sales propias en wp-config.php, como cualquier instalación real (el .lat las tiene): sin ellas WordPress las
	// guarda en opciones, que con la caché partida también salen distintas antes y después de wp-config.php.
	$keys   = array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' );
	$config = preg_replace( '/^[ \t]*define\(\s*[\'"](' . implode( '|', $keys ) . ')[\'"][^\n]*\n/m', '', $config );
	$lines  = '';
	foreach ( $keys as $key ) $lines .= "define( '{$key}', '" . bin2hex( random_bytes( 24 ) ) . "' );\n";
	$config = preg_replace( '/^<\?php\s*\n/', "<?php\n" . $lines, $config, 1 );
	file_put_contents( $file, $config );
	@mkdir( '/wordpress/wp-content/mu-plugins', 0777, true );
	copy( '/digi-x/mu.php', '/wordpress/wp-content/mu-plugins/digi-late-probe.php' );
	return;
}
require '/wordpress/wp-load.php';
if ( 'site' === $step ) {
	update_option( 'digitalisimo_tools_site_options', array( 'values' => array( 'login_slug' => 'entrar' ), 'inherit' => array() ), true );
	update_option( 'permalink_structure', '/%postname%/' );
	flush_rewrite_rules( true );
	$user = get_user_by( 'id', 1 );
	if ( ! $user ) $fail( 'sin la cuenta 1' );
	wp_set_password( 'clave-de-prueba-123', 1 );
	file_put_contents( '/digi-x/user.txt', $user->user_login );
	return;
}
if ( 'cache' === $step ) {
	copy( '/digi-x/object-cache.php', WP_CONTENT_DIR . '/object-cache.php' );
	touch( '/digi-cache/PRIME' ); // La petición siguiente lee en init las metas de la cuenta 1 (espacio sin prefijo).
	return;
}
if ( 'prime' === $step ) {
	// Esta petición ya pasó por init con /digi-cache/PRIME: las metas de la cuenta 1 sin prefijo. Ahora, con prefijo.
	if ( ! wp_using_ext_object_cache() || ! defined( 'WP_REDIS_PREFIX' ) ) $fail( 'la caché de prueba no está en uso' );
	get_user_meta( 1 );
	@unlink( '/digi-cache/PRIME' );
	$files = array_map( 'basename', (array) glob( '/digi-cache/*user_meta~1-*.txt' ) );
	file_put_contents( '/digi-x/setup.json', json_encode( array( 'user_meta' => $files ) ) );
}
