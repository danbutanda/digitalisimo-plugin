<?php
/**
 * El constructor mínimo para tests/ia-assistant-contenido-clasico.php: `\Elementor\Plugin::$instance->widgets_manager`
 * con los controles de unos widgets clásicos como los reales (lista de íconos con su repetidor, título, texto, botón e
 * imagen; un ajuste de diseño en la pestaña de estilo) y un widget atómico. En el Playground se comprueba con los reales.
 */
namespace Elementor {
	class Plugin {
		public static $instance;
		public $widgets_manager;
	}
	class Fake_Widget {
		private $controls;
		public function __construct( array $controls ) { $this->controls = $controls; }
		public function get_controls() { return $this->controls; }
	}
	class Fake_Widgets_Manager {
		public $types = array();
		public function get_widget_types( $name = null ) { return null === $name ? $this->types : ( $this->types[ $name ] ?? null ); }
	}
}

namespace {
	function digi_fake_control( $name, $type, $tab = 'content', array $more = array() ) {
		return array_merge( array( 'name' => $name, 'type' => $type, 'tab' => $tab ), $more );
	}
	$digi_wm = new \Elementor\Fake_Widgets_Manager();
	$digi_wm->types['icon-list'] = new \Elementor\Fake_Widget(
		array(
			'section_icon' => digi_fake_control( 'section_icon', 'section' ),
			'view'         => digi_fake_control( 'view', 'choose' ),
			'icon_list'    => digi_fake_control(
				'icon_list',
				'repeater',
				'content',
				array(
					'fields'  => array(
						'text'          => digi_fake_control( 'text', 'text', '' ),
						'selected_icon' => digi_fake_control( 'selected_icon', 'icons', '' ),
						'link'          => digi_fake_control( 'link', 'url', '' ),
					),
					'default' => array( array( 'text' => 'Elemento de fábrica' ) ),
				)
			),
			'icon_color'   => digi_fake_control( 'icon_color', 'color', 'style' ),
		)
	);
	$digi_wm->types['heading'] = new \Elementor\Fake_Widget(
		array(
			'title'       => digi_fake_control( 'title', 'textarea', 'content', array( 'default' => 'Agrega tu título' ) ),
			'link'        => digi_fake_control( 'link', 'url' ),
			'header_size' => digi_fake_control( 'header_size', 'select' ),
			'title_color' => digi_fake_control( 'title_color', 'color', 'style' ),
		)
	);
	$digi_wm->types['text-editor'] = new \Elementor\Fake_Widget( array( 'editor' => digi_fake_control( 'editor', 'wysiwyg' ) ) );
	$digi_wm->types['image']       = new \Elementor\Fake_Widget(
		array(
			'image'   => digi_fake_control( 'image', 'media' ),
			'caption' => digi_fake_control( 'caption', 'text' ),
			'link'    => digi_fake_control( 'link', 'url' ),
			'_background_image' => digi_fake_control( '_background_image', 'media', 'advanced' ),
		)
	);
	$digi_wm->types['e-heading'] = new \Elementor\Fake_Widget( array( 'title' => digi_fake_control( 'title', 'text' ) ) );
	\Elementor\Plugin::$instance                  = new \Elementor\Plugin();
	\Elementor\Plugin::$instance->widgets_manager = $digi_wm;
}
