<?php
/**
 * Lo que el MCP de DIGITALÍSIMO Elements (`digitalisimo-store/addons`) pide a los complementos: grupos (lista, ver,
 * crear, cambiar, papelera, restaurar), los complementos de un producto, deshacer, el registro de cambios y simular un
 * precio. La validación y el guardado viven aquí y en Groups; el MCP pone su contrato, el permiso y la bitácora.
 */
namespace Digitalisimo\Store\Addons;

defined( 'ABSPATH' ) || exit;

final class Api {
	/**
	 * @param string $action list, get, create, update, delete, restore, assign, undo, changes, simulate.
	 * @param array  $input  Entrada del MCP.
	 * @return array|\WP_Error
	 */
	public static function run( $action, array $input ) {
		$dry      = ! empty( $input['dry_run'] );
		$group_id = isset( $input['group_id'] ) ? absint( $input['group_id'] ) : 0;
		$product  = isset( $input['product_id'] ) ? absint( $input['product_id'] ) : 0;
		$group    = isset( $input['group'] ) ? ( is_object( $input['group'] ) ? json_decode( wp_json_encode( $input['group'] ), true ) : $input['group'] ) : array();
		$group    = is_array( $group ) ? $group : array();
		switch ( $action ) {
			case 'list':
				$groups = array_values( Groups::groups( ! empty( $input['include_trash'] ) ) );
				return array( 'ok' => true, 'groups' => $groups, 'total' => count( $groups ), 'types' => Fields::TYPE_LABELS, 'price_types' => Fields::PRICE_LABELS );
			case 'get':
				if ( $product ) {
					$p = wc_get_product( $product );
					if ( ! $p ) {
						return new \WP_Error( 'digitalisimo_store_addons_product', 'No existe ese producto.', array( 'status' => 404 ) );
					}
					return array( 'ok' => true, 'product_id' => $product, 'addons' => Groups::product_addons( $product ), 'incompatible' => Groups::incompatible( $p->get_meta( Groups::META ), 'p' . $product ), 'exclude_global' => '1' === (string) $p->get_meta( Groups::EXCLUDE ), 'effective' => Groups::for_product( $product ) );
				}
				$found = Groups::group( $group_id );
				return $found ? array( 'ok' => true, 'group' => $found ) : new \WP_Error( 'digitalisimo_store_addons_group_missing', 'No existe ese grupo de complementos.', array( 'status' => 404 ) );
			case 'create':
				$group = self::fresh_ids( $group, array() );
				$saved = Groups::save_group( $group, null, $dry );
				return is_wp_error( $saved ) ? $saved : array( 'ok' => true, 'dry_run' => $dry, 'group' => $saved );
			case 'update':
				$current = Groups::group( $group_id );
				$group   = self::fresh_ids( $group, $current ? array_column( $current['addons'], 'id' ) : array() );
				$saved   = Groups::save_group( $group, $group_id, $dry );
				return is_wp_error( $saved ) ? $saved : array( 'ok' => true, 'dry_run' => $dry, 'group' => $saved );
			case 'delete':
				$saved = Groups::delete_group( $group_id, $dry );
				return is_wp_error( $saved ) ? $saved : array( 'ok' => true, 'dry_run' => $dry, 'group' => $saved, 'note' => 'El grupo queda en la papelera de WordPress: se puede restaurar o deshacer.' );
			case 'restore':
				$saved = Groups::restore_group( $group_id, $dry );
				return is_wp_error( $saved ) ? $saved : array( 'ok' => true, 'dry_run' => $dry, 'group' => $saved );
			case 'assign':
				$addons = array_key_exists( 'addons', $input ) ? ( is_object( $input['addons'] ) ? json_decode( wp_json_encode( $input['addons'] ), true ) : $input['addons'] ) : null;
				if ( is_array( $addons ) ) {
					$addons = self::fresh_ids( array( 'addons' => $addons ), array_column( Groups::product_addons( $product ), 'id' ) )['addons'];
				}
				$saved  = Groups::set_product( $product, $addons, array_key_exists( 'exclude_global', $input ) ? (bool) $input['exclude_global'] : null, $dry );
				return is_wp_error( $saved ) ? $saved : array( 'ok' => true, 'dry_run' => $dry ) + $saved;
			case 'undo':
				return Groups::undo( isset( $input['change_id'] ) && is_string( $input['change_id'] ) ? $input['change_id'] : '', $dry );
			case 'changes':
				return array( 'ok' => true, 'changes' => Groups::changes() );
			case 'simulate':
				return self::simulate( $product, isset( $input['selections'] ) ? $input['selections'] : array(), isset( $input['quantity'] ) ? max( 1, (int) $input['quantity'] ) : 1 );
		}
		return new \WP_Error( 'digitalisimo_store_addons_action', 'Acción no válida.', array( 'status' => 400 ) );
	}

	/**
	 * Los complementos que llegan por el MCP conservan su ID sólo si ya era de ese grupo o producto; si no (copiado de otro
	 * grupo, por ejemplo), reciben uno nuevo: dos complementos con el mismo ID se confundirían en el carrito.
	 *
	 * @param array $data Grupo (con addons) o array( 'addons' => … ).
	 * @param array $own  IDs que ya son suyos.
	 * @return array
	 */
	private static function fresh_ids( array $data, array $own ) {
		if ( ! isset( $data['addons'] ) || ! is_array( $data['addons'] ) ) {
			return $data;
		}
		$own = array_map( 'strval', $own );
		foreach ( $data['addons'] as $i => $addon ) {
			$addon = is_object( $addon ) ? json_decode( wp_json_encode( $addon ), true ) : $addon;
			if ( is_array( $addon ) && isset( $addon['id'] ) && ! in_array( (string) $addon['id'], $own, true ) ) {
				unset( $addon['id'] );
			}
			$data['addons'][ $i ] = $addon;
		}
		return $data;
	}

	/**
	 * Cuánto costaría el producto con lo elegido (sin tocar ningún carrito).
	 *
	 * @param int   $product_id Producto.
	 * @param mixed $selections {ID del complemento: valor}, con las opciones por su número (0, 1…) o su nombre.
	 * @param int   $quantity   Piezas.
	 * @return array|\WP_Error
	 */
	public static function simulate( $product_id, $selections, $quantity ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new \WP_Error( 'digitalisimo_store_addons_product', 'No existe ese producto.', array( 'status' => 404 ) );
		}
		$selections = is_object( $selections ) ? json_decode( wp_json_encode( $selections ), true ) : ( is_array( $selections ) ? $selections : array() );
		$entries    = array();
		foreach ( Groups::for_product( $product->get_id() ) as $addon ) {
			$value  = isset( $selections[ (string) $addon['id'] ] ) ? $selections[ (string) $addon['id'] ] : '';
			$result = Fields::entries( $addon, $value );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$entries = array_merge( $entries, $result );
		}
		$base = (float) $product->get_price( 'edit' );
		$unit = Fields::unit_price( $base, $entries, $quantity );
		$out  = array();
		foreach ( $entries as $entry ) {
			$out[] = array( 'name' => $entry['name'], 'value' => $entry['value'], 'amount' => Fields::line_amount( $entry, $base, $quantity ), 'price_type' => $entry['price_type'] );
		}
		return array( 'ok' => true, 'product_id' => (int) $product->get_id(), 'quantity' => $quantity, 'base_price' => $base, 'unit_price' => round( $unit, 2 ), 'line_total' => round( $unit * $quantity, 2 ), 'addons' => $out, 'note' => 'Sin IVA ni descuentos: los suma la tienda en el carrito como a cualquier producto.' );
	}
}
