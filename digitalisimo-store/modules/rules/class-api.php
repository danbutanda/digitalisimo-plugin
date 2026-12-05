<?php
/**
 * Lo que el MCP de DIGITALÍSIMO Elements (`digitalisimo-store/rules`) y la pantalla del escritorio piden a las reglas:
 * aquí viven la validación, el guardado y la simulación; el MCP sólo pone su contrato, el permiso y la bitácora
 * (docs/TIENDA.md §4.5). Todas las respuestas son arreglos o \WP_Error, sin datos personales.
 */
namespace Digitalisimo\Store\Rules;

use Digitalisimo\Store\Conditions;

defined( 'ABSPATH' ) || exit;

final class Api {
	/**
	 * Las acciones que escriben y respetan `dry_run` (simulan sin guardar nada). Antes de esta constante, `restore` y
	 * `undo` no lo respetaban: se ejecutaban aunque llegara `dry_run` (revisión crítica del 2026-12-04). El MCP de
	 * DIGITALÍSIMO Elements la mira antes de mandar una simulación de esas dos acciones.
	 */
	const SIMULATES = array( 'create', 'update', 'delete', 'restore', 'undo', 'import', 'settings' );

	/**
	 * Ejecuta una acción de la herramienta de reglas.
	 *
	 * @param string $action list, get, create, update, delete, restore, undo, changes, simulate, import, settings.
	 * @param array  $input  Entrada del MCP.
	 * @return array|\WP_Error
	 */
	public static function run( $action, array $input ) {
		$dry = ! empty( $input['dry_run'] );
		$id  = isset( $input['rule_id'] ) && is_string( $input['rule_id'] ) ? $input['rule_id'] : '';
		$data = isset( $input['rule'] ) ? ( is_object( $input['rule'] ) ? json_decode( wp_json_encode( $input['rule'] ), true ) : $input['rule'] ) : array();
		$data = is_array( $data ) ? $data : array();
		switch ( $action ) {
			case 'list':
				$trash = ! empty( $input['include_trash'] );
				$rules = array_values( array_filter( Rules::all(), function ( $rule ) use ( $trash ) { return $trash || empty( $rule['deleted'] ); } ) );
				return array( 'ok' => true, 'rules' => $rules, 'total' => count( $rules ), 'catalog' => self::catalog(), 'settings' => Rules::settings() );
			case 'get':
				$rules = Rules::all();
				return isset( $rules[ $id ] ) ? array( 'ok' => true, 'rule' => $rules[ $id ] ) : new \WP_Error( 'digitalisimo_store_rule_missing', 'No existe esa regla.', array( 'status' => 404 ) );
			case 'create':
				$rule = Rules::create( $data, $dry );
				return is_wp_error( $rule ) ? $rule : array( 'ok' => true, 'dry_run' => $dry, 'rule' => $rule );
			case 'update':
				$rule = Rules::update( $id, $data, $dry );
				return is_wp_error( $rule ) ? $rule : array( 'ok' => true, 'dry_run' => $dry, 'rule' => $rule );
			case 'delete':
				$rule = Rules::delete( $id, $dry );
				return is_wp_error( $rule ) ? $rule : array( 'ok' => true, 'dry_run' => $dry, 'rule' => $rule, 'note' => sprintf( 'La regla queda en la papelera %d días (ya no cuenta); se puede restaurar o deshacer.', Rules::TRASH_DAYS ) );
			case 'restore':
				$rule = Rules::restore( $id, $dry );
				return is_wp_error( $rule ) ? $rule : array( 'ok' => true, 'dry_run' => $dry, 'rule' => $rule );
			case 'undo':
				return Rules::undo( isset( $input['change_id'] ) && is_string( $input['change_id'] ) ? $input['change_id'] : '', $dry );
			case 'changes':
				$out = array();
				foreach ( Rules::changes() as $change ) {
					$out[] = array( 'change_id' => $change['id'], 'time' => gmdate( 'Y-m-d\TH:i:s\Z', (int) $change['time'] ), 'user' => (int) $change['user'], 'action' => $change['action'], 'rule_id' => $change['rule'], 'undone' => ! empty( $change['undone'] ) );
				}
				return array( 'ok' => true, 'changes' => $out );
			case 'simulate':
				return self::simulate( isset( $input['cart'] ) ? ( is_object( $input['cart'] ) ? json_decode( wp_json_encode( $input['cart'] ), true ) : $input['cart'] ) : array(), $data );
			case 'import':
				return Csp_Import::run( $dry );
			case 'settings':
				if ( isset( $input['debug'] ) ) {
					if ( $dry ) {
						return array( 'ok' => true, 'dry_run' => true, 'settings' => array( 'debug' => (bool) $input['debug'] ) );
					}
					return array( 'ok' => true, 'settings' => Rules::save_settings( array( 'debug' => (bool) $input['debug'] ) ) );
				}
				return array( 'ok' => true, 'settings' => Rules::settings() );
		}
		return new \WP_Error( 'digitalisimo_store_rules_action', 'Acción no válida.', array( 'status' => 400 ) );
	}

	/**
	 * Qué formas de pago y envíos se verían con un carrito de ejemplo, y por qué. Con `rule` se prueba además una regla
	 * que todavía no se guarda.
	 *
	 * @param mixed $cart total, subtotal (con IVA), total_excl, subtotal_excl, postcode, state, country, billing_*
	 *                    (si la facturación es distinta), customer (guest, registered, role:x), payment, shipping,
	 *                    categories, products, gateways y rates (si no se dan: las formas de pago activas y los envíos
	 *                    de la zona que toca).
	 * @param array $draft Regla sin guardar (opcional).
	 * @return array|\WP_Error
	 */
	public static function simulate( $cart, array $draft = array() ) {
		$cart = is_array( $cart ) ? $cart : array();
		$num  = function ( $key, $fallback ) use ( $cart ) {
			return isset( $cart[ $key ] ) && is_numeric( $cart[ $key ] ) ? (float) $cart[ $key ] : $fallback;
		};
		$total = $num( 'total', 0.0 );
		$ctx   = array(
			'total'            => $total,
			'total_excl'       => $num( 'total_excl', round( $total / 1.16, 2 ) ),
			'subtotal'         => $num( 'subtotal', $total ),
			'subtotal_excl'    => $num( 'subtotal_excl', round( $num( 'subtotal', $total ) / 1.16, 2 ) ),
			'shipping'         => array( 'country' => self::text( $cart, 'country', 'MX' ), 'state' => self::text( $cart, 'state', '' ), 'postcode' => self::text( $cart, 'postcode', '' ) ),
			'billing'          => array( 'country' => self::text( $cart, 'billing_country', self::text( $cart, 'country', 'MX' ) ), 'state' => self::text( $cart, 'billing_state', self::text( $cart, 'state', '' ) ), 'postcode' => self::text( $cart, 'billing_postcode', self::text( $cart, 'postcode', '' ) ) ),
			'categories'       => array_map( 'intval', Conditions::split( isset( $cart['categories'] ) ? $cart['categories'] : array() ) ),
			'products'         => array_map( 'intval', Conditions::split( isset( $cart['products'] ) ? $cart['products'] : array() ) ),
			'customer'         => Conditions::split( isset( $cart['customer'] ) ? $cart['customer'] : 'guest' ),
			'payment'          => self::text( $cart, 'payment', '' ),
			'shipping_methods' => Conditions::split( isset( $cart['shipping'] ) ? $cart['shipping'] : array() ),
		);
		$ctx['zone'] = self::zone( $ctx['shipping'] );
		$rules       = Rules::active();
		if ( $draft ) {
			list( $rule, $error ) = Rules::normalize( array_merge( $draft, array( 'enabled' => true ) ), 'rprueba01' );
			if ( ! $rule ) {
				return new \WP_Error( 'digitalisimo_store_rule_invalid', $error, array( 'status' => 400 ) );
			}
			$rule['name'] = '(sin guardar) ' . $rule['name'];
			$rules[]      = $rule;
		}
		$gateways = isset( $cart['gateways'] ) ? Conditions::split( $cart['gateways'] ) : array_keys( self::gateways() );
		$rates    = isset( $cart['rates'] ) ? Conditions::split( $cart['rates'] ) : array_keys( self::rates( $ctx['shipping'] ) );
		$payment  = Engine::filter( 'payment', $gateways, $rules, $ctx );
		$shipping = Engine::filter( 'shipping', $rates, $rules, $ctx );
		return array(
			'ok'       => true,
			'context'  => array( 'zone' => $ctx['zone'], 'customer' => $ctx['customer'] ),
			'payment'  => array( 'visible' => $payment['visible'], 'hidden' => $payment['hidden'], 'trace' => $payment['trace'] ),
			'shipping' => array( 'visible' => $shipping['visible'], 'hidden' => $shipping['hidden'], 'trace' => $shipping['trace'] ),
			'blocked'  => Engine::blocked( $rules, $ctx ),
		);
	}

	/** Lo que se puede elegir: formas de pago activas, envíos de cada zona, tipos de condición y operadores. */
	public static function catalog() {
		$zones = array();
		if ( class_exists( 'WC_Shipping_Zones' ) ) {
			$all = \WC_Shipping_Zones::get_zones();
			$all[] = array( 'id' => 0, 'zone_name' => 'Resto del mundo', 'shipping_methods' => ( new \WC_Shipping_Zone( 0 ) )->get_shipping_methods( true ) );
			foreach ( $all as $zone ) {
				$methods = array();
				foreach ( isset( $zone['shipping_methods'] ) ? $zone['shipping_methods'] : array() as $method ) {
					if ( is_object( $method ) && 'yes' === $method->enabled ) {
						$methods[] = array( 'id' => $method->id . ':' . $method->instance_id, 'method' => $method->id, 'title' => (string) $method->get_title() );
					}
				}
				$zones[] = array( 'id' => (int) ( isset( $zone['id'] ) ? $zone['id'] : ( isset( $zone['zone_id'] ) ? $zone['zone_id'] : 0 ) ), 'name' => (string) $zone['zone_name'], 'methods' => $methods );
			}
		}
		$types = array();
		foreach ( Conditions::types() as $type => $def ) {
			$types[ $type ] = array( 'label' => $def['label'], 'ops' => $def['ops'], 'value' => $def['value'], 'field' => ! empty( $def['field'] ), 'tax' => ! empty( $def['tax'] ) );
		}
		return array( 'gateways' => self::gateways(), 'zones' => $zones, 'condition_types' => $types );
	}

	/** Formas de pago activas: id => título. */
	public static function gateways() {
		$out = array();
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
				if ( 'yes' === $gateway->enabled ) {
					$out[ (string) $id ] = wp_strip_all_tags( (string) $gateway->get_title() );
				}
			}
		}
		return $out;
	}

	/** Envíos de la zona que toca a una dirección: id de tarifa => título. */
	private static function rates( array $address ) {
		$out = array();
		if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
			return $out;
		}
		$zone = \WC_Shipping_Zones::get_zone_matching_package( array( 'destination' => $address ) );
		foreach ( $zone ? $zone->get_shipping_methods( true ) : array() as $method ) {
			$out[ $method->id . ':' . $method->instance_id ] = (string) $method->get_title();
		}
		return $out;
	}

	private static function zone( array $address ) {
		if ( ! class_exists( 'WC_Shipping_Zones' ) || '' === $address['country'] ) {
			return -1;
		}
		$zone = \WC_Shipping_Zones::get_zone_matching_package( array( 'destination' => $address ) );
		return $zone ? (int) $zone->get_id() : -1;
	}

	private static function text( array $cart, $key, $fallback ) {
		return isset( $cart[ $key ] ) && is_scalar( $cart[ $key ] ) && '' !== trim( (string) $cart[ $key ] ) ? strtoupper( trim( (string) $cart[ $key ] ) ) : $fallback;
	}
}
