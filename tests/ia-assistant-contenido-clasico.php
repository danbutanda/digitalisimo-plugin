<?php
/**
 * IA Tools · el contenido de los widgets clásicos del constructor (`digitalisimo-ia/classic-content`). Las herramientas
 * del constructor sólo editan los elementos atómicos y a los clásicos responden `elementor_v3_not_supported`: ni el MCP
 * ni el Asistente podían cambiar dos enlaces de la lista de íconos del pie (caso real del 2026-12-08). Sin WordPress, con
 * el constructor y el modelo simulados (en el Playground, tests/playground/ia-classic-content.sh, con los reales):
 *   K1  se ofrece al modelo y al MCP del sitio (y al de Elements), no destructiva, con la guía en su descripción (de
 *       2000 caracteres o menos) que dice que la cabecera y el pie se ven en todo el sitio; edita sin tarjeta un
 *       borrador de la conversación, como las demás herramientas del constructor;
 *   K2  read sólo lee: los widgets clásicos del documento con su element_id; los de un widget, sus claves de contenido
 *       (también las de cada elemento de la lista) y ninguna de diseño;
 *   K3  cambiar el texto y el enlace de un elemento de la lista de íconos del pie: tarjeta en llano que dice a dónde
 *       lleva el enlace y que se verá en todo el sitio; nada antes de «Sí»; después cambian sólo esas dos claves (el
 *       enlace conserva «abrir en otra pestaña») y los hermanos (otro elemento de la lista, otro widget, un widget de
 *       un complemento que no está activo) quedan byte por byte; se borra la caché de sus elementos;
 *   K4  una clave que no existe o no es de contenido, o un elemento de la lista que no existe: ni tarjeta ni cambio;
 *   K5  javascript: (también disfrazado con mayúsculas, espacios o entidades) no pasa; un <script> en un texto se rechaza;
 *   K6  deshacer deja el widget como estaba; otro cambio en otra clave no lo impide; no deshace si alguien cambió eso mismo;
 *   K7  sin permiso para editar ese documento: ni tarjeta ni cambio; un widget atómico se manda a manage-elements;
 *   K8  por el MCP (sin chat) corre en una llamada y devuelve su change_id; una clave con dato dinámico queda fija y se
 *       dice.
 *   K9–K15 (revisión crítica de 7ce39d1a): texto largo sin recorte silencioso y find/replace; undo nunca como borrador
 *       propio; sólo widgets y claves de contenido visible (nada de formularios ni claves); la limpieza no quita en
 *       silencio; candado, relectura y los demás elementos byte por byte; cerrado si los controles no dicen su pestaña;
 *       todo el sitio también en secciones con condiciones y botones flotantes, condiciones de los controles, editor
 *       abierto por la misma persona, papelera al deshacer. Fallan con 7ce39d1a.
 *   K16–K19 (segunda revisión crítica, de 989edaf3): lo que se guarda en un texto es siempre la salida de wp_kses_post y,
 *       si difiere de lo enviado, se rechaza (etiquetas mal cerradas incluidas); el saneador del diseño del constructor
 *       (sin HTML libre) no borra en silencio lo de otros widgets ni da un falso «no pude confirmar»; claves canónicas
 *       (`[00]`, espacios); listas sin `_id` o con `_id` repetido; registro limpio tras un rechazo; un complemento que
 *       falla después de guardar; candado con dueño; read que cabe entero (con `desde`); find+value juntos; coincidencias
 *       solapadas; la clave visible en «Ver detalles». Fallan con 989edaf3.
 *   K20–K24 (tercera revisión crítica, de 8dc68d06): sin HTML libre, un enlace o una imagen con & se deshacen; las
 *       normalizaciones inocuas del saneador (estilo sin «;», <br/>, comillas simples, > en el texto, 1.0) no frenan el
 *       cambio y sólo se habla de «código» si de verdad se quitaría una etiqueta o un atributo; deshacer en una lista
 *       sin _id comprueba el elemento entero; la excepción de «key» sólo para esta herramienta; la tarjeta dice el
 *       dominio de enlaces e imágenes de fuera; `desde` fuera de rango y direcciones sin esquema. Fallan con 8dc68d06.
 *   K25 (cuarta revisión, de ffed50e3): lo que el saneador escapa en otros widgets que no son HTML (CSS propio con
 *       «>» o con & en una url, un código corto con «>» y &, una etiqueta mal cerrada que queda como texto) no pasa
 *       por «igual»: se rechaza sin guardar. Un «>» en un texto también (no se distingue del CSS). Fallan con ffed50e3.
 *   K26 (quinta revisión, de IA Tools 1.0.108): se compara el elemento entero menos sus hijos (styles u otra propiedad
 *       fuera de settings) y quedan idénticas las claves de CSS o estilos con otro nombre, JS, webhooks, redirecciones,
 *       correos, datos dinámicos y direcciones que no son HTML (también una imagen de fondo, aunque traiga is_external
 *       o su clave termine en «link»); un enlace o una imagen
 *       normales con & siguen pasando, y una página típica también. Fallan con a6d4b2ca.
 * Falla con el código de main cd2e31e1 (IA Tools 1.0.106): la herramienta no existe. Uso: php tests/ia-assistant-contenido-clasico.php
 */
$tool = 'classic-content';
require __DIR__ . '/ia-assistant-agent/cambios.php';
require __DIR__ . '/ia-assistant-agent/elementor-clasico.php';

if ( ! function_exists( 'delete_post_meta' ) ) {
	function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; }
}
if ( ! function_exists( 'add_option' ) ) {
	function add_option( $k, $v = '', $dep = '', $autoload = null ) { if ( array_key_exists( $k, $GLOBALS['options'] ) ) return false; $GLOBALS['options'][ $k ] = $v; return true; }
}
if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); return true; }
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
}

/* El pie del sitio: un título, una lista de íconos con dos enlaces, otra lista hermana y un widget de un complemento apagado. */
$pie = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Pie principal' ) );
$GLOBALS['meta'][ $pie ]['_elementor_template_type'] = 'footer';
$GLOBALS['meta'][ $pie ]['_elementor_edit_mode']     = 'builder';
$GLOBALS['meta'][ $pie ]['_elementor_element_cache'] = '{"timeout":1,"value":"html viejo"}';
$tree = array(
	array(
		'id'       => 'c0ffee1',
		'elType'   => 'container',
		'settings' => array( 'content_width' => 'full', 'background_color' => '#123456' ),
		'elements' => array(
			array( 'id' => 'h1a2b3c', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Síguenos', 'title_color' => '#ffffff', '__dynamic__' => array( 'link' => '[elementor-tag id="x" name="site-url"]' ) ), 'elements' => array() ),
			array(
				'id'         => 'aa11bb2',
				'elType'     => 'widget',
				'widgetType' => 'icon-list',
				'settings'   => array(
					'view'       => 'inline',
					'icon_color' => '#ff0000',
					'icon_list'  => array(
						array( '_id' => 'it0', 'text' => 'Facebook', 'selected_icon' => array( 'value' => 'fab fa-facebook', 'library' => 'fa-brands' ), 'link' => array( 'url' => 'https://facebook.com/negocio', 'is_external' => 'on', 'nofollow' => '' ) ),
						array( '_id' => 'it1', 'text' => 'Correo', 'selected_icon' => array( 'value' => 'fas fa-envelope', 'library' => 'fa-solid' ), 'link' => array( 'url' => 'mailto:hola@negocio.test', 'is_external' => '', 'nofollow' => '' ) ),
					),
				),
				'elements'   => array(),
			),
			array( 'id' => 'cc33dd4', 'elType' => 'widget', 'widgetType' => 'icon-list', 'settings' => array( 'icon_list' => array( array( '_id' => 'pv0', 'text' => 'Aviso de privacidad', 'link' => array( 'url' => '/privacidad/' ) ) ) ), 'elements' => array() ),
			array( 'id' => 'ee55ff6', 'elType' => 'widget', 'widgetType' => 'complemento-apagado', 'settings' => array( 'algo' => 'que no se toca', 'n' => 1.5 ), 'elements' => array() ),
			array( 'id' => 'at0m1c0', 'elType' => 'widget', 'widgetType' => 'e-heading', 'settings' => array( 'title' => array( '$$type' => 'string', 'value' => 'Nuevo' ) ), 'elements' => array() ),
		),
	),
);
$GLOBALS['meta'][ $pie ]['_elementor_data'] = wp_json_encode( $tree );
Digitalisimo_AI_Assistant_Ability::register();
$NAME = 'digitalisimo-ia-classic-content';
$TOOL = 'digitalisimo-ia/classic-content';
function k_tree( $id ) { return json_decode( get_post_meta( $id, '_elementor_data', true ), true ); }
function k_el( $id, $el ) { foreach ( k_tree( $id )[0]['elements'] as $e ) if ( $e['id'] === $el ) return $e; return null; }
function k_json( $v ) { return json_encode( $v ); }
$orig = k_tree( $pie );

/* ---------------- K1 ---------------- */
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
check( isset( Digitalisimo_AI_Assistant_Tools::offered( $catalog )[ $TOOL ] ), 'K1: la herramienta de contenido clásico se le ofrece al modelo' );
$ab   = wp_get_ability( $TOOL );
$desc = $ab ? (string) Digitalisimo_AI_Classic_Content::definition()['description'] : '';
check( $ab && false === ( $ab->get_meta()['annotations']['destructive'] ?? null ) && strlen( $desc ) <= 2000 && false !== strpos( $desc, 'TODO el sitio' ) && false !== strpos( $desc, 'javascript:' ), 'K1: no destructiva, con su guía en la descripción (' . strlen( $desc ) . ' bytes, tope 2000)' );
check( in_array( $TOOL, Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'K1: el MCP del sitio (y el de Elements) la ofrece' );
check( in_array( $TOOL, (array) apply_filters( 'digitalisimo_ai_assistant_draft_editors', Digitalisimo_AI_Assistant_Tools::DRAFT_EDITORS ), true ), 'K1: un borrador que creó la conversación se ajusta sin tarjeta, como con manage-elements' );

/* ---------------- K2: leer ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'read', 'post_id' => $pie ), '¿qué tiene el pie?' );
$data = t_sent()['datos'] ?? array();
$ids  = array_column( $data['widgets'] ?? array(), 'element_id' );
check( ! t_card( $ev ) && array( 'h1a2b3c', 'aa11bb2', 'cc33dd4' ) === $ids && true === ( $data['se_ve_en_todo_el_sitio'] ?? null ), 'K2: read sin tarjeta lista los widgets clásicos con su element_id (sin el atómico ni el del complemento apagado) y avisa que se ve en todo el sitio: ' . t_json( $data ) );
$ev   = t_ask( $NAME, array( 'action' => 'read', 'post_id' => $pie, 'element_id' => 'aa11bb2' ), '¿y la lista?' );
$data = t_sent()['datos'] ?? array();
$ed   = $data['editables'] ?? array();
check( 'Facebook' === ( $ed['icon_list[0].text']['valor'] ?? '' ) && 'https://facebook.com/negocio' === ( $ed['icon_list[0].link']['valor']['url'] ?? '' ) && 'enlace' === ( $ed['icon_list[1].link']['tipo'] ?? '' ), 'K2: las claves de cada elemento de la lista con su valor: ' . t_json( $ed ) );
check( ! isset( $ed['icon_color'] ) && ! isset( $ed['view'] ) && ! isset( $ed['icon_list[0].selected_icon'] ), 'K2: ninguna clave de diseño ni de ícono' );

/* ---------------- K3: texto y enlace de la lista de íconos del pie ---------------- */
$in   = array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'aa11bb2', 'changes' => array( array( 'key' => 'icon_list[0].text', 'value' => 'Instagram' ), array( 'key' => 'icon_list[0].link', 'value' => 'https://instagram.com/negocio' ) ) );
$ev   = t_ask( $NAME, $in, 'cambia facebook por instagram en el pie' );
$card = t_card( $ev );
check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'K3: va a la tarjeta, sin casilla, con deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
$want = 'Voy a cambiar en el pie de página «Pie principal» «Facebook» por «Instagram» y el enlace de «Facebook» para que lleve a https://instagram.com/negocio. Es parte de todo tu sitio: se verá en todas las páginas que lo usan.';
check( $card && $want === $card['text'], 'K3: la tarjeta en llano: ' . ( $card['text'] ?? '' ) );
check( $orig === k_tree( $pie ), 'K3: antes de «Sí» no cambia nada' );
$done = t_yes( $ev );
$list = k_el( $pie, 'aa11bb2' )['settings']['icon_list'];
check( 'Instagram' === $list[0]['text'] && 'https://instagram.com/negocio' === $list[0]['link']['url'] && 'on' === $list[0]['link']['is_external'], 'K3: cambiaron el texto y el enlace (conserva abrir en otra pestaña): ' . t_json( $list[0] ) );
$expect                                                 = $orig;
$expect[0]['elements'][1]['settings']['icon_list'][0]['text']        = 'Instagram';
$expect[0]['elements'][1]['settings']['icon_list'][0]['link']['url'] = 'https://instagram.com/negocio';
check( k_json( $expect ) === get_post_meta( $pie, '_elementor_data', true ), 'K3: nada más cambió: el otro elemento de la lista, el título, la lista hermana, el contenedor y el widget del complemento apagado quedan byte por byte' );
check( '' === get_post_meta( $pie, '_elementor_element_cache', true ), 'K3: se borra la caché de los elementos del pie' );
$cid = $GLOBALS['options'][ Digitalisimo_AI_Classic_Content::CHANGES ][0]['id'] ?? '';
$entry = $GLOBALS['options'][ Digitalisimo_AI_Classic_Content::CHANGES ][0] ?? array();
check( '' !== $cid && ! isset( $entry['before'] ) && 2 === count( $entry['records'] ?? array() ) && 'Facebook' === ( $entry['records'][0]['before']['v'] ?? '' ) && 'it0' === ( $entry['records'][0]['item'] ?? '' ) && false === strpos( k_json( $entry ), '#ff0000' ), 'K3: para deshacer guarda, antes de escribir, sólo las dos claves que cambian con su valor de antes: ' . k_json( $entry ) );

/* ---------------- K4: claves que no existen ---------------- */
$now = get_post_meta( $pie, '_elementor_data', true );
foreach ( array(
	array( 'titulo_inventado', 'Hola', 'Aquí no se cambia' ),
	array( 'icon_color', '#000000', 'Aquí no se cambia' ),
	array( 'icon_list[0].selected_icon', 'fas fa-x', 'Aquí no se cambia' ),
	array( 'icon_list[5].text', 'Hola', 'no tiene el elemento' ),
	array( 'view', 'traditional', 'Aquí no se cambia' ),
) as $bad ) {
	$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'aa11bb2', 'changes' => array( array( 'key' => $bad[0], 'value' => $bad[1] ) ) ), 'cambia eso' );
	check( ! t_card( $ev ) && false !== strpos( (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), $bad[2] ) && $now === get_post_meta( $pie, '_elementor_data', true ), 'K4: ' . $bad[0] . ' no arma tarjeta ni cambia nada: ' . t_json( t_of( $ev, 'tool' ) ) );
}

/* ---------------- K5: javascript: y scripts ---------------- */
foreach ( array( 'javascript:alert(1)', '  JaVaScRiPt:alert(1)', "java\tscript:alert(1)", '&#106;avascript:alert(1)', 'data:text/html;base64,PHNjcmlwdD4=' ) as $url ) {
	$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'aa11bb2', 'changes' => array( array( 'key' => 'icon_list[1].link', 'value' => $url ) ) ), 'pon este enlace' );
	check( ! t_card( $ev ) && false !== strpos( (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), 'no es un enlace permitido' ) && $now === get_post_meta( $pie, '_elementor_data', true ), 'K5: «' . $url . '» no pasa: ' . t_json( t_of( $ev, 'tool' ) ) );
}
$plan = Digitalisimo_AI_Classic_Content::plan( array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'h1a2b3c', 'changes' => array( array( 'key' => 'title', 'value' => 'Síguenos<script>alert(1)</script> <b>ya</b>' ) ) ) );
check( is_wp_error( $plan ) && false !== strpos( $plan->get_error_message(), 'no lo guardo' ), 'K5: un <script> en un texto no se quita en silencio: se rechaza y se dice: ' . t_json( is_wp_error( $plan ) ? $plan->get_error_message() : $plan['after'] ) );
$plan = Digitalisimo_AI_Classic_Content::plan( array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'h1a2b3c', 'changes' => array( array( 'key' => 'title', 'value' => 'Síguenos <b>ya</b>' ) ) ) );
check( ! is_wp_error( $plan ) && 'Síguenos <b>ya</b>' === ( $plan['changes'][0]['after'] ?? '' ), 'K5: el formato simple pasa tal cual' );

/* ---------------- K6: deshacer ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $cid ), 'deshaz lo del pie' );
$card = t_card( $ev );
check( $card && 'Voy a dejar el pie de página «Pie principal» como estaba antes de ese cambio.' === $card['text'], 'K6: la tarjeta de deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
t_yes( $ev );
check( k_json( $orig ) === get_post_meta( $pie, '_elementor_data', true ), 'K6: el pie quedó como estaba' );
$ev = t_ask( $NAME, $in, 'otra vez' );
t_yes( $ev );
$d = k_tree( $pie );
$d[0]['elements'][1]['settings']['icon_list'][1]['text'] = 'Escríbenos'; // Alguien cambió OTRA cosa en el editor.
update_post_meta( $pie, '_elementor_data', wp_slash( wp_json_encode( $d ) ) );
$ev = t_ask( $NAME, array( 'action' => 'undo' ), 'deshaz' );
check( (bool) t_card( $ev ), 'K6: otro cambio en otra clave del widget no impide deshacer: ' . t_json( t_of( $ev, 'tool' ) ) );
if ( t_card( $ev ) ) t_yes( $ev );
$list = k_el( $pie, 'aa11bb2' )['settings']['icon_list'];
check( 'Facebook' === $list[0]['text'] && 'https://facebook.com/negocio' === $list[0]['link']['url'] && 'Escríbenos' === $list[1]['text'], 'K6: deshacer vuelve sólo lo suyo y respeta lo que otro cambió: ' . t_json( $list ) );
$ev = t_ask( $NAME, $in, 'otra vez' );
t_yes( $ev );
$d = k_tree( $pie );
$d[0]['elements'][1]['settings']['icon_list'][0]['text'] = 'Instagram oficial'; // Alguien cambió eso mismo en el editor.
update_post_meta( $pie, '_elementor_data', wp_slash( wp_json_encode( $d ) ) );
$ev = t_ask( $NAME, array( 'action' => 'undo' ), 'deshaz' );
check( ! t_card( $ev ) && false !== strpos( (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), 'alguien cambió' ), 'K6: no deshace si alguien cambió eso mismo después: ' . t_json( t_of( $ev, 'tool' ) ) );

/* ---------------- K7: permiso y atómicos ---------------- */
add_filter( 'digitalisimo_ai_assistant_capability', function () { return 'read'; } );
$GLOBALS['user']     = 3;
$GLOBALS['executed'] = array();
$before              = get_post_meta( $pie, '_elementor_data', true );
$ev                  = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'cc33dd4', 'changes' => array( array( 'key' => 'icon_list[0].text', 'value' => 'Nada' ) ) ), 'cambia el aviso' );
check( ! t_card( $ev ) && 'denied' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ) && array() === $GLOBALS['executed'] && $before === get_post_meta( $pie, '_elementor_data', true ), 'K7: sin permiso para editar el pie: ni tarjeta ni cambio: ' . t_json( t_of( $ev, 'tool' ) ) );
$ev = t_ask( $NAME, array( 'action' => 'read', 'post_id' => $pie ), '¿qué tiene el pie?' );
check( ! t_card( $ev ) && 'denied' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ), 'K7: sin permiso tampoco lo lee' );
$GLOBALS['user'] = 1;
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'at0m1c0', 'changes' => array( array( 'key' => 'title', 'value' => 'X' ) ) ) );
check( is_wp_error( $r ) || ( is_array( $r ) && empty( $r['ok'] ) ), 'K7: un widget atómico no se cambia aquí' );
$r = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $pie, 'element_id' => 'at0m1c0', 'changes' => array( array( 'key' => 'title', 'value' => 'X' ) ) ) );
check( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'manage-elements' ), 'K7: y dice que se cambia con manage-elements' );

/* ---------------- K8: por el MCP, en una llamada; dato dinámico ---------------- */
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'h1a2b3c', 'changes' => array( array( 'key' => 'link', 'value' => array( 'url' => '/contacto/', 'is_external' => false ) ) ) ) );
$h = k_el( $pie, 'h1a2b3c' )['settings'];
check( is_array( $r ) && ! empty( $r['change_id'] ) && array( 'link' ) === ( $r['dato_dinamico_quitado'] ?? null ) && '/contacto/' === ( $h['link']['url'] ?? '' ) && ! isset( $h['__dynamic__'] ) && '#ffffff' === $h['title_color'], 'K8: por el MCP corre en una llamada, quita el dato dinámico del enlace y deja el color: ' . t_json( $r ) . ' ' . t_json( $h ) );
$card = Digitalisimo_AI_Classic_Content::card( array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'h1a2b3c', 'changes' => array( array( 'key' => 'title', 'value' => 'Síguenos hoy' ) ) ) );
check( is_array( $card ) && false === strpos( $card['text'], 'dato automático' ), 'K8: sin dato dinámico, la tarjeta no lo menciona' );


/* ================= Revisión crítica de 7ce39d1a ================= */
function k_doc( $type, $title, array $elements, $status = 'publish', $post_type = 'page' ) {
	$id = wp_insert_post( array( 'post_type' => $post_type, 'post_status' => $status, 'post_title' => $title, 'post_author' => 1 ) );
	$GLOBALS['meta'][ $id ]['_elementor_edit_mode'] = 'builder';
	if ( $type ) $GLOBALS['meta'][ $id ]['_elementor_template_type'] = $type;
	$GLOBALS['meta'][ $id ]['_elementor_data'] = wp_json_encode( $elements );
	return $id;
}
function k_w( $id, $type, array $settings ) { return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => array() ); }
function k_detail( array $ev ) { return (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' ); }

/* ---------------- K9 (bloqueante): un texto largo no se recorta en silencio ---------------- */
$parrafos = '';
for ( $i = 1; $i <= 150; $i++ ) $parrafos .= '<p>Párrafo ' . $i . ' del aviso de privacidad, con el texto que escribió quien administra el sitio.</p>';
$aviso = k_doc( '', 'Aviso de privacidad', array( k_w( 'tx00001', 'text-editor', array( 'editor' => $parrafos ) ) ) );
$ev    = t_ask( $NAME, array( 'action' => 'read', 'post_id' => $aviso, 'element_id' => 'tx00001' ), '¿qué dice el aviso?' );
$sent  = t_sent();
$row   = is_array( $sent['datos'] ?? null ) ? ( $sent['datos']['editables']['editor'] ?? array() ) : array();
check( is_array( $sent['datos'] ?? null ) && ! empty( $row['recortado'] ), 'K9: read de un texto largo cabe en lo que recibe el modelo y marca la clave como recortada: ' . substr( t_json( $sent ), 0, 300 ) );
$before = get_post_meta( $aviso, '_elementor_data', true );
$ev     = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $aviso, 'element_id' => 'tx00001', 'changes' => array( array( 'key' => 'editor', 'value' => '<p>Párrafo 1 corregido.</p>' ) ) ), 'corrige el primer párrafo' );
check( ! t_card( $ev ) && false !== strpos( k_detail( $ev ), 'find' ) && $before === get_post_meta( $aviso, '_elementor_data', true ), 'K9: no se reemplaza entero un texto que read no pudo entregar completo; pide find/replace: ' . k_detail( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $aviso, 'element_id' => 'tx00001', 'changes' => array( array( 'key' => 'editor', 'find' => 'Párrafo 1 del aviso', 'replace' => 'Párrafo uno del aviso' ) ) ), 'corrige el primer párrafo' );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], '«Párrafo 1 del aviso» por «Párrafo uno del aviso»' ), 'K9: find/replace arma su tarjeta con sólo lo que cambia: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
if ( t_card( $ev ) ) t_yes( $ev );
$ed = json_decode( get_post_meta( $aviso, '_elementor_data', true ), true )[0]['settings']['editor'];
check( 150 === substr_count( $ed, '<p>' ) && false !== strpos( $ed, 'Párrafo uno del aviso' ) && false !== strpos( $ed, 'Párrafo 150 del aviso' ), 'K9: con find/replace quedan los 150 párrafos y cambia sólo el primero' );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $aviso, 'element_id' => 'tx00001', 'changes' => array( array( 'key' => 'editor', 'find' => 'del aviso de privacidad', 'replace' => 'de la política' ) ) ), 'cambia eso' );
check( ! t_card( $ev ) && false !== strpos( k_detail( $ev ), 'veces' ), 'K9: find que aparece varias veces no cambia nada: ' . k_detail( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $aviso, 'element_id' => 'tx00001', 'changes' => array( array( 'key' => 'editor', 'find' => 'no existe este texto', 'replace' => 'x' ) ) ), 'cambia eso' );
check( ! t_card( $ev ) && false !== strpos( k_detail( $ev ), 'No encontré' ), 'K9: find que no aparece no cambia nada: ' . k_detail( $ev ) );

/* ---------------- K10: undo nunca corre como edición de un borrador propio ---------------- */
$bor = k_doc( '', 'Borrador', array( k_w( 'dd00001', 'heading', array( 'title' => 'Borrador' ) ) ), 'draft' );
$GLOBALS['meta'][ $bor ][ Digitalisimo_AI_Assistant_Tools::DRAFT_META ] = 1;
Digitalisimo_AI_Assistant_Tools::stamp( $bor );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'h1a2b3c', 'changes' => array( array( 'key' => 'title', 'value' => 'Confirmado por la persona' ) ) ), 'cambia el título del pie' );
if ( t_card( $ev ) ) t_yes( $ev );
$cidp = end( $GLOBALS['options'][ Digitalisimo_AI_Classic_Content::CHANGES ] )['id'];
$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $cidp, 'post_id' => $bor ), 'ajusta el borrador' );
check( (bool) t_card( $ev ) && 'Confirmado por la persona' === k_el( $pie, 'h1a2b3c' )['settings']['title'], 'K10: un undo con post_id de un borrador propio pide tarjeta y no toca el pie antes de «Sí»: ' . t_json( t_of( $ev, 'tool' ) ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $bor, 'element_id' => 'dd00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Borrador nuevo' ) ) ), 'ajusta el borrador' );
check( ! t_card( $ev ) && 'Borrador nuevo' === json_decode( get_post_meta( $bor, '_elementor_data', true ), true )[0]['settings']['title'], 'K10: el borrador propio sí se ajusta sin tarjeta: ' . t_json( t_of( $ev, 'tool' ) ) );

/* ---------------- K11: formularios, claves y lo que guarda el deshacer ---------------- */
$contacto = k_doc( '', 'Contacto', array( k_w( 'fm00001', 'form', array( 'form_name' => 'Contacto', 'email_to' => 'ventas@negocio.test', 'mailchimp_api_key' => 'clave-secreta', 'redirect_to' => '/gracias/' ) ), k_w( 'hh00001', 'heading', array( 'title' => 'Escríbenos', '_css_classes' => 'mi-clase' ) ) ) );
$ev   = t_ask( $NAME, array( 'action' => 'read', 'post_id' => $contacto ), '¿qué tiene contacto?' );
$data = t_sent()['datos'] ?? array();
check( array( 'hh00001' ) === array_column( $data['widgets'] ?? array(), 'element_id' ) && false === strpos( t_json( $data ), 'clave-secreta' ), 'K11: el formulario no se lista (sólo widgets de contenido visible): ' . t_json( $data ) );
$ev = t_ask( $NAME, array( 'action' => 'read', 'post_id' => $contacto, 'element_id' => 'fm00001' ), '¿y el formulario?' );
check( false === strpos( t_json( t_sent() ), 'clave-secreta' ) && false === strpos( t_json( t_sent() ), 'ventas@negocio.test' ), 'K11: read del formulario no muestra su correo ni su clave: ' . t_json( t_sent() ) );
$now = get_post_meta( $contacto, '_elementor_data', true );
foreach ( array( array( 'fm00001', 'email_to', 'otro@x.test' ), array( 'fm00001', 'mailchimp_api_key', 'x' ), array( 'fm00001', 'redirect_to', 'https://otro.test/' ), array( 'hh00001', '_css_classes', 'x' ), array( 'hh00001', 'header_size', 'h1' ) ) as $bad ) {
	$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $contacto, 'element_id' => $bad[0], 'changes' => array( array( 'key' => $bad[1], 'value' => $bad[2] ) ) ), 'cambia eso' );
	check( ! t_card( $ev ) && $now === get_post_meta( $contacto, '_elementor_data', true ), 'K11: ' . $bad[1] . ' no se cambia: ' . k_detail( $ev ) );
}
$entry = end( $GLOBALS['options'][ Digitalisimo_AI_Classic_Content::CHANGES ] );
check( false === strpos( t_json( $GLOBALS['options'][ Digitalisimo_AI_Classic_Content::CHANGES ] ), '#ff0000' ) && false === strpos( t_json( $entry ), 'Facebook' ), 'K11: la copia para deshacer guarda sólo lo que cambió, no los demás ajustes del widget: ' . substr( t_json( $entry ), 0, 400 ) );
$specs = array();
foreach ( Digitalisimo_AI_Classic_Content::FIELDS as $keys ) $specs = array_merge( $specs, $keys );
$blocked = array_values( array_filter( array_unique( $specs ), function ( $k ) { return preg_match( Digitalisimo_AI_Classic_Content::SECRET, $k ); } ) );
check( ! $blocked, 'K11: ninguna clave de contenido de la lista blanca parece secreto (description, alert_description…): ' . t_json( $blocked ) );
$bad_names = array( 'email_to', 'email_to_cc', 'email_to_bcc', 'email_from', 'email_reply_to', 'redirect_to', 'webhooks', 'mailchimp_api_key', 'paypal_email', 'facebook_sdk', '_css_classes', '_element_id', '_attributes', 'custom_css', 'html', 'shortcode', 'submit_actions', 'recaptcha_secret_key', 'api_token' );
$passing = array_values( array_filter( $bad_names, function ( $k ) { return ! preg_match( Digitalisimo_AI_Classic_Content::SECRET, $k ); } ) );
check( ! $passing, 'K11: los nombres de secretos y destinos de datos se niegan aunque un filtro los agregue: ' . t_json( $passing ) );

/* ---------------- K12: lo que la limpieza quitaría no pasa en silencio; & sin &amp; ---------------- */
$mapa = k_doc( '', 'Ubicación', array( k_w( 'mp00001', 'text-editor', array( 'editor' => '<p>Visítanos</p><iframe src="https://maps.example.test/embed"></iframe><p>Fin</p>' ) ), k_w( 'ht00001', 'heading', array( 'title' => 'Ventas' ) ) ) );
$now  = get_post_meta( $mapa, '_elementor_data', true );
$ev   = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $mapa, 'element_id' => 'mp00001', 'changes' => array( array( 'key' => 'editor', 'value' => '<p>Visítanos hoy</p><iframe src="https://maps.example.test/embed"></iframe><p>Fin</p>' ) ) ), 'cambia el texto' );
check( ! t_card( $ev ) && $now === get_post_meta( $mapa, '_elementor_data', true ) && false !== strpos( k_detail( $ev ), 'editor' ), 'K12: reemplazar entero un texto con un mapa (iframe) no lo pierde en silencio: ' . k_detail( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $mapa, 'element_id' => 'mp00001', 'changes' => array( array( 'key' => 'editor', 'find' => 'Visítanos', 'replace' => 'Visítanos hoy' ) ) ), 'cambia el texto' );
check( ! t_card( $ev ) && $now === get_post_meta( $mapa, '_elementor_data', true ) && false !== strpos( k_detail( $ev ), 'editor' ), 'K12: tampoco con find/replace: lo que se guarda es siempre lo limpio, y el mapa se perdería; se manda al editor: ' . k_detail( $ev ) );
$now = get_post_meta( $mapa, '_elementor_data', true );
foreach ( array( array( 'Fin', 'Fin<script>alert(1)</script>' ), array( '<p>Fin', '<p onclick="alert(1)">Fin' ) ) as $bad ) {
	$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $mapa, 'element_id' => 'mp00001', 'changes' => array( array( 'key' => 'editor', 'find' => $bad[0], 'replace' => $bad[1] ) ) ), 'cambia' );
	check( ! t_card( $ev ) && $now === get_post_meta( $mapa, '_elementor_data', true ), 'K12: find/replace que mete código no pasa: ' . k_detail( $ev ) );
}
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $mapa, 'element_id' => 'ht00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Ventas & Servicios' ) ) ) );
check( is_array( $r ) && 'Ventas &amp; Servicios' === json_decode( get_post_meta( $mapa, '_elementor_data', true ), true )[1]['settings']['title'], 'K12: un & se acepta y se guarda como lo deja wp_kses_post (&amp;, que se ve «&»): ' . get_post_meta( $mapa, '_elementor_data', true ) );
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $mapa, 'element_id' => 'ht00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola <img src=x onerror=alert(1)>' ) ) ) );
check( is_wp_error( $r ) || empty( $r['ok'] ), 'K12: un texto que la limpieza cambiaría (onerror) se rechaza, no se guarda limpio en silencio' );

$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $mapa, 'element_id' => 'ht00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Escribe a <ana@tienda.test>' ) ) ), 'cambia' );
check( ! t_card( $ev ) && false === strpos( k_detail( $ev ), 'código' ) && false !== strpos( k_detail( $ev ), 'sin esos signos: «Escribe a ana@tienda.test»' ), 'K12: un correo entre «<» y «>» no es código, y se dice cómo sí: ' . k_detail( $ev ) );

/* ---------------- K13: candado y relectura después de los avisos ---------------- */
$doble = k_doc( '', 'Doble', array( k_w( 'd100001', 'heading', array( 'title' => 'Uno' ) ), k_w( 'd200002', 'heading', array( 'title' => 'Dos' ) ) ) );
$GLOBALS['k_otro'] = $doble;
add_action( 'elementor/document/before_save', function ( $doc ) {
	if ( empty( $GLOBALS['k_otro'] ) || (int) $doc->id !== (int) $GLOBALS['k_otro'] ) return;
	$GLOBALS['k_otro'] = 0;
	// Otro guardado llega justo mientras tanto y cambia el otro título.
	$d = json_decode( get_post_meta( $doc->id, '_elementor_data', true ), true );
	$d[1]['settings']['title'] = 'Dos (de otra persona)';
	update_post_meta( $doc->id, '_elementor_data', wp_slash( wp_json_encode( $d ) ) );
} );
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $doble, 'element_id' => 'd100001', 'changes' => array( array( 'key' => 'title', 'value' => 'Uno nuevo' ) ) ) );
$d = json_decode( get_post_meta( $doble, '_elementor_data', true ), true );
check( is_array( $r ) && 'Uno nuevo' === $d[0]['settings']['title'] && 'Dos (de otra persona)' === $d[1]['settings']['title'], 'K13: relee el diseño después de los avisos y no pisa el cambio que llegó mientras tanto: ' . t_json( $d ) );
$GLOBALS['wpdb']->rows[ Digitalisimo_AI_Assistant_Guard::PREFIX . 'cc_' . $doble ] = 'otro|' . ( time() + 60 );
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $doble, 'element_id' => 'd100001', 'changes' => array( array( 'key' => 'title', 'value' => 'Otro' ) ) ) );
check( ( is_wp_error( $r ) || empty( $r['ok'] ) ) && 'Uno nuevo' === json_decode( get_post_meta( $doble, '_elementor_data', true ), true )[0]['settings']['title'], 'K13: con otro cambio en curso en ese documento (candado) no escribe' );
check( 'otro|' === substr( $GLOBALS['wpdb']->rows[ Digitalisimo_AI_Assistant_Guard::PREFIX . 'cc_' . $doble ] ?? '', 0, 5 ), 'K13: el candado de otro proceso no se suelta al terminar' );
unset( $GLOBALS['wpdb']->rows[ Digitalisimo_AI_Assistant_Guard::PREFIX . 'cc_' . $doble ] );
$keep = k_doc( '', 'Formato', array( k_w( 'f100001', 'heading', array( 'title' => 'Hola' ) ) ) );
$GLOBALS['meta'][ $keep ]['_elementor_data'] = '[{"id":"f100001","elType":"widget","widgetType":"heading","settings":{"title":"Hola"},"elements":[]},{"id":"q100001","elType":"widget","widgetType":"complemento-apagado","settings":{"vacio":{},"n":1.0,"grande":12345678901234567890,"u":"ñ\/—","lista":{"0":"a","1":"b"}},"elements":[],"styles":{}}]';
wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $keep, 'element_id' => 'f100001', 'changes' => array( array( 'key' => 'title', 'value' => 'Adiós' ) ) ) );
check( false !== strpos( get_post_meta( $keep, '_elementor_data', true ), ',{"id":"q100001","elType":"widget","widgetType":"complemento-apagado","settings":{"vacio":{},"n":1.0,"grande":12345678901234567890,"u":"ñ\/—","lista":{"0":"a","1":"b"}},"elements":[],"styles":{}}]' ), 'K13: los demás elementos quedan byte por byte (objetos vacíos, 1.0, enteros grandes, escapes): ' . get_post_meta( $keep, '_elementor_data', true ) );

/* ---------------- K14: pestaña de diseño o avanzada, cerrado si no se sabe ---------------- */
\Elementor\Core\Frontend\Performance::$optimize = true;
$now = get_post_meta( $contacto, '_elementor_data', true );
$r1  = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $contacto, 'element_id' => 'hh00001', 'changes' => array( array( 'key' => '_css_classes', 'value' => 'x' ) ) ) );
$r2  = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $contacto, 'element_id' => 'hh00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola' ) ) ) );
check( is_wp_error( $r1 ) && is_wp_error( $r2 ), 'K14: con los controles sin pestaña (optimización del frente) no cambia nada, ni una clase avanzada ni un título' );
\Elementor\Core\Frontend\Performance::$optimize = false;

/* ---------------- K15: menores ---------------- */
$secc = k_doc( 'section', 'Banda de aviso', array( k_w( 'sb00001', 'heading', array( 'title' => 'Aviso' ) ) ), 'publish', 'elementor_library' );
$GLOBALS['meta'][ $secc ]['_elementor_conditions'] = array( 'include/general' );
$card = Digitalisimo_AI_Classic_Content::card( array( 'post_id' => $secc, 'element_id' => 'sb00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Aviso nuevo' ) ) ) );
check( is_array( $card ) && false !== strpos( $card['text'], 'todo tu sitio' ), 'K15: una sección con condiciones del constructor de temas avisa que se ve en todo el sitio: ' . t_json( $card ) );
$flot = k_doc( 'floating-buttons', 'Botón de WhatsApp', array( k_w( 'fb00001', 'button', array( 'text' => 'Escríbenos' ) ) ), 'publish', 'e-floating-buttons' );
$card = Digitalisimo_AI_Classic_Content::card( array( 'post_id' => $flot, 'element_id' => 'fb00001', 'changes' => array( array( 'key' => 'text', 'value' => 'Chatea' ) ) ) );
check( is_array( $card ) && false !== strpos( $card['text'], 'todo tu sitio' ), 'K15: los botones flotantes avisan que se ven en todo el sitio: ' . t_json( $card ) );
$foto = k_doc( '', 'Galería', array( k_w( 'im00001', 'image', array( 'image' => array( 'url' => 'https://ejemplo.test/a.png', 'id' => '' ), 'caption' => 'Pie oculto' ) ) ) );
$data = Digitalisimo_AI_Classic_Content::execute( array( 'action' => 'read', 'post_id' => $foto, 'element_id' => 'im00001' ) );
$r    = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $foto, 'element_id' => 'im00001', 'changes' => array( array( 'key' => 'caption', 'value' => 'Otro' ) ) ) );
check( is_array( $data ) && ! isset( $data['editables']['caption'] ) && is_wp_error( $r ), 'K15: un control oculto por su condición (el pie de foto sin «pie personalizado») ni se lista ni se cambia: ' . t_json( $data ) );
$GLOBALS['meta'][ $mapa ]['_edit_lock'] = time() . ':1';
$card = Digitalisimo_AI_Classic_Content::card( array( 'post_id' => $mapa, 'element_id' => 'ht00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Ventas y más' ) ) ) );
check( is_array( $card ) && false !== strpos( $card['text'], 'Actualizar' ), 'K15: si la misma persona tiene el editor abierto, la tarjeta avisa que su «Actualizar» lo pisaría: ' . t_json( $card ) );
unset( $GLOBALS['meta'][ $mapa ]['_edit_lock'] );
$r   = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $mapa, 'element_id' => 'ht00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Ventas al mayoreo' ) ) ) );
$GLOBALS['posts'][ $mapa ]->post_status = 'trash';
$r2  = Digitalisimo_AI_Classic_Content::undo_plan( array( 'change_id' => $r['change_id'] ?? '' ) );
check( is_wp_error( $r2 ), 'K15: no deshace en un documento que está en la papelera' );
$GLOBALS['posts'][ $mapa ]->post_status = 'publish';

/* ================= Segunda revisión crítica (989edaf3) ================= */
/* ---------------- K16 (bloqueante): nunca se guarda lo que mandó el modelo sin limpiar ---------------- */
$xss = k_doc( '', 'Página pública', array(
	k_w( 'xh00001', 'heading', array( 'title' => 'Título' ) ),
	k_w( 'xt00001', 'text-editor', array( 'editor' => '<p>hola mundo</p>' ) ),
	k_w( 'xb00001', 'button', array( 'text' => 'Botón' ) ),
	k_w( 'xl00001', 'icon-list', array( 'icon_list' => array( array( '_id' => 'x1', 'text' => 'Uno' ) ) ) ),
) );
$now = get_post_meta( $xss, '_elementor_data', true );
$bad = array( '<img src=x onerror=alert(1) <b>x</b>', '<script src=//evil.test/x.js <u>z</u>', '<iframe src=//evil.test/x <b>z</b>', '<a href="javascript:alert(4)" <b>clic</b></a>' );
foreach ( array( array( 'xh00001', 'title' ), array( 'xt00001', 'editor' ), array( 'xb00001', 'text' ), array( 'xl00001', 'icon_list[0].text' ) ) as $w ) {
	foreach ( $bad as $b ) {
		$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $xss, 'element_id' => $w[0], 'changes' => array( array( 'key' => $w[1], 'value' => 'Hola ' . $b ) ) ) );
		check( ( is_wp_error( $r ) || empty( $r['ok'] ) ) && $now === get_post_meta( $xss, '_elementor_data', true ), 'K16: ' . $w[1] . ' con «' . $b . '» (etiqueta mal cerrada) se rechaza y no se guarda: ' . get_post_meta( $xss, '_elementor_data', true ) );
	}
}
$p = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $xss, 'element_id' => 'xt00001', 'changes' => array( array( 'key' => 'editor', 'find' => 'mundo', 'replace' => 'mundo <img src=x onerror=alert(1) <b>x</b>' ) ) ) );
check( is_wp_error( $p ), 'K16: find/replace se revisa sobre el texto final completo: una etiqueta mal cerrada no pasa' );
$p = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $xss, 'element_id' => 'xh00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola <img src=x onerror=alert(1)>' ) ) ) );
check( is_wp_error( $p ) && false !== strpos( $p->get_error_message(), 'Hola <img>' ), 'K16: el rechazo dice cómo sí quedaría (la salida de wp_kses_post): ' . ( is_wp_error( $p ) ? $p->get_error_message() : '' ) );

/* ---------------- K17: el saneador del diseño del constructor (sin HTML libre) ---------------- */
$elementor_meta = function ( $value ) {
	if ( current_user_can( 'unfiltered_html' ) ) return $value;
	$deep = function ( $v ) use ( &$deep ) { return is_array( $v ) ? array_map( $deep, $v ) : ( is_string( $v ) ? wp_kses_post( $v ) : $v ); };
	$data = json_decode( $value, true );
	return is_array( $data ) ? wp_json_encode( $deep( $data ) ) : wp_kses_post( $value );
};
add_filter( 'sanitize_post_meta__elementor_data_for_page', $elementor_meta );
$otro = k_doc( '', 'Contacto con mapa', array( k_w( 'kh00001', 'heading', array( 'title' => 'Título' ) ), k_w( 'km00001', 'text-editor', array( 'editor' => '<p>Mapa</p><iframe src="https://maps.example.test/embed"></iframe>' ) ) ) );
$now  = get_post_meta( $otro, '_elementor_data', true );
$p    = wp_get_ability( $TOOL )->check_permissions( array( 'action' => 'update', 'post_id' => $otro, 'element_id' => 'kh00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola' ) ) ) );
$r    = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $otro, 'element_id' => 'kh00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola' ) ) ) );
check( ( is_wp_error( $r ) || empty( $r['ok'] ) ) && $now === get_post_meta( $otro, '_elementor_data', true ), 'K17: sin HTML libre, guardar quitaría el mapa de OTRO widget: no se guarda nada: ' . get_post_meta( $otro, '_elementor_data', true ) );
$msg = is_wp_error( $p ) ? $p->get_error_message() : ( is_wp_error( $r ) ? $r->get_error_message() : '' );
check( false !== strpos( $msg, 'administrador' ), 'K17: y se explica (que lo haga un administrador o en el editor): ' . $msg );
$limpio = k_doc( '', 'Sin código', array( k_w( 'kh00002', 'heading', array( 'title' => 'Título' ) ) ) );
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $limpio, 'element_id' => 'kh00002', 'changes' => array( array( 'key' => 'title', 'value' => 'Ventas & Servicios 3 < 5' ) ) ) );
$r = is_wp_error( $r ) ? wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $limpio, 'element_id' => 'kh00002', 'changes' => array( array( 'key' => 'title', 'value' => 'Ventas & Servicios' ) ) ) ) : $r;
check( is_array( $r ) && ! empty( $r['ok'] ), 'K17: con el saneador, un & no da un falso «No pude confirmar que se guardó»: ' . t_json( is_wp_error( $r ) ? $r->get_error_message() : $r ) );
$GLOBALS['hooks']['sanitize_post_meta__elementor_data_for_page'] = array();

/* ---------------- K18: claves canónicas ---------------- */
$largo = str_repeat( 'Texto largo del elemento de la lista. ', 120 );
$lista = k_doc( '', 'Lista larga', array( k_w( 'll00001', 'icon-list', array( 'icon_list' => array( array( '_id' => 'l0', 'text' => $largo ) ) ) ) ) );
foreach ( array( 'icon_list[00].text', ' icon_list[0].text ', 'icon_list[ 0 ].text' ) as $k ) {
	$p = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $lista, 'element_id' => 'll00001', 'changes' => array( array( 'key' => $k, 'value' => 'Corto' ) ) ) );
	check( is_wp_error( $p ) && false !== strpos( $p->get_error_message(), 'find' ), 'K18: «' . $k . '» es la misma clave recortada: no se reemplaza entera' );
}

/* ---------------- K19: menores ---------------- */
// Listas sin _id (o con _id repetido): por su posición, comprobando el valor de antes; no se inventa un _id.
$sinid = k_doc( '', 'Lista sin id', array( k_w( 'si00001', 'icon-list', array( 'icon_list' => array( array( 'text' => 'Uno' ), array( 'text' => 'Dos' ) ) ) ), k_w( 'di00001', 'icon-list', array( 'icon_list' => array( array( '_id' => 'aaa', 'text' => 'A' ), array( '_id' => 'aaa', 'text' => 'B' ) ) ) ) ) );
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $sinid, 'element_id' => 'si00001', 'changes' => array( array( 'key' => 'icon_list[1].text', 'value' => 'Dos nuevo' ) ) ) );
$d = json_decode( get_post_meta( $sinid, '_elementor_data', true ), true );
check( is_array( $r ) && array( array( 'text' => 'Uno' ), array( 'text' => 'Dos nuevo' ) ) === $d[0]['settings']['icon_list'], 'K19: una lista sin _id se cambia por posición, sin inventarle un _id: ' . t_json( is_wp_error( $r ) ? $r->get_error_message() : $d[0] ) );
$u = wp_get_ability( $TOOL )->execute( array( 'action' => 'undo', 'change_id' => is_array( $r ) ? $r['change_id'] : '' ) );
$d = json_decode( get_post_meta( $sinid, '_elementor_data', true ), true );
check( is_array( $u ) && 'Dos' === $d[0]['settings']['icon_list'][1]['text'], 'K19: y se deshace' );
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $sinid, 'element_id' => 'di00001', 'changes' => array( array( 'key' => 'icon_list[1].text', 'value' => 'B nuevo' ) ) ) );
$d = json_decode( get_post_meta( $sinid, '_elementor_data', true ), true );
check( is_array( $r ) && 'A' === $d[1]['settings']['icon_list'][0]['text'] && 'B nuevo' === $d[1]['settings']['icon_list'][1]['text'], 'K19: con un _id repetido cambia el elemento pedido y no el otro: ' . t_json( is_wp_error( $r ) ? $r->get_error_message() : $d[1] ) );
// Un objeto de los ajustes de otro widget con el mismo id no confunde al guardar.
$anid = k_doc( '', 'Anidado', array( k_w( 'o1', 'complemento-apagado', array( 'copia' => array( 'id' => 'hh1', 'settings' => array( 'title' => 'falso' ) ) ) ), k_w( 'hh1', 'heading', array( 'title' => 'Real' ) ) ) );
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $anid, 'element_id' => 'hh1', 'changes' => array( array( 'key' => 'title', 'value' => 'Real nuevo' ) ) ) );
$d = json_decode( get_post_meta( $anid, '_elementor_data', true ), true );
check( is_array( $r ) && 'Real nuevo' === $d[1]['settings']['title'] && 'falso' === $d[0]['settings']['copia']['settings']['title'], 'K19: sólo cuenta el elemento, no un objeto con el mismo id dentro de los ajustes de otro: ' . t_json( is_wp_error( $r ) ? $r->get_error_message() : $d ) );
// Rechazado por un cambio que llegó mientras tanto: no queda registro para deshacer.
$carr = k_doc( '', 'Carrera', array( k_w( 'cr00001', 'heading', array( 'title' => 'Uno' ) ) ) );
$antes = count( (array) get_option( Digitalisimo_AI_Classic_Content::CHANGES, array() ) );
$hook  = function () use ( $carr ) { $d = json_decode( get_post_meta( $carr, '_elementor_data', true ), true ); $d[0]['settings']['title'] = 'De otra persona'; update_post_meta( $carr, '_elementor_data', wp_slash( wp_json_encode( $d ) ) ); };
add_action( 'elementor/document/before_save', $hook );
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $carr, 'element_id' => 'cr00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Mío' ) ) ) );
$GLOBALS['hooks']['elementor/document/before_save'] = array();
check( is_wp_error( $r ) && $antes === count( (array) get_option( Digitalisimo_AI_Classic_Content::CHANGES, array() ) ), 'K19: rechazado porque alguien cambió eso mismo mientras tanto, no queda registro para deshacer' );
// Un complemento que falla después de guardar: se dice que se guardó.
add_action( 'elementor/db/before_save', function () { throw new RuntimeException( 'falla del complemento' ); } );
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $carr, 'element_id' => 'cr00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Mío' ) ) ) );
$GLOBALS['hooks']['elementor/db/before_save'] = array();
check( is_array( $r ) && ! empty( $r['ok'] ) && false !== strpos( (string) ( $r['aviso'] ?? '' ), 'se guardó' ) && false !== strpos( (string) ( $r['aviso'] ?? '' ), 'falla del complemento' ), 'K19: si un complemento falla después de guardar, responde que se guardó y qué falló: ' . t_json( $r instanceof WP_Error ? $r->get_error_message() : $r ) );
// find y value juntos; coincidencias solapadas.
$p = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $carr, 'element_id' => 'cr00001', 'changes' => array( array( 'key' => 'title', 'value' => 'X', 'find' => 'Mío', 'replace' => 'Tuyo' ) ) ) );
check( is_wp_error( $p ), 'K19: find y value juntos se rechazan' );
$solap = k_doc( '', 'Solapado', array( k_w( 'so00001', 'heading', array( 'title' => 'aaa' ) ) ) );
$p = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $solap, 'element_id' => 'so00001', 'changes' => array( array( 'key' => 'title', 'find' => 'aa', 'replace' => 'b' ) ) ) );
check( is_wp_error( $p ) && false !== strpos( $p->get_error_message(), 'veces' ), 'K19: «aa» en «aaa» son dos coincidencias (solapadas): ambiguo' );
// read cabe entero en lo que recibe el modelo, contando nombres y filas, y sigue con `desde`.
$items = array();
for ( $i = 0; $i < 160; $i++ ) $items[] = array( '_id' => 'm' . $i, 'text' => 'Elemento número ' . $i . ' de la lista con acentos: café, niño, acción', 'link' => array( 'url' => 'https://ejemplo.test/categoria/subcategoria/' . $i, 'is_external' => '', 'nofollow' => '' ) );
$mucho = k_doc( '', 'Muchos', array( k_w( 'mu00001', 'icon-list', array( 'icon_list' => $items ) ) ) );
t_ask( $NAME, array( 'action' => 'read', 'post_id' => $mucho, 'element_id' => 'mu00001' ), '¿qué tiene?' );
$sent = t_sent();
$rows = is_array( $sent['datos'] ?? null ) ? (array) ( $sent['datos']['editables'] ?? array() ) : array();
check( $rows && is_array( $sent['datos'] ) && false !== strpos( (string) ( $sent['datos']['nota'] ?? '' ), 'desde' ), 'K19: read de 320 claves no se pasa del tope del Asistente: muestra las que caben y dice cómo seguir: ' . substr( t_json( $sent ), 0, 300 ) );
$next = Digitalisimo_AI_Classic_Content::execute( array( 'action' => 'read', 'post_id' => $mucho, 'element_id' => 'mu00001', 'desde' => count( $rows ) ) );
check( is_array( $next ) && $next['editables'] && ! array_intersect_key( $next['editables'], $rows ), 'K19: con desde siguen las claves que faltaban' );
// En «Ver detalles» la clave se ve.
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $carr, 'element_id' => 'cr00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Otro' ) ) ), 'cambia' );
$msg = t_card( $ev ) ? t_yes( $ev ) : array();
check( false !== strpos( (string) ( $msg['summary'] ?? '' ), '"key":"title"' ), 'K19: en «Ver detalles» la propiedad key se ve (es el nombre del ajuste, no una clave secreta): ' . t_json( $msg ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $carr, 'element_id' => 'cr00001', 'changes' => array( array( 'key' => 'sk-ant-api03-AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA', 'value' => 'x' ) ) ), 'cambia' );
check( false === strpos( t_json( $ev ), 'AAAAAAAAAAAAAAAAAAAAAAAA' ), 'K19: una key con forma de clave de API sí se oculta' );

/* ================= Tercera revisión crítica (8dc68d06) ================= */
/* ---------------- K20: sin HTML libre, enlace o imagen con & se deshacen ---------------- */
add_filter( 'sanitize_post_meta__elementor_data_for_page', $elementor_meta );
$wa = k_doc( '', 'WhatsApp', array( k_w( 'wb00001', 'button', array( 'text' => 'Escríbenos', 'link' => array( 'url' => 'https://a.test/', 'is_external' => '', 'nofollow' => '' ) ) ), k_w( 'wi00001', 'image', array( 'image' => array( 'url' => 'https://a.test/a.png', 'id' => '' ) ) ) ) );
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $wa, 'element_id' => 'wb00001', 'changes' => array( array( 'key' => 'link', 'value' => 'https://wa.test/send?phone=52&text=Hola' ) ) ) );
$u = is_array( $r ) ? wp_get_ability( $TOOL )->execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ) : null;
$d = json_decode( get_post_meta( $wa, '_elementor_data', true ), true );
check( is_array( $u ) && 'https://a.test/' === $d[0]['settings']['link']['url'], 'K20: sin HTML libre, un enlace con & (que el saneador deja &amp;) se deshace: ' . t_json( $u instanceof WP_Error ? $u->get_error_message() : $u ) );
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $wa, 'element_id' => 'wi00001', 'changes' => array( array( 'key' => 'image', 'value' => array( 'url' => 'https://cdn.test/img.php?w=600&h=400' ) ) ) ) );
$u = is_array( $r ) ? wp_get_ability( $TOOL )->execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ) : null;
$d = json_decode( get_post_meta( $wa, '_elementor_data', true ), true );
check( is_array( $u ) && 'https://a.test/a.png' === $d[1]['settings']['image']['url'], 'K20: y una imagen con & también: ' . t_json( $u instanceof WP_Error ? $u->get_error_message() : $u ) );
$GLOBALS['hooks']['sanitize_post_meta__elementor_data_for_page'] = array();

/* ---------------- K21: normalizaciones inocuas del saneador ---------------- */
// Como el saneador real con kses: estilo sin «;» final, <br/> → <br />, comillas simples → dobles, > en el texto → &gt;.
$normaliza = function ( $value ) {
	if ( current_user_can( 'unfiltered_html' ) ) return $value;
	$deep = function ( $v ) use ( &$deep ) {
		if ( is_array( $v ) ) return array_map( $deep, $v );
		if ( ! is_string( $v ) ) return $v;
		$v = str_replace( array( 'text-align: center;', '<br/>', ' > ' ), array( 'text-align: center', '<br />', ' &gt; ' ), $v );
		$v = (string) preg_replace( "/href='([^']*)'/", 'href="$1"', $v );
		return (string) preg_replace( '#<iframe[^>]*>.*?</iframe>#s', '', $v );
	};
	$data = json_decode( $value, true );
	return is_array( $data ) ? wp_json_encode( $deep( $data ) ) : $value;
};
add_filter( 'sanitize_post_meta__elementor_data_for_page', $normaliza );
foreach ( array(
	'centrado'   => '<p style="text-align: center;">Hola</p>',
	'br'         => '<p>Uno<br/>Dos</p>',
	'comillas'   => "<p><a href='https://a.test'>x</a></p>",
) as $caso => $html ) {
	$pg = k_doc( '', 'Normaliza ' . $caso, array( k_w( 'nz00001', 'heading', array( 'title' => 'Título', 'n' => 1.0 ) ), k_w( 'nz00002', 'text-editor', array( 'editor' => $html, 'z' => 2.0 ) ) ) );
	$r  = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $pg, 'element_id' => 'nz00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola' ) ) ) );
	check( is_array( $r ) && ! empty( $r['ok'] ), 'K21: lo que el saneador sólo normaliza en otro widget (' . $caso . ') no frena el cambio: ' . t_json( $r instanceof WP_Error ? $r->get_error_message() : $r ) );
}
$pg = k_doc( '', 'Mapa y texto', array( k_w( 'nz00003', 'heading', array( 'title' => 'Título' ) ), k_w( 'nz00004', 'text-editor', array( 'editor' => '<p>Mapa</p><iframe src="https://maps.example.test/embed"></iframe>' ) ) ) );
$p = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $pg, 'element_id' => 'nz00003', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola' ) ) ) );
check( is_wp_error( $p ) && false !== strpos( $p->get_error_message(), 'quitaría código' ) && false !== strpos( $p->get_error_message(), 'iframe' ), 'K21: si de verdad se quitaría una etiqueta, se dice cuál: ' . ( is_wp_error( $p ) ? $p->get_error_message() : 'PASÓ' ) );
$GLOBALS['hooks']['sanitize_post_meta__elementor_data_for_page'] = array();

/* ---------------- K22: deshacer en una lista sin _id comprueba el elemento entero ---------------- */
$sid = k_doc( '', 'Lista sin id 2', array( k_w( 'sd00001', 'icon-list', array( 'icon_list' => array( array( 'text' => 'Uno', 'link' => array( 'url' => '/uno/' ) ), array( 'text' => 'Dos', 'link' => array( 'url' => '/dos/' ) ) ) ) ) ) );
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $sid, 'element_id' => 'sd00001', 'changes' => array( array( 'key' => 'icon_list[1].text', 'value' => 'Igual' ) ) ) );
// Alguien reordena la lista y el elemento que queda en esa posición tiene, por casualidad, el mismo texto.
$d = json_decode( get_post_meta( $sid, '_elementor_data', true ), true );
$d[0]['settings']['icon_list'] = array( array( 'text' => 'Uno', 'link' => array( 'url' => '/uno/' ) ), array( 'text' => 'Igual', 'link' => array( 'url' => '/otro/' ) ), array( 'text' => 'Igual', 'link' => array( 'url' => '/dos/' ) ) );
update_post_meta( $sid, '_elementor_data', wp_slash( wp_json_encode( $d ) ) );
$u = wp_get_ability( $TOOL )->execute( array( 'action' => 'undo', 'change_id' => is_array( $r ) ? $r['change_id'] : '' ) );
check( is_wp_error( $u ) && 'Igual' === json_decode( get_post_meta( $sid, '_elementor_data', true ), true )[0]['settings']['icon_list'][1]['text'], 'K22: no deshace sobre otro elemento que quedó en esa posición' );

/* ---------------- K23: la excepción de «key» es sólo para esta herramienta ---------------- */
check( false !== strpos( Digitalisimo_AI_Assistant_Tools::summary( array( 'changes' => array( array( 'key' => 'title', 'value' => 'x' ) ) ), 300 ), Digitalisimo_AI_Assistant_Tools::MASK ), 'K23: en otra herramienta, una key junto a value se sigue ocultando' );
check( false !== strpos( Digitalisimo_AI_Assistant_Tools::summary( array( 'changes' => array( array( 'key' => 'title', 'value' => 'x' ) ) ), 300, $TOOL ), '"key":"title"' ), 'K23: en contenido clásico se ve' );
$vals = Digitalisimo_AI_Assistant_Tools::card_values( array( 'changes' => array( array( 'key' => 'title', 'value' => 'x' ) ) ) );
check( 'title' !== ( $vals['changes'][0]['key'] ?? '' ), 'K23: y en «Ver detalles» de otra herramienta también se oculta' );

/* ---------------- K24: tarjeta con el dominio; desde fuera de rango; direcciones sin esquema ---------------- */
$largo_host = 'https://' . str_repeat( 'parte.', 25 ) . 'evil.test/' . str_repeat( 'ruta/', 40 ) . 'fin';
$card = Digitalisimo_AI_Classic_Content::card( array( 'post_id' => $wa, 'element_id' => 'wb00001', 'changes' => array( array( 'key' => 'link', 'value' => $largo_host ) ) ) );
check( is_array( $card ) && false !== strpos( $card['text'], str_repeat( 'parte.', 25 ) . 'evil.test' ), 'K24: la tarjeta muestra el dominio entero del enlace (recorta la ruta): ' . t_json( $card ) );
$card = Digitalisimo_AI_Classic_Content::card( array( 'post_id' => $wa, 'element_id' => 'wi00001', 'changes' => array( array( 'key' => 'image', 'value' => array( 'url' => 'https://cdn.evil.test/fotos/oferta.png' ) ) ) ) );
check( is_array( $card ) && false !== strpos( $card['text'], 'cdn.evil.test' ), 'K24: y el dominio de una imagen de fuera: ' . t_json( $card ) );
$r = Digitalisimo_AI_Classic_Content::execute( array( 'action' => 'read', 'post_id' => $wa, 'element_id' => 'wb00001', 'desde' => 99 ) );
check( is_array( $r ) && false !== strpos( (string) ( $r['nota'] ?? '' ), 'No hay más' ), 'K24: desde fuera de rango lo dice: ' . t_json( $r ) );
foreach ( array( 'contacto', 'foto.png', 'www.ejemplo.test' ) as $u ) {
	$p = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $wa, 'element_id' => 'wb00001', 'changes' => array( array( 'key' => 'link', 'value' => $u ) ) ) );
	check( is_wp_error( $p ) && false !== strpos( $p->get_error_message(), 'https://' ), 'K24: «' . $u . '» sin esquema no se guarda como http://' . $u . ': ' . ( is_wp_error( $p ) ? $p->get_error_message() : t_json( $p['changes'][0]['after'] ) ) );
}

/* ================= Cuarta revisión crítica (ffed50e3) ================= */
/* ---------------- K25: lo que el saneador escapa en otros widgets no es «igual» ---------------- */
// Como el saneador real: kses en cada texto (el stub deja «<» suelto como &lt;); además «>» suelto → &gt; y & → &amp;.
$escapa = function ( $value ) {
	if ( current_user_can( 'unfiltered_html' ) ) return $value;
	$deep = function ( $v ) use ( &$deep ) {
		if ( is_array( $v ) ) return array_map( $deep, $v );
		if ( ! is_string( $v ) ) return $v;
		$v = wp_kses_post( $v );
		return (string) preg_replace( '/(?<![a-z0-9"\'\/])>/i', '&gt;', $v );
	};
	$data = json_decode( $value, true );
	return is_array( $data ) ? wp_json_encode( $deep( $data ) ) : $value;
};
add_filter( 'sanitize_post_meta__elementor_data_for_page', $escapa );
foreach ( array(
	'CSS con «>»'            => array( 'nx00002', 'heading', array( 'title' => 'Otro', 'custom_css' => 'selector > a { color: red }' ) ),
	'CSS con & en una url'   => array( 'nx00002', 'heading', array( 'title' => 'Otro', 'custom_css' => 'selector a:hover { background: url(https://a.test/i.php?w=1&h=2) }' ) ),
	'código corto'           => array( 'nx00002', 'shortcode', array( 'shortcode' => '[tabla filtro="precio > 100" orden="a&b"]' ) ),
	'etiqueta mal cerrada'   => array( 'nx00002', 'text-editor', array( 'editor' => '<p>a</p><img src="https://a.test/a.png" <p>b</p>' ) ),
	'«>» en un texto'        => array( 'nx00002', 'text-editor', array( 'editor' => '<p>Inicio > Servicios</p>' ) ),
) as $caso => $w ) {
	$pg  = k_doc( '', 'Escapa ' . $caso, array( k_w( 'nx00001', 'heading', array( 'title' => 'Título' ) ), k_w( $w[0], $w[1], $w[2] ) ) );
	$now = get_post_meta( $pg, '_elementor_data', true );
	$r   = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $pg, 'element_id' => 'nx00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola' ) ) ) );
	check( is_wp_error( $r ) && $now === get_post_meta( $pg, '_elementor_data', true ), 'K25: sin HTML libre, si el saneador escaparía lo de otro widget (' . $caso . '), no se guarda nada: ' . get_post_meta( $pg, '_elementor_data', true ) );
}
// Lo que sí es igual sigue pasando: un & en el texto de otro título (Tom & Jerry → Tom &amp; Jerry).
$pg = k_doc( '', 'Escapa texto', array( k_w( 'nx00001', 'heading', array( 'title' => 'Título' ) ), k_w( 'nx00002', 'heading', array( 'title' => 'Tom & Jerry' ) ) ) );
$r  = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $pg, 'element_id' => 'nx00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola' ) ) ) );
check( is_array( $r ) && ! empty( $r['ok'] ), 'K25: un & en el texto de otro widget (que queda &amp;) no frena el cambio' );

/* ================= Quinta revisión crítica (IA Tools 1.0.108) ================= */
/* ---------------- K26: lo de fuera de `settings` y las claves de código o de dirección se comparan exactas ---------------- */
foreach ( array(
	'styles fuera de settings con & en una url' => array( 'heading', array( 'title' => 'Otro' ), array( 'styles' => array( 's-1' => array( 'fondo' => 'url(https://a.test/i.php?w=1&h=2)' ) ) ) ),
	'styles fuera de settings con «>»'          => array( 'heading', array( 'title' => 'Otro' ), array( 'styles' => array( 's-1' => array( 'label' => 'a > b' ) ) ) ),
	'propiedad propia del elemento con «<»'     => array( 'heading', array( 'title' => 'Otro' ), array( 'nota' => 'x < y' ) ),
	'customCss con & en una url'                => array( 'heading', array( 'title' => 'Otro', 'customCss' => 'a:hover { background: url(https://a.test/i.php?w=1&h=2) }' ) ),
	'mis_estilos con & en una url'              => array( 'heading', array( 'title' => 'Otro', 'mis_estilos' => '.x { background: url(https://a.test/i.php?w=1&h=2) }' ) ),
	'custom_js con &&'                          => array( 'heading', array( 'title' => 'Otro', 'custom_js' => 'if (a && b) { run(); }' ) ),
	'webhooks con &'                            => array( 'form', array( 'form_name' => 'Contacto', 'webhooks' => 'https://hooks.test/c?a=1&b=2' ) ),
	'redirect_to con &'                         => array( 'form', array( 'form_name' => 'Contacto', 'redirect_to' => 'https://a.test/gracias?x=1&y=2' ) ),
	'email_subject con &'                       => array( 'form', array( 'form_name' => 'Contacto', 'email_subject' => 'Ventas & Servicios' ) ),
	'youtube_url con &'                         => array( 'video', array( 'youtube_url' => 'https://www.youtube.com/watch?v=abc&t=30' ) ),
	'imagen de fondo (CSS) con &'               => array( 'container', array( 'background_image' => array( 'url' => 'https://a.test/f.php?w=1&h=2', 'id' => 5 ) ) ),
	'imagen de fondo con is_external y &'       => array( 'container', array( 'background_image' => array( 'url' => 'https://a.test/f.php?w=1&h=2', 'id' => 5, 'is_external' => '' ) ) ),
	'enlace de fondo (clave _link) con &'       => array( 'container', array( 'background_link' => array( 'url' => 'https://a.test/f.php?w=1&h=2', 'nofollow' => '' ) ) ),
	'dato dinámico con &'                       => array( 'heading', array( 'title' => 'Otro', '__dynamic__' => array( 'link' => '[elementor-tag id="x" name="a&b"]' ) ) ),
) as $caso => $w ) {
	$otro = k_w( 'ny00002', $w[0], $w[1] );
	foreach ( $w[2] ?? array() as $k => $v ) $otro[ $k ] = $v;
	$pg  = k_doc( '', 'Exacto ' . $caso, array( k_w( 'ny00001', 'heading', array( 'title' => 'Título' ) ), $otro ) );
	$now = get_post_meta( $pg, '_elementor_data', true );
	$r   = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $pg, 'element_id' => 'ny00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola' ) ) ) );
	check( is_wp_error( $r ) && $now === get_post_meta( $pg, '_elementor_data', true ), 'K26: sin HTML libre, si el saneador cambiaría lo de otro widget (' . $caso . '), no se guarda nada: ' . get_post_meta( $pg, '_elementor_data', true ) );
}
// Una página típica sigue pasando (el «style» lo quita el kses simulado: va en el Playground): texto con <br/>, &nbsp; y &, títulos con &, botón de WhatsApp (& en el enlace),
// imagen con & en su url, formulario, video, mapa, acordeón con un enlace, lista de íconos con un enlace con &.
$tipica = array(
	array(
		'id'       => 'tc00001',
		'elType'   => 'container',
		'settings' => array( 'content_width' => 'boxed', 'background_background' => 'classic', 'background_image' => array( 'url' => 'https://a.test/wp-content/uploads/fondo.jpg', 'id' => 5, 'size' => '' ), 'padding' => array( 'unit' => 'px', 'top' => '40', 'isLinked' => false ) ),
		'elements' => array(
			k_w( 'tp00001', 'heading', array( 'title' => 'Título', 'header_size' => 'h2', 'typography_font_size' => array( 'unit' => 'px', 'size' => 32, 'sizes' => array() ) ) ),
			k_w( 'tp00002', 'text-editor', array( 'editor' => '<p class="centro">Hola<br/>Uno&nbsp;de&nbsp;hoy &amp; mañana & siempre</p><ul><li>Uno</li></ul>' ) ),
			k_w( 'tp00003', 'heading', array( 'title' => 'Preguntas & Respuestas', '_css_classes' => 'a b', 'custom_css' => "selector .t {\n  color: #c00;\n}" ) ),
			k_w( 'tp00004', 'button', array( 'text' => 'Escríbenos', 'link' => array( 'url' => 'https://api.whatsapp.com/send?phone=528441234567&text=Hola', 'is_external' => 'on', 'nofollow' => '', 'custom_attributes' => '' ) ) ),
			k_w( 'tp00005', 'image', array( 'image' => array( 'url' => 'https://cdn.test/img.php?w=600&h=400', 'id' => 12, 'alt' => 'Equipo & clientes', 'source' => 'library' ), 'caption' => 'Nuestro equipo & amigos' ) ),
			k_w( 'tp00006', 'form', array( 'form_name' => 'Contacto', 'email_to' => 'ventas@negocio.test', 'email_subject' => 'Nuevo mensaje de "Contacto"', 'email_content' => '[all-fields]', 'success_message' => 'Gracias & hasta pronto.', 'form_fields' => array( array( '_id' => 'name', 'field_type' => 'text', 'field_label' => 'Nombre', 'placeholder' => 'Tu nombre' ) ) ) ),
			k_w( 'tp00007', 'video', array( 'video_type' => 'youtube', 'youtube_url' => 'https://www.youtube.com/watch?v=XHOmBV4js_E' ) ),
			k_w( 'tp00008', 'google_maps', array( 'address' => 'Blvd. Independencia 1300, Torreón', 'zoom' => array( 'unit' => 'px', 'size' => 14, 'sizes' => array() ) ) ),
			k_w( 'tp00009', 'accordion', array( 'tabs' => array( array( '_id' => 'aaa1111', 'tab_title' => '¿Cuánto & cómo?', 'tab_content' => '<p>Desde $1,500.</p><p><a href="https://a.test/precios?a=1&b=2" target="_blank" rel="noopener">Ver precios</a></p>' ) ) ) ),
			k_w( 'tp00010', 'icon-list', array( 'icon_list' => array( array( '_id' => 'ccc3333', 'text' => 'Lun–Vie & sáb', 'selected_icon' => array( 'value' => 'fas fa-clock', 'library' => 'fa-solid' ), 'link' => array( 'url' => 'https://wa.me/528441234567?text=Hola&src=web' ) ) ) ) ),
		),
		'isInner'  => false,
	),
);
$pg = k_doc( '', 'Página típica', $tipica );
$r  = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $pg, 'element_id' => 'tp00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola' ) ) ) );
check( is_array( $r ) && ! empty( $r['ok'] ), 'K26: en una página típica (enlaces, imagen y textos con &, <br/>, formulario, video, mapa, acordeón, lista) cambiar el título sigue pasando: ' . t_json( $r instanceof WP_Error ? $r->get_error_message() : $r ) );
$u = is_array( $r ) ? wp_get_ability( $TOOL )->execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ) : null;
check( is_array( $u ) && 'Título' === json_decode( get_post_meta( $pg, '_elementor_data', true ), true )[0]['elements'][0]['settings']['title'], 'K26: y se deshace: ' . t_json( $u instanceof WP_Error ? $u->get_error_message() : $u ) );
// WordPress 7.2 devuelve los atributos por orden alfabético: un enlace en otra pestaña o una foto normales se guardan, limpios.
$enlace = '<p>Mira el <a href="https://a.test/catalogo" target="_blank" class="b" rel="noopener">catálogo</a></p>';
$r      = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $pg, 'element_id' => 'tp00002', 'changes' => array( array( 'key' => 'editor', 'value' => $enlace ) ) ) );
check( is_array( $r ) && ! empty( $r['ok'] ) && wp_kses_post( $enlace ) === json_decode( get_post_meta( $pg, '_elementor_data', true ), true )[0]['elements'][1]['settings']['editor'], 'K27: un texto con un enlace en otra pestaña se guarda: ' . t_json( $r instanceof WP_Error ? $r->get_error_message() : $r ) );
$ya = get_post_meta( $pg, '_elementor_data', true );
$r  = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $pg, 'element_id' => 'tp00002', 'changes' => array( array( 'key' => 'editor', 'value' => '<p><a href="/x" onclick="a()" class="b">v</a></p>' ) ) ) );
check( is_wp_error( $r ) && $ya === get_post_meta( $pg, '_elementor_data', true ), 'K27: con un onclick se sigue rechazando y no se guarda nada' );
$GLOBALS['hooks']['sanitize_post_meta__elementor_data_for_page'] = array();

/* ---------------- K-G: el widget global, con sus dos nombres (2026-12-22) ---------------- */
// Conversación real: una página con el widget global propio de DIGITALÍSIMO Elements (`digitalisimo-global`); la
// herramienta sólo conocía `global`, así que respondió «no es de los que se cambian aquí» sin decir dónde.
$GLOBALS['user'] = 1;
$plantilla = k_doc( 'widget', 'Aviso que se repite', array( k_w( 'gl00001', 'heading', array( 'title' => 'Atendemos todos los días' ) ) ), 'publish', 'elementor_library' );
$portada   = k_doc( '', 'Portada con globales', array(
	array( 'id' => 'gg00001', 'elType' => 'widget', 'widgetType' => 'global', 'templateID' => $plantilla, 'settings' => array(), 'elements' => array() ),
	array( 'id' => 'gg00002', 'elType' => 'widget', 'widgetType' => 'digitalisimo-global', 'templateID' => $plantilla, 'settings' => array(), 'elements' => array() ),
	k_w( 'tt00001', 'heading', array( 'title' => 'Bienvenida' ) ),
) );
foreach ( array( 'gg00001' => 'global', 'gg00002' => 'digitalisimo-global' ) as $gid => $gtype ) {
	$r = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $portada, 'element_id' => $gid, 'changes' => array( array( 'key' => 'title', 'value' => 'Otro' ) ) ) );
	check( is_wp_error( $r ) && false !== strpos( $r->get_error_code(), 'global_widget' ) && false !== strpos( $r->get_error_message(), 'post_id ' . $plantilla ) && false !== strpos( $r->get_error_message(), 'todas las páginas' ), 'K-G: «' . $gtype . '» se reconoce como widget global y dice su plantilla: ' . ( is_wp_error( $r ) ? $r->get_error_code() . ' · ' . $r->get_error_message() : t_json( $r ) ) );
}
$r    = wp_get_ability( $TOOL )->execute( array( 'action' => 'read', 'post_id' => $portada ) );
$rows = array();
foreach ( is_array( $r ) ? (array) ( $r['widgets'] ?? array() ) : array() as $row ) $rows[ $row['element_id'] ] = $row;
check( 3 === count( $rows ) && $plantilla === ( $rows['gg00001']['plantilla_post_id'] ?? 0 ) && $plantilla === ( $rows['gg00002']['plantilla_post_id'] ?? 0 ) && 'widget global' === ( $rows['gg00002']['widget'] ?? '' ), 'K-G: la lista de la página nombra los dos widgets globales con su plantilla: ' . t_json( $r ) );
check( 'heading' === ( $rows['tt00001']['widget'] ?? '' ) && ! isset( $rows['tt00001']['plantilla_post_id'] ), 'K-G: y los demás widgets, como antes' );
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'read', 'post_id' => $plantilla ) );
check( is_array( $r ) && 'gl00001' === ( $r['widgets'][0]['element_id'] ?? '' ), 'K-G: en su plantilla, el contenido sí se lee (y se cambia) con esta herramienta: ' . t_json( $r ) );

/* ---------------- K15: con cambios del constructor sin publicar en esa página ---------------- */
// Las herramientas del constructor dejan lo suyo en el autoguardado; ésta escribe en la página. Al publicar aquéllos, lo de
// ésta se regresaba en silencio.
class K_DB extends Fake_DB {
	public $auto = array();
	public function esc_like( $t ) { return $t; }
	public function get_col( $q ) { return false !== strpos( $q[0], 'a.post_author = %d' ) ? $this->auto : array(); }
}
$k_was = $GLOBALS['wpdb'];
$GLOBALS['wpdb'] = new K_DB();
$k_doc = k_doc( '', 'Con pendientes', array( k_w( 'p100001', 'heading', array( 'title' => 'Uno' ) ) ) );
$k_in  = array( 'action' => 'update', 'post_id' => $k_doc, 'element_id' => 'p100001', 'changes' => array( array( 'key' => 'title', 'value' => 'Dos' ) ) );
$GLOBALS['wpdb']->auto = array( 99001 );
$GLOBALS['meta'][99001]['_elementor_data'] = str_replace( 'Uno', 'Pendiente', get_post_meta( $k_doc, '_elementor_data', true ) );
$k_raw = get_post_meta( $k_doc, '_elementor_data', true );
$r     = wp_get_ability( $TOOL )->execute( $k_in );
check( is_wp_error( $r ) && 409 === $r->get_error_data()['status'] && false !== strpos( $r->get_error_message(), 'page-widgets' ) && $k_raw === get_post_meta( $k_doc, '_elementor_data', true ), 'K15: no escribe en la página, dice por qué (también por el MCP) y con cuál sí: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( $r ) ) );
$GLOBALS['meta'][99001]['_elementor_data'] = $k_raw;
$r     = wp_get_ability( $TOOL )->execute( $k_in );
check( is_array( $r ) && ! empty( $r['ok'] ), 'K15: un autoguardado igual a la página no estorba' );
$GLOBALS['meta'][99001]['_elementor_data'] = str_replace( 'Uno', 'Pendiente', $k_raw );
$z     = Digitalisimo_AI_Classic_Content::execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
check( is_wp_error( $z ) && false !== strpos( get_post_meta( $k_doc, '_elementor_data', true ), 'Dos' ), 'K15: ni deshace encima de lo pendiente' );
$GLOBALS['wpdb'] = $k_was;

/* ---------------- K16: un código corto en un texto ---------------- */
require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-widget-schema.php';
foreach ( array( 'Hola [efecto a="1"]' => true, 'Vacuna [COVID-19] y [Ver más]' => false ) as $k_text => $k_ticks ) {
	$k_in['changes'] = array( array( 'key' => 'title', 'value' => $k_text ) );
	$k_card          = Digitalisimo_AI_Classic_Content::card( $k_in );
	check( $k_card && $k_ticks === ! empty( $k_card['ack'] ) && ( $k_ticks ? 'destructive' : 'write' ) === Digitalisimo_AI_Classic_Content::kind_filter( 'write', $TOOL, $k_in ), 'K16: «' . $k_text . '»: casilla ' . ( $k_ticks ? 'sí' : 'no' ) . ', con la misma regla que page-widgets: ' . t_json( $k_card ) );
}

/* ---------------- KP: un texto que dejaría alta y sin cierre una ventana encendida ---------------- */
$k_bar = array( 'width' => array( 'size' => 100, 'unit' => 'vw' ), 'vertical_position' => 'bottom', 'horizontal_position' => 'center', 'close_button' => '', 'overlay' => '' );
$k_px  = array( 'typography_typography' => 'custom', 'typography_font_size' => array( 'size' => 16, 'unit' => 'px' ) );
$k_win = k_doc( 'popup', 'Aviso bajo', array( k_w( 'pp00001', 'heading', array( 'title' => 'Envío gratis' ) + $k_px ) ), 'publish', 'elementor_library' );
$GLOBALS['meta'][ $k_win ]['_elementor_page_settings'] = $k_bar;
$k_in  = array( 'action' => 'update', 'post_id' => $k_win, 'element_id' => 'pp00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Envío gratis hoy' ) ) );
$r     = Digitalisimo_AI_Classic_Content::execute( $k_in );
check( is_array( $r ) && ! empty( $r['ok'] ), 'KP: un texto corto en una barra encendida, sí: ' . t_json( $r ) );
$k_raw = get_post_meta( $k_win, '_elementor_data', true );
$k_in['changes'][0]['value'] = trim( str_repeat( 'Mucho texto ', 60 ) );
$r     = Digitalisimo_AI_Classic_Content::execute( $k_in );
check( is_wp_error( $r ) && 409 === $r->get_error_data()['status'] && false !== strpos( $r->get_error_message(), 'sin cómo cerrarla' ) && $k_raw === get_post_meta( $k_win, '_elementor_data', true ), 'KP: uno que la llenaría, no, y no escribe: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( $r ) ) );
get_post( $k_win )->post_status = 'draft';
check( ! is_wp_error( Digitalisimo_AI_Classic_Content::execute( $k_in ) ), 'KP: apagada, sí' );

// Deshacer pasa por el mismo freno; y lo que no se sabe medir se pregunta (casilla; por el MCP, segundo paso).
$k_big  = Digitalisimo_AI_Classic_Content::execute( array( 'changes' => array( array( 'key' => 'title', 'value' => 'Corto' ) ) ) + $k_in );
get_post( $k_win )->post_status = 'publish';
$k_raw  = get_post_meta( $k_win, '_elementor_data', true );
$r      = Digitalisimo_AI_Classic_Content::execute( array( 'action' => 'undo', 'change_id' => $k_big['change_id'] ?? '' ) );
check( is_wp_error( $r ) && 409 === $r->get_error_data()['status'] && false !== strpos( $r->get_error_message(), 'sin cómo cerrarla' ) && $k_raw === get_post_meta( $k_win, '_elementor_data', true ), 'KP: deshacer hacia el texto que la llenaba, encendida, no: ' . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( $r ) ) );
check( class_exists( 'Digitalisimo_AI_Assistant_Tools' ) && Digitalisimo_AI_Assistant_Tools::not_applied( $r ), 'KP: y el chat dice que no se aplicó nada, no «pudo haberse aplicado»: ' . ( is_wp_error( $r ) ? $r->get_error_code() : '' ) );
$k_win2 = k_doc( 'popup', 'Con fondo', array( k_w( 'pp00002', 'heading', array( 'title' => 'Promo' ) + $k_px ) ), 'publish', 'elementor_library' );
$GLOBALS['meta'][ $k_win2 ]['_elementor_page_settings'] = array( 'close_button' => '', 'overlay' => 'yes' );
$k_ask  = function ( $text ) use ( $k_win2 ) { return array( 'action' => 'update', 'post_id' => $k_win2, 'element_id' => 'pp00002', 'changes' => array( array( 'key' => 'title', 'value' => $text ) ) ); };
$k_card = Digitalisimo_AI_Classic_Content::card( $k_ask( 'Promo de hoy' ) );
check( $k_card && empty( $k_card['ack'] ) && false === strpos( $k_card['text'], 'No pude saber' ), 'KP: un texto corto en una que se quita tocando fuera, sin preguntar: ' . t_json( $k_card ) );
$k_mid  = trim( str_repeat( 'Mucho texto ', 80 ) );
$k_card = Digitalisimo_AI_Classic_Content::card( $k_ask( $k_mid ) );
check( ! empty( $k_card['ack'] ) && false !== strpos( $k_card['text'], 'No pude saber cuánto ocupa la ventana «Con fondo» en un celular' ) && ! preg_match( '/digitalisimo-ia|[{}]/', $k_card['text'] ), 'KP: uno que quizá llene un celular chico lleva casilla: ' . t_json( $k_card ) );
$k_raw  = get_post_meta( $k_win2, '_elementor_data', true );
$r      = wp_get_ability( $TOOL )->execute( $k_ask( $k_mid ) );
check( true === ( $r['needs_confirmation'] ?? null ) && $k_raw === get_post_meta( $k_win2, '_elementor_data', true ), 'KP: y por el MCP, segundo paso sin escribir: ' . t_json( $r ) );
$r      = wp_get_ability( $TOOL )->execute( $k_ask( $k_mid ) + array( 'confirm_code' => $r['confirm_code'] ?? '' ) );
check( is_array( $r ) && ! empty( $r['ok'] ), 'KP: con el código se cambia: ' . t_json( $r ) );
$r      = Digitalisimo_AI_Classic_Content::execute( $k_ask( 'Otra vez corta' ) );
$k_card = Digitalisimo_AI_Classic_Content::card_filter( null, $TOOL, array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' ) );
check( $k_card && empty( $k_card['ack'] ), 'KP: deshacer hacia el largo que ya estaba encendido, sin volver a preguntar: ' . t_json( $k_card ) );
$GLOBALS['meta'][ $k_win2 ]['_elementor_page_settings']['width'] = array( 'unit' => 'vw', 'size' => 100 );
$k_card = Digitalisimo_AI_Classic_Content::card_filter( null, $TOOL, array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' ) );
check( ! empty( $k_card['ack'] ) && false !== strpos( $k_card['text'], 'No pude saber' ), 'KP: si después la hicieron más ancha, ya no vuelve a lo mismo: pregunta: ' . t_json( $k_card ) );
// Ni si lo que cambió es lo que no se sabe medir: otra pieza, su CSS o la plantilla que lleva (falla con ebf46820).
if ( ! function_exists( 'get_post_status' ) ) { function get_post_status( $id ) { return $GLOBALS['posts'][ (int) $id ]->post_status ?? false; } }
$k_html = function ( $px ) { return k_w( 'pp00003', 'html', array( 'html' => '<div style="height:' . $px . 'px">Aviso</div>' ) ); };
$k_tpl  = k_doc( 'section', 'Lo de adentro', array( $k_html( 50 ) ), 'publish', 'elementor_library' );
$k_link = k_w( 'pp00004', 'template', array( 'template_id' => (string) $k_tpl ) );
$k_dark = array( 'close_button' => '', 'overlay' => 'yes' );
foreach ( array(
	'un HTML de 50 a 1500 px'     => array( array( $k_html( 50 ) ), array(), function ( $id ) use ( $k_html ) { $tree = json_decode( $GLOBALS['meta'][ $id ]['_elementor_data'], true ); $tree[1] = $k_html( 1500 ); $GLOBALS['meta'][ $id ]['_elementor_data'] = json_encode( $tree ); } ),
	'su CSS, de un color a 100vh' => array( array( $k_html( 50 ) ), array( 'custom_css' => 'selector{color:red}' ), function ( $id ) { $GLOBALS['meta'][ $id ]['_elementor_page_settings']['custom_css'] = 'selector .dialog-message{height:100vh}'; } ),
	'la plantilla que lleva'      => array( array( $k_link ), array(), function () use ( $k_tpl, $k_html ) { $GLOBALS['meta'][ $k_tpl ]['_elementor_data'] = json_encode( array( $k_html( 1500 ) ) ); } ),
) as $k_what => $k_case ) {
	$k_id = k_doc( 'popup', 'Ya en duda', array_merge( array( k_w( 'pp00005', 'heading', array( 'title' => $k_mid ) + $k_px ) ), $k_case[0] ), 'publish', 'elementor_library' );
	$GLOBALS['meta'][ $k_id ]['_elementor_page_settings'] = $k_case[1] + $k_dark;
	$r      = Digitalisimo_AI_Classic_Content::execute( array( 'action' => 'update', 'post_id' => $k_id, 'element_id' => 'pp00005', 'changes' => array( array( 'key' => 'title', 'value' => 'Corto' ) ) ) );
	$k_back = array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' );
	$k_card = Digitalisimo_AI_Classic_Content::card_filter( null, $TOOL, $k_back );
	check( $k_card && empty( $k_card['ack'] ), "KP: $k_what: sin más cambios, deshacer no pregunta: " . t_json( $r ) . t_json( $k_card ) );
	$k_case[2]( $k_id );
	$k_raw  = get_post_meta( $k_id, '_elementor_data', true );
	$k_card = Digitalisimo_AI_Classic_Content::card_filter( null, $TOOL, $k_back );
	check( ! empty( $k_card['ack'] ) && false !== strpos( $k_card['text'], 'No pude saber' ), "KP: $k_what: si cambió entre tanto, regresar el texto largo pregunta: " . t_json( $k_card ) );
	$r      = wp_get_ability( $TOOL )->execute( $k_back );
	check( true === ( $r['needs_confirmation'] ?? null ) && $k_raw === get_post_meta( $k_id, '_elementor_data', true ), "KP: $k_what: y por el MCP, segundo paso sin escribir: " . t_json( $r ) );
}

echo "OK: $checks comprobaciones\n";
