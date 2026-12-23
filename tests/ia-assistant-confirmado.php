<?php
/**
 * IA Tools · lo que la persona ya decidió y lo que pidió en concreto (conversación real de un sitio de noticias,
 * 2026-12-07 al 09), sin WordPress y con el modelo simulado:
 *   F1  tras confirmar una tarjeta (con el botón o escribiendo «sí»), el resultado que recibe el modelo dice
 *       `confirmado_por_la_persona` y una nota para no deshacerlo ni cambiarlo si ella no lo pide; también ya recortado;
 *   F2  deshacer, en el mismo turno, un cambio que la persona acaba de confirmar (con su change_id o sin él) no se
 *       propone ni se ejecuta: el modelo recibe la nota para preguntar (caso real: deshizo la portada a los 6 segundos);
 *   F3  si la persona lo pide en un mensaje suyo, deshacer sí sale, con tarjeta y aviso, y se confirma con el botón (un
 *       «sí» escrito no basta; sin casilla, para no estorbar el deshacer que sí pidió);
 *   F4  pasar a borrador, privada o papelera algo publicado lleva aviso y casilla (caso real: despublicó una página que
 *       la persona había publicado, sin que nadie se lo pidiera); lo que no está publicado, como antes;
 *   F5  las instrucciones: lo concreto que pide la persona no se cambia por criterio propio; «esta parte» con captura
 *       se nombra antes de cambiar en lote; ante «error 500» (en la descripción de read-page-text y de post-manage),
 *       dirección y hora, revisar con lecturas y nunca despublicar ni deshacer como arreglo;
 *   F6  la persona nunca lee «Elementor» ni otros nombres de terceros (orden del dueño del 2026-12-09): la regla en las
 *       instrucciones y, en lo que escribe el modelo, «DIGITALÍSIMO Elements» (direcciones, enlaces, código y lo
 *       entrecomillado, igual);
 *   F7  lo de la revisión crítica de 240f96bf: la guarda cubre la tienda (id en datos.change.id), el SEO (revert-*) y
 *       «Crear mi sitio» (revert), con el id en mayúsculas o sin id guardado, y un cambio y su deshacer en el mismo
 *       paso; el aviso de «está publicada» sólo cuando el id es de una entrada (no de una reseña ni un comentario).
 *   F8  lo de la verificación de afc6f89a: revert-post-seo (sólo post_id) y el deshacer sin id antes del cambio en el
 *       mismo paso; el producto por product_id; sólo «…» y “…” quedan sin filtrar.
 * F1–F6 fallan con b918e652; F7, con 240f96bf; F8, con afc6f89a. Uso: php tests/ia-assistant-confirmado.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '' ) as $part ) {
	require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
}
// Con el código anterior la clase no existe: la prueba sigue hasta sus comprobaciones, que fallan.
$manage_file = dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-post-manage.php';
if ( file_exists( $manage_file ) ) {
	require $manage_file;
}
function rest_get_authenticated_app_password() { return null; }

/* ---------------- Lo que falta del WordPress mínimo ---------------- */
function get_post_types( $args = array(), $output = 'names' ) { return array( 'post' => 'post', 'page' => 'page', 'product' => 'product' ); }
function is_post_type_hierarchical( $t ) { return 'page' === $t; }
function post_type_supports( $t, $f ) { return 'thumbnail' === $f && in_array( $t, array( 'post', 'page', 'product' ), true ); }
function wp_basename( $p ) { return basename( (string) $p ); }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; }
// Los filtros de kses: activos para quien no tiene unfiltered_html (como kses_init()).
$GLOBALS['kses'] = false;
function has_filter( $hook, $cb = false ) { return 'content_save_pre' === $hook && $GLOBALS['kses'] ? 10 : false; }
function kses_remove_filters() { $GLOBALS['kses'] = false; }
function kses_init_filters() { $GLOBALS['kses'] = true; }
function remove_filter( $hook, $cb, $prio = 10 ) { foreach ( $GLOBALS['hooks'][ $hook ] ?? array() as $i => $f ) if ( $f === $cb ) unset( $GLOBALS['hooks'][ $hook ][ $i ] ); return true; }
// Como wp_update_post() del núcleo en lo que importa aquí: mezcla con la entrada guardada (también su plantilla), vuelve a
// filtrar TODO el contenido si kses está activo, guarda, y DESPUÉS valida la plantilla (con $err, error con lo ya escrito;
// sin él, la pasa a la normal); algo «programado» con fecha pasada se publica.
function wp_update_post( $data, $err = false ) {
	$id = (int) $data['ID'];
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) return $err ? new WP_Error( 'invalid_post', 'No existe.' ) : 0;
	$p = $GLOBALS['posts'][ $id ];
	foreach ( $data as $k => $v ) if ( ! in_array( $k, array( 'ID', 'edit_date', 'page_template' ), true ) ) $p->$k = is_string( $v ) ? wp_unslash( $v ) : $v;
	if ( $GLOBALS['kses'] ) $p->post_content = preg_replace( '#<(iframe|script|form)\b.*?</\1>#is', '', (string) ( $p->post_content ?? '' ) );
	if ( 'future' === $p->post_status && '' !== (string) ( $p->post_date_gmt ?? '' ) && strtotime( $p->post_date_gmt . ' UTC' ) <= time() ) $p->post_status = 'publish';
	$GLOBALS['updated_posts'][] = $data;
	$tpl = array_key_exists( 'page_template', $data ) ? (string) $data['page_template'] : (string) get_post_meta( $id, '_wp_page_template', true );
	if ( '' !== $tpl ) {
		$ok = 'default' === $tpl || isset( ( new Fake_Theme() )->get_page_templates( $p, $p->post_type )[ $tpl ] );
		if ( ! $ok && $err ) return new WP_Error( 'invalid_page_template', 'Invalid page template.' );
		$GLOBALS['meta'][ $id ]['_wp_page_template'] = $ok ? $tpl : 'default';
	}
	return $id;
}
// Con la papelera apagada (EMPTY_TRASH_DAYS 0) wp_trash_post() borra para siempre.
$GLOBALS['trash_days'] = 30;
function wp_trash_post( $id ) {
	$p = get_post( $id );
	if ( ! $p || 'trash' === $p->post_status ) return false;
	if ( ! $GLOBALS['trash_days'] ) return wp_delete_post( $id, true );
	$GLOBALS['meta'][ $id ]['_wp_trash_meta_status'] = $p->post_status;
	wp_update_post( array( 'ID' => $id, 'post_status' => 'trash' ) );
	return $p;
}
function wp_untrash_post( $id ) {
	$p = get_post( $id );
	if ( ! $p || 'trash' !== $p->post_status ) return false;
	$prev = $GLOBALS['meta'][ $id ]['_wp_trash_meta_status'] ?? 'draft';
	// Como WordPress desde la 5.6: sale como borrador salvo que el filtro diga otra cosa.
	wp_update_post( array( 'ID' => $id, 'post_status' => apply_filters( 'wp_untrash_post_status', 'draft', $id, $prev ) ) );
	unset( $GLOBALS['meta'][ $id ]['_wp_trash_meta_status'] );
	return $p;
}
function wp_revisions_enabled( $p ) { return empty( $GLOBALS['no_revisions'] ); }
function wp_is_post_autosave( $p ) { return false !== strpos( (string) ( $p->post_name ?? '' ), 'autosave' ); }
function wp_get_post_revisions( $id, $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['posts'] as $p ) if ( 'revision' === $p->post_type && (int) $p->post_parent === (int) $id ) $out[ $p->ID ] = $p;
	krsort( $out );
	return $out;
}
function make_revision( $parent, $author, $when ) {
	$p  = get_post( $parent );
	$id = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $parent, 'post_title' => $p->post_title, 'post_content' => $p->post_content, 'post_excerpt' => $p->post_excerpt ?? '', 'post_author' => $author, 'post_name' => $parent . '-revision-v1' ) );
	// La hora del sitio y la GMT, como las guarda WordPress (Ciudad de México: UTC-6).
	$GLOBALS['posts'][ $id ]->post_modified     = $when;
	$GLOBALS['posts'][ $id ]->post_modified_gmt = gmdate( 'Y-m-d H:i:s', strtotime( $when . ' UTC' ) + 6 * HOUR_IN_SECONDS );
	// Como el constructor: la versión lleva su diseño.
	if ( isset( $GLOBALS['meta'][ $parent ]['_elementor_data'] ) ) $GLOBALS['meta'][ $id ]['_elementor_data'] = $GLOBALS['meta'][ $parent ]['_elementor_data'];
	return $id;
}
function _wp_put_post_revision( $post ) { return make_revision( (int) $post->ID, get_current_user_id(), gmdate( 'Y-m-d H:i:s', time() - 6 * HOUR_IN_SECONDS ) ); }
function wp_save_post_revision( $id ) {
	$p    = get_post( $id );
	$last = array_values( wp_get_post_revisions( $id ) )[0] ?? null;
	if ( $last && $last->post_title === $p->post_title && $last->post_content === $p->post_content && ( $last->post_excerpt ?? '' ) === ( $p->post_excerpt ?? '' ) ) return null;
	$new = make_revision( $id, get_current_user_id(), gmdate( 'Y-m-d H:i:s', time() - 6 * HOUR_IN_SECONDS ) );
	// Como el núcleo: con un tope de versiones, guardar una borra las más viejas.
	$keep = (int) apply_filters( 'wp_revisions_to_keep', $GLOBALS['rev_limit'] ?? -1, get_post( $id ) );
	if ( $keep > 0 ) foreach ( array_slice( array_keys( wp_get_post_revisions( $id ) ), $keep ) as $old ) unset( $GLOBALS['posts'][ $old ] );
	return $new;
}
function wp_restore_post_revision( $rid ) {
	$r = get_post( $rid );
	if ( ! $r || 'revision' !== $r->post_type ) return false;
	$p = get_post( $r->post_parent );
	$u = array( 'ID' => $p->ID );
	foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $k ) $u[ $k ] = $r->$k ?? '';
	wp_update_post( $u );
	// Como el constructor (wp_restore_post_revision): también regresa el diseño.
	if ( isset( $GLOBALS['meta'][ $rid ]['_elementor_data'] ) ) $GLOBALS['meta'][ $p->ID ]['_elementor_data'] = $GLOBALS['meta'][ $rid ]['_elementor_data'];
	wp_save_post_revision( $p->ID );
	return $p->ID;
}
class Fake_Theme { public function get_page_templates( $post = null, $type = 'page' ) { return 'page' === $type ? array( 'templates/full-width.php' => 'Ancho completo', 'templates/no-sidebar.php' => 'Sin barra lateral' ) : array(); } }
function wp_get_theme() { return new Fake_Theme(); }
// Las claves del sitio (cambian, por ejemplo, al regenerar las sales de wp-config.php).
function wp_salt( $scheme = 'auth' ) { return $GLOBALS['salt'] ?? 'sal-uno'; }


$GLOBALS['users'] = array( 1 => array( 'name' => 'Ana Admin', 'caps' => array( 'edit_posts', 'edit_others_posts', 'publish_posts', 'upload_files', 'manage_options', 'read' ) ) );
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
Digitalisimo_AI_Post_Manage::init();
Digitalisimo_AI_Assistant_Ability::register();
do_action( 'wp_abilities_api_init' );
$GLOBALS['script'] = array(); $GLOBALS['model_calls'] = array();
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['model_calls'][] = $request; $next = $GLOBALS['script'] ? array_shift( $GLOBALS['script'] ) : 'Listo.'; return $next instanceof Closure ? $next( $request ) : $next; } );

$desk   = new ReflectionProperty( 'Digitalisimo_AI_Assistant_Context', 'desk' );
if ( PHP_VERSION_ID < 80100 ) $desk->setAccessible( true );
$req    = function ( array $params = array() ) { return new WP_REST_Request( $params, array( 'X-Digitalisimo-Assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) ); };
$route  = function ( $callback, WP_REST_Request $request ) use ( $desk ) {
	$desk->setValue( null, 0 );
	$allowed = Digitalisimo_AI_Assistant::permission( $request );
	return true === $allowed ? call_user_func( array( 'Digitalisimo_AI_Assistant', $callback ), $request ) : $allowed;
};
$events = function ( $response ) { check( $response instanceof WP_REST_Response, 'La ruta responde con eventos: ' . ( is_wp_error( $response ) ? $response->get_error_message() : gettype( $response ) ) ); return $response instanceof WP_REST_Response ? $response->data['events'] : array(); };
$of     = function ( $events, $type ) { return array_values( array_filter( $events, function ( $e ) use ( $type ) { return $e['type'] === $type; } ) ); };
$n      = 0;
$call   = function ( array $input ) use ( &$n ) { return array( 'id' => 'toolu_f' . ( ++$n ), 'name' => 'digitalisimo-ia-post-manage', 'input' => $input ); };
// Lo último que le llegó al modelo de una herramienta (en la petición `$request`).
$last_tool = function ( $request ) { foreach ( array_reverse( $request['messages'] ) as $m ) if ( 'tool' === $m['role'] ) return json_decode( $m['content'], true ); return null; };
$P      = function ( $id ) { return $GLOBALS['posts'][ $id ] ?? null; };
$conv   = function ( $id ) { return Digitalisimo_AI_Assistant_History::get( (int) $id, get_current_user_id() ); };

/* ---------------- El sitio ---------------- */
$GLOBALS['user'] = 1;
$prop   = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Propuesta de portada', 'post_content' => '', 'post_date' => '2026-12-07 10:00:00', 'post_date_gmt' => '0000-00-00 00:00:00', 'post_password' => '', 'post_author' => 1, 'post_parent' => 0 ) );
$inicio = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inicio', 'post_content' => '', 'post_date' => '2026-10-01 08:00:00', 'post_date_gmt' => '2026-10-01 14:00:00', 'post_password' => '', 'post_author' => 1, 'post_parent' => 0 ) );
$notas  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Notas de prueba', 'post_content' => '', 'post_date' => '2026-12-01 08:00:00', 'post_date_gmt' => '0000-00-00 00:00:00', 'post_password' => '', 'post_author' => 1, 'post_parent' => 0 ) );
$equipo = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Equipo', 'post_content' => '', 'post_date' => '2026-12-02 08:00:00', 'post_date_gmt' => '0000-00-00 00:00:00', 'post_password' => '', 'post_author' => 1, 'post_parent' => 0 ) );

/* ---------------- F1 y F2: confirmó con el botón; el modelo quiere deshacerlo en el mismo turno ---------------- */
$GLOBALS['script'] = array( array( 'text' => 'La publico.', 'calls' => array( $call( array( 'action' => 'publish', 'post' => 'Propuesta de portada' ) ) ) ) );
$ev   = $events( $route( 'rest_message', $req( array( 'message' => 'publica la propuesta de portada' ) ) ) );
$cid  = (int) ( $ev[0]['id'] ?? 0 );
$card = $of( $ev, 'confirm' )[0]['action'] ?? array();
check( '' !== ( $card['id'] ?? '' ) && false === ( $card['ack'] ?? null ), 'F1: publicar un borrador sale con su tarjeta, sin casilla: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$seen = array();
$GLOBALS['executed'] = array();
$GLOBALS['script']   = array(
	function ( $request ) use ( $last_tool, &$seen, $call ) {
		$seen = (array) $last_tool( $request );
		// Como en la conversación real: «la herramienta lo aplicó sin pedirte confirmación», y lo deshace.
		return array( 'text' => 'Lo apliqué sin tu confirmación; lo deshago.', 'calls' => array( $call( array( 'action' => 'undo', 'change_id' => (string) ( $seen['datos']['change_id'] ?? '' ) ) ) ) );
	},
	'Listo.',
);
$ev = $events( $route( 'rest_confirm', $req( array( 'conversation' => $cid, 'action' => $card['id'] ?? '', 'decision' => 'approve' ) ) ) );
check( 'publish' === $P( $prop )->post_status, 'F1: al confirmar queda publicada' );
check( true === ( $seen['confirmado_por_la_persona'] ?? null ), 'F1: el resultado que recibe el modelo dice que la persona lo confirmó: ' . json_encode( $seen, JSON_UNESCAPED_UNICODE ) );
check( false !== strpos( (string) ( $seen['nota'] ?? '' ), 'confirmó en la tarjeta' ) && false !== stripos( (string) ( $seen['nota'] ?? '' ), 'no lo deshagas' ), 'F1: con una nota corta para no deshacerlo: ' . ( $seen['nota'] ?? '' ) );
$small = Digitalisimo_AI_Assistant_History::compact( (string) wp_json_encode( $seen + array( 'relleno' => str_repeat( 'x', 3000 ) ) ), 600 );
check( false !== strpos( $small, '"confirmado_por_la_persona":true' ), 'F1: y lo sigue diciendo ya recortado (turnos siguientes): ' . $small );
$steps = $of( $ev, 'tool' );
$undo  = end( $steps )['message'] ?? array();
check( 'publish' === $P( $prop )->post_status && ! $of( $ev, 'confirm' ) && 'skipped' === ( $undo['status'] ?? '' ), 'F2: deshacer en el mismo turno lo que la persona acaba de confirmar no se propone ni se hace: ' . json_encode( $undo, JSON_UNESCAPED_UNICODE ) );
$back = (array) $last_tool( end( $GLOBALS['model_calls'] ) );
check( false !== strpos( (string) ( $back['error'] ?? '' ), 'confirm' ) && false !== strpos( (string) ( $back['error'] ?? '' ), 'pregúnta' ), 'F2: el modelo recibe por qué y que pregunte: ' . ( $back['error'] ?? json_encode( $back, JSON_UNESCAPED_UNICODE ) ) );
// Sin change_id (el último cambio de la persona), igual.
$GLOBALS['script'] = array( array( 'calls' => array( $call( array( 'action' => 'undo' ) ) ) ), 'Listo.' );
$ev2   = $events( $route( 'rest_message', $req( array( 'message' => 'gracias', 'conversation' => $cid ) ) ) );
// «gracias» es un mensaje suyo: ya no es el mismo turno, así que ahí sí sale la tarjeta con su aviso (F3).
check( (bool) $of( $ev2, 'confirm' ), 'F3: tras un mensaje de la persona, deshacer ya sale con su tarjeta' );

/* ---------------- F3: la persona pide deshacerlo ---------------- */
$GLOBALS['script'] = array( array( 'text' => 'La regreso.', 'calls' => array( $call( array( 'action' => 'undo', 'change_id' => (string) ( $seen['datos']['change_id'] ?? '' ) ) ) ) ) );
$ev   = $events( $route( 'rest_message', $req( array( 'message' => 'mejor deshaz la publicación', 'conversation' => $cid ) ) ) );
$card = $of( $ev, 'confirm' )[0]['action'] ?? array();
check( false === ( $card['ack'] ?? null ) && false !== strpos( implode( ' ', (array) ( $card['warnings'] ?? array() ) ), 'confirmaste' ), 'F3: deshacer lo que confirmó lleva el aviso (sin casilla): ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$ev = $events( $route( 'rest_message', $req( array( 'message' => 'sí', 'conversation' => $cid ) ) ) );
check( 'publish' === $P( $prop )->post_status && 1 === count( $conv( $cid )['pending'] ), 'F3: un «sí» escrito no basta: sigue esperando el botón' );
$GLOBALS['script'] = array( 'Listo, regresó a borrador.' );
$ev = $events( $route( 'rest_confirm', $req( array( 'conversation' => $cid, 'action' => $card['id'] ?? '', 'decision' => 'approve' ) ) ) );
check( 'draft' === $P( $prop )->post_status, 'F3: con el botón, el deshacer que pidió funciona' );

/* ---------------- F1/F2 con un «sí» escrito ---------------- */
$GLOBALS['script'] = array( array( 'text' => 'La publico.', 'calls' => array( $call( array( 'action' => 'publish', 'post' => 'Equipo' ) ) ) ) );
$ev   = $events( $route( 'rest_message', $req( array( 'message' => 'publica la página del equipo' ) ) ) );
$cid2 = (int) ( $ev[0]['id'] ?? 0 );
$seen = array();
$GLOBALS['script'] = array(
	function ( $request ) use ( $last_tool, &$seen, $call ) {
		$seen = (array) $last_tool( $request );
		return array( 'calls' => array( $call( array( 'action' => 'undo', 'change_id' => (string) ( $seen['datos']['change_id'] ?? '' ) ) ) ) );
	},
	'Listo.',
);
$ev = $events( $route( 'rest_message', $req( array( 'message' => 'sí', 'conversation' => $cid2 ) ) ) );
check( 'publish' === $P( $equipo )->post_status && true === ( $seen['confirmado_por_la_persona'] ?? null ), 'F1: confirmada escribiendo «sí», el modelo también lo sabe: ' . json_encode( $seen, JSON_UNESCAPED_UNICODE ) );
check( ! $of( $ev, 'confirm' ) && 'publish' === $P( $equipo )->post_status, 'F2: y el «sí» que confirmó no cuenta como pedir deshacerlo' );

/* ---------------- F4: quitar de la vista algo publicado ---------------- */
$GLOBALS['script'] = array( array( 'text' => 'La paso a borrador.', 'calls' => array( $call( array( 'action' => 'draft', 'post' => 'Inicio' ) ) ) ) );
$ev   = $events( $route( 'rest_message', $req( array( 'message' => 'me sale error 500 en la web' ) ) ) );
$card = $of( $ev, 'confirm' )[0]['action'] ?? array();
$cid3 = (int) ( $ev[0]['id'] ?? 0 );
check( true === ( $card['ack'] ?? null ) && false !== strpos( implode( ' ', (array) ( $card['warnings'] ?? array() ) ), 'está publicada' ), 'F4: pasar a borrador una página publicada lleva aviso y casilla: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$r = $route( 'rest_confirm', $req( array( 'conversation' => $cid3, 'action' => $card['id'] ?? '', 'decision' => 'approve' ) ) );
check( is_wp_error( $r ) && 'publish' === $P( $inicio )->post_status, 'F4: sin la casilla, sigue publicada' );
foreach ( array( 'private', 'trash' ) as $act ) {
	$GLOBALS['script'] = array( array( 'calls' => array( $call( array( 'action' => $act, 'post' => 'Inicio' ) ) ) ) );
	$c = $of( $events( $route( 'rest_message', $req( array( 'message' => 'quita la página de inicio' ) ) ) ), 'confirm' )[0]['action'] ?? array();
	check( true === ( $c['ack'] ?? null ) && (bool) ( $c['warnings'] ?? array() ), "F4: {$act} de algo publicado, también: " . json_encode( $c, JSON_UNESCAPED_UNICODE ) );
}
$GLOBALS['script'] = array( array( 'calls' => array( $call( array( 'action' => 'trash', 'post' => 'Notas de prueba' ) ) ) ) );
$c = $of( $events( $route( 'rest_message', $req( array( 'message' => 'tira el borrador de notas de prueba' ) ) ) ), 'confirm' )[0]['action'] ?? array();
check( false === ( $c['ack'] ?? null ) && ! preg_grep( '/publicada/', (array) ( $c['warnings'] ?? array() ) ), 'F4: un borrador a la papelera, como antes (sin casilla): ' . json_encode( $c, JSON_UNESCAPED_UNICODE ) );

/* ---------------- F5: las instrucciones ---------------- */
$sys = Digitalisimo_AI_Assistant::system_prompt();
check( false !== strpos( $sys, 'tal cual' ) && false !== strpos( $sys, 'sin aplicarla' ), 'F5: lo concreto que pide la persona (cuántos, orden, texto, color) se hace tal cual; otra opción se propone sin aplicarla' );
check( false !== strpos( $sys, '«Esta parte»' ) && false !== strpos( $sys, 'captura' ), 'F5: «esta parte» con una captura: decir cuál sección entendió antes de cambiar en lote' );
// Las guías de una herramienta van en su descripción (el tope C6 de tests/ia-assistant-contexto.php).
$reader = dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-site-reader.php';
if ( file_exists( $reader ) ) require_once $reader;
$rdesc = class_exists( 'Digitalisimo_AI_Site_Reader' ) ? (string) ( Digitalisimo_AI_Site_Reader::definitions()['digitalisimo-ia/read-page-text']['description'] ?? '' ) : '';
check( false !== strpos( $rdesc, 'error 500' ) && false !== strpos( $rdesc, 'la hora' ) && false !== strpos( $rdesc, 'Nunca despubliques' ) && strlen( $rdesc ) <= 2000, 'F5: ante un error del sitio, dirección y hora, revisar esa dirección y nunca despublicar ni deshacer como arreglo (read-page-text, ' . strlen( $rdesc ) . ' bytes)' );
$mdesc = (string) Digitalisimo_AI_Post_Manage::definition()['description'];
check( false !== strpos( $mdesc, 'nunca como arreglo' ) && mb_strlen( $mdesc ) <= 2000, 'F5: post-manage tampoco despublica como arreglo (' . mb_strlen( $mdesc ) . ')' );

/* ---------------- F6: sin nombres de terceros ---------------- */
check( false !== strpos( $sys, 'Elementor u otros nombres de terceros' ) && false !== strpos( $sys, 'e-heading' ), 'F6: la regla está en las instrucciones' );
$T = 'Digitalisimo_AI_Assistant_Tools';
$own = method_exists( $T, 'own_names' ) ? function ( $t ) use ( $T ) { return $T::own_names( $t ); } : function ( $t ) { return $t; };
foreach ( array(
	'Lo armé con Elementor y quedó bien.'                 => 'Lo armé con DIGITALÍSIMO Elements y quedó bien.',
	'Elementor Pro ya está activo.'                       => 'DIGITALÍSIMO Elements ya está activo.',
	'Tu tema es Hello Elementor.'                         => 'Tu tema es DIGITALÍSIMO.',
	'Ver elementor.com o el archivo elementor.php'        => 'Ver elementor.com o el archivo elementor.php',
	'el constructor de ELEMENTOR no lo deja'              => 'el constructor de DIGITALÍSIMO Elements no lo deja',
) as $in => $want ) {
	check( $want === $own( $in ), 'F6: «' . $in . '» → «' . $own( $in ) . '»' );
}
foreach ( array(
	'[Editarla](https://sitio.test/wp-admin/post.php?post=7&action=elementor)',
	'Abre https://sitio.test/?elementor-preview=7 para verla.',
	'Corre `elementor flush-css` en la consola.',
	'La herramienta elementor/build-composition respondió.',
) as $keep ) {
	check( $keep === $own( $keep ), 'F6: no toca direcciones, enlaces, código ni nombres de herramientas: ' . $own( $keep ) );
}
// (Sin «Listo:»: sin ninguna herramienta en el turno, dar algo por hecho repetiría el paso; tests/ia-assistant-fallas3.php, A2.)
$GLOBALS['script'] = array( 'La portada se arma con Elementor; [Editarla](https://sitio.test/wp-admin/post.php?post=7&action=elementor).' );
$ev   = $events( $route( 'rest_message', $req( array( 'message' => '¿con qué está hecha mi portada?' ) ) ) );
$said = implode( ' ', array_map( function ( $e ) { return $e['message']['text'] ?? ''; }, $of( $ev, 'message' ) ) );
check( false !== strpos( $said, 'se arma con DIGITALÍSIMO Elements' ) && false !== strpos( $said, 'action=elementor' ), 'F6: la respuesta que ve la persona: ' . $said );

/* ---------------- F7: lo que encontró la revisión crítica ---------------- */
$done_on = function ( $ability, $change, $post ) { return array( array( 'role' => 'user', 'text' => 'hazlo' ), array( 'role' => 'tool', 'ability' => $ability, 'confirmed' => true, 'change' => $change, 'post' => $post ) ); };
$sl = new ReflectionMethod( 'Digitalisimo_AI_Assistant', 'second_look' );
if ( PHP_VERSION_ID < 80100 ) $sl->setAccessible( true );
$look = function ( array $messages, $name, array $input ) use ( $sl ) { return $sl->invoke( null, array( 'messages' => $messages ), array( 'name' => $name ), $input ); };
$done = function ( $ability, $change ) { return array( array( 'role' => 'user', 'text' => 'hazlo' ), array( 'role' => 'tool', 'ability' => $ability, 'confirmed' => true, 'change' => $change ) ); };
$stops = function ( $got ) { return isset( $got['stop'] ) && false !== strpos( (string) $got['stop'], 'acaba de confirmar' ); };
// La tienda da el id en datos.change.id: resolve() lo guarda.
$cm = method_exists( 'Digitalisimo_AI_Assistant', 'change_of' ) ? new ReflectionMethod( 'Digitalisimo_AI_Assistant', 'change_of' ) : null;
if ( $cm && PHP_VERSION_ID < 80100 ) $cm->setAccessible( true );
$of_change = function ( $data ) use ( $cm ) { return $cm ? $cm->invoke( null, array( 'status' => 'ok', 'data' => $data ) ) : null; };
check( 'abcdef0123456789' === $of_change( array( 'id' => 9, 'change' => array( 'id' => 'abcdef0123456789', 'undoable' => true ) ) ) && 'c_1' === $of_change( array( 'change_id' => 'c_1' ) ) && '' === $of_change( array( 'ok' => true ) ), 'F7: el id del cambio confirmado, también si viene en datos.change.id (la tienda)' );
check( $stops( $look( $done( 'digitalisimo-woo/products', 'abcdef0123456789' ), 'digitalisimo-woo/products', array( 'action' => 'undo', 'change_id' => 'abcdef0123456789' ) ) ), 'F7: deshacer en la tienda lo recién confirmado, no' );
check( $stops( $look( $done( 'digitalisimo-woo/products', '' ), 'digitalisimo-woo/products', array( 'action' => 'undo', 'change_id' => 'abcdef0123456789' ) ) ), 'F7: si lo confirmado no guardó id, cuenta como ese cambio' );
check( $stops( $look( $done( 'digitalisimo-ia/site-settings', 'ab12cd' ), 'digitalisimo-ia/site-settings', array( 'action' => 'Undo', 'change_id' => ' AB12CD ' ) ) ), 'F7: con el id en mayúsculas o con espacios, igual' );
// SEO: deshacer es otra herramienta (revert-*), con el change_id del cambio.
foreach ( array( 'update-post-seo' => 'revert-post-seo', 'update-settings' => 'revert-settings', 'update-redirection' => 'revert-redirection' ) as $made => $back ) {
	check( $stops( $look( $done( 'digitalisimo-seo/' . $made, 'seo_1' ), 'digitalisimo-seo/' . $back, array( 'change_id' => 'seo_1' ) ) ), "F7: SEO {$back} de lo recién confirmado, no" );
}
check( array() === $look( $done( 'digitalisimo-seo/update-post-seo', 'seo_1' ), 'digitalisimo-seo/revert-post-seo', array( 'change_id' => 'seo_viejo' ) ), 'F7: SEO, deshacer otro cambio (de antes de la conversación) sigue como antes' );
check( array() === $look( $done( 'digitalisimo-woo/products', 'abcdef0123456789' ), 'digitalisimo-seo/revert-post-seo', array( 'change_id' => 'abcdef0123456789' ) ), 'F7: y lo de otro complemento no cuenta' );
// «Crear mi sitio»: action revert.
check( $stops( $look( $done( 'digitalisimo-ia/site-edit', '' ), 'digitalisimo-ia/site-edit', array( 'action' => 'revert' ) ) ), 'F7: site-edit revert de lo recién confirmado, no' );
$asked = array_merge( $done( 'digitalisimo-seo/update-post-seo', 'seo_1' ), array( array( 'role' => 'user', 'text' => 'regrésalo como estaba' ) ) );
$warn  = $look( $asked, 'digitalisimo-seo/revert-post-seo', array( 'change_id' => 'seo_1' ) );
check( isset( $warn['warn'] ) && ! isset( $warn['stop'] ) && ! isset( $warn['ack'] ), 'F7: si la persona escribió después, sale con el aviso (sin casilla): ' . json_encode( $warn, JSON_UNESCAPED_UNICODE ) );
// El aviso de «está publicada» sólo si el id es de una entrada: una reseña con el mismo número que una página, no.
check( array() === $look( array(), 'digitalisimo-woo/catalog', array( 'action' => 'update', 'resource' => 'review', 'id' => $inicio, 'data' => array( 'status' => 'trash' ) ) ), 'F7: la papelera de una reseña no avisa de una página' );
check( array() === $look( array(), 'digitalisimo-ia/comments', array( 'action' => 'moderate', 'id' => $inicio, 'status' => 'trash' ) ), 'F7: ni la de un comentario' );
$shop = wp_insert_post( array( 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => 'Balón oficial', 'post_content' => '', 'post_date' => '2026-10-01 08:00:00', 'post_date_gmt' => '2026-10-01 14:00:00', 'post_password' => '', 'post_author' => 1, 'post_parent' => 0 ) );
$w = $look( array(), 'digitalisimo-woo/products', array( 'action' => 'update', 'resource' => 'product', 'product_id' => $shop, 'data' => array( 'status' => 'draft' ) ) );
check( isset( $w['warn'], $w['ack'] ) && false !== strpos( $w['warn'], 'Balón oficial' ), 'F7: un producto publicado a borrador sí avisa: ' . json_encode( $w, JSON_UNESCAPED_UNICODE ) );
check( array() === $look( array(), 'digitalisimo-woo/products', array( 'action' => 'update', 'resource' => 'variation', 'product_id' => $shop, 'variation_id' => 77, 'data' => array( 'status' => 'private' ) ) ), 'F7: pero no si lo que cambia es una variación' );
check( array() === $look( array(), 'digitalisimo-woo/catalog', array( 'action' => 'update', 'resource' => 'review', 'review_id' => $inicio, 'data' => array( 'status' => 'trash' ) ) ), 'F7: ni una reseña (review_id) con el número de una página' );
$w = $look( array(), 'elementor/update-page-settings', array( 'post_id' => $inicio, 'settings' => array( 'post_status' => 'draft' ) ) );
check( isset( $w['warn'], $w['ack'] ), 'F7: una página publicada a borrador por post_id, también' );
// Un cambio y su deshacer (sin change_id) en el mismo paso: el deshacer no sale.
$contacto = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Contacto', 'post_content' => '', 'post_date' => '2026-12-03 08:00:00', 'post_date_gmt' => '0000-00-00 00:00:00', 'post_password' => '', 'post_author' => 1, 'post_parent' => 0 ) );
$GLOBALS['script'] = array( array( 'calls' => array( $call( array( 'action' => 'publish', 'post' => 'Contacto' ) ), $call( array( 'action' => 'undo' ) ) ) ), 'Listo.' );
$ev    = $events( $route( 'rest_message', $req( array( 'message' => 'publica contacto' ) ) ) );
$steps = array_map( function ( $e ) { return $e['message']['status'] ?? ''; }, $of( $ev, 'tool' ) );
check( 1 === count( $of( $ev, 'confirm' ) ) && in_array( 'skipped', $steps, true ), 'F7: un cambio y su deshacer en el mismo paso: sólo sale el cambio (' . count( $of( $ev, 'confirm' ) ) . ' tarjetas; ' . implode( ', ', $steps ) . ')' );
// El filtro de nombres no toca lo que va entre comillas: es un texto de la persona o de su sitio.
foreach ( array(
	'Tu página «Curso de Elementor Pro para principiantes» ya está publicada.',
	'¿Pongo en tu portada: «Somos expertos en Elementor y WordPress»?',
	'El título “Elementor para todos” quedó.',
) as $keep ) {
	check( $keep === $own( $keep ), 'F6: lo entrecomillado se queda tal cual: ' . $own( $keep ) );
}
check( 'Lo armé con DIGITALÍSIMO Elements: «Inicio» quedó.' === $own( 'Lo armé con Elementor: «Inicio» quedó.' ), 'F6: fuera de las comillas, sí cambia: ' . $own( 'Lo armé con Elementor: «Inicio» quedó.' ) );

/* ---------------- F8: lo que encontró la verificación de afc6f89a ---------------- */
// revert-post-seo sólo lleva post_id: deshace el último update-post-seo confirmado de esa entrada.
check( $stops( $look( $done_on( 'digitalisimo-seo/update-post-seo', 'h_77', 12 ), 'digitalisimo-seo/revert-post-seo', array( 'post_id' => 12 ) ) ), 'F8: revert-post-seo (sólo post_id) de lo recién confirmado en esa entrada, no' );
check( $stops( $look( $done( 'digitalisimo-seo/update-post-seo', '' ), 'digitalisimo-seo/revert-post-seo', array( 'post_id' => 12 ) ) ), 'F8: si lo confirmado no guardó la entrada, cuenta como esa' );
check( array() === $look( $done_on( 'digitalisimo-seo/update-post-seo', 'h_77', 13 ), 'digitalisimo-seo/revert-post-seo', array( 'post_id' => 12 ) ), 'F8: el de otra entrada sigue como antes' );
check( array() === $look( $done_on( 'digitalisimo-seo/update-settings', 's1', 0 ), 'digitalisimo-seo/revert-post-seo', array( 'post_id' => 12 ) ), 'F8: y un cambio de otra cosa del SEO no cuenta' );
// La conversación guarda la entrada del cambio confirmado (post_id).
$GLOBALS['script'] = array( array( 'calls' => array( $call( array( 'action' => 'publish', 'post_id' => $notas ) ) ) ) );
$ev    = $events( $route( 'rest_message', $req( array( 'message' => 'publica notas de prueba' ) ) ) );
$cid8  = (int) ( $ev[0]['id'] ?? 0 );
$GLOBALS['script'] = array( 'Listo.' );
$events( $route( 'rest_confirm', $req( array( 'conversation' => $cid8, 'action' => $of( $ev, 'confirm' )[0]['action']['id'] ?? '', 'decision' => 'approve' ) ) ) );
$kept = array_values( array_filter( $conv( $cid8 )['messages'], function ( $m ) { return 'tool' === $m['role'] && ! empty( $m['confirmed'] ); } ) );
check( 'publish' === $P( $notas )->post_status && $notas === ( $kept[0]['post'] ?? null ), 'F8: lo confirmado recuerda su entrada: ' . json_encode( $kept[0] ?? null, JSON_UNESCAPED_UNICODE ) );
// Un deshacer sin id ANTES del cambio, en el mismo paso: tampoco sale (la tarjeta diría una cosa y haría otra).
$ayer = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Cambio de ayer', 'post_content' => '', 'post_date' => '2026-12-03 08:00:00', 'post_date_gmt' => '0000-00-00 00:00:00', 'post_password' => '', 'post_author' => 1, 'post_parent' => 0 ) );
$GLOBALS['script'] = array( array( 'calls' => array( $call( array( 'action' => 'publish', 'post' => 'Cambio de ayer' ) ) ) ) );
$ev = $events( $route( 'rest_message', $req( array( 'message' => 'publica cambio de ayer' ) ) ) );
$GLOBALS['script'] = array( 'Listo.' );
$events( $route( 'rest_confirm', $req( array( 'conversation' => (int) ( $ev[0]['id'] ?? 0 ), 'action' => $of( $ev, 'confirm' )[0]['action']['id'] ?? '', 'decision' => 'approve' ) ) ) );
$reves = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Paso al revés', 'post_content' => '', 'post_date' => '2026-12-03 08:00:00', 'post_date_gmt' => '0000-00-00 00:00:00', 'post_password' => '', 'post_author' => 1, 'post_parent' => 0 ) );
$GLOBALS['script'] = array( array( 'calls' => array( $call( array( 'action' => 'undo' ) ), $call( array( 'action' => 'publish', 'post' => 'Paso al revés' ) ) ) ), 'Listo.' );
$ev    = $events( $route( 'rest_message', $req( array( 'message' => 'publica paso al revés' ) ) ) );
$cards = $of( $ev, 'confirm' );
check( 1 === count( $cards ) && false !== strpos( (string) ( $cards[0]['action']['text'] ?? '' ), 'Paso al revés' ), 'F8: deshacer sin id antes del cambio, en el mismo paso: sólo sale el cambio (' . implode( ' | ', array_map( function ( $c ) { return $c['action']['text'] ?? ''; }, $cards ) ) . ')' );
$seo_step = $sl->invoke( null, array( 'messages' => array() ), array( 'name' => 'digitalisimo-seo/revert-post-seo' ), array( 'post_id' => 12 ), array( 'digitalisimo-seo/update-post-seo' ) );
check( isset( $seo_step['stop'] ), 'F8: revert-post-seo en el mismo paso que un update-post-seo, tampoco' );
// El filtro: sólo «…» y “…” quedan tal cual; las comillas rectas no protegen (ni una sola desactiva el filtro).
foreach ( array(
	'Tu sitio usa "Elementor" y también Elementor.' => 'Tu sitio usa "DIGITALÍSIMO Elements" y también DIGITALÍSIMO Elements.',
	'Una " sin cerrar y luego Elementor al final.'  => 'Una " sin cerrar y luego DIGITALÍSIMO Elements al final.',
	'Una « sin cerrar y luego Elementor al final.'  => 'Una « sin cerrar y luego DIGITALÍSIMO Elements al final.',
) as $in => $want ) {
	check( $want === $own( $in ), 'F8: «' . $in . '» → «' . $own( $in ) . '»' );
}
$big = str_repeat( '" « “ Elementor ', 20000 );
$t0  = microtime( true );
$out = $own( $big );
check( 0 === substr_count( $out, 'Elementor' ) && 20000 === substr_count( $out, 'DIGITALÍSIMO Elements' ) && 0 === preg_last_error(), 'F8: 60 000 comillas sin pareja: filtra todo, sin fallar (' . (int) ( 1000 * ( microtime( true ) - $t0 ) ) . ' ms)' );

echo "Asistente IA, lo confirmado: $checks comprobaciones correctas.\n";
