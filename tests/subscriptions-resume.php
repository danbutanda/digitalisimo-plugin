<?php
/**
 * Puesta al día al volver a encender el módulo Suscripciones (o a activar Tienda con él encendido), con WordPress,
 * WooCommerce y Action Scheduler simulados. Mientras estuvo apagado, Action Scheduler dio por fallidas las tareas que
 * vencieron sin quien las atendiera. Al volver NUNCA se cobra solo nada que el dueño no haya visto:
 *  - en el primer encendido (o tras el cambio en un clic: no se sabe desde cuándo están atrasadas), ningún cobro
 *    automático atrasado se programa: quedan en una lista y el aviso pregunta (cobrar, pasar a pago con enlace o dejar);
 *  - tras un apagado, sólo se cobra lo que venció DENTRO de la ventana y con menos de un periodo de atraso; lo de antes o
 *    más atrasado, a la lista;
 *  - las de renovación manual no se tocan (su pedido con enlace lo programa el relleno, sin facturas repetidas);
 *  - un fin de prueba pasado no se repite; un vencimiento («end») sí se pone al día (no cobra);
 *  - se recorre por ID: una suscripción que cambia de estado a media puesta al día no corre la ventana;
 *  - en una copia del sitio (staging) no hace nada.
 * Falla sin el código: el módulo no existe.
 */
require __DIR__ . '/fixtures/subscriptions-wp.php';
final class WCS_Staging { public static $dup = false; public static function is_duplicate_site() { return self::$dup; } }
function as_next_scheduled_action( $hook, $args = null, $group = '' ) { foreach ( $GLOBALS['t']['actions'] as $a ) if ( $a['hook'] === $hook && ( null === $args || $a['args'] == $args ) ) return $a['at']; return false; } // phpcs:ignore Universal.Operators.StrictComparisons
function wp_kses_post( $s ) { return $s; } function wp_date( $f, $t ) { return gmdate( 'Y-m-d', (int) $t ); } function wp_json_encode( $v ) { return json_encode( $v ); } function wp_get_referer() { return false; }
final class WCS_Action_Scheduler {
	public $updated = array();
	// Como el real: desprograma el cobro pendiente cuya hora no es la del próximo pago (y reprograma las fechas futuras).
	public function update_status( $subscription, $new, $old ) {
		$this->updated[] = $subscription->get_id();
		foreach ( $GLOBALS['t']['actions'] as $id => $a ) if ( 'woocommerce_scheduled_subscription_payment' === $a['hook'] && (int) ( $a['args']['subscription_id'] ?? 0 ) === (int) $subscription->get_id() && (int) $a['at'] !== (int) $subscription->get_time( 'next_payment' ) ) unset( $GLOBALS['t']['actions'][ $id ] );
	}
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
$by = static function ( $hook, $id ) { return array_values( array_filter( digi_actions( $hook ), static function ( $a ) use ( $id ) { return (int) ( $a['args']['subscription_id'] ?? 0 ) === (int) $id; } ) ); };
$payments = static function ( $id ) use ( $by ) { return $by( 'woocommerce_scheduled_subscription_payment', $id ); };
$fresh = static function () { $GLOBALS['t']['actions'] = array(); $GLOBALS['t']['orders'] = array(); delete_option( RS::OVERDUE ); WC_Subscriptions_Core_Plugin::$scheduler = new WCS_Action_Scheduler(); };

// Sin la marca, nada; en una copia del sitio, nada (y la marca se guarda).
RS::maybe_start();
digi_check( array() === digi_actions( RS::HOOK ), 'Sin la marca de Tienda no se pone nada al día.' );
update_option( RS::OPTION, array( 'at' => $now, 'since' => 0 ) );
WCS_Staging::$dup = true;
RS::maybe_start();
digi_check( array() === digi_actions( RS::HOOK ) && false !== get_option( RS::OPTION, false ) && 0 === RS::batch( 0, 0 ), 'En una copia del sitio (staging) no se pone nada al día ni se gasta la marca.' );
WCS_Staging::$dup = false;
RS::maybe_start();
$start = digi_actions( RS::HOOK );
digi_check( 1 === count( $start ) && array( 0, 0, $now ) === $start[0]['args'] && false === get_option( RS::OPTION, false ) && 1 === count( digi_actions( 'digitalisimo_subscriptions_backfill' ) ), 'La marca arranca la puesta al día una vez, con la hora del apagado (0: no se sabe) y la del reencendido, y el relleno de las manuales.' );

/* ---------------------------------------------------------------- Primer encendido: nada se cobra solo */
$fresh();
$auto     = digi_subscription( array( 'manual' => false, 'dates' => array( 'next_payment' => $now - 40 * DAY_IN_SECONDS ) ) );
$auto2    = digi_subscription( array( 'manual' => false, 'dates' => array( 'next_payment' => $now - HOUR_IN_SECONDS ) ) );
$manual   = digi_subscription( array( 'manual' => true, 'dates' => array( 'next_payment' => $now - 3 * DAY_IN_SECONDS ) ) );
$future   = digi_subscription( array( 'manual' => false, 'dates' => array( 'next_payment' => $now + 9 * DAY_IN_SECONDS ) ) );
$trial    = digi_subscription( array( 'manual' => false, 'dates' => array( 'trial_end' => $now - 30 * DAY_IN_SECONDS, 'next_payment' => $now + DAY_IN_SECONDS ) ) );
$ending   = digi_subscription( array( 'status' => 'pending-cancel', 'manual' => false, 'dates' => array( 'next_payment' => $now - DAY_IN_SECONDS, 'end' => $now - HOUR_IN_SECONDS ) ) );
$expiring = digi_subscription( array( 'manual' => false, 'dates' => array( 'next_payment' => $now + DAY_IN_SECONDS, 'end' => $now - HOUR_IN_SECONDS ) ) );
$queued   = RS::batch( 0, 0 );
digi_check( array() === $payments( $auto->get_id() ) && array() === $payments( $auto2->get_id() ), 'Primer encendido (o tras el cambio en un clic): ningún cobro automático atrasado se programa solo, ni el de hace una hora.' );
digi_check( array( $auto->get_id(), $auto2->get_id() ) === RS::overdue(), 'Quedan en la lista para que el dueño decida.' );
digi_check( array() === $payments( $manual->get_id() ) && ! in_array( $manual->get_id(), RS::overdue(), true ), 'Una de renovación manual no se toca aquí (su pedido con enlace lo programa el relleno: sin facturas repetidas).' );
digi_check( array() === $by( 'woocommerce_scheduled_subscription_trial_end', $trial->get_id() ), 'Un fin de prueba pasado no se repite.' );
digi_check( 1 === count( $by( 'woocommerce_scheduled_subscription_end_of_prepaid_term', $ending->get_id() ) ) && 1 === count( $by( 'woocommerce_scheduled_subscription_expiration', $expiring->get_id() ) ) && 2 === $queued, 'Un vencimiento pasado sí se pone al día (no cobra: termina o expira).' );
digi_check( in_array( $future->get_id(), WC_Subscriptions_Core_Plugin::$scheduler->updated, true ), 'Las fechas futuras se reprograman con el programador del núcleo.' );

/* ---------------------------------------------------------------- Tras un apagado: sólo la ventana y un periodo */
$fresh();
$since   = $now - 3 * DAY_IN_SECONDS;
$inside  = digi_subscription( array( 'manual' => false, 'dates' => array( 'next_payment' => $now - DAY_IN_SECONDS ) ) );
$before  = digi_subscription( array( 'manual' => false, 'dates' => array( 'next_payment' => $now - 10 * DAY_IN_SECONDS ) ) );
$late    = digi_subscription( array( 'manual' => false, 'period' => 'day', 'dates' => array( 'next_payment' => $now - 2 * DAY_IN_SECONDS ) ) );
$kept    = digi_subscription( array( 'manual' => false, 'dates' => array( 'next_payment' => $now - DAY_IN_SECONDS ) ) );
as_schedule_single_action( $now + 600, 'woocommerce_scheduled_subscription_payment', array( 'subscription_id' => $kept->get_id() ), 'wc_subscription_scheduled_event' );
RS::batch( 0, $since );
$charge = $payments( $inside->get_id() );
digi_check( 1 === count( $charge ) && $charge[0]['at'] > $now && $charge[0]['at'] <= $now + 300, 'Lo que venció dentro de la ventana del apagado, con menos de un periodo de atraso, se cobra ya (es lo que habría corrido).' );
digi_check( array() === $payments( $before->get_id() ) && array() === $payments( $late->get_id() ) && array( $before->get_id(), $late->get_id() ) === RS::overdue(), 'Lo que venció antes del apagado, o con más de un periodo de atraso, no se cobra: a la lista.' );
digi_check( 1 === count( $payments( $kept->get_id() ) ), 'Un cobro que sí tiene su tarea no se duplica.' );
// Si después del apagado se completó alguna tarea de suscripciones (el original trabajó en medio), la ventana no vale.
$GLOBALS['t']['actions'] = array();
delete_option( RS::OVERDUE );
as_schedule_single_action( $now - DAY_IN_SECONDS, 'woocommerce_scheduled_subscription_payment', array( 'subscription_id' => 999 ), 'wc_subscription_scheduled_event' );
$GLOBALS['t']['actions'][ max( array_keys( $GLOBALS['t']['actions'] ) ) ]['status'] = 'complete';
RS::batch( 0, $since );
digi_check( array() === $payments( $inside->get_id() ) && in_array( $inside->get_id(), RS::overdue(), true ), 'Si el original atendió tareas después del apagado, ni lo de la ventana se cobra solo: se lista.' );
// Las que el propio módulo atiende después de reencender no cuentan (la puesta al día no se anula sola).
$GLOBALS['t']['actions'] = array();
delete_option( RS::OVERDUE );
as_schedule_single_action( $now + 5, 'woocommerce_scheduled_subscription_payment', array( 'subscription_id' => 998 ), 'wc_subscription_scheduled_event' );
$GLOBALS['t']['actions'][ max( array_keys( $GLOBALS['t']['actions'] ) ) ]['status'] = 'complete';
RS::batch( 0, $since, $now - 60 );
digi_check( 1 === count( $payments( $inside->get_id() ) ), 'Una tarea que el propio módulo completó tras reencender no anula la ventana.' );
$GLOBALS['t']['actions'] = array();
delete_option( RS::OVERDUE );
RS::batch( 0, $since );

/* ---------------------------------------------------------------- La decisión del dueño */
$list = RS::pending();
digi_check( array( $before->get_id(), $late->get_id() ) === array_keys( $list ), 'La lista muestra las que siguen pendientes.' );
$before->dates['next_payment'] = $now + 20 * DAY_IN_SECONDS; // Se pagó por otro lado mientras tanto.
digi_check( array( $late->get_id() ) === array_keys( RS::pending() ), 'Una que ya se cobró o se pagó sale sola de la lista.' );
ob_start(); $GLOBALS['t']['caps'] = array( 'manage_woocommerce' => true ); RS::notice(); $html = (string) ob_get_clean();
digi_check( '' === $html, 'Un gestor de tienda no decide cobros (pide lo mismo que encender el módulo).' );
$GLOBALS['t']['caps'] = array( 'manage_woocommerce' => true, 'activate_plugins' => true );
as_schedule_single_action( $now + 30, RS::HOOK, array( 50, $since ), 'digitalisimo-subscriptions' );
ob_start(); RS::notice(); $html = (string) ob_get_clean();
digi_check( false !== strpos( $html, 'está revisando' ) && false === strpos( $html, 'do=charge' ), 'Mientras la revisión sigue, no se ofrece decidir (la lista todavía crece).' );
as_unschedule_all_actions( RS::HOOK );
ob_start(); RS::notice(); $html = (string) ob_get_clean();
$shown = get_option( RS::SHOWN );
digi_check( false !== strpos( $html, 'No se cobra nada sin que lo decidas' ) && false !== strpos( $html, 'do=charge' ) && false !== strpos( $html, 'do=link' ) && false !== strpos( $html, 'do=dismiss' ) && false !== strpos( $html, '#' . $late->get_id() ), 'El aviso lista las suscripciones y ofrece cobrar, mandar el pago con enlace o dejarlas así.' );
digi_check( 0 === RS::decide( 'charge', 'otra-lista' ) && array() === $payments( $late->get_id() ), 'Una decisión sobre otra lista (no la que vio el dueño) no hace nada.' );
$extra = digi_subscription( array( 'manual' => false, 'dates' => array( 'next_payment' => $now - 20 * DAY_IN_SECONDS ) ) );
RS::batch( $late->get_id(), $since ); // La lista crece después de que el dueño la vio.
digi_check( in_array( $extra->get_id(), RS::overdue(), true ), '(Llega una más a la lista.)' );
digi_check( 1 === RS::decide( 'charge', $shown['hash'] ) && 1 === count( $payments( $late->get_id() ) ) && array() === $payments( $extra->get_id() ) && array( $extra->get_id() ) === RS::overdue(), 'Cobrar: sólo las que vio el dueño (con su nota); la que llegó después sigue en la lista.' );
RS::batch( 0, 0 ); // Otra revisión mientras el cobro aprobado espera su turno escalonado.
digi_check( 1 === count( $payments( $late->get_id() ) ) && ! in_array( $late->get_id(), RS::overdue(), true ), 'Una revisión nueva no cancela un cobro que el dueño ya aprobó (ni lo vuelve a listar).' );
$fresh();
$a = digi_subscription( array( 'manual' => false, 'dates' => array( 'next_payment' => $now - 5 * DAY_IN_SECONDS ) ) );
RS::batch( 0, 0 );
ob_start(); RS::notice(); ob_end_clean();
digi_check( 1 === RS::decide( 'link', get_option( RS::SHOWN )['hash'] ) && $a->is_manual() && array() === $payments( $a->get_id() ) && false !== strpos( implode( ' ', $a->notes ), 'enlace de pago' ), 'Pago con enlace: pasa a renovación manual (todas las formas de pago), sin cobrar la tarjeta.' );
$fresh();
digi_subscription( array( 'manual' => false, 'dates' => array( 'next_payment' => $now - 5 * DAY_IN_SECONDS ) ) );
RS::batch( 0, 0 );
ob_start(); RS::notice(); ob_end_clean();
digi_check( 1 === RS::decide( 'dismiss', get_option( RS::SHOWN )['hash'] ) && array() === RS::overdue() && array() === digi_actions( 'woocommerce_scheduled_subscription_payment' ), 'Dejarlas así: no se cobra nada y la lista se vacía.' );

// Pago con enlace con la renovación manual apagada: no la atendería nadie; se queda como estaba y en la lista.
$fresh();
update_option( 'digitalisimo_subscriptions_manual_renewal', 'no' );
$b = digi_subscription( array( 'manual' => false, 'dates' => array( 'next_payment' => $now - 5 * DAY_IN_SECONDS ) ) );
RS::batch( 0, 0 );
ob_start(); RS::notice(); $html = (string) ob_get_clean();
digi_check( false === strpos( $html, 'do=link' ) && 0 === RS::decide( 'link', get_option( RS::SHOWN )['hash'] ) && ! $b->is_manual() && array( $b->get_id() ) === RS::overdue(), 'Con la renovación manual apagada no se ofrece el pago con enlace, y si se pide no deja la suscripción sin quien la renueve.' );
delete_option( 'digitalisimo_subscriptions_manual_renewal' );
// Una lista llena (más de 1000): al decidir se vuelve a revisar, sin ventana, para listar el resto.
update_option( RS::TRUNCATED, 1 );
ob_start(); RS::notice(); ob_end_clean();
RS::decide( 'dismiss', get_option( RS::SHOWN )['hash'] );
$again = digi_actions( RS::HOOK );
digi_check( 1 === count( $again ) && array( 0, 0 ) === $again[0]['args'] && false === get_option( RS::TRUNCATED ), 'Si la lista se llenó, al decidir se vuelve a revisar (sin cobrar) para listar el resto.' );

/* ---------------------------------------------------------------- Por ID, por tandas */
$fresh();
$subs = array();
for ( $i = 0; $i < 55; $i++ ) $subs[] = digi_subscription( array( 'manual' => false, 'dates' => array( 'next_payment' => $now + DAY_IN_SECONDS ) ) );
RS::batch( 0, $since, $now );
$next = digi_actions( RS::HOOK );
digi_check( 1 === count( $next ) && array( $subs[49]->get_id(), $since, $now ) === array_map( 'intval', $next[0]['args'] ), 'Con más de 50, la siguiente tanda sigue desde el último ID visto (y lleva la hora del apagado).' );
$subs[3]->status = 'cancelled'; // Cambia de estado a media puesta al día.
WC_Subscriptions_Core_Plugin::$scheduler->updated = array();
RS::batch( $subs[49]->get_id(), $since );
digi_check( array_map( static function ( $s ) { return $s->get_id(); }, array_slice( $subs, 50 ) ) === WC_Subscriptions_Core_Plugin::$scheduler->updated, 'La segunda tanda recorre exactamente las que faltaban (ninguna se salta aunque otra cambió de estado).' );
digi_done( 'Puesta al día del módulo Suscripciones' );
