<?php
/**
 * Importa las reglas de Conditional Shipping and Payments (docs/TIENDA.md §3.3): lee sus datos y escribe reglas
 * nuestras; lo suyo queda intacto (así se puede volver al original). Sólo lee su formato guardado, no usa su código.
 *
 * - Globales: la opción `wccsp_restrictions_global_settings` (payment_gateways, shipping_methods y shipping_countries,
 *   cada una con su lista de reglas).
 * - Por producto: la meta `_wccsp_restrictions` de los productos (la regla aplica cuando ese producto está en el
 *   carrito: se agrega la condición «producto en el carrito»).
 * - Cada regla importada lleva su origen (`csp:<tipo>:<n>` o `csp:p<producto>:<tipo>:<n>`): repetir la importación no
 *   duplica nada, y una corrida cortada a la mitad no deja nada a medias (se escribe todo de una vez).
 * - Lo que no tiene equivalente (condiciones de cupones, fechas, existencias, membresías, suscripciones de otros…) no
 *   se pierde en silencio: la regla entra APAGADA y la respuesta lista qué no se pudo traer, para revisarla; una regla
 *   que no se puede traer en absoluto sale en `lost` con su motivo.
 * - Límites conocidos: la idempotencia va por la posición de cada regla en el original (si se borra una de en medio y
 *   se vuelve a importar, las siguientes se toman por ya importadas); el subtotal se trae «con IVA».
 */
namespace Digitalisimo\Store\Rules;

use Digitalisimo\Store\Conditions;

defined( 'ABSPATH' ) || exit;

final class Csp_Import {
	const OPTION = 'wccsp_restrictions_global_settings';
	const META   = '_wccsp_restrictions';
	/** Productos con reglas propias que se leen por corrida (si hay más, la respuesta lo dice). */
	const PRODUCTS_MAX = 2000;

	/** ¿Hay algo que importar? */
	public static function available() {
		$global = get_option( self::OPTION, false );
		if ( is_array( $global ) && array_filter( $global ) ) {
			return true;
		}
		return (bool) self::product_ids( 1 );
	}

	/**
	 * Plan: las reglas que se crearían (y las que ya están), sin escribir nada.
	 *
	 * @return array array( 'rules' => array( regla limpia + 'notes' ), 'skipped' => n ya importadas, 'lost' => las que no
	 *               se pudieron traer con su motivo, 'truncated' => si hubo más productos con reglas de los que se leen )
	 */
	public static function plan() {
		$existing = array();
		foreach ( Rules::all() as $rule ) {
			if ( '' !== $rule['source'] ) {
				$existing[ $rule['source'] ] = true;
			}
		}
		$out     = array();
		$skipped = 0;
		$lost    = array();
		$global  = get_option( self::OPTION, array() );
		foreach ( is_array( $global ) ? $global : array() as $type => $list ) {
			foreach ( is_array( $list ) ? array_values( $list ) : array() as $n => $raw ) {
				$source = 'csp:' . self::type_key( $type ) . ':' . $n;
				if ( isset( $existing[ $source ] ) ) {
					$skipped++;
					continue;
				}
				$rule = self::convert( (string) $type, is_array( $raw ) ? $raw : array(), $source, 0 );
				if ( is_array( $rule ) ) {
					$out[] = $rule;
				} elseif ( is_string( $rule ) ) {
					$lost[] = array( 'source' => $source, 'reason' => $rule );
				}
			}
		}
		$products  = self::product_ids( self::PRODUCTS_MAX + 1 );
		$truncated = count( $products ) > self::PRODUCTS_MAX;
		foreach ( array_slice( $products, 0, self::PRODUCTS_MAX ) as $product_id ) {
			$meta = get_post_meta( $product_id, self::META, true );
			foreach ( is_array( $meta ) ? array_values( $meta ) : array() as $n => $raw ) {
				$type   = is_array( $raw ) && isset( $raw['restriction_id'] ) ? (string) $raw['restriction_id'] : '';
				$source = 'csp:p' . $product_id . ':' . self::type_key( $type ) . ':' . $n;
				if ( isset( $existing[ $source ] ) ) {
					$skipped++;
					continue;
				}
				$rule = self::convert( $type, is_array( $raw ) ? $raw : array(), $source, $product_id );
				if ( is_array( $rule ) ) {
					$out[] = $rule;
				} elseif ( is_string( $rule ) ) {
					$lost[] = array( 'source' => $source, 'reason' => $rule );
				}
			}
		}
		return array( 'rules' => $out, 'skipped' => $skipped, 'lost' => $lost, 'truncated' => $truncated );
	}

	/**
	 * Importa (o simula). Devuelve el resumen.
	 *
	 * @param bool $dry_run Sólo el plan.
	 * @return array
	 */
	public static function run( $dry_run = false ) {
		$plan  = self::plan();
		$notes = array();
		$clean = array();
		foreach ( $plan['rules'] as $rule ) {
			if ( $rule['notes'] ) {
				$notes[] = array( 'source' => $rule['source'], 'name' => $rule['name'], 'notes' => $rule['notes'] );
			}
			unset( $rule['notes'] );
			$clean[] = $rule;
		}
		$ids = $dry_run ? array() : Rules::add_many( $clean );
		return array(
			'ok'          => true,
			'dry_run'     => (bool) $dry_run,
			'created'     => $dry_run ? count( $clean ) : count( $ids ),
			'ids'         => $ids,
			'skipped'     => $plan['skipped'],
			'disabled'    => count( array_filter( $clean, function ( $rule ) { return ! $rule['enabled']; } ) ),
			'review'      => $notes,
			// Lo que no entró: reglas que no se pudieron traer, el tope de reglas y los productos sin leer.
			'lost'        => $plan['lost'],
			'not_created' => $dry_run ? 0 : count( $clean ) - count( $ids ),
			'truncated'   => $plan['truncated'],
		);
	}

	private static function type_key( $type ) {
		$map = array( 'payment_gateways' => 'pay', 'shipping_methods' => 'ship', 'shipping_countries' => 'dest' );
		return isset( $map[ $type ] ) ? $map[ $type ] : 'x';
	}

	/**
	 * Una regla del original → una nuestra (limpia, con 'notes' de lo que no se trajo), o null si no sirve de nada.
	 */
	private static function convert( $type, array $raw, $source, $product_id ) {
		$notes      = array();
		$conditions = array();
		$rule       = array( 'source' => $source, 'enabled' => ! isset( $raw['enabled'] ) || 'no' !== $raw['enabled'], 'match' => 'all' );
		switch ( $type ) {
			case 'payment_gateways':
				$rule['target'] = 'payment';
				$rule['action'] = 'hide';
				$rule['items']  = isset( $raw['gateways'] ) ? array_values( (array) $raw['gateways'] ) : array();
				break;
			case 'shipping_methods':
				$rule['target'] = 'shipping';
				$rule['action'] = 'hide';
				$items          = isset( $raw['methods'] ) ? (array) $raw['methods'] : array();
				foreach ( isset( $raw['custom_rates'] ) ? (array) $raw['custom_rates'] : array() as $rate ) {
					$items[] = $rate;
				}
				$rule['items'] = array_values( array_unique( array_map( 'strval', $items ) ) );
				break;
			case 'shipping_countries':
				$rule['target'] = 'destination';
				$rule['action'] = 'block';
				$places         = self::places( isset( $raw['countries'] ) ? (array) $raw['countries'] : array(), isset( $raw['states'] ) ? (array) $raw['states'] : array() );
				if ( ! $places ) {
					return 'Restricción de destinos sin países.';
				}
				$conditions[] = array( 'type' => 'state', 'op' => 'in', 'value' => $places, 'field' => 'shipping' );
				break;
			default:
				return sprintf( 'Tipo de regla sin equivalente: %s.', '' !== $type ? $type : 'desconocido' );
		}
		if ( 'destination' !== $rule['target'] && ! $rule['items'] ) {
			return 'La regla no elige ninguna forma de pago ni envío.';
		}
		if ( $product_id > 0 ) {
			$conditions[] = array( 'type' => 'product', 'op' => 'in', 'value' => array( $product_id ) );
		}
		foreach ( isset( $raw['conditions'] ) && is_array( $raw['conditions'] ) ? $raw['conditions'] : array() as $condition ) {
			list( $mapped, $note ) = self::condition( is_array( $condition ) ? $condition : array() );
			if ( $mapped ) {
				$conditions[] = $mapped;
			} else {
				$notes[] = $note;
			}
		}
		$rule['conditions'] = $conditions;
		$rule['message']    = isset( $raw['message'] ) && is_string( $raw['message'] ) ? wp_strip_all_tags( str_replace( array( '{product}', '{excluded_gateway}', '{excluded_method}', '{excluded_destination}', '{currency}' ), '', $raw['message'] ) ) : '';
		$label              = array( 'payment' => 'Pago', 'shipping' => 'Envío', 'destination' => 'Destino' );
		$rule['name']       = 'Importada · ' . $label[ $rule['target'] ] . ( $product_id ? ' · producto ' . $product_id : '' ) . ( ! empty( $raw['description'] ) && is_string( $raw['description'] ) ? ' · ' . wp_strip_all_tags( $raw['description'] ) : '' );
		list( $clean, $error ) = Rules::normalize( $rule );
		if ( ! $clean ) {
			// Lo que no valida (por ejemplo, una condición vacía) entra apagado sin condiciones, para revisarlo a mano.
			$notes[]            = $error;
			$rule['enabled']    = false;
			$rule['conditions'] = array();
			if ( 'destination' === $rule['target'] ) {
				return 'Destino sin condiciones válidas: ' . $error;
			}
			$rule['action']          = 'hide';
			list( $clean, $second )  = Rules::normalize( $rule );
			if ( ! $clean ) {
				return $second;
			}
		}
		if ( $notes ) {
			$clean['enabled'] = false;
		}
		$clean['notes'] = $notes;
		return $clean;
	}

	/** Países y estados del original → valores «MX:NL» o «MX:*» de la condición de estado. */
	private static function places( array $countries, array $states ) {
		$out = array();
		foreach ( $countries as $country ) {
			$country = strtoupper( (string) $country );
			if ( ! preg_match( '/^[A-Z]{2}$/', $country ) ) {
				continue;
			}
			if ( ! empty( $states[ $country ] ) && is_array( $states[ $country ] ) ) {
				foreach ( $states[ $country ] as $state ) {
					$out[] = $country . ':' . strtoupper( (string) $state );
				}
			} else {
				$out[] = $country . ':*';
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Una condición del original → array( condición nuestra, '' ) o array( null, nota ).
	 *
	 * @param array $raw Condición del original (condition_id, modifier, value…).
	 * @return array
	 */
	public static function condition( array $raw ) {
		$id       = isset( $raw['condition_id'] ) ? (string) $raw['condition_id'] : '';
		$modifier = isset( $raw['modifier'] ) ? (string) $raw['modifier'] : '';
		$value    = isset( $raw['value'] ) ? $raw['value'] : null;
		$money    = array( 'min' => 'gte', 'max' => 'lt', 'gte' => 'gte', 'gt' => 'gt', 'lte' => 'lte', 'lt' => 'lt' );
		$list     = array( 'in' => 'in', 'not-in' => 'not-in' );
		$mapped   = null;
		switch ( $id ) {
			case 'cart_total':
			case 'order_total':
			case 'cart_subtotal':
				if ( isset( $money[ $modifier ] ) ) {
					$mapped = array( 'type' => 'cart_subtotal' === $id ? 'cart_subtotal' : 'cart_total', 'op' => $money[ $modifier ], 'value' => $value );
				}
				break;
			case 'billing_postcode':
			case 'zip_code':
				if ( isset( $list[ $modifier ] ) ) {
					$mapped = array( 'type' => 'postcode', 'op' => $list[ $modifier ], 'value' => is_array( $value ) ? implode( "\n", $value ) : $value, 'field' => 'billing_postcode' === $id ? 'billing' : 'shipping' );
				}
				break;
			case 'billing_country':
			case 'shipping_country':
				if ( isset( $list[ $modifier ] ) ) {
					$mapped = array( 'type' => 'state', 'op' => $list[ $modifier ], 'value' => self::places( (array) $value, isset( $raw['states'] ) ? (array) $raw['states'] : array() ), 'field' => 'billing_country' === $id ? 'billing' : 'shipping' );
				}
				break;
			case 'category_in_cart':
				if ( isset( $list[ $modifier ] ) ) {
					$mapped = array( 'type' => 'category', 'op' => $list[ $modifier ], 'value' => (array) $value );
				}
				break;
			case 'customer_role':
				if ( isset( $list[ $modifier ] ) ) {
					$mapped = array( 'type' => 'customer', 'op' => $list[ $modifier ], 'value' => array_map( function ( $role ) { return 'role:' . $role; }, (array) $value ) );
				}
				break;
			case 'shipping_method':
				if ( isset( $list[ $modifier ] ) ) {
					$mapped = array( 'type' => 'shipping', 'op' => $list[ $modifier ], 'value' => (array) $value );
				}
				break;
		}
		if ( ! $mapped ) {
			return array( null, sprintf( 'Condición sin equivalente: %s (%s).', '' !== $id ? $id : 'desconocida', '' !== $modifier ? $modifier : 'sin operador' ) );
		}
		list( $clean, $error ) = Conditions::normalize( $mapped );
		return $clean ? array( $clean, '' ) : array( null, sprintf( 'Condición %s no válida: %s', $id, $error ) );
	}

	private static function product_ids( $limit ) {
		if ( ! function_exists( 'get_posts' ) ) {
			return array();
		}
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => array( 'product', 'product_variation' ),
					'post_status'    => 'any',
					'meta_key'       => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- sólo al importar, a mano.
					'fields'         => 'ids',
					'posts_per_page' => (int) $limit,
					'no_found_rows'  => true,
				)
			)
		);
	}
}
