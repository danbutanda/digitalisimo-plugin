<?php
/**
 * Lo que el MCP de DIGITALÍSIMO Elements (`digitalisimo-store/codes`) pide al módulo de códigos: consultar, registrar
 * entrada o salida, completar, cambiar el código (con confirmación: el impreso deja de servir) y los ajustes. La
 * validación y el guardado viven aquí; el MCP pone su contrato, el permiso y la bitácora (docs/TIENDA.md §4.5).
 */
namespace Digitalisimo\Store\Codes;

defined( 'ABSPATH' ) || exit;

final class Api {
	/**
	 * @param string $action lookup, checkin, checkout, complete, regenerate o settings.
	 * @param array  $input  Entrada del MCP: code u order_id, confirm, dry_run y, en settings, settings.
	 * @return array|\WP_Error
	 */
	public static function run( $action, array $input ) {
		$dry = ! empty( $input['dry_run'] );
		if ( 'settings' === $action ) {
			$changes = isset( $input['settings'] ) ? ( is_object( $input['settings'] ) ? (array) $input['settings'] : $input['settings'] ) : null;
			if ( ! is_array( $changes ) || ! $changes ) {
				return array( 'ok' => true, 'settings' => Codes::settings() );
			}
			$saved = Codes::save_settings( $changes, $dry );
			return is_wp_error( $saved ) ? $saved : array( 'ok' => true, 'dry_run' => $dry, 'settings' => $saved );
		}
		$code = isset( $input['code'] ) && is_string( $input['code'] ) ? $input['code'] : '';
		if ( '' === $code && ! empty( $input['order_id'] ) ) {
			$order = wc_get_order( absint( $input['order_id'] ) );
			if ( ! $order || 'shop_order' !== $order->get_type() ) {
				return new \WP_Error( 'digitalisimo_store_codes_order', 'No existe ese pedido.', array( 'status' => 404 ) );
			}
			if ( 'lookup' === $action ) {
				// Simulación: sólo lee (no crea el código si todavía no tiene).
				$code = $dry ? (string) $order->get_meta( Codes::META ) : Codes::ensure( $order );
				if ( $dry ) {
					return array( 'ok' => true, 'dry_run' => true, 'action' => 'lookup', 'result' => 'found', 'code' => $code, 'visible_to_customer' => Codes::visible( $order ), 'order' => Codes::summary( $order ) );
				}
				return array( 'ok' => true, 'action' => 'lookup', 'result' => 'found', 'code' => $code, 'visible_to_customer' => Codes::visible( $order ), 'order' => Codes::summary( $order ) );
			}
			if ( 'regenerate' === $action ) {
				return self::regenerate( $order, ! empty( $input['confirm'] ), $dry );
			}
			$code = $dry ? (string) $order->get_meta( Codes::META ) : Codes::ensure( $order );
		}
		if ( 'regenerate' === $action ) {
			$order_id = Codes::find_order( $code );
			$order    = $order_id ? wc_get_order( $order_id ) : null;
			return $order ? self::regenerate( $order, ! empty( $input['confirm'] ), $dry ) : new \WP_Error( 'digitalisimo_store_codes_unknown', 'Ese código no es de ningún pedido de esta tienda.', array( 'status' => 404 ) );
		}
		if ( $dry && 'lookup' !== $action ) {
			$found = Codes::scan( $code, 'lookup' );
			return is_wp_error( $found ) ? $found : array( 'ok' => true, 'dry_run' => true, 'action' => $action, 'order' => $found['order'], 'note' => 'Simulación: no se registró nada.' );
		}
		return Codes::scan( $code, $action );
	}

	private static function regenerate( $order, $confirm, $dry ) {
		if ( ! $confirm ) {
			return new \WP_Error( 'digitalisimo_store_codes_confirm', 'Cambiar el código invalida el que el cliente ya tiene impreso o en su correo. Repite con confirm true si de verdad quieres cambiarlo.', array( 'status' => 409 ) );
		}
		if ( $dry ) {
			return array( 'ok' => true, 'dry_run' => true, 'order' => Codes::summary( $order ), 'note' => 'Simulación: el código no cambió.' );
		}
		$code = Codes::regenerate( $order );
		return is_wp_error( $code ) ? $code : array( 'ok' => true, 'code' => $code, 'order' => Codes::summary( $order ) );
	}
}
