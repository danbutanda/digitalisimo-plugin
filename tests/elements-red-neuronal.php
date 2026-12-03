<?php
/**
 * Red neuronal de DIGITALÍSIMO Elements (widget clásico `digitalisimo-red-neuronal`, atómico `e-digitalisimo-red-neuronal`
 * para el editor v4 y el MCP, y «Partículas en el fondo» de secciones y contenedores, con el mismo motor). Sin WordPress:
 *   R1  registro: el widget y su hoja en el registro, el script con defer en el pie y sin dependencias, sólo registrado
 *       (nunca encolado en todas las páginas), el puente del editor sólo para la vista previa;
 *   R2  widget clásico: controles y valores por defecto (fondo, red, 360/160 puntos, figuras AI → CODE → MARKETING →
 *       CLOUD, zona automática, colores globales del kit), dependencias, atributos acotados y marcado decorativo;
 *   R3  widget atómico: props y valores por defecto, descripción para el MCP, plantilla Twig (con el Twig del núcleo) con
 *       los mismos atributos que la clásica, colores validados, registro sólo con elementos atómicos activos;
 *   R4  partículas en el fondo: controles en contenedores y secciones, atributos y firma, y el script sólo se encola
 *       cuando un elemento lo tiene encendido;
 *   R5  accesibilidad y rendimiento en el motor: reduced-motion, aria-hidden, pausa con IntersectionObserver y con la
 *       pestaña oculta, devicePixelRatio con tope 2, cuadrícula para las sinapsis, sin recursos externos ni JSON libre;
 *   R6  sin rastro de terceros en los archivos nuevos.
 */
namespace Elementor {
	class Widget_Base {
		public $controls = array();
		public $sections = array();
		private $section = '';
		public $settings = array();
		public function start_controls_section( $id, $args = array() ) { $this->section = $id; $this->sections[ $id ] = $args; }
		public function end_controls_section() { $this->section = ''; }
		public function add_control( $id, $args ) { $args['_section'] = $this->section; $this->controls[ $id ] = $args; }
		public function add_responsive_control( $id, $args ) { $args['_responsive'] = true; $this->add_control( $id, $args ); }
		public function get_settings_for_display( $key = null ) { return null === $key ? $this->settings : ( $this->settings[ $key ] ?? null ); }
		public function run_controls() { $this->register_controls(); }
		protected function register_controls() {}
	}
	class Controls_Manager {
		const TAB_STYLE = 'style';
		const SELECT = 'select';
		const SLIDER = 'slider';
		const NUMBER = 'number';
		const SWITCHER = 'switcher';
		const COLOR = 'color';
	}
	class Plugin {
		public static $instance;
	}
}

namespace Elementor\Modules\AtomicWidgets\Elements\Base {
	abstract class Atomic_Widget_Base {
		public function get_style_depends() { return array( 'base-style' ); }
		public function get_script_depends() { return array( 'base-script' ); }
	}
	trait Has_Template {}
}

namespace Elementor\Modules\AtomicWidgets\PropTypes\Primitives {
	class Rn_Prop {
		public $meta = array();
		public static function make() { return new static(); }
		public function __call( $name, $args ) { $this->meta[ $name ] = $args[0] ?? null; return $this; }
	}
	class String_Prop_Type extends Rn_Prop {}
	class Number_Prop_Type extends Rn_Prop {}
	class Boolean_Prop_Type extends Rn_Prop {}
}

namespace Elementor\Modules\AtomicWidgets\PropTypes {
	class Classes_Prop_Type extends Primitives\Rn_Prop {}
	class Attributes_Prop_Type extends Primitives\Rn_Prop {}
}

namespace Elementor\Modules\AtomicWidgets\Controls {
	class Section {
		public $meta = array();
		public static function make() { return new static(); }
		public function __call( $name, $args ) { $this->meta[ $name ] = $args[0] ?? null; return $this; }
	}
}

namespace Elementor\Modules\AtomicWidgets\Controls\Types {
	class Rn_Control {
		public $bind;
		public $meta = array();
		public static function bind_to( $prop ) { $c = new static(); $c->bind = $prop; return $c; }
		public function __call( $name, $args ) { $this->meta[ $name ] = $args[0] ?? null; return $this; }
	}
	class Number_Control extends Rn_Control {}
	class Select_Control extends Rn_Control {}
	class Switch_Control extends Rn_Control {}
	class Text_Control extends Rn_Control {}
}

namespace {
	require_once __DIR__ . '/fixtures/php74.php'; // PHP 7.4: str_contains y compañía.
	define( 'ABSPATH', __DIR__ . '/' );
	define( 'DIGITALISIMO_ELEMENTS_FILE', dirname( __DIR__ ) . '/digitalisimo-elements/pro-elements.php' );
	define( 'DIGITALISIMO_ELEMENTS_VERSION', 'test' );
	set_error_handler(
		static function ( $severity, $message, $file, $line ) {
			throw new ErrorException( $message . ' en ' . basename( $file ) . ':' . $line, 0, $severity, $file, $line );
		}
	);
	$GLOBALS['rn_fail']  = array();
	$GLOBALS['rn_count'] = 0;
	function rn_check( $ok, string $message ) {
		++$GLOBALS['rn_count'];
		if ( ! $ok ) {
			$GLOBALS['rn_fail'][] = $message;
		}
	}
	$GLOBALS['rn_hooks']    = array();
	$GLOBALS['rn_scripts']  = array();
	$GLOBALS['rn_styles']   = array();
	$GLOBALS['rn_enqueued'] = array();
	function add_filter( $hook, $cb, $priority = 10, $args = 1 ) { $GLOBALS['rn_hooks'][ $hook ][] = $cb; }
	function add_action( $hook, $cb, $priority = 10, $args = 1 ) { $GLOBALS['rn_hooks'][ $hook ][] = $cb; }
	function plugins_url( $path, $file ) { return 'https://example.test/wp-content/plugins/digitalisimo-elements/' . $path; }
	function wp_style_is( $handle, $state = 'enqueued' ) { return 'registered' === $state ? isset( $GLOBALS['rn_styles'][ $handle ] ) : in_array( 'style:' . $handle, $GLOBALS['rn_enqueued'], true ); }
	function wp_script_is( $handle, $state = 'enqueued' ) { return 'registered' === $state ? isset( $GLOBALS['rn_scripts'][ $handle ] ) : in_array( 'script:' . $handle, $GLOBALS['rn_enqueued'], true ); }
	function wp_register_style( $handle, $url, $deps = array(), $ver = false ) { $GLOBALS['rn_styles'][ $handle ] = compact( 'url', 'deps' ); }
	function wp_register_script( $handle, $url, $deps = array(), $ver = false, $args = array() ) { $GLOBALS['rn_scripts'][ $handle ] = compact( 'url', 'deps', 'args' ); }
	function wp_enqueue_script( $handle ) { $GLOBALS['rn_enqueued'][] = 'script:' . $handle; }
	function wp_enqueue_style( $handle ) { $GLOBALS['rn_enqueued'][] = 'style:' . $handle; }
	function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }

	$root  = dirname( __DIR__ ) . '/digitalisimo-elements';
	$files = array(
		'widget'  => $root . '/modules/digitalisimo-widgets/class-red-neuronal.php',
		'atomic'  => $root . '/modules/digitalisimo-widgets/atomic/class-atomic-red-neuronal.php',
		'twig'    => $root . '/modules/digitalisimo-widgets/atomic/atomic-red-neuronal.html.twig',
		'fondo'   => $root . '/modules/digitalisimo-widgets/class-particles-background.php',
		'js'      => $root . '/assets/js/red-neuronal.js',
		'editor'  => $root . '/assets/js/red-neuronal-editor.js',
		'css'     => $root . '/assets/css/red-neuronal.css',
	);
	$missing = array_keys( array_filter( $files, static function ( $f ) { return ! is_file( $f ); } ) );
	rn_check( ! $missing, 'R0 existen el widget, el atómico, su plantilla, el fondo de partículas, el motor, el puente del editor y la hoja: faltan ' . implode( ', ', $missing ) );
	if ( $missing ) {
		echo 'FALLA: faltan archivos de la Red neuronal: ' . implode( ', ', $missing ) . "\n";
		exit( 1 );
	}

	// ------------------------------------------------------------------------------------------------- R1 registro.
	require_once $root . '/modules/digitalisimo-widgets/class-registry.php';
	$registry = new ReflectionClass( '\\Digitalisimo\\Elements\\Widget_Registry' );
	$widgets  = $registry->getConstant( 'WIDGETS' );
	rn_check( isset( $widgets['digitalisimo-red-neuronal'] ) && 'class-red-neuronal.php' === $widgets['digitalisimo-red-neuronal']['file'] && 'assets/css/red-neuronal.css' === $widgets['digitalisimo-red-neuronal']['css'], 'R1 el widget y su hoja están en el registro' );
	\Digitalisimo\Elements\Widget_Registry::scripts();
	\Digitalisimo\Elements\Widget_Registry::styles();
	$js = $GLOBALS['rn_scripts']['digitalisimo-red-neuronal'] ?? null;
	rn_check( $js && str_ends_with( $js['url'], 'assets/js/red-neuronal.js' ) && array() === $js['deps'] && array( 'in_footer' => true, 'strategy' => 'defer' ) === $js['args'], 'R1 el motor: en el pie, con defer y sin dependencias (ni jQuery) · ' . json_encode( $js ) );
	$ed = $GLOBALS['rn_scripts']['digitalisimo-red-neuronal-editor'] ?? null;
	rn_check( $ed && array( 'digitalisimo-red-neuronal' ) === $ed['deps'], 'R1 el puente del editor depende del motor' );
	rn_check( isset( $GLOBALS['rn_styles']['digitalisimo-red-neuronal'] ) && array() === $GLOBALS['rn_enqueued'], 'R1 hoja registrada y nada encolado al registrar (sólo lo pide la página que lo usa)' );
	$registry_src = file_get_contents( $root . '/modules/digitalisimo-widgets/class-registry.php' );
	rn_check( str_contains( $registry_src, "'class-particles-background.php' => Particles_Background_Extension::class" ), 'R1 el registro carga «Partículas en el fondo»' );
	foreach ( array( 'css' => $files['css'], 'js' => $files['js'] ) as $k => $f ) {
		rn_check( filesize( $f ) < ( 'css' === $k ? 1500 : 36864 ), 'R1 peso acotado de ' . basename( $f ) . ': ' . filesize( $f ) . ' bytes' );
	}

	// ------------------------------------------------------------------------------------------------- R2 clásico.
	require_once $files['widget'];
	$w = new \Digitalisimo\Elements\Red_Neuronal_Widget();
	$w->run_controls();
	$c = $w->controls;
	rn_check( 'digitalisimo-red-neuronal' === $w->get_name() && 'Red neuronal' === $w->get_title() && array( 'digitalisimo' ) === $w->get_categories(), 'R2 nombre, título y categoría' );
	rn_check( array( 'digitalisimo-red-neuronal' ) === $w->get_script_depends() && array( 'digitalisimo-red-neuronal' ) === $w->get_style_depends(), 'R2 script y hoja como dependencias del widget (sólo donde se usa)' );
	$defaults = array(
		'modo' => 'fondo', 'estilo' => 'red', 'puntos' => 360, 'puntos_movil' => 160, 'particulas_puntos' => 90, 'particulas_puntos_movil' => 40,
		'lineas' => 'yes', 'distancia' => 70, 'particulas_distancia' => 120, 'senales' => 'yes', 'cursor' => 'yes', 'figuras' => 'yes',
		'figura_1' => 'ai', 'figura_2' => 'code', 'figura_3' => 'marketing', 'figura_4' => 'cloud', 'zona' => 'auto',
		'zona_arriba' => 15, 'zona_derecha' => 25, 'zona_abajo' => 15, 'zona_izquierda' => 25,
	);
	foreach ( $defaults as $id => $value ) {
		rn_check( isset( $c[ $id ] ) && $value === ( $c[ $id ]['default'] ?? null ), 'R2 control ' . $id . ' con valor por defecto ' . json_encode( $value ) . ': ' . json_encode( $c[ $id ]['default'] ?? null ) );
	}
	rn_check( 'digi-red-modo-' === ( $c['modo']['prefix_class'] ?? '' ) && isset( $c['modo']['options']['fondo'], $c['modo']['options']['bloque'] ), 'R2 modo fondo o bloque, con clase en el contenedor del widget' );
	rn_check( ! empty( $c['alto']['_responsive'] ) && 400 === $c['alto']['default']['size'] && 300 === $c['alto']['mobile_default']['size'] && array( 'modo' => 'bloque' ) === $c['alto']['condition'], 'R2 alto responsivo sólo para el bloque (400 px; 300 px en el celular)' );
	foreach ( array( 'velocidad' => 1, 'opacidad' => 1, 'tamano' => 0 ) as $id => $size ) {
		rn_check( isset( $c[ $id ] ) && $size === $c[ $id ]['default']['size'], 'R2 deslizador ' . $id );
	}
	foreach ( array( 'color_puntos' => 'primary', 'color_puntos_2' => 'secondary', 'color_acento' => 'accent', 'color_lineas' => 'secondary' ) as $id => $global ) {
		rn_check( isset( $c[ $id ] ) && 'color' === $c[ $id ]['type'] && 'globals/colors?id=' . $global === ( $c[ $id ]['global']['default'] ?? '' ) && 'style' === $w->sections[ $c[ $id ]['_section'] ]['tab'], 'R2 ' . $id . ' con el color global ' . $global . ' del kit por defecto' );
	}
	rn_check( isset( $c['color_figuras'] ) && ! isset( $c['color_figuras']['global'] ), 'R2 color de las figuras: vacío = los colores de los puntos' );
	$attrs = \Digitalisimo\Elements\Red_Neuronal_Widget::attributes( array() );
	rn_check( array( 'data-modo' => 'fondo', 'data-estilo' => 'red', 'data-puntos' => '360', 'data-puntos-movil' => '160', 'data-tamano' => '0', 'data-velocidad' => '1', 'data-opacidad' => '1', 'data-lineas' => '1', 'data-distancia' => '70', 'data-senales' => '1', 'data-cursor' => '1', 'data-figuras' => 'ai,code,marketing,cloud', 'data-zona' => 'auto', 'data-zona-margenes' => '15,25,15,25' ) === $attrs, 'R2 atributos por defecto · ' . json_encode( $attrs ) );
	$attrs = \Digitalisimo\Elements\Red_Neuronal_Widget::attributes( array( 'modo' => 'bloque', 'puntos' => 99999, 'puntos_movil' => -3, 'velocidad' => array( 'size' => 9 ), 'opacidad' => array( 'size' => 0.5 ), 'figura_1' => 'cloud', 'figura_2' => '', 'figura_3' => '<script>', 'figura_4' => 'ai', 'zona' => 'margenes', 'zona_arriba' => 200, 'lineas' => '', 'senales' => 'yes', 'cursor' => '' ) );
	rn_check( 'bloque' === $attrs['data-modo'] && '1200' === $attrs['data-puntos'] && '10' === $attrs['data-puntos-movil'] && '4' === $attrs['data-velocidad'] && '0.5' === $attrs['data-opacidad'], 'R2 números acotados' );
	rn_check( 'cloud,ai' === $attrs['data-figuras'] && 'margenes' === $attrs['data-zona'] && '95,25,15,25' === $attrs['data-zona-margenes'], 'R2 figuras en el orden pedido (sin las vacías ni las desconocidas) y márgenes acotados' );
	rn_check( '0' === $attrs['data-lineas'] && '0' === $attrs['data-senales'] && '0' === $attrs['data-cursor'], 'R2 sin líneas no hay señales; cursor apagado' );
	$attrs = \Digitalisimo\Elements\Red_Neuronal_Widget::attributes( array( 'estilo' => 'particulas', 'figuras' => 'yes' ) );
	rn_check( 'particulas' === $attrs['data-estilo'] && '' === $attrs['data-figuras'] && '90' === $attrs['data-puntos'] && '40' === $attrs['data-puntos-movil'] && '120' === $attrs['data-distancia'], 'R2 partículas libres: sin figuras, 90/40 puntos y líneas de 120 px' );
	rn_check( '0.05' === \Digitalisimo\Elements\Red_Neuronal_Widget::fmt( 0.05 ) && '1.5' === \Digitalisimo\Elements\Red_Neuronal_Widget::fmt( 1.5 ) && '2' === \Digitalisimo\Elements\Red_Neuronal_Widget::fmt( 2.0 ), 'R2 números con punto decimal' );
	$w->settings = array( 'zona' => 'x" onload="alert(1)' );
	ob_start();
	digi_test_accessible( new ReflectionMethod( $w, 'render' ) )->invoke( $w );
	$html = ob_get_clean();
	rn_check( str_starts_with( $html, '<div class="digi-red digi-red--fondo" data-digi-red aria-hidden="true"' ) && str_contains( $html, '<canvas class="digi-red__lienzo" aria-hidden="true"></canvas>' ) && str_contains( $html, 'data-zona="auto"' ) && ! str_contains( $html, 'onload' ), 'R2 marcado decorativo (aria-hidden), lienzo y valores saneados · ' . $html );

	// ------------------------------------------------------------------------------------------------- R3 atómico.
	\Elementor\Plugin::$instance = (object) array( 'experiments' => new class() {
		public $active = false;
		public function is_feature_active( $name ) { return 'e_atomic_elements' === $name && $this->active; }
	} );
	$manager = new class() {
		public $registered = array();
		public function register( $widget ) { $this->registered[] = $widget; }
		public function get_widget_types( $id = null ) { return null; }
	};
	rn_check( false === \Digitalisimo\Elements\Widget_Registry::atomic_red_neuronal( $manager ) && ! class_exists( '\\Digitalisimo\\Elements\\Atomic_Red_Neuronal', false ), 'R3 sin elementos atómicos activos no se registra ni se carga' );
	\Elementor\Plugin::$instance->experiments->active = true;
	rn_check( true === \Digitalisimo\Elements\Widget_Registry::atomic_red_neuronal( $manager ) && 1 === count( $manager->registered ), 'R3 con elementos atómicos se registra' );
	$a = $manager->registered[0] ?? null;
	rn_check( $a instanceof \Digitalisimo\Elements\Atomic_Red_Neuronal && 'e-digitalisimo-red-neuronal' === \Digitalisimo\Elements\Atomic_Red_Neuronal::get_element_type() && 'Red neuronal' === $a->get_title(), 'R3 tipo e-digitalisimo-red-neuronal y título' );
	rn_check( $a && array( 'base-style', 'digitalisimo-red-neuronal' ) === $a->get_style_depends() && array( 'base-script', 'digitalisimo-red-neuronal' ) === $a->get_script_depends(), 'R3 la hoja y el script de la clásica, más los del núcleo' );
	$desc = \Digitalisimo\Elements\Atomic_Red_Neuronal::$widget_description;
	rn_check( str_contains( $desc, 'prefers-reduced-motion' ) && str_contains( $desc, 'fondo' ) && str_contains( $desc, 'bloque' ) && str_contains( $desc, 'figura-1' ) && str_contains( $desc, 'particulas' ), 'R3 la descripción del MCP dice cómo usarla' );
	$schema = ( new ReflectionMethod( '\\Digitalisimo\\Elements\\Atomic_Red_Neuronal', 'define_props_schema' ) );
	$schema = digi_test_accessible( $schema )->invoke( null );
	$expect = array(
		'modo' => 'fondo', 'alto' => 400, 'alto-movil' => 300, 'estilo' => 'red', 'puntos' => 360, 'puntos-movil' => 160, 'particulas-puntos' => 90, 'particulas-puntos-movil' => 40,
		'tamano' => 0, 'velocidad' => 1, 'opacidad' => 1, 'lineas' => true, 'distancia' => 0, 'senales' => true, 'seguir-cursor' => true, 'figuras' => true,
		'figura-1' => 'ai', 'figura-2' => 'code', 'figura-3' => 'marketing', 'figura-4' => 'cloud', 'zona' => 'auto', 'zona-arriba' => 15, 'zona-derecha' => 25, 'zona-abajo' => 15, 'zona-izquierda' => 25,
		'color-puntos' => 'var(--e-global-color-primary)', 'color-puntos-2' => 'var(--e-global-color-secondary)', 'color-acento' => 'var(--e-global-color-accent)', 'color-lineas' => 'var(--e-global-color-secondary)', 'color-figuras' => '',
	);
	foreach ( $expect as $prop => $value ) {
		rn_check( isset( $schema[ $prop ] ) && array_key_exists( 'default', $schema[ $prop ]->meta ) && $value === $schema[ $prop ]->meta['default'] && '' !== (string) ( $schema[ $prop ]->meta['description'] ?? '' ), 'R3 prop ' . $prop . ' = ' . json_encode( $value ) . ' con descripción' );
	}
	rn_check( isset( $schema['classes'], $schema['attributes'] ) && array( 'fondo', 'bloque' ) === $schema['modo']->meta['enum'] && array( 'ai', 'code', 'marketing', 'cloud', 'ninguna' ) === $schema['figura-1']->meta['enum'], 'R3 enumeraciones de modo y figuras; clases y atributos' );
	$controls = digi_test_accessible( new ReflectionMethod( $a, 'define_atomic_controls' ) )->invoke( $a );
	$bound    = array();
	foreach ( $controls as $section ) {
		foreach ( (array) ( $section->meta['set_items'] ?? array() ) as $item ) {
			$bound[] = $item->bind;
		}
	}
	rn_check( array() === array_diff( array_diff( array_keys( $schema ), array( 'classes', 'attributes' ) ), $bound ), 'R3 cada prop tiene su control en el panel: faltan ' . implode( ', ', array_diff( array_diff( array_keys( $schema ), array( 'classes', 'attributes' ) ), $bound ) ) );

	// Plantilla con el Twig del núcleo, como `Template_Renderer`.
	$core = $root . '/elementor';
	foreach ( array( 'polyfill-ctype/bootstrap.php', 'polyfill-mbstring/bootstrap.php', 'polyfill-php80/bootstrap.php', 'polyfill-php81/bootstrap.php', 'deprecation-contracts/function.php' ) as $file ) {
		if ( is_file( $core . '/vendor_prefixed/twig/symfony/' . $file ) ) {
			require_once $core . '/vendor_prefixed/twig/symfony/' . $file;
		}
	}
	spl_autoload_register(
		static function ( $class ) use ( $core ) {
			$prefixes = array(
				'ElementorDeps\\Twig\\'                        => $core . '/vendor_prefixed/twig/twig/twig/src/',
				'ElementorDeps\\Symfony\\Polyfill\\Ctype\\'    => $core . '/vendor_prefixed/twig/symfony/polyfill-ctype/',
				'ElementorDeps\\Symfony\\Polyfill\\Mbstring\\' => $core . '/vendor_prefixed/twig/symfony/polyfill-mbstring/',
				'ElementorDeps\\Symfony\\Polyfill\\Php80\\'    => $core . '/vendor_prefixed/twig/symfony/polyfill-php80/',
				'ElementorDeps\\Symfony\\Polyfill\\Php81\\'    => $core . '/vendor_prefixed/twig/symfony/polyfill-php81/',
			);
			foreach ( $prefixes as $prefix => $dir ) {
				if ( 0 === strpos( $class, $prefix ) ) {
					$file = $dir . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
					if ( is_file( $file ) ) {
						require_once $file;
					}
					return;
				}
			}
		}
	);
	$loader = new \ElementorDeps\Twig\Loader\ArrayLoader(
		array(
			'elementor/macros'                   => file_get_contents( $core . '/modules/atomic-widgets/elements/base/_macros.html.twig' ),
			'digitalisimo/elements/red-neuronal' => file_get_contents( $files['twig'] ),
		)
	);
	$twig     = new \ElementorDeps\Twig\Environment( $loader, array( 'autoescape' => 'name', 'strict_variables' => false ) );
	$defaults = array();
	foreach ( $schema as $prop => $type ) {
		if ( array_key_exists( 'default', $type->meta ) && ! in_array( $prop, array( 'classes' ), true ) ) {
			$defaults[ $prop ] = $type->meta['default'];
		}
	}
	$render = static function ( array $settings ) use ( $twig, $defaults ) {
		return $twig->render( 'digitalisimo/elements/red-neuronal', array( 'id' => 'abc1234', 'interaction_id' => 'abc1234', 'type' => 'e-digitalisimo-red-neuronal', 'settings' => array_merge( $defaults, array( 'classes' => array( 'e-abc1234-local' ) ), $settings ), 'tag' => 'div', 'base_styles' => array() ) );
	};
	$attr = static function ( $html, $name ) { return preg_match( '/\s' . preg_quote( $name, '/' ) . '="([^"]*)"/', $html, $m ) ? $m[1] : null; };
	$html = $render( array() );
	$classic = \Digitalisimo\Elements\Red_Neuronal_Widget::attributes( array() );
	foreach ( $classic as $name => $value ) {
		$got = $attr( $html, $name );
		$num = in_array( $name, array( 'data-tamano', 'data-velocidad', 'data-opacidad' ), true );
		rn_check( $num ? ( null !== $got && 1 === preg_match( '/^\d+\.\d\d$/', $got ) && abs( (float) $got - (float) $value ) < 0.001 ) : $value === $got, 'R3 la plantilla pinta ' . $name . ' como la clásica (decimales con punto): ' . json_encode( $got ) . ' (clásica ' . $value . ')' );
	}
	rn_check( str_contains( $html, 'class="e-abc1234-local digi-red digi-red--fondo"' ) && str_contains( $html, ' data-digi-red ' ) && str_contains( $html, 'aria-hidden="true"' ) && str_contains( $html, '<canvas class="digi-red__lienzo" aria-hidden="true"></canvas>' ), 'R3 clases (con el estilo local del MCP), marca del script y lienzo decorativo' );
	rn_check( str_contains( $html, 'style="--digi-red-puntos:var(--e-global-color-primary);--digi-red-puntos-2:var(--e-global-color-secondary);--digi-red-acento:var(--e-global-color-accent);--digi-red-lineas:var(--e-global-color-secondary)"' ), 'R3 colores globales del kit por defecto (sin alto en el fondo) · ' . $attr( $html, 'style' ) );
	$html = $render( array( 'modo' => 'bloque', 'alto' => 5000, 'alto-movil' => 220, 'color-puntos' => 'red;background:url(x)', 'color-figuras' => '#00FF99', 'color-lineas' => 'var(--azul-marca)', 'velocidad' => 0, 'opacidad' => 7, 'figura-2' => 'ninguna', 'figura-3' => '"><script>', 'zona' => 'margenes', 'zona-arriba' => 300, '_cssid' => 'red-cabecera' ) );
	rn_check( '--digi-red-alto:2000px;--digi-red-alto-movil:220px;--digi-red-puntos-2:var(--e-global-color-secondary);--digi-red-acento:var(--e-global-color-accent);--digi-red-lineas:var(--azul-marca);--digi-red-figuras:#00FF99' === $attr( $html, 'style' ), 'R3 alto acotado en el bloque; un color inválido se ignora; variables globales y hex aceptados · ' . $attr( $html, 'style' ) );
	rn_check( 'bloque' === $attr( $html, 'data-modo' ) && '0.10' === $attr( $html, 'data-velocidad' ) && '1.00' === $attr( $html, 'data-opacidad' ) && 'ai,cloud' === $attr( $html, 'data-figuras' ) && 'margenes' === $attr( $html, 'data-zona' ) && '95,25,15,25' === $attr( $html, 'data-zona-margenes' ) && str_contains( $html, ' id="red-cabecera"' ) && ! str_contains( $html, '<script>' ), 'R3 números acotados, figuras saneadas, ID propio y nada sin escapar' );
	$html = $render( array( 'estilo' => 'particulas', 'lineas' => false, 'seguir-cursor' => false, 'distancia' => 55 ) );
	rn_check( 'particulas' === $attr( $html, 'data-estilo' ) && '' === $attr( $html, 'data-figuras' ) && '90' === $attr( $html, 'data-puntos' ) && '0' === $attr( $html, 'data-lineas' ) && '0' === $attr( $html, 'data-senales' ) && '0' === $attr( $html, 'data-cursor' ) && '55' === $attr( $html, 'data-distancia' ), 'R3 partículas libres: sin figuras, sin líneas ni señales, cursor apagado' );
	// Con una configuración regional de coma decimal (PHP 7.4 la usa al convertir números a texto), siguen con punto.
	$locale = setlocale( LC_NUMERIC, 'es_MX.UTF-8', 'es_ES.UTF-8', 'de_DE.UTF-8', 'fr_FR.UTF-8', 'es_MX', 'de_DE' );
	$html   = $render( array( 'velocidad' => 1.5, 'opacidad' => 0.75, 'tamano' => 2.5, 'puntos' => 300.0 ) );
	setlocale( LC_NUMERIC, 'C' );
	rn_check( '1.50' === $attr( $html, 'data-velocidad' ) && '0.75' === $attr( $html, 'data-opacidad' ) && '2.50' === $attr( $html, 'data-tamano' ) && '300' === $attr( $html, 'data-puntos' ), 'R3 decimales con punto también con la configuración regional ' . var_export( $locale, true ) . ' · ' . $attr( $html, 'data-velocidad' ) );
	$class_src = file_get_contents( $files['atomic'] );
	preg_match( "/const COLOR_PATTERN = '([^']+)';/", $class_src, $pc );
	preg_match( "/matches '([^']+)'/", file_get_contents( $files['twig'] ), $pt );
	rn_check( isset( $pc[1], $pt[1] ) && str_replace( '\\\\', '\\', $pt[1] ) === $pc[1], 'R3 el patrón de color de la plantilla es el de la clase' );

	// ------------------------------------------------------------------------------------------------- R4 partículas en el fondo.
	require_once $files['fondo'];
	\Digitalisimo\Elements\Particles_Background_Extension::init();
	rn_check( isset( $GLOBALS['rn_hooks']['elementor/element/container/section_background/after_section_end'], $GLOBALS['rn_hooks']['elementor/element/section/section_background/after_section_end'], $GLOBALS['rn_hooks']['elementor/frontend/container/before_render'], $GLOBALS['rn_hooks']['elementor/frontend/section/before_render'] ), 'R4 en contenedores y secciones (pestaña Estilo, después del fondo)' );
	$box = new class() extends \Elementor\Widget_Base {
		public $render = array();
		public function add_render_attribute( $el, $attrs ) { $this->render[ $el ] = $attrs; }
	};
	\Digitalisimo\Elements\Particles_Background_Extension::controls( $box );
	$pc = $box->controls;
	foreach ( array( 'digitalisimo_particulas' => '', 'digitalisimo_particulas_puntos' => 90, 'digitalisimo_particulas_puntos_movil' => 40, 'digitalisimo_particulas_lineas' => 'yes', 'digitalisimo_particulas_distancia' => 120, 'digitalisimo_particulas_senales' => 'yes', 'digitalisimo_particulas_cursor' => 'yes' ) as $id => $value ) {
		rn_check( isset( $pc[ $id ] ) && $value === $pc[ $id ]['default'], 'R4 control ' . $id . ' = ' . json_encode( $value ) );
	}
	rn_check( 'style' === $box->sections['digitalisimo_particulas_section']['tab'] && 2.5 === $pc['digitalisimo_particulas_tamano']['default']['size'] && 1 === $pc['digitalisimo_particulas_velocidad']['default']['size'] && 0.8 === $pc['digitalisimo_particulas_opacidad']['default']['size'], 'R4 pestaña Estilo; tamaño, velocidad y opacidad' );
	foreach ( array( 'digitalisimo_particulas_color' => array( 'primary', 'puntos' ), 'digitalisimo_particulas_color_2' => array( 'secondary', 'puntos-2' ), 'digitalisimo_particulas_color_lineas' => array( 'secondary', 'lineas' ), 'digitalisimo_particulas_color_senales' => array( 'accent', 'acento' ) ) as $id => $g ) {
		rn_check( isset( $pc[ $id ] ) && 'globals/colors?id=' . $g[0] === $pc[ $id ]['global']['default'] && '--digi-red-' . $g[1] . ': {{VALUE}};' === $pc[ $id ]['selectors']['{{WRAPPER}}'], 'R4 color ' . $id . ' con el global ' . $g[0] );
	}
	rn_check( ! preg_grep( '/json|url|imagen|image/i', array_keys( $pc ) ), 'R4 sin JSON libre ni imágenes en los controles' );
	$GLOBALS['rn_enqueued'] = array();
	$box->settings = array( 'digitalisimo_particulas' => '' );
	\Digitalisimo\Elements\Particles_Background_Extension::before_render( $box );
	rn_check( array() === $box->render && array() === $GLOBALS['rn_enqueued'], 'R4 apagado: ni atributos ni script' );
	$box->settings = array( 'digitalisimo_particulas' => 'yes', 'digitalisimo_particulas_puntos' => 70, 'digitalisimo_particulas_tamano' => array( 'size' => 30 ), 'digitalisimo_particulas_velocidad' => array( 'size' => 1.5 ), 'digitalisimo_particulas_lineas' => '' );
	\Digitalisimo\Elements\Particles_Background_Extension::before_render( $box );
	$r = $box->render['_wrapper'] ?? array();
	rn_check( '70' === ( $r['data-digi-particulas-puntos'] ?? '' ) && '40' === $r['data-digi-particulas-puntos-movil'] && '12' === $r['data-digi-particulas-tamano'] && '1.5' === $r['data-digi-particulas-velocidad'] && '0.8' === $r['data-digi-particulas-opacidad'] && '0' === $r['data-digi-particulas-lineas'] && '0' === $r['data-digi-particulas-senales'] && '1' === $r['data-digi-particulas-cursor'], 'R4 atributos acotados en el contenedor · ' . json_encode( $r ) );
	rn_check( 1 === preg_match( '/^[0-9a-f]{8}$/', $r['data-digi-particulas'] ?? '' ), 'R4 firma corta de los ajustes' );
	rn_check( in_array( 'script:digitalisimo-red-neuronal', $GLOBALS['rn_enqueued'], true ) && in_array( 'style:digitalisimo-red-neuronal', $GLOBALS['rn_enqueued'], true ), 'R4 encendido: se piden el motor y la hoja' );
	$before = \Digitalisimo\Elements\Particles_Background_Extension::attributes( $box->settings );
	$box->settings['digitalisimo_particulas_puntos'] = 71;
	rn_check( $before['data-digi-particulas'] !== \Digitalisimo\Elements\Particles_Background_Extension::attributes( $box->settings )['data-digi-particulas'], 'R4 la firma cambia con cualquier ajuste (el editor rehace la capa)' );

	// ------------------------------------------------------------------------------------------------- R5 motor.
	$engine = file_get_contents( $files['js'] );
	rn_check( str_contains( $engine, "'(prefers-reduced-motion: reduce)'" ) && str_contains( $engine, 'function estatico()' ) && str_contains( $engine, 'if (reducir.matches) estatico();' ), 'R5 con «reducir movimiento» se dibuja una imagen fija y no se anima' );
	rn_check( str_contains( $engine, "setAttribute('aria-hidden', 'true')" ) && str_contains( $engine, 'IntersectionObserver' ) && str_contains( $engine, 'document.hidden' ) && str_contains( $engine, "'visibilitychange'" ) && str_contains( $engine, 'ResizeObserver' ), 'R5 aria-hidden, pausa fuera de pantalla y con la pestaña oculta, tamaño del contenedor' );
	rn_check( str_contains( $engine, 'Math.min(window.devicePixelRatio || 1, 2)' ) && str_contains( $engine, 'function pares(' ) && str_contains( $engine, 'requestIdleCallback' ), 'R5 densidad de píxeles con tope 2, cuadrícula para las sinapsis y figuras en ratos libres' );
	foreach ( array( 'fetch(', 'XMLHttpRequest', 'new Image', 'import(', 'JSON.parse', 'eval(', 'innerHTML', 'jQuery', '$(' ) as $bad ) {
		rn_check( ! str_contains( $engine, $bad ), 'R5 el motor no usa ' . $bad . ' (ni recursos externos ni JSON libre)' );
	}
	rn_check( ! preg_match( '#https?://#', $engine . file_get_contents( $files['css'] ) ), 'R5 ninguna dirección externa en el motor ni en la hoja' );

	// ------------------------------------------------------------------------------------------------- R6 sin rastro.
	$third = '/element\s*pack|elementpack|bdthemes|bdt-|particles\.js|tsparticles|particlesjs|vincent|garreau|codepen|jsdelivr|unpkg|cdnjs|google/i';
	foreach ( $files as $k => $f ) {
		$src = file_get_contents( $f );
		rn_check( ! preg_match( $third, $src, $m ), 'R6 sin nombres ni servicios de terceros en ' . basename( $f ) . ( isset( $m[0] ) ? ': ' . $m[0] : '' ) );
	}
	rn_check( ! preg_match( '/elementor/i', $engine ) && ! preg_match( '/elementor/i', file_get_contents( $files['css'] ) ), 'R6 el motor y la hoja que llegan a los visitantes no nombran al constructor' );
	foreach ( array( $files['widget'], $files['atomic'], $files['fondo'] ) as $f ) {
		preg_match_all( "/'(?:label|title|description|placeholder)'\s*=>\s*'([^']*)'|set_label\(\s*'([^']*)'|get_title\(\)\s*\{\s*return '([^']*)'/", file_get_contents( $f ), $labels );
		$visible = implode( ' | ', array_filter( array_merge( $labels[1], $labels[2], $labels[3] ) ) );
		rn_check( '' !== $visible && ! preg_match( '/elementor|element pack|pro\b/i', $visible ), 'R6 textos visibles propios en ' . basename( $f ) );
	}

	if ( $GLOBALS['rn_fail'] ) {
		foreach ( $GLOBALS['rn_fail'] as $failure ) {
			echo 'FALLA: ' . $failure . "\n";
		}
		echo count( $GLOBALS['rn_fail'] ) . ' de ' . $GLOBALS['rn_count'] . " comprobaciones fallaron.\n";
		exit( 1 );
	}
	echo 'Red neuronal: ' . $GLOBALS['rn_count'] . " comprobaciones correctas.\n";
}
