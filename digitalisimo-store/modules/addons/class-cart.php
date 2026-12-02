<?php
/**
 * Complementos en el carrito y el pedido (pago clásico y de bloques):
 * - al agregar al carrito se valida lo elegido contra los campos del producto (también por la Store API, con
 *   `addons_configuration` como el original: {ID del complemento: valor}); lo obligatorio que falte detiene el agregado;
 * - el precio por pieza = precio del producto + complementos (por pieza, una vez por renglón o porcentaje), y lleva el IVA
 *   del producto; se vuelve a calcular con los campos de HOY al cargar la sesión y antes de cada total, así un precio
 *   viejo o manipulado nunca llega al pago;
 * - en el pedido quedan como datos del renglón (se ven en Mi cuenta, en los correos y en el escritorio) y, como el
 *   original, en `_pao_ids` y `_pao_total`; «Pedir de nuevo» los vuelve a poner.
 */
namespace Digitalisimo\Store\Addons;

defined( 'ABSPATH' ) || exit;

final class Cart {
	/** Clave interna con lo que el cliente envió por la Store API o al pedir de nuevo (se consume al agregar). */
	const INPUT = 'digitalisimo_addons_input';

	/** @var bool */
	private static $initialized = false;

	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'add_cart_item_data' ), 10, 3 );
		add_filter( 'woocommerce_add_cart_item', array( __CLASS__, 'add_cart_item' ), 20, 1 );
		add_filter( 'woocommerce_get_cart_item_from_session', array( __CLASS__, 'from_session' ), 20, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'before_totals' ), 5, 1 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_line_item' ), 10, 4 );
		add_filter( 'woocommerce_order_again_cart_item_data', array( __CLASS__, 'order_again' ), 10, 3 );
		add_filter( 'woocommerce_store_api_add_to_cart_data', array( __CLASS__, 'store_api_data' ), 10, 2 );
		add_filter( 'woocommerce_product_add_to_cart_url', array( __CLASS__, 'loop_url' ), 20, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( __CLASS__, 'loop_text' ), 20, 2 );
		add_filter( 'woocommerce_product_supports', array( __CLASS__, 'loop_ajax' ), 20, 3 );
	}

	/** ¿Tiene el producto complementos que el cliente debe ver antes de agregarlo? */
	public static function has_addons( $product ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return false;
		}
		foreach ( Groups::for_product( $product->get_id() ) as $addon ) {
			if ( 'heading' !== $addon['type'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Lo elegido, ya validado, para el renglón del carrito.
	 *
	 * @param array $cart_item_data Datos del renglón.
	 * @param int   $product_id     Producto (el padre, si es variación).
	 * @param int   $variation_id   Variación.
	 * @return array
	 * @throws \Exception Con el motivo, si algo no es válido (WooCommerce lo muestra; la Store API responde 400).
	 */
	/** Claves de Suscripciones con las que el renglón ya trae su precio y sus datos (renovación y volver a suscribirse). */
	const SUBSCRIPTION_KEYS = array( 'subscription_renewal', 'subscription_resubscribe' );

	private static function is_subscription_copy( array $data ) {
		foreach ( self::SUBSCRIPTION_KEYS as $key ) {
			if ( isset( $data[ $key ] ) ) {
				return true;
			}
		}
		return false;
	}

	public static function add_cart_item_data( $cart_item_data, $product_id, $variation_id = 0 ) {
		$cart_item_data = is_array( $cart_item_data ) ? $cart_item_data : array();
		if ( isset( $cart_item_data['digitalisimo_offer'] ) ) {
			// El renglón de una oferta de Tienda (módulo Ofertas) va sin complementos: lo que el navegador mande no se cobra
			// ni se regala (revisión crítica de la fase 3, A2).
			return $cart_item_data;
		}
		if ( self::is_subscription_copy( $cart_item_data ) ) {
			// Una renovación ya trae el precio con sus complementos y sus datos del renglón: no se piden ni se cobran otra vez.
			return $cart_item_data;
		}
		$addons         = Groups::for_product( $product_id );
		$input          = isset( $cart_item_data[ self::INPUT ] ) && is_array( $cart_item_data[ self::INPUT ] ) ? $cart_item_data[ self::INPUT ] : null;
		unset( $cart_item_data[ self::INPUT ] );
		if ( ! $addons ) {
			return $cart_item_data;
		}
		$classic = null === $input;
		if ( $classic ) {
			$input = self::posted( $addons );
		}
		$entries = array();
		// Primero todo lo que no es archivo: un archivo sólo se sube si lo demás es válido.
		foreach ( array( false, true ) as $files ) {
			foreach ( $addons as $addon ) {
				if ( ( 'file_upload' === $addon['type'] ) !== $files ) {
					continue;
				}
				if ( $files && $classic ) {
					$input[ $addon['field_name'] ] = self::upload( $addon );
				}
				$value  = isset( $input[ $addon['field_name'] ] ) ? $input[ $addon['field_name'] ] : '';
				$result = Fields::entries( $addon, $value );
				if ( is_wp_error( $result ) ) {
					self::fail( $result->get_error_message() );
				}
				$entries[ $addon['field_name'] ] = $result;
			}
		}
		$ordered = array();
		foreach ( $addons as $addon ) {
			$ordered = array_merge( $ordered, isset( $entries[ $addon['field_name'] ] ) ? $entries[ $addon['field_name'] ] : array() );
		}
		$entries = $ordered;
		$cart_item_data['addons'] = $entries;
		return $cart_item_data;
	}

	/**
	 * Lo enviado en el formulario clásico de la ficha (o en la dirección ?add-to-cart=), por field_name. Los archivos se
	 * suben aquí y se guarda su dirección.
	 */
	private static function posted( array $addons ) {
		// phpcs:disable WordPress.Security.NonceVerification -- el formulario de la ficha de WooCommerce no lleva nonce.
		$source = ! empty( $_POST ) ? $_POST : $_GET;
		$out    = array();
		foreach ( $addons as $addon ) {
			$key = 'addon-' . $addon['field_name'];
			if ( 'file_upload' === $addon['type'] ) {
				continue;
			}
			if ( isset( $source[ $key ] ) ) {
				$out[ $addon['field_name'] ] = wp_unslash( $source[ $key ] );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification
		return $out;
	}

	/** Sube el archivo del campo (formulario clásico de la ficha), con el tope por visitante. */
	private static function upload( array $addon ) {
		// phpcs:disable WordPress.Security.NonceVerification -- el formulario de la ficha de WooCommerce no lleva nonce.
		$key = 'addon-' . $addon['field_name'];
		if ( empty( $_FILES[ $key ]['name'] ) ) {
			return '';
		}
		if ( ! Uploads::allow() ) {
			self::fail( 'Subiste demasiados archivos en poco tiempo: espera un rato e intenta otra vez.' );
		}
		return Uploads::handle( $addon, $_FILES[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Uploads valida tipo y tamaño.
		// phpcs:enable WordPress.Security.NonceVerification
	}

	private static function fail( $message ) {
		if ( class_exists( '\\Automattic\\WooCommerce\\StoreApi\\Exceptions\\RouteException' ) && self::is_store_api() ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'digitalisimo_store_addon_invalid', esc_html( $message ), 400 );
		}
		throw new \Exception( esc_html( $message ) );
	}

	private static function is_store_api() {
		if ( class_exists( '\\Automattic\\WooCommerce\\StoreApi\\Utilities\\CartTokenUtils' ) && defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sólo se compara.
		return false !== strpos( $uri, '/wc/store/' ) || false !== strpos( rawurldecode( $uri ), '/wc/store/' );
	}

	/**
	 * Store API: `addons_configuration` ({ID: valor}, con las opciones por su número: 0, 1…) pasa a los datos del renglón.
	 *
	 * @param array            $data    id, quantity, variation, cart_item_data.
	 * @param \WP_REST_Request $request Petición.
	 * @return array
	 */
	public static function store_api_data( $data, $request ) {
		$config = is_object( $request ) && method_exists( $request, 'get_param' ) ? $request->get_param( 'addons_configuration' ) : null;
		if ( null === $config ) {
			return $data;
		}
		$product = wc_get_product( isset( $data['id'] ) ? (int) $data['id'] : 0 );
		if ( ! $product ) {
			return $data;
		}
		if ( ! is_array( $config ) ) {
			self::fail( 'addons_configuration debe ser un objeto {ID del complemento: valor}.' );
		}
		$by_id = array();
		foreach ( Groups::for_product( $product->get_id() ) as $addon ) {
			$by_id[ (string) $addon['id'] ] = $addon;
		}
		$input = array();
		foreach ( $config as $key => $value ) {
			if ( ! isset( $by_id[ (string) $key ] ) ) {
				self::fail( sprintf( 'El complemento %s no es de este producto.', sanitize_text_field( (string) $key ) ) );
			}
			$addon = $by_id[ (string) $key ];
			if ( 'file_upload' === $addon['type'] ) {
				self::fail( sprintf( '«%s»: el archivo se sube desde la ficha del producto.', $addon['name'] ) );
			}
			if ( 'checkbox' === $addon['type'] && ! is_array( $value ) ) {
				self::fail( sprintf( '«%s»: envía una lista con las opciones elegidas.', $addon['name'] ) );
			}
			if ( 'multiple_choice' === $addon['type'] && ! is_int( $value ) && ! ( is_string( $value ) && ctype_digit( $value ) ) ) {
				self::fail( sprintf( '«%s»: envía el número de la opción (0, 1…).', $addon['name'] ) );
			}
			$input[ $addon['field_name'] ] = $value;
		}
		$data['cart_item_data']                = isset( $data['cart_item_data'] ) && is_array( $data['cart_item_data'] ) ? $data['cart_item_data'] : array();
		$data['cart_item_data'][ self::INPUT ] = $input;
		return $data;
	}

	/** Precio base del producto (sin complementos), guardado en el renglón con las claves del original. */
	private static function remember_base( array $item ) {
		$product                                    = $item['data'];
		$item['addons_price_before_calc']           = (float) $product->get_price( 'edit' );
		$item['addons_regular_price_before_calc']   = (float) $product->get_regular_price( 'edit' );
		$item['addons_sale_price_before_calc']      = (float) $product->get_sale_price( 'edit' );
		$item['addons_has_regular']                 = is_numeric( $product->get_regular_price( 'edit' ) );
		$item['addons_has_sale']                    = is_numeric( $product->get_sale_price( 'edit' ) );
		return $item;
	}

	/** Pone el precio con complementos en el producto del renglón. */
	private static function apply( array $item ) {
		if ( empty( $item['addons'] ) || ! isset( $item['data'] ) || ! is_object( $item['data'] ) || ! isset( $item['addons_price_before_calc'] ) ) {
			return $item;
		}
		// El mismo filtro del original: otro plugin (por ejemplo, Suscripciones en una renovación con su precio fijo) puede
		// pedir que el precio no se toque.
		if ( ! apply_filters( 'woocommerce_product_addons_adjust_price', true, $item ) ) {
			return $item;
		}
		$quantity = isset( $item['quantity'] ) ? max( 1, (int) $item['quantity'] ) : 1;
		$item['data']->set_price( Fields::unit_price( $item['addons_price_before_calc'], $item['addons'], $quantity ) );
		if ( ! empty( $item['addons_has_regular'] ) ) {
			$item['data']->set_regular_price( Fields::unit_price( $item['addons_regular_price_before_calc'], $item['addons'], $quantity ) );
		}
		if ( ! empty( $item['addons_has_sale'] ) ) {
			$item['data']->set_sale_price( Fields::unit_price( $item['addons_sale_price_before_calc'], $item['addons'], $quantity ) );
		}
		return $item;
	}

	public static function add_cart_item( $item ) {
		if ( empty( $item['addons'] ) || ! isset( $item['data'] ) ) {
			return $item;
		}
		return self::apply( self::remember_base( $item ) );
	}

	/**
	 * Al cargar el carrito de la sesión: el precio del producto de hoy y el de cada complemento con los campos de hoy (si
	 * el dueño cambió un precio, cuenta el nuevo). Un complemento que ya no existe se queda como se eligió.
	 */
	public static function from_session( $item, $values ) {
		if ( empty( $values['addons'] ) || ! is_array( $values['addons'] ) || ! isset( $item['data'] ) || ! is_object( $item['data'] ) ) {
			return $item;
		}
		$item['addons'] = self::reprice( $values['addons'], isset( $item['product_id'] ) ? (int) $item['product_id'] : (int) $item['data']->get_id() );
		return self::apply( self::remember_base( $item ) );
	}

	/** Vuelve a poner el precio de cada renglón con los campos actuales. */
	public static function reprice( array $entries, $product_id ) {
		$by_id = array();
		foreach ( Groups::for_product( $product_id ) as $addon ) {
			$by_id[ (string) $addon['id'] ] = $addon;
		}
		foreach ( $entries as $i => $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['id'] ) || ! isset( $by_id[ (string) $entry['id'] ] ) ) {
				continue;
			}
			$addon = $by_id[ (string) $entry['id'] ];
			if ( isset( $addon['options'] ) ) {
				$index = Fields::label_index( $addon, isset( $entry['value'] ) ? $entry['value'] : '' );
				if ( null !== $index ) {
					$entries[ $i ]['price']      = (float) $addon['options'][ $index ]['price'];
					$entries[ $i ]['price_type'] = $addon['options'][ $index ]['price_type'];
				}
			} elseif ( in_array( $addon['type'], array( 'custom_text', 'custom_textarea', 'datepicker', 'file_upload' ), true ) ) {
				$entries[ $i ]['price']      = ! empty( $addon['adjust_price'] ) ? (float) $addon['price'] : 0.0;
				$entries[ $i ]['price_type'] = $addon['price_type'];
			} elseif ( 'input_multiplier' === $addon['type'] && isset( $entry['value'] ) && is_numeric( $entry['value'] ) ) {
				$entries[ $i ]['price']      = ! empty( $addon['adjust_price'] ) ? round( (float) $addon['price'] * (int) $entry['value'], 6 ) : 0.0;
				$entries[ $i ]['price_type'] = $addon['price_type'];
			}
		}
		return $entries;
	}

	/** Antes de cada total: el precio con la cantidad de ahora (el cargo de una vez se reparte entre las piezas). */
	public static function before_totals( $cart ) {
		if ( ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) ) {
			return;
		}
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( ! empty( $item['addons'] ) ) {
				self::apply( $item );
			}
		}
	}

	/** Lo elegido, bajo el producto, en el carrito y el pago (también en los de bloques). */
	public static function item_data( $data, $item ) {
		if ( empty( $item['addons'] ) || ! is_array( $item['addons'] ) ) {
			return $data;
		}
		foreach ( $item['addons'] as $entry ) {
			$data[] = array( 'name' => $entry['name'], 'value' => self::display( $entry, isset( $item['addons_price_before_calc'] ) ? (float) $item['addons_price_before_calc'] : 0.0, isset( $item['data'] ) ? $item['data'] : null ) );
		}
		return $data;
	}

	/** Un monto como lo muestra la tienda en el carrito (con o sin IVA, según sus ajustes y el IVA del producto). */
	private static function shown_amount( $amount, $product ) {
		if ( ! is_object( $product ) || ! function_exists( 'wc_get_price_including_tax' ) || ! function_exists( 'wc_tax_enabled' ) || ! wc_tax_enabled() || 0.0 === (float) $amount ) {
			return (float) $amount;
		}
		$sign  = $amount < 0 ? -1 : 1;
		$args  = array( 'qty' => 1, 'price' => abs( (float) $amount ) );
		$value = 'incl' === get_option( 'woocommerce_tax_display_cart' ) ? wc_get_price_including_tax( $product, $args ) : wc_get_price_excluding_tax( $product, $args );
		return $sign * (float) $value;
	}

	/** Valor con su precio, como lo ve el cliente: «Envoltura (+$50.00)». */
	public static function display( array $entry, $base, $product = null ) {
		$amount = isset( $entry['price'] ) ? (float) $entry['price'] : 0.0;
		$type   = isset( $entry['price_type'] ) ? $entry['price_type'] : 'quantity_based';
		if ( 'custom_price' === ( isset( $entry['field_type'] ) ? $entry['field_type'] : '' ) ) {
			return wp_strip_all_tags( html_entity_decode( wc_price( self::shown_amount( $amount, $product ) ), ENT_QUOTES, 'UTF-8' ) );
		}
		$value = (string) $entry['value'];
		if ( 0.0 === $amount ) {
			return $value;
		}
		$money = wp_strip_all_tags( html_entity_decode( wc_price( self::shown_amount( 'percentage_based' === $type ? $base * $amount / 100 : $amount, $product ) ), ENT_QUOTES, 'UTF-8' ) );
		$sign  = $amount < 0 ? '' : '+';
		$note  = 'flat_fee' === $type ? ' por renglón' : '';
		return sprintf( '%1$s (%2$s%3$s%4$s)', $value, $sign, $money, $note );
	}

	/**
	 * En el pedido: un dato visible por complemento y, con el formato del original, `_pao_ids` y `_pao_total`.
	 *
	 * @param \WC_Order_Item_Product $item     Renglón.
	 * @param string                 $cart_key Clave del carrito.
	 * @param array                  $values   Renglón del carrito.
	 */
	public static function order_line_item( $item, $cart_key, $values, $order = null ) {
		if ( empty( $values['addons'] ) || ! is_array( $values['addons'] ) ) {
			return;
		}
		$base     = isset( $values['addons_price_before_calc'] ) ? (float) $values['addons_price_before_calc'] : 0.0;
		$quantity = max( 1, (int) $item->get_quantity() );
		$ids      = array();
		$total    = 0.0;
		foreach ( $values['addons'] as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['name'] ) ) {
				continue;
			}
			$shown = self::display( $entry, $base, isset( $values['data'] ) ? $values['data'] : null );
			$item->add_meta_data( $entry['name'], $shown );
			$line   = Fields::line_amount( $entry, $base, $quantity );
			$total += $line;
			$ids[]  = array(
				'key'        => $entry['name'],
				'value'      => $shown,
				'id'         => $entry['id'],
				'raw_value'  => 'custom_price' === ( isset( $entry['field_type'] ) ? $entry['field_type'] : '' ) ? (float) $entry['price'] : ( isset( $entry['raw'] ) ? $entry['raw'] : $entry['value'] ),
				'raw_price'  => (float) $entry['price'],
				'price_type' => isset( $entry['price_type'] ) ? $entry['price_type'] : 'quantity_based',
				'field_type' => isset( $entry['field_type'] ) ? $entry['field_type'] : '',
			);
		}
		$item->add_meta_data( '_pao_ids', $ids );
		$item->add_meta_data( '_pao_total', round( $total, 6 ) );
	}

	/** «Pedir de nuevo»: lo elegido vuelve (y se valida otra vez con los campos de hoy). */
	public static function order_again( $cart_item_data, $item, $order = null ) {
		$cart_item_data = is_array( $cart_item_data ) ? $cart_item_data : array();
		if ( isset( $cart_item_data['digitalisimo_offer'] ) ) {
			// El renglón de una oferta de Tienda (módulo Ofertas) va sin complementos: lo que el navegador mande no se cobra
			// ni se regala (revisión crítica de la fase 3, A2).
			return $cart_item_data;
		}
		if ( self::is_subscription_copy( $cart_item_data ) ) {
			// Renovación: Suscripciones ya copia el precio y los datos del renglón (con sus complementos).
			return $cart_item_data;
		}
		$ids = is_object( $item ) && method_exists( $item, 'get_meta' ) ? $item->get_meta( '_pao_ids', true ) : array();
		if ( isset( $cart_item_data['subscription_initial_payment']['custom_line_item_meta']['_pao_ids'] ) ) {
			// Primer pago de una suscripción: Suscripciones no respeta el precio del pedido; los complementos se vuelven a
			// poner (y a cobrar) desde aquí, y no se copian dos veces en el renglón.
			$ids = $cart_item_data['subscription_initial_payment']['custom_line_item_meta']['_pao_ids'];
			unset( $cart_item_data['subscription_initial_payment']['custom_line_item_meta']['_pao_ids'], $cart_item_data['subscription_initial_payment']['custom_line_item_meta']['_pao_total'] );
		}
		if ( ! is_array( $ids ) || ! $ids ) {
			return $cart_item_data;
		}
		$addons = Groups::for_product( $item->get_product_id() );
		$input  = array();
		foreach ( $addons as $addon ) {
			foreach ( $ids as $saved ) {
				if ( ! is_array( $saved ) || (string) ( isset( $saved['id'] ) ? $saved['id'] : '' ) !== (string) $addon['id'] ) {
					continue;
				}
				$value = isset( $saved['raw_value'] ) ? $saved['raw_value'] : ( isset( $saved['value'] ) ? $saved['value'] : '' );
				if ( isset( $addon['options'] ) ) {
					// Lo guardado es el nombre de la opción; el formulario espera su número.
					$index = Fields::label_index( $addon, $value );
					$value = null === $index ? $value : (string) $index;
				} elseif ( 'datepicker' === $addon['type'] && is_scalar( $value ) && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $value ) ) {
					// Un pedido viejo guarda la marca de tiempo o la fecha con formato.
					$time  = is_numeric( $value ) ? (int) $value : strtotime( (string) $value );
					$value = $time ? gmdate( 'Y-m-d', $time ) : $value;
				}
				if ( 'checkbox' === $addon['type'] ) {
					$input[ $addon['field_name'] ][] = $value;
				} else {
					$input[ $addon['field_name'] ] = $value;
				}
			}
		}
		$cart_item_data[ self::INPUT ] = $input;
		return $cart_item_data;
	}

	/* ---------------------------------------------------------------- Lista de productos */

	/** En la tienda y en las listas, un producto con complementos lleva a su ficha para elegirlos. */
	public static function loop_url( $url, $product ) {
		return self::loop_product( $product ) ? get_permalink( $product->get_id() ) : $url;
	}

	public static function loop_text( $text, $product ) {
		return self::loop_product( $product ) ? __( 'Elegir opciones', 'digitalisimo-store' ) : $text;
	}

	public static function loop_ajax( $supports, $feature, $product ) {
		return 'ajax_add_to_cart' === $feature && self::loop_product( $product ) ? false : $supports;
	}

	private static function loop_product( $product ) {
		return is_object( $product ) && method_exists( $product, 'is_type' ) && $product->is_type( 'simple' ) && ! ( function_exists( 'is_product' ) && is_product() && did_action( 'woocommerce_before_single_product' ) && ! did_action( 'woocommerce_after_single_product' ) ) && self::has_addons( $product );
	}

	/** Para las pruebas. */
	public static function reset() {
		self::$initialized = false;
	}
}
