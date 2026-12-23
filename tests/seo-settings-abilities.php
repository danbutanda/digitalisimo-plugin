<?php
/**
 * Ajustes globales de DIGITALÍSIMO SEO por MCP (pedido del dueño del 2026-11-30): get-settings, update-settings y
 * revert-settings sobre `digitalisimo_integrations_options`.
 *   - combina: lo no enviado (también los secretos) queda intacto, y los perfiles y plantillas se combinan por campo;
 *   - lista blanca por clave y por tipo: claves fuera de ella, dominios ajenos, variables desconocidas, Google Business
 *     sin https, booleanos y números fuera de tipo o de rango se rechazan y no se escribe nada;
 *   - avisos: logo de menos de 112×112, plantillas con emojis o relleno (y los de brand_check antes y después);
 *   - historial con id de cambio; revert-settings deja la opción byte a byte como estaba (también la herencia de red);
 *   - limpia la caché propia y la de página, y vuelve a correr la comprobación de marca y el análisis del sitio;
 *   - multisitio: lo heredado de la red no se escribe (se avisa) y la opción de red nunca se toca;
 *   - sin manage_options no pasa el permiso; get-settings nunca devuelve secretos.
 * Falla sin la clase (antes de 2026-11-30 no había herramienta). Uso: php tests/seo-settings-abilities.php
 */
define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 ); define( 'HOUR_IN_SECONDS', 3600 ); define( 'MINUTE_IN_SECONDS', 60 ); define( 'WEEK_IN_SECONDS', 604800 );
$GLOBALS['opt'] = array(); $GLOBALS['site_opt'] = array(); $GLOBALS['multi'] = false; $GLOBALS['caps'] = null; $GLOBALS['writes'] = array(); $GLOBALS['actions'] = array(); $GLOBALS['events'] = array(); $GLOBALS['purged'] = 0;
function add_action( $h = '', $cb = null, $p = 10 ) { $GLOBALS['hooks'][] = array( $h, $cb, $p ); } function add_filter() {}
function wp_cache_delete( $k, $g = '' ) { $GLOBALS['cache_deleted'][] = $g . ':' . $k; return true; }
function get_page_uri( $id ) { return array( 11 => 'tienda', 5925 => 'shop' )[ (int) $id ] ?? ''; }
function get_post_type_object( $t ) { return 'product' === $t ? (object) array( 'has_archive' => $GLOBALS['product_archive'] ?? 'shop' ) : null; }
function apply_filters( $h, $v ) { return $v; }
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
foreach ( array( 'class-settings', 'class-seo-resolver', 'class-seo-variables', 'class-social-profiles', 'class-brand-check', 'class-robots', 'class-sitemap', 'class-llms', 'class-404-monitor', 'class-seo-suite', 'class-seo-abilities', 'class-seo-abilities-write', 'class-seo-settings-abilities' ) as $file ) require __DIR__ . '/../digitalisimo-seo/includes/' . $file . '.php';
require __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-mcp/class-write-log.php';
function check( $condition, $message ) { if ( ! $condition ) { fwrite( STDERR, "FALLA: $message\n" ); exit( 1 ); } }

$A    = 'Digitalisimo_Integrations_SEO_Settings_Abilities';
$S    = Digitalisimo_Integrations_Settings::OPTION;
$base = array(
	'enable_seo' => 1, 'openai_api_key' => 'sk-secreto-123', 'ai_providers' => array( 'openai' => array( 'enabled' => 1, 'key' => 'sk-otro-456' ) ), 'namecheap_api_key' => 'nc-789',
	'seo_verify_google' => 'codigo-google', 'seo_ai_indexnow_key' => 'indexnow-key', 'seo_hide_login_slug' => 'entrada-secreta',
	'seo_site_name' => 'Cliente', 'seo_title_post' => '%title% %sep% %sitename%', 'seo_title_page' => '%title%', 'seo_404_enabled' => 0, 'seo_404_limit' => 1000,
	'seo_social_profiles' => array( 'facebook' => 'https://facebook.com/cliente' ), 'seo_type_templates' => array( 'product' => array( 'title' => '%title% | Tienda' ) ),
);
$reset = function( $multi = false, array $network = array(), array $inherit = array() ) use ( $S, $base ) {
	$GLOBALS['opt'] = array( $S => $base, 'digitalisimo_seo_analysis_state' => array( 'version' => 1, 'done' => true, 'dirty' => 0 ), 'digitalisimo_seo_404_db' => 1 );
	if ( $inherit ) $GLOBALS['opt']['digitalisimo_seo_network_inherit'] = $inherit;
	$GLOBALS['site_opt'] = $network ? array( $S => $network ) : array(); $GLOBALS['multi'] = $multi; $GLOBALS['caps'] = null; $GLOBALS['writes'] = array(); $GLOBALS['events'] = array(); $GLOBALS['purged'] = 0;
};
$reset();

// 1. Tres herramientas: una de lectura y dos de escritura, todas con manage_options, en el servidor MCP del sitio.
$defs = $A::definitions();
check( array( 'get-settings', 'update-settings', 'revert-settings' ) === array_keys( $defs ), 'Las tres herramientas.' );
check( true === $defs['get-settings'][5]['readonly'] && false === $defs['update-settings'][5]['readonly'] && false === $defs['revert-settings'][5]['readonly'], 'Lectura y escritura anotadas.' );
foreach ( $defs as $name => $d ) check( array( $A, 'can_manage' ) === $d[4] && false === $d[2]['additionalProperties'], "Permiso manage_options y entrada cerrada: $name" );
$props = $defs['update-settings'][2]['properties'];
foreach ( array( 'openai_api_key', 'ai_providers', 'ai_profile_provider', 'namecheap_api_key', 'ipinfo_tokens', 'seo_verify_google', 'seo_ai_indexnow_key', 'seo_hide_login_slug', 'enable_seo', 'perf_custom_css' ) as $secret ) check( ! isset( $props[ $secret ] ) && ! isset( $A::keys()[ $secret ] ), "Fuera de la lista blanca: $secret" );
foreach ( array( 'seo_logo', 'seo_default_image', 'seo_default_image_alt', 'seo_social_profiles', 'seo_title_page', 'seo_description_taxonomy', 'seo_type_templates', 'seo_tax_templates', 'seo_breadcrumbs_home_label', 'seo_404_enabled', 'seo_404_limit', 'seo_robots_rules', 'seo_ai_llms_enabled', 'sitemap_enabled', 'shop_page_id' ) as $key ) check( isset( $props[ $key ] ), "En la lista blanca: $key" );
$GLOBALS['caps'] = array( 'edit_posts' );
check( false === $A::can_manage(), 'Un token de un usuario sin manage_options no pasa el permiso.' );
$GLOBALS['caps'] = null;
check( true === $A::can_manage(), 'Con manage_options sí.' );
$tools = Digitalisimo_Integrations_SEO_Abilities::server_tools( array() );
check( 19 === count( $tools ) && in_array( 'digitalisimo-seo/refresh-content-text', $tools, true ) && in_array( 'digitalisimo-seo/update-settings', $tools, true ) && in_array( 'digitalisimo-seo/get-settings', $tools, true ) && in_array( 'digitalisimo-seo/revert-settings', $tools, true ), 'En el servidor MCP del sitio: ' . json_encode( $tools ) );
// La bitácora del MCP (Elements) anota toda ability que no se declara de sólo lectura.
check( \Digitalisimo\Elements\Mcp\Write_Log::may_write( array( 'meta' => array( 'annotations' => $defs['update-settings'][5] ) ) ) && \Digitalisimo\Elements\Mcp\Write_Log::may_write( array( 'meta' => array( 'annotations' => $defs['revert-settings'][5] ) ) ) && ! \Digitalisimo\Elements\Mcp\Write_Log::may_write( array( 'meta' => array( 'annotations' => $defs['get-settings'][5] ) ) ), 'Las de escritura van a la bitácora del MCP; la de lectura no.' );

// 2. get-settings: agrupado como el panel, con CPT y taxonomías de otros plugins, sin secretos.
$got  = $A::get_settings();
$json = json_encode( $got );
foreach ( array( 'sk-secreto-123', 'sk-otro-456', 'nc-789', 'codigo-google', 'indexnow-key', 'entrada-secreta' ) as $secret ) check( false === strpos( $json, $secret ), "get-settings no devuelve secretos: $secret" );
check( array( 'identity', 'profiles', 'titles', 'breadcrumbs', 'monitor_404', 'sitemap', 'robots', 'llms', 'store', 'indexnow', 'ai_crawlers' ) === array_keys( $got['groups'] ), 'Grupos del panel y los dos de sólo lectura.' );
check( isset( $got['groups']['titles']['per_type']['e-landing-page'] ) && '%title% %sep% %sitename%' === $got['groups']['titles']['per_type']['e-landing-page']['effective']['title'], 'e-landing-page con su plantilla efectiva (la de entradas): ' . json_encode( $got['groups']['titles']['per_type'] ) );
check( isset( $got['groups']['titles']['per_taxonomy']['rank_math_location_category'] ) && ! isset( $got['groups']['titles']['per_taxonomy']['post_format'] ), 'Taxonomías públicas, también las de otros plugins.' );
check( 'site' === $got['groups']['identity']['settings']['seo_site_name']['origin'] && 'default' === $got['groups']['identity']['settings']['seo_logo']['origin'], 'Cada clave con su origen.' );
check( '%title% | Tienda' === $got['groups']['titles']['per_type']['product']['own']['title'], 'Plantilla propia del tipo.' );

// 3. Rechazos: nada se escribe si una sola clave está mal.
$snapshot = serialize( $GLOBALS['opt'][ $S ] );
$bad = array(
	array( 'openai_api_key' => 'x' ),
	array( 'nope' => 1 ),
	array( 'seo_logo' => 'https://otro-dominio.test/logo.png' ),
	array( 'seo_default_image' => 'https://cliente.test/otra-carpeta/imagen.png' ),
	array( 'seo_logo' => 999 ),
	array( 'seo_social_profiles' => array( 'google_business' => 'http://g.page/cliente' ) ),
	array( 'seo_social_profiles' => array( 'myspace' => 'https://myspace.com/x' ) ),
	array( 'seo_title_page' => '%title% %inventada%' ),
	array( 'seo_title_page' => '%title(x)%' ),
	array( 'seo_404_enabled' => 'yes' ),
	array( 'seo_404_limit' => 10 ),
	array( 'seo_404_limit' => 'mil' ),
	array( 'seo_separator' => '#' ),
	array( 'seo_organization_email' => 'no-es-correo' ),
	array( 'seo_type_templates' => array( 'no_existe' => array( 'title' => '%title%' ) ) ),
	array( 'seo_tax_templates' => array( 'category' => array( 'archive_title' => '%term%' ) ) ),
	array( 'seo_site_name' => 'Bien', 'seo_404_limit' => 5 ),
	array( 'shop_page_id' => 11 ),
);
foreach ( $bad as $input ) {
	$r = $A::update_settings( $input );
	check( is_wp_error( $r ) && 'digitalisimo_seo_settings_rejected' === $r->get_error_code(), 'Rechaza ' . json_encode( $input ) . ': ' . json_encode( $r ) );
	check( serialize( $GLOBALS['opt'][ $S ] ) === $snapshot && ! isset( $GLOBALS['opt'][ $A::HISTORY ] ), 'Y no escribe nada: ' . json_encode( $input ) );
}
check( false !== strpos( $A::update_settings( array( 'seo_logo' => 'https://otro-dominio.test/logo.png' ) )->get_error_message(), 'otro dominio' ), 'Explica el dominio ajeno.' );

// 4. Combina: sólo cambian las claves enviadas; perfiles y plantillas por campo; los secretos quedan igual.
$r = $A::update_settings( array( 'seo_title_page' => '%title% %sep% %sitename%', 'seo_social_profiles' => array( 'google_business' => 'https://g.page/cliente' ), 'seo_type_templates' => array( 'e-landing-page' => array( 'title' => '%title% %sep% %sitename%' ) ), 'seo_tax_templates' => array( 'rank_math_location_category' => array( 'title' => '%term% %sep% %sitename%' ) ), 'seo_404_enabled' => true, 'seo_404_limit' => 5000, 'seo_breadcrumbs_home_label' => 'Inicio' ) );
check( is_array( $r ) && 0 === strpos( (string) $r['change_id'], 'set_' ), 'Devuelve el id del cambio: ' . json_encode( $r ) );
$now = $GLOBALS['opt'][ $S ];
foreach ( array( 'enable_seo', 'openai_api_key', 'ai_providers', 'namecheap_api_key', 'seo_verify_google', 'seo_ai_indexnow_key', 'seo_hide_login_slug', 'seo_site_name', 'seo_title_post' ) as $key ) check( $base[ $key ] === $now[ $key ], "Lo no enviado queda igual: $key" );
check( array( 'facebook' => 'https://facebook.com/cliente', 'google_business' => 'https://g.page/cliente' ) === $now['seo_social_profiles'], 'Los perfiles se combinan por red: ' . json_encode( $now['seo_social_profiles'] ) );
check( array( 'product' => array( 'title' => '%title% | Tienda' ), 'e-landing-page' => array( 'title' => '%title% %sep% %sitename%' ) ) === $now['seo_type_templates'], 'Las plantillas por tipo se combinan: ' . json_encode( $now['seo_type_templates'] ) );
check( array( 'rank_math_location_category' => array( 'title' => '%term% %sep% %sitename%' ) ) === $now['seo_tax_templates'], 'Y por taxonomía.' );
check( 1 === $now['seo_404_enabled'] && 5000 === $now['seo_404_limit'], 'Monitor 404 encendido y con su límite (con su tipo).' );
check( '%title%' === $r['changes']['seo_title_page']['before'] && '%title% %sep% %sitename%' === $r['changes']['seo_title_page']['after'], 'Antes y después de cada clave.' );
check( isset( $GLOBALS['events'][ Digitalisimo_Integrations_404_Monitor::CRON ] ), 'Encender el monitor 404 programa su tarea, como desde el panel.' );
$change1 = $r['change_id'];

// 5. Cachés y análisis.
check( Digitalisimo_Integrations_Performance_Cache::$n >= 1 && true === $r['cache']['object_cache'], 'Limpia la caché propia (la del <head>).' );
check( 1 === $GLOBALS['purged'] && in_array( 'wp-rocket', $r['cache']['page_cache'], true ), 'Purga la caché de página activa.' );
check( 1 === $GLOBALS['opt']['digitalisimo_seo_analysis_state']['dirty'] && isset( $GLOBALS['events']['digitalisimo_seo_analysis_batch'] ) && 'scheduled' === $r['cache']['site_analysis'], 'Vuelve a correr el análisis del sitio.' );
check( in_array( 'digitalisimo_seo_settings_purged', $GLOBALS['actions'], true ), 'Avisa a quien quiera purgar más.' );

// 6. Logo por ID: se guarda la URL de la biblioteca y avisa si mide menos de 112×112. Plantilla con emoji y relleno.
$r = $A::update_settings( array( 'seo_logo' => 50, 'seo_title_post' => '%title% 🤖 Asegura tu Éxito Hoy' ) );
$codes = array_map( function( $w ) { return $w['code']; }, $r['warnings'] );
check( 'https://cliente.test/wp-content/uploads/2026/11/logo-50.png' === $GLOBALS['opt'][ $S ]['seo_logo'] && in_array( 'logo_small', $codes, true ), 'Logo por ID con aviso de tamaño: ' . json_encode( $r['warnings'] ) );
check( in_array( 'template_emoji', $codes, true ) && in_array( 'template_literal', $codes, true ), 'Aviso de emoji y de relleno.' );
check( in_array( 'template_literal', array_map( function( $w ) { return $w['code']; }, $r['brand_check']['new'] ), true ), 'brand_check: el aviso de relleno aparece: ' . json_encode( $r['brand_check'] ) );
$change2 = $r['change_id'];
$r = $A::update_settings( array( 'seo_logo' => 'https://cliente.test/wp-content/uploads/2026/11/logo-51.png' ) );
check( is_array( $r ) && ! in_array( 'logo_small', array_map( function( $w ) { return $w['code']; }, $r['warnings'] ), true ), 'URL de la biblioteca del mismo sitio, de buen tamaño, sin aviso.' );
$change3 = $r['change_id'];
check( 3 === count( $A::history() ) && 'agente' === $A::history()[0]['login'], 'Historial con quién.' );
$log = Digitalisimo_Integrations_SEO_Abilities_Write::log_entries( 'settings', 10 );
check( 3 === count( $log ) && isset( $log[0]['fields']['seo_logo'] ), 'Registro de cambios de SEO, parte «Ajustes globales».' );

// 7. Revert: byte a byte, en orden inverso; un id ya deshecho no se repite; un cambio posterior pide force.
$r = $A::revert_settings( array( 'change_id' => $change3 ) );
check( is_array( $r ) && array( 'seo_logo' ) === $r['restored'], 'Deshace el tercero.' );
$r = $A::revert_settings( array( 'change_id' => $change2 ) );
check( is_array( $r ) && in_array( 'template_literal', array_map( function( $w ) { return $w['code']; }, $r['brand_check']['resolved'] ), true ), 'brand_check: el aviso de relleno desaparece al deshacer: ' . json_encode( $r['brand_check'] ) );
$GLOBALS['opt'][ $S ]['seo_title_page'] = 'Lo cambió alguien más';
$r = $A::revert_settings( array( 'change_id' => $change1 ) );
check( is_wp_error( $r ) && 'digitalisimo_seo_settings_conflict' === $r->get_error_code() && 'Lo cambió alguien más' === $GLOBALS['opt'][ $S ]['seo_title_page'], 'Cambiado después: no deshace sin force.' );
$r = $A::revert_settings( array( 'change_id' => $change1, 'force' => true ) );
check( is_array( $r ) && serialize( $GLOBALS['opt'][ $S ] ) === $snapshot, 'Con force, la opción vuelve byte a byte a como estaba.' );
check( is_wp_error( $A::revert_settings( array( 'change_id' => $change1 ) ) ) && is_wp_error( $A::revert_settings( array( 'change_id' => 'set_no_existe' ) ) ) && is_wp_error( $A::revert_settings( array( 'change_id' => '../x' ) ) ), 'Un id deshecho, inexistente o inválido no hace nada.' );
// Byte a byte también sin conflicto y con claves que antes no existían (se quitan, no quedan vacías).
$reset();
$r = $A::update_settings( array( 'seo_default_image' => 51, 'seo_default_image_alt' => 'Fachada', 'seo_robots_rules' => "User-agent: *\nDisallow: /privado/", 'sitemap_post_types' => array( 'post', 'page' ), 'seo_ai_llms_urls' => array( 'https://cliente.test/servicios/' ), 'seo_site_name' => 'Cliente Nuevo' ) );
check( is_array( $r ) && serialize( $GLOBALS['opt'][ $S ] ) !== $snapshot, 'Escribió.' );
$A::revert_settings( array( 'change_id' => $r['change_id'] ) );
check( serialize( $GLOBALS['opt'][ $S ] ) === $snapshot, 'Revert restaura byte a byte (claves nuevas quitadas, existentes en su lugar).' );

// 7b. Lo que no es una imagen de la biblioteca (aunque esté bajo las subidas) se rechaza; una miniatura que existe, no.
$up = wp_get_upload_dir()['basedir'];
@mkdir( $up . '/2026/11', 0777, true ); file_put_contents( $up . '/2026/11/logo-51-300x300.png', 'x' );
foreach ( array( 'https://cliente.test/wp-content/uploads/elementor/css/post-1.css', 'https://cliente.test/wp-content/uploads/2026/11/no-existe.png', 'https://cliente.test/wp-content/uploads/../wp-config.png' ) as $url ) check( is_wp_error( $A::update_settings( array( 'seo_default_image' => $url ) ) ), "No es una imagen de la biblioteca: $url" );
$reset();
$r = $A::update_settings( array( 'seo_default_image' => 'https://cliente.test/wp-content/uploads/2026/11/logo-51-300x300.png' ) );
check( is_array( $r ) && 'https://cliente.test/wp-content/uploads/2026/11/logo-51-300x300.png' === $GLOBALS['opt'][ $S ]['seo_default_image'], 'Una miniatura que existe en la biblioteca sí: ' . json_encode( $r ) );
// Sin perfiles guardados, el sitio publica los del texto antiguo: combinar parte de ésos (no los pierde).
$reset();
$GLOBALS['opt'][ $S ]['seo_social_profiles'] = array(); $GLOBALS['opt'][ $S ]['seo_knowledge_urls'] = "https://facebook.com/viejo\nhttps://instagram.com/viejo\nhttps://blog.otro.test/";
$r = $A::update_settings( array( 'seo_social_profiles' => array( 'google_business' => 'https://g.page/cliente' ) ) );
check( array( 'facebook' => 'https://facebook.com/viejo', 'instagram' => 'https://instagram.com/viejo', 'google_business' => 'https://g.page/cliente' ) === $GLOBALS['opt'][ $S ]['seo_social_profiles'] && in_array( 'https://facebook.com/viejo', Digitalisimo_Integrations_Social_Profiles::all_urls(), true ) && in_array( 'https://blog.otro.test/', Digitalisimo_Integrations_Social_Profiles::all_urls(), true ), 'Los perfiles del texto antiguo siguen publicándose: ' . json_encode( $GLOBALS['opt'][ $S ]['seo_social_profiles'] ) );
// Listas largas sin recorte (el panel guarda la lista completa) y el 404 no vacía la caché de página.
$reset();
$r = $A::update_settings( array( 'sitemap_exclude_ids' => range( 1, 300 ) ) );
check( 300 === count( explode( ',', $GLOBALS['opt'][ $S ]['sitemap_exclude_ids'] ) ), 'Sin recortar a 200 IDs.' );
check( is_wp_error( $A::update_settings( array( 'sitemap_exclude_ids' => '1, dos' ) ) ), 'Un ID que no es número se rechaza.' );
$GLOBALS['purged'] = 0;
$r = $A::update_settings( array( 'seo_404_limit' => 2000 ) );
check( array() === $r['cache']['page_cache'] && 0 === $GLOBALS['purged'], 'Cambiar sólo el monitor 404 no vacía la caché de página.' );
check( is_array( $A::update_settings( array( 'seo_breadcrumbs' => 'false' ) ) ) && 0 === $GLOBALS['opt'][ $S ]['seo_breadcrumbs'], 'Un booleano como texto «false» vale.' );
// Sitio que nunca guardó ajustes: el revert vuelve a dejar la opción sin existir.
$reset(); unset( $GLOBALS['opt'][ $S ] );
$r = $A::update_settings( array( 'seo_site_name' => 'Nuevo' ) );
$A::revert_settings( array( 'change_id' => $r['change_id'] ) );
check( ! array_key_exists( $S, $GLOBALS['opt'] ), 'La opción que no existía vuelve a no existir.' );

// 8. Sin cambios reales no se escribe ni se registra nada.
$reset();
$r = $A::update_settings( array( 'seo_site_name' => 'Cliente', 'seo_404_enabled' => false ) );
check( null === $r['change_id'] && array() === $r['changed'] && ! in_array( $S, $GLOBALS['writes'], true ), 'Mismo valor: nada que escribir.' );

// 9. Página de la tienda: sólo con WooCommerce, existente y publicada; se deshace igual.
$GLOBALS['opt']['woocommerce_shop_page_id'] = '5925';
eval( 'class WooCommerce {}' );
check( is_wp_error( $A::update_settings( array( 'shop_page_id' => 5925 ) ) ) && is_wp_error( $A::update_settings( array( 'shop_page_id' => 10 ) ) ), 'Rechaza una página que no existe o no está publicada.' );
check( false !== strpos( json_encode( $A::get_settings()['groups']['store'], JSON_UNESCAPED_UNICODE ), 'ya no existe' ), 'get-settings avisa que la página de la tienda ya no existe.' );
$r = $A::update_settings( array( 'shop_page_id' => 11 ) );
check( is_array( $r ) && '11' === $GLOBALS['opt']['woocommerce_shop_page_id'] && 'yes' === $GLOBALS['opt']['woocommerce_queue_flush_rewrite_rules'], 'Cambia la página de la tienda (con su tipo) y pide renovar los enlaces.' );
// Revisión 2 (bug en el .lat del 2026-12-01): la cola de WooCommerce se consumía en la misma petición con el tipo de
// producto ya registrado con el slug viejo (o la caché de objetos no veía el cambio) y las direcciones no se regeneraban.
// Al final de la petición se vuelve a pedir la regeneración, se vacía la caché de objetos de esas opciones y se borran las
// reglas guardadas; la respuesta avisa que el archivo de productos sigue en el slug viejo hasta la siguiente petición.
$shutdown = array_values( array_filter( (array) ( $GLOBALS['hooks'] ?? array() ), function( $h ) { return 'shutdown' === $h[0] && PHP_INT_MAX === $h[2]; } ) );
check( 1 === count( $shutdown ), 'Cambiar la tienda programa la regeneración al final de la petición, con prioridad máxima.' );
$GLOBALS['opt']['woocommerce_queue_flush_rewrite_rules'] = 'no';
$GLOBALS['opt']['rewrite_rules'] = array( 'shop/?$' => 'index.php?post_type=product' );
$GLOBALS['cache_deleted'] = array();
$GLOBALS['actions'] = array();
call_user_func( $shutdown[0][1] );
check( in_array( 'digitalisimo_seo_settings_purged', $GLOBALS['actions'], true ), 'Revisión 3: tras borrar las reglas se vuelve a vaciar la caché de página (la de antes se llenaba con el slug viejo).' );
check( 'yes' === $GLOBALS['opt']['woocommerce_queue_flush_rewrite_rules'] && ! isset( $GLOBALS['opt']['rewrite_rules'] ), 'Al final de la petición la cola vuelve a «yes» y las reglas guardadas se borran (se regeneran en la siguiente).' );
check( in_array( 'options:alloptions', $GLOBALS['cache_deleted'], true ) && in_array( 'options:woocommerce_queue_flush_rewrite_rules', $GLOBALS['cache_deleted'], true ), 'Y la caché de objetos de esas opciones se vacía: ' . json_encode( $GLOBALS['cache_deleted'] ) );
$arch = $r['shop_archive'] ?? array();
check( 'tienda' === ( $arch['expected'] ?? '' ) && 'shop' === ( $arch['current'] ?? '' ) && false !== strpos( (string) ( $arch['message'] ?? '' ), '/shop/' ), 'La respuesta avisa que el archivo de productos sigue en el slug viejo: ' . json_encode( $arch, JSON_UNESCAPED_UNICODE ) );
// Revisión 3: la comprobación real es get-settings, que mira si en las reglas guardadas está el archivo esperado.
$GLOBALS['opt']['permalink_structure'] = '/%postname%/';
$GLOBALS['opt']['rewrite_rules'] = array( 'shop/?$' => 'index.php?post_type=product' );
$info = $A::get_settings()['groups']['store']['settings']['shop_page_id'];
check( false !== strpos( (string) ( $info['problem'] ?? '' ), '/tienda/' ), 'get-settings avisa que las reglas guardadas aún no tienen /tienda/: ' . json_encode( $info, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['opt']['rewrite_rules'] = array( 'tienda/?$' => 'index.php?post_type=product' );
check( ! isset( $A::get_settings()['groups']['store']['settings']['shop_page_id']['problem'] ), 'Con /tienda/ en las reglas no hay aviso.' );
// Sin archivo de productos registrado (sin WooCommerce o sin soporte), la respuesta no dice dónde queda.
$GLOBALS['product_archive'] = '';
$GLOBALS['hooks'] = array();
$quiet = $A::update_settings( array( 'shop_page_id' => 12 ) );
check( false === strpos( (string) ( $quiet['shop_archive']['message'] ?? '' ), 'queda en' ) && empty( $quiet['shop_archive']['pending'] ), 'Sin archivo registrado no se afirma dónde queda: ' . json_encode( $quiet['shop_archive'] ?? null, JSON_UNESCAPED_UNICODE ) );
$A::revert_settings( array( 'change_id' => $quiet['change_id'] ) );
unset( $GLOBALS['product_archive'] );
$GLOBALS['hooks'] = array();
$back = $A::revert_settings( array( 'change_id' => $r['change_id'] ) );
check( '5925' === $GLOBALS['opt']['woocommerce_shop_page_id'], 'Y la deshace.' );
check( 1 === count( array_filter( $GLOBALS['hooks'], function( $h ) { return 'shutdown' === $h[0] && PHP_INT_MAX === $h[2]; } ) ) && 'shop' === ( $back['shop_archive']['expected'] ?? '' ), 'Deshacer también regenera las direcciones y lo informa: ' . json_encode( $back['shop_archive'] ?? null ) );

// 10. Multisitio: lo heredado de la red se avisa y no se escribe; la red nunca se toca; stop_inheriting y su revert.
$reset( true, array( 'seo_title_page' => '%title% · Red', 'seo_404_limit' => 3000 ) );
$snapshot_net = serialize( $GLOBALS['site_opt'] );
$r = $A::update_settings( array( 'seo_title_page' => '%title% %sep% %sitename%', 'seo_breadcrumbs_home_label' => 'Portada' ) );
check( array( 'seo_title_page' ) === $r['skipped_inherited'] && array( 'seo_breadcrumbs_home_label' ) === $r['changed'] && '%title%' === $GLOBALS['opt'][ $S ]['seo_title_page'], 'Lo heredado no se escribe; lo demás sí: ' . json_encode( $r ) );
check( 'inherits_network' === end( $r['warnings'] )['code'], 'Y se avisa.' );
check( in_array( 'inherits_network_unset', array_map( function( $w ) { return $w['code']; }, $r['warnings'] ), true ), 'Lo que hereda sin valor de red se escribe y avisa que la red podría taparlo.' );
// En una red, una imagen de la biblioteca de otro sitio («uploads/sites/2/») se rechaza aunque comparta dominio.
$r4 = $A::update_settings( array( 'seo_logo' => 'https://cliente.test/wp-content/uploads/sites/2/2026/11/logo.png' ) );
check( is_wp_error( $r4 ) && false !== strpos( $r4->get_error_message(), 'otro sitio' ), 'Biblioteca de otro sitio de la red: rechazada.' );
$r2 = $A::update_settings( array( 'seo_title_page' => '%title% %sep% %sitename%' ) );
check( null === $r2['change_id'] && array( 'seo_title_page' ) === $r2['skipped_inherited'], 'Sólo heredadas: no escribe nada.' );
$inherit_before = get_option( 'digitalisimo_seo_network_inherit', 'ausente' );
$r3 = $A::update_settings( array( 'seo_title_page' => '%title% %sep% %sitename%', 'stop_inheriting' => true ) );
check( '%title% %sep% %sitename%' === $GLOBALS['opt'][ $S ]['seo_title_page'] && 0 === $GLOBALS['opt']['digitalisimo_seo_network_inherit']['seo_title_page'] && array( 'seo_title_page' ) === $r3['stopped_inheriting'], 'Con stop_inheriting, este sitio deja de heredar y usa el suyo.' );
check( '%title% · Red' === $r3['changes']['seo_title_page']['before'], 'El antes es lo que se veía (de la red).' );
$A::revert_settings( array( 'change_id' => $r3['change_id'] ) );
check( '%title%' === $GLOBALS['opt'][ $S ]['seo_title_page'] && 'ausente' === $inherit_before && ! array_key_exists( 'digitalisimo_seo_network_inherit', $GLOBALS['opt'] ), 'Revert devuelve también la herencia (la opción que no existía vuelve a no existir).' );
check( serialize( $GLOBALS['site_opt'] ) === $snapshot_net && ! preg_grep( '/^site:/', $GLOBALS['writes'] ), 'La opción de red nunca se escribe.' );

echo "Ajustes globales de SEO por MCP: lectura sin secretos, combinación, lista blanca, historial, revert exacto, cachés y red.\n";
