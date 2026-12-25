<?php
/**
 * IA Tools · tercera tanda de fallas del Asistente IA vistas al revisar conversaciones reales (2026-12-22), sin WordPress
 * y con el modelo simulado (`digitalisimo_ai_assistant_pre_model`). Valen en cualquier sitio con el plugin:
 *   T1  dos cambios al mismo documento en un mismo paso no dejan dos tarjetas: sale la primera y la segunda se retiene
 *       (no es una falla) hasta que la persona resuelva la primera; entonces el modelo la vuelve a proponer con el
 *       documento como quedó. Dos documentos distintos siguen saliendo juntos;
 *   T2  una tarjeta que el modelo dejó sin una palabra lleva una línea del servidor que dice en llano qué se va a
 *       cambiar (la frase de la propia tarjeta) y que nada cambió todavía; si el modelo sí escribió, su texto se queda;
 *   T3  «muéstrame», «¿cómo se vería?»: la persona pidió VER. El primer cambio en vivo del turno no se propone (el
 *       modelo lo enseña en un borrador o explica y pregunta); si insiste, la tarjeta dice que no es una vista previa y
 *       sólo se confirma con el botón. Un borrador, una vista previa o «muéstrame y aplícalo» siguen como antes; la
 *       regla está en las instrucciones.
 *   V1  la vista previa dice su vigencia REAL en llano en el resultado (sin tarjeta, a lo más 60 minutos aunque el
 *       modelo pida 7 días y la descripción de la herramienta diga 24 horas); con tarjeta, la que quedó;
 *   A2  afirmaciones no comprobadas: si en el turno no salió ninguna escritura y la respuesta final dice que algo
 *       «quedó», «listo» o «ya está», o da un enlace del sitio que ninguna herramienta devolvió, el paso se repite UNA
 *       vez con la nota que se lo señala; lo que conteste entonces se muestra (nunca se bloquea). Una respuesta que
 *       sólo informa, un «gracias» o un turno con un cambio hecho no se repiten;
 *   P3  un resultado por operaciones con unas hechas y otras no es `partial` («a medias»), con su cuenta y su motivo,
 *       para el modelo y para la persona; nunca «ok»;
 *   E6  errores que orientan: un element_id que no existe dice que ese elemento no está en el documento y cómo
 *       obtener los ids vigentes, queda como «no se aplicó nada» (no «desconocido») y se puede corregir en el mismo
 *       turno; si iba a tarjeta, se dice antes de mostrarla. «Ya estaba así» vuelve como «sin cambios», no como error;
 *   G5  componentes: `non_atomic_element_in_component` no aplicó nada, y crear uno a partir de un elemento con piezas
 *       que no admite se dice antes de la tarjeta (la persona no confirma algo que luego se rechaza);
 *   R7  las instrucciones y la descripción de la herramienta de errores: ante «error 500», consultar en CADA reclamo,
 *       dirección y hora, sin culpar a la memoria ni mandar al hosting de entrada, y el texto para soporte en llano;
 *       no repetir pendientes ni ofrecer «si quieres sigo»; lo de una herramienta que no todos los sitios tienen va
 *       sólo donde existe, y las instrucciones siguen bajo el tope de precio (C6 de tests/ia-assistant-contexto.php).
 * Falla con fe8fe31b (IA Tools 1.0.110). Uso: php tests/ia-assistant-fallas3.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '' ) as $part ) {
	require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
}
function rest_get_authenticated_app_password() { return null; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; }

$A = 'Digitalisimo_AI_Assistant';
$T = 'Digitalisimo_AI_Assistant_Tools';
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
add_filter( 'digitalisimo_ai_assistant_trusted_prefixes', function ( $p ) { $p[] = 'demo/'; return $p; } );
add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
$ab_meta = function ( $readonly, $destructive ) { return array( 'annotations' => array( 'readonly' => $readonly, 'destructive' => $destructive ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) ); };
$can     = function () { return current_user_can( 'edit_posts' ); };

/* ---------------- Herramientas de prueba ---------------- */
// Cambia el título de una página (un cambio en vivo, con tarjeta).
wp_register_ability( 'demo/set-title', array( 'label' => 'Cambiar el título', 'category' => 'demo', 'input_schema' => array( 'type' => 'object', 'required' => array( 'post_id', 'title' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'title' => array( 'type' => 'string' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) { $GLOBALS['titled'][] = $in; $GLOBALS['posts'][ (int) $in['post_id'] ]->post_title = $in['title']; return array( 'ok' => true ); }, 'meta' => $ab_meta( false, false ) ) );
// Cambia la descripción de una página (otro cambio en vivo sobre el mismo documento).
wp_register_ability( 'demo/set-excerpt', array( 'label' => 'Cambiar la descripción', 'category' => 'demo', 'input_schema' => array( 'type' => 'object', 'required' => array( 'post_id', 'excerpt' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'excerpt' => array( 'type' => 'string' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) { $GLOBALS['excerpted'][] = $in; $GLOBALS['posts'][ (int) $in['post_id'] ]->post_excerpt = $in['excerpt']; return array( 'ok' => true ); }, 'meta' => $ab_meta( false, false ) ) );
wp_register_ability( 'demo/read-page', array( 'label' => 'Leer una página', 'category' => 'demo', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'post_id' => array( 'type' => 'integer' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) { $p = get_post( (int) ( $in['post_id'] ?? 0 ) ); return array( 'titulo' => $p ? $p->post_title : '', 'enlace' => $p ? get_permalink( $p ) : '' ); }, 'meta' => $ab_meta( true, false ) ) );
wp_register_ability( 'elementor/create-page', array( 'label' => 'Crear página', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'title' => array( 'type' => 'string' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) { $id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => $in['title'] ?? 'Sin título', 'post_name' => 'borrador-' . count( $GLOBALS['posts'] ) ) ); $GLOBALS['created'][] = $id; return array( 'id' => $id, 'status' => 'draft' ); }, 'meta' => $ab_meta( false, false ) ) );
wp_register_ability( 'elementor/create-preview-link', array( 'label' => 'Vista previa', 'description' => 'Returns an anonymous preview URL. It lasts 24 hours by default.', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'expires_in_minutes' => array( 'type' => 'integer' ), 'revoke_previous_links' => array( 'type' => 'boolean' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) { $GLOBALS['preview_inputs'][] = $in; $minutes = (int) ( $in['expires_in_minutes'] ?? 1440 ); return array( 'url' => 'https://sitio.test/?vista=' . count( $GLOBALS['preview_inputs'] ), 'post_id' => $in['post_id'], 'expires_at' => gmdate( 'c', time() + 60 * $minutes ), 'expires_at_unix' => time() + 60 * $minutes ); }, 'meta' => $ab_meta( false, false ) ) );
// Los elementos de una página (por lote, como el constructor): cada operación sale bien o dice que su elemento no existe.
$GLOBALS['trees'] = array();
add_filter( 'digitalisimo_ai_assistant_document_tree', function ( $tree, $post_id ) { return $GLOBALS['trees'][ (int) $post_id ] ?? $tree; }, 10, 2 );
$in_tree = function ( array $nodes, $id ) use ( &$in_tree ) { foreach ( $nodes as $n ) { if ( ( $n['id'] ?? '' ) === $id || $in_tree( $n['elements'] ?? array(), $id ) ) return true; } return false; };
wp_register_ability( 'elementor/manage-elements', array( 'label' => 'Cambiar elementos', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'required' => array( 'post_id', 'operations' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'operations' => array( 'type' => 'array' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) use ( $in_tree ) {
	$GLOBALS['element_runs'][] = $in;
	$rows = array(); $ok = 0; $bad = 0;
	foreach ( array_values( (array) $in['operations'] ) as $i => $op ) {
		if ( $in_tree( $GLOBALS['trees'][ (int) $in['post_id'] ] ?? array(), (string) ( $op['element_id'] ?? '' ) ) ) { $rows[] = array( 'index' => $i, 'action' => $op['action'] ?? 'update', 'status' => 'ok', 'element_id' => $op['element_id'] ); $ok++; } else { $rows[] = array( 'index' => $i, 'action' => $op['action'] ?? 'update', 'status' => 'error', 'code' => 'elementor_not_found', 'message' => 'Element not found.' ); $bad++; }
	}
	return array( 'status' => $bad && $ok ? 'partial_error' : ( $bad ? 'error' : 'ok' ), 'results' => $rows, 'post_id' => (int) $in['post_id'] );
}, 'meta' => $ab_meta( false, false ) ) );
// Los bloques que se repiten (componentes): si llega a ejecutarse con una pieza que no admite, la rechaza.
wp_register_ability( 'elementor/manage-component', array( 'label' => 'Componentes', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'required' => array( 'action' ), 'properties' => array( 'action' => array( 'type' => 'string' ), 'title' => array( 'type' => 'string' ), 'source_post_id' => array( 'type' => 'integer' ), 'element_id' => array( 'type' => 'string' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) { $GLOBALS['component_runs'][] = $in; return array( 'component_id' => 900 + count( $GLOBALS['component_runs'] ) ); }, 'meta' => $ab_meta( false, true ) ) );
// Una herramienta propia que dice «ya estaba así» al armar su plan (en el permiso, antes de la tarjeta).
wp_register_ability( 'demo/set-banner', array( 'label' => 'Cambiar el aviso', 'category' => 'demo', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'text' => array( 'type' => 'string' ) ) ), 'permission_callback' => function ( $in ) { if ( 'Abierto' === ( $in['text'] ?? '' ) ) return new WP_Error( 'digitalisimo_ia_demo_nothing', 'Ese aviso ya tiene ese texto: no hay nada que cambiar.', array( 'status' => 400 ) ); if ( '' === (string) ( $in['text'] ?? '' ) ) return new WP_Error( 'digitalisimo_ia_demo_nothing', 'Falta el texto del aviso.', array( 'status' => 400 ) ); return current_user_can( 'edit_posts' ); }, 'execute_callback' => function ( $in ) { $GLOBALS['banner'][] = $in; return array( 'ok' => true ); }, 'meta' => $ab_meta( false, false ) ) );
// Los errores graves del sitio (la descripción es la de la herramienta; el chat le agrega su nota al principio).
wp_register_ability( 'digitalisimo-tools/php-errors', array( 'label' => 'Errores graves del sitio', 'description' => 'Los últimos errores fatales de PHP del sitio. Sólo lee.', 'category' => 'digitalisimo-tools', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'url' => array( 'type' => 'string' ) ) ), 'permission_callback' => $can, 'execute_callback' => function () { return array( 'ok' => true, 'errors' => array() ); }, 'meta' => $ab_meta( true, false ) ) );
Digitalisimo_AI_Assistant_Ability::register();

$GLOBALS['script'] = array(); $GLOBALS['model_calls'] = array();
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['model_calls'][] = $request; $next = $GLOBALS['script'] ? array_shift( $GLOBALS['script'] ) : 'Entendido.'; return $next instanceof Closure ? $next( $request ) : $next; } );
$req      = function ( array $params = array() ) { return new WP_REST_Request( $params, array( 'X-Digitalisimo-Assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) ); };
$events   = function ( $response ) { check( $response instanceof WP_REST_Response, 'La ruta responde con eventos: ' . ( is_wp_error( $response ) ? $response->get_error_message() : gettype( $response ) ) ); return $response instanceof WP_REST_Response ? $response->data['events'] : array(); };
$of       = function ( $events, $type ) { return array_values( array_filter( $events, function ( $e ) use ( $type ) { return $e['type'] === $type; } ) ); };
$call     = function ( $name, array $input = array() ) { static $n = 0; return array( 'id' => 'toolu_g' . ( ++$n ), 'name' => $name, 'input' => $input ); };
$say      = function ( $text, $conversation = 0 ) use ( $events, $req ) { return $events( Digitalisimo_AI_Assistant::rest_message( $req( array_filter( array( 'message' => $text, 'conversation' => $conversation ) ) ) ) ); };
$confirm  = function ( $conversation, $action, $decision = 'approve' ) use ( $events, $req ) { return $events( Digitalisimo_AI_Assistant::rest_confirm( $req( array( 'conversation' => $conversation, 'action' => $action, 'decision' => $decision ) ) ) ); };
$texts    = function ( $ev ) use ( $of ) { return implode( ' | ', array_map( function ( $e ) { return (string) ( $e['message']['text'] ?? '' ); }, $of( $ev, 'message' ) ) ); };
$steps    = function ( $ev ) use ( $of ) { return array_map( function ( $e ) { return array( $e['message']['ability'] ?? '', $e['message']['status'] ?? '', $e['message']['detail'] ?? '' ); }, $of( $ev, 'tool' ) ); };
$toolmsgs = function ( array $request ) { return array_values( array_filter( $request['messages'], function ( $m ) { return 'tool' === $m['role']; } ) ); };
$stored   = function ( $id ) { return Digitalisimo_AI_Assistant_History::get( (int) $id, get_current_user_id() ); };
$has      = function ( $name ) use ( $A ) { return defined( $A . '::' . $name ); };

$GLOBALS['user'] = 1;
$inicio   = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inicio', 'post_name' => 'inicio', 'post_excerpt' => '' ) );
$contacto = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Contacto', 'post_name' => 'contacto', 'post_excerpt' => '' ) );

/* ---------------- T1: dos cambios al mismo documento en un paso ---------------- */
$GLOBALS['titled'] = array(); $GLOBALS['excerpted'] = array();
$GLOBALS['script'] = array( array( 'text' => 'Te dejo los dos cambios.', 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $inicio, 'title' => 'Bienvenida' ) ), $call( 'demo-set-excerpt', array( 'post_id' => $inicio, 'excerpt' => 'Primera versión' ) ) ) ) );
$ev    = $say( 'cambia el título y la descripción de la página de inicio' );
$cid   = (int) ( $ev[0]['id'] ?? 0 );
$cards = $of( $ev, 'confirm' );
$held  = array_values( array_filter( $steps( $ev ), function ( $s ) { return 'demo/set-excerpt' === $s[0]; } ) );
check( 1 === count( $cards ) && 'demo/set-title' === ( $cards[0]['action']['ability'] ?? '' ), 'T1: dos cambios al mismo documento en un paso dejan UNA tarjeta, la primera (' . count( $cards ) . ')' );
check( 1 === count( $held ) && 'skipped' === $held[0][1] && false !== strpos( $held[0][2], 'mismo documento' ), 'T1: la segunda se retiene como «no se hizo», con el motivo: ' . json_encode( $held, JSON_UNESCAPED_UNICODE ) );
check( 1 === count( $stored( $cid )['pending'] ) && array() === $GLOBALS['excerpted'], 'T1: sólo una queda esperando y nada se ejecutó' );
// Al confirmar la primera, el modelo sigue, ve por qué se retuvo la otra y la vuelve a proponer con el documento de ahora.
$seen = array();
$GLOBALS['script'] = array(
	function ( $request ) use ( $toolmsgs, &$seen, $call, $inicio ) {
		$seen = array_map( function ( $m ) { return json_decode( $m['content'], true ); }, $toolmsgs( $request ) );
		return array( 'text' => 'Ahora la descripción.', 'calls' => array( $call( 'demo-set-excerpt', array( 'post_id' => $inicio, 'excerpt' => 'Versión sobre el título nuevo' ) ) ) );
	},
);
$ev2    = $confirm( $cid, $cards[0]['action']['id'] ?? '' );
$cards2 = $of( $ev2, 'confirm' );
$note   = implode( ' ', array_map( function ( $d ) { return (string) ( $d['error'] ?? '' ); }, $seen ) );
check( 'Bienvenida' === get_post( $inicio )->post_title && false !== strpos( $note, 'vuelve a proponer' ) && false !== strpos( $note, 'No es una falla' ), 'T1: tras confirmar la primera, el modelo lee que la otra se retuvo y que la proponga de nuevo: ' . $note );
check( 1 === count( $cards2 ) && 'demo/set-excerpt' === ( $cards2[0]['action']['ability'] ?? '' ), 'T1: y entonces la segunda sale con su tarjeta' );
$GLOBALS['script'] = array( 'Quedaron los dos cambios.' );
$confirm( $cid, $cards2[0]['action']['id'] ?? '' );
check( 'Versión sobre el título nuevo' === get_post( $inicio )->post_excerpt && 1 === count( $GLOBALS['excerpted'] ), 'T1: la segunda se aplica una sola vez, con lo propuesto después' );
// Dos documentos distintos (varios iguales pedidos juntos) siguen saliendo en el mismo paso.
$GLOBALS['script'] = array( array( 'text' => 'Los dos títulos.', 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $inicio, 'title' => 'Portada' ) ), $call( 'demo-set-title', array( 'post_id' => $contacto, 'title' => 'Escríbenos' ) ) ) ) );
$ev = $say( 'cambia el título de inicio y el de contacto' );
check( 2 === count( $of( $ev, 'confirm' ) ), 'T1: dos documentos distintos siguen con sus dos tarjetas (' . count( $of( $ev, 'confirm' ) ) . ')' );
check( method_exists( $T, 'doc_key' ) && $T::doc_key( array( 'post_id' => 7 ) ) === $T::doc_key( array( 'post_id' => '7', 'x' => 1 ) ) && $T::doc_key( array( 'post' => 'Inicio' ) ) === $T::doc_key( array( 'post' => ' inicio ' ) ) && '' === $T::doc_key( array( 'action' => 'list' ) ) && $T::doc_key( array( 'post_id' => 7 ) ) !== $T::doc_key( array( 'post_id' => 8 ) ), 'T1: el documento de una acción se reconoce por su número o por su título' );

/* ---------------- T2: la tarjeta sin texto del modelo ---------------- */
$GLOBALS['script'] = array( array( 'text' => '', 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $contacto, 'title' => 'Hablemos' ) ) ) ) );
$ev    = $say( 'ponle Hablemos al título de contacto' );
$cid2  = (int) ( $ev[0]['id'] ?? 0 );
$card  = $of( $ev, 'confirm' )[0]['action'] ?? array();
$line  = $texts( $ev );
check( '' !== (string) ( $card['text'] ?? '' ) && false !== strpos( $line, (string) $card['text'] ), 'T2: una tarjeta sin texto del modelo lleva una línea del servidor con lo que se va a cambiar: «' . $line . '»' );
check( false !== strpos( $line, 'Todavía no cambié nada' ), 'T2: y dice que nada cambió todavía' );
$types = array_column( $ev, 'type' );
check( false !== array_search( 'message', $types, true ) && array_search( 'message', $types, true ) < array_search( 'confirm', $types, true ), 'T2: la línea llega antes que la tarjeta' );
$last = array_values( array_filter( $stored( $cid2 )['messages'], function ( $m ) { return 'assistant' === $m['role']; } ) );
check( ! empty( end( $last )['auto'] ) && ! empty( end( $last )['card'] ), 'T2: queda guardada como escrita por el servidor' );
// Si el modelo sí escribió, su texto se queda tal cual.
$GLOBALS['script'] = array( array( 'text' => 'Le pongo el título que pediste.', 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $contacto, 'title' => 'Hablemos hoy' ) ) ) ) );
$ev = $say( 'mejor Hablemos hoy' );
check( 'Le pongo el título que pediste.' === $texts( $ev ), 'T2: con texto del modelo no se agrega nada: «' . $texts( $ev ) . '»' );
check( method_exists( $A, 'card_line' ) && false !== strpos( $A::card_line( array( array( 'card' => array( 'text' => 'Voy a cambiar A.' ) ), array( 'card' => array( 'text' => 'Voy a cambiar B.' ) ) ) ), '2 cambios' ), 'T2: con varias tarjetas, la línea las enumera' );

/* ---------------- T3: «muéstrame» no termina en un cambio en vivo sin explicación ---------------- */
$GLOBALS['titled'] = array();
$seen = array();
$GLOBALS['script'] = array(
	array( 'text' => '', 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $inicio, 'title' => 'Portada nueva' ) ) ) ),
	function ( $request ) use ( $toolmsgs, &$seen ) {
		$all  = $toolmsgs( $request );
		$seen = (array) json_decode( end( $all )['content'], true );
		return 'Para verlo hay que cambiar tu página publicada: el título pasaría a «Portada nueva». ¿Lo aplico?';
	},
);
$ev   = $say( 'muéstrame cómo se vería la página de inicio con otro título' );
$cid3 = (int) ( $ev[0]['id'] ?? 0 );
check( ! $of( $ev, 'confirm' ) && array() === $GLOBALS['titled'], 'T3: «muéstrame cómo se vería» no deja una tarjeta de cambio en vivo (' . count( $of( $ev, 'confirm' ) ) . ')' );
check( 'skipped' === ( $seen['estado'] ?? '' ) && false !== strpos( (string) ( $seen['error'] ?? '' ), 'pidió VER' ) && false !== strpos( (string) ( $seen['error'] ?? '' ), 'borrador' ) && false !== strpos( (string) ( $seen['error'] ?? '' ), 'pregúntale' ), 'T3: el modelo lee que pidió ver, que lo enseñe en un borrador o que explique y pregunte: ' . json_encode( $seen, JSON_UNESCAPED_UNICODE ) );
check( false !== strpos( $texts( $ev ), '¿Lo aplico?' ), 'T3: y la persona recibe la explicación, no una tarjeta sola' );
// Cuando contesta que sí, ya es su pedido: la tarjeta sale normal.
$GLOBALS['script'] = array( array( 'text' => 'Te lo dejo listo para confirmar.', 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $inicio, 'title' => 'Portada nueva' ) ) ) ) );
$ev = $say( 'sí, aplícalo', $cid3 );
$c  = $of( $ev, 'confirm' )[0]['action'] ?? array();
check( '' !== ( $c['id'] ?? '' ) && ! preg_grep( '/vista previa/', (array) ( $c['warnings'] ?? array() ) ), 'T3: tras su «sí, aplícalo» la tarjeta sale como siempre: ' . json_encode( $c['warnings'] ?? null, JSON_UNESCAPED_UNICODE ) );
// Si el modelo insiste en el mismo turno, sale con el aviso y sólo con el botón.
$GLOBALS['script'] = array(
	array( 'text' => '', 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $contacto, 'title' => 'Contacto nuevo' ) ) ) ),
	array( 'text' => 'Te lo dejo para confirmar.', 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $contacto, 'title' => 'Contacto nuevo' ) ) ) ),
);
$ev   = $say( 'enséñame cómo quedaría contacto con otro título' );
$cid4 = (int) ( $ev[0]['id'] ?? 0 );
$c    = $of( $ev, 'confirm' )[0]['action'] ?? array();
check( 1 === count( $of( $ev, 'confirm' ) ) && (bool) preg_grep( '/no es una vista previa/', (array) ( $c['warnings'] ?? array() ) ), 'T3: si insiste en el mismo turno, la tarjeta dice que no es una vista previa: ' . json_encode( $c['warnings'] ?? null, JSON_UNESCAPED_UNICODE ) );
$ev = $say( 'sí', $cid4 );
check( 'Contacto nuevo' !== get_post( $contacto )->post_title && 1 === count( $stored( $cid4 )['pending'] ), 'T3: y un «sí» escrito no la confirma: con el botón' );
// Tras retener el cambio, el modelo hace lo que pide la nota: una vista previa. Su tarjeta no dice «esto no es una vista previa».
$GLOBALS['script'] = array(
	array( 'text' => '', 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $inicio, 'title' => 'Otra portada' ) ) ) ),
	array( 'text' => 'Te preparo el enlace para verla.', 'calls' => array( $call( 'digitalisimo-create-preview-link', array( 'post_id' => $inicio ) ) ) ),
);
$ev = $say( 'muéstrame cómo se vería inicio con otra portada' );
$c  = $of( $ev, 'confirm' )[0]['action'] ?? array();
check( 'elementor/create-preview-link' === ( $c['ability'] ?? '' ) && ! preg_grep( '/no es una vista previa/', (array) ( $c['warnings'] ?? array() ) ), 'T3: la tarjeta de la vista previa no lleva ese aviso: ' . json_encode( $c['warnings'] ?? null, JSON_UNESCAPED_UNICODE ) );
// Un borrador y su vista previa no se frenan: eso ES enseñarlo.
$GLOBALS['created'] = array(); $GLOBALS['preview_inputs'] = array();
$GLOBALS['script'] = array(
	array( 'calls' => array( $call( 'digitalisimo-create-page', array( 'title' => 'Propuesta' ) ) ) ),
	function () use ( $call ) { return array( 'calls' => array( $call( 'digitalisimo-create-preview-link', array( 'post_id' => end( $GLOBALS['created'] ), 'expires_in_minutes' => 1440 ) ) ) ); },
	'Aquí la tienes.',
);
$ev = $say( 'muéstrame cómo se vería una página de propuesta' );
check( 1 === count( $GLOBALS['created'] ) && 1 === count( $GLOBALS['preview_inputs'] ) && ! $of( $ev, 'confirm' ), 'T3: crear el borrador y su vista previa sigue sin freno ni tarjeta' );
// «Muéstrame y aplícalo», o un pedido que no es de ver, como antes.
$ask = method_exists( $A, 'asked_to_see' ) ? function ( $text ) use ( $A ) { return $A::asked_to_see( array( 'messages' => array( array( 'role' => 'user', 'text' => $text ) ) ) ); } : function () { return null; };
foreach ( array( 'muéstrame cómo se vería el botón en rojo' => true, '¿Cómo quedaría la portada con el logo nuevo?' => true, 'quiero ver cómo queda antes de publicar' => true, 'dame una vista previa' => true, 'enséñame cómo quedaría el menú con otro orden' => true, 'muéstrame cómo queda y aplícalo' => false, 'muéstrame cómo se vería y ponle el título nuevo' => false, 'enséñame cómo quedaría y agrégale el teléfono' => false, 'muéstrame la página de contacto y ponle el título Con peso' => false, 'muéstrame los pedidos de hoy y márcalos como completados' => false, 'muéstrame la página de contacto' => false, 'cambia el título de inicio' => false, 'quita los textos de muestra' => false, 'la muestra de colores ya no va' => false, 'quiero ver mis ventas del mes' => false ) as $text => $want ) {
	check( $want === $ask( $text ), 'T3: «' . $text . '» ' . ( $want ? 'pide ver' : 'no es un pedido de sólo ver' ) );
}
check( false === $A::asked_to_see( array( 'messages' => array( array( 'role' => 'user', 'text' => 'muéstrame cómo se vería' ), array( 'role' => 'user', 'text' => 'cámbialo' ) ) ) ) && true === $A::asked_to_see( array( 'messages' => array( array( 'role' => 'user', 'text' => 'muéstrame cómo se vería' ), array( 'role' => 'user', 'text' => 'sí', 'confirms' => true ) ) ) ), 'T3: sólo cuenta el mensaje que abrió el turno (el «sí» de una tarjeta no)' );
$sys = Digitalisimo_AI_Assistant::system_prompt();
check( false !== strpos( $sys, '«Muéstrame»' ) && false !== strpos( $sys, 'es ver, no cambiar' ), 'T3: la regla está en las instrucciones' );

/* ---------------- V1: la vigencia real de la vista previa ---------------- */
$GLOBALS['created'] = array(); $GLOBALS['preview_inputs'] = array();
$seen = array();
$GLOBALS['script'] = array(
	array( 'calls' => array( $call( 'digitalisimo-create-page', array( 'title' => 'Oferta de temporada' ) ) ) ),
	function () use ( $call ) { return array( 'calls' => array( $call( 'digitalisimo-create-preview-link', array( 'post_id' => end( $GLOBALS['created'] ), 'expires_in_minutes' => 10080 ) ) ) ); },
	function ( $request ) use ( $toolmsgs, &$seen ) { $all = $toolmsgs( $request ); $seen = (array) json_decode( end( $all )['content'], true ); return 'Te la preparé en borrador; el enlace para verla dura 60 minutos.'; },
);
$ev = $say( 'prepara la página de la oferta de temporada y dame el enlace para verla' );
check( 60 === ( $GLOBALS['preview_inputs'][0]['expires_in_minutes'] ?? null ) && ! $of( $ev, 'confirm' ), 'V1: sin tarjeta el enlace dura a lo más 60 minutos, aunque el modelo pida 7 días' );
check( false !== strpos( (string) ( $seen['nota'] ?? '' ), 'Vigencia real de este enlace: 60 minutos' ) && false !== strpos( (string) ( $seen['nota'] ?? '' ), '24 horas' ), 'V1: y el resultado lo dice en llano, para que no diga «24 horas»: ' . json_encode( $seen['nota'] ?? $seen, JSON_UNESCAPED_UNICODE ) );
// Con tarjeta (una página publicada), la vigencia que quedó de verdad.
$seen = array();
$GLOBALS['script'] = array( array( 'text' => 'Te preparo el enlace.', 'calls' => array( $call( 'digitalisimo-create-preview-link', array( 'post_id' => $contacto, 'expires_in_minutes' => 4320 ) ) ) ) );
$ev = $say( 'dame un enlace de vista previa de contacto para tres días' );
$GLOBALS['script'] = array( function ( $request ) use ( $toolmsgs, &$seen ) { $all = $toolmsgs( $request ); $seen = (array) json_decode( end( $all )['content'], true ); return 'Aquí tienes el enlace; dura 3 días.'; } );
$confirm( (int) ( $ev[0]['id'] ?? 0 ), $of( $ev, 'confirm' )[0]['action']['id'] ?? '' );
check( false !== strpos( (string) ( $seen['nota'] ?? '' ), 'Vigencia real de este enlace: 3 días' ), 'V1: con tarjeta, la vigencia que quedó: ' . json_encode( $seen['nota'] ?? $seen, JSON_UNESCAPED_UNICODE ) );
if ( method_exists( $T, 'preview_note' ) ) {
	check( false !== strpos( $T::preview_note( array(), array( 'expires_at_unix' => time() + 86400 ) ), '24 horas' ) && false !== strpos( $T::preview_note( array( 'expires_in_minutes' => 15 ), array() ), '15 minutos' ) && '' === $T::preview_note( array(), array( 'url' => 'x' ) ), 'V1: sale de lo que devolvió la herramienta o de los minutos pedidos; si no se sabe, nada' );
} else {
	check( false, 'V1: falta preview_note()' );
}

/* ---------------- A2: afirmaciones no comprobadas ---------------- */
$turn = function ( $text, array $script, $conversation = 0 ) use ( $say ) { $GLOBALS['script'] = $script; $before = count( $GLOBALS['model_calls'] ); $ev = $say( $text, $conversation ); return array( $ev, array_slice( $GLOBALS['model_calls'], $before ) ); };
// a) Ninguna herramienta y dice que ya quedó: el paso se repite una vez con la nota, y se muestra lo segundo.
list( $ev, $made ) = $turn( 'publica la página de contacto', array( 'Listo, tu página de contacto ya quedó publicada.', 'Todavía no la publico: dime si quieres que la publique y te dejo la confirmación.' ) );
check( 2 === count( $made ), 'A2: «ya quedó» sin ninguna escritura en el turno: el paso se repite una vez (' . count( $made ) . ' llamadas)' );
$note = (string) ( $made[1]['system_parts']['variable'] ?? '' );
check( false !== strpos( $note, 'no se le mostró' ) && false !== strpos( $note, 'ninguna herramienta hizo un cambio' ) && false !== strpos( $note, 'ya quedó publicada' ), 'A2: el reintento lleva la nota, con lo que dijo: ' . substr( $note, -400 ) );
check( ( $made[0]['system_parts']['fixed'] ?? 'a' ) === ( $made[1]['system_parts']['fixed'] ?? 'b' ) && false === strpos( (string) ( $made[0]['system_parts']['variable'] ?? '' ), 'no se le mostró' ), 'A2: la nota va sólo en el reintento, fuera de la parte fija (la caché no cambia)' );
check( false === strpos( $texts( $ev ), 'ya quedó publicada' ) && false !== strpos( $texts( $ev ), 'Todavía no la publico' ), 'A2: la persona sólo ve la segunda respuesta: ' . $texts( $ev ) );
// b) Si insiste, se muestra: nunca se bloquea, y no hay un tercer intento.
list( $ev, $made ) = $turn( 'cambia el teléfono del pie', array( 'Ya quedó el teléfono nuevo.', 'Ya quedó el teléfono nuevo.', 'No debería llegar.' ) );
check( 2 === count( $made ) && false !== strpos( $texts( $ev ), 'Ya quedó el teléfono nuevo.' ), 'A2: una sola repetición; lo que conteste entonces se muestra (' . count( $made ) . '): ' . $texts( $ev ) );
// c) Una respuesta que sólo informa, tras leer: no se repite.
list( $ev, $made ) = $turn( 'dime si mi página de contacto está publicada', array( array( 'calls' => array( $call( 'demo-read-page', array( 'post_id' => $contacto ) ) ) ), 'Sí: tu página de contacto ya está publicada y lista para recibir visitas.' ) );
check( 2 === count( $made ) && false !== strpos( $texts( $ev ), 'ya está publicada' ), 'A2: informar lo que leyó («ya está publicada») no se repite (' . count( $made ) . ' llamadas)' );
// d) Un «gracias» y su «¡Listo!»: tampoco.
list( $ev, $made ) = $turn( 'gracias', array( '¡Listo! Aquí sigo si necesitas algo más.' ) );
check( 1 === count( $made ), 'A2: un «gracias» contestado con «¡Listo!» no se repite (' . count( $made ) . ')' );
// e) Con un cambio hecho en el turno (tarjeta confirmada), «quedó» es verdad.
$GLOBALS['script'] = array( array( 'text' => 'Te dejo el cambio.', 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $contacto, 'title' => 'Contáctanos' ) ) ) ) );
$ev = $say( 'ponle Contáctanos al título de contacto' );
$GLOBALS['script'] = array( 'Listo, quedó el título nuevo.', 'No debería llegar.' );
$before = count( $GLOBALS['model_calls'] );
$ev2 = $confirm( (int) ( $ev[0]['id'] ?? 0 ), $of( $ev, 'confirm' )[0]['action']['id'] ?? '' );
check( 1 === count( $GLOBALS['model_calls'] ) - $before && false !== strpos( $texts( $ev2 ), 'quedó el título nuevo' ), 'A2: tras un cambio confirmado, «quedó» se muestra sin repetir' );
// f) Un enlace del sitio que ninguna herramienta devolvió.
list( $ev, $made ) = $turn( 'pásame el enlace de la página de contacto', array( array( 'calls' => array( $call( 'demo-read-page', array( 'post_id' => $contacto ) ) ) ), 'Aquí está: [Ver la página](https://sitio.test/contacto-inventado/).', 'Aquí está: [Ver la página](https://sitio.test/contacto/).' ) );
check( 3 === count( $made ) && false !== strpos( (string) ( end( $made )['system_parts']['variable'] ?? '' ), 'https://sitio.test/contacto-inventado/' ) && false !== strpos( $texts( $ev ), 'https://sitio.test/contacto/)' ), 'A2: un enlace que no devolvió ninguna herramienta repite el paso, con el enlace en la nota: ' . $texts( $ev ) );
list( $ev, $made ) = $turn( 'otra vez el enlace de contacto', array( array( 'calls' => array( $call( 'demo-read-page', array( 'post_id' => $contacto ) ) ) ), 'Es éste: [Ver la página](https://sitio.test/contacto/) y tu [portada](https://sitio.test/). Más ayuda en https://otro-sitio.test/guia-inventada/.' ) );
check( 2 === count( $made ), 'A2: el enlace que sí devolvió la herramienta, la portada y un enlace a otro sitio no repiten nada (' . count( $made ) . ')' );
// g) Algo se intentó y no salió, y aun así «ya está»: se repite.
list( $ev, $made ) = $turn( 'cambia el aviso', array( array( 'calls' => array( $call( 'demo-set-banner', array( 'text' => '' ) ) ) ), 'Ya está el aviso nuevo.', 'No pude cambiarlo: falta el texto del aviso. ¿Qué texto le pongo?' ) );
check( 3 === count( $made ) && false !== strpos( $texts( $ev ), 'falta el texto' ), 'A2: un cambio que falló y un «ya está»: se repite y la persona lee que no se hizo: ' . $texts( $ev ) );
// h) Lo que sólo informa no se repite: una pregunta sobre algo pasado, lo leído («quedó publicada el…»), una tarjeta
//    rechazada («lo dejamos como estaba») y un enlace que nadie devolvió pero que existe en el sitio.
list( $ev, $made ) = $turn( '¿qué le cambiaste ayer a la página de contacto?', array( 'Le cambié el título: quedó como «Contáctanos».' ) );
check( 1 === count( $made ), 'A2: contestar una pregunta sobre lo hecho antes no se repite (' . count( $made ) . ')' );
list( $ev, $made ) = $turn( 'dime desde cuándo está publicada la página de contacto', array( array( 'calls' => array( $call( 'demo-read-page', array( 'post_id' => $contacto ) ) ) ), 'Tu página de contacto quedó publicada el 20 de diciembre.' ) );
check( 2 === count( $made ), 'A2: «quedó publicada el…» tras leer es un dato, no un cambio (' . count( $made ) . ')' );
$GLOBALS['script'] = array( array( 'text' => 'Te dejo el cambio.', 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $inicio, 'title' => 'No va' ) ) ) ) );
$ev     = $say( 'ponle No va al título de inicio' );
$GLOBALS['script'] = array( 'Listo, lo dejamos como estaba.', 'No debería llegar.' );
$before = count( $GLOBALS['model_calls'] );
$ev2    = $confirm( (int) ( $ev[0]['id'] ?? 0 ), $of( $ev, 'confirm' )[0]['action']['id'] ?? '', 'deny' );
check( 1 === count( $GLOBALS['model_calls'] ) - $before && false !== strpos( $texts( $ev2 ), 'lo dejamos como estaba' ), 'A2: tras un «No» de la persona, «listo, lo dejamos como estaba» no se repite' );
list( $ev, $made ) = $turn( 'pásame el enlace de la portada del sitio', array( 'Es ésta: [Inicio](https://sitio.test/inicio/). Para ver una entrada: https://sitio.test/?p=' . $contacto . '&preview=true' ) );
check( 1 === count( $made ), 'A2: una dirección que existe en el sitio no es un enlace inventado (' . count( $made ) . ')' );
// i) Una sola vez por mensaje de la persona, también cuando el turno sigue tras confirmar una tarjeta.
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'demo-set-banner', array( 'text' => '' ) ) ) ), 'Ya quedó el aviso.', array( 'text' => 'Mejor te dejo el título.', 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $inicio, 'title' => 'Aviso' ) ) ) ) );
$before = count( $GLOBALS['model_calls'] );
$ev     = $say( 'cambia el aviso y el título de inicio' );
$GLOBALS['script'] = array( 'Listo, lo dejamos como estaba y el aviso ya quedó.', 'No debería llegar.' );
$ev2    = $confirm( (int) ( $ev[0]['id'] ?? 0 ), $of( $ev, 'confirm' )[0]['action']['id'] ?? '', 'deny' );
check( 4 === count( $GLOBALS['model_calls'] ) - $before, 'A2: la guardia se usa una sola vez por mensaje de la persona, aunque el turno siga tras la tarjeta (' . ( count( $GLOBALS['model_calls'] ) - $before ) . ' llamadas)' );
// j) Con un cambio retenido (otro al mismo documento) sin volver a proponer, «quedaron los dos» se repite.
$GLOBALS['script'] = array( array( 'text' => 'Te dejo los dos cambios.', 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $contacto, 'title' => 'Dos cambios' ) ), $call( 'demo-set-excerpt', array( 'post_id' => $contacto, 'excerpt' => 'Pendiente' ) ) ) ) );
$ev     = $say( 'cambia el título y la descripción de contacto' );
$GLOBALS['script'] = array( 'Listo, quedaron los dos cambios.', array( 'text' => 'Falta la descripción: te la dejo para confirmar.', 'calls' => array( $call( 'demo-set-excerpt', array( 'post_id' => $contacto, 'excerpt' => 'Ahora sí' ) ) ) ) );
$before = count( $GLOBALS['model_calls'] );
$ev2    = $confirm( (int) ( $ev[0]['id'] ?? 0 ), $of( $ev, 'confirm' )[0]['action']['id'] ?? '' );
check( 2 === count( $GLOBALS['model_calls'] ) - $before && false === strpos( $texts( $ev2 ), 'quedaron los dos' ) && 1 === count( $of( $ev2, 'confirm' ) ) && false !== strpos( (string) ( end( $GLOBALS['model_calls'] )['system_parts']['variable'] ?? '' ), 'se retuvo' ), 'A2: «quedaron los dos» con uno retenido sin proponer: se repite y sale la tarjeta que faltaba: ' . $texts( $ev2 ) );
// k) Qué cuenta como dar algo por hecho.
if ( method_exists( $A, 'done_claim' ) ) {
	foreach ( array(
		'Listo, ya quedó publicada.'                           => true,
		'¡Listo! Cambié el título de tu portada.'              => true,
		'Ya está: lo actualicé.'                               => true,
		'Quedaron los tres productos con su peso.'             => true,
		'Hecho.'                                               => true,
		'No quedó guardado: falló al guardar.'                 => false,
		'¿Quieres que lo deje listo para publicar?'            => false,
		'Cuando esté listo te aviso.'                          => false,
		'Todavía no lo cambié.'                                => false,
		'Quedo atento a lo que necesites.'                     => false,
		'De hecho, tu tienda vende más los lunes.'             => false,
		'Tu página se llama «Ya quedó listo».'                 => false,
		'Revisé tus 11 páginas y encontré dos sin descripción.' => false,
	) as $text => $want ) {
		check( $want === ( '' !== $A::done_claim( $text ) ), 'A2: «' . $text . '» ' . ( $want ? 'da algo por hecho' : 'no afirma un cambio hecho' ) );
	}
	check( '' === $A::done_claim( 'Listo, tu página ya está publicada.', false ) && '' !== $A::done_claim( 'Ya quedó publicada.', false ), 'A2: sin las formas débiles, «listo» y «ya está» no cuentan; «quedó», sí' );
} else {
	check( false, 'A2: falta done_claim()' );
}
check( false !== strpos( $sys, 'No digas «listo», «quedó» ni «ya está»' ) && false !== strpos( $sys, 'ni des un enlace que no te devolvió una herramienta' ), 'A2: la regla está en las instrucciones' );

/* ---------------- P3: un resultado a medias ---------------- */
$GLOBALS['created'] = array(); $GLOBALS['element_runs'] = array();
$seen = array();
$GLOBALS['script'] = array(
	array( 'calls' => array( $call( 'digitalisimo-create-page', array( 'title' => 'Servicios nuevos' ) ) ) ),
	function () use ( $call ) {
		$id = end( $GLOBALS['created'] );
		$GLOBALS['trees'][ $id ] = array( array( 'id' => 'sec0001', 'elType' => 'e-div-block', 'elements' => array( array( 'id' => 'tit0001', 'elType' => 'widget', 'widgetType' => 'e-heading' ), array( 'id' => 'txt0001', 'elType' => 'widget', 'widgetType' => 'e-paragraph' ) ) ) );
		return array( 'calls' => array( $call( 'digitalisimo-manage-elements', array( 'post_id' => $id, 'operations' => array( array( 'action' => 'update', 'element_id' => 'tit0001', 'settings' => array( 'title' => 'Servicios' ) ), array( 'action' => 'update', 'element_id' => 'vie0009', 'settings' => array( 'title' => 'X' ) ), array( 'action' => 'update', 'element_id' => 'txt0001', 'settings' => array( 'text' => 'Texto' ) ) ) ) ) ) );
	},
	function ( $request ) use ( $toolmsgs, &$seen ) { $all = $toolmsgs( $request ); $seen = (array) json_decode( end( $all )['content'], true ); return 'Cambié el título y el texto; una de las tres partes no se pudo porque ya no existe.'; },
);
$ev   = $say( 'crea la página de servicios nuevos y ponle su título y su texto' );
$step = array_values( array_filter( $of( $ev, 'tool' ), function ( $e ) { return 'elementor/manage-elements' === $e['message']['ability']; } ) )[0]['message'] ?? array();
check( 'partial' === ( $step['status'] ?? '' ), 'P3: 2 de 3 operaciones hechas es «partial», no «ok»: ' . json_encode( array( $step['status'] ?? null, $step['detail'] ?? null ), JSON_UNESCAPED_UNICODE ) );
check( false !== strpos( (string) ( $step['detail'] ?? '' ), 'de 3 operaciones se hicieron 2 y 1 no' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), '«vie0009»' ), 'P3: la persona lee cuántas y cuál no: ' . ( $step['detail'] ?? '' ) );
check( 'partial' === ( $seen['estado'] ?? '' ) && array( 'hechas' => 2, 'fallidas' => 1 ) === ( $seen['parcial'] ?? null ) && false !== strpos( (string) ( $seen['nota'] ?? '' ), 'Resultado PARCIAL' ) && false !== strpos( (string) ( $seen['nota'] ?? '' ), 'no digas que quedó todo' ), 'P3: el modelo lo lee como parcial, con su cuenta: ' . json_encode( array( $seen['estado'] ?? null, $seen['parcial'] ?? null, $seen['nota'] ?? null ), JSON_UNESCAPED_UNICODE ) );
check( false !== strpos( (string) ( $seen['nota'] ?? '' ), 'digitalisimo-get-page-structure' ), 'P3: y cómo obtener los ids vigentes' );
if ( method_exists( $T, 'bulk' ) ) {
	$all_ok = $T::bulk( array( 'status' => 'ok', 'results' => array( array( 'index' => 0, 'status' => 'ok' ) ) ), array() );
	$save   = $T::bulk( array( 'status' => 'error', 'save_error' => 'No se pudo guardar.', 'results' => array( array( 'index' => 0, 'status' => 'ok' ), array( 'index' => 1, 'status' => 'error', 'code' => 'x', 'message' => 'y' ) ) ), array() );
	$other  = $T::bulk( array( 'results' => array( 'total' => 3 ) ), array() );
	check( null === $all_ok && null === $save && null === $other && null === $T::bulk( array( 'ok' => true ), array() ), 'P3: todo bien, un fallo al guardar u otra forma de resultado siguen como antes' );
	// Ninguna hecha: «no se aplicó nada» sólo donde una operación fallida no deja nada escrito; en otra herramienta por
	// lote una fila puede fallar después de crear algo, así que no se afirma.
	$rows = array( 'status' => 'error', 'results' => array( array( 'index' => 0, 'action' => 'create', 'status' => 'error', 'code' => 'save_failed', 'message' => 'Failed to save conditions.' ) ) );
	$atom = $T::bulk( $rows, array(), 'elementor/manage-elements' );
	$part = $T::bulk( $rows, array(), 'elementor/manage-site-parts' );
	check( ! empty( $atom['not_applied'] ) && empty( $part['not_applied'] ) && 'error' === ( $part['status'] ?? '' ) && false !== stripos( (string) ( $part['error'] ?? '' ), 'failed to save conditions' ), 'P3: con ninguna hecha, «no se aplicó nada» sólo en la herramienta donde es cierto: ' . json_encode( array( $atom, $part ), JSON_UNESCAPED_UNICODE ) );
} else {
	check( false, 'P3: falta bulk()' );
}

/* ---------------- E6: errores que orientan ---------------- */
// Un element_id que no existe, en el borrador propio: no es «desconocido», dice cuál y cómo corregirlo, y se corrige.
$draft = end( $GLOBALS['created'] );
$seen  = array();
$GLOBALS['element_runs'] = array();
$GLOBALS['script'] = array(
	array( 'calls' => array( $call( 'digitalisimo-manage-elements', array( 'post_id' => $draft, 'operations' => array( array( 'action' => 'update', 'element_id' => 'otr0123', 'settings' => array( 'title' => 'Nuevo' ) ) ) ) ) ) ),
	function ( $request ) use ( $toolmsgs, &$seen, $call, $draft ) {
		$all  = $toolmsgs( $request );
		$seen = (array) json_decode( end( $all )['content'], true );
		return array( 'calls' => array( $call( 'digitalisimo-manage-elements', array( 'post_id' => $draft, 'operations' => array( array( 'action' => 'update', 'element_id' => 'tit0001', 'settings' => array( 'title' => 'Nuevo' ) ) ) ) ) ) );
	},
	'Le puse el título nuevo.',
);
$ev = $say( 'cámbiale el título al borrador de servicios', (int) ( $ev[0]['id'] ?? 0 ) );
check( 'error' === ( $seen['estado'] ?? '' ) && empty( $seen['puede_haberse_aplicado'] ), 'E6: un element_id que no existe es un error claro, no «desconocido»: ' . json_encode( $seen, JSON_UNESCAPED_UNICODE ) );
check( false !== strpos( (string) ( $seen['error'] ?? '' ), '«otr0123»' ) && false !== strpos( (string) ( $seen['error'] ?? '' ), 'no existe en ese documento' ) && false !== strpos( (string) ( $seen['error'] ?? '' ), 'digitalisimo-get-page-structure' ) && false !== strpos( (string) ( $seen['error'] ?? '' ), 'No se aplicó nada' ), 'E6: dice cuál elemento, que no está en el documento, cómo obtener los ids vigentes y que no se aplicó nada: ' . ( $seen['error'] ?? '' ) );
check( 2 === count( $GLOBALS['element_runs'] ) && false !== strpos( $texts( $ev ), 'título nuevo' ), 'E6: y se corrige en el mismo turno (no queda retenido como «resultado desconocido»): ' . json_encode( $steps( $ev ), JSON_UNESCAPED_UNICODE ) );
// En una página publicada iría a tarjeta: se dice antes de mostrarla.
$GLOBALS['trees'][ $inicio ] = array( array( 'id' => 'ini0001', 'elType' => 'widget', 'widgetType' => 'e-heading' ) );
$GLOBALS['element_runs'] = array();
list( $ev, $made ) = $turn( 'cambia el encabezado de la página de inicio', array( array( 'text' => 'Te dejo el cambio.', 'calls' => array( $call( 'digitalisimo-manage-elements', array( 'post_id' => $inicio, 'operations' => array( array( 'action' => 'update', 'element_id' => 'ini0001', 'settings' => array( 'title' => 'A' ) ), array( 'action' => 'update', 'element_id' => 'zzz9999', 'settings' => array( 'title' => 'B' ) ) ) ) ) ) ), 'Uno de los elementos ya no existe: reviso la página y te lo vuelvo a proponer.' ) );
$st = $steps( $ev );
check( ! $of( $ev, 'confirm' ) && array() === $GLOBALS['element_runs'] && 'error' === ( $st[0][1] ?? '' ) && false !== strpos( (string) ( $st[0][2] ?? '' ), 'No se propuso' ) && false !== strpos( (string) ( $st[0][2] ?? '' ), '«zzz9999»' ), 'E6: con un id que no existe no se muestra la tarjeta: ' . json_encode( $st, JSON_UNESCAPED_UNICODE ) );
list( $ev, $made ) = $turn( 'ahora sí, cambia el encabezado de inicio', array( array( 'text' => 'Te dejo el cambio.', 'calls' => array( $call( 'digitalisimo-manage-elements', array( 'post_id' => $inicio, 'operations' => array( array( 'action' => 'update', 'element_id' => 'ini0001', 'settings' => array( 'title' => 'A' ) ) ) ) ) ) ) ) );
check( 1 === count( $of( $ev, 'confirm' ) ), 'E6: con ids que existen, la tarjeta sale como siempre' );
if ( method_exists( $T, 'missing_text' ) ) {
	check( false !== strpos( $T::missing_text( 'elementor_not_found', 'Post not found.', array( 'post_id' => 77 ) ), 'Esa página no existe' ) && false !== strpos( $T::missing_text( 'elementor_not_found', 'Parent element not found.', array( 'parent_id' => 'pad0001', 'element_id' => 'x' ) ), '«pad0001»' ) && '' === $T::missing_text( 'invalid_input', 'x', array() ), 'E6: la página o el contenedor que no existen se dicen igual; otros errores no cambian' );
	check( $T::not_applied( new WP_Error( 'elementor_not_found', 'Element not found.', array( 'status' => 404 ) ) ), 'E6: «no existe» no aplicó nada' );
	check( '' === $T::missing_text( 'elementor_not_found', 'Unknown widget type: e-carrusel.', array( 'widget_type' => 'e-carrusel' ) ) && '' === $T::missing_text( 'elementor_not_found', 'Components not found: 12, 13.', array() ) && '' === $T::missing_text( 'elementor_not_found', 'Component not found.', array( 'component_id' => 12 ) ), 'E6: el «no existe» de otra cosa (un tipo de widget, un componente) conserva su propio mensaje' );
} else {
	check( false, 'E6: falta missing_text()' );
}
// «Ya estaba así» no es un error: sin tarjeta, como una consulta «sin cambios».
$seen = array();
list( $ev, $made ) = $turn( 'pon Abierto en el aviso', array( array( 'calls' => array( $call( 'demo-set-banner', array( 'text' => 'Abierto' ) ) ) ), function ( $request ) use ( $toolmsgs, &$seen ) { $all = $toolmsgs( $request ); $seen = (array) json_decode( end( $all )['content'], true ); return 'Tu aviso ya decía «Abierto»: no hubo que cambiar nada.'; } ) );
$st = $steps( $ev );
check( 'ok' === ( $st[0][1] ?? '' ) && 'ok' === ( $seen['estado'] ?? '' ) && true === ( $seen['datos']['sin_cambios'] ?? null ) && false !== strpos( (string) ( $seen['datos']['mensaje'] ?? '' ), 'ya tiene ese texto' ) && ! isset( $seen['error'] ), 'E6: «ya estaba así» vuelve como «sin cambios», no como error: ' . json_encode( $seen, JSON_UNESCAPED_UNICODE ) );
check( ! $of( $ev, 'confirm' ) && 2 === count( $made ), 'E6: sin tarjeta y sin repetir la respuesta' );
list( $ev, $made ) = $turn( 'cambia el aviso pero sin texto', array( array( 'calls' => array( $call( 'demo-set-banner', array( 'text' => '' ) ) ) ), 'Falta el texto del aviso: ¿cuál le pongo?' ) );
check( 'error' === ( $steps( $ev )[0][1] ?? '' ), 'E6: lo que de verdad falta sigue siendo un error' );

/* ---------------- G5: componentes ---------------- */
check( $T::not_applied( new WP_Error( 'non_atomic_element_in_component', 'Components require atomic elements only.', array( 'status' => 422 ) ) ), 'G5: el rechazo de un componente con piezas que no admite no aplicó nada (no es «desconocido»)' );
$GLOBALS['trees'][ $contacto ] = array(
	array( 'id' => 'cla0001', 'elType' => 'container', 'elements' => array( array( 'id' => 'cla0002', 'elType' => 'widget', 'widgetType' => 'heading' ) ) ),
	array( 'id' => 'ato0001', 'elType' => 'e-div-block', 'elements' => array( array( 'id' => 'ato0002', 'elType' => 'widget', 'widgetType' => 'e-heading' ) ) ),
);
$GLOBALS['component_runs'] = array();
list( $ev, $made ) = $turn( 'haz que este bloque de contacto se repita en todas las páginas', array( array( 'text' => 'Te lo dejo para confirmar.', 'calls' => array( $call( 'digitalisimo-manage-component', array( 'action' => 'create', 'title' => 'Bloque de contacto', 'source_post_id' => $contacto, 'element_id' => 'cla0001' ) ) ) ), 'Ese bloque está hecho con piezas que no se pueden repetir así; puedo rehacerlo o dejarlo como está.' ) );
$st = $steps( $ev );
check( ! $of( $ev, 'confirm' ) && array() === $GLOBALS['component_runs'] && 'error' === ( $st[0][1] ?? '' ) && false !== strpos( (string) ( $st[0][2] ?? '' ), 'sólo admite piezas del constructor nuevo' ), 'G5: un componente a partir de piezas que no admite se dice ANTES de la tarjeta: ' . json_encode( $st, JSON_UNESCAPED_UNICODE ) );
list( $ev, $made ) = $turn( 'entonces repite el otro bloque', array( array( 'text' => 'Te lo dejo para confirmar.', 'calls' => array( $call( 'digitalisimo-manage-component', array( 'action' => 'create', 'title' => 'Bloque nuevo', 'source_post_id' => $contacto, 'element_id' => 'ato0001' ) ) ) ) ) );
check( 1 === count( $of( $ev, 'confirm' ) ), 'G5: con piezas del constructor nuevo, la tarjeta sale como siempre' );
list( $ev, $made ) = $turn( 'y repite también este otro', array( array( 'text' => 'Te lo dejo para confirmar.', 'calls' => array( $call( 'digitalisimo-manage-component', array( 'action' => 'create', 'title' => 'Otro', 'source_post_id' => $contacto, 'element_id' => 'noexiste' ) ) ) ), 'Ese elemento ya no está en la página.' ) );
check( ! $of( $ev, 'confirm' ) && false !== strpos( (string) ( $steps( $ev )[0][2] ?? '' ), 'no existe en ese documento' ), 'G5: y un elemento de origen que no existe, también antes de la tarjeta' );
check( method_exists( $T, 'non_atomic' ) && array( 'container', 'heading' ) === $T::non_atomic( array( $GLOBALS['trees'][ $contacto ][0] ) ) && array() === $T::non_atomic( array( $GLOBALS['trees'][ $contacto ][1] ) ), 'G5: las piezas que un componente no admite' );

/* ---------------- R7: las reglas de las instrucciones y de la herramienta de errores ---------------- */
$sys = Digitalisimo_AI_Assistant::system_prompt();
foreach ( array( '«Error 500», «error crítico» o pantalla en blanco', 'en CADA reclamo, no una vez por conversación', 'pide la dirección y la hora', 'No afirmes la causa sin un error que la muestre', 'subir la memoria o escribir al hosting como primera respuesta', 'sin nombres de proveedores ni el error en inglés', 'el dato técnico, aparte' ) as $piece ) {
	check( false !== strpos( $sys, $piece ), 'R7: las instrucciones dicen «' . $piece . '»' );
}
$errors = $T::catalog()['digitalisimo-tools/php-errors']['description'] ?? '';
check( 0 === strpos( $errors, 'Consúltala en CADA reclamo' ) && false !== strpos( $errors, 'la dirección exacta y la hora' ) && false !== strpos( $errors, 'subir la memoria' ) && false !== strpos( $errors, 'sin nombres de proveedores' ) && false !== strpos( $errors, 'Los últimos errores fatales' ) && strlen( $errors ) <= 2100, 'R7: la herramienta de errores que ve el Asistente lleva la regla al principio de su descripción: ' . $errors );
$real = dirname( __DIR__ ) . '/digitalisimo-tools/includes/class-php-errors.php';
if ( preg_match( "/'description'\s*=> '(Los últimos errores[^\n]*)',\n/u", (string) file_get_contents( $real ), $m ) ) {
	$note = $T::DESCRIPTION_NOTES['digitalisimo-tools/php-errors'] ?? '';
	check( '' !== $note && mb_strlen( $note . ' ' . stripslashes( $m[1] ) ) <= 2000, 'R7: con la nota, la descripción real de la herramienta cabe entera (' . mb_strlen( $note . ' ' . stripslashes( $m[1] ) ) . ' de 2000)' );
} else {
	check( false, 'R7: no encontré la descripción de la herramienta de errores' );
}
check( false !== strpos( $sys, 'No repitas en cada mensaje la lista de pendientes' ) && false !== strpos( $sys, '«si quieres sigo» cuando ya te lo pidieron: sigue' ), 'R7: no repetir pendientes ni ofrecer seguir cuando ya se lo pidieron' );
// Lo de una herramienta que no todos los sitios tienen va sólo donde existe (y la parte fija no cambia entre peticiones).
check( false === strpos( $sys, 'Guías de Skydropx' ) && false === strpos( $sys, 'cotización de prueba' ) && false !== strpos( $sys, 'Revisar no pide permiso ni confirmación' ), 'R7: sin la herramienta de paquetería, sus líneas no van en las instrucciones (las generales, sí)' );
$before = Digitalisimo_AI_Assistant::system_parts()['fixed'];
wp_register_ability( 'digitalisimo-woo/skydropx', array( 'label' => 'Envíos', 'category' => 'digitalisimo-woo', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'action' => array( 'type' => 'string', 'enum' => array( 'status' ) ) ) ), 'permission_callback' => $can, 'execute_callback' => function () { return array(); }, 'meta' => $ab_meta( true, false ) ) );
$with = Digitalisimo_AI_Assistant::system_parts()['fixed'];
check( false !== strpos( $with, 'cotización de prueba' ) && false !== strpos( $with, 'Guías de Skydropx' ) && false !== strpos( $with, 'Ejemplo: «Revisé Skydropx' ) && $with === Digitalisimo_AI_Assistant::system_parts()['fixed'] && strlen( $with ) > strlen( $before ), 'R7: con ella, van (y la parte fija es la misma en cada petición de ese sitio)' );

echo "Asistente IA, fallas 3: $checks comprobaciones correctas.\n";
