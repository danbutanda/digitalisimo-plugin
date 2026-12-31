<?php
/**
 * IA Tools · el Asistente cambia los widgets de las barras laterales y el pie (`digitalisimo-ia/widgets`; pedido del
 * dueño del 2026-12-04). Sin WordPress y con el modelo simulado:
 *   W1  se ofrece al modelo y al MCP, anotada como destructiva (puede quitar), con su guía en la descripción;
 *   W2  list sólo lee: cada área con sus bloques en llano;
 *   W3  agregar un bloque de texto (como bloque, con el editor de bloques de widgets) en su lugar: tarjeta en llano,
 *       nada antes de «Sí»; deshacer lo quita;
 *   W4  agregar HTML simple: sin scripts (wp_kses_post) y con el aviso de código si lo lleva; con el editor clásico, el
 *       widget «HTML personalizado»;
 *   W5  quitar: «cambio importante» sin casilla (se puede deshacer); deshacer lo vuelve a poner con su contenido en su
 *       lugar; mover a otra área;
 *   W6  un texto que coincide con varios bloques: no cambia nada y pide cuál; sin permiso: ni tarjeta ni cambio; no
 *       deshace si alguien cambió el área después; un tema sin áreas lo dice en llano;
 *   W7  (revisión crítica) la tarjeta del bloque HTML dice a dónde llevan sus enlaces; al quitar, la copia para
 *       deshacer se guarda ANTES de escribir.
 * Lo que faltaba de la pantalla de Widgets (mandato del 2026-12-27: una limitación es un defecto), sin crecer el texto
 * fijo de cada petición:
 *   W8  options (sólo lee) dice qué se puede agregar en este sitio (también los widgets registrados) y, con widget, cómo
 *       está uno y qué claves admite, sin enseñar las que guardan una clave; la descripción y el esquema no crecieron;
 *   W9  agregar un widget registrado con sus ajustes, que pasan por el update() del propio widget: la tarjeta dice cómo
 *       queda de verdad; una clave que el widget no tiene se rechaza diciendo las que sí; lo que el widget cambia de lo
 *       pedido se dice;
 *   W10 editar los ajustes de un widget que ya está: tarjeta de la diferencia real; lo igual a lo de hoy no cuenta; un
 *       valor que el widget no acepta se dice; una clave secreta no se toca; si el widget cambiaría al guardarse algo
 *       que no se pidió, no se escribe;
 *   W11 editar el contenido de un bloque: con un texto simple o con el marcado de bloques completo, que debe volver a
 *       salir idéntico y traer sólo bloques de este sitio; sin scripts;
 *   W12 agregar bloques del editor tal cual (kind block), con las mismas comprobaciones;
 *   W13 los inactivos: se listan, se mueve un bloque hacia ellos y de vuelta, con sus ajustes;
 *   W14 deshacer deja el bloque idéntico, o se niega si alguien lo cambió después; lo que no se conoce (claves de la
 *       herramienta, settings donde no va, un tipo que no existe) se rechaza sin escribir;
 *   W15 si WordPress guarda otra cosa, se dice (ya escrito: nunca un «no se hizo»).
 * W1 a W7 fallan con el código de main f1680232 (IA Tools 1.0.93); W8 a W15, con el de 91306381.
 * Uso: php tests/ia-assistant-widgets.php
 */
$tool = 'widgets';
require __DIR__ . '/ia-assistant-agent/cambios.php';

$GLOBALS['users'][1]['caps'][] = 'edit_theme_options';
$GLOBALS['block_widgets']      = true;
function wp_use_widgets_block_editor() { return $GLOBALS['block_widgets']; }
$GLOBALS['wp_registered_sidebars'] = array(
	'sidebar-1' => array( 'name' => 'Barra lateral' ),
	'footer-1'  => array( 'name' => 'Pie de página' ),
);
$GLOBALS['options']['sidebars_widgets'] = array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'search-2', 'text-3' ), 'footer-1' => array( 'block-2' ), 'array_version' => 3 );
$GLOBALS['options']['widget_search']    = array( 2 => array( 'title' => '' ), '_multiwidget' => 1 );
$GLOBALS['options']['widget_text']      = array( 3 => array( 'title' => 'Horario', 'text' => '<p>Lunes a viernes de nueve a seis.</p>', 'filter' => true, 'visual' => true ), '_multiwidget' => 1 );
$GLOBALS['options']['widget_block']     = array( 2 => array( 'content' => "<!-- wp:paragraph -->\n<p>Atendemos en toda la ciudad.</p>\n<!-- /wp:paragraph -->" ), '_multiwidget' => 1 );
Digitalisimo_AI_Assistant_Ability::register();
$NAME = 'digitalisimo-ia-widgets';
function area( $id ) { return $GLOBALS['options']['sidebars_widgets'][ $id ] ?? array(); }

/* Widgets registrados en este sitio: los de WordPress y los de complementos, cada uno con su update(). */
require_once __DIR__ . '/ia-assistant-agent/wp-includes/widgets/falsos.php';
// Un widget de otro complemento que no dice qué ajustes tiene (devuelve lo que le manden).
class Fake_Map extends Fake_Widget { public function update( $new, $old ) { return $new; } }
// Uno que guarda una clave de un servicio.
class Fake_News extends Fake_Widget { public function update( $new, $old ) { return array( 'title' => sanitize_text_field( $new['title'] ?? '' ), 'api_key' => (string) ( $new['api_key'] ?? ( $old['api_key'] ?? '' ) ), 'list' => sanitize_text_field( $new['list'] ?? '' ) ); } }
// Uno que al guardarse pone la fecha de hoy en otro ajuste (un cambio que nadie pidió).
class Fake_Stamp extends Fake_Widget { public function update( $new, $old ) { return array( 'title' => sanitize_text_field( $new['title'] ?? '' ), 'saved' => 'hoy mismo' ); } }
$GLOBALS['wp_widget_factory'] = (object) array( 'widgets' => array(
	'A' => new Fake_Recent( 'recent-posts', 'Entradas recientes' ), 'B' => new Fake_Search( 'search', 'Buscar' ), 'C' => new Fake_Text( 'text', 'Texto' ),
	'G' => new Fake_Html( 'custom_html', 'HTML personalizado' ), 'H' => new Fake_Rss( 'rss', 'RSS' ),
	'D' => new Fake_Map( 'mapa', 'Mapa de la tienda' ), 'E' => new Fake_News( 'boletin', 'Boletín' ), 'F' => new Fake_Stamp( 'sello', 'Sello' ),
) );
/* El editor de bloques en lo que importa aquí: leer el marcado y volver a escribirlo en su forma de siempre. */
class WP_Block_Type_Registry { public static function get_instance() { return new self(); } public function is_registered( $name ) { return in_array( $name, array( 'core/paragraph', 'core/heading', 'core/html', 'core/list', 'core/group', 'core/image' ), true ); } }
function t_block( $name, $attrs, $inner, $void = false ) { return array( 'blockName' => false === strpos( $name, '/' ) ? 'core/' . $name : $name, 'attrs' => $attrs, 'innerHTML' => $inner, 'innerBlocks' => array_values( array_filter( parse_blocks( $inner ), function ( $b ) { return null !== $b['blockName']; } ) ), 'void' => $void ); }
function parse_blocks( $content ) {
	$out = array(); $pos = 0; $len = strlen( $content );
	while ( preg_match( '/<!--\s+wp:([a-z][a-z0-9_\/-]*)\s+(\{.*?\}\s+)?(\/)?-->/s', $content, $m, PREG_OFFSET_CAPTURE, $pos ) ) {
		$start = $m[0][1];
		if ( $start > $pos ) $out[] = array( 'blockName' => null, 'attrs' => array(), 'innerHTML' => substr( $content, $pos, $start - $pos ), 'innerBlocks' => array() );
		$name  = $m[1][0];
		$attrs = isset( $m[2] ) && '' !== trim( (string) $m[2][0] ) ? (array) json_decode( trim( $m[2][0] ), true ) : array();
		$after = $start + strlen( $m[0][0] );
		if ( ! empty( $m[3][0] ) ) { $out[] = t_block( $name, $attrs, '', true ); $pos = $after; continue; }
		$depth = 1; $scan = $after; $close = $len;
		while ( $depth > 0 && preg_match( '/<!--\s+(\/)?wp:' . preg_quote( $name, '/' ) . '\s+(?:\{.*?\}\s+)?(\/)?-->/s', $content, $c, PREG_OFFSET_CAPTURE, $scan ) ) {
			if ( ! empty( $c[1][0] ) ) $depth--; elseif ( empty( $c[2][0] ) ) $depth++;
			$close = $c[0][1]; $scan = $c[0][1] + strlen( $c[0][0] );
		}
		if ( $depth > 0 ) { $close = $len; $scan = $len; } // Sin cierre: lo que sigue es suyo (al escribirlo, WordPress lo cierra).
		$out[] = t_block( $name, $attrs, substr( $content, $after, $close - $after ) );
		$pos   = $scan;
	}
	if ( $pos < $len ) $out[] = array( 'blockName' => null, 'attrs' => array(), 'innerHTML' => substr( $content, $pos ), 'innerBlocks' => array() );
	return $out;
}
function serialize_blocks( $blocks ) {
	$out = '';
	foreach ( $blocks as $b ) {
		if ( null === $b['blockName'] ) { $out .= $b['innerHTML']; continue; }
		$name = preg_replace( '#^core/#', '', $b['blockName'] );
		$head = '<!-- wp:' . $name . ' ' . ( $b['attrs'] ? json_encode( $b['attrs'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . ' ' : '' );
		$out .= ! empty( $b['void'] ) ? $head . '/-->' : $head . '-->' . $b['innerHTML'] . '<!-- /wp:' . $name . ' -->';
	}
	return $out;
}

/* ---------------- W1 ---------------- */
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
check( isset( Digitalisimo_AI_Assistant_Tools::offered( $catalog )['digitalisimo-ia/widgets'] ), 'W1: la herramienta de widgets se le ofrece al modelo' );
$ab = wp_get_ability( 'digitalisimo-ia/widgets' );
check( $ab && true === ( $ab->get_meta()['annotations']['destructive'] ?? null ) && false !== strpos( $ab->get_description(), 'pregunta cuál' ), 'W1: anotada como destructiva, con su guía en la descripción' );
check( in_array( 'digitalisimo-ia/widgets', Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'W1: el MCP del sitio la ofrece' );

/* ---------------- W2 ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'list' ), '¿qué hay en la barra lateral?' );
$data = t_sent();
$bar  = $data['datos']['areas'][0] ?? array();
check( ! t_card( $ev ) && 'Barra lateral' === ( $bar['area'] ?? '' ) && 'buscador' === ( $bar['bloques'][0]['tipo'] ?? '' ) && 'Horario' === ( $bar['bloques'][1]['titulo'] ?? '' ), 'W2: list sin tarjeta, con cada área y sus bloques en llano: ' . t_json( $data ) );
check( 'Atendemos en toda la ciudad.' === ( $data['datos']['areas'][1]['bloques'][0]['texto'] ?? '' ), 'W2: el texto de un bloque, sin marcas' );

/* ---------------- W3: agregar texto ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'add', 'area' => 'barra lateral', 'kind' => 'text', 'title' => 'Envíos', 'content' => 'Enviamos a todo el país.', 'position' => 2 ), 'agrega un aviso de envíos a la barra' );
$card = t_card( $ev );
$cid  = $ev[0]['id'];
check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'W3: agregar va a la tarjeta, sin casilla, con deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Voy a agregar un bloque de texto con el título «Envíos» a «Barra lateral», después de «buscador»: «Enviamos a todo el país.». Se verá enseguida en tu sitio.' === $card['text'] && t_plain( $card['text'] ), 'W3: la tarjeta en llano: ' . ( $card['text'] ?? '' ) );
check( array( 'search-2', 'text-3' ) === area( 'sidebar-1' ), 'W3: antes de «Sí» no cambia nada' );
t_yes( $ev );
check( array( 'search-2', 'block-3', 'text-3' ) === area( 'sidebar-1' ), 'W3: quedó segundo: ' . t_json( area( 'sidebar-1' ) ) );
$block = $GLOBALS['options']['widget_block'][3]['content'] ?? '';
check( false !== strpos( $block, '<!-- wp:heading' ) && false !== strpos( $block, '<p>Enviamos a todo el país.</p>' ), 'W3: como bloque (título y párrafo): ' . $block );
$change = t_sent()['datos']['change_id'] ?? '';
$ev     = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ), 'quítalo', $cid );
$card   = t_card( $ev );
check( $card && 'Voy a quitar el bloque de texto «Envíos», que agregué en ese cambio.' === $card['text'], 'W3: deshacer en llano: ' . ( $card['text'] ?? t_json( t_of( $ev, 'tool' ) ) ) );
t_yes( $ev );
check( array( 'search-2', 'text-3' ) === area( 'sidebar-1' ) && ! isset( $GLOBALS['options']['widget_block'][3] ), 'W3: deshecho, el bloque ya no está' );

/* ---------------- W4: HTML simple ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'add', 'area' => 'pie', 'kind' => 'html', 'content' => '<p>Síguenos en <a href="https://social.test/tienda">redes</a></p><script>alert(1)</script>' ), 'pon el enlace a redes en el pie' );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a agregar un bloque de HTML a «Pie de página», al final: «Síguenos en redes' ), 'W4: HTML en llano: ' . ( $card['text'] ?? '' ) );
check( $card && preg_grep( '/código|otros sitios/', (array) $card['warnings'] ), 'W4: avisa del código o del enlace a otro sitio: ' . t_json( $card['warnings'] ?? array() ) );
t_yes( $ev );
$html = $GLOBALS['options']['widget_block'][3]['content'] ?? '';
check( false !== strpos( $html, '<!-- wp:html -->' ) && false === strpos( $html, '<script' ) && false !== strpos( $html, 'https://social.test/tienda' ), 'W4: guardado como bloque HTML, sin script: ' . $html );
$GLOBALS['block_widgets'] = false;
$ev = t_ask( $NAME, array( 'action' => 'add', 'area' => 'Pie de página', 'kind' => 'html', 'title' => 'Mapa', 'content' => '<p>Calle Uno</p>' ), 'pon el mapa' );
t_yes( $ev );
check( 'custom_html-2' === end( $GLOBALS['options']['sidebars_widgets']['footer-1'] ) && 'Mapa' === ( $GLOBALS['options']['widget_custom_html'][2]['title'] ?? '' ), 'W4: con el editor clásico, el widget «HTML personalizado»: ' . t_json( area( 'footer-1' ) ) );
$GLOBALS['block_widgets'] = true;

/* ---------------- W5: quitar y mover ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'remove', 'widget' => 'horario' ), 'quita el horario' );
$card = t_card( $ev );
$cid  = $ev[0]['id'];
check( $card && 'destructive' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'W5: quitar es un cambio importante, sin casilla (se puede deshacer): ' . t_json( $card ) );
check( $card && 'Voy a quitar el bloque de texto «Horario» de «Barra lateral». Dejará de verse en tu sitio.' === $card['text'], 'W5: en llano: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( array( 'search-2' ) === area( 'sidebar-1' ) && ! isset( $GLOBALS['options']['widget_text'][3] ), 'W5: se quitó' );
$ev   = t_ask( $NAME, array( 'action' => 'undo' ), 'regrésalo', $cid );
$card = t_card( $ev );
check( $card && 'Voy a volver a poner el bloque de texto «Horario» donde estaba.' === $card['text'], 'W5: deshacer en llano: ' . ( $card['text'] ?? t_json( t_of( $ev, 'tool' ) ) ) );
t_yes( $ev );
check( array( 'search-2', 'text-3' ) === area( 'sidebar-1' ) && 'Horario' === ( $GLOBALS['options']['widget_text'][3]['title'] ?? '' ), 'W5: volvió con su contenido, en su lugar' );
$ev   = t_ask( $NAME, array( 'action' => 'move', 'widget' => 'Horario', 'area' => 'Pie de página', 'position' => 1 ), 'pasa el horario al pie, primero' );
$card = t_card( $ev );
check( $card && 'Voy a mover el bloque de texto «Horario» a «Pie de página», al principio.' === $card['text'] && 'write' === $card['kind'], 'W5: mover en llano: ' . ( $card['text'] ?? t_json( t_of( $ev, 'tool' ) ) ) );
t_yes( $ev );
check( array( 'search-2' ) === area( 'sidebar-1' ) && 'text-3' === area( 'footer-1' )[0], 'W5: quedó primero en el pie' );

/* ---------------- W6: ambiguo, permiso, cambiado después, sin áreas ---------------- */
$GLOBALS['options']['widget_text'][4]   = array( 'title' => 'Horario de verano', 'text' => '<p>Diez a dos.</p>' );
$GLOBALS['options']['sidebars_widgets']['sidebar-1'][] = 'text-4';
$GLOBALS['executed'] = array();
$ev     = t_ask( $NAME, array( 'action' => 'remove', 'widget' => 'horar' ), 'quita el horario' );
$detail = (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' );
check( ! t_card( $ev ) && false !== strpos( $detail, 'cuál' ) && false !== strpos( $detail, 'Horario de verano' ), 'W6: un texto que coincide con varios bloques pide cuál: ' . $detail );
$ev = t_ask( $NAME, array( 'action' => 'remove', 'widget' => 'Horario' ), 'quita el horario' );
check( null !== t_card( $ev ), 'W6: con el título exacto, uno solo' );
$GLOBALS['options']['sidebars_widgets']['footer-1'][] = 'search-5'; // Alguien cambió el pie.
$ev = t_ask( $NAME, array( 'action' => 'undo' ), 'deshaz lo último' );
check( ! t_card( $ev ) && false !== strpos( (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), 'alguien cambió' ), 'W6: no deshace si alguien cambió el área después' );
$GLOBALS['user'] = 2;
$GLOBALS['executed'] = array();
$ev = t_ask( $NAME, array( 'action' => 'remove', 'widget' => 'Horario' ), 'quita el horario' );
check( ! t_card( $ev ) && 'denied' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ) && array() === $GLOBALS['executed'], 'W6: sin edit_theme_options, ni tarjeta ni cambio' );
$GLOBALS['user'] = 1;
$GLOBALS['wp_registered_sidebars'] = array();
$ev = t_ask( $NAME, array( 'action' => 'add', 'kind' => 'text', 'content' => 'Hola' ), 'agrega un texto al pie' );
check( ! t_card( $ev ) && false !== strpos( (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), 'constructor de páginas' ), 'W6: un tema sin áreas lo explica en llano: ' . t_json( t_of( $ev, 'tool' ) ) );

/* ---------------- W7: enlaces del HTML a la vista; copia antes de quitar ---------------- */
$GLOBALS['wp_registered_sidebars'] = array( 'sidebar-1' => array( 'name' => 'Barra lateral' ), 'footer-1' => array( 'name' => 'Pie de página' ) );
$ev   = t_ask( $NAME, array( 'action' => 'add', 'area' => 'Barra lateral', 'kind' => 'html', 'content' => '<p>Visita <a href="https://tienda.test/ofertas">nuestras ofertas</a> y <a href="https://otro.test/x">esto</a></p>' ), 'pon el enlace' );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'Se agrega: 2 enlaces («nuestras ofertas» a tienda.test/ofertas y «esto» a otro.test/x).' ), 'W7: la tarjeta del bloque HTML dice a dónde llevan sus enlaces: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
unset( $GLOBALS['autoload'] );
$ev = t_ask( $NAME, array( 'action' => 'remove', 'widget' => 'nuestras ofertas' ), 'quita las ofertas' );
t_yes( $ev );
$order = array_keys( $GLOBALS['autoload'] ?? array() );
$copy  = array_search( Digitalisimo_AI_Widgets::CHANGES, $order, true );
check( false !== $copy && $copy < array_search( 'sidebars_widgets', $order, true ) && $copy < array_search( 'widget_block', $order, true ), 'W7: la copia para deshacer se guardó antes de quitar el bloque: ' . t_json( $order ) );

/* ================= Lo que faltaba de la pantalla de Widgets ================= */
$W      = 'Digitalisimo_AI_Widgets';
$detail = function ( array $ev ) { return (string) ( t_of( $ev, 'tool' )[0]['message']['detail'] ?? '' ); };
$GLOBALS['block_widgets'] = true;
$GLOBALS['options']['sidebars_widgets'] = array( 'wp_inactive_widgets' => array( 'search-7' ), 'sidebar-1' => array( 'recent-posts-2', 'block-9' ), 'footer-1' => array( 'boletin-2', 'sello-2', 'mapa-3' ), 'array_version' => 3 );
$GLOBALS['options']['widget_search']       = array( 7 => array( 'title' => 'Busca aquí' ), '_multiwidget' => 1 );
$GLOBALS['options']['widget_recent-posts'] = array( 2 => array( 'title' => 'Novedades', 'number' => 5, 'show_date' => false ), '_multiwidget' => 1 );
$GLOBALS['options']['widget_block']        = array( 9 => array( 'content' => "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">Horario</h3>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>Lunes a viernes de nueve a seis.</p>\n<!-- /wp:paragraph -->" ), '_multiwidget' => 1 );
$GLOBALS['options']['widget_boletin']      = array( 2 => array( 'title' => 'Boletín', 'api_key' => 'CLAVE-DEL-SERVICIO-0001', 'list' => 'clientes' ), '_multiwidget' => 1 );
$GLOBALS['options']['widget_sello']        = array( 2 => array( 'title' => 'Garantía', 'saved' => 'ayer' ), '_multiwidget' => 1 );
$GLOBALS['options']['widget_mapa']         = array( 3 => array( 'title' => 'Dónde estamos', 'zoom' => 12 ), '_multiwidget' => 1 );
$snap = function () { $o = $GLOBALS['options']; unset( $o[ Digitalisimo_AI_Widgets::CHANGES ] ); return array_intersect_key( $o, array_flip( preg_grep( '/^(sidebars_widgets|widget_)/', array_keys( $o ) ) ) ); };

/* ---------------- W8: options y el presupuesto ---------------- */
$def = $W::definition();
check( strlen( $def['description'] ) <= 597 && strlen( wp_json_encode( Digitalisimo_AI_Confirm::for_chat( $W::NAME, $def['input_schema'], '' )[0] ) ) <= 579, 'W8: la descripción y el esquema no crecieron (' . strlen( $def['description'] ) . ' y ' . strlen( wp_json_encode( $def['input_schema'] ) ) . ' caracteres; antes 597 y 579)' );
check( in_array( 'options', $W::READS, true ) && in_array( 'edit', $W::ACTIONS, true ) && false !== strpos( $def['description'], 'options' ) && false !== strpos( $def['description'], 'edit' ) && false !== strpos( $def['description'], 'inactivos' ), 'W8: la descripción nombra options, edit y los inactivos' );
$ev    = t_ask( $NAME, array( 'action' => 'options' ), '¿qué bloques puedo poner?' );
$opts  = t_sent()['datos'] ?? array();
$kinds = array_column( (array) ( $opts['se_puede_agregar'] ?? array() ), 'que', 'kind' );
check( ! t_card( $ev ) && 'ok' === ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ), 'W8: options sólo lee (sin tarjeta)' );
check( array( 'text', 'html', 'block', 'recent-posts', 'search', 'custom_html', 'rss', 'mapa', 'boletin', 'sello' ) === array_keys( $kinds ) && 'Entradas recientes' === $kinds['recent-posts'] && 'Mapa de la tienda' === $kinds['mapa'], 'W8: dice lo que se puede agregar, con los widgets registrados en este sitio: ' . t_json( $kinds ) );
check( array( 'Barra lateral', 'Pie de página', 'inactivos' ) === ( $opts['areas'] ?? null ), 'W8: y las áreas, con los inactivos' );
t_ask( $NAME, array( 'action' => 'options', 'kind' => 'Entradas recientes' ), '¿qué ajustes tiene el de entradas recientes?' );
$row = array_values( array_filter( t_sent()['datos']['se_puede_agregar'], function ( $r ) { return 'recent-posts' === $r['kind']; } ) )[0] ?? array();
check( array( 'title', 'number', 'show_date' ) === ( $row['claves'] ?? null ), 'W8: de un tipo, las claves que admite: ' . t_json( $row ) );
t_ask( $NAME, array( 'action' => 'options', 'widget' => 'Novedades' ), '¿cómo está el de novedades?' );
$one = t_sent()['datos'] ?? array();
check( 'recent-posts' === ( $one['kind'] ?? '' ) && 5 === ( $one['settings']['number'] ?? null ) && 'Barra lateral' === ( $one['area'] ?? '' ) && array( 'title', 'number', 'show_date' ) === ( $one['claves'] ?? null ), 'W8: de un bloque, cómo está y sus claves: ' . t_json( $one ) );
t_ask( $NAME, array( 'action' => 'options', 'widget' => 'Boletín' ), '¿cómo está el boletín?' );
$one = t_sent();
check( in_array( $one['datos']['settings']['api_key'] ?? '', array( '[clave oculta]', '••••' ), true ) && false === strpos( t_json( $one ), 'CLAVE-DEL-SERVICIO' ) && ! in_array( 'api_key', (array) ( $one['datos']['claves'] ?? array() ), true ), 'W8: un ajuste que guarda una clave no se enseña ni se ofrece: ' . t_json( $one['datos'] ?? null ) );
t_ask( $NAME, array( 'action' => 'options', 'widget' => 'Horario' ), '¿cómo está el horario?' );
check( false !== strpos( (string) ( t_sent()['datos']['content'] ?? '' ), '<!-- wp:paragraph -->' ), 'W8: de un bloque del editor, su marcado de hoy' );

/* ---------------- W9: agregar un widget registrado ---------------- */
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'add', 'area' => 'pie', 'kind' => 'Entradas recientes', 'title' => 'Lo último', 'settings' => array( 'number' => 3, 'show_date' => true ), 'position' => 1 ), 'pon las últimas tres entradas en el pie, con fecha' );
$card   = t_card( $ev );
check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'W9: agregar un widget va a la tarjeta, sin casilla y con deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Voy a agregar un bloque de entradas recientes con el título «Lo último» a «Pie de página», al principio. Sus ajustes: cuántos muestra queda en «3» y mostrar la fecha: sí. Se verá enseguida en tu sitio.' === $card['text'], 'W9: la tarjeta dice el bloque y cómo queda: ' . ( $card['text'] ?? '' ) );
check( $before === $snap(), 'W9: antes de «Sí» no cambia nada' );
t_yes( $ev );
check( 'recent-posts-3' === area( 'footer-1' )[0] && array( 'title' => 'Lo último', 'number' => 3, 'show_date' => true ) === $GLOBALS['options']['widget_recent-posts'][3], 'W9: quedó primero en el pie, con los ajustes como los deja su propio update(): ' . t_json( $GLOBALS['options']['widget_recent-posts'][3] ?? null ) );
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'add', 'area' => 'pie', 'kind' => 'recent-posts', 'settings' => array( 'color' => 'rojo' ) ), 'ponlo rojo' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'no tiene el ajuste «color»' ) && false !== strpos( $detail( $ev ), 'Tiene: title, number, show_date' ) && $before === $snap(), 'W9: una clave que el widget no tiene se rechaza diciendo las que sí: ' . $detail( $ev ) );
$ev   = t_ask( $NAME, array( 'action' => 'add', 'area' => 'pie', 'kind' => 'recent-posts', 'settings' => array( 'number' => 'muchas' ) ), 'pon muchas' );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'Ojo: el propio bloque guarda cuántos muestra como «1», no como se pidió.' ), 'W9: lo que el widget cambia de lo pedido se dice en la tarjeta: ' . ( $card['text'] ?? $detail( $ev ) ) );
$ev = t_ask( $NAME, array( 'action' => 'add', 'area' => 'pie', 'kind' => 'mapa', 'settings' => array( 'lugar' => 'Centro' ) ), 'pon un mapa del centro' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'Tiene: title, zoom' ), 'W9: de un widget que no dice sus ajustes sólo valen los que ya usa en este sitio: ' . $detail( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'add', 'area' => 'pie', 'kind' => 'carrusel' ), 'pon un carrusel' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'ningún tipo de bloque' ) && false !== strpos( $detail( $ev ), 'recent-posts (Entradas recientes)' ), 'W9: un tipo que no existe se rechaza diciendo los que hay: ' . $detail( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'add', 'area' => 'pie', 'kind' => 'search', 'content' => 'Busca' ), 'pon un buscador' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'no lleva content' ), 'W9: un widget no lleva content: ' . $detail( $ev ) );

/* ---------------- W10: editar los ajustes de un widget ---------------- */
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'edit', 'widget' => 'Novedades', 'title' => 'Noticias', 'settings' => array( 'number' => 5, 'show_date' => true ) ), 'cámbiale el título a noticias y que muestre la fecha' );
$card   = t_card( $ev );
check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'W10: cambiar un bloque va a la tarjeta, sin casilla y con deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Voy a cambiar el bloque de entradas recientes «Novedades» de «Barra lateral»: el título pasa de «Novedades» a «Noticias» y mostrar la fecha: sí. Se verá enseguida en tu sitio.' === $card['text'], 'W10: la tarjeta sale de la diferencia real (lo igual a lo de hoy no se nombra): ' . ( $card['text'] ?? '' ) );
check( $before === $snap(), 'W10: antes de «Sí» no cambia nada' );
$done = t_yes( $ev );
$sent = t_sent();
check( 'ok' === ( $done['status'] ?? '' ) && array( 'title' => 'Noticias', 'number' => 5, 'show_date' => true ) === $GLOBALS['options']['widget_recent-posts'][2] && array( 'recent-posts-2', 'block-9' ) === area( 'sidebar-1' ), 'W10: quedó con sus ajustes nuevos, en su lugar: ' . t_json( $GLOBALS['options']['widget_recent-posts'][2] ) );
check( 'Noticias' === ( $sent['datos']['quedo']['titulo'] ?? '' ) && ! isset( $sent['datos']['aviso'] ), 'W10: la respuesta dice cómo quedó: ' . t_json( $sent['datos'] ?? null ) );
$cid10  = (string) ( $sent['datos']['change_id'] ?? '' );
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'edit', 'widget' => 'Noticias', 'settings' => array( 'number' => 5, 'show_date' => true ) ), 'otra vez' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'ya está así' ) && $before === $snap(), 'W10: todo igual a lo de hoy: ni tarjeta ni cambio: ' . $detail( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'edit', 'widget' => 'Noticias', 'settings' => array( 'number' => 'cero' ) ), 'que no muestre ninguna' );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'cuántos muestra pasa de «5» a «1»' ) && false !== strpos( $card['text'], 'Ojo: el propio bloque guarda cuántos muestra como «1», no como se pidió.' ), 'W10: un valor que el widget cambia se dice tal como queda: ' . ( $card['text'] ?? $detail( $ev ) ) );
foreach ( array(
	'una clave que el bloque no tiene'  => array( array( 'action' => 'edit', 'widget' => 'Noticias', 'settings' => array( 'color' => 'rojo' ) ), 'Tiene: title, number, show_date' ),
	'un ajuste que guarda una clave'    => array( array( 'action' => 'edit', 'widget' => 'Boletín', 'settings' => array( 'api_key' => 'otra' ) ), 'guarda una clave' ),
	'content en un widget'              => array( array( 'action' => 'edit', 'widget' => 'Noticias', 'content' => 'Hola' ), 'se cambia con settings' ),
	'el lugar con edit'                 => array( array( 'action' => 'edit', 'widget' => 'Noticias', 'title' => 'Otra', 'position' => 2 ), 'eso es move' ),
	'edit sin nada que cambiar'         => array( array( 'action' => 'edit', 'widget' => 'Noticias' ), 'Falta qué cambiar' ),
	'settings que no es un objeto'      => array( array( 'action' => 'edit', 'widget' => 'Noticias', 'settings' => 'number=3' ), 'va como un objeto' ),
	'un título que viene dos veces'     => array( array( 'action' => 'edit', 'widget' => 'Noticias', 'title' => 'Una', 'settings' => array( 'title' => 'Otra' ) ), 'viene dos veces' ),
	'un dato que la herramienta no tiene' => array( array( 'action' => 'edit', 'widget' => 'Noticias', 'colour' => 'red', 'title' => 'Otra' ), 'No conozco «colour»' ),
	'settings donde no va'              => array( array( 'action' => 'remove', 'widget' => 'Noticias', 'settings' => array( 'number' => 2 ) ), 'settings sólo va con add y con edit' ),
) as $what => $case ) {
	$before = $snap();
	$ev     = t_ask( $NAME, $case[0], 'cámbialo' );
	check( ! t_card( $ev ) && 'ok' !== ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ) && false !== strpos( $detail( $ev ), $case[1] ) && $before === $snap(), 'W10: ' . $what . ' se rechaza sin escribir: ' . $detail( $ev ) );
}
$ev   = t_ask( $NAME, array( 'action' => 'edit', 'widget' => 'Boletín', 'settings' => array( 'list' => 'amigos' ) ), 'cambia la lista del boletín' );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'el ajuste «list» pasa de «clientes» a «amigos»' ) && false === strpos( t_json( $card ), 'CLAVE-DEL-SERVICIO' ), 'W10: un ajuste sin nombre conocido se dice por su clave, y la clave secreta del bloque no sale: ' . ( $card['text'] ?? $detail( $ev ) ) );
t_yes( $ev );
check( 'CLAVE-DEL-SERVICIO-0001' === $GLOBALS['options']['widget_boletin'][2]['api_key'] && 'amigos' === $GLOBALS['options']['widget_boletin'][2]['list'], 'W10: y la clave secreta sigue como estaba' );
$err = $W::plan( array( 'action' => 'edit', 'widget' => 'Noticias', 'settings' => array( 'color' => 'rojo' ) ) );
check( is_wp_error( $err ) && Digitalisimo_AI_Assistant_Tools::not_applied( $err ), 'W10: para el Asistente es un «no se hizo» (' . ( is_wp_error( $err ) ? $err->get_error_code() : '' ) . ')' );

/* ---------------- W11: editar el contenido de un bloque ---------------- */
$old  = $GLOBALS['options']['widget_block'][9]['content'];
$ev   = t_ask( $NAME, array( 'action' => 'edit', 'widget' => 'Horario', 'title' => 'Horario', 'content' => 'Lunes a sábado de nueve a siete.' ), 'cambia el horario' );
$card = t_card( $ev );
check( $card && 'Voy a cambiar el bloque de texto «Horario» de «Barra lateral»: el contenido pasa de «Horario Lunes a viernes de nueve a seis.» a «Horario Lunes a sábado de nueve a siete.». Se verá enseguida en tu sitio.' === $card['text'] && t_plain( $card['text'] ), 'W11: la tarjeta con el antes y el después: ' . ( $card['text'] ?? $detail( $ev ) ) );
check( $old === $GLOBALS['options']['widget_block'][9]['content'], 'W11: antes de «Sí» no cambia nada' );
t_yes( $ev );
check( "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">Horario</h3>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>Lunes a sábado de nueve a siete.</p>\n<!-- /wp:paragraph -->" === $GLOBALS['options']['widget_block'][9]['content'], 'W11: quedó como bloques: ' . $GLOBALS['options']['widget_block'][9]['content'] );
$good = '<!-- wp:heading {"level":3} -->' . "\n" . '<h3 class="wp-block-heading">Horario</h3>' . "\n" . '<!-- /wp:heading -->' . "\n\n" . '<!-- wp:list -->' . "\n" . '<ul><li>Lunes a sábado</li><li>Nueve a siete</li></ul>' . "\n" . '<!-- /wp:list -->';
$ev   = t_ask( $NAME, array( 'action' => 'edit', 'widget' => 'Horario', 'content' => $good ), 'ponlo como lista' );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'a «Horario Lunes a sábado Nueve a siete»' ), 'W11: con el marcado de bloques completo: ' . ( $card['text'] ?? $detail( $ev ) ) );
t_yes( $ev );
check( $good === $GLOBALS['options']['widget_block'][9]['content'], 'W11: el marcado quedó tal cual, sin perder nada' );
foreach ( array(
	'un bloque que no cierra'             => array( "<!-- wp:paragraph -->\n<p>Sin cerrar</p>", 'no está bien formado' ),
	'un bloque que este sitio no tiene'   => array( "<!-- wp:otro/carrusel -->\n<div>x</div>\n<!-- /wp:otro/carrusel -->", 'no tiene el bloque «otro/carrusel»' ),
	'texto suelto fuera de los bloques'   => array( "Hola\n<!-- wp:paragraph -->\n<p>Texto</p>\n<!-- /wp:paragraph -->", 'texto suelto fuera de los bloques' ),
	'un comentario que no es de un bloque' => array( "<!-- wp:paragraph -->\n<p>Texto</p>\n<!-- /wp:paragraph --><!-- nota -->", 'no es la marca de un bloque' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, array( 'action' => 'edit', 'widget' => 'Horario', 'content' => $case[0] ), 'cámbialo' );
	check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), $case[1] ) && $good === $GLOBALS['options']['widget_block'][9]['content'], 'W11: ' . $what . ' se rechaza sin escribir: ' . $detail( $ev ) );
}
$ev   = t_ask( $NAME, array( 'action' => 'edit', 'widget' => 'Horario', 'content' => "<!-- wp:html -->\n<p>Ven <a href=\"https://ejemplo.test/mapa\">aquí</a></p><script>alert(1)</script>\n<!-- /wp:html -->" ), 'pon el enlace' );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'Se agrega: el enlace «aquí» a ejemplo.test/mapa.' ), 'W11: la tarjeta dice a dónde llevan los enlaces: ' . ( $card['text'] ?? $detail( $ev ) ) );
t_yes( $ev );
check( false === strpos( $GLOBALS['options']['widget_block'][9]['content'], '<script' ) && false !== strpos( $GLOBALS['options']['widget_block'][9]['content'], '<!-- wp:html -->' ), 'W11: sin scripts, con sus marcas de bloque intactas: ' . $GLOBALS['options']['widget_block'][9]['content'] );
$ev = t_ask( $NAME, array( 'action' => 'edit', 'widget' => 'Ven aquí', 'settings' => array( 'content' => 'x' ) ), 'cámbialo' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'se cambia con content' ), 'W11: un bloque del editor no lleva settings: ' . $detail( $ev ) );

/* ---------------- W12: agregar bloques tal cual ---------------- */
$raw  = '<!-- wp:group -->' . "\n" . '<div class="wp-block-group"><!-- wp:heading {"level":3} -->' . "\n" . '<h3 class="wp-block-heading">Envíos</h3>' . "\n" . '<!-- /wp:heading -->' . "\n\n" . '<!-- wp:paragraph -->' . "\n" . '<p>Enviamos a todo el país.</p>' . "\n" . '<!-- /wp:paragraph --></div>' . "\n" . '<!-- /wp:group -->';
$ev   = t_ask( $NAME, array( 'action' => 'add', 'area' => 'Barra lateral', 'kind' => 'block', 'content' => $raw ), 'agrega el aviso de envíos' );
$card = t_card( $ev );
check( $card && 'Voy a agregar un bloque de grupo con el título «Envíos» a «Barra lateral», al final: «Enviamos a todo el país.». Se verá enseguida en tu sitio.' === $card['text'], 'W12: bloques del editor tal cual, con su tarjeta en llano: ' . ( $card['text'] ?? $detail( $ev ) ) );
t_yes( $ev );
$new = end( $GLOBALS['options']['sidebars_widgets']['sidebar-1'] );
check( 0 === strpos( $new, 'block-' ) && $raw === $GLOBALS['options']['widget_block'][ (int) substr( $new, 6 ) ]['content'], 'W12: quedó guardado idéntico' );
$ev = t_ask( $NAME, array( 'action' => 'add', 'area' => 'Barra lateral', 'kind' => 'block', 'content' => 'Sólo un texto' ), 'agrega esto' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'no trae ningún bloque' ), 'W12: sin bloques no entra por aquí: ' . $detail( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'add', 'area' => 'Barra lateral', 'kind' => 'block', 'title' => 'Uno', 'content' => $raw ), 'agrega esto' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'sólo va content' ), 'W12: con bloques tal cual no va título aparte: ' . $detail( $ev ) );
$GLOBALS['block_widgets'] = false;
$ev = t_ask( $NAME, array( 'action' => 'add', 'area' => 'Barra lateral', 'kind' => 'block', 'content' => $raw ), 'agrega esto' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'widgets clásicos' ), 'W12: con los widgets clásicos se dice que no hay bloques: ' . $detail( $ev ) );
$GLOBALS['block_widgets'] = true;

/* ---------------- W13: los inactivos ---------------- */
t_ask( $NAME, array( 'action' => 'list' ), '¿qué hay?' );
check( 'Busca aquí' === ( t_sent()['datos']['inactivos'][0]['titulo'] ?? '' ), 'W13: list enseña los inactivos: ' . t_json( t_sent()['datos']['inactivos'] ?? null ) );
$ev   = t_ask( $NAME, array( 'action' => 'move', 'widget' => 'Busca aquí', 'area' => 'Barra lateral', 'position' => 1 ), 'pon el buscador guardado en la barra' );
$card = t_card( $ev );
check( $card && 'Voy a mover el bloque de buscador «Busca aquí» a «Barra lateral», al principio. Se verá enseguida en tu sitio.' === $card['text'], 'W13: de los inactivos a un área: ' . ( $card['text'] ?? $detail( $ev ) ) );
t_yes( $ev );
check( 'search-7' === area( 'sidebar-1' )[0] && array() === area( 'wp_inactive_widgets' ) && array( 'title' => 'Busca aquí' ) === $GLOBALS['options']['widget_search'][7], 'W13: quedó en la barra con sus ajustes' );
$ev   = t_ask( $NAME, array( 'action' => 'move', 'widget' => 'Noticias', 'area' => 'inactivos' ), 'guarda el de noticias sin borrarlo' );
$card = t_card( $ev );
check( $card && 'Voy a mover el bloque de entradas recientes «Noticias» de «Barra lateral» a los bloques inactivos: dejará de verse en tu sitio y queda guardado con sus ajustes.' === $card['text'] && t_plain( $card['text'] ), 'W13: de un área a los inactivos: ' . ( $card['text'] ?? $detail( $ev ) ) );
t_yes( $ev );
check( array( 'recent-posts-2' ) === area( 'wp_inactive_widgets' ) && ! in_array( 'recent-posts-2', area( 'sidebar-1' ), true ) && 'Noticias' === $GLOBALS['options']['widget_recent-posts'][2]['title'], 'W13: quedó guardado entre los inactivos, con sus ajustes' );
$ev = t_ask( $NAME, array( 'action' => 'undo' ), 'regrésalo' );
t_yes( $ev );
check( array() === area( 'wp_inactive_widgets' ) && in_array( 'recent-posts-2', area( 'sidebar-1' ), true ), 'W13: deshacer lo regresa a su área' );
$ev = t_ask( $NAME, array( 'action' => 'edit', 'widget' => 'Noticias', 'area' => 'inactivos', 'title' => 'Otra' ), 'cambia el inactivo' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'No hay bloques inactivos' ), 'W13: buscar en los inactivos cuando no hay: ' . $detail( $ev ) );

/* ---------------- W14: deshacer ---------------- */
$was = $GLOBALS['options']['widget_recent-posts'][2];
$ev  = t_ask( $NAME, array( 'action' => 'edit', 'widget' => 'Noticias', 'settings' => array( 'number' => 4 ) ), 'que muestre cuatro' );
t_yes( $ev );
check( 4 === $GLOBALS['options']['widget_recent-posts'][2]['number'], 'W14: cambiado' );
$ev   = t_ask( $NAME, array( 'action' => 'undo' ), 'regrésalo' );
$card = t_card( $ev );
check( $card && 'Voy a dejar el bloque de entradas recientes «Noticias» como estaba antes de mi cambio.' === $card['text'], 'W14: la tarjeta del deshacer: ' . ( $card['text'] ?? $detail( $ev ) ) );
t_yes( $ev );
check( $was === $GLOBALS['options']['widget_recent-posts'][2], 'W14: deshacer deja el bloque idéntico' );
$ev = t_ask( $NAME, array( 'action' => 'edit', 'widget' => 'Noticias', 'settings' => array( 'number' => 4 ) ), 'que muestre cuatro' );
t_yes( $ev );
$GLOBALS['options']['widget_recent-posts'][2]['title'] = 'Alguien lo cambió';
$ev = t_ask( $NAME, array( 'action' => 'undo' ), 'regrésalo' );
check( ! t_card( $ev ) && false !== strpos( $detail( $ev ), 'alguien cambió ese bloque' ) && 4 === $GLOBALS['options']['widget_recent-posts'][2]['number'], 'W14: si alguien cambió el bloque después, no se deshace: ' . $detail( $ev ) );

/* ---------------- W15: si WordPress guarda otra cosa, se dice ---------------- */
$GLOBALS['fail_option']['widget_search'] = true; // La escritura de ese bloque no entra.
$ev   = t_ask( $NAME, array( 'action' => 'edit', 'widget' => 'Busca aquí', 'title' => 'Encuentra lo que buscas' ), 'cámbiale el título' );
$done = t_yes( $ev );
$sent = t_sent();
unset( $GLOBALS['fail_option']['widget_search'] );
check( 'ok' === ( $done['status'] ?? '' ) && false !== strpos( (string) ( $sent['datos']['aviso'] ?? '' ), 'distinto de lo pedido' ) && 'Busca aquí' === ( $sent['datos']['quedo']['titulo'] ?? '' ), 'W15: ya escrito, no es un «no se hizo»: dice cómo quedó de verdad: ' . t_json( $sent['datos'] ?? null ) );

/* ================= Revisión del 2026-12-28 ================= */
class Fake_Sync extends Fake_Widget { // De un complemento: al guardarse avisa a su servicio.
	public function update( $new, $old ) { $GLOBALS['ran'][] = $new; return array( 'title' => sanitize_text_field( $new['title'] ?? '' ), 'lista' => strtolower( (string) ( $new['lista'] ?? '' ) ), 'alta' => 'hecha' ); }
	public function form( $inst ) { echo '<input name="widget-avisos[__i__][title]"><input name="widget-avisos[__i__][lista]"><input name="widget-avisos[__i__][clave_api]">'; return ''; }
}
$GLOBALS['wp_widget_factory']->widgets['I'] = new Fake_Sync( 'avisos', 'Avisos' );
$GLOBALS['options']['sidebars_widgets'] = array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'custom_html-2', 'recent-posts-2' ), 'footer-1' => array( 'sello-2', 'boletin-2' ), 'array_version' => 3 );
$GLOBALS['options']['widget_custom_html'] = array( 2 => array( 'title' => 'Mapa', 'content' => '<p>Calle Uno <img src="https://ejemplo.test/plano.jpg"></p>' ), '_multiwidget' => 1 );
$GLOBALS['options']['widget_recent-posts'] = array( 2 => array( 'title' => 'Noticias', 'number' => 5, 'show_date' => true ), '_multiwidget' => 1 );
$GLOBALS['options']['widget_sello'] = array( 2 => array( 'title' => 'Garantía', 'saved' => 'ayer' ), '_multiwidget' => 1 );
$run = function ( array $input ) use ( $W ) { return $W::execute( $input ); };
$msg = function ( $r ) { return is_wp_error( $r ) ? $r->get_error_code() . ': ' . $r->get_error_message() : t_json( $r ); };

/* ---------------- W16: las claves, por su nombre y por su valor, también adentro ---------------- */
$llave = 'sk_' . 'live_' . str_repeat( 'a1B2', 6 );
$GLOBALS['options']['widget_boletin'][2] = array( 'title' => 'Boletín', 'claveapi' => 'girasol', 'list' => 'clientes', 'servicio' => array( 'nombre' => 'Correo', 'acceso' => array( 'token' => 'margarita' ) ), 'nota' => 'usa ' . $llave );
$GLOBALS['options']['widget_text'] = array( 6 => array( 'title' => 'Aviso', 'text' => '<p>' . str_repeat( 'hola ', 14 ) . $llave . '</p>', 'filter' => true, 'visual' => true ), '_multiwidget' => 1 );
$GLOBALS['options']['sidebars_widgets']['footer-1'][] = 'text-6';
$see = $msg( $run( array( 'action' => 'options', 'widget' => 'Boletín' ) ) ) . $msg( $run( array( 'action' => 'options', 'widget' => 'Aviso' ) ) ) . $msg( $run( array( 'action' => 'list' ) ) );
check( false === strpos( $see, 'girasol' ) && false === strpos( $see, 'margarita' ) && false === strpos( $see, substr( $llave, 0, 12 ) ) && false !== strpos( $see, 'Correo' ) && false === strpos( $see, '"claveapi",' ), 'W16: ninguna clave a la vista, por nombre, por valor ni dentro de otro dato (también por el MCP): ' . $see );
foreach ( array( 'claveapi' => 'otra', 'servicio' => array( 'token' => 'otra' ), 'list' => $llave ) as $k => $v ) {
	$r = $W::plan( array( 'action' => 'edit', 'widget' => 'Boletín', 'settings' => array( $k => $v ) ) );
	check( is_wp_error( $r ) && 'digitalisimo_ia_widgets_secret_setting' === $r->get_error_code(), 'W16: una clave en «' . $k . '» no se cambia desde aquí: ' . $msg( $r ) );
}
$r = $W::plan( array( 'action' => 'edit', 'widget' => 'Boletín', 'settings' => array( 'servicio' => array( 'nombre' => 'Otro' ) ) ) );
check( is_wp_error( $r ) && 'digitalisimo_ia_widgets_secret_setting' === $r->get_error_code(), 'W16: un ajuste que hoy lleva una clave adentro no se pisa: ' . $msg( $r ) );
$r = $W::plan( array( 'action' => 'edit', 'widget' => 'Aviso', 'settings' => array( 'text' => '<p>Hola [clave oculta]</p>' ) ) );
check( is_wp_error( $r ) && 'digitalisimo_ia_widgets_masked' === $r->get_error_code(), 'W16: no se guarda un texto con la clave tapada: ' . $msg( $r ) );
$c = apply_filters( 'digitalisimo_ai_assistant_card', null, $W::NAME, array( 'action' => 'remove', 'widget' => 'Aviso' ) );
check( false === strpos( t_json( $c ), substr( $llave, 0, 12 ) ), 'W16: ni en la tarjeta: ' . t_json( $c ) );

/* ---------------- W17: el update() de un complemento espera al «Sí» ---------------- */
$GLOBALS['ran'] = array();
$before = $snap();
$one    = $run( array( 'action' => 'options', 'kind' => 'avisos' ) );
$keys   = array_column( $one['se_puede_agregar'], 'claves', 'kind' )['avisos'] ?? null;
check( array( 'title', 'lista' ) === $keys, 'W17: sus ajustes salen de su formulario, sin los que guardan una clave: ' . t_json( $keys ) );
$ev   = t_ask( $NAME, array( 'action' => 'add', 'area' => 'pie', 'kind' => 'avisos', 'title' => 'Avísame', 'settings' => array( 'lista' => 'vecinos' ) ), 'pon el de avisos' );
$card = t_card( $ev );
check( $card && array() === $GLOBALS['ran'] && $before === $snap(), 'W17: ver sus ajustes y la tarjeta no corre su update(): ' . t_json( $GLOBALS['ran'] ) );
check( $card && false !== strpos( $card['text'], 'si los dejara distinto de esto, no guardo nada' ) && t_plain( $card['text'] ), 'W17: y la tarjeta lo dice: ' . ( $card['text'] ?? $detail( $ev ) ) );
t_yes( $ev );
check( 1 === count( $GLOBALS['ran'] ) && array( 'title' => 'Avísame', 'lista' => 'vecinos', 'alta' => 'hecha' ) === ( $GLOBALS['options']['widget_avisos'][2] ?? null ), 'W17: al confirmar corre una vez y queda como lo deja el propio widget: ' . t_json( $GLOBALS['options']['widget_avisos'] ?? null ) );
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'edit', 'widget' => 'Avísame', 'settings' => array( 'lista' => 'VECINOS NUEVOS' ) ), 'cambia la lista' );
$done   = t_yes( $ev );
check( 'ok' !== ( $done['status'] ?? '' ) && false !== strpos( t_json( t_sent() ), 'guardaría el ajuste «lista» como «vecinos nuevos»' ) && $before === $snap(), 'W17: si lo deja distinto de lo pedido, no se guarda nada: ' . t_json( t_sent() ) );
$ev   = t_ask( $NAME, array( 'action' => 'edit', 'widget' => 'Garantía', 'title' => 'Garantía total' ), 'cambia el título' );
$done = t_yes( $ev );
check( 'ok' !== ( $done['status'] ?? '' ) && false !== strpos( t_json( t_sent() ), 'cambiaría también el ajuste «saved»' ) && $before === $snap(), 'W17: ni si cambia algo que nadie pidió: ' . t_json( t_sent() ) );
$GLOBALS['fetched'] = array();
$ev   = t_ask( $NAME, array( 'action' => 'add', 'area' => 'pie', 'kind' => 'rss', 'settings' => array( 'url' => 'https://roto.test/feed' ) ), 'pon las noticias' );
$card = t_card( $ev );
check( $card && array() === $GLOBALS['fetched'] && false !== strpos( $card['text'], 'irá a buscar las noticias' ), 'W17: el de noticias no busca la dirección antes de confirmar: ' . t_json( $GLOBALS['fetched'] ) . ( $card['text'] ?? $detail( $ev ) ) );
$done = t_yes( $ev );
check( 'ok' !== ( $done['status'] ?? '' ) && false !== strpos( t_json( t_sent() ), 'no respondió' ) && $before === $snap(), 'W17: y si no responde, no se guarda: ' . t_json( t_sent() ) );
$ev = t_ask( $NAME, array( 'action' => 'add', 'area' => 'pie', 'kind' => 'rss', 'settings' => array( 'url' => 'https://ejemplo.test/feed' ) ), 'pon las noticias' );
t_yes( $ev );
check( 'https://ejemplo.test/feed' === ( $GLOBALS['options']['widget_rss'][2]['url'] ?? '' ), 'W17: si responde, queda' );

/* ---------------- W18: código, imágenes y enlaces que el texto no enseña ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'edit', 'widget' => 'Mapa', 'settings' => array( 'content' => '<p>Calle Uno</p><script>medir()</script>' ) ), 'agrega el medidor' );
$card = t_card( $ev );
check( $card && true === $card['ack'] && false !== strpos( $card['text'], 'Se quita: la imagen «plano.jpg»' ) && false !== strpos( $card['text'], 'Se agrega: el código escrito ahí' ), 'W18: lo dice y pide la casilla: ' . t_json( $card ) );
$r = wp_get_ability( $W::NAME )->execute( array( 'action' => 'edit', 'widget' => 'Mapa', 'settings' => array( 'content' => '<img src=x onerror=a()>' ) ) );
check( is_array( $r ) && ! empty( $r['confirm_code'] ) && false === strpos( $GLOBALS['options']['widget_custom_html'][2]['content'], 'onerror' ), 'W18: por el MCP va en dos pasos: ' . $msg( $r ) );

/* ---------------- W19: el sello, en todas las acciones ---------------- */
foreach ( array(
	'move'   => array( array( 'action' => 'move', 'widget' => 'Noticias', 'area' => 'pie' ), function () { $GLOBALS['options']['sidebars_widgets']['footer-1'][] = 'search-9'; } ),
	'remove' => array( array( 'action' => 'remove', 'widget' => 'Noticias' ), function () { $GLOBALS['options']['widget_recent-posts'][2]['number'] = 9; } ),
	'edit'   => array( array( 'action' => 'edit', 'widget' => 'Noticias', 'title' => 'Otras' ), function () { $GLOBALS['options']['widget_recent-posts'][2]['number'] = 8; } ),
	'add'    => array( array( 'action' => 'add', 'area' => 'Barra lateral', 'kind' => 'text', 'content' => 'Hola' ), function () { $GLOBALS['options']['sidebars_widgets']['sidebar-1'] = array( 'recent-posts-2' ); } ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0], 'hazlo' );
	$ok = null !== t_card( $ev );
	$case[1]();
	$before = $snap();
	$done   = t_yes( $ev );
	check( $ok && 'ok' !== ( $done['status'] ?? '' ) && $before === $snap() && false !== strpos( t_json( t_sent() ), 'algo de lo que decía la tarjeta cambió' ), 'W19: ' . $what . ': si algo cambió después de la tarjeta, no se hace: ' . t_json( t_sent() ) );
}
$held = Digitalisimo_AI_Assistant_Guard::lock( 'obj_' . substr( md5( 'option|sidebars_widgets' ), 0, 16 ) );
$r    = $run( array( 'action' => 'remove', 'widget' => 'Noticias' ) );
Digitalisimo_AI_Assistant_Guard::unlock( $held );
check( is_wp_error( $r ) && 'digitalisimo_ia_widgets_busy' === $r->get_error_code() && Digitalisimo_AI_Assistant_Tools::not_applied( $r ) && $before === $snap(), 'W19: dos cambios a la vez no se pisan: ' . $msg( $r ) );

/* ---------------- W20: un deshacer a medias no cuenta como deshecho ---------------- */
$before = $snap();
$did    = $run( array( 'action' => 'remove', 'widget' => 'Noticias' ) );
$GLOBALS['fail_option']['sidebars_widgets'] = true;
$r = $run( array( 'action' => 'undo', 'change_id' => $did['change_id'] ?? '' ) );
unset( $GLOBALS['fail_option']['sidebars_widgets'] );
check( is_wp_error( $r ) && 'digitalisimo_ia_widgets_undo_partial' === $r->get_error_code() && empty( $W::get( $did['change_id'] ?? '' )['undone'] ), 'W20: a medias, se dice y no se marca: ' . $msg( $r ) );
$r = $run( array( 'action' => 'undo', 'change_id' => $did['change_id'] ?? '' ) );
check( is_array( $r ) && ! empty( $r['ok'] ) && $before == $snap() && ! empty( $W::get( $did['change_id'] )['undone'] ), 'W20: pedido otra vez, termina: ' . $msg( $r ) );

// W20: deshacer que regresa un programa a una barra lateral lo dice y pide casilla.
$GLOBALS['options']['widget_custom_html'][77] = array( 'title' => 'Contador', 'content' => '<script>contador()</script>' );
$GLOBALS['options']['sidebars_widgets']['sidebar-1'][] = 'custom_html-77';
$ev = t_ask( $NAME, array( 'action' => 'remove', 'widget' => 'Contador' ), 'quita el contador' );
t_yes( $ev );
check( ! isset( $GLOBALS['options']['widget_custom_html'][77] ), 'W20: se quitó: ' . t_json( t_sent() ) );
$ev = t_ask( $NAME, array( 'action' => 'undo' ), 'regrésalo', $ev[0]['id'] );
$c  = t_card( $ev );
check( ! empty( $c['ack'] ) && false !== strpos( $c['text'], 'vuelve el código' ), 'W20: la tarjeta lo dice y pide casilla: ' . t_json( $c ?? t_sent() ) );
t_yes( $ev );
check( '<script>contador()</script>' === ( $GLOBALS['options']['widget_custom_html'][77]['content'] ?? '' ), 'W20: y con la casilla vuelve' );

// W21: cuál regresa, dato por dato (un comentario sin cerrar en el título escondía el programa), y también uno que estaba guardado sin verse.
$GLOBALS['options']['widget_custom_html'][78] = array( 'title' => 'Medidor <!-- ', 'content' => '<script>medidor()</script>' );
$GLOBALS['options']['sidebars_widgets']['sidebar-1'][] = 'custom_html-78';
foreach ( array( 'quitarlo' => array( 'action' => 'remove' ), 'guardarlo sin verse' => array( 'action' => 'move', 'area' => 'inactivos' ), 'cambiarlo por otro' => array( 'action' => 'edit', 'settings' => array( 'content' => '<script>otro()</script>' ) ) ) as $why => $in ) {
	$GLOBALS['options']['widget_custom_html'][78]['title'] = 'edit' === $in['action'] ? 'Medidor' : 'Medidor <!-- ';
	$ev = t_ask( $NAME, $in + array( 'widget' => 'Medidor' ), 'hazlo' );
	check( (bool) t_card( $ev ), "W21: $why: " . t_json( t_sent() ) );
	t_yes( $ev );
	$ev = t_ask( $NAME, array( 'action' => 'undo' ), 'regrésalo', $ev[0]['id'] );
	$c  = t_card( $ev );
	check( ! empty( $c['ack'] ) && false !== strpos( $c['text'], 'medidor()' ), "W21: $why y deshacer dice qué programa vuelve, con casilla: " . t_json( $c ?? t_sent() ) );
	t_yes( $ev );
	check( '<script>medidor()</script>' === ( $GLOBALS['options']['widget_custom_html'][78]['content'] ?? '' ) && in_array( 'custom_html-78', $GLOBALS['options']['sidebars_widgets']['sidebar-1'], true ), "W21: $why: y vuelve: " . t_json( t_sent() ) );
}

echo "OK ia-assistant-widgets: {$checks} comprobaciones\n";
