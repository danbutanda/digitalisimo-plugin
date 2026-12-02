<?php
/**
 * Widgets de DIGITALÍSIMO Tienda en DIGITALÍSIMO Elements (`modules/digitalisimo-store/widgets/`, docs/TIENDA.md §4.1),
 * con el DIGITALÍSIMO Tienda real detrás y WordPress, WooCommerce y Elementor simulados:
 * - sin Tienda no se registra nada; con Tienda, «Pago en una página», «Oferta en el carrito» y «Oferta tras la compra»;
 * - con su módulo apagado no dibujan nada en la tienda y en el editor dicen cómo encenderlo;
 * - «Pago en una página» elige productos y categorías por su nombre (control de búsqueda, sin IDs) y dibuja lo mismo que
 *   el shortcode del módulo y que el alias del original `[woocommerce_one_page_checkout]`;
 * - «Oferta en el carrito» dibuja las casillas de las ofertas que aplican al carrito.
 * Falla sin el código: los archivos no existen.
 */
namespace Elementor {
	abstract class Widget_Base {
		public $settings = array();
		public function get_settings_for_display() { return $this->settings; }
		public function start_controls_section( $id, $args = array() ) {}
		public function end_controls_section() {}
		public function add_control( $id, $args = array() ) { $GLOBALS['controls'][ $this->get_name() ][ $id ] = $args; }
		protected function register_controls() {}
		protected function render() {}
		public function test_controls() { $this->register_controls(); return $GLOBALS['controls'][ $this->get_name() ] ?? array(); }
		public function test_render( array $settings ) { $this->settings = $settings; ob_start(); $this->render(); return ob_get_clean(); }
	}
	class Controls_Manager { const SELECT = 'select'; const SELECT2 = 'select2'; const RAW_HTML = 'raw_html'; const TEXT = 'text'; }
	class Plugin { public static $instance; }
}
namespace ElementorPro\Modules\QueryControl {
	class Module { const QUERY_CONTROL_ID = 'query'; }
}
namespace {
	require __DIR__ . '/fixtures/store-wp.php';
	require __DIR__ . '/fixtures/store-db.php';

	use Digitalisimo\Elements\Store\Widgets;

	class Widget_Test_Manager { public $widgets = array(); public function register( $widget ) { $this->widgets[ $widget->get_name() ] = $widget; } }
	function wp_create_nonce( $action ) { return 'n-' . md5( $action ); }
	function wp_kses_post( $html ) { return $html; }
	function wp_hash( $data ) { return hash_hmac( 'md5', (string) $data, 'sal-de-prueba' ); }
	function do_shortcode( $text ) { return '[woocommerce_checkout]' === $text ? '<form class="checkout"></form>' : $text; }
	\Elementor\Plugin::$instance = (object) array( 'editor' => new class() { public $edit = false; public function is_edit_mode() { return $this->edit; } } );

	$base = __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-store';
	require $base . '/class-widgets.php';
	Widgets::init();
	store_check( isset( $GLOBALS['wp']['filters']['elementor/widgets/register'][20] ), 'init: se registran en elementor/widgets/register.' );
	$manager = new Widget_Test_Manager();
	Widgets::register( $manager );
	store_check( array() === $manager->widgets, 'Sin DIGITALÍSIMO Tienda no hay widgets.' );

	define( 'DIGITALISIMO_STORE_DIR', realpath( __DIR__ . '/../digitalisimo-store' ) . '/' );
	define( 'DIGITALISIMO_STORE_FILE', WP_PLUGIN_DIR . '/digitalisimo-store/digitalisimo-store.php' );
	define( 'DIGITALISIMO_STORE_VERSION', '1.0.0' );
	foreach ( array( 'conditions', 'lock', 'originals', 'modules', 'admin', 'plugin' ) as $part ) require DIGITALISIMO_STORE_DIR . 'includes/class-' . $part . '.php';
	Widgets::register( $manager );
	store_check( array( 'digitalisimo-store-onepage', 'digitalisimo-store-cart-offer', 'digitalisimo-store-after-offer' ) === array_keys( $manager->widgets ), 'Con Tienda: «Pago en una página», «Oferta en el carrito» y «Oferta tras la compra».' );
	$onepage = $manager->widgets['digitalisimo-store-onepage'];
	$controls = $onepage->test_controls();
	store_check( 'query' === $controls['products']['type'] && true === $controls['products']['multiple'] && 'product' === $controls['products']['autocomplete']['query']['post_type'][0] && 'product_cat' === $controls['categories']['autocomplete']['query']['taxonomy'], 'Productos y categorías se eligen buscando por su nombre (sin escribir IDs).' );
	store_check( array( 'digitalisimo' ) === $onepage->get_categories() && 'Pago en una página' === $onepage->get_title(), 'En la categoría de DIGITALÍSIMO del panel.' );

	// Módulo apagado: nada en la tienda; en el editor, cómo encenderlo.
	store_check( '' === $onepage->test_render( array( 'products' => array( '101' ) ) ), 'Con el módulo apagado no dibuja nada en la tienda.' );
	\Elementor\Plugin::$instance->editor->edit = true;
	store_check( false !== strpos( $onepage->test_render( array() ), 'Enciende el módulo «Pago en una página»' ), 'En el editor dice cómo encenderlo.' );
	\Elementor\Plugin::$instance->editor->edit = false;

	// Encendido: lo mismo que el shortcode y que el alias del original.
	class Widget_Test_Product extends Store_Test_Meta_Product {
		public function get_status() { return 'publish'; }
		public function get_price_html() { return '$' . $this->price; }
		public function get_image( $size = '' ) { return ''; }
		public function get_permalink() { return '/p/' . $this->id; }
		public function is_purchasable() { return true; }
		public function is_in_stock() { return true; }
	}
	$GLOBALS['store_products'] = array( 101 => new Widget_Test_Product( 101, '120', array( 5 ) ), 102 => new Widget_Test_Product( 102, '35', array( 5 ) ), 10 => new Widget_Test_Product( 10, '1000', array( 77 ) ), 11 => new Widget_Test_Product( 11, '200', array( 78 ) ) );
	$GLOBALS['store_products_only'] = true;
	class Widget_Test_Cart extends Store_Test_Cart {
		public $cart_contents = array();
		public function get_cart() { return $this->cart_contents; }
		public function is_empty() { return ! $this->cart_contents; }
	}
	$GLOBALS['store_wc']->cart = new Widget_Test_Cart();
	\Digitalisimo\Store\Modules::enable( 'onepage' );
	\Digitalisimo\Store\Modules::enable( 'offers' );
	\Digitalisimo\Store\Modules::load();
	do_action( 'woocommerce_loaded' );
	$html  = $onepage->test_render( array( 'products' => array( '101', '102' ), 'layout' => 'lista' ) );
	$alias = call_user_func( $GLOBALS['wp']['shortcodes']['woocommerce_one_page_checkout'], array( 'product_ids' => '101,102' ) );
	store_check( false !== strpos( $html, 'data-digitalisimo-onepage' ) && false !== strpos( $html, 'data-ids="101,102"' ) && $html === $alias, 'Encendido, el widget dibuja lo mismo que el alias [woocommerce_one_page_checkout].' );

	// «Oferta en el carrito»: las casillas de las ofertas que aplican al carrito.
	$offer = \Digitalisimo\Store\Offers\Offers::save( array( 'name' => 'Pilas', 'type' => 'cart', 'product_id' => 11, 'discount_type' => 'percent', 'discount_value' => 20, 'triggers' => array( 'products' => array( 10 ) ) ) );
	$GLOBALS['store_wc']->cart->cart_contents['k1'] = array( 'product_id' => 10, 'variation_id' => 0, 'quantity' => 1, 'data' => store_test_fresh( 10 ) );
	$box = $manager->widgets['digitalisimo-store-cart-offer']->test_render( array() );
	store_check( false !== strpos( $box, 'data-digitalisimo-offers' ) && false !== strpos( $box, 'value="' . $offer['id'] . '"' ) && false !== strpos( $box, '$160.00' ), 'El widget de la oferta en el carrito muestra la casilla con su precio ($160).' );
	store_check( '' === $manager->widgets['digitalisimo-store-after-offer']->test_render( array() ), 'Fuera de la página de gracias, la oferta tras la compra no dibuja nada.' );
	store_done( 'Elements, widgets de Tienda' );
}
