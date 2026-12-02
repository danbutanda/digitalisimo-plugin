<?php
namespace Digitalisimo\Elements\Store;

defined( 'ABSPATH' ) || exit;

/**
 * DIGITALÍSIMO Tienda en DIGITALÍSIMO Elements: las herramientas del MCP `digitalisimo-store/modules`, `/rules`, `/addons`,
 * `/codes`, `/offers` y `/campaigns` (`mcp/`, docs/TIENDA.md §4.5), que sólo existen con el MCP del sitio activo y el plugin
 * DIGITALÍSIMO Tienda cargado (las de cada módulo, además, con su módulo encendido), y los widgets «Pago en una página»,
 * «Oferta en el carrito» y «Oferta tras la compra» (`widgets/`, §4.1), registrados sólo con Tienda activo.
 */
final class Module {
	/** @var bool */
	private static $initialized = false;

	public static function init(): void {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;
		require_once __DIR__ . '/mcp/class-tools.php';
		require_once __DIR__ . '/mcp/class-executor.php';
		require_once __DIR__ . '/mcp/class-module.php';
		Mcp\Module::init();
		require_once __DIR__ . '/class-widgets.php';
		Widgets::init();
	}

	/** Para las pruebas. */
	public static function reset(): void {
		self::$initialized = false;
	}
}
