<?php
/**
 * Módulo «Complementos de producto» de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.1): escrito por DIGITALÍSIMO desde la idea
 * de Product Add-Ons, con sus mismos datos (`_product_addons`, `_product_addons_exclude_global`, los grupos
 * `global_product_addon` y los datos de los renglones de pedido). Sólo se carga encendido y con el original dormido
 * (Digitalisimo\Store\Modules). Al cargarse sólo registra sus ganchos.
 */
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-fields.php';
require_once __DIR__ . '/class-groups.php';
require_once __DIR__ . '/class-uploads.php';
require_once __DIR__ . '/class-cart.php';
require_once __DIR__ . '/class-display.php';
require_once __DIR__ . '/class-api.php';
require_once __DIR__ . '/class-admin.php';

add_action( 'init', array( \Digitalisimo\Store\Addons\Groups::class, 'register' ), 20 );
add_action( 'init', array( \Digitalisimo\Store\Addons\Uploads::class, 'init' ), 20 );
add_action( 'woocommerce_loaded', array( \Digitalisimo\Store\Addons\Cart::class, 'init' ) );
add_action( 'woocommerce_loaded', array( \Digitalisimo\Store\Addons\Display::class, 'init' ) );
if ( did_action( 'woocommerce_loaded' ) ) {
	\Digitalisimo\Store\Addons\Cart::init();
	\Digitalisimo\Store\Addons\Display::init();
}
if ( is_admin() ) {
	\Digitalisimo\Store\Addons\Admin::init();
}
