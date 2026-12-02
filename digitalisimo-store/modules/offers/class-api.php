<?php
/**
 * Lo que el MCP de DIGITALÍSIMO Elements (`digitalisimo-store/offers`) pide a las ofertas: lista, ver, crear, cambiar,
 * papelera, restaurar, el informe y simular qué ofertas vería un carrito. La validación y el guardado viven en Offers; el
 * MCP pone su contrato, el permiso y la bitácora (docs/TIENDA.md §4.5).
 */
namespace Digitalisimo\Store\Offers;

defined( 'ABSPATH' ) || exit;

final class Api {
	/**
	 * @param string $action list, get, create, update, delete, restore, stats o simulate.
	 * @param array  $input  Entrada del MCP.
	 * @return array|\WP_Error
	 */
	public static function run( $action, array $input ) {
		$dry   = ! empty( $input['dry_run'] );
		$id    = isset( $input['offer_id'] ) && is_string( $input['offer_id'] ) ? $input['offer_id'] : '';
		$offer = isset( $input['offer'] ) ? json_decode( (string) wp_json_encode( $input['offer'] ), true ) : array();
		$offer = is_array( $offer ) ? $offer : array();
		switch ( $action ) {
			case 'list':
				$list = array();
				foreach ( Offers::all( ! empty( $input['include_trash'] ) ) as $item ) {
					$list[] = $item + array( 'unit_price' => Offers::unit_price( $item ) );
				}
				return array( 'ok' => true, 'offers' => $list, 'total' => count( $list ) );
			case 'get':
				$found = Offers::get( $id );
				return $found ? array( 'ok' => true, 'offer' => $found + array( 'unit_price' => Offers::unit_price( $found ) ) ) : self::missing();
			case 'create':
				$saved = Offers::save( $offer, null, $dry );
				return is_wp_error( $saved ) ? $saved : array( 'ok' => true, 'dry_run' => $dry, 'offer' => $saved + array( 'unit_price' => Offers::unit_price( $saved ) ) );
			case 'update':
				$saved = Offers::save( $offer, $id, $dry );
				return is_wp_error( $saved ) ? $saved : array( 'ok' => true, 'dry_run' => $dry, 'offer' => $saved + array( 'unit_price' => Offers::unit_price( $saved ) ) );
			case 'delete':
				$saved = Offers::delete( $id, $dry );
				return is_wp_error( $saved ) ? $saved : array( 'ok' => true, 'dry_run' => $dry, 'offer' => $saved, 'note' => 'La oferta quedó en la papelera 30 días: dejó de ofrecerse y se puede restaurar.' );
			case 'restore':
				$saved = Offers::restore( $id, $dry );
				return is_wp_error( $saved ) ? $saved : array( 'ok' => true, 'dry_run' => $dry, 'offer' => $saved );
			case 'stats':
				return array( 'ok' => true, 'offers' => Stats::report(), 'note' => 'Sólo cuentan como pagados los pedidos en proceso o completados (un OXXO, SPEI o transferencia en espera no). El ingreso de las ofertas en el carrito es el de su renglón sin IVA; el de las ofertas tras la compra, el total del pedido aparte.' );
			case 'simulate':
				return self::simulate( isset( $input['cart'] ) ? $input['cart'] : array() );
		}
		return new \WP_Error( 'digitalisimo_store_offers_action', 'Acción no válida.', array( 'status' => 400 ) );
	}

	private static function missing() {
		return new \WP_Error( 'digitalisimo_store_offers_missing', 'No existe esa oferta.', array( 'status' => 404 ) );
	}

	/**
	 * Qué ofertas en el carrito y tras la compra vería un carrito de ejemplo, y a qué precio (sin tocar ningún carrito).
	 *
	 * @param mixed $cart {products: [{id, quantity}], total}.
	 * @return array
	 */
	public static function simulate( $cart ) {
		$cart  = json_decode( (string) wp_json_encode( $cart ), true );
		$cart  = is_array( $cart ) ? $cart : array();
		$lines = array();
		foreach ( isset( $cart['products'] ) && is_array( $cart['products'] ) ? $cart['products'] : array() as $row ) {
			$id      = is_array( $row ) && isset( $row['id'] ) ? absint( $row['id'] ) : absint( $row );
			$product = $id && function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
			if ( ! $product ) {
				continue;
			}
			$quantity = is_array( $row ) && isset( $row['quantity'] ) ? max( 1, (int) $row['quantity'] ) : 1;
			$parent   = method_exists( $product, 'get_parent_id' ) && $product->get_parent_id() ? (int) $product->get_parent_id() : $id;
			$lines[]  = array( 'product' => $parent, 'variation' => $parent !== $id ? $id : 0, 'categories' => Offers::categories( $parent ), 'total' => (float) $product->get_price( 'edit' ) * $quantity );
		}
		if ( isset( $cart['total'] ) && is_numeric( $cart['total'] ) && $lines ) {
			// Un total dado manda sobre la suma de los precios (por ejemplo, con descuentos).
			$sum = 0.0;
			foreach ( $lines as $line ) {
				$sum += $line['total'];
			}
			$lines[0]['total'] += (float) $cart['total'] - $sum;
		}
		$out = array( 'cart' => array(), 'after' => array() );
		foreach ( array( 'cart', 'after' ) as $type ) {
			foreach ( Offers::active( $type ) as $offer ) {
				$product = Offers::product( $offer );
				if ( $product && Offers::matches( $offer, $lines ) ) {
					$out[ $type ][] = Offers::public_view( $offer, $product );
				}
			}
		}
		return array( 'ok' => true, 'cart_offers' => $out['cart'], 'after_offers' => $out['after'], 'note' => 'Precios sin IVA ni cupones: la tienda les suma el IVA del producto como a cualquier otro. Una oferta con descuento no acumula cupones de producto ni de porcentaje.' );
	}
}
