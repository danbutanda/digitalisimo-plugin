<?php
/**
 * Plugin Name: DIGITALÍSIMO Backups
 * Description: Respaldos completos de WordPress hacia almacenamiento local, SFTP, Google Drive u OneDrive.
 * Version: 1.0.94
 * Update URI: https://github.com/danbutanda/digitalisimo-plugin/digitalisimo-backups
 * Requires at least: 6.0
 * Requires PHP: 8.0
 */
defined( 'ABSPATH' ) || exit;
define( 'DIGITALISIMO_BACKUPS_VERSION', '1.0.94' );
define( 'DIGITALISIMO_BACKUPS_FILE', __FILE__ );
require_once __DIR__ . '/digitalisimo-ui/digitalisimo-ui.php';
require_once __DIR__ . '/includes/class-digitalisimo-notices.php';
require_once __DIR__ . '/includes/class-digitalisimo-same-site.php';
require_once __DIR__ . '/includes/class-digitalisimo-core.php';
require_once __DIR__ . '/includes/class-digitalisimo-updater.php';
// Origen privado de las actualizaciones (D-0038): las Releases, desde el servidor de DIGITALÍSIMO con la clave del sitio.
require_once __DIR__ . '/includes/class-digitalisimo-update-source.php';
require_once __DIR__ . '/includes/class-backups-rest.php';
// WP-CLI sólo en WP-CLI (define WP_CLI antes de cargar los plugins): cada tick web de 64 MB va justo de memoria.
if ( defined( 'WP_CLI' ) && WP_CLI ) require_once __DIR__ . '/includes/class-backups-cli.php';
require_once __DIR__ . '/includes/class-backups.php';
// Al desactivar se retiran los disparadores de la cola; los trabajos se quedan en el almacén y se retoman o caducan.
register_deactivation_hook( __FILE__, array( 'Digitalisimo_Backups_Jobs', 'deactivate' ) );
add_action( 'plugins_loaded', function() {
	Digitalisimo_Backups_Core::boot();
	Digitalisimo_Backups_Updater::register();
	Digitalisimo_Backups::init();
	Digitalisimo_Backups_Rest::register();
	if ( class_exists( 'Digitalisimo_Backups_Cli', false ) ) Digitalisimo_Backups_Cli::register();
} );
