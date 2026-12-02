<?php
namespace Digitalisimo\Elements\Store\Widgets;

use Digitalisimo\Elements\Store\Widgets as Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Base de los widgets de Tienda: categoría «digitalisimo», sin plantilla de JavaScript (el editor pide el HTML al
 * servidor), y `render()` que con el módulo apagado no dibuja nada en la tienda y avisa en el editor. Cada widget pone
 * `module()` y `render_store()`.
 */
abstract class Base extends \Elementor\Widget_Base {
	abstract protected function module(): string;

	abstract protected function render_store( array $settings ): string;

	public function get_categories() {
		return array( 'digitalisimo' );
	}

	public function get_keywords() {
		return array( 'tienda', 'woocommerce', 'digitalisimo', 'pago' );
	}

	protected function render() {
		if ( ! Registry::module_loaded( $this->module() ) ) {
			if ( Registry::editing() ) {
				echo Registry::notice( $this->module() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- texto propio escapado.
			}
			return;
		}
		echo $this->render_store( (array) $this->get_settings_for_display() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML de Tienda, escapado allá.
	}
}
