<?php
/**
 * Registro de módulos y convivencia de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.3 y §3.2), con WordPress simulado:
 * - todos los módulos apagados de fábrica; encender, apagar, dependencias, «próximamente» y apagar con reglas
 *   encendidas sólo con confirmación; un módulo apagado no se carga;
 * - con el original activo (un plugin falso con su archivo o con la cabecera «Woo:» en otra carpeta, en el sitio o en
 *   toda la red) el módulo duerme y los demás siguen; un original borrado por FTP no cuenta;
 * - el cambio en un clic importa las reglas, desactiva el original en su mismo ámbito y enciende el módulo, sin borrar
 *   los datos del original; activar el original con el módulo encendido se detiene y se explica;
 * - los plugins de nicho agregan sus módulos y originales con filtros, sin pisar los propios, y se cargan en
 *   plugins_loaded; Tienda los avisa con `digitalisimo_store_loaded`;
 * - el CFDI no es un módulo de Tienda (decisión del dueño del 2026-11-30).
 * Falla sin el código: los archivos no existen.
 */
require __DIR__ . '/fixtures/store-wp.php';
define( 'DIGITALISIMO_STORE_DIR', realpath( __DIR__ . '/../digitalisimo-store' ) . '/' );
define( 'DIGITALISIMO_STORE_FILE', WP_PLUGIN_DIR . '/digitalisimo-store/digitalisimo-store.php' );
foreach ( array( 'conditions', 'originals', 'modules', 'admin', 'plugin' ) as $part ) require DIGITALISIMO_STORE_DIR . 'includes/class-' . $part . '.php';

use Digitalisimo\Store\Modules;
use Digitalisimo\Store\Originals;
use Digitalisimo\Store\Plugin;

class Died extends Exception {}
function wp_die( $message = '', $title = '', $args = array() ) { throw new Died( strip_tags( (string) $message ) ); }
function self_admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }

// 1. De fábrica: todo apagado, nada cargado; el CFDI no existe como módulo.
$defs = Modules::definitions();
store_check( array( 'rules', 'subscriptions', 'addons', 'codes', 'offers', 'onepage', 'campaigns', 'deferred', 'giftcards', 'funnels' ) === array_keys( $defs ), 'Los módulos de Tienda son los del reparto del dueño, en su orden.' );
store_check( ! isset( $defs['invoice'] ) && ! isset( $defs['cfdi'] ) && ! isset( $defs['bookings'] ) && ! isset( $defs['tickets'] ) && ! isset( $defs['vendors'] ) && ! isset( $defs['packages'] ), 'Ni CFDI, ni reservas, ni boletos, ni vendedores son módulos de Tienda.' );
store_check( array() === Modules::enabled() && 'off' === Modules::state( 'rules' ), 'De fábrica todos están apagados.' );
Modules::load();
store_check( ! Modules::is_loaded( 'rules' ) && ! class_exists( 'Digitalisimo\\Store\\Rules\\Runtime', false ), 'Apagado, el módulo no carga nada.' );
store_check( 'unavailable' === Modules::state( 'deferred' ) && is_wp_error( Modules::enable( 'deferred' ) ) && array() === Modules::enabled(), 'Un módulo «próximamente» no se enciende.' );
store_check( $defs['addons']['available'] && $defs['codes']['available'] && 'off' === Modules::state( 'addons' ) && 'off' === Modules::state( 'codes' ), 'Complementos y Códigos ya están en esta versión (fase 2), apagados de fábrica.' );
store_check( 'off' === Modules::state( 'subscriptions' ) && $defs['subscriptions']['available'], 'Suscripciones ya está en esta versión, apagado de fábrica.' );
store_check( is_wp_error( Modules::enable( 'nada' ) ) && is_wp_error( Modules::enable( 'invoice' ) ), 'Un módulo desconocido (también «invoice») no se enciende.' );

// 2. Encender y apagar.
$dry = Modules::enable( 'rules', true );
store_check( $dry['changed'] && array() === Modules::enabled(), 'enable con dry_run no cambia nada.' );
$on = Modules::enable( 'rules' );
store_check( $on['changed'] && 'on' === $on['state'] && array( 'rules' ) === get_option( Modules::OPTION ), 'enable guarda el módulo encendido en la opción del sitio.' );
store_check( ! Modules::enable( 'rules' )['changed'], 'Encender dos veces no duplica.' );
update_option( 'digitalisimo_store_rules', array( 'rabcdefg1' => array( 'enabled' => true, 'target' => 'payment' ), 'rabcdefg2' => array( 'enabled' => true, 'deleted' => time() ) ) );
$off = Modules::disable( 'rules' );
store_check( is_wp_error( $off ) && 'digitalisimo_store_module_live' === $off->get_error_code() && 1 === $off->get_error_data()['live'] && Modules::is_enabled( 'rules' ), 'Apagar con una regla encendida exige confirmar y dice cuántas son.' );
$off = Modules::disable( 'rules', true );
store_check( ! is_wp_error( $off ) && $off['changed'] && ! Modules::is_enabled( 'rules' ) && isset( get_option( 'digitalisimo_store_rules' )['rabcdefg1'] ), 'Con confirmación se apaga y las reglas no se borran.' );
Modules::enable( 'rules' );
Modules::load();
store_check( Modules::is_loaded( 'rules' ) && class_exists( 'Digitalisimo\\Store\\Rules\\Runtime', false ), 'Encendido, el módulo se carga.' );

// 3. Dormido con el original activo; un original borrado no cuenta; detección por la cabecera «Woo:».
store_test_activate_plugin( 'woocommerce-conditional-shipping-and-payments/woocommerce-conditional-shipping-and-payments.php' );
Originals::reset();
store_check( 'sleeping' === Modules::state( 'rules' ) && array( 'rules' => 'woocommerce-conditional-shipping-and-payments/woocommerce-conditional-shipping-and-payments.php' ) === Originals::sleeping(), 'Con el original activo, el módulo duerme.' );
store_check( '' === Originals::active( 'addons' ) && 'off' === Modules::state( 'addons' ), 'Los demás módulos no se ven afectados.' );
unlink( WP_PLUGIN_DIR . '/woocommerce-conditional-shipping-and-payments/woocommerce-conditional-shipping-and-payments.php' ); Originals::reset();
store_check( 'on' === Modules::state( 'rules' ), 'Un original activo pero borrado por FTP no duerme al módulo.' );
update_option( 'active_plugins', array() );
store_test_activate_plugin( 'mi-woo-copia/principal.php', " * Woo: 680253:abcdef\n" ); Originals::reset();
store_check( 'mi-woo-copia/principal.php' === Originals::active( 'rules' ), 'Una copia renombrada se reconoce por su cabecera «Woo: 680253:».' );
update_option( 'active_plugins', array() );
store_test_activate_plugin( 'otro-plugin/principal.php', " * Woo: 680253:abcdef\n" ); Originals::reset();
store_check( 'otro-plugin/principal.php' === Originals::active( 'rules' ), 'Una copia renombrada se reconoce en cualquier carpeta (con un nombre cualquiera sus clases podrían chocar con las del módulo).' );
$saved = get_option( Originals::WOO_CACHE );
store_check( is_array( $saved ) && array( '680253' ) === $saved['ids']['otro-plugin/principal.php'], 'Las cabeceras «Woo:» de los activos se guardan: se vuelven a leer sólo cuando cambia la lista de activos (barato en cada carga).' );
update_option( 'active_plugins', array() );
$GLOBALS['wp']['multisite'] = true;
store_test_activate_plugin( 'csp/woocommerce-conditional-shipping-and-payments.php', '', true ); Originals::reset();
store_check( 'sleeping' === Modules::state( 'rules' ) && Originals::network_wide( 'csp/woocommerce-conditional-shipping-and-payments.php' ), 'Activo en toda la red, también duerme.' );

// 4. El cambio en un clic: importa, desactiva en el mismo ámbito (la red) y deja el módulo encendido.
update_option( 'wccsp_restrictions_global_settings', array( 'payment_gateways' => array( array( 'gateways' => array( 'cod' ), 'conditions' => array( array( 'condition_id' => 'cart_total', 'modifier' => 'gte', 'value' => '9000' ) ) ) ) ) );
// Activado en toda la red: desactivarlo lo apaga en todos los sitios, así que hace falta poder administrar la red y confirmarlo.
$denied = Originals::switch_module( 'rules', true );
store_check( is_wp_error( $denied ) && 'digitalisimo_store_switch_network' === $denied->get_error_code() && array() === $GLOBALS['wp']['deactivated'], 'Un administrador de sitio no desactiva el original de toda la red.' );
$GLOBALS['wp']['caps'][] = 'manage_network_plugins';
$unconfirmed = Originals::switch_module( 'rules' );
store_check( is_wp_error( $unconfirmed ) && array() === $GLOBALS['wp']['deactivated'] && 2 === count( get_option( 'digitalisimo_store_rules' ) ), 'Sin confirmar que se apaga en toda la red, no se hace nada (ni se importa).' );
$switch = Originals::switch_module( 'rules', true );
store_check( is_array( $switch ) && 'csp/woocommerce-conditional-shipping-and-payments.php' === $switch['deactivated'] && 1 === $switch['adopted']['created'], 'El clic importa la regla y desactiva el original.' );
store_check( array( array( 'csp/woocommerce-conditional-shipping-and-payments.php', true ) ) === $GLOBALS['wp']['deactivated'], 'Lo desactiva en la red, donde estaba activo.' );
store_check( 'on' === Modules::state( 'rules' ) && is_file( WP_PLUGIN_DIR . '/csp/woocommerce-conditional-shipping-and-payments.php' ) && false !== get_option( 'wccsp_restrictions_global_settings' ), 'El módulo queda encendido; el original y sus datos siguen ahí.' );
store_check( is_wp_error( Originals::switch_module( 'giftcards' ) ), 'Un módulo «próximamente» no ofrece el cambio.' );
$GLOBALS['wp']['multisite'] = false;

// 5. Activar el original con el módulo encendido se detiene y se explica.
$_REQUEST = array( 'action' => 'activate', 'plugin' => 'csp/woocommerce-conditional-shipping-and-payments.php' ); $died = '';
try { Originals::intercept_activation(); } catch ( Died $e ) { $died = $e->getMessage(); }
store_check( false !== strpos( $died, 'Reglas de pago y envío' ) && false !== strpos( $died, 'apaga primero' ), 'Activar el original se detiene con la explicación.' );
$_REQUEST = array( 'action' => '-1', 'action2' => 'activate-selected', 'checked' => array( 'akismet/akismet.php', 'x/woocommerce-conditional-shipping-and-payments.php' ) ); $died = '';
try { Originals::intercept_activation(); } catch ( Died $e ) { $died = $e->getMessage(); }
store_check( '' !== $died, 'También en la activación en lote (action2).' );
$_REQUEST = array( 'action' => 'activate', 'plugin' => 'akismet/akismet.php' ); $died = '';
try { Originals::intercept_activation(); } catch ( Died $e ) { $died = $e->getMessage(); }
store_check( '' === $died, 'Otro plugin se activa normal.' );
store_test_activate_plugin( 'renombrado-woo/principal.php', " * Woo: 680253:abc\n" );
$GLOBALS['wp']['options']['active_plugins'] = array_values( array_diff( get_option( 'active_plugins' ), array( 'renombrado-woo/principal.php' ) ) ); Originals::reset();
$_REQUEST = array( 'action' => 'activate', 'plugin' => 'renombrado-woo/principal.php' ); $died = '';
try { Originals::intercept_activation(); } catch ( Died $e ) { $died = $e->getMessage(); }
store_check( '' !== $died, 'Una copia renombrada (con la cabecera Woo:) tampoco se deja activar.' );
$links = Originals::action_links( array( 'activate' => '<a>Activar</a>', 'delete' => '<a>Borrar</a>' ), 'csp/woocommerce-conditional-shipping-and-payments.php' );
store_check( false !== strpos( $links['activate'], 'Ya lo hace DIGITALÍSIMO Tienda' ) && isset( $links['delete'] ), 'En Plugins, «Activar» del original se cambia por la explicación.' );
Modules::disable( 'rules', true );
$_REQUEST = array( 'action' => 'activate', 'plugin' => 'csp/woocommerce-conditional-shipping-and-payments.php' ); $died = '';
try { Originals::intercept_activation(); } catch ( Died $e ) { $died = $e->getMessage(); }
store_check( '' === $died, 'Con el módulo apagado, el original se puede volver a activar (la vuelta).' );
Modules::enable( 'rules' );

// 6. Plugins de nicho: sus módulos y originales por filtro, sin pisar los propios; carga en plugins_loaded y aviso.
$niche_file = ABSPATH . 'reservas-modulo.php';
file_put_contents( $niche_file, "<?php\n\$GLOBALS['niche_loaded'] = ( \$GLOBALS['niche_loaded'] ?? 0 ) + 1;\n" );
add_filter( 'digitalisimo_store_module_definitions', function ( $defs ) use ( $niche_file ) {
	$defs['bookings'] = array( 'name' => 'Reservas', 'description' => 'De DIGITALÍSIMO Reservas.', 'file' => $niche_file );
	$defs['rules']    = array( 'name' => 'Pisado', 'file' => $niche_file );
	$defs['bad id!']  = array( 'name' => 'Malo', 'file' => $niche_file );
	$defs['tickets']  = array( 'name' => 'Boletos', 'file' => $niche_file, 'depends' => array( 'no_existe' ) );
	return $defs;
} );
add_filter( 'digitalisimo_store_originals', function ( $map ) { $map['bookings'] = array( 'files' => array( 'woocommerce-bookings.php' ), 'woo' => array( '390890' ) ); $map['rules'] = array( 'files' => array( 'x.php' ) ); return $map; } );
$defs = Modules::definitions();
store_check( isset( $defs['bookings'] ) && 'Reglas de pago y envío' === $defs['rules']['name'] && ! isset( $defs['bad id!'] ), 'Un nicho agrega su módulo, no pisa uno propio y su id se valida.' );
store_check( false === $defs['tickets']['available'] && is_wp_error( Modules::enable( 'tickets' ) ), 'Un módulo de nicho que depende de algo inexistente no se enciende.' );
store_check( array( 'woocommerce-conditional-shipping-and-payments.php' ) === Originals::map()['rules']['files'] && isset( Originals::map()['bookings'] ), 'Un nicho declara el original de su módulo sin pisar los propios.' );
Modules::enable( 'bookings' );
Modules::load();
store_check( empty( $GLOBALS['niche_loaded'] ), 'El módulo de un nicho no se carga junto con los propios.' );
$announced = array();
add_action( 'digitalisimo_store_loaded', function ( $version ) use ( &$announced ) { $announced[] = $version; } );
Modules::load_external();
Plugin::announce();
store_check( 1 === $GLOBALS['niche_loaded'] && Modules::is_loaded( 'bookings' ) && array( Plugin::API_VERSION ) === $announced, 'En plugins_loaded se carga el módulo del nicho y Tienda avisa con la versión de su API.' );
store_test_activate_plugin( 'woocommerce-bookings/woocommerce-bookings.php' ); Originals::reset();
store_check( 'sleeping' === Modules::state( 'bookings' ), 'El módulo de un nicho también duerme con su original activo.' );

// 8. Fase 3: Ofertas, Pago en una página y Campañas de cupones, apagados de fábrica; duermen con su original (por su
// archivo o por la cabecera «Woo:») y el cambio en un clic usa los mismos datos. Ofertas trae, apagadas, las ofertas en el
// carrito del plugin de embudos y, como desactivarlo apaga también sus embudos, el dueño debe aceptarlo.
function sanitize_text_field( $text ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $text ) ) ); }
function sanitize_textarea_field( $text ) { return trim( strip_tags( (string) $text ) ); }
function store_test_get_posts( $args ) {
	$out = array();
	if ( in_array( $args['post_type'], array( 'wpfunnels', 'wpfunnel_steps' ), true ) ) {
		foreach ( $GLOBALS['fake_posts'] ?? array() as $id => $p ) if ( $p['type'] === $args['post_type'] && in_array( $p['status'], (array) $args['post_status'], true ) && ( empty( $args['meta_key'] ) || isset( $GLOBALS['wp']['posts_meta'][ $id ][ $args['meta_key'] ] ) ) ) $out[] = $id;
		return $out;
	}
	foreach ( $GLOBALS['wp']['posts_meta'] as $id => $meta ) if ( isset( $meta[ $args['meta_key'] ] ) ) $out[] = $id;
	return array_slice( $out, 0, $args['posts_per_page'] );
}
$GLOBALS['wp']['multisite'] = false;
update_option( 'active_plugins', array() ); Originals::reset();
$defs = Modules::definitions();
store_check( $defs['offers']['available'] && $defs['onepage']['available'] && $defs['campaigns']['available'] && 'off' === Modules::state( 'offers' ) && 'off' === Modules::state( 'onepage' ) && 'off' === Modules::state( 'campaigns' ), 'Ofertas, Pago en una página y Campañas ya están en esta versión (fase 3), apagados de fábrica.' );
foreach ( array( 'offers', 'onepage', 'campaigns' ) as $module ) Modules::enable( $module );
store_test_activate_plugin( 'wpfunnels/wpfnl.php' );
store_test_activate_plugin( 'woocommerce-one-page-checkout/woocommerce-one-page-checkout.php' );
store_test_activate_plugin( 'campanas-copia/main.php', " * Woo: 506329:abc\n" ); Originals::reset();
store_check( 'sleeping' === Modules::state( 'offers' ) && 'sleeping' === Modules::state( 'onepage' ) && 'sleeping' === Modules::state( 'campaigns' ) && 'on' === Modules::state( 'rules' ), 'Los tres duermen con su original (también una copia renombrada de campañas, por su cabecera «Woo:»); los demás siguen.' );
$switch = Originals::switch_module( 'onepage' );
store_check( is_array( $switch ) && 'woocommerce-one-page-checkout/woocommerce-one-page-checkout.php' === $switch['deactivated'] && 'same-data' === $switch['adopted']['adopted'] && 'on' === Modules::state( 'onepage' ), 'El cambio desde el pago en una página original usa sus mismos datos (su shortcode y _wcopc).' );
$switch = Originals::switch_module( 'campaigns' );
store_check( is_array( $switch ) && 'campanas-copia/main.php' === $switch['deactivated'] && 'same-data' === $switch['adopted']['adopted'] && 'on' === Modules::state( 'campaigns' ), 'El de campañas, también (la misma taxonomía).' );
$GLOBALS['fake_posts'] = array( 900 => array( 'type' => 'wpfunnels', 'status' => 'publish' ), 901 => array( 'type' => 'wpfunnel_steps', 'status' => 'publish' ) );
$GLOBALS['wp']['posts_meta'][901] = array( 'order-bump-settings' => array( array( 'product' => 11, 'discountOption' => 'discount-percentage', 'discountValue' => 10, 'isEnabled' => true ), array( 'quantity' => 1 ) ) );
store_test_activate_plugin( 'wpfunnels-pro/wpfnl-pro.php' ); Originals::reset();
// Revisión crítica A4 · el botón del cambio pide confirmar en el navegador lo que se apaga (D19).
function add_query_arg( $args, $url = '' ) { return $url . '?' . http_build_query( (array) $args ); }
function wp_nonce_url( $url, $action ) { return $url . '&_wpnonce=x'; }
class Digitalisimo_Notices { public static $shown = array(); public static function site( $id ) { return $id; } public static function show( $id, $type, $content, $args = array() ) { self::$shown[ $id ] = $content; } }
Originals::notices();
store_check( false !== strpos( Digitalisimo_Notices::$shown['store-sleeping-offers'] ?? '', 'onclick="return confirm(' ), 'A4: el botón del cambio de Ofertas pide confirmar en el navegador que los embudos se apagan.' );
$need = Originals::switch_module( 'offers' );
store_check( is_wp_error( $need ) && 'digitalisimo_store_switch_confirm' === $need->get_error_code() && false !== strpos( $need->get_error_message(), '1 embudo' ) && '' !== Originals::active( 'offers' ) && false === get_option( 'digitalisimo_store_offers' ), 'Con embudos publicados, el cambio de Ofertas dice que se apagan y pide aceptarlo (sin hacer nada antes).' );
$switch = Originals::switch_module( 'offers', false, true );
store_check( is_array( $switch ) && array( 'wpfunnels/wpfnl.php', 'wpfunnels-pro/wpfnl-pro.php' ) === $switch['deactivated_all'] && 1 === $switch['adopted']['created'] && 1 === $switch['adopted']['skipped'] && 'on' === Modules::state( 'offers' ) && '' === Originals::active( 'offers' ), 'Aceptado: trae su oferta en el carrito (la entrada sin producto se salta) y desactiva TODOS sus archivos activos (A4: el libre y el Pro).' );
$saved = get_option( 'digitalisimo_store_offers' );
$first = is_array( $saved ) ? reset( $saved ) : array();
store_check( false === $first['enabled'] && 'percent' === $first['discount_type'] && 10.0 === (float) $first['discount_value'] && 'step:901:0' === $first['source'] && 0 === Modules::live_offers(), 'La oferta traída queda apagada (allá sólo salía en su embudo) y recuerda de dónde vino.' );
$again = \Digitalisimo\Store\Offers\Import::run();
store_check( 0 === $again['created'] && 1 === $again['kept'] && 1 === count( get_option( 'digitalisimo_store_offers' ) ), 'Repetir no la duplica.' );
// Revisión 2 · 6: si alguno de los archivos del original está activo en la red (aquí el Pro), sólo quien administra la red
// puede hacer el cambio: el aviso no ofrece el botón.
$GLOBALS['wp']['multisite'] = true;
update_option( 'active_plugins', array( 'wpfunnels/wpfnl.php' ) );
$GLOBALS['wp']['site_options']['active_sitewide_plugins'] = array( 'wpfunnels-pro/wpfnl-pro.php' => time() ); Originals::reset();
$caps = $GLOBALS['wp']['caps'];
$GLOBALS['wp']['caps'] = array_values( array_diff( $caps, array( 'manage_network_plugins' ) ) );
Digitalisimo_Notices::$shown = array();
Originals::notices();
$shown = Digitalisimo_Notices::$shown['store-sleeping-offers'] ?? '';
store_check( false !== strpos( $shown, 'quien administra la red' ) && false === strpos( $shown, 'button-primary' ), 'Revisión 2: con el Pro activo en la red, el aviso no ofrece el botón a quien no administra la red.' );
$GLOBALS['wp']['caps'] = $caps;
update_option( 'active_plugins', array() ); $GLOBALS['wp']['site_options']['active_sitewide_plugins'] = array(); $GLOBALS['wp']['multisite'] = false; Originals::reset();
\Digitalisimo\Store\Offers\Offers::save( array( 'enabled' => true ), key( $saved ) );
$off = Modules::disable( 'offers' );
store_check( is_wp_error( $off ) && 'digitalisimo_store_module_live' === $off->get_error_code() && 1 === Modules::live_offers() && Modules::is_enabled( 'offers' ), 'Apagar Ofertas con una oferta encendida pide confirmar.' );
store_check( 0 === Modules::live_campaigns(), 'Sin base de datos, ninguna campaña con fechas (no truena).' );
$_REQUEST = array( 'action' => 'activate', 'plugin' => 'woocommerce-coupon-campaigns/woocommerce-coupon-campaigns.php' ); $died = '';
try { Originals::intercept_activation(); } catch ( Died $e ) { $died = $e->getMessage(); }
store_check( false !== strpos( $died, 'Campañas de cupones' ), 'Con Campañas encendido, su original no se deja activar.' );
Modules::disable( 'offers', true );

// 7. Fase 2: Complementos y Códigos duermen con su original (por archivo o por la cabecera «Woo:») y el cambio en un clic
// usa los mismos datos (Códigos además toma el tipo y los colores del original).
$GLOBALS['wp']['multisite'] = false;
update_option( 'active_plugins', array() ); Originals::reset();
Modules::enable( 'addons' ); Modules::enable( 'codes' );
store_check( 'on' === Modules::state( 'addons' ) && 'on' === Modules::state( 'codes' ), 'Complementos y Códigos se encienden.' );
store_test_activate_plugin( 'woocommerce-product-addons/woocommerce-product-addons.php' );
store_test_activate_plugin( 'barcodes-copia/main.php', " * Woo: 391708:abc\n" ); Originals::reset();
store_check( 'sleeping' === Modules::state( 'addons' ) && 'sleeping' === Modules::state( 'codes' ) && 'on' === Modules::state( 'rules' ), 'Duermen con su original (por su archivo y por su cabecera «Woo:»); los demás siguen.' );
$_REQUEST = array( 'action' => 'activate', 'plugin' => 'woocommerce-order-barcodes/woocommerce-order-barcodes.php' ); $died = '';
try { Originals::intercept_activation(); } catch ( Died $e ) { $died = $e->getMessage(); }
store_check( false !== strpos( $died, 'Códigos QR por pedido' ), 'Con Códigos encendido, el original no se deja activar.' );
update_option( 'wc_order_barcodes_type', 'qr' );
update_option( 'wc_order_barcodes_colours', array( 'foreground' => '#222222', 'background' => '#eeeeee' ) );
$switch = Originals::switch_module( 'codes' );
store_check( is_array( $switch ) && 'barcodes-copia/main.php' === $switch['deactivated'] && 'adopted' === $switch['adopted']['settings'] && 'on' === Modules::state( 'codes' ), 'El cambio desde el original de códigos lo desactiva y adopta su tipo y sus colores.' );
$codes = get_option( 'digitalisimo_store_codes' );
store_check( is_array( $codes ) && 'qr' === $codes['type'] && '#222222' === $codes['foreground'] && false === $codes['paid_only'], 'Los ajustes adoptados quedan en la opción del módulo.' );
$switch = Originals::switch_module( 'addons' );
store_check( is_array( $switch ) && 'same-data' === $switch['adopted']['adopted'] && 'on' === Modules::state( 'addons' ) && '' === Originals::active( 'addons' ), 'El cambio desde el original de complementos usa los mismos datos.' );
store_check( 0 === Modules::live_addons(), 'Sin base de datos, nada en uso (no truena).' );
// Revisión: con Box Office activo, sus boletos dependen del original de códigos; el cambio no se ofrece.
Modules::disable( 'codes' );
store_test_activate_plugin( 'woocommerce-order-barcodes/woocommerce-order-barcodes.php' );
store_test_activate_plugin( 'woocommerce-box-office/woocommerce-box-office.php' );
Modules::enable( 'codes' ); Originals::reset();
$blocked = Originals::switch_module( 'codes' );
store_check( is_wp_error( $blocked ) && 'digitalisimo_store_switch_blocked' === $blocked->get_error_code() && false !== strpos( $blocked->get_error_message(), 'Box Office' ) && '' !== Originals::active( 'codes' ), 'Con Box Office activo, el cambio desde el original de códigos se explica y no se hace.' );
update_option( 'active_plugins', array_values( array_diff( get_option( 'active_plugins' ), array( 'woocommerce-order-barcodes/woocommerce-order-barcodes.php', 'woocommerce-box-office/woocommerce-box-office.php' ) ) ) ); Originals::reset();
Modules::load();
store_check( Modules::is_loaded( 'addons' ) && Modules::is_loaded( 'codes' ) && class_exists( 'Digitalisimo\\Store\\Addons\\Cart', false ) && class_exists( 'Digitalisimo\\Store\\Codes\\Codes', false ), 'Encendidos y despiertos, se cargan.' );
store_done( 'Registro de módulos, convivencia con los originales y ganchos para los nichos' );
