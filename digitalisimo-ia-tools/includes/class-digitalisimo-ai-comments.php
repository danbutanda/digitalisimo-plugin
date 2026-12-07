<?php
defined( 'ABSPATH' ) || exit;

/**
 * Los comentarios, uno por uno o varios elegidos, desde el Asistente y el MCP del sitio (pedido del dueño del
 * 2026-12-04: «el Asistente debe poder hacer todo», sin mandar a la persona a hacerlo a mano).
 *
 * La Ability `digitalisimo-ia/comments`:
 * - `search` (sólo lee, sin tarjeta): los comentarios por autor, por un pedazo del texto o por la entrada, en llano:
 *   quién, en qué entrada, el inicio del texto, su estado y su fecha (ni correos ni IP: viajan al proveedor de IA).
 * - `approve`, `unapprove`, `spam`, `unspam`, `trash`, `untrash`: el estado de los comentarios elegidos
 *   (`comment_ids` de search, o los filtros si coincide uno solo, o todos los que coinciden con `all_matching`).
 * - `reply`: responde como el usuario actual (con su nombre y su correo, como «Responder» del escritorio).
 * - `edit`: cambia el texto de un comentario.
 * - `undo`: deja todo como estaba antes de un cambio de esta herramienta (`change_id`, o el último de la persona); no
 *   pisa lo que alguien cambió después.
 *
 * Por qué aquí y no en `digitalisimo-security/comments-manage`: aquélla es la protección del sitio entero (limpieza
 * masiva con respaldo, cerrar comentarios en todo el sitio), sólo para administradores (`manage_options`) y anotada
 * como destructiva; ésta es la moderación del día a día que hace quien modera (`moderate_comments` y `edit_comment`
 * de cada comentario), con la tarjeta en llano y el deshacer del Asistente, que viven en IA Tools. Así funciona en todos
 * los sitios con el Asistente, tengan o no el plugin de Seguridad.
 *
 * Todo se resuelve ANTES de escribir (plan()), también en el permiso de la Ability: un filtro que coincide con varios,
 * algo que no existe o un permiso que falta salen como error sin tarjeta y sin tocar nada. Nunca toca notas de pedidos
 * ni tipos internos (sólo comentarios, reseñas, pingbacks y trackbacks). Con la papelera apagada en el sitio
 * (EMPTY_TRASH_DAYS en 0), «a la papelera» borraría para siempre: no se hace.
 */
final class Digitalisimo_AI_Comments {
	const NAME     = 'digitalisimo-ia/comments';
	const CHANGES  = 'digitalisimo_ai_comments_changes';
	const MAX      = 300;
	const DAYS     = 30;
	const MAX_PICK = 50;
	/** Prefijo de sus errores: los 4xx salen antes de escribir (Digitalisimo_AI_Assistant_Tools::NOT_APPLIED_PREFIXES). */
	const ERR      = 'digitalisimo_ia_comments_';
	const ACTIONS  = array( 'search', 'approve', 'unapprove', 'spam', 'unspam', 'trash', 'untrash', 'reply', 'edit', 'undo' );
	/** Los únicos tipos que toca: nunca notas de pedidos ni registros internos. */
	const TYPES    = array( 'comment', 'review', 'pingback', 'trackback' );
	/** Dónde se buscan por defecto los comentarios de cada acción (estados de WordPress). */
	const LOOK_IN  = array(
		'search'    => array( '1', '0' ),
		'approve'   => array( '0' ),
		'unapprove' => array( '1' ),
		'spam'      => array( '1', '0' ),
		'unspam'    => array( 'spam' ),
		'trash'     => array( '1', '0', 'spam' ),
		'untrash'   => array( 'trash' ),
		'reply'     => array( '1', '0' ),
		'edit'      => array( '1', '0', 'spam' ),
	);
	const STATUS_IN    = array( 'pending' => array( '0' ), 'approved' => array( '1' ), 'spam' => array( 'spam' ), 'trash' => array( 'trash' ), 'all' => array( '1', '0', 'spam', 'trash' ) );
	const STATUS_WORDS = array( '1' => 'aprobado', '0' => 'pendiente', 'spam' => 'en spam', 'trash' => 'en la papelera' );
	const QUERY_KEYS   = array( '1' => 'approve', '0' => 'hold', 'spam' => 'spam', 'trash' => 'trash' );

	private static $hooked = false;

	public static function register() {
		if ( ! self::$hooked ) {
			self::$hooked = true;
			add_filter( 'digitalisimo_ai_assistant_card', array( __CLASS__, 'card_filter' ), 10, 3 );
			add_filter( 'digitalisimo_ai_assistant_tool_kind', array( __CLASS__, 'kind' ), 10, 3 );
		}
		if ( ! function_exists( 'wp_register_ability' ) || ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::NAME ) ) ) {
			return;
		}
		wp_register_ability( self::NAME, Digitalisimo_AI_Confirm::wrap( self::NAME, self::definition() ) );
	}

	public static function definition() {
		return array(
			'label'               => 'Comentarios de tu sitio',
			'description'         => 'Los comentarios y reseñas del sitio, uno por uno o varios elegidos. action search sólo busca (no cambia nada): por autor (author), por un pedazo del texto (contains) o por la entrada (post, su título), en status pending, approved, spam, trash o all (por defecto, aprobados y pendientes); devuelve quién, en qué entrada, el inicio del texto y su comment_id. Luego: approve (aprobar), unapprove (desaprobar: queda pendiente), spam (marcar como spam), unspam (quitar el spam: vuelve a como estaba), trash (a la papelera), untrash (sacar de la papelera), reply (responder como la persona, con content) o edit (cambiar el texto, con content). Elige los comentarios con comment_ids (de search) o con los mismos filtros; si los filtros coinciden con varios, no cambia nada y dice cuáles: pregunta cuál, o usa all_matching true si la persona dijo «todos» (hasta ' . self::MAX_PICK . '). Todo cambio lo confirma la persona en pantalla y se puede deshacer con action undo (change_id, o el último de la persona). Para limpiar spam masivo de todo el sitio está la protección de comentarios.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'       => array( 'type' => 'string', 'enum' => self::ACTIONS ),
					'comment_ids'  => array( 'type' => 'array', 'maxItems' => self::MAX_PICK, 'items' => array( 'type' => 'integer', 'minimum' => 1 ), 'description' => 'Los comentarios elegidos (los números que da search).' ),
					'author'       => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Nombre de quien comentó.' ),
					'contains'     => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Un pedazo de lo que dice el comentario.' ),
					'post'         => array( 'type' => 'string', 'maxLength' => 300, 'description' => 'Título de la entrada, página o producto donde está.' ),
					'status'       => array( 'type' => 'string', 'enum' => array( 'pending', 'approved', 'spam', 'trash', 'all' ) ),
					'all_matching' => array( 'type' => 'boolean', 'description' => 'Todos los que coinciden con los filtros (sólo si la persona lo dijo).' ),
					'content'      => array( 'type' => 'string', 'maxLength' => 5000, 'description' => 'El texto de la respuesta (reply) o el texto nuevo (edit).' ),
					'change_id'    => array( 'type' => 'string', 'maxLength' => 32, 'description' => 'El cambio a deshacer.' ),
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

	/** Buscar: quien modera. Cambiar o deshacer: el plan completo, con el permiso de cada comentario. */
	public static function permission( $input = null ) {
		if ( ! is_user_logged_in() || ! current_user_can( 'moderate_comments' ) ) {
			return false;
		}
		$input  = is_array( $input ) ? $input : array();
		$action = (string) ( $input['action'] ?? '' );
		if ( 'search' === $action ) {
			return true;
		}
		$plan = 'undo' === $action ? self::undo_plan( $input ) : self::plan( $input );
		return is_wp_error( $plan ) ? $plan : true;
	}

	public static function execute( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
		$action = (string) ( $input['action'] ?? '' );
		if ( 'search' === $action ) {
			return self::search( $input );
		}
		if ( 'undo' === $action ) {
			$plan = self::undo_plan( $input );
			return is_wp_error( $plan ) ? $plan : self::apply_undo( $plan );
		}
		$plan = self::plan( $input );
		return is_wp_error( $plan ) ? $plan : ( isset( $plan['nothing'] ) ? self::unchanged( $plan ) : self::apply( $plan ) );
	}

	/**
	 * «Ya está así» no es una falla (como en post-terms): el plan lo marca con `nothing` y la herramienta responde bien,
	 * con `sin_cambios`, sin tocar nada. En el Asistente corre como lectura (kind()): ni tarjeta ni cambio.
	 */
	private static function nothing( $message ) {
		return array( 'nothing' => (string) $message );
	}

	private static function unchanged( array $plan ) {
		return array( 'ok' => true, 'sin_cambios' => true, 'mensaje' => $plan['nothing'] . ' No se cambió nada.' );
	}

	/** Filtro `digitalisimo_ai_assistant_tool_kind`: lo que ya está así corre como lectura. */
	public static function kind( $kind, $name = '', $input = null ) {
		$action = is_array( $input ) ? (string) ( $input['action'] ?? '' ) : '';
		if ( self::NAME !== $name || in_array( $action, array( '', 'search', 'undo' ), true ) || ! is_user_logged_in() || ! current_user_can( 'moderate_comments' ) ) {
			return $kind;
		}
		$plan = self::plan( $input );
		return is_array( $plan ) && isset( $plan['nothing'] ) ? 'read' : $kind;
	}

	/* ------------------------------------------------------------------ */
	/* Buscar.                                                              */
	/* ------------------------------------------------------------------ */

	private static function search( array $input ) {
		$found = self::find( $input, 'search' );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$out = array( 'comentarios' => array(), 'total' => count( $found ) );
		foreach ( array_slice( $found, 0, 20 ) as $comment ) {
			$out['comentarios'][] = array(
				'comment_id' => (int) $comment->comment_ID,
				'autor'      => self::who( $comment ),
				'entrada'    => self::post_title( $comment ),
				'tipo'       => 'review' === $comment->comment_type ? 'reseña' : 'comentario',
				'estado'     => self::STATUS_WORDS[ (string) $comment->comment_approved ] ?? (string) $comment->comment_approved,
				'fecha'      => self::date( $comment->comment_date ?? '' ),
				'inicio'     => self::start( $comment->comment_content, 140 ),
				'es_respuesta' => ! empty( $comment->comment_parent ),
			);
		}
		if ( ! $found ) {
			$out['nota'] = 'No hay comentarios que coincidan.';
		}
		$last = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$out['ultimo_cambio'] = array( 'change_id' => $last['id'] );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Encontrar los comentarios (sin escribir nada).                       */
	/* ------------------------------------------------------------------ */

	/** @return array|WP_Error Los comentarios que coinciden y esta persona puede moderar, del más nuevo al más viejo. */
	private static function find( array $input, $action, $any_user = false ) {
		$statuses = self::LOOK_IN[ $action ] ?? array( '1', '0' );
		$wanted   = (string) ( $input['status'] ?? '' );
		if ( isset( self::STATUS_IN[ $wanted ] ) ) {
			$statuses = self::STATUS_IN[ $wanted ];
		}
		$args = array( 'status' => array_map( function ( $s ) { return self::QUERY_KEYS[ $s ]; }, $statuses ), 'type__in' => self::TYPES, 'number' => 500, 'orderby' => 'comment_date_gmt', 'order' => 'DESC' );
		$post = self::clean( $input['post'] ?? '' );
		if ( '' !== $post ) {
			$ids = self::posts_named( $post );
			if ( ! $ids ) {
				return self::error( 'post_not_found', 'No encontré ninguna entrada, página o producto que se llame «' . self::clip( $post ) . '».' );
			}
			$args['post__in'] = $ids;
		}
		$contains = self::clean( $input['contains'] ?? '' );
		if ( '' !== $contains ) {
			$args['search'] = $contains;
		}
		$list   = get_comments( $args );
		$author = self::norm( self::clean( $input['author'] ?? '' ) );
		$text   = self::norm( $contains );
		$out    = array();
		foreach ( is_array( $list ) ? $list : array() as $comment ) {
			if ( ! self::usable( $comment, $statuses, $any_user ) ) {
				continue;
			}
			if ( '' !== $author && false === strpos( self::norm( $comment->comment_author ), $author ) ) {
				continue;
			}
			if ( '' !== $text && false === strpos( self::norm( wp_strip_all_tags( (string) $comment->comment_content ) ), $text ) ) {
				continue;
			}
			$out[] = $comment;
		}
		return $out;
	}

	/** ¿Es un comentario de verdad (no una nota de pedido), en esos estados, y lo puede tocar esta persona? */
	private static function usable( $comment, array $statuses, $any_user = false ) {
		if ( ! is_object( $comment ) || ! in_array( '' === (string) $comment->comment_type ? 'comment' : (string) $comment->comment_type, self::TYPES, true ) ) {
			return false;
		}
		return in_array( (string) $comment->comment_approved, $statuses, true ) && ( $any_user || current_user_can( 'edit_comment', (int) $comment->comment_ID ) );
	}

	/** Las entradas (de cualquier tipo público) cuyo título es o contiene ese texto: exactas primero. */
	private static function posts_named( $title ) {
		$key   = self::norm( $title );
		$posts = get_posts( array( 'post_type' => 'any', 'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ), 's' => $title, 'posts_per_page' => 50, 'no_found_rows' => true ) );
		$exact = array();
		$like  = array();
		foreach ( is_array( $posts ) ? $posts : array() as $post ) {
			$have = self::norm( wp_strip_all_tags( (string) ( $post->post_title ?? '' ) ) );
			if ( $have === $key ) {
				$exact[] = (int) $post->ID;
			} elseif ( '' !== $have && false !== strpos( $have, $key ) ) {
				$like[] = (int) $post->ID;
			}
		}
		return array_slice( $exact ? $exact : $like, 0, 20 );
	}

	/**
	 * El plan de un cambio: `action`, `comments` (los elegidos), `content`. Un filtro que coincide con varios (sin
	 * all_matching), uno que ya está así o uno que no se puede tocar salen aquí, antes de cualquier tarjeta.
	 *
	 * @return array|WP_Error
	 */
	public static function plan( array $input ) {
		$action = (string) ( $input['action'] ?? '' );
		if ( ! in_array( $action, self::ACTIONS, true ) || 'search' === $action || 'undo' === $action ) {
			return self::error( 'action', 'Esa acción no existe: usa search, approve, unapprove, spam, unspam, trash, untrash, reply, edit o undo.' );
		}
		if ( 'trash' === $action && ! self::trash_on() ) {
			return new WP_Error( self::ERR . 'trash_off', 'Tu sitio tiene la papelera de comentarios apagada: mandarlo ahí lo borraría para siempre. Puedo marcarlo como spam o desaprobarlo, y eso sí se puede deshacer.', array( 'status' => 400, 'digitalisimo_setting' => true ) );
		}
		$one = in_array( $action, array( 'reply', 'edit' ), true );
		$ids = array_values( array_unique( array_filter( array_map( 'intval', is_array( $input['comment_ids'] ?? null ) ? $input['comment_ids'] : array() ) ) ) );
		if ( $ids ) {
			if ( count( $ids ) > self::MAX_PICK ) {
				return self::error( 'too_many', 'Son demasiados de una vez: hasta ' . self::MAX_PICK . ' comentarios.' );
			}
			$picked = array();
			foreach ( $ids as $id ) {
				$comment = get_comment( $id );
				if ( ! is_object( $comment ) || ! self::usable( $comment, array( '1', '0', 'spam', 'trash' ) ) ) {
					return ! is_object( $comment ) || current_user_can( 'edit_comment', $id ) ? self::error( 'not_found', 'Uno de los comentarios que elegiste ya no existe.' ) : self::error( 'comment_forbidden', 'Tu usuario no puede moderar uno de esos comentarios.', 403 );
				}
				$picked[] = $comment;
			}
		} else {
			if ( '' === self::clean( $input['author'] ?? '' ) && '' === self::clean( $input['contains'] ?? '' ) && '' === self::clean( $input['post'] ?? '' ) ) {
				return self::error( 'missing', 'Falta decir qué comentario: de quién es, un pedazo de lo que dice o en qué entrada está.' );
			}
			$picked = self::find( $input, $action );
			if ( is_wp_error( $picked ) ) {
				return $picked;
			}
			if ( ! $picked ) {
				$theirs = self::find( $input, $action, true );
				if ( is_array( $theirs ) && $theirs ) {
					return self::error( 'comment_forbidden', 'Tu usuario no puede moderar ' . ( 1 === count( $theirs ) ? 'ese comentario' : 'esos comentarios' ) . ' (eso lo puede hacer quien edita esas entradas o administra el sitio).', 403 );
				}
				return self::error( 'not_found', 'No encontré ningún comentario ' . self::looked_in( $action, $input ) . 'que coincida' . self::filters_phrase( $input ) . '.' );
			}
			if ( count( $picked ) > 1 && ( $one || empty( $input['all_matching'] ) ) ) {
				$list = array();
				foreach ( array_slice( $picked, 0, 6 ) as $comment ) {
					$list[] = self::describe( $comment, true );
				}
				// La pregunta va primero: el detalle se corta a unos 400 caracteres.
				return self::error( 'ambiguous', 'Hace falta saber cuál es' . ( $one ? '' : ', o si son todos' ) . ': hay ' . count( $picked ) . ' comentarios que coinciden: ' . self::join( $list ) . ( count( $picked ) > 6 ? ' y otros' : '' ) . '.' );
			}
			if ( count( $picked ) > self::MAX_PICK ) {
				return self::error( 'too_many', 'Son ' . count( $picked ) . ' comentarios: de una vez se pueden hasta ' . self::MAX_PICK . '. Para limpiar mucho spam está la protección de comentarios.' );
			}
		}
		if ( $one && count( $picked ) > 1 ) {
			return self::error( 'one_only', 'Para responder o corregir, elige un solo comentario.' );
		}
		$plan = array( 'action' => $action, 'comments' => $picked, 'content' => '' );
		if ( $one ) {
			$content = trim( (string) wp_kses_post( (string) ( $input['content'] ?? '' ) ) );
			if ( '' === trim( wp_strip_all_tags( $content ) ) ) {
				return self::error( 'missing_content', 'reply' === $action ? 'Falta el texto de la respuesta.' : 'Falta el texto nuevo del comentario.' );
			}
			if ( 'reply' === $action && in_array( (string) $picked[0]->comment_approved, array( 'spam', 'trash' ), true ) ) {
				return self::error( 'reply_hidden', 'Ese comentario está ' . self::STATUS_WORDS[ (string) $picked[0]->comment_approved ] . ': primero hay que sacarlo de ahí para responderle.' );
			}
			if ( 'edit' === $action && $content === (string) $picked[0]->comment_content ) {
				return self::nothing( 'Ese comentario ya dice eso: no hay nada que cambiar.' );
			}
			$plan['content'] = $content;
			return $plan;
		}
		$target = self::target( $action );
		$keep   = array();
		foreach ( $picked as $comment ) {
			$now = (string) $comment->comment_approved;
			$ok  = null === $target ? ( 'unspam' === $action ? 'spam' === $now : 'trash' === $now ) : $now !== $target;
			if ( $ok ) {
				$keep[] = $comment;
			}
		}
		if ( ! $keep ) {
			return self::nothing( 1 === count( $picked ) ? 'Ese comentario ya está así: no hay nada que cambiar.' : 'Esos comentarios ya están así: no hay nada que cambiar.' );
		}
		$plan['comments'] = $keep;
		return $plan;
	}

	/** El estado al que lleva cada acción; null en quitar spam y sacar de la papelera (vuelven a como estaban). */
	private static function target( $action ) {
		$map = array( 'approve' => '1', 'unapprove' => '0', 'spam' => 'spam', 'trash' => 'trash' );
		return $map[ $action ] ?? null;
	}

	private static function trash_on() {
		return ! defined( 'EMPTY_TRASH_DAYS' ) || (int) EMPTY_TRASH_DAYS > 0;
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar y deshacer.                                                  */
	/* ------------------------------------------------------------------ */

	private static function apply( array $plan ) {
		$action = $plan['action'];
		$entry  = array( 'id' => self::new_id(), 'time' => time(), 'user' => (int) get_current_user_id(), 'op' => $action, 'items' => array(), 'undone' => 0 );
		if ( 'reply' === $action ) {
			$parent = $plan['comments'][0];
			$user   = wp_get_current_user();
			$data   = array(
				'comment_post_ID'      => (int) $parent->comment_post_ID,
				'comment_parent'       => (int) $parent->comment_ID,
				'user_id'              => (int) get_current_user_id(),
				'comment_author'       => (string) ( $user->display_name ?? '' ),
				'comment_author_email' => (string) ( $user->user_email ?? '' ),
				'comment_author_url'   => (string) ( $user->user_url ?? '' ),
				'comment_content'      => $plan['content'],
				'comment_type'         => 'comment',
			);
			$id = wp_new_comment( wp_slash( $data ), true );
			if ( is_wp_error( $id ) || ! $id ) {
				$why = is_wp_error( $id ) && 'comment_duplicate' === $id->get_error_code() ? ' Ya hay una respuesta igual.' : '';
				// wp_new_comment() se niega antes de guardar (repetida, demasiado seguido, datos que faltan).
				return self::error( 'reply_failed', 'No pude publicar la respuesta.' . $why . ' No cambié nada.' );
			}
			$made             = get_comment( (int) $id );
			$entry['items'][] = array( 'id' => (int) $id, 'parent' => (int) $parent->comment_ID, 'content' => (string) ( $made ? $made->comment_content : $plan['content'] ) );
			self::add( $entry );
			return array( 'ok' => true, 'change_id' => $entry['id'], 'respuesta' => self::start( $plan['content'], 140 ), 'estado' => $made ? ( self::STATUS_WORDS[ (string) $made->comment_approved ] ?? '' ) : '', 'nota' => 'Se puede deshacer con action undo y este change_id.' );
		}
		if ( 'edit' === $action ) {
			$comment = $plan['comments'][0];
			$done    = wp_update_comment( wp_slash( array( 'comment_ID' => (int) $comment->comment_ID, 'comment_content' => $plan['content'] ) ), true );
			if ( is_wp_error( $done ) || false === $done ) {
				return self::error( 'edit_failed', 'No pude cambiar el texto. No cambié nada.', 500 );
			}
			$now              = get_comment( (int) $comment->comment_ID );
			$entry['items'][] = array( 'id' => (int) $comment->comment_ID, 'before' => (string) $comment->comment_content, 'after' => (string) ( $now ? $now->comment_content : $plan['content'] ) );
			self::add( $entry );
			return array( 'ok' => true, 'change_id' => $entry['id'], 'nota' => 'Se puede deshacer con action undo y este change_id.' );
		}
		foreach ( $plan['comments'] as $comment ) {
			$id     = (int) $comment->comment_ID;
			$before = (string) $comment->comment_approved;
			// De dónde venía uno que está en spam o en la papelera: al deshacer, sacarlo después lo deja como antes.
			$origin = in_array( $before, array( 'spam', 'trash' ), true ) ? (string) get_comment_meta( $id, '_wp_trash_meta_status', true ) : '';
			if ( 'unspam' === $action ) {
				wp_unspam_comment( $id );
			} elseif ( 'untrash' === $action ) {
				wp_untrash_comment( $id );
			} else {
				self::set_status( $id, self::target( $action ) );
			}
			$now   = get_comment( $id );
			$after = $now ? (string) $now->comment_approved : '';
			if ( $after === $before ) {
				if ( $entry['items'] ) {
					self::add( $entry );
					return self::error( 'partial', 'No pude terminar: ' . count( $entry['items'] ) . ' sí cambiaron y los demás no. Se puede deshacer.', 500 );
				}
				return self::error( 'status_failed', 'No pude cambiar ese comentario. No cambié nada.', 500 );
			}
			$entry['items'][] = array( 'id' => $id, 'before' => $before, 'after' => $after, 'origin' => $origin );
		}
		self::add( $entry );
		return array( 'ok' => true, 'change_id' => $entry['id'], 'cambiados' => count( $entry['items'] ), 'nota' => 'Se puede deshacer con action undo y este change_id.' );
	}

	/**
	 * Lleva un comentario a un estado con las funciones de WordPress (que guardan de dónde venía): primero lo saca de la
	 * papelera o del spam, y luego aprueba, deja pendiente, marca como spam o manda a la papelera.
	 */
	private static function set_status( $id, $target ) {
		$now = self::status( $id );
		if ( $now === $target ) {
			return true;
		}
		if ( 'trash' === $now ) {
			wp_untrash_comment( $id );
			$now = self::status( $id );
		}
		if ( $now !== $target && 'spam' === $now ) {
			wp_unspam_comment( $id );
			$now = self::status( $id );
		}
		if ( $now === $target ) {
			return true;
		}
		if ( 'spam' === $target ) {
			wp_spam_comment( $id );
		} elseif ( 'trash' === $target ) {
			if ( ! self::trash_on() ) {
				return false;
			}
			wp_trash_comment( $id );
		} else {
			wp_set_comment_status( $id, '1' === $target ? 'approve' : 'hold' );
		}
		return self::status( $id ) === $target;
	}

	private static function status( $id ) {
		$comment = get_comment( (int) $id );
		return $comment ? (string) $comment->comment_approved : '';
	}

	public static function undo_plan( array $input ) {
		$id    = trim( (string) ( $input['change_id'] ?? '' ) );
		$entry = '' !== $id ? self::get( $id ) : self::last_change( (int) get_current_user_id() );
		if ( ! $entry ) {
			return self::error( 'no_change', '' !== $id ? 'No encontré ese cambio para deshacerlo (se guardan los de los últimos ' . self::DAYS . ' días).' : 'No encontré ningún cambio tuyo en los comentarios para deshacer.' );
		}
		if ( ! empty( $entry['undone'] ) ) {
			return self::error( 'already_undone', 'Ese cambio ya se deshizo.' );
		}
		$changed = 0;
		$items   = array();
		foreach ( (array) $entry['items'] as $item ) {
			$comment = get_comment( (int) $item['id'] );
			if ( ! $comment ) {
				++$changed;
				continue;
			}
			if ( ! current_user_can( 'edit_comment', (int) $item['id'] ) ) {
				return self::error( 'comment_forbidden', 'Tu usuario no puede moderar uno de esos comentarios.', 403 );
			}
			if ( 'reply' === $entry['op'] ) {
				$kids = get_comments( array( 'parent' => (int) $item['id'], 'count' => true, 'status' => array( 'all', 'spam', 'trash' ) ) );
				if ( (string) $comment->comment_content !== (string) $item['content'] || $kids ) {
					++$changed;
				}
			} elseif ( 'edit' === $entry['op'] ) {
				if ( (string) $comment->comment_content !== (string) $item['after'] ) {
					++$changed;
				}
			} elseif ( (string) $comment->comment_approved === (string) $item['before'] && ! empty( $entry['undoing'] ) ) {
				continue; // Ya regresado en un intento anterior que se cortó.
			} elseif ( (string) $comment->comment_approved !== (string) $item['after'] ) {
				++$changed;
			}
			$items[] = array( 'item' => $item, 'comment' => $comment );
		}
		if ( $changed ) {
			if ( 'reply' === $entry['op'] ) {
				return self::error( 'changed_since', 'Después de esa respuesta alguien la cambió, le respondió o la borró: no la quito para no perder eso.', 409 );
			}
			return self::error( 'changed_since', 'Después de ese cambio alguien ' . ( 1 === $changed ? 'cambió uno de esos comentarios' : 'cambió ' . $changed . ' de esos comentarios' ) . ': no lo deshago para no pisar ese cambio.', 409 );
		}
		if ( 'trash' !== $entry['op'] && 'reply' !== $entry['op'] && 'edit' !== $entry['op'] ) {
			foreach ( $items as $row ) {
				if ( 'trash' === (string) $row['item']['before'] && ! self::trash_on() ) {
					return new WP_Error( self::ERR . 'trash_off', 'Tu sitio tiene la papelera de comentarios apagada: regresarlos ahí los borraría para siempre.', array( 'status' => 400, 'digitalisimo_setting' => true ) );
				}
			}
		}
		return array( 'entry' => $entry, 'items' => $items );
	}

	private static function apply_undo( array $plan ) {
		$entry = $plan['entry'];
		self::set_entry( (string) $entry['id'], array( 'undoing' => 1 ) );
		foreach ( $plan['items'] as $row ) {
			$item = $row['item'];
			if ( 'reply' === $entry['op'] ) {
				if ( ! wp_delete_comment( (int) $item['id'], true ) ) {
					return self::error( 'undo_failed', 'No pude quitar la respuesta. No cambié nada.', 500 );
				}
			} elseif ( 'edit' === $entry['op'] ) {
				$done = wp_update_comment( wp_slash( array( 'comment_ID' => (int) $item['id'], 'comment_content' => (string) $item['before'] ) ), true );
				if ( is_wp_error( $done ) || false === $done ) {
					return self::error( 'undo_failed', 'No pude regresar el texto. No cambié nada.', 500 );
				}
			} else {
				if ( ! self::set_status( (int) $item['id'], (string) $item['before'] ) ) {
					return self::error( 'undo_failed', 'No pude regresar todos los comentarios como estaban. Se puede volver a intentar.', 500 );
				}
				if ( '' !== (string) ( $item['origin'] ?? '' ) && function_exists( 'update_comment_meta' ) ) {
					update_comment_meta( (int) $item['id'], '_wp_trash_meta_status', (string) $item['origin'] );
				}
			}
		}
		self::mark_undone( (string) $entry['id'] );
		return array( 'ok' => true, 'regresados' => count( $plan['items'] ) );
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta del Asistente, en llano.                                  */
	/* ------------------------------------------------------------------ */

	/** Filtro `digitalisimo_ai_assistant_card`: la tarjeta de esta herramienta (las demás, como venían). */
	public static function card_filter( $card, $name = '', $input = array() ) {
		if ( self::NAME !== $name ) {
			return $card;
		}
		$mine = self::card( is_array( $input ) ? $input : array() );
		return is_array( $mine ) ? $mine : $card;
	}

	/** @return array|null `text` y `undo`. */
	public static function card( array $input ) {
		$action = (string) ( $input['action'] ?? '' );
		if ( 'undo' === $action ) {
			return self::undo_card( $input );
		}
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		if ( isset( $plan['nothing'] ) ) {
			return array( 'text' => $plan['nothing'], 'undo' => false );
		}
		$list = $plan['comments'];
		$one  = 1 === count( $list );
		$them = $one ? self::describe( $list[0] ) : self::many( $list );
		switch ( $action ) {
			case 'approve':
				$text = 'Voy a aprobar ' . $them . '. ' . ( $one ? 'Se verá' : 'Se verán' ) . ' en tu sitio enseguida.';
				break;
			case 'unapprove':
				$text = 'Voy a desaprobar ' . $them . ': ' . ( $one ? 'deja de verse en tu sitio y queda pendiente' : 'dejan de verse en tu sitio y quedan pendientes' ) . '.';
				break;
			case 'spam':
				$text = 'Voy a marcar como spam ' . $them . ': ' . ( $one ? 'deja' : 'dejan' ) . ' de verse en tu sitio.';
				if ( defined( 'AKISMET_VERSION' ) ) {
					// La protección antispam borra sola el spam viejo: deshacer sólo se puede mientras siga ahí.
					$text .= ' Tu protección contra spam borra sola el spam de hace unos días: si quieres regresarlo, hazlo pronto.';
				}
				break;
			case 'unspam':
				$text = 'Voy a quitar de spam ' . $them . ': ' . ( $one ? 'vuelve' : 'vuelven' ) . ' a como estaba' . ( $one ? '' : 'n' ) . ' antes.';
				break;
			case 'trash':
				$days = defined( 'EMPTY_TRASH_DAYS' ) ? (int) EMPTY_TRASH_DAYS : 30;
				$text = 'Voy a mandar a la papelera ' . $them . '. La papelera se vacía sola a los ' . $days . ' días; antes de eso se puede sacar.';
				break;
			case 'untrash':
				$text = 'Voy a sacar de la papelera ' . $them . ': ' . ( $one ? 'vuelve' : 'vuelven' ) . ' a como estaba' . ( $one ? '' : 'n' ) . ' antes.';
				break;
			case 'reply':
				$user = wp_get_current_user();
				$text = 'Voy a responder como ' . self::clip( (string) ( $user->display_name ?? '' ) ) . ' a ' . $them . ', con: «' . self::start( $plan['content'], 300 ) . '».';
				$text .= '0' === (string) $list[0]->comment_approved ? ' Ese comentario todavía no está aprobado: tu respuesta se verá cuando lo apruebes.' : ' Se publica enseguida.';
				break;
			case 'edit':
				$text = 'Voy a cambiar el texto de ' . $them . '. Quedará así: «' . self::start( $plan['content'], 300 ) . '».';
				break;
			default:
				return null;
		}
		return array( 'text' => self::contract( $text ), 'undo' => true );
	}

	/** «a el comentario» → «al comentario», «de el» → «del». */
	private static function contract( $text ) {
		return str_replace( array( ' a el ', ' de el ' ), array( ' al ', ' del ' ), (string) $text );
	}

	private static function undo_card( array $input ) {
		$plan = self::undo_plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		$op   = (string) $plan['entry']['op'];
		$list = array_column( $plan['items'], 'comment' );
		if ( 'reply' === $op ) {
			$parent = get_comment( (int) $plan['items'][0]['item']['parent'] );
			return array( 'text' => self::contract( 'Voy a borrar la respuesta que dejé' . ( $parent ? ' a ' . self::describe( $parent ) : '' ) . ': «' . self::start( $list[0]->comment_content, 140 ) . '».' ), 'undo' => false );
		}
		if ( 'edit' === $op ) {
			return array( 'text' => self::contract( 'Voy a regresar el texto de ' . self::describe( $list[0] ) . ' a como estaba: «' . self::start( $plan['items'][0]['item']['before'], 300 ) . '».' ), 'undo' => false );
		}
		if ( ! $list ) {
			return array( 'text' => 'Voy a terminar de deshacer ese cambio: los comentarios ya están como estaban.', 'undo' => false );
		}
		$one  = 1 === count( $list );
		$them = $one ? self::describe( $list[0] ) : self::many( $list );
		$back = array();
		foreach ( $plan['items'] as $row ) {
			$back[ self::STATUS_WORDS[ (string) $row['item']['before'] ] ?? '' ] = true;
		}
		$back = array_values( array_filter( array_keys( $back ) ) );
		return array( 'text' => self::contract( 'Voy a dejar como estaba' . ( $one ? ' ' : 'n ' ) . $them . ( 1 === count( $back ) ? ': ' . ( $one ? 'vuelve a quedar ' : 'vuelven a quedar ' ) . $back[0] : '' ) . '.' ), 'undo' => false );
	}

	/** «el comentario de Juan Pérez en la entrada «X» («Hola, me encantó…»)». */
	private static function describe( $comment, $with_date = false ) {
		$review = 'review' === (string) $comment->comment_type;
		$post   = get_post( (int) $comment->comment_post_ID );
		$where  = $post ? ' en ' . self::post_phrase( $post ) : '';
		$date   = $with_date && ! empty( $comment->comment_date ) ? ', del ' . self::date( $comment->comment_date ) : '';
		return ( $review ? 'la reseña de ' : 'el comentario de ' ) . self::who( $comment ) . $where . ' («' . self::start( $comment->comment_content, 60 ) . '»' . $date . ')';
	}

	/** «3 comentarios: el de Juan en «X» («…»), el de Ana… y 2 más». */
	private static function many( array $list ) {
		$parts = array();
		foreach ( array_slice( $list, 0, 5 ) as $comment ) {
			$parts[] = preg_replace( '/^(el comentario|la reseña) de /u', 'el de ', self::describe( $comment ) );
		}
		$more = count( $list ) - count( $parts );
		return count( $list ) . ' comentarios: ' . self::join( $more ? array_merge( $parts, array( $more . ' más' ) ) : $parts );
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
					return is_array( $row ) && isset( $row['id'], $row['op'], $row['items'] ) && (int) ( $row['time'] ?? 0 ) >= $cutoff;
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

	public static function last_change( $user ) {
		foreach ( array_reverse( self::entries() ) as $row ) {
			if ( (int) $row['user'] === (int) $user && empty( $row['undone'] ) ) {
				return $row;
			}
		}
		return null;
	}

	private static function add( array $entry ) {
		$rows   = self::entries();
		$rows[] = $entry;
		update_option( self::CHANGES, array_slice( $rows, - self::MAX ), false );
	}

	private static function set_entry( $id, array $fields ) {
		$rows = self::entries();
		foreach ( $rows as $i => $row ) {
			if ( (string) $row['id'] === (string) $id ) {
				$rows[ $i ] = array_merge( $row, $fields );
			}
		}
		update_option( self::CHANGES, $rows, false );
	}

	private static function mark_undone( $id ) {
		$rows = self::entries();
		foreach ( $rows as $i => $row ) {
			if ( (string) $row['id'] === (string) $id ) {
				$rows[ $i ]['undone'] = time();
			}
		}
		update_option( self::CHANGES, $rows, false );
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

	private static function who( $comment ) {
		$name = trim( wp_strip_all_tags( (string) ( $comment->comment_author ?? '' ) ) );
		return '' !== $name ? self::clip( $name ) : 'alguien sin nombre';
	}

	private static function post_title( $comment ) {
		$post = get_post( (int) $comment->comment_post_ID );
		return $post ? trim( wp_strip_all_tags( (string) ( $post->post_title ?? '' ) ) ) : '';
	}

	/** «la entrada «X»», «la página «X»», «el producto «X»». */
	private static function post_phrase( $post ) {
		$types = array( 'post' => 'la entrada', 'page' => 'la página', 'product' => 'el producto' );
		$title = '«' . self::clip( trim( wp_strip_all_tags( (string) ( $post->post_title ?? '' ) ) ) ) . '»';
		return isset( $types[ $post->post_type ] ) ? $types[ $post->post_type ] . ' ' . $title : $title;
	}

	/** El inicio del texto, sin etiquetas ni saltos, con «…» si sigue. */
	private static function start( $text, $max ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) ) ) );
		$cut  = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max, 'UTF-8' ) : substr( $text, 0, $max );
		$cut  = Digitalisimo_AI_Assistant_Tools::visible_text( $cut );
		return $cut . ( strlen( $cut ) < strlen( $text ) ? '…' : '' );
	}

	/** «pendiente », «aprobado »… para el mensaje de «no encontré». */
	private static function looked_in( $action, array $input ) {
		$statuses = isset( self::STATUS_IN[ (string) ( $input['status'] ?? '' ) ] ) ? self::STATUS_IN[ (string) $input['status'] ] : ( self::LOOK_IN[ $action ] ?? array() );
		return 1 === count( $statuses ) ? self::STATUS_WORDS[ $statuses[0] ] . ' ' : '';
	}

	private static function filters_phrase( array $input ) {
		$parts = array();
		if ( '' !== self::clean( $input['author'] ?? '' ) ) {
			$parts[] = 'de «' . self::clip( self::clean( $input['author'] ) ) . '»';
		}
		if ( '' !== self::clean( $input['contains'] ?? '' ) ) {
			$parts[] = 'que diga «' . self::clip( self::clean( $input['contains'] ) ) . '»';
		}
		if ( '' !== self::clean( $input['post'] ?? '' ) ) {
			$parts[] = 'en «' . self::clip( self::clean( $input['post'] ) ) . '»';
		}
		return $parts ? ' (' . self::join( $parts ) . ')' : '';
	}

	private static function date( $mysql ) {
		$time = strtotime( (string) $mysql );
		return $time ? gmdate( 'd/m/Y', $time ) : '';
	}

	private static function clean( $text ) {
		$text = is_scalar( $text ) ? sanitize_text_field( (string) $text ) : '';
		$text = trim( $text, " \t«»\"“”'‘’" );
		return Digitalisimo_AI_Assistant_Tools::clip( $text, 200 );
	}

	/** Para comparar: sin acentos, sin mayúsculas, sin comillas y con espacios simples. */
	private static function norm( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		$text = function_exists( 'remove_accents' ) ? remove_accents( $text ) : $text;
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$text = str_replace( array( '«', '»', '“', '”', '"', "'", '‘', '’' ), '', $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	private static function clip( $text ) {
		return Digitalisimo_AI_Assistant_Tools::clip( Digitalisimo_AI_Assistant_Tools::visible_text( (string) $text ), 80 );
	}

	private static function join( array $parts ) {
		$parts = array_values( array_filter( array_map( 'strval', $parts ), 'strlen' ) );
		if ( count( $parts ) < 2 ) {
			return (string) ( $parts[0] ?? '' );
		}
		$last = array_pop( $parts );
		return implode( ', ', $parts ) . ' y ' . $last;
	}
}
