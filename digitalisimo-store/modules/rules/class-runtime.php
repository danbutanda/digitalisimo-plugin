<?php
/**
 * Reglas de pago y envío en la tienda. Los mismos filtros sirven al pago clásico y al de bloques (la Store API de
 * WooCommerce los respeta):
 * - `woocommerce_available_payment_gateways` oculta formas de pago (también en «Pagar pedido», con los datos del pedido);
 * - `woocommerce_package_rates` oculta envíos de cada paquete, y `woocommerce_cart_shipping_packages` mete en la huella
 *   del paquete la versión de las reglas y lo que ellas miran, para que WooCommerce no sirva tarifas viejas de su caché;
 * - `woocommerce_after_checkout_validation` (clásico) y `woocommerce_store_api_cart_errors` (bloques) no dejan pagar un
 *   pedido a un destino bloqueado, con el mensaje de la regla;
 * - con el depurador encendido, quien administra la tienda ve en el carrito y en el pago qué reglas aplicaron y por qué
 *   (en el pago de bloques, en los datos de la Store API bajo `extensions.digitalisimo-store`).
 */
namespace Digitalisimo\Store\Rules;

defined( 'ABSPATH' ) || exit;

final class Runtime {
	/** @var array Rastro de esta petición para el depurador. */
	private static $trace = array( 'payment' => array(), 'shipping' => array(), 'destination' => array() );

	public static function init() {
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'gateways' ), 100 );
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'rates' ), 100, 2 );
		add_filter( 'woocommerce_cart_shipping_packages', array( __CLASS__, 'packages' ), 100 );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'classic_validation' ), 20, 2 );
		add_action( 'woocommerce_store_api_cart_errors', array( __CLASS__, 'store_api_errors' ), 20, 2 );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'debug_box' ), 5 );
		add_action( 'woocommerce_before_cart', array( __CLASS__, 'debug_box' ), 5 );
		add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'store_api_data' ) );
		add_action( 'woocommerce_after_checkout_form', array( __CLASS__, 'refresh_on_payment_change' ) );
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::store_api_data();
		}
	}

	/** ¿Se filtra en esta petición? No en las pantallas del escritorio (ajustes de pagos y envíos), sí en AJAX y REST. */
	private static function applies() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return false;
		}
		return (bool) Rules::active();
	}

	/**
	 * @param array $gateways id => pasarela.
	 * @return array
	 */
	public static function gateways( $gateways ) {
		if ( ! is_array( $gateways ) || ! $gateways || ! self::applies() ) {
			return $gateways;
		}
		$ctx      = null;
		$order_id = self::paying_order_id();
		if ( $order_id && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				$ctx = Context::from_order( $order );
			}
		}
		if ( null === $ctx ) {
			$ctx = Context::from_cart();
		}
		$result = Engine::filter( 'payment', array_map( 'strval', array_keys( $gateways ) ), Rules::active(), $ctx );
		self::$trace['payment'] = $result;
		foreach ( array_keys( $result['hidden'] ) as $id ) {
			unset( $gateways[ $id ] );
		}
		return $gateways;
	}

	/**
	 * El pedido que se está pagando en «Pagar pedido», o 0: la página clásica (`order-pay`) o la ruta de la Store API
	 * `wc/store/v1/checkout/{id}` (ahí no hay variable de consulta; sin esto, las reglas mirarían el carrito de la sesión).
	 * Sólo con la clave del pedido (`key`) válida: un ID cualquiera en la URL no cambia las reglas de un carrito.
	 *
	 * @param string|null $route Ruta REST (por omisión, la de esta petición).
	 * @param string|null $key   Clave enviada (por omisión, la de esta petición).
	 * @return int
	 */
	public static function paying_order_id( $route = null, $key = null ) {
		if ( null === $route ) {
			$route = isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) && isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
		}
		$order_id = 0;
		if ( preg_match( '#^/wc/store(?:/v\d+)?/checkout/(\d+)/?$#', (string) $route, $m ) ) {
			$order_id = absint( $m[1] );
		} elseif ( function_exists( 'get_query_var' ) ) {
			$order_id = absint( get_query_var( 'order-pay' ) );
		}
		if ( ! $order_id || ! function_exists( 'wc_get_order' ) ) {
			return 0;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || ! is_callable( array( $order, 'get_order_key' ) ) ) {
			return 0;
		}
		$key = null === $key ? self::request_key() : (string) $key;
		if ( '' !== $key && hash_equals( (string) $order->get_order_key(), $key ) ) {
			return $order_id;
		}
		// Sin clave, sólo si el pedido es de quien tiene la sesión iniciada (como lo deja pagar WooCommerce).
		$owner = is_callable( array( $order, 'get_customer_id' ) ) ? (int) $order->get_customer_id() : 0;
		return $owner > 0 && function_exists( 'get_current_user_id' ) && get_current_user_id() === $owner ? $order_id : 0;
	}

	/** La clave del pedido que trae la petición (la página de pago la lleva en la URL; la Store API, en el cuerpo). */
	private static function request_key() {
		foreach ( array( $_GET, $_POST ) as $source ) { // phpcs:ignore WordPress.Security.NonceVerification -- sólo se compara con la clave del pedido.
			if ( isset( $source['key'] ) && is_string( $source['key'] ) ) {
				return sanitize_text_field( wp_unslash( $source['key'] ) );
			}
		}
		$body = function_exists( 'defined' ) && defined( 'REST_REQUEST' ) && REST_REQUEST ? json_decode( (string) file_get_contents( 'php://input' ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- el cuerpo JSON de la Store API.
		return is_array( $body ) && isset( $body['key'] ) && is_string( $body['key'] ) ? sanitize_text_field( $body['key'] ) : '';
	}

	/**
	 * @param array $rates   id => WC_Shipping_Rate.
	 * @param array $package Paquete.
	 * @return array
	 */
	public static function rates( $rates, $package ) {
		if ( ! is_array( $rates ) || ! $rates || ! self::applies() ) {
			return $rates;
		}
		$ids = array();
		foreach ( $rates as $key => $rate ) {
			$ids[ (string) $key ] = is_object( $rate ) && is_callable( array( $rate, 'get_id' ) ) ? (string) $rate->get_id() : (string) $key;
		}
		$result = Engine::filter( 'shipping', array_values( $ids ), Rules::active(), Context::from_package( is_array( $package ) ? $package : array() ) );
		self::$trace['shipping'] = $result;
		foreach ( $ids as $key => $id ) {
			if ( isset( $result['hidden'][ $id ] ) ) {
				unset( $rates[ $key ] );
			}
		}
		return $rates;
	}

	/**
	 * Huella de los paquetes: la versión de las reglas, la forma de pago elegida, la dirección de facturación y el tipo
	 * de cliente (lo que las reglas de envío pueden mirar fuera del paquete).
	 *
	 * @param array $packages Paquetes.
	 * @return array
	 */
	public static function packages( $packages ) {
		if ( ! is_array( $packages ) || ! Rules::active() ) {
			return $packages;
		}
		$payment = function_exists( 'WC' ) && WC()->session ? (string) WC()->session->get( 'chosen_payment_method', '' ) : '';
		$billing = '';
		if ( function_exists( 'WC' ) && WC()->customer ) {
			$billing = WC()->customer->get_billing_country() . ':' . WC()->customer->get_billing_state() . ':' . WC()->customer->get_billing_postcode();
		}
		$stamp = md5( Rules::version() . '|' . $payment . '|' . $billing . '|' . implode( ',', Context::customer() ) );
		foreach ( $packages as $key => $package ) {
			if ( is_array( $package ) ) {
				$packages[ $key ]['digitalisimo_store_rules'] = $stamp;
			}
		}
		return $packages;
	}

	/**
	 * Pago clásico: un destino bloqueado detiene el pedido con el mensaje de la regla.
	 *
	 * @param array     $data   Datos enviados.
	 * @param \WP_Error $errors Errores.
	 */
	public static function classic_validation( $data, $errors ) {
		if ( ! self::applies() || ! is_object( $errors ) ) {
			return;
		}
		$data      = is_array( $data ) ? $data : array();
		$different = ! empty( $data['ship_to_different_address'] );
		$overrides = array(
			'billing'  => array( 'country' => $data['billing_country'] ?? '', 'state' => $data['billing_state'] ?? '', 'postcode' => $data['billing_postcode'] ?? '' ),
			'shipping' => $different ? array( 'country' => $data['shipping_country'] ?? '', 'state' => $data['shipping_state'] ?? '', 'postcode' => $data['shipping_postcode'] ?? '' ) : array( 'country' => $data['billing_country'] ?? '', 'state' => $data['billing_state'] ?? '', 'postcode' => $data['billing_postcode'] ?? '' ),
			'payment'  => $data['payment_method'] ?? '',
		);
		if ( ! self::needs_shipping() ) {
			return;
		}
		foreach ( self::blocked( Context::from_cart( $overrides, true ) ) as $block ) {
			$errors->add( 'digitalisimo_store_destination', esc_html( $block['message'] ) );
		}
	}

	/**
	 * Pago de bloques (Store API): el mismo bloqueo como error del carrito, que impide pagar.
	 *
	 * @param \WP_Error $errors Errores.
	 * @param mixed     $cart   Carrito.
	 */
	public static function store_api_errors( $errors, $cart = null ) {
		if ( ! self::applies() || ! is_object( $errors ) ) {
			return;
		}
		if ( ! self::needs_shipping() ) {
			return;
		}
		$ctx = Context::from_cart( array(), true );
		if ( empty( $ctx['shipping']['country'] ) && empty( $ctx['billing']['country'] ) ) {
			return;
		}
		foreach ( self::blocked( $ctx ) as $block ) {
			$errors->add( 'digitalisimo_store_destination', esc_html( $block['message'] ) );
		}
	}

	/** Un destino bloqueado sólo frena pedidos que se envían (no los de productos digitales o virtuales). */
	private static function needs_shipping() {
		return function_exists( 'WC' ) && WC()->cart && is_callable( array( WC()->cart, 'needs_shipping' ) ) ? (bool) WC()->cart->needs_shipping() : true;
	}

	private static function blocked( array $ctx ) {
		$blocked                    = Engine::blocked( Rules::active(), $ctx );
		self::$trace['destination'] = $blocked;
		return $blocked;
	}

	/**
	 * Pago clásico: WooCommerce no vuelve a calcular el envío al cambiar la forma de pago. Si alguna regla de envío mira
	 * la forma de pago, se pide el recálculo (JavaScript legible, sólo en esa página).
	 */
	public static function refresh_on_payment_change() {
		foreach ( Rules::active() as $rule ) {
			if ( 'shipping' !== $rule['target'] ) {
				continue;
			}
			foreach ( $rule['conditions'] as $condition ) {
				if ( 'payment' === $condition['type'] ) {
					echo "<script>jQuery(function($){ $(document.body).on('change', 'input[name=\"payment_method\"]', function(){ $(document.body).trigger('update_checkout'); }); });</script>\n";
					return;
				}
			}
		}
	}

	/** ¿Ve el depurador quien hace esta petición? */
	public static function debug_visible() {
		return Rules::settings()['debug'] && function_exists( 'current_user_can' ) && current_user_can( 'manage_woocommerce' );
	}

	/** Rastro de lo que se decidió en esta petición, para el depurador. */
	public static function trace() {
		return self::$trace;
	}

	/** Recuadro del depurador en el carrito y el pago clásicos (sólo para quien administra la tienda). */
	public static function debug_box() {
		if ( ! self::debug_visible() || ! Rules::active() ) {
			return;
		}
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			WC()->payment_gateways()->get_available_payment_gateways();
		}
		echo '<div class="woocommerce-info digitalisimo-store-rules-debug"><strong>' . esc_html__( 'Depurador de reglas (sólo lo ves tú)', 'digitalisimo-store' ) . '</strong><ul>';
		foreach ( array( 'payment' => 'Pago', 'shipping' => 'Envío' ) as $target => $label ) {
			foreach ( isset( self::$trace[ $target ]['trace'] ) ? self::$trace[ $target ]['trace'] : array() as $row ) {
				echo '<li>' . esc_html( $label . ' · ' . $row['name'] . ': ' . ( $row['applies'] ? 'oculta ' . ( $row['hides'] ? implode( ', ', $row['hides'] ) : 'nada de lo disponible' ) : 'no aplica' ) ) . '</li>';
			}
		}
		echo '</ul></div>';
	}

	/** Extensión de la Store API: el rastro del depurador en el carrito, sólo para quien administra la tienda. */
	public static function store_api_data() {
		static $done = false;
		if ( $done || ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}
		$done = true;
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => 'cart',
				'namespace'       => 'digitalisimo-store',
				'data_callback'   => array( __CLASS__, 'store_api_payload' ),
				'schema_callback' => static function () {
					return array(
						'rules_debug' => array(
							'description' => 'Reglas de pago y envío que aplicaron (sólo con el depurador y para quien administra la tienda).',
							'type'        => array( 'object', 'null' ),
							'context'     => array( 'view' ),
							'readonly'    => true,
						),
					);
				},
				'schema_type'     => ARRAY_A,
			)
		);
	}

	public static function store_api_payload() {
		if ( ! self::debug_visible() ) {
			return array( 'rules_debug' => null );
		}
		$out = array();
		foreach ( array( 'payment', 'shipping' ) as $target ) {
			$out[ $target ] = array();
			foreach ( isset( self::$trace[ $target ]['trace'] ) ? self::$trace[ $target ]['trace'] : array() as $row ) {
				$out[ $target ][] = array( 'rule' => $row['rule'], 'name' => $row['name'], 'applies' => $row['applies'], 'hides' => $row['hides'] );
			}
		}
		return array( 'rules_debug' => $out );
	}
}
