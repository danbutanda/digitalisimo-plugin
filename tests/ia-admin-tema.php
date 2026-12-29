<?php
/**
 * IA Tools · el Asistente cambia la apariencia que no es del constructor (`digitalisimo-ia/admin-theme`; mandato del
 * dueño del 2026-12-27, D-0072). Sin WordPress, con el modelo simulado, un Personalizador mínimo (las mismas llamadas
 * que el del núcleo) y un tema de mentira que registra un color, una imagen, una lista, una casilla y más:
 *   T1  va en el grupo a pedido «apariencia», el MCP del sitio la ofrece y sus 4xx cuentan como «no se aplicó»;
 *   T2  get dice el tema y qué queda de cada lado, con y sin constructor; lo de otras herramientas no sale entre las
 *       opciones; el Personalizador se levanta una sola vez, sin widgets ni menús ni vista previa, y no deja su global;
 *   T3  set_options: tarjeta derivada de la diferencia, nada antes de «Sí», deshacer idéntico (también lo que no existía);
 *   T4  un valor igual al de hoy no cambia nada;
 *   T5  id desconocido, color inválido, valor fuera de la lista, lo que el tema rechaza, una clave y varios valores;
 *   T6  logo, menús, widgets, nombre del sitio y lo del constructor se rechazan diciendo cuál herramienta usar;
 *   T7  una imagen por su título o su archivo; "" la quita; la imagen de cabecera va por su ajuste del núcleo;
 *   T8  CSS: agregar y reemplazar con casilla, marcado rechazado, deshacer, sin permiso denegado, copia que no cabe;
 *   T9  un tema clásico rechaza lo de bloques en llano;
 *   T10 plantillas y partes (tema de bloques, REST simulada): leer, editar, restablecer y deshacer cada cosa;
 *   T11 estilos globales: poner y quitar por ruta, tarjeta en llano, deshacer deja el JSON idéntico;
 *   T12 la tarjeta va sellada: si algo cambió entre mostrarla y confirmarla, no se escribe;
 *   T13 lo que falla al guardar regresa lo hecho y es 500; si el Personalizador no carga se dice y no se toca nada;
 *   T14 por el MCP externo, lo importante va en dos pasos;
 *   T15 no deshace si alguien cambió después ni con otro tema activo;
 *   T16 lo que se guarda se ve ENTERO en la tarjeta o se niega diciendo el tope (nunca un recorte callado); en los
 *       estilos, ni CSS ni marcado en ningún nivel, y un objeto va hoja por hoja;
 *   T17 si el sitio cambia lo guardado (un saneado), se regresa lo anterior y es 500; sin copia guardada no se escribe;
 *       deshacer exige el permiso propio de cada ajuste; el registro lleva sólo la rama que cambió.
 * Falla con el código de 1019e04f (la herramienta no existe). Uso: php tests/ia-admin-tema.php
 */
$admin = array( 'theme' );
require __DIR__ . '/ia-assistant-agent/admin.php';

/* ---------------- Lo de WordPress que usa la herramienta ---------------- */
$GLOBALS['options']['stylesheet'] = 'tema-prueba';
$GLOBALS['users'][1]['caps']      = array_merge( $GLOBALS['users'][1]['caps'], array( 'edit_theme_options', 'customize', 'edit_css', 'unfiltered_html' ) );
$GLOBALS['users'][2]['caps']      = array_merge( $GLOBALS['users'][2]['caps'], array( 'edit_theme_options', 'customize' ) );
function remove_filter( $hook, $cb, $prio = 10 ) { foreach ( $GLOBALS['hooks'][ $hook ] ?? array() as $i => $have ) if ( $have === $cb ) unset( $GLOBALS['hooks'][ $hook ][ $i ] ); return true; }
function get_stylesheet() { return $GLOBALS['options']['stylesheet']; }
function wp_get_theme() { return new class { public function get( $k ) { return 'Tema de Prueba'; } public function get_stylesheet() { return get_stylesheet(); } }; }
function wp_is_block_theme() { return ! empty( $GLOBALS['block_theme'] ); }
function get_theme_mods() { $m = get_option( 'theme_mods_' . get_stylesheet() ); return is_array( $m ) ? $m : array(); }
function get_theme_mod( $k, $d = false ) { $m = get_theme_mods(); return array_key_exists( $k, $m ) ? $m[ $k ] : $d; }
function set_theme_mod( $k, $v ) { $m = get_theme_mods(); $m[ $k ] = $v; return update_option( 'theme_mods_' . get_stylesheet(), $m ); }
function remove_theme_mod( $k ) { $m = get_theme_mods(); if ( ! isset( $m[ $k ] ) ) return; unset( $m[ $k ] ); update_option( 'theme_mods_' . get_stylesheet(), $m ); }
function wp_get_attachment_url( $id ) { return 'https://sitio.test/wp-content/uploads/' . get_post_meta( $id, '_wp_attached_file', true ); }
function wp_get_attachment_metadata( $id ) { return array( 'width' => 1200, 'height' => 400 ); }
function wp_update_post( $d, $err = false ) { $d = wp_unslash( $d ); foreach ( $d as $k => $v ) if ( 'ID' !== $k ) $GLOBALS['posts'][ $d['ID'] ]->$k = $v; return $d['ID']; }
function wp_get_custom_css_post( $s = '' ) { foreach ( $GLOBALS['posts'] as $p ) if ( 'custom_css' === $p->post_type ) return $p; return null; }
function wp_update_custom_css_post( $css, $args = array() ) {
	if ( ! empty( $GLOBALS['css_fail'] ) ) return new WP_Error( 'db_update_error', 'sin base de datos' );
	$p = wp_get_custom_css_post();
	if ( isset( $GLOBALS['css_filter'] ) ) $css = call_user_func( $GLOBALS['css_filter'], $css );
	if ( $p ) { $p->post_content = $css; return $p; }
	return get_post( wp_insert_post( array( 'post_type' => 'custom_css', 'post_status' => 'publish', 'post_name' => get_stylesheet(), 'post_content' => $css ) ) );
}

/* ---------------- Un Personalizador mínimo: las llamadas del núcleo que usa la herramienta ---------------- */
class WP_Customize_Setting {
	public $id; public $type = 'theme_mod'; public $capability = 'edit_theme_options'; public $default = ''; public $sanitize_callback = ''; public $validate_callback = ''; public $manager; public $id_data = array();
	public function __construct( $manager, $id, $args = array() ) { foreach ( $args as $k => $v ) $this->$k = $v; $this->manager = $manager; $this->id = $id; $keys = preg_split( '/\[/', str_replace( ']', '', $id ) ); $this->id_data = array( 'base' => array_shift( $keys ), 'keys' => $keys ); }
	public function check_capabilities() { return ! $this->capability || current_user_can( $this->capability ); }
	protected function root() { return 'option' === $this->type ? get_option( $this->id_data['base'], $this->id_data['keys'] ? array() : $this->default ) : get_theme_mod( $this->id_data['base'], $this->id_data['keys'] ? array() : $this->default ); }
	public function value() { $v = $this->root(); foreach ( $this->id_data['keys'] as $k ) { if ( ! is_array( $v ) || ! array_key_exists( $k, $v ) ) return $this->default; $v = $v[ $k ]; } return $v; }
	public function validate( $v ) { if ( null === $v ) return new WP_Error( 'invalid_value', 'Invalid value.' ); return $this->validate_callback ? call_user_func( $this->validate_callback, $v ) : true; }
	public function sanitize( $v ) { return $this->sanitize_callback ? call_user_func( $this->sanitize_callback, $v ) : $v; }
	public function post_value( $default = null ) { return $this->manager->post_value( $this, $default ); }
	public function save() { $v = $this->post_value(); if ( ! $this->check_capabilities() || ! isset( $v ) ) return false; do_action( 'customize_save_' . $this->id_data['base'], $this ); $this->update( $v ); }
	protected function update( $v ) {
		if ( $this->id_data['keys'] ) { $root = $this->root(); $root = is_array( $root ) ? $root : array(); $root[ $this->id_data['keys'][0] ] = $v; $v = $root; }
		return 'option' === $this->type ? update_option( $this->id_data['base'], $v ) : set_theme_mod( $this->id_data['base'], $v );
	}
}
/** Un ajuste que dice guardar y no guarda (como uno cuyo tema lo escribe en otro lado). */
class Fake_Stuck_Setting extends WP_Customize_Setting { protected function update( $v ) { set_theme_mod( $this->id_data['base'], 'otra cosa' ); } }
/** La imagen de cabecera del núcleo: su ajuste de datos escribe los dos theme_mod. */
class Fake_Header_Data_Setting extends WP_Customize_Setting {
	protected function update( $v ) { if ( is_array( $v ) ) { set_theme_mod( 'header_image', $v['url'] ); set_theme_mod( 'header_image_data', (object) $v ); } else { set_theme_mod( 'header_image', $v ); remove_theme_mod( 'header_image_data' ); } }
}
class WP_Customize_Control {
	public $id; public $manager; public $settings; public $setting; public $type = 'text'; public $label = ''; public $section = ''; public $choices = array(); public $input_attrs = array(); public $capability = ''; public $mime_type = '';
	public function __construct( $manager, $id, $args = array() ) {
		foreach ( $args as $k => $v ) $this->$k = $v;
		$this->manager = $manager; $this->id = $id;
		if ( ! isset( $this->settings ) ) $this->settings = $id;
		$settings = array();
		if ( is_array( $this->settings ) ) { foreach ( $this->settings as $k => $s ) $settings[ $k ] = $manager->get_setting( $s ); } else { $this->setting = $manager->get_setting( $this->settings ); $settings['default'] = $this->setting; }
		$this->settings = $settings;
	}
	public function check_capabilities() { if ( $this->capability && ! current_user_can( $this->capability ) ) return false; foreach ( $this->settings as $s ) if ( ! $s || ! $s->check_capabilities() ) return false; return true; }
}
class WP_Customize_Manager {
	public static $built = 0;
	public $args; public $components; private $settings = array(); private $controls = array(); private $sections = array(); private $posted = array();
	public function __construct( $args = array() ) {
		if ( ! empty( $GLOBALS['customizer_roto'] ) ) throw new RuntimeException( 'roto' );
		self::$built++;
		$this->args       = $args;
		$this->components = apply_filters( 'customize_loaded_components', array( 'widgets', 'nav_menus' ), $this );
		$GLOBALS['last_manager'] = $this;
	}
	public function wp_loaded() { $GLOBALS['global_in_register'] = ( $GLOBALS['wp_customize'] ?? null ) === $this; do_action( 'customize_register', $this ); }
	public function add_setting( $id, $args = array() ) { $s = $id instanceof WP_Customize_Setting ? $id : new WP_Customize_Setting( $this, $id, $args ); $this->settings[ $s->id ] = $s; return $s; }
	public function add_control( $id, $args = array() ) { $c = new WP_Customize_Control( $this, $id, $args ); $this->controls[ $c->id ] = $c; return $c; }
	public function add_section( $id, $args = array() ) { $this->sections[ $id ] = (object) ( $args + array( 'id' => $id ) ); }
	public function get_setting( $id ) { return $this->settings[ $id ] ?? null; }
	public function get_section( $id ) { return $this->sections[ $id ] ?? null; }
	public function controls() { return $this->controls; }
	public function set_post_value( $id, $v ) { $this->posted[ $id ] = $v; }
	public function post_value( $setting, $default = null ) {
		// Como el núcleo: sin el permiso de personalizar, lo enviado no cuenta.
		if ( ! current_user_can( 'customize' ) || ! array_key_exists( $setting->id, $this->posted ) ) return $default;
		$v = $this->posted[ $setting->id ];
		if ( is_wp_error( $setting->validate( $v ) ) ) return $default;
		$v = $setting->sanitize( $v );
		return null === $v || is_wp_error( $v ) ? $default : $v;
	}
	public function validate_setting_values( $values ) {
		$out = array();
		foreach ( $values as $id => $v ) {
			$s = $this->get_setting( $id );
			if ( ! $s || ! current_user_can( $s->capability ) ) continue;
			$ok = $s->validate( $v );
			if ( ! is_wp_error( $ok ) ) { $clean = $s->sanitize( $v ); $ok = null === $clean ? new WP_Error( 'invalid_value', 'Invalid value.' ) : ( is_wp_error( $clean ) ? $clean : true ); }
			$out[ $id ] = $ok;
		}
		return $out;
	}
}
function t_hex( $c ) { return is_string( $c ) && ( '' === $c || preg_match( '/^#([0-9a-f]{3}){1,2}$/i', $c ) ) ? $c : null; }
// El tema de mentira (y lo que el núcleo y otros registran en el mismo Personalizador).
add_action( 'customize_register', function ( $wp ) {
	$GLOBALS['registered']++;
	$wp->add_section( 'colores', array( 'title' => 'Colores' ) );
	$wp->add_section( 'diseno', array( 'title' => 'Diseño' ) );
	$wp->add_setting( 'fondo_color', array( 'default' => '#ffffff', 'sanitize_callback' => 't_hex' ) );
	$wp->add_control( 'fondo_color', array( 'type' => 'color', 'label' => 'Color de fondo', 'section' => 'colores' ) );
	$wp->add_setting( 'portada_imagen', array( 'default' => '' ) );
	$wp->add_control( 'portada_imagen', array( 'type' => 'image', 'label' => 'Imagen de portada', 'section' => 'diseno' ) );
	$wp->add_setting( 'ancho', array( 'default' => 'estrecho', 'sanitize_callback' => function ( $v ) { return in_array( $v, array( 'estrecho', 'amplio' ), true ) ? $v : null; } ) );
	$wp->add_control( 'ancho', array( 'type' => 'select', 'label' => 'Ancho del contenido', 'section' => 'diseno', 'choices' => array( 'estrecho' => 'Estrecho', 'amplio' => 'Amplio' ) ) );
	$wp->add_setting( 'mostrar_fecha', array( 'default' => false, 'sanitize_callback' => function ( $v ) { return (bool) $v; } ) );
	$wp->add_control( 'mostrar_fecha', array( 'type' => 'checkbox', 'label' => 'Mostrar la fecha', 'section' => 'diseno' ) );
	$wp->add_setting( 'pie[texto]', array( 'default' => '' ) );
	$wp->add_control( 'pie[texto]', array( 'type' => 'text', 'label' => 'Texto del pie', 'section' => 'diseno' ) );
	$wp->add_setting( 'ancho_px', array( 'default' => 1100, 'validate_callback' => function ( $v ) { return $v > 2000 ? new WP_Error( 'muy_ancho', 'Demasiado ancho para este tema.' ) : true; } ) );
	$wp->add_control( 'ancho_px', array( 'type' => 'number', 'label' => 'Ancho en pixeles', 'section' => 'diseno', 'input_attrs' => array( 'min' => 600 ) ) );
	$wp->add_setting( 'clave_mapa', array( 'default' => '' ) );
	$wp->add_control( 'clave_mapa', array( 'type' => 'text', 'label' => 'Clave de API del mapa', 'section' => 'diseno' ) );
	$wp->add_setting( new Fake_Stuck_Setting( $wp, 'terco' ) );
	$wp->add_control( 'terco', array( 'type' => 'text', 'label' => 'Texto terco', 'section' => 'diseno' ) );
	$wp->add_setting( 'header_image', array( 'default' => '' ) );
	$wp->add_setting( new Fake_Header_Data_Setting( $wp, 'header_image_data' ) );
	$wp->add_control( 'header_image', array( 'type' => 'header', 'label' => 'Imagen de cabecera', 'section' => 'diseno', 'settings' => array( 'default' => 'header_image', 'data' => 'header_image_data' ) ) );
	$wp->add_setting( 'aviso', array( 'default' => '' ) );
	$wp->add_control( 'aviso', array( 'type' => 'textarea', 'label' => 'Pie › Aviso legal', 'section' => 'diseno' ) );
	$wp->add_setting( 'solo_admin', array( 'default' => '', 'capability' => 'manage_options' ) );
	$wp->add_control( 'solo_admin', array( 'type' => 'text', 'label' => 'Aviso de administración', 'section' => 'diseno' ) );
	// De otras herramientas, del núcleo o de tipos propios: no son opciones del tema.
	$wp->add_setting( 'blogname', array( 'type' => 'option', 'capability' => 'manage_options' ) );
	$wp->add_control( 'blogname', array( 'label' => 'Título del sitio' ) );
	$wp->add_setting( 'custom_logo' );
	$wp->add_control( 'custom_logo', array( 'type' => 'cropped_image', 'label' => 'Logo' ) );
	$wp->add_setting( 'nav_menu_locations[principal]' );
	$wp->add_control( 'nav_menu_locations[principal]', array( 'type' => 'select', 'label' => 'Menú principal' ) );
	$wp->add_setting( 'custom_css[tema-prueba]', array( 'type' => 'custom_css' ) );
	$wp->add_control( 'custom_css', array( 'label' => 'CSS', 'settings' => 'custom_css[tema-prueba]' ) );
	$wp->add_setting( 'raro', array( 'type' => 'propio' ) );
	$wp->add_control( 'raro', array( 'label' => 'Ajuste raro' ) );
	$wp->add_setting( 'elementor_algo' );
	$wp->add_control( 'elementor_algo', array( 'label' => 'Del constructor' ) );
} );
$GLOBALS['registered'] = 0;

/* ---------------- Tema de bloques: plantillas, estilos y la REST interna, simulados ---------------- */
$GLOBALS['theme_files'] = array(
	'wp_template'      => array( 'page' => array( 'Páginas', "<!-- wp:template-part {\"slug\":\"header\"} /-->\n<!-- wp:post-content /-->" ), 'index' => array( 'Índice', '<!-- wp:query --><div>x</div><!-- /wp:query -->' ) ),
	'wp_template_part' => array( 'header' => array( 'Cabecera', '<!-- wp:site-title /-->' ) ),
);
function t_tpl_post( $slug, $type ) { foreach ( $GLOBALS['posts'] as $p ) if ( $type === $p->post_type && $slug === ( $p->post_name ?? '' ) ) return $p; return null; }
function get_block_template( $id, $type = 'wp_template' ) {
	list( $theme, $slug ) = explode( '//', $id ) + array( '', '' );
	$file = $GLOBALS['theme_files'][ $type ][ $slug ] ?? null;
	$post = t_tpl_post( $slug, $type );
	if ( ! $file && ! $post ) return null;
	return (object) array( 'id' => $id, 'slug' => $slug, 'theme' => $theme, 'type' => $type, 'source' => $post ? 'custom' : 'theme', 'wp_id' => $post ? $post->ID : 0, 'has_theme_file' => (bool) $file, 'title' => $post ? $post->post_title : $file[0], 'description' => '', 'content' => $post ? $post->post_content . '<!-- lo que agregan los bloques enganchados -->' : $file[1], 'area' => 'wp_template_part' === $type ? 'header' : '' );
}
function get_block_templates( $query = array(), $type = 'wp_template' ) {
	$slugs = array_keys( $GLOBALS['theme_files'][ $type ] );
	foreach ( $GLOBALS['posts'] as $p ) if ( $type === $p->post_type ) $slugs[] = $p->post_name;
	return array_map( function ( $slug ) use ( $type ) { return get_block_template( get_stylesheet() . '//' . $slug, $type ); }, array_values( array_unique( $slugs ) ) );
}
class WP_Theme_JSON_Resolver {
	public static function get_user_data_from_wp_global_styles( $theme, $create = false ) {
		foreach ( $GLOBALS['posts'] as $p ) if ( 'wp_global_styles' === $p->post_type ) return get_object_vars( $p );
		if ( ! $create ) return array();
		return get_object_vars( get_post( wp_insert_post( array( 'post_type' => 'wp_global_styles', 'post_status' => 'publish', 'post_content' => '{"version": 3, "isGlobalStylesUserThemeJSON": true }' ) ) ) );
	}
	public static function get_user_global_styles_post_id() { return self::get_user_data_from_wp_global_styles( null, true )['ID']; }
}
/** Como el del núcleo en lo que importa aquí: lo que su esquema no conoce, lo tira. */
class WP_Theme_JSON {
	const LATEST_SCHEMA = 3;
	private $data;
	public function __construct( $data = array(), $origin = 'theme' ) { foreach ( array_keys( $data['styles'] ?? array() ) as $k ) if ( ! in_array( $k, array( 'color', 'typography', 'spacing', 'border', 'elements', 'blocks' ), true ) ) unset( $data['styles'][ $k ] ); $this->data = $data; }
	public function get_raw_data() { return $this->data; }
}
$GLOBALS['rest_calls'] = array();
add_filter( 'digitalisimo_ai_admin_theme_rest', function ( $pre, $method, $route, $params ) {
	$GLOBALS['rest_calls'][] = array( $method, $route );
	if ( ! empty( $GLOBALS['rest_fail'] ) ) return new WP_Error( 'rest_cannot_edit', 'No se puede.', array( 'status' => 403 ) );
	if ( preg_match( '#^/wp/v2/(templates|template-parts)/(.+)$#', $route, $m ) ) {
		$type = 'templates' === $m[1] ? 'wp_template' : 'wp_template_part';
		$t    = get_block_template( $m[2], $type );
		if ( ! $t ) return new WP_Error( 'rest_template_not_found', 'No existe.', array( 'status' => 404 ) );
		if ( 'DELETE' === $method ) {
			if ( 'custom' !== $t->source ) return new WP_Error( 'rest_invalid_template', 'Es del tema.', array( 'status' => 400 ) );
			wp_delete_post( $t->wp_id, true );
			return array( 'deleted' => true );
		}
		if ( isset( $GLOBALS['content_filter'] ) ) $params['content'] = call_user_func( $GLOBALS['content_filter'], $params['content'] );
		if ( 'custom' === $t->source ) { $GLOBALS['posts'][ $t->wp_id ]->post_content = $params['content']; } else { wp_insert_post( array( 'post_type' => $type, 'post_status' => 'publish', 'post_name' => $t->slug, 'post_title' => $params['title'] ?? $t->title, 'post_content' => $params['content'] ) ); }
		return array( 'id' => $m[2] );
	}
	if ( preg_match( '#^/wp/v2/global-styles/(\d+)$#', $route, $m ) && isset( $GLOBALS['posts'][ (int) $m[1] ] ) ) {
		// Como el controlador del núcleo: styles y settings enteros, la marca y la versión, en ese orden.
		if ( isset( $GLOBALS['styles_filter'] ) ) $params['styles'] = call_user_func( $GLOBALS['styles_filter'], $params['styles'] );
		$GLOBALS['posts'][ (int) $m[1] ]->post_content = json_encode( array( 'styles' => $params['styles'], 'settings' => $params['settings'], 'isGlobalStylesUserThemeJSON' => true, 'version' => 3 ), JSON_UNESCAPED_SLASHES );
		return array( 'id' => (int) $m[1] );
	}
	return new WP_Error( 'rest_no_route', 'Sin ruta.', array( 'status' => 404 ) );
}, 10, 4 );

$GLOBALS['options']['theme_mods_tema-prueba'] = array( 'fondo_color' => '#ffffff', 'ancho' => 'estrecho', 'pie' => array( 'texto' => 'Hecho con cariño', 'otro' => 'se queda' ), 'clave_mapa' => 'CLAVESECRETA123', 'custom_logo' => 7 );
$GLOBALS['posts'][60] = new WP_Post( array( 'ID' => 60, 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/jpeg', 'post_title' => 'Fachada del local', 'post_modified_gmt' => '2026-01-01 00:00:00' ) );
$GLOBALS['posts'][61] = new WP_Post( array( 'ID' => 61, 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/png', 'post_title' => 'Banner de temporada', 'post_modified_gmt' => '2026-01-02 00:00:00' ) );
$GLOBALS['meta'][60]['_wp_attached_file'] = '2026/01/fachada.jpg';
$GLOBALS['meta'][61]['_wp_attached_file'] = '2026/01/banner.png';
Digitalisimo_AI_Assistant_Ability::init();
Digitalisimo_AI_Assistant_Ability::register();
$T    = 'Digitalisimo_AI_Assistant_Tools';
$C    = 'Digitalisimo_AI_Admin_Theme';
$AB   = 'digitalisimo-ia/admin-theme';
$NAME = 'digitalisimo-ia-admin-theme';
// Cada mensaje es otra petición: el Personalizador de la anterior se olvida.
$fresh = function () { if ( class_exists( 'Digitalisimo_AI_Admin_Theme' ) ) Digitalisimo_AI_Admin_Theme::reset(); };
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre ) use ( $fresh ) { $fresh(); return $pre; } );
$mods = function () { return $GLOBALS['options']['theme_mods_tema-prueba'] ?? null; };
$css  = function () { $p = wp_get_custom_css_post(); return $p ? $p->post_content : null; };
$yes  = function ( $ev ) use ( $fresh ) { $fresh(); return t_yes( $ev ); };

/* ---------------- T1: grupo a pedido, MCP y prefijo de errores ---------------- */
$catalog = $T::catalog();
check( isset( $catalog[ $AB ] ) && ! isset( $T::offered( $catalog )[ $AB ] ) && isset( $T::offered( $catalog, array( 'apariencia' ) )[ $AB ] ), 'T1: no viaja en cada petición; entra con el grupo «apariencia»' );
check( 'apariencia' === $T::group_of( $AB ) && in_array( 'apariencia', $T::asked_groups( 'agrega este css a mi sitio' ), true ) && in_array( 'apariencia', $T::asked_groups( 'cambia la imagen de cabecera' ), true ), 'T1: su grupo es «apariencia» y entra solo cuando la persona habla de eso' );
check( in_array( $AB, Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'T1: el MCP del sitio la ofrece' );
check( $T::not_applied( new WP_Error( 'digitalisimo_ia_admin_theme_value', 'x', array( 'status' => 400 ) ) ) && ! $T::not_applied( new WP_Error( 'digitalisimo_ia_admin_theme_apply_failed', 'x', array( 'status' => 500 ) ) ), 'T1: un 4xx suyo es «no se aplicó»; un 500, no' );
$def = wp_get_ability( $AB );
check( $def && ! isset( $def->get_input_schema()['properties']['seal'] ) && strlen( $def->get_description() ) < 1250, 'T1: descripción corta y sin la huella en el esquema: ' . ( $def ? strlen( $def->get_description() ) : 0 ) );

/* ---------------- T2: leer, y qué queda de cada lado ---------------- */
$built = WP_Customize_Manager::$built;
$ev    = t_ask( $NAME, array( 'action' => 'get' ), '¿qué puedo cambiar de mi tema?' );
$data  = t_sent()['datos'] ?? array();
$ids   = array_column( $data['opciones']['lista'] ?? array(), 'id' );
check( ! t_card( $ev ) && 'Tema de Prueba' === ( $data['tema']['nombre'] ?? '' ) && 'clásico' === ( $data['tema']['tipo'] ?? '' ), 'T2: get dice el tema y su tipo, sin tarjeta: ' . t_json( $data['tema'] ?? t_of( $ev, 'tool' ) ) );
check( array( 'fondo_color', 'portada_imagen', 'ancho', 'mostrar_fecha', 'pie[texto]', 'ancho_px', 'clave_mapa', 'terco', 'header_image', 'aviso', 'solo_admin' ) === $ids, 'T2: las opciones del tema, sin lo de otras herramientas, lo del constructor ni los tipos propios: ' . t_json( $ids ) );
$row = array_column( $data['opciones']['lista'], null, 'id' );
check( '#ffffff' === $row['fondo_color']['valor'] && 'color' === $row['fondo_color']['tipo'] && 'Colores' === $row['fondo_color']['seccion'] && '«Estrecho»' === $row['ancho']['valor'] && array( 'estrecho' => 'Estrecho', 'amplio' => 'Amplio' ) === $row['ancho']['opciones'] && 'no' === $row['mostrar_fecha']['valor'] && '«Hecho con cariño»' === $row['pie[texto]']['valor'], 'T2: cada opción con su etiqueta, su sección, su tipo y su valor de hoy: ' . t_json( $row['ancho'] ) );
check( '(oculto)' === $row['clave_mapa']['valor'] && false === strpos( t_json( t_sent() ), 'CLAVESECRETA123' ), 'T2: una clave guardada en el tema no llega al modelo' );
check( false !== strpos( $data['reparto']['constructor'] ?? '', 'no está el constructor' ) && false !== strpos( $data['reparto']['otras_herramientas'] ?? '', 'digitalisimo-ia/menus' ) && 2 === count( $data['reparto']['por_aqui'] ?? array() ) && isset( $data['opciones']['solo_en_el_personalizador'] ), 'T2: sin constructor, dice que el aspecto sale del tema y qué va con otras herramientas: ' . t_json( $data['reparto'] ?? null ) );
$m = $GLOBALS['last_manager'] ?? null;
check( $m && 1 === WP_Customize_Manager::$built - $built && array() === array_values( $m->components ) && false === ( $m->args['settings_previewed'] ?? null ), 'T2: el Personalizador se levanta una vez, sin widgets ni menús y sin vista previa' );
check( ! empty( $GLOBALS['global_in_register'] ) && ! isset( $GLOBALS['wp_customize'] ) && ! array_filter( $GLOBALS['hooks']['customize_loaded_components'] ?? array() ), 'T2: el global existe mientras el tema se registra y no se queda puesto; el filtro tampoco' );
eval( 'namespace Elementor; class Plugin {}' );
t_ask( $NAME, array( 'action' => 'get' ) );
check( false !== strpos( t_sent()['datos']['reparto']['constructor'] ?? '', 'colores y tipografías globales' ) && false !== strpos( t_sent()['datos']['reparto']['constructor'], 'no por aquí' ), 'T2: con constructor, dice qué es suyo y que no va por aquí' );
t_ask( $NAME, array( 'action' => 'get', 'part' => 'options' ) );
check( 11 === ( t_sent()['datos']['opciones']['total'] ?? 0 ), 'T2: part options las trae todas' );
t_ask( $NAME, array( 'action' => 'get', 'part' => 'options', 'name' => 'Colores' ) );
check( array( 'fondo_color' ) === array_column( t_sent()['datos']['opciones']['lista'] ?? array(), 'id' ), 'T2: y con name busca por nombre o por sección (un tema puede traer cientos)' );
$ev = t_ask( $NAME, array( 'action' => 'get', 'part' => 'colores' ) );
check( false !== strpos( t_error( $ev ), 'options' ), 'T2: una parte que no existe dice cuáles hay: ' . t_error( $ev ) );

/* ---------------- T3: opciones del tema y su deshacer ---------------- */
$before = $mods();
$built  = WP_Customize_Manager::$built;
$ev     = t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'fondo_color' => '112233', 'ancho' => 'Amplio', 'mostrar_fecha' => true, 'pie[texto]' => 'Gracias por tu visita' ) ), 'cambia el fondo y el ancho' );
$card   = t_card( $ev );
check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'T3: cambiar opciones del tema va a la tarjeta, sin casilla y con deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Voy a cambiar en las opciones de tu tema: «Color de fondo» (en «Colores»): #112233 (antes: #ffffff). «Ancho del contenido» (en «Diseño»): «Amplio» (antes: «Estrecho»). «Mostrar la fecha» (en «Diseño»): sí (antes: no). «Texto del pie» (en «Diseño»): «Gracias por tu visita» (antes: «Hecho con cariño»).' === $card['text'], 'T3: la tarjeta dice cada cambio con su valor de antes: ' . ( $card['text'] ?? '' ) );
check( $before === $mods() && 1 === WP_Customize_Manager::$built - $built, 'T3: antes de «Sí» no cambia nada, y el Personalizador se levantó una sola vez' );
$saved = array();
add_action( 'customize_save_after', function ( $wp ) use ( &$saved ) { $saved[] = get_theme_mod( 'fondo_color' ); } );
$step  = $yes( $ev );
$now   = $mods();
check( 'ok' === ( $step['status'] ?? '' ) && '#112233' === $now['fondo_color'] && 'amplio' === $now['ancho'] && true === $now['mostrar_fecha'] && array( 'texto' => 'Gracias por tu visita', 'otro' => 'se queda' ) === $now['pie'], 'T3: con «Sí» quedan guardadas por el camino del Personalizador: ' . t_json( $step ) );
check( array( '#112233' ) === $saved, 'T3: avisa como al publicar en el Personalizador (los temas rehacen sus estilos)' );
$change = t_sent()['datos']['change_id'] ?? '';
$ev     = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ), 'deshazlo' );
$card   = t_card( $ev );
check( $card && false === $card['undo'] && 0 === strpos( $card['text'], 'Voy a dejar como estaba antes de mi cambio: «Color de fondo» (en «Colores»): vuelve a #ffffff (ahora: #112233).' ), 'T3: la tarjeta de deshacer dice a qué vuelve: ' . ( $card['text'] ?? '' ) );
$yes( $ev );
check( $before === $mods() && ! array_key_exists( 'mostrar_fecha', $mods() ), 'T3: deshacer deja cada valor idéntico, y quita el que no existía: ' . t_json( $mods() ) );
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'ya se deshizo' ), 'T3: no se deshace dos veces' );

/* ---------------- T4: igual al valor de hoy ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'fondo_color' => '#FFFFFF', 'mostrar_fecha' => false ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'ya están así' ) && $before === $mods(), 'T4: lo que ya está así no cambia nada ni saca tarjeta: ' . t_error( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'fondo_color' => '#ffffff', 'ancho' => 'amplio' ) ) );
check( false === strpos( t_card( $ev )['text'] ?? 'Color', 'Color' ), 'T4: en la tarjeta sólo sale lo que de verdad cambia: ' . ( t_card( $ev )['text'] ?? '' ) );

/* ---------------- T5: lo que no vale ---------------- */
$bad = function ( array $set, $needle, $what ) use ( $NAME, $mods, $before ) {
	$ev = t_ask( $NAME, array( 'action' => 'set_options', 'set' => $set ) );
	check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), $needle ) && $before === $mods(), 'T5: ' . $what . ': ' . t_error( $ev ) );
};
$bad( array( 'color_de_botones' => '#000000' ), 'fondo_color («Color de fondo»)', 'un id que el tema no tiene dice los que sí' );
$bad( array( 'fondo_color' => 'azul marino' ), 'hexadecimal', 'un color que no es hexadecimal' );
$bad( array( 'ancho' => 'gigante' ), 'usa estrecho o amplio', 'un valor fuera de la lista dice los válidos' );
$bad( array( 'mostrar_fecha' => 'a veces' ), 'true o false', 'una casilla sólo es sí o no' );
$bad( array( 'ancho_px' => 300 ), 'de 600 en adelante', 'un número fuera de lo que deja el control' );
$bad( array( 'ancho_px' => 2500 ), 'Demasiado ancho para este tema', 'lo que el propio ajuste rechaza sale con su motivo' );
$bad( array( 'clave_mapa' => 'OTRACLAVE' ), 'no pasan por el chat', 'una clave no se escribe por el chat' );
$bad( array( 'pie[texto]' => array( 'a' => 1 ) ), 'un solo valor', 'varios valores juntos no van por aquí' );
$ev = t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'Color de fondo' => '#000' ) ) );
check( false !== strpos( t_card( $ev )['text'] ?? '', '«Color de fondo» (en «Colores»): #000' ), 'T5: una opción también se encuentra por su etiqueta' );
$long = str_repeat( 'Texto largo del pie. ', 250 ) . '<img src="x" onerror="x()">';
$ev   = t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'pie[texto]' => $long ) ) );
check( array( array( '«Texto del pie» (en «Diseño»)', $long ) ) === ( t_card( $ev )['details'] ?? null ), 'T5: un texto que no cabe en la frase va entero a los detalles: ' . t_json( t_card( $ev )['details'] ?? t_error( $ev ) ) );
$GLOBALS['user'] = 2;
$ev = t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'pie[texto]' => 'Hola <script>x()</script>' ) ) );
check( ! t_card( $ev ) && 'denied' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'script' ), 'T5: quien no puede poner código no mete un script en una opción: ' . t_error( $ev ) );
$GLOBALS['user'] = 1;
$ev = t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'ancho' => 'amplio' ), 'tema' => 'otro' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'Sólo admite' ), 'T5: una clave de entrada desconocida se rechaza diciendo las válidas' );

/* ---------------- T6: lo de otras herramientas ---------------- */
$bad( array( 'custom_logo' => 'Fachada del local' ), 'digitalisimo-ia/site-identity', 'el logo va con su herramienta' );
$bad( array( 'nav_menu_locations[principal]' => 3 ), 'digitalisimo-ia/menus', 'los menús van con su herramienta' );
$bad( array( 'sidebars_widgets[lateral]' => array() ), 'digitalisimo-ia/widgets', 'los widgets van con su herramienta' );
$bad( array( 'blogname' => 'Otro nombre' ), 'digitalisimo-ia/site-settings', 'el nombre del sitio va con su herramienta' );
$bad( array( 'elementor_algo' => 'x' ), 'constructor de páginas', 'lo del constructor no se toca por aquí' );
$bad( array( 'custom_css[tema-prueba]' => 'a{}' ), 'set_css', 'el CSS va con su acción' );

/* ---------------- T7: imágenes ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'portada_imagen' => 'fachada del local', 'header_image' => 'banner.png' ) ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], '«Imagen de portada» (en «Diseño»): «fachada.jpg» (antes: ninguna).' ) && false !== strpos( $card['text'], '«Imagen de cabecera» (en «Diseño»): «Banner de temporada» (antes: ninguna).' ), 'T7: la imagen se elige por su título o su archivo: ' . ( $card['text'] ?? t_error( $ev ) ) );
$yes( $ev );
$now = $mods();
check( 'https://sitio.test/wp-content/uploads/2026/01/fachada.jpg' === ( $now['portada_imagen'] ?? '' ) && 'https://sitio.test/wp-content/uploads/2026/01/banner.png' === ( $now['header_image'] ?? '' ) && 61 === ( $now['header_image_data']->attachment_id ?? 0 ) && 1200 === $now['header_image_data']->width, 'T7: queda la dirección de la imagen; la cabecera, con sus datos, por su ajuste del núcleo: ' . t_json( $now ) );
$change = t_sent()['datos']['change_id'] ?? '';
$ev     = t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'portada_imagen' => '', 'header_image' => '' ) ) );
check( false !== strpos( t_card( $ev )['text'] ?? '', '«Imagen de portada» (en «Diseño»): ninguna (antes: «fachada.jpg»)' ), 'T7: "" quita la imagen: ' . ( t_card( $ev )['text'] ?? t_error( $ev ) ) );
$yes( $ev );
check( '' === $mods()['portada_imagen'] && 'remove-header' === $mods()['header_image'] && ! isset( $mods()['header_image_data'] ), 'T7: quitada, la cabecera queda como la deja WordPress' );
$yes( t_ask( $NAME, array( 'action' => 'undo' ) ) );
check( $now == $mods(), 'T7: deshacer regresa las dos imágenes con sus datos' );
$yes( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ) ) );
check( $before === $mods(), 'T7: y deshacer el primero deja el tema como al principio' );
$bad( array( 'portada_imagen' => 'una foto que no existe' ), 'ninguna imagen en tu biblioteca', 'una imagen que no está en la biblioteca' );

/* ---------------- T8: CSS adicional ---------------- */
$built = WP_Customize_Manager::$built;
$ev    = t_ask( $NAME, array( 'action' => 'set_css', 'css' => ".boton {\n  color: red;\n}" ), 'agrega este css' );
$card  = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['ack'] && 'Sí, entiendo que cambia cómo se ve todo mi sitio.' === $card['ack_label'] && true === $card['undo'] && 'Voy a agregar tres líneas al CSS adicional de tu sitio (hoy no tiene).' === $card['text'], 'T8: agregar CSS es un cambio importante con casilla: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( array( array( 'El CSS que se agrega', ".boton {\n  color: red;\n}" ) ) === $card['details'] && null === $css(), 'T8: el CSS va en los detalles y nada cambia antes de «Sí»: ' . t_json( $card['details'] ) );
check( $card && true === $card['ack'] && is_wp_error( t_unchecked( $ev ) ) && null === $css(), 'T8: hubo tarjeta con casilla y SIN marcarla no pasa nada' );
$step = $yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && ".boton {\n  color: red;\n}" === $css() && $built === WP_Customize_Manager::$built, 'T8: con la casilla queda guardado, sin levantar el Personalizador: ' . t_json( $step ) );
$first = t_sent()['datos']['change_id'] ?? '';
$ev    = t_ask( $NAME, array( 'action' => 'set_css', 'mode' => 'append', 'css' => 'h1 { margin: 0 }' ) );
check( 'Voy a agregar una línea al CSS adicional de tu sitio (hoy tiene tres líneas).' === ( t_card( $ev )['text'] ?? '' ), 'T8: agregar dice cuántas líneas hay y cuántas entran: ' . ( t_card( $ev )['text'] ?? '' ) );
$yes( $ev );
check( ".boton {\n  color: red;\n}\n\nh1 { margin: 0 }" === $css(), 'T8: lo agregado va al final, sin tocar lo que había' );
$ev   = t_ask( $NAME, array( 'action' => 'set_css', 'mode' => 'replace', 'css' => 'body { margin: 0 }' ) );
$card = t_card( $ev );
check( $card && 'Voy a reemplazar todo el CSS adicional de tu sitio: hoy tiene cinco líneas y quedarían 1.' === $card['text'] && 'El CSS nuevo' === $card['details'][0][0], 'T8: reemplazar dice cuánto había y cuánto queda: ' . ( $card['text'] ?? '' ) );
$yes( $ev );
check( 'body { margin: 0 }' === $css(), 'T8: reemplazado' );
$ev = t_ask( $NAME, array( 'action' => 'undo' ), 'deshaz lo último' );
check( false !== strpos( t_card( $ev )['text'] ?? '', 'como estaba antes de mi cambio (cinco líneas; hoy tiene una línea)' ), 'T8: la tarjeta de deshacer dice a qué vuelve: ' . ( t_card( $ev )['text'] ?? t_error( $ev ) ) );
$yes( $ev );
check( ".boton {\n  color: red;\n}\n\nh1 { margin: 0 }" === $css(), 'T8: deshacer deja el CSS idéntico' );
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $first ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'alguien volvió a cambiar' ), 'T8: no deshace un cambio viejo si después se cambió otra vez: ' . t_error( $ev ) );
foreach ( array( 'a{} </style><script>alert(1)</script>', 'a{}</STYLE >', 'a{}</style' ) as $evil ) {
	$ev = t_ask( $NAME, array( 'action' => 'set_css', 'css' => $evil ) );
	check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'no es sólo CSS' ), 'T8: el marcado se rechaza como en el Personalizador: ' . $evil );
}
$ev = t_ask( $NAME, array( 'action' => 'set_css', 'css' => '@property --c { syntax: "<color>"; inherits: false; initial-value: red }' ) );
check( (bool) t_card( $ev ), 'T8: un «<» que es CSS de verdad sí pasa' );
$ev = t_ask( $NAME, array( 'action' => 'set_css', 'mode' => 'replace', 'css' => ".boton {\r\n  color: red;\r\n}\n\nh1 { margin: 0 }" ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'ya está así' ), 'T8: el mismo CSS no cambia nada' );
$ev = t_ask( $NAME, array( 'action' => 'set_css', 'mode' => 'pegar', 'css' => 'a{}' ) );
check( false !== strpos( t_error( $ev ), 'append o replace' ), 'T8: un modo que no existe dice los válidos' );
$GLOBALS['css_fail'] = true;
$step = $yes( t_ask( $NAME, array( 'action' => 'set_css', 'css' => 'p{}' ) ) );
check( 'error' === ( $step['status'] ?? '' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'No cambié nada' ) && ! $C::last_change( 1 )['undone'] && 'set_css' === $C::last_change( 1 )['do'] && false === strpos( $css(), 'p{}' ), 'T8: si WordPress no lo guarda, es un «no se hizo» y no queda anotado: ' . t_json( $step ) );
unset( $GLOBALS['css_fail'] );
$GLOBALS['user'] = 2;
$ev = t_ask( $NAME, array( 'action' => 'set_css', 'css' => 'a{}' ) );
check( ! t_card( $ev ) && 'denied' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'CSS' ), 'T8: sin el permiso de CSS de WordPress se niega: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
t_ask( $NAME, array( 'action' => 'get' ) );
check( ! isset( t_sent()['datos']['css'] ) && isset( t_sent()['datos']['opciones'] ), 'T8: y get no le enseña el CSS, pero sí las opciones del tema' );
$GLOBALS['user'] = 3;
$deny = wp_get_ability( $AB )->check_permissions( array( 'action' => 'get' ) );
check( is_wp_error( $deny ) && 'digitalisimo_ia_admin_theme_forbidden' === $deny->get_error_code() && is_wp_error( $C::execute( array( 'action' => 'get' ) ) ), 'T8: quien no administra el aspecto no ve nada' );
$GLOBALS['user'] = 1;
$keep = $css();
wp_get_custom_css_post()->post_content = str_repeat( "a { color: red }\n", 14000 );
$ev   = t_ask( $NAME, array( 'action' => 'set_css', 'mode' => 'replace', 'css' => 'b{}' ) );
$card = t_card( $ev );
check( $card && false === $card['undo'] && 'Sí, entiendo que no se puede deshacer.' === $card['ack_label'] && false !== strpos( $card['final'], 'no se puede deshacer' ), 'T8: si la copia no cabe, se dice y la casilla lo pide: ' . t_json( array( $card['undo'] ?? null, $card['ack_label'] ?? '', $card['final'] ?? '' ) ) );
$last = $C::last_change( 1 )['id'];
$yes( $ev );
check( 'b{}' === $css() && empty( t_sent()['datos']['change_id'] ) && $last === $C::last_change( 1 )['id'], 'T8: se hace sin dejar un deshacer que no existe' );
wp_get_custom_css_post()->post_content = $keep;
t_ask( $NAME, array( 'action' => 'get', 'part' => 'css' ) );
check( 5 === ( t_sent()['datos']['css']['lineas'] ?? 0 ) && $keep === t_sent()['datos']['css']['texto'], 'T8: part css enseña el texto' );

/* ---------------- T9: un tema clásico no tiene lo de bloques ---------------- */
foreach ( array( array( 'action' => 'set_styles', 'set' => array( 'styles.color.background' => '#000' ) ), array( 'action' => 'edit_template', 'name' => 'page', 'content' => '<!-- wp:paragraph /-->' ), array( 'action' => 'reset_template', 'name' => 'page' ), array( 'action' => 'get', 'part' => 'templates' ), array( 'action' => 'get', 'part' => 'styles' ) ) as $in ) {
	$ev = t_ask( $NAME, $in );
	check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'es un tema clásico' ) && false !== strpos( t_error( $ev ), 'set_css' ), 'T9: en un tema clásico ' . $in['action'] . ' dice en llano que no aplica y qué sí: ' . t_error( $ev ) );
}
check( array() === $GLOBALS['rest_calls'], 'T9: y no llama a nada' );

/* ---------------- T10: plantillas y partes ---------------- */
$GLOBALS['block_theme'] = true;
t_ask( $NAME, array( 'action' => 'get' ) );
check( 'de bloques' === t_sent()['datos']['tema']['tipo'] && 3 === count( t_sent()['datos']['reparto']['por_aqui'] ) && array() === t_sent()['datos']['plantillas']['con_cambios'], 'T10: en un tema de bloques, get suma estilos y plantillas' );
t_ask( $NAME, array( 'action' => 'get', 'part' => 'templates' ) );
check( array( 'page', 'index' ) === array_column( t_sent()['datos']['plantillas'], 'name' ) && 'Cabecera' === t_sent()['datos']['partes'][0]['titulo'] && false === t_sent()['datos']['plantillas'][0]['personalizada'], 'T10: part templates dice plantillas y partes: ' . t_json( t_sent()['datos'] ) );
t_ask( $NAME, array( 'action' => 'get', 'part' => 'template', 'name' => 'cabecera' ) );
check( 'part' === t_sent()['datos']['plantilla']['kind'] && '<!-- wp:site-title /-->' === t_sent()['datos']['plantilla']['content'], 'T10: part template enseña el contenido (por título, entre plantillas y partes)' );
$tpl   = function () { return array_map( function ( $p ) { return array( $p->post_type, $p->post_name ?? '', $p->post_title ?? '', $p->post_content ); }, array_values( array_filter( $GLOBALS['posts'], function ( $p ) { return in_array( $p->post_type, array( 'wp_template', 'wp_template_part', 'wp_global_styles' ), true ); } ) ) ); };
$new   = "<!-- wp:template-part {\"slug\":\"header\"} /-->\n<!-- wp:group -->\n<div class=\"wp-block-group\"><!-- wp:post-content /--></div>\n<!-- /wp:group -->";
$ev    = t_ask( $NAME, array( 'action' => 'edit_template', 'kind' => 'template', 'name' => 'Páginas', 'content' => $new ), 'cambia la plantilla de las páginas' );
$card  = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['ack'] && true === $card['undo'] && 'Voy a cambiar el contenido de la plantilla «Páginas» de tu tema: hoy tiene dos bloques de primer nivel y quedaría con dos.' === $card['text'] && $new === $card['details'][0][1], 'T10: editar una plantilla es un cambio importante, con el contenido en los detalles: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && true === $card['ack'] && array() === $tpl() && is_wp_error( t_unchecked( $ev ) ) && array() === $tpl(), 'T10: nada antes de «Sí»; hubo tarjeta con casilla y SIN marcarla tampoco' );
$step = $yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && array( array( 'wp_template', 'page', 'Páginas', $new ) ) === $tpl() && array( 'POST', '/wp/v2/templates/tema-prueba//page' ) === end( $GLOBALS['rest_calls'] ), 'T10: se guarda por la REST de WordPress, como copia del usuario: ' . t_json( $step ) );
$first = t_sent()['datos']['change_id'] ?? '';
$newer = '<!-- wp:post-content /-->';
$yes( t_ask( $NAME, array( 'action' => 'edit_template', 'name' => 'page', 'content' => $newer ) ) );
check( $newer === $tpl()[0][3], 'T10: editar la copia que ya existía la cambia' );
$yes( t_ask( $NAME, array( 'action' => 'undo' ) ) );
check( array( array( 'wp_template', 'page', 'Páginas', $new ) ) === $tpl(), 'T10: deshacer deja el contenido anterior, tal como estaba guardado' );
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $first ) );
check( 'Voy a dejar la plantilla «Páginas» como estaba antes de mi cambio.' === ( t_card( $ev )['text'] ?? '' ), 'T10: la tarjeta de deshacer: ' . ( t_card( $ev )['text'] ?? t_error( $ev ) ) );
$yes( $ev );
check( array() === $tpl() && array( 'DELETE', '/wp/v2/templates/tema-prueba//page' ) === end( $GLOBALS['rest_calls'] ), 'T10: deshacer la primera edición quita la copia: el tema vuelve a mandar' );
foreach ( array( array( '<!-- wp:group --><div></div>', 'no cierran bien' ), array( '<!-- wp:group --><div></div><!-- /wp:columns -->', 'no cierran bien' ), array( '<p>Hola</p>', 'no hay ninguno' ), array( '<!-- wp:image {"id":} /-->', 'mal escritos' ), array( '   ', 'Falta el contenido' ) ) as $case ) {
	$ev = t_ask( $NAME, array( 'action' => 'edit_template', 'name' => 'page', 'content' => $case[0] ) );
	check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), $case[1] ) && array() === $tpl(), 'T10: un contenido que no sirve de plantilla se rechaza (' . $case[1] . '): ' . t_error( $ev ) );
}
$ev = t_ask( $NAME, array( 'action' => 'edit_template', 'name' => 'page', 'content' => $GLOBALS['theme_files']['wp_template']['page'][1] ) );
check( false !== strpos( t_error( $ev ), 'ya tiene ese contenido' ), 'T10: el mismo contenido no cambia nada' );
$ev = t_ask( $NAME, array( 'action' => 'edit_template', 'name' => 'contacto', 'content' => $newer ) );
check( false !== strpos( t_error( $ev ), 'No encontré' ), 'T10: una plantilla que no existe: ' . t_error( $ev ) );
$GLOBALS['user'] = 2;
$ev = t_ask( $NAME, array( 'action' => 'edit_template', 'name' => 'page', 'content' => '<!-- wp:html --><script>x()</script><!-- /wp:html -->' ) );
check( ! t_card( $ev ) && 'denied' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'script' ), 'T10: quien no puede poner código no mete un script: ' . t_error( $ev ) );
$GLOBALS['user'] = 1;
$ev = t_ask( $NAME, array( 'action' => 'reset_template', 'name' => 'page' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'ya está como la trae tu tema' ), 'T10: restablecer lo que no tiene cambios no hace nada: ' . t_error( $ev ) );
$yes( t_ask( $NAME, array( 'action' => 'edit_template', 'kind' => 'part', 'name' => 'header', 'content' => '<!-- wp:site-logo /-->' ) ) );
check( array( array( 'wp_template_part', 'header', 'Cabecera', '<!-- wp:site-logo /-->' ) ) === $tpl() && array( 'POST', '/wp/v2/template-parts/tema-prueba//header' ) === end( $GLOBALS['rest_calls'] ), 'T10: una parte de plantilla va por su propia ruta' );
$copy = $tpl();
$ev   = t_ask( $NAME, array( 'action' => 'reset_template', 'kind' => 'parte', 'name' => 'Cabecera' ), 'restablece la cabecera' );
$card = t_card( $ev );
check( $card && true === $card['ack'] && true === $card['undo'] && 'Voy a quitar los cambios hechos a la parte de plantilla «Cabecera»: vuelve a quedar como la trae tu tema.' === $card['text'] && 'Sí, entiendo que se quitan sus cambios.' === $card['ack_label'], 'T10: restablecer es un cambio importante: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
$step = $yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && array() === $tpl(), 'T10: restablecer borra la copia del usuario' );
$yes( t_ask( $NAME, array( 'action' => 'undo' ) ) );
check( $copy === $tpl(), 'T10: deshacer vuelve a poner los cambios que tenía' );
$GLOBALS['rest_fail'] = true;
$step = $yes( t_ask( $NAME, array( 'action' => 'reset_template', 'kind' => 'part', 'name' => 'header' ) ) );
check( 'error' === ( $step['status'] ?? '' ) && $copy === $tpl() && false !== strpos( (string) ( $step['detail'] ?? '' ), 'No cambié nada' ), 'T10: si WordPress no deja, es un «no se hizo»: ' . t_json( $step ) );
unset( $GLOBALS['rest_fail'] );
$GLOBALS['posts'][900] = new WP_Post( array( 'ID' => 900, 'post_type' => 'wp_template', 'post_status' => 'publish', 'post_name' => 'promo', 'post_title' => 'Promoción', 'post_content' => '<!-- wp:paragraph /-->', 'post_modified_gmt' => '2026-01-03 00:00:00' ) );
$ev = t_ask( $NAME, array( 'action' => 'reset_template', 'name' => 'promo' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'se creó en el editor del sitio' ), 'T10: una plantilla creada en el editor no se borra por aquí: ' . t_error( $ev ) );
unset( $GLOBALS['posts'][900] );
$yes( t_ask( $NAME, array( 'action' => 'reset_template', 'kind' => 'part', 'name' => 'header' ) ) );

/* ---------------- T11: estilos globales ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'set_styles', 'set' => array( 'styles.color.background' => '#112233', 'styles.elements.link.color.text' => 'var:preset|color|primario', 'styles.blocks.core/button.border.radius' => '8px', 'styles.spacing.padding.top' => '2rem' ) ), 'cambia los estilos' );
$card = t_card( $ev );
check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'] && 'Voy a cambiar en los estilos de tu tema: El color de fondo del sitio: #112233 (antes: el de tu tema). El color del texto de los enlaces: «primario» de tu tema (antes: el de tu tema). El redondeo de las esquinas del bloque «button»: 8px (antes: el de tu tema). El espacio interior de arriba del sitio: 2rem (antes: el de tu tema).' === $card['text'], 'T11: cada ruta se dice en llano, con su valor de antes: ' . ( $card['text'] ?? t_error( $ev ) ) );
check( array() === $tpl(), 'T11: antes de «Sí» ni siquiera se crea la entrada de estilos' );
$step  = $yes( $ev );
$saved = json_decode( $tpl()[0][3] ?? '', true );
check( 'ok' === ( $step['status'] ?? '' ) && '#112233' === ( $saved['styles']['color']['background'] ?? '' ) && '8px' === ( $saved['styles']['blocks']['core/button']['border']['radius'] ?? '' ) && true === ( $saved['isGlobalStylesUserThemeJSON'] ?? false ), 'T11: queda en la configuración del usuario, por la REST de WordPress: ' . t_json( $step ) );
$first = t_sent()['datos']['change_id'] ?? '';
$raw   = $tpl()[0][3];
t_ask( $NAME, array( 'action' => 'get', 'part' => 'styles' ) );
check( '#112233' === ( t_sent()['datos']['estilos']['styles.color.background'] ?? '' ) && 4 === t_sent()['datos']['total'], 'T11: part styles los dice por ruta: ' . t_json( t_sent()['datos'] ) );
$ev = t_ask( $NAME, array( 'action' => 'set_styles', 'set' => array( 'styles.color.background' => '#000000', 'styles.color.text' => '#ffffff' ), 'remove' => array( 'styles.elements.link.color.text' ) ) );
check( 'Voy a cambiar en los estilos de tu tema: El color del texto de los enlaces: vuelve a ser el de tu tema (antes: «primario» de tu tema). El color de fondo del sitio: #000000 (antes: #112233). El color del texto del sitio: #ffffff (antes: el de tu tema).' === ( t_card( $ev )['text'] ?? '' ), 'T11: quitar un estilo lo regresa al del tema: ' . ( t_card( $ev )['text'] ?? t_error( $ev ) ) );
$yes( $ev );
$saved = json_decode( $tpl()[0][3], true );
check( ! isset( $saved['styles']['elements'] ) && '#000000' === $saved['styles']['color']['background'] && '2rem' === $saved['styles']['spacing']['padding']['top'], 'T11: lo quitado no deja ramas vacías y lo demás sigue' );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( false !== strpos( t_card( $ev )['text'] ?? '', 'El color del texto de los enlaces: vuelve a «primario» de tu tema (ahora: el de tu tema). El color de fondo del sitio: vuelve a #112233 (ahora: #000000). El color del texto del sitio: vuelve a ser el de tu tema (ahora: #ffffff).' ), 'T11: la tarjeta de deshacer: ' . ( t_card( $ev )['text'] ?? t_error( $ev ) ) );
$yes( $ev );
check( $raw === $tpl()[0][3], 'T11: deshacer deja el JSON idéntico' );
$yes( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $first ) ) );
check( array() === ( json_decode( $tpl()[0][3], true )['styles'] ?? array() ) && true === json_decode( $tpl()[0][3], true )['isGlobalStylesUserThemeJSON'], 'T11: deshacer el primero deja los estilos sin ningún cambio sobre el tema: ' . $tpl()[0][3] );
$styles = function ( array $in, $needle, $what ) use ( $NAME, $tpl ) {
	$was = $tpl();
	$ev  = t_ask( $NAME, array( 'action' => 'set_styles' ) + $in );
	check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), $needle ) && $was === $tpl(), 'T11: ' . $what . ': ' . t_error( $ev ) );
};
$styles( array( 'remove' => array( 'styles.color.text' ) ), 'no hay nada que quitar', 'quitar lo que no se cambió' );
$styles( array( 'set' => array( 'color.background' => '#000' ) ), 'empieza por styles o settings', 'una ruta mal formada' );
$styles( array( 'set' => array( 'styles.inventado.cosa' => 'x' ) ), 'WordPress no reconoce', 'una ruta que WordPress no conoce' );
$styles( array( 'set' => array( 'styles.css' => 'a{}' ) ), 'set_css', 'el CSS no va dentro de los estilos' );
$styles( array( 'set' => array( 'styles.color.text' => 'red</style><script>' ) ), 'no sirve', 'un valor con marcado' );
$styles( array(), 'Falta qué estilo', 'sin nada que cambiar' );
$yes( t_ask( $NAME, array( 'action' => 'set_styles', 'set' => array( 'styles.color.text' => '#333333' ) ) ) );
$styles( array( 'set' => array( 'styles.color.text' => '#333333' ) ), 'ya están así', 'el mismo valor no cambia nada' );
$ev = t_ask( $NAME, array( 'action' => 'set_styles', 'set' => array( 'settings.color.palette' => array( array( 'slug' => 'marca', 'color' => '#aa0000', 'name' => 'Marca' ) ) ) ) );
check( false !== strpos( t_card( $ev )['text'] ?? '', 'La paleta de colores en los ajustes del tema: una lista con un elemento (antes: el de tu tema).' ) && array( array( 'La paleta de colores en los ajustes del tema (1, slug)', 'marca' ), array( 'La paleta de colores en los ajustes del tema (1, color)', '#aa0000' ), array( 'La paleta de colores en los ajustes del tema (1, name)', 'Marca' ) ) === ( t_card( $ev )['details'] ?? null ), 'T11: una lista va entera a los detalles, una fila por hoja: ' . t_json( t_card( $ev ) ?: t_error( $ev ) ) );
$GLOBALS['rest_fail'] = true;
$was  = $tpl();
$step = $yes( t_ask( $NAME, array( 'action' => 'set_styles', 'set' => array( 'styles.color.text' => '#444444' ) ) ) );
check( 'error' === ( $step['status'] ?? '' ) && $was === $tpl() && 'set_styles' === $C::last_change( 1 )['do'] && array( array( 'El color del texto del sitio', null, '#333333' ) ) === $C::last_change( 1 )['said'], 'T11: si WordPress no deja, es un «no se hizo» y no queda anotado: ' . t_json( $step ) );
unset( $GLOBALS['rest_fail'] );
$GLOBALS['block_theme'] = false;

/* ---------------- T12: la tarjeta va sellada ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'ancho' => 'amplio' ) ) );
$conv = Digitalisimo_AI_Assistant_History::get( (int) $ev[0]['id'], 1, true );
$seal = $conv['pending'][0]['card']['server_input']['seal'] ?? '';
check( 64 === strlen( $seal ) && false === strpos( t_json( t_card( $ev ) ), $seal ), 'T12: la tarjeta guarda la huella de lo que mostró' );
set_theme_mod( 'ancho', 'otro' ); // Alguien lo cambió mientras la tarjeta esperaba.
$step = $yes( $ev );
check( 'error' === ( $step['status'] ?? '' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'algo de lo que decía la tarjeta cambió' ) && 'otro' === $mods()['ancho'], 'T12: si algo cambió desde que se mostró, no se escribe: ' . t_json( $step ) );
set_theme_mod( 'ancho', 'estrecho' );
$ev = t_ask( $NAME, array( 'action' => 'set_css', 'css' => 'i{}' ) );
wp_get_custom_css_post()->post_content = 'u{}';
$step = $yes( $ev );
check( 'error' === ( $step['status'] ?? '' ) && 'u{}' === $css(), 'T12: lo que pide casilla también va atado a lo que mostró: ' . t_json( $step ) );
wp_get_custom_css_post()->post_content = $keep;

/* ---------------- T13: fallas al guardar ---------------- */
$before = $mods();
$count  = count( $C::entries() );
$step   = $yes( t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'fondo_color' => '#abcdef', 'terco' => 'hola' ) ) ) );
check( 'unknown' === ( $step['status'] ?? '' ) && $before === $mods() && false !== strpos( (string) ( $step['detail'] ?? '' ), 'quedó como estaba' ) && $count === count( $C::entries() ), 'T13: si una opción no queda guardada, lo ya escrito se regresa y se dice (nunca un «no se aplicó» después de escribir): ' . t_json( $step ) );
$GLOBALS['customizer_roto'] = true;
$ev = t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'ancho' => 'amplio' ) ) );
check( ! t_card( $ev ) && 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'el Personalizador de WordPress no cargó' ) && false !== strpos( t_error( $ev ), 'No cambié nada' ) && $before === $mods(), 'T13: si el Personalizador no carga, se dice en llano y no se toca nada: ' . t_error( $ev ) );
t_ask( $NAME, array( 'action' => 'get' ) );
check( false !== strpos( t_sent()['datos']['opciones']['nota'] ?? '', 'no cargó' ) && isset( t_sent()['datos']['css']['lineas'] ), 'T13: y get sigue diciendo lo demás' );
unset( $GLOBALS['customizer_roto'] );
$GLOBALS['user'] = 2;
$GLOBALS['users'][2]['caps'] = array_diff( $GLOBALS['users'][2]['caps'], array( 'customize' ) );
$ev = t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'ancho' => 'amplio' ) ) );
check( ! t_card( $ev ) && 'denied' === t_status( $ev ), 'T13: sin el permiso de personalizar de WordPress, se niega' );
$GLOBALS['user'] = 1;

/* ---------------- T14: por el MCP externo ---------------- */
$fresh();
$was   = $css();
$first = t_mcp( $AB, array( 'action' => 'set_css', 'css' => 'em{}' ) );
check( Digitalisimo_AI_Confirm::is_pending( $first ) && $was === $css() && false !== strpos( (string) $first['text'], 'Voy a agregar una línea al CSS adicional' ), 'T14: por el MCP, lo importante primero devuelve el aviso y un código, sin hacer nada: ' . t_json( is_wp_error( $first ) ? $first->get_error_message() : $first ) );
$second = t_mcp( $AB, array( 'action' => 'set_css', 'css' => 'em{}', 'confirm_code' => $first['confirm_code'] ?? '' ) );
check( is_array( $second ) && ! empty( $second['ok'] ) && ! empty( $second['change_id'] ) && $was . "\n\nem{}" === $css(), 'T14: con el código, se hace' );
$first = t_mcp( $AB, array( 'action' => 'undo', 'change_id' => $second['change_id'] ?? '' ) );
check( Digitalisimo_AI_Confirm::is_pending( $first ) && $was !== $css(), 'T14: deshacer lo importante también va en dos pasos' );
$undo = t_mcp( $AB, array( 'action' => 'undo', 'change_id' => $second['change_id'] ?? '', 'confirm_code' => is_array( $first ) ? ( $first['confirm_code'] ?? '' ) : '' ) );
check( is_array( $undo ) && ! empty( $undo['ok'] ) && $was === $css(), 'T14: y se deshace por el MCP' );
$fresh();
$plain = t_mcp( $AB, array( 'action' => 'set_options', 'set' => array( 'ancho' => 'amplio' ) ) );
check( is_array( $plain ) && ! empty( $plain['ok'] ) && 'amplio' === $mods()['ancho'], 'T14: lo sencillo, en una sola llamada: ' . t_json( is_wp_error( $plain ) ? $plain->get_error_message() : $plain ) );
$bad = t_mcp( $AB, array( 'action' => 'set_options', 'set' => array( 'ancho' => 'estrecho' ), 'seal' => str_repeat( 'a', 64 ) ) );
check( is_wp_error( $bad ) && 'digitalisimo_ia_admin_theme_changed' === $bad->get_error_code() && 'amplio' === $mods()['ancho'], 'T14: una huella que no corresponde no escribe' );

/* ---------------- T15: no deshace lo que alguien cambió después ---------------- */
set_theme_mod( 'ancho', 'estrecho' );
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $plain['change_id'] ?? '' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'alguien volvió a cambiar' ), 'T15: no deshace si alguien cambió después: ' . t_error( $ev ) );
$again = t_mcp( $AB, array( 'action' => 'set_options', 'set' => array( 'ancho' => 'amplio' ) ) );
$GLOBALS['options']['stylesheet'] = 'otro-tema';
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $again['change_id'] ?? '' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'otro tema activo' ), 'T15: ni con otro tema activo: ' . t_error( $ev ) );
$GLOBALS['options']['stylesheet'] = 'tema-prueba';
$fail = $C::execute( array( 'action' => 'undo', 'change_id' => $again['change_id'] ?? '' ) );
check( is_array( $fail ) && 'estrecho' === $mods()['ancho'], 'T15: con el tema de vuelta, sí' );

/* ---------------- T16: lo que se guarda se ve entero, o no se guarda ---------------- */
$before = $mods();
$ev     = t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'pie[texto]' => 'Hola <b onmouseover="x()">tú</b>' ) ) );
check( false !== strpos( t_card( $ev )['text'] ?? '', '«Hola <b onmouseover="x()">tú</b>»' ), 'T16: un texto corto con marcado sale tal cual en la frase: ' . ( t_card( $ev )['text'] ?? t_error( $ev ) ) );
$ev = t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'pie[texto]' => "  con espacios  \u{200B}" ) ) );
check( "  con espacios  \u{200B}" === ( t_card( $ev )['details'][0][1] ?? null ), 'T16: lo que la frase no enseña tal cual (espacios, invisibles) va entero a los detalles: ' . t_json( t_card( $ev ) ?: t_error( $ev ) ) );
$legal = str_repeat( 'Aviso legal largo. ', 300 ) . '<img src="x" onerror="x()">';
$ev    = t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'aviso' => $legal ) ) );
check( array( array( '«Pie / Aviso legal» (en «Diseño»)', $legal ) ) === ( t_card( $ev )['details'] ?? null ), 'T16: 5 700 caracteres con marcado al final salen ENTEROS, y un nombre con «›» no hace que la tarjeta cambie las filas: ' . t_json( t_card( $ev )['details'] ?? t_error( $ev ) ) );
$ev = t_ask( $NAME, array( 'action' => 'set_styles', 'set' => array( 'styles.typography.textIndent' => str_repeat( '1px ', 30 ) . 'fin' ) ) );
$ev = t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'pie[texto]' => str_repeat( 'a', 20001 ) ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'demasiado largo' ) && $before === $mods(), 'T16: un texto que no cabe se niega antes de la tarjeta: ' . t_error( $ev ) );
$was = $css();
$big = str_repeat( ".caja { color: red }\n", 280 ) . '.fin { background: url(https://otro.test/pixel.gif) }';
$ev  = t_ask( $NAME, array( 'action' => 'set_css', 'css' => $big ) );
check( $big === ( t_card( $ev )['details'][0][1] ?? null ), 'T16: el CSS sale ENTERO en los detalles, también lo del final' );
$ev = t_ask( $NAME, array( 'action' => 'set_css', 'css' => str_repeat( ".caja { color: red }\n", 3100 ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), '60 000 caracteres' ) && false !== strpos( t_error( $ev ), 'en partes' ) && $was === $css(), 'T16: un CSS que no cabe en la tarjeta se niega diciendo el tope: ' . t_error( $ev ) );
$GLOBALS['block_theme'] = true;
$ev = t_ask( $NAME, array( 'action' => 'edit_template', 'name' => 'page', 'content' => str_repeat( "<!-- wp:paragraph -->\n<p>Hola</p>\n<!-- /wp:paragraph -->\n", 1300 ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), '60 000 caracteres' ), 'T16: una plantilla que no cabe en la tarjeta se niega diciendo el tope: ' . t_error( $ev ) );
$was = $tpl();
foreach ( array( array( 'styles.blocks' => array( 'core/paragraph' => array( 'css' => 'color: red; background: url(https://otro.test/x)' ) ) ), array( 'styles.blocks' => array( 'core/paragraph' => array( 'CSS' => 'a{}' ) ) ), array( 'settings.color.palette' => array( array( 'slug' => 'x', 'css' => 'a{}' ) ) ), array( 'styles.blocks.core/paragraph.css' => 'a{}' ) ) as $set ) {
	$ev = t_ask( $NAME, array( 'action' => 'set_styles', 'set' => $set ) );
	check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'set_css' ) && $was === $tpl(), 'T16: el CSS no entra a los estilos en ningún nivel: ' . t_json( $set ) . ' → ' . t_error( $ev ) );
}
$ev = t_ask( $NAME, array( 'action' => 'set_styles', 'set' => array( 'styles.color' => array( 'text' => array( 'x' => 'red</style><script>' ) ) ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'no sirve' ), 'T16: ni marcado dentro de un objeto: ' . t_error( $ev ) );
$grad = 'linear-gradient(135deg, rgb(6, 147, 227) 0%, rgb(155, 81, 224) 100%), url(https://otro.test/fondo-grande.png)';
$ev   = t_ask( $NAME, array( 'action' => 'set_styles', 'set' => array( 'styles.blocks' => array( 'core/paragraph' => array( 'color' => array( 'text' => '#123456', 'gradient' => $grad ) ) ) ) ) );
$card = t_card( $ev );
check( $card && false === strpos( $card['text'], 'varios valores' ) && false !== strpos( $card['text'], 'El color del texto del bloque «paragraph»: #123456 (antes: el de tu tema). El degradado de fondo del bloque «paragraph»: linear-gradient(' ) && array( array( 'El degradado de fondo del bloque «paragraph»', $grad ) ) === $card['details'], 'T16: un objeto se dice hoja por hoja, y lo que no cabe en la frase va entero a los detalles: ' . t_json( $card ?: t_error( $ev ) ) );
$yes( $ev );
$saved = json_decode( $tpl()[0][3], true );
check( '#123456' === ( $saved['styles']['blocks']['core/paragraph']['color']['text'] ?? '' ) && '#333333' === ( $saved['styles']['color']['text'] ?? '' ), 'T16: las hojas se mezclan con lo que ya había, sin reemplazar la rama' );
$yes( t_ask( $NAME, array( 'action' => 'undo' ) ) );

/* ---------------- T17: saneados, copia, permisos y registro ---------------- */
$was = $tpl();
$num = $C::last_change( 1 )['id'];
$GLOBALS['content_filter'] = function ( $c ) { return str_replace( ' onclick="x()"', '', $c ); };
$step = $yes( t_ask( $NAME, array( 'action' => 'edit_template', 'name' => 'page', 'content' => '<!-- wp:html --><p onclick="x()">Hola</p><!-- /wp:html -->' ) ) );
check( 'unknown' === ( $step['status'] ?? '' ) && $was === $tpl() && false !== strpos( (string) ( $step['detail'] ?? '' ), 'tal cual' ) && false !== strpos( (string) $step['detail'], 'quedó como estaba' ) && $num === $C::last_change( 1 )['id'], 'T17: si el sitio cambia la plantilla al guardarla, se quita lo guardado y se dice: ' . t_json( $step ) );
unset( $GLOBALS['content_filter'] );
$yes( t_ask( $NAME, array( 'action' => 'edit_template', 'name' => 'index', 'content' => '<!-- wp:paragraph /-->' ) ) );
$was = $tpl();
$GLOBALS['content_filter'] = function ( $c ) { return str_replace( ' onclick="x()"', '', $c ); };
$step = $yes( t_ask( $NAME, array( 'action' => 'edit_template', 'name' => 'index', 'content' => '<!-- wp:html --><p onclick="x()">Hola</p><!-- /wp:html -->' ) ) );
check( 'unknown' === ( $step['status'] ?? '' ) && $was === $tpl(), 'T17: y si ya tenía copia, vuelve su contenido de antes: ' . t_json( $step ) );
unset( $GLOBALS['content_filter'] );
$yes( t_ask( $NAME, array( 'action' => 'undo' ) ) );
$was = $tpl();
$GLOBALS['styles_filter'] = function ( $st ) { unset( $st['color']['background'] ); return $st; };
$step = $yes( t_ask( $NAME, array( 'action' => 'set_styles', 'set' => array( 'styles.color.background' => 'url(javascript:x)', 'styles.typography.fontSize' => '18px' ) ) ) );
check( 'unknown' === ( $step['status'] ?? '' ) && $was === $tpl() && false !== strpos( (string) ( $step['detail'] ?? '' ), 'quedó como estaba' ), 'T17: un estilo que el sitio tira al guardar no queda a medias: ' . t_json( $step ) );
unset( $GLOBALS['styles_filter'] );
$GLOBALS['block_theme'] = false;
$was = $css();
$num = $C::last_change( 1 )['id'];
$GLOBALS['css_filter'] = function ( $c ) { return str_replace( 'expression(x)', '', $c ); };
$step = $yes( t_ask( $NAME, array( 'action' => 'set_css', 'css' => 'p { width: expression(x) }' ) ) );
check( 'unknown' === ( $step['status'] ?? '' ) && $was === $css() && false !== strpos( (string) ( $step['detail'] ?? '' ), 'tal cual' ) && $num === $C::last_change( 1 )['id'], 'T17: si el sitio cambia el CSS al guardarlo, vuelve el de antes y se dice: ' . t_json( $step ) );
unset( $GLOBALS['css_filter'] );
// La copia para deshacer no se pudo guardar: no se escribe.
$before = $mods();
$GLOBALS['fail_option']['digitalisimo_ai_admin_theme_changes'] = true;
$step = $yes( t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'fondo_color' => '#010203' ) ) ) );
check( 'error' === ( $step['status'] ?? '' ) && $before === $mods() && false !== strpos( (string) ( $step['detail'] ?? '' ), 'copia para deshacer' ), 'T17: sin copia guardada, las opciones no se escriben: ' . t_json( $step ) );
$step = $yes( t_ask( $NAME, array( 'action' => 'set_css', 'css' => 'q{}' ) ) );
check( 'error' === ( $step['status'] ?? '' ) && $was === $css() && false !== strpos( (string) ( $step['detail'] ?? '' ), 'copia para deshacer' ), 'T17: ni el CSS: ' . t_json( $step ) );
$GLOBALS['block_theme'] = true;
$was  = $tpl();
$step = $yes( t_ask( $NAME, array( 'action' => 'edit_template', 'name' => 'page', 'content' => '<!-- wp:paragraph /-->' ) ) );
check( 'error' === ( $step['status'] ?? '' ) && $was === $tpl(), 'T17: ni una plantilla: ' . t_json( $step ) );
$step = $yes( t_ask( $NAME, array( 'action' => 'set_styles', 'set' => array( 'styles.color.background' => '#010203' ) ) ) );
check( 'error' === ( $step['status'] ?? '' ) && $was === $tpl(), 'T17: ni un estilo: ' . t_json( $step ) );
$GLOBALS['block_theme'] = false;
unset( $GLOBALS['fail_option'] );
// El registro lleva sólo la rama que cambió, y deshacer no toca a sus vecinas.
$yes( t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'pie[texto]' => 'Nuevo pie' ) ) ) );
$entry = $C::last_change( 1 );
check( array( 'theme_mod:pie[texto]' ) === array_keys( $entry['before'] ) && false === strpos( t_json( $entry ), 'se queda' ) && 'Hecho con cariño' === $entry['before']['theme_mod:pie[texto]']['value'], 'T17: la copia guarda la rama cambiada, no la opción entera con sus vecinas: ' . t_json( $entry['before'] ) );
$GLOBALS['options']['theme_mods_tema-prueba']['pie']['otro'] = 'cambió después';
$yes( t_ask( $NAME, array( 'action' => 'undo' ) ) );
check( array( 'texto' => 'Hecho con cariño', 'otro' => 'cambió después' ) === $mods()['pie'], 'T17: deshacer regresa su rama y respeta lo que cambió al lado: ' . t_json( $mods()['pie'] ) );
$GLOBALS['options']['theme_mods_tema-prueba']['pie']['otro'] = 'se queda';
// Deshacer exige el permiso propio de cada ajuste.
$yes( t_ask( $NAME, array( 'action' => 'set_options', 'set' => array( 'solo_admin' => 'Cerramos el lunes' ) ) ) );
$change = t_sent()['datos']['change_id'] ?? '';
$GLOBALS['users'][2]['caps'][] = 'customize';
$GLOBALS['user'] = 2;
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ) );
check( '' !== $change && ! t_card( $ev ) && 'denied' === t_status( $ev ) && 'Cerramos el lunes' === $mods()['solo_admin'], 'T17: quien no puede cambiar un ajuste tampoco puede deshacer su cambio: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
t_ask( $NAME, array( 'action' => 'get', 'part' => 'options' ) );
check( ! in_array( 'solo_admin', array_column( t_sent()['datos']['opciones']['lista'] ?? array(), 'id' ), true ), 'T17: ni lo ve entre sus opciones' );
$GLOBALS['user'] = 1;
$yes( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ) ) );
check( ! array_key_exists( 'solo_admin', $mods() ), 'T17: quien sí puede, lo deshace' );

/* ---------------- T18: el CSS, sólo quien puede abrir el Personalizador ---------------- */
// Una editora de un sitio suelto tiene `edit_css` (WordPress lo iguala a `unfiltered_html`) pero no el Personalizador.
$yes( t_ask( $NAME, array( 'action' => 'set_css', 'mode' => 'append', 'css' => '.t18{color:red}' ) ) );
$change = t_sent()['datos']['change_id'] ?? '';
$was    = $css();
$caps   = $GLOBALS['users'][2]['caps'];
$GLOBALS['users'][2]['caps'] = array_merge( array_diff( $caps, array( 'edit_theme_options', 'customize' ) ), array( 'edit_css', 'unfiltered_html' ) );
$GLOBALS['user'] = 2;
foreach ( array( array( 'action' => 'get', 'part' => 'css' ), array( 'action' => 'set_css', 'mode' => 'append', 'css' => 'a{color:red}' ), array( 'action' => 'undo', 'change_id' => $change ) ) as $in ) {
	$ev = t_ask( $NAME, $in );
	check( '' !== $change && ! t_card( $ev ) && 'denied' === t_status( $ev ) && $was === $css(), 'T18: con edit_css pero sin el Personalizador, ' . $in['action'] . ' se niega: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
}
$GLOBALS['user'] = 1;
$GLOBALS['users'][2]['caps'] = $caps;

/* ---------------- T19: un CSS que menciona un correo tapado no es un correo ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'set_css', 'mode' => 'append', 'css' => '/* aviso: a***@b.com */ body{color:red}' ) );
check( (bool) t_card( $ev ), 'T19: el CSS con «a***@b.com» en un comentario pasa: ' . t_error( $ev ) );

echo "Asistente IA, opciones y CSS del tema: $checks comprobaciones correctas.\n";
