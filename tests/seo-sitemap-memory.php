<?php
/**
 * Producción, 14-dic: en un sitio de noticias con unas 23 000 entradas hechas con Elements, /articulos.xml agotaba
 * 512 MB («Allowed memory size … exhausted», el último en class-wpdb.php). Sin WordPress, con una caché de objetos que
 * se porta como la de WordPress (get_post_meta() carga TODOS los metadatos de la entrada y nada se suelta solo):
 *   1. el archivo de artículos de 3 000 entradas con 96 KB de `_elementor_data` cada una sube la memoria menos de
 *      24 MB (antes: unos 300 MB, todo el postmeta del sitio en la caché);
 *   2. lo mismo sin `wp_cache_flush_runtime()` (WordPress < 6.1 o una caché persistente que no la ofrece);
 *   3. las URL y las imágenes son las de siempre, en el mismo orden, sin repetirse ni faltar;
 *   4. el tipo se parte en archivos de 2 000: articulos.xml (el de siempre, el primero) y articulos-2.xml, listados en
 *      el índice; articulos-1.xml y articulos-02.xml no existen y el multisitio sigue en un solo urlset;
 *   5. el sitemap de vídeo (hasta 1 000 entradas, cada una con todos sus metadatos) y el de noticias también quedan
 *      acotados.
 * Dominios inventados. Uso: php tests/seo-sitemap-memory.php
 */
ini_set( 'memory_limit', '1024M' );
define( 'ABSPATH', __DIR__ );
define( 'HOUR_IN_SECONDS', 3600 );

const DIGI_POSTS    = 3000;
const DIGI_ELEMENTS = 96 * 1024; // Bytes de _elementor_data por entrada.
const DIGI_ATTACH   = 1000000;   // ID del adjunto destacado = DIGI_ATTACH + ID de la entrada.
const DIGI_VIDEO    = 'digitalisimo_seo_video';

$GLOBALS['digi_multisite'] = false;
$GLOBALS['digi_runtime']   = true; // ¿La caché ofrece flush_runtime?
$GLOBALS['digi_cache']     = array();
$GLOBALS['digi_video_ids'] = array();

/* ---- La «base de datos»: se genera al leerla, así sólo ocupa memoria lo que la caché guarda. ---- */
function digi_is_post( $id ) { return $id >= 1 && $id <= DIGI_POSTS; }
function digi_is_attachment( $id ) { return digi_is_post( $id - DIGI_ATTACH ); }
function digi_row( $id ) {
	if ( digi_is_post( $id ) ) return (object) array( 'ID' => $id, 'post_type' => 'post', 'post_status' => 'publish', 'post_password' => '', 'post_name' => 'nota-' . $id, 'post_title' => 'Nota ' . $id, 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - $id ), 'post_content' => str_repeat( '<p>Texto de la nota.</p>', 60 ) . '<img src="https://noticias.test/wp-content/uploads/cuerpo-' . $id . '.jpg">' );
	if ( digi_is_attachment( $id ) ) return (object) array( 'ID' => $id, 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_password' => '', 'post_name' => 'foto-' . $id, 'post_title' => 'Foto', 'post_content' => '' );
	return null;
}
function digi_all_meta( $id ) {
	if ( digi_is_post( $id ) ) {
		$meta = array( '_thumbnail_id' => array( (string) ( DIGI_ATTACH + $id ) ), '_elementor_data' => array( str_repeat( 'x', DIGI_ELEMENTS ) . $id ), '_edit_lock' => array( '1:1' ) );
		if ( in_array( $id, $GLOBALS['digi_video_ids'], true ) ) $meta[ DIGI_VIDEO ] = array( array( 'name' => 'Vídeo ' . $id, 'description' => 'Un vídeo.', 'thumbnailUrl' => 'https://noticias.test/v' . $id . '.jpg', 'contentUrl' => 'https://noticias.test/v' . $id . '.mp4' ) );
		return $meta;
	}
	if ( digi_is_attachment( $id ) ) return array( '_wp_attached_file' => array( '2026/12/foto-' . $id . '.jpg' ), '_wp_attachment_metadata' => array( array( 'width' => 1200, 'height' => 800 ) ) );
	return array();
}

/* ---- Caché de objetos como la de WordPress (WP_Object_Cache). ---- */
function wp_cache_get( $key, $group = '' ) { return $GLOBALS['digi_cache'][ $group ][ $key ] ?? false; }
function wp_cache_set( $key, $value, $group = '' ) { $GLOBALS['digi_cache'][ $group ][ $key ] = $value; return true; }
function wp_cache_delete( $key, $group = '' ) { unset( $GLOBALS['digi_cache'][ $group ][ $key ] ); return true; }
function wp_cache_supports( $feature ) { return 'flush_runtime' === $feature && $GLOBALS['digi_runtime']; }
function wp_cache_flush_runtime() { $GLOBALS['digi_cache'] = array(); return true; }
function _prime_post_caches( $ids, $terms = true, $meta = true ) {
	foreach ( $ids as $id ) if ( false === wp_cache_get( $id, 'posts' ) && ( $row = digi_row( $id ) ) ) wp_cache_set( $id, $row, 'posts' );
	if ( $meta ) foreach ( $ids as $id ) if ( false === wp_cache_get( $id, 'post_meta' ) ) wp_cache_set( $id, digi_all_meta( $id ), 'post_meta' );
}
function get_post( $id ) {
	$id = is_object( $id ) ? $id->ID : (int) $id;
	$post = wp_cache_get( $id, 'posts' );
	if ( false === $post && ( $post = digi_row( $id ) ) ) wp_cache_set( $id, $post, 'posts' );
	return $post ?: null;
}
function get_post_meta( $id, $key, $single = false ) {
	$all = wp_cache_get( $id, 'post_meta' );
	if ( false === $all ) { $all = digi_all_meta( $id ); wp_cache_set( $id, $all, 'post_meta' ); } // update_meta_cache(): todas las claves.
	return isset( $all[ $key ] ) ? ( $single ? $all[ $key ][0] : $all[ $key ] ) : ( $single ? '' : array() );
}
class Digi_WPDB {
	public $postmeta = 'wp_postmeta';
	public function get_results( $sql ) {
		if ( ! preg_match( "/meta_key = '_thumbnail_id' AND post_id IN \\(([0-9,]+)\\)/", $sql, $m ) ) throw new RuntimeException( 'Consulta inesperada: ' . $sql );
		$rows = array();
		foreach ( explode( ',', $m[1] ) as $id ) if ( digi_is_post( (int) $id ) ) $rows[] = (object) array( 'post_id' => $id, 'meta_value' => (string) ( DIGI_ATTACH + (int) $id ) );
		return $rows;
	}
}
$GLOBALS['wpdb'] = new Digi_WPDB();

/* ---- Lo demás de WordPress que usa el sitemap. ---- */
function is_multisite() { return $GLOBALS['digi_multisite']; }
function home_url( $path = '/' ) { return 'https://noticias.test' . $path; }
function get_option( $key, $default = null ) { return array( 'blog_public' => 1, 'show_on_front' => 'page' )[ $key ] ?? $default; }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function sanitize_title( $text ) { return strtolower( preg_replace( '/[^a-z0-9-]/i', '-', $text ) ); }
function get_post_types( $args, $output ) { return array( 'page' => (object) array( 'label' => 'Paginas' ), 'post' => (object) array( 'label' => 'Entradas' ) ); }
function get_posts( $args ) {
	if ( 'post' !== $args['post_type'] && array( 'post' ) !== (array) $args['post_type'] ) return array();
	$ids = range( 1, DIGI_POSTS );
	foreach ( (array) ( $args['meta_query'] ?? array() ) as $clause ) if ( is_array( $clause ) && DIGI_VIDEO === ( $clause['key'] ?? '' ) ) $ids = $GLOBALS['digi_video_ids'];
	$per = (int) $args['posts_per_page'];
	return array_slice( $ids, ( (int) ( $args['paged'] ?? 1 ) - 1 ) * $per, $per );
}
function get_permalink( $id ) { $post = get_post( $id ); return $post && 'post' === $post->post_type ? home_url( '/' . $post->post_name . '/' ) : false; }
function wp_get_attachment_url( $id ) { $post = get_post( $id ); if ( ! $post || 'attachment' !== $post->post_type ) return false; return 'https://noticias.test/wp-content/uploads/' . get_post_meta( $id, '_wp_attached_file', true ); }
function wp_get_upload_dir() { return array( 'baseurl' => 'https://noticias.test/wp-content/uploads' ); }
function get_current_blog_id() { return 1; }
function untrailingslashit( $text ) { return rtrim( $text, '/' ); }
function esc_xml( $text ) { return htmlspecialchars( (string) $text, ENT_XML1 | ENT_QUOTES, 'UTF-8' ); }
function wp_strip_all_tags( $text ) { return trim( strip_tags( (string) $text ) ); }
function apply_filters( $hook, $value, ...$args ) { return $value; }
function get_bloginfo( $what ) { return 'Noticias'; }
function absint( $v ) { return abs( (int) $v ); }
function get_locale() { return 'es_MX'; }
function get_post_time( $format, $gmt, $id ) { return gmdate( $format, strtotime( get_post( $id )->post_date_gmt ) ); }
function get_the_title( $id ) { return get_post( $id )->post_title; }
function get_transient( $k ) { return false; }
function set_transient( $k, $v, $t = 0 ) { return true; }
class Digitalisimo_Integrations_SEO_Resolver { public static function option( $key, $default = null ) { return array( 'seo_sitemap_images' => 1, 'seo_sitemap_news_enabled' => 1, 'seo_sitemap_video_enabled' => 1 )[ $key ] ?? $default; } public static function foreign_seo() { return ''; } }
class Digitalisimo_Integrations_SEO_Suite { public static function sitemap_posts( $types ) { return $types; } public static function sitemap_query( $args, $type ) { return $args; } public static function sanitize_sitemap_list( $v ) { return (string) $v; } }
class Digitalisimo_Integrations_Video { const META = DIGI_VIDEO; }
require __DIR__ . '/../digitalisimo-seo/includes/class-sitemap.php';
$s = Digitalisimo_Integrations_Sitemap::class;

$fails = 0;
function check( $ok, $message ) { global $fails; if ( $ok ) { echo "OK: {$message}\n"; return; } $fails++; echo "FALLA: {$message}\n"; }
/** Genera, devuelve la salida y cuánto subió la memoria sobre lo que había al empezar (MB). */
function digi_measure( callable $fn ) {
	$GLOBALS['digi_cache'] = array();
	gc_collect_cycles();
	if ( function_exists( 'memory_reset_peak_usage' ) ) memory_reset_peak_usage();
	$base = memory_get_usage();
	ob_start(); $fn(); $xml = ob_get_clean();
	$peak = ( memory_get_peak_usage() - $base - strlen( $xml ) ) / 1048576;
	$GLOBALS['digi_cache'] = array();
	return array( $xml, round( $peak, 1 ) );
}
$expected = function( $from, $to ) {
	$out = '';
	for ( $id = $from; $id <= $to; $id++ ) $out .= '<url><loc>https://noticias.test/nota-' . $id . '/</loc><image:image><image:loc>https://noticias.test/wp-content/uploads/2026/12/foto-' . ( DIGI_ATTACH + $id ) . '.jpg</image:loc></image:image><image:image><image:loc>https://noticias.test/wp-content/uploads/cuerpo-' . $id . ".jpg</image:loc></image:image></url>\n";
	return $out;
};
$body = function( $xml ) { return preg_replace( '#^.*?<urlset[^>]*>\n|</urlset>\n$#s', '', $xml ); };
$paged = method_exists( $s, 'page_filename' );

// 1. Memoria con flush_runtime (WordPress ≥ 6.1 y cachés como Redis Object Cache).
list( $xml, $mb ) = digi_measure( function() use ( $s ) { $s::urls_xml( array( 'post' ) ); } );
echo "   Artículos, " . DIGI_POSTS . " entradas en un solo archivo: {$mb} MB\n";
check( $mb < 24, "El archivo de artículos completo sube la memoria menos de 24 MB (subió {$mb} MB)" );
check( $expected( 1, DIGI_POSTS ) === $body( $xml ), 'Las URL y sus imágenes son las de siempre, en orden y sin faltar ninguna' );

// 2. Sin flush_runtime: se quitan las entradas del lote.
$GLOBALS['digi_runtime'] = false;
list( $xml, $mb ) = digi_measure( function() use ( $s ) { $s::urls_xml( array( 'post' ) ); } );
echo "   Lo mismo sin wp_cache_flush_runtime(): {$mb} MB\n";
check( $mb < 24, "Sin wp_cache_flush_runtime() la memoria también queda acotada (subió {$mb} MB)" );
check( $expected( 1, DIGI_POSTS ) === $body( $xml ), 'Sin wp_cache_flush_runtime() la salida es la misma' );
$GLOBALS['digi_runtime'] = true;

// 3 y 4. Archivos de 2 000 URLs: el primero conserva su nombre, el índice los lista y las rutas se reconocen.
if ( $paged ) {
	list( $one ) = digi_measure( function() use ( $s ) { $s::urls_xml( array( 'post' ), 1 ); } );
	list( $two ) = digi_measure( function() use ( $s ) { $s::urls_xml( array( 'post' ), 2 ); } );
	check( $expected( 1, 2000 ) === $body( $one ) && $expected( 2001, DIGI_POSTS ) === $body( $two ), 'articulos.xml lleva las 2 000 primeras y articulos-2.xml el resto, sin repetir ni perder ninguna' );
	ob_start(); $s::index_xml(); $index = ob_get_clean();
	check( 1 === substr_count( $index, '<loc>https://noticias.test/articulos.xml</loc>' ) && 1 === substr_count( $index, '<loc>https://noticias.test/articulos-2.xml</loc>' ) && false === strpos( $index, 'articulos-3.xml' ), 'El índice lista articulos.xml y articulos-2.xml, y nada más de artículos' );
	check( false === strpos( $index, 'paginas.xml' ), 'Con la portada estática, un tipo sin contenidos sigue fuera del índice' );
	check( 2 === $s::pages( 'post' ) && 0 === $s::pages( 'page' ), 'Cuenta de archivos por tipo' );
	foreach ( array( '/articulos-2.xml' => array( 'type' => 'post', 'slash' => false, 'page' => 2 ), '/articulos-2.xml/' => array( 'type' => 'post', 'slash' => true, 'page' => 2 ), '/articulos.xml' => array( 'type' => 'post', 'slash' => false ), '/articulos-1.xml' => array(), '/articulos-02.xml' => array(), '/articulos-2.xml.gz' => array(), '/paginas-3.xml' => array( 'type' => 'page', 'slash' => false, 'page' => 3 ) ) as $uri => $route ) {
		$_SERVER['REQUEST_URI'] = $uri;
		check( $route === $s::requested(), 'Ruta ' . $uri . ': ' . json_encode( $s::requested() ) );
	}
	$GLOBALS['digi_multisite'] = true;
	$_SERVER['REQUEST_URI'] = '/articulos-2.xml';
	check( array() === $s::requested(), 'En una red no hay archivos numerados' );
	$GLOBALS['digi_multisite'] = false;
} else {
	check( false, 'El tipo se parte en archivos de 2 000 URLs (page_filename no existe)' );
}

// 5. Vídeo: hasta 1 000 entradas con todos sus metadatos.
$GLOBALS['digi_video_ids'] = range( 1, 1000 );
list( $xml, $mb ) = digi_measure( function() use ( $s ) { $s::video_xml(); } );
echo "   Sitemap de vídeo, 1 000 entradas: {$mb} MB\n";
check( $mb < 24, "El sitemap de vídeo sube la memoria menos de 24 MB (subió {$mb} MB)" );
check( 1000 === substr_count( $xml, '<video:video>' ) && false !== strpos( $xml, '<loc>https://noticias.test/nota-1000/</loc><video:video><video:thumbnail_loc>https://noticias.test/v1000.jpg' ), 'El sitemap de vídeo lleva las 1 000 entradas' );
// Noticias: las 1 000 más recientes de las últimas 48 h.
list( $xml, $mb ) = digi_measure( function() use ( $s ) { $s::news_xml(); } );
echo "   Sitemap de noticias, 1 000 entradas: {$mb} MB\n";
check( $mb < 24 && 1000 === substr_count( $xml, '<news:news>' ) && false !== strpos( $xml, '<loc>https://noticias.test/nota-1/</loc>' ), "El sitemap de noticias lleva sus 1 000 entradas con memoria acotada (subió {$mb} MB)" );

if ( $fails ) { echo "Sitemap con memoria acotada: {$fails} fallas.\n"; exit( 1 ); }
echo "Sitemap con memoria acotada: archivos de 2 000 URLs, lotes sin metadatos y caché soltada por lote.\n";
