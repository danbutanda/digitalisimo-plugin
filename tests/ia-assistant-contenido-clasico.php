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
check( ! t_card( $ev ) && $now === get_post_meta( $mapa, '_elementor_data', true ) && false !== strpos( k_detail( $ev ), 'find' ), 'K12: reemplazar entero un texto con un mapa (iframe) no lo pierde en silencio: ' . k_detail( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $mapa, 'element_id' => 'mp00001', 'changes' => array( array( 'key' => 'editor', 'find' => 'Visítanos', 'replace' => 'Visítanos hoy' ) ) ), 'cambia el texto' );
if ( t_card( $ev ) ) t_yes( $ev );
check( '<p>Visítanos hoy</p><iframe src="https://maps.example.test/embed"></iframe><p>Fin</p>' === json_decode( get_post_meta( $mapa, '_elementor_data', true ), true )[0]['settings']['editor'], 'K12: con find/replace cambia el texto y el mapa sigue' );
$now = get_post_meta( $mapa, '_elementor_data', true );
foreach ( array( array( 'Fin', 'Fin<script>alert(1)</script>' ), array( '<p>Fin', '<p onclick="alert(1)">Fin' ) ) as $bad ) {
	$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $mapa, 'element_id' => 'mp00001', 'changes' => array( array( 'key' => 'editor', 'find' => $bad[0], 'replace' => $bad[1] ) ) ), 'cambia' );
	check( ! t_card( $ev ) && $now === get_post_meta( $mapa, '_elementor_data', true ), 'K12: find/replace que mete código no pasa: ' . k_detail( $ev ) );
}
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $mapa, 'element_id' => 'ht00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Ventas & Servicios' ) ) ) );
check( is_array( $r ) && 'Ventas & Servicios' === json_decode( get_post_meta( $mapa, '_elementor_data', true ), true )[1]['settings']['title'], 'K12: un & en un texto se guarda tal cual, sin &amp;: ' . get_post_meta( $mapa, '_elementor_data', true ) );
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $mapa, 'element_id' => 'ht00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola <img src=x onerror=alert(1)>' ) ) ) );
check( is_wp_error( $r ) || empty( $r['ok'] ), 'K12: un texto que la limpieza cambiaría (onerror) se rechaza, no se guarda limpio en silencio' );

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
$GLOBALS['options'][ 'digitalisimo_ai_cc_lock_' . $doble ] = time() + 60;
$r = wp_get_ability( $TOOL )->execute( array( 'action' => 'update', 'post_id' => $doble, 'element_id' => 'd100001', 'changes' => array( array( 'key' => 'title', 'value' => 'Otro' ) ) ) );
check( ( is_wp_error( $r ) || empty( $r['ok'] ) ) && 'Uno nuevo' === json_decode( get_post_meta( $doble, '_elementor_data', true ), true )[0]['settings']['title'], 'K13: con otro cambio en curso en ese documento (candado) no escribe' );
unset( $GLOBALS['options'][ 'digitalisimo_ai_cc_lock_' . $doble ] );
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

echo "OK: $checks comprobaciones\n";
