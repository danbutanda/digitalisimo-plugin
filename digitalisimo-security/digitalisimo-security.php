<?php
/**
 * Plugin Name: DIGITALÍSIMO Seguridad
 * Description: Protección del sitio con buenos valores de fábrica, pocas pantallas y lenguaje llano, sin chocar con el SEO. Hoy: comentarios sin spam (bloqueo automático encendido al instalar, ajustes seguros en un clic, aviso si llega una ola y limpieza con respaldo y «Deshacer»). Después: acceso, endurecimiento, integridad, cortafuegos básico y auditoría.
 * Version: 1.0.0
 * Update URI: https://github.com/danbutanda/digitalisimo-plugin/digitalisimo-security
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: DIGITALÍSIMO
 * Text Domain: digitalisimo-security
 * Domain Path: /languages
 * License: GPL-3.0
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 *
 * Copyright © 2026 DIGITALÍSIMO. Código propio de DIGITALÍSIMO; los avisos están en NOTICES.md, los cambios en
 * DIGITALISIMO_CHANGES.md y el texto de la licencia en COPYING.
 */
defined( 'ABSPATH' ) || exit;
define( 'DIGITALISIMO_SECURITY_VERSION', '1.0.0' );
define( 'DIGITALISIMO_SECURITY_FILE', __FILE__ );
define( 'DIGITALISIMO_SECURITY_DIR', __DIR__ . '/' );

require_once DIGITALISIMO_SECURITY_DIR . 'digitalisimo-ui/digitalisimo-ui.php';
require_once DIGITALISIMO_SECURITY_DIR . 'includes/class-digitalisimo-notices.php';
require_once DIGITALISIMO_SECURITY_DIR . 'includes/class-digitalisimo-same-site.php';
require_once DIGITALISIMO_SECURITY_DIR . 'includes/class-digitalisimo-updater.php';
// Origen privado de las actualizaciones (D-0038): las Releases, desde el servidor de DIGITALÍSIMO con la clave del sitio.
require_once DIGITALISIMO_SECURITY_DIR . 'includes/class-digitalisimo-update-source.php';
require_once DIGITALISIMO_SECURITY_DIR . 'includes/class-modules.php';
require_once DIGITALISIMO_SECURITY_DIR . 'includes/class-admin.php';
require_once DIGITALISIMO_SECURITY_DIR . 'includes/class-plugin.php';
// El actualizador se registra siempre, también con todos los módulos apagados.
add_action( 'plugins_loaded', function () { Digitalisimo_Updater::register( DIGITALISIMO_SECURITY_FILE, DIGITALISIMO_SECURITY_VERSION, 'digitalisimo-security' ); } );
if ( function_exists( 'register_deactivation_hook' ) ) register_deactivation_hook( __FILE__, array( \Digitalisimo\Security\Plugin::class, 'deactivate' ) );
\Digitalisimo\Security\Plugin::boot();
