<?php
/**
 * IA Tools · el Asistente cambia CÓMO SE VE lo clásico del constructor y dice la verdad cuando algo se corta (revisión de
 * conversaciones del 2026-12-24; vale en cualquier sitio). Sin WordPress, con el constructor y el modelo simulados; con los
 * reales, tests/playground/ia-classic-style.sh.
 *   E1  read_style lista las piezas clásicas (también contenedores) y da los ajustes de diseño de una con su valor por
 *       dispositivo, los colores del sitio y cuánto ocupa el menú; nada de CSS, clases ni ajustes avanzados;
 *   E2  varios ajustes de un menú juntos: una tarjeta en llano, nada antes del sí, y después sólo cambian esas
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
 *   C4  «no quedó» sólo si todo sigue idéntico: un cambio parcial de una lista o un mapa, la dirección, el orden, los
 *       comentarios o la imagen de la entrada se reconocen; que una pieza se corra por su vecina no cuenta como hecho;
 *   C5  mientras el proceso original pueda seguir vivo no se concluye «no quedó»; un error que no es un corte no dice «se cortó»;
 *   L1  una vista previa sin tarjeta nunca anula los enlaces anteriores; si el modelo pide anularlos, sale la tarjeta que lo
 *       dice, sin adivinar por las palabras de la persona; si no se anulan, el resultado dice que siguen abiertos;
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
$ev      = t_ask( $name, array( 'action' => 'style', 'post_id' => $cab, 'element_id' => 'menu001', 'changes' => $changes ), 'menú en una línea, letra de 13' );
$card    = t_card( $ev );
check( $card && 'Voy a poner el menú en una sola línea en computadora, con letra de 13 px (antes 18 px) y espacio a los lados de cada enlace de 10 px, en la cabecera «Cabecera principal». Es parte de todo tu sitio: se verá en todas las páginas que lo usan.' === $card['text'], 'E2: la tarjeta, en llano: ' . ( $card['text'] ?? t_json( t_sent() ) ) );
check( $card && $card['undo'] && 3 === count( $card['details'] ) && $clean === $data(), 'E2: se puede deshacer, trae sus detalles y nada cambió todavía: ' . t_json( $card['details'] ?? null ) );
$step = t_yes( $ev );
$s    = $node( 'menu001' );
check( 'ok' === ( $step['status'] ?? '' ) && 'nowrap' === ( $s['menu_nowrap'] ?? '' ) && array( 'unit' => 'px', 'size' => 13, 'sizes' => array() ) === ( $s['menu_typography_font_size'] ?? null ) && 10 === ( $s['padding_horizontal_menu_item']['size'] ?? 0 ), 'E2: quedó guardado: ' . t_json( $s ) );
check( 'custom' === ( $s['menu_typography_typography'] ?? '' ) && 'Lato' === ( $s['menu_typography_font_family'] ?? '' ) && '700' === ( $s['menu_typography_font_weight'] ?? '' ), 'E2: la letra conserva la familia y el grosor del sitio: sólo cambia el tamaño' );
check( 'selector{color:red}' === $s['custom_css'] && 'principal' === $s['menu'], 'E2: lo demás de esa pieza sigue igual' );
$cut = function ( $json ) { return substr( $json, (int) strpos( $json, '"id":"titu001"' ) ); };
check( $cut( $clean ) === $cut( $data() ) && 'fija' === $node( 'caja001' )['css_classes'], 'E2: las demás piezas, byte por byte' );
check( false !== strpos( t_json( t_sent() ), 'px de ancho en computadora (letra de 13 px)' ), 'E2: el resultado le dice al modelo cuánto ocupa ahora' );
check( false !== strpos( t_json( t_sent() ), 'menu_nowrap sólo cuenta en computadora' ), 'E2: y que en tableta y celular el menú sí puede pasar a otra fila' );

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
$run( array( 'action' => 'style', 'element_id' => 'menu001', 'changes' => array( array( 'key' => 'menu_nowrap', 'value' => true ) ) ) );
$one = $data();
$run( array( 'action' => 'style', 'element_id' => 'menu001', 'changes' => array( array( 'key' => 'menu_space_between', 'value' => '4px' ) ) ) );
// El proceso murió después de anotar la copia para deshacer y antes de guardar.
$log = get_option( Digitalisimo_AI_Classic_Content::CHANGES, array() );
$top = key( array_filter( $log, function ( $r ) { return 'menu_space_between' === ( $r['records'][0]['key'] ?? '' ) || false !== strpos( t_json( $r['records'] ?? '' ), 'menu_space_between' ); } ) );
if ( null !== $top ) { $log[ $top ]['pending'] = 1; update_option( Digitalisimo_AI_Classic_Content::CHANGES, $log ); }
$GLOBALS['meta'][ $cab ]['_elementor_data'] = $one;
$gone = $run( array( 'action' => 'undo', 'change_id' => $log[ $top ]['id'] ?? '' ) );
check( 'never_saved' === $code( $gone ) && false === strpos( $gone->get_error_message(), 'alguien' ), 'E5: y pedido por su id, dice que nunca se guardó, no que alguien lo cambió: ' . ( is_wp_error( $gone ) ? $gone->get_error_message() : 'PASÓ' ) );
$undo = $run( array( 'action' => 'undo' ) );
check( null !== $top && ! is_wp_error( $undo ) && json_decode( $clean, true ) === json_decode( $data(), true ), 'E5: un cambio que se cortó antes de guardarse no estorba: «deshaz lo último» llega al anterior: ' . ( is_wp_error( $undo ) ? $undo->get_error_message() : t_json( $undo ) ) );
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
$styled = $run( $only );
$texted = $run( array( 'action' => 'update', 'element_id' => 'titu001', 'changes' => array( array( 'key' => 'title', 'value' => 'Otro' ) ) ) );
\Elementor\Plugin::$instance->role_manager->no = array( 'design' );
check( 'forbidden' === $code( Digitalisimo_AI_Classic_Content::permission( array( 'action' => 'undo', 'change_id' => $styled['change_id'] ) ) ) && true === Digitalisimo_AI_Classic_Content::permission( array( 'action' => 'undo', 'change_id' => $texted['change_id'] ) ), 'E4: ese rol tampoco deshace un cambio de diseño; uno de contenido, sí' );
\Elementor\Plugin::$instance->role_manager->no = array();
$GLOBALS['meta'][ $cab ]['_elementor_data'] = $clean;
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
$ev  = t_ask( 'digitalisimo-manage-elements', array( 'post_id' => $cab, 'operations' => array( $op( 'menu001' ) ) ), 'letra del menú a 13' );
$got = t_sent();
check( ! t_of( $ev, 'confirm' ) && array() === $GLOBALS['element_runs'] && 'error' === ( $got['estado'] ?? '' ), 'V3: sobre una pieza clásica no sale tarjeta ni se ejecuta nada' );
check( false !== strpos( $got['error'] ?? '', 'digitalisimo-ia-classic-content' ) && false !== strpos( $got['error'], 'read_style' ) && false !== strpos( $got['error'], '«menu001» (digitalisimo-nav-menu)' ) && false === strpos( $got['error'], 'editor' ), 'V3: y al modelo se le dice con qué sí: ' . ( $got['error'] ?? '' ) );
t_ask( 'digitalisimo-manage-elements', array( 'post_id' => $cab, 'operations' => array( $op( 'nuev001' ), $op( 'titu001', array( 'action' => 'delete' ) ) ) ), 'quita el título' );
check( false !== strpos( t_sent()['error'] ?? '', 'hide_desktop' ) && false !== strpos( t_sent()['error'], 'vuelve a proponerlos aquí sin éstas' ), 'V3: quitar lo clásico no se puede (esconderlo sí), y lo demás se propone aparte: ' . ( t_sent()['error'] ?? '' ) );
$ev = t_ask( 'digitalisimo-manage-elements', array( 'post_id' => $cab, 'operations' => array( $op( 'nuev001' ) ) ), 'cambia el título nuevo' );
check( 1 === count( t_of( $ev, 'confirm' ) ), 'V3: con piezas nuevas la tarjeta sale como siempre' );
$bulk = Digitalisimo_AI_Assistant_Tools::bulk( array( 'status' => 'error', 'results' => array( array( 'index' => 0, 'status' => 'error', 'code' => 'elementor_v3_not_supported', 'message' => 'Legacy V3 element cannot be modified. Edit it directly in the Elementor editor.' ) ) ), array( 'operations' => array( $op( 'x' ) ) ), 'elementor/manage-elements' );
check( false !== strpos( $bulk['error'] ?? '', 'digitalisimo-ia-classic-content' ) && false === stripos( $bulk['error'], 'editor' ), 'V3: en un borrador (sin tarjeta) el rechazo también manda a la vía de lo clásico: ' . ( $bulk['error'] ?? '' ) );

foreach ( array( 'sin destino' => array( array(), 'new_parent_id' ), 'a uno que no existe' => array( array( 'new_parent_id' => 'nada999' ), 'no existe en ese documento' ), 'dentro de sí misma' => array( array( 'new_parent_id' => 'nuev001' ), 'dentro de sí misma' ) ) as $what => $case ) {
	$ev = t_ask( 'digitalisimo-manage-elements', array( 'post_id' => $cab, 'operations' => array( array( 'action' => 'move', 'element_id' => 'nuev001' ) + $case[0] ) ), 'mueve el título nuevo' );
	check( ! t_of( $ev, 'confirm' ) && false !== strpos( t_sent()['error'] ?? '', $case[1] ), 'V3: mover ' . $what . ' se dice antes de la tarjeta: ' . ( t_sent()['error'] ?? 'SALIÓ LA TARJETA' ) );
}
foreach ( array( 'una acción que no existe' => array( array( 'action' => 'resize', 'element_id' => 'nuev001' ), 'no existe' ), 'un update vacío' => array( array( 'action' => 'update', 'element_id' => 'nuev001', 'settings' => array() ), 'qué cambiar' ), 'sin la pieza' => array( array( 'action' => 'delete' ), 'element_id' ) ) as $what => $case ) {
	$ev = t_ask( 'digitalisimo-manage-elements', array( 'post_id' => $cab, 'operations' => array( $case[0] ) ), 'cambia el título nuevo' );
	check( ! t_of( $ev, 'confirm' ) && false !== strpos( t_sent()['error'] ?? '', $case[1] ), 'V3: ' . $what . ' se dice antes de la tarjeta: ' . ( t_sent()['error'] ?? 'SALIÓ LA TARJETA' ) );
}
$ev = t_ask( 'digitalisimo-manage-elements', array( 'post_id' => $cab, 'operations' => array( array( 'action' => 'move', 'element_id' => 'nuev001', 'new_parent_id' => 'document' ) ) ), 'mueve el título nuevo' );
check( 1 === count( t_of( $ev, 'confirm' ) ), 'V3: mover al primer nivel sí sale con su tarjeta' );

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
$cid = $die( t_ask( $name, $style( 13 ), 'menú en una línea' ), 'after' );
$view = $A::rest_conversation( new WP_REST_Request( array( 'id' => $cid ) ) )->data;
check( 'running' === ( $view['pending'][0]['state'] ?? '' ), 'C1: tras el corte, la acción quedó a medias' );
$slot = Digitalisimo_AI_Assistant_Guard::lock( 'c' . $cid );
$ev   = t_route( 'rest_check', t_req( array( 'conversation' => $cid ) ) );
check( 'running' === ( t_of( $ev, 'check' )[0]['state'] ?? '' ) && false !== strpos( t_of( $ev, 'check' )[0]['text'], 'ya aparece guardado' ) && 'running' === $A::rest_conversation( new WP_REST_Request( array( 'id' => $cid ) ) )->data['pending'][0]['state'], 'C1: con la conversación tomada, dice lo que ya se ve y no escribe nada' );
check( true === ( t_of( $ev, 'check' )[0]['saved'] ?? null ), 'C1: y avisa a la pantalla que ya está, para que se suelte' );
Digitalisimo_AI_Assistant_Guard::unlock( $slot );
$GLOBALS['script'] = array( 'Quedó en una sola línea.' );
$ev   = t_route( 'rest_check', t_req( array( 'conversation' => $cid ) ) );
$said = implode( ' | ', array_map( function ( $e ) { return $e['message']['text'] ?? ''; }, t_of( $ev, 'message' ) ) );
check( 'settled' === ( t_of( $ev, 'check' )[0]['state'] ?? '' ) && 'ok' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ) && false !== strpos( $said, 'sí quedó guardado' ) && false !== strpos( $said, 'Quedó en una sola línea.' ), 'C1: sin que la persona escriba, el servidor dice que sí quedó y el turno sigue: ' . $said );
$sent = t_sent();
check( true === ( $sent['datos']['comprobado'] ?? null ) && false !== strpos( $sent['nota'] ?? '', 'SÍ quedó' ) && ! $A::rest_conversation( new WP_REST_Request( array( 'id' => $cid ) ) )->data['pending'], 'C1: el modelo recibe lo comprobado, no «no se sabe»: ' . t_json( $sent ) );
check( 'none' === ( t_of( t_route( 'rest_check', t_req( array( 'conversation' => $cid ) ) ), 'check' )[0]['state'] ?? '' ), 'C1: preguntar otra vez: no hay nada a medias' );
$GLOBALS['meta'][ $cab ]['_elementor_data'] = $clean;
$cid = $die( t_ask( $name, $style( 12 ), 'menú en una línea' ), 'before' );
$GLOBALS['script'] = array( 'No quedó; te lo propongo de otra forma.' );
$ev   = t_route( 'rest_check', t_req( array( 'conversation' => $cid ) ) );
$said = implode( ' | ', array_map( function ( $e ) { return $e['message']['text'] ?? ''; }, t_of( $ev, 'message' ) ) );
check( 'error' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ) && false !== strpos( $said, 'el cambio no quedó. Tu sitio sigue como estaba.' ) && false !== strpos( t_sent()['nota'] ?? '', 'NO quedó' ) && $clean === $data(), 'C1: cortada antes de guardar: no quedó, y se dice: ' . $said );
$cid = $die( t_ask( $name, $style( 11 ), 'menú en una línea' ), 'after' );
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

/* ---------------- C4: «no» sólo si nada cambió ---------------- */
$S  = 'elementor/update-page-settings';
$ps = function ( $x ) use ( $cab ) { $GLOBALS['meta'][ $cab ]['_elementor_page_settings'] = $x; };
$colors = function ( $first ) { return array( 'system_colors' => array( array( '_id' => 'primary', 'title' => 'P', 'color' => $first ), array( '_id' => 'text', 'title' => 'T', 'color' => '#222222' ) ), '__globals__' => array( 'a' => 'globals/colors?id=text' ) ); };
$ps( $colors( '#111111' ) );
check( 'yes' === $v( $S, array( 'post_id' => $cab, 'settings' => array( 'system_colors' => array( array( '_id' => 'primary', 'color' => '#C8102E' ) ) ) ), function () use ( $ps, $colors ) { $ps( $colors( '#C8102E' ) ); } ), 'C4: un solo color de la lista del sitio, ya guardado, es «sí»' );
check( null === $v( $S, array( 'post_id' => $cab, 'settings' => array( 'system_colors' => array( array( '_id' => 'primary', 'color' => '#00FF00' ) ) ) ), function () use ( $ps, $colors ) { $ps( $colors( '#00EE00' ) ); } ), 'C4: guardado con otro valor (el sitio lo ajustó): no se sabe, nunca «no»' );
check( 'yes' === $v( $S, array( 'post_id' => $cab, 'settings' => array( '__globals__' => array( 'b' => 'globals/colors?id=accent' ) ) ), function () use ( $ps ) { $ps( array( '__globals__' => array( 'a' => 'globals/colors?id=text', 'b' => 'globals/colors?id=accent' ) ) ); } ), 'C4: una clave de un mapa que ya tenía otras' );
foreach ( array( 'post_name' => 'nueva-direccion', 'menu_order' => 5, 'comment_status' => 'closed' ) as $key => $value ) {
	check( 'yes' === $v( $S, array( 'post_id' => $cab, 'settings' => array( $key => $value ) ), function () use ( $cab, $key, $value ) { $GLOBALS['posts'][ $cab ]->$key = $value; } ), 'C4: ' . $key . ' guardado en la entrada es «sí»' );
	check( null === $v( $S, array( 'post_id' => $cab, 'settings' => array( $key => 'x' . $value, 'hide_title' => 'zz' ) ), function () use ( $cab, $key ) { $GLOBALS['posts'][ $cab ]->$key = 'otro'; } ), 'C4: ' . $key . ' cambió a otra cosa: no se sabe' );
}
check( 'yes' === $v( $S, array( 'post_id' => $cab, 'settings' => array( 'post_featured_image' => array( 'id' => 77 ) ) ), function () use ( $cab ) { $GLOBALS['meta'][ $cab ]['_thumbnail_id'] = '77'; } ), 'C4: la imagen destacada' );
check( null === $v( $S, array( 'post_id' => $cab, 'settings' => array( 'site_name' => 'Otro' ) ), function () {} ), 'C4: lo que se guarda fuera del documento (el nombre del sitio) no se deduce de él' );
$two = json_decode( $clean, true );
foreach ( array( 'nuev002', 'nuev003' ) as $n ) { $two[0]['elements'][] = array( 'id' => $n, 'elType' => 'widget', 'widgetType' => 'e-heading', 'settings' => array( 'title' => $n ), 'elements' => array() ); }
$GLOBALS['meta'][ $cab ]['_elementor_data'] = json_encode( $two );
$lot  = array( 'post_id' => $cab, 'operations' => array( array( 'action' => 'delete', 'element_id' => 'nuev002' ), array( 'action' => 'update', 'element_id' => 'nuev003', 'settings' => array( 'title' => 'Z' ) ) ) );
$less = $two; array_splice( $less[0]['elements'], 3, 1 );
check( null === $v( 'elementor/manage-elements', $lot, function () use ( $cab, $less ) { $GLOBALS['meta'][ $cab ]['_elementor_data'] = json_encode( $less ); } ), 'C4: se quitó una y la otra sólo se corrió de lugar: no es «sí quedó»' );
$GLOBALS['meta'][ $cab ]['_elementor_data'] = json_encode( $two );
$less[0]['elements'][3]['settings']['title'] = 'Z';
check( 'yes' === $v( 'elementor/manage-elements', $lot, function () use ( $cab, $less ) { $GLOBALS['meta'][ $cab ]['_elementor_data'] = json_encode( $less ); } ), 'C4: con las dos hechas, sí' );
$GLOBALS['meta'][ $cab ]['_elementor_data'] = $clean;
unset( $GLOBALS['meta'][ $cab ]['_elementor_page_settings'], $GLOBALS['meta'][ $cab ]['_thumbnail_id'] );

// Quitar o vaciar no es «ya está guardado»: lo que la herramienta reemplaza entero tiene que quedar igual, no contenido.
$was = array( 'active_breakpoints' => array( 'viewport_mobile', 'viewport_tablet', 'viewport_laptop' ), 'filas' => array( array( '_id' => 'x1', 't' => 'uno' ), array( '_id' => 'x2', 't' => 'dos' ) ), 'mapa' => array( 'a' => 1, 'b' => 2 ), 'custom_colors' => array( array( '_id' => 'a1', 'color' => '#111' ), array( '_id' => 'b2', 'color' => '#222' ) ), '__globals__' => array( 'a' => 'x', 'b' => 'y' ) );
foreach ( array(
	'quitar un punto de quiebre' => array( array( 'active_breakpoints' => array( 'viewport_mobile', 'viewport_tablet' ) ), array( 'active_breakpoints' => array( 'viewport_mobile', 'viewport_tablet' ) ) ),
	'vaciar una lista'           => array( array( 'active_breakpoints' => array() ), array( 'active_breakpoints' => array() ) ),
	'quitar una fila'            => array( array( 'filas' => array( array( '_id' => 'x1', 't' => 'uno' ) ) ), array( 'filas' => array( array( '_id' => 'x1', 't' => 'uno' ) ) ) ),
	'quitar una clave de un mapa' => array( array( 'mapa' => array( 'a' => 1 ) ), array( 'mapa' => array( 'a' => 1 ) ) ),
	'borrar un ajuste con null'  => array( array( 'mapa' => null ), array( 'mapa' => 'QUITAR' ) ),
	'quitar un color propio'     => array( array( 'custom_colors' => array( array( '_id' => 'b2', '_remove' => true ) ) ), array( 'custom_colors' => array( array( '_id' => 'a1', 'color' => '#111' ) ) ) ),
	'soltar un global'           => array( array( '__globals__' => array( 'b' => null ) ), array( '__globals__' => array( 'a' => 'x' ) ) ),
) as $what => $case ) {
	$after = array_filter( $case[1] + $was, function ( $x ) { return 'QUITAR' !== $x; } );
	$ps( $was );
	check( 'no' === $v( $S, array( 'post_id' => $cab, 'settings' => $case[0] ), function () {} ), 'C4: ' . $what . ' sin guardarse nunca es «sí»' );
	check( null === $v( $S, array( 'post_id' => $cab, 'settings' => $case[0] ), function () use ( $ps, $was ) { $ps( array( 'otra' => 1 ) + $was ); } ), 'C4: ' . $what . ', si cambió otra cosa: no se sabe' );
	$ps( $was );
	check( 'yes' === $v( $S, array( 'post_id' => $cab, 'settings' => $case[0] ), function () use ( $ps, $after ) { $ps( $after ); } ), 'C4: ' . $what . ', guardado: sí' );
}
$ps( $was );
check( null === $v( $S, array( 'post_id' => $cab, 'settings' => array( 'mapa' => array( 'a' => null ) ) ), function () use ( $ps, $was ) { $ps( array( 'mapa' => array( 'b' => 1 ) ) + $was ); } ), 'C4: un mapa con null no es igual a otro con otra clave' );
check( null === $v( $S, array( 'post_id' => $cab, 'settings' => array( 'site_description' => '', 'post_status' => 'publish' ) ), function () {} ), 'C4: la descripción del sitio vacía, sin guardarse, tampoco es «sí»' );
$ps( $colors( '#C8102E' ) );
check( 'no' === $v( $S, array( 'post_id' => $cab, 'settings' => array( 'system_colors' => array( array( '_id' => 'primary', 'color' => '#C8102E' ) ) ) ), function () {} ), 'C4: si la huella no cambió nunca es «sí», aunque lo pedido ya estuviera' );
$GLOBALS['meta'][ $cab ]['_elementor_data'] = $clean;
$twin = array( 'post_id' => $cab, 'operations' => array( array( 'action' => 'update', 'element_id' => 'nuev001', 'settings' => array( 'title' => 'Otro' ) ), array( 'action' => 'update', 'element_id' => 'nuev001', 'settings' => array( 'malo' => 1 ) ) ) );
check( null === $v( 'elementor/manage-elements', $twin, function () use ( $cab, $clean ) { $GLOBALS['meta'][ $cab ]['_elementor_data'] = str_replace( '"Nuevo"', '"Otro"', $clean ); } ), 'C4: dos cambios a la misma pieza: que haya cambiado no dice que entraron los dos' );
$GLOBALS['meta'][ $cab ]['_elementor_data'] = $clean;
unset( $GLOBALS['meta'][ $cab ]['_elementor_page_settings'] );

/* ---------------- C5: el proceso original puede seguir vivo; un error no es un corte ---------------- */
$cid = $die( t_ask( $name, $style( 13 ), 'menú en una línea' ), 'before' );
// Su candado venció sin que nadie lo soltara: murió de golpe o sigue trabajando.
$GLOBALS['wpdb']->rows[ 'digitalisimo_ai_asis_lock_c' . $cid ] = 'otro|' . ( time() - 5 );
foreach ( array( 'la primera vez', 'y al volver a preguntar' ) as $when ) {
	$ev = t_route( 'rest_check', t_req( array( 'conversation' => $cid ) ) );
	check( 'running' === ( t_of( $ev, 'check' )[0]['state'] ?? '' ) && false === strpos( t_json( $ev ), 'no quedó' ) && false !== strpos( t_json( $ev ), 'No lo pidas otra vez' ), 'C5: con el candado vencido no se concluye «no quedó», ' . $when . ': ' . t_json( t_of( $ev, 'check' ) ) );
}
$GLOBALS['script'] = array( 'Reviso.' );
$ev = t_route( 'rest_message', t_req( array( 'message' => '¿qué pasó?', 'conversation' => $cid ) ) );
check( false !== strpos( t_json( $ev ), 'no pude comprobar' ) && false === strpos( t_json( $ev ), 'el cambio no quedó' ), 'C5: si la persona escribe entonces, se le dice que no se sabe' );
$cid = $die( t_ask( $name, $style( 13 ), 'menú en una línea' ), 'before' );
$c   = Digitalisimo_AI_Assistant_History::get( $cid, 1, true );
$c['pending'][0]['orphan'] = true; $c['pending'][0]['started'] = time() - 4000;
Digitalisimo_AI_Assistant_History::save( $c );
$GLOBALS['script'] = array( 'No quedó.' );
check( false !== strpos( t_json( t_route( 'rest_check', t_req( array( 'conversation' => $cid ) ) ) ), 'el cambio no quedó' ), 'C5: pasado el tiempo en que podía seguir vivo, sí se dice que no quedó' );
$ttl = 0; $slot = 0;
$see = function ( $e ) use ( &$ttl, &$slot ) { if ( 'running' === $e['type'] ) { $slot = (int) substr( strrchr( (string) ( $GLOBALS['wpdb']->rows['digitalisimo_ai_asis_lock_u1_1'] ?? '|0' ), '|' ), 1 ) - time(); } if ( 'running' === $e['type'] ) { foreach ( $GLOBALS['wpdb']->rows as $k => $o ) { if ( 0 === strpos( $k, 'digitalisimo_ai_asis_lock_c' ) ) { $ttl = max( $ttl, (int) substr( strrchr( (string) $o, '|' ), 1 ) - time() ); } } } };
add_action( 'digitalisimo_ai_assistant_event', $see );
t_yes( t_ask( $name, $style( 13 ), 'menú en una línea' ) );
$GLOBALS['hooks']['digitalisimo_ai_assistant_event'] = array();
$GLOBALS['meta'][ $cab ]['_elementor_data'] = $clean;
check( $slot > 0 && $slot <= 120, 'C5: el lugar de la persona, no: si el proceso muere, a los dos minutos puede seguir en otra conversación: ' . $slot );
check( $ttl >= 600, 'C5: el candado cubre lo que puede durar la petición (600 s): ' . $ttl );
$e5 = array( 'name' => $S, 'ability' => new WP_Ability( $S, array( 'permission_callback' => function () { return true; } ) ), 'schema' => array( 'type' => 'object' ), 'wrapped' => false, 'annotations' => array() );
$in = array( 'post_id' => $cab, 'settings' => array( 'hide_title' => 'yes' ) );
$r5 = $K::result( $e5, $in, $K::proof( $S, $in ), 'El valor no es válido.' );
check( 'no' === $r5['verdict'] && false === strpos( $r5['error'], 'cortó' ) && false !== strpos( $r5['error'], 'El valor no es válido.' ), 'C5: un error normal que no guardó nada no se anuncia como un corte: ' . $r5['error'] );
$r5 = $K::result( $e5, $in, $K::proof( $S, $in ) );
check( false !== strpos( $r5['error'], 'cortó' ), 'C5: un corte de verdad, sí' );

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

$mk  = function ( $n, array $in ) use ( $K ) { return array( 'role' => 'tool', 'time' => time(), 'cut' => array( 'key' => $K::key( $n, $in ), 'verdict' => '' ) ); };
$tw  = function ( $n, array $a, array $b, array $c ) use ( $K, $mk ) { return $K::twice( array( 'messages' => array( $mk( $n, $a ), $mk( $n, $b ) ) ), $n, $c ); };
$ord = function ( $o ) { return array( 'action' => 'update', 'order_id' => $o, 'data' => array( 'status' => 'completed' ) ); };
$usr = function ( $u ) { return array( 'action' => 'create', 'name' => $u ); };
$piece = function ( $p ) use ( $cab ) { return array( 'post_id' => $cab, 'operations' => array( array( 'action' => 'update', 'element_id' => $p, 'settings' => array() ) ) ); };
check( ! $tw( 'digitalisimo-woo/orders', $ord( 101 ), $ord( 102 ), $ord( 103 ) ) && $tw( 'digitalisimo-woo/orders', $ord( 101 ), $ord( 101 ), $ord( 101 ) ), 'C3: cada pedido es su propia acción' );
check( ! $tw( 'digitalisimo-ia/users', $usr( 'A' ), $usr( 'B' ), $usr( 'C' ) ), 'C3: crear a otra persona no es la misma acción' );
check( ! $tw( 'elementor/manage-elements', $piece( 'nuev001' ), $piece( 'nuev001' ), $piece( 'nuev999' ) ) && $tw( 'elementor/manage-elements', $piece( 'nuev001' ), $piece( 'nuev001' ), $piece( 'nuev001' ) ), 'C3: otra pieza de la misma página, tampoco' );
check( false === strpos( $K::twice_note( 'elementor/manage-elements', $piece( 'nuev001' ) ), 'classic-content' ) && false === strpos( $K::twice_note( 'digitalisimo-woo/orders', $ord( 1 ) ), 'classic-content' ), 'C3: el otro camino no apunta a una herramienta que no aplica' );
wp_register_ability( 'digitalisimo-woo/orders', array( 'label' => 'Pedidos', 'category' => 'digitalisimo-woo', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'action' => array( 'type' => 'string' ), 'order_id' => array( 'type' => 'integer' ), 'data' => array( 'type' => 'object' ) ) ), 'permission_callback' => '__return_true_fake', 'execute_callback' => function () { return new WP_Error( 'gateway', 'La pasarela no respondió', array( 'status' => 500 ) ); }, 'meta' => $ann ) );
$cid = 0;
foreach ( array( 101, 102, 103 ) as $o ) {
	$ev = t_ask( 'digitalisimo-woo-orders', $ord( $o ), 'marca el pedido ' . $o, $cid );
	check( null !== t_card( $ev ), 'C3: el pedido ' . $o . ' sale con su tarjeta aunque los otros fallaran' );
	$cid = (int) $ev[0]['id'];
	if ( t_card( $ev ) ) { t_yes( $ev ); }
}
// Nunca sin salida: ya se le dijo una vez; la persona lo pide de nuevo y la tarjeta sale.
$cid = 0;
foreach ( array( 13, 12 ) as $n ) {
	$cid = $die( t_ask( 'digitalisimo-update-page-settings', $css( $n ), 'arregla el menú', $cid ), 'before' );
	$GLOBALS['script'] = array( 'No quedó.' );
	t_route( 'rest_check', t_req( array( 'conversation' => $cid ) ) );
}
check( ! t_of( t_ask( 'digitalisimo-update-page-settings', $css( 11 ), 'otra vez', $cid ), 'confirm' ) && null !== t_card( t_ask( 'digitalisimo-update-page-settings', $css( 11 ), 'sí, inténtalo de nuevo', $cid ) ), 'C3: si la persona insiste después de saberlo, la tarjeta sale: nunca queda sin salida' );

// La herramienta respondió que no pudo guardar: al quitar algo, tampoco se le dice al modelo que sí quedó.
wp_register_ability( $S, array( 'label' => 'Ajustes', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'settings' => array( 'type' => 'object' ) ) ), 'permission_callback' => '__return_true_fake', 'execute_callback' => function () { return new WP_Error( 'save_failed', 'No se pudo guardar.' ); }, 'meta' => $ann ) );
$ps( $was );
t_yes( t_ask( 'digitalisimo-update-page-settings', array( 'post_id' => $cab, 'settings' => array( 'active_breakpoints' => array( 'viewport_mobile', 'viewport_tablet' ) ) ), 'quita ese tamaño de pantalla' ) );
check( false === strpos( t_json( t_sent() ), 'SÍ quedó' ) && 'error' === ( t_sent()['estado'] ?? '' ), 'C4: si la herramienta falló al guardar, el modelo no recibe que sí quedó: ' . t_json( t_sent() ) );
unset( $GLOBALS['meta'][ $cab ]['_elementor_page_settings'] );

/* ---------------- M1: la marca de cada envío ---------------- */
$GLOBALS['script'] = array( 'Hola.' );
$ev   = t_route( 'rest_message', t_req( array( 'message' => 'hola', 'ref' => 'rabc123<x>' ) ) );
$mine = array_values( array_filter( $A::rest_conversation( new WP_REST_Request( array( 'id' => (int) $ev[0]['id'] ) ) )->data['messages'], function ( $m ) { return 'me' === $m['role']; } ) );
check( 'rabc123x' === ( $mine[0]['ref'] ?? '' ), 'M1: el mensaje guardado lleva la marca con que se envió, para saber si llegó: ' . t_json( $mine ) );

/* ---------------- D1: dos cambios a la vez sobre el mismo documento ---------------- */
$other = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Otra' ) );
$tool = array( 'label' => 'Ajustes', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'settings' => array( 'type' => 'object' ) ) ), 'permission_callback' => '__return_true_fake', 'execute_callback' => function ( $in ) {
	$was = $GLOBALS['meta'][ $in['post_id'] ]['_elementor_page_settings'] ?? array(); // Lee al principio…
	if ( isset( $GLOBALS['inside'] ) ) { $f = $GLOBALS['inside']; unset( $GLOBALS['inside'] ); $f(); }
	$GLOBALS['meta'][ $in['post_id'] ]['_elementor_page_settings'] = $in['settings'] + (array) $was; // …y guarda al final.
	return array( 'success' => true );
}, 'meta' => $ann );
wp_register_ability( $S, $tool );
$ps( array( 'base' => 1 ) );
$one  = function ( $key, $id ) { return array( 'post_id' => $id, 'settings' => array( $key => 'X' ) ); };
$B    = t_ask( 'digitalisimo-update-page-settings', $one( 'b', $cab ), 'cambia b' );
$C    = t_ask( 'digitalisimo-update-page-settings', $one( 'c', $other ), 'cambia c' );
$ev   = t_ask( 'digitalisimo-update-page-settings', $one( 'a', $cab ), 'cambia a' );
$held = new ReflectionProperty( 'Digitalisimo_AI_Assistant_Guard', 'held' );
if ( PHP_VERSION_ID < 80100 ) $held->setAccessible( true );
$yes  = function ( array $e ) { return t_route( 'rest_confirm', t_req( array( 'conversation' => $e[0]['id'], 'action' => t_card( $e )['id'], 'decision' => 'approve' ) ) ); };
$GLOBALS['inside'] = function () use ( $held, $yes, $B, $C ) {
	// Otra petición: no tiene los candados de ésta, y el lugar de la persona ya venció.
	$mine = $held->getValue(); $held->setValue( null, array() );
	$slot = $GLOBALS['wpdb']->rows['digitalisimo_ai_asis_lock_u1_1']; unset( $GLOBALS['wpdb']->rows['digitalisimo_ai_asis_lock_u1_1'] );
	$GLOBALS['script'] = array( 'Listo.', 'Listo.' );
	$GLOBALS['same'] = $yes( $B ); $GLOBALS['apart'] = $yes( $C );
	$GLOBALS['wpdb']->rows['digitalisimo_ai_asis_lock_u1_1'] = $slot; $held->setValue( null, $mine ); $GLOBALS['script'] = array( 'Listo.' );
};
$yes( $ev );
check( ! t_of( $GLOBALS['same'], 'tool' ) && false !== strpos( t_json( $GLOBALS['same'] ), 'espera a que termine' ) && 1 === count( t_of( $GLOBALS['same'], 'confirm' ) ), 'D1: con un cambio en curso sobre la misma página, el de otra conversación espera, se dice y su tarjeta sigue: ' . t_json( $GLOBALS['same'] ) );
check( 'ok' === ( t_of( $GLOBALS['apart'], 'tool' )[0]['message']['status'] ?? '' ), 'D1: sobre otra página no estorba' );
$GLOBALS['script'] = array( 'Listo.' );
check( 'ok' === ( t_of( $yes( $B ), 'tool' )[0]['message']['status'] ?? '' ) && array( 'a', 'b', 'base' ) === ( function ( $x ) { sort( $x ); return $x; } )( array_keys( $GLOBALS['meta'][ $cab ]['_elementor_page_settings'] ) ), 'D1: al terminar se confirma y quedan los dos: ' . t_json( $GLOBALS['meta'][ $cab ]['_elementor_page_settings'] ) );
$lock = 'digitalisimo_ai_asis_lock_d' . md5( 'id:' . $cab );
check( ! isset( $GLOBALS['wpdb']->rows[ $lock ] ), 'D1: y el documento queda libre' );
$ev = t_ask( 'digitalisimo-update-page-settings', $one( 'd', $cab ), 'cambia d' );
$GLOBALS['wpdb']->rows[ $lock ] = 'muerto|' . ( time() - 1 );
$GLOBALS['script'] = array( 'Listo.' );
check( 'ok' === ( t_of( $yes( $ev ), 'tool' )[0]['message']['status'] ?? '' ), 'D1: si aquel proceso murió, vencido su plazo no bloquea' );

/* ---------------- M2: el «sí» escrito consta antes de ejecutar ---------------- */
$tool['meta']['annotations']['destructive'] = false; // Una acción sencilla: se confirma también escribiendo «sí».
wp_register_ability( $S, $tool );
$ev  = t_ask( 'digitalisimo-update-page-settings', $one( 'e', $cab ), 'cambia e' );
$cid = (int) $ev[0]['id'];
$me  = function () use ( $A, $cid ) { return array_values( array_filter( $A::rest_conversation( new WP_REST_Request( array( 'id' => $cid ) ) )->data['messages'], function ( $m ) { return 'me' === $m['role'] && 'rsi1' === ( $m['ref'] ?? '' ); } ) ); };
$GLOBALS['inside'] = function () use ( $me, $cid ) { $GLOBALS['during'] = $me(); $GLOBALS['snap'] = $GLOBALS['meta'][ $cid ]; };
$GLOBALS['script'] = array( 'Listo.' );
t_route( 'rest_message', t_req( array( 'message' => 'sí', 'conversation' => $cid, 'ref' => 'rsi1' ) ) );
check( 1 === count( $GLOBALS['during'] ), 'M2: mientras se ejecuta, el «sí» ya consta como recibido' );
check( 1 === count( $me() ), 'M2: y al terminar está una sola vez' );
$GLOBALS['meta'][ $cid ] = $GLOBALS['snap']; // El proceso murió a mitad del cambio.
$GLOBALS['script'] = array( 'Ya quedó.' );
t_route( 'rest_check', t_req( array( 'conversation' => $cid ) ) );
check( 1 === count( $me() ), 'M2: si el proceso murió, al comprobarlo el «sí» sigue constando: ' . t_json( $me() ) );
unset( $GLOBALS['meta'][ $cab ]['_elementor_page_settings'] );

/* ---------------- L1: la vista previa ---------------- */
$GLOBALS['previews'] = array();
wp_register_ability( 'elementor/create-preview-link', array( 'label' => 'Vista previa', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'expires_in_minutes' => array( 'type' => 'integer' ), 'revoke_previous_links' => array( 'type' => 'boolean' ) ) ), 'permission_callback' => '__return_true_fake', 'execute_callback' => function ( $in ) { $GLOBALS['previews'][] = $in; return array( 'url' => 'https://sitio.test/?v=1' ); }, 'meta' => $ann ) );
$link = array( 'post_id' => $cab, 'expires_in_minutes' => 1440 );
$kill = $link + array( 'revoke_previous_links' => true );
$pend = function ( array $ev ) { return Digitalisimo_AI_Assistant_History::get( (int) $ev[0]['id'], 1 )['pending'][0]['call']['input'] ?? null; };
$ev   = t_ask( 'digitalisimo-create-preview-link', $link, 'déjame ver cómo quedó la cabecera' );
check( ! t_of( $ev, 'confirm' ) && array( array( 'post_id' => $cab, 'expires_in_minutes' => 60 ) ) === $GLOBALS['previews'], 'L1: para verla ella: sin tarjeta, corta y sin anular nada: ' . t_json( $GLOBALS['previews'] ) );
check( false !== strpos( t_sent()['nota'] ?? '', 'anteriores siguen abiertos' ), 'L1: y el resultado dice que los anteriores siguen abiertos: ' . ( t_sent()['nota'] ?? '' ) );
$ev   = t_ask( 'digitalisimo-create-preview-link', $link, 'hazme un enlace para mandárselo a mi socio' );
check( null !== t_card( $ev ) && 1440 === $pend( $ev )['expires_in_minutes'] && false !== strpos( t_card( $ev )['text'], 'siguen funcionando' ), 'L1: para compartir: con tarjeta, con su vigencia y sin anular los anteriores' );
$ev   = t_ask( 'digitalisimo-create-preview-link', $link, 'mándame la vista previa de la cabecera' );
check( null === t_card( $ev ), 'L1: «mándame la vista previa» es para ella: sin tarjeta' );
foreach ( array( 'sí, por favor', 'cierra los enlaces de antes', 'que caduquen los enlaces anteriores', 'quita el botón de la vista previa', 'déjame verla' ) as $said ) {
	$ran = count( $GLOBALS['previews'] );
	$ev  = t_ask( 'digitalisimo-create-preview-link', $kill, $said );
	check( null !== t_card( $ev ) && true === ( $pend( $ev )['revoke_previous_links'] ?? null ) && $ran === count( $GLOBALS['previews'] ) && false !== strpos( t_card( $ev )['text'], 'dejan de funcionar' ), 'L1: anular siempre sale en la tarjeta, diga lo que diga la persona («' . $said . '»): ' . ( t_card( $ev )['text'] ?? 'SIN TARJETA' ) );
}
t_yes( $ev );
check( true === ( end( $GLOBALS['previews'] )['revoke_previous_links'] ?? null ) && false === strpos( t_json( t_sent() ), 'siguen abiertos' ), 'L1: confirmada, se anulan, y ya no se dice que siguen abiertos' );

/* ---------------- I1 ---------------- */
$sys = $A::system_prompt();
foreach ( array( 'digitalisimo-ia/classic-content (read_style y style), nunca CSS', 'Pruébalo antes de decir que no puedes', 'el sitio comprueba si quedó y te lo dice', 'Haz sólo lo que elija', 'Cortado dos veces, usa otra herramienta' ) as $piece ) {
	check( false !== strpos( $sys, $piece ), 'I1: las instrucciones dicen «' . $piece . '»' );
}
// Lo que cuesta en cada petición: la definición de la herramienta (C6 de ia-assistant-contexto.php no la ve).
$def  = Digitalisimo_AI_Classic_Content::definition();
$size = strlen( json_encode( array( $def['description'], $def['input_schema'] ), JSON_UNESCAPED_UNICODE ) );
check( $size <= 2300, 'I1: la definición de la herramienta no pesa más que antes de saber de diseño (' . $size . ' bytes)' );
echo ( $GLOBALS['fallas'] ?? 0 ) ? 'FALLAS: ' . $GLOBALS['fallas'] . "\n" : "OK ia-assistant-estilo-clasico: {$checks} comprobaciones\n";
