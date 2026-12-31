<?php
/**
 * El constructor simulado para tests/ia-assistant-widgets-pagina.php: sobre el de elementor-clasico.php (los widgets
 * clásicos con sus controles), lo que usa `digitalisimo-ia/page-widgets` para leer y guardar un documento como las
 * herramientas del constructor (`get_doc_or_auto_save()`, `Document_Mutator::save_as_draft()`), los tipos de
 * contenedor, widgets con nombre, título, categoría y configuración (uno anidado, con contenedores dentro), el
 * permiso de diseño, las etiquetas dinámicas y el pintado. Con el constructor de verdad:
 * tests/playground/ia-page-widgets.sh.
 */
namespace Elementor\Modules\AtomicWidgets\Elements\Base {
	abstract class Atomic_Widget_Base {}
}

namespace Elementor\Core\Utils\Document {
	/** Guarda como el núcleo: el árbol al documento. `$GLOBALS['pw_on_save']` deja simular lo que hace el constructor. */
	class Document_Mutator {
		private static $one;
		public static function instance() { return self::$one ? self::$one : ( self::$one = new self() ); }
		public function save_as_draft( $doc, array $tree, $flag = false ) {
			$GLOBALS['pw_saves'] = (int) ( $GLOBALS['pw_saves'] ?? 0 ) + 1;
			if ( isset( $GLOBALS['pw_on_save'] ) ) {
				$tree = call_user_func( $GLOBALS['pw_on_save'], $tree, $doc );
				if ( ! is_array( $tree ) ) {
					return $tree;
				}
			}
			// Como Document::save() y la meta registrada: a quien no tiene HTML libre se le limpia el diseño entero, dos veces.
			$raw  = json_encode( self::load( self::wash( $tree ) ) );
			$safe = json_decode( $raw, true );
			$raw  = current_user_can( 'unfiltered_html' ) ? $raw : json_encode( self::wash( $safe ) );
			$GLOBALS['meta'][ $doc->id ]['_elementor_data'] = \sanitize_meta( '_elementor_data', $raw, 'post' );
			return true;
		}
		public static function wash( $v ) { return current_user_can( 'unfiltered_html' ) ? $v : ( is_array( $v ) ? array_map( array( __CLASS__, 'wash' ), $v ) : ( is_string( $v ) ? wp_kses_post( $v ) : $v ) ); }
		/** Como el núcleo: guarda cada pieza como quedó al cargarla (las de antes traducen sus ajustes: `$GLOBALS['pw_load']`). */
		private static function load( array $els ) {
			foreach ( $els as $i => $el ) {
				$fn = $GLOBALS['pw_load'][ $el['widgetType'] ?? '' ] ?? null;
				if ( $fn ) {
					$els[ $i ]['settings'] = call_user_func( $fn, (array) $el['settings'] );
				}
				$els[ $i ]['elements'] = self::load( $el['elements'] ?? array() );
			}
			return $els;
		}
	}
}

namespace {
	class Digi_PW_Document {
		public $id;
		public function __construct( $id ) { $this->id = (int) $id; }
		public function get_elements_data() { $raw = json_decode( (string) ( $GLOBALS['meta'][ $this->id ]['_elementor_data'] ?? '[]' ), true ); return is_array( $raw ) ? $raw : array(); }
		public function set_is_saving( $v ) {}
		public function get_post() { return get_post( $this->id ); }
	}
	class Digi_PW_Documents {
		public function get( $id, $from_cache = true ) { return new Digi_PW_Document( $id ); }
		public function get_doc_or_auto_save( $id, $user = 0 ) { return new Digi_PW_Document( $id ); }
		public function switch_to_document( $doc ) {}
		public function restore_document() {}
	}
	class Digi_PW_Widget extends \Elementor\Fake_Widget {
		public $name; public $title; public $cats; public $words; public $panel; public $config;
		public function __construct( $name, $title, array $controls, array $more = array() ) {
			parent::__construct( $controls );
			$this->name   = $name;
			$this->title  = $title;
			$this->cats   = $more['categories'] ?? array( 'general' );
			$this->words  = $more['keywords'] ?? array();
			$this->panel  = $more['panel'] ?? true;
			$this->config = $more['config'] ?? array();
		}
		public function get_name() { return $this->name; }
		public function get_title() { return $this->title; }
		public function get_categories() { return $this->cats; }
		public function get_keywords() { return $this->words; }
		public function show_in_panel() { return $this->panel; }
		public function get_config() { return $this->config; }
	}
	class Digi_PW_Atomic extends \Elementor\Modules\AtomicWidgets\Elements\Base\Atomic_Widget_Base {
		public function get_name() { return 'e-heading'; }
		public function get_title() { return 'Título'; }
		public function get_categories() { return array( 'v4-elements' ); }
		public function get_keywords() { return array(); }
		public function show_in_panel() { return true; }
		public function get_controls() { return array(); }
	}
	class Digi_PW_Element {
		private $data;
		public function __construct( array $data ) {
			$fn = $GLOBALS['pw_load'][ $data['widgetType'] ?? '' ] ?? null;
			if ( $fn ) {
				$data['settings'] = call_user_func( $fn, (array) ( $data['settings'] ?? array() ) );
			}
			$this->data = $data;
		}
		public function get_data( $key = null ) { return null === $key ? $this->data : ( $this->data[ $key ] ?? null ); }
		public function get_config() { return array(); }
		public function print_element() {
			$type = (string) ( $this->data['widgetType'] ?? '' );
			$fn   = $GLOBALS['pw_render'][ $type ] ?? null;
			echo '<div class="elementor-element"><div class="elementor-widget-container">' . ( $fn ? call_user_func( $fn, (array) ( $this->data['settings'] ?? array() ) ) : '<p>contenido</p>' ) . '</div></div>';
		}
	}
	class Digi_PW_Elements {
		public $types = array( 'container', 'section', 'column', 'e-div-block', 'e-flexbox' );
		public function get_element_types( $name = null ) { return ! in_array( $name, $this->types, true ) ? null : ( isset( $this->boxes[ $name ] ) ? $this->boxes[ $name ] : new Digi_PW_Element( array( 'elType' => $name ) ) ); }
		/** Los contenedores con sus controles, como los registra el núcleo (el de `structure` es de su propio tipo). */
		public $boxes = array();
		public function __construct() {
			$c    = 'digi_fake_control';
			$base = digi_fake_advanced() + array( 'section_layout' => $c( 'section_layout', 'section', 'layout', array( 'label' => 'Diseño' ) ), 'section_background' => $c( 'section_background', 'section', 'style', array( 'label' => 'Fondo' ) ), 'background_background' => $c( 'background_background', 'choose', 'style', array( 'label' => 'Tipo de fondo', 'options' => array( 'classic' => array( 'title' => 'Clásico' ) ), 'section' => 'section_background' ) ), 'background_color' => $c( 'background_color', 'color', 'style', array( 'label' => 'Color de fondo', 'section' => 'section_background' ) ), 'padding' => $c( 'padding', 'dimensions', 'layout', array( 'label' => 'Relleno', 'size_units' => array( 'px', '%' ), 'is_responsive' => true, 'section' => 'section_layout' ) ) );
			$this->boxes = array(
				'container' => new Digi_PW_Widget( 'container', 'Contenedor', $base + array( 'flex_direction' => $c( 'flex_direction', 'choose', 'layout', array( 'label' => 'Dirección', 'options' => array( 'row' => array( 'title' => 'Fila' ), 'column' => array( 'title' => 'Columna' ) ), 'is_responsive' => true, 'section' => 'section_layout' ) ), 'custom_css' => $c( 'custom_css', 'code', 'advanced', array( 'label' => 'CSS propio', 'language' => 'css' ) ) ) ),
				'section'   => new Digi_PW_Widget( 'section', 'Sección', $base + array( 'structure' => $c( 'structure', 'structure', 'layout', array( 'section' => 'section_layout' ) ) ) ),
				'column'    => new Digi_PW_Widget( 'column', 'Columna', $base + array( '_inline_size' => $c( '_inline_size', 'number', 'layout', array( 'label' => 'Ancho (%)', 'is_responsive' => true, 'section' => 'section_layout', 'min' => 2, 'max' => 98, 'device_args' => array( 'tablet' => array( 'max' => 100 ), 'mobile' => array( 'placeholder' => 100, 'max' => 100 ) ) ) ), '_column_size' => $c( '_column_size', 'select', 'layout' ) ) ),
			);
		}
		public function create_element_instance( array $data ) { return new Digi_PW_Element( $data ); }
	}
	class Digi_PW_Roles { public function user_can( $what ) { return empty( $GLOBALS['pw_content_only'] ); } }
	class Digi_PW_Experiments { public function is_feature_active( $name ) { return 'container' === $name ? ! empty( $GLOBALS['pw_containers'] ) : false; } }
	/** Como el editor del núcleo: sin decidir es null, y is_edit_mode() contesta ya resuelto. */
	class Digi_PW_Editor {
		private $is_edit_mode;
		public function set_edit_mode( $mode ) { $this->is_edit_mode = $mode; }
		public function is_edit_mode() { return null === $this->is_edit_mode ? false : (bool) $this->is_edit_mode; }
	}
	class Digi_PW_Files { public function clear_cache() { $GLOBALS['pw_css_cleared'] = (int) ( $GLOBALS['pw_css_cleared'] ?? 0 ) + 1; } }
	class Digi_PW_Tags {
		public $tags = array(
			'post-title' => array( 'title' => 'Título de la entrada', 'categories' => array( 'text' ) ),
			'site-url'   => array( 'title' => 'Dirección del sitio', 'categories' => array( 'url' ) ),
		);
		public function get_tags_config() { return $this->tags; }
		public function get_tag_info( $name ) { return isset( $this->tags[ $name ] ) ? array( 'class' => $this->tags[ $name ]['class'] ?? 'ElementorPro\\Modules\\DynamicTags\\Tag' ) : null; }
		public function tag_data_to_tag_text( $id, $name, array $settings = array() ) { return sprintf( '[elementor-tag id="%s" name="%s" settings="%s"]', $id, $name, rawurlencode( (string) json_encode( $settings, JSON_FORCE_OBJECT ) ) ); }
	}

	$GLOBALS['pw_containers'] = true;
	$pw                       = \Elementor\Plugin::$instance;
	$pw->documents            = new Digi_PW_Documents();
	$pw->elements_manager     = new Digi_PW_Elements();
	$pw->role_manager         = new Digi_PW_Roles();
	foreach ( array( 'experiments' => new Digi_PW_Experiments(), 'files_manager' => new Digi_PW_Files(), 'dynamic_tags' => new Digi_PW_Tags(), 'editor' => new Digi_PW_Editor() ) as $pw_key => $pw_value ) {
		@$pw->$pw_key = $pw_value; // phpcs:ignore -- el Plugin simulado no declara estas propiedades.
	}
	/** Registra un widget con nombre: los de elementor-clasico.php no dicen el suyo. */
	function digi_pw_widget( $name, $title, array $controls, array $more = array() ) {
		\Elementor\Plugin::$instance->widgets_manager->types[ $name ] = new Digi_PW_Widget( $name, $title, $controls, $more );
	}
}

namespace {
	// Al pintar de prueba se cierran la red y el correo, y después se dejan como estaban.
	if ( ! function_exists( 'remove_filter' ) ) {
		function remove_filter( $hook, $cb, $prio = 10 ) {
			foreach ( $GLOBALS['hooks'][ $hook ] ?? array() as $i => $one ) {
				if ( $one === $cb ) unset( $GLOBALS['hooks'][ $hook ][ $i ] );
			}
			return true;
		}
	}
	if ( ! function_exists( '__return_false' ) ) { function __return_false() { return false; } }
}
