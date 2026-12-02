<?php
/**
 * WordPress y WooCommerce simulados para las pruebas de DIGITALÍSIMO Tienda (tests/store-*.php y
 * tests/elements-store-mcp.php): opciones del sitio y de la red, ganchos, capacidades, WP_Error, usuarios con roles,
 * plugins activos en una carpeta de plugins temporal y un WooCommerce mínimo (carrito, cliente, sesión, pasarelas y
 * zonas) para armar contextos. Nada sale de la máquina.
 */
define( 'ABSPATH', sys_get_temp_dir() . '/digi-store-wp-' . getmypid() . '/' );
define( 'WP_PLUGIN_DIR', ABSPATH . 'plugins' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'ARRAY_A', 'ARRAY_A' );
@mkdir( WP_PLUGIN_DIR, 0777, true );
@mkdir( ABSPATH . 'wp-admin/includes', 0777, true );
file_put_contents( ABSPATH . 'wp-admin/includes/plugin.php', '<?php' );
register_shutdown_function( function () { exec( 'rm -rf ' . escapeshellarg( ABSPATH ) ); } );

$GLOBALS['wp'] = array(
	'options'      => array(),
	'site_options' => array(),
	'multisite'    => false,
	'admin'        => false,
	'ajax'         => false,
	'caps'         => array( 'manage_woocommerce', 'activate_plugins', 'manage_options' ),
	'user'         => 1,
	'users'        => array( 1 => array( 'administrator' ), 2 => array( 'customer' ), 3 => array( 'wholesale' ) ),
	'filters'      => array(),
	'actions_done' => array(),
	'deactivated'  => array(),
	'posts_meta'   => array(),
	'notices'      => array(),
);
$GLOBALS['wp_php_notices'] = array();
set_error_handler( function ( $no, $str, $file, $line ) { $GLOBALS['wp_php_notices'][] = $str . ' @ ' . basename( $file ) . ':' . $line; return true; } );

if ( ! class_exists( 'WooCommerce', false ) ) { class WooCommerce {} } // WooCommerce activo (Tienda se duerme sin él).
class WP_Error {
	public $errors = array();
	public $error_data = array();
	public function __construct( $code = '', $message = '', $data = '' ) { if ( $code ) { $this->errors[ $code ][] = $message; $this->error_data[ $code ] = $data; } }
	public function add( $code, $message, $data = '' ) { $this->errors[ $code ][] = $message; if ( $data ) $this->error_data[ $code ] = $data; }
	public function get_error_code() { $codes = array_keys( $this->errors ); return $codes ? $codes[0] : ''; }
	public function get_error_message( $code = '' ) { $code = $code ? $code : $this->get_error_code(); return isset( $this->errors[ $code ][0] ) ? $this->errors[ $code ][0] : ''; }
	public function get_error_messages() { $all = array(); foreach ( $this->errors as $list ) $all = array_merge( $all, $list ); return $all; }
	public function get_error_data( $code = '' ) { $code = $code ? $code : $this->get_error_code(); return isset( $this->error_data[ $code ] ) ? $this->error_data[ $code ] : null; }
	public function has_errors() { return ! empty( $this->errors ); }
}
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function get_option( $key, $default = false ) { return array_key_exists( $key, $GLOBALS['wp']['options'] ) ? $GLOBALS['wp']['options'][ $key ] : $default; }
function add_option( $key, $value = '', $deprecated = '', $autoload = true ) { if ( array_key_exists( $key, $GLOBALS['wp']['options'] ) ) return false; $GLOBALS['wp']['options'][ $key ] = $value; return true; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['wp']['options'][ $key ] = $value; return true; }
function delete_option( $key ) { unset( $GLOBALS['wp']['options'][ $key ] ); return true; }
function get_site_option( $key, $default = false ) { return array_key_exists( $key, $GLOBALS['wp']['site_options'] ) ? $GLOBALS['wp']['site_options'][ $key ] : $default; }
function update_site_option( $key, $value ) { $GLOBALS['wp']['site_options'][ $key ] = $value; return true; }
function is_multisite() { return $GLOBALS['wp']['multisite']; }
function is_admin() { return $GLOBALS['wp']['admin']; }
function is_network_admin() { return false; }
function wp_doing_ajax() { return $GLOBALS['wp']['ajax']; }
function current_user_can( $cap ) { return in_array( $cap, $GLOBALS['wp']['caps'], true ); }
function get_current_user_id() { return (int) $GLOBALS['wp']['user']; }
function get_userdata( $id ) { return isset( $GLOBALS['wp']['users'][ $id ] ) ? (object) array( 'ID' => $id, 'roles' => $GLOBALS['wp']['users'][ $id ] ) : false; }
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['wp']['filters'][ $hook ][ $priority ][] = $callback; return true; }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { return add_filter( $hook, $callback, $priority, $args ); }
function remove_all_filters( $hook ) { unset( $GLOBALS['wp']['filters'][ $hook ] ); }
function has_filter( $hook ) { return ! empty( $GLOBALS['wp']['filters'][ $hook ] ); }
function apply_filters( $hook, $value, ...$args ) {
	if ( empty( $GLOBALS['wp']['filters'][ $hook ] ) ) return $value;
	ksort( $GLOBALS['wp']['filters'][ $hook ] );
	foreach ( $GLOBALS['wp']['filters'][ $hook ] as $callbacks ) foreach ( $callbacks as $callback ) $value = call_user_func( $callback, $value, ...$args );
	return $value;
}
function do_action( $hook, ...$args ) {
	$GLOBALS['wp']['actions_done'][ $hook ] = ( $GLOBALS['wp']['actions_done'][ $hook ] ?? 0 ) + 1;
	if ( empty( $GLOBALS['wp']['filters'][ $hook ] ) ) return;
	ksort( $GLOBALS['wp']['filters'][ $hook ] );
	foreach ( $GLOBALS['wp']['filters'][ $hook ] as $callbacks ) foreach ( $callbacks as $callback ) call_user_func( $callback, ...$args );
}
function did_action( $hook ) { return $GLOBALS['wp']['actions_done'][ $hook ] ?? 0; }
function wp_strip_all_tags( $text ) { return trim( strip_tags( (string) $text ) ); }
function wp_json_encode( $value ) { return json_encode( $value ); }
function wp_rand( $min = 0, $max = 0 ) { return mt_rand(); }
function absint( $value ) { return abs( (int) $value ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_attr( $text ) { return esc_html( $text ); }
function esc_url( $text ) { return esc_html( $text ); }
function esc_html__( $text, $domain = '' ) { return esc_html( $text ); }
function __( $text, $domain = '' ) { return $text; }
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function wp_unslash( $value ) { return $value; }
function plugin_basename( $file ) { return ltrim( substr( str_replace( '\\', '/', $file ), strlen( WP_PLUGIN_DIR ) ), '/' ); }
function get_file_data( $file, $headers ) { $text = (string) @file_get_contents( $file ); $out = array(); foreach ( $headers as $key => $name ) $out[ $key ] = preg_match( '/^[ \t\/*#@]*' . preg_quote( $name, '/' ) . ':(.*)$/mi', $text, $m ) ? trim( $m[1] ) : ''; return $out; }
function deactivate_plugins( $plugins, $silent = false, $network_wide = null ) {
	foreach ( (array) $plugins as $file ) {
		$GLOBALS['wp']['deactivated'][] = array( $file, (bool) $network_wide );
		$GLOBALS['wp']['options']['active_plugins'] = array_values( array_diff( (array) get_option( 'active_plugins', array() ), array( $file ) ) );
		$wide = (array) get_site_option( 'active_sitewide_plugins', array() ); unset( $wide[ $file ] ); $GLOBALS['wp']['site_options']['active_sitewide_plugins'] = $wide;
	}
}
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['wp']['posts_meta'][ $id ][ $key ] ?? ''; }
function get_posts( $args ) { if ( isset( $args['post_type'] ) && function_exists( 'store_test_get_posts' ) ) return store_test_get_posts( $args ); $out = array(); foreach ( $GLOBALS['wp']['posts_meta'] as $id => $meta ) if ( isset( $meta[ $args['meta_key'] ] ) ) $out[] = $id; return array_slice( $out, 0, $args['posts_per_page'] ); }

/** Un plugin «instalado y activo» en la carpeta temporal (para simular los originales). */
function store_test_activate_plugin( $file, $header = '', $network = false ) {
	@mkdir( dirname( WP_PLUGIN_DIR . '/' . $file ), 0777, true );
	file_put_contents( WP_PLUGIN_DIR . '/' . $file, "<?php\n/**\n * Plugin Name: Original de prueba\n" . $header . " */\n" );
	if ( $network ) { $wide = (array) get_site_option( 'active_sitewide_plugins', array() ); $wide[ $file ] = time(); $GLOBALS['wp']['site_options']['active_sitewide_plugins'] = $wide; }
	else { $GLOBALS['wp']['options']['active_plugins'] = array_values( array_unique( array_merge( (array) get_option( 'active_plugins', array() ), array( $file ) ) ) ); }
}

// WooCommerce mínimo para armar contextos.
class Store_Test_Gateway { public $enabled = 'yes'; public $id; public function __construct( $id ) { $this->id = $id; } public function get_title() { return strtoupper( $this->id ); } }
class Store_Test_Gateways { public $list = array(); public function payment_gateways() { return $this->list; } public function get_available_payment_gateways() { return apply_filters( 'woocommerce_available_payment_gateways', $this->list ); } }
class Store_Test_Product { public $id, $parent, $cats; public function __construct( $id, $cats, $parent = 0 ) { $this->id = $id; $this->cats = $cats; $this->parent = $parent; } public function get_id() { return $this->id; } public function get_parent_id() { return $this->parent; } public function get_category_ids() { return $this->cats; } public function is_type( $type ) { return 'simple' === $type; } }
class Store_Test_Cart {
	public $total = 0.0, $tax = 0.0, $subtotal = 0.0, $subtotal_tax = 0.0, $items = array(), $contents_total = 0.0, $contents_tax = 0.0, $shipping = true;
	public function get_total( $context = 'view' ) { return $this->total; }
	public function get_cart_contents_total() { return $this->contents_total; }
	public function get_cart_contents_tax() { return $this->contents_tax; }
	public function needs_shipping() { return $this->shipping; }
	public function get_total_tax() { return $this->tax; }
	public function get_subtotal() { return $this->subtotal; }
	public function get_subtotal_tax() { return $this->subtotal_tax; }
	public function get_cart() { return $this->items; }
}
class Store_Test_Customer {
	public $billing = array( 'country' => 'MX', 'state' => '', 'postcode' => '' ), $shipping = array( 'country' => '', 'state' => '', 'postcode' => '' );
	public function __call( $name, $args ) { if ( preg_match( '/^get_(billing|shipping)_(country|state|postcode)$/', $name, $m ) ) return $this->{$m[1]}[ $m[2] ]; return ''; }
}
class Store_Test_Session { public $data = array(); public $customer_id = ''; public function get( $key, $default = null ) { return $this->data[ $key ] ?? $default; } public function set( $key, $value ) { $this->data[ $key ] = $value; } public function get_customer_id() { return $this->customer_id; } }
class Store_Test_WC { public $cart, $customer, $session, $gateways; public function payment_gateways() { return $this->gateways; } }
$GLOBALS['store_wc'] = new Store_Test_WC();
$GLOBALS['store_wc']->cart     = new Store_Test_Cart();
$GLOBALS['store_wc']->customer = new Store_Test_Customer();
$GLOBALS['store_wc']->session  = new Store_Test_Session();
$GLOBALS['store_wc']->gateways = new Store_Test_Gateways();
foreach ( array( 'bacs', 'cod', 'spei', 'card' ) as $gateway_id ) $GLOBALS['store_wc']->gateways->list[ $gateway_id ] = new Store_Test_Gateway( $gateway_id );
function WC() { return $GLOBALS['store_wc']; } // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid -- la de WooCommerce.
function wc_get_product( $id ) { if ( isset( $GLOBALS['store_products'][ $id ] ) ) return $GLOBALS['store_products'][ $id ]; if ( ! empty( $GLOBALS['store_products_only'] ) ) return false; return new Store_Test_Product( $id, array( 77 ) ); }
function get_query_var( $key ) { return 0; }
function get_transient( $key ) { return $GLOBALS['wp']['options'][ '_transient_' . $key ] ?? false; }
function set_transient( $key, $value, $ttl = 0 ) { $GLOBALS['wp']['options'][ '_transient_' . $key ] = $value; return true; }
function delete_transient( $key ) { unset( $GLOBALS['wp']['options'][ '_transient_' . $key ] ); return true; }

$GLOBALS['store_failures'] = 0;
function store_check( $ok, $message ) { if ( ! $ok ) { $GLOBALS['store_failures']++; fwrite( STDERR, "FALLA: $message\n" ); } }
function store_done( $label ) {
	store_check( array() === $GLOBALS['wp_php_notices'], 'Sin avisos de PHP: ' . implode( ' | ', array_slice( $GLOBALS['wp_php_notices'], 0, 3 ) ) );
	if ( $GLOBALS['store_failures'] ) { fwrite( STDERR, $GLOBALS['store_failures'] . " comprobaciones fallaron.\n" ); exit( 1 ); }
	echo $label . ": correcto.\n";
}
