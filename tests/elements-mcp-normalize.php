<?php
/**
 * Entradas normalizadas de `build-composition` y `manage-elements` (`modules/digitalisimo-mcp/class-input-normalize.php`,
 * `Input_Normalize`, y `class-duplicate-ids-mutator.php`), con el `Document_Mutator` real del núcleo
 * (`digitalisimo-elements/elementor/core/utils/document/document-mutator.php`, sin tocarlo).
 *
 * Caso real (2026-12-07 a 09, un Asistente armando una portada de noticias con elementos atómicos):
 * - S: `style` de `build-composition` llegó como texto (JSON con `"id": {"css"}`, 16 configuration-id en 4 raíces) y
 *   la Abilities API lo rechazó («input[style] no es del tipo object»). El esquema acepta texto; JSON (también
 *   reparado), bloques `id { … }` y declaraciones con un solo elemento se convierten; lo ambiguo da un
 *   error con la forma correcta sin llamar al núcleo. `manage-elements` acepta un objeto de propiedades.
 * - I: `e-image` con `src` `{id, url}` («image: invalid_value»): queda el id si la url es el archivo de ese adjunto (o un
 *   tamaño -WxH), si no la url, y la respuesta dice qué se quitó; también
 *   `image` como texto, número o `{id|url}` sin `src`, plano o con `$$type`, en `build-composition` y `manage-elements`.
 * - L: `link` `{url}` en un `e-heading` («could not be resolved»): pasa a `{destination}`; un texto, `{href}`,
 *   `target: _blank`; un widget V3 o un valor con `$$type` no cambian. Las respuestas del núcleo sobre `link` e
 *   `image` llevan la pista exacta (contenedor con link para la tarjeta, forma de link, id o url).
 * - D: `duplicate` devolvía sólo el id del original: cada copia trae `new_element_id` e `id_map` (preorden del
 *   subárbol, como `generate_ids_recursive()` del núcleo), también varias en una llamada y con una que falla.
 * - C: lo que los dobles reproducen sigue así en el núcleo incluido; el texto de las herramientas no crece (C6).
 * - R (revisión de c80c6f36): CSS suelto con una raíz y sus hijos es ambiguo; id y url de archivos distintos (en una red
 *   los ids se repiten) quedan con la url, con aviso; style por elemento en objeto pasa el esquema; prefijos de
 *   proveedor en camelCase; data-configuration-id y comentarios no cuentan; texto JSON entre comillas; `{}` con
 *   replace no borra los estilos; id_map cortado lo dice. 12 de 72 fallan con c80c6f36.
 *
 * Sin WordPress: dobles de ganchos con prioridad, `WP_Error`, `get_post_type()` y de la herramienta `manage-elements`
 * (una clase con el mismo nombre que aplica `duplicate` con el mutador que recibe, como el núcleo). El camino real va
 * en Playground (`tests/playground/elements-mcp-normalize.sh`). Falla con b918e652 (no existe el arreglo).
 */
namespace Elementor {
	class Plugin {
		public static $instance;
	}
	class Utils {
		public static $next = 0;
		public static function generate_random_string() {
			return 'n' . str_pad( (string) ++self::$next, 6, '0', STR_PAD_LEFT );
		}
	}
}

namespace Elementor\Modules\Mcp\Abilities {
	use Elementor\Core\Utils\Document\Document_Mutator;

	/** `manage-elements` en lo que importa aquí: aplica las operaciones en orden y responde como `Bulk_Operations_Result`. */
	class Manage_Elements_Ability {
		public $mutator;
		public static $tree = array();
		public static $last_input;
		public static $save_error = false;
		public function __construct( ?Document_Mutator $mutator = null ) {
			$this->mutator = $mutator;
		}
		private function get_mutator(): Document_Mutator {
			return $this->mutator ?? Document_Mutator::instance();
		}
		public function execute_guarded( $input = array() ) {
			self::$last_input = $input;
			$rows             = array();
			$tree             = self::$tree;
			foreach ( $input['operations'] as $i => $op ) {
				if ( 'duplicate' === $op['action'] ) {
					$new = $this->get_mutator()->duplicate( $tree, $op['element_id'] );
					if ( is_wp_error( $new ) ) {
						$rows[] = array( 'index' => $i, 'action' => 'duplicate', 'status' => 'error', 'code' => 'elementor_not_found', 'message' => 'Element not found.' );
						continue;
					}
					$tree   = $new;
					$rows[] = array( 'index' => $i, 'action' => 'duplicate', 'status' => 'ok', 'element_id' => $op['element_id'] );
				} elseif ( isset( $op['fail'] ) ) {
					$rows[] = array( 'index' => $i, 'action' => $op['action'], 'status' => 'error', 'code' => 'elementor_invalid_settings', 'message' => $op['fail'] );
				} else {
					$row = array( 'index' => $i, 'action' => $op['action'], 'status' => 'ok', 'element_id' => $op['element_id'] );
					if ( isset( $op['warn'] ) ) {
						$row['warnings'] = array( $op['warn'] );
					}
					$rows[] = $row;
				}
			}
			$ok     = count( array_filter( $rows, static function ( $r ) { return 'ok' === $r['status']; } ) );
			$status = $ok === count( $rows ) ? 'ok' : ( $ok ? 'partial_error' : 'error' );
			$out    = array( 'status' => $status, 'results' => $rows, 'post_id' => (int) $input['post_id'] );
			if ( self::$save_error ) {
				$out['status']     = 'error';
				$out['save_error'] = 'No se guardó.';
				return $out;
			}
			self::$tree = $tree;
			return $out;
		}
	}
}

namespace {
	define( 'ABSPATH', __DIR__ . '/' );
	error_reporting( E_ALL );
	set_error_handler(
		static function ( $severity, $message, $file, $line ) {
			echo "FALLA · aviso de PHP $severity: $message en $file:$line\n";
			$GLOBALS['nz_failures'] = ( $GLOBALS['nz_failures'] ?? 0 ) + 1;
			return true;
		}
	);
	$GLOBALS['nz_failures'] = 0;
	$GLOBALS['nz_checks']   = 0;
	function check( $ok, string $message ) {
		++$GLOBALS['nz_checks'];
		if ( $ok ) {
			echo "ok · $message\n";
		} else {
			++$GLOBALS['nz_failures'];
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
		const NOT_FOUND   = 404;
		const BAD_REQUEST = 400;
	}
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
		$GLOBALS['nz_hooks'][ $hook ][ $priority ][] = array( $callback, $args );
		return true;
	}
	function apply_filters( $hook, $value, ...$args ) {
		$all = $GLOBALS['nz_hooks'][ $hook ] ?? array();
		ksort( $all );
		foreach ( $all as $list ) {
			foreach ( $list as $one ) {
				$value = call_user_func_array( $one[0], array_slice( array_merge( array( $value ), $args ), 0, $one[1] ) );
			}
		}
		return $value;
	}
	function __( $text, $domain = 'default' ) {
		return $text;
	}
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
	function get_current_user_id() {
		return 1;
	}
	/** Los adjuntos de la biblioteca del ensayo. */
	/** Dirección del archivo de cada adjunto del ensayo. */
	function wp_get_attachment_url( $id ) {
		$files = array( 271581 => 'a.jpg', 272021 => 'foto.jpg' );
		return isset( $files[ (int) $id ] ) ? 'https://example.com/wp-content/uploads/2026/12/' . $files[ (int) $id ] : false;
	}
	function get_post_type( $id ) {
		return in_array( (int) $id, array( 272021, 271581 ), true ) ? 'attachment' : ( 5 === (int) $id ? 'page' : false );
	}
	function wp_register_ability( $name, $args ) {
		$GLOBALS['nz_abilities'][ $name ] = apply_filters( 'wp_register_ability_args', $args, $name );
		return true;
	}
	function nz_run( string $name, array $input ) {
		return call_user_func( $GLOBALS['nz_abilities'][ $name ]['execute_callback'], $input );
	}
	/** El documento que lee `manage-elements` (sus tipos de elemento). */
	class Nz_Document {
		public function get_elements_data() {
			return \Elementor\Modules\Mcp\Abilities\Manage_Elements_Ability::$tree;
		}
	}
	class Nz_Documents {
		public function get_doc_or_auto_save( $id, $user ) {
			return 5 === (int) $id ? new Nz_Document() : null;
		}
		public function get( $id ) {
			return 5 === (int) $id ? new Nz_Document() : false;
		}
	}
	/** `Elements_Manager::get_element_types()`: sin reglas de hijos permitidos. */
	class Nz_Elements_Manager {
		public function get_element_types( $type = null ) {
			return null;
		}
	}
	function nz_node( string $id, string $type, array $children = array() ) {
		$node = array( 'id' => $id, 'elType' => 'widget', 'settings' => array(), 'elements' => $children );
		if ( in_array( $type, array( 'e-flexbox', 'e-div-block' ), true ) ) {
			$node['elType'] = $type;
		} else {
			$node['widgetType'] = $type;
		}
		return $node;
	}
	function nz_ids( $nodes ): array {
		$ids = array();
		foreach ( (array) $nodes as $n ) {
			$ids = array_merge( $ids, array( $n['id'] ), nz_ids( $n['elements'] ?? array() ) );
		}
		return $ids;
	}

	\Elementor\Plugin::$instance                   = new stdClass();
	\Elementor\Plugin::$instance->documents        = new Nz_Documents();
	\Elementor\Plugin::$instance->elements_manager = new Nz_Elements_Manager();
	\Elementor\Plugin::$instance->widgets_manager  = null;

	$root = dirname( __DIR__ ) . '/digitalisimo-elements';
	require $root . '/elementor/core/utils/document/document-mutator.php';
	$file  = $root . '/modules/digitalisimo-mcp/class-input-normalize.php';
	$fixed = file_exists( $file );
	if ( $fixed ) {
		require $file;
		\Digitalisimo\Elements\Mcp\Input_Normalize::init();
	}
	check( $fixed, 'existe modules/digitalisimo-mcp/class-input-normalize.php' );
	$module = (string) file_get_contents( $root . '/modules/digitalisimo-mcp/class-module.php' );
	check( false !== strpos( $module, "class-input-normalize.php" ) && false !== strpos( $module, 'Input_Normalize::init();' ), 'el módulo carga e inicia Input_Normalize' );

	// C: lo que los dobles reproducen sigue así en el núcleo incluido.
	$src   = static function ( string $path ) use ( $root ) {
		return (string) file_get_contents( $root . '/elementor/' . $path );
	};
	$build = $src( 'modules/mcp/abilities/build-composition-ability.php' );
	$edit  = $src( 'modules/mcp/abilities/manage-elements-ability.php' );
	$mut   = $src( 'core/utils/document/document-mutator.php' );
	$abs   = $src( 'modules/mcp/abilities/abstract-ability.php' );
	check( 1 === preg_match( "/'style' => \[\s*'type' => 'object',/", $build ), 'núcleo: style de build-composition es type object (por eso el texto se rechazaba)' );
	check( 1 === preg_match( "/'style' => \[\s*'type' => 'string',/", $edit ), 'núcleo: style de manage-elements es texto' );
	check( false !== strpos( $abs, "\$definition['execute_callback'] = [ \$this, 'execute_guarded' ];" ), 'núcleo: el execute_callback es [ instancia, execute_guarded ]' );
	check( false !== strpos( $edit, 'public function __construct( ?Document_Mutator $mutator = null )' ) && false !== strpos( $edit, 'return $this->mutator ?? Document_Mutator::instance();' ), 'núcleo: manage-elements recibe su Document_Mutator en el constructor' );
	check( false !== strpos( $edit, "\$extra = [ 'element_id' => \$element_id ];" ) && false !== strpos( $edit, 'return $this->apply_duplicate( $tree, $element_id );' ), 'núcleo: duplicate responde sólo con el element_id del original' );
	check( false !== strpos( $mut, 'return $this->insert_subtree( $tree, $parent_id, $index + 1, $node );' ) && false !== strpos( $mut, "\$element['id'] = \$this->generate_id();" ), 'núcleo: duplicate reparte ids con generate_id() en preorden' );
	$img = $src( 'modules/atomic-widgets/prop-types/image-src-prop-type.php' );
	check( false !== strpos( $img, 'return ( $has_id xor $has_url ) && parent::validate_value( $value );' ), 'núcleo: image-src exige id o url, no los dos' );
	$link = $src( 'modules/atomic-widgets/prop-types/link-prop-type.php' );
	check( false !== strpos( $link, "'destination' => Union_Prop_Type::make()" ) && false !== strpos( $link, "'isTargetBlank' =>" ), 'núcleo: la forma de link es {destination, isTargetBlank, tag}' );
	foreach ( array( 'atomic-heading', 'atomic-image', 'atomic-paragraph', 'atomic-button', 'div-block', 'flexbox' ) as $el ) {
		check( false !== strpos( $src( "modules/atomic-widgets/elements/$el/$el.php" ), "'link' => Link_Prop_Type::make()" ), "núcleo: $el acepta link" );
	}

	// Registro de las dos herramientas con sus esquemas (como el núcleo, en lo que importa).
	$build_args = array(
		'description'      => 'BUILD',
		'input_schema'     => array(
			'type'       => 'object',
			'properties' => array(
				'style' => array( 'type' => 'object', 'description' => 'Record mapping configuration-id → plain CSS string.', 'additionalProperties' => array( 'type' => 'string' ) ),
			),
		),
		'execute_callback' => static function ( $input ) {
			$GLOBALS['nz_build_input'] = $input;
			return $GLOBALS['nz_build_result'] ?? array( 'success' => true, 'root_element_ids' => array( 'r1' ) );
		},
	);
	wp_register_ability( 'elementor/build-composition', $build_args );
	$ability     = new \Elementor\Modules\Mcp\Abilities\Manage_Elements_Ability();
	$manage_args = array(
		'description'      => 'MANAGE',
		'input_schema'     => array(
			'type'       => 'object',
			'properties' => array(
				'operations' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array( 'style' => array( 'type' => 'string', 'description' => 'update only: plain CSS string.' ) ) ) ),
			),
		),
		'output_schema'    => array( 'type' => 'object', 'properties' => array( 'results' => array( 'type' => 'array' ) ) ),
		'execute_callback' => array( $ability, 'execute_guarded' ),
	);
	wp_register_ability( 'elementor/manage-elements', $manage_args );
	$b = $GLOBALS['nz_abilities']['elementor/build-composition'];
	$m = $GLOBALS['nz_abilities']['elementor/manage-elements'];
	check( array( 'object', 'string' ) === ( $b['input_schema']['properties']['style']['type'] ?? null ), 'S1: style de build-composition acepta objeto o texto' );
	check( array( 'string', 'object' ) === ( $m['input_schema']['properties']['operations']['items']['properties']['style']['type'] ?? null ), 'S1: style de manage-elements acepta texto u objeto' );
	check( false !== strpos( (string) ( $m['output_schema']['properties']['results']['description'] ?? '' ), 'new_element_id' ), 'D0: el esquema de salida de manage-elements describe new_element_id e id_map' );
	check( 'BUILD' === $b['description'] && 'MANAGE' === $m['description'], 'C6: la descripción de las herramientas no cambia' );

	// S: style en build-composition.
	$xml  = '';
	for ( $c = 1; $c <= 4; $c++ ) {
		$xml .= "<e-flexbox configuration-id=\"nod-card-$c\"><e-image configuration-id=\"nod-img-$c\"></e-image><e-paragraph configuration-id=\"nod-meta-$c\"></e-paragraph><e-heading configuration-id=\"nod-title-$c\"></e-heading></e-flexbox>";
	}
	$real = '{"nod-card-1":{"overflow: hidden; border-radius: 10px; background-color: #FFFFFF; box-shadow: 0px 4px 14px 0px rgba(0,0,0,0.18); display: flex; flex-direction: column; gap: 10px;"},"nod-img-1":"width: 100%; height: auto; aspect-ratio: 16/9; object-fit: cover;","nod-meta-1":"font-weight: 600; font-size: 13px; color: #D83832;"}';
	$GLOBALS['nz_build_input'] = null;
	$r  = nz_run( 'elementor/build-composition', array( 'post_id' => 5, 'xml_structure' => $xml, 'style' => $real ) );
	$in = $GLOBALS['nz_build_input'];
	check( is_array( $r ) && ! empty( $r['success'] ) && is_array( $in['style'] ?? null ), 'S2: el caso real (JSON con {"css"} en texto, 16 ids en 4 raíces) llega al núcleo como objeto' );
	check( is_array( $in['style'] ?? null ) && array( 'nod-card-1', 'nod-img-1', 'nod-meta-1' ) === array_keys( $in['style'] ) && 0 === strpos( $in['style']['nod-card-1'], 'overflow: hidden; border-radius: 10px;' ) && 'width: 100%; height: auto; aspect-ratio: 16/9; object-fit: cover;' === $in['style']['nod-img-1'], 'S2: cada configuration-id con su CSS en texto' );
	$GLOBALS['nz_build_input'] = null;
	nz_run( 'elementor/build-composition', array( 'post_id' => 5, 'xml_structure' => $xml, 'style' => '{"nod-card-2":"padding: 8px;","#nod-title-2":{"fontSize":"20px","&:hover":{"color":"red"}}}' ) );
	check( array( 'nod-card-2' => 'padding: 8px;', 'nod-title-2' => 'font-size: 20px; &:hover { color: red; }' ) === ( $GLOBALS['nz_build_input']['style'] ?? null ), 'S3: un JSON válido en texto (con # y propiedades en objeto) pasa a objeto' );
	$GLOBALS['nz_build_input'] = null;
	nz_run( 'elementor/build-composition', array( 'post_id' => 5, 'xml_structure' => $xml, 'style' => "#nod-card-3 { padding: 8px; &:hover { opacity: .9; } }\n.nod-img-3{ object-fit: cover; } [configuration-id=\"nod-meta-3\"] { color: #D83832; @media(--mobile) { font-size: 12px; } }" ) );
	$st = $GLOBALS['nz_build_input']['style'] ?? null;
	check( is_array( $st ) && array( 'nod-card-3', 'nod-img-3', 'nod-meta-3' ) === array_keys( $st ) && 'padding: 8px; &:hover { opacity: .9; }' === $st['nod-card-3'] && 'color: #D83832; @media(--mobile) { font-size: 12px; }' === $st['nod-meta-3'], 'S4: bloques configuration-id { … } (con #, . o [configuration-id]) pasan a objeto' );
	$GLOBALS['nz_build_input'] = null;
	$r = nz_run( 'elementor/build-composition', array( 'post_id' => 5, 'xml_structure' => '<e-heading configuration-id="t"></e-heading>', 'style' => 'font-size: 32px; &:hover { color: red; }' ) );
	check( array( 't' => 'font-size: 32px; &:hover { color: red; }' ) === ( $GLOBALS['nz_build_input']['style'] ?? null ) && empty( $r['warnings'] ), 'S5: CSS suelto con un solo elemento va a ese elemento, sin aviso' );
	$GLOBALS['nz_build_input'] = null;
	$r = nz_run( 'elementor/build-composition', array( 'post_id' => 5, 'xml_structure' => '<e-flexbox configuration-id="card"><e-heading configuration-id="t"></e-heading></e-flexbox>', 'style' => 'padding: 16px;' ) );
	check( null === $GLOBALS['nz_build_input'] && is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'hay 2 elementos' ), 'S6: CSS suelto con una raíz y un hijo es ambiguo: error, sin aplicar nada (no se adivina la raíz)' );
	$GLOBALS['nz_build_input'] = null;
	$r = nz_run( 'elementor/build-composition', array( 'post_id' => 5, 'xml_structure' => $xml, 'style' => 'padding: 16px; border-radius: 10px;' ) );
	check( null === $GLOBALS['nz_build_input'] && is_wp_error( $r ) && 'invalid_input' === $r->get_error_code() && false !== strpos( $r->get_error_message(), 'hay 4 elementos raíz' ) && false !== strpos( $r->get_error_message(), '{"card-1": "padding: 16px;' ) && false !== strpos( $r->get_error_message(), 'No se aplicó nada' ), 'S7: CSS suelto con 4 raíces: error con la forma correcta, sin llamar al núcleo' );
	$r = nz_run( 'elementor/build-composition', array( 'post_id' => 5, 'xml_structure' => $xml, 'style' => '.card { padding: 4px }' ) );
	check( is_wp_error( $r ) && 'invalid_input' === $r->get_error_code(), 'S7: un selector que no es configuration-id es ambiguo: error' );
	$r = nz_run( 'elementor/build-composition', array( 'post_id' => 5, 'xml_structure' => '<e-heading configuration-id="t"></e-heading>', 'style' => '.otro { padding: 4px }' ) );
	check( is_wp_error( $r ), 'S7: un selector ajeno con un solo elemento también es error (no se adivina)' );
	$GLOBALS['nz_build_input'] = null;
	nz_run( 'elementor/build-composition', array( 'post_id' => 5, 'xml_structure' => $xml, 'style' => array( 'nod-card-4' => array( 'paddingTop' => '4px', '@media(--mobile)' => array( 'padding-top' => '2px' ) ), 'nod-img-4' => 'width: 100%;' ) ) );
	check( array( 'nod-card-4' => 'padding-top: 4px; @media(--mobile) { padding-top: 2px; }', 'nod-img-4' => 'width: 100%;' ) === ( $GLOBALS['nz_build_input']['style'] ?? null ), 'S8: un objeto con propiedades en objeto pasa a CSS en texto; el texto queda igual' );
	$GLOBALS['nz_build_input'] = null;
	nz_run( 'elementor/build-composition', array( 'post_id' => 5, 'xml_structure' => '<e-heading configuration-id="t"></e-heading>', 'style' => '' ) );
	check( array() === ( $GLOBALS['nz_build_input']['style'] ?? null ), 'S8: un texto vacío es un objeto vacío' );
	$GLOBALS['nz_build_input'] = null;
	nz_run( 'elementor/build-composition', array( 'post_id' => 5, 'xml_structure' => '<e-heading configuration-id="t"></e-heading>' ) );
	check( array( 'post_id' => 5, 'xml_structure' => '<e-heading configuration-id="t"></e-heading>' ) === $GLOBALS['nz_build_input'], 'S8: sin style ni element_config la entrada pasa igual' );

	// I y L en build-composition.
	$GLOBALS['nz_build_input'] = null;
	$GLOBALS['nz_last'] = nz_run(
		'elementor/build-composition',
		array(
			'post_id'        => 5,
			'xml_structure'  => $xml . '<e-flexbox configuration-id="mixbox"><e-image configuration-id="mix"></e-image></e-flexbox><heading configuration-id="v3"></heading>',
			'element_config' => array(
				'nod-img-1'   => array( 'image' => array( 'src' => array( 'id' => 271581, 'url' => 'https://example.com/a.jpg' ), 'size' => 'full' ) ),
				'nod-img-2'   => array( 'image' => array( 'src' => array( 'id' => 999999, 'url' => 'https://example.com/b.jpg', 'alt' => 'B' ) ) ),
				'nod-img-3'   => array( 'image' => 'https://example.com/c.jpg', 'link' => 'https://example.com/nota-3' ),
				'nod-img-4'   => array( 'image' => array( 'id' => 272021, 'url' => 'https://example.com/wp-content/uploads/2026/12/foto-300x200.jpg', 'size' => 'large' ) ),
				'mix'         => array( 'image' => array( 'src' => array( 'id' => 271581, 'url' => 'https://otro.sitio/img.jpg' ) ) ),
				'nod-title-1' => array( 'title' => 'Nota', 'link' => array( 'url' => 'https://example.com/nota-1/' ) ),
				'nod-title-2' => array( 'link' => array( 'href' => 'https://example.com/nota-2', 'target' => '_blank' ) ),
				'nod-title-3' => array( 'link' => array( '$$type' => 'link', 'value' => array( 'destination' => array( '$$type' => 'url', 'value' => 'https://x.com' ) ) ) ),
				'nod-card-1'  => array( 'link' => array( 'url' => 'https://example.com/n1', 'is_external' => 'on' ) ),
				'v3'          => array( 'link' => array( 'url' => 'https://example.com/v3', 'is_external' => 'on' ) ),
			),
		)
	);
	$ec = $GLOBALS['nz_build_input']['element_config'] ?? array();
	$iw = implode( ' ', (array) ( $GLOBALS['nz_last']['warnings'] ?? array() ) );
	check( array( 'src' => array( 'id' => 271581 ), 'size' => 'full' ) === ( $ec['nod-img-1']['image'] ?? null ), 'I1: src con id de la biblioteca y la url de ese archivo: queda el id' );
	check( array( 'src' => array( 'url' => 'https://otro.sitio/img.jpg' ) ) === ( $ec['mix']['image'] ?? null ), 'R2: src con un id que no corresponde a la url (en una red los ids se repiten): queda la url' );
	check( false !== strpos( $iw, '[mix]' ) && false !== strpos( $iw, '271581' ) && false !== strpos( $iw, '[nod-img-1]' ) && false !== strpos( $iw, '[nod-img-4]' ), 'R2: la respuesta avisa qué se descartó en cada caso (la url o el id)' );
	check( array( 'src' => array( 'url' => 'https://example.com/b.jpg', 'alt' => 'B' ) ) === ( $ec['nod-img-2']['image'] ?? null ), 'I1: src con un id que no es adjunto: queda la url (y su alt)' );
	check( array( 'src' => array( 'url' => 'https://example.com/c.jpg' ) ) === ( $ec['nod-img-3']['image'] ?? null ), 'I1: image como texto es la url' );
	check( array( 'size' => 'large', 'src' => array( 'id' => 272021 ) ) === ( $ec['nod-img-4']['image'] ?? null ), 'I1: image {id, url} sin src va dentro de src, con el id (url de un tamaño -WxH del mismo archivo)' );
	check( array( 'destination' => 'https://example.com/nota-1/' ) === ( $ec['nod-title-1']['link'] ?? null ) && 'Nota' === ( $ec['nod-title-1']['title'] ?? null ), 'L1: link {url} en e-heading (el caso real) pasa a {destination}' );
	check( array( 'destination' => 'https://example.com/nota-2', 'isTargetBlank' => true ) === ( $ec['nod-title-2']['link'] ?? null ), 'L1: link {href, target: _blank} pasa a {destination, isTargetBlank}' );
	check( array( 'destination' => 'https://example.com/nota-3' ) === ( $ec['nod-img-3']['link'] ?? null ), 'L1: link como texto pasa a {destination}' );
	check( array( 'destination' => 'https://example.com/n1', 'isTargetBlank' => true ) === ( $ec['nod-card-1']['link'] ?? null ), 'L1: link {url, is_external} en el contenedor de la tarjeta' );
	check( '$$type' === array_keys( $ec['nod-title-3']['link'] ?? array( 'x' => 1 ) )[0], 'L1: un link con $$type no cambia' );
	check( array( 'url' => 'https://example.com/v3', 'is_external' => 'on' ) === ( $ec['v3']['link'] ?? null ), 'L1: un widget V3 (sin e-) no cambia' );

	// Pistas en las respuestas del núcleo.
	$GLOBALS['nz_build_result'] = new WP_Error( 'elementor_invalid_settings', '[coa-title-1] Property "link" on "e-heading" could not be resolved. See elementor://widgets/schema/e-heading. [coa-img-1] Settings validation failed on element type "e-image": image: invalid_value. See elementor://widgets/schema/e-image.', array( 'status' => 400 ) );
	$r = nz_run( 'elementor/build-composition', array( 'post_id' => 5, 'xml_structure' => '<e-heading configuration-id="coa-title-1"></e-heading>' ) );
	check( is_wp_error( $r ) && 'elementor_invalid_settings' === $r->get_error_code() && array( 'status' => 400 ) === $r->get_error_data() && false !== strpos( $r->get_error_message(), '{"destination": "https://…", "isTargetBlank": false}' ) && false !== strpos( $r->get_error_message(), 'nunca los dos' ), 'L2: el error de link e image lleva la forma correcta (mismo código y datos)' );
	$GLOBALS['nz_build_result'] = array( 'success' => true, 'warnings' => array( '[d] Property "link" is not supported on element type "e-divider" and was skipped.' ) );
	$r = nz_run( 'elementor/build-composition', array( 'post_id' => 5, 'xml_structure' => '<e-divider configuration-id="d"></e-divider>' ) );
	check( false !== strpos( $r['warnings'][0] ?? '', 'pon link en su contenedor e-flexbox o e-div-block' ) && false !== strpos( $r['warnings'][0], 'No pongas link en el contenedor y en sus hijos' ), 'L2: link en un widget que no lo acepta: la advertencia dice cómo hacer clicable la tarjeta' );
	$GLOBALS['nz_build_result'] = array( 'success' => true, 'warnings' => array( 'Otro aviso.' ) );
	$r = nz_run( 'elementor/build-composition', array( 'post_id' => 5, 'xml_structure' => '<e-heading configuration-id="t"></e-heading>' ) );
	check( array( 'Otro aviso.' ) === $r['warnings'], 'L2: otros avisos quedan igual' );
	unset( $GLOBALS['nz_build_result'] );

	// D: duplicate en manage-elements, con el Document_Mutator real.
	\Elementor\Modules\Mcp\Abilities\Manage_Elements_Ability::$tree = array(
		nz_node( 'grid', 'e-flexbox', array( nz_node( 'card', 'e-flexbox', array( nz_node( 'img', 'e-image' ), nz_node( 'ttl', 'e-heading' ) ) ), nz_node( 'solo', 'e-heading' ) ) ),
	);
	\Elementor\Utils::$next = 0;
	$r     = nz_run( 'elementor/manage-elements', array( 'post_id' => 5, 'operations' => array( array( 'action' => 'duplicate', 'element_id' => 'card' ), array( 'action' => 'duplicate', 'element_id' => 'nope' ), array( 'action' => 'duplicate', 'element_id' => 'card' ), array( 'action' => 'duplicate', 'element_id' => 'solo' ) ) ) );
	$tree  = \Elementor\Modules\Mcp\Abilities\Manage_Elements_Ability::$tree;
	$kids  = array_column( $tree[0]['elements'], 'id' );
	$rows  = $r['results'] ?? array();
	check( isset( $rows[0]['new_element_id'] ) && in_array( $rows[0]['new_element_id'], $kids, true ) && 'card' !== $rows[0]['new_element_id'], 'D1: la copia trae new_element_id, que está en el árbol' );
	check( isset( $rows[0]['new_element_id'], $rows[2]['new_element_id'], $rows[3]['new_element_id'] ) && array( 'card', $rows[2]['new_element_id'], $rows[0]['new_element_id'], 'solo', $rows[3]['new_element_id'] ) === $kids, 'D1: cada new_element_id es la copia que quedó junto a su original (dos de la misma tarjeta y una de otro)' );
	$copy0 = null;
	foreach ( $tree[0]['elements'] as $n ) {
		if ( $n['id'] === ( $rows[0]['new_element_id'] ?? '' ) ) {
			$copy0 = $n;
		}
	}
	check( is_array( $copy0 ) && array( 'card' => $copy0['id'], 'img' => $copy0['elements'][0]['id'], 'ttl' => $copy0['elements'][1]['id'] ) === ( $rows[0]['id_map'] ?? null ), 'D1: id_map empareja cada id del original con el de la copia' );
	check( array( 'solo' => $rows[3]['new_element_id'] ?? '' ) === ( $rows[3]['id_map'] ?? null ), 'D1: id_map de un elemento sin hijos' );
	check( 'error' === ( $rows[1]['status'] ?? '' ) && ! isset( $rows[1]['new_element_id'] ) && 'card' === ( $rows[0]['element_id'] ?? '' ), 'D1: la que falla no trae ids y el element_id del original sigue' );
	check( 12 === count( nz_ids( $tree ) ) && count( nz_ids( $tree ) ) === count( array_unique( nz_ids( $tree ) ) ), 'D1: ningún id repetido en el árbol (5 originales y 7 nuevos)' );
	\Elementor\Modules\Mcp\Abilities\Manage_Elements_Ability::$save_error = true;
	$r = nz_run( 'elementor/manage-elements', array( 'post_id' => 5, 'operations' => array( array( 'action' => 'duplicate', 'element_id' => 'solo' ) ) ) );
	check( 'error' === $r['status'] && ! isset( $r['results'][0]['new_element_id'] ), 'D2: si no se guardó, no se dan ids que no existen' );
	\Elementor\Modules\Mcp\Abilities\Manage_Elements_Ability::$save_error = false;
	$r = nz_run( 'elementor/manage-elements', array( 'post_id' => 5, 'operations' => array( array( 'action' => 'move', 'element_id' => 'solo' ) ) ) );
	check( 'ok' === $r['status'] && ! isset( $r['results'][0]['new_element_id'] ), 'D2: sin duplicate responde igual' );
	// Si otro envoltorio ya cambió el callback, sale como antes (sin ids, sin error).
	$wrapped = $manage_args;
	$wrapped['execute_callback'] = static function ( $input ) use ( $ability ) {
		return $ability->execute_guarded( $input );
	};
	wp_register_ability( 'elementor/manage-elements', $wrapped );
	$r = nz_run( 'elementor/manage-elements', array( 'post_id' => 5, 'operations' => array( array( 'action' => 'duplicate', 'element_id' => 'solo' ) ) ) );
	check( 'ok' === $r['status'] && ! isset( $r['results'][0]['new_element_id'] ), 'D2: con el callback ya envuelto por otro responde como antes' );
	wp_register_ability( 'elementor/manage-elements', $manage_args );

	// I, L y estilos en manage-elements (tipo del elemento leído del documento).
	\Elementor\Modules\Mcp\Abilities\Manage_Elements_Ability::$tree = array(
		nz_node( 'card', 'e-flexbox', array( nz_node( '44eda0be', 'e-image' ), nz_node( 'ttl', 'e-heading' ), nz_node( 'old', 'heading' ) ) ),
	);
	$r  = nz_run(
		'elementor/manage-elements',
		array(
			'post_id'    => 5,
			'operations' => array(
				array( 'action' => 'update', 'element_id' => '44eda0be', 'settings' => array( 'image' => array( 'src' => array( 'id' => 272021, 'url' => 'https://example.com/wp-content/uploads/2026/12/foto.jpg' ), 'size' => 'full' ) ) ),
				array( 'action' => 'update', 'element_id' => 'ttl', 'settings' => array( 'link' => array( 'url' => 'https://example.com/n' ) ), 'style' => array( 'fontSize' => '20px' ) ),
				array( 'action' => 'update', 'element_id' => 'old', 'settings' => array( 'link' => array( 'url' => 'https://example.com/v3' ) ), 'style' => '{"color":"red"}' ),
				array( 'action' => 'update', 'element_id' => 'card', 'settings' => array( 'image' => array( '$$type' => 'image', 'value' => array( 'src' => array( '$$type' => 'image-src', 'value' => array( 'id' => array( '$$type' => 'image-attachment-id', 'value' => 272021 ), 'url' => array( '$$type' => 'url', 'value' => 'https://example.com/wp-content/uploads/2026/12/foto-1024x768.jpg' ) ) ) ) ) ) ),
				array( 'action' => 'update', 'element_id' => 'ttl', 'fail' => '[ttl] Property "link" on "e-heading" could not be resolved. See elementor://widgets/schema/e-heading.' ),
				array( 'action' => 'update', 'element_id' => 'ttl', 'warn' => '[ttl] Property "link" is not supported on element type "e-youtube" and was skipped.' ),
				array( 'action' => 'update', 'element_id' => '44eda0be', 'settings' => array( 'image' => array( 'src' => array( 'id' => 272021, 'url' => 'https://otro.sitio/z.jpg' ) ) ) ),
				array( 'action' => 'update', 'element_id' => 'ttl', 'style' => array(), 'style_apply_mode' => 'replace', 'settings' => array( 'title' => 'T' ) ),
				array( 'action' => 'update', 'element_id' => 'ttl', 'style' => '"color: red;"' ),
			),
		)
	);
	$ops = \Elementor\Modules\Mcp\Abilities\Manage_Elements_Ability::$last_input['operations'] ?? array();
	check( array( 'src' => array( 'id' => 272021 ), 'size' => 'full' ) === ( $ops[0]['settings']['image'] ?? null ), 'I2: manage-elements (el caso real): src con id y url queda con el id' );
	check( array( 'destination' => 'https://example.com/n' ) === ( $ops[1]['settings']['link'] ?? null ) && 'font-size: 20px;' === ( $ops[1]['style'] ?? null ), 'L3: manage-elements: link {url} de e-heading pasa a {destination} y un style en objeto, a texto' );
	check( array( 'url' => 'https://example.com/v3' ) === ( $ops[2]['settings']['link'] ?? null ) && 'color: red;' === ( $ops[2]['style'] ?? null ), 'L3: manage-elements: un widget V3 no cambia (el JSON de style sí pasa a texto)' );
	check( array( 'id' => array( '$$type' => 'image-attachment-id', 'value' => 272021 ) ) === ( $ops[3]['settings']['image']['value']['src']['value'] ?? null ), 'I2: con $$type también queda sólo el id' );
	check( false !== strpos( $r['results'][4]['message'] ?? '', '{"destination": "https://…", "isTargetBlank": false}' ), 'L3: el error por operación lleva la forma de link' );
	check( false !== strpos( $r['results'][5]['warnings'][0] ?? '', 'e-div-block' ), 'L3: el aviso por operación dice cómo hacer clicable la tarjeta' );
	check( array( 'url' => 'https://otro.sitio/z.jpg' ) === ( $ops[6]['settings']['image']['src'] ?? null ) && false !== strpos( implode( ' ', (array) ( $r['results'][6]['warnings'] ?? array() ) ), '272021' ), 'R2: manage-elements: id que no corresponde a la url: queda la url, con aviso en su operación' );
	check( false !== strpos( implode( ' ', (array) ( $r['results'][0]['warnings'] ?? array() ) ), 'url' ), 'R2: manage-elements: el caso real (misma imagen) avisa que se quitó la url' );
	check( ! array_key_exists( 'style', $ops[7] ?? array( 'style' => 1 ) ) && false !== strpos( implode( ' ', (array) ( $r['results'][7]['warnings'] ?? array() ) ), 'style vacío' ), 'R5: style {} con replace no borra los estilos locales: se ignora con aviso' );
	check( 'color: red;' === ( $ops[8]['style'] ?? null ), 'R5: un texto JSON entre comillas ("color: red;") pasa a su texto' );

	// R3: el esquema deja pasar style en objeto por elemento (la Abilities API valida antes del módulo).
	$ap = $GLOBALS['nz_abilities']['elementor/build-composition']['input_schema']['properties']['style']['additionalProperties']['type'] ?? null;
	check( array( 'string', 'object' ) === $ap, 'R3: style de build-composition acepta por elemento texto u objeto (additionalProperties)' );
	// R4: prefijos de proveedor en camelCase.
	check( '-webkit-line-clamp: 3; -moz-appearance: none; -ms-overflow-style: none; display: -webkit-box;' === \Digitalisimo\Elements\Mcp\Input_Normalize::css_text( array( 'WebkitLineClamp' => 3, 'MozAppearance' => 'none', 'msOverflowStyle' => 'none', 'display' => '-webkit-box' ) ), 'R4: WebkitLineClamp, MozAppearance y msOverflowStyle llevan su guion inicial' );
	// R5: data-configuration-id y comentarios no cuentan como elementos.
	$tags = \Digitalisimo\Elements\Mcp\Input_Normalize::xml_tags( '<!-- <e-heading configuration-id="viejo"></e-heading> --><e-flexbox configuration-id="a"><e-heading data-configuration-id="x" configuration-id="b"></e-heading></e-flexbox>' );
	check( array( 'a' => 'e-flexbox', 'b' => 'e-heading' ) === $tags, 'R5: xml_tags ignora data-configuration-id y los comentarios' );
	$GLOBALS['nz_build_input'] = null;
	nz_run( 'elementor/build-composition', array( 'post_id' => 5, 'xml_structure' => '<!-- <e-paragraph configuration-id="c"/> --><e-heading configuration-id="t"></e-heading>', 'style' => '"font-size: 30px;"' ) );
	check( array( 't' => 'font-size: 30px;' ) === ( $GLOBALS['nz_build_input']['style'] ?? null ), 'R5: un texto JSON entre comillas con un solo elemento (el del comentario no cuenta) va a ese elemento' );
	// R5: id_map cortado lo dice.
	$kids = array();
	for ( $k = 0; $k < 70; $k++ ) {
		$kids[] = nz_node( 'k' . $k, 'e-heading' );
	}
	\Elementor\Modules\Mcp\Abilities\Manage_Elements_Ability::$tree = array( nz_node( 'big', 'e-flexbox', $kids ) );
	$r = nz_run( 'elementor/manage-elements', array( 'post_id' => 5, 'operations' => array( array( 'action' => 'duplicate', 'element_id' => 'big' ) ) ) );
	check( 60 === count( $r['results'][0]['id_map'] ?? array() ) && true === ( $r['results'][0]['id_map_truncated'] ?? null ), 'R5: id_map de 71 ids se corta en 60 con id_map_truncated: true' );
	\Elementor\Modules\Mcp\Abilities\Manage_Elements_Ability::$tree = array( nz_node( 'small', 'e-flexbox' ) );
	$r = nz_run( 'elementor/manage-elements', array( 'post_id' => 5, 'operations' => array( array( 'action' => 'duplicate', 'element_id' => 'small' ) ) ) );
	check( ! isset( $r['results'][0]['id_map_truncated'] ), 'R5: sin corte no hay id_map_truncated' );

	echo $GLOBALS['nz_failures'] ? "== {$GLOBALS['nz_failures']} fallas de {$GLOBALS['nz_checks']}\n" : "== todo bien ({$GLOBALS['nz_checks']})\n";
	exit( $GLOBALS['nz_failures'] ? 1 : 0 );
}
