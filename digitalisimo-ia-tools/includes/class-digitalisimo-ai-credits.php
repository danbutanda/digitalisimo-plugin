<?php
defined( 'ABSPATH' ) || exit;

/**
 * «Créditos DIGITALÍSIMO» (D-0041 del cerebro: los créditos viven en Core y ninguna app lleva su propio monedero).
 *
 * Con la conexión a Core (URL de Core, API key y workspace del cliente, app_id de IA Tools en Core), TODA la IA de IA
 * Tools va a Core con el perfil que fija DIGITALÍSIMO para cada uso, nunca con claves de proveedor: el texto de los
 * perfiles de uso y el Asistente por `POST /ai/generate`; las imágenes por `POST /ai/operations` (docs/ai-integration.md
 * de Core). Core cobra en créditos cuando la app tiene `ai_billing = credits` y, sin saldo, responde
 * `402 insufficient_credits` sin llamar al proveedor (docs/credits.md §5): aquí es «Se acabó tu saldo de IA» con el botón
 * de recarga, y nunca se cae a una clave de proveedor ni a otro modelo.
 *
 * IA Tools no guarda saldo, ledger ni paquetes: el saldo se le pregunta a Core (`GET /credits/wallets`) y se muestra tal
 * cual, en créditos con la precisión que Core declara (`units_per_credit`). La UI representa; no calcula.
 *
 * La conexión la ponemos nosotros y sólo nosotros (revisión crítica de ia/creditos-core): las constantes de wp-config
 * (DIGITALISIMO_CORE_URL, DIGITALISIMO_CORE_API_KEY, DIGITALISIMO_CORE_APP_ID y DIGITALISIMO_CORE_WORKSPACE_ID; en un
 * sitio individual, mandan) o WP-CLI (`wp digitalisimo-ia creditos conectar`, con la clave por STDIN o por la variable de
 * entorno DIGITALISIMO_CORE_API_KEY). No hay habilidad MCP ni REST que la escriba. Core sólo puede estar en un host de la
 * lista fija (ALLOWED_HOSTS, ampliable con DIGITALISIMO_CORE_ALLOWED_HOSTS) y todas las peticiones van con
 * wp_safe_remote_* sin redirecciones. La API key nunca sale completa.
 *
 * La conexión queda atada al dominio con el que se puso y deja un rastro (TRACE): si falta, no valida o el dominio cambió,
 * el sitio sigue en modo créditos pero «roto»: la IA se corta con un error claro, nunca cae en silencio a las claves de
 * proveedor. Sólo `desconectar` (WP-CLI) devuelve el sitio a como estaba. Sin conexión ni rastro, nada cambia.
 */
final class Digitalisimo_AI_Credits {
	const OPTION        = 'digitalisimo_ai_credits';
	const TRACE         = 'digitalisimo_ai_credits_trace';
	const STATE         = 'digitalisimo_ai_credits_state';
	/** Contadores del chatbot público (transients que se suben con un UPDATE atómico): por día y por IP y hora. */
	const CHATBOT_DAY   = 'dgai_chat_d_';
	const CHATBOT_IP    = 'dgai_chat_h_';
	const BALANCE_CACHE = 'digitalisimo_ai_credits_balance';
	const BALANCE_TTL   = 60;
	/** Un error de Core al pedir el saldo se recuerda este tiempo: «Uso de IA» no espera a Core en cada carga. */
	const ERROR_TTL     = 300;
	/** El estado (último error y último éxito) se reescribe como mucho cada tanto, no en cada llamada. */
	const STATE_EVERY   = 300;
	const URL_CONSTANT       = 'DIGITALISIMO_CORE_URL';
	const KEY_CONSTANT       = 'DIGITALISIMO_CORE_API_KEY';
	const APP_CONSTANT       = 'DIGITALISIMO_CORE_APP_ID';
	const WORKSPACE_CONSTANT = 'DIGITALISIMO_CORE_WORKSPACE_ID';
	const HOSTS_CONSTANT     = 'DIGITALISIMO_CORE_ALLOWED_HOSTS';
	const RECHARGE_CONSTANT  = 'DIGITALISIMO_AI_RECHARGE_URL';
	const CHATBOT_CONSTANT   = 'DIGITALISIMO_AI_CHATBOT_DAILY';
	const CHATBOT_IP_CONSTANT = 'DIGITALISIMO_AI_CHATBOT_HOURLY_IP';
	/** La variable de entorno con la que WP-CLI recibe la clave (o por STDIN). */
	const KEY_ENV            = 'DIGITALISIMO_CORE_API_KEY';
	/** Hosts donde puede estar Core. */
	const ALLOWED_HOSTS = array( 'core.digitalisimo.net' );
	/** La página de paquetes de saldo de IA en digitalisimo.lat (se le suma ?sitio=<dominio del sitio>). */
	const DEFAULT_RECHARGE = 'https://digitalisimo.lat/saldo-de-ia/';
	/** Respuestas del chatbot público por día y sitio con el saldo de DIGITALÍSIMO (tope de uso, no monedero). */
	const CHATBOT_DAILY    = 300;
	/** Respuestas del chatbot público por hora y por IP: una sola IP no agota el tope de todos. */
	const CHATBOT_HOURLY_IP = 30;
	const API_PATH         = '/api/v1';
	/** Tope de una imagen descargada de Core (el mismo de su descarga de archivos). */
	const MAX_IMAGE_BYTES  = 20971520;
	const NO_CREDITS_CODE  = 'digitalisimo_ai_no_credits';
	const NO_CREDITS       = 'Se acabó tu saldo de IA. Recarga saldo para seguir usando la IA de tu sitio.';
	const QUOTA            = 'Llegaste al límite de uso de IA de tu plan en este periodo. Pídele a DIGITALÍSIMO que lo amplíe.';
	const ENTITLEMENT      = 'Tu plan no incluye esta función de IA. Pídele a DIGITALÍSIMO que la active.';
	const UNAVAILABLE      = 'La IA de DIGITALÍSIMO no respondió esta vez. Intenta de nuevo en unos minutos.';
	const REJECTED         = 'La IA de DIGITALÍSIMO no reconoce la conexión de este sitio. Avisa a DIGITALÍSIMO para que la revise.';
	const BROKEN           = 'La IA de DIGITALÍSIMO de este sitio está desconectada. Avisa a DIGITALÍSIMO para que la revise.';
	const CHATBOT_LIMIT    = 'El chat no está disponible por hoy. Vuelve a intentarlo mañana.';
	const CHATBOT_IP_LIMIT = 'Hiciste muchas preguntas seguidas. Vuelve a intentarlo en una hora.';
	const IMAGE_LOST       = 'No pudimos traer la imagen que se generó. Vuelve a generarla.';
	/**
	 * Core todavía no ejecuta herramientas (docs/ai.md de Core: tool calling pendiente; `/ai/generate` no acepta `tools` y
	 * su respuesta no trae llamadas). Mientras sea false, el Asistente con herramientas no gasta una llamada.
	 */
	const TOOLS_READY = false;
	const NO_TOOLS    = 'El Asistente IA todavía no puede hacer cambios en tu sitio con el saldo de IA de DIGITALÍSIMO. Pídele a DIGITALÍSIMO que lo active.';
	const STATUS_ABILITY = 'digitalisimo-ia/credits-status';
	/** Perfil de Core para cada uso de IA Tools (se declaran en Core con `PUT /platform/apps/{app}/ai/profiles/{perfil}`). */
	const PROFILES = array( 'chatbot' => 'chatbot', 'content' => 'content', 'seo' => 'seo', 'ecommerce' => 'ecommerce', 'automation' => 'automation', 'assistant' => 'assistant', 'images' => 'images' );

	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
		add_filter( 'elementor/mcp/server/tools', array( __CLASS__, 'server_tools' ) );
		add_action( 'network_admin_notices', array( __CLASS__, 'network_notice' ) );
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			WP_CLI::add_command( 'digitalisimo-ia creditos', array( __CLASS__, 'cli' ) );
		}
	}

	/* ---------------- La conexión ---------------- */

	/** ¿Hay alguna constante de la conexión en wp-config? */
	private static function any_constant() {
		foreach ( array( self::URL_CONSTANT, self::KEY_CONSTANT, self::APP_CONSTANT, self::WORKSPACE_CONSTANT ) as $name ) {
			if ( defined( $name ) ) {
				return true;
			}
		}
		return false;
	}

	/** ¿Mandan las constantes de wp-config? Sólo en un sitio individual: en una red cada sitio se conecta con WP-CLI. */
	private static function constants_apply() {
		return ! is_multisite() && self::any_constant();
	}

	/** En una red con las constantes en wp-config: se ignoran, y quien administra la red lo sabe. */
	public static function network_notice() {
		if ( ! is_multisite() || ! self::any_constant() || ! current_user_can( 'manage_network_options' ) ) {
			return;
		}
		echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( 'DIGITALÍSIMO IA Tools: la conexión con Core en una red se pone por sitio con WP-CLI (wp --url=<sitio> digitalisimo-ia creditos conectar). Las constantes DIGITALISIMO_CORE_* de wp-config no se usan en una red.' ) . '</p></div>';
	}

	/** El dominio actual del sitio (al que queda atada la conexión). */
	private static function home_host() {
		return strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
	}

	/**
	 * La conexión de este sitio (sólo para el servidor: lleva la clave): `state` ('off', 'on' o 'broken'), `problem` (el
	 * motivo, sin secretos), `source` ('wp-config', 'wp-cli' o ''), `url` (Core, con su prefijo de ruta), `key`, `app_id`,
	 * `workspace`, `recharge` y `chatbot_daily`.
	 */
	private static function settings() {
		$out   = array( 'state' => 'off', 'problem' => '', 'source' => '', 'url' => '', 'key' => '', 'app_id' => '', 'workspace' => '', 'recharge' => '', 'chatbot_daily' => 0 );
		$trace = get_option( self::TRACE, array() );
		$trace = is_array( $trace ) ? $trace : array();
		$raw   = null;
		if ( self::constants_apply() ) {
			// En un sitio individual, wp-config manda; incompletas o inválidas, cortan.
			$raw           = array( 'url' => defined( self::URL_CONSTANT ) ? constant( self::URL_CONSTANT ) : '', 'key' => defined( self::KEY_CONSTANT ) ? constant( self::KEY_CONSTANT ) : '', 'app_id' => defined( self::APP_CONSTANT ) ? constant( self::APP_CONSTANT ) : '', 'workspace' => defined( self::WORKSPACE_CONSTANT ) ? constant( self::WORKSPACE_CONSTANT ) : '' );
			$out['source'] = 'wp-config';
		} else {
			$option = get_option( self::OPTION, false );
			if ( is_array( $option ) ) {
				$raw           = $option;
				$out['source'] = 'wp-cli';
			}
		}
		if ( null === $raw ) {
			// En una red, las constantes de wp-config se ignoran (aviso al administrador de la red: network_notice()), también
			// el rastro que dejaron.
			if ( $trace && ! ( is_multisite() && 'wp-config' === ( $trace['source'] ?? '' ) ) ) {
				$out['state']   = 'broken';
				$out['problem'] = 'La conexión se perdió (estuvo conectado y ya no está). Reconecta con WP-CLI o desconecta.';
			}
			return $out;
		}
		$clean = array( 'url' => self::clean_url( $raw['url'] ?? '' ), 'key' => self::clean_key( $raw['key'] ?? '' ), 'app_id' => self::clean_id( $raw['app_id'] ?? '' ), 'workspace' => self::clean_id( $raw['workspace'] ?? '' ) );
		$out   = array_merge( $out, $clean, array( 'recharge' => (string) ( $raw['recharge'] ?? '' ), 'chatbot_daily' => max( 0, (int) ( $raw['chatbot_daily'] ?? 0 ) ) ) );
		if ( in_array( '', $clean, true ) ) {
			$out['state']   = 'broken';
			$out['problem'] = 'wp-config' === $out['source'] ? 'Las constantes de wp-config de la conexión están incompletas o no son válidas.' : 'La conexión guardada no es válida.';
			return $out;
		}
		$home = self::home_host();
		if ( 'wp-config' === $out['source'] && empty( $trace['home'] ) ) {
			// Primera vez con las constantes: queda atada al dominio de hoy.
			update_option( self::TRACE, array( 'home' => $home, 'source' => 'wp-config', 'at' => gmdate( 'Y-m-d H:i:s' ) ), false );
			$trace = array( 'home' => $home );
		}
		if ( ( $trace['home'] ?? '' ) !== $home ) {
			$out['state']   = 'broken';
			$out['problem'] = 'El dominio del sitio cambió desde que se conectó: reconecta con WP-CLI.';
			return $out;
		}
		$out['state'] = 'on';
		return $out;
	}

	/** ¿Está el sitio en modo créditos (conectado o con la conexión rota)? Entonces nunca usa claves de proveedor. */
	public static function connected() {
		return 'off' !== self::settings()['state'];
	}

	/** ¿Se puede llamar a Core (conexión válida)? */
	public static function ready() {
		return 'on' === self::settings()['state'];
	}

	private static function broken() {
		return new WP_Error( 'digitalisimo_ai_credits_broken', self::BROKEN, array( 'status' => 503 ) );
	}

	/** Los hosts admitidos para Core: la lista fija más la constante DIGITALISIMO_CORE_ALLOWED_HOSTS. */
	private static function allowed_hosts() {
		$extra = defined( self::HOSTS_CONSTANT ) ? constant( self::HOSTS_CONSTANT ) : array();
		$extra = is_array( $extra ) ? $extra : explode( ',', (string) $extra );
		return array_values( array_filter( array_map( 'strtolower', array_map( 'trim', array_merge( self::ALLOWED_HOSTS, $extra ) ) ), 'strlen' ) );
	}

	/**
	 * La base de Core (https, host de la lista, sin usuario, puerto ajeno, consulta ni fragmento; con su prefijo de ruta y
	 * sin /api/v1), o '' si no vale.
	 */
	private static function clean_url( $url ) {
		$url = trim( (string) $url );
		if ( ! preg_match( '#^https://([A-Za-z0-9.-]+)(?::443)?((?:/[A-Za-z0-9._~-]+)*)/?$#', $url, $m ) ) {
			return '';
		}
		$host = strtolower( $m[1] );
		$path = $m[2];
		if ( ! in_array( $host, self::allowed_hosts(), true ) || preg_match( '#/\.{1,2}(/|$)#', $path ) ) {
			return '';
		}
		if ( self::API_PATH === substr( $path, -strlen( self::API_PATH ) ) ) {
			$path = substr( $path, 0, -strlen( self::API_PATH ) );
		}
		return 'https://' . $host . $path;
	}

	private static function clean_key( $key ) {
		$key = trim( (string) $key );
		return preg_match( '/^[A-Za-z0-9._~+\/=-]{16,512}$/', $key ) ? $key : '';
	}

	private static function clean_id( $id ) {
		$id = trim( (string) $id );
		return preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $id ) ? $id : '';
	}

	/** La API key de Core, sólo para borrarla de los textos (Digitalisimo_AI_Assistant_Tools::scrub()). */
	public static function secret() {
		return self::settings()['key'];
	}

	private static function key_hint( $key ) {
		return '' !== $key ? substr( $key, 0, 8 ) . '…' : '';
	}

	/**
	 * La página de recarga con el dominio del sitio (`sitio=<host>`), para que la compra en el carrito de digitalisimo.lat
	 * sepa a qué sitio cargar el saldo: constante de wp-config, la que se puso con WP-CLI o la de fábrica. Los parámetros y
	 * el fragmento que ya traiga se conservan.
	 */
	public static function recharge_url() {
		$url = defined( self::RECHARGE_CONSTANT ) ? (string) constant( self::RECHARGE_CONSTANT ) : (string) self::settings()['recharge'];
		$url = (string) apply_filters( 'digitalisimo_ai_recharge_url', '' !== $url ? $url : self::DEFAULT_RECHARGE );
		$url = preg_match( '#^https://[^\s"<>]+$#', $url ) ? $url : self::DEFAULT_RECHARGE;
		$hash = '';
		if ( false !== ( $at = strpos( $url, '#' ) ) ) {
			$hash = substr( $url, $at );
			$url  = substr( $url, 0, $at );
		}
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . 'sitio=' . urlencode( self::home_host() ) . $hash;
	}

	/** El perfil de Core para un uso de IA Tools (el de contenido si no tiene uno propio). */
	public static function profile( $feature ) {
		$feature = sanitize_key( (string) $feature );
		$profile = (string) apply_filters( 'digitalisimo_ai_credits_profile', self::PROFILES[ $feature ] ?? self::PROFILES['content'], $feature );
		return preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $profile ) ? $profile : self::PROFILES['content'];
	}

	/**
	 * Topes del chatbot público con el saldo de DIGITALÍSIMO (límites de uso, no monedero): por IP y hora
	 * (DIGITALISIMO_AI_CHATBOT_HOURLY_IP, CHATBOT_HOURLY_IP de fábrica) y por día y sitio (DIGITALISIMO_AI_CHATBOT_DAILY o
	 * `--chatbot-diario`, CHATBOT_DAILY de fábrica). `true` si cabe; si no, el WP_Error para el visitante. Con la conexión
	 * rota no cuenta nada (la IA se corta de todos modos).
	 */
	public static function chatbot_allow() {
		if ( ! self::ready() ) {
			return true;
		}
		$per_ip = defined( self::CHATBOT_IP_CONSTANT ) ? (int) constant( self::CHATBOT_IP_CONSTANT ) : 0;
		$per_ip = $per_ip > 0 ? $per_ip : self::CHATBOT_HOURLY_IP;
		$daily  = defined( self::CHATBOT_CONSTANT ) ? (int) constant( self::CHATBOT_CONSTANT ) : (int) self::settings()['chatbot_daily'];
		$daily  = $daily > 0 ? $daily : self::CHATBOT_DAILY;
		$ip     = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sólo se usa su hash.
		if ( self::bump( self::CHATBOT_IP . md5( $ip ) . '_' . gmdate( 'YmdH' ), HOUR_IN_SECONDS ) > $per_ip ) {
			return new WP_Error( 'chat_ip_limit', self::CHATBOT_IP_LIMIT, array( 'status' => 429 ) );
		}
		if ( self::bump( self::CHATBOT_DAY . gmdate( 'Ymd' ), DAY_IN_SECONDS ) > $daily ) {
			return new WP_Error( 'chat_daily_limit', self::CHATBOT_LIMIT, array( 'status' => 429 ) );
		}
		return true;
	}

	/**
	 * Sube un contador y devuelve su valor, de forma atómica (dos visitantes a la vez no se pisan): el contador es un
	 * transient (WordPress borra los vencidos) que se crea o se incrementa con un solo INSERT … ON DUPLICATE KEY UPDATE.
	 */
	private static function bump( $name, $ttl ) {
		global $wpdb;
		$option = '_transient_' . $name;
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", '_transient_timeout_' . $name, (string) ( time() + (int) $ttl ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no') ON DUPLICATE KEY UPDATE option_value = option_value + 1", $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( $option, 'options' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/* ---------------- Llamadas a Core ---------------- */

	private static function headers( array $s, $json, $accept = 'application/json' ) {
		$headers = array( 'Authorization' => 'ApiKey ' . $s['key'], 'X-App-Id' => $s['app_id'], 'X-Workspace-Id' => $s['workspace'], 'Accept' => $accept );
		if ( $json ) {
			$headers['Content-Type'] = 'application/json';
		}
		return $headers;
	}

	/** Una clave de idempotencia nueva (la misma en el reintento de una misma petición). */
	private static function idempotency_key() {
		return function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Una petición a Core: `code`, `data` (JSON), `raw` y `response`, o WP_Error de red. Siempre «segura»
	 * (wp_safe_remote_*, reject_unsafe_urls) y sin redirecciones: la clave no se va a otro sitio. Un POST lleva
	 * Idempotency-Key y, ante un error de red, se repite UNA vez con la misma clave (Core no cobra dos veces).
	 */
	private static function request( $path, $body = null, $timeout = 30, $s = null, array $extra = array() ) {
		$s    = is_array( $s ) ? $s : self::settings();
		$url  = 0 === strpos( $path, 'https://' ) ? $path : $s['url'] . self::API_PATH . $path;
		$args = $extra + array( 'timeout' => $timeout, 'redirection' => 0, 'reject_unsafe_urls' => true, 'headers' => self::headers( $s, null !== $body, false !== strpos( $url, self::API_PATH . '/storage/' ) ? '*/*' : 'application/json' ) );
		if ( null !== $body ) {
			$args['headers']['Idempotency-Key'] = self::idempotency_key();
			$args['body']                       = wp_json_encode( $body );
			$response                           = wp_safe_remote_post( $url, $args );
			if ( self::connection_error( $response ) ) {
				$response = wp_safe_remote_post( $url, $args );
			}
		} else {
			$response = wp_safe_remote_get( $url, $args );
		}
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );
		return array( 'code' => (int) wp_remote_retrieve_response_code( $response ), 'data' => is_array( $data ) ? $data : array(), 'raw' => $raw, 'response' => $response );
	}

	/**
	 * ¿No llegó a conectar? (no resolvió el nombre, conexión rechazada o que no se abrió a tiempo, TLS). Sólo eso se
	 * reintenta: un tiempo agotado leyendo la respuesta pudo haber llegado a Core, y una respuesta (también un 409
	 * «en curso») ya es de Core.
	 */
	private static function connection_error( $response ) {
		if ( ! is_wp_error( $response ) ) {
			return false;
		}
		$message = (string) $response->get_error_message();
		return (bool) preg_match( '/cURL error (6|7|35)\b|Could not resolve|Failed to connect|Connection refused|Connection timed out|Resolving timed out/i', $message );
	}

	/** El código de error de Core: el del sobre de la IA (`error.code`) o el genérico. */
	private static function error_code( array $data ) {
		$code = $data['error']['code'] ?? ( $data['code'] ?? '' );
		return is_string( $code ) ? substr( sanitize_key( $code ), 0, 64 ) : '';
	}

	/** Lo que se le dice a la persona por un error de Core. */
	private static function fail( $code, $status, $request_id = '' ) {
		self::remember_error( $code, $status, $request_id );
		if ( 'insufficient_credits' === $code ) {
			return new WP_Error( self::NO_CREDITS_CODE, self::NO_CREDITS, array( 'status' => 402, 'recharge_url' => self::recharge_url() ) );
		}
		if ( 'quota_exceeded' === $code ) {
			return new WP_Error( 'digitalisimo_ai_quota', self::QUOTA, array( 'status' => 402 ) );
		}
		if ( 'entitlement_required' === $code ) {
			return new WP_Error( 'digitalisimo_ai_entitlement', self::ENTITLEMENT, array( 'status' => 402 ) );
		}
		if ( in_array( (int) $status, array( 401, 403 ), true ) ) {
			return new WP_Error( 'digitalisimo_ai_core_rejected', self::REJECTED, array( 'status' => 502 ) );
		}
		return new WP_Error( 'digitalisimo_ai_core', self::UNAVAILABLE, array( 'status' => 502 ) );
	}

	private static function state() {
		$state = get_option( self::STATE, array() );
		return is_array( $state ) ? $state : array();
	}

	/** ¿Pasó STATE_EVERY desde esta marca? (una marca que no es fecha cuenta como reciente). */
	private static function stale( $at ) {
		$time = is_string( $at ) && preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $at ) ? strtotime( $at . ' UTC' ) : false;
		return '' === (string) $at || ( false !== $time && time() - $time >= self::STATE_EVERY );
	}

	/** El último error, sin reescribir la opción si es el mismo de hace menos de STATE_EVERY. */
	private static function remember_error( $code, $status, $request_id = '' ) {
		$state = self::state();
		$last  = is_array( $state['last_error'] ?? null ) ? $state['last_error'] : array();
		if ( ( $last['code'] ?? null ) === (string) $code && ! self::stale( $last['at'] ?? '' ) ) {
			return;
		}
		$state['last_error'] = array( 'code' => (string) $code, 'status' => (int) $status, 'request_id' => substr( sanitize_text_field( (string) $request_id ), 0, 80 ), 'at' => gmdate( 'Y-m-d H:i:s' ) );
		update_option( self::STATE, $state, false );
	}

	private static function remember_ok() {
		$state = self::state();
		if ( ! self::stale( $state['last_ok'] ?? '' ) ) {
			return;
		}
		$state['last_ok'] = gmdate( 'Y-m-d H:i:s' );
		update_option( self::STATE, $state, false );
	}

	/**
	 * Una generación síncrona: `messages` en el formato de Core. `$args`: `max_output_tokens`, `temperature`, `timeout`,
	 * `feature` (para «Uso de IA»). Devuelve `text`, `content`, `usage`, `finish_reason` y `request_id`, o WP_Error.
	 */
	public static function generate( $profile, array $messages, array $args = array() ) {
		if ( ! self::ready() ) {
			return self::broken();
		}
		$body = array( 'app_id' => self::settings()['app_id'], 'profile' => (string) $profile, 'messages' => array_values( $messages ) );
		foreach ( array( 'max_output_tokens' => 'intval', 'temperature' => 'floatval' ) as $key => $cast ) {
			if ( isset( $args[ $key ] ) && $args[ $key ] > 0 ) {
				$body[ $key ] = $cast( $args[ $key ] );
			}
		}
		$result = self::request( '/ai/generate', $body, (int) ( $args['timeout'] ?? 60 ) );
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
	 * Un paso del Asistente por Core (lo llama chat() de Digitalisimo_AI_Assistant_Model), con la misma forma que
	 * normalize(). Sin herramientas en Core (TOOLS_READY), un paso con herramientas no sale: nunca a un proveedor.
	 */
	public static function assistant_chat( array $target, $system, array $messages, array $tools ) {
		if ( ! self::ready() ) {
			return self::broken();
		}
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
	 * Una imagen por Core: `POST /ai/operations` con el perfil de imágenes (con Idempotency-Key), se consulta con esperas
	 * cortas hasta un tope de unos 90 s (al rendirse, `POST /ai/operations/{id}/cancel`) y se descarga el archivo que Core
	 * guardó en su Storage (sólo de Core, con su prefijo de ruta; PNG, JPEG o WebP de verdad y hasta MAX_IMAGE_BYTES).
	 * `$resume` (por persona y artículo) más el hash de `$fingerprint` (lo que pidió la persona y el tamaño; de fábrica,
	 * el prompt) forman la clave (resume_key()) que guarda la operación y el archivo: si la descarga falla por algo
	 * pasajero, o si cancelar falla por red, el siguiente intento con lo mismo la retoma (o la cancela) sin generar otra
	 * imagen; un prompt distinto nunca recibe la imagen de otro. Un fallo que no se arregla reintentando (404/410, un tipo
	 * o un tamaño que no se admiten, una operación que Core ya no conoce) la olvida. Devuelve `bytes`, `media_type`,
	 * `usage` y `resume`, o WP_Error. La imagen no cuenta en «Uso de IA» como hecha hasta image_done(). Espera ajustable
	 * con `digitalisimo_ai_credits_poll` (`interval`, `tries`, `deadline`).
	 */
	public static function image( $prompt, $resume = '', $fingerprint = null ) {
		if ( ! self::ready() ) {
			return self::broken();
		}
		$resume  = self::resume_key( $resume, null === $fingerprint ? (string) $prompt : (string) $fingerprint );
		$s       = self::settings();
		$profile = self::profile( 'images' );
		$args    = array( 'feature' => 'images' );
		$job     = '' !== $resume ? get_transient( $resume ) : false;
		$job     = is_array( $job ) ? $job : array();
		if ( empty( $job['op'] ) ) {
			$created = self::request( '/ai/operations', array( 'app_id' => $s['app_id'], 'profile' => $profile, 'messages' => array( array( 'role' => 'user', 'content' => (string) $prompt ) ) ), 15, $s );
			delete_transient( self::BALANCE_CACHE );
			if ( is_wp_error( $created ) ) {
				self::record( $profile, $args, array(), 0, true );
				return self::fail( (string) $created->get_error_code(), 0 );
			}
			if ( $created['code'] < 200 || $created['code'] >= 300 || ! preg_match( '/^[A-Za-z0-9-]{1,64}$/', (string) ( $created['data']['id'] ?? '' ) ) ) {
				self::record( $profile, $args, array(), $created['code'], true );
				return self::fail( self::error_code( $created['data'] ), $created['code'], (string) ( $created['data']['error']['request_id'] ?? '' ) );
			}
			$job = array( 'op' => (string) $created['data']['id'] );
			$op  = $created['data'];
			self::keep( $resume, $job );
		} else {
			$op = array( 'id' => $job['op'], 'status' => empty( $job['file'] ) ? 'queued' : 'succeeded' );
		}
		$usage = array();
		if ( empty( $job['file'] ) ) {
			$poll  = (array) apply_filters( 'digitalisimo_ai_credits_poll', array( 'interval' => 3, 'tries' => 30, 'deadline' => 90 ) );
			$until = time() + max( 1, (int) ( $poll['deadline'] ?? 90 ) );
			for ( $try = 0; ! in_array( $op['status'] ?? '', array( 'succeeded', 'failed', 'cancelled' ), true ) && $try < max( 1, (int) ( $poll['tries'] ?? 30 ) ) && time() < $until; $try++ ) {
				if ( (int) ( $poll['interval'] ?? 3 ) > 0 ) {
					sleep( (int) $poll['interval'] );
				}
				$read = self::request( '/ai/operations/' . rawurlencode( $job['op'] ), null, 10, $s );
				if ( ! is_wp_error( $read ) && in_array( $read['code'], array( 404, 410 ), true ) ) {
					// Core ya no conoce la operación (vieja o de otra conexión): no hay nada que retomar.
					self::forget( $resume );
					self::record( $profile, $args, array(), $read['code'], true );
					self::remember_error( 'operation_gone', $read['code'] );
					return new WP_Error( 'digitalisimo_ai_core_image', self::IMAGE_LOST, array( 'status' => 502 ) );
				}
				if ( ! is_wp_error( $read ) && $read['code'] >= 200 && $read['code'] < 300 ) {
					$op = $read['data'];
				}
			}
			$usage = is_array( $op['usage'] ?? null ) ? $op['usage'] : array();
			if ( ! in_array( $op['status'] ?? '', array( 'succeeded', 'failed', 'cancelled' ), true ) ) {
				// Se agotó la espera: que Core no siga trabajando (ni cobrando) una imagen que nadie va a recoger.
				// Si cancelar no llega a Core, la operación se guarda para cancelarla o recogerla en el siguiente intento.
				$cancel = self::request( '/ai/operations/' . rawurlencode( $job['op'] ) . '/cancel', array(), 10, $s );
				if ( ! is_wp_error( $cancel ) && $cancel['code'] >= 200 && $cancel['code'] < 300 ) {
					self::forget( $resume );
				}
				self::record( $profile, $args, $usage, 0, true );
				return self::fail( 'timeout', 0 );
			}
			if ( 'succeeded' !== $op['status'] ) {
				self::forget( $resume );
				self::record( $profile, $args, $usage, 200, true );
				return self::fail( is_array( $op['error'] ?? null ) ? self::error_code( $op ) : 'cancelled', 200 );
			}
			$file = null;
			foreach ( (array) ( $op['content'] ?? array() ) as $part ) {
				if ( is_array( $part ) && 'file' === ( $part['type'] ?? '' ) && ( 'image' === ( $part['modality'] ?? '' ) || 0 === strpos( (string) ( $part['media_type'] ?? '' ), 'image/' ) ) ) {
					$file = $part;
					break;
				}
			}
			$url = $file ? self::core_file_url( (string) ( $file['url'] ?? '' ), $s ) : '';
			if ( '' === $url ) {
				self::forget( $resume );
				self::record( $profile, $args, $usage, 200, true );
				self::remember_error( 'file_outside_core', 200 );
				return new WP_Error( 'digitalisimo_ai_core_image', self::UNAVAILABLE, array( 'status' => 502 ) );
			}
			$job['file']  = $url;
			$job['usage'] = $usage;
			self::keep( $resume, $job );
		}
		$usage = is_array( $job['usage'] ?? null ) ? $job['usage'] : $usage;
		$got   = self::request( $job['file'], null, 20, $s, array( 'limit_response_size' => self::MAX_IMAGE_BYTES + 1 ) );
		$type  = is_wp_error( $got ) ? '' : self::image_type( $got['raw'] );
		$code  = is_wp_error( $got ) ? 0 : $got['code'];
		if ( ! is_wp_error( $got ) && ( in_array( $code, array( 404, 410 ), true ) || ( $code >= 200 && $code < 300 && ( '' === $type || strlen( $got['raw'] ) > self::MAX_IMAGE_BYTES ) ) ) ) {
			// No se arregla reintentando (ya no está, no es una imagen admitida o es demasiado grande): se olvida.
			self::forget( $resume );
			self::record( $profile, $args, $usage, $code, true );
			self::remember_error( 'file_rejected', $code );
			return new WP_Error( 'digitalisimo_ai_core_image', self::IMAGE_LOST, array( 'status' => 502 ) );
		}
		if ( is_wp_error( $got ) || $code < 200 || $code >= 300 ) {
			// Pasajero: la operación ya se cobró, se recuerda para retomar la descarga y no cuenta como imagen hecha.
			self::record( $profile, $args, $usage, $code, true );
			return self::fail( is_wp_error( $got ) ? (string) $got->get_error_code() : 'file_download', $code );
		}
		self::remember_ok();
		return array( 'bytes' => $got['raw'], 'media_type' => $type, 'usage' => $usage, 'resume' => $resume );
	}

	/**
	 * La imagen quedó (o no) en el sitio: «Uso de IA» la cuenta como hecha sólo si quedó. En los dos casos se olvida la
	 * operación: si guardarla u optimizarla falló, retomarla daría el mismo fallo (y la persona recibe el error).
	 */
	public static function image_done( $resume, $ok, $image = array() ) {
		$usage = is_array( $image['usage'] ?? null ) ? $image['usage'] : array();
		self::record( self::profile( 'images' ), array( 'feature' => 'images' ), $usage, 200, ! $ok, $ok ? 1 : 0 );
		self::forget( (string) ( $image['resume'] ?? $resume ) );
	}

	/** La clave para retomar una imagen: la de la persona y el artículo más el hash de lo pedido (prompt y tamaño). */
	public static function resume_key( $resume, $fingerprint ) {
		return '' === (string) $resume ? '' : $resume . '_' . md5( (string) $fingerprint );
	}

	private static function keep( $resume, array $job ) {
		if ( '' !== (string) $resume ) {
			set_transient( $resume, $job, HOUR_IN_SECONDS );
		}
	}

	private static function forget( $resume ) {
		if ( '' !== (string) $resume ) {
			delete_transient( $resume );
		}
	}

	/** El tipo real de una imagen por sus primeros bytes (PNG, JPEG o WebP), o ''. */
	private static function image_type( $bytes ) {
		$bytes = (string) $bytes;
		if ( 0 === strncmp( $bytes, "\x89PNG\r\n\x1a\n", 8 ) ) {
			return 'image/png';
		}
		if ( 0 === strncmp( $bytes, "\xFF\xD8\xFF", 3 ) ) {
			return 'image/jpeg';
		}
		if ( 'RIFF' === substr( $bytes, 0, 4 ) && 'WEBP' === substr( $bytes, 8, 4 ) ) {
			return 'image/webp';
		}
		return '';
	}

	/**
	 * La URL de descarga de un archivo de Core: una ruta de su API (`/api/v1/storage/…`, que se sirve bajo el prefijo de
	 * ruta de Core) o una URL que empiece por la base de Core. Cualquier otra cosa, ''.
	 */
	private static function core_file_url( $url, array $s ) {
		$safe = '#^/api/v1/storage/[A-Za-z0-9._~/-]+$#';
		if ( 0 === strpos( $url, $s['url'] . '/' ) ) {
			$url = substr( $url, strlen( $s['url'] ) );
		}
		if ( ! preg_match( $safe, $url ) || preg_match( '#//|/\.{1,2}(/|$)#', $url ) ) {
			return '';
		}
		return $s['url'] . $url;
	}

	/** «Uso de IA»: lo medido por Core, cobrado en créditos (Digitalisimo_AI_Usage::record_core()). */
	private static function record( $profile, array $args, array $usage, $status, $is_error, $units = 0 ) {
		if ( class_exists( 'Digitalisimo_AI_Usage' ) && method_exists( 'Digitalisimo_AI_Usage', 'record_core' ) ) {
			Digitalisimo_AI_Usage::record_core( array( 'feature' => (string) ( $args['feature'] ?? '' ), 'profile' => (string) $profile, 'usage' => $usage, 'status' => (int) $status, 'is_error' => (bool) $is_error, 'units' => (int) $units ) );
		}
	}

	/* ---------------- Saldo ---------------- */

	/**
	 * El saldo que devuelve Core del monedero del workspace de la clave (exclusivo antes que compartido; nunca el que
	 * compartió un ancestro: elegir monedero es de Core, D-0041): `credits` (texto), `available_units`,
	 * `units_per_credit`, `reserved_units`, `expiring_soon_units`, `next_expiration_at` y `status`. En caché
	 * BALANCE_TTL segundos; un error, ERROR_TTL.
	 */
	public static function balance( $fresh = false ) {
		if ( ! self::ready() ) {
			return self::connected() ? self::broken() : new WP_Error( 'digitalisimo_ai_credits_off', 'Este sitio no usa el saldo de IA de DIGITALÍSIMO.' );
		}
		$cached = $fresh ? false : get_transient( self::BALANCE_CACHE );
		if ( is_array( $cached ) && isset( $cached['error'] ) ) {
			return new WP_Error( (string) $cached['error'], (string) $cached['message'] );
		}
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$result = self::wallets( self::settings() );
		if ( is_wp_error( $result ) ) {
			set_transient( self::BALANCE_CACHE, array( 'error' => $result->get_error_code(), 'message' => $result->get_error_message() ), self::ERROR_TTL );
		} else {
			set_transient( self::BALANCE_CACHE, $result, self::BALANCE_TTL );
		}
		return $result;
	}

	/** ¿Tiene la respuesta la forma de la lista de monederos de Core (`data` con `owner` y `balance` en unidades)? */
	private static function wallets_shape( array $data ) {
		if ( ! isset( $data['data'] ) || ! is_array( $data['data'] ) || array_values( $data['data'] ) !== $data['data'] ) {
			return false;
		}
		foreach ( $data['data'] as $wallet ) {
			if ( ! is_array( $wallet ) || ! is_array( $wallet['owner'] ?? null ) || ! is_string( $wallet['scope'] ?? null ) || ! is_array( $wallet['balance'] ?? null ) || ! is_int( $wallet['balance']['available_units'] ?? null ) || ! is_int( $wallet['balance']['units_per_credit'] ?? null ) ) {
				return false;
			}
		}
		return true;
	}

	private static function wallets( array $s ) {
		$result = self::request( '/credits/wallets', null, 8, $s );
		if ( is_wp_error( $result ) ) {
			return self::fail( (string) $result->get_error_code(), 0 );
		}
		if ( $result['code'] < 200 || $result['code'] >= 300 ) {
			return self::fail( self::error_code( $result['data'] ), $result['code'] );
		}
		if ( ! self::wallets_shape( $result['data'] ) ) {
			return self::fail( 'unexpected_response', $result['code'] );
		}
		$pick = null;
		foreach ( array( 'app', 'shared' ) as $scope ) {
			foreach ( $result['data']['data'] as $wallet ) {
				if ( $scope === $wallet['scope'] && 'workspace' === ( $wallet['owner']['kind'] ?? '' ) && (string) ( $wallet['owner']['workspace_id'] ?? '' ) === $s['workspace'] ) {
					$pick = $wallet;
					break 2;
				}
			}
		}
		$balance = $pick ? $pick['balance'] : array();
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
		if ( ! self::ready() ) {
			echo '<p>' . esc_html( self::BROKEN ) . '</p>';
		} elseif ( is_wp_error( $balance ) ) {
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
	 * tokens, modelos ni proveedores. `$uses`: Digitalisimo_AI_Usage_Store::credit_uses(); `$before_table`, lo que se pinta
	 * antes de la tabla (el selector de periodo de la página).
	 */
	public static function usage_page( array $uses, $label, $before_table = null ) {
		echo '<p class="digitalisimo-usage-lead">La IA de este sitio usa tu saldo de IA de DIGITALÍSIMO: el chatbot, el Asistente IA, la creación de contenido, las imágenes y lo demás.</p>';
		self::balance_box();
		if ( is_callable( $before_table ) ) {
			call_user_func( $before_table );
		}
		echo '<h2>' . esc_html( '¿En qué se usó? · ' . $label ) . '</h2><table class="widefat striped"><thead><tr><th>Función</th><th>Veces</th></tr></thead><tbody>';
		$rows = array_values( array_filter( $uses, function ( $row ) { return (int) ( $row['calls'] ?? 0 ) > 0; } ) );
		if ( ! $rows ) {
			echo '<tr><td colspan="2">Todavía no hay uso de IA en este periodo.</td></tr>';
		}
		foreach ( $rows as $row ) {
			$name = class_exists( 'Digitalisimo_AI_Usage' ) ? Digitalisimo_AI_Usage::feature_label( (string) ( $row['feature'] ?? '' ) ) : (string) ( $row['feature'] ?? '' );
			echo '<tr><td>' . esc_html( $name ) . '</td><td>' . esc_html( number_format( (int) $row['calls'], 0, '.', ',' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/* ---------------- Estado (MCP, sólo lectura) y administración (WP-CLI) ---------------- */

	/**
	 * El estado, sin la clave: `connected`, `ready`, `problem`, `source`, `core` (host), `url`, `app_id`, `workspace`,
	 * `api_key` (principio), `balance`, `last_error`, `last_ok`, `recharge_url`.
	 */
	public static function status( $with_balance = true ) {
		$s     = self::settings();
		$state = self::state();
		$bal   = null;
		if ( 'on' === $s['state'] && $with_balance ) {
			$b   = self::balance();
			$bal = is_wp_error( $b ) ? array( 'error' => $b->get_error_message() ) : $b;
		}
		return array(
			'connected'    => 'off' !== $s['state'],
			'ready'        => 'on' === $s['state'],
			'problem'      => $s['problem'],
			'source'       => $s['source'],
			'core'         => '' !== $s['url'] ? (string) wp_parse_url( $s['url'], PHP_URL_HOST ) : '',
			'url'          => $s['url'],
			'app_id'       => $s['app_id'],
			'workspace'    => $s['workspace'],
			'api_key'      => self::key_hint( $s['key'] ),
			'balance'      => $bal,
			'last_error'   => is_array( $state['last_error'] ?? null ) ? $state['last_error'] : null,
			'last_ok'      => (string) ( $state['last_ok'] ?? '' ),
			'recharge_url' => self::recharge_url(),
		);
	}

	/**
	 * Pone la conexión del sitio (opción sin autoload) después de comprobarla con Core: `GET /credits/wallets` con esa
	 * clave tiene que devolver la lista de monederos de Core. Con las constantes de wp-config (sitio individual) sólo se
	 * vuelve a comprobar y se ata al dominio actual. Sólo desde WP-CLI.
	 */
	private static function connect( array $in ) {
		if ( self::constants_apply() ) {
			$s = self::settings();
			if ( array_filter( array( $in['url'] ?? '', $in['app_id'] ?? '', $in['workspace'] ?? '', $in['api_key'] ?? '' ), 'strlen' ) ) {
				return new WP_Error( 'digitalisimo_ai_credits_locked', 'La conexión de este sitio está en wp-config: se cambia ahí.' );
			}
			if ( in_array( '', array( $s['url'], $s['key'], $s['app_id'], $s['workspace'] ), true ) ) {
				return new WP_Error( 'digitalisimo_ai_credits_invalid', 'Las constantes de wp-config de la conexión están incompletas o no son válidas.' );
			}
		} else {
			$s = array( 'url' => self::clean_url( $in['url'] ?? '' ), 'key' => self::clean_key( $in['api_key'] ?? '' ), 'app_id' => self::clean_id( $in['app_id'] ?? '' ), 'workspace' => self::clean_id( $in['workspace'] ?? '' ) );
			if ( '' === $s['url'] ) {
				return new WP_Error( 'digitalisimo_ai_credits_url', 'Falta --core o no vale: la URL de Core debe ser https y de un host permitido (' . implode( ', ', self::allowed_hosts() ) . ').' );
			}
			if ( '' === $s['key'] ) {
				return new WP_Error( 'digitalisimo_ai_credits_key', 'Falta la API key o no es válida (en la variable ' . self::KEY_ENV . ' o por STDIN con --clave-stdin).' );
			}
			if ( '' === $s['app_id'] || '' === $s['workspace'] ) {
				return new WP_Error( 'digitalisimo_ai_credits_app', 'Faltan --app (app_id de IA Tools en Core) o --workspace (workspace del cliente).' );
			}
		}
		$recharge = trim( (string) ( $in['recharge'] ?? '' ) );
		if ( '' !== $recharge && ! preg_match( '#^https://[^\s"<>]+$#', $recharge ) ) {
			return new WP_Error( 'digitalisimo_ai_credits_recharge', 'La página de recarga debe empezar con https://.' );
		}
		$check = self::wallets( $s );
		if ( is_wp_error( $check ) ) {
			return new WP_Error( 'digitalisimo_ai_credits_check', 'Core no aceptó la conexión: ' . $check->get_error_message() );
		}
		if ( ! ( self::constants_apply() ) ) {
			update_option( self::OPTION, array( 'url' => $s['url'], 'key' => $s['key'], 'app_id' => $s['app_id'], 'workspace' => $s['workspace'], 'recharge' => $recharge, 'chatbot_daily' => max( 0, (int) ( $in['chatbot_daily'] ?? 0 ) ) ), false );
		}
		update_option( self::TRACE, array( 'home' => self::home_host(), 'source' => self::constants_apply() ? 'wp-config' : 'wp-cli', 'at' => gmdate( 'Y-m-d H:i:s' ) ), false );
		set_transient( self::BALANCE_CACHE, $check, self::BALANCE_TTL );
		return self::status();
	}

	/** Quita la conexión y su rastro: el sitio vuelve a sus claves. Sólo desde WP-CLI. */
	private static function disconnect() {
		if ( self::constants_apply() ) {
			return new WP_Error( 'digitalisimo_ai_credits_locked', 'La conexión de este sitio está en wp-config: se quita ahí (y luego «desconectar» borra su rastro).' );
		}
		delete_option( self::OPTION );
		delete_option( self::TRACE );
		delete_transient( self::BALANCE_CACHE );
		return self::status( false );
	}

	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) || ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( 'digitalisimo-ia' ) ) ) {
			return;
		}
		wp_register_ability_category( 'digitalisimo-ia', array( 'label' => 'DIGITALÍSIMO IA Tools', 'description' => 'Funciones de IA Tools de este sitio.' ) );
	}

	/** La habilidad de estado (sólo lectura), sólo en un sitio en modo créditos o con las constantes puestas. */
	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) || ( ! self::connected() && ! self::any_constant() ) || ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::STATUS_ABILITY ) ) ) {
			return;
		}
		wp_register_ability(
			self::STATUS_ABILITY,
			array(
				'label'               => 'Estado del saldo de IA de DIGITALÍSIMO',
				'description'         => 'Si la IA de este sitio usa el saldo de DIGITALÍSIMO (conexión a Core) y si la conexión está bien, el saldo que devuelve Core en créditos, el último error y la página de recarga. Sólo lectura: la conexión sólo se cambia con WP-CLI o wp-config, y nunca devuelve la clave completa.',
				'category'            => 'digitalisimo-ia',
				'input_schema'        => array( 'type' => 'object', 'default' => array(), 'properties' => array(), 'additionalProperties' => false ),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( __CLASS__, 'ability_status' ),
				'permission_callback' => array( __CLASS__, 'can_read' ),
				'meta'                => array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) ),
			)
		);
	}

	public static function can_read( $input = null ) {
		return is_user_logged_in() && current_user_can( 'manage_options' );
	}

	public static function ability_status( $input = null ) {
		return self::status();
	}

	public static function server_tools( $tools ) {
		$tools = is_array( $tools ) ? $tools : array();
		if ( function_exists( 'wp_register_ability' ) && ( self::connected() || self::any_constant() ) && ! in_array( self::STATUS_ABILITY, $tools, true ) ) {
			$tools[] = self::STATUS_ABILITY;
		}
		return $tools;
	}

	/**
	 * La clave para WP-CLI: la variable de entorno KEY_ENV o, sólo con `--clave-stdin`, la primera línea de STDIN; nunca un
	 * argumento. STDIN no se lee sin pedirlo: un script que corre WP-CLI con la entrada ocupada (un `while read`) no debe
	 * entregar como clave lo que no lo es. Si llegan las dos, no se adivina cuál vale: WP_Error y no se conecta.
	 */
	private static function cli_key( $from_stdin = false ) {
		$env = getenv( self::KEY_ENV );
		$env = is_string( $env ) ? trim( $env ) : '';
		$in  = $from_stdin ? self::read_stdin( '' === $env ) : '';
		if ( '' !== $env && '' !== $in ) {
			return new WP_Error( 'digitalisimo_ai_credits_two_keys', 'Llegó una clave por STDIN y otra en la variable ' . self::KEY_ENV . ': deja sólo una. No se conectó.' );
		}
		return '' !== $env ? $env : $in;
	}

	/** La primera línea de STDIN ('' si no hay). Con `$wait` false no espera a que alguien escriba. */
	private static function read_stdin( $wait ) {
		$source = (string) apply_filters( 'digitalisimo_ai_credits_cli_stdin', 'php://stdin' );
		$stdin  = 'php://stdin' === $source;
		if ( $stdin && function_exists( 'posix_isatty' ) && defined( 'STDIN' ) && posix_isatty( STDIN ) ) {
			return '';
		}
		$handle = fopen( $source, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- STDIN de WP-CLI.
		if ( ! $handle ) {
			return '';
		}
		$read   = array( $handle );
		$write  = null;
		$except = null;
		if ( $stdin && ! $wait && ! @stream_select( $read, $write, $except, 0 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- sin STDIN no hay nada que leer.
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return '';
		}
		$line = @fgets( $handle ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- sin STDIN (nada que leer) no es un error.
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return is_string( $line ) ? trim( $line ) : '';
	}

	/**
	 * La conexión al saldo de IA de DIGITALÍSIMO de este sitio (en una red, el de --url, la opción global de WP-CLI).
	 *
	 * ## OPTIONS
	 *
	 * <accion>
	 * : estado, conectar o desconectar.
	 * ---
	 * options:
	 *   - estado
	 *   - conectar
	 *   - desconectar
	 * ---
	 *
	 * [--core=<url>]
	 * : URL de Core (https, de un host permitido). No es --url: esa es la de WP-CLI y elige el sitio.
	 *
	 * [--app=<app_id>]
	 * : app_id de IA Tools en Core.
	 *
	 * [--workspace=<id>]
	 * : Workspace del cliente en Core.
	 *
	 * [--recarga=<url>]
	 * : Página de recarga (https). Se le suma ?sitio=<dominio del sitio>.
	 *
	 * [--chatbot-diario=<n>]
	 * : Respuestas del chatbot público por día.
	 *
	 * [--clave-stdin]
	 * : Lee la API key de la primera línea de STDIN (sin esta opción, STDIN no se lee).
	 *
	 * La API key va en la variable de entorno DIGITALISIMO_CORE_API_KEY o por STDIN con --clave-stdin (una sola de las
	 * dos), nunca como argumento: quedaría en el historial y en ps. Nunca se imprime.
	 *
	 * ## EXAMPLES
	 *
	 *     printf '%s' "$CLAVE" | wp --url=cliente.mx digitalisimo-ia creditos conectar --clave-stdin --core=https://core.digitalisimo.net --app=ia-tools --workspace=ws-123
	 *
	 * @param array $args  `<accion>`.
	 * @param array $assoc Opciones.
	 */
	public static function cli( $args, $assoc ) {
		$what  = (string) ( $args[0] ?? 'estado' );
		$assoc = is_array( $assoc ) ? $assoc : array();
		if ( isset( $assoc['clave'] ) || isset( $assoc['key'] ) || isset( $assoc['api-key'] ) ) {
			WP_CLI::error( 'La clave no va en la línea de órdenes (queda en el historial y en ps): pásala por STDIN o en la variable ' . self::KEY_ENV . '.' );
			return;
		}
		if ( 'conectar' === $what ) {
			$key    = self::constants_apply() ? '' : self::cli_key( ! empty( $assoc['clave-stdin'] ) );
			$result = is_wp_error( $key ) ? $key : self::connect( array( 'url' => $assoc['core'] ?? '', 'app_id' => $assoc['app'] ?? '', 'workspace' => $assoc['workspace'] ?? '', 'api_key' => $key, 'recharge' => $assoc['recarga'] ?? '', 'chatbot_daily' => $assoc['chatbot-diario'] ?? 0 ) );
		} elseif ( 'desconectar' === $what ) {
			$result = self::disconnect();
			// Si aún queda en modo créditos (roto), no es un «listo».
			if ( ! is_wp_error( $result ) && $result['connected'] ) {
				$result = new WP_Error( 'digitalisimo_ai_credits_still', 'La conexión sigue: ' . $result['problem'] );
			}
		} else {
			$result = self::status();
		}
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
			return;
		}
		WP_CLI::success( $result['ready'] ? 'La IA de este sitio usa el saldo de DIGITALÍSIMO.' : ( $result['connected'] ? 'Conexión con problema: ' . $result['problem'] : 'Este sitio no está conectado al saldo de DIGITALÍSIMO.' ) );
		WP_CLI::line( (string) wp_json_encode( $result ) );
	}
}
