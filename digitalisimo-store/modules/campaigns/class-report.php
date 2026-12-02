<?php
/**
 * Informe por campaña: cupones, pedidos pagados y pendientes, ingreso (el total de cada pedido UNA vez, aunque use dos
 * cupones de la misma campaña) y descuento (lo que dieron sus cupones), más sus fechas, su límite y sus usos. Sólo
 * cuentan como pagados los pedidos en proceso o completados (un OXXO en espera no). Lee los renglones de cupón de los
 * pedidos (la misma tabla con o sin las tablas propias de pedidos de WooCommerce) en una consulta por campaña.
 */
namespace Digitalisimo\Store\Campaigns;

defined( 'ABSPATH' ) || exit;

final class Report {
	const MAX_CODES = 500;

	/** Códigos (en minúsculas, como los guarda WooCommerce en el pedido) de los cupones de una campaña. */
	public static function codes( $term_id ) {
		$ids = function_exists( 'get_objects_in_term' ) ? get_objects_in_term( (int) $term_id, Campaigns::TAX ) : array();
		$out = array();
		foreach ( is_array( $ids ) ? array_slice( $ids, 0, self::MAX_CODES ) : array() as $id ) {
			$post = get_post( (int) $id );
			if ( $post && 'shop_coupon' === $post->post_type && 'trash' !== $post->post_status ) {
				$out[] = function_exists( 'wc_format_coupon_code' ) ? wc_format_coupon_code( $post->post_title ) : strtolower( $post->post_title );
			}
		}
		return array_values( array_unique( array_filter( $out ) ) );
	}

	/**
	 * Pedidos que usaron esos cupones: una fila por pedido con su estado, su total y el descuento de esos cupones.
	 *
	 * @param string[] $codes Códigos.
	 * @return array filas array( order_id, status, total, discount )
	 */
	public static function rows( array $codes ) {
		global $wpdb;
		if ( ! $codes || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return array();
		}
		$items = $wpdb->prefix . 'woocommerce_order_items';
		$meta  = $wpdb->prefix . 'woocommerce_order_itemmeta';
		$in    = implode( ',', array_fill( 0, count( $codes ), '%s' ) );
		if ( self::hpos() ) {
			$sql = "SELECT i.order_id AS order_id, o.status AS status, o.total_amount AS total, SUM(d.meta_value + 0) AS discount FROM {$items} i INNER JOIN {$wpdb->prefix}wc_orders o ON o.id = i.order_id LEFT JOIN {$meta} d ON d.order_item_id = i.order_item_id AND d.meta_key = 'discount_amount' WHERE i.order_item_type = 'coupon' AND LOWER(i.order_item_name) IN ({$in}) AND o.type = 'shop_order' AND o.status <> 'trash' GROUP BY i.order_id, o.status, o.total_amount";
		} else {
			$sql = "SELECT i.order_id AS order_id, p.post_status AS status, t.meta_value AS total, SUM(d.meta_value + 0) AS discount FROM {$items} i INNER JOIN {$wpdb->posts} p ON p.ID = i.order_id LEFT JOIN {$wpdb->postmeta} t ON t.post_id = i.order_id AND t.meta_key = '_order_total' LEFT JOIN {$meta} d ON d.order_item_id = i.order_item_id AND d.meta_key = 'discount_amount' WHERE i.order_item_type = 'coupon' AND LOWER(i.order_item_name) IN ({$in}) AND p.post_type = 'shop_order' AND p.post_status <> 'trash' GROUP BY i.order_id, p.post_status, t.meta_value";
		}
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, ...$codes ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- marcadores armados arriba.
	}

	private static function hpos() {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' ) && method_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil', 'custom_orders_table_usage_is_enabled' ) ) {
			return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		}
		return 'yes' === get_option( 'woocommerce_custom_orders_table_enabled', 'no' );
	}

	/**
	 * Junta las filas (puro: lo prueban las pruebas unitarias).
	 *
	 * @param array $rows Filas de rows().
	 * @param array $paid Estados pagados (sin «wc-»).
	 * @return array{orders: int, pending: int, cancelled: int, revenue: float, discount: float}
	 */
	public static function fold( array $rows, array $paid ) {
		$out  = array( 'orders' => 0, 'pending' => 0, 'cancelled' => 0, 'revenue' => 0.0, 'discount' => 0.0 );
		$seen = array();
		foreach ( $rows as $row ) {
			$row = (array) $row;
			$id  = isset( $row['order_id'] ) ? (int) $row['order_id'] : 0;
			if ( ! $id || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$status      = preg_replace( '/^wc-/', '', isset( $row['status'] ) ? (string) $row['status'] : '' );
			if ( in_array( $status, $paid, true ) ) {
				$out['orders']++;
				$out['revenue']  += (float) ( isset( $row['total'] ) ? $row['total'] : 0 );
				$out['discount'] += (float) ( isset( $row['discount'] ) ? $row['discount'] : 0 );
			} elseif ( in_array( $status, array( 'cancelled', 'failed', 'refunded' ), true ) ) {
				$out['cancelled']++;
			} elseif ( 'checkout-draft' !== $status ) {
				$out['pending']++;
			}
		}
		$out['revenue']  = round( $out['revenue'], 2 );
		$out['discount'] = round( $out['discount'], 2 );
		return $out;
	}

	/** El informe de una campaña. */
	public static function campaign( $term ) {
		$term  = is_object( $term ) ? $term : get_term( (int) $term, Campaigns::TAX );
		if ( ! $term || is_wp_error( $term ) ) {
			return null;
		}
		$codes = self::codes( $term->term_id );
		$paid  = self::paid();
		return array(
			'id'      => (int) $term->term_id,
			'name'    => (string) $term->name,
			'coupons' => count( $codes ),
			'status'  => Campaigns::status( $term->term_id ),
		) + Campaigns::settings( $term->term_id ) + self::fold( self::rows( $codes ), $paid ) + array( 'offers' => self::offers_of( (int) $term->term_id ) );
	}

	private static function paid() {
		return function_exists( 'wc_get_is_paid_statuses' ) ? array_values( array_map( 'strval', (array) wc_get_is_paid_statuses() ) ) : array( 'processing', 'completed' );
	}

	/** Las ofertas que pertenecen a la campaña (si el módulo Ofertas está cargado), con su informe. */
	private static function offers_of( $term_id ) {
		if ( ! class_exists( '\\Digitalisimo\\Store\\Offers\\Stats', false ) ) {
			return array();
		}
		$out = array();
		foreach ( \Digitalisimo\Store\Offers\Stats::report() as $row ) {
			if ( (int) $row['campaign'] === $term_id ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/** El informe de todas las campañas. */
	public static function all() {
		$terms = function_exists( 'get_terms' ) ? get_terms( array( 'taxonomy' => Campaigns::TAX, 'hide_empty' => false, 'number' => 200 ) ) : array();
		$out   = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$row = self::campaign( $term );
			if ( $row ) {
				$out[] = $row;
			}
		}
		return $out;
	}
}
