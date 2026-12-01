<?php
// Renovación automática con Mercado Pago (pedido del propietario del 2026-11-29; diseño: investigación del 2026-11-27,
// opción A, preapproval sin plan), con Webuzo, Namecheap y Mercado Pago simulados (nada sale de la máquina):
//   1. apagada de fábrica: sin interruptor ni token no se ofrece nada y los avisos son los de siempre; el token se guarda
//      cifrado y nunca vuelve a salir (pantalla, opción, vista del cliente);
//   2. alta de un servicio anual: UNA suscripción (hosting y dominio, que vencen juntos) con la tarifa de renovación vigente
//      CON IVA (dominio a su precio de renovación), primer cobro 12 días antes del vencimiento, token de un solo uso,
//      idempotencia; sólo el dueño del servicio puede hacerlo; el IVA depende de la dirección (sin IVA fuera de México);
//   3. el aviso de 30 días dice cuándo y cuánto se cargará, sin enlace de pago;
//   4. firma del webhook: la válida pasa y encola; otra clave, ts viejo, sin x-request-id o sin clave secreta, no;
//      data.id en mayúsculas se firma en minúsculas; ts en milisegundos también; el cuerpo no manda (se usa la URL);
//   5. cobro aprobado: pedido con la forma de pago automática y el número de pago, renovación de siempre (un año más, el
//      dominio renovado UNA vez), el pedido con enlace del periodo se cancela; el mismo aviso dos veces y la conciliación
//      encima no duplican nada;
//   6. rechazo: en reintento, «actualiza tu tarjeta» sin enlace y sin suspender; agotado, cae a manual con el enlace de
//      pago y la gracia desde ese momento; pagar el enlace renueva y no mueve el siguiente cobro (ya alineado);
//   7. «Registrar pago manual» mueve el siguiente cobro; si Mercado Pago no acepta mover la fecha, se pausa y se reanuda;
//      un cobro de un periodo ya pagado se reembolsa solo y se avisa;
//   8. mensual: dos suscripciones (hosting cada mes, 3 días antes; dominio cada año); sin el token del dominio sólo el
//      hosting; trianual: cada año a la tarifa anual (o por 36 meses con el ajuste), y vuelve a su variación al cancelar;
//   9. cancelación desde Mi cuenta, desde Mercado Pago (aviso) y por la baja en el panel: nadie cobra después;
//  10. cambio de tarifa: se avisa primero y se pone en Mercado Pago después del plazo, nunca dentro de la ventana de cobro;
//  11. 401 de Mercado Pago: se detiene todo sin reintentar hasta guardar otro token;
//  12. aviso perdido: la conciliación diaria lo encuentra y renueva;
//  13. invitaciones (nuevos y en lote, nunca cobrar sin autorización) y la línea de invitación en el aviso con enlace;
//  14. Pagos automáticos: no se puede elegir sin la constante; con ella, el cobro va a /v1/orders con idempotencia.
// Uso: php tests/hosting-subscriptions.php
require __DIR__ . '/fixtures/hosting-wp.php';
require __DIR__ . '/fixtures/hosting-mercadopago.php';
$P = 'Digitalisimo_Hosting_Provisioning';
$S = 'Digitalisimo_Hosting_Subscriptions';
check( class_exists( $S ), 'Existe la renovación automática (Digitalisimo_Hosting_Subscriptions)' );
function mails_to( $to ) { return array_values( array_filter( $GLOBALS['mails'], function ( $m ) use ( $to ) { return $m['to'] === $to; } ) ); }
function last_mail( $to ) { $m = mails_to( $to ); return $m ? end( $m ) : null; }
function near( $a, $b, $tol = 120 ) { return abs( (int) $a - (int) $b ) <= $tol; }
function svcq( $hook ) { return array_values( array_filter( $GLOBALS['queue'], function ( $q ) use ( $hook ) { return $q['hook'] === $hook; } ) ); }
function buy( $variation, $domain ) {
	$o = digi_order( array( new Digi_Test_Item( $variation, 'Plan Nube' ), new Digi_Test_Item( 20, 'Dominio .com', 1, array( 'Dominio' => $domain ) ) ), array( 'email' => 'ana@' . $domain ) );
	$o->update_status( 'processing' ); digi_run_queue();
	check( 'completed' === $o->get_status(), "El pedido de $domain se entrega · " . json_encode( array( $o->get_status(), array_slice( (array) $o->notes, -4 ), $GLOBALS['nc']['balance'] ?? null ), JSON_UNESCAPED_UNICODE ) );
	return (int) $o->get_meta( '_digitalisimo_service' );
}
const SECRET = 'clave-secreta-del-webhook-0123456789';

digi_servers_reset();
$GLOBALS['nc']['balance'] = 500;
digi_store_settings( array( 'grace_days' => 7 ) );
digi_variable( 70, 'Plan Nube', array(
	71 => array( 'Mensual', 150, array( '_digitalisimo_hosting_period' => 1 ) ),
	72 => array( 'Anual', 1500, array( '_digitalisimo_hosting_period' => 12 ) ),
	73 => array( 'Trianual', 3900, array( '_digitalisimo_hosting_period' => 36 ) ),
), array( '_digitalisimo_hosting_type' => 'hosting', '_digitalisimo_webuzo_plan' => 'digitalisimo_starter', '_digitalisimo_hosting_period' => 12 ) );
// El .com se registra a 300 y renueva a 509 (sin IVA): el precio de renovación lo pone el monitor de costos.
update_post_meta( 20, '_digitalisimo_precio_renovacion', '509' );

// ── 1. Apagada de fábrica; credenciales cifradas ────────────────────────────────────────────────────────────────
$s = buy( 72, 'anual.com' );
$GLOBALS['user_id'] = 7;
check( ! $S::on() && array() === $S::subs( $s ) && 'manual' === $S::billing( $s ), 'De fábrica está apagada: nada se ofrece y el servicio renueva con enlace' );
$exp = (int) $P::svc( $s, 'expires' );
$r = $S::activate( $s, array( 'main' => mp_token() ) );
check( ! $r['ok'] && 503 === $r['status'] && ! $GLOBALS['mp']['calls'], 'Apagada, activar no llama a Mercado Pago' );
$GLOBALS['mails'] = array();
$res = $S::account_action( new Digi_Test_REST_Request( array( 'service' => $s, 'op' => 'cancel' ) ) );
check( 503 === $res->status && '' === (string) $P::svc( $s, 'billing' ) && ! mails_to( 'ana@anual.com' ), 'Apagada, la REST de Mi cuenta no hace nada: ni correo ni meta (revisión final, M2)' );
$S::store( array( 'enabled' => 1, 'mode' => 'test', 'test_access_token' => $GLOBALS['mp']['token'], 'test_public_key' => 'TEST-pub-abc', 'webhook_secret' => SECRET ) );
check( $S::on() && $GLOBALS['mp']['token'] === $S::access_token() && SECRET === $S::webhook_secret(), 'Encendida con su access token y su clave secreta' );
$raw = json_encode( get_option( $S::OPTION ) );
check( false === strpos( $raw, $GLOBALS['mp']['token'] ) && false === strpos( $raw, SECRET ) && false !== strpos( $raw, 'g1:' ), 'El access token y la clave secreta se guardan cifrados (nunca en claro en la opción)' );
ob_start(); $S::settings_section(); $html = ob_get_clean();
check( false === strpos( $html, $GLOBALS['mp']['token'] ) && false === strpos( $html, SECRET ) && substr_count( $html, Digitalisimo_Hosting::MASK ) >= 2 && false !== strpos( $html, 'wp-json/digitalisimo-hosting/v1/mercadopago' ) && false !== strpos( $html, '<option value="annual" selected>' ), 'La sección de ajustes: credenciales enmascaradas, la URL del webhook y desplegables (sin IDs)' );
$S::store( array( 'test_access_token' => Digitalisimo_Hosting::MASK, 'webhook_secret' => '' ) );
check( $GLOBALS['mp']['token'] === $S::access_token() && SECRET === $S::webhook_secret(), 'Guardar con la máscara o vacío conserva las credenciales' );
check( ! empty( $GLOBALS['cron'][ $S::HOOK_DAILY ] ), 'Al encender se programa su revisión diaria' );

// ── 2. Alta de un servicio anual ────────────────────────────────────────────────────────────────────────────────
$parts = $S::parts( $s );
check( array( 'main' ) === array_keys( $parts ) && 12 === $parts['main']['freq'] && $parts['main']['domain'], 'Anual: una sola parte (hosting y dominio vencen juntos)' );
check( 2330.44 === $S::estimate( $s, 'main' ), 'El monto: (1,500 del plan + 509 de renovación del .com) × 1.16 = 2,330.44 con IVA' );
$orig = wc_get_order( (int) $P::svc( $s, 'order' ) );
$orig->billing['country'] = 'US';
check( 2009.0 === $S::estimate( $s, 'main' ), 'Un cliente con dirección fuera de México no paga IVA (2,009.00)' );
$orig->billing['country'] = 'MX';
$req = new Digi_Test_REST_Request( array( 'service' => $s, 'op' => 'activate', 'tokens' => array( 'main' => mp_token() ), 'brand' => 'visa' ) );
$GLOBALS['user_id'] = 8;
$res = $S::account_action( $req );
check( 404 === $res->status && ! mp_calls( 'POST', '/preapproval' ), 'Otro cliente no puede activar (ni ver) el servicio ajeno' );
$GLOBALS['user_id'] = 0;
check( 401 === $S::account_action( $req )->status, 'Sin sesión, nada' );
$GLOBALS['user_id'] = 7;
$tok = mp_token();
$res = $S::account_action( new Digi_Test_REST_Request( array( 'service' => $s, 'op' => 'activate', 'tokens' => array( 'main' => $tok ), 'brand' => 'visa' ) ) );
check( 200 === $res->status && $res->data['ok'], 'El dueño la activa desde Mi cuenta: ' . $res->data['message'] );
$c = mp_calls( 'POST', '/preapproval' );
$b = $c[0]['body'];
check( 1 === count( $c ) && $c[0]['auth_ok'] && ! $c[0]['in_url'] && '' !== $c[0]['idem'], 'Una sola suscripción, con el token en la cabecera (nunca en la URL) y clave de idempotencia' );
check( 'authorized' === $b['status'] && $tok === $b['card_token_id'] && 'ana@anual.com' === $b['payer_email'] && $S::ref( $s, 'main' ) === $b['external_reference'] && 12 === $b['auto_recurring']['frequency'] && 'months' === $b['auto_recurring']['frequency_type'] && 2330.44 === $b['auto_recurring']['transaction_amount'] && 'MXN' === $b['auto_recurring']['currency_id'], 'POST /preapproval: autorizada con la tarjeta, el correo de facturación, la referencia del servicio, cada 12 meses y 2,330.44 MXN' );
check( near( strtotime( $b['auto_recurring']['start_date'] ), $exp - 12 * DAY_IN_SECONDS ) && strtotime( $b['auto_recurring']['end_date'] ) > strtotime( '+9 years' ), 'El primer cobro 12 días antes del vencimiento (con fecha de fin, sin la cual Mercado Pago ignora la de inicio)' );
check( 'auto' === $S::billing( $s ) && 'Visa •••• 4242' === $S::card_text( $s ), 'El servicio renueva solo con Visa •••• 4242 (sólo marca y últimos 4)' );
$m = last_mail( 'ana@anual.com' );
check( $m && 'Renovación automática activada: anual.com' === $m['subject'] && false !== strpos( $m['body'], '2,330.44' ) && false !== strpos( $m['body'], 'OXXO' ), 'El cliente recibe la confirmación con el monto, la fecha y cómo volver al pago con enlace' );
$view = $S::view( $s );
check( 'auto' === $view['billing'] && false !== strpos( $view['billing_text'], 'Visa •••• 4242' ) && false === strpos( json_encode( $view ), '2c938084' ), 'Mi cuenta muestra la tarjeta y el próximo cargo, sin ids de Mercado Pago' );
$again = $S::activate( $s, array( 'main' => mp_token() ) );
check( 1 === count( mp_calls( 'POST', '/preapproval' ) ), 'Activar otra vez no crea otra suscripción' );
$sub = $S::sub( $s, 'main' );

// ── 3. El aviso de 30 días ──────────────────────────────────────────────────────────────────────────────────────
$GLOBALS['mails'] = array();
$P::daily( $exp - 29 * DAY_IN_SECONDS );
$link = wc_get_order( (int) $P::svc( $s, 'renewal_order' ) );
$link->method = ''; // como WooCommerce: un pedido de renovación recién creado no tiene forma de pago hasta que el cliente la elige
$m = mails_to( 'ana@anual.com' );
check( 1 === count( $m ) && 'Próximo cargo de tu renovación: anual.com' === $m[0]['subject'] && false !== strpos( $m[0]['body'], 'cargaremos $2,330.44' ) && false !== strpos( $m[0]['body'], 'Visa •••• 4242' ) && false === strpos( $m[0]['body'], 'order-pay' ), 'El aviso dice cuándo y cuánto se carga y a qué tarjeta, sin enlace de pago' );

// ── 4. Firma del webhook ────────────────────────────────────────────────────────────────────────────────────────
$GLOBALS['queue'] = array();
check( 401 === mp_webhook( 'subscription_preapproval', $sub['id'], 'otra-clave' )->status && ! svcq( $S::HOOK_EVENT ), 'Firma con otra clave: 401 y nada en la cola' );
check( 401 === mp_webhook( 'subscription_preapproval', $sub['id'], SECRET, array( 'ts' => time() - 3600 ) )->status, 'Firma vieja (una hora): 401' );
check( 401 === mp_webhook( 'subscription_preapproval', $sub['id'], SECRET, array( 'rid' => null ) )->status, 'Sin x-request-id: 401' );
check( 401 === mp_webhook( 'subscription_preapproval', $sub['id'], SECRET, array( 'sign_id' => 'otro-id' ) )->status, 'La firma de otro data.id: 401' );
check( ! svcq( $S::HOOK_EVENT ) && (int) get_option( 'digitalisimo_hosting_mp_badsig' )['n'] >= 4, 'Ningún aviso mal firmado se encoló; se cuentan para avisar al dueño' );
check( 200 === mp_webhook( 'subscription_preapproval', $sub['id'], SECRET )->status && 1 === count( svcq( $S::HOOK_EVENT ) ), 'Firma válida: 200 y una tarea en la cola' );
check( 200 === mp_webhook( 'subscription_preapproval', strtoupper( $sub['id'] ), SECRET )->status, 'data.id en mayúsculas: se firma en minúsculas y pasa' );
check( 200 === mp_webhook( 'subscription_preapproval', $sub['id'], SECRET, array( 'ts' => time() * 1000 ) )->status, 'ts en milisegundos también pasa' );
check( 1 === count( svcq( $S::HOOK_EVENT ) ), 'El mismo aviso repetido no encola otra tarea' );
mp_webhook( 'payment', '123456', SECRET, array( 'body' => array( 'type' => 'payment', 'data' => array( 'id' => '999999' ) ) ) );
$ev = svcq( $S::HOOK_EVENT );
check( 2 === count( $ev ) && array( 'payment', '123456', 0 ) === $ev[1]['args'], 'El cuerpo del aviso no manda: se consulta el data.id firmado de la URL' );
$GLOBALS['queue'] = array();
$S::store( array( 'webhook_secret' => '', 'webhook_secret_remove' => 1 ) );
check( 503 === mp_webhook( 'subscription_preapproval', $sub['id'], SECRET )->status && ! $GLOBALS['queue'], 'Sin clave secreta configurada: 503 y nada se procesa' );
$S::store( array( 'webhook_secret' => SECRET ) );

// ── 5. Cobro aprobado ───────────────────────────────────────────────────────────────────────────────────────────
$renews = digi_nc_count( 'namecheap.domains.renew' );
$ap = mp_ap( $sub['id'], 'approved' );
mp_webhook( 'subscription_authorized_payment', $ap, SECRET );
digi_run_queue();
$charge = wc_get_order( (int) $P::svc( $s, 'last_renewal_order' ) );
check( $charge && $S::METHOD === $charge->get_payment_method() && (string) $GLOBALS['mp']['ap'][ $ap ]['payment']['id'] === $charge->get_transaction_id() && 'completed' === $charge->get_status(), 'El cobro crea su pedido «Mercado Pago (renovación automática)» con el número de pago, y la renovación lo completa' );
check( 2330.44 === $charge->get_meta( '_digitalisimo_mp_charge' )['amount'] && array( 'hosting' => true, 'domain' => true, 'period' => 12 ) === $charge->get_meta( $P::META_PARTS ), 'El pedido anota lo cobrado y renueva hosting y dominio por 12 meses' );
check( near( (int) $P::svc( $s, 'expires' ), strtotime( '+1 year', $exp ) ) && $renews + 1 === digi_nc_count( 'namecheap.domains.renew' ), 'Un año más y el dominio renovado UNA vez en Namecheap' );
check( 'cancelled' === $link->get_status() && preg_grep( '/lo cobró la renovación automática/', $link->notes ), 'El pedido con enlace de ese periodo (sin pagar) se cancela con nota' );
check( preg_grep( '/quedó renovado/', array_column( mails_to( 'ana@anual.com' ), 'subject' ) ), 'El cliente recibe «quedó renovado»' );
$n_orders = count( $GLOBALS['orders'] );
mp_webhook( 'subscription_authorized_payment', $ap, SECRET ); digi_run_queue();
$S::process_ap_id( $ap );
$S::daily( time() );
digi_run_queue();
check( $n_orders === count( $GLOBALS['orders'] ) && $renews + 1 === digi_nc_count( 'namecheap.domains.renew' ) && near( (int) $P::svc( $s, 'expires' ), strtotime( '+1 year', $exp ) ), 'El mismo aviso otra vez, la tarea directa y la conciliación encima: ni otro pedido ni otra renovación' );
check( ! mp_calls( 'PUT', '/preapproval' ), 'El siguiente cobro ya está alineado: no se mueve nada en Mercado Pago' );

// ── 6. Rechazo: reintentos y caída a manual ─────────────────────────────────────────────────────────────────────
$exp2 = (int) $P::svc( $s, 'expires' );
$GLOBALS['mails'] = array();
$ap2 = mp_ap( $sub['id'], 'rejected', 'recycling' );
mp_webhook( 'subscription_authorized_payment', $ap2, SECRET ); digi_run_queue();
$m = last_mail( 'ana@anual.com' );
check( $m && 'No pudimos cobrar tu renovación: anual.com' === $m['subject'] && false !== strpos( $m['body'], 'mi-cuenta/mis-servicios' ) && false === strpos( $m['body'], 'order-pay' ) && false !== strpos( $m['body'], 'no pagues otra vez' ), 'En reintento: «actualiza tu tarjeta» en Mi cuenta, sin enlace de pago (no se cobra doble)' );
mp_webhook( 'subscription_authorized_payment', $ap2, SECRET ); digi_run_queue();
check( 1 === count( mails_to( 'ana@anual.com' ) ), 'El mismo rechazo no se avisa dos veces' );
$GLOBALS['queue'] = array();
$P::daily( $exp2 + 5 * DAY_IN_SECONDS );
check( ! svcq( 'digitalisimo_hosting_suspend' ) && 'active' === $P::svc( $s, 'status' ), 'Mientras Mercado Pago reintenta, no se suspende aunque ya haya vencido' );
check( ! $S::hold( false, $s, $exp2 + 7 * DAY_IN_SECONDS ), 'Pero con tope: si nunca llega la caída a manual (cron perdido), al cerrar los reintentos más la gracia se suspende como siempre' );
$GLOBALS['mp']['ap'][ $ap2 ]['status'] = 'processed';
// Como Mercado Pago: cerrada la cuota, el siguiente cobro pasa al periodo siguiente.
$GLOBALS['mp']['pre'][ $sub['id'] ]['next_payment_date'] = mp_iso( Digitalisimo_Hosting_Provisioning::add_months( strtotime( $GLOBALS['mp']['pre'][ $sub['id'] ]['next_payment_date'] ), 12 ) );
mp_webhook( 'subscription_authorized_payment', $ap2, SECRET ); digi_run_queue();
$fb = $P::svc( $s, 'mp_fallback' );
$fb = $fb['main'] ?? null;
$m = last_mail( 'ana@anual.com' );
$link2 = wc_get_order( (int) $P::svc( $s, 'renewal_order' ) );
check( is_array( $fb ) && near( $fb['cycle'], $exp2 ) && $link2 && 'pending' === $link2->get_status(), 'Reintentos agotados: ESE periodo cae a manual con su pedido de renovación' );
check( $m && 'Paga tu renovación: anual.com' === $m['subject'] && false !== strpos( $m['body'], 'order-pay/' . $link2->get_id() ) && false !== strpos( $m['body'], 'OXXO' ), 'El cliente recibe el enlace de pago con todas las formas de pago' );
check( preg_grep( '/cobro automático no logrado: anual\.com/', array_column( mails_to( 'admin@tienda.test' ), 'subject' ) ), 'Y el dueño, el aviso' );
check( $S::hold( false, $s, time() + DAY_IN_SECONDS ) && ! $S::hold( false, $s, time() + 8 * DAY_IN_SECONDS ), 'La gracia (7 días) cuenta desde que cayó a manual' );
check( '' !== $S::view( $s )['pay_url'], 'Mi cuenta muestra «Pagar la renovación» del periodo que cayó a manual' );
// En el calendario de la prueba, el aviso llegó 8 días después del vencimiento (los reintentos de Mercado Pago).
$fb['at'] = $exp2 + 8 * DAY_IN_SECONDS; $P::svc_set( $s, array( 'mp_fallback' => array( 'main' => $fb ) ) );
$GLOBALS['queue'] = array();
$P::daily( $exp2 + 14 * DAY_IN_SECONDS );
check( ! svcq( 'digitalisimo_hosting_suspend' ), 'Dentro de esa gracia no se suspende (aunque hayan pasado 14 días del vencimiento)' );
$P::daily( $exp2 + 16 * DAY_IN_SECONDS );
check( svcq( 'digitalisimo_hosting_suspend' ), 'Pasada esa gracia sin pago, se suspende como siempre' );
$GLOBALS['queue'] = array();
$puts = count( mp_calls( 'PUT', '/preapproval' ) );
$link2->update_status( 'processing' ); digi_run_queue();
check( near( (int) $P::svc( $s, 'expires' ), strtotime( '+1 year', $exp2 ) ), 'Pagado el enlace (cualquier forma de pago), renueva un año' );
check( $puts === count( mp_calls( 'PUT', '/preapproval' ) ) && $S::covers( $s, 'main', (int) $P::svc( $s, 'expires' ) ), 'El periodo siguiente vuelve a cobrarse solo (Mercado Pago ya tenía la fecha alineada)' );

// ── 7. «Registrar pago manual» mueve el siguiente cobro; un cobro de un periodo pagado se reembolsa ──────────────
$exp3 = (int) $P::svc( $s, 'expires' );
$_POST = array();
$res = $P::manual_payment( $s, array( 'months' => 12, 'method' => 'cash', 'key' => 'k1' ) );
$exp4 = (int) $P::svc( $s, 'expires' );
$put = mp_calls( 'PUT', '/preapproval/' . $sub['id'] );
check( ! is_wp_error( $res ) && near( $exp4, strtotime( '+1 year', $exp3 ) ) && $put && near( strtotime( end( $put )['body']['auto_recurring']['start_date'] ), $exp4 - 12 * DAY_IN_SECONDS ), 'Un pago manual mueve el siguiente cobro a 12 días antes del vencimiento nuevo' );
check( near( strtotime( $GLOBALS['mp']['pre'][ $sub['id'] ]['next_payment_date'] ), $exp4 - 12 * DAY_IN_SECONDS ), 'Y Mercado Pago lo tiene en esa fecha' );
$GLOBALS['mp']['move_ok'] = false;
$res = $P::manual_payment( $s, array( 'months' => 12, 'method' => 'transfer', 'key' => 'k2' ) );
$exp5 = (int) $P::svc( $s, 'expires' );
$sub = $S::sub( $s, 'main' );
check( 'paused' === $GLOBALS['mp']['pre'][ $sub['id'] ]['status'] && near( $sub['skip_until'], $exp5 - 13 * DAY_IN_SECONDS ) && 'authorized' === $sub['status'], 'Si Mercado Pago no mueve la fecha, la suscripción se pausa hasta el cobro siguiente (sigue autorizada para nosotros)' );
$S::reconcile( $s, $exp5 - 12 * DAY_IN_SECONDS );
check( 'authorized' === $GLOBALS['mp']['pre'][ $sub['id'] ]['status'] && empty( $S::sub( $s, 'main' )['skip_until'] ), 'Y la revisión diaria la reanuda justo antes de ese cobro' );
$GLOBALS['mp']['move_ok'] = true;
$GLOBALS['mails'] = array();
$dup = mp_ap( $sub['id'], 'approved', 'processed', 2330.44, $exp3 - 12 * DAY_IN_SECONDS );
$n_orders = count( $GLOBALS['orders'] );
mp_webhook( 'subscription_authorized_payment', $dup, SECRET ); digi_run_queue();
check( in_array( (string) $GLOBALS['mp']['ap'][ $dup ]['payment']['id'], $GLOBALS['mp']['refunds'], true ) && $n_orders === count( $GLOBALS['orders'] ) && $exp5 === (int) $P::svc( $s, 'expires' ), 'Un cobro de un periodo ya pagado se reembolsa solo: sin pedido ni extensión' );
check( 'Te devolvimos un cargo: anual.com' === last_mail( 'ana@anual.com' )['subject'] && preg_grep( '/cobro automático reembolsado/', array_column( mails_to( 'admin@tienda.test' ), 'subject' ) ), 'El cliente y el dueño reciben el aviso del reembolso' );

// ── 8. Mensual (dos suscripciones) y trianual ───────────────────────────────────────────────────────────────────
$sm = buy( 71, 'mensual.com' );
$pm = $S::parts( $sm );
check( array( 'main', 'domain' ) === array_keys( $pm ) && 1 === $pm['main']['freq'] && 12 === $pm['domain']['freq'] && 174.0 === $S::estimate( $sm, 'main' ) && 590.44 === $S::estimate( $sm, 'domain' ), 'Mensual: el hosting cada mes (174.00 con IVA) y el dominio cada año (590.44)' );
$before = count( mp_calls( 'POST', '/preapproval' ) );
$r = $S::activate( $sm, array( 'main' => mp_token() ) );
$pre = mp_calls( 'POST', '/preapproval' );
check( $r['ok'] && $before + 1 === count( $pre ) && isset( $r['errors']['domain'] ) && 1 === end( $pre )['body']['auto_recurring']['frequency'] && near( strtotime( end( $pre )['body']['auto_recurring']['start_date'] ), (int) $P::svc( $sm, 'expires' ) - 3 * DAY_IN_SECONDS ), 'Sin el token del dominio se activa sólo el hosting (cada mes, 3 días antes del vencimiento) y se dice qué faltó' );
check( ! $S::covers( $sm, 'domain', $P::domain_due( $sm ) ) && $S::covers( $sm, 'main', (int) $P::svc( $sm, 'expires' ) ), 'El dominio sigue con enlace hasta activarlo' );
ob_start(); $S::account_page(); $page = ob_get_clean();
check( false !== strpos( $page, 'data-op="activate" data-parts="domain">Activar también la renovación automática del dominio' ), 'Mi cuenta ofrece activar después la parte que faltó (sólo esa)' );
$r = $S::activate( $sm, array( 'domain' => mp_token() ) );
$pre = mp_calls( 'POST', '/preapproval' );
check( $r['ok'] && $before + 2 === count( $pre ) && 12 === end( $pre )['body']['auto_recurring']['frequency'] && 590.44 === end( $pre )['body']['auto_recurring']['transaction_amount'] && $S::ref( $sm, 'domain' ) === end( $pre )['body']['external_reference'], 'Después, el dominio: su propia suscripción anual con su precio de renovación' );
$st = buy( 73, 'trianual.com' );
$pt = $S::parts( $st );
check( 12 === $pt['main']['freq'] && 72 === $pt['main']['products']['hosting_product'] && 1740.0 === $S::estimate( $st, 'main' ) && isset( $pt['domain'] ), 'Trianual: renueva cada año a la tarifa anual (1,740.00 con IVA), con el dominio aparte' );
$r = $S::activate( $st, array( 'main' => mp_token(), 'domain' => mp_token() ) );
$pre = mp_calls( 'POST', '/preapproval' );
check( $r['ok'] && 73 === (int) $P::svc( $st, 'hosting_product' ) && 1740.0 === (float) $pre[ count( $pre ) - 2 ]['body']['auto_recurring']['transaction_amount'] && 12 === $pre[ count( $pre ) - 2 ]['body']['auto_recurring']['frequency'], 'Al activarla, se cobra cada año la tarifa anual; el servicio conserva su plan trianual para el pago con enlace' );
$S::store( array( 'long_periods' => 'same' ) );
check( 4524.0 === $S::estimate( buy( 73, 'trianual2.com' ), 'main' ), 'Con el ajuste «Por el mismo periodo», el trianual se cobra cada 36 meses (4,524.00)' );
$S::store( array( 'long_periods' => 'annual' ) );

// ── 9. Cancelación ──────────────────────────────────────────────────────────────────────────────────────────────
$res = $S::account_action( new Digi_Test_REST_Request( array( 'service' => $st, 'op' => 'cancel' ) ) );
$subs = $S::subs( $st );
check( 200 === $res->status && 'manual' === $S::billing( $st ) && 'canceled' === $subs['main']['status'] && 'canceled' === $subs['domain']['status'] && 'canceled' === $GLOBALS['mp']['pre'][ $subs['main']['id'] ]['status'], 'Desde Mi cuenta: se cancela en Mercado Pago y renueva con enlace' );
check( 73 === (int) $P::svc( $st, 'hosting_product' ), 'El trianual sigue con su variación' );
$P::daily( (int) $P::svc( $st, 'expires' ) - 29 * DAY_IN_SECONDS );
check( preg_grep( '/^Tu hosting vence en 30 días: trianual\.com$/', array_column( mails_to( 'ana@trianual.com' ), 'subject' ) ), 'Y su aviso vuelve a ser el de siempre, con enlace' );
$smain = $S::sub( $sm, 'main' );
$GLOBALS['mp']['pre'][ $smain['id'] ]['status'] = 'canceled';
mp_webhook( 'subscription_preapproval', $smain['id'], SECRET ); digi_run_queue();
check( 'canceled' === $S::sub( $sm, 'main' )['status'] && 'auto' === $S::billing( $sm ) && preg_grep( '/renovación automática cancelada: mensual\.com/', array_column( mails_to( 'admin@tienda.test' ), 'subject' ) ), 'Cancelada desde Mercado Pago: esa parte vuelve al enlace y se avisa al dueño' );
$P::cancel_service( $sm );
digi_run_queue();
check( 'canceled' === $GLOBALS['mp']['pre'][ $S::sub( $sm, 'domain' )['id'] ]['status'] && 'manual' === $S::billing( $sm ), 'La baja del servicio en el panel cancela también su suscripción en Mercado Pago' );
$late = mp_ap( $S::sub( $sm, 'domain' )['id'], 'approved', 'processed', 590.44, time() );
$n_orders = count( $GLOBALS['orders'] );
mp_webhook( 'subscription_authorized_payment', $late, SECRET ); digi_run_queue();
check( $n_orders === count( $GLOBALS['orders'] ) && in_array( (string) $GLOBALS['mp']['ap'][ $late ]['payment']['id'], $GLOBALS['mp']['refunds'], true ), 'Un cobro que aun así llegue de un servicio dado de baja se reembolsa' );

// ── 10. Cambio de tarifa ────────────────────────────────────────────────────────────────────────────────────────
$sa = buy( 72, 'tarifa.com' );
$S::activate( $sa, array( 'main' => mp_token() ) );
$sub = $S::sub( $sa, 'main' );
$e = (int) $P::svc( $sa, 'expires' );
update_post_meta( 20, '_digitalisimo_precio_renovacion', '600' );
$GLOBALS['mails'] = array();
$puts = count( mp_calls( 'PUT', '/preapproval/' . $sub['id'] ) );
$S::reconcile( $sa, $e - 100 * DAY_IN_SECONDS );
$m = last_mail( 'ana@tarifa.com' );
check( $m && 'Cambio en el monto de tu renovación: tarifa.com' === $m['subject'] && false !== strpos( $m['body'], '$2,436' ) && $puts === count( mp_calls( 'PUT', '/preapproval/' . $sub['id'] ) ), 'Sube la tarifa: primero se avisa al cliente (2,330.44 → 2,436.00), sin tocar Mercado Pago' );
$S::reconcile( $sa, $e - 80 * DAY_IN_SECONDS );
check( $puts === count( mp_calls( 'PUT', '/preapproval/' . $sub['id'] ) ), 'Antes de 30 días desde el aviso no se cambia' );
$S::reconcile( $sa, $e - 13 * DAY_IN_SECONDS );
check( $puts === count( mp_calls( 'PUT', '/preapproval/' . $sub['id'] ) ), 'Dentro de la ventana del cobro, tampoco' );
$S::reconcile( $sa, $e - 60 * DAY_IN_SECONDS + 1 );
$put = mp_calls( 'PUT', '/preapproval/' . $sub['id'] );
check( $puts + 1 === count( $put ) && 2436.0 === (float) end( $put )['body']['auto_recurring']['transaction_amount'] && 2436.0 === (float) $S::sub( $sa, 'main' )['amount'], 'Pasado el plazo y fuera de la ventana: el monto nuevo se pone en Mercado Pago · ' . json_encode( array( $puts, count( $put ), end( $put ), $S::sub( $sa, 'main' ), array_slice( (array) $P::svc( $sa, 'log' ), -3 ) ) ) );
update_post_meta( 20, '_digitalisimo_precio_renovacion', '509' );

// ── 11. Aviso perdido: la conciliación lo encuentra ─────────────────────────────────────────────────────────────
$lost = mp_ap( $sub['id'], 'approved', 'processed', 2436.0, $e - 12 * DAY_IN_SECONDS );
$S::reconcile( $sa, $e - 12 * DAY_IN_SECONDS ); digi_run_queue();
check( near( (int) $P::svc( $sa, 'expires' ), strtotime( '+1 year', $e ) ) && preg_grep( '/encontrado por la conciliación/', array_column( mails_to( 'admin@tienda.test' ), 'subject' ) ), 'Sin aviso, la conciliación diaria aplica el cobro, renueva y avisa al dueño' );

// ── 12. Seguridad: nada del token en correos, notas, bitácoras ni la vista del cliente ──────────────────────────
$blob = json_encode( array( $GLOBALS['mails'], array_map( function ( $o ) { return $o->notes; }, $GLOBALS['orders'] ), $GLOBALS['postmeta'], $S::view( $s ) ) );
check( false === strpos( $blob, $GLOBALS['mp']['token'] ) && false === strpos( $blob, SECRET ) && ! array_filter( $GLOBALS['mp']['calls'], function ( $c ) { return $c['in_url']; } ), 'El token y la clave secreta no aparecen en correos, notas, servicios ni la vista; nunca van en la URL' );
$GLOBALS['user_id'] = 8;
ob_start(); $S::account_page(); $page = ob_get_clean();
check( false === strpos( $page, 'anual.com' ) && false !== strpos( $page, 'Todavía no tienes servicios' ), 'Mi cuenta de otro cliente no muestra servicios ajenos' );
$GLOBALS['user_id'] = 7;
ob_start(); $S::account_page(); $page = ob_get_clean();
check( false !== strpos( $page, 'anual.com' ) && 'TEST-pub-abc' === $GLOBALS['localized']['digitalisimo-hosting-autorenew']['publicKey'] && false === strpos( json_encode( $GLOBALS['localized'] ), $GLOBALS['mp']['token'] ), 'Al navegador sólo va la clave pública' );

// ── 13. 401: se detiene todo ────────────────────────────────────────────────────────────────────────────────────
$GLOBALS['mp']['mode'] = 'auth';
$n = count( $GLOBALS['mp']['calls'] );
$S::reconcile( $sa );
check( $n + 2 === count( $GLOBALS['mp']['calls'] ) && '/users/me' === end( $GLOBALS['mp']['calls'] )['path'] && Digitalisimo_Hosting_MercadoPago::from_settings()->stopped() && preg_grep( '/Mercado Pago rechazó el access token/', array_column( mails_to( 'admin@tienda.test' ), 'subject' ) ), 'Un 401 detiene todo y avisa al dueño' );
$S::reconcile( $sa ); $S::daily(); $S::activate( buy( 72, 'otro401.com' ), array( 'main' => mp_token() ) );
check( $n + 2 === count( $GLOBALS['mp']['calls'] ), 'Con la parada, ninguna llamada más (ni la conciliación ni un alta): nunca se reintenta con una clave mala' );
$GLOBALS['mp']['mode'] = '';
$S::store( array( 'unblock' => 1 ) );
check( ! Digitalisimo_Hosting_MercadoPago::from_settings()->stopped(), '«Ya corregí la causa» quita la parada' );

// ── 14. Invitaciones y la línea del aviso con enlace ────────────────────────────────────────────────────────────
// En producción: en modo prueba no se invita a clientes (revisión final 6, 5).
$S::store( array( 'mode' => 'live', 'live_access_token' => $GLOBALS['mp']['token'], 'live_public_key' => 'APP_USR-pub' ) );
$GLOBALS['mails'] = array();
$old = buy( 72, 'viejo.com' );
$P::svc_set( $old, array( 'created' => 1 ) ); // un cliente de antes de encender la renovación automática
$si = buy( 72, 'nuevo.com' );
$S::daily();
$S::daily();
$inv = array_values( array_filter( mails_to( 'ana@nuevo.com' ), function ( $m ) { return false !== strpos( $m['subject'], 'se renueve solo' ); } ) );
check( 1 === count( $inv ) && false !== strpos( $inv[0]['body'], 'Nunca cobramos sin tu autorización' ) && 'manual' === $S::billing( $si ), 'Un servicio nuevo recibe UNA invitación; nadie queda con cobro automático sin autorizarlo' );
check( ! array_filter( mails_to( 'ana@viejo.com' ), function ( $m ) { return false !== strpos( $m['subject'], 'se renueve solo' ); } ), 'A los clientes de antes no se les invita solo (lo decide el dueño desde el panel)' );
$P::daily( (int) $P::svc( $si, 'expires' ) - 29 * DAY_IN_SECONDS );
$m = array_values( array_filter( mails_to( 'ana@nuevo.com' ), function ( $m ) { return 0 === strpos( $m['subject'], 'Tu hosting vence en 30' ); } ) );
check( 1 === count( $m ) && false !== strpos( $m[0]['body'], 'order-pay' ) && false !== strpos( $m[0]['body'], 'Activa la renovación automática' ), 'El aviso con enlace invita a la automática, sin forzarla' );
$_POST = array( 'action' => $S::ADMIN_ACTION, 'op' => 'invite_all', 'service' => 0, '_wpnonce' => 'n:' . $S::nonce_action( 'invite_all', 0 ) );
try { $S::admin_handle(); } catch ( Digi_Test_Redirect $e ) {}
$_POST = array();
$inv_old = function () { return count( array_filter( mails_to( 'ana@viejo.com' ), function ( $m ) { return false !== strpos( $m['subject'], 'se renueve solo' ); } ) ); };
check( 1 === count( array_filter( mails_to( 'ana@nuevo.com' ), function ( $m ) { return false !== strpos( $m['subject'], 'se renueve solo' ); } ) ) && 1 === $inv_old(), 'Los clientes de antes se invitan desde el panel («Invitar a todos»), una vez; a quien ya se invitó no se le repite' );

$S::store( array( 'mode' => 'test', 'live_access_token' => '', 'live_access_token_remove' => 1, 'live_public_key' => '' ) );
check( ! $S::live() && ! $S::inviting(), 'En modo prueba no se invita a clientes' );

// ── 15. Pagos automáticos: preparado, apagado sin la constante ──────────────────────────────────────────────────
$S::store( array( 'charger' => 'automatic' ) );
check( 'preapproval' === $S::settings()['charger'] && 'preapproval' === $S::charger()->id(), 'Sin la constante DIGITALISIMO_MP_AUTOMATIC_PAYMENTS no se puede elegir Pagos automáticos' );
define( 'DIGITALISIMO_MP_AUTOMATIC_PAYMENTS', true );
$S::store( array( 'charger' => 'automatic' ) );
ob_start(); $S::settings_section(); $html = ob_get_clean();
check( 'preapproval' === $S::charger()->id() && 'preapproval' === $S::settings()['charger'] && false !== strpos( $html, 'todavía no aplica sus cobros' ) && ! Digitalisimo_Hosting_Charger_Automatic::usable(), 'Con la constante tampoco: esta versión no aplica los cobros de /v1/orders, así que la vía queda cerrada y se dice (revisión final, A4)' );
$r = ( new Digitalisimo_Hosting_Charger_Automatic( $S::api() ) )->charge( array( 'customer' => '1234-cust', 'card' => '9876', 'method' => 'visa' ), 2330.44, 'MXN', 'dhs-1-main', Digitalisimo_Hosting_MercadoPago::idem( 'x' ) );
$o = end( $GLOBALS['mp']['orders'] ); $call = end( $GLOBALS['mp']['calls'] );
check( 'ok' === $r['kind'] && '2330.44' === $o['total_amount'] && '1234-cust' === $o['payer']['customer_id'] && 'merchant' === $o['transactions']['payments'][0]['stored_credential']['payment_initiator'] && '' !== $call['idem'], 'El cobro de Pagos automáticos va a /v1/orders iniciado por el comercio, con clave de idempotencia' );
$S::store( array( 'charger' => 'preapproval' ) );

// ── 16. Revisión crítica: respuestas perdidas, duplicadas, cortes y 403 de política ─────────────────────────────
$GLOBALS['mp']['mode'] = 'policy403';
$S::reconcile( $sa );
$GLOBALS['mp']['mode'] = '';
check( ! Digitalisimo_Hosting_MercadoPago::from_settings()->stopped(), 'Un 403 de una política antifraude no detiene la integración (sólo un token inválido)' );
$sl = buy( 72, 'perdida.com' );
$GLOBALS['mp']['mode'] = 'lose_create';
$r1 = $S::activate( $sl, array( 'main' => mp_token() ) );
$r2 = $S::activate( $sl, array( 'main' => mp_token() ) );
$mine = array_filter( $GLOBALS['mp']['pre'], function ( $x ) use ( $sl, $S ) { return $S::ref( $sl, 'main' ) === $x['external_reference']; } );
check( ! $r1['ok'] && $r2['ok'] && 1 === count( $mine ) && key( $mine ) === $S::sub( $sl, 'main' )['id'], 'Si la respuesta al crear se pierde, el segundo intento adopta la suscripción que Mercado Pago ya creó (nunca dos)' );
$dupid = '2c938084dupdupdupdupdupdupdup0001';
$GLOBALS['mp']['pre'][ $dupid ] = array( 'id' => $dupid, 'collector_id' => 999, 'status' => 'authorized', 'external_reference' => $S::ref( $sl, 'main' ), 'auto_recurring' => array( 'frequency' => 12, 'transaction_amount' => 2330.44, 'currency_id' => 'MXN' ), 'next_payment_date' => mp_iso( time() ) );
$orph = mp_ap( $dupid, 'approved', 'processed', 2330.44, time() );
$n_orders = count( $GLOBALS['orders'] );
mp_webhook( 'subscription_authorized_payment', $orph, SECRET ); digi_run_queue();
check( 'canceled' === $GLOBALS['mp']['pre'][ $dupid ]['status'] && in_array( (string) $GLOBALS['mp']['ap'][ $orph ]['payment']['id'], $GLOBALS['mp']['refunds'], true ) && $n_orders === count( $GLOBALS['orders'] ) && preg_grep( '/suscripción duplicada en Mercado Pago/', array_column( mails_to( 'admin@tienda.test' ), 'subject' ) ), 'Una suscripción duplicada que cobra: se cancela, se reembolsa y se avisa (nunca en silencio)' );
$el = (int) $P::svc( $sl, 'expires' );
$pid = 'cut' . time(); $apc = '777001';
$GLOBALS['mp']['pay']['777002'] = array( 'id' => 777002, 'status' => 'approved', 'transaction_amount' => 2330.44, 'currency_id' => 'MXN', 'live_mode' => false, 'collector_id' => 999 );
add_option( 'dh_mp_ap_' . $apc, time() - 3600 );
$P::svc_set( $sl, array( 'mp_charges' => array( $apc => array( 'payment' => '777002', 'amount' => 2330.44, 'status' => 'applying', 'part' => 'main', 't' => time() - 3600 ) ) ) );
$S::reconcile( $sl, $el - 20 * DAY_IN_SECONDS ); digi_run_queue();
check( near( (int) $P::svc( $sl, 'expires' ), strtotime( '+1 year', $el ) ) && 'applied' === $P::svc( $sl, 'mp_charges' )[ $apc ]['status'], 'Un cobro reclamado que quedó a medias (PHP cortado) se retoma: pedido pagado y renovación, sin cobrar otra vez' );
$late2 = mp_ap( $S::sub( $sl, 'main' )['id'], 'approved', 'processed', 2330.44, $el - 12 * DAY_IN_SECONDS );
$n_orders = count( $GLOBALS['orders'] );
mp_webhook( 'subscription_authorized_payment', $late2, SECRET ); digi_run_queue();
check( $n_orders === count( $GLOBALS['orders'] ) && in_array( (string) $GLOBALS['mp']['ap'][ $late2 ]['payment']['id'], $GLOBALS['mp']['refunds'], true ), 'Una segunda cuota aprobada del mismo periodo se reembolsa (también contra un pedido automático ya aplicado)' );
$sd = buy( 71, 'dospartes.com' );
$S::activate( $sd, array( 'main' => mp_token(), 'domain' => mp_token() ) );
$S::fallback( $sd, 'main', 'prueba' ); $S::fallback( $sd, 'domain', 'prueba' );
check( $S::fallback_of( $sd, 'main' ) && $S::fallback_of( $sd, 'domain' ) && ! $S::covers( $sd, 'main', (int) $P::svc( $sd, 'expires' ) ), 'Cada parte guarda su propia caída a manual (la del dominio no borra la del hosting)' );
$ccall = count( mp_calls( 'PUT', '/preapproval' ) );
$GLOBALS['mp']['pre'][ $S::sub( $sd, 'main' )['id'] ]['status'] = 'canceled';
$rd = $S::deactivate( $sd, 'la prueba' );
check( $rd['ok'] && 'manual' === $S::billing( $sd ), 'Cancelar una suscripción que Mercado Pago ya tenía cancelada (400) se confirma con una consulta y no deja nada vivo' );

// ── 17. Revisión final: índice perdido, API sin respuesta, fechas en el borde, autoservicio, pausas y demás ──────
// A1: con el índice perdido, la cuota de la suscripción PROPIA se aplica (nunca se cancela ni se reembolsa).
$sx = buy( 72, 'indice.com' );
$ex = (int) $P::svc( $sx, 'expires' );
$S::activate( $sx, array( 'main' => mp_token() ) );
$subx = $S::sub( $sx, 'main' );
delete_option( $S::INDEX );
$apx = mp_ap( $subx['id'], 'approved', 'processed', null, $ex - 12 * DAY_IN_SECONDS );
$nref = count( $GLOBALS['mp']['refunds'] );
mp_webhook( 'subscription_authorized_payment', $apx, SECRET ); digi_run_queue();
check( 'authorized' === $GLOBALS['mp']['pre'][ $subx['id'] ]['status'] && $nref === count( $GLOBALS['mp']['refunds'] ) && near( (int) $P::svc( $sx, 'expires' ), strtotime( '+1 year', $ex ) ) && array( $sx, 'main' ) === $S::locate( $subx['id'] ), 'Con el índice perdido, la cuota de la suscripción vigente se aplica (se busca en los servicios y se repone el índice), sin cancelar ni reembolsar (A1)' );
// A2: Mercado Pago cobró pero la API contesta 401: nada se le pide al cliente, se avisa al dueño y se retiene.
$sr = buy( 72, 'rotado.com' );
$er = (int) $P::svc( $sr, 'expires' );
$S::activate( $sr, array( 'main' => mp_token() ) );
mp_ap( $S::sub( $sr, 'main' )['id'], 'approved', 'processed', null, $er - 12 * DAY_IN_SECONDS );
$GLOBALS['mp']['mode'] = 'auth'; $GLOBALS['mails'] = array();
$S::reconcile( $sr, $er - 12 * DAY_IN_SECONDS + 10 * DAY_IN_SECONDS );
check( ! mails_to( 'ana@rotado.com' ) && ! $S::fallback_of( $sr, 'main' ) && preg_grep( '/no se pudo consultar a Mercado Pago: rotado\.com/', array_column( mails_to( 'admin@tienda.test' ), 'subject' ) ) && $S::hold( false, $sr, $er + 8 * DAY_IN_SECONDS ), 'Si la API no contesta bien dentro de la ventana de reintentos, no se concluye «no llegó cobro»: ni enlace al cliente ni caída a manual; aviso al dueño y la suspensión se retiene (A2)' );
// Decisión del dueño (ronda 7): cerrada la ventana sin poder consultar, el cliente recibe el enlace con todas las formas de
// pago, no antes de su vencimiento (revisión final 9).
$S::reconcile( $sr, $er + 60 );
check( preg_grep( '/Paga tu renovación: rotado\.com/', array_column( mails_to( 'ana@rotado.com' ), 'subject' ) ) && $S::fallback_of( $sr, 'main' ), 'Cerrada la ventana sin poder consultar (401), se ofrece el enlace con todas las formas de pago (decisión del dueño)' );
$GLOBALS['mp']['mode'] = ''; $S::store( array( 'unblock' => 1 ) );
$S::reconcile( $sr, $er - 12 * DAY_IN_SECONDS + 11 * DAY_IN_SECONDS + 120 ); digi_run_queue();
$fbr = $S::fallback_of( $sr, 'main' );
check( near( (int) $P::svc( $sr, 'expires' ), strtotime( '+1 year', $er ) ) && ( ! $fbr || abs( (int) $fbr['cycle'] - (int) $P::svc( $sr, 'expires' ) ) > 2 * DAY_IN_SECONDS ), 'Al volver la API, la conciliación aplica el cobro que sí llegó (y el periodo siguiente vuelve a ser automático)' );
// A3: mensual con día de cobro 31, la suscripción con su ancla de febrero: el cobro del 25-mar a cualquier hora se aplica.
$s5 = buy( 71, 'dia31.com' );
$P::svc_set( $s5, array( 'started' => gmmktime( 15, 0, 0, 1, 31, 2027 ), 'expires' => gmmktime( 15, 0, 0, 3, 31, 2027 ) ) );
$S::activate( $s5, array( 'main' => mp_token(), 'domain' => mp_token() ) );
$all = $S::subs( $s5 ); $all['main']['days'] = 3; $P::svc_set( $s5, array( 'mp_subs' => $all ) );
$ok5 = true;
foreach ( array( gmmktime( 15, 0, 0, 3, 25, 2027 ), gmmktime( 14, 59, 59, 3, 25, 2027 ), gmmktime( 0, 0, 0, 3, 25, 2027 ), gmmktime( 0, 0, 0, 3, 20, 2027 ) ) as $debit ) {
	$apd = mp_ap( $all['main']['id'], 'approved', 'processed', null, $debit );
	$nref = count( $GLOBALS['mp']['refunds'] );
	$S::process_ap_id( $apd ); digi_run_queue();
	if ( count( $GLOBALS['mp']['refunds'] ) > $nref || (int) $P::svc( $s5, 'expires' ) <= gmmktime( 15, 0, 0, 3, 31, 2027 ) ) $ok5 = false;
	$P::svc_set( $s5, array( 'expires' => gmmktime( 15, 0, 0, 3, 31, 2027 ), 'renewal_order' => 0 ) );
}
check( $ok5, 'Un cobro días antes de lo esperado (ancla de Mercado Pago, cualquier hora) se aplica: la holgura es de 10 días de calendario, nunca se reembolsa en el borde (A3)' );
// M1: «Ofrecer» apagado con una suscripción viva: el cliente sigue viendo, cambiando la tarjeta y cancelando.
$S::store( array( 'enabled' => 0 ) );
$GLOBALS['user_id'] = 7;
ob_start(); $S::account_page(); $page = ob_get_clean();
$menu = $S::menu_items( array( 'dashboard' => 'Escritorio', 'customer-logout' => 'Salir' ) );
$rc = $S::account_action( new Digi_Test_REST_Request( array( 'service' => $sr, 'op' => 'card', 'tokens' => array( 'main' => mp_token() ) ) ) );
check( false !== strpos( $page, 'rotado.com' ) && false !== strpos( $page, 'Cambiar tarjeta' ) && false === strpos( $page, 'data-op="activate"' ) && isset( $menu[ $S::ENDPOINT ] ) && 200 === $rc->status, 'Apagada para clientes nuevos, quien tiene una suscripción viva conserva Mis servicios, cambiar la tarjeta y cancelar; nadie puede activar (M1)' );
$S::store( array( 'enabled' => 1 ) );
// M4: pausada y reanudada desde la cuenta de Mercado Pago del cliente.
$pid4 = $S::sub( $sr, 'main' )['id'];
$GLOBALS['mp']['pre'][ $pid4 ]['status'] = 'paused'; $S::sync_by_id( $pid4 );
$v4 = $S::view( $sr );
check( 'paused' === $S::sub( $sr, 'main' )['status'] && 'auto' === $S::billing( $sr ) && false !== strpos( $v4['billing_text'], 'en pausa' ) && ! $S::covers( $sr, 'main', (int) $P::svc( $sr, 'expires' ) ), 'Pausada en Mercado Pago: el cliente la ve «en pausa» (y puede cancelarla) y el periodo se paga con enlace (M4)' );
$GLOBALS['mp']['pre'][ $pid4 ]['status'] = 'authorized'; $S::sync_by_id( $pid4 );
check( 'authorized' === $S::sub( $sr, 'main' )['status'] && 'auto' === $S::billing( $sr ) && $S::covers( $sr, 'main', (int) $P::svc( $sr, 'expires' ) ), 'Reanudada allá: vuelve a cobrarse sola y se ve así (M4)' );
// M3: un mensual que ya recibió «vence en 7 días» de la versión anterior no recibe además «vence en 10 días».
$s3 = buy( 71, 'avisos.com' );
$e3 = (int) $P::svc( $s3, 'expires' );
$P::renewal_order( $s3 );
$P::svc_set( $s3, array( 'notices' => array( 'cycle' => $e3, 'sent' => array( '7' ) ) ) );
$GLOBALS['mails'] = array();
$P::daily( $e3 - 5 * DAY_IN_SECONDS );
check( ! preg_grep( '/vence en 10 días/', array_column( mails_to( 'ana@avisos.com' ), 'subject' ) ), 'Tras cambiar el aviso del mensual de 7 a 10 días, no se repite el primer aviso con el número equivocado (M3)' );
// Reembolso que falla en una duplicada: el dueño recibe «REEMBOLSA a mano».
$dup2 = '2c938084dupdupdupdupdupdupdup0002';
$GLOBALS['mp']['pre'][ $dup2 ] = array( 'id' => $dup2, 'collector_id' => 999, 'status' => 'authorized', 'external_reference' => $S::ref( $sx, 'main' ), 'auto_recurring' => array( 'frequency' => 12, 'transaction_amount' => 2330.44, 'currency_id' => 'MXN' ), 'next_payment_date' => mp_iso( time() ) );
$apf = mp_ap( $dup2, 'approved', 'processed', 2330.44, time() );
$GLOBALS['mp']['refund_fail'] = true;
mp_webhook( 'subscription_authorized_payment', $apf, SECRET ); digi_run_queue();
$GLOBALS['mp']['refund_fail'] = false;
check( preg_grep( '/^\[Tienda\] DIGITALÍSIMO Hosting: REEMBOLSA a mano: suscripción duplicada/', array_column( mails_to( 'admin@tienda.test' ), 'subject' ) ), 'Si el reembolso de una duplicada falla, el dueño recibe «REEMBOLSA a mano» con el número de pago' );
// 403 con «token» en el texto, o un 401 de UNA operación con el token bueno: no detienen la integración.
$GLOBALS['mp']['mode'] = 'token403';
$S::activate( buy( 72, 'tarjeta403.com' ), array( 'main' => mp_token() ) );
$GLOBALS['mp']['mode'] = 'card401';
$S::activate( buy( 72, 'tarjeta401.com' ), array( 'main' => mp_token() ) );
$GLOBALS['mp']['mode'] = '';
check( ! Digitalisimo_Hosting_MercadoPago::from_settings()->stopped(), 'Un 403 (aunque diga «token») o un 401 de una sola operación con el token bueno (GET /users/me lo confirma) no detienen a todos' );
// Servicio vencido hace más de un periodo: el primer cobro siempre en el futuro.
$sp = buy( 71, 'pasado.com' );
$P::svc_set( $sp, array( 'expires' => time() - 40 * DAY_IN_SECONDS ) );
$S::activate( $sp, array( 'main' => mp_token(), 'domain' => mp_token() ) );
$pp = array_values( array_filter( mp_calls( 'POST', '/preapproval' ), function ( $c ) use ( $S, $sp ) { return $S::ref( $sp, 'main' ) === $c['body']['external_reference']; } ) );
check( $pp && strtotime( $pp[0]['body']['auto_recurring']['start_date'] ) > time(), 'Un servicio vencido hace más de un periodo no manda start_date en el pasado' );
// Adopción tras una respuesta perdida: se pone la tarjeta que el cliente acaba de escribir.
$sa2 = buy( 72, 'adopta.com' );
$GLOBALS['mp']['mode'] = 'lose_create';
$S::activate( $sa2, array( 'main' => mp_token() ) );
$tok2 = mp_token();
$S::activate( $sa2, array( 'main' => $tok2 ) );
$puts2 = array_filter( mp_calls( 'PUT', '/preapproval/' . $S::sub( $sa2, 'main' )['id'] ), function ( $c ) use ( $tok2 ) { return $tok2 === ( $c['body']['card_token_id'] ?? '' ); } );
check( 1 === count( $puts2 ), 'Al adoptar la suscripción que Mercado Pago ya había creado, se le pone la tarjeta nueva (PUT card_token_id)' );
// Identidad del sitio: un clon (otra dirección) no concilia ni aplica nada, y el escritorio lo dice.
update_option( 'home', 'https://copia.tienda.test' );
$n_calls = count( $GLOBALS['mp']['calls'] );
$S::daily(); $S::reconcile( $sx );
$_GET = array( 'page' => 'digitalisimo-hosting' ); ob_start(); $S::admin_notice(); $notice = ob_get_clean(); $_GET = array();
check( ! $S::working() && $n_calls === count( $GLOBALS['mp']['calls'] ) && false !== strpos( $notice, 'la dirección del sitio cambió' ) && 0 === strpos( $S::ref( 1, 'main' ), 'dhs-' ) && 1 === preg_match( '/^dhs-[0-9a-f]{6}-1-main$/', $S::ref( 1, 'main' ) ), 'Con otra dirección (un clon), no se llama a Mercado Pago ni se aplica nada; la referencia lleva la identidad del sitio' );
delete_option( 'home' );
// Quitar el token con suscripciones vivas: el escritorio lo dice.
$tok_bak = $GLOBALS['mp']['token'];
$S::store( array( 'test_access_token' => '', 'test_access_token_remove' => 1 ) );
$_GET = array( 'page' => 'digitalisimo-hosting-services' ); ob_start(); $S::admin_notice(); $notice = ob_get_clean(); $_GET = array();
check( false !== strpos( $notice, 'no hay access token de prueba y hay renovaciones automáticas vivas' ), 'Quitar el token con suscripciones vivas se avisa en el escritorio' );
$S::store( array( 'test_access_token' => $tok_bak ) );

// ── 18. Revisión final 2: dirección del sitio, consultas a medias por parte, pausas, bajas y adopciones ──────────
$GLOBALS['user_id'] = 7;
// N1: la identidad es el host (sin esquema ni www); un dominio nuevo con suscripciones vivas espera confirmación.
update_option( 'home', 'http://tienda.test' );
$S::store( array( 'confirm_site' => $S::site_ident() ) );
update_option( 'home', 'https://www.tienda.test' );
check( ! $S::site_moved() && $S::working(), 'Pasar de http a https o agregar «www» no cambia la identidad del sitio (N1)' );
$sn = buy( 72, 'mudanza.com' );
$en = (int) $P::svc( $sn, 'expires' );
$S::activate( $sn, array( 'main' => mp_token() ) );
$subn = $S::sub( $sn, 'main' );
check( $S::ref( $sn, 'main' ) === $subn['ref'], 'Cada suscripción guarda la referencia con la que nació (N1)' );
update_option( 'home', 'https://nuevo-dominio.test' );
$GLOBALS['mails'] = array();
$apn = mp_ap( $subn['id'], 'approved', 'processed', null, $en - 12 * DAY_IN_SECONDS );
mp_webhook( 'subscription_authorized_payment', $apn, SECRET ); digi_run_queue();
$P::daily( $en - 29 * DAY_IN_SECONDS );
check( $S::site_moved() && ! mails_to( 'ana@mudanza.com' ) && $S::hold( false, $sn, $en + 30 * DAY_IN_SECONDS ) && preg_grep( '/URGENTE: renovación automática detenida por cambio de dirección/', array_column( mails_to( 'admin@tienda.test' ), 'subject' ) ), 'Con otro dominio y una suscripción viva: ni enlace de pago al cliente ni suspensión, y correo URGENTE al dueño (N1)' );
$S::store( array( 'days_before' => 12 ) );
check( $S::site_moved(), 'Guardar los ajustes no adopta en silencio la dirección nueva con suscripciones vivas (N1)' );
ob_start(); $S::settings_section(); $html = ob_get_clean();
check( false !== strpos( $html, 'Confirmar la dirección' ) && false !== strpos( $html, 'nuevo-dominio.test' ) && false !== strpos( $html, 'quita el access token' ), 'Los ajustes piden la confirmación explícita (escribiendo la dirección nueva) y dicen qué hacer si es una copia (N1, R6)' );
$S::store( array( 'confirm_site' => $S::site_ident() ) );
mp_webhook( 'subscription_authorized_payment', $apn, SECRET ); digi_run_queue();
check( ! $S::site_moved() && near( (int) $P::svc( $sn, 'expires' ), strtotime( '+1 year', $en ) ) && ! in_array( (string) $GLOBALS['mp']['ap'][ $apn ]['payment']['id'], $GLOBALS['mp']['refunds'], true ), 'Confirmada la dirección, el cobro que Mercado Pago hizo se aplica contra la referencia con que nació la suscripción (N1)' );
// Clon (otra dirección sin confirmar): no cancela ni cambia montos.
update_option( 'home', 'https://copia2.test' );
$puts0 = count( mp_calls( 'PUT', '/preapproval' ) );
$rc = $S::deactivate( $sn, 'la prueba' );
$S::reconcile( $sn );
check( ! $rc['ok'] && $puts0 === count( mp_calls( 'PUT', '/preapproval' ) ) && 'authorized' === $GLOBALS['mp']['pre'][ $subn['id'] ]['status'], 'Un clon (dirección sin confirmar) no cancela ni cambia montos en Mercado Pago' );
update_option( 'home', 'https://nuevo-dominio.test' );
// N2: la cuota aprobada existe pero su pago no se puede consultar: no se concluye «no llegó cobro».
$s2b = buy( 72, 'pago500.com' );
$e2b = (int) $P::svc( $s2b, 'expires' );
$S::activate( $s2b, array( 'main' => mp_token() ) );
mp_ap( $S::sub( $s2b, 'main' )['id'], 'approved', 'processed', null, $e2b - 12 * DAY_IN_SECONDS );
$GLOBALS['mp']['pay500'] = true; $GLOBALS['mails'] = array();
$S::reconcile( $s2b, $e2b - 12 * DAY_IN_SECONDS + 10 * DAY_IN_SECONDS );
check( ! $S::fallback_of( $s2b, 'main' ) && ! mails_to( 'ana@pago500.com' ) && isset( $S::troubles( $s2b )['main'] ), 'Si la consulta del pago falla dentro de la ventana de reintentos, no cae a manual ni se pide pagar; queda anotado el problema (N2)' );
// Decisión del dueño (ronda 7): cerrada la ventana y sin poder consultar, se ofrece el enlace con todas las formas de pago
// (no antes del vencimiento; revisión final 9).
$S::reconcile( $s2b, $e2b + 60 );
$GLOBALS['mp']['pay500'] = false;
$pm = array_values( array_filter( mails_to( 'ana@pago500.com' ), function ( $m ) { return 0 === strpos( $m['subject'], 'Paga tu renovación' ); } ) );
check( $S::fallback_of( $s2b, 'main' ) && $pm && false !== strpos( $pm[0]['body'], 'no podemos confirmar el cobro automático' ) && false !== strpos( $pm[0]['body'], 'devolvemos el cargo duplicado' ), 'Cerrada la ventana sin poder consultar, el cliente recibe el enlace con todas las formas de pago y la promesa del reembolso si se duplica (decisión del dueño)' );
// N3: hosting sin poder consultarse y dominio que sí contesta: el problema del hosting no se borra.
$s3b = buy( 71, 'partes.com' );
$S::activate( $s3b, array( 'main' => mp_token(), 'domain' => mp_token() ) );
$GLOBALS['mp']['fail_pre'] = array( $S::sub( $s3b, 'main' )['id'] );
$e3b = (int) $P::svc( $s3b, 'expires' );
$S::reconcile( $s3b, $e3b + 20 * DAY_IN_SECONDS );
$GLOBALS['mp']['fail_pre'] = array();
check( isset( $S::troubles( $s3b )['main'] ) && ! isset( $S::troubles( $s3b )['domain'] ) && $S::hold( false, $s3b, $e3b + 20 * DAY_IN_SECONDS ), 'La retención es por parte: el «ok» del dominio no borra el problema del hosting y no se suspende (N3)' );
// N4: pausada y luego cancelada en Mercado Pago: pasa a manual y se avisa.
$pid = $S::sub( $s2b, 'main' )['id'];
$GLOBALS['mp']['pre'][ $pid ]['status'] = 'paused'; $S::sync_by_id( $pid );
$GLOBALS['mp']['pre'][ $pid ]['status'] = 'canceled'; $GLOBALS['mails'] = array(); $S::sync_by_id( $pid );
check( 'manual' === $S::billing( $s2b ) && preg_grep( '/Renovación automática desactivada: pago500\.com/', array_column( mails_to( 'ana@pago500.com' ), 'subject' ) ) && preg_grep( '/renovación automática cancelada: pago500\.com/', array_column( mails_to( 'admin@tienda.test' ), 'subject' ) ), 'Pausada y luego cancelada en Mercado Pago: pasa a manual y avisa a los dos (N4)' );
// N5: la baja de un servicio sin poder cancelar en Mercado Pago avisa, y la revisión diaria lo reintenta.
$s5b = buy( 72, 'baja.com' );
$S::activate( $s5b, array( 'main' => mp_token() ) );
$tokb = $GLOBALS['mp']['token'];
$S::store( array( 'test_access_token' => '', 'test_access_token_remove' => 1 ) );
$GLOBALS['mails'] = array();
$P::cancel_service( $s5b ); digi_run_queue();
check( preg_grep( '/cancela a mano la renovación automática de baja\.com/', array_column( mails_to( 'admin@tienda.test' ), 'subject' ) ) && 'authorized' === $GLOBALS['mp']['pre'][ $S::sub( $s5b, 'main' )['id'] ]['status'], 'La baja que no pudo cancelar la suscripción lo avisa al dueño (N5)' );
$S::store( array( 'test_access_token' => $tokb ) );
$S::daily();
check( 'canceled' === $GLOBALS['mp']['pre'][ $S::sub( $s5b, 'main' )['id'] ]['status'], 'La revisión diaria reintenta cancelar las suscripciones de servicios dados de baja (N5)' );
// N6: un 401 de una operación con 403 en /users/me no detiene todo.
$GLOBALS['mp']['mode'] = 'card401me403';
$S::activate( buy( 72, 'me403.com' ), array( 'main' => mp_token() ) );
$GLOBALS['mp']['mode'] = '';
check( ! Digitalisimo_Hosting_MercadoPago::from_settings()->stopped(), 'Sólo un 401 de /users/me confirma la parada global (un 403 no) (N6)' );
// N9: adopción cuya tarjeta nueva no se acepta: la suscripción del intento perdido se cancela.
$s9 = buy( 72, 'adopta2.com' );
$GLOBALS['mp']['mode'] = 'lose_create';
$S::activate( $s9, array( 'main' => mp_token() ) );
$lost = array_keys( array_filter( $GLOBALS['mp']['pre'], function ( $x ) use ( $S, $s9 ) { return $S::ref( $s9, 'main' ) === $x['external_reference']; } ) );
$r9 = $S::activate( $s9, array( 'main' => 'tokNoRegistrado99' ) );
check( ! $r9['ok'] && false !== strpos( $r9['message'], 'Inténtalo otra vez' ) && 'canceled' === $GLOBALS['mp']['pre'][ $lost[0] ]['status'], 'Si la tarjeta nueva no entra al adoptar, la suscripción del intento perdido se cancela y se pide intentar otra vez (N9)' );
// change_card sin mensajes internos.
$GLOBALS['mp']['mode'] = 'auth';
$rcard = $S::change_card( $sn, array( 'main' => mp_token() ) );
$GLOBALS['mp']['mode'] = ''; $S::store( array( 'unblock' => 1 ) );
check( ! $rcard['ok'] && false === stripos( $rcard['message'], 'token' ), 'Cambiar la tarjeta nunca le muestra al cliente detalles internos' );
// Caída a manual y reintento por parte: activar después el dominio no borra lo del hosting.
$sp2 = buy( 71, 'porparte.com' );
$S::activate( $sp2, array( 'main' => mp_token() ) );
$S::fallback( $sp2, 'main', 'prueba' );
$S::activate( $sp2, array( 'domain' => mp_token() ) );
check( $S::fallback_of( $sp2, 'main' ) && $S::covers( $sp2, 'domain', $P::domain_due( $sp2 ) ), 'Activar después la otra parte no borra la caída a manual de la primera' );
// subs_alive() sin el índice.
delete_option( $S::INDEX );
check( $S::subs_alive(), 'Sin el índice, se sabe igual que hay suscripciones vivas' );

// ── 19. Revisión final 3: copias en el mismo host, confirmar tarde, cuotas acumuladas, clave de 1.0.41, avisos ───────
$GLOBALS['nc']['balance'] += 2000; // muchas compras de prueba: que no falte saldo en el registrador simulado
update_option( 'home', 'https://tienda.test' );
$S::store( array( 'confirm_site' => $S::site_ident() ) );
$GLOBALS['mp']['refunds'] = array();
// R1: una copia en una subcarpeta, en otro puerto o en /wp del mismo host se detecta como otra dirección.
$moved_all = true;
foreach ( array( 'https://tienda.test/staging', 'http://tienda.test:8080/copia', 'https://www.tienda.test/wp' ) as $h ) { update_option( 'home', $h ); if ( ! $S::site_moved() || $S::working() ) $moved_all = false; }
update_option( 'home', 'https://tienda.test' );
check( $moved_all && ! $S::site_moved(), 'Una copia en una subcarpeta, en otro puerto o en /wp del mismo host es otra dirección (R1)' );
$sa1 = buy( 72, 'subdir.com' ); $S::activate( $sa1, array( 'main' => mp_token() ) );
$ida1 = $S::sub( $sa1, 'main' )['id'];
update_option( 'home', 'https://tienda.test/staging' );
$GLOBALS['mails'] = array(); delete_option( 'digitalisimo_hosting_mp_move_alert' );
$P::cancel_service( $sa1 ); digi_run_queue();
$sub_bajas = array_values( array_filter( mails_to( 'admin@tienda.test' ), function ( $m ) { return false !== strpos( $m['subject'], 'subdir.com' ); } ) );
check( 'authorized' === $GLOBALS['mp']['pre'][ $ida1 ]['status'] && $sub_bajas && false !== strpos( $sub_bajas[0]['body'], 'no hagas nada en Mercado Pago' ) && false === strpos( $sub_bajas[0]['subject'], 'cancela a mano' ), 'En la copia, una baja de prueba no toca la suscripción real y el aviso no pide cancelarla a mano (R1, R7)' );
$S::store( array( 'confirm_site' => 1 ) );
check( $S::site_moved(), 'Marcar una casilla ya no confirma: hay que escribir la dirección (R6)' );
$S::daily();
$um = array_values( array_filter( mails_to( 'admin@tienda.test' ), function ( $m ) { return false !== strpos( $m['subject'], 'cambio de dirección' ); } ) );
check( $um && false !== strpos( $um[0]['body'], 'quita aquí el access token' ) && false !== strpos( $um[0]['body'], 'admin.php?page=digitalisimo-hosting' ), 'El correo URGENTE dice «si es una copia, quita aquí el access token» con el enlace (R6)' );
$GLOBALS['user_id'] = 7;
ob_start(); $S::account_page(); $page = ob_get_clean();
$rcard = $S::account_action( new Digi_Test_REST_Request( array( 'service' => $sn, 'op' => 'card', 'tokens' => array( 'main' => mp_token() ) ) ) );
check( false !== strpos( $page, 'mudanza.com' ) && false !== strpos( $page, 'data-op="cancel"' ) && false === strpos( $page, 'data-op="card"' ) && 503 === $rcard->status, 'Con la dirección sin confirmar, Mi cuenta sigue visible y deja cancelar, pero no cambiar la tarjeta' );
update_option( 'home', 'https://tienda.test' );
// R3: dos cuotas mensuales acumuladas mientras la dirección estuvo sin confirmar: se aplican las dos, ninguna se reembolsa.
$sm2 = buy( 71, 'dosmeses.com' ); $S::activate( $sm2, array( 'main' => mp_token(), 'domain' => mp_token() ) );
$e0 = (int) $P::svc( $sm2, 'expires' ); $idm = $S::sub( $sm2, 'main' )['id'];
$e1 = $P::add_months( $e0, 1, $P::billing_day( $sm2 ) );
update_option( 'home', 'https://dos-meses.test' );
$ap1 = mp_ap( $idm, 'approved', 'processed', null, $e0 - 3 * DAY_IN_SECONDS );
$ap2 = mp_ap( $idm, 'approved', 'processed', null, $e1 - 3 * DAY_IN_SECONDS );
$GLOBALS['mails'] = array();
$S::store( array( 'confirm_site' => $S::site_ident() ) );
digi_run_queue();
$S::reconcile( $sm2 ); digi_run_queue();
check( ! array_intersect( array( (string) $GLOBALS['mp']['ap'][ $ap1 ]['payment']['id'], (string) $GLOBALS['mp']['ap'][ $ap2 ]['payment']['id'] ), $GLOBALS['mp']['refunds'] ) && (int) $P::svc( $sm2, 'expires' ) >= $P::add_months( $e1, 1, $P::billing_day( $sm2 ) ) - DAY_IN_SECONDS && ! preg_grep( '/Paga tu renovación/', array_column( mails_to( 'ana@dosmeses.com' ), 'subject' ) ), 'Dos cuotas acumuladas: una por pasada, las dos se aplican y ninguna se reembolsa ni se pide pagar (R3)' );
// R5: con fallas de red o 5xx, el dueño se entera a partir de 2 días y URGENTE a los 15.
$sn5 = buy( 72, 'sinred.com' ); $S::activate( $sn5, array( 'main' => mp_token() ) );
$GLOBALS['mails'] = array(); $GLOBALS['mp']['timeout'] = 9999;
$S::reconcile( $sn5 );
check( ! preg_grep( '/no se pudo consultar/', array_column( mails_to( 'admin@tienda.test' ), 'subject' ) ), 'Un corte de red de un día no manda correo' );
$t = $S::troubles( $sn5 ); $t['main']['since'] = time() - 3 * DAY_IN_SECONDS; $t['main']['alerted'] = 0; $P::svc_set( $sn5, array( 'mp_trouble' => $t ) );
$S::reconcile( $sn5 );
$t = $S::troubles( $sn5 ); $t['main']['since'] = time() - 16 * DAY_IN_SECONDS; $t['main']['alerted'] = 0; $P::svc_set( $sn5, array( 'mp_trouble' => $t ) );
$S::reconcile( $sn5 );
$GLOBALS['mp']['timeout'] = 0;
$subs5 = array_column( mails_to( 'admin@tienda.test' ), 'subject' );
check( preg_grep( '/^\[Tienda\] DIGITALÍSIMO Hosting: no se pudo consultar a Mercado Pago: sinred\.com/', $subs5 ) && preg_grep( '/URGENTE: no se pudo consultar a Mercado Pago: sinred\.com/', $subs5 ), 'Con fallas de red o 5xx el dueño recibe aviso a los 2 días y URGENTE a los 15 (R5)' );
// R4: una suscripción nacida con 1.0.41 (clave con esquema, sin «ref») sigue funcionando sin mudanza.
$su = buy( 72, 'vieja.com' ); $S::activate( $su, array( 'main' => mp_token() ) );
$eu = (int) $P::svc( $su, 'expires' );
update_option( 'home', 'https://tienda.test' ); // la misma dirección de siempre
$oldkey = substr( md5( 'https://tienda.test' ), 0, 6 );
$o = get_option( $S::OPTION ); $o['site'] = $oldkey; unset( $o['site_host'] ); update_option( $S::OPTION, $o, false );
$subu = $S::sub( $su, 'main' ); unset( $subu['ref'] ); $all = $S::subs( $su ); $all['main'] = $subu; $P::svc_set( $su, array( 'mp_subs' => $all ) );
$GLOBALS['mp']['pre'][ $subu['id'] ]['external_reference'] = 'dhs-' . $oldkey . '-' . $su . '-main';
$wk = ! $S::site_moved() && $S::working();
$apu = mp_ap( $subu['id'], 'approved', 'processed', null, $eu - 12 * DAY_IN_SECONDS );
mp_webhook( 'subscription_authorized_payment', $apu, SECRET ); digi_run_queue();
check( $wk && near( (int) $P::svc( $su, 'expires' ), strtotime( '+1 year', $eu ) ) && 'dhs-' . $oldkey . '-' . $su . '-main' === $S::sub( $su, 'main' )['ref'], 'Con la clave de 1.0.41 no hay «mudanza», el cobro se aplica y la referencia se rellena desde Mercado Pago (R4) · ' . json_encode( array( $wk, gmdate( 'Y-m-d', $eu ), gmdate( 'Y-m-d', (int) $P::svc( $su, 'expires' ) ), $S::sub( $su, 'main' )['ref'] ?? null, array_slice( (array) $P::svc( $su, 'log' ), -3 ) ) ) );
// R2: mudanza confirmada tarde. tarde.com ya cobrado; pausa.com pausada por el cliente: avisos retenidos sin anotar,
// al confirmar se concilia en el mismo guardado y nadie se suspende sin haber recibido un enlace.
$sg = buy( 72, 'tarde.com' ); $S::activate( $sg, array( 'main' => mp_token() ) );
$sh = buy( 72, 'pausa.com' ); $S::activate( $sh, array( 'main' => mp_token() ) );
$eg = (int) $P::svc( $sg, 'expires' ); $idg = $S::sub( $sg, 'main' )['id'];
$idh = $S::sub( $sh, 'main' )['id'];
$GLOBALS['mp']['pre'][ $idh ]['status'] = 'paused'; $S::sync_by_id( $idh );
update_option( 'home', 'https://mudado.test' );
mp_ap( $idg, 'approved', 'processed', null, $eg - 12 * DAY_IN_SECONDS );
$GLOBALS['mails'] = array(); $GLOBALS['queue'] = array();
$P::daily( $eg - 29 * DAY_IN_SECONDS ); $P::daily( $eg - 6 * DAY_IN_SECONDS ); $P::daily( $eg + 10 * DAY_IN_SECONDS );
check( empty( $P::svc( $sh, 'notices' )['sent'] ) && ! array_filter( svcq( 'digitalisimo_hosting_suspend' ), function ( $q ) use ( $sg, $sh ) { return in_array( $q['args'][0], array( $sg, $sh ), true ); } ) && ! mails_to( 'ana@pausa.com' ), 'Con la dirección sin confirmar los avisos se retienen SIN anotarlos como enviados, y nadie se suspende (R2) · ' . json_encode( array( $P::svc( $sh, 'notices' ), array_map( function ( $q ) { return array( $q['hook'], $q['args'] ); }, svcq( 'digitalisimo_hosting_suspend' ) ), array_column( mails_to( 'ana@pausa.com' ), 'subject' ), $sg, $sh, $S::site_moved(), $S::has_live( $sh ), $S::billing( $sh ) ) ) );
$S::store( array( 'confirm_site' => $S::site_ident() ) );
digi_run_queue();
$GLOBALS['queue'] = array();
$P::daily( $eg + 10 * DAY_IN_SECONDS + 3600 );
// (En el calendario de la prueba la revisión corre un año adelante; la gracia del pausado empieza al confirmar, hoy.)
check( ! array_filter( $GLOBALS['queue'], function ( $q ) use ( $sg ) { return 'digitalisimo_hosting_suspend' === $q['hook'] && $sg === $q['args'][0]; } ) && near( (int) $P::svc( $sg, 'expires' ), strtotime( '+1 year', $eg ) ) && preg_grep( '/Paga tu renovación: pausa\.com/', array_column( mails_to( 'ana@pausa.com' ), 'subject' ) ) && $S::hold( false, $sh, time() + DAY_IN_SECONDS ), 'Al confirmar se concilia en el mismo guardado: el cobrado se renueva y no se suspende; el pausado recibe su enlace y su gracia empieza ahora (R2)' );
// Confirmar después de 45 días: la cuota vieja se aplica, no se le pide pagar al cliente.
$sv = buy( 72, 'cuarentaycinco.com' ); $S::activate( $sv, array( 'main' => mp_token() ) );
$ev = time() - 35 * DAY_IN_SECONDS; $P::svc_set( $sv, array( 'expires' => $ev, 'domain_expires' => $ev ) );
update_option( 'home', 'https://mudado-otra-vez.test' );
mp_ap( $S::sub( $sv, 'main' )['id'], 'approved', 'processed', null, $ev - 12 * DAY_IN_SECONDS );
$GLOBALS['mails'] = array();
$S::store( array( 'confirm_site' => $S::site_ident() ) ); digi_run_queue();
check( near( (int) $P::svc( $sv, 'expires' ), strtotime( '+1 year', $ev ) ) && ! preg_grep( '/Paga tu renovación/', array_column( mails_to( 'ana@cuarentaycinco.com' ), 'subject' ) ), 'Confirmada la dirección más de 45 días después, la cuota vieja se aplica y no se pide pagar' );
// Suscripción perdida con la clave vieja tras una mudanza confirmada: se adopta y se aplica (no sólo un correo).
$sl2 = buy( 72, 'perdida2.com' );
$el2 = (int) $P::svc( $sl2, 'expires' );
$oldk = $S::settings()['site_history'][ count( $S::settings()['site_history'] ) - 1 ];
$lostid = '2c938084lostlostlostlostlost0003';
$GLOBALS['mp']['pre'][ $lostid ] = array( 'id' => $lostid, 'collector_id' => 999, 'status' => 'authorized', 'reason' => 'DIGITALÍSIMO Hosting anual y dominio por un año – perdida2.com', 'payer_email' => 'ana@perdida2.com', 'external_reference' => 'dhs-' . $oldk . '-' . $sl2 . '-main', 'auto_recurring' => array( 'frequency' => 12, 'transaction_amount' => 2330.44, 'currency_id' => 'MXN' ), 'next_payment_date' => mp_iso( $el2 - 12 * DAY_IN_SECONDS ) );
$apl = mp_ap( $lostid, 'approved', 'processed', 2330.44, $el2 - 12 * DAY_IN_SECONDS );
mp_webhook( 'subscription_authorized_payment', $apl, SECRET ); digi_run_queue();
check( $lostid === ( $S::sub( $sl2, 'main' )['id'] ?? '' ) && near( (int) $P::svc( $sl2, 'expires' ), strtotime( '+1 year', $el2 ) ), 'Una suscripción perdida con la clave de la dirección anterior se adopta y su cobro se aplica' );
// Baja con una suscripción que nunca se puede cancelar (otro modo, 404): tras 14 días, un último aviso y se deja de insistir.
$sx4 = buy( 72, 'otromodo.com' ); $S::activate( $sx4, array( 'main' => mp_token() ) );
$idx4 = $S::sub( $sx4, 'main' )['id']; $keep = $GLOBALS['mp']['pre'][ $idx4 ]; unset( $GLOBALS['mp']['pre'][ $idx4 ] );
$P::cancel_service( $sx4 ); digi_run_queue();
$P::svc_set( $sx4, array( 'mp_cancel_tries' => array( 'first' => time() - 15 * DAY_IN_SECONDS, 'final' => 0 ), 'mp_cancel_alert' => 0 ) );
$GLOBALS['mails'] = array();
$S::daily();
$P::svc_set( $sx4, array( 'mp_cancel_alert' => 0 ) );
$S::daily();
$fin = array_values( array_filter( mails_to( 'admin@tienda.test' ), function ( $m ) { return false !== strpos( $m['subject'], 'otromodo.com' ); } ) );
$GLOBALS['mp']['pre'][ $idx4 ] = $keep;
check( 1 === count( $fin ) && 0 === strpos( $fin[0]['subject'], '[Tienda] DIGITALÍSIMO Hosting: ÚLTIMO AVISO' ), 'Una baja que nunca se puede cancelar (404 permanente) manda un último aviso y deja de insistir' );

// ── 20. La cuenta del plugin oficial de Mercado Pago (pedido del dueño del 2026-11-30) ──────────────────────────────
// Doble del plugin oficial «Mercado Pago payments for WooCommerce» (8.10.4): sus opciones tal como las guarda.
function setsub( $id, $part, array $v ) { $all = Digitalisimo_Hosting_Subscriptions::subs( $id ); $all[ $part ] = $v + $all[ $part ]; Digitalisimo_Hosting_Provisioning::svc_set( $id, array( 'mp_subs' => $all ) ); }
function subjects( $to ) { return array_column( mails_to( $to ), 'subject' ); }
$home0 = get_option( 'home' );
$own_tok = $GLOBALS['mp']['token'];
update_option( 'active_plugins', array( 'woocommerce/woocommerce.php', 'woocommerce-mercadopago/woocommerce-mercadopago.php' ) );
update_option( '_mp_access_token_test', $own_tok ); update_option( '_mp_public_key_test', 'TEST-pub-oficial' );
update_option( '_mp_access_token_prod', 'APP_USR-1111-prod-oficial-2222' ); update_option( '_mp_public_key_prod', 'APP_USR-pub-prod-oficial' );
update_option( 'checkbox_checkout_test_mode', 'yes' ); update_option( '_site_id_v1', 'MLM' );
$S::store( array( 'test_access_token' => '', 'test_access_token_remove' => 1, 'test_public_key' => '' ) );
check( $S::official() && ! $S::live() && $own_tok === $S::access_token() && 'TEST-pub-oficial' === $S::public_key() && $S::on() && $S::working(), 'Con el plugin oficial activo y con credenciales, Hosting usa su cuenta y su modo (prueba)' );
ob_start(); $S::settings_section(); $html = ob_get_clean();
check( false !== strpos( $html, 'Usando la cuenta del plugin de Mercado Pago (prueba · México)' ) && false !== strpos( $html, 'hosting_mp[enabled]' ) && false === strpos( $html, 'hosting_mp[test_access_token]' ) && false === strpos( $html, 'hosting_mp[live_access_token]' ) && false === strpos( $html, 'hosting_mp[test_public_key]' ) && false === strpos( $html, 'hosting_mp[mode]' ) && false === strpos( $html, $own_tok ) && false === strpos( $html, 'TEST-pub-oficial' ) && false === strpos( $html, 'APP_USR-1111' ), 'Los ajustes sólo dicen «Usando la cuenta del plugin de Mercado Pago (prueba)» y el interruptor: ni campos de claves ni las claves' );
update_option( '_mp_access_token_test', 'TEST-otro-token' );
$changed = 'TEST-otro-token' === $S::access_token();
update_option( '_mp_access_token_test', $own_tok );
check( $changed && false === strpos( json_encode( get_option( $S::OPTION ) ), $own_tok ) && false === strpos( json_encode( get_option( $S::OPTION ) ), 'TEST-pub-oficial' ), 'Las credenciales del plugin se leen en cada uso y nunca se copian a la opción propia' );
update_option( 'checkbox_checkout_test_mode', 'no' );
ob_start(); $S::settings_section(); $html = ob_get_clean();
$prod = $S::live() && 'APP_USR-1111-prod-oficial-2222' === $S::access_token() && 'APP_USR-pub-prod-oficial' === $S::public_key() && false !== strpos( $html, '(producción · México)' );
update_option( 'checkbox_checkout_test_mode', '' ); $v6 = ! $S::live();
delete_option( 'checkbox_checkout_test_mode' ); $missing = ! $S::live();
update_option( 'checkbox_checkout_test_mode', 'yes' );
check( $prod && $v6 && $missing, 'Respeta el modo del plugin: «no» es producción con sus credenciales de producción; «yes», vacío (6.x) o sin la opción, prueba' );
$so = buy( 72, 'oficial.com' );
$n0 = count( $GLOBALS['mp']['calls'] );
$ro = $S::activate( $so, array( 'main' => mp_token() ) );
$calls = array_slice( $GLOBALS['mp']['calls'], $n0 );
check( $ro['ok'] && $calls && ! array_filter( $calls, function ( $c ) { return ! $c['auth_ok'] || $c['in_url']; } ), 'El alta va a Mercado Pago con el access token del plugin oficial (sólo en la cabecera)' );
update_option( 'active_plugins', array( 'woocommerce/woocommerce.php' ) );
$off = ! $S::official() && '' === $S::access_token() && ! $S::working();
ob_start(); $S::settings_section(); $html = ob_get_clean();
check( $off && false !== strpos( $html, 'hosting_mp[test_access_token]' ) && false !== strpos( $html, 'Mercado Pago payments for WooCommerce' ), 'Con el plugin desactivado (sus opciones siguen ahí) no se usan: vuelven los campos propios como respaldo' );
$S::store( array( 'test_access_token' => $own_tok, 'test_public_key' => 'TEST-pub-abc' ) );
check( $own_tok === $S::access_token() && 'TEST-pub-abc' === $S::public_key(), 'Sin el plugin, las claves propias siguen funcionando como antes' );
update_option( 'active_plugins', array( 'woocommerce-mercadopago/woocommerce-mercadopago.php' ) );
update_option( '_mp_access_token_test', '' );
$fallback = ! $S::official() && $own_tok === $S::access_token() && 'TEST-pub-abc' === $S::public_key();
update_option( '_mp_access_token_test', $own_tok );
check( $fallback && $S::official() && 'TEST-pub-oficial' === $S::public_key(), 'El plugin activo sin credenciales de su modo: las propias; con ellas, mandan las del plugin' );
update_option( 'active_plugins', array() ); $GLOBALS['multisite'] = true; $GLOBALS['site_options']['active_sitewide_plugins'] = array( 'woocommerce-mercadopago/woocommerce-mercadopago.php' => time() );
$net = $S::official();
$GLOBALS['multisite'] = false; unset( $GLOBALS['site_options']['active_sitewide_plugins'] );
update_option( 'active_plugins', array( 'woocommerce/woocommerce.php', 'woocommerce-mercadopago/woocommerce-mercadopago.php' ) );
check( $net && $S::official(), 'También con el plugin activado para toda la red' );
update_option( '_site_id_v1', 'MLA' );
ob_start(); $S::settings_section(); $html = ob_get_clean();
update_option( '_site_id_v1', 'MLM' );
check( false !== strpos( $html, 'Argentina (ARS)' ) && false !== strpos( $html, 'la tienda cobra en MXN' ), 'Si la cuenta del plugin es de otro país (otra moneda), los ajustes lo dicen' );
$S::store( array( 'webhook_secret' => '', 'webhook_secret_remove' => 1 ) );
$_GET = array( 'page' => 'digitalisimo-hosting' ); ob_start(); $S::admin_notice(); $notice = ob_get_clean(); $_GET = array();
check( '' === $S::webhook_secret() && false === strpos( $notice, 'clave secreta' ), 'Sin la clave secreta del webhook no hay aviso: es opcional' );
// Una copia con la cuenta del plugin: no hay token propio que quitar; se marca «Esta instalación es una copia».
update_option( 'home', 'https://copia-oficial.test' );
$mv = $S::site_moved() && '' !== $S::access_token();
ob_start(); $S::settings_section(); $html = ob_get_clean();
$S::store( array( 'copy_here' => 1 ) );
$cp = $S::copy_here() && '' === $S::access_token() && ! $S::working() && $S::retained( $so ) && 'held' === $S::pre_send( null, null, $so, '7', 'hosting', 0 ) && $S::hold( false, $so, time() + 400 * DAY_IN_SECONDS );
$GLOBALS['mails'] = array(); delete_option( 'digitalisimo_hosting_mp_move_alert' ); $S::daily();
check( $mv && false !== strpos( $html, 'Esta instalación es una copia' ) && $cp && ! preg_grep( '/cambio de dirección/', subjects( 'admin@tienda.test' ) ), 'Una copia con la cuenta del plugin se marca «Esta instalación es una copia»: deja de tocar Mercado Pago y de avisar, y sigue reteniendo enlaces de pago y suspensiones (revisión final 5, 2)' );
update_option( 'home', $home0 );
check( ! $S::copy_here() && $S::working(), 'La marca de copia es de esa dirección: en la dirección real todo sigue' );

// ── 21. Sin webhook: la revisión de cada hora cerca de la fecha de cobro ─────────────────────────────────────────────
check( ! empty( $GLOBALS['cron'][ $S::HOOK_HOURLY ] ), 'Se programa la revisión de cada hora' );
$sw = buy( 72, 'sinwebhook.com' ); $S::activate( $sw, array( 'main' => mp_token() ) );
$ew = time() + 12 * DAY_IN_SECONDS - 2 * HOUR_IN_SECONDS; $P::svc_set( $sw, array( 'expires' => $ew, 'domain_expires' => $ew ) ); setsub( $sw, 'main', array( 'first_due' => $ew ) );
$idw = $S::sub( $sw, 'main' )['id'];
$sfar = buy( 71, 'lejos.com' ); $S::activate( $sfar, array( 'main' => mp_token() ) ); $idfar = $S::sub( $sfar, 'main' )['id'];
$apw = mp_ap( $idw, 'approved', 'processed', null, $ew - 12 * DAY_IN_SECONDS );
$GLOBALS['mails'] = array(); $n0 = count( $GLOBALS['mp']['calls'] );
$S::hourly(); digi_run_queue();
$far_calls = array_filter( array_slice( $GLOBALS['mp']['calls'], $n0 ), function ( $c ) use ( $idfar ) { return false !== strpos( $c['path'], $idfar ); } );
check( near( (int) $P::svc( $sw, 'expires' ), strtotime( '+1 year', $ew ) ) && ! $far_calls && ! preg_grep( '/encontrado por la conciliación/', subjects( 'admin@tienda.test' ) ), 'Sin webhook ni clave secreta, la revisión de cada hora aplica el cobro cerca de su fecha, no consulta los servicios lejos de la suya y no reclama el webhook' );
$S::store( array( 'webhook_secret' => SECRET ) );
$GLOBALS['queue'] = array();
$rw = mp_webhook( 'subscription_preapproval', $idw, SECRET );
check( 200 === $rw->status && svcq( $S::HOOK_EVENT ), 'Con clave secreta, el webhook sigue como mejora opcional' );
$n0 = count( $GLOBALS['mp']['calls'] ); $S::hourly();
check( ! array_filter( array_slice( $GLOBALS['mp']['calls'], $n0 ), function ( $c ) use ( $idx4 ) { return false !== strpos( $c['path'], $idx4 ); } ), 'Una baja que ya recibió el último aviso (no se pudo cancelar en 14 días) no se consulta cada hora' );
digi_run_queue();
ob_start(); $S::settings_section(); $html = ob_get_clean();
check( false !== strpos( $html, 'Opcional: avisos inmediatos (webhook)' ) && false !== strpos( $html, 'cada hora' ) && false === strpos( $html, 'Sin ella los avisos se rechazan' ), 'Los ajustes dicen que el webhook es opcional y que la revisión es cada hora' );

// ── 22. Ronda 4 de la revisión crítica: copias confirmadas, Mercado Pago caído al confirmar, cuotas acumuladas ──────
// N1: una copia confirmada (B) recibe la cuota de una suscripción NUEVA del sitio original (A): mismo id de servicio.
$KA = $S::settings()['site_history'][ count( $S::settings()['site_history'] ) - 1 ];
$d1 = buy( 72, 'beto-de-b.com' ); $ed1 = (int) $P::svc( $d1, 'expires' );
$carla = '2c938084carlacarlacarlacarla0001';
$GLOBALS['mp']['pre'][ $carla ] = array( 'id' => $carla, 'collector_id' => 999, 'status' => 'authorized', 'reason' => 'DIGITALÍSIMO Hosting anual y dominio por un año – carla.com', 'payer_email' => 'carla@carla.com', 'external_reference' => 'dhs-' . $KA . '-' . $d1 . '-main', 'auto_recurring' => array( 'frequency' => 12, 'transaction_amount' => 2330.44, 'currency_id' => 'MXN' ), 'next_payment_date' => mp_iso( $ed1 - 12 * DAY_IN_SECONDS ) );
$apc = mp_ap( $carla, 'approved', 'processed', 2330.44, $ed1 - 12 * DAY_IN_SECONDS );
$GLOBALS['mails'] = array(); $GLOBALS['mp']['refunds'] = array();
$S::process_ap_id( $apc ); digi_run_queue();
check( ! $S::sub( $d1, 'main' ) && 'manual' === $S::billing( $d1 ) && $ed1 === (int) $P::svc( $d1, 'expires' ) && ! $GLOBALS['mp']['refunds'] && 'authorized' === $GLOBALS['mp']['pre'][ $carla ]['status'] && preg_grep( '/dirección anterior que no coincide/', subjects( 'admin@tienda.test' ) ), 'N1: la cuota de otra instalación con una clave del historial no se adopta sobre el servicio de otro cliente (sólo se avisa)' );
$d2 = buy( 72, 'dora-de-b.com' ); $S::activate( $d2, array( 'main' => mp_token() ) ); $ed2 = (int) $P::svc( $d2, 'expires' ); $own2 = $S::sub( $d2, 'main' )['id'];
$carla2 = '2c938084carlacarlacarlacarla0002';
$GLOBALS['mp']['pre'][ $carla2 ] = array( 'id' => $carla2, 'collector_id' => 999, 'status' => 'authorized', 'reason' => 'DIGITALÍSIMO Hosting anual y dominio por un año – carla2.com', 'payer_email' => 'carla@carla2.com', 'external_reference' => 'dhs-' . $KA . '-' . $d2 . '-main', 'auto_recurring' => array( 'frequency' => 12, 'transaction_amount' => 2330.44, 'currency_id' => 'MXN' ), 'next_payment_date' => mp_iso( $ed2 - 12 * DAY_IN_SECONDS ) );
$apc2 = mp_ap( $carla2, 'approved', 'processed', 2330.44, $ed2 - 12 * DAY_IN_SECONDS );
$S::process_ap_id( $apc2 ); digi_run_queue();
check( 'authorized' === $GLOBALS['mp']['pre'][ $carla2 ]['status'] && ! $GLOBALS['mp']['refunds'] && $own2 === $S::sub( $d2, 'main' )['id'], 'N1: ni cancela ni reembolsa la suscripción de la clienta de la otra instalación' );
$d3 = buy( 72, 'legit-perdida.com' ); $ed3 = (int) $P::svc( $d3, 'expires' );
$lost3 = '2c938084lostlostlostlostlost0009';
$GLOBALS['mp']['pre'][ $lost3 ] = array( 'id' => $lost3, 'collector_id' => 999, 'status' => 'authorized', 'reason' => 'DIGITALÍSIMO Hosting anual y dominio por un año – legit-perdida.com', 'external_reference' => 'dhs-' . $KA . '-' . $d3 . '-main', 'auto_recurring' => array( 'frequency' => 12, 'transaction_amount' => 2330.44, 'currency_id' => 'MXN' ), 'next_payment_date' => mp_iso( $ed3 - 12 * DAY_IN_SECONDS ) );
$apl3 = mp_ap( $lost3, 'approved', 'processed', 2330.44, $ed3 - 12 * DAY_IN_SECONDS );
$GLOBALS['mp']['pay'][ (string) $GLOBALS['mp']['ap'][ $apl3 ]['payment']['id'] ]['payer']['email'] = 'ANA@legit-perdida.com';
$S::process_ap_id( $apl3 ); digi_run_queue();
$d4 = buy( 72, 'correo-otro.com' ); $ed4 = (int) $P::svc( $d4, 'expires' );
$lost4 = '2c938084lostlostlostlostlost0010';
$GLOBALS['mp']['pre'][ $lost4 ] = array( 'id' => $lost4, 'collector_id' => 999, 'status' => 'authorized', 'reason' => 'DIGITALÍSIMO Hosting anual y dominio por un año – correo-otro.com', 'payer_email' => 'otra@persona.com', 'external_reference' => 'dhs-' . $KA . '-' . $d4 . '-main', 'auto_recurring' => array( 'frequency' => 12, 'transaction_amount' => 2330.44, 'currency_id' => 'MXN' ), 'next_payment_date' => mp_iso( $ed4 - 12 * DAY_IN_SECONDS ) );
$S::process_ap_id( mp_ap( $lost4, 'approved', 'processed', 2330.44, $ed4 - 12 * DAY_IN_SECONDS ) ); digi_run_queue();
check( $lost3 === ( $S::sub( $d3, 'main' )['id'] ?? '' ) && near( (int) $P::svc( $d3, 'expires' ), strtotime( '+1 year', $ed3 ) ) && ! $S::sub( $d4, 'main' ) && $ed4 === (int) $P::svc( $d4, 'expires' ), 'N1: con clave del historial se adopta sólo si el dominio y el correo coinciden (el correo del pago si la suscripción no lo trae)' );
// N1 de fondo: al confirmar se reescribe external_reference; la instalación anterior deja de aplicar y no molesta al cliente.
$so1 = buy( 72, 'dueno.com' ); $S::activate( $so1, array( 'main' => mp_token() ) );
$ido1 = $S::sub( $so1, 'main' )['id']; $eo1 = (int) $P::svc( $so1, 'expires' );
$home_a = get_option( 'home' ); $opt_a = get_option( $S::OPTION ); $sub_a = $S::subs( $so1 ); $ref_a = $sub_a['main']['ref'];
update_option( 'home', 'https://nueva-casa.test' );
$S::store( array( 'confirm_site' => $S::site_ident() ) ); digi_run_queue();
$ref_b = $S::ref( $so1, 'main' );
check( $ref_b !== $ref_a && $ref_b === $GLOBALS['mp']['pre'][ $ido1 ]['external_reference'] && $ref_b === $S::sub( $so1, 'main' )['ref'] && in_array( $ref_a, (array) ( $S::sub( $so1, 'main' )['old_refs'] ?? array() ), true ), 'N1: al confirmar, cada suscripción viva toma en Mercado Pago la referencia de la dirección nueva' );
$opt_b = get_option( $S::OPTION ); $sub_b = $S::subs( $so1 );
update_option( 'home', $home_a ); update_option( $S::OPTION, $opt_a, false ); $P::svc_set( $so1, array( 'mp_subs' => $sub_a ) );
$apo = mp_ap( $ido1, 'approved', 'processed', null, $eo1 - 12 * DAY_IN_SECONDS );
$GLOBALS['mails'] = array(); $GLOBALS['queue'] = array();
$S::reconcile( $so1, $eo1 + 12 * DAY_IN_SECONDS ); digi_run_queue();
$P::daily( $eo1 + 20 * DAY_IN_SECONDS );
check( 'moved' === $S::sub( $so1, 'main' )['status'] && $eo1 === (int) $P::svc( $so1, 'expires' ) && ! mails_to( 'ana@dueno.com' ) && ! array_filter( svcq( 'digitalisimo_hosting_suspend' ), function ( $q ) use ( $so1 ) { return $so1 === $q['args'][0]; } ) && preg_grep( '/otra instalación tomó/', subjects( 'admin@tienda.test' ) ), 'N1: la instalación anterior ve que otra tomó la suscripción: no aplica, no pide pagar, no suspende y avisa URGENTE' );
$S::reclaim( $so1 );
check( 'authorized' === $S::sub( $so1, 'main' )['status'] && $ref_a === $GLOBALS['mp']['pre'][ $ido1 ]['external_reference'], 'N1: si la instalación anterior es la real, «Sincronizar» recupera la suscripción' );
update_option( 'home', 'https://nueva-casa.test' ); update_option( $S::OPTION, $opt_b, false ); $P::svc_set( $so1, array( 'mp_subs' => $sub_b ) );
$GLOBALS['queue'] = array();
$S::process_ap_id( $apo ); digi_run_queue();
check( near( (int) $P::svc( $so1, 'expires' ), strtotime( '+1 year', $eo1 ) ), 'N1: en la instalación que confirmó, esa cuota se aplica' );
$S::sync_by_id( $ido1 );
check( 'moved' === $S::sub( $so1, 'main' )['status'], 'Una copia confirmada por error se entera de que el sitio real recuperó la suscripción, aunque su clave esté en su historial (revisión final 5)' );
// Una suscripción de 1.0.41 (sin «ref», con la clave de entonces): tras tomarla al confirmar, sus cuotas viejas siguen valiendo.
$sv1 = buy( 72, 'de-1041.com' ); $S::activate( $sv1, array( 'main' => mp_token() ) );
$idv1 = $S::sub( $sv1, 'main' )['id']; $ev1 = (int) $P::svc( $sv1, 'expires' );
$lk = $S::legacy_key();
$o = get_option( $S::OPTION ); $o['site'] = $lk; update_option( $S::OPTION, $o, false ); $S::site_moved();
$sv = $S::sub( $sv1, 'main' ); unset( $sv['ref'] ); $all = $S::subs( $sv1 ); $all['main'] = $sv; $P::svc_set( $sv1, array( 'mp_subs' => $all ) );
$GLOBALS['mp']['pre'][ $idv1 ]['external_reference'] = 'dhs-' . $lk . '-' . $sv1 . '-main';
update_option( 'home', 'https://casa-1041.test' );
$apv1 = mp_ap( $idv1, 'approved', 'processed', null, $ev1 - 12 * DAY_IN_SECONDS );
$S::store( array( 'confirm_site' => $S::site_ident() ) ); digi_run_queue();
check( near( (int) $P::svc( $sv1, 'expires' ), strtotime( '+1 year', $ev1 ) ) && $S::ref( $sv1, 'main' ) === $GLOBALS['mp']['pre'][ $idv1 ]['external_reference'], 'Una suscripción de 1.0.41 sin «ref» se toma al confirmar y su cuota con la referencia de entonces se aplica · ' . json_encode( array( $S::sub( $sv1, 'main' ), array_slice( (array) $P::svc( $sv1, 'log' ), -3 ) ), JSON_UNESCAPED_UNICODE ) );
// N2: confirmar con Mercado Pago caído: nada dentro del guardado; ni «Paga tu renovación» ni suspensión al ya cobrado.
$sb = buy( 72, 'caida.com' ); $S::activate( $sb, array( 'main' => mp_token() ) );
$eb = time() + 12 * HOUR_IN_SECONDS; $P::svc_set( $sb, array( 'expires' => $eb, 'domain_expires' => $eb ) ); setsub( $sb, 'main', array( 'first_due' => $eb ) );
$idb = $S::sub( $sb, 'main' )['id'];
update_option( 'home', 'https://mudado-n2.test' );
$apb = mp_ap( $idb, 'approved', 'processed', null, $eb - 12 * DAY_IN_SECONDS );
$GLOBALS['queue'] = array(); $P::daily( time() );
$GLOBALS['mails'] = array(); $GLOBALS['mp']['timeout'] = 9999; $n0 = count( $GLOBALS['mp']['calls'] );
$S::store( array( 'confirm_site' => $S::site_ident() ) );
$during = count( $GLOBALS['mp']['calls'] ) - $n0;
digi_run_queue( false );
$GLOBALS['queue'] = array(); $P::daily( time() + 9 * DAY_IN_SECONDS );
$sus_b = array_filter( svcq( 'digitalisimo_hosting_suspend' ), function ( $q ) use ( $sb ) { return $sb === $q['args'][0]; } );
$GLOBALS['mp']['timeout'] = 0;
check( 0 === $during && ! preg_grep( '/Paga tu renovación/', subjects( 'ana@caida.com' ) ) && ! $S::fallback_of( $sb, 'main' ) && $S::confirming( $sb ) && ! $sus_b && $S::hold( false, $sb, time() + 9 * DAY_IN_SECONDS ), 'N2: confirmar no llama a Mercado Pago dentro del guardado; caído, no cae a manual, no pide pagar al ya cobrado ni lo suspende' );
$GLOBALS['mp']['refunds'] = array();
$GLOBALS['queue'] = array();
$c0 = (array) $P::svc( $sb, 'mp_confirm' ); $c0['next'] = time() - 60; $P::svc_set( $sb, array( 'mp_confirm' => $c0 ) );
$S::hourly(); digi_run_queue();
check( ! $S::confirming( $sb ) && near( (int) $P::svc( $sb, 'expires' ), strtotime( '+1 year', $eb ) ) && ! $GLOBALS['mp']['refunds'] && ! preg_grep( '/Paga tu renovación/', subjects( 'ana@caida.com' ) ), 'N2: cuando Mercado Pago vuelve, la conciliación pendiente (también desde la revisión de cada hora) aplica el cobro sin reembolso ni enlace' );
$o = get_option( $S::OPTION ); $o['confirm_pending'] = time(); update_option( $S::OPTION, $o, false );
$GLOBALS['queue'] = array(); $S::hourly();
check( empty( $S::settings()['confirm_pending'] ), 'N2: si el guardado se cortó tras confirmar, la revisión de cada hora retoma la conciliación' );
digi_run_queue();
// N3: dos cuotas mensuales acumuladas (un apagón): la revisión de Hosting corre antes de conciliar la segunda.
$c = buy( 71, 'dosmeses2.com' ); $S::activate( $c, array( 'main' => mp_token() ) );
$e0 = time() - 38 * DAY_IN_SECONDS; $P::svc_set( $c, array( 'expires' => $e0 ) ); setsub( $c, 'main', array( 'first_due' => $e0 ) );
$e1 = $P::add_months( $e0, 1, $P::billing_day( $c ) );
$idc = $S::sub( $c, 'main' )['id'];
$ap1 = mp_ap( $idc, 'approved', 'processed', null, $e0 - 3 * DAY_IN_SECONDS );
$ap2 = mp_ap( $idc, 'approved', 'processed', null, $e1 - 3 * DAY_IN_SECONDS );
$GLOBALS['queue'] = array(); $GLOBALS['mp']['refunds'] = array();
$S::reconcile( $c );
$later = $S::later_hold( $c );
$sync = null;
while ( $GLOBALS['queue'] ) { $a = array_shift( $GLOBALS['queue'] ); if ( $S::HOOK_SYNC === $a['hook'] ) { $sync = $a; continue; } do_action( $a['hook'], ...$a['args'] ); }
$P::daily( time() );
$sus_c = array_filter( svcq( 'digitalisimo_hosting_suspend' ), function ( $q ) use ( $c ) { return $c === $q['args'][0]; } );
$hold_c = $S::hold( false, $c, time() );
$GLOBALS['queue'] = array();
if ( $sync ) do_action( $sync['hook'], ...$sync['args'] );
digi_run_queue();
check( $later && $sync && ! $sus_c && $hold_c && 'active' === $P::svc( $c, 'status' ) && (int) $P::svc( $c, 'expires' ) >= $P::add_months( $e1, 1, $P::billing_day( $c ) ) - DAY_IN_SECONDS && ! $GLOBALS['mp']['refunds'] && ! $S::later_hold( $c ), 'N3: con dos cuotas acumuladas no se suspende mientras la segunda espera, y al terminar la renovación anterior se concilia sola · ' . json_encode( array( $later, (bool) $sync, count( $sus_c ), $hold_c, $P::svc( $c, 'status' ), gmdate( 'Y-m-d', $e0 ), gmdate( 'Y-m-d', $e1 ), gmdate( 'Y-m-d', (int) $P::svc( $c, 'expires' ) ), $GLOBALS['mp']['refunds'], $S::later_hold( $c ), array_slice( (array) $P::svc( $c, 'log' ), -6 ) ), JSON_UNESCAPED_UNICODE ) );
// N4: en una copia sin confirmar, «Pagar con enlace» pide una segunda confirmación antes de tocar la suscripción real.
$e4 = buy( 72, 'copia-cancel.com' ); $S::activate( $e4, array( 'main' => mp_token() ) ); $ide4 = $S::sub( $e4, 'main' )['id'];
$home_n = get_option( 'home' );
update_option( 'home', $home_n . '/staging' );
$GLOBALS['mails'] = array(); $GLOBALS['user_id'] = 7;
$r1 = $S::account_action( new Digi_Test_REST_Request( array( 'service' => $e4, 'op' => 'cancel' ) ) );
$st1 = $GLOBALS['mp']['pre'][ $ide4 ]['status']; $m1 = subjects( 'ana@copia-cancel.com' );
ob_start(); $S::account_page(); $page = ob_get_clean();
ob_start(); $S::settings_section(); $html = ob_get_clean();
$_GET = array( 'page' => 'digitalisimo-hosting' ); ob_start(); $S::admin_notice(); $notice = ob_get_clean(); $_GET = array();
$r2 = $S::account_action( new Digi_Test_REST_Request( array( 'service' => $e4, 'op' => 'cancel', 'confirm_moved' => 1 ) ) );
check( 409 === $r1->status && false !== strpos( $r1->data['message'], 'copia de prueba' ) && 'authorized' === $st1 && ! $m1 && false !== strpos( $page, 'en revisión' ) && false !== strpos( $notice, 'segunda confirmación' ) && 200 === $r2->status && 'canceled' === $GLOBALS['mp']['pre'][ $ide4 ]['status'], 'N4: en una copia sin confirmar, cancelar desde Mi cuenta exige una segunda confirmación explícita (y el escritorio lo dice)' );
check( false !== strpos( $html, 'instalación anterior' ) && false !== strpos( $html, 'Esta instalación es una copia' ), 'La confirmación de la dirección dice qué hacer con la instalación anterior (sospechado)' );
update_option( 'home', $home_n );
// N5: una cuota de un servicio dado de baja se reembolsa aunque haya una renovación automática cobrada sin aplicar.
$f = buy( 72, 'baja-later.com' ); $S::activate( $f, array( 'main' => mp_token() ) );
$idf = $S::sub( $f, 'main' )['id']; $ef = (int) $P::svc( $f, 'expires' );
$apf1 = mp_ap( $idf, 'approved', 'processed', null, $ef - 12 * DAY_IN_SECONDS );
$GLOBALS['queue'] = array();
$S::process_ap_id( $apf1 );
$GLOBALS['mp']['timeout'] = 9999; $P::cancel_service( $f ); digi_run_queue(); $GLOBALS['mp']['timeout'] = 0;
$apf2 = mp_ap( $idf, 'approved', 'processed', null, $P::add_months( $ef, 12 ) - 12 * DAY_IN_SECONDS );
$GLOBALS['mp']['refunds'] = array();
$k5 = $S::process_ap_id( $apf2 );
check( 'ok' === $k5 && in_array( (string) $GLOBALS['mp']['ap'][ $apf2 ]['payment']['id'], $GLOBALS['mp']['refunds'], true ), 'N5: la cuota de un servicio dado de baja se reembolsa aunque una renovación cobrada siga sin aplicar' );
// Sospechado: pago manual registrado durante la retención: el cobro de Mercado Pago de ese periodo no se reembolsa solo.
$mh = buy( 72, 'manual-retenido.com' ); $S::activate( $mh, array( 'main' => mp_token() ) );
$idmh = $S::sub( $mh, 'main' )['id']; $emh = (int) $P::svc( $mh, 'expires' );
update_option( 'home', 'https://casa-b.test' );
$apmh = mp_ap( $idmh, 'approved', 'processed', null, $emh - 12 * DAY_IN_SECONDS );
$_POST = array();
$resm = $P::manual_payment( $mh, array( 'months' => 12, 'method' => 'transfer', 'key' => 'km-retenido' ) );
$GLOBALS['mails'] = array(); $GLOBALS['mp']['refunds'] = array();
$S::store( array( 'confirm_site' => $S::site_ident() ) ); digi_run_queue();
check( ! is_wp_error( $resm ) && ! in_array( (string) $GLOBALS['mp']['ap'][ $apmh ]['payment']['id'], $GLOBALS['mp']['refunds'], true ) && preg_grep( '/revisa un cobro automático y un pago manual: manual-retenido\.com/', subjects( 'admin@tienda.test' ) ) && near( (int) $P::svc( $mh, 'expires' ), strtotime( '+1 year', $emh ) ), 'Un pago manual registrado durante la retención no hace reembolsar el cobro de Mercado Pago de ese periodo: se avisa al dueño (sospechado) · ' . json_encode( array( is_wp_error( $resm ) ? $resm->get_error_message() : 'ok', $GLOBALS['mp']['refunds'], (string) $GLOBALS['mp']['ap'][ $apmh ]['payment']['id'], subjects( 'admin@tienda.test' ), gmdate( 'Y-m-d', $emh ), gmdate( 'Y-m-d', (int) $P::svc( $mh, 'expires' ) ), $P::svc( $mh, 'mp_manual_held' ), array_slice( (array) $P::svc( $mh, 'log' ), -5 ), $S::sub( $mh, 'main' ), $GLOBALS['mp']['ap'][ $apmh ]['external_reference'], $GLOBALS['mp']['pre'][ $idmh ]['external_reference'], $S::known_keys(), $S::site_ident() ), JSON_UNESCAPED_UNICODE ) );
// Sospechado: baja con la dirección sin confirmar: al confirmar, lo cobrado se reembolsa y la suscripción se cancela.
$kb = buy( 72, 'baja-sin-confirmar.com' ); $S::activate( $kb, array( 'main' => mp_token() ) );
$idkb = $S::sub( $kb, 'main' )['id']; $ekb = (int) $P::svc( $kb, 'expires' );
update_option( 'home', 'https://casa-c.test' );
$P::cancel_service( $kb ); digi_run_queue();
$untouched = 'authorized' === $GLOBALS['mp']['pre'][ $idkb ]['status'];
$apkb = mp_ap( $idkb, 'approved', 'processed', null, $ekb - 12 * DAY_IN_SECONDS );
$GLOBALS['mp']['refunds'] = array();
$S::store( array( 'confirm_site' => $S::site_ident() ) ); digi_run_queue();
check( $untouched && in_array( (string) $GLOBALS['mp']['ap'][ $apkb ]['payment']['id'], $GLOBALS['mp']['refunds'], true ) && 'canceled' === $GLOBALS['mp']['pre'][ $idkb ]['status'], 'Una baja con la dirección sin confirmar: al confirmar, lo cobrado se reembolsa y la suscripción se cancela (sospechado)' );
// Y sin webhook, la baja cuya cancelación falló se concilia también cada hora: lo cobrado después se reembolsa.
$kc = buy( 72, 'baja-sin-webhook.com' ); $S::activate( $kc, array( 'main' => mp_token() ) );
$idkc = $S::sub( $kc, 'main' )['id']; $ekc = (int) $P::svc( $kc, 'expires' );
$GLOBALS['mp']['timeout'] = 9999; $P::cancel_service( $kc ); digi_run_queue(); $GLOBALS['mp']['timeout'] = 0;
$apkc = mp_ap( $idkc, 'approved', 'processed', null, $ekc - 12 * DAY_IN_SECONDS );
$GLOBALS['mp']['refunds'] = array();
$S::hourly();
check( in_array( (string) $GLOBALS['mp']['ap'][ $apkc ]['payment']['id'], $GLOBALS['mp']['refunds'], true ) && 'canceled' === $GLOBALS['mp']['pre'][ $idkc ]['status'], 'Sin webhook, una baja cuya cancelación falló se concilia cada hora: lo cobrado se reembolsa y se vuelve a cancelar' );

// ── 23. Revisión final 5: sin credenciales, casilla de copia, cobro que no cuadra, modo prueba, tope y sospechados ─────
$home5 = get_option( 'home' );
$S::store( array( 'test_access_token' => '', 'test_access_token_remove' => 1 ) ); // sólo la cuenta del plugin oficial
check( $S::official() && $S::working(), 'Se trabaja sólo con la cuenta del plugin oficial' );
// 1: el plugin oficial se desactiva con una suscripción viva que Mercado Pago sí cobra.
$a5 = buy( 72, 'desactivado.com' ); $S::activate( $a5, array( 'main' => mp_token() ) );
// (Antes de su fecha de cobro: pasada ésta, la regla del dueño de la ronda 7 le ofrece el enlace; ver la sección 25.)
$ea5 = time() + 20 * DAY_IN_SECONDS; $P::svc_set( $a5, array( 'expires' => $ea5, 'domain_expires' => $ea5 ) ); setsub( $a5, 'main', array( 'first_due' => $ea5 ) );
$ida5 = $S::sub( $a5, 'main' )['id'];
update_option( 'active_plugins', array( 'woocommerce/woocommerce.php' ) );
$apa5 = mp_ap( $ida5, 'approved', 'processed', null, $ea5 - 12 * DAY_IN_SECONDS );
$GLOBALS['mails'] = array(); $GLOBALS['queue'] = array(); delete_option( 'digitalisimo_hosting_mp_token_alert' );
$S::hourly(); $S::daily(); $P::daily( time() );
$pre5 = $S::pre_send( null, null, $a5, '30', 'hosting', 0 );
$GLOBALS['queue'] = array(); $P::daily( $ea5 + 8 * DAY_IN_SECONDS ); $S::daily();
$sus5 = array_filter( svcq( 'digitalisimo_hosting_suspend' ), function ( $q ) use ( $a5 ) { return $a5 === $q['args'][0]; } );
$urg = array_values( array_filter( mails_to( 'admin@tienda.test' ), function ( $m ) { return false !== strpos( $m['subject'], 'sin credenciales de Mercado Pago' ); } ) );
check( '' === $S::access_token() && 'held' === $pre5 && ! mails_to( 'ana@desactivado.com' ) && ! $sus5 && $S::hold( false, $a5, $ea5 + 8 * DAY_IN_SECONDS ) && 1 === count( $urg ) && false !== strpos( $urg[0]['subject'], 'URGENTE' ) && false !== strpos( $urg[0]['body'], 'el plugin de Mercado Pago se desactivó' ), '1: sin token y con suscripciones vivas se retiene como con la dirección sin confirmar (ni enlace de pago ni suspensión) y el dueño recibe un correo URGENTE diario con la causa · ' . json_encode( array( $S::access_token(), $pre5, subjects( 'ana@desactivado.com' ), count( $sus5 ), $S::hold( false, $a5, $ea5 + 8 * DAY_IN_SECONDS ), count( $urg ), $urg ? substr( $urg[0]['body'], 0, 200 ) : '' ), JSON_UNESCAPED_UNICODE ) );
update_option( 'active_plugins', array( 'woocommerce/woocommerce.php', 'woocommerce-mercadopago/woocommerce-mercadopago.php' ) );
$S::hourly(); digi_run_queue();
check( near( (int) $P::svc( $a5, 'expires' ), strtotime( '+1 year', $ea5 ) ), '1: al volver las credenciales, el cobro retenido se aplica solo' );
// 2: la casilla de copia sólo con la dirección cambiada; marcada, sigue reteniendo y lo dice el escritorio.
$S::store( array( 'copy_here' => 1 ) );
$nocopy = ! $S::copy_here() && '' !== $S::access_token() && $S::working();
update_option( 'home', 'https://copia5.test' );
$S::store( array( 'copy_here' => 1 ) );
$GLOBALS['mails'] = array(); $GLOBALS['queue'] = array(); delete_option( 'digitalisimo_hosting_mp_token_alert' ); delete_option( 'digitalisimo_hosting_mp_move_alert' );
$S::daily(); $S::hourly(); $P::daily( time() + 400 * DAY_IN_SECONDS );
$_GET = array( 'page' => 'digitalisimo-hosting' ); ob_start(); $S::admin_notice(); $notice5 = ob_get_clean(); $_GET = array();
$sus5 = array_filter( svcq( 'digitalisimo_hosting_suspend' ), function ( $q ) use ( $a5 ) { return $a5 === $q['args'][0]; } );
check( $nocopy && $S::copy_here() && 'held' === $S::pre_send( null, null, $a5, '7', 'hosting', 0 ) && ! $sus5 && ! preg_grep( '/URGENTE/', subjects( 'admin@tienda.test' ) ) && false !== strpos( $notice5, 'marcada como copia' ), '2: la casilla sólo vale con la dirección cambiada; marcada, se retienen avisos y suspensiones, sin correos, y el escritorio la nombra' );
$S::store( array( 'copy_here' => 0 ) ); update_option( 'home', $home5 );
// 3: un cobro aprobado que no cuadra (el plugin pasó a producción; la suscripción nació en prueba) no cae a manual.
$b5 = buy( 72, 'modo.com' ); $S::activate( $b5, array( 'main' => mp_token() ) );
$eb5 = time() + 12 * HOUR_IN_SECONDS; $P::svc_set( $b5, array( 'expires' => $eb5, 'domain_expires' => $eb5 ) ); setsub( $b5, 'main', array( 'first_due' => $eb5 ) );
$idb5 = $S::sub( $b5, 'main' )['id'];
mp_ap( $idb5, 'approved', 'processed', null, $eb5 - 12 * DAY_IN_SECONDS );
$prod_bak = get_option( '_mp_access_token_prod' ); update_option( '_mp_access_token_prod', $own_tok ); update_option( 'checkbox_checkout_test_mode', 'no' );
$GLOBALS['mails'] = array(); delete_option( 'digitalisimo_hosting_mp_mode_alert' );
$S::reconcile( $b5 ); digi_run_queue(); $S::mode_alert();
$odd = ! preg_grep( '/Paga tu renovación/', subjects( 'ana@modo.com' ) ) && ! $S::fallback_of( $b5, 'main' ) && isset( $S::troubles( $b5 )['main'] ) && $S::hold( false, $b5, time() + 8 * DAY_IN_SECONDS ) && preg_grep( '/otro modo de Mercado Pago/', subjects( 'admin@tienda.test' ) );
update_option( 'checkbox_checkout_test_mode', 'yes' ); update_option( '_mp_access_token_prod', $prod_bak );
check( $odd, '3: un cobro aprobado que no cuadra retiene (problema anotado, sin «Paga tu renovación») y el dueño recibe un correo por las suscripciones del otro modo' );
// 4: en modo prueba del plugin oficial, el alta sólo para quien administra la tienda; Mi cuenta lo indica.
$c5 = buy( 72, 'sandbox.com' );
$GLOBALS['caps'] = array( 'read' ); $GLOBALS['user_id'] = 7;
ob_start(); $S::account_page(); $page5 = ob_get_clean();
$r5 = $S::account_action( new Digi_Test_REST_Request( array( 'service' => $c5, 'op' => 'activate', 'tokens' => array( 'main' => mp_token() ) ) ) );
unset( $GLOBALS['caps'] );
ob_start(); $S::account_page(); $page5a = ob_get_clean();
check( false === strpos( $page5, 'Activar renovación automática' ) && 403 === $r5->status && ! $S::sub( $c5, 'main' ) && false !== strpos( $page5a, 'Activar renovación automática' ) && false !== strpos( $page5a, 'Modo de prueba de Mercado Pago' ) && ! $S::inviting(), '4: en modo prueba del plugin oficial sólo un administrador ve y puede activar la renovación automática, y Mi cuenta dice que es de prueba; no se invita a clientes' );
// 5: el tope por pasada rota: el último de más de 40 servicios cerca de su cobro se consulta pronto.
$ids5 = array();
for ( $i = 0; $i < 42; $i++ ) { $x = buy( 72, "tope$i.com" ); $S::activate( $x, array( 'main' => mp_token() ) ); $e5 = time() + 11 * DAY_IN_SECONDS; $P::svc_set( $x, array( 'expires' => $e5, 'domain_expires' => $e5 ) ); setsub( $x, 'main', array( 'first_due' => $e5 ) ); $ids5[] = $x; }
$last5 = end( $ids5 ); $idl5 = $S::sub( $last5, 'main' )['id'];
mp_ap( $idl5, 'approved', 'processed', null, $e5 - 12 * DAY_IN_SECONDS );
for ( $h = 0; $h < 3; $h++ ) { $S::hourly(); digi_run_queue(); }
check( near( (int) $P::svc( $last5, 'expires' ), strtotime( '+1 year', $e5 ) ), '5: con más servicios cerca de su cobro que el tope por pasada, el inicio rota y el último se atiende en pocas horas' );
// Sospechado: Mercado Pago rechaza el cambio de external_reference al confirmar: los cobros se aplican igual y se avisa.
$sr5 = buy( 72, 'ref-rechazada.com' ); $S::activate( $sr5, array( 'main' => mp_token() ) );
$idr5 = $S::sub( $sr5, 'main' )['id']; $er5 = (int) $P::svc( $sr5, 'expires' );
update_option( 'home', 'https://casa-ref.test' );
mp_ap( $idr5, 'approved', 'processed', null, $er5 - 12 * DAY_IN_SECONDS );
$GLOBALS['mp']['ref_fail'] = true; $GLOBALS['mails'] = array();
$S::store( array( 'confirm_site' => $S::site_ident() ) ); digi_run_queue( true, 2000 );
$GLOBALS['mp']['ref_fail'] = false;
check( near( (int) $P::svc( $sr5, 'expires' ), strtotime( '+1 year', $er5 ) ) && ! $S::confirming( $sr5 ) && preg_grep( '/revisa la instalación anterior: ref-rechazada\.com/', subjects( 'admin@tienda.test' ) ), 'Si Mercado Pago no acepta la referencia nueva, los cobros se aplican igual y se avisa al dueño (revisión final 5, sospechado) · ' . json_encode( array( gmdate( 'Y-m-d', $er5 ), gmdate( 'Y-m-d', (int) $P::svc( $sr5, 'expires' ) ), $S::confirming( $sr5 ), $P::svc( $sr5, 'mp_confirm' ), subjects( 'admin@tienda.test' ), array_slice( (array) $P::svc( $sr5, 'log' ), -4 ), $S::troubles( $sr5 ) ), JSON_UNESCAPED_UNICODE ) );
$home5 = get_option( 'home' );
// Sospechado: un pago manual retenido de hace más de 90 días ya no evita el reembolso de un duplicado.
$sm5 = buy( 72, 'manual-viejo.com' ); $S::activate( $sm5, array( 'main' => mp_token() ) );
$idm5 = $S::sub( $sm5, 'main' )['id']; $em5 = (int) $P::svc( $sm5, 'expires' );
$_POST = array(); $P::manual_payment( $sm5, array( 'months' => 12, 'method' => 'cash', 'key' => 'km5' ) );
$P::svc_set( $sm5, array( 'mp_manual_held' => array( array( 'order' => 1, 't' => time() - 100 * DAY_IN_SECONDS ) ) ) );
$apm5 = mp_ap( $idm5, 'approved', 'processed', 2330.44, $em5 - 12 * DAY_IN_SECONDS );
$GLOBALS['mp']['refunds'] = array();
$S::process_ap_id( $apm5 );
check( in_array( (string) $GLOBALS['mp']['ap'][ $apm5 ]['payment']['id'], $GLOBALS['mp']['refunds'], true ) && ! $P::svc( $sm5, 'mp_manual_held' ), 'Un pago manual retenido de hace más de 90 días ya no evita el reembolso de un cobro duplicado (revisión final 5, sospechado)' );
// Sospechado: tras el «ÚLTIMO AVISO», la revisión diaria sigue conciliando la baja para reembolsar (la de cada hora no).
$sk5 = buy( 72, 'ultimo-aviso.com' ); $S::activate( $sk5, array( 'main' => mp_token() ) );
$idk5 = $S::sub( $sk5, 'main' )['id']; $ek5 = (int) $P::svc( $sk5, 'expires' );
$GLOBALS['mp']['timeout'] = 9999; $P::cancel_service( $sk5 ); digi_run_queue(); $GLOBALS['mp']['timeout'] = 0;
$P::svc_set( $sk5, array( 'mp_cancel_tries' => array( 'first' => time() - 20 * DAY_IN_SECONDS, 'final' => time() ) ) );
$apk5 = mp_ap( $idk5, 'approved', 'processed', null, $ek5 - 12 * DAY_IN_SECONDS );
$GLOBALS['mp']['refunds'] = array();
$S::daily();
check( in_array( (string) $GLOBALS['mp']['ap'][ $apk5 ]['payment']['id'], $GLOBALS['mp']['refunds'], true ), 'Tras el «ÚLTIMO AVISO», la revisión diaria sigue reembolsando lo que cobre la suscripción de la baja (revisión final 5, sospechado)' );
// Sospechado: retomar un cobro a medias tiene candado (dos conciliaciones a la vez no crean dos pedidos).
$st5 = buy( 72, 'a-medias.com' ); $S::activate( $st5, array( 'main' => mp_token() ) );
$P::svc_set( $st5, array( 'mp_charges' => array( '777001' => array( 'payment' => '990001', 'amount' => 2330.44, 'status' => 'applying', 'part' => 'main', 't' => time() - 20 * MINUTE_IN_SECONDS ) ) ) );
$no0 = count( $GLOBALS['orders'] );
add_option( 'dh_mp_lock_retake' . $st5, time() );
$S::reconcile( $st5 );
$blocked = count( $GLOBALS['orders'] ) === $no0;
delete_option( 'dh_mp_lock_retake' . $st5 );
$S::reconcile( $st5 ); $S::reconcile( $st5 );
check( $blocked && count( $GLOBALS['orders'] ) === $no0 + 1 && 'applied' === $P::svc( $st5, 'mp_charges' )['777001']['status'], 'Retomar un cobro a medias respeta el candado y crea un solo pedido (revisión final 5, sospechado)' );

// ── 24. Revisión final 6: referencia perdida, pago manual sin credenciales, tope, modo prueba propio y mudanzas ───────
update_option( 'active_plugins', array( 'woocommerce/woocommerce.php' ) );
$S::store( array( 'mode' => 'test', 'test_access_token' => $own_tok, 'test_public_key' => 'TEST-pub-abc' ) );
check( ! $S::official() && $S::working() && ! $S::live(), 'Con credenciales propias en modo prueba' );
function admin_mail( $needle ) { foreach ( mails_to( 'admin@tienda.test' ) as $m ) if ( false !== strpos( $m['subject'], $needle ) ) return $m; return null; }
// 5: con credenciales propias en modo prueba, un cliente tampoco puede activar.
$e6 = buy( 72, 'clientetest.com' );
$GLOBALS['caps'] = array( 'read' ); $GLOBALS['user_id'] = 7;
$r6 = $S::account_action( new Digi_Test_REST_Request( array( 'service' => $e6, 'op' => 'activate', 'tokens' => array( 'main' => mp_token() ) ) ) );
unset( $GLOBALS['caps'] );
check( $S::test_gate() && 403 === $r6->status && ! $S::sub( $e6, 'main' ), '5: en modo prueba (también con credenciales propias) un cliente no puede activar la renovación automática' );
// 1: al confirmar una mudanza, el PUT de la referencia se aplica en Mercado Pago pero su respuesta se pierde.
$f6 = buy( 72, 'putperdido.com' ); $S::activate( $f6, array( 'main' => mp_token() ) );
$idf6 = $S::sub( $f6, 'main' )['id'];
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( empty( $GLOBALS['lose_put_ref'] ) || 'PUT' !== strtoupper( $args['method'] ?? 'GET' ) ) return $pre;
	$body = json_decode( (string) ( $args['body'] ?? '' ), true );
	if ( ! isset( $body['external_reference'] ) || ! preg_match( '#/preapproval/([A-Za-z0-9]+)$#', (string) parse_url( $url, PHP_URL_PATH ), $mm ) || $mm[1] !== ( $GLOBALS['lose_put_id'] ?? '' ) ) return $pre;
	$GLOBALS['mp']['pre'][ $mm[1] ]['external_reference'] = (string) $body['external_reference']; // Mercado Pago sí lo aplicó
	$GLOBALS['lose_put_ref']--;
	return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
}, 5, 3 );
update_option( 'home', 'https://casa-put.test' );
$GLOBALS['mails'] = array(); $GLOBALS['lose_put_ref'] = 1; $GLOBALS['lose_put_id'] = $idf6;
$S::store( array( 'confirm_site' => $S::site_ident() ) ); digi_run_queue( true, 3000 );
$sf6 = $S::sub( $f6, 'main' );
$ok1 = 'authorized' === $sf6['status'] && $S::ref( $f6, 'main' ) === $sf6['ref'] && ! $S::moved_away( $f6 ) && ! $S::confirming( $f6 ) && ! admin_mail( 'otra instalación tomó la renovación automática de putperdido.com' );
$ef6 = time() + 11 * DAY_IN_SECONDS; $P::svc_set( $f6, array( 'expires' => $ef6, 'domain_expires' => $ef6 ) ); setsub( $f6, 'main', array( 'first_due' => $ef6 ) );
mp_ap( $idf6, 'approved', 'processed', null, $ef6 - 12 * DAY_IN_SECONDS );
$S::hourly(); digi_run_queue( true, 3000 );
check( $ok1 && near( (int) $P::svc( $f6, 'expires' ), strtotime( '+1 year', $ef6 ) ), '1: si la respuesta del cambio de referencia se pierde, la referencia de esta dirección se reconoce como propia (no «tomada») y los cobros siguen aplicándose · ' . json_encode( array( $sf6, $S::ref( $f6, 'main' ), $S::confirming( $f6 ) ) ) );
// 4: las credenciales vuelven más de 45 días después de un cobro: se concilia sin límite de antigüedad.
$h6 = buy( 72, 'vuelven45.com' ); $S::activate( $h6, array( 'main' => mp_token() ) );
$idh6 = $S::sub( $h6, 'main' )['id'];
$eh6 = time() - 38 * DAY_IN_SECONDS; $P::svc_set( $h6, array( 'expires' => $eh6, 'domain_expires' => $eh6 ) ); setsub( $h6, 'main', array( 'first_due' => $eh6 ) );
mp_ap( $idh6, 'approved', 'processed', null, $eh6 - 12 * DAY_IN_SECONDS );
$S::store( array( 'test_access_token' => '', 'test_access_token_remove' => 1 ) );
delete_option( $S::NO_TOKEN_SINCE ); $S::daily();
$since6 = (int) get_option( $S::NO_TOKEN_SINCE );
$S::store( array( 'test_access_token' => $own_tok ) );
$GLOBALS['mails'] = array();
$S::daily(); digi_run_queue( true, 3000 );
check( $since6 && ! get_option( $S::NO_TOKEN_SINCE ) && near( (int) $P::svc( $h6, 'expires' ), strtotime( '+1 year', $eh6 ) ) && ! preg_grep( '/Paga tu renovación/', subjects( 'ana@vuelven45.com' ) ), '4: al volver las credenciales se concilia todo sin límite de antigüedad: el cobro de hace más de 45 días se aplica y no se pide pagar' );
// 2: un pago manual registrado sin credenciales no hace reembolsar el único cobro.
$g6 = buy( 72, 'manualsintoken.com' ); $S::activate( $g6, array( 'main' => mp_token() ) );
$idg6 = $S::sub( $g6, 'main' )['id'];
$eg6 = time() + 5 * DAY_IN_SECONDS; $P::svc_set( $g6, array( 'expires' => $eg6, 'domain_expires' => $eg6 ) ); setsub( $g6, 'main', array( 'first_due' => $eg6 ) );
$S::store( array( 'test_access_token' => '', 'test_access_token_remove' => 1 ) );
$apg6 = mp_ap( $idg6, 'approved', 'processed', null, $eg6 - 12 * DAY_IN_SECONDS );
$_POST = array(); $rmp6 = $P::manual_payment( $g6, array( 'months' => 12, 'method' => 'transfer', 'key' => 'kg6' ) ); digi_run_queue();
$S::store( array( 'test_access_token' => $own_tok ) );
$GLOBALS['mp']['refunds'] = array(); $GLOBALS['mails'] = array();
$S::daily(); digi_run_queue( true, 3000 );
check( ! is_wp_error( $rmp6 ) && ! in_array( (string) $GLOBALS['mp']['ap'][ $apg6 ]['payment']['id'], $GLOBALS['mp']['refunds'], true ) && ! preg_grep( '/Te devolvimos/', subjects( 'ana@manualsintoken.com' ) ) && admin_mail( 'revisa un cobro automático y un pago manual: manualsintoken.com' ), '2: un pago manual registrado sin credenciales no hace reembolsar el cobro de Mercado Pago: se avisa al dueño' );
// 2b: también con un cobro que no cuadra abierto (el aviso pide registrar el pago a mano).
$o6 = buy( 72, 'nocuadra-manual.com' ); $S::activate( $o6, array( 'main' => mp_token() ) );
$ido6 = $S::sub( $o6, 'main' )['id'];
$eo6 = time() + 5 * DAY_IN_SECONDS; $P::svc_set( $o6, array( 'expires' => $eo6, 'domain_expires' => $eo6 ) ); setsub( $o6, 'main', array( 'first_due' => $eo6 ) );
$apo6 = mp_ap( $ido6, 'approved', 'processed', null, $eo6 - 12 * DAY_IN_SECONDS );
$GLOBALS['mp']['pay'][ (string) $GLOBALS['mp']['ap'][ $apo6 ]['payment']['id'] ]['currency_id'] = 'USD';
$S::reconcile( $o6 );
$odd6 = 'odd' === ( $S::troubles( $o6 )['main']['kind'] ?? '' );
$_POST = array(); $P::manual_payment( $o6, array( 'months' => 12, 'method' => 'transfer', 'key' => 'ko6' ) ); digi_run_queue();
$GLOBALS['mp']['pay'][ (string) $GLOBALS['mp']['ap'][ $apo6 ]['payment']['id'] ]['currency_id'] = 'MXN'; // se corrige
$GLOBALS['mp']['refunds'] = array();
$S::reconcile( $o6 );
check( $odd6 && ! in_array( (string) $GLOBALS['mp']['ap'][ $apo6 ]['payment']['id'], $GLOBALS['mp']['refunds'], true ), '2: con un cobro que no cuadra abierto, el pago manual tampoco hace reembolsar ese cobro cuando se corrige' );
// 6: un cobro que no cuadra y una mudanza confirmada: la conciliación termina (queda el problema anotado).
$j6 = buy( 72, 'nocuadra-mudanza.com' ); $S::activate( $j6, array( 'main' => mp_token() ) );
$idj6 = $S::sub( $j6, 'main' )['id'];
$apj6 = mp_ap( $idj6, 'approved', 'processed', null, time() - 200 * DAY_IN_SECONDS );
$GLOBALS['mp']['pay'][ (string) $GLOBALS['mp']['ap'][ $apj6 ]['payment']['id'] ]['currency_id'] = 'USD';
update_option( 'home', 'https://casa-j6.test' );
$S::store( array( 'confirm_site' => $S::site_ident() ) ); digi_run_queue( true, 3000 );
check( ! $S::confirming( $j6 ) && 'odd' === ( $S::troubles( $j6 )['main']['kind'] ?? '' ), '6: con un cobro que no cuadra, la conciliación tras confirmar la dirección termina y deja el problema anotado' );
// 3 (con la decisión del dueño de la ronda 7, «más alternativas de pago»): sin credenciales, el cliente cuya fecha de cobro
// ya pasó recibe en el mismo paso el enlace con todas las formas de pago, y se suspende tras la gracia si no paga; a los
// demás no se les escribe; «Pasar a pago con enlace (sólo en el sitio)» los saca de la automática.
$n6 = buy( 72, 'nopago.com' ); $S::activate( $n6, array( 'main' => mp_token() ) );
$idn6 = $S::sub( $n6, 'main' )['id'];
$en6 = time() - 20 * DAY_IN_SECONDS; $P::svc_set( $n6, array( 'expires' => $en6, 'domain_expires' => $en6 ) ); setsub( $n6, 'main', array( 'first_due' => $en6 ) );
$x6 = buy( 72, 'separar.com' ); $S::activate( $x6, array( 'main' => mp_token() ) ); $idx6 = $S::sub( $x6, 'main' )['id'];
$GLOBALS['mp']['pre'][ $idn6 ]['status'] = 'canceled'; // Mercado Pago la canceló; el sitio ya no puede saberlo
$S::store( array( 'test_access_token' => '', 'test_access_token_remove' => 1 ) );
delete_option( $S::NO_TOKEN_SINCE ); delete_option( 'digitalisimo_hosting_mp_token_alert' ); $GLOBALS['mails'] = array(); $GLOBALS['queue'] = array();
$S::daily(); $P::daily( time() );
$link = preg_grep( '/Paga tu renovación: nopago\.com/', subjects( 'ana@nopago.com' ) );
$no_sus_yet = ! array_filter( svcq( 'digitalisimo_hosting_suspend' ), function ( $q ) use ( $n6 ) { return $n6 === $q['args'][0]; } );
$far_quiet = ! preg_grep( '/Paga tu renovación/', subjects( 'ana@separar.com' ) ) && $S::retained( $x6 );
$tk = admin_mail( 'sin credenciales de Mercado Pago' );
ob_start(); $S::admin_buttons( $x6 ); $btn6 = ob_get_clean();
$det = $S::detach( $x6 );
$det_ok = $det && 'manual' === $S::billing( $x6 ) && ! $S::has_live( $x6 ) && preg_grep( '/Renovación automática desactivada: separar\.com/', subjects( 'ana@separar.com' ) ) && 'authorized' === $GLOBALS['mp']['pre'][ $idx6 ]['status'];
$GLOBALS['queue'] = array(); $P::daily( time() + 8 * DAY_IN_SECONDS );
$sus_n6 = array_filter( svcq( 'digitalisimo_hosting_suspend' ), function ( $q ) use ( $n6 ) { return $n6 === $q['args'][0]; } );
check( $link && $no_sus_yet && $far_quiet && $tk && false !== strpos( $tk['body'], 'Pasar a pago con enlace (sólo en el sitio)' ) && false !== strpos( $btn6, 'Pasar a pago con enlace (sólo en el sitio)' ) && $det_ok && $sus_n6, '3: sin credenciales, quien ya pasó su fecha de cobro recibe el enlace con todas las formas de pago y se suspende tras la gracia; los demás siguen sin correos; el correo dice qué hacer y hay «Pasar a pago con enlace (sólo en el sitio)»' );
$GLOBALS['queue'] = array();
$S::store( array( 'test_access_token' => $own_tok ) );
$S::daily(); digi_run_queue( true, 3000 );
check( 'canceled' === $GLOBALS['mp']['pre'][ $idx6 ]['status'], '3: al volver las credenciales, la suscripción separada se cancela en Mercado Pago' );
// Sospechado: suscripciones de prueba vivas al pasar a producción: el correo dice cómo salir y el panel deja separarlas.
$S::store( array( 'mode' => 'live', 'live_access_token' => $own_tok, 'live_public_key' => 'APP_USR-pub' ) );
$tm6 = buy( 72, 'de-prueba.com' ); $P::svc_set( $tm6, array( 'billing' => 'auto', 'mp_subs' => array( 'main' => array( 'type' => 'preapproval', 'id' => '2c938084modomodomodomodomodo0001', 'status' => 'authorized', 'mode' => 'test', 'amount' => 2330.44, 'ref' => $S::ref( $tm6, 'main' ) ) ) ) );
delete_option( 'digitalisimo_hosting_mp_mode_alert' ); $GLOBALS['mails'] = array();
$S::mode_alert();
ob_start(); $S::admin_buttons( $tm6 ); $btn7 = ob_get_clean();
$mm6 = admin_mail( 'otro modo de Mercado Pago' );
$S::store( array( 'mode' => 'test' ) );
check( $mm6 && false !== strpos( $mm6['body'], 'sólo en el sitio' ) && false !== strpos( $btn7, 'Pasar a pago con enlace (sólo en el sitio)' ), 'Con suscripciones de prueba vivas al pasar a producción, el correo dice cómo salir y el panel deja pasarlas a enlace sólo en el sitio (sospechado)' );
$P::svc_set( $tm6, array( 'mp_subs' => array(), 'billing' => 'manual' ) );
// Sospechado: credenciales de un usuario de prueba (APP_USR-) en modo prueba: un pago con live_mode verdadero cuadra.
$tok_bak6 = $GLOBALS['mp']['token']; $GLOBALS['mp']['token'] = 'APP_USR-123456-usuario-de-prueba';
$S::store( array( 'test_access_token' => $GLOBALS['mp']['token'] ) );
$u6 = buy( 72, 'usuario-prueba.com' ); $S::activate( $u6, array( 'main' => mp_token() ) );
$idu6 = $S::sub( $u6, 'main' )['id']; $eu6 = (int) $P::svc( $u6, 'expires' );
$apu6 = mp_ap( $idu6, 'approved', 'processed', null, $eu6 - 12 * DAY_IN_SECONDS );
$GLOBALS['mp']['pay'][ (string) $GLOBALS['mp']['ap'][ $apu6 ]['payment']['id'] ]['live_mode'] = true;
$S::process_ap_id( $apu6 ); digi_run_queue();
$GLOBALS['mp']['token'] = $tok_bak6; $S::store( array( 'test_access_token' => $tok_bak6 ) );
check( near( (int) $P::svc( $u6, 'expires' ), strtotime( '+1 year', $eu6 ) ), 'En modo prueba con credenciales de usuario de prueba (APP_USR-), un pago con live_mode verdadero se aplica (sospechado)' );
// Sospechado: un cobro a medias que no se puede completar avisa al dueño (una vez).
$w6 = buy( 72, 'a-medias-sin-producto.com' ); $S::activate( $w6, array( 'main' => mp_token() ) );
$P::svc_set( $w6, array( 'hosting_product' => 99999, 'mp_charges' => array( '777009' => array( 'payment' => '990009', 'amount' => 2330.44, 'status' => 'applying', 'part' => 'main', 't' => time() - 2 * DAY_IN_SECONDS ) ) ) );
$GLOBALS['mails'] = array();
$S::reconcile( $w6 ); $S::reconcile( $w6 );
$aw = array_values( array_filter( mails_to( 'admin@tienda.test' ), function ( $m ) { return false !== strpos( $m['subject'], 'a medias sin pedido: a-medias-sin-producto.com' ); } ) );
check( 1 === count( $aw ), 'Un cobro a medias que no se puede completar avisa al dueño una vez (sospechado)' );

// ── 25. Revisión final 7 y decisión del dueño: «más alternativas de pago»; cobrador desacoplado de Mercado Pago ──────
function sus_of( $id ) { return array_filter( svcq( 'digitalisimo_hosting_suspend' ), function ( $q ) use ( $id ) { return $id === $q['args'][0]; } ); }
function no_token() { Digitalisimo_Hosting_Subscriptions::store( array( 'test_access_token' => '', 'test_access_token_remove' => 1 ) ); }
function with_token() { Digitalisimo_Hosting_Subscriptions::store( array( 'test_access_token' => $GLOBALS['mp']['token'] ) ); }
$home7 = get_option( 'home' );
// 1: separada «sólo en el sitio»; Mercado Pago cobra y el cliente además paga el enlace; vuelven las credenciales y la
// revisión de cada hora corre primero: el cobro duplicado se reembolsa y la suscripción se cancela.
$m7 = buy( 72, 'separada-paga.com' ); $S::activate( $m7, array( 'main' => mp_token() ) ); $idm7 = $S::sub( $m7, 'main' )['id'];
$em7 = time() + 20 * DAY_IN_SECONDS; $P::svc_set( $m7, array( 'expires' => $em7, 'domain_expires' => $em7 ) ); setsub( $m7, 'main', array( 'first_due' => $em7 ) );
no_token(); delete_option( $S::NO_TOKEN_SINCE ); $S::daily();
$S::detach( $m7 );
$apm7 = mp_ap( $idm7, 'approved', 'processed', null, $em7 - 12 * DAY_IN_SECONDS );
$o7 = $P::renewal_order( $m7 ); $o7->update_status( 'processing' ); digi_run_queue( true, 300 );
$paid7 = near( (int) $P::svc( $m7, 'expires' ), strtotime( '+1 year', $em7 ) );
$GLOBALS['mp']['refunds'] = array();
with_token(); $S::hourly(); digi_run_queue( true, 3000 ); $S::daily(); digi_run_queue( true, 3000 );
check( $paid7 && in_array( (string) $GLOBALS['mp']['ap'][ $apm7 ]['payment']['id'], $GLOBALS['mp']['refunds'], true ) && 'canceled' === $GLOBALS['mp']['pre'][ $idm7 ]['status'] && near( (int) $P::svc( $m7, 'expires' ), strtotime( '+1 year', $em7 ) ), '1: el cobro de una separada se concilia antes de cancelarla, aunque corra primero la revisión de cada hora: si el cliente ya pagó por enlace, se reembolsa' );
// 1b: si el cliente NO pagó el enlace, el cobro de la separada se aplica (no queda cobrado sin renovar).
$m8 = buy( 72, 'separada-nopaga.com' ); $S::activate( $m8, array( 'main' => mp_token() ) ); $idm8 = $S::sub( $m8, 'main' )['id'];
$em8 = time() + 20 * DAY_IN_SECONDS; $P::svc_set( $m8, array( 'expires' => $em8, 'domain_expires' => $em8 ) ); setsub( $m8, 'main', array( 'first_due' => $em8 ) );
no_token(); $S::daily(); $S::detach( $m8 );
mp_ap( $idm8, 'approved', 'processed', null, $em8 - 12 * DAY_IN_SECONDS );
with_token(); $S::hourly(); digi_run_queue( true, 3000 ); $S::daily(); digi_run_queue( true, 3000 );
check( near( (int) $P::svc( $m8, 'expires' ), strtotime( '+1 year', $em8 ) ) && 'canceled' === $GLOBALS['mp']['pre'][ $idm8 ]['status'], '1: si el cliente de una separada no pagó el enlace, el cobro de Mercado Pago se aplica y después se cancela' );
// 2 y 5: sin credenciales, sólo quien ya pasó su fecha de cobro recibe el enlace, en el mismo paso de la revisión de
// siempre (sin esperar a la de cada hora), y no se le suspende antes de la gracia.
$r7 = buy( 72, 'carrera.com' ); $S::activate( $r7, array( 'main' => mp_token() ) );
$er7 = time() - 20 * DAY_IN_SECONDS; $P::svc_set( $r7, array( 'expires' => $er7, 'domain_expires' => $er7 ) ); setsub( $r7, 'main', array( 'first_due' => $er7 ) );
$f7 = buy( 72, 'lejano7.com' ); $S::activate( $f7, array( 'main' => mp_token() ) );
no_token(); $GLOBALS['mails'] = array(); $GLOBALS['queue'] = array();
$P::daily( time() );
check( preg_grep( '/Paga tu renovación: carrera\.com/', subjects( 'ana@carrera.com' ) ) && ! sus_of( $r7 ) && ! subjects( 'ana@lejano7.com' ) && ! $S::fallback_of( $f7, 'main' ), '2 y 5: sin credenciales, la revisión de siempre manda el enlace al que ya pasó su cobro antes de decidir la suspensión (sin carreras) y no le escribe a quien está lejos de su vencimiento' );
// 4: el pago manual se anota sin credenciales aunque ya haya caído a enlace; al volver no se reembolsa el único cobro.
$apr7 = mp_ap( $S::sub( $r7, 'main' )['id'], 'approved', 'processed', null, $er7 - 12 * DAY_IN_SECONDS );
$_POST = array(); $P::manual_payment( $r7, array( 'months' => 12, 'method' => 'transfer', 'key' => 'kr7' ) ); digi_run_queue();
$mh7 = (bool) $P::svc( $r7, 'mp_manual_held' );
$GLOBALS['mp']['refunds'] = array();
with_token(); $S::daily(); digi_run_queue( true, 3000 );
check( $mh7 && ! in_array( (string) $GLOBALS['mp']['ap'][ $apr7 ]['payment']['id'], $GLOBALS['mp']['refunds'], true ), '4: sin credenciales el pago manual se anota siempre (también tras caer a enlace): no se reembolsa el único cobro' );
// 3: con la dirección sin confirmar (o una copia) y sin credenciales: ni enlaces, ni suspensión, ni botón «sólo en el sitio».
$c7 = buy( 72, 'copia7.com' ); $S::activate( $c7, array( 'main' => mp_token() ) );
$ec7 = time() - 20 * DAY_IN_SECONDS; $P::svc_set( $c7, array( 'expires' => $ec7, 'domain_expires' => $ec7 ) ); setsub( $c7, 'main', array( 'first_due' => $ec7 ) );
update_option( 'home', 'https://copia7.test' ); no_token();
$GLOBALS['mails'] = array(); $GLOBALS['queue'] = array();
$P::daily( time() + 60 * DAY_IN_SECONDS ); $S::daily(); $S::hourly();
ob_start(); $S::admin_buttons( $c7 ); $btn7c = ob_get_clean();
check( ! preg_grep( '/Paga tu renovación/', subjects( 'ana@copia7.com' ) ) && ! sus_of( $c7 ) && false === strpos( $btn7c, 'sólo en el sitio' ) && ! $S::detach( $c7 ), '3: con la dirección sin confirmar y sin credenciales, ni enlaces ni suspensión ni «Pasar a pago con enlace (sólo en el sitio)»' );
update_option( 'home', $home7 ); with_token();
// 6: un cobro que no cuadra con avisos retenidos por la mudanza: al confirmar, no se le pide pagar al cliente cobrado.
$k7 = buy( 72, 'oddmud.com' ); $S::activate( $k7, array( 'main' => mp_token() ) ); $idk7 = $S::sub( $k7, 'main' )['id'];
$ek7 = time() - 5 * DAY_IN_SECONDS; $P::svc_set( $k7, array( 'expires' => $ek7, 'domain_expires' => $ek7 ) ); setsub( $k7, 'main', array( 'first_due' => $ek7 ) );
$apk7 = mp_ap( $idk7, 'approved', 'processed', null, $ek7 - 12 * DAY_IN_SECONDS );
$GLOBALS['mp']['pay'][ (string) $GLOBALS['mp']['ap'][ $apk7 ]['payment']['id'] ]['currency_id'] = 'USD';
update_option( 'home', 'https://casa-k7.test' );
$S::pre_send( null, null, $k7, '7', 'hosting', 0 );
$GLOBALS['mails'] = array();
$S::store( array( 'confirm_site' => $S::site_ident() ) ); digi_run_queue( true, 3000 );
check( ! preg_grep( '/Paga tu renovación/', subjects( 'ana@oddmud.com' ) ) && ! $S::fallback_of( $k7, 'main' ) && 'odd' === ( $S::troubles( $k7 )['main']['kind'] ?? '' ), '6: con un cobro que no cuadra abierto no se le pide pagar al cliente, aunque haya avisos retenidos por la mudanza' );
$home7 = get_option( 'home' );
// 7: un cobro viejo ya avisado («no se aplica ni se reembolsa sola») y resuelto a mano no se reembolsa al volver las credenciales.
$v7 = buy( 72, 'viejo-a-mano.com' ); $S::activate( $v7, array( 'main' => mp_token() ) ); $idv7 = $S::sub( $v7, 'main' )['id'];
$apv7 = mp_ap( $idv7, 'approved', 'processed', null, time() - 62 * DAY_IN_SECONDS );
$S::reconcile( $v7 );
$old7 = (bool) get_option( 'digitalisimo_hosting_mp_old_' . $apv7 );
$_POST = array(); $P::manual_payment( $v7, array( 'months' => 12, 'method' => 'transfer', 'key' => 'kv7' ) ); digi_run_queue();
no_token(); delete_option( $S::NO_TOKEN_SINCE ); $S::daily();
$GLOBALS['mp']['refunds'] = array();
with_token(); $S::daily(); digi_run_queue( true, 3000 );
check( $old7 && ! in_array( (string) $GLOBALS['mp']['ap'][ $apv7 ]['payment']['id'], $GLOBALS['mp']['refunds'], true ), '7: la conciliación sin límite respeta los cobros viejos que el dueño ya resolvió (no se reembolsan)' );
// Sospechado: reactivar sobre una separada que no se puede cancelar todavía: queda en la lista de reemplazadas.
$q7 = buy( 72, 'reactivar.com' ); $S::activate( $q7, array( 'main' => mp_token() ) ); $idq7 = $S::sub( $q7, 'main' )['id'];
no_token(); $S::detach( $q7 ); with_token();
$keepq = $GLOBALS['mp']['pre'][ $idq7 ]; unset( $GLOBALS['mp']['pre'][ $idq7 ] ); // allá todavía no se puede cancelar (404)
$rq = $S::activate( $q7, array( 'main' => mp_token() ) );
$ret7 = (array) $P::svc( $q7, 'mp_retired' );
$GLOBALS['mp']['pre'][ $idq7 ] = $keepq;
$S::daily();
check( $rq['ok'] && $idq7 === ( $ret7[0]['id'] ?? '' ) && 'canceled' === $GLOBALS['mp']['pre'][ $idq7 ]['status'] && ! $P::svc( $q7, 'mp_retired' ), 'Reactivar sobre una separada que no se podía cancelar la deja en la lista de reemplazadas y se cancela en cuanto se puede (sospechado)' );

// Cobrador desacoplado: cualquier pasarela de WooCommerce con cobro recurrente; Mercado Pago es una más.
if ( ! class_exists( 'WC_Payment_Token' ) ) {
	class WC_Payment_Token { public $id; public $gw; public $user; public $last4; public $type; public function __construct( $id, $gw, $user, $last4 = '4242', $type = 'visa' ) { $this->id = $id; $this->gw = $gw; $this->user = $user; $this->last4 = $last4; $this->type = $type; } public function get_id() { return $this->id; } public function get_gateway_id() { return $this->gw; } public function get_last4() { return $this->last4; } public function get_card_type() { return $this->type; } public function get_expiry_month() { return 11; } public function get_expiry_year() { return '2031'; } public function get_token() { return 'tok_' . $this->id; } }
	class WC_Payment_Tokens { public static function get_customer_tokens( $user, $gw = '' ) { return array_filter( (array) ( $GLOBALS['wc_tokens'] ?? array() ), function ( $t ) use ( $user, $gw ) { return $t->user === (int) $user && ( '' === $gw || $t->gw === $gw ); } ); } public static function get( $id ) { return $GLOBALS['wc_tokens'][ (int) $id ] ?? null; } }
}
$GLOBALS['wc_tokens'] = array( 501 => new WC_Payment_Token( 501, 'fakepay', 7, '1881', 'mastercard' ), 502 => new WC_Payment_Token( 502, 'otrapasarela', 7 ), 503 => new WC_Payment_Token( 503, 'fakepay', 8 ) );
add_filter( 'digitalisimo_hosting_recurring_gateways', function ( $g ) { $g['fakepay'] = 'FakePay'; return $g; } );
$GLOBALS['fakepay'] = array( 'ok' => true, 'calls' => array() );
add_action( 'woocommerce_scheduled_subscription_payment_fakepay', function ( $amount, $order ) { $GLOBALS['fakepay']['calls'][] = array( (float) $amount, $order->get_id(), $order->get_payment_method() ); $mode = $GLOBALS['fakepay']['mode'] ?? ''; if ( 'hold' === $mode ) { $order->update_status( 'on-hold' ); return; } if ( 'throw' === $mode ) throw new RuntimeException( 'timeout de la pasarela' ); if ( $GLOBALS['fakepay']['ok'] ) $order->payment_complete( 'fp-' . $order->get_id() ); else $order->update_status( 'failed' ); }, 10, 2 );
$ch = $S::chargers();
$S::store( array( 'charger' => 'wc:fakepay' ) );
check( isset( $ch['preapproval'], $ch['wc:fakepay'] ) && 'wc:fakepay' === $S::settings()['charger'] && ! $S::uses_mp() && $S::on(), 'Los ajustes ofrecen Mercado Pago y cualquier pasarela con cobro recurrente; elegida una pasarela, la renovación automática no depende de Mercado Pago' );
ob_start(); $S::settings_section(); $hset = ob_get_clean();
check( false !== strpos( $hset, 'Con qué se cobra la renovación automática' ) && false !== strpos( $hset, 'FakePay' ), 'La pantalla de ajustes deja elegir con qué se cobra' );
$w7 = buy( 72, 'pasarela.com' ); $GLOBALS['user_id'] = 7;
$ew7 = (int) $P::svc( $w7, 'expires' );
ob_start(); $S::account_page(); $pg7 = ob_get_clean();
$bad7 = $S::activate( $w7, array( 'main' => '503' ) ); // la tarjeta de otro cliente
$n0 = count( $GLOBALS['mp']['calls'] );
$ok7 = $S::activate( $w7, array( 'main' => '501' ) );
$sw7 = $S::sub( $w7, 'main' );
check( false !== strpos( $pg7, 'dh-wc-token' ) && false !== strpos( $pg7, 'value="501"' ) && false === strpos( $pg7, 'value="502"' ) && false === strpos( $pg7, 'value="503"' ) && ! $bad7['ok'] && $ok7['ok'] && 'wc' === $sw7['type'] && 'fakepay' === $sw7['gateway'] && 501 === (int) $sw7['token'] && $n0 === count( $GLOBALS['mp']['calls'] ) && false !== strpos( $S::card_text( $w7 ), '1881' ), 'Con una pasarela, el cliente elige una de SUS tarjetas guardadas (no las de otro) y el alta no toca Mercado Pago' );
// Sin credenciales de Mercado Pago, la pasarela cobra en la fecha: el mismo pedido de renovación que el enlace.
no_token();
$P::svc_set( $w7, array( 'expires' => time() + 11 * DAY_IN_SECONDS, 'domain_expires' => time() + 11 * DAY_IN_SECONDS ) ); setsub( $w7, 'main', array( 'first_due' => time() + 11 * DAY_IN_SECONDS ) );
$ew7 = (int) $P::svc( $w7, 'expires' );
$GLOBALS['mails'] = array();
$P::daily( time() ); $S::daily(); digi_run_queue( true, 300 );
$call7 = $GLOBALS['fakepay']['calls'];
check( 1 === count( $call7 ) && 'fakepay' === $call7[0][2] && near( (int) $P::svc( $w7, 'expires' ), strtotime( '+1 year', $ew7 ) ) && ! preg_grep( '/Paga tu renovación/', subjects( 'ana@pasarela.com' ) ), 'La pasarela cobra el pedido de renovación con la tarjeta guardada en su fecha (sin Mercado Pago) y la renovación de siempre corre sola' );
$S::daily(); digi_run_queue( true, 300 );
check( 1 === count( $GLOBALS['fakepay']['calls'] ), 'Un periodo pagado no se vuelve a cobrar' );
// Rechazos: se reintenta una vez al día; al cerrar la ventana, el periodo cae a enlace con todas las formas de pago.
$GLOBALS['fakepay']['ok'] = false;
$ew7 = (int) $P::svc( $w7, 'expires' );
$charge7 = $ew7 - 12 * DAY_IN_SECONDS;
$GLOBALS['mails'] = array();
$P::daily( $charge7 ); $S::store_cycle( $w7, $charge7 ); $S::store_cycle( $w7, $charge7 + 3600 );
$first7 = count( $GLOBALS['fakepay']['calls'] );
$S::store_cycle( $w7, $charge7 + 12 * DAY_IN_SECONDS );
check( 2 === $first7 && preg_grep( '/No pudimos cobrar tu renovación: pasarela\.com/', subjects( 'ana@pasarela.com' ) ) && preg_grep( '/Paga tu renovación: pasarela\.com/', subjects( 'ana@pasarela.com' ) ) && $S::fallback_of( $w7, 'main' ), 'Si la pasarela rechaza, se reintenta (no dos veces el mismo día) y al cerrar la ventana el periodo cae a enlace con todas las formas de pago' );
// En una copia, una pasarela nunca cobra (serían tarjetas reales).
$GLOBALS['fakepay']['ok'] = true; $nc7 = count( $GLOBALS['fakepay']['calls'] );
$w8 = buy( 72, 'pasarela-copia.com' ); $S::activate( $w8, array( 'main' => '501' ) );
$P::svc_set( $w8, array( 'expires' => time() + 11 * DAY_IN_SECONDS, 'domain_expires' => time() + 11 * DAY_IN_SECONDS ) ); setsub( $w8, 'main', array( 'first_due' => time() + 11 * DAY_IN_SECONDS ) );
update_option( 'home', 'https://copia-pasarela.test' );
$P::daily( time() ); $S::daily(); $S::hourly(); digi_run_queue( true, 300 );
$copy_calls = count( $GLOBALS['fakepay']['calls'] ) - $nc7;
update_option( 'home', $home7 );
$r8 = $S::deactivate( $w8, 'el cliente' );
check( 0 === $copy_calls && $r8['ok'] && 'manual' === $S::billing( $w8 ), 'Con la dirección sin confirmar una pasarela no cobra; y volver a pago con enlace funciona sin Mercado Pago' );
$S::store( array( 'charger' => 'preapproval' ) ); with_token();

// ── 26. Revisión final 8 y el enlace al VENCIMIENTO sin credenciales ─────────────────────────────────────────────────
// Decisión (coordinador, con la regla del dueño): sin credenciales, el enlace sale al llegar el vencimiento (no en la fecha
// de cobro de Mercado Pago), con un recordatorio antes de suspender; un cobro posterior de ese periodo se reembolsa solo.
$z8 = buy( 72, 'vencimiento8.com' ); $S::activate( $z8, array( 'main' => mp_token() ) ); $idz8 = $S::sub( $z8, 'main' )['id'];
$ez8 = time() + 5 * DAY_IN_SECONDS; $P::svc_set( $z8, array( 'expires' => $ez8, 'domain_expires' => $ez8 ) ); setsub( $z8, 'main', array( 'first_due' => $ez8 ) );
no_token(); $GLOBALS['mails'] = array(); $GLOBALS['queue'] = array();
$P::daily( time() );
$before_due = ! preg_grep( '/Paga tu renovación: vencimiento8\.com/', subjects( 'ana@vencimiento8.com' ) );
$ez8 = time() - HOUR_IN_SECONDS; $P::svc_set( $z8, array( 'expires' => $ez8, 'domain_expires' => $ez8 ) ); setsub( $z8, 'main', array( 'first_due' => $ez8 ) );
$P::daily( time() );
$at_due = preg_grep( '/Paga tu renovación: vencimiento8\.com/', subjects( 'ana@vencimiento8.com' ) );
$fb8 = $S::fallback_of( $z8, 'main' );
$S::hold( false, $z8, (int) $fb8['at'] + 6 * DAY_IN_SECONDS );
$S::hold( false, $z8, (int) $fb8['at'] + 6 * DAY_IN_SECONDS + 60 );
$rem = array_values( preg_grep( '/Recordatorio: paga tu renovación: vencimiento8\.com/', subjects( 'ana@vencimiento8.com' ) ) );
$apz8 = mp_ap( $idz8, 'approved', 'processed', null, time() - 12 * DAY_IN_SECONDS );
$o8 = $P::renewal_order( $z8 ); $o8->update_status( 'processing' ); digi_run_queue( true, 300 );
$GLOBALS['mp']['refunds'] = array();
with_token(); $S::daily(); digi_run_queue( true, 3000 );
check( $before_due && $at_due && 1 === count( $rem ) && in_array( (string) $GLOBALS['mp']['ap'][ $apz8 ]['payment']['id'], $GLOBALS['mp']['refunds'], true ), 'Sin credenciales, el enlace sale al llegar el vencimiento (no antes), hay UN recordatorio antes de suspender, y el cobro de Mercado Pago de ese periodo pagado por enlace se reembolsa al volver' );
// 1: lo que cobra una suscripción reemplazada se concilia antes de cancelarla.
$q8 = buy( 72, 'reemplazada8.com' ); $S::activate( $q8, array( 'main' => mp_token() ) ); $idq8 = $S::sub( $q8, 'main' )['id']; $eq8 = (int) $P::svc( $q8, 'expires' );
no_token(); $S::detach( $q8 ); with_token();
$keep8 = $GLOBALS['mp']['pre'][ $idq8 ]; unset( $GLOBALS['mp']['pre'][ $idq8 ] );
$S::activate( $q8, array( 'main' => mp_token() ) );
$GLOBALS['mp']['pre'][ $idq8 ] = $keep8;
$apq8 = mp_ap( $idq8, 'approved', 'processed', null, $eq8 - 12 * DAY_IN_SECONDS );
$GLOBALS['mp']['refunds'] = array();
$S::hourly(); digi_run_queue( true, 3000 ); $S::daily(); digi_run_queue( true, 3000 );
check( $S::claimed( (string) $apq8 ) && 'canceled' === $GLOBALS['mp']['pre'][ $idq8 ]['status'] && ( near( (int) $P::svc( $q8, 'expires' ), strtotime( '+1 year', $eq8 ) ) || in_array( (string) $GLOBALS['mp']['ap'][ $apq8 ]['payment']['id'], $GLOBALS['mp']['refunds'], true ) ), '1: el cobro de una suscripción reemplazada se concilia (se aplica o se reembolsa) antes de cancelarla' );
// Pasarela de nuevo (sin credenciales de Mercado Pago).
no_token(); $S::store( array( 'charger' => 'wc:fakepay' ) ); $GLOBALS['fakepay'] = array( 'ok' => true, 'calls' => array(), 'mode' => '' );
// 3: una pasarela sin probar sólo se ofrece a quien administra la tienda; marcada «probada», a todos.
$g8 = buy( 72, 'gate8.com' ); $GLOBALS['user_id'] = 7;
$GLOBALS['caps'] = array( 'read' );
ob_start(); $S::account_page(); $pg8 = ob_get_clean();
$rg8 = $S::account_action( new Digi_Test_REST_Request( array( 'service' => $g8, 'op' => 'activate', 'tokens' => array( 'main' => '501' ) ) ) );
$inv8 = $S::inviting();
unset( $GLOBALS['caps'] );
$S::store( array( 'wc_tested' => 1 ) );
$GLOBALS['caps'] = array( 'read' );
$rg8b = $S::account_action( new Digi_Test_REST_Request( array( 'service' => $g8, 'op' => 'activate', 'tokens' => array( 'main' => '501' ) ) ) );
unset( $GLOBALS['caps'] );
check( $S::test_gate() === false && 403 === $rg8->status && ! $inv8 && false === strpos( $pg8, 'data-op="activate">Activar renovación automática' ) && 200 === $rg8b->status && $S::inviting(), '3: una pasarela sin marcar como probada sólo se ofrece a administradores y sin invitaciones; marcada, a todos' );
// 6: el botón «sólo en el sitio» no aparece en suscripciones de pasarela.
ob_start(); $S::admin_buttons( $g8 ); $bt8 = ob_get_clean();
check( false === strpos( $bt8, 'sólo en el sitio' ) && ! $S::detach( $g8 ), '6: «Pasar a pago con enlace (sólo en el sitio)» no se ofrece ni separa suscripciones de pasarela' );
// 4: con pasarela y sin credenciales de Mercado Pago, un cambio de tarifa se avisa.
$GLOBALS['mails'] = array();
update_post_meta( 20, '_digitalisimo_precio_renovacion', '609' );
$S::store_cycle( $g8 ); $S::daily();
update_post_meta( 20, '_digitalisimo_precio_renovacion', '509' );
check( preg_grep( '/Cambio en el monto de tu renovación: gate8\.com/', subjects( 'ana@gate8.com' ) ), '4: con una pasarela (sin Mercado Pago) el cambio de tarifa también se avisa al cliente' );
// 2: tras un rechazo, el reintento usa el MISMO pedido (el del enlace del correo): nunca dos pedidos del mismo periodo.
$P::svc_set( $g8, array( 'expires' => time() + 11 * DAY_IN_SECONDS, 'domain_expires' => time() + 11 * DAY_IN_SECONDS ) ); setsub( $g8, 'main', array( 'first_due' => time() + 11 * DAY_IN_SECONDS, 'amount' => (float) $S::estimate( $g8, 'main' ) ) );
$eg8 = (int) $P::svc( $g8, 'expires' );
$GLOBALS['fakepay']['ok'] = false; $GLOBALS['mails'] = array();
$S::store_cycle( $g8 );
$oa = (int) $P::svc( $g8, 'renewal_order' ); $oa_o = wc_get_order( $oa );
$st_a = $oa_o ? $oa_o->get_status() : '';
$same = $P::renewal_order( $g8 ) && $oa === $P::renewal_order( $g8 )->get_id();
setsub( $g8, 'main', array( 'tries' => array( 'cycle' => $eg8, 'n' => 1, 'last' => time() - DAY_IN_SECONDS, 'order' => $oa ) ) );
$GLOBALS['fakepay']['ok'] = true;
$S::store_cycle( $g8 ); digi_run_queue( true, 300 );
$calls8 = array_column( $GLOBALS['fakepay']['calls'], 1 );
check( 'pending' === $st_a && $same && 2 === count( array_filter( $calls8, function ( $c ) use ( $oa ) { return $oa === $c; } ) ) && near( (int) $P::svc( $g8, 'expires' ), strtotime( '+1 year', $eg8 ) ), '2: tras un rechazo el pedido sigue «pendiente» (el del enlace) y el reintento cobra ese mismo pedido' );
// 2: si se pagan dos pedidos del mismo periodo, el segundo no extiende y se avisa para reembolsar.
$d8 = buy( 72, 'doble8.com' );
$ed8 = (int) $P::svc( $d8, 'expires' );
$P::svc_set( $d8, array( 'expires' => time() + 20 * DAY_IN_SECONDS, 'domain_expires' => time() + 20 * DAY_IN_SECONDS ) ); $ed8 = (int) $P::svc( $d8, 'expires' );
$oA = $P::renewal_order( $d8 ); $P::svc_set( $d8, array( 'renewal_order' => 0 ) ); $oB = $P::renewal_order( $d8 );
$GLOBALS['mails'] = array();
$oA->payment_complete( 'pagoA' ); digi_run_queue( true, 300 );
$after_a = (int) $P::svc( $d8, 'expires' );
$oB->payment_complete( 'pagoB' ); digi_run_queue( true, 300 );
check( $oA->get_id() !== $oB->get_id() && near( $after_a, strtotime( '+1 year', $ed8 ) ) && $after_a === (int) $P::svc( $d8, 'expires' ) && admin_mail( 'pago duplicado' ), '2: dos pedidos pagados del mismo periodo no extienden dos veces: el segundo se detiene y se avisa para reembolsar' );
// Sospechados de la pasarela: candado, asíncrona «en espera», excepción tras cobrar y copia en la MISMA dirección.
$h8 = buy( 72, 'asinc8.com' ); $S::activate( $h8, array( 'main' => '501' ) );
$P::svc_set( $h8, array( 'expires' => time() + 11 * DAY_IN_SECONDS, 'domain_expires' => time() + 11 * DAY_IN_SECONDS ) ); setsub( $h8, 'main', array( 'first_due' => time() + 11 * DAY_IN_SECONDS ) );
add_option( 'dh_mp_lock_charge' . $h8, time() ); $nc8 = count( $GLOBALS['fakepay']['calls'] );
$S::store_cycle( $h8 ); $locked8 = $nc8 === count( $GLOBALS['fakepay']['calls'] );
delete_option( 'dh_mp_lock_charge' . $h8 );
$GLOBALS['fakepay']['mode'] = 'hold';
$S::store_cycle( $h8 );
$eh8 = (int) $P::svc( $h8, 'expires' );
setsub( $h8, 'main', array( 'tries' => array_merge( (array) $S::sub( $h8, 'main' )['tries'], array( 'last' => 0 ) ) ) );
$S::store_cycle( $h8 ); $GLOBALS['mails'] = array();
$S::store_cycle( $h8, $eh8 - 12 * DAY_IN_SECONDS + 12 * DAY_IN_SECONDS );
$hold_calls = count( $GLOBALS['fakepay']['calls'] ) - $nc8;
check( $locked8 && 1 === $hold_calls && ! preg_grep( '/Paga tu renovación/', subjects( 'ana@asinc8.com' ) ) && admin_mail( 'revisa un cobro con pasarela: asinc8.com' ), 'Pasarela: con candado no cobra dos procesos a la vez; «en espera» sin confirmar no se reintenta ni pide pagar (se avisa al dueño)' );
$GLOBALS['fakepay']['mode'] = 'throw';
$x8 = buy( 72, 'excepcion8.com' ); $S::activate( $x8, array( 'main' => '501' ) );
$P::svc_set( $x8, array( 'expires' => time() + 11 * DAY_IN_SECONDS, 'domain_expires' => time() + 11 * DAY_IN_SECONDS ) ); setsub( $x8, 'main', array( 'first_due' => time() + 11 * DAY_IN_SECONDS ) );
$nx = count( $GLOBALS['fakepay']['calls'] );
$S::store_cycle( $x8 ); setsub( $x8, 'main', array( 'tries' => array_merge( (array) $S::sub( $x8, 'main' )['tries'], array( 'last' => 0 ) ) ) ); $S::store_cycle( $x8 );
check( 1 === count( $GLOBALS['fakepay']['calls'] ) - $nx && admin_mail( 'revisa un cobro con pasarela: excepcion8.com' ), 'Pasarela: si falla a medias (excepción) no se reintenta a ciegas; se avisa al dueño' );
$GLOBALS['fakepay']['mode'] = '';
$y8 = buy( 72, 'misma-direccion8.com' ); $S::activate( $y8, array( 'main' => '501' ) );
$P::svc_set( $y8, array( 'expires' => time() + 11 * DAY_IN_SECONDS, 'domain_expires' => time() + 11 * DAY_IN_SECONDS ) ); setsub( $y8, 'main', array( 'first_due' => time() + 11 * DAY_IN_SECONDS ) );
$idf = function () { return 'otro-servidor'; };
add_filter( 'digitalisimo_hosting_install_id', $idf );
$ny = count( $GLOBALS['fakepay']['calls'] );
$S::daily(); $S::store_cycle( $y8 );
$copy8 = count( $GLOBALS['fakepay']['calls'] ) - $ny;
$_GET = array( 'page' => 'digitalisimo-hosting' ); ob_start(); $S::admin_notice(); $nt8 = ob_get_clean(); $_GET = array();
$S::store( array( 'charging_here' => 1 ) );
$S::store_cycle( $y8 ); digi_run_queue( true, 300 );
remove_filter( 'digitalisimo_hosting_install_id', $idf );
$S::store( array( 'charging_here' => 1 ) );
check( 0 === $copy8 && false !== strpos( $nt8, 'cambió de base de datos o de carpeta' ) && count( $GLOBALS['fakepay']['calls'] ) - $ny >= 1, 'Una copia en la misma dirección (otro servidor) no cobra con la pasarela hasta que el dueño marque que ésa es la que cobra' );
// Partes mezcladas: la principal con pasarela manda la suspensión aunque el dominio sea de Mercado Pago sin credenciales.
$k8 = buy( 72, 'mezclado8.com' ); $ek8 = time() - 2 * DAY_IN_SECONDS;
$P::svc_set( $k8, array( 'billing' => 'auto', 'expires' => $ek8, 'domain_expires' => $ek8 + 100 * DAY_IN_SECONDS, 'mp_subs' => array( 'main' => array( 'type' => 'wc', 'gateway' => 'fakepay', 'token' => 501, 'id' => 'wc-mezcla', 'status' => 'authorized', 'first_due' => $ek8, 'days' => 12, 'amount' => 1740, 'user' => 7 ), 'domain' => array( 'type' => 'preapproval', 'id' => '2c938084mezclamezclamezcla000001', 'status' => 'authorized', 'mode' => 'test', 'first_due' => $ek8 + 100 * DAY_IN_SECONDS, 'days' => 12, 'amount' => 590 ) ) ) );
check( $S::hold( false, $k8, time() ), 'Partes mezcladas: con la principal en una pasarela, su ventana de reintentos manda aunque el dominio sea de Mercado Pago sin credenciales' );
$S::store( array( 'charger' => 'preapproval' ) ); with_token();
// 5: tras un 401 sostenido, al corregir el token se concilia sin límite (también lo de más de 45 días).
$t8 = buy( 72, 'cuatrocientos-uno8.com' ); $S::activate( $t8, array( 'main' => mp_token() ) ); $idt8 = $S::sub( $t8, 'main' )['id'];
$et8 = time() - 38 * DAY_IN_SECONDS; $P::svc_set( $t8, array( 'expires' => $et8, 'domain_expires' => $et8 ) ); setsub( $t8, 'main', array( 'first_due' => $et8 ) );
mp_ap( $idt8, 'approved', 'processed', null, $et8 - 12 * DAY_IN_SECONDS );
delete_option( $S::NO_TOKEN_SINCE );
$GLOBALS['mp']['mode'] = 'auth'; $S::reconcile( $t8 ); $S::daily();
$stopped8 = (bool) Digitalisimo_Hosting_MercadoPago::from_settings()->stopped() && (bool) get_option( $S::NO_TOKEN_SINCE );
$GLOBALS['mp']['mode'] = ''; $S::store( array( 'unblock' => 1 ) );
$S::daily(); digi_run_queue( true, 3000 );
check( $stopped8 && near( (int) $P::svc( $t8, 'expires' ), strtotime( '+1 year', $et8 ) ), '5: tras un 401 sostenido, al corregir el token se concilia sin límite de antigüedad' );
// Un problema de red no pisa un cobro que no cuadra.
$u8 = buy( 72, 'odd-net8.com' ); $S::activate( $u8, array( 'main' => mp_token() ) ); $idu8 = $S::sub( $u8, 'main' )['id']; $eu8 = (int) $P::svc( $u8, 'expires' );
$apu8 = mp_ap( $idu8, 'approved', 'processed', null, $eu8 - 12 * DAY_IN_SECONDS );
$GLOBALS['mp']['pay'][ (string) $GLOBALS['mp']['ap'][ $apu8 ]['payment']['id'] ]['currency_id'] = 'USD';
$S::reconcile( $u8 );
$GLOBALS['mp']['timeout'] = 9999; $S::reconcile( $u8, $eu8 - 12 * DAY_IN_SECONDS + 12 * DAY_IN_SECONDS ); $GLOBALS['mp']['timeout'] = 0;
check( 'odd' === ( $S::troubles( $u8 )['main']['kind'] ?? '' ) && ! $S::fallback_of( $u8, 'main' ), 'Un problema de red después no pisa el «cobro que no cuadra»: no se le pide pagar al cliente cobrado' );

// ── 27. Revisión final 9 ─────────────────────────────────────────────────────────────────────────────────────────
$GLOBALS['nc']['balance'] += 5000; // muchas compras de prueba: que no falte saldo en el registrador simulado
// A: alta tardía (el periodo en curso se paga con enlace) y sin credenciales: ese periodo no se retiene.
$a9 = buy( 72, 'tardia9.com' );
$ea9 = time() + 7 * DAY_IN_SECONDS; $P::svc_set( $a9, array( 'expires' => $ea9, 'domain_expires' => $ea9 ) );
$S::activate( $a9, array( 'main' => mp_token() ) );
$late = (int) ( $S::sub( $a9, 'main' )['first_due'] ?? 0 ) > $ea9 + 2 * DAY_IN_SECONDS;
no_token(); $GLOBALS['mails'] = array(); $GLOBALS['queue'] = array();
$P::daily( time() );
$notice9 = preg_grep( '/vence en/', subjects( 'ana@tardia9.com' ) );
$GLOBALS['queue'] = array(); $P::daily( $ea9 + 9 * DAY_IN_SECONDS );
with_token();
check( $late && $notice9 && sus_of( $a9 ), 'A: con un alta tardía y sin credenciales, el periodo en curso (que no cobra Mercado Pago) recibe sus avisos con enlace y se suspende como siempre' );
// B: Mercado Pago cobra, su renovación sigue en cola y el dueño registra el pago a mano: no se reembolsa solo.
$b9 = buy( 72, 'manual-cola9.com' ); $S::activate( $b9, array( 'main' => mp_token() ) ); $idb9 = $S::sub( $b9, 'main' )['id']; $eb9 = (int) $P::svc( $b9, 'expires' );
$apb9 = mp_ap( $idb9, 'approved', 'processed', null, $eb9 - 12 * DAY_IN_SECONDS );
$GLOBALS['queue'] = array();
$S::process_ap_id( $apb9 );
$held_q = $GLOBALS['queue']; $GLOBALS['queue'] = array();
$_POST = array(); $mb9 = $P::manual_payment( $b9, array( 'months' => 12, 'method' => 'transfer', 'key' => 'kb9' ) );
$GLOBALS['queue'] = array_merge( $GLOBALS['queue'], $held_q );
$GLOBALS['mp']['refunds'] = array(); $GLOBALS['mails'] = array();
digi_run_queue( true, 300 );
check( ! is_wp_error( $mb9 ) && ! in_array( (string) $GLOBALS['mp']['ap'][ $apb9 ]['payment']['id'], $GLOBALS['mp']['refunds'], true ) && near( (int) $P::svc( $b9, 'expires' ), strtotime( '+1 year', $eb9 ) ) && admin_mail( 'revisa un pago y un pago manual del mismo periodo: manual-cola9.com' ), 'B: si el periodo lo extendió un pago manual, el cobro automático del mismo periodo no se reembolsa solo: se avisa al dueño' );
// C: con pasarela, una instalación que no es la que cobra: correo URGENTE diario, no ofrece altas ni promete cargos.
$S::store( array( 'charger' => 'wc:fakepay', 'wc_tested' => 1 ) );
$c9 = buy( 72, 'instalacion9.com' ); $S::activate( $c9, array( 'main' => '501' ) );
$idf9 = function () { return 'otra-base-de-datos'; };
add_filter( 'digitalisimo_hosting_install_id', $idf9 );
$GLOBALS['mails'] = array(); delete_option( 'digitalisimo_hosting_mp_install_alert' );
$S::daily(); $S::daily();
$urg9 = array_values( array_filter( mails_to( 'admin@tienda.test' ), function ( $m ) { return false !== strpos( $m['subject'], 'la pasarela no está cobrando' ); } ) );
$v9 = $S::view( $c9 ); $on9 = $S::on();
$S::store( array( 'charger' => 'preapproval' ) );
ob_start(); $S::settings_section(); $hs9 = ob_get_clean();
$S::store( array( 'charger' => 'wc:fakepay' ) );
remove_filter( 'digitalisimo_hosting_install_id', $idf9 );
check( 1 === count( $urg9 ) && false !== strpos( $urg9[0]['subject'], 'URGENTE' ) && ! $on9 && false === strpos( $v9['billing_text'], 'Próximo cargo' ) && false !== strpos( $hs9, 'Esta instalación es la que cobra con la pasarela' ), 'C: si esta instalación no es la que cobra: correo URGENTE diario, sin altas nuevas, Mi cuenta no promete un cargo y la casilla aparece aunque el cobrador haya vuelto a Mercado Pago' );
// D: con pasarela, el aviso anuncia el total real del pedido y la fecha correcta cuando la tarifa cambia con el pedido ya fijo.
digi_run_queue( true, 3000 ); // la cola acumulada de las pruebas anteriores, para que la compra se aprovisione
$d9 = buy( 72, 'monto-real9.com' ); $S::activate( $d9, array( 'main' => '501' ) );
$ed9 = time() + 35 * DAY_IN_SECONDS; $P::svc_set( $d9, array( 'expires' => $ed9, 'domain_expires' => $ed9 ) ); setsub( $d9, 'main', array( 'first_due' => $ed9 ) );
$od9 = $P::renewal_order( $d9 ); $tot9 = round( (float) $od9->get_total(), 2 );
update_post_meta( 20, '_digitalisimo_precio_renovacion', '709' );
$GLOBALS['mails'] = array();
$S::store_cycle( $d9 );
$S::pre_send( null, $od9, $d9, '30', 'hosting', $ed9 );
update_post_meta( 20, '_digitalisimo_precio_renovacion', '509' );
$chg9 = array_values( array_filter( mails_to( 'ana@monto-real9.com' ), function ( $m ) { return 0 === strpos( $m['subject'], 'Cambio en el monto' ); } ) );
$nx9 = array_values( array_filter( mails_to( 'ana@monto-real9.com' ), function ( $m ) { return 0 === strpos( $m['subject'], 'Próximo cargo' ); } ) );
check( $chg9 && false !== strpos( $chg9[0]['body'], 'el cargo de este periodo sigue siendo de ' . $S::money( $tot9 ) ) && $nx9 && false !== strpos( $nx9[0]['body'], $S::money( $tot9 ) ), 'D: con pasarela, si la tarifa cambia con el pedido del periodo ya fijo, el correo dice que este cargo sigue igual y el «Próximo cargo» anuncia el total real del pedido' );
// La pasarela en su modo de prueba (sandbox): no se puede marcar «probada» y sigue sólo para administradores.
$S::store( array( 'wc_tested' => 0 ) );
$sbf = function () { return true; };
add_filter( 'digitalisimo_hosting_gateway_sandbox', $sbf );
$S::store( array( 'wc_tested' => 1 ) );
ob_start(); $S::settings_section(); $hsb = ob_get_clean();
$gate_sb = $S::test_gate();
remove_filter( 'digitalisimo_hosting_gateway_sandbox', $sbf );
check( $gate_sb && empty( $S::settings()['wc_tested']['fakepay'] ) && false !== strpos( $hsb, 'modo de prueba (sandbox)' ), 'Con la pasarela en su modo de prueba no se puede marcar como probada (sigue sólo para administradores) y los ajustes lo advierten' );
$S::store( array( 'charger' => 'preapproval' ) ); with_token();
// Con 401 sostenido también: el enlace al vencer y un recordatorio antes de suspender.
$e9 = buy( 72, 'cuatrocientos-uno9.com' ); $S::activate( $e9, array( 'main' => mp_token() ) );
$ee9 = time() - HOUR_IN_SECONDS; $P::svc_set( $e9, array( 'expires' => $ee9, 'domain_expires' => $ee9 ) ); setsub( $e9, 'main', array( 'first_due' => $ee9 ) );
$GLOBALS['mails'] = array(); $GLOBALS['queue'] = array(); $GLOBALS['mp']['mode'] = 'auth'; $S::reconcile( $e9 );
$P::daily( time() );
$fb9 = $S::fallback_of( $e9, 'main' );
$S::hold( false, $e9, (int) ( $fb9['at'] ?? time() ) + 6 * DAY_IN_SECONDS );
$GLOBALS['mp']['mode'] = ''; $S::store( array( 'unblock' => 1 ) );
check( preg_grep( '/Paga tu renovación: cuatrocientos-uno9\.com/', subjects( 'ana@cuatrocientos-uno9.com' ) ) && preg_grep( '/Recordatorio: paga tu renovación: cuatrocientos-uno9\.com/', subjects( 'ana@cuatrocientos-uno9.com' ) ) && ! sus_of( $e9 ), 'Con un 401 sostenido, el enlace sale al vencer y hay un recordatorio antes de suspender (como sin credenciales) · ' . json_encode( array( subjects( 'ana@cuatrocientos-uno9.com' ), count( sus_of( $e9 ) ), $fb9, $S::troubles( $e9 ), array_slice( (array) $P::svc( $e9, 'log' ), -4 ) ), JSON_UNESCAPED_UNICODE ) );

echo "OK: renovación automática con Mercado Pago ({$GLOBALS['checks']} comprobaciones)\n";
