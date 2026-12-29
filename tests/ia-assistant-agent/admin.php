<?php
/**
 * Lo común de las pruebas de las herramientas de administración del Asistente (Digitalisimo_AI_Admin_Tool: ajustes,
 * perfil, sistema, herramientas, tema y red): el arnés de cambios.php, la clase base y las herramientas pedidas, más
 * lo de WordPress que usan todas. Uso: `$admin = array( 'settings' ); require __DIR__ . '/ia-assistant-agent/admin.php';`
 * Con el código de antes las herramientas no existen: la prueba sigue hasta sus comprobaciones, que fallan.
 */
$tool = 'admin-tool';
require __DIR__ . '/cambios.php';
foreach ( array_merge( array( 'users', 'plugins', 'site-settings' ), array_map( function ( $t ) { return 'admin-' . $t; }, (array) $admin ) ) as $part ) {
	if ( file_exists( $root . 'class-digitalisimo-ai-' . $part . '.php' ) ) {
		require_once $root . 'class-digitalisimo-ai-' . $part . '.php';
	}
}
function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); return true; }
function update_site_option( $k, $v ) { $GLOBALS['site_options'][ $k ] = $v; return true; }
function delete_site_option( $k ) { unset( $GLOBALS['site_options'][ $k ] ); return true; }
function wp_salt( $scheme = 'auth' ) { return 'sal-de-prueba-' . $scheme; }
function sanitize_email( $e ) { return trim( (string) $e ); }
if ( ! function_exists( 'remove_filter' ) ) {
	function remove_filter( $hook, $cb, $prio = 10 ) { $GLOBALS['hooks'][ $hook ] = array_values( array_filter( $GLOBALS['hooks'][ $hook ] ?? array(), function ( $have ) use ( $cb ) { return $have !== $cb; } ) ); return true; }
}
function has_action( $hook, $cb = false ) { return ! empty( $GLOBALS['hooks'][ $hook ] ); }
function wp_remote_retrieve_header( $r, $h ) { return $r['headers'][ $h ] ?? ''; }
/** Confirma una tarjeta SIN marcar su casilla: lo que contesta la ruta (un error) sin ejecutar nada. */
function t_unchecked( array $events ) {
	$card = t_card( $events );
	$req  = t_req( array( 'conversation' => $events[0]['id'] ?? 0, 'action' => $card['id'] ?? '', 'decision' => 'approve', 'explicit' => '' ) );
	$out  = true === Digitalisimo_AI_Assistant::permission( $req ) ? Digitalisimo_AI_Assistant::rest_confirm( $req ) : null;
	// Sólo cuenta como «pidió la casilla» el error de la casilla sobre una tarjeta que SÍ la llevaba: un 404 porque
	// nunca hubo tarjeta, o cualquier otro error, no prueba nada (devuelve false y la comprobación falla).
	return is_wp_error( $out ) && 'digitalisimo_assistant_explicit' === $out->get_error_code() && ! empty( $card['ack'] ) ? $out : false;
}
/** La Ability llamada como un cliente MCP: otra petición, que no es la del escritorio del Asistente. Devuelve lo que contesta. */
function t_mcp( $name, array $input ) {
	$desk = new ReflectionProperty( 'Digitalisimo_AI_Assistant_Context', 'desk' );
	if ( PHP_VERSION_ID < 80100 ) $desk->setAccessible( true );
	$was = $desk->getValue();
	$desk->setValue( null, 0 );
	$out = wp_get_ability( $name )->execute( $input );
	$desk->setValue( null, $was );
	return $out;
}
/** El error (texto) del último paso de unos eventos, o ''. */
function t_error( array $events ) { $t = t_of( $events, 'tool' ); return $t ? (string) ( end( $t )['message']['detail'] ?? '' ) : ''; }
/** El estado (ok, error, denied, blocked) del último paso de unos eventos. */
function t_status( array $events ) { $t = t_of( $events, 'tool' ); return $t ? (string) ( end( $t )['message']['status'] ?? '' ) : ''; }
