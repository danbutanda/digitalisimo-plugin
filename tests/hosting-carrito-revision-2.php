<?php
// Segunda revisión crítica del carrito estilo registrador (REVISION-2.md de hosting/carrito-namecheap, 2026-11-29), sin
// WordPress:
//   N1  un «Pagar» que no llega a la pasarela (términos sin marcar) no se anota como cobrado: la renovación pagada al
//       precio nuevo se renueva; lo que la pasarela sí aceptó (ficha, Store API con éxito) se sigue anotando; lo anotado
//       que quedó de un estado revertido se borra al poner el pedido al día; «Reintentar» sale del freno cuando lo pagado
//       cubre el costo;
//   N3  la forma de pago, la transacción y la fecha de pago se releen de la BASE (tabla clásica y HPOS), no de la copia
//       en memoria;
//   N4  el código postal se exige donde WooCommerce lo muestra aunque lo marque opcional; sólo se libera donde lo oculta;
//   N5  pagar un pedido que ya existe por la Store API no valida el titular con el carrito de la sesión;
//   M1  el precio de renovación no puede ser menos de la tercera parte del precio del producto.
// Uso: php tests/hosting-carrito-revision-2.php
require __DIR__ . '/fixtures/hosting-wp.php';
$P = 'Digitalisimo_Hosting_Provisioning'; $Pr = 'Digitalisimo_Hosting_Products'; $H = 'Digitalisimo_Hosting';

$GLOBALS['notices'] = array(); $GLOBALS['logged'] = array();
function wc_add_notice( $m, $t = 'success' ) { $GLOBALS['notices'][] = array( $t, $m ); }
function get_woocommerce_currency_symbol() { return '&#36;'; }
function wc_get_price_to_display( $p, $a = array() ) { return (float) ( $a['price'] ?? $p->get_price() ); }
function line_total( $order, $pid ) { foreach ( $order->get_items() as $i ) if ( (int) ( $i->get_variation_id() ?: $i->get_product_id() ) === $pid ) return (float) $i->get_total(); return null; }
function renewal_meta( $pid, $v ) { update_post_meta( $pid, '_digitalisimo_precio_renovacion', $v ); }
function buy( array $lines, $email ) {
	$items = array();
	foreach ( $lines as $l ) $items[] = new Digi_Test_Item( $l[0], 'Línea ' . $l[0], 1, '' !== $l[1] ? array( 'Dominio' => $l[1] ) : array() );
	$o = digi_order( $items, array( 'email' => $email ) );
	$o->update_status( 'processing' ); digi_run_queue();
	return $o;
}
/** Lo que haría WooCommerce: un pedido de renovación recién creado no tiene forma de pago. */
function renewal_for( $s, $days ) { $P = 'Digitalisimo_Hosting_Provisioning'; $exp = (int) $P::svc( $s, 'expires' ); $P::check_service( $s, $exp - $days * DAY_IN_SECONDS, 7 ); $r = wc_get_order( (int) $P::svc( $s, 'renewal_order' ) ); static $seen = array(); if ( $r && ! isset( $seen[ $r->id ] ) ) { $seen[ $r->id ] = 1; $r->method = ''; } return $r; }
function sync( $order, $s ) { $m = new ReflectionMethod( 'Digitalisimo_Hosting_Provisioning', 'sync_renewal_price' ); $m->setAccessible( true ); $m->invoke( null, $order, $s ); }
function charged( $order ) { $v = $order->get_meta( '_digitalisimo_domain_charged' ); return is_array( $v ) ? array_values( array_map( 'floatval', $v ) ) : array(); }
function stopped_by_guard( $order ) { return (bool) preg_grep( '/No se hizo para no perder/', $order->notes ); }
/** El «Pagar» de la página de pago del pedido como lo hace WooCommerce: before_pay_action, la forma de pago y, si la pasarela acepta, woocommerce_payment_successful_result. */
function pay_page( $order, $method, $accepted = true ) {
	do_action( 'woocommerce_before_pay_action', $order );
	if ( '' === $method ) return; // términos sin marcar: WooCommerce regresa aquí, sin forma de pago
	$order->method = $method;
	if ( $accepted ) apply_filters( 'woocommerce_payment_successful_result', array( 'result' => 'success', 'redirect' => 'https://tienda.test/gracias/' ), $order->id );
}
class Digi_Test_Pay_Context { public $order; public function __construct( $o ) { $this->order = $o; } }
class Digi_Test_Pay_Result { private $s; public function __construct( $s ) { $this->s = $s; } public function get_status() { return $this->s; } }
add_action( 'digitalisimo_hosting_log', function ( $msg ) { $GLOBALS['logged'][] = $msg; } );

digi_servers_reset();
$GLOBALS['nc']['balance'] = 900;
digi_store_settings( array( 'grace_days' => 7, 'ask_domain' => 1, 'simplify_checkout' => 1 ) );
$cheap = 11.28; $dear = array( 'REGISTER' => 11.28, 'RENEW' => 40.0, 'extra' => 0.18 ); $dearer = array( 'REGISTER' => 11.28, 'RENEW' => 60.0, 'extra' => 0.18 );

// ── N1. El caso de la revisión (rev2/t1.php): «Pagar» sin marcar los términos, alza y pago al precio nuevo ─────────
renewal_meta( 20, '300' );
$o = buy( array( array( 14693, '' ), array( 20, 'terminos.com' ) ), 'ana@terminos.com' );
$s = (int) $o->get_meta( '_digitalisimo_service' );
$r = renewal_for( $s, 29 );
check( 300.0 === line_total( $r, 20 ), 'N1: la renovación nace con el dominio a 300' );
pay_page( $r, '' );
check( '' === $r->get_payment_method() && array() === charged( $r ), 'N1: «Pagar» sin marcar los términos no anota nada como cobrado: ' . json_encode( charged( $r ) ) );
$GLOBALS['nc']['price']['com'] = $dear; renewal_meta( 20, '900' );
renewal_for( $s, 6 );
check( 900.0 === line_total( $r, 20 ), 'N1: el aviso de 7 días pone la línea en 900 (nadie empezó a pagarla)' );
pay_page( $r, 'stripe' );
$renews = digi_nc_count( 'namecheap.domains.renew' );
$r->update_status( 'processing' ); digi_run_queue();
check( $renews + 1 === digi_nc_count( 'namecheap.domains.renew' ) && 'completed' === $r->get_status() && ! stopped_by_guard( $r ), 'N1: pagada a 900, la renovación se hace (antes: on-hold con «lo cobrado, 300.00 MXN»): ' . json_encode( array( $r->get_status(), charged( $r ), array_slice( $r->notes, -2 ) ), JSON_UNESCAPED_UNICODE ) );
check( array( 900.0 ) === charged( $r ), 'N1: lo anotado como cobrado es sólo 900: ' . json_encode( charged( $r ) ) );
$GLOBALS['nc']['price']['com'] = $cheap;

// ── N1. Lo que la pasarela sí aceptó se sigue anotando (B1 no se pierde) ─────────────────────────────────────────
renewal_meta( 20, '300' );
$o = buy( array( array( 14693, '' ), array( 20, 'ficha2.com' ) ), 'ana@ficha2.com' );
$s2 = (int) $o->get_meta( '_digitalisimo_service' );
$r2 = renewal_for( $s2, 29 );
pay_page( $r2, 'woo-mercado-pago-ticket' );
check( array( 300.0 ) === charged( $r2 ), 'N1: la ficha de OXXO aceptada por la pasarela se anota por 300: ' . json_encode( charged( $r2 ) ) );
$GLOBALS['nc']['price']['com'] = $dear; renewal_meta( 20, '900' );
renewal_for( $s2, 6 );
check( 300.0 === line_total( $r2, 20 ), 'N1: con la ficha emitida la línea no cambia' );
$renews = digi_nc_count( 'namecheap.domains.renew' );
$r2->update_status( 'processing' ); digi_run_queue();
check( $renews === digi_nc_count( 'namecheap.domains.renew' ) && stopped_by_guard( $r2 ), 'N1: pagada la ficha de 300 con el costo arriba, el freno sigue deteniendo' );
$GLOBALS['nc']['price']['com'] = $cheap;

// ── N1. La carrera: el aviso pone el pedido al día mientras el cliente ya está pagando con el importe de antes ────
renewal_meta( 20, '300' );
$o = buy( array( array( 14693, '' ), array( 20, 'carrera2.com' ) ), 'ana@carrera2.com' );
$s3 = (int) $o->get_meta( '_digitalisimo_service' );
$r3 = renewal_for( $s3, 29 );
do_action( 'woocommerce_before_pay_action', $r3 );          // la petición del pago ve 300…
$GLOBALS['nc']['price']['com'] = $dear; renewal_meta( 20, '900' );
renewal_for( $s3, 6 );                                        // …el aviso (otra petición) lo pone en 900 antes de que se guarde la forma de pago…
check( 900.0 === line_total( $r3, 20 ), 'N1 carrera: el aviso alcanzó a poner 900' );
$r3->method = 'woo-mercado-pago-ticket';                      // …y la pasarela emite la ficha por los 300 que vio
apply_filters( 'woocommerce_payment_successful_result', array( 'result' => 'success', 'redirect' => '' ), $r3->id );
check( in_array( 300.0, charged( $r3 ), true ), 'N1 carrera: se anota el importe que vio el pago (300), no sólo la línea de hoy: ' . json_encode( charged( $r3 ) ) );
$renews = digi_nc_count( 'namecheap.domains.renew' );
$r3->update_status( 'processing' ); digi_run_queue();
check( $renews === digi_nc_count( 'namecheap.domains.renew' ) && stopped_by_guard( $r3 ), 'N1 carrera: el freno detiene (pudo pagarse la ficha de 300)' );
$GLOBALS['nc']['price']['com'] = $cheap;

// ── N1. Store API: sólo un pago aceptado se anota ────────────────────────────────────────────────────────────────
renewal_meta( 20, '300' );
$o = buy( array( array( 14693, '' ), array( 20, 'bloques.com' ) ), 'ana@bloques.com' );
$s4 = (int) $o->get_meta( '_digitalisimo_service' );
$r4 = renewal_for( $s4, 29 );
do_action( 'woocommerce_store_api_checkout_order_processed', $r4 );
do_action( 'woocommerce_rest_checkout_process_payment_with_context', new Digi_Test_Pay_Context( $r4 ), new Digi_Test_Pay_Result( 'failure' ) );
check( array() === charged( $r4 ), 'N1: un pago rechazado por la Store API no se anota: ' . json_encode( charged( $r4 ) ) );
do_action( 'woocommerce_store_api_checkout_order_processed', $r4 );
do_action( 'woocommerce_rest_checkout_process_payment_with_context', new Digi_Test_Pay_Context( $r4 ), new Digi_Test_Pay_Result( 'success' ) );
check( array( 300.0 ) === charged( $r4 ), 'N1: un pago aceptado por la Store API sí: ' . json_encode( charged( $r4 ) ) );

// ── N1. Un estado revertido (en espera → pendiente, sin forma de pago): al ponerlo al día se borra lo anotado ──────
renewal_meta( 20, '300' );
$o = buy( array( array( 14693, '' ), array( 20, 'revertido.com' ) ), 'ana@revertido.com' );
$s5 = (int) $o->get_meta( '_digitalisimo_service' );
$r5 = renewal_for( $s5, 29 );
$r5->update_status( 'on-hold' ); $r5->update_status( 'pending' );
check( array( 300.0 ) === charged( $r5 ), 'N1: el «en espera» dejó anotado 300' );
$GLOBALS['nc']['price']['com'] = $dear; renewal_meta( 20, '900' );
renewal_for( $s5, 6 );
check( 900.0 === line_total( $r5, 20 ) && array() === charged( $r5 ), 'N1: puesto al día a 900, lo anotado de antes se borra: ' . json_encode( charged( $r5 ) ) );
pay_page( $r5, 'stripe' );
$renews = digi_nc_count( 'namecheap.domains.renew' );
$r5->update_status( 'processing' ); digi_run_queue();
check( $renews + 1 === digi_nc_count( 'namecheap.domains.renew' ) && ! stopped_by_guard( $r5 ), 'N1: pagado a 900, se renueva' );
$GLOBALS['nc']['price']['com'] = $cheap;

// ── N1. «Reintentar» sale del freno cuando lo pagado cubre el costo ─────────────────────────────────────────────────
renewal_meta( 20, '300' );
$o = buy( array( array( 14693, '' ), array( 20, 'reintento.com' ) ), 'ana@reintento.com' );
$s6 = (int) $o->get_meta( '_digitalisimo_service' );
$r6 = renewal_for( $s6, 29 );
pay_page( $r6, '' ); // el intento sin términos de la revisión
$GLOBALS['nc']['price']['com'] = $dear; renewal_meta( 20, '900' );
renewal_for( $s6, 6 );
pay_page( $r6, 'stripe' );
$GLOBALS['nc']['price']['com'] = $dearer; // el día del pago el costo subió a 60 USD: 900 no alcanza
$renews = digi_nc_count( 'namecheap.domains.renew' );
$r6->update_status( 'processing' ); digi_run_queue();
check( $renews === digi_nc_count( 'namecheap.domains.renew' ) && stopped_by_guard( $r6 ), 'N1: con el costo a 60 USD, 900 no alcanza y el freno detiene' );
$GLOBALS['nc']['price']['com'] = $dear; // vuelve a 40 USD: 900 alcanza
check( $P::retry( $s6 ), 'N1: «Reintentar» encola la renovación' );
digi_run_queue();
check( $renews + 1 === digi_nc_count( 'namecheap.domains.renew' ) && 'completed' === $r6->get_status(), 'N1: «Reintentar» renueva, porque lo pagado (900) cubre el costo de hoy (antes seguía en «lo cobrado, 300.00»): ' . json_encode( array( $r6->get_status(), charged( $r6 ) ) ) );
$GLOBALS['nc']['price']['com'] = $cheap;

// ── N3. La forma de pago, la transacción y la fecha de pago se leen de la base ─────────────────────────────────────
// Un $wpdb de prueba con lo que hay en la base para un pedido; el objeto en memoria es la copia vieja (sin forma de pago).
class Digi_Test_Wpdb {
	public $prefix = 'wp_'; public $posts = 'wp_posts'; public $postmeta = 'wp_postmeta'; public $db; public $queries = array();
	public function __construct( array $db ) { $this->db = $db; }
	public function prepare( $q, ...$a ) { return array( $q, $a ); }
	public function get_var( $p ) {
		list( $q, $a ) = $p; $this->queries[] = $q;
		if ( false !== strpos( $q, 'post_status' ) ) return 'wc-pending';
		if ( false !== strpos( $q, 'SELECT status FROM' ) ) return 'wc-pending';
		if ( false !== strpos( $q, 'meta_value FROM wp_postmeta' ) ) return $this->db[ 'cpt' ][ $a[1] ] ?? null;
		foreach ( array( 'payment_method', 'transaction_id', 'date_paid_gmt' ) as $col ) if ( false !== strpos( $q, 'SELECT ' . $col . ' FROM' ) ) return $this->db['hpos'][ $col ] ?? null;
		return null;
	}
	public function query( $p ) { return 1; }
}
eval( 'namespace Automattic\WooCommerce\Utilities; class OrderUtil { public static function custom_orders_table_usage_is_enabled() { return ! empty( $GLOBALS["digi_hpos"] ); } }' );
$cases = array(
	'tabla clásica, forma de pago'       => array( false, array( 'cpt' => array( '_payment_method' => 'woo-mercado-pago-ticket' ) ), 'ya empezó a pagarlo (woo-mercado-pago-ticket)' ),
	'tabla clásica, transacción'         => array( false, array( 'cpt' => array( '_transaction_id' => 'MP-123' ) ), 'ya tiene un pago' ),
	'tabla clásica, fecha de pago'       => array( false, array( 'cpt' => array( '_date_paid' => '1795000000' ) ), 'ya tiene un pago' ),
	'HPOS, forma de pago'                => array( true, array( 'hpos' => array( 'payment_method' => 'woo-mercado-pago-ticket' ) ), 'ya empezó a pagarlo (woo-mercado-pago-ticket)' ),
	'HPOS, transacción'                  => array( true, array( 'hpos' => array( 'transaction_id' => 'MP-456' ) ), 'ya tiene un pago' ),
	'HPOS, fecha de pago'                => array( true, array( 'hpos' => array( 'date_paid_gmt' => '2026-11-29 10:00:00' ) ), 'ya tiene un pago' ),
);
$n = 0;
foreach ( $cases as $label => $c ) {
	renewal_meta( 20, '300' );
	$o = buy( array( array( 14693, '' ), array( 20, 'cache' . ( ++$n ) . '.com' ) ), 'ana@cache' . $n . '.com' );
	$sx = (int) $o->get_meta( '_digitalisimo_service' );
	$rx = renewal_for( $sx, 29 );
	renewal_meta( 20, '900' );
	$GLOBALS['digi_hpos'] = $c[0]; $GLOBALS['wpdb'] = new Digi_Test_Wpdb( $c[1] );
	sync( $rx, $sx );
	$q = $GLOBALS['wpdb']->queries; unset( $GLOBALS['wpdb'] ); $GLOBALS['digi_hpos'] = false;
	check( 300.0 === line_total( $rx, 20 ) && (bool) preg_grep( '/' . preg_quote( $c[2], '/' ) . '/', $rx->notes ), 'N3 (' . $label . '): con la copia en memoria sin pago, lo que dice la base manda y la línea no cambia: ' . json_encode( array( line_total( $rx, 20 ), array_slice( $rx->notes, -1 ), $q ), JSON_UNESCAPED_UNICODE ) );
}
// Con la base limpia (nadie empezó a pagar), sí se pone al día: la lectura no frena de más.
foreach ( array( false, true ) as $hpos ) {
	renewal_meta( 20, '300' );
	$o = buy( array( array( 14693, '' ), array( 20, 'limpio' . ( $hpos ? 'h' : 'c' ) . '.com' ) ), 'ana@limpio.com' );
	$sx = (int) $o->get_meta( '_digitalisimo_service' );
	$rx = renewal_for( $sx, 29 );
	renewal_meta( 20, '900' );
	$GLOBALS['digi_hpos'] = $hpos; $GLOBALS['wpdb'] = new Digi_Test_Wpdb( array() );
	sync( $rx, $sx );
	unset( $GLOBALS['wpdb'] ); $GLOBALS['digi_hpos'] = false;
	check( 900.0 === line_total( $rx, 20 ), 'N3 (' . ( $hpos ? 'HPOS' : 'tabla clásica' ) . '): sin pago en la base, el pedido se pone al día' );
}

// ── N4. El código postal donde WooCommerce lo muestra como opcional ─────────────────────────────────────────────────
class Digi_Test_Countries_N4 extends Digi_Test_Countries {
	public function get_country_locale() { return apply_filters( 'woocommerce_get_country_locale', array( 'BO' => array( 'postcode' => array( 'required' => false, 'hidden' => true ) ), 'CO' => array( 'postcode' => array( 'required' => false ) ), 'GT' => array( 'postcode' => array( 'required' => false ) ), 'MX' => array( 'state' => array( 'label' => 'Estado' ) ) ) ); }
}
class Digi_Test_Cart2 { public $c = array(); public function get_cart() { return $this->c; } }
class Digi_Test_Errors2 { public $all = array(); public function add( $code, $msg ) { $this->all[ $code ] = $msg; } }
class Digi_Test_Rest2 { public $route; public $method; public function __construct( $route, $method ) { $this->route = $route; $this->method = $method; } public function get_route() { return $this->route; } public function get_method() { return $this->method; } }
Digitalisimo_Hosting::cart_compatibility(); // los ganchos del carrito y del pago, como en el sitio
WC()->countries = new Digi_Test_Countries_N4();
WC()->cart = new Digi_Test_Cart2();
WC()->cart->c['d'] = array( 'key' => 'd', 'product_id' => 20, 'variation_id' => 0, 'quantity' => 1, 'digitalisimo_domain' => 'titular-n4.com' );
$co = array( 'billing_first_name' => 'Ana', 'billing_last_name' => 'Rojas', 'billing_address_1' => 'Cra 7 # 10-20', 'billing_city' => 'Bogotá', 'billing_country' => 'CO', 'billing_postcode' => '', 'billing_phone' => '+57 601 234 5678' );
$e = new Digi_Test_Errors2(); $H::maybe_validate_holder( $co, $e );
check( false !== strpos( $e->all['digitalisimo_hosting_holder'] ?? '', 'código postal' ), 'N4: en Colombia (WooCommerce muestra el código postal como opcional) se exige, como el registro: ' . json_encode( $e->all, JSON_UNESCAPED_UNICODE ) );
$e = new Digi_Test_Errors2(); $H::maybe_validate_holder( array( 'billing_postcode' => '110111' ) + $co, $e );
check( ! isset( $e->all['digitalisimo_hosting_holder'] ), 'N4: con el código postal, Colombia pasa' );
$e = new Digi_Test_Errors2(); $H::maybe_validate_holder( array( 'billing_country' => 'BO', 'billing_city' => 'La Paz', 'billing_phone' => '+591 71234567' ) + $co, $e );
check( ! isset( $e->all['digitalisimo_hosting_holder'] ), 'N4: en Bolivia (WooCommerce lo oculta) sigue sin exigirse: ' . json_encode( $e->all, JSON_UNESCAPED_UNICODE ) );
$f = $H::checkout_fields( array( 'billing' => array( 'billing_postcode' => array( 'required' => false ) ) ) );
check( true === $f['billing']['billing_postcode']['required'], 'N4: el campo del código postal es obligatorio aunque WooCommerce lo marque opcional' );
$f = $H::checkout_fields( array( 'billing' => array( 'billing_postcode' => array( 'required' => false, 'hidden' => true ) ) ) );
check( false === $f['billing']['billing_postcode']['required'], 'N4: oculto, no se exige' );
$loc = WC()->countries->get_country_locale();
check( true === $loc['CO']['postcode']['required'] && true === $loc['GT']['postcode']['required'] && false === $loc['BO']['postcode']['required'] && ! isset( $loc['MX']['postcode'] ), 'N4: con un dominio nuevo, el formulario (clásico y de bloques) marca el código postal obligatorio donde se ve: ' . json_encode( $loc ) );
WC()->cart->c = array();
$loc = WC()->countries->get_country_locale();
check( false === $loc['CO']['postcode']['required'], 'N4: sin dominio nuevo en el carrito, WooCommerce decide como siempre' );

// ── N5. Pagar un pedido que ya existe por la Store API no valida el titular con el carrito ───────────────────────────
WC()->cart->c['d'] = array( 'key' => 'd', 'product_id' => 20, 'variation_id' => 0, 'quantity' => 1, 'digitalisimo_domain' => 'otro-n5.com' );
$ord = digi_order( array(), array( 'phone' => '' ) );
$err = '';
try { $H::maybe_validate_holder_store( $ord, new Digi_Test_Rest2( '/wc/store/v1/checkout/' . $ord->id, 'POST' ) ); } catch ( Exception $ex ) { $err = $ex->getMessage(); }
check( '' === $err, 'N5: pagar el pedido #' . $ord->id . ' (…/checkout/' . $ord->id . ') con un dominio nuevo en el carrito no lo frena: «' . $err . '»' );
try { $H::maybe_validate_holder_store( $ord, new Digi_Test_Rest2( '/wc/store/v1/checkout', 'POST' ) ); } catch ( Exception $ex ) { $err = $ex->getMessage(); }
check( false !== strpos( $err, 'teléfono' ), 'N5: comprar el carrito (…/checkout) sí valida el titular' );
WC()->cart->c = array();

// ── M1. El mínimo relativo al precio del producto ───────────────────────────────────────────────────────────────────
foreach ( array( '60' => null, '99.99' => null, '100' => 100.0, '1220' => 1220.0 ) as $raw => $want ) {
	renewal_meta( 20, (string) $raw );
	check( $want === $Pr::renewal_price( 20 ), 'M1: «' . $raw . '» para un .com de 300 → ' . var_export( $want, true ) . ' (mínimo: la tercera parte, 100)' );
}
check( (bool) preg_grep( '/producto #20 .*60 es menos de la tercera parte del precio del producto \(300\)/', $GLOBALS['logged'] ), 'M1: la meta demasiado baja queda anotada: ' . json_encode( array_slice( $GLOBALS['logged'], -2 ), JSON_UNESCAPED_UNICODE ) );
digi_product( 24, 'Dominio .online', 0 ); digi_domain( 24, '.online' ); renewal_meta( 24, '50' );
check( 50.0 === $Pr::renewal_price( 24 ), 'M1: un producto sin precio sólo usa los límites fijos' );
renewal_meta( 20, '' ); renewal_meta( 24, '' );

echo "Hosting, segunda revisión del carrito: {$GLOBALS['checks']} comprobaciones correctas.\n";
