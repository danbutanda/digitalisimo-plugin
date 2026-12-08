<?php
/**
 * IA Tools · tope de lecturas de estructura de una misma página en un turno (conversación real de un sitio, IA Tools
 * 1.0.105: al pedir rediseñar la portada, el modelo leyó la página rama por rama, 72 lecturas de estructura en un turno,
 * porque la nota de contenido_omitido le decía «pide cada uno»; llegó a MAX_CALLS y dejó el borrador a medias). Sin
 * WordPress y con el modelo simulado (`digitalisimo_ai_assistant_pre_model`):
 *   L1  la nota de contenido_omitido (TREE_CONTENT_NOTE) ya no manda a pedir cada uno: sólo las ramas que va a cambiar,
 *       y para los textos read-page-text (una llamada); sigue diciendo que no se usa un id que no se vio;
 *   L2  desde la lectura READS_NOTE_AT de una página en el turno, el resultado de verdad llega con una nota que dice
 *       cuántas lleva y que haga los cambios con lo leído; antes, sin esa nota;
 *   L3  desde la READS_STOP_AT ya no se consulta: `skipped` (no cuenta como falla en la revisión) con una nota que
 *       dice que ya leyó suficiente, read-page-text para los textos o preguntar qué sección;
 *   L4  los reúsos de la misma lectura (same_read) no suman; otra página lleva su propia cuenta;
 *   L5  un mensaje nuevo de la persona reinicia la cuenta; el resumen de la parte vieja no es un mensaje de la persona;
 *   L6  un cambio en el turno también la reinicia: confirmado con el botón de la tarjeta (rest_confirm, sin mensaje de
 *       la persona) o un borrador propio; leer, editar y volver a leer no se bloquea;
 *   L7  las lecturas que quedaron para después (sin tiempo en el tramo) respetan la nota y el tope al correr al
 *       continuar (run_later);
 *   L8  una lectura que dio error cuenta (se consultó igual);
 *   L9  las notas nombran read-page-text como lo ve el modelo, y sólo si el sitio la tiene.
 * Falla con el código de main d3aeb427 (IA Tools 1.0.105). Uso: php tests/ia-assistant-lecturas.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '', 'cache', 'review' ) as $part ) require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-site-reader.php';
function rest_get_authenticated_app_password() { return null; }

$A = 'Digitalisimo_AI_Assistant';
$T = 'Digitalisimo_AI_Assistant_Tools';
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
$can = function () { return current_user_can( 'edit_posts' ); };

/* ---------------- L1: la nota de contenido_omitido ---------------- */
$note = defined( $T . '::TREE_CONTENT_NOTE' ) ? constant( $T . '::TREE_CONTENT_NOTE' ) : '';
check( '' !== $note && false === strpos( $note, 'pide cada uno' ), 'L1: TREE_CONTENT_NOTE ya no dice «pide cada uno»: ' . $note );
check( false !== strpos( $note, 'read-page-text' ) && false !== strpos( $note, 'Nunca uses un id que no viste' ) && false !== strpos( $note, 'element_id' ), 'L1: dice que los textos van con read-page-text, cómo pedir una rama y que no se usa un id que no se vio: ' . $note );
check( false === strpos( (string) constant( $T . '::TREE_NOTE' ), 'pide cada uno' ) && false !== strpos( (string) constant( $T . '::TREE_NOTE' ), 'Nunca uses un id que no viste' ), 'L1: TREE_NOTE tampoco manda a leerlo todo' );

/* ---------------- Dos páginas pequeñas: cada widget es una rama que se puede pedir ---------------- */
$page = function ( $prefix, $n ) {
	$out = array();
	for ( $i = 1; $i <= $n; $i++ ) $out[] = array( 'id' => $prefix . $i, 'elType' => 'widget', 'widgetType' => 'e-paragraph', 'version' => 4, 'title' => 'Párrafo', 'settings' => array( 'paragraph' => 'Texto ' . $i ) );
	return $out;
};
$GLOBALS['pages'] = array( 20 => $page( 'a', 80 ), 30 => $page( 'b', 10 ) );
$GLOBALS['structure_calls'] = array();
wp_register_ability( 'elementor/get-page-structure', array( 'label' => 'Estructura de página', 'description' => 'Returns a lean Elementor element tree skeleton. Optionally scope to a subtree via element_id.', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'element_id' => array( 'type' => 'string' ), 'include_content' => array( 'type' => 'boolean' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) {
	$GLOBALS['structure_calls'][] = $in;
	$nodes = $GLOBALS['pages'][ (int) $in['post_id'] ] ?? null;
	if ( ! $nodes ) return new WP_Error( 'not_found', 'Post not found.', array( 'status' => 404 ) );
	if ( empty( $in['element_id'] ) ) return array( 'elements' => $nodes );
	foreach ( $nodes as $node ) if ( $node['id'] === $in['element_id'] ) return array( 'elements' => array( $node ) );
	return new WP_Error( 'element_not_found', 'Element not found.', array( 'status' => 404 ) );
}, 'meta' => array( 'annotations' => array( 'readonly' => true, 'destructive' => false ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) ) ) );
// Un cambio con tarjeta y uno sin ella (un borrador propio).
add_filter( 'digitalisimo_ai_assistant_trusted_prefixes', function ( $p ) { $p[] = 'demo/'; return $p; } );
$public = array( 'annotations' => array( 'readonly' => false, 'destructive' => false ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) );
wp_register_ability( 'demo/create-note', array( 'label' => 'Crear una nota', 'category' => 'demo', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'title' => array( 'type' => 'string' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) { $GLOBALS['created_notes'][] = $in; return array( 'id' => 7 ); }, 'meta' => $public ) );
wp_register_ability( 'elementor/create-page', array( 'label' => 'Crear página', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'title' => array( 'type' => 'string' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) { $id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => $in['title'] ?? 'Sin título', 'post_name' => 'borrador-' . count( $GLOBALS['posts'] ) ) ); return array( 'id' => $id, 'status' => 'draft' ); }, 'meta' => $public ) );
Digitalisimo_AI_Assistant_Ability::register();
check( isset( Digitalisimo_AI_Assistant_Tools::catalog()['digitalisimo-ia/read-page-text'] ), 'El sitio de la prueba tiene read-page-text' );

$GLOBALS['script'] = array(); $GLOBALS['model_calls'] = array();
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['model_calls'][] = $request; $next = $GLOBALS['script'] ? array_shift( $GLOBALS['script'] ) : 'Listo.'; return $next instanceof Closure ? $next( $request ) : $next; }, 10, 2 );
$req   = function ( array $params = array() ) { return new WP_REST_Request( $params, array( 'X-Digitalisimo-Assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) ); };
$say   = function ( $text, $conversation = 0 ) use ( $req ) { $r = Digitalisimo_AI_Assistant::rest_message( $req( array_filter( array( 'message' => $text, 'conversation' => $conversation ) ) ) ); check( $r instanceof WP_REST_Response, 'La ruta responde con eventos' ); return $r->data['events']; };
$call  = function ( $post, $element = '' ) { static $n = 0; return array( 'id' => 'toolu_l' . ( ++$n ), 'name' => 'digitalisimo-get-page-structure', 'input' => array_filter( array( 'post_id' => $post, 'element_id' => $element, 'include_content' => '' !== $element ) ) ); };
// Los resultados de estructura del último turno, como los guarda la conversación (estado, nota, error).
$turn  = function ( $cid ) {
	$conv = Digitalisimo_AI_Assistant_History::get( $cid, 1 );
	$out  = array();
	foreach ( $conv['messages'] as $m ) {
		if ( 'user' === $m['role'] ) $out = array();
		if ( 'tool' === $m['role'] ) $out[] = json_decode( (string) $m['content'], true ) + array( 'status' => $m['status'] );
	}
	return $out;
};
$NOTE_AT = defined( $A . '::READS_NOTE_AT' ) ? constant( $A . '::READS_NOTE_AT' ) : 12;
$STOP_AT = defined( $A . '::READS_STOP_AT' ) ? constant( $A . '::READS_STOP_AT' ) : 25;
check( 12 === $NOTE_AT && 25 === $STOP_AT && defined( $A . '::READS_NOTE_AT' ) && defined( $A . '::READS_STOP_AT' ), 'Los topes son constantes: nota desde la 12.ª y sin consultar desde la 25.ª' );

/* ---------------- L2, L3 y L4: una página leída rama por rama en un turno ---------------- */
// Paso 1: la página entera y a1..a4 (5 lecturas), luego la misma a1 diez veces (reúsos: no suman), luego a5..a10
// (lecturas 6 a 11), a11 (la 12.ª), a12..a23 (13.ª a 24.ª), a24 y a25 (25.ª y 26.ª: ya no se consultan) y una de la
// página 30 (su primera lectura). Paso 2: otra rama de la página 20 (también se salta) y otra de la 30.
$steps = array( $call( 20 ) );
for ( $i = 1; $i <= 4; $i++ ) $steps[] = $call( 20, 'a' . $i );
for ( $i = 1; $i <= 10; $i++ ) $steps[] = $call( 20, 'a1' );
for ( $i = 5; $i <= 25; $i++ ) $steps[] = $call( 20, 'a' . $i );
$steps[] = $call( 30, 'b1' );
$GLOBALS['script'] = array( array( 'calls' => $steps ), array( 'calls' => array( $call( 20, 'a40' ), $call( 30, 'b2' ) ) ), 'Listo.' );
$ev  = $say( 'rediseña la portada' );
$cid = $ev[0]['id'];
$res = $turn( $cid );
$p20 = array_values( array_filter( $GLOBALS['structure_calls'], function ( $in ) { return 20 === (int) $in['post_id']; } ) );
check( 39 === count( $res ), 'Se guardaron los 39 resultados del turno (' . count( $res ) . ')' );
check( 24 === count( $p20 ), 'L3: de la página 20 sólo se consultaron 24 lecturas; desde la 25.ª ya no (' . count( $p20 ) . ')' );
$real = array_values( array_filter( array_slice( $res, 0, 36 ), function ( $r ) { return false === strpos( (string) ( $r['nota'] ?? '' ), 'mismo resultado' ); } ) );
check( 26 === count( $real ), 'L4: los diez reúsos de a1 llegaron como reúso (' . ( 36 - count( $real ) ) . ')' );
$noted = array_map( function ( $r ) { return false !== strpos( (string) ( $r['nota'] ?? '' ), 'Llevas' ); }, $real );
check( ! in_array( true, array_slice( $noted, 0, 11 ), true ), 'L2/L4: hasta la 11.ª no hay nota de tope (los reúsos no sumaron): ' . json_encode( array_slice( $noted, 0, 11 ) ) );
check( 'ok' === ( $real[11]['estado'] ?? '' ) && false !== strpos( (string) ( $real[11]['nota'] ?? '' ), 'Llevas 12 lecturas de esta página en este turno' ) && false !== strpos( (string) ( $real[11]['nota'] ?? '' ), 'digitalisimo-ia-read-page-text' ) && false === strpos( (string) ( $real[11]['nota'] ?? '' ), 'digitalisimo-ia/read-page-text' ) && isset( $real[11]['datos'] ), 'L2: la 12.ª llega con su resultado de verdad y la nota: ' . json_encode( $real[11] ?? null, JSON_UNESCAPED_UNICODE ) );
check( 'ok' === ( $real[23]['estado'] ?? '' ) && false !== strpos( (string) ( $real[23]['nota'] ?? '' ), 'Llevas 24 lecturas' ), 'L2: la 24.ª también, con su cuenta: ' . ( $real[23]['nota'] ?? '' ) );
$stop = $real[24] ?? array();
check( 'skipped' === ( $stop['status'] ?? '' ) && 'skipped' === ( $stop['estado'] ?? '' ) && ! isset( $stop['datos'] ) && false !== strpos( (string) ( $stop['error'] ?? '' ), 'suficiente' ) && false !== strpos( (string) ( $stop['error'] ?? '' ), 'digitalisimo-ia-read-page-text' ) && false !== strpos( (string) ( $stop['error'] ?? '' ), 'qué sección' ), 'L3: la 25.ª no se consulta: skipped, con lo que debe hacer: ' . json_encode( $stop, JSON_UNESCAPED_UNICODE ) );
check( 'skipped' === ( $real[25]['status'] ?? '' ), 'L3: la 26.ª tampoco' );
$b1 = $res[36] ?? array();
check( 'ok' === ( $b1['estado'] ?? '' ) && 'b1' === ( $b1['datos']['elements'][0]['id'] ?? '' ) && ! isset( $b1['nota'] ), 'L4: la página 30 lleva su propia cuenta: su primera lectura corre sin nota: ' . json_encode( $b1, JSON_UNESCAPED_UNICODE ) );
check( 'skipped' === ( $res[37]['status'] ?? '' ), 'L3: en el paso siguiente, otra rama de la página 20 tampoco' );
$b2 = $res[38] ?? array();
check( 'ok' === ( $b2['estado'] ?? '' ) && 'b2' === ( $b2['datos']['elements'][0]['id'] ?? '' ), 'L4: y la segunda de la página 30 sí: ' . json_encode( $b2, JSON_UNESCAPED_UNICODE ) );
// En la revisión de conversaciones, lo que se saltó no es una falla.
$analyze = new ReflectionMethod( 'Digitalisimo_AI_Assistant_Review', 'analyze' );
if ( PHP_VERSION_ID < 80100 ) $analyze->setAccessible( true );
$sum = $analyze->invoke( null, Digitalisimo_AI_Assistant_History::get( $cid, 1 )['messages'], array() );
check( 0 === $sum['tool_failures'] && 0 === $sum['denied'] && 0 === $sum['cannot'], 'L3: en la revisión no cuentan como falla ni «no puedo»: ' . json_encode( array( $sum['tool_failures'], $sum['denied'], $sum['cannot'] ) ) );

/* ---------------- L5: un mensaje nuevo de la persona reinicia la cuenta ---------------- */
$GLOBALS['structure_calls'] = array();
$GLOBALS['script'] = array( array( 'calls' => array( $call( 20, 'a50' ), $call( 20, 'a51' ) ) ), 'Listo.' );
$say( 'ahora cambia el pie de la portada', $cid );
$res = $turn( $cid );
check( 2 === count( $res ) && 2 === count( $GLOBALS['structure_calls'] ) && 'ok' === ( $res[0]['estado'] ?? '' ) && ! isset( $res[0]['nota'] ) && ! isset( $res[1]['nota'] ), 'L5: en el turno nuevo la página 20 se lee otra vez, sin nota: ' . json_encode( $res, JSON_UNESCAPED_UNICODE ) );
// El resumen de la parte vieja (role summary) va al principio, como lo deja History::trim(): lo del turno anterior
// no suma, y el resumen tampoco cuenta como mensaje de la persona.
$count = new ReflectionMethod( $A, 'structure_reads' );
if ( PHP_VERSION_ID < 80100 ) $count->setAccessible( true );
$pair = function ( $id, $post, $status = 'ok', $kind = 'read', $ability = 'elementor/get-page-structure' ) { return array( array( 'role' => 'assistant', 'text' => '', 'calls' => array( array( 'id' => $id, 'ability' => $ability, 'input' => array( 'post_id' => $post, 'element_id' => 'x' . $id ) ) ) ), array( 'role' => 'tool', 'call' => $id, 'ability' => $ability, 'kind' => $kind, 'status' => $status, 'content' => '{}' ) ); };
$msgs = array_merge( array( array( 'role' => 'summary', 'text' => 'Lo que se dijo antes.' ), array( 'role' => 'user', 'text' => 'mira la portada' ) ), $pair( 'r1', 70 ), $pair( 'r2', 70 ), array( array( 'role' => 'user', 'text' => 'rediseña' ) ), $pair( 'r3', 70 ), $pair( 'r4', 70 ), $pair( 'r5', 70 ) );
check( 3 === $count->invoke( null, array( 'messages' => $msgs ), 70 ), 'L5: con el resumen al principio, sólo cuenta el turno en curso (' . $count->invoke( null, array( 'messages' => $msgs ), 70 ) . ')' );
$only = array_merge( array( array( 'role' => 'summary', 'text' => 'Lo que se dijo antes.' ), array( 'role' => 'user', 'text' => 'rediseña' ) ), $pair( 'r1', 70 ), $pair( 'r2', 70 ) );
check( 2 === $count->invoke( null, array( 'messages' => $only ), 70 ), 'L5: el turno en curso justo tras el resumen cuenta entero' );
check( 0 === $count->invoke( null, array( 'messages' => $msgs ), 71 ), 'L5: otra página no suma' );
// L8: una lectura que dio error cuenta; un cambio que no salió (error, cancelado) no reinicia.
$err = array_merge( array( array( 'role' => 'user', 'text' => 'rediseña' ) ), $pair( 'e1', 70, 'error' ), $pair( 'e2', 70 ), $pair( 'w1', 0, 'error', 'write', 'demo/create-note' ), $pair( 'w2', 0, 'cancelled', 'write', 'demo/create-note' ) );
check( 2 === $count->invoke( null, array( 'messages' => $err ), 70 ), 'L8: la lectura con error cuenta, y un cambio fallido o cancelado no reinicia (' . $count->invoke( null, array( 'messages' => $err ), 70 ) . ')' );

/* ---------------- L8 en una conversación: once lecturas con error y la 12.ª lleva la nota ---------------- */
$steps = array();
for ( $i = 1; $i <= 11; $i++ ) $steps[] = $call( 20, 'no-existe-' . $i );
$steps[] = $call( 20, 'a60' );
$GLOBALS['script'] = array( array( 'calls' => $steps ), 'Listo.' );
$ev  = $say( 'revisa la portada' );
$res = $turn( $ev[0]['id'] );
check( 'error' === ( $res[0]['status'] ?? '' ) && 'ok' === ( $res[11]['estado'] ?? '' ) && false !== strpos( (string) ( $res[11]['nota'] ?? '' ), 'Llevas 12 lecturas' ), 'L8: tras once lecturas con error, la 12.ª lleva la nota: ' . json_encode( array( $res[0]['status'] ?? null, $res[11]['nota'] ?? null ), JSON_UNESCAPED_UNICODE ) );

/* ---------------- L6: un cambio confirmado con el botón reinicia la cuenta ---------------- */
$steps = array();
for ( $i = 1; $i <= 24; $i++ ) $steps[] = $call( 20, 'a' . $i );
$steps[] = array( 'id' => 'toolu_nota1', 'name' => 'demo-create-note', 'input' => array( 'title' => 'Aviso' ) );
$GLOBALS['script'] = array( array( 'calls' => $steps ) );
$GLOBALS['structure_calls'] = array();
$ev   = $say( 'lee la portada y crea un aviso' );
$cid  = $ev[0]['id'];
$card = array_values( array_filter( $ev, function ( $e ) { return 'confirm' === $e['type']; } ) )[0]['action'] ?? array();
check( '' !== ( $card['id'] ?? '' ) && 24 === count( $GLOBALS['structure_calls'] ), 'L6: 24 lecturas y el cambio espera en su tarjeta (' . count( $GLOBALS['structure_calls'] ) . ')' );
$GLOBALS['script'] = array( array( 'calls' => array( $call( 20, 'a70' ), $call( 20, 'a71' ) ) ), 'Listo.' );
$r = Digitalisimo_AI_Assistant::rest_confirm( $req( array( 'conversation' => $cid, 'action' => $card['id'] ?? '', 'decision' => 'approve' ) ) );
check( $r instanceof WP_REST_Response && 1 === count( $GLOBALS['created_notes'] ?? array() ), 'L6: confirmado con el botón, el cambio se hizo' );
$res  = $turn( $cid );
$tail = array_slice( $res, -2 );
check( 26 === count( $GLOBALS['structure_calls'] ) && 'ok' === ( $tail[0]['estado'] ?? '' ) && 'ok' === ( $tail[1]['estado'] ?? '' ) && ! isset( $tail[0]['nota'] ) && ! isset( $tail[1]['nota'] ), 'L6: tras confirmar con el botón (sin mensaje de la persona), las lecturas vuelven a correr, sin nota: ' . json_encode( $tail, JSON_UNESCAPED_UNICODE ) );

/* ---------------- L6: un borrador propio entre lecturas reinicia la cuenta ---------------- */
$steps = array();
for ( $i = 1; $i <= 24; $i++ ) $steps[] = $call( 20, 'a' . ( 100 - $i ) );
$GLOBALS['script'] = array( array( 'calls' => $steps ), array( 'calls' => array( array( 'id' => 'toolu_borr1', 'name' => 'digitalisimo-create-page', 'input' => array( 'title' => 'Portada nueva' ) ) ) ), array( 'calls' => array( $call( 20, 'a1' ) ) ), 'Listo.' );
$GLOBALS['structure_calls'] = array();
$ev   = $say( 'lee la portada, haz el borrador y vuelve a leer' );
$res  = $turn( $ev[0]['id'] );
$last = end( $res );
check( 26 === count( $res ) && 'ok' === ( $res[24]['status'] ?? '' ) && 25 === count( $GLOBALS['structure_calls'] ) && 'ok' === ( $last['estado'] ?? '' ) && ! isset( $last['nota'] ), 'L6: tras el borrador, la lectura siguiente corre, sin nota: ' . json_encode( array( count( $GLOBALS['structure_calls'] ), $res[24]['status'] ?? null, $last ), JSON_UNESCAPED_UNICODE ) );

/* ---------------- L7: las lecturas diferidas respetan la nota y el tope al continuar ---------------- */
// Sin tiempo en el tramo, 16 lecturas quedan para después; antes de continuar, el turno ya tenía 11 lecturas de esa
// página (se agregan a la conversación guardada): al correr, la primera es la 12.ª (con nota) y desde la 14.ª diferida
// (la 25.ª del turno) ya no se consultan.
add_filter( 'digitalisimo_ai_assistant_turn_budget', function () { return 0; } );
$steps = array();
for ( $i = 1; $i <= 16; $i++ ) $steps[] = $call( 20, 'a' . ( 20 + $i ) );
$GLOBALS['script'] = array( array( 'calls' => $steps ) );
$GLOBALS['structure_calls'] = array();
$ev  = $say( 'lee la portada sin prisa' );
$cid = $ev[0]['id'];
remove_all_filters( 'digitalisimo_ai_assistant_turn_budget' );
$res = $turn( $cid );
check( 16 === count( $res ) && array() === $GLOBALS['structure_calls'] && 16 === count( array_filter( $res, function ( $r ) { return 'skipped' === $r['status'] && false !== strpos( (string) ( $r['error'] ?? '' ), 'al continuar' ); } ) ), 'L7: sin tiempo, las 16 quedan para después' );
$conv = Digitalisimo_AI_Assistant_History::get( $cid, 1, true );
$at   = 0;
foreach ( $conv['messages'] as $k => $m ) if ( 'user' === $m['role'] ) $at = $k + 1;
$fake = array();
for ( $i = 1; $i <= 11; $i++ ) $fake = array_merge( $fake, $pair( 'antes' . $i, 20 ) );
array_splice( $conv['messages'], $at, 0, $fake );
Digitalisimo_AI_Assistant_History::save( $conv );
$GLOBALS['script'] = array( 'Listo.' );
Digitalisimo_AI_Assistant::rest_continue( $req( array( 'conversation' => $cid ) ) );
$res = array_slice( $turn( $cid ), 11 );
check( 13 === count( $GLOBALS['structure_calls'] ), 'L7: al continuar corren sólo 13 (de la 12.ª a la 24.ª del turno): ' . count( $GLOBALS['structure_calls'] ) );
check( 'ok' === ( $res[0]['estado'] ?? '' ) && false !== strpos( (string) ( $res[0]['nota'] ?? '' ), 'Llevas 12 lecturas' ) && 'ok' === ( $res[12]['estado'] ?? '' ), 'L7: la primera diferida es la 12.ª, con la nota: ' . json_encode( $res[0] ?? null, JSON_UNESCAPED_UNICODE ) );
check( 'skipped' === ( $res[13]['status'] ?? '' ) && false !== strpos( (string) ( $res[13]['error'] ?? '' ), 'suficiente' ) && false === strpos( (string) ( $res[13]['error'] ?? '' ), 'al continuar' ) && 'skipped' === ( $res[15]['status'] ?? '' ), 'L7: desde la 25.ª del turno ya no se consultan: ' . json_encode( $res[13] ?? null, JSON_UNESCAPED_UNICODE ) );

/* ---------------- L9: read-page-text sólo si el sitio la tiene, con el nombre que ve el modelo ---------------- */
$rn = new ReflectionMethod( $A, 'reads_note' );
$rs = new ReflectionMethod( $A, 'reads_stop' );
if ( PHP_VERSION_ID < 80100 ) { $rn->setAccessible( true ); $rs->setAccessible( true ); }
$without = $rn->invoke( null, array( 'status' => 'ok' ), 12, array() );
$stopped = $rs->invoke( null, 25, array() );
check( false !== strpos( $without['note'], 'Llevas 12' ) && false === strpos( $without['note'], 'read-page-text' ) && false === strpos( $stopped['error'], 'read-page-text' ) && false !== strpos( $stopped['error'], 'qué sección' ), 'L9: sin read-page-text en el sitio no se recomienda: ' . $without['note'] . ' | ' . $stopped['error'] );

echo "OK ia-assistant-lecturas: {$checks} comprobaciones\n";
