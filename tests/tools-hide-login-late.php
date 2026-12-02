<?php
/**
 * «Ocultar acceso» de DIGITALÍSIMO Tools (modules/site-options/class-hide-login.php) con constantes definidas tarde en
 * wp-config.php: el caso del .lat del 2026-12-02. Con las constantes de Redis después de `require_once ABSPATH .
 * 'wp-settings.php';`, el formulario servido en wp_loaded guardaba la sesión nueva en el espacio de la caché SIN prefijo y
 * /wp-admin/ la buscaba en el espacio CON prefijo: 302 a la ruta privada con reauth=1.
 *
 * Lo que se comprueba (cada petición en un proceso hijo, porque wp-login.php termina con exit):
 *  - por index.php, el formulario ya no corre en wp_loaded sino en do_parse_request (al empezar wp(), con wp-config.php
 *    completo, como el wp-login.php original), antes de cualquier otro filtro;
 *  - sin wp-blog-header.php (un controlador propio que no llama a wp()), sigue en wp_loaded;
 *  - al entrar o pedir contraseña con la caché partida (Digitalisimo_Cache_Salt::split()), la cuenta pedida se olvida en el
 *    espacio de wp_loaded (sólo esa, sólo en POST y sólo si hay partición);
 *  - lo de siempre: wp-login.php da 404, /wp-admin sin sesión va a la portada, la barra final, acciones públicas y la
 *    salida de emergencia DIGITALISIMO_HIDE_LOGIN_DISABLE.
 *
 * Uso: php tests/tools-hide-login-late.php
 */
namespace Digitalisimo\Tools {
	/** Ajustes del sitio: la ruta privada es «entrar». */
	final class Site_Options {
		public static function get( $key ) { return 'login_slug' === $key ? 'entrar' : null; }
	}
}

namespace {
	error_reporting( E_ALL );
	$child = in_array( '--child', $argv ?? array(), true );
	$root  = getenv( 'HL_ROOT' ) ?: dirname( __DIR__ );
	$base  = getenv( 'HL_BASE' ) ?: sys_get_temp_dir() . '/hl-' . getmypid();

	if ( ! $child ) {
		$problems = array();
		@mkdir( $base . '/wp/wp-includes', 0777, true );
		@mkdir( $base . '/front', 0777, true );
		// wp-login.php de prueba: anota que se pintó, con qué constantes y desde qué gancho.
		file_put_contents( $base . '/wp/wp-login.php', "<?php\n\$GLOBALS['hl']['rendered'] = array( 'redis' => defined( 'WP_REDIS_PREFIX' ), 'hook' => \$GLOBALS['hl']['current'] ?? '', 'globals' => array_key_exists( 'interim_login', \$GLOBALS ) );\n" );
		file_put_contents( $base . '/wp/wp-includes/template-loader.php', "<?php\n\$GLOBALS['hl']['template'] = true;\n" );
		file_put_contents( $base . '/front/wp-blog-header.php', "<?php\n" );
		$run = function ( $scenario, array $env = array() ) use ( $base, $root, &$problems ) {
			$vars = array( 'HL_BASE' => $base, 'HL_ROOT' => $root, 'HL_SCENARIO' => $scenario ) + $env;
			$cmd  = '';
			foreach ( $vars as $k => $v ) $cmd .= $k . '=' . escapeshellarg( (string) $v ) . ' ';
			$raw = (string) shell_exec( $cmd . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --child 2>&1' );
			$out = json_decode( $raw, true );
			if ( ! is_array( $out ) ) { $problems[] = "{$scenario}: {$raw}"; return array(); }
			return $out;
		};
		$check = function ( $ok, $message ) use ( &$problems ) { if ( ! $ok ) $problems[] = $message; };

		// 1 · Con la caché partida y por index.php: nada en wp_loaded; el formulario en do_parse_request, ya con las
		// constantes tardías.
		$r = $run( 'login', array( 'HL_FRONT' => '1', 'HL_SPLIT' => '1' ) );
		$check( array_key_exists( 'at_loaded', $r ) && null === $r['at_loaded'], '1: en wp_loaded el formulario todavía no debe pintarse (faltan las constantes de wp-config.php): ' . json_encode( $r ) );
		$check( -9999 === ( $r['parse_priority'] ?? null ), '1: el formulario se engancha a do_parse_request antes que cualquier otro filtro: ' . json_encode( $r ) );
		$check( true === ( $r['rendered']['redis'] ?? null ) && 'do_parse_request' === ( $r['rendered']['hook'] ?? '' ) && true === ( $r['rendered']['globals'] ?? null ), '1: wp-login.php corre desde do_parse_request, con WP_REDIS_PREFIX ya definida y sus variables globales: ' . json_encode( $r ) );
		$check( 'wp-login.php' === ( $r['pagenow'] ?? '' ), '1: $pagenow sigue siendo wp-login.php.' );

		// 2 · Sin wp-blog-header.php, o sin caché partida (todos los demás sitios): como antes, en wp_loaded.
		$r = $run( 'login', array( 'HL_SPLIT' => '1' ) );
		$check( 'wp_loaded' === ( $r['rendered']['hook'] ?? '' ) && null === ( $r['parse_priority'] ?? null ), '2: sin index.php, el formulario sigue en wp_loaded: ' . json_encode( $r ) );
		$r = $run( 'login', array( 'HL_FRONT' => '1' ) );
		$check( 'wp_loaded' === ( $r['rendered']['hook'] ?? '' ) && null === ( $r['parse_priority'] ?? null ), '2: sin caché partida, el formulario sigue en wp_loaded (prioridad 1), como siempre: ' . json_encode( $r ) );

		// 3 · POST con la caché partida: olvida esa cuenta (y sólo esa) en el espacio de wp_loaded, antes de entrar.
		$r = $run( 'login', array( 'HL_FRONT' => '1', 'HL_POST' => 'admin', 'HL_SPLIT' => '1' ) );
		$check( array( array( 7 ) ) === ( $r['forgot'] ?? null ) && false === ( $r['forgot_redis'] ?? null ), '3: la cuenta pedida se olvida en wp_loaded (aún sin las constantes): ' . json_encode( $r ) );
		$check( false !== strpos( (string) ( $r['sql'] ?? '' ), "user_login = 'admin' OR user_email = 'admin'" ), '3: la cuenta se busca en la base por usuario o correo: ' . json_encode( $r ) );
		$r = $run( 'login', array( 'HL_FRONT' => '1', 'HL_POST' => 'admin' ) );
		$check( array() === ( $r['forgot'] ?? null ), '3: sin partición no se olvida nada: ' . json_encode( $r ) );
		// Al poner la contraseña nueva (resetpass), la cuenta sale de la cookie wp-resetpass-*.
		$r = $run( 'login', array( 'HL_FRONT' => '1', 'HL_POST' => 'resetpass', 'HL_SPLIT' => '1' ) );
		$check( array( array( 7 ) ) === ( $r['forgot'] ?? null ) && false !== strpos( (string) ( $r['sql'] ?? '' ), "user_login = 'ana'" ), '3: al cambiar la contraseña también se olvida la cuenta (de la cookie wp-resetpass-*): ' . json_encode( $r ) );
		$r = $run( 'login', array( 'HL_FRONT' => '1', 'HL_SPLIT' => '1' ) );
		$check( array() === ( $r['forgot'] ?? null ), '3: un GET no olvida nada: ' . json_encode( $r ) );
		$r = $run( 'login', array( 'HL_FRONT' => '1', 'HL_POST' => 'x[]', 'HL_SPLIT' => '1' ) );
		$check( array() === ( $r['forgot'] ?? null ) && isset( $r['rendered'] ), '3: un usuario que no es texto no rompe nada: ' . json_encode( $r ) );

		// 4 · wp-login.php: 404 de la plantilla, sin formulario.
		$r = $run( 'blocked', array( 'HL_FRONT' => '1' ) );
		$check( 404 === ( $r['status'] ?? null ) && ! empty( $r['template'] ) && ! isset( $r['rendered'] ) && null === ( $r['parse_priority'] ?? null ), '4: wp-login.php da 404: ' . json_encode( $r ) );

		// 5 · /wp-admin sin sesión: a la portada; con una acción pública, no.
		$r = $run( 'admin', array( 'HL_FRONT' => '1' ) );
		$check( 'https://lat.test/' === ( $r['redirect'] ?? '' ) && ! isset( $r['rendered'] ), '5: /wp-admin sin sesión va a la portada: ' . json_encode( $r ) );
		$r = $run( 'admin', array( 'HL_FRONT' => '1', 'HL_ACTION' => 'postpass' ) );
		$check( ! isset( $r['redirect'] ) && ! isset( $r['rendered'] ), '5: una acción pública no se redirige: ' . json_encode( $r ) );
		$r = $run( 'admin', array( 'HL_FRONT' => '1', 'HL_LOGGED' => '1' ) );
		$check( ! isset( $r['redirect'] ), '5: con sesión, /wp-admin funciona igual: ' . json_encode( $r ) );

		// 6 · Barra final: una sola URL canónica, antes de nada.
		$r = $run( 'slash', array( 'HL_FRONT' => '1' ) );
		$check( 'https://lat.test/entrar/' === ( $r['redirect'] ?? '' ) && ! isset( $r['rendered'] ), '6: /entrar va a /entrar/: ' . json_encode( $r ) );

		// 7 · Salida de emergencia y otras páginas.
		$r = $run( 'login', array( 'HL_FRONT' => '1', 'HL_DISABLE' => '1' ) );
		$check( ! isset( $r['rendered'] ) && null === ( $r['parse_priority'] ?? null ) && 'index.php' === ( $r['pagenow'] ?? '' ), '7: con DIGITALISIMO_HIDE_LOGIN_DISABLE no se sirve nada: ' . json_encode( $r ) );
		$r = $run( 'other', array( 'HL_FRONT' => '1' ) );
		$check( true === ( $r['parse'] ?? null ) && ! isset( $r['rendered'] ), '7: do_parse_request no toca otras páginas: ' . json_encode( $r ) );

		foreach ( array( '/wp/wp-includes/template-loader.php', '/wp/wp-login.php', '/front/wp-blog-header.php' ) as $f ) @unlink( $base . $f );
		foreach ( array( '/wp/wp-includes', '/wp', '/front', '' ) as $d ) @rmdir( $base . $d );
		if ( $problems ) {
			foreach ( $problems as $p ) echo "FALLA: {$p}\n";
			exit( 1 );
		}
		echo "OK tools-hide-login-late (PHP " . PHP_VERSION . ")\n";
		exit( 0 );
	}

	/* ------------------------------------------------------------------ Una petición (proceso hijo) */
	define( 'ABSPATH', $base . '/wp/' );
	define( 'WPINC', 'wp-includes' );
	if ( getenv( 'HL_DISABLE' ) ) define( 'DIGITALISIMO_HIDE_LOGIN_DISABLE', true );
	if ( getenv( 'HL_FRONT' ) ) require $base . '/front/wp-blog-header.php';
	$GLOBALS['hl']       = array( 'filters' => array(), 'forgot' => array() );
	$GLOBALS['pagenow']  = 'index.php';
	$scenario = (string) getenv( 'HL_SCENARIO' );
	$uris     = array( 'login' => '/entrar/', 'blocked' => '/wp-login.php', 'admin' => '/wp-admin/', 'slash' => '/entrar', 'other' => '/contacto/' );
	$_SERVER['REQUEST_URI']    = $uris[ $scenario ] ?? '/';
	$_SERVER['REQUEST_METHOD'] = getenv( 'HL_POST' ) ? 'POST' : 'GET';
	$_SERVER['QUERY_STRING']   = '';
	define( 'COOKIEHASH', 'abc123' );
	if ( 'resetpass' === getenv( 'HL_POST' ) ) {
		$_POST    = array( 'pass1' => 'nueva', 'rp_key' => 'k' );
		$_REQUEST = array( 'action' => 'resetpass' );
		$_GET     = array( 'action' => 'resetpass' );
		$_COOKIE  = array( 'wp-resetpass-' . COOKIEHASH => 'ana:clave-de-cambio' );
	} elseif ( getenv( 'HL_POST' ) ) {
		$_POST = 'x[]' === getenv( 'HL_POST' ) ? array( 'log' => array( 'x' ) ) : array( 'log' => getenv( 'HL_POST' ), 'pwd' => 'secreta' );
	}
	if ( getenv( 'HL_ACTION' ) ) $_REQUEST['action'] = getenv( 'HL_ACTION' );

	function add_action( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['hl']['filters'][ $hook ][] = array( $prio, $cb ); return true; }
	function add_filter( $hook, $cb, $prio = 10, $args = 1 ) { return add_action( $hook, $cb, $prio, $args ); }
	function remove_action( $hook, $cb, $prio = 10 ) { return true; }
	function hl_run( $hook, $value = null ) {
		$list = $GLOBALS['hl']['filters'][ $hook ] ?? array();
		usort( $list, function ( $a, $b ) { return $a[0] <=> $b[0]; } );
		$GLOBALS['hl']['current'] = $hook;
		foreach ( $list as $one ) $value = call_user_func( $one[1], $value );
		return $value;
	}
	function get_option( $name, $default = false ) { return 'permalink_structure' === $name ? '/%postname%/' : $default; }
	function home_url( $path = '', $scheme = null ) { return ( 'relative' === $scheme ? '' : 'https://lat.test' ) . '/' . ltrim( $path, '/' ); }
	function site_url( $path = '', $scheme = null ) { return home_url( $path, $scheme ); }
	function untrailingslashit( $v ) { return rtrim( (string) $v, '/\\' ); }
	function trailingslashit( $v ) { return untrailingslashit( $v ) . '/'; }
	function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
	function is_admin() { return 'admin' === getenv( 'HL_SCENARIO' ); }
	function is_user_logged_in() { return (bool) getenv( 'HL_LOGGED' ); }
	function wp_doing_ajax() { return false; }
	function wp_doing_cron() { return false; }
	function is_ssl() { return true; }
	function remove_accents( $v ) { return $v; }
	function sanitize_title_with_dashes( $v ) { return trim( preg_replace( '/[^a-z0-9-]+/', '-', strtolower( (string) $v ) ), '-' ); }
	function sanitize_user( $v ) { return preg_replace( '/[^a-z0-9 _.\-@]/i', '', (string) $v ); }
	function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
	function wp_safe_redirect( $url ) { $GLOBALS['hl']['redirect'] = $url; return true; }
	function wp() { $GLOBALS['hl']['wp'] = true; }
	function status_header( $code ) { $GLOBALS['hl']['status'] = $code; }
	function nocache_headers() {}
	function wp_cache_delete( $key, $group = '' ) { $GLOBALS['hl']['deleted'][] = $group . ':' . $key; return true; }
	final class HL_Wpdb {
		public $users = 'wp_users';
		public function prepare( $sql, ...$args ) {
			foreach ( $args as $arg ) $sql = preg_replace_callback( '/%[sd]/', function () use ( $arg ) { return "'" . addslashes( (string) $arg ) . "'"; }, $sql, 1 );
			return $sql;
		}
		public function get_col( $sql ) { $GLOBALS['hl']['sql'] = $sql; return array( '7' ); }
	}
	$GLOBALS['wpdb'] = new HL_Wpdb();
	// La caché partida (Cache_Salt) y el olvido de cuentas (Same_Site), con lo que el formulario espera de ellos.
	final class Digitalisimo_Cache_Salt {
		public static function split() { return getenv( 'HL_SPLIT' ) && ! defined( 'WP_REDIS_PREFIX' ) ? array( 'WP_REDIS_PREFIX' ) : array(); }
	}
	final class Digitalisimo_Same_Site {
		public static function forget_users( array $ids, array $names = array() ) { $GLOBALS['hl']['forgot'][] = $ids; $GLOBALS['hl']['forgot_redis'] = defined( 'WP_REDIS_PREFIX' ); }
	}

	register_shutdown_function( function () {
		$hl  = $GLOBALS['hl'];
		$out = array( 'pagenow' => $GLOBALS['pagenow'], 'forgot' => $hl['forgot'] );
		foreach ( array( 'rendered', 'redirect', 'status', 'template', 'sql', 'at_loaded', 'parse', 'forgot_redis' ) as $k ) if ( array_key_exists( $k, $hl ) ) $out[ $k ] = $hl[ $k ];
		foreach ( $hl['filters']['do_parse_request'] ?? array() as $one ) $out['parse_priority'] = $one[0];
		echo json_encode( $out );
	} );

	require $root . '/digitalisimo-tools/modules/site-options/class-hide-login.php';
	\Digitalisimo\Tools\Hide_Login::boot();
	hl_run( 'plugins_loaded' );                          // prepare()
	hl_run( 'wp_loaded' );                               // serve(): dentro de wp-settings.php.
	$GLOBALS['hl']['at_loaded'] = $GLOBALS['hl']['rendered'] ?? null;
	define( 'WP_REDIS_PREFIX', 'lat:' );                 // El resto de wp-config.php.
	if ( 'other' === $scenario ) $GLOBALS['hl']['parse'] = \Digitalisimo\Tools\Hide_Login::parse_request( true );
	$GLOBALS['hl']['parse'] = hl_run( 'do_parse_request', true ); // wp() en wp-blog-header.php.
}
