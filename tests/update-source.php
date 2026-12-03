<?php
/**
 * Origen privado de las actualizaciones (D-0038, docs/ACTUALIZACIONES-PRIVADAS.md): `Digitalisimo_Update_Source`
 * desvía al servidor propio las mismas direcciones de las Releases que piden los actualizadores, catálogos e
 * instaladores, con la clave del sitio, y sólo acepta lo que la firma Ed25519 de la Release respalda.
 *  1. Copia idéntica en los ocho plugins y en el instalador de Elements; gana la de VERSION más alta, al cargar los plugins.
 *  2. Apagado por omisión: sin la dirección del servidor (constante u opción de red que se activa tras el despliegue)
 *     nada se desvía, ni en el cron.
 *  3. Toda dirección de Releases que pide el código de los plugins y del tema se desvía (y nada más del repositorio).
 *  4. Sin clave, en una pantalla: sigue a GitHub y programa el registro; en el cron se registra en el acto; el registro
 *     lleva la ruta de WordPress (subcarpetas); el reto sólo se responde con un registro pendiente.
 *  5. Con clave: el índice y el ZIP salen del servidor sólo si su SHA-256 está en el archivo de firmas de su Release y la
 *     firma verifica con la clave pública; un ZIP alterado, una Release sin firmar, otra clave u otra etiqueta no valen.
 *  6. Servidor caído, sin firma de servidor, clave rechazada, revocado: en la transición sigue a GitHub; en la fase
 *     «privado» (segunda pasada) devuelve un error y nunca consulta GitHub.
 *  7. «Registrar ahora» (POST con nonce y permiso) registra aunque WP-Cron esté apagado (pasada «privado»).
 *  8. Clave manual (DIGITALISIMO_UPDATES_KEY, tercera pasada): sin registro.
 */
$pass  = in_array( 'privado', $argv, true ) ? 'privado' : ( in_array( 'manual', $argv, true ) ? 'manual' : 'transicion' );
$phase = 'privado' === $pass ? 'privado' : 'transicion';
define( 'ABSPATH', __DIR__ . '/' );
define( 'WPINC', 'wp-includes' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
if ( 'privado' === $pass ) { define( 'DIGITALISIMO_UPDATES_PHASE', 'privado' ); define( 'DISABLE_WP_CRON', true ); }
if ( 'manual' === $pass ) define( 'DIGITALISIMO_UPDATES_KEY', str_repeat( 'M', 43 ) );
if ( ! function_exists( 'sodium_crypto_sign_keypair' ) ) { fwrite( STDERR, "FALLA: PHP sin sodium\n" ); exit( 1 ); }
// Par de claves de prueba: la pública reemplaza a la embebida (constante de pruebas); la privada firma las Releases simuladas.
$GLOBALS['pair'] = sodium_crypto_sign_keypair();
define( 'DIGITALISIMO_UPDATES_PUBLIC_KEY', base64_encode( sodium_crypto_sign_publickey( $GLOBALS['pair'] ) ) );

class WP_Error { public $code; public $message; public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; } public function get_error_code() { return $this->code; } public function get_error_message() { return $this->message; } }
class Died extends Exception {} class Redirected extends Exception {}
$GLOBALS['filters'] = array(); $GLOBALS['actions'] = array(); $GLOBALS['t'] = array(); $GLOBALS['o'] = array(); $GLOBALS['ttl'] = array();
$GLOBALS['requests'] = array(); $GLOBALS['responses'] = array(); $GLOBALS['scheduled'] = array(); $GLOBALS['can'] = true;
function add_filter( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['filters'][ $hook ][] = array( $cb, $prio ); }
function add_action( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['actions'][ $hook ][] = array( $cb, $prio ); }
function did_action( $hook ) { return 0; }
function get_site_transient( $k ) { return $GLOBALS['t'][ $k ] ?? false; }
function set_site_transient( $k, $v, $ttl = 0 ) { $GLOBALS['t'][ $k ] = $v; $GLOBALS['ttl'][ $k ] = $ttl; return true; }
function delete_site_transient( $k ) { unset( $GLOBALS['t'][ $k ] ); return true; }
function get_site_option( $k, $d = false ) { return $GLOBALS['o'][ $k ] ?? $d; }
function update_site_option( $k, $v ) { $GLOBALS['o'][ $k ] = $v; return true; }
function delete_site_option( $k ) { unset( $GLOBALS['o'][ $k ] ); return true; }
function is_multisite() { return false; }
function home_url( $p = '' ) { return rtrim( $GLOBALS['home'], '/' ) . $p; }
function network_home_url( $p = '' ) { return home_url( $p ); }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function wp_doing_cron() { return $GLOBALS['cron']; }
function is_admin() { return $GLOBALS['admin']; }
function wp_next_scheduled( $hook ) { return in_array( $hook, $GLOBALS['scheduled'], true ) ? time() : false; }
function wp_schedule_single_event( $time, $hook ) { $GLOBALS['scheduled'][] = $hook; return true; }
function wp_generate_password( $length = 12, $special = true, $extra = false ) { return substr( str_repeat( 'Tok3nDePrueba', 10 ), 0, $length ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function wp_unslash( $v ) { return $v; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); } function esc_attr( $t ) { return esc_html( $t ); } function esc_url( $u ) { return esc_html( $u ); }
function admin_url( $p = '' ) { return 'https://www.cliente.mx/wp-admin/' . $p; } function network_admin_url( $p = '' ) { return admin_url( 'network/' . $p ); } function is_network_admin() { return false; }
function wp_nonce_field( $action ) { return '<input type="hidden" name="_wpnonce" value="nonce-' . md5( $action ) . '">'; }
function check_admin_referer( $action ) { if ( ( $_POST['_wpnonce'] ?? '' ) !== 'nonce-' . md5( $action ) ) throw new Died( 'nonce' ); return 1; }
function current_user_can( $cap ) { return $GLOBALS['can']; }
function wp_die( $m = '' ) { throw new Died( (string) $m ); } function wp_safe_redirect( $u ) { throw new Redirected( $u ); } function wp_get_referer() { return false; }
function add_query_arg( $k, $v, $u ) { return $u . ( false === strpos( $u, '?' ) ? '?' : '&' ) . $k . '=' . $v; }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_remote_retrieve_header( $r, $h ) { foreach ( (array) ( $r['headers'] ?? array() ) as $k => $v ) if ( strtolower( $k ) === strtolower( $h ) ) return $v; return ''; }
function wp_remote_retrieve_response_code( $r ) { return $r['response']['code'] ?? ''; }
function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; }
/** Servidor simulado: cola de respuestas; con `stream`, escribe el cuerpo en el archivo pedido, como WordPress. */
function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['requests'][] = array( 'url' => $url, 'args' => $args );
	$response = array_shift( $GLOBALS['responses'] ) ?? new WP_Error( 'http_request_failed', 'sin respuesta' );
	if ( ! empty( $args['stream'] ) && is_array( $response ) ) { file_put_contents( $args['filename'], $response['body'] ); $response['body'] = ''; }
	return $response;
}
function wp_remote_get( $url, $args = array() ) { $args['method'] = 'GET'; return wp_remote_request( $url, $args ); }
function wp_remote_post( $url, $args = array() ) { $args['method'] = 'POST'; return wp_remote_request( $url, $args ); }
function signed( $code, $body = '', $reason = '' ) { $h = array( 'X-Digitalisimo-Update-Server' => '1' ); if ( $reason ) $h['X-Digitalisimo-Reason'] = $reason; return array( 'headers' => $h, 'response' => array( 'code' => $code ), 'body' => $body ); }
/** Archivo de firmas de una Release (como scripts/sign-release.mjs), firmado con la clave privada dada. */
function firmas( $tag, $files, $secret = null, $repo = 'danbutanda/digitalisimo-plugin' ) {
	$hashes = array(); foreach ( $files as $name => $body ) $hashes[ $name ] = hash( 'sha256', $body );
	$payload = json_encode( array( 'version' => 1, 'repo' => $repo, 'tag' => $tag, 'files' => $hashes ) );
	$sig = sodium_crypto_sign_detached( $payload, $secret ?? sodium_crypto_sign_secretkey( $GLOBALS['pair'] ) );
	return signed( 200, json_encode( array( 'version' => 1, 'payload' => base64_encode( $payload ), 'signature' => base64_encode( $sig ) ) ) );
}
function digi_check( $ok, $message ) { if ( ! $ok ) { fwrite( STDERR, 'FALLA (' . $GLOBALS['pass'] . '): ' . $message . "\n" ); exit( 1 ); } }
const SERVER = 'https://actualizaciones.digitalisimo.net';
function reset_state( $server = true ) { $GLOBALS['t'] = array(); $GLOBALS['o'] = $server ? array( 'digitalisimo_update_server' => SERVER ) : array(); $GLOBALS['requests'] = array(); $GLOBALS['responses'] = array(); $GLOBALS['scheduled'] = array(); $GLOBALS['cron'] = false; $GLOBALS['admin'] = false; $GLOBALS['pagenow'] = 'index.php'; $GLOBALS['home'] = 'https://www.cliente.mx/'; $GLOBALS['can'] = true; $_SERVER['REQUEST_METHOD'] = 'GET'; $_POST = array(); }
reset_state();

$root = dirname( __DIR__ );
// ── 1. Copias idénticas; gana la de VERSION más alta ─────────────────────────────────────────────────────────────
$copies = array(
	'digitalisimo-seo/includes/class-digitalisimo-update-source.php'       => 'digitalisimo-seo/digitalisimo-integrations.php',
	'digitalisimo-ia-tools/includes/class-digitalisimo-update-source.php'  => 'digitalisimo-ia-tools/digitalisimo-chatbot.php',
	'digitalisimo-hosting/includes/class-digitalisimo-update-source.php'   => 'digitalisimo-hosting/digitalisimo-hosting.php',
	'digitalisimo-backups/includes/class-digitalisimo-update-source.php'   => 'digitalisimo-backups/digitalisimo-backups.php',
	'digitalisimo-tools/includes/class-digitalisimo-update-source.php'     => 'digitalisimo-tools/digitalisimo-tools.php',
	'digitalisimo-elements/digitalisimo-update-source.php'                 => 'digitalisimo-elements/pro-elements.php',
	'digitalisimo-migration/includes/class-digitalisimo-update-source.php' => 'digitalisimo-migration/digitalisimo-migration.php',
	'digitalisimo-store/includes/class-digitalisimo-update-source.php'     => 'digitalisimo-store/digitalisimo-store.php',
	'digitalisimo-security/includes/class-digitalisimo-update-source.php'  => 'digitalisimo-security/digitalisimo-security.php',
	'digitalisimo-elements-installer/class-digitalisimo-update-source.php' => 'digitalisimo-elements-installer/digitalisimo-elements-installer.php',
);
$hashes = array();
foreach ( $copies as $copy => $main ) {
	digi_check( is_readable( "$root/$copy" ), "Falta la copia $copy" );
	$hashes[ md5_file( "$root/$copy" ) ] = true;
	$source = file_get_contents( "$root/$main" );
	digi_check( (bool) preg_match( "#require_once [^;]*'/?" . preg_quote( 'includes' === basename( dirname( $copy ) ) ? 'includes/' . basename( $copy ) : basename( $copy ), '#' ) . "'#", $source ), "$main debe cargar su copia ($copy)" );
}
digi_check( 1 === count( $hashes ), 'Las diez copias de class-digitalisimo-update-source.php deben ser idénticas' );
$text = file_get_contents( "$root/digitalisimo-tools/includes/class-digitalisimo-update-source.php" );
digi_check( preg_match( "/\\\$GLOBALS\['digitalisimo_update_source_files'\]\[ __FILE__ \] = '([0-9.]+)';/", $text, $declared ) && preg_match( "/const VERSION\s*=\s*'([0-9.]+)';/", $text, $const ) && $declared[1] === $const[1], 'La versión con que se anota cada copia es la de su VERSION' );
foreach ( array_keys( $copies ) as $copy ) require_once "$root/$copy";
digi_check( ! class_exists( 'Digitalisimo_Update_Source', false ), 'Ninguna copia declara la clase al cargarse: se elige al cargar los plugins' );
digi_check( in_array( array( 'digitalisimo_update_source_boot', -10000 ), $GLOBALS['actions']['plugins_loaded'] ?? array(), true ), 'La elección corre en plugins_loaded, antes que nada' );
// Una copia más nueva (un plugin actualizado) gana aunque cargue después.
$newer = sys_get_temp_dir() . '/digi-update-source-' . getmypid() . '.php';
file_put_contents( $newer, str_replace( array( "] = '" . $const[1] . "';", "const VERSION       = '" . $const[1] . "';" ), array( "] = '9.9.9';", "const VERSION       = '9.9.9';" ), $text ) );
register_shutdown_function( function () use ( $newer ) { @unlink( $newer ); } );
require $newer;
digitalisimo_update_source_boot();
$S = 'Digitalisimo_Update_Source';
digi_check( '9.9.9' === $S::VERSION && realpath( $newer ) === realpath( ( new ReflectionClass( $S ) )->getFileName() ), 'Gana la copia de VERSION más alta, no la primera que carga' );
digitalisimo_update_source_boot();
digi_check( 1 === count( $GLOBALS['filters']['pre_http_request'] ?? array() ) && 1 === count( $GLOBALS['actions'][ $S::HOOK ] ?? array() ) && 1 === count( $GLOBALS['actions']['http_api_curl'] ?? array() ), 'Los ganchos se registran una sola vez' );
digi_check( 'transicion' === $S::PHASE && '' === $S::SERVER, 'Hoy: fase de transición y el servidor APAGADO por omisión' );
digi_check( $phase === $S::phase(), 'La fase se puede fijar con DIGITALISIMO_UPDATES_PHASE' );

// ── 2. Apagado por omisión ───────────────────────────────────────────────────────────────────────────────────────
$repo = 'https://github.com/danbutanda/digitalisimo-plugin/releases/';
$manifest_url = $repo . 'latest/download/digitalisimo-plugins.json';
reset_state( false ); $GLOBALS['cron'] = true;
$off = $S::intercept( false, array(), $manifest_url );
digi_check( array() === $GLOBALS['requests'] && array() === $GLOBALS['scheduled'] && '' === $S::base(), 'Sin dirección del servidor no se consulta, no se registra y no se programa nada, ni en el cron' );
if ( 'privado' === $phase ) digi_check( is_wp_error( $off ), 'Privado sin servidor configurado: error' ); else digi_check( false === $off, 'Transición sin servidor: GitHub como siempre' );
foreach ( array( 'http://actualizaciones.digitalisimo.net', 'https://evil.example/ruta', 'javascript:alert(1)', 'https://' ) as $bad ) { $GLOBALS['o']['digitalisimo_update_server'] = $bad; digi_check( '' === $S::base(), "Dirección inválida ignorada: $bad" ); }
$GLOBALS['o']['digitalisimo_update_server'] = SERVER;
digi_check( SERVER === $S::base(), 'Se activa con la opción de red digitalisimo_update_server (la pone la conversación SERVIDOR tras el despliegue)' );

// ── 3. Qué se desvía ─────────────────────────────────────────────────────────────────────────────────────────────
$map = array(
	$manifest_url                                                    => '/v1/gh/releases/latest/download/digitalisimo-plugins.json',
	$repo . 'download/v2026.12.03.554/digitalisimo-tools-1.0.55.zip' => '/v1/gh/releases/download/v2026.12.03.554/digitalisimo-tools-1.0.55.zip',
	'https://api.github.com/repos/danbutanda/digitalisimo-plugin/releases?per_page=50' => '/v1/gh/api/releases?per_page=50',
	'https://api.github.com/repos/danbutanda/digitalisimo-plugin/releases/latest'      => '/v1/gh/api/releases/latest',
);
foreach ( $map as $from => $to ) digi_check( $to === $S::map( $from ), "Se desvía $from" );
foreach ( array( 'https://github.com/danbutanda/digitalisimo-plugin', $repo . 'tag/v2026.12.03.554', $repo . 'latest', 'https://github.com/otro/digitalisimo-plugin/releases/latest/download/digitalisimo-plugins.json', $repo . 'download/../x/a.zip', $repo . 'download/v1/..', $manifest_url . "\n", 'http://github.com/danbutanda/digitalisimo-plugin/releases/latest/download/digitalisimo-plugins.json', 'https://api.github.com/repos/danbutanda/digitalisimo-plugin/contents/README.md' ) as $url ) digi_check( '' === $S::map( $url ), "No se desvía $url" );
$found = 0;
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	$path = str_replace( '\\', '/', (string) $file );
	if ( ! preg_match( '#/(digitalisimo-(seo|ia-tools|hosting|backups|tools|elements|elements-installer|migration|store|theme))/#', $path ) || '.php' !== substr( $path, -4 ) || false !== strpos( $path, '/elementor/' ) ) continue;
	$src = file_get_contents( $path );
	if ( false === strpos( $src, 'digitalisimo-plugin/releases' ) && false === strpos( $src, "api.github.com/repos/' . self::REPOSITORY" ) ) continue;
	if ( false !== strpos( $src, 'latest/download/digitalisimo-plugins.json' ) ) { $found++; digi_check( '' !== $S::map( $manifest_url ), "$path: índice cubierto" ); }
	if ( false !== strpos( $src, "/releases?per_page=50'" ) ) { $found++; }
	digi_check( ! preg_match( '#digitalisimo-plugin/(archive|zipball|raw)|raw\.githubusercontent\.com/danbutanda#', $src ), "$path: pide al repositorio algo que el servidor privado no sirve" );
}
digi_check( $found >= 15, "Se encontraron las direcciones de Releases de los actualizadores y catálogos ($found)" );

if ( 'manual' === $pass ) {
	// ── 8. Clave manual ──────────────────────────────────────────────────────────────────────────────────────────
	reset_state();
	$body = '{"tag":"v1"}';
	$GLOBALS['responses'] = array( signed( 200, $body ), firmas( 'v1', array( 'digitalisimo-plugins.json' => $body ) ) );
	$out = $S::intercept( false, array(), $manifest_url );
	digi_check( is_array( $out ) && 'Bearer ' . str_repeat( 'M', 43 ) === $GLOBALS['requests'][0]['args']['headers']['Authorization'], 'Con DIGITALISIMO_UPDATES_KEY consulta con esa clave, sin registrarse' );
	exit( 0 );
}

// ── 4. Sin clave; registro (también en subcarpeta); reto ─────────────────────────────────────────────────────────
reset_state();
$out = $S::intercept( false, array( 'timeout' => 3 ), $manifest_url );
if ( 'transicion' === $phase ) digi_check( false === $out, 'Transición sin clave: sigue a GitHub' );
else digi_check( is_wp_error( $out ) && 'digitalisimo_updates_unregistered' === $out->get_error_code(), 'Privado sin clave: error que explica el registro pendiente' );
digi_check( array() === $GLOBALS['requests'] && array( $S::HOOK ) === $GLOBALS['scheduled'], 'Una pantalla no espera al registro: lo programa' );
$pre = array( 'response' => array( 'code' => 200 ) );
digi_check( $pre === $S::intercept( $pre, array(), $manifest_url ), 'Si otro filtro ya respondió, no se toca' );

reset_state(); $GLOBALS['cron'] = true;
$key = str_repeat( 'k', 43 );
$index = '{"tag":"v2026.12.03.600","plugins":{}}';
$GLOBALS['responses'] = array( signed( 200, json_encode( array( 'key' => $key ) ) ), signed( 200, $index ), firmas( 'v2026.12.03.600', array( 'digitalisimo-plugins.json' => $index ) ) );
$out = $S::intercept( false, array( 'timeout' => 10, 'headers' => array( 'Accept' => 'application/json', 'Authorization' => 'Bearer ajeno' ) ), $manifest_url );
$reg = $GLOBALS['requests'][0]; $body = json_decode( $reg['args']['body'], true );
digi_check( SERVER . '/v1/register' === $reg['url'] && 'POST' === $reg['args']['method'] && 0 === $reg['args']['redirection'], 'El registro va por POST al servidor, sin redirecciones' );
digi_check( 'www.cliente.mx' === $body['domain'] && '' === $body['path'] && (bool) preg_match( '/^[A-Za-z0-9]{48}$/', $body['token'] ), 'Con el dominio, la ruta (raíz) y un token de 48 caracteres' );
digi_check( false === get_site_transient( $S::CHALLENGE ), 'El token del reto se borra al terminar el registro' );
digi_check( 'www.cliente.mx' === $GLOBALS['o'][ $S::OPTION ]['domain'] && $key === $GLOBALS['o'][ $S::OPTION ]['key'] && SERVER === $GLOBALS['o'][ $S::OPTION ]['server'], 'La clave queda guardada con su sitio y su servidor' );
$get = $GLOBALS['requests'][1];
digi_check( SERVER . '/v1/gh/releases/latest/download/digitalisimo-plugins.json' === $get['url'] && 'Bearer ' . $key === $get['args']['headers']['Authorization'] && 'www.cliente.mx' === $get['args']['headers']['X-Digitalisimo-Site'], 'Consulta el índice con su clave y su sitio (sin la autorización que traía)' );
digi_check( SERVER . '/v1/gh/releases/latest/download/digitalisimo-firmas.json' === ( $GLOBALS['requests'][2]['url'] ?? '' ), 'Y las firmas de la Release' );
digi_check( is_array( $out ) && $index === $out['body'], 'Índice firmado: se devuelve la respuesta del servidor' );

reset_state(); $GLOBALS['cron'] = true; $GLOBALS['home'] = 'https://cliente.mx/blog/';
$GLOBALS['responses'] = array( signed( 200, json_encode( array( 'key' => $key ) ) ) );
$S::register();
$body = json_decode( $GLOBALS['requests'][0]['args']['body'], true );
digi_check( 'cliente.mx' === $body['domain'] && '/blog' === $body['path'] && 'cliente.mx/blog' === $GLOBALS['o'][ $S::OPTION ]['domain'], 'Un WordPress en una subcarpeta se registra con su ruta' );

$nonce = str_repeat( 'a1', 32 );
digi_check( '' === $S::challenge_answer( $nonce ), 'Sin registro pendiente, el reto no se responde' );
set_site_transient( $S::CHALLENGE, 'TokenPendiente0123456789abcdefghijklmnop' );
digi_check( hash_hmac( 'sha256', $nonce, 'TokenPendiente0123456789abcdefghijklmnop' ) === $S::challenge_answer( $nonce ), 'Con registro pendiente: HMAC-SHA256 del número con el token' );
digi_check( '' === $S::challenge_answer( 'zz' ) && '' === $S::challenge_answer( array( $nonce ) ), 'Un número mal formado no se responde' );

// ── 5. Firmas ────────────────────────────────────────────────────────────────────────────────────────────────────
$fallback = 'transicion' === $phase;
$expect = function ( $out, $code, $message ) use ( $fallback ) {
	if ( $fallback ) digi_check( false === $out, "Transición: $message → sigue a GitHub" );
	else digi_check( is_wp_error( $out ) && 'digitalisimo_updates_' . $code === $out->get_error_code(), "Privado: $message → error $code" );
};
$keyed = function () use ( $S, $key ) { $GLOBALS['t'] = array(); $GLOBALS['requests'] = array(); $GLOBALS['scheduled'] = array(); $GLOBALS['home'] = 'https://www.cliente.mx/'; $GLOBALS['cron'] = false; $GLOBALS['o'][ $S::OPTION ] = array( 'domain' => 'www.cliente.mx', 'key' => $key, 'server' => SERVER, 'at' => 1 ); };
$tag = 'v2026.12.03.554'; $zip_name = 'digitalisimo-tools-1.0.55.zip'; $zip_url = $repo . "download/$tag/$zip_name";
$zip = 'PK' . str_repeat( 'contenido del zip ', 200 );
$tmp = sys_get_temp_dir() . '/digi-descarga-' . getmypid() . '.tmp';
register_shutdown_function( function () use ( $tmp ) { @unlink( $tmp ); } );
$stream = array( 'timeout' => 300, 'stream' => true, 'filename' => $tmp, 'reject_unsafe_urls' => true );

$keyed(); $GLOBALS['responses'] = array( signed( 200, $zip ), firmas( $tag, array( $zip_name => $zip ) ) );
$out = $S::intercept( false, $stream, $zip_url );
digi_check( SERVER . "/v1/gh/releases/download/$tag/$zip_name" === $GLOBALS['requests'][0]['url'] && true === $GLOBALS['requests'][0]['args']['stream'] && $tmp === $GLOBALS['requests'][0]['args']['filename'] && true === $GLOBALS['requests'][0]['args']['reject_unsafe_urls'], 'El ZIP sale del servidor en flujo, al mismo archivo, sin relajar la seguridad' );
digi_check( SERVER . "/v1/gh/releases/download/$tag/digitalisimo-firmas.json" === $GLOBALS['requests'][1]['url'], 'Las firmas de esa misma etiqueta' );
digi_check( is_array( $out ) && $zip === file_get_contents( $tmp ), 'ZIP con su SHA-256 firmado: se instala' );
$GLOBALS['requests'] = array(); $GLOBALS['responses'] = array( signed( 200, $zip ) );
digi_check( is_array( $S::intercept( false, $stream, $zip_url ) ) && 1 === count( $GLOBALS['requests'] ), 'Las firmas de una etiqueta se recuerdan (una sola consulta)' );

$keyed(); $GLOBALS['responses'] = array( signed( 200, $zip . 'alterado' ), firmas( $tag, array( $zip_name => $zip ) ) );
$expect( $S::intercept( false, $stream, $zip_url ), 'unsigned', 'ZIP que no coincide con su SHA-256 firmado' );
$keyed(); $GLOBALS['responses'] = array( signed( 200, $zip ), firmas( $tag, array( $zip_name => $zip ), sodium_crypto_sign_secretkey( sodium_crypto_sign_keypair() ) ) );
$expect( $S::intercept( false, $stream, $zip_url ), 'unsigned', 'firmas hechas con otra clave' );
$keyed(); $GLOBALS['responses'] = array( signed( 200, $zip ), firmas( 'v2026.01.01.1', array( $zip_name => $zip ) ) );
$expect( $S::intercept( false, $stream, $zip_url ), 'unsigned', 'firmas de otra etiqueta' );
$keyed(); $GLOBALS['responses'] = array( signed( 200, $zip ), firmas( $tag, array( $zip_name => $zip ), null, 'otro/repo' ) );
$expect( $S::intercept( false, $stream, $zip_url ), 'unsigned', 'firmas de otro repositorio' );
$keyed(); $GLOBALS['responses'] = array( signed( 200, $zip ), signed( 404, '{"error":"no"}' ) );
$expect( $S::intercept( false, $stream, $zip_url ), 'unsigned', 'Release sin firmar' );
digi_check( false !== get_site_transient( $S::DOWN ) && 3600 === $GLOBALS['ttl'][ $S::DOWN ], 'Sin firma: una hora sin volver a pedirle al servidor' );
digi_check( null === $S::verify_signatures( 'no es json' ) && null === $S::verify_signatures( json_encode( array( 'payload' => 'x', 'signature' => 'y' ) ) ), 'Un archivo de firmas mal formado no verifica' );

// ── 6. Fallas ────────────────────────────────────────────────────────────────────────────────────────────────────
$keyed(); $GLOBALS['responses'] = array( new WP_Error( 'http_request_failed', 'cURL error 28' ) );
$expect( $S::intercept( false, array(), $manifest_url ), 'down', 'servidor caído' );
digi_check( 300 === $GLOBALS['ttl'][ $S::DOWN ], 'Servidor caído: cinco minutos sin volver a intentarlo' );
$GLOBALS['requests'] = array();
$expect( $S::intercept( false, array(), $manifest_url ), 'down', 'durante la espera' );
digi_check( array() === $GLOBALS['requests'], 'Durante la espera no se consulta el servidor' );
$keyed(); $GLOBALS['responses'] = array( array( 'headers' => array(), 'response' => array( 'code' => 200 ), 'body' => '<html>comodín</html>' ) );
$expect( $S::intercept( false, array(), $manifest_url ), 'down', 'respuesta sin la firma del servidor' );
$keyed(); $GLOBALS['responses'] = array( signed( 403, '{"error":"key"}', 'key' ) );
$expect( $S::intercept( false, array(), $manifest_url ), 'unregistered', 'clave rechazada' );
digi_check( ! isset( $GLOBALS['o'][ $S::OPTION ] ) && array( $S::HOOK ) === $GLOBALS['scheduled'], 'Clave rechazada: se olvida y se programa un registro nuevo' );
$keyed(); $GLOBALS['responses'] = array( signed( 403, '{"error":"revoked"}', 'revoked' ) );
$expect( $S::intercept( false, array(), $manifest_url ), 'denied', 'sitio revocado' );
digi_check( 'revoked' === get_site_transient( $S::DENIED ), 'Revocado: se recuerda una hora' );
$keyed(); $GLOBALS['responses'] = array( signed( 403, '{"error":"hosting"}', 'hosting' ) );
$expect( $S::intercept( false, array(), $repo . "download/$tag/digitalisimo-hosting-1.0.45.zip" ), 'rejected', 'ZIP de Hosting a un sitio no marcado' );

reset_state(); $GLOBALS['cron'] = true;
$GLOBALS['responses'] = array( signed( 403, '{"error":"domain"}', 'domain' ) );
$expect( $S::intercept( false, array(), $manifest_url ), 'unregistered', 'registro rechazado' );
digi_check( 'domain' === get_site_transient( $S::DENIED ) && 3600 === $GLOBALS['ttl'][ $S::REGISTER_WAIT ], 'Dominio fuera del hosting: se recuerda y no se reintenta en una hora' );

// ── 7. «Registrar ahora» y catálogos ─────────────────────────────────────────────────────────────────────────────
reset_state();
set_site_transient( $S::REGISTER_WAIT, 1 ); set_site_transient( $S::DENIED, 'domain' );
$GLOBALS['can'] = false; $_POST = array( '_wpnonce' => 'nonce-' . md5( $S::REGISTER_NOW ) );
try { $S::handle_register_now(); digi_check( false, 'Sin permiso no se registra' ); } catch ( Died $d ) { digi_check( array() === $GLOBALS['requests'], 'Sin permiso de administrador: se detiene sin consultar' ); }
$GLOBALS['can'] = true; $_POST = array( '_wpnonce' => 'otro' );
try { $S::handle_register_now(); digi_check( false, 'Sin nonce no se registra' ); } catch ( Died $d ) { digi_check( array() === $GLOBALS['requests'], 'Sin nonce válido: se detiene' ); }
$_POST = array( '_wpnonce' => 'nonce-' . md5( $S::REGISTER_NOW ) );
$GLOBALS['responses'] = array( signed( 200, json_encode( array( 'key' => $key ) ) ) );
try { $S::handle_register_now(); digi_check( false, 'Debe redirigir' ); } catch ( Redirected $r ) { digi_check( false !== strpos( $r->getMessage(), 'digitalisimo_update_registered=1' ), 'Vuelve con el resultado' ); }
digi_check( 1 === count( $GLOBALS['requests'] ) && $key === ( $GLOBALS['o'][ $S::OPTION ]['key'] ?? '' ), '«Registrar ahora» registra en el acto, aunque hubiera una espera o un rechazo anterior' . ( defined( 'DISABLE_WP_CRON' ) ? ' y con WP-Cron apagado' : '' ) );

reset_state();
digi_check( ( 'privado' === $phase ) === $S::catalog_closed(), 'Sin clave, los catálogos se cierran sólo en la fase privada' );
$html = $S::closed_html();
digi_check( false !== strpos( $html, 'hosting de DIGITALÍSIMO' ) && false !== strpos( $html, 'action=' ) && false !== strpos( $html, $S::REGISTER_NOW ) && false !== strpos( $html, 'nonce-' . md5( $S::REGISTER_NOW ) ) && false !== strpos( $html, 'Registrar ahora' ), 'El catálogo cerrado ofrece «Registrar ahora» (POST con nonce)' );
$GLOBALS['can'] = false;
digi_check( false === strpos( $S::closed_html(), 'Registrar ahora' ), 'Sin permiso de administrador, sin el botón' );

if ( 'transicion' === $pass ) {
	foreach ( array( 'privado', 'manual' ) as $next ) {
		passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . $next, $code );
		digi_check( 0 === $code, "La pasada «{$next}» también debe pasar" );
	}
	echo "Origen privado de las actualizaciones: copia más nueva, apagado por omisión, desvío, registro con ruta, firmas Ed25519, transición, fase privada, «Registrar ahora» y clave manual: bien.\n";
}
