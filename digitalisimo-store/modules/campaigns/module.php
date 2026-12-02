<?php
/**
 * Módulo «Campañas de cupones» de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.1): escrito por DIGITALÍSIMO desde la idea de
 * Coupon Campaigns, sin su código, con sus mismos datos (la taxonomía `coupon_campaign` sobre los cupones, y lo que
 * anota al pagarse un pedido: `_coupons_processed`, la campaña en el pedido y los totales del cupón), así que el cambio en
 * un clic no migra nada y se puede volver. Suma fechas de inicio y fin y un límite de usos por campaña (para todos sus
 * cupones juntos, contado sin carreras) y el informe por campaña.
 *
 * Sólo se carga encendido y con el original dormido (Digitalisimo\Store\Modules). Al cargarse sólo registra sus ganchos.
 */
defined( 'ABSPATH' ) || exit;

require_once DIGITALISIMO_STORE_DIR . 'includes/class-lock.php';
require_once __DIR__ . '/class-campaigns.php';
require_once __DIR__ . '/class-report.php';
require_once __DIR__ . '/class-api.php';
require_once __DIR__ . '/class-admin.php';

add_action( 'init', array( \Digitalisimo\Store\Campaigns\Campaigns::class, 'register' ), 5 );
add_action( 'woocommerce_loaded', array( \Digitalisimo\Store\Campaigns\Campaigns::class, 'init' ) );
if ( did_action( 'woocommerce_loaded' ) ) {
	\Digitalisimo\Store\Campaigns\Campaigns::init();
}
if ( did_action( 'init' ) ) {
	\Digitalisimo\Store\Campaigns\Campaigns::register();
}
if ( is_admin() ) {
	\Digitalisimo\Store\Campaigns\Admin::init();
}
