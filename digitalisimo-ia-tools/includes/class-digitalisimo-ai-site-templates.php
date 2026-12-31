<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-digitalisimo-ai-content-tool.php';
require_once __DIR__ . '/class-digitalisimo-ai-widget-schema.php';
require_once __DIR__ . '/class-digitalisimo-ai-template-places.php';
require_once __DIR__ . '/class-digitalisimo-ai-popup-rules.php';

/**
 * Las plantillas del constructor desde el Asistente y el MCP (docs/ASSISTANT.md, «Plantillas, condiciones y ventanas
 * emergentes»): cabecera, pie, entrada, página, listados, búsqueda, error 404, producto, tienda, piezas de listados,
 * secciones y páginas guardadas y ventanas emergentes. Lo de adentro de cada una se cambia con las herramientas de
 * páginas (`page-widgets`, `build-composition`…); aquí, todo lo demás.
 *
 * - Leen: `list` (plantillas, condiciones que hay, disparadores y reglas de una ventana) y `get` (una, o sus ajustes).
 * - En su lugar: `rename`, `conditions`, `settings` (ajustes del documento y, en una ventana, `triggers` y `rules`),
 *   `turn_on` y `turn_off`. Todas cambian unos pocos campos (FIELDS) y comparten cómo se escriben, se comprueban y se
 *   deshacen.
 * - Nuevas: `create`, `duplicate`, `save_section`, `import`. Nacen apagadas; deshacer las manda a la papelera.
 * - `insert`: copia lo de una plantilla en una página, con el árbol, el lugar y el guardado de `page-widgets`.
 * - `trash` y `restore`. Nunca se borra para siempre (salvo en un sitio con la papelera apagada, y se dice).
 *
 * La tarjeta sale de comparar qué plantilla se ve en cada lugar antes y después (effects()): cuál deja de verse, si un
 * lugar se queda sin cabecera o pie, si se perdería el logo y qué código empieza o deja de correr. Todo eso entra en la
 * huella: si algo cambió al confirmar, no se escribe.
 */
final class Digitalisimo_AI_Site_Templates extends Digitalisimo_AI_Content_Tool {
	const NAME        = 'digitalisimo-ia/site-templates';
	const CHANGES     = 'digitalisimo_ai_site_templates_changes';
	const ERR         = 'digitalisimo_ia_site_templates_';
	const READS       = array( 'list', 'get' );
	const ACTIONS     = array( 'create', 'save_section', 'insert', 'duplicate', 'rename', 'conditions', 'settings', 'turn_on', 'turn_off', 'trash', 'restore', 'import', 'undo' );
	const DESTRUCTIVE = array( 'trash', 'turn_off' );
	const WHAT        = 'plantillas';
	const CPT         = 'elementor_library';
	const TYPE_META   = '_elementor_template_type';
	const DATA        = '_elementor_data';
	const SETTINGS    = '_elementor_page_settings';
	const SOURCE      = '_elementor_source';
	const TRASHED     = array( '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug' );
	const CACHE       = 'elementor_pro_theme_builder_conditions';
	const BUDGET      = 9000;
	const MAX_IMPORT  = 2000000;
	/** Lo que admite cada acción (además de `action`): se comprueba aquí, no sólo en el esquema. */
	const KEYS        = array(
		'list'         => array( 'what', 'type', 'status', 'search', 'desde' ),
		'get'          => array( 'template_id', 'template', 'what', 'tab', 'section', 'control', 'desde' ),
		'create'       => array( 'type', 'title', 'conditions', 'triggers', 'rules', 'source' ),
		'save_section' => array( 'post_id', 'element_id', 'title' ),
		'insert'       => array( 'template_id', 'template', 'post_id', 'place' ),
		'duplicate'    => array( 'template_id', 'template', 'title' ),
		'rename'       => array( 'template_id', 'template', 'title' ),
		'conditions'   => array( 'template_id', 'template', 'conditions' ),
		'settings'     => array( 'template_id', 'template', 'settings', 'triggers', 'rules' ),
		'turn_on'      => array( 'template_id', 'template' ),
		'turn_off'     => array( 'template_id', 'template' ),
		'trash'        => array( 'template_id', 'template' ),
		'restore'      => array( 'template_id', 'template' ),
		'import'       => array( 'json', 'title' ),
		'undo'         => array( 'change_id' ),
	);
	/** Los tipos: cómo se dice una, cómo se dicen varias y dónde va normalmente. */
	const KINDS       = array(
		'header'          => array( 'la cabecera', 'cabeceras', 'include/general' ),
		'footer'          => array( 'el pie de página', 'pies de página', 'include/general' ),
		'single-post'     => array( 'la plantilla de entradas', 'plantillas de entradas', 'include/singular/post' ),
		'single-page'     => array( 'la plantilla de páginas', 'plantillas de páginas', 'include/singular/page' ),
		'single'          => array( 'la plantilla de contenidos', 'plantillas de contenidos', 'include/singular' ),
		'archive'         => array( 'la plantilla de listados', 'plantillas de listados', 'include/archive' ),
		'search-results'  => array( 'la plantilla de búsqueda', 'plantillas de búsqueda', 'include/archive/search' ),
		'error-404'       => array( 'la página de error', 'páginas de error', 'include/singular/not_found404' ),
		'product'         => array( 'la plantilla de producto', 'plantillas de producto', 'include/product' ),
		'product-archive' => array( 'la plantilla de la tienda', 'plantillas de la tienda', 'include/product_archive' ),
		'popup'           => array( 'la ventana emergente', 'ventanas emergentes', 'include/general' ),
		'loop-item'       => array( 'la pieza de listados', 'piezas de listados', '' ),
		'container'       => array( 'la sección guardada', 'secciones guardadas', '' ),
		'section'         => array( 'la sección guardada', 'secciones guardadas', '' ),
		'page'            => array( 'la página guardada', 'páginas guardadas', '' ),
	);
	/** Tipos de antes, o que nacen de guardar una parte: no se crean vacíos. */
	const NOT_NEW     = array( 'single', 'section', 'container', 'page' );
	/** Ajustes del documento que no son de diseño, o que tienen su propia acción. */
	const NOT_SETTINGS = '/^(post_(title|status|excerpt|featured_image|comment.*|parent|author|name)|menu_order|template|location|apply_.*|hidden_.*|.*_hidden_control)$/';
	/** Los campos que cambia cada acción en su lugar. */
	const FIELDS      = array( 'rename' => array( 'title' ), 'conditions' => array( 'conditions' ), 'settings' => array( 'settings', 'popup' ), 'turn_on' => array( 'status' ), 'turn_off' => array( 'status' ) );

	/** @var bool */
	private static $own_hooked = false;
	/** @var array<string,array> Las encendidas de cada ubicación, leídas en esta petición. */
	private static $rows = array();
	/** @var array|null Con qué se llamó (para anotar su huella en el registro). */
	private static $asked = null;

	public static function hooks() {
		parent::hooks();
		if ( self::$own_hooked || ! function_exists( 'add_filter' ) ) {
			return;
		}
		self::$own_hooked = true;
		add_filter( 'digitalisimo_ai_assistant_draft_mode', array( __CLASS__, 'draft_mode' ), 20, 4 );
		add_filter( 'digitalisimo_ai_assistant_doc_id', array( __CLASS__, 'doc_id' ), 10, 2 );
		add_filter( 'digitalisimo_ai_assistant_verify', array( __CLASS__, 'verify' ), 10, 3 );
		add_filter( 'digitalisimo_ai_assistant_offered_tools', array( __CLASS__, 'offered' ), 10, 2 );
		add_filter( 'wp_register_ability_args', array( __CLASS__, 'builder_args' ), 21, 2 );
	}

	public static function definition() {
		$text = array( 'type' => 'string', 'maxLength' => 200 );
		$id   = array( 'type' => 'integer', 'minimum' => 1 );
		return array(
			'label'               => 'Plantillas y ventanas emergentes',
			'description'         => 'Las plantillas del constructor: cabecera, pie, entradas, páginas, listados, búsqueda, 404, producto, tienda, piezas de listados, secciones guardadas y ventanas emergentes. Se nombra con template (nombre) o template_id. list (lee): what templates (dónde se ve cada una y cuál tapa a cuál), conditions (los lugares de un type) o popup (disparadores y reglas). get (lee): una y dónde se usa; con what settings, sus ajustes (tab, section, control). create: type, title y, si se sabe, conditions, triggers y rules; nace vacía y apagada: llénala con digitalisimo-ia/page-widgets (post_id: su número) y enciéndela con turn_on. conditions: la lista COMPLETA, ["include/general", "exclude/singular/page/Contacto"] (al final, nombre o número); vacía, en ningún lado. settings: settings (en una ventana: width, horizontal_position, close_button, open_selector ".clase" que la abre; si dos coinciden, digitalisimo_tb_priority: gana el menor), triggers {"page_load": {"delay": 3}, "exit_intent": true} y rules {"times": {"times": 1, "period": "day"}, "devices": {"devices": ["mobile"]}}; false quita uno. Un botón también la abre con la etiqueta dinámica popup en su enlace (page-widgets). turn_on, turn_off, rename, duplicate, trash, restore. save_section: guarda una parte (post_id, element_id) o la página entera. insert: copia una plantilla en una página (post_id, place {after|before|inside: id} | {at: start|end}). import: json, lo que trae el archivo exportado. undo.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'      => array( 'type' => 'string', 'enum' => array_merge( self::READS, self::ACTIONS ) ),
					'what'        => array( 'type' => 'string', 'enum' => array( 'templates', 'conditions', 'popup', 'settings' ) ),
					'template_id' => $id,
					'template'    => $text,
					'type'        => array( 'type' => 'string', 'enum' => array_keys( self::KINDS ) ),
					'status'      => array( 'type' => 'string', 'enum' => array( 'on', 'off', 'trash' ) ),
					'title'       => $text,
					'search'      => $text,
					'conditions'  => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'maxLength' => 300 ), 'maxItems' => Digitalisimo_AI_Template_Places::MAX ),
					'settings'    => array( 'type' => 'object' ),
					'triggers'    => array( 'type' => 'object' ),
					'rules'       => array( 'type' => 'object' ),
					'source'      => array( 'type' => 'string', 'maxLength' => 60, 'description' => 'De una pieza de listados: post, product, post_taxonomy o product_taxonomy.' ),
					'post_id'     => $id,
					'element_id'  => array( 'type' => 'string', 'maxLength' => 40 ),
					'place'       => array(
						'type'                 => 'object',
						'properties'           => array( 'after' => array( 'type' => 'string', 'maxLength' => 40 ), 'before' => array( 'type' => 'string', 'maxLength' => 40 ), 'inside' => array( 'type' => 'string', 'maxLength' => 40 ), 'at' => array( 'type' => array( 'string', 'integer' ) ) ),
						'additionalProperties' => false,
					),
					'json'        => array( 'type' => array( 'string', 'object' ) ),
					'tab'         => array( 'type' => 'string', 'maxLength' => 40 ),
					'section'     => array( 'type' => 'string', 'maxLength' => 80 ),
					'control'     => array( 'type' => 'string', 'maxLength' => 120 ),
					'desde'       => array( 'type' => 'integer', 'minimum' => 0 ),
					'change_id'   => array( 'type' => 'string', 'maxLength' => 32 ),
					// Las huellas de la tarjeta las pone el servidor (Confirm::for_chat() no se las enseña al modelo); WordPress
					// rechaza lo que un esquema cerrado no declara.
					'seal'        => array( 'type' => 'string', 'maxLength' => 64 ),
					'plan_seal'   => array( 'type' => 'string', 'maxLength' => 64 ),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( __CLASS__, 'execute' ),
			'permission_callback' => array( __CLASS__, 'permission' ),
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Cómo encaja con el Asistente y con las herramientas del constructor. */
	/* ------------------------------------------------------------------ */

	/** Una plantilla nueva nace apagada y vacía; y mientras siga apagada y sea de esta persona se ajusta sin tarjeta. */
	public static function draft_mode( $mode, $entry = array(), $input = array(), $drafts = array() ) {
		if ( self::NAME !== (string) ( is_array( $entry ) ? ( $entry['name'] ?? '' ) : '' ) ) {
			return $mode;
		}
		$action = is_array( $input ) ? (string) ( $input['action'] ?? '' ) : '';
		if ( ! in_array( $action, array( 'create', 'conditions', 'settings', 'rename' ), true ) ) {
			return '';
		}
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) || ! empty( $plan['ack'] ) ) {
			return '';
		}
		if ( 'create' === $action ) {
			return 'create';
		}
		return isset( $plan['post'] ) && Digitalisimo_AI_Assistant_Tools::own_draft( (int) $plan['post']->ID, (array) $drafts ) ? 'edit' : '';
	}

	/** Dos cambios a la misma plantilla en un mismo paso no salen en dos tarjetas. */
	public static function doc_id( $id, $input = array() ) {
		if ( $id || ! is_array( $input ) || ! isset( self::KEYS[ (string) ( $input['action'] ?? '' ) ] ) || ( empty( $input['template_id'] ) && empty( $input['template'] ) ) ) {
			return $id;
		}
		$post = self::template( $input, array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ) );
		return is_wp_error( $post ) ? $id : (int) $post->ID;
	}

	/** ¿Quedó un cambio que se cortó? La copia se anota antes de escribir. */
	public static function verify( $verdict, $name = '', $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		if ( null !== $verdict || self::NAME !== (string) $name || ! in_array( $input['action'] ?? '', self::ACTIONS, true ) || 'undo' === $input['action'] ) {
			return $verdict;
		}
		foreach ( array_reverse( self::entries() ) as $row ) {
			if ( self::print_input( $input ) === (string) ( $row['print'] ?? '' ) && (int) ( $row['user'] ?? 0 ) === (int) get_current_user_id() && (int) ( $row['time'] ?? 0 ) > time() - HOUR_IN_SECONDS ) {
				return self::took_effect( $row ) ? 'yes' : 'no';
			}
		}
		return 'no';
	}

	private static function print_input( array $input ) {
		unset( $input['seal'], $input['plan_seal'], $input['confirm_code'] );
		ksort( $input );
		return md5( (string) wp_json_encode( $input ) );
	}

	/** En el chat, esta herramienta en lugar de las dos del constructor que hacen parte de lo mismo. */
	public static function offered( $tools, $catalog = array() ) {
		if ( is_array( $tools ) && isset( $catalog[ self::NAME ] ) ) {
			unset( $tools['elementor/manage-site-parts'], $tools['elementor/list-site-parts'] );
		}
		return $tools;
	}

	const USE_THIS = 'Eso se hace con digitalisimo-ia/site-templates';

	/**
	 * `elementor/manage-site-parts` borra para siempre y guarda cualquier condición, aunque no exista; y encender una
	 * plantilla con `elementor/publish-document` no dice cuál deja de verse. En el chat las dos mandan aquí, antes de la
	 * tarjeta; por el MCP externo sólo se niega lo que no tiene arreglo: borrar para siempre y una condición que no vale.
	 */
	public static function builder_args( $args, $name = '' ) {
		if ( ! is_array( $args ) || ! in_array( $name, array( 'elementor/manage-site-parts', 'elementor/publish-document' ), true ) || ! is_callable( $args['permission_callback'] ?? null ) ) {
			return $args;
		}
		$inner = $args['permission_callback'];
		$args['permission_callback'] = static function ( ...$params ) use ( $inner, $name ) {
			$can = call_user_func_array( $inner, $params );
			if ( true !== $can || ! class_exists( 'Digitalisimo_AI_Assistant_Context', false ) || ! Digitalisimo_AI_Assistant_Context::allows( $name ) ) {
				return $can;
			}
			if ( 'elementor/manage-site-parts' === $name ) {
				return self::error( 'use_templates', self::USE_THIS . ' (create, conditions, trash…), que dice qué cambia en el sitio y se puede deshacer. No se hizo nada.' );
			}
			$post = get_post( is_array( $params[0] ?? null ) ? (int) ( $params[0]['post_id'] ?? 0 ) : 0 );
			$kind = $post && self::CPT === $post->post_type && 'publish' !== $post->post_status ? self::kind( $post ) : '';
			return isset( self::KINDS[ $kind ] ) ? self::error( 'use_templates', 'Es una plantilla apagada: se enciende con digitalisimo-ia/site-templates (turn_on, template_id ' . (int) $post->ID . '), que dice cuál deja de verse. No se hizo nada.' ) : $can;
		};
		if ( 'elementor/manage-site-parts' === $name && is_callable( $args['execute_callback'] ?? null ) ) {
			$run = $args['execute_callback'];
			$args['execute_callback'] = static function ( ...$params ) use ( $run ) {
				foreach ( is_array( $params[0]['operations'] ?? null ) ? $params[0]['operations'] : array() as $op ) {
					$bad = is_array( $op ) ? self::bad_op( $op ) : null;
					if ( $bad ) {
						return $bad;
					}
				}
				return call_user_func_array( $run, $params );
			};
		}
		return $args;
	}

	private static function bad_op( array $op ) {
		$action = (string) ( is_scalar( $op['action'] ?? '' ) ? $op['action'] : '' );
		if ( 'delete' === $action ) {
			return self::error( 'use_templates', 'delete borraba la plantilla para siempre, sin copia. ' . self::USE_THIS . ' (action trash, template_id): va a la papelera y se puede deshacer. No se hizo nada.' );
		}
		if ( empty( $op['conditions'] ) || ! is_array( $op['conditions'] ) ) {
			return 'update' === $action && array_key_exists( 'conditions', $op ) ? self::error( 'use_templates', 'Una lista vacía ponía la plantilla en TODO el sitio. Para que no se vea en ningún lado, ' . lcfirst( self::USE_THIS ) . ' (action conditions con [] o turn_off); para todo el sitio, manda ["include/general"]. No se hizo nada.' ) : null;
		}
		$post = 'update' === $action ? get_post( (int) ( $op['post_id'] ?? 0 ) ) : null;
		$root = self::root( $post ? self::kind( $post ) : (string) ( $op['type'] ?? '' ) );
		$list = '' !== $root ? Digitalisimo_AI_Template_Places::check( array_values( $op['conditions'] ), $root ) : array();
		return is_string( $list ) ? self::error( 'conditions', $list . ' No se hizo nada.' ) : null;
	}

	/* ------------------------------------------------------------------ */
	/* Quién puede.                                                         */
	/* ------------------------------------------------------------------ */

	/** Por el MCP el núcleo cambia una negativa por «sin permiso», sin motivo: ahí el plan lo dice execute(). */
	public static function permission( $input = null ) {
		if ( class_exists( 'Digitalisimo_AI_Assistant_Context', false ) && Digitalisimo_AI_Assistant_Context::allows( self::NAME ) ) {
			return parent::permission( $input );
		}
		if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
			return false;
		}
		$input = is_array( $input ) ? $input : array();
		$can   = self::can( (string) ( is_scalar( $input['action'] ?? '' ) ? $input['action'] : '' ), $input );
		return is_wp_error( $can ) && self::ERR . 'forbidden' !== $can->get_error_code() ? true : $can;
	}

	protected static function can( $action, array $input ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return self::forbidden( 'Tu usuario no puede editar plantillas.' );
		}
		if ( ! self::plugin() || ! class_exists( Digitalisimo_AI_Template_Places::MODULE ) ) {
			return self::error( 'no_builder', 'El constructor de páginas no está activo en este sitio.', 503 );
		}
		if ( in_array( $action, self::READS, true ) ) {
			return true;
		}
		$roles = self::plugin()->role_manager ?? null;
		if ( is_object( $roles ) && method_exists( $roles, 'user_can' ) && ! $roles->user_can( 'design' ) ) {
			return self::forbidden( 'Tu usuario sólo puede cambiar el contenido en el constructor, no las plantillas: así lo dejó quien administra el sitio.' );
		}
		if ( class_exists( '\Elementor\User' ) && is_callable( array( '\Elementor\User', 'is_current_user_can_edit_post_type' ) ) && ! \Elementor\User::is_current_user_can_edit_post_type( self::CPT ) ) {
			return self::forbidden( 'Tu usuario no puede usar el constructor en las plantillas.' );
		}
		if ( in_array( $action, array( 'create', 'duplicate', 'save_section', 'import' ), true ) && ! current_user_can( self::type_cap( get_post_type_object( self::CPT ), 'create_posts' ) ) ) {
			return self::forbidden( 'Tu usuario no puede crear plantillas.' );
		}
		if ( 'import' === $action && class_exists( '\Elementor\User' ) && is_callable( array( '\Elementor\User', 'is_current_user_can_upload_json' ) ) && ! \Elementor\User::is_current_user_can_upload_json() ) {
			return self::forbidden( 'Tu usuario no puede importar plantillas: así lo dejó quien administra el sitio.' );
		}
		if ( 'turn_on' === $action && ! current_user_can( self::type_cap( get_post_type_object( self::CPT ), 'publish_posts' ) ) ) {
			return self::forbidden( 'Tu usuario no puede publicar, así que no puede encender plantillas.' );
		}
		return true;
	}

	/** ¿Puede esta persona cambiar esa plantilla? null, o el error. */
	private static function may( $post, $cap = 'edit_post' ) {
		if ( ! current_user_can( $cap, (int) $post->ID ) ) {
			return self::forbidden( 'Tu usuario no puede cambiar ' . self::named( $post ) . '.' );
		}
		if ( 'trash' !== $post->post_status && class_exists( '\Elementor\User' ) && is_callable( array( '\Elementor\User', 'is_current_user_can_edit' ) ) && ! \Elementor\User::is_current_user_can_edit( (int) $post->ID ) ) {
			return self::forbidden( 'Tu usuario no puede usar el constructor en ' . self::named( $post ) . '.' );
		}
		return null;
	}

	/* ------------------------------------------------------------------ */
	/* Las plantillas.                                                      */
	/* ------------------------------------------------------------------ */

	private static function plugin() {
		return class_exists( '\Elementor\Plugin' ) && is_object( \Elementor\Plugin::$instance ) ? \Elementor\Plugin::$instance : null;
	}

	private static function document( $id ) {
		$docs = self::plugin() ? self::plugin()->documents : null;
		try {
			$doc = is_object( $docs ) ? $docs->get( (int) $id, false ) : null;
		} catch ( \Throwable $e ) {
			$doc = null;
		}
		return is_object( $doc ) ? $doc : null;
	}

	private static function kind( $post ) {
		return (string) get_post_meta( (int) $post->ID, self::TYPE_META, true );
	}

	/** «la cabecera «Principal»». */
	private static function named( $post ) {
		$post = is_object( $post ) ? $post : get_post( (int) $post );
		$name = $post ? trim( wp_strip_all_tags( (string) $post->post_title ) ) : '';
		return ( self::KINDS[ $post ? self::kind( $post ) : '' ][0] ?? 'la plantilla' ) . ' «' . self::clip( '' !== $name ? $name : '(sin nombre)' ) . '»';
	}

	/** Terminación de lo que se dice de ella: «encendida», «encendido». */
	private static function end( $post ) {
		return 0 === strpos( self::named( $post ), 'el ' ) ? 'o' : 'a';
	}

	/** La clase del constructor para un tipo, o ''. */
	private static function class_of( $kind ) {
		$docs  = self::plugin() ? self::plugin()->documents : null;
		$class = is_object( $docs ) && '' !== (string) $kind && isset( self::KINDS[ $kind ] ) ? $docs->get_document_type( $kind, false ) : '';
		return is_string( $class ) && class_exists( $class ) ? $class : '';
	}

	/** Con qué empiezan las condiciones de ese tipo, o '' si no lleva. */
	private static function root( $kind ) {
		$class = self::class_of( $kind );
		return $class && $class::get_property( 'support_conditions' ) && 'section' !== $kind && 'loop-item' !== $kind ? (string) $class::get_property( 'condition_type' ) : '';
	}

	private static function location( $post ) {
		$doc = '' !== self::root( self::kind( $post ) ) ? self::document( $post->ID ) : null;
		return $doc && method_exists( $doc, 'get_location' ) ? (string) $doc->get_location() : '';
	}

	/** Las plantillas que esta persona puede cambiar. @return object[] */
	private static function all( array $statuses = array( 'publish', 'draft', 'pending', 'private', 'future' ) ) {
		$posts = (array) get_posts( array( 'post_type' => self::CPT, 'post_status' => $statuses, 'posts_per_page' => 500, 'orderby' => 'title', 'order' => 'ASC', 'no_found_rows' => true, 'suppress_filters' => true ) );
		return array_values( array_filter( $posts, function ( $post ) use ( $statuses ) { return self::CPT === $post->post_type && in_array( $post->post_status, $statuses, true ) && isset( self::KINDS[ self::kind( $post ) ] ) && current_user_can( 'edit_post', (int) $post->ID ); } ) );
	}

	/** La plantilla que se nombró, por su número o su nombre. @return object|WP_Error */
	private static function template( array $input, $statuses = null ) {
		$statuses = $statuses ? $statuses : array( 'publish', 'draft', 'pending', 'private', 'future' );
		$id       = is_numeric( $input['template_id'] ?? null ) ? (int) $input['template_id'] : 0;
		if ( $id > 0 ) {
			$post = get_post( $id );
			if ( ! $post || self::CPT !== $post->post_type || ! isset( self::KINDS[ self::kind( $post ) ] ) ) {
				return self::error( 'not_found', 'No hay ninguna plantilla con el número ' . $id . ' (list las da).' );
			}
			if ( ! in_array( $post->post_status, $statuses, true ) ) {
				return self::error( 'not_found', self::ucfirst( self::named( $post ) ) . ( 'trash' === $post->post_status ? ' está en la papelera: sácala primero con restore.' : ' no está en la papelera.' ) );
			}
			return $post;
		}
		if ( '' === self::clean( $input['template'] ?? '' ) ) {
			return self::error( 'missing_template', 'Falta cuál plantilla: template (su nombre) o template_id (list las da).' );
		}
		$posts = $names = $shown = array();
		foreach ( self::all( $statuses ) as $post ) {
			$posts[ $post->ID ] = $post;
			$names[ $post->ID ] = array( (string) $post->post_title, trim( str_replace( array( '«', '»' ), '', self::named( $post ) ) ) );
			$shown[ $post->ID ] = self::named( $post ) . ' (template_id ' . (int) $post->ID . ')';
		}
		$hit = self::pick( $input['template'], $names, 'una plantilla', $shown );
		return is_wp_error( $hit ) ? $hit : $posts[ $hit ];
	}

	/** Las piezas guardadas de una plantilla. */
	private static function tree( $id ) {
		$raw  = get_post_meta( (int) $id, self::DATA, true );
		$tree = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		return is_array( $tree ) ? array_values( array_filter( $tree, 'is_array' ) ) : array();
	}

	/** Recorre las piezas de un árbol y, con `$linked`, las de las plantillas que lleve enlazadas. */
	private static function each( array $tree, callable $use, $linked = true, $depth = 0 ) {
		foreach ( $tree as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$use( $el );
			self::each( (array) ( $el['elements'] ?? array() ), $use, $linked, $depth );
			$other = (int) ( is_scalar( $el['settings']['template_id'] ?? null ) ? $el['settings']['template_id'] : 0 );
			if ( $linked && $other && $depth < 2 && self::CPT === get_post_type( $other ) ) {
				self::each( self::tree( $other ), $use, true, $depth + 1 );
			}
		}
	}

	/** ¿Lleva un logo? (el del sitio, o una imagen: en una cabecera es lo mismo) */
	private static function has_logo( $id ) {
		$has = false;
		self::each( self::tree( $id ), function ( array $el ) use ( &$has ) {
			$type = (string) ( $el['widgetType'] ?? '' );
			$has  = $has || preg_match( '/logo|(^|-)image$|svg/i', $type ) || ( 'html' === $type && preg_match( '/<(img|svg)\b/i', (string) ( $el['settings']['html'] ?? '' ) ) );
		} );
		return (bool) $has;
	}

	/** Lo que corre en esas piezas: `code` y `tag` como los distingue page-widgets, y a dónde mandan datos (`data`). @return array<string,string[]> */
	private static function runs( array $tree ) {
		$out = array();
		self::each( $tree, function ( array $el ) use ( &$out ) {
			$set = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
			if ( ! $set ) {
				return;
			}
			$type     = (string) ( $el['widgetType'] ?? '' );
			$widget   = '' !== $type ? Digitalisimo_AI_Page_Widgets::shared( 'widget', $type ) : null;
			$controls = $widget && ! Digitalisimo_AI_Page_Widgets::shared( 'is_atomic', $widget ) ? Digitalisimo_AI_Page_Widgets::shared( 'controls_of', $widget ) : array();
			$name     = Digitalisimo_AI_Page_Widgets::shared( 'name_of', $el );
			foreach ( Digitalisimo_AI_Widget_Schema::sensitive( array_keys( $set ), $set, is_array( $controls ) ? $controls : array(), $type ) as $kind ) {
				$out[ 'lost' === $kind ? 'data' : $kind ][] = (string) $name;
			}
		} );
		return array_map( function ( $names ) { return array_values( array_unique( $names ) ); }, $out );
	}

	/* ------------------------------------------------------------------ */
	/* Leer.                                                                */
	/* ------------------------------------------------------------------ */

	protected static function read( $action, array $input ) {
		$input = self::only( $input, $action );
		$bad   = self::keys( $input, self::KEYS[ $action ], 'action ' . $action );
		if ( $bad ) {
			return $bad;
		}
		$what = (string) ( $input['what'] ?? 'templates' );
		if ( 'get' === $action ) {
			$post = self::template( $input, array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ) );
			if ( is_wp_error( $post ) ) {
				return $post;
			}
			$no = self::may( $post );
			return $no ? $no : ( 'settings' === $what || array_intersect( array( 'tab', 'section', 'control' ), array_keys( $input ) ) ? self::read_settings( $post, $input ) : self::read_one( $post ) );
		}
		if ( 'conditions' === $what ) {
			$kind = (string) ( $input['type'] ?? 'header' );
			$root = self::root( $kind );
			if ( '' === $root ) {
				return self::error( 'type', '' === self::class_of( $kind ) ? 'Este sitio no tiene ese tipo de plantilla.' : 'Ese tipo de plantilla no lleva condiciones: se ve donde se pone (insert, o el widget de plantilla).' );
			}
			$rows = Digitalisimo_AI_Template_Places::catalog( $root );
			$from = max( 0, (int) ( $input['desde'] ?? 0 ) );
			list( $show, $next ) = self::fit( array_slice( $rows, $from ), $from );
			return array( 'tipo' => $kind, 'forma' => 'include/<condicion> para que se vea ahí, exclude/<condicion> para que no', 'lo_normal' => self::KINDS[ $kind ][2], 'condiciones' => $show ) + $next;
		}
		if ( 'popup' === $what ) {
			return array( 'forma' => 'triggers y rules son objetos: grupo => true, false o sus campos. Hace falta al menos un disparador y una condición para que salga sola.' ) + Digitalisimo_AI_Popup_Rules::catalog();
		}
		return 'settings' === $what ? self::error( 'what', 'Los ajustes de una plantilla se piden con action get.' ) : self::read_all( $input );
	}

	/** Las primeras filas que caben, y desde dónde seguir. */
	private static function fit( array $rows, $from ) {
		$used = 0;
		$out  = array();
		foreach ( $rows as $i => $row ) {
			$used += strlen( (string) wp_json_encode( $row ) );
			if ( $out && $used > self::BUDGET ) {
				return array( $out, array( 'sigue_desde' => $from + $i ) );
			}
			$out[] = $row;
		}
		return array( $out, array() );
	}

	private static function read_all( array $input ) {
		$want  = (string) ( $input['status'] ?? '' );
		$kind  = (string) ( $input['type'] ?? '' );
		$seek  = self::norm( $input['search'] ?? '' );
		$posts = self::all( 'trash' === $want ? array( 'trash' ) : array( 'publish', 'draft', 'pending', 'private', 'future' ) );
		$posts = array_values( array_filter( $posts, function ( $post ) use ( $want, $kind, $seek ) {
			$on = 'publish' === $post->post_status;
			return ( '' === $kind || self::kind( $post ) === $kind ) && ! ( 'on' === $want && ! $on ) && ! ( 'off' === $want && $on ) && ( '' === $seek || false !== strpos( self::norm( $post->post_title ), $seek ) );
		} ) );
		$from = max( 0, (int) ( $input['desde'] ?? 0 ) );
		$rows = array_map( array( __CLASS__, 'row' ), array_slice( $posts, $from ) );
		list( $show, $next ) = self::fit( $rows, $from );
		$out = array( 'total' => count( $posts ), 'plantillas' => $show ) + $next;
		return $posts ? $out : $out + array( 'nota' => 'No hay plantillas así que tu usuario pueda editar.' );
	}

	private static function state_word( $post ) {
		$words = array( 'publish' => 'encendid' . self::end( $post ), 'trash' => 'en la papelera', 'private' => 'privad' . self::end( $post ), 'pending' => 'pendiente de revisión' );
		return $words[ $post->post_status ] ?? 'apagad' . self::end( $post );
	}

	private static function row( $post ) {
		$kind = self::kind( $post );
		$list = Digitalisimo_AI_Template_Places::clean( get_post_meta( $post->ID, Digitalisimo_AI_Template_Places::META, true ) );
		$out  = array( 'template_id' => (int) $post->ID, 'nombre' => self::clip( $post->post_title ), 'tipo' => $kind, 'estado' => self::state_word( $post ) );
		if ( '' === self::root( $kind ) ) {
			return $out;
		}
		$out['se_ve'] = ( 'publish' === $post->post_status ? '' : 'cuando se encienda: ' ) . Digitalisimo_AI_Template_Places::say( $list );
		if ( 'publish' === $post->post_status && $list ) {
			$hidden = self::hidden_by( $post, $list );
			if ( $hidden ) {
				$out['tapada'] = $hidden;
			}
		}
		if ( 'popup' === $kind ) {
			$says = Digitalisimo_AI_Popup_Rules::say( get_post_meta( $post->ID, Digitalisimo_AI_Popup_Rules::META, true ) );
			$out['sale'] = $says['triggers'] ? implode( '; ', $says['triggers'] ) . ( $says['rules'] ? ' (' . implode( '; ', $says['rules'] ) . ')' : '' ) : 'no sale sola: sólo si algo la abre (un enlace, un botón)';
		}
		return $out;
	}

	/** En qué lugares suyos se ve otra en su lugar: frases. @return string[] */
	private static function hidden_by( $post, array $list ) {
		$location = self::location( $post );
		if ( '' === $location || Digitalisimo_AI_Template_Places::shows_all( $location ) ) {
			return array();
		}
		self::$rows[ $location ] = self::$rows[ $location ] ?? Digitalisimo_AI_Template_Places::rows( $location );
		$by = array();
		foreach ( preg_grep( '#^include/#', $list ) as $one ) {
			$wins = Digitalisimo_AI_Template_Places::winner( self::$rows[ $location ], $one );
			if ( $wins && $wins !== (int) $post->ID ) {
				$by[ $wins ][] = 'en ' . Digitalisimo_AI_Template_Places::words( $one );
			}
		}
		return array_values( array_map( function ( $id, $where ) { return Digitalisimo_AI_Template_Places::some( $where ) . ' se ve ' . self::named( $id ); }, array_keys( $by ), $by ) );
	}

	private static function read_one( $post ) {
		$kind = self::kind( $post );
		$out  = self::row( $post );
		if ( '' !== self::root( $kind ) ) {
			$out['condiciones'] = Digitalisimo_AI_Template_Places::clean( get_post_meta( $post->ID, Digitalisimo_AI_Template_Places::META, true ) );
			if ( ! $out['condiciones'] ) {
				$out['lo_normal'] = self::KINDS[ $kind ][2];
			}
		}
		if ( 'popup' === $kind ) {
			$out += Digitalisimo_AI_Popup_Rules::read( get_post_meta( $post->ID, Digitalisimo_AI_Popup_Rules::META, true ) );
			$open = (array) get_post_meta( $post->ID, self::SETTINGS, true );
			if ( ! empty( $open['open_selector'] ) ) {
				$out['open_selector'] = (string) $open['open_selector'];
			}
		}
		if ( 'loop-item' === $kind ) {
			$out['fuente'] = (string) ( get_post_meta( $post->ID, self::SOURCE, true ) ?: 'post' );
		}
		$tree  = self::tree( $post->ID );
		$count = 0;
		self::each( $tree, function () use ( &$count ) { ++$count; }, false );
		$out['piezas'] = $count;
		$uses          = self::uses( $post->ID );
		if ( $uses ) {
			$out['se_usa_en'] = array_slice( $uses, 0, 12 );
		}
		if ( self::own_pending( $post->ID ) ) {
			$out['sin_publicar'] = 'Tienes cambios guardados sin publicar en ella: elementor/publish-document los publica.';
		}
		$out['contenido'] = 'Sus piezas: elementor/get-page-structure con post_id ' . (int) $post->ID . '.';
		$doc              = self::document( $post->ID );
		if ( $doc && method_exists( $doc, 'get_edit_url' ) && 'trash' !== $post->post_status ) {
			$out['editor'] = (string) $doc->get_edit_url();
		}
		// La descarga pide un permiso de un solo uso atado a la sesión: no pasa por el modelo. Se da la pantalla donde está.
		$out['exportar'] = array( 'donde' => admin_url( 'edit.php?post_type=' . self::CPT . '&elementor_library_type=' . rawurlencode( $kind ) ), 'como' => 'En esa pantalla, pasa el cursor sobre su nombre y pulsa «Exportar plantilla».' );
		return $out;
	}

	private static function settings_controls( $post ) {
		$doc = self::document( $post->ID );
		$all = $doc ? Digitalisimo_AI_Widget_Schema::controls( $doc ) : array();
		return array_filter( $all, function ( $key ) { return ! preg_match( self::NOT_SETTINGS, (string) $key ); }, ARRAY_FILTER_USE_KEY );
	}

	private static function read_settings( $post, array $input ) {
		$now  = get_post_meta( $post->ID, self::SETTINGS, true );
		$page = Digitalisimo_AI_Widget_Schema::page( self::settings_controls( $post ), $input, is_array( $now ) ? $now : array() );
		if ( is_wp_error( $page ) ) {
			return self::error( (string) $page->get_error_code(), str_replace( 'Ese widget', 'Esa plantilla', $page->get_error_message() ) );
		}
		return array( 'template_id' => (int) $post->ID, 'nombre' => self::clip( $post->post_title ) ) + $page;
	}

	/** Dónde está puesta o desde dónde se abre: «la página «Inicio»». @return string[] */
	private static function uses( $id ) {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) || ! method_exists( $wpdb, 'esc_like' ) ) {
			return array();
		}
		$id    = (int) $id;
		// Como lo guarda el constructor: el widget de plantilla y los listados, el código corto, la etiqueta dinámica de una
		// ventana (sus datos van codificados) y las acciones de un formulario o de una pieza.
		$forms = array( '"template_id":"' . $id . '"', '"template_id":' . $id, 'elementor-template id=\\"' . $id . '\\"', '%22popup%22%3A%22' . $id . '%22', '%22popup%22%3A' . $id, 'popup_id":"' . $id . '"' );
		$likes = array_map( function ( $form ) use ( $wpdb ) { return $wpdb->prepare( 'm.meta_value LIKE %s', '%' . $wpdb->esc_like( $form ) . '%' ); }, $forms );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type <> 'revision' AND p.post_status IN ('publish','private','draft','future','pending') AND p.ID <> %d AND (", self::DATA, $id ) . implode( ' OR ', $likes ) . ') LIMIT 60' ); // phpcs:ignore WordPress.DB
		// Y el código corto en una entrada o página sin el constructor.
		$rows  = array_merge( $rows, (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content AS meta_value FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_status IN ('publish','private','draft','future','pending') AND post_content LIKE %s LIMIT 60", '%' . $wpdb->esc_like( '[elementor-template ' ) . '%' ) ) ); // phpcs:ignore WordPress.DB
		$out   = array();
		foreach ( $rows as $row ) {
			if ( ! preg_match( '/("template_id":"?|elementor-template [^\]]*?id=\\\\?["\']?|%22popup%22%3A(?:%22)?|popup_id":")' . $id . '(?!\d)/', (string) $row->meta_value ) ) {
				continue;
			}
			$post  = get_post( (int) $row->ID );
			$out[] = ! $post || ! current_user_can( 'read_post', (int) $post->ID ) ? 'un contenido que tu usuario no puede ver' : ( self::CPT === $post->post_type ? self::named( $post ) : self::phrase( $post ) ) . ( 'publish' === $post->post_status ? '' : ' (sin publicar)' );
		}
		return array_values( array_unique( $out ) );
	}

	/* ------------------------------------------------------------------ */
	/* El plan.                                                             */
	/* ------------------------------------------------------------------ */

	/** Sin las claves de otra acción que llegan vacías: no piden nada. */
	private static function only( array $input, $action ) {
		return array_filter( $input, function ( $value, $key ) use ( $action ) { return in_array( $key, self::KEYS[ $action ], true ) || ! in_array( $value, array( null, '', array(), 0 ), true ); }, ARRAY_FILTER_USE_BOTH );
	}

	public static function plan( array $input ) {
		$action = (string) ( is_scalar( $input['action'] ?? '' ) ? ( $input['action'] ?? '' ) : '' );
		if ( ! isset( self::KEYS[ $action ] ) ) {
			return self::error( 'action', 'Esa acción no existe.' );
		}
		unset( $input['plan_seal'] );
		$input = self::only( $input, $action );
		$bad   = self::keys( $input, self::KEYS[ $action ], 'action ' . $action );
		if ( $bad ) {
			return $bad;
		}
		$can = self::can( $action, $input );
		if ( true !== $can ) {
			return $can;
		}
		if ( in_array( $action, array( 'create', 'save_section', 'import', 'insert' ), true ) ) {
			return call_user_func( array( __CLASS__, 'plan_' . $action ), $input );
		}
		$post = self::template( $input, 'restore' === $action ? array( 'trash' ) : null );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$no = self::may( $post, in_array( $action, array( 'trash', 'restore' ), true ) ? 'delete_post' : 'edit_post' );
		if ( $no ) {
			return $no;
		}
		if ( 'duplicate' === $action ) {
			return self::plan_duplicate( $post, $input );
		}
		$lock = self::busy_with( $post );
		if ( $lock ) {
			return $lock;
		}
		if ( 'trash' === $action || 'restore' === $action ) {
			return self::plan_bin( $post, $action );
		}
		$was  = self::fields( $post->ID, self::FIELDS[ $action ] );
		$plan = array( 'action' => $action, 'post' => $post, 'was' => $was );
		$made = call_user_func( array( __CLASS__, 'plan_' . $action ), $post, $input, $was );
		if ( is_wp_error( $made ) || isset( $made['nothing'] ) ) {
			return $made;
		}
		return self::with_effects( $made + $plan, self::seen( $post->ID, $was ), self::seen( $post->ID, $made['write'] ) );
	}

	/** Otra persona la tiene abierta en el editor: al guardar pisaría esto. */
	private static function busy_with( $post ) {
		$who = Digitalisimo_AI_Page_Widgets::shared( 'locked_by', $post->ID );
		return '' !== (string) $who ? self::error( 'locked', $who . ' tiene abiert' . self::end( $post ) . ' ' . self::named( $post ) . ' en el editor ahora: inténtalo cuando la cierre. No cambié nada.', 409 ) : null;
	}

	/** Un nombre nuevo, o el error. */
	private static function title( $raw, $default = null ) {
		$title = self::clean( $raw, 190 );
		if ( '' === $title ) {
			return null !== $default ? $default : self::error( 'title', 'Falta title: el nombre.' );
		}
		// Como lo guardaría WordPress con los permisos de esta persona.
		return self::would_save( 'post_title', $title );
	}

	private static function plan_rename( $post, array $input, array $was ) {
		$title = self::title( $input['title'] ?? '' );
		if ( is_wp_error( $title ) ) {
			return $title;
		}
		if ( $title === $was['title'] ) {
			return self::nothing( self::ucfirst( self::named( $post ) ) . ' ya se llama así.' );
		}
		return array( 'write' => array( 'title' => $title ), 'text' => 'Voy a cambiarle el nombre a ' . self::named( $post ) . ': se llamará «' . self::clip( $title ) . '». En tu sitio no se nota.' );
	}

	/** Las condiciones pedidas para un tipo, comprobadas. @return string[]|WP_Error */
	private static function wanted( $raw, $kind ) {
		$root = self::root( $kind );
		if ( '' === $root ) {
			return self::error( 'conditions', self::ucfirst( self::KINDS[ $kind ][0] ) . ' no lleva condiciones: se ve donde se pone (insert, o el widget de plantilla).' );
		}
		$list = Digitalisimo_AI_Template_Places::check( $raw, $root );
		return is_string( $list ) ? self::error( 'conditions', $list . ' No cambié nada.' ) : $list;
	}

	private static function plan_conditions( $post, array $input, array $was ) {
		if ( ! array_key_exists( 'conditions', $input ) ) {
			return self::error( 'conditions', 'Falta conditions: la lista completa de dónde se ve, por ejemplo ["include/general"]. Vacía es en ningún lado.' );
		}
		$list = self::wanted( $input['conditions'], self::kind( $post ) );
		if ( is_wp_error( $list ) ) {
			return $list;
		}
		$old = Digitalisimo_AI_Template_Places::clean( $was['conditions'] );
		if ( $list === $old ) {
			return self::nothing( self::ucfirst( self::named( $post ) ) . ' ya se ve ' . Digitalisimo_AI_Template_Places::say( $list ) . '.' );
		}
		$P    = 'Digitalisimo_AI_Template_Places';
		$rows = array();
		foreach ( array( 'Deja de estar' => array_diff( $old, $list ), 'Se agrega' => array_diff( $list, $old ) ) as $what => $some ) {
			foreach ( $some as $one ) {
				$rows[] = array( $what, ( 0 === strpos( $one, 'exclude/' ) ? 'excepción: no se ve en ' : 'se ve en ' ) . $P::words( $one ) );
			}
		}
		return array( 'write' => array( 'conditions' => $list ? $list : null ), 'details' => $rows, 'text' => 'Voy a cambiar dónde se ve ' . self::named( $post ) . ': antes, ' . $P::say( $old ) . '; ahora, ' . $P::say( $list ) . '.' );
	}

	private static function plan_settings( $post, array $input, array $was ) {
		$popup = 'popup' === self::kind( $post );
		$rules = array_intersect_key( $input, array( 'triggers' => 1, 'rules' => 1 ) );
		if ( $rules && ! $popup ) {
			return self::error( 'not_popup', 'Los disparadores y las reglas son de las ventanas emergentes, y ' . self::named( $post ) . ' no es una.' );
		}
		if ( ! $rules && empty( $input['settings'] ) ) {
			return self::error( 'settings', 'Falta qué cambiar: settings (get con what settings los da)' . ( $popup ? ', triggers o rules' : '' ) . '.' );
		}
		$write = $rows = $parts = $warns = array();
		$kinds = array();
		if ( ! empty( $input['settings'] ) ) {
			if ( ! is_array( $input['settings'] ) ) {
				return self::error( 'settings', 'settings va como un objeto: ajuste => valor.' );
			}
			if ( self::own_pending( $post->ID ) ) {
				return self::error( 'pending', 'Tienes cambios tuyos sin publicar en ' . self::named( $post ) . ', y al publicarlos estos ajustes volverían a como estaban. Publícalos primero (elementor/publish-document). No cambié nada.', 409 );
			}
			$controls = self::settings_controls( $post );
			$now      = is_array( $was['settings'] ) ? $was['settings'] : array();
			$done     = Digitalisimo_AI_Widget_Schema::validate( $input['settings'], $controls, $now );
			if ( $done['errors'] ) {
				return self::error( 'settings', str_replace( 'en este widget', 'en esta plantilla', implode( ' ', array_slice( $done['errors'], 0, 4 ) ) ) . ' No cambié nada.' );
			}
			if ( $done['changed'] ) {
				$write['settings'] = $done['settings'];
				$kinds             = array_values( array_intersect( array( 'code', 'tag' ), Digitalisimo_AI_Widget_Schema::sensitive( $done['changed'], $done['settings'], $controls, '', $now ) ) );
				$hidden            = Digitalisimo_AI_Widget_Schema::hidden( $done['changed'], $done['settings'], $controls );
				foreach ( $done['changed'] as $key ) {
					$label   = trim( wp_strip_all_tags( (string) ( $controls[ $key ]['label'] ?? '' ) ) );
					$label   = '' !== $label ? $label : str_replace( '_', ' ', trim( $key, '_' ) );
					$rows[]  = array( self::clip( $label, 60 ), isset( $done['settings'][ $key ] ) ? (string) Digitalisimo_AI_Page_Widgets::shared( 'value_words', $done['settings'][ $key ], false, 200 ) : 'el de fábrica' );
					$parts[] = $label;
				}
				if ( $hidden ) {
					$warns[] = 'No se notará mientras no cambies otro ajuste del que depende: ' . self::join( array_slice( array_keys( $hidden ), 0, 4 ) ) . '.';
				}
			}
		}
		$text = '';
		if ( $rules ) {
			$next = Digitalisimo_AI_Popup_Rules::merge( $was['popup'], $rules );
			if ( is_string( $next ) ) {
				return self::error( 'rules', $next . ' No cambié nada.' );
			}
			if ( Digitalisimo_AI_Popup_Rules::read( $next ) !== Digitalisimo_AI_Popup_Rules::read( $was['popup'] ) ) {
				$write['popup'] = $next;
				$old            = Digitalisimo_AI_Popup_Rules::say( $was['popup'] );
				$new            = Digitalisimo_AI_Popup_Rules::say( $next );
				$text           = ' ' . self::popup_words( $new );
				foreach ( array( 'triggers' => 'Cuándo sale', 'rules' => 'Límite' ) as $part => $what ) {
					foreach ( array_unique( array_merge( array_keys( $old[ $part ] ), array_keys( $new[ $part ] ) ) ) as $group ) {
						if ( ( $old[ $part ][ $group ] ?? '' ) !== ( $new[ $part ][ $group ] ?? '' ) ) {
							$rows[] = array( $what, isset( $new[ $part ][ $group ] ) ? $new[ $part ][ $group ] . ( isset( $old[ $part ][ $group ] ) ? ' (antes: ' . $old[ $part ][ $group ] . ')' : '' ) : 'ya no: ' . $old[ $part ][ $group ] );
						}
					}
				}
				if ( ! Digitalisimo_AI_Template_Places::clean( get_post_meta( $post->ID, Digitalisimo_AI_Template_Places::META, true ) ) ) {
					$warns[] = 'No saldrá sola hasta que digas en qué páginas.';
				}
			}
		}
		if ( ! $write ) {
			return self::nothing( self::ucfirst( self::named( $post ) ) . ' ya está así.' );
		}
		$live = 'publish' === $post->post_status;
		return array(
			'write'   => $write,
			'details' => $rows,
			'kinds'   => $kinds,
			'text'    => 'Voy a cambiar ' . self::named( $post ) . ( $parts ? ' (' . self::join( array_map( function ( $p ) { return self::clip( $p, 40 ); }, array_slice( $parts, 0, 8 ) ) ) . ( count( $parts ) > 8 ? ' y ' . ( count( $parts ) - 8 ) . ' ajustes más' : '' ) . ')' : '' ) . '.' . $text . ( $live ? ' Se nota en tu sitio en cuanto lo confirmes.' : ' Está apagad' . self::end( $post ) . ': no se verá hasta que l' . self::end( $post ) . ' enciendas.' ) . ( $warns ? ' Ojo: ' . implode( ' ', $warns ) : '' ),
		);
	}

	/** «Saldrá a los 3 segundos de abrir la página; como máximo una vez al día…». */
	private static function popup_words( array $says ) {
		return ( $says['triggers'] ? 'Saldrá ' . self::join( array_values( $says['triggers'] ), ' o ' ) . ( $says['rules'] ? '; ' . implode( '; ', $says['rules'] ) : '' ) : 'No saldrá sola: sólo si algo la abre (un enlace, un botón)' ) . '.';
	}

	private static function plan_turn_on( $post ) {
		if ( 'publish' === $post->post_status ) {
			return self::nothing( self::ucfirst( self::named( $post ) ) . ' ya está encendid' . self::end( $post ) . '.' . ( self::own_pending( $post->ID ) ? ' Tus cambios sin publicar en ella se publican con elementor/publish-document.' : '' ) );
		}
		if ( ! self::tree( $post->ID ) ) {
			return self::error( 'empty', self::ucfirst( self::named( $post ) ) . ' está vacía: si la enciendo, ahí no se vería nada. Ponle contenido primero (digitalisimo-ia/page-widgets o elementor/build-composition con post_id ' . (int) $post->ID . ').' );
		}
		$kind = self::kind( $post );
		$list = Digitalisimo_AI_Template_Places::clean( get_post_meta( $post->ID, Digitalisimo_AI_Template_Places::META, true ) );
		$e    = self::end( $post );
		$text = 'Voy a encender ' . self::named( $post ) . '.';
		if ( '' === self::root( $kind ) ) {
			$text .= ' Se ve sólo donde esté puesta.';
		} elseif ( $list ) {
			$text .= ' Se verá ' . Digitalisimo_AI_Template_Places::say( $list ) . '.';
		} elseif ( 'popup' === $kind ) {
			$text .= ' No tiene páginas asignadas: sólo se abrirá desde un enlace o un botón que la llame.';
		} else {
			$text .= ' No tiene dónde verse todavía: falta decir en qué partes de tu sitio.';
		}
		if ( 'popup' === $kind && $list ) {
			$text .= ' ' . self::popup_words( Digitalisimo_AI_Popup_Rules::say( get_post_meta( $post->ID, Digitalisimo_AI_Popup_Rules::META, true ) ) );
		}
		$ack = '';
		if ( 'single' === self::location( $post ) && 'error-404' !== $kind && $list ) {
			$body = false;
			self::each( self::tree( $post->ID ), function ( array $el ) use ( &$body ) { $body = $body || preg_match( '/(post|product)-content|product-data-tabs|nz-content|page-content/', (string) ( $el['widgetType'] ?? '' ) ); } );
			if ( ! $body ) {
				$text .= ' Ojo: no lleva la pieza que muestra el contenido, así que lo escrito en esas páginas dejaría de verse.';
				$ack   = 'Sí, sé que ahí no se verá lo escrito en cada página.';
			}
		}
		return array( 'write' => array( 'status' => array( 'post_status' => 'publish' ) ), 'text' => $text, 'ack' => $ack );
	}

	private static function plan_turn_off( $post ) {
		if ( 'publish' !== $post->post_status ) {
			return self::nothing( self::ucfirst( self::named( $post ) ) . ' ya está apagad' . self::end( $post ) . '.' );
		}
		return array( 'write' => array( 'status' => array( 'post_status' => 'draft' ) ), 'text' => 'Voy a apagar ' . self::named( $post ) . ': deja de verse en tu sitio y queda guardad' . self::end( $post ) . ' para encenderl' . self::end( $post ) . ' cuando quieras.' . self::used_words( $post ) );
	}

	private static function used_words( $post ) {
		$uses = self::uses( $post->ID );
		return $uses ? ' Ojo: se usa en ' . Digitalisimo_AI_Template_Places::some( $uses, 5 ) . ', y ahí ' . ( 'popup' === self::kind( $post ) ? 'dejaría de abrirse.' : 'dejaría de salir.' ) : '';
	}

	private static function plan_bin( $post, $action ) {
		$was  = self::fields( $post->ID, array( 'status' ) );
		$plan = array( 'action' => $action, 'post' => $post, 'was' => $was, 'write' => array( 'status' => array( 'post_status' => 'trash' === $action ? 'trash' : 'draft' ) ) );
		if ( 'restore' === $action ) {
			return $plan + array( 'text' => 'Voy a sacar de la papelera ' . self::named( $post ) . '. Queda apagad' . self::end( $post ) . ': no se ve hasta que l' . self::end( $post ) . ' enciendas.' );
		}
		if ( ! self::bin_on() ) {
			$plan += array( 'forever' => true, 'text' => 'Voy a borrar para siempre ' . self::named( $post ) . '. En este sitio la papelera está apagada: no se puede recuperar.' . self::used_words( $post ), 'ack' => 'Sí, quiero borrarla para siempre.' );
		} else {
			$plan += array( 'text' => 'Voy a mandar a la papelera ' . self::named( $post ) . '. De ahí se puede sacar.' . self::used_words( $post ) );
		}
		return self::with_effects( $plan, self::seen( $post->ID, $was ), self::seen( $post->ID, $plan['write'] ) );
	}

	/* ------------------------------------------------------------------ */
	/* Qué se nota en el sitio.                                             */
	/* ------------------------------------------------------------------ */

	/** Cómo se ve una plantilla con esos campos (lo que no traen, como está): ¿encendida?, dónde y con qué prioridad. */
	private static function seen( $id, array $fields ) {
		$post     = get_post( (int) $id );
		$status   = is_array( $fields['status'] ?? null ) ? $fields['status']['post_status'] : $post->post_status;
		$list     = array_key_exists( 'conditions', $fields ) ? $fields['conditions'] : get_post_meta( (int) $id, Digitalisimo_AI_Template_Places::META, true );
		$settings = array_key_exists( 'settings', $fields ) ? $fields['settings'] : get_post_meta( (int) $id, self::SETTINGS, true );
		$manual   = is_array( $settings ) ? ( $settings['digitalisimo_tb_priority'] ?? 0 ) : 0;
		return array( 'on' => 'publish' === $status, 'list' => Digitalisimo_AI_Template_Places::clean( $list ), 'priority' => is_numeric( $manual ) && $manual >= 1 && $manual <= 99 ? (int) $manual : 0 );
	}

	/**
	 * Le agrega al plan lo que se nota: qué plantilla deja de verse, dónde queda un hueco y qué código empieza o deja de
	 * correr. Con `$strict`, no deja que una cabecera sin logo quite la que lo lleva (al deshacer sólo se dice).
	 */
	private static function with_effects( array $plan, array $a, array $b, $strict = true ) {
		$post = $plan['post'];
		$plan += array( 'ack' => '', 'kinds' => array(), 'details' => array(), 'final' => '', 'design' => self::design_of( $post->ID ) );
		if ( $a === $b && ! $plan['kinds'] ) {
			return $plan;
		}
		$P        = 'Digitalisimo_AI_Template_Places';
		$location = self::location( $post );
		$shown    = array( $a['on'] && $a['list'], $b['on'] && $b['list'] );
		$stirs    = array();
		$more     = array();
		if ( $a !== $b && '' !== $location && ( $shown[0] || $shown[1] ) && ! $P::shows_all( $location ) ) {
			$now    = $P::rows( $location );
			$before = $now;
			unset( $before[ $post->ID ] );
			// Al encenderla por primera vez WordPress le pone la fecha de ese momento: queda como la más nueva.
			$date   = '0000-00-00 00:00:00' === (string) ( $post->post_date_gmt ?? '' ) ? '9999' : (string) $post->post_date;
			$others = $before;
			if ( $shown[0] ) {
				$before = isset( $now[ $post->ID ] ) ? $now : $P::sorted( $before + array( $post->ID => array( 'list' => $a['list'], 'date' => $date, 'priority' => $a['priority'] ) ) );
			}
			$after = $P::sorted( $shown[1] ? $others + array( $post->ID => array( 'list' => $b['list'], 'date' => $date, 'priority' => $b['priority'] ) ) : $others );
			$said  = array();
			$ends  = array();
			foreach ( $P::spots( $before, $after ) as $spot ) {
				$was = $P::winner( $before, $spot );
				$is  = $P::winner( $after, $spot );
				$ends[ $spot ] = $is;
				if ( $was === $is ) {
					if ( $is && $is !== (int) $post->ID && $shown[1] && in_array( $spot, $b['list'], true ) ) {
						$said['tapada'][ $is ][] = $spot;
					}
					continue;
				}
				$said[ $is === (int) $post->ID ? 'gana' : ( $was === (int) $post->ID ? 'cede' : 'otra' ) ][ $is === (int) $post->ID ? $was : $is ][] = $spot;
				$stirs[ $was ] = $stirs[ $is ] = true;
				if ( 'header' === $location && $was && $is && self::has_logo( $was ) && ! self::has_logo( $is ) ) {
					if ( $strict ) {
						return self::error( 'logo', self::ucfirst( self::named( $is ) ) . ' no lleva el logo, y quedaría en lugar de ' . self::named( $was ) . ', que sí lo lleva: tu sitio perdería el logo de arriba. No cambié nada. Agrégaselo primero (digitalisimo-ia/page-widgets, add, widget_type theme-site-logo, post_id ' . $is . ').' );
					}
					$more[]      = 'Con esto la cabecera se queda sin logo.';
					$plan['ack'] = 'Sí, sé que se queda sin logo.';
				}
			}
			$where = function ( array $spots, $id = null ) use ( $P, $ends ) {
				// Con «todo el sitio» lo demás sobra; la portada sólo se nombra si es lo único.
				$spots = in_array( 'include/general', $spots, true ) ? array( 'include/general' ) : ( count( $spots ) > 1 ? array_diff( $spots, array( $P::FRONT ) ) : $spots );
				$but   = null !== $id && in_array( 'include/general', $spots, true ) ? array_diff( array_keys( array_diff( $ends, array( $id ) ) ), array( $P::FRONT ) ) : array();
				$say   = function ( $one ) use ( $P ) { return 'en ' . $P::words( $one ); };
				return $P::some( array_map( $say, $spots ) ) . ( $but ? ' (salvo ' . $P::some( array_map( $say, $but ) ) . ')' : '' );
			};
			foreach ( $said['gana'] ?? array() as $id => $spots ) {
				if ( $id ) {
					$more[] = self::ucfirst( $where( $spots, (int) $post->ID ) ) . ' deja de verse ' . self::named( $id ) . ', porque ' . ( 'o' === self::end( $post ) ? 'éste' : 'ésta' ) . ' queda en su lugar.';
				}
			}
			$left = $said['cede'] ?? array();
			foreach ( $said['otra'] ?? array() as $id => $spots ) {
				$left[ $id ] = array_merge( $left[ $id ] ?? array(), $spots );
			}
			foreach ( $left as $id => $spots ) {
				if ( $id ) {
					$more[] = self::ucfirst( $where( $spots, (int) $id ) ) . ' se verá ' . self::named( $id ) . '.';
				} elseif ( in_array( $location, array( 'header', 'footer' ), true ) ) {
					$what          = 'header' === $location ? 'cabecera' : 'pie de página';
					$more[]        = self::ucfirst( $where( $spots ) ) . ' no quedará ' . ( 'header' === $location ? 'ninguna cabecera hecha con el constructor, con su menú y su logo' : 'ningún pie hecho con el constructor' ) . ': se verá ' . ( 'header' === $location ? 'la' : 'el' ) . ' del tema, si tiene.';
					$plan['ack']   = 'Sí, sé que mi sitio se queda sin ' . ( 'header' === $location ? 'esa ' : 'ese ' ) . $what . '.';
				} else {
					$more[] = self::ucfirst( $where( $spots ) ) . ' se verá el diseño de tu tema.';
				}
			}
			foreach ( $said['tapada'] ?? array() as $id => $spots ) {
				$more[] = 'Ojo: ' . $where( $spots ) . ' seguirá viéndose ' . self::named( $id ) . ', que manda ahí.';
			}
		} elseif ( $shown[0] !== $shown[1] || ( $shown[1] && $a['list'] !== $b['list'] ) ) {
			$stirs[ $post->ID ] = true;
		}
		if ( ! $b['on'] && 'conditions' === $plan['action'] ) {
			$more[] = 'Está apagad' . self::end( $post ) . ': no se verá hasta que l' . self::end( $post ) . ' enciendas.';
		}
		if ( $shown[0] !== $shown[1] || ( $shown[1] && $a['list'] !== $b['list'] ) ) {
			if ( preg_grep( '#^include/general$#', array_merge( $shown[0] ? $a['list'] : array(), $shown[1] ? $b['list'] : array() ) ) ) {
				$more[] = 'Afecta a todo tu sitio.';
			}
		}
		// Lo que empieza o deja de correr en cada plantilla que cambia de lugar.
		$code = array();
		foreach ( array_keys( $stirs ) as $id ) {
			$runs = $id ? self::runs( self::tree( $id ) ) : array();
			$list = array_merge( $runs['code'] ?? array(), $runs['tag'] ?? array() );
			if ( $list ) {
				$code[] = self::named( $id ) . ' (' . Digitalisimo_AI_Template_Places::some( $list, 4 ) . ')';
			}
		}
		if ( $code ) {
			$plan['kinds'][] = 'code';
			$more[]          = 'Lleva código que con esto empieza o deja de correr en el equipo de tus visitantes: ' . self::join( $code ) . '.';
		}
		if ( $plan['kinds'] && '' === $plan['ack'] ) {
			$plan['ack'] = 'Sí, sé qué código es y quiero hacerlo.';
		}
		$plan['text'] .= $more ? ' ' . implode( ' ', $more ) : '';
		// El estado de las demás entra en la huella: si otra plantilla cambió, la tarjeta ya no dice la verdad.
		$plan['around'] = '' !== $location ? md5( (string) wp_json_encode( $P::rows( $location ) ) ) : '';
		return $plan;
	}

	/* ------------------------------------------------------------------ */
	/* Las nuevas.                                                          */
	/* ------------------------------------------------------------------ */

	private static function plan_create( array $input ) {
		$kind = (string) ( $input['type'] ?? '' );
		if ( ! isset( self::KINDS[ $kind ] ) || in_array( $kind, self::NOT_NEW, true ) || '' === self::class_of( $kind ) ) {
			$have = array_values( array_filter( array_diff( array_keys( self::KINDS ), self::NOT_NEW ), array( __CLASS__, 'class_of' ) ) );
			return self::error( 'type', '' === $kind ? 'Falta type: ' . implode( ', ', $have ) . '.' : ( in_array( $kind, self::NOT_NEW, true ) ? 'Eso no se crea vacío: se guarda desde una página (save_section).' : 'Este sitio no tiene plantillas de tipo «' . self::clip( $kind, 40 ) . '». Hay: ' . implode( ', ', $have ) . '.' ) );
		}
		$title = self::title( $input['title'] ?? '' );
		if ( is_wp_error( $title ) ) {
			return $title;
		}
		$meta = array();
		$text = 'Voy a crear ' . self::KINDS[ $kind ][0] . ' «' . self::clip( $title ) . '», vacía y apagada: no se ve en tu sitio.';
		if ( array_key_exists( 'conditions', $input ) ) {
			$list = self::wanted( $input['conditions'], $kind );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			if ( $list ) {
				$meta[ Digitalisimo_AI_Template_Places::META ] = $list;
				$text .= ' Cuando la enciendas se verá ' . Digitalisimo_AI_Template_Places::say( $list ) . '.';
			}
		}
		$rules = array_intersect_key( $input, array( 'triggers' => 1, 'rules' => 1 ) );
		if ( $rules ) {
			if ( 'popup' !== $kind ) {
				return self::error( 'not_popup', 'triggers y rules son sólo de una ventana emergente (type popup).' );
			}
			$next = Digitalisimo_AI_Popup_Rules::merge( array(), $rules );
			if ( is_string( $next ) ) {
				return self::error( 'rules', $next . ' No cambié nada.' );
			}
			$meta[ Digitalisimo_AI_Popup_Rules::META ] = $next;
			$text .= ' ' . self::popup_words( Digitalisimo_AI_Popup_Rules::say( $next ) );
		}
		if ( isset( $input['source'] ) && '' !== $input['source'] ) {
			$valid = array( 'post', 'post_taxonomy' );
			$valid = function_exists( 'WC' ) || class_exists( 'WooCommerce', false ) ? array_merge( $valid, array( 'product', 'product_taxonomy' ) ) : $valid;
			if ( 'loop-item' !== $kind || ! in_array( $input['source'], $valid, true ) ) {
				return self::error( 'source', 'loop-item' !== $kind ? 'source es sólo de una pieza de listados (type loop-item).' : 'source va como ' . implode( ', ', $valid ) . '.' );
			}
			$meta[ self::SOURCE ] = $input['source'];
		}
		return array( 'action' => 'create', 'kind' => $kind, 'title' => $title, 'meta' => $meta, 'text' => $text, 'ack' => '' );
	}

	private static function plan_duplicate( $post, array $input ) {
		if ( ! class_exists( 'Digitalisimo_Elements_Duplicator' ) || ! is_callable( array( 'Digitalisimo_Elements_Duplicator', 'duplicate' ) ) ) {
			return self::error( 'no_builder', 'Para duplicar hace falta DIGITALÍSIMO Elements al día.', 503 );
		}
		$title = self::title( $input['title'] ?? '', self::would_save( 'post_title', self::clip( $post->post_title, 170 ) . ' (copia)' ) );
		return array( 'action' => 'duplicate', 'post' => $post, 'title' => $title, 'print' => self::whole( $post ), 'text' => 'Voy a duplicar ' . self::named( $post ) . '. La copia se llamará «' . self::clip( $title ) . '» y queda apagada y sin lugar donde verse, para que no le quite el suyo a la otra.', 'ack' => '' );
	}

	/** Lo guardado de una página, como lo ve esta persona en el constructor. @return array{0:object,1:array}|WP_Error */
	private static function page( array $input ) {
		$post = Digitalisimo_AI_Page_Widgets::shared( 'document', $input['post_id'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$tree = Digitalisimo_AI_Page_Widgets::shared( 'tree', $post->ID );
		return is_wp_error( $tree ) ? $tree : array( $post, $tree );
	}

	private static function plan_save_section( array $input ) {
		$page = self::page( $input );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		list( $post, $tree ) = $page;
		$from = self::CPT === $post->post_type ? self::named( $post ) : self::phrase( $post );
		$el   = (string) ( $input['element_id'] ?? '' );
		$kind = 'page';
		if ( '' !== $el ) {
			$hit = Digitalisimo_AI_Page_Widgets::shared( 'locate', $tree, $el );
			if ( ! $hit ) {
				return self::error( 'not_found', 'No encontré esa parte («' . self::clip( $el, 40 ) . '») en ' . $from . ': usa un id de elementor/get-page-structure.' );
			}
			$kind = (string) ( $hit['node']['elType'] ?? '' );
			if ( 'section' !== $kind && 'container' !== $kind ) {
				return self::error( 'not_section', 'Sólo se guardan secciones y contenedores, y eso es ' . Digitalisimo_AI_Page_Widgets::shared( 'name_of', $hit['node'] ) . ': usa el contenedor donde está' . ( '' !== $hit['parent'] ? ' (' . $hit['parent'] . ')' : '' ) . '.' );
			}
			$node            = $hit['node'];
			$node['isInner'] = false;
			$tree            = array( $node );
		}
		if ( '' === self::class_of( $kind ) ) {
			return self::error( 'type', 'Este sitio no puede guardar eso como plantilla.' );
		}
		if ( ! $tree ) {
			return self::error( 'empty', self::ucfirst( $from ) . ' está vacía: no hay nada que guardar.' );
		}
		$title = self::title( $input['title'] ?? '' );
		if ( is_wp_error( $title ) ) {
			return $title;
		}
		$dirty = Digitalisimo_AI_Page_Widgets::shared( 'scrubbed', $tree, array() );
		if ( '' !== (string) $dirty ) {
			return self::error( 'sanitized', $dirty, 409 );
		}
		$settings = 'page' === $kind ? get_post_meta( $post->ID, self::SETTINGS, true ) : array();
		return array( 'action' => 'save_section', 'kind' => $kind, 'title' => $title, 'meta' => array(), 'tree' => $tree, 'print' => md5( (string) wp_json_encode( $tree ) ), 'settings' => self::own_settings( $settings ), 'text' => 'Voy a guardar ' . ( 'page' === $kind ? 'todo lo de ' . $from : 'esa sección de ' . $from ) . ' en tu biblioteca de plantillas, como «' . self::clip( $title ) . '», para usarla en otras páginas. La página no cambia.' . self::keys_words( $tree ), 'ack' => '' );
	}

	/** Los ajustes de una página que viajan con su copia: los de diseño, no su título ni su estado. */
	private static function own_settings( $settings ) {
		return is_array( $settings ) ? array_filter( $settings, function ( $key ) { return ! preg_match( self::NOT_SETTINGS, (string) $key ); }, ARRAY_FILTER_USE_KEY ) : array();
	}

	/** Si lo que se copia lleva la clave de un servicio, se dice. */
	private static function keys_words( array $tree ) {
		$runs = self::runs( $tree );
		return ( ! empty( $runs['key'] ) ? ' Lleva puesta la clave de un servicio (' . Digitalisimo_AI_Template_Places::some( $runs['key'], 3 ) . '): se copia con ella.' : '' ) . ( ! empty( $runs['code'] ) ? ' Lleva código (' . Digitalisimo_AI_Template_Places::some( $runs['code'], 3 ) . ').' : '' );
	}

	/** Lo delicado de unas piezas que entran, para la tarjeta: [ texto, casilla ]. Lo de este mismo sitio sólo la pide si corre algo. */
	private static function risks( array $tree, $foreign = true ) {
		$runs  = self::runs( $tree );
		$parts = array();
		if ( ! empty( $runs['code'] ) || ! empty( $runs['tag'] ) ) {
			$parts[] = 'Lleva código que correrá en tu sitio y en el equipo de tus visitantes (' . Digitalisimo_AI_Template_Places::some( array_merge( $runs['code'] ?? array(), $runs['tag'] ?? array() ), 4 ) . ').';
		}
		if ( ! empty( $runs['data'] ) ) {
			$parts[] = 'Lleva a dónde se mandan los datos de tus clientes (' . Digitalisimo_AI_Template_Places::some( $runs['data'], 4 ) . '): revisa que sea a ti.';
		}
		if ( ! empty( $runs['key'] ) ) {
			$parts[] = 'Lleva la clave de un servicio (' . Digitalisimo_AI_Template_Places::some( $runs['key'], 3 ) . ').';
		}
		return array( $parts ? ' ' . implode( ' ', $parts ) : '', $foreign && $parts || ! empty( $runs['code'] ) || ! empty( $runs['tag'] ) ? 'Sí, sé de dónde viene y quiero ponerlo.' : '' );
	}

	private static function plan_import( array $input ) {
		$raw  = $input['json'] ?? '';
		$text = is_string( $raw ) ? trim( $raw ) : (string) wp_json_encode( $raw );
		if ( '' === $text ) {
			return self::error( 'json', 'Falta json: lo que hay dentro del archivo exportado. Si la persona tiene el archivo, lo más fácil es subirlo ella en ' . admin_url( 'edit.php?post_type=' . self::CPT ) . ' («Importar plantillas»).' );
		}
		if ( strlen( $text ) > self::MAX_IMPORT ) {
			return self::error( 'json', 'Ese archivo es demasiado grande para traerlo por aquí: súbelo en ' . admin_url( 'edit.php?post_type=' . self::CPT ) . '.' );
		}
		$data = json_decode( $text, true );
		$tree = is_array( $data ) && is_array( $data['content'] ?? null ) ? array_values( $data['content'] ) : null;
		if ( ! $tree || array_filter( $tree, function ( $el ) { return ! is_array( $el ) || empty( $el['elType'] ); } ) ) {
			return self::error( 'json', 'Eso no es una plantilla exportada del constructor (o llegó cortada): le falta su contenido.' );
		}
		$kind = (string) ( is_scalar( $data['type'] ?? '' ) ? $data['type'] : '' );
		if ( '' === self::class_of( $kind ) ) {
			return self::error( 'type', 'Ese archivo es de un tipo que este sitio no tiene («' . self::clip( $kind, 40 ) . '»).' );
		}
		$lost = Digitalisimo_AI_Page_Widgets::shared( 'unregistered', $tree );
		if ( $lost ) {
			return self::error( 'would_lose', 'Esa plantilla usa piezas que este sitio no tiene (' . self::join( array_slice( array_values( array_unique( $lost ) ), 0, 5 ) ) . '): al traerla se perderían. Activa primero ese complemento.' );
		}
		$settings = self::own_settings( $data['page_settings'] ?? array() );
		$dirty    = Digitalisimo_AI_Page_Widgets::shared( 'scrubbed', $tree, array() );
		if ( '' !== (string) $dirty ) {
			return self::error( 'sanitized', $dirty, 409 );
		}
		$title = self::title( $input['title'] ?? '', self::title( $data['title'] ?? '', 'Plantilla importada' ) );
		$count = 0;
		self::each( $tree, function () use ( &$count ) { ++$count; }, false );
		preg_match_all( '#https?:\\\\?/\\\\?/([a-z0-9.\-]+)[^"\s]*?\.(?:jpe?g|png|gif|webp|svg|avif|mp4)#i', $text, $m );
		$hosts = array_diff( array_unique( array_map( 'strtolower', $m[1] ) ), array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) );
		list( $risk, $ack ) = self::risks( $tree );
		if ( Digitalisimo_AI_Content_Parts::runs( $settings ) ) {
			$risk .= ' Sus ajustes llevan código.';
			$ack   = 'Sí, sé de dónde viene y quiero ponerlo.';
		}
		return array( 'action' => 'import', 'kind' => $kind, 'title' => $title, 'json' => md5( $text ), 'meta' => array(), 'text' => 'Voy a traer ' . self::KINDS[ $kind ][0] . ' «' . self::clip( $title ) . '», de ' . self::count_words( $count, 'pieza', 'piezas' ) . '. Queda apagada y sin lugar donde verse.' . ( $hosts ? ' Al decir que sí, tu sitio bajará sus fotos de ' . Digitalisimo_AI_Template_Places::some( $hosts, 4 ) . '.' : '' ) . $risk, 'ack' => $ack );
	}

	/* ------------------------------------------------------------------ */
	/* Insertar en una página.                                              */
	/* ------------------------------------------------------------------ */

	private static function plan_insert( array $input ) {
		$from = self::template( $input );
		if ( is_wp_error( $from ) ) {
			return $from;
		}
		$no = self::may( $from );
		if ( $no ) {
			return $no;
		}
		$page = self::page( $input );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		list( $post, $tree ) = $page;
		$where = self::CPT === $post->post_type ? self::named( $post ) : self::phrase( $post );
		if ( (int) $post->ID === (int) $from->ID ) {
			return self::error( 'same', 'Eso sería meter la plantilla dentro de sí misma.' );
		}
		$lock = Digitalisimo_AI_Page_Widgets::shared( 'locked_by', $post->ID );
		if ( '' !== (string) $lock ) {
			return self::error( 'locked', $lock . ' tiene abierta ' . $where . ' en el editor ahora: inténtalo cuando la cierre. No cambié nada.', 409 );
		}
		$new = self::tree( $from->ID );
		if ( ! $new ) {
			return self::error( 'empty', self::ucfirst( self::named( $from ) ) . ' está vacía.' );
		}
		$lost = Digitalisimo_AI_Page_Widgets::shared( 'unregistered', array_merge( $tree, $new ) );
		if ( $lost ) {
			return self::error( 'would_lose', 'Hay piezas de un complemento que no está activo (' . self::join( array_slice( array_values( array_unique( $lost ) ), 0, 4 ) ) . '): al guardar, el constructor las borraría. No cambié nada.', 409 );
		}
		$box   = (string) ( $new[0]['elType'] ?? '' );
		$place = Digitalisimo_AI_Page_Widgets::shared( 'place', $tree, is_array( $input['place'] ?? null ) ? $input['place'] : array(), '', in_array( $box, array( 'container', 'section' ), true ) ? $box : '' );
		if ( is_wp_error( $place ) ) {
			return $place;
		}
		if ( '' !== $place['parent'] ) {
			$home = Digitalisimo_AI_Page_Widgets::shared( 'locate', $tree, $place['parent'] );
			$type = (string) ( $home['node']['elType'] ?? '' );
			foreach ( $new as $i => $node ) {
				if ( 'container' !== $type || 'container' !== ( $node['elType'] ?? '' ) ) {
					return self::error( 'place', 'Eso no cabe dentro de otra parte de la página: ponlo antes o después de una sección completa (after o before con su id, o at start|end).' );
				}
				$new[ $i ]['isInner'] = true;
			}
		}
		list( $risk, $ack ) = self::risks( $new, false );
		$live  = in_array( $post->post_status, array( 'publish', 'private' ), true );
		$count = 0;
		self::each( $new, function () use ( &$count ) { ++$count; }, false );
		$dirty = Digitalisimo_AI_Page_Widgets::shared( 'scrubbed', self::put_all( $tree, $place, $new ), array() );
		if ( '' !== (string) $dirty ) {
			return self::error( 'sanitized', $dirty, 409 );
		}
		$others = self::others_pending( $post->ID );
		return array( 'action' => 'insert', 'post' => $post, 'from' => (int) $from->ID, 'new' => $new, 'tree' => $tree, 'print' => md5( (string) wp_json_encode( array( $new, $tree ) ) ), 'place' => $place, 'title' => (string) $from->post_title, 'where' => $where, 'live' => $live, 'text' => 'Voy a poner en ' . $where . ( '' !== $place['words'] ? ', ' . $place['words'] . ',' : '' ) . ' una copia de ' . self::named( $from ) . ' (' . self::count_words( $count, 'pieza', 'piezas' ) . '). Es una copia: si después cambias la plantilla, ahí no cambia.' . $risk . ( $live ? ' Queda guardado sin publicar: tus visitantes lo verán cuando lo publiques.' : '' ) . ( $others ? ' Ojo: ' . self::join( $others ) . ' también tiene cambios sin publicar en esa página.' : '' ), 'ack' => $ack );
	}

	private static function put_all( array $tree, array $place, array $nodes ) {
		foreach ( array_values( $nodes ) as $i => $node ) {
			$tree = Digitalisimo_AI_Page_Widgets::shared( 'insert', (array) $tree, $place['parent'], (int) $place['index'] + $i, $node );
		}
		return (array) $tree;
	}

	/** Unas piezas con ids nuevos, como las copia el constructor (las del constructor nuevo renombran también sus estilos). */
	private static function fresh( array $nodes, array &$used ) {
		foreach ( $nodes as $i => $node ) {
			do {
				$id = substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 7 );
			} while ( isset( $used[ $id ] ) );
			$used[ $id ]      = true;
			$node['elements'] = self::fresh( array_values( array_filter( (array) ( $node['elements'] ?? array() ), 'is_array' ) ), $used );
			$node['id']       = $id;
			$nodes[ $i ]      = (array) apply_filters( 'elementor/document/element/replace_id', $node );
		}
		return array_values( $nodes );
	}

	/* ------------------------------------------------------------------ */
	/* Escribir.                                                            */
	/* ------------------------------------------------------------------ */

	protected static function locks( array $plan ) {
		$out = isset( $plan['post']->ID ) ? array( 'doc|' . (int) $plan['post']->ID ) : array();
		// Quién se ve donde lo decide el registro de condiciones, que es uno para todas.
		if ( ! in_array( (string) ( $plan['action'] ?? ( $plan['entry']['action'] ?? '' ) ), array( 'insert', 'save_section', 'rename' ), true ) ) {
			$out[] = 'option|' . self::CACHE;
		}
		return $out;
	}

	protected static function refresh( array $plan ) {
		parent::refresh( $plan );
		self::reload();
	}

	/** El registro de condiciones que esta petición tenía leído, otra vez de la base. */
	private static function reload( $rebuild = false ) {
		self::$rows = array();
		$module  = call_user_func( array( Digitalisimo_AI_Template_Places::MODULE, 'instance' ) );
		$manager = is_object( $module ) ? $module->get_conditions_manager() : null;
		if ( ! $manager ) {
			return;
		}
		$rebuild ? $manager->get_cache()->regenerate() : $manager->get_cache()->refresh();
		$manager->clear_location_cache();
	}

	/** Lo que hay hoy en esos campos: null es que no existe. */
	private static function fields( $id, array $names ) {
		$post = get_post( (int) $id );
		$out  = array();
		foreach ( $names as $name ) {
			if ( 'title' === $name ) {
				$out['title'] = (string) $post->post_title;
			} elseif ( 'status' === $name ) {
				$out['status'] = array();
				foreach ( array( 'post_status', 'post_name', 'post_date', 'post_date_gmt', 'post_modified', 'post_modified_gmt' ) as $column ) {
					$out['status'][ $column ] = (string) ( $post->$column ?? '' );
				}
			} else {
				$key          = self::metas()[ $name ];
				$out[ $name ] = metadata_exists( 'post', (int) $id, $key ) ? get_post_meta( (int) $id, $key, true ) : null;
			}
		}
		return $out;
	}

	private static function metas() {
		return array( 'conditions' => Digitalisimo_AI_Template_Places::META, 'settings' => self::SETTINGS, 'popup' => Digitalisimo_AI_Popup_Rules::META );
	}

	/** ¿Lo que hay es lo que se quería? En `status` sólo se miran las columnas que se pidieron. */
	private static function matches_now( $id, array $want ) {
		$now = self::fields( $id, array_keys( $want ) );
		foreach ( $want as $name => $value ) {
			$have = 'status' === $name ? array_intersect_key( $now['status'], $value ) : $now[ $name ];
			if ( wp_json_encode( $have ) !== wp_json_encode( $value ) && $have != $value ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- WordPress devuelve los números como texto.
				return false;
			}
		}
		return true;
	}

	/** Escribe esos campos y nada más. La fecha de modificación no se mueve, salvo que venga en `status`. */
	private static function write( $id, array $fields ) {
		$id   = (int) $id;
		$row  = array();
		if ( isset( $fields['title'] ) ) {
			$row['post_title'] = (string) $fields['title'];
		}
		$row += isset( $fields['status'] ) ? $fields['status'] : array();
		if ( $row ) {
			$post  = get_post( $id );
			// Lo que decide si los cambios sin publicar de alguien se ven es que sean más nuevos que la plantilla: un cambio de
			// nombre o de estado no los toca.
			$fixed = $row + array( 'post_modified' => (string) $post->post_modified, 'post_modified_gmt' => (string) $post->post_modified_gmt );
			$hold  = function ( $data, $given = array() ) use ( $id, $fixed ) {
				return (int) ( $given['ID'] ?? 0 ) === $id ? array_merge( $data, wp_slash( array_diff_key( $fixed, array( 'post_title' => 1 ) ) ) ) : $data;
			};
			add_filter( 'wp_insert_post_data', $hold, PHP_INT_MAX, 2 );
			try {
				$done = wp_update_post( wp_slash( array( 'ID' => $id ) + $row ), true );
			} finally {
				remove_filter( 'wp_insert_post_data', $hold, PHP_INT_MAX );
			}
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		foreach ( self::metas() as $name => $key ) {
			if ( ! array_key_exists( $name, $fields ) ) {
				continue;
			}
			null === $fields[ $name ] ? delete_post_meta( $id, $key ) : update_post_meta( $id, $key, wp_slash( $fields[ $name ] ) );
			if ( 'settings' === $name ) {
				// El CSS de esa plantilla se rehace al abrirla.
				if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
					\Elementor\Core\Files\CSS\Post::create( $id )->delete();
				}
				delete_post_meta( $id, '_elementor_element_cache' );
			}
		}
		self::settled( $id, isset( $fields['status'] ) || array_key_exists( 'conditions', $fields ) );
		return true;
	}

	/** Después de escribir: el registro de condiciones rehecho y ninguna copia vieja de las páginas. */
	private static function settled( $id, $places ) {
		self::reread_post( $id );
		if ( $places ) {
			self::reload( true );
		}
		clean_post_cache( (int) $id );
		// Una plantilla sale en muchas páginas: si el servidor guarda páginas enteras, no sirve quitar sólo la suya.
		do_action( 'litespeed_purge_all' );
	}

	public static function execute( $input = null ) {
		self::$asked = is_array( $input ) ? $input : array();
		try {
			return parent::execute( $input );
		} finally {
			self::$asked = null;
		}
	}

	private static function note( array $entry ) {
		return self::add( $entry + array( 'pending' => 1, 'print' => self::print_input( (array) self::$asked ) ) );
	}

	protected static function apply( array $plan ) {
		$action = $plan['action'];
		if ( 'insert' === $action ) {
			return self::apply_insert( $plan );
		}
		if ( in_array( $action, array( 'create', 'duplicate', 'save_section', 'import' ), true ) ) {
			return self::apply_new( $plan );
		}
		$post = $plan['post'];
		$id   = (int) $post->ID;
		if ( ! empty( $plan['forever'] ) ) {
			$name = self::named( $post );
			$done = wp_delete_post( $id, true );
			self::settled( $id, true );
			return $done ? array( 'ok' => true, 'hecho' => 'Borré para siempre ' . $name . '.' ) : self::error( 'write', 'No pude borrar ' . $name . '.', 500 );
		}
		$bin   = 'trash' === $action || 'restore' === $action;
		$entry = array( 'action' => $action, 'post' => $id, 'name' => self::named( $post ), 'before' => $plan['was'], 'design' => self::design_of( $id ) );
		if ( $bin ) {
			$entry['marks'] = self::marks( $id );
		}
		$change = self::note( $entry );
		$fell   = '';
		try {
			$done = $bin ? self::move_bin( $id, $action ) : self::write( $id, $plan['write'] );
		} catch ( \Throwable $e ) {
			$done = null;
			$fell = self::clip( $e->getMessage(), 160 );
		}
		if ( is_wp_error( $done ) || ! self::matches_now( $id, $plan['write'] ) ) {
			$why  = is_wp_error( $done ) ? $done->get_error_message() : ( '' !== $fell ? $fell : 'el sitio dejó otra cosa' );
			$back = self::back( $id, $entry );
			if ( $back ) {
				self::drop( $change );
			}
			return self::error( 'write', 'No quedó como se pidió (' . self::clip( $why, 160 ) . ').' . ( $back ? ' La dejé como estaba.' : ' No pude regresarla del todo: la copia sigue guardada (undo, change_id ' . $change . '). Revísala antes de repetir.' ), 500 );
		}
		self::update_entry( $change, array( 'pending' => 0, 'after' => self::state_print( $id, array_keys( $plan['was'] ) ) ) );
		$now = get_post( $id );
		$out = array( 'ok' => true, 'change_id' => $change, 'plantilla' => self::row( $now ), 'nota' => 'Se puede deshacer con undo y este change_id.' );
		if ( '' !== $fell ) {
			$out['avisos'][] = 'El cambio quedó, pero después falló otra cosa del sitio (' . $fell . '): revisa cómo se ve.';
		}
		if ( self::design_of( $id ) !== $entry['design'] ) {
			$out['avisos'][] = 'Mientras lo hacía, alguien cambió lo que lleva adentro: revísala.';
		}
		return $out;
	}

	/** La huella de esos campos como están. */
	private static function state_print( $id, array $names ) {
		return md5( (string) wp_json_encode( self::fields( $id, $names ) ) );
	}

	/** Lo que WordPress anota al mandar algo a la papelera. */
	private static function marks( $id ) {
		$out = array();
		foreach ( self::TRASHED as $key ) {
			$out[ $key ] = metadata_exists( 'post', (int) $id, $key ) ? get_post_meta( (int) $id, $key, true ) : null;
		}
		return $out;
	}

	private static function move_bin( $id, $action ) {
		$done = 'trash' === $action ? wp_trash_post( $id ) : wp_untrash_post( $id );
		if ( ! $done ) {
			return self::error( 'write', 'WordPress no lo dejó', 500 );
		}
		if ( 'restore' === $action && 'draft' !== get_post_status( $id ) ) {
			return self::write( $id, array( 'status' => array( 'post_status' => 'draft' ) ) );
		}
		self::settled( $id, true );
		return true;
	}

	/** Regresa una plantilla a lo que dice su copia; true si quedó igual. */
	private static function back( $id, array $entry ) {
		$before = (array) $entry['before'];
		try {
			if ( isset( $entry['marks'] ) ) {
				'trash' === $before['status']['post_status'] ? wp_trash_post( $id ) : wp_untrash_post( $id );
			}
			self::write( $id, $before );
			foreach ( (array) ( $entry['marks'] ?? array() ) as $key => $value ) {
				null === $value ? delete_post_meta( $id, $key ) : update_post_meta( $id, $key, wp_slash( $value ) );
			}
		} catch ( \Throwable $e ) {
			self::reread_post( $id );
		}
		return self::matches_now( $id, $before );
	}

	private static function apply_new( array $plan ) {
		$action = $plan['action'];
		$change = self::note( array( 'action' => $action, 'made' => 0, 'name' => ( self::KINDS[ $plan['kind'] ?? self::kind( $plan['post'] ) ][0] ?? 'la plantilla' ) . ' «' . self::clip( $plan['title'] ) . '»' ) );
		$id     = 0;
		$fail   = function ( $why ) use ( &$id, $change ) {
			if ( $id ) {
				// Sólo lo que se acaba de crear aquí, que nadie más ha visto.
				wp_delete_post( $id, true );
			}
			self::drop( $change );
			return self::error( 'write', 'No pude crear la plantilla (' . self::clip( $why, 160 ) . '). No quedó nada a medias.', 500 );
		};
		try {
			if ( 'duplicate' === $action ) {
				$skip = function ( $keys ) { return array_merge( (array) $keys, array( Digitalisimo_AI_Template_Places::META, Digitalisimo_AI_Assistant_Tools::DRAFT_META, Digitalisimo_AI_Assistant_Tools::STAMP_META, self::BASE_META ) ); };
				add_filter( 'digitalisimo_elements_duplicator_skip_meta', $skip );
				$id = \Digitalisimo_Elements_Duplicator::duplicate( $plan['post'] );
				remove_filter( 'digitalisimo_elements_duplicator_skip_meta', $skip );
				if ( is_wp_error( $id ) ) {
					$why = $id->get_error_message();
					$id  = 0;
					return $fail( $why );
				}
				self::update_entry( $change, array( 'made' => (int) $id ) );
				self::write( $id, array( 'title' => $plan['title'] ) );
			} else {
				$tree     = $plan['tree'] ?? array();
				$settings = $plan['settings'] ?? array();
				if ( 'import' === $action ) {
					$data = self::unpack( self::$asked['json'] ?? '' );
					if ( is_wp_error( $data ) ) {
						return $fail( $data->get_error_message() );
					}
					$tree     = $data['content'];
					$settings = self::own_settings( $data['page_settings'] );
				}
				// Lo que se guarda en la biblioteca queda publicado, como lo hace el constructor: así se puede enlazar, y no se ve en
				// ningún lado hasta que se pone. Lo demás nace apagado.
				$shelf = 'save_section' === $action && current_user_can( 'publish_posts' );
				$doc   = self::plugin()->documents->create( $plan['kind'], array( 'post_title' => wp_slash( $plan['title'] ), 'post_status' => $shelf ? 'publish' : 'draft' ), wp_slash( $plan['meta'] ) );
				if ( is_wp_error( $doc ) || ! is_object( $doc ) ) {
					return $fail( is_wp_error( $doc ) ? $doc->get_error_message() : 'el constructor no la creó' );
				}
				$id = (int) $doc->get_main_id();
				self::update_entry( $change, array( 'made' => $id ) );
				if ( $tree ) {
					$used = array();
					$want = self::fresh( $tree, $used );
					$doc->save( array( 'elements' => $want ) + ( $settings ? array( 'settings' => $settings ) : array() ) );
					self::reread_post( $id );
					$have = array( 0, 0 );
					self::each( $want, function () use ( &$have ) { ++$have[0]; }, false );
					self::each( self::tree( $id ), function () use ( &$have ) { ++$have[1]; }, false );
					if ( $have[0] !== $have[1] ) {
						return $fail( 'el constructor guardó ' . $have[1] . ' de ' . $have[0] . ' piezas' );
					}
				}
			}
		} catch ( \Throwable $e ) {
			return $fail( $e->getMessage() );
		}
		// De esta persona y recién hecha por el Asistente: la puede seguir llenando sin una tarjeta por cada pieza.
		if ( 'create' === $action ) {
			update_post_meta( $id, Digitalisimo_AI_Assistant_Tools::DRAFT_META, (int) get_current_user_id() );
			Digitalisimo_AI_Assistant_Tools::stamp( $id );
		}
		self::settled( $id, true );
		$post = get_post( $id );
		self::update_entry( $change, array( 'pending' => 0, 'whole' => self::whole( $post ) ) );
		$out = array( 'ok' => true, 'change_id' => $change, 'post_id' => $id, 'plantilla' => self::row( $post ) );
		if ( 'create' === $action ) {
			$out['sigue'] = 'Está vacía y apagada. Ponle contenido con digitalisimo-ia/page-widgets o elementor/build-composition (post_id ' . $id . ')' . ( '' !== self::KINDS[ $plan['kind'] ][2] && empty( $plan['meta'][ Digitalisimo_AI_Template_Places::META ] ) ? ', di dónde se ve con conditions (lo normal: ["' . self::KINDS[ $plan['kind'] ][2] . '"])' : '' ) . ' y enciéndela con turn_on cuando la persona la apruebe.';
		} elseif ( 'save_section' === $action ) {
			$out['sigue'] = 'Se pone en otra página con insert (una copia) o con el widget de plantilla (enlazada: si cambia, cambia en todas).';
		}
		$out['nota'] = 'Se puede deshacer con undo y este change_id.';
		return $out;
	}

	/** Lo de un archivo exportado, como lo lee el constructor al importarlo (baja sus fotos). */
	private static function unpack( $raw ) {
		$source = isset( self::plugin()->templates_manager ) ? self::plugin()->templates_manager->get_source( 'local' ) : null;
		if ( ! is_object( $source ) || ! method_exists( $source, 'prepare_import_template_data' ) ) {
			return self::error( 'no_builder', 'el constructor no puede importar aquí', 500 );
		}
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$file = wp_tempnam( 'plantilla.json' );
		file_put_contents( $file, is_string( $raw ) ? $raw : wp_json_encode( $raw ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		try {
			if ( isset( self::plugin()->uploads_manager ) && method_exists( self::plugin()->uploads_manager, 'set_elementor_upload_state' ) ) {
				self::plugin()->uploads_manager->set_elementor_upload_state( true );
			}
			return $source->prepare_import_template_data( $file );
		} finally {
			if ( isset( self::plugin()->uploads_manager ) && method_exists( self::plugin()->uploads_manager, 'set_elementor_upload_state' ) ) {
				self::plugin()->uploads_manager->set_elementor_upload_state( false );
			}
			wp_delete_file( $file );
		}
	}

	private static function apply_insert( array $plan ) {
		$id   = (int) $plan['post']->ID;
		$used = array();
		self::each( $plan['tree'], function ( array $el ) use ( &$used ) { $used[ (string) ( $el['id'] ?? '' ) ] = true; }, false );
		$nodes  = self::fresh( $plan['new'], $used );
		$after  = self::put_all( $plan['tree'], $plan['place'], $nodes );
		$ids    = array_merge( ...array_map( function ( $node ) { return Digitalisimo_AI_Page_Widgets::shared( 'ids_of', $node ); }, $nodes ) );
		if ( ! Digitalisimo_AI_Page_Widgets::shared( 'confined', $plan['tree'], $after, $ids ) ) {
			return self::error( 'unexpected', 'Eso habría tocado algo más de la página, así que no lo hice. No cambié nada.', 422 );
		}
		$change = self::note( array( 'action' => 'insert', 'post' => $id, 'pieces' => array_column( $nodes, 'id' ), 'name' => '«' . self::clip( $plan['title'] ) . '»', 'where' => $plan['where'], 'live' => $plan['live'] ? 1 : 0 ) );
		$saved  = Digitalisimo_AI_Page_Widgets::shared( 'save', $id, $after, $plan['tree'], self::design_of( $id ) );
		$whole  = ! is_wp_error( $saved ) && self::same_tree( $saved, $after );
		if ( ! $whole ) {
			$kept = ! is_wp_error( $saved ) && ! array_filter( $nodes, function ( $node ) use ( $saved ) { return ! Digitalisimo_AI_Page_Widgets::shared( 'locate', $saved, $node['id'] ); } ) && ! array_diff( Digitalisimo_AI_Page_Widgets::shared( 'ids_of', array( 'elements' => $after ) ), Digitalisimo_AI_Page_Widgets::shared( 'ids_of', array( 'elements' => $saved ) ) );
			if ( ! $kept ) {
				list( $state ) = Digitalisimo_AI_Page_Widgets::shared( 'settle', $id, $plan['tree'], $after );
				if ( 'after' !== $state ) {
					$why = is_wp_error( $saved ) ? rtrim( str_replace( 'No cambié nada.', '', $saved->get_error_message() ) ) : 'El constructor no admitió esas piezas ahí.';
					if ( 'before' === $state ) {
						self::drop( $change );
						return self::error( 'write', $why . ' La página está como estaba.', 500 );
					}
					return self::error( 'write', $why . ' No quedó completo y no pude devolver la página: la copia para deshacerlo sigue guardada (undo, change_id ' . $change . ').', 500 );
				}
				$saved = Digitalisimo_AI_Page_Widgets::shared( 'tree', $id );
			}
		}
		$prints = array();
		foreach ( array_column( $nodes, 'id' ) as $one ) {
			$prints[ $one ] = Digitalisimo_AI_Page_Widgets::shared( 'hash', Digitalisimo_AI_Page_Widgets::shared( 'locate', $saved, $one )['node'] ?? null );
		}
		self::update_entry( $change, array( 'pending' => 0, 'prints' => $prints ) );
		return array( 'ok' => true, 'change_id' => $change, 'donde' => $plan['where'], 'element_ids' => array_column( $nodes, 'id' ), 'nota' => 'Se puede deshacer con undo y este change_id.' . ( $plan['live'] ? ' ' . Digitalisimo_AI_Page_Widgets::PENDING : '' ) ) + ( $plan['live'] ? array( 'sin_publicar' => true ) : array() );
	}

	private static function same_tree( array $a, array $b ) {
		return Digitalisimo_AI_Page_Widgets::shared( 'hash', $a ) === Digitalisimo_AI_Page_Widgets::shared( 'hash', $b );
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer.                                                            */
	/* ------------------------------------------------------------------ */

	protected static function took_effect( array $entry ) {
		if ( empty( $entry['pending'] ) ) {
			return true;
		}
		if ( isset( $entry['made'] ) ) {
			return $entry['made'] && get_post( (int) $entry['made'] );
		}
		if ( isset( $entry['pieces'] ) ) {
			$tree = Digitalisimo_AI_Page_Widgets::shared( 'tree', (int) $entry['post'] );
			return ! is_wp_error( $tree ) && (bool) Digitalisimo_AI_Page_Widgets::shared( 'locate', $tree, (string) reset( $entry['pieces'] ) );
		}
		return get_post( (int) $entry['post'] ) && ! self::matches_now( (int) $entry['post'], (array) $entry['before'] );
	}

	protected static function undo_check( array $entry ) {
		$can = self::can( 'undo', array() );
		if ( true !== $can ) {
			return $can;
		}
		if ( ! self::took_effect( $entry ) ) {
			return self::error( 'never_saved', 'Ese cambio se cortó antes de guardarse: no hay nada que deshacer.', 409 );
		}
		$since = self::error( 'changed_since', 'Después de ese cambio alguien volvió a cambiar ' . (string) ( $entry['name'] ?? 'esa plantilla' ) . ': no lo deshago para no borrar lo suyo.', 409 );
		if ( isset( $entry['pieces'] ) ) {
			return self::undo_insert( $entry, $since );
		}
		$post = get_post( (int) ( $entry['made'] ?? $entry['post'] ) );
		if ( ! $post ) {
			return self::error( 'gone', self::ucfirst( (string) $entry['name'] ) . ' ya no existe.', 409 );
		}
		$no = self::may( $post, isset( $entry['made'] ) || isset( $entry['marks'] ) ? 'delete_post' : 'edit_post' );
		$no = $no ? $no : self::busy_with( $post );
		if ( $no ) {
			return $no;
		}
		if ( isset( $entry['made'] ) ) {
			if ( empty( $entry['pending'] ) && self::whole( $post ) !== (string) ( $entry['whole'] ?? '' ) ) {
				return $since;
			}
			$card = self::throw_card( self::named( $post ) . ', que creó ese cambio.', self::used_words( $post ) );
			return array( 'post' => $post, 'text' => $card['text'], 'ack' => $card['ack_label'] ?? '', 'final' => $card['final'] ?? '', 'print' => self::whole( $post ) );
		}
		if ( 'publish' === ( $entry['before']['status']['post_status'] ?? '' ) && ! current_user_can( self::type_cap( get_post_type_object( self::CPT ), 'publish_posts' ) ) ) {
			return self::forbidden( 'Tu usuario no puede publicar, así que no puede volver a encenderla.' );
		}
		$names = array_keys( (array) $entry['before'] );
		if ( empty( $entry['pending'] ) && self::state_print( $post->ID, $names ) !== (string) ( $entry['after'] ?? '' ) ) {
			return $since;
		}
		$was  = self::fields( $post->ID, $names );
		$says = array(
			'rename'     => 'Voy a regresarle a ' . self::named( $post ) . ' el nombre que tenía: «' . self::clip( (string) ( $entry['before']['title'] ?? '' ) ) . '».',
			'conditions' => 'Voy a dejar ' . self::named( $post ) . ' donde se veía antes: ' . Digitalisimo_AI_Template_Places::say( Digitalisimo_AI_Template_Places::clean( $entry['before']['conditions'] ?? array() ) ) . '.',
			'settings'   => 'Voy a dejar los ajustes de ' . self::named( $post ) . ' como estaban antes de ese cambio.' . ( isset( $entry['before']['popup'] ) && 'popup' === self::kind( $post ) ? ' ' . self::popup_words( Digitalisimo_AI_Popup_Rules::say( $entry['before']['popup'] ) ) : '' ),
			'turn_on'    => 'Voy a apagar otra vez ' . self::named( $post ) . '.',
			'turn_off'   => 'Voy a encender otra vez ' . self::named( $post ) . '.',
			'trash'      => 'Voy a sacar de la papelera ' . self::named( $post ) . ' y dejarla como estaba.',
			'restore'    => 'Voy a regresar a la papelera ' . self::named( $post ) . '.',
		);
		$before = (array) $entry['before'];
		return self::with_effects( array( 'action' => (string) $entry['action'], 'post' => $post, 'was' => $was, 'write' => $before, 'text' => $says[ $entry['action'] ] ), self::seen( $post->ID, $was ), self::seen( $post->ID, $before ), false );
	}

	private static function undo_insert( array $entry, $since ) {
		$page = self::page( array( 'post_id' => (int) $entry['post'] ) );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		list( $post, $tree ) = $page;
		$after = $tree;
		$ids   = array();
		$gone  = array();
		foreach ( $entry['pieces'] as $one ) {
			$hit = Digitalisimo_AI_Page_Widgets::shared( 'locate', $tree, $one );
			if ( ! $hit || ( empty( $entry['pending'] ) && Digitalisimo_AI_Page_Widgets::shared( 'hash', $hit['node'] ) !== (string) ( $entry['prints'][ $one ] ?? '' ) ) ) {
				return $since;
			}
			$gone[] = $hit['node'];
			$ids    = array_merge( $ids, Digitalisimo_AI_Page_Widgets::shared( 'ids_of', $hit['node'] ) );
			$after  = Digitalisimo_AI_Page_Widgets::shared( 'detach', $after, $one );
		}
		$dirty = Digitalisimo_AI_Page_Widgets::shared( 'scrubbed', $after, array() );
		if ( '' !== (string) $dirty || ! Digitalisimo_AI_Page_Widgets::shared( 'confined', $tree, $after, $ids ) ) {
			return self::error( 'unexpected', '' !== (string) $dirty ? $dirty : 'Deshacer eso habría tocado algo más de la página. No cambié nada.', 409 );
		}
		$runs = self::runs( $gone );
		return array( 'post' => $post, 'after' => $after, 'tree' => $tree, 'text' => 'Voy a quitar de ' . (string) $entry['where'] . ' la copia de ' . (string) $entry['name'] . ' que puse.' . ( ! empty( $runs['code'] ) ? ' Lleva código que deja de correr (' . Digitalisimo_AI_Template_Places::some( $runs['code'], 4 ) . ').' : '' ), 'ack' => ! empty( $runs['code'] ) || ! empty( $runs['tag'] ) ? 'Sí, quiero quitarla con su código.' : '' );
	}

	protected static function apply_undo( array $plan ) {
		$entry = $plan['entry'];
		$id    = (int) $plan['post']->ID;
		if ( isset( $entry['pieces'] ) ) {
			$saved = Digitalisimo_AI_Page_Widgets::shared( 'save', $id, $plan['after'], $plan['tree'], self::design_of( $id ) );
			if ( is_wp_error( $saved ) || ! self::same_tree( $saved, $plan['after'] ) ) {
				list( $state ) = Digitalisimo_AI_Page_Widgets::shared( 'settle', $id, $plan['tree'], $plan['after'] );
				if ( 'after' !== $state ) {
					return self::error( 'write', 'No se deshizo: el constructor no dejó guardar la página' . ( 'before' === $state ? ', que sigue como estaba.' : '. Revísala.' ) . ' La copia sigue guardada.', 500 );
				}
			}
			return array( 'ok' => true, 'nota' => 'Quité la copia de ' . (string) $entry['name'] . ' de ' . (string) $entry['where'] . '.' . ( ! empty( $entry['live'] ) ? ' ' . Digitalisimo_AI_Page_Widgets::PENDING : '' ) );
		}
		if ( isset( $entry['made'] ) ) {
			$done = self::throw_away( $plan['post'] );
			self::settled( $id, true );
			return $done;
		}
		if ( ! self::back( $id, $entry ) ) {
			return self::error( 'write', 'No pude dejar ' . (string) $entry['name'] . ' exactamente como estaba. La copia sigue guardada: revísala antes de repetir.', 500 );
		}
		return array( 'ok' => true, 'plantilla' => self::row( get_post( $id ) ), 'nota' => 'Quedó como estaba antes de ese cambio.' );
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta.                                                          */
	/* ------------------------------------------------------------------ */

	/** Lo que pide casilla es siempre un cambio importante. */
	public static function kind_filter( $kind, $name = '', $input = array() ) {
		$kind = parent::kind_filter( $kind, $name, $input );
		if ( self::NAME !== (string) $name || 'write' !== $kind ) {
			return $kind;
		}
		try {
			$input = is_array( $input ) ? array_diff_key( $input, array( 'seal' => 1, 'plan_seal' => 1 ) ) : array();
			$plan  = 'undo' === ( $input['action'] ?? '' ) ? self::undo_plan( $input ) : self::plan( $input );
		} catch ( \Throwable $e ) {
			return 'destructive';
		}
		return is_array( $plan ) && ! empty( $plan['ack'] ) ? 'destructive' : $kind;
	}

	public static function undo_plan( array $input ) {
		unset( $input['plan_seal'] );
		$bad = self::keys( $input, self::KEYS['undo'], 'action undo' );
		return $bad ? $bad : parent::undo_plan( $input );
	}

	public static function card( array $input ) {
		$plan = self::plan( $input );
		return is_wp_error( $plan ) || isset( $plan['nothing'] ) ? null : self::card_of( $plan, empty( $plan['forever'] ) );
	}

	protected static function undo_card( array $plan ) {
		return self::card_of( $plan, false );
	}

	private static function card_of( array $plan, $undo ) {
		$card = array( 'text' => $plan['text'], 'undo' => $undo, 'details' => $plan['details'] ?? array() );
		if ( ! empty( $plan['final'] ) || ! empty( $plan['forever'] ) ) {
			$card['final'] = ! empty( $plan['final'] ) ? $plan['final'] : 'No se puede deshacer.';
		}
		if ( ! empty( $plan['ack'] ) ) {
			$card['ack']       = true;
			$card['ack_label'] = $plan['ack'];
		}
		return $card;
	}
}
