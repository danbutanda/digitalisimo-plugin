<?php
/**
 * Preparación del ensayo de DIGITALÍSIMO Tienda (paso runPHP del blueprint de store.sh): instala la sonda (mu-plugin),
 * fija HPOS encendido o apagado (con sincronización) según /digi-probe/hpos.txt, activa WooCommerce y DIGITALÍSIMO
 * Tienda y arma una tienda mexicana de prueba: pesos, un producto de $1,000, transferencia, cheque (hace las veces de
 * SPEI) y contra entrega, una zona «México» con tarifa fija y recoger en tienda, y las páginas de carrito y de pago
 * clásicas (shortcodes). Deja /digi-probe/setup.json; un fallo queda en setup-error.txt.
 */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$dir = '/digi-probe';
try {
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	if ( ! copy( $dir . '/probe.php', WPMU_PLUGIN_DIR . '/digi-store-probe.php' ) ) throw new RuntimeException( 'No se copió la sonda.' );
	$r = activate_plugin( 'woocommerce/woocommerce.php' );
	if ( is_wp_error( $r ) ) throw new RuntimeException( 'No se activó WooCommerce: ' . $r->get_error_message() );
	$hpos = trim( (string) @file_get_contents( $dir . '/hpos.txt' ) );
	update_option( 'woocommerce_custom_orders_table_enabled', 'off' === $hpos ? 'no' : 'yes' );
	update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'yes' );
	update_option( 'woocommerce_feature_custom_order_tables_enabled', 'off' === $hpos ? 'no' : 'yes' );
	$r = activate_plugin( 'digitalisimo-store/digitalisimo-store.php' );
	if ( is_wp_error( $r ) ) throw new RuntimeException( 'No se activó DIGITALÍSIMO Tienda: ' . $r->get_error_message() );
	update_option( 'woocommerce_default_country', 'MX:NL' );
	update_option( 'woocommerce_currency', 'MXN' );
	update_option( 'woocommerce_calc_taxes', 'no' );
	update_option( 'woocommerce_enable_guest_checkout', 'yes' );
	update_option( 'woocommerce_ship_to_countries', 'specific' );
	update_option( 'woocommerce_specific_ship_to_countries', array( 'MX' ) );
	update_option( 'woocommerce_specific_allowed_countries', array( 'MX' ) );
	update_option( 'woocommerce_allowed_countries', 'specific' );
	foreach ( array( 'bacs', 'cheque', 'cod' ) as $gateway ) {
		update_option( 'woocommerce_' . $gateway . '_settings', array( 'enabled' => 'yes', 'title' => strtoupper( $gateway ) ) );
	}
	file_put_contents( $dir . '/setup.json', wp_json_encode( array( 'versions' => 'WordPress ' . $GLOBALS['wp_version'] . ' · PHP ' . PHP_VERSION, 'hpos' => 'off' === $hpos ? 'off' : 'on' ) ) );
} catch ( Throwable $e ) {
	file_put_contents( $dir . '/setup-error.txt', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
}
