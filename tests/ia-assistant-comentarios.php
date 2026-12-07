<?php
/**
 * IA Tools · el Asistente modera los comentarios uno por uno o varios elegidos (pedido del dueño del 2026-12-04: «el
 * Asistente debe poder hacer todo», sin mandar a la persona a hacerlo a mano). La protección de comentarios de
 * Seguridad sólo actúa en lote (limpieza masiva, cerrar en todo el sitio); `digitalisimo-ia/comments` hace lo de cada
 * día, con su tarjeta en llano y deshacer. Sin WordPress y con el modelo simulado:
 *   K1  la herramienta se ofrece al modelo, la ofrece el MCP del sitio y las instrucciones la nombran;
 *   K2  buscar por autor, por un pedazo del texto o por la entrada sólo lee (sin tarjeta) y lo dice en llano: quién,
 *       en qué entrada y el inicio del texto, sin correos ni IP; nunca trae notas de pedidos;
 *   K3  aprobar uno: la tarjeta en llano (quién, dónde, el inicio), nada cambia antes de «Sí», y deshacer lo regresa;
 *   K4  un filtro que coincide con varios: pregunta cuál; con los elegidos, o «todos», sí; deshacer los regresa todos;
 *   K5  desaprobar, marcar como spam y quitarlo (vuelve a como estaba), mandar a la papelera y sacarlo;
 *   K6  responder como la persona: queda como respuesta suya, aprobada; deshacer la quita; si ya le respondieron, no;
 *   K7  corregir el texto, y deshacerlo; si alguien lo cambió después, no se pisa;
 *   K8  permisos: sin moderar comentarios no hay herramienta; sin permiso sobre ese comentario, sin tarjeta;
 *   K9  deshacer no pisa: si alguien cambió el estado después, no deshace;
 *   K10 con la papelera apagada en el sitio, «a la papelera» no se hace (lo borraría para siempre).
 * Falla con el código de main 7e858ea4 (IA Tools 1.0.92). Uso: php tests/ia-assistant-comentarios.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '' ) as $part ) {
	require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
}
// Con el código anterior la clase no existe: la prueba sigue hasta sus comprobaciones, que fallan.
$file = dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-comments.php';
if ( file_exists( $file ) ) {
	require $file;
}
function rest_get_authenticated_app_password() { return null; }
if ( ! defined( 'DAY_IN_SECONDS' ) ) define( 'DAY_IN_SECONDS', 86400 );

/* ---------------- Comentarios, como WordPress ---------------- */
$GLOBALS['comments'] = array(); $GLOBALS['cmeta'] = array(); $GLOBALS['next_comment'] = 1;
function add_test_comment( $post, $author, $text, $status = '0', $type = 'comment', $parent = 0, $user = 0 ) {
	$id = $GLOBALS['next_comment']++;
	$GLOBALS['comments'][ $id ] = (object) array( 'comment_ID' => (string) $id, 'comment_post_ID' => (string) $post, 'comment_author' => $author, 'comment_author_email' => strtolower( str_replace( ' ', '', $author ) ) . '@correo.test', 'comment_author_IP' => '10.0.0.' . $id, 'comment_content' => $text, 'comment_approved' => $status, 'comment_type' => $type, 'comment_parent' => (string) $parent, 'user_id' => (string) $user, 'comment_date' => gmdate( 'Y-m-d H:i:s', 1764000000 + $id * 60 ) );
	return $id;
}
function get_comment( $id ) { $id = is_object( $id ) ? $id->comment_ID : $id; return isset( $GLOBALS['comments'][ (int) $id ] ) ? clone $GLOBALS['comments'][ (int) $id ] : null; }
function get_comments( $a = array() ) {
	$map  = array( 'hold' => '0', 'approve' => '1', 'spam' => 'spam', 'trash' => 'trash', 'post-trashed' => 'post-trashed' );
	$want = array();
	foreach ( (array) ( $a['status'] ?? 'all' ) as $s ) { if ( 'all' === $s ) { $want[] = '0'; $want[] = '1'; } else { $want[] = $map[ $s ] ?? $s; } }
	$out = array();
	foreach ( $GLOBALS['comments'] as $c ) {
		if ( ! in_array( $c->comment_approved, $want, true ) ) continue;
		if ( isset( $a['post__in'] ) && ! in_array( (int) $c->comment_post_ID, array_map( 'intval', $a['post__in'] ), true ) ) continue;
		if ( isset( $a['type__in'] ) && ! in_array( '' === $c->comment_type ? 'comment' : $c->comment_type, $a['type__in'], true ) ) continue;
		if ( isset( $a['parent'] ) && (int) $c->comment_parent !== (int) $a['parent'] ) continue;
		if ( isset( $a['search'] ) && false === mb_stripos( $c->comment_content . ' ' . $c->comment_author . ' ' . $c->comment_author_email, $a['search'] ) ) continue;
		$out[] = clone $c;
	}
	usort( $out, function ( $x, $y ) { return strcmp( $y->comment_date, $x->comment_date ); } );
	if ( ! empty( $a['count'] ) ) return count( $out );
	return array_slice( $out, 0, (int) ( $a['number'] ?? 500 ) );
}
function get_comment_meta( $id, $k, $single = false ) { return $GLOBALS['cmeta'][ (int) $id ][ $k ] ?? ''; }
function update_comment_meta( $id, $k, $v ) { $GLOBALS['cmeta'][ (int) $id ][ $k ] = $v; return true; }
function set_comment( $id, $status ) { $GLOBALS['comments'][ (int) $id ]->comment_approved = $status; $GLOBALS['status_calls'][] = array( (int) $id, $status ); return true; }
function wp_set_comment_status( $id, $s ) { $map = array( 'approve' => '1', '1' => '1', 'hold' => '0', '0' => '0', 'spam' => 'spam', 'trash' => 'trash' ); return set_comment( $id, $map[ $s ] ); }
function wp_spam_comment( $id ) { $GLOBALS['cmeta'][ (int) $id ]['_wp_trash_meta_status'] = $GLOBALS['comments'][ (int) $id ]->comment_approved; return set_comment( $id, 'spam' ); }
function wp_unspam_comment( $id ) { $s = get_comment_meta( $id, '_wp_trash_meta_status', true ); return set_comment( $id, '' !== $s ? $s : '0' ); }
function wp_trash_comment( $id ) { if ( defined( 'EMPTY_TRASH_DAYS' ) && ! EMPTY_TRASH_DAYS ) return wp_delete_comment( $id, true ); $GLOBALS['cmeta'][ (int) $id ]['_wp_trash_meta_status'] = $GLOBALS['comments'][ (int) $id ]->comment_approved; return set_comment( $id, 'trash' ); }
function wp_untrash_comment( $id ) { $s = get_comment_meta( $id, '_wp_trash_meta_status', true ); return set_comment( $id, '' !== $s ? $s : '0' ); }
function wp_new_comment( $data, $err = false ) {
	$data = array_map( 'wp_unslash', $data );
	foreach ( $GLOBALS['comments'] as $c ) if ( $c->comment_post_ID === (string) $data['comment_post_ID'] && $c->comment_content === $data['comment_content'] && $c->comment_author === $data['comment_author'] ) return new WP_Error( 'comment_duplicate', 'Duplicado.' );
	$id = add_test_comment( $data['comment_post_ID'], $data['comment_author'], $data['comment_content'], current_user_can( 'moderate_comments' ) ? '1' : '0', $data['comment_type'], $data['comment_parent'], $data['user_id'] );
	$GLOBALS['new_comments'][] = $id;
	return $id;
}
function wp_update_comment( $data, $err = false ) { $data = array_map( 'wp_unslash', $data ); $GLOBALS['comments'][ (int) $data['comment_ID'] ]->comment_content = $data['comment_content']; return 1; }
function wp_delete_comment( $id, $force = false ) { unset( $GLOBALS['comments'][ (int) $id ] ); $GLOBALS['deleted_comments'][] = (int) $id; return true; }

$GLOBALS['users'] = array(
	1 => array( 'name' => 'Ana Admin', 'caps' => array( 'edit_posts', 'manage_options', 'moderate_comments', 'edit_comment', 'read' ) ),
	2 => array( 'name' => 'Eli Editora', 'caps' => array( 'edit_posts', 'read' ) ),
	3 => array( 'name' => 'Mo Moderador', 'caps' => array( 'edit_posts', 'moderate_comments', 'read' ) ),
);
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
Digitalisimo_AI_Assistant_Ability::register();
$GLOBALS['script'] = array();
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['model_calls'][] = $request; return $GLOBALS['script'] ? array_shift( $GLOBALS['script'] ) : 'Listo.'; } );

$desk  = new ReflectionProperty( 'Digitalisimo_AI_Assistant_Context', 'desk' );
if ( PHP_VERSION_ID < 80100 ) $desk->setAccessible( true );
$req   = function ( array $params = array() ) { return new WP_REST_Request( $params, array( 'X-Digitalisimo-Assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) ); };
$route = function ( $callback, WP_REST_Request $request ) use ( $desk ) {
	$desk->setValue( null, 0 );
	$allowed = Digitalisimo_AI_Assistant::permission( $request );
	return true === $allowed ? call_user_func( array( 'Digitalisimo_AI_Assistant', $callback ), $request ) : $allowed;
};
$events = function ( $response ) { check( $response instanceof WP_REST_Response, 'La ruta responde con eventos: ' . ( is_wp_error( $response ) ? $response->get_error_message() : gettype( $response ) ) ); return $response instanceof WP_REST_Response ? $response->data['events'] : array(); };
$of     = function ( $events, $type ) { return array_values( array_filter( $events, function ( $e ) use ( $type ) { return $e['type'] === $type; } ) ); };
$n      = 0;
$call   = function ( array $input ) use ( &$n ) { return array( 'id' => 'toolu_' . ( ++$n ), 'name' => 'digitalisimo-ia-comments', 'input' => $input ); };
$sent   = function () { $last = end( $GLOBALS['model_calls'] )['messages']; foreach ( array_reverse( $last ) as $m ) if ( 'tool' === $m['role'] ) return json_decode( $m['content'], true ); return null; };
$ask    = function ( array $input, $message = 'hazlo' ) use ( $route, $req, $events, $of, $call ) {
	$GLOBALS['script'] = array( array( 'text' => 'Va.', 'calls' => array( $call( $input ) ) ), 'Listo.' );
	$GLOBALS['executed'] = array();
	$ev = $events( $route( 'rest_message', $req( array( 'message' => $message ) ) ) );
	return array( 'conv' => $ev[0]['id'] ?? 0, 'card' => $of( $ev, 'confirm' )[0]['action'] ?? null, 'tool' => $of( $ev, 'tool' )[0]['message'] ?? null );
};
$yes    = function ( array $asked ) use ( $route, $req, $events, $of ) {
	$GLOBALS['script'] = array( 'Listo.' );
	$ev = $events( $route( 'rest_confirm', $req( array( 'conversation' => $asked['conv'], 'action' => $asked['card']['id'] ?? '', 'decision' => 'approve' ) ) ) );
	return $of( $ev, 'tool' )[0]['message'] ?? null;
};
$st     = function ( $id ) { return isset( $GLOBALS['comments'][ $id ] ) ? $GLOBALS['comments'][ $id ]->comment_approved : null; };
// Lo que la tarjeta no puede decir: IDs, correos, IP ni palabras técnicas en inglés.
$plain  = function ( $text ) { return ! preg_match( '/\d|@|\b(ID|comment|comments|approve|unapprove|unspam|trash|untrash|reply|edit|undo|post|status)\b/i', (string) $text ); };

$receta  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Receta de pan casero', 'post_author' => 1 ) );
$viaje   = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Guía para viajar barato', 'post_author' => 1 ) );
$jugo    = wp_insert_post( array( 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => 'Jugo verde', 'post_author' => 1 ) );
$pedido  = wp_insert_post( array( 'post_type' => 'shop_order', 'post_status' => 'publish', 'post_title' => 'Pedido', 'post_author' => 1 ) );
$c1 = add_test_comment( $receta, 'Juan Pérez', 'Me encantó la receta, la hice el domingo y salió perfecta.' );
$c2 = add_test_comment( $receta, 'Lucía Gómez', 'Compra pastillas baratas aquí ya mismo', '0' );
$c3 = add_test_comment( $viaje, 'Juan Pérez', 'Muy útil la guía, gracias por compartir.', '1' );
$c4 = add_test_comment( $viaje, 'Pedro Ruiz', 'Gana dinero rápido desde casa', '0' );
$c5 = add_test_comment( $jugo, 'Marta Díaz', 'Muy rico y fresco, lo recomiendo.', '1', 'review' );
$c6 = add_test_comment( $pedido, 'WooCommerce', 'Estado del pedido cambiado de pendiente a completado.', '1', 'order_note' );
$GLOBALS['user'] = 1;

/* ---------------- K1: se ofrece ---------------- */
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
check( isset( $catalog['digitalisimo-ia/comments'] ) && isset( Digitalisimo_AI_Assistant_Tools::offered( $catalog )['digitalisimo-ia/comments'] ), 'K1: la herramienta de comentarios está en el catálogo y se le ofrece al modelo' );
check( class_exists( 'Digitalisimo_AI_Comments' ) && in_array( 'digitalisimo-ia/comments', Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'K1: el servidor MCP del sitio la ofrece' );
check( class_exists( 'Digitalisimo_AI_Comments' ) && strlen( Digitalisimo_AI_Comments::definition()['description'] ) <= 2000, 'K1: su descripción cabe sin cortarse' );
$sys = Digitalisimo_AI_Assistant::system_prompt();
check( false !== strpos( $sys, 'digitalisimo-ia/comments' ) && false !== stripos( $sys, 'comentarios' ), 'K1: las instrucciones dicen que sí puede moderar comentarios' );

/* ---------------- K2: buscar ---------------- */
$asked = $ask( array( 'action' => 'search', 'author' => 'juan perez' ), '¿qué comentarios tiene Juan?' );
$data  = $sent();
$rows  = $data['datos']['comentarios'] ?? array();
check( ! $asked['card'] && 'ok' === ( $data['estado'] ?? '' ) && 2 === count( $rows ), 'K2: buscar por autor (sin acentos) corre sin tarjeta y encuentra los dos: ' . json_encode( $data, JSON_UNESCAPED_UNICODE ) );
check( 'Juan Pérez' === ( $rows[0]['autor'] ?? '' ) && 'Guía para viajar barato' === ( $rows[0]['entrada'] ?? '' ) && 0 === strpos( (string) ( $rows[0]['inicio'] ?? '' ), 'Muy útil la guía' ) && 'aprobado' === ( $rows[0]['estado'] ?? '' ), 'K2: en llano: quién, en qué entrada, el inicio y su estado: ' . json_encode( $rows, JSON_UNESCAPED_UNICODE ) );
check( false === strpos( json_encode( $data ), '@correo.test' ) && false === strpos( json_encode( $data ), '10.0.0.' ), 'K2: sin correos ni IP' );
$found = wp_get_ability( 'digitalisimo-ia/comments' );
$found = $found ? $found->execute( array( 'action' => 'search', 'contains' => 'pastillas' ) ) : null;
check( is_array( $found ) && 1 === count( $found['comentarios'] ?? array() ) && 'Lucía Gómez' === ( $found['comentarios'][0]['autor'] ?? '' ), 'K2: por un pedazo del texto: ' . json_encode( $found, JSON_UNESCAPED_UNICODE ) );
$found = wp_get_ability( 'digitalisimo-ia/comments' );
$found = $found ? $found->execute( array( 'action' => 'search', 'post' => 'receta de pan' ) ) : null;
check( is_array( $found ) && 2 === count( $found['comentarios'] ?? array() ), 'K2: por la entrada: ' . json_encode( $found, JSON_UNESCAPED_UNICODE ) );
$found = wp_get_ability( 'digitalisimo-ia/comments' );
$found = $found ? $found->execute( array( 'action' => 'search', 'contains' => 'pedido', 'status' => 'all' ) ) : null;
check( is_array( $found ) && array() === ( $found['comentarios'] ?? null ), 'K2: nunca trae notas de pedidos: ' . json_encode( $found, JSON_UNESCAPED_UNICODE ) );

/* ---------------- K3: aprobar uno ---------------- */
$asked = $ask( array( 'action' => 'approve', 'author' => 'Juan Pérez' ), 'aprueba el comentario de Juan' );
$text  = $asked['card']['text'] ?? '';
check( $asked['card'] && 'digitalisimo-ia/comments' === $asked['card']['ability'] && true === $asked['card']['undo'] && false === $asked['card']['ack'], 'K3: aprobar va a la tarjeta, se puede deshacer y sin casilla: ' . json_encode( $asked, JSON_UNESCAPED_UNICODE ) );
check( 0 === strpos( $text, 'Voy a aprobar el comentario de Juan Pérez en la entrada «Receta de pan casero» («Me encantó la receta' ) && $plain( $text ), 'K3: la tarjeta dice quién, dónde y el inicio, en llano (sólo el pendiente de Juan): ' . $text );
check( '0' === $st( $c1 ) && array() === $GLOBALS['executed'], 'K3: antes de «Sí» no cambia nada' );
$done = $yes( $asked );
check( 'ok' === ( $done['status'] ?? '' ) && '1' === $st( $c1 ), 'K3: al confirmar queda aprobado: ' . json_encode( $done, JSON_UNESCAPED_UNICODE ) );
$cid = $sent()['datos']['change_id'] ?? '';
$asked = $ask( array( 'action' => 'undo', 'change_id' => $cid ), 'mejor no' );
check( $asked['card'] && false !== strpos( $asked['card']['text'], 'como estaba' ) && false !== strpos( $asked['card']['text'], 'pendiente' ) && $plain( $asked['card']['text'] ), 'K3: deshacer con su tarjeta en llano: ' . ( $asked['card']['text'] ?? json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $asked );
check( '0' === $st( $c1 ), 'K3: deshacer lo deja pendiente otra vez' );
$asked = $ask( array( 'action' => 'undo', 'change_id' => $cid ) );
check( ! $asked['card'] && array() === $GLOBALS['executed'], 'K3: lo ya deshecho no se deshace otra vez' );

/* ---------------- K4: varios ---------------- */
$asked = $ask( array( 'action' => 'spam', 'status' => 'pending', 'post' => 'Receta de pan casero' ), 'marca como spam los de la receta' );
$detail = (string) ( $asked['tool']['detail'] ?? '' );
check( ! $asked['card'] && array() === $GLOBALS['executed'] && false !== strpos( $detail, 'hay 2 comentarios' ) && false !== strpos( $detail, 'Juan Pérez' ) && false !== strpos( $detail, 'Lucía Gómez' ) && false !== strpos( $detail, 'todos' ), 'K4: dos que coinciden: pregunta cuál o si son todos: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'spam', 'comment_ids' => array( $c2, $c4 ) ), 'los de las pastillas y el dinero' );
$text  = $asked['card']['text'] ?? '';
check( 0 === strpos( $text, 'Voy a marcar como spam 2 comentarios: el de Lucía Gómez en la entrada «Receta de pan casero»' ) && false !== strpos( $text, 'Pedro Ruiz' ), 'K4: con los elegidos, la tarjeta los nombra: ' . ( $text ?: json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $asked );
check( 'spam' === $st( $c2 ) && 'spam' === $st( $c4 ) && '0' === $st( $c1 ), 'K4: sólo esos dos quedan en spam' );
$spam = $sent()['datos']['change_id'] ?? '';
$yes( $ask( array( 'action' => 'undo', 'change_id' => $spam ) ) );
check( '0' === $st( $c2 ) && '0' === $st( $c4 ), 'K4: deshacer los regresa a pendientes' );
$asked = $ask( array( 'action' => 'approve', 'post' => 'Receta de pan casero', 'all_matching' => true ), 'aprueba todos los de la receta' );
check( 0 === strpos( (string) ( $asked['card']['text'] ?? '' ), 'Voy a aprobar 2 comentarios' ), 'K4: con «todos», todos los que coinciden: ' . ( $asked['card']['text'] ?? json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $asked );
check( '1' === $st( $c1 ) && '1' === $st( $c2 ), 'K4: los dos aprobados' );
$yes( $ask( array( 'action' => 'undo' ), 'deshaz lo último' ) );
check( '0' === $st( $c1 ) && '0' === $st( $c2 ), 'K4: «deshaz lo último» los regresa' );

/* ---------------- K5: desaprobar, spam, papelera ---------------- */
$asked = $ask( array( 'action' => 'unapprove', 'contains' => 'muy útil' ) );
check( 0 === strpos( (string) ( $asked['card']['text'] ?? '' ), 'Voy a desaprobar el comentario de Juan Pérez' ) && false !== strpos( (string) ( $asked['card']['text'] ?? '' ), 'queda pendiente' ), 'K5: desaprobar: ' . ( $asked['card']['text'] ?? json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $asked );
check( '0' === $st( $c3 ), 'K5: quedó pendiente' );
$yes( $ask( array( 'action' => 'approve', 'comment_ids' => array( $c3 ) ) ) );
$yes( $ask( array( 'action' => 'spam', 'comment_ids' => array( $c3 ) ) ) );
check( 'spam' === $st( $c3 ), 'K5: marcado como spam' );
$asked = $ask( array( 'action' => 'unspam', 'author' => 'Juan' ) );
check( 0 === strpos( (string) ( $asked['card']['text'] ?? '' ), 'Voy a quitar de spam el comentario de Juan Pérez' ), 'K5: quitar el spam busca entre los de spam: ' . ( $asked['card']['text'] ?? json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $asked );
check( '1' === $st( $c3 ), 'K5: quitar el spam lo deja aprobado, como estaba' );
$asked = $ask( array( 'action' => 'trash', 'comment_ids' => array( $c5 ) ) );
check( 0 === strpos( (string) ( $asked['card']['text'] ?? '' ), 'Voy a mandar a la papelera la reseña de Marta Díaz en el producto «Jugo verde»' ), 'K5: a la papelera (una reseña): ' . ( $asked['card']['text'] ?? json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $asked );
check( 'trash' === $st( $c5 ), 'K5: en la papelera' );
$yes( $ask( array( 'action' => 'untrash', 'author' => 'Marta' ) ) );
check( '1' === $st( $c5 ), 'K5: sacarla de la papelera la deja como estaba' );
$asked = $ask( array( 'action' => 'approve', 'comment_ids' => array( $c3 ) ) );
check( ! $asked['card'] && false !== strpos( (string) $asked['tool']['detail'], 'ya está así' ), 'K5: uno que ya está así no pide tarjeta: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
// «Ya está así» no es una falla (13b, 2026-12-07): responde bien, «sin cambios», y no queda un cambio que deshacer.
$got = $sent();
check( 'ok' === ( $asked['tool']['status'] ?? '' ) && 'ok' === ( $got['estado'] ?? '' ) && true === ( $got['datos']['sin_cambios'] ?? null ) && ! isset( $got['motivo'] ) && '1' === $st( $c3 ), 'K5: y responde bien, «sin cambios»: ' . json_encode( array( $asked['tool'], $got ), JSON_UNESCAPED_UNICODE ) );
$direct = wp_get_ability( 'digitalisimo-ia/comments' )->execute( array( 'action' => 'approve', 'comment_ids' => array( $c3 ) ) );
check( is_array( $direct ) && true === ( $direct['sin_cambios'] ?? null ), 'K5: por el MCP, también «sin cambios» (no un error): ' . json_encode( $direct, JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'approve', 'comment_ids' => array( $c6 ) ) );
check( ! $asked['card'] && array() === $GLOBALS['executed'] && '1' === $st( $c6 ), 'K5: una nota de pedido nunca se toca: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );

/* ---------------- K6: responder ---------------- */
$asked = $ask( array( 'action' => 'reply', 'author' => 'Juan Pérez', 'post' => 'Guía para viajar barato', 'content' => '¡Gracias, Juan! Qué bueno que te sirvió.' ), 'contéstale a Juan que gracias' );
$text  = $asked['card']['text'] ?? '';
check( 0 === strpos( $text, 'Voy a responder como Ana Admin al comentario de Juan Pérez en la entrada «Guía para viajar barato»' ) && false !== strpos( $text, '«¡Gracias, Juan! Qué bueno que te sirvió.»' ) && false !== strpos( $text, 'Se publica enseguida' ) && true === ( $asked['card']['undo'] ?? null ), 'K6: la tarjeta dice como quién, a quién y qué: ' . ( $text ?: json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
check( empty( $GLOBALS['new_comments'] ), 'K6: antes de «Sí» no se publica' );
$yes( $asked );
$reply = end( $GLOBALS['new_comments'] );
$r     = $reply ? $GLOBALS['comments'][ $reply ] : null;
check( $r && (string) $c3 === $r->comment_parent && '1' === $r->user_id && 'Ana Admin' === $r->comment_author && '1' === $r->comment_approved && (string) $viaje === $r->comment_post_ID, 'K6: queda como respuesta de Ana, aprobada, en la misma entrada: ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );
$rid = $sent()['datos']['change_id'] ?? '';
$asked = $ask( array( 'action' => 'undo', 'change_id' => $rid ) );
check( $asked['card'] && 0 === strpos( $asked['card']['text'], 'Voy a borrar la respuesta que dejé al comentario de Juan Pérez' ), 'K6: deshacer dice claro que borra la respuesta: ' . ( $asked['card']['text'] ?? json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $asked );
check( ! isset( $GLOBALS['comments'][ $reply ] ), 'K6: deshacer quita la respuesta' );
$yes( $ask( array( 'action' => 'reply', 'comment_ids' => array( $c3 ), 'content' => 'Otra respuesta.' ) ) );
$rid   = $sent()['datos']['change_id'] ?? '';
$reply = end( $GLOBALS['new_comments'] );
add_test_comment( $viaje, 'Juan Pérez', 'De nada.', '1', 'comment', $reply ); // Alguien le respondió a la respuesta.
$asked = $ask( array( 'action' => 'undo', 'change_id' => $rid ) );
check( ! $asked['card'] && isset( $GLOBALS['comments'][ $reply ] ) && false !== strpos( (string) $asked['tool']['detail'], 'respondió' ), 'K6: si ya le respondieron, no la quita: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'reply', 'author' => 'Juan Pérez', 'content' => 'Hola' ) );
check( ! $asked['card'] && false !== strpos( (string) $asked['tool']['detail'], 'cuál' ), 'K6: para responder hace falta uno solo: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'reply', 'comment_ids' => array( $c3 ), 'content' => '' ) );
check( ! $asked['card'] && false !== strpos( (string) $asked['tool']['detail'], 'Falta el texto' ), 'K6: sin texto, no' );

/* ---------------- K7: corregir el texto ---------------- */
$asked = $ask( array( 'action' => 'edit', 'comment_ids' => array( $c1 ), 'content' => 'Me encantó la receta, salió perfecta.' ), 'quítale lo del domingo' );
check( 0 === strpos( (string) ( $asked['card']['text'] ?? '' ), 'Voy a cambiar el texto del comentario de Juan Pérez en la entrada «Receta de pan casero»' ) && false !== strpos( (string) ( $asked['card']['text'] ?? '' ), 'Quedará así: «Me encantó la receta, salió perfecta.»' ), 'K7: la tarjeta dice cómo quedará: ' . ( $asked['card']['text'] ?? json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $asked );
check( 'Me encantó la receta, salió perfecta.' === $GLOBALS['comments'][ $c1 ]->comment_content, 'K7: el texto cambió' );
$eid = $sent()['datos']['change_id'] ?? '';
$asked = $ask( array( 'action' => 'undo', 'change_id' => $eid ) );
check( $asked['card'] && false !== strpos( $asked['card']['text'], 'la hice el domingo' ), 'K7: deshacer muestra el texto de antes: ' . ( $asked['card']['text'] ?? '' ) );
$yes( $asked );
check( 'Me encantó la receta, la hice el domingo y salió perfecta.' === $GLOBALS['comments'][ $c1 ]->comment_content, 'K7: deshacer regresa el texto' );
$yes( $ask( array( 'action' => 'edit', 'comment_ids' => array( $c1 ), 'content' => 'Texto corregido.' ) ) );
$eid = $sent()['datos']['change_id'] ?? '';
$GLOBALS['comments'][ $c1 ]->comment_content = 'Otro lo cambió a mano.';
$asked = $ask( array( 'action' => 'undo', 'change_id' => $eid ) );
check( ! $asked['card'] && 'Otro lo cambió a mano.' === $GLOBALS['comments'][ $c1 ]->comment_content, 'K7: si alguien lo cambió después, no se pisa: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );

/* ---------------- K8: permisos ---------------- */
$GLOBALS['user'] = 2; // No modera comentarios.
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
$asked   = $ask( array( 'action' => 'approve', 'comment_ids' => array( $c2 ) ) );
check( ! $asked['card'] && array() === $GLOBALS['executed'] && 'denied' === ( $asked['tool']['status'] ?? '' ) && 'permiso' === ( $sent()['motivo'] ?? '' ) && '0' === $st( $c2 ), 'K8: sin moderar comentarios, ni tarjeta ni cambio: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$GLOBALS['user'] = 3; // Modera, pero no puede editar esos comentarios.
$asked = $ask( array( 'action' => 'approve', 'author' => 'Lucía' ) );
check( ! $asked['card'] && array() === $GLOBALS['executed'] && 'denied' === ( $asked['tool']['status'] ?? '' ) && 'permiso' === ( $sent()['motivo'] ?? '' ), 'K8: sin permiso sobre ese comentario, ni tarjeta ni cambio: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'approve', 'comment_ids' => array( $c2 ) ) );
check( ! $asked['card'] && 'denied' === ( $asked['tool']['status'] ?? '' ) && '0' === $st( $c2 ), 'K8: tampoco eligiéndolo: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$GLOBALS['user'] = 1;

/* ---------------- K9: deshacer no pisa ---------------- */
$yes( $ask( array( 'action' => 'approve', 'comment_ids' => array( $c2, $c4 ) ) ) );
$aid = $sent()['datos']['change_id'] ?? '';
wp_spam_comment( $c4 ); // Alguien lo movió a mano.
$asked = $ask( array( 'action' => 'undo', 'change_id' => $aid ) );
check( ! $asked['card'] && array() === $GLOBALS['executed'] && '1' === $st( $c2 ) && 'spam' === $st( $c4 ) && false !== strpos( (string) $asked['tool']['detail'], 'no lo deshago' ), 'K9: si alguien cambió uno después, no deshace: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );

/* ---------------- K11: aprobar uno que estaba en la papelera y deshacerlo ---------------- */
$c7 = add_test_comment( $receta, 'Rosa Luna', 'Pregunta sobre la harina integral', '0' );
wp_trash_comment( $c7 ); // Pendiente y luego a la papelera.
$yes( $ask( array( 'action' => 'approve', 'comment_ids' => array( $c7 ) ) ) );
check( '1' === $st( $c7 ), 'K11: aprobado desde la papelera' );
$yes( $ask( array( 'action' => 'undo' ) ) );
check( 'trash' === $st( $c7 ), 'K11: deshacer lo regresa a la papelera' );
wp_untrash_comment( $c7 );
check( '0' === $st( $c7 ), 'K11: y al sacarlo después vuelve a pendiente, como estaba (no publicado)' );

/* ---------------- K12: una respuesta con respuestas en spam no se quita ---------------- */
$yes( $ask( array( 'action' => 'reply', 'comment_ids' => array( $c5 ), 'content' => 'Gracias por tu reseña.' ) ) );
$rid   = $sent()['datos']['change_id'] ?? '';
$reply = end( $GLOBALS['new_comments'] );
add_test_comment( $jugo, 'Alguien', 'Respuesta que quedó en spam', 'spam', 'comment', $reply );
$asked = $ask( array( 'action' => 'undo', 'change_id' => $rid ) );
check( ! $asked['card'] && isset( $GLOBALS['comments'][ $reply ] ), 'K12: aunque la respuesta colgada esté en spam, no se quita: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );

/* ---------------- K10: papelera apagada ---------------- */
define( 'EMPTY_TRASH_DAYS', 0 );
$asked = $ask( array( 'action' => 'trash', 'comment_ids' => array( $c2 ) ) );
check( ! $asked['card'] && array() === $GLOBALS['executed'] && isset( $GLOBALS['comments'][ $c2 ] ) && false !== strpos( (string) $asked['tool']['detail'], 'para siempre' ), 'K10: con la papelera apagada no lo manda ahí (lo borraría): ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );

echo "OK ia-assistant-comentarios: {$checks} comprobaciones\n";
