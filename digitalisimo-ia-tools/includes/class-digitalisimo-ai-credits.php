<?php
defined( 'ABSPATH' ) || exit;

/**
 * «Créditos DIGITALÍSIMO» (D-0041 del cerebro: los créditos viven en Core y ninguna app lleva su propio monedero).
 *
 * Con la conexión a Core (URL de Core, API key del workspace del cliente y app_id de IA Tools en Core), TODA la IA de
 * IA Tools va a Core con el perfil que fija DIGITALÍSIMO para cada uso, nunca con claves de proveedor: el texto de los
 * perfiles de uso (chatbot, contenido, SEO, ecommerce, automatizaciones) y el Asistente por `POST /ai/generate`; las
 * imágenes por `POST /ai/operations` (docs/ai-integration.md de Core). Core cobra en créditos cuando la app tiene
 * `ai_billing = credits` y, sin saldo, responde `402 insufficient_credits` sin llamar al proveedor (docs/credits.md §5):
 * aquí eso es «Se acabó tu saldo de IA» con el botón de recarga, y nunca se cae a una clave de proveedor ni a otro modelo.
 *
 * IA Tools no guarda saldo, ledger ni paquetes: el saldo se le pregunta a Core (`GET /credits/wallets`) y se muestra
 * tal cual, en créditos con la precisión que Core declara (`units_per_credit`). La UI representa; no calcula.
 *
 * La conexión la ponemos nosotros: constantes de wp-config (DIGITALISIMO_CORE_URL, DIGITALISIMO_CORE_API_KEY,
 * DIGITALISIMO_CORE_APP_ID; mandan sobre todo) o la opción OPTION, que sólo escriben la habilidad MCP de administración
 * (CONNECTION_ABILITY) y WP-CLI (`wp digitalisimo-ia creditos`). Ninguna pantalla la muestra ni la cambia. La API key
 * nunca sale completa: ni en HTML, ni en la REST, ni en registros, ni en las respuestas del MCP (sólo su principio).
 * Sin conexión, nada cambia para el sitio.
 */
final class Digitalisimo_AI_Credits {
	const OPTION        = 'digitalisimo_ai_credits';
	const STATE         = 'digitalisimo_ai_credits_state';
	const BALANCE_CACHE = 'digitalisimo_ai_credits_balance';
	const BALANCE_TTL   = 60;
	const URL_CONSTANT      = 'DIGITALISIMO_CORE_URL';
	const KEY_CONSTANT      = 'DIGITALISIMO_CORE_API_KEY';
	const APP_CONSTANT      = 'DIGITALISIMO_CORE_APP_ID';
	const RECHARGE_CONSTANT = 'DIGITALISIMO_AI_RECHARGE_URL';
	/** La página de paquetes de saldo de IA (aún no existe: se cambia con RECHARGE_CONSTANT o por MCP). */
	const DEFAULT_RECHARGE = 'https://digitalisimo.lat/saldo-de-ia/';
	const API_PATH         = '/api/v1';
	const NO_CREDITS_CODE  = 'digitalisimo_ai_no_credits';
	const NO_CREDITS       = 'Se acabó tu saldo de IA. Recarga saldo para seguir usando la IA de tu sitio.';
	const UNAVAILABLE      = 'La IA de DIGITALÍSIMO no respondió esta vez. Intenta de nuevo en unos minutos.';
	const REJECTED         = 'La IA de DIGITALÍSIMO no reconoce la conexión de este sitio. Avisa a DIGITALÍSIMO para que la revise.';
	/**
	 * Core todavía no ejecuta herramientas (docs/ai.md de Core: tool calling pendiente; `/ai/generate` no acepta `tools` y
	 * su respuesta no trae llamadas). Mientras sea false, el Asistente con herramientas no gasta una llamada.
	 */
	const TOOLS_READY = false;
	const NO_TOOLS    = 'El Asistente IA todavía no puede hacer cambios en tu sitio con el saldo de IA de DIGITALÍSIMO. Pídele a DIGITALÍSIMO que lo active.';
	const STATUS_ABILITY     = 'digitalisimo-ia/credits-status';
	const CONNECTION_ABILITY = 'digitalisimo-ia/credits-connection';
	/** Perfil de Core para cada uso de IA Tools (se declaran en Core con `PUT /platform/apps/{app}/ai/profiles/{perfil}`). */
	const PROFILES = array( 'chatbot' => 'chatbot', 'content' => 'content', 'seo' => 'seo', 'ecommerce' => 'ecommerce', 'automation' => 'automation', 'assistant' => 'assistant', 'images' => 'images' );

	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
		add_filter( 'elementor/mcp/server/tools', array( __CLASS__, 'server_tools' ) );
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			WP_CLI::add_command( 'digitalisimo-ia creditos', array( __CLASS__, 'cli' ) );
		}
	}

	/* ---------------- La conexión ---------------- */

	/** ¿Están puestas las tres constantes de wp-config? Entonces mandan y el MCP no las cambia. */
	private static function from_constants() {
		return defined( self::URL_CONSTANT ) && defined( self::KEY_CONSTANT ) && defined( self::APP_CONSTANT );
	}

	/**
	 * La conexión vigente (sólo para el servidor: lleva la clave): `url` (origen de Core, sin /api/v1), `key`, `app_id`,
	 * `recharge` y `source` ('wp-config', 'opcion' o '').
	 */
	private static function settings() {
		if ( self::from_constants() ) {
			$raw    = array( 'url' => constant( self::URL_CONSTANT ), 'key' => constant( self::KEY_CONSTANT ), 'app_id' => constant( self::APP_CONSTANT ) );
			$source = 'wp-config';
		} else {
			$raw    = get_option( self::OPTION, array() );
			$raw    = is_array( $raw ) ? $raw : array();
			$source = 'opcion';
		}
		$out = array( 'url' => self::clean_url( $raw['url'] ?? '' ), 'key' => self::clean_key( $raw['key'] ?? '' ), 'app_id' => self::clean_app( $raw['app_id'] ?? '' ), 'recharge' => (string) ( $raw['recharge'] ?? '' ) );
		$out['source'] = '' !== $out['url'] && '' !== $out['key'] && '' !== $out['app_id'] ? $source : '';
		return $out;
	}

	/** ¿Va la IA de este sitio por Core (créditos de DIGITALÍSIMO)? */
	public static function connected() {
		return '' !== self::settings()['source'];
	}

	/** El origen de Core (https, sin barra final ni /api/v1), o '' si no es válido. */
	private static function clean_url( $url ) {
		$url   = trim( (string) $url );
		$parts = $url ? wp_parse_url( $url ) : false;
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['query'] ) ) {
			return '';
		}
		$path = rtrim( (string) ( $parts['path'] ?? '' ), '/' );
		if ( self::API_PATH === substr( $path, -strlen( self::API_PATH ) ) ) {
			$path = substr( $path, 0, -strlen( self::API_PATH ) );
		}
		return 'https://' . strtolower( $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) . $path;
	}

	private static function clean_key( $key ) {
		$key = trim( (string) $key );
		return preg_match( '/^[A-Za-z0-9._~+\/=-]{16,512}$/', $key ) ? $key : '';
	}

	private static function clean_app( $app ) {
		$app = trim( (string) $app );
		return preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $app ) ? $app : '';
	}

	/** La API key de Core, sólo para borrarla de los textos (Digitalisimo_AI_Assistant_Tools::scrub()). */
	public static function secret() {
		return self::settings()['key'];
	}

	/** El principio de la clave, para reconocerla sin poder usarla. */
	private static function key_hint( $key ) {
		return '' !== $key ? substr( $key, 0, 8 ) . '…' : '';
	}

	/** La página de recarga: constante de wp-config, la que pusimos por MCP, el filtro o la de fábrica. */
	public static function recharge_url() {
		$url = defined( self::RECHARGE_CONSTANT ) ? (string) constant( self::RECHARGE_CONSTANT ) : (string) self::settings()['recharge'];
		$url = (string) apply_filters( 'digitalisimo_ai_recharge_url', '' !== $url ? $url : self::DEFAULT_RECHARGE );
		return preg_match( '#^https://[^\s"<>]+$#', $url ) ? $url : self::DEFAULT_RECHARGE;
	}

	/** El perfil de Core para un uso de IA Tools (el de contenido si no tiene uno propio). */
	public static function profile( $feature ) {
		$feature = sanitize_key( (string) $feature );
		$profile = (string) apply_filters( 'digitalisimo_ai_credits_profile', self::PROFILES[ $feature ] ?? self::PROFILES['content'], $feature );
		return preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $profile ) ? $profile : self::PROFILES['content'];
	}

	/* ---------------- Llamadas a Core ---------------- */

	private static function headers( array $s, $json = true, $accept = 'application/json' ) {
		$headers = array( 'Authorization' => 'ApiKey ' . $s['key'], 'X-App-Id' => $s['app_id'], 'Accept' => $accept );
		if ( $json ) {
			$headers['Content-Type'] = 'application/json';
		}
		return $headers;
	}

	/** Una petición a Core: `code`, `data` (JSON) y `raw`, o WP_Error de red. Nunca sigue redirecciones (la clave no se va). */
	private static function request( $method, $path, $body = null, $timeout = 30, $s = null ) {
		$s    = is_array( $s ) ? $s : self::settings();
		$url  = 0 === strpos( $path, 'https://' ) ? $path : $s['url'] . self::API_PATH . $path;
		// Un archivo de Storage (la imagen generada) no es JSON.
		$args = array( 'timeout' => $timeout, 'redirection' => 0, 'headers' => self::headers( $s, null !== $body, false !== strpos( $url, self::API_PATH . '/storage/' ) ? '*/*' : 'application/json' ) );
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
			$response     = wp_remote_post( $url, $args );
		} else {
			$response = wp_remote_get( $url, $args );
		}
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );
		return array( 'code' => (int) wp_remote_retrieve_response_code( $response ), 'data' => is_array( $data ) ? $data : array(), 'raw' => $raw, 'response' => $response );
	}

	/** El código de error de Core: el del sobre de la IA (`error.code`) o el genérico. */
	private static function error_code( array $data ) {
		$code = $data['error']['code'] ?? ( $data['code'] ?? '' );
		return is_string( $code ) ? substr( sanitize_key( $code ), 0, 64 ) : '';
	}

	/** Lo que se le dice a la persona por un error de Core: sin saldo, conexión rechazada o, si no, que no respondió. */
	private static function fail( $code, $status, $request_id = '' ) {
		self::remember_error( $code, $status, $request_id );
		if ( 'insufficient_credits' === $code ) {
			return new WP_Error( self::NO_CREDITS_CODE, self::NO_CREDITS, array( 'status' => 402, 'recharge_url' => self::recharge_url() ) );
		}
		if ( in_array( (int) $status, array( 401, 403 ), true ) ) {
			return new WP_Error( 'digitalisimo_ai_core_rejected', self::REJECTED, array( 'status' => 502 ) );
		}
		return new WP_Error( 'digitalisimo_ai_core', self::UNAVAILABLE, array( 'status' => 502 ) );
	}

	private static function remember_error( $code, $status, $request_id = '' ) {
		$state               = get_option( self::STATE, array() );
		$state               = is_array( $state ) ? $state : array();
		$state['last_error'] = array( 'code' => (string) $code, 'status' => (int) $status, 'request_id' => substr( sanitize_text_field( (string) $request_id ), 0, 80 ), 'at' => gmdate( 'Y-m-d H:i:s' ) );
		update_option( self::STATE, $state, false );
	}

	private static function remember_ok() {
		$state            = get_option( self::STATE, array() );
		$state            = is_array( $state ) ? $state : array();
		$state['last_ok'] = gmdate( 'Y-m-d H:i:s' );
		update_option( self::STATE, $state, false );
	}

	/**
	 * Una generación síncrona: `messages` en el formato de Core. `$args`: `max_output_tokens`, `temperature`,
	 * `timeout`, `feature` (para «Uso de IA»). Devuelve `text`, `content`, `usage` (el de Core), `finish_reason` y
	 * `request_id`, o WP_Error con el mensaje para la persona.
	 */
	public static function generate( $profile, array $messages, array $args = array() ) {
		$body = array( 'app_id' => self::settings()['app_id'], 'profile' => (string) $profile, 'messages' => array_values( $messages ) );
		foreach ( array( 'max_output_tokens' => 'intval', 'temperature' => 'floatval' ) as $key => $cast ) {
			if ( isset( $args[ $key ] ) && $args[ $key ] > 0 ) {
				$body[ $key ] = $cast( $args[ $key ] );
			}
		}
		$result = self::request( 'POST', '/ai/generate', $body, (int) ( $args['timeout'] ?? 60 ) );
		delete_transient( self::BALANCE_CACHE );
		if ( is_wp_error( $result ) ) {
			self::record( $profile, $args, array(), 0, true );
			return self::fail( (string) $result->get_error_code(), 0 );
		}
		$data = $result['data'];
		if ( $result['code'] < 200 || $result['code'] >= 300 ) {
			self::record( $profile, $args, array(), $result['code'], true );
			return self::fail( self::error_code( $data ), $result['code'], (string) ( $data['error']['request_id'] ?? '' ) );
		}
		$usage = is_array( $data['usage'] ?? null ) ? $data['usage'] : array();
		self::record( $profile, $args, $usage, $result['code'], false );
		self::remember_ok();
		$text = '';
		foreach ( (array) ( $data['content'] ?? array() ) as $part ) {
			if ( is_array( $part ) && 'text' === ( $part['type'] ?? '' ) && is_string( $part['text'] ?? null ) ) {
				$text .= $part['text'];
			}
		}
		return array( 'text' => $text, 'content' => (array) ( $data['content'] ?? array() ), 'usage' => $usage, 'finish_reason' => (string) ( $data['finish_reason'] ?? '' ), 'request_id' => (string) ( $data['request_id'] ?? '' ) );
	}

	/** El texto de un perfil de uso de IA Tools (Digitalisimo_AI::complete()): string o WP_Error. */
	public static function text( $feature, $system, $prompt ) {
		$messages = array();
		if ( '' !== trim( (string) $system ) ) {
			$messages[] = array( 'role' => 'system', 'content' => (string) $system );
		}
		$messages[] = array( 'role' => 'user', 'content' => (string) $prompt );
		$result     = self::generate( self::profile( $feature ), $messages, array( 'feature' => $feature ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$text = trim( $result['text'] );
		return '' !== $text ? $text : new WP_Error( 'digitalisimo_ai_core_empty', self::UNAVAILABLE, array( 'status' => 502 ) );
	}

	/**
	 * Un paso del Asistente por Core (lo llama chat() de Digitalisimo_AI_Assistant_Model), con la misma forma que normalize().
	 * Sin herramientas en Core (TOOLS_READY), un paso con herramientas no sale: nunca a un proveedor.
	 */
	public static function assistant_chat( array $target, $system, array $messages, array $tools ) {
		if ( $tools && ! self::TOOLS_READY ) {
			return new WP_Error( 'digitalisimo_ai_core_tools', self::NO_TOOLS, array( 'status' => 409 ) );
		}
		$out    = array();
		$system = Digitalisimo_AI_Assistant_Model::system_text( $system );
		if ( '' !== trim( $system ) ) {
			$out[] = array( 'role' => 'system', 'content' => $system );
		}
		foreach ( $messages as $m ) {
			$role = (string) ( $m['role'] ?? '' );
			$text = (string) ( $m['text'] ?? ( is_string( $m['content'] ?? null ) ? $m['content'] : '' ) );
			if ( in_array( $role, array( 'user', 'assistant' ), true ) && '' !== trim( $text ) ) {
				$out[] = array( 'role' => $role, 'content' => $text );
			}
		}
		$timeout = max( 10, (int) apply_filters( 'digitalisimo_ai_assistant_timeout', Digitalisimo_AI_Assistant_Model::TIMEOUT ) );
		$result  = self::generate( self::profile( 'assistant' ), $out, array( 'feature' => 'assistant', 'timeout' => $timeout, 'max_output_tokens' => (int) ( $target['max_tokens'] ?? 0 ) ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$u     = $result['usage'];
		$n     = function ( $value ) {
			return max( 0, (int) $value );
		};
		$read  = $n( $u['cached_input_tokens'] ?? 0 );
		$write = $n( $u['cache_write_input_tokens'] ?? 0 );
		return Digitalisimo_AI_Assistant_Model::normalize(
			array(
				'text'      => $result['text'],
				'calls'     => array(),
				'truncated' => 'length' === $result['finish_reason'],
				'refusal'   => 'content_filter' === $result['finish_reason'] ? 'La IA se negó a responder.' : '',
				'usage'     => array( 'input' => max( 0, $n( $u['input_tokens'] ?? 0 ) - $read - $write ), 'cache_read' => $read, 'cache_write' => $write, 'output' => $n( $u['output_tokens'] ?? 0 ) ),
			)
		);
	}

	/** El tono del aviso del Asistente para un error: 'credits' (con «Recargar saldo») si se acabó el saldo. */
	public static function tone( $error ) {
		return is_wp_error( $error ) && self::NO_CREDITS_CODE === $error->get_error_code() ? 'credits' : 'error';
	}

	/**
	 * Una imagen por Core: `POST /ai/operations` con el perfil de imágenes, se consulta hasta que termina y se descarga el
	 * archivo que Core guardó en su Storage (sólo de Core: la clave no viaja a otro sitio). `bytes` y `media_type`, o
	 * WP_Error. La espera se ajusta con el filtro `digitalisimo_ai_credits_poll` (`interval` en segundos y `tries`).
	 */
	public static function image( $prompt ) {
		$s       = self::settings();
		$profile = self::profile( 'images' );
		$args    = array( 'feature' => 'images' );
		$created = self::request( 'POST', '/ai/operations', array( 'app_id' => $s['app_id'], 'profile' => $profile, 'messages' => array( array( 'role' => 'user', 'content' => (string) $prompt ) ) ), 30, $s );
		delete_transient( self::BALANCE_CACHE );
		if ( is_wp_error( $created ) ) {
			self::record( $profile, $args, array(), 0, true );
			return self::fail( (string) $created->get_error_code(), 0 );
		}
		if ( $created['code'] < 200 || $created['code'] >= 300 || ! preg_match( '/^[A-Za-z0-9-]{1,64}$/', (string) ( $created['data']['id'] ?? '' ) ) ) {
			self::record( $profile, $args, array(), $created['code'], true );
			return self::fail( self::error_code( $created['data'] ), $created['code'], (string) ( $created['data']['error']['request_id'] ?? '' ) );
		}
		$poll = (array) apply_filters( 'digitalisimo_ai_credits_poll', array( 'interval' => 3, 'tries' => 40 ) );
		$op   = $created['data'];
		for ( $try = 0; ! in_array( $op['status'] ?? '', array( 'succeeded', 'failed', 'cancelled' ), true ) && $try < max( 1, (int) ( $poll['tries'] ?? 40 ) ); $try++ ) {
			if ( (int) ( $poll['interval'] ?? 3 ) > 0 ) {
				sleep( (int) $poll['interval'] );
			}
			$read = self::request( 'GET', '/ai/operations/' . rawurlencode( (string) $created['data']['id'] ), null, 30, $s );
			if ( is_wp_error( $read ) || $read['code'] < 200 || $read['code'] >= 300 ) {
				continue;
			}
			$op = $read['data'];
		}
		$usage = is_array( $op['usage'] ?? null ) ? $op['usage'] : array();
		if ( 'succeeded' !== ( $op['status'] ?? '' ) ) {
			self::record( $profile, $args, $usage, 200, true );
			return self::fail( is_array( $op['error'] ?? null ) ? self::error_code( $op ) : 'timeout', 200 );
		}
		$file = null;
		foreach ( (array) ( $op['content'] ?? array() ) as $part ) {
			if ( is_array( $part ) && 'file' === ( $part['type'] ?? '' ) && ( 'image' === ( $part['modality'] ?? '' ) || 0 === strpos( (string) ( $part['media_type'] ?? '' ), 'image/' ) ) ) {
				$file = $part;
				break;
			}
		}
		self::record( $profile, $args, $usage, 200, null === $file, $file ? 1 : 0 );
		$url = $file ? self::core_file_url( (string) ( $file['url'] ?? '' ), $s ) : '';
		if ( '' === $url ) {
			self::remember_error( 'file_outside_core', 200 );
			return new WP_Error( 'digitalisimo_ai_core_image', self::UNAVAILABLE, array( 'status' => 502 ) );
		}
		$got = self::request( 'GET', $url, null, 60, $s );
		if ( is_wp_error( $got ) || $got['code'] < 200 || $got['code'] >= 300 ) {
			return self::fail( is_wp_error( $got ) ? (string) $got->get_error_code() : 'file_download', is_wp_error( $got ) ? 0 : $got['code'] );
		}
		$type = strtolower( trim( explode( ';', (string) wp_remote_retrieve_header( $got['response'], 'content-type' ) )[0] ) );
		$type = in_array( $type, array( 'image/png', 'image/jpeg', 'image/webp' ), true ) ? $type : (string) ( $file['media_type'] ?? '' );
		if ( ! in_array( $type, array( 'image/png', 'image/jpeg', 'image/webp' ), true ) || '' === $got['raw'] ) {
			return new WP_Error( 'digitalisimo_ai_core_image', self::UNAVAILABLE, array( 'status' => 502 ) );
		}
		self::remember_ok();
		return array( 'bytes' => $got['raw'], 'media_type' => $type );
	}

	/** La URL de descarga de un archivo de Core (ruta de su API o URL del mismo origen), o '' si es de otro sitio. */
	private static function core_file_url( $url, array $s ) {
		if ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ) {
			$origin = (string) preg_replace( '#^(https://[^/]+).*$#', '$1', $s['url'] );
			return $origin . $url;
		}
		return 0 === strpos( $url, $s['url'] . '/' ) ? $url : '';
	}

	/** «Uso de IA»: lo medido por Core, sin dinero (Digitalisimo_AI_Usage::record_core()). */
	private static function record( $profile, array $args, array $usage, $status, $is_error, $units = 0 ) {
		if ( class_exists( 'Digitalisimo_AI_Usage' ) && method_exists( 'Digitalisimo_AI_Usage', 'record_core' ) ) {
			Digitalisimo_AI_Usage::record_core( array( 'feature' => (string) ( $args['feature'] ?? '' ), 'profile' => (string) $profile, 'usage' => $usage, 'status' => (int) $status, 'is_error' => (bool) $is_error, 'units' => (int) $units ) );
		}
	}

	/* ---------------- Saldo ---------------- */

	/**
	 * El saldo que devuelve Core para el monedero que paga la IA de IA Tools (el exclusivo de la app antes que el
	 * compartido, como elige Core: docs/credits.md §4): `credits` (texto), `available_units`, `units_per_credit`,
	 * `reserved_units`, `expiring_soon_units`, `next_expiration_at` y `status`. En caché BALANCE_TTL segundos.
	 */
	public static function balance( $fresh = false ) {
		if ( ! self::connected() ) {
			return new WP_Error( 'digitalisimo_ai_credits_off', 'Este sitio no usa el saldo de IA de DIGITALÍSIMO.' );
		}
		$cached = $fresh ? false : get_transient( self::BALANCE_CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$result = self::wallets( self::settings() );
		if ( ! is_wp_error( $result ) ) {
			set_transient( self::BALANCE_CACHE, $result, self::BALANCE_TTL );
		}
		return $result;
	}

	private static function wallets( array $s ) {
		$result = self::request( 'GET', '/credits/wallets', null, 15, $s );
		if ( is_wp_error( $result ) ) {
			return self::fail( (string) $result->get_error_code(), 0 );
		}
		if ( $result['code'] < 200 || $result['code'] >= 300 ) {
			return self::fail( self::error_code( $result['data'] ), $result['code'] );
		}
		$wallets = array_values( array_filter( (array) ( $result['data']['data'] ?? array() ), 'is_array' ) );
		$pick    = null;
		foreach ( array( 'app', 'shared' ) as $scope ) {
			foreach ( $wallets as $wallet ) {
				if ( $scope === ( $wallet['scope'] ?? '' ) && ( 'shared' === $scope || (string) ( $wallet['scope_app_id'] ?? '' ) === $s['app_id'] ) ) {
					$pick = $wallet;
					break 2;
				}
			}
		}
		$balance = is_array( $pick['balance'] ?? null ) ? $pick['balance'] : array();
		$upc     = max( 1, (int) ( $balance['units_per_credit'] ?? 1000 ) );
		$units   = max( 0, (int) ( $balance['available_units'] ?? 0 ) );
		return array(
			'credits'             => self::format_units( $units, $upc ),
			'available_units'     => $units,
			'units_per_credit'    => $upc,
			'reserved_units'      => max( 0, (int) ( $balance['reserved_units'] ?? 0 ) ),
			'expiring_soon_units' => max( 0, (int) ( $balance['expiring_soon_units'] ?? 0 ) ),
			'next_expiration_at'  => is_string( $balance['next_expiration_at'] ?? null ) ? $balance['next_expiration_at'] : null,
			'status'              => $pick ? (string) ( $pick['status'] ?? '' ) : 'none',
		);
	}

	/**
	 * Unidades de Core en créditos, como texto: división entera por `units_per_credit` (sin punto flotante ni redondeo),
	 * con los decimales que da esa precisión y sin ceros de sobra. 1 234 500 / 1000 → «1,234.5».
	 */
	public static function format_units( $units, $per_credit ) {
		$units      = max( 0, (int) $units );
		$per_credit = max( 1, (int) $per_credit );
		$whole      = intdiv( $units, $per_credit );
		$frac       = $units % $per_credit;
		$digits     = max( 0, strlen( (string) ( $per_credit - 1 ) ) );
		$text       = number_format( $whole, 0, '.', ',' );
		if ( $frac > 0 && $digits > 0 ) {
			$text .= '.' . rtrim( str_pad( (string) $frac, $digits, '0', STR_PAD_LEFT ), '0' );
		}
		return $text;
	}

	/* ---------------- Pantallas ---------------- */

	/** El saldo y el botón de recarga (bloque de «Uso de IA»). */
	public static function balance_box() {
		$balance = self::balance();
		echo '<div class="digitalisimo-usage-hero digitalisimo-credits"><p class="digitalisimo-usage-hero-label">Tu saldo de IA</p>';
		if ( is_wp_error( $balance ) ) {
			echo '<p>No pudimos consultar tu saldo ahora. Vuelve a intentarlo en unos minutos.</p>';
		} else {
			echo '<p class="digitalisimo-usage-hero-amount"><strong>' . esc_html( $balance['credits'] ) . '</strong> créditos</p>';
			if ( 'blocked' === $balance['status'] ) {
				echo '<p>Tu saldo está detenido. Avisa a DIGITALÍSIMO.</p>';
			}
		}
		echo '<p><a class="button button-primary" href="' . esc_url( self::recharge_url() ) . '" target="_blank" rel="noopener">Recargar saldo</a></p></div>';
	}

	/**
	 * «Uso de IA» con el saldo de DIGITALÍSIMO: el saldo de Core y en qué se usó la IA (veces por función), sin dinero,
	 * tokens, modelos ni proveedores. `$by_feature`: filas de Digitalisimo_AI_Usage::summary(); `$before_table`, lo que
	 * se pinta antes de la tabla (el selector de periodo de la página).
	 */
	public static function usage_page( array $by_feature, $label, $before_table = null ) {
		echo '<p class="digitalisimo-usage-lead">La IA de este sitio usa tu saldo de IA de DIGITALÍSIMO: el chatbot, el Asistente IA, la creación de contenido, las imágenes y lo demás.</p>';
		self::balance_box();
		if ( is_callable( $before_table ) ) {
			call_user_func( $before_table );
		}
		echo '<h2>' . esc_html( '¿En qué se usó? · ' . $label ) . '</h2><table class="widefat striped"><thead><tr><th>Función</th><th>Veces</th></tr></thead><tbody>';
		$rows = array_values( array_filter( $by_feature, function ( $row ) { return (int) ( $row['calls'] ?? 0 ) > 0; } ) );
		if ( ! $rows ) {
			echo '<tr><td colspan="2">Todavía no hay uso de IA en este periodo.</td></tr>';
		}
		foreach ( $rows as $row ) {
			$name = class_exists( 'Digitalisimo_AI_Usage' ) ? Digitalisimo_AI_Usage::feature_label( (string) ( $row['feature'] ?? '' ) ) : (string) ( $row['feature'] ?? '' );
			echo '<tr><td>' . esc_html( $name ) . '</td><td>' . esc_html( number_format( (int) $row['calls'], 0, '.', ',' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/* ---------------- Estado y administración (MCP y WP-CLI) ---------------- */

	/** El estado, sin la clave: `connected`, `source`, `core` (host), `app_id`, `api_key` (principio), `balance`, `last_error`, `last_ok`, `recharge_url`. */
	public static function status( $with_balance = true ) {
		$s     = self::settings();
		$state = get_option( self::STATE, array() );
		$state = is_array( $state ) ? $state : array();
		$on    = '' !== $s['source'];
		$bal   = null;
		if ( $on && $with_balance ) {
			$b   = self::balance();
			$bal = is_wp_error( $b ) ? array( 'error' => $b->get_error_message() ) : $b;
		}
		return array(
			'connected'    => $on,
			'source'       => $s['source'],
			'core'         => $on ? (string) wp_parse_url( $s['url'], PHP_URL_HOST ) : '',
			'app_id'       => $on ? $s['app_id'] : '',
			'api_key'      => $on ? self::key_hint( $s['key'] ) : '',
			'balance'      => $bal,
			'last_error'   => is_array( $state['last_error'] ?? null ) ? $state['last_error'] : null,
			'last_ok'      => (string) ( $state['last_ok'] ?? '' ),
			'recharge_url' => self::recharge_url(),
		);
	}

	/**
	 * Pone la conexión (opción del sitio, sin autoload) después de comprobarla con Core (`GET /credits/wallets` con esa
	 * clave): si Core no la acepta, no se guarda. `url`, `app_id`, `api_key` y `recharge_url` (opcional).
	 */
	public static function connect( array $in ) {
		if ( self::from_constants() ) {
			return new WP_Error( 'digitalisimo_ai_credits_locked', 'La conexión de este sitio está fijada en wp-config: se cambia ahí.' );
		}
		$s = array( 'url' => self::clean_url( $in['url'] ?? '' ), 'key' => self::clean_key( $in['api_key'] ?? '' ), 'app_id' => self::clean_app( $in['app_id'] ?? '' ) );
		if ( '' === $s['url'] ) {
			return new WP_Error( 'digitalisimo_ai_credits_url', 'La URL de Core debe empezar con https://.' );
		}
		if ( '' === $s['key'] ) {
			return new WP_Error( 'digitalisimo_ai_credits_key', 'La API key no es válida.' );
		}
		if ( '' === $s['app_id'] ) {
			return new WP_Error( 'digitalisimo_ai_credits_app', 'Falta el app_id de IA Tools en Core.' );
		}
		$recharge = trim( (string) ( $in['recharge_url'] ?? '' ) );
		if ( '' !== $recharge && ! preg_match( '#^https://[^\s"<>]+$#', $recharge ) ) {
			return new WP_Error( 'digitalisimo_ai_credits_recharge', 'La página de recarga debe empezar con https://.' );
		}
		$check = self::wallets( $s );
		if ( is_wp_error( $check ) ) {
			return new WP_Error( 'digitalisimo_ai_credits_check', 'Core no aceptó la conexión: ' . $check->get_error_message() );
		}
		update_option( self::OPTION, $s + array( 'recharge' => $recharge ), false );
		delete_transient( self::BALANCE_CACHE );
		set_transient( self::BALANCE_CACHE, $check, self::BALANCE_TTL );
		self::remember_ok();
		return self::status();
	}

	public static function disconnect() {
		if ( self::from_constants() ) {
			return new WP_Error( 'digitalisimo_ai_credits_locked', 'La conexión de este sitio está fijada en wp-config: se quita ahí.' );
		}
		delete_option( self::OPTION );
		delete_transient( self::BALANCE_CACHE );
		return self::status();
	}

	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) || ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( 'digitalisimo-ia' ) ) ) {
			return;
		}
		wp_register_ability_category( 'digitalisimo-ia', array( 'label' => 'DIGITALÍSIMO IA Tools', 'description' => 'Funciones de IA Tools de este sitio.' ) );
	}

	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$status = array(
			'type'       => 'object',
			'properties' => array(
				'connected'    => array( 'type' => 'boolean' ),
				'source'       => array( 'type' => 'string' ),
				'core'         => array( 'type' => 'string' ),
				'app_id'       => array( 'type' => 'string' ),
				'api_key'      => array( 'type' => 'string', 'description' => 'Sólo el principio de la clave.' ),
				'balance'      => array( 'type' => array( 'object', 'null' ) ),
				'last_error'   => array( 'type' => array( 'object', 'null' ) ),
				'last_ok'      => array( 'type' => 'string' ),
				'recharge_url' => array( 'type' => 'string' ),
			),
		);
		if ( ! ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::STATUS_ABILITY ) ) ) {
			wp_register_ability(
				self::STATUS_ABILITY,
				array(
					'label'               => 'Estado del saldo de IA de DIGITALÍSIMO',
					'description'         => 'Si la IA de este sitio usa el saldo de DIGITALÍSIMO (conexión a Core), el saldo que devuelve Core en créditos, el último error y la página de recarga. Sólo lectura: nunca devuelve la clave completa.',
					'category'            => 'digitalisimo-ia',
					'input_schema'        => array( 'type' => 'object', 'default' => array(), 'properties' => array(), 'additionalProperties' => false ),
					'output_schema'       => $status,
					'execute_callback'    => array( __CLASS__, 'ability_status' ),
					'permission_callback' => array( __CLASS__, 'can_read' ),
					'meta'                => array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) ),
				)
			);
		}
		if ( ! ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::CONNECTION_ABILITY ) ) ) {
			wp_register_ability(
				self::CONNECTION_ABILITY,
				array(
					'label'               => 'Conectar o quitar el saldo de IA de DIGITALÍSIMO',
					'description'         => 'Administración de DIGITALÍSIMO: `connect` pone la conexión a Core de este sitio (URL de Core, app_id de IA Tools y API key del workspace del cliente; se comprueba con Core antes de guardarla) y desde ese momento toda la IA del sitio usa el saldo de DIGITALÍSIMO; `disconnect` la quita y el sitio vuelve a sus claves. Si la conexión está en wp-config, no se cambia por aquí.',
					'category'            => 'digitalisimo-ia',
					'input_schema'        => array(
						'type'                 => 'object',
						'required'             => array( 'action' ),
						'properties'           => array(
							'action'       => array( 'type' => 'string', 'enum' => array( 'connect', 'disconnect' ) ),
							'url'          => array( 'type' => 'string', 'description' => 'Origen de Core, https.' ),
							'app_id'       => array( 'type' => 'string', 'description' => 'Id de la app IA Tools en Core.' ),
							'api_key'      => array( 'type' => 'string', 'description' => 'API key del workspace del cliente. No se devuelve nunca.' ),
							'recharge_url' => array( 'type' => 'string', 'description' => 'Página de recarga (opcional, https).' ),
						),
						'additionalProperties' => false,
					),
					'output_schema'       => $status,
					'execute_callback'    => array( __CLASS__, 'ability_connection' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'meta'                => array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) ),
				)
			);
		}
	}

	public static function can_read( $input = null ) {
		return is_user_logged_in() && current_user_can( 'manage_options' );
	}

	/** Poner o quitar la conexión: quien administra el sitio (en una red, quien administra la red). */
	public static function can_manage( $input = null ) {
		return is_user_logged_in() && current_user_can( is_multisite() ? 'manage_network_options' : 'manage_options' );
	}

	public static function ability_status( $input = null ) {
		return self::status();
	}

	public static function ability_connection( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		return 'disconnect' === ( $input['action'] ?? '' ) ? self::disconnect() : self::connect( $input );
	}

	public static function server_tools( $tools ) {
		$tools = is_array( $tools ) ? $tools : array();
		if ( function_exists( 'wp_register_ability' ) ) {
			foreach ( array( self::STATUS_ABILITY, self::CONNECTION_ABILITY ) as $name ) {
				if ( ! in_array( $name, $tools, true ) ) {
					$tools[] = $name;
				}
			}
		}
		return $tools;
	}

	/**
	 * `wp digitalisimo-ia creditos estado|conectar|desconectar [--url=] [--app=] [--clave=] [--recarga=]`.
	 * La clave nunca se imprime.
	 */
	public static function cli( $args, $assoc ) {
		$what  = (string) ( $args[0] ?? 'estado' );
		$assoc = is_array( $assoc ) ? $assoc : array();
		if ( 'conectar' === $what ) {
			$result = self::connect( array( 'url' => $assoc['url'] ?? '', 'app_id' => $assoc['app'] ?? '', 'api_key' => $assoc['clave'] ?? '', 'recharge_url' => $assoc['recarga'] ?? '' ) );
		} elseif ( 'desconectar' === $what ) {
			$result = self::disconnect();
		} else {
			$result = self::status();
		}
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
			return;
		}
		WP_CLI::success( $result['connected'] ? 'La IA de este sitio usa el saldo de DIGITALÍSIMO.' : 'Este sitio no está conectado al saldo de DIGITALÍSIMO.' );
		WP_CLI::line( (string) wp_json_encode( $result ) );
	}
}
