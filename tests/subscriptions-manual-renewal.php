<?php
/**
 * Renovación manual con cualquier método (docs/SUSCRIPCIONES.md, 3.3 y 3.4, y la idempotencia de la sección 4), con
 * WordPress, WooCommerce y Action Scheduler simulados (tests/fixtures/subscriptions-wp.php):
 *  - días de anticipo y de gracia por periodo (30/15/10 y 7/5), nunca más de medio periodo, con sus filtros;
 *  - el pedido anticipado del ciclo se crea una vez (también si se pide otra vez o el día del vencimiento), lleva su
 *    ciclo y avisa una vez; con el candado ocupado no crea nada y se reprograma;
 *  - el vencimiento no suspende (prepare_renewal() del original se salta) y la gracia termina en on-hold con la marca;
 *  - un pedido on-hold no renueva; pagar adelanta desde el vencimiento una vez por ciclo y avisa una vez, también al
 *    reactivar una vencida (el original recalcula desde el vencimiento por el filtro); un segundo pago del mismo periodo
 *    no adelanta y avisa para reembolsar;
 *  - «Registrar pago manual»: vista previa, varios periodos, el pedido anticipado si existe y la clave contra duplicados.
 */
require __DIR__ . '/fixtures/subscriptions-wp.php';
// Sitio duplicado (staging) del original: el módulo no crea pedidos ni manda avisos en una copia.
// El cobro programado del original para una pasarela automática (lo pide el fin de la gracia si la pasarela volvió).
final class WC_Subscriptions_Payment_Gateways { public static $charged = array(); public static function gateway_scheduled_subscription_payment( $sub ) { self::$charged[] = $sub->get_id(); } }
function wc_get_payment_gateway_by_order( $order ) { return 'tarjeta'; }
function as_schedule_recurring_action( $at, $every, $hook, $args = array(), $group = '' ) { return as_schedule_single_action( $at, $hook, $args, $group ); }
final class WCS_Staging { public static $dup = false; public static function is_duplicate_site() { return self::$dup; } }
$root = dirname( __DIR__ ) . '/digitalisimo-store/modules/subscriptions/';
require $root . 'src/Internal/Concurrency/Subscription_Lock.php';
require $root . 'includes/digitalisimo/class-manual-renewal.php';
require $root . 'includes/digitalisimo/class-manual-payment.php';

use Digitalisimo\Subscriptions\Manual_Renewal as R;
use Digitalisimo\Subscriptions\Manual_Payment as P;

R::init();
P::init();
// El registro del pago del original (WC_Subscriptions_Renewal_Order::maybe_record_subscription_payment, prioridad 10):
// sólo reactiva una suscripción que no está activa, recalculando el próximo pago como WC_Subscription::calculate_date().
add_action( 'woocommerce_order_status_changed', static function ( $order_id, $old, $new ) {
	$order = wc_get_order( $order_id );
	$sub   = $order ? wcs_get_subscription( $order->subscription_id ) : false;
	if ( ! $sub || ! in_array( $new, array( 'processing', 'completed' ), true ) || ! in_array( $old, array( 'pending', 'on-hold', 'failed' ), true ) || $sub->has_status( 'active' ) ) return;
	if ( ! empty( $GLOBALS['t']['not_last'] ) ) return; // Otro pedido de renovación es el último: el original no reactiva.
	$sub->payment_complete_for_order( $order );
}, 10, 3 );
$count = static function ( $hook, $sub ) { $n = 0; foreach ( $GLOBALS['t']['fired'][ $hook ] ?? array() as $args ) if ( is_object( $args[0] ) && $args[0]->get_id() === $sub->get_id() ) $n++; return $n; };

/* ---------------------------------------------------------------- Reglas */
$yearly  = digi_subscription( array( 'period' => 'year' ) );
$half    = digi_subscription( array( 'period' => 'month', 'interval' => 6 ) );
$monthly = digi_subscription();
$weekly  = digi_subscription( array( 'period' => 'week' ) );
digi_check( 30 === R::advance_days( $yearly ) && 15 === R::advance_days( $half ) && 10 === R::advance_days( $monthly ), 'Anticipo de fábrica 30, 15 y 10 días.' );
digi_check( 7 === R::grace_days( $yearly ) && 5 === R::grace_days( $monthly ), 'Gracia de fábrica 7 y 5 días.' );
digi_check( 3 === R::advance_days( $weekly ) && 3 === R::grace_days( $weekly ), 'Nunca más de medio periodo (semanal: 3 días).' );
update_option( 'digitalisimo_subscriptions_advance_month', '20' );
digi_check( 15 === R::advance_days( $monthly ), 'Un ajuste mayor que medio periodo se recorta.' );
delete_option( 'digitalisimo_subscriptions_advance_month' );
add_filter( 'digitalisimo_subscriptions_advance_days', static function ( $d, $s ) { return 'year' === $s->get_billing_period() ? 45 : $d; }, 10, 2 );
digi_check( 45 === R::advance_days( $yearly ), 'Hosting puede pedir sus propios días por el filtro.' );
$GLOBALS['t']['hooks']['digitalisimo_subscriptions_advance_days'] = array();
$auto = digi_subscription( array( 'manual' => false ) );
digi_check( ! R::applies( $auto ) && R::applies( $monthly ), 'Sólo las suscripciones manuales con importe y próximo pago.' );
update_option( R::OPTION_ENABLED, 'no' );
digi_check( ! R::applies( $monthly ), 'Apagado, se comporta como el original.' );
delete_option( R::OPTION_ENABLED );

/* ---------------------------------------------------------------- Pedido anticipado */
$sub = digi_subscription( array( 'dates' => array( 'next_payment' => digi_now() + 20 * DAY_IN_SECONDS ) ) );
$due = $sub->get_time( 'next_payment' );
R::schedule( $sub );
$adv = digi_actions( R::HOOK_ADVANCE, $sub->get_id() );
digi_check( 1 === count( $adv ) && $due - 10 * DAY_IN_SECONDS === $adv[0]['at'] && array( $sub->get_id(), $due ) === $adv[0]['args'], 'Programa el pedido 10 días antes del vencimiento, con su ciclo.' );
digi_check( 1 === count( digi_actions( R::HOOK_REMIND, $sub->get_id() ) ), 'Y el recordatorio a 7 días.' );
R::schedule( $sub );
digi_check( 1 === count( digi_actions( R::HOOK_ADVANCE, $sub->get_id() ) ), 'Programarlo otra vez no duplica la acción.' );
digi_check( 'created' === R::advance( $sub->get_id(), $due ), 'La acción crea el pedido del ciclo.' );
digi_check( 1 === count( $sub->orders ) && $sub->get_id() . '|' . $due === wc_get_order( $sub->orders[0] )->get_meta( R::META_CYCLE ), 'Un pedido con su ciclo.' );
digi_check( 'active' === $sub->status && 1 === did_action( 'woocommerce_generated_manual_renewal_order' ), 'La suscripción sigue activa y el aviso con el enlace sale una vez.' );
digi_check( 'exists' === R::advance( $sub->get_id(), $due ) && 1 === count( $sub->orders ), 'Pedirlo otra vez no crea otro pedido.' );
digi_check( 'stale' === R::advance( $sub->get_id(), $due - DAY_IN_SECONDS ), 'Una acción de un vencimiento que ya no vale no hace nada.' );
digi_check( 1 === count( digi_actions( R::HOOK_GRACE, $sub->get_id() ) ) && $due + 5 * DAY_IN_SECONDS === digi_actions( R::HOOK_GRACE, $sub->get_id() )[0]['at'], 'Programa el fin de la gracia a 5 días del vencimiento.' );
// Recordatorio a 7 días: el pedido sigue sin pagar.
digi_check( 'sent' === R::remind( $sub->get_id(), $due ) && array( $sub->orders[0] ) === ( $GLOBALS['t']['invoices'] ?? array() ), 'El recordatorio vuelve a mandar la factura de renovación.' );

/* ---------------------------------------------------------------- Candado */
$busy = digi_subscription();
$bdue = $busy->get_time( 'next_payment' );
$GLOBALS['wpdb']->rows[ 'digitalisimo_subscriptions_lock_' . $busy->get_id() ] = ( digi_now() + 600 ) . ':otro';
$before = count( $GLOBALS['t']['actions'] );
digi_check( 'locked' === R::advance( $busy->get_id(), $bdue ) && array() === $busy->orders, 'Con el candado de otro proceso no crea nada.' );
$last = end( $GLOBALS['t']['actions'] );
digi_check( count( $GLOBALS['t']['actions'] ) === $before + 1 && R::HOOK_ADVANCE === $last['hook'] && $last['at'] >= time() + R::RETRY_WAIT - 5, 'Y se reprograma en cinco minutos.' );
$GLOBALS['wpdb']->rows[ 'digitalisimo_subscriptions_lock_' . $busy->get_id() ] = ( time() - 5 ) . ':caducado';
digi_check( 'created' === R::advance( $busy->get_id(), $bdue ) && 1 === count( $busy->orders ), 'Un candado caducado se toma (compare-and-set) y el pedido se crea.' );
digi_check( ! isset( $GLOBALS['wpdb']->rows[ 'digitalisimo_subscriptions_lock_' . $busy->get_id() ] ), 'El candado se suelta al terminar.' );

/* ---------------------------------------------------------------- Vencimiento y gracia */
$late = digi_subscription();
$ldue = $late->get_time( 'next_payment' );
R::due( $late->get_id() );
digi_check( 1 === count( $late->orders ) && 'active' === $late->status, 'El día del vencimiento, sin pedido anticipado, se crea el del ciclo y la suscripción sigue activa.' );
digi_check( true === apply_filters( 'digitalisimo_subscriptions_skip_prepare_renewal', false, $late->get_id() ) && false === apply_filters( 'digitalisimo_subscriptions_skip_prepare_renewal', false, $auto->get_id() ), 'prepare_renewal() del original se salta sólo para la que atendió este módulo.' );
R::due( $late->get_id() );
digi_check( 1 === count( $late->orders ), 'Otra vez el vencimiento no crea otro pedido.' );
digi_check( 'on-hold' === R::grace_end( $late->get_id(), $ldue ) && 'on-hold' === $late->status && $ldue === (int) $late->get_meta( R::META_OVERDUE ), 'Sin pago al final de la gracia: on-hold con la marca de vencida.' );
digi_check( 1 === did_action( 'digitalisimo_subscriptions_overdue' ), 'El vencimiento se avisa a los demás módulos.' );
$lorder = wc_get_order( $late->orders[0] );
$lorder->update_status( 'on-hold' );
digi_check( 'on-hold' === $late->status && $ldue === $late->get_time( 'next_payment' ), 'Un pedido on-hold (ficha sin pagar) no reactiva ni adelanta.' );
$lorder->update_status( 'processing' );
digi_check( 'active' === $late->status && wcs_add_time( 1, 'month', $ldue ) === $late->get_time( 'next_payment' ), 'Pagar la vencida la reactiva y el próximo pago sale del vencimiento, no de la fecha de pago.' );
digi_check( 1 === $count( 'woocommerce_subscription_renewal_payment_complete', $late ) && '' === $late->get_meta( R::META_OVERDUE ), 'El pago se avisa una sola vez y la marca de vencida se quita.' );

/* ---------------------------------------------------------------- Pago antes de tiempo */
$order = wc_get_order( $sub->orders[0] );
$order->update_status( 'processing' );
digi_check( wcs_add_time( 1, 'month', $due ) === $sub->get_time( 'next_payment' ) && 'active' === $sub->status, 'Pagar antes del vencimiento adelanta un periodo desde el vencimiento.' );
digi_check( 1 === $count( 'woocommerce_subscription_renewal_payment_complete', $sub ) && array( $order->get_id() ) === $sub->completed_for, 'Y avisa el pago con los ganchos del original, una vez.' );
digi_check( array() === digi_actions( R::HOOK_GRACE, $sub->get_id() ) && array() === array_filter( digi_actions( R::HOOK_REMIND, $sub->get_id() ), static function ( $a ) use ( $due ) { return $a['args'][1] === $due; } ), 'El fin de la gracia y el recordatorio de ese ciclo se quitan.' );
$order->update_status( 'completed' );
digi_check( wcs_add_time( 1, 'month', $due ) === $sub->get_time( 'next_payment' ) && 1 === $count( 'woocommerce_subscription_renewal_payment_complete', $sub ), 'Completar el pedido no adelanta otra vez ni repite el aviso.' );
digi_check( 1 === count( array_filter( digi_actions( R::HOOK_ADVANCE, $sub->get_id() ), static function ( $a ) use ( $due ) { return $a['args'][1] === wcs_add_time( 1, 'month', $due ); } ) ), 'Queda programado el pedido anticipado del ciclo siguiente.' );
// Un segundo pedido pagado para el mismo periodo (una ficha pagada después de otro pago): no adelanta y avisa.
$dup = wcs_create_renewal_order( $sub );
$dup->update_meta_data( R::META_CYCLE, $sub->get_id() . '|' . $due );
$next_before = $sub->get_time( 'next_payment' );
$dup->update_status( 'processing' );
digi_check( $next_before === $sub->get_time( 'next_payment' ) && 1 === count( $GLOBALS['t']['mails'] ) && false !== strpos( $GLOBALS['t']['mails'][0]['subject'], 'URGENT' ), 'El mismo periodo pagado dos veces no adelanta dos periodos y avisa al dueño para reembolsar.' );

/* ---------------------------------------------------------------- Registrar pago manual */
$m    = digi_subscription( array( 'period' => 'year', 'dates' => array( 'next_payment' => digi_now() + 20 * DAY_IN_SECONDS ) ) );
$mdue = $m->get_time( 'next_payment' );
R::advance( $m->get_id(), $mdue ); // ya tenía su pedido anticipado
$pre  = P::preview( $m, 2 );
digi_check( array( $mdue, wcs_add_time( 1, 'year', $mdue ) ) === $pre['covers'] && wcs_add_time( 2, 'year', $mdue ) === $pre['next'], 'La vista previa da los periodos pagados y el próximo pago.' );
$data = array( 'amount' => '2000.00', 'date' => gmdate( 'Y-m-d', digi_now() ), 'reference' => 'TR-55', 'method' => 'transfer', 'periods' => 2 );
$paid = P::record( $m, $data, 1 );
digi_check( is_array( $paid ) && 2 === count( $paid ) && $paid[0] === $m->orders[0], 'Dos periodos: usa el pedido anticipado y crea el siguiente.' );
digi_check( wcs_add_time( 2, 'year', $mdue ) === $m->get_time( 'next_payment' ) && 'active' === $m->status, 'El próximo pago queda dos periodos después del vencimiento.' );
digi_check( 2 === count( array_filter( $paid, static function ( $id ) { $o = wc_get_order( $id ); return 'processing' === $o->status && P::METHOD === $o->method && 'TR-55' === $o->get_meta( '_digitalisimo_manual_payment' )['reference']; } ) ), 'Cada pedido pagado con «Pago manual» y su referencia.' );
digi_check( 2 === $count( 'woocommerce_subscription_renewal_payment_complete', $m ), 'Un aviso de pago por periodo.' );
$again = P::record( $m, $data, 1 );
digi_check( is_wp_error( $again ) && 'duplicate' === $again->get_error_code() && wcs_add_time( 2, 'year', $mdue ) === $m->get_time( 'next_payment' ), 'El mismo pago (fecha, monto y referencia) no se registra dos veces.' );
$other = P::record( $m, array( 'reference' => 'TR-56' ) + $data, 1 );
digi_check( is_array( $other ) && wcs_add_time( 4, 'year', $mdue ) === $m->get_time( 'next_payment' ), 'Otro pago con otra referencia sí.' );
$GLOBALS['t']['fail_create'] = true;
$failed = P::record( digi_subscription(), array( 'reference' => 'X' ) + $data, 1 );
$GLOBALS['t']['fail_create'] = false;
digi_check( is_wp_error( $failed ) && 'order' === $failed->get_error_code(), 'Si no se puede crear el pedido, lo dice.' );

/* ---------------------------------------------------------------- Revisión: pagar el pedido anticipado y casos límite */
$k    = digi_subscription( array( 'dates' => array( 'next_payment' => digi_now() + 9 * DAY_IN_SECONDS ) ) );
$kdue = $k->get_time( 'next_payment' );
R::advance( $k->get_id(), $kdue );
$kord = wc_get_order( $k->orders[0] );
digi_check( true === apply_filters( 'digitalisimo_subscriptions_renewal_order_payable', false, $k, $kord ), 'El pedido del ciclo se puede pagar con la suscripción activa (el original sólo deja con on-hold o pendiente).' );
$other_order = wcs_create_renewal_order( $k );
digi_check( false === apply_filters( 'digitalisimo_subscriptions_renewal_order_payable', false, $k, $other_order ), 'Un pedido de renovación que no es del ciclo vigente sigue sin poder pagarse con la suscripción activa.' );
unset( $GLOBALS['t']['orders'][ $other_order->get_id() ] );
$k->orders = array( $kord->get_id() );
digi_check( false === apply_filters( 'digitalisimo_subscriptions_fail_subscription_for_order', true, $k, $kord ), 'Un pago fallido del pedido anticipado no suspende antes del vencimiento.' );
digi_check( false === apply_filters( 'woocommerce_subscriptions_can_user_renew_early', true, $k, 1, '' ), 'Con el pedido del ciclo pendiente no se ofrece «Renovar ahora» (dejaría el del ciclo vivo).' );
// El dueño mueve el próximo pago: el pedido del ciclo anterior ya no vale y se cancela.
$k->update_dates( array( 'next_payment' => $kdue + 5 * DAY_IN_SECONDS ) );
digi_check( 'cancelled' === $kord->status, 'Al mover la fecha, el pedido de un vencimiento que ya pasó de largo se cancela.' );
$mails_before = count( $GLOBALS['t']['mails'] );
$next_before  = $k->get_time( 'next_payment' );
$kord->update_status( 'processing' ); // la ficha de ese pedido se pagó de todos modos
digi_check( $next_before === $k->get_time( 'next_payment' ) && count( $GLOBALS['t']['mails'] ) === $mails_before + 1, 'Si aun así se paga el pedido cancelado, no adelanta nada y avisa al dueño para reembolsar.' );

// Carrera: el pago llega cuando la suscripción ya está en on-hold y el original no la reactiva (no es el último pedido).
$c    = digi_subscription();
$cdue = $c->get_time( 'next_payment' );
R::advance( $c->get_id(), $cdue );
R::grace_end( $c->get_id(), $cdue );
$GLOBALS['t']['not_last'] = true;
wc_get_order( $c->orders[0] )->update_status( 'processing' );
$GLOBALS['t']['not_last'] = false;
digi_check( 'active' === $c->status && wcs_add_time( 1, 'month', $cdue ) === $c->get_time( 'next_payment' ) && 1 === $count( 'woocommerce_subscription_renewal_payment_complete', $c ), 'Pagada y vencida sin que el original la reactive: se adelanta desde el vencimiento y se reactiva aquí, una vez.' );

// Una copia (staging): ni pedidos ni avisos.
WCS_Staging::$dup = true;
$s = digi_subscription();
digi_check( 'unsafe' === R::advance( $s->get_id(), $s->get_time( 'next_payment' ) ) && array() === $s->orders && 'unsafe' === R::grace_end( $s->get_id(), $s->get_time( 'next_payment' ) ), 'En una copia del sitio no se crean pedidos ni se suspende nada.' );
R::due( $s->get_id() );
digi_check( array() === $s->orders && false === apply_filters( 'digitalisimo_subscriptions_skip_prepare_renewal', false, $s->get_id() ), 'Y el vencimiento queda en manos del original (que en una copia calla los correos).' );
WCS_Staging::$dup = false;

// Pago manual sobre una vencida de varios periodos: la vista previa dice lo que pasa de verdad.
$o = digi_subscription( array( 'dates' => array( 'next_payment' => digi_now() - 70 * DAY_IN_SECONDS ) ) );
$o->status = 'on-hold';
$o->update_meta_data( R::META_OVERDUE, $o->get_time( 'next_payment' ) );
$opre = P::preview( $o, 1 );
$ores = P::record( $o, array( 'amount' => '100', 'date' => gmdate( 'Y-m-d', digi_now() ), 'reference' => 'V-1', 'method' => 'cash', 'periods' => 1 ), 1 );
digi_check( is_array( $ores ) && 1 === count( $ores ) && $opre['next'] === $o->get_time( 'next_payment' ) && $opre['next'] > digi_now() && 'active' === $o->status, 'Vencida varios periodos: el pago la reactiva y el próximo pago es el de la vista previa (' . gmdate( 'Y-m-d', (int) $opre['next'] ) . ' = ' . gmdate( 'Y-m-d', $o->get_time( 'next_payment' ) ) . ').' );
// Con una ficha de OXXO pendiente en el pedido del ciclo: se cancela y el pago manual va en otro pedido.
$v    = digi_subscription();
$vdue = $v->get_time( 'next_payment' );
R::advance( $v->get_id(), $vdue );
$voucher = wc_get_order( $v->orders[0] );
$voucher->set_payment_method( 'oxxo' );
$voucher->update_status( 'on-hold' );
$vres = P::record( $v, array( 'amount' => '100', 'date' => gmdate( 'Y-m-d', digi_now() ), 'reference' => 'E-9', 'method' => 'cash', 'periods' => 1 ), 1 );
digi_check( is_array( $vres ) && 'cancelled' === $voucher->status && $vres[0] !== $voucher->get_id() && wcs_add_time( 1, 'month', $vdue ) === $v->get_time( 'next_payment' ), 'Con una ficha pendiente, el pedido de la ficha se cancela y el pago manual va en otro pedido.' );
$mails_before = count( $GLOBALS['t']['mails'] );
$voucher->update_status( 'processing' );
digi_check( wcs_add_time( 1, 'month', $vdue ) === $v->get_time( 'next_payment' ) && count( $GLOBALS['t']['mails'] ) === $mails_before + 1, 'Si el cliente paga la ficha después, no adelanta otro periodo y avisa para reembolsar.' );

// Vencida de verdad (el vencimiento ya pasó y terminó la gracia): al pagar, el original recalcula el próximo pago, y por
// el filtro sale del vencimiento (no de hoy, que correría el calendario).
$past    = digi_subscription( array( 'dates' => array( 'next_payment' => digi_now() - 6 * DAY_IN_SECONDS ) ) );
$pastdue = $past->get_time( 'next_payment' );
R::advance( $past->get_id(), $pastdue );
digi_check( 'on-hold' === R::grace_end( $past->get_id(), $pastdue ), 'Seis días después del vencimiento sin pago: on-hold.' );
wc_get_order( $past->orders[0] )->update_status( 'processing' );
digi_check( 'active' === $past->status && wcs_add_time( 1, 'month', $pastdue ) === $past->get_time( 'next_payment' ), 'Pagar tarde no corre el calendario: el próximo pago es un mes después del vencimiento, no de hoy.' );
digi_check( 1 === $count( 'woocommerce_subscription_renewal_payment_complete', $past ), 'Y avisa el pago una vez.' );

/* ---------------------------------------------------------------- Revisión crítica 2: pedido del ciclo en on-hold (OXXO o transferencia) */
$h    = digi_subscription( array( 'dates' => array( 'next_payment' => digi_now() + 9 * DAY_IN_SECONDS ) ) );
$hdue = $h->get_time( 'next_payment' );
R::advance( $h->get_id(), $hdue );
$hord = wc_get_order( $h->orders[0] );
$hord->set_payment_method( 'oxxo' );
$hord->update_status( 'on-hold' ); // la clienta generó su ficha
digi_check( R::is_unpaid( $hord ) && ! $hord->needs_payment(), 'Un pedido del ciclo on-hold cuenta como pendiente aunque WooCommerce no lo dé por «necesita pago».' );
digi_check( false === apply_filters( 'woocommerce_subscriptions_can_user_renew_early', true, $h, 1, '' ), 'Con la ficha pendiente (on-hold) no se ofrece «Renovar ahora».' );
$h->update_dates( array( 'next_payment' => $hdue + 3 * DAY_IN_SECONDS ) );
digi_check( 'cancelled' === $hord->status, 'Al moverse la fecha, el pedido on-hold de la ficha se cancela.' );
$mails_before = count( $GLOBALS['t']['mails'] );
$hord->update_status( 'processing' ); // llega la confirmación de la ficha
digi_check( $hdue + 3 * DAY_IN_SECONDS === $h->get_time( 'next_payment' ) && count( $GLOBALS['t']['mails'] ) === $mails_before + 1, 'La ficha pagada después no adelanta y avisa para reembolsar.' );
// Un pago tardío de un periodo ya adelantado por otro camino (sin cancelar el pedido) también avisa.
$j    = digi_subscription( array( 'dates' => array( 'next_payment' => digi_now() + 9 * DAY_IN_SECONDS ) ) );
$jdue = $j->get_time( 'next_payment' );
R::advance( $j->get_id(), $jdue );
$jord = wc_get_order( $j->orders[0] );
$jord->update_status( 'on-hold' );
$j->dates['next_payment'] = wcs_add_time( 1, 'month', $jdue ); // otro camino adelantó sin pasar por update_dates()
$mails_before = count( $GLOBALS['t']['mails'] );
$jord->update_status( 'processing' );
digi_check( wcs_add_time( 1, 'month', $jdue ) === $j->get_time( 'next_payment' ) && count( $GLOBALS['t']['mails'] ) === $mails_before + 1 && (int) $j->get_meta( R::META_SETTLED, true ) !== $jdue, 'Un pago tardío de un periodo ya adelantado no se da por bueno: avisa para reembolsar.' );

/* ---------------------------------------------------------------- Revisión crítica 3 y 7: el fin de la gracia falla cerrado */
$g1 = digi_subscription( array( 'dates' => array( 'next_payment' => digi_now() + 2 * DAY_IN_SECONDS ) ) );
$g1due = $g1->get_time( 'next_payment' );
R::advance( $g1->get_id(), $g1due );
WCS_Staging::$dup = true;
$before = count( digi_actions( R::HOOK_GRACE, $g1->get_id() ) );
digi_check( 'unsafe' === R::grace_end( $g1->get_id(), $g1due ) && count( digi_actions( R::HOOK_GRACE, $g1->get_id() ) ) === $before + 1, 'En un sitio que parece copia (recién movido), el fin de la gracia se reprograma para mañana, no se pierde.' );
WCS_Staging::$dup = false;
update_option( R::OPTION_ENABLED, 'no' );
digi_check( 'on-hold' === R::grace_end( $g1->get_id(), $g1due ) && 'on-hold' === $g1->status, 'Apagado el pedido anticipado a mitad de la gracia, la vencida igual se suspende.' );
delete_option( R::OPTION_ENABLED );
// Una acción perdida: el barrido diario suspende la vencida que no tiene su fin de gracia programado.
$g2 = digi_subscription( array( 'dates' => array( 'next_payment' => digi_now() - 10 * DAY_IN_SECONDS ) ) );
$g2due = $g2->get_time( 'next_payment' );
R::advance( $g2->get_id(), $g2due );
as_unschedule_all_actions( R::HOOK_GRACE, array( $g2->get_id(), $g2due ) );
R::sweep( 0 );
digi_check( 'on-hold' === $g2->status && $g2due === (int) $g2->get_meta( R::META_OVERDUE ), 'El barrido diario suspende una vencida cuyo fin de gracia se perdió.' );
$g3 = digi_subscription( array( 'dates' => array( 'next_payment' => digi_now() - 10 * DAY_IN_SECONDS ) ) );
R::sweep( 0 );
digi_check( 'on-hold' === $g3->status, 'El barrido revisa también las manuales de este módulo sin pedido del ciclo.' );
// Sin pedido del ciclo (no se pudo crear), prepare_renewal() del original corre: falla cerrado.
$g4 = digi_subscription();
$GLOBALS['t']['fail_create'] = true;
R::due( $g4->get_id() );
$GLOBALS['t']['fail_create'] = false;
digi_check( false === apply_filters( 'digitalisimo_subscriptions_skip_prepare_renewal', false, $g4->get_id() ), 'Si el pedido del ciclo no se pudo crear, el original sigue con su renovación.' );
$g5 = digi_subscription();
R::due( $g5->get_id() );
digi_check( true === apply_filters( 'digitalisimo_subscriptions_skip_prepare_renewal', false, $g5->get_id() ) && false === apply_filters( 'digitalisimo_subscriptions_skip_prepare_renewal', false, $g5->get_id() ), 'El salto de prepare_renewal() vale una sola vez por vencimiento atendido.' );
// La pasarela automática faltaba el día del vencimiento y volvió antes del fin de la gracia: se le pide el cobro.
$g6 = digi_subscription();
$g6due = $g6->get_time( 'next_payment' );
R::due( $g6->get_id() );
$g6->manual = false;
digi_check( 'charged' === R::grace_end( $g6->get_id(), $g6due ) && in_array( $g6->get_id(), WC_Subscriptions_Payment_Gateways::$charged, true ) && 'active' === $g6->status, 'Si la pasarela volvió, al terminar la gracia se le pide el cobro (no se queda sin cobrar).' );
// Al llegar atrasada (cambio desde el original o actualización), la gracia cuenta desde hoy y las facturas se escalonan.
$g7 = digi_subscription( array( 'dates' => array( 'next_payment' => digi_now() - 90 * DAY_IN_SECONDS ) ) );
$g8 = digi_subscription( array( 'dates' => array( 'next_payment' => digi_now() - 90 * DAY_IN_SECONDS ) ) );
R::schedule( $g7, time() + 60 );
R::schedule( $g8, time() + 90 );
$grace7 = digi_actions( R::HOOK_GRACE, $g7->get_id() );
digi_check( 1 === count( $grace7 ) && $grace7[0]['at'] >= time() + 5 * DAY_IN_SECONDS - 5, 'Atrasada de meses: el fin de la gracia es dentro de 5 días, no al instante.' );
$a7 = digi_actions( R::HOOK_ADVANCE, $g7->get_id() );
$a8 = digi_actions( R::HOOK_ADVANCE, $g8->get_id() );
digi_check( $a8[0]['at'] - $a7[0]['at'] >= 30, 'Las facturas de las atrasadas salen escalonadas, no todas a la vez.' );

/* ---------------------------------------------------------------- Revisión crítica 9: pago manual reanudable y monto */
$q    = digi_subscription( array( 'period' => 'year' ) );
$qdue = $q->get_time( 'next_payment' );
$qdata = array( 'amount' => '200.00', 'date' => gmdate( 'Y-m-d', digi_now() ), 'reference' => 'CORTE-1', 'method' => 'cash', 'periods' => 2 );
// Simula una petición que murió después de pagar el primer periodo: la clave quedó «a medias».
$first = P::record( $q, array( 'periods' => 1 ) + $qdata, 1 );
$qkey  = P::key( $q->get_id(), $qdata['date'], $qdata['amount'], $qdata['reference'] );
$meta  = $q->get_meta( P::META_KEYS, true );
$meta[ $qkey ] = array( 'done' => false, 'periods' => 2, 'paid' => $first, 'time' => time() );
$q->update_meta_data( P::META_KEYS, $meta );
$resumed = P::record( $q, $qdata, 1 );
digi_check( is_array( $resumed ) && 2 === count( $resumed ) && $resumed[0] === $first[0] && wcs_add_time( 2, 'year', $qdue ) === $q->get_time( 'next_payment' ), 'Un pago manual cortado a medias se reanuda con el mismo envío: paga sólo el periodo que faltaba.' );
digi_check( is_wp_error( P::record( $q, $qdata, 1 ) ), 'Terminado, el mismo envío ya es un duplicado.' );
P::$mismatch = null;
$q2 = digi_subscription();
P::record( $q2, array( 'amount' => '55.00', 'date' => gmdate( 'Y-m-d', digi_now() ), 'reference' => 'MENOS', 'method' => 'cash', 'periods' => 1 ), 1 );
digi_check( is_array( P::$mismatch ) && 1 === count( array_filter( $q2->notes, static function ( $n ) { return false !== strpos( $n, 'does not match' ); } ) ), 'Un monto que no cuadra con el total de los pedidos queda anotado para revisarlo.' );
digi_done( 'Renovación manual y pago manual' );
