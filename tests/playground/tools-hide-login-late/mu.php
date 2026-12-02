<?php
/**
 * Sólo Playground (tools-hide-login-late.sh). Con /digi-cache/PRIME, en init (dentro de wp-settings.php, como el
 * kses_init de cualquier carga del escritorio) lee las metas de la cuenta 1: quedan en el espacio sin prefijo. Con
 * ?digi_probe=1 responde qué vio: si WP_REDIS_PREFIX ya existía al cargar los plugins, wp-config.php, el registro y las
 * copias.
 */
$GLOBALS['digi_early'] = defined( 'WP_REDIS_PREFIX' );
add_action( 'init', function () { if ( is_file( '/digi-cache/PRIME' ) ) get_user_meta( 1 ); }, 1 );
add_action( 'template_redirect', function () {
	if ( ! isset( $_GET['digi_probe'] ) ) return;
	global $wpdb;
	$late = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'digitalisimo_tools_cache_late'" );
	wp_send_json( array(
		'early'   => $GLOBALS['digi_early'],
		'now'     => defined( 'WP_REDIS_PREFIX' ),
		'config'  => (string) file_get_contents( ABSPATH . 'wp-config.php' ),
		'late'    => null === $late ? null : maybe_unserialize( $late ),
		'backups' => array_map( 'basename', (array) glob( ABSPATH . 'wp-config-antes-*.php' ) ),
		'flushed' => is_file( '/digi-cache/GLOBAL_FLUSH' ),
		'groups'  => is_file( '/digi-cache/GROUP_FLUSH' ) ? array_values( array_unique( array_filter( explode( "\n", (string) file_get_contents( '/digi-cache/GROUP_FLUSH' ) ) ) ) ) : array(),
	) );
}, 0 );
