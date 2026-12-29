<?php
/** Convierte el sitio de Playground en una red por carpetas, con lo mismo que Herramientas → Configuración de la red. */
define( 'WP_INSTALLING_NETWORK', true );
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/schema.php';
global $wpdb;
foreach ( $wpdb->tables( 'ms_global' ) as $table => $prefixed ) {
	$wpdb->$table = $prefixed;
}
install_network();
$made = populate_network( 1, 'playground.test', (string) get_option( 'admin_email' ), 'Red de prueba', '/', false );
echo is_wp_error( $made ) ? $made->get_error_message() : 'red creada';
$file = ABSPATH . 'wp-config.php';
$conf = (string) file_get_contents( $file );
$add  = "define( 'WP_ALLOW_MULTISITE', true );\ndefine( 'MULTISITE', true );\ndefine( 'SUBDOMAIN_INSTALL', false );\ndefine( 'DOMAIN_CURRENT_SITE', 'playground.test' );\ndefine( 'PATH_CURRENT_SITE', '/' );\ndefine( 'SITE_ID_CURRENT_SITE', 1 );\ndefine( 'BLOG_ID_CURRENT_SITE', 1 );\n";
file_put_contents( $file, (string) preg_replace( '/^<\?php\s/', "<?php\n" . $add, $conf, 1 ) );
