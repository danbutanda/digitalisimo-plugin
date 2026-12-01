<?php
/**
 * Módulo «Suscripciones» de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.3 y docs/SUSCRIPCIONES.md).
 *
 * Copyright © 2026 DIGITALÍSIMO. Basado en WooCommerce Subscriptions 9.4.2, © 2025 WooCommerce, GPL v3.
 * Copyright: © 2025 WooCommerce
 * License: GPL-3.0
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 *
 * Los cambios respecto de la versión base están en DIGITALISIMO_CHANGES.md; el texto de la licencia, en COPYING (los dos
 * en esta carpeta).
 *
 * Sólo lo carga Digitalisimo\Store\Modules: encendido (apagado de fábrica) y con el original dormido. Se carga al
 * cargar Tienda, antes de plugins_loaded, como el original. Las clases se llaman igual que las del original (la API
 * `wcs_*` se conserva), así que si el original ya se cargó o va a cargarse en esta petición no se declara ninguna: el
 * archivo devuelve false y Tienda lo deja dormido, con su aviso y el cambio en un clic.
 */
defined( 'ABSPATH' ) || exit;

if ( class_exists( 'WC_Subscriptions', false ) ) {
	return false;
}

if ( ! class_exists( 'Digitalisimo\\Subscriptions\\Coexistence', false ) ) {
	require_once __DIR__ . '/includes/digitalisimo/class-coexistence.php';
}
if ( Digitalisimo\Subscriptions\Coexistence::original_active() ) {
	return false;
}

// Versión propia del módulo (la de sus datos y sus rutinas de actualización), aparte de la de Tienda.
defined( 'DIGITALISIMO_SUBSCRIPTIONS_VERSION' ) || define( 'DIGITALISIMO_SUBSCRIPTIONS_VERSION', '1.0.0' );
defined( 'DIGITALISIMO_SUBSCRIPTIONS_FILE' ) || define( 'DIGITALISIMO_SUBSCRIPTIONS_FILE', __FILE__ );
defined( 'DIGITALISIMO_SUBSCRIPTIONS_DIR' ) || define( 'DIGITALISIMO_SUBSCRIPTIONS_DIR', __DIR__ . '/' );

require_once __DIR__ . '/includes/digitalisimo/autoload.php';
Digitalisimo\Subscriptions\Plugin::boot();
return true;
