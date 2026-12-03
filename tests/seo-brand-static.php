<?php
/**
 * DIGITALÍSIMO SEO · cero rastro (pedido del dueño del 2026-12-03, puntos 1 y 2 del plan):
 *   Z1  ningún texto visible del PHP nombra un plugin de referencia fuera de la lista justificada (tests/lib/brand-static.php);
 *   Z2  las pantallas de importar de Rank Math, Yoast y SEOPress no pintan nada (ni su nombre) sin datos de ese plugin
 *       ni una importación anterior, y sí lo hacen con datos;
 *   Z3  el inventario de keywords y el bloque «Importar SEO desde otro plugin» nombran Rank Math o Yoast sólo con datos
 *       suyos; la pestaña «Importar» dice «otro plugin SEO» si ninguno pinta;
 *   Z4  la ayuda de Google Tracking no nombra «Custom Code» y nombra Site Kit sólo si está activo o dejó valores;
 *   Z5  la meta generator de WooCommerce sale oculta de fábrica, también en los sitios y redes que la guardaron a la vista
 *       (una vez) y el importador de Rank Math nunca la vuelve a mostrar.
 * Con el código anterior fallan Z1 a Z5.
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
require __DIR__ . '/lib/brand-static.php';
$fails = array();
function zcheck( $ok, $what ) { if ( ! $ok ) $GLOBALS['fails'][] = $what; }
$root = dirname( __DIR__ ) . '/digitalisimo-seo';

// Z1 · textos visibles.
$allow = array(
	array( '#^includes/class-(rankmath|yoast|seopress)-import\.php$#', null, 'Importadores con datos: su pantalla y sus notas sólo se pintan con datos de ese plugin en el sitio (Z2) o una importación anterior.' ),
	array( '#^includes/class-seo\.php$#', "/^'(Rank Math|Yoast SEO)'$/", 'Etiquetas de la columna «Fuente» y del bloque de importar: sólo salen con keywords o datos de ese plugin (Z3).' ),
	array( '#^includes/class-seo-resolver\.php$#', "/^'(Rank Math|Yoast SEO|SEOPress)'$/", 'Nombre del plugin SEO que está activo en el sitio (FOREIGN): el aviso de convivencia sólo sale con él activo.' ),
	array( '#^includes/class-seo-suite\.php$#', "/^'Rank Math'$/", 'Aviso de convivencia: compara con el plugin SEO activo (FOREIGN) para ofrecer su importación sólo con Rank Math activo.' ),
	array( '#^includes/class-seo-suite\.php$#', '/Site Kit está activo en este sitio/', 'Ayuda de Google Tracking: Site Kit sólo se nombra si está activo (Z4).' ),
	array( '#^includes/class-seo-suite\.php$#', '/ID detectado automáticamente de Site Kit/', 'Sólo bajo un campo cuyo valor vino de Site Kit en este sitio.' ),
	array( '#^includes/class-seo-suite\.php$#', '/por ejemplo, con Rank Math/', 'Pendiente del punto 6 del plan de cero rastro: ayuda de «Quitar /product/» (ajuste de red y de sitio).' ),
	array( '#^includes/performance/class-performance-tracking\.php$#', '/Site Kit/', 'Inventario de Site Kit: sólo con Site Kit activo o con valores suyos guardados en el sitio (Z4).' ),
	array( '#^includes/performance/class-performance-migration\.php$#', "/^'Site Kit activo'$/", 'Estado del tracking: sólo con Site Kit activo.' ),
	array( '#^includes/class-redirections\.php$#', '/importación de Rank Math/', 'Aviso que sólo sale después de una importación de Rank Math (la que apagó el ajuste).' ),
	array( '#^includes/class-redirections\.php$#', '/Columnas: id, source/', 'Pendiente del punto 6: ayuda del CSV de redirecciones (formato de exportación de Rank Math).' ),
	array( '#^includes/class-seo-abilities\.php$#', '/estado del importador de Rank Math/', 'Descripción de una herramienta MCP para la IA del dueño (no la ve un visitante). Pendiente del punto 6.' ),
	array( '#^includes/class-plugin-catalog\.php$#', null, 'Pendiente del punto 6: descripción de DIGITALÍSIMO Migración en el catálogo de plugins (dice qué plugins reemplaza).' ),
);
foreach ( brand_static_check( $root, $allow, array( '#^vendor/#', '#/node_modules/#' ) ) as $f ) $fails[] = 'Z1 ' . $f;

// Z2 · las pantallas de importar, con el código real y un $wpdb de mentira.
if ( ! function_exists( 'current_user_can' ) ) { function current_user_can() { return true; } }
if ( ! function_exists( 'get_option' ) ) { function get_option( $name, $default = false ) { return $GLOBALS['zopt'][ $name ] ?? $default; } }
foreach ( array( 'esc_html', 'esc_attr', 'esc_url', 'number_format_i18n', 'sanitize_key', 'wp_kses_post' ) as $fn ) if ( ! function_exists( $fn ) ) eval( "function $fn( \$v ) { return (string) \$v; }" ); // phpcs:ignore Squiz.PHP.Eval
if ( ! function_exists( 'absint' ) ) { function absint( $v ) { return abs( (int) $v ); } }
if ( ! function_exists( 'admin_url' ) ) { function admin_url( $p = '' ) { return 'https://sitio.test/wp-admin/' . $p; } }
if ( ! function_exists( 'wp_nonce_field' ) ) { function wp_nonce_field() {} }
if ( ! function_exists( 'submit_button' ) ) { function submit_button( $label ) { echo '<button>' . $label . '</button>'; } }
if ( ! function_exists( 'add_action' ) ) { function add_action() {} }
if ( ! function_exists( 'is_serialized' ) ) { function is_serialized( $d ) { return false; } }
if ( ! function_exists( 'wp_date' ) ) { function wp_date( $f, $t ) { return gmdate( $f, $t ); } }
class Z_Wpdb {
	public $prefix = 'wp_', $postmeta = 'wp_postmeta', $termmeta = 'wp_termmeta', $posts = 'wp_posts', $options = 'wp_options';
	public $count = 0;
	public function esc_like( $s ) { return $s; }
	public function prepare( $q, ...$a ) { return $q . ' ' . json_encode( $a ); }
	public function get_var( $q ) { return 0 === strpos( $q, 'SHOW TABLES' ) ? null : $this->count; }
	public function get_results() { return array(); }
	public function get_col() { return array(); }
}
$GLOBALS['wpdb'] = new Z_Wpdb();
$GLOBALS['zopt'] = array();
require $root . '/includes/class-seo-variables.php';
foreach ( array( 'rankmath', 'yoast', 'seopress' ) as $name ) require $root . '/includes/class-' . $name . '-import.php';
$importers = array( 'Rank Math' => 'Digitalisimo_Integrations_RankMath_Import', 'Yoast' => 'Digitalisimo_Integrations_Yoast_Import', 'SEOPress' => 'Digitalisimo_Integrations_SEOPress_Import' );
foreach ( $importers as $label => $class ) {
	ob_start();
	$shown = $class::render();
	$html  = (string) ob_get_clean();
	zcheck( false === $shown && '' === $html, "Z2 sin datos de {$label} su pantalla pinta algo o no devuelve false: " . substr( strip_tags( $html ), 0, 120 ) );
}
$GLOBALS['wpdb']->count = 3;
ob_start();
$shown = Digitalisimo_Integrations_RankMath_Import::render();
$html  = (string) ob_get_clean();
zcheck( true === $shown && false !== strpos( $html, 'Importar desde Rank Math' ), 'Z2 con datos de Rank Math su pantalla no se pinta o no devuelve true.' );

// Z3 a Z5 · el código que decide (estático: esas pantallas cargan medio WordPress).
$seo   = (string) file_get_contents( $root . '/includes/class-seo.php' );
$suite = (string) file_get_contents( $root . '/includes/class-seo-suite.php' );
zcheck( false === strpos( $seo, 'guardadas en Digitalisimo, Rank Math o Yoast SEO' ) && false !== strpos( $seo, '$others' ), 'Z3 el inventario de keywords nombra Rank Math y Yoast SEO sin datos suyos.' );
zcheck( false === strpos( $seo, 'No se encontraron keywords en los campos de Digitalisimo, Rank Math o Yoast SEO' ), 'Z3 el inventario vacío nombra Rank Math y Yoast SEO.' );
zcheck( (bool) preg_match( '/if \( \$names \) \{\s*echo \'<hr><h2>Importar SEO desde otro plugin/', $seo ) && false !== strpos( $seo, 'function legacy_found()' ), 'Z3 «Importar SEO desde otro plugin» sale sin datos de Rank Math ni de Yoast.' );
zcheck( false !== strpos( $suite, 'if ( $importer::render() )' ) && false !== strpos( $suite, 'no tiene datos de otro plugin SEO que importar' ), 'Z3 la pestaña «Importar» no se arma con lo que pintan los importadores.' );
foreach ( array( 'rankmath', 'yoast', 'seopress' ) as $name ) {
	$src = (string) file_get_contents( $root . '/includes/class-' . $name . '-import.php' );
	zcheck( false !== strpos( $src, 'if ( ! $shown && null === $queued ) { ob_end_clean(); return false; }' ), "Z3 la pestaña de red de {$name} se pinta sin datos en la red." );
}
$code = function ( $file ) use ( $root ) {
	$out = '';
	foreach ( token_get_all( (string) file_get_contents( $root . '/' . $file ) ) as $t ) if ( is_array( $t ) && in_array( $t[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE ), true ) ) $out .= $t[1] . "\n";
	return $out;
};
foreach ( array( 'includes/class-seo-suite.php', 'includes/performance/class-performance-migration.php', 'includes/performance/class-performance-tracking.php' ) as $file ) {
	zcheck( false === strpos( $code( $file ), 'Custom Code' ), "Z4 {$file} nombra «Custom Code» en un texto." );
}
$tracking = (string) file_get_contents( $root . '/includes/performance/class-performance-tracking.php' );
zcheck( false !== strpos( $tracking, 'if ( ! $active && ! $inventory ) return;' ), 'Z4 el inventario de Site Kit se pinta sin Site Kit activo ni valores suyos.' );
zcheck( (bool) preg_match( "/'seo_wc_remove_generator'\s*=>\s*1,/", (string) file_get_contents( $root . '/includes/class-settings.php' ) ) && false !== strpos( $suite, "option( 'seo_wc_remove_generator', 1 )" ), 'Z5 la meta generator de WooCommerce no sale oculta de fábrica.' );

// Z5 · también en los sitios (y la red) que guardaron el ajuste apagado: una vez, después manda lo que se guarde.
if ( ! function_exists( 'update_option' ) ) { function update_option( $k, $v, $a = null ) { $GLOBALS['zopt'][ $k ] = $v; return true; } }
if ( ! function_exists( 'is_multisite' ) ) { function is_multisite() { return ! empty( $GLOBALS['zmulti'] ); } }
if ( ! function_exists( 'is_network_admin' ) ) { function is_network_admin() { return ! empty( $GLOBALS['zmulti'] ); } }
if ( ! function_exists( 'get_site_option' ) ) { function get_site_option( $k, $d = false ) { return $GLOBALS['zsite'][ $k ] ?? $d; } }
if ( ! function_exists( 'update_site_option' ) ) { function update_site_option( $k, $v ) { $GLOBALS['zsite'][ $k ] = $v; return true; } }
require_once $root . '/includes/class-settings.php';
$S = 'Digitalisimo_Integrations_Settings';
if ( method_exists( $S, 'hide_wc_generator' ) ) {
	$GLOBALS['zmulti'] = true;
	$GLOBALS['zopt'][ $S::OPTION ]  = array( 'seo_wc_remove_generator' => 0, 'otra' => 'x' );
	$GLOBALS['zsite'][ $S::OPTION ] = array( 'seo_wc_remove_generator' => '' );
	$S::hide_wc_generator();
	zcheck( 1 === $GLOBALS['zopt'][ $S::OPTION ]['seo_wc_remove_generator'] && 'x' === $GLOBALS['zopt'][ $S::OPTION ]['otra'] && 1 === $GLOBALS['zsite'][ $S::OPTION ]['seo_wc_remove_generator'], 'Z5 un sitio o una red que guardó la meta generator a la vista no pasa a ocultarla.' );
	$GLOBALS['zopt'][ $S::OPTION ]['seo_wc_remove_generator'] = 0;
	$S::hide_wc_generator();
	zcheck( 0 === $GLOBALS['zopt'][ $S::OPTION ]['seo_wc_remove_generator'], 'Z5 después de la primera vez, lo que el administrador guarde manda.' );
	unset( $GLOBALS['zopt'][ $S::OPTION ], $GLOBALS['zopt'][ $S::WC_GENERATOR_MIGRATION ] );
	$S::hide_wc_generator();
	zcheck( ! isset( $GLOBALS['zopt'][ $S::OPTION ] ), 'Z5 un sitio sin ajustes guardados no recibe ajustes nuevos (manda el valor por defecto).' );
	zcheck( false !== strpos( (string) file_get_contents( $root . '/includes/class-settings.php' ), "add_action( 'admin_init', array( __CLASS__, 'hide_wc_generator' ), 1 );" ), 'Z5 hide_wc_generator() no se engancha.' );
} else {
	zcheck( false, 'Z5 falta Digitalisimo_Integrations_Settings::hide_wc_generator().' );
}

if ( $fails ) {
	foreach ( $fails as $f ) fwrite( STDERR, "FALLA: {$f}\n" );
	exit( 1 );
}
echo "DIGITALÍSIMO SEO sin rastro de terceros en lo visible (Z1 a Z5).\n";
