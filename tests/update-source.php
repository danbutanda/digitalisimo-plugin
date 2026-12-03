<?php
/**
 * Origen privado de las actualizaciones (D-0038, docs/ACTUALIZACIONES-PRIVADAS.md): `Digitalisimo_Update_Source`
 * desvía al servidor propio las mismas direcciones de las Releases que piden los actualizadores, catálogos e
 * instaladores, con la clave del sitio, y mientras dure la transición sigue a GitHub si el servidor no lo atiende.
 *  1. Copia idéntica en los ocho plugins y en el instalador de Elements, cargada y arrancada por su archivo principal.
 *  2. Toda dirección de Releases que pide el código de los plugins y del tema se desvía (y nada más del repositorio).
 *  3. Sin clave, en una pantalla: sigue a GitHub y programa el registro (no espera); en el cron se registra en el acto.
 *  4. Registro: envía dominio y token, el reto se responde sólo mientras está pendiente y la clave queda atada al
 *     dominio y al servidor (un clon con otro dominio se registra de nuevo).
 *  5. Con clave: el índice y el ZIP (en flujo, a su archivo) salen del servidor con la clave y el dominio.
 *  6. Servidor caído, respuesta sin firma (un comodín de DNS), clave rechazada o sitio revocado: en la transición
 *     sigue a GitHub; en la fase «privado» (segunda pasada de este archivo) devuelve un error que lo explica y nunca
 *     consulta GitHub.
 */
$phase = in_array( 'privado', $argv, true ) ? 'privado' : 'transicion';
define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
if ( 'privado' === $phase ) define( 'DIGITALISIMO_UPDATES_PHASE', 'privado' );

class WP_Error { public $code; public $message; public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; } public function get_error_code() { return $this->code; } public function get_error_message() { return $this->message; } }
$GLOBALS['filters'] = array(); $GLOBALS['actions'] = array(); $GLOBALS['t'] = array(); $GLOBALS['o'] = array();
$GLOBALS['requests'] = array(); $GLOBALS['responses'] = array(); $GLOBALS['scheduled'] = array();
$GLOBALS['home'] = 'https://www.cliente.mx/'; $GLOBALS['cron'] = false; $GLOBALS['admin'] = false; $GLOBALS['pagenow'] = 'index.php';
function add_filter( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['filters'][ $hook ][] = array( $cb, $prio ); }
function add_action( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['actions'][ $hook ][] = array( $cb, $prio ); }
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
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_remote_retrieve_header( $r, $h ) { foreach ( (array) ( $r['headers'] ?? array() ) as $k => $v ) if ( strtolower( $k ) === strtolower( $h ) ) return $v; return ''; }
function wp_remote_retrieve_response_code( $r ) { return $r['response']['code'] ?? ''; }
function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; }
/** El servidor simulado: una cola de respuestas; cada petición queda registrada con sus argumentos. */
function wp_remote_request( $url, $args = array() ) { $GLOBALS['requests'][] = array( 'url' => $url, 'args' => $args ); return array_shift( $GLOBALS['responses'] ) ?? new WP_Error( 'http_request_failed', 'sin respuesta' ); }
function wp_remote_post( $url, $args = array() ) { $args['method'] = 'POST'; return wp_remote_request( $url, $args ); }
function signed( $code, $body = '', $reason = '' ) { $h = array( 'X-Digitalisimo-Update-Server' => '1' ); if ( $reason ) $h['X-Digitalisimo-Reason'] = $reason; return array( 'headers' => $h, 'response' => array( 'code' => $code ), 'body' => $body ); }
function digi_check( $ok, $message ) { if ( ! $ok ) { fwrite( STDERR, 'FALLA (' . $GLOBALS['phase'] . '): ' . $message . "\n" ); exit( 1 ); } }
function reset_state() { $GLOBALS['t'] = array(); $GLOBALS['o'] = array(); $GLOBALS['requests'] = array(); $GLOBALS['responses'] = array(); $GLOBALS['scheduled'] = array(); $GLOBALS['cron'] = false; $GLOBALS['admin'] = false; $GLOBALS['pagenow'] = 'index.php'; $GLOBALS['home'] = 'https://www.cliente.mx/'; $_SERVER['REQUEST_METHOD'] = 'GET'; }

$root = dirname( __DIR__ );
// ── 1. Copias idénticas, cargadas y arrancadas por cada archivo principal ────────────────────────────────────────
$copies = array(
	'digitalisimo-seo/includes/class-digitalisimo-update-source.php'       => 'digitalisimo-seo/digitalisimo-integrations.php',
	'digitalisimo-ia-tools/includes/class-digitalisimo-update-source.php'  => 'digitalisimo-ia-tools/digitalisimo-chatbot.php',
	'digitalisimo-hosting/includes/class-digitalisimo-update-source.php'   => 'digitalisimo-hosting/digitalisimo-hosting.php',
	'digitalisimo-backups/includes/class-digitalisimo-update-source.php'   => 'digitalisimo-backups/digitalisimo-backups.php',
	'digitalisimo-tools/includes/class-digitalisimo-update-source.php'     => 'digitalisimo-tools/digitalisimo-tools.php',
	'digitalisimo-elements/digitalisimo-update-source.php'                 => 'digitalisimo-elements/pro-elements.php',
	'digitalisimo-migration/includes/class-digitalisimo-update-source.php' => 'digitalisimo-migration/digitalisimo-migration.php',
	'digitalisimo-store/includes/class-digitalisimo-update-source.php'     => 'digitalisimo-store/digitalisimo-store.php',
	'digitalisimo-elements-installer/class-digitalisimo-update-source.php' => 'digitalisimo-elements-installer/digitalisimo-elements-installer.php',
);
$hashes = array();
foreach ( $copies as $copy => $main ) {
	digi_check( is_readable( "$root/$copy" ), "Falta la copia $copy" );
	$hashes[ md5_file( "$root/$copy" ) ] = true;
	$source = file_get_contents( "$root/$main" );
	digi_check( (bool) preg_match( "#require_once [^;]*'/?" . preg_quote( basename( dirname( $copy ) ) === 'includes' ? 'includes/' . basename( $copy ) : basename( $copy ), '#' ) . "'#", $source ), "$main debe cargar su copia ($copy) al cargar el plugin" );
}
digi_check( 1 === count( $hashes ), 'Las nueve copias de class-digitalisimo-update-source.php deben ser idénticas' );
foreach ( array_keys( $copies ) as $copy ) require_once "$root/$copy";
$S = 'Digitalisimo_Update_Source';
digi_check( 1 === count( $GLOBALS['filters']['pre_http_request'] ?? array() ) && 1 === count( $GLOBALS['actions'][ $S::HOOK ] ?? array() ), 'Con nueve copias cargadas, los ganchos se registran una sola vez' );
digi_check( 'transicion' === $S::PHASE && 'https://actualizaciones.digitalisimo.net' === $S::SERVER, 'Hoy: fase de transición y el servidor oficial' );
digi_check( $phase === $S::phase(), 'La fase se puede fijar con DIGITALISIMO_UPDATES_PHASE' );

// ── 2. Qué se desvía ─────────────────────────────────────────────────────────────────────────────────────────────
$repo = 'https://github.com/danbutanda/digitalisimo-plugin/releases/';
$map = array(
	$repo . 'latest/download/digitalisimo-plugins.json'                         => '/v1/gh/releases/latest/download/digitalisimo-plugins.json',
	$repo . 'latest/download/digitalisimo-elements-installer.zip'               => '/v1/gh/releases/latest/download/digitalisimo-elements-installer.zip',
	$repo . 'download/v2026.12.03.554/digitalisimo-tools-1.0.55.zip'            => '/v1/gh/releases/download/v2026.12.03.554/digitalisimo-tools-1.0.55.zip',
	'https://api.github.com/repos/danbutanda/digitalisimo-plugin/releases?per_page=50' => '/v1/gh/api/releases?per_page=50',
	'https://api.github.com/repos/danbutanda/digitalisimo-plugin/releases/latest'      => '/v1/gh/api/releases/latest',
);
foreach ( $map as $from => $to ) digi_check( $to === $S::map( $from ), "Se desvía $from" );
foreach ( array( 'https://github.com/danbutanda/digitalisimo-plugin', $repo . 'tag/v2026.12.03.554', $repo . 'latest', 'https://github.com/otro/digitalisimo-plugin/releases/latest/download/digitalisimo-plugins.json', 'https://api.wordpress.org/plugins/update-check/1.1/', $repo . 'download/../x/a.zip', $repo . 'download/v1/..', $repo . "latest/download/digitalisimo-plugins.json\n", 'http://github.com/danbutanda/digitalisimo-plugin/releases/latest/download/digitalisimo-plugins.json', 'https://api.github.com/repos/danbutanda/digitalisimo-plugin/contents/README.md' ) as $url ) {
	digi_check( '' === $S::map( $url ), "No se desvía $url" );
}
// Toda dirección de Releases escrita en el código de los plugins, el instalador y el tema queda cubierta.
$found = 0;
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	$path = str_replace( '\\', '/', (string) $file );
	if ( ! preg_match( '#/(digitalisimo-(seo|ia-tools|hosting|backups|tools|elements|elements-installer|migration|store|theme))/#', $path ) || '.php' !== substr( $path, -4 ) || false !== strpos( $path, '/elementor/' ) ) continue;
	$text = file_get_contents( $path );
	if ( false === strpos( $text, 'digitalisimo-plugin/releases' ) && false === strpos( $text, "api.github.com/repos/' . self::REPOSITORY" ) ) continue;
	foreach ( array( 'latest/download/digitalisimo-plugins.json' ) as $suffix ) if ( false !== strpos( $text, $suffix ) ) { $found++; digi_check( '' !== $S::map( $repo . $suffix ), "$path: índice cubierto" ); }
	if ( false !== strpos( $text, "/releases?per_page=50'" ) ) { $found++; digi_check( '' !== $S::map( 'https://api.github.com/repos/danbutanda/digitalisimo-plugin/releases?per_page=50' ), "$path: API cubierta" ); }
	digi_check( ! preg_match( '#digitalisimo-plugin/(archive|zipball|raw)|raw\.githubusercontent\.com/danbutanda#', $text ), "$path: pide al repositorio algo que el servidor privado no sirve" );
}
digi_check( $found >= 15, "Se encontraron las direcciones de Releases de los actualizadores y catálogos ($found)" );

// ── 3. Sin clave en una pantalla ─────────────────────────────────────────────────────────────────────────────────
reset_state();
$manifest_url = $repo . 'latest/download/digitalisimo-plugins.json';
$out = $S::intercept( false, array( 'timeout' => 3 ), $manifest_url );
if ( 'transicion' === $phase ) digi_check( false === $out, 'Transición sin clave: la petición sigue a GitHub' );
else digi_check( is_wp_error( $out ) && 'digitalisimo_updates_unregistered' === $out->get_error_code(), 'Privado sin clave: error que explica el registro pendiente' );
digi_check( array() === $GLOBALS['requests'], 'Una pantalla no espera al registro ni consulta el servidor' );
digi_check( array( $S::HOOK ) === $GLOBALS['scheduled'], 'Y el registro queda programado en el cron' );
digi_check( false === $S::intercept( false, array(), 'https://downloads.wordpress.org/plugin/akismet.zip' ), 'Otras direcciones no se tocan' );
$pre = array( 'response' => array( 'code' => 200 ) );
digi_check( $pre === $S::intercept( $pre, array(), $manifest_url ), 'Si otro filtro ya respondió, no se toca' );

// ── 4. Registro en el cron ───────────────────────────────────────────────────────────────────────────────────────
reset_state();
$GLOBALS['cron'] = true;
$key = str_repeat( 'k', 43 );
$GLOBALS['responses'] = array( signed( 200, json_encode( array( 'key' => $key, 'domain' => 'cliente.mx' ) ) ), signed( 200, '{"plugins":{}}' ) );
$out = $S::intercept( false, array( 'timeout' => 10, 'headers' => array( 'Accept' => 'application/json', 'Authorization' => 'Bearer ajeno' ) ), $manifest_url );
digi_check( 2 === count( $GLOBALS['requests'] ), 'En el cron se registra y consulta en la misma petición' );
$reg = $GLOBALS['requests'][0];
$body = json_decode( $reg['args']['body'], true );
digi_check( 'https://actualizaciones.digitalisimo.net/v1/register' === $reg['url'] && 'POST' === $reg['args']['method'] && 0 === $reg['args']['redirection'], 'El registro va por POST al servidor oficial, sin seguir redirecciones' );
digi_check( 'www.cliente.mx' === $body['domain'] && (bool) preg_match( '/^[A-Za-z0-9]{48}$/', $body['token'] ), 'Con el dominio del sitio y un token de 48 caracteres' );
digi_check( false === get_site_transient( $S::CHALLENGE ), 'El token del reto se borra al terminar el registro' );
digi_check( array( 'domain' => 'www.cliente.mx', 'key' => $key, 'server' => 'https://actualizaciones.digitalisimo.net' ) === array_intersect_key( $GLOBALS['o'][ $S::OPTION ], array_flip( array( 'domain', 'key', 'server' ) ) ), 'La clave queda guardada con su dominio y su servidor' );
$get = $GLOBALS['requests'][1];
digi_check( 'https://actualizaciones.digitalisimo.net/v1/gh/releases/latest/download/digitalisimo-plugins.json' === $get['url'], 'Después consulta el índice en el servidor propio' );
digi_check( 'Bearer ' . $key === $get['args']['headers']['Authorization'] && 'www.cliente.mx' === $get['args']['headers']['X-Digitalisimo-Site'] && 'application/json' === $get['args']['headers']['Accept'], 'Con su clave y su dominio (y sin la autorización que traía la petición)' );
digi_check( is_array( $out ) && 200 === $out['response']['code'], 'Y devuelve la respuesta del servidor' );

// El reto sólo se responde con un registro pendiente.
$nonce = str_repeat( 'a1', 32 );
digi_check( '' === $S::challenge_answer( $nonce ), 'Sin registro pendiente, el reto no se responde' );
set_site_transient( $S::CHALLENGE, 'TokenPendiente0123456789abcdefghijklmnop' );
digi_check( hash_hmac( 'sha256', $nonce, 'TokenPendiente0123456789abcdefghijklmnop' ) === $S::challenge_answer( $nonce ), 'Con registro pendiente: HMAC-SHA256 del número con el token' );
digi_check( '' === $S::challenge_answer( 'zz' ) && '' === $S::challenge_answer( array( $nonce ) ) && '' === $S::challenge_answer( strtoupper( $nonce ) ), 'Un número mal formado no se responde' );

// ── 5. Con clave: ZIP en flujo a su archivo ──────────────────────────────────────────────────────────────────────
$GLOBALS['cron'] = false; $GLOBALS['requests'] = array(); $GLOBALS['t'] = array();
$GLOBALS['responses'] = array( signed( 200 ) );
$zip = $repo . 'download/v2026.12.03.554/digitalisimo-tools-1.0.55.zip';
$out = $S::intercept( false, array( 'timeout' => 300, 'stream' => true, 'filename' => '/tmp/descarga.tmp', 'reject_unsafe_urls' => true ), $zip );
$get = $GLOBALS['requests'][0];
digi_check( 'https://actualizaciones.digitalisimo.net/v1/gh/releases/download/v2026.12.03.554/digitalisimo-tools-1.0.55.zip' === $get['url'], 'El ZIP sale del servidor propio' );
digi_check( true === $get['args']['stream'] && '/tmp/descarga.tmp' === $get['args']['filename'] && 300 === $get['args']['timeout'] && true === $get['args']['reject_unsafe_urls'], 'En flujo, al mismo archivo, con el mismo tiempo y sin relajar la seguridad de la descarga' );
digi_check( is_array( $out ) && 200 === $out['response']['code'], 'La descarga devuelve la respuesta del servidor' );
digi_check( is_int( get_site_transient( $S::LAST_OK ) ), 'Queda la hora de la última respuesta buena (diagnóstico)' );
$status = $S::status();
digi_check( true === $status['registered'] && 'www.cliente.mx' === $status['domain'] && false === strpos( json_encode( $status ), $key ), 'El estado dice que está registrado, sin mostrar la clave' );

// Otro dominio (clon) → sin clave: se registra de nuevo.
$GLOBALS['home'] = 'https://clon.cliente.mx/'; $GLOBALS['requests'] = array(); $GLOBALS['scheduled'] = array();
digi_check( '' === $S::stored_key(), 'La clave de otro dominio no vale (clon o migración)' );
$S::intercept( false, array(), $manifest_url );
digi_check( array() === $GLOBALS['requests'] && array( $S::HOOK ) === $GLOBALS['scheduled'], 'El clon programa su propio registro' );
$GLOBALS['home'] = 'https://www.cliente.mx/';

// ── 6. Fallas ────────────────────────────────────────────────────────────────────────────────────────────────────
$fallback = 'transicion' === $phase;
$expect = function ( $out, $code, $message ) use ( $fallback ) {
	if ( $fallback ) digi_check( false === $out, "Transición: $message → sigue a GitHub" );
	else digi_check( is_wp_error( $out ) && 'digitalisimo_updates_' . $code === $out->get_error_code(), "Privado: $message → error $code" );
};
$keyed = function () use ( $S, $key ) { $GLOBALS['t'] = array(); $GLOBALS['requests'] = array(); $GLOBALS['scheduled'] = array(); $GLOBALS['o'][ $S::OPTION ] = array( 'domain' => 'www.cliente.mx', 'key' => $key, 'server' => $S::SERVER, 'at' => 1 ); };

$keyed(); $GLOBALS['responses'] = array( new WP_Error( 'http_request_failed', 'cURL error 28' ) );
$expect( $S::intercept( false, array(), $manifest_url ), 'down', 'servidor caído' );
digi_check( 1 === get_site_transient( $S::DOWN ) && 300 === $GLOBALS['ttl'][ $S::DOWN ], 'Servidor caído: cinco minutos sin volver a intentarlo' );
$GLOBALS['requests'] = array();
$expect( $S::intercept( false, array(), $manifest_url ), 'down', 'durante la espera' );
digi_check( array() === $GLOBALS['requests'], 'Durante la espera no se consulta el servidor' );

$keyed(); $GLOBALS['responses'] = array( array( 'headers' => array( 'Content-Type' => 'text/html' ), 'response' => array( 'code' => 200 ), 'body' => '<html>Webuzo</html>' ) );
$expect( $S::intercept( false, array(), $manifest_url ), 'down', 'respuesta sin firma (comodín de DNS)' );

$keyed(); $GLOBALS['responses'] = array( signed( 502, '{"error":"github"}' ) );
$expect( $S::intercept( false, array(), $manifest_url ), 'down', 'el servidor no llega a GitHub' );

$keyed(); $GLOBALS['responses'] = array( signed( 403, '{"error":"key"}', 'key' ) );
$expect( $S::intercept( false, array(), $manifest_url ), 'unregistered', 'clave rechazada' );
digi_check( ! isset( $GLOBALS['o'][ $S::OPTION ] ) && array( $S::HOOK ) === $GLOBALS['scheduled'], 'Clave rechazada: se olvida y se programa un registro nuevo' );

$keyed(); $GLOBALS['responses'] = array( signed( 403, '{"error":"revoked"}', 'revoked' ) );
$expect( $S::intercept( false, array(), $manifest_url ), 'denied', 'sitio revocado' );
digi_check( 'revoked' === get_site_transient( $S::DENIED ) && 3600 === $GLOBALS['ttl'][ $S::DENIED ], 'Revocado: se recuerda una hora' );
$GLOBALS['requests'] = array();
$expect( $S::intercept( false, array(), $manifest_url ), 'denied', 'revocado, dentro de la hora' );
digi_check( array() === $GLOBALS['requests'], 'Y no se vuelve a consultar en esa hora' );

$keyed(); $GLOBALS['responses'] = array( signed( 404, '{"error":"no"}' ) );
$out = $S::intercept( false, array(), $repo . 'download/v2026.12.03.554/digitalisimo-otro-1.0.0.zip' );
if ( $fallback ) digi_check( false === $out, 'Transición: un 404 del servidor sigue a GitHub' );
else digi_check( is_array( $out ) && 404 === $out['response']['code'], 'Privado: un archivo que no existe es un 404 normal' );

// Registro rechazado (dominio fuera del hosting) o sin firma.
reset_state(); $GLOBALS['cron'] = true;
$GLOBALS['responses'] = array( signed( 403, '{"error":"domain"}', 'domain' ) );
$expect( $S::intercept( false, array(), $manifest_url ), 'unregistered', 'registro rechazado' );
digi_check( 'domain' === get_site_transient( $S::DENIED ) && 3600 === $GLOBALS['ttl'][ $S::REGISTER_WAIT ] && ! isset( $GLOBALS['o'][ $S::OPTION ] ), 'Dominio fuera del hosting: sin clave, se recuerda y no se reintenta en una hora' );
reset_state(); $GLOBALS['cron'] = true;
$GLOBALS['responses'] = array( array( 'headers' => array(), 'response' => array( 'code' => 200 ), 'body' => '{"key":"' . $key . '"}' ) );
$S::intercept( false, array(), $manifest_url );
digi_check( ! isset( $GLOBALS['o'][ $S::OPTION ] ) && 900 === $GLOBALS['ttl'][ $S::REGISTER_WAIT ], 'Un registro sin firma no deja clave (un panel que responde en esa dirección) y se reintenta en 15 min' );
digi_check( 1 === count( $GLOBALS['requests'] ), 'Sin clave no se consulta el índice' );

// Una acción del administrador (POST) también registra en el acto; una pantalla normal, no.
reset_state(); $GLOBALS['admin'] = true; $_SERVER['REQUEST_METHOD'] = 'POST';
$GLOBALS['responses'] = array( signed( 200, json_encode( array( 'key' => $key ) ) ), signed( 200 ) );
$S::intercept( false, array(), $manifest_url );
digi_check( 2 === count( $GLOBALS['requests'] ), 'Una acción del administrador (instalar, «Instalar todos») se registra y descarga en la misma petición' );

// Catálogos: sólo se cierran en la fase privada, para un sitio sin clave o que el servidor no atiende.
reset_state();
digi_check( ( 'privado' === $phase ) === $S::catalog_closed(), 'Sin clave, los catálogos se cierran sólo en la fase privada' );
$keyed();
digi_check( false === $S::catalog_closed(), 'Con clave, los catálogos siguen abiertos' );
set_site_transient( $S::DENIED, 'domain' );
digi_check( ( 'privado' === $phase ) === $S::catalog_closed() && false !== strpos( $S::closed_message(), 'hosting de DIGITALÍSIMO' ), 'Un sitio que el servidor no atiende ve el catálogo cerrado en la fase privada' );

// Dirección del servidor: sólo https o un bucle local de pruebas.
digi_check( 'https://actualizaciones.digitalisimo.net' === $S::base(), 'Sin constante, el servidor oficial' );

if ( 'transicion' === $phase ) {
	// Segunda pasada: la fase «privado», en otro proceso (las constantes no se pueden quitar).
	$cmd = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' privado';
	passthru( $cmd, $code );
	digi_check( 0 === $code, 'La fase «privado» también debe pasar' );
	echo "Origen privado de las actualizaciones: copias, desvío, registro, clave, transición con respaldo y fase privada: bien.\n";
}
