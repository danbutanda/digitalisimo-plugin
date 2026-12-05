<?php
/**
 * Plugin Name: DIGITALÍSIMO Tienda
 * Description: Lo que le falta a la tienda, en un solo plugin con módulos que se encienden por separado (todos apagados de fábrica): reglas de pago y envío, suscripciones, complementos de producto, códigos QR por pedido, ofertas en el carrito y tras la compra, pago en una página y campañas de cupones, y en las próximas versiones tarjetas de regalo, anticipos y preventas y embudos. Sin WooCommerce activo no hace nada.
 * Version: 1.0.4
 * Update URI: https://github.com/danbutanda/digitalisimo-plugin/digitalisimo-store
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * WC requires at least: 11.1
 * WC tested up to: 11.3
 * Author: DIGITALÍSIMO
 * Text Domain: digitalisimo-store
 * Domain Path: /languages
 * License: GPL-3.0
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 *
 * Copyright © 2026 DIGITALÍSIMO. Los avisos de los orígenes de cada módulo están en NOTICES.md; los cambios, en
 * DIGITALISIMO_CHANGES.md; el texto de la licencia, en COPYING.
 */
defined( 'ABSPATH' ) || exit;
define( 'DIGITALISIMO_STORE_VERSION', '1.0.4' );
define( 'DIGITALISIMO_STORE_FILE', __FILE__ );
define( 'DIGITALISIMO_STORE_DIR', __DIR__ . '/' );

require_once DIGITALISIMO_STORE_DIR . 'digitalisimo-ui/digitalisimo-ui.php';
require_once DIGITALISIMO_STORE_DIR . 'includes/class-digitalisimo-notices.php';
require_once DIGITALISIMO_STORE_DIR . 'includes/class-digitalisimo-same-site.php';
require_once DIGITALISIMO_STORE_DIR . 'includes/class-digitalisimo-updater.php';
// Origen privado de las actualizaciones (D-0038): las Releases, desde el servidor de DIGITALÍSIMO con la clave del sitio.
require_once DIGITALISIMO_STORE_DIR . 'includes/class-digitalisimo-update-source.php';
require_once DIGITALISIMO_STORE_DIR . 'includes/class-conditions.php';
require_once DIGITALISIMO_STORE_DIR . 'includes/class-lock.php';
require_once DIGITALISIMO_STORE_DIR . 'includes/class-originals.php';
require_once DIGITALISIMO_STORE_DIR . 'includes/class-modules.php';
require_once DIGITALISIMO_STORE_DIR . 'includes/class-admin.php';
require_once DIGITALISIMO_STORE_DIR . 'includes/class-plugin.php';
// El actualizador se registra siempre, también con todos los módulos apagados o dormidos.
add_action( 'plugins_loaded', function () { Digitalisimo_Updater::register( DIGITALISIMO_STORE_FILE, DIGITALISIMO_STORE_VERSION, 'digitalisimo-store' ); } );
// Desactivar Tienda apaga sus módulos cargados (lo de cada uno corre, como la desactivación de su plugin); activarla con
// Suscripciones encendido pone al día lo que venció mientras estuvo desactivada.
if ( function_exists( 'register_activation_hook' ) ) {
	register_activation_hook( __FILE__, array( \Digitalisimo\Store\Modules::class, 'plugin_activated' ) );
	register_deactivation_hook( __FILE__, array( \Digitalisimo\Store\Modules::class, 'plugin_deactivated' ) );
}
\Digitalisimo\Store\Plugin::boot();
