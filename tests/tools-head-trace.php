<?php
/**
 * DIGITALÍSIMO Tools · cabecera y feed sin rastro de terceros (fase 1 de «eliminar todo rastro», 2026-12-09;
 * digitalisimo-tools/includes/class-head-trace.php):
 *   H1  se engancha a `the_generator` y envuelve wp_head, wp_body_open, wp_footer, login_head y login_footer de punta a
 *       punta (PHP_INT_MIN → PHP_INT_MAX);
 *   H2  sin generator de WordPress (ni el de WooCommerce, que va dentro) en la cabecera ni en los feeds (rss2, atom,
 *       rdf, comment, html, xhtml); la exportación WXR lo conserva;
 *   H3  quita toda `<meta name="generator">` impresa en esos ganchos y los comentarios HTML de Site Kit (en inglés y
 *       traducidos), sin tocar sus etiquetas de verificación ni de analítica ni otros comentarios;
 *   H4  si alguien deja abierto un búfer dentro del gancho, no se cierra el ajeno ni se pierde nada;
 *   H5  el plugin lo carga y lo arranca.
 * Con el código anterior falla: no existe la clase.
 *
 * Uso: php tests/tools-head-trace.php
 */
error_reporting( E_ALL );
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['ht'] = array( 'hooks' => array(), 'filters' => array() );
$problems      = array();
function ht_check( $ok, $message, $detail = '' ) {
	if ( ! $ok ) $GLOBALS['problems'][] = $message . ( '' !== $detail ? ' · ' . substr( is_string( $detail ) ? $detail : json_encode( $detail ), 0, 600 ) : '' );
}
function add_filter( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['ht']['hooks'][ $hook ][] = array( $cb, $prio, $args ); return true; }
function add_action( $hook, $cb, $prio = 10, $args = 1 ) { return add_filter( $hook, $cb, $prio, $args ); }
function apply_filters( $hook, $value, ...$rest ) { return array_key_exists( $hook, $GLOBALS['ht']['filters'] ) ? $GLOBALS['ht']['filters'][ $hook ] : $value; }
/** Corre un gancho como WordPress: por prioridad, en orden de registro. */
function ht_do( $hook, callable $middle ) {
	$list = $GLOBALS['ht']['hooks'][ $hook ] ?? array();
	usort( $list, function ( $a, $b ) { return $a[1] <=> $b[1]; } );
	ob_start();
	foreach ( $list as $h ) if ( $h[1] < 10 ) call_user_func( $h[0] );
	$middle();
	foreach ( $list as $h ) if ( $h[1] >= 10 ) call_user_func( $h[0] );
	return ob_get_clean();
}

$file = dirname( __DIR__ ) . '/digitalisimo-tools/includes/class-head-trace.php';
if ( ! is_file( $file ) ) { echo "FALLA: no existe digitalisimo-tools/includes/class-head-trace.php (cabecera y feed con generator y comentarios de terceros)\n"; exit( 1 ); }
require $file;
use Digitalisimo\Tools\Head_Trace;

// H1 ---------------------------------------------------------------------------------------------------------------------
Head_Trace::init();
$h = $GLOBALS['ht']['hooks'];
ht_check( isset( $h['the_generator'] ), 'H1 se engancha a the_generator' );
foreach ( array( 'wp_head', 'wp_body_open', 'wp_footer', 'login_head', 'login_footer' ) as $hook ) {
	$prios = array_map( function ( $x ) { return $x[1]; }, $h[ $hook ] ?? array() );
	ht_check( array( PHP_INT_MIN, PHP_INT_MAX ) === $prios, "H1 {$hook} se envuelve de punta a punta", $prios );
}

// H2 ---------------------------------------------------------------------------------------------------------------------
$gen = $h['the_generator'][0];
ht_check( 2 === $gen[2], 'H2 the_generator recibe el tipo' );
foreach ( array( 'html' => '<meta name="generator" content="WordPress 6.9" />', 'xhtml' => '<meta name="generator" content="WordPress 6.9" />' . "\n" . '<meta name="generator" content="WooCommerce 10.3" />', 'rss2' => '<generator>https://wordpress.org/?v=6.9</generator>', 'atom' => '<generator uri="https://wordpress.org/" version="6.9">WordPress</generator>', 'rdf' => '<admin:generatorAgent rdf:resource="https://wordpress.org/?v=6.9" />', 'comment' => '<!-- generator="WordPress/6.9" -->' ) as $type => $html ) {
	ht_check( '' === call_user_func( $gen[0], $html, $type ), "H2 sin generator en {$type}" );
}
$export = '<!-- generator="WordPress/6.9" created="2026-12-09 10:00" -->';
ht_check( $export === call_user_func( $gen[0], $export, 'export' ), 'H2 la exportación WXR conserva su comentario' );

// H3 ---------------------------------------------------------------------------------------------------------------------
$keep = array(
	'<meta name="google-site-verification" content="abc123" />',
	"<!--[if lt IE 9]><script src=\"html5.js\"></script><![endif]-->",
	'<!-- Mi comentario del tema -->',
	"<script async src=\"https://www.googletagmanager.com/gtag/js?id=G-TEST\" id=\"google_gtagjs-js\"></script>\n<script id=\"google_gtagjs-js-after\">window.dataLayer = window.dataLayer || [];gtag(\"config\", \"G-TEST\");</script>",
	'<meta name="description" content="Plomería con generator de agua caliente" />',
);
$drop = array(
	'<meta name="generator" content="Site Kit by Google 1.165.0" />',
	"<meta name='generator' content='Powered by Slider X'>",
	'<META NAME="generator" CONTENT="Otro 2.0">',
	'<!-- Google tag (gtag.js) snippet added by Site Kit -->',
	'<!-- End Google tag (gtag.js) snippet added by Site Kit -->',
	'<!-- Fragmento de código de la etiqueta de Google (gtag.js) añadida por Site Kit -->',
	"<!-- Google Tag Manager snippet added by\nSite Kit -->",
	'<!-- Etiquetas meta de Google AdSense añadidas por Site Kit -->',
);
foreach ( array( 'wp_head', 'wp_footer', 'wp_body_open', 'login_head' ) as $hook ) {
	$out = ht_do( $hook, function () use ( $keep, $drop ) { echo implode( "\n", array_merge( $drop, $keep ) ) . "\n"; } );
	foreach ( $keep as $k ) ht_check( false !== strpos( $out, $k ), "H3 {$hook} conserva " . substr( $k, 0, 60 ), $out );
	foreach ( $drop as $d ) ht_check( false === strpos( $out, $d ), "H3 {$hook} quita " . substr( $d, 0, 60 ), $out );
	ht_check( false === stripos( $out, 'site kit' ) && false === stripos( $out, 'name="generator"' ), "H3 {$hook} sin «Site Kit» ni generator", $out );
}
ht_check( 'x' === Head_Trace::clean( 'x' ) && '' === trim( Head_Trace::clean( "<!-- Site Kit -->\n" ) ), 'H3 clean() a solas' );

// H4 ---------------------------------------------------------------------------------------------------------------------
$level = ob_get_level();
ob_start();
$start = $GLOBALS['ht']['hooks']['wp_head'][0][0];
$stop  = $GLOBALS['ht']['hooks']['wp_head'][1][0];
call_user_func( $start );
echo "<!-- Site Kit antes -->\n";
ob_start(); // Un plugin que abre su búfer en wp_head y lo cierra al final de la página.
echo "ajeno\n";
call_user_func( $stop );
ht_check( ob_get_level() === $level + 3, 'H4 el búfer ajeno sigue abierto (no se cierra uno que no es nuestro)', ob_get_level() - $level );
$ajeno = ob_get_clean();
$ours  = ob_get_clean();
$all   = ob_get_clean();
ht_check( "ajeno\n" === $ajeno && false !== strpos( $ours . $all, 'Site Kit antes' ), 'H4 nada se pierde: sin limpiar, pero completo', array( $ajeno, $ours, $all ) );
// Y la siguiente vuelta funciona normal.
$out = ht_do( 'wp_footer', function () { echo "<!-- Site Kit -->\nok\n"; } );
ht_check( false !== strpos( $out, 'ok' ) && false === strpos( $out, 'Site Kit' ), 'H4 la siguiente vuelta limpia normal', $out );
// Un búfer nuestro cerrado por otro (ob_end_flush de un tercero): stop() no cierra el del llamador.
$level = ob_get_level();
ob_start();
call_user_func( $start );
ob_end_flush();
call_user_func( $stop );
ht_check( ob_get_level() === $level + 1, 'H4 si otro cerró nuestro búfer, stop() no cierra uno ajeno', ob_get_level() - $level );
ob_end_clean();

// H5 ---------------------------------------------------------------------------------------------------------------------
$root = dirname( __DIR__ ) . '/digitalisimo-tools';
ht_check( false !== strpos( (string) file_get_contents( $root . '/digitalisimo-tools.php' ), "'includes/class-head-trace.php'" ), 'H5 digitalisimo-tools.php carga la clase' );
ht_check( (bool) preg_match( '/function boot\(\)[^\n]*Head_Trace::init\(\);/', (string) file_get_contents( $root . '/includes/class-plugin.php' ) ), 'H5 Plugin::boot() la arranca' );

if ( $problems ) {
	foreach ( $problems as $p ) echo "FALLA: $p\n";
	exit( 1 );
}
echo "DIGITALÍSIMO Tools: cabecera y feed sin generator ni comentarios de terceros.\n";
