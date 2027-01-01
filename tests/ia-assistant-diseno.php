<?php
/**
 * IA Tools · el diseño general del constructor, su código propio, sus fuentes y sus íconos (`digitalisimo-ia/builder-design`,
 * `builder-code` y `builder-assets`; docs/ASSISTANT.md, «El diseño general»). Sin WordPress, con el constructor simulado y el
 * esquema validado como WordPress; con los de verdad y la página pública, tests/playground/ia-elements-diseno.sh.
 *   D1  viajan a pedido, en su grupo, que entra solo cuando la persona habla del tema; `seal` va declarada y el modelo no la ve;
 *   D2  leer: resumen con cuántas páginas usan cada color, por partes y buscando; D3 `set`: la diferencia real en la tarjeta,
 *       filas por su _id, nada de más, y deshacer idéntico byte por byte; D4 lo que no vale se rechaza en código;
 *   D5  CSS: casilla al ponerlo y al regresarlo, y permiso; D6 la tarjeta sellada, y si el sitio no deja guardar, se regresa;
 *   D7  mantenimiento; D8 código propio: qué es, dónde corre, a qué sitios llama, claves, partes y deshacer;
 *   D9  fuentes por su contenido, no por su nombre; D10 un .zip de íconos entrada por entrada; D11 soltar una fuente en el chat;
 *   D15 quien no tiene `unfiltered_html`: ninguna escritura daña lo que ya estaba (se hace entera o se niega antes);
 *   D16 quién usa de verdad un color, una letra o una variable; D17 nada que se meta al CSS sin parecer código; D18 lo que la
 *   tarjeta no puede callar (código largo, páginas que se llaman igual, un cambio a medias);
 *   D19 «Sans» no es «Open Sans», y lo pesado se lee solo; D20 nombres de fuentes con «&», apóstrofo o acentos combinados;
 *   D21 selectores del título; D22 qué hacer con un conjunto de íconos que no sirve;
 *   D12 permisos y dos pasos por el MCP; D13 los estilos del editor nuevo; D14 lo confirmado que alguien pisa con «Actualizar».
 * Falla con 5c80765a: las herramientas no existen. Uso: php tests/ia-assistant-diseno.php
 */
$tool = 'builder-tool';
require __DIR__ . '/ia-assistant-agent/cambios.php';
require __DIR__ . '/ia-assistant-agent/elementor-clasico.php';
require __DIR__ . '/ia-assistant-agent/elementor-widgets.php';
foreach ( array( 'classic-content', 'classic-style', 'users', 'confirm', 'content-secrets', 'content-parts', 'pending-guard', 'page-widgets', 'admin-tool', 'builder-design', 'builder-globals', 'builder-code', 'builder-assets' ) as $part ) {
	$file = $root . 'class-digitalisimo-ai-' . $part . '.php';
	if ( file_exists( $file ) ) require_once $file;
}
if ( ! class_exists( 'Digitalisimo_AI_Builder_Design' ) ) { check( false, 'D0: la herramienta digitalisimo-ia/builder-design no existe' ); exit( 1 ); }

/* ---------------- Lo que falta de WordPress ---------------- */
$GLOBALS['post_types'] = array( 'elementor_snippet', 'elementor_font', 'elementor_icons', 'elementor_library', 'page', 'post' );
function d_def( $name, $fn ) { if ( ! function_exists( $name ) ) { $GLOBALS['d_fn'][ $name ] = $fn; eval( 'function ' . $name . '( ...$a ) { return ( $GLOBALS["d_fn"]["' . $name . '"] )( ...$a ); }' ); } } // phpcs:ignore
d_def( 'post_type_exists', function ( $t ) { return in_array( $t, $GLOBALS['post_types'], true ); } );
d_def( 'metadata_exists', function () { return true; } ); // Como en un sitio real: un filtro contesta que sí.
d_def( 'get_metadata', function ( $t, $id, $k = '', $one = false ) { return get_post_meta( $id, $k, $one ); } );
d_def( 'update_metadata', function ( $t, $id, $k, $v ) { return update_post_meta( $id, $k, $v ); } );
/** Como Elements y WordPress: a quien no tiene `unfiltered_html`, la meta se le limpia al escribirla, aunque la escriba igual. */
foreach ( array( '_elementor_code', '_elementor_page_settings', '_elementor_data' ) as $d_key ) add_filter( 'sanitize_post_meta_' . $d_key, function ( $v ) { return current_user_can( 'unfiltered_html' ) ? $v : map_deep( $v, function ( $x ) { return is_string( $x ) ? str_replace( ' > ', ' &gt; ', wp_kses_post( $x ) ) : $x; } ); } ); // El de verdad escapa también el «>» suelto.
d_def( 'delete_post_meta', function ( $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; } );
d_def( 'delete_metadata', function ( $t, $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; } );
d_def( 'delete_option', function ( $k ) { unset( $GLOBALS['options'][ $k ] ); return true; } );
d_def( 'map_deep', function ( $v, $fn ) { return is_array( $v ) ? array_map( function ( $x ) use ( $fn ) { return map_deep( $x, $fn ); }, $v ) : $fn( $v ); } );
d_def( 'get_post_status', function ( $id ) { $p = get_post( $id ); return $p ? $p->post_status : false; } );
d_def( 'wp_update_post', function ( $a ) { $p = $GLOBALS['posts'][ $a['ID'] ] ?? null; if ( ! $p ) return 0; foreach ( wp_unslash( $a ) as $k => $v ) $p->$k = $v; return $p->ID; } );
d_def( 'wp_trash_post', function ( $id ) { $p = get_post( $id ); if ( $p ) $p->post_status = 'trash'; return $p; } );
d_def( 'wp_untrash_post', function ( $id ) { $p = get_post( $id ); if ( $p ) $p->post_status = 'draft'; return $p; } );
d_def( 'wp_set_object_terms', function () { return array(); } );
d_def( 'wp_basename', function ( $p ) { return basename( $p ); } );
d_def( 'wp_normalize_path', function ( $p ) { return str_replace( '\\', '/', $p ); } );
d_def( 'trailingslashit', function ( $p ) { return rtrim( $p, '/' ) . '/'; } );
d_def( 'wp_upload_dir', function () { return array( 'basedir' => $GLOBALS['d_up'], 'baseurl' => 'https://sitio.test/up' ); } );
d_def( 'get_attached_file', function ( $id ) { return $GLOBALS['meta'][ $id ]['_file'] ?? ''; } );
d_def( 'wp_get_attachment_url', function ( $id ) { return 'https://sitio.test/up/' . basename( $GLOBALS['meta'][ $id ]['_file'] ?? '' ); } );
d_def( 'get_filesystem_method', function () { return 'direct'; } );
d_def( 'remove_filter', function () { return true; } );
d_def( 'is_super_admin', function () { return false; } );
d_def( 'delete_user_meta', function ( $id, $k ) { unset( $GLOBALS['umeta'][ $id ][ $k ] ); return true; } );
d_def( 'update_user_meta', function ( $id, $k, $v ) { $GLOBALS['umeta'][ $id ][ $k ] = $v; return true; } );
d_def( 'get_user_meta', function ( $id, $k, $one = false ) { return $GLOBALS['umeta'][ $id ][ $k ] ?? ''; } );
/** La consulta de cuántas páginas usan algo: sobre las metas simuladas. */
class D_DB extends Fake_DB {
	public $posts = 'wp_posts'; public $postmeta = 'wp_postmeta';
	public function esc_like( $t ) { return $t; }
	public function prepare( $q, ...$a ) {
		if ( false === strpos( $q, 'LIKE' ) ) return parent::prepare( $q, ...$a );
		return array( $q, 1 === count( $a ) && is_array( $a[0] ) ? $a[0] : $a );
	}
	public function get_results( $q ) { return (array) t_uses_rows( $this, $q ); }
	public function get_col( $q ) { return array(); }
}
foreach ( $GLOBALS['users'] as $d_id => $d_who ) if ( in_array( 'manage_options', $d_who['caps'], true ) ) $GLOBALS['users'][ $d_id ]['caps'] = array_merge( $GLOBALS['users'][ $d_id ]['caps'], array( 'unfiltered_html', 'edit_theme_options' ) );

/* ---------------- El kit ---------------- */
$c   = 'digi_fake_control';
$KIT = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Kit' ) );
$GLOBALS['d_kit'] = array(
	'section_colors'    => $c( 'section_colors', 'section', 'global-colors', array( 'label' => 'Colores' ) ),
	'system_colors'     => $c( 'system_colors', 'global-style-repeater', 'global-colors', array( 'label' => 'Colores', 'section' => 'section_colors', 'fields' => array( 'title' => $c( 'title', 'text', '' ), 'color' => $c( 'color', 'color', '' ) ), 'default' => array( array( '_id' => 'primary', 'title' => 'Principal', 'color' => '#6EC1E4' ), array( '_id' => 'text', 'title' => 'Texto', 'color' => '#7A7A7A' ) ) ) ),
	'custom_colors'     => $c( 'custom_colors', 'global-style-repeater', 'global-colors', array( 'section' => 'section_colors', 'fields' => array( 'title' => $c( 'title', 'text', '' ), 'color' => $c( 'color', 'color', '' ) ) ) ),
	'section_type'      => $c( 'section_type', 'section', 'global-typography', array( 'label' => 'Letras' ) ),
	'system_typography' => $c( 'system_typography', 'global-style-repeater', 'global-typography', array( 'section' => 'section_type', 'fields' => array( 'title' => $c( 'title', 'text', '' ), 'typography_typography' => $c( 'typography_typography', 'text', '' ), 'typography_font_family' => $c( 'typography_font_family', 'font', '' ), 'typography_font_weight' => $c( 'typography_font_weight', 'text', '' ) ), 'default' => array( array( '_id' => 'text', 'title' => 'Texto', 'typography_typography' => 'custom', 'typography_font_family' => 'Roboto' ) ) ) ),
	'section_buttons'   => $c( 'section_buttons', 'section', 'theme-style-buttons', array( 'label' => 'Botones' ) ),
	'button_text_color' => $c( 'button_text_color', 'color', 'theme-style-buttons', array( 'label' => 'Color de letra', 'section' => 'section_buttons', 'global' => array( 'active' => true ) ) ),
	'button_padding'    => $c( 'button_padding', 'dimensions', 'theme-style-buttons', array( 'label' => 'Relleno', 'size_units' => array( 'px', 'em' ), 'section' => 'section_buttons', 'is_responsive' => true ) ),
	'section_layout'    => $c( 'section_layout', 'section', 'settings-layout', array( 'label' => 'Diseño' ) ),
	'container_width'   => $c( 'container_width', 'slider', 'settings-layout', array( 'label' => 'Ancho', 'size_units' => array( 'px', '%' ), 'section' => 'section_layout' ) ),
	'active_breakpoints' => $c( 'active_breakpoints', 'select2', 'settings-layout', array( 'multiple' => true, 'options' => array( 'viewport_mobile' => 'Celular', 'viewport_tablet' => 'Tableta', 'viewport_laptop' => 'Portátil' ), 'section' => 'section_layout' ) ),
	'viewport_mobile'   => $c( 'viewport_mobile', 'number', 'settings-layout', array( 'section' => 'section_layout' ) ),
	'viewport_tablet'   => $c( 'viewport_tablet', 'number', 'settings-layout', array( 'section' => 'section_layout' ) ),
	'section_css'       => $c( 'section_css', 'section', 'settings-custom-css', array( 'label' => 'CSS' ) ),
	'custom_css'        => $c( 'custom_css', 'code', 'settings-custom-css', array( 'label' => 'CSS', 'language' => 'css', 'section' => 'section_css' ) ),
	'site_name'         => $c( 'site_name', 'text', 'settings-site-identity' ),
);
class D_Kit extends Digi_PW_Document {
	public function get_controls() { return $GLOBALS['d_kit']; }
	public function get_unique_name() { return 'kit-' . $this->id; }
	public function is_editable_by_current_user() { return true; }
	/** Como el kit: recalcula los puntos de quiebre de antes, y guarda todo lo que le dan. */
	public function save( $data ) {
		++$GLOBALS['d_saves'];
		if ( isset( $GLOBALS['d_on_save'] ) ) { $r = call_user_func( $GLOBALS['d_on_save'], $data, $this->id ); if ( null !== $r ) return $r; }
		$set = $data['settings'];
		if ( $this->id === $GLOBALS['d_kit_id'] ) { $set['viewport_md'] = (int) ( $set['viewport_mobile'] ?? 767 ) + 1; $set['viewport_lg'] = (int) ( $set['viewport_tablet'] ?? 1024 ) + 1; }
		unset( $set['template'] );
		$GLOBALS['meta'][ $this->id ]['_elementor_page_settings'] = $set;
		return true;
	}
}
$GLOBALS['d_saves'] = 0;
$GLOBALS['d_kit_id'] = $KIT;
class D_Docs extends Digi_PW_Documents { public function get( $id, $from_cache = true ) { return new D_Kit( $id ); } }
class D_Kits { public function get_active_id() { return $GLOBALS['d_kit_id']; } }
class D_Controls { public function delete_stack( $x ) {} }
$pl = \Elementor\Plugin::$instance;
$pl->documents = new D_Docs();
@$pl->kits_manager = new D_Kits(); // phpcs:ignore
@$pl->controls_manager = new D_Controls(); // phpcs:ignore
$GLOBALS['meta'][ $KIT ]['_elementor_page_settings'] = array( 'button_text_color' => '#ffffff', 'custom_colors' => array( array( '_id' => 'verde01', 'title' => 'Verde marca', 'color' => '#0A7A3B' ) ) );
foreach ( array( 'Inicio', 'Contacto' ) as $t ) { $id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $t ) ); $GLOBALS['meta'][ $id ] = array( '_elementor_edit_mode' => 'builder', '_elementor_data' => '[{"id":"a","settings":{"__globals__":{"title_color":"globals\/colors?id=verde01"},"f":"Marca"}}]' ); }
$PAGE = $id;
Digitalisimo_AI_Assistant_Ability::register();
Digitalisimo_AI_Builder_Globals::hooks();
foreach ( Digitalisimo_AI_Assistant_Ability::BUILDER_TOOLS as $class ) $class::hooks();
$GLOBALS['wpdb'] = new D_DB();
$with = function ( callable $fn ) { return $fn(); };
$D = 'Digitalisimo_AI_Builder_Design'; $K = 'Digitalisimo_AI_Builder_Code'; $A = 'Digitalisimo_AI_Builder_Assets';
$dn = 'digitalisimo-ia-builder-design'; $kn = 'digitalisimo-ia-builder-code'; $an = 'digitalisimo-ia-builder-assets';
$kit  = function () use ( $KIT ) { return serialize( $GLOBALS['meta'][ $KIT ]['_elementor_page_settings'] ?? null ); };
$code = function ( $r ) { return is_wp_error( $r ) ? $r->get_error_code() : ''; };
$msg  = function ( $r ) { return is_wp_error( $r ) ? $r->get_error_message() : t_json( $r ); };
$stat = function ( $r ) { return is_wp_error( $r ) ? (int) ( $r->get_error_data()['status'] ?? 0 ) : 0; };
$run  = function ( $name, array $in ) { return wp_get_ability( $name )->execute( $in ); };
/** Por el chat: la tarjeta, que todavía no se escribió nada, el sí y lo que quedó. */
$chat = function ( $name, array $in, callable $read ) use ( $with ) {
	return $with( function () use ( $name, $in, $read ) {
		$was  = $read();
		$ev   = t_ask( $name, $in );
		$card = t_card( $ev );
		check( ! $card || $was === $read(), 'nada se escribe antes del sí: ' . t_json( $in ) );
		return array( $card, $card ? t_yes( $ev ) : null, $card ? null : array_slice( $ev, 0, 8 ) );
	} );
};

/* ---------------- D1 ---------------- */
$T   = 'Digitalisimo_AI_Assistant_Tools';
$cat = $T::catalog();
$off = $T::offered( $cat, false );
check( isset( $cat['digitalisimo-ia/builder-design'], $cat['digitalisimo-ia/builder-code'], $cat['digitalisimo-ia/builder-assets'] ) && ! isset( $off['digitalisimo-ia/builder-design'] ), 'D1: están en el catálogo y no viajan siempre' );
foreach ( array( 'cambia los colores globales', 'pon la tipografía Lato en todo el sitio', 'agrega el pixel de mi campaña', 'sube esta fuente', 'pon el sitio en mantenimiento' ) as $says ) check( preg_match( $T::GROUPS['estilo']['ask'], $says ), 'D1: entra solo con «' . $says . '»' );
foreach ( array( 'crea una entrada de blog', '¿cuántos pedidos tengo?' ) as $says ) check( ! preg_match( $T::GROUPS['estilo']['ask'], $says ), 'D1: no con «' . $says . '»' );
foreach ( array( $D, $K, $A ) as $class ) {
	$def = $class::definition();
	list( $schema ) = Digitalisimo_AI_Confirm::for_chat( $class::NAME, $def['input_schema'], $def['description'] );
	check( isset( $def['input_schema']['properties']['seal'] ) && false === $def['input_schema']['additionalProperties'] && ! isset( $schema['properties']['seal'] ), 'D1: ' . $class::NAME . ': esquema cerrado, con seal declarada y escondida al modelo' );
	foreach ( array_merge( ...array_values( $class::KEYS ) ) as $key ) check( isset( $def['input_schema']['properties'][ $key ] ), 'D1: ' . $class::NAME . ': ' . $key . ' está en el esquema' );
	check( ! array_intersect( $class::ACTIONS, array( 'list', 'get', 'read', 'search', 'status', 'log', 'changes', 'label' ) ), 'D1: ninguna acción que cambia algo se llama como una lectura de la bitácora del MCP' );
	check( in_array( 'digitalisimo_ia_builder_', $T::NOT_APPLIED_PREFIXES, true ) && 0 === strpos( $class::ERR, 'digitalisimo_ia_builder_' ), 'D1: sus errores dicen que no se hizo nada' );
}

/* ---------------- D2 ---------------- */
$g = $with( function () use ( $run ) { return $run( 'digitalisimo-ia/builder-design', array( 'action' => 'get' ) ); } );
check( 3 === count( $g['colores'] ) && array( 2 ) === array_values( array_filter( array_column( $g['colores'], 'paginas' ) ) ) && 'off' === $g['mantenimiento']['mode'] && isset( $g['pestanas']['theme-style-buttons'] ) && ! isset( $g['pestanas']['settings-site-identity'] ), 'D2: el resumen: ' . t_json( $g ) );
$g = $run( 'digitalisimo-ia/builder-design', array( 'action' => 'get', 'tab' => 'theme-style-buttons' ) );
check( 'button_text_color' === $g['controles'][0]['key'] && '#ffffff' === $g['controles'][0]['value'], 'D2: por pestaña, con sus valores: ' . t_json( $g ) );
$g = $run( 'digitalisimo-ia/builder-design', array( 'action' => 'get', 'search' => 'botones' ) );
check( 2 === $g['total'], 'D2: y buscando: ' . t_json( $g ) );

/* ---------------- D3 ---------------- */
$was = $kit();
foreach ( array(
	'un color, por su fila' => array( array( 'custom_colors' => array( array( '_id' => 'verde01', 'color' => '#0B5E2C' ) ) ), '/el color «Verde marca»: de #0A7A3B a #0B5E2C \(lo usan dos páginas o plantillas \(«Inicio» y «Contacto»\)\)/u', false ),
	'uno del sistema que nunca se guardó' => array( array( 'system_colors' => array( array( '_id' => 'primary', 'color' => '#111111' ) ) ), '/«Principal»: de #6EC1E4 a #111111 .*de fábrica/u', false ),
	'uno nuevo' => array( array( 'custom_colors' => array( array( 'title' => 'Naranja', 'color' => '#FF6600' ) ) ), '/se agrega el color «Naranja»/u', false ),
	'quitar uno en uso' => array( array( 'custom_colors' => array( array( '_id' => 'verde01', '_remove' => true ) ) ), '/ahí se quedaría sin él/u', true ),
	'una letra' => array( array( 'system_typography' => array( array( '_id' => 'text', 'typography_font_family' => 'Lato' ) ) ), '/letra de Roboto a Lato/u', false ),
	'botones por pantalla' => array( array( 'button_padding_mobile' => array( 'top' => 8, 'right' => 8, 'bottom' => 8, 'left' => 8 ), 'button_text_color' => null ), '/Relleno de Botones \(celular\).*Color de letra de Botones/u', false ),
	'un color que sigue al global' => array( array( '__globals__' => array( 'button_text_color' => 'globals/colors?id=verde01' ) ), '/sigue al global «Verde marca»/u', false ),
	'puntos de quiebre' => array( array( 'viewport_mobile' => 700 ), '/Hasta qué ancho es celular/u', false ),
) as $what => $case ) {
	list( $card, $done, $sent ) = $chat( $dn, array( 'action' => 'set', 'settings' => $case[0] ), $kit );
	check( $card && preg_match( $case[1], $card['text'] ) && $case[2] === ! empty( $card['ack'] ) && false !== strpos( $card['text'], 'todo tu sitio' ), "D3: $what: la tarjeta: " . t_json( $card ?? $sent ) );
	check( 'ok' === ( $done['status'] ?? '' ) && $was !== $kit(), "D3: $what: hecho: " . t_json( $done ) );
	$now = $GLOBALS['meta'][ $KIT ]['_elementor_page_settings'];
	check( ! array_diff( array_keys( $now ), array_keys( unserialize( $was ) ), array_keys( $case[0] ), array( 'viewport_md', 'viewport_lg' ) ), "D3: $what: no se guarda nada que no se pidió (ni valores de fábrica): " . json_encode( array_keys( $now ) ) );
	list( $card, $done, $sent ) = $chat( $dn, array( 'action' => 'undo' ), $kit );
	check( 'ok' === ( $done['status'] ?? '' ) && $was === $kit(), "D3: $what: deshacer deja el kit idéntico: " . t_json( $done ?? $sent ) . "\n" . $was . "\n" . $kit() );
}
$r = $D::execute( array( 'action' => 'set', 'settings' => array( 'button_text_color' => '#ffffff' ) ) );
check( ! empty( $r['sin_cambios'] ) && $was === $kit(), 'D3: lo que ya está así no cambia nada: ' . $msg( $r ) );

// Una página que no tenía ajustes se queda sin ellos, no con unos vacíos.
$GLOBALS['d_kit']['hide_title'] = $c( 'hide_title', 'switcher', 'settings', array( 'label' => 'Ocultar título', 'return_value' => 'yes' ) );
$bare = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Sin ajustes' ) );
$GLOBALS['meta'][ $bare ] = array( '_elementor_edit_mode' => 'builder' );
$r = $D::execute( array( 'action' => 'set', 'post_id' => $bare, 'settings' => array( 'hide_title' => true ) ) );
check( ! is_wp_error( $r ) && array( 'hide_title' => 'yes' ) === $GLOBALS['meta'][ $bare ]['_elementor_page_settings'], 'D3: los ajustes de una página: ' . $msg( $r ) );
$z = $D::execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
check( ! is_wp_error( $z ) && ! array_key_exists( '_elementor_page_settings', $GLOBALS['meta'][ $bare ] ), 'D3: y al deshacer se queda sin ellos, no con unos vacíos: ' . $msg( $z ) );

/* ---------------- D4 ---------------- */
foreach ( array(
	'una clave que no existe'   => array( array( 'settings' => array( 'boton_color' => '#fff' ) ), 'no existe aquí' ),
	'otra clave en la entrada'  => array( array( 'settings' => array( 'viewport_mobile' => 700 ), 'forzar' => 1 ), 'no va en action set' ),
	'el nombre del sitio'       => array( array( 'settings' => array( 'site_name' => 'X' ) ), 'site-settings' ),
	'lo que calcula el kit'     => array( array( 'settings' => array( 'viewport_md' => 3 ) ), 'lo calcula' ),
	'una fila que no existe'    => array( array( 'settings' => array( 'custom_colors' => array( array( '_id' => 'x', 'color' => '#fff' ) ) ) ), 'Verde marca' ),
	'una fila sin _id'          => array( array( 'settings' => array( 'system_colors' => array( array( 'color' => '#fff' ) ) ) ), '_id' ),
	'quitar uno del sistema'    => array( array( 'settings' => array( 'system_colors' => array( array( '_id' => 'primary', '_remove' => true ) ) ) ), 'no se quitan' ),
	'una lista que no es lista' => array( array( 'settings' => array( 'custom_colors' => array( 'verde01' => '#fff' ) ) ), 'lista' ),
	'un color que no lo es'     => array( array( 'settings' => array( 'custom_colors' => array( array( '_id' => 'verde01', 'color' => 'verdecito; } body {' ) ) ) ), 'color' ),
	'quiebres al revés'         => array( array( 'settings' => array( 'viewport_mobile' => 1100 ) ), 'de menor a mayor' ),
	'apagar el celular'         => array( array( 'settings' => array( 'active_breakpoints' => array( 'viewport_tablet' ) ) ), 'no se pueden apagar' ),
	'etiquetas en el CSS'       => array( array( 'settings' => array( 'custom_css' => 'a{}</style><script>x()</script>' ) ), 'builder-code' ),
	'sin nada'                  => array( array(), 'Falta settings' ),
) as $what => $case ) {
	$r = $D::execute( array( 'action' => 'set' ) + $case[0] );
	check( $stat( $r ) >= 400 && $stat( $r ) < 500 && false !== strpos( $msg( $r ), $case[1] ) && $was === $kit(), "D4: $what se rechaza sin escribir y dice por dónde: " . $msg( $r ) );
}

/* ---------------- D5 ---------------- */
$css = '.a > b { color: red; background: url(https://otro.test/x.png) }';
list( $card, $done ) = $chat( $dn, array( 'action' => 'set', 'settings' => array( 'custom_css' => $css ) ), $kit );
check( ! empty( $card['ack'] ) && false !== strpos( $card['final'], 'CSS' ) && false !== strpos( $card['final'], 'otro.test' ) && false !== strpos( t_json( $card['details'] ), '.a > b' ) && 'ok' === $done['status'], 'D5: el CSS lleva casilla, dice qué es, dónde corre, con quién se conecta y se ve entero: ' . t_json( $card ) );
list( $card, $done ) = $chat( $dn, array( 'action' => 'set', 'settings' => array( 'custom_css' => '' ) ), $kit );
$ev = $with( function () use ( $dn ) { return t_ask( $dn, array( 'action' => 'undo' ) ); } );
check( ! empty( t_card( $ev )['ack'] ) && false !== strpos( t_card( $ev )['final'], 'Regresa código' ) && false !== strpos( t_card( $ev )['final'], 'otro.test' ), 'D5: deshacer algo que lo regresa, también: ' . t_json( t_card( $ev ) ) );
$with( function () use ( $ev ) { t_yes( $ev ); } );
$z = $D::execute( array( 'action' => 'undo' ) );
check( $was === $kit(), 'D5: y todo queda como estaba: ' . $msg( $z ) . $kit() );
$one = $run( 'digitalisimo-ia/builder-design', array( 'action' => 'set', 'settings' => array( 'custom_css' => $css ) ) );
check( ! empty( $one['needs_confirmation'] ) && $was === $kit(), 'D5: por el MCP, segundo paso' );
$keep = $GLOBALS['users'][ get_current_user_id() ]['caps'];
$GLOBALS['users'][ get_current_user_id() ]['caps'] = array_values( array_diff( $keep, array( 'unfiltered_html' ) ) );
$r = $D::execute( array( 'action' => 'set', 'settings' => array( 'custom_css' => $css ) ) );
check( 403 === $stat( $r ) && $was === $kit(), 'D5: sin permiso de HTML libre, no: ' . $msg( $r ) );
$GLOBALS['users'][ get_current_user_id() ]['caps'] = $keep;

/* ---------------- D6 ---------------- */
$ev = $with( function () use ( $dn ) { return t_ask( $dn, array( 'action' => 'set', 'settings' => array( 'viewport_mobile' => 700 ) ) ); } );
$GLOBALS['meta'][ $KIT ]['_elementor_page_settings']['button_text_color'] = '#000000';
$mid  = $kit();
$step = $with( function () use ( $ev ) { return t_yes( $ev ); } );
check( 'ok' !== ( $step['status'] ?? '' ) && $mid === $kit(), 'D6: si el diseño cambió entre la tarjeta y el sí, no se escribe: ' . t_json( $step ) );
$GLOBALS['meta'][ $KIT ]['_elementor_page_settings'] = unserialize( $was );
$GLOBALS['d_on_save'] = function ( $data, $id ) { throw new RuntimeException( 'otro complemento falló' ); };
$r = $D::execute( array( 'action' => 'set', 'settings' => array( 'viewport_mobile' => 700 ) ) );
check( ! is_wp_error( $r ) && 700 === $GLOBALS['meta'][ $KIT ]['_elementor_page_settings']['viewport_mobile'], 'D6: si otro complemento falla al guardar, los ajustes quedan igual (no dependen de él): ' . $msg( $r ) );
$D::execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' ) );
unset( $GLOBALS['d_on_save'] );
check( $was === $kit(), 'D6: y se deshacen' );
$GLOBALS['d_on_save'] = function ( $data, $id ) { $GLOBALS['meta'][ $id ]['_elementor_page_settings'] = $data['settings'] + array( 'colado' => 1 ); return true; };
$r = $D::execute( array( 'action' => 'set', 'settings' => array( 'viewport_mobile' => 700 ) ) );
unset( $GLOBALS['d_on_save'] );
check( ! isset( $GLOBALS['meta'][ $KIT ]['_elementor_page_settings']['colado'] ), 'D6: lo que alguien cuele al guardar no se queda' );
$D::execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' ) );
$log = array_column( $D::entries(), 'id' );
check( count( $log ) > 5 && count( $log ) === count( array_unique( $log ) ) && $was === $kit(), 'D6: cada cambio quedó anotado, con su propio identificador' );

/* ---------------- D7 ---------------- */
$tpl = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Volvemos pronto' ) );
$GLOBALS['meta'][ $tpl ]['_elementor_template_type'] = 'page';
$opt = function () { return serialize( array_filter( $GLOBALS['options'], function ( $k ) { return 0 === strpos( $k, 'elementor_maintenance' ); }, ARRAY_FILTER_USE_KEY ) ); };
$old = $opt();
$r   = $D::execute( array( 'action' => 'maintenance', 'mode' => 'maintenance' ) );
check( 400 === $stat( $r ) && false !== strpos( $msg( $r ), 'Volvemos pronto' ), 'D7: sin plantilla, dice cuáles hay: ' . $msg( $r ) );
$r   = $D::execute( array( 'action' => 'maintenance', 'mode' => 'coming_soon', 'template' => $tpl, 'roles' => array( 'nadie' ) ) );
check( 400 === $stat( $r ), 'D7: un rol que no existe, no: ' . $msg( $r ) );
list( $card, $done ) = $chat( $dn, array( 'action' => 'maintenance', 'mode' => 'maintenance', 'template' => $tpl ), $opt );
check( ! empty( $card['ack'] ) && false !== strpos( $card['text'], 'tus visitantes verán la plantilla «Volvemos pronto»' ) && 'ok' === $done['status'] && 'maintenance' === $GLOBALS['options']['elementor_maintenance_mode_mode'], 'D7: encenderla pide casilla: ' . t_json( $card ) );
list( $card, $done ) = $chat( $dn, array( 'action' => 'undo' ), $opt );
check( empty( $card['ack'] ) && 'ok' === $done['status'] && $old === $opt(), 'D7: apagarla al deshacer no la pide, y queda idéntico: ' . t_json( $card ) . $opt() );

/* ---------------- D8 ---------------- */
$js    = "<script>fetch('https://medidor.test/v');</script>";
$codes = function () { $out = array(); foreach ( $GLOBALS['posts'] as $p ) if ( 'elementor_snippet' === $p->post_type && 'trash' !== $p->post_status ) $out[] = array( $p->ID, $p->post_title, $p->post_status, array_intersect_key( $GLOBALS['meta'][ $p->ID ] ?? array(), array_flip( Digitalisimo_AI_Builder_Code::METAS ) ) ); return serialize( $out ); };
$old   = $codes();
list( $card, $done, $sent ) = $chat( $kn, array( 'action' => 'create', 'title' => 'Pixel', 'code' => $js, 'on' => true ), $codes );
check( ! empty( $card['ack'] ) && false !== strpos( $card['final'], 'un programa (JavaScript)' ) && false !== strpos( $card['final'], 'en todo el sitio' ) && false !== strpos( $card['final'], 'antes de que se vea' ) && false !== strpos( $card['final'], 'medidor.test' ) && false !== strpos( t_json( $card['details'] ), 'fetch(' ), 'D8: la tarjeta dice qué es, dónde corre y a dónde se conecta: ' . t_json( $card ?? $sent ) );
$data = json_decode( $done['detail'] ?? '', true );
$cid  = (int) ( $data['id'] ?? 0 );
check( 'ok' === $done['status'] && 'publish' === get_post( $cid )->post_status && $js === $GLOBALS['meta'][ $cid ]['_elementor_code'] && array( 'include/general' ) === $GLOBALS['meta'][ $cid ]['_elementor_conditions'], 'D8: queda encendido: ' . t_json( $done ) );
foreach ( array(
	'una parte' => array( array( 'action' => 'update', 'find' => 'medidor.test/v', 'with' => 'medidor.test/w' ), true, '/cambia el código/' ),
	'en una página' => array( array( 'action' => 'update', 'where' => array( $PAGE ) ), true, '/sólo en «Contacto» \(hoy, en todo el sitio\)/' ),
	'el lugar y el orden' => array( array( 'action' => 'update', 'location' => 'body_end', 'priority' => 3, 'jquery' => true ), true, '/al final de la página .*orden pasa de 1 a 3.*jQuery/' ),
	'apagarlo' => array( array( 'action' => 'switch', 'on' => false ), false, '/deja de correr/' ),
	'quitarlo' => array( array( 'action' => 'delete' ), false, '/papelera/' ),
) as $what => $case ) {
	$mid = $codes();
	list( $card, $done, $sent ) = $chat( $kn, $case[0] + array( 'id' => $cid ), $codes );
	check( $card && $case[1] === ! empty( $card['ack'] ) && preg_match( $case[2] . 'u', $card['text'] ), "D8: $what: la tarjeta: " . t_json( $card ?? $sent ) );
	check( 'ok' === ( $done['status'] ?? '' ) && $mid !== $codes(), "D8: $what: hecho: " . t_json( $done ) );
	list( $card, $done, $sent ) = $chat( $kn, array( 'action' => 'undo' ), $codes );
	check( ! empty( $card['ack'] ) && 'ok' === ( $done['status'] ?? '' ) && $mid === $codes(), "D8: $what: deshacer pide casilla (vuelve a correr) y deja todo idéntico: " . t_json( $card ?? $sent ) . $codes() );
}
$mid = $codes();
foreach ( array( 'sin etiquetas' => array( 'code' => 'alert(1)' ), 'PHP' => array( 'code' => '<?php x(); ?>' ), 'sin cerrar' => array( 'code' => '<script>x()' ), 'code y find' => array( 'code' => '<b>a</b>', 'find' => 'x' ), 'find que no está' => array( 'find' => 'zzz' ), 'lugar' => array( 'location' => 'pie' ), 'orden' => array( 'priority' => 99 ), 'página' => array( 'where' => array( 99999 ) ), 'vacío' => array( 'find' => $js, 'with' => '' ), 'clave' => array( 'prioridad' => 1 ) ) as $what => $in ) {
	$r = $K::execute( $in + array( 'action' => 'update', 'id' => $cid ) );
	check( $stat( $r ) >= 400 && $stat( $r ) < 500 && $mid === $codes(), "D8: $what: se rechaza sin escribir: " . $msg( $r ) );
}
// Una clave dentro del código: tapada en todas partes, fuera del registro y, si se cambia, sin deshacer (dicho antes).
$key = "<script>init({'api_key':'sk_live_abcdefghijklmnop123456'});</script>";
$GLOBALS['meta'][ $cid ]['_elementor_code'] = $key;
$g   = $run( 'digitalisimo-ia/builder-code', array( 'action' => 'get', 'id' => $cid ) );
check( false === strpos( t_json( $g ), 'sk_live' ) && false !== strpos( t_json( $g ), 'clave oculta' ), 'D8: una clave sale tapada: ' . t_json( $g ) );
$r   = $K::execute( array( 'action' => 'update', 'id' => $cid, 'title' => 'Pixel 2' ) );
check( ! is_wp_error( $r ) && '' !== $r['change_id'] && false === strpos( serialize( $GLOBALS['options'][ $K::CHANGES ] ), 'sk_live' ), 'D8: no va al registro' );
$r   = $K::execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
check( ! is_wp_error( $r ) && $key === $GLOBALS['meta'][ $cid ]['_elementor_code'] && 'Pixel' === get_post( $cid )->post_title, 'D8: y lo demás sí se deshace: ' . $msg( $r ) );
$card = $with( function () use ( $K, $cid ) { return $K::card( array( 'action' => 'update', 'id' => $cid, 'code' => '<script>otro()</script>' ) ); } );
check( ! $card['undo'] && false !== strpos( $card['text'], 'no se puede deshacer' ), 'D8: cambiar un código con clave dice antes que no se deshace: ' . $card['text'] );
$r = $K::execute( array( 'action' => 'update', 'id' => $cid, 'code' => str_replace( 'sk_live_abcdefghijklmnop123456', Digitalisimo_AI_Content_Secrets::MASK, $key ) ) );
$r = is_wp_error( $r ) ? $r : $run( 'digitalisimo-ia/builder-code', array( 'action' => 'update', 'id' => $cid, 'code' => str_replace( 'sk_live_abcdefghijklmnop123456', Digitalisimo_AI_Content_Secrets::MASK, $key ) ) );
check( is_wp_error( $r ), 'D8: lo tapado no se guarda encima de la clave' );

/* ---------------- D9 ---------------- */
$GLOBALS['d_up'] = sys_get_temp_dir() . '/digi-diseno-' . getmypid();
@mkdir( $GLOBALS['d_up'] );
$GLOBALS['d_up'] = realpath( $GLOBALS['d_up'] );
$font = function ( $ext ) {
	$t = array( 'cmap' => 40, 'head' => 56, 'hhea' => 36, 'maxp' => 32 );
	$at = 'ttf' === $ext ? 12 + 16 * 4 : 44 + 20 * 4; $dir = ''; $body = '';
	foreach ( $t as $tag => $n ) { $dir .= 'ttf' === $ext ? $tag . pack( 'NNN', 0, $at, $n ) : $tag . pack( 'NNNN', $at, $n, $n, 0 ); $at += $n; $body .= str_repeat( "\0", $n ); }
	return 'ttf' === $ext ? "\0\1\0\0" . pack( 'nnnn', 4, 64, 2, 0 ) . $dir . $body : 'wOFF' . "\0\1\0\0" . pack( 'Nnn', $at, 4, 0 ) . pack( 'N', 9 ) . pack( 'nn', 1, 0 ) . str_repeat( "\0", 20 ) . $dir . $body;
};
$file = function ( $name, $body, $dir = '' ) { $path = ( $dir ?: $GLOBALS['d_up'] ) . '/' . $name; file_put_contents( $path, $body ); $id = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => pathinfo( $name, PATHINFO_FILENAME ) ) ); $GLOBALS['meta'][ $id ]['_file'] = $path; return $id; };
$P = array( $A, 'font_problem' );
check( '' === $P( $font( 'woff' ), strlen( $font( 'woff' ) ), 'woff' ) && '' === $P( $font( 'ttf' ), strlen( $font( 'ttf' ) ), 'ttf' ), 'D9: una fuente de verdad pasa' );
foreach ( array( 'cortada' => substr( $font( 'woff' ), 0, -4 ), 'con otra cosa' => '<?php system(1); ?>' . str_repeat( 'x', 90 ), 'una imagen' => 'GIF89a' . str_repeat( 'x', 90 ), 'con algo pegado al final' => $font( 'woff' ) . '<?php ?>', 'una .ttf disfrazada' => $font( 'ttf' ) ) as $what => $body ) check( '' !== $P( $body, strlen( $body ), 'woff' ), "D9: $what, no" );
$ok   = $file( 'Marca-Regular.woff', $font( 'woff' ) );
$fake = $file( 'Falsa.woff', '<?php echo 1; ?>' . str_repeat( 'x', 90 ) );
$out  = $file( 'digi-fuera-' . getmypid() . '.woff', $font( 'woff' ), sys_get_temp_dir() );
foreach ( array( 'falsa' => array( array( 'file' => $fake ) ), 'fuera de la carpeta' => array( array( 'file' => $out ) ), 'una dirección' => array( array( 'file' => 'https://169.254.169.254/x.woff' ) ), 'un envoltorio' => array( array( 'file' => 'phar://x.woff' ) ), 'un grosor raro' => array( array( 'file' => $ok, 'weight' => 450 ) ), 'otra clave' => array( array( 'file' => $ok, 'url' => 'x' ) ), 'repetida' => array( array( 'file' => $ok ), array( 'file' => $ok ) ), 'nada' => array() ) as $what => $files ) {
	$n = count( $GLOBALS['posts'] );
	$r = $A::execute( array( 'action' => 'add_font', 'family' => 'Marca', 'files' => $files ) );
	check( $stat( $r ) >= 400 && $stat( $r ) < 500 && $n === count( $GLOBALS['posts'] ), "D9: $what se rechaza sin crear nada: " . $msg( $r ) );
}
foreach ( array( "Marca'; } body {", '', '<b>', str_repeat( 'a', 80 ) ) as $family ) check( 400 === $stat( $A::execute( array( 'action' => 'add_font', 'family' => $family, 'files' => array( array( 'file' => $ok ) ) ) ) ), 'D9: el nombre va dentro del CSS: no se admite ' . $family );
$card = $with( function () use ( $A, $ok ) { return $A::card( array( 'action' => 'add_font', 'family' => 'Marca', 'files' => array( array( 'file' => 'Marca-Regular', 'weight' => 'bold' ) ) ) ); } );
check( $card && false !== strpos( $card['text'], '«Marca» a tu sitio: negrita' ), 'D9: la tarjeta, con el archivo por su nombre: ' . t_json( $card ) );

/* ---------------- D10 ---------------- */
if ( class_exists( 'ZipArchive' ) ) {
	// Como salen de Fontello y de IcoMoon.
	$css1 = "@font-face {\n  font-family: 'ferre';\n  src: url('../font/ferre.eot?81');\n  src: url('../font/ferre.eot?81#iefix') format('embedded-opentype'),\n       url('../font/ferre.woff2?81') format('woff2'),\n       url('../font/ferre.svg?81#ferre') format('svg');\n  font-weight: normal;\n}\n/* Chrome hack: it's here */\n[class^=\"fe-\"]:before, [class*=\" fe-\"]:before {\n  font-family: \"ferre\"; speak: never; margin-right: .2em;\n  /* text-shadow: 1px 1px 1px rgba(127, 127, 127, 0.3); */\n}\n.fe-llave:before { content: '\\e800'; } /* '\xee\xa0\x80' */\n.fe-martillo:before { content: '\\e801'; }\n";
	$css2 = "@font-face {\n  font-family: 'icomoon';\n  src:  url('fonts/icomoon.ttf?q1w2') format('truetype');\n  font-display: block;\n}\n[class^=\"icon-\"], [class*=\" icon-\"] {\n  font-family: 'icomoon' !important; speak: never; -webkit-font-smoothing: antialiased;\n}\n.icon-home .path1:before {\n  content: \"\\e900\";\n  color: rgb(255, 0, 0);\n}\n";
	$base = function ( array $more = array() ) use ( $font, $css1 ) { return $more + array( 'config.json' => json_encode( array( 'name' => 'ferre', 'css_prefix_text' => 'fe-', 'glyphs' => array( array( 'css' => 'llave' ), array( 'css' => 'martillo' ) ) ) ), 'css/ferre.css' => $css1, 'font/ferre.woff' => $font( 'woff' ), 'demo.html' => '<script>1</script>' ); };
	$zip  = function ( $name, array $files, $top = 'fontello-1/' ) use ( $file ) { $z = new ZipArchive(); $p = $GLOBALS['d_up'] . '/tmp.zip'; @unlink( $p ); $z->open( $p, ZipArchive::CREATE ); foreach ( $files as $n => $b ) $z->addFromString( $top . $n, $b ); $z->close(); return $file( $name, file_get_contents( $p ) ); };
	$plan = function ( $id ) use ( $A ) { return $A::plan( array( 'action' => 'add_icons', 'file' => $id ) ); };
	$p    = $plan( $zip( 'bien.zip', $base() ) );
	check( is_array( $p ) && 2 === $p['icons']['count'] && 'fe-' === $p['icons']['prefix'], 'D10: un conjunto de Fontello se reconoce: ' . $msg( $p ) );
	$ico  = $plan( $zip( 'ico.zip', array( 'selection.json' => json_encode( array( 'metadata' => array( 'name' => 'icomoon' ), 'preferences' => array( 'fontPref' => array( 'prefix' => 'icon-' ) ), 'icons' => array( array( 'properties' => array( 'name' => 'home, casa' ) ) ) ) ), 'style.css' => $css2, 'fonts/icomoon.ttf' => $font( 'ttf' ) ), '' ) );
	check( is_array( $ico ) && 'icomoon' === $ico['icons']['kind'], 'D10: y uno de IcoMoon: ' . $msg( $ico ) );
	foreach ( array(
		'un programa'        => array( 'css/x.php' => 'x' ),
		'doble extensión'    => array( 'font/x.php.woff' => $font( 'woff' ) ),
		'.htaccess'          => array( '.htaccess' => 'x' ),
		'ruta hacia arriba'  => array( '../../x.css' => 'a{}' ),
		'CSS que carga'      => array( 'css/ferre.css' => $css1 . '@import "https://malo.test/a.css";' ),
		'CSS que carga, disfrazado' => array( 'css/ferre.css' => "@\\69mport '//malo.test/x.css';" . $css1 ),
		'CSS de otro sitio'  => array( 'css/ferre.css' => $css1 . '.fe-a{background:url(//malo.test/a.png)}' ),
		'… disfrazado'       => array( 'css/ferre.css' => $css1 . '.fe-a{background:u\\72l(https://malo.test/a.png)}' ),
		'… con image-set'    => array( 'css/ferre.css' => $css1 . '.fe-a{background-image:image-set("https://malo.test/a.png" 1x)}' ),
		'CSS para todo el sitio' => array( 'css/ferre.css' => $css1 . 'body{display:none}' ),
		'… entre otros'      => array( 'css/ferre.css' => $css1 . '.fe-a, body {display:none}' ),
		'… dentro de comillas y un comentario' => array( 'css/ferre.css' => $css1 . '.fe-a{x:"/*"}body{display:none}.fe-b{x:"*/"}' ),
		'… tras unas comillas sin cerrar' => array( 'css/ferre.css' => $css1 . ".fe-a{x:'/*\n}body{display:none}/*'*/}" ),
		'… en una pantalla'  => array( 'css/ferre.css' => $css1 . '@media all{body{display:none}}' ),
		'la letra de otro'   => array( 'css/ferre.css' => str_replace( "font-family: 'ferre'", "font-family: 'Roboto'", $css1 ) ),
		'… puesta después'   => array( 'css/ferre.css' => str_replace( "font-family: 'ferre'", "font-family: 'ferre'; font-family: 'Roboto'", $css1 ) ),
		'fuente falsa'       => array( 'font/ferre.woff' => 'GIF89a' . str_repeat( 'x', 90 ) ),
		'nombre peligroso'   => array( 'config.json' => json_encode( array( 'name' => '../../../x', 'css_prefix_text' => 'a-', 'glyphs' => array( array( 'css' => 'b' ) ) ) ) ),
		'prefijo peligroso'  => array( 'config.json' => json_encode( array( 'name' => 'ferre', 'css_prefix_text' => '"><script>', 'glyphs' => array( array( 'css' => 'b' ) ) ) ) ),
		'ícono peligroso'    => array( 'config.json' => json_encode( array( 'name' => 'ferre', 'css_prefix_text' => 'a-', 'glyphs' => array( array( 'css' => '"onclick=' ) ) ) ) ),
	) as $what => $more ) {
		$r = $plan( $zip( 'malo.zip', $base( $more ) ) );
		check( 400 === $stat( $r ) && false !== strpos( $msg( $r ), 'no se puede usar' ), "D10: $what: el .zip entero se rechaza: " . $msg( $r ) );
	}
	// El .svg y el .eot no se copian: basta la fuente, y un .svg se abre solo en el navegador con lo que traiga.
	$z    = $base( array( 'font/ferre.svg' => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:x="http://www.w3.org/2000/svg"><x:script>alert(1)</x:script></svg>', 'font/ferre.eot' => 'x', 'css/animation.css' => 'body{display:none}' ) );
	$look = new ReflectionMethod( $A, 'archive' );
	if ( PHP_VERSION_ID < 80100 ) $look->setAccessible( true );
	$got  = $look->invoke( null, array( 'name' => 'svg.zip', 'path' => get_attached_file( $zip( 'svg.zip', $z ) ) ) );
	check( is_array( $got ) && array( 'config.json', 'css/ferre.css', 'font/ferre.woff' ) === array_values( array_intersect( array( 'config.json', 'css/ferre.css', 'font/ferre.woff' ), array_keys( $got['files'] ) ) ) && 3 === count( $got['files'] ), 'D10: sólo se copian la ficha, su CSS y la fuente: ' . $msg( $got ) );
	check( 400 === $stat( $plan( $file( 'texto.zip', str_repeat( 'x', 200 ) ) ) ), 'D10: uno que no es .zip, no' );
}

/* ---------------- D11 ---------------- */
$run2 = function () { return 'subido'; };
$GLOBALS['hooks']['upload_mimes'] = array();
$seen = null;
$A::uploading( get_attached_file( $ok ), 'Marca.woff', function () use ( &$seen ) { $seen = apply_filters( 'upload_mimes', array() ); return 1; } );
check( array( 'woff' => 'font/woff' ) === $seen, 'D11: una fuente de verdad soltada en el chat se admite mientras sube: ' . t_json( $seen ) );
$GLOBALS['hooks']['upload_mimes'] = array();
$A::uploading( get_attached_file( $fake ), 'Falsa.woff', function () use ( &$seen ) { $seen = apply_filters( 'upload_mimes', array() ); return 1; } );
check( array() === $seen, 'D11: una falsa, no: ' . t_json( $seen ) );

/* ---------------- D12 ---------------- */
$me   = get_current_user_id();
$GLOBALS['users'][ $me ]['caps'] = array_values( array_diff( $keep, array( 'manage_options', 'edit_theme_options' ) ) );
foreach ( array( array( $D, array( 'action' => 'get' ) ), array( $D, array( 'action' => 'maintenance', 'mode' => 'off' ) ), array( $K, array( 'action' => 'list' ) ), array( $K, array( 'action' => 'switch', 'id' => $cid, 'on' => false ) ), array( $A, array( 'action' => 'list' ) ), array( $A, array( 'action' => 'remove', 'id' => 1 ) ) ) as $case ) check( is_wp_error( $case[0]::permission( $case[1] ) ) && 403 === $stat( $case[0]::permission( $case[1] ) ), 'D12: sin ser quien administra, no: ' . t_json( $case[1] ) );
$GLOBALS['users'][ $me ]['caps'] = $keep;
$one = $run( 'digitalisimo-ia/builder-code', array( 'action' => 'create', 'title' => 'MCP', 'code' => $js ) );
check( ! empty( $one['needs_confirmation'] ), 'D12: por el MCP, el código va en dos pasos' );
$r = $run( 'digitalisimo-ia/builder-design', array( 'action' => 'set', 'settings' => array( 'boton' => 1 ) ) );
check( is_wp_error( $r ) && false !== strpos( $msg( $r ), 'no existe aquí' ), 'D12: por el MCP el error llega con su motivo, no como «sin permiso»: ' . $msg( $r ) );

/* ---------------- D13 ---------------- */
$vars = json_encode( array( 'data' => array( 'e-gv-1' => array( 'type' => 'global-color-variable', 'label' => 'marca', 'value' => '#111' ) ), 'watermark' => 3, 'version' => 1 ) );
$GLOBALS['meta'][ $KIT ]['_elementor_global_variables'] = $vars;
$G    = 'Digitalisimo_AI_Builder_Globals';
$tool = $G::wrap( array( 'execute_callback' => function ( $in ) use ( $KIT ) { $d = json_decode( $GLOBALS['meta'][ $KIT ]['_elementor_global_variables'], true ); $d['data']['e-gv-1']['value'] = $in['operations'][0]['value']; $d['watermark']++; $GLOBALS['meta'][ $KIT ]['_elementor_global_variables'] = json_encode( $d ); return array( 'status' => 'ok' ); } ), 'elementor/manage-global-variable' )['execute_callback'];
$in   = array( 'operations' => array( array( 'action' => 'update', 'id' => 'e-gv-1', 'value' => '#222' ) ) );
$card = $with( function () use ( $G, $in ) { return $G::card( array( 'text' => 'Voy a cambiar los estilos' ), 'elementor/manage-global-variable', $in ); } );
check( false !== strpos( $card['text'], '«marca»: de #111 a #222 (no encontré ninguna página que lo use)' ) && ! empty( $card['server_input']['digitalisimo_seal'] ) && true === $card['undo'], 'D13: la tarjeta de una variable dice el valor nuevo, quién la usa y va sellada: ' . t_json( $card ) );
$bad  = $with( function () use ( $tool, $in ) { return $tool( $in + array( 'digitalisimo_seal' => 'otra' ) ); } );
check( 412 === $stat( $bad ) && $vars === $GLOBALS['meta'][ $KIT ]['_elementor_global_variables'], 'D13: si cambiaron desde la tarjeta, no se escribe' );
$r    = $with( function () use ( $tool, $in, $card ) { return $tool( $in + $card['server_input'] ); } );
check( ! empty( $r['change_id'] ) && false !== strpos( $GLOBALS['meta'][ $KIT ]['_elementor_global_variables'], '#222' ), 'D13: se hace y deja con qué deshacer: ' . $msg( $r ) );
$z    = $with( function () use ( $D, $r ) { return $D::execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ); } );
$now  = json_decode( $GLOBALS['meta'][ $KIT ]['_elementor_global_variables'], true );
check( ! is_wp_error( $z ) && json_decode( $vars, true )['data'] === $now['data'] && $now['watermark'] > 4, 'D13: y se deshace: ' . $msg( $z ) );

/* ---------------- D14 ---------------- */
$tree = function ( $t ) { return json_encode( array( array( 'id' => 'a', 'elType' => 'container', 'settings' => array( 't' => $t ), 'elements' => array() ) ) ); };
$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Con pendiente' ) );
$PG   = 'Digitalisimo_AI_Pending_Guard';
$CT   = 'Digitalisimo_AI_Change_Tool';
d_def( 'wp_get_post_autosave', function ( $id, $u = 0 ) { foreach ( $GLOBALS['posts'] as $p ) if ( (int) ( $p->post_parent ?? 0 ) === (int) $id && false !== strpos( (string) ( $p->post_name ?? '' ), '-autosave' ) && ( ! $u || (int) $p->post_author === (int) $u ) ) return $p; return false; } );
d_def( 'wp_delete_post_revision', function ( $id ) { $d = Digitalisimo_AI_Pending_Guard::keep( null, get_post( $id ) ); if ( null !== $d ) return $d; unset( $GLOBALS['posts'][ $id ] ); return true; } );
foreach ( array( 'sólo ajustes: sigue pendiente' => array( 'Uno', 'autosave', false ), 'otro diseño: al historial, con aviso' => array( 'Rediseño', 'revision-v1', true ), 'justo eso: se borra' => array( 'CONFIRMADO', null, false ) ) as $what => $case ) {
	$GLOBALS['meta'][ $page ]['_elementor_data'] = $tree( 'Uno' );
	$auto = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_title' => 'x' ) );
	foreach ( array( 'post_parent' => $page, 'post_name' => $page . '-autosave-v1', 'post_author' => $me ) as $k => $v ) $GLOBALS['posts'][ $auto ]->$k = $v;
	$GLOBALS['meta'][ $auto ] = array( '_elementor_data' => $tree( 'CONFIRMADO' ) );
	$GLOBALS['meta'][ $auto ][ $CT::BASE_META ] = array( 'base' => $CT::design_of( $page ), 'suyo' => $CT::design_of( $auto ) );
	$doc = new Digi_PW_Document( $page );
	$with( function () use ( $PG, $doc, $auto, $page, $tree, $case ) {
		$PG::before( $doc, array( 'settings' => array( 'post_status' => 'publish' ) ) + ( 'Uno' === $case[0] ? array() : array( 'elements' => array() ) ) );
		wp_delete_post_revision( $auto );
		check( isset( $GLOBALS['posts'][ $auto ] ), 'D14: al guardar no se borra lo confirmado hasta saber qué quedó' );
		$GLOBALS['meta'][ $page ]['_elementor_data'] = $tree( $case[0] );
		$PG::after( $doc );
	} );
	$left = $GLOBALS['posts'][ $auto ] ?? null;
	check( null === $case[1] ? null === $left : $left && false !== strpos( $left->post_name, $case[1] ), "D14: $what: " . t_json( $left ) );
	check( $case[2] === (bool) $PG::told( $page ), "D14: $what: el aviso" );
	$GLOBALS['umeta'] = array();
	unset( $GLOBALS['posts'][ $auto ] );
}
/* Sin huella: lo que dejó un editor. El de otra persona no se pierde; el propio se borra como siempre. Y no se avisa si lo guardado ya lo trae. */
$two = function ( array $texts ) { return json_encode( array_map( function ( $k, $v ) { return array( 'id' => $k, 'elType' => 'container', 'settings' => array( 't' => $v ), 'elements' => array() ); }, array_keys( $texts ), $texts ) ); };
foreach ( array(
	'el de otra persona, sin huella, con otro diseño: al historial, con aviso' => array( 7, false, array( 'a' => 'Rediseño' ), 'revision-v1', true ),
	'el de otra persona, sin huella, y sólo ajustes: sigue pendiente' => array( 7, false, array( 'a' => 'Uno' ), 'autosave', false ),
	'el propio sin huella: se borra como siempre' => array( $me, false, array( 'a' => 'Rediseño' ), null, false ),
	'lo guardado ya trae lo confirmado y algo más: al historial, sin aviso' => array( $me, true, array( 'a' => 'CONFIRMADO', 'b' => 'Más' ), 'revision-v1', false ),
) as $what => $case ) {
	$GLOBALS['meta'][ $page ]['_elementor_data'] = $two( array( 'a' => 'Uno' ) );
	$auto = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_title' => 'x' ) );
	foreach ( array( 'post_parent' => $page, 'post_name' => $page . '-autosave-v1', 'post_author' => $case[0] ) as $k => $v ) $GLOBALS['posts'][ $auto ]->$k = $v;
	$GLOBALS['meta'][ $auto ] = array( '_elementor_data' => $two( array( 'a' => 'CONFIRMADO' ) ) );
	if ( $case[1] ) $GLOBALS['meta'][ $auto ][ $CT::BASE_META ] = array( 'base' => $CT::design_of( $page ), 'suyo' => $CT::design_of( $auto ) );
	$doc = new Digi_PW_Document( $page );
	$with( function () use ( $PG, $doc, $auto, $page, $two, $case ) {
		$PG::before( $doc, array( 'settings' => array( 'post_status' => 'publish' ), 'elements' => array() ) );
		wp_delete_post_revision( $auto );
		$GLOBALS['meta'][ $page ]['_elementor_data'] = $two( $case[2] );
		$PG::after( $doc );
	} );
	$left = $GLOBALS['posts'][ $auto ] ?? null;
	check( null === $case[3] ? null === $left : $left && false !== strpos( $left->post_name, $case[3] ), "D14: $what: " . t_json( $left ) );
	$note = $GLOBALS['umeta'][ $case[0] ][ $PG::NOTE ] ?? array();
	check( $case[4] === isset( $note[ $page ] ), "D14: $what: el aviso" );
	$GLOBALS['umeta'] = array();
	unset( $GLOBALS['posts'][ $auto ] );
}
/* Lo que otra herramienta suma o deja pendiente queda con su huella; si no escribió nada, o se sumó a algo sin huella, no se inventa. */
$GLOBALS['meta'][ $page ]['_elementor_data'] = $two( array( 'a' => 'Uno' ) );
$GLOBALS['posts'][ $page ]->post_modified_gmt = '2026-01-01 00:00:05';
$with( function () use ( $CT, $page, $two, $me ) {
	$put = function ( $when, $text, $mark ) use ( $page, $two, $me, $CT ) {
		$auto = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_title' => 'x' ) );
		foreach ( array( 'post_parent' => $page, 'post_name' => $page . '-autosave-v1', 'post_author' => get_current_user_id(), 'post_modified_gmt' => $when ) as $k => $v ) $GLOBALS['posts'][ $auto ]->$k = $v;
		$GLOBALS['meta'][ $auto ] = array( '_elementor_data' => $two( array( 'a' => $text ) ) );
		if ( $mark ) $GLOBALS['meta'][ $auto ][ $CT::BASE_META ] = array( 'base' => $CT::design_of( $page ), 'suyo' => $CT::design_of( $auto ) );
		return $auto;
	};
	foreach ( array( 'se suma a lo confirmado' => array( '2026-01-01 00:00:09', true, true, true ), 'se suma a algo sin huella' => array( '2026-01-01 00:00:09', false, true, false ), 'no escribió: uno viejo sin huella no se marca' => array( '2026-01-01 00:00:01', false, false, false ), 'lo escribe sobre la página' => array( '2026-01-01 00:00:01', false, true, true ) ) as $what => $c ) {
		$auto = $put( $c[0], 'CONFIRMADO', $c[1] );
		$was  = $CT::before_draft( $page );
		if ( $c[2] ) $GLOBALS['meta'][ $auto ]['_elementor_data'] = $two( array( 'a' => 'CONFIRMADO', 'b' => 'Lista' ) );
		$CT::after_draft( $page, $was );
		check( ( $c[3] ? $CT::design_of( $page ) : '' ) === $CT::base_of( $auto ), "D14: otra herramienta, $what" );
		unset( $GLOBALS['posts'][ $auto ] );
	}
} );
// La dueña ve lo pendiente en el editor, lo regresa como estaba y pulsa «Actualizar»: eso es descartarlo, y no vuelve.
foreach ( array( 'lo veía' => array( '2026-01-01 00:00:09', $me, 'revision-v1' ), 'no lo veía (la página es más nueva)' => array( '2026-01-01 00:00:01', $me, 'autosave' ), 'guarda otra persona' => array( '2026-01-01 00:00:09', 7, 'autosave' ) ) as $what => $case ) {
	foreach ( array( true, false ) as $deleted ) { // El constructor borra sólo el más nuevo: el suyo puede quedarse ahí.
		$GLOBALS['meta'][ $page ]['_elementor_data'] = $two( array( 'a' => 'Uno' ) );
		$GLOBALS['posts'][ $page ]->post_modified_gmt = '2026-01-01 00:00:05';
		$auto = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_title' => 'x' ) );
		foreach ( array( 'post_parent' => $page, 'post_name' => $page . '-autosave-v1', 'post_author' => $case[1], 'post_modified_gmt' => $case[0] ) as $k => $v ) $GLOBALS['posts'][ $auto ]->$k = $v;
		$GLOBALS['meta'][ $auto ] = array( '_elementor_data' => $two( array( 'a' => 'CONFIRMADO' ) ) );
		$GLOBALS['meta'][ $auto ][ $CT::BASE_META ] = array( 'base' => $CT::design_of( $page ), 'suyo' => $CT::design_of( $auto ) );
		$with( function () use ( $PG, $page, $auto, $deleted ) {
			$doc = new Digi_PW_Document( $page );
			$PG::before( $doc, array( 'settings' => array( 'post_status' => 'publish' ), 'elements' => array() ) );
			if ( $deleted ) wp_delete_post_revision( $auto );
			$PG::after( $doc );
		} );
		check( false !== strpos( (string) ( $GLOBALS['posts'][ $auto ]->post_name ?? '' ), $case[2] ), "D14: descartado en el editor, $what: " . t_json( $GLOBALS['posts'][ $auto ] ?? null ) );
		if ( 'revision-v1' === $case[2] ) check( false !== strpos( $PG::told( $page )['texto'], 'Guardaste esta página desde el editor sin los cambios' ), 'D14: y a ella se le dice con sus palabras: ' . t_json( $PG::told( $page ) ) );
		$GLOBALS['umeta'] = array();
		unset( $GLOBALS['posts'][ $auto ] );
	}
}

/* ---------------- D15 ---------------- */
$poor = function ( callable $fn ) use ( $me, $keep, $with ) {
	$GLOBALS['users'][ $me ]['caps'] = array_values( array_diff( $keep, array( 'unfiltered_html' ) ) );
	try { return $with( $fn ); } finally { $GLOBALS['users'][ $me ]['caps'] = $keep; }
};
$js  = '<script>medir()</script>';
$mk  = function ( $status ) use ( $js ) {
	$id = wp_insert_post( array( 'post_type' => 'elementor_snippet', 'post_status' => $status, 'post_title' => 'GTM' ) );
	$GLOBALS['meta'][ $id ] = array( '_elementor_code' => $js, '_elementor_location' => 'elementor_head', '_elementor_priority' => '1', '_elementor_conditions' => array( 'include/general' ) );
	return $id;
};
$sn  = function ( $id ) { return serialize( array( $GLOBALS['posts'][ $id ]->post_status, $GLOBALS['meta'][ $id ] ) ); };
$on  = $mk( 'publish' );
$was = $sn( $on );
$r   = $poor( function () use ( $K, $on ) { $can = $K::permission( array( 'action' => 'switch', 'id' => $on, 'on' => false ) ); return is_wp_error( $can ) ? $can : $K::execute( array( 'action' => 'switch', 'id' => $on, 'on' => false ) ); } );
check( ! is_wp_error( $r ) && 'draft' === get_post( $on )->post_status && $js === $GLOBALS['meta'][ $on ]['_elementor_code'], 'D15: apagar un código no lo toca: ' . $msg( $r ) . $sn( $on ) );
$off = $sn( $on );
$z   = $poor( function () use ( $K, $r ) { $can = $K::permission( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ); return is_wp_error( $can ) ? $can : $K::execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ); } );
check( 403 === $stat( $z ) && $off === $sn( $on ), 'D15: volver a encenderlo al deshacer, no: ' . $msg( $z ) );
foreach ( array( 'encender' => array( 'action' => 'switch', 'id' => $on, 'on' => true ), 'cambiar' => array( 'action' => 'update', 'id' => $on, 'priority' => 3 ), 'crear' => array( 'action' => 'create', 'title' => 'x', 'code' => $js ) ) as $what => $in ) {
	$n = count( $GLOBALS['posts'] );
	$z = $poor( function () use ( $K, $in ) { $can = $K::permission( $in ); return is_wp_error( $can ) ? $can : $K::execute( $in ); } );
	check( 403 === $stat( $z ) && $off === $sn( $on ) && $n === count( $GLOBALS['posts'] ), "D15: $what, no: " . $msg( $z ) );
}
$z = $K::execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
check( ! is_wp_error( $z ) && $was === $sn( $on ), 'D15: quien sí puede, lo deshace idéntico: ' . $msg( $z ) );
$r = $poor( function () use ( $K, $on ) { $can = $K::permission( array( 'action' => 'delete', 'id' => $on ) ); return is_wp_error( $can ) ? $can : $K::execute( array( 'action' => 'delete', 'id' => $on ) ); } );
check( ! is_wp_error( $r ) && $js === $GLOBALS['meta'][ $on ]['_elementor_code'], 'D15: quitarlo tampoco lo toca: ' . $msg( $r ) );
$z = $poor( function () use ( $K, $r ) { $can = $K::permission( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ); return is_wp_error( $can ) ? $can : $K::execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ); } );
check( 403 === $stat( $z ) && 'trash' === get_post( $on )->post_status, 'D15: ni sacarlo de la papelera encendido: ' . $msg( $z ) );
// El CSS que ya estaba.
$css = '.menu > li{color:red}';
$GLOBALS['meta'][ $KIT ]['_elementor_page_settings'] = array( 'button_text_color' => '#ffffff', 'custom_css' => $css );
$GLOBALS['meta'][ $bare ]['_elementor_page_settings'] = array( 'custom_css' => $css );
$old = array( $kit(), serialize( $GLOBALS['meta'][ $bare ] ) );
foreach ( array( 'el diseño general' => array( 'settings' => array( 'button_text_color' => '#445566' ) ), 'una página' => array( 'post_id' => $bare, 'settings' => array( 'hide_title' => true ) ) ) as $what => $in ) {
	$n = $GLOBALS['d_saves'];
	$z = $poor( function () use ( $D, $in ) { $can = $D::permission( array( 'action' => 'set' ) + $in ); return is_wp_error( $can ) ? $can : $D::execute( array( 'action' => 'set' ) + $in ); } );
	check( 403 === $stat( $z ) && false !== strpos( $msg( $z ), '«CSS»' ) && $n === $GLOBALS['d_saves'] && array( $kit(), serialize( $GLOBALS['meta'][ $bare ] ) ) === $old, "D15: $what que ya tiene CSS se niega antes de escribir: " . $msg( $z ) );
}
$GLOBALS['meta'][ $KIT ]['_elementor_page_settings'] = array( 'button_text_color' => '#ffffff', 'custom_css' => 'a{color:red}' );
$was = $kit();
$r   = $poor( function () use ( $D ) { $can = $D::permission( array( 'action' => 'set', 'settings' => array( 'button_text_color' => '#445566' ) ) ); return is_wp_error( $can ) ? $can : $D::execute( array( 'action' => 'set', 'settings' => array( 'button_text_color' => '#445566' ) ) ); } );
check( ! is_wp_error( $r ) && 'a{color:red}' === $GLOBALS['meta'][ $KIT ]['_elementor_page_settings']['custom_css'], 'D15: si no se daña nada, se hace: ' . $msg( $r ) );
$GLOBALS['meta'][ $KIT ]['_elementor_page_settings']['custom_css'] = $css;
$mid = $kit();
$z   = $poor( function () use ( $D, $r ) { $can = $D::permission( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ); return is_wp_error( $can ) ? $can : $D::execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ); } );
check( 403 === $stat( $z ) && $mid === $kit(), 'D15: y deshacerlo, si después alguien puso CSS, se niega antes de escribir: ' . $msg( $z ) );
$GLOBALS['meta'][ $KIT ]['_elementor_page_settings']['custom_css'] = 'a{color:red}';
$z   = $poor( function () use ( $D, $r ) { $can = $D::permission( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ); return is_wp_error( $can ) ? $can : $D::execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ); } );
check( ! is_wp_error( $z ) && $was === $kit(), 'D15: y si no, queda idéntico: ' . $msg( $z ) );

/* ---------------- D16 ---------------- */
$GLOBALS['meta'][ $KIT ]['_elementor_page_settings'] = array(
	'custom_colors'     => array( array( '_id' => 'marca01', 'title' => 'Azul marca', 'color' => '#0A3B7A' ), array( '_id' => 'suelto1', 'title' => 'Suelto', 'color' => '#111111' ) ),
	'custom_typography' => array( array( '_id' => 'letra01', 'title' => 'Títulos', 'typography_font_family' => 'Lato' ) ),
	'__globals__'       => array( 'button_text_color' => 'globals/colors?id=marca01', 'button_padding' => 'globals/typography?id=letra01' ),
);
$GLOBALS['d_kit']['custom_typography'] = $GLOBALS['d_kit']['system_typography'];
unset( $GLOBALS['d_kit']['custom_typography']['default'] );
$GLOBALS['d_kit']['custom_typography']['name'] = 'custom_typography';
$GLOBALS['meta'][ $bare ]['_elementor_page_settings'] = array( '__globals__' => array( 'background_color' => 'globals/colors?id=marca01' ) );
$memo = new ReflectionMethod( $D, 'controls' );
$card = $with( function () use ( $D ) { return $D::card( array( 'action' => 'set', 'settings' => array( 'custom_colors' => array( array( '_id' => 'marca01', '_remove' => true ) ) ) ) ); } );
check( ! empty( $card['ack'] ) && preg_match( '/lo usan el diseño general de todo tu sitio \(Color de letra de Botones\) y una página o plantilla \(«Sin ajustes»\), y ahí se quedaría sin él/u', $card['text'] ), 'D16: quitar un color que siguen los botones de todo el sitio: ' . t_json( $card ) );
$card = $with( function () use ( $D ) { return $D::card( array( 'action' => 'set', 'settings' => array( 'custom_colors' => array( array( '_id' => 'marca01', 'color' => '#ff0000' ) ) ) ) ); } );
check( empty( $card['ack'] ) && false !== strpos( $card['text'], 'el diseño general de todo tu sitio (' ), 'D16: y cambiarlo: ' . $card['text'] );
$card = $with( function () use ( $D ) { return $D::card( array( 'action' => 'set', 'settings' => array( 'custom_colors' => array( array( '_id' => 'suelto1', '_remove' => true ) ) ) ) ); } );
check( empty( $card['ack'] ) && false !== strpos( $card['text'], 'no encontré ninguna página que lo use' ), 'D16: uno que de verdad no usa nadie: ' . $card['text'] );
$g = $with( function () use ( $run ) { return $run( 'digitalisimo-ia/builder-design', array( 'action' => 'get' ) ); } );
check( 1 === ( array_column( $g['colores'], null, '_id' )['marca01']['en_el_diseno_general'] ?? 0 ), 'D16: el resumen también lo dice: ' . t_json( $g['colores'] ) );
// Una variable dentro de una clase y de un estilo de fábrica: se nota en las páginas de esa clase.
eval( 'namespace Elementor\Modules\GlobalClasses; class Global_Classes_Repository { public static function make() { return new self(); } public function all( $x = false ) { return $this; } public function get_items() { return new D_List( $GLOBALS["d_classes"] ); } public function get_order() { return new D_List( array_keys( $GLOBALS["d_classes"] ) ); } } class D_List { private $l; public function __construct( $l ) { $this->l = $l; } public function all() { return $this->l; } }' ); // phpcs:ignore
eval( 'namespace Elementor\Modules\DefaultStyles; class Default_Styles_Repository { public static function make() { return new self(); } public function all( $x = false ) { return $GLOBALS["d_tags"]; } }' ); // phpcs:ignore
$GLOBALS['d_classes'] = array( 'g-boton' => array( 'id' => 'g-boton', 'label' => 'boton', 'variants' => array( array( 'props' => array( 'color' => array( '$$type' => 'global-color-variable', 'value' => 'e-gv-1' ) ) ) ) ) );
$GLOBALS['d_tags']    = array( 'h1' => array( 'props' => array( 'color' => array( 'value' => 'e-gv-1' ) ) ) );
$GLOBALS['meta'][ $PAGE ]['_elementor_data'] = '[{"id":"a","settings":{"classes":{"value":["g-boton"]}}}]';
$card = $with( function () use ( $G ) { return $G::card( array( 'text' => 'Voy a cambiar los estilos' ), 'elementor/manage-global-variable', array( 'operations' => array( array( 'action' => 'delete', 'id' => 'e-gv-1' ) ) ) ); } );
check( false !== strpos( $card['text'], '«marca»: lo usan la clase «boton», el estilo de fábrica de «h1» y una página o plantilla («Contacto»)' ) && false !== strpos( $card['final'] ?? '', 'sin ese valor' ), 'D16: una variable que está en una clase: ' . t_json( $card ) );
$GLOBALS['meta'][ $PAGE ]['_elementor_data'] = '[]';
$late = new WP_Error( 'late', 'late', array( 'status' => 409 ) );
$part = new ReflectionMethod( $G, 'part' );
$hash = new ReflectionMethod( $G, 'hash' );
$stt  = new ReflectionMethod( $G, 'state' );
if ( PHP_VERSION_ID < 80100 ) foreach ( array( $part, $hash, $stt ) as $m ) $m->setAccessible( true );
$z = $with( function () use ( $G, $late, $KIT, $part, $hash, $stt ) { return $G::undo_check( array( 'what' => 'variables', 'id_kit' => $KIT, 'ids' => array( 'e-gv-1' ), 'was' => array( 'items' => array() ), 'now' => $hash->invoke( null, $part->invoke( null, 'variables', $stt->invoke( null, 'variables' ), array(), array( 'e-gv-1' ) ) ) ), $late ); } );
check( 409 === $stat( $z ) && false !== strpos( $msg( $z ), 'la clase «boton»' ), 'D16: deshacer su creación, si una clase ya la lleva, se niega: ' . $msg( $z ) );

// La tabla: cada cosa que se puede quitar × cada lugar donde se puede usar. Una sola función (Digitalisimo_AI_Design_Uses).
$U    = 'Digitalisimo_AI_Design_Uses';
$keep_all = array( $GLOBALS['posts'], $GLOBALS['meta'], $GLOBALS['d_classes'], $GLOBALS['d_tags'] );
$what = array(
	'un color global'        => array( array( 'kind' => 'color', 'id' => 'dorado1' ), array( 'ref' => 'globals/colors?id=dorado1', 'css' => 'color:var(--e-global-color-dorado1)' ), array( 'ref' => 'globals/colors?id=dorado12', 'css' => 'color:var(--e-global-color-dorado1-b)' ) ),
	'una tipografía global'  => array( array( 'kind' => 'typography', 'id' => 'letra7' ), array( 'ref' => 'globals/typography?id=letra7', 'css' => 'font-family:var( --e-global-typography-letra7-font-family )' ), array( 'ref' => 'globals/typography?id=letra77', 'css' => 'font-family:var(--e-global-typography-letra77-font-family)' ) ),
	'una fuente'             => array( array( 'kind' => 'font', 'id' => 'Ñandú Sans' ), array( 'family' => 'Ñandú Sans', 'css' => "font-family:'Ñandú Sans',serif", 'list' => 'Arial, "Ñandú Sans", sans-serif' ), array( 'family' => 'Ñandú Sans Condensada', 'css' => 'font-family:"Ñandú Sans Condensada"', 'list' => 'Arial, serif', 'title' => 'Ñandú Sans' ) ),
	'una variable'           => array( array( 'kind' => 'variable', 'id' => 'e-gv-77', 'label' => 'rojo' ), array( 'atomic' => 'e-gv-77', 'css' => 'color:var(--rojo)' ), array( 'atomic' => 'e-gv-777', 'css' => 'color:var(--rojo-oscuro)' ) ),
	'una clase'              => array( array( 'kind' => 'class', 'id' => 'g-77', 'label' => 'aviso' ), array( 'atomic' => 'g-77', 'html' => '<p class="caja aviso">x</p>' ), array( 'atomic' => 'g-777', 'html' => '<p class="avisos">aviso</p>' ) ),
	'un conjunto de íconos'  => array( array( 'kind' => 'icons', 'id' => 'ferreteria', 'prefix' => 'ferre-' ), array( 'icon' => array( 'value' => 'ferre-llave', 'library' => 'ferreteria' ), 'html' => '<i class="ferre-llave"></i>' ), array( 'icon' => array( 'value' => 'fas fa-x', 'library' => 'ferreteria2' ), 'html' => '<i class="ferreteria">ferre-llave</i>' ) ),
	'un widget global'       => array( array( 'kind' => 'global', 'id' => '4321' ), array( 'copy' => 4321, 'html' => '[elementor-template id="4321"]' ), array( 'copy' => 43210, 'html' => '[elementor-template id="43210"] 4321' ) ),
);
$raw64 = function ( $css ) { return array( 'variants' => array( array( 'props' => array(), 'custom_css' => array( 'raw' => base64_encode( $css ) ) ) ) ); };
$put   = function ( $where, array $s ) use ( $KIT, $raw64 ) {
	$css   = isset( $s['css'] ) ? '.x{' . $s['css'] . '}' : null;
	$html  = $s['html'] ?? ( $css ? "<style>$css</style>" : null );
	$page  = function ( array $node, array $set = null, $type = 'page', $content = '' ) { $id = wp_insert_post( array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => 'Lugar', 'post_content' => $content ) ); $GLOBALS['posts'][ $id ]->post_content = $content; if ( $node ) $GLOBALS['meta'][ $id ]['_elementor_data'] = wp_json_encode( array( array( 'id' => 'c', 'elType' => 'container', 'elements' => array( $node ) ) ) ); if ( null !== $set ) $GLOBALS['meta'][ $id ]['_elementor_page_settings'] = $set; return $id; };
	$sets  = function ( array $s ) { return isset( $s['ref'] ) ? array( '__globals__' => array( 'title_color' => $s['ref'] ) ) : ( isset( $s['family'] ) ? array( 'typography_font_family' => $s['family'] ) : null ); };
	$title = isset( $s['title'] ) ? array( 'title' => $s['title'], 'text' => $s['title'] . ' es una letra' ) : array( 'title' => 'x' );
	switch ( $where ) {
		case 'una pieza':
			if ( isset( $s['copy'] ) ) return $page( array( 'id' => 'g', 'elType' => 'widget', 'widgetType' => 'global', 'templateID' => $s['copy'], 'settings' => array() ) ) ? true : false;
			$set = isset( $s['icon'] ) ? array( 'selected_icon' => $s['icon'] ) : $sets( $s );
			return null === $set ? false : (bool) $page( array( 'id' => 'h', 'settings' => $set + $title ) );
		case 'el estilo propio de una pieza del editor nuevo':
			$value = isset( $s['atomic'] ) ? array( '$$type' => 'x', 'value' => $s['atomic'] ) : ( isset( $s['family'] ) ? array( '$$type' => 'font-family', 'value' => "'" . $s['family'] . "'" ) : null );
			return $value ? (bool) $page( array( 'id' => 'h', 'settings' => $title, 'styles' => array( 'e-1' => array( 'variants' => array( array( 'props' => array( 'font-family' => $value ) ) ) ) ) ) ) : false;
		case '… en una lista de letras':
			return isset( $s['list'] ) ? (bool) $page( array( 'id' => 'h', 'settings' => $title, 'styles' => array( 'e-1' => array( 'variants' => array( array( 'props' => array( 'font-family' => array( '$$type' => 'string', 'value' => $s['list'] ) ) ) ) ) ) ) ) : false;
		case '… en su CSS, en base64':
			return $css ? (bool) $page( array( 'id' => 'h', 'settings' => $title, 'styles' => array( 'e-1' => $raw64( $s['css'] ) ) ) ) : false;
		case 'el CSS de una pieza':
			return $css ? (bool) $page( array( 'id' => 'h', 'settings' => array( 'custom_css' => $css ) + $title ) ) : false;
		case 'una pieza HTML':
			return $html ? (bool) $page( array( 'id' => 'h', 'widgetType' => 'html', 'settings' => array( 'html' => $html ) ) ) : false;
		case 'los ajustes de una página':
			return $sets( $s ) ? (bool) $page( array(), $sets( $s ) ) : false;
		case 'el CSS de una página':
			return $css ? (bool) $page( array(), array( 'custom_css' => $css ) ) : false;
		case 'el contenido de una entrada':
			return $html ? (bool) $page( array(), null, 'post', $html ) : false;
		case 'el CSS adicional del tema':
			return $css ? (bool) $page( array(), null, 'custom_css', $css ) : false;
		case 'un código propio':
			if ( ! $html ) return false;
			$GLOBALS['meta'][ $page( array(), null, 'elementor_snippet' ) ]['_elementor_code'] = $html;
			return true;
		case 'el diseño general':
			if ( ! $sets( $s ) ) return false;
			$GLOBALS['meta'][ $KIT ]['_elementor_page_settings'] = $sets( $s );
			return true;
		case 'el CSS de todo el sitio':
			if ( ! $css ) return false;
			$GLOBALS['meta'][ $KIT ]['_elementor_page_settings'] = array( 'custom_css' => $css );
			return true;
		case 'una variable':
			if ( ! isset( $s['family'] ) ) return false;
			$GLOBALS['meta'][ $KIT ]['_elementor_global_variables'] = wp_json_encode( array( 'data' => array( 'e-gv-9' => array( 'type' => 'global-font-variable', 'label' => 'cuerpo', 'value' => $s['family'] ) ) ) );
			return true;
		case 'una clase':
		case 'un estilo de fábrica':
			$body = isset( $s['atomic'] ) && 0 === strpos( $s['atomic'], 'e-gv' ) ? array( 'variants' => array( array( 'props' => array( 'color' => array( 'value' => $s['atomic'] ) ) ) ) ) : ( isset( $s['family'] ) ? array( 'variants' => array( array( 'props' => array( 'font-family' => array( 'value' => "'" . $s['family'] . "'" ) ) ) ) ) : null );
			if ( ! $body ) return false;
			$GLOBALS[ 'una clase' === $where ? 'd_classes' : 'd_tags' ] = 'una clase' === $where ? array( 'g-9' => array( 'id' => 'g-9', 'label' => 'otra' ) + $body ) : array( 'h2' => $body );
			return true;
		case 'el CSS de una clase, en base64':
			if ( ! $css ) return false;
			$GLOBALS['d_classes'] = array( 'g-9' => array( 'id' => 'g-9', 'label' => 'otra' ) + $raw64( $s['css'] ) );
			return true;
	}
	return false;
};
$places = array( 'una pieza', 'el estilo propio de una pieza del editor nuevo', '… en una lista de letras', '… en su CSS, en base64', 'el CSS de una pieza', 'una pieza HTML', 'los ajustes de una página', 'el CSS de una página', 'el contenido de una entrada', 'el CSS adicional del tema', 'un código propio', 'el diseño general', 'el CSS de todo el sitio', 'una variable', 'una clase', 'un estilo de fábrica', 'el CSS de una clase, en base64' );
$clear  = function () use ( $KIT, $keep_all ) {
	$GLOBALS['posts'] = array( $KIT => $keep_all[0][ $KIT ] );
	$GLOBALS['meta']  = array( $KIT => array( '_elementor_page_settings' => array(), '_elementor_global_variables' => '' ) );
	$GLOBALS['d_classes'] = array();
	$GLOBALS['d_tags']    = array();
};
$cells = 0;
foreach ( $what as $name => $case ) {
	$used_in = 0;
	foreach ( $places as $where ) {
		$clear();
		if ( ! $put( $where, $case[1] ) ) continue; // Ahí no se puede poner esa cosa.
		$all  = $U::of( array( 'x' => array( 'kind' => 'color', 'id' => 'nada' ), 'y' => $case[0] ) );
		++$cells;
		++$used_in;
		check( $U::used( $all['y'] ) && ! $U::used( $all['x'] ), "D16: $name en $where: se cuenta: " . t_json( $all ) );
		$clear();
		$put( $where, $case[2] );
		$no = $U::of( array( $case[0] ) )[0];
		check( ! $U::used( $no ), "D16: $name: algo parecido en $where no cuenta: " . t_json( $no ) );
	}
	check( $used_in >= 2, "D16: $name tiene sus lugares" );
}
check( $cells >= 45, "D16: la tabla está completa ($cells casillas)" );
// Una letra dentro de una variable, la variable dentro de una clase, y la clase en una página: se sigue la cadena.
$clear();
$GLOBALS['meta'][ $KIT ]['_elementor_global_variables'] = wp_json_encode( array( 'data' => array( 'e-gv-9' => array( 'type' => 'global-font-variable', 'label' => 'cuerpo', 'value' => 'Fina' ) ) ) );
$GLOBALS['d_classes'] = array( 'g-9' => array( 'id' => 'g-9', 'label' => 'otra' ) + $raw64( 'font-family: var(--cuerpo)' ) );
$put( 'una pieza HTML', array( 'html' => '<p class="otra">x</p>' ) );
$chain = $U::one( 'font', 'Fina' );
check( array( 'la variable «cuerpo»', 'la clase «otra»' ) === $chain['by'] && 1 === $chain['count'], 'D16: la cadena letra → variable → clase → página: ' . t_json( $chain ) );
// El tope: se deja de contar, y se dice.
$clear();
for ( $i = 0; $i < 130; $i++ ) $put( 'una pieza', array( 'ref' => 'globals/colors?id=dorado1' ) );
check( 130 === $U::one( 'color', 'dorado1' )['count'], 'D16: de tanda en tanda se cuentan todas' );
$top = function () { return 100; };
add_filter( 'digitalisimo_ai_design_uses_max', $top );
$cut = $U::one( 'color', 'dorado1' );
$nil = $U::words( array( 'capped' => 100 ) + $U::NONE );
$GLOBALS['hooks']['digitalisimo_ai_design_uses_max'] = array();
check( 100 === $cut['capped'] && false !== strpos( $U::words( $cut ), 'dejé de contar en 100: puede haber más' ) && false !== strpos( $nil, 'no encontré ninguna página que lo use (dejé de contar' ), 'D16: si se detuvo, lo dice: ' . $U::words( $cut ) . ' · ' . $nil );
// El resumen cuenta todos los colores en una pasada.
$clear();
for ( $i = 0; $i < 3; $i++ ) $put( 'una pieza', array( 'ref' => 'globals/colors?id=dorado1' ) );
$many = array();
for ( $i = 0; $i < 60; $i++ ) $many[] = array( 'kind' => 'color', 'id' => 0 === $i ? 'dorado1' : 'c' . $i );
$GLOBALS['t_uses_queries'] = 0;
$all = $U::of( $many );
check( 3 === $all[0]['count'] && ! $U::used( $all[5] ) && $GLOBALS['t_uses_queries'] <= 2, 'D16: sesenta colores, dos consultas: ' . $GLOBALS['t_uses_queries'] );
list( $GLOBALS['posts'], $GLOBALS['meta'], $GLOBALS['d_classes'], $GLOBALS['d_tags'] ) = $keep_all;
foreach ( glob( $root . '*.php' ) as $f ) check( ! preg_match( '/no l[oa] usa (ninguna|nadie)/u', (string) preg_replace( '#^\s*(\*|//).*$#m', '', file_get_contents( $f ) ) ) || false !== strpos( $f, 'design-uses' ), 'D16: ninguna tarjeta afirma que nadie lo usa: ' . basename( $f ) );

/* ---------------- D17 ---------------- */
$GLOBALS['d_kit']['page_title_selector']         = $c( 'page_title_selector', 'text', 'settings-layout' );
$GLOBALS['d_kit']['stretched_section_container'] = $c( 'stretched_section_container', 'text', 'settings-layout' );
$GLOBALS['d_kit']['default_generic_fonts']       = $c( 'default_generic_fonts', 'text', 'global-typography' );
$GLOBALS['d_kit']['texto_en_css']                = $c( 'texto_en_css', 'text', 'settings-layout', array( 'selectors' => array( '{{WRAPPER}}' => 'x: {{VALUE}}' ) ) );
$bare2 = clone $GLOBALS['posts'][ $KIT ]; // Los controles se recuerdan por documento: el mismo kit con otro número.
$bare2->ID = max( array_keys( $GLOBALS['posts'] ) ) + 1;
$GLOBALS['posts'][ $bare2->ID ] = $bare2;
$GLOBALS['meta'][ $bare2->ID ]  = array( '_elementor_page_settings' => array( 'button_text_color' => '#ffffff' ) );
$GLOBALS['d_kit_id'] = $bare2->ID;
$was = serialize( $GLOBALS['meta'][ $bare2->ID ] );
$evil = 'Lato";}body{display:none}.x{a:"';
foreach ( array( 'la letra' => array( 'system_typography' => array( array( '_id' => 'text', 'typography_font_family' => $evil ) ) ), 'el selector del título' => array( 'page_title_selector' => 'h1{}body' ), 'el de las secciones' => array( 'stretched_section_container' => '.a;}body{x:y' ), 'las letras de respaldo' => array( 'default_generic_fonts' => $evil ), 'un texto que va al CSS' => array( 'texto_en_css' => '1;}body{display:none' ), 'escapes' => array( 'texto_en_css' => '\\7d body' ) ) as $what => $set ) {
	$z = $D::execute( array( 'action' => 'set', 'settings' => $set ) );
	check( 400 === $stat( $z ) && $was === serialize( $GLOBALS['meta'][ $bare2->ID ] ), "D17: $what no cierra una regla: " . $msg( $z ) );
}
foreach ( array( array( 'system_typography' => array( array( '_id' => 'text', 'typography_font_family' => 'Lato' ) ) ), array( 'page_title_selector' => 'h1.entry-title, .page > h1' ), array( 'default_generic_fonts' => 'Sans-serif' ) ) as $set ) {
	$z = $D::execute( array( 'action' => 'set', 'settings' => $set ) );
	check( ! is_wp_error( $z ), 'D17: lo normal, sí: ' . $msg( $z ) );
}
$z = $D::execute( array( 'action' => 'set', 'settings' => array( 'active_breakpoints' => array() ) ) );
check( ! empty( $z['sin_cambios'] ), 'D17: ninguna pantalla aparte es como de fábrica, no un cambio: ' . $msg( $z ) );
$GLOBALS['d_kit_id'] = $KIT;

/* ---------------- D18 ---------------- */
$long = '<script>/*' . str_repeat( 'a', 61000 ) . '*/ location="x" </script>';
$z    = $K::execute( array( 'action' => 'create', 'title' => 'Largo', 'code' => $long ) );
check( 400 === $stat( $z ) && false !== strpos( $msg( $z ), 'no se podría ver entero' ), 'D18: un código que no cabe en la tarjeta no se pone desde aquí: ' . $msg( $z ) );
$old = $mk( 'draft' );
$GLOBALS['meta'][ $old ]['_elementor_code'] = '<script>/*' . str_repeat( 'a', 90000 ) . '*/ location="x" </script>';
$card = $with( function () use ( $K, $old ) { return $K::card( array( 'action' => 'switch', 'id' => $old, 'on' => true ) ); } );
check( false !== strpos( $card['final'], 'no cabe entero' ) && false !== strpos( t_json( $card['details'] ), 'location=' ) && preg_match( '/Falta en medio/', t_json( $card['details'] ) ), 'D18: y uno que ya estaba enseña el final y dice cuánto falta: ' . $card['final'] );
$twin = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Contacto' ) );
$GLOBALS['meta'][ $old ]['_elementor_code']       = $js;
$GLOBALS['meta'][ $old ]['_elementor_conditions'] = array( 'include/singular/page/' . $PAGE );
$card = $with( function () use ( $K, $old, $twin ) { return $K::card( array( 'action' => 'update', 'id' => $old, 'where' => array( $twin ) ) ); } );
$z    = $K::execute( array( 'action' => 'update', 'id' => $old, 'where' => array( $twin ) ) );
check( $card && false !== strpos( $card['text'], '(número ' . $twin . ')' ) && false !== strpos( $card['text'], '(número ' . $PAGE . ')' ) && array( 'include/singular/page/' . $twin ) === $GLOBALS['meta'][ $old ]['_elementor_conditions'], 'D18: dos páginas que se llaman igual no se confunden: ' . t_json( $card ) . $msg( $z ) );
$GLOBALS['meta'][ $old ]['_elementor_conditions'] = array();
$z = $K::execute( array( 'action' => 'update', 'id' => $old, 'where' => 'todo' ) );
check( ! empty( $z['sin_cambios'] ), 'D18: sin condiciones ya es todo el sitio: ' . $msg( $z ) );
$kind = new ReflectionMethod( $K, 'code_kind' );
if ( PHP_VERSION_ID < 80100 ) $kind->setAccessible( true );
check( false !== strpos( $kind->invoke( null, '<img src=x onerror=alert(1)>' ), 'JavaScript' ) && 'HTML o texto' === $kind->invoke( null, '<p>Hola</p>' ) && 'etiquetas que no se ven (meta)' === $kind->invoke( null, '<meta name="google-site-verification" content="abc">' ), 'D18: un onerror es un programa' );
// Un cambio que se cortó a la mitad conserva su copia: se puede regresar, y se dice.
$half = $mk( 'publish' );
$was  = $sn( $half );
$snap = new ReflectionMethod( $K, 'snapshot' );
$add  = new ReflectionMethod( $K, 'add' );
if ( PHP_VERSION_ID < 80100 ) foreach ( array( $snap, $add ) as $m ) $m->setAccessible( true );
$cut  = $add->invoke( null, array( 'kind' => 'switch', 'post' => $half, 'title' => 'GTM', 'was' => $snap->invoke( null, $half ), 'pending' => 1 ) );
$GLOBALS['meta'][ $half ]['_elementor_code'] = '';
list( $card, $done, $sent ) = $chat( $kn, array( 'action' => 'undo', 'change_id' => $cut ), $codes );
check( ! empty( $card['ack'] ) && false !== strpos( $card['text'], 'se quedó a la mitad' ) && 'ok' === ( $done['status'] ?? '' ) && $was === $sn( $half ), 'D18: uno que se cortó se recupera de su copia: ' . t_json( $card ?? $sent ) . t_json( $done ) . $sn( $half ) );
// Deshacer una fuente que ya es la de todo el sitio avisa como quitarla.
$font_id = wp_insert_post( array( 'post_type' => 'elementor_font', 'post_status' => 'publish', 'post_title' => 'Fina' ) );
$GLOBALS['meta'][ $font_id ]['elementor_font_files'] = array( array( 'font_weight' => '400' ) );
$GLOBALS['meta'][ $KIT ]['_elementor_page_settings'] = array( 'system_typography' => array( array( '_id' => 'text', 'title' => 'Texto', 'typography_font_family' => 'Fina' ) ) );
$add2 = new ReflectionMethod( $A, 'add' ); $h2 = new ReflectionMethod( $A, 'hash' );
if ( PHP_VERSION_ID < 80100 ) foreach ( array( $add2, $h2 ) as $m ) $m->setAccessible( true );
$fid  = $add2->invoke( null, array( 'kind' => 'add_font', 'post' => $font_id, 'type' => 'elementor_font', 'title' => 'Fina', 'pending' => 0, 'now' => $h2->invoke( null, array( array( 'font_weight' => '400' ) ) ) ) );
$ev   = $with( function () use ( $an, $fid ) { return t_ask( $an, array( 'action' => 'undo', 'change_id' => $fid ) ); } );
$card = t_card( $ev );
check( ! empty( $card['ack'] ) && false !== strpos( $card['text'], 'diseño general de todo tu sitio' ), 'D18: deshacer una fuente que ya usa todo el sitio lo avisa, con casilla: ' . t_json( $card ?? $ev ) );

/* ---------------- D19: quién lo usa, sin contar parecidos ni leer de más ---------------- */
$keep_all = array( $GLOBALS['posts'], $GLOBALS['meta'], $GLOBALS['d_classes'], $GLOBALS['d_tags'] );
$see = function ( array $thing, array $s, $where = 'el CSS de una página' ) use ( $U, $clear, $put ) { $clear(); $put( $where, $s ); return $U::used( $U::of( array( $thing ) )[0] ); };
$sans = array( 'kind' => 'font', 'id' => 'Sans' );
foreach ( array( 'font-family:Sans' => true, 'font-family: "Sans", serif' => true, "font-family:Arial,'Sans'!important" => true, 'font: 700 16px/1.5 Sans, serif' => true, 'font:italic 1rem Sans' => true, 'font-family:Open Sans' => false, 'font-family:"Open Sans"' => false, 'font-family:Sans Pro' => false, 'font-family:Exo 2 Sans' => false, 'font: 16px Open Sans, sans-serif' => false, 'font-family: sans-serif' => false ) as $css => $yes ) check( $yes === $see( $sans, array( 'css' => $css ) ), 'D19: «Sans» en «' . $css . '»: ' . ( $yes ? 'sí' : 'no' ) );
foreach ( array( 'Open Sans' => false, 'Sans' => true ) as $family => $yes ) foreach ( array( 'una pieza', 'el estilo propio de una pieza del editor nuevo', 'una variable' ) as $where ) check( $yes === $see( $sans, array( 'family' => $family ), $where ), "D19: «Sans» en $where con «{$family}»" );
foreach ( array( "L'Encre", 'Lino & Seda', 'Marca (Negra)', 'A+B/C', 'हिन्दी लिपि' ) as $family ) foreach ( array( 'una pieza', 'el estilo propio de una pieza del editor nuevo', 'los ajustes de una página' ) as $where ) check( $see( array( 'kind' => 'font', 'id' => $family ), array( 'family' => $family ), $where ), "D19: «{$family}» se cuenta en $where" );
// Lo que alguien puede haber escrito a mano: ante la duda, cuenta.
$uno = array( 'kind' => 'font', 'id' => 'Marca Uno' );
foreach ( array(
	'font:700 32px/normal Marca Uno,serif' => true, 'font:10svh Marca Uno' => true, 'font:italic 5cqw/1.2 Marca Uno' => true, 'font: calc(1rem + 2vw)/1.2 Marca Uno, serif' => true, 'font:700 xxx-large Marca Uno' => true,
	'font-family:/* la de la marca */Marca Uno/**/,serif' => true, 'font-family/**/:Marca/**/Uno' => true, 'font-family:Marca  Uno' => true, 'font-family:Marca\ Uno' => true, 'font-family:Marca\20 Uno' => true, '--titulos:Marca Uno' => true,
	'font-family:Marca Unos' => false, 'font:700 32px/normal La Marca Uno' => false, 'font-family:Marca/**/,Uno' => false,
) as $css => $yes ) check( $yes === $see( $uno, array( 'css' => $css ) ), 'D19: «Marca Uno» en «' . $css . '»: ' . ( $yes ? 'sí' : 'no' ) );
foreach ( array(
	'[vc_custom_heading google_fonts="font_family:Marca%20Uno%3Aregular%2C700|font_style:700"]' => true, '[vc_custom_heading google_fonts="font_family:Marca+Uno%3Aregular"]' => true,
	'<link href="https://letras.test/css2?family=Lato|Marca+Uno:wght@400&display=swap">' => true, '<font size=3 face="Marca Uno">x</font>' => true, '<p style="font-family:&#x27;Marca Uno&#x27;">x</p>' => true,
	"<script>jQuery('.x').css('font-family','Marca Uno')</script>" => true, '<p>Marca Uno es nuestra letra: Marca Uno</p>' => false, '<p style="font-family:Arial">Marca Uno</p>' => false,
) as $html => $yes ) check( $yes === $see( $uno, array( 'html' => $html ), 'el contenido de una entrada' ), 'D19: «Marca Uno» en ' . $html . ': ' . ( $yes ? 'sí' : 'no' ) );
foreach ( array( '<p style=font-family:Marca>x</p>' => true, '<p style=font-family:Marca class=y>x</p>' => true, '<p style=font-family:Marca hidden>x</p>' => true, '<p style=font-family:Marcas>Marca</p>' => false, '[vc_x google_fonts="font_family:Marca%3Aregular"]' => true ) as $html => $yes ) check( $yes === $see( array( 'kind' => 'font', 'id' => 'Marca' ), array( 'html' => $html ), 'una pieza HTML' ), 'D19: «Marca» en ' . $html . ': ' . ( $yes ? 'sí' : 'no' ) );
check( $see( array( 'kind' => 'font', 'id' => 'Ñandú Sans' ), array( 'css' => 'font-family:\d1 and\fa  Sans' ) ), 'D19: con los acentos escritos en clave' );
$set = array( 'kind' => 'icons', 'id' => 'ferreteria', 'prefix' => 'icon-', 'names' => array( 'llave', 'casa, hogar' ) );
foreach ( array( '<i class="icon-llave"></i>' => true, "<i class='x icon-hogar'></i>" => true, '<div class="icon-box">x</div>' => false, '<b class="icon-llavero">x</b>' => false, '<p>icon-llave</p>' => false ) as $html => $yes ) check( $yes === $see( $set, array( 'html' => $html ), 'una pieza HTML' ), 'D19: un ícono del conjunto por su nombre: ' . $html );
// Las páginas pesadas no vienen en la tanda: se leen de una en una, y se cuentan igual.
$clear();
for ( $i = 0; $i < 5; $i++ ) $put( 'una pieza', array( 'family' => 'Fina', 'title' => 1 === $i % 2 ? str_repeat( 'Fina ', 60000 ) : 'x' ) );
$GLOBALS['t_uses_big'] = 0;
$two = $U::of( array( array( 'kind' => 'font', 'id' => 'Fina' ), array( 'kind' => 'font', 'id' => 'Otra' ) ) );
check( 5 === $two[0]['count'] && ! $U::used( $two[1] ) && 2 === $GLOBALS['t_uses_big'], 'D19: las dos páginas pesadas se leen solas y se cuentan: ' . t_json( $two ) . $GLOBALS['t_uses_big'] );
list( $GLOBALS['posts'], $GLOBALS['meta'], $GLOBALS['d_classes'], $GLOBALS['d_tags'] ) = $keep_all;

/* ---------------- D20: nombres de fuentes ---------------- */
if ( ! class_exists( 'Elementor\Fonts' ) ) eval( 'namespace Elementor; class Fonts { public static function get_fonts() { return array_fill_keys( $GLOBALS["d_fonts"] ?? array(), "custom" ); } }' );
if ( ! class_exists( 'ElementorPro\Modules\AssetsManager\AssetTypes\Fonts\Custom_Fonts' ) ) eval( 'namespace ElementorPro\Modules\AssetsManager\AssetTypes\Fonts; class Custom_Fonts { public function save_meta( $id, $data ) { $name = str_replace( array( "&", "\'" ), array( "&#038;", "&#8217;" ), get_post( $id )->post_title ); $GLOBALS["meta"][ $id ]["elementor_font_files"] = $data["font_face"]; $GLOBALS["meta"][ $id ]["elementor_font_face"] = implode( "\n", array_map( function () use ( $name ) { return "@font-face {\n\tfont-family: \'" . $name . "\';\n\tfont-weight: 400;\n}"; }, $data["font_face"] ) ); } }' );
foreach ( array( 'wp_set_object_terms' => 'return true;', 'get_term_by' => 'return false;' ) as $fn => $body ) if ( ! function_exists( $fn ) ) eval( "function $fn( ...\$a ) { $body }" );
// Sin espacios, el editor nuevo no le pone comillas: uno con esos signos rompería los estilos de la pieza. No se crea.
foreach ( array( "L'Encre", "L'Amour", 'A(B', 'A(B)', 'A+B/C', 'Lino&Seda', '3Dimensiones' ) as $family ) {
	$r = $A::execute( array( 'action' => 'add_font', 'family' => $family, 'files' => array( array( 'file' => $ok ) ) ) );
	check( 400 === $stat( $r ) && false !== strpos( $msg( $r ), 'con espacio' ), "D20: «{$family}» no se crea, y dice qué nombre sí: " . $msg( $r ) );
}
// Una que ya estaba se lee, se elige en una pieza clásica y se quita.
$had = wp_insert_post( array( 'post_type' => 'elementor_font', 'post_status' => 'publish', 'post_title' => "L'Amour" ) );
$GLOBALS['meta'][ $had ]['elementor_font_files'] = array( array( 'font_weight' => '400', 'font_style' => 'normal' ) );
$GLOBALS['d_fonts'] = array( "L'Amour" );
check( false !== strpos( t_json( $A::execute( array( 'action' => 'get', 'id' => $had ) ) ), "L'Amour" ) && is_array( Digitalisimo_AI_Widget_Schema::value( $c( 'letra', 'font', 'x' ), "L'Amour" ) ), 'D20: la que ya estaba se lee y se elige' );
$r = $A::execute( array( 'action' => 'remove', 'id' => $had ) );
check( ! is_wp_error( $r ) && 'publish' !== get_post_status( $had ), 'D20: y se quita: ' . $msg( $r ) );
foreach ( array( "L'Encre Noire", 'Lino & Seda', 'Marca (Negra)', 'A+B C/D', 'हिन्दी लिपि', 'Encre-2' ) as $family ) {
	$r    = $A::execute( array( 'action' => 'add_font', 'family' => $family, 'files' => array( array( 'file' => $ok ) ) ) );
	$face = is_array( $r ) ? (string) $GLOBALS['meta'][ $r['id'] ]['elementor_font_face'] : '';
	$line = array( 'font-family: "' . $family . '";', "font-family: '" . $family . "';" );
	check( ! is_wp_error( $r ) && $family === get_post( $r['id'] )->post_title && ( false !== strpos( $face, $line[0] ) || ( false === strpos( $family, "'" ) && false !== strpos( $face, $line[1] ) ) ), "D20: «{$family}» se admite y su letra se llama igual en el CSS: " . $msg( $r ) . $face );
	$GLOBALS['d_fonts'][] = $family;
}
$fc = $c( 'letra', 'font', 'x' );
foreach ( array( "L'Encre Noire" => true, "L'Amour" => true, 'Lino & Seda' => true, 'हिन्दी लिपि' => true, "L'Otra" => false, 'Roboto Slab' => true ) as $family => $yes ) check( $yes === is_array( Digitalisimo_AI_Widget_Schema::value( $fc, $family ) ), "D20: elegir «{$family}»: " . ( $yes ? 'sí' : 'no está en el sitio' ) );
foreach ( array( 'A"; } body { x', "A'; } body {", 'A\\7d', 'A;B', 'A{B', 'A/*B', '(A', "'A", '<b>', "A\nB\"", 'A:B', 'A@B' ) as $family ) check( 400 === $stat( $A::execute( array( 'action' => 'add_font', 'family' => $family, 'files' => array( array( 'file' => $ok ) ) ) ) ) && ! is_array( Digitalisimo_AI_Widget_Schema::value( $fc, $family ) ), 'D20: nada que se salga de las comillas: ' . t_json( $family ) );

/* ---------------- D21: selectores ---------------- */
check( ! Digitalisimo_AI_Widget_Schema::is_css_selector( "[title=\"a\fb\"]" ) && ! Digitalisimo_AI_Widget_Schema::is_css_selector( "[title='a\fb']" ) && Digitalisimo_AI_Widget_Schema::is_css_selector( '[title="a b"]' ), 'D21: un salto de página adentro de las comillas las corta: no pasa' );
$IS = array( 'Digitalisimo_AI_Widget_Schema', 'is_css_selector' );
foreach ( array( '', 'h1.entry-title', 'h1.entry-title, .page > h1', '.a:not(.b, #c) h1', '[class*="entry-title"]', "main > [data-x='a b' i]::before", 'li:nth-child(2n+1) ~ p', '*', '.título', 'body.home h1:not([hidden])' ) as $sel ) check( $IS( $sel ), "D21: «{$sel}» sí" );
foreach ( array( 'h1{}body', '.a;}b', '.a,', '> h1', '.a >', 'h1:not(', 'h1:not(.a{})', '[class*="a}b"]', '[class*="a\\"]', '.a/**/b', '@import', '.a:not(:not(.b))x)', '[a="x"', 'url(x)', '.a\\7d', '</style>', '.a"b"', str_repeat( '.a', 160 ), array( 'x' ) ) as $sel ) check( ! $IS( $sel ), 'D21: ' . t_json( $sel ) . ' no' );
$t0 = microtime( true );
$IS( str_repeat( 'a ', 149 ) . '!' ); $IS( '.a:not(' . str_repeat( '.b,', 90 ) . '!' ); $IS( str_repeat( 'a-', 149 ) . '!' );
check( microtime( true ) - $t0 < 0.5, 'D21: uno malo no se atora: ' . round( microtime( true ) - $t0, 3 ) );
$GLOBALS['d_kit']['page_title_selector'] = $c( 'page_title_selector', 'text', 'settings-layout', array( 'selectors' => array( '' => '}{{VALUE}}{display: var(--page-title-display)' ) ) );
$bare3 = clone $GLOBALS['posts'][ $KIT ];
$bare3->ID = max( array_keys( $GLOBALS['posts'] ) ) + 1;
$GLOBALS['posts'][ $bare3->ID ] = $bare3;
$GLOBALS['meta'][ $bare3->ID ]  = array( '_elementor_page_settings' => array() );
$GLOBALS['d_kit_id'] = $bare3->ID;
foreach ( array( '.page > h1', 'h1:not(.x)', '[class*="entry-title"]' ) as $sel ) {
	$z = $D::execute( array( 'action' => 'set', 'settings' => array( 'page_title_selector' => $sel ) ) );
	check( ! is_wp_error( $z ) && $sel === $GLOBALS['meta'][ $bare3->ID ]['_elementor_page_settings']['page_title_selector'], "D21: «{$sel}» se guarda entero, también con el control de verdad (que lo mete al CSS): " . $msg( $z ) );
}
$had = $GLOBALS['users'][ get_current_user_id() ]['caps'];
$GLOBALS['users'][ get_current_user_id() ]['caps'] = array_values( array_diff( $had, array( 'unfiltered_html' ) ) );
$z = $D::execute( array( 'action' => 'set', 'settings' => array( 'page_title_selector' => '[class*="titulo"]' ) ) );
check( ! is_wp_error( $z ) && '[class*="titulo"]' === $GLOBALS['meta'][ $bare3->ID ]['_elementor_page_settings']['page_title_selector'], 'D21: también sin HTML libre: ' . $msg( $z ) );
$GLOBALS['users'][ get_current_user_id() ]['caps'] = $had;
$GLOBALS['d_kit_id'] = $KIT;

/* ---------------- D22: un conjunto de íconos que no sirve, con qué hacer ---------------- */
if ( class_exists( 'ZipArchive' ) ) {
	$conf = function ( array $more ) use ( $base ) { return $base( array( 'config.json' => json_encode( $more + array( 'name' => 'ferre', 'css_prefix_text' => 'fe-', 'glyphs' => array( array( 'css' => 'llave' ) ) ) ) ) ); };
	$ico2 = function ( $css ) use ( $font ) { return array( 'selection.json' => json_encode( array( 'metadata' => array( 'name' => 'icomoon' ), 'preferences' => array( 'fontPref' => array( 'prefix' => 'icon-' ) ), 'icons' => array( array( 'properties' => array( 'name' => 'home' ) ) ) ) ), 'style.css' => $css, 'fonts/icomoon.ttf' => $font( 'ttf' ) ); };
	foreach ( array(
		'Fontello con sufijo' => array( $conf( array( 'css_use_suffix' => true ) ), 'fontello-1/', 'Use as suffix' ),
		'Fontello sin nombre' => array( $conf( array( 'name' => '' ) ), 'fontello-1/', 'no tiene nombre' ),
		'IcoMoon con «i»'     => array( $ico2( str_replace( '[class^="icon-"], [class*=" icon-"]', 'i', $css2 ) ), '', 'Use attribute selectors' ),
	) as $what => $case ) {
		$r = $plan( $zip( 'guia.zip', $case[0], $case[1] ) );
		check( 400 === $stat( $r ) && false !== strpos( $msg( $r ), $case[2] ), "D22: $what: dice qué cambiar: " . $msg( $r ) );
	}
}
/* ---------------- D23: los ajustes de una ventana encendida no la dejan sin cómo cerrarla ---------------- */
$win = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Aviso de hoy' ) );
$one = array( 'close_button' => '', 'overlay' => 'yes', 'prevent_close_on_background_click' => 'yes', 'hide_title' => 'yes' );
$GLOBALS['meta'][ $win ] = array( '_elementor_edit_mode' => 'builder', '_elementor_template_type' => 'popup', '_elementor_data' => '[]', '_elementor_page_settings' => array( 'close_button' => 'yes' ) + $one );
$GLOBALS['d_kit'] += array( 'close_button' => $c( 'close_button', 'switcher', 'settings', array( 'default' => 'yes', 'return_value' => 'yes' ) ) );
$mid = serialize( $GLOBALS['meta'][ $win ] );
$z   = $D::execute( array( 'action' => 'set', 'post_id' => $win, 'settings' => array( 'close_button' => false ) ) );
check( 409 === $stat( $z ) && false !== strpos( $msg( $z ), 'sin cómo cerrarla' ) && $mid === serialize( $GLOBALS['meta'][ $win ] ), 'D23: quitarle el botón a una encendida, no, y no escribe: ' . $msg( $z ) );
get_post( $win )->post_status = 'draft';
$r   = $D::execute( array( 'action' => 'set', 'post_id' => $win, 'settings' => array( 'close_button' => false ) ) );
check( ! is_wp_error( $r ), 'D23: apagada, sí: ' . $msg( $r ) );
$z   = $D::execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
check( ! is_wp_error( $z ) && $mid === serialize( $GLOBALS['meta'][ $win ] ), 'D23: y se deshace idéntico: ' . $msg( $z ) );
$GLOBALS['meta'][ $win ]['_elementor_page_settings'] = $one;
$r   = $D::execute( array( 'action' => 'set', 'post_id' => $win, 'settings' => array( 'close_button' => true ) ) );
get_post( $win )->post_status = 'publish';
$z   = $D::execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' ) );
check( ! is_wp_error( $r ) && 409 === $stat( $z ) && 'yes' === $GLOBALS['meta'][ $win ]['_elementor_page_settings']['close_button'], 'D23: deshacer cuando ya está encendida, si la deja sin cierre, no: ' . $msg( $z ) );
// Si no se puede saber (una foto adentro), se pregunta: casilla y, por el MCP, segundo paso; también al deshacer, si no vuelve justo a como estaba.
$DES = 'digitalisimo-ia/builder-design';
$GLOBALS['meta'][ $win ]['_elementor_data'] = json_encode( array( array( 'id' => 'im00001', 'elType' => 'widget', 'widgetType' => 'image', 'settings' => array( 'image' => array( 'url' => 'https://x.test/a.jpg' ) ), 'elements' => array() ) ) );
$GLOBALS['meta'][ $win ]['_elementor_page_settings'] = array( 'close_button' => 'yes', 'overlay' => 'yes', 'hide_title' => 'yes' );
$off = array( 'action' => 'set', 'post_id' => $win, 'settings' => array( 'close_button' => false ) );
$mid = serialize( $GLOBALS['meta'][ $win ]['_elementor_page_settings'] );
$c2  = $D::card( $off );
check( ! empty( $c2['ack'] ) && false !== strpos( $c2['text'], 'No pude saber cuánto ocupa la ventana «Aviso de hoy» en un celular' ) && ! preg_match( '/digitalisimo-ia|[{}]/', $c2['text'] ), 'D23: quitarle el botón a una con una foto lleva casilla: ' . t_json( $c2 ) );
$r   = $run( $DES, $off );
check( true === ( $r['needs_confirmation'] ?? null ) && $mid === serialize( $GLOBALS['meta'][ $win ]['_elementor_page_settings'] ), 'D23: por el MCP, segundo paso sin escribir: ' . $msg( $r ) );
$r   = $run( $DES, $off + array( 'confirm_code' => $r['confirm_code'] ?? '' ) );
check( ! is_wp_error( $r ) && 'yes' !== ( $GLOBALS['meta'][ $win ]['_elementor_page_settings']['close_button'] ?? 'yes' ), 'D23: con el código, sí: ' . $msg( $r ) );
$c2  = $D::card( array( 'action' => 'set', 'post_id' => $win, 'settings' => array( 'hide_title' => false ) ) );
check( $c2 && empty( $c2['ack'] ), 'D23: otro ajuste después no vuelve a preguntar: ' . t_json( $c2 ) );
$r   = $D::execute( array( 'action' => 'set', 'post_id' => $win, 'settings' => array( 'close_button' => true ) ) );
$c2  = $D::card_filter( null, $DES, array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' ) );
check( $c2 && empty( $c2['ack'] ), 'D23: deshacer el que le puso su botón sólo vuelve a como ya estaba encendida, y ese cambio no preguntó: sin casilla: ' . $msg( $r ) . t_json( $c2 ) );
// Si entre tanto cambió la ventana, ya no vuelve a lo mismo: pregunta.
$GLOBALS['meta'][ $win ]['_elementor_data'] = str_replace( '}]', '},{"id":"im00002","elType":"widget","widgetType":"image","settings":{"image":{"url":"https://x.test/b.jpg"}},"elements":[]}]', $GLOBALS['meta'][ $win ]['_elementor_data'] );
$c2  = $D::card_filter( null, $DES, array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' ) );
check( ! empty( $c2['ack'] ) && false !== strpos( $c2['text'], 'No pude saber' ), 'D23: con otra foto puesta después, deshacer ese cambio sí pregunta: ' . t_json( $c2 ) );
// «Justo como estaba» es literal: lo que no se sabe medir puede haber cambiado sin que cambie lo que sí (falla con ebf46820).
$d_el  = function ( $type, array $set, $id = 'hh00001' ) { return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $set, 'elements' => array() ); };
$d_div = function ( $px ) use ( $d_el ) { return $d_el( 'html', array( 'html' => '<div style="height:' . $px . 'px">Aviso</div>' ) ); };
$d_tpl = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Lo de adentro' ) );
$GLOBALS['meta'][ $d_tpl ] = array( '_elementor_edit_mode' => 'builder', '_elementor_template_type' => 'section', '_elementor_data' => json_encode( array( $d_div( 50 ) ) ) );
foreach ( array(
	'un HTML de 50 a 1500 px'       => array( array( $d_div( 50 ) ), array(), function () use ( $win, $d_div ) { $GLOBALS['meta'][ $win ]['_elementor_data'] = json_encode( array( $d_div( 1500 ) ) ); } ),
	'su CSS, de un color a 100vh'   => array( array( $d_div( 50 ) ), array( 'custom_css' => 'selector{color:red}' ), function () use ( $win ) { $GLOBALS['meta'][ $win ]['_elementor_page_settings']['custom_css'] = 'selector .dialog-message{height:100vh}'; } ),
	'la plantilla que lleva'        => array( array( $d_el( 'template', array( 'template_id' => (string) $d_tpl ) ) ), array(), function () use ( $d_tpl, $d_div ) { $GLOBALS['meta'][ $d_tpl ]['_elementor_data'] = json_encode( array( $d_div( 1500 ) ) ); } ),
) as $what => $case ) {
	$GLOBALS['meta'][ $d_tpl ]['_elementor_data']        = json_encode( array( $d_div( 50 ) ) );
	$GLOBALS['meta'][ $win ]['_elementor_data']          = json_encode( $case[0] );
	$GLOBALS['meta'][ $win ]['_elementor_page_settings'] = array( 'close_button' => '', 'overlay' => 'yes', 'hide_title' => 'yes' ) + $case[1];
	$r  = $D::execute( array( 'action' => 'set', 'post_id' => $win, 'settings' => array( 'close_button' => true ) ) );
	$in = array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' );
	$c2 = $D::card_filter( null, $DES, $in );
	check( $c2 && empty( $c2['ack'] ), "D23: $what: sin cambios, deshacer no pregunta: " . $msg( $r ) . t_json( $c2 ) );
	$case[2]();
	$c2 = $D::card_filter( null, $DES, $in );
	check( ! empty( $c2['ack'] ) && false !== strpos( $c2['text'], 'No pude saber' ), "D23: $what: si cambió entre tanto, deshacer pregunta: " . t_json( $c2 ) );
	$z = $run( $DES, $in );
	check( true === ( $z['needs_confirmation'] ?? null ) && 'yes' === $GLOBALS['meta'][ $win ]['_elementor_page_settings']['close_button'], "D23: $what: y por el MCP, segundo paso sin escribir: " . t_json( $z ) );
}
foreach ( glob( $GLOBALS['d_up'] . '/*' ) as $f ) unlink( $f );
rmdir( $GLOBALS['d_up'] );
@unlink( sys_get_temp_dir() . '/digi-fuera-' . getmypid() . '.woff' );
echo "OK: $checks comprobaciones\n";
