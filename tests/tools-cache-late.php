<?php
/**
 * Constantes de la caché de objetos definidas TARDE en wp-config.php (Digitalisimo_Cache_Salt, copia idéntica en Tools y
 * Migración): el caso del .lat del 2026-12-02. wp-config.php definía WP_REDIS_PREFIX, WP_REDIS_IGBINARY y compañía
 * después de `require_once ABSPATH . 'wp-settings.php';`: lo que corre dentro de wp-settings.php usaba claves sin prefijo
 * y lo que corre después, con prefijo (dos copias de user_meta: la sesión nueva no se reconocía y pedía la contraseña otra
 * vez; WP-CLI, que las define antes, daba 500).
 *
 * La caché de objetos es un archivo JSON con la clave `<WP_REDIS_PREFIX si ya está definida><grupo>:<clave>`, como Redis
 * Object Cache (que lee la constante en cada clave): en una misma petición, antes de definirla, se escribe en un espacio y
 * después en otro. Cada «petición» corre en un proceso hijo (`--child`): carga Tools, corre init (aún sin las constantes),
 * define las constantes tardías (lo que hace el resto de wp-config.php) y corre admin_init. El wp-config.php resultante se
 * ejecuta de verdad con un wp-settings.php de prueba que anota qué constantes ya existen cuando arranca WordPress.
 *
 * Uso: php tests/tools-cache-late.php   (LT_ROOT=<otra copia> la prueba contra ese código)
 */
error_reporting( E_ALL );
$child = in_array( '--child', $argv ?? array(), true );
$root  = getenv( 'LT_ROOT' ) ?: dirname( __DIR__ );
$base  = getenv( 'LT_BASE' ) ?: sys_get_temp_dir() . '/lt-' . getmypid();

if ( $child ) {
	/* ------------------------------------------------------------------ Una petición de WordPress */
	define( 'ABSPATH', $base . '/wp/' );
	define( 'WP_CONTENT_DIR', $base . '/wp/wp-content' );
	define( 'DB_NAME', 'lat_db' );
	define( 'DB_HOST', 'localhost' );
	$env = function ( $name, $default = '' ) { $v = getenv( $name ); return false === $v ? $default : $v; };
	foreach ( (array) json_decode( (string) $env( 'LT_EARLY', '{}' ), true ) as $name => $value ) define( $name, $value );
	$GLOBALS['lt'] = array( 'log' => array(), 'runtime' => array(), 'filters' => array(), 'stored' => 0 );
	$GLOBALS['table_prefix'] = 'wp_';
	function wp_using_ext_object_cache() { return '0' !== getenv( 'LT_EXT' ); }
	function is_multisite() { return '1' === getenv( 'LT_MULTI' ); }
	function get_main_site_id() { return 1; }
	function get_current_network_id() { return 1; }
	function get_current_blog_id() { return 1; }
	function is_admin() { return '0' !== getenv( 'LT_ADMIN' ); }
	function current_user_can( $cap ) { $GLOBALS['lt']['caps'][] = $cap; return '0' !== getenv( 'LT_CAP' ); }
	function wp_doing_ajax() { return false; }
	function wp_doing_cron() { return '1' === getenv( 'LT_CRON' ); }
	function wp_is_file_mod_allowed( $context ) { return '0' !== getenv( 'LT_MODS' ); }
	function add_action( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['lt']['filters'][ $hook ][] = array( $prio, $cb ); }
	function add_filter( $hook, $cb, $prio = 10, $args = 1 ) { add_action( $hook, $cb, $prio, $args ); }
	function do_action( $hook, ...$args ) {
		if ( 'digitalisimo_cache_salt_before_write' === $hook && '' !== (string) getenv( 'LT_RACE' ) ) file_put_contents( $args[0], (string) getenv( 'LT_RACE' ) );
		$list = $GLOBALS['lt']['filters'][ $hook ] ?? array();
		usort( $list, function ( $a, $b ) { return $a[0] <=> $b[0]; } );
		foreach ( $list as $one ) {
			// La sal (admin(), background()) sólo con LT_SALT=1: aquí se prueban las constantes tardías.
			if ( is_array( $one[1] ) && in_array( $one[1][1], array( 'admin', 'background' ), true ) && '1' !== getenv( 'LT_SALT' ) ) continue;
			call_user_func_array( $one[1], $args );
		}
	}
	function apply_filters( $hook, $value, ...$args ) {
		if ( 'digitalisimo_cache_salt_valid' === $hook && '0' === getenv( 'LT_VALID' ) ) return false;
		if ( 'digitalisimo_cache_salt_budget' === $hook && '1' === getenv( 'LT_CAS' ) && ! isset( $GLOBALS['lt']['cas'] ) ) {
			// Otra carga del escritorio termina a la vez y deja «moved» en el registro.
			$GLOBALS['lt']['cas'] = true;
			$db = (array) json_decode( (string) @file_get_contents( $GLOBALS['base'] . '/db.json' ), true );
			$db['options']['digitalisimo_tools_cache_late'] = serialize( array( 'state' => 'moved', 'names' => array( 'WP_REDIS_PREFIX' ), 'at' => time() ) );
			file_put_contents( $GLOBALS['base'] . '/db.json', json_encode( $db ) );
		}
		if ( 'digitalisimo_cache_salt_budget' === $hook && '' !== (string) getenv( 'LT_BUDGET' ) ) return (float) getenv( 'LT_BUDGET' );
		if ( 'digitalisimo_cache_salt_backup_dir' === $hook ) return $GLOBALS['base'] . '/privado';
		return $value;
	}
	// Petición de prueba al propio sitio (LT_LOOP: «fail» siempre falla; «fail-after», sólo con el bloque ya escrito).
	final class LT_Error { public function get_error_message() { return 'sin conexión'; } }
	function is_wp_error( $v ) { return $v instanceof LT_Error; }
	function home_url( $path = '' ) { return 'https://lat.test/' . ltrim( $path, '/' ); }
	function admin_url( $path = '' ) { return 'https://lat.test/wp-admin/' . ltrim( $path, '/' ); }
	function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? (int) $r['response']['code'] : 0; }
	function wp_remote_get( $url, $args = array() ) {
		$moved = false !== strpos( (string) @file_get_contents( ABSPATH . 'wp-config.php' ), 'DIGITALÍSIMO: constantes de la caché' );
		$GLOBALS['lt']['loop'][] = ( $moved ? 'después' : 'antes' ) . ' ' . $url;
		if ( 'fail' === getenv( 'LT_LOOP' ) ) return new LT_Error();
		if ( 'fail-after' === getenv( 'LT_LOOP' ) && $moved ) return array( 'response' => array( 'code' => 500 ), 'body' => 'Fatal' );
		return array( 'response' => array( 'code' => 200 ), 'body' => 'ok' );
	}
	function maybe_unserialize( $raw ) { $v = @unserialize( (string) $raw ); return false === $v && 'b:0;' !== $raw ? $raw : $v; }
	function get_option( $name, $default = false ) { return $default; }
	function get_site_option( $name, $default = false ) { return $default; }
	function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
	// Caché: como Redis Object Cache, el prefijo se lee en cada clave.
	function lt_space() { return defined( 'WP_REDIS_PREFIX' ) ? WP_REDIS_PREFIX : ''; }
	function lt_key( $key, $group ) { return lt_space() . ( '' === (string) $group ? 'default' : $group ) . ':' . $key; }
	function lt_store( $data = null ) {
		$file = $GLOBALS['base'] . '/cache.json';
		if ( null === $data ) return is_file( $file ) ? (array) json_decode( (string) file_get_contents( $file ), true ) : array();
		file_put_contents( $file, json_encode( $data ) );
	}
	function wp_cache_get( $key, $group = '', $force = false, &$found = null ) { $all = lt_store(); $k = lt_key( $key, $group ); $found = array_key_exists( $k, $all ); return $found ? $all[ $k ] : false; }
	function wp_cache_set( $key, $value, $group = '', $expire = 0 ) { $all = lt_store(); $all[ lt_key( $key, $group ) ] = $value; lt_store( $all ); return true; }
	function wp_cache_delete( $key, $group = '' ) {
		$GLOBALS['lt']['log'][] = ( '' === lt_space() ? '(sin prefijo)' : lt_space() ) . '|' . $group . ':' . $key;
		$all = lt_store();
		unset( $all[ lt_key( $key, $group ) ] );
		lt_store( $all );
		return true;
	}
	function wp_cache_supports( $feature ) { return 'flush_runtime' === $feature || ( 'flush_group' === $feature && '1' === getenv( 'LT_GROUPS' ) ); }
	function wp_cache_flush_runtime() { return true; }
	function wp_cache_flush_group( $group ) {
		$GLOBALS['lt']['log'][] = 'GROUP:' . ( '' === lt_space() ? '(sin prefijo)' : lt_space() ) . '|' . $group;
		$all = lt_store();
		foreach ( array_keys( $all ) as $k ) if ( 0 === strpos( $k, lt_space() . $group . ':' ) ) unset( $all[ $k ] );
		lt_store( $all );
		return true;
	}
	function wp_cache_flush() { $GLOBALS['lt']['log'][] = 'GLOBAL_FLUSH'; return true; }
	// Base: opciones y sitemeta en db.json; una cuenta (1, admin) y tres entradas.
	final class LT_Wpdb {
		public $options = 'wp_options';
		public $sitemeta = 'wp_sitemeta';
		public $users = 'wp_users';
		public $posts = 'wp_posts';
		public $terms = 'wp_terms';
		public $comments = 'wp_comments';
		public $base_prefix = 'wp_';
		public function prepare( $sql, ...$args ) {
			foreach ( $args as $arg ) $sql = preg_replace_callback( '/%[sd]/', function () use ( $arg ) { return is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'"; }, $sql, 1 );
			return $sql;
		}
		private function db( $data = null ) {
			$file = $GLOBALS['base'] . '/db.json';
			if ( null === $data ) return is_file( $file ) ? (array) json_decode( (string) file_get_contents( $file ), true ) : array();
			file_put_contents( $file, json_encode( $data ) );
		}
		public function get_blog_prefix( $id ) { return 'wp_'; }
		public function get_var( $sql ) {
			$db = $this->db();
			if ( preg_match( "/FROM wp_options WHERE option_name = '([^']*)'/", $sql, $m ) ) return $db['options'][ $m[1] ] ?? null;
			if ( preg_match( "/SELECT meta_id FROM wp_sitemeta WHERE meta_key = '([^']*)'/", $sql, $m ) ) return isset( $db['meta'][ $m[1] ] ) ? '7' : null;
			if ( preg_match( "/SELECT meta_value FROM wp_sitemeta WHERE meta_key = '([^']*)'/", $sql, $m ) ) return $db['meta'][ $m[1] ] ?? null;
			if ( preg_match( '/SELECT MAX\(`ID`\) FROM wp_users/', $sql ) ) return '1';
			if ( preg_match( '/SELECT MAX\(`ID`\) FROM wp_posts/', $sql ) ) return '3';
			return null;
		}
		public function get_col( $sql ) { return preg_match( '/DISTINCT post_type/', $sql ) ? array( 'post', 'page' ) : array(); }
		public function get_results( $sql ) {
			if ( preg_match( '/FROM wp_users/', $sql ) && false === strpos( $sql, 'WHERE' ) ) return array( (object) array( 'ID' => 1, 'user_login' => 'admin', 'user_email' => 'admin@lat.test', 'user_nicename' => 'admin' ) );
			if ( preg_match( '/SELECT option_name FROM wp_options/', $sql ) && false === strpos( $sql, 'WHERE' ) ) return array( (object) array( 'option_name' => 'home' ), (object) array( 'option_name' => 'siteurl' ) );
			return array();
		}
		public function get_row( $sql ) { return null; }
		public function query( $sql ) {
			$db = $this->db();
			if ( preg_match( "/INSERT INTO wp_options .* VALUES \('([^']*)', '(.*)', 'no'\) ON DUPLICATE/s", $sql, $m ) ) { $db['options'][ $m[1] ] = stripslashes( $m[2] ); $GLOBALS['lt']['stored']++; }
			if ( preg_match( "/INTO wp_sitemeta \(site_id, meta_key, meta_value\) VALUES \(1, '([^']*)', '(.*)'\)/s", $sql, $m ) ) { $db['meta'][ $m[1] ] = stripslashes( $m[2] ); $GLOBALS['lt']['stored']++; }
			if ( preg_match( "/UPDATE wp_sitemeta SET meta_value = '(.*)' WHERE meta_id = 7/s", $sql, $m ) ) { $db['meta']['digitalisimo_tools_cache_late'] = stripslashes( $m[1] ); $GLOBALS['lt']['stored']++; }
			$this->db( $db );
			return 1;
		}
	}
	$GLOBALS['wpdb'] = new LT_Wpdb();
	$tools = $root . '/digitalisimo-tools/includes/';
	require $tools . 'class-digitalisimo-same-site.php';
	require $tools . 'class-digitalisimo-cache-salt.php';
	require $tools . 'class-cache-notice.php';

	$out = array();
	Digitalisimo_Cache_Salt::init();
	$late = (array) json_decode( (string) $env( 'LT_LATE', '{}' ), true );
	if ( 'split' === getenv( 'LT_ACTION' ) ) {
		$out['split_before'] = method_exists( 'Digitalisimo_Cache_Salt', 'split' ) ? Digitalisimo_Cache_Salt::split() : null;
		foreach ( $late as $name => $value ) defined( $name ) || define( $name, $value );
		$out['split_after'] = method_exists( 'Digitalisimo_Cache_Salt', 'split' ) ? Digitalisimo_Cache_Salt::split() : null;
	} else {
		do_action( 'init' );                                                    // Dentro de wp-settings.php: aún sin las constantes.
		foreach ( $late as $name => $value ) defined( $name ) || define( $name, $value ); // El resto de wp-config.php.
		if ( is_admin() && ! wp_doing_cron() ) do_action( 'admin_init' );       // wp-admin/admin.php.
	}
	$hooks = array();
	foreach ( array( 'init', 'admin_init' ) as $hook ) foreach ( $GLOBALS['lt']['filters'][ $hook ] ?? array() as $one ) if ( is_array( $one[1] ) ) $hooks[ $hook . ':' . $one[1][1] ] = $one[0];
	$out['hooks']  = $hooks;
	$out['loop']   = $GLOBALS['lt']['loop'] ?? array();
	$out['log']    = $GLOBALS['lt']['log'];
	$out['stored'] = $GLOBALS['lt']['stored'];
	$out['late']   = method_exists( 'Digitalisimo_Cache_Salt', 'late_last' ) ? Digitalisimo_Cache_Salt::late_last() : array();
	$out['status'] = method_exists( 'Digitalisimo\\Tools\\Cache_Notice', 'late_status' ) ? Digitalisimo\Tools\Cache_Notice::late_status() : array();
	$out['health'] = method_exists( 'Digitalisimo\\Tools\\Cache_Notice', 'health_late' ) ? Digitalisimo\Tools\Cache_Notice::health_late() : array();
	echo json_encode( $out );
	exit( 0 );
}

/* ------------------------------------------------------------------ Escenarios */

$problems = array();
function lt_check( $ok, $message ) { if ( ! $ok ) $GLOBALS['problems'][] = $message; }
@mkdir( $base . '/wp/wp-content', 0777, true );
@mkdir( $base . '/privado', 0700, true );
$config = $base . '/wp/wp-config.php';
// wp-settings.php de prueba: anota qué constantes de la caché ya existen cuando arranca WordPress.
file_put_contents( $base . '/wp/wp-settings.php', "<?php\n\$GLOBALS['lt_settings'] = array();\nforeach ( array( 'WP_REDIS_PREFIX', 'WP_REDIS_IGBINARY', 'WP_REDIS_CLIENT', 'WP_REDIS_CONFIG', 'WP_REDIS_PATH', 'WP_CACHE_KEY_SALT' ) as \$c ) if ( defined( \$c ) ) \$GLOBALS['lt_settings'][ \$c ] = constant( \$c );\n" );
/** Ejecuta wp-config.php y devuelve las constantes de la caché que ya existían al cargar wp-settings.php. */
$boot = function () use ( $config, $base ) {
	file_put_contents( $base . '/boot.php', "<?php\nerror_reporting( E_ALL );\nrequire " . var_export( $config, true ) . ";\necho json_encode( \$GLOBALS['lt_settings'] ?? null );\n" );
	$raw = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $base . '/boot.php' ) . ' 2>&1' );
	$val = json_decode( $raw, true );
	return is_array( $val ) ? $val : $raw;
};
$lint = function ( $code ) { try { token_get_all( $code, TOKEN_PARSE ); return true; } catch ( \Throwable $e ) { return false; } };
/** Una petición en otro proceso. */
$request = function ( array $env = array() ) use ( $base, $root ) {
	$vars = array( 'LT_BASE' => $base, 'LT_ROOT' => $root ) + $env;
	foreach ( array( 'LT_EARLY', 'LT_LATE' ) as $k ) if ( isset( $vars[ $k ] ) && is_array( $vars[ $k ] ) ) $vars[ $k ] = json_encode( (object) $vars[ $k ] );
	$cmd = '';
	foreach ( $vars as $k => $v ) $cmd .= $k . '=' . escapeshellarg( (string) $v ) . ' ';
	$raw = (string) shell_exec( $cmd . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --child 2>&1' );
	$out = json_decode( $raw, true );
	if ( ! is_array( $out ) ) { lt_check( false, 'proceso hijo: ' . $raw ); return array( 'log' => array(), 'late' => array(), 'status' => array(), 'health' => array(), 'stored' => 0 ); }
	return $out;
};
/** Caché compartida con lo de este sitio en los dos espacios y lo de otro sitio con su propio prefijo. */
$seed = function () use ( $base ) {
	file_put_contents( $base . '/cache.json', json_encode( array(
		'user_meta:1'         => array( 'session_tokens' => array( 'vieja' ) ),
		'users:1'             => 'admin',
		'options:alloptions'  => array( 'home' => 'https://digitalisimo.lat' ),
		'lat:user_meta:1'     => array( 'session_tokens' => array( 'vieja' ) ),
		'lat:users:1'         => 'admin',
		'lat:options:alloptions' => array( 'home' => 'https://digitalisimo.lat' ),
		'vecino:options:alloptions' => array( 'home' => 'https://vecino.test' ),
	) ) );
};
$reset = function ( $contents, $perms = 0640 ) use ( $config, $base, $seed ) {
	if ( is_file( $config ) ) chmod( $config, 0640 );
	file_put_contents( $config, $contents );
	chmod( $config, $perms );
	clearstatcache();
	foreach ( glob( $base . '/privado/*' ) as $f ) unlink( $f );
	foreach ( glob( $base . '/wp/wp-config-antes-*' ) as $f ) unlink( $f );
	@unlink( $base . '/db.json' );
	$seed();
};
$cache = function () use ( $base ) { return (array) json_decode( (string) file_get_contents( $base . '/cache.json' ), true ); };
$late4 = array( 'WP_REDIS_PREFIX' => 'lat:', 'WP_REDIS_IGBINARY' => true, 'WP_REDIS_CLIENT' => 'phpredis', 'WP_REDIS_CONFIG' => array( 'timeout' => 1, 'database' => 0 ) );
$head  = "<?php\n/** Ajustes de la base. */\ndefine( 'DB_NAME', 'lat_db' );\ndefine( 'DB_HOST', 'localhost' );\n\$table_prefix = 'wp_';\ndefine( 'WP_DEBUG', false );\n\n/* That's all, stop editing! Happy publishing. */\n\nif ( ! defined( 'ABSPATH' ) ) {\n\tdefine( 'ABSPATH', __DIR__ . '/' );\n}\nrequire_once ABSPATH . 'wp-settings.php';\n";
$lat   = $head . "\n/* Redis Object Cache (lo agregó el panel) */\ndefine( 'WP_REDIS_PREFIX', 'lat:' );\ndefine( 'WP_REDIS_IGBINARY', true ); // serializador\ndefine( 'WP_REDIS_CLIENT', 'phpredis' );\ndefine( 'WP_REDIS_CONFIG', array(\n\t'timeout'  => 1,\n\t'database' => 0,\n) );\n";
$mark  = '/* DIGITALÍSIMO: constantes de la caché de objetos, antes de que arranque WordPress */';
$req   = "require_once ABSPATH . 'wp-settings.php';";
// Sólo se mueven las del espacio de claves y el formato; las de la conexión (CLIENT, CONFIG…) se quedan con aviso.
$moved2 = array( 'WP_REDIS_PREFIX' => 'lat:', 'WP_REDIS_IGBINARY' => true );
$early4 = array( 'LT_EARLY' => $moved2, 'LT_LATE' => array( 'WP_REDIS_CLIENT' => 'phpredis', 'WP_REDIS_CONFIG' => array( 'timeout' => 1, 'database' => 0 ) ) );

// 0 · Copia idéntica en Migración (la usa sin Tools).
$copies = array();
foreach ( array( 'digitalisimo-tools', 'digitalisimo-migration' ) as $dir ) $copies[] = (string) @file_get_contents( $root . '/' . $dir . '/includes/class-digitalisimo-cache-salt.php' );
lt_check( '' !== $copies[0] && 1 === count( array_unique( $copies ) ), '0: Tools y Migración deben llevar copias idénticas de class-digitalisimo-cache-salt.php.' );

// 1 · El .lat: antes del arreglo, WordPress arranca sin las constantes.
$reset( $lat );
lt_check( array() === $boot(), '1: el wp-config.php del .lat arranca WordPress sin las constantes de Redis: ' . json_encode( $boot() ) );
// split(): en wp_loaded (aún sin ellas) se sabe que la petición va en dos espacios; después ya no.
$s = $request( array( 'LT_ACTION' => 'split', 'LT_LATE' => $late4 ) );
lt_check( array( 'WP_REDIS_PREFIX', 'WP_REDIS_IGBINARY' ) === ( $s['split_before'] ?? null ) && array() === ( $s['split_after'] ?? null ), '1: split() dice qué constantes del espacio de claves faltan todavía en esta petición: ' . json_encode( $s ) );

// 2 · Primera carga del escritorio: mueve las del espacio de claves y el formato antes de «That's all», con copia, e
// invalida lo de este sitio en los dos espacios; las de la conexión se quedan donde están, con aviso.
$r   = $request( array( 'LT_LATE' => $late4 ) );
$now = (string) file_get_contents( $config );
lt_check( 'moved' === ( $r['late']['state'] ?? '' ) && array( 'WP_REDIS_PREFIX', 'WP_REDIS_IGBINARY' ) === ( $r['late']['names'] ?? null ) && array( 'WP_REDIS_CLIENT', 'WP_REDIS_CONFIG' ) === ( $r['late']['warn'] ?? null ), '2: mueve el prefijo y el serializador; la conexión, sólo aviso: ' . json_encode( $r['late'] ) );
lt_check( $moved2 === $boot(), '2: con el wp-config.php nuevo, WordPress arranca ya con el prefijo y el serializador: ' . json_encode( $boot() ) );
lt_check( array( 'antes https://lat.test/', 'después https://lat.test/' ) === array_map( function ( $u ) { return preg_replace( '/\?.*$/', '', $u ); }, $r['loop'] ), '2: una petición de prueba al propio sitio antes y otra después de escribir: ' . json_encode( $r['loop'] ) );
lt_check( $lint( $now ) && 1 === substr_count( $now, $mark ) && strpos( $now, $mark ) < strpos( $now, "/* That's all, stop editing!" ) && strpos( $now, "/* That's all" ) < strpos( $now, $req ), '2: el bloque va antes de «That\'s all» y el PHP es válido: ' . $now );
$tail = substr( $now, strpos( $now, $req ) );
lt_check( false !== strpos( substr( $now, 0, strpos( $now, $req ) ), "define( 'WP_REDIS_IGBINARY', true ); // serializador\n" ) && false !== strpos( $tail, "define( 'WP_REDIS_CONFIG', array(\n\t'timeout'  => 1,\n\t'database' => 0,\n) );" ) && false !== strpos( $tail, "define( 'WP_REDIS_CLIENT', 'phpredis' );" ), '2: las líneas se mueven tal cual (con su comentario); las de la conexión se quedan: ' . $now );
lt_check( false === strpos( $tail, "'WP_REDIS_PREFIX'" ) && false === strpos( $tail, "'WP_REDIS_IGBINARY'" ) && false !== strpos( $tail, '/* Redis Object Cache' ), '2: después del require no quedan el prefijo ni el serializador (el comentario se queda): ' . $tail );
$copies = glob( $base . '/privado/wp-config-antes-de-mover-la-cache-*.php' );
lt_check( 1 === count( $copies ) && $lat === file_get_contents( $copies[0] ) && 0600 === ( fileperms( $copies[0] ) & 0777 ) && 0640 === ( fileperms( $config ) & 0777 ), '2: copia previa idéntica (0600) y los permisos de wp-config.php se conservan: ' . json_encode( $copies ) );
$c = $cache();
lt_check( ! isset( $c['user_meta:1'] ) && ! isset( $c['users:1'] ) && ! isset( $c['options:alloptions'] ), '2: lo de este sitio sin prefijo (las sesiones viejas) queda invalidado: ' . json_encode( array_keys( $c ) ) );
lt_check( ! isset( $c['lat:user_meta:1'] ) && ! isset( $c['lat:users:1'] ) && ! isset( $c['lat:options:alloptions'] ), '2: lo de este sitio con prefijo queda invalidado: ' . json_encode( array_keys( $c ) ) );
lt_check( isset( $c['vecino:options:alloptions'] ) && ! in_array( 'GLOBAL_FLUSH', $r['log'], true ), '2: nunca un vaciado global; lo de otro sitio (otro prefijo) sigue: ' . json_encode( $r['log'] ) );
$msg = (string) ( $r['status']['message'] ?? '' );
lt_check( 'moved' === ( $r['status']['state'] ?? '' ) && false !== strpos( $msg, 'WP_REDIS_PREFIX' ) && false !== strpos( $msg, 'WP_REDIS_CLIENT' ) && false !== strpos( $msg, 'conexión' ), '2: el aviso dice qué se movió y qué de la conexión se quedó: ' . json_encode( $r['status'] ) );
lt_check( false === strpos( $msg, 'Vació lo de este sitio en los dos espacios' ) && false !== strpos( $msg, 'claves conocidas' ), '2: el aviso no promete que el espacio sin prefijo quedó vacío: ' . $msg );
// 3 · Siguiente carga, ya con el bloque en vigor desde el arranque: invalida una vez más y queda «done»; luego, nada.
$r = $request( $early4 );
lt_check( 'done' === ( $r['late']['state'] ?? '' ) && preg_grep( '/^lat:\|user_meta:1$/', $r['log'] ) && $now === file_get_contents( $config ), '3: con el bloque en vigor, invalida otra vez lo de este sitio y no toca el archivo: ' . json_encode( $r ) );
$r = $request( $early4 );
lt_check( ! $r['log'] && 0 === $r['stored'] && $now === file_get_contents( $config ), '3: después, nada (ni invalidar ni escribir el registro): ' . json_encode( $r ) );

// 4 · Con borrado por grupo: el espacio con prefijo propio se vacía por grupo; el que no tiene prefijo, sólo clave por clave.
$reset( $lat );
$r = $request( array( 'LT_LATE' => $late4, 'LT_GROUPS' => '1' ) );
lt_check( 'moved' === ( $r['late']['state'] ?? '' ) && preg_grep( '/^GROUP:lat:\|user_meta$/', $r['log'] ) && ! preg_grep( '/^GROUP:\(sin prefijo\)/', $r['log'] ) && preg_grep( '/^\(sin prefijo\)\|user_meta:1$/', $r['log'] ), '4: sin prefijo, nunca por grupo (puede ser el espacio de otros sitios): ' . json_encode( $r['log'] ) );
lt_check( isset( $cache()['vecino:options:alloptions'] ), '4: lo de otro sitio sigue.' );

// 5 · El cron termina lo que quedó: con el bloque en vigor, «done».
$reset( $lat );
$request( array( 'LT_LATE' => $late4 ) );
$r = $request( $early4 + array( 'LT_CRON' => '1', 'LT_ADMIN' => '0' ) );
lt_check( 'done' === ( $r['late']['state'] ?? '' ), '5: el cron deja «done» con el bloque en vigor: ' . json_encode( $r['late'] ) );
// …pero el cron nunca mueve nada.
$reset( $lat );
$r = $request( array( 'LT_LATE' => $late4, 'LT_CRON' => '1', 'LT_ADMIN' => '0' ) );
lt_check( $lat === file_get_contents( $config ) && ! $r['log'], '5: el cron no edita wp-config.php: ' . json_encode( $r ) );

// 6 · Sin «That's all», con CRLF y con la etiqueta de cierre al final: antes del require.
$crlf = str_replace( "\n", "\r\n", "<?php\ndefine( 'DB_NAME', 'lat_db' );\n\$table_prefix = 'wp_';\nif ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );\nrequire_once( ABSPATH . 'wp-settings.php' );\ndefined( 'WP_REDIS_PREFIX' ) || define( 'WP_REDIS_PREFIX', 'lat:' );\n?>\n" );
$reset( $crlf );
$r   = $request( array( 'LT_LATE' => array( 'WP_REDIS_PREFIX' => 'lat:' ) ) );
$now = (string) file_get_contents( $config );
lt_check( 'moved' === ( $r['late']['state'] ?? '' ) && $lint( $now ) && strpos( $now, $mark ) < strpos( $now, "require_once( ABSPATH" ) && false === strpos( str_replace( "\r\n", '', $now ), "\n" ) && array( 'WP_REDIS_PREFIX' => 'lat:' ) === $boot(), '6: sin «That\'s all», con CRLF, con la forma defined() || define() y con ?>: ' . json_encode( array( $r['late'], $now ) ) );

// 7 · Un valor que usa ABSPATH (definida después de «That's all»): va justo antes del require.
$reset( $head . "define( 'WP_CACHE_KEY_SALT', md5( ABSPATH ) . ':' );\n" );
$r   = $request( array( 'LT_LATE' => array( 'WP_CACHE_KEY_SALT' => 'x:' ) ) );
$now = (string) file_get_contents( $config );
lt_check( 'moved' === ( $r['late']['state'] ?? '' ) && strpos( $now, "define( 'ABSPATH'" ) < strpos( $now, $mark ) && strpos( $now, $mark ) < strpos( $now, $req ) && array( 'WP_CACHE_KEY_SALT' => md5( $base . '/wp/' ) . ':' ) === $boot(), '7: un valor con ABSPATH va después de su definición: ' . json_encode( array( $r['late'], $boot(), $now ) ) );

// 7b · Un valor que usa una constante definida dentro de una condición: arriba de «That's all» podría faltar, así que va
// justo antes del require (donde ve lo mismo que en su sitio original); con `defined() || define()`, arriba.
$reset( str_replace( "/* That's all", "if ( true ) {\n\tdefine( 'MI_PREFIJO', 'a:' );\n}\n/* That's all", $head ) . "define( 'WP_REDIS_PREFIX', MI_PREFIJO );\n" );
$r   = $request( array( 'LT_LATE' => array( 'WP_REDIS_PREFIX' => 'a:' ) ) );
$now = (string) file_get_contents( $config );
lt_check( 'moved' === ( $r['late']['state'] ?? '' ) && strpos( $now, "/* That's all" ) < strpos( $now, $mark ) && strpos( $now, $mark ) < strpos( $now, $req ) && array( 'WP_REDIS_PREFIX' => 'a:' ) === $boot(), '7b: con una constante condicional, justo antes del require: ' . json_encode( array( $r['late'], $now ) ) );
$reset( str_replace( "/* That's all", "defined( 'MI_PREFIJO' ) || define( 'MI_PREFIJO', 'a:' );\n/* That's all", $head ) . "define( 'WP_REDIS_PREFIX', MI_PREFIJO );\n" );
$r   = $request( array( 'LT_LATE' => array( 'WP_REDIS_PREFIX' => 'a:' ) ) );
$now = (string) file_get_contents( $config );
lt_check( 'moved' === ( $r['late']['state'] ?? '' ) && strpos( $now, $mark ) < strpos( $now, "/* That's all" ) && array( 'WP_REDIS_PREFIX' => 'a:' ) === $boot(), '7b: con defined() || define(), antes de «That\'s all»: ' . json_encode( array( $r['late'], $now ) ) );

// 8 · Con la sal de DIGITALÍSIMO ya puesta: el bloque nuevo va después de ella (mismo orden que antes).
$salt = "/* DIGITALÍSIMO: sal propia de la caché de objetos */\ndefined( 'WP_CACHE_KEY_SALT' ) || define( 'WP_CACHE_KEY_SALT', 'dgs_0123456789ab:' );\ndefined( 'WP_REDIS_PREFIX' ) || define( 'WP_REDIS_PREFIX', WP_CACHE_KEY_SALT );\n/* Fin de DIGITALÍSIMO: si se quita, hay que vaciar la caché de objetos de este sitio */\n\n";
$reset( str_replace( "/* That's all", $salt . "/* That's all", $head ) . "define( 'WP_REDIS_IGBINARY', true );\ndefine( 'WP_REDIS_PREFIX', 'otro:' );\n" );
$r   = $request( array( 'LT_EARLY' => array( 'WP_CACHE_KEY_SALT' => 'dgs_0123456789ab:', 'WP_REDIS_PREFIX' => 'dgs_0123456789ab:' ), 'LT_LATE' => array( 'WP_REDIS_IGBINARY' => true ) ) );
$now = (string) file_get_contents( $config );
lt_check( 'moved' === ( $r['late']['state'] ?? '' ) && array( 'WP_REDIS_IGBINARY' ) === ( $r['late']['names'] ?? null ) && strpos( $now, 'Fin de DIGITALÍSIMO: si se quita' ) < strpos( $now, $mark ) && false !== strpos( substr( $now, strpos( $now, $req ) ), "define( 'WP_REDIS_PREFIX', 'otro:' );" ), '8: va después de la sal; una tardía ya definida antes (WP_REDIS_PREFIX) se queda donde está: ' . json_encode( array( $r['late'], $now ) ) );

// 9 · Lo que no se mueve solo: nada se toca (ni el archivo ni la caché) y el aviso dice qué hacer.
$prefix = array( 'WP_REDIS_PREFIX' => 'lat:' );
$stuck  = array(
	'condición'     => array( "if ( ! defined( 'WP_REDIS_PREFIX' ) ) {\n\tdefine( 'WP_REDIS_PREFIX', 'lat:' );\n}\n", $prefix ),
	'if sin llaves' => array( "if ( true ) define( 'WP_REDIS_PREFIX', 'lat:' );\n", $prefix ),
	'función'       => array( "define( 'WP_REDIS_PREFIX', home_url() );\n", $prefix ),
	'variable'      => array( "\$p = 'lat:';\ndefine( 'WP_REDIS_PREFIX', \$p );\n", $prefix ),
	'misma línea'   => array( "define( 'WP_REDIS_PREFIX', 'lat:' ); define( 'WP_DEBUG_LOG', true );\n", $prefix ),
	'const'         => array( "const WP_REDIS_PREFIX = 'lat:';\n", $prefix ),
	'constante de WordPress' => array( "define( 'WP_CACHE_KEY_SALT', WP_CONTENT_DIR . ':' );\n", array( 'WP_CACHE_KEY_SALT' => 'x:' ) ),
);
// Una constante de clase sólo se mueve si es de Redis, RedisCluster o Memcached y la extensión está cargada.
$stuck['clase desconocida'] = array( "define( 'WP_REDIS_SERIALIZER', Otra::SERIALIZER );\n", array( 'WP_REDIS_SERIALIZER' => 2 ) );
if ( ! class_exists( 'Redis', false ) ) $stuck['Redis sin la extensión'] = array( "define( 'WP_REDIS_SERIALIZER', Redis::SERIALIZER_IGBINARY );\n", array( 'WP_REDIS_SERIALIZER' => 2 ) );
foreach ( $stuck as $label => list( $tail, $consts ) ) {
	$reset( $head . $tail );
	$r = $request( array( 'LT_LATE' => $consts ) );
	lt_check( in_array( $r['late']['state'] ?? '', array( 'stuck', 'manual' ), true ) && $head . $tail === file_get_contents( $config ) && ! glob( $base . '/privado/*' ) && ! $r['log'], "9 ({$label}): no se toca nada: " . json_encode( $r ) );
	lt_check( 'stuck' === ( $r['status']['state'] ?? '' ) && false !== strpos( (string) ( $r['status']['message'] ?? '' ), 'Qué hacer' ) && false !== strpos( (string) ( $r['status']['message'] ?? '' ), "That's all, stop editing" ) && 'recommended' === ( $r['health']['status'] ?? '' ), "9 ({$label}): el aviso y «Salud del sitio» dicen qué hacer: " . json_encode( array( $r['status'], $r['health'] ) ) );
}
// La misma situación en la carga siguiente no vuelve a escribir el registro.
$r = $request( array( 'LT_LATE' => array( 'WP_REDIS_SERIALIZER' => 2 ) ) ); // El último caso de la lista.
lt_check( 0 === $r['stored'] && ! $r['log'], '9: la siguiente carga no repite el registro: ' . json_encode( $r ) );

// 10 · Definidas en un archivo incluido después de wp-settings.php: se ven al ejecutar y se avisa (no se puede mover).
$reset( $head . "require_once __DIR__ . '/redis-config.php';\n" );
$r = $request( array( 'LT_LATE' => array( 'WP_REDIS_PREFIX' => 'lat:' ) ) );
lt_check( 'stuck' === ( $r['late']['state'] ?? '' ) && array( 'WP_REDIS_PREFIX' ) === ( $r['late']['names'] ?? null ) && $head . "require_once __DIR__ . '/redis-config.php';\n" === file_get_contents( $config ) && 'stuck' === ( $r['status']['state'] ?? '' ), '10: constantes tardías fuera de lo que se puede mover: aviso sin tocar nada: ' . json_encode( $r ) );

// 11 · wp-config.php sin permiso de escritura, o DISALLOW_FILE_MODS: no se toca y se avisa; tampoco se invalida nada.
$reset( $lat, 0440 );
$r = $request( array( 'LT_LATE' => $late4 ) );
lt_check( 'manual' === ( $r['late']['state'] ?? '' ) && $lat === file_get_contents( $config ) && ! $r['log'] && false !== strpos( (string) ( $r['status']['message'] ?? '' ), 'no puede escribir' ), '11: sin permiso de escritura: ' . json_encode( $r ) );
$reset( $lat );
$r = $request( array( 'LT_LATE' => $late4, 'LT_MODS' => '0' ) );
lt_check( 'manual' === ( $r['late']['state'] ?? '' ) && $lat === file_get_contents( $config ) && ! $r['log'] && false !== strpos( (string) ( $r['status']['message'] ?? '' ), 'DISALLOW_FILE_MODS' ), '11: DISALLOW_FILE_MODS: ' . json_encode( $r ) );

// 12 · La comprobación falla: se repone el original y no se repite mientras el archivo siga igual.
$reset( $lat );
$r = $request( array( 'LT_LATE' => $late4, 'LT_VALID' => '0' ) );
lt_check( 'failed' === ( $r['late']['state'] ?? '' ) && $lat === file_get_contents( $config ) && 0640 === ( fileperms( $config ) & 0777 ) && false !== strpos( (string) ( $r['late']['why'] ?? '' ), 'se repuso el original' ) && 1 === count( glob( $base . '/privado/*' ) ), '12: la comprobación falla → vuelve el original: ' . json_encode( $r['late'] ) );
$r = $request( array( 'LT_LATE' => $late4 ) );
lt_check( 'failed' === ( $r['late']['state'] ?? '' ) && $lat === file_get_contents( $config ) && ! $r['log'], '12: no se repite mientras el archivo siga igual: ' . json_encode( $r ) );

// 13 · Otro proceso cambia wp-config.php mientras se escribe: lo suyo se conserva.
$reset( $lat );
$other = $lat . "define( 'WP_MEMORY_LIMIT', '256M' );\n";
$r     = $request( array( 'LT_LATE' => $late4, 'LT_RACE' => $other ) );
lt_check( 'failed' === ( $r['late']['state'] ?? '' ) && $other === file_get_contents( $config ) && false !== strpos( (string) ( $r['late']['why'] ?? '' ), 'cambió mientras se escribía' ), '13: la escritura de otro proceso se conserva: ' . json_encode( $r['late'] ) );

// 13 · …y si otra carga del escritorio las movió a la vez, lo suyo vale.
$reset( $lat );
$moved = str_replace( "/* That's all", $mark . "\ndefine( 'WP_REDIS_PREFIX', 'lat:' );\ndefine( 'WP_REDIS_IGBINARY', true ); // serializador\ndefine( 'WP_REDIS_CLIENT', 'phpredis' );\ndefine( 'WP_REDIS_CONFIG', array(\n\t'timeout'  => 1,\n\t'database' => 0,\n) );\n/* Fin de DIGITALÍSIMO: constantes de la caché de objetos */\n\n/* That's all", $head );
$r     = $request( array( 'LT_LATE' => $late4, 'LT_RACE' => $moved ) );
lt_check( 'moved' === ( $r['late']['state'] ?? '' ) && $moved === file_get_contents( $config ), '13: movidas a la vez por otra carga: queda «moved» y el archivo de la otra: ' . json_encode( $r['late'] ) );

// 14 · Sin tiempo para invalidar antes: no se mueve todavía; la carga siguiente sigue donde quedó y termina.
$reset( $lat );
$r = $request( array( 'LT_LATE' => $late4, 'LT_BUDGET' => '0' ) );
lt_check( 'waiting' === ( $r['late']['state'] ?? '' ) && $lat === file_get_contents( $config ), '14: sin terminar de invalidar, no se mueve: ' . json_encode( $r['late'] ) );
$r = $request( array( 'LT_LATE' => $late4 ) );
lt_check( 'moved' === ( $r['late']['state'] ?? '' ) && $moved2 === $boot(), '14: la carga siguiente termina y mueve: ' . json_encode( $r['late'] ) );

// 15 · Nada que hacer: sin constantes tardías, comentadas, sin caché persistente o sin permiso.
foreach ( array(
	'sin tardías' => array( $head . "define( 'WP_MEMORY_LIMIT', '256M' );\n", array( 'LT_LATE' => array() ) ),
	'comentadas'  => array( $head . "// define( 'WP_REDIS_PREFIX', 'lat:' );\n/* define( 'WP_REDIS_HOST', 'x' ); */\n", array( 'LT_LATE' => array() ) ),
	'ya antes'    => array( str_replace( '$table_prefix', "define( 'WP_REDIS_PREFIX', 'lat:' );\n\$table_prefix", $head ) . "define( 'WP_REDIS_PREFIX', 'otro:' );\n", array( 'LT_EARLY' => $prefix, 'LT_LATE' => array() ) ),
	'sin caché'   => array( $lat, array( 'LT_EXT' => '0' ) ),
	'sin permiso' => array( $lat, array( 'LT_CAP' => '0' ) ),
	'portada'     => array( $lat, array( 'LT_ADMIN' => '0' ) ),
	'ajax/cron'   => array( $lat, array( 'LT_CRON' => '1' ) ),
) as $label => list( $contents, $env ) ) {
	$reset( $contents );
	$r = $request( $env + array( 'LT_LATE' => $late4 ) );
	lt_check( $contents === file_get_contents( $config ) && ! $r['log'] && ! glob( $base . '/privado/*' ) && ! in_array( $r['late']['state'] ?? '', array( 'moved', 'stuck', 'manual', 'failed', 'waiting' ), true ), "15 ({$label}): no se toca nada: " . json_encode( $r ) );
}

// 16 · Si se repone el archivo de antes (las constantes vuelven a quedar tarde), se arregla otra vez.
$reset( $lat );
$request( array( 'LT_LATE' => $late4 ) );
$request( $early4 );
file_put_contents( $config, $lat );
clearstatcache();
$r = $request( array( 'LT_LATE' => $late4 ) );
lt_check( 'moved' === ( $r['late']['state'] ?? '' ) && $moved2 === $boot(), '16: repuesto el archivo de antes, se vuelven a mover: ' . json_encode( $r['late'] ) );

// 17 · En una red: el registro es de la red y se pide manage_network.
$reset( $lat );
$r = $request( array( 'LT_LATE' => $late4, 'LT_MULTI' => '1' ) );
$db = (array) json_decode( (string) @file_get_contents( $base . '/db.json' ), true );
lt_check( 'moved' === ( $r['late']['state'] ?? '' ) && isset( $db['meta']['digitalisimo_tools_cache_late'] ) && ! isset( $db['options']['digitalisimo_tools_cache_late'] ), '17: en una red, el registro va en la red: ' . json_encode( $db ) );

// 18 · Con la sal también en marcha (WP_REDIS_IGBINARY tarde y sin prefijo): los dos bloques, PHP válido y ambos a tiempo.
$reset( $head . "define( 'WP_REDIS_IGBINARY', true );\n" );
$r   = $request( array( 'LT_LATE' => array( 'WP_REDIS_IGBINARY' => true ), 'LT_SALT' => '1' ) );
$now = (string) file_get_contents( $config );
$got = $boot();
lt_check( 'moved' === ( $r['late']['state'] ?? '' ) && $lint( $now ) && 1 === substr_count( $now, $mark ) && 1 === substr_count( $now, '/* DIGITALÍSIMO: sal propia' ) && is_array( $got ) && isset( $got['WP_REDIS_IGBINARY'], $got['WP_CACHE_KEY_SALT'], $got['WP_REDIS_PREFIX'] ), '18: la sal y las constantes movidas conviven: ' . json_encode( array( $r['late'], $got, $now ) ) );
// Los ganchos: init y admin_init en 0, antes de la sal (admin_init 1).
lt_check( 0 === ( $r['hooks']['init:late_start'] ?? null ) && 0 === ( $r['hooks']['admin_init:late_finish'] ?? null ) && 1 === ( $r['hooks']['admin_init:admin'] ?? null ), '18: ganchos de las constantes tardías: ' . json_encode( $r['hooks'] ) );

// 19 · Ya definida al arrancar (un archivo incluido antes del require, un mu-plugin, auto_prepend_file): no se mueve ni
// se cuenta; tampoco se pone nada por encima de ese archivo incluido.
file_put_contents( $base . '/wp/redis.php', "<?php\ndefined( 'WP_REDIS_PREFIX' ) || define( 'WP_REDIS_PREFIX', 'a:' );\n" );
$inc = str_replace( "if ( ! defined( 'ABSPATH' ) ) {", "require_once __DIR__ . '/redis.php';\nif ( ! defined( 'ABSPATH' ) ) {", $head ) . "defined( 'WP_REDIS_PREFIX' ) || define( 'WP_REDIS_PREFIX', 'b:' );\ndefine( 'WP_REDIS_IGBINARY', true );\n";
$reset( $inc );
$r   = $request( array( 'LT_EARLY' => array( 'WP_REDIS_PREFIX' => 'a:' ), 'LT_LATE' => array( 'WP_REDIS_IGBINARY' => true ) ) );
$now = (string) file_get_contents( $config );
lt_check( 'moved' === ( $r['late']['state'] ?? '' ) && array( 'WP_REDIS_IGBINARY' ) === ( $r['late']['names'] ?? null ) && array( 'WP_REDIS_PREFIX' => 'a:', 'WP_REDIS_IGBINARY' => true ) === $boot() && strpos( $now, "require_once __DIR__ . '/redis.php';" ) < strpos( $now, $mark ) && false !== strpos( substr( $now, strpos( $now, $req ) ), "'b:'" ), '19: con el prefijo ya definido al arrancar, sigue el de antes («a:»); sólo se mueve el serializador, después del include: ' . json_encode( array( $r['late'], $boot(), $now ) ) );
$reset( $head . "define( 'WP_REDIS_PREFIX', 'b:' );\n" );
$r = $request( array( 'LT_EARLY' => array( 'WP_REDIS_PREFIX' => 'a:' ) ) );
lt_check( $head . "define( 'WP_REDIS_PREFIX', 'b:' );\n" === file_get_contents( $config ) && ! $r['log'] && ! in_array( $r['late']['state'] ?? '', array( 'moved', 'waiting' ), true ), '19: definida antes por auto_prepend o un mu-plugin: nada que mover: ' . json_encode( $r ) );
$r = $request( array( 'LT_EARLY' => array( 'WP_REDIS_PREFIX' => 'a:' ) ) );
lt_check( 0 === $r['stored'] && ! $r['log'], '19: y la carga siguiente no vuelve a leer ni a guardar: ' . json_encode( $r ) );

// 20 · Sólo constantes de la conexión tarde: nada se mueve; aviso con lo que hay que hacer.
$conn = $head . "define( 'WP_REDIS_HOST', 'redis.internal' );\ndefine( 'WP_REDIS_GRACEFUL', false );\n";
$reset( $conn );
$r = $request( array( 'LT_LATE' => array( 'WP_REDIS_HOST' => 'redis.internal' ) ) );
$msg = (string) ( $r['status']['message'] ?? '' );
lt_check( $conn === file_get_contents( $config ) && ! $r['log'] && ! $r['loop'] && 'stuck' === ( $r['status']['state'] ?? '' ) && false !== strpos( $msg, 'WP_REDIS_HOST' ) && false !== strpos( $msg, 'conexión' ), '20: la conexión no se mueve sola: ' . json_encode( $r ) );
$r = $request( array( 'LT_LATE' => array( 'WP_REDIS_HOST' => 'redis.internal' ) ) );
lt_check( 0 === $r['stored'] && ! $r['log'], '20: la carga siguiente no repite el registro: ' . json_encode( $r ) );

// 21 · La petición de prueba al propio sitio: si falla después de escribir, vuelve el original; si ya fallaba antes, no
// se toca nada (no se puede comprobar).
$reset( $lat );
$r = $request( array( 'LT_LATE' => $late4, 'LT_LOOP' => 'fail-after' ) );
lt_check( 'failed' === ( $r['late']['state'] ?? '' ) && $lat === file_get_contents( $config ) && false !== strpos( (string) ( $r['late']['why'] ?? '' ), 'petición de prueba' ), '21: el sitio no responde con el cambio: vuelve el original: ' . json_encode( $r['late'] ) );
$reset( $lat );
$r = $request( array( 'LT_LATE' => $late4, 'LT_LOOP' => 'fail' ) );
lt_check( 'manual' === ( $r['late']['state'] ?? '' ) && $lat === file_get_contents( $config ) && ! glob( $base . '/privado/*' ) && ! $r['log'], '21: sin poder comprobar el sitio antes, no se toca nada: ' . json_encode( $r ) );

// 22 · Interruptor: DIGITALISIMO_CACHE_LATE_DISABLE.
$reset( $lat );
$r = $request( array( 'LT_EARLY' => array( 'DIGITALISIMO_CACHE_LATE_DISABLE' => true ), 'LT_LATE' => $late4 ) );
lt_check( $lat === file_get_contents( $config ) && ! $r['log'] && ! $r['loop'] && array() === $r['late'], '22: con DIGITALISIMO_CACHE_LATE_DISABLE no se hace nada: ' . json_encode( $r ) );

// 23 · Sólo las 3 copias más recientes de este mecanismo (con credenciales: no se acumulan).
$reset( $lat );
for ( $i = 1; $i <= 5; $i++ ) {
	file_put_contents( $config, $lat . "// vuelta {$i}\n" );
	clearstatcache();
	@unlink( $base . '/db.json' );
	$request( array( 'LT_LATE' => $late4 ) );
}
$copies = glob( $base . '/privado/wp-config-antes-de-mover-la-cache-*.php' );
$last   = array_filter( $copies, function ( $f ) { return false !== strpos( (string) file_get_contents( $f ), '// vuelta 5' ); } );
lt_check( 3 === count( $copies ) && 1 === count( $last ), '23: quedan las 3 copias más recientes (con la última): ' . json_encode( array_map( 'basename', $copies ) ) );

// 24 · Si otra carga dejó «moved» mientras ésta invalidaba, el registro no vuelve a «waiting».
$reset( $lat );
$r = $request( array( 'LT_LATE' => $late4, 'LT_BUDGET' => '0', 'LT_CAS' => '1' ) );
lt_check( 'moved' === ( $r['late']['state'] ?? '' ), '24: el registro no pasa de «moved» a «waiting»: ' . json_encode( $r['late'] ) );

foreach ( glob( $base . '/{,*/,*/*/}*', GLOB_BRACE ) as $f ) if ( is_file( $f ) ) { @chmod( $f, 0640 ); @unlink( $f ); }
foreach ( array( '/wp/wp-content', '/wp', '/privado', '' ) as $d ) @rmdir( $base . $d );
if ( $problems ) {
	foreach ( $problems as $p ) echo "FALLA: {$p}\n";
	exit( 1 );
}
echo "OK tools-cache-late (PHP " . PHP_VERSION . ")\n";
