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
 *   K4  una clave que no existe, una de diseño o un elemento de la lista que no existe: ni tarjeta ni cambio;
 *   K5  javascript: (también disfrazado con mayúsculas, espacios o entidades) no pasa; un <script> en un texto se quita;
 *   K6  deshacer deja el widget como estaba; no deshace si alguien lo cambió después;
 *   K7  sin permiso para editar ese documento: ni tarjeta ni cambio; un widget atómico se manda a manage-elements;
 *   K8  por el MCP (sin chat) corre en una llamada y devuelve su change_id; una clave con dato dinámico queda fija y se
 *       dice.
 * Falla con el código de main cd2e31e1 (IA Tools 1.0.106): la herramienta no existe. Uso: php tests/ia-assistant-contenido-clasico.php
 */
$tool = 'classic-content';
require __DIR__ . '/ia-assistant-agent/cambios.php';
require __DIR__ . '/ia-assistant-agent/elementor-clasico.php';

if ( ! function_exists( 'delete_post_meta' ) ) {
	function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; }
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
check( '' !== $cid && $orig[0]['elements'][1]['settings'] === $GLOBALS['options'][ Digitalisimo_AI_Classic_Content::CHANGES ][0]['before'], 'K3: guarda los ajustes de antes del widget para deshacer' );

/* ---------------- K4: claves que no existen ---------------- */
$now = get_post_meta( $pie, '_elementor_data', true );
foreach ( array(
	array( 'titulo_inventado', 'Hola', 'no tiene la clave' ),
	array( 'icon_color', '#000000', 'diseño' ),
	array( 'icon_list[0].selected_icon', 'fas fa-x', 'no es un texto' ),
	array( 'icon_list[5].text', 'Hola', 'no tiene el elemento' ),
	array( 'view', 'traditional', 'no es un texto' ),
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
check( ! is_wp_error( $plan ) && 'Síguenosalert(1) <b>ya</b>' === $plan['after']['title'], 'K5: un <script> en un texto se quita (wp_kses_post): ' . t_json( is_wp_error( $plan ) ? $plan->get_error_message() : $plan['after'] ) );

/* ---------------- K6: deshacer ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $cid ), 'deshaz lo del pie' );
$card = t_card( $ev );
check( $card && 'Voy a dejar el pie de página «Pie principal» como estaba antes de ese cambio.' === $card['text'], 'K6: la tarjeta de deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
t_yes( $ev );
check( k_json( $orig ) === get_post_meta( $pie, '_elementor_data', true ), 'K6: el pie quedó como estaba' );
$ev = t_ask( $NAME, $in, 'otra vez' );
t_yes( $ev );
$d = k_tree( $pie );
$d[0]['elements'][1]['settings']['icon_list'][1]['text'] = 'Escríbenos'; // Alguien lo cambió en el editor.
update_post_meta( $pie, '_elementor_data', wp_slash( wp_json_encode( $d ) ) );
$ev = t_ask( $NAME, array( 'action' => 'undo' ), 'deshaz' );
check( ! t_card( $ev ) && false !== strpos( (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), 'alguien cambió' ), 'K6: no deshace si alguien cambió el widget después: ' . t_json( t_of( $ev, 'tool' ) ) );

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

echo "OK: $checks comprobaciones\n";
