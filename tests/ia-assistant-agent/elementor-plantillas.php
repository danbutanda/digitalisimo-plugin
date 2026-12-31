<?php
/**
 * El Theme Builder y las ventanas emergentes simulados para tests/ia-assistant-plantillas.php: condiciones con sus nombres,
 * grupos y prioridades como las del constructor, su registro (el orden en que las lee el sitio), los tipos de documento y
 * los controles de los disparadores. Se carga después de elementor-widgets.php. Con el constructor de verdad:
 * tests/playground/ia-site-templates.sh.
 */
namespace ElementorPro\Modules\ThemeBuilder {
	class Module {
		private static $one;
		public $conditions;
		public $locations;
		public static function instance() {
			if ( ! self::$one ) {
				self::$one             = new self();
				self::$one->conditions = new \Digi_TB_Conditions();
				self::$one->locations  = new \Digi_TB_Locations();
			}
			return self::$one;
		}
		public function get_conditions_manager() { return $this->conditions; }
		public function get_locations_manager() { return $this->locations; }
	}
}

namespace ElementorPro\Modules\Popup\DisplaySettings {
	abstract class Fake_Stack {
		public function __construct( array $data ) {}
		public function get_controls() {
			$out = array();
			foreach ( static::GROUPS as $group => $fields ) {
				$out[ $group . '_heading' ] = array( 'type' => 'heading' );
				foreach ( $fields as $name => $control ) $out[ $group . '_' . $name ] = $control + array( 'condition' => array( $group => 'yes' ) );
				$out[ $group ] = array( 'type' => 'switcher' );
			}
			return $out;
		}
	}
	class Triggers extends Fake_Stack {
		const GROUPS = array(
			'page_load'    => array( 'delay' => array( 'type' => 'number', 'default' => 0, 'min' => 0 ) ),
			'scrolling'    => array( 'direction' => array( 'type' => 'select', 'default' => 'down', 'options' => array( 'down' => 'Down', 'up' => 'Up' ) ), 'offset' => array( 'type' => 'number', 'default' => 50, 'min' => 1, 'max' => 100 ) ),
			'scrolling_to' => array( 'selector' => array( 'type' => 'text' ) ),
			'click'        => array( 'times' => array( 'type' => 'number', 'default' => 1, 'min' => 1 ) ),
			'exit_intent'  => array(),
			'inactivity'   => array( 'time' => array( 'type' => 'number', 'default' => 30, 'min' => 1 ) ),
		);
	}
	class Timing extends Fake_Stack {
		const GROUPS = array(
			'times'    => array( 'times' => array( 'type' => 'number', 'default' => 3, 'min' => 1 ), 'period' => array( 'type' => 'select', 'default' => '', 'options' => array( '' => 'Persisting', 'day' => 'Day' ) ) ),
			'devices'  => array( 'devices' => array( 'type' => 'select2', 'multiple' => true, 'default' => array( 'desktop', 'mobile' ), 'options' => array( 'desktop' => 'Desktop', 'mobile' => 'Mobile' ) ) ),
			'browsers' => array( 'browsers' => array( 'type' => 'select', 'default' => 'all', 'options' => array( 'all' => 'All', 'custom' => 'Custom' ) ), 'browsers_options' => array( 'type' => 'select2', 'multiple' => true, 'default' => array(), 'options' => array( 'ff' => 'Firefox' ) ) ),
			'url'      => array( 'action' => array( 'type' => 'select', 'default' => 'show', 'options' => array( 'show' => 'Show', 'regex' => 'Regex' ) ), 'url' => array( 'type' => 'text' ) ),
			'schedule' => array( 'timezone' => array( 'type' => 'select', 'default' => 'site', 'options' => array( 'site' => 'Site', 'visitor' => 'Visitor' ) ), 'start_date' => array( 'type' => 'date_time' ), 'end_date' => array( 'type' => 'date_time' ), 'server_datetime' => array( 'type' => 'hidden' ) ),
		);
	}
}

namespace {
	abstract class Digi_TB_Condition {
		public static $type = 'singular'; public static $number = 40;
		public $name; public $kids; public $item;
		public function __construct( $name, array $kids = array(), $item = null ) { $this->name = $name; $this->kids = $kids; $this->item = $item; }
		public static function get_type() { return static::$type; }
		public static function get_priority() { return static::$number; }
		public function get_sub_conditions() { return $this->kids; }
		public function get_label() { return ucfirst( $this->name ); }
		public function get_controls() { return $this->item ? array( 'x' => array( 'type' => 'query', 'autocomplete' => array( 'object' => $this->item[0], 'query' => $this->item[1] ) ) ) : array(); }
	}
	class Digi_TB_General extends Digi_TB_Condition { public static $type = 'general'; public static $number = 100; }
	class Digi_TB_Archive extends Digi_TB_Condition { public static $type = 'archive'; public static $number = 80; }
	class Digi_TB_Tax extends Digi_TB_Condition { public static $type = 'archive'; public static $number = 70; }
	class Digi_TB_Singular extends Digi_TB_Condition { public static $number = 60; }
	class Digi_TB_One extends Digi_TB_Condition {}
	class Digi_TB_Front extends Digi_TB_Condition { public static $number = 30; }
	class Digi_TB_Lost extends Digi_TB_Condition { public static $number = 20; }
	class Digi_TB_Conditions {
		public $list; public $cache;
		public function __construct() {
			$this->cache = new Digi_TB_Cache();
			$this->list  = array(
				'general'              => new Digi_TB_General( 'general', array( 'archive', 'singular', 'woocommerce' ) ),
				'woocommerce'          => new Digi_TB_Archive( 'woocommerce', array( 'shop_page', 'product_archive' ) ),
				'shop_page'            => new Digi_TB_Front( 'shop_page' ),
				'product_archive'      => new Digi_TB_Archive( 'product_archive', array( 'shop_page', 'product_search' ) ),
				'product_search'       => new Digi_TB_Tax( 'product_search' ),
				'archive'              => new Digi_TB_Archive( 'archive', array( 'search', 'post_archive' ) ),
				'search'               => new Digi_TB_Tax( 'search' ),
				'post_archive'         => new Digi_TB_Tax( 'post_archive', array( 'category' ) ),
				'category'             => new Digi_TB_Tax( 'category', array(), array( 'tax', array( 'taxonomy' => 'category' ) ) ),
				'singular'             => new Digi_TB_Singular( 'singular', array( 'front_page', 'post', 'page', 'child_of', 'by_author', 'not_found404' ) ),
				'front_page'           => new Digi_TB_Front( 'front_page' ),
				'post'                 => new Digi_TB_One( 'post', array( 'in_category', 'in_category_children', 'post_by_author' ), array( 'post', array( 'post_type' => 'post' ) ) ),
				'in_category'          => new Digi_TB_One( 'in_category', array(), array( 'tax', array( 'taxonomy' => 'category' ) ) ),
				'in_category_children' => new Digi_TB_One( 'in_category_children', array(), array( 'tax', array( 'taxonomy' => 'category' ) ) ),
				'post_by_author'       => new Digi_TB_One( 'post_by_author', array(), array( 'author', array() ) ),
				'page'                 => new Digi_TB_One( 'page', array( 'page_by_author' ), array( 'post', array( 'post_type' => 'page' ) ) ),
				'page_by_author'       => new Digi_TB_One( 'page_by_author', array(), array( 'author', array() ) ),
				'child_of'             => new Digi_TB_One( 'child_of', array(), array( 'post', array( 'post_type' => array( 'page' ) ) ) ),
				'by_author'            => new Digi_TB_One( 'by_author', array(), array( 'author', array() ) ),
				'not_found404'         => new Digi_TB_Lost( 'not_found404' ),
			);
		}
		public function get_condition( $name ) { return $this->list[ $name ] ?? false; }
		public function get_cache() { return $this->cache; }
		public function clear_location_cache() { ++$GLOBALS['tb_cleared']; }
	}
	/** Como Conditions_Cache: una opción por ubicación, que se rehace por fecha. */
	class Digi_TB_Cache {
		const OPTION = 'elementor_pro_theme_builder_conditions';
		public function get_by_location( $location ) { return get_option( self::OPTION, array() )[ $location ] ?? array(); }
		public function refresh() { return $this; }
		public function regenerate() {
			$ids = array_keys( array_filter( $GLOBALS['posts'], function ( $p ) { return 'elementor_library' === $p->post_type && in_array( $p->post_status, array( 'publish', 'draft' ), true ) && isset( $GLOBALS['meta'][ $p->ID ]['_elementor_conditions'] ); } ) );
			usort( $ids, function ( $a, $b ) { return strcmp( $GLOBALS['posts'][ $b ]->post_date, $GLOBALS['posts'][ $a ]->post_date ) ?: $a <=> $b; } );
			$out = array();
			foreach ( $ids as $id ) $out[ Digi_TB_Doc::LOCATIONS[ $GLOBALS['meta'][ $id ]['_elementor_template_type'] ] ?? '' ][ $id ] = $GLOBALS['meta'][ $id ]['_elementor_conditions'];
			update_option( self::OPTION, $out );
		}
	}
	class Digi_TB_Locations { public function get_location( $name ) { return array( 'multiple' => 'popup' === $name ); } }
	class Digi_TB_Doc extends Digi_PW_Document {
		const LOCATIONS = array( 'header' => 'header', 'footer' => 'footer', 'single-post' => 'single', 'error-404' => 'single', 'archive' => 'archive', 'popup' => 'popup' );
		public static $root = ''; public static $kind = '';
		public static function get_property( $name ) { return 'condition_type' === $name ? static::$root : ( 'support_conditions' === $name ? '' !== static::$root : null ); }
		public function get_location() { return self::LOCATIONS[ $GLOBALS['meta'][ $this->id ]['_elementor_template_type'] ?? '' ] ?? ''; }
		public function get_main_id() { return $this->id; }
		public function get_edit_url() { return 'https://sitio.test/wp-admin/post.php?post=' . $this->id . '&action=elementor'; }
		public function get_post() { return get_post( $this->id ); }
		public function get_controls() {
			return array(
				'post_status'             => array( 'type' => 'select', 'tab' => 'settings', 'options' => array( 'publish' => 'x' ) ),
				'section_x'               => array( 'type' => 'section', 'tab' => 'settings', 'label' => 'Ajustes' ),
				'width'                   => array( 'type' => 'slider', 'tab' => 'settings', 'section' => 'section_x', 'label' => 'Ancho', 'size_units' => array( 'px', 'vw' ) ),
				'close_button'            => array( 'type' => 'switcher', 'tab' => 'settings', 'section' => 'section_x', 'label' => 'Close Button', 'default' => 'yes' ),
				'prevent_close_on_background_click' => array( 'type' => 'switcher', 'tab' => 'settings', 'section' => 'section_x', 'label' => 'Prevent Closing on Overlay' ),
				'open_selector'           => array( 'type' => 'text', 'tab' => 'settings', 'section' => 'section_x', 'label' => 'Open By Selector' ),
				'custom_css'              => array( 'type' => 'code', 'tab' => 'advanced', 'label' => 'CSS' ),
				'digitalisimo_tb_priority' => array( 'type' => 'number', 'tab' => 'settings', 'section' => 'section_x', 'label' => 'Prioridad', 'min' => 1, 'max' => 99 ),
			);
		}
		public function save( array $data ) {
			if ( isset( $data['elements'] ) ) update_post_meta( $this->id, '_elementor_data', wp_slash( json_encode( isset( $GLOBALS['tb_save'] ) ? call_user_func( $GLOBALS['tb_save'], $data['elements'] ) : $data['elements'] ) ) );
			if ( ! empty( $data['settings'] ) ) update_post_meta( $this->id, '_elementor_page_settings', $data['settings'] );
			return true;
		}
	}
	class Digi_TB_General_Doc extends Digi_TB_Doc { public static $root = 'general'; }
	class Digi_TB_Single_Doc extends Digi_TB_Doc { public static $root = 'singular'; }
	class Digi_TB_Archive_Doc extends Digi_TB_Doc { public static $root = 'archive'; }
	class Digi_TB_Documents extends Digi_PW_Documents {
		const KINDS = array( 'header' => 'Digi_TB_General_Doc', 'footer' => 'Digi_TB_General_Doc', 'popup' => 'Digi_TB_General_Doc', 'single-post' => 'Digi_TB_Single_Doc', 'error-404' => 'Digi_TB_Single_Doc', 'archive' => 'Digi_TB_Archive_Doc', 'loop-item' => 'Digi_TB_Doc', 'container' => 'Digi_TB_Doc', 'section' => 'Digi_TB_Doc', 'page' => 'Digi_TB_Doc' );
		private function make( $id ) { $class = self::KINDS[ $GLOBALS['meta'][ $id ]['_elementor_template_type'] ?? '' ] ?? 'Digi_TB_Doc'; return new $class( $id ); }
		public function get( $id, $from_cache = true ) { return $this->make( $id ); }
		public function get_doc_or_auto_save( $id, $user = 0 ) { return $this->make( $id ); }
		public function get_document_type( $kind, $fallback = 'post' ) { return self::KINDS[ $kind ] ?? false; }
		public function create( $kind, $post, $meta = array() ) {
			$id = wp_insert_post( array_map( 'wp_unslash', $post ) + array( 'post_type' => 'elementor_library', 'post_date' => '2026-06-01 00:00:00', 'post_date_gmt' => '0000-00-00 00:00:00', 'post_modified' => '2026-06-01 00:00:00', 'post_name' => '' ) );
			foreach ( $meta + array( '_elementor_edit_mode' => 'builder', '_elementor_template_type' => $kind ) as $k => $v ) update_post_meta( $id, $k, $v );
			return $this->make( $id );
		}
	}
	/** La base donde se busca quién usa una plantilla y quién tiene cambios sin publicar: devuelve los candidatos, como un LIKE ancho. */
	class Digi_TB_DB extends Fake_DB {
		public $postmeta = 'wp_postmeta';
		public function esc_like( $t ) { return addcslashes( (string) $t, '_%\\' ); }
		public function prepare( $query, ...$args ) { return false !== strpos( $query, 'wp_options' ) ? parent::prepare( $query, ...$args ) : vsprintf( str_replace( '%s', "'%s'", $query ), $args ); }
		public function get_results( $q ) {
			$out = array();
			if ( false !== strpos( $q, "'_menu_item_url'" ) ) {
				foreach ( $GLOBALS['meta'] as $id => $all ) if ( isset( $all['_menu_item_url'] ) ) $out[] = (object) array( 'post_id' => $id, 'meta_value' => $all['_menu_item_url'] );
			} elseif ( false !== strpos( $q, "'_elementor_data'" ) ) {
				foreach ( $GLOBALS['posts'] as $p ) {
					$auto = 'revision' === $p->post_type;
					if ( 'trash' === $p->post_status || ! isset( $GLOBALS['meta'][ $p->ID ]['_elementor_data'] ) || ( $auto && $p->post_modified_gmt <= $GLOBALS['posts'][ $p->post_parent ]->post_modified_gmt ) ) continue;
					$out[] = (object) array( 'ID' => $p->ID, 'post_type' => $p->post_type, 'post_parent' => $p->post_parent ?? 0, 'post_author' => $p->post_author ?? 0, 'meta_value' => $GLOBALS['meta'][ $p->ID ]['_elementor_data'] );
				}
			} else {
				foreach ( $GLOBALS['posts'] as $p ) if ( in_array( $p->post_type, array( 'post', 'page', 'wp_block' ), true ) && 'trash' !== $p->post_status ) $out[] = (object) array( 'ID' => $p->ID, 'post_content' => $p->post_content ?? '' );
			}
			return $out;
		}
		/** Los autoguardados más nuevos que su página: los de la persona (sus números) o los de las demás (sus autoras). */
		public function get_col( $q ) {
			if ( ! preg_match( '/a\.post_parent = (\d+).*a\.post_author (<>|=) (\d+)/', $q, $m ) ) return array();
			$out = array();
			foreach ( $GLOBALS['posts'] as $p ) if ( 'revision' === $p->post_type && (int) $p->post_parent === (int) $m[1] && $p->post_modified_gmt > $GLOBALS['posts'][ $p->post_parent ]->post_modified_gmt && ( '=' === $m[2] ) === ( (int) $p->post_author === (int) $m[3] ) ) $out[] = '=' === $m[2] ? $p->ID : $p->post_author;
			return $out;
		}
	}
	$rows = $GLOBALS['wpdb']->rows;
	$GLOBALS['wpdb']       = new Digi_TB_DB();
	$GLOBALS['wpdb']->rows = $rows;
	/** Como el duplicador de Elements: copia la entrada y sus datos por el saneado de WordPress. */
	class Digitalisimo_Elements_Duplicator {
		public static function duplicate( $post ) {
			$id = wp_insert_post( array( 'post_type' => $post->post_type, 'post_status' => 'draft', 'post_title' => $post->post_title . ' (copia)', 'post_content' => $post->post_content, 'post_author' => get_current_user_id(), 'post_parent' => 0, 'post_name' => '', 'post_date' => '2026-06-01 00:00:00', 'post_date_gmt' => '0000-00-00 00:00:00', 'post_modified' => '2026-06-01 00:00:00' ) );
			$skip = apply_filters( 'digitalisimo_elements_duplicator_skip_meta', array( '_elementor_css' ), $post );
			foreach ( $GLOBALS['meta'][ $post->ID ] as $k => $v ) if ( ! in_array( $k, $skip, true ) ) update_post_meta( $id, $k, wp_slash( isset( $GLOBALS['tb_copy'] ) ? call_user_func( $GLOBALS['tb_copy'], $k, $v ) : $v ) );
			return $id;
		}
	}
	if ( ! function_exists( 'map_deep' ) ) { function map_deep( $v, $f ) { return is_array( $v ) ? array_map( function ( $o ) use ( $f ) { return map_deep( $o, $f ); }, $v ) : $f( $v ); } }
	// Lo que el constructor registra para sus datos: a quien no tiene HTML libre se los limpia, también al escribirlos directo.
	function digi_tb_wash( $v ) { return current_user_can( 'unfiltered_html' ) ? $v : map_deep( $v, function ( $o ) { return is_string( $o ) ? ( false === strpos( $o, '<' ) ? str_replace( '>', '&gt;', wp_kses_post( $o ) ) : wp_kses_post( $o ) ) : $o; } ); }
	add_filter( 'sanitize_post_meta__elementor_page_settings', 'digi_tb_wash' );
	add_filter( 'sanitize_post_meta__elementor_data', function ( $v ) { return current_user_can( 'unfiltered_html' ) || ! is_string( $v ) ? $v : json_encode( digi_tb_wash( json_decode( $v, true ) ) ); } );
	\Elementor\Plugin::$instance->documents = new Digi_TB_Documents();
	$GLOBALS['tb_cleared'] = 0;
}
