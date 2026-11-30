<?php
// Revisión crítica del carrito estilo registrador (REVISION.md de hosting/carrito-namecheap, 2026-11-27), sin WordPress:
//   B1  un pedido de renovación que el cliente ya empezó a pagar (ficha de OXXO/SPEI) o que se pagó mientras tanto no se
//       re-precia, y el freno de pérdida compara contra lo COBRADO (la línea al empezar a pagar y al quedar pagado), no
//       contra la línea de hoy; una renovación puesta al día ANTES de pagar se renueva normal;
//   M2  un precio de línea cambiado a mano no se re-precia; M3 el pago manual agrega el dominio con su precio de renovación;
//   I1  una sola regla para el dominio del plan: con «Uno que ya tengo», el carrito y la venta automática ponen el hosting
//       ahí y el dominio nuevo del carrito se registra aparte (con aviso al guardar); un pedido de antes sigue igual;
//   I2  el pago de la Store API se reconoce por lo que despachó WordPress (_method, X-HTTP-Method-Override, /batch);
//   I3  con un dominio nuevo, la Store API no deja pagar sin los datos del titular;
//   M1  límites del precio de renovación (50 a 100000 pesos), con aviso en el registro; M4 países que ocultan el código postal;
//   M5  el teléfono dice qué sobra (+52 1, 044, 01); M7 «Precio de renovación hoy» en el pedido; I4 el panel de «Cambiar»
//       con su clase propia y «Cancelar».
// Uso: php tests/hosting-carrito-revision.php
require __DIR__ . '/fixtures/hosting-wp.php';
$P = 'Digitalisimo_Hosting_Provisioning'; $Pr = 'Digitalisimo_Hosting_Products'; $C = 'Digitalisimo_Hosting_Checkout'; $H = 'Digitalisimo_Hosting';

$GLOBALS['notices'] = array(); $GLOBALS['did'] = array(); $GLOBALS['logged'] = array();
function wc_add_notice( $m, $t = 'success' ) { $GLOBALS['notices'][] = array( $t, $m ); }
function did_action( $h ) { return (int) ( $GLOBALS['did'][ $h ] ?? 0 ); }
function wp_verify_nonce( $n, $a ) { return 'n:' . $a === $n ? 1 : false; }
function wp_get_referer() { return 'https://tienda.test/carrito/'; }
function wc_get_cart_url() { return 'https://tienda.test/carrito/'; }
function home_url( $p = '' ) { return 'https://tienda.test' . $p; }
function rest_url( $p = '' ) { return 'https://tienda.test/wp-json/' . $p; }
function wp_enqueue_style() {} function wp_enqueue_script() {}
function wp_localize_script( $h, $n, $d ) {}
function get_woocommerce_currency_symbol() { return '&#36;'; }
function wc_get_price_to_display( $p, $a = array() ) { return (float) ( $a['price'] ?? $p->get_price() ); }
function mails_to( $to ) { return array_values( array_filter( $GLOBALS['mails'], function ( $m ) use ( $to ) { return $m['to'] === $to; } ) ); }
function line_total( $order, $pid ) { foreach ( $order->get_items() as $i ) if ( (int) ( $i->get_variation_id() ?: $i->get_product_id() ) === $pid ) return (float) $i->get_total(); return null; }
function renewal_meta( $pid, $v ) { update_post_meta( $pid, '_digitalisimo_precio_renovacion', $v ); }
function buy( array $lines, $email, array $item_meta = array() ) {
	$items = array();
	foreach ( $lines as $i => $l ) $items[] = new Digi_Test_Item( $l[0], 'Línea ' . $l[0], 1, ( '' !== $l[1] ? array( 'Dominio' => $l[1] ) : array() ) + ( $item_meta[ $i ] ?? array() ) );
	$o = digi_order( $items, array( 'email' => $email ) );
	$o->update_status( 'processing' ); digi_run_queue();
	return $o;
}
function service_of( $domain ) { foreach ( Digitalisimo_Hosting_Provisioning::services() as $sid ) if ( Digitalisimo_Hosting_Provisioning::svc( $sid, 'domain' ) === $domain ) return (int) $sid; return 0; }
/** Lo que haría WooCommerce: un pedido de renovación recién creado no tiene forma de pago. */
function renewal_for( $s, $days ) { $P = 'Digitalisimo_Hosting_Provisioning'; $exp = (int) $P::svc( $s, 'expires' ); $P::check_service( $s, $exp - $days * DAY_IN_SECONDS, 7 ); $r = wc_get_order( (int) $P::svc( $s, 'renewal_order' ) ); static $seen = array(); if ( $r && ! isset( $seen[ $r->id ] ) ) { $seen[ $r->id ] = 1; $r->method = ''; } return $r; }
function sync( $order, $s ) { $m = new ReflectionMethod( 'Digitalisimo_Hosting_Provisioning', 'sync_renewal_price' ); $m->setAccessible( true ); $m->invoke( null, $order, $s ); }
add_action( 'digitalisimo_hosting_log', function ( $msg ) { $GLOBALS['logged'][] = $msg; } );

digi_servers_reset();
$GLOBALS['nc']['balance'] = 900;
digi_store_settings( array( 'grace_days' => 7, 'ask_domain' => 1, 'simplify_checkout' => 1 ) );
$cheap = 11.28; $dear = array( 'REGISTER' => 11.28, 'RENEW' => 40.0, 'extra' => 0.18 );

// ── B1. La ficha de OXXO/SPEI generada por el importe de antes ────────────────────────────────────────────────────
renewal_meta( 20, '300' );
$o = buy( array( array( 14693, '' ), array( 20, 'ficha.com' ) ), 'ana@ficha.com' );
$s = (int) $o->get_meta( '_digitalisimo_service' );
$r = renewal_for( $s, 29 );
check( $r && 300.0 === line_total( $r, 20 ), 'B1: el pedido de renovación nace con el dominio a 300' );
// El cliente genera la ficha por 300: WooCommerce guarda la forma de pago, la pasarela acepta y el pedido sigue «pendiente».
do_action( 'woocommerce_before_pay_action', $r );
$r->method = 'woo-mercado-pago-ticket';
apply_filters( 'woocommerce_payment_successful_result', array( 'result' => 'success', 'redirect' => '' ), $r->id );
// El registrador sube y el monitor pone 900 antes del aviso de 7 días.
$GLOBALS['nc']['price']['com'] = $dear; renewal_meta( 20, '900' );
renewal_for( $s, 6 );
check( 300.0 === line_total( $r, 20 ) && false !== strpos( implode( ' ', $r->notes ), 'ya empezó a pagarlo' ), 'B1: un pedido con la ficha ya generada NO se re-precia (queda en 300, con la nota del motivo): ' . var_export( line_total( $r, 20 ), true ) );
$renews = digi_nc_count( 'namecheap.domains.renew' );
$r->update_status( 'processing' ); digi_run_queue();
check( $renews === digi_nc_count( 'namecheap.domains.renew' ) && false !== strpos( implode( ' ', $r->notes ), 'No se hizo para no perder' ), 'B1: pagada la ficha de 300 con el costo ya arriba, el freno detiene la renovación del dominio (no se renueva con pérdida)' . json_encode( array( $renews, digi_nc_count( "namecheap.domains.renew" ), $r->status, $r->notes, $r->meta["_digitalisimo_domain_charged"] ?? null ) ) );

// ── B1. Pagado mientras se cargaba: la relectura lo protege ──────────────────────────────────────────────────────
$GLOBALS['nc']['price']['com'] = $cheap; renewal_meta( 20, '300' );
$o = buy( array( array( 20, 'carrera.com' ) ), 'ana@carrera.com' );
$s2 = (int) $o->get_meta( '_digitalisimo_service' );
$r2 = renewal_for( $s2, 29 );
renewal_meta( 20, '900' );
$stale = clone $r2; $stale->status = 'pending';
$r2->status = 'processing'; $r2->date_paid = time();
sync( $stale, $s2 );
check( 300.0 === line_total( $r2, 20 ), 'B1: un pedido que se pagó después de cargarlo (copia vieja en memoria) no se re-precia: se relee de la base' );

// ── B1. Puesto al día ANTES de pagar: se cobra el precio nuevo y se renueva normal ───────────────────────────────
$GLOBALS['nc']['price']['com'] = $dear; renewal_meta( 20, '300' );
$o = buy( array( array( 14693, '' ), array( 20, 'aldia.com' ) ), 'ana@aldia.com' );
$s3 = (int) $o->get_meta( '_digitalisimo_service' );
$r3 = renewal_for( $s3, 29 );
renewal_meta( 20, '900' );
renewal_for( $s3, 6 );
check( 900.0 === line_total( $r3, 20 ), 'B1: sin pago iniciado, el aviso de 7 días pone el pedido al día (900)' );
do_action( 'woocommerce_before_pay_action', $r3 ); $r3->method = 'stripe'; apply_filters( 'woocommerce_payment_successful_result', array( 'result' => 'success', 'redirect' => '' ), $r3->id );
$renews = digi_nc_count( 'namecheap.domains.renew' );
$r3->update_status( 'processing' ); digi_run_queue();
check( $renews + 1 === digi_nc_count( 'namecheap.domains.renew' ) && 'completed' === $r3->get_status(), 'B1: pagado a 900, el freno ve lo cobrado (900) y renueva: ' . $r3->get_status() );
$GLOBALS['nc']['price']['com'] = $cheap;

// ── M2. Un precio puesto a mano se respeta ──────────────────────────────────────────────────────────────────────
renewal_meta( 20, '300' );
$o = buy( array( array( 20, 'amano.com' ) ), 'ana@amano.com' );
$s4 = (int) $o->get_meta( '_digitalisimo_service' );
$r4 = renewal_for( $s4, 29 );
foreach ( $r4->items as $it ) if ( 20 === (int) $it->get_product_id() ) $it->total = 200.0;
renewal_meta( 20, '450' );
renewal_for( $s4, 6 );
check( 200.0 === line_total( $r4, 20 ) && false !== strpos( implode( ' ', $r4->notes ), 'se cambió a mano' ), 'M2: el dueño dejó la línea en 200: el aviso de 7 días no la cambia (y lo anota)' );

// ── M3. El pago manual agrega el dominio con su precio de renovación ────────────────────────────────────────────
digi_variable( 70, 'Plan Nube', array( 71 => array( 'Mensual', 150, array( '_digitalisimo_hosting_period' => 1 ) ) ), array( '_digitalisimo_hosting_type' => 'hosting', '_digitalisimo_webuzo_plan' => 'digitalisimo_starter', '_digitalisimo_hosting_period' => 12 ) );
renewal_meta( 20, '450' );
$o = buy( array( array( 71, '' ), array( 20, 'manual-m3.com' ) ), 'ana@manual-m3.com' );
$s5 = (int) $o->get_meta( '_digitalisimo_service' );
$r5 = renewal_for( $s5, 6 );
check( $r5 && null === line_total( $r5, 20 ), 'M3: la renovación mensual pendiente sólo trae el hosting' );
$res = $P::manual_payment( $s5, array( 'months' => 1, 'method' => 'cash', 'renew_domain' => true, 'key' => 'm3' ) );
check( ! is_wp_error( $res ) && 450.0 === line_total( $r5, 20 ), 'M3: el pago manual que agrega el dominio lo pone a su precio de renovación (450), no a 300: ' . var_export( line_total( $r5, 20 ), true ) . ( is_wp_error( $res ) ? ' ' . $res->get_error_message() : '' ) );

// ── M1. Límites del precio de renovación ────────────────────────────────────────────────────────────────────────
// Los límites fijos, con un dominio barato (60): el mínimo relativo (la tercera parte, 20) no estorba aquí.
digi_product( 23, 'Dominio .xyz', 60 ); digi_domain( 23, '.xyz' );
foreach ( array( '0.5' => null, '1' => null, '49.99' => null, '100000.01' => null, '99999999999' => null, '50' => 50.0, '100000' => 100000.0 ) as $raw => $want ) {
	renewal_meta( 23, (string) $raw );
	check( $want === $Pr::renewal_price( 23 ), 'M1: «' . $raw . '» → ' . var_export( $want, true ) );
}
check( (bool) preg_grep( '/precio de renovación del producto #23 .*fuera de 50 a 100000/', $GLOBALS['logged'] ), 'M1: una meta fuera de los límites queda anotada en el registro' );
renewal_meta( 23, '' );
renewal_meta( 22, 'mil doscientos' ); digi_product( 22, 'Dominio .net', 280 ); digi_domain( 22, '.net' );
check( null === $Pr::renewal_price( 22 ) && preg_grep( '/#22 .*no es un número/', $GLOBALS['logged'] ), 'M1: una meta que no se entiende también se anota (antes se ignoraba en silencio)' );
renewal_meta( 20, '' );

// ── Carrito ─────────────────────────────────────────────────────────────────────────────────────────────────────
class Digi_Test_Cart {
	public $cart_contents = array(); public $sessions = 0;
	public function get_cart() { return $this->cart_contents; }
	public function set_session() { $this->sessions++; }
	public function remove_cart_item( $k ) { unset( $this->cart_contents[ $k ] ); return true; }
	public function set_quantity( $k, $q, $refresh = true ) { $this->cart_contents[ $k ]['quantity'] = $q; return true; }
	public function add( $pid, array $data = array() ) { $key = md5( $pid . serialize( $data ) . count( $this->cart_contents ) ); $this->cart_contents[ $key ] = array( 'key' => $key, 'product_id' => $pid, 'variation_id' => 0, 'quantity' => 1 ) + $data; return $key; }
}
class Digi_Test_Rest { public $route; public $method; public function __construct( $route, $method ) { $this->route = $route; $this->method = $method; } public function get_route() { return $this->route; } public function get_method() { return $this->method; } }
function cart_reset() { WC()->cart = new Digi_Test_Cart(); $GLOBALS['notices'] = array(); $GLOBALS['did'] = array(); $_POST = $_REQUEST = $_GET = array(); $_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['REQUEST_URI'] = '/carrito/'; $p = new ReflectionProperty( 'Digitalisimo_Hosting_Checkout', 'paying' ); $p->setAccessible( true ); $p->setValue( null, false ); }
function notices( $type = 'error' ) { return array_values( array_map( function ( $n ) { return $n[1]; }, array_filter( $GLOBALS['notices'], function ( $n ) use ( $type ) { return $n[0] === $type; } ) ) ); }
Digitalisimo_Hosting::cart_compatibility();
$GLOBALS['nc']['taken'] = array( 'miempresa-i1.com', 'viejo-propio.com' );

// ── I1. «Uno que ya tengo» con un dominio nuevo en el carrito ───────────────────────────────────────────────────
cart_reset();
$kp = WC()->cart->add( 14693 );
$kd = WC()->cart->add( 20, array( 'digitalisimo_domain' => 'nuevo-i1.com' ) );
$_POST = array( 'digitalisimo_hosting_domain_choice' => 1, '_dhd_nonce' => 'n:digitalisimo_hosting_domain_choice', 'dhd' => array( $kp => array( 'mode' => 'own', 'domain' => 'miempresa-i1.com' ) ) );
try { $C::handle_panel(); } catch ( Digi_Test_Redirect $e ) {}
$_POST = array();
$cart = WC()->cart->get_cart();
$shown = $H::cart_item_data( array(), $cart[ $kp ] );
check( 'miempresa-i1.com (ya lo tienes)' === $shown[0]['value'], 'I1: bajo el plan, «Dominio: miempresa-i1.com (ya lo tienes)»' );
check( (bool) preg_grep( '/Tu plan usará miempresa-i1\.com\. Tu carrito todavía tiene nuevo-i1\.com: se registrará aparte, sin el hosting/', notices( 'notice' ) ), 'I1: al guardar se avisa que nuevo-i1.com sigue en el carrito y se registrará aparte: ' . json_encode( notices( 'notice' ) ) );
// El pedido como lo arma WooCommerce: cada línea pasa por woocommerce_checkout_create_order_line_item.
$items = array();
foreach ( array( $kp => 14693, $kd => 20 ) as $k => $pid ) { $it = new Digi_Test_Item( $pid, 'Línea ' . $pid ); $H::order_item_domain( $it, $k, $cart[ $k ], null ); $items[] = $it; }
$o = digi_order( $items, array( 'email' => 'ana@miempresa-i1.com' ) );
$o->update_status( 'processing' ); digi_run_queue();
$adds = array_values( array_filter( $GLOBALS['webuzo']['calls'], function ( $c ) { return 'add_user' === $c['act'] && ! empty( $c['fields']['create_user'] ); } ) );
$last = end( $adds );
check( $last && 'miempresa-i1.com' === $last['fields']['domain'], 'I1: la venta automática crea la cuenta para miempresa-i1.com, el mismo dominio que dijo el carrito: ' . json_encode( $last ? $last['fields']['domain'] : null ) );
$x = service_of( 'nuevo-i1.com' );
check( isset( $GLOBALS['nc']['domains']['nuevo-i1.com'] ) && $x && $P::is_extra( $x ), 'I1: nuevo-i1.com se registra aparte, con su propio servicio de dominio' );
// Un pedido pagado antes de esta versión (sin la marca en la línea del plan) sigue con la regla con la que empezó.
$o2 = buy( array( array( 14693, 'viejo-propio.com' ), array( 20, 'viejo-nuevo.com' ) ), 'ana@viejo.com' );
$adds = array_values( array_filter( $GLOBALS['webuzo']['calls'], function ( $c ) { return 'add_user' === $c['act'] && ! empty( $c['fields']['create_user'] ); } ) );
check( 'viejo-nuevo.com' === end( $adds )['fields']['domain'], 'I1: un pedido de antes (sin la marca) no cambia de regla al reintentarse' );

// ── I2. El pago de la Store API reconocido por lo que despachó WordPress ─────────────────────────────────────────
$choose = $C::CHOOSE_DOMAIN;
foreach ( array( '_method=POST en un GET' => array( 'GET', '/?rest_route=/wc/store/v1/checkout&_method=POST' ), 'X-HTTP-Method-Override' => array( 'GET', '/?rest_route=/wc/store/v1/checkout' ), 'lote /batch' => array( 'POST', '/wp-json/wc/store/v1/batch' ) ) as $how => $req ) {
	cart_reset();
	WC()->cart->add( 14693 );
	$_SERVER['REQUEST_METHOD'] = $req[0]; $_SERVER['REQUEST_URI'] = $req[1];
	// WordPress despacha la ruta del pago con el método ya resuelto (de _method, de la cabecera o de cada petición del lote).
	apply_filters( 'rest_request_before_callbacks', null, array(), new Digi_Test_Rest( '/wc/store/v1/checkout', 'POST' ) );
	$GLOBALS['notices'] = array(); $C::validate_cart();
	check( in_array( $choose, notices(), true ), 'I2: pagar por la Store API con ' . $how . ' sigue frenando «Elige el dominio…»' );
}
cart_reset();
WC()->cart->add( 14693 );
apply_filters( 'rest_request_before_callbacks', null, array(), new Digi_Test_Rest( '/wc/store/v1/checkout', 'GET' ) );
apply_filters( 'rest_request_before_callbacks', null, array(), new Digi_Test_Rest( '/wc/store/v1/cart/add-item', 'POST' ) );
$GLOBALS['notices'] = array(); $C::validate_cart();
check( ! in_array( $choose, notices(), true ), 'I2: leer el pago (GET) o agregar al carrito no cuenta como pagar: sin el aviso repetido' );

// ── I3. La Store API no deja pagar un dominio nuevo sin los datos del titular ────────────────────────────────────
cart_reset();
WC()->cart->add( 20, array( 'digitalisimo_domain' => 'titular-i3.com' ) );
$ord = digi_order( array(), array( 'phone' => '' ) );
$err = '';
try { $H::maybe_validate_holder_store( $ord, new Digi_Test_Rest( '/wc/store/v1/checkout', 'POST' ) ); } catch ( Exception $e ) { $err = $e->getMessage(); }
check( false !== strpos( $err, 'teléfono' ), 'I3: sin teléfono del titular, el pago por la Store API se rechaza: «' . $err . '»' );
$ord->billing['phone'] = '1234'; $err = '';
try { $H::maybe_validate_holder_store( $ord, new Digi_Test_Rest( '/wc/store/v1/checkout', 'POST' ) ); } catch ( Exception $e ) { $err = $e->getMessage(); }
check( '' !== $err, 'I3: con un teléfono que no sirve, tampoco' );
$ord->billing['phone'] = '33 1234 5678'; $err = '';
try { $H::maybe_validate_holder_store( $ord, new Digi_Test_Rest( '/wc/store/v1/checkout', 'POST' ) ); } catch ( Exception $e ) { $err = $e->getMessage(); }
check( '' === $err, 'I3: con los datos completos se paga' );
$ord->billing['phone'] = ''; $err = '';
try { $H::maybe_validate_holder_store( $ord, new Digi_Test_Rest( '/wc/store/v1/checkout', 'PUT' ) ); } catch ( Exception $e ) { $err = $e->getMessage(); }
check( '' === $err, 'I3: mientras el cliente escribe (PUT del pago de bloques) no se interrumpe' );

// ── M4. Países sin código postal ────────────────────────────────────────────────────────────────────────────────
class Digi_Test_Errors { public $all = array(); public function add( $code, $msg ) { $this->all[ $code ] = $msg; } }
$e = new Digi_Test_Errors();
$H::maybe_validate_holder( array( 'billing_first_name' => 'Ana', 'billing_last_name' => 'Rojas', 'billing_address_1' => 'Av. Arce 100', 'billing_city' => 'La Paz', 'billing_country' => 'BO', 'billing_postcode' => '', 'billing_phone' => '+591 71234567' ), $e );
check( ! isset( $e->all['digitalisimo_hosting_holder'] ), 'M4: en Bolivia (WooCommerce no pide código postal) no se exige: ' . json_encode( $e->all ) );
$f = $H::checkout_fields( array( 'billing' => array( 'billing_postcode' => array( 'required' => false, 'hidden' => true ) ) ) );
check( false === $f['billing']['billing_postcode']['required'], 'M4: el campo del código postal sigue lo que WooCommerce decide para el país' );

// ── M5. El teléfono dice qué sobra ──────────────────────────────────────────────────────────────────────────────
$good = array( 'billing_first_name' => 'Ana', 'billing_last_name' => 'López', 'billing_address_1' => 'Av. Juárez 100', 'billing_city' => 'Guadalajara', 'billing_state' => 'JA', 'billing_postcode' => '44100', 'billing_country' => 'MX' );
foreach ( array( '+52 1 33 1234 5678' => 'Quita el 1 que va después del +52', '044 33 1234 5678' => 'Quita el 044', '045 33 1234 5678' => 'Quita el 045', '01 33 1234 5678' => 'Quita el 01' ) as $phone => $want ) {
	$e = new Digi_Test_Errors(); $H::maybe_validate_holder( array( 'billing_phone' => $phone ) + $good, $e );
	check( false !== strpos( $e->all['digitalisimo_hosting_phone'] ?? '', $want ), 'M5: «' . $phone . '» → «' . $want . '…»: ' . json_encode( $e->all ) );
}

// ── M7. En el pedido, el precio de renovación es el de hoy ──────────────────────────────────────────────────────
renewal_meta( 20, '450' );
$it = new Digi_Test_Item( 20, 'Dominio .com' );
$H::order_item_domain( $it, 'k', array( 'product_id' => 20, 'digitalisimo_domain' => 'hoy.com' ), null );
check( '$450/año' === $it->get_meta( 'Precio de renovación hoy' ) && '' === $it->get_meta( 'Renovación' ), 'M7: la línea del pedido dice «Precio de renovación hoy: $450/año»' );
renewal_meta( 20, '' );

// ── I4. El panel abierto por «Cambiar» se distingue del que pide el dominio ──────────────────────────────────────
cart_reset();
$kp = WC()->cart->add( 14693 );
check( false !== strpos( $C::panel_html(), 'class="digitalisimo-hosting-domain-panel"' ) && false === strpos( $C::panel_html(), '--cambiar' ), 'I4: el panel que pide el dominio lleva sólo su clase de siempre' );
WC()->cart->add( 20, array( 'digitalisimo_domain' => 'ya-elegido.com' ) );
$_GET['dh_cambiar'] = $kp;
$panel = $C::panel_html();
check( false !== strpos( $panel, 'digitalisimo-hosting-domain-panel--cambiar' ) && false !== strpos( $panel, '>Cancelar</a>' ), 'I4: abierto por «Cambiar», lleva la clase …--cambiar y el enlace «Cancelar»' );
unset( $_GET['dh_cambiar'] );

echo "Hosting, revisión crítica del carrito: {$GLOBALS['checks']} comprobaciones correctas.\n";
