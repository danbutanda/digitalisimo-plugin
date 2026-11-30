<?php
/**
 * Sonda del ensayo de la renovación automática con Mercado Pago de DIGITALÍSIMO Hosting (mu-plugin que copia setup.php),
 * con WooCommerce real. Webuzo, Namecheap, Banxico y Frankfurter los simula la parte común (la misma de hosting-provision)
 * y Mercado Pago (api.mercadopago.com) su propio simulador, con su estado en la opción `digi_mp_fake`. Nada sale del sitio.
 * `?digi_hp=<paso>&token=<token>`: store, buy, run, mp (enciende la renovación automática), action (Mi cuenta por la REST
 * interna, como cliente), ap (una cuota en el simulador), state, account (Mi cuenta → Mis servicios), settings (la
 * pantalla de ajustes), webhookurl.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
const DIGI_HP_DIR = '/digi-probe';
// Doble del plugin oficial «Mercado Pago payments for WooCommerce»: cargado, define MP_PLUGIN_FILE (como su 8.x); sus
// credenciales y su modo van en sus opciones de siempre (paso `official`).
if ( get_option( 'digi_hp_official' ) && ! defined( 'MP_PLUGIN_FILE' ) ) define( 'MP_PLUGIN_FILE', DIGI_HP_DIR . '/woocommerce-mercadopago.php' );

register_shutdown_function( static function () {
	$e = error_get_last();
	if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) file_put_contents( DIGI_HP_DIR . '/fatal.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . ' ' . $e['message'] . ' en ' . $e['file'] . ':' . $e['line'] . "\n", FILE_APPEND );
} );
set_error_handler( static function ( $severity, $message, $file ) {
	if ( false !== strpos( (string) $file, 'digitalisimo-hosting/' ) ) file_put_contents( DIGI_HP_DIR . '/php-errors.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . " · PHP $severity: $message en $file\n", FILE_APPEND );
	return false;
} );

function digi_hp_fake() {
	$f = get_option( 'digi_hp_fake' );
	if ( ! is_array( $f ) ) $f = array( 'users' => array( 'otro' => array( 'user' => 'otro', 'domain' => 'otro-cliente.com', 'status' => '' ) ), 'domains' => array(), 'balance' => 80.0, 'price' => array( 'com' => array( 11.28, 15.98, 0.18 ), 'mx' => array( 23.98, 58.98, 0 ) ), 'webuzo' => 'ok', 'calls' => array(), 'bad_keys' => 0 );
	return $f;
}
function digi_hp_save( $f ) { update_option( 'digi_hp_fake', $f, false ); }
function digi_hp_json( $data, $code = 200 ) { return array( 'response' => array( 'code' => $code, 'message' => 'OK' ), 'body' => wp_json_encode( $data ), 'headers' => array(), 'cookies' => array(), 'filename' => null ); }
function digi_hp_xml( $inner, $ok = true ) { return array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'headers' => array(), 'cookies' => array(), 'filename' => null, 'body' => '<?xml version="1.0" encoding="utf-8"?><ApiResponse Status="' . ( $ok ? 'OK' : 'ERROR' ) . '" xmlns="http://api.namecheap.com/xml.response">' . ( $ok ? '<Errors /><CommandResponse>' . $inner . '</CommandResponse>' : '<Errors>' . $inner . '</Errors>' ) . '</ApiResponse>' ); }

add_filter( 'pre_http_request', static function ( $pre, $args, $url ) {
	if ( false !== $pre ) return $pre; // Mercado Pago lo contesta su propio simulador (abajo, prioridad 5)
	$host = wp_parse_url( (string) $url, PHP_URL_HOST );
	$home = wp_parse_url( home_url(), PHP_URL_HOST );
	if ( ! $host || $host === $home || in_array( $host, array( '127.0.0.1', 'localhost' ), true ) ) return $pre;
	$body = (array) ( $args['body'] ?? array() );
	$f = digi_hp_fake();
	$secrets = json_decode( (string) @file_get_contents( DIGI_HP_DIR . '/secrets.json' ), true ) ?: array();
	if ( 'webuzo.test' === $host ) {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
		$act = (string) ( $q['act'] ?? '' );
		$fields = $body; unset( $fields['apikey'], $fields['user_passwd'], $fields['cnf_user_passwd'] );
		$f['calls'][] = array( 'api' => 'webuzo', 'act' => $act, 'fields' => $fields, 'key_in_url' => false !== strpos( $url, (string) ( $body['apikey'] ?? '§' ) ) );
		if ( 'auth' === $f['webuzo'] || ( $body['apikey'] ?? '' ) !== ( $secrets['webuzo'] ?? '' ) ) { $f['bad_keys']++; digi_hp_save( $f ); return digi_hp_json( array( 'error' => array( 'Incorrect Username or Password. 1 attempt(s) left' ) ) ); }
		// Como el Webuzo real (prueba autorizada del 2026-11-24): con skip=1 contesta éxito sin cambiar nada.
		if ( 'users' === $act && isset( $body['suspend'] ) ) { if ( empty( $body['skip'] ) ) $f['users'][ $body['suspend'] ]['status'] = 'suspended'; digi_hp_save( $f ); return digi_hp_json( array( 'done' => array( 'msg' => 'Usuario suspendido con éxito' ), 'users' => $f['users'], 'num_res' => count( $f['users'] ), 'reslen' => 50, 'cur_page' => 0 ) ); }
		if ( 'users' === $act && isset( $body['unsuspend'] ) ) { if ( empty( $body['skip'] ) ) $f['users'][ $body['unsuspend'] ]['status'] = ''; digi_hp_save( $f ); return digi_hp_json( array( 'done' => array( 'msg' => 'Usuario reactivado con éxito' ), 'users' => $f['users'], 'num_res' => count( $f['users'] ), 'reslen' => 50, 'cur_page' => 0 ) ); }
		if ( 'users' === $act ) { digi_hp_save( $f ); return digi_hp_json( array( 'users' => $f['users'] ) ); }
		if ( 'add_user' === $act ) {
			if ( isset( $f['users'][ $body['user'] ] ) ) { digi_hp_save( $f ); return digi_hp_json( array( 'error' => array( 'The username already exists' ) ) ); }
			$f['users'][ $body['user'] ] = array( 'user' => $body['user'], 'domain' => $body['domain'], 'email' => $body['email'], 'plan' => $body['plan'], 'status' => '', 'pass_sha' => hash( 'sha256', (string) $body['user_passwd'] ), 'pass_ok' => $body['user_passwd'] === $body['cnf_user_passwd'] && strlen( $body['user_passwd'] ) >= 12 );
			// La contraseña real sólo para comprobar el correo; el arnés la borra al terminar.
			file_put_contents( DIGI_HP_DIR . '/passwords.json', wp_json_encode( array( $body['user'] => $body['user_passwd'] ) + ( json_decode( (string) @file_get_contents( DIGI_HP_DIR . '/passwords.json' ), true ) ?: array() ) ) );
			digi_hp_save( $f );
			return digi_hp_json( array( 'done' => array( 'msg' => 'The User has been saved successfully' ) ) );
		}
		digi_hp_save( $f );
		return digi_hp_json( array( 'error' => array( 'Unknown act' ) ) );
	}
	if ( 'api.namecheap.com' === $host || 'api.sandbox.namecheap.com' === $host ) {
		$cmd = (string) ( $body['Command'] ?? '' );
		$fields = $body; unset( $fields['ApiKey'] );
		$f['calls'][] = array( 'api' => 'namecheap', 'cmd' => $cmd, 'fields' => $fields, 'key_ok' => ( $body['ApiKey'] ?? '' ) === ( $secrets['namecheap'] ?? '' ) );
		$tld = function ( $d ) { return substr( $d, strpos( $d, '.' ) + 1 ); };
		$cost = function ( $t, $action ) use ( $f ) { $p = $f['price'][ $t ] ?? array( 9.99, 9.99, 0 ); return ( 'RENEW' === $action ? $p[1] : $p[0] ) + $p[2]; };
		$res = digi_hp_xml( '<Error Number="1010000">Unknown command</Error>', false );
		switch ( $cmd ) {
			case 'namecheap.users.getBalances': $res = digi_hp_xml( '<UserGetBalancesResult Currency="USD" AvailableBalance="' . number_format( $f['balance'], 2, '.', '' ) . '" />' ); break;
			case 'namecheap.users.getPricing':
				$p = $f['price'][ $body['ProductName'] ] ?? array( 9.99, 9.99, 0 ); $your = 'RENEW' === $body['ActionName'] ? $p[1] : $p[0];
				$res = digi_hp_xml( '<UserGetPricingResult><ProductType Name="domains"><ProductCategory Name="' . strtolower( $body['ActionName'] ) . '"><Product Name="' . esc_attr( $body['ProductName'] ) . '"><Price Duration="1" DurationType="YEAR" Price="' . ( $your + 3 ) . '" PricingType="MULTIPLE" AdditionalCost="' . $p[2] . '" YourPrice="' . $your . '" YourPriceType="MULTIPLE" YourAdditonalCost="' . $p[2] . '" Currency="USD" /></Product></ProductCategory></ProductType></UserGetPricingResult>' );
				break;
			case 'namecheap.domains.getInfo':
				$d = $body['DomainName'];
				$res = isset( $f['domains'][ $d ] ) ? digi_hp_xml( '<DomainGetInfoResult Status="Ok" DomainName="' . esc_attr( $d ) . '"><DomainDetails><CreatedDate>' . gmdate( 'm/d/Y', $f['created'][ $d ] ?? 0 ) . '</CreatedDate><ExpiredDate>' . gmdate( 'm/d/Y', $f['domains'][ $d ] ) . '</ExpiredDate></DomainDetails></DomainGetInfoResult>' ) : digi_hp_xml( '<Error Number="2019166">Domain not found</Error>', false );
				break;
			case 'namecheap.domains.check':
				$d = $body['DomainList'];
				$res = digi_hp_xml( '<DomainCheckResult Domain="' . esc_attr( $d ) . '" Available="' . ( isset( $f['domains'][ $d ] ) ? 'false' : 'true' ) . '" IsPremiumName="false" />' );
				break;
			case 'namecheap.domains.create':
				$d = $body['DomainName']; $c = $cost( $tld( $d ), 'REGISTER' );
				if ( $f['balance'] < $c ) { $res = digi_hp_xml( '<Error Number="2528166">Insufficient funds</Error>', false ); break; }
				$f['balance'] -= $c; $f['domains'][ $d ] = strtotime( '+1 year' ); $f['created'][ $d ] = time();
				$res = digi_hp_xml( '<DomainCreateResult Domain="' . esc_attr( $d ) . '" Registered="true" ChargedAmount="' . number_format( $c, 2, '.', '' ) . '" DomainID="' . ( 7000 + count( $f['domains'] ) ) . '" OrderID="1" TransactionID="1" WhoisguardEnable="false" NonRealTimeDomain="false" />' );
				break;
			case 'namecheap.domains.dns.setCustom':
				$f['dns'][ $body['SLD'] . '.' . $body['TLD'] ] = $body['Nameservers'];
				$res = digi_hp_xml( '<DomainDNSSetCustomResult Domain="' . esc_attr( $body['SLD'] . '.' . $body['TLD'] ) . '" Updated="true" />' );
				break;
			case 'namecheap.domains.renew':
				$d = $body['DomainName']; $c = $cost( $tld( $d ), 'RENEW' );
				$f['balance'] -= $c; $f['domains'][ $d ] = strtotime( '+1 year', $f['domains'][ $d ] );
				$res = digi_hp_xml( '<DomainRenewResult DomainName="' . esc_attr( $d ) . '" DomainID="1" Renew="true" OrderID="2" TransactionID="2" ChargedAmount="' . number_format( $c, 2, '.', '' ) . '" />' );
				break;
		}
		digi_hp_save( $f );
		return $res;
	}
	if ( 'www.banxico.org.mx' === $host ) {
		$f['calls'][] = array( 'api' => 'banxico', 'token_ok' => ( $args['headers']['Bmx-Token'] ?? '' ) === ( $secrets['banxico'] ?? '' ) );
		digi_hp_save( $f );
		if ( ! empty( $f['banxico_down'] ) ) return new WP_Error( 'http_request_failed', 'cURL error 28' );
		return digi_hp_json( array( 'bmx' => array( 'series' => array( array( 'idSerie' => 'SF43718', 'titulo' => 'FIX', 'datos' => array( array( 'fecha' => '21/11/2026', 'dato' => '18.5000' ) ) ) ) ) ) );
	}
	if ( 'api.frankfurter.dev' === $host ) {
		$f['calls'][] = array( 'api' => 'frankfurter' ); digi_hp_save( $f );
		return digi_hp_json( array( 'date' => '2026-11-21', 'base' => 'USD', 'quote' => 'MXN', 'rate' => 18.6 ) );
	}
	return new WP_Error( 'digi_hp_offline', 'Sin red en el ensayo.' );
}, 10, 3 );

// La cola de Action Scheduler sólo corre con el paso «run» de la sonda: sin el corredor asíncrono (petición de vuelta
// al cerrar) ni WP-Cron, que la procesarían a destiempo y harían el ensayo no determinista.
add_filter( 'action_scheduler_allow_async_request_runner', '__return_false' );
// webuzo.test no existe: el DNS falso de php-wasm le daría una IP privada; aquí «resuelve» a una pública de ejemplo
// (nada sale del sitio: pre_http_request contesta antes del transporte).
add_filter( 'digitalisimo_hosting_webuzo_host_ips', static function ( $ips, $host ) { return '.test' === substr( $host, -5 ) ? array( '93.184.216.34' ) : $ips; }, 10, 2 );
add_action( 'wp_loaded', static function () { if ( class_exists( 'ActionScheduler' ) ) remove_action( 'action_scheduler_run_queue', array( ActionScheduler::runner(), 'run' ) ); } );
add_filter( 'pre_wp_mail', static function ( $null, $atts ) {
	$mails = json_decode( (string) @file_get_contents( DIGI_HP_DIR . '/mails.json' ), true ) ?: array();
	$mails[] = array( 'to' => is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : (string) $atts['to'], 'subject' => (string) $atts['subject'], 'body' => (string) $atts['message'] );
	file_put_contents( DIGI_HP_DIR . '/mails.json', wp_json_encode( $mails ) );
	return true;
}, 10, 2 );


// ── Mercado Pago simulado ──────────────────────────────────────────────────────────────────────────────────────
function digi_mp() { $m = get_option( 'digi_mp_fake' ); return is_array( $m ) ? $m : array( 'token' => '', 'pre' => array(), 'ap' => array(), 'pay' => array(), 'tokens' => array(), 'calls' => array(), 'refunds' => array(), 'n' => 0, 'used' => array() ); }
function digi_mp_save( $m ) { update_option( 'digi_mp_fake', $m, false ); }
function digi_mp_iso( $ts ) { return gmdate( 'Y-m-d\TH:i:s.000\Z', (int) $ts ); }
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) {
	if ( false !== $pre || 0 !== strpos( (string) $url, 'https://api.mercadopago.com/' ) ) return $pre;
	$m = digi_mp();
	$path = substr( $url, strlen( 'https://api.mercadopago.com' ) );
	$p = (string) wp_parse_url( $path, PHP_URL_PATH );
	parse_str( (string) wp_parse_url( $path, PHP_URL_QUERY ), $q );
	$method = strtoupper( $args['method'] ?? 'GET' );
	$body = isset( $args['body'] ) ? json_decode( (string) $args['body'], true ) : null;
	$auth_ok = 'Bearer ' . $m['token'] === (string) ( $args['headers']['Authorization'] ?? '' );
	$m['calls'][] = array( 'method' => $method, 'path' => $path, 'body' => $body, 'idem' => (string) ( $args['headers']['X-Idempotency-Key'] ?? '' ), 'auth_ok' => $auth_ok, 'in_url' => '' !== $m['token'] && false !== strpos( $url, $m['token'] ) );
	$res = static function ( $data, $code = 200 ) { return array( 'response' => array( 'code' => $code, 'message' => 'OK' ), 'body' => wp_json_encode( $data ), 'headers' => array(), 'cookies' => array(), 'filename' => null ); };
	$out = $res( array( 'message' => 'unknown route' ), 404 );
	if ( $auth_ok && 'GET' === $method && '/users/me' === $p ) $out = $res( array( 'id' => 999 ) );
	elseif ( ! $auth_ok ) $out = $res( array( 'message' => 'invalid access token', 'status' => 401 ), 401 );
	elseif ( 'POST' === $method && '/preapproval' === $p ) {
		$tok = (string) ( $body['card_token_id'] ?? '' );
		if ( ! isset( $m['tokens'][ $tok ] ) || isset( $m['used'][ $tok ] ) ) $out = $res( array( 'message' => 'Invalid card token', 'status' => 400 ), 400 );
		else {
			$m['used'][ $tok ] = true;
			$id = '2c938084' . substr( md5( 'pre' . ( ++$m['n'] ) ), 0, 24 );
			$m['pre'][ $id ] = array( 'id' => $id, 'collector_id' => 999, 'status' => 'authorized', 'reason' => $body['reason'], 'external_reference' => $body['external_reference'], 'payer_email' => $body['payer_email'], 'auto_recurring' => $body['auto_recurring'], 'next_payment_date' => $body['auto_recurring']['start_date'], 'payment_method_id' => 'visa', 'summarized' => array( 'semaphore' => 'green' ) );
			$out = $res( $m['pre'][ $id ], 201 );
		}
	} elseif ( 'GET' === $method && '/preapproval/search' === $p ) {
		$out = $res( array( 'results' => array_values( array_filter( $m['pre'], static function ( $x ) use ( $q ) { return $x['external_reference'] === ( $q['external_reference'] ?? '§' ); } ) ) ) );
	} elseif ( preg_match( '#^/preapproval/(\w+)$#', $p, $mm ) && isset( $m['pre'][ $mm[1] ] ) ) {
		if ( 'PUT' === $method ) { foreach ( array( 'status' ) as $k ) if ( isset( $body[ $k ] ) ) $m['pre'][ $mm[1] ][ $k ] = $body[ $k ]; if ( isset( $body['auto_recurring']['start_date'] ) ) $m['pre'][ $mm[1] ]['next_payment_date'] = $body['auto_recurring']['start_date']; if ( isset( $body['auto_recurring']['transaction_amount'] ) ) $m['pre'][ $mm[1] ]['auto_recurring']['transaction_amount'] = $body['auto_recurring']['transaction_amount']; }
		$out = $res( $m['pre'][ $mm[1] ] );
	} elseif ( 'GET' === $method && '/authorized_payments/search' === $p ) {
		$out = $res( array( 'results' => array_values( array_filter( $m['ap'], static function ( $a ) use ( $q ) { return $a['preapproval_id'] === ( $q['preapproval_id'] ?? '' ); } ) ) ) );
	} elseif ( 'GET' === $method && preg_match( '#^/authorized_payments/(\d+)$#', $p, $mm ) && isset( $m['ap'][ $mm[1] ] ) ) $out = $res( $m['ap'][ $mm[1] ] );
	elseif ( 'GET' === $method && preg_match( '#^/v1/payments/(\d+)$#', $p, $mm ) && isset( $m['pay'][ $mm[1] ] ) ) $out = $res( $m['pay'][ $mm[1] ] );
	elseif ( 'POST' === $method && preg_match( '#^/v1/payments/(\d+)/refunds$#', $p, $mm ) ) { $m['refunds'][] = $mm[1]; $out = $res( array( 'id' => 1, 'status' => 'approved' ), 201 ); }
	elseif ( 'GET' === $method && preg_match( '#^/v1/card_tokens/(\w+)$#', $p, $mm ) && isset( $m['tokens'][ $mm[1] ] ) ) $out = $res( $m['tokens'][ $mm[1] ] );
	digi_mp_save( $m );
	return $out;
}, 5, 3 );

add_action( 'init', static function () {
	if ( empty( $_GET['digi_hp'] ) ) return;
	$token = trim( (string) @file_get_contents( DIGI_HP_DIR . '/token.txt' ) );
	if ( '' === $token || ! hash_equals( $token, (string) ( $_GET['token'] ?? '' ) ) ) { status_header( 403 ); exit; }
	$step = sanitize_key( $_GET['digi_hp'] );
	$id = absint( $_GET['id'] ?? 0 );
	$P = 'Digitalisimo_Hosting_Provisioning'; $S = 'Digitalisimo_Hosting_Subscriptions';
	$out = array( 'step' => $step );
	switch ( $step ) {
		case 'store':
			update_option( 'woocommerce_currency', 'MXN' );
			update_option( 'woocommerce_default_country', 'MX:JA' );
			update_option( 'woocommerce_calc_taxes', 'yes' ); // IVA 16 % a México, precios sin IVA (como digitalisimo.lat)
			update_option( 'woocommerce_prices_include_tax', 'no' );
			update_option( 'woocommerce_tax_based_on', 'billing' );
			update_option( 'woocommerce_cheque_settings', array( 'enabled' => 'yes', 'title' => 'Cheque', 'description' => '', 'instructions' => '' ) );
			update_option( 'admin_email', 'admin@tienda.test' );
			WC_Tax::_insert_tax_rate( array( 'tax_rate_country' => 'MX', 'tax_rate_state' => '', 'tax_rate' => '16.0000', 'tax_rate_name' => 'IVA', 'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 1, 'tax_rate_order' => 1, 'tax_rate_class' => '' ) );
			$make = static function ( $name, $price, array $meta ) {
				$p = new WC_Product_Simple();
				$p->set_name( $name ); $p->set_status( 'publish' ); $p->set_virtual( true ); $p->set_regular_price( (string) $price ); $p->set_tax_status( 'taxable' );
				$id = $p->save();
				foreach ( $meta as $k => $v ) update_post_meta( $id, $k, $v );
				return $id;
			};
			$ids = array(
				'plan' => $make( 'Web Hosting Starter anual', 1500, array( '_digitalisimo_hosting_type' => 'hosting', '_digitalisimo_webuzo_plan' => 'digitalisimo_starter', '_digitalisimo_hosting_period' => 12 ) ),
				'com' => $make( 'Dominio .com', 300, array( '_digitalisimo_hosting_type' => 'domain', '_digitalisimo_tld' => '.com', '_digitalisimo_domain_kind' => 'register', '_digitalisimo_precio_renovacion' => '509' ) ),
			);
			update_option( 'digitalisimo_hosting_products_migrated', array( 'settings' => 1, 'products' => 1 ) );
			update_option( 'digitalisimo_hosting_options', array(
				'enabled' => 1, 'provision_enabled' => 1, 'provision_since' => time() - 60, 'inherit_network' => 0, 'own_domain_auto' => 1,
				'api_user' => 'nc-ensayo', 'username' => 'nc-ensayo', 'api_key' => 'NC-' . wp_generate_password( 24, false ), 'client_ip' => '203.0.113.5',
				'webuzo_url' => 'https://webuzo.test:2005', 'webuzo_api_user' => 'root', 'webuzo_api_key' => 'WZ-' . wp_generate_password( 24, false ),
				'nameservers' => 'ns1.digitalisimo.website, ns2.digitalisimo.website', 'grace_days' => 7,
			), false );
			if ( class_exists( 'Digitalisimo_Hosting_Products' ) ) Digitalisimo_Hosting_Products::flush();
			$users = array();
			foreach ( array( 'ana' => 'ana@cliente.test', 'beto' => 'beto@cliente.test' ) as $login => $email ) { $u = get_user_by( 'login', $login ); $users[ $login ] = $u ? $u->ID : wp_insert_user( array( 'user_login' => $login, 'user_email' => $email, 'user_pass' => wp_generate_password( 24 ), 'role' => 'customer' ) ); }
			$o = get_option( 'digitalisimo_hosting_options' );
			$m = digi_mp(); $m['token'] = 'TEST-' . wp_generate_password( 40, false ); digi_mp_save( $m );
			$secret = wp_generate_password( 40, false );
			file_put_contents( DIGI_HP_DIR . '/secrets.json', wp_json_encode( array( 'webuzo' => $o['webuzo_api_key'], 'namecheap' => $o['api_key'], 'mp_token' => $m['token'], 'mp_secret' => $secret ) ) );
			$out += array( 'products' => $ids, 'users' => $users, 'woocommerce' => WC()->version );
			break;
		case 'buy':
			// Lo que deja el checkout: el plan y el dominio (con su dato «Dominio»), la dirección y la cliente; pagado con cheque.
			$o = wc_create_order( array( 'customer_id' => absint( $_GET['customer'] ?? 0 ) ) );
			$o->add_product( wc_get_product( absint( $_GET['plan'] ) ), 1 );
			$item_id = $o->add_product( wc_get_product( absint( $_GET['com'] ) ), 1 );
			wc_add_order_item_meta( $item_id, 'Dominio', sanitize_text_field( $_GET['domain'] ?? '' ) );
			$o->set_address( array( 'first_name' => 'Ana', 'last_name' => 'López', 'company' => '', 'address_1' => 'Av. Juárez 100', 'address_2' => '', 'city' => 'Guadalajara', 'state' => 'JA', 'postcode' => '44100', 'country' => 'MX', 'email' => 'ana@cliente.test', 'phone' => '33 1234 5678' ), 'billing' );
			$o->set_payment_method( 'cheque' ); $o->calculate_totals(); $o->save();
			$o->update_status( 'completed', 'Pago con cheque confirmado (ensayo).' );
			$out['order'] = $o->get_id();
			break;
		case 'run':
			$ran = 0;
			for ( $round = 0; $round < 10; $round++ ) {
				$ids = as_get_scheduled_actions( array( 'group' => $P::GROUP, 'status' => ActionScheduler_Store::STATUS_PENDING, 'per_page' => 50, 'orderby' => 'date', 'order' => 'ASC' ), 'ids' );
				$did = 0;
				foreach ( $ids as $aid ) { $a = ActionScheduler::store()->fetch_action( $aid ); $d = $a->get_schedule() ? $a->get_schedule()->get_date() : null; if ( $d && $d->getTimestamp() > time() + 60 ) continue; ActionScheduler::runner()->process_action( $aid, 'digi-mp' ); $ran++; $did++; }
				if ( ! $did ) break;
			}
			$out['ran'] = $ran;
			break;
		case 'mp':
			$sec = json_decode( (string) file_get_contents( DIGI_HP_DIR . '/secrets.json' ), true );
			// En producción: en modo prueba el alta es sólo para administradores (revisión final 6, 5), y la clienta del ensayo no lo es.
			$S::store( array( 'enabled' => 1, 'mode' => 'live', 'live_access_token' => $sec['mp_token'], 'live_public_key' => 'APP_USR-pub-ensayo', 'webhook_secret' => $sec['mp_secret'] ) );
			$out['on'] = $S::on();
			$out['raw_has_token'] = false !== strpos( wp_json_encode( get_option( $S::OPTION ) ), $sec['mp_token'] );
			$out['query_vars'] = array_keys( WC()->query->get_query_vars() );
			break;
		case 'official':
			// El plugin oficial cargado y con sus credenciales de prueba; las propias se quitan.
			$sec = json_decode( (string) file_get_contents( DIGI_HP_DIR . '/secrets.json' ), true );
			update_option( 'digi_hp_official', 1, false );
			// Las dos credenciales como las deja su vinculación; el modo lo elige el ensayo (`mode=live|test`).
			update_option( '_mp_access_token_test', $sec['mp_token'] ); update_option( '_mp_public_key_test', 'TEST-pub-oficial' );
			update_option( '_mp_access_token_prod', $sec['mp_token'] ); update_option( '_mp_public_key_prod', 'APP_USR-pub-oficial' );
			update_option( 'checkbox_checkout_test_mode', 'live' === ( $_GET['mode'] ?? '' ) ? 'no' : 'yes' ); update_option( '_site_id_v1', 'MLM' );
			$S::store( array( 'live_access_token' => '', 'live_access_token_remove' => 1, 'live_public_key' => '', 'webhook_secret' => '', 'webhook_secret_remove' => 1 ) );
			$out['loaded'] = defined( 'MP_PLUGIN_FILE' ); // en esta petición todavía no: la sonda lo define al cargar
			$out['raw_has_token'] = false !== strpos( wp_json_encode( get_option( $S::OPTION ) ), $sec['mp_token'] );
			break;
		case 'official_state':
			$out['official'] = $S::official(); $out['on'] = $S::on(); $out['live'] = $S::live(); $out['public_key_is_official'] = in_array( $S::public_key(), array( 'TEST-pub-oficial', 'APP_USR-pub-oficial' ), true );
			$out['hourly'] = (bool) wp_next_scheduled( $S::HOOK_HOURLY ); $out['secret'] = '' !== $S::webhook_secret();
			break;
		case 'hourly':
			// La revisión de cada hora (la que corre WP-Cron), a la hora indicada.
			$S::hourly( absint( $_GET['now'] ?? 0 ) ?: null );
			$out['ok'] = true;
			break;
		case 'token':
			$m = digi_mp(); $t = 'tok' . wp_generate_password( 12, false, false ); $m['tokens'][ $t ] = array( 'id' => $t, 'last_four_digits' => '4242', 'expiration_month' => 11, 'expiration_year' => 2030 ); digi_mp_save( $m );
			$out['token'] = $t;
			break;
		case 'action':
			// Mi cuenta por la REST de WordPress (la misma ruta y permisos que usa el navegador), como el usuario indicado.
			wp_set_current_user( absint( $_GET['as'] ?? 0 ) );
			$req = new WP_REST_Request( 'POST', '/' . $S::NS . '/autorenew' );
			$req->set_body_params( array( 'service' => absint( $_GET['svc'] ?? 0 ), 'op' => sanitize_key( $_GET['op'] ?? '' ), 'tokens' => array( 'main' => sanitize_text_field( $_GET['tok'] ?? '' ) ), 'brand' => 'visa' ) );
			$r = rest_do_request( $req );
			$out['status'] = $r->get_status(); $out['data'] = $r->get_data();
			break;
		case 'ap':
			$m = digi_mp(); $pre = sanitize_text_field( $_GET['pre'] ?? '' ); $sp = $m['pre'][ $pre ];
			$n = ++$m['n']; $pid = (string) ( 90000 + $n ); $apid = (string) ( 70000 + $n );
			$amount = (float) $sp['auto_recurring']['transaction_amount'];
			$m['pay'][ $pid ] = array( 'id' => (int) $pid, 'status' => 'approved', 'status_detail' => 'accredited', 'transaction_amount' => $amount, 'currency_id' => 'MXN', 'live_mode' => $S::live(), 'collector_id' => 999, 'metadata' => array( 'preapproval_id' => $pre ) );
			$m['ap'][ $apid ] = array( 'id' => (int) $apid, 'preapproval_id' => $pre, 'status' => 'processed', 'external_reference' => $sp['external_reference'], 'debit_date' => $sp['next_payment_date'], 'transaction_amount' => $amount, 'currency_id' => 'MXN', 'payment' => array( 'id' => (int) $pid, 'status' => 'approved', 'status_detail' => 'accredited' ) );
			digi_mp_save( $m );
			$out['ap'] = $apid; $out['payment'] = $pid;
			break;
		case 'account':
			wp_set_current_user( absint( $_GET['as'] ?? 0 ) );
			ob_start(); do_action( 'woocommerce_account_' . $S::ENDPOINT . '_endpoint' ); $out['html'] = ob_get_clean();
			$out['menu'] = apply_filters( 'woocommerce_account_menu_items', array( 'dashboard' => 'Escritorio', 'customer-logout' => 'Salir' ) );
			global $wp_scripts; $out['localized'] = isset( $wp_scripts->registered['digitalisimo-hosting-autorenew'] ) ? (string) $wp_scripts->get_data( 'digitalisimo-hosting-autorenew', 'data' ) : '';
			break;
		case 'settings':
			wp_set_current_user( 1 );
			require_once ABSPATH . 'wp-admin/includes/template.php'; // submit_button(), como en el escritorio
			ob_start(); Digitalisimo_Hosting::page(); $out['html'] = ob_get_clean();
			break;
		case 'state':
		default:
			$svc = absint( $_GET['svc'] ?? 0 );
			if ( $id && ( $o = wc_get_order( $id ) ) ) $out['order'] = array( 'status' => $o->get_status(), 'service' => (int) $o->get_meta( '_digitalisimo_service' ), 'method' => $o->get_payment_method(), 'method_title' => $o->get_payment_method_title(), 'txn' => $o->get_transaction_id(), 'total' => (float) $o->get_total(), 'tax' => (float) $o->get_total_tax(), 'paid' => (bool) $o->get_date_paid(), 'items' => array_values( array_map( static function ( $i ) { return array( 'product' => $i->get_product_id(), 'total' => (float) $i->get_total(), 'tax' => (float) $i->get_total_tax() ); }, $o->get_items() ) ), 'notes' => array_map( static function ( $n ) { return $n->content; }, wc_get_order_notes( array( 'order_id' => $id ) ) ) );
			if ( $svc ) { foreach ( array( 'status', 'domain', 'expires', 'renewal_order', 'last_renewal_order', 'billing', 'mp_card', 'domain_expires' ) as $k ) $out['service'][ $k ] = $P::svc( $svc, $k ); $out['subs'] = $S::subs( $svc ); }
			$m = digi_mp(); $out['mp_calls'] = $m['calls']; $out['refunds'] = $m['refunds'];
			$f = digi_hp_fake(); $out['nc_calls'] = array_values( array_filter( $f['calls'], static function ( $c ) { return 'namecheap' === $c['api']; } ) );
			$out['mails'] = json_decode( (string) @file_get_contents( DIGI_HP_DIR . '/mails.json' ), true ) ?: array();
			$out['event_pending'] = (bool) as_has_scheduled_action( $S::HOOK_EVENT );
	}
	wp_send_json( $out );
}, 99 );
