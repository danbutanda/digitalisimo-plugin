<?php
defined( 'ABSPATH' ) || exit;

/**
 * Cliente de la API de Mercado Pago para la renovación automática de DIGITALÍSIMO Hosting (pedido del propietario del
 * 2026-11-29; diseño en la investigación del 2026-11-27, §4). Sólo lo que usa la renovación: suscripciones sin plan
 * (preapproval), sus cuotas (authorized_payments), los pagos, los reembolsos y el token de tarjeta (para mostrar marca y
 * últimos cuatro dígitos). Referencia: https://www.mercadopago.com.mx/developers/es/reference
 *
 * Cada llamada devuelve array( kind => ok|net|auth|api|data|config, data => …, message => … ), el mismo formato que
 * Webuzo y Namecheap:
 *  - net: no llegó, se agotó el tiempo, 429 o 5xx (se puede reintentar);
 *  - auth: 401 o 403. **Detiene TODO** (una parada por huella del token, como la de Webuzo): ninguna llamada más con ese
 *    token hasta que se guarde otro. Nunca se reintenta en bucle con una clave mala;
 *  - api: Mercado Pago contestó un error (4xx); data: la respuesta no se entiende; config: falta el token.
 *
 * El token viaja sólo en la cabecera Authorization: nunca en la URL, en un mensaje, en una nota ni en un registro.
 * Cada escritura lleva X-Idempotency-Key (Mercado Pago no repite una operación con la misma clave).
 */
class Digitalisimo_Hosting_MercadoPago {
	const BASE    = 'https://api.mercadopago.com';
	/** La parada por un 401/403: array( fp => huella del token, t => cuándo, code => HTTP ). */
	const STOP    = 'digitalisimo_hosting_mp_stop';
	const TIMEOUT = 20;

	/** @var string */
	private $token;

	public function __construct( $token ) { $this->token = trim( (string) $token ); }

	/** El cliente con el token de los ajustes (el de prueba o el de producción, según el modo). */
	public static function from_settings() { return new self( class_exists( 'Digitalisimo_Hosting_Subscriptions' ) ? Digitalisimo_Hosting_Subscriptions::access_token() : '' ); }

	public function configured() { return '' !== $this->token; }

	/** Huella del token (no se puede revertir): la parada es del token, no del sitio. */
	public function fingerprint() { return '' === $this->token ? '' : substr( hash( 'sha256', 'digitalisimo-mp|' . $this->token ), 0, 24 ); }

	/** ¿Este token está detenido por un 401/403? Devuelve la parada o null. */
	public function stopped() {
		$s = get_option( self::STOP );
		return is_array( $s ) && '' !== $this->fingerprint() && hash_equals( (string) ( $s['fp'] ?? '' ), $this->fingerprint() ) ? $s : null;
	}

	/** Quita la parada (sólo al guardar un token nuevo o con «Ya corregí la causa»). */
	public static function forget() { delete_option( self::STOP ); }

	/** Un id de Mercado Pago tal como puede ir en una ruta (números, letras, guion y guion bajo). */
	public static function valid_id( $id ) { return is_scalar( $id ) && (bool) preg_match( '/^[A-Za-z0-9_-]{1,64}$/', (string) $id ); }

	/** Una clave de idempotencia estable (con forma de UUID) a partir de lo que identifica la operación. */
	public static function idem( $what ) {
		$h = hash( 'sha256', 'digitalisimo-hosting|' . (string) $what );
		return substr( $h, 0, 8 ) . '-' . substr( $h, 8, 4 ) . '-4' . substr( $h, 13, 3 ) . '-a' . substr( $h, 17, 3 ) . '-' . substr( $h, 20, 12 );
	}

	private static function out( $kind, $message = '', $data = null, $code = 0 ) { return array( 'kind' => $kind, 'message' => (string) $message, 'data' => $data, 'code' => (int) $code ); }

	/**
	 * La llamada. $body: array (se manda como JSON) o null. $idem: clave de idempotencia (obligatoria en escrituras).
	 */
	public function request( $method, $path, $body = null, $idem = '' ) {
		if ( ! $this->configured() ) return self::out( 'config', 'Falta el access token de Mercado Pago (Digitalisimo → Hosting → Renovación automática).' );
		$stop = $this->stopped();
		if ( $stop ) return self::out( 'auth', 'Mercado Pago rechazó el access token (HTTP ' . (int) ( $stop['code'] ?? 401 ) . ' el ' . gmdate( 'Y-m-d H:i', (int) ( $stop['t'] ?? 0 ) ) . ' UTC): no se llama más con él hasta que guardes uno nuevo.' );
		$headers = array( 'Authorization' => 'Bearer ' . $this->token, 'Accept' => 'application/json' );
		$args = array( 'method' => strtoupper( (string) $method ), 'timeout' => self::TIMEOUT, 'redirection' => 0, 'headers' => $headers );
		if ( null !== $body ) { $args['headers']['Content-Type'] = 'application/json'; $args['body'] = wp_json_encode( $body ); }
		if ( '' !== (string) $idem ) $args['headers']['X-Idempotency-Key'] = (string) $idem;
		$r = wp_remote_request( self::BASE . $path, $args );
		if ( is_wp_error( $r ) ) return self::out( 'net', 'Mercado Pago no respondió: ' . $r->get_error_message() );
		$code = (int) wp_remote_retrieve_response_code( $r );
		$json = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		// Sólo un 401 confirmado detiene todo: un 403 (política antifraude, una tarjeta) o un 401 de UNA operación no deben
		// parar a todos los clientes. Se confirma con una consulta que sólo depende del token (GET /users/me) (revisión final).
		if ( 401 === $code && '/users/me' !== $path ) {
			$me = wp_remote_request( self::BASE . '/users/me', array( 'method' => 'GET', 'timeout' => self::TIMEOUT, 'redirection' => 0, 'headers' => array( 'Authorization' => 'Bearer ' . $this->token, 'Accept' => 'application/json' ) ) );
			$mc = is_wp_error( $me ) ? 0 : (int) wp_remote_retrieve_response_code( $me );
			// Sólo otro 401 confirma que el token no vale (un 403 de /users/me no; revisión final 2, N6).
			if ( 401 !== $mc ) return self::out( 0 === $mc ? 'net' : 'api', 'Mercado Pago rechazó la operación (HTTP 401): ' . self::error_text( $json ), $json, $code );
		}
		if ( 401 === $code ) {
			update_option( self::STOP, array( 'fp' => $this->fingerprint(), 't' => time(), 'code' => $code ), false );
			if ( function_exists( 'do_action' ) ) do_action( 'digitalisimo_hosting_mp_blocked', $code );
			return self::out( 'auth', 'Mercado Pago rechazó el access token (HTTP ' . $code . '): se detuvieron todos los cobros automáticos hasta que guardes uno correcto.', null, $code );
		}
		if ( 403 === $code ) return self::out( 'api', 'Mercado Pago rechazó la operación (HTTP 403): ' . self::error_text( $json ), $json, $code );
		if ( 429 === $code || $code >= 500 || 0 === $code ) return self::out( 'net', 'Mercado Pago no pudo atender la petición (HTTP ' . $code . '); se reintenta más tarde.', null, $code );
		if ( $code >= 400 ) return self::out( 'api', 'Mercado Pago respondió un error (HTTP ' . $code . '): ' . self::error_text( $json ), $json, $code );
		if ( ! is_array( $json ) ) return self::out( 'data', 'La respuesta de Mercado Pago no se entiende (HTTP ' . $code . ').', null, $code );
		return self::out( 'ok', '', $json, $code );
	}

	/** El texto de un error de Mercado Pago, corto y sin nada que no sea texto. */
	private static function error_text( $json ) {
		if ( ! is_array( $json ) ) return 'sin detalle';
		$parts = array();
		foreach ( array( 'message', 'error' ) as $k ) if ( ! empty( $json[ $k ] ) && is_string( $json[ $k ] ) ) $parts[] = $json[ $k ];
		foreach ( (array) ( $json['cause'] ?? array() ) as $c ) if ( is_array( $c ) && ! empty( $c['description'] ) && is_string( $c['description'] ) ) $parts[] = $c['description'];
		return substr( sanitize_text_field( implode( ' · ', array_unique( $parts ) ) ?: 'sin detalle' ), 0, 300 );
	}

	private function id_path( $prefix, $id, $suffix = '' ) { return self::valid_id( $id ) ? $prefix . rawurlencode( (string) $id ) . $suffix : null; }
	private static function bad_id() { return self::out( 'data', 'Identificador de Mercado Pago no válido.' ); }

	// ── Suscripciones (preapproval) ─────────────────────────────────────────────────────────────────────────────

	public function create_preapproval( array $body, $idem ) { return $this->request( 'POST', '/preapproval', $body, $idem ); }
	/** Las suscripciones de una referencia nuestra (dhs-{servicio}-{parte}): para no crear dos si una respuesta se perdió. */
	public function search_preapprovals( $external_reference ) { return preg_match( '/^[A-Za-z0-9_-]{1,64}$/', (string) $external_reference ) ? $this->request( 'GET', '/preapproval/search?' . http_build_query( array( 'external_reference' => (string) $external_reference, 'limit' => 50 ) ) ) : self::bad_id(); }
	public function get_preapproval( $id ) { $p = $this->id_path( '/preapproval/', $id ); return $p ? $this->request( 'GET', $p ) : self::bad_id(); }
	public function update_preapproval( $id, array $body, $idem ) { $p = $this->id_path( '/preapproval/', $id ); return $p ? $this->request( 'PUT', $p, $body, $idem ) : self::bad_id(); }

	// ── Cuotas, pagos, reembolsos y tokens ──────────────────────────────────────────────────────────────────────

	public function get_authorized_payment( $id ) { $p = $this->id_path( '/authorized_payments/', $id ); return $p ? $this->request( 'GET', $p ) : self::bad_id(); }
	public function search_authorized_payments( $preapproval_id ) { return self::valid_id( $preapproval_id ) ? $this->request( 'GET', '/authorized_payments/search?' . http_build_query( array( 'preapproval_id' => (string) $preapproval_id, 'limit' => 50 ) ) ) : self::bad_id(); }
	public function get_payment( $id ) { $p = $this->id_path( '/v1/payments/', $id ); return $p ? $this->request( 'GET', $p ) : self::bad_id(); }
	public function refund_payment( $id, $idem ) { $p = $this->id_path( '/v1/payments/', $id, '/refunds' ); return $p ? $this->request( 'POST', $p, (object) array(), $idem ) : self::bad_id(); }
	public function get_card_token( $id ) { $p = $this->id_path( '/v1/card_tokens/', $id ); return $p ? $this->request( 'GET', $p ) : self::bad_id(); }

	// ── Pagos automáticos (Automatic Payments): sólo con la autorización comercial de Mercado Pago ─────────────────

	public function create_customer( array $body, $idem ) { return $this->request( 'POST', '/v1/customers', $body, $idem ); }
	public function add_card( $customer_id, $token, $idem ) { $p = $this->id_path( '/v1/customers/', $customer_id, '/cards' ); return $p ? $this->request( 'POST', $p, array( 'token' => (string) $token ), $idem ) : self::bad_id(); }
	public function create_order( array $body, $idem ) { return $this->request( 'POST', '/v1/orders', $body, $idem ); }
}
