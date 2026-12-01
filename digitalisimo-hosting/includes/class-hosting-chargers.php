<?php
defined( 'ABSPATH' ) || exit;

/**
 * El «cobrador» de la renovación automática: quién le cobra al cliente cada periodo. Dos implementaciones detrás de la
 * misma interfaz (investigación del 2026-11-27, §3 y §4.1):
 *
 *  - Preapproval (Suscripciones de Mercado Pago, abierta a cualquier vendedor): Mercado Pago guarda la fecha y el monto y
 *    cobra solo; el plugin sólo crea la suscripción, cambia monto, tarjeta o fecha, y concilia lo cobrado.
 *  - Automatic (Pagos automáticos, cobro sin CVV que dispara la tienda): pide la autorización comercial de Mercado Pago
 *    («Recurring payment credential»). El dueño la pide en paralelo (decisión del 2026-11-29). Queda preparado y apagado:
 *    sólo se puede elegir con la constante DIGITALISIMO_MP_AUTOMATIC_PAYMENTS en wp-config.php, después de que Mercado
 *    Pago la conceda y de probarlo en sandbox (el cuerpo de /v1/orders sigue la documentación, sin verificar).
 *
 * Cada método devuelve el resultado del cliente (kind ok|net|auth|api|data|config) y, si es ok, en `sub` lo que se
 * guarda del cobro en el servicio (nunca el número de tarjeta ni el token).
 */
interface Digitalisimo_Hosting_Charger {
	/** preapproval o automatic. */
	public function id();
	/** ¿La tienda dispara cada cobro (true) o lo programa Mercado Pago (false)? */
	public function store_driven();
	/** Alta con el token de tarjeta de un solo uso. $plan: reason, ref, email, back_url, freq, amount, currency, start, end. */
	public function enroll( array $plan, $token );
	public function change_card( array $sub, $token );
	public function cancel( array $sub );
	public function set_amount( array $sub, $amount, $currency );
	/** Mueve el siguiente cobro a $start (timestamp). */
	public function reschedule( array $sub, $start, $end );
	/** Sólo los que dispara la tienda: cobra $amount ahora. */
	public function charge( array $sub, $amount, $currency, $ref, $idem );
}

/** Suscripciones de Mercado Pago sin plan asociado (una por servicio y parte). */
class Digitalisimo_Hosting_Charger_Preapproval implements Digitalisimo_Hosting_Charger {
	/** @var Digitalisimo_Hosting_MercadoPago */
	private $api;
	public function __construct( $api ) { $this->api = $api; }
	public function id() { return 'preapproval'; }
	public function store_driven() { return false; }

	/** Fecha como la pide Mercado Pago (ISO 8601 con milisegundos y zona). */
	public static function iso( $ts ) { return gmdate( 'Y-m-d\TH:i:s.000\Z', (int) $ts ); }

	public function enroll( array $plan, $token ) {
		$body = array(
			'reason'             => substr( (string) $plan['reason'], 0, 250 ),
			'external_reference' => (string) $plan['ref'],
			'payer_email'        => (string) $plan['email'],
			'card_token_id'      => (string) $token,
			'status'             => 'authorized',
			'back_url'           => (string) $plan['back_url'],
			// start_date sólo cuenta junto con end_date (referencia de POST /preapproval).
			'auto_recurring'     => array( 'frequency' => (int) $plan['freq'], 'frequency_type' => 'months', 'start_date' => self::iso( $plan['start'] ), 'end_date' => self::iso( $plan['end'] ), 'transaction_amount' => round( (float) $plan['amount'], 2 ), 'currency_id' => (string) $plan['currency'] ),
		);
		$r = $this->api->create_preapproval( $body, Digitalisimo_Hosting_MercadoPago::idem( 'enroll|' . $plan['ref'] . '|' . $token ) );
		if ( 'ok' !== $r['kind'] ) return $r;
		$d = (array) $r['data'];
		if ( empty( $d['id'] ) || ! Digitalisimo_Hosting_MercadoPago::valid_id( $d['id'] ) ) return array( 'kind' => 'data', 'message' => 'Mercado Pago no devolvió el número de la suscripción.', 'data' => null, 'code' => 0 );
		$r['sub'] = array( 'type' => 'preapproval', 'id' => (string) $d['id'], 'status' => (string) ( $d['status'] ?? 'authorized' ), 'collector' => (string) ( $d['collector_id'] ?? '' ), 'next' => isset( $d['next_payment_date'] ) ? (int) strtotime( (string) $d['next_payment_date'] ) : (int) $plan['start'] );
		return $r;
	}

	public function change_card( array $sub, $token ) { return $this->api->update_preapproval( $sub['id'], array( 'card_token_id' => (string) $token ), Digitalisimo_Hosting_MercadoPago::idem( 'card|' . $sub['id'] . '|' . $token ) ); }

	public function cancel( array $sub ) { return $this->api->update_preapproval( $sub['id'], array( 'status' => 'canceled' ), Digitalisimo_Hosting_MercadoPago::idem( 'cancel|' . $sub['id'] ) ); }

	public function set_amount( array $sub, $amount, $currency ) { return $this->api->update_preapproval( $sub['id'], array( 'auto_recurring' => array( 'transaction_amount' => round( (float) $amount, 2 ), 'currency_id' => (string) $currency ) ), Digitalisimo_Hosting_MercadoPago::idem( 'amount|' . $sub['id'] . '|' . round( (float) $amount, 2 ) . '|' . gmdate( 'Y-m-d' ) ) ); }

	/**
	 * Mueve la fecha del siguiente cobro (tras un pago manual o por enlace del mismo periodo). La referencia pública de
	 * PUT /preapproval no confirma que start_date se pueda cambiar: quien llama comprueba con GET que next_payment_date
	 * quedó donde debía y, si no, pausa la suscripción hasta esa fecha (sin verificar en sandbox: ver el informe).
	 */
	public function reschedule( array $sub, $start, $end ) { return $this->api->update_preapproval( $sub['id'], array( 'auto_recurring' => array( 'start_date' => self::iso( $start ), 'end_date' => self::iso( $end ) ) ), Digitalisimo_Hosting_MercadoPago::idem( 'move|' . $sub['id'] . '|' . (int) $start ) ); }

	public function pause( array $sub, $key ) { return $this->api->update_preapproval( $sub['id'], array( 'status' => 'paused' ), Digitalisimo_Hosting_MercadoPago::idem( 'pause|' . $sub['id'] . '|' . $key ) ); }
	public function resume( array $sub, $key ) { return $this->api->update_preapproval( $sub['id'], array( 'status' => 'authorized' ), Digitalisimo_Hosting_MercadoPago::idem( 'resume|' . $sub['id'] . '|' . $key ) ); }

	public function charge( array $sub, $amount, $currency, $ref, $idem ) { return array( 'kind' => 'data', 'message' => 'Con Suscripciones cobra Mercado Pago, no la tienda.', 'data' => null, 'code' => 0 ); }
}

/**
 * Pagos automáticos de Mercado Pago (cobro iniciado por el comercio, sin CVV). PREPARADO, SIN VERIFICAR: Mercado Pago
 * exige autorización comercial («You need authorization from the Sales team to use this feature»). Alta: cliente y
 * tarjeta guardada (/v1/customers y /v1/customers/{id}/cards con el token); cada cobro: POST /v1/orders con
 * automatic_payments y X-Idempotency-Key, disparado por la revisión diaria en la fecha de cobro.
 * https://www.mercadopago.com.mx/developers/es/docs/automatic-payments-orders/process-recurring-payments
 */
class Digitalisimo_Hosting_Charger_Automatic implements Digitalisimo_Hosting_Charger {
	/** @var Digitalisimo_Hosting_MercadoPago */
	private $api;
	public function __construct( $api ) { $this->api = $api; }
	public function id() { return 'automatic'; }
	public function store_driven() { return true; }

	/** ¿La constante está en wp-config.php (el permiso de Mercado Pago ya concedido)? */
	public static function allowed() { return defined( 'DIGITALISIMO_MP_AUTOMATIC_PAYMENTS' ) && DIGITALISIMO_MP_AUTOMATIC_PAYMENTS; }

	/**
	 * ¿Esta versión puede cobrar con Pagos automáticos? Todavía NO: la respuesta de /v1/orders (estado `processed`, el pago
	 * con id de la orden y no de /v1/payments) no se ha verificado en sandbox, y aplicar un cobro sin confirmarlo es cobrar
	 * sin renovar (revisión final, A4). Hasta entonces la vía queda cerrada aunque se defina la constante.
	 */
	const VERIFIED = false;
	public static function usable() { return self::VERIFIED && self::allowed(); }

	public function enroll( array $plan, $token ) {
		$c = $this->api->create_customer( array( 'email' => (string) $plan['email'] ), Digitalisimo_Hosting_MercadoPago::idem( 'customer|' . $plan['ref'] . '|' . $plan['email'] ) );
		if ( 'ok' !== $c['kind'] ) return $c;
		$cid = (string) ( $c['data']['id'] ?? '' );
		$card = $this->api->add_card( $cid, $token, Digitalisimo_Hosting_MercadoPago::idem( 'card|' . $cid . '|' . $token ) );
		if ( 'ok' !== $card['kind'] ) return $card;
		$card['sub'] = array( 'type' => 'automatic', 'id' => 'ap-' . substr( md5( $cid . '|' . $plan['ref'] ), 0, 16 ), 'customer' => $cid, 'card' => (string) ( $card['data']['id'] ?? '' ), 'method' => (string) ( $card['data']['payment_method']['id'] ?? '' ), 'status' => 'authorized', 'next' => (int) $plan['start'] );
		return $card;
	}

	public function change_card( array $sub, $token ) {
		$card = $this->api->add_card( $sub['customer'] ?? '', $token, Digitalisimo_Hosting_MercadoPago::idem( 'card|' . ( $sub['customer'] ?? '' ) . '|' . $token ) );
		if ( 'ok' === $card['kind'] ) $card['sub'] = array( 'card' => (string) ( $card['data']['id'] ?? '' ), 'method' => (string) ( $card['data']['payment_method']['id'] ?? '' ) );
		return $card;
	}

	/** Nada que cancelar allá: la tienda deja de disparar cobros. */
	public function cancel( array $sub ) { return array( 'kind' => 'ok', 'message' => '', 'data' => array(), 'code' => 200 ); }
	public function set_amount( array $sub, $amount, $currency ) { return array( 'kind' => 'ok', 'message' => '', 'data' => array(), 'code' => 200 ); }
	public function reschedule( array $sub, $start, $end ) { return array( 'kind' => 'ok', 'message' => '', 'data' => array( 'next_payment_date' => gmdate( 'c', (int) $start ) ), 'code' => 200 ); }

	public function charge( array $sub, $amount, $currency, $ref, $idem ) {
		$amt = number_format( (float) $amount, 2, '.', '' );
		$body = array(
			'type'               => 'online',
			'processing_mode'    => 'automatic',
			'external_reference' => (string) $ref,
			'total_amount'       => $amt,
			'currency'           => (string) $currency,
			'payer'              => array( 'customer_id' => (string) ( $sub['customer'] ?? '' ) ),
			'transactions'       => array( 'payments' => array( array(
				'amount'             => $amt,
				'payment_method'     => array( 'id' => (string) ( $sub['method'] ?? '' ), 'type' => 'credit_card' ),
				'automatic_payments' => array( 'card_id' => (string) ( $sub['card'] ?? '' ), 'retries' => 3 ),
				'stored_credential'  => array( 'payment_initiator' => 'merchant', 'reason' => 'recurring' ),
			) ) ),
		);
		return $this->api->create_order( $body, (string) $idem );
	}
}

/**
 * Cualquier pasarela de WooCommerce con cobro recurrente (decisión del dueño del 2026-11-30: «los productos y servicios no
 * deben estar limitados a un pago ni a una plataforma»). Mercado Pago es una más.
 *
 * Usa el contrato que ya cumplen las pasarelas con cobros recurrentes de WooCommerce: tarjeta guardada del cliente
 * (WC_Payment_Token de esa pasarela, que el cliente agrega en Mi cuenta → Métodos de pago) y la acción
 * `woocommerce_scheduled_subscription_payment_{pasarela}( $monto, $pedido )`, con la que la pasarela cobra un pedido con la
 * tarjeta guardada. Lo dispara la tienda en la fecha de cobro sobre el MISMO pedido de renovación que el cliente puede pagar
 * con el enlace: si la pasarela lo cobra, la renovación de siempre corre sola; si no, ese periodo cae a pago con enlace con
 * todas las formas de pago. Algunas pasarelas sólo atienden esa acción con WooCommerce Subscriptions activo o leen datos
 * propios del pedido: el filtro `digitalisimo_hosting_prepare_recurring_order` deja ponerlos. Hay que probar cada pasarela
 * en su modo de prueba antes de ofrecerla.
 */
class Digitalisimo_Hosting_Charger_WC implements Digitalisimo_Hosting_Charger {
	const PREFIX = 'wc:';
	/** @var string */
	private $gateway;
	public function __construct( $gateway ) { $this->gateway = sanitize_key( (string) $gateway ); }
	public function id() { return self::PREFIX . $this->gateway; }
	public function gateway() { return $this->gateway; }
	public function store_driven() { return true; }

	/**
	 * Las pasarelas activas que aceptan cobro recurrente con tarjeta guardada: id => nombre. (Filtro
	 * `digitalisimo_hosting_recurring_gateways` para agregar o quitar.)
	 */
	public static function available() {
		$out = array();
		$pg = function_exists( 'WC' ) && WC() && method_exists( WC(), 'payment_gateways' ) ? WC()->payment_gateways() : null;
		$gws = $pg && method_exists( $pg, 'payment_gateways' ) ? (array) $pg->payment_gateways() : array();
		foreach ( $gws as $gid => $gw ) {
			if ( ! is_object( $gw ) || ( isset( $gw->enabled ) && 'yes' !== $gw->enabled ) || ! method_exists( $gw, 'supports' ) || ! $gw->supports( 'tokenization' ) ) continue;
			if ( ! function_exists( 'has_action' ) || ! has_action( 'woocommerce_scheduled_subscription_payment_' . $gid ) ) continue;
			$out[ sanitize_key( (string) $gid ) ] = method_exists( $gw, 'get_title' ) ? wp_strip_all_tags( (string) $gw->get_title() ) : (string) $gid;
		}
		return function_exists( 'apply_filters' ) ? (array) apply_filters( 'digitalisimo_hosting_recurring_gateways', $out ) : $out;
	}

	public function usable() { return isset( self::available()[ $this->gateway ] ); }

	/**
	 * ¿La pasarela está en su modo de prueba (sandbox)? Sus cobros no son reales, pero la renovación sí lo sería. Se mira la
	 * opción de prueba más común de las pasarelas de WooCommerce (testmode, sandbox, test_mode, environment, mode) y el
	 * filtro `digitalisimo_hosting_gateway_sandbox`.
	 */
	public function in_sandbox() {
		$pg = function_exists( 'WC' ) && WC() && method_exists( WC(), 'payment_gateways' ) ? WC()->payment_gateways() : null;
		$gws = $pg && method_exists( $pg, 'payment_gateways' ) ? (array) $pg->payment_gateways() : array();
		$gw = $gws[ $this->gateway ] ?? null;
		$sb = false;
		if ( is_object( $gw ) && method_exists( $gw, 'get_option' ) ) {
			foreach ( array( 'testmode', 'sandbox', 'test_mode', 'sandbox_mode' ) as $k ) if ( 'yes' === $gw->get_option( $k ) ) $sb = true;
			foreach ( array( 'environment', 'mode' ) as $k ) if ( in_array( strtolower( (string) $gw->get_option( $k ) ), array( 'sandbox', 'test', 'testing' ), true ) ) $sb = true;
		}
		return function_exists( 'apply_filters' ) ? (bool) apply_filters( 'digitalisimo_hosting_gateway_sandbox', $sb, $this->gateway ) : $sb;
	}

	/** Las tarjetas guardadas del cliente en esta pasarela: id => array( brand, last4, exp ). */
	public function tokens_of( $user_id ) {
		$out = array();
		if ( ! class_exists( 'WC_Payment_Tokens' ) || ! (int) $user_id ) return $out;
		foreach ( (array) WC_Payment_Tokens::get_customer_tokens( (int) $user_id, $this->gateway ) as $t ) {
			if ( ! is_object( $t ) || ! method_exists( $t, 'get_id' ) ) continue;
			$out[ (int) $t->get_id() ] = array( 'brand' => method_exists( $t, 'get_card_type' ) ? sanitize_key( (string) $t->get_card_type() ) : '', 'last4' => method_exists( $t, 'get_last4' ) ? (string) $t->get_last4() : '', 'exp' => method_exists( $t, 'get_expiry_month' ) ? sprintf( '%02d/%s', (int) $t->get_expiry_month(), (string) $t->get_expiry_year() ) : '' );
		}
		return $out;
	}

	/** $plan['user']: el cliente; $token: id del WC_Payment_Token (suyo y de esta pasarela). */
	public function enroll( array $plan, $token ) {
		$tid = absint( $token );
		if ( ! $tid || ! isset( $this->tokens_of( (int) ( $plan['user'] ?? 0 ) )[ $tid ] ) ) return array( 'kind' => 'api', 'message' => 'Elige una de tus tarjetas guardadas.', 'data' => null, 'code' => 0 );
		return array( 'kind' => 'ok', 'message' => '', 'data' => array(), 'code' => 200, 'sub' => array( 'type' => 'wc', 'gateway' => $this->gateway, 'token' => $tid, 'id' => 'wc-' . substr( md5( $plan['ref'] . '|' . $tid . '|' . microtime() ), 0, 16 ), 'status' => 'authorized', 'next' => (int) $plan['start'] ) );
	}

	public function change_card( array $sub, $token ) {
		$tid = absint( $token );
		$user = (int) ( $sub['user'] ?? 0 );
		if ( ! $tid || ( $user && ! isset( $this->tokens_of( $user )[ $tid ] ) ) ) return array( 'kind' => 'api', 'message' => 'Elige una de tus tarjetas guardadas.', 'data' => null, 'code' => 0 );
		return array( 'kind' => 'ok', 'message' => '', 'data' => array(), 'code' => 200, 'sub' => array( 'token' => $tid ) );
	}

	/** Nada que cancelar fuera: la tienda deja de cobrar. */
	public function cancel( array $sub ) { return array( 'kind' => 'ok', 'message' => '', 'data' => array(), 'code' => 200 ); }
	/** El monto es el del pedido de renovación de cada periodo. */
	public function set_amount( array $sub, $amount, $currency ) { return array( 'kind' => 'ok', 'message' => '', 'data' => array(), 'code' => 200 ); }
	public function reschedule( array $sub, $start, $end ) { return array( 'kind' => 'ok', 'message' => '', 'data' => array( 'next_payment_date' => gmdate( 'c', (int) $start ) ), 'code' => 200 ); }
	public function charge( array $sub, $amount, $currency, $ref, $idem ) { return array( 'kind' => 'data', 'message' => 'Esta pasarela cobra el pedido de renovación (pay_order).', 'data' => null, 'code' => 0 ); }

	/**
	 * Cobra el pedido de renovación con la tarjeta guardada: forma de pago, token y la acción de la pasarela. Devuelve
	 * ok (pagado), declined (la pasarela lo intentó y no quedó pagado) o data (no se pudo intentar).
	 */
	public function pay_order( array $sub, $order ) {
		if ( ! $order || ! method_exists( $order, 'needs_payment' ) ) return array( 'kind' => 'data', 'message' => 'Sin pedido de renovación.', 'data' => null, 'code' => 0 );
		if ( ! $order->needs_payment() ) return array( 'kind' => 'ok', 'message' => '', 'data' => array(), 'code' => 200 );
		$token = class_exists( 'WC_Payment_Tokens' ) ? WC_Payment_Tokens::get( (int) ( $sub['token'] ?? 0 ) ) : null;
		if ( ! $token || ( method_exists( $token, 'get_gateway_id' ) && $token->get_gateway_id() !== $this->gateway ) ) return array( 'kind' => 'data', 'message' => 'La tarjeta guardada ya no existe en la pasarela.', 'data' => null, 'code' => 0 );
		if ( method_exists( $order, 'set_payment_method' ) ) $order->set_payment_method( $this->gateway );
		if ( method_exists( $order, 'add_payment_token' ) ) $order->add_payment_token( $token );
		if ( function_exists( 'do_action' ) ) do_action( 'digitalisimo_hosting_prepare_recurring_order', $order, $token, $this->gateway );
		if ( method_exists( $order, 'save' ) ) $order->save();
		do_action( 'woocommerce_scheduled_subscription_payment_' . $this->gateway, (float) $order->get_total(), $order );
		$fresh = function_exists( 'wc_get_order' ) ? wc_get_order( $order->get_id() ) : $order;
		// Cobrado = «procesando» o «completado» (is_paid). «En espera» es una pasarela asíncrona que todavía no confirma: ni
		// cobrado ni rechazado (no se reintenta; revisión final 8).
		if ( $fresh && method_exists( $fresh, 'is_paid' ) && $fresh->is_paid() ) return array( 'kind' => 'ok', 'message' => '', 'data' => array(), 'code' => 200 );
		if ( $fresh && 'on-hold' === $fresh->get_status() ) return array( 'kind' => 'pending', 'message' => 'La pasarela dejó el pedido en espera.', 'data' => null, 'code' => 0 );
		return array( 'kind' => 'declined', 'message' => 'La pasarela no cobró el pedido.', 'data' => null, 'code' => 0 );
	}
}
