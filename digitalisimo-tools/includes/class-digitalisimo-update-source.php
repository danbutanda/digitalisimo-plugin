<?php
/**
 * Origen privado de las actualizaciones DIGITALÍSIMO (D-0038: los plugins son sólo del hosting de DIGITALÍSIMO).
 *
 * Los actualizadores, catálogos, «Instalar todos», «Migrar» y el instalador de Elements siguen pidiendo las mismas
 * direcciones de siempre (`github.com/danbutanda/digitalisimo-plugin/releases/…` y la API de sus Releases), con sus
 * listas blancas intactas. Este filtro de `pre_http_request` las desvía al servidor de actualizaciones propio
 * (`SERVER`, o la constante `DIGITALISIMO_UPDATES_URL`), que sólo atiende a los WordPress del hosting:
 *
 *  - Cada sitio se registra solo: pide su clave con un token y el servidor comprueba, pidiendo
 *    `https://<dominio>/?digitalisimo_update_challenge=<N>`, que este WordPress responde HMAC-SHA256(N, token)
 *    (sólo mientras su registro está pendiente). La clave queda en la opción de red `digitalisimo_update_key`, atada
 *    al dominio y al servidor: en un clon con otro dominio no vale y el clon se registra por su cuenta.
 *  - Cada consulta lleva `Authorization: Bearer <clave>` y `X-Digitalisimo-Site: <dominio>`.
 *  - Sólo se acepta una respuesta firmada por el servidor (cabecera `X-Digitalisimo-Update-Server: 1`): una página
 *    cualquiera en esa dirección (un comodín de DNS, un panel) no se toma por un índice ni por un ZIP.
 *
 * Fases (`PHASE`, o la constante `DIGITALISIMO_UPDATES_PHASE`):
 *  - «transicion» (hoy): si el servidor no responde, el sitio aún no tiene clave o el servidor no lo atiende, la
 *    petición sigue a GitHub como siempre (repositorio público): ningún sitio se queda sin actualizaciones.
 *  - «privado» (tras pasar el repositorio a privado): sin respaldo en GitHub, y los catálogos de un sitio sin clave
 *    (fuera del hosting) no ofrecen nada.
 *
 * Copia idéntica en los ocho plugins y en el instalador de Elements (`tests/update-source.php` lo comprueba); gana la
 * primera que carga, así que su API sólo crece de forma compatible. Diseño: docs/ACTUALIZACIONES-PRIVADAS.md.
 */
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Digitalisimo_Update_Source', false ) ) {
	final class Digitalisimo_Update_Source {
		const VERSION       = '1.0.0';
		const PHASE         = 'transicion';
		const SERVER        = 'https://actualizaciones.digitalisimo.net';
		const REPOSITORY    = 'danbutanda/digitalisimo-plugin';
		/** Clave pública Ed25519 de las firmas de cada Release (scripts/sign-release.mjs; la privada es un secreto de Actions). */
		const PUBLIC_KEY    = 'DBsgMN3NrVoW2FWSEGQ7RIU+K2qStJrbj+fCwqdqgEk=';
		/** Clave del sitio (opción de red): array( domain, key, server, at ). */
		const OPTION        = 'digitalisimo_update_key';
		/** El servidor no respondió o no firmó: cinco minutos sin volver a intentarlo. */
		const DOWN          = 'digitalisimo_update_server_down';
		/** El servidor dijo que este dominio no es del hosting o está revocado (una hora). */
		const DENIED        = 'digitalisimo_update_server_denied';
		/** Registro fallido: espera antes de reintentar (15 min, o una hora si el servidor lo rechazó). */
		const REGISTER_WAIT = 'digitalisimo_update_register_wait';
		/** Token del registro en curso (cinco minutos). */
		const CHALLENGE     = 'digitalisimo_update_challenge';
		/** Última respuesta buena del servidor (para el diagnóstico del paso 2). */
		const LAST_OK       = 'digitalisimo_update_server_ok';
		/** Evento de WP-Cron que registra el sitio fuera de una pantalla. */
		const HOOK          = 'digitalisimo_update_register';
		/** Parámetro del reto en la portada del sitio. */
		const QUERY         = 'digitalisimo_update_challenge';

		private static $booted = false;
		private static $registering = false;

		public static function boot() {
			if ( self::$booted ) return;
			self::$booted = true;
			add_filter( 'pre_http_request', array( __CLASS__, 'intercept' ), 5, 3 );
			add_action( self::HOOK, array( __CLASS__, 'register' ) );
			// Antes que cualquier plugin pinte nada (modo mantenimiento, cachés de página): el reto es texto plano.
			add_action( 'plugins_loaded', array( __CLASS__, 'answer_challenge' ), -9999 );
		}

		/** «transicion» o «privado». */
		public static function phase() {
			if ( defined( 'DIGITALISIMO_UPDATES_PHASE' ) && in_array( DIGITALISIMO_UPDATES_PHASE, array( 'transicion', 'privado' ), true ) ) return DIGITALISIMO_UPDATES_PHASE;
			return self::PHASE;
		}

		/** Dirección del servidor: la oficial, o `DIGITALISIMO_UPDATES_URL` si es https (o un bucle local de pruebas). */
		public static function base() {
			if ( defined( 'DIGITALISIMO_UPDATES_URL' ) && is_string( DIGITALISIMO_UPDATES_URL ) ) {
				$url = rtrim( DIGITALISIMO_UPDATES_URL, '/' );
				if ( preg_match( '#^https://[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:[0-9]{2,5})?\z#i', $url ) || preg_match( '#^http://(127\.0\.0\.1|localhost|\[::1\]):[0-9]{2,5}\z#', $url ) ) return $url;
			}
			return self::SERVER;
		}

		/** Dominio de esta instalación (en una red, el de la red): el que identifica su clave. */
		public static function domain() {
			$url  = is_multisite() && function_exists( 'network_home_url' ) ? network_home_url( '/' ) : home_url( '/' );
			$host = strtolower( rtrim( (string) wp_parse_url( $url, PHP_URL_HOST ), '.' ) );
			if ( '' === $host || false !== filter_var( $host, FILTER_VALIDATE_IP ) ) return '';
			return preg_match( '/^(?=.{1,253}\z)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}\z/', $host ) ? $host : '';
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

		/** Filtro `pre_http_request`: las direcciones de las Releases van al servidor propio con la clave del sitio. */
		public static function intercept( $pre, $args, $url ) {
			if ( false !== $pre ) return $pre;
			$path = self::map( $url );
			if ( '' === $path ) return $pre;
			$fallback = 'transicion' === self::phase();
			if ( false !== get_site_transient( self::DOWN ) ) return $fallback ? false : self::error( 'down' );
			if ( false !== get_site_transient( self::DENIED ) ) return $fallback ? false : self::error( 'denied' );
			$key = self::key();
			if ( '' === $key ) return $fallback ? false : self::error( 'unregistered' );
			$args    = is_array( $args ) ? $args : array();
			$headers = array();
			foreach ( ( isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array() ) as $name => $value ) {
				if ( ! preg_match( '/^(authorization|x-digitalisimo-)/i', (string) $name ) ) $headers[ $name ] = $value;
			}
			$headers['Authorization']         = 'Bearer ' . $key;
			$headers['X-Digitalisimo-Site']   = self::domain();
			$headers['X-Digitalisimo-Source'] = self::VERSION;
			$args['headers']     = $headers;
			$args['redirection'] = 0;
			$response = wp_remote_request( self::base() . $path, $args );
			list( $verdict, $reason ) = self::verdict( $response );
			if ( 'ok' === $verdict ) {
				self::mark_ok();
				return $response;
			}
			if ( 'key' === $verdict ) {
				// La clave ya no vale (otro registro la rotó, o se borró en el servidor): se pide una nueva.
				delete_site_option( self::OPTION );
				self::schedule();
			} elseif ( 'denied' === $verdict ) {
				set_site_transient( self::DENIED, $reason, HOUR_IN_SECONDS );
			} elseif ( 'down' === $verdict ) {
				set_site_transient( self::DOWN, 1, 5 * MINUTE_IN_SECONDS );
			}
			if ( $fallback ) return false;
			// Sin respaldo: un archivo que no existe es un 404 normal; lo demás, un error que explica qué pasa.
			return 'missing' === $verdict ? $response : self::error( 'key' === $verdict ? 'unregistered' : $verdict );
		}

		/** array( 'ok' | 'key' | 'denied' | 'missing' | 'down', motivo ) de una respuesta del servidor. */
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

		/** Clave guardada para este dominio y este servidor, o ''. Sin red. */
		public static function stored_key() {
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

		/** Registro en la siguiente vuelta del cron (una pantalla no espera al registro). */
		private static function schedule() {
			if ( false !== get_site_transient( self::REGISTER_WAIT ) || ! function_exists( 'wp_next_scheduled' ) ) return;
			if ( ! wp_next_scheduled( self::HOOK ) ) wp_schedule_single_event( time() + 5, self::HOOK );
		}

		/**
		 * Pide la clave al servidor. El servidor responde sólo si este WordPress contesta el reto en su dominio mientras
		 * dura la petición; el token del reto no sale del sitio más que hacia el servidor y caduca en cinco minutos.
		 */
		public static function register() {
			if ( self::$registering || false !== get_site_transient( self::REGISTER_WAIT ) ) return false;
			$domain = self::domain();
			if ( '' === $domain ) return false;
			self::$registering = true;
			try {
				$token = wp_generate_password( 48, false, false );
				set_site_transient( self::CHALLENGE, $token, 5 * MINUTE_IN_SECONDS );
				$response = wp_remote_post( self::base() . '/v1/register', array(
					'timeout'     => 25,
					'redirection' => 0,
					'headers'     => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json', 'X-Digitalisimo-Source' => self::VERSION ),
					'body'        => wp_json_encode( array( 'domain' => $domain, 'token' => $token ) ),
				) );
				delete_site_transient( self::CHALLENGE );
				list( $verdict, $reason ) = self::verdict( $response );
				if ( 'ok' === $verdict ) {
					$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
					$key  = is_array( $data ) && isset( $data['key'] ) && is_string( $data['key'] ) ? $data['key'] : '';
					if ( preg_match( '/^[A-Za-z0-9_-]{32,128}\z/', $key ) ) {
						update_site_option( self::OPTION, array( 'domain' => $domain, 'key' => $key, 'server' => self::base(), 'at' => time() ) );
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
			if ( false === get_site_transient( self::DENIED ) ) $text .= ' Si este sitio está alojado con nosotros, se registra solo en unos minutos: vuelve a abrir esta pantalla después.';
			return $text;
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
				'denied'     => false === $denied ? '' : (string) $denied,
				'down'       => false !== get_site_transient( self::DOWN ),
				'last_ok'    => (int) get_site_transient( self::LAST_OK ),
			);
		}

		private static function mark_ok() {
			if ( (int) get_site_transient( self::LAST_OK ) < time() - HOUR_IN_SECONDS ) set_site_transient( self::LAST_OK, time(), 7 * 24 * HOUR_IN_SECONDS );
		}

		private static function error( $kind ) {
			$messages = array(
				'unregistered' => 'Este sitio aún no está registrado en el servidor de actualizaciones de DIGITALÍSIMO; se registra solo en unos minutos.',
				'denied'       => 'El servidor de actualizaciones de DIGITALÍSIMO no atiende a este sitio: los plugins DIGITALÍSIMO se actualizan sólo en el hosting de DIGITALÍSIMO.',
				'rejected'     => 'El servidor de actualizaciones de DIGITALÍSIMO rechazó la consulta de este sitio; se vuelve a intentar más tarde.',
				'down'         => 'El servidor de actualizaciones de DIGITALÍSIMO no respondió; se vuelve a intentar en unos minutos.',
			);
			return new WP_Error( 'digitalisimo_updates_' . $kind, $messages[ $kind ] ?? $messages['down'] );
		}
	}
}

Digitalisimo_Update_Source::boot();
