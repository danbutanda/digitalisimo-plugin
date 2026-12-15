<?php
/**
 * Nombres de los archivos del sitemap sin choques (SEO 1.0.284 parte cada tipo en archivos de 2 000 URLs:
 * articulos.xml, articulos-2.xml…). Sin WordPress:
 *   S1 un tipo cuyo nombre es el de un archivo siguiente de otro («Artículos 2» → articulos-2) cambia de nombre: el
 *      numerado queda para el tipo base, el índice lista cada archivo una sola vez y cada ruta lleva a su tipo;
 *   S2 los sitios sin choque conservan todos sus nombres (también «Noticias 2» sin un tipo «Noticias» y los repetidos);
 *   S3 el nombre de antes del tipo que cambió lleva al nuevo (301) mientras el archivo numerado no exista;
 *   S4 el panel («Sitemaps por tipo de contenido») lista también los archivos numerados, cada uno una vez.
 * Dominios inventados. Uso: php tests/seo-sitemap-names.php
 */
define( 'ABSPATH', __DIR__ );

$GLOBALS['digi_types']  = array();
$GLOBALS['digi_counts'] = array();
$GLOBALS['digi_front']  = 'page';

function digi_type( $label, $singular ) { return (object) array( 'public' => true, 'label' => $label, 'labels' => (object) array( 'name' => $label, 'singular_name' => $singular ) ); }
/** Un sitio: tipos (slug => array( etiqueta, singular, contenidos )). Página y entradas como en WordPress en español. */
function digi_site( array $extra, $posts = 10 ) {
	$GLOBALS['digi_types']  = array( 'page' => digi_type( 'Páginas', 'Página' ), 'post' => digi_type( 'Entradas', 'Entrada' ) );
	$GLOBALS['digi_counts'] = array( 'page' => 0, 'post' => $posts );
	foreach ( $extra as $slug => $type ) {
		$GLOBALS['digi_types'][ $slug ]  = digi_type( $type[0], $type[1] );
		$GLOBALS['digi_counts'][ $slug ] = $type[2];
	}
}

function is_multisite() { return false; }
function home_url( $path = '/' ) { return 'https://mapa.test' . $path; }
function get_option( $key, $default = null ) { return array( 'blog_public' => 1, 'show_on_front' => $GLOBALS['digi_front'] )[ $key ] ?? $default; }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
/** Como el de WordPress: sin acentos, minúsculas, guiones; conserva «_». */
function sanitize_title( $text ) {
	$text = strtr( (string) $text, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N' ) );
	return trim( preg_replace( '/-+/', '-', preg_replace( '/[^a-z0-9_-]/', '-', strtolower( $text ) ) ), '-' );
}
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $key ) ); }
function absint( $v ) { return abs( (int) $v ); }
function get_post_types( $args, $output ) { return $GLOBALS['digi_types']; }
function get_post_type_object( $type ) { return $GLOBALS['digi_types'][ $type ] ?? null; }
function is_post_type_viewable( $object ) { return true; }
function get_posts( $args ) {
	$type  = (string) $args['post_type'];
	$index = array_search( $type, array_keys( $GLOBALS['digi_types'] ), true );
	$total = (int) ( $GLOBALS['digi_counts'][ $type ] ?? 0 );
	if ( false === $index || ! $total ) return array();
	$ids = range( ( $index + 1 ) * 100000 + 1, ( $index + 1 ) * 100000 + $total );
	$per = (int) $args['posts_per_page'];
	return array_slice( $ids, ( (int) ( $args['paged'] ?? 1 ) - 1 ) * $per, $per );
}
function esc_xml( $text ) { return htmlspecialchars( (string) $text, ENT_XML1 | ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return (string) $url; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function apply_filters( $hook, $value, ...$args ) { return $value; }
function nocache_headers() {}
class Digi_Exit extends Exception {}
function status_header( $code ) { throw new Digi_Exit( (string) $code ); }
function wp_redirect( $url, $code ) { throw new Digi_Exit( $code . ' ' . $url ); }
class Digitalisimo_Integrations_SEO_Resolver { public static function option( $key, $default = null ) { return $default; } public static function foreign_seo() { return ''; } }
require __DIR__ . '/../digitalisimo-seo/includes/class-sitemap.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-seo-suite.php';
$s = Digitalisimo_Integrations_Sitemap::class;

$fails = 0;
function check( $ok, $message ) { global $fails; if ( $ok ) { echo "OK: {$message}\n"; return; } $fails++; echo "FALLA: {$message}\n"; }
function digi_route( $uri ) { $_SERVER['REQUEST_URI'] = $uri; return Digitalisimo_Integrations_Sitemap::requested(); }
function digi_index() { ob_start(); Digitalisimo_Integrations_Sitemap::index_xml(); preg_match_all( '#<loc>https://mapa\.test/([^<]+)</loc>#', ob_get_clean(), $m ); return $m[1]; }
function digi_panel() { ob_start(); Digitalisimo_Integrations_SEO_Suite::sitemap_link_row(); preg_match_all( '#<li><a href="https://mapa\.test/([^"]+)"#', ob_get_clean(), $m ); return $m[1]; }
function digi_serve( $uri ) { $_SERVER['REQUEST_URI'] = $uri; try { Digitalisimo_Integrations_Sitemap::maybe_serve(); } catch ( Digi_Exit $e ) { return $e->getMessage(); } return 'sin salida'; }
/** Ningún nombre es el de un archivo siguiente (del 2 en adelante) de otro tipo. */
function digi_clean( array $files ) {
	$names = array_map( function( $f ) { return substr( $f, 0, -4 ); }, $files );
	foreach ( $names as $a ) foreach ( $names as $b ) if ( preg_match( '/^' . preg_quote( $b, '/' ) . '-([1-9][0-9]{0,5})$/', $a, $m ) && (int) $m[1] >= 2 ) return false;
	return count( $names ) === count( array_unique( $names ) );
}

// S2 · sin choque, los nombres de siempre.
digi_site( array( 'product' => array( 'Productos', 'Producto', 3 ), 'noticias_2' => array( 'Noticias 2', 'Noticia 2', 4 ), 'servicio' => array( 'Servicios', 'Servicio', 2 ), 'servicio_b' => array( 'Servicios', 'Servicio B', 1 ) ), 2500 );
$want = array( 'page' => 'paginas.xml', 'post' => 'articulos.xml', 'product' => 'productos.xml', 'noticias_2' => 'noticias-2.xml', 'servicio' => 'servicios.xml', 'servicio_b' => 'servicios-servicio-b.xml' );
check( $want === $s::filenames(), 'S2 sin choque los nombres no cambian: ' . json_encode( $s::filenames() ) );
check( ! method_exists( $s, 'moved' ) || array() === $s::moved(), 'S2 sin choque ningún nombre se mueve' );
check( array( 'type' => 'noticias_2', 'slash' => false ) === digi_route( '/noticias-2.xml' ), 'S2 /noticias-2.xml sigue siendo de «Noticias 2»' );
// S4 · el panel lista también los numerados.
$panel = digi_panel();
check( array( 'paginas.xml', 'articulos.xml', 'articulos-2.xml', 'productos.xml', 'noticias-2.xml', 'servicios.xml', 'servicios-servicio-b.xml' ) === $panel, 'S4 el panel lista cada archivo, también articulos-2.xml, y el primero de un tipo vacío: ' . json_encode( $panel ) );

// S1 · «Artículos 2» y «Productos 3» chocaban con articulos-2.xml y productos-3.xml.
digi_site( array( 'product' => array( 'Productos', 'Producto', 4500 ), 'articulos_2' => array( 'Artículos 2', 'Artículo 2', 3 ), 'productos_3' => array( 'Productos 3', 'Producto 3', 2 ) ), 2500 );
$files = $s::filenames();
check( 'articulos.xml' === $files['post'] && 'productos.xml' === $files['product'] && 'paginas.xml' === $files['page'], 'S1 los tipos base conservan su nombre: ' . json_encode( $files ) );
check( 'articulos-2-articulo-2.xml' === $files['articulos_2'] && 'productos-3-producto-3.xml' === $files['productos_3'], 'S1 el tipo que chocaba cambia de nombre (con su singular, como un nombre repetido): ' . json_encode( $files ) );
check( digi_clean( $files ), 'S1 ningún nombre es un archivo numerado de otro tipo: ' . json_encode( $files ) );
$index = digi_index();
check( count( $index ) === count( array_unique( $index ) ), 'S1 el índice no repite archivos: ' . json_encode( $index ) );
check( array( 'articulos.xml', 'articulos-2.xml', 'productos.xml', 'productos-2.xml', 'productos-3.xml', 'articulos-2-articulo-2.xml', 'productos-3-producto-3.xml' ) === $index, 'S1 el índice lista cada archivo de cada tipo: ' . json_encode( $index ) );
check( array( 'type' => 'post', 'slash' => false, 'page' => 2 ) === digi_route( '/articulos-2.xml' ), 'S1 /articulos-2.xml es el segundo archivo de artículos: ' . json_encode( digi_route( '/articulos-2.xml' ) ) );
check( array( 'type' => 'product', 'slash' => false, 'page' => 3 ) === digi_route( '/productos-3.xml' ), 'S1 /productos-3.xml es el tercer archivo de productos' );
check( array( 'type' => 'articulos_2', 'slash' => false ) === digi_route( '/articulos-2-articulo-2.xml' ), 'S1 el nombre nuevo lleva a «Artículos 2»' );
$panel = digi_panel();
check( $panel === array_values( array_unique( $panel ) ) && in_array( 'articulos-2.xml', $panel, true ) && in_array( 'articulos-2-articulo-2.xml', $panel, true ) && in_array( 'productos-3.xml', $panel, true ), 'S4 el panel lista cada archivo una vez: ' . json_encode( $panel ) );

// S3 · mientras artículos no tenga un segundo archivo, el nombre de antes lleva al nuevo; otro número que no existe, 404.
digi_site( array( 'articulos_2' => array( 'Artículos 2', 'Artículo 2', 3 ) ), 10 );
check( 'articulos-2-articulo-2.xml' === $s::filenames()['articulos_2'], 'S3 el nombre no depende de cuántos contenidos hay' );
check( '301 https://mapa.test/articulos-2-articulo-2.xml' === digi_serve( '/articulos-2.xml' ), 'S3 /articulos-2.xml lleva al nombre nuevo: ' . digi_serve( '/articulos-2.xml' ) );
check( '404' === digi_serve( '/articulos-3.xml' ), 'S3 otro archivo que no existe sigue en 404: ' . digi_serve( '/articulos-3.xml' ) );
check( '200' === digi_serve( '/articulos-2-articulo-2.xml' ), 'S3 el nombre nuevo responde' );

// Cadenas: el nombre con el singular también está ocupado; y un nombre base que es numerado de otro.
digi_site( array( 'articulos_2' => array( 'Artículos 2', 'Artículo 2', 1 ), 'raro' => array( 'Artículos 2 Artículo 2', 'Raro', 1 ), 'eventos' => array( 'Eventos', 'Evento', 1 ), 'eventos_2' => array( 'Eventos 2', 'Evento', 1 ), 'eventos_2_3' => array( 'Eventos 2 3', 'Evento', 1 ) ) );
$files = $s::filenames();
check( digi_clean( $files ) && 'articulos-2-articulo-2.xml' === $files['raro'] && 'eventos.xml' === $files['eventos'], 'S1 sin choques ni repetidos en cadena: ' . json_encode( $files ) );

if ( $fails ) { echo "Sitemap sin choques de nombres: {$fails} fallas.\n"; exit( 1 ); }
echo "Sitemap sin choques de nombres: cada archivo numerado es de su tipo, el índice no repite y el panel los lista todos.\n";
