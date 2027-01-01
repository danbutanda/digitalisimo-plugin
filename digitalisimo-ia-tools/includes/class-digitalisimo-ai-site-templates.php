<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-digitalisimo-ai-content-tool.php';
require_once __DIR__ . '/class-digitalisimo-ai-widget-schema.php';
require_once __DIR__ . '/class-digitalisimo-ai-template-places.php';
require_once __DIR__ . '/class-digitalisimo-ai-popup-rules.php';
require_once __DIR__ . '/class-digitalisimo-ai-template-uses.php';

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
	/** Lo que WordPress vuelve a guardar (y a limpiar) con cualquier cambio de la entrada: se fija como está. */
	const COLUMNS     = array( 'post_author', 'post_date', 'post_date_gmt', 'post_content', 'post_content_filtered', 'post_title', 'post_excerpt', 'post_status', 'comment_status', 'ping_status', 'post_password', 'post_name', 'to_ping', 'pinged', 'post_modified', 'post_modified_gmt', 'post_parent', 'menu_order' );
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
				return self::outcome( $row );
			}
		}
		return 'no';
	}

	/** ¿Quedó JUSTO lo que se pidió? 'yes', 'no' (está como antes) o null: a medias, y así se dice. */
	private static function outcome( array $row ) {
		if ( empty( $row['pending'] ) ) {
			return 'yes';
		}
		if ( isset( $row['made'] ) ) {
			// Existe, pero de una copia que se cortó no se sabe si está completa.
			return ! $row['made'] || ! get_post( (int) $row['made'] ) ? 'no' : ( 'create' === $row['action'] ? 'yes' : null );
		}
		if ( isset( $row['pieces'] ) ) {
			$tree = Digitalisimo_AI_Page_Widgets::shared( 'tree', (int) $row['post'] );
			$have = is_wp_error( $tree ) ? array( null ) : array_filter( $row['pieces'], function ( $one ) use ( $tree ) { return (bool) Digitalisimo_AI_Page_Widgets::shared( 'locate', $tree, $one ); } );
			return is_wp_error( $tree ) ? null : ( count( $have ) === count( $row['pieces'] ) ? 'yes' : ( $have ? null : 'no' ) );
		}
		if ( ! get_post( (int) $row['post'] ) ) {
			return null;
		}
		$want = (array) ( $row['want'] ?? array() );
		if ( $want && self::want_print( self::fields( (int) $row['post'], (array) $want['names'] ), (array) $want['columns'] ) === $want['print'] ) {
			return 'yes';
		}
		return self::matches_now( (int) $row['post'], (array) $row['before'] ) ? 'no' : null;
	}

	/** Lo pedido, para comprobarlo después: qué campos, qué columnas del estado y su huella. */
	private static function want( array $write ) {
		$columns = array_keys( is_array( $write['status'] ?? null ) ? $write['status'] : array() );
		return array( 'names' => array_keys( $write ), 'columns' => $columns, 'print' => self::want_print( $write, $columns ) );
	}

	private static function want_print( array $fields, array $columns ) {
		if ( isset( $fields['status'] ) ) {
			$fields['status'] = array_intersect_key( (array) $fields['status'], array_flip( $columns ) );
			ksort( $fields['status'] );
		}
		ksort( $fields );
		// WordPress devuelve los números como texto.
		array_walk_recursive( $fields, function ( &$v ) { $v = null === $v ? null : ( is_scalar( $v ) ? (string) $v : serialize( $v ) ); } );
		return md5( serialize( $fields ) );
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
	 * tarjeta; por el MCP externo sólo se niega lo que no tiene arreglo: borrar para siempre y una condición que no vale (y se
	 * guarda la lista ya resuelta: un nombre guardado tal cual no se cumple nunca). `elementor/update-page-settings` también
	 * enciende (`post_status`), da prioridad y cambia una ventana sin decirlo ni poder deshacerlo: en el chat, igual.
	 */
	public static function builder_args( $args, $name = '' ) {
		if ( ! is_array( $args ) || ! in_array( $name, array( 'elementor/manage-site-parts', 'elementor/publish-document', 'elementor/update-page-settings' ), true ) || ! is_callable( $args['permission_callback'] ?? null ) ) {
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
			$kind = $post && self::CPT === $post->post_type ? self::kind( $post ) : '';
			if ( 'elementor/update-page-settings' === $name ) {
				$set = is_array( $params[0]['settings'] ?? null ) ? $params[0]['settings'] : array();
				$how = 'publish' === ( $set['post_status'] ?? '' ) ? 'turn_on' : ( isset( $set['post_status'] ) ? 'turn_off' : ( isset( $set['post_title'] ) ? 'rename' : 'settings' ) );
				return isset( self::KINDS[ $kind ] ) ? self::error( 'use_templates', 'Es una plantilla. ' . self::USE_THIS . ' (' . $how . ', template_id ' . (int) $post->ID . '), que dice qué cambia en el sitio y se puede deshacer. No se hizo nada.' ) : $can;
			}
			$kind = $post && 'publish' !== $post->post_status ? $kind : '';
			return isset( self::KINDS[ $kind ] ) ? self::error( 'use_templates', 'Es una plantilla apagada: se enciende con digitalisimo-ia/site-templates (turn_on, template_id ' . (int) $post->ID . '), que dice cuál deja de verse. No se hizo nada.' ) : $can;
		};
		if ( 'elementor/manage-site-parts' === $name && is_callable( $args['execute_callback'] ?? null ) ) {
			$run = $args['execute_callback'];
			$args['execute_callback'] = static function ( ...$params ) use ( $run ) {
				foreach ( is_array( $params[0]['operations'] ?? null ) ? $params[0]['operations'] : array() as $i => $op ) {
					$op = is_array( $op ) ? self::good_op( $op ) : $op;
					if ( is_wp_error( $op ) ) {
						return $op;
					}
					$params[0]['operations'][ $i ] = $op;
				}
				return call_user_func_array( $run, $params );
			};
		}
		return $args;
	}

	/** Esa operación con sus condiciones ya resueltas, o por qué no. @return array|WP_Error */
	private static function good_op( array $op ) {
		$action = (string) ( is_scalar( $op['action'] ?? '' ) ? $op['action'] : '' );
		if ( 'delete' === $action ) {
			return self::error( 'use_templates', 'delete borraba la plantilla para siempre, sin copia. ' . self::USE_THIS . ' (action trash, template_id): va a la papelera y se puede deshacer. No se hizo nada.' );
		}
		if ( empty( $op['conditions'] ) || ! is_array( $op['conditions'] ) ) {
			return in_array( $action, array( 'create', 'update' ), true ) && array_key_exists( 'conditions', $op ) ? self::error( 'use_templates', 'Una lista vacía ponía la plantilla en TODO el sitio. Para que no se vea en ningún lado, ' . lcfirst( self::USE_THIS ) . ' (action conditions con [] o turn_off); para todo el sitio, manda ["include/general"]. No se hizo nada.' ) : $op;
		}
		$post = 'update' === $action ? get_post( (int) ( $op['post_id'] ?? 0 ) ) : null;
		$root = self::root( $post ? self::kind( $post ) : (string) ( $op['type'] ?? '' ) );
		$list = '' !== $root ? Digitalisimo_AI_Template_Places::check( array_values( $op['conditions'] ), $root ) : $op['conditions'];
		return is_string( $list ) ? self::error( 'conditions', $list . ' No se hizo nada.' ) : array_merge( $op, array( 'conditions' => $list ) );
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
			// Enlazada con el widget de plantilla, la pieza de un widget global o la de un listado, con las que alterna.
			$set    = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
			$others = array( $set['template_id'] ?? ( $el['templateID'] ?? 0 ) );
			foreach ( 'yes' === ( $set['alternate_template'] ?? '' ) && is_array( $set['alternate_templates'] ?? null ) ? $set['alternate_templates'] : array() as $row ) {
				$others[] = is_array( $row ) ? ( $row['template_id'] ?? 0 ) : 0;
			}
			foreach ( $linked && $depth < 2 ? array_unique( array_map( 'intval', array_filter( $others, 'is_scalar' ) ) ) : array() as $other ) {
				if ( $other && self::CPT === get_post_type( $other ) ) {
					self::each( self::tree( $other ), $use, true, $depth + 1 );
				}
			}
		}
	}

	/** ¿Lleva un logo? (el del sitio si lo tiene, o una imagen con su foto: en una cabecera es lo mismo) */
	private static function has_logo( $id ) {
		$has = false;
		self::each( self::tree( $id ), function ( array $el ) use ( &$has ) {
			$type = (string) ( $el['widgetType'] ?? '' );
			$set  = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
			if ( preg_match( '/logo/i', $type ) ) {
				$has = $has || 'theme-site-logo' !== $type || self::pictured( $set ) || ! function_exists( 'get_theme_mod' ) || (int) get_theme_mod( 'custom_logo' ) > 0;
			} elseif ( preg_match( '/(^|-)image$|svg/i', $type ) ) {
				$has = $has || self::pictured( $set );
			} elseif ( 'html' === $type ) {
				$has = $has || preg_match( '/<img\b[^>]*\bsrc\s*=\s*["\']?[^"\'\s>]|<svg\b/i', (string) ( is_string( $set['html'] ?? '' ) ? ( $set['html'] ?? '' ) : '' ) );
			}
		} );
		return (bool) $has;
	}

	/** ¿Esos ajustes traen una foto de verdad? (no la de relleno; la dirección de un enlace no cuenta) */
	private static function pictured( array $set ) {
		foreach ( $set as $key => $value ) {
			if ( in_array( $key, array( 'link', 'link_to' ), true ) ) {
				continue;
			}
			if ( '__dynamic__' === $key ? array_intersect( array( 'image', 'selected_icon' ), array_keys( (array) $value ) ) : ( is_array( $value ) && self::pictured( $value ) ) ) {
				return true;
			}
			if ( 'url' === $key && is_string( $value ) && '' !== trim( $value ) && false === strpos( $value, 'images/placeholder' ) || 'id' === $key && is_numeric( $value ) && $value > 0 ) {
				return true;
			}
		}
		return false;
	}

	/** ¿Se vería algo? Un contenedor sin nada adentro, o sólo con espacios, no es contenido. */
	private static function has_content( array $tree ) {
		$has = false;
		self::each( $tree, function ( array $el ) use ( &$has ) {
			$set = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
			$has = $has || ( isset( $el['widgetType'] ) ? ! in_array( $el['widgetType'], array( 'spacer', 'menu-anchor' ), true ) : self::pictured( $set ) );
		} );
		return $has;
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
		// Lo de la biblioteca no se enciende para verse: se pone donde haga falta.
		$words = array( 'publish' => '' === self::KINDS[ self::kind( $post ) ][2] ? 'lista para usarse' : 'encendid' . self::end( $post ), 'trash' => 'en la papelera', 'private' => 'privad' . self::end( $post ), 'pending' => 'pendiente de revisión' );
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
		foreach ( array( 'stops' => 'se_usa_en', 'stays' => 'sale_aunque_se_apague_en' ) as $how => $key ) {
			if ( $uses[ $how ] ) {
				$out[ $key ] = array_slice( $uses[ $how ], 0, 12 );
			}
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

	/**
	 * Dónde está puesta o desde dónde se abre, en llano: `stops`, donde deja de salir si se apaga, y `stays`, donde sigue saliendo.
	 *
	 * @return array{stops:string[],stays:string[]}
	 */
	private static function uses( $id ) {
		$out = array( 'stops' => array(), 'stays' => array() );
		foreach ( Digitalisimo_AI_Template_Uses::find( $id ) as $row ) {
			$words = $row['where'];
			if ( $row['post'] ) {
				$post  = get_post( $row['post'] );
				$words = ! $post || ! current_user_can( 'read_post', (int) $post->ID ) ? 'un contenido que tu usuario no puede ver' : ( self::CPT === $post->post_type ? self::named( $post ) : self::phrase( $post ) ) . ( '' !== $row['pending'] ? ' (en cambios sin publicar de ' . self::clip( $row['pending'], 40 ) . ')' : ( 'publish' === $post->post_status ? '' : ' (sin publicar)' ) );
			}
			$out[ $row['stays'] ? 'stays' : 'stops' ][] = $words;
		}
		$out          = array_map( function ( $list ) { return array_values( array_unique( $list ) ); }, $out );
		$out['stops'] = array_values( array_diff( $out['stops'], $out['stays'] ) );
		return $out;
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
		return array( 'write' => array( 'title' => $title ), 'text' => 'Voy a cambiarle el nombre ' . self::al( self::named( $post ) ) . ': se llamará «' . self::clip( $title ) . '». En tu sitio no se nota.' );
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
		return array( 'write' => array( 'conditions' => $list ? $list : null ), 'details' => $rows, 'text' => 'Voy a cambiar dónde se ve ' . self::named( $post ) . ': antes, ' . $P::say( $old ) . '; ahora, ' . $P::say( $list ) . '.' . self::not_pages( $list ) );
	}

	private static function not_pages( array $list ) {
		$text = Digitalisimo_AI_Template_Places::not_pages( $list );
		return '' !== $text ? ' Ojo: ' . $text : '';
	}

	/** Cómo se dicen los ajustes de una ventana que el constructor trae en inglés. */
	const LABELS = array(
		'width' => 'Ancho', 'height_type' => 'Alto', 'height' => 'Alto a la medida', 'content_position' => 'Posición del contenido', 'horizontal_position' => 'Posición a lo ancho', 'vertical_position' => 'Posición a lo alto',
		'overlay' => 'Fondo oscuro detrás', 'close_button' => 'Botón para cerrar', 'entrance_animation' => 'Animación al entrar', 'exit_animation' => 'Animación al salir', 'entrance_animation_duration' => 'Duración de la animación',
		'border_radius' => 'Esquinas redondeadas', 'close_button_position' => 'Lugar del botón para cerrar', 'close_button_vertical' => 'Botón para cerrar, a lo alto', 'close_button_horizontal' => 'Botón para cerrar, a lo ancho', 'close_button_color' => 'Color del botón para cerrar', 'close_button_background_color' => 'Fondo del botón para cerrar', 'close_button_hover_color' => 'Color del botón para cerrar al pasar el cursor', 'close_button_hover_background_color' => 'Fondo del botón para cerrar al pasar el cursor', 'icon_size' => 'Tamaño del botón para cerrar',
		'close_button_delay' => 'Segundos antes de mostrar el botón para cerrar', 'close_automatically' => 'Se cierra sola a los segundos', 'prevent_close_on_background_click' => 'No cerrar al hacer clic afuera', 'prevent_close_on_esc_key' => 'No cerrar con la tecla Esc', 'prevent_scroll' => 'No dejar bajar por la página', 'avoid_multiple_popups' => 'No salir si ya salió otra', 'open_selector' => 'Qué la abre', 'margin' => 'Margen de afuera', 'padding' => 'Espacio de adentro', 'classes' => 'Clases CSS', 'custom_css' => 'CSS propio',
	);

	private static function label( $key, array $controls ) {
		$base  = preg_replace( '/_(widescreen|laptop|tablet_extra|tablet|mobile_extra|mobile)$/', '', (string) $key );
		$label = self::LABELS[ $base ] ?? trim( wp_strip_all_tags( (string) ( $controls[ $key ]['label'] ?? '' ) ) );
		return ( '' !== $label ? $label : str_replace( '_', ' ', trim( (string) $key, '_' ) ) ) . ( $base === (string) $key ? '' : ' (' . ( preg_match( '/mobile/', (string) $key ) ? 'celular' : ( preg_match( '/tablet/', (string) $key ) ? 'tableta' : 'otras pantallas' ) ) . ')' );
	}

	/** Un dato con los atributos de cada etiqueta en orden: WordPress 7.2 los ordena al guardar y no cambia nada. */
	private static function ordered( $value ) {
		return is_array( $value ) ? array_map( array( __CLASS__, 'ordered' ), $value ) : ( is_string( $value ) ? Digitalisimo_AI_Assistant_Tools::sort_attributes( $value ) : $value );
	}

	/** Por qué esta persona no puede guardar esos ajustes, o null. `$mine`: los que pidió. */
	private static function no_html( $settings, array $controls, $mine = null ) {
		$bad = is_array( $settings ) ? self::would_alter( $settings, self::SETTINGS, self::CPT ) : array();
		if ( ! $bad ) {
			return null;
		}
		$own   = null === $mine ? $bad : array_intersect( $bad, $mine );
		$names = self::join( array_map( function ( $key ) use ( $controls ) { return self::clip( self::label( $key, $controls ), 50 ); }, array_slice( array_values( $own ? $own : $bad ), 0, 4 ) ) );
		return self::error( 'sanitized', 'Tu usuario no tiene permiso de HTML libre: al guardar, el sitio cambiaría ' . ( $own ? 'lo que va en esos ajustes' : 'otros ajustes que ya estaban' ) . ' (' . $names . '). No cambié nada. Pídeselo a un administrador del sitio.', 409 );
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
				$no = self::no_html( $done['settings'], $controls, $done['changed'] );
				if ( $no ) {
					return $no;
				}
				$write['settings'] = $done['settings'];
				$kinds             = array_values( array_intersect( array( 'code', 'tag' ), Digitalisimo_AI_Widget_Schema::sensitive( $done['changed'], $done['settings'], $controls, '', $now ) ) );
				$hidden            = Digitalisimo_AI_Widget_Schema::hidden( $done['changed'], $done['settings'], $controls );
				foreach ( $done['changed'] as $key ) {
					$label   = self::label( $key, $controls );
					$rows[]  = array( self::clip( $label, 60 ), isset( $done['settings'][ $key ] ) ? (string) Digitalisimo_AI_Page_Widgets::shared( 'value_words', $done['settings'][ $key ], false, 200 ) : 'el de fábrica' );
					$parts[] = $label;
				}
				$selector = isset( $input['settings']['open_selector'] ) ? (string) $done['settings']['open_selector'] : '';
				if ( $popup && '' !== $selector && ! Digitalisimo_AI_Popup_Rules::is_selector( $selector ) ) {
					return self::error( 'settings', '«' . self::clip( $selector ) . '» no sirve en open_selector: va lo que la abre al pulsarlo, como #oferta o .oferta (no toda la página). No cambié nada.' );
				}
				$others = self::others_pending( $post->ID );
				if ( $others ) {
					$warns[] = self::join( $others ) . ' también tiene cambios sin publicar en ella: si los publica, estos ajustes vuelven a como estaban.';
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
			if ( ! current_user_can( 'unfiltered_html' ) && function_exists( 'sanitize_meta' ) && self::ordered( sanitize_meta( Digitalisimo_AI_Popup_Rules::META, $next, 'post', self::CPT ) ) !== self::ordered( $next ) ) {
				return self::error( 'sanitized', self::FILTERED, 409 );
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
		if ( ! self::has_content( self::tree( $post->ID ) ) ) {
			return self::error( 'empty', self::ucfirst( self::named( $post ) ) . ' está vací' . self::end( $post ) . ': si l' . self::end( $post ) . ' enciendo, ahí no se vería nada. Ponle contenido primero (digitalisimo-ia/page-widgets o elementor/build-composition con post_id ' . (int) $post->ID . ').' );
		}
		$kind = self::kind( $post );
		$list = Digitalisimo_AI_Template_Places::clean( get_post_meta( $post->ID, Digitalisimo_AI_Template_Places::META, true ) );
		$e    = self::end( $post );
		$text = 'Voy a encender ' . self::named( $post ) . '.';
		if ( '' === self::root( $kind ) ) {
			$text .= ' Se ve sólo donde esté puesta.';
		} elseif ( $list ) {
			$text .= ' Se verá ' . Digitalisimo_AI_Template_Places::say( $list ) . '.' . self::not_pages( $list );
		} elseif ( 'popup' === $kind ) {
			$text .= ' No tiene páginas asignadas: sólo se abrirá desde un enlace o un botón que la llame.';
		} else {
			$text .= ' No tiene dónde verse todavía: falta decir en qué partes de tu sitio.';
		}
		if ( 'popup' === $kind && $list ) {
			$text .= ' ' . self::popup_words( Digitalisimo_AI_Popup_Rules::say( get_post_meta( $post->ID, Digitalisimo_AI_Popup_Rules::META, true ) ) );
		}
		$mine   = self::own_pending( $post->ID );
		$others = self::others_pending( $post->ID );
		if ( $mine || $others ) {
			$text .= ' Ojo: se verá lo que está guardado en ella; los cambios sin publicar ' . ( $mine ? 'que tienes tú' . ( $others ? ' y ' . self::join( $others ) : '' ) : 'de ' . self::join( $others ) ) . ' no entran.';
		}
		return array( 'write' => array( 'status' => array( 'post_status' => 'publish' ) ), 'text' => $text );
	}

	private static function plan_turn_off( $post ) {
		if ( 'publish' !== $post->post_status ) {
			return self::nothing( self::ucfirst( self::named( $post ) ) . ' ya está apagad' . self::end( $post ) . '.' );
		}
		return array( 'write' => array( 'status' => array( 'post_status' => 'draft' ) ), 'text' => 'Voy a apagar ' . self::named( $post ) . '. Queda guardad' . self::end( $post ) . ' para encenderl' . self::end( $post ) . ' cuando quieras.' . self::used_words( $post ) );
	}

	/** Qué pasa donde está puesta si se apaga, se manda a la papelera o se borra (`$forever`). */
	private static function used_words( $post, $forever = false ) {
		$uses = self::uses( $post->ID );
		if ( $forever ) {
			$uses = array( 'stops' => array_values( array_unique( array_merge( $uses['stops'], $uses['stays'] ) ) ), 'stays' => array() );
		}
		$P    = 'Digitalisimo_AI_Template_Places';
		$live = 'publish' === $post->post_status || $forever;
		$e    = self::end( $post );
		$text = $uses['stops'] ? ' Ojo: se usa en ' . $P::some( $uses['stops'], 5 ) . ( $live ? ', y ahí ' . ( 'popup' === self::kind( $post ) ? 'dejaría de abrirse.' : 'dejaría de salir.' ) : '.' ) : '';
		return $text . ( $uses['stays'] ? ' Ojo: en ' . $P::some( $uses['stays'], 5 ) . ' SIGUE saliendo, aunque esté apagad' . $e . ' o en la papelera: para que no se vea hay que quitarl' . $e . ' de ahí.' : '' );
	}

	private static function plan_bin( $post, $action ) {
		$was  = self::fields( $post->ID, array( 'status' ) );
		$plan = array( 'action' => $action, 'post' => $post, 'was' => $was, 'write' => array( 'status' => array( 'post_status' => 'trash' === $action ? 'trash' : 'draft' ) ) );
		if ( 'restore' === $action ) {
			return $plan + array( 'text' => 'Voy a sacar de la papelera ' . self::named( $post ) . '. Queda apagad' . self::end( $post ) . ': no se ve hasta que l' . self::end( $post ) . ' enciendas.' );
		}
		if ( ! self::bin_on() ) {
			$plan += array( 'forever' => true, 'text' => 'Voy a borrar para siempre ' . self::named( $post ) . '. En este sitio la papelera está apagada: no se puede recuperar.' . self::used_words( $post, true ), 'ack' => 'Sí, quiero borrarla para siempre.' );
		} else {
			$plan += array( 'text' => 'Voy a mandar a la papelera ' . self::named( $post ) . '. De ahí se puede sacar.' . self::used_words( $post ) );
		}
		$others = self::others_pending( $post->ID );
		if ( $others ) {
			$plan['text'] .= ' Ojo: ' . self::join( $others ) . ' tiene trabajo sin publicar en ella' . ( empty( $plan['forever'] ) ? ', que se va con ella.' : ', que también se pierde.' );
			$plan += array( 'ack' => 'Sí, sé que hay trabajo de otra persona ahí.' );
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
		$P        = 'Digitalisimo_AI_Template_Places';
		$location = self::location( $post );
		$popup    = 'popup' === self::kind( $post );
		$trap     = $popup ? self::trapped( $post, $plan, $a, $b ) : ( $a['on'] !== $b['on'] ? Digitalisimo_AI_Popup_Rules::traps( $post->ID, array( 'on' => $b['on'] ) ) : '' );
		if ( '' !== $trap && ! $popup ) {
			if ( $strict ) {
				return self::error( 'no_way_out', 'Con esto ' . Digitalisimo_AI_Popup_Rules::told( $trap ) . ' No cambié nada.', 409 );
			}
			$plan['text'] .= ' Ojo: con esto ' . $trap;
			$plan['ack']   = 'Sí, sé que esa ventana no se podrá cerrar.';
			$trap          = '';
		}
		$doubt = $popup ? self::doubt( $post, $plan, $a, $b ) : ( $a['on'] !== $b['on'] ? Digitalisimo_AI_Popup_Rules::doubt( $post->ID, array( 'on' => $b['on'] ), $plan['held'] ?? array() ) : '' );
		if ( '' !== $doubt ) {
			$plan['text'] .= ' Ojo: ' . $doubt;
			$plan['ack']   = $plan['ack'] ? $plan['ack'] : Digitalisimo_AI_Popup_Rules::UNSURE_ACK;
			$plan['asks']  = true;
		}
		if ( $popup && $b['on'] && 'barra' === self::way( $post, $plan['write'] ) && ( ! $a['on'] || 'barra' !== self::way( $post, $plan['was'] ) ) ) {
			$plan['text'] .= ' No tendrá botón para cerrarla: es una barra baja, y quien visite tu sitio la verá todo el tiempo mientras esté en la página.';
		}
		if ( '' !== $trap ) {
			if ( $b['on'] && $strict ) {
				return self::error( 'no_way_out', self::ucfirst( $trap ) . ' Con settings: {"close_button": "yes"}, o close_automatically con sus segundos. No cambié nada.' );
			}
			$plan['text'] .= ' Ojo: ' . $trap;
			$plan['ack']   = $b['on'] ? 'Sí, sé que no se podrá cerrar.' : $plan['ack'];
		}
		if ( $a === $b && ! $plan['kinds'] ) {
			return $plan;
		}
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
			$body  = 'single' !== $location || ! $shown[1] || ! array_diff( preg_grep( '#^include/#', $b['list'] ), array( 'include/singular/not_found404' ) ) || self::shows_body( $post->ID );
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
						return self::error( 'logo', self::ucfirst( self::named( $is ) ) . ' no lleva el logo, y quedaría en lugar ' . self::del( self::named( $was ) ) . ', que sí lo lleva: tu sitio perdería el logo de arriba. No cambié nada. Agrégaselo primero (digitalisimo-ia/page-widgets, add, widget_type theme-site-logo, post_id ' . $is . ').' );
					}
					$more[]      = 'Con esto la cabecera se queda sin logo.';
					$plan['ack'] = 'Sí, sé que se queda sin logo.';
				}
			}
			if ( isset( $said['gana'] ) && $strict && ! self::has_content( self::tree( $post->ID ) ) ) {
				return self::error( 'empty', self::ucfirst( self::named( $post ) ) . ' está vací' . self::end( $post ) . ': ahí no se vería nada. Ponle contenido primero (digitalisimo-ia/page-widgets, post_id ' . (int) $post->ID . ').' );
			}
			if ( isset( $said['gana'] ) && ! $body ) {
				$more[]      = 'Ojo: no lleva la pieza que muestra el contenido, así que lo escrito en esas páginas dejaría de verse.';
				$plan['ack'] = 'Sí, sé que ahí no se verá lo escrito en cada página.';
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
		// Aunque no tenga dónde verse: encendida o apagada, su código empieza o deja de correr donde esté puesta (el widget de
		// plantilla, un botón que abre la ventana, un enlace que se ponga mañana).
		if ( $a['on'] !== $b['on'] ) {
			$stirs[ $post->ID ] = true;
		}
		// Lo que empieza o deja de correr en cada plantilla que cambia de lugar.
		$code = array();
		foreach ( array_keys( $stirs ) as $id ) {
			$runs = $id ? self::runs( self::tree( $id ) ) : array();
			$list = array_merge( $runs['code'] ?? array(), $runs['tag'] ?? array() );
			if ( $id && Digitalisimo_AI_Content_Parts::runs( self::own_settings( get_post_meta( (int) $id, self::SETTINGS, true ) ) ) ) {
				$list[] = 'sus ajustes';
			}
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

	/** Cómo se cerraría esa ventana con esos campos (lo que no traen, como está). */
	private static function way( $post, array $fields ) {
		return Digitalisimo_AI_Popup_Rules::way_out( self::looks( $post, $fields ), self::tree( $post->ID ), self::rules_of( $post, $fields ) );
	}

	/** Las reglas de una ventana con esos campos (lo que no traen, como están). */
	private static function rules_of( $post, array $fields ) {
		return array_key_exists( 'popup', $fields ) ? $fields['popup'] : get_post_meta( $post->ID, Digitalisimo_AI_Popup_Rules::META, true );
	}

	/** Los ajustes de una plantilla con esos campos (lo que no traen, como está). */
	private static function looks( $post, array $fields ) {
		$set = array_key_exists( 'settings', $fields ) ? $fields['settings'] : get_post_meta( $post->ID, self::SETTINGS, true );
		return is_array( $set ) ? $set : array();
	}

	/** Lo que hay que preguntar si queda encendida y sólo se quita tocando fuera, sin saber si en la pantalla queda dónde; '' si nada. */
	private static function doubt( $post, array $plan, array $a, array $b ) {
		$R    = 'Digitalisimo_AI_Popup_Rules';
		$look = function ( array $fields ) use ( $post, $R ) { return $R::look( self::looks( $post, $fields ), self::tree( $post->ID ), self::rules_of( $post, $fields ) ); };
		if ( ! $b['on'] || 'quizá' !== ( $now = $look( (array) ( $plan['write'] ?? array() ) ) )['way'] || $R::is_held( $plan['held'] ?? array(), $post->ID, $now ) ) {
			return '';
		}
		$had = $look( (array) ( $plan['was'] ?? array() ) );
		return $a['on'] && in_array( $had['way'], array( '', 'quizá' ), true ) && ! $R::grew( $had, $now ) ? '' : $R::unsure( self::named( $post ), $now['where'] );
	}

	/** Una ventana que quien la ve no podría cerrar: por qué, o ''. Sólo si este cambio la deja así o la enciende así. */
	private static function trapped( $post, array $plan, array $a, array $b ) {
		$R    = 'Digitalisimo_AI_Popup_Rules';
		if ( '' !== self::way( $post, (array) ( $plan['write'] ?? array() ) ) ) {
			return '';
		}
		$had = '' !== self::way( $post, (array) ( $plan['was'] ?? array() ) );
		// Ya estaba así y con esto no sale en más lugares ni más veces: no se estorba (puede ser justo para quitarla).
		$rules = function ( array $fields ) use ( $post, $R ) { return $R::read( array_key_exists( 'popup', $fields ) ? $fields['popup'] : get_post_meta( $post->ID, $R::META, true ) ); };
		$now   = $rules( (array) ( $plan['was'] ?? array() ) );
		$next  = $rules( (array) ( $plan['write'] ?? array() ) );
		$more  = $R::is_pushier( $now['triggers'], $next['triggers'] ) || $R::is_looser( $now['rules'], $next['rules'] ) || $R::is_bigger( self::looks( $post, (array) ( $plan['was'] ?? array() ) ), self::looks( $post, (array) ( $plan['write'] ?? array() ) ) );
		if ( ! $had && ( ! $b['on'] || $a['on'] ) && ! $more && Digitalisimo_AI_Template_Places::within( $b['list'], $a['list'] ) ) {
			return '';
		}
		if ( ! $had && $a['on'] && $b['on'] ) {
			return 'ya está encendida sin un cierre que yo reconozca en un celular, y con esto taparía más, o saldría en más lugares o más veces. Ponle primero su botón para cerrar a la vista (o en menos de ' . $R::MAX_WAIT . ' segundos), que se cierre sola en ese tiempo o algo adentro que la cierre. Moverla de lugar o achicarla sí se puede.';
		}
		return 'así no habría cómo cerrarla pronto en un celular, y puede tapar tu sitio. Déjale su botón para cerrar a la vista (o en menos de ' . $R::MAX_WAIT . ' segundos), que se cierre sola en ese tiempo o algo adentro que la cierre.';
	}

	/** ¿Lleva la pieza que muestra lo escrito en cada página? */
	private static function shows_body( $id ) {
		$body = false;
		self::each( self::tree( $id ), function ( array $el ) use ( &$body ) { $body = $body || preg_match( '/(post|product)-content|product-data-tabs|nz-content|page-content/', (string) ( $el['widgetType'] ?? '' ) ); } );
		return $body;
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
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			$dirty = Digitalisimo_AI_Page_Widgets::shared( 'scrubbed', self::tree( $post->ID ), array() );
			if ( '' !== (string) $dirty ) {
				return self::error( 'sanitized', $dirty, 409 );
			}
			foreach ( self::carried( $post->ID ) as $key => $value ) {
				if ( self::DATA !== $key && function_exists( 'sanitize_meta' ) && self::ordered( sanitize_meta( $key, $value, 'post', self::CPT ) ) !== self::ordered( $value ) ) {
					return self::error( 'sanitized', 'Tu usuario no tiene permiso de HTML libre, y la copia ' . self::del( self::named( $post ) ) . ' saldría distinta (sus ajustes o su CSS). No cambié nada. Pídeselo a un administrador del sitio.', 409 );
				}
			}
		}
		$title = self::title( $input['title'] ?? '', self::would_save( 'post_title', self::clip( $post->post_title, 170 ) . ' (copia)' ) );
		return array( 'action' => 'duplicate', 'post' => $post, 'title' => $title, 'print' => self::whole( $post ), 'text' => 'Voy a duplicar ' . self::named( $post ) . '. La copia se llamará «' . self::clip( $title ) . '» y queda apagada y sin lugar donde verse, para que no le quite el suyo a la otra.', 'ack' => '' );
	}

	/** Lo que no viaja con una copia. @return string[] */
	private static function not_carried() {
		return array( Digitalisimo_AI_Template_Places::META, Digitalisimo_AI_Assistant_Tools::DRAFT_META, Digitalisimo_AI_Assistant_Tools::STAMP_META, self::BASE_META );
	}

	/** Lo guardado con una plantilla que su copia debe llevar igual. @return array<string,mixed> */
	private static function carried( $id ) {
		$out = array();
		foreach ( array_keys( (array) get_post_meta( (int) $id ) ) as $key ) {
			if ( ! preg_match( self::VOLATILE, (string) $key ) && ! in_array( $key, array_merge( self::not_carried(), array( '_elementor_import_session_id', '_digitalisimo_import_origin', 'digitalisimo_seo_canonical', '_yoast_wpseo_canonical', 'rank_math_canonical_url' ) ), true ) ) {
				$out[ (string) $key ] = get_post_meta( (int) $id, $key, true );
			}
		}
		ksort( $out );
		return $out;
	}

	/** En qué se distingue la copia de su original: '' si en nada. */
	private static function unlike( $post, $copy ) {
		$one = self::carried( $post->ID );
		$two = self::carried( $copy );
		foreach ( $one + $two as $key => $ignored ) {
			if ( ! array_key_exists( $key, $one ) || ! array_key_exists( $key, $two ) || wp_json_encode( self::ordered( $one[ $key ] ) ) !== wp_json_encode( self::ordered( $two[ $key ] ) ) && ! ( self::DATA === $key && self::design_of( $post->ID ) === self::design_of( $copy ) ) ) {
				return self::DATA === $key ? 'el contenido de la copia no quedó igual' : 'los ajustes de la copia no quedaron iguales';
			}
		}
		return '';
	}

	/** Lo guardado de una página, como lo ve esta persona en el constructor. @return array{0:object,1:array}|WP_Error */
	private static function page( array $input, $undo = false ) {
		$post = Digitalisimo_AI_Page_Widgets::shared( 'document', $input['post_id'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$whole = $undo ? null : Digitalisimo_AI_Page_Widgets::shared( 'one_piece', $post );
		if ( $whole ) {
			return self::error( 'global', $whole->get_error_message(), 409 );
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
		$settings = self::own_settings( 'page' === $kind ? get_post_meta( $post->ID, self::SETTINGS, true ) : array() );
		$no       = self::no_html( $settings, array() );
		if ( $no ) {
			return $no;
		}
		$mine = self::own_pending( $post->ID ) ? ' Se guarda con los cambios tuyos que aún no publicas.' : '';
		return array( 'action' => 'save_section', 'kind' => $kind, 'title' => $title, 'meta' => array(), 'tree' => $tree, 'print' => md5( (string) wp_json_encode( $tree ) ), 'settings' => $settings, 'text' => 'Voy a guardar ' . ( 'page' === $kind ? 'todo lo ' . self::del( $from ) : 'esa sección ' . self::del( $from ) ) . ' en tu biblioteca de plantillas, como «' . self::clip( $title ) . '», para usarla en otras páginas. La página no cambia.' . $mine . self::keys_words( $tree ), 'ack' => '' );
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

	/** ¿Todas las piezas tienen la forma que el constructor espera? (si no, falla a la mitad) */
	private static function well_made( array $tree, $depth = 0 ) {
		foreach ( $tree as $el ) {
			if ( $depth > 60 || ! is_array( $el ) || ! is_string( $el['elType'] ?? null ) || '' === $el['elType'] || ( 'widget' === $el['elType'] && ( ! is_string( $el['widgetType'] ?? null ) || '' === $el['widgetType'] ) )
				|| ! is_array( $el['settings'] ?? array() ) || ! is_array( $el['elements'] ?? array() ) || ! self::well_made( $el['elements'] ?? array(), $depth + 1 ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Los servidores de otros que trae: de los que se bajan archivos al traerla (los controles de fotos, galerías, íconos y
	 * videos, también dentro de listas) y los que carga quien la vea (CSS, HTML). Todos, por su nombre.
	 *
	 * @return array{0:string[],1:string[]}
	 */
	private static function brought_hosts( array $tree, array $settings ) {
		$own  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$get  = $load = array();
		$host = function ( $url ) use ( $own ) {
			$name = is_string( $url ) ? strtolower( trim( (string) wp_parse_url( 0 === strpos( trim( $url ), '//' ) ? 'https:' . trim( $url ) : trim( $url ), PHP_URL_HOST ), '[]' ) ) : '';
			return $name === $own ? '' : $name;
		};
		$walk = function ( $set, array $controls, $media = false ) use ( &$walk, &$get, &$load, $host ) {
			if ( ! is_array( $set ) ) {
				return;
			}
			// La foto, venga con número o sin él; las del constructor nuevo traen su dirección envuelta.
			$url = is_array( $set['url'] ?? null ) ? ( $set['url']['value'] ?? '' ) : ( $set['url'] ?? '' );
			if ( ( $media || array_key_exists( 'id', $set ) ) && '' !== $host( $url ) ) {
				$get[ $host( $url ) ] = true;
			}
			foreach ( $set as $key => $value ) {
				$type = (string) ( is_int( $key ) ? '' : ( $controls[ $key ]['type'] ?? '' ) );
				if ( is_array( $value ) ) {
					$walk( $value, 'repeater' === $type ? (array) ( $controls[ $key ]['fields'] ?? array() ) : ( is_int( $key ) ? $controls : array() ), in_array( $type, array( 'media', 'gallery', 'icons' ), true ) || ( $media && is_int( $key ) ) || ( 'value' === $key && isset( $set['library'] ) ) );
				} elseif ( is_string( $value ) && preg_match_all( '#(?:url\(|\bsrc\s*=|@import)\s*["\']?\s*(?:https?:)?//[^"\'\s)>;]+#i', $value, $m ) ) {
					$load += array_fill_keys( self::hosts( implode( "\n", $m[0] ) ), true ); // Un enlace que sólo se puede pulsar no carga nada.
				}
			}
		};
		self::each( $tree, function ( array $el ) use ( $walk ) {
			$widget   = isset( $el['widgetType'] ) ? Digitalisimo_AI_Page_Widgets::shared( 'widget', $el['widgetType'] ) : null;
			$controls = $widget && ! Digitalisimo_AI_Page_Widgets::shared( 'is_atomic', $widget ) ? Digitalisimo_AI_Page_Widgets::shared( 'controls_of', $widget ) : array();
			$walk( $el['settings'] ?? array(), is_array( $controls ) ? $controls : array() );
			$walk( $el['styles'] ?? array(), array() );
		}, false );
		$walk( $settings, array() );
		$get  = array_keys( array_diff_key( $get, array( '' => 1 ) ) );
		return array( $get, array_values( array_diff( array_keys( $load ), $get ) ) );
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
		if ( ! $tree || ! self::well_made( $tree ) || ( isset( $data['page_settings'] ) && ! is_array( $data['page_settings'] ) ) ) {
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
		$no = self::no_html( $settings, array() );
		if ( $no ) {
			return $no;
		}
		$title = self::title( $input['title'] ?? '', self::title( $data['title'] ?? '', 'Plantilla importada' ) );
		$count = 0;
		self::each( $tree, function () use ( &$count ) { ++$count; }, false );
		list( $hosts, $loads ) = self::brought_hosts( $tree, $settings );
		list( $risk, $ack ) = self::risks( $tree );
		if ( Digitalisimo_AI_Content_Parts::runs( $settings ) ) {
			$risk .= ' Sus ajustes llevan código.';
			$ack   = 'Sí, sé de dónde viene y quiero ponerlo.';
		}
		return array( 'action' => 'import', 'kind' => $kind, 'title' => $title, 'json' => md5( $text ), 'meta' => array(), 'text' => 'Voy a traer ' . self::KINDS[ $kind ][0] . ' «' . self::clip( $title ) . '», de ' . self::count_words( $count, 'pieza', 'piezas' ) . '. Queda apagada y sin lugar donde verse.' . ( 'popup' === $kind ? ' Cuándo sale, cuántas veces y a quién no se trae del archivo: hay que ponérselo después.' : '' ) . ( $hosts ? ' Al decir que sí, tu sitio bajará sus fotos de ' . self::join( $hosts ) . '.' : '' ) . ( $loads ? ' Al verse, carga cosas de ' . self::join( $loads ) . '.' : '' ) . $risk, 'ack' => $ack );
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
			return self::error( 'empty', self::ucfirst( self::named( $from ) ) . ' está vací' . self::end( $from ) . '.' );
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
		$dirty = Digitalisimo_AI_Page_Widgets::shared( 'scrubbed', self::put_all( $tree, $place, $new ), array(), $tree );
		if ( '' !== (string) $dirty ) {
			return self::error( 'sanitized', $dirty, 409 );
		}
		$trap  = $live ? Digitalisimo_AI_Popup_Rules::traps( $post->ID, array( 'tree' => self::put_all( $tree, $place, $new ) ) ) : '';
		$risk .= '' !== $trap ? ' Ojo: así no se podrá publicar: ' . $trap : '';
		$others = self::others_pending( $post->ID );
		return array( 'action' => 'insert', 'post' => $post, 'from' => (int) $from->ID, 'new' => $new, 'tree' => $tree, 'print' => md5( (string) wp_json_encode( array( $new, $tree ) ) ), 'place' => $place, 'title' => (string) $from->post_title, 'where' => $where, 'live' => $live, 'text' => 'Voy a poner en ' . $where . ( '' !== $place['words'] ? ', ' . $place['words'] . ',' : '' ) . ' una copia ' . self::del( self::named( $from ) ) . ' (' . self::count_words( $count, 'pieza', 'piezas' ) . '). Es una copia: si después cambias la plantilla, ahí no cambia.' . ( self::own_pending( $from->ID ) ? ' Va lo publicado en ella, sin tus cambios sin publicar.' : '' ) . $risk . ( $live ? ' Queda guardado sin publicar: tus visitantes lo verán cuando lo publiques.' : '' ) . ( $others ? ' Ojo: ' . self::join( $others ) . ' también tiene cambios sin publicar en esa página.' : '' ), 'ack' => $ack );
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
				$out[ $name ] = self::has_meta( $id, $key ) ? get_post_meta( (int) $id, $key, true ) : null;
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

	/**
	 * Corre algo que vuelve a guardar la entrada sin que cambie nada más: WordPress limpia otra vez el texto, el título y el
	 * extracto con los permisos de quien guarda, y a quien no tiene HTML libre se le iba lo que otra persona había puesto. Lo
	 * que no se pidió queda como está en la base, también la fecha de modificación: es la que decide si los cambios sin
	 * publicar de alguien se ven.
	 *
	 * @param array    $asked Columnas con el valor que deben quedar.
	 * @param string[] $free  Las que WordPress decide.
	 */
	private static function pinned( $id, array $asked, array $free, callable $do ) {
		$post = get_post( (int) $id );
		$keep = array();
		foreach ( self::COLUMNS as $column ) {
			if ( isset( $post->$column ) ) {
				$keep[ $column ] = $post->$column;
			}
		}
		$keep = array_diff_key( array_merge( $keep, $asked ), array_flip( $free ) );
		$hold = function ( $data, $given = array() ) use ( $id, $keep ) {
			return (int) ( $given['ID'] ?? 0 ) === (int) $id ? array_merge( $data, wp_slash( $keep ) ) : $data;
		};
		add_filter( 'wp_insert_post_data', $hold, PHP_INT_MAX, 2 );
		try {
			return $do();
		} finally {
			remove_filter( 'wp_insert_post_data', $hold, PHP_INT_MAX );
		}
	}

	/**
	 * Escribe esos campos y nada más. Con `$raw` (regresar una copia), tal cual: lo que se regresa ya estaba guardado así, y
	 * limpiarlo otra vez lo dejaría distinto.
	 */
	private static function write( $id, array $fields, $raw = false ) {
		$id   = (int) $id;
		$row  = array();
		if ( isset( $fields['title'] ) ) {
			$row['post_title'] = (string) $fields['title'];
		}
		$row += isset( $fields['status'] ) ? $fields['status'] : array();
		if ( $row ) {
			$post = get_post( $id );
			$free = $raw || ! isset( $row['post_title'] ) ? array() : array( 'post_title' );
			if ( 'publish' === ( $row['post_status'] ?? '' ) && ! isset( $row['post_date'] ) ) {
				// Al encenderla por primera vez WordPress le pone su fecha y su dirección.
				$free = array_merge( $free, '0000-00-00 00:00:00' === (string) $post->post_date_gmt ? array( 'post_date', 'post_date_gmt' ) : array(), '' === (string) $post->post_name ? array( 'post_name' ) : array() );
			}
			$done = self::pinned( $id, $row, $free, function () use ( $id, $row ) { return wp_update_post( wp_slash( array( 'ID' => $id ) + $row ), true ); } );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		foreach ( self::metas() as $name => $key ) {
			if ( ! array_key_exists( $name, $fields ) ) {
				continue;
			}
			$value = $fields[ $name ];
			$same  = function () use ( $value ) { return $value; };
			if ( null === $value ) {
				delete_post_meta( $id, $key );
			} elseif ( $raw ) {
				add_filter( 'sanitize_post_meta_' . $key, $same, PHP_INT_MAX );
				add_filter( 'sanitize_post_meta_' . $key . '_for_' . self::CPT, $same, PHP_INT_MAX );
				try {
					update_post_meta( $id, $key, wp_slash( $value ) );
				} finally {
					remove_filter( 'sanitize_post_meta_' . $key, $same, PHP_INT_MAX );
					remove_filter( 'sanitize_post_meta_' . $key . '_for_' . self::CPT, $same, PHP_INT_MAX );
				}
			} else {
				update_post_meta( $id, $key, wp_slash( $value ) );
			}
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
		if ( $places ) {
			// Las páginas que la llevan guardan su dibujo hasta un día: sin quitarlo, una apagada seguía saliendo.
			foreach ( array_unique( array_column( Digitalisimo_AI_Template_Uses::find( $id ), 'post' ) ) as $page ) {
				if ( $page ) {
					delete_post_meta( $page, '_elementor_element_cache' );
				}
			}
		}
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
		$entry = array( 'action' => $action, 'post' => $id, 'name' => self::named( $post ), 'before' => $plan['was'], 'want' => self::want( $plan['write'] ), 'design' => self::design_of( $id ), 'held' => empty( $plan['asks'] ) ? Digitalisimo_AI_Popup_Rules::held( $id ) : array() );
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
		if ( isset( $plan['write']['settings'] ) ) {
			self::pass_on( $id, $plan['was']['settings'] );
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

	/** Lo que esta persona tenga guardado sin publicar lleva su copia de los ajustes: se le pasa lo que cambió, o al publicarlo regresaría. */
	private static function pass_on( $id, $had ) {
		$auto = class_exists( 'Digitalisimo_AI_Pending_Guard' ) ? self::own_autosave( $id ) : null;
		if ( $auto ) {
			Digitalisimo_AI_Pending_Guard::sync( $id, $auto->ID, is_array( $had ) ? $had : array() );
		}
	}

	/** La huella de esos campos como están. */
	private static function state_print( $id, array $names ) {
		return md5( (string) wp_json_encode( self::fields( $id, $names ) ) );
	}

	/** Lo que WordPress anota al mandar algo a la papelera. */
	private static function marks( $id ) {
		$out = array();
		foreach ( self::TRASHED as $key ) {
			$out[ $key ] = self::has_meta( $id, $key ) ? get_post_meta( (int) $id, $key, true ) : null;
		}
		return $out;
	}

	private static function move_bin( $id, $action ) {
		$done = self::pinned( $id, array(), array( 'post_status', 'post_name' ), function () use ( $id, $action ) { return 'trash' === $action ? wp_trash_post( $id ) : wp_untrash_post( $id ); } );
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
				self::pinned( $id, array(), array( 'post_status', 'post_name' ), function () use ( $id, $before ) { return 'trash' === $before['status']['post_status'] ? wp_trash_post( $id ) : wp_untrash_post( $id ); } );
			}
			self::write( $id, $before, true );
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
				$skip = function ( $keys ) { return array_merge( (array) $keys, self::not_carried() ); };
				add_filter( 'digitalisimo_elements_duplicator_skip_meta', $skip );
				$id = \Digitalisimo_Elements_Duplicator::duplicate( $plan['post'] );
				remove_filter( 'digitalisimo_elements_duplicator_skip_meta', $skip );
				if ( is_wp_error( $id ) ) {
					$why = $id->get_error_message();
					$id  = 0;
					return $fail( $why );
				}
				self::update_entry( $change, array( 'made' => (int) $id ) );
				$unlike = self::unlike( $plan['post'], $id );
				if ( '' !== $unlike ) {
					return $fail( $unlike );
				}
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
			$others = self::others_pending( $post->ID );
			if ( $others ) {
				return self::error( 'changed_since', self::join( $others ) . ' tiene trabajo sin publicar en ' . self::named( $post ) . ': no la quito para no llevarme lo suyo.', 409 );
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
		// Lo que se regresa ya estaba, pero quien no tiene HTML libre no puede volver a poner código que otra persona quitó.
		$no = self::no_html( $entry['before']['settings'] ?? null, self::settings_controls( $post ) );
		if ( ! $no && isset( $entry['before']['title'] ) && self::would_save( 'post_title', $entry['before']['title'] ) !== (string) $entry['before']['title'] ) {
			$no = self::error( 'sanitized', self::FILTERED, 409 );
		}
		if ( $no ) {
			return $no;
		}
		$was  = self::fields( $post->ID, $names );
		$says = array(
			'rename'     => 'Voy a regresarle ' . self::al( self::named( $post ) ) . ' el nombre que tenía: «' . self::clip( (string) ( $entry['before']['title'] ?? '' ) ) . '».',
			'conditions' => 'Voy a dejar ' . self::named( $post ) . ' donde se veía antes: ' . Digitalisimo_AI_Template_Places::say( Digitalisimo_AI_Template_Places::clean( $entry['before']['conditions'] ?? array() ) ) . '.',
			'settings'   => 'Voy a dejar los ajustes ' . self::del( self::named( $post ) ) . ' como estaban antes de ese cambio.' . ( isset( $entry['before']['popup'] ) && 'popup' === self::kind( $post ) ? ' ' . self::popup_words( Digitalisimo_AI_Popup_Rules::say( $entry['before']['popup'] ) ) : '' ),
			'turn_on'    => 'Voy a apagar otra vez ' . self::named( $post ) . '.',
			'turn_off'   => 'Voy a encender otra vez ' . self::named( $post ) . '.',
			'trash'      => 'Voy a sacar de la papelera ' . self::named( $post ) . ' y dejarla como estaba.',
			'restore'    => 'Voy a regresar a la papelera ' . self::named( $post ) . '.',
		);
		$before = (array) $entry['before'];
		return self::with_effects( array( 'action' => (string) $entry['action'], 'post' => $post, 'was' => $was, 'write' => $before, 'held' => $entry['held'] ?? array(), 'text' => $says[ $entry['action'] ] ), self::seen( $post->ID, $was ), self::seen( $post->ID, $before ), false );
	}

	private static function undo_insert( array $entry, $since ) {
		$page = self::page( array( 'post_id' => (int) $entry['post'] ), true );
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
		$dirty = Digitalisimo_AI_Page_Widgets::shared( 'scrubbed', $after, array(), $tree );
		if ( '' !== (string) $dirty || ! Digitalisimo_AI_Page_Widgets::shared( 'confined', $tree, $after, $ids ) ) {
			return self::error( 'unexpected', '' !== (string) $dirty ? $dirty : 'Deshacer eso habría tocado algo más de la página. No cambié nada.', 409 );
		}
		$runs = self::runs( $gone );
		return array( 'post' => $post, 'after' => $after, 'tree' => $tree, 'text' => 'Voy a quitar ' . self::del( (string) $entry['where'] ) . ' la copia ' . self::del( (string) $entry['name'] ) . ' que puse.' . ( ! empty( $runs['code'] ) ? ' Lleva código que deja de correr (' . Digitalisimo_AI_Template_Places::some( $runs['code'], 4 ) . ').' : '' ), 'ack' => ! empty( $runs['code'] ) || ! empty( $runs['tag'] ) ? 'Sí, quiero quitarla con su código.' : '' );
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
			return array( 'ok' => true, 'nota' => 'Quité la copia ' . self::del( (string) $entry['name'] ) . ' ' . self::del( (string) $entry['where'] ) . '.' . ( ! empty( $entry['live'] ) ? ' ' . Digitalisimo_AI_Page_Widgets::PENDING : '' ) );
		}
		if ( isset( $entry['made'] ) ) {
			$done = self::throw_away( $plan['post'] );
			self::settled( $id, true );
			return $done;
		}
		$had = get_post_meta( $id, self::SETTINGS, true );
		if ( ! self::back( $id, $entry ) ) {
			return self::error( 'write', 'No pude dejar ' . (string) $entry['name'] . ' exactamente como estaba. La copia sigue guardada: revísala antes de repetir.', 500 );
		}
		if ( array_key_exists( 'settings', (array) $entry['before'] ) ) {
			self::pass_on( $id, $had );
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
