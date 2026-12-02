<?php
/**
 * Informe por oferta (docs/TIENDA.md §2.2 «un solo informe por campaña y por oferta»): cuántas veces se aceptó, cuántas
 * se pagaron y cuánto ingresó, sólo con pedidos pagados (en proceso o completados: un OXXO en espera no cuenta como
 * pagado). Lee la base con una consulta por tipo, en la tabla del modo de pedidos en uso (con o sin las tablas propias de
 * WooCommerce); el «no, gracias» se cuenta aparte.
 *
 * - Ofertas en el carrito: los renglones con `_digitalisimo_offer` (su total sin IVA, como el ingreso de los informes de
 *   la tienda).
 * - Ofertas tras la compra: los pedidos hijos con `_digitalisimo_offer_id` (aceptadas = hijos creados; pagadas = hijos
 *   pagados; ingreso = su total).
 */
namespace Digitalisimo\Store\Offers;

defined( 'ABSPATH' ) || exit;

final class Stats {
	/** Estados pagados (los de WooCommerce). */
	public static function paid_statuses() {
		$paid = function_exists( 'wc_get_is_paid_statuses' ) ? (array) wc_get_is_paid_statuses() : array( 'processing', 'completed' );
		return array_values( array_filter( array_map( 'strval', $paid ), function ( $s ) {
			return (bool) preg_match( '/^[a-z0-9_-]{1,40}$/', $s );
		} ) );
	}

	/**
	 * Renglones de ofertas en el carrito por oferta y estado del pedido.
	 *
	 * @return array filas array( offer, status, line_count, revenue )
	 */
	public static function cart_rows() {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return array();
		}
		$items = $wpdb->prefix . 'woocommerce_order_items';
		$meta  = $wpdb->prefix . 'woocommerce_order_itemmeta';
		if ( Offers::hpos() ) {
			$sql = "SELECT om.meta_value AS offer, o.status AS status, COUNT(*) AS line_count, SUM(lt.meta_value + 0) AS revenue FROM {$items} i INNER JOIN {$meta} om ON om.order_item_id = i.order_item_id AND om.meta_key = '_digitalisimo_offer' LEFT JOIN {$meta} lt ON lt.order_item_id = i.order_item_id AND lt.meta_key = '_line_total' INNER JOIN {$wpdb->prefix}wc_orders o ON o.id = i.order_id WHERE i.order_item_type = 'line_item' AND o.type = 'shop_order' AND o.status <> 'trash' GROUP BY om.meta_value, o.status";
		} else {
			$sql = "SELECT om.meta_value AS offer, p.post_status AS status, COUNT(*) AS line_count, SUM(lt.meta_value + 0) AS revenue FROM {$items} i INNER JOIN {$meta} om ON om.order_item_id = i.order_item_id AND om.meta_key = '_digitalisimo_offer' LEFT JOIN {$meta} lt ON lt.order_item_id = i.order_item_id AND lt.meta_key = '_line_total' INNER JOIN {$wpdb->posts} p ON p.ID = i.order_id WHERE i.order_item_type = 'line_item' AND p.post_type = 'shop_order' AND p.post_status <> 'trash' GROUP BY om.meta_value, p.post_status";
		}
		return (array) $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- sin valores del usuario.
	}

	/**
	 * Pedidos hijos de ofertas tras la compra por oferta y estado (cada pedido una sola vez, aunque su meta se repita).
	 *
	 * @return array filas array( offer, status, order_count, revenue )
	 */
	public static function after_rows() {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return array();
		}
		if ( Offers::hpos() ) {
			$sql = "SELECT d.offer AS offer, d.status AS status, COUNT(*) AS order_count, SUM(d.total) AS revenue FROM (SELECT DISTINCT o.id AS id, m.meta_value AS offer, o.status AS status, o.total_amount AS total FROM {$wpdb->prefix}wc_orders_meta m INNER JOIN {$wpdb->prefix}wc_orders o ON o.id = m.order_id WHERE m.meta_key = '_digitalisimo_offer_id' AND o.type = 'shop_order' AND o.status <> 'trash') d GROUP BY d.offer, d.status";
		} else {
			$sql = "SELECT d.offer AS offer, d.status AS status, COUNT(*) AS order_count, SUM(d.total) AS revenue FROM (SELECT DISTINCT p.ID AS id, m.meta_value AS offer, p.post_status AS status, (SELECT t.meta_value + 0 FROM {$wpdb->postmeta} t WHERE t.post_id = p.ID AND t.meta_key = '_order_total' LIMIT 1) AS total FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_digitalisimo_offer_id' AND p.post_type = 'shop_order' AND p.post_status <> 'trash') d GROUP BY d.offer, d.status";
		}
		return (array) $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- sin valores del usuario.
	}

	/**
	 * Junta las filas en el informe de cada oferta (puro: lo prueban las pruebas unitarias).
	 *
	 * @param array $offers   Ofertas (id => oferta).
	 * @param array $cart     Filas de cart_rows().
	 * @param array $after    Filas de after_rows().
	 * @param array $declined id => veces que se dijo «no, gracias».
	 * @param array $paid     Estados pagados (sin «wc-»).
	 * @return array id => informe
	 */
	public static function fold( array $offers, array $cart, array $after, array $declined, array $paid ) {
		$out = array();
		foreach ( $offers as $id => $offer ) {
			$out[ $id ] = array( 'id' => $id, 'name' => $offer['name'], 'type' => $offer['type'], 'campaign' => $offer['campaign'], 'accepted' => 0, 'paid' => 0, 'pending' => 0, 'revenue' => 0.0, 'declined' => isset( $declined[ $id ]['declined'] ) ? (int) $declined[ $id ]['declined'] : 0 );
		}
		foreach ( array( 'cart' => $cart, 'after' => $after ) as $kind => $rows ) {
			foreach ( $rows as $row ) {
				$row    = (array) $row;
				$id     = isset( $row['offer'] ) ? (string) $row['offer'] : '';
				$status = isset( $row['status'] ) ? preg_replace( '/^wc-/', '', (string) $row['status'] ) : '';
				$count  = (int) ( 'cart' === $kind ? ( isset( $row['line_count'] ) ? $row['line_count'] : 0 ) : ( isset( $row['order_count'] ) ? $row['order_count'] : 0 ) );
				// Cada fila cuenta sólo para su tipo de oferta: el renglón del pedido hijo también lleva la oferta, pero el hijo ya
				// cuenta por su pedido.
				if ( ! isset( $out[ $id ] ) || $out[ $id ]['type'] !== $kind || in_array( $status, array( 'checkout-draft' ), true ) ) {
					continue;
				}
				if ( in_array( $status, array( 'cancelled', 'failed', 'refunded' ), true ) ) {
					$out[ $id ]['accepted'] += $count;
					continue;
				}
				$out[ $id ]['accepted'] += $count;
				if ( in_array( $status, $paid, true ) ) {
					$out[ $id ]['paid']    += $count;
					$out[ $id ]['revenue'] += (float) ( isset( $row['revenue'] ) ? $row['revenue'] : 0 );
				} else {
					$out[ $id ]['pending'] += $count;
				}
			}
		}
		foreach ( $out as $id => $row ) {
			$out[ $id ]['revenue'] = round( $row['revenue'], 2 );
		}
		return $out;
	}

	/**
	 * El informe de todas las ofertas (también las de la papelera, que pudieron vender).
	 *
	 * @return array
	 */
	public static function report() {
		$declined = get_option( Offers::STATS, array() );
		return array_values( self::fold( Offers::all( true ), self::cart_rows(), self::after_rows(), is_array( $declined ) ? $declined : array(), self::paid_statuses() ) );
	}
}
