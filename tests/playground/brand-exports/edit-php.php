<?php
/**
 * Pasos `edit-lista` y `edit-lote` de brand-exports.sh: wp-admin/edit.php de verdad (admin.php, cookie de sesión, nonce
 * `bulk-posts`), con la dirección que deja la capa del escritorio (`post_type=digitalisimo_library`, D-3). Se carga ANTES
 * que WordPress (WP_ADMIN), así que no usa probe.php.
 * - edit-lista: la pantalla de Plantillas con la marca en vigor; guarda el HTML (con la capa del escritorio) en lista.html;
 * - edit-lote: la acción en lote «Exportar» de esa pantalla; guarda la descarga en plantillas-edit.zip.
 */
$digi_dir  = '/digi-probe';
$digi_step = (string) ( $GLOBALS['digi_step'] ?? '' );
$digi_s    = json_decode( (string) file_get_contents( $digi_dir . '/sesion.json' ), true );
foreach ( (array) $digi_s['cookies'] as $digi_k => $digi_v ) {
	$_COOKIE[ $digi_k ] = $digi_v;
}
define( 'WP_ADMIN', true );
$digi_q = array( 'post_type' => 'digitalisimo_library' );
if ( 'edit-lote' === $digi_step ) {
	$digi_q += array(
		'_wpnonce'         => $digi_s['nonce'],
		'_wp_http_referer' => '/wp-admin/edit.php?post_type=digitalisimo_library',
		'action'           => $digi_s['bulk_action'],
		'post'             => array( (int) $digi_s['template'] ),
		'action2'          => '-1',
	);
}
$_GET                      = $digi_q;
$_REQUEST                  = $digi_q;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['PHP_SELF']       = '/wp-admin/edit.php';
$_SERVER['SCRIPT_NAME']    = '/wp-admin/edit.php';
$_SERVER['SCRIPT_FILENAME'] = '/wordpress/wp-admin/edit.php';
$_SERVER['REQUEST_URI']    = '/wp-admin/edit.php?' . http_build_query( $digi_q );
$digi_file = $digi_dir . ( 'edit-lote' === $digi_step ? '/plantillas-edit.zip' : '/lista.html' );
@unlink( $digi_file );
// Lo que llegue al navegador (después de la capa del escritorio, que es un búfer de dentro) va al archivo.
ob_start(
	static function ( $chunk ) use ( $digi_file ) {
		file_put_contents( $digi_file, $chunk, FILE_APPEND );
		return '';
	},
	1
);
ob_start(); // La descarga vacía un nivel (`ob_end_flush()`, como el núcleo): éste, como el búfer de salida de PHP en un servidor.
register_shutdown_function(
	static function () use ( $digi_dir, $digi_step ) {
		$codes = function_exists( 'http_response_code' ) ? http_response_code() : 0;
		$where = '';
		foreach ( headers_list() as $h ) {
			if ( 0 === stripos( $h, 'Location:' ) || 0 === stripos( $h, 'Content-Disposition:' ) ) {
				$where .= ' · ' . $h;
			}
		}
		file_put_contents( $digi_dir . '/result.txt', "INFO {$digi_step}: HTTP {$codes}{$where}\n", FILE_APPEND );
	}
);
require '/wordpress/wp-admin/edit.php';
