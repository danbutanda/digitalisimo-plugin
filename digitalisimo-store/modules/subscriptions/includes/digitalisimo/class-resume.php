<?php
/**
 * Puesta al día al volver a encender el módulo (o a activar Tienda con el módulo encendido).
 *
 * Mientras el módulo está apagado nadie atiende las tareas programadas de las suscripciones: Action Scheduler marca
 * como fallida la que vence sin quien la atienda y no la repite. Al volver, Tienda deja la marca OPTION y aquí, por
 * tandas de 50 suscripciones activas o por cancelar:
 *  - se vuelven a programar sus fechas futuras con el programador del núcleo (lo mismo que hace al cambiar de estado);
 *  - un cobro, un fin de prueba o un vencimiento que pasó mientras estaba apagado y no tiene tarea pendiente se programa
 *    ya, escalonado (uno cada 30 segundos), con la misma tarea que habría corrido: una renovación manual pasa por su
 *    pedido y su gracia, y una automática se cobra con su pasarela, como si la tarea hubiera corrido tarde;
 *  - las renovaciones manuales vuelven a programar su pedido anticipado y sus avisos (Manual_Renewal::queue_backfill()).
 * Un reintento de pago vencido no se repite (lo decide la pasarela). En una copia del sitio no hace nada.
 */
namespace Digitalisimo\Subscriptions;

defined( 'ABSPATH' ) || exit;

final class Resume {
	/** Marca que deja Tienda al encender el módulo o al activarse con él encendido. */
	const OPTION = 'digitalisimo_subscriptions_resume';
	const HOOK   = 'digitalisimo_subscriptions_resume';
	/** Fechas vencidas que se ponen al día (el reintento de pago no). */
	const PAST = array( 'next_payment', 'trial_end', 'end' );

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'batch' ), 10, 1 );
		add_action( 'init', array( __CLASS__, 'maybe_start' ), 30 );
	}

	/** Con la marca puesta, arranca la puesta al día (una vez). */
	public static function maybe_start() {
		if ( ! get_option( self::OPTION ) || ! function_exists( 'as_schedule_single_action' ) || ! Manual_Renewal::safe_site() ) {
			return;
		}
		delete_option( self::OPTION );
		Manual_Renewal::queue_backfill();
		if ( ! as_has_scheduled_action( self::HOOK, null, Manual_Renewal::GROUP ) ) {
			as_schedule_single_action( time() + 30, self::HOOK, array( 0 ), Manual_Renewal::GROUP );
		}
	}

	/**
	 * Una tanda de 50 suscripciones, y la siguiente si hace falta.
	 *
	 * @param int $offset Desde cuál.
	 * @return int Tareas vencidas que se programaron en esta tanda.
	 */
	public static function batch( $offset = 0 ) {
		if ( ! Manual_Renewal::safe_site() || ! class_exists( 'WC_Subscriptions_Core_Plugin' ) ) {
			return 0;
		}
		$scheduler = \WC_Subscriptions_Core_Plugin::instance()->get_scheduler();
		if ( ! $scheduler instanceof \WCS_Action_Scheduler ) {
			return 0;
		}
		$offset        = max( 0, (int) $offset );
		$subscriptions = wcs_get_subscriptions(
			array(
				'subscription_status'    => array( 'active', 'pending-cancel' ),
				'subscriptions_per_page' => 50,
				'offset'                 => $offset,
			)
		);
		$queued = 0;
		foreach ( $subscriptions as $subscription ) {
			$status = $subscription->get_status();
			// Las fechas futuras, como al cambiar de estado (sólo agrega o corrige; no duplica).
			$scheduler->update_status( $subscription, $status, $status );
			foreach ( self::PAST as $date_type ) {
				$time = (int) $subscription->get_time( $date_type );
				if ( $time <= 0 || $time > time() ) {
					continue;
				}
				if ( 'end' !== $date_type && 'active' !== $status ) {
					continue;
				}
				$identity = $scheduler->get_scheduled_action_identity( $subscription, $date_type );
				if ( ! $identity || false !== as_next_scheduled_action( $identity['hook'], $identity['args'] ) ) {
					continue;
				}
				// Escalonado: una cada 30 segundos, no todas a la vez.
				if ( $scheduler->schedule_action_add_only( time() + 60 + ( $offset + $queued ) * 30, $identity ) ) {
					$queued++;
				}
			}
		}
		if ( 50 <= count( $subscriptions ) && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + 10, self::HOOK, array( $offset + 50 ), Manual_Renewal::GROUP );
		}
		return $queued;
	}
}
