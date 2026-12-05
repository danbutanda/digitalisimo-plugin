<?php
namespace Digitalisimo\Elements\Woo\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Qué escritura de la tienda pide el segundo paso del MCP (`Digitalisimo\Elements\Mcp\Confirm`) y qué se le dice a quien
 * llama cuando IA Tools no está para decirlo con su tarjeta. Puro: sólo lee el plan del enrutador.
 *
 * La regla es la de la tarjeta del Asistente (lo que en el chat pide la casilla), copiada aquí para los sitios sin IA
 * Tools; `tests/elements-mcp-confirmar.php` las compara acción por acción:
 * - borrar (a la papelera o para siempre): productos, variaciones, categorías, etiquetas, marcas, atributos y sus
 *   valores, clases de envío, reseñas, pedidos, notas y reembolsos de un pedido, clientes, cupones, zonas y formas de
 *   envío, clases y tasas de impuesto;
 * - un lote de productos o de cupones que borra;
 * - deshacer un cambio (si fue crear algo, lo borra);
 * - registrar un reembolso (devuelva dinero o no) y marcar un pedido como reembolsado;
 * - cambiar una forma de pago (la cuenta que recibe los pagos, sus claves, sus textos), salvo sólo activarla o
 *   desactivarla.
 * Crear y cambiar lo demás va en una sola llamada, como en el chat va sin casilla.
 */
final class Delicate {
	/** Cómo se dice cada recurso que se puede borrar. */
	const WORDS = array(
		'product'              => 'el producto',
		'variation'            => 'una variación del producto',
		'category'             => 'la categoría',
		'tag'                  => 'la etiqueta',
		'brand'                => 'la marca',
		'attribute'            => 'la opción de producto',
		'attribute_term'       => 'el valor de opción',
		'shipping_class'       => 'el tipo de envío',
		'review'               => 'la reseña',
		'order'                => 'el pedido',
		'note'                 => 'una nota del pedido',
		'refund'               => 'el reembolso anotado en el pedido',
		'customer'             => 'la cuenta del cliente',
		'coupon'               => 'el cupón',
		'shipping_zone'        => 'la zona de envío',
		'shipping_zone_method' => 'una forma de envío de la zona',
		'tax_class'            => 'el tipo de impuesto',
		'tax_rate'             => 'la tasa de impuesto',
	);

	/** ¿Esta escritura pide el segundo paso? */
	public static function needs( string $tool, array $plan ): bool {
		$action   = (string) $plan['action'];
		$resource = (string) $plan['resource'];
		$body     = is_array( $plan['body'] ) ? $plan['body'] : array();
		switch ( $action ) {
			case 'delete':
			case 'undo':
				return true;
			case 'batch':
				return in_array( $tool, array( 'products', 'coupons' ), true ) && ! empty( $body['delete'] );
			case 'create':
				return 'refund' === $resource;
			case 'update':
				if ( 'order' === $resource ) {
					return isset( $body['status'] ) && is_scalar( $body['status'] ) && 'refunded' === strtolower( (string) preg_replace( '/^wc-/', '', (string) $body['status'] ) );
				}
				return 'payment_gateway' === $resource && ! ( array_key_exists( 'enabled', $body ) && 1 === count( $body ) );
		}
		return false;
	}

	/**
	 * Lo que `Confirm` necesita de esta escritura: `needs`, el texto en llano (para los sitios sin IA Tools), si se
	 * puede deshacer y lo resuelto que entra en la huella del código.
	 *
	 * @param array      $plan El plan del enrutador (con lo del registro de cambios si es un `undo`).
	 * @param array|null $who  De quién es la cuenta de un cliente: `name` y `roles`, o null.
	 */
	public static function spec( string $tool, array $plan, $who = null ): array {
		$needs = self::needs( $tool, $plan );
		$said  = $needs ? self::say( $tool, $plan, $who ) : array( '', '', '', false );
		return array(
			'needs'    => $needs,
			'text'     => $said[0],
			'final'    => $said[1],
			'label'    => $said[2],
			'undo'     => $said[3],
			'resolved' => array(
				'method' => (string) $plan['method'],
				'route'  => (string) $plan['route'],
				'query'  => $plan['query'],
				'body'   => $plan['body'],
				'change' => isset( $plan['entry'] ) && is_array( $plan['entry'] ) ? array( $plan['entry']['id'] ?? '', $plan['entry']['resource'] ?? '', $plan['entry']['action'] ?? '', $plan['entry']['item'] ?? null, $plan['entry']['parent'] ?? null ) : null,
				'who'    => $who,
			),
		);
	}

	/** @return array{0:string,1:string,2:string,3:bool} Texto, lo que no tiene vuelta atrás, la casilla y si se deshace. */
	private static function say( string $tool, array $plan, $who ): array {
		$action   = (string) $plan['action'];
		$resource = (string) $plan['resource'];
		$body     = is_array( $plan['body'] ) ? $plan['body'] : array();
		$id       = null !== $plan['id'] ? ' ' . $plan['id'] : '';
		$parent   = null !== $plan['parent'] ? (string) $plan['parent'] : '';
		if ( 'undo' === $action ) {
			return array( 'Voy a deshacer un cambio que se hizo antes en tu tienda.', 'Si ese cambio fue crear algo, al deshacerlo se borra.', 'Sí, entiendo y quiero deshacerlo.', false );
		}
		if ( 'batch' === $action ) {
			$count = is_array( $body['delete'] ?? null ) ? count( $body['delete'] ) : 0;
			$what  = 'coupons' === $tool ? ( 1 === $count ? 'un cupón' : $count . ' cupones' ) : ( 1 === $count ? 'un producto' : $count . ' productos' );
			$rest  = count( (array) ( $body['create'] ?? array() ) ) + count( (array) ( $body['update'] ?? array() ) );
			return array( 'Voy a borrar ' . $what . ' de tu tienda' . ( $rest ? ' y a crear o cambiar otros ' . $rest . ' en el mismo grupo' : '' ) . '.', 'Lo que se borra en grupo se borra para siempre: no se puede recuperar.', 'Sí, entiendo que se borra para siempre.', false );
		}
		if ( 'delete' === $action ) {
			$permanent = ! empty( $plan['query']['force'] );
			$what      = self::WORDS[ $resource ] ?? 'un elemento de tu tienda';
			if ( 'customer' === $resource && is_array( $who ) && '' !== (string) ( $who['name'] ?? '' ) ) {
				$what .= ' «' . $who['name'] . '»';
			} elseif ( in_array( $resource, array( 'note', 'refund' ), true ) ) {
				$what .= ' ' . $parent;
			} elseif ( 'variation' === $resource ) {
				$what .= ' ' . $parent . ' (la' . $id . ')';
			} else {
				$what .= $id;
			}
			return array(
				'Voy a borrar ' . $what . ' de tu tienda.',
				$permanent ? 'Se borra para siempre: no se puede recuperar.' : 'Va a la papelera: de ahí se puede recuperar.',
				$permanent ? 'Sí, entiendo que se borra para siempre.' : 'Sí, entiendo que se borra.',
				false
			);
		}
		if ( 'refund' === $resource ) {
			$amount = isset( $body['amount'] ) && is_scalar( $body['amount'] ) ? ' de $' . trim( (string) $body['amount'] ) : '';
			$money  = ! empty( $body['api_refund'] );
			return array(
				'Voy a registrar un reembolso' . $amount . ' en el pedido ' . $parent . '.',
				$money ? 'Se le devuelve el dinero al cliente por su forma de pago: eso no tiene vuelta atrás.' : 'Sólo queda anotado: no se le devuelve dinero al cliente por su forma de pago.',
				$money ? 'Sí, entiendo que se le devuelve el dinero.' : 'Sí, entiendo y quiero anotarlo.',
				false
			);
		}
		if ( 'order' === $resource ) {
			return array( 'Voy a marcar el pedido' . $id . ' como «Reembolsado».', 'Tu tienda le avisa al cliente por correo: eso no se puede deshacer.', 'Sí, entiendo que queda como reembolsado.', false );
		}
		// Una forma de pago: se dice qué datos cambian por su nombre, nunca su valor (puede ser una clave).
		$names = array();
		foreach ( $body as $key => $value ) {
			if ( 'settings' === $key && is_array( $value ) ) {
				$names = array_merge( $names, array_map( 'strval', array_keys( $value ) ) );
			} else {
				$names[] = (string) $key;
			}
		}
		$bank = in_array( 'account_details', $names, true );
		return array(
			'Voy a cambiar la forma de pago «' . trim( $id ) . '» de tu tienda' . ( $bank ? ', con la cuenta de banco que recibe los pagos' : '' ) . ( $names ? ' (datos: ' . implode( ', ', array_slice( $names, 0, 12 ) ) . ')' : '' ) . '.',
			'Cambia cómo te pagan tus clientes: revisa que la cuenta sea la tuya.',
			'Sí, revisé que la cuenta es la mía.',
			false
		);
	}
}
