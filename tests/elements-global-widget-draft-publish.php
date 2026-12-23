<?php
/**
 * Cómo llega la marca `draft` de un widget global a un documento publicado, y qué se hace (pendiente de 4.3.0.235).
 *
 * El editor marca con `draft` todas las instancias globales de lo que autoguarda o guarda como borrador. Si ese
 * contenido se publica sin el editor, la marca se queda: `publish-document` del MCP y «restaurar revisión» copian las
 * metas del autoguardado a la entrada (`Revisions_Manager::restore_revision()`), y publicar desde WordPress un borrador
 * guardado en el editor sólo cambia el estado. Con la marca, la instancia pinta su copia y no sigue a su plantilla. Y
 * un `Document::save()` fuera del editor (el MCP) escribía esa instancia con el tipo de su plantilla y su `templateID`:
 * en el sitio pasaba a ser un widget normal.
 *
 *   P1  guardar fuera del editor una instancia con `draft` (la de PRO y la propia) la deja como instancia global: sin
 *       `draft` si guarda lo mismo que su plantilla (también con las claves en otro orden), con `draft` si no (un
 *       cambio pendiente, otro tipo de dato, plantilla que falta); nunca con el tipo de la plantilla;
 *   P2  lo que guarda y recibe el editor no cambia: «Publicar» (`save_builder`), autoguardado y carga;
 *   P3  `Module::settle_draft_instances()` quita la marca sólo de las instancias que guardan lo mismo que su plantilla,
 *       a cualquier profundidad, sin cambiar nada más del contenido; vacía lo pintado en caché del documento y no toca
 *       su CSS; no se repite, y un contenido que no se reescribe byte a byte igual no se toca;
 *   P4  corre tras `publish-document` (no con un error ni en otra herramienta), tras restaurar una revisión y cuando un
 *       documento pasa a verse en el sitio fuera del guardado del editor; nunca en una revisión ni en un borrador;
 *   P5  el módulo engancha los tres caminos.
 *
 * Sin WordPress: metas y entradas en memoria; `update_metadata()` guarda sin barras, como WordPress. Uso: php-wasm-cli
 * tests/elements-global-widget-draft-publish.php. php-wasm sale con 0 aunque haya un error fatal: se juzga por la línea
 * final.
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
		// Como `Element_Base::get_raw_data()` y `Widget_Base::get_raw_data()`: id, elType, settings, elements y el tipo.
		public function get_raw_data( $with = false ) {
			return array( 'id' => $this->raw['id'] ?? '', 'elType' => 'widget', 'settings' => $this->raw['settings'] ?? array(), 'elements' => array(), 'widgetType' => $this->raw['widgetType'] ?? null );
		}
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
namespace {
	define( 'ABSPATH', __DIR__ . '/' );
	function esc_html__( $t ) { return $t; }
	class WP_Error { public function __construct( $c = '', $m = '' ) {} }
	function is_wp_error( $x ) { return $x instanceof WP_Error; }
	function apply_filters( $hook, $value ) { return $value; }
	function check_dp( $ok, $message ) { if ( ! $ok ) { $GLOBALS['dp_failures'][] = $message; echo 'FALLA: ' . $message . "\n"; } }
	$GLOBALS['dp_failures'] = array();
	$GLOBALS['dp']          = array( 'posts' => array(), 'templates' => array(), 'meta' => array(), 'writes' => array(), 'saving' => false, 'ajax' => null, 'edit' => false );
	function get_post( $id ) { return $GLOBALS['dp']['posts'][ (int) $id ] ?? null; }
	function get_post_meta( $id, $key = '', $single = false ) {
		$v = $GLOBALS['dp']['meta'][ (int) $id ][ $key ] ?? ( '_elementor_template_type' === $key && isset( $GLOBALS['dp']['templates'][ (int) $id ] ) ? 'widget' : '' );
		return $single ? $v : array( $v );
	}
	function wp_slash( $value ) { return is_string( $value ) ? addslashes( $value ) : $value; }
	function wp_json_encode( $value ) { return json_encode( $value ); }
	// Como WordPress: `update_metadata()` quita las barras antes de guardar.
	function update_metadata( $type, $id, $key, $value ) { $GLOBALS['dp']['meta'][ (int) $id ][ $key ] = is_string( $value ) ? stripslashes( $value ) : $value; $GLOBALS['dp']['writes'][] = "update:$id:$key"; return true; }
	function delete_post_meta( $id, $key ) { unset( $GLOBALS['dp']['meta'][ (int) $id ][ $key ] ); $GLOBALS['dp']['writes'][] = "delete:$id:$key"; return true; }
	function current_user_can( $cap, ...$args ) { return false; }

	class Fake_Heading extends \Elementor\Widget_Base {
		public function get_name() { return 'heading'; }
		public function get_class_name() { return self::class; }
		public function get_default_args() { return array(); }
	}
	$GLOBALS['dp']['types'] = array( 'heading' => 'Fake_Heading' );
	\Elementor\Plugin::$instance = (object) array(
		'common'            => new class() {
			public function get_component( $id ) {
				return new class() { public function get_current_action_data() { return $GLOBALS['dp']['ajax']; } };
			}
		},
		'editor'            => new class() { public function is_edit_mode() { return $GLOBALS['dp']['edit']; } },
		// Como `Source_Local::get_data()` sin `display`: el contenido guardado de la plantilla.
		'templates_manager' => new class() {
			public function get_template_data( array $args ) {
				$content = $GLOBALS['dp']['templates'][ (int) $args['template_id'] ] ?? null;
				return null === $content ? array() : array( 'content' => $content );
			}
		},
		'widgets_manager'   => new class() {
			public function get_widget_types( $name = null ) {
				$class = $GLOBALS['dp']['types'][ $name ] ?? null;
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
		// Como `Elements_Manager::create_element_instance()`: la clase sale del `widgetType` de los datos.
		'elements_manager'  => new class() {
			public function create_element_instance( array $data ) {
				$class = 'widget' === ( $data['elType'] ?? '' ) ? ( $GLOBALS['dp']['types'][ $data['widgetType'] ?? '' ] ?? null ) : null;
				return null === $class ? null : new $class( $data, array() );
			}
		},
		'experiments'       => new class() { public function is_feature_active( $f ) { return false; } },
		'documents'         => new class() {
			public function get_current() {
				return new class() { public function is_saving() { return $GLOBALS['dp']['saving']; } };
			}
		},
	);

	$dir = __DIR__ . '/../digitalisimo-elements/modules/global-widget/';
	require $dir . 'widgets/global-widget.php';
	require $dir . 'widgets/digitalisimo-global.php';
	require $dir . 'module.php';
	use ElementorPro\Modules\GlobalWidget\Widgets\Global_Widget;
	use ElementorPro\Modules\GlobalWidget\Widgets\Digitalisimo_Global;
	use ElementorPro\Modules\GlobalWidget\Module;

	$GLOBALS['dp']['types']['global']              = Global_Widget::class;
	$GLOBALS['dp']['types']['digitalisimo-global'] = Digitalisimo_Global::class;
	$template_settings                             = array( 'title' => 'De la plantilla', 'size' => array( 'unit' => 'px', 'size' => 24 ), 'align' => 'center' );
	$GLOBALS['dp']['templates'][4321]              = array( array( 'id' => 'tpl0001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => $template_settings, 'elements' => array() ) );
	$GLOBALS['dp']['posts'][4321]                  = (object) array( 'ID' => 4321, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'elementor_library' );

	$same      = $template_settings;
	$reordered = array( 'align' => 'center', 'size' => array( 'size' => 24, 'unit' => 'px' ), 'title' => 'De la plantilla' );
	$pending   = array( 'title' => 'Cambio pendiente del editor', 'size' => array( 'unit' => 'px', 'size' => 24 ), 'align' => 'center' );
	$retyped   = array( 'title' => 'De la plantilla', 'size' => array( 'unit' => 'px', 'size' => '24' ), 'align' => 'center' );
	$instance  = static function ( string $type, string $id, array $settings, array $extra = array() ) {
		return array_merge( array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'templateID' => 4321, 'settings' => $settings, 'elements' => array() ), $extra );
	};
	$context   = static function ( bool $saving, $ajax = null ) { $GLOBALS['dp']['saving'] = $saving; $GLOBALS['dp']['ajax'] = $ajax; };

	foreach ( array( 'global', 'digitalisimo-global' ) as $type ) {
		$class = $GLOBALS['dp']['types'][ $type ];
		$raw   = static function ( array $settings, array $extra = array( 'draft' => true ), bool $with = false ) use ( $class, $type, $instance ) {
			return ( new $class( $instance( $type, 'ins0001', $settings, $extra ), array() ) )->get_raw_data( $with );
		};

		// P1. Guardar fuera del editor (`Document::save()` del MCP: se está guardando y no hay acción del editor).
		$context( true );
		$saved = $raw( $same );
		check_dp( $type === $saved['widgetType'] && 4321 === $saved['templateID'] && ! array_key_exists( 'draft', $saved ) && $same === $saved['settings'] && 'heading' === ( $saved['originalWidgetType'] ?? null ), "P1 $type: guardada fuera del editor, la instancia con draft que guarda lo mismo que su plantilla queda global y sin draft: " . json_encode( $saved ) );
		$saved = $raw( $reordered );
		check_dp( $type === $saved['widgetType'] && ! array_key_exists( 'draft', $saved ), "P1 $type: el orden de las claves no cuenta como diferencia: " . json_encode( $saved ) );
		$saved = $raw( $pending );
		check_dp( $type === $saved['widgetType'] && 4321 === $saved['templateID'] && true === ( $saved['draft'] ?? null ) && $pending === $saved['settings'], "P1 $type: con un cambio pendiente, la instancia se guarda tal cual (global, con draft y su copia): " . json_encode( $saved ) );
		$saved = $raw( $retyped );
		check_dp( $type === $saved['widgetType'] && true === ( $saved['draft'] ?? null ), "P1 $type: la comparación es estricta (un número guardado como texto no es «lo mismo»): " . json_encode( $saved ) );
		$orphan = ( new $class( array_merge( $instance( $type, 'orf0001', $same, array( 'draft' => true, 'originalWidgetType' => 'heading' ) ), array( 'templateID' => 999 ) ), array() ) )->get_raw_data();
		check_dp( $type === $orphan['widgetType'] && 999 === $orphan['templateID'] && true === ( $orphan['draft'] ?? null ) && 'heading' === ( $orphan['originalWidgetType'] ?? null ), "P1 $type: sin plantilla, la instancia con draft se guarda tal cual (no se convierte en un widget normal): " . json_encode( $orphan ) );
		$clean = $raw( $pending, array() );
		check_dp( $type === $clean['widgetType'] && ! array_key_exists( 'draft', $clean ) && $pending === $clean['settings'], "P1 $type: una instancia sin draft se guarda como siempre: " . json_encode( $clean ) );

		// P2. El editor: «Publicar», autoguardado y carga, como antes.
		$context( true, array( 'action' => 'save_builder', 'data' => array( 'status' => 'publish' ) ) );
		$saved = $raw( $same );
		check_dp( 'heading' === $saved['widgetType'] && 4321 === $saved['templateID'] && ! array_key_exists( 'draft', $saved ), "P2 $type: «Publicar» del editor guarda lo mismo que antes: " . json_encode( $saved ) );
		$context( true, array( 'action' => 'save_builder', 'data' => array( 'status' => 'autosave' ) ) );
		$saved = $raw( $pending, array() );
		check_dp( $type === $saved['widgetType'] && true === ( $saved['draft'] ?? null ) && $pending === $saved['settings'], "P2 $type: el autoguardado del editor marca draft como antes: " . json_encode( $saved ) );
		$context( false );
		$editor = $raw( $pending, array( 'draft' => true ), true );
		check_dp( 'heading' === $editor['widgetType'] && 4321 === $editor['templateID'] && $pending === $editor['settings'] && ! array_key_exists( 'draft', $editor ), "P2 $type: el editor recibe el borrador como antes: " . json_encode( $editor ) );
	}
	$context( false );

	// P3. La pasada sobre lo guardado: sólo se va la marca que no guarda ningún cambio.
	$doc = static function ( bool $settled ) use ( $instance, $same, $reordered, $pending ) {
		$mark = $settled ? array() : array( 'draft' => true );
		return array(
			array(
				'id'       => 'con0001',
				'elType'   => 'container',
				'settings' => array( 'note' => 'texto con "draft":true y / barras, ñ y 😀' ),
				'elements' => array(
					$instance( 'global', 'igu0001', $same, $mark ),                                        // igual: se va
					array(
						'id'       => 'con0002',
						'elType'   => 'container',
						'settings' => array(),
						'elements' => array(
							$instance( 'digitalisimo-global', 'igu0002', $reordered, $mark ),               // igual (otro orden), anidada: se va
							$instance( 'global', 'pen0001', $pending, array( 'draft' => true ) ),            // cambio pendiente: se queda
						),
					),
					array_merge( $instance( 'global', 'orf0001', $same, array( 'draft' => true ) ), array( 'templateID' => 999 ) ), // sin plantilla: se queda
					$instance( 'global', 'lim0001', $same ),                                                // sin marca
					array( 'id' => 'nor0001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Normal' ), 'elements' => array(), 'draft' => true ), // no es global
				),
			),
		);
	};
	$GLOBALS['dp']['posts'][50] = (object) array( 'ID' => 50, 'post_status' => 'publish', 'post_type' => 'page' );
	$GLOBALS['dp']['meta'][50]  = array( '_elementor_data' => json_encode( $doc( false ) ), '_elementor_element_cache' => 'pintado', '_elementor_css' => 'css' );
	$count                      = Module::settle_draft_instances( 50 );
	check_dp( 2 === $count, 'P3: se quitan las dos marcas que no guardan ningún cambio: ' . $count );
	check_dp( json_encode( $doc( true ) ) === $GLOBALS['dp']['meta'][50]['_elementor_data'], 'P3: el contenido queda igual salvo esas dos marcas (lo demás, byte a byte): ' . $GLOBALS['dp']['meta'][50]['_elementor_data'] );
	check_dp( ! isset( $GLOBALS['dp']['meta'][50]['_elementor_element_cache'] ) && 'css' === $GLOBALS['dp']['meta'][50]['_elementor_css'], 'P3: se vacía lo pintado en caché del documento y su CSS no se toca.' );
	check_dp( array( 'update:50:_elementor_data', 'delete:50:_elementor_element_cache' ) === $GLOBALS['dp']['writes'], 'P3: sólo esas dos escrituras: ' . implode( ', ', $GLOBALS['dp']['writes'] ) );
	$GLOBALS['dp']['writes'] = array();
	check_dp( 0 === Module::settle_draft_instances( 50 ) && array() === $GLOBALS['dp']['writes'], 'P3: una segunda pasada no escribe nada (las marcas que quedan guardan un cambio).' );
	// Sin marcas, sin globales, sin contenido, o con un contenido que no escribió el guardado del constructor: nada.
	$spaced = str_replace( '"draft":true', '"draft": true', json_encode( $doc( false ) ) );
	$object = str_replace( '"settings":[]', '"settings":{}', json_encode( $doc( false ) ) );
	foreach ( array( 'sin marcas' => json_encode( $doc( true ) ), 'sin contenido' => '', 'no es JSON' => '"templateID" "draft":true {', 'con espacios' => $spaced, 'con {}' => $object, 'una lista' => array( 'x' ) ) as $label => $raw_meta ) {
		$GLOBALS['dp']['meta'][51] = array( '_elementor_data' => $raw_meta, '_elementor_element_cache' => 'pintado' );
		$GLOBALS['dp']['writes']   = array();
		check_dp( 0 === Module::settle_draft_instances( 51 ) && array() === $GLOBALS['dp']['writes'] && $raw_meta === $GLOBALS['dp']['meta'][51]['_elementor_data'], "P3: contenido «{$label}»: no se toca." );
	}
	check_dp( 0 === Module::settle_draft_instances( 0 ) && 0 === Module::settle_draft_instances( 777 ), 'P3: sin documento, nada.' );

	// P4. Los tres caminos por los que el contenido se publica sin el editor.
	$module  = ( new ReflectionClass( Module::class ) )->newInstanceWithoutConstructor();
	$fresh   = static function ( int $id, string $status, string $type = 'page' ) use ( $doc ) {
		$GLOBALS['dp']['posts'][ $id ] = (object) array( 'ID' => $id, 'post_status' => $status, 'post_type' => $type );
		$GLOBALS['dp']['meta'][ $id ]  = array( '_elementor_data' => json_encode( $doc( false ) ) );
		$GLOBALS['dp']['writes']       = array();
	};
	$settled = static function ( int $id ) use ( $doc ) { return json_encode( $doc( true ) ) === $GLOBALS['dp']['meta'][ $id ]['_elementor_data']; };
	$intact  = static function ( int $id ) use ( $doc ) { return json_encode( $doc( false ) ) === $GLOBALS['dp']['meta'][ $id ]['_elementor_data'] && array() === $GLOBALS['dp']['writes']; };

	// publish-document: la promoción del autoguardado (aquí, lo que deja: la entrada publicada con las marcas).
	$calls   = array();
	$ability = array( 'label' => 'Publicar', 'execute_callback' => static function ( $input ) use ( &$calls ) { $calls[] = $input; return $input['fail'] ?? array( 'post_id' => $input['post_id'], 'status' => 'publish' ); } );
	$wrapped = $module->wrap_publish_ability( $ability, 'elementor/publish-document' );
	check_dp( $ability !== $wrapped && 'Publicar' === $wrapped['label'] && is_callable( $wrapped['execute_callback'] ), 'P4: publish-document queda envuelto y conserva sus datos.' );
	$fresh( 60, 'publish' );
	$result = call_user_func( $wrapped['execute_callback'], array( 'post_id' => 60 ) );
	check_dp( array( 'post_id' => 60, 'status' => 'publish' ) === $result && array( array( 'post_id' => 60 ) ) === $calls && $settled( 60 ), 'P4: tras publish-document, el documento publicado queda sin las marcas que no guardan cambios, y la respuesta es la de la herramienta.' );
	$fresh( 61, 'publish' );
	$error  = new WP_Error( 'rest_cannot_publish', 'no' );
	$result = call_user_func( $wrapped['execute_callback'], array( 'post_id' => 61, 'fail' => $error ) );
	check_dp( $error === $result && $intact( 61 ), 'P4: si publish-document devuelve un error, no se toca nada.' );
	check_dp( $ability === $module->wrap_publish_ability( $ability, 'elementor/manage-elements' ) && 'x' === $module->wrap_publish_ability( 'x', 'elementor/publish-document' ), 'P4: ninguna otra herramienta se envuelve.' );

	// Restaurar una revisión (`wp_restore_post_revision`, después de la copia del núcleo).
	$fresh( 62, 'publish' );
	$module->settle_after_restore( 62 );
	check_dp( $settled( 62 ), 'P4: tras restaurar una revisión en un documento publicado, igual.' );
	$fresh( 63, 'draft' );
	$module->settle_after_restore( 63 );
	check_dp( $intact( 63 ), 'P4: en un borrador las marcas se quedan (sigue siendo un borrador).' );

	// El documento pasa a verse en el sitio sin el editor.
	$fresh( 64, 'publish' );
	$module->settle_on_publish( 'publish', 'draft', $GLOBALS['dp']['posts'][64] );
	check_dp( $settled( 64 ), 'P4: al publicar desde WordPress un borrador guardado en el editor, igual.' );
	$fresh( 65, 'private' );
	$module->settle_on_publish( 'private', 'future', $GLOBALS['dp']['posts'][65] );
	check_dp( $settled( 65 ), 'P4: también al pasar a privado.' );
	$fresh( 66, 'publish' );
	$module->settle_on_publish( 'publish', 'publish', $GLOBALS['dp']['posts'][66] );
	check_dp( $intact( 66 ), 'P4: sin cambio de estado, nada.' );
	$fresh( 67, 'draft' );
	$module->settle_on_publish( 'draft', 'publish', $GLOBALS['dp']['posts'][67] );
	check_dp( $intact( 67 ), 'P4: al pasar a borrador, nada.' );
	$fresh( 68, 'publish', 'revision' );
	$module->settle_on_publish( 'publish', 'inherit', $GLOBALS['dp']['posts'][68] );
	check_dp( $intact( 68 ), 'P4: una revisión nunca se toca.' );
	$fresh( 69, 'publish' );
	$context( true, array( 'action' => 'save_builder', 'data' => array( 'status' => 'publish' ) ) );
	$module->settle_on_publish( 'publish', 'draft', $GLOBALS['dp']['posts'][69] );
	check_dp( $intact( 69 ), 'P4: en el guardado del editor no corre (el editor escribe el contenido después).' );
	$context( false );
	$GLOBALS['dp']['edit'] = true;
	$module->settle_on_publish( 'publish', 'draft', $GLOBALS['dp']['posts'][69] );
	check_dp( $intact( 69 ), 'P4: ni en una petición del editor.' );
	$GLOBALS['dp']['edit'] = false;

	// P5. El módulo engancha los tres caminos.
	$source = (string) file_get_contents( $dir . 'module.php' );
	check_dp( str_contains( $source, "add_filter( 'wp_register_ability_args', [ \$this, 'wrap_publish_ability' ], 10, 2 );" ), 'P5: el módulo envuelve publish-document (antes que los envoltorios del MCP propio, que quedan por fuera).' );
	check_dp( str_contains( $source, "add_action( 'wp_restore_post_revision', [ \$this, 'settle_after_restore' ], 20, 1 );" ), 'P5: el módulo corre tras la copia del núcleo al restaurar una revisión (prioridad 20).' );
	check_dp( str_contains( $source, "add_action( 'transition_post_status', [ \$this, 'settle_on_publish' ], 20, 3 );" ), 'P5: el módulo corre al cambiar el estado de una entrada.' );
	check_dp( 'elementor/publish-document' === Module::PUBLISH_ABILITY, 'P5: el nombre de la herramienta es el del núcleo.' );
	$core = (string) file_get_contents( __DIR__ . '/../digitalisimo-elements/elementor/modules/mcp/abilities/publish-document-ability.php' );
	check_dp( str_contains( $core, "return 'elementor/publish-document';" ) && str_contains( $core, 'Revisions_Manager::restore_revision( $main_id, $autosave_post->ID );' ) && str_contains( $core, "'post_id' => (int) \$document->get_main_id()," ), 'P5: publish-document del núcleo sigue promoviendo con restore_revision() y respondiendo con post_id.' );
	$revisions = (string) file_get_contents( __DIR__ . '/../digitalisimo-elements/elementor/modules/history/revisions-manager.php' );
	check_dp( str_contains( $revisions, "add_action( 'wp_restore_post_revision', [ __CLASS__, 'restore_revision' ], 10, 2 );" ), 'P5: el núcleo copia las metas de la revisión en wp_restore_post_revision con prioridad 10.' );

	if ( $GLOBALS['dp_failures'] ) {
		echo count( $GLOBALS['dp_failures'] ) . " fallas en la marca draft de los widgets globales al publicar.\n";
		exit( 1 );
	}
	echo "OK: marca draft de los widgets globales: un guardado fuera del editor conserva la instancia global, la marca que no guarda cambios se quita al publicar sin el editor (publish-document, restaurar revisión, cambio de estado) y el editor guarda y recibe lo mismo.\n";
}
