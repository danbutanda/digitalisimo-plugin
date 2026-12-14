<?php
/**
 * Versión B de Elements en el índice de la Release (docs/MARCA_PROPIA.md, «Versión B»): la entrada principal sigue siendo
 * el ZIP de siempre, la única que leen los actualizadores anteriores (hasta 4.3.0.231 no tienen guard_moved_core() y, con
 * la B, el cambio de carpeta del núcleo terminaba en error crítico). El paquete B va en `plugins.digitalisimo-elements.b`
 * (`digitalisimo-elements-b-<versión>.zip`) y sólo lo toma este actualizador: del ZIP de siempre a la B como cambio de
 * paquete aunque la versión sea la misma, de B a una B más nueva, y de vuelta al de siempre si una Release ya no trae B.
 */
define( 'ABSPATH', __DIR__ );
define( 'DIGITALISIMO_ELEMENTS_VERSION', '4.3.0.233' );
define( 'MINUTE_IN_SECONDS', 60 );
$cache = array(); $site_options = array(); $calls = array(); $responses = array(); $installed_b = false;
function add_filter() {} function add_action() {}
function apply_filters( $hook, $value ) { return 'digitalisimo_elements_updater_installed_b' === $hook ? $GLOBALS['installed_b'] : $value; }
function get_site_transient( $key ) { return $GLOBALS['cache'][ $key ] ?? false; }
function set_site_transient( $key, $value, $ttl = 0 ) { $GLOBALS['cache'][ $key ] = $value; }
function delete_site_transient( $key ) { unset( $GLOBALS['cache'][ $key ] ); }
function get_site_option( $key, $default = false ) { return $GLOBALS['site_options'][ $key ] ?? $default; }
function update_site_option( $key, $value ) { $GLOBALS['site_options'][ $key ] = $value; return true; }
function wp_remote_get( $url ) {
	$GLOBALS['calls'][] = $url;
	return $GLOBALS['responses'][ false !== strpos( $url, 'api.github.com' ) ? 'api' : 'manifest' ] ?? array( 'code' => 404, 'body' => '' );
}
function is_wp_error() { return false; }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function esc_url_raw( $url ) { return $url; }
function get_bloginfo() { return '7.1'; }
final class Digitalisimo_Elements_Core { public static function guard_moved_core( $v = null ) { return $v; } }
require __DIR__ . '/../digitalisimo-elements/digitalisimo-updater.php';
$u = 'Digitalisimo_Elements_Updater';
function check_b( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( $message ); } }
const TAG = 'https://github.com/danbutanda/digitalisimo-plugin/releases/download/v2026.12.15.700/';
function manifest_b( $main, $b = null, $b_url = null ) {
	$entry = array( 'version' => $main, 'file' => "digitalisimo-elements-$main.zip", 'url' => TAG . "digitalisimo-elements-$main.zip" );
	if ( null !== $b ) $entry['b'] = array( 'version' => $b, 'file' => "digitalisimo-elements-b-$b.zip", 'url' => $b_url ?? TAG . "digitalisimo-elements-b-$b.zip" );
	return array( 'code' => 200, 'body' => json_encode( array( 'tag' => 'v2026.12.15.700', 'release_url' => 'https://github.com/danbutanda/digitalisimo-plugin/releases/tag/v2026.12.15.700', 'plugins' => array( 'digitalisimo-elements' => $entry ) ) ) );
}
function offered( $manifest, $b_installed = false ) {
	Digitalisimo_Elements_Updater::clear();
	$GLOBALS['site_options'] = array();
	$GLOBALS['installed_b'] = $b_installed;
	$GLOBALS['responses'] = array( 'manifest' => $manifest );
	$t = Digitalisimo_Elements_Updater::check( (object) array( 'checked' => array() ) );
	return $t->response[ Digitalisimo_Elements_Updater::FILE ] ?? null;
}

check_b( defined( "$u::B_MIN" ) && '4.3.0.232' === $u::B_MIN, 'La versión B sólo la toma un Elements con el arreglo del cambio de carpeta (desde 4.3.0.232).' );

// La entrada principal es la que leen los actualizadores anteriores (hasta 4.3.0.232): siempre el ZIP de siempre.
$m = json_decode( manifest_b( '4.3.0.234', '4.3.0.234' )['body'], true );
check_b( 1 === preg_match( '#/digitalisimo-elements-4\.3\.0\.234\.zip$#', $m['plugins']['digitalisimo-elements']['url'] ), 'La entrada principal del índice apunta al ZIP de siempre.' );

// Del ZIP de siempre a la B de la misma versión: cambio de paquete, aunque la versión no suba.
$item = offered( manifest_b( '4.3.0.233', '4.3.0.233' ) );
check_b( $item && '4.3.0.233' === $item->new_version && 1 === preg_match( '#/digitalisimo-elements-b-4\.3\.0\.233\.zip$#', $item->package ), 'Con el ZIP de siempre instalado se ofrece la B de la misma versión.' );
// Y de una B más nueva.
$item = offered( manifest_b( '4.3.0.234', '4.3.0.234' ) );
check_b( $item && '4.3.0.234' === $item->new_version && false !== strpos( $item->package, '/digitalisimo-elements-b-4.3.0.234.zip' ), 'Con el ZIP de siempre instalado se ofrece la B más nueva, no el ZIP de siempre.' );
// Ya en B: nada con la misma versión; la B más nueva cuando sale.
check_b( null === offered( manifest_b( '4.3.0.233', '4.3.0.233' ), true ), 'Con la B instalada y al día no se ofrece nada.' );
$item = offered( manifest_b( '4.3.0.234', '4.3.0.234' ), true );
check_b( $item && false !== strpos( $item->package, '/digitalisimo-elements-b-4.3.0.234.zip' ), 'Con la B instalada se ofrece la B siguiente.' );
// Una Release sin B (su paquete no pasó las pruebas, o se retiró de la flota): el ZIP de siempre, sólo si es más nuevo.
check_b( null === offered( manifest_b( '4.3.0.233' ), true ), 'Sin B en la Release y la misma versión, una B instalada se queda como está.' );
$item = offered( manifest_b( '4.3.0.234' ), true );
check_b( $item && false !== strpos( $item->package, '/digitalisimo-elements-4.3.0.234.zip' ), 'Sin B en la Release, una versión nueva vuelve al ZIP de siempre (reversa de flota).' );
check_b( null === offered( manifest_b( '4.3.0.233' ) ), 'Sin B y al día, con el ZIP de siempre no se ofrece nada.' );
// Una B más vieja que el ZIP de siempre de la Release no se elige.
$item = offered( manifest_b( '4.3.0.235', '4.3.0.234' ) );
check_b( $item && false !== strpos( $item->package, '/digitalisimo-elements-4.3.0.235.zip' ), 'Si la B es más vieja que el ZIP de siempre de la Release, se ofrece el ZIP de siempre.' );
// Enlaces ajenos o con otro nombre para la B: se ignora y queda el ZIP de siempre.
foreach ( array( 'https://example.com/digitalisimo-elements-b-4.3.0.234.zip', TAG . 'digitalisimo-elements-4.3.0.234.zip', 'https://github.com/otro/repo/releases/download/v1/digitalisimo-elements-b-4.3.0.234.zip' ) as $bad ) {
	$item = offered( manifest_b( '4.3.0.234', '4.3.0.234', $bad ) );
	check_b( $item && TAG . 'digitalisimo-elements-4.3.0.234.zip' === $item->package, 'Una B con enlace ajeno se ignora: ' . $bad );
}
// Con la B instalada y sin índice (GitHub caído), la API (sólo conoce los ZIP de siempre) no se consulta.
$u::clear(); $site_options = array(); $installed_b = true; $calls = array(); $responses = array( 'manifest' => array( 'code' => 500, 'body' => '' ) );
$cache = array();
$u::check( (object) array( 'checked' => array() ) );
check_b( array() === array_filter( $calls, static function ( $c ) { return false !== strpos( $c, 'api.github.com' ); } ), 'Con la B instalada, sin índice no se pide la API (que devolvería el ZIP de siempre).' );
echo "DIGITALÍSIMO Elements: el índice ofrece la versión B sólo a un Elements con el arreglo del cambio de carpeta.\n";
