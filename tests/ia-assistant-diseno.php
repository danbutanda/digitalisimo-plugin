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
	public function get_results( $q ) {
		if ( ! is_array( $q ) ) return array();
		$needles = array_map( function ( $n ) { return trim( $n, '%' ); }, preg_grep( '/^%.*%$/s', $q[1] ) );
		$out = array();
		foreach ( $GLOBALS['posts'] as $p ) {
			$raw = $GLOBALS['meta'][ $p->ID ]['_elementor_data'] ?? '';
			if ( 'trash' === $p->post_status || 'revision' === $p->post_type || ! is_string( $raw ) ) continue;
			foreach ( $needles as $n ) if ( false !== strpos( $raw, $n ) ) { $out[] = (object) array( 'ID' => $p->ID, 'post_title' => $p->post_title ); break; }
		}
		return $out;
	}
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
	'quitar uno en uso' => array( array( 'custom_colors' => array( array( '_id' => 'verde01', '_remove' => true ) ) ), '/que quedarán sin él/u', true ),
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
	$base = function ( array $more = array() ) use ( $font ) { return $more + array( 'config.json' => json_encode( array( 'name' => 'ferre', 'css_prefix_text' => 'fe-', 'glyphs' => array( array( 'css' => 'llave' ), array( 'css' => 'martillo' ) ) ) ), 'css/ferre.css' => "@font-face{src:url('../font/ferre.woff')}", 'font/ferre.woff' => $font( 'woff' ), 'demo.html' => '<script>1</script>' ); };
	$zip  = function ( $name, array $files, $top = 'fontello-1/' ) use ( $file ) { $z = new ZipArchive(); $p = $GLOBALS['d_up'] . '/tmp.zip'; @unlink( $p ); $z->open( $p, ZipArchive::CREATE ); foreach ( $files as $n => $b ) $z->addFromString( $top . $n, $b ); $z->close(); return $file( $name, file_get_contents( $p ) ); };
	$plan = function ( $id ) use ( $A ) { return $A::plan( array( 'action' => 'add_icons', 'file' => $id ) ); };
	$p    = $plan( $zip( 'bien.zip', $base() ) );
	check( is_array( $p ) && 2 === $p['icons']['count'] && 'fe-' === $p['icons']['prefix'], 'D10: un conjunto de Fontello se reconoce: ' . $msg( $p ) );
	$ico  = $plan( $zip( 'ico.zip', array( 'selection.json' => json_encode( array( 'metadata' => array( 'name' => 'icomoon' ), 'preferences' => array( 'fontPref' => array( 'prefix' => 'icon-' ) ), 'icons' => array( array( 'properties' => array( 'name' => 'home, casa' ) ) ) ) ), 'style.css' => 'a{}', 'fonts/icomoon.ttf' => $font( 'ttf' ) ), '' ) );
	check( is_array( $ico ) && 'icomoon' === $ico['icons']['kind'], 'D10: y uno de IcoMoon: ' . $msg( $ico ) );
	foreach ( array(
		'un programa'        => array( 'css/x.php' => 'x' ),
		'doble extensión'    => array( 'font/x.php.woff' => $font( 'woff' ) ),
		'.htaccess'          => array( '.htaccess' => 'x' ),
		'ruta hacia arriba'  => array( '../../x.css' => 'a{}' ),
		'CSS que carga'      => array( 'css/y.css' => '@import "https://malo.test/a.css";' ),
		'CSS de otro sitio'  => array( 'css/y.css' => 'a{background:url(//malo.test/a.png)}' ),
		'SVG con programa'   => array( 'font/ferre.svg' => '<svg onload="x()"></svg>' ),
		'fuente falsa'       => array( 'font/ferre.woff' => 'GIF89a' . str_repeat( 'x', 90 ) ),
		'nombre peligroso'   => array( 'config.json' => json_encode( array( 'name' => '../../../x', 'css_prefix_text' => 'a-', 'glyphs' => array( array( 'css' => 'b' ) ) ) ) ),
		'prefijo peligroso'  => array( 'config.json' => json_encode( array( 'name' => 'ferre', 'css_prefix_text' => '"><script>', 'glyphs' => array( array( 'css' => 'b' ) ) ) ) ),
		'ícono peligroso'    => array( 'config.json' => json_encode( array( 'name' => 'ferre', 'css_prefix_text' => 'a-', 'glyphs' => array( array( 'css' => '"onclick=' ) ) ) ) ),
	) as $what => $more ) {
		$r = $plan( $zip( 'malo.zip', $base( $more ) ) );
		check( 400 === $stat( $r ) && false !== strpos( $msg( $r ), 'no se puede usar' ), "D10: $what: el .zip entero se rechaza: " . $msg( $r ) );
	}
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
check( false !== strpos( $card['text'], '«marca»: no lo usa ninguna página' ) && ! empty( $card['server_input']['digitalisimo_seal'] ) && true === $card['undo'], 'D13: la tarjeta de una variable dice quién la usa y va sellada: ' . t_json( $card ) );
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
		$PG::before( $doc, array( 'settings' => array( 'post_status' => 'publish' ), 'elements' => array() ) );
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
foreach ( glob( $GLOBALS['d_up'] . '/*' ) as $f ) unlink( $f );
rmdir( $GLOBALS['d_up'] );
@unlink( sys_get_temp_dir() . '/digi-fuera-' . getmypid() . '.woff' );
echo "OK: $checks comprobaciones\n";
