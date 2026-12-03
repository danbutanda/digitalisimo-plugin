<?php
/**
 * Origen privado de las actualizaciones DIGITALÍSIMO (D-0038: los plugins son sólo del hosting de DIGITALÍSIMO).
 *
 * Los actualizadores, catálogos, «Instalar todos», «Migrar» y el instalador de Elements siguen pidiendo las mismas
 * direcciones de siempre (`github.com/danbutanda/digitalisimo-plugin/releases/…` y la API de sus Releases), con sus
 * listas blancas intactas. Este filtro de `pre_http_request` las desvía al servidor de actualizaciones propio, que sólo
 * atiende a los WordPress del hosting:
 *
 *  - APAGADO por omisión (`SERVER` vacío): se activa con la opción de red `digitalisimo_update_server` (la pone la
 *    conversación SERVIDOR con WP-CLI cuando el servidor está desplegado y comprobado), con la constante
 *    `DIGITALISIMO_UPDATES_URL` o con una publicación que llene `SERVER`. Sólo https.
 *  - Cada sitio (dominio y ruta de WordPress) se registra solo: pide su clave con un token y el servidor comprueba,
 *    pidiendo `https://<dominio><ruta>/?digitalisimo_update_challenge=<N>`, que este WordPress responde
 *    HMAC-SHA256(N, token) (sólo mientras su registro está pendiente). La clave queda en la opción de red
 *    `digitalisimo_update_key`, atada al sitio y al servidor: en un clon con otro dominio no vale. Un sitio que no puede
 *    responder el reto usa una clave emitida a mano en `DIGITALISIMO_UPDATES_KEY`.
 *  - Cada consulta lleva `Authorization: Bearer <clave>` y `X-Digitalisimo-Site: <dominio><ruta>`; sólo se acepta una
 *    respuesta con la cabecera del servidor (`X-Digitalisimo-Update-Server: 1`).
 *  - **Nada se instala sin firma**: el índice y cada ZIP sólo valen si su SHA-256 está en `digitalisimo-firmas.json` de
 *    su Release y esa firma Ed25519 verifica con `PUBLIC_KEY` (la privada es un secreto del CI). El servidor decide
 *    quién recibe; la firma, qué se instala.
 *
 * Fases (`PHASE`, o la constante `DIGITALISIMO_UPDATES_PHASE`):
 *  - «transicion» (hoy): si el servidor no está activo, no responde, el sitio aún no tiene clave, el servidor no lo
 *    atiende o algo no verifica, la petición sigue a GitHub como siempre: ningún sitio se queda sin actualizaciones.
 *  - «privado» (tras pasar el repositorio a privado): sin respaldo en GitHub, y los catálogos de un sitio sin clave
 *    (fuera del hosting) no ofrecen nada salvo «Registrar ahora».
 *
 * Copia idéntica en los ocho plugins y en el instalador de Elements (`tests/update-source.php` lo comprueba). Ninguna
 * declara la clase al cargarse: cada una se anota con su versión y, al empezar `plugins_loaded`, se carga la de
 * VERSION más alta (un plugin sin actualizar no impone una copia vieja). Diseño: docs/ACTUALIZACIONES-PRIVADAS.md.
 */
defined( 'ABSPATH' ) || exit;

$GLOBALS['digitalisimo_update_source_files'][ __FILE__ ] = '1.1.0';

if ( ! function_exists( 'digitalisimo_update_source_boot' ) ) {
	/** Carga la copia de VERSION más alta (una sola vez) y la arranca. */
	function digitalisimo_update_source_boot() {
		if ( class_exists( 'Digitalisimo_Update_Source', false ) ) return;
		$files = isset( $GLOBALS['digitalisimo_update_source_files'] ) && is_array( $GLOBALS['digitalisimo_update_source_files'] ) ? $GLOBALS['digitalisimo_update_source_files'] : array();
		$best = '';
		$top  = '0';
		foreach ( $files as $file => $version ) {
			if ( is_string( $version ) && preg_match( '/^[0-9]+(\.[0-9]+)*$/', $version ) && version_compare( $version, $top, '>' ) && is_readable( $file ) ) {
				$best = $file;
				$top  = $version;
			}
		}
		if ( '' === $best ) return;
		$GLOBALS['digitalisimo_update_source_define'] = true;
		require $best;
		$GLOBALS['digitalisimo_update_source_define'] = false;
		if ( class_exists( 'Digitalisimo_Update_Source', false ) ) Digitalisimo_Update_Source::boot();
	}
	// Antes que cualquier otro gancho de plugins_loaded; si un plugin se cargó tarde (después), en el acto.
	if ( function_exists( 'did_action' ) && did_action( 'plugins_loaded' ) ) digitalisimo_update_source_boot();
	else add_action( 'plugins_loaded', 'digitalisimo_update_source_boot', -10000 );
}

if ( ! empty( $GLOBALS['digitalisimo_update_source_define'] ) && ! class_exists( 'Digitalisimo_Update_Source', false ) ) {
	final class Digitalisimo_Update_Source {
		const VERSION       = '1.1.0';
		const PHASE         = 'transicion';
		/** Apagado hasta que el servidor esté desplegado y comprobado (opción de red digitalisimo_update_server). */
		const SERVER        = '';
		const REPOSITORY    = 'danbutanda/digitalisimo-plugin';
		/** Clave pública Ed25519 de las firmas de cada Release (scripts/sign-release.mjs; la privada es un secreto de Actions). */
		const PUBLIC_KEY    = 'DBsgMN3NrVoW2FWSEGQ7RIU+K2qStJrbj+fCwqdqgEk=';
		/** Dirección del servidor activada en este sitio o red (opción de red). */
		const SERVER_OPTION = 'digitalisimo_update_server';
		/** Clave del sitio (opción de red): array( domain, key, server, at ); domain es «dominio» o «dominio/ruta». */
		const OPTION        = 'digitalisimo_update_key';
		/** El servidor no respondió, no se identificó o lo que dio no verificó: un rato sin volver a pedirle. */
		const DOWN          = 'digitalisimo_update_server_down';
		/** El servidor dijo que este sitio no es del hosting o está revocado (una hora). */
		const DENIED        = 'digitalisimo_update_server_denied';
		/** Registro fallido: espera antes de reintentar (15 min, o una hora si el servidor lo rechazó). */
		const REGISTER_WAIT = 'digitalisimo_update_register_wait';
		/** Token del registro en curso (cinco minutos). */
		const CHALLENGE     = 'digitalisimo_update_challenge';
		/** Última respuesta buena del servidor (para el diagnóstico del paso 2). */
		const LAST_OK       = 'digitalisimo_update_server_ok';
		/** Evento de WP-Cron que registra el sitio fuera de una pantalla. */
		const HOOK          = 'digitalisimo_update_register';
		/** Acción de «Registrar ahora» (admin-post, POST con nonce). */
		const REGISTER_NOW  = 'digitalisimo_update_register_now';
		/** Parámetro del reto en la portada del sitio. */
		const QUERY         = 'digitalisimo_update_challenge';
		const SIGNATURES    = 'digitalisimo-firmas.json';

		private static $booted = false;
		private static $registering = false;

		public static function boot() {
			if ( self::$booted ) return;
			self::$booted = true;
			add_filter( 'pre_http_request', array( __CLASS__, 'intercept' ), 5, 3 );
			add_action( 'http_api_curl', array( __CLASS__, 'curl_options' ), 10, 3 );
			add_action( self::HOOK, array( __CLASS__, 'register' ) );
			add_action( 'admin_post_' . self::REGISTER_NOW, array( __CLASS__, 'handle_register_now' ) );
			// Antes que cualquier plugin pinte nada (modo mantenimiento, cachés de página): el reto es texto plano.
			add_action( 'plugins_loaded', array( __CLASS__, 'answer_challenge' ), -9999 );
		}

		/** «transicion» o «privado». */
		public static function phase() {
			if ( defined( 'DIGITALISIMO_UPDATES_PHASE' ) && in_array( DIGITALISIMO_UPDATES_PHASE, array( 'transicion', 'privado' ), true ) ) return DIGITALISIMO_UPDATES_PHASE;
			return self::PHASE;
		}

		/** Dirección del servidor activa ('' = apagado): constante, opción de red o `SERVER`. Sólo https (o un bucle local de pruebas en la constante). */
		public static function base() {
			if ( defined( 'DIGITALISIMO_UPDATES_URL' ) && is_string( DIGITALISIMO_UPDATES_URL ) ) {
				$url = rtrim( DIGITALISIMO_UPDATES_URL, '/' );
				if ( self::valid_base( $url ) || preg_match( '#^http://(127\.0\.0\.1|localhost|\[::1\]):[0-9]{2,5}\z#', $url ) ) return $url;
			}
			$option = get_site_option( self::SERVER_OPTION, '' );
			if ( is_string( $option ) && self::valid_base( rtrim( $option, '/' ) ) ) return rtrim( $option, '/' );
			return self::valid_base( self::SERVER ) ? self::SERVER : '';
		}

		/** Sólo el servidor de DIGITALÍSIMO por https (un subdominio de digitalisimo.net, .mx, .lat o .website). */
		private static function valid_base( $url ) {
			return is_string( $url ) && (bool) preg_match( '#^https://([a-z0-9-]+\.)+digitalisimo\.(net|mx|lat|website)(:[0-9]{2,5})?\z#', $url );
		}

		/** Clave pública de las firmas (base64 de 32 bytes); `DIGITALISIMO_UPDATES_PUBLIC_KEY` sólo para pruebas. */
		private static function public_key() {
			if ( defined( 'DIGITALISIMO_UPDATES_PUBLIC_KEY' ) && is_string( DIGITALISIMO_UPDATES_PUBLIC_KEY ) && 32 === strlen( (string) base64_decode( DIGITALISIMO_UPDATES_PUBLIC_KEY, true ) ) ) return DIGITALISIMO_UPDATES_PUBLIC_KEY;
			return self::PUBLIC_KEY;
		}

		/** Sitio de esta instalación (en una red, el de la red): array( host, path ) o null. */
		public static function site() {
			$url  = is_multisite() && function_exists( 'network_home_url' ) ? network_home_url( '/' ) : home_url( '/' );
			$host = strtolower( rtrim( (string) wp_parse_url( $url, PHP_URL_HOST ), '.' ) );
			$path = rtrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
			if ( '' === $host || false !== filter_var( $host, FILTER_VALIDATE_IP ) ) return null;
			if ( ! preg_match( '/^(?=.{1,253}\z)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}\z/', $host ) ) return null;
			if ( strlen( $path ) > 200 || ! preg_match( '#^(/[A-Za-z0-9._~-]+)*\z#', $path ) || preg_match( '#/\.\.?(/|\z)#', $path ) ) return null;
			return array( 'host' => $host, 'path' => $path );
		}

		/** Identidad de la clave: «dominio» o «dominio/ruta» ('' si no hay un sitio válido). */
		public static function domain() {
			$site = self::site();
			return $site ? $site['host'] . $site['path'] : '';
		}

		/**
		 * Ruta del servidor propio para una dirección de las Releases, o '' si no es una de ellas. Sólo índice y ZIP de
		 * una Release (por etiqueta o de la última) y la lista de Releases de la API: nada más del repositorio.
		 */
		public static function map( $url ) {
			// La inmensa mayoría de las peticiones de WordPress no son de este repositorio: se descartan sin expresiones regulares.
			if ( ! is_string( $url ) || ( 0 !== strpos( $url, 'https://github.com/' . self::REPOSITORY . '/' ) && 0 !== strpos( $url, 'https://api.github.com/repos/' . self::REPOSITORY . '/' ) ) ) return '';
			$web  = preg_quote( 'https://github.com/' . self::REPOSITORY . '/releases/', '#' );
			$api  = preg_quote( 'https://api.github.com/repos/' . self::REPOSITORY . '/releases', '#' );
			$name = '[A-Za-z0-9][A-Za-z0-9._-]{0,127}';
			if ( preg_match( '#^' . $web . 'latest/download/(' . $name . ')\z#', $url, $m ) && false === strpos( $m[1], '..' ) ) return '/v1/gh/releases/latest/download/' . $m[1];
			if ( preg_match( '#^' . $web . 'download/([A-Za-z0-9][A-Za-z0-9._-]{0,63})/(' . $name . ')\z#', $url, $m ) && false === strpos( $m[1] . '/' . $m[2], '..' ) ) return '/v1/gh/releases/download/' . $m[1] . '/' . $m[2];
			if ( preg_match( '#^' . $api . '(?:\?per_page=([0-9]{1,3}))?\z#', $url, $m ) ) return '/v1/gh/api/releases' . ( isset( $m[1] ) && '' !== $m[1] ? '?per_page=' . $m[1] : '' );
			if ( preg_match( '#^' . $api . '/latest\z#', $url ) ) return '/v1/gh/api/releases/latest';
			return '';
		}

		/** Cabeceras de autenticación del sitio. */
		private static function auth_headers( $key ) {
			return array( 'Authorization' => 'Bearer ' . $key, 'X-Digitalisimo-Site' => self::domain(), 'X-Digitalisimo-Source' => self::VERSION );
		}

		/** Filtro `pre_http_request`: las direcciones de las Releases van al servidor propio con la clave del sitio. */
		public static function intercept( $pre, $args, $url ) {
			if ( false !== $pre ) return $pre;
			$path = self::map( $url );
			if ( '' === $path ) return $pre;
			$fallback = 'transicion' === self::phase();
			if ( '' === self::base() ) return $fallback ? $pre : self::error( 'off' );
			if ( false !== get_site_transient( self::DOWN ) ) return $fallback ? false : self::error( 'down' );
			if ( false !== get_site_transient( self::DENIED ) ) return $fallback ? false : self::error( 'denied' );
			$key = self::key();
			if ( '' === $key ) return $fallback ? false : self::error( 'unregistered' );
			$args    = is_array( $args ) ? $args : array();
			$headers = array();
			foreach ( ( isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array() ) as $name => $value ) {
				if ( ! preg_match( '/^(authorization|x-digitalisimo-)/i', (string) $name ) ) $headers[ $name ] = $value;
			}
			$args['headers']     = array_merge( $headers, self::auth_headers( $key ) );
			$args['redirection'] = 0;
			$response = wp_remote_request( self::base() . $path, $args );
			list( $verdict, $reason ) = self::verdict( $response );
			if ( 'ok' === $verdict ) {
				if ( self::authentic( $path, $args, $response, $key ) ) {
					self::mark_ok();
					return $response;
				}
				$verdict = 'unsigned';
			}
			if ( 'key' === $verdict ) {
				// La clave ya no vale (otro registro la rotó, o se borró en el servidor): se pide una nueva.
				delete_site_option( self::OPTION );
				self::schedule();
			} elseif ( 'denied' === $verdict ) {
				set_site_transient( self::DENIED, $reason, HOUR_IN_SECONDS );
			} elseif ( 'down' === $verdict ) {
				set_site_transient( self::DOWN, 1, 5 * MINUTE_IN_SECONDS );
			} elseif ( 'unsigned' === $verdict ) {
				// Release sin firmar o archivo que no coincide: una hora con GitHub (transición) antes de volver a probar.
				set_site_transient( self::DOWN, 'unsigned', HOUR_IN_SECONDS );
			}
			if ( $fallback ) return false;
			// Sin respaldo: un archivo que no existe es un 404 normal; lo demás, un error que explica qué pasa.
			return 'missing' === $verdict ? $response : self::error( 'key' === $verdict ? 'unregistered' : $verdict );
		}

		/** array( 'ok' | 'key' | 'denied' | 'rejected' | 'missing' | 'down', motivo ) de una respuesta del servidor. */
		private static function verdict( $response ) {
			if ( is_wp_error( $response ) || ! is_array( $response ) ) return array( 'down', '' );
			if ( '1' !== (string) wp_remote_retrieve_header( $response, 'x-digitalisimo-update-server' ) ) return array( 'down', '' );
			$code   = (int) wp_remote_retrieve_response_code( $response );
			$reason = sanitize_key( (string) wp_remote_retrieve_header( $response, 'x-digitalisimo-reason' ) );
			if ( 200 === $code ) return array( 'ok', '' );
			if ( 403 === $code && 'key' === $reason ) return array( 'key', $reason );
			if ( 403 === $code && in_array( $reason, array( 'revoked', 'domain' ), true ) ) return array( 'denied', $reason );
			if ( 403 === $code ) return array( 'rejected', $reason );
			if ( 404 === $code ) return array( 'missing', '' );
			return array( 'down', '' );
		}

		/**
		 * ¿Lo que dio el servidor es lo firmado? El índice y cada archivo de una Release: su SHA-256 debe estar en las firmas
		 * de su Release. La lista de Releases de la API no lleva firma, pero sólo nombra archivos que a su vez se comprueban.
		 */
		private static function authentic( $path, $args, $response, $key ) {
			if ( 0 === strpos( $path, '/v1/gh/api/' ) ) return true;
			if ( preg_match( '#^/v1/gh/releases/latest/download/(.+)\z#', $path, $m ) ) { $tag = 'latest'; $name = $m[1]; }
			elseif ( preg_match( '#^/v1/gh/releases/download/([^/]+)/(.+)\z#', $path, $m ) ) { $tag = $m[1]; $name = $m[2]; }
			else return false;
			if ( ! empty( $args['stream'] ) ) {
				$file = isset( $args['filename'] ) ? (string) $args['filename'] : '';
				$hash = '' !== $file && is_readable( $file ) ? (string) hash_file( 'sha256', $file ) : '';
			} else {
				$hash = hash( 'sha256', (string) wp_remote_retrieve_body( $response ) );
			}
			if ( '' === $hash ) return false;
			$files = self::signed_files( $tag, $key, false );
			if ( is_array( $files ) && isset( $files[ $name ] ) && hash_equals( $files[ $name ], $hash ) ) return true;
			// La última Release pudo cambiar entre una consulta y otra: se vuelven a pedir sus firmas una vez.
			if ( 'latest' !== $tag ) return false;
			$files = self::signed_files( $tag, $key, true );
			return is_array( $files ) && isset( $files[ $name ] ) && hash_equals( $files[ $name ], $hash );
		}

		/** SHA-256 firmados de una Release (etiqueta o 'latest'), verificados; se recuerdan un día (la última, 5 min). */
		private static function signed_files( $tag, $key, $fresh ) {
			$cache = 'digitalisimo_update_sig_' . md5( self::base() . '|' . $tag );
			if ( ! $fresh ) {
				$known = get_site_transient( $cache );
				if ( is_array( $known ) ) return $known;
			}
			$path     = 'latest' === $tag ? '/v1/gh/releases/latest/download/' . self::SIGNATURES : '/v1/gh/releases/download/' . $tag . '/' . self::SIGNATURES;
			$response = wp_remote_get( self::base() . $path, array( 'timeout' => 10, 'redirection' => 0, 'headers' => self::auth_headers( $key ) ) );
			if ( 'ok' !== self::verdict( $response )[0] ) return null;
			$files = self::verify_signatures( wp_remote_retrieve_body( $response ), 'latest' === $tag ? '' : $tag );
			if ( null === $files ) return null;
			set_site_transient( $cache, $files, 'latest' === $tag ? 5 * MINUTE_IN_SECONDS : 24 * HOUR_IN_SECONDS );
			return $files;
		}

		/** Archivo de firmas → array( nombre => sha256 ) si la firma Ed25519 verifica y es de este repositorio (y etiqueta); si no, null. */
		public static function verify_signatures( $json, $tag = '' ) {
			$doc = json_decode( (string) $json, true );
			if ( ! is_array( $doc ) || ! isset( $doc['payload'], $doc['signature'] ) || ! is_string( $doc['payload'] ) || ! is_string( $doc['signature'] ) ) return null;
			$payload   = base64_decode( $doc['payload'], true );
			$signature = base64_decode( $doc['signature'], true );
			$public    = base64_decode( self::public_key(), true );
			if ( false === $payload || false === $signature || false === $public || 64 !== strlen( $signature ) || 32 !== strlen( $public ) ) return null;
			if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) && defined( 'WPINC' ) && is_readable( ABSPATH . WPINC . '/sodium_compat/autoload.php' ) ) require_once ABSPATH . WPINC . '/sodium_compat/autoload.php';
			if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) return null;
			try {
				if ( ! sodium_crypto_sign_verify_detached( $signature, $payload, $public ) ) return null;
			} catch ( \Throwable $error ) {
				return null;
			}
			$data = json_decode( $payload, true );
			if ( ! is_array( $data ) || self::REPOSITORY !== ( $data['repo'] ?? '' ) || ! isset( $data['files'] ) || ! is_array( $data['files'] ) ) return null;
			if ( '' !== $tag && $tag !== ( $data['tag'] ?? '' ) ) return null;
			$files = array();
			foreach ( $data['files'] as $name => $hash ) {
				if ( is_string( $name ) && is_string( $hash ) && preg_match( '/^[a-f0-9]{64}\z/', $hash ) ) $files[ $name ] = $hash;
			}
			return $files;
		}

		/** La conexión con el servidor propio no espera más de 5 s (una descarga puede tardar, conectarse no). */
		public static function curl_options( $handle, $request = array(), $url = '' ) {
			$base = self::base();
			if ( '' !== $base && is_string( $url ) && 0 === strpos( $url, $base . '/' ) && defined( 'CURLOPT_CONNECTTIMEOUT' ) && function_exists( 'curl_setopt' ) ) curl_setopt( $handle, CURLOPT_CONNECTTIMEOUT, 5 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- gancho http_api_curl de WordPress.
		}

		/** Clave guardada (o emitida a mano) para este sitio y este servidor, o ''. Sin red. */
		public static function stored_key() {
			if ( defined( 'DIGITALISIMO_UPDATES_KEY' ) && is_string( DIGITALISIMO_UPDATES_KEY ) && preg_match( '/^[A-Za-z0-9_-]{32,128}\z/', DIGITALISIMO_UPDATES_KEY ) ) return DIGITALISIMO_UPDATES_KEY;
			$stored = get_site_option( self::OPTION, array() );
			$domain = self::domain();
			if ( '' === $domain || ! is_array( $stored ) || $domain !== ( $stored['domain'] ?? '' ) || self::base() !== ( $stored['server'] ?? '' ) ) return '';
			$key = $stored['key'] ?? '';
			return is_string( $key ) && preg_match( '/^[A-Za-z0-9_-]{32,128}\z/', $key ) ? $key : '';
		}

		/** Clave del sitio; si falta, se registra ahora (cron, WP-CLI o una acción del administrador) o se programa. */
		private static function key() {
			$key = self::stored_key();
			if ( '' !== $key ) return $key;
			if ( self::may_block() && self::register() ) return self::stored_key();
			self::schedule();
			return '';
		}

		/** Puede esperar al registro: el cron, WP-CLI o una acción del administrador (envío de formulario, actualización). */
		private static function may_block() {
			if ( ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) return true;
			if ( ! function_exists( 'is_admin' ) || ! is_admin() ) return false;
			return 'POST' === strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) || in_array( (string) ( $GLOBALS['pagenow'] ?? '' ), array( 'admin-post.php', 'update.php' ), true );
		}

		/** Registro en la siguiente vuelta del cron (una pantalla no espera al registro). Sin cron: «Registrar ahora». */
		private static function schedule() {
			if ( false !== get_site_transient( self::REGISTER_WAIT ) || ! function_exists( 'wp_next_scheduled' ) ) return;
			if ( ! wp_next_scheduled( self::HOOK ) ) wp_schedule_single_event( time() + 5, self::HOOK );
		}

		/**
		 * Pide la clave al servidor. El servidor responde sólo si este WordPress contesta el reto en su dominio y ruta
		 * mientras dura la petición; el token del reto no sale del sitio más que hacia el servidor y caduca en 5 minutos.
		 */
		public static function register() {
			if ( self::$registering || false !== get_site_transient( self::REGISTER_WAIT ) || '' === self::base() ) return false;
			$site = self::site();
			if ( ! $site ) return false;
			self::$registering = true;
			try {
				$token = wp_generate_password( 48, false, false );
				set_site_transient( self::CHALLENGE, $token, 5 * MINUTE_IN_SECONDS );
				$response = wp_remote_post( self::base() . '/v1/register', array(
					'timeout'     => 25,
					'redirection' => 0,
					'headers'     => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json', 'X-Digitalisimo-Source' => self::VERSION ),
					'body'        => wp_json_encode( array( 'domain' => $site['host'], 'path' => $site['path'], 'token' => $token ) ),
				) );
				delete_site_transient( self::CHALLENGE );
				list( $verdict, $reason ) = self::verdict( $response );
				if ( 'ok' === $verdict ) {
					$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
					$key  = is_array( $data ) && isset( $data['key'] ) && is_string( $data['key'] ) ? $data['key'] : '';
					if ( preg_match( '/^[A-Za-z0-9_-]{32,128}\z/', $key ) ) {
						update_site_option( self::OPTION, array( 'domain' => $site['host'] . $site['path'], 'key' => $key, 'server' => self::base(), 'at' => time() ) );
						delete_site_transient( self::DENIED );
						delete_site_transient( self::DOWN );
						return true;
					}
					$verdict = 'down';
				}
				if ( 'denied' === $verdict ) set_site_transient( self::DENIED, $reason, HOUR_IN_SECONDS );
				set_site_transient( self::REGISTER_WAIT, 1, in_array( $verdict, array( 'denied', 'rejected', 'key' ), true ) ? HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS );
				return false;
			} finally {
				self::$registering = false;
			}
		}

		/** Quién puede pedir «Registrar ahora»: el administrador del sitio (en una red, el de la red). */
		private static function can_register() {
			return function_exists( 'current_user_can' ) && ( is_multisite() ? current_user_can( 'manage_network_options' ) : current_user_can( 'manage_options' ) );
		}

		/** «Registrar ahora» (admin-post, POST con nonce): registra en el acto, sin esperar a WP-Cron ni a la espera anterior. */
		public static function handle_register_now() {
			if ( ! self::can_register() ) wp_die( 'No autorizado.' );
			check_admin_referer( self::REGISTER_NOW );
			delete_site_transient( self::REGISTER_WAIT );
			delete_site_transient( self::DENIED );
			delete_site_transient( self::DOWN );
			$ok   = self::register();
			$back = wp_get_referer();
			wp_safe_redirect( add_query_arg( 'digitalisimo_update_registered', $ok ? '1' : '0', $back ? $back : ( is_network_admin() ? network_admin_url( 'admin.php?page=digitalisimo-plugins' ) : admin_url( 'admin.php?page=digitalisimo-plugins' ) ) ) );
			exit;
		}

		/** Respuesta al reto: HMAC del número del servidor con el token pendiente, o '' si no hay registro pendiente. */
		public static function challenge_answer( $nonce ) {
			if ( ! is_string( $nonce ) || ! preg_match( '/^[a-f0-9]{64}\z/', $nonce ) ) return '';
			$token = get_site_transient( self::CHALLENGE );
			if ( ! is_string( $token ) || ! preg_match( '/^[A-Za-z0-9]{32,128}\z/', $token ) ) return '';
			return hash_hmac( 'sha256', $nonce, $token );
		}

		/** `?digitalisimo_update_challenge=<N>` en la portada: texto plano con la respuesta, sin caché. */
		public static function answer_challenge() {
			if ( ! isset( $_GET[ self::QUERY ] ) ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- el reto es el propio control.
			$answer = self::challenge_answer( wp_unslash( $_GET[ self::QUERY ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- se valida como 64 hexadecimales.
			if ( '' === $answer ) return;
			if ( ! headers_sent() ) {
				nocache_headers();
				header( 'Content-Type: text/plain; charset=utf-8' );
				header( 'X-Robots-Tag: noindex' );
				header( 'X-LiteSpeed-Cache-Control: no-cache' );
			}
			echo $answer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 64 hexadecimales.
			exit;
		}

		/** ¿Cerrar los catálogos? Sólo en la fase «privado», para un sitio sin clave o que el servidor no atiende. */
		public static function catalog_closed() {
			if ( 'privado' !== self::phase() ) return false;
			if ( false !== get_site_transient( self::DENIED ) ) return true;
			if ( '' !== self::stored_key() ) return false;
			self::schedule();
			return true;
		}

		/** Texto para un catálogo cerrado. */
		public static function closed_message() {
			$text = 'Los plugins DIGITALÍSIMO se instalan y se actualizan sólo en los sitios alojados en el hosting de DIGITALÍSIMO.';
			if ( false === get_site_transient( self::DENIED ) ) $text .= ' Si este sitio está alojado con nosotros, se registra solo en unos minutos.';
			return $text;
		}

		/** Aviso del catálogo cerrado, con «Registrar ahora» para el administrador (no depende de WP-Cron). */
		public static function closed_html() {
			$html = '<div class="notice notice-info inline"><p>' . esc_html( self::closed_message() ) . '</p>';
			if ( isset( $_GET['digitalisimo_update_registered'] ) ) $html .= '<p>' . esc_html( '1' === $_GET['digitalisimo_update_registered'] ? 'Sitio registrado: ya puedes instalar y actualizar.' : 'No se pudo registrar ahora: el servidor de actualizaciones no reconoció este sitio como del hosting o no respondió.' ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sólo elige un texto fijo.
			if ( self::can_register() && '' !== self::base() ) {
				$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::REGISTER_NOW ) . '">' . wp_nonce_field( self::REGISTER_NOW, '_wpnonce', true, false ) . '<p><button type="submit" class="button">Registrar ahora</button></p></form>';
			}
			return $html . '</div>';
		}

		/** Estado para el diagnóstico (WP-CLI: `wp eval 'print_r( Digitalisimo_Update_Source::status() );'`). Sin la clave. */
		public static function status() {
			$denied = get_site_transient( self::DENIED );
			return array(
				'version'    => self::VERSION,
				'phase'      => self::phase(),
				'server'     => self::base(),
				'domain'     => self::domain(),
				'registered' => '' !== self::stored_key(),
				'manual'     => defined( 'DIGITALISIMO_UPDATES_KEY' ),
				'denied'     => false === $denied ? '' : (string) $denied,
				'down'       => false === get_site_transient( self::DOWN ) ? '' : (string) get_site_transient( self::DOWN ),
				'last_ok'    => (int) get_site_transient( self::LAST_OK ),
				'sodium'     => function_exists( 'sodium_crypto_sign_verify_detached' ),
			);
		}

		private static function mark_ok() {
			if ( (int) get_site_transient( self::LAST_OK ) < time() - HOUR_IN_SECONDS ) set_site_transient( self::LAST_OK, time(), 7 * 24 * HOUR_IN_SECONDS );
		}

		private static function error( $kind ) {
			$messages = array(
				'off'          => 'El servidor de actualizaciones de DIGITALÍSIMO no está activado en este sitio.',
				'unregistered' => 'Este sitio aún no está registrado en el servidor de actualizaciones de DIGITALÍSIMO; se registra solo en unos minutos (o con «Registrar ahora» en Digitalisimo → Plugins).',
				'denied'       => 'El servidor de actualizaciones de DIGITALÍSIMO no atiende a este sitio: los plugins DIGITALÍSIMO se actualizan sólo en el hosting de DIGITALÍSIMO.',
				'rejected'     => 'El servidor de actualizaciones de DIGITALÍSIMO rechazó la consulta de este sitio.',
				'unsigned'     => 'Lo que entregó el servidor de actualizaciones no coincide con la firma de la versión publicada: no se instala.',
				'down'         => 'El servidor de actualizaciones de DIGITALÍSIMO no respondió; se vuelve a intentar en unos minutos.',
			);
			return new WP_Error( 'digitalisimo_updates_' . $kind, $messages[ $kind ] ?? $messages['down'] );
		}
	}
}
