<?php
/**
 * Módulo «Ofertas» de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.1 y §4.2): escrito por DIGITALÍSIMO desde la idea de las
 * ofertas de los embudos (oferta en el carrito y oferta tras la compra), sin su código y sin embudo: funciona sobre el pago
 * y la página de gracias normales. Marca los renglones y los pedidos hijos con los mismos datos que el original
 * (`_wpfunnels_order_bump`, `_wpfunnels_order_bump_products`, `_wpfunnels_offer_*`), así su historial cuenta en los
 * informes de los dos.
 *
 * - Oferta en el carrito: un renglón más del MISMO pedido, con su precio calculado en el servidor; sirve con cualquier
 *   forma de pago (OXXO, SPEI, transferencia, tarjeta…).
 * - Oferta tras la compra: un pedido HIJO con su propio botón de pago (cualquier forma de pago). Nunca cambia el pedido
 *   padre (una ficha OXXO ya emitida sigue valiendo) y nunca cobra solo: el cliente paga el hijo cuando quiere.
 *
 * Sólo se carga encendido y con el original dormido (Digitalisimo\Store\Modules). Al cargarse sólo registra sus ganchos.
 */
defined( 'ABSPATH' ) || exit;

require_once DIGITALISIMO_STORE_DIR . 'includes/class-lock.php';
require_once __DIR__ . '/class-offers.php';
require_once __DIR__ . '/class-cart.php';
require_once __DIR__ . '/class-after.php';
require_once __DIR__ . '/class-stats.php';
require_once __DIR__ . '/class-api.php';
require_once __DIR__ . '/class-admin.php';

add_action( 'woocommerce_loaded', array( \Digitalisimo\Store\Offers\Cart::class, 'init' ) );
add_action( 'woocommerce_loaded', array( \Digitalisimo\Store\Offers\After::class, 'init' ) );
if ( did_action( 'woocommerce_loaded' ) ) {
	\Digitalisimo\Store\Offers\Cart::init();
	\Digitalisimo\Store\Offers\After::init();
}
if ( is_admin() ) {
	\Digitalisimo\Store\Offers\Admin::init();
}
