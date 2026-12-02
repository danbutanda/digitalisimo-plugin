<?php
/**
 * Dos formas de pago de prueba para el ensayo de DIGITALÍSIMO Tienda (nada sale del sitio; ninguna cobra de verdad):
 * - «OXXO de prueba» (`digi_oxxo`) deja el pedido en espera con su «ficha» (`_digi_oxxo_ficha`, con el monto del pedido en
 *   ese momento), como una ficha OXXO o una referencia SPEI: si después cambiara el monto del pedido, la ficha ya no
 *   cuadraría;
 * - «Tarjeta de prueba» (`digi_card`) lo paga al instante (en proceso).
 * La carga la sonda en plugins_loaded, cuando ya existe WC_Payment_Gateway.
 */
if ( ! defined( 'ABSPATH' ) || ! class_exists( 'WC_Payment_Gateway' ) || class_exists( 'Digi_Test_Oxxo', false ) ) {
	return;
}
class Digi_Test_Oxxo extends WC_Payment_Gateway {
	public function __construct() {
		$this->id           = 'digi_oxxo';
		$this->method_title = 'OXXO de prueba';
		$this->title        = 'OXXO de prueba';
		$this->enabled      = 'yes';
		$this->supports     = array( 'products' );
	}
	public function is_available() {
		return true;
	}
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		$order->update_meta_data( '_digi_oxxo_ficha', 'FICHA-' . $order_id . '-' . wc_format_decimal( $order->get_total(), 2 ) );
		$order->update_status( 'on-hold', 'Ficha OXXO de prueba emitida.' );
		return array( 'result' => 'success', 'redirect' => $this->get_return_url( $order ) );
	}
}
class Digi_Test_Card extends WC_Payment_Gateway {
	public function __construct() {
		$this->id           = 'digi_card';
		$this->method_title = 'Tarjeta de prueba';
		$this->title        = 'Tarjeta de prueba';
		$this->enabled      = 'yes';
		$this->supports     = array( 'products' );
	}
	public function is_available() {
		return true;
	}
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		$order->payment_complete( 'tarjeta-' . $order_id );
		return array( 'result' => 'success', 'redirect' => $this->get_return_url( $order ) );
	}
}
add_filter( 'woocommerce_payment_gateways', static function ( $gateways ) {
	$gateways[] = 'Digi_Test_Oxxo';
	$gateways[] = 'Digi_Test_Card';
	return $gateways;
} );
