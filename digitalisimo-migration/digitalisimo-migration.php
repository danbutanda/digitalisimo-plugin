<?php
/**
 * Plugin Name: DIGITALÍSIMO Migración
 * Description: Migra un sitio o una red a DIGITALÍSIMO con un solo botón: respalda todo con DIGITALÍSIMO Backups, instala y activa los plugins DIGITALÍSIMO que reemplazan a los del sitio (Elements en lugar de Elementor, Elementor Pro, PRO Elements, Element Pack y Prime Slider; SEO en lugar de Rank Math, Yoast o SEOPress; Backups en lugar de UpdraftPlus o Backuply), convierte el contenido e importa sus datos, cambia al tema DIGITALÍSIMO donde es seguro y, si todo salió bien, borra lo reemplazado. Funciona instalado solo. Al terminar la migración se desinstala.
 * Version: 1.0.48
 * Update URI: https://github.com/danbutanda/digitalisimo-plugin/digitalisimo-migration
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: digitalisimo-migration
 * Network: true
 */
defined( 'ABSPATH' ) || exit;
define( 'DIGITALISIMO_MIGRATION_VERSION', '1.0.48' );
define( 'DIGITALISIMO_MIGRATION_FILE', __FILE__ );
define( 'DIGITALISIMO_MIGRATION_DIR', __DIR__ . '/' );

// El eco de una comprobación de Migrar, lo antes posible (al cargar el plugin, antes de plugins_loaded): una redirección
// que responde antes (Yoast SEO Premium, por ejemplo) también lo lleva (revisión crítica 5). Sólo un número.
if ( isset( $_GET['digitalisimo-migration-check'] ) && is_string( $_GET['digitalisimo-migration-check'] ) && preg_match( '/^[0-9.]{1,40}$/', $_GET['digitalisimo-migration-check'] ) && ! headers_sent() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput -- validado: sólo dígitos y punto.
	header( 'X-Digitalisimo-Migration-Check: ' . $_GET['digitalisimo-migration-check'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
}
require_once DIGITALISIMO_MIGRATION_DIR . 'digitalisimo-ui/digitalisimo-ui.php';
require_once DIGITALISIMO_MIGRATION_DIR . 'includes/class-digitalisimo-notices.php';
require_once DIGITALISIMO_MIGRATION_DIR . 'includes/class-digitalisimo-same-site.php';
require_once DIGITALISIMO_MIGRATION_DIR . 'includes/class-updater.php';
// Origen privado de las actualizaciones (D-0038): las Releases, desde el servidor de DIGITALÍSIMO con la clave del sitio.
require_once DIGITALISIMO_MIGRATION_DIR . 'includes/class-digitalisimo-update-source.php';
require_once DIGITALISIMO_MIGRATION_DIR . 'includes/class-plugin.php';
add_action( 'plugins_loaded', array( 'Digitalisimo\\Migration\\Plugin', 'boot' ), 20 );
