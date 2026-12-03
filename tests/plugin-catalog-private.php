<?php
/**
 * Paso 4 de D-0038 preparado sin activarlo (docs/ACTUALIZACIONES-PRIVADAS.md): en la fase «privado» de
 * `Digitalisimo_Update_Source`, los catálogos «Plugins · Digitalisimo» de SEO y de Tools (con «Instalar todos») y el
 * instalador de Elements no ofrecen nada a un sitio fuera del hosting, ni enlazan descargas públicas.
 *  - Transición (hoy, primera pasada): todo igual que antes, con o sin clave.
 *  - Privado sin clave (o que el servidor no atiende): la pantalla explica que es sólo del hosting, sin tabla ni botones,
 *    e instalar, actualizar o «Instalar todos» por URL se detienen sin descargar nada.
 *  - Privado con clave (un sitio del hosting ya registrado): el catálogo normal.
 *  - El instalador de Elements, en la fase privada, no enlaza la última Release de GitHub.
 */
$phase = in_array( 'privado', $argv, true ) ? 'privado' : 'transicion';
$root = sys_get_temp_dir() . '/digi-catalog-private-' . getmypid();
@mkdir( $root . '/wp-admin/includes', 0777, true );
@mkdir( $root . '/plugins', 0777, true );
file_put_contents( $root . '/wp-admin/includes/class-wp-upgrader.php', '<?php' );
file_put_contents( $root . '/wp-admin/includes/file.php', '<?php' );
define( 'ABSPATH', $root . '/' );
define( 'WP_PLUGIN_DIR', $root . '/plugins' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
// En la pasada privada, además, sin WP-Cron: el catálogo cerrado no puede depender del cron para registrarse.
if ( 'privado' === $phase ) { define( 'DIGITALISIMO_UPDATES_PHASE', 'privado' ); define( 'DISABLE_WP_CRON', true ); }
register_shutdown_function( function () use ( $root ) { exec( 'rm -rf ' . escapeshellarg( $root ) ); } );

class Redirected extends Exception {}
class Died extends Exception {}
class WP_Error { public $code; public $message; public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; } }
$GLOBALS['cache'] = array(); $GLOBALS['site_options'] = array(); $GLOBALS['options'] = array(); $GLOBALS['installs'] = array(); $GLOBALS['remote'] = array();
function add_filter() {} function add_action() {} function do_action() {} function register_activation_hook() {} function did_action() { return 0; }
function wp_nonce_field( $action ) { return '<input type="hidden" name="_wpnonce" value="' . wp_create_nonce( $action ) . '">'; }
function plugin_basename( $file ) { return basename( dirname( $file ) ) . '/' . basename( $file ); }
function is_multisite() { return false; } function is_network_admin() { return false; } function is_admin() { return true; }
function current_user_can() { return true; }
function get_site_transient( $k ) { return $GLOBALS['cache'][ $k ] ?? false; }
function set_site_transient( $k, $v, $ttl = 0 ) { $GLOBALS['cache'][ $k ] = $v; return true; }
function delete_site_transient( $k ) { unset( $GLOBALS['cache'][ $k ] ); return true; }
function get_site_option( $k, $d = false ) { return $GLOBALS['site_options'][ $k ] ?? $d; }
function update_site_option( $k, $v ) { $GLOBALS['site_options'][ $k ] = $v; return true; }
function delete_site_option( $k ) { unset( $GLOBALS['site_options'][ $k ] ); return true; }
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function home_url( $p = '' ) { return 'https://cliente.mx' . $p; } function network_home_url( $p = '' ) { return home_url( $p ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_doing_cron() { return false; } function wp_next_scheduled() { return false; } function wp_schedule_single_event() { return true; }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function esc_url_raw( $u ) { return $u; } function esc_url( $u ) { return htmlspecialchars( $u, ENT_QUOTES ); } function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); } function esc_html__( $t ) { return esc_html( $t ); } function esc_attr( $t ) { return esc_html( $t ); }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); } function sanitize_text_field( $t ) { return trim( strip_tags( (string) $t ) ); } function wp_unslash( $v ) { return $v; }
function add_menu_page() {} function add_submenu_page() {} function remove_submenu_page() {}
function admin_url( $p = '' ) { return 'https://cliente.mx/wp-admin/' . $p; } function network_admin_url( $p = '' ) { return admin_url( 'network/' . $p ); }
function wp_create_nonce( $a ) { return 'nonce-' . md5( $a ); } function wp_verify_nonce( $n, $a ) { return $n === wp_create_nonce( $a ) ? 1 : false; }
function wp_nonce_url( $url, $action ) { return add_query_arg( '_wpnonce', wp_create_nonce( $action ), $url ); }
function check_admin_referer( $action ) { if ( ( $_GET['_wpnonce'] ?? '' ) !== wp_create_nonce( $action ) ) throw new Died( 'nonce' ); return 1; }
function add_query_arg( ...$args ) {
	if ( is_array( $args[0] ) ) { $add = $args[0]; $url = $args[1]; } else { $add = array( $args[0] => $args[1] ); $url = $args[2]; }
	$parts = explode( '?', $url, 2 ); $query = array(); if ( isset( $parts[1] ) ) parse_str( $parts[1], $query );
	return $parts[0] . '?' . http_build_query( array_merge( $query, $add ) );
}
function wp_safe_redirect( $url ) { throw new Redirected( $url ); }
function wp_die( $message = '' ) { throw new Died( (string) $message ); }
function get_file_data( $path ) { return array( 'Version' => file_exists( $path ) ? '1.0.0' : '' ); }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; } function wp_remote_retrieve_body( $r ) { return $r['body']; }
/** El índice (por la caché compartida, como si otro plugin ya lo hubiera bajado): todos los plugins publicados. */
function wp_remote_get( $url ) { $GLOBALS['remote'][] = $url; return array( 'code' => 503, 'body' => '' ); }
class Automatic_Upgrader_Skin {}
class Plugin_Upgrader { public function __construct( $skin = null ) {} public function install( $package, $args = array() ) { $GLOBALS['installs'][] = $package; return true; } }

$base = dirname( __DIR__ );
require $base . '/digitalisimo-tools/includes/class-digitalisimo-update-source.php';
require $base . '/digitalisimo-seo/includes/class-plugin-catalog.php';
require $base . '/digitalisimo-tools/includes/class-plugin-catalog.php';
require $base . '/digitalisimo-elements-installer/digitalisimo-elements-installer.php';
digitalisimo_update_source_boot();

function digi_check( $ok, $message ) { if ( ! $ok ) { fwrite( STDERR, 'FALLA (' . $GLOBALS['phase'] . '): ' . $message . "\n" ); exit( 1 ); } }
function invoke( $class, $method, ...$args ) { $m = new ReflectionMethod( $class, $method ); if ( PHP_VERSION_ID < 80100 ) $m->setAccessible( true ); return $m->invoke( null, ...$args ); }
function manifest() {
	$plugins = array();
	foreach ( array( 'digitalisimo-seo', 'digitalisimo-ia-tools', 'digitalisimo-hosting', 'digitalisimo-backups', 'digitalisimo-tools', 'digitalisimo-elements', 'digitalisimo-migration', 'digitalisimo-store', 'digitalisimo-security' ) as $slug ) $plugins[ $slug ] = array( 'version' => '9.0.0', 'url' => 'https://github.com/danbutanda/digitalisimo-plugin/releases/download/v2026.12.03.600/' . $slug . '-9.0.0.zip' );
	return array( 'tag' => 'v2026.12.03.600', 'plugins' => $plugins, 'themes' => array() );
}
function site( $registered, $denied = false ) {
	$GLOBALS['cache'] = array( 'digitalisimo_plugins_manifest' => manifest() );
	$GLOBALS['site_options'] = array( 'digitalisimo_update_server' => 'https://actualizaciones.digitalisimo.net' );
	if ( $registered ) $GLOBALS['site_options']['digitalisimo_update_key'] = array( 'domain' => 'cliente.mx', 'key' => str_repeat( 'k', 43 ), 'server' => 'https://actualizaciones.digitalisimo.net', 'at' => 1 );
	if ( $denied ) $GLOBALS['cache']['digitalisimo_update_server_denied'] = 'domain';
	$GLOBALS['installs'] = array(); $_GET = array(); $_REQUEST = array();
}
function render( $class ) { ob_start(); $class::page(); return ob_get_clean(); }
/** Una acción del catálogo pedida por URL (con su nonce válido): 'die:<mensaje>', 'redirect' o 'sin salida'. */
function run_action( $class, $method, $action, $slug = '' ) {
	$_GET = array( 'slug' => $slug, '_wpnonce' => wp_create_nonce( $slug ? $action . '_' . $slug : $action ), 'digitalisimo_context' => 'site' ); $_REQUEST = $_GET;
	try { $class::$method(); return 'sin salida'; } catch ( Died $d ) { return 'die:' . $d->getMessage(); } catch ( Redirected $r ) { return 'redirect'; }
}

$catalogs = array(
	'SEO'   => array( 'Digitalisimo_Plugin_Catalog', array( array( 'install', Digitalisimo_Plugin_Catalog::INSTALL_ACTION, 'digitalisimo-backups' ), array( 'update', Digitalisimo_Plugin_Catalog::UPDATE_ACTION, 'digitalisimo-backups' ), array( 'install_all', Digitalisimo_Plugin_Catalog::INSTALL_ALL_ACTION, '' ) ) ),
	'Tools' => array( 'Digitalisimo\\Tools\\Plugin_Catalog', array( array( 'install', \Digitalisimo\Tools\Plugin_Catalog::ACTION, 'digitalisimo-backups' ), array( 'install_all', \Digitalisimo\Tools\Plugin_Catalog::INSTALL_ALL, '' ) ) ),
);
$private = 'privado' === $phase;
foreach ( $catalogs as $label => list( $class, $actions ) ) {
	foreach ( array( array( false, false ), array( true, false ), array( true, true ) ) as list( $registered, $denied ) ) {
		site( $registered, $denied );
		$closed = $private && ( ! $registered || $denied );
		$case = "$label, " . ( $registered ? 'con clave' : 'sin clave' ) . ( $denied ? ', no atendido' : '' );
		$html = render( $class );
		if ( $closed ) {
			digi_check( false !== strpos( $html, 'sólo en los sitios alojados en el hosting de DIGITALÍSIMO' ), "$case: la pantalla explica que es sólo del hosting" );
			digi_check( false === strpos( $html, '<table' ) && false === strpos( $html, 'button-primary' ) && false === strpos( $html, '9.0.0' ), "$case: sin tabla, sin botones de instalar y sin versiones publicadas" );
			digi_check( false !== strpos( $html, 'Registrar ahora' ) && false !== strpos( $html, 'digitalisimo_update_register_now' ), "$case: con «Registrar ahora» (sin depender de WP-Cron)" );
			foreach ( $actions as list( $method, $action, $slug ) ) {
				$result = run_action( $class, $method, $action, $slug );
				digi_check( 0 === strpos( $result, 'die:' ) && false !== strpos( $result, 'hosting de DIGITALÍSIMO' ) && array() === $GLOBALS['installs'], "$case: «{$method}» por URL se detiene sin descargar nada ($result)" );
			}
		} else {
			digi_check( false !== strpos( $html, '<table' ) && false !== strpos( $html, '9.0.0' ) && false !== strpos( $html, 'button-primary' ), "$case: el catálogo de siempre" );
			digi_check( false === strpos( $html, 'sitios alojados en el hosting' ), "$case: sin el aviso de cierre" );
			digi_check( false !== strpos( $html, 'DIGITALÍSIMO Seguridad' ), "$case: el catálogo ofrece DIGITALÍSIMO Seguridad" );
			$result = run_action( $class, 'install', 'install' === $actions[0][0] ? $actions[0][1] : '', 'digitalisimo-backups' );
			digi_check( 'redirect' === $result && 1 === count( $GLOBALS['installs'] ), "$case: «Instalar» instala ($result)" );
		}
	}
}

// Instalador de Elements: la alternativa manual no enlaza GitHub en la fase privada.
$manual = invoke( 'Digitalisimo_Elements_Installer', 'manual_html' );
if ( $private ) digi_check( false === stripos( $manual, 'github' ) && false === strpos( $manual, 'href' ) && false !== strpos( $manual, 'wp-content/plugins/' ), 'Instalador, fase privada: la alternativa manual no enlaza ninguna descarga pública' );
else digi_check( false !== strpos( $manual, 'releases/latest' ), 'Instalador, transición: la alternativa manual de siempre' );

if ( ! $private ) {
	passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' privado', $code );
	digi_check( 0 === $code, 'La fase «privado» también debe pasar' );
	echo "Catálogos e instalador de Elements: iguales en la transición y cerrados fuera del hosting en la fase privada: bien.\n";
}
