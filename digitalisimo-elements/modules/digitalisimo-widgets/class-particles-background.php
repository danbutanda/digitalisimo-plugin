<?php
namespace Digitalisimo\Elements;

defined( 'ABSPATH' ) || exit;

/**
 * «Partículas en el fondo» de cualquier sección o contenedor: puntos libres con líneas entre vecinos, detrás del
 * contenido, con el mismo motor que el widget Red neuronal (`assets/js/red-neuronal.js`). Pestaña Estilo del
 * contenedor o la sección. Sin JSON libre ni recursos externos: sólo números, interruptores y colores. El script y la
 * hoja se piden únicamente cuando un elemento de la página lo tiene encendido. Es el destino de la conversión de las
 * partículas de otros constructores en DIGITALÍSIMO Migración (`legacy/effects/class-particles.php`).
 */
final class Particles_Background_Extension {
	const PREFIX = 'digitalisimo_particulas';

	public static function init() {
		foreach ( array( 'container', 'section' ) as $type ) {
			add_action( 'elementor/element/' . $type . '/section_background/after_section_end', array( __CLASS__, 'controls' ), 20, 2 );
		}
		add_action( 'elementor/frontend/container/before_render', array( __CLASS__, 'before_render' ) );
		add_action( 'elementor/frontend/section/before_render', array( __CLASS__, 'before_render' ) );
		add_action( 'elementor/preview/enqueue_scripts', array( __CLASS__, 'preview' ) );
	}

	public static function controls( $element, $args = array() ) {
		$c  = '\\Elementor\\Controls_Manager';
		$p  = self::PREFIX;
		$on = array( $p => 'yes' );
		$element->start_controls_section( $p . '_section', array( 'label' => 'Partículas en el fondo', 'tab' => $c::TAB_STYLE ) );
		$element->add_control( $p, array(
			'label'        => 'Partículas en el fondo',
			'type'         => $c::SWITCHER,
			'return_value' => 'yes',
			'default'      => '',
			'description'  => 'Puntos que flotan detrás del contenido, sin tapar enlaces ni botones. Sin movimiento si el visitante lo pide.',
		) );
		$element->add_control( $p . '_puntos', array( 'label' => 'Puntos en escritorio', 'type' => $c::NUMBER, 'min' => 10, 'max' => 600, 'default' => 90, 'condition' => $on ) );
		$element->add_control( $p . '_puntos_movil', array( 'label' => 'Puntos en el celular', 'type' => $c::NUMBER, 'min' => 10, 'max' => 600, 'default' => 40, 'condition' => $on ) );
		$element->add_control( $p . '_tamano', array( 'label' => 'Tamaño (px)', 'type' => $c::SLIDER, 'range' => array( 'px' => array( 'min' => 0.5, 'max' => 12, 'step' => 0.5 ) ), 'default' => array( 'unit' => 'px', 'size' => 2.5 ), 'condition' => $on ) );
		$element->add_control( $p . '_velocidad', array( 'label' => 'Velocidad', 'type' => $c::SLIDER, 'range' => array( 'px' => array( 'min' => 0.1, 'max' => 4, 'step' => 0.1 ) ), 'default' => array( 'unit' => 'px', 'size' => 1 ), 'condition' => $on ) );
		$element->add_control( $p . '_opacidad', array( 'label' => 'Opacidad', 'type' => $c::SLIDER, 'range' => array( 'px' => array( 'min' => 0.05, 'max' => 1, 'step' => 0.05 ) ), 'default' => array( 'unit' => 'px', 'size' => 0.8 ), 'condition' => $on ) );
		$element->add_control( $p . '_lineas', array( 'label' => 'Líneas entre puntos', 'type' => $c::SWITCHER, 'return_value' => 'yes', 'default' => 'yes', 'condition' => $on ) );
		$element->add_control( $p . '_distancia', array( 'label' => 'Distancia de las líneas (px)', 'type' => $c::NUMBER, 'min' => 20, 'max' => 400, 'default' => 120, 'condition' => $on + array( $p . '_lineas' => 'yes' ) ) );
		$element->add_control( $p . '_senales', array( 'label' => 'Señales que viajan por las líneas', 'type' => $c::SWITCHER, 'return_value' => 'yes', 'default' => 'yes', 'condition' => $on + array( $p . '_lineas' => 'yes' ) ) );
		$element->add_control( $p . '_cursor', array( 'label' => 'Reaccionar al cursor', 'type' => $c::SWITCHER, 'return_value' => 'yes', 'default' => 'yes', 'condition' => $on ) );
		foreach ( array(
			'_color'          => array( 'Color de los puntos', 'puntos', 'globals/colors?id=primary' ),
			'_color_2'        => array( 'Segundo color de los puntos', 'puntos-2', 'globals/colors?id=secondary' ),
			'_color_lineas'   => array( 'Color de las líneas', 'lineas', 'globals/colors?id=secondary' ),
			'_color_senales'  => array( 'Color de las señales', 'acento', 'globals/colors?id=accent' ),
		) as $suffix => $data ) {
			$element->add_control( $p . $suffix, array(
				'label'     => $data[0],
				'type'      => $c::COLOR,
				'global'    => array( 'default' => $data[2] ),
				'selectors' => array( '{{WRAPPER}}' => '--digi-red-' . $data[1] . ': {{VALUE}};' ),
				'condition' => $on,
			) );
		}
		$element->end_controls_section();
	}

	/** Número de un control (los deslizadores guardan `size`), acotado; el defecto si falta. */
	private static function number( $value, $default, $min, $max ) {
		if ( is_array( $value ) ) {
			$value = $value['size'] ?? null;
		}
		$value = is_numeric( $value ) ? (float) $value : (float) $default;
		return max( $min, min( $max, $value ) );
	}

	/** Número para un atributo (punto decimal, sin ceros de sobra, igual con cualquier configuración regional). */
	private static function fmt( $value ) {
		$text = rtrim( rtrim( sprintf( '%.2F', $value ), '0' ), '.' );
		return '' === $text ? '0' : $text;
	}

	/** Atributos del contenedor (vacío si está apagado). `data-digi-particulas` es la firma: cambia con cualquier ajuste. */
	public static function attributes( array $s ): array {
		$p = self::PREFIX;
		if ( 'yes' !== ( $s[ $p ] ?? '' ) ) {
			return array();
		}
		$lineas = 'yes' === ( $s[ $p . '_lineas' ] ?? 'yes' );
		$data   = array(
			'puntos'       => (string) (int) self::number( $s[ $p . '_puntos' ] ?? null, 90, 10, 1200 ),
			'puntos-movil' => (string) (int) self::number( $s[ $p . '_puntos_movil' ] ?? null, 40, 10, 1200 ),
			'tamano'       => self::fmt( self::number( $s[ $p . '_tamano' ] ?? null, 2.5, 0.5, 12 ) ),
			'velocidad'    => self::fmt( self::number( $s[ $p . '_velocidad' ] ?? null, 1, 0.1, 4 ) ),
			'opacidad'     => self::fmt( self::number( $s[ $p . '_opacidad' ] ?? null, 0.8, 0.05, 1 ) ),
			'lineas'       => $lineas ? '1' : '0',
			'distancia'    => (string) (int) self::number( $s[ $p . '_distancia' ] ?? null, 120, 20, 400 ),
			'senales'      => $lineas && 'yes' === ( $s[ $p . '_senales' ] ?? 'yes' ) ? '1' : '0',
			'cursor'       => 'yes' === ( $s[ $p . '_cursor' ] ?? 'yes' ) ? '1' : '0',
		);
		$out = array( 'data-digi-particulas' => substr( md5( implode( '|', $data ) ), 0, 8 ) );
		foreach ( $data as $key => $value ) {
			$out[ 'data-digi-particulas-' . $key ] = $value;
		}
		return $out;
	}

	public static function before_render( $element ) {
		if ( ! is_object( $element ) || ! method_exists( $element, 'get_settings_for_display' ) ) {
			return;
		}
		$attrs = self::attributes( (array) $element->get_settings_for_display() );
		if ( ! $attrs ) {
			return;
		}
		$element->add_render_attribute( '_wrapper', $attrs );
		Widget_Registry::scripts();
		Widget_Registry::styles();
		wp_enqueue_script( 'digitalisimo-red-neuronal' );
		wp_enqueue_style( 'digitalisimo-red-neuronal' );
	}

	/** Vista previa del editor: el motor y el puente que pasa los ajustes del contenedor a la capa mientras se edita. */
	public static function preview() {
		Widget_Registry::scripts();
		Widget_Registry::styles();
		wp_enqueue_style( 'digitalisimo-red-neuronal' );
		wp_enqueue_script( 'digitalisimo-red-neuronal-editor' );
	}
}
