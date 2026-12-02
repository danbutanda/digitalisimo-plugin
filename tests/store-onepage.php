<?php
/**
 * Módulo «Pago en una página» de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.1, fila 3 del plan), con WordPress y
 * WooCommerce simulados (tests/fixtures/store-wp.php):
 * - el alias del original `[woocommerce_one_page_checkout]` dibuja el mismo widget que `[digitalisimo_pago_una_pagina]`,
 *   con sus atributos (product_ids, category_ids, template);
 * - con el carrito vacío invita a elegir; con productos, el formulario de pago de la tienda una sola vez por página;
 * - la página cuenta como de pago por su shortcode, por `_wcopc` (el dato del original) o por el widget de Elements;
 * - el carrito sólo acepta los productos que la página muestra (lista firmada), pone las piezas (0 las quita), no pasa
 *   del tope y no acepta productos variables ni agotados.
 * Falla sin el código: los archivos no existen.
 */
require __DIR__ . '/fixtures/store-wp.php';
require __DIR__ . '/fixtures/store-db.php';
define( 'DIGITALISIMO_STORE_DIR', realpath( __DIR__ . '/../digitalisimo-store' ) . '/' );
define( 'DIGITALISIMO_STORE_VERSION', '1.0.0' );
require DIGITALISIMO_STORE_DIR . 'modules/onepage/class-onepage.php';

use Digitalisimo\Store\Onepage\Onepage;

function wp_create_nonce( $action ) { return 'n-' . md5( $action ); }
function wp_kses_post( $html ) { return $html; }
function wp_hash( $data ) { return hash_hmac( 'md5', (string) $data, 'sal-de-prueba' ); }
function do_shortcode( $text ) { $GLOBALS['checkout_forms'] = ( $GLOBALS['checkout_forms'] ?? 0 ) + 1; return '[woocommerce_checkout]' === $text ? '<form name="checkout" class="checkout">…</form>' : $text; }
function wc_get_products( $args ) { $ids = array(); foreach ( $args['category'] as $slug ) { $t = get_term_by( 'slug', $slug, 'product_cat' ); if ( $t ) $ids[] = $t->term_id; } $out = array(); foreach ( $GLOBALS['op_products'] as $id => $p ) if ( array_intersect( $ids, $p->cats ) ) $out[] = $id; return $out; }
function get_queried_object() { return $GLOBALS['queried']; }
class WP_Post { public $ID, $post_content; public function __construct( $id, $content ) { $this->ID = $id; $this->post_content = $content; } }

class Onepage_Test_Product {
	public $id, $name, $price, $type = 'simple', $stock = true, $cats = array(), $parent = 0;
	public function __construct( $id, $name, $price, $cats = array() ) { $this->id = $id; $this->name = $name; $this->price = $price; $this->cats = $cats; }
	public function get_id() { return $this->id; }
	public function get_parent_id() { return $this->parent; }
	public function get_name() { return $this->name; }
	public function get_status() { return 'publish'; }
	public function get_price_html() { return '<span class="amount">$' . number_format( $this->price, 2 ) . '</span>'; }
	public function get_image( $size = '' ) { return '<img src="/p' . $this->id . '.jpg" alt="">'; }
	public function get_permalink() { return 'https://tienda.test/producto/' . $this->id . '/'; }
	public function is_type( $type ) { return $type === $this->type; }
	public function is_purchasable() { return true; }
	public function is_in_stock() { return $this->stock; }
	public $single = false;
	public function is_sold_individually() { return $this->single; }
}
class Onepage_Test_Cart extends Store_Test_Cart {
	public $cart_contents = array(), $n = 0;
	public function get_cart() { return $this->cart_contents; }
	public function is_empty() { return ! $this->cart_contents; }
	public function add_to_cart( $product_id, $qty = 1, $variation_id = 0, $variation = array(), $data = array() ) { $key = 'k' . ( ++$this->n ); $this->cart_contents[ $key ] = array( 'product_id' => $product_id, 'variation_id' => $variation_id, 'quantity' => $qty ) + $data; return $key; }
	public function remove_cart_item( $key ) { unset( $this->cart_contents[ $key ] ); return true; }
	public function set_quantity( $key, $qty, $refresh = true ) { $this->cart_contents[ $key ]['quantity'] = $qty; return true; }
}
$GLOBALS['op_products'] = array(
	101 => new Onepage_Test_Product( 101, 'Café de olla', 120, array( 5 ) ),
	102 => new Onepage_Test_Product( 102, 'Pan dulce', 35, array( 5 ) ),
	103 => new Onepage_Test_Product( 103, 'Taza', 90, array( 6 ) ),
	104 => new Onepage_Test_Product( 104, 'Camisa', 300, array( 6 ) ),
);
$GLOBALS['op_products'][104]->type = 'variable';
store_test_term( 5, 'Cafetería' );
store_test_term( 6, 'Regalos' );
$GLOBALS['store_products']      = $GLOBALS['op_products'];
$GLOBALS['store_products_only'] = true;
$GLOBALS['store_wc']->cart = new Onepage_Test_Cart();

// 1. El alias del original y el shortcode propio.
Onepage::init();
store_check( isset( $GLOBALS['wp']['shortcodes']['woocommerce_one_page_checkout'], $GLOBALS['wp']['shortcodes']['digitalisimo_pago_una_pagina'] ), 'Se registran el shortcode propio y el alias del original.' );
$alias = call_user_func( $GLOBALS['wp']['shortcodes']['woocommerce_one_page_checkout'], array( 'product_ids' => '101, 102', 'template' => 'product-table' ) );
$own   = call_user_func( $GLOBALS['wp']['shortcodes']['digitalisimo_pago_una_pagina'], array( 'product_ids' => '101,102' ) );
store_check( false !== strpos( $alias, 'data-digitalisimo-onepage' ) && false !== strpos( $alias, 'Café de olla' ) && false !== strpos( $alias, 'Pan dulce' ) && false !== strpos( $alias, 'data-ids="101,102"' ) && false !== strpos( $alias, 'digitalisimo-onepage--lista' ), 'El alias [woocommerce_one_page_checkout] dibuja el widget con sus productos.' );
store_check( $alias === $own, 'Y dibuja exactamente lo mismo que el shortcode propio.' );
store_check( false !== strpos( $alias, 'data-sig="' . Onepage::signature( array( 101, 102 ) ) . '"' ), 'La lista de productos va firmada.' );
$single = call_user_func( $GLOBALS['wp']['shortcodes']['woocommerce_one_page_checkout'], array( 'product_ids' => '103', 'template' => 'product-single' ) );
store_check( false !== strpos( $single, 'digitalisimo-onepage--ficha' ), 'La plantilla de un solo producto del original pasa a «ficha».' );
$by_cat = Onepage::shortcode( array( 'category_ids' => '6' ) );
store_check( false !== strpos( $by_cat, 'Taza' ) && false !== strpos( $by_cat, 'Camisa' ) && false === strpos( $by_cat, 'Café' ) && false !== strpos( $by_cat, 'Elegir opciones' ), 'Por categoría; uno con variaciones lleva a su ficha.' );
store_check( false !== strpos( Onepage::shortcode( array( 'product_ids' => '999' ) ), 'No hay productos' ), 'Sin productos a la venta lo dice.' );

// 2. El pago: con el carrito vacío invita a elegir; con algo, el formulario una sola vez.
store_check( false !== strpos( $alias, 'Elige un producto para ver el pago' ) && empty( $GLOBALS['checkout_forms'] ), 'Con el carrito vacío no hay formulario: invita a elegir.' );
$ids = array( 101, 102 );
$sig = Onepage::signature( $ids );
store_check( is_wp_error( Onepage::set_quantity( 101, 1, $ids, 'otra' ) ) && is_wp_error( Onepage::set_quantity( 103, 1, $ids, $sig ) ) && is_wp_error( Onepage::set_quantity( 101, 1, array( 101, 102, 103 ), $sig ) ), 'Sólo se aceptan los productos de la página (firma de la lista).' );
$r = Onepage::set_quantity( 101, 2, $ids, $sig );
store_check( true === $r['ok'] && 2 === $r['quantity'] && false === $r['empty'] && 1 === count( WC()->cart->get_cart() ), 'Pone las piezas del producto en el carrito.' );
$r = Onepage::set_quantity( 101, 5000, $ids, $sig );
store_check( 999 === $r['quantity'] && 1 === count( WC()->cart->get_cart() ), 'Cambiar las piezas no agrega otro renglón y no pasa de 999.' );
$html = Onepage::shortcode( array( 'product_ids' => '101,102' ) ) . Onepage::shortcode( array( 'product_ids' => '101,102' ) );
store_check( 1 === $GLOBALS['checkout_forms'] && 1 === substr_count( $html, 'class="checkout"' ) && false !== strpos( $html, 'value="999"' ), 'Con productos: el formulario de pago de la tienda una sola vez por página, y las piezas del carrito en su casilla.' );
$r = Onepage::set_quantity( 101, 0, $ids, $sig );
store_check( true === $r['empty'] && array() === WC()->cart->get_cart(), 'Con 0 piezas sale del carrito.' );
$GLOBALS['op_products'][102]->stock = false;
store_check( is_wp_error( Onepage::set_quantity( 102, 1, $ids, $sig ) ), 'Un producto agotado no entra.' );
store_check( is_wp_error( Onepage::set_quantity( 104, 1, array( 104 ), Onepage::signature( array( 104 ) ) ) ), 'Uno variable tampoco (se elige en su ficha).' );
$GLOBALS['op_products'][101]->single = true;
$r = Onepage::set_quantity( 101, 4, $ids, $sig );
store_check( 1 === $r['quantity'], 'Revisión: un producto que se vende sólo de uno en uno no pasa de 1 pieza.' );
$GLOBALS['op_products'][101]->single = false;
WC()->cart->cart_contents['oferta'] = array( 'product_id' => 101, 'variation_id' => 0, 'quantity' => 1, 'digitalisimo_offer' => 'ofabcdef12' );
Onepage::set_quantity( 101, 3, $ids, $sig );
store_check( 1 === WC()->cart->cart_contents['oferta']['quantity'] && 2 === count( WC()->cart->get_cart() ), 'El renglón de una oferta del mismo producto no se toca: el de la página va aparte.' );

// 3. ¿Es página de pago?
$GLOBALS['wp']['posts_meta'][20] = array( '_wcopc' => 'yes' );
$GLOBALS['wp']['posts_meta'][21] = array( '_elementor_data' => '[{"elType":"widget","widgetType":"digitalisimo-store-onepage","settings":{}}]' );
store_check( Onepage::is_onepage_post( new WP_Post( 10, 'Hola [woocommerce_one_page_checkout product_ids="1"]' ) ) && Onepage::is_onepage_post( new WP_Post( 11, '[digitalisimo_pago_una_pagina]' ) ), 'Una página con el shortcode (el propio o el del original) es de pago.' );
store_check( Onepage::is_onepage_post( new WP_Post( 20, '' ) ) && Onepage::is_onepage_post( new WP_Post( 21, '' ) ) && ! Onepage::is_onepage_post( new WP_Post( 22, 'Hola' ) ), 'También la marcada con _wcopc (el original) o armada con el widget; otra página, no.' );
$GLOBALS['queried'] = new WP_Post( 10, '[woocommerce_one_page_checkout]' );
store_check( false === Onepage::is_checkout( false ), 'Antes de saber qué página es (antes de «wp»), no se adivina.' );
do_action( 'wp' );
store_check( true === Onepage::is_checkout( false ) && true === Onepage::is_checkout( true ), 'Para la tienda, la página con el shortcode es de pago (carga sus scripts).' );
$GLOBALS['queried'] = new WP_Post( 22, 'Hola' );
store_check( false === Onepage::is_checkout( false ), 'Otra página no.' );
$GLOBALS['wp']['ajax'] = true;
$GLOBALS['queried'] = new WP_Post( 10, '[woocommerce_one_page_checkout]' );
store_check( false === Onepage::is_checkout( false ), 'En AJAX no se cambia nada.' );
// Revisión crítica B3 · La página con el pago no se guarda en la caché de páginas (lleva el carrito de cada cliente).
function nocache_headers() { $GLOBALS['nocache'] = ( $GLOBALS['nocache'] ?? 0 ) + 1; }
class WC_Cache_Helper { public static $n = 0; public static function set_nocache_constants() { self::$n++; } }
$GLOBALS['wp']['ajax'] = false;
$GLOBALS['queried'] = new WP_Post( 22, 'Hola' );
do_action( 'template_redirect' );
store_check( empty( $GLOBALS['nocache'] ) && 0 === WC_Cache_Helper::$n, 'B3: una página cualquiera no cambia su caché.' );
$GLOBALS['queried'] = new WP_Post( 10, '[woocommerce_one_page_checkout]' );
do_action( 'template_redirect' );
store_check( 1 === ( $GLOBALS['nocache'] ?? 0 ) && 1 === WC_Cache_Helper::$n, 'B3: la página de pago en una página pide no guardarse en caché.' );
store_done( 'Pago en una página' );
