<?php
/**
 * Puesta al día al volver a encender el módulo Suscripciones (o a activar Tienda con él encendido), con WordPress,
 * WooCommerce y Action Scheduler simulados: mientras estuvo apagado, Action Scheduler dio por fallidas las tareas que
 * vencieron sin quien las atendiera y no las repite. Al volver:
 *  - la marca arranca la puesta al día una vez (y el relleno de las renovaciones manuales);
 *  - las fechas futuras se reprograman con el programador del núcleo;
 *  - un cobro, un fin de prueba o un vencimiento que pasó sin tarea pendiente se programa ya, escalonado; uno que sí
 *    tiene su tarea no se duplica; una suspendida o cancelada no se toca; una por cancelar sólo pone al día su fin;
 *  - por tandas de 50; en una copia del sitio (staging) no hace nada.
 * Falla sin el código: el módulo no existe.
 */
require __DIR__ . '/fixtures/subscriptions-wp.php';
final class WCS_Staging { public static $dup = false; public static function is_duplicate_site() { return self::$dup; } }
function as_next_scheduled_action( $hook, $args = null, $group = '' ) { foreach ( $GLOBALS['t']['actions'] as $a ) if ( $a['hook'] === $hook && ( null === $args || $a['args'] == $args ) ) return $a['at']; return false; } // phpcs:ignore Universal.Operators.StrictComparisons
// El programador del núcleo, con lo que usa la puesta al día (sus fechas futuras las reprograma update_status()).
final class WCS_Action_Scheduler {
	public $updated = array();
	public function update_status( $subscription, $new, $old ) { $this->updated[] = $subscription->get_id(); }
	public function get_scheduled_action_identity( $subscription, $type ) {
		$hooks = array( 'next_payment' => 'woocommerce_scheduled_subscription_payment', 'trial_end' => 'woocommerce_scheduled_subscription_trial_end', 'end' => $subscription->has_status( 'pending-cancel' ) ? 'woocommerce_scheduled_subscription_end_of_prepaid_term' : 'woocommerce_scheduled_subscription_expiration' );
		return array( 'hook' => $hooks[ $type ], 'args' => array( 'subscription_id' => $subscription->get_id() ) );
	}
	public function schedule_action_add_only( $at, $identity ) { return $at > time() ? as_schedule_single_action( $at, $identity['hook'], $identity['args'], 'wc_subscription_scheduled_event' ) : 0; }
}
final class WC_Subscriptions_Core_Plugin { public static $scheduler; public static function instance() { return new self(); } public function get_scheduler() { return self::$scheduler; } }
$root = dirname( __DIR__ ) . '/digitalisimo-store/modules/subscriptions/';
require $root . 'includes/digitalisimo/class-manual-renewal.php';
require $root . 'includes/digitalisimo/class-resume.php';
use Digitalisimo\Subscriptions\Resume as RS;
WC_Subscriptions_Core_Plugin::$scheduler = new WCS_Action_Scheduler();
RS::init();
$now = time();
// Tareas de un gancho para una suscripción (sus argumentos van con nombre: subscription_id).
$by = static function ( $hook, $id ) { return array_values( array_filter( digi_actions( $hook ), static function ( $a ) use ( $id ) { return (int) ( $a['args']['subscription_id'] ?? 0 ) === (int) $id; } ) ); };
$payments = static function ( $id ) use ( $by ) { return $by( 'woocommerce_scheduled_subscription_payment', $id ); };

// Sin la marca, nada.
RS::maybe_start();
digi_check( array() === digi_actions( RS::HOOK ), 'Sin la marca de Tienda no se pone nada al día.' );

$missed   = digi_subscription( array( 'dates' => array( 'next_payment' => $now - 2 * DAY_IN_SECONDS ) ) );
$kept     = digi_subscription( array( 'dates' => array( 'next_payment' => $now - DAY_IN_SECONDS ) ) );
as_schedule_single_action( $now + 600, 'woocommerce_scheduled_subscription_payment', array( 'subscription_id' => $kept->get_id() ), 'wc_subscription_scheduled_event' );
$future   = digi_subscription( array( 'dates' => array( 'next_payment' => $now + 9 * DAY_IN_SECONDS ) ) );
$held     = digi_subscription( array( 'status' => 'on-hold', 'dates' => array( 'next_payment' => $now - 3 * DAY_IN_SECONDS ) ) );
$ending   = digi_subscription( array( 'status' => 'pending-cancel', 'dates' => array( 'next_payment' => $now - DAY_IN_SECONDS, 'end' => $now - HOUR_IN_SECONDS ) ) );
$trial    = digi_subscription( array( 'dates' => array( 'trial_end' => $now - HOUR_IN_SECONDS, 'next_payment' => $now + DAY_IN_SECONDS ) ) );

// En una copia del sitio, nada.
update_option( RS::OPTION, $now );
WCS_Staging::$dup = true;
RS::maybe_start();
digi_check( array() === digi_actions( RS::HOOK ) && false !== get_option( RS::OPTION, false ) && 0 === RS::batch( 0 ), 'En una copia del sitio (staging) no se pone nada al día ni se gasta la marca.' );
WCS_Staging::$dup = false;

RS::maybe_start();
digi_check( 1 === count( digi_actions( RS::HOOK ) ) && false === get_option( RS::OPTION, false ) && 1 === count( digi_actions( 'digitalisimo_subscriptions_backfill' ) ), 'La marca arranca la puesta al día una vez (y el relleno de las renovaciones manuales).' );
RS::maybe_start();
digi_check( 1 === count( digi_actions( RS::HOOK ) ), 'Una segunda carga no la repite.' );

$queued = RS::batch( 0 );
$scheduler = WC_Subscriptions_Core_Plugin::$scheduler;
digi_check( in_array( $future->get_id(), $scheduler->updated, true ) && in_array( $ending->get_id(), $scheduler->updated, true ) && ! in_array( $held->get_id(), $scheduler->updated, true ), 'Las fechas futuras de las activas y por cancelar se reprograman con el programador del núcleo (las suspendidas no).' );
$missed_payment = $payments( $missed->get_id() );
digi_check( 1 === count( $missed_payment ) && $missed_payment[0]['at'] > $now && $missed_payment[0]['at'] <= $now + 300, 'El cobro que venció mientras estaba apagado se programa ya (pronto, no en el pasado).' );
digi_check( 1 === count( $payments( $kept->get_id() ) ), 'Un cobro que sí tiene su tarea no se duplica.' );
digi_check( array() === $payments( $held->get_id() ) && array() === $payments( $ending->get_id() ) && array() === $payments( $future->get_id() ), 'Ni una suspendida, ni el cobro de una por cancelar, ni una fecha futura se programan como vencidos.' );
$prepaid = $by( 'woocommerce_scheduled_subscription_end_of_prepaid_term', $ending->get_id() );
$trials  = $by( 'woocommerce_scheduled_subscription_trial_end', $trial->get_id() );
digi_check( 1 === count( $prepaid ) && 1 === count( $trials ) && 3 === $queued, 'El fin de una por cancelar y un fin de prueba vencidos también se ponen al día (tres en total).' );
$times = array( $missed_payment[0]['at'], $prepaid[0]['at'], $trials[0]['at'] );
digi_check( count( array_unique( $times ) ) === 3, 'Escalonados: no todos a la vez.' );
digi_check( 0 === RS::batch( 0 ), 'Otra pasada no programa nada más.' );

// Por tandas de 50.
for ( $i = 0; $i < 55; $i++ ) digi_subscription( array( 'dates' => array( 'next_payment' => $now + DAY_IN_SECONDS ) ) );
$GLOBALS['t']['actions'] = array_filter( $GLOBALS['t']['actions'], static function ( $a ) { return RS::HOOK !== $a['hook']; } );
RS::batch( 0 );
$next = digi_actions( RS::HOOK );
digi_check( 1 === count( $next ) && array( 50 ) === $next[0]['args'], 'Con más de 50, la siguiente tanda se programa.' );
digi_done( 'Puesta al día del módulo Suscripciones' );
