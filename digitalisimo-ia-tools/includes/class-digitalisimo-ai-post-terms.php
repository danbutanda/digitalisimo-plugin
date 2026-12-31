<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-digitalisimo-ai-sealed-tool.php';

// Publicado en IA Tools 1.0.91.
/**
 * Autor, categorías y etiquetas de una entrada, página o producto, por nombre (pedido del dueño del 2026-12-03: en un
 * sitio de noticias pidió «autor Redacción Deportiva, categoría Deporte Local y etiqueta Liga Municipal» y el Asistente contestó
 * «con mis herramientas no puedo asignar autor, categoría ni etiqueta»: no había ninguna herramienta para eso).
 *
 * La Ability `digitalisimo-ia/post-terms`, para el Asistente y para el MCP del sitio:
 * - `search` (sólo lee): las entradas que coinciden con un título, con su autor y sus clasificaciones; quién puede ser
 *   autor con ese nombre; las clasificaciones que admite ese tipo de contenido.
 * - `update`: pone o cambia el autor (por nombre visible, usuario o correo; sólo entre quienes pueden escribir ese tipo
 *   de contenido) y agrega, quita o reemplaza términos de las taxonomías públicas del tipo (categorías y etiquetas de
 *   entradas, de productos de WooCommerce y las propias públicas), por nombre; los que no existen se crean si la persona
 *   puede. «categoría» y «etiqueta» se resuelven según el tipo (en un producto, las de productos).
 * - `undo`: deja el autor y los términos como estaban antes de un cambio de esta herramienta (`change_id`, o el último de
 *   la persona) y borra los términos que ese cambio creó si ya nada los usa. No deshace si alguien cambió después lo
 *   mismo (no lo pisa).
 * - `edit_term`, `merge_term` y `delete_term` (pedido del dueño del 2026-12-04, «el Asistente debe poder hacer todo»):
 *   administran la categoría o etiqueta en sí, con `manage_categories` (`edit_terms`/`delete_terms` de la taxonomía).
 *   Renombrar (y, si se pide, la dirección), la descripción y la categoría de arriba; juntar una en otra (sus entradas
 *   pasan a la otra, las de adentro suben un nivel, el enlace del menú lleva a la otra y la de origen se borra); borrar
 *   (como WordPress: las entradas que sólo tenían ésa quedan en la de base, «Sin categoría»). Deshacer una fusión o un
 *   borrado recrea el término con su nombre, dirección, descripción, categoría de arriba y datos propios (term meta),
 *   le devuelve sus entradas, regresa las de adentro y sus enlaces del menú (recreados en su lugar, con lo que colgaba
 *   de ellos). El término recreado tiene otro número: REMAP guarda el cambio para que deshacer en cadena lo encuentre.
 *
 * Todo se resuelve ANTES de escribir (plan()), también en el permiso de la Ability: un nombre que coincide con varios,
 * algo que no existe o un permiso que falta salen como error sin tarjeta y sin tocar nada; así el Asistente pregunta
 * cuál en lugar de proponer un cambio que fallaría. Permisos: `edit_post` de esa entrada, `edit_others_posts` del tipo
 * para poner a otra persona como autor, `assign_terms` de la taxonomía y `edit_terms` (en categorías y etiquetas,
 * `manage_categories`) para crear un término. La tarjeta del Asistente la arma card() en llano, sin números ni nombres
 * internos (Digitalisimo_AI_Assistant_Card), y va sellada: al confirmar, lo que dice se vuelve a comprobar (seal()) y el
 * cambio corre con el candado de lo que toca (locks()), como en Digitalisimo_AI_Sealed_Tool. El registro para deshacer (CHANGES, sin carga automática) guarda sólo
 * números: entrada, usuarios y términos de antes y de después.
 */
final class Digitalisimo_AI_Post_Terms {
	const NAME      = 'digitalisimo-ia/post-terms';
	const CHANGES   = 'digitalisimo_ai_post_terms_changes';
	/** Cambios guardados para deshacer (de todo el sitio; los de más de DAYS días se descartan antes). */
	const MAX       = 300;
	const DAYS      = 30;
	const MAX_NAMES = 20;
	const MAX_USERS = 500;
	/** Prefijo de sus errores: los 4xx salen antes de escribir (Digitalisimo_AI_Assistant_Tools::NOT_APPLIED_PREFIXES). */
	const ERR       = 'digitalisimo_ia_post_terms_';
	const STATUSES  = array( 'publish', 'future', 'draft', 'pending', 'private' );
	/** Cómo se dice cada taxonomía conocida: singular, plural (femeninas: «la categoría», «las etiquetas»). */
	const WORDS = array(
		'category'      => array( 'categoría', 'categorías' ),
		'post_tag'      => array( 'etiqueta', 'etiquetas' ),
		'product_cat'   => array( 'categoría', 'categorías' ),
		'product_tag'   => array( 'etiqueta', 'etiquetas' ),
		'product_brand' => array( 'marca', 'marcas' ),
	);
	/** Cómo se nombra el contenido en la frase. */
	const TYPES = array( 'post' => 'la entrada', 'page' => 'la página', 'product' => 'el producto' );
	/** Estados, como los ve el dueño. */
	const STATUS_WORDS = array( 'publish' => 'publicada', 'future' => 'programada', 'draft' => 'borrador', 'pending' => 'pendiente de revisión', 'private' => 'privada' );
	/** Las acciones sobre la categoría o etiqueta en sí. */
	const TERM_ACTIONS = array( 'edit_term', 'merge_term', 'delete_term', 'create_term' );
	/** Cómo se dice «sin categoría de arriba» en `parent`. */
	const NO_PARENT    = array( 'ninguna', 'ninguno', 'ninguna categoria', 'sin categoria de arriba', 'ninguna de arriba' );
	/**
	 * Lo que cada acción que cambia algo usa de la entrada: lo demás se rechaza diciendo lo que sí vale (el esquema no
	 * basta: no todos los clientes lo validan), para que nada pedido se quede sin hacer en silencio.
	 */
	const KEYS = array(
		'update'      => array( 'post', 'post_id', 'post_type', 'author', 'terms' ),
		'undo'        => array( 'change_id' ),
		'edit_term'   => array( 'post_type', 'taxonomy', 'term', 'term_id', 'new_name', 'new_slug', 'description', 'parent' ),
		'create_term' => array( 'post_type', 'taxonomy', 'term', 'new_slug', 'description', 'parent' ),
		'merge_term'  => array( 'post_type', 'taxonomy', 'term', 'term_id', 'into', 'into_id' ),
		'delete_term' => array( 'post_type', 'taxonomy', 'term', 'term_id' ),
	);
	/** Entradas que se mueven, como mucho, en una fusión o un borrado (todas en la misma llamada, unas 15 consultas cada una). */
	const MAX_OBJECTS  = 2000;
	/** Entradas por página, como mucho, al listar las de una categoría, etiqueta o autor (list_posts()). */
	const LIST_MAX     = 50;
	/** Las que salen sin pedir `limit`: con la lista compacta caben enteras en un resultado (conversación real del 2026-12-08). */
	const LIST_DEFAULT = 20;
	/** Como mucho, si además se pide la imagen o el extracto (más pesados). */
	const LIST_RICH    = 20;
	/** Lo que se puede pedir de más en cada entrada de la lista (`include`). */
	const LIST_EXTRAS  = array( 'imagen', 'extracto' );
	/** Bytes de las filas de una lista (en el JSON que recibe el modelo): con lo demás, por debajo del tope del resultado. */
	const LIST_BYTES   = 10800;
	/** Número viejo => número nuevo de los términos recreados al deshacer (sin carga automática). */
	const REMAP        = 'digitalisimo_ai_post_terms_remap';

	/** @var bool El filtro de la clase de cada llamada ya está puesto. */
	private static $hooked = false;

	public static function register() {
		if ( ! self::$hooked && function_exists( 'add_filter' ) ) {
			self::$hooked = true;
			add_filter( 'digitalisimo_ai_assistant_tool_kind', array( __CLASS__, 'kind' ), 10, 3 );
		}
		if ( ! function_exists( 'wp_register_ability' ) || ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::NAME ) ) ) {
			return;
		}
		wp_register_ability( self::NAME, Digitalisimo_AI_Confirm::wrap( self::NAME, self::definition() ) );
	}

	public static function definition() {
		$names = array( 'type' => 'array', 'maxItems' => self::MAX_NAMES, 'items' => array( 'type' => 'string', 'maxLength' => 200 ) );
		return array(
			'label'               => 'Autor, categorías y etiquetas',
			'description'         => 'Autor, categorías y etiquetas por nombre. De una entrada, página o producto (post: su título; o post_id): action update pone el autor (author: nombre, usuario o correo) y en terms agrega, quita o deja sólo esas categorías o etiquetas (taxonomy «categoría» o «etiqueta», mode add, remove o replace; las que faltan se crean). De la categoría o etiqueta en sí (term: su nombre; taxonomy; o term_id): edit_term cambia su nombre (new_name), su dirección sólo si la piden (new_slug), su descripción (description) o la categoría de arriba (parent; vacío = ninguna); merge_term la junta en otra (into): sus entradas pasan allá y ella se borra; delete_term la borra y sus entradas sin otra quedan en «Sin categoría»; create_term crea una sin ponerla en nada (term, taxonomy; new_slug, description y parent, igual). search sólo busca: la entrada con su autor y clasificaciones; con term o term_id, la categoría o etiqueta y sus últimas entradas, compactas (id, título, fecha y enlace corto: se completa con direccion_del_sitio; estado sólo si no está publicada), 20 por página (limit hasta 50; más con page o lo que diga siguiente); imagen y extracto sólo si los pides en include (hasta 20). undo deshace un cambio (change_id, o el último); una fusión o un borrado vuelven con sus entradas. La persona confirma cada cambio. Si un nombre coincide con varios, no cambia nada y dice cuáles: pregunta cuál y vuelve a llamar con el usuario exacto, el post_id o el term_id de search.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'    => array( 'type' => 'string', 'enum' => array( 'search', 'update', 'undo', 'edit_term', 'merge_term', 'delete_term', 'create_term' ) ),
					'post'      => array( 'type' => 'string', 'maxLength' => 300, 'description' => 'Título de la entrada, página o producto (completo o una parte).' ),
					'post_id'   => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Número de la entrada, si ya lo sabes por search.' ),
					'post_type' => array( 'type' => 'string', 'maxLength' => 40, 'description' => 'Tipo de contenido (post, page, product…), si lo sabes.' ),
					'author'    => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Nombre visible, usuario o correo del nuevo autor.' ),
					'terms'     => array(
						'type'     => 'array',
						'maxItems' => 10,
						'items'    => array(
							'type'                 => 'object',
							'required'             => array( 'taxonomy', 'names' ),
							'properties'           => array(
								'taxonomy' => array( 'type' => 'string', 'maxLength' => 60 ),
								'mode'     => array( 'type' => 'string', 'enum' => array( 'add', 'remove', 'replace' ) ),
								'names'    => $names,
							),
							'additionalProperties' => false,
						),
					),
					'change_id' => array( 'type' => 'string', 'maxLength' => 32, 'description' => 'El cambio a deshacer.' ),
					'taxonomy'    => array( 'type' => 'string', 'maxLength' => 60, 'description' => '«categoría», «etiqueta» u otra clasificación.' ),
					'term'        => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Nombre de la categoría o etiqueta.' ),
					'term_id'     => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Su número, si ya lo sabes por search.' ),
					'new_name'    => array( 'type' => 'string', 'maxLength' => 200 ),
					'new_slug'    => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'La dirección nueva, sólo si la persona la pidió.' ),
					'description' => array( 'type' => 'string', 'maxLength' => 2000 ),
					'parent'      => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'La categoría de arriba; vacío para que no tenga.' ),
					'into'        => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'La categoría o etiqueta con la que se junta.' ),
					'into_id'     => array( 'type' => 'integer', 'minimum' => 1 ),
					'limit'       => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => self::LIST_MAX, 'description' => 'search con term: cuántas entradas (20 si no se dice).' ),
					'offset'      => array( 'type' => 'integer', 'minimum' => 0 ),
					'include'     => array( 'type' => 'array', 'maxItems' => 2, 'items' => array( 'type' => 'string', 'enum' => self::LIST_EXTRAS ), 'description' => 'search con term: imagen (su dirección y su id en la biblioteca, imagen_id) o extracto de cada entrada, sólo si los necesitas.' ),
					'seal'        => array( 'type' => 'string', 'maxLength' => 64 ),
					'page'        => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'search con term: la página de entradas (1, 2…).' ),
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

	/**
	 * Buscar: quien edita entradas. Cambiar o deshacer: el plan completo, con sus permisos; un nombre ambiguo, algo que
	 * no existe o nada que cambiar también salen aquí, antes de cualquier tarjeta o escritura.
	 */
	public static function permission( $input = null ) {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			return false;
		}
		$input  = is_array( $input ) ? $input : array();
		$action = (string) ( $input['action'] ?? '' );
		if ( 'search' === $action ) {
			return true;
		}
		$plan = self::plan_of( $action, $input );
		return is_wp_error( $plan ) ? $plan : true;
	}

	/** El plan de cualquier acción que cambia algo. */
	private static function plan_of( $action, array $input ) {
		if ( in_array( $action, self::TERM_ACTIONS, true ) ) {
			return self::term_plan( $input );
		}
		return 'undo' === $action ? self::undo_plan( $input ) : self::plan( $input );
	}

	/** Lo que la tarjeta dice y el plan guarda sólo por su número: con otro nombre o en otro estado ya no es lo mismo. */
	private static function seal( array $plan ) {
		unset( $plan['tax'], $plan['type'] );
		if ( 'edit_term' === ( $plan['action'] ?? '' ) ) {
			unset( $plan['objects'] ); // Cambiar su nombre no depende de cuántas entradas tiene.
		}
		$is = array();
		foreach ( array( 'term', 'into', 'default' ) as $key ) {
			if ( isset( $plan[ $key ] ) && is_object( $plan[ $key ] ) ) {
				$is[ $key ] = array_diff_key( self::snapshot( $plan[ $key ] ), array( 'meta' => 1 ) );
			}
		}
		if ( isset( $plan['post'] ) && is_object( $plan['post'] ) ) {
			$is['post'] = array( (string) $plan['post']->post_title, (string) $plan['post']->post_status, (int) $plan['post']->post_author );
		}
		return Digitalisimo_AI_Sealed_Tool::fingerprint_of( self::NAME, array( $plan, $is ) );
	}

	/** Lo que toca un plan: la entrada y las clasificaciones, y los menús si lleva o llevaba enlaces. @return string[] */
	private static function locks( array $plan ) {
		$out = array();
		if ( isset( $plan['post'] ) && is_object( $plan['post'] ) ) {
			$out[] = 'post|' . (int) $plan['post']->ID;
		}
		foreach ( array_merge( array_keys( (array) ( $plan['taxes'] ?? array() ) ), isset( $plan['tax'] ) && is_object( $plan['tax'] ) ? array( $plan['tax']->name ) : array() ) as $tax ) {
			$out[] = 'tax|' . $tax;
		}
		if ( ! empty( $plan['menus'] ) || ! empty( $plan['entry']['menus'] ) ) {
			$out[] = 'menus|todos';
		}
		return array_values( array_unique( $out ) );
	}

	/** Con el candado puesto, lo siguiente se lee de la base. */
	private static function refresh( array $plan ) {
		Digitalisimo_AI_Change_Tool::reread( self::CHANGES );
		Digitalisimo_AI_Change_Tool::reread( self::REMAP );
		if ( ! function_exists( 'wp_cache_delete' ) || ! function_exists( 'wp_cache_set' ) ) {
			return;
		}
		if ( isset( $plan['post'] ) && is_object( $plan['post'] ) ) {
			wp_cache_delete( (int) $plan['post']->ID, 'posts' );
			foreach ( array_keys( (array) ( $plan['taxes'] ?? array() ) ) as $tax ) {
				wp_cache_delete( (int) $plan['post']->ID, $tax . '_relationships' );
			}
		}
		foreach ( array( 'term', 'into', 'default' ) as $key ) {
			if ( isset( $plan[ $key ] ) && is_object( $plan[ $key ] ) ) {
				wp_cache_delete( (int) $plan[ $key ]->term_id, 'terms' );
				wp_cache_delete( (int) $plan[ $key ]->term_id, 'term_meta' );
			}
		}
		wp_cache_set( 'last_changed', microtime(), 'posts' );
		wp_cache_set( 'last_changed', microtime(), 'terms' );
	}

	public static function execute( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
		$action = (string) ( $input['action'] ?? '' );
		$seal   = is_string( $input['seal'] ?? null ) ? $input['seal'] : '';
		if ( 'search' === $action ) {
			return self::open( self::search( $input ) );
		}
		if ( ! isset( self::KEYS[ $action ] ) ) {
			return self::error( 'action', 'Esa acción no existe: usa search, update, edit_term, create_term, merge_term, delete_term o undo.' );
		}
		$plan = self::plan_of( $action, $input );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		if ( isset( $plan['nothing'] ) ) {
			return self::unchanged( $plan );
		}
		$print = self::seal( $plan );
		if ( '' !== $seal && ! hash_equals( $print, $seal ) ) {
			return self::error( 'changed', Digitalisimo_AI_Sealed_Tool::CHANGED, 412 );
		}
		$held = array();
		try {
			foreach ( self::locks( $plan ) as $name ) {
				$key = Digitalisimo_AI_Change_Tool::take_lock( 'obj_' . substr( md5( $name ), 0, 16 ), Digitalisimo_AI_Sealed_Tool::HOLD, 2 );
				if ( false === $key ) {
					return self::error( 'busy', Digitalisimo_AI_Sealed_Tool::BUSY, 423 );
				}
				$held[] = $key;
			}
			self::refresh( $plan );
			$plan = self::plan_of( $action, $input );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			if ( isset( $plan['nothing'] ) ) {
				return self::unchanged( $plan );
			}
			if ( ! hash_equals( $print, self::seal( $plan ) ) ) {
				return self::error( 'changed', Digitalisimo_AI_Sealed_Tool::CHANGED, 412 );
			}
			if ( 'undo' === $action ) {
				return self::open( isset( $plan['op'] ) ? self::apply_term_undo( $plan ) : self::apply_undo( $plan ) );
			}
			return self::open( 'update' === $action ? self::apply( $plan ) : self::apply_term( $plan ) );
		} finally {
			array_map( array( 'Digitalisimo_AI_Change_Tool', 'free_lock' ), $held );
		}
	}

	/** Lo que sale hacia el modelo o el MCP, sin claves a la vista (una descripción puede llevar una). */
	private static function open( $result ) {
		return is_array( $result ) ? Digitalisimo_AI_Content_Secrets::filter( $result, '', false ) : $result;
	}

	/**
	 * Lo que llegó y esta acción no usa (KEYS). Lo vacío no pide nada y se ignora.
	 *
	 * @return WP_Error|null
	 */
	private static function check_input( $action, array $input ) {
		$valid = self::KEYS[ $action ] ?? null;
		if ( null === $valid ) {
			return null;
		}
		foreach ( $input as $key => $value ) {
			if ( 'action' === $key || 'confirm_code' === $key || 'seal' === $key || in_array( $key, $valid, true ) || null === $value || '' === $value || false === $value || array() === $value ) {
				continue;
			}
			$why = 'create_term' === $action && in_array( $key, array( 'post', 'post_id', 'terms' ), true ) ? ' create_term sólo la crea, sin ponerla en nada; para ponérsela a una entrada usa update (si falta, la crea).' : '';
			return self::error( 'unknown_key', '«' . self::clip( (string) $key ) . '» no vale con ' . $action . ': valen ' . self::join( $valid ) . '.' . $why . ' No cambié nada.' );
		}
		return null;
	}

	/**
	 * «Ya está así» no es una falla (conversación real: pedir la categoría que la entrada ya tenía salía como error): el
	 * plan lo marca con `nothing` y la herramienta responde bien, con `sin_cambios`, sin tocar nada.
	 */
	private static function nothing( $message ) {
		return array( 'nothing' => (string) $message );
	}

	/** La respuesta de un cambio que ya estaba hecho. */
	private static function unchanged( array $plan ) {
		return array( 'ok' => true, 'sin_cambios' => true, 'mensaje' => $plan['nothing'] . ' No se cambió nada.' );
	}

	/**
	 * En el Asistente, lo que ya está así corre como lectura (filtro `digitalisimo_ai_assistant_tool_kind`): ni tarjeta
	 * ni «cambio», sólo la respuesta «sin cambios».
	 */
	public static function kind( $kind, $name = '', $input = null ) {
		if ( self::NAME !== $name || ! is_array( $input ) || ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			return $kind;
		}
		$action = (string) ( $input['action'] ?? '' );
		if ( 'update' === $action ) {
			$plan = self::plan( $input );
		} elseif ( 'edit_term' === $action || 'create_term' === $action ) {
			$plan = self::term_plan( $input );
		} else {
			return $kind;
		}
		return is_array( $plan ) && isset( $plan['nothing'] ) ? 'read' : $kind;
	}

	/* ------------------------------------------------------------------ */
	/* Buscar.                                                              */
	/* ------------------------------------------------------------------ */

	private static function search( array $input ) {
		$out   = array();
		$types = self::types( (string) ( $input['post_type'] ?? '' ) );
		if ( is_wp_error( $types ) ) {
			return $types;
		}
		$title = self::clean( $input['post'] ?? '' );
		$posts = array();
		if ( ! empty( $input['post_id'] ) ) {
			$post  = self::find_post( $input );
			$posts = is_wp_error( $post ) ? array() : array( $post );
		} elseif ( '' !== $title ) {
			$found = self::posts_like( $title, $types );
			$posts = $found['exact'] ? $found['exact'] : $found['like'];
		}
		$out['entradas'] = array();
		foreach ( array_slice( $posts, 0, 10 ) as $post ) {
			$row = array(
				'post_id' => (int) $post->ID,
				'titulo'  => self::title( $post ),
				'tipo'    => self::type_word( $post->post_type ),
				'estado'  => self::STATUS_WORDS[ $post->post_status ] ?? (string) $post->post_status,
				'autor'   => self::user_name( (int) $post->post_author ),
			);
			$row['clasificaciones'] = array();
			foreach ( self::taxonomies( $post->post_type ) as $tax ) {
				$row['clasificaciones'][ self::tax_word( $tax ) ] = self::term_names( self::current( $post->ID, $tax->name ) );
			}
			$out['entradas'][] = $row;
		}
		if ( '' !== $title && ! $out['entradas'] ) {
			$out['nota'] = 'No hay ninguna entrada, página o producto con ese título que tu usuario pueda editar.';
		}
		$author = self::clean( $input['author'] ?? '' );
		if ( '' !== $author ) {
			$type            = $posts ? $posts[0]->post_type : ( 1 === count( $types ) ? $types[0] : 'post' );
			$match           = self::author_matches( $author, $type );
			$out['autores']  = array_map(
				function ( $user ) {
					return array( 'nombre' => class_exists( 'Digitalisimo_AI_Users' ) ? Digitalisimo_AI_Users::hide_emails( $user->display_name, $user ) : (string) $user->display_name, 'usuario' => self::handle( $user ) );
				},
				array_slice( $match, 0, 10 )
			);
		}
		$type                    = $posts ? $posts[0]->post_type : ( 1 === count( $types ) ? $types[0] : 'post' );
		$out['se_puede_ordenar'] = array_values(
			array_map(
				function ( $tax ) {
					return array( 'taxonomy' => (string) $tax->name, 'nombre' => self::tax_word( $tax ) );
				},
				self::taxonomies( $type )
			)
		);
		$name = self::clean( $input['term'] ?? '' );
		if ( '' !== $name || ! empty( $input['term_id'] ) ) {
			$out['terminos'] = self::terms_like( $input, $name );
			if ( array_filter( array_column( $out['terminos'], 'parecido' ) ) ) {
				$out['nota_terminos'] = 'No hay ninguna que se llame exactamente «' . self::clip( $name ) . '»: éstas se parecen. Usa su nombre tal cual o su term_id; si ninguna es la que busca la persona, díselo en vez de sacar el dato de otro lado sin avisar.';
			}
			// Sin entrada pedida: las entradas de esa categoría o etiqueta (conversación real: no había forma de verlas).
			if ( '' === $title && empty( $input['post_id'] ) ) {
				$out += self::term_entries( $input, $name );
			}
		}
		$last = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$out['ultimo_cambio'] = isset( $last['op'] ) ? array( 'change_id' => $last['id'], 'clasificacion' => (string) ( $last['snap']['name'] ?? '' ) ) : array( 'change_id' => $last['id'], 'entrada' => self::title( get_post( (int) $last['post'] ) ) );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* El plan de un cambio (sin escribir nada).                            */
	/* ------------------------------------------------------------------ */

	/**
	 * @return array|WP_Error `post`, `type`, `author` (null o from, to, name), `taxes` (por taxonomía: tax, before,
	 *                        after, create, had, missing, default) o el error que impide hacerlo.
	 */
	public static function plan( array $input ) {
		$bad = self::check_input( 'update', $input );
		if ( $bad ) {
			return $bad;
		}
		$post = self::find_post( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$type   = get_post_type_object( $post->post_type );
		$plan   = array( 'post' => $post, 'type' => $type, 'author' => null, 'taxes' => array() );
		$author = self::clean( $input['author'] ?? '' );
		if ( '' !== $author ) {
			$user = self::find_author( $author, $post->post_type );
			if ( is_wp_error( $user ) ) {
				return $user;
			}
			if ( (int) $user->ID !== (int) $post->post_author ) {
				if ( (int) $user->ID !== (int) get_current_user_id() && ! current_user_can( self::cap( $type, 'edit_others_posts' ) ) ) {
					return self::error( 'author_forbidden', 'Tu usuario no puede poner a otra persona como autor (eso lo puede hacer quien edita o administra el sitio).', 403 );
				}
				$plan['author'] = array( 'from' => (int) $post->post_author, 'to' => (int) $user->ID, 'name' => (string) $user->display_name );
			}
		}
		foreach ( array_slice( (array) ( $input['terms'] ?? array() ), 0, 10 ) as $op ) {
			if ( ! is_array( $op ) ) {
				continue;
			}
			$tax = self::taxonomy( (string) ( $op['taxonomy'] ?? '' ), $post->post_type );
			if ( is_wp_error( $tax ) ) {
				return $tax;
			}
			if ( ! current_user_can( self::cap( $tax, 'assign_terms' ) ) ) {
				return self::error( 'terms_forbidden', 'Tu usuario no puede cambiar ' . self::tax_word( $tax, true ) . ' de ' . self::post_phrase( $post ) . '.', 403 );
			}
			$key = $tax->name;
			if ( ! isset( $plan['taxes'][ $key ] ) ) {
				$now                   = self::current( $post->ID, $key );
				$plan['taxes'][ $key ] = array( 'tax' => $tax, 'before' => $now, 'after' => $now, 'create' => array(), 'had' => array(), 'missing' => array(), 'asked' => array(), 'default' => '' );
			}
			$t     = &$plan['taxes'][ $key ];
			$mode  = in_array( $op['mode'] ?? 'add', array( 'add', 'remove', 'replace' ), true ) ? (string) ( $op['mode'] ?? 'add' ) : 'add';
			$names = array();
			foreach ( array_slice( (array) ( $op['names'] ?? array() ), 0, self::MAX_NAMES ) as $name ) {
				$name = self::clean( $name );
				if ( '' !== $name ) {
					$names[ self::norm( $name ) ] = $name;
				}
			}
			if ( 'replace' === $mode ) {
				$t['after'] = array();
			}
			foreach ( $names as $key_name => $name ) {
				if ( 'remove' === $mode ) {
					$hit = null;
					foreach ( $t['after'] as $id ) {
						$term = get_term( $id, $key );
						if ( $term && ( self::norm( $term->name ) === $key_name || (string) $term->slug === self::slug( $name ) ) ) {
							$hit = (int) $id;
						}
					}
					if ( null === $hit ) {
						$t['missing'][] = $name;
					} else {
						$t['after'] = array_values( array_diff( $t['after'], array( $hit ) ) );
					}
					continue;
				}
				$term = self::find_term( $name, $tax, true );
				if ( is_wp_error( $term ) ) {
					return $term;
				}
				if ( null === $term ) {
					if ( ! current_user_can( self::cap( $tax, 'edit_terms' ) ) ) {
						return self::error( 'create_forbidden', self::ucfirst( self::tax_word( $tax, false, true ) ) . ' ' . $name . ' no existe y tu usuario no puede crear ' . self::tax_word( $tax, true, false ) . ' nuevas.', 403 );
					}
					if ( ! in_array( $key_name, array_map( array( __CLASS__, 'norm' ), $t['create'] ), true ) ) {
						$t['create'][] = $name;
					}
					continue;
				}
				$t['asked'][] = (int) $term->term_id;
				if ( in_array( (int) $term->term_id, $t['after'], true ) ) {
					if ( in_array( (int) $term->term_id, $t['before'], true ) && 'add' === $mode ) {
						$t['had'][] = (string) $term->name;
					}
					continue;
				}
				$t['after'][] = (int) $term->term_id;
			}
			unset( $t );
		}
		// Como el editor de WordPress: una entrada con categoría deja «Sin categoría»; sin ninguna, vuelve a ella.
		if ( isset( $plan['taxes']['category'] ) ) {
			$t       = &$plan['taxes']['category'];
			$default = (int) get_option( 'default_category' );
			$others  = array_diff( $t['after'], array( $default ) );
			if ( $default > 0 && in_array( $default, $t['after'], true ) && ( $others || $t['create'] ) && ! in_array( $default, $t['asked'], true ) ) {
				$t['after']   = array_values( $others );
				$term         = get_term( $default, 'category' );
				$t['default'] = $term ? (string) $term->name : '';
			} elseif ( $default > 0 && ! $t['after'] && ! $t['create'] && get_term( $default, 'category' ) ) {
				$t['after'] = array( $default );
			}
			unset( $t );
		}
		$changes = null !== $plan['author'];
		foreach ( $plan['taxes'] as $t ) {
			$changes = $changes || $t['create'] || self::differs( $t['before'], $t['after'] );
		}
		if ( ! $changes ) {
			if ( '' === $author && ! $plan['taxes'] ) {
				return self::error( 'nothing', 'Falta qué cambiar: el autor o las categorías y etiquetas.' );
			}
			return self::nothing( self::ucfirst( self::post_phrase( $post ) ) . ' ya está así: no hay nada que cambiar.' );
		}
		return $plan;
	}

	private static function apply( array $plan ) {
		$post    = $plan['post'];
		$created = array();
		// Primero se crean los términos que faltan: si algo falla aquí, se borran y la entrada queda igual.
		foreach ( $plan['taxes'] as $key => $t ) {
			foreach ( $t['create'] as $name ) {
				$made = wp_insert_term( wp_slash( $name ), $key );
				if ( is_wp_error( $made ) && 'term_exists' === $made->get_error_code() && is_numeric( $made->get_error_data() ) ) {
					$id = (int) $made->get_error_data();
				} elseif ( is_wp_error( $made ) || empty( $made['term_id'] ) ) {
					self::drop_terms( $created );
					return self::error( 'create_failed', 'No pude crear ' . self::tax_word( $t['tax'] ) . ' ' . $name . '. No cambié nada.', 500 );
				} else {
					$id        = (int) $made['term_id'];
					$created[] = array( 'taxonomy' => $key, 'term_id' => $id );
				}
				$plan['taxes'][ $key ]['after'][] = $id;
			}
		}
		if ( $plan['author'] ) {
			$done = wp_update_post( array( 'ID' => (int) $post->ID, 'post_author' => (int) $plan['author']['to'] ), true );
			if ( is_wp_error( $done ) || ! $done ) {
				self::drop_terms( $created );
				return self::error( 'author_failed', 'No pude cambiar el autor. No cambié nada.', 500 );
			}
		}
		$entry = array( 'id' => self::new_id(), 'time' => time(), 'user' => (int) get_current_user_id(), 'post' => (int) $post->ID, 'author' => $plan['author'] ? array( (int) $plan['author']['from'], (int) $plan['author']['to'] ) : null, 'terms' => array(), 'created' => $created, 'undone' => 0 );
		foreach ( $plan['taxes'] as $key => $t ) {
			$after = array_values( array_unique( array_map( 'intval', $t['after'] ) ) );
			if ( ! self::differs( $t['before'], $after ) ) {
				continue;
			}
			$set = wp_set_object_terms( (int) $post->ID, $after, $key, false );
			if ( is_wp_error( $set ) ) {
				// Lo hecho hasta aquí queda en el registro para poder deshacerlo.
				self::add( $entry );
				return self::error( 'terms_failed', 'No pude terminar: ' . self::tax_word( $t['tax'], true ) . ' no se guardaron. Lo demás sí: se puede deshacer.', 500 );
			}
			$entry['terms'][ $key ] = array( 'before' => array_map( 'intval', $t['before'] ), 'after' => $after );
		}
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( (int) $post->ID );
		}
		self::add( $entry );
		$out = array( 'ok' => true, 'change_id' => $entry['id'], 'entrada' => self::title( $post ), 'autor' => self::user_name( (int) get_post( (int) $post->ID )->post_author ), 'clasificaciones' => array() );
		foreach ( self::taxonomies( $post->post_type ) as $tax ) {
			if ( isset( $plan['taxes'][ $tax->name ] ) ) {
				$out['clasificaciones'][ self::tax_word( $tax ) ] = self::term_names( self::current( $post->ID, $tax->name ) );
			}
		}
		if ( $created ) {
			$out['creadas'] = self::term_names( array_column( $created, 'term_id' ) );
		}
		$out['nota'] = 'Se puede deshacer con action undo y este change_id.';
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer.                                                            */
	/* ------------------------------------------------------------------ */

	public static function undo_plan( array $input ) {
		$id    = trim( (string) ( $input['change_id'] ?? '' ) );
		$entry = '' !== $id ? self::get( $id ) : self::last_change( (int) get_current_user_id() );
		if ( ! $entry ) {
			return self::error( 'no_change', '' !== $id ? 'No encontré ese cambio para deshacerlo (se guardan los de los últimos ' . self::DAYS . ' días).' : 'No encontré ningún cambio tuyo de autor, categorías o etiquetas para deshacer.' );
		}
		if ( ! empty( $entry['undone'] ) ) {
			return self::error( 'already_undone', 'Ese cambio ya se deshizo.' );
		}
		$bad = self::check_input( 'undo', $input );
		if ( $bad ) {
			return $bad;
		}
		if ( isset( $entry['op'] ) ) {
			return self::term_undo_plan( $entry );
		}
		$post = get_post( (int) $entry['post'] );
		if ( ! $post || ! current_user_can( 'edit_post', (int) $post->ID ) ) {
			return self::error( 'undo_forbidden', 'Tu usuario no puede editar esa entrada, o ya no existe.', 403 );
		}
		$type    = get_post_type_object( $post->post_type );
		$changed = array();
		$half    = ! empty( $entry['half'] ); // Uno que se quedó a medias: lo que ya regresó no es un cambio de alguien.
		if ( is_array( $entry['author'] ) ) {
			if ( (int) $post->post_author !== (int) $entry['author'][1] && ! ( $half && (int) $post->post_author === (int) $entry['author'][0] ) ) {
				$changed[] = 'el autor';
			} elseif ( (int) $entry['author'][0] !== (int) get_current_user_id() && ! current_user_can( self::cap( $type, 'edit_others_posts' ) ) ) {
				return self::error( 'author_forbidden', 'Tu usuario no puede poner a otra persona como autor (eso lo puede hacer quien edita o administra el sitio).', 403 );
			}
		}
		$taxes = array();
		foreach ( (array) $entry['terms'] as $key => $pair ) {
			$tax = get_taxonomy( $key );
			if ( ! $tax ) {
				continue;
			}
			if ( ! current_user_can( self::cap( $tax, 'assign_terms' ) ) ) {
				return self::error( 'terms_forbidden', 'Tu usuario no puede cambiar ' . self::tax_word( $tax, true ) . ' de ' . self::post_phrase( $post ) . '.', 403 );
			}
			// Un término que se borró y se recreó al deshacer tiene otro número (live()).
			$after  = array_map( array( __CLASS__, 'live' ), (array) $pair['after'] );
			$before = array_map( array( __CLASS__, 'live' ), (array) $pair['before'] );
			$now = self::current( $post->ID, $key );
			if ( self::differs( $now, $after ) && ! ( $half && ! self::differs( $now, $before ) ) ) {
				$changed[] = self::tax_word( $tax, true );
			}
			foreach ( $before as $id ) {
				if ( ! is_object( get_term( $id, $key ) ) ) {
					return self::error( 'term_gone', 'Una de ' . self::tax_word( $tax, true ) . ' que tenía ' . self::post_phrase( $post ) . ' ya no existe: no lo deshago para no dejarla sin ella.', 412 );
				}
			}
			$taxes[ $key ] = array( 'tax' => $tax, 'before' => $before );
		}
		if ( $changed ) {
			return self::error( 'changed_since', 'Después de ese cambio alguien cambió ' . self::join( array_unique( $changed ) ) . ' de ' . self::post_phrase( $post ) . ': no lo deshago para no borrar ese cambio.', 412 );
		}
		// Los términos que creó ese cambio se borran si, al deshacerlo, ya nada los usa ni tienen hijos.
		$drop = array();
		foreach ( (array) $entry['created'] as $made ) {
			$tax  = get_taxonomy( (string) $made['taxonomy'] );
			$term = $tax ? get_term( self::live( (int) $made['term_id'] ), $tax->name ) : null;
			if ( ! $term || ! current_user_can( self::cap( $tax, 'delete_terms' ) ) ) {
				continue;
			}
			$objects  = get_objects_in_term( (int) $term->term_id, $tax->name );
			// Si no se puede saber quién lo usa, se queda.
			$users    = is_array( $objects ) ? array_diff( array_map( 'intval', $objects ), array( (int) $post->ID ) ) : array( -1 );
			$children = get_terms( array( 'taxonomy' => $tax->name, 'parent' => (int) $term->term_id, 'hide_empty' => false, 'fields' => 'ids' ) );
			if ( ! $users && ! ( is_array( $children ) && $children ) && ! in_array( (int) $term->term_id, $taxes[ $tax->name ]['before'] ?? array(), true ) && ! self::term_in_use_elsewhere( $term ) ) {
				$drop[] = array( 'taxonomy' => $tax->name, 'term_id' => (int) $term->term_id, 'name' => (string) $term->name, 'tax' => $tax );
			}
		}
		return array( 'entry' => $entry, 'post' => $post, 'type' => $type, 'taxes' => $taxes, 'drop' => $drop );
	}

	private static function apply_undo( array $plan ) {
		$post  = $plan['post'];
		$entry = $plan['entry'];
		$stop  = function ( $what ) use ( $entry ) {
			self::set_entry( (string) $entry['id'], array( 'half' => 1 ) );
			return self::error( 'undo_partial', 'No pude regresar ' . $what . '. Lo de antes sigue guardado: puedes pedir otra vez que lo deshaga.', 500 );
		};
		if ( is_array( $entry['author'] ) ) {
			$done = wp_update_post( array( 'ID' => (int) $post->ID, 'post_author' => (int) $entry['author'][0] ), true );
			if ( is_wp_error( $done ) || ! $done ) {
				return $stop( 'el autor' );
			}
		}
		foreach ( $plan['taxes'] as $key => $t ) {
			$set = wp_set_object_terms( (int) $post->ID, $t['before'], $key, false );
			if ( is_wp_error( $set ) || self::differs( self::current( $post->ID, $key ), $t['before'] ) ) {
				return $stop( self::tax_word( $t['tax'], true ) );
			}
		}
		self::drop_terms( $plan['drop'] );
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( (int) $post->ID );
		}
		self::mark_undone( (string) $entry['id'] );
		return array( 'ok' => true, 'entrada' => self::title( $post ), 'autor' => self::user_name( (int) get_post( (int) $post->ID )->post_author ), 'borradas' => array_values( array_column( $plan['drop'], 'name' ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta del Asistente, en llano.                                  */
	/* ------------------------------------------------------------------ */

	/** @return array|null `text`, `undo` y su sello (null si no se puede armar: la tarjeta genérica). */
	public static function card( array $input ) {
		$card = self::words_of( $input );
		if ( ! is_array( $card ) ) {
			return $card;
		}
		$plan = self::plan_of( (string) ( $input['action'] ?? '' ), $input );
		if ( is_array( $plan ) && ! isset( $plan['nothing'] ) ) {
			$card['server_input'] = array( 'seal' => self::seal( $plan ) );
		}
		if ( ! isset( $plan['nothing'] ) ) {
			$card = Digitalisimo_AI_Sealed_Tool::code_card( $card, $input, self::NAME );
		}
		$card['text'] = Digitalisimo_AI_Content_Secrets::text( $card['text'] ?? '' );
		return $card;
	}

	private static function words_of( array $input ) {
		$action = (string) ( $input['action'] ?? '' );
		if ( 'undo' === $action ) {
			return self::undo_card( $input );
		}
		if ( in_array( $action, self::TERM_ACTIONS, true ) ) {
			$plan = self::term_plan( $input );
			return is_wp_error( $plan ) ? null : ( isset( $plan['nothing'] ) ? array( 'text' => $plan['nothing'], 'undo' => false ) : self::term_card( $plan ) );
		}
		if ( 'update' !== $action ) {
			return null;
		}
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		if ( isset( $plan['nothing'] ) ) {
			return array( 'text' => $plan['nothing'], 'undo' => false );
		}
		$put    = array();
		$remove = array();
		$new    = array();
		if ( $plan['author'] ) {
			$put[] = 'a ' . self::person( (int) $plan['author']['to'], $plan['author']['name'] ) . ' como autor';
		}
		foreach ( $plan['taxes'] as $t ) {
			$added   = array_merge( self::term_names( array_diff( $t['after'], $t['before'] ) ), $t['create'] );
			$dropped = self::term_names( array_diff( $t['before'], $t['after'] ) );
			if ( '' !== $t['default'] ) {
				$dropped = array_values( array_diff( $dropped, array( $t['default'] ) ) );
			}
			if ( $added ) {
				$put[] = self::named( $t['tax'], $added );
			}
			if ( $dropped ) {
				$remove[] = self::named( $t['tax'], $dropped );
			}
			if ( $t['create'] ) {
				$new[] = self::named( $t['tax'], $t['create'] );
			}
		}
		$where = self::post_phrase( $plan['post'] );
		$parts = array();
		if ( $put ) {
			$parts[] = 'poner ' . self::join( $put ) . ' en ' . $where;
		}
		if ( $remove ) {
			$parts[] = ( $put ? 'quitarle ' : 'quitarle a ' . $where . ' ' ) . self::join( $remove );
		}
		$text = 'Voy a ' . self::join( $parts ) . '.';
		if ( $new ) {
			$total = 0;
			foreach ( $plan['taxes'] as $t ) {
				$total += count( $t['create'] );
			}
			$many = $total > 1;
			$text .= ' ' . self::ucfirst( self::join( $new ) ) . ( $many ? ' no existen todavía: las voy a crear.' : ' no existe todavía: la voy a crear.' );
		}
		foreach ( $plan['taxes'] as $t ) {
			if ( '' !== $t['default'] ) {
				$text .= ' Ya no estará en «' . self::clip( $t['default'] ) . '».';
			}
		}
		if ( 'publish' === $plan['post']->post_status ) {
			$text .= ' Ya está a la vista en tu sitio: el cambio se verá enseguida.';
		}
		return array( 'text' => $text, 'undo' => true );
	}

	private static function undo_card( array $input ) {
		$plan = self::undo_plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		if ( isset( $plan['op'] ) ) {
			return self::term_undo_card( $plan );
		}
		$back = array();
		if ( is_array( $plan['entry']['author'] ) ) {
			$back[] = self::person( (int) $plan['entry']['author'][0], self::user_name( (int) $plan['entry']['author'][0] ) ) . ' como autor';
		}
		foreach ( $plan['taxes'] as $t ) {
			$names  = self::term_names( $t['before'] );
			$back[] = $names ? self::named( $t['tax'], $names ) : 'sin ' . self::tax_word( $t['tax'], true, false );
		}
		$text = 'Voy a dejar ' . self::post_phrase( $plan['post'] ) . ' como estaba antes de mi cambio' . ( $back ? ', con ' . self::join( $back ) : '' ) . '.';
		if ( $plan['drop'] ) {
			$names = array();
			foreach ( $plan['drop'] as $d ) {
				$names[] = self::named( $d['tax'], array( $d['name'] ) );
			}
			$text .= ' ' . self::ucfirst( self::join( $names ) ) . ( count( $names ) > 1 ? ', que creé en ese cambio, se borran porque ya nada las usa.' : ', que creé en ese cambio, se borra porque ya nada la usa.' );
		}
		return array( 'text' => $text, 'undo' => false );
	}

	/** «la categoría Deporte Local», «las etiquetas A y B» o, en una clasificación propia, «A y B como temas». */
	private static function named( $tax, array $names ) {
		$names = array_map( array( __CLASS__, 'clip' ), array_values( $names ) );
		$many  = count( $names ) > 1;
		if ( isset( self::WORDS[ $tax->name ] ) ) {
			return ( $many ? 'las ' . self::WORDS[ $tax->name ][1] : 'la ' . self::WORDS[ $tax->name ][0] ) . ' ' . self::join( $names );
		}
		return self::join( $names ) . ' como ' . self::tax_word( $tax, $many, false );
	}

	/* ------------------------------------------------------------------ */
	/* Buscar la entrada, el autor, la taxonomía y los términos.            */
	/* ------------------------------------------------------------------ */

	/** Los tipos de contenido donde se busca: el pedido o los públicos (sin adjuntos). */
	private static function types( $wanted ) {
		$wanted = sanitize_key( (string) $wanted );
		$all    = function_exists( 'get_post_types' ) ? array_values( (array) get_post_types( array( 'public' => true ), 'names' ) ) : array( 'post', 'page' );
		$all    = array_values( array_diff( array_map( 'strval', $all ), array( 'attachment', 'elementor_library', 'e-landing-page' ) ) );
		if ( '' === $wanted ) {
			return $all ? $all : array( 'post', 'page' );
		}
		$alias  = array( 'entrada' => 'post', 'entradas' => 'post', 'pagina' => 'page', 'paginas' => 'page', 'producto' => 'product', 'productos' => 'product' );
		$wanted = $alias[ $wanted ] ?? $wanted;
		return get_post_type_object( $wanted ) && in_array( $wanted, $all, true ) ? array( $wanted ) : self::error( 'type', 'Ese tipo de contenido no existe en tu sitio.' );
	}

	public static function find_post( array $input ) {
		$types = self::types( (string) ( $input['post_type'] ?? '' ) );
		if ( is_wp_error( $types ) ) {
			return $types;
		}
		$id = (int) ( $input['post_id'] ?? 0 );
		if ( $id > 0 ) {
			$post = get_post( $id );
			if ( ! $post || ! in_array( (string) $post->post_type, $types, true ) || ! in_array( (string) $post->post_status, self::STATUSES, true ) || ! current_user_can( 'edit_post', $id ) ) {
				return self::error( 'not_found', 'No encontré esa entrada en tu sitio, o tu usuario no puede editarla.' );
			}
			return $post;
		}
		$title = self::clean( $input['post'] ?? '' );
		if ( '' === $title ) {
			return self::error( 'missing_post', 'Falta el título de la entrada, página o producto.' );
		}
		$found = self::posts_like( $title, $types );
		$list  = $found['exact'] ? $found['exact'] : $found['like'];
		if ( 1 === count( $list ) ) {
			return $list[0];
		}
		if ( ! $list ) {
			return self::error( 'not_found', 'No encontré ninguna entrada, página o producto que se llame «' . self::clip( $title ) . '» y que tu usuario pueda editar.' );
		}
		$names = array();
		foreach ( array_slice( $list, 0, 6 ) as $post ) {
			$names[] = '«' . self::clip( self::title( $post ) ) . '» (' . self::type_word( $post->post_type ) . ', ' . ( self::STATUS_WORDS[ $post->post_status ] ?? $post->post_status ) . ( ! empty( $post->post_date ) ? ', del ' . self::date( $post->post_date ) : '' ) . ')';
		}
		return self::error( 'ambiguous_post', 'Hay ' . count( $list ) . ' contenidos que coinciden con «' . self::clip( $title ) . '»: ' . self::join( $names ) . '. Hace falta saber cuál es.' );
	}

	/** @return array{exact:WP_Post[],like:WP_Post[]} Lo que esta persona puede editar, por título igual o parecido. */
	private static function posts_like( $title, array $types ) {
		$key  = self::norm( $title );
		$base = array( 'post_type' => $types, 'post_status' => self::STATUSES, 'posts_per_page' => 50, 'no_found_rows' => true, 'orderby' => 'date', 'order' => 'DESC' );
		$keep = function ( $posts, $exact ) use ( $key ) {
			$out = array();
			foreach ( (array) $posts as $post ) {
				if ( ! is_object( $post ) || ! current_user_can( 'edit_post', (int) $post->ID ) ) {
					continue;
				}
				$have = self::norm( self::title( $post ) );
				if ( $exact ? $have === $key : ( '' !== $have && false !== strpos( $have, $key ) ) ) {
					$out[ (int) $post->ID ] = $post;
				}
			}
			return array_values( $out );
		};
		$exact = $keep( get_posts( $base + array( 'title' => $title ) ), true );
		if ( $exact ) {
			return array( 'exact' => $exact, 'like' => array() );
		}
		return array( 'exact' => array(), 'like' => $keep( get_posts( $base + array( 's' => $title, 'search_columns' => array( 'post_title' ) ) ), false ) );
	}

	/** Quienes pueden ser autores de ese tipo y coinciden con el nombre (exactos primero; si no hay, parecidos). */
	/**
	 * ¿Alguien empezó a usar el término fuera de las entradas? En un menú, con descripción o con datos propios (imagen,
	 * SEO, plantillas): entonces deshacer no lo borra.
	 */
	private static function term_in_use_elsewhere( $term ) {
		if ( isset( $term->description ) && '' !== trim( (string) $term->description ) ) {
			return true;
		}
		if ( function_exists( 'get_term_meta' ) ) {
			$meta = get_term_meta( (int) $term->term_id );
			if ( is_array( $meta ) && $meta ) {
				return true;
			}
		}
		if ( ! function_exists( 'get_posts' ) ) {
			return false;
		}
		$menu = get_posts( array( 'post_type' => 'nav_menu_item', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'no_found_rows' => true, 'meta_query' => array( 'relation' => 'AND', array( 'key' => '_menu_item_type', 'value' => 'taxonomy' ), array( 'key' => '_menu_item_object_id', 'value' => (string) $term->term_id ) ) ) );
		foreach ( (array) $menu as $id ) {
			if ( 'nav_menu_item' === get_post_type( $id ) ) {
				return true;
			}
		}
		return false;
	}

	private static function author_matches( $name, $post_type ) {
		$type  = get_post_type_object( $post_type );
		// Sin permiso para poner a otra persona como autor, la única opción es quien pregunta: así no se listan usuarios
		// ajenos. Buscar por correo pide list_users, como la API de usuarios de WordPress.
		$others = current_user_can( self::cap( $type, 'edit_others_posts' ) );
		$emails = current_user_can( 'list_users' );
		$args   = array( 'capability' => array( self::cap( $type, 'edit_posts' ) ), 'number' => self::MAX_USERS, 'orderby' => 'display_name', 'fields' => array( 'ID', 'display_name', 'user_login', 'user_email', 'user_nicename' ) );
		if ( ! $others ) {
			$args['include'] = array( (int) get_current_user_id() );
		}
		// «cuenta 12»: como se nombra ante el modelo a quien tiene un correo por usuario (Digitalisimo_AI_Users::handle()).
		$number = class_exists( 'Digitalisimo_AI_Users' ) ? Digitalisimo_AI_Users::by_number( $name ) : 0;
		if ( $number && ( $others || (int) get_current_user_id() === $number ) ) {
			$named = array_values( array_filter( (array) get_users( array_merge( $args, array( 'include' => array( $number ) ) ) ), function ( $user ) use ( $number ) { return is_object( $user ) && (int) $user->ID === $number; } ) );
		}
		$named = $named ?? array();
		if ( class_exists( 'Digitalisimo_AI_Users' ) && Digitalisimo_AI_Users::only_number( $name ) ) {
			return $named; // Con @, sólo la de ese número: nunca alguien que se llame así.
		}
		$key   = self::norm( $name );
		$tight = str_replace( ' ', '', $key );
		$pick  = function ( $users ) use ( $key, $tight, $emails, $named ) {
			$exact = array_column( $named, null, 'ID' ); // Si otra persona se llama justo «cuenta 12», son dos: se pregunta.
			$like  = array();
			foreach ( (array) $users as $user ) {
				if ( ! is_object( $user ) ) {
					continue;
				}
				$fields = array_map( array( __CLASS__, 'norm' ), array( $user->display_name ?? '', $user->user_login ?? '', $emails ? ( $user->user_email ?? '' ) : '', $user->user_nicename ?? '' ) );
				foreach ( $fields as $field ) {
					if ( '' !== $field && ( $field === $key || str_replace( ' ', '', $field ) === $tight ) ) {
						$exact[ (int) $user->ID ] = $user;
					}
				}
				foreach ( array_slice( $fields, 0, 2 ) as $field ) {
					if ( '' !== $field && strlen( $key ) >= 3 && false !== strpos( str_replace( ' ', '', $field ), $tight ) ) {
						$like[ (int) $user->ID ] = $user;
					}
				}
			}
			return array_values( $exact ? $exact : $like );
		};
		$found = $pick( get_users( $args + array( 'search' => '*' . $name . '*', 'search_columns' => $emails ? array( 'user_login', 'user_email', 'user_nicename', 'display_name' ) : array( 'user_login', 'user_nicename', 'display_name' ) ) ) );
		return $found ? $found : $pick( get_users( $args ) );
	}

	/** A quién se pone de autor, para la tarjeta: con su usuario y su correo, porque el nombre puede repetirse. */
	private static function person( $id, $name ) {
		$user = class_exists( 'Digitalisimo_AI_Users' ) && $id > 0 ? get_userdata( $id ) : null;
		return $user ? Digitalisimo_AI_Users::person( $user ) : self::clip( $name );
	}

	private static function handle( $user ) {
		return class_exists( 'Digitalisimo_AI_Users' ) ? Digitalisimo_AI_Users::handle( $user ) : (string) $user->user_nicename;
	}

	private static function find_author( $name, $post_type ) {
		$users = self::author_matches( $name, $post_type );
		if ( 1 === count( $users ) ) {
			return $users[0];
		}
		if ( ! $users && ! current_user_can( self::cap( get_post_type_object( $post_type ), 'edit_others_posts' ) ) ) {
			return self::error( 'author_forbidden', 'Tu usuario no puede poner a otra persona como autor (eso lo puede hacer quien edita o administra el sitio).', 403 );
		}
		$only = ! $users && class_exists( 'Digitalisimo_AI_Users' ) ? Digitalisimo_AI_Users::only_number( $name ) : 0;
		if ( $only ) {
			$there = is_multisite() ? is_user_member_of_blog( $only ) : (bool) get_userdata( $only );
			return self::error( 'author_not_found', $there ? 'La cuenta ' . $only . ' no puede ser autor de esto en tu sitio: su usuario no puede escribir ahí.' : Digitalisimo_AI_Users::no_number( $only ) );
		}
		if ( ! $users ) {
			return self::error( 'author_not_found', 'No encontré a nadie que se llame «' . self::clip( $name ) . '» y pueda ser autor en tu sitio (tiene que tener un usuario que pueda escribir).' );
		}
		$names = array();
		foreach ( array_slice( $users, 0, 6 ) as $user ) {
			$names[] = class_exists( 'Digitalisimo_AI_Users' ) ? self::clip( Digitalisimo_AI_Users::hide_emails( $user->display_name, $user ) ) . ' (su usuario es ' . self::handle( $user ) . ')' : self::clip( (string) $user->display_name ) . ' (su usuario es ' . self::clip( (string) $user->user_nicename ) . ')';
		}
		return self::error( 'ambiguous_author', 'Hay ' . count( $users ) . ' personas que coinciden con «' . self::clip( $name ) . '»: ' . self::join( $names ) . '. Hace falta saber cuál es.' . ( class_exists( 'Digitalisimo_AI_Users' ) ? Digitalisimo_AI_Users::number_hint( $name ) : '' ) );
	}

	/** Las taxonomías públicas (con pantalla) de un tipo de contenido. */
	private static function taxonomies( $post_type ) {
		$out = array();
		foreach ( (array) get_object_taxonomies( $post_type, 'objects' ) as $tax ) {
			// Las que el escritorio deja administrar (`show_ui`), sean públicas o no (una clasificación interna del negocio
			// también se pone, se crea y se renombra desde su pantalla). Las internas sin pantalla (formato de entrada,
			// menús, partes del tema) siguen fuera.
			if ( is_object( $tax ) && ! empty( $tax->show_ui ) ) {
				$out[ (string) $tax->name ] = $tax;
			}
		}
		return $out;
	}

	/** La taxonomía que nombró la persona: su nombre interno, su nombre visible o «categoría»/«etiqueta» de ese tipo. */
	private static function taxonomy( $wanted, $post_type ) {
		$all = self::taxonomies( $post_type );
		$key = self::norm( $wanted );
		if ( isset( $all[ $wanted ] ) ) {
			return $all[ $wanted ];
		}
		foreach ( $all as $tax ) {
			$labels = isset( $tax->labels ) ? (array) $tax->labels : array();
			$words  = array_merge( self::WORDS[ $tax->name ] ?? array(), array( (string) ( $labels['name'] ?? '' ), (string) ( $labels['singular_name'] ?? '' ) ) );
			if ( in_array( $key, array_map( array( __CLASS__, 'norm' ), $words ), true ) && '' !== $key ) {
				return $tax;
			}
		}
		$kind = preg_match( '/^categor/', $key ) ? true : ( preg_match( '/^(etiqueta|tag)/', $key ) ? false : null );
		if ( null !== $kind ) {
			$prefer = $kind ? array( 'category', 'product_cat' ) : array( 'post_tag', 'product_tag' );
			foreach ( $prefer as $name ) {
				if ( isset( $all[ $name ] ) ) {
					return $all[ $name ];
				}
			}
			foreach ( $all as $tax ) {
				if ( (bool) $tax->hierarchical === $kind ) {
					return $tax;
				}
			}
		}
		$have = array_map(
			function ( $tax ) {
				return self::tax_word( $tax, true );
			},
			array_values( $all )
		);
		return self::error( 'taxonomy', 'Ese contenido no tiene «' . self::clip( $wanted ) . '».' . ( $have ? ' Tiene ' . self::join( $have ) . '.' : '' ) );
	}

	/**
	 * El término con ese nombre (o esa dirección), null si no existe, o el error si hay varios con ese nombre.
	 *
	 * @param bool $loose Si no hay uno con ese nombre, vale el único que coincide sin contar espacios, guiones ni signos
	 *                    (para buscar uno que ya existe; al comprobar que un nombre nuevo está libre, no).
	 */
	private static function find_term( $name, $tax, $loose = false ) {
		$key   = self::norm( $name );
		$slug  = self::slug( $name );
		$found = array();
		$lists = array( get_terms( array( 'taxonomy' => $tax->name, 'hide_empty' => false, 'search' => $name, 'number' => 100 ) ) );
		if ( '' !== $slug ) {
			// Con la dirección vacía (un nombre sin letras latinas) WordPress no filtraría: traería cualquiera.
			$lists[] = get_terms( array( 'taxonomy' => $tax->name, 'hide_empty' => false, 'slug' => $slug, 'number' => 10 ) );
		}
		foreach ( $lists as $terms ) {
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				if ( is_object( $term ) && ( self::norm( $term->name ) === $key || (string) $term->slug === $slug ) ) {
					$found[ (int) $term->term_id ] = $term;
				}
			}
		}
		if ( count( $found ) > 1 ) {
			$names = array();
			foreach ( array_slice( array_values( $found ), 0, 6 ) as $term ) {
				$parent  = ! empty( $term->parent ) ? get_term( (int) $term->parent, $tax->name ) : null;
				$names[] = self::clip( (string) $term->name ) . ( $parent ? ' (dentro de ' . self::clip( (string) $parent->name ) . ')' : '' );
			}
			return self::error( 'ambiguous_term', 'Hay ' . count( $found ) . ' ' . self::tax_word( $tax, true, false ) . ' que se llaman «' . self::clip( $name ) . '»: ' . self::join( $names ) . '. Hace falta saber cuál es.' );
		}
		if ( $found || ! $loose ) {
			return $found ? array_values( $found )[0] : null;
		}
		// Escrito sin espacio, con guion o pegado («futbolamericano» por «Fútbol Americano»): es el mismo si sólo uno
		// coincide sin contar espacios, guiones ni signos. La búsqueda de WordPress no lo encuentra así.
		$same = array();
		foreach ( self::similar_terms( $name, $tax ) as $hit ) {
			if ( 100 === $hit[0] ) {
				$same[] = $hit[1];
			}
		}
		if ( count( $same ) > 1 ) {
			return self::error( 'ambiguous_term', 'Hay ' . count( $same ) . ' ' . self::tax_word( $tax, true, false ) . ' que se parecen a «' . self::clip( $name ) . '»: ' . self::join( array_map( function ( $term ) { return '«' . self::clip( (string) $term->name ) . '»'; }, array_slice( $same, 0, 6 ) ) ) . '. Hace falta saber cuál es.' );
		}
		return $same ? $same[0] : null;
	}

	/** Términos que se revisan cuando la búsqueda de WordPress no encuentra el nombre (los más usados primero). */
	const TERM_SCAN = 2000;

	/**
	 * Los términos de una clasificación que se parecen a un nombre, del más al menos parecido: 100 si son el mismo sin
	 * contar espacios, guiones, signos, acentos ni mayúsculas (squash()); 80 si uno contiene al otro; menos si sólo
	 * cambian una o dos letras. Para cuando el nombre no existe tal cual: se devuelven los parecidos en vez de fallar.
	 *
	 * @return array[] Pares (parecido, término).
	 */
	private static function similar_terms( $name, $tax, $limit = 8 ) {
		$key = self::squash( $name );
		if ( strlen( $key ) < 3 ) {
			return array();
		}
		// La lista se lee una vez por petición y por clasificación (el plan de un cambio corre en el permiso, en la tarjeta
		// y al ejecutar): vale mientras nadie cambie los términos (`last_changed` del núcleo; sin él, se lee cada vez).
		static $lists = array();
		$stamp = function_exists( 'wp_cache_get_last_changed' ) ? (string) $tax->name . '|' . (string) wp_cache_get_last_changed( 'terms' ) : '';
		if ( '' !== $stamp && isset( $lists[ $stamp ] ) ) {
			$terms = $lists[ $stamp ];
		} else {
			$terms = get_terms( array( 'taxonomy' => $tax->name, 'hide_empty' => false, 'number' => self::TERM_SCAN, 'orderby' => 'count', 'order' => 'DESC' ) );
			if ( '' !== $stamp ) {
				$lists = array( $stamp => $terms ) + array_slice( $lists, 0, 7, true );
			}
		}
		$out   = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( ! is_object( $term ) ) {
				continue;
			}
			$best = 0;
			foreach ( array( self::squash( $term->name ), self::squash( str_replace( '-', ' ', (string) $term->slug ) ) ) as $other ) {
				if ( '' === $other ) {
					continue;
				}
				if ( $other === $key ) {
					$score = 100;
				} elseif ( strlen( $other ) >= 3 && ( false !== strpos( $other, $key ) || false !== strpos( $key, $other ) ) ) {
					$score = 80;
				} elseif ( strlen( $other ) <= 200 && strlen( $key ) <= 200 && levenshtein( $other, $key ) <= max( 1, (int) floor( min( strlen( $other ), strlen( $key ) ) / 5 ) ) ) {
					$score = 60;
				} else {
					$score = 0;
				}
				$best = max( $best, $score );
			}
			if ( $best > 0 ) {
				$out[] = array( $best, $term );
			}
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $b[0] <=> $a[0] ?: (int) ( $b[1]->count ?? 0 ) <=> (int) ( $a[1]->count ?? 0 );
			}
		);
		return array_slice( $out, 0, max( 1, (int) $limit ) );
	}

	/** Los nombres parecidos a `$name` en esas clasificaciones, para decirlos cuando el nombre exacto no existe. */
	private static function similar_names( $name, array $taxes, $limit = 5 ) {
		$hits = array();
		foreach ( $taxes as $one ) {
			foreach ( self::similar_terms( $name, $one, $limit ) as $hit ) {
				$hits[] = $hit;
			}
		}
		usort(
			$hits,
			function ( $a, $b ) {
				return $b[0] <=> $a[0];
			}
		);
		$names = array();
		foreach ( array_slice( $hits, 0, $limit ) as $hit ) {
			$names[ (int) $hit[1]->term_id ] = '«' . self::clip( (string) $hit[1]->name ) . '»';
		}
		return array_values( $names );
	}

	/** Los IDs de los términos que tiene ahora. */
	private static function current( $post_id, $taxonomy ) {
		$ids = wp_get_object_terms( (int) $post_id, $taxonomy, array( 'fields' => 'ids' ) );
		return is_array( $ids ) ? array_values( array_map( 'intval', $ids ) ) : array();
	}

	/* ------------------------------------------------------------------ */
	/* La categoría o etiqueta en sí: cambiarla, juntarla y borrarla.       */
	/* ------------------------------------------------------------------ */

	/** El tipo de contenido de las clasificaciones que se administran (por defecto, las entradas del blog). */
	private static function term_type( array $input ) {
		$wanted = (string) ( $input['post_type'] ?? '' );
		if ( '' === trim( $wanted ) ) {
			return 'post';
		}
		$types = self::types( $wanted );
		return is_wp_error( $types ) ? $types : $types[0];
	}

	/** La taxonomía que nombró, null si no la dijo, o el error. */
	private static function term_taxonomy( array $input, $type ) {
		$wanted = self::clean( $input['taxonomy'] ?? '' );
		return '' === $wanted ? null : self::taxonomy( $wanted, $type );
	}

	/**
	 * El término por su número (el que da search) o por su nombre; sin taxonomía, lo busca en todas las del tipo.
	 *
	 * @return object|WP_Error
	 */
	private static function pick_term( $name, $id, $tax, $type ) {
		$all = $tax ? array( $tax->name => $tax ) : self::taxonomies( $type );
		if ( $id > 0 ) {
			$term = get_term( (int) $id );
			if ( is_object( $term ) && ! is_wp_error( $term ) && isset( $all[ $term->taxonomy ] ) ) {
				return $term;
			}
			return self::error( 'term_not_found', 'No encontré esa ' . ( $tax ? self::tax_word( $tax ) : 'categoría o etiqueta' ) . ' en tu sitio.' );
		}
		if ( '' === $name ) {
			return self::error( 'missing_term', 'Falta el nombre de la categoría o la etiqueta.' );
		}
		$found = array();
		foreach ( $all as $one ) {
			$term = self::find_term( $name, $one, true );
			if ( is_wp_error( $term ) ) {
				return $term;
			}
			if ( $term ) {
				$found[] = $term;
			}
		}
		if ( 1 === count( $found ) ) {
			return $found[0];
		}
		if ( ! $found ) {
			// Con los nombres parecidos, para no fallar a ciegas (conversación real: tres intentos con el mismo nombre mal
			// escrito, y luego otra fuente sin decirlo).
			$like = self::similar_names( $name, array_values( $all ) );
			return self::error( 'term_not_found', 'No encontré ' . ( $tax ? 'ninguna ' . self::tax_word( $tax ) : 'ninguna categoría ni etiqueta' ) . ' que se llame «' . self::clip( $name ) . '».' . ( $like ? ' Se ' . ( 1 === count( $like ) ? 'parece' : 'parecen' ) . ' ' . self::join( $like ) . ': usa ese nombre tal cual, o pregúntale a la persona cuál es.' : '' ) );
		}
		$names = array();
		foreach ( $found as $term ) {
			$names[] = self::term_phrase( get_taxonomy( $term->taxonomy ), $term->name );
		}
		return self::error( 'ambiguous_term', 'Coinciden ' . self::join( $names ) . '. Hace falta saber cuál es.' );
	}

	/**
	 * El plan de edit_term, merge_term o delete_term, sin escribir nada: `action`, `type`, `tax`, `term`, `objects`
	 * y, según la acción, `changes`, `into`, `with`, `children`, `menus`, `default`, `to_default`, `had_default`.
	 *
	 * @return array|WP_Error
	 */
	public static function term_plan( array $input ) {
		$action = (string) ( $input['action'] ?? '' );
		$type   = self::term_type( $input );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		$bad = self::check_input( $action, $input );
		if ( $bad ) {
			return $bad;
		}
		$tax = self::term_taxonomy( $input, $type );
		if ( is_wp_error( $tax ) ) {
			return $tax;
		}
		if ( 'create_term' === $action ) {
			return self::create_plan( $input, $type, $tax );
		}
		$term = self::pick_term( self::clean( $input['term'] ?? '' ), (int) ( $input['term_id'] ?? 0 ), $tax, $type );
		if ( is_wp_error( $term ) ) {
			return $term;
		}
		$tax  = get_taxonomy( $term->taxonomy );
		$term = get_term( (int) $term->term_id, $tax->name );
		if ( ! current_user_can( self::cap( $tax, 'edit_terms' ) ) || ( 'edit_term' !== $action && ( ! current_user_can( self::cap( $tax, 'delete_terms' ) ) || ! current_user_can( self::cap( $tax, 'assign_terms' ) ) ) ) ) {
			return self::error( 'term_forbidden', 'Tu usuario no puede cambiar ' . self::tax_word( $tax, true ) . ' del sitio (eso lo puede hacer quien las administra).', 403 );
		}
		$objects = get_objects_in_term( (int) $term->term_id, $tax->name );
		if ( is_wp_error( $objects ) || ! is_array( $objects ) ) {
			return self::error( 'objects', 'No pude ver qué contenidos tiene ' . self::term_phrase( $tax, $term->name ) . '. No cambié nada.' );
		}
		$plan = array( 'action' => $action, 'type' => $type, 'tax' => $tax, 'term' => $term, 'objects' => array_values( array_unique( array_map( 'intval', $objects ) ) ) );
		if ( 'edit_term' === $action ) {
			return self::edit_plan( $plan, $input );
		}
		// Una fusión o un borrado de ésta que se cortó a la mitad: repetirlo partiría el registro en dos; primero se deshace.
		foreach ( self::entries() as $row ) {
			if ( ! empty( $row['pending'] ) && empty( $row['undone'] ) && (string) ( $row['tax'] ?? '' ) === $tax->name && self::live( (int) ( $row['term'] ?? 0 ) ) === (int) $term->term_id ) {
				return self::error( 'pending', 'La vez pasada ' . ( 'merge' === $row['op'] ? 'juntar' : 'borrar' ) . ' ' . self::term_phrase( $tax, $term->name ) . ' se cortó a la mitad. Primero hay que deshacer ese cambio (action undo con change_id ' . $row['id'] . ') para dejarla como estaba; después se puede repetir.', 412 );
			}
		}
		if ( self::is_default( $term, $tax ) ) {
			return self::error( 'default_term', self::ucfirst( self::term_phrase( $tax, $term->name ) ) . ' es la de base de tu sitio: WordPress no deja borrarla ni juntarla con otra. Sí le puedo cambiar el nombre.' );
		}
		if ( count( $plan['objects'] ) > self::MAX_OBJECTS ) {
			return self::error( 'too_many', self::ucfirst( self::term_phrase( $tax, $term->name ) ) . ' tiene más de ' . self::MAX_OBJECTS . ' contenidos: es demasiado para hacerlo de una vez sin riesgo.' );
		}
		$plan['children'] = array();
		if ( ! empty( $tax->hierarchical ) ) {
			$kids             = get_terms( array( 'taxonomy' => $tax->name, 'parent' => (int) $term->term_id, 'hide_empty' => false, 'fields' => 'ids' ) );
			$plan['children'] = is_array( $kids ) ? array_values( array_map( 'intval', $kids ) ) : array();
		}
		$plan['menus'] = self::menu_links( $term );
		if ( 'merge_term' === $action ) {
			$into = self::pick_term( self::clean( $input['into'] ?? '' ), (int) ( $input['into_id'] ?? 0 ), $tax, $type );
			if ( is_wp_error( $into ) ) {
				return 'digitalisimo_ia_post_terms_missing_term' === $into->get_error_code() ? self::error( 'missing_into', 'Falta con qué ' . self::tax_word( $tax ) . ' la junto.' ) : $into;
			}
			if ( (int) $into->term_id === (int) $term->term_id ) {
				return self::error( 'same_term', 'Es la misma ' . self::tax_word( $tax ) . ': no hay nada que juntar.' );
			}
			$have         = get_objects_in_term( (int) $into->term_id, $tax->name );
			$plan['into'] = $into;
			$plan['with'] = array_values( array_intersect( $plan['objects'], is_array( $have ) ? array_map( 'intval', $have ) : array() ) );
			return $plan;
		}
		$default             = self::default_term( $tax );
		$plan['default']     = $default;
		$plan['to_default']  = array();
		$plan['had_default'] = array();
		if ( $default ) {
			$have                = get_objects_in_term( (int) $default->term_id, $tax->name );
			$plan['had_default'] = array_values( array_intersect( $plan['objects'], is_array( $have ) ? array_map( 'intval', $have ) : array() ) );
			foreach ( $plan['objects'] as $obj ) {
				if ( array( (int) $term->term_id ) === self::current( $obj, $tax->name ) ) {
					$plan['to_default'][] = $obj;
				}
			}
		}
		return $plan;
	}

	/**
	 * El plan de create_term: una categoría, etiqueta u otra clasificación nueva, sin ponerla en ningún contenido. La
	 * dirección sólo se fija si la piden (si no, la pone WordPress del nombre). Una que ya existe ahí no se crea otra vez.
	 *
	 * @return array|WP_Error
	 */
	private static function create_plan( array $input, $type, $tax ) {
		if ( ! $tax ) {
			$have = array_map(
				function ( $one ) {
					return '«' . self::tax_word( $one ) . '»';
				},
				array_values( self::taxonomies( $type ) )
			);
			return self::error( 'missing_taxonomy', 'Falta decir qué se crea (taxonomy)' . ( $have ? ': ' . self::join( $have, ' o ' ) : '' ) . '.' );
		}
		if ( ! current_user_can( self::cap( $tax, 'manage_terms' ) ) || ! current_user_can( self::cap( $tax, 'edit_terms' ) ) ) {
			return self::error( 'term_forbidden', 'Tu usuario no puede crear ' . self::tax_word( $tax, true, false ) . ' en el sitio (eso lo puede hacer quien las administra).', 403 );
		}
		$name = self::clean( $input['term'] ?? '' );
		if ( '' === $name ) {
			return self::error( 'missing_term', 'Falta el nombre de ' . self::tax_word( $tax, false, true ) . ' nueva (term).' );
		}
		$new = array( 'name' => $name, 'slug' => '', 'description' => '', 'parent' => 0 );
		if ( isset( $input['parent'] ) && is_scalar( $input['parent'] ) && '' !== self::clean( $input['parent'] ) && ! in_array( self::norm( self::clean( $input['parent'] ) ), self::NO_PARENT, true ) ) {
			if ( empty( $tax->hierarchical ) ) {
				return self::error( 'flat', 'Las ' . self::tax_word( $tax, true, false ) . ' no van dentro de otra: eso sólo se puede con las categorías.' );
			}
			$up = self::find_term( self::clean( $input['parent'] ), $tax, true );
			if ( is_wp_error( $up ) ) {
				return $up;
			}
			if ( ! $up ) {
				return self::error( 'parent_not_found', 'No encontré ' . self::tax_word( $tax, false, true ) . ' «' . self::clip( self::clean( $input['parent'] ) ) . '» para ponerla dentro.' );
			}
			$new['parent'] = (int) $up->term_id;
		}
		// Como WordPress: el mismo nombre no cabe dos veces en el mismo nivel (ni, en las que no anidan, en ninguno).
		$plan = array( 'action' => 'create_term', 'type' => $type, 'tax' => $tax, 'objects' => array(), 'twins' => array() );
		foreach ( self::homonyms( $name, $tax ) as $id ) {
			$same = get_term( (int) $id, $tax->name );
			if ( ! is_object( $same ) ) {
				continue;
			}
			if ( empty( $tax->hierarchical ) || (int) $same->parent === $new['parent'] ) {
				$up = (int) $same->parent ? get_term( (int) $same->parent, $tax->name ) : null;
				return self::nothing( self::ucfirst( self::term_phrase( $tax, $same->name ) ) . ' ya existe' . ( is_object( $up ) ? ' dentro de «' . self::clip( $up->name ) . '»' : '' ) . ': no hay nada que crear.' );
			}
			$plan['twins'][] = (int) $same->term_id;
		}
		$wanted = self::clean( $input['new_slug'] ?? '' );
		if ( '' !== $wanted ) {
			$slug = self::slug( $wanted );
			if ( '' === $slug ) {
				return self::error( 'slug', 'Esa dirección no sirve: tiene que llevar letras o números.' );
			}
			$taken = get_terms( array( 'taxonomy' => $tax->name, 'slug' => $slug, 'hide_empty' => false, 'number' => 1 ) );
			foreach ( is_array( $taken ) ? $taken : array() as $other ) {
				if ( is_object( $other ) ) {
					return self::error( 'slug_taken', 'Esa dirección ya la usa ' . self::term_phrase( $tax, $other->name ) . '.' );
				}
			}
			$new['slug'] = $slug;
		}
		if ( isset( $input['description'] ) && is_scalar( $input['description'] ) ) {
			$new['description'] = trim( sanitize_textarea_field( (string) $input['description'] ) );
		}
		$plan['new'] = $new;
		return $plan;
	}

	/** Lo que cambia edit_term: nombre, dirección, descripción y categoría de arriba (con sus comprobaciones). */
	private static function edit_plan( array $plan, array $input ) {
		$tax     = $plan['tax'];
		$term    = $plan['term'];
		$id      = (int) $term->term_id;
		$changes = array();
		$name    = self::clean( $input['new_name'] ?? '' );
		if ( '' !== $name && $name !== (string) $term->name ) {
			$other = self::find_term( $name, $tax );
			if ( is_wp_error( $other ) || ( $other && (int) $other->term_id !== $id ) ) {
				return self::error( 'name_taken', 'Ya hay otra ' . self::tax_word( $tax ) . ' que se llama «' . self::clip( $name ) . '». Si quieres juntarlas en una sola, te las puedo juntar.' );
			}
			$changes['name'] = array( (string) $term->name, $name );
		}
		$wanted = self::clean( $input['new_slug'] ?? '' );
		if ( '' !== $wanted ) {
			$slug = self::slug( $wanted );
			if ( '' === $slug ) {
				return self::error( 'slug', 'Esa dirección no sirve: tiene que llevar letras o números.' );
			}
			if ( $slug !== (string) $term->slug ) {
				$taken = get_terms( array( 'taxonomy' => $tax->name, 'slug' => $slug, 'hide_empty' => false, 'number' => 2 ) );
				foreach ( is_array( $taken ) ? $taken : array() as $other ) {
					if ( is_object( $other ) && (int) $other->term_id !== $id ) {
						return self::error( 'slug_taken', 'Esa dirección ya la usa ' . self::term_phrase( $tax, $other->name ) . '.' );
					}
				}
				$changes['slug'] = array( (string) $term->slug, $slug );
			}
		}
		if ( isset( $input['description'] ) && is_scalar( $input['description'] ) ) {
			$desc = trim( sanitize_textarea_field( (string) $input['description'] ) );
			if ( $desc !== (string) ( $term->description ?? '' ) ) {
				$changes['description'] = array( (string) ( $term->description ?? '' ), $desc );
			}
		}
		if ( isset( $input['parent'] ) && is_scalar( $input['parent'] ) ) {
			if ( empty( $tax->hierarchical ) ) {
				return self::error( 'flat', 'Las ' . self::tax_word( $tax, true, false ) . ' no van dentro de otra: eso sólo se puede con las categorías.' );
			}
			$want   = self::clean( $input['parent'] );
			$parent = 0;
			if ( '' !== $want && ! in_array( self::norm( $want ), self::NO_PARENT, true ) ) {
				$up = self::find_term( $want, $tax, true );
				if ( is_wp_error( $up ) ) {
					return $up;
				}
				if ( ! $up ) {
					return self::error( 'parent_not_found', 'No encontré ' . self::tax_word( $tax, false, true ) . ' «' . self::clip( $want ) . '» para ponerla dentro.' );
				}
				$parent = (int) $up->term_id;
				if ( $parent === $id ) {
					return self::error( 'parent_self', 'Una ' . self::tax_word( $tax ) . ' no puede ir dentro de sí misma.' );
				}
				$walk  = $parent;
				$guard = 0;
				while ( $walk > 0 && $guard++ < 100 ) {
					$step = get_term( $walk, $tax->name );
					if ( ! is_object( $step ) ) {
						break;
					}
					if ( (int) $step->parent === $id ) {
						return self::error( 'parent_loop', '«' . self::clip( $up->name ) . '» está dentro de «' . self::clip( $term->name ) . '»: no puedo poner a «' . self::clip( $term->name ) . '» dentro de ella.' );
					}
					$walk = (int) $step->parent;
				}
			}
			if ( $parent !== (int) $term->parent ) {
				$changes['parent'] = array( (int) $term->parent, $parent );
			}
		}
		if ( ! $changes ) {
			return self::nothing( self::ucfirst( self::term_phrase( $tax, $term->name ) ) . ' ya está así: no hay nada que cambiar.' );
		}
		$plan['changes'] = $changes;
		return $plan;
	}

	/** Crea el término del plan y anota cómo quedó: con eso, deshacer sabe si alguien lo cambió o lo usó después. */
	private static function apply_create( array $plan ) {
		$tax  = $plan['tax'];
		$new  = $plan['new'];
		$what = self::term_phrase( $tax, $new['name'] );
		$args = array( 'description' => (string) $new['description'], 'parent' => (int) $new['parent'] );
		if ( '' !== $new['slug'] ) {
			$args['slug'] = (string) $new['slug'];
		}
		$made = wp_insert_term( wp_slash( $new['name'] ), $tax->name, array_map( 'wp_slash', $args ) );
		$term = is_array( $made ) && ! empty( $made['term_id'] ) ? get_term( (int) $made['term_id'], $tax->name ) : null;
		if ( ! is_object( $term ) || is_wp_error( $term ) ) {
			return self::error( 'create_failed', 'No pude crear ' . $what . '. No cambié nada.', 500 );
		}
		$entry = array( 'id' => self::new_id(), 'time' => time(), 'user' => (int) get_current_user_id(), 'post' => 0, 'op' => 'create', 'tax' => $tax->name, 'type' => $plan['type'], 'term' => (int) $term->term_id, 'snap' => self::snapshot( $term ), 'undone' => 0 );
		self::add( $entry );
		return self::term_done( $entry, $tax ) + array( 'term_id' => (int) $term->term_id, 'nombre' => (string) $term->name, 'direccion' => (string) $term->slug );
	}

	private static function apply_term( array $plan ) {
		if ( 'create_term' === $plan['action'] ) {
			return self::apply_create( $plan );
		}
		$tax   = $plan['tax'];
		$term  = $plan['term'];
		$id    = (int) $term->term_id;
		$what  = self::term_phrase( $tax, $term->name );
		$entry = array( 'id' => self::new_id(), 'time' => time(), 'user' => (int) get_current_user_id(), 'post' => 0, 'op' => substr( $plan['action'], 0, -5 ), 'tax' => $tax->name, 'type' => $plan['type'], 'term' => $id, 'snap' => self::snapshot( $term ), 'undone' => 0 );
		if ( 'edit_term' === $plan['action'] ) {
			$args = array();
			foreach ( $plan['changes'] as $key => $pair ) {
				$args[ $key ] = $pair[1];
			}
			$done = wp_update_term( $id, $tax->name, array_map( 'wp_slash', $args ) );
			if ( is_wp_error( $done ) || ! $done ) {
				return self::error( 'edit_failed', 'No pude cambiar ' . $what . '. No cambié nada.', 500 );
			}
			// Lo que quedó guardado de verdad (WordPress filtra el nombre: «&» pasa a «&amp;»): con eso se compara al deshacer.
			$now = get_term( $id, $tax->name );
			foreach ( $plan['changes'] as $key => $pair ) {
				$plan['changes'][ $key ][1] = 'parent' === $key ? (int) $pair[1] : (string) ( is_object( $now ) ? $now->$key : $pair[1] );
			}
			$entry['changes'] = $plan['changes'];
			self::add( $entry );
			return self::term_done( $entry, $tax );
		}
		$entry['objects']  = $plan['objects'];
		$entry['children'] = $plan['children'];
		// Los que ya se llamaban igual antes (duplicados que se juntan): al deshacer no cuentan como «alguien creó otra».
		$entry['homonyms'] = array_values( array_diff( self::homonyms( $term->name, $tax ), array( $id ) ) );
		if ( 'merge_term' === $plan['action'] ) {
			$entry['into']  = (int) $plan['into']->term_id;
			$entry['with']  = $plan['with'];
			$entry['menus'] = $plan['menus'];
		} else {
			$entry['menus']       = self::menu_snapshot( $plan['menus'] );
			$entry['default']     = $plan['default'] ? (int) $plan['default']->term_id : 0;
			$entry['had_default'] = $plan['had_default'];
		}
		// Primero se guarda con qué deshacerlo (pendiente): si la petición se corta a la mitad, deshacer lo recupera todo.
		$entry['pending'] = 1;
		self::add( $entry );
		if ( ! self::get( $entry['id'] ) ) {
			return self::error( 'journal', 'No pude guardar con qué deshacer ' . $what . '. No cambié nada.', 500 );
		}
		self::defer( true );
		if ( 'merge_term' === $plan['action'] ) {
			$into  = (int) $plan['into']->term_id;
			$added = array();
			$back  = function () use ( &$added, $into, $tax, $plan, $id, $entry ) {
				foreach ( $added as $obj ) {
					wp_remove_object_terms( $obj, $into, $tax->name );
				}
				foreach ( $plan['menus'] as $item ) {
					update_post_meta( $item, '_menu_item_object_id', (string) $id );
				}
				self::forget( (string) $entry['id'] );
				self::defer( false );
			};
			foreach ( $plan['objects'] as $obj ) {
				if ( in_array( $obj, $plan['with'], true ) ) {
					continue;
				}
				$set = wp_set_object_terms( $obj, array( $into ), $tax->name, true );
				if ( is_wp_error( $set ) ) {
					$back();
					return self::error( 'merge_failed', 'No pude juntarlas. No cambié nada.', 500 );
				}
				$added[] = $obj;
			}
			// El enlace del menú se queda y lleva a la otra (si no, WordPress lo borraría con la de origen).
			foreach ( $plan['menus'] as $item ) {
				update_post_meta( $item, '_menu_item_object_id', (string) $into );
			}
			$done = wp_delete_term( $id, $tax->name );
			if ( ! $done || is_wp_error( $done ) ) {
				$back();
				return self::error( 'merge_failed', 'No pude juntarlas: ' . $what . ' no se dejó borrar. No cambié nada.', 500 );
			}
		} else {
			$done = wp_delete_term( $id, $tax->name );
			if ( ! $done || is_wp_error( $done ) ) {
				self::defer( false );
				// wp_delete_term() se niega antes de tocar nada; si aun así algo cambió, el registro pendiente lo deshace.
				$same = true;
				foreach ( $plan['objects'] as $obj ) {
					$same = $same && in_array( $id, self::current( $obj, $tax->name ), true );
				}
				if ( $same && get_term( $id, $tax->name ) ) {
					self::forget( (string) $entry['id'] );
					return self::error( 'delete_failed', 'No pude borrar ' . $what . '. No cambié nada.', 500 );
				}
				return self::error( 'delete_failed', 'No pude terminar de borrar ' . $what . '. Se puede deshacer para dejarla como estaba.', 500 );
			}
		}
		self::defer( false );
		self::set_entry( (string) $entry['id'], array( 'pending' => 0 ) );
		return self::term_done( $entry, $tax );
	}

	/** Contar entradas por término al final y no en cada una (como las importaciones de WordPress). */
	private static function defer( $on ) {
		if ( function_exists( 'wp_defer_term_counting' ) ) {
			wp_defer_term_counting( (bool) $on );
		}
		if ( $on && function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- algunos servidores la desactivan.
		}
	}

	/** Los números de los términos de esa taxonomía que se llaman así (sin acentos ni mayúsculas). */
	private static function homonyms( $name, $tax ) {
		$key = self::norm( $name );
		$out = array();
		foreach ( (array) get_terms( array( 'taxonomy' => $tax->name, 'hide_empty' => false, 'search' => html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' ), 'number' => 50 ) ) as $term ) {
			if ( is_object( $term ) && self::norm( $term->name ) === $key ) {
				$out[] = (int) $term->term_id;
			}
		}
		return $out;
	}

	private static function term_done( array $entry, $tax ) {
		if ( function_exists( 'clean_term_cache' ) ) {
			clean_term_cache( (int) $entry['term'], $tax->name );
		}
		return array( 'ok' => true, 'change_id' => $entry['id'], 'nota' => 'Se puede deshacer con action undo y este change_id.' );
	}

	/** Todo lo que hace falta para recrearlo igual: nombre, dirección, descripción, de arriba, grupo y datos propios. */
	private static function snapshot( $term ) {
		$meta = function_exists( 'get_term_meta' ) ? get_term_meta( (int) $term->term_id ) : array();
		return array( 'name' => (string) $term->name, 'slug' => (string) $term->slug, 'description' => (string) ( $term->description ?? '' ), 'parent' => (int) ( $term->parent ?? 0 ), 'group' => (int) ( $term->term_group ?? 0 ), 'meta' => is_array( $meta ) ? $meta : array() );
	}

	/** Los enlaces del menú que llevan a ese término. */
	private static function menu_links( $term ) {
		if ( ! function_exists( 'wp_get_associated_nav_menu_items' ) ) {
			return array();
		}
		return array_values( array_map( 'intval', (array) wp_get_associated_nav_menu_items( (int) $term->term_id, 'taxonomy', (string) $term->taxonomy ) ) );
	}

	/** Cada enlace del menú tal cual, para ponerlo otra vez en su menú, en su lugar y con lo que colgaba de él. */
	private static function menu_snapshot( array $ids ) {
		$out = array();
		foreach ( $ids as $id ) {
			$post = get_post( (int) $id );
			if ( ! $post ) {
				continue;
			}
			$menus = wp_get_object_terms( (int) $id, 'nav_menu', array( 'fields' => 'ids' ) );
			$kids  = array();
			foreach ( (array) get_posts( array( 'post_type' => 'nav_menu_item', 'post_status' => 'any', 'posts_per_page' => 500, 'fields' => 'ids', 'no_found_rows' => true, 'meta_key' => '_menu_item_menu_item_parent', 'meta_value' => (string) $id ) ) as $kid ) {
				$kid = is_object( $kid ) ? (int) $kid->ID : (int) $kid;
				if ( (string) get_post_meta( $kid, '_menu_item_menu_item_parent', true ) === (string) $id ) {
					$kids[] = $kid;
				}
			}
			$out[] = array(
				'id'       => (int) $id,
				'menu'     => is_array( $menus ) && $menus ? (int) $menus[0] : 0,
				'title'    => (string) ( $post->post_title ?? '' ),
				'attr'     => (string) ( $post->post_excerpt ?? '' ),
				'desc'     => (string) ( $post->post_content ?? '' ),
				'position' => (int) ( $post->menu_order ?? 0 ),
				'status'   => (string) ( $post->post_status ?? 'publish' ),
				'parent'   => (int) get_post_meta( (int) $id, '_menu_item_menu_item_parent', true ),
				'target'   => (string) get_post_meta( (int) $id, '_menu_item_target', true ),
				'xfn'      => (string) get_post_meta( (int) $id, '_menu_item_xfn', true ),
				'classes'  => array_values( array_filter( array_map( 'strval', (array) get_post_meta( (int) $id, '_menu_item_classes', true ) ) ) ),
				'children' => $kids,
				'meta'     => self::menu_extra_meta( (int) $id ),
			);
		}
		return $out;
	}

	/** Los datos del enlace que no son los que pone wp_update_nav_menu_item() (los de temas y plugins), crudos. */
	private static function menu_extra_meta( $id ) {
		$all = function_exists( 'get_post_custom' ) ? get_post_custom( $id ) : array();
		$own = array( '_menu_item_type', '_menu_item_menu_item_parent', '_menu_item_object_id', '_menu_item_object', '_menu_item_target', '_menu_item_classes', '_menu_item_xfn', '_menu_item_url', '_edit_lock', '_edit_last', '_wp_old_date' );
		return is_array( $all ) ? array_diff_key( $all, array_flip( $own ) ) : array();
	}

	/** ¿Es la de base de la taxonomía («Sin categoría» y las propias con término de base)? WordPress no la borra. */
	private static function is_default( $term, $tax ) {
		$default = self::default_term( $tax );
		$shop    = 'product_cat' === $tax->name ? (int) get_option( 'default_product_cat' ) : 0;
		return ( $default && (int) $default->term_id === (int) $term->term_id ) || ( $shop > 0 && $shop === (int) $term->term_id );
	}

	/** La de base: a ella van las entradas que se quedan sin ninguna (como wp_delete_term()). */
	private static function default_term( $tax ) {
		$id = 0;
		if ( 'category' === $tax->name ) {
			$id = (int) get_option( 'default_category' );
		} elseif ( ! empty( $tax->default_term ) ) {
			$id = (int) get_option( 'default_term_' . $tax->name );
		}
		$term = $id > 0 ? get_term( $id, $tax->name ) : null;
		return is_object( $term ) && ! is_wp_error( $term ) ? $term : null;
	}

	/** El número de hoy de un término que se borró y se recreó al deshacer (los números cambian). */
	public static function live( $id ) {
		$map   = get_option( self::REMAP, array() );
		$map   = is_array( $map ) ? $map : array();
		$id    = (int) $id;
		$guard = 0;
		while ( isset( $map[ $id ] ) && $guard++ < 50 ) {
			$id = (int) $map[ $id ];
		}
		return $id;
	}

	private static function remap( $old, $new ) {
		self::rewrite(
			self::REMAP,
			function () use ( $old, $new ) {
				$map         = get_option( self::REMAP, array() );
				$map         = is_array( $map ) ? $map : array();
				$map[ $old ] = (int) $new;
				return array_slice( $map, -500, null, true );
			}
		);
	}

	/** Deshacer edit_term, merge_term o delete_term: qué se regresa, comprobado antes de escribir. */
	private static function term_undo_plan( array $entry ) {
		$tax = get_taxonomy( (string) ( $entry['tax'] ?? '' ) );
		if ( ! $tax ) {
			return self::error( 'undo_gone', 'Esa clasificación ya no existe en tu sitio.' );
		}
		$snap = (array) ( $entry['snap'] ?? array() );
		$plan = array( 'op' => (string) $entry['op'], 'entry' => $entry, 'tax' => $tax, 'snap' => $snap, 'type' => (string) ( $entry['type'] ?? 'post' ) );
		if ( ! current_user_can( self::cap( $tax, 'edit_terms' ) ) || ! current_user_can( self::cap( $tax, 'assign_terms' ) ) ) {
			return self::error( 'term_forbidden', 'Tu usuario no puede cambiar ' . self::tax_word( $tax, true ) . ' del sitio (eso lo puede hacer quien las administra).', 403 );
		}
		if ( 'create' === $plan['op'] ) {
			$term = get_term( self::live( (int) $entry['term'] ), $tax->name );
			$what = self::term_phrase( $tax, is_object( $term ) ? $term->name : ( $snap['name'] ?? '' ) );
			if ( ! is_object( $term ) ) {
				return self::error( 'undo_gone', self::ucfirst( $what ) . ' ya no existe: no hay nada que deshacer.' );
			}
			if ( ! current_user_can( self::cap( $tax, 'delete_terms' ) ) ) {
				return self::error( 'term_forbidden', 'Tu usuario no puede borrar ' . self::tax_word( $tax, true ) . ' del sitio (eso lo puede hacer quien las administra).', 403 );
			}
			// Deshacer es borrarla: sólo si sigue tal como se creó y nadie la usa (nada que perder).
			$now = self::snapshot( $term );
			foreach ( array( 'name' => 'el nombre', 'slug' => 'la dirección', 'description' => 'la descripción', 'parent' => 'dónde está', 'meta' => 'sus datos' ) as $key => $word ) {
				if ( ( $now[ $key ] ?? null ) != ( $snap[ $key ] ?? null ) ) { // phpcs:ignore Universal.Operators.StrictComparisons -- los datos propios se comparan por valor.
					return self::error( 'changed_since', 'Después de crear ' . $what . ' alguien le cambió ' . $word . ': no la borro para no perder ese cambio.', 412 );
				}
			}
			$used = get_objects_in_term( (int) $term->term_id, $tax->name );
			$kids = ! empty( $tax->hierarchical ) ? get_terms( array( 'taxonomy' => $tax->name, 'parent' => (int) $term->term_id, 'hide_empty' => false, 'fields' => 'ids' ) ) : array();
			if ( is_wp_error( $used ) || ! is_array( $used ) || $used ) {
				return self::error( 'in_use', 'Después de crear ' . $what . ' ya se puso en ' . ( is_array( $used ) && $used ? self::things( count( $used ), $plan['type'] ) : 'algún contenido' ) . ': no la borro. Si de verdad quieres borrarla, pídelo (delete_term).', 412 );
			}
			if ( ( is_array( $kids ) && $kids ) || self::menu_links( $term ) || self::is_default( $term, $tax ) ) {
				return self::error( 'in_use', 'Después de crear ' . $what . ' ya se usa en tu sitio (tiene otras dentro, está en un menú o es la de base): no la borro. Si de verdad quieres borrarla, pídelo (delete_term).', 412 );
			}
			$plan['term'] = $term;
			return $plan;
		}
		if ( 'edit' === $plan['op'] ) {
			$term = get_term( self::live( (int) $entry['term'] ), $tax->name );
			if ( ! is_object( $term ) ) {
				return self::error( 'undo_gone', self::ucfirst( self::term_phrase( $tax, $snap['name'] ?? '' ) ) . ' ya no existe: no hay nada que regresar.' );
			}
			$words   = array( 'name' => 'el nombre', 'slug' => 'la dirección', 'description' => 'la descripción', 'parent' => 'dónde está' );
			$changed = array();
			$back    = array();
			foreach ( (array) $entry['changes'] as $key => $pair ) {
				if ( 'parent' === $key ) {
					$now  = (int) $term->parent;
					$then = self::live( (int) $pair[1] );
					$from = self::live( (int) $pair[0] );
					if ( $from > 0 && ! get_term( $from, $tax->name ) ) {
						return self::error( 'parent_gone', self::ucfirst( self::tax_word( $tax, false, true ) ) . ' de arriba que tenía ya no existe: no puedo regresarla ahí.' );
					}
					$back['parent'] = $from;
				} else {
					$now          = (string) ( $term->$key ?? '' );
					$then         = (string) $pair[1];
					$back[ $key ] = (string) $pair[0];
				}
				if ( $now !== $then && ( empty( $entry['half'] ) || $now !== $back[ $key ] ) ) {
					$changed[] = $words[ $key ] ?? $key;
				}
			}
			if ( $changed ) {
				return self::error( 'changed_since', 'Después de ese cambio alguien cambió ' . self::join( $changed ) . ' de ' . self::term_phrase( $tax, $term->name ) . ': no lo deshago para no borrar ese cambio.', 412 );
			}
			$plan['term'] = $term;
			$plan['back'] = $back;
			return $plan;
		}
		$name = (string) ( $snap['name'] ?? '' );
		$slug = (string) ( $snap['slug'] ?? '' );
		// Si sigue ahí (la petición se cortó a la mitad) o ya se recreó en un intento anterior, se usa esa.
		$plan['reuse'] = 0;
		foreach ( array( (int) ( $entry['restored'] ?? 0 ), (int) $entry['term'], self::live( (int) $entry['term'] ) ) as $id ) {
			$was = $id > 0 ? get_term( $id, $tax->name ) : null;
			if ( is_object( $was ) && (string) $was->slug === $slug ) {
				$plan['reuse'] = (int) $was->term_id;
				break;
			}
		}
		if ( ! $plan['reuse'] ) {
			$before = array_map( array( __CLASS__, 'live' ), (array) ( $entry['homonyms'] ?? array() ) );
			$new    = array_diff( self::homonyms( $name, $tax ), $before );
			$slugs  = '' !== $slug ? get_terms( array( 'taxonomy' => $tax->name, 'slug' => $slug, 'hide_empty' => false, 'number' => 1 ) ) : array();
			if ( '' === $name || $new || ( is_array( $slugs ) && $slugs ) ) {
				return self::error( 'name_taken', 'Después de ese cambio alguien creó otra ' . self::tax_word( $tax ) . ' «' . self::clip( $name ) . '» (o con su misma dirección): no la regreso para no mezclarlas.', 412 );
			}
		}
		$parent              = self::live( (int) ( $snap['parent'] ?? 0 ) );
		$plan['parent_lost'] = $parent > 0 && ! get_term( $parent, $tax->name );
		$plan['parent']      = $plan['parent_lost'] ? 0 : $parent;
		$plan['objects']     = array_values(
			array_filter(
				array_map( 'intval', (array) ( $entry['objects'] ?? array() ) ),
				function ( $id ) {
					return (bool) get_post( $id );
				}
			)
		);
		$plan['into']        = null;
		$plan['default']     = null;
		if ( 'merge' === $plan['op'] ) {
			$into         = get_term( self::live( (int) ( $entry['into'] ?? 0 ) ), $tax->name );
			$plan['into'] = is_object( $into ) ? $into : null;
		} elseif ( ! empty( $entry['default'] ) ) {
			$default         = get_term( self::live( (int) $entry['default'] ), $tax->name );
			$plan['default'] = is_object( $default ) ? $default : null;
		}
		return $plan;
	}

	private static function apply_term_undo( array $plan ) {
		$tax   = $plan['tax'];
		$snap  = $plan['snap'];
		$entry = $plan['entry'];
		if ( 'create' === $plan['op'] ) {
			$done = wp_delete_term( (int) $plan['term']->term_id, $tax->name );
			if ( is_wp_error( $done ) || ! $done ) {
				return self::error( 'undo_failed', 'No pude borrar ' . self::term_phrase( $tax, $plan['term']->name ) . '. No cambié nada.', 500 );
			}
			self::mark_undone( (string) $entry['id'] );
			return array( 'ok' => true, 'nota' => 'Se borró la que creé en ese cambio.' );
		}
		if ( 'edit' === $plan['op'] ) {
			$back = $plan['back'];
			if ( isset( $back['name'] ) ) {
				// Se guardó como lo dejó WordPress («&amp;»): se manda como lo escribió la persona para que quede igual.
				$back['name'] = html_entity_decode( $back['name'], ENT_QUOTES, 'UTF-8' );
			}
			$done = wp_update_term( (int) $plan['term']->term_id, $tax->name, array_map( 'wp_slash', $back ) );
			if ( is_wp_error( $done ) || ! $done ) {
				return self::error( 'undo_failed', 'No pude regresar ' . self::term_phrase( $tax, $plan['term']->name ) . '. No cambié nada.', 500 );
			}
			$now = get_term( (int) $plan['term']->term_id, $tax->name );
			foreach ( $plan['back'] as $key => $value ) {
				if ( ! is_object( $now ) || (string) ( $now->$key ?? '' ) !== (string) $value ) {
					self::set_entry( (string) $entry['id'], array( 'half' => 1 ) );
					return self::error( 'undo_partial', self::ucfirst( self::term_phrase( $tax, $snap['name'] ) ) . ' no quedó como estaba. Lo de antes sigue guardado: puedes pedir otra vez que lo deshaga.', 500 );
				}
			}
			self::mark_undone( (string) $entry['id'] );
			return array( 'ok' => true, 'nombre' => (string) get_term( (int) $plan['term']->term_id, $tax->name )->name );
		}
		$new = (int) $plan['reuse'];
		if ( ! $new ) {
			$made = wp_insert_term( wp_slash( html_entity_decode( (string) $snap['name'], ENT_QUOTES, 'UTF-8' ) ), $tax->name, array_map( 'wp_slash', array( 'slug' => (string) $snap['slug'], 'description' => (string) $snap['description'], 'parent' => (int) $plan['parent'] ) ) );
			if ( is_wp_error( $made ) || empty( $made['term_id'] ) ) {
				return self::error( 'undo_failed', 'No pude regresar ' . self::term_phrase( $tax, $snap['name'] ) . '. No cambié nada.', 500 );
			}
			$new = (int) $made['term_id'];
			// Desde aquí, un segundo intento sigue sobre ésta (deshacer se puede repetir si algo lo corta).
			self::set_entry( (string) $entry['id'], array( 'restored' => $new ) );
			self::remap( (int) $entry['term'], $new );
		}
		self::defer( true );
		foreach ( (array) ( $snap['meta'] ?? array() ) as $key => $values ) {
			if ( function_exists( 'delete_term_meta' ) ) {
				delete_term_meta( $new, (string) $key );
			}
			foreach ( (array) $values as $value ) {
				add_term_meta( $new, (string) $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}
		$into    = $plan['into'] ? (int) $plan['into']->term_id : 0;
		$default = $plan['default'] ? (int) $plan['default']->term_id : 0;
		$failed = 0;
		$lost   = 0; // Las de adentro y los enlaces del menú que no regresaron.
		foreach ( $plan['objects'] as $obj ) {
			if ( is_wp_error( wp_set_object_terms( $obj, array( $new ), $tax->name, true ) ) ) {
				++$failed;
				continue;
			}
			// Sale de la otra (o de la de base) sólo si la fusión o el borrado se la puso.
			if ( $into && ! in_array( $obj, array_map( 'intval', (array) ( $entry['with'] ?? array() ) ), true ) && in_array( $into, self::current( $obj, $tax->name ), true ) ) {
				wp_remove_object_terms( $obj, $into, $tax->name );
			}
			if ( $default && ! in_array( $obj, array_map( 'intval', (array) ( $entry['had_default'] ?? array() ) ), true ) ) {
				$now = self::current( $obj, $tax->name );
				if ( in_array( $default, $now, true ) && count( $now ) > 1 ) {
					wp_remove_object_terms( $obj, $default, $tax->name );
				}
			}
		}
		// Las de adentro subieron a donde estaba ella: si siguen ahí, regresan.
		$moved = self::live( (int) ( $snap['parent'] ?? 0 ) );
		foreach ( (array) ( $entry['children'] ?? array() ) as $child ) {
			$kid = get_term( self::live( (int) $child ), $tax->name );
			if ( is_object( $kid ) && (int) $kid->parent === $moved && (int) $kid->term_id !== $new ) {
				$lost += is_wp_error( wp_update_term( (int) $kid->term_id, $tax->name, array( 'parent' => $new ) ) ) ? 1 : 0;
			}
		}
		if ( 'merge' === $plan['op'] ) {
			foreach ( (array) ( $entry['menus'] ?? array() ) as $item ) {
				if ( get_post( (int) $item ) && (string) get_post_meta( (int) $item, '_menu_item_object_id', true ) === (string) $into ) {
					update_post_meta( (int) $item, '_menu_item_object_id', (string) $new );
				}
			}
		} elseif ( function_exists( 'wp_update_nav_menu_item' ) ) {
			foreach ( (array) ( $entry['menus'] ?? array() ) as $link ) {
				$again = (int) ( $entry['links'][ (int) $link['id'] ] ?? 0 );
				if ( empty( $link['menu'] ) || get_post( (int) $link['id'] ) || ( $again && get_post( $again ) ) ) {
					continue; // Sin menú, el enlace no llegó a borrarse o ya se recreó en un intento anterior.
				}
				$up   = (int) $link['parent'];
				$item = wp_update_nav_menu_item(
					(int) $link['menu'],
					0,
					array(
						'menu-item-object-id'   => $new,
						'menu-item-object'      => $tax->name,
						'menu-item-type'        => 'taxonomy',
						'menu-item-title'       => (string) $link['title'],
						'menu-item-attr-title'  => (string) $link['attr'],
						'menu-item-description' => (string) $link['desc'],
						'menu-item-classes'     => implode( ' ', (array) $link['classes'] ),
						'menu-item-xfn'         => (string) $link['xfn'],
						'menu-item-target'      => (string) $link['target'],
						'menu-item-parent-id'   => $up > 0 && get_post( $up ) ? $up : 0,
						'menu-item-position'    => (int) $link['position'],
						'menu-item-status'      => '' !== (string) $link['status'] ? (string) $link['status'] : 'publish',
					)
				);
				if ( is_wp_error( $item ) || ! $item ) {
					++$lost;
					continue;
				}
				$entry['links'][ (int) $link['id'] ] = (int) $item;
				self::set_entry( (string) $entry['id'], array( 'links' => $entry['links'] ) );
				// Lo propio del tema o de otros plugins en el enlace (ícono, mega menú…), tal cual.
				foreach ( (array) ( $link['meta'] ?? array() ) as $key => $values ) {
					delete_post_meta( (int) $item, (string) $key );
					foreach ( (array) $values as $value ) {
						add_post_meta( (int) $item, (string) $key, wp_slash( maybe_unserialize( $value ) ) );
					}
				}
				foreach ( (array) $link['children'] as $kid ) {
					if ( (string) get_post_meta( (int) $kid, '_menu_item_menu_item_parent', true ) === (string) $link['id'] ) {
						update_post_meta( (int) $kid, '_menu_item_menu_item_parent', (string) $item );
					}
				}
			}
		}
		self::defer( false );
		if ( function_exists( 'clean_term_cache' ) ) {
			clean_term_cache( $new, $tax->name );
		}
		if ( $failed ) {
			// Sin marcarlo como deshecho: otro intento sigue sobre la recreada y termina lo que falta.
			return self::error( 'undo_partial', 'Regresé ' . self::term_phrase( $tax, $snap['name'] ) . ', pero ' . ( 1 === $failed ? 'una de sus entradas no se dejó' : $failed . ' de sus entradas no se dejaron' ) . ' regresar. Vuelve a deshacerlo para terminar.', 500 );
		}
		if ( $lost ) {
			return self::error( 'undo_partial', 'Regresé ' . self::term_phrase( $tax, $snap['name'] ) . ' con sus entradas, pero no ' . ( 1 === $lost ? 'una de las que tenía adentro o de sus enlaces del menú' : $lost . ' de las que tenía adentro o de sus enlaces del menú' ) . '. Vuelve a deshacerlo para terminar.', 500 );
		}
		self::mark_undone( (string) $entry['id'] );
		return array( 'ok' => true, 'nombre' => (string) $snap['name'], 'contenidos' => count( $plan['objects'] ) );
	}

	/** La tarjeta de edit_term, merge_term o delete_term, en llano. */
	private static function term_card( array $plan ) {
		$tax   = $plan['tax'];
		if ( 'create_term' === $plan['action'] ) {
			$new   = $plan['new'];
			$up    = $new['parent'] ? get_term( (int) $new['parent'], $tax->name ) : null;
			$parts = array();
			if ( '' !== $new['slug'] ) {
				$parts[] = 'su dirección en la web termina en «' . self::clip( $new['slug'] ) . '»';
			}
			if ( '' !== $new['description'] ) {
				$parts[] = 'su descripción es «' . self::clip( $new['description'] ) . '»';
			}
			$text = 'Voy a crear ' . self::term_phrase( $tax, $new['name'] ) . ( is_object( $up ) ? ', dentro de «' . self::clip( $up->name ) . '»' : '' ) . ( $parts ? ': ' . self::join( $parts ) : '' ) . '.';
			if ( $plan['twins'] ) {
				$text .= ' Ya hay otra con ese nombre en otro lugar: ésta será una distinta.';
			}
			return array( 'text' => $text . ' Queda vacía: no se la pongo a ningún contenido.', 'undo' => true );
		}
		$term  = $plan['term'];
		$what  = self::term_phrase( $tax, $term->name );
		$n     = count( $plan['objects'] );
		$type  = $plan['type'];
		if ( 'edit_term' === $plan['action'] ) {
			$parts = array();
			$c     = $plan['changes'];
			if ( isset( $c['slug'] ) ) {
				$parts[] = 'su dirección en la web pasa a terminar en «' . self::clip( $c['slug'][1] ) . '»';
			}
			if ( isset( $c['description'] ) ) {
				$parts[] = '' === $c['description'][1] ? 'se le quita la descripción' : 'su descripción pasa a «' . self::clip( $c['description'][1] ) . '»';
			}
			if ( isset( $c['parent'] ) ) {
				$up      = $c['parent'][1] ? get_term( (int) $c['parent'][1], $tax->name ) : null;
				$was     = $c['parent'][0] ? get_term( (int) $c['parent'][0], $tax->name ) : null;
				$parts[] = $up ? 'queda dentro de «' . self::clip( $up->name ) . '»' : ( $was ? 'deja de estar dentro de «' . self::clip( $was->name ) . '»' : 'queda suelta' );
			}
			if ( isset( $c['name'] ) ) {
				$text = 'Voy a cambiarle el nombre a ' . $what . ' por «' . self::clip( $c['name'][1] ) . '»' . ( $parts ? '; además, ' . self::join( $parts ) : '' ) . '.';
			} else {
				$text = 'Voy a cambiar ' . $what . ': ' . self::join( $parts ) . '.';
			}
			if ( $n ) {
				$text .= ' ' . self::ucfirst( self::own( $n, $type ) ) . ( 1 === $n ? ' sigue' : ' siguen' ) . ' en ella, igual que antes.';
			}
			return array( 'text' => $text, 'undo' => true );
		}
		$children = array();
		foreach ( (array) $plan['children'] as $kid ) {
			$one = get_term( (int) $kid, $tax->name );
			if ( $one && ( empty( $plan['into'] ) || (int) $one->term_id !== (int) $plan['into']->term_id ) ) {
				$children[] = '«' . self::clip( $one->name ) . '»';
			}
		}
		$up   = ! empty( $term->parent ) ? get_term( (int) $term->parent, $tax->name ) : null;
		$tail = '';
		if ( $children ) {
			$where = $up ? 'dentro de «' . self::clip( $up->name ) . '»' : ( count( $children ) > 1 ? 'sueltas, sin ninguna de arriba' : 'suelta, sin ninguna de arriba' );
			$tail .= count( $children ) > 1 ? ' Las que están dentro de ella (' . self::join( $children ) . ') quedan ' . $where . '.' : ' ' . self::ucfirst( self::tax_word( $tax, false, true ) ) . ' ' . $children[0] . ', que está dentro de ella, queda ' . $where . '.';
		}
		if ( 'merge_term' === $plan['action'] ) {
			$into = '«' . self::clip( $plan['into']->name ) . '»';
			$with = count( $plan['with'] );
			$text = 'Voy a juntar ' . $what . ' con ' . $into . ': ' . ( $n ? self::own( $n, $type ) . ( 1 === $n ? ' pasa' : ' pasan' ) . ' a ' . $into . ( $with ? ' (' . ( 1 === $with ? 'una ya estaba' : $with . ' ya estaban' ) . ' ahí)' : '' ) . ' y ' : '' ) . '«' . self::clip( $term->name ) . '» se borra.' . $tail;
			if ( $plan['menus'] ) {
				$text .= ' En el menú de tu sitio, su enlace va a llevar a ' . $into . '.';
			}
			return array( 'text' => $text, 'undo' => true );
		}
		$text = 'Voy a borrar ' . $what . '.';
		if ( ! $n ) {
			$text .= ' No la tiene ningún contenido.';
		} elseif ( $plan['default'] ) {
			$base = '«' . self::clip( $plan['default']->name ) . '»';
			$to   = count( $plan['to_default'] );
			$text .= ' Tiene ' . self::things( $n, $type ) . ': ';
			if ( ! $to ) {
				$text .= ( 1 === $n ? 'sigue en las otras que ya tiene.' : 'siguen en las otras que ya tienen.' );
			} elseif ( $to === $n ) {
				$text .= ( 1 === $n ? 'queda en ' . $base . ' porque no tiene otra.' : 'todas quedan en ' . $base . ' porque no tienen otra.' );
			} else {
				$text .= ( 1 === $to ? 'una queda en ' . $base . ' porque no tiene otra' : $to . ' quedan en ' . $base . ' porque no tienen otra' ) . ', y ' . ( 1 === $n - $to ? 'la otra sigue en las que ya tiene.' : 'las demás siguen en las que ya tienen.' );
			}
		} else {
			$text .= 1 === $n ? ' La tiene ' . self::things( 1, $type ) . ': se la quito.' : ' La tienen ' . self::things( $n, $type ) . ': se la quito a todas.';
		}
		$text .= $tail;
		if ( $plan['menus'] ) {
			$text .= ' También sale del menú de tu sitio.';
		}
		return array( 'text' => $text, 'undo' => true );
	}

	private static function term_undo_card( array $plan ) {
		$tax   = $plan['tax'];
		$snap  = $plan['snap'];
		$entry = $plan['entry'];
		$type  = $plan['type'];
		if ( 'create' === $plan['op'] ) {
			return array( 'text' => 'Voy a borrar ' . self::term_phrase( $tax, $plan['term']->name ) . ', que creé en ese cambio. Nadie la ha usado ni cambiado desde entonces.', 'undo' => false );
		}
		if ( 'edit' === $plan['op'] ) {
			$parts = array();
			foreach ( (array) $entry['changes'] as $key => $pair ) {
				if ( 'name' === $key ) {
					$parts[] = 'su nombre vuelve a «' . self::clip( $pair[0] ) . '»';
				} elseif ( 'slug' === $key ) {
					$parts[] = 'su dirección en la web vuelve a terminar en «' . self::clip( $pair[0] ) . '»';
				} elseif ( 'description' === $key ) {
					$parts[] = '' === (string) $pair[0] ? 'vuelve a quedar sin descripción' : 'su descripción vuelve a «' . self::clip( $pair[0] ) . '»';
				} elseif ( 'parent' === $key ) {
					$up      = $plan['back']['parent'] ? get_term( (int) $plan['back']['parent'], $tax->name ) : null;
					$parts[] = $up ? 'vuelve dentro de «' . self::clip( $up->name ) . '»' : 'vuelve a quedar suelta';
				}
			}
			return array( 'text' => 'Voy a dejar ' . self::term_phrase( $tax, $plan['term']->name ) . ' como estaba: ' . self::join( $parts ) . '.', 'undo' => false );
		}
		$with = array( 'su misma dirección' );
		if ( '' !== (string) $snap['description'] ) {
			$with[] = 'su descripción';
		}
		if ( $plan['parent'] ) {
			$up     = get_term( (int) $plan['parent'], $tax->name );
			$with[] = 'su lugar dentro de «' . self::clip( $up ? $up->name : '' ) . '»';
		}
		if ( ! empty( $snap['meta'] ) ) {
			$with[] = 'lo que tenía guardado (como su imagen)';
		}
		$n = count( $plan['objects'] );
		if ( $n ) {
			$with[] = self::own( $n, $type );
		}
		$text = 'Voy a regresar ' . self::term_phrase( $tax, $snap['name'] ) . ' como estaba, con ' . self::join( $with ) . '.';
		if ( $plan['parent_lost'] ) {
			$text .= ' ' . self::ucfirst( self::tax_word( $tax, false, true ) ) . ' de arriba que tenía ya no existe: queda suelta.';
		}
		if ( $plan['into'] ) {
			$moved = count( array_diff( $plan['objects'], array_map( 'intval', (array) ( $entry['with'] ?? array() ) ) ) );
			if ( $moved ) {
				$text .= ' ' . ( 1 === $moved ? 'La que pasé' : 'Las ' . $moved . ' que pasé' ) . ' a «' . self::clip( $plan['into']->name ) . '» ' . ( 1 === $moved ? 'deja' : 'dejan' ) . ' de estar ahí.';
			}
		}
		if ( $plan['default'] ) {
			$back = 0;
			foreach ( array_diff( $plan['objects'], array_map( 'intval', (array) ( $entry['had_default'] ?? array() ) ) ) as $obj ) {
				$back += in_array( (int) $plan['default']->term_id, self::current( $obj, $tax->name ), true ) ? 1 : 0;
			}
			if ( $back ) {
				$text .= ( 1 === $back ? ' La que quedó en «' : ' Las que quedaron en «' ) . self::clip( $plan['default']->name ) . '» por el borrado ' . ( 1 === $back ? 'sale' : 'salen' ) . ' de ahí.';
			}
		}
		$kids = array();
		foreach ( (array) ( $entry['children'] ?? array() ) as $child ) {
			$kid = get_term( self::live( (int) $child ), $tax->name );
			if ( is_object( $kid ) ) {
				$kids[] = '«' . self::clip( $kid->name ) . '»';
			}
		}
		if ( $kids ) {
			$text .= ' ' . self::join( $kids ) . ( count( $kids ) > 1 ? ' vuelven' : ' vuelve' ) . ' a estar dentro de ella.';
		}
		if ( ! empty( $entry['menus'] ) ) {
			$text .= 'merge' === $plan['op'] ? ' El enlace del menú de tu sitio vuelve a llevar a ella.' : ' Su enlace vuelve al menú de tu sitio, en su lugar.';
		}
		return array( 'text' => $text, 'undo' => false );
	}

	/** Lo que search encuentra por `term`: nombre, clasificación, de arriba, cuántos contenidos tiene y descripción. */
	/**
	 * `entradas_del_termino`: la categoría o etiqueta pedida (por term_id o por su nombre exacto) con sus últimas
	 * entradas, por páginas; o `nota_entradas` si no se sabe cuál es.
	 */
	private static function term_entries( array $input, $name ) {
		$type = self::term_type( $input );
		$tax  = is_wp_error( $type ) ? $type : self::term_taxonomy( $input, $type );
		$term = is_wp_error( $tax ) ? $tax : self::pick_term( $name, (int) ( $input['term_id'] ?? 0 ), $tax, $type );
		if ( is_wp_error( $term ) ) {
			return array( 'nota_entradas' => $term->get_error_message() . ' Para ver sus entradas vuelve a llamar con el term_id de terminos.' );
		}
		$one = get_taxonomy( $term->taxonomy );
		return array( 'entradas_del_termino' => array( 'term_id' => (int) $term->term_id, 'nombre' => (string) $term->name, 'clasificacion' => $one ? self::tax_word( $one ) : (string) $term->taxonomy ) + self::term_posts( $term, (int) ( $input['page'] ?? 1 ), (int) ( $input['limit'] ?? self::LIST_DEFAULT ), null, (array) ( $input['include'] ?? array() ), is_numeric( $input['offset'] ?? null ) ? (int) $input['offset'] : null ) );
	}

	/** Las entradas de un término (de los tipos de contenido públicos que lo usan), de la más nueva a la más vieja. */
	public static function term_posts( $term, $page = 1, $per = self::LIST_DEFAULT, $statuses = null, array $include = array(), $offset = null ) {
		$tax   = get_taxonomy( $term->taxonomy );
		$types = self::types( '' );
		$types = is_object( $tax ) && ! empty( $tax->object_type ) ? array_values( array_intersect( (array) $tax->object_type, is_wp_error( $types ) ? array() : $types ) ) : $types;
		$query = array(
			'post_type' => $types ? $types : array( 'post' ),
			'tax_query' => array( array( 'taxonomy' => (string) $term->taxonomy, 'field' => 'term_id', 'terms' => array( (int) $term->term_id ), 'include_children' => true ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		);
		return array( 'total' => (int) ( $term->count ?? 0 ) ) + self::list_posts( $query, $page, $per, $statuses, $include, $offset );
	}

	/**
	 * Una página de entradas, de la más nueva a la más vieja, con `hay_mas` y la `pagina` siguiente. Lo que no está
	 * publicado sólo si la persona puede editarlo. Compacta (conversación real del 2026-12-08: diez con su imagen y su
	 * dirección completas ya pasaban de 3 800 caracteres, llegaban recortadas y el modelo terminó pidiéndolas de 1 o 2):
	 * post_id, titulo, fecha y enlace sin el dominio (`direccion_del_sitio` va una vez); `estado` sólo si no está
	 * publicada; `imagen` (con `imagen_id`, su id en la biblioteca) y `extracto` sólo si se piden en `$include` (entonces, como mucho LIST_RICH). Si las filas
	 * pasan de LIST_BYTES (títulos largos), van menos y enteras, y `siguiente` trae el `offset` y el `limit` que siguen
	 * (con `$offset`, `page` no cuenta).
	 *
	 * @param array      $query    Lo que filtra (tax_query, author, post_type).
	 * @param array|null $statuses Estados (por defecto, todos los que se editan: STATUSES).
	 * @param string[]   $include  imagen, extracto.
	 */
	public static function list_posts( array $query, $page = 1, $per = self::LIST_DEFAULT, $statuses = null, array $include = array(), $offset = null ) {
		$include = array_values( array_intersect( self::LIST_EXTRAS, array_map( 'strval', $include ) ) );
		$page    = max( 1, (int) $page );
		$per     = max( 1, min( $include ? self::LIST_RICH : self::LIST_MAX, (int) $per ) );
		$from    = null !== $offset ? max( 0, (int) $offset ) : ( $page - 1 ) * $per;
		$home    = rtrim( (string) home_url(), '/' );
		$posts = get_posts(
			$query + array(
				'post_status'         => $statuses ? (array) $statuses : self::STATUSES,
				'posts_per_page'      => $per + 1,
				'offset'              => $from,
				'orderby'             => 'date',
				'order'               => 'DESC',
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
				'suppress_filters'    => false,
			)
		);
		$posts = is_array( $posts ) ? $posts : array();
		$rows  = array();
		$at    = array(); // La posición de cada fila en la página (para cortarla sin saltarse ninguna).
		foreach ( array_slice( $posts, 0, $per ) as $n => $post ) {
			if ( ! is_object( $post ) || ( 'publish' !== $post->post_status && ! current_user_can( 'edit_post', (int) $post->ID ) ) ) {
				continue;
			}
			$link = (string) get_permalink( $post );
			$row  = array(
				'post_id' => (int) $post->ID,
				'titulo'  => Digitalisimo_AI_Assistant_Tools::clip( self::title( $post ), 100 ),
				'fecha'   => self::date( $post->post_date ?? '' ),
				'enlace'  => '' !== $home && 0 === strpos( $link, $home . '/' ) ? substr( $link, strlen( $home ) ) : $link,
			);
			if ( 'publish' !== $post->post_status ) {
				$row['estado'] = self::STATUS_WORDS[ $post->post_status ] ?? (string) $post->post_status;
			}
			if ( in_array( 'imagen', $include, true ) ) {
				$row['imagen'] = function_exists( 'get_the_post_thumbnail_url' ) ? (string) get_the_post_thumbnail_url( $post, 'medium' ) : '';
				// Con su id en la biblioteca (conversación real: con sólo la dirección, el modelo buscó cada imagen por su título,
				// más de 30 veces, para poder usarla).
				$thumb = function_exists( 'get_post_thumbnail_id' ) ? (int) get_post_thumbnail_id( $post ) : 0;
				if ( $thumb > 0 ) {
					$row['imagen_id'] = $thumb;
				}
			}
			// El extracto de una entrada con contraseña, sólo para quien puede editarla (como read-page-text).
			if ( in_array( 'extracto', $include, true ) && ( '' === (string) ( $post->post_password ?? '' ) || current_user_can( 'edit_post', (int) $post->ID ) ) ) {
				$text            = '' !== trim( (string) ( $post->post_excerpt ?? '' ) ) ? (string) $post->post_excerpt : (string) ( $post->post_content ?? '' );
				$row['extracto'] = Digitalisimo_AI_Assistant_Tools::clip( trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) preg_replace( '/\[[^\]]*\]/', ' ', $text ) ) ) ), 200 );
			}
			$rows[] = $row;
			$at[]   = $n;
		}
		$more = count( $posts ) > $per;
		$next = $from + $per;
		$fits = self::rows_that_fit( $rows );
		if ( $fits < count( $rows ) ) {
			// No caben enteras (títulos o enlaces largos): van menos, enteras, y lo que sigue empieza justo después.
			$next = $from + $at[ $fits ];
			$rows = array_slice( $rows, 0, $fits );
			$more = true;
		}
		// Con un desplazamiento (pedido o por el corte), `siguiente` lo lleva: offset y limit; si no, la página.
		$out = ( null !== $offset ? array( 'desde' => $from ) : array( 'pagina' => $page ) ) + array( 'por_pagina' => $per, 'hay_mas' => $more, 'direccion_del_sitio' => $home, 'entradas' => $rows );
		if ( $out['hay_mas'] ) {
			$out['siguiente'] = null !== $offset || $next !== $from + $per ? array( 'offset' => $next, 'limit' => $per ) : array( 'page' => $page + 1 );
		}
		return $out;
	}

	/** Cuántas de esas filas caben en LIST_BYTES (al menos una). */
	private static function rows_that_fit( array $rows ) {
		$bytes = 2;
		foreach ( $rows as $i => $row ) {
			$bytes += strlen( (string) wp_json_encode( $row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) + 1;
			if ( $bytes > self::LIST_BYTES ) {
				return max( 1, $i );
			}
		}
		return count( $rows );
	}

	/** «categoría», «etiqueta» o el nombre de una clasificación propia (para quien lee el sitio). */
	public static function term_word( $tax ) {
		return is_object( $tax ) ? self::tax_word( $tax ) : '';
	}

	private static function terms_like( array $input, $name ) {
		$type = self::term_type( $input );
		$tax  = is_wp_error( $type ) ? null : self::term_taxonomy( $input, $type );
		if ( is_wp_error( $type ) || is_wp_error( $tax ) ) {
			return array();
		}
		$taxes = $tax ? array( $tax ) : array_values( self::taxonomies( $type ) );
		$key   = self::norm( $name );
		$slug  = self::slug( $name );
		$id    = (int) ( $input['term_id'] ?? 0 );
		$out   = array();
		foreach ( $taxes as $one ) {
			$list = $id > 0 ? array( get_term( $id, $one->name ) ) : get_terms( array( 'taxonomy' => $one->name, 'hide_empty' => false, 'search' => $name, 'number' => 20 ) );
			foreach ( is_array( $list ) ? $list : array() as $term ) {
				if ( ! is_object( $term ) || is_wp_error( $term ) ) {
					continue;
				}
				if ( $id <= 0 && false === strpos( self::norm( $term->name ), $key ) && ( '' === $slug || false === strpos( (string) $term->slug, $slug ) ) ) {
					continue;
				}
				$up      = ! empty( $term->parent ) ? get_term( (int) $term->parent, $one->name ) : null;
				$objects = get_objects_in_term( (int) $term->term_id, $one->name );
				$out[]   = array(
					'term_id'       => (int) $term->term_id,
					'nombre'        => (string) $term->name,
					'clasificacion' => self::tax_word( $one ),
					'dentro_de'     => is_object( $up ) ? (string) $up->name : '',
					'entradas'      => is_array( $objects ) ? count( array_unique( $objects ) ) : (int) ( $term->count ?? 0 ),
					'descripcion'   => Digitalisimo_AI_Assistant_Tools::clip( (string) ( $term->description ?? '' ), 300 ),
					'direccion'     => (string) $term->slug,
				);
			}
		}
		if ( ! $out && $id <= 0 && '' !== $name ) {
			// Ninguno con ese nombre: los que se parecen (sin espacios, guiones ni acentos, o con una letra de más o de
			// menos), marcados como parecidos, en vez de una lista vacía.
			foreach ( $taxes as $one ) {
				foreach ( self::similar_terms( $name, $one ) as $hit ) {
					$term  = $hit[1];
					$up    = ! empty( $term->parent ) ? get_term( (int) $term->parent, $one->name ) : null;
					$out[] = array(
						'term_id'       => (int) $term->term_id,
						'nombre'        => (string) $term->name,
						'clasificacion' => self::tax_word( $one ),
						'dentro_de'     => is_object( $up ) ? (string) $up->name : '',
						'entradas'      => (int) ( $term->count ?? 0 ),
						'descripcion'   => Digitalisimo_AI_Assistant_Tools::clip( (string) ( $term->description ?? '' ), 300 ),
						'direccion'     => (string) $term->slug,
						'parecido'      => 100 === $hit[0] ? 'el mismo nombre, escrito distinto' : 'se parece',
					);
				}
			}
		}
		return array_slice( $out, 0, 20 );
	}

	/** «la categoría «Deportes»», «la etiqueta «Futbol»» o, en una clasificación propia, «Rojo» (color)». */
	private static function term_phrase( $tax, $name ) {
		$name = '«' . self::clip( (string) $name ) . '»';
		if ( $tax && isset( self::WORDS[ $tax->name ] ) ) {
			return 'la ' . self::WORDS[ $tax->name ][0] . ' ' . $name;
		}
		return $tax ? $name . ' (' . self::tax_word( $tax ) . ')' : $name;
	}

	/** «una entrada», «3 entradas», «un producto»… */
	private static function things( $n, $type ) {
		$words = array( 'post' => array( 'una entrada', 'entradas' ), 'page' => array( 'una página', 'páginas' ), 'product' => array( 'un producto', 'productos' ) );
		$word  = $words[ $type ] ?? array( 'un contenido', 'contenidos' );
		return 1 === (int) $n ? $word[0] : (int) $n . ' ' . $word[1];
	}

	/** «su entrada», «sus 3 entradas». */
	private static function own( $n, $type ) {
		$thing = self::things( $n, $type );
		return 1 === (int) $n ? 'su ' . preg_replace( '/^(una|un) /u', '', $thing ) : 'sus ' . $thing;
	}

	/* ------------------------------------------------------------------ */
	/* Registro de cambios.                                                 */
	/* ------------------------------------------------------------------ */

	public static function entries() {
		$rows   = get_option( self::CHANGES, array() );
		$cutoff = time() - self::DAYS * DAY_IN_SECONDS;
		return array_values(
			array_filter(
				is_array( $rows ) ? $rows : array(),
				function ( $row ) use ( $cutoff ) {
					return is_array( $row ) && isset( $row['id'] ) && ( isset( $row['post'] ) || isset( $row['op'] ) ) && (int) ( $row['time'] ?? 0 ) >= $cutoff;
				}
			)
		);
	}

	public static function get( $id ) {
		foreach ( self::entries() as $row ) {
			if ( hash_equals( (string) $row['id'], (string) $id ) ) {
				return $row;
			}
		}
		return null;
	}

	/** El último cambio sin deshacer de esta persona. */
	public static function last_change( $user ) {
		foreach ( array_reverse( self::entries() ) as $row ) {
			if ( (int) $row['user'] === (int) $user && empty( $row['undone'] ) ) {
				return $row;
			}
		}
		return null;
	}

	/** El registro es un solo dato para todos: se cambia con su candado y leyéndolo de la base en ese momento. */
	private static function rewrite( $option, callable $change ) {
		$key = Digitalisimo_AI_Change_Tool::take_lock( 'reg_' . substr( md5( $option ), 0, 12 ), 10, 12 );
		Digitalisimo_AI_Change_Tool::reread( $option );
		update_option( $option, $change(), false );
		Digitalisimo_AI_Change_Tool::free_lock( $key );
	}

	private static function add( array $entry ) {
		self::rewrite( self::CHANGES, function () use ( $entry ) { return array_slice( array_merge( self::entries(), array( $entry ) ), - self::MAX ); } );
	}

	/** Cambia campos de un registro (pendiente, recreado…). */
	private static function set_entry( $id, array $fields ) {
		self::rewrite(
			self::CHANGES,
			function () use ( $id, $fields ) {
				$rows = self::entries();
				foreach ( $rows as $i => $row ) {
					if ( (string) $row['id'] === (string) $id ) {
						$rows[ $i ] = array_merge( $row, $fields );
					}
				}
				return $rows;
			}
		);
	}

	/** Quita un registro que no llegó a cambiar nada. */
	private static function forget( $id ) {
		self::rewrite( self::CHANGES, function () use ( $id ) { return array_values( array_filter( self::entries(), function ( $row ) use ( $id ) { return (string) $row['id'] !== (string) $id; } ) ); } );
	}

	private static function mark_undone( $id ) {
		self::set_entry( $id, array( 'undone' => time(), 'pending' => 0 ) );
	}

	private static function drop_terms( array $terms ) {
		foreach ( $terms as $term ) {
			wp_delete_term( (int) $term['term_id'], (string) $term['taxonomy'] );
		}
	}

	private static function new_id() {
		return function_exists( 'random_bytes' ) ? bin2hex( random_bytes( 8 ) ) : substr( md5( uniqid( '', true ) ), 0, 16 );
	}

	/* ------------------------------------------------------------------ */
	/* Palabras.                                                            */
	/* ------------------------------------------------------------------ */

	private static function error( $code, $message, $status = 400 ) {
		return new WP_Error( self::ERR . $code, $message, array( 'status' => (int) $status ) );
	}

	/** La capacidad del tipo o de la taxonomía (`cap->x`) o, si no la trae, la de siempre. */
	private static function cap( $object, $name ) {
		$caps = is_object( $object ) && isset( $object->cap ) ? (array) $object->cap : array();
		$map  = array( 'assign_terms' => 'edit_posts', 'edit_terms' => 'manage_categories', 'delete_terms' => 'manage_categories', 'manage_terms' => 'manage_categories' );
		return (string) ( $caps[ $name ] ?? ( $map[ $name ] ?? $name ) );
	}

	/** «categoría», «categorías», «la categoría» o «las categorías» (las propias, con su nombre visible). */
	private static function tax_word( $tax, $plural = false, $article = null ) {
		$article = null === $article ? $plural : $article;
		if ( isset( self::WORDS[ $tax->name ] ) ) {
			$word = self::WORDS[ $tax->name ][ $plural ? 1 : 0 ];
			return $article ? ( $plural ? 'las ' : 'la ' ) . $word : $word;
		}
		$labels = isset( $tax->labels ) ? (array) $tax->labels : array();
		$word   = (string) ( $plural ? ( $labels['name'] ?? '' ) : ( $labels['singular_name'] ?? '' ) );
		$word   = '' !== $word ? $word : (string) $tax->name;
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $word, 'UTF-8' ) : strtolower( $word );
	}

	private static function type_word( $type ) {
		if ( isset( self::TYPES[ $type ] ) ) {
			return (string) preg_replace( '/^(la|el) /', '', self::TYPES[ $type ] );
		}
		$object = get_post_type_object( $type );
		$label  = is_object( $object ) && isset( $object->labels->singular_name ) ? (string) $object->labels->singular_name : (string) $type;
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $label, 'UTF-8' ) : strtolower( $label );
	}

	/** «la entrada «Título»», «el producto «Título»» o «Título» en otro tipo. */
	private static function post_phrase( $post ) {
		$title = '«' . self::clip( self::title( $post ) ) . '»';
		return isset( self::TYPES[ $post->post_type ] ) ? self::TYPES[ $post->post_type ] . ' ' . $title : $title;
	}

	private static function title( $post ) {
		return $post ? trim( wp_strip_all_tags( (string) ( $post->post_title ?? '' ) ) ) : '';
	}

	private static function user_name( $id ) {
		$user = $id > 0 ? get_userdata( $id ) : null;
		if ( ! $user ) {
			return '';
		}
		return class_exists( 'Digitalisimo_AI_Users' ) ? Digitalisimo_AI_Users::hide_emails( $user->display_name, $user ) : (string) $user->display_name;
	}

	private static function term_names( $ids ) {
		$out = array();
		foreach ( (array) $ids as $id ) {
			$term = get_term( (int) $id );
			if ( is_object( $term ) && ! is_wp_error( $term ) ) {
				$out[] = (string) $term->name;
			}
		}
		return $out;
	}

	private static function differs( array $a, array $b ) {
		$a = array_map( 'intval', $a );
		$b = array_map( 'intval', $b );
		sort( $a );
		sort( $b );
		return array_values( array_unique( $a ) ) !== array_values( array_unique( $b ) );
	}

	private static function date( $mysql ) {
		$time = strtotime( (string) $mysql );
		return $time ? gmdate( 'd/m/Y', $time ) : '';
	}

	/** Lo que escribió la persona, sin comillas alrededor ni espacios de más. */
	private static function clean( $text ) {
		$text = is_scalar( $text ) ? sanitize_text_field( (string) $text ) : '';
		$text = trim( $text, " \t«»\"“”'‘’" );
		return Digitalisimo_AI_Assistant_Tools::clip( $text, 200 );
	}

	/** Para comparar: sin acentos, sin mayúsculas, sin comillas y con espacios simples. */
	public static function norm( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		$text = function_exists( 'remove_accents' ) ? remove_accents( $text ) : $text;
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$text = str_replace( array( '«', '»', '“', '”', '"', "'", '‘', '’' ), '', $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/** Para comparar sin contar espacios, guiones ni signos: «Fútbol Americano», «futbol-americano» y «futbolamericano». */
	public static function squash( $text ) {
		return (string) preg_replace( '/[^a-z0-9\p{L}\p{N}]+/u', '', self::norm( $text ) );
	}

	private static function slug( $name ) {
		return sanitize_title( function_exists( 'remove_accents' ) ? remove_accents( (string) $name ) : (string) $name );
	}

	private static function clip( $text ) {
		return Digitalisimo_AI_Assistant_Tools::clip( Digitalisimo_AI_Assistant_Tools::visible_text( (string) $text ), 80 );
	}

	private static function join( array $parts, $glue = ' y ' ) {
		$parts = array_values( array_filter( array_map( 'strval', $parts ), 'strlen' ) );
		if ( count( $parts ) < 2 ) {
			return (string) ( $parts[0] ?? '' );
		}
		$last = array_pop( $parts );
		return implode( ', ', $parts ) . $glue . $last;
	}

	private static function ucfirst( $text ) {
		$text = (string) $text;
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $text, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $text, 1, null, 'UTF-8' ) : ucfirst( $text );
	}
}
