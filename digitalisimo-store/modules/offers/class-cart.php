<?php
/**
 * Oferta en el carrito: una casilla en el pago (clásico y de bloques), en el carrito con el shortcode
 * `[digitalisimo_oferta_carrito]` o con el widget de Elements. Al aceptarla entra como un renglón más del MISMO pedido,
 * así que se paga con la forma de pago que el cliente elija (OXXO, SPEI, transferencia, tarjeta…), sin nada especial.
 *
 * Robustez (revisión de dinero):
 * - el precio del renglón se pone aquí antes de CADA total, con el precio de hoy del producto y el descuento de hoy de la
 *   oferta (nunca lo que traiga la sesión o el navegador); las piezas son las de la oferta (no se pueden cambiar);
 * - si la oferta se apaga, se borra o el carrito deja de cumplir su condición (por ejemplo, quitó el producto que la
 *   activaba), el renglón sale del carrito antes de calcular: nunca se cobra un descuento que ya no vale;
 * - una oferta con descuento no acumula cupones de producto ni de porcentaje (un cupón de monto fijo al carrito se reparte
 *   como siempre, sin dar más de su monto);
 * - una sola vez por oferta: aceptar dos veces (doble clic) deja un solo renglón.
 */
namespace Digitalisimo\Store\Offers;

defined( 'ABSPATH' ) || exit;

final class Cart {
	/** Clave del renglón del carrito con el ID de la oferta. */
	const KEY       = 'digitalisimo_offer';
	const AJAX      = 'digitalisimo_store_offer';
	const NONCE     = 'digitalisimo-store-offer';
	const NAMESPACE = 'digitalisimo-store-offers';
	const SHORTCODE = 'digitalisimo_oferta_carrito';

	/** @var bool */
	private static $initialized = false;

	/** @var bool Ya se dibujaron las ofertas en esta petición (el pago clásico y un widget no las repiten). */
	private static $rendered = false;

	/** @var bool Dentro de before_totals (quitar un renglón no debe volver a entrar). */
	private static $busy = false;

	/** @var bool Ya se registró en la Store API. */
	private static $store_api = false;

	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;
		add_filter( 'woocommerce_get_cart_item_from_session', array( __CLASS__, 'from_session' ), 30, 2 );
		add_filter( 'woocommerce_add_cart_item', array( __CLASS__, 'add_cart_item' ), 30, 1 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'before_totals' ), 20, 1 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_quantity', array( __CLASS__, 'quantity_html' ), 20, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_editable', array( __CLASS__, 'quantity_editable' ), 20, 3 );
		add_filter( 'woocommerce_coupon_is_valid_for_product', array( __CLASS__, 'coupon_for_product' ), 20, 4 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_line_item' ), 10, 4 );
		add_filter( 'woocommerce_order_again_cart_item_data', array( __CLASS__, 'order_again' ), 20, 3 );
		add_action( 'woocommerce_review_order_before_payment', array( __CLASS__, 'checkout_box' ) );
		add_action( 'wc_ajax_' . self::AJAX, array( __CLASS__, 'ajax' ) );
		add_filter( 'render_block', array( __CLASS__, 'blocks_checkout' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		if ( function_exists( 'add_shortcode' ) ) {
			add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		}
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::store_api();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'store_api' ) );
			add_action( 'woocommerce_init', array( __CLASS__, 'store_api' ) );
		}
	}

	/** Para las pruebas. */
	public static function reset() {
		self::$initialized = false;
		self::$rendered    = false;
		self::$busy        = false;
		self::$store_api   = false;
	}

	/* ---------------------------------------------------------------- Renglones */

	/**
	 * Renglones del carrito SIN las ofertas, para saber a quién se le ofrece.
	 *
	 * @param object $cart Carrito.
	 * @return array
	 */
	public static function lines( $cart ) {
		$lines = array();
		foreach ( $cart->get_cart() as $item ) {
			if ( isset( $item[ self::KEY ] ) || empty( $item['data'] ) || ! is_object( $item['data'] ) ) {
				continue;
			}
			$product   = isset( $item['product_id'] ) ? (int) $item['product_id'] : (int) $item['data']->get_id();
			$variation = isset( $item['variation_id'] ) ? (int) $item['variation_id'] : 0;
			$quantity  = isset( $item['quantity'] ) ? max( 0, (float) $item['quantity'] ) : 1;
			$lines[]   = array( 'product' => $product, 'variation' => $variation, 'categories' => Offers::categories( $product ), 'total' => (float) $item['data']->get_price( 'edit' ) * $quantity );
		}
		return $lines;
	}

	/** El renglón de una oferta en el carrito, o ''. */
	public static function line_of( $cart, $offer_id ) {
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( isset( $item[ self::KEY ] ) && $offer_id === $item[ self::KEY ] ) {
				return (string) $key;
			}
		}
		return '';
	}

	/**
	 * Las ofertas en el carrito que se le pueden ofrecer hoy a este carrito (con su producto comprable).
	 *
	 * @param object|null $cart Carrito (el de la sesión si no se pasa).
	 * @return array Ofertas (con 'product' y 'in_cart').
	 */
	public static function available( $cart = null ) {
		$cart = $cart ? $cart : ( function_exists( 'WC' ) && WC()->cart ? WC()->cart : null );
		if ( ! $cart ) {
			return array();
		}
		$lines = self::lines( $cart );
		$out   = array();
		foreach ( Offers::active( 'cart' ) as $offer ) {
			$product = Offers::product( $offer );
			if ( $product && Offers::matches( $offer, $lines ) ) {
				$offer['product'] = $product;
				$offer['in_cart'] = '' !== self::line_of( $cart, $offer['id'] );
				$out[]            = $offer;
			}
		}
		return $out;
	}

	/**
	 * El cliente acepta una oferta: entra como un renglón más (una sola vez aunque haya doble clic).
	 *
	 * @param string      $offer_id Oferta.
	 * @param object|null $cart     Carrito.
	 * @return string|\WP_Error Clave del renglón.
	 */
	public static function accept( $offer_id, $cart = null ) {
		$cart  = $cart ? $cart : WC()->cart;
		$offer = Offers::get( (string) $offer_id );
		if ( ! $offer || ! $offer['enabled'] || $offer['deleted'] || 'cart' !== $offer['type'] ) {
			return new \WP_Error( 'digitalisimo_store_offer_gone', __( 'Esta oferta ya no está disponible.', 'digitalisimo-store' ), array( 'status' => 404 ) );
		}
		$existing = self::line_of( $cart, $offer['id'] );
		if ( '' !== $existing ) {
			return $existing;
		}
		$product = Offers::product( $offer );
		if ( ! $product || ! Offers::matches( $offer, self::lines( $cart ) ) ) {
			return new \WP_Error( 'digitalisimo_store_offer_not_eligible', __( 'Esta oferta no aplica a tu carrito.', 'digitalisimo-store' ), array( 'status' => 409 ) );
		}
		$parent    = method_exists( $product, 'get_parent_id' ) && $product->get_parent_id() ? (int) $product->get_parent_id() : (int) $product->get_id();
		$variation = $parent !== (int) $product->get_id() ? (int) $product->get_id() : 0;
		$attrs     = $variation && function_exists( 'wc_get_product_variation_attributes' ) ? wc_get_product_variation_attributes( $variation ) : array();
		try {
			$key = $cart->add_to_cart( $parent, $offer['quantity'], $variation, $attrs, array( self::KEY => $offer['id'] ) );
		} catch ( \Exception $e ) {
			return new \WP_Error( 'digitalisimo_store_offer_add', $e->getMessage(), array( 'status' => 409 ) );
		}
		if ( ! $key ) {
			return new \WP_Error( 'digitalisimo_store_offer_add', __( 'No se pudo agregar la oferta a tu carrito.', 'digitalisimo-store' ), array( 'status' => 409 ) );
		}
		return (string) $key;
	}

	/** El cliente quita la oferta. */
	public static function decline( $offer_id, $cart = null ) {
		$cart = $cart ? $cart : WC()->cart;
		$key  = self::line_of( $cart, (string) $offer_id );
		if ( '' !== $key ) {
			$cart->remove_cart_item( $key );
		}
		return true;
	}

	/** El renglón de una oferta conserva su clave al cargar la sesión. */
	public static function from_session( $item, $values ) {
		if ( isset( $values[ self::KEY ] ) && is_string( $values[ self::KEY ] ) ) {
			$item[ self::KEY ] = $values[ self::KEY ];
			// El precio de la oferta desde que se carga (antes del primer total), para que nunca se vea el completo.
			$item = self::add_cart_item( $item );
		}
		return $item;
	}

	public static function add_cart_item( $item ) {
		if ( isset( $item[ self::KEY ] ) ) {
			// La oferta va sin complementos (revisión crítica A2): su precio es el de la oferta, nada más.
			unset( $item['addons'] );
			$offer = Offers::get( (string) $item[ self::KEY ] );
			if ( $offer && isset( $item['data'] ) && is_object( $item['data'] ) ) {
				$item['data']->set_price( Offers::discounted( self::base_price( $item ), $offer ) );
			}
		}
		return $item;
	}

	/** Precio de hoy del producto del renglón (leído de nuevo: el del renglón ya pudo cambiarse). */
	private static function base_price( array $item ) {
		$id      = ! empty( $item['variation_id'] ) ? (int) $item['variation_id'] : ( isset( $item['product_id'] ) ? (int) $item['product_id'] : 0 );
		$product = $id && function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
		// En el carrito, el precio guardado ('edit'): la tienda le aplica sus filtros al mostrarlo y cobrarlo; partir del ya
		// filtrado los aplicaría dos veces (revisión 2). Lo que se muestra antes y el pedido hijo usan get_price() filtrado.
		return $product ? (float) $product->get_price( 'edit' ) : 0.0;
	}

	/**
	 * Antes de cada total: cada renglón de oferta con su precio y sus piezas de hoy; los que ya no valen, fuera.
	 *
	 * @param object $cart Carrito.
	 */
	public static function before_totals( $cart ) {
		if ( self::$busy || ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) ) {
			return;
		}
		if ( ! empty( $cart->recurring_cart_key ) ) {
			// Una copia del carrito que arma Suscripciones para calcular renovaciones: no se toca (revisión crítica A5).
			return;
		}
		self::$busy = true;
		$lines      = self::lines( $cart );
		$seen       = array();
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( ! isset( $item[ self::KEY ] ) ) {
				continue;
			}
			$offer   = Offers::get( (string) $item[ self::KEY ] );
			$product = $offer ? Offers::product( $offer ) : null;
			$same    = $product && in_array( (int) $product->get_id(), array( (int) ( isset( $item['product_id'] ) ? $item['product_id'] : 0 ), (int) ( isset( $item['variation_id'] ) ? $item['variation_id'] : 0 ) ), true );
			if ( ! $offer || ! $offer['enabled'] || $offer['deleted'] || 'cart' !== $offer['type'] || ! $same || isset( $seen[ $offer['id'] ] ) || ! Offers::matches( $offer, $lines ) ) {
				$cart->remove_cart_item( $key );
				continue;
			}
			$seen[ $offer['id'] ] = true;
			if ( ! empty( $item['addons'] ) && method_exists( $cart, 'get_cart_contents' ) && method_exists( $cart, 'set_cart_contents' ) ) {
				// Complementos colados en el renglón de la oferta (por la sesión u otro plugin): fuera (A2).
				$contents = $cart->get_cart_contents();
				unset( $contents[ $key ]['addons'] );
				$cart->set_cart_contents( $contents );
			}
			if ( (int) $item['quantity'] !== (int) $offer['quantity'] ) {
				$cart->set_quantity( $key, $offer['quantity'], false );
			}
			if ( isset( $item['data'] ) && is_object( $item['data'] ) ) {
				$item['data']->set_price( Offers::discounted( self::base_price( $item ), $offer ) );
			}
		}
		self::$busy = false;
	}

	/** Bajo el producto: «Oferta: …», en el carrito y el pago (también los de bloques). */
	public static function item_data( $data, $item ) {
		if ( isset( $item[ self::KEY ] ) ) {
			$offer  = Offers::get( (string) $item[ self::KEY ] );
			$data[] = array( 'name' => __( 'Oferta', 'digitalisimo-store' ), 'value' => $offer && '' !== $offer['title'] ? $offer['title'] : __( 'Precio especial', 'digitalisimo-store' ) );
		}
		return $data;
	}

	/** Pago clásico: las piezas de la oferta no se cambian. */
	public static function quantity_html( $html, $key, $item = null ) {
		if ( is_array( $item ) && isset( $item[ self::KEY ] ) ) {
			return '<span class="digitalisimo-offer-qty">' . (int) $item['quantity'] . '</span>';
		}
		return $html;
	}

	/** Pago de bloques: tampoco. */
	public static function quantity_editable( $value, $product = null, $item = null ) {
		return is_array( $item ) && isset( $item[ self::KEY ] ) ? false : $value;
	}

	/** Una oferta con descuento no suma cupones de producto o porcentaje. */
	public static function coupon_for_product( $valid, $product, $coupon = null, $values = null ) {
		if ( $valid && is_array( $values ) && isset( $values[ self::KEY ] ) ) {
			$offer = Offers::get( (string) $values[ self::KEY ] );
			if ( $offer && Offers::has_discount( $offer ) ) {
				return false;
			}
		}
		return $valid;
	}

	/** En el pedido: el renglón queda marcado (con el ID de la oferta y la marca del original) y el pedido lista sus ofertas. */
	public static function order_line_item( $item, $cart_item_key, $values, $order = null ) {
		if ( ! is_array( $values ) || ! isset( $values[ self::KEY ] ) ) {
			return;
		}
		$item->add_meta_data( Offers::LINE_OFFER, (string) $values[ self::KEY ], true );
		$item->add_meta_data( Offers::LINE_BUMP, 'yes', true );
		if ( is_object( $order ) && method_exists( $order, 'update_meta_data' ) ) {
			$list   = $order->get_meta( Offers::ORDER_BUMPS );
			$list   = is_array( $list ) ? $list : array();
			$list[] = (string) ( ! empty( $values['variation_id'] ) ? $values['variation_id'] : $values['product_id'] );
			$order->update_meta_data( Offers::ORDER_BUMPS, array_values( array_unique( $list ) ) );
		}
	}

	/** «Pedir de nuevo» no copia la oferta con su precio: el producto vuelve a precio normal. */
	public static function order_again( $data, $item = null, $order = null ) {
		unset( $data[ self::KEY ] );
		return $data;
	}

	/* ---------------------------------------------------------------- Tienda */

	public static function register_assets() {
		if ( function_exists( 'wp_register_script' ) ) {
			wp_register_script( 'digitalisimo-store-offers', plugins_url( 'assets/offers.js', __FILE__ ), array(), DIGITALISIMO_STORE_VERSION, true );
			wp_register_style( 'digitalisimo-store-offers', plugins_url( 'assets/offers.css', __FILE__ ), array(), DIGITALISIMO_STORE_VERSION );
		}
	}

	/**
	 * Las casillas de las ofertas que aplican a este carrito.
	 *
	 * @param string $mode classic (pago clásico o carrito) o blocks (pago de bloques).
	 * @return string HTML ('' si no hay ofertas).
	 */
	public static function render( $mode = 'classic' ) {
		$offers = self::available();
		if ( ! $offers ) {
			return '';
		}
		if ( function_exists( 'wp_enqueue_script' ) ) {
			self::register_assets();
			wp_enqueue_script( 'digitalisimo-store-offers' );
			wp_enqueue_style( 'digitalisimo-store-offers' );
		}
		$ajax = class_exists( 'WC_AJAX' ) ? \WC_AJAX::get_endpoint( self::AJAX ) : home_url( '/?wc-ajax=' . self::AJAX );
		$html = '<div class="digitalisimo-offers" data-digitalisimo-offers data-mode="' . esc_attr( 'blocks' === $mode ? 'blocks' : 'classic' ) . '" data-ajax="' . esc_url( $ajax ) . '" data-nonce="' . esc_attr( wp_create_nonce( self::NONCE ) ) . '" data-namespace="' . esc_attr( self::NAMESPACE ) . '">';
		foreach ( $offers as $offer ) {
			$view  = Offers::public_view( $offer, $offer['product'] );
			$price = self::shown( $view['total'], $offer['product'], $offer['quantity'] );
			$was   = $view['regular'] > $view['unit_price'] ? self::shown( $view['regular'] * $offer['quantity'], $offer['product'], $offer['quantity'] ) : '';
			$html .= '<div class="digitalisimo-offer" data-digitalisimo-offer="' . esc_attr( $offer['id'] ) . '">';
			$html .= '<label class="digitalisimo-offer__accept"><input type="checkbox" data-offer-toggle value="' . esc_attr( $offer['id'] ) . '"' . ( $offer['in_cart'] ? ' checked' : '' ) . '> <strong>' . esc_html( $view['title'] ) . '</strong></label>';
			$html .= '<span class="digitalisimo-offer__product">' . esc_html( $view['product'] ) . ( $offer['quantity'] > 1 ? ' × ' . (int) $offer['quantity'] : '' ) . '</span> ';
			$html .= '<span class="digitalisimo-offer__price">' . ( $was ? '<del>' . wp_kses_post( $was ) . '</del> ' : '' ) . '<ins>' . wp_kses_post( $price ) . '</ins></span>';
			if ( '' !== $view['description'] ) {
				$html .= '<p class="digitalisimo-offer__text">' . esc_html( $view['description'] ) . '</p>';
			}
			$html .= '</div>';
		}
		return $html . '</div>';
	}

	/** Un monto como lo ve el cliente (con o sin IVA, según los ajustes de la tienda y el IVA del producto). */
	private static function shown( $amount, $product, $quantity ) {
		if ( function_exists( 'wc_get_price_to_display' ) && is_object( $product ) && $quantity > 0 ) {
			$amount = wc_get_price_to_display( $product, array( 'qty' => 1, 'price' => (float) $amount ) );
		}
		return wc_price( $amount );
	}

	/** Pago clásico: antes de las formas de pago (se refresca con el resto del pago). */
	public static function checkout_box() {
		echo self::render( 'classic' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML propio escapado.
	}

	/** Shortcode y widget de Elements (en el carrito o en una página de pago armada a mano). */
	public static function shortcode( $atts = array() ) {
		if ( self::$rendered ) {
			return '';
		}
		$html = self::render( 'classic' );
		if ( '' !== $html ) {
			self::$rendered = true;
		}
		return $html;
	}

	/** Pago de bloques: las casillas van antes del bloque de pago y se aplican por la Store API. */
	public static function blocks_checkout( $content, $block ) {
		if ( ! is_array( $block ) || 'woocommerce/checkout' !== ( isset( $block['blockName'] ) ? $block['blockName'] : '' ) || is_admin() ) {
			return $content;
		}
		return self::render( 'blocks' ) . $content;
	}

	/** `?wc-ajax=digitalisimo_store_offer`: aceptar o quitar (pago clásico, carrito y widget). */
	public static function ajax() {
		check_ajax_referer( self::NONCE, 'security' );
		$offer  = isset( $_POST['offer'] ) ? sanitize_key( wp_unslash( $_POST['offer'] ) ) : '';
		$accept = ! empty( $_POST['accept'] ) && '0' !== $_POST['accept'];
		$result = $accept ? self::accept( $offer ) : self::decline( $offer );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 409 );
		}
		WC()->cart->calculate_totals();
		wp_send_json_success( array( 'in_cart' => '' !== self::line_of( WC()->cart, $offer ) ) );
	}

	/* ---------------------------------------------------------------- Store API (pago de bloques) */

	public static function store_api() {
		if ( self::$store_api || ! function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			return;
		}
		self::$store_api = true;
		if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			woocommerce_store_api_register_update_callback( array( 'namespace' => self::NAMESPACE, 'callback' => array( __CLASS__, 'store_api_update' ) ) );
		}
		if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			woocommerce_store_api_register_endpoint_data(
				array(
					'endpoint'        => 'cart',
					'namespace'       => self::NAMESPACE,
					'data_callback'   => array( __CLASS__, 'store_api_data' ),
					'schema_callback' => array( __CLASS__, 'store_api_schema' ),
					'schema_type'     => ARRAY_A,
				)
			);
		}
	}

	/**
	 * `POST /wc/store/v1/cart/extensions` con namespace digitalisimo-store-offers y data {offer, accept}.
	 *
	 * @param array $data Datos.
	 * @throws \Exception Si no se pudo (la Store API responde con el motivo).
	 */
	public static function store_api_update( $data ) {
		$offer  = isset( $data['offer'] ) && is_string( $data['offer'] ) ? sanitize_key( $data['offer'] ) : '';
		$accept = ! empty( $data['accept'] );
		$result = $accept ? self::accept( $offer ) : self::decline( $offer );
		if ( is_wp_error( $result ) ) {
			$class = '\\Automattic\\WooCommerce\\StoreApi\\Exceptions\\RouteException';
			if ( class_exists( $class ) ) {
				throw new $class( $result->get_error_code(), $result->get_error_message(), 409 );
			}
			throw new \Exception( $result->get_error_message() );
		}
	}

	/** En la respuesta del carrito: las ofertas que aplican (para el pago de bloques y otras tiendas sin cabeza). */
	public static function store_api_data() {
		$out = array();
		foreach ( self::available() as $offer ) {
			$view            = Offers::public_view( $offer, $offer['product'] );
			$view['in_cart'] = $offer['in_cart'];
			$out[]           = $view;
		}
		return array( 'available' => $out );
	}

	public static function store_api_schema() {
		return array(
			'available' => array(
				'description' => 'Ofertas que aplican a este carrito.',
				'type'        => 'array',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		);
	}
}
