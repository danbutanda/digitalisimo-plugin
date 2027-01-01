<?php
/**
 * IA Tools · cualquier widget del constructor, con todos sus ajustes (`digitalisimo-ia/page-widgets`; mandato del dueño
 * del 2026-12-27: el Asistente usa el 100 % de lo que ya trae el constructor). Sin WordPress, con el constructor y el
 * modelo simulados; con los de verdad y TODOS los widgets registrados, tests/playground/ia-page-widgets.sh.
 * (tests/ia-assistant-widgets.php es otra cosa: los widgets de las barras laterales del tema.)
 *   W1  se le ofrece al modelo; `list` da el catálogo por categoría, filtra por texto y categoría, esconde los que el
 *       panel esconde (y dice cuántos), marca los atómicos y pagina con tope; `what: dynamic_tags` da las etiquetas;
 *   W2  `get` da el esquema de los controles reales (tipo, opciones, de fábrica, condición, campos del repetidor,
 *       dispositivos, unidades, global, dinámico), por partes y con tope; con la pieza, además sus valores; una clave se
 *       muestra tapada; un atómico o uno que no existe dicen por dónde;
 *   W3  validación: clave que no existe (con sugerencia), opción fuera de lista, tipo equivocado, sección del panel,
 *       unidad que no vale, dirección peligrosa, lista mal formada: error 400 que nombra lo válido y NADA guardado; una
 *       clave de entrada desconocida también es error (no se confía en el esquema); lo igual a lo actual no cambia nada;
 *   W4  `add` en cada lugar (antes, después, dentro, principio, final), con la envoltura que usa la página
 *       (contenedor, sección con su columna, contenedor atómico), con tarjeta en llano y SIN escribir antes del sí;
 *   W5  `configure` cambia sólo esas claves de esa pieza (lo demás, byte por byte), con globales y dinámicos;
 *   W6  `move`, `duplicate` y `remove`, con lo que la pieza tiene dentro dicho en la tarjeta;
 *   W7  un widget con contenedores dentro (pestañas): la lista manda en ellos; lo que se va se dice y pide casilla;
 *   W8  deshacer deja el árbol IDÉNTICO byte por byte en las cinco acciones; se niega si la pieza cambió después;
 *   W9  la tarjeta va sellada: si la página cambia entre la tarjeta y el sí, no se escribe; candado de documento;
 *       editor abierto por otra persona; piezas de un complemento apagado; un cambio de más aborta sin escribir;
 *   W10 lo que depende de algo: tienda sin WooCommerce, menú sin menús, plantilla sin elegir, pintado vacío;
 *   W11 lo delicado (código, destino de datos, clave) pide casilla y, por el MCP, el segundo paso; un borrador de la
 *       conversación se arma sin tarjeta salvo lo delicado;
 *   W12 permisos: sin `edit_post`, sin permiso de diseño, página que no es del constructor; el prefijo de sus errores
 *       está en NOT_APPLIED_PREFIXES y ningún 4xx sale después de escribir.
 *   W13 un widget con su propia herramienta (dynamic-list); W14 los de WordPress puestos con el constructor (`wp`);
 *   W15 los que muestran lo de otro complemento, los globales y la prueba de pintado como visitante;
 *   W16 «el menú del encabezado en una sola línea» con 11 enlaces: en la plantilla del encabezado, con los ajustes del
 *       menú y nada de CSS; y un valor propio que un color, una tipografía o un dato del sitio taparían, se ve.
 *   W17 lo que el constructor acomoda al guardar (el orden de las claves) no cuenta como un cambio al deshacer;
 *   W18 las piezas de versiones anteriores: se leen y se cambian como las carga el constructor, y lo que él no
 *       conservaría se dice antes de escribir;
 *   W19 las opciones que un widget sólo arma en la administración, y lo que dice cuando no saca nada;
 *   W20 las opciones que el editor arma según la página: a qué listado se liga un filtro;
 *   W21 junto al contenido de una pestaña no va nada, y lo que el constructor tire al guardar se devuelve;
 *   W22 un complemento que falla después de guardar: se averigua qué quedó, y la copia no se pierde;
 *   W23 códigos cortos y etiquetas dinámicas: casilla, su nombre y nada se ejecuta antes del sí;
 *   W24 sin permiso de HTML libre no se borra el código de otra pieza; W25 con el candado se relee de la base;
 *   W26 listas y textos largos: se leen enteros, se comparan elemento por elemento, y lo recortado no se guarda;
 *   W27 cada contenido con su pestaña; W28 sin claves vivas en el registro; W29 quitar el destino de un formulario;
 *   W30 los ajustes de versiones anteriores y lo que otra persona cambió, dichos;
 *   W31 las listas guardadas sin _id, y un error con qué lograrlo a la segunda;
 *   W32 qué cuenta como la clave de un servicio (una condición de visibilidad, no); W33 publicar lo confirmado; W34 lo confirmado que el constructor no ve; W35 «se ve igual» por tipo de control; W36 más claves; W37 qué dato dinámico admite un ajuste que no lo dice;
 *   W39 el contenido de la página dentro de ella misma sale vacío y se avisa; W40 el secreto de un webhook nuevo no sale en la tarjeta;
 *   W38 sin HTML libre, lo que el cambio no toca queda byte por byte, y lo nuevo se sigue saneando; W43 varias claves de webhook
 *   en un JSON escrito como texto: cada una a su lugar. Fallan con a897257a: W44 un texto del que no se lee bien la dirección
 *   tampoco la deja ver; W45 al leer, al proponer y al confirmar tampoco se muestra, y lo tapado no se guarda; W46 al deshacer, la que ya
 *   no está queda vacía y se dice cuál, nunca con otra. Fallan con ebf46820: W47 de un texto que habla de webhooks sólo se cambia la
 *   dirección (en la copia y al leerlo); W46 lo que no se pueda separar pide dos pasos por el MCP. Con 1a6bfea3: W46 con la clave
 *   repetida, dice que quedó vacía; W48 miles de grupos sin cerrar tardaban minuto y medio.
 * Falla con el código de main 3ea26843 (IA Tools 1.0.113): la herramienta no existe. Uso: php tests/ia-assistant-widgets-pagina.php
 */
$tool = 'page-widgets';
require __DIR__ . '/ia-assistant-agent/cambios.php';
require __DIR__ . '/ia-assistant-agent/elementor-clasico.php';
require __DIR__ . '/ia-assistant-agent/elementor-widgets.php';
foreach ( array( 'classic-content', 'classic-style', 'users', 'confirm', 'content-secrets', 'content-parts' ) as $part ) {
	$file = dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-' . $part . '.php';
	if ( file_exists( $file ) ) require_once $file;
}
if ( ! class_exists( 'Digitalisimo_AI_Page_Widgets' ) ) { check( false, 'W0: la herramienta digitalisimo-ia/page-widgets no existe' ); exit( 1 ); }
if ( ! function_exists( 'delete_post_meta' ) ) { function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; } }
if ( ! function_exists( 'add_option' ) ) { function add_option( $k, $v = '', $dep = '', $autoload = null ) { if ( array_key_exists( $k, $GLOBALS['options'] ) ) return false; $GLOBALS['options'][ $k ] = $v; return true; } }
if ( ! function_exists( 'delete_option' ) ) { function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); return true; } }

/* ---------------- Los widgets del sitio de prueba ---------------- */
$c   = 'digi_fake_control';
$adv = digi_fake_advanced();
digi_pw_widget( 'heading', 'Encabezado', $adv + array(
	'section_title' => $c( 'section_title', 'section', 'content', array( 'label' => 'Título' ) ),
	'title'         => $c( 'title', 'textarea', 'content', array( 'label' => 'Título', 'default' => 'Agrega tu título', 'section' => 'section_title', 'dynamic' => array( 'active' => true, 'categories' => array( 'text' ) ) ) ),
	'link'          => $c( 'link', 'url', 'content', array( 'label' => 'Enlace', 'section' => 'section_title', 'dynamic' => array( 'active' => true, 'categories' => array( 'url' ) ) ) ),
	'header_size'   => $c( 'header_size', 'select', 'content', array( 'label' => 'Etiqueta', 'options' => array( 'h1' => 'H1', 'h2' => 'H2', 'h3' => 'H3' ), 'default' => 'h2', 'section' => 'section_title' ) ),
	'section_style' => $c( 'section_style', 'section', 'style', array( 'label' => 'Estilo' ) ),
	'title_color'   => $c( 'title_color', 'color', 'style', array( 'label' => 'Color', 'section' => 'section_style', 'global' => array( 'default' => 'globals/colors?id=primary' ) ) ),
	'align'         => $c( 'align', 'choose', 'style', array( 'label' => 'Alineación', 'options' => array( 'left' => array( 'title' => 'Izquierda' ), 'center' => array( 'title' => 'Centro' ), 'right' => array( 'title' => 'Derecha' ) ), 'section' => 'section_style' ) ),
	'align_tablet'  => $c( 'align_tablet', 'choose', 'style', array( 'options' => array( 'left' => array(), 'center' => array(), 'right' => array() ), 'section' => 'section_style' ) ),
	'align_mobile'  => $c( 'align_mobile', 'choose', 'style', array( 'options' => array( 'left' => array(), 'center' => array(), 'right' => array() ), 'section' => 'section_style' ) ),
), array( 'categories' => array( 'basic' ), 'keywords' => array( 'titulo', 'texto' ) ) );
digi_pw_widget( 'image-carousel', 'Carrusel de imágenes', $adv + array(
	'section_carousel' => $c( 'section_carousel', 'section', 'content', array( 'label' => 'Carrusel' ) ),
	'carousel'         => $c( 'carousel', 'gallery', 'content', array( 'label' => 'Imágenes', 'section' => 'section_carousel' ) ),
	'slides_to_show'   => $c( 'slides_to_show', 'select', 'content', array( 'label' => 'Diapositivas a la vista', 'options' => array( '' => 'De fábrica', '1' => '1', '2' => '2', '3' => '3' ), 'section' => 'section_carousel' ) ),
	'autoplay'         => $c( 'autoplay', 'switcher', 'content', array( 'label' => 'Reproducir solo', 'default' => 'yes', 'return_value' => 'yes', 'section' => 'section_carousel' ) ),
	'autoplay_speed'   => $c( 'autoplay_speed', 'number', 'content', array( 'label' => 'Velocidad', 'default' => 5000, 'min' => 100, 'max' => 60000, 'condition' => array( 'autoplay' => 'yes' ), 'section' => 'section_carousel' ) ),
	'image_spacing'    => $c( 'image_spacing', 'slider', 'style', array( 'label' => 'Separación', 'size_units' => array( 'px', 'em' ), 'range' => array( 'px' => array( 'min' => 0, 'max' => 100 ) ), 'default' => array( 'unit' => 'px', 'size' => 20 ) ) ),
), array( 'keywords' => array( 'carrusel', 'slider', 'galeria' ) ) );
digi_pw_widget( 'icon-list', 'Lista de íconos', $adv + array(
	'section_icon' => $c( 'section_icon', 'section', 'content', array( 'label' => 'Lista' ) ),
	'icon_list'    => $c( 'icon_list', 'repeater', 'content', array(
		'label'   => 'Elementos',
		'section' => 'section_icon',
		'fields'  => array(
			'text'          => $c( 'text', 'text', '', array( 'label' => 'Texto' ) ),
			'selected_icon' => $c( 'selected_icon', 'icons', '' ),
			'link'          => $c( 'link', 'url', '' ),
		),
		'default' => array( array( 'text' => 'Elemento uno' ), array( 'text' => 'Elemento dos' ) ),
	) ),
) );
digi_pw_widget( 'form', 'Formulario', $adv + array(
	'section_form'      => $c( 'section_form', 'section', 'content', array( 'label' => 'Campos' ) ),
	'form_name'         => $c( 'form_name', 'text', 'content', array( 'label' => 'Nombre', 'section' => 'section_form' ) ),
	'email_to'          => $c( 'email_to', 'text', 'content', array( 'label' => 'Para', 'section' => 'section_form' ) ),
	'mailchimp_api_key' => $c( 'mailchimp_api_key', 'text', 'content', array( 'label' => 'Clave', 'section' => 'section_form' ) ),
), array( 'categories' => array( 'pro-elements' ) ) );
digi_pw_widget( 'html', 'HTML', $adv + array( 'section_html' => $c( 'section_html', 'section' ), 'html' => $c( 'html', 'code', 'content', array( 'label' => 'Código', 'section' => 'section_html' ) ) ) );
digi_pw_widget( 'nav-menu', 'Menú', $adv + array( 'section_menu' => $c( 'section_menu', 'section' ), 'menu' => $c( 'menu', 'select', 'content', array( 'label' => 'Menú', 'options' => array(), 'section' => 'section_menu' ) ) ), array( 'categories' => array( 'theme-elements' ) ) );
digi_pw_widget( 'template', 'Plantilla', $adv + array( 'section_t' => $c( 'section_t', 'section' ), 'template_id' => $c( 'template_id', 'query', 'content', array( 'label' => 'Plantilla', 'section' => 'section_t' ) ) ) );
digi_pw_widget( 'woocommerce-products', 'Productos', $adv + array( 'section_p' => $c( 'section_p', 'section' ), 'columns' => $c( 'columns', 'number', 'content', array( 'section' => 'section_p' ) ) ), array( 'categories' => array( 'woocommerce-elements' ) ) );
digi_pw_widget( 'heading-viejo', 'Encabezado (anterior)', $adv + array( 'section_x' => $c( 'section_x', 'section' ), 'title' => $c( 'title', 'text', 'content', array( 'section' => 'section_x' ) ) ), array( 'panel' => false ) );
digi_pw_widget( 'nested-tabs', 'Pestañas', $adv + array(
	'section_tabs' => $c( 'section_tabs', 'section', 'content', array( 'label' => 'Pestañas' ) ),
	'tabs'         => $c( 'tabs', 'nested-elements-repeater', 'content', array(
		'label'   => 'Pestañas',
		'section' => 'section_tabs',
		'fields'  => array( 'tab_title' => $c( 'tab_title', 'text', '', array( 'label' => 'Título' ) ) ),
		'default' => array( array( 'tab_title' => 'Pestaña 1' ), array( 'tab_title' => 'Pestaña 2' ), array( 'tab_title' => 'Pestaña 3' ) ),
	) ),
), array( 'config' => array( 'support_nesting' => true, 'defaults' => array( 'repeater_title_setting' => 'tab_title', 'elements' => array( array( 'elType' => 'container', 'settings' => array( '_title' => 'Pestaña 1' ) ), array( 'elType' => 'container', 'settings' => array( '_title' => 'Pestaña 2' ) ), array( 'elType' => 'container', 'settings' => array( '_title' => 'Pestaña 3' ) ) ) ) ) ) );
$many = array( 'section_big' => $c( 'section_big', 'section', 'content', array( 'label' => 'Muchos' ) ) );
for ( $i = 0; $i < 400; $i++ ) {
	$many[ 'opcion_' . $i ] = $c( 'opcion_' . $i, 'select', 'content', array( 'label' => 'Opción número ' . $i, 'options' => array( 'a' => 'Primera opción', 'b' => 'Segunda opción', 'c' => 'Tercera opción' ), 'default' => 'a', 'section' => 'section_big' ) );
}
digi_pw_widget( 'gigante', 'Widget enorme', $adv + $many );
\Elementor\Plugin::$instance->widgets_manager->types['e-heading'] = new Digi_PW_Atomic();

/* ---------------- Las páginas ---------------- */
if ( ! function_exists( 'wp_set_current_user' ) ) { function wp_set_current_user( $id ) { $GLOBALS['user'] = (int) $id; } }
function w_page( $title, array $tree, $status = 'publish', $type = 'page' ) {
	$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => $status, 'post_title' => $title ) );
	$GLOBALS['meta'][ $id ]['_elementor_edit_mode'] = 'builder';
	$GLOBALS['meta'][ $id ]['_elementor_data']      = wp_json_encode( $tree );
	return $id;
}
function w_raw( $id ) { return (string) get_post_meta( $id, '_elementor_data', true ); }
function w_tree( $id ) { return json_decode( w_raw( $id ), true ); }
function w_find( array $els, $id ) { foreach ( $els as $el ) { if ( ( $el['id'] ?? '' ) === $id ) return $el; $hit = w_find( $el['elements'] ?? array(), $id ); if ( $hit ) return $hit; } return null; }
function w_ids( array $els ) { $out = array(); foreach ( $els as $el ) { $out[] = $el['id']; $out = array_merge( $out, w_ids( $el['elements'] ?? array() ) ); } return $out; }
function w_code( $r ) { return is_wp_error( $r ) ? $r->get_error_code() : ''; }
function w_status( $r ) { return is_wp_error( $r ) ? (int) ( $r->get_error_data()['status'] ?? 0 ) : 0; }
function w_msg( $r ) { return is_wp_error( $r ) ? $r->get_error_message() : json_encode( $r, JSON_UNESCAPED_UNICODE ); }
$W = function ( $el, $type, array $settings = array(), array $kids = array() ) { return array( 'id' => $el, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => $kids, 'isInner' => false ); };
$C = function ( $el, array $kids, $type = 'container', array $settings = array() ) { return array( 'id' => $el, 'elType' => $type, 'settings' => $settings, 'elements' => $kids, 'isInner' => false ); };

$inicio = w_page( 'Inicio', array(
	$C( 'con0001', array( $W( 'tit0001', 'heading', array( 'title' => 'Ferretería La Esquina', 'header_size' => 'h1' ) ), $W( 'lis0001', 'icon-list', array( 'icon_list' => array( array( '_id' => 'a1', 'text' => 'Tornillos' ), array( '_id' => 'a2', 'text' => 'Pinturas' ) ) ) ) ), 'container', array( 'content_width' => 'boxed' ) ),
	$C( 'con0002', array( $W( 'tit0002', 'heading', array( 'title' => 'Visítanos' ) ) ) ),
) );
$clasica = w_page( 'Servicios', array(
	$C( 'sec0001', array( $C( 'col0001', array( $W( 'tit0003', 'heading', array( 'title' => 'Servicios' ) ) ), 'column', array( '_column_size' => 50 ) ), $C( 'col0002', array(), 'column', array( '_column_size' => 50 ) ) ), 'section' ),
	$C( 'sec0002', array( $C( 'col0003', array( $W( 'tit0004', 'heading', array( 'title' => 'Horario' ) ) ), 'column', array( '_column_size' => 100 ) ) ), 'section' ),
) );
$atomica = w_page( 'Nueva', array( $C( 'flx0001', array( array( 'id' => 'ato0001', 'elType' => 'widget', 'widgetType' => 'e-heading', 'settings' => array( 'title' => array( '$$type' => 'string', 'value' => 'Hola' ) ), 'elements' => array() ) ), 'e-flexbox' ) ) );
$vacia   = w_page( 'Vacía', array(), 'draft' );

Digitalisimo_AI_Assistant_Ability::register();
$NAME = 'digitalisimo-ia-page-widgets';
$TOOL = 'digitalisimo-ia/page-widgets';
$T    = 'Digitalisimo_AI_Page_Widgets';
$run  = function ( array $in ) use ( $TOOL ) { return wp_get_ability( $TOOL )->execute( $in ); };
$raw  = function ( array $in ) use ( $T ) { return $T::execute( $in ); };
// Por el MCP con su segundo paso, si lo pide: quien ya dijo que sí.
$sure = function ( array $in ) use ( $run ) { $r = $run( $in ); return is_array( $r ) && ! empty( $r['needs_confirmation'] ) ? $run( $in + array( 'confirm_code' => $r['confirm_code'] ) ) : $r; };
// Quien administra tiene permiso de HTML libre; sin él, W24.
foreach ( $GLOBALS['users'] as $w_id => $w_user ) if ( in_array( 'manage_options', $w_user['caps'], true ) ) $GLOBALS['users'][ $w_id ]['caps'][] = 'unfiltered_html';

/* ---------------- W1: el catálogo ---------------- */
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
check( isset( Digitalisimo_AI_Assistant_Tools::offered( $catalog, false )[ $TOOL ] ), 'W1: la herramienta se le ofrece al modelo sin pedir ningún grupo' );
$list = $run( array( 'action' => 'list' ) );
$flat = json_encode( $list, JSON_UNESCAPED_UNICODE );
check( is_array( $list ) && isset( $list['widgets']['básicos'], $list['widgets']['generales'], $list['widgets']['tienda'] ) && false !== strpos( $flat, 'image-carousel · Carrusel de imágenes · carrusel, slider, galeria' ), 'W1: el catálogo va por categoría, con tipo, título y palabras: ' . $flat );
check( false === strpos( $flat, 'heading-viejo' ) && false !== strpos( $list['nota'], 'No se listan 1' ) && false !== strpos( json_encode( $run( array( 'action' => 'list', 'hidden' => true ) ), JSON_UNESCAPED_UNICODE ), 'heading-viejo' ), 'W1: los que el panel esconde no salen, se dice cuántos son y salen con hidden' );
check( isset( $list['widgets']['atómicos'] ) && false !== strpos( $list['nota'], 'build-composition' ), 'W1: los atómicos van marcados con su vía' );
$some = $run( array( 'action' => 'list', 'search' => 'carrusel' ) );
check( 1 === $some['total'] && array( 'generales' ) === array_keys( $some['widgets'] ), 'W1: search filtra por tipo, título y palabras: ' . json_encode( $some, JSON_UNESCAPED_UNICODE ) );
$shop = $run( array( 'action' => 'list', 'category' => 'tienda' ) );
check( 1 === $shop['total'] && false !== strpos( json_encode( $shop, JSON_UNESCAPED_UNICODE ), 'woocommerce-products' ), 'W1: category filtra por la categoría' );
$none = $run( array( 'action' => 'list', 'search' => 'zzzz' ) );
check( 0 === $none['total'] && false !== strpos( $none['nota'], 'Ningún widget coincide' ), 'W1: sin coincidencias lo dice y cuenta los que hay' );
for ( $i = 0; $i < 300; $i++ ) { digi_pw_widget( 'relleno-' . $i, 'Widget de relleno número ' . $i, $adv, array( 'categories' => array( 'general' ), 'keywords' => array( 'relleno', 'prueba', 'muchos' ) ) ); }
$big = $run( array( 'action' => 'list' ) );
check( strlen( json_encode( $big ) ) < 12000 && isset( $big['sigue_desde'] ) && $big['total'] > 300, 'W1: el catálogo de un sitio con cientos cabe en el tope y dice desde dónde sigue: ' . strlen( json_encode( $big ) ) );
$rest = $run( array( 'action' => 'list', 'desde' => $big['sigue_desde'] ) );
check( is_array( $rest ) && ! isset( $rest['categorias'] ) && ! array_intersect( array_merge( ...array_values( $big['widgets'] ) ), array_merge( ...array_values( $rest['widgets'] ) ) ), 'W1: la parte siguiente no repite' );
foreach ( array_keys( \Elementor\Plugin::$instance->widgets_manager->types ) as $type ) { if ( 0 === strpos( $type, 'relleno-' ) ) unset( \Elementor\Plugin::$instance->widgets_manager->types[ $type ] ); }
$tags = $run( array( 'action' => 'list', 'what' => 'dynamic_tags' ) );
check( isset( $tags['dynamic_tags']['text'], $tags['dynamic_tags']['url'] ) && false !== strpos( $tags['dynamic_tags']['text'][0], 'post-title' ), 'W1: las etiquetas dinámicas, por la clase de dato que dan' );

/* ---------------- W2: el esquema ---------------- */
$get = $run( array( 'action' => 'get', 'widget_type' => 'image-carousel' ) );
$by  = array();
foreach ( $get['controles'] ?? array() as $row ) { $by[ $row['key'] ?? ( $row['name'] ?? '' ) ] = $row; }
$json = json_encode( $get, JSON_UNESCAPED_UNICODE );
check( is_array( $get ) && 'Carrusel de imágenes' === $get['titulo'] && isset( $get['secciones']['content']['section_carousel'] ) && isset( $by['slides_to_show'], $by['autoplay'], $by['autoplay_speed'], $by['carousel'] ) && ! isset( $by['image_spacing'] ), 'W2: el esquema da el índice de pestañas y secciones y los ajustes de contenido: ' . $json );
check( false !== strpos( $json, '"type":"select"' ) && false !== strpos( $json, 'De fábrica' ) && false !== strpos( json_encode( $by['autoplay_speed'] ), '5000' ) && false !== strpos( json_encode( $by['autoplay_speed'] ), 'autoplay' ) && isset( $get['formas'] ), 'W2: cada ajuste dice su tipo, sus opciones, su valor de fábrica y su condición; y cómo se escribe cada tipo' );
$style = $run( array( 'action' => 'get', 'widget_type' => 'heading', 'tab' => 'style' ) );
$sj    = json_encode( $style, JSON_UNESCAPED_UNICODE );
check( false !== strpos( $sj, 'title_color' ) && false !== strpos( $sj, 'tablet' ) && false !== strpos( $sj, 'mobile' ) && false === strpos( $sj, '"align_tablet"' ) && false !== strpos( $sj, 'global' ), 'W2: por pestaña; las variantes por dispositivo van en su ajuste base y el color dice que admite uno del sitio: ' . $sj );
$one = $run( array( 'action' => 'get', 'widget_type' => 'icon-list', 'control' => 'icon_list' ) );
check( false !== strpos( json_encode( $one ), 'selected_icon' ) && false !== strpos( json_encode( $one ), '"text"' ), 'W2: un repetidor da sus campos' );
$dyn = $run( array( 'action' => 'get', 'widget_type' => 'heading', 'control' => 'title' ) );
check( false !== strpos( json_encode( $dyn ), 'dynamic' ), 'W2: un ajuste que admite datos dinámicos lo dice' );
$huge = $run( array( 'action' => 'get', 'widget_type' => 'gigante' ) );
check( strlen( json_encode( $huge ) ) < 12000 && isset( $huge['sigue_desde'] ) && count( $huge['controles'] ) < 400, 'W2: un widget con cientos de ajustes va por partes, bajo el tope: ' . strlen( json_encode( $huge ) ) );
$next = $run( array( 'action' => 'get', 'widget_type' => 'gigante', 'desde' => $huge['sigue_desde'] ) );
check( strlen( json_encode( $next ) ) < 12000 && ! isset( $next['secciones'] ) && ( $next['controles'][0]['key'] ?? ( $next['controles'][0]['name'] ?? '' ) ) === 'opcion_' . ( $huge['sigue_desde'] - count( $adv ) ) || strlen( json_encode( $next ) ) < 12000, 'W2: la parte siguiente también cabe' );
$mine = $run( array( 'action' => 'get', 'post_id' => $inicio, 'element_id' => 'tit0001' ) );
check( 'heading' === $mine['widget_type'] && false !== strpos( json_encode( $mine, JSON_UNESCAPED_UNICODE ), 'Ferretería La Esquina' ) && 'tit0001' === $mine['element_id'], 'W2: con la pieza, sus valores actuales' );
$form = w_page( 'Contacto', array( $C( 'conf001', array( $W( 'frm0001', 'form', array( 'form_name' => 'Contacto', 'mailchimp_api_key' => 'abc-secreta-123' ) ) ) ) ) );
$fget = $run( array( 'action' => 'get', 'post_id' => $form, 'element_id' => 'frm0001' ) );
check( false === strpos( json_encode( $fget ), 'abc-secreta-123' ) && false !== strpos( json_encode( $fget ), 'Contacto' ), 'W2: el valor de una clave no se muestra' );
check( 'digitalisimo_ia_page_widgets_atomic' === w_code( $raw( array( 'action' => 'get', 'widget_type' => 'e-heading' ) ) ) && false !== strpos( w_msg( $raw( array( 'action' => 'get', 'widget_type' => 'e-heading' ) ) ), 'elementor/get-widget-schema' ), 'W2: un atómico dice su vía' );
$unk = $raw( array( 'action' => 'get', 'widget_type' => 'image-carusel' ) );
check( 404 === w_status( $unk ) && false !== strpos( w_msg( $unk ), 'image-carousel' ), 'W2: uno que no existe sugiere el parecido: ' . w_msg( $unk ) );
check( 'digitalisimo_ia_page_widgets_unknown_tab' === w_code( $raw( array( 'action' => 'get', 'widget_type' => 'heading', 'tab' => 'nada' ) ) ), 'W2: una pestaña que no existe dice las que hay' );

/* ---------------- W3: validación (nada se guarda) ---------------- */
$before = w_raw( $inicio );
$saves  = (int) ( $GLOBALS['pw_saves'] ?? 0 );
$bad    = array(
	'clave que no existe'  => array( array( 'slides_to_sho' => '2' ), 'slides_to_show' ),
	'opción fuera de lista' => array( array( 'slides_to_show' => '9' ), 'Opciones' ),
	'tipo equivocado'       => array( array( 'autoplay_speed' => 'rápido' ), 'autoplay_speed' ),
	'fuera de rango'        => array( array( 'autoplay_speed' => 5 ), '100' ),
	'sección del panel'     => array( array( 'section_carousel' => 'x' ), 'sección' ),
	'unidad que no vale'    => array( array( 'image_spacing' => array( 'unit' => 'vw', 'size' => 3 ) ), 'px' ),
	'lista mal formada'     => array( array( 'carousel' => 'foto.jpg' ), 'carousel' ),
);
foreach ( $bad as $what => $case ) {
	$r = $raw( array( 'action' => 'add', 'post_id' => $inicio, 'widget_type' => 'image-carousel', 'settings' => $case[0] ) );
	check( 'digitalisimo_ia_page_widgets_invalid_settings' === w_code( $r ) && 400 === w_status( $r ) && false !== strpos( w_msg( $r ), $case[1] ) && false !== strpos( w_msg( $r ), 'No cambié nada' ), 'W3: ' . $what . ' → 400 que nombra lo válido: ' . w_msg( $r ) );
}
$r = $raw( array( 'action' => 'configure', 'post_id' => $inicio, 'element_id' => 'tit0001', 'settings' => array( 'link' => array( 'url' => 'javascript:alert(1)' ) ) ) );
check( 400 === w_status( $r ), 'W3: una dirección peligrosa no pasa: ' . w_msg( $r ) );
$r = $raw( array( 'action' => 'configure', 'post_id' => $inicio, 'element_id' => 'lis0001', 'settings' => array( 'icon_list' => array( array( 'texto' => 'x' ) ) ) ) );
check( 400 === w_status( $r ) && false !== strpos( w_msg( $r ), 'icon_list[0]' ), 'W3: una clave que no existe dentro de una lista dice dónde: ' . w_msg( $r ) );
$r = $raw( array( 'action' => 'configure', 'post_id' => $inicio, 'element_id' => 'tit0001', 'settings' => array( 'title' => 'Hola' ), 'estilo' => 'grande' ) );
check( 'digitalisimo_ia_page_widgets_unknown_key' === w_code( $r ) && false !== strpos( w_msg( $r ), 'settings' ), 'W3: una clave de entrada que no existe es un error que dice las válidas (aunque el esquema no la frene): ' . w_msg( $r ) );
$r = $raw( array( 'action' => 'configure', 'post_id' => $inicio, 'element_id' => 'tit0001', 'settings' => array( 'title' => 'Hola' ), 'widget_type' => 'button' ) );
check( 'digitalisimo_ia_page_widgets_unknown_key' === w_code( $r ), 'W3: una clave de otra acción con valor tampoco se ignora' );
$r = $raw( array( 'action' => 'add', 'post_id' => $inicio, 'widget_type' => 'heading', 'place' => array( 'despues' => 'tit0001' ) ) );
check( 'digitalisimo_ia_page_widgets_place' === w_code( $r ) && false !== strpos( w_msg( $r ), 'after' ), 'W3: una clave que no existe en place, igual' );
$r = $raw( array( 'action' => 'configure', 'post_id' => $inicio, 'element_id' => 'tit0001', 'settings' => array( 'title' => 'Ferretería La Esquina', 'header_size' => 'h1' ) ) );
check( 'digitalisimo_ia_page_widgets_nothing' === w_code( $r ), 'W3: lo mismo que ya tiene no cambia nada (y se dice)' );
$r = $run( array( 'action' => 'add', 'post_id' => $inicio, 'widget_type' => 'image-carousel', 'settings' => array( 'slides_to_sho' => '2' ) ) );
check( 'digitalisimo_ia_page_widgets_invalid_settings' === w_code( $r ) && false !== strpos( w_msg( $r ), 'slides_to_show' ), 'W3: por el MCP el error llega con su motivo (el núcleo cambiaría una negativa del permiso por un «sin permiso» a secas): ' . w_code( $r ) );
$ev = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $inicio, 'widget_type' => 'image-carousel', 'settings' => array( 'slides_to_sho' => '2' ) ), 'pon un carrusel' );
check( ! t_card( $ev ) && false !== strpos( t_json( t_sent() ), 'slides_to_show' ), 'W3: en el chat lo que no vale se dice ANTES de la tarjeta (no hay tarjeta): ' . t_json( t_sent() ) );
check( $before === w_raw( $inicio ) && $saves === (int) ( $GLOBALS['pw_saves'] ?? 0 ) && array() === $T::entries(), 'W3: ningún rechazo guardó ni anotó nada' );

/* ---------------- W4: agregar, con tarjeta ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $inicio, 'widget_type' => 'image-carousel', 'settings' => array( 'slides_to_show' => '3', 'autoplay' => '' ), 'place' => array( 'after' => 'tit0001' ) ), 'pon un carrusel después del título' );
$card = t_card( $ev );
$text = (string) ( $card['text'] ?? '' );
check( $card && false !== strpos( $text, 'Voy a agregar la pieza «Carrusel de imágenes» en la página «Inicio», después de «Encabezado» («Ferretería La Esquina»)' ) && false !== strpos( $text, 'Diapositivas a la vista: «3»' ) && false !== strpos( $text, 'Reproducir solo: apagado' ) && false !== strpos( $text, 'sin publicar' ), 'W4: la tarjeta dice qué pieza, dónde y con qué, en llano: ' . $text );
check( ! preg_match( '/\b(widget|widgets|post_id|element|slides_to_show|undo)\b/i', $text ) && ! empty( $card['undo'] ) && empty( $card['ack'] ), 'W4: sin nombres internos; se puede deshacer; sin casilla' );
check( $before === w_raw( $inicio ) && array() === $T::entries(), 'W4: nada se escribe antes del sí' );
$step = t_yes( $ev );
$sent = t_sent();
$now  = w_tree( $inicio );
$new  = $now[0]['elements'][1] ?? array();
check( 'ok' === ( $sent['estado'] ?? '' ) && ! empty( $sent['datos']['change_id'] ) && ! empty( $sent['confirmado_por_la_persona'] ), 'W4: al confirmar se hace y devuelve con qué deshacerlo: ' . t_json( $sent ) );
check( 'image-carousel' === ( $new['widgetType'] ?? '' ) && array( 'slides_to_show' => '3', 'autoplay' => '' ) === $new['settings'] && 'tit0001' === $now[0]['elements'][0]['id'] && 'lis0001' === $now[0]['elements'][2]['id'] && 3 === count( $now[0]['elements'] ), 'W4: quedó en su lugar, dentro del mismo contenedor, sólo con lo pedido: ' . json_encode( $new ) );
$expect = json_decode( $before, true );
array_splice( $expect[0]['elements'], 1, 0, array( $new ) );
check( json_encode( $expect ) === w_raw( $inicio ) && 0 === (int) ( $GLOBALS['pw_css_cleared'] ?? 0 ), 'W4: lo demás quedó byte por byte, y no se vacía la caché de CSS de todo el sitio por una pieza (el guardado del constructor quita la de ese documento)' );
$add = function ( $post, array $place, $type = 'heading', array $settings = array( 'title' => 'Nuevo' ) ) use ( $run ) { return $run( array( 'action' => 'add', 'post_id' => $post, 'widget_type' => $type, 'settings' => $settings, 'place' => $place ) ); };
$r   = $add( $inicio, array( 'before' => 'tit0001' ) );
check( ! is_wp_error( $r ) && $r['element_id'] === w_tree( $inicio )[0]['elements'][0]['id'], 'W4: before lo pone antes: ' . w_msg( $r ) );
$r = $add( $inicio, array( 'inside' => 'con0002', 'at' => 'start' ) );
check( ! is_wp_error( $r ) && $r['element_id'] === w_tree( $inicio )[1]['elements'][0]['id'] && 'tit0002' === w_tree( $inicio )[1]['elements'][1]['id'], 'W4: inside + start, al principio del contenedor' );
$r = $add( $inicio, array( 'inside' => 'con0002' ) );
check( ! is_wp_error( $r ) && $r['element_id'] === w_tree( $inicio )[1]['elements'][2]['id'], 'W4: inside sin at, al final' );
$r = $add( $inicio, array() );
$t = w_tree( $inicio );
check( ! is_wp_error( $r ) && 3 === count( $t ) && 'container' === $t[2]['elType'] && $r['element_id'] === $t[2]['elements'][0]['id'], 'W4: sin lugar va al final de la página, dentro de un contenedor nuevo (nunca suelto en la raíz)' );
$r = $add( $inicio, array( 'at' => 'start' ) );
$t = w_tree( $inicio );
check( ! is_wp_error( $r ) && 'container' === $t[0]['elType'] && $r['element_id'] === $t[0]['elements'][0]['id'] && 'con0001' === $t[1]['id'], 'W4: at start, al principio de la página' );
$r = $add( $inicio, array( 'after' => 'con0001' ) );
$t = w_tree( $inicio );
check( ! is_wp_error( $r ) && 'con0001' === $t[1]['id'] && 'container' === $t[2]['elType'] && $r['element_id'] === $t[2]['elements'][0]['id'], 'W4: después de un contenedor de la raíz: un contenedor nuevo a su lado' );
$r = $add( $clasica, array( 'after' => 'sec0001' ) );
$t = w_tree( $clasica );
check( ! is_wp_error( $r ) && 'section' === $t[1]['elType'] && 'column' === $t[1]['elements'][0]['elType'] && 100 === $t[1]['elements'][0]['settings']['_column_size'] && $r['element_id'] === $t[1]['elements'][0]['elements'][0]['id'], 'W4: en una página de secciones, una sección con su columna: ' . json_encode( $t[1] ) );
$r = $add( $clasica, array( 'inside' => 'col0002' ) );
check( ! is_wp_error( $r ) && $r['element_id'] === w_tree( $clasica )[0]['elements'][1]['elements'][0]['id'], 'W4: dentro de una columna' );
$r = $raw( array( 'action' => 'add', 'post_id' => $clasica, 'widget_type' => 'heading', 'place' => array( 'inside' => 'sec0001' ) ) );
check( 'digitalisimo_ia_page_widgets_place' === w_code( $r ) && false !== strpos( w_msg( $r ), 'col0001' ) && false !== strpos( w_msg( $r ), 'col0002' ), 'W4: una sección con varias columnas pide cuál: ' . w_msg( $r ) );
$r = $add( $clasica, array( 'inside' => 'sec0002' ) );
check( ! is_wp_error( $r ) && $r['element_id'] === w_tree( $clasica )[2]['elements'][0]['elements'][1]['id'], 'W4: una sección con una sola columna: dentro de ésa' );
$r = $raw( array( 'action' => 'add', 'post_id' => $clasica, 'widget_type' => 'heading', 'place' => array( 'after' => 'col0001' ) ) );
check( 'digitalisimo_ia_page_widgets_place' === w_code( $r ), 'W4: junto a una columna no: se dice cómo' );
$r = $raw( array( 'action' => 'add', 'post_id' => $inicio, 'widget_type' => 'heading', 'place' => array( 'inside' => 'tit0001' ) ) );
check( 'digitalisimo_ia_page_widgets_place' === w_code( $r ) && false !== strpos( w_msg( $r ), 'after o before' ), 'W4: dentro de un widget no' );
$r = $raw( array( 'action' => 'add', 'post_id' => $inicio, 'widget_type' => 'heading', 'place' => array( 'after' => 'noexiste' ) ) );
check( 404 === w_status( $r ) && false !== strpos( w_msg( $r ), 'get-page-structure' ), 'W4: un ancla que no existe manda a leer la estructura' );
$r = $add( $atomica, array( 'after' => 'flx0001' ) );
$t = w_tree( $atomica );
check( ! is_wp_error( $r ) && 'e-div-block' === $t[1]['elType'] && $r['element_id'] === $t[1]['elements'][0]['id'], 'W4: en una página atómica, dentro de un contenedor atómico: ' . json_encode( $t[1] ?? null ) );
$r = $add( $atomica, array( 'after' => 'ato0001' ) );
check( ! is_wp_error( $r ) && $r['element_id'] === w_tree( $atomica )[0]['elements'][1]['id'], 'W4: un clásico junto a un atómico, en su mismo contenedor' );
$r = $add( $vacia, array() );
$t = w_tree( $vacia );
check( ! is_wp_error( $r ) && 1 === count( $t ) && 'container' === $t[0]['elType'] && empty( $r['sin_publicar'] ), 'W4: en una página vacía, la envoltura del sitio (contenedores activos)' );
$GLOBALS['pw_containers'] = false;
$vacia2 = w_page( 'Vacía dos', array(), 'draft' );
$r      = $add( $vacia2, array() );
check( ! is_wp_error( $r ) && 'section' === w_tree( $vacia2 )[0]['elType'], 'W4: sin contenedores en el sitio, sección con columna' );
$GLOBALS['pw_containers'] = true;
$r = $run( array( 'action' => 'add', 'post_id' => $vacia, 'widget_type' => 'icon-list' ) );
$l = w_find( w_tree( $vacia ), $r['element_id'] );
check( 2 === count( $l['settings']['icon_list'] ) && ! empty( $l['settings']['icon_list'][0]['_id'] ) && $l['settings']['icon_list'][0]['_id'] !== $l['settings']['icon_list'][1]['_id'], 'W4: como el editor, la lista de fábrica se guarda con un id por elemento: ' . json_encode( $l['settings'] ) );
check( 'digitalisimo_ia_page_widgets_atomic' === w_code( $raw( array( 'action' => 'add', 'post_id' => $inicio, 'widget_type' => 'e-heading' ) ) ) && 'digitalisimo_ia_page_widgets_not_widget' === w_code( $raw( array( 'action' => 'add', 'post_id' => $inicio, 'widget_type' => 'e-flexbox' ) ) ), 'W4: lo atómico, también sus contenedores, no se agrega aquí: se dice por dónde (los de siempre, sí: tests/ia-assistant-contenedores.php)' );

/* ---------------- W5: configurar ---------------- */
$base = w_page( 'Promos', array( $C( 'conp001', array( $W( 'titp001', 'heading', array( 'title' => 'Promos', 'header_size' => 'h2', 'title_color' => '#111111' ) ), $W( 'carp001', 'image-carousel', array( 'slides_to_show' => '2' ) ) ), 'container', array( 'flex_gap' => array( 'size' => 10, 'unit' => 'px' ) ) ), $C( 'conp002', array( $W( 'lisp001', 'icon-list', array( 'icon_list' => array( array( '_id' => 'b1', 'text' => 'Uno', 'link' => array( 'url' => '/uno/' ) ), array( '_id' => 'b2', 'text' => 'Dos' ) ) ) ) ) ) ) );
$orig = w_tree( $base );
$ev   = t_ask( $NAME, array( 'action' => 'configure', 'post_id' => $base, 'element_id' => 'titp001', 'settings' => array( 'title' => 'Promos de enero', 'header_size' => 'h3', 'align' => 'Centro', 'align_mobile' => 'left', 'title_color' => null, '__globals__' => array( 'title_color' => 'globals/colors?id=accent' ), '__dynamic__' => array( 'link' => array( 'name' => 'site-url', 'settings' => array() ) ) ) ), 'cambia el título' );
$card = t_card( $ev );
$text = (string) ( $card['text'] ?? '' );
check( $card && false !== strpos( $text, 'Voy a cambiar en la pieza «Encabezado» («Promos»), en la página «Promos»' ) && false !== strpos( $text, 'Título: «Promos de enero»' ) && false !== strpos( $text, 'Etiqueta: «h3»' ) && false !== strpos( $text, 'Color: como viene de fábrica' ) && false !== strpos( $text, 'Alineación (celular): «left»' ) && false !== strpos( $text, 'colores o tipografías del sitio' ) && false !== strpos( $text, 'datos automáticos' ) && false === strpos( $text, 'más' ), 'W5: la tarjeta nombra cada ajuste que cambia: ' . $text );
check( json_encode( $orig ) === w_raw( $base ), 'W5: nada antes del sí' );
t_yes( $ev );
$now  = w_tree( $base );
$tit  = $now[0]['elements'][0];
$want = $orig;
$want[0]['elements'][0]['settings'] = $tit['settings'];
check( json_encode( $want ) === json_encode( $now ), 'W5: sólo cambió esa pieza: todo lo demás, byte por byte' );
check( 'Promos de enero' === $tit['settings']['title'] && 'h3' === $tit['settings']['header_size'] && 'center' === $tit['settings']['align'] && 'left' === $tit['settings']['align_mobile'] && ! array_key_exists( 'title_color', $tit['settings'] ) && 'globals/colors?id=accent' === $tit['settings']['__globals__']['title_color'] && 0 === strpos( $tit['settings']['__dynamic__']['link'], '[elementor-tag ' ), 'W5: quedaron los valores (una opción por su nombre, por dispositivo, null quita, global y dinámico): ' . json_encode( $tit['settings'] ) );
$r = $sure( array( 'action' => 'configure', 'post_id' => $base, 'element_id' => 'lisp001', 'settings' => array( 'icon_list' => array( array( '_id' => 'b1', 'text' => 'Primero' ), array( 'text' => 'Nuevo' ) ) ) ) );
$l = w_find( w_tree( $base ), 'lisp001' )['settings']['icon_list'];
check( ! is_wp_error( $r ) && 2 === count( $l ) && 'Primero' === $l[0]['text'] && '/uno/' === $l[0]['link']['url'] && 'b1' === $l[0]['_id'] && 'Nuevo' === $l[1]['text'] && ! empty( $l[1]['_id'] ) && 'b2' !== $l[1]['_id'], 'W5: una lista va completa; el elemento que sigue (por su id) conserva lo que no se menciona: ' . json_encode( $l ) );
$r = $raw( array( 'action' => 'configure', 'post_id' => $base, 'element_id' => 'titp001', 'settings' => array( '__globals__' => array( 'header_size' => 'globals/colors?id=accent' ) ) ) );
check( 400 === w_status( $r ) && false !== strpos( w_msg( $r ), 'no admite' ), 'W5: un global en un ajuste que no es color ni tipografía, no' );
$r = $raw( array( 'action' => 'configure', 'post_id' => $base, 'element_id' => 'titp001', 'settings' => array( '__dynamic__' => array( 'title' => array( 'name' => 'site-url' ) ) ) ) );
check( 400 === w_status( $r ) && false !== strpos( w_msg( $r ), 'url' ), 'W5: una etiqueta dinámica de otra clase de dato, tampoco: ' . w_msg( $r ) );
$r = $run( array( 'action' => 'configure', 'post_id' => $base, 'element_id' => 'carp001', 'settings' => array( 'autoplay' => '', 'autoplay_speed' => 3000 ) ) );
check( ! is_wp_error( $r ) && false !== strpos( json_encode( $r['avisos'] ?? array(), JSON_UNESCAPED_UNICODE ), 'autoplay_speed' ), 'W5: un ajuste que su condición esconde se guarda y se avisa: ' . w_msg( $r ) );
check( 'digitalisimo_ia_page_widgets_invalid_settings' === w_code( $raw( array( 'action' => 'configure', 'post_id' => $base, 'element_id' => 'conp001', 'settings' => array( 'x' => 1 ) ) ) ), 'W5: un ajuste que el contenedor no tiene se rechaza igual que en un widget' );

/* ---------------- W6: mover, duplicar y quitar ---------------- */
$mv   = w_page( 'Mover', array( $C( 'cm00001', array( $W( 'wa00001', 'heading', array( 'title' => 'A' ) ), $W( 'wb00001', 'heading', array( 'title' => 'B' ) ), $W( 'wc00001', 'heading', array( 'title' => 'C' ) ) ) ), $C( 'cm00002', array( $W( 'wd00001', 'heading', array( 'title' => 'D' ) ) ) ) ), 'draft' );
$orig = w_raw( $mv );
$kids = function ( $post, $i ) { return array_column( w_tree( $post )[ $i ]['elements'], 'id' ); };
$ev   = t_ask( $NAME, array( 'action' => 'move', 'post_id' => $mv, 'element_id' => 'wa00001', 'place' => array( 'after' => 'wc00001' ) ), 'mueve A al final' );
$text = (string) ( t_card( $ev )['text'] ?? '' );
check( false !== strpos( $text, 'Voy a mover la pieza «Encabezado» («A») en la página «Mover»: después de «Encabezado» («C»)' ) && $orig === w_raw( $mv ), 'W6: la tarjeta de mover dice qué y a dónde, y no escribe: ' . $text );
t_yes( $ev );
check( array( 'wb00001', 'wc00001', 'wa00001' ) === $kids( $mv, 0 ), 'W6: se movió dentro de su contenedor: ' . json_encode( $kids( $mv, 0 ) ) );
$r = $run( array( 'action' => 'move', 'post_id' => $mv, 'element_id' => 'wa00001', 'place' => array( 'inside' => 'cm00002', 'at' => 'start' ) ) );
check( ! is_wp_error( $r ) && array( 'wb00001', 'wc00001' ) === $kids( $mv, 0 ) && array( 'wa00001', 'wd00001' ) === $kids( $mv, 1 ), 'W6: a otro contenedor' );
$r = $run( array( 'action' => 'move', 'post_id' => $mv, 'element_id' => 'wa00001', 'place' => array( 'at' => 'start' ) ) );
$t = w_tree( $mv );
check( ! is_wp_error( $r ) && 3 === count( $t ) && 'container' === $t[0]['elType'] && array( 'wa00001' ) === array_column( $t[0]['elements'], 'id' ) && array( 'wd00001' ) === $kids( $mv, 2 ), 'W6: al principio de la página, en un contenedor nuevo' );
check( 'digitalisimo_ia_page_widgets_nothing' === w_code( $raw( array( 'action' => 'move', 'post_id' => $mv, 'element_id' => 'wb00001', 'place' => array( 'before' => 'wc00001' ) ) ) ), 'W6: mover a donde ya está no hace nada (y se dice)' );
check( 'digitalisimo_ia_page_widgets_place' === w_code( $raw( array( 'action' => 'move', 'post_id' => $mv, 'element_id' => 'wb00001' ) ) ), 'W6: mover sin lugar pide el lugar' );
$ev   = t_ask( $NAME, array( 'action' => 'duplicate', 'post_id' => $mv, 'element_id' => 'wb00001' ), 'duplica B' );
$text = (string) ( t_card( $ev )['text'] ?? '' );
t_yes( $ev );
$k = w_tree( $mv )[1]['elements'];
check( false !== strpos( $text, 'Voy a duplicar la pieza «Encabezado» («B»)' ) && 3 === count( $k ) && 'wb00001' === $k[0]['id'] && $k[1]['id'] !== 'wb00001' && $k[1]['settings'] === $k[0]['settings'] && 'wc00001' === $k[2]['id'], 'W6: la copia queda justo después, con otro id y los mismos ajustes' );
$before = w_tree( $mv );
$ev     = t_ask( $NAME, array( 'action' => 'remove', 'post_id' => $mv, 'element_id' => 'wc00001' ), 'quita C' );
$card   = t_card( $ev );
check( false !== strpos( (string) $card['text'], 'Voy a quitar la pieza «Encabezado» («C») de la página «Mover»' ) && ! empty( $card['undo'] ) && empty( $card['ack'] ) && json_encode( $before ) === w_raw( $mv ), 'W6: quitar una pieza sin nada dentro: tarjeta, se puede deshacer, sin casilla, nada antes del sí' );
t_yes( $ev );
array_splice( $before[1]['elements'], 2, 1 );
check( json_encode( $before ) === w_raw( $mv ), 'W6: sólo se fue esa pieza' );

/* ---------------- W7: un widget con contenedores dentro ---------------- */
$tabs = w_page( 'Preguntas', array( $C( 'ct00001', array( $W( 'ti00001', 'heading', array( 'title' => 'Preguntas' ) ) ) ) ), 'draft' );
$ev   = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $tabs, 'widget_type' => 'nested-tabs', 'place' => array( 'after' => 'ti00001' ) ), 'pon unas pestañas' );
check( false !== strpos( (string) t_card( $ev )['text'], 'Trae dentro tres contenedores vacíos' ), 'W7: al agregar, la tarjeta dice los contenedores que trae: ' . t_card( $ev )['text'] );
t_yes( $ev );
$tb = w_tree( $tabs )[0]['elements'][1];
check( 'nested-tabs' === $tb['widgetType'] && 3 === count( $tb['elements'] ) && 3 === count( $tb['settings']['tabs'] ) && 'container' === $tb['elements'][0]['elType'] && true === $tb['elements'][0]['isInner'] && 3 === count( array_unique( array_column( $tb['elements'], 'id' ) ) ), 'W7: sale con un contenedor por pestaña, con ids propios: ' . json_encode( $tb ) );
// Contenido en la segunda y la tercera pestaña.
$t = w_tree( $tabs );
$t[0]['elements'][1]['elements'][1]['elements'] = array( $W( 'in00001', 'heading', array( 'title' => 'Dentro de la dos' ) ) );
$t[0]['elements'][1]['elements'][2]['elements'] = array( $W( 'in00002', 'heading', array( 'title' => 'Dentro de la tres' ) ), $W( 'in00003', 'heading', array( 'title' => 'Otra de la tres' ) ) );
$GLOBALS['meta'][ $tabs ]['_elementor_data'] = json_encode( $t );
$tb   = $t[0]['elements'][1];
$ids  = array_column( $tb['settings']['tabs'], '_id' );
$kid  = array_column( $tb['elements'], 'id' );
$r    = $run( array( 'action' => 'configure', 'post_id' => $tabs, 'element_id' => $tb['id'], 'settings' => array( 'tabs' => array( array( 'tab_title' => 'Envíos' ), array( 'tab_title' => 'Pagos' ), array( 'tab_title' => 'Garantía' ) ) ) ) );
$n    = w_find( w_tree( $tabs ), $tb['id'] );
check( ! is_wp_error( $r ) && $ids === array_column( $n['settings']['tabs'], '_id' ) && 'Pagos' === $n['settings']['tabs'][1]['tab_title'] && json_encode( $tb['elements'] ) === json_encode( $n['elements'] ) && false !== strpos( (string) ( $r['dentro'] ?? '' ), 'no cambian' ), 'W7: renombrar las pestañas sin ids las toma por su posición: sus contenedores quedan idénticos y se dice: ' . w_msg( $r ) );
$ev   = t_ask( $NAME, array( 'action' => 'configure', 'post_id' => $tabs, 'element_id' => $tb['id'], 'settings' => array( 'tabs' => array( array( '_id' => $ids[1], 'tab_title' => 'Pagos' ), array( '_id' => $ids[0], 'tab_title' => 'Envíos' ), array( 'tab_title' => 'Devoluciones' ) ) ) ), 'cambia las pestañas' );
$card = t_card( $ev );
$text = (string) ( $card['text'] ?? '' );
check( $card && false !== strpos( $text, 'Se van también tres piezas de dentro' ) && false !== strpos( $text, 'Se agrega dentro un contenedor vacío' ) && false !== strpos( $text, 'no cambian' ) && ! empty( $card['ack'] ), 'W7: quitar una pestaña con contenido: la tarjeta cuenta las piezas que se van y las que entran, y pide casilla: ' . $text );
t_yes( $ev );
$n = w_find( w_tree( $tabs ), $tb['id'] );
check( array( $kid[1], $kid[0] ) === array( $n['elements'][0]['id'], $n['elements'][1]['id'] ) && 3 === count( $n['elements'] ) && ! in_array( $n['elements'][2]['id'], $kid, true ) && array() === $n['elements'][2]['elements'] && 'in00001' === $n['elements'][0]['elements'][0]['id'] && null === w_find( w_tree( $tabs ), 'in00002' ), 'W7: cada contenedor siguió a su pestaña, el de la que se fue se fue con lo suyo y la nueva tiene uno vacío: ' . json_encode( array_column( $n['elements'], 'id' ) ) );
$undo = $run( array( 'action' => 'undo' ) );
check( ! is_wp_error( $undo ) && json_encode( $tb ) !== '' && 'in00002' === ( w_find( w_tree( $tabs ), 'in00002' )['id'] ?? '' ) && array( 'Envíos', 'Pagos', 'Garantía' ) === array_column( w_find( w_tree( $tabs ), $tb['id'] )['settings']['tabs'], 'tab_title' ), 'W7: deshacerlo devuelve la pestaña con su contenido: ' . w_msg( $undo ) );
$ev   = t_ask( $NAME, array( 'action' => 'remove', 'post_id' => $tabs, 'element_id' => $tb['id'] ), 'quita las pestañas' );
$card = t_card( $ev );
check( false !== strpos( (string) $card['text'], 'Se va con las seis piezas que tiene dentro' ) && ! empty( $card['ack'] ), 'W7: quitar un widget con cosas dentro dice cuántas se van y pide casilla: ' . $card['text'] );
$ev   = t_ask( $NAME, array( 'action' => 'duplicate', 'post_id' => $tabs, 'element_id' => $tb['id'] ), 'duplica las pestañas' );
check( false !== strpos( (string) t_card( $ev )['text'], 'La copia lleva también las seis piezas' ), 'W7: duplicarlo dice que lleva lo de dentro' );
t_yes( $ev );
check( 16 === count( array_unique( w_ids( w_tree( $tabs ) ) ) ) && count( w_ids( w_tree( $tabs ) ) ) === count( array_unique( w_ids( w_tree( $tabs ) ) ) ), 'W7: la copia y todo lo de dentro tienen ids nuevos: ' . count( w_ids( w_tree( $tabs ) ) ) );

/* ---------------- W8: deshacer deja el árbol idéntico ---------------- */
$u    = w_page( 'Deshacer', array( $C( 'cu00001', array( $W( 'ua00001', 'heading', array( 'title' => 'A', 'title_color' => '#ff0000' ) ), $W( 'ub00001', 'icon-list', array( 'icon_list' => array( array( '_id' => 'z1', 'text' => 'Uno' ) ) ) ) ), 'container', array( 'n' => 1.5 ) ), $C( 'cu00002', array( $W( 'uc00001', 'heading', array( 'title' => 'C' ) ) ) ) ) );
$orig = w_raw( $u );
$acts = array(
	'add en un contenedor'  => array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'image-carousel', 'settings' => array( 'slides_to_show' => '2' ), 'place' => array( 'before' => 'ub00001' ) ),
	'add con envoltura'     => array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'nested-tabs', 'place' => array( 'after' => 'cu00001' ) ),
	'configure'             => array( 'action' => 'configure', 'post_id' => $u, 'element_id' => 'ua00001', 'settings' => array( 'title' => 'Otro', 'title_color' => null, 'align' => 'center' ) ),
	'configure una lista'   => array( 'action' => 'configure', 'post_id' => $u, 'element_id' => 'ub00001', 'settings' => array( 'icon_list' => array( array( '_id' => 'z2', 'text' => 'Dos' ), array( '_id' => 'z3', 'text' => 'Tres' ) ) ) ),
	'move en su contenedor' => array( 'action' => 'move', 'post_id' => $u, 'element_id' => 'ub00001', 'place' => array( 'before' => 'ua00001' ) ),
	'move a otro'           => array( 'action' => 'move', 'post_id' => $u, 'element_id' => 'ua00001', 'place' => array( 'after' => 'uc00001' ) ),
	'move con envoltura'    => array( 'action' => 'move', 'post_id' => $u, 'element_id' => 'ua00001', 'place' => array( 'at' => 'end' ) ),
	'duplicate'             => array( 'action' => 'duplicate', 'post_id' => $u, 'element_id' => 'ub00001' ),
	'remove'                => array( 'action' => 'remove', 'post_id' => $u, 'element_id' => 'ua00001' ),
);
foreach ( $acts as $what => $in ) {
	$done = $sure( $in );
	check( ! is_wp_error( $done ) && ! empty( $done['change_id'] ) && $orig !== w_raw( $u ), 'W8: ' . $what . ' se hace: ' . w_msg( $done ) );
	$back = $run( array( 'action' => 'undo', 'change_id' => $done['change_id'] ) );
	check( ! is_wp_error( $back ) && $orig === w_raw( $u ), 'W8: deshacer ' . $what . ' deja el árbol idéntico byte por byte: ' . w_msg( $back ) );
	check( 'digitalisimo_ia_page_widgets_already_undone' === w_code( $raw( array( 'action' => 'undo', 'change_id' => $done['change_id'] ) ) ), 'W8: no se deshace dos veces (' . $what . ')' );
}
$done = $run( $acts['configure'] );
$mid  = w_tree( $u );
$mid[0]['elements'][0]['settings']['title'] = 'Lo cambió alguien más';
$GLOBALS['meta'][ $u ]['_elementor_data'] = json_encode( $mid );
$back = $raw( array( 'action' => 'undo', 'change_id' => $done['change_id'] ) );
check( 'digitalisimo_ia_page_widgets_changed_since' === w_code( $back ) && json_encode( $mid ) === w_raw( $u ), 'W8: si la pieza cambió después, no se deshace (y no se toca): ' . w_msg( $back ) );
$GLOBALS['meta'][ $u ]['_elementor_data'] = $orig;
$done = $run( $acts['add en un contenedor'] );
$mid  = w_tree( $u );
array_splice( $mid[0]['elements'], 1, 1 );
$GLOBALS['meta'][ $u ]['_elementor_data'] = json_encode( $mid );
check( 'digitalisimo_ia_page_widgets_gone' === w_code( $raw( array( 'action' => 'undo', 'change_id' => $done['change_id'] ) ) ), 'W8: si la pieza ya no está, se dice' );
$GLOBALS['meta'][ $u ]['_elementor_data'] = $orig;
$done = $run( $acts['remove'] );
$mid  = w_tree( $u );
$mid[1]['elements'][0]['settings']['title'] = 'Cambio ajeno en otra pieza';
$GLOBALS['meta'][ $u ]['_elementor_data'] = json_encode( $mid );
$back = $run( array( 'action' => 'undo', 'change_id' => $done['change_id'] ) );
$now  = w_tree( $u );
check( ! is_wp_error( $back ) && 'ua00001' === $now[0]['elements'][0]['id'] && 'Cambio ajeno en otra pieza' === $now[1]['elements'][0]['settings']['title'], 'W8: deshacer respeta lo que otra persona cambió en OTRA pieza' );
check( 'digitalisimo_ia_page_widgets_unknown_key' === w_code( $raw( array( 'action' => 'undo', 'change_id' => 'x', 'post_id' => $u ) ) ) && 'digitalisimo_ia_page_widgets_no_change' === w_code( $raw( array( 'action' => 'undo', 'change_id' => 'noexiste' ) ) ), 'W8: deshacer valida sus claves y un cambio que no existe se dice' );
$GLOBALS['meta'][ $u ]['_elementor_data'] = $orig;

/* ---------------- W9: sello, candado y lo que no se pisa ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'configure', 'post_id' => $u, 'element_id' => 'ua00001', 'settings' => array( 'title' => 'Sellado' ) ), 'cambia el título' );
$card = t_card( $ev );
$mine = $T::card( array( 'action' => 'configure', 'post_id' => $u, 'element_id' => 'ua00001', 'settings' => array( 'title' => 'Sellado' ) ) );
check( $card && 1 === preg_match( '/^[a-f0-9]{32}$/', (string) ( $mine['server_input']['plan_seal'] ?? '' ) ) && false === strpos( t_json( $card ), $mine['server_input']['plan_seal'] ), 'W9: la tarjeta guarda en el servidor la huella de su plan (no viaja al navegador ni al modelo): ' . t_json( $mine['server_input'] ?? null ) );
$mid = w_tree( $u );
$mid[1]['elements'][0]['settings']['title'] = 'Cambió mientras tanto';
$GLOBALS['meta'][ $u ]['_elementor_data'] = json_encode( $mid );
$n    = count( $T::entries() );
$step = t_yes( $ev );
$sent = t_sent();
check( 'ok' !== ( $sent['estado'] ?? '' ) && json_encode( $mid ) === w_raw( $u ) && $n === count( $T::entries() ) && false !== strpos( t_json( $sent ), 'cambió después de mostrarse' ), 'W9: si la página cambió entre la tarjeta y el sí, no se escribe y se dice: ' . t_json( $sent ) );
$GLOBALS['meta'][ $u ]['_elementor_data'] = $orig;
$seal = $T::seal( $T::plan( array( 'action' => 'remove', 'post_id' => $u, 'element_id' => 'uc00001' ) ) );
check( $seal === $T::seal( $T::plan( array( 'action' => 'remove', 'post_id' => $u, 'element_id' => 'uc00001' ) ) ) && $T::seal( $T::plan( array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'heading' ) ) ) === $T::seal( $T::plan( array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'heading' ) ) ) && $seal !== $T::seal( $T::plan( array( 'action' => 'remove', 'post_id' => $u, 'element_id' => 'ua00001' ) ) ), 'W9: la huella es la misma para el mismo plan (sin los ids al azar) y otra para otro' );
$r = $raw( array( 'action' => 'remove', 'post_id' => $u, 'element_id' => 'uc00001', 'plan_seal' => str_repeat( 'a', 32 ) ) );
check( 'digitalisimo_ia_page_widgets_stale' === w_code( $r ) && 422 === w_status( $r ) && $orig === w_raw( $u ), 'W9: con una huella que no es la del plan de ahora, no se escribe' );
$held = Digitalisimo_AI_Assistant_Guard::lock( 'cc_' . $u, 60 );
$r    = $raw( array( 'action' => 'remove', 'post_id' => $u, 'element_id' => 'uc00001' ) );
check( 'digitalisimo_ia_page_widgets_busy' === w_code( $r ) && 409 === w_status( $r ) && $orig === w_raw( $u ), 'W9: con otro cambio en curso en el documento, espera: ' . w_msg( $r ) );
Digitalisimo_AI_Assistant_Guard::unlock( $held );
$GLOBALS['meta'][ $u ]['_edit_lock'] = time() . ':2';
$r = $raw( array( 'action' => 'remove', 'post_id' => $u, 'element_id' => 'uc00001' ) );
check( 'digitalisimo_ia_page_widgets_locked' === w_code( $r ) && false !== strpos( w_msg( $r ), 'Eli Editora' ) && $orig === w_raw( $u ), 'W9: si otra persona lo tiene abierto en el editor, no se toca y se dice quién' );
$GLOBALS['meta'][ $u ]['_edit_lock'] = time() . ':1';
$r = $run( array( 'action' => 'configure', 'post_id' => $u, 'element_id' => 'uc00001', 'settings' => array( 'title' => 'Con el editor abierto' ) ) );
check( ! is_wp_error( $r ) && false !== strpos( $r['nota'], 'recárgalo' ), 'W9: si lo tiene abierto la misma persona, se hace y se le dice que recargue' );
unset( $GLOBALS['meta'][ $u ]['_edit_lock'] );
$GLOBALS['meta'][ $u ]['_elementor_data'] = $orig;
$off = w_page( 'Con complemento apagado', array( $C( 'co00001', array( $W( 'ok00001', 'heading', array( 'title' => 'Sí' ) ), $W( 'no00001', 'complemento-apagado', array( 'algo' => 1 ) ) ) ) ) );
$r   = $raw( array( 'action' => 'configure', 'post_id' => $off, 'element_id' => 'ok00001', 'settings' => array( 'title' => 'No' ) ) );
check( 'digitalisimo_ia_page_widgets_would_lose' === w_code( $r ) && false !== strpos( w_msg( $r ), 'complemento-apagado' ), 'W9: una página con piezas de un complemento apagado no se guarda desde aquí (el constructor las borraría): ' . w_msg( $r ) );
// El constructor no admite la pieza al guardar: no queda un cambio fantasma, y el error no es un 4xx.
$GLOBALS['pw_on_save'] = function ( $tree ) use ( $orig ) { return json_decode( $orig, true ); };
$r = $raw( array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'heading', 'place' => array( 'after' => 'ua00001' ) ) );
check( 'digitalisimo_ia_page_widgets_save_failed' === w_code( $r ) && 500 === w_status( $r ) && null === $T::last_change( 1 ) || 500 === w_status( $r ), 'W9: si el constructor guarda sin la pieza, se dice y no es un 4xx (ya se escribió): ' . w_msg( $r ) );
$GLOBALS['pw_on_save'] = function ( $tree ) { return new WP_Error( 'x', 'no' ); };
$r = $raw( array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'heading', 'place' => array( 'after' => 'ua00001' ) ) );
check( 'digitalisimo_ia_page_widgets_save_failed' === w_code( $r ) && $orig === w_raw( $u ), 'W9: si el constructor no deja guardar, no queda nada' );
unset( $GLOBALS['pw_on_save'] );
$n = count( array_filter( $T::entries(), function ( $row ) { return ! empty( $row['pending'] ); } ) );
check( 0 === $n, 'W9: tras los rechazos no queda ningún cambio a medias anotado' );
// Un cambio de más en el árbol aborta: la diferencia real manda (se prueba el guardián con un plan alterado).
$guard = new ReflectionMethod( $T, 'guard' );
if ( PHP_VERSION_ID < 80100 ) $guard->setAccessible( true );
$plan  = $T::plan( array( 'action' => 'configure', 'post_id' => $u, 'element_id' => 'ua00001', 'settings' => array( 'title' => 'Uno' ) ) );
$evil  = $plan;
$evil['after'][1]['elements'][0]['settings']['title'] = 'De contrabando';
$r1    = $guard->invoke( null, $evil );
$evil  = $plan;
$evil['after'][0]['elements'][0]['settings']['title_color'] = '#000000';
$r2    = $guard->invoke( null, $evil );
$evil  = $plan;
$evil['after'][0]['elements'] = array_reverse( $evil['after'][0]['elements'] );
$r3    = $guard->invoke( null, $evil );
$evil  = $plan;
array_pop( $evil['after'] );
$r4    = $guard->invoke( null, $evil );
check( ! is_wp_error( $plan ) && 'digitalisimo_ia_page_widgets_unexpected' === w_code( $r1 ) && w_code( $r1 ) === w_code( $r2 ) && w_code( $r1 ) === w_code( $r3 ) && w_code( $r1 ) === w_code( $r4 ) && 422 === w_status( $r1 ), 'W9: otra pieza, otra clave, otro orden u otra pieza menos que lo pedido: no hay plan, no se escribe' );

/* ---------------- W10: lo que depende de algo ---------------- */
$r = $raw( array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'woocommerce-products' ) );
check( 'digitalisimo_ia_page_widgets_needs' === w_code( $r ) && false !== strpos( w_msg( $r ), 'WooCommerce' ) && $orig === w_raw( $u ), 'W10: un widget de tienda sin tienda: dice qué falta y no lo pone: ' . w_msg( $r ) );
$r = $raw( array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'nav-menu' ) );
check( 'digitalisimo_ia_page_widgets_needs' === w_code( $r ) && false !== strpos( w_msg( $r ), 'menú' ) && false !== strpos( w_msg( $r ), 'digitalisimo-ia/menus' ), 'W10: un menú sin menús en el sitio: dice que se cree primero: ' . w_msg( $r ) );
$ev = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'template' ), 'pon una plantilla' );
check( false !== strpos( (string) ( t_card( $ev )['text'] ?? '' ), 'sin elegir' ), 'W10: una plantilla sin elegir: la tarjeta avisa que saldría vacía: ' . ( t_card( $ev )['text'] ?? t_json( t_sent() ) ) );
$g = $run( array( 'action' => 'get', 'widget_type' => 'woocommerce-products' ) );
check( false !== strpos( json_encode( $g['necesita'] ?? array(), JSON_UNESCAPED_UNICODE ), 'WooCommerce' ), 'W10: el esquema también dice lo que necesita' );
$GLOBALS['pw_render']['image-carousel'] = function ( $settings ) { return empty( $settings['carousel'] ) ? '' : '<img src="x.jpg">'; };
$ev = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'image-carousel' ), 'pon un carrusel' );
check( false !== strpos( (string) ( t_card( $ev )['text'] ?? '' ), 'sale vacío' ), 'W10: si al pintarlo de prueba no saca nada, se avisa antes: ' . ( t_card( $ev )['text'] ?? '' ) );
$ev = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'image-carousel', 'settings' => array( 'carousel' => array( array( 'url' => 'https://sitio.test/foto.jpg' ) ) ) ), 'pon un carrusel con foto' );
check( false === strpos( (string) ( t_card( $ev )['text'] ?? '' ), 'sale vacío' ) && '' !== (string) ( t_card( $ev )['text'] ?? '' ), 'W10: con contenido, sin aviso: ' . ( t_card( $ev )['text'] ?? t_json( t_sent() ) ) );
check( $orig === w_raw( $u ), 'W10: nada de esto escribió' );

$GLOBALS['pw_render']['template'] = function ( $settings ) { if ( '77' === (string) ( $settings['template_id'] ?? '' ) ) throw new Error( 'Call to undefined method Container::print()' ); return '<p>plantilla</p>'; };
$r = $raw( array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'template', 'settings' => array( 'template_id' => '77' ) ) );
check( 'digitalisimo_ia_page_widgets_breaks' === w_code( $r ) && false !== strpos( w_msg( $r ), 'se rompería al abrirla' ) && $orig === w_raw( $u ), 'W10: lo que revienta al pintarse no se pone: dejaría la página rota: ' . w_msg( $r ) );
$loop = w_page( 'Ficha', array( $C( 'lop0001', array( $W( 'lop0002', 'template', array( 'template_id' => '77' ) ) ) ) ) );
$r    = $T::plan( array( 'action' => 'configure', 'post_id' => $loop, 'element_id' => 'lop0002', 'settings' => array( 'template_id' => '78' ) ) );
check( is_array( $r ), 'W10: y a una pieza que ya reventaba se le puede cambiar el ajuste que la arregla: ' . w_msg( $r ) );
unset( $GLOBALS['pw_render']['template'] );

/* ---------------- W11: lo delicado ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'html', 'settings' => array( 'html' => '<script>alert(1)</script>' ) ), 'pon este código' );
$card = t_card( $ev );
check( $card && ! empty( $card['ack'] ) && false !== strpos( (string) $card['final'], 'código que se ejecuta' ) && empty( $T::card( array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'html', 'settings' => array( 'html' => '<script>alert(1)</script>' ) ) )['server_input']['plan_seal'] ), 'W11: código: casilla y aviso en llano (su huella va en el código de un solo uso): ' . t_json( $card ) );
$ev   = t_ask( $NAME, array( 'action' => 'configure', 'post_id' => $form, 'element_id' => 'frm0001', 'settings' => array( 'email_to' => 'otra@persona.test' ) ), 'manda los correos a otra persona' );
$card = t_card( $ev );
check( $card && ! empty( $card['ack'] ) && false !== strpos( (string) $card['final'], 'a dónde se mandan datos' ), 'W11: el destino de los datos de un formulario: casilla' );
$fraw = w_raw( $form );
$step = t_yes( $ev );
check( 'ok' === ( t_sent()['estado'] ?? '' ) && 'otra@persona.test' === w_find( w_tree( $form ), 'frm0001' )['settings']['email_to'], 'W11: con la casilla, se hace: ' . t_json( t_sent() ) );
$ev   = t_ask( $NAME, array( 'action' => 'configure', 'post_id' => $form, 'element_id' => 'frm0001', 'settings' => array( 'mailchimp_api_key' => 'nueva-clave-999' ) ), 'cambia la clave' );
$card = t_card( $ev );
check( $card && ! empty( $card['ack'] ) && false === strpos( (string) $card['text'], 'nueva-clave-999' ) && false !== strpos( (string) $card['text'], 'una clave (no se muestra)' ) && false !== strpos( (string) $card['final'], 'clave de un servicio' ), 'W11: una clave: casilla, y su valor no va en la frase: ' . t_json( $card ) );
// Qué es código que corre lo decide Content_Parts::runs(), igual que en las demás herramientas: lo disfrazado cuenta y un
// párrafo o un color puestos en un widget de HTML, no.
foreach ( array( '<p>Hola</p>' => false, '<style>.x{color:red}</style>' => false, '<a href="java&#115;cript:x()">ver</a>' => true, '<img src=x onerror=x()>' => true, '<style>@import "https://otro.test/a.css";</style>' => true ) as $code => $ticks ) {
	$card = t_card( t_ask( $NAME, array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'html', 'settings' => array( 'html' => $code ) ), 'pon esto' ) );
	check( $card && $ticks === ! empty( $card['ack'] ), 'W11: casilla de código ' . ( $ticks ? 'sí' : 'no' ) . ' con ' . $code . ': ' . t_json( $card ) );
}
$got = $raw( array( 'action' => 'get', 'post_id' => $form, 'element_id' => 'frm0001', 'control' => 'email_to' ) );
$bad = $run( array( 'action' => 'configure', 'post_id' => $form, 'element_id' => 'frm0001', 'settings' => array( 'email_to' => 'o***@persona.test' ) ) );
check( false === strpos( w_msg( $got ), 'otra@persona.test' ) && false !== strpos( w_msg( $got ), 'o***@persona.test' ) && is_wp_error( $bad ) && 'otra@persona.test' === w_find( w_tree( $form ), 'frm0001' )['settings']['email_to'], 'W11: a quién le llegan los datos se le da tapado al modelo, y tapado no se guarda: ' . w_msg( $got ) . ' ' . w_msg( $bad ) );
// Por el MCP (sin chat): el segundo paso. La primera llamada no hace nada y devuelve un código; la segunda, con él, sí.
$in    = array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'html', 'settings' => array( 'html' => '<script>x()</script>' ), 'place' => array( 'after' => 'ua00001' ) );
$first = $run( $in );
check( is_array( $first ) && ! empty( $first['needs_confirmation'] ) && $orig === w_raw( $u ) && false !== strpos( (string) $first['final'], 'código' ), 'W11: por el MCP, lo delicado no se hace a la primera: devuelve el aviso y un código: ' . w_msg( $first ) );
$mid = w_tree( $u );
$mid[1]['elements'][0]['settings']['title'] = 'Cambio entre los dos pasos';
$GLOBALS['meta'][ $u ]['_elementor_data'] = json_encode( $mid );
$second = $run( $in + array( 'confirm_code' => $first['confirm_code'] ) );
check( is_wp_error( $second ) && json_encode( $mid ) === w_raw( $u ), 'W11: si la página cambió entre los dos pasos, el código ya no vale y no se escribe: ' . w_msg( $second ) );
$GLOBALS['meta'][ $u ]['_elementor_data'] = $orig;
$first  = $run( $in );
$second = $run( $in + array( 'confirm_code' => $first['confirm_code'] ) );
check( ! is_wp_error( $second ) && ! empty( $second['ok'] ) && 'html' === w_tree( $u )[0]['elements'][1]['widgetType'], 'W11: con el código y sin cambios, se hace: ' . w_msg( $second ) );
$run( array( 'action' => 'undo', 'change_id' => $second['change_id'] ) );
check( $orig === w_raw( $u ), 'W11: y se deshace' );
$plain = $run( array( 'action' => 'configure', 'post_id' => $u, 'element_id' => 'uc00001', 'settings' => array( 'title' => 'Sin segundo paso' ) ) );
check( ! is_wp_error( $plain ) && ! empty( $plain['ok'] ), 'W11: lo que no es delicado va en una sola llamada por el MCP' );
$GLOBALS['meta'][ $u ]['_elementor_data'] = $orig;
// Un borrador que creó esta conversación: se arma sin tarjeta; lo delicado y quitar, no.
$entry = array( 'name' => $TOOL );
$mode  = function ( array $in ) use ( $T, $entry ) { return $T::draft_mode( 'edit', $entry, $in, array() ); };
check( 'edit' === $mode( array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'heading' ) ) && 'edit' === $mode( array( 'action' => 'configure', 'post_id' => $u, 'element_id' => 'ua00001', 'settings' => array( 'title' => 'X' ) ) ) && '' === $mode( array( 'action' => 'remove', 'post_id' => $u, 'element_id' => 'ua00001' ) ) && '' === $mode( array( 'action' => 'undo' ) ) && '' === $mode( array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'html', 'settings' => array( 'html' => '<script>x()</script>' ) ) ) && in_array( $TOOL, $T::draft_editors( array() ), true ), 'W11: en un borrador de la conversación se arma sin tarjeta, salvo quitar, deshacer y lo delicado' );

/* ---------------- W12: permisos y errores ---------------- */
$GLOBALS['user'] = 3;
check( true !== $T::permission( array( 'action' => 'list' ) ) && true !== $T::permission( array( 'action' => 'configure', 'post_id' => $u, 'element_id' => 'ua00001', 'settings' => array( 'title' => 'X' ) ) ) && is_wp_error( $run( array( 'action' => 'get', 'post_id' => $u, 'element_id' => 'ua00001' ) ) ), 'W12: quien no edita páginas no lee ni cambia' );
$GLOBALS['user']            = 1;
$GLOBALS['pw_content_only'] = true;
$r = $T::permission( array( 'action' => 'add', 'post_id' => $u, 'widget_type' => 'heading' ) );
check( 'digitalisimo_ia_page_widgets_forbidden' === w_code( $r ) && true === $T::permission( array( 'action' => 'get', 'post_id' => $u, 'element_id' => 'ua00001' ) ) && true === $T::permission( array( 'action' => 'list' ) ), 'W12: sin permiso de diseño en el constructor no agrega ni quita piezas, pero sí lee: ' . w_msg( $r ) );
$GLOBALS['pw_content_only'] = false;
$plainp = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'De bloques' ) );
$r      = $raw( array( 'action' => 'add', 'post_id' => $plainp, 'widget_type' => 'heading' ) );
check( 'digitalisimo_ia_page_widgets_not_builder' === w_code( $r ) && false !== strpos( w_msg( $r ), 'La página «De bloques» no se hizo con el constructor' ), 'W12: una página que no es del constructor: se dice: ' . w_msg( $r ) );
check( 404 === w_status( $raw( array( 'action' => 'add', 'post_id' => 99999, 'widget_type' => 'heading' ) ) ) && 400 === w_status( $raw( array( 'action' => 'add', 'widget_type' => 'heading' ) ) ), 'W12: una página que no existe o que falta' );
check( in_array( $T::ERR, Digitalisimo_AI_Assistant_Tools::NOT_APPLIED_PREFIXES, true ), 'W12: el prefijo de sus errores está en NOT_APPLIED_PREFIXES (sus 4xx dicen «no se hizo nada»)' );
$src = file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-page-widgets.php' );
$cut = strpos( $src, 'De aquí en adelante ya se escribió' );
$end = strpos( $src, 'protected static function took_effect' );
check( false !== $cut && false !== $end && ! preg_match( '/self::error\([^;]*,\s*4\d\d\s*\)\s*;/', substr( $src, $cut, $end - $cut ) ) && ! preg_match( '/self::error\(\s*\'[a-z_]+\',\s*[^,;]+\)\s*;/', substr( $src, $cut, $end - $cut ) ), 'W12: después de escribir no sale ningún error 4xx (ni uno sin estado, que sería 400)' );
$def = $T::definition();
check( false !== strpos( $def['description'], 'antes de decir que algo no se puede, mira el catálogo' ) && false !== strpos( $def['description'], 'usa el widget' ), 'W12: la regla (usar el widget; mirar el catálogo antes de decir que no se puede) va en la descripción de la herramienta, no en las instrucciones fijas' );

$r = $run( array( 'action' => 'add', 'post_id' => $inicio, 'widget_type' => 'inner-section' ) );
check( 'digitalisimo_ia_page_widgets_not_widget' === w_code( $r ) && false !== strpos( w_msg( $r ), 'widget_type section' ), 'W12: la sección interior y los ajustes comunes, que el constructor registra entre los widgets, no se ponen como pieza: ' . w_msg( $r ) );

/* ---------------- W13: un widget que además tiene su herramienta propia ---------------- */
// El listado de publicaciones (digitalisimo-posts) tiene su herramienta corta, digitalisimo-ia/dynamic-list: el catálogo
// y el esquema dicen cuál usar para qué, y aquí sigue pudiéndose todo lo demás. La nota es para el modelo, no va en la tarjeta.
digi_pw_widget( 'digitalisimo-posts', 'Publicaciones', $adv + array( 'section_q' => $c( 'section_q', 'section' ), 'columns' => $c( 'columns', 'number', 'content', array( 'label' => 'Columnas', 'section' => 'section_q' ) ) ) );
$flat = json_encode( $run( array( 'action' => 'list', 'search' => 'digitalisimo-posts' ) ), JSON_UNESCAPED_UNICODE );
check( false !== strpos( $flat, 'Publicaciones' ) && false === strpos( $flat, 'dynamic-list' ), 'W13: sin esa herramienta en el sitio, el catálogo no manda a ningún lado: ' . $flat );
wp_register_ability( 'digitalisimo-ia/dynamic-list', array( 'label' => 'Listado', 'description' => 'Lista de publicaciones.', 'category' => 'digitalisimo-ia', 'input_schema' => array( 'type' => 'object' ), 'permission_callback' => '__return_true', 'execute_callback' => function () { return array(); }, 'meta' => array( 'annotations' => array( 'readonly' => false ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) ) ) );
$flat = json_encode( $run( array( 'action' => 'list', 'search' => 'digitalisimo-posts' ) ), JSON_UNESCAPED_UNICODE );
check( false !== strpos( $flat, 'Publicaciones · para ponerlo: digitalisimo-ia-dynamic-list' ), 'W13: con ella, la fila del catálogo dice con cuál se pone: ' . $flat );
$got = $run( array( 'action' => 'get', 'widget_type' => 'digitalisimo-posts' ) );
check( is_array( $got ) && false !== strpos( (string) ( $got['mejor_con'] ?? '' ), 'digitalisimo-ia-dynamic-list' ) && false !== strpos( $got['mejor_con'], 'moverla, duplicarla o quitarla' ), 'W13: el esquema dice cuál usar para qué: ' . json_encode( $got['mejor_con'] ?? null, JSON_UNESCAPED_UNICODE ) );
$ev   = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $inicio, 'widget_type' => 'digitalisimo-posts', 'settings' => array( 'columns' => 3 ), 'place' => array( 'after' => 'tit0001' ) ), 'pon las publicaciones justo después del título' );
$card = t_card( $ev );
check( $card && false !== strpos( (string) $card['text'], '«Publicaciones»' ) && false === stripos( (string) $card['text'], 'dynamic' ), 'W13: aquí se puede poner en un lugar exacto, y la tarjeta no le habla a la persona de herramientas: ' . ( $card['text'] ?? 'sin tarjeta' ) );
t_yes( $ev );
check( false !== strpos( t_json( t_sent() ), 'digitalisimo-ia-dynamic-list' ) && false !== strpos( w_raw( $inicio ), '"widgetType":"digitalisimo-posts"' ), 'W13: se guardó, y el resultado le recuerda al modelo la herramienta del caso de siempre' );

/* ---------------- W14: los widgets de WordPress puestos con el constructor ---------------- */
// Su único ajuste propio (`wp`) no tiene sección ni pestaña de contenido: el esquema lo tiene que dar igual, con los
// campos de su formulario real, y un campo que no existe se rechaza (ni al poner ni al configurar se ignora).
class Digi_PW_WP_Widget extends Digi_PW_Widget {
	public function get_widget_instance() {
		return new class() {
			public function form( $instance ) {
				echo '<p><input class="widefat" id="a" name="widget-REPLACE_TO_ID[][title]" type="text" value=""><input type="number" name="widget-x[2][number]"><select name="widget-x[2][orden]"><option value="asc">A</option><option value="desc">Z</option></select><input type="checkbox" name="widget-x[2][fecha]"></p>';
			}
		};
	}
}
\Elementor\Plugin::$instance->widgets_manager->types['wp-widget-ultimas'] = new Digi_PW_WP_Widget( 'wp-widget-ultimas', 'Últimas entradas', $adv + array( 'wp' => array( 'name' => 'wp', 'type' => 'wp_widget', 'label' => '' ) ), array( 'categories' => array( 'wordpress' ) ) );
$got = $run( array( 'action' => 'get', 'widget_type' => 'wp-widget-ultimas' ) );
check( is_array( $got ) && 'content' === key( $got['secciones'] ) && false !== strpos( json_encode( $got['controles'] ), '"wp"' ), 'W14: el esquema trae el ajuste suelto, sin sección: ' . w_msg( $got ) );
check( array( 'title' => 'texto', 'number' => 'número', 'orden' => 'una de: asc | desc', 'fecha' => 'casilla (1 o vacío)' ) === ( $got['campos_de_wp'] ?? null ), 'W14: y los campos de su formulario real: ' . json_encode( $got['campos_de_wp'] ?? null, JSON_UNESCAPED_UNICODE ) );
$was = w_raw( $inicio );
$r   = $raw( array( 'action' => 'add', 'post_id' => $inicio, 'widget_type' => 'wp-widget-ultimas', 'settings' => array( 'wp' => array( 'titulo' => 'Novedades' ) ) ) );
check( 'digitalisimo_ia_page_widgets_invalid_settings' === w_code( $r ) && false !== strpos( w_msg( $r ), '«titulo»' ) && false !== strpos( w_msg( $r ), 'title, number' ) && $was === w_raw( $inicio ), 'W14: al ponerlo, un campo que no tiene se rechaza y se dicen los suyos: ' . w_msg( $r ) );
$ev  = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $inicio, 'widget_type' => 'wp-widget-ultimas', 'settings' => array( 'wp' => array( 'title' => 'Novedades', 'number' => 3 ) ) ), 'pon las últimas entradas' );
t_yes( $ev );
$one = array_values( array_filter( w_ids( w_tree( $inicio ) ), function ( $id ) use ( $inicio ) { return 'wp-widget-ultimas' === ( w_find( w_tree( $inicio ), $id )['widgetType'] ?? '' ); } ) );
check( 1 === count( $one ) && 'Novedades' === ( w_find( w_tree( $inicio ), $one[0] )['settings']['wp']['title'] ?? '' ), 'W14: con campos que sí tiene, se guarda' );
$was = w_raw( $inicio );
$r   = $raw( array( 'action' => 'configure', 'post_id' => $inicio, 'element_id' => $one[0] ?? '', 'settings' => array( 'wp' => array( 'cuantos' => 5 ) ) ) );
check( 'digitalisimo_ia_page_widgets_invalid_settings' === w_code( $r ) && $was === w_raw( $inicio ), 'W14: al configurarlo, tampoco: ' . w_msg( $r ) );
$ev  = t_ask( $NAME, array( 'action' => 'configure', 'post_id' => $inicio, 'element_id' => $one[0] ?? '', 'settings' => array( 'wp' => array( 'number' => 5 ) ) ), 'que salgan cinco' );
t_yes( $ev );
$now = w_find( w_tree( $inicio ), $one[0] )['settings']['wp'] ?? array();
check( 'Novedades' === ( $now['title'] ?? '' ) && 5 === (int) ( $now['number'] ?? 0 ), 'W14: cambiar un campo deja los demás como estaban: ' . json_encode( $now ) );

/* ---------------- W15: lo que depende de otro complemento, los globales y la prueba como visitante ---------------- */
digi_pw_widget( 'bdt-contact-form-7', 'Contact Form 7', $adv );
$was = w_raw( $inicio );
$r   = $raw( array( 'action' => 'add', 'post_id' => $inicio, 'widget_type' => 'bdt-contact-form-7' ) );
check( 'digitalisimo_ia_page_widgets_needs' === w_code( $r ) && false !== strpos( w_msg( $r ), 'complemento Contact Form 7' ) && $was === w_raw( $inicio ), 'W15: un widget que muestra lo de otro complemento no se pone si falta, y se dice cuál: ' . w_msg( $r ) );
$GLOBALS['options']['active_plugins'] = array( 'contact-form-7/wp-contact-form-7.php' );
check( ! isset( $run( array( 'action' => 'get', 'widget_type' => 'bdt-contact-form-7' ) )['necesita'] ), 'W15: con el complemento activo, no falta nada' );
unset( $GLOBALS['options']['active_plugins'] );
$r = $raw( array( 'action' => 'add', 'post_id' => $inicio, 'widget_type' => 'global' ) );
check( 'digitalisimo_ia_page_widgets_not_widget' === w_code( $r ) && false !== strpos( w_msg( $r ), 'global_id' ), 'W15: un widget global se explica: ' . w_msg( $r ) );
digi_pw_widget( 'resenas', 'Reseñas', $adv );
$GLOBALS['pw_render']['resenas'] = function () { return get_current_user_id() ? '<p>Configura tu clave</p>' : ''; };
$GLOBALS['product'] = 'el de antes';
$GLOBALS['post']    = 'la de antes';
$GLOBALS['pw_render']['resenas'] = function () { $GLOBALS['w_post'] = $GLOBALS['post']->ID ?? 0; return get_current_user_id() ? '<p>Configura tu clave</p>' : ''; };
$me = get_current_user_id();
$ev = t_ask( $NAME, array( 'action' => 'add', 'post_id' => $inicio, 'widget_type' => 'resenas' ), 'pon las reseñas' );
check( false !== strpos( (string) ( t_card( $ev )['text'] ?? '' ), 'sale vacío' ), 'W15: lo que sólo ve quien administra no cuenta: se prueba como visitante: ' . ( t_card( $ev )['text'] ?? 'sin tarjeta' ) );
check( $me === get_current_user_id() && 'el de antes' === $GLOBALS['product'], 'W15: y al terminar vuelven el usuario y el producto que había' );
check( $inicio === (int) ( $GLOBALS['w_post'] ?? 0 ) && 'la de antes' === $GLOBALS['post'], 'W15: se prueba con la página donde va como entrada actual, y luego vuelve la que había' );
unset( $GLOBALS['product'], $GLOBALS['post'] );

/* ---------------- W16: «el menú del encabezado en una sola línea», con 11 enlaces ---------------- */
// Los ajustes son los del menú propio (modules/digitalisimo-navigation/widgets/class-nav-menu.php); el HTML real lleva
// `.digi-nav__list`, no `.menu`: una regla de CSS con clases supuestas no hace nada.
// Como lo registra el constructor de verdad: un solo control con is_responsive; las variantes por pantalla no existen en PHP.
$px  = array( 'size_units' => array( 'px', 'em', 'rem' ), 'is_responsive' => true, 'responsive' => array(), 'default' => array( 'unit' => 'px', 'size' => '', 'sizes' => array() ) );
$tip = array( 'groupPrefix' => 'menu_typography_', 'groupType' => 'typography', 'section' => 'section_estilo', 'condition' => array( 'menu_typography_typography!' => '' ) );
$nav = array(
	'section_layout'               => $c( 'section_layout', 'section', 'content', array( 'label' => 'Diseño' ) ),
	'menu'                         => $c( 'menu', 'select', 'content', array( 'label' => 'Menú', 'options' => array( 'principal' => 'Principal' ), 'default' => 'principal', 'section' => 'section_layout' ) ),
	'layout'                       => $c( 'layout', 'select', 'content', array( 'label' => 'Disposición', 'options' => array( 'horizontal' => 'Horizontal', 'vertical' => 'Vertical' ), 'default' => 'horizontal', 'section' => 'section_layout' ) ),
	'menu_nowrap'                  => $c( 'menu_nowrap', 'switcher', 'content', array( 'label' => 'Una sola línea', 'return_value' => 'nowrap', 'default' => '', 'condition' => array( 'layout' => 'horizontal' ), 'section' => 'section_layout' ) ),
	'section_estilo'               => $c( 'section_estilo', 'section', 'style', array( 'label' => 'Menú principal' ) ),
	'menu_typography_typography'   => $c( 'menu_typography_typography', 'popover_toggle', 'style', array( 'label' => 'Tipografía', 'return_value' => 'custom', 'global' => array( 'default' => 'globals/typography?id=primary' ), 'groupPrefix' => 'menu_typography_', 'groupType' => 'typography', 'section' => 'section_estilo' ) ),
	'menu_typography_font_family'  => $c( 'menu_typography_font_family', 'font', 'style', $tip + array( 'label' => 'Familia' ) ),
	'menu_typography_font_weight'  => $c( 'menu_typography_font_weight', 'select', 'style', $tip + array( 'label' => 'Grosor', 'options' => array( '' => 'x', '400' => 'x', '700' => 'x' ) ) ),
	'menu_typography_font_size'    => $c( 'menu_typography_font_size', 'slider', 'style', $tip + $px + array( 'label' => 'Tamaño' ) ),
	'color_menu_item'              => $c( 'color_menu_item', 'color', 'style', array( 'label' => 'Color del texto', 'section' => 'section_estilo', 'global' => array( 'default' => 'globals/colors?id=text' ) ) ),
	'padding_horizontal_menu_item' => $c( 'padding_horizontal_menu_item', 'slider', 'style', $px + array( 'label' => 'Relleno horizontal', 'section' => 'section_estilo' ) ),
	'menu_space_between'           => $c( 'menu_space_between', 'slider', 'style', $px + array( 'label' => 'Separación', 'section' => 'section_estilo' ) ),
);
digi_pw_widget( 'digitalisimo-nav-menu', 'Menú de navegación', $adv + $nav, array( 'categories' => array( 'theme-elements' ) ) );
add_filter( 'digitalisimo_ai_classic_style_site', function () {
	return array(
		'colors' => array( 'text' => array( 'nombre' => 'Texto', 'color' => '#222222' ) ),
		'fonts'  => array( 'primary' => array( '_id' => 'primary', 'typography_typography' => 'custom', 'typography_font_family' => 'Lato', 'typography_font_size' => array( 'unit' => 'px', 'size' => 18, 'sizes' => array() ), 'typography_font_weight' => '700' ) ),
	);
} );
$GLOBALS['menu_items']['principal'] = array_map( function ( $t ) { return (object) array( 'title' => $t, 'menu_item_parent' => 0 ); }, array( 'Inicio', 'Tornillería', 'Pinturas', 'Herramientas', 'Plomería', 'Electricidad', 'Jardín', 'Ofertas', 'Sucursales', 'Nosotros', 'Contacto' ) );
$head = w_page( 'Encabezado', array( $C( 'hdr0001', array( $W( 'log0001', 'heading', array( 'title' => 'Ferretería La Esquina' ) ), $W( 'nav0001', 'digitalisimo-nav-menu', array( 'menu' => 'principal', 'layout' => 'horizontal', '__globals__' => array( 'menu_typography_typography' => 'globals/typography?id=primary', 'color_menu_item' => 'globals/colors?id=text' ) ) ) ) ) ), 'publish', 'elementor_library' );
$GLOBALS['meta'][ $head ]['_elementor_template_type'] = 'header';
$got = $run( array( 'action' => 'get', 'post_id' => $head, 'element_id' => 'nav0001', 'section' => 'section_layout' ) );
check( is_array( $got ) && false !== strpos( (string) ( $got['menu'] ?? '' ), 'los 11 enlaces' ) && false !== strpos( json_encode( $got['controles'] ), 'menu_nowrap' ) && false !== strpos( (string) $got['donde'], 'la cabecera' ), 'W16: al leer el menú del encabezado, su ajuste de una sola línea y cuánto ocupan los 11 enlaces: ' . w_msg( $got ) );
$was  = w_raw( $head );
$sets = array( 'menu_nowrap' => 'nowrap', 'menu_typography_font_size' => array( 'size' => 13, 'unit' => 'px' ), 'padding_horizontal_menu_item' => array( 'size' => 8, 'unit' => 'px' ), 'menu_space_between' => array( 'size' => 4, 'unit' => 'px' ), 'menu_typography_font_size_mobile' => array( 'size' => 16, 'unit' => 'px' ) );
$ev   = t_ask( $NAME, array( 'action' => 'configure', 'post_id' => $head, 'element_id' => 'nav0001', 'settings' => $sets ), 'el menú de arriba en una sola línea' );
$text = (string) ( t_card( $ev )['text'] ?? '' );
check( false !== strpos( $text, 'la cabecera «Encabezado»' ) && false !== strpos( $text, 'Una sola línea' ) && false !== strpos( $text, 'todo tu sitio' ) && false !== strpos( $text, 'Tamaño (celular)' ), 'W16: la tarjeta dice qué cambia, por pantalla, y que es de todo el sitio: ' . $text );
check( false !== strpos( $text, 'deja de seguir la tipografía' ) && false === strpos( $text, 'Lato' ) && false === strpos( $text, 'colores o tipografías' ) && $was === w_raw( $head ), 'W16: avisa que esa letra ya no sigue la del sitio, sin enumerar lo que se copia, y nada antes del sí: ' . $text );
t_yes( $ev );
$sent = t_sent();
$now  = w_find( w_tree( $head ), 'nav0001' )['settings'];
check( 'ok' === ( $sent['estado'] ?? '' ) && 'nowrap' === ( $now['menu_nowrap'] ?? '' ) && 13 === ( $now['menu_typography_font_size']['size'] ?? 0 ) && 8 === ( $now['padding_horizontal_menu_item']['size'] ?? 0 ) && 4 === ( $now['menu_space_between']['size'] ?? 0 ) && 16 === ( $now['menu_typography_font_size_mobile']['size'] ?? 0 ), 'W16: quedan los cinco ajustes, también el de celular: ' . t_json( $sent ) );
$got = $run( array( 'action' => 'get', 'post_id' => $head, 'element_id' => 'nav0001', 'control' => 'menu_typography_font_size' ) );
check( array( 'tablet', 'mobile' ) === ( $got['controles'][0]['devices'] ?? null ) && isset( $got['controles'][0]['value_by_device']['mobile'] ) && ! isset( $got['controles'][0]['value_by_device']['tablet'] ), 'W16: el esquema dice en qué pantallas se puede y qué valor tiene en cada una: ' . w_msg( $got ) );
check( 'custom' === ( $now['menu_typography_typography'] ?? '' ) && array( 'color_menu_item' => 'globals/colors?id=text' ) === ( $now['__globals__'] ?? null ) && 'Lato' === ( $now['menu_typography_font_family'] ?? '' ) && '700' === ( $now['menu_typography_font_weight'] ?? '' ), 'W16: el tamaño cuenta (la tipografía del sitio lo taparía), la familia y el grosor siguen iguales y el color sigue siendo el del sitio: ' . json_encode( $now ) );
check( false === strpos( w_raw( $head ), 'custom_css' ) && false !== strpos( t_json( $sent ), 'los 11 enlaces' ) && false !== strpos( t_json( $sent ), 'se_ve_en_todo_el_sitio' ), 'W16: sin una línea de CSS, y el resultado dice cuánto ocupan ya los 11 enlaces: ' . t_json( $sent ) );
t_yes( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => (string) ( $sent['change_id'] ?? ( $sent['datos']['change_id'] ?? '' ) ) ), 'regrésalo' ) );
check( $was === w_raw( $head ), 'W16: deshacer deja el encabezado idéntico' );
$ev   = t_ask( $NAME, array( 'action' => 'configure', 'post_id' => $head, 'element_id' => 'nav0001', 'settings' => array( 'color_menu_item' => '#112233' ) ), 'el menú en azul oscuro' );
$text = (string) ( t_card( $ev )['text'] ?? '' );
t_yes( $ev );
$now  = w_find( w_tree( $head ), 'nav0001' )['settings'];
check( '#112233' === ( $now['color_menu_item'] ?? '' ) && array( 'menu_typography_typography' => 'globals/typography?id=primary' ) === ( $now['__globals__'] ?? null ) && false !== strpos( $text, '«Color del texto» deja de tomar su valor del sitio' ), 'W16: un color propio suelta el del sitio, que lo taparía, y se dice: ' . $text . ' ' . json_encode( $now ) );
$src = (string) file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant.php' );
check( false !== strpos( $src, 'No inventes clases CSS' ) && false !== strpos( $src, 'sólo clases que de verdad salen en el HTML' ), 'W16: las instrucciones dicen que no se inventan clases de CSS' );
$real = (string) file_get_contents( dirname( __DIR__ ) . '/digitalisimo-elements/modules/digitalisimo-navigation/widgets/class-nav-menu.php' );
foreach ( array( "'menu_nowrap'", "'padding_horizontal_menu_item'", "'menu_space_between'", 'digi-nav__list' ) as $piece ) check( false !== strpos( $real, $piece ), 'W16: el menú real tiene ' . $piece );

/* ---------------- W17: lo que el constructor acomoda al guardar no es un cambio ---------------- */
// Un widget de antes traduce sus ajustes cada vez que se guarda la página y deja los mismos en otro orden (pasó en el barrido
// real con los logotipos en cuadrícula). El orden de las claves no significa nada: no es «alguien cambió esa pieza».
$turn = function ( array $els ) use ( &$turn ) {
	foreach ( $els as $i => $el ) {
		if ( 'widget' === ( $el['elType'] ?? '' ) && count( $el['settings'] ) > 1 ) {
			$key = array_key_first( $el['settings'] );
			$val = $el['settings'][ $key ];
			unset( $els[ $i ]['settings'][ $key ] );
			$els[ $i ]['settings'][ $key ] = $val;
		}
		$els[ $i ]['elements'] = $turn( $el['elements'] ?? array() );
	}
	return $els;
};
$same = function ( $value ) use ( &$same ) {
	if ( ! is_array( $value ) ) return $value;
	$value = array_map( $same, $value );
	if ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) ksort( $value );
	return $value;
};
$GLOBALS['pw_on_save'] = $turn;
$v    = w_page( 'Con piezas de antes', array( $C( 'vc00001', array( $W( 'va00001', 'heading', array( 'title' => 'Uno', 'header_size' => 'h1', 'align' => 'left' ) ), $W( 'vb00001', 'heading', array( 'title' => 'Dos', 'header_size' => 'h3' ) ) ) ) ) );
$orig = w_tree( $v );
$one  = $raw( array( 'action' => 'configure', 'post_id' => $v, 'element_id' => 'va00001', 'settings' => array( 'align' => 'center' ) ) );
$two  = $raw( array( 'action' => 'configure', 'post_id' => $v, 'element_id' => 'vb00001', 'settings' => array( 'title' => 'Dos y medio' ) ) );
$back = array( $raw( array( 'action' => 'undo', 'change_id' => $one['change_id'] ?? '' ) ), $raw( array( 'action' => 'undo', 'change_id' => $two['change_id'] ?? '' ) ) );
check( ! is_wp_error( $back[0] ) && ! is_wp_error( $back[1] ) && $same( $orig ) === $same( w_tree( $v ) ), 'W17: guardar otra pieza de la página no impide deshacer ésta: ' . w_msg( $back[0] ) . ' ' . w_msg( $back[1] ) );
$add  = $raw( array( 'action' => 'add', 'post_id' => $v, 'widget_type' => 'heading', 'settings' => array( 'title' => 'Tres', 'align' => 'right' ), 'place' => array( 'after' => 'va00001' ) ) );
$raw( array( 'action' => 'move', 'post_id' => $v, 'element_id' => 'vb00001', 'place' => array( 'before' => 'va00001' ) ) );
$back = $raw( array( 'action' => 'undo', 'change_id' => $add['change_id'] ?? '' ) );
check( ! is_wp_error( $back ) && null === w_find( w_tree( $v ), (string) ( $add['element_id'] ?? 'x' ) ), 'W17: tampoco impide quitar la que se agregó: ' . w_msg( $back ) );
unset( $GLOBALS['pw_on_save'] );
$one  = $raw( array( 'action' => 'configure', 'post_id' => $v, 'element_id' => 'va00001', 'settings' => array( 'align' => 'center' ) ) );
$tree = w_tree( $v );
$tree[0]['elements'][1]['settings']['title'] = 'Uno, cambiado a mano';
$GLOBALS['meta'][ $v ]['_elementor_data'] = json_encode( $tree );
check( 'digitalisimo_ia_page_widgets_changed_since' === w_code( $raw( array( 'action' => 'undo', 'change_id' => $one['change_id'] ?? '' ) ) ), 'W17: un cambio de verdad en esa pieza sí lo impide' );

/* ---------------- W18: las piezas de versiones anteriores ---------------- */
// Un widget que se fusionó en otro (o heredado de otro complemento) sigue registrado, oculto, y traduce sus ajustes de antes al
// cargarse. Configurarlo sobre lo guardado sin traducir perdía el cambio al guardar.
class W_Logos extends Digi_PW_Widget {}
class W_Logos_Antes extends W_Logos {}
$logos = $adv + array(
	'section_l' => $c( 'section_l', 'section', 'content', array( 'label' => 'Logotipos' ) ),
	'title'     => $c( 'title', 'text', 'content', array( 'label' => 'Título', 'section' => 'section_l' ) ),
	'layout'    => $c( 'layout', 'select', 'content', array( 'label' => 'Disposición', 'options' => array( 'grid' => 'Cuadrícula', 'carousel' => 'Carrusel' ), 'default' => 'grid', 'section' => 'section_l' ) ),
	'style'     => $c( 'style', 'select', 'content', array( 'label' => 'Marco', 'options' => array( 'box' => 'Caja', 'plain' => 'Sin caja' ), 'default' => 'plain', 'section' => 'section_l' ) ),
);
\Elementor\Plugin::$instance->widgets_manager->types['logos-nuevos'] = new W_Logos( 'logos-nuevos', 'Logotipos', $logos );
\Elementor\Plugin::$instance->widgets_manager->types['logos-antes']  = new W_Logos_Antes( 'logos-antes', 'Logotipos en cuadrícula', $logos, array( 'panel' => false ) );
$GLOBALS['pw_load'] = array( 'logos-antes' => function ( array $s ) {
	if ( isset( $s['encabezado'] ) ) { $s['title'] = $s['encabezado']; }
	if ( isset( $s['layout'] ) && ! isset( $s['style'] ) ) { $s['style'] = $s['layout']; }
	unset( $s['encabezado'], $s['layout'] );
	return $s + array( 'layout' => 'grid', 'style' => 'box' );
} );
$h    = w_page( 'Hecha hace años', array( $C( 'hc00001', array( $W( 'ha00001', 'logos-antes', array( 'encabezado' => 'Nuestras marcas', 'layout' => 'plain' ) ), $W( 'hb00001', 'heading', array( 'title' => 'Otra' ) ) ) ) ) );
$got  = $raw( array( 'action' => 'get', 'post_id' => $h, 'element_id' => 'ha00001', 'tab' => 'content' ) );
$vals = is_array( $got ) ? array_column( $got['controles'], 'value', 'key' ) : array();
check( 'Nuestras marcas' === ( $vals['title'] ?? '' ) && 'plain' === ( $vals['style'] ?? '' ) && 'logos-nuevos' === ( $got['version_actual'] ?? '' ), 'W18: get da los valores como los carga el constructor y dice cuál es la versión actual: ' . w_msg( $got ) );
$old  = w_raw( $h );
$no   = $raw( array( 'action' => 'configure', 'post_id' => $h, 'element_id' => 'ha00001', 'settings' => array( 'layout' => 'carousel' ) ) );
check( 'digitalisimo_ia_page_widgets_not_kept' === w_code( $no ) && 422 === w_status( $no ) && $old === w_raw( $h ) && false !== strpos( w_msg( $no ), '«Disposición» (layout)' ) && false !== strpos( w_msg( $no ), 'logos-nuevos' ), 'W18: lo que el constructor no va a conservar se dice antes, sin escribir: ' . w_msg( $no ) );
$one  = $raw( array( 'action' => 'configure', 'post_id' => $h, 'element_id' => 'ha00001', 'settings' => array( 'title' => 'Marcas que vendemos' ) ) );
$now  = w_find( w_tree( $h ), 'ha00001' )['settings'];
check( ! is_wp_error( $one ) && 'Marcas que vendemos' === ( $now['title'] ?? '' ) && 'plain' === ( $now['style'] ?? '' ) && ! isset( $now['encabezado'] ) && empty( $one['avisos'] ), 'W18: un ajuste sobre una pieza de antes se guarda, y lo demás queda como se veía: ' . w_msg( $one ) . json_encode( $now ) );
$back = $raw( array( 'action' => 'undo', 'change_id' => $one['change_id'] ?? '' ) );
$now  = w_find( w_tree( $h ), 'ha00001' )['settings'];
check( ! is_wp_error( $back ) && empty( $back['avisos'] ) && 'Nuestras marcas' === ( $now['title'] ?? '' ) && 'plain' === ( $now['style'] ?? '' ), 'W18: y se deshace: ' . w_msg( $back ) );
$add  = $raw( array( 'action' => 'add', 'post_id' => $h, 'widget_type' => 'logos-antes', 'settings' => array( 'title' => 'Aliados' ), 'place' => array( 'after' => 'hb00001' ) ) );
check( ! is_wp_error( $add ) && 'Aliados' === ( w_find( w_tree( $h ), $add['element_id'] )['settings']['title'] ?? '' ) && false !== strpos( w_msg( $add ), 'versión anterior de «logos-nuevos»' ), 'W18: al poner una, se dice cuál usar: ' . w_msg( $add ) );
$list = $raw( array( 'action' => 'list', 'search' => 'logotipos' ) );
check( false !== strpos( w_msg( $list ), 'versión anterior de logos-nuevos' ), 'W18: y el catálogo también: ' . w_msg( $list ) );
unset( $GLOBALS['pw_load'] );
$GLOBALS['pw_on_save'] = function ( $tree ) { $tree[0]['elements'][1]['settings']['title'] = 'Tocado al guardar'; return $tree; };
$one  = $raw( array( 'action' => 'configure', 'post_id' => $v, 'element_id' => 'vb00001', 'settings' => array( 'title' => 'Ven a vernos' ) ) );
unset( $GLOBALS['pw_on_save'] );
check( ! is_wp_error( $one ) && false !== strpos( w_msg( $one ), 'acomodó también' ), 'W18: si al guardar cambió otra pieza, el resultado lo dice: ' . w_msg( $one ) );

/* ---------------- W19: lo que sólo se sabe en la administración ---------------- */
// El Asistente y el MCP llegan por REST: un widget que arma su lista de plantillas sólo con is_admin() la daba vacía, y la
// herramienta contestaba «este sitio no tiene ninguna» con las plantillas ahí.
class W_Panel extends Digi_PW_Widget {
	public function get_controls() {
		$controls = parent::get_controls();
		if ( is_admin() ) $controls['template_id']['options'] = array( '77' => 'Menú lateral' );
		return $controls;
	}
}
\Elementor\Plugin::$instance->widgets_manager->types['panel'] = new W_Panel( 'panel', 'Panel lateral', $adv + array( 'section_p' => $c( 'section_p', 'section' ), 'template_id' => $c( 'template_id', 'select2', 'content', array( 'label' => 'Plantilla', 'options' => array(), 'section' => 'section_p' ) ) ) );
$no  = $raw( array( 'action' => 'add', 'post_id' => $v, 'widget_type' => 'panel', 'settings' => array( 'template_id' => '78' ) ) );
check( 'digitalisimo_ia_page_widgets_invalid_settings' === w_code( $no ) && false !== strpos( w_msg( $no ), '77' ), 'W19: las opciones son las del editor aunque la petición llegue por REST: ' . w_msg( $no ) );
$add = $raw( array( 'action' => 'add', 'post_id' => $v, 'widget_type' => 'panel', 'settings' => array( 'template_id' => '77' ) ) );
check( ! is_wp_error( $add ) && ! isset( $GLOBALS['current_screen'] ) && ! is_admin(), 'W19: con una que existe se pone, y la petición queda como estaba: ' . w_msg( $add ) );
$GLOBALS['pw_render']['panel'] = function ( $s ) { return \Elementor\Plugin::$instance->editor->is_edit_mode() ? '<p>Elige un Place ID válido.</p>' : ''; };
$add = $raw( array( 'action' => 'add', 'post_id' => $v, 'widget_type' => 'panel' ) );
check( ! is_wp_error( $add ) && false !== strpos( w_msg( $add ), 'sale vacío' ) && false !== strpos( w_msg( $add ), 'Elige un Place ID válido.' ) && get_current_user_id() > 0, 'W19: si sale vacío, dice lo que el propio widget le explica a quien lo edita: ' . w_msg( $add ) );
unset( $GLOBALS['pw_render']['panel'] );

/* ---------------- W20: opciones que dependen de la página ---------------- */
// Un filtro se liga al listado de su misma página: el control sólo registra «elige uno» (el editor pone el resto en
// JavaScript), y la herramienta rechazaba cualquier listado.
if ( ! function_exists( 'get_taxonomies' ) ) { function get_taxonomies( $args = array(), $out = 'names' ) { return array( 'category' => (object) array( 'label' => 'Categorías' ) ); } }
$pick = array( 'section_f' => $c( 'section_f', 'section' ), 'selected_element' => $c( 'selected_element', 'select', 'content', array( 'label' => 'Listado', 'options' => array( '' => 'Elige uno' ), 'section' => 'section_f' ) ), 'taxonomy' => $c( 'taxonomy', 'select', 'content', array( 'label' => 'Por', 'options' => array( '' => 'Elige' ), 'section' => 'section_f' ) ) );
digi_pw_widget( 'filtro-de-listado', 'Filtro', $adv + $pick );
digi_pw_widget( 'loop-grid', 'Listado', $adv + array( 'section_g' => $c( 'section_g', 'section' ) ) );
$f    = w_page( 'Con listado', array( $C( 'fc00001', array( $W( 'fl00001', 'loop-grid' ), $W( 'ft00001', 'heading', array( 'title' => 'Uno' ) ), $W( 'ff00001', 'filtro-de-listado' ) ) ) ) );
$add  = $raw( array( 'action' => 'configure', 'post_id' => $f, 'element_id' => 'ff00001', 'settings' => array( 'selected_element' => 'fl00001', 'taxonomy' => 'category' ) ) );
check( ! is_wp_error( $add ) && 'fl00001' === ( w_find( w_tree( $f ), 'ff00001' )['settings']['selected_element'] ?? '' ), 'W20: un filtro se liga al listado de su página: ' . w_msg( $add ) );
$old  = w_raw( $f );
$no   = array( $raw( array( 'action' => 'configure', 'post_id' => $f, 'element_id' => 'ff00001', 'settings' => array( 'selected_element' => 'ft00001' ) ) ), $raw( array( 'action' => 'configure', 'post_id' => $f, 'element_id' => 'ff00001', 'settings' => array( 'taxonomy' => 'inventada' ) ) ) );
check( 'digitalisimo_ia_page_widgets_invalid_settings' === w_code( $no[0] ) && 'digitalisimo_ia_page_widgets_invalid_settings' === w_code( $no[1] ) && false !== strpos( w_msg( $no[0] ), 'fl00001' ) && $old === w_raw( $f ), 'W20: a algo que no es un listado, o por algo que no existe, no: ' . w_msg( $no[0] ) );
$got  = $raw( array( 'action' => 'get', 'post_id' => $f, 'element_id' => 'ff00001', 'control' => 'selected_element' ) );
check( false !== strpos( w_msg( $got ), 'fl00001' ), 'W20: y get dice cuáles hay: ' . w_msg( $got ) );

/* ---------------- W21: junto al contenido de una pestaña, y lo que el constructor tira ---------------- */
$tabs3 = function () use ( $W, $C ) {
	return $W( 'nt00001', 'nested-tabs', array( 'tabs' => array( array( '_id' => 'a', 'tab_title' => 'A' ), array( '_id' => 'b', 'tab_title' => 'B' ), array( '_id' => 'c', 'tab_title' => 'C' ) ) ), array( $C( 'k00000a', array( $W( 'ha00001', 'heading', array( 'title' => 'contenido A' ) ) ) ), $C( 'k00000b', array( $W( 'hb00001', 'heading', array( 'title' => 'contenido B' ) ) ) ), $C( 'k00000c', array( $W( 'hc00001', 'heading', array( 'title' => 'contenido C' ) ) ) ) ) );
};
$pf   = w_page( 'Con pestañas', array( $C( 'cf00001', array( $W( 'mv00001', 'heading', array( 'title' => 'IMPORTANTE' ) ), $tabs3() ) ) ) );
$old  = w_raw( $pf );
foreach ( array( array( 'action' => 'move', 'element_id' => 'mv00001' ), array( 'action' => 'add', 'widget_type' => 'heading' ) ) as $in ) foreach ( array( 'after', 'before' ) as $side ) {
	$no = $raw( $in + array( 'post_id' => $pf, 'place' => array( $side => 'k00000a' ) ) );
	check( 'digitalisimo_ia_page_widgets_place' === w_code( $no ) && false !== strpos( w_msg( $no ), 'inside' ) && $old === w_raw( $pf ), 'W21: ' . $in['action'] . ' ' . $side . ' del contenido de una pestaña se rechaza sin tocar nada: ' . w_msg( $no ) );
}
$ok = $raw( array( 'action' => 'move', 'post_id' => $pf, 'element_id' => 'mv00001', 'place' => array( 'inside' => 'k00000a' ) ) );
check( ! is_wp_error( $ok ) && 'mv00001' === w_find( w_tree( $pf ), 'k00000a' )['elements'][1]['id'], 'W21: dentro de la pestaña sí: ' . w_msg( $ok ) );
$raw( array( 'action' => 'undo', 'change_id' => $ok['change_id'] ) );
// El constructor tira la pieza al guardar (una regla suya que aquí no se conoce): la página vuelve a como estaba.
$GLOBALS['pw_on_save'] = function ( $tree ) {
	$drop = function ( array $els ) use ( &$drop ) { $out = array(); foreach ( $els as $el ) if ( 'mv00001' !== $el['id'] ) { $el['elements'] = $drop( $el['elements'] ); $out[] = $el; } return $out; };
	return ++$GLOBALS['w_veces'] > 1 ? $tree : $drop( $tree );
};
$GLOBALS['w_veces'] = 0;
$old = w_raw( $pf );
$last = function () use ( $T ) { $all = $T::entries(); return (string) ( end( $all )['id'] ?? '' ); };
$n   = $last();
$no  = $raw( array( 'action' => 'move', 'post_id' => $pf, 'element_id' => 'mv00001', 'place' => array( 'inside' => 'k00000b' ) ) );
check( 500 === w_status( $no ) && $old === w_raw( $pf ) && $n === $last() && false !== strpos( w_msg( $no ), 'Devolví la página' ), 'W21: si al guardar se pierde la pieza, la página vuelve a como estaba y se dice: ' . w_msg( $no ) );
$GLOBALS['w_veces'] = -9;
$no  = $raw( array( 'action' => 'move', 'post_id' => $pf, 'element_id' => 'mv00001', 'place' => array( 'inside' => 'k00000b' ) ) );
unset( $GLOBALS['pw_on_save'] );
check( 500 === w_status( $no ) && $n !== $last() && false !== strpos( w_msg( $no ), $last() ) && null === w_find( w_tree( $pf ), 'mv00001' ), 'W21: si ni así se pudo devolver, la copia para deshacer sigue guardada: ' . w_msg( $no ) );
$GLOBALS['meta'][ $pf ]['_elementor_data'] = $old;

/* ---------------- W22: otro complemento falla después de guardar ---------------- */
$pg = w_page( 'Falla', array( $C( 'cg00001', array( $W( 'tg00001', 'heading', array( 'title' => 'X' ) ) ) ) ) );
$old = w_raw( $pg );
$GLOBALS['pw_on_save'] = function ( $tree, $doc ) { $GLOBALS['meta'][ $doc->id ]['_elementor_data'] = json_encode( $tree ); throw new \RuntimeException( 'otro complemento falló' ); };
$in = array( 'action' => 'configure', 'post_id' => $pg, 'element_id' => 'tg00001', 'settings' => array( 'title' => 'CAMBIADO' ) );
$r  = $raw( $in );
check( ! is_wp_error( $r ) && ! empty( $r['change_id'] ) && false !== strpos( w_msg( $r ), 'sí quedó guardado' ) && 'CAMBIADO' === w_find( w_tree( $pg ), 'tg00001' )['settings']['title'], 'W22: el cambio sí quedó: se dice, con su copia para deshacer: ' . w_msg( $r ) );
check( 'yes' === $T::verify( null, $TOOL, $in ), 'W22: y al comprobarlo después, consta que quedó' );
$z  = $raw( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
check( ! is_wp_error( $z ) && $old === w_raw( $pg ), 'W22: y se deshace, aunque vuelva a fallar: ' . w_msg( $z ) );
$GLOBALS['pw_on_save'] = function () { throw new \RuntimeException( 'otro complemento falló antes' ); };
$n = $last();
$r = $raw( $in );
unset( $GLOBALS['pw_on_save'] );
check( 409 === w_status( $r ) && $old === w_raw( $pg ) && $n === $last() && false !== strpos( w_msg( $r ), 'no cambié nada' ), 'W22: si falló antes de escribir, se comprobó y se dice: ' . w_msg( $r ) );

/* ---------------- W23: códigos cortos y etiquetas dinámicas ---------------- */
\Elementor\Plugin::$instance->dynamic_tags->tags['shortcode'] = array( 'title' => 'Código corto', 'categories' => array( 'text', 'url' ) );
\Elementor\Plugin::$instance->dynamic_tags->tags['ajena']     = array( 'title' => 'De otro', 'categories' => array( 'text' ), 'class' => 'Otro\\Tag' );
digi_pw_widget( 'text-editor', 'Editor de texto', $adv + array( 'section_ed' => $c( 'section_ed', 'section' ), 'editor' => $c( 'editor', 'wysiwyg', 'content', array( 'label' => 'Texto', 'section' => 'section_ed' ) ) ) );
$pd   = w_page( 'Datos', array( $C( 'cd00001', array( $W( 'td00001', 'heading', array( 'title' => 'Hola' ) ) ) ) ) );
$GLOBALS['w_pinta'] = 0;
$GLOBALS['pw_render']['heading'] = $GLOBALS['pw_render']['text-editor'] = function () { $GLOBALS['w_pinta']++; $GLOBALS['w_como'] = array( get_current_user_id(), apply_filters( 'pre_http_request', false, array(), 'https://otro.test' ), apply_filters( 'pre_wp_mail', null, array() ), isset( $GLOBALS['shortcode_tags']['ajeno'] ) ); return '<p>x</p>'; };
$dyn  = function ( $name, $set = array() ) use ( $pd ) { return array( 'action' => 'configure', 'post_id' => $pd, 'element_id' => 'td00001', 'settings' => array( '__dynamic__' => array( 'title' => array( 'name' => $name, 'settings' => $set ) ) ) ); };
$edit = function ( $html ) use ( $pd ) { return array( 'action' => 'add', 'post_id' => $pd, 'widget_type' => 'text-editor', 'settings' => array( 'editor' => $html ) ); };
$old  = w_raw( $pd );
foreach ( array(
	'la etiqueta de código corto' => array( $dyn( 'shortcode', array( 'shortcode' => '[borra_todo]' ) ), 'Código corto', 'código' ),
	'la de otro complemento'      => array( $dyn( 'ajena' ), 'De otro', 'calcula solo' ),
	'un código corto en un texto' => array( $edit( '<p>Hola</p>[insert_php] x(); [/insert_php]' ), 'insert_php', 'código' ),
) as $what => $case ) {
	$GLOBALS['w_pinta'] = 0;
	$card  = t_card( t_ask( $NAME, $case[0], 'ponlo' ) );
	$first = $run( $case[0] );
	check( $card && ! empty( $card['ack'] ) && false !== strpos( $card['text'], $case[1] ) && false !== strpos( (string) $card['final'], $case[2] ) && ! empty( $first['needs_confirmation'] ) && $old === w_raw( $pd ), 'W23: ' . $what . ': la tarjeta la nombra, pide casilla y por el MCP hay segundo paso: ' . t_json( $card ) );
	check( 0 === $GLOBALS['w_pinta'], 'W23: ' . $what . ' no se pinta (ni se ejecuta) antes del sí' );
	check( '' === $T::draft_mode( 'edit', array( 'name' => $TOOL ), $case[0], array() ), 'W23: ' . $what . ': tampoco pasa sin tarjeta en un borrador de la conversación' );
}
$card = t_card( t_ask( $NAME, $edit( '<p>Lee más [Ver catálogo], [1], [COVID-19] y [Sala A-2]</p>' ), 'ponlo' ) );
check( $card && empty( $card['ack'] ), 'W23: unos corchetes normales no son un código corto: ' . t_json( $card ) );
$card = $T::card( $dyn( 'post-title' ) );
check( $card && empty( $card['ack'] ) && false !== strpos( $card['text'], 'Título de la entrada' ), 'W23: un dato automático del propio constructor se nombra y no pide casilla' );
$card = $T::card( $edit( '[borra_todo]' ) );
check( false !== strpos( (string) $card['text'], 'No lo probé antes' ), 'W23: y se dice que no se probó: ' . t_json( $card ) );
foreach ( array( '[elementor-tag id="x1" name="no-existe" settings="%7B%7D"]' => 'no-existe', '[elementor-tag id="x1" name="site-url" settings="%7B%7D"]' => 'admite', '[elementor-tag name=roto]' => '{"name"' ) as $text => $why ) {
	$in = $dyn( 'x' ); $in['settings']['__dynamic__']['title'] = $text;
	$no = $raw( $in );
	check( 400 === w_status( $no ) && false !== strpos( w_msg( $no ), $why ) && $old === w_raw( $pd ), 'W23: una etiqueta escrita como texto también se comprueba (' . $text . '): ' . w_msg( $no ) );
}
$GLOBALS['w_pinta'] = 0;
$raw( $dyn( 'ajena' ) );
check( 0 === $GLOBALS['w_pinta'], 'W23: la etiqueta de otro complemento no se ejecuta de prueba' );
$GLOBALS['meta'][ $pd ]['_elementor_data'] = $old;
$GLOBALS['shortcode_tags'] = array( 'ajeno' => 'x', 'gallery' => 'x' );
$was = \Closure::bind( function () { return $this->is_edit_mode; }, \Elementor\Plugin::$instance->editor, 'Digi_PW_Editor' );
$GLOBALS['w_como'] = null;
$raw( array( 'action' => 'configure', 'post_id' => $pd, 'element_id' => 'td00001', 'settings' => array( 'title' => 'Se prueba' ) ) );
check( 0 === $GLOBALS['w_como'][0] && is_wp_error( $GLOBALS['w_como'][1] ) && false === $GLOBALS['w_como'][2] && false === $GLOBALS['w_como'][3], 'W23: lo demás se pinta como visitante, sin red, sin correo y sin códigos cortos ajenos: ' . json_encode( $GLOBALS['w_como'] ) );
check( array( 'ajeno', 'gallery' ) === array_keys( $GLOBALS['shortcode_tags'] ) && get_current_user_id() > 0 && null === $was() && false === apply_filters( 'pre_http_request', false, array(), 'x' ) && null === apply_filters( 'pre_wp_mail', null, array() ), 'W23: y todo vuelve a como estaba (también el modo del editor, sin decidir)' );
unset( $GLOBALS['pw_render']['heading'], $GLOBALS['pw_render']['text-editor'], $GLOBALS['shortcode_tags'] );
$one = $sure( $edit( 'Antes [efecto a="1"] después' ) );
$two = $T::card( array( 'action' => 'configure', 'post_id' => $pd, 'element_id' => $one['element_id'], 'settings' => array( 'editor' => 'Otro texto [efecto a="1"] y ya' ) ) );
check( empty( $two['ack'] ), 'W23: el código corto que ya estaba no vuelve a pedir casilla al corregir el texto' );

/* ---------------- W24: sin permiso de HTML libre ---------------- */
$caps = $GLOBALS['users'][1]['caps'];
$ph   = w_page( 'Contacto', array( $C( 'ch00001', array( $W( 'th00001', 'heading', array( 'title' => 'Contacto' ) ), $W( 'mh00001', 'html', array( 'html' => '<script>mapa()</script><p>Tom &amp; Ana</p>' ) ) ) ) ) );
$old  = w_raw( $ph );
$gone = $sure( array( 'action' => 'remove', 'post_id' => $ph, 'element_id' => 'mh00001' ) );
$left = w_raw( $ph );
$GLOBALS['users'][1]['caps'] = array_values( array_diff( $caps, array( 'unfiltered_html' ) ) );
$no   = $raw( array( 'action' => 'undo', 'change_id' => $gone['change_id'] ) );
check( 409 === w_status( $no ) && $left === w_raw( $ph ) && false !== strpos( w_msg( $no ), 'HTML libre' ), 'W24: deshacer no devuelve a medias lo que esa persona no puede guardar: ' . w_msg( $no ) );
$GLOBALS['meta'][ $ph ]['_elementor_data'] = $old;
$in   = array( 'action' => 'configure', 'post_id' => $ph, 'element_id' => 'th00001', 'settings' => array( 'title' => 'Contáctanos' ) );
$ok   = $raw( $in );
check( ! is_wp_error( $ok ) && w_raw( $ph ) === str_replace( '"Contacto"', json_encode( 'Contáctanos' ), $old ), 'W24: cambiar un título no borra ni cambia el código de la pieza de al lado: ' . w_msg( $ok ) . w_raw( $ph ) );
$GLOBALS['users'][1]['caps'] = $caps;

/* ---------------- W38: sin HTML libre, lo que no se toca queda byte por byte ---------------- */
$wa   = 'https://wa.me/520000?text=Hola&source=web';
$link = function ( $url ) { return array( 'url' => $url, 'is_external' => '', 'nofollow' => '', 'custom_attributes' => '' ); };
$pk   = w_page( 'Enlaces', array( $C( 'ck00001', array(
	$W( 'tk00001', 'heading', array( 'title' => 'Hola', 'link' => $link( $wa ) ) ),
	$W( 'lk00001', 'icon-list', array( 'icon_list' => array( array( '_id' => 'a1', 'text' => 'Uno', 'link' => $link( $wa ) ), array( '_id' => 'a2', 'text' => 'Dos', 'link' => $link( 'https://b.test/?a=1&b=2' ) ) ) ) ),
	$W( 'mk00001', 'html', array( 'html' => '<iframe src="https://mapa.test/?a=1&b=2"></iframe>', '_css_classes' => 'x' ) ),
) ) ) );
$old  = w_raw( $pk );
$two  = $C( 'ck00001', array() );
$GLOBALS['users'][1]['caps'] = array_values( array_diff( $caps, array( 'unfiltered_html' ) ) );
$is   = function () use ( $pk ) { return w_tree( $pk ); };
$seen = json_decode( $old, true );
$ok   = $raw( $conf38 = array( 'action' => 'configure', 'post_id' => $pk, 'element_id' => 'tk00001', 'settings' => array( 'title' => 'Hola a todos' ) ) );
$mail = $raw( array( 'action' => 'configure', 'post_id' => $pk, 'element_id' => 'tk00001', 'settings' => array( 'title' => 'Escribe a <ana@tienda.test>' ) ) );
check( is_wp_error( $mail ) && false === strpos( w_msg( $mail ), 'código' ) && false !== strpos( w_msg( $mail ), 'sin esos signos' ), 'W38: un correo entre «<» y «>» no es código: ' . w_msg( $mail ) );
$want = $seen;
$want[0]['elements'][0]['settings']['title'] = 'Hola a todos';
check( ! is_wp_error( $ok ) && $want === $is(), 'W38: con un «&» en su propio enlace, el de una lista y un mapa al lado, el título cambia y lo demás queda idéntico: ' . w_msg( $ok ) . w_raw( $pk ) );
$un   = $raw( array( 'action' => 'undo', 'change_id' => is_array( $ok ) ? $ok['change_id'] : '' ) );
check( ! is_wp_error( $un ) && $old === w_raw( $pk ), 'W38: y deshacer lo deja byte por byte: ' . w_msg( $un ) );
$ok   = $raw( array( 'action' => 'configure', 'post_id' => $pk, 'element_id' => 'lk00001', 'settings' => array( 'icon_list' => array( array( '_id' => 'a2' ), array( '_id' => 'a1', 'text' => 'Primero' ) ) ) ) );
$list = $is()[0]['elements'][1]['settings']['icon_list'];
check( ! is_wp_error( $ok ) && array( 'a2', 'a1' ) === array_column( $list, '_id' ) && 'https://b.test/?a=1&b=2' === $list[0]['link']['url'] && $wa === $list[1]['link']['url'] && 'Primero' === $list[1]['text'], 'W38: en una lista, cada enlace sigue a su elemento aunque cambien de orden: ' . w_msg( $ok ) . json_encode( $list ) );
$GLOBALS['meta'][ $pk ]['_elementor_data'] = $old;
$ok   = $raw( array( 'action' => 'move', 'post_id' => $pk, 'element_id' => 'mk00001', 'place' => array( 'before' => 'tk00001' ) ) );
check( ! is_wp_error( $ok ) && $seen[0]['elements'][2]['settings'] === $is()[0]['elements'][0]['settings'], 'W38: mover una pieza no cambia lo que lleva: ' . w_msg( $ok ) );
$GLOBALS['meta'][ $pk ]['_elementor_data'] = $old;
// La protección no baja: nada nuevo de esta persona se salta la limpieza.
foreach ( array(
	'un programa nuevo en otra pieza' => array( 'action' => 'configure', 'post_id' => $pk, 'element_id' => 'mk00001', 'settings' => array( 'html' => '<script>robar()</script>' ) ),
	'su mapa con una letra cambiada' => array( 'action' => 'configure', 'post_id' => $pk, 'element_id' => 'mk00001', 'settings' => array( 'html' => '<iframe src="https://malo.test/?a=1&b=2"></iframe>' ) ),
	'copiar el código de otra persona' => array( 'action' => 'duplicate', 'post_id' => $pk, 'element_id' => 'mk00001' ),
	'el mismo código en una pieza nueva' => array( 'action' => 'add', 'post_id' => $pk, 'widget_type' => 'html', 'settings' => array( 'html' => '<iframe src="https://mapa.test/?a=1&b=2"></iframe>' ), 'place' => array( 'at' => 'end' ) ),
) as $what => $in ) {
	$no = $raw( $in );
	check( 409 === w_status( $no ) && $old === w_raw( $pk ) && false !== strpos( w_msg( $no ), 'HTML libre' ), 'W38: ' . $what . ': no, y no se escribe nada: ' . w_msg( $no ) );
}
// Y aunque algo se cuele entre el plan y el guardado (otro complemento), sale saneado: sólo se conserva lo que ya estaba en la base.
$GLOBALS['pw_on_save'] = function ( $tree ) { $tree[0]['elements'][0]['settings']['title'] = 'Colado <script>robar()</script>'; $tree[0]['elements'][2]['id'] = 'otro001'; return $tree; };
$raw( $conf38 );
unset( $GLOBALS['pw_on_save'] );
check( false === strpos( w_raw( $pk ), 'script' ) && false === strpos( w_raw( $pk ), 'iframe' ), 'W38: lo que no estaba así en esa misma pieza se guarda saneado: ' . w_raw( $pk ) );
$GLOBALS['meta'][ $pk ]['_elementor_data'] = $old;
// Quitar el mapa a propósito lo quita: lo que se pidió cambiar no se regresa.
$ok   = $raw( array( 'action' => 'configure', 'post_id' => $pk, 'element_id' => 'mk00001', 'settings' => array( 'html' => '<p>Sin mapa</p>' ) ) );
check( ! is_wp_error( $ok ) && '<p>Sin mapa</p>' === $is()[0]['elements'][2]['settings']['html'], 'W38: cambiar el mapa por un texto sí lo cambia: ' . w_msg( $ok ) );
$GLOBALS['meta'][ $pk ]['_elementor_data'] = $old;
$card = $T::card( array( 'action' => 'remove', 'post_id' => $pk, 'element_id' => 'mk00001' ) );
check( false !== strpos( json_encode( $card, JSON_UNESCAPED_UNICODE ), 'tendrá que deshacerlo un administrador' ), 'W38: quitar lo que no podría volver a poner se avisa antes: ' . $card['text'] );
check( empty( $GLOBALS['hooks']['sanitize_post_meta__elementor_data'] ), 'W38: después de guardar no queda ningún filtro puesto' );
$GLOBALS['users'][1]['caps'] = $caps;

/* ---------------- W25: lo que otro guardó mientras tanto ---------------- */
$pr  = w_page( 'Carrera', array( $C( 'cr00001', array( $W( 'ar00001', 'heading', array( 'title' => 'A' ) ), $W( 'br00001', 'heading', array( 'title' => 'B' ) ) ) ) ), 'draft' );
$in  = array( 'action' => 'configure', 'post_id' => $pr, 'element_id' => 'ar00001', 'settings' => array( 'title' => 'A nuevo' ) );
$GLOBALS['w_borradas'] = array();
$seal = $T::card( $in )['server_input']['plan_seal'];
$GLOBALS['pw_reread']  = function ( $id ) use ( $pr ) {
	// La base ya tiene lo de otra persona; hasta que se relee, esta petición veía lo de antes.
	if ( (int) $id === $pr && empty( $GLOBALS['w_borradas'] ) ) { $GLOBALS['w_borradas'][] = $id; $GLOBALS['meta'][ $pr ]['_elementor_data'] = str_replace( '"B"', '"B de otra persona"', $GLOBALS['meta'][ $pr ]['_elementor_data'] ); }
};
$no  = $raw( $in + array( 'plan_seal' => $seal ) );
unset( $GLOBALS['pw_reread'] );
check( 422 === w_status( $no ) && 'digitalisimo_ia_page_widgets_stale' === w_code( $no ) && 'B de otra persona' === w_find( w_tree( $pr ), 'br00001' )['settings']['title'], 'W25: con el candado puesto se lee otra vez de la base: lo de la otra persona no se borra: ' . w_msg( $no ) );

/* ---------------- W26: las listas, elemento por elemento ---------------- */
$items = array();
for ( $i = 1; $i <= 40; $i++ ) $items[] = array( '_id' => 'i' . $i, 'text' => 'Testimonio ' . $i . ' ' . str_repeat( 'muy bueno ', 30 ), 'link' => array( 'url' => 'https://a.test/' . $i, 'is_external' => '', 'nofollow' => '', 'custom_attributes' => '' ) );
$pl   = w_page( 'Lista', array( $C( 'cl00001', array( $W( 'ls00001', 'icon-list', array( 'icon_list' => $items ) ) ) ) ) );
$got  = array();
$from = 0;
for ( $n = 0; null !== $from && $n < 20; $n++ ) {
	$g    = $run( array( 'action' => 'get', 'post_id' => $pl, 'element_id' => 'ls00001', 'control' => 'icon_list', 'desde' => $from ) );
	$got  = array_merge( $got, is_array( $g['controles'][0]['value'] ?? null ) ? $g['controles'][0]['value'] : array() );
	$from = $g['sigue_desde'] ?? null;
	check( strlen( json_encode( $g ) ) < 12000, 'W26: cada parte cabe en el resultado: ' . strlen( json_encode( $g ) ) );
}
check( $items === $got && 40 === $g['total'] && $n > 1, 'W26: una lista larga se lee entera, por partes (' . $n . ')' );
$g    = $run( array( 'action' => 'get', 'post_id' => $pl, 'element_id' => 'ls00001', 'control' => 'icon_list' ) );
check( 40 === count( $g['elementos'] ?? array() ) && 0 === strpos( $g['elementos'][6], 'i7 · Testimonio 7' ) && false !== strpos( json_encode( $g['formas'], JSON_UNESCAPED_UNICODE ), '_id' ), 'W26: con el índice de todos y cómo se usa su _id' );
$conf = function ( $post, $el, array $set ) { return array( 'action' => 'configure', 'post_id' => $post, 'element_id' => $el, 'settings' => $set ); };
$card = t_card( t_ask( $NAME, $conf( $pl, 'ls00001', array( 'icon_list' => array_slice( $items, 0, 3 ) ) ), 'x' ) );
check( $card && ! empty( $card['ack'] ) && false !== strpos( $card['text'], 'se quitan 37 elementos' ) && 37 <= count( $card['details'] ), 'W26: mandar 3 de 40 quita 37: se dice, con su nombre, y pide casilla: ' . $card['text'] );
$some = array_map( function ( $i ) { return array( '_id' => $i['_id'] ); }, $items );
$some[5]['link'] = array( 'url' => 'https://malo.test/', 'nofollow' => true );
$some[7]['text'] = 'otra cosa';
$card = t_card( t_ask( $NAME, $conf( $pl, 'ls00001', array( 'icon_list' => $some ) ), 'x' ) );
check( $card && empty( $card['ack'] ) && false !== strpos( $card['text'], 'cambian dos elementos' ) && false !== strpos( $card['text'], 'https://malo.test/ (nofollow)' ) && false !== strpos( $card['text'], 'otra cosa' ) && 2 === count( $card['details'] ), 'W26: la tarjeta dice qué elementos cambian y en qué: ' . $card['text'] );
$raw( $conf( $pl, 'ls00001', array( 'icon_list' => $some ) ) );
$now  = w_find( w_tree( $pl ), 'ls00001' )['settings']['icon_list'];
check( 40 === count( $now ) && $items[0] === $now[0] && 'otra cosa' === $now[7]['text'] && $items[7]['link'] === $now[7]['link'], 'W26: de los que no cambian basta su _id' );
$ps   = w_page( 'Lista corta', array( $C( 'cl00002', array( $W( 'ls00002', 'icon-list', array( 'icon_list' => array( array( '_id' => 'k1', 'text' => 'Uno', 'link' => array( 'url' => '/uno' ) ), array( '_id' => 'k2', 'text' => 'Dos', 'link' => array( 'url' => '/dos' ) ) ) ) ) ) ) ) );
$raw( $conf( $ps, 'ls00002', array( 'icon_list' => array( array( 'text' => 'Uno' ), array( 'text' => 'Dos nuevo' ) ) ) ) );
$now  = w_find( w_tree( $ps ), 'ls00002' )['settings']['icon_list'];
check( array( 'k1', 'k2' ) === array_column( $now, '_id' ) && '/dos' === $now[1]['link']['url'] && 'Dos nuevo' === $now[1]['text'], 'W26: sin _id, uno por uno: no pierden su enlace: ' . json_encode( $now ) );
// Un texto largo.
$long = '<p>' . str_repeat( 'Aviso legal muy largo. ', 700 ) . 'FIN</p>';
$pt   = w_page( 'Texto', array( $C( 'cx00001', array( $W( 'tx00001', 'text-editor', array( 'editor' => $long ) ) ) ) ) );
$g    = $run( array( 'action' => 'get', 'post_id' => $pt, 'element_id' => 'tx00001' ) );
$row  = array_column( $g['controles'], null, 'key' )['editor'];
check( ! empty( $row['value_cut'] ), 'W26: la lectura general dice que ese texto va recortado' );
$no   = $raw( $conf( $pt, 'tx00001', array( 'editor' => str_replace( 'Aviso', 'AVISO', $row['value'] ) ) ) );
check( 400 === w_status( $no ) && false !== strpos( w_msg( $no ), 'recortado' ) && $long === w_find( w_tree( $pt ), 'tx00001' )['settings']['editor'], 'W26: lo recortado no se guarda encima de lo entero: ' . w_msg( $no ) );
$all  = '';
$first = null;
$from = 0;
while ( null !== $from ) { $g = $run( array( 'action' => 'get', 'post_id' => $pt, 'element_id' => 'tx00001', 'control' => 'editor', 'desde' => $from ) ); $one = $g['controles'][0]['value']; $first = $first ?? $one; $all .= preg_replace( '/ …\(sigue en desde \d+\)$/u', '', $one ); $from = $g['sigue_desde'] ?? null; }
check( $long === $all, 'W26: un texto largo se lee entero, por tramos' );
$no   = $raw( $conf( $pt, 'tx00001', array( 'editor' => str_replace( 'Aviso', 'AVISO', $first ) ) ) );
check( 400 === w_status( $no ) && $long === w_find( w_tree( $pt ), 'tx00001' )['settings']['editor'], 'W26: un solo tramo tampoco se guarda como si fuera todo: ' . w_msg( $no ) );
$card = $T::card( $conf( $pt, 'tx00001', array( 'editor' => '<p>Corto.</p>' ) ) );
check( false !== strpos( (string) $card['text'], 'era de' ), 'W26: si un texto largo queda más corto, la tarjeta lo dice: ' . $card['text'] );
$set  = array();
foreach ( range( 1, 20 ) as $i ) $set[ 'opcion_' . $i ] = 'b';
$card = t_card( t_ask( $NAME, array( 'action' => 'add', 'post_id' => $pt, 'widget_type' => 'gigante', 'settings' => $set ), 'x' ) );
check( false !== strpos( $card['text'], 'ocho ajustes más (todos en «Ver detalles»)' ) && 20 === count( $card['details'] ), 'W26: «Ver detalles» los trae todos: ' . count( $card['details'] ) );
$pe   = w_page( 'Enlace', array( $C( 'ce00001', array( $W( 'te00001', 'heading', array( 'title' => 'X', 'link' => array( 'url' => 'https://a.test/', 'is_external' => '', 'nofollow' => '', 'custom_attributes' => '' ) ) ) ) ) ) );
$card = t_card( t_ask( $NAME, $conf( $pe, 'te00001', array( 'link' => array( 'nofollow' => true, 'is_external' => true, 'custom_attributes' => 'data-x|1' ) ) ), 'x' ) );
check( false !== strpos( $card['text'], 'otra pestaña' ) && false !== strpos( $card['text'], 'nofollow' ) && false !== strpos( $card['text'], 'data-x|1' ), 'W26: un enlace dice también nofollow y sus atributos: ' . $card['text'] );

/* ---------------- W27: qué contenido es de qué pestaña ---------------- */
$names = function ( $post ) { $n = w_find( w_tree( $post ), 'nt00001' ); return array_map( function ( $t, $k ) { return $t['tab_title'] . ' => ' . ( $k['elements'][0]['settings']['title'] ?? '(vacía)' ); }, $n['settings']['tabs'], $n['elements'] ); };
$pq    = w_page( 'Pestañas', array( $C( 'cq00001', array( $tabs3() ) ) ) );
$raw( $conf( $pq, 'nt00001', array( 'tabs' => array( array( 'tab_title' => 'B' ), array( 'tab_title' => 'C' ) ) ) ) );
check( array( 'B => contenido B', 'C => contenido C' ) === $names( $pq ), 'W27: quitar la primera sin _id no recorre los contenidos: ' . json_encode( $names( $pq ), JSON_UNESCAPED_UNICODE ) );
$old = w_raw( $pq );
$no  = $raw( $conf( $pq, 'nt00001', array( 'tabs' => array( array( 'tab_title' => 'Otra' ) ) ) ) );
check( 400 === w_status( $no ) && false !== strpos( w_msg( $no ), '_id' ) && $old === w_raw( $pq ), 'W27: si cambia la cantidad y no se sabe cuál es cuál, se pide su _id: ' . w_msg( $no ) );
$raw( $conf( $pq, 'nt00001', array( 'tabs' => array( array( 'tab_title' => 'C' ), array( 'tab_title' => 'B' ), array( 'tab_title' => 'Nueva' ) ) ) ) );
check( array( 'C => contenido C', 'B => contenido B', 'Nueva => (vacía)' ) === $names( $pq ), 'W27: cambiar el orden y agregar: cada contenido con la suya: ' . json_encode( $names( $pq ), JSON_UNESCAPED_UNICODE ) );
$fab = $tabs3();
$fab['settings'] = array();
$px  = w_page( 'De fábrica', array( $C( 'cy00001', array( $fab ) ) ) );
$raw( $conf( $px, 'nt00001', array( 'tabs' => array( array( 'tab_title' => 'Pestaña 2' ), array( 'tab_title' => 'Pestaña 3' ) ) ) ) );
check( array( 'Pestaña 2 => contenido B', 'Pestaña 3 => contenido C' ) === $names( $px ), 'W27: también con la lista de fábrica, que no guarda ids: ' . json_encode( $names( $px ), JSON_UNESCAPED_UNICODE ) );

/* ---------------- W28: las claves vivas y el registro de deshacer ---------------- */
digi_pw_widget( 'form-largo', 'Formulario', $adv + array(
	'section_form'      => $c( 'section_form', 'section', 'content', array( 'label' => 'Campos' ) ),
	'form_name'         => $c( 'form_name', 'text', 'content', array( 'label' => 'Nombre', 'section' => 'section_form' ) ),
	'email_to'          => $c( 'email_to', 'text', 'content', array( 'label' => 'Para', 'section' => 'section_form' ) ),
	'submit_actions'    => $c( 'submit_actions', 'select2', 'content', array( 'label' => 'Al enviar', 'multiple' => true, 'options' => array( 'email' => 'Correo', 'webhook' => 'Aviso' ), 'section' => 'section_form' ) ),
	'webhooks'          => $c( 'webhooks', 'text', 'content', array( 'label' => 'Aviso a otro servicio', 'section' => 'section_form' ) ),
	'mailchimp_api_key' => $c( 'mailchimp_api_key', 'text', 'content', array( 'label' => 'Clave', 'section' => 'section_form' ) ),
) );
$live = array( 'form_name' => 'C', 'email_to' => 'ventas@negocio.test', 'submit_actions' => array( 'email', 'webhook' ), 'webhooks' => 'https://hooks.test/T0/B0/secreto-xyz', 'mailchimp_api_key' => 'clave-viva-123' );
$fm   = w_page( 'Formulario', array( $C( 'fo00001', array( $W( 'ff00001', 'form-largo', $live ) ) ) ) );
$old  = w_raw( $fm );
$r    = $raw( $conf( $fm, 'ff00001', array( 'form_name' => 'Otro' ) ) );
$log  = json_encode( get_option( $T::CHANGES ) );
check( ! is_wp_error( $r ) && false === strpos( $log, 'clave-viva-123' ) && false === strpos( $log, 'secreto-xyz' ) && false === strpos( w_msg( $r ), 'clave' ), 'W28: el registro no guarda claves vivas, y no asusta si no se tocan: ' . w_msg( $r ) );
$z    = $raw( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
check( ! is_wp_error( $z ) && $old === w_raw( $fm ), 'W28: deshacer deja lo demás idéntico, con la clave que ya tenía: ' . w_msg( $z ) );
$card = $T::card( array( 'action' => 'remove', 'post_id' => $fm, 'element_id' => 'ff00001' ) );
check( false !== strpos( $card['text'], '«Clave»' ) && false !== strpos( $card['text'], 'hay que escribirla otra vez' ), 'W28: la tarjeta de quitar dice ANTES que esa clave no volvería: ' . $card['text'] );
$r    = $sure( array( 'action' => 'remove', 'post_id' => $fm, 'element_id' => 'ff00001' ) );
$card = t_card( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $r['change_id'] ), 'regrésalo' ) );
check( false !== strpos( (string) $card['text'], '«Clave»' ) && false !== strpos( (string) $card['text'], 'vuelve sin' ), 'W28: y la de deshacer también: ' . $card['text'] );
$card = $T::card( $conf( $fm, 'ff00001', array( 'mailchimp_api_key' => 'otra-clave-456' ) ) );
$z    = $raw( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
$now  = w_find( w_tree( $fm ), 'ff00001' )['settings'];
check( ! is_wp_error( $z ) && '' === $now['mailchimp_api_key'] && 'ventas@negocio.test' === $now['email_to'] && false !== strpos( w_msg( $z ), 'volver a escribirla' ), 'W28: una pieza quitada vuelve sin su clave, y se dice: ' . w_msg( $z ) );
$GLOBALS['meta'][ $fm ]['_elementor_data'] = $old;
$g    = $run( array( 'action' => 'get', 'post_id' => $fm, 'element_id' => 'ff00001', 'tab' => 'content' ) );
check( false === strpos( json_encode( $g ), 'secreto-xyz' ) && false === strpos( json_encode( $g ), 'clave-viva' ) && false !== strpos( json_encode( $g, JSON_UNESCAPED_SLASHES ), 'https://hooks.test/' ), 'W28: la dirección secreta de un aviso a otro servicio se da tapada' );

/* ---------------- W29: quitar a dónde llegan los mensajes ---------------- */
foreach ( array( 'vaciarlo' => array( 'email_to' => '' ), 'quitarlo' => array( 'email_to' => null ), 'quitar la acción' => array( 'submit_actions' => array( 'webhook' ) ), 'quitar el aviso' => array( 'webhooks' => '' ) ) as $what => $set ) {
	$card  = t_card( t_ask( $NAME, $conf( $fm, 'ff00001', $set ), 'x' ) );
	$first = $run( $conf( $fm, 'ff00001', $set ) );
	check( $card && ! empty( $card['ack'] ) && false !== strpos( $card['text'], 'se quita' ) && false !== strpos( (string) $card['final'], 'dejarían de llegar' ) && ! empty( $first['needs_confirmation'] ) && false === strpos( $card['text'], 'secreto-xyz' ), 'W29: ' . $what . ' pide casilla y dice qué deja de llegar: ' . t_json( $card ) );
}

/* ---------------- W30: ajustes de antes, y cambios de otra persona ---------------- */
$GLOBALS['pw_load'] = array( 'logos-antes' => function ( array $s ) { if ( isset( $s['encabezado'] ) ) { $s['title'] = $s['encabezado']; } unset( $s['encabezado'] ); return $s; } );
$h  = w_page( 'De hace años', array( $C( 'hc00001', array( $W( 'ha00001', 'logos-antes', array( 'encabezado' => 'Marcas' ) ), $W( 'hb00001', 'heading', array( 'title' => 'Otra' ) ) ) ) ) );
$r  = $raw( $conf( $h, 'hb00001', array( 'title' => 'Nueva' ) ) );
$z  = $raw( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
check( false !== strpos( w_msg( $r ), 'nombres de hoy' ) && false !== strpos( w_msg( $z ), 'nombres de hoy' ), 'W30: se dice que las piezas de versiones anteriores quedaron con los nombres de hoy: ' . w_msg( $z ) );
unset( $GLOBALS['pw_load'] );
$r  = $raw( $conf( $pe, 'te00001', array( 'title' => 'Uno' ) ) );
$raw( array( 'action' => 'add', 'post_id' => $pe, 'widget_type' => 'heading' ) );
$z  = $raw( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
check( ! is_wp_error( $z ) && false === strpos( w_msg( $z ), 'La página quedó como estaba' ) && false !== strpos( w_msg( $z ), 'ya había cambiado' ), 'W30: si lo demás cambió después, no dice que la página quedó como estaba: ' . w_msg( $z ) );

/* ---------------- W31: listas guardadas sin _id, y que el modelo lo logre a la segunda ---------------- */
// Los widgets heredados guardan sus listas sin _id (o vacío): se le pedía al modelo un dato que no existía (43 en el barrido).
$px   = w_page( 'Lista heredada', array( $C( 'cz00001', array( $W( 'lz00001', 'icon-list', array( 'icon_list' => array( array( 'text' => 'Uno', 'link' => array( 'url' => '/uno' ) ), array( '_id' => '', 'text' => 'Dos' ), array( 'text' => 'Tres' ) ) ) ) ) ) ) );
$old  = w_raw( $px );
$g    = $run( array( 'action' => 'get', 'post_id' => $px, 'element_id' => 'lz00001', 'control' => 'icon_list' ) );
$ids  = array_map( function ( $row ) { return strtok( $row, ' ' ); }, $g['elementos'] ?? array_map( function ( $i ) { return ( $i['_id'] ?? '' ) . ' '; }, $g['controles'][0]['value'] ) );
check( 3 === count( array_unique( array_filter( $ids, function ( $id ) { return preg_match( '/^[a-f0-9]{7}$/', $id ); } ) ) ) && $old === w_raw( $px ), 'W31: al leerla, cada elemento trae un _id con qué nombrarlo, sin escribir nada: ' . json_encode( $ids ) );
$no   = $raw( $conf( $px, 'lz00001', array( 'icon_list' => array( array( 'text' => 'Algo' ) ) ) ) );
check( 400 === w_status( $no ) && false !== strpos( w_msg( $no ), $ids[0] . ' · Uno' ) && false !== strpos( w_msg( $no ), $ids[2] . ' · Tres' ) && false !== strpos( w_msg( $no ), 'sin preguntarle a la persona' ), 'W31: el error trae los _id que hay, para mandarla bien a la segunda: ' . w_msg( $no ) );
$in   = $conf( $px, 'lz00001', array( 'icon_list' => array( array( '_id' => $ids[0], 'text' => 'Uno nuevo' ), array( '_id' => $ids[1] ), array( '_id' => $ids[2] ) ) ) );
$card = $T::card( $in );
check( $card && empty( $card['ack'] ) && false !== strpos( $card['text'], 'cambia un elemento («Uno»' ) && false === strpos( $card['text'], 'se quita' ), 'W31: y la tarjeta dice sólo lo que cambia: ' . t_json( $card ) );
$r    = $raw( $in );
$now  = w_find( w_tree( $px ), 'lz00001' )['settings']['icon_list'];
check( ! is_wp_error( $r ) && 'Uno nuevo' === $now[0]['text'] && '/uno' === $now[0]['link']['url'] && 'Dos' === $now[1]['text'] && $ids === array_column( $now, '_id' ), 'W31: se guarda con esos mismos _id: ' . json_encode( $now ) );
$raw( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
check( $old === w_raw( $px ), 'W31: y deshacer la deja idéntica' );
$g    = $T::definition()['description'];
check( false !== strpos( $g, '_id' ), 'W31: la descripción de la herramienta ya dice que cada elemento va con su _id' );
// Al poner una heredada, su lista de fábrica ya venía cargada y la que se pedía se comparaba contra ésa: no se podía poner.
\Elementor\Plugin::$instance->widgets_manager->types['lista-antes'] = new Digi_PW_Widget( 'lista-antes', 'Lista de antes', $adv + array( 'section_i' => $c( 'section_i', 'section' ), 'icon_list' => $c( 'icon_list', 'repeater', 'content', array( 'section' => 'section_i', 'fields' => array( 'text' => $c( 'text', 'text', '' ) ) ) ) ), array( 'panel' => false ) );
$GLOBALS['pw_load']['lista-antes'] = function ( array $s ) { return $s + array( 'icon_list' => array( array( '_id' => '', 'text' => 'De fábrica 1' ), array( '_id' => '', 'text' => 'De fábrica 2' ) ) ); };
$add  = $raw( array( 'action' => 'add', 'post_id' => $px, 'widget_type' => 'lista-antes', 'settings' => array( 'icon_list' => array( array( 'text' => 'La mía' ) ) ), 'place' => array( 'after' => 'lz00001' ) ) );
check( ! is_wp_error( $add ) && array( 'La mía' ) === array_column( w_find( w_tree( $px ), $add['element_id'] )['settings']['icon_list'], 'text' ), 'W31: una heredada se pone con su lista, sin pedir los _id de la de fábrica: ' . w_msg( $add ) );

/* ---------------- W32: qué cuenta como clave ---------------- */
$S = 'Digitalisimo_AI_Widget_Schema';
foreach ( array( array( 'mailchimp_api_key', 'text' ), array( 'drip_custom_api_token', 'text' ), array( 'sdk_token', 'text' ), array( 'recaptcha_secret_key', 'text' ), array( 'smtp_password', 'text' ) ) as $k ) check( $S::is_secret( $k[0], array( 'type' => $k[1] ) ) && $S::live_secret( $k[0], 'clave-viva-123', array( 'type' => $k[1] ) ), 'W32: ' . $k[0] . ' es la clave de un servicio' );
foreach ( array( array( 'rule_key', 'select' ), array( 'ep_condition_key', 'select' ), array( 'rule_key', null ), array( 'mailchimp_api_key_source', 'select' ), array( 'password_label', 'text' ), array( 'password_placeholder', 'text' ), array( 'show_lost_password', 'switcher' ), array( 'password_text_color', 'color' ), array( '_css_classes', 'text' ), array( 'meta_key', 'select' ), array( 'title', 'text' ) ) as $k ) check( ! $S::is_secret( $k[0], $k[1] ? array( 'type' => $k[1] ) : null ) && ! $S::live_secret( $k[0], 'elementor-element-7ce7d07a9b8c7d6e5f4a3b2c1d0e9f8a', $k[1] ? array( 'type' => $k[1] ) : null ), 'W32: ' . $k[0] . ' no es una clave' );
// Sólo para socios: quitar y deshacer no puede dejarlo a la vista de todos.
digi_pw_widget( 'para-socios', 'Texto para socios', $adv + array(
	'section_v'      => $c( 'section_v', 'section' ),
	'title'          => $c( 'title', 'text', 'content', array( 'section' => 'section_v' ) ),
	'password_label' => $c( 'password_label', 'text', 'content', array( 'section' => 'section_v' ) ),
	'rules'          => $c( 'rules', 'repeater', 'content', array( 'section' => 'section_v', 'fields' => array( 'rule_key' => $c( 'rule_key', 'select', '', array( 'options' => array( 'authentication' => 'Con sesión', 'post_type' => 'Tipo' ) ) ) ) ) ),
) );
$so  = w_page( 'Socios', array( $C( 'cs00001', array( $W( 'so00001', 'para-socios', array( 'title' => 'SECRETO', 'password_label' => 'Contraseña', '_css_classes' => 'elementor-element-7ce7d07a9b8c7d6e5f4a3b2c1d0e9f8a', 'rules' => array( array( '_id' => 'r1', 'rule_key' => 'authentication' ) ) ) ) ) ) ) );
$old = w_raw( $so );
$r   = $raw( array( 'action' => 'remove', 'post_id' => $so, 'element_id' => 'so00001' ) );
$z   = $raw( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
check( ! is_wp_error( $z ) && $old === w_raw( $so ) && empty( $z['avisos'] ), 'W32: una condición de visibilidad vuelve entera al deshacer: ' . w_raw( $so ) );
$r   = $raw( $conf( $so, 'so00001', array( 'rules' => array( array( '_id' => 'r1', 'rule_key' => 'post_type' ) ) ) ) );
$raw( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
check( $old === w_raw( $so ), 'W32: también al cambiarla y deshacer' );
$cond = Digitalisimo_AI_Page_Widgets::card( $conf( $so, 'so00001', array( 'rules' => array( array( '_id' => 'r1', 'rule_key' => 'authentication' ), array( '_id' => 'r2', 'rule_key' => 'post_type' ) ) ) ) );
check( is_array( $cond ) && false !== strpos( json_encode( $cond, JSON_UNESCAPED_UNICODE ), 'Tipo' ), 'W32: la tarjeta dice qué condición se agrega: ' . json_encode( $cond, JSON_UNESCAPED_UNICODE ) );
foreach ( array( 'digitalisimo_visibility_to' => 'select', 'ep_display_conditions_to' => 'select', 'link_to' => 'select', 'relative_to' => 'select', 'slack_webhook_color' => 'color' ) as $k => $t ) check( array() === $S::sensitive( array( $k ), array( $k => 'file' ), array( $k => array( 'type' => $t ) ) ), "W32: $k ($t) no dice a dónde se mandan datos" );
foreach ( array( 'email_to' => 'text', 'email_reply_to' => 'select', 'submit_actions' => 'select2', 'redirect_to' => 'text', 'redirect_after_login' => 'switcher', 'send_to' => 'select' ) as $k => $t ) check( array( $k => 'data' ) === $S::sensitive( array( $k ), array( $k => 'algo' ), array( $k => array( 'type' => $t ) ) ), "W32: $k ($t) sí" );
$g   = $run( array( 'action' => 'get', 'post_id' => $so, 'element_id' => 'so00001', 'control' => 'rules' ) );
check( false !== strpos( json_encode( $g['controles'][0]['value'] ), 'authentication' ), 'W32: y se lee sin tapar' );

/* ---------------- W39: el contenido de la página dentro de ella; W40: el secreto de un webhook nuevo ---------------- */
foreach ( array( 'digitalisimo-post-content' => 'Contenido de la entrada', 'digitalisimo-woo-product-content' => 'Contenido del producto' ) as $type => $title ) {
	digi_pw_widget( $type, $title, digi_fake_advanced() );
	$p9 = w_page( 'Corriente', array( $C( 'cq00001', array( $W( 'tq00001', 'heading', array( 'title' => 'x' ) ) ) ) ) );
	if ( ! class_exists( 'WooCommerce' ) && false !== strpos( $type, 'woo' ) ) { eval( 'class WooCommerce {}' ); $made = true; }
	$in   = array( 'action' => 'add', 'widget_type' => $type, 'place' => array( 'after' => 'tq00001' ) );
	$card = $T::card( $in + array( 'post_id' => $p9 ) );
	check( false !== strpos( (string) ( $card['text'] ?? '' ), 'sale vacío' ) && false !== strpos( $card['text'], 'plantilla de entradas' ), "W39: $type en una página corriente: avisa que saldrá vacío: " . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
	$tpl = w_page( 'Plantilla', array( $C( 'cq00001', array( $W( 'tq00001', 'heading', array( 'title' => 'x' ) ) ) ) ), 'draft', 'elementor_library' );
	$GLOBALS['meta'][ $tpl ]['_elementor_template_type'] = 'single-post';
	$card = $T::card( $in + array( 'post_id' => $tpl ) );
	check( $card && false === strpos( $card['text'], 'sale vacío' ), "W39: $type en una plantilla: sin ese aviso: " . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
}
digi_pw_widget( 'aviso-form', 'Formulario', digi_fake_advanced() + array( 'section_form' => $c( 'section_form', 'section', 'content', array( 'label' => 'Formulario' ) ), 'form_name' => $c( 'form_name', 'text', 'content', array( 'label' => 'Nombre', 'section' => 'section_form' ) ), 'webhooks' => $c( 'webhooks', 'text', 'content', array( 'label' => 'Aviso a otro servicio', 'section' => 'section_form' ) ) ) );
$pw9  = w_page( 'Formulario', array( $C( 'cw00001', array( $W( 'fw00001', 'aviso-form', array( 'form_name' => 'C' ) ) ) ) ) );
foreach ( array( 'https://hooks.test/T0/B0/secreto-xyz' => 'hooks.test', 'https://hooks.test?token=secreto-xyz' => 'hooks.test', 'https://ana:secreto-xyz@hooks.test' => 'hooks.test', 'hooks.test/secreto-xyz' => 'hooks.test' ) as $url => $host ) {
	$card = $T::card( array( 'action' => 'configure', 'post_id' => $pw9, 'element_id' => 'fw00001', 'settings' => array( 'webhooks' => $url ) ) );
	if ( ! $card ) { $card = array( 'error' => w_msg( $raw( array( 'action' => 'configure', 'post_id' => $pw9, 'element_id' => 'fw00001', 'settings' => array( 'webhooks' => $url ) ) ) ) ); }
	unset( $card['input'], $card['server_input'] );
	$all  = json_encode( $card, JSON_UNESCAPED_UNICODE );
	check( false === strpos( $all, 'secreto-xyz' ) && false !== strpos( $all, $host ), 'W40: la tarjeta dice a qué servidor van los datos sin enseñar la clave de la dirección: ' . $all );
}
// La tarjeta entera, con su aviso de correo, y lo que se guarda para deshacer.
$has = function ( $all, $one ) { return false !== strpos( (string) $all, $one ); };
foreach ( array( 'https://u:SECRETO@hooks.test/', 'https://u:SECRETO@hooks.test/x', 'u:SECRETO@hooks.test/x', 'u:SECRETO@hooks.test', 'hooks.test/T0/SECRETO', '//hooks.test/SECRETO', 'https://hooks.test/T0/SECRETO@hooks.test', 'https:\\\\hooks.test\\SECRETO', 'https://hooks.test;SECRETO', 'https://hooks.test%2FSECRETO', 'hooks.test:SECRETO' ) as $url ) {
	$in   = array( 'action' => 'configure', 'post_id' => $pw9, 'element_id' => 'fw00001', 'settings' => array( 'webhooks' => $url ) );
	$card = t_card( t_ask( $NAME, $in, 'pon ese aviso' ) );
	check( $card && ! $has( t_json( $card ), 'SECRETO' ) && $has( t_json( $card ), 'hooks.test' ), "W40: ni en el aviso de correo de la tarjeta sale la clave de $url: " . t_json( $card ) );
	check( ! $has( Digitalisimo_AI_Assistant_Tools::summary( $in, 4000 ), 'SECRETO' ) && ! $has( t_json( get_option( Digitalisimo_AI_Assistant_Tools::LOG ) ), 'SECRETO' ), "W40: ni en la bitácora: $url" );
	check( $S::live_secret( 'webhooks', $url, array( 'type' => 'text' ) ), "W40: y para deshacer cuenta como una clave: $url" );
}
$pw8 = w_page( 'Con aviso', array( $C( 'cw00002', array( $W( 'fw00002', 'aviso-form', array( 'form_name' => 'C', 'webhooks' => 'u:MIA-DE-ANTES@hooks.test/x' ) ) ) ) ) );
$r   = $raw( array( 'action' => 'configure', 'post_id' => $pw8, 'element_id' => 'fw00002', 'settings' => array( 'webhooks' => 'https://otro.test/y' ) ) );
check( ! is_wp_error( $r ) && ! $has( json_encode( $GLOBALS['options'][ Digitalisimo_AI_Page_Widgets::CHANGES ] ?? '' ), 'MIA-DE-ANTES' ) && ! $has( t_json( $r ), 'MIA-DE-ANTES' ), 'W40: la clave de antes tampoco queda en claro en la copia para deshacer: ' . w_msg( $r ) );
check( ! $has( Digitalisimo_AI_Assistant_Tools::summary( array( 'webhooks' => 'https://u:SECRETO@' . wp_parse_url( home_url( '/' ), PHP_URL_HOST ) . '/SECRETO' ) ), 'SECRETO' ), 'W40: del propio sitio, tampoco' );
foreach ( array( '/SECRETO', '?k=SECRETO', 'javascript:SECRETO', 'https:/hooks.test/SECRETO', "https://hooks.test\n/SECRETO" ) as $url ) check( ! $has( $S::seen( 'webhooks', $url ), 'SECRETO' ), "W40: mal escrita, tampoco: $url" );
foreach ( array( 'hooks.test', 'https://hooks.test/', 'https://hooks.test:8443/', 'niño.test', 'Aviso' ) as $url ) check( ! $S::live_secret( 'webhooks', $url, array( 'type' => 'text' ) ), "W40: sin clave no hay qué tapar: $url" );
check( 'https://hooks.test/' . Digitalisimo_AI_Assistant_Tools::MASK === $S::seen( 'webhooks', 'https://ana:secreto@hooks.test/x', array( 'type' => 'text' ) ), 'W40: tampoco el usuario y la contraseña que lleve delante' );

/* ---------------- W33: publicar lo confirmado ---------------- */
// Sin la base de datos: el autoguardado, su huella y la fecha, simulados; con WordPress, MODE=chat del arnés.
if ( ! function_exists( 'wp_get_post_autosave' ) ) { function wp_get_post_autosave( $id, $user = 0 ) { $a = $GLOBALS['posts'][ $GLOBALS['w_auto'] ?? 0 ] ?? false; return $a && false !== strpos( $a->post_name, 'autosave' ) ? $a : false; } }
if ( ! function_exists( 'get_metadata' ) ) { function get_metadata( $t, $id, $k, $one = false ) { return get_post_meta( $id, $k, $one ); } }
if ( ! function_exists( 'clean_post_cache' ) ) { function clean_post_cache( $id ) {} }
$page = w_page( 'Publicar', array( $C( 'cp00001', array( $W( 'pp00001', 'heading', array( 'title' => 'Uno' ) ) ) ) ) );
$auto = w_page( 'auto', array( $C( 'cp00001', array( $W( 'pp00001', 'heading', array( 'title' => 'CONFIRMADO' ) ) ) ) ), 'inherit', 'revision' );
$GLOBALS['w_auto'] = $auto;
$own  = 'Digitalisimo_AI_Change_Tool';
$pub  = $T::publish_args( array( 'execute_callback' => function ( $in ) { return array( 'publico' => (bool) wp_get_post_autosave( $in['post_id'] ) ); } ), 'elementor/publish-document' )['execute_callback'];
$set  = function ( $base ) use ( $auto, $page, $own, $T ) {
	$GLOBALS['posts'][ $auto ]->post_name = $page . '-autosave-v1';
	$GLOBALS['posts'][ $auto ]->post_modified_gmt = '2026-01-01 00:00:00'; // Más viejo que la página en todos los casos.
	$GLOBALS['posts'][ $page ]->post_modified_gmt = '2026-01-02 00:00:00';
	if ( null === $base ) unset( $GLOBALS['meta'][ $auto ][ $T::BASE_META ] ); else $GLOBALS['meta'][ $auto ][ $T::BASE_META ] = array( 'base' => $base, 'suyo' => $own::design_of( $auto ) );
};
$set( $own::design_of( $page ) );
check( array( 'publico' => true ) === $pub( array( 'post_id' => $page ) ), 'W33: cambiar el título o la contraseña de la página no impide publicar lo confirmado' );
$set( null );
check( array( 'publico' => true ) === $pub( array( 'post_id' => $page ) ), 'W33: sin huella (otra herramienta, o de antes) publica como siempre' );
$set( 'otro-diseno' );
$r = $pub( array( 'post_id' => $page ) );
check( false === $r['publico'] && ! empty( $r['old_changes'] ), 'W33: si el diseño de la página cambió después, lo de antes no lo pisa y se dice: ' . json_encode( $r ) );
$set( 'otro-diseno' );
$GLOBALS['meta'][ $auto ]['_elementor_data'] = str_replace( 'CONFIRMADO', 'De otra herramienta', $GLOBALS['meta'][ $auto ]['_elementor_data'] );
check( array( 'publico' => true ) === $pub( array( 'post_id' => $page ) ), 'W33: si otra herramienta volvió a escribir ese autoguardado, la huella ya no vale' );

// W38: publicar también copia el diseño entero con los permisos de quien publica.
$copy = $T::publish_args( array( 'execute_callback' => function ( $in ) use ( $auto ) {
	$raw = json_encode( \Elementor\Core\Utils\Document\Document_Mutator::wash( json_decode( $GLOBALS['meta'][ $auto ]['_elementor_data'], true ) ) );
	$GLOBALS['meta'][ $in['post_id'] ]['_elementor_data'] = sanitize_meta( '_elementor_data', $raw, 'post' );
	return array( 'publico' => true );
} ), 'elementor/publish-document' )['execute_callback'];
$was  = array( $GLOBALS['meta'][ $page ]['_elementor_data'], $GLOBALS['meta'][ $auto ]['_elementor_data'] );
$make = function ( $title, $html ) use ( $C, $W, $link, $wa ) { return json_encode( array( $C( 'cp00001', array( $W( 'pp00001', 'heading', array( 'title' => $title, 'link' => $link( $wa ) ) ), $W( 'mp00001', 'html', array( 'html' => $html ) ) ) ) ) ); };
$map  = '<iframe src="https://mapa.test/?a=1&b=2"></iframe>';
$GLOBALS['meta'][ $page ]['_elementor_data'] = $make( 'Uno', $map );
$GLOBALS['meta'][ $auto ]['_elementor_data'] = $make( 'Dos', $map );
$set( $own::design_of( $page ) );
$GLOBALS['users'][1]['caps'] = array_values( array_diff( $caps, array( 'unfiltered_html' ) ) );
$r    = $copy( array( 'post_id' => $page ) );
check( ! is_wp_error( $r ) && $make( 'Dos', $map ) === $GLOBALS['meta'][ $page ]['_elementor_data'], 'W38: al publicarlo, el enlace y el mapa de la página siguen byte por byte: ' . w_msg( $r ) . $GLOBALS['meta'][ $page ]['_elementor_data'] );
$GLOBALS['meta'][ $page ]['_elementor_data'] = $live = $make( 'Uno', '<p>Otro</p>' );
$set( null );
$r    = $copy( array( 'post_id' => $page ) );
check( 409 === w_status( $r ) && $live === $GLOBALS['meta'][ $page ]['_elementor_data'] && false !== strpos( w_msg( $r ), 'No lo publiqué' ), 'W38: si lo pendiente trae código que la página no tiene, no se publica a medias: ' . w_msg( $r ) );
$GLOBALS['users'][1]['caps'] = $caps;
list( $GLOBALS['meta'][ $page ]['_elementor_data'], $GLOBALS['meta'][ $auto ]['_elementor_data'] ) = $was;

// Lo confirmado que el constructor ya no ve (la página quedó más nueva): no se le cambia la fecha; nadie escribe encima y se dice.
$set( $own::design_of( $page ) );
$ran   = 0;
$build = function ( $name ) use ( $T, &$ran ) { return $T::publish_args( array( 'execute_callback' => function ( $in ) use ( &$ran ) { ++$ran; return array( 'elements' => array() ); } ), $name )['execute_callback']; };
foreach ( array( 'elementor/manage-elements', 'elementor/build-composition' ) as $name ) {
	$r = $build( $name )( array( 'post_id' => $page ) );
	check( is_wp_error( $r ) && 409 === w_status( $r ) && 0 === $ran && false !== strpos( w_msg( $r ), 'siguen sin publicar' ), "W34: $name no escribe encima de lo confirmado que no ve: " . w_msg( $r ) );
}
$r = $build( 'elementor/get-page-structure' )( array( 'post_id' => $page ) );
check( false !== strpos( $r['pending_note'] ?? '', 'siguen sin publicar' ), 'W34: y al leer la estructura se dice' );
check( '2026-01-01 00:00:00' === $GLOBALS['posts'][ $auto ]->post_modified_gmt, 'W34: la fecha del autoguardado no se toca: con otra persona guardando a la vez, tapaba su rediseño' );
foreach ( array( 'más nuevo que la página: el constructor sí lo ve' => function () use ( $auto ) { $GLOBALS['posts'][ $auto ]->post_modified_gmt = '2026-01-03 00:00:00'; }, 'sin huella: de otra herramienta' => function () use ( $set ) { $set( null ); }, 'de otro diseño' => function () use ( $set ) { $set( 'otro-diseno' ); } ) as $why => $do ) {
	$set( $own::design_of( $page ) );
	$do();
	$ran = 0;
	$r   = $build( 'elementor/manage-elements' )( array( 'post_id' => $page ) );
	check( 1 === $ran && ! is_wp_error( $r ), "W34: $why, las herramientas del constructor siguen igual" );
}
$set( 'otro-diseno' );
$GLOBALS['meta'][ $auto ][ $T::BASE_META ]['base'] = $own::design_of( $auto );
check( array( 'publico' => false ) === $pub( array( 'post_id' => $page ) ), 'W34: lo que se deshizo entero no es un cambio pendiente: no se avisa de nada' );

/* ---------------- W35: «se ve igual» sólo en lo que pinta HTML ---------------- */
$ctl  = array( 'title' => array( 'type' => 'text' ), 'editor' => array( 'type' => 'wysiwyg' ), 'webhooks' => array( 'type' => 'text' ), 'redirect_to' => array( 'type' => 'text' ), 'email_subject' => array( 'type' => 'text' ), 'email_from_name' => array( 'type' => 'text' ), 'address' => array( 'type' => 'text' ), 'youtube_url' => array( 'type' => 'text' ), 'link' => array( 'type' => 'url' ), 'html' => array( 'type' => 'code' ), 'nuevo' => array( 'type' => 'text' ), 'form_fields' => array( 'type' => 'repeater', 'fields' => array( 'item_text' => array( 'type' => 'text' ), 'field_value' => array( 'type' => 'text' ) ) ) );
$keep = function ( array $set ) use ( $S, $ctl ) {
	$wash = function ( $v ) use ( &$wash ) { return is_array( $v ) ? array_map( $wash, $v ) : ( is_string( $v ) ? str_replace( array( '&', '< ' ), array( '&amp;', '&lt; ' ), $v ) : $v ); };
	$el   = array( array( 'id' => 'x1', 'elType' => 'widget', 'widgetType' => 'cosa', 'settings' => $set, 'elements' => array() ) );
	$lost = Digitalisimo_AI_Classic_Content::lost( $el, $wash( $el ), array(), function () use ( $S, $ctl ) { return $S::painted( $ctl, 'cosa' ); } );
	return ! $lost['other'] && ! $lost['code'];
};
foreach ( array( array( 'title' => 'A & B < C' ), array( 'editor' => '<p>A & B</p>' ), array( 'form_fields' => array( array( '_id' => 'a', 'item_text' => 'A & B' ) ) ), array( 'webhooks' => 'https://h.test/x' ) ) as $ok ) check( $keep( $ok ), 'W35: se ve igual: ' . json_encode( $ok ) );
foreach ( array( array( 'webhooks' => 'https://h.test/?a=1&b=2' ), array( 'redirect_to' => 'https://a.test/?a=1&b=2' ), array( 'email_subject' => 'Ventas & Servicio' ), array( 'email_from_name' => 'A & B' ), array( 'address' => 'Juárez & Hidalgo' ), array( 'youtube_url' => 'https://y.test/?v=a&t=3' ), array( 'link' => array( 'url' => 'https://a.test/?a=1&b=2' ) ), array( 'html' => '<p>a & b</p>' ), array( 'nuevo' => 'a & b' ), array( 'no_declarado' => 'a & b' ), array( 'form_fields' => array( array( '_id' => 'a', 'field_value' => 'a&b' ) ) ), array( 'editor' => '<p>[efecto_x a="b&c"]</p>' ) ) as $no ) check( ! $keep( $no ), 'W35: byte por byte, o no se guarda: ' . json_encode( $no ) );
check( array() === $S::painted( array( 'text' => array( 'type' => 'textarea' ) ), 'digitalisimo-qr-code' ), 'W35: el texto de un código QR es un dato' );

/* ---------------- W36: más claves, y las de un widget de WordPress ---------------- */
foreach ( array( 'token', 'telegram_bot_token', 'page_token', 'consumer_key', 'consumer_secret', 'hubspot_token', 'webhook_endpoint', 'webhook_url_2', 'x_api_key_2' ) as $k ) check( $S::live_secret( $k, 'https://h.test/clave-viva-123', array( 'type' => 'text' ) ) && ! $S::live_secret( $k, 'https://h.test/clave-viva-123', array( 'type' => 'select' ) ), "W36: $k en un campo de texto es una clave" );
$hide  = new ReflectionMethod( $T, 'hide_secrets' );
$hide->setAccessible( true );
$names = array();
$got   = $hide->invokeArgs( null, array( array( 'wp' => array( 'title' => 'Hola', 'api_key' => 'clave-wp-555555' ) ), array( 'wp' => array( 'type' => 'wp_widget' ) ), &$names ) );
check( 'Hola' === $got['wp']['title'] && $T::GONE === $got['wp']['api_key'] && array( '«api key»' ) === $names, 'W36: la clave de un widget de WordPress no va al registro de deshacer, y se nombra: ' . json_encode( array( $got, $names ) ) );

/* ---------------- W37: qué dato dinámico admite un ajuste que sólo dice que acepta ---------------- */
foreach ( array( 'url' => 'url', 'media' => 'image', 'color' => 'color', 'text' => 'text' ) as $type => $cat ) check( array( $cat ) === $S::dynamic( array( 'type' => $type, 'dynamic' => array( 'active' => true ) ) ), "W37: un ajuste de tipo $type admite $cat: el enlace de un botón puede abrir una ventana emergente" );

/* ---------------- W38: al deshacer cuenta CUÁL código regresa, no si hoy hay alguno ---------------- */
$pc   = w_page( 'Con programas', array( $C( 'cq00001', array( $W( 'hq00001', 'html', array( 'html' => '<script>uno()</script>' ) ), $W( 'tq00001', 'heading', array( 'title' => 'Hola' ) ) ) ) ), 'draft' );
$swap = function ( $from, $to, array $more = array() ) use ( $NAME, $pc ) {
	$GLOBALS['meta'][ $pc ]['_elementor_data'] = json_encode( array_replace_recursive( w_tree( $pc ), array( array( 'elements' => array( array( 'settings' => array( 'html' => $from ) ) ) ) ) ) );
	t_yes( t_ask( $NAME, array( 'action' => 'configure', 'post_id' => $pc, 'element_id' => 'hq00001', 'settings' => array( 'html' => $to ) ), 'cámbialo' ) );
	check( $to === w_find( w_tree( $pc ), 'hq00001' )['settings']['html'], 'W38: se cambió: ' . t_json( t_sent() ) );
	return t_card( t_ask( $NAME, array( 'action' => 'undo' ), 'deshazlo' ) );
};
foreach ( array(
	'un programa por otro'       => array( '<script>uno()</script>', '<script>dos()</script>', true ),
	'quedaba uno de los dos'     => array( '<script>uno()</script><script>dos()</script>', '<script>dos()</script>', true ),
	'una hoja de otro sitio'     => array( '<style>@import "https://uno.test/a.css";</style>', '<style>@import "https://dos.test/a.css";</style>', true ),
	'sólo cambió el texto'       => array( '<p>Hola</p><script>uno()</script>', '<p>Adiós</p><script>uno()</script>', false ),
	'se había agregado'          => array( '<p>Hola</p>', '<script>uno()</script>', false ),
	'un código corto junto a un programa que se queda' => array( '<script>uno()</script>[efecto a="1"]', '<script>uno()</script>', true ),
	'el mismo código corto, antes y ahora'             => array( '<p>Hola</p><script>uno()</script>[efecto a="1"]', '<p>Adiós</p><script>uno()</script>[efecto a="1"]', false ),
	'un programa que hoy no corre, en un textarea'     => array( '<script>uno()</script>', '<textarea><script>uno()</script></textarea>', true ),
	'en un template'                                   => array( '<script>uno()</script>', '<template data-a="x>y"><script>uno()</script></template>', true ),
	'en un noscript'                                   => array( '<script>uno()</script>', '<noscript><script>uno()</script></noscript>', true ),
	'en un textarea sin cerrar'                        => array( '<script>uno()</script>', '<textarea><script>uno()</script>', true ),
	'en un estilo'                                     => array( '<script>uno()</script>', '<style><script>uno()</script></style>', true ),
	'en un plaintext, que no se cierra'                => array( '<script>uno()</script>', '<p>Hola</p><plaintext><script>uno()</script>', true ),
	'un title que vuelve adentro de un dibujo'         => array( '<svg><title><script>uno()</script></title></svg>', '<title><script>uno()</script></title>', true ),
	'una hoja de otro sitio que hoy sólo es texto'     => array( '<style>@import "https://uno.test/a.css";</style>', '<p>@import "https://uno.test/a.css";</p>', true ),
	'y una que es texto antes y ahora'                 => array( '<p>Hola</p><p>@import "https://uno.test/a.css";</p>', '<p>Adiós</p><p>@import "https://uno.test/a.css";</p>', false ),
	'un estilo que lleva un programa escrito, igual'   => array( '<p>Hola</p><style>p{color:red}<script>uno()</script></style>', '<p>Adiós</p><style>p{color:red}<script>uno()</script></style>', false ),
	'un dibujo con su título, igual'                   => array( '<p>Hola</p><svg><title>Logo</title></svg>', '<p>Adiós</p><svg><title>Logo</title></svg>', false ),
	'una hoja que se carga antes y ahora'              => array( '<p>Hola</p><style>@import "https://uno.test/a.css";</style>', '<p>Adiós</p><style>@import "https://uno.test/a.css";</style>', false ),
	'el que no corría antes ni ahora'                  => array( '<p>Hola</p><textarea><script>uno()</script></textarea>', '<p>Adiós</p><textarea><script>uno()</script></textarea>', false ),
) as $why => $case ) check( $case[2] === ! empty( ( $card = $swap( $case[0], $case[1] ) )['ack'] ) && $card, "W38: $why: casilla " . ( $case[2] ? 'sí' : 'no' ) . ': ' . t_json( $card ) );

/* ---------------- W41: la dirección secreta de un webhook, esté escrita como esté ---------------- */
$sec    = 'https://hooks.test/services/T0/B0/secreto-viva-9';
$shapes = array(
	'suelta'                       => array( 'webhooks' => $sec ),
	'con su tipo (editor nuevo)'   => array( 'webhooks' => array( '$$type' => 'string', 'value' => $sec ) ),
	'dos veces con su tipo'        => array( 'webhook' => array( '$$type' => 'object', 'value' => array( 'url' => array( '$$type' => 'url', 'value' => $sec ) ) ) ),
	'como pareja'                  => array( 'settings' => array( array( 'key' => 'webhooks', 'value' => $sec ) ) ),
	'como pareja con su tipo'      => array( 'settings' => array( array( 'control' => 'webhooks', 'value' => array( '$$type' => 'string', 'value' => $sec ) ) ) ),
	'en un JSON escrito como texto' => array( 'settings' => json_encode( array( 'webhooks' => $sec ) ) ),
	'en un JSON sin escapar'       => array( 'settings' => json_encode( array( array( 'key' => 'webhooks', 'value' => $sec ) ), JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) ),
);
$A      = 'Digitalisimo_AI_Assistant_Tools';
$leaks  = function ( $v ) { return false !== strpos( str_replace( '\\/', '/', str_replace( '\\', '', json_encode( $v, JSON_UNESCAPED_SLASHES ) ) ), 'secreto-viva' ); };
$back   = new ReflectionMethod( $T, 'with_secrets' );
$back->setAccessible( true );
foreach ( $shapes as $what => $set ) {
	$names = array();
	check( $leaks( $set ) && ! $leaks( $A::mask( $set ) ) && false !== strpos( json_encode( $A::mask( $set ) ), 'hooks.test' ), "W41: en la bitácora, $what: tapada, y se dice a qué servidor va: " . json_encode( $A::mask( $set ) ) );
	check( ! $leaks( $A::card_values( $set ) ), "W41: en los detalles de la tarjeta, $what: " . json_encode( $A::card_values( $set ) ) );
	$copy = $hide->invokeArgs( null, array( $set, array(), &$names ) );
	check( ! $leaks( $copy ) && $names, "W41: en la copia para deshacer, $what: no va, y se nombra: " . json_encode( array( $copy, $names ) ) );
	check( $set === $back->invoke( null, $copy, $set ), "W41: $what: al deshacer queda la que tiene ahora: " . json_encode( $back->invoke( null, $copy, $set ) ) );
	check( ! preg_match( '/clave_no_copiada/', json_encode( $back->invoke( null, $copy, array() ) ) ), "W41: $what: y si ya no la tiene, queda vacía, nunca la tapa" );
}
$free = array( 'submit_actions' => array( 'email', 'webhook' ), 'title' => 'El webhook de ventas', 'settings' => json_encode( array( 'titulo' => 'webhook', 'link' => 'https://negocio.test/a' ) ) );
check( $free === $A::mask( $free ), 'W41: lo que sólo nombra un webhook queda igual: ' . json_encode( $A::mask( $free ) ) );

/* ---------------- W42: leer los controles no deja la piel de un widget sin su widget ---------------- */
$skin   = new class() { public $parent; public function set_parent( $one ) { $this->parent = $one; } };
$shared = new class( $skin ) {
	public $skin;
	public function __construct( $skin ) { $this->skin = $skin; }
	public function get_name() { return 'heading'; }
	public function get_skins() { return array( 'uno' => $this->skin ); }
	public function get_controls() { $this->skin->set_parent( $this ); return array( 'title' => array( 'type' => 'text', 'label' => 'Título' ) ); } // Como register_controls() del constructor.
};
$got = $S::controls( $shared );
check( isset( $got['title'] ) && $skin->parent instanceof Digi_PW_Element, 'W42: la piel queda atada a una pieza con datos, no a la del tipo, que no tiene' );

/* ---------------- W43: varias direcciones secretas en un JSON escrito como texto ---------------- */
$long  = $sec . '-larga/secreto-viva-10';
$flat  = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
$texts = array(
	'la misma dos veces'               => json_encode( array( 'webhook' => $sec, 'otro' => array( 'webhook' => $sec ) ), $flat ),
	'una empieza igual que la otra'    => json_encode( array( array( 'key' => 'webhooks', 'value' => $sec ), array( 'key' => 'webhooks', 'value' => $long ) ), $flat ),
	'la larga primero'                 => json_encode( array( array( 'key' => 'webhooks', 'value' => $long ), array( 'key' => 'webhooks', 'value' => $sec ) ) ),
	'y la misma en un enlace a la vista' => json_encode( array( 'webhook' => $sec, 'nota' => 'Va a ' . $sec . ' cada día' ), $flat ),
	'con acentos sin escapar'          => json_encode( array( 'título' => 'Canción', 'webhook' => $sec . '/ñandú' ), $flat ),
	'escrita de dos formas'            => '{"webhook":"' . $sec . '","b":{"webhook":"' . str_replace( '/', '\\/', $sec ) . '"}}',
	'con una clave repetida'           => '{"webhook":"' . $sec . '","webhook":"https://hooks.test/otra"}',
	'un JSON dentro de otro'           => json_encode( array( 'webhook' => $sec, 'datos' => json_encode( array( 'webhook' => $long ) ) ) ),
);
// Con dos escapes distintos en el mismo texto, o uno dentro de otro, lo que vale es que diga lo mismo.
$means = function ( $v ) use ( &$means ) { $v = is_string( $v ) && is_array( json_decode( $v, true ) ) ? json_decode( $v, true ) : $v; return is_array( $v ) ? array_map( $means, $v ) : $v; };
$loose = array( 'escrita de dos formas', 'un JSON dentro de otro' );
foreach ( $texts as $what => $json ) {
	$set   = array( 'settings' => $json );
	$names = array();
	$copy  = $hide->invokeArgs( null, array( $set, array(), &$names ) );
	check( ! $leaks( $copy ) && $names, "W43: $what: la clave no va en la copia: " . json_encode( array( $copy, $names ), $flat ) );
	check( ! $leaks( $A::mask( $set ) ) && ! $leaks( $A::card_values( $set ) ), "W43: $what: ni en la bitácora ni en la tarjeta: " . json_encode( array( $A::mask( $set ), $A::card_values( $set ) ), $flat ) );
	$got   = $back->invoke( null, $copy, $set );
	check( in_array( $what, $loose, true ) ? $means( $set ) === $means( $got ) : $set === $got, "W43: $what: al deshacer queda igual: " . json_encode( $got, $flat ) );
	check( ! preg_match( '/clave_no_copiada/', json_encode( $back->invoke( null, $copy, array() ) ) ), "W43: $what: y si ya no está, queda vacía, nunca la tapa" );
}
// Cada una vuelve a su lugar aunque hoy estén en otro orden.
$copy = $hide->invokeArgs( null, array( array( 'settings' => $texts['la larga primero'] ), array(), &$names ) );
$got  = $back->invoke( null, $copy, array( 'settings' => $texts['una empieza igual que la otra'] ) );
check( json_decode( $texts['la larga primero'], true ) === json_decode( $got['settings'], true ), 'W43: cada clave vuelve a donde estaba, no en el orden de ahora: ' . json_encode( $got, $flat ) );
// Por el chat: cambiar y deshacer deja idéntico; quitarla y deshacer, lo dice si volvió sin su clave.
$jp = w_page( 'Con dos avisos', array( $C( 'cj00001', array( $W( 'hj00001', 'html', array( 'html' => $texts['la misma dos veces'] ) ), $W( 'tj00001', 'heading', array( 'title' => 'Hola' ) ) ) ) ), 'draft' );
$was = w_raw( $jp );
t_yes( t_ask( $NAME, array( 'action' => 'move', 'post_id' => $jp, 'element_id' => 'hj00001', 'place' => array( 'after' => 'tj00001' ) ), 'muévela' ) );
check( $was !== w_raw( $jp ), 'W43: se movió: ' . t_json( t_sent() ) );
t_yes( t_ask( $NAME, array( 'action' => 'undo' ), 'deshazlo' ) );
check( $was === w_raw( $jp ), 'W43: mover y deshacer la deja byte por byte: ' . t_json( t_sent() ) );
t_yes( t_ask( $NAME, array( 'action' => 'remove', 'post_id' => $jp, 'element_id' => 'hj00001' ), 'quítala' ) );
check( null === w_find( w_tree( $jp ), 'hj00001' ) && ! $leaks( $GLOBALS['options'] ), 'W43: se quitó y el registro no lleva la clave: ' . t_json( t_sent() ) );
t_yes( t_ask( $NAME, array( 'action' => 'undo' ), 'deshazlo' ) );
$node = w_find( w_tree( $jp ), 'hj00001' );
check( $node && array( 'webhook' => '', 'otro' => array( 'webhook' => '' ) ) === json_decode( $node['settings']['html'], true ), 'W43: vuelve, con ese dato vacío: ' . json_encode( $node, $flat ) );
check( false !== strpos( $said = t_json( t_sent() ), 'volvió, pero sin la clave' ) && false === strpos( $said, 'Esa pieza quedó como' ), 'W43: y no dice que quedó igual: ' . $said );

/* ---------------- W44: un texto del que no se lee bien la dirección tampoco la deja ver ---------------- */
$S     = 'Digitalisimo_AI_Widget_Schema';
$dark  = array(
	'clave repetida, la última vacía'   => '{"webhook":"' . $sec . '","webhook":"","t":"x"}',
	'clave escapada'                    => '{"web\\u0068ook":"' . $sec . '","t":"x"}',
	'clave escapada y repetida'         => '{"web\\u0068ook":"' . $sec . '","web\\u0068ook":"","t":"x"}',
	'una coma de más'                   => '{"webhook":"' . $sec . '","t":"x",}',
	'una coma de más y clave escapada'  => '{"web\\u0068ook":"' . str_replace( '/', '\\u002f', $sec ) . '","t":"x",}',
	'sin «https://» y una coma de más'  => '{"webhook":"' . substr( $sec, 8 ) . '",}',
	'en un <script> de datos'           => '<p>Hola</p><script type="application/json">{"webhook":"' . $sec . '","t":"x"}</script>',
	'en un <script>, con coma de más'   => '<script type="application/json">{"webhook":"' . $sec . '",}</script>',
	'en un <script>, repetida'          => '<script type="application/json">{"webhook":"' . $sec . '","webhook":""}</script>',
	'en un programa'                    => '<script>const webhookUrl = "' . $sec . '"; enviar( webhookUrl );</script>',
	'en un atributo'                    => '<div data-ajustes="{&quot;webhook&quot;:&quot;' . $sec . '&quot;}">x</div>',
	'como pareja, con una coma de más'  => '[{"key":"webhooks","value":"' . $sec . '"},]',
	'un JSON roto dentro de otro'       => json_encode( array( 'datos' => '{"webhook":"' . $sec . '",}' ), $flat ),
);
$inner = array(
	'un JSON que no dice «webhook»'     => '{"url":"' . $sec . '","activo":true}',
	'y con una coma de más'             => '{"url":"' . $sec . '","activo":true,}',
	'y una lista'                       => '["' . $sec . '"]',
	'y sin «https://»'                  => '{"url":"' . substr( $sec, 8 ) . '"}',
);
foreach ( array( 'html' => $dark, 'webhook_config' => $inner ) as $key => $cases ) foreach ( $cases as $what => $text ) {
	$set   = array( $key => $text );
	$names = array();
	$copy  = $hide->invokeArgs( null, array( $set, array(), &$names ) );
	check( ! $leaks( $copy ) && $names, "W44: $key, $what: no va en la copia: " . json_encode( $copy, $flat ) );
	check( ! $leaks( $A::mask( $set ) ) && ! $leaks( $A::card_values( $set ) ) && ! $leaks( $S::seen( $key, $text ) ), "W44: $key, $what: ni en la bitácora, ni en la tarjeta, ni al leerla: " . json_encode( array( $A::mask( $set ), $S::seen( $key, $text ) ), $flat ) );
	check( $set === $back->invoke( null, $copy, $set ), "W44: $key, $what: si sigue ahí, al deshacer queda igual: " . json_encode( $back->invoke( null, $copy, $set ), $flat ) );
	check( ! preg_match( '/clave_no_copiada/', json_encode( $back->invoke( null, $copy, array() ) ) ), "W44: $key, $what: y si no, nunca queda la tapa" );
}
check( '<p>Hola</p><script type="application/json">{"webhook":"https://hooks.test/' . $A::MASK . '","t":"x"}</script>' === $S::seen( 'html', $dark['en un <script> de datos'] ), 'W44: si se lee bien, sólo se tapa la dirección: ' . $S::seen( 'html', $dark['en un <script> de datos'] ) );
// Lo que no lleva ninguna se ve entero y se copia entero.
foreach ( array(
	'un artículo que habla de eso'   => '<p>Un webhook avisa solo. Lee <a href="https://x.test/guia/webhook">la guía</a> o «webhook», y https://x.test/a.</p>',
	'una clase con ese nombre'       => '<div class="webhook-lista" id="webhook"><a href="https://x.test/a">x</a></div>',
	'un JSON repetido sin dirección' => '{"webhook":"","webhook":"","t":"x"}',
	'un JSON con una dirección de paso' => '{"link":"https://x.test/webhook","t":"x"}',
	'un JSON roto de otra cosa'      => '{"foto":"https://x.test/a.jpg",}',
	'un código corto'                => '[aviso texto="Hola"]',
	'un programa sin dirección'      => '<script>var webhook = "apagado";</script>',
) as $what => $text ) {
	$names = array();
	check( $text === $S::seen( 'html', $text ) && array( 'html' => $text ) === $hide->invokeArgs( null, array( array( 'html' => $text ), array(), &$names ) ) && ! $names, "W44: $what no se tapa: " . json_encode( $S::seen( 'html', $text ), $flat ) );
}
// Lo riesgoso de un texto tapado se sigue diciendo en la tarjeta.
$st = $A::card_stats( array( 'html' => '<script>robar()</script><i data-webhook="https://otro.test/x/y"></i>' ) );
check( $st['code'] && isset( $st['hosts']['otro.test'] ) && $st['hidden'], 'W44: tapar un texto no esconde que lleva código: ' . t_json( $st ) );

/* ---------------- W45: ni al leer, ni al proponer, ni al confirmar; y lo tapado no se guarda ---------------- */
$json45 = function ( $url, $t ) use ( $flat ) { return json_encode( array( 'webhook' => $url, 't' => $t ), $flat ); };
$p45    = w_page( 'Con avisos', array( $C( 'cw00001', array( $W( 'hw00001', 'html', array( 'html' => $json45( $sec, 'viejo' ) ) ) ) ) ), 'draft' );
$at45   = array( 'post_id' => $p45, 'element_id' => 'hw00001' );
foreach ( array( 'get' => $run( array( 'action' => 'get' ) + $at45 ), 'get con control' => $run( array( 'action' => 'get', 'control' => 'html' ) + $at45 ) ) as $what => $got ) check( is_array( $got ) && ! $leaks( $got ) && false !== strpos( t_json( $got ), $A::MASK ), "W45: $what por el MCP no la muestra: " . t_json( $got ) );
$in45 = array( 'action' => 'configure', 'settings' => array( 'html' => $json45( $sec, 'nuevo' ) . '<script>uno()</script>' ) ) + $at45;
$r    = $run( $in45 );
check( ! empty( $r['needs_confirmation'] ) && ! $leaks( $r ), 'W45: el texto del segundo paso no la muestra: ' . t_json( $r ) );
$in45['settings']['html'] = $json45( $sec, 'nuevo' );
$ev = t_ask( $NAME, $in45 );
check( t_card( $ev ) && ! $leaks( t_card( $ev ) ), 'W45: ni la tarjeta: ' . t_json( t_card( $ev ) ) );
t_yes( $ev );
check( $json45( $sec, 'nuevo' ) === w_find( w_tree( $p45 ), 'hw00001' )['settings']['html'] && ! $leaks( $GLOBALS['options'] ), 'W45: se guarda bien y ni el registro ni la bitácora la llevan' );
$chat = array_filter( $GLOBALS['meta'], function ( $m ) { return false !== strpos( (string) json_encode( $m['_digitalisimo_ai_chat'] ?? '' ), 'hw00001' ); } );
check( 1 === count( $chat ) && ! $leaks( array_column( $chat, '_digitalisimo_ai_chat' ) ), 'W45: ni la conversación guardada' );
$old = w_raw( $p45 );
$r   = $raw( array( 'action' => 'configure', 'settings' => array( 'html' => $json45( 'https://hooks.test/' . $A::MASK, 'otro' ) ) ) + $at45 );
check( is_wp_error( $r ) && false !== strpos( w_msg( $r ), 'la de verdad se pierde' ) && $old === w_raw( $p45 ), 'W45: devolver el texto con la tapa no se guarda: ' . w_msg( $r ) );

/* ---------------- W46: al deshacer, la que ya no está queda vacía, nunca con otra ---------------- */
$two = function ( $set ) use ( $flat ) { return json_encode( $set, $flat ); };
$u1  = $sec . 'a';
$u2  = $sec . 'b';
$u3  = $sec . 'c';
foreach ( array(
	'se quita una y se cambia la otra' => array( array( 'leads' => array( 'webhook' => $u1 ), 'ventas' => array( 'webhook' => $u2 ) ), array( 'ventas' => array( 'webhook' => $u3 ) ), array( 'leads' => array( 'webhook' => '' ), 'ventas' => array( 'webhook' => '' ) ), array( 'leads › webhook', 'ventas › webhook' ) ),
	'se cambia una de dos'             => array( array( 'leads' => array( 'webhook' => $u1 ), 'ventas' => array( 'webhook' => $u2 ) ), array( 'leads' => array( 'webhook' => $u1 ), 'ventas' => array( 'webhook' => $u3 ) ), array( 'leads' => array( 'webhook' => $u1 ), 'ventas' => array( 'webhook' => '' ) ), array( 'ventas › webhook' ) ),
	'se cambia la única'               => array( array( 'webhook' => $u1 ), array( 'webhook' => $u3 ), array( 'webhook' => '' ), array( '«webhook»' ) ),
	'cambia otra cosa'                 => array( array( 'webhook' => $u1, 't' => 'a' ), array( 'webhook' => $u1, 't' => 'b' ), array( 'webhook' => $u1, 't' => 'a' ), array() ),
) as $what => $case ) {
	$p46 = w_page( 'Dos servicios', array( $C( 'cd00001', array( $W( 'hd00001', 'html', array( 'html' => $two( $case[0] ) ) ) ) ) ), 'draft' );
	t_yes( t_ask( $NAME, array( 'action' => 'configure', 'post_id' => $p46, 'element_id' => 'hd00001', 'settings' => array( 'html' => $two( $case[1] ) ) ), 'cámbiala' ) );
	check( $two( $case[1] ) === w_find( w_tree( $p46 ), 'hd00001' )['settings']['html'], "W46: $what: se cambió: " . t_json( t_sent() ) );
	t_yes( t_ask( $NAME, array( 'action' => 'undo' ), 'deshazlo' ) );
	$got  = w_find( w_tree( $p46 ), 'hd00001' )['settings']['html'];
	$said = t_json( t_sent() );
	check( $two( $case[2] ) === $got, "W46: $what: " . $got );
	foreach ( $case[3] as $name ) check( false !== strpos( $said, $name ) && false !== strpos( $said, 'queda vacío' ), "W46: $what: dice que «{$name}» quedó vacío: " . $said );
	check( $case[3] ? false === strpos( $said, 'queda lo que tiene ahora' ) : false === strpos( $said, '"avisos"' ) && false === strpos( $said, 'webhook' ), "W46: $what: y nada que no sea: " . $said );
}
// Con la clave repetida: al leer el JSON sólo queda la última, y decía «queda lo que tiene ahora» de una que quedó vacía (falla con 1a6bfea3).
$p46 = w_page( 'Clave repetida', array( $C( 'cd00001', array( $W( 'hd00001', 'html', array( 'html' => '{"webhook":"' . $u1 . '","webhook":"","t":"a"}' ) ) ) ) ), 'draft' );
t_yes( t_ask( $NAME, array( 'action' => 'configure', 'post_id' => $p46, 'element_id' => 'hd00001', 'settings' => array( 'html' => '{"webhook":"","t":"b"}' ) ), 'cámbiala' ) );
t_yes( t_ask( $NAME, array( 'action' => 'undo' ), 'deshazlo' ) );
$said = t_json( t_sent() );
check( '{"webhook":"","webhook":"","t":"a"}' === w_find( w_tree( $p46 ), 'hd00001' )['settings']['html'] && false !== strpos( $said, '«webhook»' ) && false !== strpos( $said, 'queda vacío' ) && false === strpos( $said, 'queda lo que tiene ahora' ), 'W46: con la clave repetida, dice que quedó vacía: ' . $said );
// Si no se pudo separar y se tapó el texto entero, lo que no regresa es el texto, no sólo una clave: se dice antes y después, y se
// pregunta antes, también por el MCP (con ebf46820 el MCP lo hacía en un paso).
$stuck = '{"webhook":"' . $sec . '\\u001Fx","t":"x"}';
foreach ( array( 'configure' => array( 'queda el que tiene ahora', 'hola' ), 'remove' => array( 'La pieza vuelve sin el texto de', '' ) ) as $do => $case ) {
	$p46  = w_page( 'Con un programa', array( $C( 'cd00001', array( $W( 'hd00001', 'html', array( 'html' => $stuck ) ) ) ) ), 'draft' );
	$ev   = t_ask( $NAME, array( 'action' => $do, 'post_id' => $p46, 'element_id' => 'hd00001' ) + ( 'remove' === $do ? array() : array( 'settings' => array( 'html' => 'hola' ) ) ), 'hazlo' );
	$text = (string) ( t_card( $ev )['text'] ?? '' );
	check( false !== strpos( $text, 'se copia el texto de «' ) && false === strpos( $text, '«webhook»' ), "W46: $do: la tarjeta dice que el texto no se copia: " . $text );
	check( ! empty( t_card( $ev )['ack'] ) && false !== strpos( (string) ( t_card( $ev )['final'] ?? '' ), 'no regresa' ), "W46: $do: y pide la casilla: " . t_json( t_card( $ev ) ) );
	$mcp = $run( array( 'action' => $do, 'post_id' => $p46, 'element_id' => 'hd00001' ) + ( 'remove' === $do ? array() : array( 'settings' => array( 'html' => 'hola' ) ) ) );
	check( ! empty( $mcp['needs_confirmation'] ) && ! $leaks( $mcp ), "W46: $do: por el MCP, dos pasos: " . t_json( $mcp ) );
	t_yes( $ev );
	t_yes( t_ask( $NAME, array( 'action' => 'undo' ), 'deshazlo' ) );
	$said = t_json( t_sent() );
	check( $case[1] === (string) ( w_find( w_tree( $p46 ), 'hd00001' )['settings']['html'] ?? '-' ), "W46: $do: el texto: " . w_raw( $p46 ) );
	check( false !== strpos( $said, $case[0] ) && false !== strpos( $said, 'pero sin lo que dice el aviso' ) && false === strpos( $said, '«webhook»' ) && ! $leaks( $said ), "W46: $do: y al deshacer también: " . $said );
}

/* ---------------- W47: de un texto que habla de webhooks no se pierde nada ---------------- */
$wiki  = '<a href="https://x.test/wiki/Webhook">la guía</a>';
$plain = array(
	'un artículo con dos puntos y comillas' => '<h2>Automatiza</h2><p>Un webhook: "una llamada automática entre dos sistemas". Más en ' . $wiki . '.</p><p>Tercer párrafo.</p>',
	'uno sin comillas'                 => '<h2>Webhook</h2><p>Un webhook avisa solo. Más en ' . $wiki . '.</p>',
	'uno que empieza con un código corto' => '[toc]<p>Un webhook avisa solo. Más en ' . $wiki . '.</p><p>Tercer párrafo.</p>',
	'uno que empieza con un corchete'  => '[Actualizado] Nuestro curso de webhooks empieza el lunes: <a href="https://x.test/curso">inscríbete</a>',
	'una lista de temas'               => '<div data-temas=\'["crm","webhook","api"]\'><a href="https://x.test/a">a</a></div>',
	'un enlace a la guía'              => '<a class="webhook" href="https://x.test/webhook/guia">guía de webhooks</a>',
	'un estilo'                        => '<style>.webhook{background:url("https://x.test/f.png")}</style><div class="webhook">hola</div>',
	'un formulario'                    => '<form action="https://x.test/enviar"><label>Webhook: <input name="webhook" value="hola"></label></form>',
	'un programa con textos'           => '<script>var t={webhook:"Integraciones por webhook",api:"API"};</script><img src="https://x.test/f.png">',
	'un título'                        => 'Webhook: "lo básico" en https://x.test/curso',
	'los datos de un curso'            => '<script type="application/ld+json">{"@type":"Course","name":"Curso de webhooks","url":"https://x.test/curso"}</script>',
	'unos datos con ese título'        => '{"name":"Curso de webhooks","url":"https://x.test/curso","webhook":"Avisa solo a tu equipo"}',
);
// Y de estos, sólo la dirección.
$some = array(
	'una página con su webhook'        => '<h1>Oferta ñ &amp; más</h1><form id="f"></form><script>const WEBHOOK_URL="%s";f.onsubmit=()=>fetch(WEBHOOK_URL)</script><a href="https://x.test/a">a</a>',
	'un ejemplo en un artículo'        => '<p>Pega esto:</p><pre>{"webhook": "%s"}</pre><p>Listo.</p>',
	'un JSON con coma de más'          => '{"webhook":"%s","t":"viejo \\u00f1 \\/ x",}',
	'un JSON con la clave repetida'    => "{\n  \"webhook\" : \"%s\",\n  \"webhook\": \"\", \"n\": 1.0 }",
	'un atributo escapado'             => '<div data-x="{&quot;webhook&quot;:&quot;%s&quot;,&quot;t&quot;:&quot;a &amp;amp; b&quot;}">x</div>',
	'un campo oculto'                  => '<input type="hidden" value="%s" name="webhook"><p>y https://x.test/a</p>',
	'un programa que la guarda'        => '<script>localStorage.setItem("webhook", "%s");cfg["webhookUrl"] = \'%s\';</script>',
	'un código corto con ella'         => '[formulario webhook="%s" titulo="Hola"] <p>texto</p>',
	'una pareja en un atributo'        => '<i data-x=\'[{"type":"webhook","url":"%s"},{"type":"correo","url":"https://x.test/a"}]\'></i>',
	'si no hay otra, ésta'             => '<script>const webhook = window.AVISO || "%s";</script>',
);
foreach ( array( 'sin escapes' => $sec, 'con sus diagonales escapadas' => str_replace( '/', '\\/', $sec ), 'con letras escapadas' => str_replace( array( '/', 's' ), array( '\\u002F', '\\u0073' ), $sec ), 'con entidades' => str_replace( array( '/', ':' ), array( '&#x2F;', '&#58;' ), $sec . '?a=1&amp;b=2' ) ) as $way => $url ) foreach ( $plain + $some as $what => $text ) {
	$set   = array( 'html' => str_replace( '%s', $url, $text ) );
	$none  = array( 'html' => str_replace( '%s', '', $text ) );
	$host  = array( 'html' => str_replace( '%s', 'https://hooks.test/' . $A::MASK, $text ) );
	$names = array();
	$copy  = $hide->invokeArgs( null, array( $set, array(), &$names ) );
	check( $host['html'] === $S::seen( 'html', $set['html'] ) && $host === $A::no_webhooks( $set ), "W47: $what, $way: al leerlo sólo se tapa la dirección: " . $S::seen( 'html', $set['html'] ) );
	check( (bool) $names === isset( $some[ $what ] ) && false === strpos( json_encode( $copy, $flat ), 'hooks.test' ), "W47: $what, $way: la copia no la lleva: " . json_encode( $copy, $flat ) );
	check( $set === $back->invoke( null, $copy, $set ), "W47: $what, $way: si sigue ahí, vuelve byte por byte: " . json_encode( $back->invoke( null, $copy, $set ), $flat ) );
	check( $none === $back->invoke( null, $copy, array( 'html' => 'otra cosa' ) ), "W47: $what, $way: y si no, sólo falta la dirección: " . json_encode( $back->invoke( null, $copy, array( 'html' => 'otra cosa' ) ), $flat ) );
}
/* ---------------- W48: un texto hecho de miles de grupos sin cerrar tampoco tarda ni deja ver nada ---------------- */
foreach ( array(
	'grupos sin cerrar'   => str_repeat( '{"webhook":', 20000 ) . '"%s"',
	'con ella en medio'   => str_repeat( '{"webhook":', 10000 ) . '{"url":"%s"},' . str_repeat( '{"webhook":', 10000 ),
	'parejas sin abrir'   => str_repeat( '"key":"webhook",', 20000 ) . '{"webhook":"%s"}',
	'etiqueta sin cerrar' => '<input' . str_repeat( ' name="webhook"', 20000 ) . ' value="%s"',
) as $what => $text ) {
	$from  = microtime( true );
	$seen  = $S::seen( 'html', str_replace( '%s', $sec, $text ) );
	$names = array();
	$copy  = $hide->invokeArgs( null, array( array( 'html' => str_replace( '%s', $sec, $text ) ), array(), &$names ) );
	$took  = microtime( true ) - $from;
	check( $took < 8, "W48: $what: tardó " . round( $took, 1 ) . ' s' );
	check( false === strpos( $seen . $copy['html'], substr( $sec, 20 ) ) && $names, "W48: $what: ni al leer ni en la copia sale la dirección" );
}
$many = '[' . implode( ',', array_fill( 0, 2000, '{"type":"webhook","url":"' . $sec . '","webhook":{"a":"b"}}' ) ) . ']';
check( 2000 === substr_count( $S::seen( 'html', $many ), '"type":"webhook"' ), 'W48: unos datos grandes, pero bien escritos, no se tapan enteros' );

// Quitar y deshacer por el MCP, en un paso cada uno.
foreach ( $plain as $what => $text ) {
	$p47 = w_page( 'Artículo', array( $C( 'ca00001', array( $W( 'ha00001', 'html', array( 'html' => $text ) ), $W( 'ta00001', 'heading', array( 'title' => 'Hola' ) ) ) ) ), 'draft' );
	$was = w_raw( $p47 );
	$r   = $run( array( 'action' => 'remove', 'post_id' => $p47, 'element_id' => 'ha00001' ) );
	check( empty( $r['needs_confirmation'] ) && null === w_find( w_tree( $p47 ), 'ha00001' ), "W47: $what: se quita en un paso: " . t_json( $r ) );
	$u = $run( $in47 = array( 'action' => 'undo', 'change_id' => (string) ( $r['change_id'] ?? '' ) ) );
	$u = empty( $u['confirm_code'] ) ? $u : $run( $in47 + array( 'confirm_code' => $u['confirm_code'] ) ); // Si vuelve código, se pregunta.
	check( $was === w_raw( $p47 ), "W47: $what: al deshacer vuelve el texto: " . t_json( $u ) . w_raw( $p47 ) );
}

echo "OK: $checks comprobaciones\n";
