<?php
/**
 * El plugin aparte DIGITALÍSIMO Suscripciones (la versión de la rama subscriptions/fase-1, si alguien lo instaló a mano)
 * activo junto con Tienda y su módulo Suscripciones encendido, con WordPress simulado:
 *  - Tienda lo trata como el original: el módulo duerme y no declara nada;
 *  - el plugin aparte ya declaró su propia clase Digitalisimo\Subscriptions\Coexistence (otra versión, otros métodos):
 *    el aviso, la pantalla de módulos, el conteo de suscripciones vivas y el cambio en un clic de Tienda no cargan la
 *    del módulo encima (sería «Cannot declare class» en cada página del escritorio) ni llaman métodos que esa no tiene;
 *  - el cambio desactiva el plugin aparte (son el mismo código y los mismos datos) y deja la marca de las tareas.
 * Falla sin el código: el módulo no existe.
 */
define( 'DIGI_SUBS_NO_CONSTANTS', true );
require __DIR__ . '/fixtures/subscriptions-wp.php';
define( 'DIGITALISIMO_STORE_DIR', dirname( __DIR__ ) . '/digitalisimo-store/' );
define( 'DIGITALISIMO_STORE_FILE', WP_PLUGIN_DIR . '/digitalisimo-store/digitalisimo-store.php' );
define( 'DIGITALISIMO_STORE_VERSION', '1.0.0' );
register_shutdown_function( static function () { foreach ( array_reverse( glob( WP_PLUGIN_DIR . '/digitalisimo-subscriptions/{,*/,*/*/}*', GLOB_BRACE ) ) as $f ) is_dir( $f ) ? @rmdir( $f ) : @unlink( $f ); @rmdir( WP_PLUGIN_DIR . '/digitalisimo-subscriptions' ); @rmdir( WP_PLUGIN_DIR ); } );

function wp_register_style() {} function wp_style_is() { return false; } function wp_enqueue_style() {} function plugins_url( $p = '', $f = '' ) { return 'https://tienda.test/' . $p; }
function is_admin() { return true; } function wp_doing_ajax() { return false; } function get_current_screen() { return null; }
function get_user_meta() { return ''; } function update_user_meta() { return true; } function wp_create_nonce( $a ) { return md5( $a ); }
function wp_json_encode( $v ) { return json_encode( $v ); } function get_current_network_id() { return 1; }

// El plugin aparte, activo: su archivo principal ya cargó su propia convivencia (la API vieja: sin live() ni LIVE).
$standalone = 'digitalisimo-subscriptions/digitalisimo-subscriptions.php';
@mkdir( WP_PLUGIN_DIR . '/digitalisimo-subscriptions/includes/digitalisimo', 0777, true );
file_put_contents( WP_PLUGIN_DIR . '/' . $standalone, "<?php\n/**\n * Plugin Name: DIGITALÍSIMO Suscripciones\n */\n" );
file_put_contents( WP_PLUGIN_DIR . '/digitalisimo-subscriptions/includes/digitalisimo/class-coexistence.php', "<?php\nnamespace Digitalisimo\\Subscriptions;\nfinal class Coexistence { const SWITCH_ACTION = 'digitalisimo_subscriptions_switch'; public static function original_active() { return false; } public static function dormant() {} }\n" );
require WP_PLUGIN_DIR . '/digitalisimo-subscriptions/includes/digitalisimo/class-coexistence.php';

require_once DIGITALISIMO_STORE_DIR . 'digitalisimo-ui/digitalisimo-ui.php';
require_once DIGITALISIMO_STORE_DIR . 'includes/class-digitalisimo-notices.php';
foreach ( array( 'originals', 'modules' ) as $part ) require_once DIGITALISIMO_STORE_DIR . 'includes/class-' . $part . '.php';
use Digitalisimo\Store\Modules;
use Digitalisimo\Store\Originals;

$GLOBALS['t']['options']['active_plugins'] = array( 'woocommerce/woocommerce.php', 'digitalisimo-store/digitalisimo-store.php', $standalone );
$GLOBALS['t']['options']['wcs_plugin_version'] = '9.4.2';
$GLOBALS['t']['caps'] = array( 'activate_plugins' => true, 'manage_woocommerce' => true );
Modules::enable( 'subscriptions' );
digi_check( $standalone === Originals::active( 'subscriptions' ) && 'sleeping' === Modules::state( 'subscriptions' ), 'Con el plugin aparte activo, el módulo duerme.' );
Modules::load();
digi_check( ! Modules::is_loaded( 'subscriptions' ) && ! class_exists( 'WC_Subscriptions', false ), 'Y no se carga.' );

$failed = null;
try {
	ob_start();
	Originals::notices();
	$html     = (string) ob_get_clean();
	$overview = Modules::overview();
	$GLOBALS['wpdb']->answers = array( "post_type = 'shop_subscription' AND post_status IN ('wc-active'" => '2' );
	$live = Modules::live_subscriptions();
} catch ( Throwable $e ) {
	$failed = $e->getMessage();
}
digi_check( null === $failed, 'El aviso, la pantalla de módulos y el conteo no chocan con la clase del plugin aparte: ' . $failed );
digi_check( isset( $html ) && false !== strpos( $html, 'dormido' ) && false !== strpos( $html, 'module=subscriptions' ), 'El aviso ofrece el cambio (es el mismo código con los mismos datos).' );
digi_check( isset( $live ) && 2 === $live, 'Las suscripciones vivas se cuentan sin la clase del módulo.' );
$classes = get_declared_classes();
digi_check( ( new ReflectionClass( 'Digitalisimo\\Subscriptions\\Coexistence' ) )->getFileName() === WP_PLUGIN_DIR . '/digitalisimo-subscriptions/includes/digitalisimo/class-coexistence.php', 'La clase que queda es la del plugin aparte (la del módulo no se cargó encima).' );

$r = Originals::switch_module( 'subscriptions' );
digi_check( is_array( $r ) && array( array( array( $standalone ), false ) ) === $GLOBALS['t']['deactivated'] && is_array( get_option( 'digitalisimo_subscriptions_switched' ) ), 'El cambio desactiva el plugin aparte y deja la marca para confirmar las tareas.' );
digi_done( 'Plugin aparte DIGITALÍSIMO Suscripciones con Tienda' );
