<?php
/**
 * Sonda del ensayo de DIGITALÍSIMO Tienda (mu-plugin que copia setup.php) con WooCommerce real. Nada sale del sitio:
 * los correos se capturan (pre_wp_mail) y las pasarelas son las de WooCommerce sin cobro (transferencia, cheque y contra
 * entrega). `?digi_store=<paso>&token=<token>` devuelve JSON: state, seed, rules, order, admin, simulate, csp_seed,
 * fake_original, switch, unfake_original.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
const DIGI_STORE_DIR = '/digi-probe';

register_shutdown_function( static function () {
	$e = error_get_last();
	if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) file_put_contents( DIGI_STORE_DIR . '/fatal.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . ' ' . $e['message'] . ' en ' . $e['file'] . ':' . $e['line'] . "\n", FILE_APPEND );
} );
set_error_handler( static function ( $severity, $message, $file, $line ) {
	if ( false !== strpos( (string) $file, 'digitalisimo-store/' ) ) file_put_contents( DIGI_STORE_DIR . '/php-errors.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . " · PHP $severity: $message en $file:$line\n", FILE_APPEND );
	return false;
} );
add_filter( 'pre_wp_mail', static function () { return true; } );
// Ninguna petición sale del sitio; las que pide este plugin quedan anotadas (no debe haber ninguna).
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) {
	$host = wp_parse_url( (string) $url, PHP_URL_HOST );
	if ( false !== $pre || ! $host || in_array( $host, array( '127.0.0.1', 'localhost', wp_parse_url( home_url(), PHP_URL_HOST ) ), true ) ) return $pre;
	foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
		if ( in_array( $frame['function'] ?? '', array( 'wp_remote_get', 'wp_remote_post', 'wp_remote_request', 'wp_safe_remote_get', 'wp_safe_remote_post', 'wp_safe_remote_request' ), true ) && false !== strpos( (string) ( $frame['file'] ?? '' ), '/digitalisimo-store/' ) ) {
			file_put_contents( DIGI_STORE_DIR . '/outbound-own-detail.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . ' → ' . $url . "\n", FILE_APPEND );
		}
	}
	return new WP_Error( 'digi_offline', 'Sin red en el ensayo.' );
}, 1, 3 );

add_action( 'init', static function () {
	if ( ! isset( $_GET['digi_store'] ) ) return;
	$token = trim( (string) @file_get_contents( DIGI_STORE_DIR . '/token.txt' ) );
	if ( '' === $token || ! hash_equals( $token, (string) ( $_GET['token'] ?? '' ) ) ) { status_header( 403 ); exit; }
	try {
		$out = digi_store_step( sanitize_key( $_GET['digi_store'] ) );
	} catch ( Throwable $e ) {
		$out = array( 'error' => get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
	}
	wp_send_json( $out );
}, 99 );

function digi_store_step( $step ) {
	switch ( $step ) {
		case 'state':
			$compatible = array();
			try {
				$features   = wc_get_container()->get( \Automattic\WooCommerce\Internal\Features\FeaturesController::class );
				$compatible = array(
					'hpos'   => in_array( 'digitalisimo-store/digitalisimo-store.php', $features->get_compatible_plugins_for_feature( 'custom_order_tables', true )['compatible'] ?? array(), true ),
					'blocks' => in_array( 'digitalisimo-store/digitalisimo-store.php', $features->get_compatible_plugins_for_feature( 'cart_checkout_blocks', true )['compatible'] ?? array(), true ),
				);
			} catch ( Throwable $e ) {
				$compatible = array( 'error' => $e->getMessage() );
			}
			return array(
				'active'     => is_plugin_active( 'digitalisimo-store/digitalisimo-store.php' ),
				'version'    => defined( 'DIGITALISIMO_STORE_VERSION' ) ? DIGITALISIMO_STORE_VERSION : '',
				'enabled'    => \Digitalisimo\Store\Modules::enabled(),
				'loaded'     => \Digitalisimo\Store\Modules::is_loaded( 'rules' ),
				'state'      => \Digitalisimo\Store\Modules::state( 'rules' ),
				'hpos'       => \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled(),
				'compatible' => $compatible,
				'woo'        => WC()->version,
			);
		case 'seed':
			$term = term_exists( 'Herramientas', 'product_cat' ) ?: wp_insert_term( 'Herramientas', 'product_cat' );
			$product = new WC_Product_Simple();
			$product->set_name( 'Taladro de prueba' );
			$product->set_regular_price( '1000' );
			$product->set_status( 'publish' );
			$product->set_category_ids( array( (int) $term['term_id'] ) );
			$product->set_weight( '1' );
			$product->save();
			$zone = new WC_Shipping_Zone();
			$zone->set_zone_name( 'México' );
			$zone->add_location( 'MX', 'country' );
			$zone->save();
			$flat   = $zone->add_shipping_method( 'flat_rate' );
			$pickup = $zone->add_shipping_method( 'local_pickup' );
			update_option( 'woocommerce_flat_rate_' . $flat . '_settings', array( 'title' => 'Tarifa fija', 'cost' => '150', 'tax_status' => 'none' ) );
			update_option( 'woocommerce_local_pickup_' . $pickup . '_settings', array( 'title' => 'Recoger en tienda', 'cost' => '0', 'tax_status' => 'none' ) );
			$pages = array();
			foreach ( array( 'cart' => '[woocommerce_cart]', 'checkout' => '[woocommerce_checkout]' ) as $key => $shortcode ) {
				$pages[ $key ] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Clásico ' . $key, 'post_content' => $shortcode ) );
				update_option( 'woocommerce_' . $key . '_page_id', $pages[ $key ] );
			}
			return array( 'product' => $product->get_id(), 'category' => (int) $term['term_id'], 'zone' => $zone->get_id(), 'flat' => 'flat_rate:' . $flat, 'pickup' => 'local_pickup:' . $pickup, 'pages' => $pages, 'checkout_url' => get_permalink( $pages['checkout'] ) );
		case 'rules':
			wp_set_current_user( 1 );
			$on = \Digitalisimo\Store\Modules::enable( 'rules' );
			return array( 'enabled' => $on );
		case 'create_rules':
			wp_set_current_user( 1 );
			$api   = '\Digitalisimo\Store\Rules\Api';
			$rules = array(
				array( 'name' => 'Contra entrega sólo en Monterrey', 'target' => 'payment', 'action' => 'show', 'items' => array( 'cod' ), 'conditions' => array( array( 'type' => 'postcode', 'op' => 'in', 'value' => '64000-64999' ) ) ),
				array( 'name' => 'Cheque (SPEI) desde $5,000', 'target' => 'payment', 'action' => 'show', 'items' => array( 'cheque' ), 'conditions' => array( array( 'type' => 'cart_total', 'op' => 'gte', 'value' => 5000 ) ) ),
				array( 'name' => 'Tarifa fija sólo en Nuevo León', 'target' => 'shipping', 'action' => 'show', 'items' => array( 'flat_rate' ), 'conditions' => array( array( 'type' => 'state', 'op' => 'in', 'value' => 'MX:NL' ) ) ),
				array( 'name' => 'Sin envíos a Tijuana', 'target' => 'destination', 'conditions' => array( array( 'type' => 'postcode', 'op' => 'in', 'value' => '22*' ) ), 'message' => 'Por ahora no enviamos a Tijuana.' ),
			);
			$out = array();
			foreach ( $rules as $rule ) $out[] = call_user_func( array( $api, 'run' ), 'create', array( 'rule' => $rule ) );
			return array( 'created' => $out );
		case 'pending_order':
			// Un pedido pendiente de un invitado, para «Pagar pedido» por la Store API (checkout/{id}).
			$order = wc_create_order();
			$order->add_product( wc_get_product( absint( $_GET['product'] ?? 0 ) ), 1 );
			$order->set_billing_email( 'ana@example.test' );
			$order->set_billing_first_name( 'Ana' );
			$order->set_billing_country( 'MX' );
			$order->set_billing_state( sanitize_text_field( wp_unslash( $_GET['state'] ?? 'DF' ) ) );
			$order->set_billing_postcode( sanitize_text_field( wp_unslash( $_GET['postcode'] ?? '06600' ) ) );
			$order->set_shipping_country( 'MX' );
			$order->set_shipping_state( $order->get_billing_state() );
			$order->set_shipping_postcode( $order->get_billing_postcode() );
			$order->calculate_totals();
			$order->set_status( 'pending' );
			$order->save();
			return array( 'id' => $order->get_id(), 'key' => $order->get_order_key(), 'total' => $order->get_total() );
		case 'order':
			$order = wc_get_order( absint( $_GET['id'] ?? 0 ) );
			return $order ? array( 'status' => $order->get_status(), 'payment' => $order->get_payment_method(), 'postcode' => $order->get_billing_postcode(), 'total' => $order->get_total(), 'type' => get_class( $order ) ) : array( 'missing' => true );
		case 'admin':
			wp_set_current_user( 1 );
			require_once ABSPATH . 'wp-admin/includes/template.php';
			require_once ABSPATH . 'wp-admin/includes/screen.php';
			if ( class_exists( '\Digitalisimo\Store\Rules\Admin' ) ) \Digitalisimo\Store\Rules\Admin::init();
			$out = array();
			foreach ( array( 'modules', 'rules' ) as $tab ) {
				$_GET['tab'] = $tab;
				ob_start();
				\Digitalisimo\Store\Admin::page();
				$html = ob_get_clean();
				$out[ $tab ] = array( 'length' => strlen( $html ), 'has_title' => false !== strpos( $html, 'Tienda · Digitalisimo' ), 'has_rules_tab' => false !== strpos( $html, 'Reglas de pago y envío' ), 'has_simulator' => false !== strpos( $html, 'Probar una compra' ), 'has_cod' => false !== strpos( $html, 'Contra entrega sólo en Monterrey' ) );
			}
			$_GET = array( 'tab' => 'rules', 'sim_total' => '800', 'sim_postcode' => '06600' );
			ob_start();
			\Digitalisimo\Store\Admin::page();
			$html = ob_get_clean();
			$out['simulated'] = array( 'shows_hidden' => false !== strpos( $html, 'Formas de pago que vería' ), 'cod_hidden' => (bool) preg_match( '/Formas de pago que vería:<\/strong> [^<]*/', $html, $m ) && false === strpos( $m[0], 'cod' ), 'line' => $m[0] ?? '' );
			return $out;
		case 'simulate':
			return \Digitalisimo\Store\Rules\Api::simulate( array( 'total' => (float) ( $_GET['total'] ?? 0 ), 'postcode' => (string) ( $_GET['postcode'] ?? '' ), 'state' => (string) ( $_GET['state'] ?? '' ) ) );
		case 'csp_seed':
			update_option( 'wccsp_restrictions_global_settings', array( 'payment_gateways' => array( array( 'gateways' => array( 'bacs' ), 'conditions' => array( array( 'condition_id' => 'cart_total', 'modifier' => 'gte', 'value' => '20000' ) ) ) ) ) );
			return array( 'ok' => true );
		case 'fake_original':
			$file = WP_PLUGIN_DIR . '/woocommerce-conditional-shipping-and-payments/woocommerce-conditional-shipping-and-payments.php';
			wp_mkdir_p( dirname( $file ) );
			file_put_contents( $file, "<?php\n/**\n * Plugin Name: Original simulado de reglas\n * Version: 3.3.2\n */\n" );
			$active   = (array) get_option( 'active_plugins', array() );
			$active[] = 'woocommerce-conditional-shipping-and-payments/woocommerce-conditional-shipping-and-payments.php';
			update_option( 'active_plugins', array_values( array_unique( $active ) ) );
			return array( 'ok' => true );
		case 'switch':
			wp_set_current_user( 1 );
			\Digitalisimo\Store\Originals::reset();
			$r = \Digitalisimo\Store\Originals::switch_module( 'rules' );
			return is_wp_error( $r ) ? array( 'error' => $r->get_error_message() ) : $r + array( 'active_plugins' => get_option( 'active_plugins' ) );
		case 'unfake_original':
			$active = array_values( array_diff( (array) get_option( 'active_plugins', array() ), array( 'woocommerce-conditional-shipping-and-payments/woocommerce-conditional-shipping-and-payments.php' ) ) );
			update_option( 'active_plugins', $active );
			return array( 'ok' => true );
	}
	return array( 'error' => 'paso desconocido' );
}
