<?php
/**
 * Prueba de aceptación del 8-dic: get-settings no mostraba IndexNow (activo, si hay clave, última entrega, errores) ni
 * la política efectiva de los rastreadores de IA. Ahora son dos grupos de sólo lectura, sin la clave ni la URL de su
 * archivo, con topes de tamaño, y update-settings sigue sin aceptar esas claves. Dominios inventados.
 */
define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 ); define( 'HOUR_IN_SECONDS', 3600 ); define( 'MINUTE_IN_SECONDS', 60 ); define( 'WEEK_IN_SECONDS', 604800 );
$GLOBALS['opt'] = array(); $GLOBALS['site_opt'] = array(); $GLOBALS['multi'] = false; $GLOBALS['caps'] = null; $GLOBALS['writes'] = array(); $GLOBALS['actions'] = array(); $GLOBALS['events'] = array(); $GLOBALS['purged'] = 0;
function add_action( $h = '', $cb = null, $p = 10 ) { $GLOBALS['hooks'][] = array( $h, $cb, $p ); } function add_filter() {}
function wp_cache_delete( $k, $g = '' ) { $GLOBALS['cache_deleted'][] = $g . ':' . $k; return true; }
function get_page_uri( $id ) { return array( 11 => 'tienda', 5925 => 'shop' )[ (int) $id ] ?? ''; }
function get_post_type_object( $t ) { return 'product' === $t ? (object) array( 'has_archive' => $GLOBALS['product_archive'] ?? 'shop' ) : null; }
function apply_filters( $h, $v, ...$a ) { if ( 'robots_txt' === $h ) { $v = Digitalisimo_Integrations_Robots::append( $v, ...$a ); $v = Digitalisimo_Integrations_SEO_AI::robots( $v, ...$a ); } return $v; }
function do_action( $h, ...$a ) { $GLOBALS['actions'][] = $h; }
function has_action( $h ) { return false; }
function is_multisite() { return $GLOBALS['multi']; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opt'] ) ? $GLOBALS['opt'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['writes'][] = $k; $GLOBALS['opt'][ $k ] = $v; return true; }
function add_option( $k, $v, $x = '', $a = null ) { $GLOBALS['writes'][] = $k; $GLOBALS['opt'][ $k ] = $v; return true; }
function delete_option( $k ) { $GLOBALS['writes'][] = $k; unset( $GLOBALS['opt'][ $k ] ); return true; }
function get_site_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['site_opt'] ) ? $GLOBALS['site_opt'][ $k ] : $d; }
function update_site_option( $k, $v ) { $GLOBALS['writes'][] = 'site:' . $k; $GLOBALS['site_opt'][ $k ] = $v; return true; }
function current_user_can( $cap = '' ) { return null === $GLOBALS['caps'] || in_array( $cap, $GLOBALS['caps'], true ); }
function get_current_user_id() { return 3; }
function wp_get_current_user() { return (object) array( 'ID' => 3, 'user_login' => 'agente' ); }
function get_current_blog_id() { return 1; }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $v ) ); }
function sanitize_text_field( $v ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $v ) ) ); }
function sanitize_textarea_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function sanitize_email( $v ) { return filter_var( trim( (string) $v ), FILTER_SANITIZE_EMAIL ); }
function is_email( $v ) { return false !== filter_var( $v, FILTER_VALIDATE_EMAIL ); }
function esc_url_raw( $v, $p = null ) { $v = trim( (string) $v ); return preg_match( '#^https?://#i', $v ) ? str_replace( array( ' ', '"', '<', '>' ), '', $v ) : ''; }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function wp_strip_all_tags( $v ) { return strip_tags( (string) $v ); }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function home_url( $p = '' ) { return 'https://cliente.test' . $p; }
function get_bloginfo( $k = '' ) { return 'Cliente'; }
function get_theme_mod( $k ) { return 0; }
function wp_get_attachment_image_url( $id, $s = '' ) { return ''; }
function wp_get_upload_dir() { return array( 'baseurl' => 'https://cliente.test/wp-content/uploads', 'basedir' => sys_get_temp_dir() . '/digi-seo-settings-up' ); }
function wp_upload_dir( $t = null, $c = true ) { return wp_get_upload_dir(); }
function wp_mkdir_p( $d ) { return @mkdir( $d, 0777, true ) || is_dir( $d ); }
function wp_salt( $s = '' ) { return 'sal'; }
function trailingslashit( $v ) { return rtrim( (string) $v, '/\\' ) . '/'; }
function get_post( $id ) {
	$posts = array(
		50 => array( 'ID' => 50, 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => 'logo' ),
		51 => array( 'ID' => 51, 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => 'logo grande' ),
		10 => array( 'ID' => 10, 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Borrador' ),
		11 => array( 'ID' => 11, 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Tienda' ),
		12 => array( 'ID' => 12, 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Catálogo' ),
	);
	return isset( $posts[ (int) $id ] ) ? (object) $posts[ (int) $id ] : null;
}
function get_permalink( $p ) { return 'https://cliente.test/?p=' . $p->ID; }
function wp_attachment_is_image( $id ) { return in_array( (int) $id, array( 50, 51 ), true ); }
function wp_get_attachment_url( $id ) { return 'https://cliente.test/wp-content/uploads/2026/11/logo-' . (int) $id . '.png'; }
function wp_get_attachment_metadata( $id ) { return 50 === (int) $id ? array( 'width' => 100, 'height' => 80 ) : array( 'width' => 600, 'height' => 600 ); }
function attachment_url_to_postid( $url ) { return preg_match( '#/uploads/2026/11/logo-(\d+)\.png$#', $url, $m ) ? (int) $m[1] : 0; }
function get_post_types( $args = array(), $out = 'names' ) {
	$all = array( 'post' => array( 'Entradas', true ), 'page' => array( 'Páginas', false ), 'attachment' => array( 'Medios', false ), 'e-landing-page' => array( 'Landing Pages', false ), 'product' => array( 'Productos', true ) );
	$r = array(); foreach ( $all as $n => $d ) $r[ $n ] = 'objects' === $out ? (object) array( 'labels' => (object) array( 'name' => $d[0] ), 'has_archive' => $d[1] ) : $n; return $r;
}
function get_taxonomies( $args = array(), $out = 'names' ) {
	$all = array( 'category' => true, 'post_tag' => true, 'post_format' => true, 'rank_math_location_category' => true, 'privada' => false );
	$r = array(); foreach ( $all as $n => $pub ) { if ( ! empty( $args['public'] ) && ! $pub ) continue; $r[ $n ] = 'objects' === $out ? (object) array( 'labels' => (object) array( 'name' => $n ), 'public' => $pub, 'publicly_queryable' => $pub ) : $n; } return $r;
}
function wp_next_scheduled( $h, $a = array() ) { return isset( $GLOBALS['events'][ $h ] ) ? $GLOBALS['events'][ $h ] : false; }
function wp_schedule_single_event( $t, $h, $a = array() ) { $GLOBALS['events'][ $h ] = $t; return true; }
function wp_schedule_event( $t, $r, $h ) { $GLOBALS['events'][ $h ] = $t; return true; }
function wp_clear_scheduled_hook( $h ) { unset( $GLOBALS['events'][ $h ] ); }
/** Un plugin de caché de página activo (WP Rocket): su purga se cuenta. */
function rocket_clean_domain() { $GLOBALS['purged']++; }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
class WP_Error { public $code; public $message; public $data; public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; } public function get_error_code() { return $this->code; } public function get_error_message() { return $this->message; } }
class Digitalisimo_Integrations_Performance_Cache { public static $n = 0; public static function invalidate() { return ++self::$n; } public static function delete( $k ) {} }
class Digitalisimo_Integrations_Site_Analysis {
	const STATE = 'digitalisimo_seo_analysis_state'; const CRON = 'digitalisimo_seo_analysis_batch';
	public static function active() { return true; }
	public static function state() { $s = get_option( self::STATE, array() ); return is_array( $s ) ? $s : array(); }
	public static function restart() { update_option( self::STATE, array( 'version' => 1, 'done' => false ) ); }
}
foreach ( array( 'class-settings', 'class-seo-resolver', 'class-seo-variables', 'class-social-profiles', 'class-brand-check', 'class-robots', 'class-sitemap', 'class-llms', 'class-404-monitor', 'class-seo-suite', 'class-seo-abilities', 'class-seo-abilities-write', 'class-seo-settings-abilities', 'class-indexnow', 'class-seo-ai' ) as $file ) require __DIR__ . '/../digitalisimo-seo/includes/' . $file . '.php';
require __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-mcp/class-write-log.php';
function admin_url( $p = '' ) { return 'https://cliente.test/wp-admin/' . $p; }
function get_transient( $k ) { return array(); }
function set_transient( $k, $v, $t = 0 ) { return true; }
function get_posts( $a ) { return array(); }
function is_network_admin() { return false; }
$fails = 0;
function check( $ok, $message ) { global $fails; if ( $ok ) { echo "OK: {$message}\n"; return; } $fails++; echo "FALLA: {$message}\n"; }
$A = 'Digitalisimo_Integrations_SEO_Settings_Abilities';
$S = Digitalisimo_Integrations_Settings::OPTION;
$key = 'clave-indexnow-secreta-0123456789';
$GLOBALS['opt'] = array(
	$S => array( 'seo_ai_indexnow_enabled' => 1, 'seo_ai_indexnow_key' => $key, 'seo_ai_crawler_rules' => json_encode( array( 'gptbot' => 'disallow' ) ), 'seo_robots_rules' => "User-agent: CCBot\nDisallow: /" ),
	'blog_public' => '1',
	Digitalisimo_Integrations_IndexNow::QUEUE => array( array( 'url' => 'https://cliente.test/a/', 'action' => 'update' ) ),
	Digitalisimo_Integrations_IndexNow::LOG => array(),
);
for ( $i = 1; $i <= 12; $i++ ) $GLOBALS['opt'][ Digitalisimo_Integrations_IndexNow::LOG ][] = array( 'url' => 'https://cliente.test/fallo-' . $i . '/', 'action' => 'update', 'time' => 1765000000 + $i, 'status' => 403, 'tries' => 0, 'result' => 'fallido' );
$GLOBALS['opt'][ Digitalisimo_Integrations_IndexNow::LOG ][] = array( 'url' => 'https://cliente.test/b/', 'action' => 'publish', 'time' => 1765100000, 'status' => 200, 'tries' => 0, 'result' => 'enviado' );
$GLOBALS['opt'][ Digitalisimo_Integrations_IndexNow::LOG ][] = array( 'url' => 'https://cliente.test/c/', 'action' => 'update', 'time' => 1765100000, 'status' => 200, 'tries' => 0, 'result' => 'enviado' );

$got  = $A::get_settings();
$json = json_encode( $got );
check( isset( $got['groups']['indexnow'] ), 'get-settings trae el grupo de IndexNow' );
check( isset( $got['groups']['ai_crawlers'] ), 'get-settings trae el grupo de rastreadores de IA' );
check( false === strpos( $json, $key ), 'nunca la clave de IndexNow (ni la URL de su archivo)' );
$in = $got['groups']['indexnow'] ?? array();
check( ! empty( $in['readonly'] ), 'IndexNow es de sólo lectura' );
check( 1 === ( $in['settings']['seo_ai_indexnow_enabled']['value'] ?? null ) && 'site' === ( $in['settings']['seo_ai_indexnow_enabled']['origin'] ?? '' ), 'activo, con su origen como las demás claves' );
check( 1 === ( $in['settings']['seo_ai_indexnow_auto']['value'] ?? null ) && 'default' === ( $in['settings']['seo_ai_indexnow_auto']['origin'] ?? '' ), 'envío automático con el valor predeterminado' );
check( true === ( $in['status']['key_present'] ?? null ), 'dice que hay clave (sí/no)' );
check( 1 === ( $in['status']['queue'] ?? null ), 'cuántas direcciones esperan en la cola' );
check( 'enviado' === ( $in['status']['last_delivery']['result'] ?? '' ) && 200 === ( $in['status']['last_delivery']['status'] ?? 0 ) && 2 === ( $in['status']['last_delivery']['urls'] ?? 0 ), 'última entrega: resultado, HTTP y cuántas direcciones: ' . json_encode( $in['status']['last_delivery'] ?? null ) );
check( 5 === count( $in['status']['recent_errors'] ?? array() ) && 'https://cliente.test/fallo-12/' === ( $in['status']['recent_errors'][0]['url'] ?? '' ), 'errores recientes: los 5 últimos, el más nuevo primero' );
check( 12 === ( $in['status']['errors_logged'] ?? 0 ), 'y cuántos errores hay en el registro' );

$ai = $got['groups']['ai_crawlers'] ?? array();
check( ! empty( $ai['readonly'] ) && 1 === ( $ai['settings']['seo_ai_enabled']['value'] ?? null ), 'rastreadores de IA de sólo lectura, con el interruptor general' );
$bots = array(); foreach ( (array) ( $ai['bots'] ?? array() ) as $bot ) $bots[ $bot['id'] ] = $bot;
check( isset( $bots['gptbot'], $bots['claudebot'], $bots['oai_search'] ), 'cada bot del catálogo: ' . implode( ', ', array_keys( $bots ) ) );
check( 'disallow' === ( $bots['gptbot']['configured'] ?? '' ) && 'blocked' === ( $bots['gptbot']['effective'] ?? '' ) && 'own_group' === ( $bots['gptbot']['applies'] ?? '' ), 'GPTBot bloqueado por su propio grupo en robots.txt: ' . json_encode( $bots['gptbot'] ?? null ) );
check( 'allow' === ( $bots['claudebot']['configured'] ?? '' ) && 'allowed' === ( $bots['claudebot']['effective'] ?? '' ) && 'general_rules' === ( $bots['claudebot']['applies'] ?? '' ), 'ClaudeBot permitido por las reglas generales' );
check( isset( $bots['claudebot']['ua'], $bots['claudebot']['provider'], $bots['claudebot']['category'], $bots['claudebot']['origin'] ), 'con agente, proveedor, categoría y origen' );
check( count( $ai['bots'] ?? array() ) <= 50, 'con tope de 50 bots' );

// Política efectiva leída de robots.txt (pura).
$robots = "User-agent: *\nDisallow: /wp-admin/\n\nUser-agent: GPTBot\nUser-agent: CCBot\nDisallow: /\n\nUser-agent: PerplexityBot\nDisallow: /\nAllow: /blog/\n";
check( array( 'effective' => 'blocked', 'applies' => 'own_group' ) === $A::robots_policy( $robots, 'ccbot' ), 'un grupo con varios agentes y Disallow: /' );
check( array( 'effective' => 'partial', 'applies' => 'own_group' ) === $A::robots_policy( $robots, 'PerplexityBot' ), 'Disallow: / con Allow es parcial' );
check( array( 'effective' => 'allowed', 'applies' => 'general_rules' ) === $A::robots_policy( $robots, 'ClaudeBot' ), 'sin grupo propio siguen las reglas generales' );
check( array( 'effective' => 'blocked', 'applies' => 'general_rules' ) === $A::robots_policy( "User-agent: *\nDisallow: /\n", 'ClaudeBot' ), 'un sitio cerrado a buscadores los bloquea a todos' );

// update-settings sigue sin aceptar estas claves.
$props = $A::definitions()['update-settings'][2]['properties'];
check( ! isset( $props['seo_ai_indexnow_key'], $props['seo_ai_indexnow_enabled'], $props['seo_ai_crawler_rules'] ), 'update-settings no acepta las claves de IndexNow ni de rastreadores' );
check( strlen( $json ) < 200000, 'la respuesta no crece sin límite: ' . strlen( $json ) . ' bytes' );

echo $fails ? "FALLA: {$fails} comprobación(es)\n" : "IndexNow y rastreadores IA en get-settings: OK\n";
exit( $fails ? 1 : 0 );
