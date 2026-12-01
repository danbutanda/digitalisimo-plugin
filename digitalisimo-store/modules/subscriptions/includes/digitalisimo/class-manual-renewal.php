<?php
/**
 * Renovación manual con cualquier método de pago (docs/SUSCRIPCIONES.md, 3.3), mejora sobre el original.
 *
 * El original, el día del vencimiento, suspende la suscripción manual (on-hold) y recién entonces crea el pedido de
 * renovación: quien paga con OXXO, SPEI o transferencia no alcanza. Aquí:
 *
 *  - Pedido anticipado: el pedido de renovación del periodo se crea N días antes del vencimiento (30 anual, 15 semestral,
 *    10 mensual; configurable y con el filtro `digitalisimo_subscriptions_advance_days`), se marca con su ciclo
 *    (`_digitalisimo_cycle` = «suscripción|vencimiento») y se manda al cliente con su enlace de pago.
 *  - Avisos: al crearlo, a 7 días y el día del vencimiento (el correo de factura de renovación del original).
 *  - Gracia: el día del vencimiento la suscripción sigue activa; sólo al terminar la gracia (5 días mensual, 7 anual;
 *    filtro `digitalisimo_subscriptions_grace_days`) pasa a on-hold con la marca `_digitalisimo_overdue`.
 *  - Pago: sólo un pedido «procesando» o «completado» cuenta (un pedido on-hold de OXXO o transferencia no). Pagar adelanta
 *    las fechas desde el vencimiento, no desde la fecha de pago, una sola vez por ciclo.
 *  - Idempotencia: cada paso (pedido anticipado, vencimiento, fin de la gracia, pago) va con el candado por suscripción y
 *    busca el pedido del ciclo antes de crear: ningún camino crea dos pedidos para el mismo periodo ni adelanta dos veces.
 */
namespace Digitalisimo\Subscriptions;

use Digitalisimo\Subscriptions\Internal\Concurrency\Subscription_Lock;

defined( 'ABSPATH' ) || exit;

final class Manual_Renewal {
	const GROUP          = 'digitalisimo-subscriptions';
	const HOOK_ADVANCE   = 'digitalisimo_subscriptions_advance_renewal';
	const HOOK_REMIND    = 'digitalisimo_subscriptions_renewal_reminder';
	const HOOK_GRACE     = 'digitalisimo_subscriptions_grace_end';
	const HOOK_SETTLE    = 'digitalisimo_subscriptions_settle_cycle';
	const HOOK_BACKFILL  = 'digitalisimo_subscriptions_backfill';
	const HOOK_SWEEP     = 'digitalisimo_subscriptions_sweep';
	const META_CYCLE     = '_digitalisimo_cycle';
	const META_OVERDUE   = '_digitalisimo_overdue';
	const META_SETTLED   = '_digitalisimo_settled_cycle';
	const META_SETTLED_BY = '_digitalisimo_settled_order';
	const OPTION_ENABLED = 'digitalisimo_subscriptions_manual_renewal';
	/** Días de anticipo y de gracia de fábrica, por duración del periodo. */
	const DEFAULTS = array(
		'advance_year'  => 30,
		'advance_half'  => 15,
		'advance_month' => 10,
		'grace_year'    => 7,
		'grace_month'   => 5,
	);
	const REMIND_DAYS = 7;
	/** Un candado que nadie suelta caduca a los cinco minutos (un pago manual de doce periodos cabe); sin candado, el paso se reprograma en cinco. */
	const LOCK_TTL   = 300;
	const RETRY_WAIT = 300;

	/** @var Subscription_Lock|null */
	private static $lock = null;
	/** @var int[] Candados que ya tiene esta petición (por suscripción, con su profundidad): el candado es reentrante. */
	private static $holding = array();
	/** @var int[] Suscripciones cuyo cobro programado ya atendió este módulo en esta petición. */
	private static $handled = array();
	/** @var array<int, bool> Suscripciones cuyo pago de ciclo se está asentando ahora (el próximo pago sale del vencimiento). */
	private static $settling = array();

	public static function init() {
		add_action( self::HOOK_ADVANCE, array( __CLASS__, 'advance' ), 10, 2 );
		add_action( self::HOOK_REMIND, array( __CLASS__, 'remind' ), 10, 2 );
		add_action( self::HOOK_GRACE, array( __CLASS__, 'grace_end' ), 10, 2 );
		add_action( self::HOOK_SETTLE, array( __CLASS__, 'settle_later' ), 10, 2 );
		add_action( self::HOOK_BACKFILL, array( __CLASS__, 'backfill' ), 10, 1 );
		add_action( self::HOOK_SWEEP, array( __CLASS__, 'sweep' ), 10, 1 );
		add_action( 'action_scheduler_init', array( __CLASS__, 'schedule_sweep' ) );
		// Antes que WC_Subscriptions_Manager::prepare_renewal() (prioridad 1).
		add_action( 'woocommerce_scheduled_subscription_payment', array( __CLASS__, 'due' ), 0, 1 );
		add_filter( 'digitalisimo_subscriptions_skip_prepare_renewal', array( __CLASS__, 'skip_prepare_renewal' ), 10, 2 );
		// Después del registro del pago del original (prioridad 10).
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'order_status_changed' ), 20, 3 );
		add_action( 'woocommerce_subscription_renewal_payment_complete', array( __CLASS__, 'renewal_paid' ), 5, 2 );
		add_filter( 'wcs_calculate_next_payment_from_last_payment', array( __CLASS__, 'from_scheduled_date' ), 10, 2 );
		add_action( 'woocommerce_subscription_date_updated', array( __CLASS__, 'date_updated' ), 10, 2 );
		add_action( 'woocommerce_subscription_status_active', array( __CLASS__, 'schedule' ), 20, 1 );
		add_action( 'woocommerce_subscription_payment_method_updated', array( __CLASS__, 'schedule' ), 20, 1 );
		add_filter( 'woocommerce_subscription_settings', array( __CLASS__, 'settings' ), 20 );
		// El pedido del ciclo se puede pagar con la suscripción todavía activa (antes del vencimiento y en la gracia).
		add_filter( 'digitalisimo_subscriptions_renewal_order_payable', array( __CLASS__, 'payable' ), 10, 3 );
		// Un pago fallido del pedido anticipado no suspende antes de tiempo: puede volver a intentarlo hasta la gracia.
		add_filter( 'digitalisimo_subscriptions_fail_subscription_for_order', array( __CLASS__, 'fail_for_order' ), 10, 3 );
		// Con el pedido del ciclo pendiente, se paga ése (no «Renovar ahora», que dejaría el del ciclo vivo).
		add_filter( 'woocommerce_subscriptions_can_user_renew_early', array( __CLASS__, 'can_renew_early' ), 10, 2 );
	}

	/* ---------------------------------------------------------------- Reglas */

	/** ¿Está encendida la renovación manual anticipada? */
	public static function enabled() {
		return 'no' !== get_option( self::OPTION_ENABLED, 'yes' );
	}

	/**
	 * ¿Puede este sitio crear pedidos y mandar avisos? No en una copia (staging: el original vuelve manuales todas las
	 * suscripciones y calla los correos) ni si la caché da datos de otro sitio (Digitalisimo_Same_Site).
	 *
	 * @return bool
	 */
	public static function safe_site() {
		if ( class_exists( 'WCS_Staging' ) && \WCS_Staging::is_duplicate_site() ) {
			return false;
		}
		return ! class_exists( 'Digitalisimo_Same_Site' ) || \Digitalisimo_Same_Site::ok();
	}

	/**
	 * Vencimiento del ciclo de un pedido (0 si no es un pedido de ciclo de esa suscripción).
	 *
	 * @param \WC_Order $order           Pedido.
	 * @param int       $subscription_id Suscripción esperada (0: cualquiera).
	 * @return int
	 */
	public static function order_due( $order, $subscription_id = 0 ) {
		$cycle = $order instanceof \WC_Order ? (string) $order->get_meta( self::META_CYCLE, true ) : '';
		if ( ! preg_match( '/^(\d+)\|(\d+)$/', $cycle, $m ) || ( $subscription_id && (int) $m[1] !== (int) $subscription_id ) ) {
			return 0;
		}
		return (int) $m[2];
	}

	/**
	 * ¿Se encarga este módulo de la renovación de esta suscripción? Manual (sin pasarela que cobre sola), con importe y
	 * con fecha de próximo pago.
	 *
	 * @param mixed $subscription Suscripción.
	 * @return bool
	 */
	public static function applies( $subscription ) {
		$applies = self::enabled() && $subscription instanceof \WC_Subscription && $subscription->is_manual() && $subscription->get_total() > 0 && $subscription->get_time( 'next_payment' ) > 0;
		return (bool) apply_filters( 'digitalisimo_subscriptions_manual_renewal_applies', $applies, $subscription );
	}

	/**
	 * Días aproximados de un periodo de la suscripción (intervalo × periodo).
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 * @return int
	 */
	public static function cycle_days( $subscription ) {
		$per = array( 'day' => 1, 'week' => 7, 'month' => 30, 'year' => 365 );
		return max( 1, (int) $subscription->get_billing_interval() ) * ( $per[ $subscription->get_billing_period() ] ?? 30 );
	}

	/**
	 * Valor de un ajuste de días (con su valor de fábrica).
	 *
	 * @param string $key Clave de DEFAULTS.
	 * @return int
	 */
	public static function setting( $key ) {
		$value = get_option( 'digitalisimo_subscriptions_' . $key, '' );
		return '' === $value || ! is_numeric( $value ) ? self::DEFAULTS[ $key ] : max( 0, min( 365, (int) $value ) );
	}

	/**
	 * Días antes del vencimiento en que se crea el pedido (nunca más de medio periodo).
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 * @return int
	 */
	public static function advance_days( $subscription ) {
		$cycle = self::cycle_days( $subscription );
		$days  = $cycle >= 360 ? self::setting( 'advance_year' ) : ( $cycle >= 180 ? self::setting( 'advance_half' ) : self::setting( 'advance_month' ) );
		$days  = (int) apply_filters( 'digitalisimo_subscriptions_advance_days', $days, $subscription );
		return max( 0, min( $days, intdiv( $cycle, 2 ) ) );
	}

	/**
	 * Días de gracia después del vencimiento (nunca más de medio periodo).
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 * @return int
	 */
	public static function grace_days( $subscription ) {
		$cycle = self::cycle_days( $subscription );
		$days  = $cycle >= 360 ? self::setting( 'grace_year' ) : self::setting( 'grace_month' );
		$days  = (int) apply_filters( 'digitalisimo_subscriptions_grace_days', $days, $subscription );
		return max( 0, min( $days, intdiv( $cycle, 2 ) ) );
	}

	/**
	 * Clave del ciclo: suscripción y vencimiento que cubre.
	 *
	 * @param int $subscription_id Suscripción.
	 * @param int $due             Vencimiento (marca de tiempo UTC).
	 * @return string
	 */
	public static function cycle_key( $subscription_id, $due ) {
		return (int) $subscription_id . '|' . (int) $due;
	}

	/**
	 * Pedido de renovación del ciclo (el más reciente si hubiera más de uno), o null.
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 * @param int              $due          Vencimiento.
	 * @return \WC_Order|null
	 */
	public static function cycle_order( $subscription, $due ) {
		$key   = self::cycle_key( $subscription->get_id(), $due );
		$found = null;
		foreach ( (array) $subscription->get_related_orders( 'all', 'renewal' ) as $order ) {
			if ( $order instanceof \WC_Order && $key === (string) $order->get_meta( self::META_CYCLE, true ) ) {
				if ( null === $found || $order->get_id() > $found->get_id() ) {
					$found = $order;
				}
			}
		}
		return $found;
	}

	/**
	 * ¿Sigue sin pagar este pedido? Pendiente, fallido u on-hold (una ficha de OXXO o una transferencia sin confirmar),
	 * con importe. Ojo: WC_Order::needs_payment() no cuenta el on-hold.
	 *
	 * @param \WC_Order $order Pedido.
	 * @return bool
	 */
	public static function is_unpaid( $order ) {
		return $order instanceof \WC_Order && $order->has_status( array( 'pending', 'on-hold', 'failed' ) ) && (float) $order->get_total() > 0;
	}

	/**
	 * ¿Cuenta como pagado este pedido? Sólo «procesando» o «completado» (un on-hold de OXXO o transferencia no).
	 *
	 * @param \WC_Order $order Pedido.
	 * @return bool
	 */
	public static function is_paid( $order ) {
		return $order instanceof \WC_Order && $order->has_status( array( 'processing', 'completed' ) );
	}

	/**
	 * Vencimiento siguiente desde un vencimiento (no desde la fecha de pago).
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 * @param int              $due          Vencimiento.
	 * @return int
	 */
	public static function next_due( $subscription, $due ) {
		return (int) wcs_add_time( $subscription->get_billing_interval(), $subscription->get_billing_period(), $due, 'offset_site_time' );
	}

	/* ---------------------------------------------------------------- Programación */

	/**
	 * Toma el candado de la suscripción (reentrante dentro de la misma petición: un pago marcado con el candado tomado
	 * dispara el registro del pago, que vuelve a pedirlo).
	 *
	 * @param int $subscription_id Suscripción.
	 * @return bool
	 */
	public static function take( $subscription_id ) {
		$subscription_id = (int) $subscription_id;
		if ( ! empty( self::$holding[ $subscription_id ] ) ) {
			self::$holding[ $subscription_id ]++;
			return true;
		}
		if ( null === self::$lock ) {
			self::$lock = new Subscription_Lock( 'digitalisimo_subscriptions_lock_', self::LOCK_TTL, 'digitalisimo-subscriptions' );
		}
		if ( ! self::$lock->acquire( $subscription_id ) ) {
			return false;
		}
		self::$holding[ $subscription_id ] = 1;
		return true;
	}

	/**
	 * Suelta el candado tomado con take().
	 *
	 * @param int $subscription_id Suscripción.
	 */
	public static function drop( $subscription_id ) {
		$subscription_id = (int) $subscription_id;
		if ( empty( self::$holding[ $subscription_id ] ) ) {
			return;
		}
		if ( --self::$holding[ $subscription_id ] > 0 ) {
			return;
		}
		unset( self::$holding[ $subscription_id ] );
		self::$lock->release( $subscription_id );
	}

	/**
	 * Programa el pedido anticipado del próximo vencimiento (y quita los de vencimientos que ya no valen).
	 *
	 * @param mixed $subscription Suscripción o su ID.
	 * @param int   $not_before   No antes de este momento (las tandas del cambio o la actualización se escalonan para no
	 *                            mandar todas las facturas de golpe).
	 */
	public static function schedule( $subscription, $not_before = 0 ) {
		$not_before = is_numeric( $not_before ) ? (int) $not_before : 0;
		$subscription = is_object( $subscription ) ? $subscription : wcs_get_subscription( $subscription );
		if ( ! $subscription instanceof \WC_Subscription || ! function_exists( 'as_schedule_single_action' ) || ! self::safe_site() ) {
			return;
		}
		$id  = (int) $subscription->get_id();
		$due = (int) $subscription->get_time( 'next_payment' );
		foreach ( array( self::HOOK_ADVANCE, self::HOOK_REMIND ) as $hook ) {
			foreach ( self::scheduled( $hook, $id ) as $args ) {
				if ( (int) ( $args[1] ?? 0 ) !== $due || ! self::applies( $subscription ) || ! $subscription->has_status( 'active' ) ) {
					as_unschedule_all_actions( $hook, $args, self::GROUP );
				}
			}
		}
		if ( ! self::applies( $subscription ) || ! $subscription->has_status( 'active' ) ) {
			return;
		}
		$args = array( $id, $due );
		if ( ! as_has_scheduled_action( self::HOOK_ADVANCE, $args, self::GROUP ) && ! self::cycle_order( $subscription, $due ) ) {
			as_schedule_single_action( max( time() + 60, $not_before, $due - self::advance_days( $subscription ) * DAY_IN_SECONDS ), self::HOOK_ADVANCE, $args, self::GROUP );
		}
		if ( $due < time() ) {
			// Ya vencida (llegó atrasada): la gracia cuenta desde hoy y queda programada desde ya.
			self::schedule_grace( $subscription, $due );
		}
		$remind = $due - self::REMIND_DAYS * DAY_IN_SECONDS;
		if ( $remind > time() + HOUR_IN_SECONDS && $remind > $due - self::advance_days( $subscription ) * DAY_IN_SECONDS && ! as_has_scheduled_action( self::HOOK_REMIND, $args, self::GROUP ) ) {
			as_schedule_single_action( $remind, self::HOOK_REMIND, $args, self::GROUP );
		}
	}

	/**
	 * Argumentos de las acciones pendientes de un gancho para una suscripción.
	 *
	 * @param string $hook Gancho.
	 * @param int    $id   Suscripción.
	 * @return array[]
	 */
	private static function scheduled( $hook, $id ) {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) as_get_scheduled_actions( array( 'hook' => $hook, 'group' => self::GROUP, 'status' => 'pending', 'per_page' => 500 ) ) as $action ) {
			$args = is_object( $action ) && method_exists( $action, 'get_args' ) ? (array) $action->get_args() : array();
			if ( (int) ( $args[0] ?? 0 ) === $id ) {
				$out[] = $args;
			}
		}
		return $out;
	}

	/**
	 * Cambió una fecha de la suscripción: si fue el próximo pago, se reprograma el pedido anticipado.
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 * @param string           $date_type    Fecha cambiada.
	 */
	public static function date_updated( $subscription, $date_type ) {
		if ( 'next_payment' !== $date_type || ! $subscription instanceof \WC_Subscription ) {
			return;
		}
		self::cancel_stale_cycle_orders( $subscription );
		self::schedule( $subscription );
	}

	/**
	 * Un pedido de ciclo sin pagar de un vencimiento que ya pasó de largo (la fecha la movió el dueño, un cambio de plan,
	 * una renovación anticipada u otro pago) ya no debe pagarse: se cancela con una nota. Si aun así llega su pago, se
	 * avisa al dueño para reembolsar (order_status_changed()).
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 */
	private static function cancel_stale_cycle_orders( $subscription ) {
		$next = (int) $subscription->get_time( 'next_payment' );
		foreach ( (array) $subscription->get_related_orders( 'all', 'renewal' ) as $order ) {
			$due = self::order_due( $order, $subscription->get_id() );
			if ( $due && self::is_unpaid( $order ) && ( 0 === $next || $due < $next ) ) {
				$order->update_status( 'cancelled', __( 'This renewal order is no longer needed: the subscription\'s next payment date changed.', 'digitalisimo-subscriptions' ) );
			}
		}
	}

	/** Programa, por tandas, las renovaciones manuales que ya existían al instalar o actualizar. */
	public static function queue_backfill() {
		if ( function_exists( 'as_schedule_single_action' ) && ! as_has_scheduled_action( self::HOOK_BACKFILL, null, self::GROUP ) ) {
			as_schedule_single_action( time() + 30, self::HOOK_BACKFILL, array( 0 ), self::GROUP );
		}
	}

	/**
	 * Una tanda de 50 suscripciones activas, y la siguiente si hace falta.
	 *
	 * @param int $offset Desde cuál.
	 */
	public static function backfill( $offset = 0 ) {
		if ( ! self::safe_site() ) {
			return;
		}
		$offset        = max( 0, (int) $offset );
		$subscriptions = wcs_get_subscriptions(
			array(
				'subscription_status'    => 'active',
				'subscriptions_per_page' => 50,
				'offset'                 => $offset,
			)
		);
		$index = 0;
		foreach ( $subscriptions as $subscription ) {
			// Escalonado: una factura cada 30 segundos, no todas el día del cambio a la vez.
			self::schedule( $subscription, time() + 60 + ( $offset + $index++ ) * 30 );
		}
		if ( 50 <= count( $subscriptions ) && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + 10, self::HOOK_BACKFILL, array( $offset + 50 ), self::GROUP );
		}
	}

	/** El barrido diario, programado una vez. */
	public static function schedule_sweep() {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::HOOK_SWEEP, null, self::GROUP ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::HOOK_SWEEP, array( 0 ), self::GROUP );
		}
	}

	/**
	 * Barrido diario (falla cerrado): una suscripción activa de este módulo cuyo vencimiento más la gracia ya pasó y que no
	 * tiene su fin de gracia programado (la acción se perdió, falló o se borró) pasa por grace_end() ahora. Por tandas de
	 * 100.
	 *
	 * @param int $offset Desde cuál.
	 * @return int Cuántas se revisaron en esta tanda.
	 */
	public static function sweep( $offset = 0 ) {
		if ( ! self::safe_site() ) {
			return 0;
		}
		$offset        = max( 0, (int) $offset );
		$subscriptions = wcs_get_subscriptions(
			array(
				'subscription_status'    => 'active',
				'subscriptions_per_page' => 100,
				'offset'                 => $offset,
			)
		);
		foreach ( $subscriptions as $subscription ) {
			$due = (int) $subscription->get_time( 'next_payment' );
			if ( $due <= 0 || $due + self::grace_days( $subscription ) * DAY_IN_SECONDS > time() ) {
				continue;
			}
			$order = self::cycle_order( $subscription, $due );
			if ( ! $order && ! self::applies( $subscription ) ) {
				continue; // No es de este módulo: la atiende el original.
			}
			if ( as_has_scheduled_action( self::HOOK_GRACE, array( (int) $subscription->get_id(), $due ), self::GROUP ) ) {
				continue;
			}
			self::grace_end( $subscription->get_id(), $due );
		}
		if ( 100 <= count( $subscriptions ) && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + 60, self::HOOK_SWEEP, array( $offset + 100 ), self::GROUP );
		}
		return count( $subscriptions );
	}

	/* ---------------------------------------------------------------- Ciclo */

	/**
	 * Crea (una sola vez) el pedido de renovación del ciclo y avisa al cliente. Debe llamarse con el candado tomado.
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 * @param int              $due          Vencimiento.
	 * @return \WC_Order|null El pedido del ciclo (nuevo o el que ya había).
	 */
	private static function ensure_cycle_order( $subscription, $due ) {
		$existing = self::cycle_order( $subscription, $due );
		if ( $existing ) {
			return $existing;
		}
		return self::create_cycle_order( $subscription, $due, true );
	}

	/**
	 * Crea el pedido de renovación de un ciclo (sin buscar antes: quien llama ya buscó, con el candado tomado).
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 * @param int              $due          Vencimiento.
	 * @param bool             $notify       Mandar al cliente la factura con el enlace de pago (no, si lo paga ya el dueño).
	 * @return \WC_Order|null
	 */
	public static function create_cycle_order( $subscription, $due, $notify = true ) {
		$order = wcs_create_renewal_order( $subscription );
		if ( is_wp_error( $order ) ) {
			$order = wcs_create_renewal_order( $subscription );
		}
		if ( is_wp_error( $order ) || ! $order instanceof \WC_Order ) {
			$subscription->add_order_note( __( 'The renewal order for the next period could not be created; it will be retried.', 'digitalisimo-subscriptions' ) );
			return null;
		}
		$order->update_meta_data( self::META_CYCLE, self::cycle_key( $subscription->get_id(), $due ) );
		$order->save();
		if ( 0 >= (float) $order->get_total() ) {
			// Sin importe: se da por pagado como en el original.
			$order->payment_complete();
			return $order;
		}
		if ( ! $notify ) {
			return $order;
		}
		$order->add_order_note(
			sprintf(
				/* translators: %s: due date. */
				__( 'Manual renewal order created in advance; the subscription is due on %s.', 'digitalisimo-subscriptions' ),
				date_i18n( wc_date_format(), $due + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) )
			)
		);
		$subscription->add_order_note(
			sprintf(
				/* translators: 1: order number, 2: due date. */
				__( 'Renewal order #%1$s created in advance for the period due on %2$s. The subscription stays active.', 'digitalisimo-subscriptions' ),
				$order->get_order_number(),
				date_i18n( wc_date_format(), $due + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) )
			)
		);
		// El correo de factura de renovación del original, con el enlace de pago.
		do_action( 'woocommerce_generated_manual_renewal_order', $order->get_id(), $subscription );
		do_action( 'digitalisimo_subscriptions_cycle_order_created', $order, $subscription, $due );
		return $order;
	}

	/**
	 * Acción programada: el pedido anticipado del ciclo.
	 *
	 * @param int $subscription_id Suscripción.
	 * @param int $due             Vencimiento.
	 * @return string Resultado (para las pruebas y la bitácora).
	 */
	public static function advance( $subscription_id, $due ) {
		$subscription_id = (int) $subscription_id;
		$due             = (int) $due;
		if ( ! self::safe_site() ) {
			return 'unsafe';
		}
		if ( ! self::take( $subscription_id ) ) {
			as_schedule_single_action( time() + self::RETRY_WAIT, self::HOOK_ADVANCE, array( $subscription_id, $due ), self::GROUP );
			return 'locked';
		}
		try {
			$subscription = wcs_get_subscription( $subscription_id );
			if ( ! self::applies( $subscription ) || ! $subscription->has_status( 'active' ) || (int) $subscription->get_time( 'next_payment' ) !== $due ) {
				return 'stale';
			}
			$existing = self::cycle_order( $subscription, $due );
			$order    = $existing ? $existing : self::ensure_cycle_order( $subscription, $due );
			if ( ! $order ) {
				as_schedule_single_action( time() + HOUR_IN_SECONDS, self::HOOK_ADVANCE, array( $subscription_id, $due ), self::GROUP );
				return 'failed';
			}
			self::schedule_grace( $subscription, $due );
			return $existing ? 'exists' : 'created';
		} finally {
			self::drop( $subscription_id );
		}
	}

	/**
	 * Acción programada: recordatorio a 7 días si el pedido del ciclo sigue sin pagar.
	 *
	 * @param int $subscription_id Suscripción.
	 * @param int $due             Vencimiento.
	 * @return string
	 */
	public static function remind( $subscription_id, $due ) {
		if ( ! self::safe_site() ) {
			return 'unsafe';
		}
		$subscription = wcs_get_subscription( (int) $subscription_id );
		if ( ! self::applies( $subscription ) || (int) $subscription->get_time( 'next_payment' ) !== (int) $due ) {
			return 'stale';
		}
		$order = self::cycle_order( $subscription, (int) $due );
		// Sólo a un pedido pendiente: uno on-hold ya tiene su ficha o transferencia en camino, y el correo de uno fallido
		// hablaría de un cobro automático que no hubo.
		if ( ! $order || ! $order->has_status( 'pending' ) || ! $order->needs_payment() ) {
			return 'nothing';
		}
		self::send_invoice( $order );
		return 'sent';
	}

	/**
	 * Manda otra vez la factura de renovación del pedido (con su enlace de pago).
	 *
	 * @param \WC_Order $order Pedido.
	 */
	private static function send_invoice( $order ) {
		$mailer = function_exists( 'WC' ) ? WC()->mailer() : null;
		$emails = $mailer ? $mailer->get_emails() : array();
		if ( isset( $emails['WCS_Email_Customer_Renewal_Invoice'] ) ) {
			$emails['WCS_Email_Customer_Renewal_Invoice']->trigger( $order->get_id(), $order );
		}
	}

	/**
	 * Programa el fin de la gracia del ciclo.
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 * @param int              $due          Vencimiento.
	 */
	private static function schedule_grace( $subscription, $due ) {
		$args = array( (int) $subscription->get_id(), (int) $due );
		if ( ! as_has_scheduled_action( self::HOOK_GRACE, $args, self::GROUP ) ) {
			// Si el vencimiento ya pasó (una suscripción atrasada que llega con el cambio desde el original o con la
			// actualización), la gracia cuenta desde hoy: nadie se suspende al instante.
			as_schedule_single_action( max( (int) $due, time() ) + self::grace_days( $subscription ) * DAY_IN_SECONDS, self::HOOK_GRACE, $args, self::GROUP );
		}
	}

	/**
	 * Cobro programado del original (el día del vencimiento): para una renovación manual de este módulo, el pedido del
	 * ciclo ya existe (o se crea ahora), el cliente recibe el aviso del día y la suscripción sigue activa hasta el fin de
	 * la gracia. prepare_renewal() del original no corre para ella (filtro `digitalisimo_subscriptions_skip_prepare_renewal`).
	 *
	 * @param int $subscription_id Suscripción.
	 */
	public static function due( $subscription_id ) {
		$subscription_id = (int) $subscription_id;
		$subscription    = wcs_get_subscription( $subscription_id );
		if ( ! $subscription instanceof \WC_Subscription || ! $subscription->has_status( 'active' ) || ! $subscription->is_manual() || $subscription->get_total() <= 0 || ! self::safe_site() ) {
			// En una copia (o con la caché de otro sitio) el original sigue con lo suyo: on-hold y sin correos.
			return;
		}
		$due = (int) $subscription->get_time( 'next_payment' );
		// Apagado el pedido anticipado, se encarga el original, salvo que el pedido de este ciclo ya exista (crearía otro).
		if ( ! self::applies( $subscription ) && ! self::cycle_order( $subscription, $due ) ) {
			return;
		}
		if ( ! self::take( $subscription_id ) ) {
			// Otro proceso trabaja con esta suscripción (y con su ciclo): el pedido se asegura en cinco minutos.
			self::$handled[] = $subscription_id;
			as_schedule_single_action( time() + self::RETRY_WAIT, self::HOOK_ADVANCE, array( $subscription_id, $due ), self::GROUP );
			return;
		}
		try {
			$existing = self::cycle_order( $subscription, $due );
			$order    = self::ensure_cycle_order( $subscription, $due );
			if ( ! $order ) {
				// Sin pedido del ciclo, el original hace lo suyo (on-hold y su pedido): falla cerrado.
				return;
			}
			self::schedule_grace( $subscription, $due );
			// Sólo con el ciclo asegurado se salta prepare_renewal() del original.
			self::$handled[] = $subscription_id;
			if ( $existing && $order->has_status( 'pending' ) && $order->needs_payment() ) {
				self::send_invoice( $order );
			}
			if ( self::is_unpaid( $order ) ) {
				$subscription->add_order_note(
					sprintf(
						/* translators: 1: order number, 2: grace days. */
						_n( 'Renewal due today. Order #%1$s is awaiting payment; the subscription stays active for %2$d more day of grace.', 'Renewal due today. Order #%1$s is awaiting payment; the subscription stays active for %2$d more days of grace.', self::grace_days( $subscription ), 'digitalisimo-subscriptions' ),
						$order->get_order_number(),
						self::grace_days( $subscription )
					)
				);
			}
		} catch ( \Throwable $e ) {
			// Un error aquí no deja la renovación sin nadie: el original sigue (on-hold y su pedido).
			self::$handled = array_values( array_diff( self::$handled, array( $subscription_id ) ) );
			$subscription->add_order_note( sprintf( /* translators: %s: error. */ __( 'The advance renewal could not be prepared (%s); the standard renewal applies.', 'digitalisimo-subscriptions' ), $e->getMessage() ) );
		} finally {
			self::drop( $subscription_id );
		}
	}

	/**
	 * ¿Se salta prepare_renewal() del original para esta suscripción? Sí si este módulo ya atendió su vencimiento.
	 *
	 * @param bool $skip            Valor recibido.
	 * @param int  $subscription_id Suscripción.
	 * @return bool
	 */
	public static function skip_prepare_renewal( $skip, $subscription_id ) {
		if ( $skip || ! in_array( (int) $subscription_id, self::$handled, true ) ) {
			return $skip;
		}
		// Una sola vez por vencimiento atendido (Action Scheduler corre muchas acciones en la misma petición).
		self::$handled = array_values( array_diff( self::$handled, array( (int) $subscription_id ) ) );
		return true;
	}

	/**
	 * Acción programada: fin de la gracia. Si el pedido del ciclo sigue sin pagar, la suscripción pasa a on-hold (la
	 * «suspensión» que oyen los demás módulos) con la marca de vencida.
	 *
	 * @param int $subscription_id Suscripción.
	 * @param int $due             Vencimiento.
	 * @return string
	 */
	public static function grace_end( $subscription_id, $due ) {
		$subscription_id = (int) $subscription_id;
		$due             = (int) $due;
		if ( ! self::safe_site() ) {
			// Falla cerrado: se vuelve a intentar mañana (un sitio recién movido se confirma y el fin de la gracia sigue).
			as_schedule_single_action( time() + DAY_IN_SECONDS, self::HOOK_GRACE, array( $subscription_id, $due ), self::GROUP );
			return 'unsafe';
		}
		if ( ! self::take( $subscription_id ) ) {
			as_schedule_single_action( time() + self::RETRY_WAIT, self::HOOK_GRACE, array( $subscription_id, $due ), self::GROUP );
			return 'locked';
		}
		try {
			$subscription = wcs_get_subscription( $subscription_id );
			// No depende del ajuste: apagado a mitad de la gracia, la suscripción vencida igual se suspende (falla cerrado).
			if ( ! $subscription instanceof \WC_Subscription || ! $subscription->has_status( 'active' ) || (int) $subscription->get_time( 'next_payment' ) !== $due || $subscription->get_total() <= 0 ) {
				return 'stale';
			}
			$order = self::cycle_order( $subscription, $due );
			if ( $order && self::is_paid( $order ) ) {
				// Pagado y aún sin adelantar (el registro del pago se cortó): se adelanta ahora.
				self::settle( $subscription, $order, $due );
				return 'settled';
			}
			if ( ! $subscription->is_manual() && class_exists( 'WC_Subscriptions_Payment_Gateways' ) ) {
				// La pasarela automática faltaba el día del vencimiento y volvió: se le pide el cobro, como el original.
				if ( $order && $order->needs_payment() ) {
					$order->set_payment_method( wc_get_payment_gateway_by_order( $subscription ) );
					$order->save();
				}
				\WC_Subscriptions_Payment_Gateways::gateway_scheduled_subscription_payment( $subscription );
				return 'charged';
			}
			$subscription->update_meta_data( self::META_OVERDUE, $due );
			$subscription->update_status(
				'on-hold',
				$order ? sprintf(
					/* translators: %s: order number. */
					__( 'Renewal overdue: order #%s was not paid within the grace period.', 'digitalisimo-subscriptions' ),
					$order->get_order_number()
				) : __( 'Renewal overdue: no payment within the grace period.', 'digitalisimo-subscriptions' )
			);
			do_action( 'digitalisimo_subscriptions_overdue', $subscription, $order, $due );
			return 'on-hold';
		} finally {
			self::drop( $subscription_id );
		}
	}

	/* ---------------------------------------------------------------- Pago */

	/**
	 * Adelanta el próximo pago desde el vencimiento, una sola vez por ciclo. Idempotente: si la fecha ya pasó de este
	 * vencimiento (otro camino la adelantó), no la toca. Debe llamarse con el candado tomado.
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 * @param \WC_Order        $order        Pedido que pagó el ciclo.
	 * @param int              $due          Vencimiento.
	 * @return bool Si adelantó la fecha en esta llamada.
	 */
	public static function settle( $subscription, $order, $due ) {
		$advanced = false;
		$settled  = (int) $subscription->get_meta( self::META_SETTLED, true );
		$by       = (int) $subscription->get_meta( self::META_SETTLED_BY, true );
		if ( $settled === (int) $due && $by && $by !== (int) $order->get_id() ) {
			// El mismo periodo, pagado dos veces (por ejemplo, una ficha de OXXO pagada después de otro pago): nunca se
			// adelantan dos periodos solos; se avisa para reembolsar.
			self::alert_refund( $subscription, $order, $due, $by );
			return false;
		}
		$next = (int) $subscription->get_time( 'next_payment' );
		if ( $next > 0 && $next <= (int) $due ) {
			$new = self::next_due( $subscription, $due );
			$end = (int) $subscription->get_time( 'end' );
			if ( $end > 0 && $new + 23 * HOUR_IN_SECONDS > $end ) {
				$subscription->delete_date( 'next_payment' );
			} else {
				$subscription->update_dates( array( 'next_payment' => gmdate( 'Y-m-d H:i:s', $new ) ) );
			}
			$advanced = true;
		}
		$subscription->update_meta_data( self::META_SETTLED, (int) $due );
		$subscription->update_meta_data( self::META_SETTLED_BY, (int) $order->get_id() );
		$subscription->delete_meta_data( self::META_OVERDUE );
		$subscription->save();
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			foreach ( array( self::HOOK_GRACE, self::HOOK_REMIND ) as $hook ) {
				as_unschedule_all_actions( $hook, array( (int) $subscription->get_id(), (int) $due ), self::GROUP );
			}
		}
		return $advanced;
	}

	/**
	 * Un pago que no debía llegar (el mismo periodo dos veces, un pedido cancelado porque ya no correspondía o un periodo
	 * ya cubierto): nunca adelanta fechas; nota en los dos lados y aviso URGENTE al dueño para que reembolse.
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 * @param \WC_Order        $order        Pedido pagado de más.
	 * @param int              $due          Vencimiento que decía cubrir.
	 * @param int              $first        Pedido que ya había pagado ese periodo (0 si no se sabe).
	 */
	private static function alert_refund( $subscription, $order, $due, $first ) {
		$message = $first
			? sprintf(
				/* translators: 1: order number, 2: first order ID, 3: subscription number. */
				__( 'Order #%1$s paid a period of subscription #%3$s that order #%2$s had already paid. The dates were not moved forward twice; refund one of the payments.', 'digitalisimo-subscriptions' ),
				$order->get_order_number(),
				$first,
				$subscription->get_order_number()
			)
			: sprintf(
				/* translators: 1: order number, 2: subscription number. */
				__( 'Order #%1$s of subscription #%2$s was paid although it was no longer needed (cancelled or for a period already covered). The dates were not moved forward; refund this payment.', 'digitalisimo-subscriptions' ),
				$order->get_order_number(),
				$subscription->get_order_number()
			);
		if ( '' === (string) $order->get_meta( '_digitalisimo_duplicate_noted', true ) ) {
			$order->update_meta_data( '_digitalisimo_duplicate_noted', (int) $due );
			$order->add_order_note( $message );
			$order->save();
			$subscription->add_order_note( $message );
			wp_mail( get_option( 'admin_email' ), sprintf( /* translators: %s: site name. */ __( '[%s] URGENT: a subscription period was paid twice', 'digitalisimo-subscriptions' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ), $message );
		}
		do_action( 'digitalisimo_subscriptions_duplicate_cycle_payment', $subscription, $order, $due, $first );
	}

	/**
	 * Un pedido de renovación cambió de estado. Si es el pedido de un ciclo y pasó de «necesita pago» a pagado:
	 *
	 *  - con la suscripción activa (pagó antes del vencimiento o en la gracia), el original no hace nada: aquí se adelantan
	 *    las fechas desde el vencimiento y se avisa el pago con los ganchos del original;
	 *  - vencida (on-hold), el original la reactiva y avisa (con el próximo pago desde el vencimiento, from_scheduled_date());
	 *    aquí sólo se asegura el ciclo. Si el original no pudo (otro pedido era el último, o el pago llegó mientras el fin de
	 *    la gracia tenía el candado), se adelanta y se reactiva aquí;
	 *  - un pedido cancelado (ya no correspondía) o de un periodo ya cubierto que aun así se paga no adelanta nada: se avisa
	 *    al dueño para reembolsar.
	 *
	 * @param int    $order_id   Pedido.
	 * @param string $old_status Estado anterior.
	 * @param string $new_status Estado nuevo.
	 */
	public static function order_status_changed( $order_id, $old_status, $new_status ) {
		if ( ! in_array( $new_status, array( 'processing', 'completed' ), true ) || in_array( $old_status, array( 'processing', 'completed' ), true ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		$due   = self::order_due( $order );
		if ( ! $due ) {
			return;
		}
		$subscription_id = (int) strtok( (string) $order->get_meta( self::META_CYCLE, true ), '|' );
		$subscription    = wcs_get_subscription( $subscription_id );
		if ( ! $subscription instanceof \WC_Subscription ) {
			return;
		}
		if ( ! in_array( $old_status, array( 'pending', 'on-hold', 'failed' ), true ) ) {
			// Cancelado (ya no correspondía) o reembolsado y pagado otra vez: nada se adelanta.
			self::alert_refund( $subscription, $order, $due, 0 );
			return;
		}
		if ( ! self::take( $subscription_id ) ) {
			as_schedule_single_action( time() + 60, self::HOOK_SETTLE, array( $subscription_id, $order->get_id() ), self::GROUP );
			return;
		}
		try {
			$subscription = wcs_get_subscription( $subscription_id ); // Fresca, con el candado.
			$settled      = (int) $subscription->get_meta( self::META_SETTLED, true );
			if ( $settled && $due < $settled ) {
				// Un periodo anterior al último ya cubierto.
				self::alert_refund( $subscription, $order, $due, (int) $subscription->get_meta( self::META_SETTLED_BY, true ) );
				return;
			}
			$next          = (int) $subscription->get_time( 'next_payment' );
			$settled_here  = $settled === $due && (int) $subscription->get_meta( self::META_SETTLED_BY, true ) === (int) $order->get_id();
			$wcs_activated = '' !== (string) $order->get_meta( '_digitalisimo_wcs_activated', true );
			if ( ! $settled_here && ! $wcs_activated && ( 0 === $next || $next > $due ) ) {
				// El periodo ya avanzó por otro camino (renovación anticipada, la fecha movida, otro pago) sin este pedido: un
				// pago tardío de un periodo ya cubierto. No se adelanta nada; se avisa para reembolsar.
				self::alert_refund( $subscription, $order, $due, 0 );
				return;
			}
			if ( self::settle( $subscription, $order, $due ) ) {
				// El original no registró este pago: los mismos avisos que da él (y la reactivación, si estaba en on-hold).
				// Si fue él quien la reactivó, ya adelantó las fechas y avisó, y aquí no se repite nada.
				self::$settling[ $subscription_id ] = true;
				try {
					$subscription->payment_complete_for_order( $order );
				} finally {
					unset( self::$settling[ $subscription_id ] );
				}
			}
		} finally {
			self::drop( $subscription_id );
		}
	}

	/**
	 * Marca (o desmarca) una suscripción cuyo pago se está asentando aquí: si el original la reactiva en medio, su próximo
	 * pago sale del vencimiento (como en el resto del módulo), no de la fecha de pago.
	 *
	 * @param int  $subscription_id Suscripción.
	 * @param bool $on              Marcar o desmarcar.
	 */
	public static function settling( $subscription_id, $on ) {
		if ( $on ) {
			self::$settling[ (int) $subscription_id ] = true;
		} else {
			unset( self::$settling[ (int) $subscription_id ] );
		}
	}

	/**
	 * Reintento del registro de un pago que encontró el candado ocupado.
	 *
	 * @param int $subscription_id Suscripción.
	 * @param int $order_id        Pedido.
	 */
	public static function settle_later( $subscription_id, $order_id ) {
		$order = wc_get_order( (int) $order_id );
		if ( $order instanceof \WC_Order && self::is_paid( $order ) ) {
			self::order_status_changed( (int) $order_id, 'pending', $order->get_status() );
		}
	}

	/**
	 * El original registró el pago de una renovación (al reactivar una vencida): se asegura el ciclo, una sola vez.
	 *
	 * @param \WC_Subscription $subscription Suscripción.
	 * @param \WC_Order        $order        Pedido de renovación.
	 */
	public static function renewal_paid( $subscription, $order ) {
		if ( ! $order instanceof \WC_Order || ! $subscription instanceof \WC_Subscription ) {
			return;
		}
		$cycle = (string) $order->get_meta( self::META_CYCLE, true );
		if ( '' === $cycle || false === strpos( $cycle, '|' ) ) {
			return;
		}
		list( , $due ) = array_map( 'intval', explode( '|', $cycle, 2 ) );
		if ( (int) $subscription->get_meta( self::META_SETTLED, true ) === $due && (int) $subscription->get_meta( self::META_SETTLED_BY, true ) === (int) $order->get_id() ) {
			return; // Ya asentado por order_status_changed().
		}
		if ( ! self::take( $subscription->get_id() ) ) {
			// Otro proceso tiene la suscripción; order_status_changed() (o su reintento) asienta el ciclo. Se anota que fue
			// el original quien registró este pago, para que no se tome por un pago tardío.
			$order->update_meta_data( '_digitalisimo_wcs_activated', 1 );
			$order->save();
			return;
		}
		try {
			self::settle( $subscription, $order, $due );
		} finally {
			self::drop( $subscription->get_id() );
		}
	}

	/**
	 * Al reactivar una renovación vencida de este módulo, el original recalcula el próximo pago desde la fecha de pago;
	 * aquí, desde el vencimiento (así no se corre el calendario por pagar tarde).
	 *
	 * @param bool             $from_last_payment Valor recibido.
	 * @param \WC_Subscription $subscription      Suscripción.
	 * @return bool
	 */
	public static function from_scheduled_date( $from_last_payment, $subscription ) {
		if ( ! $subscription instanceof \WC_Subscription ) {
			return $from_last_payment;
		}
		if ( isset( self::$settling[ (int) $subscription->get_id() ] ) ) {
			return false; // Reactivación tras asentar un ciclo aquí: desde el vencimiento.
		}
		if ( self::applies( $subscription ) && (int) $subscription->get_meta( self::META_OVERDUE, true ) > 0 && (int) $subscription->get_meta( self::META_OVERDUE, true ) === (int) $subscription->get_time( 'next_payment' ) ) {
			return false;
		}
		return $from_last_payment;
	}

	/**
	 * El pedido del ciclo vigente se puede pagar con la suscripción todavía activa: antes del vencimiento y durante la
	 * gracia (el original sólo deja pagar renovaciones de suscripciones en on-hold o pendientes).
	 *
	 * @param bool             $payable      Lo que decidió el original.
	 * @param \WC_Subscription $subscription Suscripción.
	 * @param \WC_Order        $order        Pedido de renovación.
	 * @return bool
	 */
	public static function payable( $payable, $subscription, $order ) {
		if ( $payable || ! $subscription instanceof \WC_Subscription || ! $order instanceof \WC_Order ) {
			return $payable;
		}
		$due = self::order_due( $order, $subscription->get_id() );
		return $due > 0 && $subscription->has_status( 'active' ) && $order->needs_payment() && $due === (int) $subscription->get_time( 'next_payment' );
	}

	/**
	 * Un pago fallido del pedido del ciclo (tarjeta rechazada al pagarlo antes de tiempo) no suspende la suscripción: el
	 * cliente puede volver a intentarlo, y si no paga, el fin de la gracia la pasa a on-hold con su marca.
	 *
	 * @param bool             $fail         Suspender (lo que haría el original).
	 * @param \WC_Subscription $subscription Suscripción.
	 * @param \WC_Order        $order        Pedido que falló.
	 * @return bool
	 */
	public static function fail_for_order( $fail, $subscription, $order ) {
		if ( ! $fail || ! $subscription instanceof \WC_Subscription || ! $subscription->has_status( 'active' ) || ! self::applies( $subscription ) ) {
			return $fail;
		}
		$due = self::order_due( $order, $subscription->get_id() );
		return ! ( $due > 0 && $due === (int) $subscription->get_time( 'next_payment' ) );
	}

	/**
	 * Con el pedido del ciclo pendiente, el cliente paga ése: «Renovar ahora» del original crearía otro pedido y dejaría el
	 * del ciclo vivo (y pagable dos veces).
	 *
	 * @param bool             $can          Lo que decidió el original.
	 * @param \WC_Subscription $subscription Suscripción.
	 * @return bool
	 */
	public static function can_renew_early( $can, $subscription ) {
		if ( ! $can || ! $subscription instanceof \WC_Subscription || ! self::applies( $subscription ) ) {
			return $can;
		}
		$order = self::cycle_order( $subscription, (int) $subscription->get_time( 'next_payment' ) );
		return ! ( $order && self::is_unpaid( $order ) );
	}

	/* ---------------------------------------------------------------- Ajustes */

	/**
	 * Sección «Renovación manual» en WooCommerce → Ajustes → Suscripciones.
	 *
	 * @param array $settings Ajustes.
	 * @return array
	 */
	public static function settings( $settings ) {
		$days = static function ( $key, $label, $tip ) {
			return array(
				'id'                => 'digitalisimo_subscriptions_' . $key,
				'name'              => $label,
				'desc_tip'          => $tip,
				'type'              => 'number',
				'default'           => (string) self::DEFAULTS[ $key ],
				'custom_attributes' => array( 'min' => 0, 'max' => 365, 'step' => 1 ),
				'css'               => 'max-width:6em',
			);
		};
		$section = array(
			array(
				'name' => __( 'Manual renewal with any payment method', 'digitalisimo-subscriptions' ),
				'type' => 'title',
				'id'   => 'digitalisimo_subscriptions_manual_renewal_options',
				'desc' => __( 'For subscriptions renewed manually: the renewal order is created before the due date so slow methods (cash, bank transfer) have time, and the subscription stays active during the grace days. Only paid orders (processing or completed) renew it.', 'digitalisimo-subscriptions' ),
			),
			array(
				'id'      => self::OPTION_ENABLED,
				'name'    => __( 'Renewal order in advance', 'digitalisimo-subscriptions' ),
				'desc'    => __( 'Create the renewal order before the due date and keep the subscription active during the grace days', 'digitalisimo-subscriptions' ),
				'default' => 'yes',
				'type'    => 'checkbox',
			),
			$days( 'advance_year', __( 'Days in advance (yearly)', 'digitalisimo-subscriptions' ), __( 'For periods of 12 months or more.', 'digitalisimo-subscriptions' ) ),
			$days( 'advance_half', __( 'Days in advance (half-yearly)', 'digitalisimo-subscriptions' ), __( 'For periods of 6 to 11 months.', 'digitalisimo-subscriptions' ) ),
			$days( 'advance_month', __( 'Days in advance (monthly and shorter)', 'digitalisimo-subscriptions' ), __( 'Never more than half of the period.', 'digitalisimo-subscriptions' ) ),
			$days( 'grace_year', __( 'Grace days (yearly)', 'digitalisimo-subscriptions' ), __( 'Days after the due date before an unpaid subscription is put on hold, for periods of 12 months or more.', 'digitalisimo-subscriptions' ) ),
			$days( 'grace_month', __( 'Grace days (other periods)', 'digitalisimo-subscriptions' ), __( 'Never more than half of the period.', 'digitalisimo-subscriptions' ) ),
			array(
				'type' => 'sectionend',
				'id'   => 'digitalisimo_subscriptions_manual_renewal_options',
			),
		);
		return array_merge( (array) $settings, $section );
	}
}
