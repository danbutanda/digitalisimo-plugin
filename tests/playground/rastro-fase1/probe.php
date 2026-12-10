<?php
// Fase 1 de «eliminar todo rastro»: índice REST, cabecera y feed con WordPress de verdad (Elements, Tools y Site Kit
// activos). Ruta directa: /elementor/v1/default-styles (la usa el editor; permiso edit_posts).
require_once '/wordpress/wp-load.php';
$out    = array();
$server = rest_get_server();
$req    = function ( $method, $route, $user, $params = array() ) use ( $server ) {
	wp_set_current_user( $user );
	$request  = new WP_REST_Request( $method, $route );
	if ( $params ) {
		$request->set_query_params( $params );
	}
	$response = rest_ensure_response( $server->dispatch( $request ) );
	$response = apply_filters( 'rest_post_dispatch', $response, $server, $request );
	return array( 'status' => $response->get_status(), 'data' => $server->response_to_data( $response, false ), 'allow' => $response->get_headers()['Allow'] ?? null );
};
$out['bundled'] = class_exists( 'Digitalisimo_Elements_Core' ) && Digitalisimo_Elements_Core::bundled();
$out['marca']   = class_exists( '\Digitalisimo\Elements\Marca\Toggle' ) && \Digitalisimo\Elements\Marca\Toggle::active();
$out['sitekit'] = defined( 'GOOGLESITEKIT_VERSION' ) ? GOOGLESITEKIT_VERSION : '';
$root           = $req( 'GET', '/', 0 );
$out['index_namespaces']       = $root['data']['namespaces'] ?? null;
$out['index_routes_elementor'] = count( array_filter( array_keys( (array) ( $root['data']['routes'] ?? array() ) ), function ( $r ) { return false !== stripos( $r, 'elementor' ); } ) );
$out['registered_elementor']   = count( array_filter( array_keys( $server->get_routes() ), function ( $r ) { return false !== stripos( $r, 'elementor' ); } ) );
$missing                       = $req( 'GET', '/no-existe/v9', 0 );
$out['real_404']               = array( $missing['status'], $missing['data'], $missing['allow'] );
// OPTIONS a una ruta que no existe: WordPress responde 200 con `[]` y sin Allow (rest_handle_options_request).
$missing                       = $req( 'OPTIONS', '/no-existe/v9', 0 );
$out['real_options']           = array( $missing['status'], $missing['data'], $missing['allow'] );
foreach ( array( 'GET', 'OPTIONS' ) as $m ) {
	$anon                   = $req( $m, '/elementor/v1', 0 );
	$out[ 'ns_anon_' . $m ] = array( $anon['status'], $anon['data'], $anon['allow'], false !== stripos( wp_json_encode( $anon['data'] ), 'default-styles' ) );
}
// 2.ª revisión: cada espacio del motor, en su caja, con la primera letra y todo en mayúsculas (WordPress empareja sin
// distinguirlas), y pedido como parámetro desde el índice de wp/v2.
$bad                 = $req( 'GET', '/wp/v2', 0, array( 'namespace' => 'no-existe/v9' ) );
$out['real_bad_ns']  = array( $bad['status'], $bad['data'], $bad['allow'] );
$out['ns_cases']     = array();
foreach ( array_filter( $server->get_namespaces(), function ( $n ) { return false !== stripos( $n, 'elementor' ); } ) as $ns ) {
	foreach ( array( $ns, ucfirst( $ns ), strtoupper( $ns ) ) as $variant ) {
		foreach ( array( 'GET', 'OPTIONS' ) as $m ) {
			$a                                          = $req( $m, '/' . $variant, 0 );
			$out['ns_cases'][ "$m /$variant" ]          = array( $a['status'], $a['data'], $a['allow'] );
		}
	}
	$a                                                    = $req( 'GET', '/wp/v2', 0, array( 'namespace' => $ns ) );
	$out['ns_param'][ $ns ]                               = array( $a['status'], $a['data'], $a['allow'] );
}
$sub = username_exists( 'rf_sub' ) ?: wp_insert_user( array( 'user_login' => 'rf_sub', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
$con = username_exists( 'rf_con' ) ?: wp_insert_user( array( 'user_login' => 'rf_con', 'user_pass' => wp_generate_password(), 'role' => 'contributor' ) );
$out['ns_roles']     = array( $req( 'GET', '/elementor/v1', $sub )['status'], $req( 'GET', '/elementor/v1', $con )['status'], $req( 'GET', '/wp/v2', 1, array( 'namespace' => 'elementor/v1' ) )['status'] );
$admin               = $req( 'GET', '/elementor/v1', 1 );
$out['ns_admin']     = array( $admin['status'], count( (array) ( $admin['data']['routes'] ?? array() ) ) );
$out['direct_admin'] = $req( 'GET', '/elementor/v1/default-styles', 1 )['status'];
$out['direct_anon']  = $req( 'GET', '/elementor/v1/default-styles', 0 )['status'];
wp_set_current_user( 0 );
// La página como la arma un tema: un plugin abre su búfer en template_redirect y lo cierra en wp_footer (-1).
$seen = null;
add_action( 'wp_footer', function () use ( &$seen ) { $c = (string) ob_get_clean(); $seen = strlen( $c ); echo str_replace( '<title>viejo</title>', '<title>NUEVO</title>', $c ); }, -1 );
ob_start();
ob_start();
echo "<html><head><title>viejo</title>\n";
do_action( 'wp_head' );
echo "</head><body>\n";
do_action( 'wp_footer' );
echo "</body></html>\n";
while ( ob_get_level() > 1 ) ob_end_flush();
$out['page']       = (string) ob_get_clean();
$out['third_seen'] = $seen;
ob_start();
do_action( 'login_head' );
$out['login'] = ob_get_clean();
ob_start();
do_action( 'rss2_head' );
$out['rss2'] = ob_get_clean();
ob_start();
do_action( 'atom_head' );
$out['atom'] = ob_get_clean();
file_put_contents( '/digi-rf/result.json', wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
