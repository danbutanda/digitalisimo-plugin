<?php
/**
 * Widget global marcado `draft` dentro del bucle de colección V4 (resto del arreglo de 4.3.0.235).
 *
 * El bucle de colección (`modules/collection-loop/traits/has-loop-iteration.php`, `render_alternate_slots_for_item()`)
 * no pinta su plantilla de elemento tal cual: por cada vuelta toma `get_raw_data()` de la plantilla elegida, cambia los
 * ids de sus hijos (`Format_Element_Ids::format()`) y crea el elemento de nuevo con
 * `Elements_Manager::create_element_instance()`. Lo hace con el filtro del código corto apagado, así que
 * `Global_Widget::get_raw_data()` entraba a la rama del borrador (la que arma lo que recibe el editor): devolvía el tipo
 * de la plantilla (`heading`) sin `draft`, y cada vuelta creaba un widget normal, sin la clase
 * `elementor-global-<plantilla>` que usa el CSS del documento. Es el mismo defecto que 4.3.0.235 corrigió para el código
 * corto de la caché de elementos.
 *
 *   L1  en cada vuelta, la instancia con `draft` (la de PRO y la propia) sale con su envoltorio global
 *       (`elementor-global-<plantilla>` y `elementor-widget-<tipo>`) y pinta lo que guarda;
 *   L2  la instancia sin `draft` y el widget normal de la misma plantilla de elemento salen como siempre;
 *   L3  cada vuelta lleva ids distintos (los que da el bucle) y hay tantas vueltas como elementos;
 *   L4  lo que arma el bucle para una instancia con `draft` es la instancia tal cual: tipo global, plantilla y `draft`;
 *   L5  lo que recibe el editor (`get_raw_data( true )`) y lo que guarda el editor no cambian.
 *
 * Sin WordPress. Código real: el rasgo del bucle, su selector de alternos, la interfaz del proveedor de elementos,
 * `Format_Element_Ids` del núcleo (sólo se lee) y el widget global. Dobles: los elementos base, el contexto de pintado y
 * el proveedor. Uso: php-wasm-cli tests/elements-global-widget-draft-loop.php. php-wasm sale con 0 aunque haya un error
 * fatal: se juzga por la línea final.
 */
namespace {
	require_once __DIR__ . '/fixtures/php74.php'; // PHP 7.4: polyfills de WordPress y reflexión abierta.
	define( 'ABSPATH', __DIR__ . '/' );
	class WP_Query {}
}
namespace Elementor {
	// Como `Element_Base`: hijos creados de sus datos, `get_raw_data()` con los de los hijos y el pintado con envoltorio.
	class Element_Base {
		protected $raw;
		private $children = null;
		private $attributes = array();
		public function __construct( $data = array(), $args = null ) { $this->raw = $data; }
		public function get_data( $key = null ) { return null === $key ? $this->raw : ( $this->raw[ $key ] ?? null ); }
		public function get_id() { return $this->raw['id'] ?? ''; }
		public function get_settings( $key = null ) { $s = $this->raw['settings'] ?? array(); return null === $key ? $s : ( $s[ $key ] ?? null ); }
		public function is_type_instance() { return ! $this->raw; }
		public function get_children() {
			if ( null === $this->children ) {
				$this->children = array();
				foreach ( $this->raw['elements'] ?? array() as $data ) {
					$child = Plugin::$instance->elements_manager->create_element_instance( $data );
					if ( $child ) {
						$this->children[] = $child;
					}
				}
			}
			return $this->children;
		}
		public function get_raw_data( $with = false ) {
			$elements = array();
			foreach ( $this->get_children() as $child ) {
				$elements[] = $child->get_raw_data( $with );
			}
			return array( 'id' => $this->get_id(), 'elType' => $this->raw['elType'] ?? '', 'settings' => $this->raw['settings'] ?? array(), 'elements' => $elements, 'isInner' => false );
		}
		public function add_render_attribute( $element, $key = null, $value = null ) {
			foreach ( is_array( $key ) ? $key : array( $key => $value ) as $name => $values ) {
				$this->attributes[ $element ][ $name ] = array_merge( $this->attributes[ $element ][ $name ] ?? array(), (array) $values );
			}
			return $this;
		}
		public function set_render_attribute( $element, $key, $value ) { $this->attributes[ $element ][ $key ] = (array) $value; return $this; }
		protected function wrapper( $name ) { return implode( ' ', $this->attributes['_wrapper'][ $name ] ?? array() ); }
		public function print_element() {
			echo '<div class="e-item e-item-' . $this->get_id() . '">';
			foreach ( $this->get_children() as $child ) {
				$child->print_element();
			}
			echo '</div>';
		}
	}
	class Widget_Base extends Element_Base {
		// Como `Widget_Base::get_raw_data()`: sin hijos y con el tipo.
		public function get_raw_data( $with = false ) {
			return array( 'id' => $this->get_id(), 'elType' => 'widget', 'settings' => $this->raw['settings'] ?? array(), 'elements' => array(), 'widgetType' => $this->raw['widgetType'] ?? null );
		}
		// Como `Element_Base::add_render_attributes()` y `Widget_Base::add_render_attributes()`.
		protected function add_render_attributes() {
			$this->add_render_attribute( '_wrapper', 'class', array( 'elementor-element', 'elementor-element-' . $this->get_id(), 'elementor-widget', 'elementor-widget-' . $this->get_name() ) );
			$this->add_render_attribute( '_wrapper', 'data-widget_type', $this->get_name() . '.default' );
		}
		public function print_element() {
			ob_start();
			$this->render_content();
			$content = (string) ob_get_clean();
			if ( '' === $content ) {
				return;
			}
			$this->add_render_attributes();
			echo '<div class="' . $this->wrapper( 'class' ) . '" data-widget_type="' . $this->wrapper( 'data-widget_type' ) . '">' . $content . '</div>';
		}
		public function render_content() {}
	}
	class Plugin { public static $instance; }
}
namespace Elementor\Core\Base {
	class Document { const STATUS_DRAFT = 'draft'; const STATUS_AUTOSAVE = 'autosave'; const TYPE_META_KEY = '_elementor_template_type'; }
}
namespace Elementor\Modules\AtomicWidgets\Elements\Base {
	// El pintado de hijos de un contenedor atómico sin bucle (`Has_Element_Template::render_children_to_html()`).
	trait Has_Element_Template {
		protected function render_children_to_html(): string {
			$html = '';
			foreach ( $this->get_children() as $child ) {
				ob_start();
				$child->print_element();
				$html .= ob_get_clean();
			}
			return $html;
		}
	}
	class Render_Context {
		public static $data = array();
		public static function get( $key ) { return self::$data[ $key ] ?? array(); }
	}
}
namespace ElementorPro\Base {
	class Base_Widget extends \Elementor\Widget_Base {}
}
namespace ElementorPro {
	class Plugin { public static function elementor() { return \Elementor\Plugin::$instance; } }
}
namespace ElementorPro\Modules\CollectionLoop\Elements\Collection_Loop {
	class Collection_Loop { const TEMPLATE_CHILD_INDEX = 0; const LOOP_CONTEXT_KEY = 'collection-loop'; }
}
namespace ElementorPro\Modules\CollectionLoop\Elements\Collection_Loop_Item {
	// Las constantes del elemento del bucle que lee el selector de alternos (`collection-loop-item.php`).
	class Collection_Loop_Item extends \Elementor\Element_Base {
		const ALTERNATE_APPLY_ONCE_PROP      = 'alternate_apply_once';
		const ALTERNATE_REPEAT_EVERY_PROP    = 'alternate_repeat_every';
		const ALTERNATE_STATIC_POSITION_PROP = 'alternate_static_position';
		const REPEAT_EVERY_DISABLED          = 0;
		const REPEAT_EVERY_ALL_SLOTS         = 1;
		const MAX_ALTERNATES                 = 5;
		public function get_atomic_setting( $key ) { return $this->get_settings( $key ); }
	}
}
namespace {
	function esc_html__( $t ) { return $t; }
	class WP_Error { public function __construct( $c = '', $m = '' ) {} }
	function is_wp_error( $x ) { return $x instanceof WP_Error; }
	function apply_filters( $hook, $value ) { return $GLOBALS['dl']['filters'][ $hook ] ?? $value; }
	function wp_reset_postdata() {}
	function check_dl( $ok, $message ) { if ( ! $ok ) { $GLOBALS['dl_failures'][] = $message; echo 'FALLA: ' . $message . "\n"; } }
	$GLOBALS['dl_failures'] = array();
	$GLOBALS['dl']          = array( 'filters' => array(), 'posts' => array(), 'templates' => array(), 'types' => array(), 'created' => array(), 'saving' => false, 'ajax' => null );
	function get_post( $id ) { return $GLOBALS['dl']['posts'][ (int) $id ] ?? null; }
	function get_post_meta( $id, $key = '', $single = false ) {
		$v = '_elementor_template_type' === $key && isset( $GLOBALS['dl']['templates'][ (int) $id ] ) ? 'widget' : '';
		return $single ? $v : array( $v );
	}
	function current_user_can( $cap, ...$args ) { return false; }

	class Fake_Heading extends \Elementor\Widget_Base {
		public function get_name() { return 'heading'; }
		public function get_class_name() { return self::class; }
		public function get_default_args() { return array(); }
		public function render_content() { echo '[' . $this->get_settings( 'title' ) . ']'; }
	}
	$GLOBALS['dl']['types'] = array( 'heading' => 'Fake_Heading' );
	\Elementor\Plugin::$instance = (object) array(
		// Sin sesión del editor: el componente AJAX existe sólo cuando una prueba lo pone (L5).
		'common'            => new class() {
			public function get_component( $id ) {
				return new class() { public function get_current_action_data() { return $GLOBALS['dl']['ajax']; } };
			}
		},
		'editor'            => new class() { public function is_edit_mode() { return false; } },
		'templates_manager' => new class() {
			public function get_template_data( array $args ) {
				$content = $GLOBALS['dl']['templates'][ (int) $args['template_id'] ] ?? null;
				return null === $content ? array() : array( 'content' => $content );
			}
		},
		'widgets_manager'   => new class() {
			public function get_widget_types( $name = null ) {
				$class = $GLOBALS['dl']['types'][ $name ] ?? null;
				if ( null === $class ) {
					return null;
				}
				return new class( $class, $name ) {
					private $class;
					private $name;
					public function __construct( $class, $name ) { $this->class = $class; $this->name = $name; }
					public function get_class_name() { return $this->class; }
					public function get_default_args() { return array(); }
					public function get_name() { return $this->name; }
				};
			}
		},
		// Como `Elements_Manager::create_element_instance()`: un widget sale de su `widgetType`; lo demás, de su `elType`.
		'elements_manager'  => new class() {
			public function create_element_instance( array $data ) {
				if ( 'widget' === ( $data['elType'] ?? '' ) ) {
					$class = $GLOBALS['dl']['types'][ $data['widgetType'] ?? '' ] ?? null;
				} else {
					$class = 'e-collection-loop-item' === ( $data['elType'] ?? '' ) ? \ElementorPro\Modules\CollectionLoop\Elements\Collection_Loop_Item\Collection_Loop_Item::class : \Elementor\Element_Base::class;
				}
				if ( null === $class ) {
					return null;
				}
				$GLOBALS['dl']['created'][] = $data;
				return new $class( $data, array() );
			}
		},
		'experiments'       => new class() { public function is_feature_active( $f ) { return false; } },
		'documents'         => new class() {
			public function get_current() {
				return new class() { public function is_saving() { return $GLOBALS['dl']['saving']; } };
			}
		},
	);

	$elements = __DIR__ . '/../digitalisimo-elements/';
	require $elements . 'elementor/modules/atomic-widgets/utils/format-element-ids.php';
	require $elements . 'modules/collection-loop/query/item-providers/loop-item-provider.php';
	require $elements . 'modules/collection-loop/utils/alternate-selector.php';
	require $elements . 'modules/collection-loop/traits/has-loop-iteration.php';
	require $elements . 'modules/global-widget/widgets/global-widget.php';
	require $elements . 'modules/global-widget/widgets/digitalisimo-global.php';
	use ElementorPro\Modules\GlobalWidget\Widgets\Global_Widget;
	use ElementorPro\Modules\GlobalWidget\Widgets\Digitalisimo_Global;
	use Elementor\Modules\AtomicWidgets\Elements\Base\Render_Context;

	$GLOBALS['dl']['types']['global']              = Global_Widget::class;
	$GLOBALS['dl']['types']['digitalisimo-global'] = Digitalisimo_Global::class;
	$GLOBALS['dl']['templates'][4321]              = array( array( 'id' => 'tpl0001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'De la plantilla' ), 'elements' => array() ) );
	$GLOBALS['dl']['posts'][4321]                  = (object) array( 'ID' => 4321, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'elementor_library' );

	// El elemento que pinta el bucle: usa el rasgo real, como `Collection_Loop_Layout`.
	class Fake_Loop_Layout extends \Elementor\Element_Base {
		use \ElementorPro\Modules\CollectionLoop\Traits\Has_Loop_Iteration;
		protected function get_loop_context_key(): string { return 'collection-loop'; }
		public function loop_html(): string { return $this->render_children_to_html(); }
	}
	// Dos elementos de la colección (dos entradas).
	class Fake_Items implements \ElementorPro\Modules\CollectionLoop\Query\ItemProviders\Loop_Item_Provider {
		public function has_items(): bool { return true; }
		public function count(): int { return 2; }
		public function items(): array { return array(); }
		public function iterate( callable $on_iteration ): void {
			foreach ( array( '101', '102' ) as $id ) {
				if ( false === $on_iteration( $id ) ) {
					break;
				}
			}
		}
		public function query(): ?\WP_Query { return null; }
		public function max_num_pages(): int { return 1; }
	}

	$instance = static function ( string $type, string $id, array $extra = array() ) {
		return array_merge( array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'templateID' => 4321, 'settings' => array( 'title' => 'Copia del borrador' ), 'elements' => array() ), $extra );
	};
	$layout = static function ( string $type ) use ( $instance ) {
		return new Fake_Loop_Layout(
			array(
				'id'       => 'layout1',
				'elType'   => 'e-collection-loop-layout',
				'settings' => array(),
				'elements' => array(
					array(
						'id'       => 'item001',
						'elType'   => 'e-collection-loop-item',
						'settings' => array(),
						'elements' => array(
							$instance( $type, 'dra0001', array( 'draft' => true ) ),
							$instance( $type, 'pub0001' ),
							array( 'id' => 'nor0001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Titular normal' ), 'elements' => array() ),
						),
					),
				),
			),
			array()
		);
	};
	$global_wrappers = static function ( string $html, string $type ) {
		preg_match_all( '/<div class="elementor-element elementor-element-([a-z0-9]+) elementor-widget elementor-widget-' . preg_quote( $type, '/' ) . ' elementor-global-4321 elementor-widget-heading" data-widget_type="heading\.default">\[([^\]]*)\]<\/div>/', $html, $m, PREG_SET_ORDER );
		return $m;
	};

	foreach ( array( 'global', 'digitalisimo-global' ) as $type ) {
		Render_Context::$data       = array( 'collection-loop' => array( 'has_items' => true, 'item_provider' => new Fake_Items(), 'loop_id' => 'loop1', 'slot_budget' => 2 ) );
		$GLOBALS['dl']['created'] = array();
		$html                     = $layout( $type )->loop_html();

		$wrappers = $global_wrappers( $html, $type );
		$titles   = array_map( static function ( $m ) { return $m[2]; }, $wrappers );
		// L1 y L2. Por vuelta: la instancia con draft pinta su copia y la sin draft la plantilla, las dos con la clase global.
		check_dl( array( 'Copia del borrador', 'De la plantilla', 'Copia del borrador', 'De la plantilla' ) === $titles, "L1 $type: en cada vuelta del bucle, la instancia con draft conserva la clase elementor-global-<plantilla> (y la sin draft sigue igual): " . $html );
		check_dl( 2 === preg_match_all( '/<div class="elementor-element elementor-element-[a-z0-9]+ elementor-widget elementor-widget-heading" data-widget_type="heading\.default">\[Titular normal\]<\/div>/', $html ), "L2 $type: el widget normal de la plantilla de elemento sale como siempre." );
		check_dl( 0 === preg_match( '/elementor-widget-heading" data-widget_type="heading\.default">\[Copia del borrador\]/', str_replace( 'elementor-global-4321 elementor-widget-heading', '', $html ) ), "L1 $type: la instancia con draft nunca sale como un titular normal." );
		// L3. Dos vueltas, cada una con sus ids.
		$ids = array_map( static function ( $m ) { return $m[1]; }, $wrappers );
		check_dl( 2 === substr_count( $html, '<div class="e-item e-item-item001">' ) && 4 === count( array_unique( $ids ) ) && ! array_intersect( $ids, array( 'dra0001', 'pub0001' ) ), "L3 $type: dos vueltas, con los ids que da el bucle: " . implode( ',', $ids ) );
		// L4. Lo que el bucle arma para la instancia con draft es la instancia tal cual.
		$drafts = array_values( array_filter( $GLOBALS['dl']['created'], static function ( $data ) { return 'dra0001' === ( $data['origin_id'] ?? '' ); } ) );
		check_dl( 2 === count( $drafts ) && $type === $drafts[0]['widgetType'] && 4321 === $drafts[0]['templateID'] && true === ( $drafts[0]['draft'] ?? null ) && array( 'title' => 'Copia del borrador' ) === $drafts[0]['settings'], "L4 $type: cada vuelta crea la instancia con su tipo global, su plantilla y draft: " . json_encode( $drafts[0] ?? null ) );
		$clean = array_values( array_filter( $GLOBALS['dl']['created'], static function ( $data ) { return 'pub0001' === ( $data['origin_id'] ?? '' ); } ) );
		check_dl( 2 === count( $clean ) && $type === $clean[0]['widgetType'] && ! array_key_exists( 'draft', $clean[0] ), "L4 $type: la instancia sin draft se crea sin la marca: " . json_encode( $clean[0] ?? null ) );

		// Sin contexto de bucle (el editor arrastrando la plantilla de elemento): el pintado directo de siempre.
		Render_Context::$data = array();
		check_dl( 2 === count( $global_wrappers( $layout( $type )->loop_html(), $type ) ), "L2 $type: sin contexto de bucle, la plantilla de elemento se pinta una vez, directa." );

		// L5. Lo que recibe el editor y lo que guarda el editor de una instancia con draft no cambian.
		$class  = $GLOBALS['dl']['types'][ $type ];
		$editor = ( new $class( $instance( $type, 'dra0001', array( 'draft' => true ) ), array() ) )->get_raw_data( true );
		check_dl( 'heading' === $editor['widgetType'] && 4321 === $editor['templateID'] && ! array_key_exists( 'draft', $editor ), "L5 $type: el editor recibe el borrador como antes: " . json_encode( $editor ) );
		$GLOBALS['dl']['saving'] = true;
		$GLOBALS['dl']['ajax']   = array( 'action' => 'save_builder', 'data' => array( 'status' => 'publish' ) );
		$saved                   = ( new $class( $instance( $type, 'dra0001', array( 'draft' => true ) ), array() ) )->get_raw_data();
		check_dl( 'heading' === $saved['widgetType'] && 4321 === $saved['templateID'] && ! array_key_exists( 'draft', $saved ), "L5 $type: «Publicar» del editor guarda lo mismo que antes: " . json_encode( $saved ) );
		$GLOBALS['dl']['ajax'] = array( 'action' => 'save_builder', 'data' => array( 'status' => 'autosave' ) );
		$auto                  = ( new $class( $instance( $type, 'dra0001' ), array() ) )->get_raw_data();
		check_dl( $type === $auto['widgetType'] && true === ( $auto['draft'] ?? null ), "L5 $type: el autoguardado del editor marca draft como antes: " . json_encode( $auto ) );
		$GLOBALS['dl']['saving'] = false;
		$GLOBALS['dl']['ajax']   = null;
	}

	// El rasgo del bucle sigue armando cada vuelta con `get_raw_data()` (si cambia, esta prueba ya no cubre el camino).
	$trait = (string) file_get_contents( $elements . 'modules/collection-loop/traits/has-loop-iteration.php' );
	check_dl( str_contains( $trait, '$picked->get_raw_data()' ) && str_contains( $trait, 'create_element_instance( $iteration_data )' ), 'El bucle de colección arma cada vuelta con get_raw_data() y create_element_instance().' );

	if ( $GLOBALS['dl_failures'] ) {
		echo count( $GLOBALS['dl_failures'] ) . " fallas en el widget global dentro del bucle de colección.\n";
		exit( 1 );
	}
	echo "OK: widget global en el bucle de colección: la instancia con draft conserva su clase global en cada vuelta (los dos tipos), sin draft y el widget normal no cambian, y el editor recibe y guarda lo mismo.\n";
}
