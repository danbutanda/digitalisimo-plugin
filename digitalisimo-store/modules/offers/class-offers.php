<?php
/**
 * Las ofertas: dónde se guardan, cómo se validan, su precio y a quién se le ofrecen (docs/TIENDA.md §4.2 y §4.5).
 *
 * - Opción del sitio `digitalisimo_store_offers` (id => oferta). Una oferta: nombre, tipo (`cart` en el carrito, en el
 *   mismo pedido; `after` tras la compra, en un pedido hijo), producto (simple o una variación), piezas, descuento
 *   (ninguno, porcentaje o monto por pieza), título y texto para el cliente, a quién se le ofrece (si el carrito o el pedido
 *   trae ciertos productos o categorías, o desde un monto) y la campaña a la que pertenece (opcional).
 * - EL PRECIO SIEMPRE SE CALCULA AQUÍ, en el servidor, con el precio de HOY del producto: nada que llegue del navegador
 *   cambia lo que se cobra. Nunca es negativo. Una oferta tras la compra nunca vale $0 (un pedido hijo de $0 se completaría
 *   sin pagar y saldría antes que el pedido padre).
 * - Borrar manda la oferta a la papelera 30 días (deja de ofrecerse al instante); se puede restaurar. Todo lo que escribe
 *   acepta simulación (dry_run).
 */
namespace Digitalisimo\Store\Offers;

defined( 'ABSPATH' ) || exit;

final class Offers {
	const OPTION     = 'digitalisimo_store_offers';
	const STATS      = 'digitalisimo_store_offers_stats';
	const TYPES      = array( 'cart', 'after' );
	const DISCOUNTS  = array( 'none', 'percent', 'amount' );
	const TRASH_DAYS = 30;
	const MAX_OFFERS = 100;

	/** Metas del renglón del pedido (las del original y la propia con el ID de la oferta). */
	const LINE_OFFER = '_digitalisimo_offer';
	const LINE_BUMP  = '_wpfunnels_order_bump';
	const LINE_AFTER = '_wpfunnels_upsell';
	/** Metas del pedido padre y del hijo. */
	const ORDER_BUMPS    = '_wpfunnels_order_bump_products';
	const CHILD_PARENT   = '_digitalisimo_offer_parent';
	const CHILD_OFFER    = '_digitalisimo_offer_id';
	const CHILD_KEY      = '_digitalisimo_offer_key';
	const PARENT_CHILDREN = '_digitalisimo_offer_children';
	const PARENT_DECLINED = '_digitalisimo_offer_declined';

	/** @var array|null Ofertas de esta petición. */
	private static $cache = null;

	public static function reset() {
		self::$cache = null;
	}

	/**
	 * Todas las ofertas guardadas, ya limpias (también apagadas y, con $trash, las de la papelera).
	 *
	 * @param bool $trash Incluir la papelera.
	 * @return array id => oferta
	 */
	public static function all( $trash = false ) {
		if ( null === self::$cache ) {
			$stored = get_option( self::OPTION, array() );
			$out    = array();
			foreach ( is_array( $stored ) ? $stored : array() as $id => $raw ) {
				$offer = self::normalize_stored( is_array( $raw ) ? $raw : array(), (string) $id );
				if ( $offer && ( empty( $offer['deleted'] ) || $offer['deleted'] >= time() - self::TRASH_DAYS * DAY_IN_SECONDS ) ) {
					$out[ $offer['id'] ] = $offer;
				}
			}
			self::$cache = $out;
		}
		if ( $trash ) {
			return self::$cache;
		}
		return array_filter( self::$cache, function ( $offer ) {
			return empty( $offer['deleted'] );
		} );
	}

	/** Una oferta (también de la papelera), o null. */
	public static function get( $id ) {
		$all = self::all( true );
		return is_string( $id ) && isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/** Ofertas que se pueden mostrar de un tipo: encendidas y fuera de la papelera. */
	public static function active( $type ) {
		return array_values( array_filter( self::all(), function ( $offer ) use ( $type ) {
			return $offer['enabled'] && $type === $offer['type'];
		} ) );
	}

	/** Una oferta guardada con sus valores de fábrica (lo que no entiende se descarta sin error: se lee, no se valida). */
	private static function normalize_stored( array $raw, $id ) {
		if ( ! preg_match( '/^of[a-z0-9]{6,20}$/', $id ) ) {
			return null;
		}
		$raw += array( 'triggers' => array() );
		$triggers = is_array( $raw['triggers'] ) ? $raw['triggers'] : array();
		return array(
			'id'             => $id,
			'name'           => isset( $raw['name'] ) ? (string) $raw['name'] : '',
			'type'           => isset( $raw['type'] ) && in_array( $raw['type'], self::TYPES, true ) ? $raw['type'] : 'cart',
			'enabled'        => ! empty( $raw['enabled'] ),
			'product_id'     => isset( $raw['product_id'] ) ? absint( $raw['product_id'] ) : 0,
			'quantity'       => isset( $raw['quantity'] ) ? max( 1, min( 100, (int) $raw['quantity'] ) ) : 1,
			'discount_type'  => isset( $raw['discount_type'] ) && in_array( $raw['discount_type'], self::DISCOUNTS, true ) ? $raw['discount_type'] : 'none',
			'discount_value' => isset( $raw['discount_value'] ) ? max( 0.0, (float) $raw['discount_value'] ) : 0.0,
			'title'          => isset( $raw['title'] ) ? (string) $raw['title'] : '',
			'description'    => isset( $raw['description'] ) ? (string) $raw['description'] : '',
			'triggers'       => array(
				'products'   => array_values( array_filter( array_map( 'absint', isset( $triggers['products'] ) ? (array) $triggers['products'] : array() ) ) ),
				'categories' => array_values( array_filter( array_map( 'absint', isset( $triggers['categories'] ) ? (array) $triggers['categories'] : array() ) ) ),
				'min_total'  => isset( $triggers['min_total'] ) ? max( 0.0, (float) $triggers['min_total'] ) : 0.0,
			),
			'campaign'       => isset( $raw['campaign'] ) ? absint( $raw['campaign'] ) : 0,
			'source'         => isset( $raw['source'] ) ? (string) $raw['source'] : '',
			'created'        => isset( $raw['created'] ) ? (int) $raw['created'] : 0,
			'updated'        => isset( $raw['updated'] ) ? (int) $raw['updated'] : 0,
			'deleted'        => isset( $raw['deleted'] ) ? (int) $raw['deleted'] : 0,
		);
	}

	/**
	 * Valida lo que llega (del escritorio o del MCP), combinado con la oferta actual si se edita.
	 *
	 * @param array      $data    Lo que cambia.
	 * @param array|null $current La oferta actual (al editar).
	 * @return array|\WP_Error La oferta limpia (sin guardar).
	 */
	public static function sanitize( array $data, $current = null ) {
		$data = json_decode( (string) wp_json_encode( $data ), true );
		$data = is_array( $data ) ? $data : array();
		$base = is_array( $current ) ? $current : array( 'enabled' => true, 'quantity' => 1, 'discount_type' => 'none', 'discount_value' => 0, 'triggers' => array(), 'campaign' => 0, 'title' => '', 'description' => '' );
		if ( isset( $data['triggers'] ) && is_array( $data['triggers'] ) && isset( $base['triggers'] ) && is_array( $base['triggers'] ) ) {
			$data['triggers'] += $base['triggers'];
		}
		$offer = array_merge( $base, $data );
		$name  = trim( sanitize_text_field( isset( $offer['name'] ) ? (string) $offer['name'] : '' ) );
		if ( '' === $name || strlen( $name ) > 120 ) {
			return self::error( 'Ponle un nombre a la oferta (hasta 120 caracteres).' );
		}
		$type = isset( $offer['type'] ) ? (string) $offer['type'] : '';
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return self::error( 'type debe ser "cart" (en el carrito, en el mismo pedido) o "after" (tras la compra, con su propio pago).' );
		}
		$product_id = isset( $offer['product_id'] ) ? absint( $offer['product_id'] ) : 0;
		$product    = $product_id && function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( ! $product ) {
			return self::error( 'Elige el producto que se ofrece (product_id): ese producto no existe.' );
		}
		if ( ! self::offerable( $product ) ) {
			return self::error( 'Ofrece un producto simple o una variación concreta de un producto variable (no un producto variable, agrupado, externo, de reserva ni de suscripción).' );
		}
		if ( self::required_addons( $product_id ) ) {
			return self::error( 'Ese producto tiene complementos obligatorios que el cliente debe elegir en su ficha: no sirve como oferta de un clic.' );
		}
		$quantity = isset( $offer['quantity'] ) ? (int) $offer['quantity'] : 1;
		if ( $quantity < 1 || $quantity > 100 ) {
			return self::error( 'quantity va de 1 a 100 piezas.' );
		}
		$discount_type = isset( $offer['discount_type'] ) ? (string) $offer['discount_type'] : 'none';
		if ( ! in_array( $discount_type, self::DISCOUNTS, true ) ) {
			return self::error( 'discount_type debe ser none, percent (porcentaje) o amount (pesos menos por pieza).' );
		}
		$value = isset( $offer['discount_value'] ) && is_numeric( $offer['discount_value'] ) ? (float) $offer['discount_value'] : ( 'none' === $discount_type ? 0.0 : -1.0 );
		if ( 'percent' === $discount_type && ( $value <= 0 || $value > 100 ) ) {
			return self::error( 'El porcentaje de descuento va de más de 0 a 100.' );
		}
		if ( 'amount' === $discount_type && $value <= 0 ) {
			return self::error( 'El descuento en pesos debe ser mayor que 0.' );
		}
		$triggers = isset( $offer['triggers'] ) && is_array( $offer['triggers'] ) ? $offer['triggers'] : array();
		$min      = isset( $triggers['min_total'] ) && is_numeric( $triggers['min_total'] ) ? (float) $triggers['min_total'] : 0.0;
		if ( $min < 0 ) {
			return self::error( 'El monto mínimo no puede ser negativo.' );
		}
		$clean = array(
			'id'             => isset( $offer['id'] ) ? (string) $offer['id'] : '',
			'name'           => $name,
			'type'           => $type,
			'enabled'        => ! empty( $offer['enabled'] ),
			'product_id'     => $product_id,
			'quantity'       => $quantity,
			'discount_type'  => $discount_type,
			'discount_value' => 'none' === $discount_type ? 0.0 : round( $value, 4 ),
			'title'          => substr( trim( sanitize_text_field( isset( $offer['title'] ) ? (string) $offer['title'] : '' ) ), 0, 160 ),
			'description'    => substr( trim( sanitize_textarea_field( isset( $offer['description'] ) ? (string) $offer['description'] : '' ) ), 0, 600 ),
			'triggers'       => array(
				'products'   => array_slice( array_values( array_unique( array_filter( array_map( 'absint', isset( $triggers['products'] ) ? (array) $triggers['products'] : array() ) ) ) ), 0, 100 ),
				'categories' => array_slice( array_values( array_unique( array_filter( array_map( 'absint', isset( $triggers['categories'] ) ? (array) $triggers['categories'] : array() ) ) ) ), 0, 100 ),
				'min_total'  => round( $min, 2 ),
			),
			'campaign'       => isset( $offer['campaign'] ) ? absint( $offer['campaign'] ) : 0,
			'source'         => isset( $offer['source'] ) ? substr( (string) $offer['source'], 0, 80 ) : '',
			'created'        => isset( $offer['created'] ) ? (int) $offer['created'] : 0,
			'updated'        => isset( $offer['updated'] ) ? (int) $offer['updated'] : 0,
			'deleted'        => isset( $offer['deleted'] ) ? (int) $offer['deleted'] : 0,
		);
		if ( 'after' === $type && self::unit_price( $clean ) <= 0 ) {
			return self::error( 'Una oferta tras la compra no puede costar $0: su pedido aparte se completaría sin pagar. Usa un descuento menor o una oferta en el carrito.' );
		}
		return $clean;
	}

	/**
	 * ¿Pide el producto complementos obligatorios (módulo Complementos cargado)? Los opcionales no estorban: el renglón de la
	 * oferta va sin complementos.
	 */
	public static function required_addons( $product_id ) {
		if ( ! class_exists( '\\Digitalisimo\\Store\\Addons\\Groups', false ) ) {
			return false;
		}
		foreach ( (array) \Digitalisimo\Store\Addons\Groups::for_product( (int) $product_id ) as $addon ) {
			if ( is_array( $addon ) && ! empty( $addon['required'] ) && 'heading' !== ( isset( $addon['type'] ) ? $addon['type'] : '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * ¿Sirve como oferta? Lista blanca (revisión crítica A5): un producto simple o una variación de un producto variable;
	 * nada que Suscripciones marque como suscripción (también sus variables y variaciones).
	 */
	public static function offerable( $product ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'is_type' ) ) {
			return false;
		}
		if ( class_exists( 'WC_Subscriptions_Product' ) && method_exists( 'WC_Subscriptions_Product', 'is_subscription' ) && \WC_Subscriptions_Product::is_subscription( $product ) ) {
			return false;
		}
		if ( $product->is_type( 'simple' ) ) {
			return true;
		}
		if ( ! $product->is_type( 'variation' ) ) {
			return false;
		}
		$parent = $product->get_parent_id() && function_exists( 'wc_get_product' ) ? wc_get_product( $product->get_parent_id() ) : null;
		return is_object( $parent ) && method_exists( $parent, 'is_type' ) && $parent->is_type( 'variable' );
	}

	private static function error( $message ) {
		return new \WP_Error( 'digitalisimo_store_offers_invalid', $message, array( 'status' => 400 ) );
	}

	/**
	 * Guarda una oferta nueva o cambia una (combina con lo actual).
	 *
	 * @param array       $data Datos.
	 * @param string|null $id   Oferta que cambia; null para una nueva.
	 * @param bool        $dry  Sólo validar.
	 * @return array|\WP_Error
	 */
	public static function save( array $data, $id = null, $dry = false ) {
		$all     = self::all( true );
		$current = null;
		if ( null !== $id ) {
			if ( ! isset( $all[ $id ] ) ) {
				return new \WP_Error( 'digitalisimo_store_offers_missing', 'No existe esa oferta.', array( 'status' => 404 ) );
			}
			$current = $all[ $id ];
		} elseif ( count( $all ) >= self::MAX_OFFERS ) {
			return self::error( sprintf( 'La tienda admite hasta %d ofertas: borra alguna.', self::MAX_OFFERS ) );
		}
		unset( $data['id'], $data['created'], $data['deleted'] );
		$offer = self::sanitize( $data, $current );
		if ( is_wp_error( $offer ) ) {
			return $offer;
		}
		$offer['id']      = null !== $id ? $id : self::new_id();
		$offer['created'] = $current ? $current['created'] : time();
		$offer['updated'] = time();
		$offer['deleted'] = $current ? $current['deleted'] : 0;
		if ( ! $dry ) {
			$all[ $offer['id'] ] = $offer;
			self::write( $all );
		}
		return $offer;
	}

	/** Manda una oferta a la papelera (deja de ofrecerse; se puede restaurar 30 días). */
	public static function delete( $id, $dry = false ) {
		return self::trash( $id, true, $dry );
	}

	public static function restore( $id, $dry = false ) {
		return self::trash( $id, false, $dry );
	}

	private static function trash( $id, $to_trash, $dry ) {
		$all = self::all( true );
		if ( ! is_string( $id ) || ! isset( $all[ $id ] ) ) {
			return new \WP_Error( 'digitalisimo_store_offers_missing', 'No existe esa oferta.', array( 'status' => 404 ) );
		}
		$all[ $id ]['deleted'] = $to_trash ? time() : 0;
		$all[ $id ]['updated'] = time();
		if ( ! $dry ) {
			self::write( $all );
		}
		return $all[ $id ];
	}

	private static function write( array $all ) {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $all, '', true );
		} else {
			update_option( self::OPTION, $all, true );
		}
		self::reset();
	}

	private static function new_id() {
		do {
			$id = 'of' . substr( bin2hex( random_bytes( 6 ) ), 0, 10 );
		} while ( isset( self::all( true )[ $id ] ) );
		return $id;
	}

	/* ---------------------------------------------------------------- Precio */

	/** Decimales de la tienda. */
	public static function decimals() {
		return function_exists( 'wc_get_price_decimals' ) ? max( 0, (int) wc_get_price_decimals() ) : 2;
	}

	/**
	 * El producto que se ofrece, sólo si hoy se puede comprar (publicado, con precio y en existencia), o null.
	 *
	 * @param array $offer Oferta.
	 * @return \WC_Product|null
	 */
	public static function product( array $offer ) {
		$product = $offer['product_id'] && function_exists( 'wc_get_product' ) ? wc_get_product( $offer['product_id'] ) : null;
		if ( ! $product || ! self::offerable( $product ) ) {
			// También aquí la lista blanca (revisión 2): un producto que dejó de ser simple o variación deja de ofrecerse.
			return null;
		}
		if ( method_exists( $product, 'is_purchasable' ) && ! $product->is_purchasable() ) {
			return null;
		}
		if ( method_exists( $product, 'is_in_stock' ) && ! $product->is_in_stock() ) {
			return null;
		}
		if ( method_exists( $product, 'has_enough_stock' ) && method_exists( $product, 'managing_stock' ) && $product->managing_stock() && ! $product->has_enough_stock( $offer['quantity'] ) ) {
			return null;
		}
		return $product;
	}

	/**
	 * Precio por pieza de la oferta, con el precio de HOY del producto (el de la tienda, con o sin IVA según cómo se
	 * capturan los precios; WooCommerce le suma el IVA del producto igual que a cualquier otro). Nunca negativo.
	 *
	 * @param array            $offer   Oferta.
	 * @param \WC_Product|null $product El producto (si ya se tiene; si no, se lee de nuevo).
	 * @return float
	 */
	public static function unit_price( array $offer, $product = null ) {
		$product = is_object( $product ) ? $product : ( $offer['product_id'] && function_exists( 'wc_get_product' ) ? wc_get_product( $offer['product_id'] ) : null );
		if ( ! $product ) {
			return 0.0;
		}
		// El precio que ve el cliente, con sus filtros (precios por rol, otra moneda…), como el del carrito (revisión B6).
		$base = (float) $product->get_price();
		return self::discounted( $base, $offer );
	}

	/** Aplica el descuento de la oferta a un precio. */
	public static function discounted( $base, array $offer ) {
		$base  = max( 0.0, (float) $base );
		$value = (float) $offer['discount_value'];
		if ( 'percent' === $offer['discount_type'] ) {
			$price = $base * ( 1 - min( 100.0, $value ) / 100 );
		} elseif ( 'amount' === $offer['discount_type'] ) {
			$price = $base - $value;
		} else {
			$price = $base;
		}
		return max( 0.0, round( $price, self::decimals() ) );
	}

	/** ¿Tiene descuento? (entonces no se le suman cupones de producto o porcentaje). */
	public static function has_discount( array $offer ) {
		return 'none' !== $offer['discount_type'] && $offer['discount_value'] > 0;
	}

	/* ---------------------------------------------------------------- A quién se ofrece */

	/**
	 * ¿Se le ofrece a este carrito o pedido? $lines son sus renglones SIN las ofertas: array( product, variation,
	 * categories, total ). Sin condiciones, a todos. Con productos o categorías, basta uno de sus renglones; con monto, la
	 * suma de los renglones (sin envío) debe llegar a él. Nunca se ofrece algo a un carrito vacío.
	 *
	 * @param array $offer Oferta.
	 * @param array $lines Renglones.
	 * @return bool
	 */
	public static function matches( array $offer, array $lines ) {
		if ( ! $lines ) {
			return false;
		}
		$t = $offer['triggers'];
		if ( $t['products'] || $t['categories'] ) {
			$hit = false;
			foreach ( $lines as $line ) {
				if ( array_intersect( array( (int) $line['product'], (int) $line['variation'] ), $t['products'] ) || array_intersect( array_map( 'intval', (array) $line['categories'] ), $t['categories'] ) ) {
					$hit = true;
					break;
				}
			}
			if ( ! $hit ) {
				return false;
			}
		}
		if ( $t['min_total'] > 0 ) {
			$sum = 0.0;
			foreach ( $lines as $line ) {
				$sum += (float) $line['total'];
			}
			if ( $sum + 0.00001 < $t['min_total'] ) {
				return false;
			}
		}
		return true;
	}

	/** Categorías de un producto (de su padre, si es variación). */
	public static function categories( $product_id ) {
		if ( function_exists( 'wc_get_product_cat_ids' ) ) {
			return array_map( 'intval', (array) wc_get_product_cat_ids( $product_id ) );
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		return $product && method_exists( $product, 'get_category_ids' ) ? array_map( 'intval', (array) $product->get_category_ids() ) : array();
	}

	/**
	 * Renglones de un pedido para matches() (sin las ofertas).
	 *
	 * @param \WC_Order $order Pedido.
	 * @return array
	 */
	public static function order_lines( $order ) {
		$lines = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! is_object( $item ) || '' !== (string) $item->get_meta( self::LINE_OFFER ) || 'yes' === $item->get_meta( self::LINE_BUMP ) ) {
				continue;
			}
			$product   = method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0;
			$variation = method_exists( $item, 'get_variation_id' ) ? (int) $item->get_variation_id() : 0;
			$lines[]   = array( 'product' => $product, 'variation' => $variation, 'categories' => $product ? self::categories( $product ) : array(), 'total' => method_exists( $item, 'get_total' ) ? (float) $item->get_total() : 0.0 );
		}
		return $lines;
	}

	/* ---------------------------------------------------------------- Pedidos hijos */

	/** ¿Usa la tienda las tablas propias de pedidos (HPOS)? */
	public static function hpos() {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' ) && method_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil', 'custom_orders_table_usage_is_enabled' ) ) {
			return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		}
		return 'yes' === get_option( 'woocommerce_custom_orders_table_enabled', 'no' );
	}

	/**
	 * El pedido hijo de una oferta aceptada, leído directo de la base (sin cachés: dentro del candado manda lo guardado).
	 *
	 * @param int    $parent_id Pedido padre.
	 * @param string $offer_id  Oferta.
	 * @return int 0 si no hay.
	 */
	public static function find_child( $parent_id, $offer_id ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return 0;
		}
		$key = (int) $parent_id . ':' . (string) $offer_id;
		if ( self::hpos() ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT m.order_id FROM {$wpdb->prefix}wc_orders_meta m INNER JOIN {$wpdb->prefix}wc_orders o ON o.id = m.order_id WHERE m.meta_key = %s AND BINARY m.meta_value = %s AND o.type = 'shop_order' AND o.status <> 'trash' LIMIT 5", self::CHILD_KEY, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND BINARY m.meta_value = %s AND p.post_type = 'shop_order' AND p.post_status <> 'trash' LIMIT 5", self::CHILD_KEY, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$ids = array_map( 'intval', (array) $ids );
		return $ids ? min( $ids ) : 0;
	}

	/**
	 * Los hijos de ofertas de un pedido, leídos de la base (su meta `_digitalisimo_offer_parent`; revisión crítica B4): otra
	 * petición pudo crear uno con el padre ya cargado aquí.
	 *
	 * @param int $parent_id Pedido padre.
	 * @return array ID del hijo => ID de la oferta
	 */
	public static function children( $parent_id ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! (int) $parent_id ) {
			return array();
		}
		$value = (string) (int) $parent_id;
		if ( self::hpos() ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT m.order_id FROM {$wpdb->prefix}wc_orders_meta m INNER JOIN {$wpdb->prefix}wc_orders o ON o.id = m.order_id WHERE m.meta_key = %s AND BINARY m.meta_value = %s AND o.type = 'shop_order' AND o.status <> 'trash' LIMIT 50", self::CHILD_PARENT, $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND BINARY m.meta_value = %s AND p.post_type = 'shop_order' AND p.post_status <> 'trash' LIMIT 50", self::CHILD_PARENT, $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$out = array();
		foreach ( array_unique( array_map( 'intval', (array) $ids ) ) as $id ) {
			$child = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
			if ( $child ) {
				$out[ $id ] = (string) $child->get_meta( self::CHILD_OFFER );
			}
		}
		return $out;
	}

	/** Suma uno a «no, gracias» de una oferta (para el informe). */
	public static function count_declined( $offer_id ) {
		$stats = get_option( self::STATS, array() );
		$stats = is_array( $stats ) ? $stats : array();
		$stats[ $offer_id ]['declined'] = ( isset( $stats[ $offer_id ]['declined'] ) ? (int) $stats[ $offer_id ]['declined'] : 0 ) + 1;
		update_option( self::STATS, $stats, false );
	}

	/** Lo que el cliente ve de una oferta (para la tienda y el MCP), con su precio calculado. */
	public static function public_view( array $offer, $product = null ) {
		$product = is_object( $product ) ? $product : self::product( $offer );
		$unit    = $product ? self::unit_price( $offer, $product ) : 0.0;
		$regular = $product ? (float) $product->get_price() : 0.0;
		return array(
			'id'          => $offer['id'],
			'type'        => $offer['type'],
			'title'       => '' !== $offer['title'] ? $offer['title'] : ( $product ? $product->get_name() : $offer['name'] ),
			'description' => $offer['description'],
			'product_id'  => $offer['product_id'],
			'product'     => $product ? $product->get_name() : '',
			'quantity'    => $offer['quantity'],
			'unit_price'  => $unit,
			'regular'     => $regular,
			'total'       => round( $unit * $offer['quantity'], self::decimals() ),
		);
	}
}
