<?php
/**
 * IA Tools · los pendientes de `digitalisimo-ia/page-widgets` (docs/ASSISTANT.md, «El diseño general»), sin WordPress y con
 * el constructor simulado; con los de verdad, tests/playground/ia-elements-diseno.sh.
 *   K1  un contenedor se pone (también al nivel de la página, sin envoltura de más), se lee, se configura por pantalla, se
 *       mueve, se duplica y se quita, y deshacer deja la página idéntica; K2 secciones con sus columnas, y una columna que
 *       entra, sale o cambia de sección deja a las demás del mismo ancho, dicho en la tarjeta; K3 lo que no va en un lugar;
 *   K4  dos guardados en el mismo instante: si la página cambió entre leerla y escribir, no se escribe; la huella del diseño
 *       es la de cuando se leyó; K5 si otro complemento falla en CADA guardado, lo de antes se devuelve directo a la base;
 *   K6  widgets globales (guardar, poner una copia, cambiar en todas, separar) y versiones guardadas de una página;
 *   K9  quitar una caja lista lo que lleva y nombra lo delicado; un widget global sólo se configura; deshacer uno que otra
 *       página ya tiene pendiente no lo borra; K10 quien no tiene `unfiltered_html` hace todo eso igual, o se niega antes;
 *   K7  dynamic-list dice por el MCP por qué se niega; K8 la caja de autor con la foto sin `id` (Elements).
 * Falla con 5c80765a. Uso: php tests/ia-assistant-contenedores.php
 */
$tool = 'page-widgets';
require __DIR__ . '/ia-assistant-agent/cambios.php';
require __DIR__ . '/ia-assistant-agent/elementor-clasico.php';
require __DIR__ . '/ia-assistant-agent/elementor-widgets.php';
foreach ( array( 'classic-content', 'classic-style', 'users', 'confirm', 'content-secrets', 'content-parts', 'pending-guard' ) as $part ) {
	$file = dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-' . $part . '.php';
	if ( file_exists( $file ) ) require_once $file;
}
if ( ! function_exists( 'delete_post_meta' ) ) { function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; } }
if ( ! function_exists( 'delete_option' ) ) { function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); return true; } }
if ( ! function_exists( 'wp_set_current_user' ) ) { function wp_set_current_user( $id ) { $GLOBALS['user'] = (int) $id; } }
$c   = 'digi_fake_control';
$adv = digi_fake_advanced();
digi_pw_widget( 'heading', 'Encabezado', $adv + array( 'section_title' => $c( 'section_title', 'section' ), 'title' => $c( 'title', 'text', 'content', array( 'label' => 'Título', 'section' => 'section_title' ) ) ), array( 'categories' => array( 'basic' ) ) );
foreach ( $GLOBALS['users'] as $k_id => $k_who ) if ( in_array( 'manage_options', $k_who['caps'], true ) ) $GLOBALS['users'][ $k_id ]['caps'] = array_merge( $k_who['caps'], array( 'unfiltered_html', 'publish_posts' ) );
function k_page( $title, array $tree, $status = 'publish', $type = 'page' ) {
	$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => $status, 'post_title' => $title ) );
	$GLOBALS['meta'][ $id ]['_elementor_edit_mode'] = 'builder';
	$GLOBALS['meta'][ $id ]['_elementor_data']      = wp_json_encode( $tree );
	return $id;
}
function k_raw( $id ) { return (string) get_post_meta( $id, '_elementor_data', true ); }
function k_tree( $id ) { return json_decode( k_raw( $id ), true ); }
function k_find( array $els, $id ) { foreach ( $els as $el ) { if ( ( $el['id'] ?? '' ) === $id ) return $el; $hit = k_find( $el['elements'] ?? array(), $id ); if ( $hit ) return $hit; } return null; }
function k_msg( $r ) { return is_wp_error( $r ) ? $r->get_error_code() . ': ' . $r->get_error_message() : json_encode( $r, JSON_UNESCAPED_UNICODE ); }
function k_status( $r ) { return is_wp_error( $r ) ? (int) ( $r->get_error_data()['status'] ?? 0 ) : 0; }
$H = function ( $id, $title ) { return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => $title ), 'elements' => array(), 'isInner' => false ); };
$B = function ( $id, $type, array $kids = array(), array $set = array(), $inner = false ) { return array( 'id' => $id, 'elType' => $type, 'settings' => $set, 'elements' => $kids, 'isInner' => $inner ); };
Digitalisimo_AI_Assistant_Ability::register();
$NAME = 'digitalisimo-ia-page-widgets';
$T    = 'Digitalisimo_AI_Page_Widgets';
$raw  = function ( array $in ) use ( $T ) { return $T::execute( $in ); };
$chat = function ( array $in ) use ( $NAME ) { $ev = t_ask( $NAME, $in ); $card = t_card( $ev ); return array( $card, $card ? t_yes( $ev ) : null, t_sent() ); };

/* ---------------- K1: contenedores ---------------- */
$p    = k_page( 'Inicio', array( $B( 'con0001', 'container', array( $H( 'tit0001', 'Hola' ), $H( 'tit0002', 'Adiós' ) ) ), $B( 'con0002', 'container', array( $H( 'tit0003', 'Pie' ) ) ) ) );
$old  = k_raw( $p );
list( $card, $done ) = $chat( array( 'action' => 'add', 'post_id' => $p, 'widget_type' => 'container', 'settings' => array( 'flex_direction' => 'row', 'flex_direction_mobile' => 'column', 'padding_tablet' => array( 'top' => 10, 'right' => 10, 'bottom' => 10, 'left' => 10 ) ), 'place' => array( 'after' => 'con0001' ) ) );
check( $card && false !== strpos( $card['text'], 'Voy a agregar un contenedor vacío en la página «Inicio»' ) && false !== strpos( $card['text'], 'Dirección (celular)' ) && false === strpos( $card['text'], 'dentro de un contenedor nuevo' ), 'K1: la tarjeta de un contenedor nuevo: ' . t_json( $card ?? t_sent() ) );
$tree = k_tree( $p );
check( 'ok' === ( $done['status'] ?? '' ) && 3 === count( $tree ) && 'container' === $tree[1]['elType'] && array() === $tree[1]['elements'] && 'column' === $tree[1]['settings']['flex_direction_mobile'] && 'row' === $tree[1]['settings']['flex_direction'], 'K1: queda al nivel de la página, sin envoltura de más: ' . json_encode( $tree[1] ) );
$new  = $tree[1]['id'];
$in   = $raw( array( 'action' => 'add', 'post_id' => $p, 'widget_type' => 'container', 'place' => array( 'inside' => $new ) ) );
check( ! is_wp_error( $in ) && true === k_find( k_tree( $p ), $in['element_id'] )['isInner'], 'K1: uno dentro de otro lleva la marca del editor: ' . k_msg( $in ) );
$got  = $raw( array( 'action' => 'get', 'post_id' => $p, 'element_id' => $new, 'control' => 'flex_direction' ) );
check( ! is_wp_error( $got ) && 'row' === $got['controles'][0]['value'] && 'column' === ( $got['controles'][0]['value_by_device']['mobile'] ?? '' ), 'K1: se leen sus ajustes, por pantalla: ' . k_msg( $got ) );
foreach ( array( $in['change_id'], null ) as $id ) { $z = $raw( array( 'action' => 'undo' ) + ( $id ? array( 'change_id' => $id ) : array() ) ); check( ! is_wp_error( $z ), 'K1: deshacer: ' . k_msg( $z ) ); }
check( $old === k_raw( $p ), 'K1: deshacer los dos deja la página idéntica' );
foreach ( array(
	'configurar' => array( array( 'action' => 'configure', 'element_id' => 'con0001', 'settings' => array( 'background_color' => '#112233', 'flex_direction_mobile' => 'column' ) ), 'Voy a cambiar en el contenedor que empieza con «Hola»', function ( $t ) { return '#112233' === k_find( $t, 'con0001' )['settings']['background_color']; } ),
	'mover'      => array( array( 'action' => 'move', 'element_id' => 'con0002', 'place' => array( 'inside' => 'con0001', 'at' => 'start' ) ), 'Voy a mover el contenedor que empieza con «Pie»', function ( $t ) { return 1 === count( $t ) && 'con0002' === $t[0]['elements'][0]['id'] && true === $t[0]['elements'][0]['isInner']; } ),
	'duplicar'   => array( array( 'action' => 'duplicate', 'element_id' => 'con0001' ), 'Voy a duplicar el contenedor', function ( $t ) { return 3 === count( $t ) && 'Hola' === $t[1]['elements'][0]['settings']['title'] && 'tit0001' !== $t[1]['elements'][0]['id']; } ),
	'quitar'     => array( array( 'action' => 'remove', 'element_id' => 'con0001' ), 'Voy a quitar el contenedor que empieza con «Hola» de la página «Inicio». Se va con las dos piezas', function ( $t ) { return 1 === count( $t ); } ),
) as $what => $case ) {
	list( $in, $says, $ok ) = $case;
	list( $card, $done, $sent ) = $chat( $in + array( 'post_id' => $p ) );
	check( $card && false !== strpos( $card['text'], $says ) && ( 'quitar' === $what ) === ! empty( $card['ack'] ), "K1: $what: la tarjeta: " . t_json( $card ?? $sent ) );
	check( 'ok' === ( $done['status'] ?? '' ) && $ok( k_tree( $p ) ), "K1: $what: hecho: " . t_json( $done ) . k_raw( $p ) );
	list( $card, $done ) = $chat( array( 'action' => 'undo' ) );
	check( 'ok' === ( $done['status'] ?? '' ) && $old === k_raw( $p ), "K1: $what: deshacer por el chat deja la página idéntica: " . t_json( $done ) );
}
$css = $raw( array( 'action' => 'configure', 'post_id' => $p, 'element_id' => 'con0001', 'settings' => array( 'direccion' => 'row' ) ) );
check( 400 === k_status( $css ) && $old === k_raw( $p ), 'K1: un ajuste que no existe se rechaza sin escribir: ' . k_msg( $css ) );
$z = $raw( array( 'action' => 'move', 'post_id' => $p, 'element_id' => 'con0001', 'place' => array( 'inside' => 'con0001' ) ) );
check( 400 === k_status( $z ), 'K1: un contenedor no va dentro de sí mismo: ' . k_msg( $z ) );

/* ---------------- K2: secciones y columnas ---------------- */
$q   = k_page( 'Servicios', array(
	$B( 'sec0001', 'section', array( $B( 'col0001', 'column', array( $H( 'tis0001', 'Uno' ) ), array( '_column_size' => 50, '_inline_size' => 60 ) ), $B( 'col0002', 'column', array( $H( 'tis0002', 'Dos' ) ), array( '_column_size' => 50, '_inline_size' => 40 ) ) ), array( 'structure' => '20' ) ),
	$B( 'sec0002', 'section', array( $B( 'col0003', 'column', array( $H( 'tis0003', 'Tres' ) ), array( '_column_size' => 100, '_inline_size' => null ) ) ) ),
) );
$old = k_raw( $q );
$r   = $raw( array( 'action' => 'add', 'post_id' => $q, 'widget_type' => 'section', 'settings' => array( 'structure' => '30' ), 'place' => array( 'at' => 'end' ) ) );
$new = k_tree( $q )[2] ?? array();
check( ! is_wp_error( $r ) && 'section' === ( $new['elType'] ?? '' ) && 3 === count( $new['elements'] ) && 'column' === $new['elements'][0]['elType'] && '30' === $new['settings']['structure'], 'K2: una sección nueva con sus tres columnas: ' . k_msg( $r ) );
$raw( array( 'action' => 'undo' ) );
check( $old === k_raw( $q ), 'K2: y se deshace' );
$inner = $raw( array( 'action' => 'add', 'post_id' => $q, 'widget_type' => 'section', 'place' => array( 'inside' => 'col0003' ) ) );
$el    = k_find( k_tree( $q ), $inner['element_id'] ?? '' );
check( ! is_wp_error( $inner ) && true === $el['isInner'] && true === $el['elements'][0]['isInner'], 'K2: una sección interior, dentro de una columna: ' . k_msg( $inner ) );
$no    = $raw( array( 'action' => 'add', 'post_id' => $q, 'widget_type' => 'section', 'place' => array( 'inside' => $el['elements'][0]['id'] ) ) );
check( 400 === k_status( $no ), 'K2: dentro de una interior no va otra: ' . k_msg( $no ) );
$raw( array( 'action' => 'undo' ) );
$sizes = function ( $id ) use ( $q ) { return array_map( function ( $col ) { return array( $col['settings']['_column_size'], $col['settings']['_inline_size'] ); }, k_find( k_tree( $q ), $id )['elements'] ); };
foreach ( array(
	'agregar una columna' => array( array( 'action' => 'add', 'widget_type' => 'column', 'place' => array( 'after' => 'col0001' ) ), 'sec0001', 3 ),
	'quitarla'            => array( array( 'action' => 'remove', 'element_id' => 'col0002' ), 'sec0001', 1 ),
	'duplicarla'          => array( array( 'action' => 'duplicate', 'element_id' => 'col0001' ), 'sec0001', 3 ),
	'pasarla a otra'      => array( array( 'action' => 'move', 'element_id' => 'col0002', 'place' => array( 'inside' => 'sec0002' ) ), 'sec0002', 2 ),
) as $what => $case ) {
	list( $card, $done, $sent ) = $chat( $case[0] + array( 'post_id' => $q ) );
	$n = $case[2];
	check( $card && false !== strpos( $card['text'], 'quedan todas del mismo ancho' ), "K2: $what: la tarjeta dice que las demás cambian de ancho: " . t_json( $card ?? $sent ) );
	check( 'ok' === ( $done['status'] ?? '' ) && array_fill( 0, $n, array( round( 100 / $n, 3 ) + 0, null ) ) == $sizes( $case[1] ) && (string) ( 10 * $n ) === k_find( k_tree( $q ), $case[1] )['settings']['structure'], "K2: $what: la fila suma 100: " . json_encode( $sizes( $case[1] ) ) . t_json( $done ) );
	list( , $done ) = $chat( array( 'action' => 'undo' ) );
	check( 'ok' === ( $done['status'] ?? '' ) && $old === k_raw( $q ), "K2: $what: deshacer regresa también los anchos de las otras: " . t_json( $done ) . k_raw( $q ) );
}
$r = $raw( array( 'action' => 'get', 'widget_type' => 'column', 'control' => '_inline_size' ) );
check( 98 === ( $r['controles'][0]['max'] ?? 0 ) && 100 === ( $r['controles'][0]['limits_by_device']['tablet']['max'] ?? 0 ), 'K2: y se leen los topes de cada pantalla: ' . k_msg( $r ) );
/* El ancho tiene un tope distinto por pantalla (`device_args`): 98 en escritorio, 100 en tableta y celular. */
$was = k_raw( $q );
$r   = $raw( array( 'action' => 'configure', 'post_id' => $q, 'element_id' => 'col0001', 'settings' => array( '_inline_size' => 70, '_inline_size_tablet' => 100 ) ) );
$one = k_find( k_tree( $q ), 'col0001' )['settings'];
check( ! is_wp_error( $r ) && 70 === $one['_inline_size'] && 100 === $one['_inline_size_tablet'], 'K2: una columna a todo lo ancho en tableta: ' . k_msg( $r ) );
$GLOBALS['meta'][ $q ]['_elementor_data'] = $was;
$r = $raw( array( 'action' => 'configure', 'post_id' => $q, 'element_id' => 'col0001', 'settings' => array( '_inline_size' => 100 ) ) );
check( is_wp_error( $r ) && false !== strpos( k_msg( $r ), 'el máximo es 98' ) && $was === k_raw( $q ), 'K2: en escritorio el tope sigue siendo 98: ' . k_msg( $r ) );
$r = $raw( array( 'action' => 'remove', 'post_id' => $q, 'element_id' => 'col0002' ) );
$GLOBALS['meta'][ $q ]['_elementor_data'] = str_replace( '"_column_size":100,"_inline_size":null},"elements":[{"id":"tis0001"', '"_column_size":100,"_inline_size":77},"elements":[{"id":"tis0001"', k_raw( $q ) );
$z = $raw( array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' ) );
check( is_wp_error( $z ) && 409 === k_status( $z ), 'K2: si alguien cambió después el ancho de otra, no se pisa: ' . k_msg( $z ) );
$GLOBALS['meta'][ $q ]['_elementor_data'] = $old;

/* ---------------- K3: lo que no va ---------------- */
foreach ( array(
	'la única columna'      => array( 'action' => 'remove', 'element_id' => 'col0003' ),
	'una columna suelta'    => array( 'action' => 'add', 'widget_type' => 'column' ),
	'una columna en otra'   => array( 'action' => 'add', 'widget_type' => 'column', 'place' => array( 'inside' => 'col0001' ) ),
	'cambiar la estructura' => array( 'action' => 'configure', 'element_id' => 'sec0001', 'settings' => array( 'structure' => '30' ) ),
	'un widget entre columnas' => array( 'action' => 'move', 'element_id' => 'tis0001', 'place' => array( 'after' => 'col0002' ) ),
) as $what => $in ) {
	$r = $raw( $in + array( 'post_id' => $q ) );
	check( 400 === k_status( $r ) && $old === k_raw( $q ), "K3: $what se rechaza diciendo por dónde: " . k_msg( $r ) );
}
$z = $raw( array( 'action' => 'list', 'search' => 'contenedor' ) );
check( false !== strpos( $z['nota'], 'widget_type container' ), 'K3: el catálogo dice cómo se ponen: ' . $z['nota'] );

/* ---------------- K4: dos guardados en el mismo instante ---------------- */
if ( ! function_exists( 'get_metadata' ) ) { function get_metadata( $t, $id, $k, $one = false ) { return get_post_meta( $id, $k, $one ); } }
if ( ! function_exists( 'update_metadata' ) ) { function update_metadata( $t, $id, $k, $v ) { $GLOBALS['meta'][ $id ][ $k ] = is_string( $v ) ? stripslashes( $v ) : $v; return true; } }
if ( ! function_exists( 'delete_metadata' ) ) { function delete_metadata( $t, $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; } }
if ( ! function_exists( 'wp_slash' ) ) { function wp_slash( $v ) { return is_string( $v ) ? addslashes( $v ) : $v; } }
if ( ! function_exists( 'get_post_status' ) ) { function get_post_status( $id ) { $p = get_post( $id ); return $p ? $p->post_status : false; } }
$r1  = k_page( 'Carrera', array( $B( 'cr00001', 'container', array( $H( 'hr00001', 'Mío' ), $H( 'hr00002', 'Suyo' ) ) ) ) );
$n   = 0;
// La otra persona guarda desde el editor justo después de que se registró la copia para deshacer (ya leído el árbol).
$GLOBALS['k_mid'] = function () use ( $r1, &$n ) { if ( 1 === ++$n ) $GLOBALS['meta'][ $r1 ]['_elementor_data'] = str_replace( '"Suyo"', '"Rediseñado"', k_raw( $r1 ) ); };
add_filter( 'pre_update_option_' . $T::CHANGES, function ( $v ) { if ( isset( $GLOBALS['k_mid'] ) ) call_user_func( $GLOBALS['k_mid'] ); return $v; } );
$saves = (int) ( $GLOBALS['pw_saves'] ?? 0 );
$r     = $raw( array( 'action' => 'configure', 'post_id' => $r1, 'element_id' => 'hr00001', 'settings' => array( 'title' => 'Cambiado' ) ) );
check( $n >= 1 && is_wp_error( $r ) && 422 === k_status( $r ) && false !== strpos( k_raw( $r1 ), 'Rediseñado' ) && false === strpos( k_raw( $r1 ), 'Cambiado' ) && $saves === (int) ( $GLOBALS['pw_saves'] ?? 0 ), 'K4: si alguien guardó la página en ese instante, no se escribe encima: ' . k_msg( $r ) . k_raw( $r1 ) );
check( ! array_filter( $T::entries(), function ( $e ) use ( $r1 ) { return $r1 === $e['post']; } ), 'K4: y no queda anotado un cambio que no se hizo' );
$r = $raw( array( 'action' => 'configure', 'post_id' => $r1, 'element_id' => 'hr00001', 'settings' => array( 'title' => 'Cambiado' ) ) );
check( ! is_wp_error( $r ), 'K4: a la segunda, sobre lo de ahora, sí: ' . k_msg( $r ) );
$n = 0;
$z = $raw( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
check( ! is_wp_error( $z ), 'K4: y se deshace: ' . k_msg( $z ) );
unset( $GLOBALS['k_mid'] );
// La huella que se anota es la de cuando se leyó, no la de después de escribir.
$page = k_page( 'Huella', array( $B( 'ch00001', 'container', array( $H( 'hh00001', 'Uno' ) ) ) ) );
$auto = k_page( 'auto', array( $B( 'ch00001', 'container', array( $H( 'hh00001', 'Dos' ) ) ) ), 'inherit', 'revision' );
$read = $T::design_of( $page );
$GLOBALS['meta'][ $page ]['_elementor_data'] = str_replace( '"Uno"', '"De otra persona"', k_raw( $page ) );
$mark = new ReflectionMethod( $T, 'mark_base' );
if ( PHP_VERSION_ID < 80100 ) $mark->setAccessible( true );
$doc  = new class( $auto ) { private $id; public function __construct( $id ) { $this->id = $id; } public function get_post() { return get_post( $this->id ); } };
$mark->invoke( null, $page, $doc, false, $read );
check( $read === ( $GLOBALS['meta'][ $auto ][ $T::BASE_META ]['base'] ?? '' ) && $T::is_outdated( $auto, $page ), 'K4: si la página cambió al escribir, lo confirmado queda como hecho sobre el diseño anterior, y publicarlo no borra el nuevo' );

/* ---------------- K5: otro complemento que falla SIEMPRE ---------------- */
$f   = k_page( 'Falla', array( $B( 'cf00001', 'container', array( $H( 'hf00001', 'Pendiente de antes' ) ) ) ), 'draft' );
$old = k_raw( $f );
// Guarda algo a medias y revienta, en todos los guardados (también en el que intenta devolver lo de antes).
$GLOBALS['pw_on_save'] = function ( $tree, $doc ) { $GLOBALS['meta'][ $doc->id ]['_elementor_data'] = json_encode( array() ); throw new RuntimeException( 'otro complemento falló' ); };
$r = $raw( array( 'action' => 'configure', 'post_id' => $f, 'element_id' => 'hf00001', 'settings' => array( 'title' => 'Nuevo' ) ) );
check( is_wp_error( $r ) && 500 === k_status( $r ) && $old === k_raw( $f ), 'K5: lo de antes se devuelve aunque cada guardado falle: ' . k_msg( $r ) . ' · ' . k_raw( $f ) );
check( ! isset( $GLOBALS['meta'][ $f ]['_digitalisimo_ai_aside'] ), 'K5: y no queda la copia apartada' );
unset( $GLOBALS['pw_on_save'] );

/* ---------------- K6: widgets globales y versiones ---------------- */
if ( ! function_exists( 'get_user_meta' ) ) { function get_user_meta( $id, $k, $one = false ) { return ''; } }
if ( ! function_exists( 'wp_trash_post' ) ) { function wp_trash_post( $id ) { $GLOBALS['posts'][ $id ]->post_status = 'trash'; return true; } }
if ( ! function_exists( 'wp_get_post_revisions' ) ) { function wp_get_post_revisions( $id, $a = array() ) { return array_filter( $GLOBALS['posts'], function ( $p ) use ( $id ) { return 'revision' === $p->post_type && (int) ( $p->post_parent ?? 0 ) === (int) $id; } ); } }
/** Cuántas páginas usan un widget global: sobre las metas simuladas. */
class K_DB extends Fake_DB {
	public $postmeta = 'wp_postmeta';
	public function esc_like( $t ) { return $t; }
	public function get_col( $q ) { return array(); }
	public function get_results( $q ) {
		$out = array();
		$all = false !== strpos( $q[0], 'p.post_parent' ); // La que cuenta también los autoguardados pide todas las filas.
		foreach ( $GLOBALS['posts'] as $p ) {
			foreach ( preg_grep( '/^%.*%$/', is_array( $q[1][0] ?? null ) ? $q[1][0] : (array) $q[1] ) as $n ) {
				if ( ( $all || 'revision' !== $p->post_type ) && 'trash' !== $p->post_status && false !== strpos( (string) ( $GLOBALS['meta'][ $p->ID ]['_elementor_data'] ?? '' ), trim( $n, '%' ) ) ) { $out[ $p->ID ] = (object) array( 'ID' => $p->ID, 'post_title' => $p->post_title, 'post_type' => $p->post_type, 'post_name' => $p->post_name ?? '', 'post_parent' => $p->post_parent ?? 0, 'post_status' => $p->post_status ); }
			}
		}
		return array_values( $out );
	}
}
$GLOBALS['wpdb'] = new K_DB();
digi_pw_widget( 'digitalisimo-global', 'Global', $adv );
/** La biblioteca del constructor: guarda la plantilla con su pieza (y otro id). */
@\Elementor\Plugin::$instance->templates_manager = new class() { // phpcs:ignore
	public function get_source( $x ) { return $this; }
	public function save_item( $t ) { $n = $t['content'][0]; $n['id'] = 'tpl0001'; $id = k_page( $t['title'], array( $n ), 'publish', 'elementor_library' ); $GLOBALS['meta'][ $id ]['_elementor_template_type'] = $t['type']; $GLOBALS['posts'][ $id ]->post_password = ''; return $id; }
};
$g1  = k_page( 'Portada', array( $B( 'cg00001', 'container', array( $H( 'hg00001', 'Llámanos' ) ) ) ) );
$g2  = k_page( 'Servicios 2', array( $B( 'cg00002', 'container', array( $H( 'hg00002', 'Otra' ) ) ) ) );
$old = k_raw( $g1 );
list( $card, $done, $sent ) = $chat( array( 'action' => 'save_global', 'post_id' => $g1, 'element_id' => 'hg00001' ) );
$node = k_find( k_tree( $g1 ), 'hg00001' );
$gid  = (int) ( $node['templateID'] ?? 0 );
check( $card && false !== strpos( $card['text'], 'hacer global la pieza' ) && 'ok' === $done['status'] && 'digitalisimo-global' === $node['widgetType'] && $gid && 'Llámanos' === get_post( $gid )->post_title, 'K6: una pieza se hace global y queda enlazada: ' . t_json( $card ?? $sent ) . json_encode( $node ) );
list( , $done ) = $chat( array( 'action' => 'undo' ) );
check( 'ok' === $done['status'] && $old === k_raw( $g1 ) && 'trash' === get_post( $gid )->post_status, 'K6: deshacer deja la página idéntica y su plantilla en la papelera: ' . t_json( $done ) );
$r    = $raw( array( 'action' => 'save_global', 'post_id' => $g1, 'element_id' => 'hg00001', 'title' => 'Llamada' ) );
$gid  = $r['global_id'];
$mid  = k_raw( $g2 );
list( $card, $done ) = $chat( array( 'action' => 'add', 'post_id' => $g2, 'global_id' => $gid, 'place' => array( 'before' => 'hg00002' ) ) );
$copy = k_tree( $g2 )[0]['elements'][0];
check( $card && false !== strpos( $card['text'], 'copia del widget global «Llamada»' ) && false !== strpos( $card['text'], 'Lo usa una página o plantilla («Portada»)' ) && 'ok' === $done['status'] && $gid === $copy['templateID'], 'K6: se pone en otra página y la tarjeta dice dónde está: ' . t_json( $card ) );
$no = $raw( array( 'action' => 'configure', 'post_id' => $g2, 'element_id' => $copy['id'], 'settings' => array( 'title' => 'X' ) ) );
check( 409 === k_status( $no ) && false !== strpos( k_msg( $no ), 'post_id ' . $gid ) && false !== strpos( k_msg( $no ), 'unlink' ), 'K6: una copia no se cambia sola, y se dice cómo: ' . k_msg( $no ) );
$card = $T::card( array( 'action' => 'configure', 'post_id' => $gid, 'element_id' => 'tpl0001', 'settings' => array( 'title' => 'Escríbenos' ) ) );
check( $card && false !== strpos( $card['text'], 'Es un widget global. Lo usan dos páginas' ), 'K6: cambiar el global dice en cuántas páginas cambia: ' . t_json( $card ) );
$two = k_raw( $g2 );
list( $card, $done ) = $chat( array( 'action' => 'unlink', 'post_id' => $g2, 'element_id' => $copy['id'] ) );
$free = k_find( k_tree( $g2 ), $copy['id'] );
check( $card && 'ok' === $done['status'] && 'heading' === $free['widgetType'] && ! isset( $free['templateID'] ) && 'Llámanos' === $free['settings']['title'], 'K6: separarla la deja como una pieza normal: ' . json_encode( $free ) );
$raw( array( 'action' => 'undo' ) );
check( $two === k_raw( $g2 ), 'K6: y se vuelve a enlazar al deshacer' );
foreach ( array( 'un contenedor' => array( 'action' => 'save_global', 'element_id' => 'cg00002' ), 'una copia' => array( 'action' => 'save_global', 'element_id' => $copy['id'] ), 'uno que no existe' => array( 'action' => 'add', 'global_id' => 99999 ), 'global con ajustes' => array( 'action' => 'add', 'global_id' => $gid, 'settings' => array( 'title' => 'x' ) ), 'separar una normal' => array( 'action' => 'unlink', 'element_id' => 'hg00002' ) ) as $what => $in ) {
	$r = $raw( $in + array( 'post_id' => $g2 ) );
	check( k_status( $r ) >= 400 && k_status( $r ) < 500 && $two === k_raw( $g2 ), "K6: $what se rechaza sin escribir: " . k_msg( $r ) );
}
$rev = k_page( 'x', array( $B( 'cg00002', 'container', array( $H( 'hg00002', 'Antes' ), $H( 'hg00009', 'Se fue' ) ) ) ), 'inherit', 'revision' );
$ajena = k_page( 'x', array( $H( 'hg00002', 'De otra' ) ), 'inherit', 'revision' );
foreach ( array( $rev => array( 'post_parent' => $g2, 'post_name' => $g2 . '-revision-v1', 'post_author' => 1 ), $ajena => array( 'post_parent' => $g2, 'post_name' => $g2 . '-autosave-v1', 'post_author' => 99 ) ) as $rid => $set ) foreach ( $set as $k => $v ) $GLOBALS['posts'][ $rid ]->$k = $v;
$z = $raw( array( 'action' => 'list', 'what' => 'revisions', 'post_id' => $g2 ) );
check( 2 === count( $z['versiones'] ) && false !== strpos( t_json( $z ), 'de otra persona' ), 'K6: las versiones guardadas, y cuáles no se recuperan: ' . t_json( $z ) );
$r = $raw( array( 'action' => 'restore', 'post_id' => $g2, 'revision_id' => $ajena ) );
check( 409 === k_status( $r ) && $two === k_raw( $g2 ), 'K6: el autoguardado de otra persona no se promueve: ' . k_msg( $r ) );
list( $card, $done ) = $chat( array( 'action' => 'restore', 'post_id' => $g2, 'revision_id' => $rev ) );
check( ! empty( $card['ack'] ) && false !== strpos( $card['text'], 'vuelve una pieza' ) && 'ok' === $done['status'] && 'Se fue' === k_find( k_tree( $g2 ), 'hg00009' )['settings']['title'], 'K6: recuperar una versión pide casilla y dice qué cambia: ' . t_json( $card ) );
list( , $done ) = $chat( array( 'action' => 'undo' ) );
check( 'ok' === $done['status'] && $two === k_raw( $g2 ), 'K6: y se deshace idéntico' );
$raw( array( 'action' => 'restore', 'post_id' => $g2, 'revision_id' => $rev ) );
$GLOBALS['meta'][ $g2 ]['_elementor_data'] = str_replace( 'Se fue', 'Editado', k_raw( $g2 ) );
$r = $raw( array( 'action' => 'undo' ) );
check( 409 === k_status( $r ), 'K6: si alguien cambió la página después, no se deshace: ' . k_msg( $r ) );

// Deshacer algo que regresa código también lo pone en la página: con casilla.
digi_pw_widget( 'html', 'HTML', $adv + array( 'section_html' => $c( 'section_html', 'section' ), 'html' => $c( 'html', 'code', 'content', array( 'label' => 'Código', 'section' => 'section_html' ) ) ) );
$g3  = k_page( 'Con código', array( $B( 'cg00003', 'container', array( array( 'id' => 'hc00001', 'elType' => 'widget', 'widgetType' => 'html', 'settings' => array( 'html' => '<script>x()</script>' ), 'elements' => array(), 'isInner' => false ), $H( 'hg00003', 'Otra' ) ) ) ) );
$old = k_raw( $g3 );
$chat( array( 'action' => 'remove', 'post_id' => $g3, 'element_id' => 'hc00001' ) );
list( $card, $done ) = $chat( array( 'action' => 'undo' ) );
check( ! empty( $card['ack'] ) && false !== strpos( $card['final'], 'vuelve código' ) && 'ok' === $done['status'] && $old === k_raw( $g3 ), 'K6: devolver una pieza con código pide casilla: ' . t_json( $card ) );
$chat( array( 'action' => 'remove', 'post_id' => $g3, 'element_id' => 'hg00003' ) );
list( $card ) = $chat( array( 'action' => 'undo' ) );
check( empty( $card['ack'] ), 'K6: devolver una sin código, no' );

/* ---------------- K9: lo que se dice de una caja y de un global ---------------- */
digi_pw_widget( 'form', 'Formulario', $adv + array( 'section_form' => $c( 'section_form', 'section' ), 'form_name' => $c( 'form_name', 'text', 'content', array( 'section' => 'section_form' ) ) ) );
$W   = function ( $id, $type, array $set, array $more = array() ) { return $more + array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $set, 'elements' => array(), 'isInner' => false ); };
$g4  = k_page( 'Caja llena', array( $B( 'ck00001', 'container', array( $H( 'hk00001', 'Uno' ), $W( 'fk00001', 'form', array( 'form_name' => 'Contacto' ) ), $W( 'jk00001', 'html', array( 'html' => '<script>pixel()</script>' ) ), $W( 'gk00001', 'digitalisimo-global', array(), array( 'templateID' => $gid ) ) ) ), $B( 'ck00002', 'container', array( $H( 'hk00002', 'Dos' ) ) ) ) );
$old = k_raw( $g4 );
list( $card, $done ) = $chat( array( 'action' => 'remove', 'post_id' => $g4, 'element_id' => 'ck00001' ) );
check( $card && 4 === count( $card['details'] ) && false !== strpos( $card['text'], 'el formulario «Contacto»' ) && false !== strpos( $card['text'], 'código que corre' ) && false !== strpos( $card['text'], 'widget global «Llamada»' ) && false !== strpos( t_json( $card['details'] ), 'Uno' ), 'K9: quitar una caja dice qué se va con ella, y lo delicado por su nombre: ' . t_json( $card ) );
$raw( array( 'action' => 'undo' ) );
check( $old === k_raw( $g4 ), 'K9: y se deshace' );
$tpl = k_raw( $gid );
$one = k_tree( $gid )[0]['id'];
foreach ( array( 'agregar otra pieza' => array( 'action' => 'add', 'widget_type' => 'heading' ), 'duplicarla' => array( 'action' => 'duplicate', 'element_id' => $one ), 'quitarla' => array( 'action' => 'remove', 'element_id' => $one ), 'moverla' => array( 'action' => 'move', 'element_id' => $one, 'place' => array( 'at' => 'end' ) ) ) as $what => $in ) {
	$r = $raw( $in + array( 'post_id' => $gid ) );
	check( 409 === k_status( $r ) && $tpl === k_raw( $gid ) && false !== strpos( k_msg( $r ), 'widget global' ), "K9: en la plantilla de un global, $what lo quitaría de todas las páginas: " . k_msg( $r ) );
}
$r = $raw( array( 'action' => 'configure', 'post_id' => $gid, 'element_id' => $one, 'settings' => array( 'title' => 'Otro texto' ) ) );
check( ! is_wp_error( $r ), 'K9: configurarla, sí: ' . k_msg( $r ) );
$raw( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
$g5   = k_page( 'De donde sale', array( $B( 'cl00001', 'container', array( $H( 'hl00001', 'Saludo' ) ) ) ), 'draft' );
$g6   = k_page( 'Donde está pendiente', array( $B( 'cl00002', 'container', array( $H( 'hl00002', 'Otra' ) ) ) ) );
$made = $raw( array( 'action' => 'save_global', 'post_id' => $g5, 'element_id' => 'hl00001' ) );
$card = $T::card_filter( null, $T::NAME, array( 'action' => 'undo', 'change_id' => $made['change_id'] ) );
check( $card && false !== strpos( $card['text'], 'se va a la papelera' ), 'K9: deshacer un global dice que se va a la papelera: ' . t_json( $card ) );
$GLOBALS['posts'][ $g5 ]->post_status = 'publish'; // Si la página ya lo publicó, deshacer no lo quita de lo publicado.
$card = $T::card_filter( null, $T::NAME, array( 'action' => 'undo', 'change_id' => $made['change_id'] ) );
check( $card && false !== strpos( $card['text'], 'todavía lo tiene publicado' ), 'K9: y si esta página ya lo publicó, que se queda: ' . t_json( $card ) );
$GLOBALS['posts'][ $g5 ]->post_status = 'draft';
$pend = k_page( 'x', array( $B( 'cl00002', 'container', array( $W( 'gl00001', 'digitalisimo-global', array(), array( 'templateID' => $made['global_id'] ) ) ) ) ), 'inherit', 'revision' );
foreach ( array( 'post_parent' => $g6, 'post_name' => $g6 . '-autosave-v1', 'post_author' => 99 ) as $k => $v ) $GLOBALS['posts'][ $pend ]->$k = $v;
$card = $T::card_filter( null, $T::NAME, array( 'action' => 'undo', 'change_id' => $made['change_id'] ) );
$r    = $raw( array( 'action' => 'undo', 'change_id' => $made['change_id'] ) );
check( $card && false !== strpos( $card['text'], 'se queda' ) && false !== strpos( $card['text'], '«Donde está pendiente»' ) && ! is_wp_error( $r ) && 'publish' === get_post( $made['global_id'] )->post_status, 'K9: si otra página ya lo tiene sin publicar, se queda, y se dice: ' . t_json( $card ) . k_msg( $r ) );

/* ---------------- K10: sin permiso de HTML libre ---------------- */
$who = $GLOBALS['user'] ?? 1;
$all = $GLOBALS['users'][ $who ]['caps'];
add_filter( 'sanitize_post_meta__elementor_data', function ( $v ) { return current_user_can( 'unfiltered_html' ) || ! is_string( $v ) ? $v : str_replace( array( '<script>', '<\\/script>' ), '', $v ); } );
$GLOBALS['users'][ $who ]['caps'] = array_values( array_diff( $all, array( 'unfiltered_html' ) ) );
$g7  = k_page( 'Limpia', array( $B( 'cm00001', 'container', array( $H( 'hm00001', 'Uno' ), $H( 'hm00002', 'Dos' ) ) ), $B( 'cm00002', 'container', array( $H( 'hm00003', 'Tres' ) ) ) ) );
$g8  = k_page( 'Con código', array( $B( 'cm00001', 'container', array( $H( 'hm00001', 'Uno' ), $H( 'hm00002', 'Dos' ), $W( 'jm00001', 'html', array( 'html' => '<script>pixel()</script>' ) ) ) ), $B( 'cm00002', 'container', array( $H( 'hm00003', 'Tres' ) ) ) ) );
$rv  = array();
foreach ( array( $g7, $g8 ) as $id ) { $rv[ $id ] = k_page( 'x', array( $B( 'cm00001', 'container', array( $H( 'hm00001', 'Antes' ) ) ) ), 'inherit', 'revision' ); foreach ( array( 'post_parent' => $id, 'post_name' => $id . '-revision-v1', 'post_author' => 1 ) as $k => $v ) $GLOBALS['posts'][ $rv[ $id ] ]->$k = $v; }
foreach ( array(
	'poner una caja' => array( 'action' => 'add', 'widget_type' => 'container' ),
	'configurar'     => array( 'action' => 'configure', 'element_id' => 'hm00001', 'settings' => array( 'title' => 'Nuevo' ) ),
	'mover'          => array( 'action' => 'move', 'element_id' => 'hm00001', 'place' => array( 'inside' => 'cm00002' ) ),
	'duplicar'       => array( 'action' => 'duplicate', 'element_id' => 'cm00002' ),
	'quitar'         => array( 'action' => 'remove', 'element_id' => 'cm00002' ),
	'hacer global'   => array( 'action' => 'save_global', 'element_id' => 'hm00002' ),
	'poner un global' => array( 'action' => 'add', 'global_id' => $gid ),
	'recuperar una versión' => array( 'action' => 'restore' ),
) as $what => $in ) {
	foreach ( array( $g7 => true, $g8 => false ) as $id => $clean ) {
		$old = k_raw( $id );
		$r   = $raw( $in + array( 'post_id' => $id ) + ( 'restore' === $in['action'] ? array( 'revision_id' => $rv[ $id ] ) : array() ) );
		$gone = 'restore' === $in['action']; // Sin la pieza con código no hay nada que dañar… salvo al deshacer, que no lo regresa.
		if ( $clean || $gone ) {
			check( ! is_wp_error( $r ) && $old !== k_raw( $id ), "K10: $what, sin ese permiso, en una página sin código: " . k_msg( $r ) );
			$z = $raw( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) );
			check( $clean ? ! is_wp_error( $z ) && $old === k_raw( $id ) : is_wp_error( $z ) && k_status( $z ) < 500, "K10: $what: deshacer lo deja idéntico, o se niega antes: " . k_msg( $z ) );
			$GLOBALS['meta'][ $id ]['_elementor_data'] = $old;
		} else {
			check( is_wp_error( $r ) && k_status( $r ) >= 400 && k_status( $r ) < 500 && $old === k_raw( $id ), "K10: $what donde otra persona puso código: se niega antes de escribir: " . k_msg( $r ) );
		}
	}
}
$GLOBALS['users'][ $who ]['caps'] = $all;

/* ---------------- K7: dynamic-list por el MCP ---------------- */
require_once $root . 'class-digitalisimo-ai-dynamic-list.php';
check( ( new ReflectionMethod( 'Digitalisimo_AI_Dynamic_List', 'permission' ) )->getDeclaringClass()->getName() === 'Digitalisimo_AI_Dynamic_List', 'K7: dynamic-list decide qué negativa se dice al ejecutar' );

/* ---------------- K8: la caja de autor ---------------- */
$box = (string) file_get_contents( dirname( __DIR__ ) . '/digitalisimo-elements/modules/theme-elements/widgets/author-box.php' );
check( false !== strpos( $box, "! empty( \$settings['author_avatar']['id'] )" ) && ! preg_match( "/if \( \\\$settings\['author_avatar'\]\['id'\]/", $box ), 'K8: la foto puesta sólo por su dirección no lee un id que no existe' );
echo "OK: $checks comprobaciones\n";
