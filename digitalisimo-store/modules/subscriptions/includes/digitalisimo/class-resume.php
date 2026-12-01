<?php
/**
 * Puesta al día al volver a encender el módulo (o al activar Tienda con él encendido), sin cobrar nada que el dueño no
 * haya visto.
 *
 * Mientras el módulo está apagado nadie atiende las tareas programadas de las suscripciones: Action Scheduler marca como
 * fallida la que vence sin quien la atienda y no la repite. Tienda guarda la hora del apagado (STOPPED) y, al volver,
 * deja la marca OPTION con esa hora (`since`). Aquí, por tandas de 50 suscripciones activas o por cancelar, en orden de
 * ID (una que cambia de estado a media puesta al día no corre la ventana):
 *  - las fechas futuras se vuelven a programar con el programador del núcleo (no duplica ni cobra);
 *  - un vencimiento («end») que pasó sin tarea se programa ya (no cobra: termina o expira la suscripción);
 *  - un cobro automático que venció DENTRO de la ventana del apagado y con menos de un periodo de atraso se programa ya,
 *    escalonado: es lo que habría corrido;
 *  - cualquier otro cobro automático atrasado (el primer encendido, tras el cambio en un clic, uno de antes del apagado o
 *    con más de un periodo de atraso) NO se cobra solo: queda en la lista OVERDUE y el aviso le pregunta al dueño si
 *    cobrarlo con su forma de pago, pasarlo a pago con enlace (que admite todas las formas de pago) o dejarlo así;
 *  - las de renovación manual no se tocan aquí: su pedido anticipado y sus avisos los vuelve a programar
 *    Manual_Renewal::queue_backfill() (sin facturas repetidas) y su gracia vencida la atiende el barrido diario;
 *  - un fin de prueba pasado es el estado normal de una suscripción que tuvo prueba: no se repite.
 * En una copia del sitio no hace nada.
 */
namespace Digitalisimo\Subscriptions;

defined( 'ABSPATH' ) || exit;

final class Resume {
	/** Marca que deja Tienda al encender el módulo o al activarse con él encendido: array( at, since ). */
	const OPTION = 'digitalisimo_subscriptions_resume';
	/** Hora del último apagado del módulo (o de la desactivación de Tienda con él encendido). */
	const STOPPED = 'digitalisimo_subscriptions_stopped_at';
	/** Suscripciones con cobro automático atrasado que esperan la decisión del dueño (IDs). */
	const OVERDUE = 'digitalisimo_subscriptions_overdue';
	const HOOK    = 'digitalisimo_subscriptions_resume';
	/** Acción de admin-post de la decisión del dueño. */
	const ACTION = 'digitalisimo_subscriptions_overdue';
	/** Tope de la lista; si se llena, al decidir se vuelve a revisar (sin cobrar) para listar el resto. */
	const MAX_OVERDUE = 1000;
	/** La lista que vio el dueño (la decisión vale sólo para esas): array( hash, ids ). */
	const SHOWN = 'digitalisimo_subscriptions_overdue_shown';
	/** La lista se llenó: al decidir, se vuelve a revisar. */
	const TRUNCATED = 'digitalisimo_subscriptions_overdue_truncated';

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'batch' ), 10, 3 );
		add_action( 'init', array( __CLASS__, 'maybe_start' ), 30 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/** Con la marca puesta, arranca la puesta al día (una vez). */
	public static function maybe_start() {
		$mark = get_option( self::OPTION );
		if ( ! $mark || ! function_exists( 'as_schedule_single_action' ) || ! Manual_Renewal::safe_site() ) {
			return;
		}
		delete_option( self::OPTION );
		$since = is_array( $mark ) && isset( $mark['since'] ) ? (int) $mark['since'] : 0;
		$at    = is_array( $mark ) && isset( $mark['at'] ) ? (int) $mark['at'] : time();
		Manual_Renewal::queue_backfill();
		if ( as_has_scheduled_action( self::HOOK, null, Manual_Renewal::GROUP ) ) {
			// Ya había una revisión en curso (dos marcas seguidas): se reinicia sin ventana, sólo para listar.
			as_unschedule_all_actions( self::HOOK, null, Manual_Renewal::GROUP );
			$since = 0;
		}
		as_schedule_single_action( time() + 30, self::HOOK, array( 0, $since, $at ), Manual_Renewal::GROUP );
	}

	/**
	 * IDs de suscripciones activas o por cancelar con ID mayor que $after, en orden (directo de la base, para que la tanda
	 * no dependa de que el conjunto cambie mientras se recorre).
	 *
	 * @param int $after Último ID visto.
	 * @param int $limit Cuántos.
	 * @return int[]
	 */
	public static function ids_after( $after, $limit = 50 ) {
		global $wpdb;
		if ( 'yes' === get_option( 'woocommerce_custom_orders_table_enabled', 'no' ) ) {
			$sql = "SELECT id FROM {$wpdb->prefix}wc_orders WHERE type = 'shop_subscription' AND status IN ('wc-active','wc-pending-cancel') AND id > %d ORDER BY id ASC LIMIT %d";
		} else {
			$sql = "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'shop_subscription' AND post_status IN ('wc-active','wc-pending-cancel') AND ID > %d ORDER BY ID ASC LIMIT %d";
		}
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, (int) $after, (int) $limit ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- nombres fijos, valores preparados.
	}

	/**
	 * Una tanda de 50 suscripciones desde el ID $after, y la siguiente si hace falta.
	 *
	 * @param int $after Último ID visto.
	 * @param int $since Hora del apagado (0: no se sabe, como en el primer encendido o tras el cambio en un clic).
	 * @param int $at    Hora del reencendido (lo que el propio módulo atienda después no cuenta como «el original trabajó»).
	 * @return int Tareas vencidas que se programaron en esta tanda (las que no cobran nada, más los cobros dentro de la
	 *             ventana del apagado).
	 */
	public static function batch( $after = 0, $since = 0, $at = 0 ) {
		if ( ! Manual_Renewal::safe_site() || ! class_exists( 'WC_Subscriptions_Core_Plugin' ) ) {
			return 0;
		}
		$scheduler = \WC_Subscriptions_Core_Plugin::instance()->get_scheduler();
		if ( ! $scheduler instanceof \WCS_Action_Scheduler ) {
			return 0;
		}
		$since = max( 0, (int) $since );
		$at    = (int) $at > 0 ? (int) $at : time();
		if ( $since > 0 && self::others_ran_since( $since, $at ) ) {
			// Alguien atendió tareas de suscripciones después del apagado (el original): la ventana no vale, sólo se lista.
			$since = 0;
		}
		$ids     = self::ids_after( $after, 50 );
		$queued  = 0;
		$overdue = array();
		foreach ( $ids as $id ) {
			$subscription = wcs_get_subscription( $id );
			if ( ! $subscription || ! $subscription->has_status( array( 'active', 'pending-cancel' ) ) ) {
				continue;
			}
			$status = $subscription->get_status();
			$now    = time();
			$due    = (int) $subscription->get_time( 'next_payment' );
			if ( 'active' === $status && $due > 0 && $due <= $now ) {
				// Atrasada: no se pasa por update_status(), que desprogramaría un cobro ya aprobado y escalonado (su hora no es
				// la del vencimiento). Sólo se reponen sus otras fechas futuras que falten.
				foreach ( array( 'trial_end', 'end' ) as $date_type ) {
					$time = (int) $subscription->get_time( $date_type );
					if ( $time > $now && self::missing( $scheduler, $subscription, $date_type ) ) {
						$identity = $scheduler->get_scheduled_action_identity( $subscription, $date_type );
						$scheduler->schedule_action_add_only( $time, $identity );
					}
				}
			} else {
				// Las fechas futuras, como al cambiar de estado (sólo agrega o corrige; no duplica).
				$scheduler->update_status( $subscription, $status, $status );
			}
			// El vencimiento no cobra: termina o expira la suscripción.
			$end = (int) $subscription->get_time( 'end' );
			if ( $end > 0 && $end <= $now && self::missing( $scheduler, $subscription, 'end' ) ) {
				$queued += self::schedule( $scheduler, $subscription, 'end', $queued ) ? 1 : 0;
			}
			if ( 'active' !== $status || $subscription->is_manual() || $due <= 0 || $due > $now || ! self::missing( $scheduler, $subscription, 'next_payment' ) ) {
				continue;
			}
			$in_window   = $since > 0 && $due >= $since;
			$one_period  = wcs_add_time( $subscription->get_billing_interval(), $subscription->get_billing_period(), $due ) > $now;
			if ( $in_window && $one_period ) {
				$queued += self::schedule( $scheduler, $subscription, 'next_payment', $queued ) ? 1 : 0;
			} else {
				$overdue[] = (int) $subscription->get_id();
			}
		}
		if ( $overdue ) {
			self::remember( $overdue );
		}
		if ( 50 <= count( $ids ) && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + 10, self::HOOK, array( (int) end( $ids ), $since, $at ), Manual_Renewal::GROUP );
		}
		return $queued;
	}

	/**
	 * ¿Corrió alguna tarea de suscripciones programada entre el apagado ($since) y el reencendido ($at)? Con el módulo
	 * apagado nadie debía atenderlas (fallaban): si alguna se completó, el original trabajó en ese rato y lo que dejó
	 * atrasado no se cobra solo. Las que el propio módulo programa y atiende después de reencender no cuentan.
	 *
	 * @param int $since Hora del apagado.
	 * @param int $at    Hora del reencendido.
	 * @return bool
	 */
	private static function others_ran_since( $since, $at ) {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return true;
		}
		$done = as_get_scheduled_actions(
			array(
				'group'        => 'wc_subscription_scheduled_event',
				'status'       => 'complete',
				'date'         => gmdate( 'Y-m-d H:i:s', (int) $since ),
				'date_compare' => '>=',
				'orderby'      => 'date',
				'order'        => 'ASC',
				'per_page'     => 1,
			)
		);
		foreach ( (array) $done as $action ) {
			$schedule = is_object( $action ) && is_callable( array( $action, 'get_schedule' ) ) ? $action->get_schedule() : null;
			$date     = is_object( $schedule ) && is_callable( array( $schedule, 'get_date' ) ) ? $schedule->get_date() : null;
			// Sin fecha legible, se toma como que sí corrió (lo seguro: sólo se lista).
			if ( ! $date instanceof \DateTimeInterface || $date->getTimestamp() < (int) $at ) {
				return true;
			}
		}
		return false;
	}

	/** ¿Le falta la tarea pendiente de esa fecha? */
	private static function missing( $scheduler, $subscription, $date_type ) {
		$identity = $scheduler->get_scheduled_action_identity( $subscription, $date_type );
		return $identity && false === as_next_scheduled_action( $identity['hook'], $identity['args'] );
	}

	/** Programa ya (escalonado: una cada 30 segundos) la tarea vencida de esa fecha. */
	private static function schedule( $scheduler, $subscription, $date_type, $index ) {
		$identity = $scheduler->get_scheduled_action_identity( $subscription, $date_type );
		return $identity && $scheduler->schedule_action_add_only( time() + 60 + (int) $index * 30, $identity ) > 0;
	}

	/** Agrega IDs a la lista que espera la decisión del dueño. */
	private static function remember( array $ids ) {
		$list = array_values( array_unique( array_merge( self::overdue(), array_map( 'intval', $ids ) ) ) );
		if ( count( $list ) > self::MAX_OVERDUE ) {
			update_option( self::TRUNCATED, 1, false );
		}
		update_option( self::OVERDUE, array_slice( $list, 0, self::MAX_OVERDUE ), false );
	}

	/** @return int[] */
	public static function overdue() {
		$list = get_option( self::OVERDUE, array() );
		return is_array( $list ) ? array_values( array_filter( array_map( 'intval', $list ) ) ) : array();
	}

	/**
	 * Lo que la lista sigue teniendo pendiente: activa, automática, con el cobro vencido y sin tarea (una que ya se cobró,
	 * se pagó a mano o se canceló sale sola).
	 *
	 * @return \WC_Subscription[]
	 */
	public static function pending() {
		$out       = array();
		$scheduler = class_exists( 'WC_Subscriptions_Core_Plugin' ) ? \WC_Subscriptions_Core_Plugin::instance()->get_scheduler() : null;
		foreach ( self::overdue() as $id ) {
			$subscription = wcs_get_subscription( $id );
			if ( ! $subscription || ! $subscription->has_status( 'active' ) || $subscription->is_manual() ) {
				continue;
			}
			$due = (int) $subscription->get_time( 'next_payment' );
			if ( $due <= 0 || $due > time() || ( $scheduler instanceof \WCS_Action_Scheduler && ! self::missing( $scheduler, $subscription, 'next_payment' ) ) ) {
				continue;
			}
			$out[ $id ] = $subscription;
		}
		return $out;
	}

	/** ¿Puede la persona actual decidir cobros? Lo mismo que encender el módulo, y administrar la tienda. */
	public static function can_decide() {
		return current_user_can( 'manage_woocommerce' ) && ( current_user_can( 'activate_plugins' ) || current_user_can( 'manage_options' ) );
	}

	/** Aviso al dueño: cobros automáticos atrasados que no se cobran solos. */
	public static function notice() {
		if ( ! self::overdue() || ! self::can_decide() ) {
			return;
		}
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::HOOK, null, Manual_Renewal::GROUP ) ) {
			// La revisión sigue: no se ofrece decidir sobre una lista que todavía crece.
			self::show( 'subscriptions-overdue-checking', 'info', '<p>' . esc_html( 'Suscripciones está revisando las renovaciones atrasadas. Cuando termine, aquí verás la lista para decidir; no se cobra nada sin que lo decidas.' ) . '</p>', 'checking' );
			return;
		}
		$pending = self::pending();
		if ( ! $pending ) {
			delete_option( self::OVERDUE );
			return;
		}
		$ids  = array_keys( $pending );
		$hash = md5( implode( ',', $ids ) );
		update_option( self::SHOWN, array( 'hash' => $hash, 'ids' => $ids ), false );
		$items = array();
		foreach ( array_slice( $pending, 0, 20, true ) as $id => $subscription ) {
			$items[] = '<li><a href="' . esc_url( $subscription->get_edit_order_url() ) . '">#' . (int) $id . '</a> · ' . esc_html( wp_date( wc_date_format(), (int) $subscription->get_time( 'next_payment' ) ) ) . ' · ' . wp_kses_post( wc_price( $subscription->get_total(), array( 'currency' => $subscription->get_currency() ) ) ) . '</li>';
		}
		$more = count( $pending ) > 20 ? '<li>' . esc_html( sprintf( 'y %d más', count( $pending ) - 20 ) ) . '</li>' : '';
		$url  = static function ( $do ) use ( $hash ) {
			return wp_nonce_url( add_query_arg( array( 'action' => self::ACTION, 'do' => $do, 'list' => $hash ), admin_url( 'admin-post.php' ) ), self::ACTION . '_' . $do . '_' . $hash );
		};
		$html  = '<p><strong>' . esc_html( sprintf( 'Hay %d suscripción(es) con cobro automático atrasado que no se cobró.', count( $pending ) ) ) . '</strong> ';
		$html .= esc_html( 'Vencieron antes de encender Suscripciones (o del cambio desde el original), o tienen más de un periodo de atraso. No se cobra nada sin que lo decidas, y lo que decidas vale sólo para esta lista.' ) . '</p><ul style="list-style:disc;margin-left:2em">' . implode( '', $items ) . $more . '</ul><p>';
		$html .= '<a class="button button-primary" href="' . esc_url( $url( 'charge' ) ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( sprintf( 'Se cobrará una renovación a cada una de las %d con su forma de pago guardada. ¿Seguir?', count( $pending ) ) ) ) . ');">' . esc_html( 'Cobrar ahora con su forma de pago' ) . '</a> ';
		if ( Manual_Renewal::enabled() ) {
			$html .= '<a class="button" href="' . esc_url( $url( 'link' ) ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( 'Pasan a renovación manual: reciben un pedido con enlace de pago (todas las formas de pago) para esta renovación y las siguientes, y su tarjeta ya no se cobra sola. ¿Seguir?' ) ) . ');">' . esc_html( 'Mandar el pago con enlace (todas las formas de pago)' ) . '</a> ';
		}
		$html .= '<a class="button-link" href="' . esc_url( $url( 'dismiss' ) ) . '">' . esc_html( 'Dejarlas así' ) . '</a></p>';
		self::show( 'subscriptions-overdue', 'warning', $html, $hash );
	}

	/** Un aviso global con la X (el ayudante común; cerrado, vuelve si cambia la lista). */
	private static function show( $id, $type, $html, $hash ) {
		if ( class_exists( 'Digitalisimo_Notices' ) ) {
			\Digitalisimo_Notices::show( \Digitalisimo_Notices::site( $id ), $type, $html, array( 'hash' => (string) $hash, 'cap' => 'manage_woocommerce' ) );
		} else {
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado arriba.
		}
	}

	/** admin-post: la decisión del dueño sobre los cobros atrasados. */
	public static function handle() {
		if ( ! self::can_decide() ) {
			wp_die( esc_html( 'No tienes permiso para decidir cobros de suscripciones.' ), 403 );
		}
		$do   = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		$hash = isset( $_GET['list'] ) ? sanitize_key( wp_unslash( $_GET['list'] ) ) : '';
		check_admin_referer( self::ACTION . '_' . $do . '_' . $hash );
		self::decide( $do, $hash );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Aplica la decisión sobre la lista que vio el dueño ($hash): charge (cobra cada una con su forma de pago, escalonado),
	 * link (pasan a renovación manual: su pedido con enlace de pago, que admite todas las formas de pago, ahora y en los
	 * ciclos siguientes) o dismiss (las deja así). Sólo las de esa lista que sigan pendientes.
	 *
	 * @param string $do   Decisión.
	 * @param string $hash Huella de la lista mostrada.
	 * @return int Cuántas se atendieron.
	 */
	public static function decide( $do, $hash ) {
		$shown = get_option( self::SHOWN );
		if ( ! is_array( $shown ) || ! isset( $shown['hash'], $shown['ids'] ) || ! hash_equals( (string) $shown['hash'], (string) $hash ) ) {
			return 0;
		}
		$pending = array_intersect_key( self::pending(), array_flip( array_map( 'intval', (array) $shown['ids'] ) ) );
		$done    = 0;
		$left    = array();
		if ( 'charge' === $do && class_exists( 'WC_Subscriptions_Core_Plugin' ) ) {
			$scheduler = \WC_Subscriptions_Core_Plugin::instance()->get_scheduler();
			foreach ( $pending as $subscription ) {
				if ( $scheduler instanceof \WCS_Action_Scheduler && self::schedule( $scheduler, $subscription, 'next_payment', $done ) ) {
					$subscription->add_order_note( 'DIGITALÍSIMO Suscripciones: el dueño pidió cobrar la renovación atrasada.' );
					$done++;
				}
			}
		} elseif ( 'link' === $do ) {
			foreach ( $pending as $id => $subscription ) {
				$subscription->set_requires_manual_renewal( true );
				if ( ! Manual_Renewal::applies( $subscription ) ) {
					// La renovación manual no la atendería (apagada o total 0): se queda como estaba y en la lista.
					$subscription->set_requires_manual_renewal( false );
					$left[] = (int) $id;
					continue;
				}
				$subscription->add_order_note( 'DIGITALÍSIMO Suscripciones: pasa a renovación manual con enlace de pago, ahora y en los ciclos siguientes (el dueño lo decidió).' );
				$subscription->save();
				Manual_Renewal::schedule( $subscription );
				$done++;
			}
		} elseif ( 'dismiss' !== $do ) {
			return 0;
		}
		// Quedan en la lista las que siguen pendientes y no se decidieron ahora (más las que no se pudieron pasar a enlace).
		$rest = array_values( array_diff( array_keys( self::pending() ), array_keys( $pending ) ) );
		$rest = array_values( array_unique( array_merge( $rest, $left ) ) );
		if ( $rest ) {
			update_option( self::OVERDUE, $rest, false );
		} else {
			delete_option( self::OVERDUE );
		}
		delete_option( self::SHOWN );
		if ( get_option( self::TRUNCATED ) && function_exists( 'as_schedule_single_action' ) ) {
			// La lista se había llenado: se vuelve a revisar para listar el resto (sin ventana: no se cobra nada solo).
			delete_option( self::TRUNCATED );
			as_schedule_single_action( time() + 30, self::HOOK, array( 0, 0 ), Manual_Renewal::GROUP );
		}
		return 'dismiss' === $do ? count( $pending ) : $done;
	}
}
