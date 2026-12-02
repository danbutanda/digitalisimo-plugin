<?php
namespace Digitalisimo\Elements\Store\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * «Oferta en el carrito»: las casillas de las ofertas que aplican al carrito (en el carrito o en un pago armado con
 * Elements). Lo mismo que `[digitalisimo_oferta_carrito]`; el pago clásico ya las muestra solo antes de las formas de pago.
 */
final class Cart_Offer extends Base {
	public function get_name() {
		return 'digitalisimo-store-cart-offer';
	}

	public function get_title() {
		return 'Oferta en el carrito';
	}

	public function get_icon() {
		return 'eicon-cart-medium';
	}

	protected function module(): string {
		return 'offers';
	}

	protected function register_controls() {
		$c = '\\Elementor\\Controls_Manager';
		$this->start_controls_section( 'section_offer', array( 'label' => 'Oferta en el carrito' ) );
		$this->add_control( 'note', array( 'type' => $c::RAW_HTML, 'raw' => esc_html( 'Muestra las ofertas encendidas que aplican al carrito del cliente. Se crean en Digitalisimo → Tienda → Ofertas.' ), 'content_classes' => 'elementor-descriptor' ) );
		$this->end_controls_section();
	}

	protected function render_store( array $settings ): string {
		return class_exists( 'Digitalisimo\\Store\\Offers\\Cart', false ) ? \Digitalisimo\Store\Offers\Cart::shortcode() : '';
	}
}
