<?php
/**
 * IA Tools · «Créditos DIGITALÍSIMO» (D-0041: los créditos viven en Core y ninguna app lleva monedero). Con la conexión a
 * Core (URL, API key del workspace del cliente y app_id), toda la IA de IA Tools va a Core con un perfil que fija
 * DIGITALÍSIMO, nunca con claves de proveedor; IA Tools sólo muestra el saldo que devuelve Core. Sin WordPress y con
 * Core SIMULADO (wp_remote_post / wp_remote_get de la prueba): ninguna llamada real a Core ni a proveedores (D-0060).
 *
 *   C1  sin conexión, todo sigue como hoy (el texto va al proveedor de Proveedores);
 *   C2  la conexión la ponemos nosotros por MCP (sólo administración, se comprueba contra Core antes de guardarla) y la
 *       clave nunca sale completa;
 *   C3  texto (perfiles de uso) por POST /ai/generate con `Authorization: ApiKey`, el perfil y sin modelo ni clave de
 *       proveedor; sin seguir redirecciones;
 *   C4  sin saldo (402 insufficient_credits): «Se acabó tu saldo de IA», con la recarga, y nunca cae a un proveedor;
 *   C5  otro error de Core: mensaje llano, sin nombres de proveedores, sin caer a un proveedor; queda como último error;
 *   C6  «Uso de IA» registra lo medido por Core (función, tokens) sin calcular dinero;
 *   C7  el Asistente: la IA de DIGITALÍSIMO por Core; sin herramientas en Core no hace cambios ni cae a un proveedor;
 *   C8  saldo: el monedero que paga, en créditos con la precisión de Core, en caché corta; la página «Uso de IA»;
 *   C9  imágenes por operación de Core (POST /ai/operations, consulta y descarga del archivo de Core con la clave sólo
 *       hacia Core);
 *   C10 conocimiento: sin embeddings de proveedor con la conexión;
 *   C11 la pantalla de IA Tools oculta las claves y los perfiles de proveedor;
 *   C12 la clave nunca a la vista (estado, MCP, registros, textos);
 *   C13 desconectar devuelve el sitio a como estaba;
 *   C14 constantes de wp-config: mandan y el MCP no las cambia; WP-CLI.
 * Uso: php tests/ia-creditos.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';

/* ---------------- Lo que falta del WordPress mínimo ---------------- */
function wp_remote_get( $url, $args = array() ) { $GLOBALS['http'][] = array( 'url' => $url, 'args' => $args, 'method' => 'GET' ); return ! empty( $GLOBALS['http_replies'] ) ? array_shift( $GLOBALS['http_replies'] ) : $GLOBALS['http_reply']; }
function wp_remote_retrieve_header( $r, $h ) { return $r['headers'][ strtolower( $h ) ] ?? ''; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); return true; }
function esc_url( $u ) { return htmlspecialchars( (string) $u, ENT_QUOTES ); }
function network_admin_url( $p = '' ) { return 'https://sitio.test/wp-admin/network/' . $p; }
function check_admin_referer( $a ) { return true; }
function wp_nonce_field( $a ) { echo '<input type="hidden" name="_wpnonce" value="n">'; }
function submit_button( $t, $type = 'primary', $name = '' ) { echo '<button name="' . esc_attr( $name ) . '">' . esc_html( $t ) . '</button>'; }
function wp_trim_words( $t, $n = 55, $more = '…' ) { return implode( ' ', array_slice( preg_split( '/\s+/', trim( (string) $t ) ), 0, $n ) ); }
function mysql2date( $f, $d ) { return (string) $d; }
function get_current_blog_id() { return 1; }
function wp_safe_redirect( $u ) { return true; }
function wp_nonce_url( $u, $a = -1 ) { return $u . '&_wpnonce=n'; }
function esc_js( $t ) { return addslashes( (string) $t ); }
function wp_kses_bad_protocol( $u ) { return $u; }
function wp_is_json_media_type( $t ) { return false; }
// «Uso de IA» sin base de datos: el almacén guarda las filas en memoria (con US$ 99 gastados este mes, de antes de la conexión) y la tabla de precios no conoce ningún modelo.
final class Digitalisimo_AI_Usage_Store { public static $rows = array(); public static function insert( array $row ) { self::$rows[] = $row; return true; } public static function spend_since( $day ) { return 99.0; } }
final class Digitalisimo_AI_Usage_Prices { public static function find( $model, $response_model = '' ) { return null; } public static function cost( $price, $usage ) { return null; } }
// WP-CLI de la prueba.
class WP_CLI { public static $out = array(); public static $commands = array(); public static function add_command( $n, $cb ) { self::$commands[ $n ] = $cb; } public static function success( $m ) { self::$out[] = array( 'success', $m ); } public static function line( $m ) { self::$out[] = array( 'line', $m ); } public static function error( $m ) { self::$out[] = array( 'error', $m ); throw new RuntimeException( 'wp_cli_error' ); } }
define( 'WP_CLI', true );

require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-credits.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', '' ) as $part ) require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-usage.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-knowledge.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-images.php';

const CORE_KEY = 'dgk_live_SECRETO_del_cliente_0123456789abcdef';
const APP_ID   = '0199e2c1-aaaa-4bbb-8ccc-0123456789ab';
$C = 'Digitalisimo_AI_Credits';
$GLOBALS['options']['digitalisimo_ai_options'] = array(
	'providers' => array(
		'openai'    => array( 'enabled' => 1, 'key' => KEY_OPENAI, 'url' => '' ),
		'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ),
	),
	'profiles'  => array(
		'chatbot' => array( 'provider' => 'openai', 'model' => 'gpt-4o-mini', 'fallback' => 'anthropic' ),
		'content' => array( 'provider' => 'openai', 'model' => 'gpt-4o-mini', 'fallback' => 'anthropic' ),
		'images'  => array( 'provider' => 'openai', 'model' => 'gpt-image-1', 'fallback' => '' ),
	),
	'chat_enabled' => 1, 'knowledge_enabled' => 1, 'knowledge_embeddings_enabled' => 1, 'knowledge_semantic_rerank' => 1,
);
Digitalisimo_AI_Usage::init();
Digitalisimo_AI_Credits::init();
do_action( 'wp_abilities_api_categories_init' );
do_action( 'wp_abilities_api_init' );

$json    = function ( $code, array $body ) { return array( 'code' => $code, 'body' => json_encode( $body ), 'headers' => array( 'content-type' => 'application/json' ) ); };
$wallets = function ( $available = 1234500 ) use ( $json ) {
	$balance = function ( $units ) { return array( 'units_per_credit' => 1000, 'total_units' => $units, 'available_units' => $units, 'reserved_units' => 0, 'debt_units' => 0, 'expiring_soon_units' => 0, 'next_expiration_at' => null, 'received_units' => $units, 'consumed_units' => 0 ); };
	return $json( 200, array( 'data' => array(
		array( 'id' => 'w-shared', 'app_id' => 'compartimento', 'owner' => array( 'kind' => 'workspace' ), 'scope' => 'shared', 'scope_app_id' => null, 'status' => 'active', 'balance' => $balance( 5000 ) ),
		array( 'id' => 'w-app', 'app_id' => 'compartimento', 'owner' => array( 'kind' => 'workspace' ), 'scope' => 'app', 'scope_app_id' => APP_ID, 'status' => 'active', 'balance' => $balance( $available ) ),
	) ) );
};
$generated = function ( $text, array $usage = array( 'input_tokens' => 120, 'output_tokens' => 40, 'cached_input_tokens' => 20 ) ) use ( $json ) {
	return $json( 200, array( 'request_id' => 'req-1', 'provider' => 'anthropic', 'model' => 'claude-haiku-5-5', 'capability' => 'chat.generate', 'content' => array( array( 'type' => 'text', 'text' => $text ) ), 'finish_reason' => 'stop', 'usage' => $usage + array( 'cost' => array( 'currency' => 'USD', 'amount_minor' => 1, 'source' => 'estimated' ) ), 'latency_ms' => 900, 'fallback_used' => false, 'attempts' => 1 ) );
};
$no_credits = $json( 402, array( 'error' => array( 'code' => 'insufficient_credits', 'message' => 'insufficient credits for ai.chat.generate', 'request_id' => 'req-402', 'provider' => 'anthropic', 'retryable' => false, 'retry_after' => null ) ) );
$hosts      = function () { return array_values( array_unique( array_map( function ( $r ) { return parse_url( $r['url'], PHP_URL_HOST ); }, $GLOBALS['http'] ) ) ); };
$ability    = function ( $name, $input = array() ) { $a = wp_get_ability( $name ); return $a ? $a->execute( $input ) : new WP_Error( 'missing', 'No existe ' . $name ); };

/* ---------------- C1: sin conexión, como hoy ---------------- */
check( ! $C::connected(), 'C1: sin conexión configurada, el sitio no está en modo créditos' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $json( 200, array( 'choices' => array( array( 'message' => array( 'content' => 'Texto del proveedor.' ) ) ) ) ) );
$answer = Digitalisimo_AI::complete( 'content', 'Escribe una frase.' );
check( 'Texto del proveedor.' === $answer && array( 'api.openai.com' ) === $hosts(), 'C1: sin conexión, el texto sigue saliendo del proveedor configurado en Proveedores · ' . json_encode( $hosts() ) );
check( 'anthropic' === ( $t = Digitalisimo_AI_Assistant_Model::target() )['provider'] && KEY_ANTHROPIC === $t['key'], 'C1: y el Asistente sigue con su IA de siempre' );
$status = $ability( $C::STATUS_ABILITY );
check( is_array( $status ) && false === $status['connected'] && null === $status['balance'], 'C1: el estado por MCP dice «no conectado» sin llamar a Core · ' . json_encode( $status ) );

/* ---------------- C2: la conexión por MCP ---------------- */
$def = wp_get_ability( $C::CONNECTION_ABILITY );
check( $def && true === ( $def->get_meta()['mcp']['public'] ?? null ) && false === ( $def->get_meta()['annotations']['readonly'] ?? null ), 'C2: la habilidad de administración existe, se ofrece por MCP y no es de solo lectura' );
check( true === ( wp_get_ability( $C::STATUS_ABILITY )->get_meta()['annotations']['readonly'] ?? null ), 'C2: la de estado es de solo lectura' );
check( in_array( $C::STATUS_ABILITY, apply_filters( 'elementor/mcp/server/tools', array() ), true ) && in_array( $C::CONNECTION_ABILITY, apply_filters( 'elementor/mcp/server/tools', array() ), true ), 'C2: las dos van en el servidor MCP de Elements' );
$GLOBALS['user'] = 2;
$denied = $ability( $C::CONNECTION_ABILITY, array( 'action' => 'connect', 'url' => 'https://core.test', 'app_id' => APP_ID, 'api_key' => CORE_KEY ) );
check( is_wp_error( $denied ) && ! $C::connected() && ! is_array( $ability( $C::STATUS_ABILITY ) ), 'C2: quien no administra el sitio no la pone ni ve el estado' );
$GLOBALS['user'] = 1;
$GLOBALS['http'] = array();
$bad = $C::connect( array( 'url' => 'http://core.test', 'app_id' => APP_ID, 'api_key' => CORE_KEY ) );
check( is_wp_error( $bad ) && array() === $GLOBALS['http'] && ! $C::connected(), 'C2: sólo https (la clave no viaja sin cifrar) y sin tocar la red' );
$bad = $C::connect( array( 'url' => 'https://core.test', 'app_id' => APP_ID, 'api_key' => 'corta' ) );
check( is_wp_error( $bad ) && ! $C::connected(), 'C2: una clave que no parece clave se rechaza' );
$GLOBALS['http_replies'] = array( $json( 401, array( 'error' => array( 'code' => 'unauthenticated', 'message' => 'invalid api key' ) ) ) );
$bad = $C::connect( array( 'url' => 'https://core.test', 'app_id' => APP_ID, 'api_key' => CORE_KEY ) );
check( is_wp_error( $bad ) && ! $C::connected() && false === get_option( $C::OPTION ), 'C2: si Core no acepta la clave, la conexión no se guarda · ' . ( is_wp_error( $bad ) ? $bad->get_error_message() : '' ) );
check( false === strpos( $bad->get_error_message(), CORE_KEY ), 'C2: y el error no repite la clave' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $wallets() );
$out = $ability( $C::CONNECTION_ABILITY, array( 'action' => 'connect', 'url' => 'https://core.test/api/v1/', 'app_id' => APP_ID, 'api_key' => CORE_KEY ) );
check( is_array( $out ) && $C::connected() && true === $out['connected'], 'C2: con Core respondiendo, la conexión queda puesta · ' . json_encode( $out ) );
$sent = $GLOBALS['http'][0] ?? array();
check( 'https://core.test/api/v1/credits/wallets' === ( $sent['url'] ?? '' ) && 'ApiKey ' . CORE_KEY === ( $sent['args']['headers']['Authorization'] ?? '' ) && APP_ID === ( $sent['args']['headers']['X-App-Id'] ?? '' ) && 0 === ( $sent['args']['redirection'] ?? null ), 'C2: se comprueba con GET /credits/wallets, con la API key del workspace, el app_id y sin redirecciones · ' . json_encode( $sent ) );
check( false === strpos( json_encode( $out ), CORE_KEY ) && 0 === strpos( (string) $out['api_key'], substr( CORE_KEY, 0, 8 ) ) && strlen( (string) $out['api_key'] ) < 16, 'C2: la respuesta del MCP sólo trae el principio de la clave · ' . ( $out['api_key'] ?? '' ) );
check( false === ( $GLOBALS['autoload'][ $C::OPTION ] ?? null ), 'C2: la conexión se guarda sin autoload' );
check( '1,234.5' === $out['balance']['credits'], 'C2: y responde con el saldo · ' . json_encode( $out['balance'] ) );

/* ---------------- C3: el texto por Core ---------------- */
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $generated( '  Texto desde Core.  ' ) );
$answer = Digitalisimo_AI::complete( 'content', 'Escribe una frase.', 'CONTEXTO-DEL-SITIO' );
$sent   = $GLOBALS['http'][0] ?? array();
$body   = json_decode( (string) ( $sent['args']['body'] ?? '' ), true );
check( 'Texto desde Core.' === $answer && 1 === count( $GLOBALS['http'] ), 'C3: complete() responde con el texto de Core, en una sola llamada · ' . json_encode( $answer ) );
check( 'https://core.test/api/v1/ai/generate' === $sent['url'] && 'ApiKey ' . CORE_KEY === $sent['args']['headers']['Authorization'] && APP_ID === $sent['args']['headers']['X-App-Id'] && 0 === $sent['args']['redirection'], 'C3: va a POST /ai/generate con la API key del workspace, sin redirecciones' );
check( APP_ID === $body['app_id'] && 'content' === $body['profile'] && ! isset( $body['model'] ) && ! isset( $body['capability'] ) && ! isset( $body['model_id'] ) && ! isset( $body['provider'] ), 'C3: pide el perfil que fija DIGITALÍSIMO, nunca un modelo ni un proveedor · ' . json_encode( $body ) );
check( 'system' === $body['messages'][0]['role'] && false !== strpos( $body['messages'][0]['content'], 'CONTEXTO-DEL-SITIO' ) && 'user' === $body['messages'][1]['role'] && 'Escribe una frase.' === $body['messages'][1]['content'], 'C3: con las instrucciones y el contexto del sitio en el mensaje de sistema' );
$wire = json_encode( $GLOBALS['http'] );
check( false === strpos( $wire, KEY_OPENAI ) && false === strpos( $wire, KEY_ANTHROPIC ), 'C3: ninguna clave de proveedor sale del sitio' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $generated( 'Otro.' ) );
Digitalisimo_AI::complete( 'chatbot', 'Hola' );
check( 'chatbot' === json_decode( $GLOBALS['http'][0]['args']['body'], true )['profile'], 'C3: cada perfil de uso pide su perfil de Core (chatbot)' );

/* ---------------- C4: sin saldo ---------------- */
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $no_credits, $generated( 'no debería llegar' ) );
$e = Digitalisimo_AI::complete( 'content', 'Escribe una frase.' );
check( is_wp_error( $e ) && $C::NO_CREDITS_CODE === $e->get_error_code() && 0 === strpos( $e->get_error_message(), 'Se acabó tu saldo de IA' ), 'C4: sin saldo, «Se acabó tu saldo de IA» · ' . ( is_wp_error( $e ) ? $e->get_error_message() : json_encode( $e ) ) );
check( 402 === ( $e->get_error_data()['status'] ?? 0 ) && $C::DEFAULT_RECHARGE === ( $e->get_error_data()['recharge_url'] ?? '' ), 'C4: con el estado 402 y la página de recarga (por omisión, la de DIGITALÍSIMO)' );
check( 1 === count( $GLOBALS['http'] ) && array( 'core.test' ) === $hosts(), 'C4: una sola llamada: nunca cae a las claves de proveedor ni a otro modelo por falta de saldo · ' . json_encode( $hosts() ) );
check( ! preg_match( '/token|proveedor|anthropic|openai|402|insufficient|crédito insuficiente/i', $e->get_error_message() ), 'C4: el mensaje no tiene jerga' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $no_credits );
$r = Digitalisimo_AI::chat( new WP_REST_Request( array( 'message' => 'hola' ) ) );
check( is_wp_error( $r ) && 1 === count( $GLOBALS['http'] ) && false === strpos( $r->get_error_message(), 'saldo' ), 'C4: al visitante del chatbot público no se le habla del saldo del dueño' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $no_credits );
$r = Digitalisimo_AI::complete_api( new WP_REST_Request( array( 'profile' => 'seo', 'prompt' => 'Mejora el título' ) ) );
check( is_wp_error( $r ) && $C::NO_CREDITS_CODE === $r->get_error_code(), 'C4: el asistente editorial (metabox) recibe el aviso con la recarga' );
$metabox = file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php' );
check( false !== strpos( $metabox, 'recharge_url' ) && false !== strpos( $metabox, 'Recargar saldo' ), 'C4: y el metabox pinta el botón «Recargar saldo»' );
define( 'DIGITALISIMO_AI_RECHARGE_URL', 'https://digitalisimo.lat/paquetes-ia/' );
check( 'https://digitalisimo.lat/paquetes-ia/' === $C::recharge_url(), 'C4: la página de recarga la cambiamos nosotros (wp-config)' );

/* ---------------- C5: otro error de Core ---------------- */
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $json( 503, array( 'error' => array( 'code' => 'provider_unavailable', 'message' => 'anthropic is overloaded', 'request_id' => 'req-503', 'provider' => 'anthropic', 'retryable' => true ) ) ) );
$e = Digitalisimo_AI::complete( 'content', 'Escribe una frase.' );
check( is_wp_error( $e ) && 1 === count( $GLOBALS['http'] ) && ! preg_match( '/anthropic|openai|provider|token/i', $e->get_error_message() ), 'C5: otro error de Core da un mensaje llano, sin proveedores y sin caer a uno · ' . ( is_wp_error( $e ) ? $e->get_error_message() : '' ) );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( new WP_Error( 'http_request_failed', 'cURL error 28' ) );
$e = Digitalisimo_AI::complete( 'content', 'Escribe una frase.' );
check( is_wp_error( $e ) && 1 === count( $GLOBALS['http'] ), 'C5: sin conexión con Core, tampoco cae a un proveedor' );
$st = $C::status( false );
check( 'http_request_failed' === ( $st['last_error']['code'] ?? '' ) && ! empty( $st['last_error']['at'] ), 'C5: queda como último error del estado · ' . json_encode( $st['last_error'] ) );

/* ---------------- C6: «Uso de IA» ---------------- */
Digitalisimo_AI_Usage_Store::$rows = array();
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $generated( 'Medido.', array( 'input_tokens' => 120, 'output_tokens' => 40, 'cached_input_tokens' => 20, 'cache_write_input_tokens' => 10 ) ) );
Digitalisimo_AI::complete( 'seo', 'Título' );
$row = Digitalisimo_AI_Usage_Store::$rows[0] ?? array();
check( 1 === count( Digitalisimo_AI_Usage_Store::$rows ) && 'seo' === $row['feature'] && 'digitalisimo' === $row['provider'] && 'seo' === $row['model'], 'C6: cada llamada a Core queda en «Uso de IA» con su función, como IA de DIGITALÍSIMO y sin el modelo del proveedor · ' . json_encode( $row ) );
check( 90 === $row['input_tokens'] && 20 === $row['cache_read_tokens'] && 10 === $row['cache_write_tokens'] && 40 === $row['output_tokens'], 'C6: con lo medido por Core (entrada sin la caché, caché leída y escrita, salida)' );
check( 0.0 === $row['cost_usd'], 'C6: sin calcular dinero (0, no «sin precio»): lo que cuesta lo dice Core en créditos' );
Digitalisimo_AI_Usage_Store::$rows = array();
$GLOBALS['http_replies'] = array( $no_credits );
Digitalisimo_AI::complete( 'content', 'x' );
check( ! empty( Digitalisimo_AI_Usage_Store::$rows[0]['is_error'] ) && 402 === Digitalisimo_AI_Usage_Store::$rows[0]['status'], 'C6: un rechazo por saldo queda como llamada fallida' );
$GLOBALS['options']['digitalisimo_ai_usage_settings'] = array( 'budget_enabled' => 1, 'budget_usd' => 0.01, 'budget_action' => 'pause' );
check( ! Digitalisimo_AI_Usage::paused() && null === Digitalisimo_AI_Usage::assistant_step( null ), 'C6: el presupuesto en dólares de «Uso de IA» no pausa la IA con el saldo de DIGITALÍSIMO (el tope es el saldo)' );
unset( $GLOBALS['options']['digitalisimo_ai_usage_settings'] );

/* ---------------- C7: el Asistente ---------------- */
$M       = 'Digitalisimo_AI_Assistant_Model';
$targets = $M::targets();
check( array( 'digitalisimo' ) === array_keys( $targets ) && 'IA de DIGITALÍSIMO' === $targets['digitalisimo']['ai_name'], 'C7: con la conexión, la IA del Asistente es la de DIGITALÍSIMO · ' . json_encode( $targets ) );
$t = $M::target();
check( ! is_wp_error( $t ) && '' === $t['key'] && '' === $t['url'], 'C7: sin clave ni URL de proveedor' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $generated( 'Resumen del sitio.' ) );
$reply = $M::chat( array( 'max_tokens' => 2000 ) + $t, array( 'fixed' => 'Instrucciones fijas', 'learned' => 'Lo aprendido' ), array( array( 'role' => 'user', 'text' => 'Resume esto' ) ), array() );
$body  = json_decode( $GLOBALS['http'][0]['args']['body'] ?? '', true );
check( is_array( $reply ) && 'Resumen del sitio.' === $reply['text'] && array() === $reply['calls'] && 1 === count( $GLOBALS['http'] ), 'C7: sin herramientas (Aprendizaje, Crear mi sitio), el Asistente responde por Core · ' . json_encode( $reply ) );
check( 'assistant' === $body['profile'] && 'system' === $body['messages'][0]['role'] && false !== strpos( $body['messages'][0]['content'], 'Lo aprendido' ) && 'Resume esto' === $body['messages'][1]['content'] && 2000 === $body['max_output_tokens'], 'C7: con el perfil del Asistente, sus instrucciones y su tope de salida · ' . json_encode( $body ) );
check( 100 === $reply['usage']['input'] && 20 === $reply['usage']['cache_read'] && 40 === $reply['usage']['output'], 'C7: con los tokens medidos para la bitácora del Asistente' );
$GLOBALS['http'] = array();
$tools = array( array( 'name' => 'editar', 'description' => 'Edita', 'schema' => array( 'type' => 'object' ) ) );
$e     = $M::chat( $t, 'S', array( array( 'role' => 'user', 'text' => 'cambia el título' ) ), $tools );
check( is_wp_error( $e ) && array() === $GLOBALS['http'] && false !== strpos( $e->get_error_message(), 'DIGITALÍSIMO' ) && ! preg_match( '/tool|herramienta|API|Core/i', $e->get_error_message() ), 'C7: con herramientas (Core aún no las ejecuta), no gasta una llamada, no cae a un proveedor y lo dice sin jerga · ' . ( is_wp_error( $e ) ? $e->get_error_message() : '' ) );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $no_credits );
$e = $M::chat( $t, 'S', array( array( 'role' => 'user', 'text' => 'hola' ) ), array() );
check( is_wp_error( $e ) && $C::NO_CREDITS_CODE === $e->get_error_code() && 'credits' === $C::tone( $e ) && 'error' === $C::tone( new WP_Error( 'x', 'y' ) ), 'C7: sin saldo, el Asistente avisa con el tono de recarga' );
$cfg = Digitalisimo_AI_Assistant::config();
check( 'https://digitalisimo.lat/paquetes-ia/' === ( $cfg['credits']['recharge'] ?? '' ) && 'available' === ( $cfg['providers'][0]['status'] ?? '' ), 'C7: la pantalla del Asistente recibe la página de recarga · ' . json_encode( $cfg['credits'] ?? null ) );
$js = file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/assets/assistant/assistant.js' );
check( false !== strpos( $js, "'credits' === m.tone" ) && false !== strpos( $js, 'Recargar saldo' ), 'C7: y pinta el botón «Recargar saldo» en el aviso de saldo' );
$assistant = file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant.php' );
check( false !== strpos( $assistant, 'Digitalisimo_AI_Credits::tone( $reply )' ), 'C7: el Asistente usa ese tono al fallar la IA' );

/* ---------------- C8: el saldo ---------------- */
delete_transient( $C::BALANCE_CACHE );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $wallets( 2500 ) );
$b = $C::balance();
check( is_array( $b ) && '2.5' === $b['credits'] && 2500 === $b['available_units'] && 1000 === $b['units_per_credit'], 'C8: el saldo es el del monedero que paga (el de la app antes que el compartido), en créditos · ' . json_encode( $b ) );
$C::balance();
check( 1 === count( $GLOBALS['http'] ), 'C8: en caché corta (abrir la página no consulta a Core cada vez)' );
check( '0' === $C::format_units( 0, 1000 ) && '1,000,000' === $C::format_units( 1000000000, 1000 ) && '0.001' === $C::format_units( 1, 1000 ) && '12.34' === $C::format_units( 1234, 100 ), 'C8: la cifra se representa con la precisión de Core, sin redondear' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $generated( 'ok' ), $wallets( 1500 ) );
Digitalisimo_AI::complete( 'content', 'x' );
check( '1.5' === $C::balance()['credits'], 'C8: tras usar la IA, el saldo se vuelve a pedir' );
ob_start();
$C::usage_page( array( array( 'feature' => 'assistant', 'calls' => 7, 'cost_usd' => 0 ), array( 'feature' => 'images', 'calls' => 2, 'cost_usd' => 0 ) ), 'Este mes' );
$html = ob_get_clean();
check( false !== strpos( $html, '1.5' ) && false !== strpos( $html, 'créditos' ) && false !== strpos( $html, 'href="https://digitalisimo.lat/paquetes-ia/"' ) && false !== strpos( $html, 'Recargar saldo' ), 'C8: «Uso de IA» muestra el saldo de Core y el botón «Recargar saldo»' );
check( false !== strpos( $html, 'Asistente IA' ) && false !== strpos( $html, '7' ) && ! preg_match( '/US\$|MX\$|token|OpenAI|Anthropic|Google|proveedor/i', $html ) && false === strpos( $html, CORE_KEY ), 'C8: y en qué se usó, sin dinero, tokens, proveedores ni la clave' );
delete_transient( $C::BALANCE_CACHE );
$GLOBALS['http_replies'] = array( $json( 500, array( 'error' => array( 'code' => 'internal', 'message' => 'boom' ) ) ) );
ob_start();
$C::usage_page( array(), 'Este mes' );
$html = ob_get_clean();
check( false !== strpos( $html, 'No pudimos consultar tu saldo' ) && false !== strpos( $html, 'Recargar saldo' ), 'C8: si Core no responde, lo dice y deja el botón' );
$admin = file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-usage-admin.php' );
check( false !== strpos( $admin, 'Digitalisimo_AI_Credits::usage_page(' ), 'C8: la página «Uso de IA» usa esa vista con la conexión' );

/* ---------------- C9: imágenes ---------------- */
$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );
$op  = function ( $status, array $extra = array() ) use ( $json ) { return $json( 'queued' === $status ? 202 : 200, $extra + array( 'id' => 'op-1', 'status' => $status, 'app_id' => APP_ID, 'capability' => 'image.generate', 'polls' => 1, 'deadline_at' => '2026-12-03T00:00:00Z', 'created_at' => '2026-12-03T00:00:00Z', 'updated_at' => '2026-12-03T00:00:00Z' ) ); };
add_filter( 'digitalisimo_ai_credits_poll', function () { return array( 'interval' => 0, 'tries' => 5 ); } );
Digitalisimo_AI_Usage_Store::$rows = array();
$GLOBALS['http'] = array();
$GLOBALS['http_replies'] = array(
	$op( 'queued' ),
	$op( 'running' ),
	$op( 'succeeded', array( 'provider' => 'fal', 'model' => 'x', 'content' => array( array( 'type' => 'file', 'modality' => 'image', 'file_id' => 'f1', 'media_type' => 'image/png', 'url' => '/api/v1/storage/files/f1/content' ) ), 'usage' => array( 'input_tokens' => 0, 'output_tokens' => 0 ) ) ),
	array( 'code' => 200, 'body' => $png, 'headers' => array( 'content-type' => 'image/png' ) ),
);
$img  = $C::image( 'Una cocina luminosa' );
$urls = array_map( function ( $r ) { return ( $r['method'] ?? 'POST' ) . ' ' . $r['url']; }, $GLOBALS['http'] );
check( is_array( $img ) && $png === $img['bytes'] && 'image/png' === $img['media_type'], 'C9: la imagen llega de Core · ' . json_encode( is_wp_error( $img ) ? $img->get_error_message() : array_keys( (array) $img ) ) );
check( array( 'POST https://core.test/api/v1/ai/operations', 'GET https://core.test/api/v1/ai/operations/op-1', 'GET https://core.test/api/v1/ai/operations/op-1', 'GET https://core.test/api/v1/storage/files/f1/content' ) === $urls, 'C9: por operación de Core (crear, consultar, descargar el archivo de Core) · ' . json_encode( $urls ) );
$body = json_decode( $GLOBALS['http'][0]['args']['body'], true );
check( 'images' === $body['profile'] && 'Una cocina luminosa' === $body['messages'][0]['content'] && ! isset( $body['model'] ) && ! isset( $body['parameters'] ), 'C9: con el perfil de imágenes que fija DIGITALÍSIMO' );
check( count( array_filter( $GLOBALS['http'], function ( $r ) { return 'ApiKey ' . CORE_KEY === ( $r['args']['headers']['Authorization'] ?? '' ) && 0 === ( $r['args']['redirection'] ?? null ); } ) ) === 4, 'C9: todas con la clave del workspace y sin redirecciones' );
check( 'images' === ( Digitalisimo_AI_Usage_Store::$rows[0]['feature'] ?? '' ) && 1 === Digitalisimo_AI_Usage_Store::$rows[0]['units'], 'C9: «Uso de IA» la cuenta como imagen' );
$GLOBALS['http'] = array();
$GLOBALS['http_replies'] = array( $op( 'queued' ), $op( 'succeeded', array( 'content' => array( array( 'type' => 'file', 'modality' => 'image', 'media_type' => 'image/png', 'url' => 'https://otro.example/f1.png' ) ) ) ) );
$e = $C::image( 'x' );
check( is_wp_error( $e ) && 2 === count( $GLOBALS['http'] ) && false === strpos( json_encode( $GLOBALS['http'] ), 'otro.example' ), 'C9: un archivo fuera de Core no se descarga (la clave no sale de Core)' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $op( 'queued' ), $op( 'failed', array( 'error' => array( 'code' => 'insufficient_credits', 'message' => 'x' ) ) ) );
$e = $C::image( 'x' );
check( is_wp_error( $e ) && $C::NO_CREDITS_CODE === $e->get_error_code(), 'C9: una operación que falla por saldo avisa de la recarga' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $no_credits );
$e = Digitalisimo_AI_Images::generate( new WP_REST_Request( array( 'prompt' => 'Una cocina' ) ) );
check( is_wp_error( $e ) && $C::NO_CREDITS_CODE === $e->get_error_code() && array( 'core.test' ) === $hosts(), 'C9: «Generar imagen» usa Core aunque el perfil de imágenes tenga su clave, y sin saldo no cae al proveedor · ' . json_encode( $hosts() ) );
$GLOBALS['users'][1]['caps'][] = 'upload_files';
ob_start();
Digitalisimo_AI_Images::page();
$html = preg_replace( '#<script.*?</script>#s', '', ob_get_clean() ); // El script sólo muestra un costo si la respuesta lo trae (con el saldo, nunca).
array_pop( $GLOBALS['users'][1]['caps'] );
check( false !== strpos( $html, 'saldo de IA de DIGITALÍSIMO' ) && ! preg_match( '/US\$|gpt-image|OpenAI|costo/i', $html ), 'C9: la pantalla de imágenes no habla de modelos ni de dólares con el saldo de DIGITALÍSIMO · ' . ( preg_match( '/.{0,60}(US\$|gpt-image|OpenAI|costo).{0,60}/i', $html, $m ) ? $m[0] : substr( $html, 0, 200 ) ) );
$images = file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-images.php' );
check( substr_count( $images, 'recharge_url' ) >= 1 && false !== strpos( $images, 'Recargar saldo' ), 'C9: la pantalla de imágenes pinta el botón «Recargar saldo»' );

/* ---------------- C10: conocimiento ---------------- */
$GLOBALS['http'] = array();
$r = Digitalisimo_AI_Knowledge::generate_embeddings();
check( false === $r['ok'] && array() === $GLOBALS['http'] && ! preg_match( '/OpenAI/i', $r['message'] ), 'C10: con la conexión no se generan embeddings con la clave de un proveedor · ' . $r['message'] );
Digitalisimo_AI_Knowledge::search( 'cocina', 4 );
check( array() === $GLOBALS['http'], 'C10: ni se consulta uno al buscar (la búsqueda local sigue)' );

/* ---------------- C11: la pantalla de IA Tools ---------------- */
$render = function ( $tab ) { $_GET['tab'] = $tab; ob_start(); Digitalisimo_AI::page(); return ob_get_clean(); };
$html   = $render( 'providers' );
check( false === strpos( $html, 'tab=providers' ) && false === strpos( $html, 'tab=profiles' ) && false === strpos( $html, 'name="providers[' ) && false === strpos( $html, 'API Key' ), 'C11: con la conexión no hay pestaña ni campos de claves de proveedor ni de perfiles (ni pidiéndolos por la URL)' );
check( false !== strpos( $html, 'saldo de IA de DIGITALÍSIMO' ), 'C11: la pantalla dice que la IA usa el saldo de DIGITALÍSIMO' );
$html = $render( 'images' );
check( false === strpos( $html, 'gpt-image' ) && false === strpos( $html, 'GPT' ) && false === strpos( $html, 'US$' ), 'C11: Imágenes sin modelos ni costos de proveedor' );
$html = $render( 'knowledge' );
check( false === strpos( $html, 'OpenAI' ) && false === strpos( $html, 'knowledge_embeddings' ), 'C11: Conocimiento sin embeddings de proveedor' );
$GLOBALS['options']['digitalisimo_ai_options']['providers']['openai']['key'] = KEY_OPENAI;
$_POST = array( 'digitalisimo_ai_save' => 1, 'ai' => array( 'chat_enabled' => '1' ), 'providers' => array( 'openai' => array( 'enabled' => '1', 'key' => 'sk-NUEVA-del-cliente-000000000000' ) ) );
$render( 'general' );
$_POST = array();
check( KEY_OPENAI === Digitalisimo_AI::get( 'providers' )['openai']['key'], 'C11: un envío con claves de proveedor no las cambia mientras el sitio usa el saldo' );
unset( $_GET['tab'] );

/* ---------------- C12: la clave nunca a la vista ---------------- */
delete_transient( $C::BALANCE_CACHE );
$GLOBALS['http_replies'] = array( $wallets() );
$visible = json_encode( array( $ability( $C::STATUS_ABILITY ), $C::status(), Digitalisimo_AI_Assistant::config(), Digitalisimo_AI_Usage_Store::$rows, get_option( $C::STATE ), get_option( Digitalisimo_AI_Assistant_Tools::LOG ) ) );
check( false === strpos( $visible, CORE_KEY ) && false === strpos( $visible, substr( CORE_KEY, 10 ) ), 'C12: la clave no sale en el estado, el MCP, la pantalla del Asistente, el registro de uso ni el último error' );
check( '[clave oculta]' === Digitalisimo_AI_Assistant_Tools::scrub( CORE_KEY ), 'C12: scrub() la borra de los textos como a las de proveedor' );
$st = $ability( $C::STATUS_ABILITY );
check( true === $st['connected'] && 'core.test' === $st['core'] && '1,234.5' === $st['balance']['credits'] && 'opcion' === $st['source'], 'C12: el estado por MCP: conectado, a qué Core, saldo y de dónde sale la conexión · ' . json_encode( $st ) );

/* ---------------- C13: desconectar ---------------- */
$out = $ability( $C::CONNECTION_ABILITY, array( 'action' => 'disconnect' ) );
check( is_array( $out ) && false === $out['connected'] && ! $C::connected() && false === get_option( $C::OPTION ), 'C13: desconectar quita la conexión' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $json( 200, array( 'choices' => array( array( 'message' => array( 'content' => 'De nuevo el proveedor.' ) ) ) ) ) );
check( 'De nuevo el proveedor.' === Digitalisimo_AI::complete( 'content', 'x' ) && array( 'api.openai.com' ) === $hosts(), 'C13: y el sitio vuelve a como estaba' );

/* ---------------- C14: constantes de wp-config y WP-CLI ---------------- */
WP_CLI::$out = array();
$GLOBALS['http_replies'] = array( $wallets() );
call_user_func( WP_CLI::$commands['digitalisimo-ia creditos'], array( 'conectar' ), array( 'url' => 'https://core.test', 'app' => APP_ID, 'clave' => CORE_KEY ) );
check( $C::connected() && 'success' === WP_CLI::$out[0][0] && false === strpos( json_encode( WP_CLI::$out ), CORE_KEY ), 'C14: WP-CLI conecta (sin repetir la clave) · ' . json_encode( WP_CLI::$out ) );
call_user_func( WP_CLI::$commands['digitalisimo-ia creditos'], array( 'desconectar' ), array() );
check( ! $C::connected(), 'C14: y desconecta' );
define( 'DIGITALISIMO_CORE_URL', 'https://core.digitalisimo.test' );
define( 'DIGITALISIMO_CORE_API_KEY', CORE_KEY );
define( 'DIGITALISIMO_CORE_APP_ID', APP_ID );
check( $C::connected() && 'wp-config' === $C::status( false )['source'], 'C14: con las constantes de wp-config, el sitio queda en modo créditos' );
$e = $ability( $C::CONNECTION_ABILITY, array( 'action' => 'disconnect' ) );
check( is_wp_error( $e ) && $C::connected() && false !== strpos( $e->get_error_message(), 'wp-config' ), 'C14: y el MCP no la cambia ni la quita' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $generated( 'ok' ) );
Digitalisimo_AI::complete( 'content', 'x' );
check( 'https://core.digitalisimo.test/api/v1/ai/generate' === $GLOBALS['http'][0]['url'], 'C14: y se usa esa URL' );

echo "IA Tools, créditos DIGITALÍSIMO: $checks comprobaciones correctas.\n";
