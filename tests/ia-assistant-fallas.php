<?php
/**
 * IA Tools · fallas del Asistente IA vistas en conversaciones reales (2026-12-07), sin WordPress y con el modelo
 * simulado (`digitalisimo_ai_assistant_pre_model`):
 *   F1  una respuesta cortada por el tope de salida se repite UNA vez con esfuerzo `medium` y la nota de armar por
 *       secciones (mode: append); si sale bien, no hay aviso; si vuelve a cortarse, el aviso de siempre;
 *   F2  la estructura de una página grande se recorta por niveles, no por bytes: el id de la ÚLTIMA sección llega al
 *       modelo (también compactada en un turno posterior), con `faltan_nodos` y `pide_con`, y su rama se pide con
 *       element_id; la descripción dice «nunca uses un id que no viste»;
 *   F4  tras crear un borrador, un cambio sobre ESE borrador en el mismo turno (su SEO) no se frena con «No se
 *       propuso» (publicarlo, borrarlo o cambiarle el estado, sí); su vista previa corre como lectura, corta y sin
 *       revocar nada; la de otra página, con tarjeta;
 *   F7  `digitalisimo_site_*` (p. ej. `digitalisimo_site_none`) es «no se aplicó nada», no resultado desconocido;
 *   F9  `herramienta` en los resultados es siempre el nombre de la herramienta; un nombre con otra convención
 *       (`digitalisimo-read-page-text`) se resuelve si hay un solo candidato;
 *   F12 una tarjeta caducada que la persona aprueba se vuelve a proponer si el documento no cambió (huella, sin la
 *       caché de Elementor), con la clase y la casilla de ahora; sin documento, con un aviso neutro; si cambió, nada;
 *   F14 `style` como objeto en manage-elements y como texto en build-composition se normalizan.
 * El «ya está así» de post-terms (F13) está en tests/ia-assistant-terminos.php (M20) y `creado_con_asistente` de
 * site-profile en tests/ia-site-wizard.php (W9).
 * Uso: php tests/ia-assistant-fallas.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', '' ) as $part ) require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';

$T = 'Digitalisimo_AI_Assistant_Tools';
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
add_filter( 'digitalisimo_ai_assistant_trusted_prefixes', function ( $p ) { $p[] = 'demo/'; return $p; } );
add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
$ab_meta = function ( $readonly, $destructive ) { return array( 'annotations' => array( 'readonly' => $readonly, 'destructive' => $destructive ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) ); };
$can  = function () { return current_user_can( 'edit_posts' ); };

/* ---------------- Una página con 12 secciones × 10 elementos (cada uno con 2 widgets) ---------------- */
$sections = array();
for ( $s = 1; $s <= 12; $s++ ) {
	$kids = array();
	for ( $k = 1; $k <= 10; $k++ ) {
		$kids[] = array( 'id' => sprintf( 'c%02d%02d', $s, $k ), 'elType' => 'container', 'title' => 'Columna ' . $k, 'elements' => array(
			array( 'id' => sprintf( 'h%02d%02d', $s, $k ), 'elType' => 'widget', 'widgetType' => 'heading', 'title' => 'Título de la columna ' . $k . ' de la sección ' . $s ),
			array( 'id' => sprintf( 't%02d%02d', $s, $k ), 'elType' => 'widget', 'widgetType' => 'text-editor', 'title' => 'Texto de la columna ' . $k . ' de la sección ' . $s ),
		) );
	}
	$sections[] = array( 'id' => sprintf( 'sec%04d', $s ), 'elType' => 'container', 'title' => 'Sección ' . $s, 'elements' => $kids );
}
$find = function ( array $nodes, $id ) use ( &$find ) { foreach ( $nodes as $n ) { if ( $n['id'] === $id ) return $n; $in = $find( $n['elements'] ?? array(), $id ); if ( $in ) return $in; } return null; };
wp_register_ability( 'elementor/get-page-structure', array( 'label' => 'Estructura de página', 'description' => 'Returns a lean Elementor element tree skeleton. Optionally scope to a subtree via element_id.', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'element_id' => array( 'type' => 'string' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) use ( $sections, $find ) {
	$GLOBALS['structure_calls'][] = $in;
	if ( ! empty( $in['element_id'] ) ) { $node = $find( $sections, (string) $in['element_id'] ); return $node ? array( 'elements' => array( $node ) ) : new WP_Error( 'element_not_found', 'Element not found in this document.', array( 'status' => 404 ) ); }
	return array( 'elements' => $sections );
}, 'meta' => $ab_meta( true, false ) ) );
wp_register_ability( 'elementor/create-page', array( 'label' => 'Crear página', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'title' => array( 'type' => 'string' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) { $id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => $in['title'] ?? 'Sin título', 'post_name' => 'borrador-' . count( $GLOBALS['posts'] ) ) ); $GLOBALS['created'][] = $id; return array( 'id' => $id, 'status' => 'draft' ); }, 'meta' => $ab_meta( false, false ) ) );
wp_register_ability( 'elementor/create-preview-link', array( 'label' => 'Vista previa', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'expires_in_minutes' => array( 'type' => 'integer' ), 'revoke_previous_links' => array( 'type' => 'boolean' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) { $GLOBALS['previews'][] = $in['post_id']; $GLOBALS['preview_inputs'][] = $in; return array( 'url' => 'https://sitio.test/?vista=1', 'post_id' => $in['post_id'] ); }, 'meta' => $ab_meta( false, false ) ) );
wp_register_ability( 'digitalisimo-seo/update-post-seo', array( 'label' => 'SEO de una página', 'category' => 'digitalisimo-seo', 'input_schema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'description' => array( 'type' => 'string' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) { $GLOBALS['seo'][] = $in; return array( 'ok' => true ); }, 'meta' => $ab_meta( false, false ) ) );
wp_register_ability( 'demo/set-title', array( 'label' => 'Cambiar el título', 'category' => 'demo', 'input_schema' => array( 'type' => 'object', 'required' => array( 'post_id', 'title' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'title' => array( 'type' => 'string' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) { $GLOBALS['titled'][] = $in; $GLOBALS['posts'][ (int) $in['post_id'] ]->post_title = $in['title']; return array( 'ok' => true ); }, 'meta' => $ab_meta( false, false ) ) );
Digitalisimo_AI_Assistant_Ability::register();

$GLOBALS['script'] = array(); $GLOBALS['model_calls'] = array();
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['model_calls'][] = $request; $next = $GLOBALS['script'] ? array_shift( $GLOBALS['script'] ) : 'Listo.'; return $next instanceof Closure ? $next( $request ) : $next; } );
$req    = function ( array $params = array() ) { return new WP_REST_Request( $params, array( 'X-Digitalisimo-Assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) ); };
$events = function ( $response ) { check( $response instanceof WP_REST_Response, 'La ruta responde con eventos: ' . ( is_wp_error( $response ) ? $response->get_error_message() : gettype( $response ) ) ); return $response instanceof WP_REST_Response ? $response->data['events'] : array(); };
$of     = function ( $events, $type ) { return array_values( array_filter( $events, function ( $e ) use ( $type ) { return $e['type'] === $type; } ) ); };
$call   = function ( $name, array $input = array() ) { static $n = 0; return array( 'id' => 'toolu_f' . ( ++$n ), 'name' => $name, 'input' => $input ); };
$say    = function ( $text, $conversation = 0 ) use ( $events, $req ) { return $events( Digitalisimo_AI_Assistant::rest_message( $req( array_filter( array( 'message' => $text, 'conversation' => $conversation ) ) ) ) ); };
$notes  = function ( $ev ) use ( $of ) { return implode( ' | ', array_map( function ( $e ) { return (string) ( $e['message']['text'] ?? '' ); }, $of( $ev, 'message' ) ) ); };
$toolmsgs = function ( array $request ) { return array_values( array_filter( $request['messages'], function ( $m ) { return 'tool' === $m['role']; } ) ); };

/* ---------------- F1: respuesta cortada por el tope de salida ---------------- */
// (El reintento no dice que ya quedó: sin ninguna herramienta en el turno, eso lo repetiría otra vez; tests/ia-assistant-fallas3.php, A2.)
$GLOBALS['script'] = array( array( 'text' => 'Armo la landing completa: <e-flexbox configuration-id="hero"', 'truncated' => true ), 'Voy a armar la landing por secciones.' );
$before = count( $GLOBALS['model_calls'] );
$ev     = $say( 'hazme una landing larga' );
$f1     = array_slice( $GLOBALS['model_calls'], $before );
check( 2 === count( $f1 ), 'F1: tras el corte se repite el mismo paso una vez (' . count( $f1 ) . ' llamadas)' );
check( 'high' === ( $f1[0]['effort'] ?? '' ) && 'medium' === ( $f1[1]['effort'] ?? '' ) && $f1[0]['model'] === $f1[1]['model'], 'F1: el reintento va con esfuerzo medium y el mismo modelo: ' . json_encode( array_column( $f1, 'effort' ) ) );
check( false === strpos( $f1[0]['system'], 'mode: append' ) && false !== strpos( (string) ( $f1[1]['system_parts']['variable'] ?? '' ), 'mode: append' ) && $f1[0]['system_parts']['fixed'] === $f1[1]['system_parts']['fixed'], 'F1: la nota de armar por secciones va sólo en el reintento, al final (la parte fija, y su caché, no cambian)' );
check( false === strpos( $notes( $ev ), 'cortada' ) && false !== strpos( $notes( $ev ), 'por secciones' ), 'F1: sin aviso de respuesta cortada; llega la respuesta del reintento: ' . $notes( $ev ) );
// Si vuelve a cortarse, el aviso de siempre (y sólo un reintento).
$GLOBALS['script'] = array( array( 'text' => '', 'truncated' => true ), array( 'text' => '', 'truncated' => true ), 'No debería llegar.' );
$before = count( $GLOBALS['model_calls'] );
$ev     = $say( 'otra landing larga' );
check( 2 === count( $GLOBALS['model_calls'] ) - $before && false !== strpos( $notes( $ev ), 'cortada' ), 'F1: cortada otra vez, el aviso de siempre tras un solo reintento: ' . $notes( $ev ) );
// Con llamadas cortadas, tampoco se ejecuta nada del primer intento.
$GLOBALS['script'] = array( array( 'text' => '', 'calls' => array( $call( 'digitalisimo-create-page', array( 'title' => 'Cortada' ) ) ), 'truncated' => true ), 'Hecho por partes.' );
$GLOBALS['created'] = array();
$ev = $say( 'crea la página larga' );
check( array() === $GLOBALS['created'] && false === strpos( $notes( $ev ), 'cortada' ), 'F1: las acciones de la respuesta cortada no se ejecutan y el reintento sigue normal' );

/* ---------------- F2: la estructura de una página grande, por niveles ---------------- */
$catalog = $T::catalog();
$desc    = $catalog['elementor/get-page-structure']['description'] ?? '';
check( false !== strpos( $desc, 'Nunca uses un id que no viste' ) && false !== strpos( $desc, 'element_id' ), 'F2: la descripción de la estructura dice cómo pedir una rama y que no se inventan ids: ' . $desc );
$raw = $T::as_data( 'elementor/get-page-structure', $T::run( $catalog['elementor/get-page-structure'], array( 'post_id' => 9 ) ) );
$got = json_decode( $raw, true );
check( strlen( $raw ) <= $T::DATA_MAX && is_array( $got ), 'F2: cabe en el tope y es JSON válido (' . strlen( $raw ) . ' bytes)' );
check( is_array( $got['datos'] ?? null ) && 12 === count( $got['datos']['elements'] ?? array() ) && 'sec0012' === ( $got['datos']['elements'][11]['id'] ?? '' ), 'F2: están las 12 secciones de primer nivel, con el id de la última' );
check( ( $got['faltan_nodos'] ?? 0 ) > 0 && 'element_id' === ( $got['pide_con'] ?? '' ), 'F2: dice cuántos nodos faltan y cómo pedirlos: ' . json_encode( array( $got['faltan_nodos'] ?? null, $got['pide_con'] ?? null ) ) );
check( 'c1210' === ( $got['datos']['elements'][11]['elements'][9]['id'] ?? '' ) && 2 === ( $got['datos']['elements'][11]['elements'][9]['children_count'] ?? 0 ), 'F2: dos niveles, y lo de abajo contado (children_count)' );
// En una conversación: el modelo ve la última sección y pide su rama.
$GLOBALS['structure_calls'] = array();
$GLOBALS['script'] = array(
	array( 'calls' => array( $call( 'digitalisimo-get-page-structure', array( 'post_id' => 9 ) ) ) ),
	function ( $request ) use ( $call, $toolmsgs ) {
		$msgs = $toolmsgs( $request );
		$seen = json_decode( end( $msgs )['content'], true );
		$last = end( $seen['datos']['elements'] )['id'];
		return array( 'calls' => array( $call( 'digitalisimo-get-page-structure', array( 'post_id' => 9, 'element_id' => $last ) ) ) );
	},
	'Listo.',
);
$before = count( $GLOBALS['model_calls'] );
$ev     = $say( 'cambia el título de la última sección' );
$cid    = $ev[0]['id'];
$last   = end( $GLOBALS['model_calls'] );
$msgs   = $toolmsgs( $last );
$branch = json_decode( end( $msgs )['content'], true );
check( 'sec0012' === ( $GLOBALS['structure_calls'][1]['element_id'] ?? '' ), 'F2: la rama se pide con el id de la última sección: ' . json_encode( $GLOBALS['structure_calls'] ) );
check( 'sec0012' === ( $branch['datos']['elements'][0]['id'] ?? '' ) && 10 === count( $branch['datos']['elements'][0]['elements'] ?? array() ) && 't1210' === ( $branch['datos']['elements'][0]['elements'][9]['elements'][1]['id'] ?? '' ), 'F2: y llega completa, hasta sus widgets' );
// Un turno después, el resultado viejo (compactado) conserva todas las secciones con sus ids.
$compact = Digitalisimo_AI_Assistant_History::compact( $raw, Digitalisimo_AI_Assistant_History::COMPACT_BYTES );
$small   = json_decode( $compact, true );
check( strlen( $compact ) <= Digitalisimo_AI_Assistant_History::COMPACT_BYTES && 'sec0012' === ( $small['datos']['elements'][11]['id'] ?? '' ) && 'element_id' === ( $small['pide_con'] ?? '' ), 'F2: compactado a ' . Digitalisimo_AI_Assistant_History::COMPACT_BYTES . ' bytes conserva el id de la última sección: ' . substr( $compact, -300 ) );
// Lo que no es un árbol se sigue cortando en bytes, como antes.
$plain = json_decode( $T::as_data( 'demo/x', array( 'status' => 'ok', 'data' => array( 'elements' => array( 'a', 'b' ), 'x' => str_repeat( 'á', 9000 ) ) ) ), true );
check( true === ( $plain['recortado'] ?? null ) && is_string( $plain['datos'] ?? null ), 'F2: un resultado que no es árbol se corta en bytes como antes' );

/* ---------------- F4: un cambio sobre el borrador recién creado ---------------- */
$GLOBALS['created'] = array(); $GLOBALS['seo'] = array(); $GLOBALS['previews'] = array();
$GLOBALS['script'] = array(
	array( 'calls' => array( $call( 'digitalisimo-create-page', array( 'title' => 'Promoción' ) ) ) ),
	function () use ( $call ) { return array( 'text' => 'Le pongo su descripción para Google.', 'calls' => array( $call( 'digitalisimo-seo-update-post-seo', array( 'post_id' => end( $GLOBALS['created'] ), 'description' => 'Promoción de temporada' ) ) ) ); },
);
$ev    = $say( 'crea la página de la promoción con su descripción para Google' );
$tools = $of( $ev, 'tool' );
$seo   = array_values( array_filter( $tools, function ( $e ) { return 'digitalisimo-seo/update-post-seo' === $e['message']['ability']; } ) );
check( 1 === count( $GLOBALS['created'] ) && ! $seo && 1 === count( $of( $ev, 'confirm' ) ) && 'digitalisimo-seo/update-post-seo' === $of( $ev, 'confirm' )[0]['action']['ability'], 'F4: el SEO del borrador recién creado no se frena («No se propuso»): sale su tarjeta: ' . json_encode( array_map( function ( $e ) { return array( $e['message']['ability'], $e['message']['status'], $e['message']['detail'] ); }, $tools ), JSON_UNESCAPED_UNICODE ) );
// La vista previa (un enlace anónimo) sigue siendo escritura; sólo la de un borrador propio corre como lectura, corta
// y sin revocar los enlaces que ya compartió el dueño.
$preview = array( 'name' => 'elementor/create-preview-link', 'schema' => array(), 'annotations' => array( 'readonly' => false, 'destructive' => false ) );
check( 'write' === $T::kind( $preview, array( 'post_id' => 5 ) ), 'F4: la vista previa, en general, es escritura (con tarjeta)' );
$GLOBALS['preview_inputs'] = array();
$GLOBALS['script'] = array(
	array( 'calls' => array( $call( 'digitalisimo-create-page', array( 'title' => 'Otra' ) ) ) ),
	function () use ( $call ) { return array( 'calls' => array( $call( 'digitalisimo-create-preview-link', array( 'post_id' => end( $GLOBALS['created'] ), 'expires_in_minutes' => 10080, 'revoke_previous_links' => false ) ) ) ); },
	'Listo.',
);
$ev = $say( 'crea otra y enséñamela' );
$pin = $GLOBALS['preview_inputs'][0] ?? array();
check( array( end( $GLOBALS['created'] ) ) === $GLOBALS['previews'] && ! $of( $ev, 'confirm' ), 'F4: la vista previa del borrador propio corre sin tarjeta y sin freno' );
check( $T::PREVIEW_READ_MINUTES === ( $pin['expires_in_minutes'] ?? null ) && ! isset( $pin['revoke_previous_links'] ), 'F4: sin tarjeta, el enlace dura a lo más ' . $T::PREVIEW_READ_MINUTES . ' minutos y no revoca nada: ' . json_encode( $pin ) );
$GLOBALS['preview_inputs'] = array();
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-create-preview-link', array( 'post_id' => end( $GLOBALS['created'] ), 'expires_in_minutes' => 15 ) ) ) ), 'Listo.' );
$say( 'otra vista previa, corta' );
check( 15 === ( $GLOBALS['preview_inputs'][0]['expires_in_minutes'] ?? null ), 'F4: una vigencia más corta se respeta' );
// La de una página publicada para que ella la vea, también sin tarjeta y corta; una que pide para compartir varios días,
// con tarjeta.
$pub4 = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Servicios', 'post_name' => 'servicios' ) );
$GLOBALS['previews'] = array(); $GLOBALS['preview_inputs'] = array();
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-create-preview-link', array( 'post_id' => $pub4, 'expires_in_minutes' => 10080 ) ) ) ), 'Aquí está.' );
$ev = $say( 'dame una vista previa de Servicios' );
check( array( $pub4 ) === $GLOBALS['previews'] && ! $of( $ev, 'confirm' ) && $T::PREVIEW_READ_MINUTES === ( $GLOBALS['preview_inputs'][0]['expires_in_minutes'] ?? null ), 'F4: la vista previa de otra página para la propia persona corre sin tarjeta y dura poco' );
$GLOBALS['previews'] = array();
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-create-preview-link', array( 'post_id' => $pub4, 'expires_in_minutes' => 10080 ) ) ) ) );
$ev = $say( 'dame un enlace de Servicios para mandárselo a mi socio, que dure una semana' );
check( array() === $GLOBALS['previews'] && 1 === count( $of( $ev, 'confirm' ) ), 'F4: un enlace largo para compartir pide tarjeta' );
$pend4 = Digitalisimo_AI_Assistant_History::get( $ev[0]['id'], 1 )['pending'];
$events( Digitalisimo_AI_Assistant::rest_confirm( $req( array( 'conversation' => $ev[0]['id'], 'action' => $pend4[0]['id'], 'decision' => 'deny' ) ) ) );
// Publicar, borrar o cambiar el estado del borrador recién creado sigue frenado en ese turno.
check( Digitalisimo_AI_Assistant::changes_state( 'elementor/publish-document', array( 'post_id' => 1 ) ) && Digitalisimo_AI_Assistant::changes_state( 'digitalisimo-ia/post-manage', array( 'action' => 'trash', 'post_id' => 1 ) ) && Digitalisimo_AI_Assistant::changes_state( 'elementor/update-page-settings', array( 'post_id' => 1, 'settings' => array( 'post_status' => 'publish' ) ) ) && ! Digitalisimo_AI_Assistant::changes_state( 'digitalisimo-seo/update-post-seo', array( 'post_id' => 1, 'description' => 'x' ) ), 'F4: qué cuenta como publicar, borrar o cambiar el estado' );
wp_register_ability( 'elementor/publish-document', array( 'label' => 'Publicar', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'post_id' => array( 'type' => 'integer' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) { $GLOBALS['published'][] = $in; return array( 'status' => 'publish' ); }, 'meta' => $ab_meta( false, true ) ) );
$GLOBALS['script'] = array(
	array( 'calls' => array( $call( 'digitalisimo-create-page', array( 'title' => 'Cuarta' ) ) ) ),
	function () use ( $call ) { return array( 'calls' => array( $call( 'digitalisimo-publish-document', array( 'post_id' => end( $GLOBALS['created'] ) ) ) ) ); },
	'Listo.',
);
$ev    = $say( 'crea la cuarta' );
$tools = $of( $ev, 'tool' );
check( ! $of( $ev, 'confirm' ) && 'skipped' === end( $tools )['message']['status'] && empty( $GLOBALS['published'] ), 'F4: publicar el borrador recién creado en el mismo turno sigue frenado' );
// Un cambio a OTRA página en el mismo turno del borrador sigue frenado.
$other = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inicio', 'post_name' => 'inicio' ) );
$GLOBALS['script'] = array(
	array( 'calls' => array( $call( 'digitalisimo-create-page', array( 'title' => 'Tercera' ) ) ) ),
	array( 'calls' => array( $call( 'digitalisimo-seo-update-post-seo', array( 'post_id' => $other, 'description' => 'x' ) ) ) ),
	'Listo.',
);
$ev = $say( 'crea la tercera' );
$tools = $of( $ev, 'tool' );
check( ! $of( $ev, 'confirm' ) && 'skipped' === end( $tools )['message']['status'], 'F4: un cambio en otra página en el mismo turno del borrador sigue frenado' );

/* ---------------- F7: «Crear mi sitio» sin sitio creado no es «desconocido» ---------------- */
check( $T::not_applied( new WP_Error( 'digitalisimo_site_none', 'Todavía no se ha creado un sitio con «Crear mi sitio».', array( 'status' => 404 ) ) ), 'F7: digitalisimo_site_none es «no se aplicó nada»' );
check( $T::not_applied( new WP_Error( 'digitalisimo_site_page', 'No encontré esa página.', array( 'status' => 400 ) ) ) && ! $T::not_applied( new WP_Error( 'digitalisimo_site_busy', 'Ocupado.', array( 'status' => 409 ) ) ) && ! $T::not_applied( new WP_Error( 'digitalisimo_site_kit_save', 'No pude.', array( 'status' => 500 ) ) ), 'F7: los 4xx previos sí; 409 y 500 nunca' );

/* ---------------- F9: nombres de herramienta ---------------- */
$cat9 = array(
	'digitalisimo-ia/read-page-text' => array( 'tool' => 'digitalisimo-ia-read-page-text' ),
	'elementor/create-page'          => array( 'tool' => 'digitalisimo-create-page' ),
	'digitalisimo-sales/create-page' => array( 'tool' => 'digitalisimo-sales-create-page' ),
	'digitalisimo-woo/products'      => array( 'tool' => 'digitalisimo-woo-products' ),
);
check( 'digitalisimo-ia/read-page-text' === $T::ability_for( $cat9, 'digitalisimo-read-page-text' ), 'F9: digitalisimo-read-page-text es digitalisimo-ia/read-page-text: «' . $T::ability_for( $cat9, 'digitalisimo-read-page-text' ) . '»' );
check( 'digitalisimo-ia/read-page-text' === $T::ability_for( $cat9, 'digitalisimo_ia/read_page_text' ) && 'digitalisimo-woo/products' === $T::ability_for( $cat9, 'digitalisimo_woo/products' ), 'F9: barra, guiones bajos o guiones: el mismo' );
check( 'elementor/create-page' === $T::ability_for( $cat9, 'digitalisimo-create-page' ) && 'elementor/create-page' === $T::ability_for( $cat9, 'elementor-create-page' ) && 'digitalisimo-sales/create-page' === $T::ability_for( $cat9, 'digitalisimo-sales-create-page' ), 'F9: los nombres exactos siguen mandando' );
$cat9['digitalisimo-ia/create-page'] = array( 'tool' => 'digitalisimo-ia-create-page' );
check( 'digitalisimo-ia/create-page' === $T::ability_for( $cat9, 'digitalisimo-ia-create-page' ) && '' === $T::ability_for( $cat9, 'digitalisimo_ia_create_page_x' ) && '' === $T::ability_for( $cat9, 'digitalisimo-read-text' ), 'F9: lo que no es ninguna, nada' );
$cat9['elementor/ia-create-page'] = array( 'tool' => 'digitalisimo-ia-create-page-2' );
check( 'elementor/create-page' === $T::ability_for( $cat9, 'elementor/create-page' ), 'F9: el nombre de la ability también vale' );
$amb = array( 'digitalisimo-ia/x-tool' => array( 'tool' => 'digitalisimo-ia-x-tool' ), 'elementor/x-tool' => array( 'tool' => 'digitalisimo-x-tool' ) );
check( 'elementor/x-tool' === $T::ability_for( $amb, 'digitalisimo-x-tool' ) && '' === $T::ability_for( $amb, 'digitalisimo_x_tool' ), 'F9: con dos candidatos no se adivina' );
$as9 = json_decode( $T::as_data( 'digitalisimo-ia/read-page-text', array( 'status' => 'ok', 'data' => array() ) ), true );
check( 'digitalisimo-ia-read-page-text' === ( $as9['herramienta'] ?? '' ), 'F9: el resultado nombra la herramienta como la ve el modelo: ' . ( $as9['herramienta'] ?? '' ) );

/* ---------------- F12: tarjeta caducada ---------------- */
$page12 = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Nosotros', 'post_name' => 'nosotros' ) );
$GLOBALS['titled'] = array();
$GLOBALS['script'] = array( array( 'text' => 'Cambio el título.', 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $page12, 'title' => 'Quiénes somos' ) ) ) ) );
$ev  = $say( 'cámbiale el título a Nosotros' );
$c12 = $ev[0]['id'];
$old = $of( $ev, 'confirm' )[0]['action']['id'];
$age = function ( $cid ) { $c = Digitalisimo_AI_Assistant_History::get( $cid, 1, true ); $c['pending'][0]['created'] = time() - 2 * HOUR_IN_SECONDS; Digitalisimo_AI_Assistant_History::save( $c ); };
$age( $c12 );
$ev  = $events( Digitalisimo_AI_Assistant::rest_confirm( $req( array( 'conversation' => $c12, 'action' => $old, 'decision' => 'approve' ) ) ) );
$new = $of( $ev, 'confirm' )[0]['action'] ?? array();
$c   = Digitalisimo_AI_Assistant_History::get( $c12, 1 );
check( array() === $GLOBALS['titled'] && ! $of( $ev, 'tool' ) && '' !== ( $new['id'] ?? '' ) && $old !== $new['id'] && 1 === count( $c['pending'] ) && $new['id'] === $c['pending'][0]['id'], 'F12: aprobada ya caducada y sin cambios en la página, se vuelve a proponer (otra tarjeta) y no se ejecuta: ' . json_encode( $of( $ev, 'tool' ), JSON_UNESCAPED_UNICODE ) );
check( false !== strpos( $notes( $ev ), 'caducado' ) && (int) $c['pending'][0]['created'] >= time() - 5, 'F12: con un aviso en llano y la hora de ahora: ' . $notes( $ev ) );
$events( Digitalisimo_AI_Assistant::rest_confirm( $req( array( 'conversation' => $c12, 'action' => $new['id'], 'decision' => 'approve' ) ) ) );
check( 1 === count( $GLOBALS['titled'] ) && 'Quiénes somos' === get_post( $page12 )->post_title, 'F12: la tarjeta nueva se confirma y se hace' );
// Si la página cambió mientras tanto, no se hace nada.
$GLOBALS['script'] = array( array( 'text' => 'Otra vez.', 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $page12, 'title' => 'Equipo' ) ) ) ) );
$ev  = $say( 'ahora ponle Equipo', $c12 );
$old = $of( $ev, 'confirm' )[0]['action']['id'];
$age( $c12 );
$GLOBALS['posts'][ $page12 ]->post_title = 'Lo cambió alguien a mano';
$GLOBALS['script'] = array( 'No se hizo.' );
$ev = $events( Digitalisimo_AI_Assistant::rest_confirm( $req( array( 'conversation' => $c12, 'action' => $old, 'decision' => 'approve' ) ) ) );
check( 1 === count( $GLOBALS['titled'] ) && ! $of( $ev, 'confirm' ) && 'cancelled' === ( $of( $ev, 'tool' )[0]['message']['status'] ?? '' ) && false !== strpos( $of( $ev, 'tool' )[0]['message']['detail'], 'ya no es igual' ), 'F12: si la página cambió, no se vuelve a proponer ni se hace: ' . json_encode( $of( $ev, 'tool' ), JSON_UNESCAPED_UNICODE ) );
// Sin documento que comprobar (un ajuste, varios a la vez): se vuelve a proponer con un aviso neutro y la clase de ahora.
wp_register_ability( 'demo/set-option', array( 'label' => 'Cambiar un ajuste', 'category' => 'demo', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'value' => array( 'type' => 'string' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) { $GLOBALS['options_set'][] = $in; return array( 'ok' => true ); }, 'meta' => $ab_meta( false, false ) ) );
$GLOBALS['script'] = array( array( 'text' => 'Va.', 'calls' => array( $call( 'demo-set-option', array( 'value' => 'azul' ) ) ) ) );
$ev  = $say( 'pon el ajuste en azul', $c12 );
$old = $of( $ev, 'confirm' )[0]['action'];
check( false === $old['ack'] && 'write' === $old['kind'], 'F12: al proponerlo era un cambio sin casilla' );
$age( $c12 );
add_filter( 'digitalisimo_ai_assistant_tool_kind', function ( $kind, $name ) { return 'demo/set-option' === $name && ! empty( $GLOBALS['now_destructive'] ) ? 'destructive' : $kind; }, 10, 3 );
$GLOBALS['now_destructive'] = true;
$ev  = $events( Digitalisimo_AI_Assistant::rest_confirm( $req( array( 'conversation' => $c12, 'action' => $old['id'], 'decision' => 'approve' ) ) ) );
$GLOBALS['now_destructive'] = false;
$new = $of( $ev, 'confirm' )[0]['action'] ?? array();
check( empty( $GLOBALS['options_set'] ) && false !== strpos( $notes( $ev ), 'La confirmación venció; revisa de nuevo antes de aceptar.' ) && false === strpos( $notes( $ev ), 'Revisé que nada cambió' ), 'F12: sin huella no dice que revisó que nada cambió: ' . $notes( $ev ) );
check( 'destructive' === ( $new['kind'] ?? '' ) && true === ( $new['ack'] ?? null ), 'F12: la tarjeta nueva se arma con la clase y la casilla de ahora: ' . json_encode( array( $new['kind'] ?? null, $new['ack'] ?? null ) ) );
$events( Digitalisimo_AI_Assistant::rest_confirm( $req( array( 'conversation' => $c12, 'action' => $new['id'], 'decision' => 'deny' ) ) ) );
// Las metas que Elementor regenera solas no cuentan como cambio; las demás sí.
$mh = array( $T, 'meta_hash' );
check( $mh( array( 'precio' => array( '10' ), '_elementor_css' => array( 'a' ), '_elementor_page_assets' => array( 'x' ), '_elementor_element_cache' => array( 'c' ), '_algo_cache' => array( '1' ), '_edit_lock' => array( '1:1' ), '_edit_last' => array( '1' ) ) ) === $mh( array( '_edit_lock' => array( '9:9' ), 'precio' => array( '10' ), '_elementor_css' => array( 'b' ) ) ) && $mh( array( 'precio' => array( '10' ) ) ) !== $mh( array( 'precio' => array( '12' ) ) ), 'F12: la huella no cambia por la caché de Elementor ni por «alguien lo está editando», sí por un dato real' );
// Cancelar una caducada sigue siendo cancelar.
$GLOBALS['script'] = array( array( 'text' => 'Va.', 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $page12, 'title' => 'Uno' ) ) ) ) );
$ev  = $say( 'ponle Uno', $c12 );
$old = $of( $ev, 'confirm' )[0]['action']['id'];
$age( $c12 );
$ev  = $events( Digitalisimo_AI_Assistant::rest_confirm( $req( array( 'conversation' => $c12, 'action' => $old, 'decision' => 'deny' ) ) ) );
check( ! $of( $ev, 'confirm' ) && 'cancelled' === ( $of( $ev, 'tool' )[0]['message']['status'] ?? '' ), 'F12: «No» en una caducada la cancela' );

/* ---------------- F14: style en sus dos formas ---------------- */
$me = array( 'name' => 'elementor/manage-elements', 'schema' => array( 'type' => 'object', 'properties' => array( 'operations' => array( 'type' => 'array' ) ) ) );
$in = $T::prepare_input( $me, array( 'post_id' => 3, 'operations' => array( array( 'action' => 'update', 'element_id' => 'a1', 'style' => array( 'color' => '#111', 'fontSize' => '18px', '&:hover' => array( 'color' => '#222' ) ) ), array( 'action' => 'update', 'element_id' => 'a2', 'style' => '{"padding":"8px"}' ), array( 'action' => 'update', 'element_id' => 'a3', 'style' => 'margin: 0;' ) ) ) );
check( 'color: #111; font-size: 18px; &:hover { color: #222; }' === $in['operations'][0]['style'] && 'padding: 8px;' === $in['operations'][1]['style'] && 'margin: 0;' === $in['operations'][2]['style'], 'F14: manage-elements acepta style como objeto (o JSON) y lo pasa a CSS: ' . json_encode( array_column( $in['operations'], 'style' ) ) );
$bc = array( 'name' => 'elementor/build-composition', 'schema' => array( 'type' => 'object', 'properties' => array( 'style' => array( 'type' => 'object' ), 'xml_structure' => array( 'type' => 'string' ) ) ) );
$in = $T::prepare_input( $bc, array( 'post_id' => 3, 'xml_structure' => '<e-flexbox configuration-id="hero"><e-heading configuration-id="titulo"></e-heading></e-flexbox>', 'style' => array( 'hero' => array( 'padding' => '40px' ), 'titulo' => 'color: red;' ) ) );
check( array( 'hero' => 'padding: 40px;', 'titulo' => 'color: red;' ) === $in['style'], 'F14: build-composition acepta un objeto de propiedades por elemento: ' . json_encode( $in['style'] ) );
$in = $T::prepare_input( $bc, array( 'post_id' => 3, 'xml_structure' => '<e-heading configuration-id="solo"></e-heading>', 'style' => 'color: blue;' ) );
check( array( 'solo' => 'color: blue;' ) === $in['style'], 'F14: build-composition con CSS en texto y un solo elemento: ese elemento: ' . json_encode( $in['style'] ) );
$in = $T::prepare_input( $bc, array( 'post_id' => 3, 'xml_structure' => '<e-flexbox configuration-id="a"><e-heading configuration-id="b"></e-heading></e-flexbox>', 'style' => 'color: blue;' ) );
check( 'color: blue;' === $in['style'], 'F14: con varios elementos no se adivina a cuál va' );

echo "OK ia-assistant-fallas: {$checks} comprobaciones\n";
