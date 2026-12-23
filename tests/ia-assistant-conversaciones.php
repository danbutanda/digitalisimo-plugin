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
 *   R10–R14 fugas de la revisión crítica (2026-12-06): resultados de más de 12 000 bytes y resúmenes (JSON en texto,
 *       también recortado), claves en español, con acentos, etiquetas de formulario, listas, meta_data y `_billing_*`,
 *       nombres en el texto libre, formatos que esquivaban (NBSP, %40, arroba, RFC con guiones, CVV, nacimiento, IPv6),
 *       título sin correo a medias, list/stats en la bitácora, falla cerrada, caché de meta y from/to en la consulta.
 *   R15 segunda revisión: la regla sale del nombre original del dato, nombres junto a números, plugins, menús,
 *       productos y entradas legibles, «clave:» con versión, residuales baratos y documentación honesta.
 *   R16 ajuste final: títulos sólo de tipos conocidos, modelo sin ordinales ni unidades, más etiquetas, menús y nombre
 *       del sitio de las herramientas propias.
 *   R17 revisión de conversaciones reales (2026-12-22): `detail` se enmascara como `result`, los slugs de las
 *       direcciones quedan con sus iniciales y un resultado a medias se cuenta como parcial, no como «ok».
 * R1–R8 fallan con el código de main 25c87c7d (IA Tools 1.0.100); R9, con d3337fdc; R10–R14 y los R7 de list/stats,
 * con 1f62b839; R15, con 440d94e1; R16, con b1bbb7ca; R17, con fe8fe31b. Uso: php tests/ia-assistant-conversaciones.php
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
$entries = array_values( array_filter( (array) get_option( $Wlog::OPTION, array() ), function ( $e ) { return 'read' === ( $e['action'] ?? '' ); } ) );
// Dos lecturas de B en R3 (entera y un tramo): dos entradas; los intentos con error no se anotan.
check( 2 === count( $entries ) && $entries[0]['object'] === $entries[1]['object'] && CONV === ( $entries[0]['ability'] ?? '' ) && 'read' === ( $entries[0]['action'] ?? '' ) && $b['id'] === (int) ( $entries[0]['object']['id'] ?? 0 ) && 1 === (int) ( $entries[0]['user'] ?? 0 ) && 'ok' === ( $entries[0]['result'] ?? '' ), 'R7: la lectura de una conversación ajena queda en la bitácora (quién y cuál): ' . $json( $entries ) );
$GLOBALS['options'][ $Wlog::OPTION ] = array();
$run( array( 'action' => 'read', 'id' => $a['id'] ) );
check( array() === array_values( (array) get_option( $Wlog::OPTION, array() ) ), 'R7: leer una conversación propia no se anota' );
$run( array( 'action' => 'list', 'user' => 1 ) );
$run( array( 'action' => 'stats', 'user' => 1 ) );
$GLOBALS['user'] = 2;
$run( array( 'action' => 'read', 'id' => $b['id'] ) );
$run( array( 'action' => 'list' ) );
$GLOBALS['user'] = 1;
check( array() === array_values( (array) get_option( $Wlog::OPTION, array() ) ), 'R7: ni list ni stats de las propias, ni un intento sin permiso, se anotan' );
// list y stats que abarcan conversaciones ajenas sí: una entrada por llamada, con el conteo y sin textos.
$run( array( 'action' => 'list' ) );
$run( array( 'action' => 'stats', 'with' => array( 'errors' ) ) );
$entries = array_values( (array) get_option( $Wlog::OPTION, array() ) );
check( 2 === count( $entries ) && 'list' === ( $entries[0]['action'] ?? '' ) && 'stats' === ( $entries[1]['action'] ?? '' ) && CONV === ( $entries[0]['ability'] ?? '' ) && 1 === (int) ( $entries[0]['user'] ?? 0 ), 'R7: list y stats de conversaciones ajenas quedan en la bitácora: ' . $json( $entries ) );
check( (bool) preg_match( '/^ok\b.*\b1\b/', (string) ( $entries[0]['result'] ?? '' ) ) && false === strpos( $json( $entries ), 'correo' ) && false === strpos( $json( $entries ), 'Revisa' ), 'R7: con el conteo de conversaciones ajenas y sin textos: ' . $json( $entries ) );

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

/* ---------------- R10: fugas que encontró la revisión crítica (2026-12-06) ---------------- */
// Datos ficticios. 1) Un resultado de más de 12 000 bytes: `datos` se guarda como JSON en texto, recortado.
$many = array();
for ( $i = 0; $i < 60; $i++ ) {
	$many[] = array( 'id' => 7000 + $i, 'billing' => array( 'first_name' => 'Zacarías', 'last_name' => 'Quintanilla Ybarra', 'company' => 'Abarrotes Quintanilla', 'address_1' => 'Manzana 4 Lote 9', 'city' => 'Tlacotalpan', 'postcode' => '95460', 'country' => 'MX' ), 'customer_note' => 'Tocar el timbre azul', 'total' => '150.00' );
}
$huge = Digitalisimo_AI_Assistant_Tools::as_data( 'digitalisimo-woo/orders', array( 'status' => 'ok', 'data' => array( 'orders' => $many ) ) );
check( is_string( json_decode( $huge, true )['datos'] ?? null ), 'R10: as_data guarda `datos` como texto cuando no cabe (el caso de la fuga)' );
$d = $H::create( 2, 'Revisa los pedidos' );
$d['messages'] = array(
	$msg( 'user', array( 'text' => 'Revisa los pedidos' ), $day( '2026-12-06' ) ),
	$msg( 'assistant', array( 'text' => 'Los reviso.', 'calls' => array( array( 'id' => 'd1', 'ability' => 'digitalisimo-woo/orders', 'input' => array( 'action' => 'list', 'first_name' => 'Zacarías', 'billing' => array( 'city' => 'Tlacotalpan' ) ), 'sig' => '' ) ), 'provider' => 'anthropic', 'model' => 'claude-sonnet-5-5' ), $day( '2026-12-06' ) + 1 ),
	// 4) El resumen de la llamada es el JSON de su entrada (recortado a 300 caracteres).
	$msg( 'tool', array( 'call' => 'd1', 'ability' => 'digitalisimo-woo/orders', 'label' => 'Pedidos de Zacarías Quintanilla', 'kind' => 'read', 'status' => 'ok', 'summary' => Digitalisimo_AI_Assistant_Tools::summary( array( 'action' => 'list', 'first_name' => 'Zacarías', 'billing' => array( 'city' => 'Tlacotalpan', 'postcode' => '95460' ), 'note' => str_repeat( 'x', 260 ), 'last_name' => 'Quintanilla' ) ), 'detail' => '', 'content' => $huge ), $day( '2026-12-06' ) + 2 ),
);
$H::save( $d );
$read10 = $run( array( 'action' => 'read', 'id' => $d['id'] ) );
$raw10  = $json( $read10 );
foreach ( array( 'Zacarías', 'Quintanilla', 'Ybarra', 'Abarrotes', 'Manzana 4', 'Tlacotalpan', '95460', 'timbre' ) as $secret ) {
	check( false === strpos( $raw10, $secret ), 'R10: read de un resultado grande y del resumen no devuelve «' . $secret . '» en claro' );
}
$tool10 = array_values( array_filter( (array) ( $read10['messages'] ?? array() ), function ( $m ) { return 'herramienta' === ( $m['role'] ?? '' ); } ) )[0] ?? array();
check( false !== strpos( (string) ( $tool10['result'] ?? '' ), 'Z.' ) && false !== strpos( (string) ( $tool10['result'] ?? '' ), '150.00' ), 'R10: el resultado grande conserva lo que no es personal y deja las iniciales: ' . substr( (string) ( $tool10['result'] ?? '' ), 0, 300 ) );
check( false !== strpos( (string) ( $tool10['summary'] ?? '' ), 'list' ), 'R10: el resumen conserva la acción: ' . ( $tool10['summary'] ?? '' ) );
// JSON cortado a media cadena, con y sin contexto.
foreach ( array(
	'{"orders":[{"billing":{"first_name":"Zacarías","city":"Tlacotal',
	'{"orders":[{"id":1,"customer_note":"Tocar el timbre azul","billing":{"address_1":"Manzana 4 Lote 9","postcode":"9546',
	'"first_name":"Zacarías","company":"Abarrotes Quintanilla"}]…',
) as $cut ) {
	$masked = class_exists( $R ) ? $R::mask_deep( array( 'datos' => $cut ) )['datos'] : $cut;
	check( ! preg_match( '/Zacar|Tlacotal|timbre|Manzana|9546|Abarrotes/u', (string) $masked ), 'R10: JSON recortado, enmascarado por clave: ' . $masked );
}

// 2) y 3) Claves en español, propias, con acentos, etiquetas de formularios, listas y meta_data.
$keys = class_exists( $R ) ? $R::mask_deep(
	array(
		'nombre'               => 'Zacarías Quintanilla',
		'usuario'              => 'zquintanilla',
		'autor'                => 'Zacarías Quintanilla',
		'author'               => 'Zacarías Quintanilla',
		'author_id'            => 12,
		'reviewer'             => 'Zacarías Quintanilla',
		'customer'             => 'Zacarías Quintanilla',
		'cliente'              => 'Zacarías Quintanilla',
		'titular'              => 'Zacarías Quintanilla',
		'contacto'             => 'Zacarías Quintanilla',
		'login'                => 'zquintanilla',
		'Tu nombre completo'   => 'Zacarías Quintanilla',
		'Apellido'             => 'Quintanilla',
		'Empresa'              => 'Abarrotes Quintanilla',
		'Dirección'            => 'Manzana 4 Lote 9',
		'Teléfono'             => '22-9',
		'Código Postal'        => '95460',
		'Correo electrónico'   => 'zq@ejemplo.mx',
		'Fecha de nacimiento'  => '1985-03-05',
		'RFC'                  => 'QUZA8501',
		'customers'            => array( 'Zacarías Quintanilla', 'Rosa Ybarra' ),
		'_shipping_first_name' => 'Zacarías',
		'_billing_address_1'   => 'Manzana 4 Lote 9',
		'_billing_country'     => 'MX',
		'users'                => array( array( 'id' => 5, 'email' => 'zq@ejemplo.mx', 'slug' => 'zquintanilla', 'description' => 'Vivo en Tlacotalpan', 'roles' => array( 'customer' ) ) ),
		'meta_data'            => array( array( 'id' => 1, 'key' => '_billing_rfc', 'value' => 'QUZA850101AB1' ), array( 'id' => 2, 'key' => 'Nombre del titular', 'value' => 'Zacarías Quintanilla' ), array( 'id' => 3, 'key' => 'color_favorito', 'value' => 'azul' ), array( 'id' => 4, 'key' => 'nota', 'value' => 'escribir a zq@ejemplo.mx' ) ),
		'zq@ejemplo.mx'        => 'correo como clave',
		'8441234567'           => 'teléfono como clave',
		'page'                 => array( 'name' => 'contacto', 'title' => 'Contacto' ),
		'product_name'         => 'Taladro Bosch 500W',
		'estado'               => 'ok',
	)
) : array();
$raw11 = $json( $keys );
foreach ( array( 'Zacarías', 'Quintanilla', 'zquintanilla', 'Abarrotes', 'Manzana', '22-9', '95460', 'zq@ejemplo', '1985-03-05', 'QUZA', 'Rosa Ybarra', 'Tlacotalpan', '8441234567' ) as $secret ) {
	check( false === strpos( $raw11, $secret ), 'R11: mask_deep no deja «' . $secret . '» en claro: ' . $raw11 );
}
$keep11 = array(
	'nombre con iniciales'      => array( $keys['nombre'] ?? null, 'Z. Q.' ),
	'etiqueta con iniciales'    => array( $keys['Tu nombre completo'] ?? null, 'Z. Q.' ),
	'lista de clientes'         => array( $keys['customers'] ?? null, array( 'Z. Q.', 'R. Y.' ) ),
	'ID de autor'               => array( $keys['author_id'] ?? null, 12 ),
	'país con prefijo _billing' => array( $keys['_billing_country'] ?? null, 'MX' ),
	'meta: la clave se queda'   => array( $keys['meta_data'][1]['key'] ?? null, 'Nombre del titular' ),
	'meta: clave _billing_rfc'  => array( $keys['meta_data'][0]['key'] ?? null, '_billing_rfc' ),
	'meta no personal'          => array( $keys['meta_data'][2]['value'] ?? null, 'azul' ),
	'meta con correo en texto'  => array( $keys['meta_data'][3]['value'] ?? null, 'escribir a z***@e***.mx' ),
	'rol del usuario'           => array( $keys['users'][0]['roles'] ?? null, array( 'customer' ) ),
	'nombre de la página'       => array( $keys['page']['name'] ?? null, 'contacto' ),
	'nombre del producto'       => array( $keys['product_name'] ?? null, 'Taladro Bosch 500W' ),
	'estado'                    => array( $keys['estado'] ?? null, 'ok' ),
	'valor junto al correo-clave' => array( $keys['z***@e***.mx'] ?? null, 'correo como clave' ),
);
foreach ( $keep11 as $name => $pair ) {
	check( $pair[1] === $pair[0], 'R11: ' . $name . ': ' . $json( $pair[0] ) . ' (se esperaba ' . $json( $pair[1] ) . ')' );
}

// 5) y 6) En el texto libre.
$text12 = array(
	'nombre completo'          => array( 'Atiende a Juan Pérez García mañana', 'Atiende a J. P. G. mañana' ),
	'nombre al inicio'         => array( 'María López compró dos', 'M. L. compró dos' ),
	'nombre con partículas'    => array( 'Hola Zacarías Quintanilla de la Vega, ¿cómo estás?', 'Hola Z. Q. V., ¿cómo estás?' ),
	'nombre con ñ'             => array( 'Lo pidió Íñigo Muñoz ayer', 'Lo pidió Í. M. ayer' ),
	'teléfono con NBSP'        => array( "Tel. 844\u{00A0}123\u{00A0}4567", 'Tel. ••••4567' ),
	'teléfono con espacios'    => array( 'Llama al 844   123   4567', 'Llama al ••••4567' ),
	'teléfono con guion largo' => array( 'Llama al 844—123—4567', 'Llama al ••••4567' ),
	'teléfono pegado'          => array( 'cel8441234567', 'cel••••4567' ),
	'teléfono y dos puntos'    => array( 'Llámame al 8441234567: gracias', 'Llámame al ••••4567: gracias' ),
	'teléfono de 7 dígitos'    => array( 'Marca al 5512345 hoy', 'Marca al ••••2345 hoy' ),
	'correo con %40'           => array( 'zaca%40correo.mx', 'z***@c***.mx' ),
	'correo con &#64;'         => array( 'zaca&#64;correo.mx', 'z***@c***.mx' ),
	'correo con &amp;#64;'     => array( 'zaca&amp;#64;correo.mx', 'z***@c***.mx' ),
	'correo con (arroba)'      => array( 'zaca (arroba) correo.mx', 'z***@c***.mx' ),
	'correo con arroba'        => array( 'escribe a zaca arroba correo.mx', 'escribe a z***@c***.mx' ),
	'correo con ñ y acentos'   => array( 'ñoño.pérez@correo.mx', 'ñ***@c***.mx' ),
	'RFC con guiones'          => array( 'RFC QUZA-850101-AB1', 'RFC ••••AB1' ),
	'RFC con espacios'         => array( 'RFC QUZA 850101 AB1', 'RFC ••••AB1' ),
	'CURP con guiones'         => array( 'CURP QUZA-850101-HVZNBC09', 'CURP ••••C09' ),
	'contraseña es (palabra)'  => array( 'la contraseña es perroazul', 'la contraseña es ******' ),
	'contraseña: frase'        => array( 'contraseña: perro azul feliz. Gracias', 'contraseña: ******. Gracias' ),
	'pwd:'                     => array( 'pwd: gatito', 'pwd: ******' ),
	'pass:'                    => array( 'pass: gatito', 'pass: ******' ),
	'CVV'                      => array( 'CVV 123', 'CVV ******' ),
	'vencimiento'              => array( 'la tarjeta vence 08/29', 'la tarjeta vence ••••' ),
	'nacimiento'               => array( 'nací el 05/03/1985', 'nací el ••••' ),
	'fecha de nacimiento ISO'  => array( 'fecha de nacimiento: 1985-03-05', 'fecha de nacimiento: ••••' ),
	'IPv6'                     => array( 'desde 2001:db8:85a3::8a2e:370:7334 entró', 'desde •••• entró' ),
);
foreach ( $text12 as $name => $case ) {
	check( $case[1] === $mask( $case[0] ), 'R12: ' . $name . ': «' . $mask( $case[0] ) . '» (se esperaba «' . $case[1] . '»)' );
}
foreach ( array( 'Instala WooCommerce y Elementor', 'Conecta Mercado Pago con Google', 'Escribe Rosa', 'Abre DIGITALÍSIMO Elements', 'La contraseña es incorrecta', 'Taladro Bosch 500W', 'El 06/12/2026 a las 15:00', '2026-12-06 10:30:00', 'Usa la página Mi Cuenta' ) as $text ) {
	check( $text === $mask( $text ), 'R12: no cambia «' . $mask( $text ) . '»' );
}
// El título de list: se enmascara el texto completo y luego se recorta (un correo cortado no queda a medias).
$e = $H::create( 1, 'Pon el correo de mi cliente en el pie: zacarias.quintanilla@ejemplo.com.mx por favor' );
$e['messages'] = array( $msg( 'user', array( 'text' => 'Pon el correo de mi cliente en el pie: zacarias.quintanilla@ejemplo.com.mx por favor' ), $day( '2026-12-06' ) ) );
$H::save( $e );
$list13 = $run( array( 'action' => 'list', 'user' => 1 ) );
$title13 = '';
foreach ( (array) ( $list13['conversations'] ?? array() ) as $item ) {
	if ( (int) $item['id'] === $e['id'] ) {
		$title13 = (string) $item['title'];
	}
}
check( '' !== $title13 && false === stripos( $title13, 'zacarias' ) && false === stripos( $title13, 'quintanil' ) && mb_strlen( $title13, 'UTF-8' ) <= 60, 'R12: el título no deja un correo a medias: «' . $title13 . '»' );
// Correos o teléfonos como claves en lo que devuelve read: claves con forma de número largo también.
$num = class_exists( $R ) ? $R::mask_deep( array( 8441234567 => 'x', 0 => 'y' ) ) : array();
check( false === strpos( $json( $num ), '8441234567' ), 'R12: un teléfono como clave numérica no sale en claro: ' . $json( $num ) );

// 9) Falla cerrada: si una expresión regular falla, el texto no sale.
$limit = ini_get( 'pcre.backtrack_limit' );
$jit   = ini_get( 'pcre.jit' );
ini_set( 'pcre.jit', '0' );
ini_set( 'pcre.backtrack_limit', '1' );
$closed = $mask( 'Escríbeme a juan.perez@gmail.com o al 844 123 4567, soy Juan Pérez' );
ini_set( 'pcre.backtrack_limit', (string) $limit );
ini_set( 'pcre.jit', (string) $jit );
check( false === strpos( $closed, 'juan' ) && false === strpos( $closed, '844' ) && false === strpos( $closed, 'Pérez' ), 'R13: si la expresión regular falla, no sale el texto (falla cerrada): «' . $closed . '»' );

// 10) list con `with` y stats no acumulan en memoria los datos de todas las conversaciones.
$GLOBALS['cache_deleted'] = array();
$run( array( 'action' => 'stats' ) );
$cleared = array_filter( (array) $GLOBALS['cache_deleted'], function ( $c ) { return 'post_meta' === ( $c[1] ?? '' ); } );
check( count( $cleared ) >= 4, 'R14: stats limpia la caché de meta de cada conversación revisada: ' . $json( $GLOBALS['cache_deleted'] ) );
$GLOBALS['cache_deleted'] = array();
$run( array( 'action' => 'list', 'with' => array( 'errors' ) ) );
$cleared = array_filter( (array) $GLOBALS['cache_deleted'], function ( $c ) { return 'post_meta' === ( $c[1] ?? '' ); } );
check( count( $cleared ) >= 4, 'R14: list con `with` también' );
// Menor: from/to van en la consulta, antes del tope de MAX_SCAN.
$args = array();
if ( class_exists( $R ) && method_exists( $R, 'query_args' ) ) {
	$q    = new ReflectionMethod( $R, 'query_args' );
	if ( PHP_VERSION_ID < 80100 ) $q->setAccessible( true );
	$args = $q->invoke( null, array( 'from' => '2026-12-01', 'to' => '2026-12-05', 'user' => 2 ) );
}
$dq = $json( $args['date_query'] ?? null );
check( false !== strpos( $dq, 'post_modified_gmt' ) && false !== strpos( $dq, 'post_date_gmt' ) && false !== strpos( $dq, '2026-12-01' ) && 2 === (int) ( $args['author'] ?? 0 ), 'R14: from/to van en la consulta (date_query) antes del tope: ' . $json( $args ) );

/* ---------------- R15: segunda revisión crítica (2026-12-06) ---------------- */
// 1) La regla sale del nombre ORIGINAL del dato aunque el nombre mostrado cambie («Domicilio Fiscal» → iniciales).
$r15 = class_exists( $R ) ? $R::mask_deep(
	array(
		'Domicilio Fiscal'    => 'Olmo sin número Tlacotalpan',
		'Password Actual'     => 'gatitoazul',
		'Colonia O Barrio'    => 'Las Flores',
		'Lugar De Nacimiento' => 'Cosamaloapan',
		'Celular Personal'    => '22-9',
		'Número De Tarjeta'   => '4111111111119999',
		'Clabe Interbancaria' => '002180700123456789',
		'Rfc Del Cliente'     => 'QUZA8501',
	)
) : array();
$raw15 = $json( $r15 );
foreach ( array( 'Olmo', 'Tlacotalpan', 'gatitoazul', 'Flores', 'Cosamaloapan', '22-9', '411111', '0021807', 'QUZA' ) as $secret ) {
	check( false === strpos( $raw15, $secret ), 'R15: con el nombre del dato con mayúsculas, «' . $secret . '» no sale en claro: ' . $raw15 );
}
check( array_key_exists( 'Domicilio Fiscal', $r15 ) && array_key_exists( 'Número De Tarjeta', $r15 ), 'R15: el nombre de un campo personal se muestra tal cual (no es una persona): ' . $raw15 );

// 2) La excepción de productos sólo con un modelo pegado (500W, X200), no con cualquier número.
foreach ( array( 'Pedido #1001 Juan Pérez García $1,499', 'Juan Pérez García 45 años', 'María López 2 pedidos', 'entregar a Juan Pérez García 3 de diciembre', 'pedido de Juan Pérez García de Hidalgo 45 Saltillo' ) as $text ) {
	$out = $mask( $text );
	check( ! preg_match( '/Juan|Pérez|García|María|López/u', $out ), 'R15: un nombre junto a un número se enmascara: «' . $out . '»' );
}
foreach ( array( 'Taladro Bosch 500W', 'Lijadora Makita X200 nueva', 'iPhone 15 Pro Max' ) as $text ) {
	check( $text === $mask( $text ), 'R15: un modelo pegado sigue siendo producto: «' . $mask( $text ) . '»' );
}

// 3) Lo que claramente no es una persona se lee: plugins, menús, productos, entradas y el nombre del sitio.
$things = class_exists( $R ) ? $R::mask_deep(
	array(
		'plugins'   => array( array( 'name' => 'WooCommerce Subscriptions Pro', 'slug' => 'woocommerce', 'status' => 'active', 'version' => '9.0' ) ),
		'menus'     => array( array( 'id' => 3, 'name' => 'Menú Principal Superior', 'slug' => 'principal', 'items' => array( array( 'title' => 'Nuestros Servicios Profesionales', 'url' => '/servicios/', 'menu_item_parent' => 0 ) ) ) ),
		'products'  => array( array( 'id' => 9, 'name' => 'Taladro Bosch Profesional', 'sku' => 'TB-1', 'price' => '10', 'description' => 'Escribe a zq@ejemplo.mx' ) ),
		'post'      => array( 'id' => 5, 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Cómo Elegir Un Calentador Solar', 'title' => array( 'rendered' => 'Cómo Elegir Un Calentador Solar' ) ),
		'site_name' => 'Ferretería Hernández Ruiz',
		'term'      => array( 'term_id' => 4, 'taxonomy' => 'category', 'name' => 'Herramientas Eléctricas Profesionales', 'contact' => 'Juan Pérez García' ),
	)
) : array();
$keep15 = array(
	'plugin'            => array( $things['plugins'][0]['name'] ?? null, 'WooCommerce Subscriptions Pro' ),
	'menú'              => array( $things['menus'][0]['name'] ?? null, 'Menú Principal Superior' ),
	'elemento de menú'  => array( $things['menus'][0]['items'][0]['title'] ?? null, 'Nuestros Servicios Profesionales' ),
	'producto'          => array( $things['products'][0]['name'] ?? null, 'Taladro Bosch Profesional' ),
	'título de entrada' => array( $things['post']['post_title'] ?? null, 'Cómo Elegir Un Calentador Solar' ),
	'título renderizado' => array( $things['post']['title']['rendered'] ?? null, 'Cómo Elegir Un Calentador Solar' ),
	'nombre del sitio'  => array( $things['site_name'] ?? null, 'Ferretería Hernández Ruiz' ),
	'categoría'         => array( $things['term']['name'] ?? null, 'Herramientas Eléctricas Profesionales' ),
	'correo en un producto' => array( $things['products'][0]['description'] ?? null, 'Escribe a z***@e***.mx' ),
);
foreach ( $keep15 as $name => $pair ) {
	check( $pair[1] === $pair[0], 'R15: se lee ' . $name . ': ' . $json( $pair[0] ) . ' (se esperaba ' . $json( $pair[1] ) . ')' );
}
check( false === strpos( $json( $things ), 'Juan Pérez' ), 'R15: un nombre en otro dato del mismo objeto sí se enmascara: ' . $json( $things['term'] ?? null ) );

// 4) «clave:» tapa sólo el siguiente dato y no una versión; «contraseña:» hasta el fin de la frase.
$text15 = array(
	'clave con versión'      => array( 'la clave: v2026.12.05.574 del plugin.', 'la clave: v2026.12.05.574 del plugin.' ),
	'clave: un dato'         => array( 'clave: perro azul.', 'clave: ****** azul.' ),
	'contraseña: frase'      => array( 'contraseña: perro azul.', 'contraseña: ******.' ),
	// 5) Lo barato que quedaba.
	'contraseña y la palabra' => array( 'la contraseña gatito', 'la contraseña ******' ),
	'el CVV es'              => array( 'el CVV es 123', 'el CVV es ******' ),
	'mi clave es'            => array( 'mi clave es gatito', 'mi clave es ******' ),
	'teléfono con comas'     => array( 'tel 844,123,4567', 'tel ••••4567' ),
	'teléfono con _'         => array( 'tel 844_123_4567', 'tel ••••4567' ),
	'teléfono con *'         => array( 'tel 844*123*4567', 'tel ••••4567' ),
	'teléfono con 4 espacios' => array( 'tel 844    123    4567', 'tel ••••4567' ),
	'correo con espacios'    => array( 'zaca @ correo.mx', 'z***@c***.mx' ),
	'correo con &#x40;'      => array( 'zaca&#x40;correo.mx', 'z***@c***.mx' ),
	'correo con &amp;#x40;'  => array( 'zaca&amp;#x40;correo.mx', 'z***@c***.mx' ),
	'correo con at y dot'    => array( 'zaca at correo dot mx', 'z***@c***.mx' ),
	'CURP con espacios'      => array( 'CURP QUZA 850101 HVZNBC 09', 'CURP ••••C09' ),
	'nombre en mayúsculas'   => array( 'Cliente: PEREZ GARCIA, JUAN', 'Cliente: P. G. J.' ),
);
foreach ( $text15 as $name => $case ) {
	check( $case[1] === $mask( $case[0] ), 'R15: ' . $name . ': «' . $mask( $case[0] ) . '» (se esperaba «' . $case[1] . '»)' );
}
foreach ( array( 'Meet me at home', 'IVA y RFC del SAT', 'Pago por OXXO o SPEI en MXN', 'Descarga el PDF', 'La clave es tener buen contenido', 'Cambia la contraseña del usuario' ) as $text ) {
	check( $text === $mask( $text ), 'R15: no cambia «' . $mask( $text ) . '»' );
}
$full = class_exists( $R ) ? $R::mask_json_text( '{"billing":{"first_name":"Zacarías","city":"Tlacotalpan"},"total":"10.00"}…' ) : '';
check( false === strpos( $full, 'Zacar' ) && false === strpos( $full, 'Tlacotalpan' ) && false !== strpos( $full, '10.00' ), 'R15: JSON completo seguido de «…»: ' . $full );
$def15 = (string) ( $ability() ? $ability()->args['description'] : '' );
check( false !== stripos( $def15, 'de más' ) && false !== stripos( $def15, 'minúsculas' ), 'R15: la descripción dice con honestidad qué se tapa de más y qué puede escaparse' );
check( false !== strpos( (string) file_get_contents( dirname( __DIR__ ) . '/docs/ASSISTANT.md' ), 'una sola palabra' ), 'R15: y la documentación también' );

/* ---------------- R16: ajuste final antes de publicar (2026-12-06) ---------------- */
// a) El título sólo se lee en tipos conocidos; en tipos propios desconocidos y en adjuntos, la regla de nombres.
$types = class_exists( $R ) ? $R::mask_deep(
	array(
		'lead'      => array( 'id' => 7, 'post_type' => 'lead', 'post_status' => 'private', 'post_title' => 'Juan Pérez García' ),
		'adjunto'   => array( 'id' => 8, 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => 'Foto De Ana López' ),
		'rest_lead' => array( 'id' => 9, 'type' => 'lead', 'slug' => 'juan', 'status' => 'publish', 'title' => array( 'rendered' => 'Juan Pérez García' ) ),
		'pagina'    => array( 'id' => 10, 'type' => 'page', 'slug' => 'servicios', 'status' => 'publish', 'title' => array( 'rendered' => 'Nuestros Servicios Profesionales' ) ),
		'plantilla' => array( 'id' => 11, 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Plantilla Hero Principal' ),
		'variacion' => array( 'id' => 12, 'post_type' => 'product_variation', 'post_title' => 'Taladro Bosch Profesional Azul' ),
	)
) : array();
check( ! preg_match( '/Juan|Pérez|Ana|López/u', $json( array( $types['lead'] ?? null, $types['adjunto'] ?? null, $types['rest_lead'] ?? null ) ) ), 'R16: un tipo propio desconocido y un adjunto llevan la regla de nombres: ' . $json( $types ) );
foreach ( array( 'página' => array( $types['pagina']['title']['rendered'] ?? null, 'Nuestros Servicios Profesionales' ), 'plantilla' => array( $types['plantilla']['post_title'] ?? null, 'Plantilla Hero Principal' ), 'variación' => array( $types['variacion']['post_title'] ?? null, 'Taladro Bosch Profesional Azul' ) ) as $name => $pair ) {
	check( $pair[1] === $pair[0], 'R16: se lee el título de ' . $name . ': ' . $json( $pair[0] ) );
}
// b) La excepción de modelo: no ordinales, horas, unidades ni «4B».
foreach ( array( 'Juan Pérez García 2do piso', 'Cita de María López 10am', 'Envío a Ana López 5kg', 'Depto 4B Juan Pérez García', 'Juan Pérez García 3er aviso' ) as $text ) {
	$out = $mask( $text );
	check( ! preg_match( '/Juan|Pérez|María|López|Ana /u', $out ), 'R16: junto a un ordinal, una hora o una unidad, el nombre se enmascara: «' . $out . '»' );
}
foreach ( array( 'Tarjeta RTX4090 Gigabyte Aorus', 'Lijadora Makita X200 nueva', 'Taladro Bosch 500W' ) as $text ) {
	check( $text === $mask( $text ), 'R16: un modelo sigue siendo producto: «' . $mask( $text ) . '»' );
}
// c) Más etiquetas de dirección y de persona.
$labels = class_exists( $R ) ? $R::mask_deep(
	array(
		'C.P.'                => '95461',
		'Cd.'                 => 'Cosamaloapan',
		'Fracc.'              => 'Los Pinos Altos',
		'Entre calles'        => 'Olmo y Fresno',
		'No. Exterior'        => '77B',
		'No. Interior'        => '9C',
		'Núm.'                => '123A',
		'Población'           => 'Tlalixcoyan',
		'Delegación'          => 'Coyoacan',
		'Municipio'           => 'Alvarado',
		'Responsable'         => 'Zacarías Quintanilla',
		'Dueño'               => 'Zacarías Quintanilla',
		'Beneficiario'        => 'Zacarías Quintanilla',
		'Representante Legal' => 'Zacarías Quintanilla',
	)
) : array();
foreach ( array( '95461', 'Cosamaloapan', 'Pinos', 'Olmo', '77B', '9C', '123A', 'Tlalixcoyan', 'Coyoacan', 'Alvarado', 'Zacarías', 'Quintanilla' ) as $secret ) {
	check( false === strpos( $json( $labels ), $secret ), 'R16: con la etiqueta, «' . $secret . '» no sale en claro: ' . $json( $labels ) );
}
check( 'Z. Q.' === ( $labels['Representante Legal'] ?? null ) && array_key_exists( 'C.P.', $labels ), 'R16: las personas con iniciales y la etiqueta tal cual: ' . $json( $labels ) );
// d) Los menús y el nombre del sitio de las herramientas propias se leen; los mismos datos de otra herramienta, no.
$res = null;
if ( class_exists( $R ) ) {
	$res = new ReflectionMethod( $R, 'result' );
	if ( PHP_VERSION_ID < 80100 ) $res->setAccessible( true );
}
$menus16 = array( 'menus' => array( array( 'nombre' => 'Menú Principal Superior', 'se_ve_en' => 'Arriba Del Sitio', 'elementos' => array( array( 'texto' => 'Nuestros Servicios Profesionales', 'lleva_a' => 'la página Nuestros Servicios Profesionales' ) ) ) ) );
$profile16 = array( 'nombre' => 'Ferretería Hernández Ruiz', 'nombre_del_sitio' => 'Ferretería Hernández Ruiz', 'ciudad' => 'Tlacotalpan', 'telefono' => '2299998877' );
$own_menu  = $res ? (string) $res->invoke( null, Digitalisimo_AI_Assistant_Tools::as_data( 'digitalisimo-ia/menus', array( 'status' => 'ok', 'data' => $menus16 ) ) ) : '';
$own_prof  = $res ? (string) $res->invoke( null, Digitalisimo_AI_Assistant_Tools::as_data( 'digitalisimo-ia/site-profile', array( 'status' => 'ok', 'data' => $profile16 ) ) ) : '';
$other     = $res ? (string) $res->invoke( null, Digitalisimo_AI_Assistant_Tools::as_data( 'digitalisimo-woo/orders', array( 'status' => 'ok', 'data' => array( 'nombre' => 'Ferretería Hernández Ruiz', 'texto' => 'Zacarías Quintanilla' ) ) ) ) : '';
check( false !== strpos( $own_menu, 'Menú Principal Superior' ) && false !== strpos( $own_menu, '"texto":"Nuestros Servicios Profesionales"' ), 'R16: el menú de digitalisimo-ia/menus se lee: ' . $own_menu );
check( false !== strpos( $own_prof, '"nombre":"Ferretería Hernández Ruiz"' ) && false === strpos( $own_prof, 'Tlacotalpan' ) && false === strpos( $own_prof, '2299998877' ), 'R16: el nombre del sitio de site-profile se lee; su ciudad y teléfono no: ' . $own_prof );
check( false === strpos( $other, 'Hernández' ) && false === strpos( $other, 'Quintanilla' ), 'R16: los mismos datos en otra herramienta siguen con la regla de nombres: ' . $other );

/* ---------------- R17: revisión de conversaciones reales (2026-12-22) ---------------- */
// a) `detail` (el resultado como lo ve la persona al abrir un paso: su JSON con sangrías, recortado) se enmascara por
//    el nombre de cada dato, igual que `result`: como texto libre dejaba leer el usuario de quien chateó.
$people = array( 'usuarios' => array( array( 'id' => 7, 'user_login' => 'zquintanilla', 'display_name' => 'Zacarías Quintanilla', 'slug' => 'zacarias-quintanilla', 'rol' => 'editor' ) ), 'autor' => 'zquintanilla', 'entradas' => array( array( 'post_id' => 31, 'titulo' => 'Torneo de primavera', 'enlace' => '/2026/12/zacarias-quintanilla-gana-el-torneo/', 'slug' => 'zacarias-quintanilla-gana-el-torneo' ) ) );
$bulk17 = array( 'status' => 'partial_error', 'results' => array( array( 'index' => 0, 'action' => 'update', 'status' => 'ok', 'element_id' => 'aaa1111' ), array( 'index' => 1, 'action' => 'update', 'status' => 'error', 'code' => 'elementor_not_found', 'message' => 'Element not found.' ) ), 'post_id' => 31 );
$c17 = $H::create( 2, 'Revisa las notas' );
$c17['messages'] = array(
	$msg( 'user', array( 'text' => 'Revisa https://sitio.test/2026/12/zacarias-quintanilla-gana-el-torneo/ y la página /autor/zquintanilla/ por favor' ), $day( '2026-12-20' ) ),
	$msg( 'assistant', array( 'text' => '', 'calls' => array( array( 'id' => 'd1', 'ability' => 'digitalisimo-ia/post-terms', 'input' => array( 'action' => 'search' ), 'sig' => '' ) ), 'provider' => 'anthropic', 'model' => 'claude-haiku-5-5' ), $day( '2026-12-20' ) + 1 ),
	$msg( 'tool', array( 'call' => 'd1', 'ability' => 'digitalisimo-ia/post-terms', 'label' => 'Entradas', 'kind' => 'read', 'status' => 'ok', 'summary' => 'search', 'detail' => Digitalisimo_AI_Assistant_Tools::preview( $people, 1500 ), 'content' => Digitalisimo_AI_Assistant_Tools::as_data( 'digitalisimo-ia/post-terms', array( 'status' => 'ok', 'data' => $people ) ) ), $day( '2026-12-20' ) + 2 ),
	$msg( 'assistant', array( 'text' => 'La nota está en [Ver la nota](https://sitio.test/2026/12/zacarias-quintanilla-gana-el-torneo/?utm=1#fotos) y su autor en https://sitio.test/author/zquintanilla/. Edítala en https://sitio.test/wp-admin/post.php?post=31&action=edit o búscala: https://sitio.test/?s=zacarias+quintanilla. La foto: https://sitio.test/wp-content/uploads/2026/12/zacarias-quintanilla-copa.webp', 'calls' => array( array( 'id' => 'd2', 'ability' => 'elementor/manage-elements', 'input' => array( 'post_id' => 31 ), 'sig' => '' ), array( 'id' => 'd3', 'ability' => 'elementor/manage-elements', 'input' => array( 'post_id' => 31 ), 'sig' => '' ) ), 'provider' => 'anthropic', 'model' => 'claude-haiku-5-5' ), $day( '2026-12-20' ) + 3 ),
	// Una a medias de antes (guardada como «ok») y una con el estado nuevo.
	$msg( 'tool', array( 'call' => 'd2', 'ability' => 'elementor/manage-elements', 'label' => 'Elementos', 'kind' => 'draft', 'status' => 'ok', 'summary' => '', 'detail' => '', 'content' => Digitalisimo_AI_Assistant_Tools::as_data( 'elementor/manage-elements', array( 'status' => 'ok', 'data' => $bulk17 ) ) ), $day( '2026-12-20' ) + 4 ),
	$msg( 'tool', array( 'call' => 'd3', 'ability' => 'elementor/manage-elements', 'label' => 'Elementos', 'kind' => 'draft', 'status' => 'partial', 'summary' => '', 'detail' => 'A medias: de 2 operaciones se hizo 1 y 1 no.', 'content' => Digitalisimo_AI_Assistant_Tools::as_data( 'elementor/manage-elements', array( 'status' => 'partial', 'data' => $bulk17 ) ) ), $day( '2026-12-20' ) + 5 ),
);
$H::save( $c17 );
$GLOBALS['posts'][ $c17['id'] ]->post_date_gmt     = gmdate( 'Y-m-d H:i:s', $day( '2026-12-20' ) );
$GLOBALS['posts'][ $c17['id'] ]->post_modified_gmt = gmdate( 'Y-m-d H:i:s', $day( '2026-12-20' ) + 5 );
$GLOBALS['user'] = 1;
$r17   = $run( array( 'action' => 'read', 'id' => $c17['id'] ) );
$m17   = (array) ( $r17['messages'] ?? array() );
$tool  = $m17[2] ?? array();
check( '' !== (string) ( $tool['detail'] ?? '' ), 'R17: el detalle sigue saliendo: ' . $json( $tool ) );
foreach ( array( 'zquintanilla', 'Zacarías', 'Quintanilla', 'zacarias-quintanilla' ) as $secret ) {
	check( false === strpos( (string) ( $tool['detail'] ?? '' ), $secret ), 'R17: `detail` no deja leer «' . $secret . '» (se enmascara como `result`): ' . ( $tool['detail'] ?? '' ) );
	check( false === strpos( (string) ( $tool['result'] ?? '' ), $secret ), 'R17: ni `result`: ' . ( $tool['result'] ?? '' ) );
}
check( false !== strpos( (string) ( $tool['detail'] ?? '' ), 'Torneo de primavera' ) && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'editor' ), 'R17: el título de la entrada y el rol se siguen leyendo: ' . ( $tool['detail'] ?? '' ) );
// b) Los slugs de las direcciones llevan nombres completos: quedan el dominio y las iniciales de cada tramo.
$said17 = (string) ( $m17[3]['text'] ?? '' );
$asked  = (string) ( $m17[0]['text'] ?? '' );
check( false === stripos( $said17 . $asked, 'quintanilla' ) && false === stripos( $said17 . $asked, 'zacarias' ), 'R17: ninguna dirección deja leer el nombre: ' . $said17 . ' | ' . $asked );
check( false !== strpos( $said17, 'https://sitio.test/2026/12/z-q-g-e-t/?utm=1#fotos' ), 'R17: el slug de la nota queda con sus iniciales (dominio, fecha, parámetros y ancla igual): ' . $said17 );
check( false !== strpos( $said17, 'https://sitio.test/author/••••/' ) && false !== strpos( $asked, '/autor/••••/' ), 'R17: el tramo del autor se tapa entero, también sin dominio: ' . $said17 . ' | ' . $asked );
check( false !== strpos( $said17, 'https://sitio.test/wp-admin/post.php?post=31&action=edit' ), 'R17: una dirección del escritorio no cambia' );
check( false !== strpos( $said17, 'https://sitio.test/?s=••••' ) && false !== strpos( $said17, 'uploads/2026/12/z-q-c.webp' ), 'R17: la búsqueda y el nombre de un archivo, también: ' . $said17 );
if ( class_exists( $R ) && method_exists( $R, 'mask_path' ) ) {
	foreach ( array( '/contacto/' => '/contacto/', '/tienda/pagina-2/' => '/tienda/pagina-2/', '/wp-json/digitalisimo-ai/v1/assistant/tools' => '/wp-json/digitalisimo-ai/v1/assistant/tools', '/politica-de-privacidad/' => '/p-d-p/', '/2026/12/22/' => '/2026/12/22/', '/equipo/zacarias.quintanilla/' => '/equipo/z-q/', '/wp-content/plugins/pagos-en-linea/includes/class-pago.php' => '/wp-content/plugins/pagos-en-linea/includes/class-pago.php', '/buscar/?nombre=zacarias-quintanilla&pagina=2' => '/buscar/?nombre=••••&pagina=2' ) as $in => $want ) {
		check( $want === $R::mask_path( $in ), 'R17: «' . $in . '» → «' . $R::mask_path( $in ) . '»' );
	}
	check( '/digitalisimo-ia-post-terms action=search' === $R::mask_text( '/digitalisimo-ia-post-terms action=search' ) && 'El 06/12/2026 a las 10:30' === $R::mask_text( 'El 06/12/2026 a las 10:30' ), 'R17: un atajo y una fecha no son direcciones' );
	// Un texto largo sin espacios y lleno de diagonales no hace lenta la revisión (el patrón no retrocede sin tope).
	$t0   = microtime( true );
	$long = $R::mask_text( str_repeat( '(/+/a', 4000 ) );
	check( microtime( true ) - $t0 < 2 && '' !== $long, 'R17: 20 KB de diagonales sin espacios, en ' . (int) ( 1000 * ( microtime( true ) - $t0 ) ) . ' ms' );
} else {
	check( false, 'R17: falta mask_path()' );
}
// c) Un resultado a medias se cuenta como parcial, no como «ok»: el estado nuevo y los guardados antes de él.
check( 'partial' === ( $m17[4]['status'] ?? '' ) && 'partial' === ( $m17[5]['status'] ?? '' ), 'R17: read dice `partial` en los dos (el de antes estaba guardado como ok): ' . $json( array( $m17[4]['status'] ?? null, $m17[5]['status'] ?? null ) ) );
check( 2 === (int) ( $r17['conversation']['tool_partial'] ?? 0 ) && 0 === (int) ( $r17['conversation']['tool_failures'] ?? -1 ) && in_array( 'errors', (array) ( $r17['conversation']['flags'] ?? array() ), true ), 'R17: la conversación cuenta 2 a medias y lleva la bandera de errores: ' . $json( $r17['conversation'] ?? null ) );
$s17 = $run( array( 'action' => 'stats', 'from' => '2026-12-19' ) );
check( 2 === (int) ( $s17['tool_partial'] ?? 0 ) && false !== strpos( (string) ( $s17['resumen'] ?? '' ), '2 quedaron a medias' ), 'R17: stats las cuenta y las dice: ' . ( $s17['resumen'] ?? $json( $s17 ) ) );

echo "ia-assistant-conversaciones: $checks comprobaciones OK\n";
