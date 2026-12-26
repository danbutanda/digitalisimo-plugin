<?php
/**
 * og:image con respaldo (prueba de aceptación del 8-dic): en un sitio sin imagen social por defecto, las páginas
 * internas y las entradas sin imagen destacada salían sin og:image aunque el sitio tiene logo. Orden esperado:
 * imagen social propia → destacada → primera imagen razonable del contenido → imagen por defecto → logo SEO → logo
 * del tema. Dominios y nombres inventados.
 */
require_once __DIR__ . '/fixtures/php74.php';
define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
$tmp = sys_get_temp_dir() . '/digi-og-' . getmypid();
define( 'WP_CONTENT_DIR', $tmp . '/wp-content' );
@mkdir( WP_CONTENT_DIR . '/uploads/2026/01', 0777, true );

function png( $file, $w, $h ) { file_put_contents( $file, "\x89PNG\r\n\x1a\n" . pack( 'N', 13 ) . 'IHDR' . pack( 'NN', $w, $h ) . "\x08\x06\x00\x00\x00" . "\0\0\0\0" ); }
png( WP_CONTENT_DIR . '/uploads/2026/01/logo-marca-softaculous-demo.png', 120, 120 );
png( WP_CONTENT_DIR . '/uploads/2026/01/logo-oficial.png', 400, 400 );
png( WP_CONTENT_DIR . '/uploads/2026/01/logo-chico.png', 60, 40 );

$GLOBALS['settings'] = array();
$GLOBALS['options']  = array();
$GLOBALS['cron']     = array();
$GLOBALS['http']     = array();
$GLOBALS['remote']   = array();
$GLOBALS['theme']    = array();
$GLOBALS['attach']   = array( 11 => 'https://cliente-ejemplo.test/wp-content/uploads/2026/01/logo-oficial.png' );
$GLOBALS['notices']  = array();
$GLOBALS['screen']   = (object) array( 'id' => 'dashboard' );
$GLOBALS['meta']     = array();

class Digitalisimo_Integrations_Settings { public static function get( $key, $fallback = '' ) { return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback; } }
class Digitalisimo_Integrations_SEO_Resolver {
	public static function option( $key, $default = null ) { return Digitalisimo_Integrations_Settings::get( $key, $default ); }
	public static function post( $id, $key, $default = '' ) { return $default; }
	public static function foreign_seo() { return $GLOBALS['foreign'] ?? ''; }
}
class Digitalisimo_Notices {
	public static function site( $id ) { return $id . '-s1'; }
	public static function show( $id, $type, $content, array $args = array() ) { $GLOBALS['notices'][] = compact( 'id', 'type', 'content', 'args' ); return true; }
}
class WP_Error { private $m; public function __construct( $c = '', $m = '' ) { $this->m = $m; } public function get_error_message() { return $this->m; } }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function get_option( $key, $default = false ) { return array_key_exists( $key, $GLOBALS['options'] ) ? $GLOBALS['options'][ $key ] : $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['options'][ $key ] = $value; $GLOBALS['autoload'][ $key ] = $autoload; return true; }
function get_theme_mod( $key, $default = false ) { return $GLOBALS['theme'][ $key ] ?? $default; }
function wp_get_attachment_image_url( $id, $size ) { return $GLOBALS['attach'][ $id ] ?? false; }
function home_url( $path = '' ) { return 'https://cliente-ejemplo.test' . $path; }
function admin_url( $path = '' ) { return 'https://cliente-ejemplo.test/wp-admin/' . $path; }
function content_url() { return 'https://cliente-ejemplo.test/wp-content'; }
function wp_get_upload_dir() { return array( 'baseurl' => 'https://cliente-ejemplo.test/wp-content/uploads', 'basedir' => WP_CONTENT_DIR . '/uploads' ); }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_next_scheduled( $hook, $args = array() ) { return $GLOBALS['cron'][ $hook . json_encode( $args ) ] ?? false; }
function wp_schedule_single_event( $time, $hook, $args = array() ) { $GLOBALS['cron'][ $hook . json_encode( $args ) ] = $time; return true; }
function wp_safe_remote_head( $url, $args ) { $GLOBALS['http'][] = 'HEAD ' . $url; $GLOBALS['http_args'] = $args; return $GLOBALS['remote'][ $url ] ?? new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host' ); }
function wp_safe_remote_get( $url, $args ) { $GLOBALS['http'][] = 'GET ' . $url; $GLOBALS['http_args'] = $args; return $GLOBALS['remote'][ $url ] ?? new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host' ); }
function wp_remote_retrieve_response_code( $r ) { return $r['code'] ?? 0; }
function wp_remote_retrieve_header( $r, $h ) { return $r['type'] ?? ''; }
function current_user_can( $cap ) { return true; }
function is_network_admin() { return false; }
function get_current_screen() { return $GLOBALS['screen']; }
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ); }
function wp_unslash( $v ) { return $v; }
function esc_html( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
function esc_attr( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
function esc_url( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
function wp_list_pluck( $list, $field ) { return array_map( function( $r ) use ( $field ) { return $r[ $field ]; }, $list ); }
function wp_strip_all_tags( $v ) { return trim( strip_tags( (string) $v ) ); }
function get_post_meta( $id, $key, $single = true ) { return $GLOBALS['meta'][ $key ] ?? ''; }
function get_the_post_thumbnail_url( $id, $size ) { return $GLOBALS['thumb'][ $id ] ?? false; }
function get_post_field( $field, $id, $context = 'display' ) { return 'post_password' === $field ? ( $GLOBALS['password'][ $id ] ?? '' ) : ( $GLOBALS['content'][ $id ] ?? '' ); }
function get_locale() { return 'en_US'; }
function apply_filters( $hook, $value ) { return $GLOBALS['filters'][ $hook ] ?? $value; }
function is_singular( $type = '' ) { return true; }
function get_bloginfo( $key = '' ) { return 'Cliente Ejemplo'; }

require __DIR__ . '/../digitalisimo-seo/includes/class-brand-check.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-seo-suite.php';
$B = 'Digitalisimo_Integrations_Brand_Check';
$fails = 0;
function check( $ok, $message ) { global $fails; if ( $ok ) { echo "OK: {$message}\n"; return; } $fails++; echo "FALLA: {$message}\n"; }
function og( $id ) {
	$social = digi_test_accessible( new ReflectionMethod( 'Digitalisimo_Integrations_SEO_Suite', 'social' ) );
	ob_start(); $social->invoke( null, array( 'id' => $id, 'title' => 'Página', 'description' => 'Descripción.', 'canonical' => 'https://cliente-ejemplo.test/pagina/' ) ); $html = ob_get_clean(); $GLOBALS['social'] = $html;
	return preg_match( '/<meta property="og:image" content="([^"]*)">/', $html, $m ) ? $m[1] : '';
}
$logo  = 'https://cliente-ejemplo.test/wp-content/uploads/2026/01/logo-oficial.png';
$photo = 'https://cliente-ejemplo.test/wp-content/uploads/2026/01/equipo-de-trabajo.jpg';
$GLOBALS['attach'][21] = 'https://cliente-ejemplo.test/wp-content/uploads/2026/01/auditoria-portada.webp';

// Como el sitio de la prueba: logo SEO configurado, sin imagen social por defecto.
$GLOBALS['settings'] = array( 'seo_logo' => $logo, 'seo_default_image' => '', 'seo_twitter_enabled' => 1 );
check( $logo === og( 7 ), 'una página interna sin imagen propia ni en el contenido usa el logo SEO: «' . og( 7 ) . '»' );
check( $logo === og( 0 ), 'un archivo o la búsqueda también: «' . og( 0 ) . '»' );

// Primera imagen razonable del contenido.
$GLOBALS['content'][8] = '<p>Hola</p><img src="https://cliente-ejemplo.test/wp-content/uploads/2026/01/icono-check.png" width="32" height="32"><img src="data:image/gif;base64,R0lGOD"><img src="https://cdn.otro-sitio.test/foto.jpg"><img src="/wp-content/uploads/2026/01/flecha.svg"><img class="alignnone wp-image-21" src="https://cliente-ejemplo.test/wp-content/uploads/2026/01/auditoria-portada-300x200.webp" width="300" height="200">';
check( $GLOBALS['attach'][21] === og( 8 ), 'la primera imagen razonable del contenido (de la biblioteca, en tamaño completo): «' . og( 8 ) . '»' );
$GLOBALS['content'][9] = '<img src="/wp-content/uploads/2026/01/equipo-de-trabajo.jpg" alt="Equipo">';
check( $photo === og( 9 ), 'una imagen del mismo sitio con ruta relativa se vuelve absoluta: «' . og( 9 ) . '»' );
$GLOBALS['content'][10] = '<img src="https://cliente-ejemplo.test/wp-content/uploads/2026/01/emoji-feliz.png"><img src="https://cliente-ejemplo.test/wp-content/uploads/2026/01/foto.png" width="120" height="400">';
check( $logo === og( 10 ), 'sin imagen razonable en el contenido (emoji, menor de 200 px) se usa el logo: «' . og( 10 ) . '»' );

// La destacada y la imagen social propia mandan sobre el contenido.
$GLOBALS['thumb'][9] = 'https://cliente-ejemplo.test/wp-content/uploads/2026/01/destacada.jpg';
check( $GLOBALS['thumb'][9] === og( 9 ), 'la imagen destacada va antes que el contenido' );
$GLOBALS['meta']['digitalisimo_seo_social_image'] = 'https://cliente-ejemplo.test/wp-content/uploads/2026/01/social-propia.jpg';
check( $GLOBALS['meta']['digitalisimo_seo_social_image'] === og( 9 ), 'la imagen social del contenido va primero' );
$GLOBALS['meta'] = array();

// La imagen social por defecto va antes que el logo.
$GLOBALS['settings']['seo_default_image'] = 'https://cliente-ejemplo.test/wp-content/uploads/2026/01/social-1200x630.png';
check( $GLOBALS['settings']['seo_default_image'] === og( 7 ), 'con imagen social por defecto se usa ésa antes que el logo' );

// Revisión: la imagen por defecto configurada gana a la primera del contenido.
check( $GLOBALS['settings']['seo_default_image'] === og( 8 ), 'la imagen social por defecto va antes que la primera imagen del contenido: «' . og( 8 ) . '»' );
$GLOBALS['settings']['seo_default_image'] = '';

// Revisión: nada del contenido de una entrada con contraseña ni de un comentario HTML.
$GLOBALS['password'][8] = 'secreta';
check( $logo === og( 8 ), 'una entrada con contraseña no comparte imágenes de su contenido: «' . og( 8 ) . '»' );
unset( $GLOBALS['password'][8] );
$GLOBALS['content'][11] = '<!-- <img src="https://cliente-ejemplo.test/wp-content/uploads/2026/01/borrador-oculto.jpg"> --><p>Texto</p>';
check( $logo === og( 11 ), 'una imagen dentro de un comentario HTML no cuenta: «' . og( 11 ) . '»' );

// Revisión: sólo el mismo host (con o sin www), nunca un subdominio ni el dominio padre.
$GLOBALS['content'][12] = '<img src="https://otro.cliente-ejemplo.test/wp-content/uploads/2026/01/ajena.jpg">';
check( $logo === og( 12 ), 'una imagen de un subdominio no se toma: «' . og( 12 ) . '»' );
$GLOBALS['content'][13] = '<img src="https://www.cliente-ejemplo.test/wp-content/uploads/2026/01/con-www.jpg">';
check( 'https://www.cliente-ejemplo.test/wp-content/uploads/2026/01/con-www.jpg' === og( 13 ), 'el mismo host con www sí: «' . og( 13 ) . '»' );

// Sin imágenes de SEO: el logo del tema, salvo que sea de demo.
$GLOBALS['settings'] = array( 'seo_twitter_enabled' => 1 );
$GLOBALS['theme']['custom_logo'] = 11;
check( $logo === og( 7 ), 'sin imágenes de SEO se usa el logo del tema: «' . og( 7 ) . '»' );
$GLOBALS['attach'][12] = 'https://cliente-ejemplo.test/wp-content/uploads/2026/01/logo-marca-softaculous-demo.png';
$GLOBALS['theme']['custom_logo'] = 12;
check( '' === og( 7 ), 'un logo de demo del tema no se publica' );
check( array() === $GLOBALS['http'], 'nada de esto hace peticiones HTTP' );

// El idioma de la página: el de WordPress, o el que dice quien hizo la página («Crear mi sitio» con WordPress en inglés).
check( false !== strpos( $GLOBALS['social'], 'property="og:locale" content="en_US"' ), 'og:locale es el de WordPress' );
$GLOBALS['filters'] = array( 'digitalisimo_seo_language' => 'es-MX' );
og( 7 );
check( false !== strpos( $GLOBALS['social'], 'property="og:locale" content="es_MX"' ), 'y el de la página si lo dice digitalisimo_seo_language' );

echo $fails ? "FALLA: {$fails} comprobación(es)\n" : "og:image con respaldo: OK\n";
exit( $fails ? 1 : 0 );
