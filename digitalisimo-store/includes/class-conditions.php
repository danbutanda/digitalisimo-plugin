<?php
/**
 * Motor de condiciones de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.2): uno solo para todos los módulos que deciden algo
 * sobre un carrito o un pedido (las reglas de pago y envío ahora; los paquetes de envío y los embudos después).
 *
 * Es puro: recibe las condiciones y un contexto ya armado (un arreglo) y devuelve si se cumplen y por qué, sin tocar
 * WordPress ni WooCommerce. Así se prueba con PHP 7.4 a 8.5 sin simular nada, y el mismo cálculo sirve para el pago,
 * para la simulación del escritorio y para la del MCP.
 *
 * Escrito por DIGITALÍSIMO (sin código de terceros). Sigue la idea de las condiciones de Conditional Shipping and
 * Payments (GPL v3) y puede leer su formato para importarlo (ver modules/rules/class-csp-import.php).
 *
 * Contexto (todas las claves son opcionales):
 * - total, total_excl, subtotal, subtotal_excl: montos del carrito con y sin IVA (números). En las reglas de pago,
 *   «total» es lo que se paga (con envío); en las de envío y destino, el de los productos tras descuentos, sin envío
 *   (WooCommerce calcula el envío antes que el total).
 * - shipping / billing: array( 'country' => 'MX', 'state' => 'NL', 'postcode' => '64000' ).
 * - zone: ID de la zona de envío del primer paquete.
 * - categories, products: IDs en el carrito (los productos incluyen el padre de cada variación).
 * - customer: array( 'guest' ) o array( 'registered', 'role:customer', … ).
 * - payment: forma de pago elegida; shipping_methods: envíos elegidos ('flat_rate', 'flat_rate:3').
 */
namespace Digitalisimo\Store;

defined( 'ABSPATH' ) || exit;

final class Conditions {
	/** Operadores de comparación de montos. */
	const MONEY_OPS = array( 'gte', 'gt', 'lte', 'lt' );
	/** Operadores de pertenencia. */
	const LIST_OPS = array( 'in', 'not-in' );

	/**
	 * Tipos de condición: etiqueta, operadores, clase de valor y si se elige la dirección (envío o facturación).
	 *
	 * @return array
	 */
	public static function types() {
		return array(
			'cart_total'    => array( 'label' => 'Total del pedido', 'ops' => self::MONEY_OPS, 'value' => 'money', 'tax' => true ),
			'cart_subtotal' => array( 'label' => 'Subtotal de productos', 'ops' => self::MONEY_OPS, 'value' => 'money', 'tax' => true ),
			'postcode'      => array( 'label' => 'Código postal', 'ops' => self::LIST_OPS, 'value' => 'postcodes', 'field' => true ),
			'state'         => array( 'label' => 'Estado o país', 'ops' => self::LIST_OPS, 'value' => 'states', 'field' => true ),
			'zone'          => array( 'label' => 'Zona de envío', 'ops' => self::LIST_OPS, 'value' => 'ids' ),
			'category'      => array( 'label' => 'Categoría en el carrito', 'ops' => array( 'in', 'not-in', 'only' ), 'value' => 'ids' ),
			'product'       => array( 'label' => 'Producto en el carrito', 'ops' => array( 'in', 'not-in', 'only' ), 'value' => 'ids' ),
			'customer'      => array( 'label' => 'Tipo de cliente', 'ops' => self::LIST_OPS, 'value' => 'customers' ),
			'payment'       => array( 'label' => 'Forma de pago elegida', 'ops' => self::LIST_OPS, 'value' => 'keys' ),
			'shipping'      => array( 'label' => 'Envío elegido', 'ops' => self::LIST_OPS, 'value' => 'keys' ),
		);
	}

	/** Texto de cada operador para las explicaciones y la pantalla. */
	public static function op_label( $op ) {
		$labels = array(
			'gte'    => 'desde',
			'gt'     => 'mayor que',
			'lte'    => 'hasta',
			'lt'     => 'menor que',
			'in'     => 'es alguno de',
			'not-in' => 'no es ninguno de',
			'only'   => 'sólo hay de',
		);
		return isset( $labels[ $op ] ) ? $labels[ $op ] : $op;
	}

	/**
	 * Limpia y valida una condición. Devuelve array( condición limpia, '' ) o array( null, motivo ).
	 *
	 * @param mixed $raw Condición tal como llega (formulario, MCP o importación).
	 * @return array
	 */
	public static function normalize( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array( null, 'Cada condición debe ser un objeto con type, op y value.' );
		}
		$types = self::types();
		$type  = isset( $raw['type'] ) && is_string( $raw['type'] ) ? $raw['type'] : '';
		if ( ! isset( $types[ $type ] ) ) {
			return array( null, sprintf( 'Tipo de condición desconocido: «%s». Usa: %s.', $type, implode( ', ', array_keys( $types ) ) ) );
		}
		$def = $types[ $type ];
		$op  = isset( $raw['op'] ) && is_string( $raw['op'] ) ? $raw['op'] : '';
		if ( ! in_array( $op, $def['ops'], true ) ) {
			return array( null, sprintf( '%s: operador «%s» no válido. Usa: %s.', $def['label'], $op, implode( ', ', $def['ops'] ) ) );
		}
		$clean = array( 'type' => $type, 'op' => $op );
		$value = isset( $raw['value'] ) ? $raw['value'] : null;
		switch ( $def['value'] ) {
			case 'money':
				if ( is_string( $value ) ) {
					$value = str_replace( array( '$', ',', ' ' ), '', $value );
				}
				if ( ! is_numeric( $value ) || (float) $value < 0 ) {
					return array( null, sprintf( '%s: el monto debe ser un número mayor o igual a cero.', $def['label'] ) );
				}
				$clean['value'] = round( (float) $value, 2 );
				$tax            = isset( $raw['tax'] ) && is_string( $raw['tax'] ) ? $raw['tax'] : 'incl';
				if ( ! in_array( $tax, array( 'incl', 'excl' ), true ) ) {
					return array( null, sprintf( '%s: «tax» debe ser incl (con IVA) o excl (sin IVA).', $def['label'] ) );
				}
				$clean['tax'] = $tax;
				break;
			case 'postcodes':
				list( $patterns, $bad ) = self::parse_postcodes( $value );
				if ( $bad ) {
					return array( null, sprintf( 'Código postal: no entiendo «%s». Usa códigos (64000), rangos (64000-64999) o prefijos (64*).', implode( '», «', array_slice( $bad, 0, 5 ) ) ) );
				}
				if ( ! $patterns ) {
					return array( null, 'Código postal: falta al menos un código, rango o prefijo.' );
				}
				$clean['value'] = $patterns;
				break;
			case 'states':
				$list = array();
				foreach ( self::split( $value ) as $item ) {
					$item = strtoupper( $item );
					if ( preg_match( '/^[A-Z]{2}$/', $item ) ) {
						$item .= ':*';
					}
					if ( ! preg_match( '/^[A-Z]{2}:(\*|[A-Z0-9-]{1,10})$/', $item ) ) {
						return array( null, sprintf( 'Estado: no entiendo «%s». Usa país:estado (MX:NL), o el país solo (MX) para todo el país.', $item ) );
					}
					$list[] = $item;
				}
				if ( ! $list ) {
					return array( null, 'Estado o país: falta al menos uno.' );
				}
				$clean['value'] = array_values( array_unique( $list ) );
				break;
			case 'ids':
				$list = array();
				foreach ( self::split( $value ) as $item ) {
					if ( ! preg_match( '/^\d{1,19}$/', (string) $item ) ) {
						return array( null, sprintf( '%s: «%s» no es un ID.', $def['label'], $item ) );
					}
					$list[] = (int) $item;
				}
				if ( ! $list ) {
					return array( null, sprintf( '%s: falta al menos uno.', $def['label'] ) );
				}
				$clean['value'] = array_values( array_unique( $list ) );
				break;
			case 'customers':
				$list = array();
				foreach ( self::split( $value ) as $item ) {
					$item = strtolower( $item );
					if ( ! preg_match( '/^(guest|registered|role:[a-z0-9_-]{1,60})$/', $item ) ) {
						return array( null, sprintf( 'Tipo de cliente: no entiendo «%s». Usa guest (sin cuenta), registered (con cuenta) o role:<rol>.', $item ) );
					}
					$list[] = $item;
				}
				if ( ! $list ) {
					return array( null, 'Tipo de cliente: falta al menos uno.' );
				}
				$clean['value'] = array_values( array_unique( $list ) );
				break;
			default:
				$list = array();
				foreach ( self::split( $value ) as $item ) {
					if ( ! preg_match( '/^[A-Za-z0-9_.:-]{1,100}$/', $item ) ) {
						return array( null, sprintf( '%s: «%s» no es un identificador válido.', $def['label'], $item ) );
					}
					$list[] = $item;
				}
				if ( ! $list ) {
					return array( null, sprintf( '%s: falta al menos uno.', $def['label'] ) );
				}
				$clean['value'] = array_values( array_unique( $list ) );
		}
		if ( ! empty( $def['field'] ) ) {
			$field = isset( $raw['field'] ) && is_string( $raw['field'] ) ? $raw['field'] : 'shipping';
			if ( ! in_array( $field, array( 'shipping', 'billing' ), true ) ) {
				return array( null, sprintf( '%s: «field» debe ser shipping (envío) o billing (facturación).', $def['label'] ) );
			}
			$clean['field'] = $field;
		}
		return array( $clean, '' );
	}

	/**
	 * Lista de valores desde un arreglo o un texto pegado (comas, punto y coma, espacios o renglones).
	 *
	 * @param mixed $value Valor.
	 * @return string[]
	 */
	public static function split( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			$value = array( (string) $value );
		}
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\s,;]+/', $value );
		}
		$out = array();
		foreach ( is_array( $value ) ? $value : array() as $item ) {
			if ( is_int( $item ) ) {
				$item = (string) $item;
			}
			if ( ! is_string( $item ) ) {
				continue;
			}
			$item = trim( $item );
			if ( '' !== $item ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * Códigos postales pegados → patrones: exactos («64000»), rangos numéricos («64000-64999» o «64000...64999») y
	 * prefijos («64*»). Devuelve array( patrones, no entendidos ).
	 *
	 * @param mixed $value Arreglo o texto.
	 * @return array
	 */
	public static function parse_postcodes( $value ) {
		if ( is_string( $value ) ) {
			// Los rangos con espacios alrededor del guion o de los puntos se juntan antes de separar.
			$value = preg_replace( '/\s*(\.\.\.|…|-)\s*/u', '$1', $value );
			$value = preg_split( '/[\s,;]+/', $value );
		}
		$patterns = array();
		$bad      = array();
		foreach ( self::split( $value ) as $item ) {
			$item = strtoupper( str_replace( '…', '...', $item ) );
			if ( preg_match( '/^(\d{1,10})(?:-|\.\.\.)(\d{1,10})$/', $item, $m ) ) {
				$low  = (int) $m[1];
				$high = (int) $m[2];
				if ( $low > $high || strlen( $m[1] ) !== strlen( $m[2] ) ) {
					$bad[] = $item;
					continue;
				}
				$patterns[] = $m[1] . '-' . $m[2];
			} elseif ( preg_match( '/^[A-Z0-9]{1,10}\*$/', $item ) || preg_match( '/^[A-Z0-9]{2,10}$/', $item ) ) {
				$patterns[] = $item;
			} else {
				$bad[] = $item;
			}
		}
		return array( array_values( array_unique( $patterns ) ), $bad );
	}

	/**
	 * ¿El código postal cae en alguno de los patrones?
	 *
	 * @param string   $postcode Código del cliente.
	 * @param string[] $patterns Patrones ya limpios.
	 * @return bool
	 */
	public static function postcode_matches( $postcode, array $patterns ) {
		$postcode = strtoupper( preg_replace( '/\s+/', '', (string) $postcode ) );
		if ( '' === $postcode ) {
			return false;
		}
		foreach ( $patterns as $pattern ) {
			$pattern = (string) $pattern;
			if ( preg_match( '/^(\d+)-(\d+)$/', $pattern, $m ) ) {
				if ( ctype_digit( $postcode ) && strlen( $postcode ) === strlen( $m[1] ) && (int) $postcode >= (int) $m[1] && (int) $postcode <= (int) $m[2] ) {
					return true;
				}
			} elseif ( '*' === substr( $pattern, -1 ) ) {
				if ( 0 === strpos( $postcode, substr( $pattern, 0, -1 ) ) ) {
					return true;
				}
			} elseif ( $postcode === $pattern ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Evalúa una condición limpia contra el contexto. Devuelve array( se cumple, explicación ).
	 *
	 * @param array $condition Condición limpia.
	 * @param array $ctx       Contexto.
	 * @return array
	 */
	public static function check( array $condition, array $ctx ) {
		$types = self::types();
		$type  = $condition['type'];
		$label = isset( $types[ $type ] ) ? $types[ $type ]['label'] : $type;
		$op    = $condition['op'];
		$value = $condition['value'];
		switch ( $type ) {
			case 'cart_total':
			case 'cart_subtotal':
				$key    = 'cart_total' === $type ? 'total' : 'subtotal';
				$key   .= ( isset( $condition['tax'] ) && 'excl' === $condition['tax'] ) ? '_excl' : '';
				$amount = isset( $ctx[ $key ] ) ? (float) $ctx[ $key ] : 0.0;
				$ok     = self::compare( $amount, $op, (float) $value );
				$tax    = ( isset( $condition['tax'] ) && 'excl' === $condition['tax'] ) ? ' sin IVA' : '';
				return array( $ok, sprintf( '%s%s es %s; la condición pide %s %s', $label, $tax, self::money( $amount ), self::op_label( $op ), self::money( (float) $value ) ) );
			case 'postcode':
				$postcode = self::address( $ctx, $condition['field'], 'postcode' );
				$in       = self::postcode_matches( $postcode, $value );
				return array( 'in' === $op ? $in : ! $in, sprintf( 'Código postal %s «%s» %s %s', 'billing' === $condition['field'] ? 'de facturación' : 'de envío', $postcode, $in ? 'está en' : 'no está en', implode( ', ', $value ) ) );
			case 'state':
				$country = strtoupper( self::address( $ctx, $condition['field'], 'country' ) );
				$state   = strtoupper( self::address( $ctx, $condition['field'], 'state' ) );
				$in      = '' !== $country && ( in_array( $country . ':*', $value, true ) || ( '' !== $state && in_array( $country . ':' . $state, $value, true ) ) );
				return array( 'in' === $op ? $in : ! $in, sprintf( 'Estado %s %s:%s %s %s', 'billing' === $condition['field'] ? 'de facturación' : 'de envío', $country, $state, $in ? 'está en' : 'no está en', implode( ', ', $value ) ) );
			case 'zone':
				$zone = isset( $ctx['zone'] ) ? (int) $ctx['zone'] : -1;
				$in   = in_array( $zone, array_map( 'intval', $value ), true );
				return array( 'in' === $op ? $in : ! $in, sprintf( 'Zona de envío %d %s %s', $zone, $in ? 'está en' : 'no está en', implode( ', ', $value ) ) );
			case 'category':
			case 'product':
				$have = isset( $ctx[ 'category' === $type ? 'categories' : 'products' ] ) ? array_map( 'intval', (array) $ctx[ 'category' === $type ? 'categories' : 'products' ] ) : array();
				$hit  = array_values( array_intersect( $have, array_map( 'intval', $value ) ) );
				if ( 'only' === $op ) {
					$ok = $have && ! array_diff( $have, array_map( 'intval', $value ) );
					return array( $ok, sprintf( '%s: %s', $label, $ok ? 'todo el carrito es de esa lista' : 'hay algo fuera de la lista' ) );
				}
				return array( 'in' === $op ? (bool) $hit : ! $hit, sprintf( '%s: %s', $label, $hit ? 'hay ' . implode( ', ', $hit ) : 'ninguno de ' . implode( ', ', $value ) ) );
			case 'customer':
				$have = isset( $ctx['customer'] ) ? (array) $ctx['customer'] : array( 'guest' );
				$hit  = array_values( array_intersect( $have, $value ) );
				return array( 'in' === $op ? (bool) $hit : ! $hit, sprintf( 'Cliente %s', $hit ? 'es ' . implode( ', ', $hit ) : 'no es ' . implode( ', ', $value ) ) );
			case 'payment':
				$chosen = isset( $ctx['payment'] ) ? (string) $ctx['payment'] : '';
				$in     = '' !== $chosen && in_array( $chosen, $value, true );
				return array( 'in' === $op ? $in : ! $in, sprintf( 'Forma de pago elegida «%s» %s %s', $chosen, $in ? 'está en' : 'no está en', implode( ', ', $value ) ) );
			case 'shipping':
				$chosen = isset( $ctx['shipping_methods'] ) ? (array) $ctx['shipping_methods'] : array();
				$in     = false;
				foreach ( $chosen as $rate ) {
					if ( self::item_matches( (string) $rate, $value ) ) {
						$in = true;
					}
				}
				return array( 'in' === $op ? $in : ! $in, sprintf( 'Envío elegido «%s» %s %s', implode( ', ', $chosen ), $in ? 'está en' : 'no está en', implode( ', ', $value ) ) );
		}
		return array( false, 'Condición desconocida' );
	}

	/**
	 * Evalúa un grupo: todas (all) o alguna (any). Sin condiciones, se cumple siempre.
	 *
	 * @param array  $conditions Condiciones limpias.
	 * @param string $match      all o any.
	 * @param array  $ctx        Contexto.
	 * @return array array( 'match' => bool, 'details' => array( array( 'type', 'ok', 'why' ) ) )
	 */
	public static function evaluate( array $conditions, $match, array $ctx ) {
		$details = array();
		$oks     = array();
		foreach ( $conditions as $condition ) {
			list( $ok, $why ) = self::check( $condition, $ctx );
			$details[]        = array( 'type' => $condition['type'], 'ok' => $ok, 'why' => $why );
			$oks[]            = $ok;
		}
		if ( ! $oks ) {
			return array( 'match' => true, 'details' => array() );
		}
		$result = 'any' === $match ? in_array( true, $oks, true ) : ! in_array( false, $oks, true );
		return array( 'match' => $result, 'details' => $details );
	}

	/**
	 * ¿Un método (pago o envío) coincide con la lista? Cada elemento de la lista puede ser:
	 * - el ID exacto («flat_rate:3», «table_rate:3:1», «skydropx:5_fedex_express»);
	 * - el método, que abarca todas sus instancias («flat_rate» → «flat_rate:3»);
	 * - una instancia, que abarca las tarifas que genera («skydropx:5» → «skydropx:5_fedex_express», «table_rate:3» →
	 *   «table_rate:3:1»);
	 * - un comodín con «*» («*fedex*»), como los admitía el plugin original.
	 *
	 * @param string   $id    ID del método o de la tarifa.
	 * @param string[] $items Lista de la regla.
	 * @return bool
	 */
	public static function item_matches( $id, array $items ) {
		$id = (string) $id;
		foreach ( $items as $item ) {
			$item = (string) $item;
			if ( '' === $item ) {
				continue;
			}
			if ( $id === $item || 0 === strpos( $id, $item . ':' ) ) {
				return true;
			}
			if ( false !== strpos( $item, ':' ) && 0 === strpos( $id, $item . '_' ) ) {
				return true;
			}
			if ( false !== strpos( $item, '*' ) && preg_match( '/^' . str_replace( '\\*', '.*', preg_quote( $item, '/' ) ) . '$/', $id ) ) {
				return true;
			}
		}
		return false;
	}

	private static function compare( $amount, $op, $limit ) {
		$amount = round( $amount, 2 );
		$limit  = round( $limit, 2 );
		switch ( $op ) {
			case 'gte':
				return $amount >= $limit;
			case 'gt':
				return $amount > $limit;
			case 'lte':
				return $amount <= $limit;
			case 'lt':
				return $amount < $limit;
		}
		return false;
	}

	private static function address( array $ctx, $field, $key ) {
		$own = isset( $ctx[ $field ][ $key ] ) ? trim( (string) $ctx[ $field ][ $key ] ) : '';
		if ( '' === $own && 'shipping' === $field && isset( $ctx['billing'][ $key ] ) ) {
			// Sin dirección de envío distinta, el envío va a la de facturación.
			return trim( (string) $ctx['billing'][ $key ] );
		}
		return $own;
	}

	private static function money( $amount ) {
		return '$' . number_format( (float) $amount, 2, '.', ',' );
	}
}
