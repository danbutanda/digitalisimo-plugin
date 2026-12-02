<?php
/**
 * Sonda del ensayo de DIGITALÍSIMO Tienda (mu-plugin que copia setup.php) con WooCommerce real. Nada sale del sitio:
 * los correos se capturan (pre_wp_mail) y las pasarelas son las de WooCommerce sin cobro (transferencia, cheque y contra
 * entrega). `?digi_store=<paso>&token=<token>` devuelve JSON: state, seed, rules, order, admin, simulate, csp_seed,
 * fake_original, switch, unfake_original y, para la fase 2 (complementos y códigos): module_on, addons_seed, taxes, order_items,
 * emails, resave, scan, render, fake_originals_f2, switch_f2; para la fase 3 (ofertas, pago en una página y campañas):
 * offers_seed, order_full, offer_stats, cancel, onepage_seed, campaign_seed, campaign_state, fake_originals_f3, switch_f3 y
 * states3. Las formas de pago de prueba (OXXO y tarjeta, sin cobro) están en gateways.php.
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
// Los correos no salen: se guardan (para revisar lo que dicen) y se dan por enviados.
add_filter( 'pre_wp_mail', static function ( $return, $atts ) {
	file_put_contents( DIGI_STORE_DIR . '/emails.log', wp_json_encode( array( 'to' => $atts['to'] ?? '', 'subject' => $atts['subject'] ?? '', 'message' => $atts['message'] ?? '' ) ) . "\n", FILE_APPEND );
	return true;
}, 10, 2 );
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

// Formas de pago de prueba (OXXO con ficha y tarjeta), sin salir del sitio.
add_action( 'plugins_loaded', static function () { require_once DIGI_STORE_DIR . '/gateways.php'; }, 20 );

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
		case 'module_on':
			wp_set_current_user( 1 );
			return array( 'enabled' => \Digitalisimo\Store\Modules::enable( sanitize_key( $_GET['module'] ?? '' ) ) );
		case 'addons_seed':
			wp_set_current_user( 1 );
			$product = absint( $_GET['product'] ?? 0 );
			$own     = \Digitalisimo\Store\Addons\Api::run( 'assign', array( 'product_id' => $product, 'addons' => array(
				array( 'name' => 'Grabado', 'type' => 'custom_text', 'required' => true, 'price' => 100, 'price_type' => 'quantity_based', 'max' => 20 ),
				array( 'name' => 'Tamaño', 'type' => 'multiple_choice', 'display' => 'select', 'options' => array( array( 'label' => 'Normal', 'price' => 0 ), array( 'label' => 'Doble', 'price' => 10, 'price_type' => 'percentage_based' ) ) ),
			) ) );
			$group   = \Digitalisimo\Store\Addons\Api::run( 'create', array( 'group' => array( 'name' => 'Envoltura para todos', 'all_products' => true, 'addons' => array( array( 'name' => 'Envoltura', 'type' => 'checkbox', 'options' => array( array( 'label' => 'Papel de regalo', 'price' => 50, 'price_type' => 'flat_fee' ) ) ) ) ) ) );
			$fields  = array();
			foreach ( \Digitalisimo\Store\Addons\Groups::for_product( $product ) as $addon ) $fields[ $addon['name'] ] = array( 'id' => (string) $addon['id'], 'field' => 'addon-' . $addon['field_name'] );
			$plain = new WC_Product_Simple();
			$plain->set_name( 'Boleto de prueba' );
			$plain->set_regular_price( '300' );
			$plain->set_status( 'publish' );
			$plain->set_virtual( true );
			$plain->save();
			return array( 'plain' => $plain->get_id(), 'own' => is_wp_error( $own ) ? $own->get_error_message() : count( $own['addons'] ), 'group' => is_wp_error( $group ) ? $group->get_error_message() : $group['group']['id'], 'fields' => $fields, 'permalink' => get_permalink( $product ) );
		case 'taxes':
			$on = in_array( $_GET['mode'] ?? '', array( 'on', 'incl' ), true );
			update_option( 'woocommerce_calc_taxes', $on ? 'yes' : 'no' );
			update_option( 'woocommerce_prices_include_tax', 'incl' === ( $_GET['mode'] ?? '' ) ? 'yes' : 'no' );
			update_option( 'woocommerce_tax_display_cart', 'excl' );
			update_option( 'woocommerce_tax_display_shop', 'excl' );
			if ( $on && ! WC_Tax::find_rates( array( 'country' => 'MX' ) ) ) {
				WC_Tax::_insert_tax_rate( array( 'tax_rate_country' => 'MX', 'tax_rate' => '16.0000', 'tax_rate_name' => 'IVA', 'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 0, 'tax_rate_order' => 0, 'tax_rate_class' => '' ) );
			}
			return array( 'taxes' => get_option( 'woocommerce_calc_taxes' ) );
		case 'order_items':
			$order = wc_get_order( absint( $_GET['id'] ?? 0 ) );
			if ( ! $order ) return array( 'missing' => true );
			$items = array();
			foreach ( $order->get_items() as $item ) {
				$visible = array();
				foreach ( $item->get_formatted_meta_data() as $meta ) $visible[ $meta->key ] = wp_strip_all_tags( $meta->display_value );
				$items[] = array( 'name' => $item->get_name(), 'qty' => $item->get_quantity(), 'subtotal' => (float) $item->get_subtotal(), 'subtotal_tax' => (float) $item->get_subtotal_tax(), 'pao_total' => $item->get_meta( '_pao_total' ), 'pao_ids' => $item->get_meta( '_pao_ids' ), 'visible' => $visible );
			}
			return array( 'status' => $order->get_status(), 'total' => (float) $order->get_total(), 'tax' => (float) $order->get_total_tax(), 'items' => $items, 'code' => (string) $order->get_meta( '_barcode_text' ), 'checked_in' => (string) $order->get_meta( '_checked_in' ), 'notes' => count( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ) ) );
		case 'emails':
			return array( 'emails' => array_map( 'json_decode', array_filter( explode( "\n", (string) @file_get_contents( DIGI_STORE_DIR . '/emails.log' ) ) ) ) );
		case 'resave':
			$order = wc_get_order( absint( $_GET['id'] ?? 0 ) );
			$order->set_customer_note( 'Guardado otra vez ' . time() );
			$order->save();
			do_action( 'woocommerce_resume_order', $order->get_id() );
			$order->update_status( 'completed' );
			$fresh = wc_get_order( $order->get_id() );
			return array( 'code' => (string) $fresh->get_meta( '_barcode_text' ), 'status' => $fresh->get_status() );
		case 'scan':
			wp_set_current_user( absint( $_GET['user'] ?? 1 ) );
			$request = new WP_REST_Request( 'POST', '/digitalisimo-store/v1/codes/scan' );
			$request->set_body_params( array( 'code' => (string) ( $_GET['code'] ?? '' ), 'action' => (string) ( $_GET['act'] ?? 'lookup' ) ) );
			$response = rest_do_request( $request );
			return array( 'status' => $response->get_status(), 'data' => $response->get_data() );
		case 'render':
			$order = wc_get_order( absint( $_GET['id'] ?? 0 ) );
			wp_set_current_user( absint( $_GET['user'] ?? 1 ) );
			$out = array();
			// La página de gracias llega con la clave del pedido (sin ella, como en el rastreo de pedidos, no se ve el código).
			ob_start(); wc_get_template( 'checkout/thankyou.php', array( 'order' => $order ) ); $nokey = ob_get_clean();
			$out['tracking_svg'] = substr_count( $nokey, '<svg' );
			$_GET['key'] = $order->get_order_key();
			ob_start(); wc_get_template( 'checkout/thankyou.php', array( 'order' => $order ) ); $html = ob_get_clean();
			unset( $_GET['key'] );
			$out['thankyou_svg'] = substr_count( $html, '<svg' );
			$out['thankyou_code'] = $order && false !== strpos( $html, (string) $order->get_meta( '_barcode_text' ) );
			$out['scanner'] = do_shortcode( '[digitalisimo_escaner_codigos]' );
			$out['alias']   = do_shortcode( '[scan_barcode action="checkin"]' );
			if ( 1 === get_current_user_id() && class_exists( '\Digitalisimo\Store\Codes\Admin' ) ) {
				ob_start(); \Digitalisimo\Store\Codes\Admin::render_box( $order ); $out['box'] = ob_get_clean();
				require_once ABSPATH . 'wp-admin/includes/template.php';
				\Digitalisimo\Store\Codes\Admin::init();
				if ( class_exists( '\Digitalisimo\Store\Addons\Admin' ) ) \Digitalisimo\Store\Addons\Admin::init();
				foreach ( array( 'codes', 'addons' ) as $tab ) { $_GET['tab'] = $tab; ob_start(); \Digitalisimo\Store\Admin::page(); $out[ 'tab_' . $tab ] = strlen( ob_get_clean() ); }
				$_GET['tab'] = 'addons'; ob_start(); \Digitalisimo\Store\Admin::page(); $out['tab_addons_html'] = false !== strpos( ob_get_clean(), 'Envoltura para todos' );
			}
			return $out;
		case 'fake_originals_f2':
			$active = (array) get_option( 'active_plugins', array() );
			foreach ( array( 'woocommerce-product-addons/woocommerce-product-addons.php' => 'Original simulado de complementos', 'woocommerce-order-barcodes/woocommerce-order-barcodes.php' => 'Original simulado de códigos' ) as $file => $name ) {
				wp_mkdir_p( dirname( WP_PLUGIN_DIR . '/' . $file ) );
				file_put_contents( WP_PLUGIN_DIR . '/' . $file, "<?php\n/**\n * Plugin Name: {$name}\n */\n" );
				$active[] = $file;
			}
			update_option( 'active_plugins', array_values( array_unique( $active ) ) );
			update_option( 'wc_order_barcodes_type', 'code128' );
			return array( 'ok' => true );
		case 'switch_f2':
			wp_set_current_user( 1 );
			\Digitalisimo\Store\Originals::reset();
			$out = array();
			foreach ( array( 'addons', 'codes' ) as $module ) {
				$r = \Digitalisimo\Store\Originals::switch_module( $module );
				$out[ $module ] = is_wp_error( $r ) ? array( 'error' => $r->get_error_message() ) : $r;
			}
			$out['active_plugins'] = get_option( 'active_plugins' );
			$out['codes_settings'] = get_option( 'digitalisimo_store_codes' );
			return $out;
		case 'states':
			\Digitalisimo\Store\Originals::reset();
			$out = array();
			foreach ( array( 'rules', 'addons', 'codes' ) as $module ) $out[ $module ] = array( 'state' => \Digitalisimo\Store\Modules::state( $module ), 'loaded' => \Digitalisimo\Store\Modules::is_loaded( $module ) );
			return $out;
		case 'offers_seed':
			wp_set_current_user( 1 );
			$make = static function ( $name, $price, $virtual = false ) {
				$p = new WC_Product_Simple();
				$p->set_name( $name );
				$p->set_regular_price( $price );
				$p->set_status( 'publish' );
				$p->set_virtual( $virtual );
				$p->save();
				return $p->get_id();
			};
			// El taladro de la sección P pide un grabado obligatorio: las ofertas usan su propio producto principal.
			$main     = $make( 'Taladro para ofertas', '1000' );
			$pilas    = $make( 'Pilas de prueba', '200' );
			$garantia = $make( 'Garantía de prueba', '500', true );
			$cart     = \Digitalisimo\Store\Offers\Api::run( 'create', array( 'offer' => array( 'name' => 'Pilas con el taladro', 'type' => 'cart', 'product_id' => $pilas, 'discount_type' => 'percent', 'discount_value' => 20, 'title' => 'Agrega pilas con 20 %', 'triggers' => array( 'products' => array( $main ) ) ) ) );
			$after    = \Digitalisimo\Store\Offers\Api::run( 'create', array( 'offer' => array( 'name' => 'Garantía tras la compra', 'type' => 'after', 'product_id' => $garantia, 'discount_type' => 'percent', 'discount_value' => 10, 'title' => 'Extiende tu garantía', 'triggers' => array( 'products' => array( $main ) ) ) ) );
			return array( 'main' => $main, 'pilas' => $pilas, 'garantia' => $garantia, 'cart' => is_wp_error( $cart ) ? $cart->get_error_message() : $cart['offer']['id'], 'after' => is_wp_error( $after ) ? $after->get_error_message() : $after['offer']['id'] );
		case 'order_full':
			$order = wc_get_order( absint( $_GET['id'] ?? 0 ) );
			if ( ! $order ) return array( 'missing' => true );
			$items = array();
			foreach ( $order->get_items() as $item ) {
				$items[] = array( 'name' => $item->get_name(), 'product' => $item->get_product_id(), 'qty' => $item->get_quantity(), 'subtotal' => (float) $item->get_subtotal(), 'total' => (float) $item->get_total(), 'tax' => (float) $item->get_total_tax(), 'addons' => (string) $item->get_meta( '_pao_total' ), 'offer' => (string) $item->get_meta( '_digitalisimo_offer' ), 'bump' => (string) $item->get_meta( '_wpfunnels_order_bump' ), 'upsell' => (string) $item->get_meta( '_wpfunnels_upsell' ) );
			}
			$children = $order->get_meta( '_digitalisimo_offer_children' );
			// Los hijos de una oferta no usan parent (revisión crítica A1): se buscan por su meta.
			$by_parent = wc_get_orders( array( 'meta_key' => '_digitalisimo_offer_parent', 'meta_value' => (string) $order->get_id(), 'limit' => 20, 'return' => 'ids', 'type' => 'shop_order', 'status' => array_keys( wc_get_order_statuses() ) ) );
			return array( 'id' => $order->get_id(), 'status' => $order->get_status(), 'total' => (float) $order->get_total(), 'shipping' => (float) $order->get_shipping_total(), 'payment' => $order->get_payment_method(), 'items' => $items, 'tax' => (float) $order->get_total_tax(), 'ficha' => (string) $order->get_meta( '_digi_oxxo_ficha' ), 'bumps' => $order->get_meta( '_wpfunnels_order_bump_products' ), 'children' => is_array( $children ) ? $children : array(), 'by_parent' => array_map( 'intval', (array) $by_parent ), 'parent' => $order->get_parent_id(), 'offer_parent' => (string) $order->get_meta( '_wpfunnels_offer_parent_id' ), 'key' => $order->get_order_key(), 'received_url' => $order->get_checkout_order_received_url(), 'coupons' => $order->get_coupon_codes(), 'processed' => (string) $order->get_meta( '_coupons_processed' ), 'campaigns' => array_map( 'intval', (array) wp_get_object_terms( $order->get_id(), 'coupon_campaign', array( 'fields' => 'ids' ) ) ), 'claimed' => $order->get_meta( '_digitalisimo_campaigns_claimed' ), 'offer_id_rows' => (int) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->prefix}wc_orders_meta WHERE order_id = %d AND meta_key = '_digitalisimo_offer_id'" : "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->postmeta} WHERE post_id = %d AND meta_key = '_digitalisimo_offer_id'", $order->get_id() ) ) );
		case 'offer_stats':
			wp_set_current_user( 1 );
			return \Digitalisimo\Store\Offers\Api::run( 'stats', array() );
		case 'delete':
			$order = wc_get_order( absint( $_GET['id'] ?? 0 ) );
			if ( $order ) $order->delete( true );
			return array( 'deleted' => ! wc_get_order( absint( $_GET['id'] ?? 0 ) ) );
		case 'cancel':
			$order = wc_get_order( absint( $_GET['id'] ?? 0 ) );
			$order->update_status( 'cancelled', 'Cancelado en el ensayo.' );
			return array( 'status' => wc_get_order( $order->get_id() )->get_status() );
		case 'onepage_seed':
			wp_set_current_user( 1 );
			$ids = array();
			foreach ( array( 'Café de olla' => '120', 'Pan dulce' => '35', 'Fuera de la página' => '50' ) as $name => $price ) {
				$p = new WC_Product_Simple();
				$p->set_name( $name );
				$p->set_regular_price( $price );
				$p->set_status( 'publish' );
				$p->set_virtual( true );
				$p->save();
				$ids[] = $p->get_id();
			}
			$alias = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Pago en una página (original)', 'post_content' => '[woocommerce_one_page_checkout product_ids="' . $ids[0] . ',' . $ids[1] . '" template="product-table"]' ) );
			$own   = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Pago en una página (propio)', 'post_content' => '[digitalisimo_pago_una_pagina product_ids="' . $ids[0] . ',' . $ids[1] . '"]' ) );
			return array( 'products' => $ids, 'alias' => $alias, 'own' => $own, 'alias_url' => get_permalink( $alias ), 'own_url' => get_permalink( $own ) );
		case 'campaign_seed':
			wp_set_current_user( 1 );
			$api    = '\Digitalisimo\Store\Campaigns\Api';
			$today  = wp_date( 'Y-m-d' );
			$codes  = array( 'verano10' => array( 'percent', 10 ), 'verano20' => array( 'fixed_cart', 20 ), 'futuro5' => array( 'percent', 5 ), 'viejo5' => array( 'percent', 5 ) );
			foreach ( $codes as $code => $spec ) {
				$c = new WC_Coupon();
				$c->set_code( $code );
				$c->set_discount_type( $spec[0] );
				$c->set_amount( $spec[1] );
				$c->save();
			}
			$verano = call_user_func( array( $api, 'run' ), 'create', array( 'campaign' => array( 'name' => 'Verano', 'start' => $today, 'end' => wp_date( 'Y-m-d', time() + 5 * DAY_IN_SECONDS ), 'limit' => 2 ) ) );
			$futuro = call_user_func( array( $api, 'run' ), 'create', array( 'campaign' => array( 'name' => 'Futuro', 'start' => wp_date( 'Y-m-d', time() + 2 * DAY_IN_SECONDS ) ) ) );
			$pasada = call_user_func( array( $api, 'run' ), 'create', array( 'campaign' => array( 'name' => 'Pasada', 'end' => wp_date( 'Y-m-d', time() - 2 * DAY_IN_SECONDS ) ) ) );
			$out    = array();
			foreach ( array( 'verano' => array( $verano, array( 'VERANO10', 'VERANO20' ) ), 'futuro' => array( $futuro, array( 'FUTURO5' ) ), 'pasada' => array( $pasada, array( 'VIEJO5' ) ) ) as $key => $pair ) {
				if ( is_wp_error( $pair[0] ) ) return array( 'error' => $pair[0]->get_error_message() );
				$assigned    = call_user_func( array( $api, 'run' ), 'assign', array( 'campaign_id' => $pair[0]['campaign']['id'], 'coupons' => $pair[1] ) );
				$out[ $key ] = array( 'id' => $pair[0]['campaign']['id'], 'assigned' => is_wp_error( $assigned ) ? $assigned->get_error_message() : count( $assigned['coupons'] ) );
			}
			return $out;
		case 'campaign_state':
			wp_set_current_user( 1 );
			return \Digitalisimo\Store\Campaigns\Api::run( 'stats', array( 'campaign_id' => absint( $_GET['id'] ?? 0 ) ) );
		case 'fake_originals_f3':
			$active = (array) get_option( 'active_plugins', array() );
			foreach ( array( 'woocommerce-one-page-checkout/woocommerce-one-page-checkout.php' => 'Original simulado de pago en una página', 'woocommerce-coupon-campaigns/woocommerce-coupon-campaigns.php' => 'Original simulado de campañas', 'wpfunnels/wpfnl.php' => 'Original simulado de embudos' ) as $file => $name ) {
				wp_mkdir_p( dirname( WP_PLUGIN_DIR . '/' . $file ) );
				file_put_contents( WP_PLUGIN_DIR . '/' . $file, "<?php\n/**\n * Plugin Name: {$name}\n */\n" );
				$active[] = $file;
			}
			update_option( 'active_plugins', array_values( array_unique( $active ) ) );
			$funnel = wp_insert_post( array( 'post_type' => 'wpfunnels', 'post_status' => 'publish', 'post_title' => 'Embudo simulado' ) );
			$step   = wp_insert_post( array( 'post_type' => 'wpfunnel_steps', 'post_status' => 'publish', 'post_title' => 'Pago del embudo' ) );
			update_post_meta( $step, 'order-bump-settings', array( array( 'product' => absint( $_GET['product'] ?? 0 ), 'quantity' => 1, 'discountOption' => 'discount-percentage', 'discountValue' => 15, 'isEnabled' => true, 'checkBoxLabel' => 'Agrégalo' ) ) );
			return array( 'funnel' => $funnel, 'step' => $step );
		case 'switch_f3':
			wp_set_current_user( 1 );
			\Digitalisimo\Store\Originals::reset();
			$out = array();
			foreach ( array( 'onepage', 'campaigns' ) as $module ) {
				$r = \Digitalisimo\Store\Originals::switch_module( $module );
				$out[ $module ] = is_wp_error( $r ) ? array( 'error' => $r->get_error_message() ) : $r;
			}
			$r = \Digitalisimo\Store\Originals::switch_module( 'offers' );
			$out['offers_unconfirmed'] = is_wp_error( $r ) ? array( 'error' => $r->get_error_code() ) : $r;
			$r = \Digitalisimo\Store\Originals::switch_module( 'offers', false, true );
			$out['offers'] = is_wp_error( $r ) ? array( 'error' => $r->get_error_message() ) : $r;
			$out['active_plugins'] = get_option( 'active_plugins' );
			$imported = array_values( array_filter( (array) get_option( 'digitalisimo_store_offers', array() ), static function ( $o ) { return ! empty( $o['source'] ); } ) );
			$out['imported'] = $imported ? array( 'enabled' => (bool) $imported[0]['enabled'], 'discount_type' => $imported[0]['discount_type'], 'discount_value' => (float) $imported[0]['discount_value'] ) : null;
			return $out;
		case 'states3':
			\Digitalisimo\Store\Originals::reset();
			$out = array();
			foreach ( array( 'offers', 'onepage', 'campaigns', 'rules' ) as $module ) $out[ $module ] = array( 'state' => \Digitalisimo\Store\Modules::state( $module ), 'loaded' => \Digitalisimo\Store\Modules::is_loaded( $module ) );
			return $out;
	}
	return array( 'error' => 'paso desconocido' );
}
