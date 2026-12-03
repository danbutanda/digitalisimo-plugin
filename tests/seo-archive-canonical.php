<?php
/**
 * Canonical, título y descripción de los archivos (bug del 2026-12-03 en la tienda de un sitio con SEO 1.0.275), sin
 * WordPress:
 *   1. la tienda de WooCommerce (/tienda/, archivo del tipo product) publicaba `<link rel="canonical">` SIN la barra
 *      final (la URL respondía 301 a /tienda/), el título de WordPress («Tienda – Sitio») en vez de la plantilla del
 *      archivo de productos y ninguna meta descripción. Con las reglas de página «verbosas» de WordPress, WooCommerce
 *      deja como objeto consultado la PÁGINA de la tienda (WP_Post, sin `labels`), y el título quedaba vacío;
 *   2. su paginado es /tienda/page/2/, con la barra según la estructura de enlaces permanentes del sitio;
 *   3. si la página de la tienda tiene SEO propio (título o descripción escritos), manda;
 *   4. cualquier archivo de un tipo de contenido y la página de entradas usan su enlace permanente (con su barra y su
 *      paginado); un archivo de autor también lleva la barra del sitio;
 *   5. las páginas de comentarios (/entrada/comment-page-2/) apuntan su canonical a la entrada, no a sí mismas;
 *   6. con la tienda como portada, el canonical es la raíz (y /page/2/), no /tienda/, que redirige a la portada;
 *   7. una búsqueda dentro de un tipo (?s=x&post_type=product) se titula «Resultados para: x».
 * `get_post_type_archive_link()` y `get_permalink()` se comportan como en WordPress con WooCommerce.
 * Dominios y textos inventados.
 */
require_once __DIR__ . '/fixtures/php74.php';
define( 'ABSPATH', __DIR__ );

$GLOBALS['settings'] = array();
$GLOBALS['meta']     = array();
$GLOBALS['posts']    = array();
$GLOBALS['q']        = array();
$GLOBALS['structure'] = '/%postname%/';
$GLOBALS['warnings'] = array();
set_error_handler( function( $no, $msg, $file, $line ) { $GLOBALS['warnings'][] = "$msg ($file:$line)"; return true; } );

class Digitalisimo_Integrations_Settings {
	public static function get( $key, $fallback = '' ) { return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback; }
}
class Digitalisimo_Integrations_SEO_Resolver {
	public static function option( $key, $default = null ) { return Digitalisimo_Integrations_Settings::get( $key, $default ); }
	public static function post( $id, $key, $default = '' ) { return $default; }
	public static function foreign_seo() { return ''; }
}
class WP_Post { public $ID; public $post_title = ''; public $post_type = 'page'; public $post_excerpt = ''; public $post_content = ''; public function __construct( $a = array() ) { foreach ( $a as $k => $v ) $this->$k = $v; } }
class WP_Post_Type { public $name; public $labels; public $description = ''; public $has_archive = true; public function __construct( $name, $label, $description = '', $has_archive = true ) { $this->name = $name; $this->labels = (object) array( 'name' => $label, 'singular_name' => $label ); $this->description = $description; $this->has_archive = $has_archive; } }
class WP_Rewrite_Stub {
	public $pagination_base = 'page';
	public function using_permalinks() { return '' !== $GLOBALS['structure']; }
	public function __get( $name ) { return 'use_trailing_slashes' === $name ? '/' === substr( $GLOBALS['structure'], -1 ) : null; }
}
$GLOBALS['wp_rewrite'] = new WP_Rewrite_Stub();
$GLOBALS['wp']         = (object) array( 'request' => '' );

function digi_q( $key ) { return ! empty( $GLOBALS['q'][ $key ] ); }
function is_singular( $type = '' ) { return digi_q( 'singular' ); }
function is_tax() { return false; }
function is_category() { return false; }
function is_tag() { return false; }
function is_front_page() { return digi_q( 'front' ); }
function is_home() { return digi_q( 'home' ); }
function is_author() { return digi_q( 'author' ); }
function is_search() { return digi_q( 'search' ); }
function get_search_query( $escaped = true ) { return (string) ( $GLOBALS['q']['search'] ?? '' ); }
function is_paged() { return (int) ( $GLOBALS['q']['paged'] ?? 0 ) > 1; }
function is_post_type_archive( $type = '' ) { return digi_q( 'pta' ) && ( '' === $type || in_array( $GLOBALS['q']['post_type'], (array) $type, true ) ); }
function is_feed() { return false; }
function is_admin() { return false; }
function get_query_var( $key, $default = '' ) { $map = array( 'post_type' => $GLOBALS['q']['post_type'] ?? '', 'paged' => $GLOBALS['q']['paged'] ?? 0, 'cpage' => $GLOBALS['q']['cpage'] ?? 0 ); return $map[ $key ] ?? $default; }
function get_queried_object() { return $GLOBALS['q']['object'] ?? null; }
function get_queried_object_id() { $o = get_queried_object(); return $o instanceof WP_Post ? $o->ID : 0; }
function get_post_type_object( $type ) { return $GLOBALS['types'][ $type ] ?? null; }
function get_option( $key, $default = false ) { $o = array( 'page_for_posts' => $GLOBALS['q']['page_for_posts'] ?? 0, 'page_on_front' => $GLOBALS['q']['page_on_front'] ?? 0, 'show_on_front' => 'page', 'permalink_structure' => $GLOBALS['structure'] ); return $o[ $key ] ?? $default; }
function home_url( $path = '' ) { return 'https://s.test' . ( '' === $path ? '' : '/' . ltrim( $path, '/' ) ); }
function trailingslashit( $s ) { return rtrim( $s, '/\\' ) . '/'; }
function untrailingslashit( $s ) { return rtrim( $s, '/\\' ); }
function user_trailingslashit( $s, $type = '' ) { return '/' === substr( $GLOBALS['structure'], -1 ) ? trailingslashit( $s ) : untrailingslashit( $s ); }
function add_query_arg( $args, $url = '' ) { if ( ! is_array( $args ) ) { $args = array( $args => $url ); $url = func_get_arg( 2 ); } if ( ! $args ) return $url; return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args ); }
// Como WordPress: la página de portada tiene la raíz como enlace permanente.
function get_permalink( $id ) { $id = (int) ( is_object( $id ) ? $id->ID : $id ); $p = $GLOBALS['posts'][ $id ] ?? null; if ( $p && $id === (int) get_option( 'page_on_front' ) ) return home_url( '/' ); return $p ? home_url( user_trailingslashit( $p->slug ) ) : false; }
// Como WordPress (wp-includes/link-template.php): sale del `has_archive` del tipo (WooCommerce lo pone con el slug de la
// página de la tienda) y no sabe si esa página es la portada.
function get_post_type_archive_link( $type ) {
	$o = get_post_type_object( $type );
	if ( ! $o || ! $o->has_archive ) return false;
	if ( '' === $GLOBALS['structure'] ) return home_url( '?post_type=' . $type );
	$slug = true === $o->has_archive ? $type : $o->has_archive;
	return home_url( user_trailingslashit( $slug, 'post_type_archive' ) );
}
function wc_get_page_id( $page ) { return 'shop' === $page ? (int) ( $GLOBALS['q']['shop'] ?? -1 ) : -1; }
function get_post( $id ) { return $GLOBALS['posts'][ (int) ( is_object( $id ) ? $id->ID : $id ) ] ?? null; }
function get_the_title( $id = 0 ) { $p = get_post( $id ); return $p ? $p->post_title : ''; }
function get_post_meta( $id, $key, $single = true ) { return $GLOBALS['meta'][ (int) $id ][ $key ] ?? ''; }
function get_post_field( $field, $id ) { $p = get_post( $id ); return $p ? ( $p->$field ?? '' ) : ''; }
function get_bloginfo( $key ) { return 'description' === $key ? 'Lema del sitio de prueba.' : 'Sitio de Prueba'; }
function wp_strip_all_tags( $value ) { return trim( strip_tags( (string) $value ) ); }
function strip_shortcodes( $value ) { return (string) $value; }
function wp_date( $format ) { return gmdate( $format ); }
function get_the_terms( $id, $tax ) { return array(); }
function is_protected_meta( $key ) { return false; }
function sanitize_key( $key ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $key ) ); }
function is_wp_error( $v ) { return false; }

require __DIR__ . '/../digitalisimo-seo/includes/class-seo-variables.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-seo-suite.php';

$fails = 0;
function check( $ok, $message ) { global $fails; if ( $ok ) return; $fails++; fwrite( STDERR, "FALLA: {$message}\n" ); }
$S = 'Digitalisimo_Integrations_SEO_Suite';

$GLOBALS['types'] = array(
	'product'    => new WP_Post_Type( 'product', 'Productos', 'Aquí puedes ver todos los productos de la tienda.', 'tienda' ),
	'portafolio' => new WP_Post_Type( 'portafolio', 'Portafolio', '' ),
);
$GLOBALS['posts'] = array(
	50 => new WP_Post( array( 'ID' => 50, 'post_title' => 'Tienda', 'slug' => 'tienda' ) ),
	7  => new WP_Post( array( 'ID' => 7, 'post_title' => 'Blog', 'slug' => 'blog' ) ),
	9  => new WP_Post( array( 'ID' => 9, 'post_title' => 'Cómo destapar un drenaje', 'post_type' => 'post', 'slug' => 'entrada', 'post_content' => '<p>Guía para destapar un drenaje sin dañar la tubería.</p>' ) ),
);
$GLOBALS['settings'] = array(
	'seo_separator' => '|', 'seo_title_archive' => '%title%', 'seo_description_archive' => '%excerpt%',
	'seo_title_post' => '%title% %sep% %sitename%', 'seo_description_post' => '%excerpt%',
	'seo_type_templates' => array( 'product' => array( 'archive_title' => '%title% %sep% %sitename%' ) ),
);
$ctx = function( array $q, $request ) { $GLOBALS['q'] = $q; $GLOBALS['wp']->request = $request; $GLOBALS['warnings'] = array(); return Digitalisimo_Integrations_SEO_Suite::context(); };
$shop = array( 'pta' => true, 'post_type' => 'product', 'shop' => 50 );

// 1. La tienda con reglas verbosas (objeto consultado = la página de la tienda).
$c = $ctx( $shop + array( 'object' => $GLOBALS['posts'][50] ), 'tienda' );
check( ! $GLOBALS['warnings'], 'La tienda no da avisos de PHP: ' . implode( ' · ', $GLOBALS['warnings'] ) );
check( 'https://s.test/tienda/' === $c['canonical'], 'Canonical de la tienda con la barra final del sitio: «' . $c['canonical'] . '».' );
check( 'Tienda | Sitio de Prueba' === $c['title'], 'Título de la tienda con la plantilla del archivo de productos: «' . $c['title'] . '».' );
check( 'Tienda | Sitio de Prueba' === $S::title( 'Tienda – Sitio de Prueba' ), 'El <title> no es el de WordPress: «' . $S::title( 'Tienda – Sitio de Prueba' ) . '».' );
check( 'Aquí puedes ver todos los productos de la tienda.' === $c['description'], 'La tienda tiene meta descripción: «' . $c['description'] . '».' );
// Con el objeto del tipo (reglas no verbosas), lo mismo.
$c = $ctx( $shop + array( 'object' => $GLOBALS['types']['product'] ), 'tienda' );
check( 'https://s.test/tienda/' === $c['canonical'] && 'Tienda | Sitio de Prueba' === $c['title'], 'Con el tipo como objeto consultado, el mismo canonical y título: «' . $c['canonical'] . '», «' . $c['title'] . '».' );

// 2. Paginado.
$c = $ctx( $shop + array( 'object' => $GLOBALS['posts'][50], 'paged' => 2 ), 'tienda/page/2' );
check( 'https://s.test/tienda/page/2/' === $c['canonical'], 'Página 2 de la tienda: «' . $c['canonical'] . '».' );

// 3. SEO propio de la página de la tienda.
$GLOBALS['meta'][50] = array( 'digitalisimo_seo_title' => 'Tienda de plomería en Monterrey', 'digitalisimo_seo_description' => 'Refacciones y equipo de plomería con envío a todo Monterrey.' );
$c = $ctx( $shop + array( 'object' => $GLOBALS['posts'][50] ), 'tienda' );
check( 'Tienda de plomería en Monterrey' === $c['title'] && 'Refacciones y equipo de plomería con envío a todo Monterrey.' === $c['description'], 'El SEO propio de la página de la tienda manda: «' . $c['title'] . '».' );
$GLOBALS['meta'] = array();

// 4. Otros archivos de tipo, página de entradas, autor y estructura sin barra final.
$c = $ctx( array( 'pta' => true, 'post_type' => 'portafolio', 'object' => $GLOBALS['types']['portafolio'] ), 'portafolio' );
check( 'https://s.test/portafolio/' === $c['canonical'] && 'Portafolio' === $c['title'], 'Archivo de un tipo: «' . $c['canonical'] . '», «' . $c['title'] . '».' );
$c = $ctx( array( 'pta' => true, 'post_type' => 'portafolio', 'object' => $GLOBALS['types']['portafolio'], 'paged' => 3 ), 'portafolio/page/3' );
check( 'https://s.test/portafolio/page/3/' === $c['canonical'], 'Archivo de un tipo, página 3: «' . $c['canonical'] . '».' );
$c = $ctx( array( 'home' => true, 'page_for_posts' => 7, 'object' => $GLOBALS['posts'][7], 'paged' => 2 ), 'blog/page/2' );
check( 'https://s.test/blog/page/2/' === $c['canonical'], 'Página de entradas, página 2: «' . $c['canonical'] . '».' );
check( 'Blog' === $c['title'], 'La página de entradas se titula con su página, no con el nombre del sitio: «' . $c['title'] . '».' );
$c = $ctx( array( 'author' => true, 'object' => null ), 'author/ana' );
check( 'https://s.test/author/ana/' === $c['canonical'], 'Archivo de autor con la barra del sitio: «' . $c['canonical'] . '».' );
$GLOBALS['structure'] = '/%postname%';
$c = $ctx( array( 'pta' => true, 'post_type' => 'portafolio', 'object' => $GLOBALS['types']['portafolio'], 'paged' => 2 ), 'portafolio/page/2' );
check( 'https://s.test/portafolio/page/2' === $c['canonical'], 'Sitio sin barra final: sin barra también en el paginado: «' . $c['canonical'] . '».' );
$GLOBALS['structure'] = '';
$c = $ctx( array( 'pta' => true, 'post_type' => 'portafolio', 'object' => $GLOBALS['types']['portafolio'], 'paged' => 2 ), '' );
check( 'https://s.test/?post_type=portafolio&paged=2' === $c['canonical'], 'Enlaces simples: paginado con ?paged=2: «' . $c['canonical'] . '».' );
$GLOBALS['structure'] = '/%postname%/';
$c = $ctx( array( 'front' => true, 'home' => true ), '' );
check( 'https://s.test/' === $c['canonical'], 'Portada de últimas entradas: «' . $c['canonical'] . '».' );

// 6. La tienda como portada (WooCommerce con page_on_front = la tienda): WooCommerce deja is_post_type_archive, is_page y
//    is_front_page, y el objeto consultado es el tipo product. El canonical es la raíz, no /tienda/ (que redirige a la
//    portada), y su paginado /page/2/.
$front_shop = $shop + array( 'object' => $GLOBALS['types']['product'], 'front' => true, 'page_on_front' => 50 );
$c = $ctx( $front_shop, '' );
check( 'https://s.test/' === $c['canonical'], 'Tienda en la portada: canonical a la raíz: «' . $c['canonical'] . '».' );
$c = $ctx( $front_shop + array( 'paged' => 2 ), 'page/2' );
check( 'https://s.test/page/2/' === $c['canonical'], 'Tienda en la portada, página 2: «' . $c['canonical'] . '».' );

// 7. Búsqueda dentro de un tipo (?s=llave&post_type=product): manda la búsqueda, no el archivo de la tienda.
$c = $ctx( $shop + array( 'object' => $GLOBALS['types']['product'], 'search' => 'llave' ), '' );
check( 'Resultados para: llave' === $c['title'], 'Búsqueda de productos: «Resultados para: llave», no el título de la tienda: «' . $c['title'] . '».' );
check( false === strpos( (string) $c['canonical'], '/tienda/' ), 'Búsqueda de productos: el canonical no es la tienda: «' . $c['canonical'] . '».' );

// 5. Páginas de comentarios: canonical a la entrada.
$c = $ctx( array( 'singular' => true, 'object' => $GLOBALS['posts'][9], 'cpage' => 2 ), 'entrada/comment-page-2' );
check( 'https://s.test/entrada/' === $c['canonical'], 'Página 2 de comentarios: canonical a la entrada, sin /comment-page-2/: «' . $c['canonical'] . '».' );
$c = $ctx( array( 'singular' => true, 'object' => $GLOBALS['posts'][9] ), 'entrada' );
check( 'https://s.test/entrada/' === $c['canonical'], 'La entrada sigue con su propio canonical.' );

if ( $fails ) { fwrite( STDERR, "{$fails} falla(s).\n" ); exit( 1 ); }
echo "SEO: canonical, título y descripción de la tienda y de los archivos con la barra y el paginado del sitio; comentarios a la entrada.\n";
