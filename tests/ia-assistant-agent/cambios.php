<?php
/**
 * Lo común de las pruebas de las herramientas del Asistente que cambian una parte del sitio con tarjeta y deshacer
 * (menús, widgets, logo e ícono, formularios): WordPress mínimo, el Asistente con el modelo simulado y ayudas para
 * mandar un mensaje, ver la tarjeta y confirmarla. Uso: `$tool = 'menus'; require __DIR__ . '/ia-assistant-agent/cambios.php';`
 * Con el código de antes la herramienta no existe: la prueba sigue hasta sus comprobaciones, que fallan.
 */
require __DIR__ . '/wp.php';
$root = dirname( __DIR__, 2 ) . '/digitalisimo-ia-tools/includes/';
require $root . 'class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '' ) as $part ) {
	require_once $root . 'class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
}
foreach ( array( 'change-tool', $tool ) as $part ) {
	if ( file_exists( $root . 'class-digitalisimo-ai-' . $part . '.php' ) ) {
		require_once $root . 'class-digitalisimo-ai-' . $part . '.php';
	}
}
function rest_get_authenticated_app_password() { return null; }
if ( ! function_exists( 'get_post_types' ) ) {
	function get_post_types( $args = array(), $output = 'names' ) { return array( 'post' => 'post', 'page' => 'page', 'product' => 'product', 'attachment' => 'attachment' ); }
}
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
$GLOBALS['script'] = array();
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['model_calls'][] = $request; return $GLOBALS['script'] ? array_shift( $GLOBALS['script'] ) : 'Listo.'; } );

/** Una petición del Asistente con su nonce. */
function t_req( array $params = array() ) { return new WP_REST_Request( $params, array( 'X-Digitalisimo-Assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) ); }
/** La ruta REST con su permiso, como la llama el navegador. */
function t_route( $callback, WP_REST_Request $request ) {
	static $desk = null;
	if ( null === $desk ) {
		$desk = new ReflectionProperty( 'Digitalisimo_AI_Assistant_Context', 'desk' );
		if ( PHP_VERSION_ID < 80100 ) $desk->setAccessible( true );
	}
	$desk->setValue( null, 0 );
	$allowed = Digitalisimo_AI_Assistant::permission( $request );
	$res     = true === $allowed ? call_user_func( array( 'Digitalisimo_AI_Assistant', $callback ), $request ) : $allowed;
	check( $res instanceof WP_REST_Response, 'La ruta responde con eventos: ' . ( is_wp_error( $res ) ? $res->get_error_message() : gettype( $res ) ) );
	return $res->data['events'];
}
function t_of( array $events, $type ) { return array_values( array_filter( $events, function ( $e ) use ( $type ) { return $e['type'] === $type; } ) ); }
/**
 * El modelo llama a la herramienta con esa entrada y luego dice «Listo.». Devuelve los eventos: `confirm` (la
 * tarjeta), `tool` (lo que se ejecutó o se negó).
 */
function t_ask( $tool_name, array $input, $message = 'hazlo', $conversation = 0 ) {
	static $n = 0;
	$GLOBALS['script'] = array( array( 'text' => 'Va.', 'calls' => array( array( 'id' => 'toolu_c' . ( ++$n ), 'name' => $tool_name, 'input' => $input ) ) ), 'Listo.' );
	$params            = array( 'message' => $message );
	if ( $conversation ) {
		$params['conversation'] = $conversation;
	}
	return t_route( 'rest_message', t_req( $params ) );
}
/** La tarjeta (una sola) de unos eventos, o null. */
function t_card( array $events ) { $c = t_of( $events, 'confirm' ); return 1 === count( $c ) ? $c[0]['action'] : null; }
/** Confirma la tarjeta («Sí, hazlo», con la casilla si la pide) y devuelve el paso ejecutado. */
function t_yes( array $events ) {
	$card = t_card( $events );
	$GLOBALS['script'] = array( 'Listo.' );
	$ev = t_route( 'rest_confirm', t_req( array( 'conversation' => $events[0]['id'] ?? 0, 'action' => $card['id'] ?? '', 'decision' => 'approve', 'explicit' => ! empty( $card['ack'] ) ? '1' : '' ) ) );
	return t_of( $ev, 'tool' )[0]['message'] ?? array();
}
/** Lo último que la herramienta le devolvió al modelo (estado, datos o motivo). */
function t_sent() { $last = end( $GLOBALS['model_calls'] )['messages']; foreach ( array_reverse( $last ) as $m ) if ( 'tool' === $m['role'] ) return json_decode( $m['content'], true ); return null; }
/** La frase de una tarjeta en llano: sin números, nombres internos ni palabras en inglés. */
function t_plain( $text ) { return '' !== (string) $text && ! preg_match( '/\d|\b(post|posts|page|pages|menu|menus|item|items|widget|widgets|sidebar|term|ID|slug|undo|location|custom|taxonomy|category|attachment|logo_id|site_icon|custom_logo|email_to|submit_actions|form_id|element)\b/i', (string) $text ); }
function t_json( $v ) { return json_encode( $v, JSON_UNESCAPED_UNICODE ); }
