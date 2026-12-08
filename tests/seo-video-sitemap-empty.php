<?php
/**
 * Prueba de aceptación del 8-dic: video-sitemap.xml respondía 200 con 0 URLs y estaba declarado en robots.txt y en el
 * índice. Sin vídeos publicables no se declara en ninguno de los dos; la URL sigue respondiendo con un urlset vacío,
 * igual que los sitemaps por tipo sin contenidos (que el índice tampoco lista). Dominios inventados.
 */
define( 'ABSPATH', __DIR__ );
$GLOBALS['items'] = array( 'page' => array( 10 => 'https://individual.test/servicios/' ), 'post' => array( 20 => 'https://individual.test/noticia/', 21 => 'https://individual.test/otra/' ) );
$GLOBALS['meta']  = array();
$GLOBALS['opts']  = array( 'seo_sitemap_video_enabled' => 1, 'seo_sitemap_images' => 0 );
$GLOBALS['queries'] = 0;
function is_multisite() { return false; }
function home_url( $path = '/' ) { return 'https://individual.test' . $path; }
function get_option( $key, $default = null ) { return array( 'blog_public' => 1, 'show_on_front' => 'posts' )[ $key ] ?? $default; }
function wp_parse_url( $url, $part ) { return parse_url( $url, $part ); }
function sanitize_title( $text ) { return strtolower( preg_replace( '/[^a-z0-9-]/', '-', $text ) ); }
function get_post_types( $args, $output ) { return array( 'page' => (object) array( 'label' => 'Páginas' ), 'post' => (object) array( 'label' => 'Entradas' ) ); }
function get_posts( $args ) {
	$GLOBALS['queries']++;
	$ids = array_keys( $GLOBALS['items'][ $args['post_type'] ] ?? array() );
	foreach ( (array) ( $args['meta_query'] ?? array() ) as $clause ) if ( is_array( $clause ) && 'EXISTS' === ( $clause['compare'] ?? '' ) ) $ids = array_values( array_filter( $ids, function( $id ) use ( $clause ) { return isset( $GLOBALS['meta'][ $id ][ $clause['key'] ] ); } ) );
	return array_slice( $ids, ( ( $args['paged'] ?? 1 ) - 1 ) * $args['posts_per_page'], $args['posts_per_page'] );
}
function get_post_meta( $id, $key, $single = true ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
function get_permalink( $id ) { foreach ( $GLOBALS['items'] as $posts ) if ( isset( $posts[ $id ] ) ) return $posts[ $id ]; return false; }
function get_post( $id ) { return (object) array( 'ID' => $id ); }
function untrailingslashit( $text ) { return rtrim( $text, '/' ); }
function esc_xml( $text ) { return htmlspecialchars( $text, ENT_XML1 | ENT_QUOTES, 'UTF-8' ); }
function wp_strip_all_tags( $text ) { return trim( strip_tags( (string) $text ) ); }
function apply_filters( $hook, $value, ...$args ) { return $value; }
$GLOBALS['transients'] = array();
function get_transient( $k ) { return array_key_exists( $k, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $k ] : false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
class Digitalisimo_Integrations_SEO_Resolver { public static function option( $key, $default = null ) { return $GLOBALS['opts'][ $key ] ?? $default; } public static function foreign_seo() { return ''; } }
class Digitalisimo_Integrations_SEO_Suite { public static function sitemap_posts( $types ) { return $types; } public static function sitemap_query( $args, $type ) { return $args; } }
class Digitalisimo_Integrations_Video { const META = 'digitalisimo_seo_video'; }
require __DIR__ . '/../digitalisimo-seo/includes/class-sitemap.php';
$s = Digitalisimo_Integrations_Sitemap::class;
$fails = 0;
function check( $ok, $message ) { global $fails; if ( $ok ) { echo "OK: {$message}\n"; return; } $fails++; echo "FALLA: {$message}\n"; }
$index = function() use ( $s ) { ob_start(); $s::index_xml(); return ob_get_clean(); };
$video = function() use ( $s ) { ob_start(); $s::video_xml(); return ob_get_clean(); };
$reset = function() use ( $s ) { if ( method_exists( $s, 'forget_videos' ) ) $s::forget_videos(); elseif ( method_exists( $s, 'reset_video_cache' ) ) $s::reset_video_cache(); };

// 1. Sitemap de vídeo encendido, pero ningún contenido con vídeo publicable (uno con datos incompletos).
$GLOBALS['meta'][20][ Digitalisimo_Integrations_Video::META ] = array( 'name' => 'Sin miniatura', 'description' => 'x', 'embedUrl' => 'https://player.example.test/1' );
$robots = $s::robots( "User-agent: *\nDisallow: /wp-admin/\n", true );
check( false === strpos( $robots, 'video-sitemap.xml' ), 'robots.txt no declara un sitemap de vídeo vacío' );
check( false === strpos( $index(), 'video-sitemap.xml' ), 'el índice no lista un sitemap de vídeo vacío' );
check( false !== strpos( $robots, 'Sitemap: https://individual.test/sitemap.xml' ), 'el sitemap principal sigue en robots.txt' );
$xml = $video();
check( false !== strpos( $xml, '<urlset' ) && false === strpos( $xml, '<url>' ), 'la URL sigue respondiendo un urlset vacío, como un sitemap por tipo sin contenidos' );

// 2. Con un vídeo publicable sí se declara.
$reset();
$GLOBALS['meta'][21][ Digitalisimo_Integrations_Video::META ] = array( 'name' => 'Demo', 'description' => 'Un vídeo real.', 'thumbnailUrl' => 'https://individual.test/wp-content/uploads/v.jpg', 'contentUrl' => 'https://individual.test/wp-content/uploads/v.mp4', 'uploadDate' => '2026-11-01' );
check( false !== strpos( $s::robots( "User-agent: *\n", true ), 'Sitemap: https://individual.test/video-sitemap.xml' ), 'con un vídeo publicable robots.txt lo declara' );
check( false !== strpos( $index(), 'video-sitemap.xml' ), 'con un vídeo publicable el índice lo lista' );
check( 1 === substr_count( $video(), '<url>' ), 'el sitemap de vídeo lleva sólo la entrada completa' );

// 3. Barato: la comprobación se recuerda en la petición (robots.txt e índice no repiten consultas).
$reset();
$GLOBALS['queries'] = 0;
$s::robots( "User-agent: *\n", true );
$first = $GLOBALS['queries'];
$s::robots( "User-agent: *\n", true );
check( $first > 0 && $first === $GLOBALS['queries'], 'la comprobación de vídeos no se repite en la misma petición' );

// 3b. Revisión: la comprobación se guarda entre peticiones (transient) y se olvida al cambiar contenidos o vídeos.
check( method_exists( $s, 'forget_videos' ) && method_exists( $s, 'video_meta_changed' ), 'hay invalidación al guardar o borrar contenidos y la meta de vídeo' );
if ( method_exists( $s, 'reset_video_cache' ) ) $s::reset_video_cache(); // Otra petición: sin la caché en memoria.
$GLOBALS['queries'] = 0;
$s::robots( "User-agent: *\n", true );
check( 0 === $GLOBALS['queries'], 'en otra petición se lee de la caché persistente, sin consultas' );
if ( method_exists( $s, 'video_meta_changed' ) ) {
	$s::video_meta_changed( 1, 21, 'otra_meta' );
	if ( method_exists( $s, 'reset_video_cache' ) ) $s::reset_video_cache();
	$s::robots( "User-agent: *\n", true );
	check( 0 === $GLOBALS['queries'], 'otra meta no invalida la caché' );
	unset( $GLOBALS['meta'][21] );
	$s::video_meta_changed( array( 3 ), 21, Digitalisimo_Integrations_Video::META );
	if ( method_exists( $s, 'reset_video_cache' ) ) $s::reset_video_cache();
	check( false === strpos( $s::robots( "User-agent: *\n", true ), 'video-sitemap' ), 'borrar la meta de vídeo invalida la caché y deja de declararse' );
	$GLOBALS['meta'][21][ Digitalisimo_Integrations_Video::META ] = array( 'name' => 'Demo', 'description' => 'Un vídeo real.', 'thumbnailUrl' => 'https://individual.test/wp-content/uploads/v.jpg', 'contentUrl' => 'https://individual.test/wp-content/uploads/v.mp4', 'uploadDate' => '2026-11-01' );
	$s::forget_videos( 21 );
	if ( method_exists( $s, 'reset_video_cache' ) ) $s::reset_video_cache();
	check( false !== strpos( $s::robots( "User-agent: *\n", true ), 'video-sitemap' ), 'guardar un contenido invalida la caché' );
}

// 4. Apagado: ni robots ni índice, como antes.
$reset();
$GLOBALS['opts']['seo_sitemap_video_enabled'] = 0;
check( false === strpos( $s::robots( "User-agent: *\n", true ), 'video-sitemap' ) && false === strpos( $index(), 'video-sitemap' ), 'apagado no se declara' );

echo $fails ? "FALLA: {$fails} comprobación(es)\n" : "Sitemap de vídeo vacío: OK\n";
exit( $fails ? 1 : 0 );
