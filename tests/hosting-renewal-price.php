<?php
// Precio de renovación propio del dominio (pedido del propietario del 2026-11-27: «nunca debo perderle a las renovaciones;
// deben incrementar como los proveedores con mi utilidad»), con Webuzo, Namecheap y el tipo de cambio simulados.
//
// El monitor de costos escribe a diario en cada producto de dominio la meta `_digitalisimo_precio_renovacion` (costo de
// renovación del registrador + utilidad, con la misma base que el precio del producto). Antes la renovación se cobraba
// SIEMPRE al precio del producto (el del primer año). Aquí:
//   1. la meta se lee bien (vacía, 0 o con texto = sin precio propio; la variación hereda la del producto);
//   2. la orden de renovación cobra el dominio a su precio de renovación: servicio con hosting y dominio, sólo dominio,
//      un dominio extra de un pedido con varios y el pedido sólo del dominio de un plan trianual; sin meta, el precio del
//      producto, como siempre;
//   3. el freno de pérdida usa lo que se cobró: con la meta la renovación pasa; sin ella (precio bajo) se detiene;
//   4. un pedido de renovación sin pagar se pone al día antes del aviso de 7 días; uno en espera o pagado no cambia;
//   5. los avisos de 30 y 7 días dicen el precio («$450/año»);
//   6. el buscador («Renueva a $X/año»), la línea del carrito y la del pedido muestran el precio de renovación, con o sin
//      IVA según los ajustes de impuestos de WooCommerce (incl / excl); se cobra siempre sin IVA.
// Uso: php tests/hosting-renewal-price.php
require __DIR__ . '/fixtures/hosting-wp.php';
$P = 'Digitalisimo_Hosting_Provisioning'; $Pr = 'Digitalisimo_Hosting_Products';
/** Como WooCommerce con precios capturados sin IVA: con «incl» en el contexto (shop o cart) suma el 16 %. */
function wc_get_price_to_display( $p, $a = array() ) { $price = (float) ( $a['price'] ?? $p->get_price() ); $ctx = 'cart' === ( $a['display_context'] ?? 'shop' ) ? 'cart' : 'shop'; return 'incl' === get_option( 'woocommerce_tax_display_' . $ctx, 'excl' ) ? round( $price * 1.16, 2 ) : $price; }
function wc_get_price_excluding_tax( $p, $a = array() ) { return (float) ( $a['price'] ?? $p->get_price() ) * (int) ( $a['qty'] ?? 1 ); }
function mails_to( $to ) { return array_values( array_filter( $GLOBALS['mails'], function ( $m ) use ( $to ) { return $m['to'] === $to; } ) ); }
function line_ids( $order ) { return array_map( function ( $i ) { return (int) ( $i->get_variation_id() ?: $i->get_product_id() ); }, array_values( $order->get_items() ) ); }
function line_total( $order, $pid ) { foreach ( $order->get_items() as $i ) if ( (int) ( $i->get_variation_id() ?: $i->get_product_id() ) === $pid ) return (float) $i->get_total(); return null; }
function renewal_meta( $pid, $v ) { update_post_meta( $pid, '_digitalisimo_precio_renovacion', $v ); }
/** Compra pagada: $lines = array( array( pid, dominio o '' ) ); devuelve el servicio principal. */
function buy( array $lines, $email ) {
	$items = array();
	foreach ( $lines as $l ) $items[] = new Digi_Test_Item( $l[0], 'Línea ' . $l[0], 1, '' !== $l[1] ? array( 'Dominio' => $l[1] ) : array() );
	$o = digi_order( $items, array( 'email' => $email ) );
	$o->update_status( 'processing' ); digi_run_queue();
	check( 'completed' === $o->get_status(), 'El pedido de ' . $email . ' se entrega: ' . $o->get_status() . ' ' . implode( ' | ', $o->notes ) );
	return (int) $o->get_meta( '_digitalisimo_service' );
}
function service_of( $domain ) { foreach ( Digitalisimo_Hosting_Provisioning::services() as $sid ) if ( Digitalisimo_Hosting_Provisioning::svc( $sid, 'domain' ) === $domain ) return (int) $sid; return 0; }

digi_servers_reset();
$GLOBALS['nc']['balance'] = 900;
digi_store_settings( array( 'grace_days' => 7 ) );

// ── 2 y 5. Hosting + dominio, mismo vencimiento: la renovación cobra el dominio a su precio de renovación ────────────
renewal_meta( 20, '450' );
$s = buy( array( array( 14693, '' ), array( 20, 'combo.com' ) ), 'ana@combo.com' );
$exp = (int) $P::svc( $s, 'expires' );
$GLOBALS['mails'] = array();
$P::check_service( $s, $exp - 29 * DAY_IN_SECONDS, 7 );
$r = wc_get_order( (int) $P::svc( $s, 'renewal_order' ) );
$r->method = ''; // como WooCommerce: un pedido de renovación nace sin forma de pago
check( $r && array( 14693, 20 ) === line_ids( $r ), 'Hosting + dominio: un pedido de renovación con el plan y el dominio' );
check( 450.0 === line_total( $r, 20 ), 'Hosting + dominio: el dominio se cobra a su precio de renovación (450), no al del producto (300): ' . var_export( line_total( $r, 20 ), true ) );
check( 970.0 === line_total( $r, 14693 ) && 1420.0 === (float) $r->total, 'El plan sigue a su precio y el total suma la renovación del dominio (970 + 450)' );
$m = mails_to( 'ana@combo.com' );
check( 1 === count( $m ) && false !== strpos( $m[0]['body'], 'El dominio renueva a $450/año' ), 'Aviso de 30 días: dice el precio de renovación del dominio («$450/año»)' );
// 4. Antes del aviso de 7 días el monitor subió el precio: el pedido sin pagar se pone al día.
renewal_meta( 20, '520' );
$P::check_service( $s, $exp - 6 * DAY_IN_SECONDS, 7 );
check( 520.0 === line_total( $r, 20 ) && false !== strpos( implode( ' ', $r->notes ), 'cambió de 450.00 a 520.00' ), 'Aviso de 7 días: el pedido sin pagar cobra el precio de renovación de hoy (450 → 520), con nota' );
$m = mails_to( 'ana@combo.com' );
check( 2 === count( $m ) && false !== strpos( $m[1]['body'], '$520/año' ), 'Aviso de 7 días: dice el precio nuevo («$520/año»)' );
$r->method = 'stripe'; $r->update_status( 'processing' ); digi_run_queue();
check( 'completed' === $r->get_status() && $P::domain_due( $s ) > $exp + 300 * DAY_IN_SECONDS, 'Pagado, hosting y dominio quedan renovados' );

// ── 2. Sólo el dominio ──────────────────────────────────────────────────────────────────────────────────────────
renewal_meta( 20, '450' );
$s = buy( array( array( 20, 'solo.com' ) ), 'ana@solo.com' );
$exp = (int) $P::svc( $s, 'expires' );
$P::check_service( $s, $exp - 29 * DAY_IN_SECONDS, 7 );
$r = wc_get_order( (int) $P::svc( $s, 'renewal_order' ) );
check( $r && array( 20 ) === line_ids( $r ) && 450.0 === line_total( $r, 20 ) && 450.0 === (float) $r->total, 'Sólo el dominio: la renovación cobra 450 (su precio de renovación), no 300: ' . var_export( $r ? line_total( $r, 20 ) : null, true ) );
check( 'solo.com' === $r->get_items()[0]->get_meta( 'Dominio' ), 'La línea sigue diciendo qué dominio renueva' );
$m = mails_to( 'ana@solo.com' );
check( $m && false !== strpos( end( $m )['body'], 'paga su renovación por un año ($450/año)' ), 'Aviso del dominio solo: «paga su renovación por un año ($450/año)»' );
// Un pedido en espera (transferencia bancaria sin confirmar) no cambia aunque el precio cambie.
$r->method = 'bacs'; $r->status = 'on-hold';
renewal_meta( 20, '610' );
$P::check_service( $s, $exp - 6 * DAY_IN_SECONDS, 7 );
check( 450.0 === line_total( $r, 20 ), 'Un pedido de renovación en espera (ya se está pagando) no cambia de precio' );

// ── 2. Dominio extra de un pedido con varios ────────────────────────────────────────────────────────────────────
renewal_meta( 20, '450' ); renewal_meta( 21, '800' );
$s = buy( array( array( 14693, '' ), array( 20, 'principal.com' ), array( 21, 'extra.mx' ) ), 'ana@principal.com' );
$x = service_of( 'extra.mx' );
check( $x && $x !== $s && $P::is_extra( $x ), 'El dominio extra tiene su propio servicio' );
$xe = (int) $P::svc( $x, 'expires' );
$P::check_service( $x, $xe - 29 * DAY_IN_SECONDS, 7 );
$r = wc_get_order( (int) $P::svc( $x, 'renewal_order' ) );
check( $r && array( 21 ) === line_ids( $r ) && 800.0 === line_total( $r, 21 ), 'Dominio extra: su renovación cobra 800 (precio de renovación del .mx), no 600: ' . var_export( $r ? line_total( $r, 21 ) : null, true ) );

// ── 2. Pedido sólo del dominio de un plan trianual (vence en otra fecha que el hosting) ─────────────────────────────
digi_variable( 70, 'Plan Nube', array( 73 => array( 'Trianual', 3900, array( '_digitalisimo_hosting_period' => 36 ) ) ), array( '_digitalisimo_hosting_type' => 'hosting', '_digitalisimo_webuzo_plan' => 'digitalisimo_starter', '_digitalisimo_hosting_period' => 12 ) );
$s = buy( array( array( 73, '' ), array( 20, 'tres.com' ) ), 'ana@tres.com' );
$dd = $P::domain_due( $s );
$P::check_service( $s, $dd - 29 * DAY_IN_SECONDS, 7 );
$dr = wc_get_order( (int) $P::svc( $s, 'domain_renewal_order' ) );
$dr->method = '';
check( $dr && array( 20 ) === line_ids( $dr ) && 450.0 === line_total( $dr, 20 ), 'Trianual: el pedido sólo del dominio cobra su precio de renovación (450)' );
$m = mails_to( 'ana@tres.com' );
check( $m && false !== strpos( end( $m )['body'], '($450/año)' ), 'Trianual: el aviso del dominio dice «$450/año»' );
renewal_meta( 20, '470' );
$P::check_service( $s, $dd - 6 * DAY_IN_SECONDS, 7 );
check( 470.0 === line_total( $dr, 20 ), 'Trianual: antes del aviso de 7 días, el pedido del dominio sin pagar se pone al día (470)' );

// ── 3. El freno de pérdida con el precio de renovación ──────────────────────────────────────────────────────────
// Renovar un .com cuesta ahora 40.18 USD (≈ 750 MXN): a 300 se perdería; a 900 deja el margen mínimo.
$GLOBALS['nc']['price']['com'] = array( 'REGISTER' => 11.28, 'RENEW' => 40.0, 'extra' => 0.18 );
renewal_meta( 20, '' );
$s = buy( array( array( 14693, '' ), array( 20, 'sinmeta.com' ) ), 'ana@sinmeta.com' );
$exp = (int) $P::svc( $s, 'expires' );
$P::check_service( $s, $exp - 29 * DAY_IN_SECONDS, 7 );
$r = wc_get_order( (int) $P::svc( $s, 'renewal_order' ) );
check( 300.0 === line_total( $r, 20 ), 'Sin meta: la renovación cobra el precio del producto (300), como siempre' );
$renews = digi_nc_count( 'namecheap.domains.renew' );
$r->update_status( 'processing' ); digi_run_queue();
check( $renews === digi_nc_count( 'namecheap.domains.renew' ) && false !== strpos( implode( ' ', $r->notes ), 'No se hizo para no perder' ), 'Sin meta y con el costo arriba: el freno de pérdida detiene la renovación del dominio (no se renueva con pérdida)' );
renewal_meta( 20, '900' );
$s = buy( array( array( 14693, '' ), array( 20, 'conmeta.com' ) ), 'ana@conmeta.com' );
$exp = (int) $P::svc( $s, 'expires' );
$P::check_service( $s, $exp - 29 * DAY_IN_SECONDS, 7 );
$r = wc_get_order( (int) $P::svc( $s, 'renewal_order' ) );
check( 900.0 === line_total( $r, 20 ), 'Con meta: la renovación cobra 900' );
$renews = digi_nc_count( 'namecheap.domains.renew' );
$r->update_status( 'processing' ); digi_run_queue();
check( $renews + 1 === digi_nc_count( 'namecheap.domains.renew' ) && 'completed' === $r->get_status(), 'Con meta: lo cobrado (900) cubre el costo de renovación y el freno deja renovar: ' . $r->get_status() . ' ' . implode( ' | ', $r->notes ) );
$GLOBALS['nc']['price']['com'] = 11.28;

// ── 6. Buscador, carrito y pedido ───────────────────────────────────────────────────────────────────────────────
renewal_meta( 20, '450' );
$line = array( 'key' => 'k1', 'product_id' => 20, 'quantity' => 1, 'digitalisimo_domain' => 'micarrito.com' );
$pr = Digitalisimo_Hosting_Finder::prices( 20 );
check( '$300' === $pr['price_text'] && '$450' === $pr['renewal_text'], 'Buscador: primer año $300 y «Renueva a $450/año» (su precio de renovación): ' . json_encode( $pr ) );
check( false !== strpos( file_get_contents( __DIR__ . '/../digitalisimo-hosting/assets/finder.js' ), 'Renueva a ${r.renewal_text}/año' ), 'Buscador: el texto es «Renueva a $X/año»' );
// Impuestos al mostrar (pedido del propietario del 2026-11-27: «muestra el monto final»). digitalisimo.lat captura sin IVA y
// muestra con IVA (woocommerce_tax_display_shop y _cart = incl): el buscador, el carrito y el pedido dicen 450 + 16 % = 522;
// con «excl», 450. Se cobra siempre 450 sin IVA en la línea (el IVA lo suma WooCommerce al pagar).
class WC_Tax { public static function get_rates( $class = '' ) { return array( 1 => array( 'rate' => 16 ) ); } public static function calc_tax( $price, $rates, $incl = false ) { return array( 1 => round( $price * 0.16, 2 ) ); } }
update_option( 'woocommerce_tax_display_shop', 'incl' ); update_option( 'woocommerce_tax_display_cart', 'incl' );
$pr = Digitalisimo_Hosting_Finder::prices( 20 );
check( '$348' === $pr['price_text'] && '$522' === $pr['renewal_text'], 'Con «incl»: el buscador dice primer año $348 y «Renueva a $522/año» (con IVA): ' . json_encode( $pr ) );
$rows = Digitalisimo_Hosting::cart_item_data( array(), $line );
$it = new Digi_Test_Item( 20, 'Dominio .com' ); Digitalisimo_Hosting::order_item_domain( $it, 'k1', $line, null );
check( '$522/año' === ( $rows[1]['value'] ?? '' ) && '$522/año' === $it->get_meta( 'Precio de renovación hoy' ) && 450.0 === $Pr::renewal_charge( 20 ), 'Con «incl»: el carrito y el pedido dicen «Renovación: $522/año»; se cobra 450 sin IVA' );
update_option( 'woocommerce_tax_display_shop', 'excl' ); update_option( 'woocommerce_tax_display_cart', 'excl' );
$rows = Digitalisimo_Hosting::cart_item_data( array(), $line );
check( '$450' === Digitalisimo_Hosting_Finder::prices( 20 )['renewal_text'] && '$450/año' === ( $rows[1]['value'] ?? '' ), 'Con «excl»: el buscador y el carrito dicen $450 (sin IVA)' );
update_option( 'woocommerce_tax_display_shop', 'incl' ); update_option( 'woocommerce_tax_display_cart', 'excl' );
$rows = Digitalisimo_Hosting::cart_item_data( array(), $line );
check( '$522' === Digitalisimo_Hosting_Finder::prices( 20 )['renewal_text'] && '$450/año' === ( $rows[1]['value'] ?? '' ), 'Cada contexto con su ajuste: el buscador (tienda, incl) $522 y el carrito (excl) $450' );
// Una tienda que captura CON IVA: la meta sigue siendo sin IVA (se suma el IVA al mostrar, nunca se cobra de menos).
update_option( 'woocommerce_prices_include_tax', 'yes' ); update_option( 'woocommerce_tax_display_cart', 'incl' );
$rows = Digitalisimo_Hosting::cart_item_data( array(), $line );
check( '$522/año' === ( $rows[1]['value'] ?? '' ) && 450.0 === $Pr::renewal_charge( 20 ), 'Tienda que captura con IVA: muestra $522/año y cobra 450 sin IVA' );
update_option( 'woocommerce_prices_include_tax', 'no' ); update_option( 'woocommerce_tax_display_shop', 'excl' ); update_option( 'woocommerce_tax_display_cart', 'excl' );
// Los avisos de 30 y 7 días, en los dos modos (el IVA de la línea lo calcula WooCommerce).
$GLOBALS['tax_rate'] = 0.16;
foreach ( array( 'incl' => '$522/año', 'excl' => '$450/año' ) as $mode => $want ) {
	update_option( 'woocommerce_tax_display_cart', $mode );
	$sv = buy( array( array( 20, 'aviso-' . $mode . '.com' ) ), 'ana@aviso-' . $mode . '.com' );
	$P::check_service( $sv, (int) $P::svc( $sv, 'expires' ) - 29 * DAY_IN_SECONDS, 7 );
	$m = mails_to( 'ana@aviso-' . $mode . '.com' );
	check( $m && false !== strpos( end( $m )['body'], '(' . $want . ')' ), 'Aviso de 30 días con «' . $mode . '»: dice ' . $want );
}
$GLOBALS['tax_rate'] = 0; update_option( 'woocommerce_tax_display_cart', 'excl' );
renewal_meta( 20, '' );
$pr = Digitalisimo_Hosting_Finder::prices( 20 );
check( '$300' === $pr['renewal_text'], 'Buscador sin meta: renueva al precio del producto, como siempre' );
renewal_meta( 20, '450' );
$shown = Digitalisimo_Hosting::cart_item_data( array(), $line );
check( 2 === count( $shown ) && 'Dominio' === $shown[0]['name'] && 'micarrito.com' === $shown[0]['value'] && 'Renovación' === $shown[1]['name'] && '$450/año' === $shown[1]['value'], 'Carrito: bajo el dominio, «Renovación: $450/año»: ' . json_encode( $shown ) );
digi_product( 50, 'Transferencia', 250 ); digi_domain( 50, '*', 'transfer' );
$shown = Digitalisimo_Hosting::cart_item_data( array(), array( 'key' => 'k2', 'product_id' => 50, 'quantity' => 1, 'digitalisimo_domain' => 'traigo.com' ) );
check( 'Dominio a transferir' === $shown[0]['name'] && '$450/año' === ( $shown[1]['value'] ?? '' ), 'Carrito: una transferencia muestra la renovación del .com (con lo que se renueva después)' );
$item = new Digi_Test_Item( 20, 'Dominio .com' );
Digitalisimo_Hosting::order_item_domain( $item, 'k1', $line, null );
check( 'micarrito.com' === $item->get_meta( 'Dominio' ) && '$450/año' === $item->get_meta( 'Precio de renovación hoy' ), 'Pedido: la línea del dominio guarda «Precio de renovación hoy: $450/año»' );
renewal_meta( 20, '' );
check( 1 === count( Digitalisimo_Hosting::cart_item_data( array(), $line ) ), 'Sin meta, el carrito no inventa un precio de renovación' );

// ── 1. La meta (al final: en el código viejo fallan antes las de dinero) ───────────────────────────────────────
foreach ( array( '' => null, '0' => null, '0.00' => null, 'abc' => null, '1,220' => null, '-5' => null, '1220' => 1220.0, '1220.50' => 1220.5, ' 450 ' => 450.0 ) as $raw => $want ) {
	renewal_meta( 20, (string) $raw );
	check( $want === $Pr::renewal_price( 20 ), 'Meta «' . $raw . '» → ' . var_export( $want, true ) . ' (no se adivina una coma de miles ni un texto)' );
}
digi_variable( 80, 'Dominio .net', array( 81 => array( 'Anual', 280 ), 82 => array( 'Promo', 250, array( '_digitalisimo_precio_renovacion' => '330' ) ) ), array( '_digitalisimo_hosting_type' => 'domain', '_digitalisimo_tld' => '.net', '_digitalisimo_precio_renovacion' => '310' ) );
check( 310.0 === $Pr::renewal_price( 81 ) && 330.0 === $Pr::renewal_price( 82 ), 'Una variación sin meta hereda la de su producto; con la suya, manda la suya' );
renewal_meta( 20, '' );

echo "Hosting, precio de renovación: {$GLOBALS['checks']} comprobaciones correctas.\n";
