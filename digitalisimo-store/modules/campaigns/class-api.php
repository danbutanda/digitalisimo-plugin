<?php
/**
 * Lo que el MCP de DIGITALÍSIMO Elements (`digitalisimo-store/campaigns`) pide a las campañas: lista, ver, crear, cambiar
 * (nombre, fechas y límite), borrar (con confirmación; los cupones no se tocan), poner o quitar cupones y el informe. La
 * validación y el guardado viven aquí y en Campaigns; el MCP pone su contrato, el permiso y la bitácora.
 */
namespace Digitalisimo\Store\Campaigns;

defined( 'ABSPATH' ) || exit;

final class Api {
	/**
	 * @param string $action list, get, create, update, delete, assign o stats.
	 * @param array  $input  Entrada del MCP.
	 * @return array|\WP_Error
	 */
	public static function run( $action, array $input ) {
		$dry  = ! empty( $input['dry_run'] );
		$id   = isset( $input['campaign_id'] ) ? absint( $input['campaign_id'] ) : 0;
		$data = isset( $input['campaign'] ) ? json_decode( (string) wp_json_encode( $input['campaign'] ), true ) : array();
		$data = is_array( $data ) ? $data : array();
		switch ( $action ) {
			case 'list':
				$out = array();
				foreach ( self::terms() as $term ) {
					$out[] = self::summary( $term );
				}
				return array( 'ok' => true, 'campaigns' => $out, 'total' => count( $out ) );
			case 'get':
				$term = self::term( $id );
				return $term ? array( 'ok' => true, 'campaign' => self::summary( $term ) + array( 'coupons' => Report::codes( $term->term_id ) ) ) : self::missing();
			case 'create':
				return self::create( $data, $dry );
			case 'update':
				return self::update( $id, $data, $dry );
			case 'delete':
				$term = self::term( $id );
				if ( ! $term ) {
					return self::missing();
				}
				if ( empty( $input['confirm'] ) ) {
					return new \WP_Error( 'digitalisimo_store_campaign_confirm', sprintf( 'Borrar «%s» quita la campaña de sus cupones (los cupones siguen valiendo, ya sin sus fechas ni su límite) y su informe. Repite con confirm true si de verdad quieres borrarla.', $term->name ), array( 'status' => 409 ) );
				}
				if ( ! $dry ) {
					$done = wp_delete_term( $term->term_id, Campaigns::TAX );
					if ( is_wp_error( $done ) || ! $done ) {
						return new \WP_Error( 'digitalisimo_store_campaign_delete', 'No se pudo borrar la campaña.', array( 'status' => 500 ) );
					}
				}
				return array( 'ok' => true, 'dry_run' => $dry, 'deleted' => (int) $term->term_id );
			case 'assign':
				return self::assign( $id, isset( $input['coupons'] ) ? (array) $input['coupons'] : array(), ! empty( $input['remove'] ), $dry );
			case 'stats':
				if ( $id ) {
					$row = Report::campaign( $id );
					return $row ? array( 'ok' => true, 'campaigns' => array( $row ) ) : self::missing();
				}
				return array( 'ok' => true, 'campaigns' => Report::all(), 'note' => 'Pagados = pedidos en proceso o completados (un OXXO, SPEI o transferencia en espera está en pending). El ingreso cuenta cada pedido una sola vez; used son los pedidos que tomaron un uso de la campaña (también los pendientes de pago, como los usos de cupones de la tienda).' );
		}
		return new \WP_Error( 'digitalisimo_store_campaign_action', 'Acción no válida.', array( 'status' => 400 ) );
	}

	private static function missing() {
		return new \WP_Error( 'digitalisimo_store_campaign_missing', 'No existe esa campaña.', array( 'status' => 404 ) );
	}

	private static function terms() {
		$terms = get_terms( array( 'taxonomy' => Campaigns::TAX, 'hide_empty' => false, 'number' => 200 ) );
		return is_array( $terms ) ? $terms : array();
	}

	private static function term( $id ) {
		$term = $id ? get_term( $id, Campaigns::TAX ) : null;
		return $term && ! is_wp_error( $term ) ? $term : null;
	}

	private static function summary( $term ) {
		return array( 'id' => (int) $term->term_id, 'name' => (string) $term->name, 'status' => Campaigns::status( $term->term_id ) ) + Campaigns::settings( $term->term_id );
	}

	private static function create( array $data, $dry ) {
		$name = isset( $data['name'] ) ? trim( sanitize_text_field( (string) $data['name'] ) ) : '';
		if ( '' === $name ) {
			return new \WP_Error( 'digitalisimo_store_campaign_name', 'Ponle un nombre a la campaña.', array( 'status' => 400 ) );
		}
		$check = Campaigns::save_settings( 0, $data, true );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		if ( $dry ) {
			return array( 'ok' => true, 'dry_run' => true, 'campaign' => array( 'id' => 0, 'name' => $name ) + $check );
		}
		$made = wp_insert_term( $name, Campaigns::TAX, array( 'description' => isset( $data['description'] ) ? sanitize_textarea_field( (string) $data['description'] ) : '' ) );
		if ( is_wp_error( $made ) ) {
			return new \WP_Error( 'digitalisimo_store_campaign_create', $made->get_error_message(), array( 'status' => 400 ) );
		}
		$settings = Campaigns::save_settings( (int) $made['term_id'], $data );
		return array( 'ok' => true, 'dry_run' => false, 'campaign' => array( 'id' => (int) $made['term_id'], 'name' => $name ) + ( is_wp_error( $settings ) ? array() : $settings ) );
	}

	private static function update( $id, array $data, $dry ) {
		$term = self::term( $id );
		if ( ! $term ) {
			return self::missing();
		}
		$settings = Campaigns::save_settings( $term->term_id, $data, true );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		$name = isset( $data['name'] ) ? trim( sanitize_text_field( (string) $data['name'] ) ) : (string) $term->name;
		if ( '' === $name ) {
			return new \WP_Error( 'digitalisimo_store_campaign_name', 'El nombre no puede quedar vacío.', array( 'status' => 400 ) );
		}
		if ( ! $dry ) {
			if ( $name !== $term->name ) {
				wp_update_term( $term->term_id, Campaigns::TAX, array( 'name' => $name ) );
			}
			$settings = Campaigns::save_settings( $term->term_id, $data );
		}
		return array( 'ok' => true, 'dry_run' => $dry, 'campaign' => array( 'id' => (int) $term->term_id, 'name' => $name ) + $settings );
	}

	/**
	 * Pone (o quita) cupones de una campaña, por su código.
	 *
	 * @param int   $id      Campaña.
	 * @param array $coupons Códigos.
	 * @param bool  $remove  Quitar en vez de poner.
	 * @param bool  $dry     Sólo validar.
	 * @return array|\WP_Error
	 */
	private static function assign( $id, array $coupons, $remove, $dry ) {
		$term = self::term( $id );
		if ( ! $term ) {
			return self::missing();
		}
		$found   = array();
		$missing = array();
		foreach ( array_slice( $coupons, 0, 200 ) as $code ) {
			$code      = is_scalar( $code ) ? trim( (string) $code ) : '';
			$coupon_id = '' !== $code && function_exists( 'wc_get_coupon_id_by_code' ) ? (int) wc_get_coupon_id_by_code( $code ) : 0;
			if ( $coupon_id ) {
				$found[ $coupon_id ] = $code;
			} elseif ( '' !== $code ) {
				$missing[] = $code;
			}
		}
		if ( ! $found ) {
			return new \WP_Error( 'digitalisimo_store_campaign_coupons', 'Ninguno de esos códigos es un cupón de esta tienda.', array( 'status' => 404, 'missing' => $missing ) );
		}
		if ( ! $dry ) {
			foreach ( array_keys( $found ) as $coupon_id ) {
				if ( $remove ) {
					wp_remove_object_terms( $coupon_id, (int) $term->term_id, Campaigns::TAX );
				} else {
					wp_set_object_terms( $coupon_id, (int) $term->term_id, Campaigns::TAX, true );
				}
			}
		}
		return array( 'ok' => true, 'dry_run' => $dry, 'campaign' => (int) $term->term_id, 'coupons' => array_values( $found ), 'missing' => $missing, 'removed' => (bool) $remove );
	}
}
