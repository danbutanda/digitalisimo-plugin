<?php
// El carrito «estilo Namecheap» de digitalisimo.lat (pendientes del propietario del 2026-11-27), sin WordPress:
//   1. un solo plan por compra, SIEMPRE y sin reemplazar: con un plan en el carrito, otro (o el mismo con otro periodo, o
//      el mismo otra vez) no entra por ningún camino (enlace ?add-to-cart=…&variation_id=…, ficha, Store API, uno agregado
//      sin validar) y el que estaba se queda, con el aviso «Ya tienes un plan en tu carrito…»; dos planes no se pagan;
//   4. bajo la línea del plan, «Dominio: x.com (nuevo, en tu carrito)», «(transferencia)» o «(ya lo tienes)» y «Cambiar»,
//      que abre el panel «Tu dominio» para ese plan;
//   5. con «Simplificar checkout» y un dominio NUEVO en el carrito, el pago pide los datos del titular (aunque la venta
//      automática esté apagada) y los valida (teléfono con lada, 10 dígitos en México); sin dominio sigue simplificado;
//   6. mientras se ve el carrito o el pago, el aviso rojo «Elige el dominio…» no se repite si el panel «Tu dominio» ya lo
//      pide; al pagar sigue frenando;
//   7. el botón del pago dice «Pagar con Mercado Pago» si Mercado Pago es la única forma de pago; con varias, el texto
//      general queda neutro y Mercado Pago lleva el suyo (WooCommerce lo cambia al elegirlo).
// Uso: php tests/hosting-cart-plan.php
require __DIR__ . '/fixtures/hosting-wp.php';
$C = 'Digitalisimo_Hosting_Checkout'; $H = 'Digitalisimo_Hosting';

$GLOBALS['notices'] = array(); $GLOBALS['did'] = array();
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
/** Como WC_Cart: la misma línea suma cantidad; después de agregar corre la acción woocommerce_add_to_cart. */
class Digi_Test_Cart {
	public $cart_contents = array(); public $sessions = 0;
	public function get_cart() { return $this->cart_contents; }
	public function set_session() { $this->sessions++; }
	public function remove_cart_item( $k ) { unset( $this->cart_contents[ $k ] ); return true; }
	public function set_quantity( $k, $q, $refresh = true ) { $this->cart_contents[ $k ]['quantity'] = $q; return true; }
	public function add_to_cart( $pid, $qty = 1, $vid = 0, $variation = array(), $data = array() ) {
		$data = apply_filters( 'woocommerce_add_cart_item_data', $data, $pid, $vid, $qty );
		$key = md5( $pid . '|' . $vid . '|' . serialize( $data ) );
		if ( isset( $this->cart_contents[ $key ] ) ) $this->cart_contents[ $key ]['quantity'] += $qty;
		else $this->cart_contents[ $key ] = array( 'key' => $key, 'product_id' => $pid, 'variation_id' => $vid, 'quantity' => $qty ) + $data;
		do_action( 'woocommerce_add_to_cart', $key, $pid, $qty, $vid, $variation, $data );
		return $key;
	}
}
function cart_reset() { WC()->cart = new Digi_Test_Cart(); $GLOBALS['notices'] = array(); $GLOBALS['did'] = array(); $_POST = $_REQUEST = $_GET = array(); $_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['REQUEST_URI'] = '/carrito/'; }
/**
 * Agregar como WC_Form_Handler (enlace ?add-to-cart=…&variation_id=… o el formulario de la ficha): la validación recibe el
 * PRODUCTO (el padre de la variación) y, en uno variable, la variación como cuarto argumento; después se agrega.
 */
function form_add( $pid, $vid = 0, array $request = array(), $qty = 1 ) {
	$_REQUEST = array( 'add-to-cart' => $pid ) + ( $vid ? array( 'variation_id' => $vid ) : array() ) + $request; $_POST = array(); $_SERVER['REQUEST_METHOD'] = 'GET';
	$GLOBALS['notices'] = array();
	$ok = $vid ? apply_filters( 'woocommerce_add_to_cart_validation', true, $pid, $qty, $vid, array() ) : apply_filters( 'woocommerce_add_to_cart_validation', true, $pid, $qty );
	if ( ! $ok ) return false;
	$k = WC()->cart->add_to_cart( $pid, $qty, $vid );
	$_REQUEST = array();
	return $k;
}
class Digi_Test_Store_Product { public $id; public function __construct( $id ) { $this->id = $id; } public function get_id() { return $this->id; } }
function plans() { $out = array(); foreach ( WC()->cart->get_cart() as $k => $i ) if ( 'hosting' === Digitalisimo_Hosting_Checkout::kind( (int) ( $i['variation_id'] ?? 0 ) ?: (int) $i['product_id'] ) ) $out[ $k ] = (int) ( $i['variation_id'] ?: $i['product_id'] ) . 'x' . $i['quantity']; return array_values( $out ); }
function notices( $type = 'error' ) { return array_values( array_map( function ( $n ) { return $n[1]; }, array_filter( $GLOBALS['notices'], function ( $n ) use ( $type ) { return $n[0] === $type; } ) ) ); }

digi_servers_reset();
digi_store_settings( array( 'ask_domain' => 1, 'simplify_checkout' => 1, 'provision_enabled' => 0 ) );
// Plan variable con cada variación marcada en su editor (el producto padre sin tipo): mensual y anual.
digi_variable( 70, 'Plan Nube', array(
	71 => array( 'Mensual', 150, array( '_digitalisimo_hosting_type' => 'hosting', '_digitalisimo_webuzo_plan' => 'digitalisimo_starter', '_digitalisimo_hosting_period' => 1 ) ),
	72 => array( 'Anual', 1500, array( '_digitalisimo_hosting_type' => 'hosting', '_digitalisimo_webuzo_plan' => 'digitalisimo_starter', '_digitalisimo_hosting_period' => 12 ) ),
) );
digi_product( 50, 'Transferencia de dominio', 250 ); digi_domain( 50, '*', 'transfer' );
Digitalisimo_Hosting_Products::flush();
$GLOBALS['nc']['taken'] = array( 'tengo.com', 'traigo.com' );
Digitalisimo_Hosting::cart_compatibility();

// ── 1. Un solo plan por compra, sin reemplazar nunca ────────────────────────────────────────────────────────────
// Pedido del propietario del 2026-11-27: «no debe reemplazar el plan; sí puedes tener varios planes pero sólo se compran
// por separado, cada uno con su dominio». Siempre (no depende de ningún ajuste): el nuevo no entra y el que estaba se queda.
$another = Digitalisimo_Hosting::ANOTHER_PLAN;
cart_reset();
form_add( 14693 );
check( false === form_add( 14696 ) && array( '14693x1' ) === plans() && in_array( $another, notices(), true ), 'Por enlace: con Starter en el carrito, Pro no entra; Starter se queda, con el aviso «Ya tienes un plan en tu carrito…»: ' . json_encode( array( plans(), notices() ) ) );
check( false !== strpos( $another, 'Cada plan se compra por separado con su dominio' ), 'El aviso explica qué hacer: comprar el otro plan por separado, con su dominio' );
cart_reset();
form_add( 70, 71 );
check( false === form_add( 70, 72 ) && array( '71x1' ) === plans(), 'Por enlace con la variación (?add-to-cart=70&variation_id=72): el anual no reemplaza al mensual; queda el mensual: ' . json_encode( plans() ) );
check( false === form_add( 70, 71 ) && array( '71x1' ) === plans(), 'El mismo plan otra vez tampoco entra (la cantidad sigue en 1)' );
check( true === apply_filters( 'woocommerce_is_sold_individually', false, $GLOBALS['products'][71] ) && false === apply_filters( 'woocommerce_is_sold_individually', false, $GLOBALS['products'][20] ), 'Un plan se vende de a uno (WooCommerce no deja subir su cantidad); un dominio no cambia' );
$k = form_add( 20, 0, array( 'domain_name' => 'nuevo.com' ) );
check( $k && isset( WC()->cart->cart_contents[ $k ] ), 'Con un plan en el carrito, su dominio sí entra' );
update_option( 'digitalisimo_hosting_options', array( 'replace_hosting' => 1 ) + get_option( 'digitalisimo_hosting_options' ) );
check( false === form_add( 14696 ) && array( '71x1' ) === plans(), 'Un sitio que tenía guardado «Reemplazar el plan» tampoco reemplaza: el ajuste ya no existe y se ignora' );
// La Store API (buscador, «Se compran juntos», carrito de bloques) tampoco deja entrar un segundo plan.
$thrown = '';
try { $C::store_api_validate( new Digi_Test_Store_Product( 14693 ), array( 'quantity' => 1, 'cart_item_data' => array() ) ); } catch ( Exception $e ) { $thrown = $e->getMessage(); }
check( $another === $thrown, 'Por la Store API: el segundo plan se rechaza con el mismo aviso («' . $thrown . '»)' );
// Si otro camino lo agregó sin validar (otra extensión, un re-pedido), se quita el NUEVO y queda el que estaba.
WC()->cart->cart_contents['nuevo'] = array( 'key' => 'nuevo', 'product_id' => 14696, 'variation_id' => 0, 'quantity' => 1 );
do_action( 'woocommerce_add_to_cart', 'nuevo', 14696, 1, 0, array(), array() );
check( array( '71x1' ) === plans(), 'Un plan agregado sin validar se quita y queda el que estaba: ' . json_encode( plans() ) );
// Un carrito que ya trae dos planes (de una sesión anterior) o un plan con cantidad 2 no se paga.
WC()->cart->cart_contents['viejo'] = array( 'key' => 'viejo', 'product_id' => 14696, 'variation_id' => 0, 'quantity' => 1 );
check( in_array( $C::ONE_PLAN, $C::cart_errors(), true ), 'Dos planes en el carrito no se pagan: «' . $C::ONE_PLAN . '»' );
unset( WC()->cart->cart_contents['viejo'] );
foreach ( WC()->cart->cart_contents as $kk => $i ) if ( 71 === (int) $i['variation_id'] ) WC()->cart->cart_contents[ $kk ]['quantity'] = 2;
check( in_array( $C::ONE_PLAN, $C::cart_errors(), true ), 'Un plan con cantidad 2 tampoco se paga' );
// Un plan rechazado por otro motivo (dominio propio no válido) tampoco toca el que estaba.
cart_reset();
form_add( 14693 );
check( false === form_add( 14696, 0, array( 'digitalisimo_domain_mode' => 'own', 'digitalisimo_domain' => 'gmail.com' ) ) && array( '14693x1' ) === plans(), 'Un plan rechazado por su dominio no toca el plan que ya estaba' );
check( ! in_array( 'replace_hosting', Digitalisimo_Hosting::MCP_WRITABLE, true ) && false === strpos( ( function () { ob_start(); Digitalisimo_Hosting::page(); return ob_get_clean(); } )(), 'hosting[replace_hosting]' ), 'La casilla «Reemplazar el plan» ya no está en los ajustes ni se escribe por MCP' );

// ── 4. El plan enlazado a su dominio ────────────────────────────────────────────────────────────────────────────
cart_reset();
$kp = form_add( 14693 );
$kd = form_add( 20, 0, array( 'domain_name' => 'nuevo.com' ) );
$cart = WC()->cart->get_cart();
$rows = $H::cart_item_data( array(), $cart[ $kp ] );
check( 1 === count( $rows ) && 'Dominio' === $rows[0]['name'] && 'nuevo.com (nuevo, en tu carrito)' === $rows[0]['value'], 'Bajo el plan: «Dominio: nuevo.com (nuevo, en tu carrito)»: ' . json_encode( $rows ) );
check( false !== strpos( $rows[0]['display'], '>Cambiar</a>' ) && false !== strpos( $rows[0]['display'], 'dh_cambiar=' . $kp . '#dh-dominio' ), 'Con el enlace «Cambiar» al panel del carrito para ese plan' );
WC()->store_api = true;
$rows = $H::cart_item_data( array(), $cart[ $kp ] );
check( ! isset( $rows[0]['display'] ) && 'nuevo.com (nuevo, en tu carrito)' === $rows[0]['value'], 'En la Store API (carrito de bloques) va como texto, sin HTML' );
WC()->store_api = false;
check( '' === $C::panel_html(), 'Con dominio en el carrito, el panel «Tu dominio» no sale solo' );
$_GET['dh_cambiar'] = $kp;
$panel = $C::panel_html();
check( false !== strpos( $panel, 'id="dh-dominio"' ) && false !== strpos( $panel, 'Ahora: nuevo.com.' ) && false !== strpos( $panel, 'digitalisimo-domain-search' ), '«Cambiar» abre el panel para ese plan, con el dominio de ahora y el buscador para elegir otro' );
// «Uno que ya tengo» desde el panel: el plan pasa a ese dominio.
$_POST = array( 'digitalisimo_hosting_domain_choice' => 1, '_dhd_nonce' => 'n:digitalisimo_hosting_domain_choice', 'dhd' => array( $kp => array( 'mode' => 'own', 'domain' => 'tengo.com' ) ) );
try { $C::handle_panel(); } catch ( Digi_Test_Redirect $e ) {}
$rows = $H::cart_item_data( array(), WC()->cart->get_cart()[ $kp ] );
check( 'tengo.com (ya lo tienes)' === $rows[0]['value'], 'Elegido «Uno que ya tengo»: «Dominio: tengo.com (ya lo tienes)»: ' . json_encode( $rows ) );
// Y de vuelta a «Dominio nuevo»: deja tengo.com y vuelve al del carrito.
$_POST = array( 'digitalisimo_hosting_domain_choice' => 1, '_dhd_nonce' => 'n:digitalisimo_hosting_domain_choice', 'dhd' => array( $kp => array( 'mode' => 'new', 'domain' => '' ) ) );
try { $C::handle_panel(); } catch ( Digi_Test_Redirect $e ) {}
$rows = $H::cart_item_data( array(), WC()->cart->get_cart()[ $kp ] );
check( 'nuevo.com (nuevo, en tu carrito)' === $rows[0]['value'] && empty( WC()->cart->get_cart()[ $kp ]['digitalisimo_domain'] ), '«Dominio nuevo» desde el panel: el plan deja el que ya tenía y vuelve a nuevo.com' );
$_POST = array(); unset( $_GET['dh_cambiar'] );
// Transferencia y el dominio con el que se agregó desde el buscador.
cart_reset();
$kp = form_add( 14693 );
WC()->cart->cart_contents['t'] = array( 'key' => 't', 'product_id' => 50, 'variation_id' => 0, 'quantity' => 1, 'digitalisimo_domain' => 'traigo.com' );
$rows = $H::cart_item_data( array(), WC()->cart->get_cart()[ $kp ] );
check( 'traigo.com (transferencia)' === $rows[0]['value'], 'Con una transferencia: «Dominio: traigo.com (transferencia)»' );
WC()->cart->cart_contents['m'] = array( 'key' => 'm', 'product_id' => 21, 'variation_id' => 0, 'quantity' => 1, 'digitalisimo_domain' => 'otro.mx' );
WC()->cart->cart_contents[ $kp ]['digitalisimo_for_domain'] = 'otro.mx';
$rows = $H::cart_item_data( array(), WC()->cart->get_cart()[ $kp ] );
check( 'otro.mx (nuevo, en tu carrito)' === $rows[0]['value'], 'Con dos dominios, el plan muestra el dominio con el que se agregó (el mismo que usa la venta automática)' );

// ── 5. Datos del titular ────────────────────────────────────────────────────────────────────────────────────────
$wc_fields = array( 'billing' => array(
	'billing_first_name' => array( 'label' => 'Nombre', 'required' => true ), 'billing_last_name' => array( 'label' => 'Apellidos', 'required' => true ),
	'billing_country' => array( 'type' => 'country', 'label' => 'País', 'required' => true ), 'billing_address_1' => array( 'label' => 'Dirección de la calle', 'required' => true ),
	'billing_city' => array( 'label' => 'Localidad / Ciudad', 'required' => true ), 'billing_state' => array( 'type' => 'state', 'label' => 'Región / Estado', 'required' => true ),
	'billing_postcode' => array( 'label' => 'Código postal', 'required' => true ), 'billing_phone' => array( 'label' => 'Teléfono', 'required' => true ), 'billing_email' => array( 'label' => 'Correo', 'required' => true ),
	'billing_company' => array( 'label' => 'Empresa' ),
), 'order' => array( 'order_comments' => array() ) );
cart_reset();
form_add( 14693 );
$f = $H::maybe_checkout_fields( $wc_fields );
check( array( 'billing_first_name', 'billing_phone', 'billing_email' ) === array_keys( $f['billing'] ), 'Sin dominio nuevo: el pago sigue simplificado (nombre, teléfono y correo)' );
form_add( 20, 0, array( 'domain_name' => 'titular.com' ) );
$f = $H::maybe_checkout_fields( $wc_fields );
$need = array( 'billing_last_name', 'billing_country', 'billing_address_1', 'billing_city', 'billing_state', 'billing_postcode' );
$ok = true; foreach ( $need as $key ) $ok = $ok && ! empty( $f['billing'][ $key ]['required'] );
check( $ok && ! isset( $f['billing']['billing_company'] ) && ! isset( $f['order'] ), 'Con un dominio nuevo (y la venta automática apagada): apellidos, país, dirección, ciudad, estado y código postal, obligatorios: ' . json_encode( array_keys( $f['billing'] ) ) );
check( 'Dirección (calle y número)' === $f['billing']['billing_address_1']['label'] && 'state' === $f['billing']['billing_state']['type'] && 'country' === $f['billing']['billing_country']['type'] && false !== strpos( $f['billing']['billing_phone']['description'] ?? '', 'lada' ), 'Las etiquetas en llano, país y estado como listas y el teléfono con su ayuda («con lada»)' );
$f2 = $H::maybe_checkout_fields( array( 'billing' => array( 'billing_first_name' => array(), 'billing_phone' => array(), 'billing_email' => array() ) ) );
check( isset( $f2['billing']['billing_address_1'], $f2['billing']['billing_country'], $f2['billing']['billing_state'] ) && 'country' === $f2['billing']['billing_country']['type'], 'Aunque otro plugin ya hubiera quitado los campos de dirección, se agregan' );
class Digi_Test_Errors { public $all = array(); public function add( $code, $msg ) { $this->all[ $code ] = $msg; } }
$e = new Digi_Test_Errors();
$H::maybe_validate_holder( array( 'billing_first_name' => 'Ana', 'billing_phone' => '1234', 'billing_country' => 'MX' ), $e );
check( false !== strpos( $e->all['digitalisimo_hosting_holder'] ?? '', 'apellidos, dirección, ciudad, código postal, estado' ) && false !== strpos( $e->all['digitalisimo_hosting_phone'] ?? '', 'con lada' ), 'Al pagar: dice qué datos del titular faltan y que el teléfono va con lada: ' . json_encode( $e->all ) );
$good = array( 'billing_first_name' => 'Ana', 'billing_last_name' => 'López', 'billing_address_1' => 'Av. Juárez 100', 'billing_city' => 'Guadalajara', 'billing_state' => 'JA', 'billing_postcode' => '44100', 'billing_country' => 'MX', 'billing_phone' => '33 1234 5678' );
$e = new Digi_Test_Errors(); $H::maybe_validate_holder( $good, $e );
check( ! $e->all && '+52.3312345678' === Digitalisimo_Hosting_Provisioning::phone( '33 1234 5678', 'MX' ), 'Datos completos y teléfono de 10 dígitos: pasa (se manda como +52.3312345678)' );
$e = new Digi_Test_Errors(); $H::maybe_validate_holder( array( 'billing_phone' => '+52 33 1234 5678' ) + $good, $e );
check( ! $e->all, 'Con +52 delante también' );
$e = new Digi_Test_Errors(); $H::maybe_validate_holder( array( 'billing_phone' => '3312 345' ) + $good, $e );
check( isset( $e->all['digitalisimo_hosting_phone'] ), 'Un teléfono corto no pasa' );
$e = new Digi_Test_Errors(); $H::maybe_validate_holder( array( 'billing_phone' => '331 234 567' ) + $good, $e );
check( false !== strpos( $e->all['digitalisimo_hosting_phone'] ?? '', '10 dígitos' ), 'En México, 9 dígitos no pasan («10 dígitos con lada»)' );
$e = new Digi_Test_Errors(); $H::maybe_validate_holder( array( 'billing_first_name' => 'Ana López', 'billing_last_name' => '' ) + $good, $e );
check( ! $e->all, 'Un nombre con apellido en el mismo campo vale (el registro lo separa)' );
cart_reset();
form_add( 14693 );
$e = new Digi_Test_Errors(); $H::maybe_validate_holder( array( 'billing_phone' => '1' ), $e );
check( ! $e->all, 'Sin dominio nuevo no se pide nada más al pagar' );
WC()->cart->cart_contents['t'] = array( 'key' => 't', 'product_id' => 50, 'variation_id' => 0, 'quantity' => 1, 'digitalisimo_domain' => 'traigo.com' );
$f = $H::maybe_checkout_fields( $wc_fields );
check( ! isset( $f['billing']['billing_address_1'] ), 'Sólo una transferencia: sigue simplificado (el registrador conserva el titular que ya tiene)' );

// ── 6. Sin el aviso rojo repetido cuando el panel ya pide el dominio ─────────────────────────────────────────────
cart_reset();
form_add( 14693 );
$choose = $C::CHOOSE_DOMAIN;
check( '' !== $C::panel_html(), 'Plan sin dominio: el panel «Tu dominio» lo pide' );
$GLOBALS['notices'] = array(); $C::validate_cart();
check( ! in_array( $choose, notices(), true ), 'Viendo el carrito o el pago: sin el aviso rojo «Elige el dominio…» (ya lo pide el panel)' );
$_SERVER['REQUEST_METHOD'] = 'POST'; $_SERVER['REQUEST_URI'] = '/wp-json/wc/store/v1/cart/add-item';
$GLOBALS['notices'] = array(); $C::validate_cart();
check( ! in_array( $choose, notices(), true ), 'Agregando por la Store API tampoco' );
$_SERVER['REQUEST_URI'] = '/wp-json/wc/store/v1/checkout';
$GLOBALS['notices'] = array(); $C::validate_cart();
check( in_array( $choose, notices(), true ), 'Al pagar con el checkout de bloques sí frena' );
$_SERVER['REQUEST_URI'] = '/finalizar-compra/?wc-ajax=checkout'; $GLOBALS['did']['woocommerce_checkout_process'] = 1;
$GLOBALS['notices'] = array(); $C::validate_cart();
check( in_array( $choose, notices(), true ), 'Al pagar con el checkout clásico sí frena' );
cart_reset();
form_add( 14693 );
update_option( 'digitalisimo_hosting_options', array( 'ask_domain' => 0, 'require_domain_hosting' => 1 ) + get_option( 'digitalisimo_hosting_options' ) );
$GLOBALS['notices'] = array(); $C::validate_cart();
check( '' === $C::panel_html() && in_array( $choose, notices(), true ), 'Sin el panel (no se pregunta el dominio), el aviso sigue saliendo' );
update_option( 'digitalisimo_hosting_options', array( 'ask_domain' => 1, 'require_domain_hosting' => 0 ) + get_option( 'digitalisimo_hosting_options' ) );

// ── 7. El botón del pago ────────────────────────────────────────────────────────────────────────────────────────
$mp = (object) array( 'id' => 'woo-mercado-pago-basic', 'order_button_text' => null );
$bacs = (object) array( 'id' => 'bacs', 'order_button_text' => null );
$paypal = (object) array( 'id' => 'ppcp-gateway', 'order_button_text' => 'Pagar con PayPal' );
WC()->gateways->list = array( 'woo-mercado-pago-basic' => $mp );
check( 'Pagar con Mercado Pago' === apply_filters( 'woocommerce_order_button_text', 'Realizar el pedido' ), 'Sólo Mercado Pago: el botón dice «Pagar con Mercado Pago»' );
check( 'Pagar con Mercado Pago' === apply_filters( 'woocommerce_pay_order_button_text', 'Pagar el pedido' ), 'También al pagar un pedido pendiente (la renovación)' );
WC()->gateways->list = array( 'bacs' => $bacs, 'woo-mercado-pago-basic' => $mp, 'ppcp-gateway' => $paypal );
check( 'Realizar el pedido' === apply_filters( 'woocommerce_order_button_text', 'Realizar el pedido' ), 'Con varias formas de pago, el texto general queda neutro' );
check( 'Pagar con Mercado Pago' === $mp->order_button_text && null === $bacs->order_button_text && 'Pagar con PayPal' === $paypal->order_button_text, 'Mercado Pago lleva «Pagar con Mercado Pago» (WooCommerce lo pone al elegirlo); las demás no se tocan' );
WC()->gateways->list = array( 'bacs' => $bacs );
check( 'Realizar el pedido' === apply_filters( 'woocommerce_order_button_text', 'Realizar el pedido' ), 'Sin Mercado Pago, nada cambia' );
update_option( 'digitalisimo_hosting_options', array( 'enabled' => 0 ) + get_option( 'digitalisimo_hosting_options' ) );
WC()->gateways->list = array( 'woo-mercado-pago-basic' => (object) array( 'id' => 'woo-mercado-pago-basic', 'order_button_text' => null ) );
check( 'Realizar el pedido' === apply_filters( 'woocommerce_order_button_text', 'Realizar el pedido' ), 'Con Hosting desactivado, el botón no cambia' );

echo "Hosting, carrito estilo registrador: {$GLOBALS['checks']} comprobaciones correctas.\n";
