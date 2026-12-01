<?php
/**
 * Módulo «Reglas de pago y envío» de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.1). Sólo se carga encendido y con el
 * original dormido (Digitalisimo\Store\Modules). Al cargarse sólo registra sus ganchos.
 */
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-engine.php';
require_once __DIR__ . '/class-rules.php';
require_once __DIR__ . '/class-context.php';
require_once __DIR__ . '/class-runtime.php';
require_once __DIR__ . '/class-csp-import.php';
require_once __DIR__ . '/class-api.php';
require_once __DIR__ . '/class-admin.php';

add_action( 'woocommerce_loaded', array( \Digitalisimo\Store\Rules\Runtime::class, 'init' ) );
if ( did_action( 'woocommerce_loaded' ) ) {
	\Digitalisimo\Store\Rules\Runtime::init();
}
if ( is_admin() ) {
	\Digitalisimo\Store\Rules\Admin::init();
}
