<?php
/**
 * Módulo «Códigos QR por pedido» de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.1): escrito por DIGITALÍSIMO desde la idea de
 * Order Barcodes, con sus mismos datos (`_barcode_text` y `_checked_in`) y su propio generador de QR y Code 128 (sin
 * bibliotecas de terceros). Sólo se carga encendido y con el original dormido (Digitalisimo\Store\Modules). Al cargarse
 * sólo registra sus ganchos.
 */
defined( 'ABSPATH' ) || exit;

require_once DIGITALISIMO_STORE_DIR . 'includes/class-lock.php';
require_once __DIR__ . '/class-qr.php';
require_once __DIR__ . '/class-code128.php';
require_once __DIR__ . '/class-image.php';
require_once __DIR__ . '/class-codes.php';
require_once __DIR__ . '/class-runtime.php';
require_once __DIR__ . '/class-api.php';
require_once __DIR__ . '/class-admin.php';

add_action( 'woocommerce_loaded', array( \Digitalisimo\Store\Codes\Runtime::class, 'init' ) );
if ( did_action( 'woocommerce_loaded' ) ) {
	\Digitalisimo\Store\Codes\Runtime::init();
}
if ( is_admin() ) {
	\Digitalisimo\Store\Codes\Admin::init();
}
