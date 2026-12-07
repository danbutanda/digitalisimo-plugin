<?php
/**
 * Widget global en el editor (bug de producción, 2026-12-06: un widget global que trajo «Migrar» salía «bloqueado» y
 * no se podía editar). Pasa con el widget global de PRO (`global`) y con el propio (`digitalisimo-global`):
 * - lo que recibe el editor (`get_raw_data( true )`, lo que pide `Document::get_elements_raw_data( …, true )`) es el
 *   elemento de su plantilla: su tipo y sus ajustes, con el `templateID`. Antes llegaba con el tipo global, que no tiene
 *   controles propios: «Editar» abría sólo «Avanzado» y «Desvincular» no tenía qué copiar;
 * - lo que se guarda (`get_raw_data()` sin HTML, el de `get_data_for_save()`) sigue siendo global, con su tipo y su
 *   plantilla, y ahora dice qué widget es (`originalWidgetType`, H1): antes el primer guardado lo perdía y la huérfana ya no
 *   se podía convertir;
 * - la plantilla manda también en el estilo (H3): la instancia toma sus ajustes al pintar y al generar el CSS, y al
 *   actualizarla se invalida el CSS de todas las páginas que la usan; abrir y publicar sin tocar deja la copia con los
 *   ajustes de la plantilla y no cambia lo que se ve (H4);
 * - la instancia cuya plantilla no carga no desaparece del editor ni al guardar (tampoco fuera del editor, H5), llega
 *   marcada con el motivo (no existe, papelera, widget apagado, sin permiso: H2) y en el sitio, sin plantilla o con ella
 *   en la papelera, sigue sin pintarse, como en PRO; una plantilla privada sólo se lee con permiso;
 * - en el editor, una plantilla que existe pero no está publicada (o tiene contraseña) no sale como «ya no existe»: se
 *   lee aunque el núcleo quite `edit_post` en post.php, se edita y el panel ofrece «Publicar plantilla» (GNOPUB);
 * - el panel sale en español y sin nombres de terceros, con la salida para cada caso, y su script se encola en el editor.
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
	function apply_filters( $hook, $value ) { return $GLOBALS['gw']['filters'][ $hook ] ?? $value; }
	// Cada falla se anota y la prueba sigue (así se ven todas); la línea final dice si todo cuadra.
	function check_gw( $ok, $message ) { if ( ! $ok ) { $GLOBALS['gw_failures'][] = $message; echo 'FALLA: ' . $message . "\n"; } }
	$GLOBALS['gw_failures'] = array();
	$GLOBALS['gw'] = array( 'templates' => array(), 'posts' => array(), 'action' => null, 'edit_mode' => false, 'caps' => array(), 'meta' => array(), 'saving' => false, 'filters' => array(), 'post_types' => array(), 'queries' => 0, 'updated' => array() );
	// Las entradas de prueba: las que están en `tpl_types` son plantillas de la biblioteca (`elementor_library`) de ese
	// tipo; las demás, páginas. Cada sitio de una red tiene sus metadatos (`gw_meta()`, sitio 1 en `meta`).
	$GLOBALS['gw']['tpl_types'] = array( 243045 => 'widget', 555 => 'widget', 556 => 'widget', 600 => 'widget', 700 => 'widget', 800 => 'widget', 801 => 'widget', 802 => 'widget' );
	$GLOBALS['gw']['blog']      = 1;
	$GLOBALS['gw']['blog_stack'] = array();
	function get_post( $id ) {
		$post = $GLOBALS['gw']['posts'][ (int) $id ] ?? null;
		if ( is_object( $post ) && ! isset( $post->post_type ) ) {
			$post->post_type = isset( $GLOBALS['gw']['tpl_types'][ (int) $id ] ) ? 'elementor_library' : 'page';
		}
		return $post;
	}
	function get_post_status( $id ) { $post = get_post( $id ); return is_object( $post ) ? $post->post_status : false; }
	function current_time( $type, $gmt = 0 ) { return gmdate( 'Y-m-d H:i:s' ); }
	function &gw_meta() {
		$blog = (int) $GLOBALS['gw']['blog'];
		if ( 1 === $blog ) {
			return $GLOBALS['gw']['meta'];
		}
		if ( ! isset( $GLOBALS['gw']['meta_b'][ $blog ] ) ) {
			$GLOBALS['gw']['meta_b'][ $blog ] = array();
		}
		return $GLOBALS['gw']['meta_b'][ $blog ];
	}
	function get_current_blog_id() { return (int) $GLOBALS['gw']['blog']; }
	function switch_to_blog( $id ) { $GLOBALS['gw']['blog_stack'][] = $GLOBALS['gw']['blog']; $GLOBALS['gw']['blog'] = (int) $id; $GLOBALS['gw']['switches'][] = (int) $id; return true; }
	function restore_current_blog() { $GLOBALS['gw']['blog'] = array_pop( $GLOBALS['gw']['blog_stack'] ) ?? 1; return true; }
	function ms_is_switched() { return ! empty( $GLOBALS['gw']['blog_stack'] ); }
	function get_site( $id = null ) { return in_array( (int) $id, $GLOBALS['gw']['sites'] ?? array( 1 ), true ) ? (object) array( 'blog_id' => (int) $id ) : null; }
	function current_user_can( $cap, ...$args ) { return in_array( $cap . ( $args ? ':' . $args[0] : '' ), $GLOBALS['gw']['caps'], true ); }
	// `map_meta_cap()`: editar la plantilla N pide la capacidad primitiva `edit_tpl_N` (en post.php del editor, el núcleo
	// pone `edit_post` en falso para las plantillas de widget, documentos «no editables»: la primitiva no se toca).
	function get_current_user_id() { return 1; }
	function map_meta_cap( $cap, $user_id, ...$args ) { return array( ( 'edit_post' === $cap ? 'edit_tpl_' : $cap . '_' ) . (int) ( $args[0] ?? 0 ) ); }
	// Como WordPress: publicar una entrada con fecha futura la deja programada (`future`), salvo que se cambie la fecha
	// (`edit_date`); `force_status` imita un filtro que deja otro estado.
	function wp_update_post( $postarr ) {
		$GLOBALS['gw']['updated'][] = $postarr;
		$post = $GLOBALS['gw']['posts'][ (int) $postarr['ID'] ] ?? null;
		if ( ! is_object( $post ) ) {
			return 0;
		}
		if ( ! empty( $postarr['edit_date'] ) && isset( $postarr['post_date'] ) ) {
			$post->post_date = $postarr['post_date'];
		}
		$status = $postarr['post_status'] ?? $post->post_status;
		if ( 'publish' === $status && isset( $post->post_date ) && strtotime( $post->post_date ) > time() + 60 ) {
			$status = 'future';
		}
		$post->post_status = $GLOBALS['gw']['force_status'] ?? $status;
		return (int) $postarr['ID'];
	}
	function admin_url( $path = '' ) { return 'http://sitio.test/wp-admin/' . $path; }
	function wp_create_nonce( $action ) { return 'n-' . $action; }
	function get_post_meta( $id, $key = '', $single = false ) {
		$meta = &gw_meta();
		$v    = $meta[ (int) $id ][ $key ] ?? ( '_elementor_template_type' === $key && 1 === (int) $GLOBALS['gw']['blog'] ? ( $GLOBALS['gw']['tpl_types'][ (int) $id ] ?? '' ) : '' );
		return $single ? $v : array( $v );
	}
	function update_post_meta( $id, $key, $value ) { $meta = &gw_meta(); $meta[ (int) $id ][ $key ] = $value; return true; }
	function delete_post_meta( $id, $key ) { $meta = &gw_meta(); unset( $meta[ (int) $id ][ $key ] ); return true; }
	// `$wpdb` mínimo: la búsqueda de páginas que usan una plantilla (`LIKE` sobre `_elementor_data`).
	$GLOBALS['wpdb'] = new class() {
		public $postmeta = 'wp_postmeta';
		public $posts    = 'wp_posts';
		public function esc_like( $t ) { return addcslashes( $t, '_%\\' ); }
		public function prepare( $sql, ...$args ) { return array( $sql, $args ); }
		public function get_col( $query ) {
			list( $sql, $args ) = $query;
			++$GLOBALS['gw']['queries'];
			$key   = array_shift( $args );
			$found = array();
			foreach ( gw_meta() as $post_id => $meta ) {
				if ( false !== strpos( $sql, "post_type <> 'revision'" ) && 'revision' === ( $GLOBALS['gw']['post_types'][ $post_id ] ?? '' ) ) {
					continue;
				}
				foreach ( $args as $like ) {
					$needle = stripcslashes( trim( $like, '%' ) );
					if ( isset( $meta[ $key ] ) && false !== strpos( (string) $meta[ $key ], $needle ) ) {
						$found[] = (string) $post_id;
						break;
					}
				}
			}
			return $found;
		}
	};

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
				$id   = (int) $args['template_id'];
				$post = $GLOBALS['gw']['posts'][ $id ] ?? null;
				// Como `Source_Local::is_allowed_to_read_template()`: publicada y sin contraseña, o `edit_post` (que el
				// núcleo quita en post.php a las plantillas de widget) o lo que diga su filtro.
				if ( $post && ! ( 'publish' === $post->post_status && '' === (string) $post->post_password ) ) {
					$allowed = current_user_can( 'edit_post', $id );
					if ( isset( $GLOBALS['gw']['mod'] ) ) {
						$allowed = $GLOBALS['gw']['mod']->allow_reading_widget_template( $allowed, $args );
					}
					if ( ! $allowed ) {
						return new \WP_Error( 'template_error', 'You do not have permission to access this template.' );
					}
				}
				$content = $GLOBALS['gw']['templates'][ $id ] ?? null;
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
		// Como `DB::iterate_data()`: recorre los elementos y sus hijos con la función.
		'db'                => new class() {
			public function iterate_data( $data, $callback ) {
				foreach ( $data as $k => $el ) {
					$el = $callback( $el );
					if ( ! empty( $el['elements'] ) ) {
						$el['elements'] = $this->iterate_data( $el['elements'], $callback );
					}
					$data[ $k ] = $el;
				}
				return $data;
			}
		},
		// El documento en curso: `Document::save()` lo marca «guardando» mientras crea los elementos (también el MCP).
		'documents'         => new class() {
			public function get_current() {
				return new class() { public function is_saving() { return $GLOBALS['gw']['saving']; } };
			}
		},
	);

	$dir = __DIR__ . '/../digitalisimo-elements/modules/global-widget/';
	require $dir . 'widgets/global-widget.php';
	require $dir . 'widgets/digitalisimo-global.php';
	require $dir . 'module.php';
	use ElementorPro\Modules\GlobalWidget\Widgets\Global_Widget;
	use ElementorPro\Modules\GlobalWidget\Widgets\Digitalisimo_Global;

	$GLOBALS['gw']['templates'][243045] = array( array( 'id' => 'tpl0001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'De la plantilla' ), 'elements' => array() ) );
	$GLOBALS['gw']['posts'][243045]     = (object) array( 'ID' => 243045, 'post_status' => 'publish', 'post_password' => '' );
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
		// 2. Lo que se guarda sigue siendo global, con su tipo, su plantilla y el tipo del widget de la plantilla.
		$save = $instance( $class, $type, '0d8a978', 243045 )->get_raw_data();
		check_gw( $type === $save['widgetType'] && 243045 === $save['templateID'] && empty( $save['digiGlobalMissing'] ) && 'heading' === ( $save['originalWidgetType'] ?? null ), "$type: lo que se guarda sigue siendo global y dice qué widget es: " . json_encode( $save ) );
	}

	// 3. Plantilla inexistente: el editor la recibe marcada, con el tipo que guarda si lo sabe.
	$orphan = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'orf0001', 987654, array( 'originalWidgetType' => 'heading' ) )->get_raw_data( true );
	check_gw( ! empty( $orphan['digiGlobalMissing'] ) && 'heading' === $orphan['widgetType'] && 'Copia guardada' === $orphan['settings']['title'], 'Sin plantilla y sabiendo qué widget era: marcada y con su tipo y sus ajustes, para convertirla: ' . json_encode( $orphan ) );
	$orphan = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'orf0002', 987654 )->get_raw_data( true );
	check_gw( ! empty( $orphan['digiGlobalMissing'] ) && 'digitalisimo-global' === $orphan['widgetType'], 'Sin plantilla y sin saber qué widget era: marcada, con su tipo global: ' . json_encode( $orphan ) );

	// 4. La instancia sin plantilla sigue en el editor y en su guardado (antes se borraba al guardar); en el sitio, no.
	$mod   = ( new ReflectionClass( \ElementorPro\Modules\GlobalWidget\Module::class ) )->newInstanceWithoutConstructor();
	$child = new \Elementor\Element_Base();
	$GLOBALS['gw']['mod'] = $mod;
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

	// 6. (H1) El tipo del widget se guarda: sin él, una instancia cuya plantilla falta ya no se puede convertir.
	$save_from_editor = static function ( array $editor_element, string $stored_type ) {
		// Lo que hace el guardado: el filtro `elementor/document/save/data` (que lee del documento guardado qué instancias
		// eran del tipo propio) y luego la instancia en un documento que guarda.
		$GLOBALS['gw']['meta'][9001]['_elementor_data'] = json_encode( array( array( 'id' => $editor_element['id'], 'widgetType' => $stored_type ) ) );
		$doc  = new class() { public function get_main_id() { return 9001; } public function get_post() { return null; } };
		$mod  = ( new ReflectionClass( \ElementorPro\Modules\GlobalWidget\Module::class ) )->newInstanceWithoutConstructor();
		$data = digi_test_accessible( new ReflectionMethod( $mod, 'get_document_data' ) )->invoke( $mod, array( 'elements' => array( $editor_element ) ), $doc );
		$el   = $data['elements'][0];
		$GLOBALS['gw']['saving'] = true;
		$class = 'digitalisimo-global' === $stored_type ? Digitalisimo_Global::class : Global_Widget::class;
		$out   = ( new $class( $el, array() ) )->get_raw_data();
		$GLOBALS['gw']['saving'] = false;
		return $out;
	};
	$orphan_saved = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'orf0001', 987654, array( 'originalWidgetType' => 'heading' ) )->get_raw_data();
	check_gw( 'heading' === ( $orphan_saved['originalWidgetType'] ?? null ) && 'digitalisimo-global' === $orphan_saved['widgetType'], 'H1: la huérfana que sabe qué widget era lo sigue sabiendo al guardarse: ' . json_encode( $orphan_saved ) );
	$editor_el = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'orf0001', 987654, array( 'originalWidgetType' => 'heading' ) )->get_raw_data( true );
	$round     = $save_from_editor( $editor_el, 'digitalisimo-global' );
	$reloaded  = ( new Digitalisimo_Global( $round, array() ) )->get_raw_data( true );
	check_gw( 'heading' === ( $round['originalWidgetType'] ?? null ) && 'heading' === $reloaded['widgetType'] && ! empty( $reloaded['digiGlobalMissing'] ), 'H1: tras abrir y guardar desde el editor, la huérfana se puede convertir otra vez: ' . json_encode( array( $round, $reloaded ) ) );

	// 7. (H2) Tres estados distintos cuando la plantilla no carga; en la papelera, con enlace para restaurarla.
	$GLOBALS['gw']['templates'][555] = array( array( 'id' => 'tpl0555', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'En la papelera' ), 'elements' => array() ) );
	$GLOBALS['gw']['posts'][555]     = (object) array( 'ID' => 555, 'post_status' => 'trash', 'post_password' => '' );
	$GLOBALS['gw']['templates'][556] = array( array( 'id' => 'tpl0556', 'elType' => 'widget', 'widgetType' => 'widget-de-plugin-apagado', 'settings' => array( 'title' => 'De un plugin apagado' ), 'elements' => array() ) );
	$GLOBALS['gw']['posts'][556]     = (object) array( 'ID' => 556, 'post_status' => 'publish', 'post_password' => '' );
	$GLOBALS['gw']['caps'] = array( 'delete_post:555' );
	$trash = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'tra0001', 555, array( 'originalWidgetType' => 'heading' ) )->get_raw_data( true );
	check_gw( 'trash' === ( $trash['digiGlobalState'] ?? null ) && ! empty( $trash['digiGlobalMissing'] ) && 'Copia guardada' === $trash['settings']['title'] && 'http://sitio.test/wp-admin/post.php?post=555&action=untrash&_wpnonce=n-untrash-post_555' === ( $trash['digiGlobalRestoreUrl'] ?? '' ), 'H2: plantilla en la papelera: estado «trash», con lo guardado y el enlace para restaurarla: ' . json_encode( $trash ) );
	$GLOBALS['gw']['caps'] = array();
	$trash = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'tra0001', 555 )->get_raw_data( true );
	check_gw( 'trash' === ( $trash['digiGlobalState'] ?? null ) && empty( $trash['digiGlobalRestoreUrl'] ), 'H2: sin permiso para restaurarla, sin enlace: ' . json_encode( $trash ) );
	$unavailable = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'unr0001', 556 )->get_raw_data( true );
	check_gw( 'unavailable' === ( $unavailable['digiGlobalState'] ?? null ) && 'Copia guardada' === $unavailable['settings']['title'], 'H2: plantilla que existe con un widget que no está activo: estado «unavailable»: ' . json_encode( $unavailable ) );
	$missing = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'orf0003', 987654 )->get_raw_data( true );
	check_gw( 'missing' === ( $missing['digiGlobalState'] ?? null ), 'H2: plantilla que no existe: estado «missing»: ' . json_encode( $missing ) );
	// En la papelera y con el widget apagado, guardar deja la instancia intacta (tipo, plantilla, ajustes y tipo original).
	foreach ( array( array( 555, 'tra0002', 'heading' ), array( 556, 'unr0002', 'widget-de-plugin-apagado' ) ) as list( $tpl, $iid, $orig ) ) {
		$stored    = array( 'id' => $iid, 'elType' => 'widget', 'widgetType' => 'digitalisimo-global', 'templateID' => $tpl, 'originalWidgetType' => 'heading', 'settings' => array( 'title' => 'Copia guardada', 'header_size' => 'h3' ), 'elements' => array() );
		$editor_el = ( new Digitalisimo_Global( $stored, array() ) )->get_raw_data( true );
		unset( $editor_el['digiGlobalMissing'], $editor_el['digiGlobalState'], $editor_el['digiGlobalRestoreUrl'] );
		$saved_el = $save_from_editor( $editor_el, 'digitalisimo-global' );
		check_gw( 'digitalisimo-global' === $saved_el['widgetType'] && $tpl === $saved_el['templateID'] && array( 'title' => 'Copia guardada', 'header_size' => 'h3' ) === $saved_el['settings'] && in_array( $saved_el['originalWidgetType'] ?? null, array( 'heading', $orig ), true ), "H2: plantilla $tpl: guardar desde el editor deja la instancia intacta: " . json_encode( $saved_el ) );
	}

	// «Restaurar» devuelve la plantilla de widget a como estaba (WordPress la dejaría en borrador y no se vería en el sitio).
	$GLOBALS['gw']['meta'][555]['_elementor_template_type'] = 'widget';
	check_gw( 'publish' === $mod->keep_status_on_untrash( 'draft', 555, 'publish' ) && 'draft' === $mod->keep_status_on_untrash( 'draft', 9001, 'publish' ), 'H2: restaurar la plantilla de widget la deja publicada como estaba (y no toca otras entradas).' );

	// 8. (H3) La plantilla manda también en el estilo: la instancia toma sus ajustes al pintar y al generar el CSS de la
	// página, aunque la copia guardada en esa página sea vieja (otra página editó el global y ésta no se abrió).
	$GLOBALS['gw']['templates'][600] = array( array( 'id' => 'tpl0600', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Editado en B', 'title_color' => '#0000FF', 'align' => 'center' ), 'elements' => array() ) );
	$GLOBALS['gw']['posts'][600]     = (object) array( 'ID' => 600, 'post_status' => 'publish', 'post_password' => '' );
	$old_copy = array( 'title' => 'Copia vieja', 'title_color' => '#FF0000', 'align' => 'right', '_css_classes' => 'clase-vieja' );
	foreach ( array( array( Global_Widget::class, 'global' ), array( Digitalisimo_Global::class, 'digitalisimo-global' ) ) as list( $class, $type ) ) {
		$c = $instance( $class, $type, 'c1glob1', 600, array( 'settings' => $old_copy ) );
		check_gw( '#0000FF' === $c->get_settings( 'title_color' ) && 'center' === $c->get_settings( 'align' ) && null === $c->get_settings( '_css_classes' ) && 'Editado en B' === $c->get_settings( 'title' ), "H3 $type: en la página C (sin abrir) el estilo y las clases salen de la plantilla, no de la copia vieja: " . json_encode( $c->get_settings() ) );
	}
	// Mientras se guarda (editor o MCP), la instancia conserva lo que llega: es lo que tenía el editor.
	$GLOBALS['gw']['saving'] = true;
	$c = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'c1glob1', 600, array( 'settings' => $old_copy ) );
	$GLOBALS['gw']['saving'] = false;
	check_gw( '#FF0000' === $c->get_settings( 'title_color' ), 'H3: al guardar se guarda lo que llegó (no se pisa con la plantilla a medio guardar): ' . json_encode( $c->get_settings() ) );
	// Al actualizar la plantilla se invalida el CSS de todas las páginas que la usan, también de las que no pasaron por el
	// editor (las dejó «Migrar», un kit o el MCP: no están en el índice de PRO).
	$GLOBALS['gw']['meta'] = array(
		71 => array( '_elementor_data' => '[{"id":"b1","widgetType":"global","templateID":600,"settings":[]}]', '_elementor_css' => array( 'status' => 'file' ), '_elementor_element_cache' => 'x' ),
		72 => array( '_elementor_data' => '[{"id":"c1","widgetType":"digitalisimo-global","templateID":"600","settings":[]}]', '_elementor_css' => array( 'status' => 'file' ) ),
		73 => array( '_elementor_data' => '[{"id":"d1","widgetType":"global","templateID":6001,"settings":[]}]', '_elementor_css' => array( 'status' => 'file' ) ),
		74 => array( '_elementor_data' => '[]', '_elementor_css' => array( 'status' => 'file' ) ),
		600 => array( \ElementorPro\Modules\GlobalWidget\Module::INCLUDED_POSTS_LIST_META_KEY => array( 74 => true ) ),
	);
	$mod->on_template_update( 600, array( 'type' => 'widget' ) );
	$mod->flush_pending_invalidations(); // Lo que hace `shutdown` al final de la petición.
	$meta = $GLOBALS['gw']['meta'];
	check_gw( ! isset( $meta[71]['_elementor_css'] ) && ! isset( $meta[72]['_elementor_css'] ) && ! isset( $meta[74]['_elementor_css'] ) && ! isset( $meta[71]['_elementor_element_cache'] ) && isset( $meta[73]['_elementor_css'] ), 'H3: actualizar la plantilla invalida el CSS de todas las páginas que la usan (y sólo de ésas): ' . json_encode( $meta ) );

	// 9. (H4) Ida y vuelta: abrir en el editor y guardar sin tocar no cambia lo que se ve; la copia queda con los ajustes
	// de la plantilla (la fuente).
	$stored    = array( 'id' => 'c1glob1', 'elType' => 'widget', 'widgetType' => 'digitalisimo-global', 'templateID' => 600, 'settings' => $old_copy, 'elements' => array() );
	$before    = ( new Digitalisimo_Global( $stored, array() ) )->get_settings();
	$saved_el  = $save_from_editor( ( new Digitalisimo_Global( $stored, array() ) )->get_raw_data( true ), 'digitalisimo-global' );
	$after     = ( new Digitalisimo_Global( $saved_el, array() ) )->get_settings();
	check_gw( $before === $after && $GLOBALS['gw']['templates'][600][0]['settings'] === $saved_el['settings'] && 'digitalisimo-global' === $saved_el['widgetType'], 'H4: guardar sin tocar: lo público no cambia y la copia queda con los ajustes de la plantilla: ' . json_encode( array( $before, $after, $saved_el ) ) );

	// 10. (H5) Fuera del editor (`Document::save()` del MCP) la instancia sin plantilla tampoco se borra.
	$GLOBALS['gw']['saving'] = true;
	check_gw( $child === $mod->get_element_child_type( $child, array( 'templateID' => 987654 ) ), 'H5: al guardar fuera del editor (MCP), la instancia sin plantilla se conserva.' );
	check_gw( $child === $mod->get_element_child_type( $child, array( 'templateID' => 555 ) ), 'H5: y la de una plantilla en la papelera, también.' );
	$GLOBALS['gw']['saving'] = false;
	check_gw( false === $mod->get_element_child_type( $child, array( 'templateID' => 555 ) ), 'En el sitio, con la plantilla en la papelera no se pinta (como PRO).' );

	// 11. Una plantilla privada o en borrador sólo carga para quien puede leerla: quien edita una página no lee una
	// plantilla ajena poniendo su templateID.
	$GLOBALS['gw']['templates'][700] = array( array( 'id' => 'tpl0700', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Secreto' ), 'elements' => array() ) );
	$GLOBALS['gw']['posts'][700]     = (object) array( 'ID' => 700, 'post_status' => 'private', 'post_password' => '' );
	$GLOBALS['gw']['meta'][700]['_elementor_template_type'] = 'widget';
	$GLOBALS['gw']['caps'] = array();
	$GLOBALS['gw']['edit_mode'] = true; // Lo que recibe el editor.
	$private = $instance( Global_Widget::class, 'global', 'prv0001', 700 )->get_raw_data( true );
	check_gw( 'forbidden' === ( $private['digiGlobalState'] ?? null ) && 'Secreto' !== ( $private['settings']['title'] ?? null ), 'Plantilla privada sin permiso: no se leen sus ajustes: ' . json_encode( $private ) );
	$GLOBALS['gw']['caps'] = array( 'read_post:700' );
	$private = $instance( Global_Widget::class, 'global', 'prv0001', 700 )->get_raw_data( true );
	check_gw( empty( $private['digiGlobalMissing'] ) && 'Secreto' === $private['settings']['title'], 'Plantilla privada con permiso de lectura: en el editor carga: ' . json_encode( $private ) );
	$GLOBALS['gw']['edit_mode'] = false;
	$GLOBALS['gw']['caps'] = array();

	// 12. (N1) Fuera del editor y del guardado, una plantilla que no es pública (borrador, privada o con contraseña) no
	// se pinta para nadie: ni el contenido de la plantilla ni la copia guardada en la página. Así la caché de elementos,
	// que comparten todos, nunca guarda lo que vio alguien con permisos.
	$GLOBALS['gw']['templates'][800] = array( array( 'id' => 'tpl0800', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Plantilla draft' ), 'elements' => array() ) );
	$GLOBALS['gw']['posts'][800]     = (object) array( 'ID' => 800, 'post_status' => 'draft', 'post_password' => '' );
	$GLOBALS['gw']['templates'][801] = array( array( 'id' => 'tpl0801', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Plantilla privada' ), 'elements' => array() ) );
	$GLOBALS['gw']['posts'][801]     = (object) array( 'ID' => 801, 'post_status' => 'private', 'post_password' => '' );
	$GLOBALS['gw']['templates'][802] = array( array( 'id' => 'tpl0802', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Plantilla con clave' ), 'elements' => array() ) );
	$GLOBALS['gw']['posts'][802]     = (object) array( 'ID' => 802, 'post_status' => 'publish', 'post_password' => 'secreto' );
	$render = static function ( $widget ) { ob_start(); $widget->render_content(); return (string) ob_get_clean(); };
	foreach ( array( 800, 801, 802 ) as $tpl ) {
		foreach ( array( array(), array( 'read_post:' . $tpl, 'edit_post:' . $tpl ) ) as $caps ) {
			$GLOBALS['gw']['caps'] = $caps;
			$who = $caps ? 'con permisos' : 'anónimo';
			check_gw( false === $mod->get_element_child_type( $child, array( 'templateID' => $tpl ) ), "N1: plantilla $tpl no pública, en el sitio ($who): no se pinta." );
			// La instancia que llega por el código corto de la caché de elementos (sin pasar por el filtro de hijos).
			$html = $render( $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'h2sav02', $tpl, array( 'originalWidgetType' => 'heading', 'settings' => array( 'title' => 'Copia vieja' ) ) ) );
			check_gw( '' === $html, "N1: plantilla $tpl no pública, por el código corto ($who): nada, ni la plantilla ni la copia: " . $html );
		}
		$GLOBALS['gw']['edit_mode'] = true;
		check_gw( $child === $mod->get_element_child_type( $child, array( 'templateID' => $tpl ) ), "N1: plantilla $tpl no pública, en el editor: la instancia sigue ahí." );
		$GLOBALS['gw']['edit_mode'] = false;
		$GLOBALS['gw']['saving'] = true;
		check_gw( $child === $mod->get_element_child_type( $child, array( 'templateID' => $tpl ) ), "N1: plantilla $tpl no pública, al guardar: no se borra." );
		$GLOBALS['gw']['saving'] = false;
	}
	$GLOBALS['gw']['caps'] = array();
	// Huérfana que sabe qué widget era, llegada por el código corto: en el sitio tampoco pinta su copia (como PRO).
	$html = $render( $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'orf0009', 987654, array( 'originalWidgetType' => 'heading' ) ) );
	check_gw( '' === $html, 'N1: sin plantilla, en el sitio, la copia no se pinta: ' . $html );
	$html = $render( $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'pub0001', 243045 ) );
	check_gw( '[pub0001:De la plantilla]' === $html, 'N1: con la plantilla publicada, se pinta: ' . $html );
	// Con la caché de elementos activa, el widget global siempre va como código corto (se resuelve para quien mira),
	// aunque el ajuste «caché del elemento» diga que se guarde lo pintado.
	$GLOBALS['gw']['filters']['elementor/element/should_render_shortcode'] = true;
	$cached = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'pub0002', 243045, array( 'settings' => array( '_element_cache' => 'no' ) ) );
	check_gw( true === digi_test_accessible( new ReflectionMethod( $cached, 'should_render_shortcode' ) )->invoke( $cached ), 'N1: con la caché de elementos, el widget global nunca guarda lo pintado.' );
	unset( $GLOBALS['gw']['filters']['elementor/element/should_render_shortcode'] );
	// Cambiar el estado de la plantilla (publicarla, pasarla a borrador) invalida lo guardado de las páginas que la usan.
	$GLOBALS['gw']['meta'] = array(
		81  => array( '_elementor_data' => '[{"id":"b1","widgetType":"global","templateID":800,"settings":[]}]', '_elementor_css' => array( 'status' => 'file' ), '_elementor_element_cache' => 'x' ),
		800 => array( '_elementor_template_type' => 'widget' ),
	);
	$mod->on_template_status_change( 'draft', 'publish', (object) array( 'ID' => 800, 'post_type' => 'elementor_library' ) );
	$mod->flush_pending_invalidations();
	check_gw( ! isset( $GLOBALS['gw']['meta'][81]['_elementor_element_cache'] ) && ! isset( $GLOBALS['gw']['meta'][81]['_elementor_css'] ), 'N1: pasar la plantilla a borrador invalida la caché de las páginas que la usan: ' . json_encode( $GLOBALS['gw']['meta'] ) );

	// 13. Rendimiento: una sola búsqueda por plantilla y petición (publicar dispara el guardado del documento y
	// `after_update_template`), y sin revisiones.
	$GLOBALS['gw']['meta'] = array(
		91  => array( '_elementor_data' => '[{"id":"b1","widgetType":"global","templateID":900,"settings":[]}]', '_elementor_css' => array( 'status' => 'file' ) ),
		92  => array( '_elementor_data' => '[{"id":"b1","widgetType":"global","templateID":900,"settings":[]}]', '_elementor_css' => array( 'status' => 'file' ) ),
	);
	$GLOBALS['gw']['post_types'] = array( 91 => 'page', 92 => 'revision' );
	$GLOBALS['gw']['queries']    = 0;
	$mod->on_template_update( 900, array( 'type' => 'widget' ) );
	$mod->on_template_update( 900, array( 'type' => 'widget' ) );
	$mod->flush_pending_invalidations();
	check_gw( 1 === $GLOBALS['gw']['queries'] && ! isset( $GLOBALS['gw']['meta'][91]['_elementor_css'] ) && isset( $GLOBALS['gw']['meta'][92]['_elementor_css'] ), 'Rendimiento: una búsqueda por plantilla y petición, sin revisiones: ' . json_encode( array( $GLOBALS['gw']['queries'], $GLOBALS['gw']['meta'] ) ) );

	// Un lote (importar un kit crea muchas plantillas): una sola búsqueda para todas; y si la plantilla vuelve a cambiar
	// en el mismo proceso (WP-CLI), se busca otra vez.
	$GLOBALS['gw']['meta'] = array(
		93 => array( '_elementor_data' => '[{"id":"a","templateID":901},{"id":"b","templateID":903}]', '_elementor_css' => array( 'status' => 'file' ) ),
		94 => array( '_elementor_data' => '[{"id":"c","templateID":902}]', '_elementor_css' => array( 'status' => 'file' ) ),
	);
	$GLOBALS['gw']['post_types'] = array( 93 => 'page', 94 => 'page' );
	$GLOBALS['gw']['queries']    = 0;
	foreach ( array( 901, 902, 903 ) as $tpl ) {
		$mod->on_template_update( $tpl, array( 'type' => 'widget' ) );
	}
	$mod->flush_pending_invalidations();
	check_gw( 1 === $GLOBALS['gw']['queries'] && ! isset( $GLOBALS['gw']['meta'][93]['_elementor_css'] ) && ! isset( $GLOBALS['gw']['meta'][94]['_elementor_css'] ), 'Rendimiento: un lote de plantillas, una sola búsqueda: ' . json_encode( array( $GLOBALS['gw']['queries'], $GLOBALS['gw']['meta'] ) ) );
	$GLOBALS['gw']['meta'][93]['_elementor_css'] = array( 'status' => 'file' );
	$mod->on_template_update( 901, array( 'type' => 'widget' ) );
	$mod->flush_pending_invalidations();
	check_gw( 2 === $GLOBALS['gw']['queries'] && ! isset( $GLOBALS['gw']['meta'][93]['_elementor_css'] ), 'Rendimiento: la misma plantilla cambia otra vez en el mismo proceso: se vuelve a invalidar: ' . json_encode( array( $GLOBALS['gw']['queries'], $GLOBALS['gw']['meta'] ) ) );

	// 14. (GNOPUB) En el editor, una plantilla que existe pero no está publicada (borrador, pendiente, privada) o tiene
	// contraseña nunca se presenta como «ya no existe»: el núcleo niega leerla en post.php (quita `edit_post` a las
	// plantillas de widget), y antes ese error se volvía `missing` con «Convertir»/«Quitar».
	$GLOBALS['gw']['edit_mode'] = true;
	$GLOBALS['gw']['meta']      = array( 1000 => array( '_elementor_template_type' => 'widget' ), 1001 => array( '_elementor_template_type' => 'widget' ), 1002 => array( '_elementor_template_type' => 'widget' ) );
	foreach ( array( 1000 => array( 'draft', '' ), 1001 => array( 'publish', 'secreto' ), 1002 => array( 'pending', '' ) ) as $tpl => list( $status, $pass ) ) {
		$GLOBALS['gw']['templates'][ $tpl ] = array( array( 'id' => 'tpl' . $tpl, 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Plantilla ' . $status ), 'elements' => array() ) );
		$GLOBALS['gw']['posts'][ $tpl ]     = (object) array( 'ID' => $tpl, 'post_status' => $status, 'post_password' => $pass, 'post_type' => 'elementor_library' );
		$GLOBALS['gw']['tpl_types'][ $tpl ] = 'widget';
	}
	// Con permiso para editarla (la capacidad primitiva) y para publicarla: se edita y se ofrece publicarla.
	$GLOBALS['gw']['caps'] = array( 'edit_tpl_1000', 'publish_post:1000', 'edit_tpl_1001', 'publish_post:1001' );
	$draft = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'h2sav02', 1000, array( 'originalWidgetType' => 'heading', 'settings' => array( 'title' => 'Copia vieja' ) ) )->get_raw_data( true );
	check_gw( empty( $draft['digiGlobalMissing'] ) && 'heading' === $draft['widgetType'] && 'Plantilla draft' === $draft['settings']['title'] && 'unpublished' === ( $draft['digiGlobalHidden'] ?? null ) && ! empty( $draft['digiGlobalPublish']['nonce'] ) && str_contains( (string) ( $draft['digiGlobalPublish']['url'] ?? '' ), 'admin-ajax.php' ), 'GNOPUB: plantilla en borrador con permiso: se edita con sus ajustes, marcada «no publicada» y con «Publicar plantilla»: ' . json_encode( $draft ) );
	$nokind = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'h1mig01', 1000 )->get_raw_data( true );
	check_gw( empty( $nokind['digiGlobalMissing'] ) && 'heading' === $nokind['widgetType'], 'GNOPUB: también sin tipo guardado (la migrada): se edita, no «ya no existe»: ' . json_encode( $nokind ) );
	$pass = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'h4pas04', 1001 )->get_raw_data( true );
	check_gw( empty( $pass['digiGlobalMissing'] ) && 'password' === ( $pass['digiGlobalHidden'] ?? null ) && empty( $pass['digiGlobalPublish'] ), 'GNOPUB: con contraseña: se edita, marcada, sin botón de publicar (hay que quitarle la contraseña): ' . json_encode( $pass ) );
	// Sin permiso para publicarla: se edita, sin el botón.
	$GLOBALS['gw']['caps'] = array( 'edit_tpl_1000' );
	$draft = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'h2sav02', 1000 )->get_raw_data( true );
	check_gw( empty( $draft['digiGlobalMissing'] ) && 'unpublished' === ( $draft['digiGlobalHidden'] ?? null ) && empty( $draft['digiGlobalPublish'] ), 'GNOPUB: sin permiso para publicar, sin botón: ' . json_encode( $draft ) );
	// Sin permiso para leerla: «sin permiso», nunca «ya no existe».
	$GLOBALS['gw']['caps'] = array();
	foreach ( array( 1000, 1001, 1002 ) as $tpl ) {
		$none = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'h5x', $tpl, array( 'originalWidgetType' => 'heading' ) )->get_raw_data( true );
		check_gw( ! empty( $none['digiGlobalMissing'] ) && in_array( $none['digiGlobalState'] ?? null, array( 'forbidden', 'unpublished' ), true ), "GNOPUB: plantilla $tpl sin permiso para leerla: no dice «ya no existe»: " . json_encode( $none ) );
	}
	// Si leerla falla aunque exista y no esté en la papelera, tampoco es «missing».
	$GLOBALS['gw']['templates'][1003] = array();
	$GLOBALS['gw']['posts'][1003]     = (object) array( 'ID' => 1003, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'elementor_library' );
	$GLOBALS['gw']['tpl_types'][1003] = 'widget';
	$broken = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'h6x', 1003, array( 'originalWidgetType' => 'heading' ) )->get_raw_data( true );
	check_gw( 'broken' === ( $broken['digiGlobalState'] ?? null ), 'GNOPUB: existe pero no se puede leer (vacía o dañada): estado «broken», no «missing»: ' . json_encode( $broken ) );
	$GLOBALS['gw']['edit_mode'] = false;
	// En el sitio sigue sin pintarse (N1), aunque quien mira pueda editarla.
	$GLOBALS['gw']['caps'] = array( 'edit_tpl_1000' );
	ob_start();
	$instance( Digitalisimo_Global::class, 'digitalisimo-global', 'h2sav02', 1000, array( 'originalWidgetType' => 'heading' ) )->render_content();
	check_gw( '' === ob_get_clean(), 'GNOPUB: en el sitio, la plantilla en borrador sigue sin pintarse.' );
	// «Publicar plantilla»: sólo una plantilla de widget, sin contraseña, fuera de la papelera y con `publish_post`.
	$GLOBALS['gw']['caps']    = array( 'publish_post:1000', 'edit_tpl_1000', 'publish_post:1001', 'edit_tpl_1001' );
	$GLOBALS['gw']['updated'] = array();
	check_gw( false === $mod->publish_template( 1001 ) && false === $mod->publish_template( 1002 ) && false === $mod->publish_template( 243045 ) && array() === $GLOBALS['gw']['updated'], 'GNOPUB: no publica con contraseña, sin permiso ni lo que no es una plantilla de widget.' );
	check_gw( true === $mod->publish_template( 1000 ) && 'publish' === $GLOBALS['gw']['posts'][1000]->post_status, 'GNOPUB: «Publicar plantilla» la publica: ' . json_encode( $GLOBALS['gw']['updated'] ) );
	$GLOBALS['gw']['caps'] = array();
	check_gw( str_contains( (string) file_get_contents( $dir . 'module.php' ), "'elementor/template-library/is_allowed_to_read_template'" ) && str_contains( (string) file_get_contents( $dir . 'module.php' ), "'wp_ajax_digitalisimo_global_publish'" ), 'GNOPUB: el módulo engancha el filtro de lectura y la acción de publicar.' );

	// 15. Revisión de GNOPUB.
	// H1: publicar pide poder editar esa plantilla (sus capacidades primitivas), no sólo `publish_post` (que con roles
	// a la medida es `publish_posts`, sin mirar de quién es): quien sólo puede leer una privada ajena no la publica.
	$GLOBALS['gw']['edit_mode'] = true;
	foreach ( array( 1010 => 'private', 1011 => 'draft', 1012 => 'draft' ) as $tpl => $status ) {
		$GLOBALS['gw']['templates'][ $tpl ] = array( array( 'id' => 'tpl' . $tpl, 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Plantilla ' . $tpl ), 'elements' => array() ) );
		$GLOBALS['gw']['posts'][ $tpl ]     = (object) array( 'ID' => $tpl, 'post_status' => $status, 'post_password' => '', 'post_type' => 'elementor_library', 'post_date' => '2026-01-01 10:00:00' );
		$GLOBALS['gw']['tpl_types'][ $tpl ] = 'widget';
	}
	$GLOBALS['gw']['caps']    = array( 'read_post:1010', 'publish_post:1010' );
	$GLOBALS['gw']['updated'] = array();
	$foreign_private = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'r1x', 1010, array( 'originalWidgetType' => 'heading' ) )->get_raw_data( true );
	check_gw( empty( $foreign_private['digiGlobalMissing'] ) && 'unpublished' === ( $foreign_private['digiGlobalHidden'] ?? null ) && empty( $foreign_private['digiGlobalPublish'] ), 'H1: puede leer la privada ajena y publicar entradas, pero no editarla: sin «Publicar plantilla»: ' . json_encode( $foreign_private ) );
	check_gw( false === $mod->publish_template( 1010 ) && 'private' === $GLOBALS['gw']['posts'][1010]->post_status && array() === $GLOBALS['gw']['updated'], 'H1: y la acción tampoco la publica: ' . json_encode( $GLOBALS['gw']['updated'] ) );
	$GLOBALS['gw']['caps'] = array( 'edit_tpl_1010', 'publish_post:1010' );
	$own_private = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'r1x', 1010, array( 'originalWidgetType' => 'heading' ) )->get_raw_data( true );
	check_gw( ! empty( $own_private['digiGlobalPublish'] ) && true === $mod->publish_template( 1010 ) && 'publish' === get_post_status( 1010 ), 'H1: quien puede editarla y publicar, sí: ' . json_encode( $own_private ) );

	// H2: una plantilla con fecha futura quedaría «programada» (`future`) y el panel diría que ya vuelve a verse:
	// se publica con la fecha de ahora, y si aun así no queda publicada, la acción responde error.
	$GLOBALS['gw']['posts'][1011]->post_date = gmdate( 'Y-m-d H:i:s', time() + 30 * 86400 );
	$GLOBALS['gw']['caps'] = array( 'edit_tpl_1011', 'publish_post:1011', 'edit_tpl_1012', 'publish_post:1012' );
	check_gw( true === $mod->publish_template( 1011 ) && 'publish' === get_post_status( 1011 ) && strtotime( $GLOBALS['gw']['posts'][1011]->post_date ) <= time() + 60, 'H2: con fecha futura, «Publicar» la deja publicada ya, no programada: ' . json_encode( array( get_post_status( 1011 ), $GLOBALS['gw']['posts'][1011]->post_date ) ) );
	$GLOBALS['gw']['force_status'] = 'pending';
	check_gw( false === $mod->publish_template( 1012 ), 'H2: si después de publicar no quedó publicada, responde error (no «vuelve a verse»).' );
	unset( $GLOBALS['gw']['force_status'] );

	// H3: si el `templateID` apunta a una entrada que existe pero no es una plantilla de widget (choque de IDs en un sitio
	// migrado), es «ya no existe» (con «Convertir»/«Quitar»), nunca «no publicada», «papelera» ni «sin permiso», y no se
	// ofrece publicarla ni restaurarla.
	$GLOBALS['gw']['posts'][1020]       = (object) array( 'ID' => 1020, 'post_status' => 'draft', 'post_password' => '' );
	$GLOBALS['gw']['posts'][1021]       = (object) array( 'ID' => 1021, 'post_status' => 'private', 'post_password' => '', 'post_type' => 'elementor_library' );
	$GLOBALS['gw']['tpl_types'][1021]   = 'section';
	$GLOBALS['gw']['templates'][1021]   = array( array( 'id' => 'sec1021', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Sección ajena' ), 'elements' => array() ) );
	$GLOBALS['gw']['posts'][1022]       = (object) array( 'ID' => 1022, 'post_status' => 'trash', 'post_password' => '' );
	$GLOBALS['gw']['posts'][1023]       = (object) array( 'ID' => 1023, 'post_status' => 'publish', 'post_password' => '' );
	$GLOBALS['gw']['posts'][1024]       = (object) array( 'ID' => 1024, 'post_status' => 'publish', 'post_password' => 'clave' );
	$GLOBALS['gw']['caps'] = array();
	foreach ( array( 1020, 1021, 1022, 1023, 1024 ) as $tpl ) {
		$GLOBALS['gw']['caps'] = array_merge( $GLOBALS['gw']['caps'], array( 'edit_tpl_' . $tpl, 'publish_post:' . $tpl, 'delete_post:' . $tpl, 'read_post:' . $tpl ) );
	}
	foreach ( array( 1020, 1021, 1022, 1023, 1024 ) as $tpl ) {
		$foreign = $instance( Digitalisimo_Global::class, 'digitalisimo-global', 'f' . $tpl, $tpl, array( 'originalWidgetType' => 'heading' ) )->get_raw_data( true );
		check_gw( ! empty( $foreign['digiGlobalMissing'] ) && 'missing' === ( $foreign['digiGlobalState'] ?? null ) && 'heading' === $foreign['widgetType'] && 'Copia guardada' === $foreign['settings']['title'] && empty( $foreign['digiGlobalHidden'] ) && empty( $foreign['digiGlobalPublish'] ) && empty( $foreign['digiGlobalRestoreUrl'] ), "H3: templateID $tpl apunta a una entrada que no es plantilla de widget: «ya no existe», con su copia para convertirla: " . json_encode( $foreign ) );
	}
	check_gw( false === $mod->publish_template( 1020 ) && false === $mod->publish_template( 1021 ), 'H3: «Publicar» nunca publica una entrada que no es plantilla de widget.' );
	$GLOBALS['gw']['caps']      = array();
	$GLOBALS['gw']['edit_mode'] = false;

	// H4: en una red, lo que se anota en un sitio se invalida en ese sitio (al final de la petición se cambia a él), no en
	// el que esté activo al terminar.
	$GLOBALS['gw']['sites']    = array( 1, 2 );
	$GLOBALS['gw']['switches'] = array();
	$GLOBALS['gw']['meta']     = array( 95 => array( '_elementor_data' => '[{"id":"a","templateID":950}]', '_elementor_css' => array( 'status' => 'file' ) ) );
	$GLOBALS['gw']['meta_b']   = array( 2 => array( 95 => array( '_elementor_data' => '[{"id":"a","templateID":950}]', '_elementor_css' => array( 'status' => 'file' ), '_elementor_element_cache' => 'x' ) ) );
	$GLOBALS['gw']['post_types'] = array( 95 => 'page' );
	switch_to_blog( 2 );
	$mod->on_template_update( 950, array( 'type' => 'widget' ) );
	restore_current_blog();
	$mod->flush_pending_invalidations();
	check_gw( ! isset( $GLOBALS['gw']['meta_b'][2][95]['_elementor_css'] ) && ! isset( $GLOBALS['gw']['meta_b'][2][95]['_elementor_element_cache'] ) && isset( $GLOBALS['gw']['meta'][95]['_elementor_css'] ) && 1 === get_current_blog_id(), 'H4: la plantilla cambiada en el sitio 2 invalida las páginas del sitio 2, no las del sitio 1, y se vuelve al sitio en curso: ' . json_encode( array( $GLOBALS['gw']['meta'], $GLOBALS['gw']['meta_b'], get_current_blog_id() ) ) );
	// Un sitio que ya no existe al vaciar: se salta sin cambiar a él.
	$GLOBALS['gw']['switches'] = array();
	switch_to_blog( 3 );
	$mod->on_template_update( 950, array( 'type' => 'widget' ) );
	restore_current_blog();
	$mod->flush_pending_invalidations();
	check_gw( array( 3 ) === $GLOBALS['gw']['switches'] && 1 === get_current_blog_id(), 'H4: un sitio que ya no existe no se visita al vaciar: ' . json_encode( $GLOBALS['gw']['switches'] ) );
	$GLOBALS['gw']['sites'] = array( 1 );

	// H3 en el panel: nunca sin salida. Si dice que se puede convertir, está «Convertir»; si no se sabe qué widget era
	// (también con la plantilla vacía o dañada), ofrece «Quitar».
	$script = (string) @file_get_contents( $dir . 'assets/global-widget-editor.js' );
	check_gw( (bool) preg_match( "/'broken' === state && ! canConvert/", $script ) && str_contains( $script, "'missing' === state || brokenNoType" ) && str_contains( $script, 'La plantilla de este bloque existe, pero está vacía o dañada y no se puede leer, y la instancia no guarda qué widget era' ), 'H3: con la plantilla dañada y sin saber qué widget era, el panel ofrece «Quitar» y no promete convertirlo.' );

	// 5. Panel en español, sin nombres de terceros, con la salida para la plantilla inexistente; script del editor.
	$panel  = (string) file_get_contents( $dir . 'views/panel-template.php' );
	$script = (string) @file_get_contents( $dir . 'assets/global-widget-editor.js' );
	$module = (string) file_get_contents( $dir . 'module.php' );
	check_gw( ! preg_match( '/Your Global Widget|is locked|Unlink|Edit global|Elementor/', $panel ) && str_contains( $panel, 'Este widget global está bloqueado' ) && str_contains( $panel, 'Desvincular' ), 'El panel bloqueado sale en español y sin nombres de terceros.' );
	check_gw( str_contains( $panel, 'tmpl-digitalisimo-global-widget-missing' ) && str_contains( $panel, 'Convertir en widget normal' ), 'El panel tiene la salida para la plantilla inexistente (convertir en widget normal).' );
	check_gw( str_contains( $script, "'Edición global'" ) && str_contains( $script, "'Desvincular widget'" ) && str_contains( $script, 'digiGlobalMissing' ) && str_contains( $script, "set:page:globalWidget" ), 'El script del editor traduce el título y el diálogo y atiende la plantilla inexistente.' );
	check_gw( str_contains( $module, "'elementor/editor/after_enqueue_scripts', [ \$this, 'enqueue_editor_script' ]" ) && str_contains( $module, "assets/global-widget-editor.js" ), 'El módulo encola el script en el editor.' );
	check_gw( str_contains( $script, 'La plantilla de este bloque está en la papelera; restáurala y vuelve a funcionar' ) && str_contains( $script, 'El tipo de bloque no está activo; al activarlo vuelve solo' ) && str_contains( $script, 'digiGlobalState' ) && str_contains( $panel, 'digi-global-widget-restore' ), 'H2: el panel distingue la papelera (con «Restaurar») y el widget apagado.' );
	check_gw( ! preg_match( '/Elementor/', $script ), 'El script no muestra nombres de terceros.' );
	check_gw( str_contains( $script, 'Este bloque global no se muestra en el sitio porque su plantilla no está publicada; publícala para que vuelva a verse' ) && str_contains( $script, 'digiGlobalHidden' ) && str_contains( $script, 'digitalisimo_global_publish' ) && str_contains( $panel, 'Publicar plantilla' ), 'GNOPUB: el panel explica la plantilla no publicada y ofrece «Publicar plantilla».' );

	if ( $GLOBALS['gw_failures'] ) {
		echo count( $GLOBALS['gw_failures'] ) . " fallas en el widget global del editor.\n";
		exit( 1 );
	}
	echo "OK: widget global en el editor (los dos tipos), tipo guardado, estados de la plantilla, la plantilla manda en el estilo, ida y vuelta, guardado del MCP, permisos y panel en español.\n";
}
