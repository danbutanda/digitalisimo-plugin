<?php
/**
 * Widget global en el editor (bug de producción, 2026-12-06: un widget global que trajo «Migrar» salía «bloqueado» y
 * no se podía editar). Pasa con el widget global de PRO (`global`) y con el propio (`digitalisimo-global`):
 * - lo que recibe el editor (`get_raw_data( true )`, lo que pide `Document::get_elements_raw_data( …, true )`) es el
 *   elemento de su plantilla: su tipo y sus ajustes, con el `templateID`. Antes llegaba con el tipo global, que no tiene
 *   controles propios: «Editar» abría sólo «Avanzado» y «Desvincular» no tenía qué copiar;
 * - lo que se guarda (`get_raw_data()` sin HTML, el de `get_data_for_save()`) no cambia: la instancia sigue siendo
 *   global, con su tipo y su plantilla;
 * - la instancia cuya plantilla no existe ya no desaparece del editor (ni al guardar desde él: se perdía), llega marcada
 *   (`digiGlobalMissing`, con el tipo que guarda si lo sabe) y en el sitio sigue sin pintarse, como en PRO;
 * - el panel sale en español y sin nombres de terceros, con la salida para la plantilla inexistente, y su script se
 *   encola en el editor.
 *
 * Uso: php-wasm-cli tests/elements-global-widget-editor.php. php-wasm sale con 0 aunque haya un error fatal: se juzga
 * por la línea final.
 */
namespace {
	require_once __DIR__ . '/fixtures/php74.php'; // PHP 7.4: polyfills de WordPress y reflexión abierta.
}
namespace Elementor {
	class Element_Base {}
	class Widget_Base extends Element_Base {
		private $raw;
		public function __construct( $data = array(), $args = null ) { $this->raw = $data; }
		public function get_data( $key = null ) { return null === $key ? $this->raw : ( $this->raw[ $key ] ?? null ); }
		public function get_id() { return $this->raw['id'] ?? ''; }
		public function get_settings( $key = null ) { $s = $this->raw['settings'] ?? array(); return null === $key ? $s : ( $s[ $key ] ?? null ); }
		public function is_type_instance() { return ! $this->raw; }
		// Como `Element_Base::get_raw_data()`: sólo id, elType, settings, elements e isInner, más el tipo del widget.
		public function get_raw_data( $with = false ) {
			return array( 'id' => $this->raw['id'] ?? '', 'elType' => 'widget', 'settings' => $this->raw['settings'] ?? array(), 'elements' => array(), 'widgetType' => $this->raw['widgetType'] ?? null );
		}
	}
	class Plugin { public static $instance; }
}
namespace Elementor\Core\Base {
	class Document { const STATUS_DRAFT = 'draft'; const STATUS_AUTOSAVE = 'autosave'; }
}
namespace ElementorPro\Base {
	class Base_Widget extends \Elementor\Widget_Base {}
	class Module_Base { public function get_component( $id ) { return null; } }
}
namespace ElementorPro {
	class Plugin { public static function elementor() { return \Elementor\Plugin::$instance; } }
}
namespace {
	define( 'ABSPATH', __DIR__ . '/' );
	function esc_html__( $t ) { return $t; }
	function is_wp_error( $x ) { return false; }
	function apply_filters( $hook, $value ) { return $value; }
	function check_gw( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( 'FALLA: ' . $message ); } }
	$GLOBALS['gw'] = array( 'templates' => array(), 'posts' => array(), 'action' => null, 'edit_mode' => false );
	function get_post( $id ) { return $GLOBALS['gw']['posts'][ (int) $id ] ?? null; }

	class Fake_Heading extends \Elementor\Widget_Base {
		public function get_name() { return 'heading'; }
		public function render_content() { echo '[' . $this->get_id() . ':' . $this->get_settings( 'title' ) . ']'; }
	}
	\Elementor\Plugin::$instance = (object) array(
		'common'            => new class() {
			public function get_component( $id ) {
				return new class() {
					public function get_current_action_data() { return null === $GLOBALS['gw']['action'] ? null : array( 'action' => $GLOBALS['gw']['action'], 'data' => array( 'status' => 'publish' ) ); }
				};
			}
		},
		'editor'            => new class() { public function is_edit_mode() { return $GLOBALS['gw']['edit_mode']; } },
		'templates_manager' => new class() {
			public function get_template_data( array $args ) {
				$content = $GLOBALS['gw']['templates'][ (int) $args['template_id'] ] ?? null;
				return null === $content ? array() : array( 'content' => $content );
			}
		},
		'widgets_manager'   => new class() {
			public function get_widget_types( $name = null ) {
				if ( 'heading' !== $name ) {
					return null;
				}
				return new class() {
					public function get_class_name() { return 'Fake_Heading'; }
					public function get_default_args() { return array(); }
					public function get_name() { return 'heading'; }
				};
			}
		},
		'experiments'       => new class() { public function is_feature_active( $f ) { return false; } },
	);

	$dir = __DIR__ . '/../digitalisimo-elements/modules/global-widget/';
	require $dir . 'widgets/global-widget.php';
	require $dir . 'widgets/digitalisimo-global.php';
	require $dir . 'module.php';
	use ElementorPro\Modules\GlobalWidget\Widgets\Global_Widget;
	use ElementorPro\Modules\GlobalWidget\Widgets\Digitalisimo_Global;

	$GLOBALS['gw']['templates'][243045] = array( array( 'id' => 'tpl0001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'De la plantilla' ), 'elements' => array() ) );
	$GLOBALS['gw']['posts'][243045]     = (object) array( 'ID' => 243045, 'post_status' => 'publish' );
	$instance = static function ( string $class, string $type, string $id, int $template, array $extra = array() ) {
		return new $class( array_merge( array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'templateID' => $template, 'settings' => array( 'title' => 'Copia guardada' ), 'elements' => array() ), $extra ), array() );
	};

	// 1. El editor recibe el elemento de la plantilla (tipo y ajustes) con su templateID, de los dos tipos globales.
	foreach ( array( array( Global_Widget::class, 'global' ), array( Digitalisimo_Global::class, 'digitalisimo-global' ) ) as list( $class, $type ) ) {
		$editor = $instance( $class, $type, '0d8a978', 243045 )->get_raw_data( true );
		check_gw( 'heading' === $editor['widgetType'] && 243045 === $editor['templateID'] && 'De la plantilla' === $editor['settings']['title'], "$type: el editor recibe el tipo y los ajustes de la plantilla (si no, «Editar» sólo abre «Avanzado»): " . json_encode( $editor ) );
		// Ni con un `originalWidgetType` guardado (lo deja un kit o una versión anterior).
		$editor = $instance( $class, $type, '95cd298', 243045, array( 'originalWidgetType' => 'heading' ) )->get_raw_data( true );
		check_gw( 'heading' === $editor['widgetType'] && 'De la plantilla' === $editor['settings']['title'], "$type con originalWidgetType: igual en el editor: " . json_encode( $editor ) );
		// 2. Lo que se guarda no cambia: sigue siendo global, con su tipo y su plantilla.
		$save = $instance( $class, $type, '0d8a978', 243045 )->get_raw_data();
		check_gw( $type === $save['widgetType'] && 243045 === $save['templateID'] && empty( $save['digiGlobalMissing'] ), "$type: lo que se guarda sigue siendo global: " . json_encode( $save ) );
	}

	// 3. Plantilla inexistente: el editor la recibe marcada, con el tipo que guarda si lo sabe.
	$orphan = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'orf0001', 987654, array( 'originalWidgetType' => 'heading' ) )->get_raw_data( true );
	check_gw( ! empty( $orphan['digiGlobalMissing'] ) && 'heading' === $orphan['widgetType'] && 'Copia guardada' === $orphan['settings']['title'], 'Sin plantilla y sabiendo qué widget era: marcada y con su tipo y sus ajustes, para convertirla: ' . json_encode( $orphan ) );
	$orphan = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'orf0002', 987654 )->get_raw_data( true );
	check_gw( ! empty( $orphan['digiGlobalMissing'] ) && 'digitalisimo-global' === $orphan['widgetType'], 'Sin plantilla y sin saber qué widget era: marcada, con su tipo global: ' . json_encode( $orphan ) );

	// 4. La instancia sin plantilla sigue en el editor y en su guardado (antes se borraba al guardar); en el sitio, no.
	$mod   = ( new ReflectionClass( \ElementorPro\Modules\GlobalWidget\Module::class ) )->newInstanceWithoutConstructor();
	$child = new \Elementor\Element_Base();
	$GLOBALS['gw']['edit_mode'] = false;
	check_gw( false === $mod->get_element_child_type( $child, array( 'templateID' => 987654 ) ), 'En el sitio, sin plantilla no se pinta (como PRO).' );
	check_gw( $child === $mod->get_element_child_type( $child, array( 'templateID' => 243045 ) ), 'Con plantilla, se pinta.' );
	$GLOBALS['gw']['edit_mode'] = true;
	check_gw( $child === $mod->get_element_child_type( $child, array( 'templateID' => 987654 ) ), 'En el editor, la instancia sin plantilla no desaparece.' );
	$GLOBALS['gw']['edit_mode'] = false;
	foreach ( array( 'save_builder', 'get_document_config' ) as $action ) {
		$GLOBALS['gw']['action'] = $action;
		check_gw( $child === $mod->get_element_child_type( $child, array( 'templateID' => 987654 ) ), "Al $action desde el editor, la instancia sin plantilla se conserva." );
	}
	$GLOBALS['gw']['action'] = null;

	// 5. Panel en español, sin nombres de terceros, con la salida para la plantilla inexistente; script del editor.
	$panel  = (string) file_get_contents( $dir . 'views/panel-template.php' );
	$script = (string) @file_get_contents( $dir . 'assets/global-widget-editor.js' );
	$module = (string) file_get_contents( $dir . 'module.php' );
	check_gw( ! preg_match( '/Your Global Widget|is locked|Unlink|Edit global|Elementor/', $panel ) && str_contains( $panel, 'Este widget global está bloqueado' ) && str_contains( $panel, 'Desvincular' ), 'El panel bloqueado sale en español y sin nombres de terceros.' );
	check_gw( str_contains( $panel, 'tmpl-digitalisimo-global-widget-missing' ) && str_contains( $panel, 'Convertir en widget normal' ), 'El panel tiene la salida para la plantilla inexistente (convertir en widget normal).' );
	check_gw( str_contains( $script, "'Edición global'" ) && str_contains( $script, "'Desvincular widget'" ) && str_contains( $script, 'digiGlobalMissing' ) && str_contains( $script, "set:page:globalWidget" ), 'El script del editor traduce el título y el diálogo y atiende la plantilla inexistente.' );
	check_gw( str_contains( $module, "'elementor/editor/after_enqueue_scripts', [ \$this, 'enqueue_editor_script' ]" ) && str_contains( $module, "assets/global-widget-editor.js" ), 'El módulo encola el script en el editor.' );

	echo "OK: widget global en el editor (los dos tipos), guardado intacto, plantilla inexistente y panel en español.\n";
}
