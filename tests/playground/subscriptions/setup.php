<?php
/**
 * Preparación del ensayo de DIGITALÍSIMO Suscripciones (paso runPHP del blueprint de subscriptions.sh): instala la sonda
 * (mu-plugin), fija HPOS encendido o apagado (con sincronización) según /digi-probe/hpos.txt, activa WooCommerce y
 * DIGITALÍSIMO Tienda y enciende su módulo «Suscripciones» (viene apagado de fábrica). Deja /digi-probe/setup.json; un fallo queda en setup-error.txt.
 */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$dir = '/digi-probe';
try {
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	if ( ! copy( $dir . '/probe.php', WPMU_PLUGIN_DIR . '/digi-subs-probe.php' ) ) throw new RuntimeException( 'No se copió la sonda.' );
	$r = activate_plugin( 'woocommerce/woocommerce.php' );
	if ( is_wp_error( $r ) ) throw new RuntimeException( 'No se activó WooCommerce: ' . $r->get_error_message() );
	$hpos = trim( (string) @file_get_contents( $dir . '/hpos.txt' ) );
	update_option( 'woocommerce_custom_orders_table_enabled', 'off' === $hpos ? 'no' : 'yes' );
	update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'yes' );
	update_option( 'woocommerce_feature_custom_order_tables_enabled', 'off' === $hpos ? 'no' : 'yes' );
	$r = activate_plugin( 'digitalisimo-store/digitalisimo-store.php' );
	if ( is_wp_error( $r ) ) throw new RuntimeException( 'No se activó DIGITALÍSIMO Tienda: ' . $r->get_error_message() );
	if ( array() !== (array) get_option( 'digitalisimo_store_modules', array() ) ) throw new RuntimeException( 'Tienda no vino con todos los módulos apagados.' );
	$r = \Digitalisimo\Store\Modules::enable( 'subscriptions' );
	if ( is_wp_error( $r ) || 'on' !== $r['state'] ) throw new RuntimeException( 'No se encendió Suscripciones: ' . wp_json_encode( is_wp_error( $r ) ? $r->get_error_message() : $r ) );
	file_put_contents( $dir . '/setup.json', wp_json_encode( array( 'versions' => 'WordPress ' . $GLOBALS['wp_version'] . ' · PHP ' . PHP_VERSION, 'hpos' => 'off' === $hpos ? 'off' : 'on' ) ) );
} catch ( Throwable $e ) {
	file_put_contents( $dir . '/setup-error.txt', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
}
