<?php
namespace Digitalisimo\Elements\Store\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * «Oferta tras la compra»: para la página de gracias armada con Elements. Lo mismo que
 * `[digitalisimo_oferta_tras_compra]`: la oferta del pedido con «Agregar con su propio pago» (un pedido aparte; la compra
 * no cambia) y «No, gracias».
 */
final class After_Offer extends Base {
	public function get_name() {
		return 'digitalisimo-store-after-offer';
	}

	public function get_title() {
		return 'Oferta tras la compra';
	}

	public function get_icon() {
		return 'eicon-product-upsell';
	}

	protected function module(): string {
		return 'offers';
	}

	protected function register_controls() {
		$c = '\\Elementor\\Controls_Manager';
		$this->start_controls_section( 'section_offer', array( 'label' => 'Oferta tras la compra' ) );
		$this->add_control( 'note', array( 'type' => $c::RAW_HTML, 'raw' => esc_html( 'Va en la página de gracias: muestra la oferta tras la compra que le toca al pedido. Se crean en Digitalisimo → Tienda → Ofertas.' ), 'content_classes' => 'elementor-descriptor' ) );
		$this->end_controls_section();
	}

	protected function render_store( array $settings ): string {
		return class_exists( 'Digitalisimo\\Store\\Offers\\After', false ) ? \Digitalisimo\Store\Offers\After::shortcode() : '';
	}
}
