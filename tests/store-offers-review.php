<?php
/**
 * Revisión crítica del módulo «Ofertas» (tienda/fase-3), con WordPress y WooCommerce simulados y el módulo Complementos
 * real (tests/fixtures/store-wp.php y store-db.php). Cada caso falla con el código anterior:
 * - A1: el pedido hijo no usa `parent` (con las tablas propias de pedidos, borrar el padre borraría el hijo pagado y los
 *   informes lo contarían como reembolso): la relación vive en sus metas;
 * - A2: la oferta en el carrito no regala complementos: con el flujo real de filtros (lo que manda el navegador por POST
 *   o en la dirección) el renglón de la oferta queda sin complementos y a su precio;
 * - A3 y B2: sólo el dueño ve y acepta la oferta tras la compra (con cliente: su sesión; invitado: la misma regla de la
 *   tienda, el correo de la sesión o los primeros 10 minutos), dentro de su ventana de tiempo y sólo en pedidos hechos
 *   después de crear la oferta;
 * - A5: sólo productos simples o variaciones de un producto variable (nada de suscripciones); un carrito recurrente de
 *   Suscripciones no se toca;
 * - B1, B4 y B6: «No, gracias» sólo con una oferta tras la compra que existe; padre reembolsado cancela el hijo pendiente;
 *   un hijo de $0 que dejó una petición cortada se limpia y se vuelve a crear; un ID de reembolso no truena; la lista de
 *   hijos se lee de la base (dos aceptaciones a la vez no se pisan); el precio usa get_price() con sus filtros.
 * Falla con el código anterior.
 */
require __DIR__ . '/fixtures/store-wp.php';
require __DIR__ . '/fixtures/store-db.php';
define( 'DIGITALISIMO_STORE_DIR', realpath( __DIR__ . '/../digitalisimo-store' ) . '/' );
define( 'DIGITALISIMO_STORE_FILE', WP_PLUGIN_DIR . '/digitalisimo-store/digitalisimo-store.php' );
define( 'DIGITALISIMO_STORE_VERSION', '1.0.0' );
require DIGITALISIMO_STORE_DIR . 'includes/class-lock.php';
foreach ( array( 'fields', 'groups', 'uploads', 'cart' ) as $part ) require DIGITALISIMO_STORE_DIR . 'modules/addons/class-' . $part . '.php';
foreach ( array( 'offers', 'cart', 'after' ) as $part ) require DIGITALISIMO_STORE_DIR . 'modules/offers/class-' . $part . '.php';

use Digitalisimo\Store\Addons\Groups;
use Digitalisimo\Store\Offers\After;
use Digitalisimo\Store\Offers\Cart;
use Digitalisimo\Store\Offers\Offers;

function is_product() { return false; }
function wp_kses_post( $h ) { return $h; }
function wp_create_nonce( $action ) { return 'n-' . md5( $action ); }
function wp_verify_nonce( $nonce, $action ) { return 'n-' . md5( $action ) === $nonce; }
eval( 'namespace Digitalisimo\\Store\\Offers; function usleep( $microseconds ) {}' );

/** Carrito que imita a WC_Cart::add_to_cart: primero woocommerce_add_cart_item_data, luego woocommerce_add_cart_item. */
class Review_Cart extends Store_Test_Cart {
	public $cart_contents = array(), $n = 0, $recurring_cart_key = '';
	public function get_cart() { return $this->cart_contents; }
	public function get_cart_contents() { return $this->cart_contents; }
	public function set_cart_contents( $contents ) { $this->cart_contents = $contents; }
	public function add_to_cart( $product_id, $qty = 1, $variation_id = 0, $variation = array(), $data = array() ) {
		$data = (array) apply_filters( 'woocommerce_add_cart_item_data', $data, $product_id, $variation_id, $qty );
		$key  = 'k' . ( ++$this->n );
		$item = array_merge( $data, array( 'key' => $key, 'product_id' => $product_id, 'variation_id' => $variation_id, 'quantity' => $qty, 'data' => store_test_fresh( $variation_id ? $variation_id : $product_id ) ) );
		$this->cart_contents[ $key ] = apply_filters( 'woocommerce_add_cart_item', $item, $key );
		return $key;
	}
	public function remove_cart_item( $key ) { unset( $this->cart_contents[ $key ] ); return true; }
	public function set_quantity( $key, $qty, $refresh = true ) { $this->cart_contents[ $key ]['quantity'] = $qty; return true; }
}
$GLOBALS['store_products_only'] = true;
$GLOBALS['store_products'][10] = new Store_Test_Meta_Product( 10, '1000', array() ); // Taladro (activa las ofertas).
$GLOBALS['store_products'][8]  = new Store_Test_Meta_Product( 8, '200', array() );   // Taza (oferta en el carrito).
$GLOBALS['store_products'][12] = new Store_Test_Meta_Product( 12, '500', array() );  // Garantía (tras la compra).
update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );

// A2 · Con un grupo de complementos para toda la tienda (opcional, con costo), aceptar la oferta mandando el campo a mano.
$group  = Groups::save_group( array( 'name' => 'Para todos', 'all_products' => true, 'addons' => array( array( 'name' => 'Grabado', 'type' => 'custom_text', 'price' => 80 ) ) ) );
$addons = Groups::for_product( 8 );
\Digitalisimo\Store\Addons\Cart::init();
Cart::init();
$offer = Offers::save( array( 'name' => 'Taza con 20 %', 'type' => 'cart', 'product_id' => 8, 'discount_type' => 'percent', 'discount_value' => 20, 'triggers' => array( 'products' => array( 10 ) ) ) );
store_check( is_array( $offer ) && 1 === count( $addons ), 'Preparación: la oferta y un complemento opcional con costo para toda la tienda.' );
foreach ( array( 'POST' => '_POST', 'dirección' => '_GET' ) as $label => $source ) {
	$cart = new Review_Cart();
	$cart->add_to_cart( 10, 1 );
	$GLOBALS[ $source ] = array( 'offer' => $offer['id'], 'accept' => '1', 'addon-' . $addons[0]['field_name'] => 'Juan' );
	$key = Cart::accept( $offer['id'], $cart );
	$GLOBALS[ $source ] = array();
	do_action( 'woocommerce_before_calculate_totals', $cart );
	$line = is_string( $key ) ? $cart->cart_contents[ $key ] : array();
	store_check( is_string( $key ) && empty( $line['addons'] ) && 160.0 === (float) $line['data']->get_price(), "A2 ({$label}): el renglón de la oferta va sin complementos y a $160 (no regala un grabado de $80)." );
	store_check( array() === \Digitalisimo\Store\Addons\Cart::item_data( array(), $line ), "A2 ({$label}): el carrito no muestra complementos en la oferta." );
	$from_session = Cart::from_session( array( 'product_id' => 8, 'variation_id' => 0, 'data' => store_test_fresh( 8 ), 'addons' => array( array( 'name' => 'Grabado', 'value' => 'Juan', 'price' => 80 ) ) ), array( Cart::KEY => $offer['id'], 'addons' => array( array( 'name' => 'Grabado', 'value' => 'Juan', 'price' => 80 ) ) ) );
	store_check( empty( $from_session['addons'] ), "A2 ({$label}): una sesión con complementos en la oferta los pierde al cargarse." );
}
// Sin oferta, el mismo producto con el campo sí lleva su grabado (los complementos siguen funcionando).
$cart = new Review_Cart();
$_POST = array( 'addon-' . $addons[0]['field_name'] => 'Juan' );
$plain = $cart->add_to_cart( 8, 1 );
$_POST = array();
do_action( 'woocommerce_before_calculate_totals', $cart );
store_check( 280.0 === (float) $cart->cart_contents[ $plain ]['data']->get_price(), 'Sin oferta, la taza con grabado cuesta $280 (los complementos siguen igual).' );
Groups::delete_group( $group['id'] );
Groups::reset();

// A5 · Sólo productos simples o variaciones de un producto variable; nada de suscripciones.
$types = array( 21 => 'grouped', 22 => 'external', 23 => 'subscription', 24 => 'variable-subscription', 25 => 'subscription_variation', 26 => 'booking', 27 => 'variation', 28 => 'variation' );
foreach ( $types as $id => $type ) {
	$GLOBALS['store_products'][ $id ]       = new Store_Test_Meta_Product( $id, '100', array() );
	$GLOBALS['store_products'][ $id ]->type = $type;
}
$GLOBALS['store_products'][20]       = new Store_Test_Meta_Product( 20, '100', array() );
$GLOBALS['store_products'][20]->type = 'variable';
$GLOBALS['store_products'][29]       = new Store_Test_Meta_Product( 29, '100', array() );
$GLOBALS['store_products'][29]->type = 'variable-subscription';
$GLOBALS['store_products'][27]->parent = 20;
$GLOBALS['store_products'][28]->parent = 29;
foreach ( array( 21, 22, 23, 24, 25, 26, 28 ) as $id ) {
	store_check( is_wp_error( Offers::sanitize( array( 'name' => 'X', 'type' => 'cart', 'product_id' => $id ) ) ), "A5: un producto {$types[ $id ]}" . ( 28 === $id ? ' (de un variable de suscripción)' : '' ) . ' no sirve como oferta.' );
}
store_check( ! is_wp_error( Offers::sanitize( array( 'name' => 'X', 'type' => 'cart', 'product_id' => 27 ) ) ) && ! is_wp_error( Offers::sanitize( array( 'name' => 'X', 'type' => 'cart', 'product_id' => 8 ) ) ), 'A5: un producto simple o una variación de un variable sí.' );
eval( 'class WC_Subscriptions_Product { public static function is_subscription( $p ) { return 8 === ( is_object( $p ) ? $p->get_id() : (int) $p ); } }' );
store_check( is_wp_error( Offers::sanitize( array( 'name' => 'X', 'type' => 'cart', 'product_id' => 8 ) ) ), 'A5: lo que Suscripciones marca como suscripción tampoco.' );
// Un carrito recurrente de Suscripciones (sus copias del carrito para calcular renovaciones) no se toca.
$recurring = new Review_Cart();
$recurring->recurring_cart_key = '2026_12_02_monthly';
$recurring->cart_contents['r1'] = array( 'product_id' => 8, 'variation_id' => 0, 'quantity' => 1, 'data' => store_test_fresh( 8 ), Cart::KEY => $offer['id'] );
Cart::before_totals( $recurring );
store_check( isset( $recurring->cart_contents['r1'] ), 'A5: el carrito recurrente de Suscripciones no se toca (su copia no trae el producto que activa la oferta).' );
$GLOBALS['store_products'][8]->type = 'simple';

// A1, A3, B2 · Oferta tras la compra.
After::init();
$after = Offers::save( array( 'name' => 'Garantía', 'type' => 'after', 'product_id' => 12, 'discount_type' => 'percent', 'discount_value' => 10, 'triggers' => array( 'products' => array( 10 ) ) ) );
$made  = function ( $id, $status = 'processing', $extra = array() ) {
	store_test_order( $id, $status, array() );
	$GLOBALS['store_db']['orders'][ $id ] = array_merge( $GLOBALS['store_db']['orders'][ $id ], array( 'items' => array( new Store_Test_Item( 'Taladro', 1, 10, 1000 ) ), 'total' => 1000.0, 'customer' => 0, 'created' => time() ), $extra );
	return wc_get_order( $id );
};
$GLOBALS['wp']['user'] = 0;
// Invitado: con la clave y en los primeros 10 minutos, sí; pasados, sólo si el correo de su sesión es el del pedido.
$made( 70 );
store_check( After::can_view( wc_get_order( 70 ), 'wc_order_clave70' ), 'A3: invitado con la clave, recién comprado: sí la ve.' );
$made( 71, 'processing', array( 'created' => time() - 20 * MINUTE_IN_SECONDS ) );
store_check( ! After::can_view( wc_get_order( 71 ), 'wc_order_clave71' ), 'A3: invitado con la clave pero 20 minutos después y sin su sesión: no (la clave sola no basta, como en la tienda).' );
WC()->session->set( 'customer', array( 'email' => 'ana@example.test' ) );
store_check( After::can_view( wc_get_order( 71 ), 'wc_order_clave71' ), 'A3: con el correo del pedido en su sesión, sí.' );
WC()->session->set( 'customer', array() );
// Con cliente: hace falta su sesión (la clave no basta).
$made( 72, 'processing', array( 'customer' => 7 ) );
store_check( ! After::can_view( wc_get_order( 72 ), 'wc_order_clave72' ), 'A3: pedido de un cliente con cuenta: la clave sola no basta.' );
$GLOBALS['wp']['user'] = 7;
store_check( After::can_view( wc_get_order( 72 ), '' ), 'A3: con la sesión de ese cliente, sí.' );
$GLOBALS['wp']['user'] = 8;
store_check( ! After::can_view( wc_get_order( 72 ), 'wc_order_clave72' ), 'A3: con la sesión de otro cliente, no.' );
$GLOBALS['wp']['user'] = 0;
// B2: ventana de tiempo y sólo pedidos hechos después de crear la oferta.
$made( 73, 'processing', array( 'created' => time() - 3 * DAY_IN_SECONDS ) );
store_check( null === After::offer_for( wc_get_order( 73 ) ), 'B2: a un pedido de hace tres días ya no se le ofrece nada.' );
$made( 74, 'processing', array( 'created' => $after['created'] - 60 ) );
store_check( null === After::offer_for( wc_get_order( 74 ) ), 'B2: a un pedido anterior a la oferta no se le ofrece (no se reabren compras viejas).' );
// A1: el hijo no usa parent; la relación queda en sus metas.
$made( 75, 'on-hold', array( 'payment_method' => 'oxxo' ) );
$child = After::accept( wc_get_order( 75 ), $after['id'] );
store_check( is_object( $child ) && 0 === $child->get_parent_id() && 75 === (int) $GLOBALS['store_db']['orders_meta'][ $child->get_id() ]['_digitalisimo_offer_parent'] && 75 === (int) $GLOBALS['store_db']['orders_meta'][ $child->get_id() ]['_wpfunnels_offer_parent_id'], 'A1: el pedido hijo no tiene parent (borrar el padre no lo borra); la relación vive en sus metas.' );
// B4: la lista de hijos se lee de la base: un objeto viejo del padre (otra petición) no vuelve a ofrecer lo aceptado.
$made( 76 );
$stale = wc_get_order( 76 );
After::accept( wc_get_order( 76 ), $after['id'] );
store_check( null === After::offer_for( $stale ) && array( $after['id'] ) === array_values( Offers::children( 76 ) ), 'B4: con el padre cargado antes de aceptar, la oferta ya no se ofrece (los hijos se leen de la base).' );
// B4: padre reembolsado cancela el hijo pendiente.
$made( 77 );
$c77 = After::accept( wc_get_order( 77 ), $after['id'] );
$GLOBALS['store_db']['orders'][77]['status'] = 'refunded';
do_action( 'woocommerce_order_status_refunded', 77 );
store_check( 'cancelled' === $GLOBALS['store_db']['orders'][ $c77->get_id() ]['status'], 'B4: el padre reembolsado cancela el hijo pendiente de pago.' );
// B4: una petición cortada dejó un hijo de $0 sin renglones (con su clave; la meta como TEXTO, como la guarda MySQL): el
// siguiente clic lo limpia y crea el bueno. Revisión 2: antes respondía «ya no está disponible» porque el hijo roto contaba
// como aceptado, y nunca se reparaba.
$made( 78 );
$broken = wc_create_order( array( 'created_via' => 'digitalisimo-offer' ) );
$broken->update_meta_data( Offers::CHILD_KEY, '78:' . $after['id'] );
$broken->update_meta_data( Offers::CHILD_PARENT, '78' );
$broken->update_meta_data( Offers::CHILD_OFFER, $after['id'] );
$broken->save_meta_data();
$GLOBALS['store_db']['orders'][ $broken->get_id() ]['created'] = time() - 60;
$fixed = After::accept( wc_get_order( 78 ), $after['id'] );
store_check( ! is_wp_error( $fixed ) && is_object( $fixed ) && 450.0 === $fixed->get_total() && false === wc_get_order( $broken->get_id() ), 'B4: un hijo de $0 que quedó a medias (hace un minuto) se borra y se crea uno completo ($450): nunca se manda a pagar $0.' );
// Revisión 2: uno a medias de hace un instante puede ser la otra petición del doble clic trabajando: no se borra.
$made( 81 );
$young = wc_create_order( array( 'created_via' => 'digitalisimo-offer' ) );
$young->update_meta_data( Offers::CHILD_KEY, '81:' . $after['id'] );
$young->update_meta_data( Offers::CHILD_PARENT, '81' );
$young->update_meta_data( Offers::CHILD_OFFER, $after['id'] );
$young->save_meta_data();
$wait = After::accept( wc_get_order( 81 ), $after['id'] );
store_check( is_wp_error( $wait ) && 'digitalisimo_store_offer_busy' === $wait->get_error_code() && false !== wc_get_order( $young->get_id() ), 'Revisión 2: un hijo a medias recién creado no se borra: se pide esperar (es la otra petición del doble clic).' );
// B4: un ID de reembolso no truena (ni se le ofrece nada).
store_test_order( 79, 'completed', array() );
$GLOBALS['store_db']['orders'][79]['type'] = 'shop_order_refund';
store_check( '' === After::render( wc_get_order( 79 ), 'wc_order_clave79' ) && ! After::can_view( wc_get_order( 79 ), 'wc_order_clave79' ), 'B4: un reembolso no se puede ver ni aceptar.' );
// B1: «No, gracias» sólo con una oferta tras la compra que existe.
$made( 80 );
After::decline( wc_get_order( 80 ), 'ofnoexiste1' );
After::decline( wc_get_order( 80 ), $offer['id'] );
store_check( ! isset( $GLOBALS['store_db']['orders_meta'][80][ Offers::PARENT_DECLINED ] ) && false === get_option( Offers::STATS ), 'B1: «No, gracias» con una oferta que no existe o que no es tras la compra no escribe nada.' );
// Revisión 2 · 4: un producto que ya no sirve como oferta (pasó a ser de suscripción) deja de ofrecerse.
$GLOBALS['store_products'][31] = new Store_Test_Meta_Product( 31, '100', array() );
$o31 = Offers::save( array( 'name' => 'Cambia de tipo', 'type' => 'cart', 'product_id' => 31 ) );
$GLOBALS['store_products'][31]->type = 'subscription';
store_check( is_array( $o31 ) && null === Offers::product( $o31 ), 'Revisión 2: un producto que dejó de ser simple ya no se ofrece.' );
// Revisión 2 · 5: el padre a la papelera o borrado cancela su hijo pendiente.
foreach ( array( 'woocommerce_trash_order' => 82, 'woocommerce_before_delete_order' => 83 ) as $hook => $pid ) {
	$made( $pid );
	$kid = After::accept( wc_get_order( $pid ), $after['id'] );
	do_action( $hook, $pid, wc_get_order( $pid ) );
	store_check( is_object( $kid ) && 'cancelled' === $GLOBALS['store_db']['orders'][ $kid->get_id() ]['status'], "Revisión 2: con {$hook}, el hijo pendiente se cancela." );
}
// B6: el precio usa get_price() con sus filtros (precios por rol, otra moneda), igual que el carrito.
class Filtered_Product extends Store_Test_Meta_Product { public function get_price( $context = 'view' ) { return 'view' === $context ? 400 : $this->price; } }
$GLOBALS['store_products'][12] = new Filtered_Product( 12, '500', array() );
store_check( 360.0 === Offers::unit_price( $after ), 'B6: el precio de la oferta parte del precio que ve el cliente ($400 con sus filtros, menos 10 %).' );
// Revisión 2 · 2: en el carrito el renglón parte del precio guardado ('edit'): la tienda le vuelve a aplicar sus filtros al
// mostrarlo y cobrarlo, y aplicarlos dos veces daría otro precio.
$GLOBALS['store_products'][13] = new Filtered_Product( 13, '500', array() );
$c13 = Offers::save( array( 'name' => 'Filtrada', 'type' => 'cart', 'product_id' => 13, 'discount_type' => 'percent', 'discount_value' => 10 ) );
$line13 = Cart::add_cart_item( array( 'product_id' => 13, 'variation_id' => 0, 'quantity' => 1, 'data' => store_test_fresh( 13 ), Cart::KEY => $c13['id'] ) );
store_check( 450.0 === (float) $line13['data']->get_price( 'edit' ), 'Revisión 2: en el carrito la oferta parte del precio guardado ($500 − 10 % = $450): los filtros los pone la tienda una sola vez.' );
store_done( 'Ofertas (revisión crítica)' );
