<?php
/**
 * Módulo «Ofertas» de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.1 y §4.2, fila 3 del plan), con WordPress y WooCommerce
 * simulados (tests/fixtures/store-wp.php y store-db.php):
 * - validar una oferta (nombre, tipo, producto simple o variación, piezas, descuento; tras la compra nunca $0) y su precio
 *   calculado en el servidor con el precio de HOY del producto, sin bajar de 0;
 * - a quién se le ofrece (productos, categorías, monto);
 * - oferta en el carrito: entra como un renglón del MISMO pedido una sola vez aunque haya doble clic; antes de cada total
 *   recupera su precio y sus piezas aunque la sesión traiga otros, y sale si ya no aplica; no acumula cupones de producto
 *   ni de porcentaje; el renglón del pedido lleva las marcas del original y es igual con OXXO que con tarjeta;
 * - oferta tras la compra: un pedido hijo por aceptación aunque haya doble clic (también con otra petición a la mitad), el
 *   padre con ficha OXXO no cambia de monto ni de renglones ni de ficha, sólo la ve su dueño, «no, gracias» la quita y
 *   cancelar el padre cancela el hijo pendiente;
 * - el informe por oferta (sólo cuenta pagado lo que está en proceso o completado), el MCP y lo que se trae del original.
 * Falla sin el código: los archivos no existen.
 */
require __DIR__ . '/fixtures/store-wp.php';
require __DIR__ . '/fixtures/store-db.php';
define( 'DIGITALISIMO_STORE_DIR', realpath( __DIR__ . '/../digitalisimo-store' ) . '/' );
define( 'DIGITALISIMO_STORE_VERSION', '1.0.0' );
require DIGITALISIMO_STORE_DIR . 'includes/class-lock.php';
foreach ( array( 'offers', 'cart', 'after', 'stats', 'api', 'import' ) as $part ) require DIGITALISIMO_STORE_DIR . 'modules/offers/class-' . $part . '.php';

use Digitalisimo\Store\Lock;
use Digitalisimo\Store\Offers\After;
use Digitalisimo\Store\Offers\Api;
use Digitalisimo\Store\Offers\Cart;
use Digitalisimo\Store\Offers\Import;
use Digitalisimo\Store\Offers\Offers;
use Digitalisimo\Store\Offers\Stats;

function wp_create_nonce( $action ) { return 'n-' . md5( $action ); }
function wp_verify_nonce( $nonce, $action ) { return 'n-' . md5( $action ) === $nonce; }
function wp_kses_post( $html ) { return $html; }
// La espera del doble clic sin dormir de verdad: cada «décima de segundo» puede terminar la otra petición.
eval( 'namespace Digitalisimo\\Store\\Offers; function usleep( $microseconds ) { $f = $GLOBALS["offer_test_on_wait"] ?? null; $GLOBALS["offer_test_on_wait"] = null; if ( $f ) { $f(); } }' );

/** Un carrito con renglones, como el de WooCommerce. */
class Offer_Test_Cart extends Store_Test_Cart {
	public $cart_contents = array(), $n = 0;
	public function get_cart() { return $this->cart_contents; }
	public function add_to_cart( $product_id, $qty = 1, $variation_id = 0, $variation = array(), $data = array() ) {
		$key  = 'k' . ( ++$this->n );
		$item = array( 'key' => $key, 'product_id' => $product_id, 'variation_id' => $variation_id, 'quantity' => $qty, 'data' => store_test_fresh( $variation_id ? $variation_id : $product_id ) ) + $data;
		$this->cart_contents[ $key ] = apply_filters( 'woocommerce_add_cart_item', $item, $key );
		return $key;
	}
	public function remove_cart_item( $key ) { unset( $this->cart_contents[ $key ] ); return true; }
	public function set_quantity( $key, $qty, $refresh = true ) { $this->cart_contents[ $key ]['quantity'] = $qty; return true; }
}

$GLOBALS['store_products_only'] = true;
$GLOBALS['store_products']      = array(
	10 => new Store_Test_Meta_Product( 10, '1000', array( 77 ) ),  // Taladro (lo que activa las ofertas).
	11 => new Store_Test_Meta_Product( 11, '200', array( 78 ) ),   // Pilas (oferta en el carrito).
	12 => new Store_Test_Meta_Product( 12, '500', array( 79 ) ),   // Garantía (oferta tras la compra).
	13 => new Store_Test_Meta_Product( 13, '300', array( 80 ) ),   // Producto variable.
	14 => new Store_Test_Meta_Product( 14, '999.99', array( 80 ) ),
);
$GLOBALS['store_products'][13]->type = 'variable';
update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );

// 1. Validar.
$bad = array(
	array( array( 'type' => 'cart', 'product_id' => 11 ), 'sin nombre' ),
	array( array( 'name' => 'X', 'type' => 'popup', 'product_id' => 11 ), 'tipo desconocido' ),
	array( array( 'name' => 'X', 'type' => 'cart', 'product_id' => 999 ), 'producto que no existe' ),
	array( array( 'name' => 'X', 'type' => 'cart', 'product_id' => 13 ), 'producto variable (hay que elegir la variación)' ),
	array( array( 'name' => 'X', 'type' => 'cart', 'product_id' => 11, 'discount_type' => 'percent', 'discount_value' => 120 ), 'más de 100 %' ),
	array( array( 'name' => 'X', 'type' => 'cart', 'product_id' => 11, 'discount_type' => 'amount', 'discount_value' => -5 ), 'descuento negativo' ),
	array( array( 'name' => 'X', 'type' => 'cart', 'product_id' => 11, 'quantity' => 0 ), '0 piezas' ),
	array( array( 'name' => 'X', 'type' => 'after', 'product_id' => 12, 'discount_type' => 'percent', 'discount_value' => 100 ), 'tras la compra en $0 (se completaría sin pagar)' ),
	array( array( 'name' => 'X', 'type' => 'after', 'product_id' => 12, 'discount_type' => 'amount', 'discount_value' => 800 ), 'tras la compra con un descuento mayor que el precio' ),
	array( array( 'name' => 'X', 'type' => 'cart', 'product_id' => 11, 'triggers' => array( 'min_total' => -1 ) ), 'monto mínimo negativo' ),
);
foreach ( $bad as $case ) store_check( is_wp_error( Offers::save( $case[0] ) ), 'No se guarda una oferta con ' . $case[1] . '.' );
store_check( array() === Offers::all( true ), 'Nada de eso quedó guardado.' );
// Hallazgo del Playground: un grupo de complementos OPCIONALES para toda la tienda no impide ofrecer un producto (el renglón
// de la oferta va sin complementos); sólo uno con complementos OBLIGATORIOS no sirve como oferta de un clic.
eval( 'namespace Digitalisimo\\Store\\Addons; final class Groups { public static $by = array(); public static function for_product( $id ) { return self::$by[ (int) $id ] ?? array(); } }' );
\Digitalisimo\Store\Addons\Groups::$by = array( 11 => array( array( 'type' => 'checkbox', 'required' => 0 ), array( 'type' => 'heading', 'required' => 0 ) ), 14 => array( array( 'type' => 'custom_text', 'required' => 1 ) ) );
store_check( ! is_wp_error( Offers::sanitize( array( 'name' => 'X', 'type' => 'cart', 'product_id' => 11 ) ) ), 'Un producto con complementos opcionales sí sirve como oferta.' );
store_check( is_wp_error( Offers::sanitize( array( 'name' => 'X', 'type' => 'cart', 'product_id' => 14 ) ) ), 'Uno con complementos obligatorios, no.' );
\Digitalisimo\Store\Addons\Groups::$by = array();
$dry = Offers::save( array( 'name' => 'Pilas', 'type' => 'cart', 'product_id' => 11 ), null, true );
store_check( is_array( $dry ) && array() === Offers::all( true ), 'Simular no guarda.' );
$cart_offer = Offers::save( array( 'name' => 'Pilas con 20 %', 'type' => 'cart', 'product_id' => 11, 'discount_type' => 'percent', 'discount_value' => 20, 'title' => 'Agrega pilas', 'triggers' => array( 'products' => array( 10 ) ) ) );
$after      = Offers::save( array( 'name' => 'Garantía', 'type' => 'after', 'product_id' => 12, 'discount_type' => 'percent', 'discount_value' => 10, 'triggers' => array( 'categories' => array( 77 ) ) ) );
store_check( 1 === preg_match( '/^of[a-z0-9]{6,20}$/', $cart_offer['id'] ) && $cart_offer['enabled'] && 1 === $cart_offer['quantity'] && 2 === count( Offers::all() ), 'Se guardan con su ID y encendidas de fábrica.' );
$upd = Offers::save( array( 'title' => 'Agrega pilas con descuento' ), $cart_offer['id'] );
store_check( 'Agrega pilas con descuento' === $upd['title'] && 20.0 === $upd['discount_value'] && array( 10 ) === $upd['triggers']['products'], 'Cambiar combina con lo que había.' );

// 2. El precio: del servidor, con el precio de hoy, nunca negativo.
store_check( 160.0 === Offers::unit_price( $upd ), '20 % menos sobre $200: $160.' );
$GLOBALS['store_products'][11]->price = '250';
store_check( 200.0 === Offers::unit_price( $upd ), 'Si el producto cambia de precio, la oferta usa el de hoy ($250 → $200).' );
$GLOBALS['store_products'][11]->price = '200';
store_check( 0.0 === Offers::discounted( 100, array( 'discount_type' => 'amount', 'discount_value' => 150 ) ) && 666.66 === Offers::discounted( 999.99, array( 'discount_type' => 'percent', 'discount_value' => 33.333 ) ), 'Un descuento mayor que el precio deja $0 (nunca negativo) y se redondea a centavos.' );

// 3. A quién se le ofrece.
$line = function ( $product, $cats, $total ) { return array( 'product' => $product, 'variation' => 0, 'categories' => $cats, 'total' => $total ); };
store_check( Offers::matches( $upd, array( $line( 10, array( 77 ), 1000 ) ) ) && ! Offers::matches( $upd, array( $line( 14, array( 80 ), 1000 ) ) ), 'Por producto: con el taladro sí; sin él, no.' );
store_check( Offers::matches( $after, array( $line( 99, array( 77 ), 10 ) ) ) && ! Offers::matches( $after, array() ), 'Por categoría; nunca a un carrito vacío.' );
store_check( ! Offers::matches( array( 'triggers' => array( 'products' => array(), 'categories' => array(), 'min_total' => 1500 ) ), array( $line( 10, array(), 1000 ) ) ) && Offers::matches( array( 'triggers' => array( 'products' => array(), 'categories' => array(), 'min_total' => 1500 ) ), array( $line( 10, array(), 1000 ), $line( 14, array(), 500 ) ) ), 'Desde un monto: cuenta la suma de los renglones.' );

// 4. Oferta en el carrito.
Cart::init();
$cart = new Offer_Test_Cart();
$main = $cart->add_to_cart( 10, 1 );
$available = Cart::available( $cart );
store_check( 1 === count( $available ) && $upd['id'] === $available[0]['id'] && ! $available[0]['in_cart'], 'Con el taladro en el carrito, la oferta de pilas aparece.' );
$key   = Cart::accept( $upd['id'], $cart );
$again = Cart::accept( $upd['id'], $cart );
store_check( is_string( $key ) && $key === $again && 2 === count( $cart->get_cart() ), 'Aceptar dos veces (doble clic) deja un solo renglón de la oferta.' );
store_check( 160.0 === (float) $cart->cart_contents[ $key ]['data']->get_price(), 'El renglón entra con el precio de la oferta ($160).' );
// La sesión (o alguien) trae otro precio y otras piezas: antes del total vuelven a los de la oferta.
$cart->cart_contents[ $key ]['data']->set_price( 1 );
$cart->cart_contents[ $key ]['quantity'] = 5;
Cart::before_totals( $cart );
store_check( 160.0 === (float) $cart->cart_contents[ $key ]['data']->get_price() && 1 === $cart->cart_contents[ $key ]['quantity'], 'Antes de cada total el renglón recupera su precio ($160) y sus piezas (1): un precio o unas piezas manipulados no llegan al pago.' );
$item_from_session = Cart::from_session( array( 'product_id' => 11, 'variation_id' => 0, 'data' => store_test_fresh( 11 ) ), array( Cart::KEY => $upd['id'] ) );
store_check( $upd['id'] === $item_from_session[ Cart::KEY ], 'Al cargar la sesión el renglón conserva qué oferta es.' );
store_check( 160.0 === (float) $item_from_session['data']->get_price(), 'Revisión: al cargar la sesión ya trae el precio de la oferta (el carrito no muestra un momento el precio completo).' );
store_check( false === Cart::quantity_editable( true, null, $cart->cart_contents[ $key ] ) && true === Cart::quantity_editable( true, null, $cart->cart_contents[ $main ] ) && false !== strpos( Cart::quantity_html( '<input>', $key, $cart->cart_contents[ $key ] ), '>1<' ), 'Las piezas de la oferta no se cambian (pago de bloques y clásico).' );
store_check( false === Cart::coupon_for_product( true, null, null, $cart->cart_contents[ $key ] ) && true === Cart::coupon_for_product( true, null, null, $cart->cart_contents[ $main ] ), 'Una oferta con descuento no suma cupones de producto o porcentaje; los demás renglones sí.' );
$plain = Offers::save( array( 'name' => 'Pilas sin descuento', 'type' => 'cart', 'product_id' => 14, 'enabled' => false ) );
store_check( true === Cart::coupon_for_product( true, null, null, array( Cart::KEY => $plain['id'] ) ), 'Sin descuento, el cupón sí aplica.' );
// El renglón del pedido: igual con OXXO que con tarjeta (es un renglón más del mismo pedido).
$metas = array();
foreach ( array( 'oxxo', 'card' ) as $gateway ) {
	$order = store_test_order( 'oxxo' === $gateway ? 40 : 41, 'pending', array() );
	$GLOBALS['store_db']['orders'][ $order->get_id() ]['payment_method'] = $gateway;
	$item  = new Store_Test_Item( 'Pilas', 1, 11, 160 );
	Cart::order_line_item( $item, $key, $cart->cart_contents[ $key ], $order );
	Cart::order_line_item( new Store_Test_Item( 'Taladro', 1, 10, 1000 ), $main, $cart->cart_contents[ $main ], $order );
	$metas[ $gateway ] = array( $item->meta, $order->get_meta( Offers::ORDER_BUMPS ) );
}
store_check( array( array( '_digitalisimo_offer', $upd['id'] ), array( '_wpfunnels_order_bump', 'yes' ) ) === $metas['oxxo'][0] && array( '11' ) === $metas['oxxo'][1], 'En el pedido el renglón lleva su oferta y la marca del original, y el pedido lista el producto ofrecido.' );
store_check( $metas['oxxo'] === $metas['card'], 'Con OXXO y con tarjeta el pedido lleva lo mismo: la oferta no depende de la forma de pago.' );
store_check( ! isset( Cart::order_again( array( Cart::KEY => $upd['id'], 'x' => 1 ) )[ Cart::KEY ] ), '«Pedir de nuevo» no copia el precio de la oferta.' );
// Ya no aplica: el carrito quita el renglón antes del total.
Offers::save( array( 'enabled' => false ), $upd['id'] );
Cart::before_totals( $cart );
store_check( ! isset( $cart->cart_contents[ $key ] ) && isset( $cart->cart_contents[ $main ] ), 'Una oferta apagada sale del carrito antes de cobrarse.' );
Offers::save( array( 'enabled' => true ), $upd['id'] );
$key = Cart::accept( $upd['id'], $cart );
$cart->remove_cart_item( $main );
Cart::before_totals( $cart );
store_check( array() === $cart->get_cart(), 'Si el cliente quita el producto que la activaba, la oferta sale del carrito.' );
store_check( is_wp_error( Cart::accept( $upd['id'], $cart ) ), 'Sin el producto que la activa, no se puede aceptar.' );
$cart->add_to_cart( 10, 1 );
$cart->cart_contents['falso'] = array( 'product_id' => 14, 'variation_id' => 0, 'quantity' => 1, 'data' => store_test_fresh( 14 ), Cart::KEY => $upd['id'] );
Cart::before_totals( $cart );
store_check( ! isset( $cart->cart_contents['falso'] ), 'Un renglón que dice ser de la oferta pero con otro producto sale del carrito.' );

// 5. Oferta tras la compra.
After::init();
$parent = store_test_order( 60, 'on-hold', array( '_digi_oxxo_ficha' => 'FICHA-60-1150.00' ) );
$GLOBALS['store_db']['orders'][60] += array( 'items' => array( new Store_Test_Item( 'Taladro', 1, 10, 1000 ) ), 'total' => 1150.0, 'customer' => 0, 'payment_method' => 'oxxo', 'payment' => 'OXXO' );
$before = array( $GLOBALS['store_db']['orders'][60]['total'], count( $GLOBALS['store_db']['orders'][60]['items'] ), $GLOBALS['store_db']['orders'][60]['status'] );
$GLOBALS['wp']['user'] = 0;
store_check( '' === After::render( wc_get_order( 60 ), '' ) && '' === After::render( wc_get_order( 60 ), 'otra' ), 'Sin la clave del pedido (ni sesión de su dueño) no se ve la oferta.' );
$html = After::render( wc_get_order( 60 ), 'wc_order_clave60' );
store_check( false !== strpos( $html, 'value="' . $after['id'] . '"' ) && false !== strpos( $html, 'value="accept"' ) && false !== strpos( $html, 'value="decline"' ) && false !== strpos( $html, '$450.00' ), 'Con la clave: la oferta con su precio ($500 − 10 % = $450) y sus dos botones.' );
$child = After::accept( wc_get_order( 60 ), $after['id'] );
$twice = After::accept( wc_get_order( 60 ), $after['id'] );
store_check( is_object( $child ) && is_object( $twice ) && $child->get_id() === $twice->get_id(), 'Doble clic: el mismo pedido hijo.' );
$children = array_filter( $GLOBALS['store_db']['orders'], function ( $o ) { return 'digitalisimo-offer' === ( $o['created_via'] ?? '' ); } );
store_check( 1 === count( $children ), 'Un solo pedido hijo por aceptación.' );
$cid = $child->get_id();
store_check( 0 === $child->get_parent_id() && 60 === (int) $GLOBALS['store_db']['orders_meta'][ $child->get_id() ]['_digitalisimo_offer_parent'] && 'pending' === $child->get_status() && 450.0 === $child->get_total() && 'oxxo' === $child->get_payment_method(), 'El hijo: del padre (por sus metas, sin parent), pendiente de pago, $450 (calculado en el servidor) y con la forma de pago del padre sólo preseleccionada.' );
store_check( '60' === (string) $GLOBALS['store_db']['orders_meta'][ $cid ]['_wpfunnels_offer_parent_id'] && 'upsell' === $GLOBALS['store_db']['orders_meta'][ $cid ]['_wpfunnels_offer_type'] && $after['id'] === $GLOBALS['store_db']['orders_meta'][ $cid ]['_digitalisimo_offer_id'] && '60:' . $after['id'] === $GLOBALS['store_db']['orders_meta'][ $cid ]['_digitalisimo_offer_key'], 'El hijo lleva las metas del original y su clave padre:oferta.' );
store_check( array( array( '_digitalisimo_offer', $after['id'] ), array( '_wpfunnels_upsell', 'yes' ) ) === $GLOBALS['store_db']['orders'][ $cid ]['items'][0]->meta, 'Su renglón lleva la oferta y la marca del original.' );
store_check( $before === array( $GLOBALS['store_db']['orders'][60]['total'], count( $GLOBALS['store_db']['orders'][60]['items'] ), $GLOBALS['store_db']['orders'][60]['status'] ) && 'FICHA-60-1150.00' === $GLOBALS['store_db']['orders_meta'][60]['_digi_oxxo_ficha'], 'El padre con ficha OXXO NO cambia: mismo monto, mismos renglones, mismo estado y la misma ficha.' );
store_check( array( $after['id'] => $cid ) === $GLOBALS['store_db']['orders_meta'][60]['_digitalisimo_offer_children'] && array( $cid => array( 'type' => 'upsell' ) ) === $GLOBALS['store_db']['orders_meta'][60]['_wpfunnels_offer_child_orders'] && 1 === count( $GLOBALS['store_db']['orders'][60]['notes'] ), 'El padre sólo recibe la lista de sus hijos (también la del original) y una nota.' );
store_check( null === After::offer_for( wc_get_order( 60 ) ), 'Ya aceptada, no se vuelve a ofrecer.' );
store_check( null === After::offer_for( wc_get_order( $cid ) ), 'Al pedido hijo no se le ofrece nada.' );
// Otra petición tiene el candado (está creando el hijo) y termina a la mitad de la espera: se devuelve su hijo.
$parent2 = store_test_order( 61, 'processing', array() );
$GLOBALS['store_db']['orders'][61] += array( 'items' => array( new Store_Test_Item( 'Taladro', 1, 10, 1000 ) ), 'total' => 1000.0 );
$token = Lock::acquire( 'offer_61_' . $after['id'] );
$other = null;
$GLOBALS['offer_test_on_wait'] = function () use ( &$other, $after ) {
	$other = wc_create_order( array( 'created_via' => 'digitalisimo-offer' ) );
	$other->add_product( $GLOBALS['store_products'][12], 1, array( 'total' => 450 ) );
	$other->calculate_totals();
	$other->update_meta_data( Offers::CHILD_KEY, '61:' . $after['id'] );
	$other->save_meta_data();
};
$got = After::accept( wc_get_order( 61 ), $after['id'] );
store_check( is_object( $got ) && $got->get_id() === $other->get_id(), 'Doble clic simultáneo: la segunda petición espera y devuelve el hijo que creó la primera.' );
Lock::release( 'offer_61_' . $after['id'], $token );
$parent3 = store_test_order( 62, 'processing', array() );
$GLOBALS['store_db']['orders'][62] += array( 'items' => array( new Store_Test_Item( 'Taladro', 1, 10, 1000 ) ), 'total' => 1000.0 );
$token = Lock::acquire( 'offer_62_' . $after['id'] );
$busy  = After::accept( wc_get_order( 62 ), $after['id'] );
store_check( is_wp_error( $busy ) && 'digitalisimo_store_offer_busy' === $busy->get_error_code() && 0 === Offers::find_child( 62, $after['id'] ), 'Si la otra petición no termina, no se crea un segundo hijo: se pide esperar.' );
Lock::release( 'offer_62_' . $after['id'], $token );
// Precio de hoy: si el producto cambió, el hijo se crea con el nuevo.
$GLOBALS['store_products'][12]->price = '600';
$c62 = After::accept( wc_get_order( 62 ), $after['id'] );
store_check( 540.0 === $c62->get_total(), 'El hijo usa el precio de hoy ($600 − 10 % = $540).' );
$GLOBALS['store_products'][12]->price = '500';
// «No, gracias».
store_test_order( 63, 'processing', array() );
$GLOBALS['store_db']['orders'][63] += array( 'items' => array( new Store_Test_Item( 'Taladro', 1, 10, 1000 ) ) );
After::decline( wc_get_order( 63 ), $after['id'] );
After::decline( wc_get_order( 63 ), $after['id'] );
store_check( null === After::offer_for( wc_get_order( 63 ) ) && 1 === get_option( Offers::STATS )[ $after['id'] ]['declined'], '«No, gracias» la quita (y cuenta una vez).' );
// Estados en los que no se ofrece; quién la ve.
foreach ( array( 'failed', 'cancelled', 'refunded' ) as $status ) {
	store_test_order( 64, $status, array() );
	$GLOBALS['store_db']['orders'][64] += array( 'items' => array( new Store_Test_Item( 'Taladro', 1, 10, 1000 ) ) );
	store_check( null === After::offer_for( wc_get_order( 64 ) ), "A un pedido {$status} no se le ofrece nada." );
}
store_test_order( 65, 'processing', array() );
$GLOBALS['store_db']['orders'][65] += array( 'items' => array( new Store_Test_Item( 'Taladro', 1, 10, 1000 ) ), 'customer' => 7 );
$GLOBALS['wp']['user'] = 7;
store_check( After::can_view( wc_get_order( 65 ), '' ), 'Su dueño con sesión la ve sin la clave.' );
$GLOBALS['wp']['user'] = 8;
store_check( ! After::can_view( wc_get_order( 65 ), '' ), 'Otro cliente con sesión, no.' );
$GLOBALS['wp']['user'] = 1;
// El padre se cancela: el hijo pendiente se cancela; uno con su ficha emitida sólo recibe una nota.
$GLOBALS['store_db']['orders'][60]['status'] = 'cancelled';
After::parent_gone( 60 );
store_check( 'cancelled' === $GLOBALS['store_db']['orders'][ $cid ]['status'], 'El padre se cancela: el hijo pendiente de pago se cancela también.' );
$GLOBALS['store_db']['orders'][ $c62->get_id() ]['status'] = 'on-hold';
$GLOBALS['store_db']['orders'][62]['status'] = 'failed';
After::parent_gone( 62 );
store_check( 'on-hold' === $GLOBALS['store_db']['orders'][ $c62->get_id() ]['status'] && 2 === count( $GLOBALS['store_db']['orders'][ $c62->get_id() ]['notes'] ), 'Un hijo con su ficha ya emitida no se toca: sólo recibe la nota para revisarlo.' );

// 6. El informe: sólo cuenta pagado lo que está en proceso o completado.
$offers = Offers::all( true );
$report = Stats::fold(
	$offers,
	array( array( 'offer' => $upd['id'], 'status' => 'wc-processing', 'line_count' => 2, 'revenue' => '320.00' ), array( 'offer' => $upd['id'], 'status' => 'wc-on-hold', 'line_count' => 1, 'revenue' => '160' ), array( 'offer' => 'ofdesconocid', 'status' => 'wc-completed', 'line_count' => 9, 'revenue' => '9' ) ),
	array( array( 'offer' => $after['id'], 'status' => 'wc-pending', 'order_count' => 1, 'revenue' => '450' ), array( 'offer' => $after['id'], 'status' => 'wc-completed', 'order_count' => 1, 'revenue' => '540' ), array( 'offer' => $after['id'], 'status' => 'wc-cancelled', 'order_count' => 1, 'revenue' => '450' ) ),
	array( $after['id'] => array( 'declined' => 3 ) ),
	array( 'processing', 'completed' )
);
store_check( 3 === $report[ $upd['id'] ]['accepted'] && 2 === $report[ $upd['id'] ]['paid'] && 1 === $report[ $upd['id'] ]['pending'] && 320.0 === $report[ $upd['id'] ]['revenue'], 'En el carrito: 3 aceptadas, 2 pagadas por $320 (la de OXXO en espera no cuenta como pagada).' );
store_check( 3 === $report[ $after['id'] ]['accepted'] && 1 === $report[ $after['id'] ]['paid'] && 540.0 === $report[ $after['id'] ]['revenue'] && 3 === $report[ $after['id'] ]['declined'] && ! isset( $report['ofdesconocid'] ), 'Tras la compra: 3 aceptadas, 1 pagada por $540, 3 «no, gracias»; lo de ofertas que no existen no se suma.' );
// Hallazgo del Playground: el renglón del pedido hijo también lleva su oferta; los renglones sólo cuentan para las ofertas
// en el carrito (los hijos ya cuentan por su pedido).
$twice = Stats::fold( $offers, array( array( 'offer' => $after['id'], 'status' => 'wc-completed', 'line_count' => 1, 'revenue' => '540' ) ), array( array( 'offer' => $after['id'], 'status' => 'wc-completed', 'order_count' => 1, 'revenue' => '540' ) ), array(), array( 'processing', 'completed' ) );
store_check( 1 === $twice[ $after['id'] ]['accepted'] && 540.0 === $twice[ $after['id'] ]['revenue'], 'El hijo de una oferta tras la compra cuenta una vez (no también por su renglón).' );
$GLOBALS['store_db']['results'] = array( "om.meta_key = '_digitalisimo_offer'" => array( array( 'offer' => $upd['id'], 'status' => 'wc-completed', 'line_count' => 1, 'revenue' => '160' ) ), "m.meta_key = '_digitalisimo_offer_id'" => array() );
$stats = Api::run( 'stats', array() );
store_check( true === $stats['ok'] && 1 === array_values( array_filter( $stats['offers'], function ( $r ) use ( $upd ) { return $r['id'] === $upd['id']; } ) )[0]['paid'], 'stats lee la base (en la tabla del modo de pedidos en uso).' );
update_option( 'woocommerce_custom_orders_table_enabled', 'no' );
Api::run( 'stats', array() );
update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );

// 7. El MCP.
$made = Api::run( 'create', array( 'offer' => (object) array( 'name' => 'Funda', 'type' => 'cart', 'product_id' => 14, 'discount_type' => 'amount', 'discount_value' => 100 ), 'dry_run' => true ) );
store_check( true === $made['dry_run'] && 899.99 === $made['offer']['unit_price'] && 3 === count( Offers::all( true ) ), 'create con dry_run responde el precio sin guardar.' );
$made = Api::run( 'create', array( 'offer' => array( 'name' => 'Funda', 'type' => 'cart', 'product_id' => 14 ) ) );
$del  = Api::run( 'delete', array( 'offer_id' => $made['offer']['id'] ) );
store_check( $del['offer']['deleted'] > 0 && ! isset( Offers::all()[ $made['offer']['id'] ] ) && isset( Offers::all( true )[ $made['offer']['id'] ] ), 'delete manda a la papelera (deja de ofrecerse).' );
Api::run( 'restore', array( 'offer_id' => $made['offer']['id'] ) );
store_check( isset( Offers::all()[ $made['offer']['id'] ] ), 'restore la regresa.' );
$sim = Api::run( 'simulate', array( 'cart' => array( 'products' => array( array( 'id' => 10, 'quantity' => 1 ) ) ) ) );
store_check( in_array( $upd['id'], array_column( $sim['cart_offers'], 'id' ), true ) && in_array( $after['id'], array_column( $sim['after_offers'], 'id' ), true ) && 160.0 === $sim['cart_offers'][0]['unit_price'], 'simulate: con el taladro, las dos ofertas y sus precios.' );
$sim = Api::run( 'simulate', array( 'cart' => array( 'products' => array( 14 ) ) ) );
store_check( ! in_array( $upd['id'], array_column( $sim['cart_offers'], 'id' ), true ), 'simulate: sin el taladro, la de pilas no.' );
store_check( is_wp_error( Api::run( 'get', array( 'offer_id' => 'ofnoexiste' ) ) ) && is_wp_error( Api::run( 'borrar', array() ) ), 'Una oferta que no existe o una acción desconocida: error.' );

// 8. Lo que se trae del original (sus ofertas en el carrito, apagadas).
$pct = Import::convert( array( 'product' => 11, 'quantity' => 2, 'discountOption' => 'discount-percentage', 'discountValue' => 15, 'checkBoxLabel' => '<b>¡Agrégalo!</b>', 'isEnabled' => true ), 'step:5:0' );
$amt = Import::convert( array( 'product' => 11, 'discountOption' => 'discount-price', 'discountValue' => 50 ), 'step:5:1' );
$org = Import::convert( array( 'product' => 11, 'discountOption' => 'original' ), 'step:5:2' );
store_check( 'percent' === $pct['discount_type'] && 15.0 === (float) $pct['discount_value'] && 2 === $pct['quantity'] && false === $pct['enabled'] && '¡Agrégalo!' === $pct['title'] && 'step:5:0' === $pct['source'], 'Porcentaje del original: igual, apagada y sin HTML.' );
store_check( 'amount' === $amt['discount_type'] && 'none' === $org['discount_type'] && null === Import::convert( array( 'quantity' => 1 ), 'step:5:3' ), 'Monto del original, precio original y una entrada sin producto.' );
store_done( 'Ofertas' );
