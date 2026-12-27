<?php
/**
 * El constructor mínimo para tests/ia-assistant-contenido-clasico.php: `\Elementor\Plugin::$instance->widgets_manager`
 * con los controles de unos widgets clásicos como los reales (lista de íconos con su repetidor, título, texto, botón e
 * imagen; un ajuste de diseño en la pestaña de estilo) y un widget atómico. En el Playground se comprueba con los reales.
 */
namespace Elementor\Core\Frontend {
	/** Como el núcleo: en el frente (sin REST ni administración) los controles pierden su pestaña. */
	class Performance {
		public static $optimize = false;
		public static function should_optimize_controls() { return self::$optimize; }
	}
}

namespace Elementor {
	class Plugin {
		public static $instance;
		public $widgets_manager;
		public $elements_manager;
		public $role_manager;
		public $documents;
		public $db;
	}
	/** Como Plugin::$instance->db: el texto plano del documento (búsquedas), que guarda la revisión. */
	class Fake_DB_Elementor {
		public $plain = array();
		public function save_plain_text( $id ) { $this->plain[] = (int) $id; }
	}
	class Fake_Document {
		public $id; public $saving = false;
		public function __construct( $id ) { $this->id = $id; }
		public function set_is_saving( $v ) { $this->saving = (bool) $v; }
	}
	class Fake_Documents {
		public function get( $id, $from_cache = true ) { return new Fake_Document( (int) $id ); }
	}
	class Fake_Widget {
		private $controls;
		public function __construct( array $controls ) { $this->controls = $controls; }
		public function get_controls() {
			// Con la optimización del frente, el núcleo quita `tab` y todo parece de contenido.
			if ( \Elementor\Core\Frontend\Performance::$optimize ) {
				return array_map( function ( $c ) { unset( $c['tab'] ); return $c; }, $this->controls );
			}
			return $this->controls;
		}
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
	/** Los de la pestaña Avanzado que tiene todo widget (clases, id, atributos). */
	function digi_fake_advanced() {
		return array(
			'_css_classes' => digi_fake_control( '_css_classes', 'text', 'advanced' ),
			'_element_id'  => digi_fake_control( '_element_id', 'text', 'advanced' ),
			'_attributes'  => digi_fake_control( '_attributes', 'textarea', 'advanced' ),
		);
	}
	$digi_wm = new \Elementor\Fake_Widgets_Manager();
	$digi_wm->types['icon-list'] = new \Elementor\Fake_Widget(
		digi_fake_advanced() + array(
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
		digi_fake_advanced() + array(
			'title'       => digi_fake_control( 'title', 'textarea', 'content', array( 'default' => 'Agrega tu título' ) ),
			'link'        => digi_fake_control( 'link', 'url' ),
			'header_size' => digi_fake_control( 'header_size', 'select' ),
			'title_color' => digi_fake_control( 'title_color', 'color', 'style' ),
		)
	);
	$digi_wm->types['text-editor'] = new \Elementor\Fake_Widget( digi_fake_advanced() + array( 'editor' => digi_fake_control( 'editor', 'wysiwyg' ) ) );
	$digi_wm->types['image']       = new \Elementor\Fake_Widget(
		digi_fake_advanced() + array(
			'image'          => digi_fake_control( 'image', 'media' ),
			'caption_source' => digi_fake_control( 'caption_source', 'select', 'content', array( 'default' => 'none' ) ),
			'caption'        => digi_fake_control( 'caption', 'text', 'content', array( 'condition' => array( 'caption_source' => 'custom' ) ) ),
			'link'    => digi_fake_control( 'link', 'url' ),
			'_background_image' => digi_fake_control( '_background_image', 'media', 'advanced' ),
		)
	);
	$digi_wm->types['button'] = new \Elementor\Fake_Widget( digi_fake_advanced() + array( 'text' => digi_fake_control( 'text', 'text' ), 'link' => digi_fake_control( 'link', 'url' ) ) );
	// El formulario: textos de contenido que son a dónde van los datos de clientes y claves de servicios.
	$digi_wm->types['form'] = new \Elementor\Fake_Widget(
		digi_fake_advanced() + array(
			'form_name'         => digi_fake_control( 'form_name', 'text' ),
			'button_text'       => digi_fake_control( 'button_text', 'text' ),
			'email_to'          => digi_fake_control( 'email_to', 'text' ),
			'mailchimp_api_key' => digi_fake_control( 'mailchimp_api_key', 'text' ),
			'redirect_to'       => digi_fake_control( 'redirect_to', 'text' ),
		)
	);
	$digi_wm->types['e-heading'] = new \Elementor\Fake_Widget( array( 'title' => digi_fake_control( 'title', 'text' ) ) );
	\Elementor\Plugin::$instance                  = new \Elementor\Plugin();
	\Elementor\Plugin::$instance->widgets_manager = $digi_wm;
	\Elementor\Plugin::$instance->documents       = new \Elementor\Fake_Documents();
	\Elementor\Plugin::$instance->db              = new \Elementor\Fake_DB_Elementor();
}
