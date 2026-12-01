<?php
/**
 * Sonda del ensayo de DIGITALÍSIMO Suscripciones (mu-plugin que copia setup.php) con WooCommerce real. Nada sale del
 * sitio: los correos se capturan (pre_wp_mail) y no hay pasarelas reales (transferencia y contra entrega de WooCommerce).
 * `?digi_subs=<paso>&token=<token>` devuelve JSON: state, store, create, next, run, order, sub, record, lock, unlock,
 * mails, counters, fake_original, coexistence, unfake_original.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
const DIGI_SUBS_DIR = '/digi-probe';

register_shutdown_function( static function () {
	$e = error_get_last();
	if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) file_put_contents( DIGI_SUBS_DIR . '/fatal.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . ' ' . $e['message'] . ' en ' . $e['file'] . ':' . $e['line'] . "\n", FILE_APPEND );
} );
set_error_handler( static function ( $severity, $message, $file, $line ) {
	if ( false !== strpos( (string) $file, 'digitalisimo-store/' ) ) file_put_contents( DIGI_SUBS_DIR . '/php-errors.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . " · PHP $severity: $message en $file:$line\n", FILE_APPEND );
	return false;
} );

// Correos: se guardan y no se mandan.
add_filter( 'pre_wp_mail', static function ( $pre, $atts ) {
	$mails   = json_decode( (string) @file_get_contents( DIGI_SUBS_DIR . '/mails.json' ), true ) ?: array();
	$mails[] = array( 'to' => is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : (string) $atts['to'], 'subject' => (string) $atts['subject'] );
	file_put_contents( DIGI_SUBS_DIR . '/mails.json', wp_json_encode( $mails ) );
	return true;
}, 10, 2 );
// Ninguna petición sale del sitio.
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) {
	$host = wp_parse_url( (string) $url, PHP_URL_HOST );
	if ( false !== $pre || ! $host || in_array( $host, array( '127.0.0.1', 'localhost', wp_parse_url( home_url(), PHP_URL_HOST ) ), true ) ) return $pre;
	// Quién la pide: WordPress y WooCommerce consultan sus servidores por su cuenta; lo que importa es si la pide este plugin.
	$own   = false;
	$where = array();
	foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
		$where[] = basename( (string) ( $frame['file'] ?? '' ) ) . ':' . ( $frame['line'] ?? 0 ) . ' ' . ( $frame['class'] ?? '' ) . ( $frame['type'] ?? '' ) . ( $frame['function'] ?? '' );
		// Es de este plugin si la llamada a wp_remote_*() está en su código (WooCommerce, por ejemplo, consulta sus
		// notificaciones al desactivarse cualquier plugin, también cuando lo desactiva el cambio en un clic).
		if ( in_array( $frame['function'] ?? '', array( 'wp_remote_get', 'wp_remote_post', 'wp_remote_request', 'wp_remote_head', 'wp_safe_remote_get', 'wp_safe_remote_post', 'wp_safe_remote_request' ), true ) && false !== strpos( (string) ( $frame['file'] ?? '' ), '/digitalisimo-store/modules/subscriptions/' ) ) $own = true;
	}
	if ( $own ) file_put_contents( DIGI_SUBS_DIR . '/outbound-own-detail.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . ' → ' . $url . "\n  " . implode( "\n  ", array_slice( $where, 0, 30 ) ) . "\n", FILE_APPEND );
	$file  = DIGI_SUBS_DIR . ( $own ? '/outbound-own.json' : '/outbound.json' );
	$out   = json_decode( (string) @file_get_contents( $file ), true ) ?: array();
	$out[] = $host;
	file_put_contents( $file, wp_json_encode( array_values( array_unique( $out ) ) ) );
	return new WP_Error( 'digi_offline', 'Sin red en el ensayo.' );
}, 1, 3 );
// Contadores de ganchos (para comprobar que nada se dispara dos veces).
foreach ( array( 'woocommerce_subscription_renewal_payment_complete', 'digitalisimo_subscriptions_overdue', 'woocommerce_generated_manual_renewal_order', 'digitalisimo_subscriptions_duplicate_cycle_payment' ) as $digi_hook ) {
	add_action( $digi_hook, static function ( ...$args ) use ( $digi_hook ) {
		$sub = $args[0] ?? null;
		$id  = is_object( $sub ) && method_exists( $sub, 'get_id' ) ? $sub->get_id() : ( is_object( $args[1] ?? null ) && method_exists( $args[1], 'get_id' ) ? $args[1]->get_id() : (int) $sub );
		if ( 'woocommerce_generated_manual_renewal_order' === $digi_hook && is_object( $args[1] ?? null ) ) $id = $args[1]->get_id();
		$c = get_option( 'digi_subs_counters', array() );
		$c[ $digi_hook . ':' . $id ] = ( $c[ $digi_hook . ':' . $id ] ?? 0 ) + 1;
		update_option( 'digi_subs_counters', $c, false );
	}, 1, 4 );
}

add_action( 'init', static function () {
	if ( ! isset( $_GET['digi_subs'] ) ) return;
	$token = trim( (string) @file_get_contents( DIGI_SUBS_DIR . '/token.txt' ) );
	if ( '' === $token || ! hash_equals( $token, (string) ( $_GET['token'] ?? '' ) ) ) { status_header( 403 ); exit; }
	try {
		$out = digi_subs_step( sanitize_key( $_GET['digi_subs'] ) );
	} catch ( Throwable $e ) {
		$out = array( 'error' => get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
	}
	wp_send_json( $out );
}, 99 );

function digi_subs_date( $time ) { return $time ? gmdate( 'Y-m-d H:i:s', (int) $time ) : ''; }

function digi_subs_actions( $hook, $id, $status = 'pending' ) {
	if ( ! function_exists( 'as_get_scheduled_actions' ) ) return array();
	$out = array();
	foreach ( as_get_scheduled_actions( array( 'hook' => $hook, 'status' => $status, 'per_page' => 100 ) ) as $action_id => $action ) {
		$args = $action->get_args();
		$first = is_array( $args ) ? ( $args['subscription_id'] ?? ( $args[0] ?? 0 ) ) : 0;
		if ( (int) $first !== (int) $id ) continue;
		$date = $action->get_schedule() && method_exists( $action->get_schedule(), 'get_date' ) && $action->get_schedule()->get_date() ? $action->get_schedule()->get_date()->getTimestamp() : 0;
		$out[] = array( 'id' => $action_id, 'args' => $args, 'at' => $date );
	}
	return $out;
}

function digi_subs_step( $step ) {
	$id = absint( $_GET['id'] ?? 0 );
	switch ( $step ) {
		case 'state':
			return array(
				'active'        => class_exists( 'WC_Subscriptions_Plugin', false ) && class_exists( 'Digitalisimo\\Subscriptions\\Plugin', false ),
				'compat'        => class_exists( 'WC_Subscriptions', false ) ? WC_Subscriptions::$version : '',
				'own'           => get_option( 'digitalisimo_subscriptions_version' ),
				'endpoints'     => array( get_option( 'woocommerce_myaccount_subscriptions_endpoint' ), get_option( 'woocommerce_myaccount_view_subscription_endpoint' ) ),
				'manual'        => get_option( 'woocommerce_subscriptions_accept_manual_renewals' ),
				'types'         => array( get_option( 'woocommerce_subscriptions_enable_simple_subscription' ), get_option( 'woocommerce_subscriptions_enable_variable_subscription' ) ),
				'product_types' => array_keys( array_intersect_key( wc_get_product_types(), array( 'subscription' => 1, 'variable-subscription' => 1 ) ) ),
				'hpos'          => function_exists( 'wcs_is_custom_order_tables_usage_enabled' ) ? wcs_is_custom_order_tables_usage_enabled() : null,
				'hooks'         => array( 'payment' => (bool) has_action( 'woocommerce_scheduled_subscription_payment' ), 'advance' => (bool) has_action( 'digitalisimo_subscriptions_advance_renewal' ) ),
				'blocks_compat' => class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ? \Automattic\WooCommerce\Utilities\FeaturesUtil::get_compatible_plugins_for_feature( 'cart_checkout_blocks', true ) : null,
				'hpos_compat'   => class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ? \Automattic\WooCommerce\Utilities\FeaturesUtil::get_compatible_plugins_for_feature( 'custom_order_tables', true ) : null,
				'textdomain'    => is_textdomain_loaded( 'digitalisimo-subscriptions' ),
				'locale'        => determine_locale(),
				'outbound'      => json_decode( (string) @file_get_contents( DIGI_SUBS_DIR . '/outbound-own.json' ), true ) ?: array(),
				'outbound_core' => json_decode( (string) @file_get_contents( DIGI_SUBS_DIR . '/outbound.json' ), true ) ?: array(),
			);
		case 'store':
			update_option( 'permalink_structure', '/%postname%/' );
			update_option( 'woocommerce_currency', 'MXN' );
			update_option( 'woocommerce_default_country', 'MX:DF' );
			foreach ( array( 'bacs', 'cod' ) as $gateway ) {
				$s = get_option( 'woocommerce_' . $gateway . '_settings', array() );
				$s['enabled'] = 'yes';
				update_option( 'woocommerce_' . $gateway . '_settings', $s );
			}
			$user = get_user_by( 'login', 'clienta' );
			$uid  = $user ? $user->ID : wp_insert_user( array( 'user_login' => 'clienta', 'user_pass' => 'clave-de-prueba-123', 'user_email' => 'clienta@ejemplo.test', 'role' => 'customer', 'first_name' => 'Ana', 'last_name' => 'Pérez' ) );
			foreach ( array( 'billing_first_name' => 'Ana', 'billing_last_name' => 'Pérez', 'billing_email' => 'clienta@ejemplo.test', 'billing_country' => 'MX', 'billing_state' => 'DF', 'billing_city' => 'Ciudad de México', 'billing_address_1' => 'Calle 1', 'billing_postcode' => '01000', 'billing_phone' => '5555555555' ) as $k => $v ) update_user_meta( $uid, $k, $v );
			$product = new WC_Product_Subscription();
			$product->set_name( 'Plan mensual' );
			$product->set_regular_price( '100' );
			$product->set_virtual( true );
			$product->update_meta_data( '_subscription_price', '100' );
			$product->update_meta_data( '_subscription_period', 'month' );
			$product->update_meta_data( '_subscription_period_interval', '1' );
			$product->update_meta_data( '_subscription_length', '0' );
			$product->update_meta_data( '_subscription_sign_up_fee', '' );
			$product->update_meta_data( '_subscription_trial_length', '0' );
			$product->set_status( 'publish' );
			$pid = $product->save();
			$yearly = new WC_Product_Subscription();
			$yearly->set_name( 'Plan anual' );
			$yearly->set_regular_price( '1000' );
			$yearly->set_virtual( true );
			foreach ( array( '_subscription_price' => '1000', '_subscription_period' => 'year', '_subscription_period_interval' => '1', '_subscription_length' => '0', '_subscription_trial_length' => '0' ) as $k => $v ) $yearly->update_meta_data( $k, $v );
			$yearly->set_status( 'publish' );
			$yid = $yearly->save();
			// Una página de pago clásica (shortcode), además de la de bloques que crea WooCommerce.
			$classic = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Pago clásico', 'post_name' => 'pago-clasico', 'post_content' => '[woocommerce_checkout]' ) );
			flush_rewrite_rules();
			return array( 'customer' => $uid, 'product' => $pid, 'yearly' => $yid, 'classic' => $classic, 'checkout' => wc_get_page_id( 'checkout' ), 'myaccount' => get_permalink( wc_get_page_id( 'myaccount' ) ) );
		case 'create':
			$product = wc_get_product( absint( $_GET['product'] ?? 0 ) );
			$user    = get_user_by( 'login', 'clienta' );
			$order   = wc_create_order( array( 'customer_id' => $user->ID ) );
			$order->add_product( $product, 1 );
			$order->set_payment_method( 'bacs' );
			$order->set_billing_email( 'clienta@ejemplo.test' );
			$order->calculate_totals();
			$order->update_status( 'completed' );
			$period = $product->get_meta( '_subscription_period' );
			$sub    = wcs_create_subscription( array( 'order_id' => $order->get_id(), 'customer_id' => $user->ID, 'billing_period' => $period, 'billing_interval' => 1, 'start_date' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
			if ( is_wp_error( $sub ) ) return array( 'error' => $sub->get_error_message() );
			$sub->add_product( $product, 1 );
			$sub->set_payment_method( 'bacs' );
			$sub->set_requires_manual_renewal( true );
			$sub->set_billing_email( 'clienta@ejemplo.test' );
			$sub->calculate_totals();
			$sub->update_dates( array( 'next_payment' => gmdate( 'Y-m-d H:i:s', time() + (int) ( $_GET['days'] ?? 3 ) * DAY_IN_SECONDS ) ) );
			$sub->update_status( 'active' );
			return array( 'id' => $sub->get_id(), 'parent' => $order->get_id(), 'next' => digi_subs_date( wcs_get_subscription( $sub->get_id() )->get_time( 'next_payment' ) ) );
		case 'order_subs':
			$ids = array();
			foreach ( wcs_get_subscriptions_for_order( absint( $_GET['order'] ?? 0 ), array( 'order_type' => 'any' ) ) as $sub ) $ids[] = array( 'id' => $sub->get_id(), 'status' => $sub->get_status(), 'manual' => $sub->is_manual(), 'period' => $sub->get_billing_period(), 'next' => digi_subs_date( $sub->get_time( 'next_payment' ) ) );
			$order = wc_get_order( absint( $_GET['order'] ?? 0 ) );
			return array( 'order_status' => $order ? $order->get_status() : '', 'subscriptions' => $ids );
		case 'expect':
			// Vencimiento siguiente calculado como WooCommerce Subscriptions (desde un vencimiento dado).
			$sub = wcs_get_subscription( $id );
			$due = (int) ( $_GET['due'] ?? 0 );
			$n   = max( 1, absint( $_GET['n'] ?? 1 ) );
			for ( $i = 0; $i < $n; $i++ ) $due = wcs_add_time( $sub->get_billing_interval(), $sub->get_billing_period(), $due, 'offset_site_time' );
			return array( 'next_ts' => (int) $due, 'next' => digi_subs_date( $due ) );
		case 'next':
			$sub = wcs_get_subscription( $id );
			$sub->update_dates( array( 'next_payment' => gmdate( 'Y-m-d H:i:s', time() + (float) ( $_GET['days'] ?? 3 ) * DAY_IN_SECONDS ) ) );
			return array( 'next' => digi_subs_date( wcs_get_subscription( $id )->get_time( 'next_payment' ) ) );
		case 'run':
			$hook    = sanitize_text_field( wp_unslash( $_GET['hook'] ?? '' ) );
			$ran     = array();
			foreach ( digi_subs_actions( $hook, $id ) as $action ) {
				ActionScheduler::runner()->process_action( $action['id'], 'digi-probe' );
				$ran[] = $action;
			}
			return array( 'ran' => $ran );
		case 'direct':
			// Llamada directa (las carreras de dos peticiones a la vez y los vencimientos ya pasados).
			$hook = sanitize_key( $_GET['hook'] ?? '' );
			$due  = (int) ( $_GET['due'] ?? 0 );
			if ( 'advance' === $hook ) return array( 'result' => Digitalisimo\Subscriptions\Manual_Renewal::advance( $id, $due ) );
			if ( 'grace' === $hook ) return array( 'result' => Digitalisimo\Subscriptions\Manual_Renewal::grace_end( $id, $due ) );
			if ( 'due' === $hook ) { do_action( 'woocommerce_scheduled_subscription_payment', $id ); return array( 'result' => 'done' ); }
			return array( 'error' => 'gancho desconocido' );
		case 'order':
			$order = wc_get_order( absint( $_GET['order'] ?? 0 ) );
			$order->update_status( sanitize_key( $_GET['status'] ?? '' ) );
			return array( 'status' => wc_get_order( $order->get_id() )->get_status() );
		case 'sub':
			$sub = wcs_get_subscription( $id );
			if ( ! $sub ) return array( 'error' => 'no existe' );
			$orders = array();
			foreach ( $sub->get_related_orders( 'all', 'renewal' ) as $o ) $orders[] = array( 'id' => $o->get_id(), 'status' => $o->get_status(), 'cycle' => $o->get_meta( '_digitalisimo_cycle' ), 'total' => $o->get_total(), 'method' => $o->get_payment_method(), 'title' => $o->get_payment_method_title(), 'paid' => $o->get_date_paid() ? $o->get_date_paid()->date( 'Y-m-d' ) : '', 'pay' => $o->get_checkout_payment_url() );
			usort( $orders, static function ( $a, $b ) { return $a['id'] <=> $b['id']; } );
			$notes = array();
			foreach ( wc_get_order_notes( array( 'order_id' => $id, 'limit' => 12 ) ) as $note ) $notes[] = wp_strip_all_tags( $note->content );
			return array(
				'status'   => $sub->get_status(),
				'manual'   => $sub->is_manual(),
				'next'     => digi_subs_date( $sub->get_time( 'next_payment' ) ),
				'next_ts'  => (int) $sub->get_time( 'next_payment' ),
				'overdue'  => $sub->get_meta( '_digitalisimo_overdue' ),
				'settled'  => $sub->get_meta( '_digitalisimo_settled_cycle' ),
				'orders'   => $orders,
				'notes'    => $notes,
				'actions'  => array(
					'advance' => digi_subs_actions( 'digitalisimo_subscriptions_advance_renewal', $id ),
					'remind'  => digi_subs_actions( 'digitalisimo_subscriptions_renewal_reminder', $id ),
					'grace'   => digi_subs_actions( 'digitalisimo_subscriptions_grace_end', $id ),
					'payment' => digi_subs_actions( 'woocommerce_scheduled_subscription_payment', $id ),
				),
			);
		case 'record':
			wp_set_current_user( 1 );
			$sub    = wcs_get_subscription( $id );
			$result = Digitalisimo\Subscriptions\Manual_Payment::record( $sub, array( 'subscription' => $id, 'amount' => sanitize_text_field( $_GET['amount'] ?? '100' ), 'date' => sanitize_text_field( $_GET['date'] ?? current_time( 'Y-m-d' ) ), 'reference' => sanitize_text_field( $_GET['reference'] ?? 'R-1' ), 'method' => 'transfer', 'periods' => absint( $_GET['periods'] ?? 1 ) ), 1 );
			return is_wp_error( $result ) ? array( 'error_code' => $result->get_error_code() ) : array( 'orders' => $result );
		case 'preview':
			$p = Digitalisimo\Subscriptions\Manual_Payment::preview( wcs_get_subscription( $id ), absint( $_GET['periods'] ?? 1 ) );
			return array( 'covers' => array_map( 'digi_subs_date', $p['covers'] ), 'next' => digi_subs_date( $p['next'] ) );
		case 'lock':
			global $wpdb;
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", 'digitalisimo_subscriptions_lock_' . $id, ( time() + 600 ) . ':otro-proceso' ) );
			return array( 'locked' => true );
		case 'unlock':
			delete_option( 'digitalisimo_subscriptions_lock_' . $id );
			return array( 'locked' => false );
		case 'mails':
			return json_decode( (string) @file_get_contents( DIGI_SUBS_DIR . '/mails.json' ), true ) ?: array();
		case 'counters':
			return get_option( 'digi_subs_counters', array() );
		case 'fake_original':
			// Un plugin falso con la cabecera del original (el ZIP real no puede ir a la CI) y su clase principal.
			wp_mkdir_p( WP_PLUGIN_DIR . '/woocommerce-subscriptions' );
			file_put_contents( WP_PLUGIN_DIR . '/woocommerce-subscriptions/woocommerce-subscriptions.php', "<?php\n/**\n * Plugin Name: WooCommerce Subscriptions\n * Version: 9.4.2\n * Woo: 27147:6115e6d7e297b623a169fdcf5728b224\n */\nif ( ! class_exists( 'WC_Subscriptions', false ) ) { class WC_Subscriptions { public static \$version = '9.4.2'; } }\nupdate_option( 'digi_subs_original_loaded', time(), false );\n" );
			if ( 'active' === ( $_GET['mode'] ?? '' ) ) {
				$active   = (array) get_option( 'active_plugins', array() );
				$active[] = 'woocommerce-subscriptions/woocommerce-subscriptions.php';
				update_option( 'active_plugins', array_values( array_unique( $active ) ) );
			}
			return array( 'installed' => true, 'active' => (array) get_option( 'active_plugins' ) );
		case 'coexistence':
			return array(
				'own_loaded'      => class_exists( 'WC_Subscriptions_Plugin', false ),
				'original_loaded' => (int) get_option( 'digi_subs_original_loaded', 0 ),
				'original_active' => in_array( 'woocommerce-subscriptions/woocommerce-subscriptions.php', (array) get_option( 'active_plugins', array() ), true ),
				'own_active'      => in_array( 'digitalisimo-store/digitalisimo-store.php', (array) get_option( 'active_plugins', array() ), true ) && in_array( 'subscriptions', (array) get_option( 'digitalisimo_store_modules', array() ), true ),
				'switched'        => get_option( 'digitalisimo_subscriptions_switched' ),
			);
		case 'unfake_original':
			delete_option( 'digi_subs_original_loaded' );
			return array( 'ok' => true );
	}
	return array( 'error' => 'paso desconocido' );
}
