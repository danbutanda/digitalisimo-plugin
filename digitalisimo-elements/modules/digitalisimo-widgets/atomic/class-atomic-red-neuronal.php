<?php
namespace Digitalisimo\Elements;

use Elementor\Modules\AtomicWidgets\Controls\Section;
use Elementor\Modules\AtomicWidgets\Controls\Types\Number_Control;
use Elementor\Modules\AtomicWidgets\Controls\Types\Select_Control;
use Elementor\Modules\AtomicWidgets\Controls\Types\Switch_Control;
use Elementor\Modules\AtomicWidgets\Controls\Types\Text_Control;
use Elementor\Modules\AtomicWidgets\Elements\Base\Atomic_Widget_Base;
use Elementor\Modules\AtomicWidgets\Elements\Base\Has_Template;
use Elementor\Modules\AtomicWidgets\PropTypes\Attributes_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Classes_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Primitives\Boolean_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Primitives\Number_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Primitives\String_Prop_Type;

defined( 'ABSPATH' ) || exit;

/**
 * Red neuronal atómica (editor v4 y servidor MCP, que sólo acepta widgets atómicos): el mismo marcado, la misma hoja y
 * el mismo script que la clásica (`digitalisimo-red-neuronal`, `assets/css/red-neuronal.css`,
 * `assets/js/red-neuronal.js`). Primer uso: la cabecera de digitalisimo.lat. Sólo se registra con los elementos
 * atómicos activos (`Widget_Registry::atomic_red_neuronal()`).
 */
class Atomic_Red_Neuronal extends Atomic_Widget_Base {
	use Has_Template;

	/** Colores aceptados: hexadecimal, rgb(a)/hsl(a) con números o una variable CSS (globales del kit o variables). */
	const COLOR_PATTERN = '/^(#[0-9A-Fa-f]{3,8}|(rgb|rgba|hsl|hsla)\([0-9.,%\s\/]+\)|var\(--[A-Za-z0-9_-]+\))$/';

	const FIGURAS = array( 'ai', 'code', 'marketing', 'cloud', 'ninguna' );

	public static $widget_description = 'Decorative animated neural network (DIGITALISIMO brand): glowing points and synapses drawn on a canvas, never blocks clicks, hidden from screen readers, a still image with prefers-reduced-motion, paused off screen and in hidden tabs. modo "fondo" (default): it fills its parent container (e-flexbox or e-div-block) behind the content, for example the header container; put it as a child of that container. modo "bloque": its own block, alto px (alto-movil on phones). estilo "red": points orbit the cursor and every few seconds assemble the figures figura-1..figura-4 (ai, code, marketing, cloud or ninguna) with their name; estilo "particulas": free floating particles with lines (no figures). zona "auto" keeps points and figures off the texts, buttons and images of the container; "margenes" keeps them off a rectangle given by zona-arriba/derecha/abajo/izquierda (% from each edge); "no" draws everywhere. Colors accept hex, rgb(), hsl() or var(--name) (kit globals like var(--e-global-color-primary) or global variables); empty color-figuras uses the colors of the points. Use this instead of CSS animation/@keyframes for animated backgrounds.';

	public static function get_element_type(): string {
		return 'e-digitalisimo-red-neuronal';
	}

	public function get_title() {
		return 'Red neuronal';
	}

	public function get_icon() {
		return 'eicon-animation';
	}

	public function get_keywords() {
		return array( 'red', 'neuronal', 'partículas', 'puntos', 'fondo', 'animación', 'lienzo', 'digitalisimo', 'atomic' );
	}

	public static function get_computed_html_tag( array $settings ): string {
		return 'div';
	}

	public function get_style_depends() {
		return array_merge( parent::get_style_depends(), array( 'digitalisimo-red-neuronal' ) );
	}

	public function get_script_depends() {
		return array_merge( parent::get_script_depends(), array( 'digitalisimo-red-neuronal' ) );
	}

	private static function color( string $default, string $what ) {
		return String_Prop_Type::make()->regex( self::COLOR_PATTERN )->default( $default )->description( $what . ' color: hex like #1592DA, rgb(), hsl() or var(--name). Empty: ' . ( '' === $default ? 'the colors of the points.' : 'the kit global color.' ) );
	}

	protected static function define_props_schema(): array {
		return array(
			'classes'         => Classes_Prop_Type::make()->default( array() ),
			'modo'            => String_Prop_Type::make()->enum( array( 'fondo', 'bloque' ) )->default( 'fondo' )
				->description( 'fondo: fills the parent container behind its content (absolute, no clicks). bloque: its own block with alto.' ),
			'alto'            => Number_Prop_Type::make()->default( 400 )->description( 'Height in px of the block (modo bloque), 80 to 2000.' ),
			'alto-movil'      => Number_Prop_Type::make()->default( 300 )->description( 'Height in px on phones (up to 767 px wide) in modo bloque, 80 to 2000.' ),
			'estilo'          => String_Prop_Type::make()->enum( array( 'red', 'particulas' ) )->default( 'red' )
				->description( 'red: neural network with figures. particulas: free floating particles with lines, no figures.' ),
			'puntos'          => Number_Prop_Type::make()->default( 360 )->description( 'Points on desktop for estilo red (40 to 1200).' ),
			'puntos-movil'    => Number_Prop_Type::make()->default( 160 )->description( 'Points on phones for estilo red (20 to 1200).' ),
			'particulas-puntos' => Number_Prop_Type::make()->default( 90 )->description( 'Points on desktop for estilo particulas (10 to 600).' ),
			'particulas-puntos-movil' => Number_Prop_Type::make()->default( 40 )->description( 'Points on phones for estilo particulas (10 to 600).' ),
			'tamano'          => Number_Prop_Type::make()->default( 0 )->description( 'Radius of the points in px (0.5 to 12). 0: brand size.' ),
			'velocidad'       => Number_Prop_Type::make()->default( 1 )->description( 'Speed multiplier, 0.1 to 4.' ),
			'opacidad'        => Number_Prop_Type::make()->default( 1 )->description( 'Opacity of the whole drawing, 0.05 to 1.' ),
			'lineas'          => Boolean_Prop_Type::make()->default( true )->description( 'Draw lines (synapses) between near points.' ),
			'distancia'       => Number_Prop_Type::make()->default( 0 )->description( 'Max length of a line in px (20 to 400). 0: 70 for red, 120 for particulas.' ),
			'senales'         => Boolean_Prop_Type::make()->default( true )->description( 'Small accent lights travelling along the lines.' ),
			'seguir-cursor'   => Boolean_Prop_Type::make()->default( true )->description( 'React to the pointer (points orbit it or move away from it).' ),
			'figuras'         => Boolean_Prop_Type::make()->default( true )->description( 'Assemble figures with the points (estilo red).' ),
			'figura-1'        => String_Prop_Type::make()->enum( self::FIGURAS )->default( 'ai' )->description( 'First figure.' ),
			'figura-2'        => String_Prop_Type::make()->enum( self::FIGURAS )->default( 'code' )->description( 'Second figure.' ),
			'figura-3'        => String_Prop_Type::make()->enum( self::FIGURAS )->default( 'marketing' )->description( 'Third figure.' ),
			'figura-4'        => String_Prop_Type::make()->enum( self::FIGURAS )->default( 'cloud' )->description( 'Fourth figure.' ),
			'zona'            => String_Prop_Type::make()->enum( array( 'auto', 'margenes', 'no' ) )->default( 'auto' )
				->description( 'Reserved zone where no points or figures are drawn: auto (the texts, buttons and images of the container, modo fondo), margenes (a rectangle) or no.' ),
			'zona-arriba'     => Number_Prop_Type::make()->default( 15 )->description( 'Reserved rectangle (zona margenes): % from the top edge.' ),
			'zona-derecha'    => Number_Prop_Type::make()->default( 25 )->description( 'Reserved rectangle: % from the right edge.' ),
			'zona-abajo'      => Number_Prop_Type::make()->default( 15 )->description( 'Reserved rectangle: % from the bottom edge.' ),
			'zona-izquierda'  => Number_Prop_Type::make()->default( 25 )->description( 'Reserved rectangle: % from the left edge.' ),
			'color-puntos'    => self::color( 'var(--e-global-color-primary)', 'Main points' ),
			'color-puntos-2'  => self::color( 'var(--e-global-color-secondary)', 'Second points' ),
			'color-acento'    => self::color( 'var(--e-global-color-accent)', 'Accent points and signals' ),
			'color-lineas'    => self::color( 'var(--e-global-color-secondary)', 'Lines' ),
			'color-figuras'   => self::color( '', 'Figures' ),
			'attributes'      => Attributes_Prop_Type::make(),
		);
	}

	protected function define_atomic_controls(): array {
		$figuras = array();
		foreach ( array( 'ai' => 'AI', 'code' => 'CODE', 'marketing' => 'MARKETING', 'cloud' => 'CLOUD', 'ninguna' => 'Ninguna' ) as $value => $label ) {
			$figuras[] = array( 'value' => $value, 'label' => $label );
		}
		$fig = array();
		for ( $i = 1; $i <= 4; $i++ ) {
			$fig[] = Select_Control::bind_to( 'figura-' . $i )->set_label( 'Figura ' . $i )->set_options( $figuras );
		}
		return array(
			Section::make()->set_label( 'Red neuronal' )->set_id( 'content' )->set_items(
				array(
					Select_Control::bind_to( 'modo' )->set_label( 'Dónde se dibuja' )->set_options( array( array( 'value' => 'fondo', 'label' => 'Fondo del contenedor' ), array( 'value' => 'bloque', 'label' => 'Bloque propio' ) ) ),
					Number_Control::bind_to( 'alto' )->set_label( 'Alto del bloque (px)' )->set_min( 80 )->set_max( 2000 ),
					Number_Control::bind_to( 'alto-movil' )->set_label( 'Alto en el celular (px)' )->set_min( 80 )->set_max( 2000 ),
					Select_Control::bind_to( 'estilo' )->set_label( 'Estilo' )->set_options( array( array( 'value' => 'red', 'label' => 'Red neuronal con figuras' ), array( 'value' => 'particulas', 'label' => 'Partículas libres' ) ) ),
					Number_Control::bind_to( 'puntos' )->set_label( 'Puntos en escritorio (red)' )->set_min( 40 )->set_max( 1200 ),
					Number_Control::bind_to( 'puntos-movil' )->set_label( 'Puntos en el celular (red)' )->set_min( 20 )->set_max( 1200 ),
					Number_Control::bind_to( 'particulas-puntos' )->set_label( 'Puntos en escritorio (partículas)' )->set_min( 10 )->set_max( 600 ),
					Number_Control::bind_to( 'particulas-puntos-movil' )->set_label( 'Puntos en el celular (partículas)' )->set_min( 10 )->set_max( 600 ),
					Number_Control::bind_to( 'tamano' )->set_label( 'Tamaño de los puntos (px, 0 = el de la marca)' )->set_min( 0 )->set_max( 12 ),
					Number_Control::bind_to( 'velocidad' )->set_label( 'Velocidad (0.1 a 4)' )->set_min( 0 )->set_max( 4 ),
					Number_Control::bind_to( 'opacidad' )->set_label( 'Opacidad (0.05 a 1)' )->set_min( 0 )->set_max( 1 ),
					Switch_Control::bind_to( 'lineas' )->set_label( 'Líneas entre puntos' ),
					Number_Control::bind_to( 'distancia' )->set_label( 'Distancia de las líneas (px, 0 = automática)' )->set_min( 0 )->set_max( 400 ),
					Switch_Control::bind_to( 'senales' )->set_label( 'Señales que viajan por las líneas' ),
					Switch_Control::bind_to( 'seguir-cursor' )->set_label( 'Reaccionar al cursor' ),
				)
			),
			Section::make()->set_label( 'Figuras' )->set_id( 'figuras' )->set_items( array_merge( array( Switch_Control::bind_to( 'figuras' )->set_label( 'Armar figuras con los puntos' ) ), $fig ) ),
			Section::make()->set_label( 'Zona reservada' )->set_id( 'zona' )->set_items(
				array(
					Select_Control::bind_to( 'zona' )->set_label( 'Dónde no dibujar' )->set_options( array( array( 'value' => 'auto', 'label' => 'Evitar el contenido del contenedor' ), array( 'value' => 'margenes', 'label' => 'Un rectángulo (márgenes)' ), array( 'value' => 'no', 'label' => 'En ninguna parte' ) ) ),
					Number_Control::bind_to( 'zona-arriba' )->set_label( 'Desde arriba (%)' )->set_min( 0 )->set_max( 95 ),
					Number_Control::bind_to( 'zona-derecha' )->set_label( 'Desde la derecha (%)' )->set_min( 0 )->set_max( 95 ),
					Number_Control::bind_to( 'zona-abajo' )->set_label( 'Desde abajo (%)' )->set_min( 0 )->set_max( 95 ),
					Number_Control::bind_to( 'zona-izquierda' )->set_label( 'Desde la izquierda (%)' )->set_min( 0 )->set_max( 95 ),
				)
			),
			Section::make()->set_label( 'Colores' )->set_id( 'colores' )->set_items(
				array(
					Text_Control::bind_to( 'color-puntos' )->set_label( 'Puntos' ),
					Text_Control::bind_to( 'color-puntos-2' )->set_label( 'Puntos (segundo color)' ),
					Text_Control::bind_to( 'color-acento' )->set_label( 'Acento y señales' ),
					Text_Control::bind_to( 'color-lineas' )->set_label( 'Líneas' ),
					Text_Control::bind_to( 'color-figuras' )->set_label( 'Figuras (vacío: los de los puntos)' ),
				)
			),
			Section::make()->set_label( 'Ajustes' )->set_id( 'settings' )->set_items( array( Text_Control::bind_to( '_cssid' )->set_label( 'ID' ) ) ),
		);
	}

	protected function get_templates(): array {
		return array(
			'digitalisimo/elements/red-neuronal' => __DIR__ . '/atomic-red-neuronal.html.twig',
		);
	}
}
