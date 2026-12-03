<?php
namespace Digitalisimo\Elements;

defined( 'ABSPATH' ) || exit;

/**
 * Red neuronal: la animación de puntos y sinapsis de la marca DIGITALÍSIMO en un lienzo, como fondo de su sección o
 * contenedor (detrás del contenido, sin tapar enlaces ni botones) o como bloque con su propio alto. Dos estilos con el
 * mismo motor (`assets/js/red-neuronal.js`): «red» con figuras (AI, CODE, MARKETING, CLOUD) armadas con los puntos y
 * «partículas» libres. Decorativa (aria-hidden), imagen fija con «reducir movimiento», pausa fuera de pantalla y con la
 * pestaña oculta; el script y la hoja sólo se piden en las páginas que usan el widget. La versión atómica para el
 * editor v4 y el MCP es `e-digitalisimo-red-neuronal` (`atomic/class-atomic-red-neuronal.php`).
 */
class Red_Neuronal_Widget extends \Elementor\Widget_Base {
	/** Figuras disponibles, en el orden por defecto. */
	const FIGURAS = array(
		'ai'        => 'AI',
		'code'      => 'CODE',
		'marketing' => 'MARKETING',
		'cloud'     => 'CLOUD',
	);

	public function get_name() { return 'digitalisimo-red-neuronal'; }
	public function get_title() { return 'Red neuronal'; }
	public function get_icon() { return 'eicon-animation'; }
	public function get_categories() { return array( 'digitalisimo' ); }
	public function get_keywords() { return array( 'red', 'neuronal', 'partículas', 'puntos', 'fondo', 'animación', 'lienzo', 'digitalisimo' ); }
	public function get_style_depends() { return array( 'digitalisimo-red-neuronal' ); }
	public function get_script_depends() { return array( 'digitalisimo-red-neuronal' ); }

	protected function register_controls() {
		$c = '\\Elementor\\Controls_Manager';
		$red  = array( 'estilo' => 'red' );
		$libre = array( 'estilo' => 'particulas' );

		$this->start_controls_section( 'section_red', array( 'label' => 'Red neuronal' ) );
		$this->add_control( 'modo', array(
			'label'        => 'Dónde se dibuja',
			'type'         => $c::SELECT,
			'default'      => 'fondo',
			'options'      => array( 'fondo' => 'Fondo de la sección o contenedor', 'bloque' => 'Bloque propio' ),
			'prefix_class' => 'digi-red-modo-',
			'description'  => 'Como fondo ocupa todo el contenedor padre, va detrás del contenido y no tapa enlaces ni botones. En el editor se selecciona desde el Navegador.',
		) );
		$this->add_responsive_control( 'alto', array(
			'label'          => 'Alto',
			'type'           => $c::SLIDER,
			'size_units'     => array( 'px', 'vh' ),
			'range'          => array( 'px' => array( 'min' => 80, 'max' => 1200 ), 'vh' => array( 'min' => 10, 'max' => 100 ) ),
			'default'        => array( 'unit' => 'px', 'size' => 400 ),
			'mobile_default' => array( 'unit' => 'px', 'size' => 300 ),
			'selectors'      => array( '{{WRAPPER}} .digi-red' => '--digi-red-alto: {{SIZE}}{{UNIT}};' ),
			'condition'      => array( 'modo' => 'bloque' ),
		) );
		$this->add_control( 'estilo', array(
			'label'   => 'Estilo',
			'type'    => $c::SELECT,
			'default' => 'red',
			'options' => array( 'red' => 'Red neuronal con figuras', 'particulas' => 'Partículas libres' ),
		) );
		$this->add_control( 'puntos', array( 'label' => 'Puntos en escritorio', 'type' => $c::NUMBER, 'min' => 40, 'max' => 1200, 'default' => 360, 'condition' => $red ) );
		$this->add_control( 'puntos_movil', array( 'label' => 'Puntos en el celular', 'type' => $c::NUMBER, 'min' => 20, 'max' => 1200, 'default' => 160, 'condition' => $red ) );
		$this->add_control( 'particulas_puntos', array( 'label' => 'Puntos en escritorio', 'type' => $c::NUMBER, 'min' => 10, 'max' => 600, 'default' => 90, 'condition' => $libre ) );
		$this->add_control( 'particulas_puntos_movil', array( 'label' => 'Puntos en el celular', 'type' => $c::NUMBER, 'min' => 10, 'max' => 600, 'default' => 40, 'condition' => $libre ) );
		$this->add_control( 'tamano', array(
			'label'       => 'Tamaño de los puntos (px)',
			'type'        => $c::SLIDER,
			'range'       => array( 'px' => array( 'min' => 0, 'max' => 12, 'step' => 0.5 ) ),
			'default'     => array( 'unit' => 'px', 'size' => 0 ),
			'description' => '0: el de la marca.',
		) );
		$this->add_control( 'velocidad', array( 'label' => 'Velocidad', 'type' => $c::SLIDER, 'range' => array( 'px' => array( 'min' => 0.1, 'max' => 4, 'step' => 0.1 ) ), 'default' => array( 'unit' => 'px', 'size' => 1 ) ) );
		$this->add_control( 'opacidad', array( 'label' => 'Opacidad', 'type' => $c::SLIDER, 'range' => array( 'px' => array( 'min' => 0.05, 'max' => 1, 'step' => 0.05 ) ), 'default' => array( 'unit' => 'px', 'size' => 1 ) ) );
		$this->add_control( 'lineas', array( 'label' => 'Líneas entre puntos', 'type' => $c::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->add_control( 'distancia', array( 'label' => 'Distancia de las líneas (px)', 'type' => $c::NUMBER, 'min' => 20, 'max' => 400, 'default' => 70, 'condition' => array( 'lineas' => 'yes', 'estilo' => 'red' ) ) );
		$this->add_control( 'particulas_distancia', array( 'label' => 'Distancia de las líneas (px)', 'type' => $c::NUMBER, 'min' => 20, 'max' => 400, 'default' => 120, 'condition' => array( 'lineas' => 'yes', 'estilo' => 'particulas' ) ) );
		$this->add_control( 'senales', array( 'label' => 'Señales que viajan por las líneas', 'type' => $c::SWITCHER, 'return_value' => 'yes', 'default' => 'yes', 'condition' => array( 'lineas' => 'yes' ) ) );
		$this->add_control( 'cursor', array( 'label' => 'Reaccionar al cursor', 'type' => $c::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'section_figuras', array( 'label' => 'Figuras', 'condition' => $red ) );
		$this->add_control( 'figuras', array(
			'label'        => 'Armar figuras con los puntos',
			'type'         => $c::SWITCHER,
			'return_value' => 'yes',
			'default'      => 'yes',
		) );
		$opciones = array_merge( self::FIGURAS, array( '' => 'Ninguna' ) );
		$i = 0;
		foreach ( array_keys( self::FIGURAS ) as $defecto ) {
			++$i;
			$this->add_control( 'figura_' . $i, array( 'label' => 'Figura ' . $i, 'type' => $c::SELECT, 'default' => $defecto, 'options' => $opciones, 'condition' => array( 'figuras' => 'yes' ) ) );
		}
		$this->end_controls_section();

		$this->start_controls_section( 'section_zona', array( 'label' => 'Zona reservada' ) );
		$this->add_control( 'zona', array(
			'label'       => 'Dónde no dibujar',
			'type'        => $c::SELECT,
			'default'     => 'auto',
			'options'     => array( 'auto' => 'Evitar el contenido de la sección', 'margenes' => 'Un rectángulo (márgenes)', 'no' => 'En ninguna parte' ),
			'description' => 'Los puntos y las figuras no pasan sobre el texto. «Evitar el contenido» sólo aplica como fondo.',
		) );
		foreach ( array( 'arriba' => array( 'Desde arriba (%)', 15 ), 'derecha' => array( 'Desde la derecha (%)', 25 ), 'abajo' => array( 'Desde abajo (%)', 15 ), 'izquierda' => array( 'Desde la izquierda (%)', 25 ) ) as $lado => $dato ) {
			$this->add_control( 'zona_' . $lado, array( 'label' => $dato[0], 'type' => $c::NUMBER, 'min' => 0, 'max' => 95, 'default' => $dato[1], 'condition' => array( 'zona' => 'margenes' ) ) );
		}
		$this->end_controls_section();

		$this->start_controls_section( 'section_colores', array( 'label' => 'Colores', 'tab' => $c::TAB_STYLE ) );
		foreach ( array(
			'color_puntos'   => array( 'Puntos', 'puntos', 'globals/colors?id=primary' ),
			'color_puntos_2' => array( 'Puntos (segundo color)', 'puntos-2', 'globals/colors?id=secondary' ),
			'color_acento'   => array( 'Acento y señales', 'acento', 'globals/colors?id=accent' ),
			'color_lineas'   => array( 'Líneas', 'lineas', 'globals/colors?id=secondary' ),
		) as $id => $dato ) {
			$this->add_control( $id, array(
				'label'     => $dato[0],
				'type'      => $c::COLOR,
				'global'    => array( 'default' => $dato[2] ),
				'selectors' => array( '{{WRAPPER}} .digi-red' => '--digi-red-' . $dato[1] . ': {{VALUE}};' ),
			) );
		}
		$this->add_control( 'color_figuras', array(
			'label'       => 'Figuras',
			'type'        => $c::COLOR,
			'description' => 'Vacío: los colores de los puntos.',
			'selectors'   => array( '{{WRAPPER}} .digi-red' => '--digi-red-figuras: {{VALUE}};' ),
			'condition'   => $red,
		) );
		$this->end_controls_section();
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
	public static function fmt( $value ) {
		$text = rtrim( rtrim( sprintf( '%.2F', $value ), '0' ), '.' );
		return '' === $text || '-0' === $text ? '0' : $text;
	}

	/** Atributos `data-*` del marcado a partir de los ajustes guardados (lo que lee el script). */
	public static function attributes( array $s ): array {
		$libre = 'particulas' === ( $s['estilo'] ?? 'red' );
		$figs  = array();
		if ( ! $libre && 'yes' === ( $s['figuras'] ?? 'yes' ) ) {
			$defaults = array_keys( self::FIGURAS );
			for ( $i = 1; $i <= 4; $i++ ) {
				$f = array_key_exists( 'figura_' . $i, $s ) ? (string) $s[ 'figura_' . $i ] : $defaults[ $i - 1 ];
				if ( isset( self::FIGURAS[ $f ] ) ) {
					$figs[] = $f;
				}
			}
		}
		$zona = in_array( $s['zona'] ?? 'auto', array( 'auto', 'margenes', 'no' ), true ) ? ( $s['zona'] ?? 'auto' ) : 'auto';
		$m    = array();
		foreach ( array( 'arriba' => 15, 'derecha' => 25, 'abajo' => 15, 'izquierda' => 25 ) as $lado => $def ) {
			$m[] = self::fmt( self::number( $s[ 'zona_' . $lado ] ?? null, $def, 0, 95 ) );
		}
		$lineas = 'yes' === ( $s['lineas'] ?? 'yes' );
		return array(
			'data-modo'          => 'bloque' === ( $s['modo'] ?? 'fondo' ) ? 'bloque' : 'fondo',
			'data-estilo'        => $libre ? 'particulas' : 'red',
			'data-puntos'        => (string) (int) ( $libre ? self::number( $s['particulas_puntos'] ?? null, 90, 10, 1200 ) : self::number( $s['puntos'] ?? null, 360, 10, 1200 ) ),
			'data-puntos-movil'  => (string) (int) ( $libre ? self::number( $s['particulas_puntos_movil'] ?? null, 40, 10, 1200 ) : self::number( $s['puntos_movil'] ?? null, 160, 10, 1200 ) ),
			'data-tamano'        => self::fmt( self::number( $s['tamano'] ?? null, 0, 0, 12 ) ),
			'data-velocidad'     => self::fmt( self::number( $s['velocidad'] ?? null, 1, 0.1, 4 ) ),
			'data-opacidad'      => self::fmt( self::number( $s['opacidad'] ?? null, 1, 0.05, 1 ) ),
			'data-lineas'        => $lineas ? '1' : '0',
			'data-distancia'     => (string) (int) ( $libre ? self::number( $s['particulas_distancia'] ?? null, 120, 20, 400 ) : self::number( $s['distancia'] ?? null, 70, 20, 400 ) ),
			'data-senales'       => $lineas && 'yes' === ( $s['senales'] ?? 'yes' ) ? '1' : '0',
			'data-cursor'        => 'yes' === ( $s['cursor'] ?? 'yes' ) ? '1' : '0',
			'data-figuras'       => implode( ',', $figs ),
			'data-zona'          => $zona,
			'data-zona-margenes' => implode( ',', $m ),
		);
	}

	protected function render() {
		$attrs = self::attributes( (array) $this->get_settings_for_display() );
		$html  = '<div class="digi-red digi-red--' . esc_attr( $attrs['data-modo'] ) . '" data-digi-red aria-hidden="true"';
		foreach ( $attrs as $name => $value ) {
			$html .= ' ' . $name . '="' . esc_attr( $value ) . '"';
		}
		echo $html . '><canvas class="digi-red__lienzo" aria-hidden="true"></canvas></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
