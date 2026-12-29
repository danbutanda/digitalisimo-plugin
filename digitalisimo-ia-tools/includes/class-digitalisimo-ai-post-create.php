<?php
defined( 'ABSPATH' ) || exit;

/**
 * Las notas del blog (entradas) que escribe el Asistente (conversaciones reales del 2026-12-07: una nota se armaba con
 * create-page y bloques del constructor aunque el sitio publica sus entradas con el editor clásico). La Ability
 * `digitalisimo-ia/post-create`, para el Asistente y para el MCP del sitio:
 *
 * - Crea la entrada SIEMPRE en borrador, con su texto en HTML (pasado por wp_kses_post(): lo que el editor de una entrada
 *   admite), su extracto, su imagen principal (de la biblioteca, por título, archivo o `image_id`), su categoría, sus
 *   etiquetas y su autor (estos tres con Digitalisimo_AI_Post_Terms: los mismos permisos, nombres sin acentos y la
 *   categoría o etiqueta que falta, si la persona puede crearla).
 * - Con el formato de las ya publicadas del sitio: la entrada de referencia (`like`, o la última publicada). Si es del
 *   editor clásico o de bloques, la nota va en el contenido (el editor de bloques la abre como bloque clásico); si es
 *   del constructor con un solo editor de texto, la nota sale igual (la misma estructura, con ids nuevos, y el texto en
 *   ese editor), con sus ajustes y su plantilla. Una de diseño más complejo no se copia: la nota va en el contenido.
 * - `post_id`: reescribe un borrador de nota (nunca algo publicado).
 * - En el Asistente es un creador de borradores (DRAFT_CREATORS, por filtro): crear corre sin tarjeta; reescribir un
 *   borrador suyo sin tocar a mano, también (y se deshace con post-manage); otro borrador, con tarjeta.
 */
final class Digitalisimo_AI_Post_Create {
	const NAME = 'digitalisimo-ia/post-create';
	/** Prefijo de sus errores: los 4xx salen antes de escribir (Digitalisimo_AI_Assistant_Tools::NOT_APPLIED_PREFIXES). */
	const ERR  = 'digitalisimo_ia_post_create_';
	/** Cuántas entradas publicadas se revisan para encontrar la de referencia por título. */
	const SCAN = 50;
	/** Lo que se copia de una entrada del constructor (además de su diseño). */
	const BUILDER_COPY = array( '_elementor_edit_mode', '_elementor_template_type', '_elementor_version', '_elementor_page_settings' );

	/** @var bool Los filtros ya están puestos. */
	private static $hooked = false;

	public static function init() {
		if ( self::$hooked || ! function_exists( 'add_filter' ) ) {
			return;
		}
		self::$hooked = true;
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
		add_filter( 'elementor/mcp/server/tools', array( __CLASS__, 'server_tools' ) );
		add_filter( 'digitalisimo_ai_assistant_card', array( __CLASS__, 'card_filter' ), 10, 3 );
		add_filter( 'digitalisimo_ai_assistant_draft_creators', array( __CLASS__, 'creators' ) );
		add_filter( 'digitalisimo_ai_assistant_redo_types', array( __CLASS__, 'redo_types' ), 10, 2 );
	}

	public static function register() {
		if ( ! function_exists( 'wp_register_ability' ) || ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::NAME ) ) ) {
			return;
		}
		wp_register_ability( self::NAME, Digitalisimo_AI_Confirm::wrap( self::NAME, self::definition() ) );
	}

	/** El servidor MCP de DIGITALÍSIMO Elements la ofrece junto a las suyas. */
	public static function server_tools( $tools ) {
		$tools = is_array( $tools ) ? $tools : array();
		if ( function_exists( 'wp_register_ability' ) && ! in_array( self::NAME, $tools, true ) ) {
			$tools[] = self::NAME;
		}
		return $tools;
	}

	/** Crea contenido NUEVO y siempre en borrador: en el Asistente corre sin tarjeta. */
	public static function creators( $list ) {
		$list   = is_array( $list ) ? $list : array();
		$list[] = self::NAME;
		return array_values( array_unique( $list ) );
	}

	/** Reescribir con `post_id`: un borrador de entrada (no una página). */
	public static function redo_types( $types, $name = '' ) {
		return self::NAME === (string) $name ? array( 'post' ) : $types;
	}

	public static function definition() {
		return array(
			'label'               => 'Escribir una nota del blog',
			'description'         => 'Las entradas, con el formato de las ya publicadas del sitio. Para una nota, entrada o artículo del blog usa ésta, no create-page ni build-composition (ésas son para páginas). Crea la entrada en borrador (no se ve en el sitio) con title, content (el texto completo en HTML sencillo: párrafos, subtítulos h2 y h3, listas, negritas y enlaces), excerpt (un resumen de una o dos frases), categories y tags (los nombres; la que falte se crea si la persona puede), author (su nombre, si no es quien pide) e image o image_id (la imagen principal, de la biblioteca). Copia el formato de la última entrada publicada o de la que digas en like (su título): si el sitio usa el editor clásico, va así; si usa el constructor con un solo editor de texto, igual. Para cambiar una nota que creaste, vuelve a llamarla con su post_id y todo el contenido. Devuelve preview_url y edit_url. Publicarla o programarla es post-manage, cuando la persona lo pida.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'title'      => array( 'type' => 'string', 'maxLength' => 200 ),
					'content'    => array( 'type' => 'string', 'maxLength' => 60000 ),
					'excerpt'    => array( 'type' => 'string', 'maxLength' => 1000 ),
					'categories' => array( 'type' => 'array', 'maxItems' => 10, 'items' => array( 'type' => 'string', 'maxLength' => 100 ) ),
					'tags'       => array( 'type' => 'array', 'maxItems' => 20, 'items' => array( 'type' => 'string', 'maxLength' => 100 ) ),
					'author'     => array( 'type' => 'string', 'maxLength' => 200 ),
					'image'      => array( 'type' => 'string', 'maxLength' => 200 ),
					'image_id'   => array( 'type' => 'integer', 'minimum' => 1 ),
					'like'       => array( 'type' => 'string', 'maxLength' => 300 ),
					'post_id'    => array( 'type' => 'integer', 'minimum' => 1 ),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( __CLASS__, 'execute' ),
			'permission_callback' => array( __CLASS__, 'permission' ),
			'meta'                => array(
				'show_in_rest' => true,
				// Sólo borradores: no destructiva. En el Asistente corre sin tarjeta como creador de borradores.
				'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			),
		);
	}

	/** Quien escribe entradas; el plan completo (sus errores salen aquí, antes de escribir). */
	public static function permission( $input = null ) {
		if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			return false;
		}
		$plan = self::plan( is_array( $input ) ? $input : array() );
		return is_wp_error( $plan ) ? $plan : true;
	}

	public static function execute( $input = null ) {
		$plan = self::plan( is_array( $input ) ? $input : array() );
		return is_wp_error( $plan ) ? $plan : self::apply( $plan );
	}

	/* ------------------------------------------------------------------ */
	/* El plan (sin escribir nada).                                         */
	/* ------------------------------------------------------------------ */

	/** @return array|WP_Error */
	public static function plan( array $input ) {
		$post = null;
		$id   = (int) ( $input['post_id'] ?? 0 );
		if ( $id > 0 ) {
			$post = get_post( $id );
			if ( ! $post || 'post' !== (string) $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
				return self::error( 'not_found', 'No encontré esa nota en tu sitio, o tu usuario no puede editarla.' );
			}
			if ( ! in_array( (string) $post->post_status, array( 'draft', 'auto-draft' ), true ) ) {
				return self::error( 'not_draft', 'Esa entrada ya no está en borrador: aquí sólo se escriben borradores. No cambié nada.' );
			}
		}
		$title = self::clean( $input['title'] ?? '', 200 );
		if ( '' === $title && ! $post ) {
			return self::error( 'missing_title', 'Falta el título de la nota.' );
		}
		$has_content = array_key_exists( 'content', $input ) && is_scalar( $input['content'] );
		$content     = $has_content ? trim( (string) wp_kses_post( (string) $input['content'] ) ) : null;
		if ( ( ! $post || $has_content ) && '' === trim( wp_strip_all_tags( (string) $content ) ) ) {
			return self::error( 'missing_content', 'Falta el texto de la nota.' );
		}
		$plan = array(
			'post'    => $post,
			'title'   => '' !== $title ? $title : (string) $post->post_title,
			'content' => null !== $content ? $content : (string) $post->post_content,
			'excerpt' => array_key_exists( 'excerpt', $input ) && is_scalar( $input['excerpt'] ) ? Digitalisimo_AI_Assistant_Tools::clip( trim( sanitize_textarea_field( (string) $input['excerpt'] ) ), 1000 ) : ( $post ? (string) $post->post_excerpt : '' ),
			'image'   => null,
			'terms'   => array(),
			'author'  => self::clean( $input['author'] ?? '', 200 ),
		);
		if ( ! empty( $input['image_id'] ) || '' !== self::clean( $input['image'] ?? '' ) ) {
			if ( ! class_exists( 'Digitalisimo_AI_Post_Manage' ) ) {
				return self::error( 'no_images', 'No puedo buscar imágenes de la biblioteca en este sitio.' );
			}
			$image = Digitalisimo_AI_Post_Manage::find_image( $input );
			if ( is_wp_error( $image ) ) {
				return new WP_Error( self::ERR . 'image', $image->get_error_message(), array( 'status' => 400 ) );
			}
			$plan['image'] = $image;
		}
		foreach ( array( 'categories' => 'categoría', 'tags' => 'etiqueta' ) as $key => $word ) {
			if ( ! isset( $input[ $key ] ) || ! is_array( $input[ $key ] ) ) {
				continue;
			}
			$names = array_values( array_filter( array_map( array( __CLASS__, 'clean' ), array_slice( $input[ $key ], 0, 20 ) ), 'strlen' ) );
			if ( $names ) {
				$plan['terms'][] = array( 'taxonomy' => $word, 'mode' => 'replace', 'names' => $names );
			}
		}
		$format = self::format( self::clean( $input['like'] ?? '', 300 ), $post );
		if ( is_wp_error( $format ) ) {
			return $format;
		}
		$plan['format'] = $format;
		return $plan;
	}

	/**
	 * El formato de las entradas del sitio: el de `like` (una publicada con ese título) o el de la última publicada.
	 * `classic` (contenido), `blocks` (contenido; el editor de bloques lo abre como bloque clásico) o `builder` (el
	 * constructor con un solo editor de texto: su diseño, para copiarlo).
	 *
	 * @return array|WP_Error `kind`, `ref` (la entrada o null) y, en `builder`, `data` (su diseño).
	 */
	private static function format( $like, $post ) {
		$ref = null;
		if ( '' !== $like ) {
			$key   = self::norm( $like );
			$found = array( 'exact' => array(), 'like' => array() );
			foreach ( array( get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'title' => $like, 'posts_per_page' => 10 ) ), get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 's' => $like, 'posts_per_page' => self::SCAN ) ) ) as $list ) {
				foreach ( (array) $list as $one ) {
					$have = is_object( $one ) && 'post' === (string) $one->post_type && 'publish' === (string) $one->post_status ? self::norm( (string) $one->post_title ) : '';
					if ( '' !== $have && $have === $key ) {
						$found['exact'][ (int) $one->ID ] = $one;
					} elseif ( '' !== $have && false !== strpos( $have, $key ) ) {
						$found['like'][ (int) $one->ID ] = $one;
					}
				}
			}
			$list = array_values( $found['exact'] ? $found['exact'] : $found['like'] );
			if ( ! $list ) {
				return self::error( 'like_not_found', 'No encontré ninguna entrada publicada que se llame «' . Digitalisimo_AI_Assistant_Tools::clip( $like, 80 ) . '» para copiar su formato.' );
			}
			$ref = $list[0];
		} else {
			$last = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 1, 'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true ) );
			$ref  = is_array( $last ) && $last && is_object( $last[0] ) && 'publish' === (string) $last[0]->post_status ? $last[0] : null;
		}
		if ( ! $ref ) {
			return array( 'kind' => 'classic', 'ref' => null );
		}
		$data = self::builder_text( (int) $ref->ID );
		if ( null !== $data ) {
			return array( 'kind' => 'builder', 'ref' => $ref, 'data' => $data );
		}
		return array( 'kind' => false !== strpos( (string) $ref->post_content, '<!-- wp:' ) ? 'blocks' : 'classic', 'ref' => $ref );
	}

	/** El diseño de una entrada del constructor con UN solo widget, un editor de texto; null si no es así. */
	private static function builder_text( $id ) {
		if ( 'builder' !== (string) get_post_meta( (int) $id, '_elementor_edit_mode', true ) ) {
			return null;
		}
		$raw  = get_post_meta( (int) $id, '_elementor_data', true );
		$data = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
		if ( ! is_array( $data ) || ! $data ) {
			return null;
		}
		$widgets = array();
		self::widgets( $data, $widgets );
		return 1 === count( $widgets ) && 'text-editor' === (string) ( $widgets[0]['widgetType'] ?? '' ) ? $data : null;
	}

	private static function widgets( array $nodes, array &$out, $depth = 0 ) {
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) || $depth > 20 ) {
				continue;
			}
			if ( 'widget' === (string) ( $node['elType'] ?? '' ) ) {
				$out[] = $node;
			}
			self::widgets( (array) ( $node['elements'] ?? array() ), $out, $depth + 1 );
		}
	}

	/** La misma estructura con ids nuevos y el texto de la nota en su editor de texto. */
	private static function fill( array $nodes, $html, $depth = 0 ) {
		foreach ( $nodes as $i => $node ) {
			if ( ! is_array( $node ) || $depth > 20 ) {
				continue;
			}
			$node['id'] = substr( bin2hex( random_bytes( 4 ) ), 0, 7 );
			if ( 'widget' === (string) ( $node['elType'] ?? '' ) && 'text-editor' === (string) ( $node['widgetType'] ?? '' ) ) {
				$node['settings']           = is_array( $node['settings'] ?? null ) ? $node['settings'] : array();
				$node['settings']['editor'] = (string) $html;
			}
			$node['elements'] = self::fill( (array) ( $node['elements'] ?? array() ), $html, $depth + 1 );
			$nodes[ $i ]      = $node;
		}
		return $nodes;
	}

	/* ------------------------------------------------------------------ */
	/* Escribir.                                                            */
	/* ------------------------------------------------------------------ */

	private static function apply( array $plan ) {
		$post   = $plan['post'];
		$format = $plan['format'];
		$data   = array(
			'post_type'    => 'post',
			'post_status'  => 'draft',
			'post_title'   => $plan['title'],
			'post_content' => $plan['content'],
			'post_excerpt' => $plan['excerpt'],
		);
		if ( $post ) {
			$data['ID'] = (int) $post->ID;
			$id         = wp_update_post( wp_slash( $data ), true );
		} else {
			$data['post_author'] = (int) get_current_user_id();
			$id                  = wp_insert_post( wp_slash( $data ), true );
		}
		if ( is_wp_error( $id ) || ! $id ) {
			return self::error( 'save_failed', 'WordPress no guardó la nota. No se creó nada.', 500 );
		}
		$id = (int) $id;
		if ( 'builder' === $format['kind'] ) {
			$ref = (int) $format['ref']->ID;
			foreach ( self::BUILDER_COPY as $key ) {
				$value = get_post_meta( $ref, $key, true );
				if ( '' !== $value && null !== $value ) {
					update_post_meta( $id, $key, wp_slash( $value ) );
				}
			}
			update_post_meta( $id, '_elementor_data', wp_slash( (string) wp_json_encode( self::fill( $format['data'], $plan['content'] ) ) ) );
		} elseif ( $post ) {
			// Reescrita en el formato de ahora: sin el diseño que pudo tener antes.
			foreach ( array_merge( array( '_elementor_data' ), self::BUILDER_COPY ) as $key ) {
				delete_post_meta( $id, $key );
			}
		}
		$template = $format['ref'] ? (string) get_post_meta( (int) $format['ref']->ID, '_wp_page_template', true ) : '';
		if ( '' !== $template && 'default' !== $template ) {
			update_post_meta( $id, '_wp_page_template', wp_slash( $template ) );
		}
		if ( $plan['image'] ) {
			update_post_meta( $id, '_thumbnail_id', (int) $plan['image']->ID );
		}
		$notes = array();
		if ( ( $plan['terms'] || '' !== $plan['author'] ) && class_exists( 'Digitalisimo_AI_Post_Terms' ) ) {
			$terms = Digitalisimo_AI_Post_Terms::execute( array_filter( array( 'action' => 'update', 'post_id' => $id, 'author' => $plan['author'], 'terms' => $plan['terms'] ) ) );
			if ( is_wp_error( $terms ) ) {
				$notes[] = 'La nota quedó en borrador, pero sin su autor, categorías o etiquetas: ' . $terms->get_error_message();
			}
		}
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $id );
		}
		return self::result( $id, $format, $notes );
	}

	private static function result( $id, array $format, array $notes ) {
		$post  = get_post( $id );
		$words = array( 'classic' => 'el editor clásico, como las demás entradas', 'blocks' => 'el editor de bloques, como las demás entradas (se abre como bloque clásico)', 'builder' => 'el constructor con un editor de texto, como las demás entradas' );
		$out   = array(
			'ok'          => true,
			'post_id'     => (int) $id,
			'titulo'      => (string) $post->post_title,
			'estado'      => 'borrador',
			'formato'     => $words[ $format['kind'] ] ?? '',
			'autor'       => self::user_name( (int) $post->post_author ),
			'categorias'  => self::term_names( $id, 'category' ),
			'etiquetas'   => self::term_names( $id, 'post_tag' ),
		);
		$thumb = (int) get_post_meta( $id, '_thumbnail_id', true );
		if ( $thumb > 0 && get_post( $thumb ) ) {
			$out['imagen_principal'] = (string) get_post( $thumb )->post_title;
		}
		if ( '' !== (string) $post->post_excerpt ) {
			$out['extracto'] = (string) $post->post_excerpt;
		}
		$out['preview_url'] = function_exists( 'get_preview_post_link' ) ? (string) get_preview_post_link( $id ) : add_query_arg( array( 'p' => $id, 'preview' => 'true' ), home_url( '/' ) );
		$out['edit_url']    = 'builder' === $format['kind'] ? admin_url( 'post.php?post=' . $id . '&action=elementor' ) : admin_url( 'post.php?post=' . $id . '&action=edit' );
		if ( $notes ) {
			$out['avisos'] = $notes;
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta (sólo al reescribir un borrador ajeno o retocado).        */
	/* ------------------------------------------------------------------ */

	public static function card_filter( $card, $name = '', $input = array() ) {
		if ( self::NAME !== (string) $name || is_array( $card ) ) {
			return $card;
		}
		$plan = self::plan( is_array( $input ) ? $input : array() );
		if ( is_wp_error( $plan ) ) {
			return $card;
		}
		if ( ! $plan['post'] ) {
			return array( 'text' => 'Voy a escribir la nota «' . Digitalisimo_AI_Assistant_Tools::clip( $plan['title'], 80 ) . '» en borrador: no se ve en tu sitio hasta que la publiques.', 'undo' => false, 'ack' => false, 'details' => array() );
		}
		return array( 'text' => 'Voy a reescribir el borrador «' . Digitalisimo_AI_Assistant_Tools::clip( (string) $plan['post']->post_title, 80 ) . '» con el texto nuevo. Sigue en borrador: no se ve en tu sitio.', 'final' => 'Lo que tiene ahora ese borrador se reemplaza.', 'undo' => false, 'ack' => false, 'details' => array() );
	}

	/* ------------------------------------------------------------------ */
	/* Palabras.                                                            */
	/* ------------------------------------------------------------------ */

	private static function term_names( $id, $tax ) {
		$terms = function_exists( 'wp_get_object_terms' ) ? wp_get_object_terms( (int) $id, $tax ) : array();
		$out   = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( is_object( $term ) ) {
				$out[] = (string) $term->name;
			}
		}
		return $out;
	}

	private static function user_name( $id ) {
		$user = $id > 0 ? get_userdata( $id ) : null;
		if ( ! $user ) {
			return '';
		}
		return class_exists( 'Digitalisimo_AI_Users' ) ? Digitalisimo_AI_Users::hide_emails( $user->display_name, $user ) : (string) $user->display_name;
	}

	private static function clean( $text, $max = 100 ) {
		$text = is_scalar( $text ) ? sanitize_text_field( (string) $text ) : '';
		return Digitalisimo_AI_Assistant_Tools::clip( trim( $text, " \t«»\"“”'‘’" ), $max );
	}

	private static function norm( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		$text = function_exists( 'remove_accents' ) ? remove_accents( $text ) : $text;
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', str_replace( array( '«', '»', '“', '”', '"' ), '', $text ) ) );
	}

	private static function error( $code, $message, $status = 400 ) {
		return new WP_Error( self::ERR . $code, $message, array( 'status' => (int) $status ) );
	}
}
