<?php
defined( 'ABSPATH' ) || exit;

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
 *
 * Todo se resuelve ANTES de escribir (plan()), también en el permiso de la Ability: un nombre que coincide con varios,
 * algo que no existe o un permiso que falta salen como error sin tarjeta y sin tocar nada; así el Asistente pregunta
 * cuál en lugar de proponer un cambio que fallaría. Permisos: `edit_post` de esa entrada, `edit_others_posts` del tipo
 * para poner a otra persona como autor, `assign_terms` de la taxonomía y `edit_terms` (en categorías y etiquetas,
 * `manage_categories`) para crear un término. La tarjeta del Asistente la arma card() en llano, sin números ni nombres
 * internos (Digitalisimo_AI_Assistant_Card). El registro para deshacer (CHANGES, sin carga automática) guarda sólo
 * números: entrada, usuarios y términos de antes y de después.
 */
final class Digitalisimo_AI_Post_Terms {
	const NAME      = 'digitalisimo-ia/post-terms';
	const CHANGES   = 'digitalisimo_ai_post_terms_changes';
	const MAX       = 100;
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

	public static function register() {
		if ( ! function_exists( 'wp_register_ability' ) || ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::NAME ) ) ) {
			return;
		}
		wp_register_ability( self::NAME, self::definition() );
	}

	public static function definition() {
		$names = array( 'type' => 'array', 'maxItems' => self::MAX_NAMES, 'items' => array( 'type' => 'string', 'maxLength' => 200 ) );
		return array(
			'label'               => 'Autor, categorías y etiquetas',
			'description'         => 'Pone o cambia el autor de una entrada, página o producto y le pone, agrega o quita categorías, etiquetas u otras clasificaciones públicas (también las categorías y etiquetas de los productos de la tienda), todo por nombre. La entrada se busca por su título (post), tal como lo dijo la persona, o por post_id; el autor (author) por su nombre visible, su usuario o su correo, sólo entre quienes pueden escribir en el sitio; los términos (terms) por su nombre: si no existen se crean, si la persona puede. En terms, taxonomy es «categoría», «etiqueta» o el nombre de otra clasificación (en un producto, «categoría» es la de productos) y mode es add (agregar, por defecto), remove (quitar) o replace (dejar sólo esas). action: search (sólo busca: la entrada con su autor y sus clasificaciones, quién coincide con el autor y qué clasificaciones admite; no cambia nada), update (el cambio: la persona lo confirma en pantalla y se puede deshacer) o undo (deshace un cambio anterior de esta herramienta: change_id, o el último de la persona). Si el título, el autor o un término coincide con varios, no cambia nada y dice cuáles: pregunta a la persona cuál es y vuelve a llamar con el usuario exacto o con el post_id que da search.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'    => array( 'type' => 'string', 'enum' => array( 'search', 'update', 'undo' ) ),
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
					'change_id' => array( 'type' => 'string', 'maxLength' => 32, 'description' => 'El cambio a deshacer (lo devuelve update).' ),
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
		if ( 'update' !== $action ) {
			return self::error( 'action', 'Esa acción no existe: usa search, update o undo.' );
		}
		$plan = self::plan( $input );
		return is_wp_error( $plan ) ? $plan : self::apply( $plan );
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
					return array( 'nombre' => (string) $user->display_name, 'usuario' => (string) $user->user_nicename );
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
		$last = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$out['ultimo_cambio'] = array( 'change_id' => $last['id'], 'entrada' => self::title( get_post( (int) $last['post'] ) ) );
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
				$term = self::find_term( $name, $tax );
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
			return self::error( 'nothing', self::ucfirst( self::post_phrase( $post ) ) . ' ya está así: no hay nada que cambiar.' );
		}
		return $plan;
	}

	private static function apply( array $plan ) {
		$post    = $plan['post'];
		$created = array();
		// Primero se crean los términos que faltan: si algo falla aquí, se borran y la entrada queda igual.
		foreach ( $plan['taxes'] as $key => $t ) {
			foreach ( $t['create'] as $name ) {
				$made = wp_insert_term( $name, $key );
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
		$post = get_post( (int) $entry['post'] );
		if ( ! $post || ! current_user_can( 'edit_post', (int) $post->ID ) ) {
			return self::error( 'undo_forbidden', 'Tu usuario no puede editar esa entrada, o ya no existe.', 403 );
		}
		$type    = get_post_type_object( $post->post_type );
		$changed = array();
		if ( is_array( $entry['author'] ) ) {
			if ( (int) $post->post_author !== (int) $entry['author'][1] ) {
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
			if ( self::differs( self::current( $post->ID, $key ), $pair['after'] ) ) {
				$changed[] = self::tax_word( $tax, true );
			}
			$taxes[ $key ] = array( 'tax' => $tax, 'before' => array_map( 'intval', $pair['before'] ) );
		}
		if ( $changed ) {
			return self::error( 'changed_since', 'Después de ese cambio alguien cambió ' . self::join( array_unique( $changed ) ) . ' de ' . self::post_phrase( $post ) . ': no lo deshago para no borrar ese cambio.', 409 );
		}
		// Los términos que creó ese cambio se borran si, al deshacerlo, ya nada los usa ni tienen hijos.
		$drop = array();
		foreach ( (array) $entry['created'] as $made ) {
			$tax  = get_taxonomy( (string) $made['taxonomy'] );
			$term = $tax ? get_term( (int) $made['term_id'], $tax->name ) : null;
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
		if ( is_array( $entry['author'] ) ) {
			$done = wp_update_post( array( 'ID' => (int) $post->ID, 'post_author' => (int) $entry['author'][0] ), true );
			if ( is_wp_error( $done ) || ! $done ) {
				return self::error( 'author_failed', 'No pude regresar el autor. No cambié nada.', 500 );
			}
		}
		foreach ( $plan['taxes'] as $key => $t ) {
			$set = wp_set_object_terms( (int) $post->ID, $t['before'], $key, false );
			if ( is_wp_error( $set ) ) {
				return self::error( 'terms_failed', 'No pude regresar ' . self::tax_word( $t['tax'], true ) . '. Revisa la entrada antes de repetir.', 500 );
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

	/** @return array|null `text` y `undo` (null si no se puede armar: la tarjeta genérica). */
	public static function card( array $input ) {
		$action = (string) ( $input['action'] ?? '' );
		if ( 'undo' === $action ) {
			return self::undo_card( $input );
		}
		if ( 'update' !== $action ) {
			return null;
		}
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		$put    = array();
		$remove = array();
		$new    = array();
		if ( $plan['author'] ) {
			$put[] = 'a ' . self::clip( $plan['author']['name'] ) . ' como autor';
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
		$back = array();
		if ( is_array( $plan['entry']['author'] ) ) {
			$back[] = self::clip( self::user_name( (int) $plan['entry']['author'][0] ) ) . ' como autor';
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
		$key   = self::norm( $name );
		$tight = str_replace( ' ', '', $key );
		$pick  = function ( $users ) use ( $key, $tight, $emails ) {
			$exact = array();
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

	private static function find_author( $name, $post_type ) {
		$users = self::author_matches( $name, $post_type );
		if ( 1 === count( $users ) ) {
			return $users[0];
		}
		if ( ! $users && ! current_user_can( self::cap( get_post_type_object( $post_type ), 'edit_others_posts' ) ) ) {
			return self::error( 'author_forbidden', 'Tu usuario no puede poner a otra persona como autor (eso lo puede hacer quien edita o administra el sitio).', 403 );
		}
		if ( ! $users ) {
			return self::error( 'author_not_found', 'No encontré a nadie que se llame «' . self::clip( $name ) . '» y pueda ser autor en tu sitio (tiene que tener un usuario que pueda escribir).' );
		}
		$names = array();
		foreach ( array_slice( $users, 0, 6 ) as $user ) {
			$names[] = self::clip( (string) $user->display_name ) . ' (su usuario es ' . self::clip( (string) $user->user_nicename ) . ')';
		}
		return self::error( 'ambiguous_author', 'Hay ' . count( $users ) . ' personas que coinciden con «' . self::clip( $name ) . '»: ' . self::join( $names ) . '. Hace falta saber cuál es.' );
	}

	/** Las taxonomías públicas (con pantalla) de un tipo de contenido. */
	private static function taxonomies( $post_type ) {
		$out = array();
		foreach ( (array) get_object_taxonomies( $post_type, 'objects' ) as $tax ) {
			if ( is_object( $tax ) && ! empty( $tax->public ) && ! empty( $tax->show_ui ) ) {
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

	/** El término con ese nombre (o esa dirección), null si no existe, o el error si hay varios con ese nombre. */
	private static function find_term( $name, $tax ) {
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
		return $found ? array_values( $found )[0] : null;
	}

	/** Los IDs de los términos que tiene ahora. */
	private static function current( $post_id, $taxonomy ) {
		$ids = wp_get_object_terms( (int) $post_id, $taxonomy, array( 'fields' => 'ids' ) );
		return is_array( $ids ) ? array_values( array_map( 'intval', $ids ) ) : array();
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
					return is_array( $row ) && isset( $row['id'], $row['post'] ) && (int) ( $row['time'] ?? 0 ) >= $cutoff;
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

	private static function add( array $entry ) {
		$rows   = self::entries();
		$rows[] = $entry;
		update_option( self::CHANGES, array_slice( $rows, - self::MAX ), false );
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
		$map  = array( 'assign_terms' => 'edit_posts', 'edit_terms' => 'manage_categories', 'delete_terms' => 'manage_categories' );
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
		return $user ? (string) $user->display_name : '';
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

	private static function slug( $name ) {
		return sanitize_title( function_exists( 'remove_accents' ) ? remove_accents( (string) $name ) : (string) $name );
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

	private static function ucfirst( $text ) {
		$text = (string) $text;
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $text, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $text, 1, null, 'UTF-8' ) : ucfirst( $text );
	}
}
