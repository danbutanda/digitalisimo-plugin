<?php
/**
 * Widget global con la caché de elementos y una instancia marcada `draft` (bug de producción, 2026-12-17: en un pie
 * publicado, el vídeo de un widget global medía 1 500 px de alto y los demás widgets globales salían sin su estilo).
 *
 * El editor marca cada instancia global con `draft` al autoguardar o guardar un borrador. Si ese contenido llega al
 * documento publicado sin pasar por «Publicar» del editor (restaurar una revisión, `publish-document` del MCP, que
 * promueve el autoguardado), la marca se queda. Con la caché de elementos, el widget global se pinta como código corto
 * (`[elementor-element data="…"]`), y `get_raw_data()` escribía en él el tipo de la plantilla (`video`) sin `draft`: al
 * resolverlo, el núcleo creaba un widget normal, sin la clase `elementor-global-<plantilla>`. El CSS del documento sí
 * sale con ese selector (ahí la instancia sigue siendo el widget global), así que ninguna regla le aplicaba.
 *
 *   D1  con la caché de elementos, la instancia con `draft` (la de PRO y la propia) se pinta con su envoltorio global:
 *       `elementor-global-<plantilla>` y `elementor-widget-<tipo>`, la clase que usa su CSS, y pinta lo que guarda;
 *   D2  sin `draft` no cambia nada: envoltorio global y los ajustes de la plantilla;
 *   D3  sin la caché de elementos, igual que siempre (así salía bien);
 *   D4  lo que recibe el editor de una instancia con `draft` no cambia (el tipo de su plantilla, con su `templateID`);
 *   D5  al actualizar, una vez por sitio, se vacía lo pintado en caché de los documentos con instancias `draft` (el
 *       código corto viejo seguiría pintando el widget normal hasta caducar) y se purgan las cachés de página; nada más
 *       se toca (ni el CSS, ni los documentos sin `draft`, ni los que no tienen caché) y no se repite.
 *
 * Sin WordPress: el envoltorio, el código corto y su resolución imitan a `Element_Base::print_element()`,
 * `Widget_Base::add_render_attributes()`, `Document::print_elements()` y el código corto del módulo de caché del núcleo.
 * Uso: php-wasm-cli tests/elements-global-widget-draft-cache.php. php-wasm sale con 0 aunque haya un error fatal: se
 * juzga por la línea final.
 */
namespace {
	require_once __DIR__ . '/fixtures/php74.php'; // PHP 7.4: polyfills de WordPress y reflexión abierta.
}
namespace Elementor {
	class Element_Base {}
	class Widget_Base extends Element_Base {
		private $raw;
		private $attributes = array();
		public function __construct( $data = array(), $args = null ) { $this->raw = $data; }
		public function get_data( $key = null ) { return null === $key ? $this->raw : ( $this->raw[ $key ] ?? null ); }
		public function get_id() { return $this->raw['id'] ?? ''; }
		public function get_settings( $key = null ) { $s = $this->raw['settings'] ?? array(); return null === $key ? $s : ( $s[ $key ] ?? null ); }
		public function is_type_instance() { return ! $this->raw; }
		// Como `Element_Base::get_raw_data()` y `Widget_Base::get_raw_data()`: id, elType, settings, elements y el tipo.
		public function get_raw_data( $with = false ) {
			return array( 'id' => $this->raw['id'] ?? '', 'elType' => 'widget', 'settings' => $this->raw['settings'] ?? array(), 'elements' => array(), 'widgetType' => $this->raw['widgetType'] ?? null );
		}
		public function add_render_attribute( $element, $key = null, $value = null ) {
			foreach ( is_array( $key ) ? $key : array( $key => $value ) as $name => $values ) {
				$this->attributes[ $element ][ $name ] = array_merge( $this->attributes[ $element ][ $name ] ?? array(), (array) $values );
			}
			return $this;
		}
		public function set_render_attribute( $element, $key, $value ) { $this->attributes[ $element ][ $key ] = (array) $value; return $this; }
		// Como `Element_Base::add_render_attributes()` y `Widget_Base::add_render_attributes()`.
		protected function add_render_attributes() {
			$this->add_render_attribute( '_wrapper', 'class', array( 'elementor-element', 'elementor-element-' . $this->get_id(), 'elementor-widget', 'elementor-widget-' . $this->get_name() ) );
			$this->add_render_attribute( '_wrapper', 'data-widget_type', $this->get_name() . '.default' );
		}
		// Como `Element_Base::should_render_shortcode()`: un widget es dinámico mientras no diga lo contrario.
		protected function should_render_shortcode() { return (bool) apply_filters( 'elementor/element/should_render_shortcode', false ); }
		// Como `Element_Base::print_element()`: el código corto con lo que da `get_raw_data()`, o el envoltorio y el contenido.
		public function print_element() {
			if ( $this->should_render_shortcode() ) {
				echo '[elementor-element k="k" data="' . base64_encode( json_encode( $this->get_raw_data() ) ) . '"]';
				return;
			}
			ob_start();
			$this->render_content();
			$content = (string) ob_get_clean();
			if ( '' === $content ) {
				return;
			}
			$this->add_render_attributes();
			echo '<div class="' . implode( ' ', $this->attributes['_wrapper']['class'] ) . '" data-widget_type="' . implode( ' ', $this->attributes['_wrapper']['data-widget_type'] ) . '">' . $content . '</div>';
		}
		public function render_content() {}
	}
	class Plugin { public static $instance; }
}
namespace Elementor\Core\Base {
	class Document { const STATUS_DRAFT = 'draft'; const STATUS_AUTOSAVE = 'autosave'; const TYPE_META_KEY = '_elementor_template_type'; }
}
namespace ElementorPro\Base {
	class Base_Widget extends \Elementor\Widget_Base {}
	class Module_Base { public function get_component( $id ) { return null; } }
}
namespace ElementorPro {
	class Plugin { public static function elementor() { return \Elementor\Plugin::$instance; } }
}
namespace Digitalisimo\Elements\Marca {
	// La purga de cachés de página que ya usa el paquete (`modules/digitalisimo-marca/class-package.php`).
	class Package { public static function purge_caches(): void { ++$GLOBALS['dc']['purged']; } }
}
namespace {
	define( 'ABSPATH', __DIR__ . '/' );
	function esc_html__( $t ) { return $t; }
	class WP_Error { public function __construct( $c = '', $m = '' ) {} }
	function is_wp_error( $x ) { return $x instanceof WP_Error; }
	function apply_filters( $hook, $value ) { return $GLOBALS['dc']['filters'][ $hook ] ?? $value; }
	function check_dc( $ok, $message ) { if ( ! $ok ) { $GLOBALS['dc_failures'][] = $message; echo 'FALLA: ' . $message . "\n"; } }
	$GLOBALS['dc_failures'] = array();
	$GLOBALS['dc']          = array( 'filters' => array(), 'posts' => array(), 'templates' => array(), 'meta' => array(), 'options' => array(), 'purged' => 0, 'queries' => array(), 'writes' => 0 );
	function get_post( $id ) { return $GLOBALS['dc']['posts'][ (int) $id ] ?? null; }
	function get_post_meta( $id, $key = '', $single = false ) {
		$v = $GLOBALS['dc']['meta'][ (int) $id ][ $key ] ?? ( '_elementor_template_type' === $key && isset( $GLOBALS['dc']['templates'][ (int) $id ] ) ? 'widget' : '' );
		return $single ? $v : array( $v );
	}
	function delete_post_meta( $id, $key ) { unset( $GLOBALS['dc']['meta'][ (int) $id ][ $key ] ); ++$GLOBALS['dc']['writes']; return true; }
	function get_option( $name, $default = false ) { return $GLOBALS['dc']['options'][ $name ] ?? $default; }
	function update_option( $name, $value, $autoload = null ) { $GLOBALS['dc']['options'][ $name ] = $value; $GLOBALS['dc']['autoload'][ $name ] = $autoload; return true; }
	function current_user_can( $cap, ...$args ) { return false; }
	// `$wpdb` mínimo: la unión de `_elementor_element_cache` con `_elementor_data` y sus dos `LIKE`.
	$GLOBALS['wpdb'] = new class() {
		public $postmeta = 'wp_postmeta';
		public function esc_like( $t ) { return addcslashes( $t, '_%\\' ); }
		public function prepare( $sql, ...$args ) { return array( $sql, $args ); }
		public function get_col( $query ) {
			list( $sql, $args )          = $query;
			$GLOBALS['dc']['queries'][] = $sql;
			list( $data_key, $cache_key, $like_a, $like_b ) = $args;
			$found = array();
			foreach ( $GLOBALS['dc']['meta'] as $post_id => $meta ) {
				if ( ! isset( $meta[ $cache_key ], $meta[ $data_key ] ) ) {
					continue;
				}
				$hit = true;
				foreach ( array( $like_a, $like_b ) as $like ) {
					$hit = $hit && false !== strpos( (string) $meta[ $data_key ], stripcslashes( trim( $like, '%' ) ) );
				}
				if ( $hit ) {
					$found[] = (string) $post_id;
				}
			}
			return $found;
		}
	};

	class Fake_Heading extends \Elementor\Widget_Base {
		public function get_name() { return 'heading'; }
		public function get_class_name() { return self::class; }
		public function get_default_args() { return array(); }
		public function render_content() { echo '[' . $this->get_id() . ':' . $this->get_settings( 'title' ) . ']'; }
	}
	// Los tipos registrados (`Widgets_Manager::get_widget_types()`); los globales se añaden al cargar sus clases.
	$GLOBALS['dc']['types'] = array( 'heading' => 'Fake_Heading' );
	\Elementor\Plugin::$instance = (object) array(
		'common'            => null, // Visitante anónimo: sin el componente AJAX del editor.
		'editor'            => new class() { public function is_edit_mode() { return false; } },
		'templates_manager' => new class() {
			public function get_template_data( array $args ) {
				$content = $GLOBALS['dc']['templates'][ (int) $args['template_id'] ] ?? null;
				return null === $content ? array() : array( 'content' => $content );
			}
		},
		'widgets_manager'   => new class() {
			public function get_widget_types( $name = null ) {
				$class = $GLOBALS['dc']['types'][ $name ] ?? null;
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
		'experiments'       => new class() { public function is_feature_active( $f ) { return false; } },
		'documents'         => new class() { public function get_current() { return null; } },
	);

	$dir = __DIR__ . '/../digitalisimo-elements/modules/global-widget/';
	require $dir . 'widgets/global-widget.php';
	require $dir . 'widgets/digitalisimo-global.php';
	require $dir . 'module.php';
	use ElementorPro\Modules\GlobalWidget\Widgets\Global_Widget;
	use ElementorPro\Modules\GlobalWidget\Widgets\Digitalisimo_Global;
	use ElementorPro\Modules\GlobalWidget\Module;

	$GLOBALS['dc']['types']['global']              = Global_Widget::class;
	$GLOBALS['dc']['types']['digitalisimo-global'] = Digitalisimo_Global::class;
	$GLOBALS['dc']['templates'][4321]              = array( array( 'id' => 'tpl0001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'De la plantilla' ), 'elements' => array() ) );
	$GLOBALS['dc']['posts'][4321]                  = (object) array( 'ID' => 4321, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'elementor_library' );

	// Como `Elements_Manager::create_element_instance()`: la clase sale del `widgetType` de los datos.
	$create = static function ( array $data ) {
		$class = $GLOBALS['dc']['types'][ $data['widgetType'] ?? '' ] ?? null;
		return null === $class ? null : new $class( $data, array() );
	};
	// Como el código corto `elementor-element` del módulo de caché del núcleo: crea el elemento de los datos y lo pinta.
	$resolve = static function ( string $content ) use ( $create ) {
		return preg_replace_callback(
			'/\[elementor-element k="k" data="([^"]+)"\]/',
			static function ( $m ) use ( $create ) {
				$element = $create( (array) json_decode( base64_decode( $m[1] ), true ) );
				ob_start();
				if ( $element ) {
					$element->print_element();
				}
				return (string) ob_get_clean();
			},
			$content
		);
	};
	// Como `Document::print_elements()`: con la caché de elementos, primero el contenido con códigos cortos (lo que se
	// guarda en `_elementor_element_cache`) y después su resolución; sin ella, el pintado directo.
	$print = static function ( array $elements, bool $cache, ?string &$stored = null ) use ( $create, $resolve ) {
		if ( $cache ) {
			$GLOBALS['dc']['filters']['elementor/element/should_render_shortcode'] = true;
		}
		ob_start();
		foreach ( $elements as $data ) {
			$element = $create( $data );
			if ( $element ) {
				$element->print_element();
			}
		}
		$stored = (string) ob_get_clean();
		unset( $GLOBALS['dc']['filters']['elementor/element/should_render_shortcode'] );
		return $resolve( $stored );
	};
	$instance = static function ( string $type, string $id, array $extra = array() ) {
		return array_merge( array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'templateID' => 4321, 'settings' => array( 'title' => 'Copia del borrador' ), 'elements' => array() ), $extra );
	};
	$wrapper = static function ( string $id, string $type, string $title ) {
		return '<div class="elementor-element elementor-element-' . $id . ' elementor-widget elementor-widget-' . $type . ' elementor-global-4321 elementor-widget-heading" data-widget_type="heading.default">[' . $id . ':' . $title . ']</div>';
	};

	foreach ( array( 'global', 'digitalisimo-global' ) as $type ) {
		// D1. Con la caché de elementos y `draft`: el envoltorio global, con lo que guarda la instancia.
		$stored = '';
		$html   = $print( array( $instance( $type, 'dra0001', array( 'draft' => true ) ) ), true, $stored );
		check_dc( $wrapper( 'dra0001', $type, 'Copia del borrador' ) === $html, "D1 $type: con la caché de elementos, la instancia con draft conserva la clase elementor-global-<plantilla>: " . $html );
		check_dc( 1 === preg_match( '/data="([^"]+)"/', $stored, $m ), "D1 $type: con la caché de elementos va como código corto: " . $stored );
		$short = (array) json_decode( base64_decode( $m[1] ?? '' ), true );
		check_dc( $type === ( $short['widgetType'] ?? null ) && 4321 === ( $short['templateID'] ?? null ) && true === ( $short['draft'] ?? null ), "D1 $type: el código corto lleva el tipo global, la plantilla y draft: " . json_encode( $short ) );
		// La segunda visita resuelve el mismo contenido guardado.
		check_dc( $wrapper( 'dra0001', $type, 'Copia del borrador' ) === $resolve( $stored ), "D1 $type: la visita siguiente (desde la caché) pinta lo mismo." );

		// D2. Sin `draft`: envoltorio global y los ajustes de la plantilla, como siempre.
		$stored = '';
		$html   = $print( array( $instance( $type, 'pub0001' ) ), true, $stored );
		check_dc( $wrapper( 'pub0001', $type, 'De la plantilla' ) === $html, "D2 $type: sin draft, con la caché de elementos, sigue igual: " . $html );
		preg_match( '/data="([^"]+)"/', $stored, $m );
		$short = (array) json_decode( base64_decode( $m[1] ?? '' ), true );
		check_dc( $type === ( $short['widgetType'] ?? null ) && ! array_key_exists( 'draft', $short ), "D2 $type: su código corto no lleva draft: " . json_encode( $short ) );

		// D3. Sin la caché de elementos: lo mismo en los dos casos.
		check_dc( $wrapper( 'dra0001', $type, 'Copia del borrador' ) === $print( array( $instance( $type, 'dra0001', array( 'draft' => true ) ) ), false ), "D3 $type: sin la caché de elementos, con draft, igual que siempre." );
		check_dc( $wrapper( 'pub0001', $type, 'De la plantilla' ) === $print( array( $instance( $type, 'pub0001' ) ), false ), "D3 $type: sin la caché de elementos, sin draft, igual que siempre." );

		// D4. El editor recibe la instancia con draft como antes: el tipo de su plantilla, con su templateID.
		$class  = $GLOBALS['dc']['types'][ $type ];
		$editor = ( new $class( $instance( $type, 'dra0001', array( 'draft' => true ) ), array() ) )->get_raw_data( true );
		check_dc( 'heading' === $editor['widgetType'] && 4321 === $editor['templateID'] && 'Copia del borrador' === $editor['settings']['title'] && ! array_key_exists( 'draft', $editor ), "D4 $type: el editor recibe el borrador como antes: " . json_encode( $editor ) );
	}

	// D5. Al actualizar: una vez por sitio, fuera lo pintado en caché de los documentos con instancias draft.
	$mod    = ( new ReflectionClass( Module::class ) )->newInstanceWithoutConstructor();
	$flag   = '[{"id":"c1","elType":"container","elements":[{"id":"dra0001","elType":"widget","widgetType":"global","templateID":4321,"settings":[],"draft":true}]}]';
	$clean  = '[{"id":"c2","elType":"container","elements":[{"id":"pub0001","elType":"widget","widgetType":"digitalisimo-global","templateID":4321,"settings":[]}]}]';
	$plain  = '[{"id":"c3","elType":"widget","widgetType":"heading","settings":{"title":"draft"}}]';
	$nodata = '[{"id":"c4","elType":"widget","widgetType":"heading","settings":{"note":"\"draft\":true"}}]';
	$GLOBALS['dc']['meta'] = array(
		9001 => array( '_elementor_data' => $flag, '_elementor_element_cache' => 'viejo', '_elementor_css' => 'css' ),   // el pie con draft
		70   => array( '_elementor_data' => $clean, '_elementor_element_cache' => 'bien', '_elementor_css' => 'css' ),   // globales sin draft
		71   => array( '_elementor_data' => $plain, '_elementor_element_cache' => 'bien' ),                              // sin globales
		72   => array( '_elementor_data' => $flag ),                                                                      // con draft, sin caché (una revisión)
		73   => array( '_elementor_data' => $nodata, '_elementor_element_cache' => 'bien' ),                             // «draft» sin instancia global
	);
	$mod->forget_stale_draft_cache();
	$meta = $GLOBALS['dc']['meta'];
	check_dc( ! isset( $meta[9001]['_elementor_element_cache'] ), 'D5: se vacía lo pintado en caché del documento con instancias draft.' );
	check_dc( 'css' === ( $meta[9001]['_elementor_css'] ?? null ), 'D5: su CSS no se toca (ya sale con el selector global).' );
	check_dc( 'bien' === ( $meta[70]['_elementor_element_cache'] ?? null ) && 'bien' === ( $meta[71]['_elementor_element_cache'] ?? null ) && 'bien' === ( $meta[73]['_elementor_element_cache'] ?? null ), 'D5: los documentos sin instancias draft conservan su caché.' );
	check_dc( 1 === $GLOBALS['dc']['writes'], 'D5: sólo se escribe en el documento afectado: ' . $GLOBALS['dc']['writes'] );
	check_dc( 1 === $GLOBALS['dc']['purged'], 'D5: se purgan las cachés de página (guardan el HTML sin la clase).' );
	check_dc( Module::DRAFT_CACHE_FIX === ( $GLOBALS['dc']['options'][ Module::DRAFT_CACHE_OPTION ] ?? null ) && true === ( $GLOBALS['dc']['autoload'][ Module::DRAFT_CACHE_OPTION ] ?? null ), 'D5: queda anotado en una opción con carga automática.' );
	check_dc( 1 === count( $GLOBALS['dc']['queries'] ) && false === strpos( $GLOBALS['dc']['queries'][0], 'wp_posts' ), 'D5: una sola consulta, sobre los documentos con caché.' );
	// No se repite: ni consulta ni purga, aunque vuelva a haber una caché.
	$GLOBALS['dc']['meta'][9001]['_elementor_element_cache'] = 'nuevo';
	$mod->forget_stale_draft_cache();
	check_dc( 1 === count( $GLOBALS['dc']['queries'] ) && 1 === $GLOBALS['dc']['purged'] && 'nuevo' === $GLOBALS['dc']['meta'][9001]['_elementor_element_cache'], 'D5: la pasada no se repite en las visitas siguientes.' );
	// Un sitio sin el problema: una consulta, ninguna escritura y ninguna purga.
	$GLOBALS['dc']['options'] = array();
	$GLOBALS['dc']['meta']    = array( 70 => array( '_elementor_data' => $clean, '_elementor_element_cache' => 'bien' ) );
	$GLOBALS['dc']['writes']  = 0;
	$mod->forget_stale_draft_cache();
	check_dc( 0 === $GLOBALS['dc']['writes'] && 1 === $GLOBALS['dc']['purged'] && 'bien' === $GLOBALS['dc']['meta'][70]['_elementor_element_cache'] && Module::DRAFT_CACHE_FIX === $GLOBALS['dc']['options'][ Module::DRAFT_CACHE_OPTION ], 'D5: en un sitio sin instancias draft no se vacía ni se purga nada.' );
	// El módulo lo engancha.
	$source = (string) file_get_contents( $dir . 'module.php' );
	check_dc( str_contains( $source, "add_action( 'init', [ \$this, 'forget_stale_draft_cache' ] );" ), 'D5: el módulo engancha la pasada en init.' );

	if ( $GLOBALS['dc_failures'] ) {
		echo count( $GLOBALS['dc_failures'] ) . " fallas en el widget global con la caché de elementos.\n";
		exit( 1 );
	}
	echo "OK: widget global con la caché de elementos: la instancia con draft conserva su clase global (los dos tipos), sin draft y sin caché no cambia, el editor recibe lo mismo y la caché vieja se vacía una vez por sitio.\n";
}
