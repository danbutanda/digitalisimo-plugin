<?php
/**
 * Sonda (mu-plugin) de hosting-whois.sh. Simula los registros con las respuestas guardadas en /digi-probe/samples y a
 * Namecheap para el buscador; con el modo real (opción digi_hw_real) las consultas salen a los registros, y las IP que
 * PHP.wasm no puede resolver salen de /digi-probe/ips.txt (el plugin comprueba que sean públicas, igual que en un sitio).
 * `?digi_hw=<paso>&token=…`: `store` (tienda con dominios .com y .mx, transferencia, y las dos páginas), `mode&real=0|1&rate=N`
 * (y vacía los límites y la caché) `login` (sesión de admin) y `stored` (lo que quedó guardado de las consultas).
 */
if ( ! defined( 'ABSPATH' ) ) exit;
const DIGI_HW_DIR = '/digi-probe';

register_shutdown_function( static function () {
	$e = error_get_last();
	if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) file_put_contents( DIGI_HW_DIR . '/fatal.log', $e['message'] . ' en ' . $e['file'] . ':' . $e['line'] . "\n", FILE_APPEND );
} );
set_error_handler( static function ( $severity, $message, $file ) {
	// Lo que el código calla con @ (una conexión que falla) no es un aviso.
	if ( ( error_reporting() & $severity ) && false !== strpos( (string) $file, 'digitalisimo-hosting/' ) ) file_put_contents( DIGI_HW_DIR . '/php-errors.log', "PHP $severity: $message en $file\n", FILE_APPEND );
	return false;
} );
add_filter( 'digitalisimo_hosting_whois_rate', static function ( $n ) { return (int) get_option( 'digi_hw_rate' ) ?: $n; } );
add_filter( 'pre_wp_mail', '__return_true' );

add_filter( 'digitalisimo_hosting_whois_registry_rate', static function ( $n ) { return get_option( 'digi_hw_rate' ) ? 4 : $n; } );
function digi_hw_real() { return (bool) get_option( 'digi_hw_real' ); }
function digi_hw_sample( $f ) { return (string) file_get_contents( DIGI_HW_DIR . '/samples/' . $f ); }
function digi_hw_answer( $code, $body, $type = 'application/rdap+json' ) { return array( 'response' => array( 'code' => $code, 'message' => '' ), 'headers' => array( 'content-type' => $type ), 'cookies' => array(), 'filename' => null, 'body' => $body ); }
function digi_hw_out( array $data, int $status = 200 ) { status_header( $status ); header( 'Content-Type: application/json; charset=utf-8' ); echo wp_json_encode( $data ); exit; }

add_filter( 'digitalisimo_hosting_whois_ips', static function ( $ips, $host ) {
	if ( ! digi_hw_real() ) return array( '93.184.216.34' );
	foreach ( file( DIGI_HW_DIR . '/ips.txt', FILE_IGNORE_NEW_LINES ) as $line ) { $p = explode( ' ', $line ); if ( $p[0] === $host ) return array_filter( explode( ',', $p[1] ?? '' ) ); }
	return array();
}, 10, 2 );
// PHP.wasm resuelve todo a una IP virtual privada, y wp_safe_remote_get la rechaza: sólo en este ensayo se le deja pasar.
add_filter( 'http_request_host_is_external', static function ( $ok ) { return digi_hw_real() ? true : $ok; } );
add_filter( 'digitalisimo_hosting_whois_pre', static function ( $pre, $host, $query ) {
	if ( digi_hw_real() ) return $pre;
	if ( 'negocio.com.mx' === $query ) return digi_hw_sample( 'whois-com-mx.txt' );
	return 'whois.mx' === $host && 'caido.mx' !== $query ? digi_hw_sample( 'whois-mx-404.txt' ) : array( 'error' => 'network' );
}, 10, 3 );
add_filter( 'digitalisimo_hosting_whois_pre_dns', static function ( $pre ) { return digi_hw_real() ? $pre : array(); } );

add_filter( 'pre_http_request', static function ( $pre, $args, $url ) {
	$host = (string) wp_parse_url( (string) $url, PHP_URL_HOST );
	if ( in_array( $host, array( '127.0.0.1', 'localhost' ), true ) ) return $pre;
	if ( 'api.namecheap.com' === $host ) {
		$list = (string) ( $args['body']['DomainList'] ?? '' ); $xml = '';
		foreach ( array_filter( explode( ',', $list ) ) as $d ) $xml .= '<DomainCheckResult Domain="' . esc_attr( $d ) . '" Available="' . ( 'ejemplo.com' === $d ? 'false' : 'true' ) . '" IsPremiumName="false" EapFee="0" />';
		return digi_hw_answer( 200, '<?xml version="1.0" encoding="utf-8"?><ApiResponse Status="OK" xmlns="http://api.namecheap.com/xml.response"><Errors /><CommandResponse>' . $xml . '</CommandResponse></ApiResponse>', 'text/xml' );
	}
	if ( digi_hw_real() && ( 'data.iana.org' === $host || false !== strpos( (string) $url, '/domain/' ) ) ) return $pre;
	if ( 'data.iana.org' === $host ) {
		$s = array( array( array( 'com' ), array( 'https://rdap.verisign.com/com/v1/' ) ), array( array( 'lat' ), array( 'https://rdap.centralnic.com/lat/' ) ) );
		for ( $i = 0; $i < 400; $i++ ) $s[] = array( array( 'relleno' . $i ), array( 'https://rdap.relleno.test/' ) );
		return digi_hw_answer( 200, wp_json_encode( array( 'services' => $s ) ), 'application/json' );
	}
	if ( false !== strpos( (string) $url, '/domain/ejemplo.com' ) ) return digi_hw_answer( 200, digi_hw_sample( 'rdap-com.json' ) );
	if ( false !== strpos( (string) $url, '/com/v1/domain/' ) && false === strpos( (string) $url, 'caido' ) ) return digi_hw_answer( 404, '' );
	return new WP_Error( 'digi_hw_offline', 'Sin red en el ensayo.' );
}, 10, 3 );

add_action( 'init', static function () {
	if ( ! isset( $_GET['digi_hw'] ) ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$token = trim( (string) @file_get_contents( DIGI_HW_DIR . '/token.txt' ) );
	if ( '' === $token || ! hash_equals( $token, (string) ( $_GET['token'] ?? '' ) ) ) digi_hw_out( array( 'error' => 'token' ), 403 );
	global $wpdb;
	switch ( sanitize_key( wp_unslash( $_GET['digi_hw'] ) ) ) {
		case 'store':
			update_option( 'woocommerce_currency', 'MXN' );
			update_option( 'digitalisimo_hosting_options', array( 'enabled' => 1, 'inherit_network' => 0, 'api_user' => 'ensayo', 'username' => 'ensayo', 'api_key' => 'inventada', 'client_ip' => '203.0.113.5' ), false );
			update_option( Digitalisimo_Hosting_Products::MIGRATED, 1 );
			foreach ( array( array( 'Dominio .com', 309, '.com', 'register' ), array( 'Dominio .mx', 600, '.mx', 'register' ), array( 'Transferencia de dominio', 250, '*', 'transfer' ) ) as $x ) {
				$p = new WC_Product_Simple(); $p->set_name( $x[0] ); $p->set_status( 'publish' ); $p->set_virtual( true ); $p->set_regular_price( (string) $x[1] ); $id = $p->save();
				update_post_meta( $id, Digitalisimo_Hosting_Products::META_TYPE, 'domain' );
				update_post_meta( $id, Digitalisimo_Hosting_Products::META_TLD, $x[2] );
				update_post_meta( $id, Digitalisimo_Hosting_Products::META_KIND, $x[3] );
			}
			Digitalisimo_Hosting_Products::flush();
			$ids['shortcode'] = (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Consulta WHOIS', 'post_content' => '<!-- wp:shortcode -->[digitalisimo_whois]<!-- /wp:shortcode -->' ) );
			$ids['atomic'] = (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Consulta WHOIS (atómica)' ) );
			$data = array( array( 'id' => 'd0a0001', 'elType' => 'e-div-block', 'settings' => array(), 'isInner' => false, 'elements' => array( array( 'id' => 'd0a0002', 'elType' => 'widget', 'widgetType' => 'e-digitalisimo-whois', 'settings' => array( 'button' => array( '$$type' => 'string', 'value' => 'Consultar dominio' ) ), 'elements' => array() ) ) ) );
			foreach ( array( '_elementor_edit_mode' => 'builder', '_elementor_template_type' => 'wp-page', '_elementor_version' => ELEMENTOR_VERSION, '_elementor_data' => wp_slash( wp_json_encode( $data ) ) ) as $k => $v ) update_post_meta( $ids['atomic'], $k, $v );
			digi_hw_out( array( 'pages' => $ids, 'domains' => Digitalisimo_Hosting::domain_products(), 'transfers' => Digitalisimo_Hosting_Products::transfers(), 'widget' => (bool) \Elementor\Plugin::$instance->widgets_manager->get_widget_types( 'e-digitalisimo-whois' ) ) );
		case 'mode':
			update_option( 'digi_hw_rate', (int) ( $_GET['rate'] ?? 0 ) );
			update_option( 'digi_hw_real', '1' === ( $_GET['real'] ?? '' ) ? 1 : 0 );
			$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%digitalisimo%' OR option_name LIKE '%digitalisimo_hosting_rdap_directory%'" ); // phpcs:ignore WordPress.DB
			wp_cache_flush();
			digi_hw_out( array( 'real' => digi_hw_real() ) );
		case 'login':
			wp_set_auth_cookie( get_user_by( 'login', 'admin' )->ID );
			digi_hw_out( array( 'ok' => true ) );
		case 'stored':
			$rows = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE '%whois%'", ARRAY_A ); // phpcs:ignore WordPress.DB
			digi_hw_out( array( 'rows' => $rows, 'directory' => count( (array) ( get_site_option( 'digitalisimo_hosting_rdap_directory' )['map'] ?? array() ) ) ) );
	}
	digi_hw_out( array( 'error' => 'paso' ), 400 );
}, 99 );
