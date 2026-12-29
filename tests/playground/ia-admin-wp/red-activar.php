<?php
/** Activa IA Tools para toda la red (ya convertida) y deja dicho en red-activar.txt cómo quedó. */
$_SERVER['HTTP_HOST'] = 'playground.test';
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$file = 'digitalisimo.chatbot/digitalisimo-chatbot.php';
$r    = activate_plugin( $file, '', true );
file_put_contents( __DIR__ . '/red-activar.txt', ( is_wp_error( $r ) ? $r->get_error_message() : 'sin error' ) . ' | red: ' . (int) is_multisite() . ' | activo: ' . (int) is_plugin_active_for_network( $file ) . ' | ' . wp_json_encode( get_site_option( 'active_sitewide_plugins' ) ) );
