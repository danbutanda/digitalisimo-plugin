<?php
/**
 * DIGITALÍSIMO Tools · cabecera y feed sin rastro de terceros (fase 1 de «eliminar todo rastro», 2026-12-09;
 * digitalisimo-tools/includes/class-head-trace.php). Sólo con los filtros del origen, sin búfer propio:
 *   H1  se engancha a `the_generator`, `googlesitekit_generator` y `gettext_google-site-kit`, y a ningún gancho que
 *       imprime la página (wp_head, wp_body_open, wp_footer, login_head, login_footer, template_redirect): sin búfer;
 *   H2  sin generator de WordPress (ni el de WooCommerce, que va dentro) en la cabecera ni en los feeds (rss2, atom,
 *       rdf, comment, html, xhtml); la exportación WXR lo conserva;
 *   H3  sin la meta generator de Site Kit y sin el texto de sus comentarios «… added by Site Kit» en el front y en el
 *       acceso (por su dominio de traducción, en el idioma que sea); sus demás textos no cambian, y en el escritorio,
 *       la REST, AJAX y el cron no se toca nada (su revisión de etiquetas compara con esos textos);
 *   H4  (revisión) `digitalisimo_tools_clean_head` en false lo apaga aunque se agregue después de arrancar Tools
 *       (un fragmento de código o el functions.php del tema);
 *   H5  (revisión) un tercero que abre su búfer en template_redirect y lo cierra en wp_head o wp_footer recibe todo;
 *   H6  el plugin lo carga y lo arranca.
 * Con el código anterior fallan H1, H3, H4 y H5 (y antes de la fase 1, todo: no existía la clase).
 *
 * Uso: php tests/tools-head-trace.php
 */
error_reporting( E_ALL );
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['ht'] = array( 'hooks' => array(), 'filters' => array(), 'admin' => false, 'ajax' => false, 'cron' => false );
$problems      = array();
function ht_check( $ok, $message, $detail = '' ) {
	if ( ! $ok ) $GLOBALS['problems'][] = $message . ( '' !== $detail ? ' · ' . substr( is_string( $detail ) ? $detail : json_encode( $detail ), 0, 600 ) : '' );
}
function add_filter( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['ht']['hooks'][ $hook ][] = array( $cb, $prio, $args ); return true; }
function add_action( $hook, $cb, $prio = 10, $args = 1 ) { return add_filter( $hook, $cb, $prio, $args ); }
/** Los ganchos registrados corren; un valor fijo en `filters` hace de filtro de un tercero que se agrega después. */
function apply_filters( $hook, $value, ...$rest ) {
	if ( array_key_exists( $hook, $GLOBALS['ht']['filters'] ) ) return $GLOBALS['ht']['filters'][ $hook ];
	$list = $GLOBALS['ht']['hooks'][ $hook ] ?? array();
	usort( $list, function ( $a, $b ) { return $a[1] <=> $b[1]; } );
	foreach ( $list as $h ) $value = call_user_func_array( $h[0], array_slice( array_merge( array( $value ), $rest ), 0, $h[2] ) );
	return $value;
}
function do_action( $hook ) {
	$list = $GLOBALS['ht']['hooks'][ $hook ] ?? array();
	usort( $list, function ( $a, $b ) { return $a[1] <=> $b[1]; } );
	foreach ( $list as $h ) call_user_func( $h[0] );
}
function is_admin() { return $GLOBALS['ht']['admin']; }
function wp_doing_ajax() { return $GLOBALS['ht']['ajax']; }
function wp_doing_cron() { return $GLOBALS['ht']['cron']; }
/** Como `translate()` de WordPress: el filtro del dominio sobre la traducción (aquí, el texto mismo o la traducción dada). */
function ht_t( $text, $translation = null ) { return apply_filters( 'gettext_google-site-kit', $translation ?? $text, $text, 'google-site-kit' ); }

$file = dirname( __DIR__ ) . '/digitalisimo-tools/includes/class-head-trace.php';
if ( ! is_file( $file ) ) { echo "FALLA: no existe digitalisimo-tools/includes/class-head-trace.php (cabecera y feed con generator y comentarios de terceros)\n"; exit( 1 ); }
require $file;
use Digitalisimo\Tools\Head_Trace;

// H1 ---------------------------------------------------------------------------------------------------------------------
Head_Trace::init();
$h = $GLOBALS['ht']['hooks'];
foreach ( array( 'the_generator', 'googlesitekit_generator', 'gettext_google-site-kit' ) as $hook ) ht_check( isset( $h[ $hook ] ), "H1 se engancha a {$hook}" );
foreach ( array( 'wp_head', 'wp_body_open', 'wp_footer', 'login_head', 'login_footer', 'template_redirect', 'shutdown' ) as $hook ) ht_check( empty( $h[ $hook ] ), "H1 (revisión) no envuelve {$hook} con un búfer propio", count( $h[ $hook ] ?? array() ) );

// H2 ---------------------------------------------------------------------------------------------------------------------
foreach ( array( 'html' => '<meta name="generator" content="WordPress 6.9" />', 'xhtml' => '<meta name="generator" content="WordPress 6.9" />' . "\n" . '<meta name="generator" content="WooCommerce 10.3" />', 'rss2' => '<generator>https://wordpress.org/?v=6.9</generator>', 'atom' => '<generator uri="https://wordpress.org/" version="6.9">WordPress</generator>', 'rdf' => '<admin:generatorAgent rdf:resource="https://wordpress.org/?v=6.9" />', 'comment' => '<!-- generator="WordPress/6.9" -->' ) as $type => $html ) {
	ht_check( '' === apply_filters( 'the_generator', $html, $type ), "H2 sin generator en {$type}" );
}
$export = '<!-- generator="WordPress/6.9" created="2026-12-09 10:00" -->';
ht_check( $export === apply_filters( 'the_generator', $export, 'export' ), 'H2 la exportación WXR conserva su comentario' );

// H3 ---------------------------------------------------------------------------------------------------------------------
ht_check( '' === apply_filters( 'googlesitekit_generator', '<meta name="generator" content="Site Kit by Google 1.193.0" />' ), 'H3 sin la meta generator de Site Kit' );
$comments = array(
	'Google tag (gtag.js) snippet added by Site Kit'                       => 'Fragmento de código de la etiqueta de Google (gtag.js) añadida por Site Kit',
	'End Google tag (gtag.js) snippet added by Site Kit'                   => null,
	'Google AdSense meta tags added by Site Kit'                           => 'Etiquetas meta de Google AdSense añadidas por Site Kit',
	'Google Tag Manager (noscript) snippet added by Site Kit'              => null,
	'Sign in with Google button added by Site Kit'                         => null,
	'End Google tag (gtag.js) consent mode dataLayer added by Site Kit'    => null,
	'Google tag gateway for advertisers snippet added by Site Kit'         => null,
	'Google %s snippet added by Site Kit'                                  => null,
);
foreach ( $comments as $text => $translation ) ht_check( '' === ht_t( $text, $translation ), "H3 en el front, sin el texto del comentario «{$text}»" );
foreach ( array( 'Site Kit', 'Sign in with Google', 'Analytics', 'Set up Site Kit' ) as $text ) ht_check( $text === ht_t( $text ), "H3 otro texto de Site Kit no cambia: {$text}" );
foreach ( array( 'admin', 'ajax', 'cron' ) as $where ) {
	$GLOBALS['ht'][ $where ] = true;
	ht_check( 'Google tag (gtag.js) snippet added by Site Kit' === ht_t( 'Google tag (gtag.js) snippet added by Site Kit' ), "H3 en {$where} el texto no cambia (la revisión de etiquetas de Site Kit lo busca)" );
	$GLOBALS['ht'][ $where ] = false;
}
define( 'REST_REQUEST', true );
ht_check( 'Google Analytics snippet added by Site Kit' === ht_t( 'Google Analytics snippet added by Site Kit' ), 'H3 en la REST el texto no cambia' );

// H4 ---------------------------------------------------------------------------------------------------------------------
$GLOBALS['ht']['filters']['digitalisimo_tools_clean_head'] = false; // Agregado después de init (functions.php, un fragmento).
$wpgen = '<meta name="generator" content="WordPress 6.9" />';
ht_check( $wpgen === apply_filters( 'the_generator', $wpgen, 'html' ), 'H4 (revisión) apagado después de arrancar: el generator de WordPress se queda' );
$skgen = '<meta name="generator" content="Site Kit by Google 1.193.0" />';
ht_check( $skgen === apply_filters( 'googlesitekit_generator', $skgen ), 'H4 (revisión) apagado: el de Site Kit se queda' );
unset( $GLOBALS['ht']['filters']['digitalisimo_tools_clean_head'] );

// H5 ---------------------------------------------------------------------------------------------------------------------
// Patrón de un plugin que reescribe el título: abre su búfer en template_redirect y lo cierra en wp_footer (-1).
$seen = null;
add_action( 'wp_footer', function () use ( &$seen ) { $c = ob_get_clean(); $seen = strlen( (string) $c ); echo str_replace( '<title>viejo</title>', '<title>NUEVO</title>', (string) $c ); }, -1 );
ob_start();
ob_start();
echo "<html><head><title>viejo</title>\n";
do_action( 'wp_head' );
echo "</head><body>contenido\n";
do_action( 'wp_footer' );
echo "</body></html>\n";
while ( ob_get_level() > 1 ) ob_end_flush();
$page = (string) ob_get_clean();
ht_check( $seen > 40 && false !== strpos( $page, '<title>NUEVO</title>' ) && false !== strpos( $page, '</html>' ), 'H5 (revisión) el búfer del tercero llega completo y su cambio se ve', array( $seen, $page ) );

// H6 ---------------------------------------------------------------------------------------------------------------------
$root = dirname( __DIR__ ) . '/digitalisimo-tools';
ht_check( false !== strpos( (string) file_get_contents( $root . '/digitalisimo-tools.php' ), "'includes/class-head-trace.php'" ), 'H6 digitalisimo-tools.php carga la clase' );
ht_check( (bool) preg_match( '/function boot\(\)[^\n]*Head_Trace::init\(\);/', (string) file_get_contents( $root . '/includes/class-plugin.php' ) ), 'H6 Plugin::boot() la arranca' );

if ( $problems ) {
	foreach ( $problems as $p ) echo "FALLA: $p\n";
	exit( 1 );
}
echo "DIGITALÍSIMO Tools: cabecera y feed sin generator ni comentarios de terceros, sin búfer propio.\n";
