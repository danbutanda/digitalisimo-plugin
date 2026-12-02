<?php
/**
 * El cambio en un clic desde el plugin de embudos que tenía el sitio (docs/TIENDA.md §3.3): sus ofertas en el carrito
 * (la meta `order-bump-settings` de cada paso de pago, una entrada por oferta) se traen como ofertas de Tienda, APAGADAS:
 * allá sólo salían en el pago de su embudo y aquí saldrían en el pago normal, así que el dueño las revisa y las
 * enciende. Lee sus datos sin cambiarlos; repetir no duplica (cada una recuerda de qué paso y entrada vino).
 *
 * Las ofertas tras la compra del original viven dentro de sus embudos (pasos con su propia página) y no se traen: el
 * módulo Embudos las adoptará con su embudo.
 */
namespace Digitalisimo\Store\Offers;

defined( 'ABSPATH' ) || exit;

final class Import {
	/**
	 * Cuántas ofertas trae y cuántos embudos publicados dejan de funcionar al desactivar el original.
	 *
	 * @param bool $dry Sólo contar.
	 * @return array
	 */
	public static function run( $dry = false ) {
		$steps    = function_exists( 'get_posts' ) ? get_posts( array( 'post_type' => 'wpfunnel_steps', 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => 500, 'fields' => 'ids', 'meta_key' => 'order-bump-settings' ) ) : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$existing = array();
		foreach ( Offers::all( true ) as $offer ) {
			if ( '' !== $offer['source'] ) {
				$existing[ $offer['source'] ] = $offer['id'];
			}
		}
		$created = 0;
		$kept    = 0;
		$skipped = 0;
		foreach ( (array) $steps as $step ) {
			$step     = is_object( $step ) ? (int) $step->ID : (int) $step;
			$settings = get_post_meta( $step, 'order-bump-settings', true );
			foreach ( is_array( $settings ) ? $settings : array() as $index => $entry ) {
				$source = 'step:' . $step . ':' . (int) $index;
				if ( isset( $existing[ $source ] ) ) {
					$kept++;
					continue;
				}
				$data = self::convert( is_array( $entry ) ? $entry : array(), $source );
				if ( ! $data ) {
					$skipped++;
					continue;
				}
				$saved = Offers::save( $data, null, $dry );
				if ( is_wp_error( $saved ) ) {
					$skipped++;
					continue;
				}
				$created++;
			}
		}
		return array( 'ok' => true, 'adopted' => 'imported', 'created' => $created, 'kept' => $kept, 'skipped' => $skipped, 'note' => $created ? 'Las ofertas traídas quedaron apagadas: revísalas y enciéndelas en Digitalisimo → Tienda → Ofertas.' : '' );
	}

	/** Una entrada de `order-bump-settings` como oferta de Tienda (apagada), o null si no tiene producto. */
	public static function convert( array $entry, $source ) {
		$product = isset( $entry['product'] ) ? absint( $entry['product'] ) : 0;
		if ( ! $product ) {
			return null;
		}
		$type  = isset( $entry['discountOption'] ) ? (string) $entry['discountOption'] : ( isset( $entry['discount_type'] ) ? (string) $entry['discount_type'] : '' );
		$value = isset( $entry['discountValue'] ) ? (float) $entry['discountValue'] : ( isset( $entry['discount_value'] ) ? (float) $entry['discount_value'] : 0.0 );
		$data  = array(
			'name'           => isset( $entry['name'] ) && '' !== (string) $entry['name'] ? (string) $entry['name'] : sprintf( 'Oferta traída (paso %d)', (int) explode( ':', $source )[1] ),
			'type'           => 'cart',
			'enabled'        => false,
			'product_id'     => $product,
			'quantity'       => isset( $entry['quantity'] ) ? max( 1, (int) $entry['quantity'] ) : 1,
			'discount_type'  => 'none',
			'discount_value' => 0,
			'title'          => isset( $entry['checkBoxLabel'] ) ? wp_strip_all_tags( (string) $entry['checkBoxLabel'] ) : '',
			'description'    => isset( $entry['productDescriptionText'] ) ? wp_strip_all_tags( (string) $entry['productDescriptionText'] ) : '',
			'source'         => $source,
		);
		if ( in_array( $type, array( 'discount-percentage', 'percentage' ), true ) && $value > 0 && $value <= 100 ) {
			$data['discount_type']  = 'percent';
			$data['discount_value'] = $value;
		} elseif ( in_array( $type, array( 'discount-price', 'price' ), true ) && $value > 0 ) {
			$data['discount_type']  = 'amount';
			$data['discount_value'] = $value;
		}
		return $data;
	}

	/** Embudos publicados del original (dejan de funcionar al desactivarlo). */
	public static function live_funnels() {
		if ( ! function_exists( 'get_posts' ) ) {
			return 0;
		}
		return count( (array) get_posts( array( 'post_type' => 'wpfunnels', 'post_status' => 'publish', 'posts_per_page' => 500, 'fields' => 'ids' ) ) );
	}
}
