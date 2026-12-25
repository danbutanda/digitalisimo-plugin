<?php
/**
 * IA Tools · el Asistente cambia CÓMO SE VE lo clásico del constructor y dice la verdad cuando algo se corta (revisión de
 * conversaciones del 2026-12-24; vale en cualquier sitio). Sin WordPress, con el constructor y el modelo simulados; con los
 * reales, tests/playground/ia-classic-style.sh.
 *   E1  read_style lista las piezas clásicas (también contenedores) y da los ajustes de diseño de una con su valor por
 *       dispositivo, los colores del sitio y cuánto ocupa el menú; nada de CSS, clases ni ajustes avanzados;
 *   E2  «el menú en una sola línea con letra más chica»: una tarjeta en llano, nada antes del sí, y después sólo cambian esas
 *       claves de esa pieza (las demás, byte por byte), con la tipografía del sitio copiada para que sólo cambie el tamaño;
 *   E3  por dispositivo, colores ligados a los del sitio, contenedores, vuelta al valor de fábrica y esconder;
 *   E4  lo que no se admite: CSS, claves inventadas o peligrosas, unidades «custom», letra ilegible, opciones que no existen,
 *       un ajuste que no haría nada, un dispositivo que ese ajuste no tiene;
 *   E5  deshacer deja todo como estaba, también los colores y la tipografía del sitio; «ya se ve así» no es un error;
 *   V3  manage-elements sobre una pieza clásica se dice ANTES de la tarjeta, con la herramienta que sí puede; en un borrador
 *       (sin tarjeta) el rechazo también lo dice; lo del constructor nuevo sigue igual;
 *   C1  una acción cortada: `check` la cierra comparando lo pedido con lo guardado: «sí quedó» o «no quedó», sin que la
 *       persona escriba, y el turno sigue; con la conversación tomada no escribe nada; un mensaje nuevo hace lo mismo;
 *   C2  update-page-settings y manage-elements también se comprueban; lo que puede hacer algo fuera del documento queda como
 *       desconocido, nunca inventado;
 *   C3  la misma acción cortada dos veces no se propone igual una tercera; otra herramienta sí; si sale bien, se olvida;
 *   L1  una vista previa nunca anula los enlaces anteriores salvo que la persona lo pida (y entonces, con tarjeta);
 *   I1  las instrucciones mandan a la vía de lo clásico antes de decir que no se puede.
 * Falla con el código de main 0921fa88 (IA Tools 1.0.111). Uso: php tests/ia-assistant-estilo-clasico.php
 */
$tool = 'classic-content';
require __DIR__ . '/ia-assistant-agent/cambios.php';
require __DIR__ . '/ia-assistant-agent/elementor-clasico.php';
if ( ! function_exists( 'delete_post_meta' ) ) {
	function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; }
}

/* ---------------- El constructor: un menú, un contenedor y el kit, como los reales ---------------- */
$slider = function ( $name, $tab, array $more = array() ) { return digi_fake_control( $name, 'slider', $tab, $more + array( 'size_units' => array( 'px', 'em', 'rem', 'custom' ), 'is_responsive' => true, 'responsive' => array(), 'default' => array( 'unit' => 'px', 'size' => '', 'sizes' => array() ) ) ); };
$group  = function ( $name, $type, array $more = array() ) { return digi_fake_control( 'menu_typography_' . $name, $type, 'style', $more + array( 'groupPrefix' => 'menu_typography_', 'groupType' => 'typography', 'section' => 'section_style', 'condition' => array( 'menu_typography_typography!' => '' ) ) ); };
$base   = digi_fake_advanced() + array(
	'custom_css'    => digi_fake_control( 'custom_css', 'code', 'advanced' ),
	'_padding'      => digi_fake_control( '_padding', 'dimensions', 'advanced', array( 'size_units' => array( 'px', '%', 'custom' ), 'is_responsive' => true ) ),
	'_z_index'      => digi_fake_control( '_z_index', 'number', 'advanced' ),
	'hide_mobile'   => digi_fake_control( 'hide_mobile', 'switcher', 'advanced', array( 'return_value' => 'hidden-mobile' ) ),
);
$digi_wm->types['digitalisimo-nav-menu'] = new \Elementor\Fake_Widget(
	array(
		'section_layout'                => digi_fake_control( 'section_layout', 'section', 'content', array( 'label' => 'Diseño' ) ),
		'section_style'                 => digi_fake_control( 'section_style', 'section', 'style', array( 'label' => 'Menú principal' ) ),
		'menu'                          => digi_fake_control( 'menu', 'select', 'content', array( 'options' => array( 'principal' => 'Principal' ), 'default' => 'principal' ) ),
		'layout'                        => digi_fake_control( 'layout', 'select', 'content', array( 'options' => array( 'horizontal' => 'Horizontal', 'vertical' => 'Vertical' ), 'default' => 'horizontal', 'label' => 'Disposición', 'section' => 'section_layout' ) ),
		'menu_nowrap'                   => digi_fake_control( 'menu_nowrap', 'switcher', 'content', array( 'return_value' => 'nowrap', 'default' => '', 'condition' => array( 'layout' => 'horizontal' ), 'label' => 'Una sola línea', 'section' => 'section_layout' ) ),
		'align_items'                   => digi_fake_control( 'align_items', 'choose', 'content', array( 'options' => array( 'start' => array(), 'center' => array(), 'end' => array() ) ) ),
		'menu_typography_typography'    => digi_fake_control( 'menu_typography_typography', 'popover_toggle', 'style', array( 'global' => array( 'default' => 'globals/typography?id=primary' ), 'groupPrefix' => 'menu_typography_', 'groupType' => 'typography' ) ),
		'menu_typography_font_family'   => $group( 'font_family', 'font' ),
		'menu_typography_font_size'     => $slider( 'menu_typography_font_size', 'style', $group( 'font_size', 'slider', array( 'label' => 'Tamaño' ) ) ),
		'menu_typography_font_weight'   => $group( 'font_weight', 'select', array( 'options' => array( '' => 'x', '400' => 'x', '700' => 'x' ), 'label' => 'Grosor' ) ),
		'color_menu_item'               => digi_fake_control( 'color_menu_item', 'color', 'style', array( 'label' => 'Color del texto', 'section' => 'section_style', 'global' => array( 'default' => 'globals/colors?id=text' ) ) ),
		'padding_horizontal_menu_item'  => $slider( 'padding_horizontal_menu_item', 'style', array( 'label' => 'Relleno horizontal', 'section' => 'section_style' ) ),
		'menu_space_between'            => $slider( 'menu_space_between', 'style', array( 'label' => 'Separación', 'section' => 'section_style' ) ),
		'hover_animation'               => digi_fake_control( 'hover_animation', 'select', 'style', array( 'options' => array( 'grow' => 'x' ) ) ),
	) + $base
);
class Fake_Elements_Manager {
	public $types = array();
	public function get_element_types( $name = null ) { return $this->types[ $name ] ?? null; }
}
$els = new Fake_Elements_Manager();
$els->types['container'] = new \Elementor\Fake_Widget(
	array(
		'content_width'  => digi_fake_control( 'content_width', 'select', 'layout', array( 'options' => array( 'boxed' => 'x', 'full' => 'x' ), 'default' => 'boxed' ) ),
		'width'          => $slider( 'width', 'layout', array( 'size_units' => array( 'px', '%' ), 'condition' => array( 'content_width' => 'full' ) ) ),
		'flex_direction' => digi_fake_control( 'flex_direction', 'choose', 'layout', array( 'options' => array( 'row' => array(), 'column' => array() ), 'is_responsive' => true ) ),
		'flex_wrap'      => digi_fake_control( 'flex_wrap', 'choose', 'layout', array( 'options' => array( 'nowrap' => array(), 'wrap' => array() ), 'is_responsive' => true ) ),
		'flex_gap'       => digi_fake_control( 'flex_gap', 'gaps', 'layout', array( 'size_units' => array( 'px', 'em' ), 'is_responsive' => true ) ),
		'background_background' => digi_fake_control( 'background_background', 'choose', 'style', array( 'options' => array( 'classic' => array(), 'gradient' => array() ) ) ),
		'background_color' => digi_fake_control( 'background_color', 'color', 'style', array( 'condition' => array( 'background_background' => array( 'classic', 'gradient' ) ) ) ),
		'padding'        => digi_fake_control( 'padding', 'dimensions', 'advanced', array( 'size_units' => array( 'px', '%', 'custom' ), 'is_responsive' => true ) ),
		'css_classes'    => digi_fake_control( 'css_classes', 'text', 'advanced' ),
	)
);
\Elementor\Plugin::$instance->elements_manager = $els;
add_filter( 'digitalisimo_ai_classic_style_site', function () {
	return array(
		'colors' => array( 'text' => array( 'nombre' => 'Texto', 'color' => '#222222' ), 'accent' => array( 'nombre' => 'Acento', 'color' => '#ff6600' ) ),
		'fonts'  => array( 'primary' => array( '_id' => 'primary', 'typography_typography' => 'custom', 'typography_font_family' => 'Lato', 'typography_font_size' => array( 'unit' => 'px', 'size' => 18, 'sizes' => array() ), 'typography_font_weight' => '700' ) ),
	);
} );
function wp_get_nav_menu_items_fake( $titles ) { $GLOBALS['menu_items']['principal'] = array_map( function ( $t ) { return (object) array( 'title' => $t, 'menu_item_parent' => 0 ); }, $titles ); }
wp_get_nav_menu_items_fake( array( 'Inicio', 'Servicios', 'Productos', 'Nosotros', 'Preguntas', 'Contacto' ) );

/* La cabecera: un contenedor con el menú, un título clásico y uno del constructor nuevo. */
$cab = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Cabecera principal' ) );
$GLOBALS['meta'][ $cab ]['_elementor_template_type'] = 'header';
$GLOBALS['meta'][ $cab ]['_elementor_edit_mode']     = 'builder';
$tree = array(
	array(
		'id' => 'caja001', 'elType' => 'container', 'settings' => array( 'css_classes' => 'fija' ),
		'elements' => array(
			array( 'id' => 'menu001', 'elType' => 'widget', 'widgetType' => 'digitalisimo-nav-menu', 'settings' => array( 'menu' => 'principal', 'custom_css' => 'selector{color:red}' ), 'elements' => array() ),
			array( 'id' => 'titu001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Mi negocio & más', 'x' => 1.0, 'vacio' => new stdClass() ), 'elements' => array() ),
			array( 'id' => 'nuev001', 'elType' => 'widget', 'widgetType' => 'e-heading', 'settings' => array( 'title' => 'Nuevo' ), 'elements' => array() ),
		),
	),
);
$GLOBALS['meta'][ $cab ]['_elementor_data'] = json_encode( $tree, JSON_PRESERVE_ZERO_FRACTION );
$data  = function ( $id = null ) use ( $cab ) { return (string) $GLOBALS['meta'][ $id ? $id : $cab ]['_elementor_data']; };
$node  = function ( $el, $id = null ) use ( $data ) { $n = Digitalisimo_AI_Assistant_Tools::tree_find( json_decode( $data( $id ), true ), $el ); return $n['settings'] ?? null; };
add_filter( 'digitalisimo_ai_assistant_document_tree', function ( $tree, $id ) use ( $data ) { return isset( $GLOBALS['meta'][ $id ]['_elementor_data'] ) ? json_decode( $data( $id ), true ) : $tree; }, 10, 2 );
Digitalisimo_AI_Classic_Content::register();
$name  = 'digitalisimo-ia-classic-content';
$run   = function ( array $in ) use ( $cab ) { return Digitalisimo_AI_Classic_Content::execute( $in + array( 'post_id' => $cab ) ); };
$plan  = function ( $el, array $changes ) use ( $cab ) { return Digitalisimo_AI_Classic_Content::plan( array( 'action' => 'style', 'post_id' => $cab, 'element_id' => $el, 'changes' => $changes ) ); };
$code  = function ( $e ) { return is_wp_error( $e ) ? str_replace( 'digitalisimo_ia_classic_content_', '', $e->get_error_code() ) : 'PASÓ'; };
$clean = $data();

/* ---------------- E1 ---------------- */
$list = $run( array( 'action' => 'read_style' ) );
check( is_array( $list ) && array( 'caja001', 'menu001', 'titu001' ) === array_column( $list['piezas'] ?? array(), 'element_id' ) && 'caja001' === ( $list['piezas'][1]['dentro_de'] ?? '' ) && ! empty( $list['se_ve_en_todo_el_sitio'] ), 'E1: read_style lista las piezas clásicas, también el contenedor, y no las nuevas: ' . t_json( is_wp_error( $list ) ? $list->get_error_message() : $list ) );
$read = $run( array( 'action' => 'read_style', 'element_id' => 'menu001' ) );
$aj   = $read['ajustes'] ?? array();
check( '18px (tipografía del sitio)' === ( $aj['menu_typography_font_size']['desktop'] ?? '' ) && 'Menú principal · Tamaño' === $aj['menu_typography_font_size']['que'], 'E1: el tamaño de letra vigente es el de la tipografía del sitio: ' . t_json( $aj['menu_typography_font_size'] ?? null ) );
check( false !== strpos( $aj['color_menu_item']['desktop'] ?? '', '#222222 (color del sitio «Texto», id text)' ) && 'Acento #ff6600' === ( $read['colores_del_sitio']['accent'] ?? '' ), 'E1: el color dice de dónde sale, y van los del sitio' );
check( isset( $aj['menu_nowrap'], $aj['layout'], $aj['align_items'], $aj['_padding'], $aj['hide_mobile'] ) && 'horizontal | vertical' === $aj['layout']['admite'] && 'medida (px em rem)' === $aj['menu_space_between']['admite'], 'E1: con lo que admite cada uno, sin la unidad libre «custom»' );
check( ! array_intersect( array( 'custom_css', '_css_classes', '_element_id', '_attributes', '_z_index', 'hover_animation', 'menu' ), array_keys( $aj ) ), 'E1: nada de CSS, clases, id, atributos, posición ni animaciones: ' . implode( ' ', array_keys( $aj ) ) );
check( preg_match( '/los 6 enlaces de este menú ocupan más o menos \d+ px/', $read['nota'] ?? '' ), 'E1: y cuánto ocupa el menú en una línea: ' . ( $read['nota'] ?? '' ) );
check( $clean === $data(), 'E1: leer no cambia nada' );
$entry = array( 'name' => 'digitalisimo-ia/classic-content', 'annotations' => array( 'readonly' => false, 'destructive' => false ), 'schema' => Digitalisimo_AI_Classic_Content::definition()['input_schema'] );
check( 'read' === Digitalisimo_AI_Assistant_Tools::kind( $entry, array( 'action' => 'read_style' ) ) && 'write' === Digitalisimo_AI_Assistant_Tools::kind( $entry, array( 'action' => 'style' ) ), 'E1: read_style corre sola; style, con tarjeta' );

/* ---------------- E2 ---------------- */
$changes = array( array( 'key' => 'menu_nowrap', 'value' => true ), array( 'key' => 'menu_typography_font_size', 'value' => '13px' ), array( 'key' => 'padding_horizontal_menu_item', 'value' => 10 ) );
$ev      = t_ask( $name, array( 'action' => 'style', 'post_id' => $cab, 'element_id' => 'menu001', 'changes' => $changes ), 'pon el menú en una sola fila y con la letra más chica para que quepa' );
$card    = t_card( $ev );
check( $card && 'Voy a poner el menú en una sola línea, con letra de 13 px (antes 18 px) y espacio a los lados de cada enlace de 10 px, en la cabecera «Cabecera principal». Es parte de todo tu sitio: se verá en todas las páginas que lo usan.' === $card['text'], 'E2: la tarjeta, en llano: ' . ( $card['text'] ?? t_json( t_sent() ) ) );
check( $card && $card['undo'] && 3 === count( $card['details'] ) && $clean === $data(), 'E2: se puede deshacer, trae sus detalles y nada cambió todavía: ' . t_json( $card['details'] ?? null ) );
$step = t_yes( $ev );
$s    = $node( 'menu001' );
check( 'ok' === ( $step['status'] ?? '' ) && 'nowrap' === ( $s['menu_nowrap'] ?? '' ) && array( 'unit' => 'px', 'size' => 13, 'sizes' => array() ) === ( $s['menu_typography_font_size'] ?? null ) && 10 === ( $s['padding_horizontal_menu_item']['size'] ?? 0 ), 'E2: quedó guardado: ' . t_json( $s ) );
check( 'custom' === ( $s['menu_typography_typography'] ?? '' ) && 'Lato' === ( $s['menu_typography_font_family'] ?? '' ) && '700' === ( $s['menu_typography_font_weight'] ?? '' ), 'E2: la letra conserva la familia y el grosor del sitio: sólo cambia el tamaño' );
check( 'selector{color:red}' === $s['custom_css'] && 'principal' === $s['menu'], 'E2: lo demás de esa pieza sigue igual' );
$cut = function ( $json ) { return substr( $json, (int) strpos( $json, '"id":"titu001"' ) ); };
check( $cut( $clean ) === $cut( $data() ) && 'fija' === $node( 'caja001' )['css_classes'], 'E2: las demás piezas, byte por byte' );
check( false !== strpos( t_json( t_sent() ), 'px de ancho en computadora (letra de 13 px)' ), 'E2: el resultado le dice al modelo cuánto ocupa ahora' );

/* ---------------- E5: deshacer y «ya se ve así» ---------------- */
$again = $plan( 'menu001', $changes );
check( 'nothing' === $code( $again ) && null !== Digitalisimo_AI_Assistant_Tools::already_so( $again ), 'E5: lo mismo otra vez es «ya se ve así», no un error' );
$undo = $run( array( 'action' => 'undo' ) );
check( ! is_wp_error( $undo ) && json_decode( $clean, true ) === json_decode( $data(), true ), 'E5: deshacer deja el menú como estaba: ' . t_json( $node( 'menu001' ) ) );

/* ---------------- E3 ---------------- */
$p = $plan( 'menu001', array( array( 'key' => 'menu_typography_font_size', 'value' => '15px' ), array( 'key' => 'menu_typography_font_size', 'value' => 14, 'device' => 'mobile' ), array( 'key' => 'color_menu_item', 'value' => 'accent' ), array( 'key' => 'align_items', 'value' => 'left' ), array( 'key' => 'hide_mobile', 'value' => true ) ) );
$card = Digitalisimo_AI_Classic_Content::card( array( 'action' => 'style', 'post_id' => $cab, 'element_id' => 'menu001', 'changes' => array( array( 'key' => 'menu_typography_font_size', 'value' => '15px' ), array( 'key' => 'menu_typography_font_size', 'value' => 14, 'device' => 'mobile' ), array( 'key' => 'color_menu_item', 'value' => 'accent' ), array( 'key' => 'align_items', 'value' => 'left' ), array( 'key' => 'hide_mobile', 'value' => true ) ) ) );
check( is_array( $p ) && false !== strpos( $card['text'], 'alineado a la izquierda y escondido en celular' ) && false !== strpos( $card['text'], 'letra de 15 px en computadora' ) && false !== strpos( $card['text'], 'letra de 14 px en celular' ) && false !== strpos( $card['text'], 'letra en el color «Acento» de tu sitio' ), 'E3: por dispositivo y con el color del sitio, en llano: ' . ( $card['text'] ?? $code( $p ) ) );
$done = $run( array( 'action' => 'style', 'element_id' => 'menu001', 'changes' => array( array( 'key' => 'color_menu_item', 'value' => '#FF6600' ), array( 'key' => 'menu_typography_font_size_mobile', 'value' => '14px' ) ) ) );
$s    = $node( 'menu001' );
check( ! is_wp_error( $done ) && 'globals/colors?id=accent' === ( $s['__globals__']['color_menu_item'] ?? '' ) && 14 === ( $s['menu_typography_font_size_mobile']['size'] ?? 0 ), 'E3: un color igual a uno del sitio queda ligado a él, y la clave con dispositivo vale: ' . t_json( $s ) );
$run( array( 'action' => 'style', 'element_id' => 'menu001', 'changes' => array( array( 'key' => 'color_menu_item', 'value' => 'rgba(0,0,0,.5)' ) ) ) );
check( 'rgba(0,0,0,.5)' === $node( 'menu001' )['color_menu_item'] && ! isset( $node( 'menu001' )['__globals__'] ), 'E3: un color propio deja de seguir al del sitio' );
$run( array( 'action' => 'undo' ) );
check( 'globals/colors?id=accent' === ( $node( 'menu001' )['__globals__']['color_menu_item'] ?? '' ) && '' === $node( 'menu001' )['color_menu_item'], 'E5: deshacer devuelve el color del sitio' );
$run( array( 'action' => 'undo' ) );
check( json_decode( $clean, true ) === json_decode( $data(), true ), 'E5: y el cambio anterior también' );
$done = $run( array( 'action' => 'style', 'element_id' => 'caja001', 'changes' => array( array( 'key' => 'content_width', 'value' => 'full' ), array( 'key' => 'width', 'value' => '90%' ), array( 'key' => 'flex_wrap', 'value' => 'nowrap' ), array( 'key' => 'flex_gap', 'value' => '10px 20px' ), array( 'key' => 'padding', 'value' => '5px 12px', 'device' => 'tablet' ), array( 'key' => 'background_color', 'value' => 'text' ) ) ) );
$c    = $node( 'caja001' );
check( ! is_wp_error( $done ) && '%' === $c['width']['unit'] && 'nowrap' === $c['flex_wrap'] && array( '10', '20' ) === array( $c['flex_gap']['row'], $c['flex_gap']['column'] ) && array( '5', '12', '5', '12' ) === array( $c['padding_tablet']['top'], $c['padding_tablet']['right'], $c['padding_tablet']['bottom'], $c['padding_tablet']['left'] ) && 'classic' === $c['background_background'] && 'fija' === $c['css_classes'], 'E3: el contenedor: ancho, una fila, separación, relleno en tableta y fondo: ' . t_json( is_wp_error( $done ) ? $done->get_error_message() : $c ) );
$run( array( 'action' => 'style', 'element_id' => 'caja001', 'changes' => array( array( 'key' => 'flex_wrap', 'value' => '' ) ) ) );
check( ! isset( $node( 'caja001' )['flex_wrap'] ), 'E3: un valor vacío vuelve al de fábrica' );
$GLOBALS['meta'][ $cab ]['_elementor_data'] = $clean;

/* ---------------- E4 ---------------- */
foreach ( array(
	'custom_css'    => array( 'custom_css', 'selector{display:none}', 'unknown_key' ),
	'clase'         => array( '_css_classes', 'x', 'unknown_key' ),
	'z-index'       => array( '_z_index', 5, 'unknown_key' ),
	'animación'     => array( 'hover_animation', 'grow', 'unknown_key' ),
	'inventada'     => array( 'letra_grande', '20px', 'unknown_key' ),
	'CSS en medida' => array( 'menu_space_between', 'calc(1px);}body{display:none', 'bad_value' ),
	'custom'        => array( 'menu_space_between', array( 'size' => 'calc(1px)', 'unit' => 'custom' ), 'bad_value' ),
	'unidad'        => array( 'menu_space_between', '10vh', 'bad_value' ),
	'negativa'      => array( 'menu_space_between', '-5px', 'bad_value' ),
	'enorme'        => array( 'menu_space_between', '90000px', 'bad_value' ),
	'ilegible'      => array( 'menu_typography_font_size', '4px', 'bad_value' ),
	'opción'        => array( 'layout', 'circular', 'bad_value' ),
	'color'         => array( 'color_menu_item', 'red;}body{display:none}', 'bad_value' ),
	'interruptor'   => array( 'menu_nowrap', 'quizá', 'bad_value' ),
) as $what => $case ) {
	check( $case[2] === $code( $plan( 'menu001', array( array( 'key' => $case[0], 'value' => $case[1] ) ) ) ), 'E4: no pasa: ' . $what . ' (' . $code( $plan( 'menu001', array( array( 'key' => $case[0], 'value' => $case[1] ) ) ) ) . ')' );
}
check( 'hidden' === $code( $plan( 'menu001', array( array( 'key' => 'layout', 'value' => 'vertical' ), array( 'key' => 'menu_nowrap', 'value' => true ) ) ) ), 'E4: una línea en un menú vertical no haría nada: se dice' );
check( 'hidden' === $code( $e = $plan( 'caja001', array( array( 'key' => 'width', 'value' => '50%' ) ) ) ) && false !== strpos( $e->get_error_message(), 'content_width: full' ), 'E4: y de qué depende un ajuste que no cuenta' );
check( 'bad_device' === $code( $plan( 'menu001', array( array( 'key' => 'layout', 'value' => 'vertical', 'device' => 'mobile' ) ) ) ), 'E4: un ajuste que no es por dispositivo' );
check( 'atomic' === $code( $plan( 'nuev001', array( array( 'key' => 'layout', 'value' => 'x' ) ) ) ), 'E4: una pieza nueva se manda a manage-elements' );
\Elementor\Core\Frontend\Performance::$optimize = true;
check( 'unsafe_context' === $code( $plan( 'menu001', $changes ) ), 'E4: cerrado si los controles no dicen su pestaña' );
\Elementor\Core\Frontend\Performance::$optimize = false;
class Fake_Role_Manager { public $no = array(); public function user_can( $what ) { return ! in_array( $what, $this->no, true ); } }
\Elementor\Plugin::$instance->role_manager     = new Fake_Role_Manager();
\Elementor\Plugin::$instance->role_manager->no = array( 'design' );
$only = array( 'action' => 'style', 'post_id' => $cab, 'element_id' => 'menu001', 'changes' => $changes );
check( 'forbidden' === $code( Digitalisimo_AI_Classic_Content::permission( $only ) ) && true === Digitalisimo_AI_Classic_Content::permission( array( 'action' => 'update', 'post_id' => $cab, 'element_id' => 'titu001', 'changes' => array( array( 'key' => 'title', 'value' => 'Otro' ) ) ) ), 'E4: un rol que sólo edita contenido no cambia el diseño, y el contenido sí' );
\Elementor\Plugin::$instance->role_manager->no = array();
check( true === Digitalisimo_AI_Classic_Content::permission( $only ), 'E4: con permiso de diseño, sí' );
check( $clean === $data(), 'E4: nada de eso cambió nada' );

/* ---------------- V3: antes de la tarjeta ---------------- */
$GLOBALS['element_runs'] = array(); $GLOBALS['settings_runs'] = array(); $GLOBALS['die'] = '';
$ann = array( 'annotations' => array( 'readonly' => false, 'destructive' => true ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) );
wp_register_ability( 'elementor/manage-elements', array( 'label' => 'Elementos', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'operations' => array( 'type' => 'array' ) ) ), 'permission_callback' => '__return_true_fake', 'execute_callback' => function ( $in ) {
	$GLOBALS['element_runs'][] = $in;
	return array( 'status' => 'error', 'results' => array_map( function ( $op, $i ) { return array( 'index' => $i, 'action' => $op['action'], 'status' => 'error', 'code' => 'elementor_v3_not_supported', 'message' => 'Legacy V3 element cannot be modified through this MCP. Edit V3 elements directly in the Elementor editor.' ); }, $in['operations'], array_keys( $in['operations'] ) ) );
}, 'meta' => $ann ) );
function __return_true_fake() { return current_user_can( 'edit_posts' ); }
$op  = function ( $id, array $more = array() ) { return $more + array( 'action' => 'update', 'element_id' => $id, 'style' => 'font-size: 13px;' ); };
$ev  = t_ask( 'digitalisimo-manage-elements', array( 'post_id' => $cab, 'operations' => array( $op( 'menu001' ) ) ), 'reduce la letra del menú' );
$got = t_sent();
check( ! t_of( $ev, 'confirm' ) && array() === $GLOBALS['element_runs'] && 'error' === ( $got['estado'] ?? '' ), 'V3: sobre una pieza clásica no sale tarjeta ni se ejecuta nada' );
check( false !== strpos( $got['error'] ?? '', 'digitalisimo-ia-classic-content' ) && false !== strpos( $got['error'], 'read_style' ) && false !== strpos( $got['error'], '«menu001» (digitalisimo-nav-menu)' ) && false === strpos( $got['error'], 'editor' ), 'V3: y al modelo se le dice con qué sí: ' . ( $got['error'] ?? '' ) );
t_ask( 'digitalisimo-manage-elements', array( 'post_id' => $cab, 'operations' => array( $op( 'nuev001' ), $op( 'titu001', array( 'action' => 'delete' ) ) ) ), 'quita el título' );
check( false !== strpos( t_sent()['error'] ?? '', 'hide_desktop' ) && false !== strpos( t_sent()['error'], 'vuelve a proponerlos aquí sin éstas' ), 'V3: quitar lo clásico no se puede (esconderlo sí), y lo demás se propone aparte: ' . ( t_sent()['error'] ?? '' ) );
$ev = t_ask( 'digitalisimo-manage-elements', array( 'post_id' => $cab, 'operations' => array( $op( 'nuev001' ) ) ), 'cambia el título nuevo' );
check( 1 === count( t_of( $ev, 'confirm' ) ), 'V3: con piezas nuevas la tarjeta sale como siempre' );
$bulk = Digitalisimo_AI_Assistant_Tools::bulk( array( 'status' => 'error', 'results' => array( array( 'index' => 0, 'status' => 'error', 'code' => 'elementor_v3_not_supported', 'message' => 'Legacy V3 element cannot be modified. Edit it directly in the Elementor editor.' ) ) ), array( 'operations' => array( $op( 'x' ) ) ), 'elementor/manage-elements' );
check( false !== strpos( $bulk['error'] ?? '', 'digitalisimo-ia-classic-content' ) && false === stripos( $bulk['error'], 'editor' ), 'V3: en un borrador (sin tarjeta) el rechazo también manda a la vía de lo clásico: ' . ( $bulk['error'] ?? '' ) );

/* ---------------- C1: una acción cortada ---------------- */
$A = 'Digitalisimo_AI_Assistant';
/** Confirma una tarjeta y «muere» en el momento `$when` (before: antes de guardar; after: después): lo guardado es lo de ese instante. */
$die = function ( array $ev, $when ) use ( $cab ) {
	$card = t_card( $ev ); $cid = (int) $ev[0]['id'];
	$GLOBALS['snap'] = null;
	$before = $GLOBALS['meta'];
	$grab   = function ( $e ) use ( $when ) { if ( 'running' === $e['type'] ) { $GLOBALS['snap'] = $GLOBALS['meta']; } };
	add_action( 'digitalisimo_ai_assistant_event', $grab );
	$GLOBALS['script'] = array( 'Listo.' );
	t_route( 'rest_confirm', t_req( array( 'conversation' => $cid, 'action' => $card['id'], 'decision' => 'approve', 'explicit' => ! empty( $card['ack'] ) ? '1' : '' ) ) );
	$GLOBALS['hooks']['digitalisimo_ai_assistant_event'] = array();
	$saved = $GLOBALS['meta'];
	check( is_array( $GLOBALS['snap'] ), 'C1: la pantalla recibe «running» antes de ejecutar' );
	$GLOBALS['meta'] = $GLOBALS['snap'];
	if ( 'after' === $when ) {
		foreach ( $saved as $id => $m ) { if ( $id !== $cid ) { $GLOBALS['meta'][ $id ] = $m; } }
	}
	return $cid;
};
$style = function ( $px ) use ( $cab ) { return array( 'action' => 'style', 'post_id' => $cab, 'element_id' => 'menu001', 'changes' => array( array( 'key' => 'menu_nowrap', 'value' => true ), array( 'key' => 'menu_typography_font_size', 'value' => $px . 'px' ) ) ); };
$cid = $die( t_ask( $name, $style( 13 ), 'pon el menú en una fila' ), 'after' );
$view = $A::rest_conversation( new WP_REST_Request( array( 'id' => $cid ) ) )->data;
check( 'running' === ( $view['pending'][0]['state'] ?? '' ), 'C1: tras el corte, la acción quedó a medias' );
$slot = Digitalisimo_AI_Assistant_Guard::lock( 'c' . $cid );
$ev   = t_route( 'rest_check', t_req( array( 'conversation' => $cid ) ) );
check( 'running' === ( t_of( $ev, 'check' )[0]['state'] ?? '' ) && false !== strpos( t_of( $ev, 'check' )[0]['text'], 'ya aparece guardado' ) && 'running' === $A::rest_conversation( new WP_REST_Request( array( 'id' => $cid ) ) )->data['pending'][0]['state'], 'C1: con la conversación tomada, dice lo que ya se ve y no escribe nada' );
Digitalisimo_AI_Assistant_Guard::unlock( $slot );
$GLOBALS['script'] = array( 'Quedó en una sola línea.' );
$ev   = t_route( 'rest_check', t_req( array( 'conversation' => $cid ) ) );
$said = implode( ' | ', array_map( function ( $e ) { return $e['message']['text'] ?? ''; }, t_of( $ev, 'message' ) ) );
check( 'settled' === ( t_of( $ev, 'check' )[0]['state'] ?? '' ) && 'ok' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ) && false !== strpos( $said, 'sí quedó guardado' ) && false !== strpos( $said, 'Quedó en una sola línea.' ), 'C1: sin que la persona escriba, el servidor dice que sí quedó y el turno sigue: ' . $said );
$sent = t_sent();
check( true === ( $sent['datos']['comprobado'] ?? null ) && false !== strpos( $sent['nota'] ?? '', 'SÍ quedó' ) && ! $A::rest_conversation( new WP_REST_Request( array( 'id' => $cid ) ) )->data['pending'], 'C1: el modelo recibe lo comprobado, no «no se sabe»: ' . t_json( $sent ) );
check( 'none' === ( t_of( t_route( 'rest_check', t_req( array( 'conversation' => $cid ) ) ), 'check' )[0]['state'] ?? '' ), 'C1: preguntar otra vez: no hay nada a medias' );
$GLOBALS['meta'][ $cab ]['_elementor_data'] = $clean;
$cid = $die( t_ask( $name, $style( 12 ), 'pon el menú en una fila' ), 'before' );
$GLOBALS['script'] = array( 'No quedó; te lo propongo de otra forma.' );
$ev   = t_route( 'rest_check', t_req( array( 'conversation' => $cid ) ) );
$said = implode( ' | ', array_map( function ( $e ) { return $e['message']['text'] ?? ''; }, t_of( $ev, 'message' ) ) );
check( 'error' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ) && false !== strpos( $said, 'el cambio no quedó. Tu sitio sigue como estaba.' ) && false !== strpos( t_sent()['nota'] ?? '', 'NO quedó' ) && $clean === $data(), 'C1: cortada antes de guardar: no quedó, y se dice: ' . $said );
$cid = $die( t_ask( $name, $style( 11 ), 'pon el menú en una fila' ), 'after' );
$GLOBALS['script'] = array( 'Sí, ya quedó.' );
$ev   = t_route( 'rest_message', t_req( array( 'message' => '¿ya quedó?', 'conversation' => $cid ) ) );
check( 'ok' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ) && false !== strpos( t_json( $ev ), 'sí quedó guardado' ), 'C1: si la persona escribe antes, también se comprueba' );
$GLOBALS['meta'][ $cab ]['_elementor_data'] = $clean;

/* ---------------- C2: las demás ---------------- */
$K = 'Digitalisimo_AI_Assistant_Cut';
$v = function ( $name, array $in, callable $do ) use ( $K ) { $e = array( 'name' => $name, 'ability' => new WP_Ability( $name, array( 'permission_callback' => function () { return true; } ) ), 'schema' => array( 'type' => 'object' ), 'wrapped' => false, 'annotations' => array() ); $p = $K::proof( $name, $in ); $do(); return $K::verdict( $e, $in, $p ); };
$set = array( 'post_id' => $cab, 'settings' => array( 'custom_css' => "selector{color:red}\n", 'hide_title' => 'yes' ) );
check( 'no' === $v( 'elementor/update-page-settings', $set, function () {} ), 'C2: ajustes de página que no se guardaron' );
check( 'yes' === $v( 'elementor/update-page-settings', $set, function () use ( $cab ) { $GLOBALS['meta'][ $cab ]['_elementor_page_settings'] = array( 'custom_css' => 'selector{color:red}', 'hide_title' => 'yes', 'otro' => 1 ); } ), 'C2: y los que sí' );
check( null === $v( 'elementor/update-page-settings', array( 'post_id' => $cab, 'settings' => array( 'hide_title' => 'no', 'custom_css' => 'b{}' ) ), function () use ( $cab ) { $GLOBALS['meta'][ $cab ]['_elementor_page_settings'] = array( 'hide_title' => 'no' ); } ), 'C2: a medias no se inventa' );
$ops = array( 'post_id' => $cab, 'operations' => array( array( 'action' => 'update', 'element_id' => 'nuev001', 'settings' => array( 'title' => 'Otro' ) ) ) );
check( 'no' === $v( 'elementor/manage-elements', $ops, function () {} ) && 'yes' === $v( 'elementor/manage-elements', $ops, function () use ( $cab, $clean ) { $GLOBALS['meta'][ $cab ]['_elementor_data'] = str_replace( '"Nuevo"', '"Otro"', $clean ); } ), 'C2: los elementos de una página' );
$GLOBALS['meta'][ $cab ]['_elementor_data'] = $clean;
check( null === $v( 'demo/mandar-correo', array( 'post_id' => $cab ), function () {} ), 'C2: lo que puede hacer algo fuera del documento queda como desconocido' );

/* ---------------- C3: dos cortes ---------------- */
wp_register_ability( 'elementor/update-page-settings', array( 'label' => 'Ajustes', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'settings' => array( 'type' => 'object' ) ) ), 'permission_callback' => '__return_true_fake', 'execute_callback' => function ( $in ) { $GLOBALS['settings_runs'][] = $in; return array( 'success' => true ); }, 'meta' => $ann ) );
$css = function ( $n ) use ( $cab ) { return array( 'post_id' => $cab, 'settings' => array( 'custom_css' => 'nav{font-size:' . $n . 'px}' ) ); };
unset( $GLOBALS['meta'][ $cab ]['_elementor_page_settings'] );
$cid = 0;
foreach ( array( 13, 12 ) as $n ) {
	$ev = t_ask( 'digitalisimo-update-page-settings', $css( $n ), 'arregla el menú', $cid );
	check( null !== t_card( $ev ), 'C3: el intento con ' . $n . ' px sale con su tarjeta' );
	$cid = $die( $ev, 'before' );
	$GLOBALS['script'] = array( 'No quedó.' );
	t_route( 'rest_check', t_req( array( 'conversation' => $cid ) ) );
}
$ev = t_ask( 'digitalisimo-update-page-settings', $css( 11 ), 'inténtalo otra vez', $cid );
check( ! t_of( $ev, 'confirm' ) && 'skipped' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ) && false !== strpos( t_sent()['error'] ?? '', 'ya se cortó 2 veces' ) && false !== strpos( t_sent()['error'], 'digitalisimo-ia-classic-content' ), 'C3: la tercera igual no se propone: se le manda por otro camino: ' . ( t_sent()['error'] ?? '' ) );
$ev = t_ask( $name, $style( 13 ), 'por el otro camino', $cid );
check( null !== t_card( $ev ), 'C3: la otra herramienta sí' );
$msgs = array( array( 'role' => 'tool', 'time' => time(), 'cut' => array( 'key' => $K::key( 'elementor/update-page-settings', $css( 1 ) ), 'verdict' => 'no' ) ) );
check( $K::twice( array( 'messages' => array( $msgs[0], $msgs[0] ) ), 'elementor/update-page-settings', $css( 9 ) ) && ! $K::twice( array( 'messages' => array( $msgs[0], $msgs[0] ) ), 'elementor/update-page-settings', array( 'post_id' => $cab + 1, 'settings' => array() ) ) && ! $K::twice( array( 'messages' => array( $msgs[0], $msgs[0], array( 'cut' => array( 'verdict' => 'yes' ) + $msgs[0]['cut'] ) + $msgs[0] ) ), 'elementor/update-page-settings', $css( 9 ) ) && ! $K::twice( array( 'messages' => array( array( 'time' => 1 ) + $msgs[0], $msgs[0] ) ), 'elementor/update-page-settings', $css( 9 ) ), 'C3: cuenta por documento, se olvida si salió bien y con el tiempo' );

/* ---------------- L1: la vista previa ---------------- */
$GLOBALS['previews'] = array();
wp_register_ability( 'elementor/create-preview-link', array( 'label' => 'Vista previa', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'expires_in_minutes' => array( 'type' => 'integer' ), 'revoke_previous_links' => array( 'type' => 'boolean' ) ) ), 'permission_callback' => '__return_true_fake', 'execute_callback' => function ( $in ) { $GLOBALS['previews'][] = $in; return array( 'url' => 'https://sitio.test/?v=1' ); }, 'meta' => $ann ) );
$link = array( 'post_id' => $cab, 'revoke_previous_links' => true, 'expires_in_minutes' => 1440 );
$ev   = t_ask( 'digitalisimo-create-preview-link', $link, 'déjame ver cómo quedó la cabecera' );
check( ! t_of( $ev, 'confirm' ) && array( array( 'post_id' => $cab, 'expires_in_minutes' => 60 ) ) === $GLOBALS['previews'], 'L1: para verla ella: sin tarjeta, corta y sin anular nada: ' . t_json( $GLOBALS['previews'] ) );
$pend = function ( array $ev ) { return Digitalisimo_AI_Assistant_History::get( (int) $ev[0]['id'], 1 )['pending'][0]['call']['input'] ?? null; };
$ev   = t_ask( 'digitalisimo-create-preview-link', $link, 'hazme un enlace para mandárselo a mi socio' );
check( null !== t_card( $ev ) && ! isset( $pend( $ev )['revoke_previous_links'] ) && 1440 === $pend( $ev )['expires_in_minutes'], 'L1: para compartir: con tarjeta, con su vigencia y sin anular los anteriores' );
$ev   = t_ask( 'digitalisimo-create-preview-link', $link, 'mándame la vista previa de la cabecera' );
check( null === t_card( $ev ), 'L1: «mándame la vista previa» es para ella: sin tarjeta' );
foreach ( array( 'anula los enlaces de antes y dame uno nuevo', 'dame otro y que los links anteriores ya no sirvan', 'cancela la vista previa que compartí y haz otra' ) as $said ) {
	$ev = t_ask( 'digitalisimo-create-preview-link', $link, $said );
	check( null !== t_card( $ev ) && true === ( $pend( $ev )['revoke_previous_links'] ?? null ), 'L1: si ella lo pide, sí, con tarjeta: «' . $said . '»' );
}

/* ---------------- I1 ---------------- */
$sys = $A::system_prompt();
foreach ( array( 'digitalisimo-ia/classic-content (read_style y style), nunca CSS', 'Pruébalo antes de decir que no puedes o de mandar al editor o al equipo', 'el sitio comprueba si quedó y te lo dice', 'Cortado dos veces, usa otra herramienta' ) as $piece ) {
	check( false !== strpos( $sys, $piece ), 'I1: las instrucciones dicen «' . $piece . '»' );
}
echo ( $GLOBALS['fallas'] ?? 0 ) ? 'FALLAS: ' . $GLOBALS['fallas'] . "\n" : "OK ia-assistant-estilo-clasico: {$checks} comprobaciones\n";
