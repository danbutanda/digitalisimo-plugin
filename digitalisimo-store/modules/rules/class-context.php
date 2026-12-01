<?php
/**
 * Arma el contexto del motor de condiciones desde WooCommerce: el carrito y el cliente (pago clásico, pago de bloques
 * por la Store API y cálculo de envíos), un paquete de envío o un pedido (pantalla «Pagar pedido»). Sólo lee.
 */
namespace Digitalisimo\Store\Rules;

defined( 'ABSPATH' ) || exit;

final class Context {
	/**
	 * Contexto del carrito actual.
	 *
	 * @param array $overrides  Datos que ganan (lo enviado en el pago clásico antes de guardarse en el cliente).
	 * @param bool  $goods_only El total sin envío ni cargos: el de los productos tras descuentos (reglas de envío y de
	 *                          destino). WooCommerce calcula el envío antes que el total, así que mientras se cotiza el
	 *                          envío el total del carrito todavía vale 0; los productos ya están calculados.
	 * @return array
	 */
	public static function from_cart( array $overrides = array(), $goods_only = false ) {
		$ctx = array(
			'total'            => 0.0,
			'total_excl'       => 0.0,
			'subtotal'         => 0.0,
			'subtotal_excl'    => 0.0,
			'shipping'         => array( 'country' => '', 'state' => '', 'postcode' => '' ),
			'billing'          => array( 'country' => '', 'state' => '', 'postcode' => '' ),
			'zone'             => -1,
			'categories'       => array(),
			'products'         => array(),
			'customer'         => self::customer(),
			'payment'          => '',
			'shipping_methods' => array(),
		);
		$wc = function_exists( 'WC' ) ? WC() : null;
		if ( $wc && isset( $wc->cart ) && is_object( $wc->cart ) ) {
			$cart                 = $wc->cart;
			if ( $goods_only ) {
				$ctx['total_excl'] = (float) $cart->get_cart_contents_total();
				$ctx['total']      = $ctx['total_excl'] + (float) $cart->get_cart_contents_tax();
			} else {
				$ctx['total']      = (float) $cart->get_total( 'edit' );
				$ctx['total_excl'] = $ctx['total'] - (float) $cart->get_total_tax();
			}
			$ctx['subtotal_excl'] = (float) $cart->get_subtotal();
			$ctx['subtotal']      = $ctx['subtotal_excl'] + (float) $cart->get_subtotal_tax();
			foreach ( $cart->get_cart() as $item ) {
				self::add_product( $ctx, isset( $item['data'] ) ? $item['data'] : null, isset( $item['product_id'] ) ? (int) $item['product_id'] : 0 );
			}
		}
		if ( $wc && isset( $wc->customer ) && is_object( $wc->customer ) ) {
			$customer        = $wc->customer;
			$ctx['billing']  = array( 'country' => (string) $customer->get_billing_country(), 'state' => (string) $customer->get_billing_state(), 'postcode' => (string) $customer->get_billing_postcode() );
			$ctx['shipping'] = array( 'country' => (string) $customer->get_shipping_country(), 'state' => (string) $customer->get_shipping_state(), 'postcode' => (string) $customer->get_shipping_postcode() );
		}
		if ( $wc && isset( $wc->session ) && is_object( $wc->session ) ) {
			$ctx['payment']          = (string) $wc->session->get( 'chosen_payment_method', '' );
			$ctx['shipping_methods'] = array_values( array_filter( array_map( 'strval', (array) $wc->session->get( 'chosen_shipping_methods', array() ) ) ) );
		}
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			foreach ( array( 'country', 'state', 'postcode' ) as $key ) {
				if ( isset( $overrides[ $group ][ $key ] ) && '' !== (string) $overrides[ $group ][ $key ] ) {
					$ctx[ $group ][ $key ] = (string) $overrides[ $group ][ $key ];
				}
			}
		}
		if ( isset( $overrides['payment'] ) && '' !== (string) $overrides['payment'] ) {
			$ctx['payment'] = (string) $overrides['payment'];
		}
		$ctx['zone'] = self::zone( $ctx['shipping']['country'] ? $ctx['shipping'] : $ctx['billing'] );
		return $ctx;
	}

	/**
	 * Contexto de un paquete de envío: el carrito con el destino del paquete.
	 *
	 * @param array $package Paquete de WooCommerce.
	 * @return array
	 */
	public static function from_package( array $package ) {
		$ctx = self::from_cart( array(), true );
		if ( ! empty( $package['destination'] ) && is_array( $package['destination'] ) ) {
			$destination     = $package['destination'];
			$ctx['shipping'] = array(
				'country'  => isset( $destination['country'] ) ? (string) $destination['country'] : '',
				'state'    => isset( $destination['state'] ) ? (string) $destination['state'] : '',
				'postcode' => isset( $destination['postcode'] ) ? (string) $destination['postcode'] : '',
			);
			$ctx['zone']     = self::zone( $ctx['shipping'] );
		}
		return $ctx;
	}

	/**
	 * Contexto de un pedido ya creado («Pagar pedido»): sus montos, direcciones, productos y su cliente.
	 *
	 * @param \WC_Order $order Pedido.
	 * @return array
	 */
	public static function from_order( $order ) {
		$ctx = array(
			'total'            => (float) $order->get_total( 'edit' ),
			'total_excl'       => (float) $order->get_total( 'edit' ) - (float) $order->get_total_tax( 'edit' ),
			'subtotal_excl'    => (float) $order->get_subtotal(),
			// Subtotal antes de descuentos con IVA: el IVA de los productos ya viene con el descuento, se le regresa.
			'subtotal'         => (float) $order->get_subtotal() + (float) $order->get_cart_tax() + (float) $order->get_discount_tax(),
			'billing'          => array( 'country' => (string) $order->get_billing_country(), 'state' => (string) $order->get_billing_state(), 'postcode' => (string) $order->get_billing_postcode() ),
			'shipping'         => array( 'country' => (string) $order->get_shipping_country(), 'state' => (string) $order->get_shipping_state(), 'postcode' => (string) $order->get_shipping_postcode() ),
			'categories'       => array(),
			'products'         => array(),
			'customer'         => self::customer( (int) $order->get_customer_id() ),
			'payment'          => (string) $order->get_payment_method(),
			'shipping_methods' => array(),
		);
		foreach ( $order->get_items() as $item ) {
			if ( is_callable( array( $item, 'get_product' ) ) ) {
				self::add_product( $ctx, $item->get_product(), (int) $item->get_product_id() );
			}
		}
		foreach ( $order->get_shipping_methods() as $shipping ) {
			$ctx['shipping_methods'][] = (string) $shipping->get_method_id() . ( $shipping->get_instance_id() ? ':' . $shipping->get_instance_id() : '' );
		}
		$ctx['zone'] = self::zone( $ctx['shipping']['country'] ? $ctx['shipping'] : $ctx['billing'] );
		return $ctx;
	}

	/** Tipo de cliente: guest, o registered con sus roles («role:customer»). */
	public static function customer( $user_id = null ) {
		$user_id = null === $user_id ? ( function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0 ) : (int) $user_id;
		if ( $user_id < 1 || ! function_exists( 'get_userdata' ) ) {
			return array( 'guest' );
		}
		$user = get_userdata( $user_id );
		$out  = array( 'registered' );
		foreach ( $user && is_array( $user->roles ) ? $user->roles : array() as $role ) {
			$out[] = 'role:' . $role;
		}
		return $out;
	}

	private static function add_product( array &$ctx, $product, $product_id ) {
		if ( $product_id > 0 ) {
			$ctx['products'][] = $product_id;
		}
		if ( ! is_object( $product ) ) {
			return;
		}
		$ctx['products'][] = (int) $product->get_id();
		$parent            = (int) $product->get_parent_id();
		$source            = $product;
		if ( $parent > 0 && function_exists( 'wc_get_product' ) ) {
			$ctx['products'][] = $parent;
			$parent_product    = wc_get_product( $parent );
			$source            = $parent_product ? $parent_product : $product;
		}
		foreach ( (array) $source->get_category_ids() as $category ) {
			$ctx['categories'][] = (int) $category;
		}
		$ctx['products']   = array_values( array_unique( $ctx['products'] ) );
		$ctx['categories'] = array_values( array_unique( $ctx['categories'] ) );
	}

	private static function zone( array $address ) {
		if ( ! class_exists( 'WC_Shipping_Zones' ) || empty( $address['country'] ) ) {
			return -1;
		}
		$zone = \WC_Shipping_Zones::get_zone_matching_package(
			array(
				'destination' => array(
					'country'  => (string) $address['country'],
					'state'    => (string) $address['state'],
					'postcode' => (string) $address['postcode'],
				),
			)
		);
		return $zone ? (int) $zone->get_id() : -1;
	}
}
