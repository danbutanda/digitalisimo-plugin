<?php
/**
 * Convivencia del módulo «Suscripciones» de DIGITALÍSIMO Tienda con el WooCommerce Subscriptions original
 * (docs/SUSCRIPCIONES.md, 1.5, y docs/TIENDA.md §3.2), con WordPress simulado:
 *  - el original se reconoce por su archivo en cualquier carpeta o por la cabecera «Woo: 27147:» de una copia
 *    renombrada, activo en el sitio o en toda la red; nunca Tienda ni otros; uno borrado por FTP no cuenta;
 *  - el módulo viene apagado; encendido con el original activo queda dormido y no declara ninguna clase del núcleo (nada
 *    de «Cannot declare class»), tampoco si se pide su arranque directo;
 *  - el aviso de Tienda ofrece el cambio en un clic sólo con datos de 9.0 a 9.4.2 y sin suscripciones vivas de PayPal
 *    Standard o Reference; lo que deja de funcionar (Regalos, All Products, descargas) se dice y hay que aceptarlo;
 *  - el cambio desactiva el original en su ámbito (sin borrarlo), enciende el módulo y deja la marca para confirmar las
 *    tareas programadas; en una red, sólo quien la administra, confirmándolo y con el módulo encendido en cada sitio;
 *  - con el módulo encendido, el original no se deja activar desde Plugins;
 *  - apagar el módulo con suscripciones vivas pide confirmar, y apagarlo hace lo que hacía la desactivación del original.
 * Falla sin el código: el módulo no existe.
 */
define( 'DIGI_SUBS_NO_CONSTANTS', true );
require __DIR__ . '/fixtures/subscriptions-wp.php';
define( 'DIGITALISIMO_STORE_DIR', dirname( __DIR__ ) . '/digitalisimo-store/' );
define( 'DIGITALISIMO_STORE_FILE', WP_PLUGIN_DIR . '/digitalisimo-store/digitalisimo-store.php' );
define( 'DIGITALISIMO_STORE_VERSION', '1.0.0' );
$module = DIGITALISIMO_STORE_DIR . 'modules/subscriptions/module.php';

@mkdir( WP_PLUGIN_DIR . '/copia-subscriptions-vieja', 0777, true );
file_put_contents( WP_PLUGIN_DIR . '/copia-subscriptions-vieja/principal.php', "<?php\n/**\n * Plugin Name: WooCommerce Subscriptions\n * Woo: 27147:6115e6d7e297b623a169fdcf5728b224\n */\n" );
@mkdir( WP_PLUGIN_DIR . '/otro-subscriptions', 0777, true );
file_put_contents( WP_PLUGIN_DIR . '/otro-subscriptions/otro.php', "<?php\n/**\n * Plugin Name: Otro de suscripciones\n */\n" );
@mkdir( WP_PLUGIN_DIR . '/suscripciones', 0777, true );
file_put_contents( WP_PLUGIN_DIR . '/suscripciones/principal.php', "<?php\n/**\n * Plugin Name: Copia\n * Woo: 27147:6115e6d7e297b623a169fdcf5728b224\n */\n" );
foreach ( array( 'woocommerce-subscriptions', 'suscripciones-1.2' ) as $folder ) { @mkdir( WP_PLUGIN_DIR . '/' . $folder, 0777, true ); file_put_contents( WP_PLUGIN_DIR . '/' . $folder . '/woocommerce-subscriptions.php', "<?php\n" ); }
register_shutdown_function( static function () { foreach ( glob( WP_PLUGIN_DIR . '/*/*.php' ) as $f ) @unlink( $f ); foreach ( glob( WP_PLUGIN_DIR . '/*' ) as $d ) @rmdir( $d ); @rmdir( WP_PLUGIN_DIR ); } );

// Lo que usan los avisos y la red.
function wp_register_style() {} function wp_style_is() { return false; } function wp_enqueue_style() {} function plugins_url( $p = '', $f = '' ) { return 'https://tienda.test/' . $p; }
function is_admin() { return true; } function wp_doing_ajax() { return false; } function get_current_screen() { return null; }
function get_user_meta() { return ''; } function update_user_meta() { return true; } function wp_create_nonce( $a ) { return md5( $a ); }
function wp_json_encode( $v ) { return json_encode( $v ); } function get_current_network_id() { return 1; }
function self_admin_url( $p = '' ) { return admin_url( $p ); }
$GLOBALS['t']['blogs'] = array();
function get_sites( $args = array() ) {
	$ids = array();
	foreach ( $GLOBALS['t']['blogs'] as $id => $blog ) if ( empty( $blog['archived'] ) ) $ids[] = $id;
	return ! empty( $args['count'] ) ? count( $ids ) : $ids;
}
function get_blog_option( $id, $key, $default = false ) { return $GLOBALS['t']['blogs'][ $id ][ $key ] ?? $default; }
// Cambiar de sitio: sus opciones y su prefijo de tablas.
$GLOBALS['t']['blog_stack'] = array();
function switch_to_blog( $id ) {
	$GLOBALS['t']['blog_stack'][] = array( $GLOBALS['t']['options'], $GLOBALS['wpdb']->prefix, $id );
	$GLOBALS['t']['options'] = $GLOBALS['t']['blogs'][ $id ];
	$GLOBALS['wpdb']->prefix = 'wp_' . $id . '_'; $GLOBALS['wpdb']->posts = 'wp_' . $id . '_posts'; $GLOBALS['wpdb']->postmeta = 'wp_' . $id . '_postmeta';
}
function restore_current_blog() {
	list( $options, $prefix, $id ) = array_pop( $GLOBALS['t']['blog_stack'] );
	$GLOBALS['t']['blogs'][ $id ] = $GLOBALS['t']['options']; // Lo escrito en ese sitio se queda en ese sitio.
	$GLOBALS['t']['options'] = $options;
	$GLOBALS['wpdb']->prefix = $prefix; $GLOBALS['wpdb']->posts = $prefix . 'posts'; $GLOBALS['wpdb']->postmeta = $prefix . 'postmeta';
}

require_once DIGITALISIMO_STORE_DIR . 'digitalisimo-ui/digitalisimo-ui.php';
require_once DIGITALISIMO_STORE_DIR . 'includes/class-digitalisimo-notices.php';
foreach ( array( 'originals', 'modules' ) as $part ) require_once DIGITALISIMO_STORE_DIR . 'includes/class-' . $part . '.php';
require_once DIGITALISIMO_STORE_DIR . 'modules/subscriptions/includes/digitalisimo/class-coexistence.php';
use Digitalisimo\Subscriptions\Coexistence as C;
use Digitalisimo\Store\Modules;
use Digitalisimo\Store\Originals;

$sites = static function ( array $active ) {
	$GLOBALS['t']['options']['active_plugins'] = $active;
	C::reset();
	Originals::reset();
};
$notice = static function () {
	Originals::reset();
	ob_start();
	Originals::notices();
	return (string) ob_get_clean();
};
$switch = static function ( $network = false, $confirm = false ) {
	$GLOBALS['t']['deactivated'] = array();
	C::reset();
	Originals::reset();
	$result = Originals::switch_module( 'subscriptions', $network, $confirm );
	C::reset();
	Originals::reset();
	return $result;
};
$ORIGINAL = 'woocommerce-subscriptions/woocommerce-subscriptions.php';

/* ---------------------------------------------------------------- Reconocer el original */
digi_check( C::is_original( $ORIGINAL ) && C::is_original( 'suscripciones-1.2/woocommerce-subscriptions.php' ), 'El original se reconoce por su archivo en cualquier carpeta.' );
digi_check( C::is_original( 'copia-subscriptions-vieja/principal.php' ), 'Y una copia renombrada, por la cabecera «Woo: 27147:».' );
digi_check( ! C::is_original( 'digitalisimo-store/digitalisimo-store.php' ) && ! C::is_original( 'otro-subscriptions/otro.php' ) && ! C::is_original( 'woocommerce/woocommerce.php' ), 'Nunca Tienda ni otros.' );
digi_check( ! C::is_original( 'borrado-por-ftp/woocommerce-subscriptions.php' ), 'Un original activo cuyo archivo ya no existe no cuenta (WordPress no lo carga).' );

$sites( array( 'woocommerce/woocommerce.php', 'digitalisimo-store/digitalisimo-store.php' ) );
digi_check( ! C::original_active() && '' === Originals::active( 'subscriptions' ), 'Sin el original, no hay convivencia que resolver.' );
$sites( array( 'woocommerce/woocommerce.php', 'digitalisimo-store/digitalisimo-store.php', $ORIGINAL ) );
digi_check( C::original_active() && $ORIGINAL === Originals::active( 'subscriptions' ) && ! Originals::network_wide( $ORIGINAL ), 'Activo en el sitio: lo ven el módulo y Tienda.' );
$sites( array( 'woocommerce/woocommerce.php', 'digitalisimo-store/digitalisimo-store.php', 'copia-subscriptions-vieja/principal.php' ) );
digi_check( C::original_active() && 'copia-subscriptions-vieja/principal.php' === Originals::active( 'subscriptions' ), 'Tienda también reconoce la copia renombrada (su carpeta sólo dice «subscriptions»).' );
$sites( array( 'woocommerce/woocommerce.php', 'digitalisimo-store/digitalisimo-store.php', 'suscripciones/principal.php' ) );
digi_check( 'suscripciones/principal.php' === Originals::active( 'subscriptions' ), 'Tienda reconoce una copia renombrada en cualquier carpeta, aunque su ruta no diga «subscription» ni «woo» (si no, sus clases chocarían con las del módulo).' );
$heads = get_option( Originals::WOO_CACHE );
digi_check( is_array( $heads ) && array( '27147' ) === $heads['ids']['suscripciones/principal.php'] && array() === $heads['ids']['woocommerce/woocommerce.php'], 'Las cabeceras «Woo:» de los activos se guardan y se vuelven a leer sólo cuando cambia la lista.' );
$sites( array( 'woocommerce/woocommerce.php', 'borrado-por-ftp/woocommerce-subscriptions.php' ) );
digi_check( '' === Originals::active( 'subscriptions' ), 'Para Tienda, un original borrado por FTP tampoco cuenta.' );
$GLOBALS['t']['multisite'] = true;
$GLOBALS['t']['site_options']['active_sitewide_plugins'] = array( 'copia-subscriptions-vieja/principal.php' => time() );
$sites( array( 'woocommerce/woocommerce.php' ) );
digi_check( C::original_active() && C::original_network_wide() && Originals::network_wide( Originals::active( 'subscriptions' ) ), 'Activo en toda la red (también una copia renombrada).' );
$GLOBALS['t']['multisite'] = false;
$GLOBALS['t']['site_options'] = array();

/* ---------------------------------------------------------------- Apagado de fábrica y dormido */
$defs = Modules::definitions();
digi_check( $defs['subscriptions']['available'] && is_callable( $defs['subscriptions']['switch'] ) && is_callable( $defs['subscriptions']['live'] ), 'Suscripciones ya es un módulo disponible de Tienda, con cambio en un clic.' );
digi_check( array() === Modules::enabled() && 'off' === Modules::state( 'subscriptions' ), 'De fábrica está apagado.' );
$sites( array( 'woocommerce/woocommerce.php', 'digitalisimo-store/digitalisimo-store.php', $ORIGINAL ) );
$enabled = Modules::enable( 'subscriptions' );
digi_check( is_array( $enabled ) && 'sleeping' === $enabled['state'] && true === $enabled['original_active'], 'Encenderlo con el original activo lo deja dormido.' );
$classes = get_declared_classes();
Modules::load();
digi_check( ! Modules::is_loaded( 'subscriptions' ) && ! class_exists( 'WC_Subscriptions', false ) && ! function_exists( 'digitalisimo_subscriptions_autoload' ) && array() === array_diff( get_declared_classes(), $classes ), 'Dormido, Tienda no carga el módulo: ninguna clase del núcleo ni el cargador.' );
$loaded = require $module;
digi_check( false === $loaded && ! class_exists( 'WC_Subscriptions', false ) && ! function_exists( 'digitalisimo_subscriptions_autoload' ) && ! defined( 'DIGITALISIMO_SUBSCRIPTIONS_FILE' ), 'Su arranque, pedido directo con el original activo, tampoco declara nada (devuelve false).' );

/* ---------------------------------------------------------------- El aviso y el cambio: datos que se pueden usar */
$GLOBALS['t']['caps'] = array( 'activate_plugins' => true, 'manage_woocommerce' => true );
$GLOBALS['t']['options']['wcs_plugin_version'] = '8.5.0';
$html = $notice();
digi_check( false !== strpos( $html, 'dormido' ) && false !== strpos( $html, 'primero actualiza el original' ) && false === strpos( $html, 'action=digitalisimo_store_switch' ) && false !== strpos( $html, 'is-dismissible' ), 'Con datos de antes de 9.0, el aviso (con la X) pide actualizar el original y no ofrece el botón.' );
$r = $switch();
digi_check( is_wp_error( $r ) && 'digitalisimo_store_switch_blocked' === $r->get_error_code() && array() === $GLOBALS['t']['deactivated'], 'Y el cambio no desactiva nada.' );
$GLOBALS['t']['options']['wcs_plugin_version'] = '9.5.0';
$r = $switch();
digi_check( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'más nueva' ) && array() === $GLOBALS['t']['deactivated'], 'Datos de un original más nuevo que 9.4.2: no se cambia.' );
unset( $GLOBALS['t']['options']['wcs_plugin_version'] );
$GLOBALS['t']['options']['woocommerce_subscriptions_active_version'] = '3.0.0';
$r = $switch();
digi_check( is_wp_error( $r ) && array() === $GLOBALS['t']['deactivated'], 'Datos de antes de 7.7 (sin versión del plugin): tampoco.' );
unset( $GLOBALS['t']['options']['woocommerce_subscriptions_active_version'] );
$GLOBALS['t']['options']['wcs_plugin_version'] = '9.4.2';

$GLOBALS['wpdb']->answers = array( "m.meta_key = '_payment_method' AND m.meta_value = 'paypal'" => '2' );
$html = $notice();
$r    = $switch();
digi_check( false !== strpos( $html, 'PayPal' ) && false === strpos( $html, 'action=digitalisimo_store_switch' ) && is_wp_error( $r ) && array() === $GLOBALS['t']['deactivated'], 'Con suscripciones vivas de PayPal Standard o Reference: se explica y el cambio no se hace (PayPal seguiría cobrando sin que nadie lo atienda).' );
$GLOBALS['t']['options']['woocommerce_custom_orders_table_enabled'] = 'yes';
$GLOBALS['wpdb']->answers = array( "o.type = 'shop_subscription' AND o.payment_method = 'paypal'" => '1' );
digi_check( is_wp_error( $switch() ), 'También con HPOS (tablas de pedidos de WooCommerce).' );
unset( $GLOBALS['t']['options']['woocommerce_custom_orders_table_enabled'] );
$GLOBALS['wpdb']->answers = array();

/* ---------------------------------------------------------------- Lo que deja de funcionar se acepta */
$GLOBALS['t']['options']['woocommerce_subscriptions_gifting_enable_gifting'] = 'yes';
$html = $notice();
digi_check( false !== strpos( $html, 'suscripciones de regalo' ) && false !== strpos( $html, 'confirm=1' ) && false !== strpos( $html, 'Entiendo' ), 'Con Regalos encendido, el aviso dice qué deja de funcionar y el botón lo acepta.' );
$r = $switch();
digi_check( is_wp_error( $r ) && 'digitalisimo_store_switch_confirm' === $r->get_error_code() && array() === $GLOBALS['t']['deactivated'], 'Sin aceptarlo, no se hace el cambio.' );
unset( $GLOBALS['t']['options']['woocommerce_subscriptions_gifting_enable_gifting'] );
$GLOBALS['wpdb']->answers = array( "meta_key = '_wcsatt_schemes'" => '1' );
digi_check( false !== strpos( $notice(), 'All Products for Subscriptions' ), 'Los planes en productos normales también se avisan.' );
$GLOBALS['wpdb']->answers = array( "meta_key = '_subscription_downloads_ids'" => '1' );
digi_check( false !== strpos( $notice(), 'descargas ligadas a suscripciones' ), 'Y las descargas por suscripción.' );
$GLOBALS['wpdb']->answers = array();

/* ---------------------------------------------------------------- El cambio en el sitio */
$html = $notice();
digi_check( false !== strpos( $html, 'action=digitalisimo_store_switch' ) && false !== strpos( $html, 'module=subscriptions' ) && false === strpos( $html, 'confirm=1' ), 'Con datos de 9.4.2 y nada que se pierda, el aviso trae el botón del cambio.' );
$GLOBALS['t']['actions'] = array();
as_schedule_single_action( time() + DAY_IN_SECONDS, 'woocommerce_scheduled_subscription_payment', array( 'subscription_id' => 7 ), 'wc_subscription_scheduled_event' );
$r = $switch();
digi_check( is_array( $r ) && $ORIGINAL === $r['deactivated'] && array( array( array( $ORIGINAL ), false ) ) === $GLOBALS['t']['deactivated'], 'El cambio desactiva el original en el sitio.' );
digi_check( ! in_array( $ORIGINAL, get_option( 'active_plugins' ), true ) && is_file( WP_PLUGIN_DIR . '/' . $ORIGINAL ) && 'on' === Modules::state( 'subscriptions' ), 'El original queda inactivo, no borrado, y el módulo despierta.' );
$mark = get_option( C::SWITCHED_OPTION );
digi_check( is_array( $mark ) && $ORIGINAL === $mark['from'] && '9.4.2' === $mark['version'] && 1 === $r['adopted']['pending'] && 'same-data' === $r['adopted']['adopted'], 'Deja la marca para confirmar las tareas programadas en la carga siguiente (los datos son los mismos: no se importa nada).' );
digi_check( 0 === get_option( 'digitalisimo_subscriptions_resume' )['since'], 'Tras el cambio en un clic, lo que el original dejó atrasado no se cobra solo: la marca no lleva ventana.' );

/* ---------------------------------------------------------------- Con el módulo encendido, el original no se activa */
$links = Originals::action_links( array( 'activate' => '<a href="x">Activar</a>', 'delete' => '<a>Borrar</a>' ), $ORIGINAL );
digi_check( false === strpos( $links['activate'], '<a' ) && isset( $links['delete'] ), 'En Plugins, «Activar» del original se cambia por la explicación (se puede borrar).' );
$_REQUEST = array( 'action' => 'activate', 'plugin' => $ORIGINAL );
$GLOBALS['t']['died'] = null;
try { Originals::intercept_activation(); } catch ( RuntimeException $e ) {}
digi_check( null !== $GLOBALS['t']['died'] && false !== strpos( (string) $GLOBALS['t']['died'], 'Suscripciones' ), 'Activarlo desde Plugins se detiene y se explica.' );
$_REQUEST = array( 'action' => 'activate', 'plugin' => 'copia-subscriptions-vieja/principal.php' );
$GLOBALS['t']['died'] = null;
try { Originals::intercept_activation(); } catch ( RuntimeException $e ) {}
digi_check( null !== $GLOBALS['t']['died'], 'También una copia renombrada.' );
$_REQUEST = array();

/* ---------------------------------------------------------------- En una red */
$GLOBALS['t']['multisite'] = true;
$GLOBALS['t']['site_options']['active_sitewide_plugins'] = array( $ORIGINAL => time() );
$ready = array( 'active_plugins' => array( 'digitalisimo-store/digitalisimo-store.php' ), Modules::OPTION => array( 'rules', 'subscriptions' ) );
$GLOBALS['t']['blogs'] = array( 1 => array( 'blogname' => 'Principal' ) + $ready, 2 => array( 'blogname' => 'Sucursal' ) + $ready );
$r = $switch( true );
digi_check( is_wp_error( $r ) && 'digitalisimo_store_switch_network' === $r->get_error_code() && array() === $GLOBALS['t']['deactivated'], 'Activo en la red: un administrador de sitio no lo desactiva en toda la red.' );
$GLOBALS['t']['caps']['manage_network_plugins'] = true;
$GLOBALS['t']['blogs'][2] = array( 'blogname' => 'Sucursal', 'active_plugins' => array() );
$r = $switch( true );
digi_check( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'Sucursal' ) && false === strpos( $r->get_error_message(), 'Principal' ) && array() === $GLOBALS['t']['deactivated'], 'Un sitio sin Tienda con Suscripciones encendido se quedaría sin renovaciones: no se hace, y se dice cuál.' );
$GLOBALS['t']['blogs'][2] = array( 'blogname' => 'Sucursal', 'active_plugins' => array( 'digitalisimo-store/digitalisimo-store.php' ), Modules::OPTION => array( 'rules' ) );
digi_check( is_wp_error( $switch( true ) ), 'Con Tienda activo pero el módulo apagado, tampoco.' );
$GLOBALS['t']['blogs'][2] = array( 'blogname' => 'Sucursal' ) + $ready;
$GLOBALS['t']['blogs'][3] = array( 'blogname' => 'Archivado', 'archived' => 1 );
$GLOBALS['t']['blogs'][2]['wcs_plugin_version'] = '8.5.0';
$r = $switch( true );
digi_check( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'Sucursal: Los datos' ) && array() === $GLOBALS['t']['deactivated'], 'Cada sitio de la red se revisa con sus propios datos: uno de antes de 9.0 detiene el cambio en toda la red.' );
$GLOBALS['t']['blogs'][2]['wcs_plugin_version'] = '9.4.2';
$GLOBALS['wpdb']->answers = array( "wp_2_postmeta m ON m.post_id = p.ID AND m.meta_key = '_payment_method' AND m.meta_value = 'paypal'" => '1' );
$r = $switch( true );
digi_check( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'PayPal' ) && array() === $GLOBALS['t']['deactivated'], 'Y uno con PayPal vivo, aunque el sitio desde el que se hace no lo tenga (un sitio archivado no cuenta).' );
$GLOBALS['wpdb']->answers = array();
$r = $switch( false );
digi_check( is_wp_error( $r ) && 'digitalisimo_store_switch_network' === $r->get_error_code() && array() === $GLOBALS['t']['deactivated'], 'Con todos listos, hace falta confirmar que se desactiva en toda la red.' );
$r = $switch( true );
digi_check( is_array( $r ) && array( array( array( $ORIGINAL ), true ) ) === $GLOBALS['t']['deactivated'] && empty( $GLOBALS['t']['site_options']['active_sitewide_plugins'] ), 'Confirmado, se desactiva el original en toda la red.' );
$GLOBALS['t']['multisite'] = false;
$GLOBALS['t']['site_options'] = array();

/* ---------------------------------------------------------------- Despierto sin el cambio: las mismas reglas */
// El original se desactivó a mano (sin el botón): el módulo despierta, pero sólo trabaja con datos que puede usar.
$sites( array( 'woocommerce/woocommerce.php', 'digitalisimo-store/digitalisimo-store.php' ) );
delete_option( 'digitalisimo_subscriptions_ready' );
$GLOBALS['wpdb']->answers = array( "m.meta_key = '_payment_method' AND m.meta_value = 'paypal'" => '4' );
$classes = get_declared_classes();
Modules::load();
digi_check( 'blocked' === Modules::state( 'subscriptions' ) && false !== strpos( Modules::reason( 'subscriptions' ), 'PayPal' ) && ! Modules::is_loaded( 'subscriptions' ) && ! class_exists( 'WC_Subscriptions', false ), 'Con PayPal vivo queda detenido y no se carga (PayPal seguiría cobrando y el módulo mandaría facturas: cobro doble).' );
digi_check( false !== strpos( $notice(), 'detenido' ), 'El aviso de Tienda dice que está detenido y por qué.' );
$GLOBALS['wpdb']->answers = array();
digi_check( 'blocked' === Modules::state( 'subscriptions' ), 'El motivo se recuerda unos minutos (no se cuenta PayPal en cada visita).' );
unset( $GLOBALS['t']['transients']['digitalisimo_subscriptions_not_ready'] );
digi_check( 'on' === Modules::state( 'subscriptions' ) && '9.4.2' === get_option( 'digitalisimo_subscriptions_ready' ), 'Resuelto, trabaja, y lo comprobado se recuerda por versión de datos.' );
$GLOBALS['t']['options']['wcs_plugin_version'] = '9.6.0';
digi_check( 'blocked' === Modules::state( 'subscriptions' ) && false !== strpos( Modules::reason( 'subscriptions' ), 'más nueva' ), 'Datos de un original más nuevo: detenido.' );
unset( $GLOBALS['t']['transients']['digitalisimo_subscriptions_not_ready'] );
$GLOBALS['t']['options']['wcs_plugin_version'] = '9.4.2';

/* ---------------------------------------------------------------- Apagar el módulo */
// Dormido, apagarlo no pide confirmar ni toca las opciones del original (que sigue activo).
$sites( array( 'woocommerce/woocommerce.php', 'digitalisimo-store/digitalisimo-store.php', $ORIGINAL ) );
$GLOBALS['t']['options']['woocommerce_subscriptions_is_active'] = true;
$GLOBALS['wpdb']->answers = array( "post_type = 'shop_subscription' AND post_status IN ('wc-active'" => '3' );
$r = Modules::disable( 'subscriptions' );
digi_check( is_array( $r ) && 0 === $r['live'] && true === get_option( 'woocommerce_subscriptions_is_active' ), 'Dormido, se apaga sin confirmar y sin tocar las opciones del original.' );
Modules::enable( 'subscriptions' );
digi_check( is_array( get_option( 'digitalisimo_subscriptions_resume' ) ) && 0 === get_option( 'digitalisimo_subscriptions_resume' )['since'] && false === get_option( 'digitalisimo_subscriptions_ready' ), 'Encenderlo deja la marca para poner al día lo que venció mientras estaba apagado, y olvida lo comprobado (los datos pudieron cambiar).' );
$sites( array( 'woocommerce/woocommerce.php', 'digitalisimo-store/digitalisimo-store.php' ) );
// El original deja de estar: el módulo trabaja (y puede apagarse con sus suscripciones vivas).
$switch_old = $GLOBALS['t']['options']['active_plugins'];
$GLOBALS['t']['options']['active_plugins'] = array( 'woocommerce/woocommerce.php', 'digitalisimo-store/digitalisimo-store.php', $ORIGINAL );
$GLOBALS['t']['site_options']['active_sitewide_plugins'] = array( $ORIGINAL => time() );
$GLOBALS['t']['multisite'] = true;
$GLOBALS['t']['blogs'] = array( 1 => array( 'blogname' => 'Principal' ) + $ready );
$r = $switch( true );
digi_check( is_wp_error( $r ) && 'digitalisimo_store_switch_failed' === $r->get_error_code(), 'Activo en la red y en el sitio a la vez: tras desactivarlo de la red sigue activo, y el cambio no se da por hecho.' );
$GLOBALS['t']['multisite'] = false;
$GLOBALS['t']['site_options'] = array();
$GLOBALS['t']['options']['active_plugins'] = $switch_old;

Originals::reset();
$GLOBALS['t']['options']['woocommerce_subscriptions_is_active'] = true;
$GLOBALS['t']['options']['rewrite_rules'] = array( 'mi-cuenta/suscripciones/?$' => 'index.php' );
$GLOBALS['wpdb']->answers = array( "post_type = 'shop_subscription' AND post_status IN ('wc-active'" => '3' );
digi_check( 3 === C::live() && 3 === Modules::live_subscriptions(), 'Cuenta las suscripciones vivas sin cargar el módulo.' );
Modules::plugin_activated();
digi_check( is_array( get_option( 'digitalisimo_subscriptions_resume' ) ), 'Activar Tienda con el módulo encendido también deja la marca de la puesta al día.' );
$r = Modules::disable( 'subscriptions' );
digi_check( is_wp_error( $r ) && 'digitalisimo_store_module_live' === $r->get_error_code() && false !== strpos( $r->get_error_message(), 'no se renuevan' ) && false !== strpos( $r->get_error_message(), 'se te pregunta' ) && false !== strpos( $r->get_error_message(), 'WooCommerce Subscriptions' ) && Modules::is_enabled( 'subscriptions' ), 'Con suscripciones vivas, apagarlo pide confirmar y dice qué pasa (no se renuevan; al volver, lo atrasado se pregunta) y los pasos de la vuelta al original.' );
$r = Modules::disable( 'subscriptions', true );
digi_check( is_array( $r ) && ! Modules::is_enabled( 'subscriptions' ) && ! isset( $GLOBALS['t']['options']['woocommerce_subscriptions_is_active'] ) && ! isset( $GLOBALS['t']['options']['rewrite_rules'] ), 'Confirmado, se apaga como se desactivaba el original: deja de contar como activo y Mi cuenta se regenera sin sus direcciones.' );
$GLOBALS['t']['options']['woocommerce_custom_orders_table_enabled'] = 'yes';
$GLOBALS['wpdb']->answers = array( "type = 'shop_subscription' AND status IN ('wc-active'" => '5' );
digi_check( 5 === C::live(), 'También cuenta con HPOS.' );
unset( $GLOBALS['t']['options']['woocommerce_custom_orders_table_enabled'] );
$GLOBALS['wpdb']->answers = array();

/* ---------------------------------------------------------------- Revisión crítica 1: la hora del apagado */
$sites( array( 'woocommerce/woocommerce.php', 'digitalisimo-store/digitalisimo-store.php' ) );
Modules::enable( 'subscriptions' );
Modules::disable( 'subscriptions', true );
$stopped = (int) get_option( 'digitalisimo_subscriptions_stopped_at' );
digi_check( $stopped > 0, 'Apagarlo (despierto) guarda la hora del apagado.' );
Modules::enable( 'subscriptions' );
$mark = get_option( 'digitalisimo_subscriptions_resume' );
digi_check( is_array( $mark ) && $stopped === $mark['since'] && false === get_option( 'digitalisimo_subscriptions_stopped_at' ), 'Al volver a encenderlo, la marca lleva esa hora (sólo lo que venció desde entonces puede cobrarse solo).' );

// Activar el original (por ejemplo, para volver a él) invalida la hora: lo que él deje atrasado no se cobra solo al volver.
Modules::disable( 'subscriptions', true );
digi_check( 0 < (int) get_option( 'digitalisimo_subscriptions_stopped_at' ), '(Apagado de nuevo: hay hora.)' );
Modules::original_activated( 'otro-subscriptions/otro.php' );
digi_check( 0 < (int) get_option( 'digitalisimo_subscriptions_stopped_at' ), 'Activar otro plugin no la toca.' );
Modules::original_activated( $ORIGINAL );
digi_check( false === get_option( 'digitalisimo_subscriptions_stopped_at' ), 'Activar el original la borra.' );
Modules::enable( 'subscriptions' );
digi_check( 0 === get_option( 'digitalisimo_subscriptions_resume' )['since'], 'Y al volver a encender, sólo se lista (sin ventana).' );
// Desactivar el original con el módulo encendido (a mano o con el cambio): despierta, y lo atrasado sólo se lista.
update_option( 'digitalisimo_subscriptions_resume', array( 'at' => 1, 'since' => 123 ) );
Modules::original_deactivated( $ORIGINAL );
digi_check( 0 === get_option( 'digitalisimo_subscriptions_resume' )['since'], 'Desactivar el original con el módulo encendido deja la marca sin ventana.' );
Modules::disable( 'subscriptions', true );
digi_check( 0 < (int) get_option( 'digitalisimo_subscriptions_stopped_at' ) && false === get_option( 'woocommerce_subscriptions_is_active' ), '(Apagado: hay hora y ya no cuenta como activo.)' );
update_option( 'woocommerce_subscriptions_is_active', true ); // El original corrió en medio (sin que Tienda lo viera) y la volvió a poner.
Modules::enable( 'subscriptions' );
digi_check( 0 === get_option( 'digitalisimo_subscriptions_resume' )['since'], 'Si el original volvió a marcarse activo en medio, no hay ventana.' );
delete_option( 'woocommerce_subscriptions_is_active' );
// Apagar el módulo detenido (nunca trabajó) no deja hora: al volver será como un primer encendido.
$GLOBALS['wp_version'] = '6.9';
digi_check( 'blocked' === Modules::state( 'subscriptions' ), '(Detenido.)' );
Modules::disable( 'subscriptions', true );
digi_check( false === get_option( 'digitalisimo_subscriptions_stopped_at' ), 'Apagarlo detenido no deja hora del apagado.' );
Modules::enable( 'subscriptions' );
digi_check( 0 === get_option( 'digitalisimo_subscriptions_resume' )['since'], 'Y al encenderlo otra vez, sólo se lista.' );
// Salir de «detenido» sin apagarlo: lo que venció mientras tanto se lista (nada se cobra solo).
delete_option( 'digitalisimo_subscriptions_resume' );
$GLOBALS['wpdb']->answers = array( "m.meta_key = '_payment_method' AND m.meta_value = 'paypal'" => '1' );
unset( $GLOBALS['wp_version'] );
delete_option( 'digitalisimo_subscriptions_ready' );
unset( $GLOBALS['t']['transients']['digitalisimo_subscriptions_not_ready'] );
digi_check( 'blocked' === Modules::state( 'subscriptions' ), '(Detenido por PayPal.)' );
$GLOBALS['wpdb']->answers = array();
unset( $GLOBALS['t']['transients']['digitalisimo_subscriptions_not_ready'] );
digi_check( 'on' === Modules::state( 'subscriptions' ) && 0 === get_option( 'digitalisimo_subscriptions_resume' )['since'], 'Al salir de «detenido», la marca sin ventana: lo atrasado se lista.' );
// Revisión final 1: una marca vieja CON ventana que quedó pendiente mientras estuvo detenido no sobrevive a la salida.
update_option( 'digitalisimo_subscriptions_resume', array( 'at' => time() - 99, 'since' => time() - 999 ) );
$GLOBALS['wpdb']->answers = array( "m.meta_key = '_payment_method' AND m.meta_value = 'paypal'" => '1' );
delete_option( 'digitalisimo_subscriptions_ready' );
unset( $GLOBALS['t']['transients']['digitalisimo_subscriptions_not_ready'] );
digi_check( 'blocked' === Modules::state( 'subscriptions' ), '(Detenido otra vez, con una marca vieja con ventana pendiente.)' );
$GLOBALS['wpdb']->answers = array();
unset( $GLOBALS['t']['transients']['digitalisimo_subscriptions_not_ready'] );
digi_check( 'on' === Modules::state( 'subscriptions' ) && 0 === get_option( 'digitalisimo_subscriptions_resume' )['since'], 'Al salir de «detenido», una marca vieja con ventana queda sin ventana (nada se cobra solo).' );
// Activar el original con una marca pendiente con ventana también la deja sin ventana.
update_option( 'digitalisimo_subscriptions_resume', array( 'at' => time() - 99, 'since' => time() - 999 ) );
Modules::original_activated( $ORIGINAL );
digi_check( 0 === get_option( 'digitalisimo_subscriptions_resume' )['since'], 'Activar el original deja sin ventana una marca pendiente.' );
// Revisión final 6: la salida por PayPal sólo como salida de «detenido» por PayPal.
$_REQUEST['_wpnonce'] = md5( Modules::PAYPAL_ACTION );
$GLOBALS['t']['caps'] = array( 'manage_woocommerce' => true, 'manage_options' => true );
$GLOBALS['t']['died'] = null;
try { Modules::handle_paypal_manual(); } catch ( RuntimeException $e ) {}
digi_check( null !== $GLOBALS['t']['died'] && empty( $GLOBALS['t']['post_meta'] ?? array() ), 'Con el módulo trabajando, un enlace viejo de la salida por PayPal no cambia nada.' );
unset( $_REQUEST['_wpnonce'] );

/* ---------------------------------------------------------------- Revisión crítica 2: PayPal manual y la salida de «detenido» */
$GLOBALS['wpdb']->log = array();
C::unsupported();
$paypal_sql = implode( ' ', array_filter( $GLOBALS['wpdb']->log, static function ( $q ) { return false !== strpos( $q, "'paypal'" ); } ) );
digi_check( false !== strpos( $paypal_sql, "_requires_manual_renewal' AND mm.meta_value = 'true'" ), 'El conteo de PayPal deja fuera las de renovación manual (sólo guardan el método con que se pagó; PayPal no las cobra).' );
$GLOBALS['t']['options']['woocommerce_custom_orders_table_enabled'] = 'yes';
$GLOBALS['wpdb']->log = array();
C::unsupported();
$paypal_sql = implode( ' ', array_filter( $GLOBALS['wpdb']->log, static function ( $q ) { return false !== strpos( $q, "'paypal'" ); } ) );
digi_check( false !== strpos( $paypal_sql, "om.meta_key = '_requires_manual_renewal' AND om.meta_value = 'true'" ), 'También con HPOS.' );
unset( $GLOBALS['t']['options']['woocommerce_custom_orders_table_enabled'] );
$GLOBALS['t']['post_meta'] = array();
function update_post_meta( $id, $key, $value ) { $GLOBALS['t']['post_meta'][ $id ][ $key ] = $value; return true; }
$GLOBALS['wpdb']->answers = array( 'SELECT p.ID FROM' => array( 7, 8 ) );
update_option( 'digitalisimo_subscriptions_ready', '9.4.2' );
$moved = Modules::subscriptions_paypal_to_manual();
digi_check( 2 === $moved && 'true' === $GLOBALS['t']['post_meta'][7]['_requires_manual_renewal'] && 'true' === $GLOBALS['t']['post_meta'][8]['_requires_manual_renewal'] && false === get_option( 'digitalisimo_subscriptions_ready' ), 'La salida de «detenido»: confirmado que se cancelaron en PayPal, pasan a renovación manual sin editar la base, y los datos se vuelven a revisar.' );
$GLOBALS['wpdb']->answers = array();

/* ---------------------------------------------------------------- Revisión crítica 7 y 8: sin WooCommerce, WordPress */
$sites( array( 'digitalisimo-store/digitalisimo-store.php' ) );
digi_check( 'blocked' === Modules::state( 'subscriptions' ) && false !== strpos( Modules::reason( 'subscriptions' ), 'Requiere WooCommerce' ), 'Sin WooCommerce activo, Tienda se queda quieta (y WooCommerce se puede desactivar: no hay «Requires Plugins»).' );
$sites( array( 'woocommerce/woocommerce.php', 'digitalisimo-store/digitalisimo-store.php' ) );
$GLOBALS['wp_version'] = '6.9.1';
digi_check( 'blocked' === Modules::state( 'subscriptions' ) && false !== strpos( Modules::reason( 'subscriptions' ), 'WordPress 7.0' ), 'Suscripciones necesita WordPress 7.0 (como el original); Tienda se instala desde 6.0.' );
$GLOBALS['wp_version'] = '7.0.1';
digi_check( 'on' === Modules::state( 'subscriptions' ), 'Con WordPress 7.0 o más, trabaja.' );
unset( $GLOBALS['wp_version'] );

/* ---------------------------------------------------------------- Revisión crítica 9: permisos */
$GLOBALS['t']['caps'] = array( 'manage_woocommerce' => true );
digi_check( ! Modules::can_toggle( 'subscriptions' ) && Modules::can_toggle( 'rules' ), 'Un gestor de tienda enciende reglas, pero no Suscripciones (es como activar un plugin).' );
$GLOBALS['t']['caps'] = array( 'manage_woocommerce' => true, 'activate_plugins' => true );
digi_check( Modules::can_toggle( 'subscriptions' ), 'Quien puede activar plugins, sí.' );
$GLOBALS['t']['caps'] = array( 'manage_options' => true );
digi_check( Modules::can_toggle( 'subscriptions' ), 'Y quien administra el sitio.' );
$GLOBALS['t']['caps'] = array( 'manage_options' => true, 'manage_woocommerce' => true );
$sites( array( 'woocommerce/woocommerce.php', 'digitalisimo-store/digitalisimo-store.php', $ORIGINAL ) );
$html = $notice();
digi_check( false !== strpos( $html, 'dormido' ) && false !== strpos( $html, 'action=digitalisimo_store_switch' ), 'Revisión final 5: quien administra el sitio (sin menú de Plugins) ve el aviso de dormido y el cambio, coherente con encender.' );
$sites( array( 'woocommerce/woocommerce.php', 'digitalisimo-store/digitalisimo-store.php' ) );

/* ---------------------------------------------------------------- Revisión crítica 5: activar o desactivar Tienda en la red */
$GLOBALS['t']['multisite'] = true;
$GLOBALS['t']['blogs'] = array(
	1 => array( 'blogname' => 'Principal', 'active_plugins' => array( 'woocommerce/woocommerce.php' ), Modules::OPTION => array( 'subscriptions' ) ),
	2 => array( 'blogname' => 'Sucursal', 'active_plugins' => array( 'woocommerce/woocommerce.php' ), Modules::OPTION => array( 'subscriptions' ), 'woocommerce_subscriptions_is_active' => true ),
	3 => array( 'blogname' => 'Sin módulo', 'active_plugins' => array( 'woocommerce/woocommerce.php' ), Modules::OPTION => array( 'rules' ) ),
);
$GLOBALS['t']['blogs'][4] = array( 'blogname' => 'Detenido', 'active_plugins' => array( 'woocommerce/woocommerce.php' ), Modules::OPTION => array( 'subscriptions' ), 'wcs_plugin_version' => '8.5.0', 'digitalisimo_subscriptions_resume' => array( 'at' => 1, 'since' => 0 ) );
Modules::plugin_deactivated( true );
digi_check( ! isset( $GLOBALS['t']['blogs'][4]['digitalisimo_subscriptions_stopped_at'] ), 'Revisión final 1: en la red, un sitio detenido (nunca trabajó) no recibe hora de apagado aunque el módulo esté cargado en el sitio desde el que se desactiva.' );
digi_check( 0 < (int) ( $GLOBALS['t']['blogs'][1]['digitalisimo_subscriptions_stopped_at'] ?? 0 ) && 0 < (int) ( $GLOBALS['t']['blogs'][2]['digitalisimo_subscriptions_stopped_at'] ?? 0 ) && ! isset( $GLOBALS['t']['blogs'][2]['woocommerce_subscriptions_is_active'] ) && ! isset( $GLOBALS['t']['blogs'][3]['digitalisimo_subscriptions_stopped_at'] ), 'Desactivada en toda la red, cada sitio con Suscripciones guarda la hora del apagado y deja de contarlo como activo.' );
Modules::plugin_activated( true );
digi_check( is_array( $GLOBALS['t']['blogs'][1]['digitalisimo_subscriptions_resume'] ?? null ) && is_array( $GLOBALS['t']['blogs'][2]['digitalisimo_subscriptions_resume'] ?? null ) && ! isset( $GLOBALS['t']['blogs'][3]['digitalisimo_subscriptions_resume'] ), 'Activada en toda la red, cada sitio con Suscripciones recibe su marca de puesta al día.' );
digi_check( 0 < $GLOBALS['t']['blogs'][2]['digitalisimo_subscriptions_resume']['since'], 'Con la hora de su propio apagado.' );
digi_check( 0 === $GLOBALS['t']['blogs'][4]['digitalisimo_subscriptions_resume']['since'], 'Y el sitio detenido, sin ventana: la primera vez que trabaje ahí sólo lista.' );
$GLOBALS['t']['multisite'] = false;
digi_done( 'Convivencia del módulo Suscripciones' );
