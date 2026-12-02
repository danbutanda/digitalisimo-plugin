<?php
/**
 * Campañas de cupones: la taxonomía `coupon_campaign` sobre los cupones (la misma del original), sus fechas y su límite de
 * usos, y lo que se anota al pagarse un pedido (como el original, para que volver a él no pierda nada).
 *
 * Fechas y límite (lo nuevo, en metas propias del término):
 * - `_digitalisimo_campaign_start` y `_end` (AAAA-MM-DD, en la zona horaria del sitio, los dos días incluidos): fuera de
 *   ellas, los cupones de la campaña no valen (en el carrito, el pago clásico y el de bloques);
 * - `_digitalisimo_campaign_limit`: cuántos pedidos pueden usar cupones de la campaña, entre todos sus cupones (0 = sin
 *   límite); `_digitalisimo_campaign_used` lleva la cuenta.
 *
 * La cuenta es a prueba de carreras (revisión de dinero): cada pedido la toma con un UPDATE condicionado
 * (`used = used + 1 WHERE used < límite`) al crearse, antes de pagar; si dos clientes van por el último uso a la vez, uno
 * entra y el otro recibe «ya se agotó» y no puede pagar (en el pago clásico su pedido no se crea; en el de bloques su
 * borrador se queda sin pagar). Cada pedido recuerda qué campañas tomó
 * (`_digitalisimo_campaigns_claimed`), así que reintentar el pago no cuenta dos veces; al cancelarse, fallar o ir a la
 * papelera la devuelve, y si vuelve de ahí la toma otra vez. Igual que los usos de cupones de WooCommerce, un pedido
 * pendiente o en espera (OXXO) cuenta mientras no se cancele.
 */
namespace Digitalisimo\Store\Campaigns;

use Digitalisimo\Store\Lock;

defined( 'ABSPATH' ) || exit;

final class Campaigns {
	const TAX       = 'coupon_campaign';
	const START     = '_digitalisimo_campaign_start';
	const END       = '_digitalisimo_campaign_end';
	const LIMIT     = '_digitalisimo_campaign_limit';
	const USED      = '_digitalisimo_campaign_used';
	const CLAIMED   = '_digitalisimo_campaigns_claimed';
	const PROCESSED = '_coupons_processed';
	const SHORTCODE = 'digitalisimo_info_cupon';
	/** Estados en los que un pedido no ocupa un uso (los mismos de WooCommerce para los usos de cupones). */
	const INVALID = array( 'cancelled', 'failed', 'trash' );
	/** Horas que un pedido pendiente o en espera aparta su uso (opción `digitalisimo_store_campaigns_hold_hours`, 72 de fábrica). */
	const HOLD_HOURS = 72;
	const HOLD_OPTION = 'digitalisimo_store_campaigns_hold_hours';
	/** Vencimiento de pago del pedido (marca de tiempo) si la pasarela o un plugin lo deja: manda sobre las horas. */
	const PAYMENT_EXPIRES = '_digitalisimo_payment_expires';
	/** El pedido soltó su uso por viejo (se anota para saberlo si después se paga). */
	const RELEASED = '_digitalisimo_campaigns_released';
	/** Tarea programada (cada hora) que suelta los usos de pendientes viejos. */
	const EXPIRE_HOOK = 'digitalisimo_store_campaigns_expire';

	/** @var bool */
	private static $initialized = false;

	/**
	 * @var array Campañas cuyo uso tomó un pedido en ESTA petición (el pago de bloques vuelve a validar los cupones
	 * después de tomarlo: ese uso es de este mismo cliente y no cuenta contra él).
	 */
	private static $taken_now = array();

	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;
		add_filter( 'woocommerce_coupon_is_valid', array( __CLASS__, 'valid' ), 20, 3 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'classic_claim' ), 20, 2 );
		add_action( 'woocommerce_checkout_order_exception', array( __CLASS__, 'release_order' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'blocks_claim' ), 20, 2 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'status_changed' ), 20, 4 );
		add_action( 'woocommerce_trash_order', array( __CLASS__, 'release_order' ) );
		add_action( 'woocommerce_untrash_order', array( __CLASS__, 'untrashed' ) );
		add_action( 'woocommerce_before_delete_order', array( __CLASS__, 'deleted' ), 10, 2 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'save_usage_data' ), 20, 1 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'save_usage_data' ), 20, 1 );
		// Sin las tablas propias de pedidos, la papelera y el borrado de WordPress (revisión crítica M2).
		add_action( 'trashed_post', array( __CLASS__, 'legacy_trashed' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'legacy_untrashed' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'legacy_deleted' ) );
		// Los pendientes viejos sueltan su uso (M1).
		add_action( self::EXPIRE_HOOK, array( __CLASS__, 'expire_holds' ) );
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( self::EXPIRE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::EXPIRE_HOOK );
		}
		if ( function_exists( 'add_shortcode' ) ) {
			add_shortcode( self::SHORTCODE, array( __CLASS__, 'coupon_info' ) );
			add_shortcode( 'coupon_info', array( __CLASS__, 'coupon_info' ) );
		}
	}

	/** Para las pruebas. */
	public static function reset() {
		self::$initialized = false;
		self::$taken_now   = array();
	}

	/** La taxonomía, como la del original (sus términos y los cupones que los usan son los mismos). */
	public static function register() {
		if ( ! function_exists( 'register_taxonomy' ) || ( function_exists( 'taxonomy_exists' ) && taxonomy_exists( self::TAX ) ) ) {
			return;
		}
		register_taxonomy(
			self::TAX,
			'shop_coupon',
			array(
				'public'            => false,
				'show_ui'           => true,
				'show_in_menu'      => false,
				'show_in_nav_menus' => false,
				'show_admin_column' => true,
				'hierarchical'      => true,
				'rewrite'           => false,
				'labels'            => array(
					'name'          => __( 'Campañas de cupones', 'digitalisimo-store' ),
					'singular_name' => __( 'Campaña', 'digitalisimo-store' ),
					'search_items'  => __( 'Buscar campañas', 'digitalisimo-store' ),
					'all_items'     => __( 'Todas las campañas', 'digitalisimo-store' ),
					'edit_item'     => __( 'Editar campaña', 'digitalisimo-store' ),
					'update_item'   => __( 'Guardar campaña', 'digitalisimo-store' ),
					'add_new_item'  => __( 'Agregar campaña', 'digitalisimo-store' ),
					'new_item_name' => __( 'Nombre de la campaña', 'digitalisimo-store' ),
					'menu_name'     => __( 'Campañas de cupones', 'digitalisimo-store' ),
					'back_to_items' => __( '← Volver a las campañas', 'digitalisimo-store' ),
				),
				'capabilities'      => array(
					'manage_terms' => 'manage_woocommerce',
					'edit_terms'   => 'manage_woocommerce',
					'delete_terms' => 'manage_woocommerce',
					'assign_terms' => 'edit_shop_coupons',
				),
			)
		);
	}

	/* ---------------------------------------------------------------- Ajustes de la campaña */

	/**
	 * Fechas, límite y usos de una campaña.
	 *
	 * @param int $term_id Campaña.
	 * @return array{start: string, end: string, limit: int, used: int}
	 */
	public static function settings( $term_id ) {
		$term_id = (int) $term_id;
		return array(
			'start' => (string) get_term_meta( $term_id, self::START, true ),
			'end'   => (string) get_term_meta( $term_id, self::END, true ),
			'limit' => max( 0, (int) get_term_meta( $term_id, self::LIMIT, true ) ),
			'used'  => self::used( $term_id ),
		);
	}

	/** Usos tomados, leídos directo de la base (sin cachés). */
	public static function used( $term_id ) {
		global $wpdb;
		if ( is_object( $wpdb ) && method_exists( $wpdb, 'get_var' ) && isset( $wpdb->termmeta ) ) {
			return max( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s LIMIT 1", (int) $term_id, self::USED ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return max( 0, (int) get_term_meta( (int) $term_id, self::USED, true ) );
	}

	/**
	 * Cambia fechas y límite de una campaña.
	 *
	 * @param int   $term_id Campaña.
	 * @param array $data    start, end (AAAA-MM-DD o ''), limit (0 = sin límite).
	 * @param bool  $dry     Sólo validar.
	 * @return array|\WP_Error Los ajustes como quedan.
	 */
	public static function save_settings( $term_id, array $data, $dry = false ) {
		$term_id = (int) $term_id;
		$current = self::settings( $term_id );
		$next    = $current;
		foreach ( array( 'start', 'end' ) as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$value = trim( (string) $data[ $key ] );
				if ( '' !== $value && ! self::is_date( $value ) ) {
					return new \WP_Error( 'digitalisimo_store_campaign_date', sprintf( '%s debe ser una fecha AAAA-MM-DD (o vacío).', 'start' === $key ? 'La fecha de inicio' : 'La fecha de fin' ), array( 'status' => 400 ) );
				}
				$next[ $key ] = $value;
			}
		}
		if ( '' !== $next['start'] && '' !== $next['end'] && $next['end'] < $next['start'] ) {
			return new \WP_Error( 'digitalisimo_store_campaign_dates', 'La fecha de fin no puede ser antes que la de inicio.', array( 'status' => 400 ) );
		}
		if ( array_key_exists( 'limit', $data ) ) {
			if ( ! is_numeric( $data['limit'] ) || (int) $data['limit'] < 0 || (int) $data['limit'] > 10000000 ) {
				return new \WP_Error( 'digitalisimo_store_campaign_limit', 'El límite es un número de pedidos (0 = sin límite).', array( 'status' => 400 ) );
			}
			$next['limit'] = (int) $data['limit'];
		}
		if ( ! $dry ) {
			foreach ( array( 'start' => self::START, 'end' => self::END, 'limit' => self::LIMIT ) as $key => $meta ) {
				if ( '' === (string) $next[ $key ] || ( 'limit' === $key && 0 === $next[ $key ] ) ) {
					delete_term_meta( $term_id, $meta );
				} else {
					update_term_meta( $term_id, $meta, $next[ $key ] );
				}
			}
			if ( '' === (string) get_term_meta( $term_id, self::USED, true ) ) {
				add_term_meta( $term_id, self::USED, 0, true );
			}
		}
		$next['used'] = self::used( $term_id );
		return $next;
	}

	private static function is_date( $value ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/** Hoy, en la zona horaria del sitio. */
	public static function today() {
		return function_exists( 'wp_date' ) ? (string) wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	}

	/**
	 * Por qué los cupones de una campaña no valen hoy, o ''.
	 *
	 * @param int $term_id Campaña.
	 * @param int $own     Usos que ya son de este mismo cliente (su pedido por pagar): no cuentan contra él.
	 * @return string not_started, ended, exhausted o ''.
	 */
	public static function status( $term_id, $own = 0 ) {
		$s     = self::settings( $term_id );
		$today = self::today();
		if ( '' !== $s['start'] && $today < $s['start'] ) {
			return 'not_started';
		}
		if ( '' !== $s['end'] && $today > $s['end'] ) {
			return 'ended';
		}
		if ( $s['limit'] > 0 && $s['used'] - $own >= $s['limit'] ) {
			return 'exhausted';
		}
		return '';
	}

	/** El ID de un cupón (de su objeto, su ID o su código). */
	private static function coupon_id( $coupon ) {
		if ( is_object( $coupon ) && method_exists( $coupon, 'get_id' ) ) {
			return (int) $coupon->get_id();
		}
		if ( is_numeric( $coupon ) ) {
			return (int) $coupon;
		}
		return is_string( $coupon ) && function_exists( 'wc_get_coupon_id_by_code' ) ? (int) wc_get_coupon_id_by_code( $coupon ) : 0;
	}

	/**
	 * Campañas de un cupón.
	 *
	 * @param mixed $coupon Cupón (objeto, ID o código).
	 * @return int[]
	 */
	public static function campaigns_of( $coupon ) {
		$id = self::coupon_id( $coupon );
		if ( ! $id || ! function_exists( 'wp_get_object_terms' ) ) {
			return array();
		}
		$terms = wp_get_object_terms( $id, self::TAX, array( 'fields' => 'ids' ) );
		return is_array( $terms ) ? array_values( array_unique( array_map( 'intval', $terms ) ) ) : array();
	}

	/** Campañas de los cupones de un pedido. */
	public static function campaigns_of_order( $order ) {
		$out = array();
		foreach ( (array) $order->get_coupon_codes() as $code ) {
			$out = array_merge( $out, self::campaigns_of( (string) $code ) );
		}
		return array_values( array_unique( $out ) );
	}

	/** Usos ya tomados por el pedido que este cliente tiene por pagar (pago clásico o de bloques), por campaña. */
	private static function session_claims() {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return array();
		}
		$out = array();
		foreach ( array( 'order_awaiting_payment', 'store_api_draft_order' ) as $key ) {
			$id    = absint( WC()->session->get( $key ) );
			$order = $id && function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
			if ( $order ) {
				foreach ( (array) $order->get_meta( self::CLAIMED ) as $term ) {
					$out[ (int) $term ] = 1;
				}
			}
			// Lo que ese mismo pedido tomó en esta petición y todavía no se guarda (el pago de bloques valida antes de guardar).
			foreach ( self::$taken_now as $term => $order_id ) {
				if ( $id && $order_id === $id ) {
					$out[ (int) $term ] = 1;
				}
			}
		}
		return $out;
	}

	/** El texto para el cliente. */
	private static function message( $status, $code, $term_id ) {
		$s    = self::settings( $term_id );
		$date = function ( $ymd ) {
			$time = strtotime( $ymd . ' 12:00:00' );
			return function_exists( 'date_i18n' ) ? date_i18n( (string) get_option( 'date_format', 'Y-m-d' ), $time ) : $ymd;
		};
		if ( 'not_started' === $status ) {
			return sprintf( __( 'El cupón «%1$s» es de una promoción que empieza el %2$s.', 'digitalisimo-store' ), $code, $date( $s['start'] ) );
		}
		if ( 'ended' === $status ) {
			return sprintf( __( 'La promoción del cupón «%1$s» terminó el %2$s.', 'digitalisimo-store' ), $code, $date( $s['end'] ) );
		}
		return sprintf( __( 'La promoción del cupón «%s» ya se agotó.', 'digitalisimo-store' ), $code );
	}

	/**
	 * `woocommerce_coupon_is_valid`: fuera de fechas o agotada, el cupón no vale (WooCommerce muestra el motivo).
	 *
	 * @throws \Exception Con el motivo.
	 */
	public static function valid( $valid, $coupon, $discounts = null ) {
		if ( ! $valid || ! is_object( $coupon ) ) {
			return $valid;
		}
		$own = null;
		foreach ( self::campaigns_of( $coupon ) as $term_id ) {
			$s = self::settings( $term_id );
			if ( $s['limit'] > 0 && null === $own ) {
				$own = self::session_claims();
			}
			$status = self::status( $term_id, isset( $own[ $term_id ] ) ? 1 : 0 );
			if ( '' !== $status ) {
				throw new \Exception( esc_html( self::message( $status, method_exists( $coupon, 'get_code' ) ? $coupon->get_code() : '', $term_id ) ), 100 );
			}
		}
		return $valid;
	}

	/* ---------------------------------------------------------------- La cuenta de usos */

	/**
	 * Toma un uso de la campaña: con límite, sólo si queda (atómico en la base).
	 *
	 * @param int  $term_id Campaña.
	 * @param bool $strict  Respetar el límite (false: volver a tomar el de un pedido que regresa de cancelado).
	 * @return bool
	 */
	public static function take( $term_id, $strict = true ) {
		global $wpdb;
		$term_id = (int) $term_id;
		if ( '' === (string) get_term_meta( $term_id, self::USED, true ) ) {
			add_term_meta( $term_id, self::USED, 0, true );
		}
		$limit = max( 0, (int) get_term_meta( $term_id, self::LIMIT, true ) );
		if ( $strict && $limit > 0 ) {
			$done = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->termmeta} SET meta_value = meta_value + 1 WHERE term_id = %d AND meta_key = %s AND meta_value + 0 < %d", $term_id, self::USED, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$done = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->termmeta} SET meta_value = meta_value + 1 WHERE term_id = %d AND meta_key = %s", $term_id, self::USED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $term_id, 'term_meta' );
		}
		return (int) $done > 0;
	}

	/** Devuelve un uso (nunca baja de 0). */
	public static function give_back( $term_id ) {
		global $wpdb;
		$term_id = (int) $term_id;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->termmeta} SET meta_value = meta_value - 1 WHERE term_id = %d AND meta_key = %s AND meta_value + 0 > 0", $term_id, self::USED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $term_id, 'term_meta' );
		}
	}

	/**
	 * El pedido toma un uso de cada campaña de sus cupones (una sola vez: recuerda cuáles tomó) y devuelve los de campañas
	 * cuyos cupones ya no trae. No guarda el pedido (quien llama lo guarda).
	 *
	 * @param \WC_Order $order  Pedido.
	 * @param bool      $strict Respetar los límites.
	 * @throws \Exception Si una campaña se agotó (los usos tomados en esta llamada se devuelven).
	 */
	public static function claim( $order, $strict = true ) {
		$claimed = array_map( 'intval', (array) $order->get_meta( self::CLAIMED ) );
		$claimed = array_values( array_filter( $claimed ) );
		$wanted  = self::campaigns_of_order( $order );
		$taken   = array();
		foreach ( $wanted as $term_id ) {
			if ( in_array( $term_id, $claimed, true ) ) {
				continue;
			}
			if ( ! self::take( $term_id, $strict ) ) {
				foreach ( $taken as $back ) {
					self::give_back( $back );
				}
				$code = '';
				foreach ( (array) $order->get_coupon_codes() as $candidate ) {
					if ( in_array( $term_id, self::campaigns_of( (string) $candidate ), true ) ) {
						$code = (string) $candidate;
						break;
					}
				}
				throw new \Exception( esc_html( self::message( 'exhausted', $code, $term_id ) ) );
			}
			$taken[] = $term_id;
			if ( ! $strict ) {
				self::note_over_limit( $order, $term_id );
			}
		}
		foreach ( $taken as $term_id ) {
			self::$taken_now[ $term_id ] = (int) $order->get_id();
		}
		foreach ( array_diff( $claimed, $wanted ) as $gone ) {
			self::give_back( $gone );
		}
		$order->update_meta_data( self::CLAIMED, array_values( array_merge( array_intersect( $claimed, $wanted ), $taken ) ) );
	}

	/**
	 * Revisión crítica M3: un pedido que vuelve a tomar su uso sin respetar el límite (se pagó después de soltarlo por
	 * viejo, o volvió de cancelado) entra igual, porque ya pagó; si la campaña pasa su límite, queda anotado en el pedido.
	 */
	private static function note_over_limit( $order, $term_id ) {
		$s = self::settings( $term_id );
		if ( $s['limit'] <= 0 || $s['used'] <= $s['limit'] || ! method_exists( $order, 'add_order_note' ) ) {
			return;
		}
		$term = function_exists( 'get_term' ) ? get_term( $term_id, self::TAX ) : null;
		$name = is_object( $term ) && isset( $term->name ) ? $term->name : '#' . $term_id;
		$order->add_order_note( sprintf( 'La campaña «%1$s» quedó en %2$d de %3$d usos: este pedido volvió a tomar su uso sin respetar el límite (se pagó después de soltarlo o volvió de cancelado) y entró igual porque ya estaba hecho.', $name, $s['used'], $s['limit'] ) );
	}

	/**
	 * Revisión crítica M1: los pedidos pendientes o en espera que llevan más de las horas configuradas sin pagarse (48 de
	 * fábrica) sueltan sus usos, para que una ficha que nadie pagó no aparte la campaña. Si se sabe hasta cuándo vale su
	 * pago (payment_expires(): la ficha de Mercado Pago, la meta propia o el filtro `digitalisimo_store_campaign_hold_expires`), espera a que venza. Si
	 * después se paga, vuelve a tomar su uso (y, si ya no cabía, queda anotado: M3).
	 *
	 * @return int Pedidos que soltaron su uso.
	 */
	public static function expire_holds() {
		$hours  = (int) get_option( self::HOLD_OPTION, self::HOLD_HOURS );
		$hours  = $hours > 0 ? $hours : self::HOLD_HOURS;
		$now    = time();
		$cutoff = $now - $hours * HOUR_IN_SECONDS;
		$orders = function_exists( 'wc_get_orders' ) ? wc_get_orders( array( 'status' => array( 'pending', 'on-hold' ), 'limit' => 100, 'return' => 'objects', 'meta_key' => self::CLAIMED, 'meta_compare' => 'EXISTS', 'date_created' => '<' . $cutoff ) ) : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$count  = 0;
		foreach ( (array) $orders as $order ) {
			if ( ! is_object( $order ) || ! in_array( $order->get_status(), array( 'pending', 'on-hold' ), true ) ) {
				continue;
			}
			$claimed = array_values( array_filter( array_map( 'intval', (array) $order->get_meta( self::CLAIMED ) ) ) );
			$date    = method_exists( $order, 'get_date_created' ) ? $order->get_date_created() : null;
			$created = is_object( $date ) ? (int) $date->getTimestamp() : 0;
			if ( ! $claimed || ! $created || $created > $cutoff ) {
				continue;
			}
			$expires = (int) apply_filters( 'digitalisimo_store_campaign_hold_expires', self::payment_expires( $order, $created ), $order );
			if ( $expires > $now ) {
				continue;
			}
			self::release( $order );
			$order->update_meta_data( self::RELEASED, (string) $now );
			$order->save_meta_data();
			$order->add_order_note( sprintf( 'El pedido lleva más de %d horas sin pagarse: soltó su uso de la campaña de su cupón. Si se paga después, lo vuelve a tomar.', $hours ) );
			$count++;
		}
		return $count;
	}

	/**
	 * Hasta cuándo vale el pago pendiente del pedido (marca de tiempo; 0 si no se sabe): la meta propia
	 * `_digitalisimo_payment_expires` si alguien la deja, o la ficha de efectivo de Mercado Pago (OXXO y demás), que vale los
	 * días de su ajuste «date_expiration» (3 de fábrica) más uno de margen para que su aviso de pago alcance a llegar. El
	 * plugin de Mercado Pago no guarda el vencimiento en el pedido: lo calcula con ese ajuste al emitir la ficha.
	 */
	public static function payment_expires( $order, $created ) {
		$own = (int) $order->get_meta( self::PAYMENT_EXPIRES );
		if ( $own > 0 ) {
			return $own;
		}
		if ( method_exists( $order, 'get_payment_method' ) && 'woo-mercado-pago-ticket' === $order->get_payment_method() ) {
			$settings = get_option( 'woocommerce_woo-mercado-pago-ticket_settings', array() );
			$days     = is_array( $settings ) && isset( $settings['date_expiration'] ) && (int) $settings['date_expiration'] > 0 ? (int) $settings['date_expiration'] : 3;
			return (int) $created + ( $days + 1 ) * DAY_IN_SECONDS;
		}
		return 0;
	}

	/** Sin HPOS: un pedido a la papelera de WordPress devuelve sus usos. */
	public static function legacy_trashed( $post_id ) {
		if ( self::is_order_post( $post_id ) ) {
			self::release_order( (int) $post_id );
		}
	}

	/** Sin HPOS: un pedido que sale de la papelera los vuelve a tomar. */
	public static function legacy_untrashed( $post_id ) {
		if ( self::is_order_post( $post_id ) ) {
			self::untrashed( (int) $post_id );
		}
	}

	/** Sin HPOS: un pedido borrado devuelve sus usos. */
	public static function legacy_deleted( $post_id ) {
		if ( self::is_order_post( $post_id ) ) {
			self::deleted( (int) $post_id );
		}
	}

	private static function is_order_post( $post_id ) {
		return function_exists( 'get_post_type' ) && 'shop_order' === get_post_type( $post_id ) && function_exists( 'wc_get_order' );
	}

	/** Devuelve todos los usos que tomó un pedido (y lo guarda). */
	public static function release( $order ) {
		$claimed = array_values( array_filter( array_map( 'intval', (array) $order->get_meta( self::CLAIMED ) ) ) );
		if ( ! $claimed ) {
			return;
		}
		foreach ( $claimed as $term_id ) {
			self::give_back( $term_id );
		}
		$order->delete_meta_data( self::CLAIMED );
		if ( $order->get_id() ) {
			// Un pedido del pago clásico que falló antes de guardarse no tiene ID: no hay nada que guardar.
			$order->save_meta_data();
		}
	}

	/** Se borra un pedido (también la limpieza diaria de borradores del pago de bloques): devuelve sus usos. */
	public static function deleted( $order_id, $order = null ) {
		$order = is_object( $order ) ? $order : ( function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null );
		if ( $order ) {
			self::release( $order );
		}
	}

	/** Pago clásico: antes de guardar el pedido (la excepción detiene el pago con el mensaje). */
	public static function classic_claim( $order, $data = array() ) {
		self::claim( $order, true );
	}

	/**
	 * Pago de bloques (Store API): igual, con el error de la Store API.
	 *
	 * @throws \Exception RouteException si una campaña se agotó.
	 */
	public static function blocks_claim( $order, $request = null ) {
		try {
			self::claim( $order, true );
			if ( $order->get_id() ) {
				// El borrador ya existe: el uso queda guardado en seguida. Si después algo detiene el pago (existencias, otro
				// plugin), el borrador lo conserva, el mismo cliente lo reusa al reintentar y la limpieza de borradores lo devuelve.
				$order->save_meta_data();
			}
		} catch ( \Exception $e ) {
			$class = '\\Automattic\\WooCommerce\\StoreApi\\Exceptions\\RouteException';
			if ( class_exists( $class ) ) {
				throw new $class( 'digitalisimo_store_campaign_exhausted', $e->getMessage(), 400 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- ya escapado.
			}
			throw $e;
		}
	}

	/** El pedido se descartó por un error al crearse: devuelve sus usos. */
	public static function release_order( $order ) {
		$order = is_object( $order ) ? $order : ( function_exists( 'wc_get_order' ) ? wc_get_order( $order ) : null );
		if ( $order ) {
			self::release( $order );
		}
	}

	/** Un pedido que vuelve de la papelera toma otra vez sus usos (sin límite: ya los tenía). */
	public static function untrashed( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order && ! in_array( $order->get_status(), self::INVALID, true ) && self::campaigns_of_order( $order ) ) {
			self::claim( $order, false );
			$order->save_meta_data();
		}
	}

	/**
	 * Cambio de estado: cancelado o fallido devuelve los usos; de vuelta a un estado válido (o un pedido hecho en el
	 * escritorio, que no pasó por el pago) los toma sin límite.
	 */
	public static function status_changed( $order_id, $from, $to, $order = null ) {
		$order = is_object( $order ) ? $order : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		if ( in_array( $to, self::INVALID, true ) ) {
			self::release( $order );
			return;
		}
		if ( 'checkout-draft' !== $to && self::campaigns_of_order( $order ) ) {
			try {
				self::claim( $order, false );
			} catch ( \Exception $e ) {
				return;
			}
			$order->save_meta_data();
		}
	}

	/* ---------------------------------------------------------------- Lo que anota el original al pagarse */

	/**
	 * Pedido pagado (en proceso o completado, una sola vez): la campaña queda en el pedido y el cupón suma su descuento y
	 * el total del pedido, con las mismas metas del original (así su lista de cupones y su informe siguen cuadrando si se
	 * vuelve a él).
	 *
	 * @param int $order_id Pedido.
	 */
	public static function save_usage_data( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || '1' === (string) $order->get_meta( self::PROCESSED ) ) {
			return;
		}
		$token = Lock::acquire( 'campaign_order_' . (int) $order_id, 30 );
		if ( '' === $token ) {
			return;
		}
		try {
			$fresh = wc_get_order( $order_id );
			if ( ! $fresh || '1' === (string) $fresh->get_meta( self::PROCESSED ) ) {
				return;
			}
			$total = (float) $fresh->get_total();
			foreach ( $fresh->get_items( 'coupon' ) as $item ) {
				$coupon_id = self::coupon_id( (string) $item->get_code() );
				if ( ! $coupon_id ) {
					continue;
				}
				$discount = (float) $item->get_discount();
				$lock     = Lock::acquire( 'campaign_coupon_' . $coupon_id, 30 );
				$orders   = get_post_meta( $coupon_id, '_coupon_orders', true );
				$orders   = is_array( $orders ) ? $orders : array();
				$orders[ $order_id ] = (int) $order_id;
				update_post_meta( $coupon_id, '_coupon_orders', $orders );
				$discounts = get_post_meta( $coupon_id, '_coupon_discounts', true );
				$discounts = is_array( $discounts ) ? $discounts : array();
				$discounts[ $order_id ] = $discount;
				update_post_meta( $coupon_id, '_coupon_discounts', $discounts );
				$revenue = get_post_meta( $coupon_id, '_coupon_revenue', true );
				$revenue = is_array( $revenue ) ? $revenue : array();
				$revenue[ $order_id ] = $total;
				update_post_meta( $coupon_id, '_coupon_revenue', $revenue );
				update_post_meta( $coupon_id, '_total_discount', self::decimal( abs( (float) get_post_meta( $coupon_id, '_total_discount', true ) ) + $discount ) );
				update_post_meta( $coupon_id, '_total_revenue', self::decimal( abs( (float) get_post_meta( $coupon_id, '_total_revenue', true ) ) + $total ) );
				Lock::release( 'campaign_coupon_' . $coupon_id, $lock );
				$terms = self::campaigns_of( $coupon_id );
				if ( $terms && function_exists( 'wp_set_object_terms' ) ) {
					wp_set_object_terms( (int) $order_id, $terms, self::TAX, true );
				}
			}
			$fresh->update_meta_data( self::PROCESSED, '1' );
			$fresh->save_meta_data();
		} finally {
			Lock::release( 'campaign_order_' . (int) $order_id, $token );
		}
	}

	private static function decimal( $value ) {
		return function_exists( 'wc_format_decimal' ) ? wc_format_decimal( $value ) : (string) round( $value, 4 );
	}

	/* ---------------------------------------------------------------- [digitalisimo_info_cupon] y su alias [coupon_info] */

	/** Consultar un cupón: qué descuento da, hasta cuándo vale y si su promoción sigue. */
	public static function coupon_info( $atts = array() ) {
		$code = isset( $_GET['coupon'] ) ? sanitize_text_field( wp_unslash( $_GET['coupon'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sólo consulta.
		$html = '<div class="digitalisimo-coupon-info"><form method="get"><label>' . esc_html__( 'Consulta tu cupón', 'digitalisimo-store' ) . ' <input type="text" name="coupon" value="' . esc_attr( $code ) . '" autocomplete="off"></label> <button type="submit" class="button">' . esc_html__( 'Consultar', 'digitalisimo-store' ) . '</button></form>';
		if ( '' === $code || ! class_exists( 'WC_Coupon' ) ) {
			return $html . '</div>';
		}
		$coupon = new \WC_Coupon( $code );
		if ( ! $coupon->get_id() || 'publish' !== get_post_status( $coupon->get_id() ) ) {
			return $html . '<p>' . esc_html__( 'Ese cupón no existe.', 'digitalisimo-store' ) . '</p></div>';
		}
		$amount = in_array( $coupon->get_discount_type(), array( 'percent' ), true ) ? wc_format_localized_decimal( $coupon->get_amount() ) . ' %' : wp_strip_all_tags( wc_price( $coupon->get_amount() ) );
		$lines  = array( sprintf( __( 'Descuento: %s', 'digitalisimo-store' ), $amount ) );
		if ( $coupon->get_date_expires() ) {
			$lines[] = sprintf( __( 'Vale hasta: %s', 'digitalisimo-store' ), $coupon->get_date_expires()->date_i18n( (string) get_option( 'date_format', 'Y-m-d' ) ) );
		}
		if ( (float) $coupon->get_minimum_amount() > 0 ) {
			$lines[] = sprintf( __( 'Compra mínima: %s', 'digitalisimo-store' ), wp_strip_all_tags( wc_price( $coupon->get_minimum_amount() ) ) );
		}
		foreach ( self::campaigns_of( $coupon ) as $term_id ) {
			$status = self::status( $term_id );
			if ( '' !== $status ) {
				$lines[] = self::message( $status, $coupon->get_code(), $term_id );
			}
		}
		$html .= '<ul>';
		foreach ( $lines as $line ) {
			$html .= '<li>' . esc_html( $line ) . '</li>';
		}
		return $html . '</ul></div>';
	}
}
