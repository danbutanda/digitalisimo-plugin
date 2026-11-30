<?php
// DIGITALÍSIMO Hosting: el titular del dominio al pagar un pedido que YA EXISTE por la Store API (revisión crítica final,
// N5). POST /wc/store/v1/checkout/<id> reescribe la facturación del pedido con la que llega en la petición y la guarda
// (WooCommerce 11.2.1, CheckoutOrder::update_billing_address()). Con 9208ab24 ese camino no validaba el titular: un pedido
// con un dominio nuevo cuyo primer pago falló se volvía a pagar con el teléfono «1234», se cobraba y el registro se
// detenía por «faltan datos». Ahora se valida con los productos DEL PEDIDO y la facturación de la petición, con las mismas
// reglas que el pago normal, y antes de que WooCommerce la guarde.
//
// También (sospecha menor de la misma revisión): un pedido de renovación con un pago manual registrado que un
// administrador pasa de «en espera» a «pendiente» sin forma de pago no pierde lo anotado como cobrado.
// Uso: php tests/hosting-titular-pedido-existente.php
require __DIR__ . '/fixtures/hosting-wp.php';
$H = 'Digitalisimo_Hosting'; $P = 'Digitalisimo_Hosting_Provisioning';

$GLOBALS['notices'] = array();
function wc_add_notice( $m, $t = 'success' ) { $GLOBALS['notices'][] = array( $t, $m ); }
function get_woocommerce_currency_symbol() { return '&#36;'; }
function wc_get_price_to_display( $p, $a = array() ) { return (float) ( $a['price'] ?? $p->get_price() ); }

class Digi_Test_Countries_T extends Digi_Test_Countries {
	public function get_country_locale() { return apply_filters( 'woocommerce_get_country_locale', array( 'BO' => array( 'postcode' => array( 'required' => false, 'hidden' => true ) ), 'CO' => array( 'postcode' => array( 'required' => false ) ), 'MX' => array( 'state' => array( 'label' => 'Estado' ) ) ) ); }
	public function get_country_calling_code( $cc ) { return array( 'MX' => '+52', 'US' => '+1', 'CO' => '+57', 'BO' => '+591' )[ $cc ] ?? ''; }
}
class Digi_Test_Cart_T { public $c = array(); public function get_cart() { return $this->c; } }
/** Como WP_REST_Request: la ruta, el método y los parámetros. */
class Digi_Test_Request_T {
	public $route; public $method; public $params;
	public function __construct( $route, $method, array $params = array() ) { $this->route = $route; $this->method = $method; $this->params = $params; }
	public function get_route() { return $this->route; } public function get_method() { return $this->method; }
	public function get_param( $k ) { return $this->params[ $k ] ?? null; }
}
class Digi_Test_Customer_T { public $billing = array(); public function __call( $n, $a ) { if ( preg_match( '/^set_billing_(\w+)$/', $n, $m ) ) $this->billing[ $m[1] ] = $a[0]; } }

digi_servers_reset();
digi_store_settings( array( 'ask_domain' => 1, 'simplify_checkout' => 1 ) );
Digitalisimo_Hosting::cart_compatibility(); // los ganchos del carrito y del pago, como en el sitio
WC()->countries = new Digi_Test_Countries_T();
WC()->cart = new Digi_Test_Cart_T(); // el carrito de la sesión: vacío (el pedido se paga desde «Mi cuenta» o el correo)
digi_product( 26, 'Transferencia .com', 250 ); digi_domain( 26, '.com', 'transfer' );

/** Un pedido pendiente cuyo primer pago falló: el plan y el dominio nuevo. */
function failed_order( array $lines = array( array( 14693, '' ), array( 20, 'nuevo-n5.com' ) ), array $meta = array() ) {
	$items = array();
	foreach ( $lines as $l ) $items[] = new Digi_Test_Item( $l[0], 'Línea ' . $l[0], 1, '' !== $l[1] ? array( 'Dominio' => $l[1] ) : array() );
	$o = digi_order( $items );
	$o->status = 'failed';
	foreach ( $meta as $k => $v ) $o->update_meta_data( $k, $v );
	return $o;
}
/**
 * POST …/checkout/<id> como lo hace WooCommerce 11.2.1: la dirección de la petición se pone en el pedido, se dispara
 * update_customer_from_request, se GUARDA el pedido y luego update_order_from_request. Devuelve el error ('' si pasó) y
 * deja en $stored si el pedido llegó a guardarse con la facturación nueva.
 */
function pay_existing( $order, array $billing, &$stored = null, $method = 'POST' ) {
	$req = new Digi_Test_Request_T( '/wc/store/v1/checkout/' . $order->id, $method, array( 'billing_address' => $billing, 'payment_method' => 'stripe' ) );
	$before = $order->billing; $stored = false;
	try {
		foreach ( $billing as $k => $v ) $order->billing[ $k ] = $v; // $this->order->set_billing_address( $billing )
		do_action( 'woocommerce_store_api_checkout_update_customer_from_request', new Digi_Test_Customer_T(), $req );
		$stored = true; // $this->order->save()
		do_action( 'woocommerce_store_api_checkout_update_order_from_request', $order, $req );
	} catch ( Exception $e ) {
		if ( ! $stored ) $order->billing = $before; // no se guardó: el pedido sigue como estaba en la base
		return $e->getMessage();
	}
	return '';
}
$ok_mx = array( 'first_name' => 'Ana', 'last_name' => 'López', 'address_1' => 'Av. Juárez 100', 'city' => 'Guadalajara', 'state' => 'JA', 'postcode' => '44100', 'country' => 'MX', 'phone' => '33 1234 5678', 'email' => 'ana@cliente.test' );

// ── El caso de la revisión: teléfono «1234» al volver a pagar ───────────────────────────────────────────────────────
$o = failed_order();
$err = pay_existing( $o, array( 'phone' => '1234' ) + $ok_mx, $stored );
check( false !== strpos( $err, 'teléfono' ), 'N5: volver a pagar el pedido #' . $o->id . ' con el teléfono «1234» se rechaza: «' . $err . '»' );
check( ! $stored && '33 1234 5678' === $o->get_billing_phone(), 'N5: se rechaza ANTES de que WooCommerce guarde la facturación nueva; el pedido conserva su teléfono: ' . json_encode( array( $stored, $o->get_billing_phone() ) ) );
$err = pay_existing( $o, $ok_mx, $stored );
check( '' === $err && $stored, 'N5: con los datos completos el pago sigue: «' . $err . '»' );

// Las mismas reglas que el pago normal.
$o = failed_order();
$err = pay_existing( $o, array( 'city' => '', 'address_1' => '' ) + $ok_mx );
check( false !== strpos( $err, 'dirección' ) && false !== strpos( $err, 'ciudad' ), 'N5: sin dirección ni ciudad se rechaza: «' . $err . '»' );
$err = pay_existing( $o, array( 'state' => '' ) + $ok_mx );
check( false !== strpos( $err, 'estado' ), 'N5: México sin estado se rechaza: «' . $err . '»' );
$err = pay_existing( $o, array( 'postcode' => '' ) + $ok_mx );
check( false !== strpos( $err, 'código postal' ), 'N5: México sin código postal se rechaza: «' . $err . '»' );
$err = pay_existing( $o, array( 'country' => '' ) + $ok_mx );
check( false !== strpos( $err, 'país' ), 'N5: sin país se rechaza: «' . $err . '»' );
$err = pay_existing( $o, array( 'phone' => '33 1234 567' ) + $ok_mx );
check( false !== strpos( $err, '10 dígitos' ), 'N5: México con 9 dígitos se rechaza (10 con lada): «' . $err . '»' );
$err = pay_existing( $o, array( 'phone' => '+52 1 33 1234 5678' ) + $ok_mx );
check( false !== strpos( $err, 'Quita el 1' ), 'N5: México con el +52 1 de antes se señala: «' . $err . '»' );
$co = array( 'first_name' => 'Ana', 'last_name' => 'Rojas', 'address_1' => 'Cra 7 # 10-20', 'city' => 'Bogotá', 'state' => '', 'postcode' => '', 'country' => 'CO', 'phone' => '+57 601 234 5678' );
$err = pay_existing( $o, $co );
check( false !== strpos( $err, 'código postal' ), 'N5: Colombia (WooCommerce muestra el código postal como opcional) lo exige: «' . $err . '»' );
$err = pay_existing( $o, array( 'postcode' => '110111' ) + $co );
check( '' === $err, 'N5: Colombia con código postal pasa: «' . $err . '»' );
$bo = array( 'first_name' => 'Ana', 'last_name' => 'Quispe', 'address_1' => 'Av. Arce 2000', 'city' => 'La Paz', 'state' => '', 'postcode' => '', 'country' => 'BO', 'phone' => '+591 2 2441234' );
$err = pay_existing( $o, $bo );
check( '' === $err, 'N5: Bolivia (WooCommerce oculta el código postal) no lo pide: «' . $err . '»' );

// La petición sólo cambia lo que trae: lo demás es lo que el pedido ya tenía.
$o = failed_order();
$err = pay_existing( $o, array( 'phone' => '33 9876 5432' ) );
check( '' === $err && '33 9876 5432' === $o->get_billing_phone(), 'N5: una petición con sólo el teléfono usa la dirección que el pedido ya tiene: «' . $err . '»' );
$o = failed_order();
$o->billing['city'] = '';
$err = pay_existing( $o, array( 'phone' => '33 9876 5432' ) );
check( false !== strpos( $err, 'ciudad' ), 'N5: y si al pedido le falta la ciudad y la petición no la trae, se rechaza: «' . $err . '»' );

// Decide el pedido, no el carrito de la sesión.
WC()->cart->c['d'] = array( 'key' => 'd', 'product_id' => 20, 'variation_id' => 0, 'quantity' => 1, 'digitalisimo_domain' => 'otro-del-carrito.com' );
$o = failed_order( array( array( 14693, 'ya-lo-tengo.com' ) ) );
check( '' === pay_existing( $o, array( 'phone' => '1234' ) + $ok_mx ), 'N5: un pedido sin dominio nuevo (hosting con dominio propio) no pide el titular aunque el carrito tenga un dominio' );
WC()->cart->c = array();
$o = failed_order( array( array( 14693, '' ), array( 26, 'traigo.com' ) ) );
check( '' === pay_existing( $o, array( 'phone' => '1234' ) + $ok_mx ), 'N5: una transferencia no pide el titular (el registrador conserva el que tiene)' );
$o = failed_order( array( array( 20, 'solo-dominio.com' ) ) );
check( false !== strpos( pay_existing( $o, array( 'phone' => '1234' ) + $ok_mx ), 'teléfono' ), 'N5: un pedido que es sólo el dominio nuevo, con el carrito vacío, sí lo pide' );
$o = failed_order( array( array( 14693, '' ), array( 20, 'renueva.com' ) ), array( '_digitalisimo_renewal_of' => 99 ) );
check( '' === pay_existing( $o, array( 'phone' => '1234' ) + $ok_mx ), 'N5: un pedido de renovación con la línea del dominio no pide el titular (no es un registro)' );

// Lo que no es pagar.
$o = failed_order();
check( '' === pay_existing( $o, array( 'phone' => '1234' ) + $ok_mx, $stored, 'PUT' ), 'N5: una petición que no es POST no se valida' );
digi_store_settings( array( 'enabled' => 0 ) );
$o = failed_order();
check( '' === pay_existing( $o, array( 'phone' => '1234' ) + $ok_mx ), 'N5: con Hosting apagado no se valida nada' );
digi_store_settings( array( 'ask_domain' => 1, 'simplify_checkout' => 1 ) );

// La compra del carrito (…/checkout) sigue como siempre: decide el carrito.
WC()->cart->c['d'] = array( 'key' => 'd', 'product_id' => 20, 'variation_id' => 0, 'quantity' => 1, 'digitalisimo_domain' => 'carrito.com' );
$ord = digi_order( array(), array( 'phone' => '1234' ) );
$err = '';
try { do_action( 'woocommerce_store_api_checkout_update_customer_from_request', new Digi_Test_Customer_T(), new Digi_Test_Request_T( '/wc/store/v1/checkout', 'POST', array( 'billing_address' => array( 'phone' => '1234' ) ) ) ); } catch ( Exception $e ) { $err = 'antes: ' . $e->getMessage(); }
try { do_action( 'woocommerce_store_api_checkout_update_order_from_request', $ord, new Digi_Test_Request_T( '/wc/store/v1/checkout', 'POST' ) ); } catch ( Exception $e ) { $err .= $e->getMessage(); }
check( 0 === strpos( $err, 'Escribe el teléfono' ), 'carrito: …/checkout valida el titular con el carrito, en update_order_from_request como antes: «' . $err . '»' );
WC()->cart->c = array();
$ord = digi_order( array(), array( 'phone' => '1234' ) );
$err = '';
try { do_action( 'woocommerce_store_api_checkout_update_order_from_request', $ord, new Digi_Test_Request_T( '/wc/store/v1/checkout', 'POST' ) ); } catch ( Exception $e ) { $err = $e->getMessage(); }
check( '' === $err, 'carrito: sin dominio nuevo en el carrito no se pide nada' );

// ── Sospecha menor: un pago manual registrado no se borra al revertir «en espera» → «pendiente» ──────────────────────
function renewal_meta_t( $pid, $v ) { update_post_meta( $pid, '_digitalisimo_precio_renovacion', $v ); }
function charged_t( $order ) { $v = $order->get_meta( '_digitalisimo_domain_charged' ); return is_array( $v ) ? array_values( array_map( 'floatval', $v ) ) : array(); }
function line_total_t( $order, $pid ) { foreach ( $order->get_items() as $i ) if ( (int) ( $i->get_variation_id() ?: $i->get_product_id() ) === $pid ) return (float) $i->get_total(); return null; }
function renewal_for_t( $s, $days ) { $P = 'Digitalisimo_Hosting_Provisioning'; $exp = (int) $P::svc( $s, 'expires' ); $P::check_service( $s, $exp - $days * DAY_IN_SECONDS, 7 ); $r = wc_get_order( (int) $P::svc( $s, 'renewal_order' ) ); static $seen = array(); if ( $r && ! isset( $seen[ $r->id ] ) ) { $seen[ $r->id ] = 1; $r->method = ''; } return $r; }
$GLOBALS['nc']['balance'] = 900;
digi_store_settings( array( 'grace_days' => 7, 'ask_domain' => 1, 'simplify_checkout' => 1 ) );
$dear = array( 'REGISTER' => 11.28, 'RENEW' => 40.0, 'extra' => 0.18 );
foreach ( array( 'con su estado' => true, 'sólo su registro en el pedido' => false ) as $case => $with_state ) {
	renewal_meta_t( 20, '300' );
	$items = array( new Digi_Test_Item( 14693, 'Plan', 1 ), new Digi_Test_Item( 20, 'Dominio', 1, array( 'Dominio' => 'manual-' . ( $with_state ? 'a' : 'b' ) . '.com' ) ) );
	$o = digi_order( $items, array( 'email' => 'ana@manual.com' ) );
	$o->update_status( 'processing' ); digi_run_queue();
	$s = (int) $o->get_meta( '_digitalisimo_service' );
	$r = renewal_for_t( $s, 29 );
	check( $r && 300.0 === line_total_t( $r, 20 ), 'M (' . $case . '): la renovación nace con el dominio a 300' );
	// El administrador cobró fuera de la tienda (transferencia por WhatsApp) y lo dejó en espera, sin forma de pago.
	$r->update_status( 'on-hold' );
	$entry = array( 't' => time(), 'user' => 'admin', 'service' => $s, 'method' => 'transfer', 'months' => 12, 'amount' => 348.0, 'order' => (int) $r->get_id() );
	$r->update_meta_data( '_digitalisimo_manual_payment', $entry );
	if ( $with_state ) $r->update_meta_data( $P::META_RENEW, array( 'paid' => time(), 'manual' => $entry ) );
	// … y luego lo pasó a mano a «pendiente», sin forma de pago.
	$r->update_status( 'pending' ); $r->method = '';
	check( array( 300.0 ) === charged_t( $r ), 'M (' . $case . '): el «en espera» dejó anotado 300' );
	$GLOBALS['nc']['price']['com'] = $dear; renewal_meta_t( 20, '900' );
	$m = new ReflectionMethod( $P, 'sync_renewal_price' ); $m->setAccessible( true ); $m->invoke( null, $r, $s );
	check( array( 300.0 ) === charged_t( $r ) && 300.0 === line_total_t( $r, 20 ), 'M (' . $case . '): con un pago manual registrado, lo anotado como cobrado no se borra ni la línea se re-precia: ' . json_encode( array( charged_t( $r ), line_total_t( $r, 20 ), array_slice( $r->notes, -1 ) ), JSON_UNESCAPED_UNICODE ) );
	$GLOBALS['nc']['price']['com'] = 11.28; renewal_meta_t( 20, '' );
}
// Sin pago manual registrado sigue como en la segunda revisión (N1): se pone al día y lo anotado se borra.
renewal_meta_t( 20, '300' );
$o = digi_order( array( new Digi_Test_Item( 14693, 'Plan', 1 ), new Digi_Test_Item( 20, 'Dominio', 1, array( 'Dominio' => 'sin-manual.com' ) ) ), array( 'email' => 'ana@sinmanual.com' ) );
$o->update_status( 'processing' ); digi_run_queue();
$s = (int) $o->get_meta( '_digitalisimo_service' );
$r = renewal_for_t( $s, 29 );
$r->update_status( 'on-hold' ); $r->update_status( 'pending' ); $r->method = '';
$GLOBALS['nc']['price']['com'] = $dear; renewal_meta_t( 20, '900' );
$m = new ReflectionMethod( $P, 'sync_renewal_price' ); $m->setAccessible( true ); $m->invoke( null, $r, $s );
check( array() === charged_t( $r ) && 900.0 === line_total_t( $r, 20 ), 'M: sin pago manual, el «en espera» revertido se pone al día y lo anotado se borra (N1): ' . json_encode( array( charged_t( $r ), line_total_t( $r, 20 ) ) ) );
$GLOBALS['nc']['price']['com'] = 11.28; renewal_meta_t( 20, '' );

echo "Hosting, titular al pagar un pedido existente: {$GLOBALS['checks']} comprobaciones correctas.\n";
