<?php
/**
 * `elementor/get-page-structure` lee el mismo documento que editan `build-composition` y `manage-elements`
 * (`modules/digitalisimo-mcp/class-pending-read.php`, `Pending_Read`), con la herramienta real del núcleo
 * (`ability-definition.php`, `abstract-ability.php` y `get-structure-ability.php` de `digitalisimo-elements/elementor/`,
 * sin tocarlos).
 *
 * Caso real de un Asistente (2026-12-08): sobre una página publicada, `build-composition` devolvió sus
 * `root_element_ids`, `manage-elements` movió uno dentro de otro contenedor (ok) y, segundos después,
 * `get-page-structure` con esos ids dio «Elemento no encontrado en este documento.»; con el id del contenedor viejo, ok.
 * Las que escriben leen y guardan el autoguardado de la persona (`get_doc_or_auto_save()` y
 * `Document_Mutator::resolve_autosave_target()` en una publicada o privada); `get-page-structure` leía siempre la
 * `_elementor_data` de la entrada. Y `build-composition` daba como `version` la de la entrada, que no cambió.
 *
 * - R1: publicada con el autoguardado más nuevo de la persona (lo que dejan las que escriben): los ids nuevos y el
 *   movido se encuentran, el árbol entero es el del autoguardado y la respuesta lleva `pending_changes: true`.
 * - R2: sin autoguardado, con el de otra persona o con uno más viejo que la entrada: se lee la entrada, sin marca
 *   (la misma regla de las que escriben: `Utils::get_post_autosave()` de la persona en curso, sólo si es más nuevo).
 * - R3: el cambio de lectura dura sólo la herramienta (también si falla con una excepción); otras metas y otras
 *   entradas no cambian.
 * - R4: `build-composition` da la `version` del autoguardado donde quedó el cambio; en un ensayo (`dry_run`), sin
 *   autoguardado o con error, la deja como está.
 * - R5: por el proxy del editor (`/elementor/v1/mcp-proxy`, `tool: get-page-structure`) igual, y se cierra al
 *   terminar la petición o con la siguiente; otra herramienta por el proxy no cambia nada.
 * - R6: el esquema de salida declara `pending_changes` y `pending_note` (su descripción no se limita a una publicada);
 *   lo que los dobles reproducen sigue así en el núcleo incluido.
 * - R7: con la lectura del autoguardado va `pending_note`, un texto corto en español para el modelo (en una publicada:
 *   lo que ven los visitantes es la versión publicada y se publica con publish-document; en un borrador con un
 *   autoguardado más nuevo, otro texto), y `pending_changes` + `pending_note` caben en los 600 bytes que el recorte
 *   del Asistente conserva junto al árbol (`Digitalisimo_AI_Assistant_Tools::tree_data()`, que lo comprueba
 *   `tests/ia-assistant-estructura.php`, E5). Un `tool` que no es texto en el proxy no da avisos de PHP.
 *
 * Sin WordPress: dobles mínimos de ganchos con prioridad, metas (`get_metadata()` con `get_post_metadata`, como
 * `wp-includes/meta.php`), entradas y del núcleo de Elementor (`Utils::get_post_autosave()`,
 * `Utils::find_element_recursive()`, `DB::iterate_data()` y `Document::get_elements_data()` como en 4.3.5). El camino
 * real (MCP, autoguardado y publicación) se comprueba en Playground (`tests/playground/elements-mcp-pending-read.sh`).
 * Falla con el código anterior (no existe `class-pending-read.php`): R1, R4, R5, R6 y R7.
 */
namespace Elementor\MCP\Composer\Admin {
	class McpSettingsController {
		public static function is_enabled(): bool {
			return true;
		}
	}
}

namespace Elementor\Modules\Mcp\Utils {
	class Mcp_V4_Gate {
		public static function is_available( string $id ) {
			return true;
		}
	}
}

namespace Elementor\Modules\AtomicWidgets\Utils {
	class Element_Structure_Title {
		public static function resolve( $node ) {
			return null;
		}
	}
}

namespace Elementor {
	class Plugin {
		public static $instance;
	}
	class Utils {
		/** Como `includes/utils.php` 4.3.5: el autoguardado de la persona, sólo si es más nuevo que la entrada. */
		public static function get_post_autosave( $post_id, $user_id = 0 ) {
			$post = get_post( $post_id );
			foreach ( $GLOBALS['pr']['posts'] as $row ) {
				if ( 'revision' === $row->post_type && (int) $row->post_parent === (int) $post_id && 0 === strpos( $row->post_name, $post_id . '-autosave' )
					&& $row->post_modified_gmt > $post->post_modified_gmt && ( ! $user_id || (int) $row->post_author === (int) $user_id ) ) {
					return $row;
				}
			}
			return false;
		}
		/** Como `includes/utils.php` 4.3.5 (sin el filtro de hijos internos). */
		public static function find_element_recursive( $elements, $id ) {
			foreach ( $elements as $element ) {
				if ( $id === $element['id'] ) {
					return $element;
				}
				if ( ! empty( $element['elements'] ) ) {
					$found = self::find_element_recursive( $element['elements'], $id );
					if ( $found ) {
						return $found;
					}
				}
			}
			return false;
		}
	}
	/** `DB::iterate_data()` de 4.3.5. */
	class Pr_Db {
		public function iterate_data( $data_container, $callback, $args = array() ) {
			if ( isset( $data_container['elType'] ) ) {
				if ( ! empty( $data_container['elements'] ) ) {
					$data_container['elements'] = $this->iterate_data( $data_container['elements'], $callback, $args );
				}
				return call_user_func( $callback, $data_container, $args );
			}
			foreach ( $data_container as $key => $value ) {
				$element = $this->iterate_data( $data_container[ $key ], $callback, $args );
				if ( null === $element ) {
					continue;
				}
				$data_container[ $key ] = $element;
			}
			return $data_container;
		}
	}
	/** `Document` en lo que lee `get-page-structure`: `get_elements_data()` = `get_json_meta( '_elementor_data' )`. */
	class Pr_Document {
		public $post;
		public function __construct( $post ) {
			$this->post = $post;
		}
		public function get_elements_data() {
			$meta = get_post_meta( $this->post->ID, '_elementor_data', true );
			if ( is_string( $meta ) && ! empty( $meta ) ) {
				$meta = json_decode( $meta, true );
			}
			return empty( $meta ) ? array() : $meta;
		}
		public function is_built_with_elementor() {
			return 'builder' === get_post_meta( $this->post->ID, '_elementor_edit_mode', true );
		}
		public function is_editable_by_current_user() {
			return true;
		}
	}
	class Pr_Documents {
		public function get( $id ) {
			$post = get_post( $id );
			return $post ? new Pr_Document( $post ) : false;
		}
	}
}

namespace {
	define( 'ABSPATH', __DIR__ . '/' );
	error_reporting( E_ALL );
	set_error_handler(
		static function ( $severity, $message, $file, $line ) {
			echo "FALLA · aviso de PHP $severity: $message en $file:$line\n";
			$GLOBALS['pr_failures'] = ( $GLOBALS['pr_failures'] ?? 0 ) + 1;
			return true;
		}
	);
	$GLOBALS['pr_failures'] = 0;
	$GLOBALS['pr_checks']   = 0;
	function check( $ok, string $message ) {
		++$GLOBALS['pr_checks'];
		if ( $ok ) {
			echo "ok · $message\n";
		} else {
			++$GLOBALS['pr_failures'];
			echo "FALLA · $message\n";
		}
	}

	class WP_Error {
		private $code;
		private $message;
		private $data;
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}
		public function get_error_code() {
			return $this->code;
		}
		public function get_error_message() {
			return $this->message;
		}
		public function get_error_data() {
			return $this->data;
		}
	}
	class WP_Http {
		const BAD_REQUEST = 400;
		const FORBIDDEN   = 403;
		const NOT_FOUND   = 404;
	}
	class WP_REST_Response {
		private $data;
		public function __construct( $data ) {
			$this->data = $data;
		}
		public function get_data() {
			return $this->data;
		}
		public function set_data( $data ) {
			$this->data = $data;
		}
	}
	/** Una petición REST mínima (ruta, método y parámetros). */
	class Pr_Request {
		private $route;
		private $params;
		public function __construct( string $route, array $params ) {
			$this->route  = $route;
			$this->params = $params;
		}
		public function get_route() {
			return $this->route;
		}
		public function get_method() {
			return 'POST';
		}
		public function get_param( $key ) {
			return $this->params[ $key ] ?? null;
		}
	}

	// Ganchos con prioridad, como WordPress.
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
		$GLOBALS['pr_hooks'][ $hook ][ $priority ][] = array( $callback, $args );
		return true;
	}
	function remove_filter( $hook, $callback, $priority = 10 ) {
		foreach ( $GLOBALS['pr_hooks'][ $hook ][ $priority ] ?? array() as $i => $one ) {
			if ( $one[0] === $callback ) {
				unset( $GLOBALS['pr_hooks'][ $hook ][ $priority ][ $i ] );
				return true;
			}
		}
		return false;
	}
	function apply_filters( $hook, $value, ...$args ) {
		$all = $GLOBALS['pr_hooks'][ $hook ] ?? array();
		ksort( $all );
		foreach ( $all as $list ) {
			foreach ( $list as $one ) {
				$value = call_user_func_array( $one[0], array_slice( array_merge( array( $value ), $args ), 0, $one[1] ) );
			}
		}
		return $value;
	}
	function pr_hooked( string $hook ): int {
		$n = 0;
		foreach ( $GLOBALS['pr_hooks'][ $hook ] ?? array() as $list ) {
			$n += count( $list );
		}
		return $n;
	}
	function __( $text, $domain = 'default' ) {
		return $text;
	}
	function absint( $value ) {
		return abs( (int) $value );
	}
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
	function current_user_can( $cap, ...$args ) {
		return true;
	}
	function get_current_user_id() {
		return $GLOBALS['pr']['user'];
	}
	function get_post( $id ) {
		return $GLOBALS['pr']['posts'][ (int) $id ] ?? null;
	}
	function get_post_status( $id ) {
		$post = get_post( $id );
		return $post ? $post->post_status : false;
	}
	/** `get_metadata()` de `wp-includes/meta.php`: primero el filtro `get_{$type}_metadata`, luego lo guardado. */
	function get_metadata( $type, $id, $key = '', $single = false ) {
		$check = apply_filters( "get_{$type}_metadata", null, $id, $key, $single, $type );
		if ( null !== $check ) {
			return $single && is_array( $check ) ? $check[0] : $check;
		}
		$value = $GLOBALS['pr']['meta'][ (int) $id ][ $key ] ?? null;
		return null === $value ? ( $single ? '' : array() ) : ( $single ? $value : array( $value ) );
	}
	function get_post_meta( $id, $key = '', $single = false ) {
		return get_metadata( 'post', $id, $key, $single );
	}
	/** La Abilities API: el registro pasa por `wp_register_ability_args`, como en WordPress. */
	function wp_register_ability( $name, $args ) {
		$GLOBALS['pr_abilities'][ $name ] = apply_filters( 'wp_register_ability_args', $args, $name );
		return true;
	}
	function pr_run( string $name, array $input ) {
		return call_user_func( $GLOBALS['pr_abilities'][ $name ]['execute_callback'], $input );
	}

	const PAGE  = 100;
	const AUTO  = 101;
	const OTHER = 102;
	const OLD   = 103;
	const DRAFT = 200;

	function pr_post( int $id, string $type, string $status, string $modified, int $parent = 0, int $author = 1, string $name = '' ) {
		return (object) array( 'ID' => $id, 'post_type' => $type, 'post_status' => $status, 'post_modified_gmt' => $modified, 'post_parent' => $parent, 'post_author' => $author, 'post_name' => $name );
	}
	function pr_node( string $id, array $children = array() ) {
		return array( 'id' => $id, 'elType' => 'e-div-block', 'settings' => array(), 'elements' => $children );
	}
	/**
	 * La página publicada como queda tras el caso real: la entrada (C) y el autoguardado de la persona con lo que
	 * escribieron `build-composition` (A y B nuevos) y `manage-elements` (A movido dentro de C).
	 */
	function pr_reset( array $autosaves = array( AUTO ) ) {
		$GLOBALS['pr'] = array(
			'user'  => 1,
			'posts' => array(
				PAGE  => pr_post( PAGE, 'page', 'publish', '2026-12-08 05:33:03' ),
				DRAFT => pr_post( DRAFT, 'page', 'draft', '2026-12-08 05:33:03' ),
			),
			'meta'  => array(
				PAGE  => array( '_elementor_edit_mode' => 'builder', '_elementor_data' => wp_json( array( pr_node( 'c0ffee1' ) ) ), '_elementor_page_settings' => array( 'hide_title' => 'yes' ) ),
				DRAFT => array( '_elementor_edit_mode' => 'builder', '_elementor_data' => wp_json( array( pr_node( 'd0d0d01' ) ) ) ),
			),
		);
		$rows = array(
			AUTO  => array( pr_post( AUTO, 'revision', 'inherit', '2026-12-08 05:44:31', PAGE, 1, PAGE . '-autosave-v1' ), array( pr_node( 'c0ffee1', array( pr_node( 'a1a1a1a' ) ) ), pr_node( 'b2b2b2b' ) ) ),
			OTHER => array( pr_post( OTHER, 'revision', 'inherit', '2026-12-08 05:44:31', PAGE, 2, PAGE . '-autosave-v1' ), array( pr_node( 'c0ffee1' ), pr_node( 'e3e3e3e' ) ) ),
			OLD   => array( pr_post( OLD, 'revision', 'inherit', '2026-12-08 05:20:00', PAGE, 1, PAGE . '-autosave-v1' ), array( pr_node( 'f4f4f4f' ) ) ),
		);
		foreach ( $autosaves as $id ) {
			$GLOBALS['pr']['posts'][ $id ]                    = $rows[ $id ][0];
			$GLOBALS['pr']['meta'][ $id ]['_elementor_data'] = wp_json( $rows[ $id ][1] );
		}
	}
	function wp_json( $value ) {
		return json_encode( $value );
	}
	function pr_ids( $elements ): array {
		$ids = array();
		foreach ( (array) $elements as $node ) {
			$ids[] = $node['id'];
			$ids   = array_merge( $ids, pr_ids( $node['elements'] ?? array() ) );
		}
		return $ids;
	}

	\Elementor\Plugin::$instance            = new stdClass();
	\Elementor\Plugin::$instance->documents = new \Elementor\Pr_Documents();
	\Elementor\Plugin::$instance->db        = new \Elementor\Pr_Db();

	$root = dirname( __DIR__ ) . '/digitalisimo-elements';
	$core = $root . '/elementor/modules/mcp/abilities';
	require $core . '/ability-definition.php';
	require $core . '/abstract-ability.php';
	require $core . '/get-structure-ability.php';
	$file  = $root . '/modules/digitalisimo-mcp/class-pending-read.php';
	$fixed = file_exists( $file );
	if ( $fixed ) {
		require $file;
		\Digitalisimo\Elements\Mcp\Pending_Read::init();
	}
	check( $fixed, 'existe modules/digitalisimo-mcp/class-pending-read.php' );
	$state = static function () use ( $fixed ) {
		return $fixed ? \Digitalisimo\Elements\Mcp\Pending_Read::state() : array( 'swap' => array(), 'proxy' => array( 0, 0, 0 ) );
	};

	// R6: lo que los dobles reproducen sigue así en el núcleo incluido.
	$src = static function ( string $path ) use ( $root ) {
		return (string) file_get_contents( $root . '/elementor/' . $path );
	};
	$read  = $src( 'modules/mcp/abilities/get-structure-ability.php' );
	$build = $src( 'modules/mcp/abilities/build-composition-ability.php' );
	$edit  = $src( 'modules/mcp/abilities/manage-elements-ability.php' );
	$mut   = $src( 'core/utils/document/document-mutator.php' );
	$doc   = $src( 'core/base/document.php' );
	check( false !== strpos( $read, '$document = Plugin::$instance->documents->get( $post_id );' ) && false !== strpos( $read, '$elements = $document->get_elements_data();' ), 'núcleo: get-page-structure lee la entrada (documents->get + get_elements_data)' );
	check( false !== strpos( $build, 'Plugin::$instance->documents->get_doc_or_auto_save( $post_id, get_current_user_id() )' ) && false !== strpos( $edit, 'Plugin::$instance->documents->get_doc_or_auto_save( $post_id, get_current_user_id() )' ), 'núcleo: build-composition y manage-elements leen el autoguardado de la persona' );
	check( false !== strpos( $mut, "if ( ! in_array( \$main_status, [ 'publish', 'private' ], true ) ) {" ) && false !== strpos( $mut, '$autosave = $main_document->get_autosave( 0, true );' ), 'núcleo: en una publicada o privada las que escriben guardan en el autoguardado' );
	check( false !== strpos( $build, "'version' => \$post ? \$post->post_modified_gmt : current_time( 'mysql', true )," ) && false !== strpos( $build, '$post = get_post( $post_id );' ), 'núcleo: build-composition da la version de la entrada' );
	check( false !== strpos( $doc, '$elements = $this->get_json_meta( self::ELEMENTOR_DATA_META_KEY );' ) && false !== strpos( $src( 'includes/utils.php' ), "post_modified_gmt > %s" ), 'núcleo: get_elements_data lee la meta y get_post_autosave sólo da uno más nuevo' );

	pr_reset();
	( new \Elementor\Modules\Mcp\Abilities\Get_Structure_Ability() )->register();
	$args = $GLOBALS['pr_abilities']['elementor/get-page-structure'];
	check( isset( $args['output_schema']['properties']['elements'], $args['output_schema']['properties']['pending_changes'], $args['output_schema']['properties']['pending_note'] ), 'R6: el esquema de salida declara elements, pending_changes y pending_note' );
	$flag_desc = (string) ( $args['output_schema']['properties']['pending_changes']['description'] ?? '' );
	check( false !== stripos( $flag_desc, 'draft' ) && false !== stripos( $flag_desc, 'published' ), 'R6: la descripción de pending_changes cubre una publicada y un borrador con autoguardado más nuevo' );
	check( array( 'post_id' ) === ( $args['input_schema']['required'] ?? null ), 'R6: la entrada sigue exigiendo post_id' );

	// R1: el caso real.
	pr_reset();
	$a = pr_run( 'elementor/get-page-structure', array( 'post_id' => PAGE, 'element_id' => 'a1a1a1a' ) );
	check( is_array( $a ) && 'a1a1a1a' === ( $a['elements'][0]['id'] ?? null ), 'R1: el id movido por manage-elements se encuentra' . ( is_wp_error( $a ) ? ' (dio: ' . $a->get_error_message() . ')' : '' ) );
	$b = pr_run( 'elementor/get-page-structure', array( 'post_id' => PAGE, 'element_id' => 'b2b2b2b' ) );
	check( is_array( $b ) && 'b2b2b2b' === ( $b['elements'][0]['id'] ?? null ), 'R1: el id nuevo de build-composition se encuentra' . ( is_wp_error( $b ) ? ' (dio: ' . $b->get_error_message() . ')' : '' ) );
	$c = pr_run( 'elementor/get-page-structure', array( 'post_id' => PAGE, 'element_id' => 'c0ffee1' ) );
	check( is_array( $c ) && array( 'c0ffee1', 'a1a1a1a' ) === pr_ids( $c['elements'] ?? array() ), 'R1: el contenedor muestra el elemento movido adentro' );
	$all = pr_run( 'elementor/get-page-structure', array( 'post_id' => PAGE ) );
	check( is_array( $all ) && array( 'c0ffee1', 'a1a1a1a', 'b2b2b2b' ) === pr_ids( $all['elements'] ?? array() ), 'R1: el árbol entero es el del autoguardado' );
	check( is_array( $all ) && true === ( $all['pending_changes'] ?? null ) && is_array( $a ) && true === ( $a['pending_changes'] ?? null ), 'R1: la respuesta lleva pending_changes: true' );
	$note = is_array( $all ) ? (string) ( $all['pending_note'] ?? '' ) : '';
	check( false !== strpos( $note, 'todavía no están publicados' ) && false !== strpos( $note, 'visitantes' ) && false !== strpos( $note, 'publish-document' ), 'R7: en una publicada, pending_note dice que no está publicado, qué ven los visitantes y cómo publicarlo: ' . $note );
	$extra = is_array( $all ) ? array_diff_key( $all, array( 'elements' => 1 ) ) : array();
	check( array( 'pending_changes', 'pending_note' ) === array_keys( $extra ) && strlen( (string) json_encode( $extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) <= 600, 'R7: pending_changes y pending_note caben en los 600 bytes que conserva el recorte del Asistente (' . strlen( (string) json_encode( $extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . ')' );
	// Un borrador con un autoguardado más nuevo de la persona: también se lee de él, con su propio texto.
	pr_reset();
	$GLOBALS['pr']['posts'][300]                    = pr_post( 300, 'revision', 'inherit', '2026-12-08 05:44:31', DRAFT, 1, DRAFT . '-autosave-v1' );
	$GLOBALS['pr']['meta'][300]['_elementor_data'] = wp_json( array( pr_node( 'd0d0d01' ), pr_node( 'd2d2d2d' ) ) );
	$r     = pr_run( 'elementor/get-page-structure', array( 'post_id' => DRAFT ) );
	$dnote = is_array( $r ) ? (string) ( $r['pending_note'] ?? '' ) : '';
	check( is_array( $r ) && array( 'd0d0d01', 'd2d2d2d' ) === pr_ids( $r['elements'] ?? array() ) && true === ( $r['pending_changes'] ?? null ) && '' !== $dnote && false === strpos( $dnote, 'visitantes' ), 'R7: un borrador con autoguardado más nuevo se lee de él, con un texto de borrador: ' . $dnote );

	// R2: cuando las que escriben no usarían un autoguardado, se lee la entrada.
	foreach ( array( 'sin autoguardado' => array(), 'con el de otra persona' => array( OTHER ), 'con uno más viejo que la entrada' => array( OLD ) ) as $what => $autos ) {
		pr_reset( $autos );
		$r = pr_run( 'elementor/get-page-structure', array( 'post_id' => PAGE ) );
		check( is_array( $r ) && array( 'c0ffee1' ) === pr_ids( $r['elements'] ?? array() ) && ! isset( $r['pending_changes'] ), "R2: $what se lee la entrada, sin marca" );
	}
	pr_reset();
	$r = pr_run( 'elementor/get-page-structure', array( 'post_id' => DRAFT ) );
	check( is_array( $r ) && array( 'd0d0d01' ) === pr_ids( $r['elements'] ?? array() ) && ! isset( $r['pending_changes'] ), 'R2: un borrador sin autoguardado se lee igual' );
	pr_reset();
	$r = pr_run( 'elementor/get-page-structure', array( 'post_id' => PAGE, 'element_id' => 'zzz' ) );
	check( is_wp_error( $r ) && 'element_not_found' === $r->get_error_code(), 'R2: un id que no está en ninguno sigue dando element_not_found' );

	// R3: sólo durante la herramienta.
	pr_reset();
	pr_run( 'elementor/get-page-structure', array( 'post_id' => PAGE ) );
	check( array() === $state()['swap'] && 0 === pr_hooked( 'get_post_metadata' ), 'R3: al terminar no queda ningún filtro de metas' );
	check( false === strpos( (string) get_post_meta( PAGE, '_elementor_data', true ), 'b2b2b2b' ), 'R3: fuera de la herramienta la meta de la entrada es la publicada' );
	if ( $fixed ) {
		$inner = static function () {
			check( false !== strpos( (string) get_post_meta( PAGE, '_elementor_data', true ), 'b2b2b2b' ), 'R3: durante la lectura la meta de la entrada es la del autoguardado' );
			check( array( 'hide_title' => 'yes' ) === get_post_meta( PAGE, '_elementor_page_settings', true ) && false === strpos( (string) get_post_meta( DRAFT, '_elementor_data', true ), 'b2b2b2b' ), 'R3: otras metas y otras entradas no cambian' );
			throw new RuntimeException( 'falla adentro' );
		};
		try {
			\Digitalisimo\Elements\Mcp\Pending_Read::read( $inner, array( array( 'post_id' => PAGE ) ) );
			check( false, 'R3: la excepción sale' );
		} catch ( RuntimeException $e ) {
			check( 'falla adentro' === $e->getMessage(), 'R3: la excepción de la herramienta sale tal cual' );
		}
		check( array() === $state()['swap'] && 0 === pr_hooked( 'get_post_metadata' ), 'R3: con una excepción también se cierra' );
	} else {
		check( false, 'R3: durante la lectura la meta de la entrada es la del autoguardado' );
	}

	// R4: la version de build-composition.
	$fake = static function ( $input ) {
		return ! empty( $input['fail'] ) ? new WP_Error( 'x', 'y' ) : array( 'success' => true, 'post_id' => $input['post_id'], 'root_element_ids' => array( 'b2b2b2b' ), 'version' => get_post( $input['post_id'] )->post_modified_gmt );
	};
	$GLOBALS['pr_abilities']['elementor/build-composition'] = apply_filters( 'wp_register_ability_args', array( 'execute_callback' => $fake ), 'elementor/build-composition' );
	pr_reset();
	$r = pr_run( 'elementor/build-composition', array( 'post_id' => PAGE, 'xml_structure' => '<e-heading/>' ) );
	check( '2026-12-08 05:44:31' === ( $r['version'] ?? '' ), 'R4: build-composition da la version del autoguardado donde quedó el cambio (dio ' . ( $r['version'] ?? '' ) . ')' );
	$r = pr_run( 'elementor/build-composition', array( 'post_id' => PAGE, 'xml_structure' => '<e-heading/>', 'dry_run' => true ) );
	check( '2026-12-08 05:33:03' === ( $r['version'] ?? '' ), 'R4: en un ensayo (dry_run) no cambia' );
	pr_reset( array() );
	$r = pr_run( 'elementor/build-composition', array( 'post_id' => PAGE, 'xml_structure' => '<e-heading/>' ) );
	check( '2026-12-08 05:33:03' === ( $r['version'] ?? '' ), 'R4: sin autoguardado (un borrador) queda la de la entrada' );
	$r = pr_run( 'elementor/build-composition', array( 'post_id' => PAGE, 'fail' => true ) );
	check( is_wp_error( $r ), 'R4: un error pasa tal cual' );

	// R5: el proxy del editor.
	pr_reset();
	$req = new Pr_Request( '/elementor/v1/mcp-proxy', array( 'tool' => 'get-page-structure', 'input' => array( 'post_id' => PAGE ) ) );
	apply_filters( 'rest_request_before_callbacks', null, array(), $req );
	$elements = ( new \Elementor\Pr_Documents() )->get( PAGE )->get_elements_data();
	check( array( 'c0ffee1', 'a1a1a1a', 'b2b2b2b' ) === pr_ids( $elements ), 'R5: por el proxy también se lee el autoguardado' );
	$resp = new WP_REST_Response( array( 'data' => array( 'elements' => $elements ), 'meta' => array() ) );
	$resp = apply_filters( 'rest_request_after_callbacks', $resp, array(), $req );
	check( true === ( $resp->get_data()['data']['pending_changes'] ?? null ) && '' !== (string) ( $resp->get_data()['data']['pending_note'] ?? '' ), 'R5: la respuesta del proxy lleva pending_changes y pending_note' );
	check( array( 0, 0, 0 ) === $state()['proxy'] && array() === $state()['swap'] && 0 === pr_hooked( 'get_post_metadata' ), 'R5: al terminar la petición se cierra' );
	apply_filters( 'rest_request_before_callbacks', null, array(), $req );
	apply_filters( 'rest_request_before_callbacks', null, array(), new Pr_Request( '/wp/v2/pages/1', array() ) );
	check( array() === $state()['swap'] && 0 === pr_hooked( 'get_post_metadata' ), 'R5: si no llegó a cerrarse, la siguiente petición la cierra' );
	apply_filters( 'rest_request_before_callbacks', null, array(), new Pr_Request( '/elementor/v1/mcp-proxy', array( 'tool' => 'manage-elements', 'input' => array( 'post_id' => PAGE ) ) ) );
	check( array() === $state()['swap'] && false === strpos( (string) get_post_meta( PAGE, '_elementor_data', true ), 'b2b2b2b' ), 'R5: otra herramienta por el proxy no cambia nada' );
	$warnings = $GLOBALS['pr_failures'];
	apply_filters( 'rest_request_before_callbacks', null, array(), new Pr_Request( '/elementor/v1/mcp-proxy', array( 'tool' => array( 'get-page-structure' ), 'input' => array( 'post_id' => PAGE ) ) ) );
	check( $warnings === $GLOBALS['pr_failures'] && array() === $state()['swap'], 'R7: un tool que no es texto en el proxy no da avisos ni abre nada' );
	apply_filters( 'rest_request_after_callbacks', null, array(), null );

	echo $GLOBALS['pr_failures'] ? "== {$GLOBALS['pr_failures']} fallas de {$GLOBALS['pr_checks']}\n" : "== todo bien ({$GLOBALS['pr_checks']})\n";
	exit( $GLOBALS['pr_failures'] ? 1 : 0 );
}
