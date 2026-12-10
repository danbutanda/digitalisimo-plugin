<?php
/**
 * DIGITALÍSIMO Tools · cero rastro (pedido del dueño del 2026-12-03, puntos 1 y 2 del plan):
 *   Z1  ningún texto visible del PHP nombra un plugin de referencia fuera de la lista justificada (tests/lib/brand-static.php);
 *   Z2  la pantalla «Herramientas» se llama `digitalisimo-tools-herramientas` (sin el nombre del constructor en la URL)
 *       en sus tres constantes, y su pestaña por defecto, `plantillas`;
 *   Z3  la dirección vieja (`page=digitalisimo-tools-elementor-templates`) lleva a la nueva con los mismos parámetros,
 *       con un 302 (un 301 lo recordaría el navegador), sólo en un GET a admin.php, y el modo seguro de «Código PHP» reconoce los dos nombres;
 *   Z4  la descripción de la herramienta MCP «Salud de los plugins» no nombra Elementor ni LiteSpeed.
 * Con el código anterior fallan Z2 a Z4.
 */
define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/lib/brand-static.php';
$fails = array();
function zcheck( $ok, $what ) { if ( ! $ok ) $GLOBALS['fails'][] = $what; }
$root = dirname( __DIR__ ) . '/digitalisimo-tools';

// Z1 · textos visibles.
$allow = array(
	array( '#^includes/class-theme-catalog\.php$#', null, 'Catálogo del tema: reconoce el tema de referencia instalado y sus hijos para ofrecer el cambio (sólo sale con él en el sitio). Pendiente del punto 6 revisar sus textos.' ),
	array( '#^includes/class-plugin-catalog\.php$#', null, 'Pendiente del punto 6: descripción de DIGITALÍSIMO Migración en el catálogo de plugins (dice qué plugins reemplaza).' ),
	array( '#^includes/class-digitalisimo-cache-salt\.php$#', "/^'LiteSpeed'$/", 'Nombre del plugin de caché activo en el sitio, en el aviso de la caché de objetos (copia idéntica en los plugins).' ),
	array( '#^includes/class-rest-cache\.php$#', null, 'Aviso de la caché de página del servidor: nombra el plugin de caché que está activo en el sitio.' ),
	array( '#^includes/class-head-trace\.php$#', "/^'added by Site Kit'$/", 'Texto de los comentarios de Site Kit que se busca para vaciarlo en el front (cero rastro); nunca se imprime.' ),
);
foreach ( brand_static_check( $root, $allow, array( '#^vendor/#' ) ) as $f ) $fails[] = 'Z1 ' . $f;

// Z2 · nombres de la pantalla.
$admin_src = (string) file_get_contents( $root . '/modules/elementor-network-templates/class-network-admin.php' );
foreach ( array( 'modules/elementor-network-templates/class-network-admin.php', 'modules/site-options/class-site-options.php', 'modules/php-snippets/class-store.php' ) as $file ) {
	$src = (string) file_get_contents( $root . '/' . $file );
	zcheck( (bool) preg_match( "/const PAGE\s*= 'digitalisimo-tools-herramientas';/", $src ), "Z2 {$file}: PAGE no es digitalisimo-tools-herramientas." );
}
zcheck( false !== strpos( $admin_src, "'plantillas' : 'webp'" ) && false === strpos( $admin_src, "'elementor' : 'webp'" ), 'Z2 la pestaña por defecto sigue llamándose «elementor».' );

// Z3 · la dirección vieja lleva a la nueva.
$GLOBALS['zredirect'] = null;
class Z_Redirect extends Exception {}
function wp_unslash( $v ) { return $v; }
function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) $v ) ); }
function is_network_admin() { return ! empty( $GLOBALS['znetwork'] ); }
function admin_url( $p = '' ) { return 'https://sitio.test/wp-admin/' . $p; }
function network_admin_url( $p = '' ) { return 'https://sitio.test/wp-admin/network/' . $p; }
function add_query_arg( array $args, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . implode( '&', array_map( function ( $k, $v ) { return $k . '=' . $v; }, array_keys( $args ), $args ) ); }
function wp_safe_redirect( $url, $status = 302 ) { $GLOBALS['zredirect'] = array( $url, $status ); throw new Z_Redirect(); }
require $root . '/modules/elementor-network-templates/class-network-admin.php';
$NA = 'Digitalisimo\\Tools\\Elementor_Network_Templates\\Network_Admin';
$go = function ( array $get, $method = 'GET', $page = 'admin.php', $network = false ) use ( $NA ) {
	$_GET = $get; $_SERVER['REQUEST_METHOD'] = $method; $GLOBALS['pagenow'] = $page; $GLOBALS['znetwork'] = $network; $GLOBALS['zredirect'] = null;
	if ( ! method_exists( $NA, 'legacy_redirect' ) ) return 'sin legacy_redirect()';
	try { $NA::legacy_redirect(); } catch ( Z_Redirect $e ) {} // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
	return $GLOBALS['zredirect'];
};
zcheck( array( 'https://sitio.test/wp-admin/admin.php?page=digitalisimo-tools-herramientas&tab=php&edit=a1b2c3d4', 302 ) === $go( array( 'page' => 'digitalisimo-tools-elementor-templates', 'tab' => 'php', 'edit' => 'a1b2c3d4' ) ), 'Z3 la dirección vieja no lleva a la nueva con sus parámetros: ' . json_encode( $GLOBALS['zredirect'] ) );
zcheck( array( 'https://sitio.test/wp-admin/network/admin.php?page=digitalisimo-tools-herramientas&tab=site', 302 ) === $go( array( 'page' => 'digitalisimo-tools-elementor-templates', 'tab' => 'site' ), 'GET', 'admin.php', true ), 'Z3 en la red, la dirección vieja no lleva a la nueva de la red: ' . json_encode( $GLOBALS['zredirect'] ) );
zcheck( null === $go( array( 'page' => 'digitalisimo-tools-elementor-templates' ), 'POST' ), 'Z3 un POST a la dirección vieja se redirige.' );
zcheck( null === $go( array( 'page' => 'otra-pantalla' ) ), 'Z3 otra pantalla se redirige.' );
zcheck( false !== strpos( $admin_src, "add_action( 'admin_page_access_denied', array( __CLASS__, 'legacy_redirect' )" ), 'Z3 la redirección no cuelga de admin_page_access_denied.' );
foreach ( array( 'modules/php-snippets/class-runner.php', 'modules/php-snippets/class-admin.php' ) as $file ) {
	zcheck( false !== strpos( (string) file_get_contents( $root . '/' . $file ), "Store::is_page( \$_GET['page'] ?? '' )" ), "Z3 {$file} no reconoce los dos nombres de la pantalla (modo seguro de Código PHP)." );
}

// Z4 · la descripción de la herramienta MCP.
$health = (string) file_get_contents( $root . '/includes/class-plugin-health.php' );
$def    = substr( $health, (int) strpos( $health, 'public static function definition()' ), 4000 );
zcheck( preg_match( "/'description'\s*=>\s*'([^']*)'/", $def, $m ) && ! preg_match( '/elementor|litespeed/i', $m[1] ), 'Z4 la descripción de «Salud de los plugins» nombra Elementor o LiteSpeed.' );

if ( $fails ) {
	foreach ( $fails as $f ) fwrite( STDERR, "FALLA: {$f}\n" );
	exit( 1 );
}
echo "DIGITALÍSIMO Tools sin rastro de terceros en lo visible (Z1 a Z4).\n";
