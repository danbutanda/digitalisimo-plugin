<?php
/**
 * IA Tools · «Créditos DIGITALÍSIMO» (D-0041: los créditos viven en Core y ninguna app lleva monedero). Con la conexión a
 * Core (URL, API key y workspace del cliente, app_id), toda la IA de IA Tools va a Core con un perfil que fija
 * DIGITALÍSIMO, nunca con claves de proveedor; IA Tools sólo muestra el saldo que devuelve Core. Sin WordPress y con
 * Core SIMULADO (wp_safe_remote_post / wp_safe_remote_get de la prueba): ninguna llamada real a Core ni a proveedores
 * (D-0060). Incluye lo que pidió la revisión crítica de ia/creditos-core (sondas probe1 y probe2).
 *
 *   C1  sin conexión, todo sigue como hoy; sin habilidad MCP de estado y nunca una de escritura;
 *   C2  la conexión sólo por WP-CLI (la clave por STDIN o variable de entorno, nunca --clave=), host de Core en lista
 *       fija, peticiones «seguras» sin redirecciones, forma JSON real de /credits/wallets, el monedero del workspace;
 *   C3  texto por POST /ai/generate con Idempotency-Key; un error de red se reintenta una vez con la misma clave;
 *   C4  sin saldo (402 insufficient_credits): «Se acabó tu saldo de IA» y la recarga con ?sitio=; los otros 402 con su
 *       mensaje; nunca cae a un proveedor;
 *   C5  otro error de Core: mensaje llano, último error, sin escribir la opción en cada llamada;
 *   C6  «Uso de IA» registra lo medido por Core como «cobrado en créditos», sin dinero; el presupuesto no pausa;
 *   C7  el Asistente por Core; sin herramientas en Core no gasta ni cae a un proveedor;
 *   C8  saldo: el monedero del workspace (exclusivo antes que compartido, nunca el de un ancestro), caché corta, error
 *       en caché; la página «Uso de IA»;
 *   C9  imágenes por operación con Idempotency-Key, cancelación al rendirse, reanudación sin generar otra, prefijo de
 *       ruta, tamaño y tipo; no cuenta como correcta si la descarga o la optimización fallan;
 *   C10 conocimiento sin embeddings de proveedor;   C11 pantallas sin claves ni perfiles de proveedor;
 *   C12 la clave nunca a la vista;   C13 tope diario del chatbot público;
 *   C14 conexión rota (borrada o con otro dominio): la IA se corta con un error claro, nunca a un proveedor; desconectar;
 *   C15 SEO no usa su cliente propio con la conexión;   C16 la habilidad de uso en créditos;
 *   C17 constantes de wp-config (incompletas: cortan) y multisitio (cada sitio con la suya); desinstalar.
 * Uso: php tests/ia-creditos.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';

/* ---------------- Lo que falta del WordPress mínimo ---------------- */
$GLOBALS['http_reply'] = array( 'code' => 599, 'body' => 'SIN RESPUESTA PREPARADA', 'headers' => array() );
function wp_remote_get( $url, $args = array() ) { $GLOBALS['http'][] = array( 'url' => $url, 'args' => $args, 'method' => 'GET' ); return ! empty( $GLOBALS['http_replies'] ) ? array_shift( $GLOBALS['http_replies'] ) : $GLOBALS['http_reply']; }
function wp_safe_remote_get( $url, $args = array() ) { $GLOBALS['http'][] = array( 'url' => $url, 'args' => $args, 'method' => 'GET', 'safe' => true ); return ! empty( $GLOBALS['http_replies'] ) ? array_shift( $GLOBALS['http_replies'] ) : $GLOBALS['http_reply']; }
function wp_safe_remote_post( $url, $args = array() ) { $GLOBALS['http'][] = array( 'url' => $url, 'args' => $args, 'method' => 'POST', 'safe' => true ); return ! empty( $GLOBALS['http_replies'] ) ? array_shift( $GLOBALS['http_replies'] ) : $GLOBALS['http_reply']; }
function wp_remote_retrieve_header( $r, $h ) { return $r['headers'][ strtolower( $h ) ] ?? ''; }
// delete_transient() ya viene en ia-assistant-agent/wp.php (la sumaron las sugerencias del Asistente).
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
function wp_clear_scheduled_hook( $h ) { return 0; }
function __( $t, $d = '' ) { return $t; }
// «Uso de IA» sin base de datos: el almacén guarda las filas en memoria (con US$ 99 gastados este mes, de antes de la conexión) y la tabla de precios no conoce ningún modelo.
final class Digitalisimo_AI_Usage_Store { public static $rows = array(); public static function insert( array $row ) { self::$rows[] = $row; return true; } public static function spend_since( $day ) { return 99.0; } public static function credit_uses( $from, $to ) { return array( array( 'feature' => 'assistant', 'calls' => 7, 'units' => 0 ), array( 'feature' => 'images', 'calls' => 2, 'units' => 2 ) ); } }
final class Digitalisimo_AI_Usage_Prices { public static function find( $model, $response_model = '' ) { return null; } public static function cost( $price, $usage ) { return null; } }
// WP-CLI de la prueba.
class WP_CLI { public static $out = array(); public static $commands = array(); public static function add_command( $n, $cb ) { self::$commands[ $n ] = $cb; } public static function success( $m ) { self::$out[] = array( 'success', $m ); } public static function line( $m ) { self::$out[] = array( 'line', $m ); } public static function error( $m ) { self::$out[] = array( 'error', $m ); throw new RuntimeException( 'wp_cli_error' ); } }
define( 'WP_CLI', true );
// Hosts de Core admitidos en la prueba (en producción, sólo core.digitalisimo.net salvo esta constante).
define( 'DIGITALISIMO_CORE_ALLOWED_HOSTS', 'core.test, plataforma.test' );

require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-credits.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', '' ) as $part ) require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-usage.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-knowledge.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-images.php';
require dirname( __DIR__ ) . '/digitalisimo-seo/includes/class-seo-ai-client.php';
require dirname( __DIR__ ) . '/digitalisimo-seo/includes/class-seo.php';

const CORE_KEY = 'dgk_live_SECRETO_del_cliente_0123456789abcdef';
const APP_ID   = 'ia-tools';
const WS_ID    = 'ws-cliente';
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
$abilities_init = function () { $GLOBALS['abilities'] = array(); do_action( 'wp_abilities_api_categories_init' ); do_action( 'wp_abilities_api_init' ); };
$abilities_init();

$json    = function ( $code, array $body ) { return array( 'code' => $code, 'body' => json_encode( $body ), 'headers' => array( 'content-type' => 'application/json' ) ); };
$balance = function ( $units ) { return array( 'units_per_credit' => 1000, 'total_units' => $units, 'available_units' => $units, 'reserved_units' => 0, 'debt_units' => 0, 'expiring_soon_units' => 0, 'next_expiration_at' => null, 'received_units' => $units, 'consumed_units' => 0 ); };
// Como responde Core: el monedero compartido de un ancestro (lo compartió con el cliente), el exclusivo del cliente (de
// la app real, con un id que no es el app_id de texto) y el compartido del cliente.
$wallets = function ( $own = 250000, $shared = 1000 ) use ( $json, $balance ) {
	return $json( 200, array( 'data' => array(
		array( 'id' => 'padre', 'app_id' => 'compartimento', 'owner' => array( 'kind' => 'workspace', 'user_id' => null, 'workspace_id' => 'ws-PADRE-agencia' ), 'scope' => 'shared', 'scope_app_id' => null, 'status' => 'active', 'balance' => $balance( 9000000 ) ),
		array( 'id' => 'propio-app', 'app_id' => 'compartimento', 'owner' => array( 'kind' => 'workspace', 'user_id' => null, 'workspace_id' => WS_ID ), 'scope' => 'app', 'scope_app_id' => '0199e2c1-aaaa-4bbb-8ccc-0123456789ab', 'status' => 'active', 'balance' => $balance( $own ) ),
		array( 'id' => 'propio-shared', 'app_id' => 'compartimento', 'owner' => array( 'kind' => 'workspace', 'user_id' => null, 'workspace_id' => WS_ID ), 'scope' => 'shared', 'scope_app_id' => null, 'status' => 'active', 'balance' => $balance( $shared ) ),
	) ) );
};
$generated = function ( $text, array $usage = array( 'input_tokens' => 120, 'output_tokens' => 40, 'cached_input_tokens' => 20 ) ) use ( $json ) {
	return $json( 200, array( 'request_id' => 'req-1', 'provider' => 'anthropic', 'model' => 'claude-haiku-5-5', 'capability' => 'chat.generate', 'content' => array( array( 'type' => 'text', 'text' => $text ) ), 'finish_reason' => 'stop', 'usage' => $usage + array( 'cost' => array( 'currency' => 'USD', 'amount_minor' => 1, 'source' => 'estimated' ) ), 'latency_ms' => 900, 'fallback_used' => false, 'attempts' => 1 ) );
};
$no_credits = $json( 402, array( 'error' => array( 'code' => 'insufficient_credits', 'message' => 'insufficient credits for ai.chat.generate', 'request_id' => 'req-402', 'provider' => 'anthropic', 'retryable' => false, 'retry_after' => null ) ) );
$provider_ok = function ( $text ) use ( $json ) { return $json( 200, array( 'choices' => array( array( 'message' => array( 'content' => $text ) ) ) ) ); };
$hosts   = function () { return array_values( array_unique( array_map( function ( $r ) { return parse_url( $r['url'], PHP_URL_HOST ); }, $GLOBALS['http'] ) ) ); };
$ability = function ( $name, $input = array() ) { $a = wp_get_ability( $name ); return $a ? $a->execute( $input ) : new WP_Error( 'missing', 'No existe ' . $name ); };
// WP-CLI: la clave por variable de entorno (o por STDIN con $stdin); devuelve WP_CLI::$out.
$cli = function ( $what, array $assoc = array(), $key = null, $stdin = null ) {
	WP_CLI::$out = array();
	putenv( null === $key ? 'DIGITALISIMO_CORE_API_KEY' : 'DIGITALISIMO_CORE_API_KEY=' . $key );
	remove_all_filters( 'digitalisimo_ai_credits_cli_stdin' );
	if ( null !== $stdin ) {
		$file = tempnam( sys_get_temp_dir(), 'stdin' );
		file_put_contents( $file, $stdin . "\n" );
		add_filter( 'digitalisimo_ai_credits_cli_stdin', function () use ( $file ) { return $file; } );
		if ( ! array_key_exists( 'clave-stdin', $assoc ) ) {
			$assoc['clave-stdin'] = true;
		}
	}
	try {
		call_user_func( WP_CLI::$commands['digitalisimo-ia creditos'], array( $what ), $assoc );
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	putenv( 'DIGITALISIMO_CORE_API_KEY' );
	return WP_CLI::$out;
};
$connect = function ( array $assoc = array(), $reply = null ) use ( $cli, $wallets ) {
	$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $reply ?: $wallets() );
	return $cli( 'conectar', $assoc + array( 'core' => 'https://core.test', 'app' => APP_ID, 'workspace' => WS_ID ), CORE_KEY );
};
// WP-CLI de verdad: las opciones globales (--url elige el sitio, --path, --user…) las consume WP-CLI y nunca llegan al
// comando; el resto se parte en argumentos y opciones como hace WP_CLI\Configurator::extract_assoc().
$wpcli = function ( array $argv, $key = null ) {
	$globals = array( 'url', 'path', 'user', 'ssh', 'http', 'skip-plugins', 'skip-themes', 'skip-packages', 'require', 'exec', 'context', 'color', 'no-color', 'debug', 'prompt', 'quiet' );
	$args    = array();
	$assoc   = array();
	foreach ( $argv as $arg ) {
		if ( preg_match( '/^--([a-z0-9-]+)(?:=(.*))?$/', $arg, $m ) ) {
			if ( ! in_array( $m[1], $globals, true ) ) {
				$assoc[ $m[1] ] = $m[2] ?? true;
			}
		} else {
			$args[] = $arg;
		}
	}
	if ( array( 'digitalisimo-ia', 'creditos' ) !== array_slice( $args, 0, 2 ) ) {
		throw new RuntimeException( 'otro comando' );
	}
	WP_CLI::$out = array();
	putenv( null === $key ? 'DIGITALISIMO_CORE_API_KEY' : 'DIGITALISIMO_CORE_API_KEY=' . $key );
	remove_all_filters( 'digitalisimo_ai_credits_cli_stdin' );
	try {
		call_user_func( WP_CLI::$commands['digitalisimo-ia creditos'], array_slice( $args, 2 ), $assoc );
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	putenv( 'DIGITALISIMO_CORE_API_KEY' );
	return WP_CLI::$out;
};
// La tabla de opciones con los contadores del chatbot: INSERT IGNORE (del arnés) e INSERT … ON DUPLICATE KEY UPDATE.
class Credits_DB extends Fake_DB {
	public $bumps = 0;
	public function query( $q ) {
		if ( is_array( $q ) && false !== strpos( $q[0], 'ON DUPLICATE KEY UPDATE option_value = option_value + 1' ) ) {
			$this->bumps++;
			$this->rows[ $q[1][0] ] = (string) ( (int) ( $this->rows[ $q[1][0] ] ?? 0 ) + 1 );
			return 1;
		}
		return parent::query( $q );
	}
}
$GLOBALS['wpdb'] = new Credits_DB();
$failed = function ( array $out ) { return (bool) array_filter( $out, function ( $o ) { return 'error' === $o[0]; } ); };

/* ---------------- C1: sin conexión, como hoy ---------------- */
check( ! $C::connected(), 'C1: sin conexión configurada, el sitio no está en modo créditos' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $provider_ok( 'Texto del proveedor.' ) );
check( 'Texto del proveedor.' === Digitalisimo_AI::complete( 'content', 'Escribe una frase.' ) && array( 'api.openai.com' ) === $hosts(), 'C1: sin conexión, el texto sigue saliendo del proveedor configurado en Proveedores' );
check( 'anthropic' === ( $t = Digitalisimo_AI_Assistant_Model::target() )['provider'] && KEY_ANTHROPIC === $t['key'], 'C1: y el Asistente sigue con su IA de siempre' );
check( null === wp_get_ability( $C::STATUS_ABILITY ), 'C1: sin conexión no se registra la habilidad de estado' );
check( ! defined( 'Digitalisimo_AI_Credits::CONNECTION_ABILITY' ) && null === wp_get_ability( 'digitalisimo-ia/credits-connection' ) && ! method_exists( $C, 'ability_connection' ), 'C1: no existe una habilidad MCP/REST para poner o quitar la conexión' );

/* ---------------- C2: la conexión, sólo por WP-CLI ---------------- */
$GLOBALS['http'] = array();
$out = $cli( 'conectar', array( 'core' => 'https://core.test', 'app' => APP_ID, 'workspace' => WS_ID, 'clave' => CORE_KEY ) );
check( $failed( $out ) && ! $C::connected() && array() === $GLOBALS['http'] && false === strpos( json_encode( $out ), CORE_KEY ), 'C2: --clave= se rechaza (queda en el historial y en ps), sin tocar la red · ' . json_encode( $out ) );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $wallets() );
$out = $cli( 'conectar', array( 'url' => 'https://core.test', 'app' => APP_ID, 'workspace' => WS_ID ), CORE_KEY );
check( $failed( $out ) && ! $C::connected() && array() === $GLOBALS['http'] && false !== strpos( json_encode( $out, JSON_UNESCAPED_UNICODE ), '--core' ), 'C2: --url no se lee como Core (es la opción global de WP-CLI que elige el sitio): sin --core no se conecta' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $wallets() );
$out = $wpcli( array( '--url=sitio.test', 'digitalisimo-ia', 'creditos', 'conectar', '--core=https://core.test', '--app=' . APP_ID, '--workspace=' . WS_ID ), CORE_KEY );
check( ! $failed( $out ) && $C::ready() && 'https://core.test/api/v1/credits/wallets' === ( $GLOBALS['http'][0]['url'] ?? '' ), 'C2: con la línea real (wp --url=<sitio> … conectar --core=<Core>) conecta con Core · ' . json_encode( $out ) );
$wpcli( array( '--url=sitio.test', 'digitalisimo-ia', 'creditos', 'desconectar' ) );
check( ! $C::connected(), 'C2: y desconecta igual' );
$src = file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-credits.php' ) . file_get_contents( dirname( __DIR__ ) . '/docs/IA_USAGE.md' );
check( false !== strpos( $src, '[--core=<url>]' ) && ! preg_match( '/conectar --url=|\[--url=<url>\]/', $src ), 'C2: la ayuda del comando y la documentación dicen --core' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $wallets() );
$out = $cli( 'conectar', array( 'core' => 'https://core.test', 'app' => APP_ID, 'workspace' => WS_ID ), 'CLAVE_DEL_ENTORNO_0123456789', 'CLAVE_POR_STDIN_0123456789abc' );
check( $failed( $out ) && ! $C::connected() && array() === $GLOBALS['http'], 'C2: si llegan una clave por STDIN y otra en la variable, no se adivina: falla y no conecta · ' . json_encode( $out, JSON_UNESCAPED_UNICODE ) );
foreach ( array( 'http://core.test', 'https://evil.example', 'https://127.0.0.1:8443/algo', 'https://10.0.0.7:9443', 'https://169.254.169.254/latest', 'https://localhost', 'https://core.test@evil.example', 'https://evil.example/#@core.test', 'https://core.test/api/v1?x=1', 'https://[::1]:8443/', 'https://core.test\\@evil.example/', 'https://core.test/a b', 'https://core.test.evil.example', 'https://core.test:8443', 'https://core.test/x/../api/v1' ) as $bad_url ) {
	$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $wallets() );
	$out = $cli( 'conectar', array( 'core' => $bad_url, 'app' => APP_ID, 'workspace' => WS_ID ), CORE_KEY );
	check( $failed( $out ) && ! $C::connected() && array() === $GLOBALS['http'], 'C2: un Core fuera de la lista fija no se conecta ni se le pide nada · ' . $bad_url );
}
$out = $connect( array(), array( 'code' => 200, 'body' => '<html>hola</html>', 'headers' => array( 'content-type' => 'text/html' ) ) );
check( $failed( $out ) && ! $C::connected() && false === get_option( $C::OPTION ), 'C2: un 200 que no es la lista de monederos de Core no conecta' );
$out = $connect( array(), $json( 200, array( 'data' => array( array( 'id' => 'x' ) ) ) ) );
check( $failed( $out ) && ! $C::connected(), 'C2: ni una lista sin la forma de un monedero' );
$out = $connect( array(), $json( 401, array( 'error' => array( 'code' => 'unauthenticated', 'message' => 'invalid api key' ) ) ) );
check( $failed( $out ) && ! $C::connected() && false === get_option( $C::OPTION ) && false === strpos( json_encode( $out ), CORE_KEY ), 'C2: si Core no acepta la clave, no se guarda y el error no la repite' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $wallets() );
$out = $cli( 'conectar', array( 'core' => 'https://core.test', 'app' => APP_ID, 'workspace' => WS_ID ) );
check( $failed( $out ) && ! $C::connected() && array() === $GLOBALS['http'], 'C2: sin clave (ni variable ni STDIN) no se conecta' );
$out = $connect( array( 'core' => 'https://core.test/api/v1/' ) );
check( ! $failed( $out ) && $C::connected() && $C::ready(), 'C2: con la clave en la variable de entorno, la conexión queda puesta · ' . json_encode( $out ) );
$sent = $GLOBALS['http'][0] ?? array();
check( ! empty( $sent['safe'] ) && true === ( $sent['args']['reject_unsafe_urls'] ?? null ) && 0 === ( $sent['args']['redirection'] ?? null ), 'C2: con wp_safe_remote_get, reject_unsafe_urls y sin redirecciones' );
check( 'https://core.test/api/v1/credits/wallets' === $sent['url'] && 'ApiKey ' . CORE_KEY === $sent['args']['headers']['Authorization'] && APP_ID === $sent['args']['headers']['X-App-Id'] && WS_ID === $sent['args']['headers']['X-Workspace-Id'], 'C2: GET /credits/wallets con la API key, el app_id y el workspace (Core rechaza una clave de otro workspace)' );
check( false === strpos( json_encode( WP_CLI::$out ), CORE_KEY ) && false === ( $GLOBALS['autoload'][ $C::OPTION ] ?? null ), 'C2: WP-CLI no repite la clave y la opción va sin autoload' );
$GLOBALS['http_replies'] = array( $wallets() );
$out = $cli( 'conectar', array( 'core' => 'https://core.test', 'app' => APP_ID, 'workspace' => WS_ID ), null, CORE_KEY );
check( ! $failed( $out ) && $C::ready(), 'C2: también con la clave por STDIN' );
$cli( 'desconectar' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $wallets() );
$out = $cli( 'conectar', array( 'core' => 'https://core.test', 'app' => APP_ID, 'workspace' => WS_ID, 'clave-stdin' => false ), null, 'ORDEN_DE_UN_WHILE_READ_0123456789' );
check( $failed( $out ) && ! $C::connected() && array() === $GLOBALS['http'], 'C2: sin --clave-stdin no se lee STDIN (un script con la entrada ocupada no entrega como clave lo que no lo es)' );
$GLOBALS['http_replies'] = array( $wallets() );
$out = $cli( 'conectar', array( 'core' => 'https://core.test', 'app' => APP_ID, 'workspace' => WS_ID ), null, CORE_KEY );
check( ! $failed( $out ) && $C::ready(), 'C2: y con --clave-stdin vuelve a conectar' );
$abilities_init();
$def = wp_get_ability( $C::STATUS_ABILITY );
check( $def && true === ( $def->get_meta()['annotations']['readonly'] ?? null ) && in_array( $C::STATUS_ABILITY, apply_filters( 'elementor/mcp/server/tools', array() ), true ), 'C2: con la conexión, la habilidad de estado (sólo lectura) se registra y va en el MCP' );
check( in_array( $C::STATUS_ABILITY, Digitalisimo_AI_Assistant_Tools::ASSISTANT_SKIP, true ), 'C2: y queda fuera del catálogo del Asistente IA del sitio' );
$GLOBALS['user'] = 2;
check( ! is_array( $ability( $C::STATUS_ABILITY ) ), 'C2: quien no administra el sitio no ve el estado' );
$GLOBALS['user'] = 1;

/* ---------------- C3: el texto por Core ---------------- */
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $generated( '  Texto desde Core.  ' ) );
$answer = Digitalisimo_AI::complete( 'content', 'Escribe una frase.', 'CONTEXTO-DEL-SITIO' );
$sent   = $GLOBALS['http'][0] ?? array();
$body   = json_decode( (string) ( $sent['args']['body'] ?? '' ), true );
check( 'Texto desde Core.' === $answer && 1 === count( $GLOBALS['http'] ), 'C3: complete() responde con el texto de Core, en una sola llamada' );
check( 'https://core.test/api/v1/ai/generate' === $sent['url'] && ! empty( $sent['safe'] ) && true === $sent['args']['reject_unsafe_urls'] && 'ApiKey ' . CORE_KEY === $sent['args']['headers']['Authorization'] && WS_ID === $sent['args']['headers']['X-Workspace-Id'] && 0 === $sent['args']['redirection'], 'C3: POST /ai/generate seguro, con la API key y el workspace, sin redirecciones' );
check( preg_match( '/^[A-Za-z0-9-]{16,}$/', (string) ( $sent['args']['headers']['Idempotency-Key'] ?? '' ) ), 'C3: con Idempotency-Key' );
check( APP_ID === $body['app_id'] && 'content' === $body['profile'] && ! isset( $body['model'] ) && ! isset( $body['capability'] ) && ! isset( $body['provider'] ), 'C3: pide el perfil que fija DIGITALÍSIMO, nunca un modelo ni un proveedor' );
check( 'system' === $body['messages'][0]['role'] && false !== strpos( $body['messages'][0]['content'], 'CONTEXTO-DEL-SITIO' ) && 'Escribe una frase.' === $body['messages'][1]['content'], 'C3: con las instrucciones y el contexto del sitio' );
check( false === strpos( json_encode( $GLOBALS['http'] ), KEY_OPENAI ) && false === strpos( json_encode( $GLOBALS['http'] ), KEY_ANTHROPIC ), 'C3: ninguna clave de proveedor sale del sitio' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( new WP_Error( 'http_request_failed', 'cURL error 7: Failed to connect to core.test port 443 after 3 ms: Connection refused' ), $generated( 'Al segundo intento.' ) );
$answer = Digitalisimo_AI::complete( 'content', 'hola' );
check( 'Al segundo intento.' === $answer && 2 === count( $GLOBALS['http'] ) && $GLOBALS['http'][0]['args']['headers']['Idempotency-Key'] === $GLOBALS['http'][1]['args']['headers']['Idempotency-Key'], 'C3: un error de red se reintenta una sola vez con la misma Idempotency-Key (Core no cobra dos veces)' );
$refused = new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host: core.test' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $refused, $refused, $generated( 'no' ) );
$e = Digitalisimo_AI::complete( 'content', 'hola' );
check( is_wp_error( $e ) && 2 === count( $GLOBALS['http'] ), 'C3: y no más de una vez' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 60001 milliseconds with 0 bytes received' ), $generated( 'no' ) );
$e = Digitalisimo_AI::complete( 'content', 'hola' );
check( is_wp_error( $e ) && 1 === count( $GLOBALS['http'] ), 'C3: un tiempo agotado leyendo la respuesta no se reintenta (pudo llegar a Core)' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $json( 409, array( 'error' => array( 'code' => 'idempotency_conflict', 'message' => 'in progress' ) ) ), $generated( 'no' ) );
$e = Digitalisimo_AI::complete( 'content', 'hola' );
check( is_wp_error( $e ) && 1 === count( $GLOBALS['http'] ), 'C3: ni un 409 «en curso»' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $generated( 'Otro.' ), $generated( 'Otro.' ) );
Digitalisimo_AI::complete( 'chatbot', 'Hola' ); Digitalisimo_AI::complete( 'chatbot', 'Hola' );
check( 'chatbot' === json_decode( $GLOBALS['http'][0]['args']['body'], true )['profile'] && $GLOBALS['http'][0]['args']['headers']['Idempotency-Key'] !== $GLOBALS['http'][1]['args']['headers']['Idempotency-Key'], 'C3: cada perfil pide su perfil de Core, y cada llamada su propia clave' );

/* ---------------- C4: sin saldo y los otros 402 ---------------- */
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $no_credits, $generated( 'no debería llegar' ) );
$e = Digitalisimo_AI::complete( 'content', 'Escribe una frase.' );
check( is_wp_error( $e ) && $C::NO_CREDITS_CODE === $e->get_error_code() && 0 === strpos( $e->get_error_message(), 'Se acabó tu saldo de IA' ) && 402 === ( $e->get_error_data()['status'] ?? 0 ), 'C4: sin saldo, «Se acabó tu saldo de IA» (402)' );
check( $C::DEFAULT_RECHARGE . '?sitio=sitio.test' === ( $e->get_error_data()['recharge_url'] ?? '' ), 'C4: la recarga lleva el dominio del sitio (?sitio=) para cargar el saldo al sitio correcto · ' . ( $e->get_error_data()['recharge_url'] ?? '' ) );
check( 1 === count( $GLOBALS['http'] ) && array( 'core.test' ) === $hosts() && ! preg_match( '/token|proveedor|anthropic|openai|402|insufficient/i', $e->get_error_message() ), 'C4: una sola llamada, nunca un proveedor, sin jerga' );
foreach ( array( 'quota_exceeded' => array( 'digitalisimo_ai_quota', 'límite' ), 'entitlement_required' => array( 'digitalisimo_ai_entitlement', 'plan' ) ) as $code => $want ) {
	$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $json( 402, array( 'error' => array( 'code' => $code, 'message' => 'x' ) ) ) );
	$e = Digitalisimo_AI::complete( 'content', 'hola' );
	check( is_wp_error( $e ) && $want[0] === $e->get_error_code() && false !== strpos( $e->get_error_message(), $want[1] ) && false === strpos( $e->get_error_message(), 'saldo' ) && empty( $e->get_error_data()['recharge_url'] ) && array( 'core.test' ) === $hosts(), 'C4: un 402 por ' . $code . ' tiene su propio mensaje, sin recarga ni proveedor · ' . ( is_wp_error( $e ) ? $e->get_error_message() : '' ) );
}
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $no_credits );
$r = Digitalisimo_AI::chat( new WP_REST_Request( array( 'message' => 'hola' ) ) );
check( is_wp_error( $r ) && 1 === count( $GLOBALS['http'] ) && false === strpos( $r->get_error_message(), 'saldo' ), 'C4: al visitante del chatbot no se le habla del saldo del dueño' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $no_credits );
$r = Digitalisimo_AI::complete_api( new WP_REST_Request( array( 'profile' => 'seo', 'prompt' => 'Mejora el título' ) ) );
check( is_wp_error( $r ) && $C::NO_CREDITS_CODE === $r->get_error_code(), 'C4: el metabox editorial recibe el aviso con la recarga' );
$src = file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php' );
check( false !== strpos( $src, 'recharge_url' ) && false !== strpos( $src, 'Recargar saldo' ), 'C4: y el metabox pinta el botón «Recargar saldo»' );
define( 'DIGITALISIMO_AI_RECHARGE_URL', 'https://digitalisimo.lat/paquetes-ia/?utm=ia&x=1#comprar' );
check( 'https://digitalisimo.lat/paquetes-ia/?utm=ia&x=1&sitio=sitio.test#comprar' === $C::recharge_url(), 'C4: una página de recarga con parámetros conserva los suyos y suma sitio · ' . $C::recharge_url() );

/* ---------------- C5: otro error de Core ---------------- */
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $json( 503, array( 'error' => array( 'code' => 'provider_unavailable', 'message' => 'anthropic is overloaded', 'request_id' => 'req-503', 'provider' => 'anthropic' ) ) ) );
$e = Digitalisimo_AI::complete( 'content', 'Escribe una frase.' );
check( is_wp_error( $e ) && 1 === count( $GLOBALS['http'] ) && ! preg_match( '/anthropic|openai|provider|token/i', $e->get_error_message() ), 'C5: otro error de Core da un mensaje llano, sin proveedores y sin caer a uno' );
$st = $C::status( false );
check( 'provider_unavailable' === ( $st['last_error']['code'] ?? '' ) && ! empty( $st['last_error']['at'] ), 'C5: queda como último error del estado' );
$GLOBALS['options'][ $C::STATE ]['last_error']['at'] = 'MARCA';
$GLOBALS['http_replies'] = array( $json( 503, array( 'error' => array( 'code' => 'provider_unavailable' ) ) ), $generated( 'ok' ) );
Digitalisimo_AI::complete( 'content', 'x' ); Digitalisimo_AI::complete( 'content', 'x' );
check( 'MARCA' === ( $GLOBALS['options'][ $C::STATE ]['last_error']['at'] ?? '' ), 'C5: el mismo error y un éxito dentro de 5 minutos no reescriben la opción en cada llamada' );

/* ---------------- C6: «Uso de IA» ---------------- */
Digitalisimo_AI_Usage_Store::$rows = array();
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $generated( 'Medido.', array( 'input_tokens' => 120, 'output_tokens' => 40, 'cached_input_tokens' => 20, 'cache_write_input_tokens' => 10 ) ) );
Digitalisimo_AI::complete( 'seo', 'Título' );
$row = Digitalisimo_AI_Usage_Store::$rows[0] ?? array();
check( 1 === count( Digitalisimo_AI_Usage_Store::$rows ) && 'seo' === $row['feature'] && 'digitalisimo' === $row['provider'] && 'seo' === $row['model'], 'C6: cada llamada a Core queda en «Uso de IA» con su función, como IA de DIGITALÍSIMO' );
check( 90 === $row['input_tokens'] && 20 === $row['cache_read_tokens'] && 10 === $row['cache_write_tokens'] && 40 === $row['output_tokens'], 'C6: con lo medido por Core' );
check( null === $row['cost_usd'] && 'credits' === ( $row['billing'] ?? '' ), 'C6: marcada «cobrada en créditos», sin guardar dinero (ni siquiera 0)' );
$GLOBALS['options']['digitalisimo_ai_usage_settings'] = array( 'budget_enabled' => 1, 'budget_usd' => 0.01, 'budget_action' => 'pause' );
check( ! Digitalisimo_AI_Usage::paused() && null === Digitalisimo_AI_Usage::assistant_step( null ), 'C6: el presupuesto en dólares no pausa la IA con el saldo de DIGITALÍSIMO' );
unset( $GLOBALS['options']['digitalisimo_ai_usage_settings'] );

/* ---------------- C7: el Asistente ---------------- */
$M       = 'Digitalisimo_AI_Assistant_Model';
$targets = $M::targets();
check( array( 'digitalisimo' ) === array_keys( $targets ) && 'IA de DIGITALÍSIMO' === $targets['digitalisimo']['ai_name'], 'C7: la IA del Asistente es la de DIGITALÍSIMO' );
$t = $M::target();
check( ! is_wp_error( $t ) && '' === $t['key'] && '' === $t['url'], 'C7: sin clave ni URL de proveedor' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $generated( 'Resumen del sitio.' ) );
$reply = $M::chat( array( 'max_tokens' => 2000 ) + $t, array( 'fixed' => 'Instrucciones fijas', 'learned' => 'Lo aprendido' ), array( array( 'role' => 'user', 'text' => 'Resume esto' ) ), array() );
$body  = json_decode( $GLOBALS['http'][0]['args']['body'] ?? '', true );
check( is_array( $reply ) && 'Resumen del sitio.' === $reply['text'] && 'assistant' === $body['profile'] && 2000 === $body['max_output_tokens'] && 100 === $reply['usage']['input'], 'C7: sin herramientas, el Asistente responde por Core' );
$GLOBALS['http'] = array();
$e = $M::chat( $t, 'S', array( array( 'role' => 'user', 'text' => 'cambia el título' ) ), array( array( 'name' => 'editar', 'description' => 'Edita', 'schema' => array( 'type' => 'object' ) ) ) );
check( is_wp_error( $e ) && array() === $GLOBALS['http'] && ! preg_match( '/tool|herramienta|API|Core/i', $e->get_error_message() ), 'C7: con herramientas (Core aún no las ejecuta), no gasta ni cae a un proveedor' );
$GLOBALS['http_replies'] = array( $no_credits );
$e = $M::chat( $t, 'S', array( array( 'role' => 'user', 'text' => 'hola' ) ), array() );
check( 'credits' === $C::tone( $e ) && 'error' === $C::tone( new WP_Error( 'x', 'y' ) ), 'C7: sin saldo, el Asistente avisa con el tono de recarga' );
$cfg = Digitalisimo_AI_Assistant::config();
check( 0 === strpos( (string) ( $cfg['credits']['recharge'] ?? '' ), 'https://digitalisimo.lat/paquetes-ia/' ) && false !== strpos( $cfg['credits']['recharge'], 'sitio=sitio.test' ), 'C7: la pantalla del Asistente recibe la página de recarga' );
$js = file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/assets/assistant/assistant.js' );
check( false !== strpos( $js, "'credits' === m.tone" ) && false !== strpos( $js, 'Recargar saldo' ), 'C7: y pinta el botón «Recargar saldo»' );

/* ---------------- C8: el saldo ---------------- */
delete_transient( $C::BALANCE_CACHE );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $wallets( 250000, 1000 ) );
$b = $C::balance();
check( is_array( $b ) && '250' === $b['credits'] && 250000 === $b['available_units'], 'C8: el saldo es el monedero exclusivo del workspace de la clave (no el de 9,000 de un ancestro) · ' . json_encode( $b ) );
$C::balance();
check( 1 === count( $GLOBALS['http'] ), 'C8: en caché corta' );
delete_transient( $C::BALANCE_CACHE );
$GLOBALS['http_replies'] = array( $json( 200, array( 'data' => array( json_decode( $wallets()['body'], true )['data'][0], json_decode( $wallets()['body'], true )['data'][2] ) ) ) );
check( '1' === $C::balance()['credits'], 'C8: sin exclusivo, el compartido propio; el del ancestro nunca' );
delete_transient( $C::BALANCE_CACHE );
$GLOBALS['http_replies'] = array( $json( 200, array( 'data' => array( json_decode( $wallets()['body'], true )['data'][0] ) ) ) );
check( '0' === $C::balance()['credits'], 'C8: sólo el del ancestro: saldo 0' );
check( '0' === $C::format_units( 0, 1000 ) && '1,000,000' === $C::format_units( 1000000000, 1000 ) && '0.001' === $C::format_units( 1, 1000 ) && '12.34' === $C::format_units( 1234, 100 ), 'C8: la cifra con la precisión de Core, sin redondear' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $generated( 'ok' ), $wallets( 1500 ) );
Digitalisimo_AI::complete( 'content', 'x' );
check( '1.5' === $C::balance()['credits'], 'C8: tras usar la IA, el saldo se vuelve a pedir' );
ob_start();
$C::usage_page( Digitalisimo_AI_Usage_Store::credit_uses( '2026-12-01', '2026-12-03' ), 'Este mes' );
$html = ob_get_clean();
check( false !== strpos( $html, '1.5' ) && false !== strpos( $html, 'href="https://digitalisimo.lat/paquetes-ia/?utm=ia&amp;x=1&amp;sitio=sitio.test#comprar"' ) && false !== strpos( $html, 'Recargar saldo' ), 'C8: «Uso de IA» muestra el saldo y «Recargar saldo»' );
check( false !== strpos( $html, 'Asistente IA' ) && ! preg_match( '/US\$|MX\$|token|OpenAI|Anthropic|proveedor/i', $html ) && false === strpos( $html, CORE_KEY ), 'C8: y en qué se usó, sin dinero, tokens ni proveedores' );
delete_transient( $C::BALANCE_CACHE );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $json( 500, array( 'error' => array( 'code' => 'internal' ) ) ), $wallets() );
ob_start(); $C::usage_page( array(), 'Este mes' ); $html = ob_get_clean();
ob_start(); $C::usage_page( array(), 'Este mes' ); ob_end_clean();
check( false !== strpos( $html, 'No pudimos consultar tu saldo' ) && 1 === count( $GLOBALS['http'] ) && ( $GLOBALS['http'][0]['args']['timeout'] ?? 99 ) <= 10, 'C8: si Core no responde, lo dice, y el error queda unos minutos en caché (la página no espera en cada carga)' );
delete_transient( $C::BALANCE_CACHE );
$admin = file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-usage-admin.php' );
check( false !== strpos( $admin, 'Digitalisimo_AI_Credits::usage_page(' ) && false !== strpos( $admin, 'credit_uses(' ), 'C8: la página «Uso de IA» usa esa vista y los usos cobrados en créditos' );

/* ---------------- C9: imágenes ---------------- */
$png  = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );
$op   = function ( $status, array $extra = array(), $id = 'op-1' ) use ( $json ) { return $json( 'queued' === $status ? 202 : 200, $extra + array( 'id' => $id, 'status' => $status, 'app_id' => APP_ID, 'capability' => 'image.generate', 'polls' => 1, 'deadline_at' => '2026-12-03T00:00:00Z', 'created_at' => '2026-12-03T00:00:00Z', 'updated_at' => '2026-12-03T00:00:00Z' ) ); };
$file = function ( $url = '/api/v1/storage/files/f1/content' ) { return array( 'content' => array( array( 'type' => 'file', 'modality' => 'image', 'file_id' => 'f1', 'media_type' => 'image/png', 'url' => $url ) ), 'usage' => array( 'input_tokens' => 0, 'output_tokens' => 0 ) ); };
$img_ok = array( 'code' => 200, 'body' => $png, 'headers' => array( 'content-type' => 'image/png' ) );
$calls  = function () { return array_map( function ( $r ) { return ( $r['method'] ?? 'POST' ) . ' ' . $r['url']; }, $GLOBALS['http'] ); };
add_filter( 'digitalisimo_ai_credits_poll', function () { return array( 'interval' => 0, 'tries' => 3, 'deadline' => 90 ); } );
Digitalisimo_AI_Usage_Store::$rows = array();
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $op( 'queued' ), $op( 'running' ), $op( 'succeeded', $file() ), $img_ok );
$img = $C::image( 'Una cocina luminosa', 'prueba-img' );
check( is_array( $img ) && $png === $img['bytes'] && 'image/png' === $img['media_type'], 'C9: la imagen llega de Core' );
check( array( 'POST https://core.test/api/v1/ai/operations', 'GET https://core.test/api/v1/ai/operations/op-1', 'GET https://core.test/api/v1/ai/operations/op-1', 'GET https://core.test/api/v1/storage/files/f1/content' ) === $calls(), 'C9: crear, consultar y descargar de Core · ' . json_encode( $calls() ) );
check( preg_match( '/^[A-Za-z0-9-]{16,}$/', (string) ( $GLOBALS['http'][0]['args']['headers']['Idempotency-Key'] ?? '' ) ) && 4 === count( array_filter( $GLOBALS['http'], function ( $r ) { return ! empty( $r['safe'] ) && 0 === $r['args']['redirection'] && 'ApiKey ' . CORE_KEY === $r['args']['headers']['Authorization']; } ) ), 'C9: la operación con Idempotency-Key; todo seguro, con la clave y sin redirecciones' );
check( count( array_filter( array_slice( $GLOBALS['http'], 1, 2 ), function ( $r ) { return $r['args']['timeout'] <= 10; } ) ) === 2, 'C9: las consultas con tiempo de espera corto' );
check( array() === Digitalisimo_AI_Usage_Store::$rows, 'C9: no cuenta como imagen hecha hasta que el sitio la guarda' );
$key = $C::resume_key( 'prueba-img', 'Una cocina luminosa' );
check( $key === $img['resume'] && $key !== 'prueba-img' && is_array( get_transient( $key ) ), 'C9: la operación se recuerda con la clave de la persona y el artículo más el hash de lo pedido' );
$C::image_done( 'prueba-img', true, $img );
check( 1 === count( Digitalisimo_AI_Usage_Store::$rows ) && 'images' === Digitalisimo_AI_Usage_Store::$rows[0]['feature'] && 1 === Digitalisimo_AI_Usage_Store::$rows[0]['units'] && empty( Digitalisimo_AI_Usage_Store::$rows[0]['is_error'] ) && false === get_transient( $key ), 'C9: al guardarla, «Uso de IA» la cuenta como imagen y se olvida la operación' );
// La descarga falla por algo pasajero: la operación (cobrada) se recuerda y el siguiente intento con lo mismo sólo descarga.
Digitalisimo_AI_Usage_Store::$rows = array();
$gato = $C::resume_key( 'prueba-img', 'un gato' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $op( 'succeeded', $file(), 'op-10' ), array( 'code' => 503, 'body' => '', 'headers' => array() ) );
$e = $C::image( 'un gato', 'prueba-img' );
check( is_wp_error( $e ) && 1 === count( Digitalisimo_AI_Usage_Store::$rows ) && ! empty( Digitalisimo_AI_Usage_Store::$rows[0]['is_error'] ) && 0 === Digitalisimo_AI_Usage_Store::$rows[0]['units'] && is_array( get_transient( $gato ) ), 'C9: si la descarga falla (503), no queda como imagen hecha y se recuerda' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $op( 'succeeded', $file( '/api/v1/storage/files/perro/content' ), 'op-11' ), $img_ok );
$img = $C::image( 'un perro', 'prueba-img' );
check( is_array( $img ) && array( 'POST https://core.test/api/v1/ai/operations', 'GET https://core.test/api/v1/storage/files/perro/content' ) === $calls(), 'C9: otro prompt en el mismo artículo genera la suya: nunca recibe la imagen de otro · ' . json_encode( $calls() ) );
$C::image_done( 'prueba-img', true, $img );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $img_ok );
$img = $C::image( 'un gato', 'prueba-img' );
check( is_array( $img ) && array( 'GET https://core.test/api/v1/storage/files/f1/content' ) === $calls(), 'C9: el mismo prompt retoma la descarga sin generar otra imagen · ' . json_encode( $calls() ) );
$C::image_done( 'prueba-img', false, $img );
check( ! empty( end( Digitalisimo_AI_Usage_Store::$rows )['is_error'] ) && false === get_transient( $gato ), 'C9: si guardarla u optimizarla falla, no cuenta y la operación se olvida (retomarla daría el mismo fallo)' );
// Lo que no se arregla reintentando se olvida, con un error claro.
foreach ( array( '404' => array( 'code' => 404, 'body' => '', 'headers' => array() ), '410' => array( 'code' => 410, 'body' => '', 'headers' => array() ), 'GIF' => array( 'code' => 200, 'body' => 'GIF89a....', 'headers' => array( 'content-type' => 'image/gif' ) ), 'grande' => array( 'code' => 200, 'body' => $png . str_repeat( 'x', $C::MAX_IMAGE_BYTES ), 'headers' => array( 'content-type' => 'image/png' ) ) ) as $name => $reply ) {
	$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $op( 'succeeded', $file() ), $reply );
	$e = $C::image( 'fallo ' . $name, 'prueba-img' );
	check( is_wp_error( $e ) && $C::IMAGE_LOST === $e->get_error_message() && false === get_transient( $C::resume_key( 'prueba-img', 'fallo ' . $name ) ), 'C9: una descarga ' . $name . ' olvida la operación y dice que se vuelva a generar' );
}
set_transient( $C::resume_key( 'prueba-img', 'vieja' ), array( 'op' => 'op-vieja' ) );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $json( 404, array( 'error' => array( 'code' => 'not_found' ) ) ) );
$e = $C::image( 'vieja', 'prueba-img' );
check( is_wp_error( $e ) && 1 === count( $GLOBALS['http'] ) && false === get_transient( $C::resume_key( 'prueba-img', 'vieja' ) ), 'C9: una operación que Core ya no conoce (404) se olvida sin insistir' );
// Rendirse en la espera: se cancela la operación.
$espera = $C::resume_key( 'prueba-img', 'una cocina' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $op( 'queued', array(), 'op-9' ), $op( 'running', array(), 'op-9' ), $op( 'running', array(), 'op-9' ), $op( 'running', array(), 'op-9' ), $op( 'cancelled', array(), 'op-9' ) );
$e = $C::image( 'una cocina', 'prueba-img' );
$seen = $calls();
check( is_wp_error( $e ) && 'POST https://core.test/api/v1/ai/operations/op-9/cancel' === end( $seen ) && false === get_transient( $espera ), 'C9: al rendirse en la espera, cancela la operación en Core · ' . json_encode( $seen ) );
$cut = new WP_Error( 'http_request_failed', 'cURL error 7: Failed to connect' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $op( 'queued', array(), 'op-9b' ), $op( 'running', array(), 'op-9b' ), $op( 'running', array(), 'op-9b' ), $op( 'running', array(), 'op-9b' ), $cut, $cut );
$e = $C::image( 'una cocina', 'prueba-img' );
check( is_wp_error( $e ) && 'op-9b' === ( get_transient( $espera )['op'] ?? '' ), 'C9: si cancelar falla por red, la operación se guarda' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $op( 'succeeded', $file(), 'op-9b' ), $img_ok );
$img = $C::image( 'una cocina', 'prueba-img' );
check( is_array( $img ) && array( 'GET https://core.test/api/v1/ai/operations/op-9b', 'GET https://core.test/api/v1/storage/files/f1/content' ) === $calls(), 'C9: y el siguiente intento la recoge en vez de generar otra · ' . json_encode( $calls() ) );
$C::image_done( 'prueba-img', true, $img );
$src = file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-credits.php' );
check( preg_match( "/'deadline'\s*=>\s*(\d+)/", $src, $m ) && (int) $m[1] <= 120, 'C9: la espera de fábrica no pasa de unos 2 minutos' );
// Archivos fuera de Core, demasiado grandes o que no son imagen.
foreach ( array( 'https://core.test.evil.example/f', 'https://core.test@evil.example/f', '//evil.example/f', '/\\evil.example/f', 'https://core.test:8443/f', 'https://otro.example/f1.png', '/api/v1/../../x', '/otra/ruta/f1' ) as $fu ) {
	$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $op( 'succeeded', $file( $fu ) ), $img_ok );
	$e = $C::image( 'x', '' );
	check( is_wp_error( $e ) && 1 === count( $GLOBALS['http'] ), 'C9: un archivo fuera de Core no se descarga · ' . $fu );
}
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $op( 'succeeded', $file() ), array( 'code' => 200, 'body' => '<?php echo 1;', 'headers' => array( 'content-type' => 'image/png' ) ) );
check( is_wp_error( $C::image( 'x', '' ) ), 'C9: algo que no es una imagen PNG, JPEG ni WebP se rechaza aunque diga image/png' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $op( 'succeeded', $file() ), array( 'code' => 200, 'body' => $png . str_repeat( 'x', $C::MAX_IMAGE_BYTES ), 'headers' => array( 'content-type' => 'image/png' ) ) );
check( is_wp_error( $C::image( 'x', '' ) ) && ( $GLOBALS['http'][1]['args']['limit_response_size'] ?? 0 ) > 0, 'C9: ni una de más de ' . $C::MAX_IMAGE_BYTES . ' bytes (y la descarga va acotada)' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $op( 'queued' ), $op( 'failed', array( 'error' => array( 'code' => 'insufficient_credits', 'message' => 'x' ) ) ) );
check( $C::NO_CREDITS_CODE === $C::image( 'x', '' )->get_error_code(), 'C9: una operación que falla por saldo avisa de la recarga' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $no_credits );
$e = Digitalisimo_AI_Images::generate( new WP_REST_Request( array( 'prompt' => 'Una cocina' ) ) );
check( is_wp_error( $e ) && $C::NO_CREDITS_CODE === $e->get_error_code() && array( 'core.test' ) === $hosts(), 'C9: «Generar imagen» usa Core y sin saldo no cae al proveedor' );
$images = file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-images.php' );
check( false !== strpos( $images, 'Digitalisimo_AI_Credits::image_done(' ) && false !== strpos( $images, 'self::API_SIZE ) );' ) && false !== strpos( $images, 'Recargar saldo' ), 'C9: «Generar imagen» confirma la imagen sólo tras guardarla y pinta la recarga' );
$GLOBALS['users'][1]['caps'][] = 'upload_files';
ob_start(); Digitalisimo_AI_Images::page(); $html = preg_replace( '#<script.*?</script>#s', '', ob_get_clean() );
array_pop( $GLOBALS['users'][1]['caps'] );
check( false !== strpos( $html, 'saldo de IA de DIGITALÍSIMO' ) && ! preg_match( '/US\$|gpt-image|OpenAI|costo/i', $html ), 'C9: la pantalla de imágenes no habla de modelos ni de dólares' );

/* ---------------- C10: conocimiento ---------------- */
$GLOBALS['http'] = array();
$r = Digitalisimo_AI_Knowledge::generate_embeddings();
check( false === $r['ok'] && array() === $GLOBALS['http'] && ! preg_match( '/OpenAI/i', $r['message'] ), 'C10: sin embeddings con la clave de un proveedor' );
Digitalisimo_AI_Knowledge::search( 'cocina', 4 );
check( array() === $GLOBALS['http'], 'C10: ni al buscar' );

/* ---------------- C11: la pantalla de IA Tools ---------------- */
$render = function ( $tab ) { $_GET['tab'] = $tab; ob_start(); Digitalisimo_AI::page(); return ob_get_clean(); };
$html   = $render( 'providers' );
check( false === strpos( $html, 'tab=providers' ) && false === strpos( $html, 'tab=profiles' ) && false === strpos( $html, 'name="providers[' ) && false !== strpos( $html, 'saldo de IA de DIGITALÍSIMO' ), 'C11: sin pestañas ni campos de claves de proveedor' );
check( false === strpos( $render( 'images' ), 'gpt-image' ) && false === strpos( $render( 'knowledge' ), 'OpenAI' ), 'C11: Imágenes y Conocimiento sin modelos ni embeddings de proveedor' );
$_POST = array( 'digitalisimo_ai_save' => 1, 'ai' => array( 'chat_enabled' => '1' ), 'providers' => array( 'openai' => array( 'enabled' => '1', 'key' => 'sk-NUEVA-del-cliente-000000000000' ) ) );
$render( 'general' );
$_POST = array();
check( KEY_OPENAI === Digitalisimo_AI::get( 'providers' )['openai']['key'], 'C11: un envío con claves de proveedor no las cambia' );
unset( $_GET['tab'] );

/* ---------------- C12: la clave nunca a la vista ---------------- */
$GLOBALS['http_replies'] = array( $wallets() );
$st      = $ability( $C::STATUS_ABILITY );
$visible = json_encode( array( $st, $C::status(), Digitalisimo_AI_Assistant::config(), Digitalisimo_AI_Usage_Store::$rows, get_option( $C::STATE ), get_option( Digitalisimo_AI_Assistant_Tools::LOG ) ) );
check( false === strpos( $visible, CORE_KEY ) && false === strpos( $visible, substr( CORE_KEY, 10 ) ), 'C12: la clave no sale en el estado, el MCP, el Asistente, el registro ni el último error' );
check( '[clave oculta]' === Digitalisimo_AI_Assistant_Tools::scrub( CORE_KEY ), 'C12: scrub() la borra de los textos' );
check( true === $st['connected'] && 'core.test' === $st['core'] && WS_ID === $st['workspace'] && '250' === $st['balance']['credits'] && 'wp-cli' === $st['source'], 'C12: el estado: conectado, Core, workspace, saldo y de dónde sale · ' . json_encode( $st ) );

/* ---------------- C13: topes del chatbot público ---------------- */
$connect( array( 'chatbot-diario' => 5 ) );
define( 'DIGITALISIMO_AI_CHATBOT_HOURLY_IP', 3 );
$GLOBALS['wpdb']->rows = array(); $GLOBALS['wpdb']->bumps = 0; // El de C4 contó: se empieza en cero.
$ask = function ( $ip ) { $_SERVER['REMOTE_ADDR'] = $ip; return Digitalisimo_AI::chat( new WP_REST_Request( array( 'message' => 'hola' ) ) ); };
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array_fill( 0, 10, $generated( 'respuesta' ) );
$a = array( $ask( '203.0.113.1' ), $ask( '203.0.113.1' ), $ask( '203.0.113.1' ), $ask( '203.0.113.1' ) );
check( ! is_wp_error( $a[2] ) && is_wp_error( $a[3] ) && 'chat_ip_limit' === $a[3]->get_error_code() && 429 === $a[3]->get_error_data()['status'] && 3 === count( $GLOBALS['http'] ), 'C13: una sola IP tiene su tope por hora y no gasta más' );
$b = array( $ask( '203.0.113.2' ), $ask( '203.0.113.2' ), $ask( '203.0.113.3' ) );
check( ! is_wp_error( $b[0] ) && ! is_wp_error( $b[1] ) && is_wp_error( $b[2] ) && 'chat_daily_limit' === $b[2]->get_error_code() && 5 === count( $GLOBALS['http'] ) && false === strpos( $b[2]->get_error_message(), 'saldo' ), 'C13: y el sitio su tope diario (los dos los fija DIGITALÍSIMO)' );
$hour_keys = array_values( array_filter( array_keys( $GLOBALS['wpdb']->rows ), function ( $k ) { return 0 === strpos( $k, '_transient_dgai_chat_h_' ); } ) );
check( 30 === $C::CHATBOT_HOURLY_IP && 3 === count( $hour_keys ) && preg_match( '/^_transient_dgai_chat_h_[0-9a-f]{32}_\d{10}$/', $hour_keys[0] ) && isset( $GLOBALS['wpdb']->rows[ '_transient_timeout_dgai_chat_d_' . gmdate( 'Ymd' ) ] ), 'C13: unas 30 por hora por IP de fábrica; contadores por IP (con hash) que vencen solos' );
check( 13 === $GLOBALS['wpdb']->bumps && '6' === $GLOBALS['wpdb']->rows[ '_transient_dgai_chat_d_' . gmdate( 'Ymd' ) ], 'C13: cada respuesta sube los contadores con un INSERT … ON DUPLICATE KEY UPDATE (atómico) · ' . $GLOBALS['wpdb']->bumps );
$bumps = $GLOBALS['wpdb']->bumps;
$GLOBALS['http_replies'] = array( $generated( 'editor' ) );
check( 'editor' === Digitalisimo_AI::complete( 'content', 'x' ) && $bumps === $GLOBALS['wpdb']->bumps, 'C13: los topes son sólo del chatbot público' );
$saved = get_option( $C::OPTION ); delete_option( $C::OPTION );
$GLOBALS['http'] = array();
$r = $ask( '203.0.113.9' );
check( is_wp_error( $r ) && array() === $GLOBALS['http'] && $bumps === $GLOBALS['wpdb']->bumps, 'C13: con la conexión rota no se cuenta nada (ni sale nada)' );
update_option( $C::OPTION, $saved, false );

/* ---------------- C14: conexión rota y desconectar ---------------- */
delete_option( $C::OPTION );
check( $C::connected() && ! $C::ready(), 'C14: si la opción se borra pero estuvo conectado, el sitio sigue en modo créditos, roto' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $provider_ok( 'del proveedor' ) );
$e = Digitalisimo_AI::complete( 'content', 'hola' );
check( is_wp_error( $e ) && array() === $GLOBALS['http'] && false !== strpos( $e->get_error_message(), 'DIGITALÍSIMO' ), 'C14: y la IA se corta con un error claro: nunca cae a las claves de proveedor' );
check( 'digitalisimo' === array_key_first( $M::targets() ) && is_wp_error( $M::chat( $M::target(), 'S', array( array( 'role' => 'user', 'text' => 'x' ) ), array() ) ) && array() === $GLOBALS['http'], 'C14: tampoco el Asistente' );
$connect();
$GLOBALS['home_url'] = 'https://clon.example';
$GLOBALS['http'] = array();
$e = Digitalisimo_AI::complete( 'content', 'hola' );
check( ! $C::ready() && is_wp_error( $e ) && array() === $GLOBALS['http'], 'C14: si cambia el dominio del sitio (una copia), la IA se corta hasta reconectar' );
$connect();
check( $C::ready(), 'C14: al reconectar con WP-CLI vuelve' );
$GLOBALS['home_url'] = 'https://sitio.test';
check( ! $C::ready(), 'C14: (atada al dominio con el que se conectó)' );
$connect();
$cli( 'desconectar' );
check( ! $C::connected() && false === get_option( $C::OPTION ) && false === get_option( $C::TRACE ), 'C14: desconectar con WP-CLI quita la conexión y su rastro' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $provider_ok( 'De nuevo el proveedor.' ) );
check( 'De nuevo el proveedor.' === Digitalisimo_AI::complete( 'content', 'x' ) && array( 'api.openai.com' ) === $hosts(), 'C14: y el sitio vuelve a como estaba' );
$abilities_init();
check( null === wp_get_ability( $C::STATUS_ABILITY ), 'C14: y la habilidad de estado ya no se registra' );

/* ---------------- C15: SEO ---------------- */
$connect();
$intent = new ReflectionMethod( 'Digitalisimo_Integrations_SEO', 'detect_intent' );
if ( PHP_VERSION_ID < 80100 ) $intent->setAccessible( true );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $no_credits, $provider_ok( 'Informacional' ), $provider_ok( 'Informacional' ) );
$e = $intent->invoke( null, 'plomero en saltillo' );
check( is_wp_error( $e ) && $C::NO_CREDITS_CODE === $e->get_error_code() && array( 'core.test' ) === $hosts(), 'C15: SEO respeta el error de Core (402) y no usa su cliente propio ni su clave de OpenAI · ' . json_encode( $hosts() ) );
$GLOBALS['http'] = array();
check( is_wp_error( Digitalisimo_SEO_AI_Client::complete( 'x' ) ) && ! Digitalisimo_SEO_AI_Client::available() && array() === $GLOBALS['http'], 'C15: el cliente propio de SEO no sale con la conexión' );

/* ---------------- C16: la habilidad de uso, en créditos ---------------- */
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $wallets() );
delete_transient( $C::BALANCE_CACHE );
$u    = Digitalisimo_AI_Usage::ability_execute( array() );
$text = json_encode( $u, JSON_UNESCAPED_UNICODE );
check( 'creditos' === ( $u['mode'] ?? '' ) && '250' === ( $u['balance']['credits'] ?? '' ) && 9 === ( $u['periods']['range']['calls'] ?? 0 ) && ! preg_match( '/cost_usd|US\$|tokens|budget|mxn/i', $text ), 'C16: con la conexión, «Uso de IA» por MCP responde en créditos y usos, sin dólares, tokens ni presupuesto · ' . $text );

/* ---------------- C17: constantes de wp-config, multisitio y desinstalar ---------------- */
$cli( 'desconectar' );
define( 'DIGITALISIMO_CORE_URL', 'https://core.test' );
check( $C::connected() && ! $C::ready() && false !== strpos( (string) $C::status( false )['problem'], 'wp-config' ), 'C17: constantes incompletas: el sitio queda en modo créditos y roto, con el motivo en el estado' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $provider_ok( 'del proveedor' ) );
check( is_wp_error( Digitalisimo_AI::complete( 'content', 'x' ) ) && array() === $GLOBALS['http'], 'C17: y nunca cae en silencio a las claves de proveedor' );
$out = $cli( 'desconectar' );
check( $failed( $out ) && ! array_filter( $out, function ( $o ) { return 'success' === $o[0]; } ) && $C::connected(), 'C17: «desconectar» no contesta «listo» si la conexión sigue rota · ' . json_encode( $out, JSON_UNESCAPED_UNICODE ) );
define( 'DIGITALISIMO_CORE_API_KEY', CORE_KEY );
define( 'DIGITALISIMO_CORE_APP_ID', APP_ID );
define( 'DIGITALISIMO_CORE_WORKSPACE_ID', WS_ID );
check( $C::ready() && 'wp-config' === $C::status( false )['source'], 'C17: con las cuatro constantes válidas, conectado por wp-config' );
$out = $connect( array( 'core' => 'https://plataforma.test' ) );
check( $failed( $out ) && 'https://core.test' === $C::status( false )['url'], 'C17: WP-CLI no cambia una conexión de wp-config' );
$GLOBALS['multisite'] = true;
check( ! $C::connected(), 'C17: en multisitio las constantes de wp-config se ignoran: no conectan ni cortan la IA de la red' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $provider_ok( 'del proveedor' ) );
check( 'del proveedor' === Digitalisimo_AI::complete( 'content', 'x' ), 'C17: un sitio de la red sin su conexión sigue como hoy' );
$GLOBALS['users'][1]['caps'][] = 'manage_network_options';
ob_start(); $C::network_notice(); $notice = ob_get_clean();
check( false !== strpos( $notice, 'la conexión con Core en una red se pone por sitio con WP-CLI' ), 'C17: y el administrador de la red ve el aviso' );
array_pop( $GLOBALS['users'][1]['caps'] );
ob_start(); $C::network_notice(); $notice = ob_get_clean();
check( '' === $notice, 'C17: (sólo quien administra la red)' );
$out = $connect( array( 'core' => 'https://plataforma.test/core' ) );
check( ! $failed( $out ) && $C::ready() && 'https://plataforma.test/core/api/v1/credits/wallets' === $GLOBALS['http'][0]['url'], 'C17: y con su propia conexión (Core con prefijo de ruta) funciona' );
$GLOBALS['http'] = array(); $GLOBALS['http_replies'] = array( $op( 'succeeded', $file() ), $img_ok );
$C::image( 'x', '' );
check( 'GET https://plataforma.test/core/api/v1/storage/files/f1/content' === ( $calls()[1] ?? '' ), 'C17: la descarga respeta el prefijo de ruta de Core · ' . json_encode( $calls() ) );
$GLOBALS['multisite'] = false;
check( $C::ready() && 'wp-config' === $C::status( false )['source'], 'C17: (de nuevo sitio individual: wp-config)' );
$GLOBALS['options'][ $C::STATE ] = array( 'x' => 1 ); set_transient( $C::BALANCE_CACHE, array( 'x' ) );
function wp_upload_dir( $time = null, $create = true ) { return array( 'basedir' => __DIR__ . '/no-existe' ); } // Sin copias que borrar.
define( 'WP_UNINSTALL_PLUGIN', true );
include dirname( __DIR__ ) . '/digitalisimo-ia-tools/uninstall.php';
check( false === get_option( $C::OPTION ) && false === get_option( $C::TRACE ) && false === get_option( $C::STATE ) && false === get_transient( $C::BALANCE_CACHE ), 'C17: desinstalar borra la conexión, su rastro y su estado' );

echo "IA Tools, créditos DIGITALÍSIMO: $checks comprobaciones correctas.\n";
