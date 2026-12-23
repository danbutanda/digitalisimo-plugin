<?php
defined( 'ABSPATH' ) || exit;

/**
 * Una sección que se actualiza sola con lo último publicado, desde el Asistente y el MCP (pedido del dueño del
 * 2026-12-22). Caso real: al rediseñar la portada de un sitio con miles de entradas, el Asistente la armó con tarjetas
 * fijas, copiando a mano títulos y fotos; la portada caducaba cada día y hubo que pedirle cinco veces las notas del día. El
 * constructor ya trae un listado que se llena solo (el widget «Entradas» de DIGITALÍSIMO Elements), pero ninguna
 * herramienta del MCP lo crea: `build-composition` y `manage-elements` sólo configuran elementos atómicos y una lista
 * cerrada de clásicos donde no está.
 *
 * Vale en cualquier sitio (regla del dueño: todo es global): cualquier tipo de contenido público con listado (entradas,
 * productos, proyectos…), cualquier clasificación suya (categorías, etiquetas, las propias), con los colores y las
 * letras de cada sitio. Nada va atado a un giro ni a nombres de categorías.
 *
 * La Ability `digitalisimo-ia/dynamic-list` (Digitalisimo_AI_Change_Tool):
 *
 * - `options` (sólo lee): los tipos de contenido con cuántos hay publicados, sus clasificaciones con los nombres más
 *   usados y los diseños; con `post_id`, las secciones de esa página (para `after`) y las que ya puso esta herramienta.
 * - `add`: pone la sección en un documento del constructor. Recibe la página, la posición, el tipo, el nombre de la
 *   categoría (o nada: todo el sitio), cuántos y uno de cuatro diseños. Con `replace` cambia en su lugar una sección
 *   que puso esta herramienta. Si con eso no hay nada publicado, no crea una sección vacía: lo dice y sugiere los
 *   nombres parecidos.
 * - `undo`: quita la sección (o deja la que había, si fue un cambio), si nadie la cambió después.
 *
 * Por qué el listado propio y no el bucle atómico (`e-collection-loop`): el listado funciona con el editor atómico
 * encendido o apagado, dentro de páginas clásicas y de páginas con contenedores atómicos; trae «no repetir» entre
 * listados de la misma página y columnas por dispositivo; y su CSS es el del documento, que el constructor regenera al
 * guardar. El bucle atómico exige el experimento atómico, no tiene «no repetir» y cada tarjeta es un árbol de
 * elementos con datos dinámicos que habría que armar y validar pieza por pieza.
 *
 * Guardar: como las herramientas del constructor (`build-composition`). Se toma el documento que ellas editan
 * (`get_doc_or_auto_save()`: el autoguardado de la persona si es más nuevo) y se guarda con
 * `Document_Mutator::save_as_draft( …, true )`: en una página publicada o privada el cambio queda en el autoguardado
 * (lo que ven los visitantes no cambia hasta `publish-document`) y la respuesta trae `preview_url`. Un borrador que
 * creó esta conversación se ajusta sin tarjeta, como con `build-composition`.
 *
 * Colores y letras (regla del dueño: en un sitio que ya existe se respetan los suyos): lo que el kit del sitio define
 * como propio se usa por referencia (el global del kit: si mañana cambia, la sección cambia con él); donde el kit tiene
 * los valores de fábrica se ponen los colores y las letras que el sitio de verdad usa (Digitalisimo_AI_Site_Look), y
 * siempre se comprueba que el texto se lea sobre el fondo.
 *
 * Rendimiento: cada listado pide sólo sus N entradas (N de 1 a 12, nunca todas). El listado de Elements cuenta además
 * todas las entradas del tipo para su paginación; como estas secciones no paginan, llevan un identificador de consulta
 * (QUERY_ID) con el que aquí se apaga esa cuenta (`no_found_rows`): una consulta con LIMIT por listado, sin recorrer
 * las demás entradas. Sin IA Tools activo el listado sigue funcionando, con la cuenta de siempre.
 */
final class Digitalisimo_AI_Dynamic_List extends Digitalisimo_AI_Change_Tool {
	const NAME        = 'digitalisimo-ia/dynamic-list';
	const CHANGES     = 'digitalisimo_ai_dynamic_list_changes';
	const ERR         = 'digitalisimo_ia_dynamic_list_';
	const ACTIONS     = array( 'add', 'undo' );
	const READS       = array( 'options' );
	const DESTRUCTIVE = array();
	const WHAT        = 'secciones que se actualizan solas';
	/** El listado de DIGITALÍSIMO Elements y el identificador de consulta de estas secciones (ver bound_query()). */
	const WIDGET      = 'digitalisimo-posts';
	const QUERY_ID    = 'digitalisimo_ia_lista';
	/** La clase CSS que marca la sección (y, con `--<diseño>`, cuál es): por ella se reconoce para cambiarla o listarla. */
	const CSS_CLASS   = 'digi-lista-viva';
	const MAX_COUNT   = 12;
	/** Desde cuántas publicaciones de un tipo el Asistente recibe la regla de usar esta herramienta (context()). */
	const ENOUGH      = 3;
	/** Tipos públicos que no son un listado de publicaciones. */
	const NOT_LISTED  = array( 'page', 'attachment', 'elementor_library', 'e-landing-page', 'e-floating-buttons' );
	/**
	 * El Asistente habla español aunque el sitio esté en otro idioma: los tipos y las clasificaciones de WordPress y de la
	 * tienda se dicen así (plural, singular); los demás, con la etiqueta que les puso el sitio.
	 */
	const TYPE_WORDS = array( 'post' => array( 'entradas', 'entrada' ), 'product' => array( 'productos', 'producto' ) );
	const TAX_WORDS  = array( 'category' => array( 'categorías', 'categoría' ), 'post_tag' => array( 'etiquetas', 'etiqueta' ), 'product_cat' => array( 'categorías de productos', 'categoría de producto' ), 'product_tag' => array( 'etiquetas de productos', 'etiqueta de producto' ), 'product_brand' => array( 'marcas', 'marca' ) );
	/** Cómo se le dice también a las entradas del blog. */
	const POST_ALIASES = array( 'entradas', 'entrada', 'notas', 'nota', 'noticias', 'noticia', 'artículos', 'artículo', 'publicaciones', 'blog', 'posts' );
	/** Cómo se le dice a la portada (la página de inicio que tiene elegida el sitio). */
	const FRONT_ALIASES = array( 'portada', 'inicio', 'home', 'pagina de inicio', 'pagina principal', 'la portada', 'el inicio' );
	/** Diseño => cuántas por omisión, qué muestra por omisión y cómo se dice. */
	const LAYOUTS = array(
		'grid'      => array( 'count' => 3, 'show' => array( 'image', 'date' ), 'words' => 'en tarjetas', 'what' => 'tarjetas en columnas (en celular, una debajo de otra)' ),
		'featured'  => array( 'count' => 4, 'show' => array( 'image', 'date', 'excerpt' ), 'words' => 'una grande y las demás chicas al lado', 'what' => 'una destacada grande y las demás chicas al lado (en celular, la grande arriba)' ),
		'list'      => array( 'count' => 4, 'show' => array( 'image', 'date', 'excerpt' ), 'words' => 'en lista', 'what' => 'una por renglón, con la foto a la izquierda' ),
		'headlines' => array( 'count' => 5, 'show' => array( 'date' ), 'words' => 'sólo los titulares', 'what' => 'sólo los titulares, sin foto' ),
	);
	const SHOW  = array( 'image' => 'foto', 'date' => 'fecha', 'category' => 'categoría', 'excerpt' => 'resumen', 'author' => 'autor' );
	/** Orden => [control del listado, orderby de WP_Query, sentido, cómo se dice]. Sólo datos que WordPress tiene. */
	const ORDERS = array(
		'recent'   => array( 'post_date', 'date', 'desc', 'lo más reciente' ),
		'updated'  => array( 'modified', 'modified', 'desc', 'lo último actualizado' ),
		'title'    => array( 'post_title', 'title', 'asc', 'por orden alfabético' ),
		'comments' => array( 'comment_count', 'comment_count', 'desc', 'lo más comentado' ),
	);
	const FACTORY_COLORS = array( 'primary' => '#6EC1E4', 'secondary' => '#54595F', 'text' => '#7A7A7A', 'accent' => '#61CE70' );
	const DARK  = '#1F2933';
	const LIGHT = '#FFFFFF';
	/** Plantillas que se ven en todo el sitio. */
	const SITEWIDE = array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'product', 'product-archive', 'loop-item', 'popup', 'widget' );
	/** Claves de ajustes donde un elemento (clásico o atómico) guarda texto visible. */
	const TEXT_KEYS = array( 'title', 'editor', 'text', 'heading', 'title_text', 'description_text', 'paragraph', 'html', 'content', 'label' );
	const SELF_EDITING = 'Tienes esa página abierta en el editor: recárgalo antes de seguir ahí, porque guardar desde el editor abierto pisaría este cambio.';
	const NO_VIEWS = 'No hay «lo más leído» ni «lo más visto»: el sitio no mide las visitas de cada publicación, así que eso no se ofrece.';

	/** @var bool */
	private static $booted = false;

	/** Arranque propio (desde el archivo principal): no depende de la lista de herramientas de otra clase. */
	public static function init() {
		if ( self::$booted || ! function_exists( 'add_filter' ) ) {
			return;
		}
		self::$booted = true;
		static::hooks();
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
		add_filter( 'elementor/mcp/server/tools', array( __CLASS__, 'server_tools' ) );
		add_filter( 'digitalisimo_ai_assistant_draft_editors', array( __CLASS__, 'draft_editors' ) );
		add_filter( 'digitalisimo_ai_assistant_draft_mode', array( __CLASS__, 'draft_mode' ), 20, 4 );
		add_filter( 'digitalisimo_ai_assistant_context', array( __CLASS__, 'context' ) );
		add_action( 'elementor/query/' . self::QUERY_ID, array( __CLASS__, 'bound_query' ), 10, 2 );
		add_action( 'elementor/query/query_results', array( __CLASS__, 'bound_results' ), 10, 2 );
	}

	/** El servidor MCP de DIGITALÍSIMO Elements la ofrece junto a las suyas. */
	public static function server_tools( $tools ) {
		$tools = is_array( $tools ) ? $tools : array();
		if ( function_exists( 'wp_register_ability' ) && ! in_array( self::NAME, $tools, true ) ) {
			$tools[] = self::NAME;
		}
		return $tools;
	}

	/** Un borrador que creó esta conversación se ajusta sin tarjeta, como con build-composition. */
	public static function draft_editors( $names ) {
		$names   = is_array( $names ) ? $names : array();
		$names[] = self::NAME;
		return array_values( array_unique( $names ) );
	}

	/** Sólo `add` (que cambia el `post_id` que trae) cuenta como ajustar un borrador; `undo` va siempre a la tarjeta. */
	public static function draft_mode( $mode, $entry = array(), $input = array(), $drafts = array() ) {
		if ( self::NAME === (string) ( is_array( $entry ) ? ( $entry['name'] ?? '' ) : '' ) && 'add' !== (string) ( is_array( $input ) ? ( $input['action'] ?? '' ) : '' ) ) {
			return '';
		}
		return $mode;
	}

	/**
	 * La regla para el modelo, sólo en los sitios que publican seguido (blog, noticias o catálogo): va en la parte
	 * variable de las instrucciones (el filtro `digitalisimo_ai_assistant_context`), así no cuenta en los sitios que no
	 * tienen qué listar ni cambia el prefijo que la API guarda en caché.
	 */
	public static function context( $text ) {
		$text = is_string( $text ) ? $text : '';
		if ( ! self::available() || ! self::has_listing() ) {
			return $text;
		}
		$rule = 'Este sitio publica contenido (blog, noticias o catálogo). Para «lo último», «lo más reciente», «las notas de hoy» o «las últimas de <categoría>» en una página usa SIEMPRE digitalisimo-ia/dynamic-list: deja una sección que se actualiza sola cada vez que se publica. Nunca copies a mano títulos, fotos ni enlaces de publicaciones en una página (caducan); sólo si la persona pide publicaciones elegidas una por una, y entonces avísale una vez que esas no se actualizan solas. Si la página ya tiene publicaciones copiadas a mano, propón cambiarlas por esa sección. No ofrezcas secciones sin datos reales detrás (por ejemplo «lo más leído»: el sitio no mide visitas).';
		return '' === trim( $text ) ? $rule : rtrim( $text ) . "\n" . $rule;
	}

	/** ¿El sitio tiene algo que listar? (un tipo con ENOUGH publicaciones o más). */
	public static function has_listing() {
		if ( ! function_exists( 'wp_count_posts' ) ) {
			return false;
		}
		foreach ( array_slice( array_keys( self::types() ), 0, 6 ) as $type ) {
			$counts = wp_count_posts( $type );
			if ( is_object( $counts ) && (int) ( $counts->publish ?? 0 ) >= self::ENOUGH ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Sin paginación no hace falta contar todas las entradas del tipo (en un sitio con decenas de miles, esa cuenta
	 * recorre el índice entero en cada listado): la consulta se queda en su LIMIT. Sólo en las secciones de esta
	 * herramienta (QUERY_ID) y mientras el listado siga sin paginar.
	 */
	public static function bound_query( $query, $widget = null ) {
		if ( ! is_object( $query ) || ! method_exists( $query, 'set' ) ) {
			return;
		}
		if ( is_object( $widget ) && method_exists( $widget, 'get_settings' ) && '' !== (string) $widget->get_settings( 'pagination_type' ) ) {
			return;
		}
		$query->set( 'no_found_rows', true );
	}

	/** El listado decide si pinta por `found_posts`: sin la cuenta, lo que hay es lo que trajo la consulta. */
	public static function bound_results( $query, $widget = null ) {
		if ( ! is_object( $query ) || ! is_object( $widget ) || ! method_exists( $widget, 'get_settings' ) ) {
			return;
		}
		if ( empty( $query->query_vars['no_found_rows'] ) || self::QUERY_ID !== (string) $widget->get_settings( 'posts_query_id' ) ) {
			return;
		}
		if ( empty( $query->found_posts ) ) {
			$query->found_posts = (int) ( $query->post_count ?? 0 );
		}
	}

	public static function definition() {
		return array(
			'label'               => 'Sección que se actualiza sola',
			'description'         => 'Pone en una página del constructor una sección que SE ACTUALIZA SOLA con lo último publicado: entradas del blog o noticias, o cualquier otro contenido con listado (productos, proyectos…), de todo el sitio o de una categoría, etiqueta u otra clasificación. Úsala siempre que pidan «lo último», «las notas de hoy», «lo más reciente» o «las 4 últimas de X»: nunca copies títulos ni fotos a mano en una página (caducan); sólo si piden publicaciones elegidas una por una, y entonces avisa una vez que esas no se actualizan. action options (sólo lee): tipos de contenido y cuántos hay, sus clasificaciones con los nombres más usados, los diseños y, con post_id, las secciones de esa página. add: post_id (o page: su título, o «portada»), type (por omisión las entradas), term (el nombre de la categoría o etiqueta como lo dijo la persona; sin term, todo el sitio; taxonomy sólo si hay dos con el mismo nombre), count (1 a 12), layout: grid (tarjetas en columnas), featured (una grande y las demás chicas al lado), list (una por renglón con la foto a la izquierda) o headlines (sólo titulares); show (image, date, category, excerpt, author), title (el título de la sección; "" para ninguno), order (recent, updated, title, comments), no_repeat (true: no repite lo que ya muestran los listados de arriba en la misma página), position (start o end) o after (texto visible de la sección tras la que va), replace (section_id de una sección de esta herramienta, para cambiarla en su lugar). Sale con los colores y las letras del sitio y se acomoda sola en celular. Los productos salen con foto, nombre y resumen, sin precio. Si con eso no hay nada publicado no crea nada y dice qué nombres parecidos hay: no inventes otro. En una página publicada queda guardada sin publicar: dale preview_url a la persona y publica con publish-document cuando lo pida. Sólo ordena por datos que el sitio tiene: no hay «lo más leído». Se puede deshacer (undo con change_id o el último).',
			'category'            => class_exists( 'Digitalisimo_AI_Assistant_Ability' ) ? Digitalisimo_AI_Assistant_Ability::CATEGORY : 'digitalisimo-ia',
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'    => array( 'type' => 'string', 'enum' => array_merge( self::READS, self::ACTIONS ) ),
					'post_id'   => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'La página (o plantilla del constructor) donde va.' ),
					'page'      => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'En vez de post_id: el título de la página, o «portada».' ),
					'type'      => array( 'type' => 'string', 'maxLength' => 60, 'description' => 'Tipo de contenido (como lo da options). Por omisión, las entradas.' ),
					'term'      => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Nombre de la categoría, etiqueta u otra clasificación. Sin él, todo el sitio.' ),
					'taxonomy'  => array( 'type' => 'string', 'maxLength' => 60, 'description' => 'Sólo si hay dos clasificaciones con ese nombre (como lo da options).' ),
					'count'     => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_COUNT ),
					'layout'    => array( 'type' => 'string', 'enum' => array_keys( self::LAYOUTS ) ),
					'show'      => array( 'type' => 'array', 'maxItems' => 5, 'items' => array( 'type' => 'string', 'enum' => array_keys( self::SHOW ) ) ),
					'title'     => array( 'type' => 'string', 'maxLength' => 120, 'description' => 'Título de la sección. Sin él, el nombre de la categoría o «Lo más reciente»; "" para no poner título.' ),
					'order'     => array( 'type' => 'string', 'enum' => array_keys( self::ORDERS ) ),
					'no_repeat' => array( 'type' => 'boolean' ),
					'position'  => array( 'type' => 'string', 'enum' => array( 'start', 'end' ) ),
					'after'     => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Texto visible (el título) de la sección tras la que va.' ),
					'replace'   => array( 'type' => 'string', 'maxLength' => 40, 'description' => 'section_id de una sección de esta herramienta, para cambiarla en su lugar.' ),
					'change_id' => array( 'type' => 'string', 'maxLength' => 32 ),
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
	/* Permiso y lectura.                                                   */
	/* ------------------------------------------------------------------ */

	protected static function can( $action, array $input ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return self::forbidden( 'Tu usuario no puede editar páginas.' );
		}
		if ( 'options' === $action && ( isset( $input['post_id'] ) || isset( $input['page'] ) ) ) {
			$post = self::document( $input );
			return is_wp_error( $post ) ? $post : true;
		}
		// En add y undo, quién puede cambiar qué lo dice el plan con el documento de ese cambio.
		return true;
	}

	protected static function read( $action, array $input ) {
		$out = array( 'tipos' => array() );
		foreach ( array_slice( self::types(), 0, 6, true ) as $name => $object ) {
			$counts = function_exists( 'wp_count_posts' ) ? wp_count_posts( $name ) : null;
			$row    = array( 'type' => (string) $name, 'nombre' => self::type_label( $object ), 'publicadas' => is_object( $counts ) ? (int) ( $counts->publish ?? 0 ) : 0, 'clasificaciones' => array() );
			foreach ( array_slice( self::taxonomies( $name ), 0, 4, true ) as $tax => $tax_object ) {
				$terms = self::terms( array( 'taxonomy' => $tax, 'orderby' => 'count', 'order' => 'DESC', 'number' => 20, 'hide_empty' => true ) );
				if ( ! $terms ) {
					continue;
				}
				$row['clasificaciones'][] = array(
					'taxonomy' => (string) $tax,
					'nombre'   => self::tax_label( $tax_object ),
					'mas_usadas' => array_map(
						function ( $term ) {
							return array( 'nombre' => self::clip( (string) $term->name, 60 ), 'publicadas' => (int) $term->count );
						},
						$terms
					),
				);
			}
			$out['tipos'][] = $row;
		}
		$out['disenos'] = array();
		foreach ( self::LAYOUTS as $layout => $info ) {
			$out['disenos'][] = array( 'layout' => $layout, 'es' => $info['what'], 'cuantas' => $info['count'], 'muestra' => $info['show'] );
		}
		$out['ordenes'] = array_keys( self::ORDERS );
		$out['nota']    = self::NO_VIEWS;
		if ( ! self::widget_ready() ) {
			$out['nota'] = 'Para poner estas secciones hace falta DIGITALÍSIMO Elements activo en este sitio. ' . $out['nota'];
		}
		if ( isset( $input['post_id'] ) || isset( $input['page'] ) ) {
			$post = self::document( $input );
			if ( is_wp_error( $post ) ) {
				return $post;
			}
			$loaded = self::load( (int) $post->ID );
			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}
			$out['post_id']   = (int) $post->ID;
			$out['donde']     = self::where( $post );
			$out['secciones'] = array();
			$out['listados']  = array();
			foreach ( array_slice( $loaded['tree'], 0, 40 ) as $el ) {
				if ( ! is_array( $el ) ) {
					continue;
				}
				$out['secciones'][] = self::first_text( $el );
				if ( self::is_ours( $el ) ) {
					$out['listados'][] = self::describe( $el );
				}
			}
		}
		$last = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$out['ultimo_cambio'] = array( 'change_id' => $last['id'] );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* El plan.                                                             */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		if ( ! self::widget_ready() ) {
			return new WP_Error( self::ERR . 'needs_elements', 'Para poner una sección que se actualiza sola hace falta DIGITALÍSIMO Elements activo en este sitio (el listado es suyo).', array( 'status' => 409, 'digitalisimo_setting' => true ) );
		}
		$post = self::document( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$lock = self::locked_by( (int) $post->ID );
		if ( '' !== $lock ) {
			return self::error( 'locked', $lock . ' tiene abierta ' . self::where( $post ) . ' en el editor ahora: no la cambio para no pisar lo que está haciendo. Inténtalo cuando la cierre.', 409 );
		}
		$type = self::type( $input['type'] ?? '' );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		$layout = isset( $input['layout'] ) ? (string) $input['layout'] : 'grid';
		if ( ! isset( self::LAYOUTS[ $layout ] ) ) {
			return self::error( 'layout', 'Ese diseño no existe: usa ' . self::join( array_keys( self::LAYOUTS ), ' o ' ) . '.' );
		}
		$count = isset( $input['count'] ) && is_numeric( $input['count'] ) ? (int) $input['count'] : (int) self::LAYOUTS[ $layout ]['count'];
		if ( $count < 1 || $count > self::MAX_COUNT ) {
			return self::error( 'count', 'Una sección muestra de 1 a ' . self::MAX_COUNT . ': para más, lo normal es enlazar al archivo de la categoría.' );
		}
		if ( 'featured' === $layout && $count < 2 ) {
			return self::error( 'count', 'El diseño featured lleva una grande y al menos una chica: pide 2 o más, o usa grid con 1.' );
		}
		$order = isset( $input['order'] ) ? (string) $input['order'] : 'recent';
		if ( ! isset( self::ORDERS[ $order ] ) ) {
			return self::error( 'order', 'Sólo se ordena por lo que el sitio sabe: ' . self::join( array_keys( self::ORDERS ), ' o ' ) . '. ' . self::NO_VIEWS );
		}
		$show = array_key_exists( 'show', $input ) && is_array( $input['show'] ) ? array_values( array_intersect( array_keys( self::SHOW ), array_map( 'strval', $input['show'] ) ) ) : self::LAYOUTS[ $layout ]['show'];
		if ( 'headlines' === $layout ) {
			$show = array_values( array_diff( $show, array( 'image' ) ) );
		}
		$term = null;
		if ( '' !== self::clean( $input['term'] ?? '' ) ) {
			$term = self::term( self::clean( $input['term'] ), (string) $type->name, self::clean( $input['taxonomy'] ?? '', 60 ) );
			if ( is_wp_error( $term ) ) {
				return $term;
			}
		}
		$loaded = self::load( (int) $post->ID );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		$tree  = $loaded['tree'];
		$place = self::place( $tree, $input );
		if ( is_wp_error( $place ) ) {
			return $place;
		}
		// ¿Hay algo que mostrar hoy? Sólo los N primeros identificadores: nunca se cuentan ni se cargan todas.
		$ids = self::sample( (string) $type->name, $term, $count, $order );
		if ( ! $ids ) {
			return self::empty_error( $type, $term );
		}
		if ( ! empty( $input['no_repeat'] ) ) {
			// Con «no repetir» sale lo que no muestran ya los listados de arriba: si no queda nada, tampoco hay sección.
			$above = self::shown_above( array_slice( $tree, 0, (int) $place['index'] ) );
			$ids   = $above ? self::sample( (string) $type->name, $term, $count, $order, $above ) : $ids;
			if ( ! $ids ) {
				return self::error( 'empty', 'Con no_repeat esta sección quedaría vacía: los listados que van arriba en la página ya muestran todo lo que hay' . ( $term ? ' de «' . self::clip( (string) $term->name, 60 ) . '»' : '' ) . '. No armé nada. Se puede poner sin no_repeat, más arriba, o con otra categoría: pregunta cuál.', 404 );
			}
		}
		$title = array_key_exists( 'title', $input ) ? self::clean( $input['title'], 120 ) : ( $term ? self::clip( (string) $term->name, 120 ) : 'Lo más reciente' );
		$spec  = array(
			'type'      => (string) $type->name,
			'term'      => $term ? (int) $term->term_taxonomy_id : 0,
			'taxonomy'  => $term ? (string) $term->taxonomy : '',
			'badge'     => self::badge_taxonomy( (string) $type->name, $term ),
			'count'     => $count,
			'layout'    => $layout,
			'show'      => $show,
			'title'     => $title,
			'order'     => $order,
			'no_repeat' => ! empty( $input['no_repeat'] ),
			'container' => self::containers(),
			'width'     => self::content_width( $post ),
		);
		$missing = 0;
		if ( in_array( 'image', $show, true ) ) {
			foreach ( $ids as $id ) {
				$missing += get_post_meta( (int) $id, '_thumbnail_id', true ) ? 0 : 1;
			}
		}
		return array(
			'post'     => $post,
			'type'     => $type,
			'term'     => $term,
			'spec'     => $spec,
			'index'    => $place['index'],
			'place'    => $place['words'],
			'replace'  => $place['replace'],
			'previous' => $place['previous'],
			'section'  => self::build( $spec, self::palette( 'grid' === $layout, $tree ) ),
			'ids'      => $ids,
			'missing'  => $missing,
		);
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar y deshacer.                                                  */
	/* ------------------------------------------------------------------ */

	protected static function apply( array $plan ) {
		$post   = $plan['post'];
		$loaded = self::load( (int) $post->ID );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		// Se vuelve a ubicar con el documento de este momento (alguien pudo guardar entre la tarjeta y el «sí»).
		$tree    = $loaded['tree'];
		$section = $plan['section'];
		if ( '' !== $plan['replace'] ) {
			$at = self::index_of( $tree, $plan['replace'] );
			if ( null === $at || ! self::is_ours( $tree[ $at ] ) ) {
				return self::error( 'gone', 'La sección que iba a cambiar ya no está en ' . self::where( $post ) . '. No cambié nada.', 409 );
			}
			$plan['previous'] = $tree[ $at ];
			$tree[ $at ]      = $section;
		} else {
			array_splice( $tree, min( (int) $plan['index'], count( $tree ) ), 0, array( $section ) );
		}
		// La copia para deshacer, ANTES de escribir.
		$id    = self::add( array( 'post' => (int) $post->ID, 'section' => (string) $section['id'], 'previous' => $plan['previous'], 'where' => self::where( $post ), 'label' => self::label( $plan ) ) );
		$saved = self::save( $loaded['doc'], $tree );
		if ( is_wp_error( $saved ) ) {
			self::drop( $id );
			return $saved;
		}
		// Cómo quedó de verdad en el documento guardado: con su huella se sabe después si alguien la cambió.
		// (Se lee del documento que devolvió el guardado, la página o su autoguardado, no volviendo a buscar cuál toca.)
		$now   = is_object( $saved ) && method_exists( $saved, 'get_elements_data' ) ? $saved->get_elements_data() : null;
		$now   = is_array( $now ) ? array_values( $now ) : array();
		$at    = self::index_of( $now, (string) $section['id'] );
		$kept  = null === $at ? null : $now[ $at ];
		if ( null === $kept ) {
			self::drop( $id );
			return new WP_Error( self::ERR . 'not_saved', 'El constructor no guardó la sección. No pude confirmar cómo quedó ' . self::where( $post ) . ': revísala antes de repetir.', array( 'status' => 500 ) );
		}
		self::update_entry( $id, array( 'hash' => self::hash( $kept ) ) );
		$live = in_array( (string) ( $post->post_status ?? '' ), array( 'publish', 'private' ), true );
		$out  = array(
			'ok'         => true,
			'change_id'  => $id,
			'post_id'    => (int) $post->ID,
			'section_id' => (string) $section['id'],
			'donde'      => self::where( $post ),
			'muestra'    => self::label( $plan ),
			'ahora_salen' => array_map(
				function ( $post_id ) {
					return self::clip( (string) get_the_title( (int) $post_id ), 70 );
				},
				array_slice( $plan['ids'], 0, 4 )
			),
			'estado'     => $live ? 'guardada_sin_publicar' : 'borrador',
			'nota'       => $live
				? 'La sección quedó guardada sin publicar: lo que ven los visitantes no cambió. Cuando la persona lo pida, publícala con publish-document (post_id ' . (int) $post->ID . ').'
				: 'La sección quedó en el borrador: no se ve en el sitio hasta que se publique.',
		);
		$out = array_merge( $out, self::links( $saved, (int) $post->ID, $live ) );
		if ( count( $plan['ids'] ) < (int) $plan['spec']['count'] ) {
			$out['nota'] .= ' Hoy sólo hay ' . count( $plan['ids'] ) . ' de las ' . (int) $plan['spec']['count'] . ' pedidas: se irá llenando sola conforme se publique.';
		}
		if ( $plan['missing'] ) {
			$out['sin_foto'] = (int) $plan['missing'];
			$out['nota']    .= $plan['missing'] === count( $plan['ids'] )
				? ' Ninguna de las que salen ahora tiene imagen destacada: saldrán sin foto.'
				: ' ' . (int) $plan['missing'] . ' de las ' . count( $plan['ids'] ) . ' que salen ahora no ' . ( 1 === (int) $plan['missing'] ? 'tiene imagen destacada y sale' : 'tienen imagen destacada y salen' ) . ' sin foto.';
		}
		if ( ! empty( $plan['spec']['no_repeat'] ) ) {
			$out['nota'] .= ' No repite lo que ya muestran los listados de arriba en la misma página.';
		}
		if ( self::sitewide( $post ) ) {
			$out['se_ve_en_todo_el_sitio'] = true;
		}
		if ( self::self_editing( (int) $post->ID ) ) {
			$out['nota'] .= ' ' . self::SELF_EDITING;
		}
		return $out;
	}

	protected static function undo_check( array $entry ) {
		$post = get_post( (int) ( $entry['post'] ?? 0 ) );
		if ( ! $post || 'trash' === ( $post->post_status ?? '' ) ) {
			return self::error( 'gone', 'Esa página ya no existe o está en la papelera.', 409 );
		}
		$post = self::document( array( 'post_id' => (int) $post->ID ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$lock = self::locked_by( (int) $post->ID );
		if ( '' !== $lock ) {
			return self::error( 'locked', $lock . ' tiene abierta ' . self::where( $post ) . ' en el editor ahora. Inténtalo cuando la cierre.', 409 );
		}
		$loaded = self::load( (int) $post->ID );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		$at = self::index_of( $loaded['tree'], (string) ( $entry['section'] ?? '' ) );
		if ( null === $at ) {
			return self::error( 'gone', 'Esa sección ya no está en ' . self::where( $post ) . ': no hay nada que deshacer.', 409 );
		}
		if ( '' === (string) ( $entry['hash'] ?? '' ) || ! hash_equals( (string) $entry['hash'], self::hash( $loaded['tree'][ $at ] ) ) ) {
			return self::error( 'changed', 'Alguien cambió esa sección después: no la deshago para no perder ese cambio. Se puede quitar o ajustar en el editor.', 409 );
		}
		return array( 'post' => $post, 'at' => $at, 'previous' => is_array( $entry['previous'] ?? null ) ? $entry['previous'] : null, 'label' => (string) ( $entry['label'] ?? '' ) );
	}

	protected static function apply_undo( array $plan ) {
		$post   = $plan['post'];
		$loaded = self::load( (int) $post->ID );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		$tree = $loaded['tree'];
		$at   = self::index_of( $tree, (string) ( $plan['entry']['section'] ?? '' ) );
		if ( null === $at ) {
			return self::error( 'gone', 'Esa sección ya no está en ' . self::where( $post ) . ': no hay nada que deshacer.', 409 );
		}
		if ( $plan['previous'] ) {
			$tree[ $at ] = $plan['previous'];
		} else {
			array_splice( $tree, $at, 1 );
		}
		$saved = self::save( $loaded['doc'], $tree );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$live = in_array( (string) ( $post->post_status ?? '' ), array( 'publish', 'private' ), true );
		$out  = array(
			'ok'      => true,
			'deshecho' => true,
			'post_id' => (int) $post->ID,
			'donde'   => self::where( $post ),
			'nota'    => ( $plan['previous'] ? 'La sección volvió a como estaba.' : 'La sección se quitó.' ) . ( $live ? ' Quedó guardado sin publicar: si la sección ya estaba publicada, sigue a la vista hasta publicar con publish-document (post_id ' . (int) $post->ID . ').' : '' ),
		);
		$out = array_merge( $out, self::links( $saved, (int) $post->ID, $live ) );
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta.                                                          */
	/* ------------------------------------------------------------------ */

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		$post = $plan['post'];
		$spec = $plan['spec'];
		$look = self::LAYOUTS[ $spec['layout'] ]['words'];
		$with = array();
		foreach ( $spec['show'] as $key ) {
			$with[] = self::SHOW[ $key ];
		}
		$what = self::label( $plan ) . ', ' . $look . ( $with ? ' con ' . self::join( $with ) : '' );
		if ( '' !== $plan['replace'] ) {
			$text = 'Voy a cambiar en ' . self::where( $post ) . ' la sección que se actualiza sola' . ( $plan['previous'] ? ' ' . self::quoted( self::first_text( $plan['previous'] ) ) : '' ) . ': ahora mostrará ' . $what . '.';
		} else {
			$text = 'Voy a poner en ' . self::where( $post ) . ( '' !== $plan['place'] ? ', ' . $plan['place'] . ',' : '' ) . ' una sección que se actualiza sola: ' . $what . '.';
		}
		if ( '' !== $spec['title'] ) {
			$text .= ' Lleva el título ' . self::quoted( $spec['title'] ) . '.';
		}
		$text .= ' Cada vez que se publique algo ahí, aparece solo, sin tocar la página.';
		if ( $spec['no_repeat'] ) {
			$text .= ' No repite lo que ya muestran los listados de arriba.';
		}
		if ( self::sitewide( $post ) ) {
			$text .= ' Es parte de todo tu sitio: se verá en todas las páginas que la usan.';
		}
		$status = (string) ( $post->post_status ?? '' );
		if ( in_array( $status, array( 'publish', 'private' ), true ) ) {
			$text .= ' Tu sitio no cambia todavía: queda guardada sin publicar para que la revises primero.';
		} else {
			$text .= ' Es un borrador: no se ve en tu sitio.';
		}
		if ( self::self_editing( (int) $post->ID ) ) {
			$text .= ' ' . self::SELF_EDITING;
		}
		return array( 'text' => $text, 'undo' => true );
	}

	protected static function undo_card( array $plan ) {
		$post = $plan['post'];
		$name = '' !== (string) $plan['label'] ? ' (' . $plan['label'] . ')' : '';
		$text = $plan['previous']
			? 'Voy a dejar como estaba la sección que se actualiza sola de ' . self::where( $post ) . $name . '.'
			: 'Voy a quitar de ' . self::where( $post ) . ' la sección que se actualiza sola' . $name . '.';
		if ( in_array( (string) ( $post->post_status ?? '' ), array( 'publish', 'private' ), true ) ) {
			$text .= ' Queda guardado sin publicar para que lo revises primero.';
		}
		return array( 'text' => $text, 'undo' => false );
	}

	/** «cuatro entradas de «Fútbol» (categoría), lo más reciente»: lo que muestra, sin números ni nombres internos. */
	private static function label( array $plan ) {
		$type  = $plan['type'];
		$count = (int) $plan['spec']['count'];
		list( $many, $one ) = self::type_words( $type );
		$text  = self::count_words( $count, $one, $many );
		if ( $plan['term'] ) {
			$tax   = function_exists( 'get_taxonomy' ) ? get_taxonomy( (string) $plan['term']->taxonomy ) : null;
			$text .= ' de ' . self::quoted( (string) $plan['term']->name ) . ( $tax ? ' (' . self::tax_words( $tax )[1] . ')' : '' );
		} else {
			$text .= ' de todo el sitio';
		}
		return $text . ', ' . self::ORDERS[ $plan['spec']['order'] ][3];
	}

	/* ------------------------------------------------------------------ */
	/* La sección (funciones puras).                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * El árbol de la sección: un contenedor (o una sección con columnas, donde el sitio no usa contenedores) con el
	 * título y uno o dos listados.
	 *
	 * @param array $spec    type, term (term_taxonomy_id), taxonomy, badge, count, layout, show, title, order, no_repeat, container
	 *                       y width (el ancho en px que tiene el contenido de la página: en una página angosta, menos columnas).
	 * @param array $palette Lo que devuelve palette(): colores y letras del sitio para la sección.
	 * @return array El elemento raíz, con ids nuevos.
	 */
	public static function build( array $spec, array $palette ) {
		$layout = (string) $spec['layout'];
		$show   = (array) $spec['show'];
		$count  = (int) $spec['count'];
		$image  = in_array( 'image', $show, true );
		$body   = array();
		// Cuántas tarjetas caben por fila sin apretarse (unos 250 px cada una): cuatro en una página de ancho normal.
		$width  = (int) ( $spec['width'] ?? 0 );
		$fit    = $width > 0 ? max( 1, min( 4, (int) floor( ( $width + 30 ) / 250 ) ) ) : 4;
		if ( 'featured' === $layout ) {
			$big   = self::listing( $spec, $palette, 'classic', array( 'n' => 1, 'columns' => array( 1, 1, 1 ), 'thumb' => $image ? 'top' : 'none', 'excerpt' => in_array( 'excerpt', $show, true ), 'size' => array( 30, 26, 22 ), 'tag' => 'h3' ) );
			$small = self::listing( $spec, $palette, 'classic', array( 'n' => $count - 1, 'columns' => array( 1, 1, 1 ), 'thumb' => $image ? 'left' : 'none', 'excerpt' => false, 'size' => array( 17, 17, 16 ), 'tag' => 'h4', 'skip' => 1, 'gap' => 18, 'image' => 36 ) );
			$body  = array( self::split( array( $big ), array( $small ), (bool) $spec['container'] ) );
		} elseif ( 'list' === $layout ) {
			$body = array( self::listing( $spec, $palette, 'classic', array( 'n' => $count, 'columns' => array( 1, 1, 1 ), 'thumb' => $image ? 'left' : 'none', 'excerpt' => in_array( 'excerpt', $show, true ), 'size' => array( 20, 20, 17 ), 'tag' => 'h3', 'gap' => 24 ) ) );
		} elseif ( 'headlines' === $layout ) {
			$cols = $count > 5 && $fit >= 2 ? 2 : 1;
			$body = array( self::listing( $spec, $palette, 'classic', array( 'n' => $count, 'columns' => array( $cols, $cols, 1 ), 'thumb' => 'none', 'excerpt' => in_array( 'excerpt', $show, true ), 'size' => array( 18, 18, 17 ), 'tag' => 'h3', 'gap' => 16 ) ) );
		} else {
			$cols = $count <= 4 ? $count : ( 0 === $count % 4 ? 4 : 3 );
			if ( $cols > $fit ) {
				// En una página angosta: las que quepan, sin dejar una sola suelta en la última fila si se puede evitar.
				$cols = $fit >= 3 && 0 !== $count % 3 && 0 === $count % 2 ? 2 : $fit;
			}
			$body = array( self::listing( $spec, $palette, 'cards', array( 'n' => $count, 'columns' => array( $cols, min( 2, $cols ), 1 ), 'thumb' => $image ? 'top' : 'none', 'excerpt' => in_array( 'excerpt', $show, true ), 'size' => array( $cols >= 4 ? 18 : 20, 18, 18 ), 'tag' => 'h3' ) ) );
		}
		$children = $body;
		if ( '' !== (string) $spec['title'] ) {
			array_unshift( $children, self::heading( (string) $spec['title'], $palette ) );
		}
		$classes = self::CSS_CLASS . ' ' . self::CSS_CLASS . '--' . $layout;
		if ( ! empty( $spec['container'] ) ) {
			return array(
				'id'       => self::new_id_el(),
				'elType'   => 'container',
				'isInner'  => false,
				'settings' => array(
					'content_width'  => 'boxed',
					'flex_direction' => 'column',
					'flex_wrap'      => 'nowrap',
					'flex_wrap_mobile' => 'nowrap',
					'flex_gap'       => array( 'unit' => 'px', 'size' => 24, 'column' => '24', 'row' => '24', 'isLinked' => true ),
					'padding'        => self::box( 32, 16 ),
					'padding_mobile' => self::box( 24, 16 ),
					'css_classes'    => $classes,
				),
				'elements' => $children,
			);
		}
		return array(
			'id'       => self::new_id_el(),
			'elType'   => 'section',
			'isInner'  => false,
			'settings' => array( 'css_classes' => $classes, 'padding' => self::box( 32, 16 ), 'padding_mobile' => self::box( 24, 16 ) ),
			'elements' => array( self::column( 100, $children ) ),
		);
	}

	/** Un listado («Entradas» de Elements) con su consulta acotada y los colores del sitio. */
	private static function listing( array $spec, array $palette, $skin, array $o ) {
		$p    = $skin . '_';
		$show = (array) $spec['show'];
		$meta = array_values( array_intersect( array( 'author', 'date' ), $show ) );
		$s    = array(
			'_skin'                     => $skin,
			'posts_post_type'           => (string) $spec['type'],
			'posts_orderby'             => self::ORDERS[ $spec['order'] ][0],
			'posts_order'               => self::ORDERS[ $spec['order'] ][2],
			'posts_ignore_sticky_posts' => 'yes',
			'posts_query_id'            => self::QUERY_ID,
			'pagination_type'           => '',
			$p . 'posts_per_page'       => (int) $o['n'],
			$p . 'columns'              => (string) $o['columns'][0],
			$p . 'columns_tablet'       => (string) $o['columns'][1],
			$p . 'columns_mobile'       => (string) $o['columns'][2],
			$p . 'thumbnail'            => (string) $o['thumb'],
			$p . 'show_title'           => 'yes',
			$p . 'title_tag'            => (string) $o['tag'],
			$p . 'show_excerpt'         => ! empty( $o['excerpt'] ) ? 'yes' : '',
			$p . 'excerpt_length'       => 22,
			$p . 'meta_data'            => $meta,
			$p . 'meta_separator'       => '·',
			$p . 'show_read_more'       => '',
			$p . 'row_gap'              => array( 'unit' => 'px', 'size' => (int) ( $o['gap'] ?? 30 ) ),
			$p . 'title_typography_typography'       => 'custom',
			$p . 'title_typography_font_size'        => array( 'unit' => 'px', 'size' => (int) $o['size'][0] ),
			$p . 'title_typography_font_size_tablet' => array( 'unit' => 'px', 'size' => (int) $o['size'][1] ),
			$p . 'title_typography_font_size_mobile' => array( 'unit' => 'px', 'size' => (int) $o['size'][2] ),
			$p . 'title_typography_line_height'      => array( 'unit' => 'em', 'size' => 1.25 ),
		);
		if ( ! empty( $spec['term'] ) ) {
			$s['posts_include']          = array( 'terms' );
			$s['posts_include_term_ids'] = array( (string) (int) $spec['term'] );
		}
		if ( ! empty( $spec['no_repeat'] ) ) {
			// «Evitar duplicados» del constructor: deja fuera lo que ya pintó cualquier listado anterior de la página
			// (también la destacada de esta misma sección).
			$s['posts_avoid_duplicates'] = 'yes';
		} elseif ( ! empty( $o['skip'] ) ) {
			$s['posts_offset'] = (int) $o['skip'];
		}
		if ( 'left' === $o['thumb'] ) {
			$width                          = (int) ( $o['image'] ?? 30 );
			$s[ $p . 'image_width' ]        = array( 'unit' => '%', 'size' => $width );
			$s[ $p . 'image_width_tablet' ] = array( 'unit' => '%', 'size' => $width );
			$s[ $p . 'image_width_mobile' ] = array( 'unit' => '%', 'size' => max( 34, $width ) );
			$s[ $p . 'item_ratio' ]         = array( 'unit' => 'px', 'size' => 0.66 );
			$s[ $p . 'item_ratio_mobile' ]  = array( 'unit' => 'px', 'size' => 0.66 );
		}
		if ( in_array( 'category', $show, true ) && '' !== (string) $spec['badge'] ) {
			if ( 'cards' === $skin ) {
				$s['cards_show_badge']     = 'yes';
				$s['cards_badge_taxonomy'] = (string) $spec['badge'];
			} elseif ( in_array( (string) $spec['badge'], array( 'category', 'post_tag' ), true ) ) {
				$s['digitalisimo_post_terms'] = array( (string) $spec['badge'] );
			}
		} elseif ( 'cards' === $skin ) {
			$s['cards_show_badge'] = '';
		}
		if ( 'cards' === $skin ) {
			$s['cards_show_avatar']  = '';
			$s['cards_card_padding'] = array( 'unit' => 'px', 'size' => 20 );
		}
		$s = self::paint( $s, $p . 'title_color', $palette[ 'cards' === $skin ? 'title_card' : 'title' ] );
		if ( 'cards' === $skin ) {
			$s = self::paint( $s, 'cards_badge_bg_color', $palette['accent'] );
			if ( '' !== (string) $palette['on_accent'] ) {
				$s['cards_badge_color'] = (string) $palette['on_accent'];
			}
		}
		if ( '' !== (string) $palette['heading_font'] ) {
			$s[ $p . 'title_typography_font_family' ] = (string) $palette['heading_font'];
		}
		if ( '' !== (string) $palette['body_font'] ) {
			foreach ( array( 'meta', 'excerpt' ) as $part ) {
				$s[ $p . $part . '_typography_typography' ]  = 'custom';
				$s[ $p . $part . '_typography_font_family' ] = (string) $palette['body_font'];
			}
		}
		return array( 'id' => self::new_id_el(), 'elType' => 'widget', 'widgetType' => self::WIDGET, 'settings' => $s, 'elements' => array() );
	}

	private static function heading( $title, array $palette ) {
		$s = array( 'title' => (string) $title, 'header_size' => 'h2' );
		$s = self::paint( $s, 'title_color', $palette['heading'] );
		if ( '' !== (string) $palette['heading_font'] ) {
			$s['typography_typography']  = 'custom';
			$s['typography_font_family'] = (string) $palette['heading_font'];
		}
		return array( 'id' => self::new_id_el(), 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => $s, 'elements' => array() );
	}

	/** Dos columnas (58 % y 42 %) que en celular quedan una debajo de otra. */
	private static function split( array $left, array $right, $container ) {
		if ( $container ) {
			$side = function ( $width, array $children ) {
				return array(
					'id'       => self::new_id_el(),
					'elType'   => 'container',
					'isInner'  => true,
					// Sin salto de línea: un contenedor en columna que «envuelve» (lo que el constructor pone en celular) mide mal
					// la altura de un listado con la foto a un lado y la sección siguiente se le encima (visto en Chrome).
					'settings' => array( 'content_width' => 'full', 'flex_direction' => 'column', 'flex_wrap' => 'nowrap', 'flex_wrap_mobile' => 'nowrap', 'width' => array( 'unit' => '%', 'size' => $width ), 'width_tablet' => array( 'unit' => '%', 'size' => $width ), 'width_mobile' => array( 'unit' => '%', 'size' => 100 ), 'padding' => self::box( 0, 0 ) ),
					'elements' => $children,
				);
			};
			return array(
				'id'       => self::new_id_el(),
				'elType'   => 'container',
				'isInner'  => true,
				'settings' => array( 'content_width' => 'full', 'flex_direction' => 'row', 'flex_direction_mobile' => 'column', 'flex_wrap' => 'nowrap', 'flex_wrap_mobile' => 'nowrap', 'flex_gap' => array( 'unit' => 'px', 'size' => 32, 'column' => '32', 'row' => '32', 'isLinked' => true ), 'padding' => self::box( 0, 0 ) ),
				'elements' => array( $side( 58, $left ), $side( 42, $right ) ),
			);
		}
		return array(
			'id'       => self::new_id_el(),
			'elType'   => 'section',
			'isInner'  => true,
			'settings' => array( 'structure' => '20' ),
			'elements' => array( self::column( 58, $left ), self::column( 42, $right ) ),
		);
	}

	private static function column( $size, array $children ) {
		return array( 'id' => self::new_id_el(), 'elType' => 'column', 'settings' => array( '_column_size' => (int) $size, '_inline_size' => 100 === (int) $size ? null : (int) $size ), 'elements' => $children );
	}

	private static function box( $vertical, $horizontal ) {
		return array( 'unit' => 'px', 'top' => (string) $vertical, 'right' => (string) $horizontal, 'bottom' => (string) $vertical, 'left' => (string) $horizontal, 'isLinked' => false );
	}

	/** Pone un color: por referencia al global del kit (`global`), fijo (`hex`) o nada (queda el de fábrica del widget). */
	private static function paint( array $settings, $key, array $color ) {
		if ( '' !== (string) ( $color['global'] ?? '' ) ) {
			$settings['__globals__']         = isset( $settings['__globals__'] ) && is_array( $settings['__globals__'] ) ? $settings['__globals__'] : array();
			$settings['__globals__'][ $key ] = 'globals/colors?id=' . $color['global'];
		} elseif ( '' !== (string) ( $color['hex'] ?? '' ) ) {
			$settings[ $key ] = (string) $color['hex'];
		}
		return $settings;
	}

	private static function new_id_el() {
		return substr( function_exists( 'random_bytes' ) ? bin2hex( random_bytes( 4 ) ) : md5( uniqid( '', true ) ), 0, 7 );
	}

	/* ------------------------------------------------------------------ */
	/* Colores y letras del sitio.                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Los colores y las letras de la sección, del sitio. Cada color es `global` (un papel del kit que el sitio definió:
	 * se usa por referencia), `hex` (un color que el sitio usa de verdad, donde el kit tiene el de fábrica) o vacío (el
	 * que trae el widget). Siempre se elige uno que se lea sobre el fondo.
	 *
	 * @param bool  $cards Las tarjetas tienen fondo blanco propio.
	 * @param array $tree  El documento donde va la sección: sus letras mandan sobre las del resto del sitio.
	 * @return array{heading:array,title:array,title_card:array,accent:array,on_accent:string,heading_font:string,body_font:string}
	 */
	public static function palette( $cards = false, array $tree = array() ) {
		$kit      = self::kit_settings();
		$roles    = array();
		foreach ( (array) ( $kit['system_colors'] ?? array() ) as $row ) {
			$hex = is_array( $row ) ? self::hex( (string) ( $row['color'] ?? '' ) ) : '';
			if ( '' !== $hex && isset( self::FACTORY_COLORS[ (string) ( $row['_id'] ?? '' ) ] ) ) {
				$roles[ (string) $row['_id'] ] = $hex;
			}
		}
		$look  = class_exists( 'Digitalisimo_AI_Site_Look' ) ? Digitalisimo_AI_Site_Look::read() : array();
		$own   = array();
		// Propio del kit: lo que el lector del diseño del sitio reconoce como del sitio; sin él, lo que no es de fábrica.
		foreach ( $roles as $role => $hex ) {
			if ( $look ? isset( $look['kit_colors'][ $role ] ) : strtoupper( $hex ) !== self::FACTORY_COLORS[ $role ] ) {
				$own[ $role ] = $hex;
			}
		}
		$brand = $look ? array_filter( array_map( array( __CLASS__, 'hex' ), (array) Digitalisimo_AI_Site_Look::brand_colors( $look ) ) ) : array();
		$fonts = $look ? (array) Digitalisimo_AI_Site_Look::fonts( $look ) : array();
		$page  = self::hex( (string) ( $kit['body_background_color'] ?? '' ) );
		$page  = '' !== $page ? $page : self::LIGHT;
		// $default: el papel que el widget usa de fábrica (dejarlo sin tocar es usar ése).
		$pick  = function ( array $order, $bg, $min, $default ) use ( $own, $brand, $roles ) {
			foreach ( $order as $role ) {
				if ( isset( $own[ $role ] ) && self::contrast( $own[ $role ], $bg ) >= $min ) {
					return array( 'global' => $role, 'hex' => '', 'value' => $own[ $role ] );
				}
			}
			foreach ( $order as $role ) {
				if ( isset( $brand[ $role ] ) && self::contrast( $brand[ $role ], $bg ) >= $min ) {
					return array( 'global' => '', 'hex' => $brand[ $role ], 'value' => $brand[ $role ] );
				}
			}
			// Sin color propio que se lea: el gris neutro del kit si se lee (por referencia), o el que mejor contraste.
			if ( isset( $roles['secondary'] ) && self::contrast( $roles['secondary'], $bg ) >= $min ) {
				return array( 'global' => 'secondary' === $default ? '' : 'secondary', 'hex' => '', 'value' => $roles['secondary'] );
			}
			$best = self::contrast( self::DARK, $bg ) >= self::contrast( self::LIGHT, $bg ) ? self::DARK : self::LIGHT;
			return array( 'global' => '', 'hex' => $best, 'value' => $best );
		};
		// El distintivo de las tarjetas: un color del sitio; sin colores propios, el gris neutro (nunca el verde de fábrica).
		$accent = array( 'global' => '', 'hex' => '#69727D', 'value' => '#69727D' );
		foreach ( array( $own, $brand ) as $n => $set ) {
			foreach ( array( 'accent', 'primary', 'secondary' ) as $role ) {
				if ( isset( $set[ $role ] ) ) {
					$accent = array( 'global' => 0 === $n ? $role : '', 'hex' => 0 === $n ? '' : $set[ $role ], 'value' => $set[ $role ] );
					break 2;
				}
			}
		}
		$kit_fonts = $look ? (array) ( $look['kit_fonts'] ?? array() ) : array();
		$here      = self::page_fonts( $tree );
		$fonts     = array( 'headings' => self::font( $here['headings'] ?? ( $fonts['headings'] ?? ( $here['body'] ?? '' ) ) ), 'body' => self::font( $here['body'] ?? ( $fonts['body'] ?? '' ) ) );
		return array(
			'heading'      => $pick( array( 'primary', 'secondary', 'text' ), $page, 3.0, 'primary' ),
			'title'        => $pick( array( 'secondary', 'text', 'primary' ), $page, 4.5, 'secondary' ),
			'title_card'   => $pick( array( 'secondary', 'text', 'primary' ), self::LIGHT, 4.5, 'secondary' ),
			'accent'       => $accent,
			'on_accent'    => self::contrast( self::LIGHT, $accent['value'] ) >= self::contrast( self::DARK, $accent['value'] ) ? self::LIGHT : self::DARK,
			// La letra: la global del kit si el sitio la definió; si no, la de esa página o la de las demás; si no, la del widget.
			'heading_font' => isset( $kit_fonts['primary'] ) ? '' : (string) ( $fonts['headings'] ?? '' ),
			'body_font'    => isset( $kit_fonts['text'] ) ? '' : (string) ( $fonts['body'] ?? '' ),
		);
	}

	/**
	 * Las letras que más usan los títulos y los textos de un documento, en elementos clásicos (`…typography_font_family`)
	 * y atómicos (`font-family` de sus estilos): así la sección sale con la letra de la página donde va aunque el kit
	 * traiga la de fábrica.
	 *
	 * @return array{headings?:string,body?:string}
	 */
	public static function page_fonts( array $tree ) {
		$count = array( 'headings' => array(), 'body' => array() );
		$walk  = function ( array $nodes, $depth ) use ( &$walk, &$count ) {
			foreach ( $nodes as $node ) {
				if ( ! is_array( $node ) || $depth > 12 ) {
					continue;
				}
				$type  = (string) ( $node['widgetType'] ?? '' );
				$kind  = in_array( $type, array( 'heading', 'e-heading', 'animated-headline' ), true ) ? 'headings' : 'body';
				$found = array();
				foreach ( (array) ( $node['settings'] ?? array() ) as $key => $value ) {
					if ( is_string( $value ) && preg_match( '/typography_font_family$/', (string) $key ) ) {
						$found[] = array( 0 === strpos( (string) $key, 'title_' ) ? 'headings' : $kind, $value );
					}
				}
				foreach ( (array) ( $node['styles'] ?? array() ) as $style ) {
					foreach ( (array) ( is_array( $style ) ? ( $style['variants'] ?? array() ) : array() ) as $variant ) {
						$font = is_array( $variant ) ? ( $variant['props']['font-family'] ?? null ) : null;
						if ( is_array( $font ) && in_array( (string) ( $font['$$type'] ?? '' ), array( 'font-family', 'string' ), true ) && is_string( $font['value'] ?? null ) ) {
							$found[] = array( $kind, $font['value'] );
						}
					}
				}
				foreach ( $found as $row ) {
					$family = self::font( $row[1] );
					if ( '' !== $family ) {
						$count[ $row[0] ][ $family ] = ( $count[ $row[0] ][ $family ] ?? 0 ) + 1;
					}
				}
				if ( ! self::is_ours( $node ) && ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
					$walk( $node['elements'], $depth + 1 );
				}
			}
		};
		$walk( $tree, 0 );
		$out = array();
		foreach ( $count as $kind => $families ) {
			if ( $families ) {
				arsort( $families );
				$out[ $kind ] = (string) array_key_first( $families );
			}
		}
		return $out;
	}

	/** Un nombre de letra (letras, números, espacios y guiones), o '' si el valor no lo es. */
	private static function font( $value ) {
		$family = is_string( $value ) ? trim( $value, " \t\"'" ) : '';
		return '' !== $family && strlen( $family ) <= 60 && preg_match( '/^[\p{L}\p{N} _-]+$/u', $family ) ? $family : '';
	}

	private static function kit_settings() {
		$kit      = (int) get_option( 'elementor_active_kit', 0 );
		$settings = $kit > 0 ? get_post_meta( $kit, '_elementor_page_settings', true ) : array();
		return is_array( $settings ) ? $settings : array();
	}

	/** #RRGGBB en mayúsculas, o '' si no es un color sólido. */
	public static function hex( $value ) {
		$value = strtoupper( trim( (string) $value ) );
		if ( preg_match( '/^#([0-9A-F])([0-9A-F])([0-9A-F])$/', $value, $m ) ) {
			return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}
		return preg_match( '/^#[0-9A-F]{6}$/', $value ) ? $value : '';
	}

	/** Contraste WCAG entre dos colores (1 a 21). */
	public static function contrast( $a, $b ) {
		$lum = function ( $hex ) {
			$hex = self::hex( $hex );
			if ( '' === $hex ) {
				return 1.0;
			}
			$out = 0.0;
			foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
				$c    = hexdec( substr( $hex, 1 + 2 * $i, 2 ) ) / 255;
				$out += $weight * ( $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
			}
			return $out;
		};
		$x = $lum( $a );
		$y = $lum( $b );
		return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
	}

	/* ------------------------------------------------------------------ */
	/* El contenido: tipos, clasificaciones y lo que hay hoy.               */
	/* ------------------------------------------------------------------ */

	/** Los tipos de contenido públicos con listado (nombre => objeto), las entradas primero. */
	public static function types() {
		if ( ! function_exists( 'get_post_types' ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) get_post_types( array( 'public' => true ), 'objects' ) as $name => $object ) {
			$name = (string) ( is_object( $object ) ? ( $object->name ?? $name ) : $name );
			if ( ! is_object( $object ) || in_array( $name, self::NOT_LISTED, true ) || 0 === strpos( $name, 'elementor' ) || 0 === strpos( $name, 'e-' ) ) {
				continue;
			}
			if ( function_exists( 'is_post_type_viewable' ) && ! is_post_type_viewable( $object ) ) {
				continue;
			}
			$out[ $name ] = $object;
		}
		if ( isset( $out['post'] ) ) {
			$out = array( 'post' => $out['post'] ) + $out;
		}
		return $out;
	}

	private static function type( $wanted ) {
		$types  = self::types();
		$wanted = self::clean( $wanted, 60 );
		if ( '' === $wanted ) {
			$wanted = isset( $types['post'] ) ? 'post' : (string) array_key_first( $types );
		}
		if ( isset( $types[ $wanted ] ) ) {
			return $types[ $wanted ];
		}
		$names = array();
		$shown = array();
		foreach ( $types as $name => $object ) {
			$names[ $name ] = array_merge( array( $name, (string) ( $object->labels->name ?? '' ), (string) ( $object->labels->singular_name ?? '' ) ), self::type_words( $object ), 'post' === $name ? self::POST_ALIASES : array() );
			$shown[ $name ] = '«' . self::type_label( $object ) . '»';
		}
		$picked = self::pick( $wanted, $names, 'un tipo de contenido', $shown );
		return is_wp_error( $picked ) ? $picked : $types[ $picked ];
	}

	/** [plural, singular] de un tipo de contenido, en minúsculas. */
	private static function type_words( $object ) {
		$name = (string) ( $object->name ?? '' );
		if ( isset( self::TYPE_WORDS[ $name ] ) ) {
			return self::TYPE_WORDS[ $name ];
		}
		$many = (string) ( $object->labels->name ?? ( $object->label ?? $name ) );
		return array( self::lower( $many ), self::lower( (string) ( $object->labels->singular_name ?? $many ) ) );
	}

	private static function type_label( $object ) {
		return self::ucfirst( self::type_words( $object )[0] );
	}

	/** [plural, singular] de una clasificación, en minúsculas. */
	private static function tax_words( $object ) {
		$name = (string) ( $object->name ?? '' );
		if ( isset( self::TAX_WORDS[ $name ] ) ) {
			return self::TAX_WORDS[ $name ];
		}
		$many = (string) ( $object->labels->name ?? ( $object->label ?? $name ) );
		return array( self::lower( $many ), self::lower( (string) ( $object->labels->singular_name ?? $many ) ) );
	}

	private static function tax_label( $object ) {
		return self::ucfirst( self::tax_words( $object )[0] );
	}

	/** Las clasificaciones visibles de un tipo (nombre => objeto): categorías, etiquetas y las propias. */
	public static function taxonomies( $type ) {
		if ( ! function_exists( 'get_object_taxonomies' ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) get_object_taxonomies( (string) $type, 'objects' ) as $name => $object ) {
			if ( is_object( $object ) && ! empty( $object->public ) && ( ! isset( $object->show_ui ) || $object->show_ui ) && 'post_format' !== (string) $name ) {
				$out[ (string) $name ] = $object;
			}
		}
		return $out;
	}

	private static function terms( array $args ) {
		if ( ! function_exists( 'get_terms' ) ) {
			return array();
		}
		$terms = get_terms( $args );
		return is_array( $terms ) ? array_values( array_filter( $terms, 'is_object' ) ) : array();
	}

	/**
	 * La categoría, etiqueta o clasificación que nombró la persona, entre las del tipo. Sin acentos ni mayúsculas; si no
	 * existe, el error dice las parecidas y las más usadas (no se elige otra por ella).
	 *
	 * @return object|WP_Error El término.
	 */
	private static function term( $wanted, $type, $taxonomy = '' ) {
		$taxes = self::taxonomies( $type );
		if ( ! $taxes ) {
			return self::error( 'no_taxonomy', 'Ese tipo de contenido no tiene categorías ni etiquetas: la sección sólo puede mostrar lo de todo el sitio (sin term).' );
		}
		if ( '' !== $taxonomy ) {
			$names = array();
			foreach ( $taxes as $name => $object ) {
				$names[ $name ] = array_merge( array( $name, (string) ( $object->labels->name ?? '' ), (string) ( $object->labels->singular_name ?? '' ) ), self::tax_words( $object ) );
			}
			$one = isset( $taxes[ $taxonomy ] ) ? $taxonomy : self::pick( $taxonomy, $names, 'una clasificación' );
			if ( is_wp_error( $one ) ) {
				return $one;
			}
			$taxes = array( $one => $taxes[ $one ] );
		}
		$key   = self::norm( $wanted );
		$slug  = function_exists( 'sanitize_title' ) ? (string) sanitize_title( $wanted ) : '';
		$found = array();
		foreach ( array_keys( $taxes ) as $tax ) {
			$lists = array(
				self::terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'name' => $wanted, 'number' => 10 ) ),
				self::terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'search' => $wanted, 'number' => 20 ) ),
			);
			if ( '' !== $slug ) {
				$lists[] = self::terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'slug' => $slug, 'number' => 5 ) );
			}
			foreach ( $lists as $list ) {
				foreach ( $list as $term ) {
					$found[ (int) $term->term_taxonomy_id ] = $term;
				}
			}
		}
		$exact = array();
		$like  = array();
		foreach ( $found as $id => $term ) {
			$name = self::norm( (string) $term->name );
			if ( $name === $key || ( '' !== $slug && (string) ( $term->slug ?? '' ) === $slug ) ) {
				$exact[ $id ] = $term;
			} elseif ( '' !== $key && false !== strpos( $name, $key ) ) {
				$like[ $id ] = $term;
			}
		}
		$hits = $exact ? $exact : $like;
		$show = function ( $term ) use ( $taxes ) {
			$tax = $taxes[ (string) $term->taxonomy ] ?? null;
			return '«' . self::clip( (string) $term->name, 60 ) . '»' . ( $tax ? ' (' . self::tax_words( $tax )[1] . ', ' . (int) $term->count . ')' : '' );
		};
		if ( 1 === count( $hits ) ) {
			return reset( $hits );
		}
		if ( count( $hits ) > 1 ) {
			// Dos con el mismo nombre (una dentro de otra categoría, o categoría y etiqueta): cada una con dónde está y con
			// su nombre interno, que sí es único y se acepta en term.
			$full = function ( $term ) use ( $show ) {
				$parent = ! empty( $term->parent ) && function_exists( 'get_term' ) ? get_term( (int) $term->parent, (string) $term->taxonomy ) : null;
				return $show( $term ) . ( is_object( $parent ) ? ', dentro de «' . self::clip( (string) $parent->name, 40 ) . '»' : '' ) . ' [term: ' . (string) ( $term->slug ?? '' ) . ']';
			};
			return self::error( 'ambiguous', 'Hay ' . self::count_words( count( $hits ) ) . ' que coinciden con «' . self::clip( $wanted ) . '»: ' . self::join( array_map( $full, array_slice( array_values( $hits ), 0, 8 ) ) ) . '. Hace falta saber cuál es: pregunta y repite con el term entre corchetes de la elegida (y taxonomy si son de clasificaciones distintas).' );
		}
		// No existe: las parecidas (entre las más usadas, sin recorrer todas) y las más usadas con algo publicado.
		$pool = array();
		foreach ( array_keys( $taxes ) as $tax ) {
			$pool = array_merge( $pool, self::terms( array( 'taxonomy' => $tax, 'orderby' => 'count', 'order' => 'DESC', 'number' => 200, 'hide_empty' => true ) ) );
		}
		$near = self::similar( $wanted, $pool );
		usort(
			$pool,
			function ( $a, $b ) {
				return (int) $b->count - (int) $a->count;
			}
		);
		$text = 'No encontré una categoría ni una etiqueta que se llame «' . self::clip( $wanted ) . '»: no armé nada.';
		if ( $near ) {
			$text .= ' Parecidas: ' . self::join( array_map( $show, $near ), ' o ' ) . '.';
		}
		if ( $pool ) {
			$text .= ' Las más usadas: ' . self::join( array_map( $show, array_slice( $pool, 0, 8 ) ) ) . '.';
		}
		return self::error( 'no_term', $text . ' Pregunta cuál es; no elijas otra por la persona.', 404 );
	}

	/** Los términos cuyo nombre se parece a lo escrito (una letra de más o de menos, o una parte), del más parecido al menos. */
	private static function similar( $wanted, array $terms, $max = 5 ) {
		$key    = substr( self::norm( $wanted ), 0, 80 );
		$scored = array();
		foreach ( $terms as $term ) {
			$name = substr( self::norm( (string) $term->name ), 0, 80 );
			if ( '' === $name || '' === $key ) {
				continue;
			}
			$score = 1 - levenshtein( $key, $name ) / max( strlen( $key ), strlen( $name ) );
			if ( false !== strpos( $name, $key ) || false !== strpos( $key, $name ) ) {
				$score = max( $score, 0.8 );
			}
			if ( $score >= 0.55 ) {
				$scored[] = array( $score, $term );
			}
		}
		usort(
			$scored,
			function ( $a, $b ) {
				return $b[0] <=> $a[0];
			}
		);
		return array_map(
			function ( $row ) {
				return $row[1];
			},
			array_slice( $scored, 0, $max )
		);
	}

	/** La clasificación del distintivo de cada tarjeta: la del término pedido o la primera jerárquica del tipo. */
	private static function badge_taxonomy( $type, $term ) {
		$taxes = self::taxonomies( $type );
		if ( isset( $taxes['category'] ) ) {
			return 'category';
		}
		foreach ( $taxes as $name => $object ) {
			if ( ! empty( $object->hierarchical ) ) {
				return (string) $name;
			}
		}
		return $term ? (string) $term->taxonomy : '';
	}

	/**
	 * Los identificadores de lo que saldría hoy (como mucho $count): una consulta con LIMIT, sin contar ni cargar el resto.
	 * Con los filtros del sitio (un plugin de idiomas deja sólo las del idioma, como en el listado) y sin $skip.
	 *
	 * @param int[] $skip Lo que ya muestran los listados de arriba (con no_repeat).
	 */
	private static function sample( $type, $term, $count, $order, array $skip = array(), $offset = 0 ) {
		$args = array(
			'post_type'              => (string) $type,
			'post_status'            => 'publish',
			'posts_per_page'         => max( 1, min( 100, (int) $count ) ),
			'orderby'                => self::ORDERS[ $order ][1] ?? 'date',
			'order'                  => strtoupper( self::ORDERS[ $order ][2] ?? 'desc' ),
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'suppress_filters'       => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		if ( $offset > 0 ) {
			$args['offset'] = (int) $offset;
		}
		if ( $skip ) {
			$args['post__not_in'] = array_values( array_map( 'intval', $skip ) );
		}
		if ( $term ) {
			$args['tax_query'] = array( array( 'taxonomy' => (string) $term->taxonomy, 'field' => 'term_taxonomy_id', 'terms' => array( (int) $term->term_taxonomy_id ) ) );
		}
		$ids = get_posts( $args );
		return is_array( $ids ) ? array_values( array_map( 'intval', $ids ) ) : array();
	}

	/**
	 * Lo que ya muestran los listados que quedan arriba de la sección (los de Elements, en el orden de la página): con
	 * «no repetir», el listado nuevo deja fuera justo eso. Se calcula con las mismas consultas acotadas (hasta 12
	 * listados de hasta 50), para no aprobar una sección que saldría vacía.
	 *
	 * @param array $above Los elementos de primer nivel que quedan antes de la sección.
	 * @return int[]
	 */
	private static function shown_above( array $above ) {
		$shown = array();
		$done  = 0;
		foreach ( $above as $el ) {
			foreach ( is_array( $el ) ? self::listings( $el ) : array() as $listing ) {
				if ( ++$done > 12 ) {
					break 2;
				}
				$s     = self::listing_settings( $listing );
				$term  = $s['term'] > 0 && function_exists( 'get_term_by' ) ? get_term_by( 'term_taxonomy_id', $s['term'] ) : null;
				$order = 'recent';
				foreach ( self::ORDERS as $key => $row ) {
					$order = $row[0] === $s['orderby'] ? $key : $order;
				}
				$found = self::sample( $s['type'], is_object( $term ) ? $term : null, min( 50, max( 1, $s['count'] ) ), $order, $s['avoid'] ? $shown : array(), $s['offset'] );
				$shown = array_values( array_unique( array_merge( $shown, $found ) ) );
			}
		}
		return $shown;
	}

	/**
	 * Lo que decide qué muestra un listado, con los valores de fábrica del widget donde falta el ajuste (el editor, al
	 * guardar, quita los ajustes que valen lo de fábrica: `_skin` classic, entradas, por fecha, 6 por página, foto arriba).
	 */
	private static function listing_settings( array $listing ) {
		$s    = (array) ( $listing['settings'] ?? array() );
		$skin = (string) ( $s['_skin'] ?? '' );
		$skin = '' !== $skin ? $skin : 'classic';
		$terms = in_array( 'terms', (array) ( $s['posts_include'] ?? array() ), true ) ? array_values( array_filter( array_map( 'intval', (array) ( $s['posts_include_term_ids'] ?? array() ) ) ) ) : array();
		return array(
			'skin'    => $skin,
			'type'    => '' !== (string) ( $s['posts_post_type'] ?? '' ) ? (string) $s['posts_post_type'] : 'post',
			'terms'   => $terms,
			'term'    => (int) ( $terms[0] ?? 0 ),
			'count'   => isset( $s[ $skin . '_posts_per_page' ] ) && '' !== $s[ $skin . '_posts_per_page' ] ? (int) $s[ $skin . '_posts_per_page' ] : 6,
			'offset'  => (int) ( $s['posts_offset'] ?? 0 ),
			'avoid'   => 'yes' === (string) ( $s['posts_avoid_duplicates'] ?? '' ),
			'orderby' => '' !== (string) ( $s['posts_orderby'] ?? '' ) ? (string) $s['posts_orderby'] : 'post_date',
			'order'   => '' !== (string) ( $s['posts_order'] ?? '' ) ? strtolower( (string) $s['posts_order'] ) : 'desc',
			'thumb'   => '' !== (string) ( $s[ $skin . '_thumbnail' ] ?? '' ) ? (string) $s[ $skin . '_thumbnail' ] : 'top',
			'exclude' => array( array_values( (array) ( $s['posts_exclude'] ?? array() ) ), array_values( array_map( 'intval', (array) ( $s['posts_exclude_ids'] ?? array() ) ) ), array_values( array_map( 'intval', (array) ( $s['posts_exclude_term_ids'] ?? array() ) ) ) ),
		);
	}

	private static function empty_error( $type, $term ) {
		$many = self::type_words( $type )[0];
		if ( ! $term ) {
			return self::error( 'empty', 'Todavía no hay ' . $many . ' que mostrar en el sitio (nada publicado): no armé una sección vacía. Cuando haya, se puede poner.', 404 );
		}
		$pool = self::terms( array( 'taxonomy' => (string) $term->taxonomy, 'orderby' => 'count', 'order' => 'DESC', 'number' => 8, 'hide_empty' => true ) );
		$text = '«' . self::clip( (string) $term->name, 60 ) . '» existe pero no tiene ' . $many . ' que mostrar (nada publicado ahí): no armé una sección vacía.';
		if ( $pool ) {
			$text .= ' Con publicaciones hay: ' . self::join(
				array_map(
					function ( $t ) {
						return '«' . self::clip( (string) $t->name, 60 ) . '» (' . (int) $t->count . ')';
					},
					$pool
				)
			) . '.';
		}
		return self::error( 'empty', $text . ' Pregunta cuál quiere; no elijas otra por la persona.', 404 );
	}

	/* ------------------------------------------------------------------ */
	/* El documento.                                                        */
	/* ------------------------------------------------------------------ */

	private static function builder() {
		return class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance ) && is_object( \Elementor\Plugin::$instance ) ? \Elementor\Plugin::$instance : null;
	}

	/** ¿Está el listado de DIGITALÍSIMO Elements en este sitio? */
	public static function widget_ready() {
		$builder = self::builder();
		return $builder && isset( $builder->widgets_manager ) && is_object( $builder->widgets_manager ) && (bool) $builder->widgets_manager->get_widget_types( self::WIDGET );
	}

	/**
	 * Lo mismo, sin obligar al constructor a registrar todos sus widgets (para las instrucciones, que se arman en cada
	 * mensaje del chat): basta con que Elements haya cargado su módulo de listados.
	 */
	private static function available() {
		return class_exists( 'Digitalisimo\\Elements\\Loop\\Module', false ) || self::widget_ready();
	}

	/** ¿El sitio usa contenedores? (si no, la sección se arma con secciones y columnas). */
	private static function containers() {
		$builder = self::builder();
		return ! $builder || ! isset( $builder->experiments ) || ! is_object( $builder->experiments ) || (bool) $builder->experiments->is_feature_active( 'container' );
	}

	/**
	 * El ancho, en px, que tiene el contenido de esa página: el del kit del sitio (1140 de fábrica) o, con un tema de
	 * bloques y su plantilla de página (no la de ancho completo del constructor), el ancho de contenido del tema, que
	 * es más angosto (645 px en los temas de WordPress). Con un tema clásico no hay un dato fiable: el del kit.
	 */
	private static function content_width( $post ) {
		$kit = self::kit_settings();
		$box = (int) ( is_array( $kit['container_width'] ?? null ) ? ( $kit['container_width']['size'] ?? 0 ) : 0 );
		$box = $box >= 300 ? $box : 1140;
		if ( 'elementor_library' === (string) ( $post->post_type ?? '' ) || in_array( (string) get_post_meta( (int) $post->ID, '_wp_page_template', true ), array( 'elementor_header_footer', 'elementor_canvas' ), true ) ) {
			return $box;
		}
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && function_exists( 'wp_get_global_settings' ) ) {
			$size = wp_get_global_settings( array( 'layout', 'contentSize' ) );
			if ( is_string( $size ) && preg_match( '/^\s*(\d+)(?:\.\d+)?px\s*$/', $size, $m ) && (int) $m[1] >= 300 ) {
				return min( $box, (int) $m[1] );
			}
		}
		return $box;
	}

	/** La página (por número, por título o «portada») si esta persona puede cambiarla con el constructor. */
	private static function document( array $input ) {
		$id = isset( $input['post_id'] ) && is_numeric( $input['post_id'] ) ? (int) $input['post_id'] : 0;
		if ( $id <= 0 && '' !== self::clean( $input['page'] ?? '' ) ) {
			$id = self::page_by_title( self::clean( $input['page'] ) );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
		}
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || in_array( (string) ( $post->post_type ?? '' ), array( 'revision', 'attachment', 'nav_menu_item' ), true ) ) {
			return self::error( 'missing_post', 0 === $id ? 'Falta la página: post_id, o page con su título (o «portada»).' : 'No encontré esa página.', 0 === $id ? 400 : 404 );
		}
		if ( 'trash' === ( $post->post_status ?? '' ) ) {
			return self::error( 'trashed', 'Esa página está en la papelera.', 409 );
		}
		// Sin el título: quien no puede editarla no tiene por qué saber cómo se llama (un borrador o una privada de otra persona).
		if ( ! current_user_can( 'edit_post', (int) $post->ID ) ) {
			return self::forbidden( 'Tu usuario no puede editar esa página.' );
		}
		if ( class_exists( '\Elementor\User' ) && is_callable( array( '\Elementor\User', 'is_current_user_can_edit' ) ) && ! \Elementor\User::is_current_user_can_edit( (int) $post->ID ) ) {
			return self::forbidden( 'Tu usuario no puede usar el constructor en ' . self::where( $post ) . '.' );
		}
		if ( 'builder' !== (string) get_post_meta( (int) $post->ID, '_elementor_edit_mode', true ) ) {
			return self::error( 'not_builder', self::ucfirst( self::where( $post ) ) . ' no está hecha con el constructor de páginas: esta sección sólo se pone en páginas del constructor. Se puede crear una página nueva con él y ponerla ahí.' );
		}
		return $post;
	}

	private static function page_by_title( $title ) {
		if ( in_array( self::norm( $title ), self::FRONT_ALIASES, true ) && 'page' === (string) get_option( 'show_on_front', '' ) && (int) get_option( 'page_on_front', 0 ) > 0 ) {
			return (int) get_option( 'page_on_front', 0 );
		}
		$pages = get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' ), 's' => $title, 'posts_per_page' => 20, 'orderby' => 'modified', 'order' => 'DESC' ) );
		$names = array();
		foreach ( is_array( $pages ) ? $pages : array() as $page ) {
			// Sólo las que esta persona puede editar: las demás no se nombran ni en un error.
			if ( current_user_can( 'edit_post', (int) $page->ID ) ) {
				$names[ (int) $page->ID ] = (string) ( $page->post_title ?? '' );
			}
		}
		return self::pick( $title, $names, 'una página' );
	}

	/** El documento que editan las herramientas del constructor: el autoguardado de la persona si es más nuevo. */
	private static function load( $post_id ) {
		$builder = self::builder();
		$doc     = $builder && isset( $builder->documents ) && is_object( $builder->documents ) ? $builder->documents->get_doc_or_auto_save( (int) $post_id, (int) get_current_user_id() ) : null;
		if ( ! is_object( $doc ) ) {
			return self::error( 'not_builder', 'El constructor no pudo abrir esa página.', 409 );
		}
		$tree = $doc->get_elements_data();
		return array( 'doc' => $doc, 'tree' => is_array( $tree ) ? array_values( $tree ) : array() );
	}

	/** Guarda como las herramientas del constructor: en una página publicada, en el autoguardado (sin publicar). */
	private static function save( $doc, array $tree ) {
		$class = '\Elementor\Core\Utils\Document\Document_Mutator';
		if ( ! class_exists( $class ) || ! is_callable( array( $class, 'instance' ) ) ) {
			return new WP_Error( self::ERR . 'needs_elements', 'Esta versión del constructor no puede guardar la sección sin publicarla. No cambié nada.', array( 'status' => 409, 'digitalisimo_setting' => true ) );
		}
		$saved = call_user_func( array( $class, 'instance' ) )->save_as_draft( $doc, array_values( $tree ), true );
		if ( is_wp_error( $saved ) || ! is_object( $saved ) ) {
			return new WP_Error( self::ERR . 'save_failed', 'El constructor no pudo guardar la página' . ( is_wp_error( $saved ) ? ' (' . $saved->get_error_message() . ')' : '' ) . '. No pude confirmar si cambió algo: revísala antes de repetir.', array( 'status' => 500 ) );
		}
		return $saved;
	}

	/**
	 * Los enlaces para verla y editarla. La vista previa es la de WordPress con su nonce: sin él, WordPress y el
	 * constructor enseñan la versión publicada (el enlace sin nonce que dan las herramientas del constructor no muestra
	 * lo pendiente de una página publicada; comprobado en Playground). El nonce es de la sesión del navegador de la
	 * persona, así que sólo se da cuando la hay (el chat); por el MCP con contraseña de aplicación no serviría, y ahí la
	 * vista previa es `create-preview-link`.
	 */
	private static function links( $saved, $post_id, $live ) {
		$out     = array();
		$session = ! function_exists( 'wp_get_session_token' ) || '' !== (string) wp_get_session_token();
		if ( is_object( $saved ) && method_exists( $saved, 'get_edit_url' ) ) {
			$out['edit_url'] = (string) $saved->get_edit_url();
		}
		if ( $session && is_object( $saved ) && method_exists( $saved, 'get_wp_preview_url' ) ) {
			$out['preview_url']  = (string) $saved->get_wp_preview_url();
			$out['vista_previa'] = 'Dale a la persona el enlace de preview_url para que lo vea' . ( $live ? ' antes de publicar' : '' ) . ': abre con su sesión de WordPress.';
		} else {
			$out['vista_previa'] = 'Para que la persona lo vea' . ( $live ? ' antes de publicar' : '' ) . ', crea un enlace con create-preview-link (post_id ' . (int) $post_id . ').';
		}
		return $out;
	}

	/** Dónde va: `replace` (una sección de esta herramienta), `after` (tras la sección con ese texto) o el principio o el final. */
	private static function place( array $tree, array $input ) {
		$replace = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $input['replace'] ?? '' ) );
		if ( '' !== $replace ) {
			$at = self::index_of( $tree, $replace );
			if ( null === $at || ! self::is_ours( $tree[ $at ] ) ) {
				return self::error( 'not_ours', 'Esa no es una sección que haya puesto esta herramienta en la página (action options con post_id las lista).', 404 );
			}
			return array( 'index' => $at, 'words' => '', 'replace' => $replace, 'previous' => $tree[ $at ] );
		}
		$after = self::clean( $input['after'] ?? '' );
		if ( '' !== $after ) {
			$key  = self::norm( $after );
			$hits = array();
			foreach ( $tree as $i => $el ) {
				if ( is_array( $el ) && '' !== $key && false !== strpos( self::norm( implode( ' ', self::texts( $el ) ) ), $key ) ) {
					$hits[] = $i;
				}
			}
			if ( 1 !== count( $hits ) ) {
				$have = array_values( array_filter( array_map( array( __CLASS__, 'first_text' ), array_slice( array_filter( $tree, 'is_array' ), 0, 12 ) ), 'strlen' ) );
				$list = $have ? ' Las secciones de la página empiezan con: ' . self::join( array_map( array( __CLASS__, 'quoted' ), $have ) ) . '.' : '';
				return self::error( $hits ? 'ambiguous' : 'no_place', ( $hits ? 'Hay ' . self::count_words( count( $hits ) ) . ' secciones con el texto «' . self::clip( $after ) . '».' : 'No encontré una sección con el texto «' . self::clip( $after ) . '».' ) . $list . ' Hace falta saber tras cuál va (o position start o end).', $hits ? 400 : 404 );
			}
			return array( 'index' => $hits[0] + 1, 'words' => 'después de ' . self::quoted( self::first_text( $tree[ $hits[0] ] ) ), 'replace' => '', 'previous' => null );
		}
		if ( 'start' === (string) ( $input['position'] ?? 'end' ) ) {
			return array( 'index' => 0, 'words' => $tree ? 'al principio' : '', 'replace' => '', 'previous' => null );
		}
		return array( 'index' => count( $tree ), 'words' => $tree ? 'al final' : '', 'replace' => '', 'previous' => null );
	}

	private static function index_of( array $tree, $id ) {
		foreach ( $tree as $i => $el ) {
			if ( is_array( $el ) && '' !== (string) $id && (string) ( $el['id'] ?? '' ) === (string) $id ) {
				return (int) $i;
			}
		}
		return null;
	}

	/** ¿Una sección que puso esta herramienta? (su clase y un listado dentro). */
	private static function is_ours( $el ) {
		if ( ! is_array( $el ) ) {
			return false;
		}
		$classes = (string) ( $el['settings']['css_classes'] ?? '' );
		return (bool) preg_match( '/(^|\s)' . preg_quote( self::CSS_CLASS, '/' ) . '(\s|$)/', $classes ) && (bool) self::listings( $el );
	}

	/** Los listados que hay dentro de un elemento. */
	private static function listings( array $el ) {
		$out = array();
		if ( self::WIDGET === (string) ( $el['widgetType'] ?? '' ) ) {
			$out[] = $el;
		}
		foreach ( (array) ( $el['elements'] ?? array() ) as $child ) {
			if ( is_array( $child ) ) {
				$out = array_merge( $out, self::listings( $child ) );
			}
		}
		return $out;
	}

	/** Lo que muestra una sección de esta herramienta, leído de sus listados (para options). */
	private static function describe( array $el ) {
		$count = 0;
		$type  = 'post';
		$term  = '';
		foreach ( self::listings( $el ) as $listing ) {
			$l      = self::listing_settings( $listing );
			$count += $l['count'];
			$type   = $l['type'];
			$found  = $l['term'] > 0 && function_exists( 'get_term_by' ) ? get_term_by( 'term_taxonomy_id', $l['term'] ) : null;
			$term   = is_object( $found ) ? (string) $found->name : $term;
		}
		$layout = preg_match( '/' . preg_quote( self::CSS_CLASS, '/' ) . '--([a-z]+)/', (string) ( $el['settings']['css_classes'] ?? '' ), $m ) ? $m[1] : '';
		return array_filter( array( 'section_id' => (string) ( $el['id'] ?? '' ), 'titulo' => self::first_text( $el ), 'type' => $type, 'term' => self::clip( $term, 60 ), 'count' => $count, 'layout' => $layout ), 'strlen' );
	}

	/** Los textos visibles de un elemento y de lo que lleva dentro (clásicos y atómicos), en orden. */
	private static function texts( array $el, $max = 40 ) {
		$out = array();
		foreach ( (array) ( $el['settings'] ?? array() ) as $key => $value ) {
			if ( ! in_array( (string) $key, self::TEXT_KEYS, true ) ) {
				continue;
			}
			$depth = 0;
			while ( is_array( $value ) && $depth++ < 4 ) {
				$value = $value['value'] ?? ( $value['content'] ?? null );
			}
			$text = is_string( $value ) ? trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' ) ) ) : '';
			if ( '' !== $text ) {
				$out[] = $text;
			}
		}
		foreach ( (array) ( $el['elements'] ?? array() ) as $child ) {
			if ( is_array( $child ) && count( $out ) < $max ) {
				$out = array_merge( $out, self::texts( $child, $max - count( $out ) ) );
			}
		}
		return array_slice( $out, 0, $max );
	}

	/** El primer texto de una sección (su título), para nombrarla. */
	public static function first_text( $el ) {
		$texts = is_array( $el ) ? self::texts( $el, 1 ) : array();
		return $texts ? self::clip( $texts[0], 60 ) : '';
	}

	/**
	 * La huella de una sección: su forma (qué elementos lleva dentro) y lo que decide qué muestra cada listado (tipo,
	 * categoría, cuántas, orden, exclusiones) y el título. No cambia si el editor sólo vuelve a guardar la página (aunque
	 * quite los ajustes que valen lo de fábrica); cambia si alguien le movió algo de eso.
	 */
	private static function hash( array $el ) {
		$shape = function ( array $node ) use ( &$shape ) {
			$s   = (array) ( $node['settings'] ?? array() );
			$own = array();
			if ( self::WIDGET === (string) ( $node['widgetType'] ?? '' ) ) {
				$l   = self::listing_settings( $node );
				$own = array( $l['skin'], $l['type'], $l['terms'], $l['count'], $l['offset'], $l['avoid'], $l['orderby'], $l['order'], $l['thumb'], $l['exclude'] );
			} elseif ( 'heading' === (string) ( $node['widgetType'] ?? '' ) ) {
				$own = array( is_string( $s['title'] ?? null ) ? $s['title'] : '' );
			}
			$kids = array();
			foreach ( (array) ( $node['elements'] ?? array() ) as $child ) {
				if ( is_array( $child ) ) {
					$kids[] = $shape( $child );
				}
			}
			return array( (string) ( $node['elType'] ?? '' ), (string) ( $node['widgetType'] ?? '' ), $own, $kids );
		};
		return md5( (string) wp_json_encode( $shape( $el ) ) );
	}

	private static function where( $post ) {
		$title = '«' . self::clip( trim( wp_strip_all_tags( (string) ( $post->post_title ?? '' ) ) ) ) . '»';
		if ( 'elementor_library' === ( $post->post_type ?? '' ) ) {
			$kind  = (string) get_post_meta( (int) $post->ID, '_elementor_template_type', true );
			$words = array( 'header' => 'la cabecera', 'footer' => 'el pie de página', 'popup' => 'la ventana emergente', 'archive' => 'la plantilla de archivo', 'single-post' => 'la plantilla de las entradas', 'section' => 'la sección guardada' );
			return ( $words[ $kind ] ?? 'la plantilla' ) . ' ' . $title;
		}
		$words = array( 'page' => 'la página', 'post' => 'la entrada', 'product' => 'la página del producto' );
		return ( $words[ $post->post_type ?? '' ] ?? 'la página' ) . ' ' . $title;
	}

	private static function sitewide( $post ) {
		if ( 'elementor_library' !== (string) ( $post->post_type ?? '' ) ) {
			return false;
		}
		$conditions = get_post_meta( (int) $post->ID, '_elementor_conditions', true );
		return in_array( (string) get_post_meta( (int) $post->ID, '_elementor_template_type', true ), self::SITEWIDE, true ) || ( is_array( $conditions ) && $conditions );
	}

	/** Quién tiene el documento abierto en el editor ahora (`_edit_lock`), si no es esta persona. */
	private static function locked_by( $post_id ) {
		list( $user, $live ) = self::edit_lock( $post_id );
		if ( ! $live || $user === (int) get_current_user_id() ) {
			return '';
		}
		$who = get_userdata( $user );
		return $who && '' !== (string) ( $who->display_name ?? '' ) ? (string) $who->display_name : 'Otra persona';
	}

	private static function self_editing( $post_id ) {
		list( $user, $live ) = self::edit_lock( $post_id );
		return $live && $user === (int) get_current_user_id();
	}

	private static function edit_lock( $post_id ) {
		$lock = explode( ':', (string) get_post_meta( (int) $post_id, '_edit_lock', true ) );
		$time = (int) ( $lock[0] ?? 0 );
		$user = (int) ( $lock[1] ?? 0 );
		$span = (int) apply_filters( 'wp_check_post_lock_window', 150 );
		return array( $user, $user > 0 && $time > time() - $span );
	}

	public static function quoted( $text ) {
		return '«' . self::clip( (string) $text, 80 ) . '»';
	}

	private static function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
	}
}
