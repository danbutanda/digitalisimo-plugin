<?php
/**
 * WordPress, WooCommerce, Action Scheduler y la API de suscripciones simulados para las pruebas unitarias de lo propio de
 * DIGITALÍSIMO Suscripciones, el módulo de Tienda (digitalisimo-store/modules/subscriptions/includes/digitalisimo/): ganchos de verdad (add_action/do_action llaman a sus funciones),
 * opciones, una tabla de opciones para el candado (INSERT IGNORE / UPDATE / DELETE condicionados), acciones programadas,
 * correos capturados y dobles de WC_Order y WC_Subscription con lo que usan esas clases. El código derivado del original
 * se prueba con WooCommerce real en tests/playground/subscriptions.sh.
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'WP_PLUGIN_DIR', sys_get_temp_dir() . '/digi-subs-plugins-' . getmypid() );
// La prueba que carga el archivo principal deja que él defina sus constantes.
if ( ! defined( 'DIGI_SUBS_NO_CONSTANTS' ) ) {
	define( 'DIGITALISIMO_SUBSCRIPTIONS_VERSION', '1.0.0' );
	define( 'DIGITALISIMO_SUBSCRIPTIONS_DIR', dirname( __DIR__, 2 ) . '/digitalisimo-store/modules/subscriptions/' );
	define( 'DIGITALISIMO_SUBSCRIPTIONS_FILE', WP_PLUGIN_DIR . '/digitalisimo-store/modules/subscriptions/module.php' );
}

$GLOBALS['t'] = array( 'hooks' => array(), 'options' => array(), 'site_options' => array(), 'actions' => array(), 'next_action' => 1, 'mails' => array(), 'now' => time(), 'caps' => array(), 'multisite' => false, 'network_admin' => false, 'user' => 1, 'transients' => array(), 'redirect' => null, 'died' => null, 'deactivated' => array(), 'next_post' => 100 );
function digi_now() { return $GLOBALS['t']['now']; }

/* ---------------------------------------------------------------- Ganchos */
function add_action( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['t']['hooks'][ $hook ][ $prio ][] = array( $cb, $args ); return true; }
function add_filter( $hook, $cb, $prio = 10, $args = 1 ) { return add_action( $hook, $cb, $prio, $args ); }
function remove_filter( $hook, $cb, $prio = 10 ) {
	foreach ( $GLOBALS['t']['hooks'][ $hook ][ $prio ] ?? array() as $i => $entry ) if ( $entry[0] == $cb ) unset( $GLOBALS['t']['hooks'][ $hook ][ $prio ][ $i ] ); // phpcs:ignore Universal.Operators.StrictComparisons
	return true;
}
function remove_action( $hook, $cb, $prio = 10 ) { return remove_filter( $hook, $cb, $prio ); }
function has_action( $hook, $cb = false ) { return ! empty( $GLOBALS['t']['hooks'][ $hook ] ); }
function digi_run_hook( $hook, $args, $filter ) {
	$list = $GLOBALS['t']['hooks'][ $hook ] ?? array();
	ksort( $list );
	foreach ( $list as $entries ) foreach ( $entries as $entry ) {
		$value = call_user_func_array( $entry[0], array_slice( $args, 0, max( 1, (int) $entry[1] ) ) );
		if ( $filter ) $args[0] = $value;
	}
	return $args[0] ?? null;
}
function apply_filters( $hook, ...$args ) { return digi_run_hook( $hook, $args, true ); }
function do_action( $hook, ...$args ) { $GLOBALS['t']['fired'][ $hook ][] = $args; digi_run_hook( $hook, $args, false ); }
function did_action( $hook ) { return count( $GLOBALS['t']['fired'][ $hook ] ?? array() ); }

/* ---------------------------------------------------------------- Opciones y utilidades */
function get_option( $key, $default = false ) {
	if ( array_key_exists( $key, $GLOBALS['t']['options'] ) ) return $GLOBALS['t']['options'][ $key ];
	return apply_filters( 'default_option_' . $key, $default, $key, true );
}
function update_option( $key, $value, $autoload = null ) { $GLOBALS['t']['options'][ $key ] = $value; return true; }
function add_option( $key, $value = '', $deprecated = '', $autoload = 'yes' ) { if ( array_key_exists( $key, $GLOBALS['t']['options'] ) ) return false; $GLOBALS['t']['options'][ $key ] = $value; return true; }
function delete_option( $key ) { unset( $GLOBALS['t']['options'][ $key ] ); return true; }
function get_site_option( $key, $default = false ) { return $GLOBALS['t']['site_options'][ $key ] ?? $default; }
function is_multisite() { return $GLOBALS['t']['multisite']; }
function is_network_admin() { return $GLOBALS['t']['network_admin']; }
function get_current_blog_id() { return 1; }
function get_current_user_id() { return $GLOBALS['t']['user']; }
function current_user_can( $cap ) { return ! empty( $GLOBALS['t']['caps'][ $cap ] ); }
function plugin_basename( $file ) { return ltrim( str_replace( WP_PLUGIN_DIR, '', $file ), '/' ); }
function __( $text ) { return $text; }
function esc_html__( $text ) { return $text; }
function _n( $one, $many, $n ) { return 1 === (int) $n ? $one : $many; }
function _x( $text ) { return $text; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function esc_sql( $s ) { return addslashes( (string) $s ); }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function admin_url( $p = '' ) { return 'https://tienda.test/wp-admin/' . $p; }
function network_admin_url( $p = '' ) { return 'https://tienda.test/wp-admin/network/' . $p; }
function add_query_arg( ...$a ) {
	if ( is_array( $a[0] ) ) { $args = $a[0]; $url = $a[1]; } else { $args = array( $a[0] => $a[1] ); $url = $a[2]; }
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
}
function wp_nonce_url( $url, $action ) { return $url . '&_wpnonce=' . md5( $action ); }
function check_admin_referer( $action, $field = '_wpnonce' ) { if ( ( $_REQUEST[ $field ] ?? '' ) !== md5( $action ) ) throw new RuntimeException( 'nonce' ); return true; }
function wp_safe_redirect( $url ) { $GLOBALS['t']['redirect'] = $url; throw new RuntimeException( 'redirect' ); }
function wp_die( $message = '' ) { $GLOBALS['t']['died'] = $message; throw new RuntimeException( 'die' ); }
function deactivate_plugins( $plugins, $silent = false, $network = null ) {
	$GLOBALS['t']['deactivated'][] = array( (array) $plugins, $network );
	if ( $network ) { foreach ( (array) $plugins as $p ) unset( $GLOBALS['t']['site_options']['active_sitewide_plugins'][ $p ] ); }
	else $GLOBALS['t']['options']['active_plugins'] = array_values( array_diff( (array) ( $GLOBALS['t']['options']['active_plugins'] ?? array() ), (array) $plugins ) );
}
function wp_generate_uuid4() { return bin2hex( random_bytes( 16 ) ); }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
class WP_Error { private $code; private $message; public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; } public function get_error_code() { return $this->code; } public function get_error_message() { return $this->message; } }
function date_i18n( $format, $time ) { return gmdate( 'Y-m-d', (int) $time ); }
function wc_date_format() { return 'Y-m-d'; }
function wp_mail( $to, $subject, $message ) { $GLOBALS['t']['mails'][] = compact( 'to', 'subject', 'message' ); return true; }
function get_bloginfo( $k = '' ) { return 'Tienda'; }
function wp_specialchars_decode( $s ) { return $s; }
function wc_get_logger() { return new class() { public function __call( $m, $a ) { return null; } }; }
function get_transient( $k ) { return $GLOBALS['t']['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['t']['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['t']['transients'][ $k ] ); return true; }
function current_time( $type = 'mysql', $gmt = false ) { return 'Y-m-d' === $type ? gmdate( 'Y-m-d', digi_now() ) : ( 'timestamp' === $type ? digi_now() : gmdate( 'Y-m-d H:i:s', digi_now() ) ); }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function wc_format_decimal( $v, $dp = 2 ) { return '' === trim( (string) $v ) ? '' : number_format( (float) str_replace( ',', '.', (string) $v ), (int) $dp, '.', '' ); }
function wc_get_price_decimals() { return 2; }
function wc_price( $v, $args = array() ) { return '$' . number_format( (float) $v, 2 ); }
function digi_check( $ok, $message ) { if ( ! $ok ) { $GLOBALS['t']['failures'][] = $message; fwrite( STDERR, "FALLA: $message\n" ); } }
function digi_done( $label ) { $f = $GLOBALS['t']['failures'] ?? array(); if ( $f ) { fwrite( STDERR, count( $f ) . " fallas en $label\n" ); exit( 1 ); } echo "$label: todo bien.\n"; exit( 0 ); }

/* ---------------------------------------------------------------- Base de datos (sólo lo que usa el candado) */
final class Digi_WPDB {
	public $options = 'wp_options';
	public $last_error = '';
	public $rows = array();
	public function prepare( $query, ...$args ) { return json_encode( array( $query, $args ) ); }
	public function query( $prepared ) {
		list( $sql, $a ) = json_decode( $prepared, true );
		if ( 0 === strpos( $sql, 'INSERT IGNORE' ) ) { if ( isset( $this->rows[ $a[0] ] ) ) return 0; $this->rows[ $a[0] ] = $a[1]; return 1; }
		if ( 0 === strpos( $sql, 'UPDATE' ) ) { if ( ( $this->rows[ $a[1] ] ?? null ) !== $a[2] ) return 0; $this->rows[ $a[1] ] = $a[0]; return 1; }
		if ( 0 === strpos( $sql, 'DELETE' ) ) { if ( ( $this->rows[ $a[0] ] ?? null ) !== $a[1] ) return 0; unset( $this->rows[ $a[0] ] ); return 1; }
		return false;
	}
	/** @var array<string, mixed> Respuestas a consultas directas: fragmento de SQL → valor. */
	public $answers = array();
	public $prefix  = 'wp_';
	public $posts   = 'wp_posts';
	public $postmeta = 'wp_postmeta';
	/** Columnas: los IDs de suscripciones activas o por cancelar después de uno (paginación por ID), o una respuesta fija. */
	public function get_col( $prepared ) {
		$decoded = json_decode( (string) $prepared, true );
		if ( is_array( $decoded ) && false !== strpos( (string) $decoded[0], 'shop_subscription' ) ) {
			list( $after, $limit ) = $decoded[1];
			$ids = array();
			foreach ( $GLOBALS['t']['orders'] as $id => $o ) if ( $o instanceof WC_Subscription && in_array( $o->status, array( 'active', 'pending-cancel' ), true ) && $id > $after ) $ids[] = $id;
			sort( $ids );
			return array_slice( $ids, 0, (int) $limit );
		}
		foreach ( $this->answers as $fragment => $value ) if ( false !== strpos( (string) $prepared, $fragment ) ) return (array) $value;
		return array();
	}
	public $writes = array();
	public function insert( $table, $data ) { $this->writes[] = array( 'insert', $table, $data ); return 1; }
	public function delete( $table, $where ) { $this->writes[] = array( 'delete', $table, $where ); return 1; }
	public $log = array();
	public function get_var( $prepared ) {
		$this->log[] = (string) $prepared;
		$decoded = json_decode( (string) $prepared, true );
		if ( is_array( $decoded ) ) return $this->rows[ $decoded[1][0] ] ?? null;
		foreach ( $this->answers as $fragment => $value ) if ( false !== strpos( (string) $prepared, $fragment ) ) return $value;
		return null;
	}
}
$GLOBALS['wpdb'] = new Digi_WPDB();

/* ---------------------------------------------------------------- Action Scheduler */
final class Digi_Action { public $args; public $hook; public $at; public function __construct( $hook, $args, $at ) { $this->hook = $hook; $this->args = $args; $this->at = $at; } public function get_args() { return $this->args; } public function get_schedule() { $at = $this->at; return new class( $at ) { private $at; public function __construct( $at ) { $this->at = $at; } public function get_date() { return new DateTime( '@' . (int) $this->at ); } }; } }
function as_schedule_single_action( $at, $hook, $args = array(), $group = '' ) { $id = $GLOBALS['t']['next_action']++; $GLOBALS['t']['actions'][ $id ] = array( 'hook' => $hook, 'args' => $args, 'at' => $at, 'group' => $group ); return $id; }
function as_has_scheduled_action( $hook, $args = null, $group = '' ) { foreach ( $GLOBALS['t']['actions'] as $a ) if ( $a['hook'] === $hook && ( null === $args || $a['args'] == $args ) ) return true; return false; } // phpcs:ignore Universal.Operators.StrictComparisons
function as_unschedule_all_actions( $hook, $args = null, $group = '' ) { foreach ( $GLOBALS['t']['actions'] as $id => $a ) if ( $a['hook'] === $hook && ( null === $args || $a['args'] == $args ) ) unset( $GLOBALS['t']['actions'][ $id ] ); } // phpcs:ignore Universal.Operators.StrictComparisons
function as_get_scheduled_actions( $query = array(), $return = 'objects' ) {
	$out = array();
	foreach ( $GLOBALS['t']['actions'] as $id => $a ) {
		if ( isset( $query['hook'] ) && $a['hook'] !== $query['hook'] ) continue;
		if ( isset( $query['group'] ) && $a['group'] !== $query['group'] ) continue;
		if ( isset( $query['status'] ) && $query['status'] !== ( $a['status'] ?? 'pending' ) ) continue;
		$out[ $id ] = 'ids' === $return ? $id : new Digi_Action( $a['hook'], $a['args'], $a['at'] );
	}
	return 'ids' === $return ? array_values( $out ) : $out;
}
function digi_actions( $hook, $id = null ) { $out = array(); foreach ( $GLOBALS['t']['actions'] as $a ) if ( $a['hook'] === $hook && ( null === $id || (int) ( $a['args'][0] ?? 0 ) === (int) $id ) ) $out[] = $a; return $out; }

/* ---------------------------------------------------------------- Pedidos y suscripciones */
class WC_Order {
	public $id; public $status = 'pending'; public $meta = array(); public $total = 100.0; public $notes = array(); public $method = ''; public $method_title = ''; public $paid = null; public $subscription_id = 0;
	public function __construct( $id = 0 ) { $this->id = $id; }
	public function get_id() { return $this->id; }
	public function get_order_number() { return (string) $this->id; }
	public function get_meta( $k, $single = true ) { return $this->meta[ $k ] ?? ''; }
	public function update_meta_data( $k, $v ) { $this->meta[ $k ] = $v; }
	public function delete_meta_data( $k ) { unset( $this->meta[ $k ] ); }
	public function save() { return $this->id; }
	public function get_total() { return $this->total; }
	public function get_currency() { return 'MXN'; }
	public function get_status() { return $this->status; }
	public function has_status( $s ) { return in_array( $this->status, (array) $s, true ); }
	// Como WC_Order::needs_payment() de WooCommerce 11.2.1: sólo pendiente o fallido (un on-hold de OXXO o transferencia no).
	public function needs_payment() { return in_array( $this->status, apply_filters( 'woocommerce_valid_order_statuses_for_payment', array( 'pending', 'failed' ), $this ), true ) && $this->total > 0; }
	public function add_order_note( $note, $customer = 0, $by_user = false ) { $this->notes[] = $note; }
	public function set_payment_method( $m ) { $this->method = $m; }
	public function set_payment_method_title( $t ) { $this->method_title = $t; }
	public function get_payment_method() { return $this->method; }
	public function set_date_paid( $t ) { $this->paid = $t; }
	public function update_status( $new, $note = '' ) { $old = $this->status; $this->status = $new; if ( $old !== $new ) do_action( 'woocommerce_order_status_changed', $this->id, $old, $new, $this ); return true; }
	// Como WC_Order::payment_complete(): acepta pendiente, on-hold, fallido y cancelado (woocommerce_valid_order_statuses_for_payment_complete).
	public function payment_complete( $transaction = '' ) { if ( ! in_array( $this->status, array( 'pending', 'on-hold', 'failed', 'cancelled' ), true ) ) return false; $this->paid = digi_now(); return $this->update_status( 'processing' ); }
}
class WC_Subscription extends WC_Order {
	public $dates = array(); public $manual = true; public $period = 'month'; public $interval = 1; public $orders = array(); public $completed_for = array();
	public function __construct( $id = 0 ) { parent::__construct( $id ); $this->status = 'active'; }
	public function is_manual() { return $this->manual; }
	public function get_time( $type ) { return (int) ( $this->dates[ $type ] ?? 0 ); }
	public function get_billing_interval() { return $this->interval; }
	public function get_billing_period() { return $this->period; }
	public function get_related_orders( $return = 'all', $type = 'renewal' ) { $out = array(); foreach ( $this->orders as $oid ) $out[ $oid ] = $GLOBALS['t']['orders'][ $oid ]; return $out; }
	public function update_dates( $dates ) { foreach ( $dates as $k => $v ) { $this->dates[ $k ] = is_numeric( $v ) ? (int) $v : strtotime( $v . ' UTC' ); do_action( 'woocommerce_subscription_date_updated', $this, $k ); } }
	public function delete_date( $k ) { unset( $this->dates[ $k ] ); }
	public function update_status( $new, $note = '' ) { $this->status = $new; if ( $note ) $this->notes[] = $note; return true; }
	public function payment_complete_for_order( $order ) {
		// Como WC_Subscription: reactiva (y, si el próximo pago ya pasó, lo recalcula con el filtro del original) y avisa.
		if ( 'active' !== $this->status ) {
			if ( $this->get_time( 'next_payment' ) < digi_now() + 2 * HOUR_IN_SECONDS ) {
				$from = apply_filters( 'wcs_calculate_next_payment_from_last_payment', true, $this ) ? digi_now() : $this->get_time( 'next_payment' );
				$next = wcs_add_time( $this->interval, $this->period, $from );
				while ( $next < digi_now() + 2 * HOUR_IN_SECONDS ) $next = wcs_add_time( $this->interval, $this->period, $next );
				$this->update_dates( array( 'next_payment' => $next ) );
			}
			$this->status = 'active';
		}
		$this->completed_for[] = $order->get_id();
		do_action( 'woocommerce_subscription_renewal_payment_complete', $this, $order );
	}
	public function get_edit_order_url() { return admin_url( 'post.php?post=' . $this->id . '&action=edit' ); }
	public function set_requires_manual_renewal( $manual ) { $this->manual = (bool) $manual; }
}
$GLOBALS['t']['orders'] = array();
function wc_get_order( $id ) { return $GLOBALS['t']['orders'][ (int) $id ] ?? false; }
function wcs_get_subscription( $id ) { $o = $GLOBALS['t']['orders'][ (int) $id ] ?? false; return $o instanceof WC_Subscription ? $o : false; }
function wcs_get_subscriptions( $args = array() ) { $out = array(); foreach ( $GLOBALS['t']['orders'] as $id => $o ) if ( $o instanceof WC_Subscription && ( empty( $args['subscription_status'] ) || in_array( $o->status, (array) $args['subscription_status'], true ) ) ) $out[ $id ] = $o; return array_slice( $out, (int) ( $args['offset'] ?? 0 ), $args['subscriptions_per_page'] ?? null, true ); }
function wcs_create_renewal_order( $sub ) {
	if ( ! empty( $GLOBALS['t']['fail_create'] ) ) return new WP_Error( 'x', 'no' );
	$id    = $GLOBALS['t']['next_post']++;
	$order = new WC_Order( $id );
	$order->total = $sub->total;
	$order->subscription_id = $sub->get_id();
	$GLOBALS['t']['orders'][ $id ] = $order;
	$sub->orders[] = $id;
	$GLOBALS['t']['created'][] = $id;
	return $order;
}
function wcs_add_time( $n, $period, $from, $tz = '' ) { $d = new DateTime( '@' . (int) $from ); $d->modify( '+' . (int) $n . ' ' . $period ); return $d->getTimestamp(); }
function digi_subscription( $args = array() ) {
	$id  = $GLOBALS['t']['next_post']++;
	$sub = new WC_Subscription( $id );
	foreach ( $args as $k => $v ) $sub->$k = $v;
	if ( ! isset( $args['dates'] ) ) $sub->dates = array( 'next_payment' => digi_now() + 3 * DAY_IN_SECONDS );
	$GLOBALS['t']['orders'][ $id ] = $sub;
	return $sub;
}
function WC() { return new class() { public function mailer() { return new class() { public function get_emails() { return array( 'WCS_Email_Customer_Renewal_Invoice' => new class() { public function trigger( $id, $order = null ) { $GLOBALS['t']['invoices'][] = $id; } } ); } }; } }; }
