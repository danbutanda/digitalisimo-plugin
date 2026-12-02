<?php
namespace Digitalisimo\Elements\Store\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * «Pago en una página»: los productos elegidos (por su nombre) o los de unas categorías, con sus piezas, y el formulario de
 * pago de la tienda debajo. Dibuja lo mismo que `[digitalisimo_pago_una_pagina]` (y que el alias del original).
 */
final class Onepage extends Base {
	public function get_name() {
		return 'digitalisimo-store-onepage';
	}

	public function get_title() {
		return 'Pago en una página';
	}

	public function get_icon() {
		return 'eicon-checkout';
	}

	protected function module(): string {
		return 'onepage';
	}

	protected function register_controls() {
		$c     = '\\Elementor\\Controls_Manager';
		$query = class_exists( '\\ElementorPro\\Modules\\QueryControl\\Module' ) ? \ElementorPro\Modules\QueryControl\Module::QUERY_CONTROL_ID : $c::SELECT2;
		$this->start_controls_section( 'section_onepage', array( 'label' => 'Pago en una página' ) );
		$this->add_control( 'products', array( 'label' => 'Productos', 'type' => $query, 'label_block' => true, 'multiple' => true, 'options' => array(), 'autocomplete' => array( 'object' => 'post', 'query' => array( 'post_type' => array( 'product' ), 'post_status' => array( 'publish' ) ) ), 'description' => 'Escribe el nombre de cada producto. Sin productos, se muestran los de las categorías.' ) );
		$this->add_control( 'categories', array( 'label' => 'Categorías', 'type' => $query, 'label_block' => true, 'multiple' => true, 'options' => array(), 'autocomplete' => array( 'object' => 'tax', 'query' => array( 'taxonomy' => 'product_cat' ) ) ) );
		$this->add_control( 'layout', array( 'label' => 'Diseño', 'type' => $c::SELECT, 'default' => 'lista', 'options' => array( 'lista' => 'Lista con piezas', 'ficha' => 'Ficha grande (un producto)' ) ) );
		$this->end_controls_section();
	}

	protected function render_store( array $settings ): string {
		if ( ! class_exists( 'Digitalisimo\\Store\\Onepage\\Onepage', false ) ) {
			return '';
		}
		return \Digitalisimo\Store\Onepage\Onepage::render(
			\Digitalisimo\Store\Onepage\Onepage::atts(
				array(
					'product_ids'  => isset( $settings['products'] ) ? (array) $settings['products'] : array(),
					'category_ids' => isset( $settings['categories'] ) ? (array) $settings['categories'] : array(),
					'layout'       => isset( $settings['layout'] ) ? (string) $settings['layout'] : 'lista',
				)
			)
		);
	}
}
