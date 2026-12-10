<?php
// Ruta directa: /elementor/v1/default-styles (la usa el editor; permiso edit_posts).
// Fase 1 de «eliminar todo rastro»: índice REST, cabecera y feed con WordPress de verdad (Elements y Tools activos).
require_once '/wordpress/wp-load.php';
$out = array();
$req = function ( $route, $user ) {
	wp_set_current_user( $user );
	$r = rest_do_request( new WP_REST_Request( 'GET', $route ) );
	$s = rest_get_server()->response_to_data( $r, false );
	return array( 'status' => $r->get_status(), 'data' => $s );
};
$out['bundled'] = class_exists( 'Digitalisimo_Elements_Core' ) && Digitalisimo_Elements_Core::bundled();
$out['marca']   = class_exists( '\Digitalisimo\Elements\Marca\Toggle' ) && \Digitalisimo\Elements\Marca\Toggle::active();
$root           = $req( '/', 0 );
$out['index_namespaces'] = $root['data']['namespaces'] ?? null;
$out['index_routes_elementor'] = count( array_filter( array_keys( (array) ( $root['data']['routes'] ?? array() ) ), function ( $r ) { return false !== stripos( $r, 'elementor' ); } ) );
$out['registered_elementor'] = count( array_filter( array_keys( rest_get_server()->get_routes() ), function ( $r ) { return false !== stripos( $r, 'elementor' ); } ) );
$anon                   = $req( '/elementor/v1', 0 );
$out['ns_anon']         = array( $anon['status'], $anon['data']['code'] ?? '', false !== stripos( wp_json_encode( $anon['data'] ), 'default-styles' ) );
$admin                  = $req( '/elementor/v1', 1 );
$out['ns_admin']        = array( $admin['status'], count( (array) ( $admin['data']['routes'] ?? array() ) ) );
$g                      = $req( '/elementor/v1/default-styles', 1 );
$out['direct_admin']    = $g['status'];
$g0                     = $req( '/elementor/v1/default-styles', 0 );
$out['direct_anon']     = $g0['status'];
wp_set_current_user( 0 );
ob_start();
do_action( 'wp_head' );
$out['head'] = ob_get_clean();
ob_start();
do_action( 'wp_footer' );
$out['footer'] = ob_get_clean();
ob_start();
do_action( 'rss2_head' );
$out['rss2'] = ob_get_clean();
ob_start();
do_action( 'atom_head' );
$out['atom'] = ob_get_clean();
file_put_contents( '/digi-rf/result.json', wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
