<?php
/**
 * Módulo «Pago en una página» de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.1): escrito por DIGITALÍSIMO desde la idea de One
 * Page Checkout, sin su código: elegir productos y pagar en la misma página. Se usa con el shortcode
 * `[digitalisimo_pago_una_pagina]`, con el widget «Pago en una página» de DIGITALÍSIMO Elements o con los datos del
 * original: su shortcode `[woocommerce_one_page_checkout]` (alias, con los mismos atributos) y la meta `_wcopc` de
 * páginas y productos. El pago es el formulario de la tienda, así que sirve con todas sus formas de pago.
 *
 * Sólo se carga encendido y con el original dormido (Digitalisimo\Store\Modules). Al cargarse sólo registra sus ganchos.
 */
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-onepage.php';

add_action( 'woocommerce_loaded', array( \Digitalisimo\Store\Onepage\Onepage::class, 'init' ) );
if ( did_action( 'woocommerce_loaded' ) ) {
	\Digitalisimo\Store\Onepage\Onepage::init();
}
