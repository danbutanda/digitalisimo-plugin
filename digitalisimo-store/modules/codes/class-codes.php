<?php
/**
 * Códigos por pedido de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.1, desde la idea de Order Barcodes, con sus mismos datos):
 * un código único por pedido en la meta `_barcode_text` y la entrada o salida en `_checked_in` (`yes`/`no`), así un sitio
 * que venía del original conserva sus códigos impresos y puede volver.
 *
 * Más robusto que el original:
 * - el código es aleatorio (12 caracteres sin 0/O ni 1/I, unos 60 bits), no la hora (uniqid) que se puede adivinar;
 * - se crea una sola vez: guardar o reanudar el pedido no lo cambia, y dos peticiones a la vez no crean dos (candado y
 *   relectura de la base dentro del candado);
 * - la entrada se registra una sola vez aunque dos personas escaneen a la vez, queda en las notas del pedido y no se
 *   registra ni se completa un pedido sin pagar;
 * - el cliente sólo ve su código cuando el pedido está pagado (con cualquier forma de pago; ajustable);
 * - la búsqueda va directo a la tabla de pedidos (con o sin las tablas propias de WooCommerce).
 */
namespace Digitalisimo\Store\Codes;

use Digitalisimo\Store\Lock;

defined( 'ABSPATH' ) || exit;

final class Codes {
	const META      = '_barcode_text';
	const CHECKED   = '_checked_in';
	const OPTION    = 'digitalisimo_store_codes';
	const ALPHABET  = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
	const LENGTH    = 12;
	const DEFAULTS  = array( 'type' => 'qr', 'foreground' => '#000000', 'background' => '#ffffff', 'emails' => true, 'account' => true, 'paid_only' => true );
	const ACTIONS   = array( 'lookup', 'checkin', 'checkout', 'complete' );

	/** Ajustes del módulo (con los de fábrica para lo que falte). */
	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = self::DEFAULTS;
		$out['type']       = isset( $saved['type'] ) && in_array( $saved['type'], array( 'qr', 'code128' ), true ) ? $saved['type'] : 'qr';
		$out['foreground'] = Image::color( isset( $saved['foreground'] ) ? $saved['foreground'] : '', '#000000' );
		$out['background'] = Image::color( isset( $saved['background'] ) ? $saved['background'] : '', '#ffffff' );
		foreach ( array( 'emails', 'account', 'paid_only' ) as $key ) {
			$out[ $key ] = isset( $saved[ $key ] ) ? (bool) $saved[ $key ] : self::DEFAULTS[ $key ];
		}
		return $out;
	}

	/**
	 * Guarda los ajustes (sólo las claves conocidas; lo demás se queda).
	 *
	 * @param array $changes Claves que cambian.
	 * @param bool  $dry_run Sólo validar.
	 * @return array|\WP_Error Los ajustes resultantes.
	 */
	public static function save_settings( array $changes, $dry_run = false ) {
		$current = self::settings();
		if ( isset( $changes['type'] ) && ! in_array( $changes['type'], array( 'qr', 'code128' ), true ) ) {
			return new \WP_Error( 'digitalisimo_store_codes_type', 'type debe ser qr (código QR) o code128 (código de barras).', array( 'status' => 400 ) );
		}
		foreach ( array( 'foreground', 'background' ) as $key ) {
			if ( isset( $changes[ $key ] ) && Image::color( $changes[ $key ], '' ) === '' ) {
				return new \WP_Error( 'digitalisimo_store_codes_color', sprintf( '%s debe ser un color como #000000.', $key ), array( 'status' => 400 ) );
			}
		}
		foreach ( array_keys( self::DEFAULTS ) as $key ) {
			if ( array_key_exists( $key, $changes ) ) {
				$current[ $key ] = in_array( $key, array( 'emails', 'account', 'paid_only' ), true ) ? (bool) $changes[ $key ] : ( 'type' === $key ? $changes[ $key ] : Image::color( $changes[ $key ], self::DEFAULTS[ $key ] ) );
			}
		}
		if ( ! $dry_run ) {
			update_option( self::OPTION, $current, false );
		}
		return $current;
	}

	/** Un código nuevo al azar (no se fija si ya existe). */
	public static function random_code() {
		$code = '';
		$max  = strlen( self::ALPHABET ) - 1;
		for ( $i = 0; $i < self::LENGTH; $i++ ) {
			$code .= self::ALPHABET[ random_int( 0, $max ) ];
		}
		return $code;
	}

	/**
	 * Limpia lo que llega de un lector o de una persona: sin espacios a los lados; sólo caracteres ASCII imprimibles (el
	 * original dejaba escribir el código a mano, con espacios o puntos).
	 */
	public static function clean( $code ) {
		$code = trim( (string) $code );
		return preg_match( '/^[\x20-\x7E]{4,64}$/', $code ) ? $code : '';
	}

	/* ---------------------------------------------------------------- Base de datos */

	/** ¿Usa la tienda las tablas propias de pedidos? */
	public static function hpos() {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' ) && method_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil', 'custom_orders_table_usage_is_enabled' ) ) {
			return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		}
		return 'yes' === get_option( 'woocommerce_custom_orders_table_enabled', 'no' );
	}

	/**
	 * Pedidos con ese código (directo en la base; también los creados por el original). Distingue mayúsculas: los del
	 * original son hexadecimales en minúsculas y los nuestros, en mayúsculas.
	 *
	 * @param string $code Código.
	 * @return int[]
	 */
	public static function find_orders( $code ) {
		global $wpdb;
		$code = self::clean( $code );
		if ( '' === $code || ! is_object( $wpdb ) ) {
			return array();
		}
		if ( self::hpos() ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT m.order_id FROM {$wpdb->prefix}wc_orders_meta m INNER JOIN {$wpdb->prefix}wc_orders o ON o.id = m.order_id WHERE m.meta_key = %s AND BINARY m.meta_value = %s AND o.type = 'shop_order' AND o.status <> 'trash' LIMIT 5", self::META, $code ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND BINARY m.meta_value = %s AND p.post_type = 'shop_order' AND p.post_status <> 'trash' LIMIT 5", self::META, $code ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return array_values( array_unique( array_map( 'intval', (array) $ids ) ) );
	}

	/** El pedido de un código, o 0 (también si dos pedidos lo comparten: no se adivina cuál es). */
	public static function find_order( $code ) {
		$ids = self::find_orders( $code );
		return 1 === count( $ids ) ? $ids[0] : 0;
	}

	/**
	 * Una meta del pedido leída directo de la base (sin cachés: dentro del candado manda lo guardado).
	 *
	 * @param int    $order_id Pedido.
	 * @param string $key      Meta.
	 * @return string
	 */
	public static function stored_meta( $order_id, $key ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return '';
		}
		if ( self::hpos() ) {
			return (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->prefix}wc_orders_meta WHERE order_id = %d AND meta_key = %s ORDER BY id DESC LIMIT 1", $order_id, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1", $order_id, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Estado del pedido leído directo de la base (sin el prefijo «wc-»), o ''. */
	public static function stored_status( $order_id ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return '';
		}
		if ( self::hpos() ) {
			$status = (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}wc_orders WHERE id = %d", $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$status = (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_status FROM {$wpdb->posts} WHERE ID = %d", $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
	}

	/* ---------------------------------------------------------------- Código del pedido */

	/**
	 * El código del pedido; si no tiene, lo crea (una sola vez, aunque se llame dos veces a la vez).
	 *
	 * @param \WC_Order|int $order Pedido.
	 * @return string '' si no es un pedido o si otra petición lo está creando en este momento.
	 */
	public static function ensure( $order ) {
		$order = is_object( $order ) ? $order : ( function_exists( 'wc_get_order' ) ? wc_get_order( $order ) : null );
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) || ( method_exists( $order, 'get_type' ) && 'shop_order' !== $order->get_type() ) ) {
			return '';
		}
		$code = (string) $order->get_meta( self::META );
		$id   = (int) $order->get_id();
		if ( '' !== $code ) {
			// Una renovación o un pedido copiado de otro puede traer el código de ese otro (Suscripciones copia las metas):
			// el pedido más viejo lo conserva y éste recibe uno propio.
			$shared = self::find_orders( $code );
			if ( count( $shared ) < 2 || min( $shared ) === $id || ! in_array( $id, $shared, true ) ) {
				return $code;
			}
			$fresh = self::regenerate( $order, false );
			return is_wp_error( $fresh ) ? $code : $fresh;
		}
		$token = Lock::acquire( 'code_' . $id, 30 );
		if ( '' === $token ) {
			return '';
		}
		$code = self::stored_meta( $id, self::META );
		if ( '' === $code ) {
			for ( $try = 0; $try < 5; $try++ ) {
				$code = self::random_code();
				if ( ! self::find_orders( $code ) ) {
					break;
				}
			}
			$order->update_meta_data( self::META, $code );
			$order->save_meta_data();
		} else {
			$order->update_meta_data( self::META, $code );
		}
		Lock::release( 'code_' . $id, $token );
		return $code;
	}

	/**
	 * Cambia el código del pedido (el impreso deja de servir). Queda en las notas del pedido.
	 *
	 * @param \WC_Order $order Pedido.
	 * @return string|\WP_Error
	 */
	public static function regenerate( $order, $note = true ) {
		$id    = (int) $order->get_id();
		$token = Lock::acquire( 'code_' . $id, 30 );
		if ( '' === $token ) {
			return new \WP_Error( 'digitalisimo_store_codes_busy', 'Otra petición está cambiando este pedido: intenta de nuevo en unos segundos.', array( 'status' => 409 ) );
		}
		do {
			$code = self::random_code();
		} while ( self::find_orders( $code ) );
		$order->update_meta_data( self::META, $code );
		$order->save_meta_data();
		if ( method_exists( $order, 'add_order_note' ) ) {
			$order->add_order_note( $note ? 'Se cambió el código del pedido: el anterior ya no sirve.' : 'El pedido traía el código de otro pedido (copiado de una suscripción): recibió uno propio.' );
		}
		Lock::release( 'code_' . $id, $token );
		return $code;
	}

	/**
	 * ¿Es esta persona quien hizo el pedido? Su dueño con sesión, o quien llega con la clave del pedido (la página de
	 * gracias). La página de rastreo (sólo número y correo) no basta: el código abre la puerta.
	 */
	public static function viewer_owns( $order ) {
		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() && method_exists( $order, 'get_customer_id' ) && (int) $order->get_customer_id() > 0 && (int) $order->get_customer_id() === (int) get_current_user_id() ) {
			return true;
		}
		$key = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? (string) wp_unslash( $_GET['key'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sólo se compara.
		return '' !== $key && method_exists( $order, 'get_order_key' ) && hash_equals( (string) $order->get_order_key(), $key );
	}

	/** ¿Puede el cliente ver su código? (pagado, o siempre si el dueño lo eligió). */
	public static function visible( $order ) {
		if ( ! is_object( $order ) || ( method_exists( $order, 'get_type' ) && 'shop_order' !== $order->get_type() ) ) {
			return false;
		}
		return ! self::settings()['paid_only'] || $order->is_paid();
	}

	/** Dirección de la imagen PNG del código (para los correos). */
	public static function image_url( $code ) {
		return add_query_arg( 'digitalisimo_codigo', rawurlencode( $code ), home_url( '/' ) );
	}

	/* ---------------------------------------------------------------- Escaneo */

	/**
	 * Lo que hace el escáner (pantalla, REST y MCP) con un código.
	 *
	 * @param string $code   Código leído.
	 * @param string $action lookup (consultar), checkin (entrada), checkout (salida) o complete (completar el pedido).
	 * @return array|\WP_Error array( ok, action, result: done|already|found, message, order )
	 */
	public static function scan( $code, $action ) {
		if ( ! in_array( $action, self::ACTIONS, true ) ) {
			return new \WP_Error( 'digitalisimo_store_codes_action', 'Elige qué hacer: consultar, registrar entrada, registrar salida o completar el pedido.', array( 'status' => 400 ) );
		}
		$order_id = self::find_order( $code );
		$order    = $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		if ( ! $order ) {
			return new \WP_Error( 'digitalisimo_store_codes_unknown', 'Ese código no es de ningún pedido de esta tienda.', array( 'status' => 404 ) );
		}
		if ( 'lookup' === $action ) {
			return array( 'ok' => true, 'action' => $action, 'result' => 'found', 'message' => sprintf( 'Pedido #%s encontrado.', $order->get_order_number() ), 'order' => self::summary( $order ) );
		}
		if ( ! $order->is_paid() && ! ( 'complete' === $action && 'completed' === $order->get_status() ) ) {
			return new \WP_Error( 'digitalisimo_store_codes_unpaid', sprintf( 'El pedido #%1$s no está pagado (%2$s): no se registra nada hasta confirmar el pago.', $order->get_order_number(), self::status_label( $order->get_status() ) ), array( 'status' => 409, 'order' => self::summary( $order ) ) );
		}
		$token = Lock::acquire( 'scan_' . $order_id, 30 );
		if ( '' === $token ) {
			return new \WP_Error( 'digitalisimo_store_codes_busy', 'Alguien más está escaneando este pedido en este momento: intenta de nuevo.', array( 'status' => 409 ) );
		}
		$user   = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$who    = is_object( $user ) && ! empty( $user->display_name ) ? $user->display_name : 'el escáner';
		$result = 'done';
		if ( 'complete' === $action ) {
			// Dentro del candado manda lo guardado: otro escáner pudo completarlo después de cargar este pedido.
			$stored = self::stored_status( $order_id );
			if ( 'completed' === $order->get_status() || 'completed' === $stored ) {
				$result  = 'already';
				$message = 'Este pedido ya estaba completado.';
			} else {
				$order->update_status( 'completed', sprintf( 'Completado al escanear su código (%s).', $who ) );
				$message = 'Pedido marcado como completado.';
			}
		} else {
			$want   = 'checkin' === $action ? 'yes' : 'no';
			$stored = self::stored_meta( $order_id, self::CHECKED );
			if ( $stored === $want || ( 'no' === $want && '' === $stored ) ) {
				$result  = 'already';
				$message = 'yes' === $want ? 'Ya se había registrado la entrada de este pedido.' : 'Este pedido no tiene una entrada abierta: ya había salido (o nunca entró).';
			} else {
				$order->update_meta_data( self::CHECKED, $want );
				$order->save_meta_data();
				$order->add_order_note( sprintf( 'yes' === $want ? 'Entrada registrada al escanear su código (%s).' : 'Salida registrada al escanear su código (%s).', $who ) );
				$message = 'yes' === $want ? 'Entrada registrada.' : 'Salida registrada.';
			}
		}
		Lock::release( 'scan_' . $order_id, $token );
		$fresh = wc_get_order( $order_id );
		return array( 'ok' => true, 'action' => $action, 'result' => $result, 'message' => $message, 'order' => self::summary( $fresh ? $fresh : $order ) );
	}

	/** Lo que el escáner muestra de un pedido (sin correo, teléfono ni dirección). */
	public static function summary( $order ) {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = array( 'name' => wp_strip_all_tags( (string) $item->get_name() ), 'quantity' => (int) $item->get_quantity() );
		}
		$last    = (string) $order->get_billing_last_name();
		$checked = (string) $order->get_meta( self::CHECKED );
		return array(
			'id'           => (int) $order->get_id(),
			'number'       => (string) $order->get_order_number(),
			'status'       => (string) $order->get_status(),
			'status_label' => self::status_label( $order->get_status() ),
			'paid'         => (bool) $order->is_paid(),
			'total'        => wp_strip_all_tags( html_entity_decode( (string) $order->get_formatted_order_total(), ENT_QUOTES, 'UTF-8' ) ),
			'customer'     => trim( $order->get_billing_first_name() . ' ' . ( '' !== $last ? ( function_exists( 'mb_substr' ) ? mb_substr( $last, 0, 1 ) : substr( $last, 0, 1 ) ) . '.' : '' ) ),
			'items'        => $items,
			'checked_in'   => 'yes' === $checked ? 'dentro' : ( 'no' === $checked ? 'salió' : 'sin registrar' ),
			'payment'      => method_exists( $order, 'get_payment_method_title' ) ? wp_strip_all_tags( (string) $order->get_payment_method_title() ) : '',
		);
	}

	private static function status_label( $status ) {
		if ( function_exists( 'wc_get_order_status_name' ) ) {
			return (string) wc_get_order_status_name( $status );
		}
		return (string) $status;
	}

	/**
	 * Toma los ajustes del original (tipo y colores) la primera vez: mismo código, mismo aspecto. Un tipo que el módulo no
	 * dibuja pasa al más parecido (Data Matrix a QR; Code 39 y Code 93 a Code 128): el texto del código no cambia.
	 *
	 * @return array Lo adoptado.
	 */
	public static function adopt_original_settings() {
		if ( false !== get_option( self::OPTION, false ) ) {
			return array( 'settings' => 'kept' );
		}
		$type    = (string) get_option( 'wc_order_barcodes_type', 'code128' );
		$map     = array( 'qr' => 'qr', 'datamatrix' => 'qr', 'code128' => 'code128', 'code39' => 'code128', 'code93' => 'code128' );
		$colours = get_option( 'wc_order_barcodes_colours', array() );
		$colours = is_array( $colours ) ? $colours : array();
		$enabled = 'no' !== get_option( 'wc_order_barcodes_enable', 'yes' );
		$saved   = array(
			'type'       => isset( $map[ $type ] ) ? $map[ $type ] : 'code128',
			'foreground' => Image::color( isset( $colours['foreground'] ) ? $colours['foreground'] : '', '#000000' ),
			'background' => Image::color( isset( $colours['background'] ) ? $colours['background'] : '', '#ffffff' ),
			'emails'     => $enabled,
			'account'    => $enabled,
			// El original mostraba el código también sin pagar: se respeta al llegar (se puede cambiar en Códigos).
			'paid_only'  => false,
		);
		update_option( self::OPTION, $saved, false );
		return array( 'settings' => 'adopted', 'type' => $saved['type'], 'from_type' => $type );
	}
}
