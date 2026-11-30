<?php
/**
 * Mercado Pago simulado para las pruebas de la renovación automática de DIGITALÍSIMO Hosting (se carga después de
 * fixtures/hosting-wp.php). Contesta por `pre_http_request` lo que usa el plugin, con la forma de las respuestas de la
 * referencia pública (POST/GET/PUT /preapproval, GET /authorized_payments/{id} y /search, GET /v1/payments/{id}, POST
 * /v1/payments/{id}/refunds, GET /v1/card_tokens/{id}, POST /v1/customers, /cards y /v1/orders). Nada sale de la
 * máquina. Estado en $GLOBALS['mp']; cada llamada anotada en $GLOBALS['mp']['calls'] SIN el token (sólo si coincidía).
 * Modos: 'auth' (401), 'policy403' (403 de una política antifraude), 'lose_create' (crea la suscripción y la respuesta se
 * pierde), timeout N (las próximas N no llegan), move_ok (si PUT acepta start_date).
 */
if ( ! function_exists( 'wp_remote_request' ) ) {
	function wp_remote_request( $url, $args = array() ) {
		$GLOBALS['http'][] = array( 'url' => $url, 'method' => $args['method'] ?? 'GET' );
		$r = apply_filters( 'pre_http_request', false, $args, $url );
		return false === $r ? new WP_Error( 'http_request_failed', 'Sin red en la prueba' ) : $r;
	}
}
if ( ! function_exists( 'home_url' ) ) { function home_url( $p = '' ) { return 'https://tienda.test' . $p; } }
if ( ! function_exists( 'rest_url' ) ) { function rest_url( $p = '' ) { return 'https://tienda.test/wp-json/' . ltrim( $p, '/' ); } }
if ( ! function_exists( 'is_user_logged_in' ) ) { function is_user_logged_in() { return get_current_user_id() > 0; } }
if ( ! function_exists( 'wp_enqueue_script' ) ) { function wp_enqueue_script( $h, $src = '', $deps = array(), $v = false, $f = false ) { $GLOBALS['scripts'][ $h ] = $src; } }
if ( ! function_exists( 'wp_localize_script' ) ) { function wp_localize_script( $h, $name, $data ) { $GLOBALS['localized'][ $h ] = $data; } }
if ( ! class_exists( 'WP_REST_Response' ) ) { class WP_REST_Response { public $data; public $status; public function __construct( $d = null, $s = 200 ) { $this->data = $d; $this->status = $s; } public function get_status() { return $this->status; } public function get_data() { return $this->data; } } }
/** Una petición REST: cabeceras, parámetros y el cuerpo JSON. */
class Digi_Test_REST_Request {
	public $headers = array(); public $params = array(); public $json = array();
	public function __construct( array $params = array(), array $headers = array(), array $json = array() ) { $this->params = $params; $this->headers = array_change_key_case( $headers, CASE_LOWER ); $this->json = $json; }
	public function get_header( $k ) { return $this->headers[ strtolower( $k ) ] ?? null; }
	public function get_param( $k ) { return $this->params[ $k ] ?? null; }
	public function get_json_params() { return $this->json; }
}
/** IVA de México (16 %) como lo da WooCommerce con la tabla de impuestos de la tienda: sólo a direcciones en MX. */
if ( ! class_exists( 'WC_Tax' ) ) {
	class WC_Tax {
		public static function find_rates( $args = array() ) { return 'MX' === ( $args['country'] ?? '' ) ? array( 1 => array( 'rate' => 16.0, 'label' => 'IVA', 'shipping' => 'no', 'compound' => 'no' ) ) : array(); }
		public static function calc_tax( $price, $rates, $inclusive = false ) { $out = array(); foreach ( (array) $rates as $k => $r ) $out[ $k ] = round( (float) $price * (float) $r['rate'] / 100, 2 ); return $out; }
	}
}

function mp_reset() {
	$GLOBALS['mp'] = array( 'token' => 'TEST-TOKEN-OK-1234567890', 'pre' => array(), 'ap' => array(), 'pay' => array(), 'tokens' => array(), 'calls' => array(), 'refunds' => array(), 'orders' => array(), 'mode' => '', 'timeout' => 0, 'move_ok' => true, 'n' => 0, 'used' => array() );
}
mp_reset();
/** Un token de tarjeta de un solo uso, como lo deja MercadoPago.js en el navegador. */
function mp_token( $last4 = '4242' ) { $id = 'tok' . ( ++$GLOBALS['mp']['n'] ) . 'abc'; $GLOBALS['mp']['tokens'][ $id ] = array( 'id' => $id, 'last_four_digits' => $last4, 'first_six_digits' => '407559', 'expiration_month' => 11, 'expiration_year' => 2030 ); return $id; }
function mp_json( $data, $code = 200 ) { return array( 'response' => array( 'code' => $code ), 'body' => json_encode( $data ), 'headers' => array() ); }
function mp_calls( $method, $prefix ) { return array_values( array_filter( $GLOBALS['mp']['calls'], function ( $c ) use ( $method, $prefix ) { return $c['method'] === $method && 0 === strpos( $c['path'], $prefix ); } ) ); }
function mp_iso( $ts ) { return gmdate( 'Y-m-d\TH:i:s.000-06:00', (int) $ts - 6 * 3600 ); }
/**
 * Una cuota de la suscripción $pre (como la deja Mercado Pago): $pay_status approved|rejected; $status processed|recycling.
 * Con approved o processed, el siguiente cobro de la suscripción avanza su frecuencia (como Mercado Pago).
 */
function mp_ap( $pre, $pay_status, $status = 'processed', $amount = null, $debit = null, array $extra = array() ) {
	$m = &$GLOBALS['mp'];
	$p = $m['pre'][ $pre ];
	$n = ++$m['n'];
	$pid = (string) ( 90000 + $n );
	$apid = (string) ( 70000 + $n );
	$amount = null !== $amount ? $amount : $p['auto_recurring']['transaction_amount'];
	$debit = null !== $debit ? $debit : strtotime( $p['next_payment_date'] );
	$m['pay'][ $pid ] = $extra['payment'] ?? array( 'id' => (int) $pid, 'status' => $pay_status, 'status_detail' => 'approved' === $pay_status ? 'accredited' : 'cc_rejected_insufficient_amount', 'transaction_amount' => $amount, 'currency_id' => 'MXN', 'live_mode' => false, 'collector_id' => 999, 'metadata' => array( 'preapproval_id' => $pre ), 'payer' => array( 'email' => (string) ( $p['payer_email'] ?? '' ) ) );
	$m['ap'][ $apid ] = array( 'id' => (int) $apid, 'preapproval_id' => $pre, 'type' => 'online', 'status' => $status, 'external_reference' => $p['external_reference'], 'transaction_amount' => $amount, 'currency_id' => 'MXN', 'debit_date' => mp_iso( $debit ), 'retry_attempt' => 'recycling' === $status ? 1 : 0, 'payment' => array( 'id' => (int) $pid, 'status' => $pay_status, 'status_detail' => $m['pay'][ $pid ]['status_detail'] ) );
	if ( 'processed' === $status ) { $f = (int) $p['auto_recurring']['frequency']; $m['pre'][ $pre ]['next_payment_date'] = mp_iso( Digitalisimo_Hosting_Provisioning::add_months( strtotime( $p['next_payment_date'] ), $f ) ); }
	return $apid;
}
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( false !== $pre || 0 !== strpos( (string) $url, 'https://api.mercadopago.com/' ) ) return $pre;
	$m = &$GLOBALS['mp'];
	$path = substr( $url, strlen( 'https://api.mercadopago.com' ) );
	$method = strtoupper( $args['method'] ?? 'GET' );
	$body = isset( $args['body'] ) ? json_decode( (string) $args['body'], true ) : null;
	$auth = (string) ( $args['headers']['Authorization'] ?? '' );
	$m['calls'][] = array( 'method' => $method, 'path' => $path, 'body' => $body, 'idem' => (string) ( $args['headers']['X-Idempotency-Key'] ?? '' ), 'auth_ok' => 'Bearer ' . $m['token'] === $auth, 'in_url' => false !== strpos( $url, $m['token'] ) );
	if ( $m['timeout'] > 0 ) { $m['timeout']--; return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ); }
	if ( 'token403' === $m['mode'] ) return mp_json( array( 'message' => 'invalid card_token_id', 'error' => 'forbidden', 'status' => 403 ), 403 );
	if ( 'card401me403' === $m['mode'] ) return '/users/me' === parse_url( $path, PHP_URL_PATH ) ? mp_json( array( 'message' => 'forbidden', 'status' => 403 ), 403 ) : mp_json( array( 'message' => 'unauthorized', 'status' => 401 ), 401 );
	if ( ! empty( $m['pay500'] ) && 0 === strpos( (string) parse_url( $path, PHP_URL_PATH ), '/v1/payments/' ) && 'GET' === $method ) return mp_json( array( 'message' => 'internal_error' ), 500 );
	if ( 'GET' === $method && preg_match( '#^/preapproval/(\w+)$#', (string) parse_url( $path, PHP_URL_PATH ), $fm ) && in_array( $fm[1], (array) ( $m['fail_pre'] ?? array() ), true ) ) return mp_json( array( 'message' => 'internal_error' ), 500 );
	if ( 'card401' === $m['mode'] && '/users/me' !== parse_url( $path, PHP_URL_PATH ) ) return mp_json( array( 'message' => 'unauthorized', 'status' => 401 ), 401 );
	if ( 'policy403' === $m['mode'] ) return mp_json( array( 'message' => 'PA_UNAUTHORIZED_RESULT_FROM_POLICIES', 'error' => 'forbidden', 'status' => 403 ), 403 );
	if ( 'auth' === $m['mode'] || 'Bearer ' . $m['token'] !== $auth ) return mp_json( array( 'message' => 'invalid access token', 'error' => 'unauthorized', 'status' => 401 ), 401 );
	$q = array(); parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
	if ( 'GET' === $method && '/users/me' === parse_url( $path, PHP_URL_PATH ) ) return mp_json( array( 'id' => 999, 'site_id' => 'MLM' ) );
	$p = (string) parse_url( $path, PHP_URL_PATH );
	if ( 'POST' === $method && '/preapproval' === $p ) {
		$tok = (string) ( $body['card_token_id'] ?? '' );
		if ( ! isset( $m['tokens'][ $tok ] ) || isset( $m['used'][ $tok ] ) ) return mp_json( array( 'message' => 'Invalid card token', 'error' => 'bad_request', 'status' => 400, 'cause' => array( array( 'description' => 'card_token_id inválido o ya usado' ) ) ), 400 );
		$m['used'][ $tok ] = true;
		$id = '2c938084' . substr( md5( 'pre' . ( ++$m['n'] ) ), 0, 24 );
		$m['pre'][ $id ] = array( 'id' => $id, 'payer_id' => 555, 'collector_id' => 999, 'application_id' => 123, 'status' => 'authorized', 'reason' => $body['reason'], 'payer_email' => $body['payer_email'] ?? '', 'external_reference' => $body['external_reference'], 'date_created' => mp_iso( time() ), 'init_point' => 'https://www.mercadopago.com.mx/subscriptions/checkout?preapproval_id=' . $id, 'auto_recurring' => $body['auto_recurring'], 'next_payment_date' => $body['auto_recurring']['start_date'], 'payment_method_id' => 'visa', 'card_id' => 1234567, 'summarized' => array( 'quotas' => null, 'charged_quantity' => 0, 'semaphore' => 'green' ) );
		if ( 'lose_create' === $m['mode'] ) { $m['mode'] = ''; return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ); } // Mercado Pago la creó; la respuesta se perdió
		return mp_json( $m['pre'][ $id ], 201 );
	}
	if ( 'GET' === $method && '/preapproval/search' === $p ) return mp_json( array( 'paging' => array( 'offset' => 0, 'limit' => 50 ), 'results' => array_values( array_filter( $m['pre'], function ( $x ) use ( $q ) { return $x['external_reference'] === ( $q['external_reference'] ?? '§' ); } ) ) ) );
	if ( preg_match( '#^/preapproval/([A-Za-z0-9]+)$#', $p, $mm ) ) {
		if ( ! isset( $m['pre'][ $mm[1] ] ) ) return mp_json( array( 'message' => 'not found', 'status' => 404 ), 404 );
		if ( 'GET' === $method ) return mp_json( $m['pre'][ $mm[1] ] );
		if ( 'PUT' === $method ) {
			$x = &$m['pre'][ $mm[1] ];
			if ( 'canceled' === $x['status'] ) return mp_json( array( 'message' => 'You can not modify a cancelled preapproval', 'status' => 400 ), 400 );
			if ( isset( $body['auto_recurring']['start_date'] ) ) { if ( ! $m['move_ok'] ) return mp_json( array( 'message' => 'start_date can not be modified', 'status' => 400 ), 400 ); $x['next_payment_date'] = $body['auto_recurring']['start_date']; }
			if ( isset( $body['status'] ) ) $x['status'] = $body['status'];
			if ( isset( $body['external_reference'] ) ) { if ( ! empty( $m['ref_fail'] ) ) return mp_json( array( 'message' => 'external_reference can not be modified', 'status' => 400 ), 400 ); $x['external_reference'] = (string) $body['external_reference']; }
			if ( isset( $body['card_token_id'] ) ) { if ( ! isset( $m['tokens'][ $body['card_token_id'] ] ) || isset( $m['used'][ $body['card_token_id'] ] ) ) return mp_json( array( 'message' => 'Invalid card token', 'status' => 400 ), 400 ); $m['used'][ $body['card_token_id'] ] = true; }
			if ( isset( $body['auto_recurring']['transaction_amount'] ) ) $x['auto_recurring']['transaction_amount'] = $body['auto_recurring']['transaction_amount'];
			return mp_json( $x );
		}
	}
	if ( 'GET' === $method && '/authorized_payments/search' === $p ) return mp_json( array( 'paging' => array( 'offset' => 0, 'limit' => 50 ), 'results' => array_values( array_filter( $m['ap'], function ( $a ) use ( $q ) { return $a['preapproval_id'] === ( $q['preapproval_id'] ?? '' ); } ) ) ) );
	if ( 'GET' === $method && preg_match( '#^/authorized_payments/(\d+)$#', $p, $mm ) ) return isset( $m['ap'][ $mm[1] ] ) ? mp_json( $m['ap'][ $mm[1] ] ) : mp_json( array( 'message' => 'not found' ), 404 );
	if ( 'GET' === $method && preg_match( '#^/v1/payments/(\d+)$#', $p, $mm ) ) return isset( $m['pay'][ $mm[1] ] ) ? mp_json( $m['pay'][ $mm[1] ] ) : mp_json( array( 'message' => 'not found' ), 404 );
	if ( 'POST' === $method && preg_match( '#^/v1/payments/(\d+)/refunds$#', $p, $mm ) && ! empty( $m['refund_fail'] ) ) return mp_json( array( 'message' => 'refund not allowed', 'status' => 400 ), 400 );
	if ( 'POST' === $method && preg_match( '#^/v1/payments/(\d+)/refunds$#', $p, $mm ) ) { $m['refunds'][] = $mm[1]; $m['pay'][ $mm[1] ]['status'] = 'refunded'; return mp_json( array( 'id' => 1, 'payment_id' => (int) $mm[1], 'status' => 'approved' ), 201 ); }
	if ( 'GET' === $method && preg_match( '#^/v1/card_tokens/(\w+)$#', $p, $mm ) ) return isset( $m['tokens'][ $mm[1] ] ) ? mp_json( $m['tokens'][ $mm[1] ] ) : mp_json( array( 'message' => 'not found' ), 404 );
	if ( 'POST' === $method && '/v1/customers' === $p ) return mp_json( array( 'id' => '1234-cust', 'email' => $body['email'] ), 201 );
	if ( 'POST' === $method && preg_match( '#^/v1/customers/([\w-]+)/cards$#', $p ) ) return mp_json( array( 'id' => '9876', 'payment_method' => array( 'id' => 'visa' ), 'last_four_digits' => '4242' ), 201 );
	if ( 'POST' === $method && '/v1/orders' === $p ) { $m['orders'][] = $body; return mp_json( array( 'id' => 'ORD01', 'status' => 'processed', 'transactions' => array( 'payments' => array( array( 'id' => 'PAY01', 'status' => 'processed' ) ) ) ), 201 ); }
	return mp_json( array( 'message' => 'unknown route ' . $method . ' ' . $p ), 404 );
}, 10, 3 );

/** El aviso de Mercado Pago, firmado con $secret como lo firma Mercado Pago (o mal firmado, para probar). */
function mp_webhook( $type, $data_id, $secret, array $opt = array() ) {
	$ts = (string) ( $opt['ts'] ?? time() );
	$rid = array_key_exists( 'rid', $opt ) ? $opt['rid'] : 'req-' . md5( $type . $data_id . microtime() );
	$sign_id = $opt['sign_id'] ?? strtolower( (string) $data_id );
	$manifest = 'id:' . $sign_id . ';request-id:' . $rid . ';ts:' . $ts . ';';
	$v1 = $opt['v1'] ?? hash_hmac( 'sha256', $manifest, $secret );
	$_SERVER['QUERY_STRING'] = 'data.id=' . rawurlencode( (string) $data_id ) . '&type=' . rawurlencode( $type );
	$headers = array( 'x-signature' => 'ts=' . $ts . ',v1=' . $v1 );
	if ( null !== $rid ) $headers['x-request-id'] = $rid;
	$req = new Digi_Test_REST_Request( array( 'data_id' => $data_id, 'type' => $type ), $headers, $opt['body'] ?? array( 'action' => 'created', 'type' => $type, 'data' => array( 'id' => $data_id ), 'user_id' => 999, 'live_mode' => false ) );
	$res = Digitalisimo_Hosting_Subscriptions::webhook( $req );
	$_SERVER['QUERY_STRING'] = '';
	return $res;
}
