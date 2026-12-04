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
 * Falla con el código de main f1680232 (IA Tools 1.0.93). Uso: php tests/ia-assistant-widgets.php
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
check( $card && false !== strpos( $card['text'], 'Lleva enlaces a https://tienda.test/ofertas y https://otro.test/x.' ), 'W7: la tarjeta del bloque HTML dice a dónde llevan sus enlaces: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
unset( $GLOBALS['autoload'] );
$ev = t_ask( $NAME, array( 'action' => 'remove', 'widget' => 'nuestras ofertas' ), 'quita las ofertas' );
t_yes( $ev );
$order = array_keys( $GLOBALS['autoload'] ?? array() );
$copy  = array_search( Digitalisimo_AI_Widgets::CHANGES, $order, true );
check( false !== $copy && $copy < array_search( 'sidebars_widgets', $order, true ) && $copy < array_search( 'widget_block', $order, true ), 'W7: la copia para deshacer se guardó antes de quitar el bloque: ' . t_json( $order ) );

echo "OK ia-assistant-widgets: {$checks} comprobaciones\n";
