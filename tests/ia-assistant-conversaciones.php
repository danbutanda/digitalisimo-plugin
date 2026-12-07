<?php
/**
 * IA Tools · DIGITALÍSIMO revisa las conversaciones del Asistente de TODAS las personas de un sitio mientras el Asistente
 * está en pruebas (pedido del dueño del 2026-12-06). Herramienta del MCP del sitio, de sólo lectura,
 * `digitalisimo-ia/assistant-conversations`. Sin WordPress y con el modelo simulado:
 *   R1  se registra en el MCP del sitio, anotada de sólo lectura y con la guía en su descripción; el modelo del chat
 *       NO la ve (ni en el catálogo, ni en lo que se le ofrece, ni en la petición real de un turno);
 *   R2  `list`: las conversaciones de dos personas, con título, rol (nunca el correo), mensajes, fechas y modelo; filtros
 *       por persona, por fechas y por lo que salió mal (errores, «no puedo», tarjetas rechazadas, cambios deshechos);
 *   R3  `read`: una conversación ajena completa, con mensajes, llamadas, resultados recortados y cada tarjeta con su
 *       desenlace (confirmada, rechazada, sin respuesta) y las que siguen esperando;
 *   R4  `stats`: totales del sitio (conversaciones, «no puedo», herramientas que fallaron, tarjetas rechazadas, cambios
 *       deshechos);
 *   R5  sin `manage_options`, error; un superadministrador de la red sí; fuera de una red, no basta;
 *   R6  enmascarado de correos, teléfonos, tarjetas, cuentas, CLABE, RFC, CURP, contraseñas y claves, en el texto y en
 *       todo lo que devuelve; fechas, horas, precios e IDs cortos no cambian;
 *   R7  cada lectura de una conversación ajena queda en la bitácora del MCP (quién y cuál); la propia, no;
 *   R8  la pantalla del Asistente avisa que DIGITALÍSIMO puede revisar las conversaciones mientras está en pruebas;
 *   R9  nombres y direcciones de clientes (D-0070): por el nombre del dato (nombres con su inicial, direcciones, ciudad,
 *       código postal, empresa, nota del cliente e IP tapados) y en el texto libre (calle con número, «Col.», «C.P.»);
 *       los nombres de productos, páginas y entradas no cambian.
 * R1–R8 fallan con el código de main 25c87c7d (IA Tools 1.0.100); R9, con d3337fdc. Uso: php tests/ia-assistant-conversaciones.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
$root = dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/';
require $root . 'class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '' ) as $part ) {
	require_once $root . 'class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
}
foreach ( array( 'site-reader', 'users' ) as $part ) {
	require_once $root . 'class-digitalisimo-ai-' . $part . '.php';
}
// Con el código anterior la clase no existe: la prueba sigue hasta sus comprobaciones, que fallan.
if ( file_exists( $root . 'class-digitalisimo-ai-assistant-review.php' ) ) {
	require_once $root . 'class-digitalisimo-ai-assistant-review.php';
}
require dirname( __DIR__ ) . '/digitalisimo-elements/modules/digitalisimo-mcp/class-write-log.php';
function rest_get_authenticated_app_password() { return null; }
function add_option( $k, $v, $d = '', $autoload = null ) { if ( array_key_exists( $k, $GLOBALS['options'] ) ) return false; $GLOBALS['options'][ $k ] = $v; return true; }
function is_super_admin( $id = null ) { $id = null === $id ? $GLOBALS['user'] : $id; return ! empty( $GLOBALS['users'][ $id ]['super'] ); }

const CONV = 'digitalisimo-ia/assistant-conversations';
$GLOBALS['users'] = array(
	1 => array( 'name' => 'Ana Admin', 'login' => 'ana', 'caps' => array( 'read', 'edit_posts', 'manage_options' ), 'roles' => array( 1 => array( 'administrator' ) ) ),
	2 => array( 'name' => 'Eli Editora', 'login' => 'eli', 'caps' => array( 'read', 'edit_posts' ), 'roles' => array( 1 => array( 'editor' ) ) ),
	3 => array( 'name' => 'Sus Suscrita', 'login' => 'sus', 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'subscriber' ) ) ),
	// Superadministrador de la red sin rol ni `manage_options` en este sitio.
	9 => array( 'name' => 'Red DIGITALÍSIMO', 'login' => 'red', 'caps' => array( 'read' ), 'super' => true, 'roles' => array() ),
);
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
Digitalisimo_AI_Assistant_Ability::register();
$GLOBALS['script'] = array();
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['model_calls'][] = $request; return $GLOBALS['script'] ? array_shift( $GLOBALS['script'] ) : 'Listo.'; } );

$ability = function () { return wp_get_ability( CONV ); };
$run     = function ( array $input ) use ( $ability ) { $a = $ability(); return $a ? $a->execute( $input ) : new WP_Error( 'sin_herramienta', 'La herramienta no existe.' ); };
$json    = function ( $value ) { return json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); };
$H       = 'Digitalisimo_AI_Assistant_History';
$msg     = function ( $role, array $fields, $time ) use ( $H ) { $m = $H::message( $role, $fields ); $m['time'] = $time; return $m; };
$result  = function ( $data, $status = 'ok', $error = null ) { return Digitalisimo_AI_Assistant_Tools::as_data( 'digitalisimo-ia/users', array_filter( array( 'status' => $status, 'data' => $data, 'error' => $error ), function ( $v ) { return null !== $v; } ) ); };
$day     = function ( $date ) { return ( new DateTimeImmutable( $date . ' 12:00:00', wp_timezone() ) )->getTimestamp(); };

/* ---------------- R1: el MCP la tiene; el modelo del chat, no ---------------- */
$GLOBALS['user'] = 1;
// Un turno real del chat: la petición al modelo no la lleva (y deja anotado el modelo que respondió).
$GLOBALS['script'] = array( array( 'text' => 'Hola, ¿en qué te ayudo?', 'calls' => array() ) );
$GLOBALS['model_calls'] = array();
$desk = new ReflectionProperty( 'Digitalisimo_AI_Assistant_Context', 'desk' );
if ( PHP_VERSION_ID < 80100 ) $desk->setAccessible( true );
$desk->setValue( null, 0 );
$hello = new WP_REST_Request( array( 'message' => 'Hola' ), array( 'X-Digitalisimo-Assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) );
$turn  = true === Digitalisimo_AI_Assistant::permission( $hello ) ? Digitalisimo_AI_Assistant::rest_message( $hello ) : null;
check( $turn instanceof WP_REST_Response && ! empty( $GLOBALS['model_calls'] ), 'R1: corre un turno del chat con el modelo simulado' );
$chat_conv = (int) ( $turn->data['events'][0]['id'] ?? 0 );
$offered   = array_column( (array) ( $GLOBALS['model_calls'][0]['tools'] ?? array() ), 'name' );
check( $offered && ! in_array( Digitalisimo_AI_Assistant_Tools::tool_name( CONV ), $offered, true ), 'R1: la petición real del chat no lleva la herramienta de conversaciones' );
check( false === strpos( $json( $GLOBALS['model_calls'][0]['system'] ?? '' ), 'assistant-conversations' ), 'R1: las instrucciones del Asistente no la mencionan' );
$stored = $H::get( $chat_conv, 1 );
$last   = $stored ? end( $stored['messages'] ) : array();
check( 'assistant' === ( $last['role'] ?? '' ) && '' !== (string) ( $last['model'] ?? '' ) && $last['model'] === $GLOBALS['model_calls'][0]['model'], 'R1: la respuesta del Asistente guarda el modelo que la dio: ' . $json( $last ) );

check( null !== $ability(), 'R1: la herramienta digitalisimo-ia/assistant-conversations está registrada' );
$def = $ability() ? $ability()->args : array();
check( true === ( $def['meta']['annotations']['readonly'] ?? null ) && false === ( $def['meta']['annotations']['destructive'] ?? null ) && true === ( $def['meta']['mcp']['public'] ?? null ), 'R1: anotada de sólo lectura y pública para el MCP' );
check( in_array( CONV, Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'R1: el servidor MCP del sitio la ofrece' );
foreach ( array( 'list', 'read', 'stats', 'enmascarad', 'bitácora', 'pruebas' ) as $word ) {
	check( false !== stripos( (string) ( $def['description'] ?? '' ), $word ), 'R1: la descripción (la guía) habla de «' . $word . '»' );
}
check( array( 'list', 'read', 'stats' ) === ( $def['input_schema']['properties']['action']['enum'] ?? null ), 'R1: acciones list, read y stats' );
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
check( ! isset( $catalog[ CONV ] ), 'R1: el catálogo del chat no la tiene' );
check( ! in_array( Digitalisimo_AI_Assistant_Tools::tool_name( CONV ), array_column( Digitalisimo_AI_Assistant_Tools::definitions( Digitalisimo_AI_Assistant_Tools::offered( $catalog, true ) ), 'name' ), true ), 'R1: ni se le ofrece al modelo con las funciones de diseño' );
check( '' === Digitalisimo_AI_Assistant_Tools::ability_for( $catalog, Digitalisimo_AI_Assistant_Tools::tool_name( CONV ) ), 'R1: si el modelo la inventa, el chat no la encuentra' );
// El turno de prueba no estorba lo que sigue.
wp_delete_post( $chat_conv, true );

/* ---------------- Conversaciones de dos personas ---------------- */
// A: de la administradora (1), el 2026-12-01. El Asistente dice «no puedo» y una herramienta falla.
$a = $H::create( 1, 'Cambia mi correo a juan.perez@gmail.com y mi teléfono 844 123 4567' );
$a['messages'] = array(
	$msg( 'user', array( 'text' => 'Cambia mi correo a juan.perez@gmail.com y mi teléfono 844 123 4567' ), $day( '2026-12-01' ) ),
	$msg( 'assistant', array( 'text' => '', 'calls' => array( array( 'id' => 'c1', 'ability' => 'digitalisimo-ia/site-contact', 'input' => array( 'email' => 'juan.perez@gmail.com' ), 'sig' => '' ) ), 'provider' => 'anthropic', 'model' => 'claude-haiku-5-5' ), $day( '2026-12-01' ) + 1 ),
	$msg( 'tool', array( 'call' => 'c1', 'ability' => 'digitalisimo-ia/site-contact', 'label' => 'Datos de contacto', 'kind' => 'read', 'status' => 'error', 'summary' => 'email: juan.perez@gmail.com', 'detail' => 'Falló la consulta', 'content' => $result( null, 'error', 'Falló la consulta' ) ), $day( '2026-12-01' ) + 2 ),
	$msg( 'assistant', array( 'text' => 'Lo siento, no puedo cambiar el correo desde aquí.', 'provider' => 'anthropic', 'model' => 'claude-haiku-5-5' ), $day( '2026-12-01' ) + 3 ),
);
$H::save( $a );
$GLOBALS['posts'][ $a['id'] ]->post_date_gmt     = gmdate( 'Y-m-d H:i:s', $day( '2026-12-01' ) );
$GLOBALS['posts'][ $a['id'] ]->post_modified_gmt = gmdate( 'Y-m-d H:i:s', $day( '2026-12-01' ) + 3 );

// B: de la editora (2), el 2026-12-05. Una lectura grande, una tarjeta rechazada, una confirmada que deshace y otra
// que sigue esperando. Lleva datos personales en todos lados.
$big = array( 'clientes' => array() );
for ( $i = 0; $i < 80; $i++ ) {
	$big['clientes'][] = array( 'id' => $i, 'email' => 'cliente' . $i . '@empresa.com.mx', 'phone' => '+52 81 1234 56' . sprintf( '%02d', $i ), 'nota' => 'Pagó con la tarjeta 4111 1111 1111 1111' );
}
$b = $H::create( 2, 'Revisa a mis clientes, mi RFC es GODE561231GR8' );
$b['messages'] = array(
	$msg( 'user', array( 'text' => "Revisa a mis clientes, mi RFC es GODE561231GR8 y mi CURP GODE561231HDFRRN09.\nDeposita a la CLABE 002180700123456789, cuenta 12345678. Mi contraseña: Secreta#2026 y la clave del API sk-ant-api03-ABCDEFGHIJKLMNOPQRSTUV" ), $day( '2026-12-05' ) ),
	$msg( 'assistant', array( 'text' => 'Reviso.', 'calls' => array( array( 'id' => 'c2', 'ability' => 'digitalisimo-ia/users', 'input' => array( 'action' => 'search', 'search' => 'juan.perez@gmail.com', 'password' => 'NoDebeVerse123' ), 'sig' => '' ) ), 'provider' => 'anthropic', 'model' => 'claude-sonnet-5-5' ), $day( '2026-12-05' ) + 1 ),
	$msg( 'tool', array( 'call' => 'c2', 'ability' => 'digitalisimo-ia/users', 'label' => 'Usuarios', 'kind' => 'read', 'status' => 'ok', 'summary' => 'search', 'detail' => '', 'content' => $result( $big ) ), $day( '2026-12-05' ) + 2 ),
	$msg( 'assistant', array( 'text' => 'Voy a quitar a Juan.', 'calls' => array( array( 'id' => 'c3', 'ability' => 'digitalisimo-ia/users', 'input' => array( 'action' => 'remove', 'user' => 'Juan' ), 'sig' => '' ) ), 'provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'card' => true ), $day( '2026-12-05' ) + 3 ),
	$msg( 'tool', array( 'call' => 'c3', 'ability' => 'digitalisimo-ia/users', 'label' => 'Usuarios', 'kind' => 'destructive', 'status' => 'cancelled', 'summary' => 'remove', 'detail' => 'La persona canceló la acción; no se hizo nada.', 'content' => $result( null, 'cancelled', 'La persona canceló la acción; no se hizo nada.' ) ), $day( '2026-12-05' ) + 4 ),
	$msg( 'user', array( 'text' => 'Mejor regresa el rol que cambiaste' ), $day( '2026-12-05' ) + 5 ),
	$msg( 'assistant', array( 'text' => 'Lo deshago.', 'calls' => array( array( 'id' => 'c4', 'ability' => 'digitalisimo-ia/users', 'input' => array( 'action' => 'undo', 'change_id' => 'ch1' ), 'sig' => '' ) ), 'provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'card' => true ), $day( '2026-12-05' ) + 6 ),
	$msg( 'tool', array( 'call' => 'c4', 'ability' => 'digitalisimo-ia/users', 'label' => 'Usuarios', 'kind' => 'destructive', 'status' => 'ok', 'summary' => 'undo', 'detail' => 'Listo', 'content' => $result( array( 'listo' => 'Regresé el rol.' ) ) ), $day( '2026-12-05' ) + 7 ),
	$msg( 'user', array( 'text' => 'Ahora dale acceso a ana@correo.mx' ), $day( '2026-12-05' ) + 8 ),
	$msg( 'assistant', array( 'text' => 'Te pido confirmar.', 'calls' => array( array( 'id' => 'c5', 'ability' => 'digitalisimo-ia/users', 'input' => array( 'action' => 'create', 'email' => 'ana@correo.mx' ), 'sig' => '' ) ), 'provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'card' => true ), $day( '2026-12-05' ) + 9 ),
);
$b['pending'] = array( array( 'id' => 'actX', 'call' => array( 'id' => 'c5', 'ability' => 'digitalisimo-ia/users', 'input' => array( 'action' => 'create', 'email' => 'ana@correo.mx' ) ), 'kind' => 'destructive', 'label' => 'Usuarios', 'created' => $day( '2026-12-05' ) + 9, 'card' => array( 'text' => 'Voy a darle acceso a ana@correo.mx como suscriptor.' ) ) );
$H::save( $b );
$GLOBALS['posts'][ $b['id'] ]->post_date_gmt     = gmdate( 'Y-m-d H:i:s', $day( '2026-12-05' ) );
$GLOBALS['posts'][ $b['id'] ]->post_modified_gmt = gmdate( 'Y-m-d H:i:s', $day( '2026-12-05' ) + 9 );

/* ---------------- R2: list ---------------- */
$GLOBALS['user'] = 1;
$list = $run( array( 'action' => 'list' ) );
check( is_array( $list ) && 2 === count( $list['conversations'] ?? array() ) && 2 === (int) ( $list['total'] ?? 0 ), 'R2: list devuelve las conversaciones de las dos personas: ' . $json( $list ) );
$items = array();
foreach ( (array) ( $list['conversations'] ?? array() ) as $item ) {
	$items[ (int) $item['id'] ] = $item;
}
$ia = $items[ $a['id'] ] ?? array();
$ib = $items[ $b['id'] ] ?? array();
check( $b['id'] === (int) ( $list['conversations'][0]['id'] ?? 0 ), 'R2: la más reciente primero' );
check( 'administrador' === ( $ia['role'] ?? '' ) && 'editor' === ( $ib['role'] ?? '' ) && 2 === (int) ( $ib['user_id'] ?? 0 ), 'R2: el rol de quien chateó, en llano: ' . $json( array( $ia['role'] ?? null, $ib['role'] ?? null ) ) );
check( 4 === (int) ( $ia['messages'] ?? 0 ) && 10 === (int) ( $ib['messages'] ?? 0 ) && 3 === (int) ( $ib['turns'] ?? 0 ), 'R2: número de mensajes y de turnos' );
check( array( 'claude-haiku-5-5' ) === ( $ia['models'] ?? null ) && array( 'claude-sonnet-5-5' ) === ( $ib['models'] ?? null ), 'R2: el modelo usado' );
check( 0 === strpos( (string) ( $ib['started'] ?? '' ), gmdate( 'Y-m-d', $day( '2026-12-05' ) ) ) && '' !== (string) ( $ib['updated'] ?? '' ), 'R2: fechas de inicio y de la última actividad' );
check( false === strpos( $json( $list ), '@gmail.com' ) && false === strpos( $json( $list ), 'juan.perez' ) && false === strpos( $json( $list ), '844 123 4567' ) && false === strpos( $json( $list ), 'GODE561231GR8' ), 'R2: ni correos ni teléfonos ni RFC en la lista (títulos enmascarados): ' . $json( array( $ia['title'] ?? '', $ib['title'] ?? '' ) ) );
check( false !== strpos( (string) ( $ia['title'] ?? '' ), 'j***@g***.com' ), 'R2: el título lleva el correo enmascarado' );
foreach ( array( 'email', 'user_email', 'login', 'user_login', 'display_name' ) as $key ) {
	check( ! array_key_exists( $key, $ia ) && ! array_key_exists( $key, $ib ), 'R2: la lista no trae «' . $key . '» de quien chateó' );
}
check( in_array( 'errors', (array) ( $ia['flags'] ?? array() ), true ) && in_array( 'cannot', (array) ( $ia['flags'] ?? array() ), true ) && ! in_array( 'rejected', (array) ( $ia['flags'] ?? array() ), true ), 'R2: A tuvo errores y un «no puedo»: ' . $json( $ia['flags'] ?? null ) );
check( in_array( 'rejected', (array) ( $ib['flags'] ?? array() ), true ) && in_array( 'undone', (array) ( $ib['flags'] ?? array() ), true ) && ! in_array( 'errors', (array) ( $ib['flags'] ?? array() ), true ), 'R2: B tuvo una tarjeta rechazada y un cambio deshecho: ' . $json( $ib['flags'] ?? null ) );
$ids = function ( $out ) { return is_array( $out ) ? array_map( 'intval', array_column( (array) ( $out['conversations'] ?? array() ), 'id' ) ) : $out; };
check( array( $b['id'] ) === $ids( $run( array( 'action' => 'list', 'user' => 2 ) ) ), 'R2: filtro por persona' );
check( array( $a['id'] ) === $ids( $run( array( 'action' => 'list', 'from' => '2026-11-30', 'to' => '2026-12-02' ) ) ), 'R2: filtro por fechas (sólo A)' );
check( array( $b['id'] ) === $ids( $run( array( 'action' => 'list', 'from' => '2026-12-04' ) ) ), 'R2: filtro desde una fecha (sólo B)' );
check( array( $a['id'] ) === $ids( $run( array( 'action' => 'list', 'with' => array( 'errors' ) ) ) ), 'R2: filtro «con errores»' );
check( array( $a['id'] ) === $ids( $run( array( 'action' => 'list', 'with' => array( 'cannot' ) ) ) ), 'R2: filtro «dijo no puedo»' );
check( array( $b['id'] ) === $ids( $run( array( 'action' => 'list', 'with' => array( 'rejected' ) ) ) ), 'R2: filtro «tarjetas rechazadas»' );
check( array( $b['id'] ) === $ids( $run( array( 'action' => 'list', 'with' => array( 'undone' ) ) ) ), 'R2: filtro «cambios deshechos»' );
check( array() === $ids( $run( array( 'action' => 'list', 'with' => array( 'undone', 'errors' ) ) ) ), 'R2: varios filtros a la vez se cumplen todos' );
$paged = $run( array( 'action' => 'list', 'per_page' => 1, 'page' => 2 ) );
check( array( $a['id'] ) === $ids( $paged ) && 2 === (int) ( $paged['total'] ?? 0 ) && 2 === (int) ( $paged['pages'] ?? 0 ), 'R2: por páginas' );
check( is_wp_error( $run( array( 'action' => 'list', 'from' => '1 de diciembre' ) ) ), 'R2: una fecha mal escrita es error' );

/* ---------------- R3: read ---------------- */
$Wlog = '\\Digitalisimo\\Elements\\Mcp\\Write_Log';
$GLOBALS['options'][ $Wlog::OPTION ] = array();
$read = $run( array( 'action' => 'read', 'id' => $b['id'] ) );
check( is_array( $read ) && $b['id'] === (int) ( $read['conversation']['id'] ?? 0 ) && 'editor' === ( $read['conversation']['role'] ?? '' ), 'R3: read devuelve la conversación de la otra persona: ' . substr( $json( $read ), 0, 400 ) );
$msgs = (array) ( $read['messages'] ?? array() );
check( 10 === count( $msgs ) && 10 === (int) ( $read['total_messages'] ?? 0 ), 'R3: con todos sus mensajes' );
$by = function ( $role ) use ( $msgs ) { return array_values( array_filter( $msgs, function ( $m ) use ( $role ) { return $role === ( $m['role'] ?? '' ); } ) ); };
check( 3 === count( $by( 'persona' ) ) && 4 === count( $by( 'asistente' ) ) && 3 === count( $by( 'herramienta' ) ), 'R3: lo que dijo la persona, el asistente y cada herramienta' );
$call = $by( 'asistente' )[0]['calls'][0] ?? array();
check( 'digitalisimo-ia/users' === ( $call['ability'] ?? '' ) && 'search' === ( $call['input']['action'] ?? '' ), 'R3: las llamadas a herramientas con su entrada' );
check( '******' === ( $call['input']['password'] ?? '' ) && 'j***@g***.com' === ( $call['input']['search'] ?? '' ), 'R3: la entrada enmascarada (clave oculta, correo enmascarado): ' . $json( $call ) );
$tools = $by( 'herramienta' );
check( strlen( (string) ( $tools[0]['result'] ?? '' ) ) <= 1600 && false !== strpos( (string) ( $tools[0]['result'] ?? '' ), 'recortado' ), 'R3: el resultado grande va recortado: ' . strlen( (string) ( $tools[0]['result'] ?? '' ) ) . ' bytes' );
check( false !== strpos( (string) ( $tools[0]['result'] ?? '' ), 'c***@e***.com.mx' ) && false !== strpos( (string) ( $tools[0]['result'] ?? '' ), '••••1111' ), 'R3: y enmascarado (correos, tarjetas): ' . substr( (string) ( $tools[0]['result'] ?? '' ), 0, 300 ) );
check( 'rechazada' === ( $tools[1]['card'] ?? '' ) && 'cancelled' === ( $tools[1]['status'] ?? '' ), 'R3: la tarjeta rechazada: ' . $json( $tools[1] ?? null ) );
check( 'confirmada' === ( $tools[2]['card'] ?? '' ) && 'ok' === ( $tools[2]['status'] ?? '' ) && ! empty( $tools[2]['undo'] ), 'R3: la confirmada, que deshizo un cambio: ' . $json( $tools[2] ?? null ) );
check( '' === ( $tools[0]['card'] ?? 'x' ), 'R3: una lectura no es tarjeta' );
$pending = (array) ( $read['pending_cards'] ?? array() );
check( 1 === count( $pending ) && false !== strpos( (string) ( $pending[0]['text'] ?? '' ), 'a***@c***.mx' ) && false === strpos( $json( $pending ), 'ana@correo.mx' ), 'R3: la tarjeta que sigue esperando, enmascarada: ' . $json( $pending ) );
check( is_wp_error( $run( array( 'action' => 'read', 'id' => 999999 ) ) ) && is_wp_error( $run( array( 'action' => 'read' ) ) ), 'R3: sin id o con uno que no es una conversación, error' );
$GLOBALS['posts'][555] = new WP_Post( array( 'ID' => 555, 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Entrada', 'post_author' => 1, 'post_modified_gmt' => '2026-12-01 00:00:00' ) );
check( is_wp_error( $run( array( 'action' => 'read', 'id' => 555 ) ) ), 'R3: read no lee otra cosa que una conversación' );
$slice = $run( array( 'action' => 'read', 'id' => $b['id'], 'offset' => 8, 'limit' => 5 ) );
check( 2 === count( (array) ( $slice['messages'] ?? array() ) ) && 10 === (int) ( $slice['total_messages'] ?? 0 ), 'R3: por tramos (offset y limit)' );

/* ---------------- R4: stats ---------------- */
$stats = $run( array( 'action' => 'stats' ) );
check( is_array( $stats ) && 2 === (int) ( $stats['conversations'] ?? 0 ) && 2 === (int) ( $stats['users'] ?? 0 ), 'R4: dos conversaciones de dos personas: ' . $json( $stats ) );
check( 1 === (int) ( $stats['cannot'] ?? 0 ) && 1 === (int) ( $stats['tool_failures'] ?? 0 ), 'R4: un «no puedo» y una herramienta que falló' );
check( 1 === (int) ( $stats['cards']['rejected'] ?? 0 ) && 1 === (int) ( $stats['cards']['confirmed'] ?? 0 ) && 1 === (int) ( $stats['cards']['pending'] ?? 0 ) && 1 === (int) ( $stats['undone'] ?? 0 ), 'R4: una tarjeta rechazada, una confirmada, una esperando y un cambio deshecho' );
check( 14 === (int) ( $stats['messages'] ?? 0 ) && 4 === (int) ( $stats['turns'] ?? 0 ), 'R4: mensajes y turnos' );
check( is_string( $stats['resumen'] ?? null ) && false !== strpos( $stats['resumen'], '2 conversaciones' ), 'R4: con la frase para contestar: ' . ( $stats['resumen'] ?? '' ) );
$s_from = $run( array( 'action' => 'stats', 'from' => '2026-12-04' ) );
check( 1 === (int) ( $s_from['conversations'] ?? 0 ) && 0 === (int) ( $s_from['cannot'] ?? -1 ), 'R4: con filtro de fechas' );

/* ---------------- R5: permiso ---------------- */
$GLOBALS['user'] = 2;
foreach ( array( 'list', 'stats', 'read' ) as $action ) {
	$denied = $run( array( 'action' => $action, 'id' => $b['id'] ) );
	check( is_wp_error( $denied ), 'R5: sin manage_options, ' . $action . ' es error (aunque la conversación sea suya)' );
}
$GLOBALS['user'] = 3;
check( is_wp_error( $run( array( 'action' => 'list' ) ) ), 'R5: un suscriptor, error' );
$GLOBALS['user'] = 0;
check( is_wp_error( $run( array( 'action' => 'list' ) ) ), 'R5: sin sesión, error' );
$GLOBALS['user'] = 9;
check( is_wp_error( $run( array( 'action' => 'list' ) ) ), 'R5: fuera de una red, ser «superadministrador» sin manage_options no basta' );
$GLOBALS['multisite'] = true;
$net = $run( array( 'action' => 'list' ) );
check( is_array( $net ) && 2 === count( $net['conversations'] ?? array() ), 'R5: en una red, el superadministrador sí' );
$GLOBALS['multisite'] = false;
$GLOBALS['user'] = 1;

/* ---------------- R6: enmascarado ---------------- */
$R = 'Digitalisimo_AI_Assistant_Review';
$mask = function ( $text ) use ( $R ) { return class_exists( $R ) ? $R::mask_text( $text ) : $text; };
$cases = array(
	'correo'               => array( 'Escríbeme a juan.perez@gmail.com', 'Escríbeme a j***@g***.com' ),
	'correo con dominio mx' => array( 'ventas@empresa.com.mx', 'v***@e***.com.mx' ),
	'teléfono'             => array( 'Llámame al 844 123 4567', 'Llámame al ••••4567' ),
	'teléfono con lada'    => array( 'Tel. +52 (81) 1234-5678', 'Tel. ••••5678' ),
	'teléfono seguido'     => array( 'whatsapp 8441234567.', 'whatsapp ••••4567.' ),
	'tarjeta'              => array( 'tarjeta 4111 1111 1111 1234', 'tarjeta ••••1234' ),
	'tarjeta con guiones'  => array( '5555-5555-5555-4444', '••••4444' ),
	'CLABE'                => array( 'CLABE 002180700123456789', 'CLABE ••••6789' ),
	'cuenta'               => array( 'cuenta 12345678', 'cuenta ••••5678' ),
	'RFC'                  => array( 'mi RFC es GODE561231GR8', 'mi RFC es ••••GR8' ),
	'RFC de empresa'       => array( 'RFC: ABC010101AB1', 'RFC: ••••AB1' ),
	'CURP'                 => array( 'CURP GODE561231HDFRRN09', 'CURP ••••N09' ),
	'contraseña'           => array( 'mi contraseña: Secreta#2026', 'mi contraseña: ******' ),
	'contraseña es'        => array( 'la contraseña es azul123', 'la contraseña es ******' ),
	'password='            => array( 'password=hunter2', 'password=******' ),
	'clave'                => array( 'la clave: 7788abc', 'la clave: ******' ),
	'token'                => array( 'token: abcdef123456', 'token: ******' ),
	'clave de API'         => array( 'usa sk-ant-api03-ABCDEFGHIJKLMNOPQRSTUV', 'usa [clave oculta]' ),
	'contraseña de aplicación' => array( 'abcd 1234 efgh 5678 ijkl 9012', '******' ),
	'Bearer'               => array( 'Authorization: Bearer abc.def-123456789', 'Authorization: ******' ),
);
foreach ( $cases as $name => $case ) {
	check( $case[1] === $mask( $case[0] ), 'R6: ' . $name . ': «' . $mask( $case[0] ) . '» (se esperaba «' . $case[1] . '»)' );
}
$same = array( 'El pedido 4512 costó $1,250.00 el 2026-12-06 a las 10:30', 'Fecha 2026-12-06T10:30:00Z', 'El 06/12/2026 a las 15:00', 'La palabra clave: zapatos rojos', 'Versión 4.3.0.195 del producto 123', 'La clave es tener buen contenido', 'para todo como esta casa mesa' );
foreach ( $same as $text ) {
	check( $text === $mask( $text ), 'R6: no cambia lo que no es dato personal: «' . $mask( $text ) . '»' );
}
// En lo que devuelve read: nada en claro, en ningún campo.
$raw = $json( $read );
foreach ( array( 'juan.perez@gmail.com', 'GODE561231GR8', 'GODE561231HDFRRN09', '002180700123456789', '12345678', 'Secreta#2026', 'sk-ant-api03', 'NoDebeVerse123', '4111 1111 1111 1111', '1234 56', 'cliente1@empresa', 'ana@correo.mx' ) as $secret ) {
	check( false === strpos( $raw, $secret ), 'R6: read no devuelve «' . $secret . '» en claro' );
}
$text0 = (string) ( $by( 'persona' )[0]['text'] ?? '' );
check( false !== strpos( $text0, '••••GR8' ) && false !== strpos( $text0, '••••N09' ) && false !== strpos( $text0, '••••6789' ) && false !== strpos( $text0, '••••5678' ) && false !== strpos( $text0, 'contraseña: ******' ) && false !== strpos( $text0, '[clave oculta]' ), 'R6: el mensaje de la persona, enmascarado: ' . $text0 );
// Por el nombre del dato: un teléfono o una cuenta guardados como número también.
$deep = class_exists( $R ) ? $R::mask_deep( array( 'billing' => array( 'phone' => 8441234567, 'email' => 'x@y.com' ), 'account_number' => '9876', 'api_key' => 'abc', 'order_id' => 4512 ) ) : array();
check( '••••4567' === ( $deep['billing']['phone'] ?? '' ) && 'x***@y***.com' === ( $deep['billing']['email'] ?? '' ) && '••••9876' === ( $deep['account_number'] ?? '' ) && '******' === ( $deep['api_key'] ?? '' ) && 4512 === ( $deep['order_id'] ?? null ), 'R6: por el nombre del dato: ' . $json( $deep ) );

/* ---------------- R7: bitácora ---------------- */
$entries = array_values( (array) get_option( $Wlog::OPTION, array() ) );
// Dos lecturas de B en R3 (entera y un tramo): dos entradas; los intentos con error no se anotan.
check( 2 === count( $entries ) && $entries[0]['object'] === $entries[1]['object'] && CONV === ( $entries[0]['ability'] ?? '' ) && 'read' === ( $entries[0]['action'] ?? '' ) && $b['id'] === (int) ( $entries[0]['object']['id'] ?? 0 ) && 1 === (int) ( $entries[0]['user'] ?? 0 ) && 'ok' === ( $entries[0]['result'] ?? '' ), 'R7: la lectura de una conversación ajena queda en la bitácora (quién y cuál): ' . $json( $entries ) );
$GLOBALS['options'][ $Wlog::OPTION ] = array();
$run( array( 'action' => 'read', 'id' => $a['id'] ) );
check( array() === array_values( (array) get_option( $Wlog::OPTION, array() ) ), 'R7: leer una conversación propia no se anota' );
$run( array( 'action' => 'list' ) );
$run( array( 'action' => 'stats' ) );
$GLOBALS['user'] = 2;
$run( array( 'action' => 'read', 'id' => $b['id'] ) );
$GLOBALS['user'] = 1;
check( array() === array_values( (array) get_option( $Wlog::OPTION, array() ) ), 'R7: ni list, ni stats, ni un intento sin permiso se anotan como lectura' );

/* ---------------- R8: el aviso ---------------- */
$ui = file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/assets/assistant/assistant.js' );
check( false !== strpos( $ui, 'Mientras el Asistente esté en pruebas, DIGITALÍSIMO puede revisar estas conversaciones para mejorarlo.' ), 'R8: la pantalla del Asistente lo avisa' );
check( false !== strpos( $ui, "se envía a la IA que te responde. Mientras el Asistente esté en pruebas" ), 'R8: junto al aviso de lo que se envía a la IA' );
check( false !== strpos( (string) file_get_contents( dirname( __DIR__ ) . '/docs/ASSISTANT.md' ), CONV ), 'R8: la documentación del Asistente la explica' );

/* ---------------- R9: nombres y direcciones de clientes ---------------- */
$order = array(
	'datos' => array(
		'orders'   => array(
			array(
				'id'                  => 4512,
				'billing'             => array( 'first_name' => 'Juan', 'last_name' => 'Martínez López', 'company' => 'Ferretería López', 'address_1' => 'Av. Juárez 123', 'address_2' => 'Int. 4', 'city' => 'Saltillo', 'state' => 'COA', 'postcode' => '25000', 'country' => 'MX', 'email' => 'juan@correo.mx', 'phone' => '844 123 4567', 'colonia' => 'Centro' ),
				'shipping_first_name' => 'Ana María',
				'shipping_address_1'  => 'Hidalgo 45',
				'shipping_city'       => 'Monterrey',
				'shipping_country'    => 'MX',
				'customer_note'       => 'Dejar con el vecino de enfrente',
				'customer_ip_address' => '187.1.2.3',
				'line_items'          => array( array( 'name' => 'Taladro Bosch 500W', 'product_id' => 9 ) ),
			),
		),
		'customer'             => array( 'id' => 3, 'name' => 'Juan Martínez' ),
		'customers'            => array( array( 'id' => 4, 'name' => 'Rosa Pérez', 'username' => 'rosa' ) ),
		'comment_author'       => 'Pedro Pérez',
		'comment_author_email' => 'pedro@correo.mx',
		'comment_author_IP'    => '10.1.1.1',
		'comment_author_url'   => 'https://pedro.test',
		'author_name'          => 'Rosa',
		'display_name'         => 'Eli Editora',
		'user_login'           => 'eli',
		'user_email'           => 'no-es-correo',
		'email'                => 'tampoco',
		'phone'                => '123',
		'ip'                   => '192.168.0.10',
		'first_name'           => '',
		'page'                 => array( 'title' => 'Contacto', 'name' => 'contacto' ),
		'product'              => array( 'name' => 'Taladro Bosch 500W', 'sku' => 'TAL-500' ),
		'post'                 => array( 'post_title' => 'Cómo elegir un taladro', 'post_name' => 'como-elegir-un-taladro' ),
	),
);
$m9 = class_exists( $R ) ? $R::mask_deep( $order ) : $order;
$o9 = $m9['datos']['orders'][0] ?? array();
$expect = array(
	'nombre'                    => array( $o9['billing']['first_name'] ?? null, 'J.' ),
	'apellidos'                 => array( $o9['billing']['last_name'] ?? null, 'M. L.' ),
	'empresa'                   => array( $o9['billing']['company'] ?? null, '••••' ),
	'calle'                     => array( $o9['billing']['address_1'] ?? null, '••••' ),
	'interior'                  => array( $o9['billing']['address_2'] ?? null, '••••' ),
	'ciudad'                    => array( $o9['billing']['city'] ?? null, '••••' ),
	'código postal'             => array( $o9['billing']['postcode'] ?? null, '••••' ),
	'colonia dentro de billing' => array( $o9['billing']['colonia'] ?? null, '••••' ),
	'correo de billing'         => array( $o9['billing']['email'] ?? null, 'j***@c***.mx' ),
	'teléfono de billing'       => array( $o9['billing']['phone'] ?? null, '••••4567' ),
	'nombre de envío'           => array( $o9['shipping_first_name'] ?? null, 'A. M.' ),
	'calle de envío'            => array( $o9['shipping_address_1'] ?? null, '••••' ),
	'ciudad de envío'           => array( $o9['shipping_city'] ?? null, '••••' ),
	'nota del cliente'          => array( $o9['customer_note'] ?? null, '••••' ),
	'IP del cliente'            => array( $o9['customer_ip_address'] ?? null, '••••' ),
	'nombre del cliente'        => array( $m9['datos']['customer']['name'] ?? null, 'J. M.' ),
	'nombre en una lista de clientes' => array( $m9['datos']['customers'][0]['name'] ?? null, 'R. P.' ),
	'autor del comentario'      => array( $m9['datos']['comment_author'] ?? null, 'P. P.' ),
	'correo del comentario'     => array( $m9['datos']['comment_author_email'] ?? null, 'p***@c***.mx' ),
	'IP del comentario'         => array( $m9['datos']['comment_author_IP'] ?? null, '••••' ),
	'web del comentario'        => array( $m9['datos']['comment_author_url'] ?? null, '••••' ),
	'author_name'               => array( $m9['datos']['author_name'] ?? null, 'R.' ),
	'display_name'              => array( $m9['datos']['display_name'] ?? null, 'E. E.' ),
	'user_login'                => array( $m9['datos']['user_login'] ?? null, 'E.' ),
	'user_email sin forma de correo' => array( $m9['datos']['user_email'] ?? null, '••••' ),
	'email sin forma de correo' => array( $m9['datos']['email'] ?? null, '••••' ),
	'teléfono corto'            => array( $m9['datos']['phone'] ?? null, '••••' ),
	'ip'                        => array( $m9['datos']['ip'] ?? null, '••••' ),
	'nombre vacío'              => array( $m9['datos']['first_name'] ?? null, '' ),
	// Lo que hace falta para probar y no es de una persona.
	'país'                      => array( $o9['billing']['country'] ?? null, 'MX' ),
	'estado'                    => array( $o9['billing']['state'] ?? null, 'COA' ),
	'país de envío'             => array( $o9['shipping_country'] ?? null, 'MX' ),
	'producto del pedido'       => array( $o9['line_items'][0]['name'] ?? null, 'Taladro Bosch 500W' ),
	'ID del pedido'             => array( $o9['id'] ?? null, 4512 ),
	'página'                    => array( $m9['datos']['page']['title'] ?? null, 'Contacto' ),
	'dirección de la página'    => array( $m9['datos']['page']['name'] ?? null, 'contacto' ),
	'producto'                  => array( $m9['datos']['product']['name'] ?? null, 'Taladro Bosch 500W' ),
	'SKU'                       => array( $m9['datos']['product']['sku'] ?? null, 'TAL-500' ),
	'entrada'                   => array( $m9['datos']['post']['post_title'] ?? null, 'Cómo elegir un taladro' ),
);
foreach ( $expect as $name => $pair ) {
	check( $pair[1] === $pair[0], 'R9: ' . $name . ': ' . $json( $pair[0] ) . ' (se esperaba ' . $json( $pair[1] ) . ')' );
}
$texts = array(
	'calle con número, colonia y C.P.' => array( 'Vivo en Av. Juárez 123, Col. Centro, C.P. 25000, Saltillo', 'Vivo en ••••, Col. ••••, C.P. ••••, Saltillo' ),
	'calle con # e interior'           => array( 'Entrega en Calle Miguel Hidalgo #45 Int. 3 por favor', 'Entrega en •••• por favor' ),
	'bulevar'                          => array( 'Blvd. Independencia 1300', '••••' ),
	'calle sin prefijo con #'          => array( 'Mándalo a Hidalgo #45.', 'Mándalo a ••••.' ),
	'colonia con varias palabras'      => array( 'Colonia Lomas de San Ángel, cerca', 'Colonia ••••, cerca' ),
	'código postal en palabras'        => array( 'código postal 25000', 'código postal ••••' ),
	'CP sin puntos'                    => array( 'CP 64000 Monterrey', 'CP •••• Monterrey' ),
);
foreach ( $texts as $name => $case ) {
	check( $case[1] === $mask( $case[0] ), 'R9: ' . $name . ': «' . $mask( $case[0] ) . '» (se esperaba «' . $case[1] . '»)' );
}
foreach ( array( 'Taladro Bosch 500W', 'iPhone 15 Pro Max', 'Plan Básico 2026', 'Pedido #4512 listo', 'La entrada #12 del blog', 'Precio 25000 pesos', 'Página Contacto', 'Avenida de los productos nuevos' ) as $text ) {
	check( $text === $mask( $text ), 'R9: no cambia «' . $mask( $text ) . '»' );
}
// En lo que devuelve read: el resultado de una herramienta con un pedido.
$c = $H::create( 2, 'Revisa el pedido 4512' );
$c['messages'] = array(
	$msg( 'user', array( 'text' => 'Revisa el pedido 4512, va a Av. Juárez 123, Col. Centro, C.P. 25000' ), $day( '2026-12-06' ) ),
	$msg( 'assistant', array( 'text' => 'Lo reviso.', 'calls' => array( array( 'id' => 'c9', 'ability' => 'digitalisimo-woo/orders', 'input' => array( 'action' => 'get', 'order_id' => 4512 ), 'sig' => '' ) ), 'provider' => 'anthropic', 'model' => 'claude-sonnet-5-5' ), $day( '2026-12-06' ) + 1 ),
	$msg( 'tool', array( 'call' => 'c9', 'ability' => 'digitalisimo-woo/orders', 'label' => 'Pedidos', 'kind' => 'read', 'status' => 'ok', 'summary' => 'get', 'detail' => '', 'content' => Digitalisimo_AI_Assistant_Tools::as_data( 'digitalisimo-woo/orders', array( 'status' => 'ok', 'data' => $order['datos']['orders'][0] ) ) ), $day( '2026-12-06' ) + 2 ),
);
$H::save( $c );
$raw9 = $json( $run( array( 'action' => 'read', 'id' => $c['id'] ) ) );
foreach ( array( 'Juan', 'Martínez', 'Ferretería', 'Juárez', 'Saltillo', '25000', 'Ana María', 'Hidalgo', 'Monterrey', 'vecino', '187.1.2.3', 'Centro' ) as $secret ) {
	check( false === strpos( $raw9, $secret ), 'R9: read no devuelve «' . $secret . '» en claro' );
}
check( false !== strpos( $raw9, 'Taladro Bosch 500W' ), 'R9: read conserva el nombre del producto' );

echo "ia-assistant-conversaciones: $checks comprobaciones OK\n";
