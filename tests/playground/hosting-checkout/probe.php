<?php
/**
 * Sonda del ensayo del dominio antes de pagar y de Hosting en el MCP (mu-plugin que copia setup.php).
 *
 * - Nada sale del sitio: Namecheap (api.namecheap.com) lo contesta aquí un servidor simulado por `pre_http_request`
 *   (domains.check, domains.getTldList, domains.getInfo), con cada llamada anotada sin la clave en la opción
 *   `digi_hc_calls`; cualquier otro host recibe un error. El correo no sale.
 * - `?digi_hc=<paso>&token=<token>` (el de /digi-probe/token.txt): `store` (arma la tienda: plan, dominios con SKU
 *   dominio-com/-net/-mx, sin IDs en «Productos por extensión», transferencia sin marcar, cuenta de Namecheap y claves
 *   inventadas, y las contraseñas de aplicación de una administradora y de una suscriptora), `option` (lo guardado de
 *   Hosting comparado con los secretos, sin devolverlos), `state` (un pedido: líneas con su meta, claves de meta del
 *   pedido, si el EPP guardado descifra al del ensayo, notas, y las claves de meta que da la REST v3 de pedidos), `page`
 *   (crea la página atómica con el formulario e-form, [resultado_dominio] y [digitalisimo_domain_search]) y `calls`.
 * Los secretos del ensayo quedan en /digi-probe/secrets.json (el arnés los busca en los resultados y los borra al final).
 */
if ( ! defined( 'ABSPATH' ) ) exit;
const DIGI_HC_DIR = '/digi-probe';

register_shutdown_function( static function () {
	$e = error_get_last();
	if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) file_put_contents( DIGI_HC_DIR . '/fatal.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . ' ' . $e['message'] . ' en ' . $e['file'] . ':' . $e['line'] . "\n", FILE_APPEND );
} );
set_error_handler( static function ( $severity, $message, $file ) {
	if ( false !== strpos( (string) $file, 'digitalisimo-hosting/' ) || false !== strpos( (string) $file, 'digitalisimo-elements/modules/digitalisimo-hosting/' ) ) file_put_contents( DIGI_HC_DIR . '/php-errors.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . " · PHP $severity: $message en $file\n", FILE_APPEND );
	return false;
} );
add_filter( 'pre_wp_mail', '__return_true' );
// PHP.wasm no resuelve nombres (dns_get_record siempre vacío y con aviso): el Webuzo inventado «resuelve» a una IP pública
// de ejemplo y la llamada la corta pre_http_request (sin red), como un Webuzo que no responde.
add_filter( 'digitalisimo_hosting_webuzo_host_ips', static function ( $ips, $host ) { return 'webuzo.test' === $host ? array( '93.184.216.34' ) : $ips; }, 10, 2 );
add_filter( 'wp_is_application_passwords_available', '__return_true' );
// N: una forma de pago con el id del plugin oficial de Mercado Pago (sin cobrar nada), sólo desde el paso `carrito`.
add_filter( 'woocommerce_payment_gateways', static function ( $gateways ) {
	if ( 'yes' !== get_option( 'digi_hc_mp' ) || ! class_exists( 'WC_Payment_Gateway' ) ) return $gateways;
	if ( ! class_exists( 'Digi_HC_Fake_MP' ) ) {
		// Declarada aquí (cuando WooCommerce ya cargó su clase base), como hace una pasarela que se carga tarde.
		class Digi_HC_Fake_MP extends WC_Payment_Gateway {
			public function __construct() { $this->id = 'woo-mercado-pago-basic'; $this->method_title = 'Mercado Pago (prueba)'; $this->title = 'Mercado Pago'; $this->enabled = 'yes'; $this->has_fields = false; }
			public function is_available() { return true; }
			public function process_payment( $order_id ) { return array( 'result' => 'failure' ); }
		}
	}
	$gateways[] = 'Digi_HC_Fake_MP';
	return $gateways;
} );

function digi_hc_secrets() { return json_decode( (string) @file_get_contents( DIGI_HC_DIR . '/secrets.json' ), true ) ?: array(); }
function digi_hc_xml( $inner, $ok = true ) { return array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'headers' => array(), 'cookies' => array(), 'filename' => null, 'body' => '<?xml version="1.0" encoding="utf-8"?><ApiResponse Status="' . ( $ok ? 'OK' : 'ERROR' ) . '" xmlns="http://api.namecheap.com/xml.response">' . ( $ok ? '<Errors /><CommandResponse>' . $inner . '</CommandResponse>' : '<Errors>' . $inner . '</Errors>' ) . '</ApiResponse>' ); }

add_filter( 'pre_http_request', static function ( $pre, $args, $url ) {
	$host = wp_parse_url( (string) $url, PHP_URL_HOST );
	$home = wp_parse_url( home_url(), PHP_URL_HOST );
	if ( ! $host || $host === $home || in_array( $host, array( '127.0.0.1', 'localhost' ), true ) ) return $pre;
	// Tipo de cambio para el freno de pérdida (sin token de Banxico se usa Frankfurter).
	if ( 'api.frankfurter.dev' === $host ) return array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'headers' => array(), 'cookies' => array(), 'filename' => null, 'body' => wp_json_encode( array( 'date' => gmdate( 'Y-m-d' ), 'base' => 'USD', 'quote' => 'MXN', 'rate' => 18.5 ) ) );
	if ( 'api.namecheap.com' !== $host ) return new WP_Error( 'digi_hc_offline', 'Sin red en el ensayo.' );
	$body = (array) ( $args['body'] ?? array() );
	$cmd = (string) ( $body['Command'] ?? '' );
	$fields = $body; unset( $fields['ApiKey'] );
	$calls = get_option( 'digi_hc_calls', array() );
	$calls[] = array( 'cmd' => $cmd, 'fields' => $fields, 'key_ok' => ( $body['ApiKey'] ?? '' ) === ( digi_hc_secrets()['namecheap'] ?? '§' ), 'key_in_url' => false !== strpos( (string) $url, 'ApiKey' ), 'uri' => (string) ( $_SERVER['REQUEST_URI'] ?? '' ) );
	update_option( 'digi_hc_calls', $calls, false );
	$taken = array( 'ocupado.com', 'miempresa.com', 'ajeno.com', 'ajeno.mx', 'ajeno.lat', 'ajeno.net' );
	switch ( $cmd ) {
		case 'namecheap.domains.check':
			// Varios dominios separados por comas (el buscador estilo registrador los consulta en lote).
			$xml = '';
			foreach ( explode( ',', (string) $body['DomainList'] ) as $d ) $xml .= '<DomainCheckResult Domain="' . esc_attr( $d ) . '" Available="' . ( in_array( $d, $taken, true ) ? 'false' : 'true' ) . '" IsPremiumName="false" EapFee="0" />';
			return digi_hc_xml( $xml );
		case 'namecheap.users.getBalances':
			return digi_hc_xml( '<UserGetBalancesResult Currency="USD" AvailableBalance="500.00" AccountBalance="500.00" />' );
		case 'namecheap.domains.getTldList':
			$out = '';
			foreach ( array( 'com', 'net', 'org', 'mx', 'lat' ) as $t ) $out .= '<Tld Name="' . $t . '" IsApiRegisterable="true" IsApiTransferable="' . ( 'mx' === $t ? 'false' : 'true' ) . '" IsEppRequired="true">' . $t . '</Tld>';
			return digi_hc_xml( '<Tlds>' . $out . '</Tlds>' );
		case 'namecheap.users.getPricing':
			// .com cuesta 9.99 USD en todo; «caro» se simula con .net: 60 USD por transferir.
			$tld = (string) $body['ProductName']; $your = 'net' === $tld && 'TRANSFER' === $body['ActionName'] ? 60 : 9.99;
			return digi_hc_xml( '<UserGetPricingResult><ProductType Name="domains"><ProductCategory Name="' . esc_attr( strtolower( $body['ActionName'] ) ) . '"><Product Name="' . esc_attr( $tld ) . '"><Price Duration="1" DurationType="YEAR" Price="' . ( $your + 1 ) . '" YourPrice="' . $your . '" YourAdditonalCost="0.18" Currency="USD" /></Product></ProductCategory></ProductType></UserGetPricingResult>' );
		case 'namecheap.domains.getInfo':
			return digi_hc_xml( '<Error Number="2019166">Domain not found</Error>', false );
	}
	return digi_hc_xml( '<Error Number="1010000">Unknown command</Error>', false );
}, 10, 3 );

/** Corta la redirección de un pago aceptado (pay_action sale con exit) sin que la atrape el catch (Exception) de WooCommerce. */
class Digi_HC_Redirect extends Error {}
function digi_hc_out( array $data, int $status = 200 ) { status_header( $status ); header( 'Content-Type: application/json; charset=utf-8' ); echo wp_json_encode( $data ); exit; }

add_action( 'init', static function () {
	if ( ! isset( $_GET['digi_hc'] ) ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$token = trim( (string) @file_get_contents( DIGI_HC_DIR . '/token.txt' ) );
	if ( '' === $token || ! hash_equals( $token, (string) ( $_GET['token'] ?? '' ) ) ) digi_hc_out( array( 'error' => 'token' ), 403 );
	$admin = get_user_by( 'login', 'admin' );
	wp_set_current_user( $admin->ID );
	$step = sanitize_key( wp_unslash( $_GET['digi_hc'] ) );
	switch ( $step ) {
		case 'store':
			update_option( 'woocommerce_currency', 'MXN' );
			update_option( 'woocommerce_default_country', 'MX:JA' );
			update_option( 'woocommerce_enable_guest_checkout', 'yes' );
			update_option( 'woocommerce_cheque_settings', array( 'enabled' => 'yes', 'title' => 'Cheque', 'description' => '', 'instructions' => '' ) );
			$term = wp_insert_term( 'Hosting', 'product_cat' );
			$cat  = is_wp_error( $term ) ? (int) $term->get_error_data() : (int) $term['term_id'];
			$make = static function ( $name, $price, $sku = '', $cats = array(), $plan = '' ) {
				$p = new WC_Product_Simple();
				$p->set_name( $name ); $p->set_status( 'publish' ); $p->set_virtual( true ); $p->set_regular_price( (string) $price ); $p->set_category_ids( $cats );
				if ( $sku ) $p->set_sku( $sku );
				$id = $p->save();
				if ( $plan ) update_post_meta( $id, '_digitalisimo_webuzo_plan', $plan );
				return $id;
			};
			$ids = array( 'plan' => $make( 'Web Hosting Starter', 970, '', array( $cat ), 'digitalisimo_starter' ), 'com' => $make( 'Dominio .com', 300, 'dominio-com' ), 'net' => $make( 'Dominio .net', 280, 'dominio-net' ), 'mx' => $make( 'Dominio .mx', 600, 'dominio-mx' ), 'org' => $make( 'Dominio .org (sin vender)', 250, 'dominio-org' ), 'transfer' => $make( 'Transferencia de dominio', 250 ) );
			$secrets = array( 'namecheap' => 'NC-' . wp_generate_password( 24, false ), 'webuzo' => 'WZ-' . wp_generate_password( 24, false ), 'banxico' => 'BX-' . wp_generate_password( 24, false ), 'epp' => 'E' . wp_generate_password( 20, true, false ), 'nc_user' => 'ncuser' . wp_generate_password( 8, false ) );
			// Lo que dejó la pantalla de ajustes: la cuenta y las claves (no se tocan por MCP); la lista de fábrica vieja con .org.
			update_option( 'digitalisimo_hosting_options', array( 'enabled' => 1, 'inherit_network' => 0, 'api_user' => $secrets['nc_user'], 'username' => $secrets['nc_user'], 'api_key' => $secrets['namecheap'], 'client_ip' => '203.0.113.5', 'webuzo_url' => 'https://webuzo.test:2005', 'webuzo_api_user' => 'root', 'webuzo_api_key' => $secrets['webuzo'], 'banxico_token' => $secrets['banxico'], 'domain_products' => ".com|\n.mx|\n.org|", 'hosting_category_ids' => (string) $cat, 'provision_enabled' => 0 ), false );
			update_option( 'digitalisimo_hosting_ecommerce_migrated', 1 );
			// Una tienda que viene de la versión anterior (con «Productos por extensión» y los IDs de hosting): la migración
			// corre como al actualizar el plugin y deja los productos marcados.
			delete_option( Digitalisimo_Hosting_Products::MIGRATED );
			Digitalisimo_Hosting_Products::flush();
			Digitalisimo_Hosting_Products::migrate();
			require_once ABSPATH . 'wp-admin/includes/user.php';
			$reader = get_user_by( 'login', 'lectora' );
			$reader_id = $reader ? $reader->ID : wp_insert_user( array( 'user_login' => 'lectora', 'user_pass' => wp_generate_password( 24 ), 'user_email' => 'lectora@tienda.test', 'role' => 'shop_manager' ) );
			$a = WP_Application_Passwords::create_new_application_password( $admin->ID, array( 'name' => 'digi-hc' ) );
			$b = WP_Application_Passwords::create_new_application_password( $reader_id, array( 'name' => 'digi-hc' ) );
			$secrets['password:admin'] = $a[0]; $secrets['password:lectora'] = $b[0];
			file_put_contents( DIGI_HC_DIR . '/secrets.json', wp_json_encode( $secrets ) );
			delete_option( 'digi_hc_calls' );
			Digitalisimo_Hosting_Products::flush();
			digi_hc_out( array( 'products' => $ids, 'woocommerce' => WC()->version, 'gateways' => array_keys( WC()->payment_gateways()->get_available_payment_gateways() ) ) );
		case 'option':
			$o = get_option( 'digitalisimo_hosting_options' ); $s = digi_hc_secrets();
			digi_hc_out( array( 'same_account' => $o['api_key'] === $s['namecheap'] && $o['api_user'] === $s['nc_user'] && '203.0.113.5' === $o['client_ip'] && $o['webuzo_api_key'] === $s['webuzo'] && $o['banxico_token'] === $s['banxico'] && 'https://webuzo.test:2005' === $o['webuzo_url'], 'legacy_left' => array_values( array_intersect( array( 'domain_products', 'hosting_product_ids', 'hosting_category_ids', 'finder_upsell_ids' ), array_keys( $o ) ) ), 'migrated' => get_option( Digitalisimo_Hosting_Products::MIGRATED ), 'registrar_by_tld' => $o['registrar_by_tld'] ?? null, 'ask_domain' => $o['ask_domain'] ?? null, 'provision_enabled' => $o['provision_enabled'], 'resolved' => Digitalisimo_Hosting::domain_products(), 'plan_kind' => Digitalisimo_Hosting_Checkout::kind( (int) ( $_GET['plan'] ?? 0 ) ) ) );
		case 'editor':
			// El editor de producto con WooCommerce de verdad: la caja «Datos del producto» (pestañas y paneles), el bloque de
			// una variación y el guardado por los ganchos de WooCommerce (WC_Meta_Box_Product_Data::save y save_variations).
			require_once ABSPATH . 'wp-admin/includes/template.php';
			require_once WC_ABSPATH . 'includes/admin/wc-admin-functions.php';
			require_once WC_ABSPATH . 'includes/admin/wc-meta-box-functions.php';
			// Como en el escritorio (la sonda corre en una petición pública): los ganchos del editor de Hosting.
			if ( ! has_filter( 'woocommerce_product_data_tabs', array( 'Digitalisimo_Hosting_Product_Editor', 'tab' ) ) ) Digitalisimo_Hosting_Product_Editor::init();
			require_once WC_ABSPATH . 'includes/admin/meta-boxes/class-wc-meta-box-product-data.php';
			if ( ! class_exists( 'WC_Admin_Meta_Boxes' ) ) require_once WC_ABSPATH . 'includes/admin/class-wc-admin-meta-boxes.php';
			$ids = json_decode( (string) get_option( 'digi_hc_editor_ids', '' ), true );
			if ( ! $ids ) {
				$attr = new WC_Product_Attribute(); $attr->set_name( 'Periodo' ); $attr->set_options( array( 'Mensual', 'Anual', 'Trianual' ) ); $attr->set_visible( true ); $attr->set_variation( true );
				$v = new WC_Product_Variable(); $v->set_name( 'Plan Nube' ); $v->set_status( 'publish' ); $v->set_attributes( array( $attr ) ); $parent = $v->save();
				$vars = array();
				foreach ( array( 'Mensual' => 150, 'Anual' => 1500, 'Trianual' => 3900 ) as $period => $price ) { $x = new WC_Product_Variation(); $x->set_parent_id( $parent ); $x->set_attributes( array( 'periodo' => $period ) ); $x->set_regular_price( (string) $price ); $x->set_status( 'publish' ); $x->set_virtual( true ); $vars[ $period ] = $x->save(); }
				$d = new WC_Product_Simple(); $d->set_name( 'Dominio .lat' ); $d->set_status( 'publish' ); $d->set_virtual( true ); $d->set_regular_price( '190' ); $lat = $d->save();
				$ids = array( 'parent' => $parent, 'vars' => $vars, 'lat' => $lat );
				update_option( 'digi_hc_editor_ids', wp_json_encode( $ids ), false );
			}
			$GLOBALS['post'] = get_post( $ids['lat'] ); $GLOBALS['thepostid'] = $ids['lat']; $GLOBALS['product_object'] = wc_get_product( $ids['lat'] );
			ob_start(); WC_Meta_Box_Product_Data::output( get_post( $ids['lat'] ) ); $box = ob_get_clean();
			ob_start(); do_action( 'woocommerce_product_after_variable_attributes', 0, array(), get_post( $ids['vars']['Mensual'] ) ); $var = ob_get_clean();
			// Guardar como el formulario del editor: Dominio .lat (registro) y, en el plan, Hosting con su paquete.
			$_POST = array( 'product-type' => 'simple', '_regular_price' => '190', '_visibility' => 'visible', 'digitalisimo_hosting' => array( 'type' => 'domain', 'tld' => '.lat', 'action' => 'register' ) );
			WC_Meta_Box_Product_Data::save( $ids['lat'], get_post( $ids['lat'] ) );
			$_POST = array( 'product-type' => 'variable', 'digitalisimo_hosting' => array( 'type' => 'hosting', 'plan' => 'digitalisimo_starter', 'period' => '12' ) );
			WC_Meta_Box_Product_Data::save( $ids['parent'], get_post( $ids['parent'] ) );
			$post = array( 'variable_post_id' => array(), 'digitalisimo_hosting_var' => array() );
			$i = 0;
			foreach ( array( 'Mensual' => 1, 'Anual' => 12, 'Trianual' => 36 ) as $period => $months ) {
				$vid = $ids['vars'][ $period ];
				$post['variable_post_id'][ $i ] = $vid; $post['variable_regular_price'][ $i ] = (string) wc_get_product( $vid )->get_regular_price(); $post['variable_menu_order'][ $i ] = $i; $post['variable_enabled'][ $i ] = 'on'; $post['attribute_periodo'][ $i ] = $period;
				$post['digitalisimo_hosting_var'][ $i ] = array( 'type' => 'inherit', 'plan' => '', 'period' => (string) $months );
				$i++;
			}
			$_POST = $post + array( 'product-type' => 'variable' );
			WC_Meta_Box_Product_Data::save_variations( $ids['parent'], get_post( $ids['parent'] ) );
			$_POST = array();
			Digitalisimo_Hosting_Products::flush();
			$cat = Digitalisimo_Hosting_Products::catalog();
			$periods = array(); foreach ( $cat['hosting'] as $h ) if ( (int) $h['parent'] === (int) $ids['parent'] ) $periods[ $h['id'] ] = array( $h['plan'], $h['period'] );
			$map = Digitalisimo_Hosting::domain_products(); $kind_lat = Digitalisimo_Hosting_Checkout::kind( $ids['lat'] );
			$settings = ( static function () { ob_start(); Digitalisimo_Hosting::page(); return ob_get_clean(); } )();
			// El resto del ensayo vende .com, .net y .mx: el .lat de prueba vuelve a «Ninguno».
			update_post_meta( $ids['lat'], Digitalisimo_Hosting_Products::META_TYPE, 'none' ); Digitalisimo_Hosting_Products::flush();
			digi_hc_out( array( 'ids' => $ids, 'box' => $box, 'variation' => $var, 'map' => $map, 'periods' => $periods, 'kind_lat' => $kind_lat, 'errors' => class_exists( 'WC_Admin_Meta_Boxes' ) ? WC_Admin_Meta_Boxes::$meta_box_errors : array(), 'settings' => $settings ) );
		case 'state':
			$order = wc_get_order( absint( $_GET['id'] ?? 0 ) );
			if ( ! $order ) digi_hc_out( array( 'error' => 'pedido' ), 404 );
			$items = array();
			foreach ( $order->get_items() as $item ) { $meta = array(); foreach ( $item->get_meta_data() as $m ) $meta[ $m->key ] = $m->value; $items[] = array( 'product' => $item->get_product_id(), 'name' => $item->get_name(), 'meta' => $meta ); }
			$keys = array(); foreach ( $order->get_meta_data() as $m ) $keys[] = $m->key;
			$epp_ok = $order->get_meta( '_digitalisimo_epp' ) ? Digitalisimo_Hosting_Checkout::epp( $order, 'ajeno.com' ) === digi_hc_secrets()['epp'] : null;
			$rest = rest_do_request( new WP_REST_Request( 'GET', '/wc/v3/orders/' . $order->get_id() ) );
			$data = $rest->get_data();
			$rest_keys = array(); foreach ( (array) ( $data['meta_data'] ?? array() ) as $m ) $rest_keys[] = is_object( $m ) ? $m->key : ( $m['key'] ?? '' );
			$notes = array(); foreach ( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ) as $n ) $notes[] = $n->content;
			digi_hc_out( array( 'status' => $order->get_status(), 'customer' => $order->get_customer_id(), 'items' => $items, 'meta_keys' => $keys, 'epp_ok' => $epp_ok, 'rest_status' => $rest->get_status(), 'rest_meta_keys' => $rest_keys, 'rest_json' => wp_json_encode( $data ), 'notes' => $notes ) );
		case 'page':
			$id = (int) get_option( 'digi_hc_page' );
			if ( ! $id || ! get_post( $id ) ) {
				$id = (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Dominios (atómica)' ) );
				$s = static function ( $v ) { return array( '$$type' => 'string', 'value' => $v ); };
				$data = array(
					array( 'id' => 'dc0a001', 'elType' => 'e-div-block', 'settings' => array(), 'isInner' => false, 'elements' => array(
						array( 'id' => 'dc0f001', 'elType' => 'e-form', 'settings' => array(), 'isInner' => false, 'elements' => array(
							array( 'id' => 'dc0i001', 'elType' => 'widget', 'widgetType' => 'e-form-input', 'settings' => array( '_cssid' => $s( 'dominio' ), 'placeholder' => $s( 'minegocio' ) ), 'elements' => array() ),
							array( 'id' => 'dc0b001', 'elType' => 'widget', 'widgetType' => 'e-form-submit-button', 'settings' => array(), 'elements' => array() ),
						) ),
						array( 'id' => 'dc0r001', 'elType' => 'widget', 'widgetType' => 'shortcode', 'settings' => array( 'shortcode' => '[resultado_dominio]' ), 'elements' => array() ),
					) ),
					array( 'id' => 'dc0a002', 'elType' => 'e-div-block', 'settings' => array(), 'isInner' => false, 'elements' => array(
						array( 'id' => 'dc0w001', 'elType' => 'widget', 'widgetType' => 'shortcode', 'settings' => array( 'shortcode' => '[digitalisimo_domain_search]' ), 'elements' => array() ),
					) ),
				);
				update_post_meta( $id, '_elementor_edit_mode', 'builder' );
				update_post_meta( $id, '_elementor_template_type', 'wp-page' );
				update_post_meta( $id, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '' );
				update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
				update_option( 'digi_hc_page', $id, false );
			}
			$exp = \Elementor\Plugin::$instance->experiments;
			digi_hc_out( array( 'id' => $id, 'atomic' => $exp->is_feature_active( 'e_atomic_elements' ), 'atomic_form' => $exp->is_feature_active( 'e_pro_atomic_form' ) ) );
		case 'finder_page':
			// Una página con el buscador estilo registrador y el carrito de WooCommerce (de bloques en una instalación nueva).
			$id = (int) get_option( 'digi_hc_finder_page' );
			if ( ! $id || ! get_post( $id ) ) {
				$id = (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Busca tu dominio', 'post_content' => '[digitalisimo_buscador_dominios]' ) );
				update_option( 'digi_hc_finder_page', $id, false );
			}
			$cart = (int) wc_get_page_id( 'cart' );
			$content = (string) get_post_field( 'post_content', $cart );
			// Una instalación vieja de WooCommerce pudo dejar el shortcode: el ensayo usa el carrito de bloques.
			if ( false === strpos( $content, 'wp:woocommerce/cart' ) ) {
				wp_update_post( array( 'ID' => $cart, 'post_content' => '<!-- wp:woocommerce/cart /-->' ) );
			}
			digi_hc_out( array( 'id' => $id, 'cart' => $cart, 'cart_url' => get_permalink( $cart ), 'block_cart' => has_block( 'woocommerce/cart', $cart ) ) );
		case 'carrito':
			// N: el carrito clásico estilo registrador. Plan variable con cada variación marcada como Hosting (el producto padre
			// sin tipo), un plan por compra, «Simplificar checkout» con la venta automática apagada, IVA mostrado, precio de renovación
			// del .com, carrito y pago clásicos ([woocommerce_cart], [woocommerce_checkout]) y Mercado Pago de prueba.
			$attr = new WC_Product_Attribute(); $attr->set_name( 'Periodo' ); $attr->set_options( array( 'Mensual', 'Anual' ) ); $attr->set_visible( true ); $attr->set_variation( true );
			$parent = new WC_Product_Variable(); $parent->set_name( 'Plan Nube' ); $parent->set_status( 'publish' ); $parent->set_virtual( true ); $parent->set_attributes( array( $attr ) );
			$pid = $parent->save();
			$vars = array();
			foreach ( array( 'Mensual' => array( 150, 1 ), 'Anual' => array( 1500, 12 ) ) as $label => $v ) {
				$var = new WC_Product_Variation(); $var->set_parent_id( $pid ); $var->set_attributes( array( 'periodo' => $label ) ); $var->set_regular_price( (string) $v[0] ); $var->set_virtual( true ); $var->set_status( 'publish' );
				$vid = $var->save();
				update_post_meta( $vid, Digitalisimo_Hosting_Products::META_TYPE, 'hosting' ); update_post_meta( $vid, Digitalisimo_Hosting_Products::META_PLAN, 'digitalisimo_starter' ); update_post_meta( $vid, Digitalisimo_Hosting_Products::META_PERIOD, $v[1] );
				$vars[ $label ] = $vid;
			}
			WC_Product_Variable::sync( $pid );
			$com = (int) ( Digitalisimo_Hosting::domain_products()['.com'] ?? 0 );
			update_post_meta( $com, Digitalisimo_Hosting_Products::META_RENEWAL, '450' );
			$o = get_option( 'digitalisimo_hosting_options' );
			// «Reemplazar el plan» guardado de antes: ya no existe y se ignora (un plan nunca reemplaza a otro).
			update_option( 'digitalisimo_hosting_options', array( 'replace_hosting' => 1, 'ask_domain' => 1, 'require_domain_hosting' => 0, 'simplify_checkout' => 1, 'provision_enabled' => 0 ) + $o, false );
			// Como digitalisimo.lat: precios capturados sin IVA y mostrados con IVA (16 % en México).
			update_option( 'woocommerce_calc_taxes', 'yes' ); update_option( 'woocommerce_prices_include_tax', 'no' );
			update_option( 'woocommerce_tax_display_shop', 'incl' ); update_option( 'woocommerce_tax_display_cart', 'incl' ); update_option( 'woocommerce_tax_based_on', 'base' );
			if ( ! WC_Tax::find_rates( array( 'country' => 'MX', 'state' => 'JA', 'postcode' => '', 'city' => '', 'tax_class' => '' ) ) ) WC_Tax::_insert_tax_rate( array( 'tax_rate_country' => 'MX', 'tax_rate_state' => '', 'tax_rate' => '16.0000', 'tax_rate_name' => 'IVA', 'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 0, 'tax_rate_order' => 0, 'tax_rate_class' => '' ) );
			$cart = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Carrito clásico', 'post_content' => '[woocommerce_cart]' ) );
			$checkout = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Pago clásico', 'post_content' => '[woocommerce_checkout]' ) );
			update_option( 'woocommerce_cart_page_id', $cart ); update_option( 'woocommerce_checkout_page_id', $checkout );
			update_option( 'digi_hc_mp', 'yes' );
			Digitalisimo_Hosting_Products::flush();
			digi_hc_out( array( 'parent' => $pid, 'mensual' => $vars['Mensual'], 'anual' => $vars['Anual'], 'com' => $com, 'cart' => $cart, 'checkout' => $checkout, 'kind_parent' => Digitalisimo_Hosting_Checkout::kind( $pid ), 'kind_anual' => Digitalisimo_Hosting_Checkout::kind( $vars['Anual'] ), 'gateways' => array_keys( WC()->payment_gateways()->get_available_payment_gateways() ) ) );
		case 'renov':
			// R/B1: el re-precio con pedidos reales de WooCommerce (sección R de run.mjs; sonda de la revisión crítica, PG6).
			$P = 'Digitalisimo_Hosting_Provisioning'; $K = Digitalisimo_Hosting_Products::META_RENEWAL;
			$snap = static function ( $id ) { $o = wc_get_order( $id ); $l = array(); foreach ( $o->get_items() as $i ) $l[] = (float) $i->get_total(); return array( 'status' => $o->get_status(), 'total' => (float) $o->get_total(), 'lines' => $l, 'notes' => array_map( static function ( $n ) { return $n->content; }, wc_get_order_notes( array( 'order_id' => $id ) ) ) ); };
			$com = (int) ( Digitalisimo_Hosting::domain_products()['.com'] ?? 0 );
			$mk = static function ( $domain ) use ( $P, $com ) {
				$sid = wp_insert_post( array( 'post_type' => $P::CPT, 'post_status' => 'publish', 'post_title' => $domain ) );
				$P::svc_set( $sid, array( 'domain' => $domain, 'domain_product' => $com, 'status' => 'active', 'customer' => 0, 'email' => 'ana@cliente.test', 'expires' => time() + 20 * DAY_IN_SECONDS, 'domain_registered' => 1 ) );
				$m = new ReflectionMethod( $P, 'new_renewal' ); $m->setAccessible( true );
				$o = $m->invoke( null, $sid, array( 'domain_product' => wc_get_product( $com ) ), array( 'hosting' => false, 'domain' => true, 'period' => 12 ), 'ensayo' );
				return array( $sid, $o ? $o->get_id() : 0 );
			};
			$sync = new ReflectionMethod( $P, 'sync_renewal_price' ); $sync->setAccessible( true );
			$out = array();
			update_post_meta( $com, $K, '450' );
			list( $s1, $o1 ) = $mk( 'r-normal.com' );
			update_post_meta( $com, $K, '520' ); $sync->invoke( null, wc_get_order( $o1 ), $s1 ); $out['normal'] = $snap( $o1 );
			update_post_meta( $com, $K, '450' );
			list( $s2, $o2 ) = $mk( 'r-pagado.com' );
			$stale = wc_get_order( $o2 );
			$fresh = wc_get_order( $o2 ); $fresh->set_payment_method( 'woo-mercado-pago-basic' ); $fresh->save(); $fresh->payment_complete( 'TX-R-1' );
			update_post_meta( $com, $K, '900' ); $sync->invoke( null, $stale, $s2 ); $out['pagado'] = $snap( $o2 );
			update_post_meta( $com, $K, '450' );
			list( $s3, $o3 ) = $mk( 'r-ficha.com' );
			$f = wc_get_order( $o3 ); $f->set_payment_method( 'woo-mercado-pago-ticket' ); $f->save();
			update_post_meta( $com, $K, '900' ); $sync->invoke( null, wc_get_order( $o3 ), $s3 ); $out['ficha'] = $snap( $o3 );
			// N1 (segunda revisión): «Pagar» sin marcar los términos con el pay_action REAL de WooCommerce (dispara
			// woocommerce_before_pay_action y regresa sin forma de pago); sube el precio; el cliente paga con cheque.
			update_post_meta( $com, $K, '450' );
			list( $s4, $o4 ) = $mk( 'r-intento.com' );
			wc_load_cart();
			$pay = static function ( $id, array $post ) {
				global $wp;
				// Cada «Pagar» es una petición nueva: el aviso de error de la anterior (términos) no debe frenar el pago.
				wc_clear_notices();
				$o = wc_get_order( $id );
				$wp->query_vars['order-pay'] = $id;
				$_GET['key'] = $o->get_order_key();
				$_POST = $_REQUEST = array( 'woocommerce_pay' => 1, 'woocommerce-pay-nonce' => wp_create_nonce( 'woocommerce-pay' ), 'terms-field' => 1 ) + $post;
				$stop = static function () { throw new Digi_HC_Redirect(); };
				add_filter( 'wp_redirect', $stop, 1 );
				$level = ob_get_level();
				try { WC_Form_Handler::pay_action(); } catch ( Digi_HC_Redirect $e ) {} // el éxito redirige y sale: aquí no
				while ( ob_get_level() > $level ) ob_end_clean();
				$GLOBALS['digi_hc_pay_notices'] = wp_list_pluck( wc_get_notices( 'error' ), 'notice' );
				remove_filter( 'wp_redirect', $stop, 1 );
				$_POST = $_REQUEST = array(); unset( $_GET['key'] );
			};
			$pay( $o4, array( 'payment_method' => 'cheque' ) );
			$t = wc_get_order( $o4 );
			$out['intento_terminos'] = array( 'method' => $t->get_payment_method(), 'charged' => $t->get_meta( '_digitalisimo_domain_charged' ) );
			update_post_meta( $com, $K, '520' ); $sync->invoke( null, wc_get_order( $o4 ), $s4 );
			$pay( $o4, array( 'payment_method' => 'cheque', 'terms' => 'on' ) );
			$cobrado = new ReflectionMethod( $P, 'charged_for_domain' ); $cobrado->setAccessible( true );
			$t = wc_get_order( $o4 ); $line = null; foreach ( $t->get_items() as $i ) { $line = $i; break; }
			$out['intento'] = $snap( $o4 ) + array( 'method' => $t->get_payment_method(), 'charged' => $t->get_meta( '_digitalisimo_domain_charged' ), 'cobrado' => $line ? (float) $cobrado->invoke( null, $t, $line ) : null, 'avisos' => $GLOBALS['digi_hc_pay_notices'] ?? array() );
			// N3: la forma de pago escrita en la base por otra petición (la ficha) mientras esta petición tiene el pedido en
			// su caché: la relectura debe verla.
			update_post_meta( $com, $K, '450' );
			list( $s5, $o5 ) = $mk( 'r-cache.com' );
			$cached = wc_get_order( $o5 ); $cached->get_payment_method();
			global $wpdb;
			$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
			if ( $hpos ) $wpdb->update( $wpdb->prefix . 'wc_orders', array( 'payment_method' => 'woo-mercado-pago-ticket' ), array( 'id' => $o5 ) );
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_payment_method'", $o5 ) ) ) $wpdb->update( $wpdb->postmeta, array( 'meta_value' => 'woo-mercado-pago-ticket' ), array( 'post_id' => $o5, 'meta_key' => '_payment_method' ) );
			elseif ( ! $hpos ) $wpdb->insert( $wpdb->postmeta, array( 'post_id' => $o5, 'meta_key' => '_payment_method', 'meta_value' => 'woo-mercado-pago-ticket' ) );
			update_post_meta( $com, $K, '900' ); $sync->invoke( null, $cached, $s5 );
			$out['cache'] = $snap( $o5 ) + array( 'hpos' => $hpos, 'en_cache' => wc_get_order( $o5 )->get_payment_method() );
			update_post_meta( $com, $K, '450' );
			digi_hc_out( $out );
		case 'cheque':
			// Con «no», Mercado Pago (de prueba) queda como la única forma de pago.
			update_option( 'woocommerce_cheque_settings', array( 'enabled' => 'yes' === ( $_GET['on'] ?? '' ) ? 'yes' : 'no', 'title' => 'Cheque', 'description' => '', 'instructions' => '' ) );
			digi_hc_out( array( 'ok' => 1 ) );
		case 'calls':
			digi_hc_out( array( 'calls' => get_option( 'digi_hc_calls', array() ) ) );
	}
	digi_hc_out( array( 'error' => 'paso' ), 400 );
}, 99 );
