<?php
defined( 'ABSPATH' ) || exit;

/**
 * Páginas, entradas y cualquier otro tipo de contenido con pantalla en el escritorio, sin el constructor de páginas
 * (mandato del dueño del 2026-12-27, D-0072). La Ability `digitalisimo-ia/content-edit` (grupo a pedido `contenido`):
 *
 * - `get` (sólo lee): cómo está un contenido (título, dirección, fecha, resumen, comentarios, formato, fijada, orden y
 *   con qué editor está hecho); con `include`, su contenido y sus campos personalizados. `options` (sólo lee): qué
 *   tipos hay, qué se puede cambiar y con qué valores.
 * - `create`: un contenido nuevo de cualquier tipo (borrador, si no se pide otra cosa).
 * - `update` con `set`: título, contenido, resumen, dirección, fecha, comentarios, avisos de otros sitios, formato,
 *   fijar en portada y orden. Sólo cambia lo que de verdad es distinto de lo que hay.
 * - `duplicate`: una copia en borrador, con sus datos, su imagen y sus clasificaciones.
 * - `set_field` y `delete_field`: los campos personalizados que WordPress deja editar; nunca los que guardan claves.
 * - `undo`: deja el contenido como estaba (o borra lo que ese cambio creó) si nadie lo cambió después.
 *
 * Lo que ya hacen otras herramientas no se repite: estado, programar, contraseña, papelera, versiones, imagen
 * destacada, padre y plantilla (`post-manage`); autor, categorías y etiquetas (`post-terms`); un solo bloque
 * (`content-blocks`). El contenido de una página del constructor no se toca por aquí.
 *
 * Antes de escribir se comprueba que WordPress guardaría exactamente lo pedido con el usuario de ahora (sus filtros
 * quitan el código que la persona no puede publicar, también del contenido que ya estaba): si no, no se escribe.
 */
final class Digitalisimo_AI_Content_Edit extends Digitalisimo_AI_Content_Tool {
	const NAME        = 'digitalisimo-ia/content-edit';
	const CHANGES     = 'digitalisimo_ai_content_edit_changes';
	const ERR         = 'digitalisimo_ia_content_edit_';
	const ACTIONS     = array( 'create', 'update', 'duplicate', 'set_field', 'delete_field', 'undo' );
	const READS       = array( 'get', 'options' );
	const DESTRUCTIVE = array();
	const WHAT        = 'contenidos';
	const MAX         = 20;
	const MAX_CONTENT = 300000;
	const FIELDS      = array( 'title', 'content', 'excerpt', 'slug', 'date', 'comments', 'pings', 'format', 'sticky', 'order' );
	const NEW_FIELDS  = array( 'title', 'content', 'excerpt', 'slug' );
	const COLUMNS     = array( 'title' => 'post_title', 'content' => 'post_content', 'excerpt' => 'post_excerpt', 'slug' => 'post_name', 'order' => 'menu_order' );
	/** Lo nuevo nace en borrador (o pendiente de revisión); publicar es otro paso, con `post-manage`. */
	const NEW_STATUS  = array( 'draft', 'pending' );
	/** Datos que una copia no se lleva: candados de edición, direcciones viejas, papelera y lo que el constructor recalcula. */
	const SKIP_META   = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug', '_elementor_css', '_elementor_element_cache', '_elementor_page_assets', '_pingme', '_encloseme' );
	/** Tipos cuya copia tiene reglas propias (la tienda). */
	const NO_COPY     = array( 'product' );

	public static function definition() {
		return array(
			'label'               => 'Crear y editar páginas, entradas y otros contenidos',
			'description'         => 'Páginas, entradas y cualquier otro tipo de contenido que NO está hecho con el constructor. get (sólo lee; post: título, o post_id; include content y fields para ver el contenido y los campos personalizados) y options (sólo lee: tipos, qué se puede cambiar y sus valores). create (post_type, por omisión page; set con title y, si hay, content, excerpt y slug; nace en borrador: publicar es post-manage). update (post y set con sólo lo que cambia: title, content —el contenido ENTERO, en HTML sencillo o con el marcado de bloques que tenga—, excerpt, slug, date AAAA-MM-DD HH:MM, comments, pings, format, sticky, order). duplicate (una copia en borrador). set_field (field y value) y delete_field (field): campos personalizados. undo (change_id o el último). Lee antes de cambiar el contenido. Para un solo bloque usa content-blocks; estado, programar, papelera, imagen destacada, padre y plantilla son de post-manage; autor y categorías, de post-terms. Si coincide con varios no cambia nada y dice cuáles: pregunta cuál. La persona confirma en pantalla y se puede deshacer.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'    => array( 'type' => 'string', 'enum' => array_merge( self::READS, self::ACTIONS ) ),
					'post'      => array( 'type' => 'string', 'maxLength' => 300, 'description' => 'Título del contenido (completo o una parte).' ),
					'post_id'   => array( 'type' => 'integer', 'minimum' => 1 ),
					'post_type' => array( 'type' => 'string', 'maxLength' => 60 ),
					'set'       => array( 'type' => 'object', 'description' => 'Lo que se pone o se cambia (options dice qué vale).' ),
					'status'    => array( 'type' => 'string', 'maxLength' => 20 ),
					'include'   => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'field'     => array( 'type' => 'string', 'maxLength' => 255, 'description' => 'Nombre del campo personalizado.' ),
					'value'     => array( 'type' => array( 'string', 'number', 'boolean' ) ),
					'change_id' => array( 'type' => 'string', 'maxLength' => 32 ),
					'seal'      => array( 'type' => 'string', 'maxLength' => 64 ),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( __CLASS__, 'execute' ),
			'permission_callback' => array( __CLASS__, 'permission' ),
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			),
		);
	}

	protected static function can( $action, array $input ) {
		return current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' );
	}

	/* ------------------------------------------------------------------ */
	/* Leer.                                                                */
	/* ------------------------------------------------------------------ */

	protected static function read( $action, array $input ) {
		if ( 'options' === $action ) {
			return self::options();
		}
		$bad = self::keys( $input, array( 'post', 'post_id', 'post_type', 'include' ), 'get' );
		if ( $bad ) {
			return $bad;
		}
		$post = self::find_post( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$include = array_map( 'strval', is_array( $input['include'] ?? null ) ? $input['include'] : array() );
		$extra   = array_values( array_diff( $include, array( 'content', 'fields' ) ) );
		if ( $extra ) {
			return self::error( 'include', 'En include vale content o fields.' );
		}
		$state = self::state( $post );
		$out   = array(
			'post_id'     => (int) $post->ID,
			'tipo'        => (string) $post->post_type,
			'titulo'      => (string) $post->post_title,
			'estado'      => self::status_word( $post ),
			'direccion'   => (string) $post->post_name,
			'enlace'      => function_exists( 'get_permalink' ) ? (string) get_permalink( (int) $post->ID ) : '',
			'fecha'       => substr( (string) $state['date'], 0, 16 ),
			'resumen'     => (string) $post->post_excerpt,
			'comentarios' => $state['comments'] ? 'abiertos' : 'cerrados',
			'avisos'      => $state['pings'] ? 'abiertos' : 'cerrados',
			'orden'       => (int) $state['order'],
			'editor'      => self::is_builder( $post ) ? 'constructor de páginas (su contenido no se cambia por aquí)' : ( self::has_blocks( $post->post_content ) ? 'bloques' : 'clásico' ),
			'palabras'    => self::words( $post->post_content ),
		);
		if ( null !== $state['format'] ) {
			$out['formato'] = $state['format'];
		}
		if ( null !== $state['sticky'] ) {
			$out['fijada'] = (bool) $state['sticky'];
		}
		if ( in_array( 'content', $include, true ) ) {
			$content          = (string) $post->post_content;
			$out['contenido'] = strlen( $content ) > 60000 ? substr( $content, 0, 60000 ) : $content;
			if ( strlen( $content ) > 60000 ) {
				$out['contenido_recortado'] = 'El contenido es más largo de lo que cabe aquí: no lo cambies entero; cambia un bloque con content-blocks.';
			}
		}
		if ( in_array( 'fields', $include, true ) ) {
			list( $out['campos'], $hidden ) = self::fields( $post );
			if ( $hidden ) {
				$out['campos_internos'] = $hidden . ' más son internos de WordPress o de otros complementos, o guardan claves: no se leen ni se cambian por aquí.';
			}
		}
		$last = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$out['ultimo_cambio'] = array( 'change_id' => $last['id'], 'titulo' => (string) ( $last['title'] ?? '' ) );
		}
		return $out;
	}

	private static function options() {
		$types = array();
		foreach ( self::types() as $name => $type ) {
			$types[] = array( 'post_type' => $name, 'nombre' => self::clip( (string) ( $type->labels->singular_name ?? $name ), 40 ), 'puedes_crear' => current_user_can( self::type_cap( $type, 'create_posts' ) ) );
		}
		return array(
			'tipos'   => $types,
			'set'     => array(
				'title'    => 'El título.',
				'content'  => 'El contenido ENTERO: HTML sencillo si el editor es el clásico, o su marcado de bloques completo si usa bloques (léelo antes con get e include content). No vale para páginas del constructor.',
				'excerpt'  => 'El resumen (extracto); vacío lo quita.',
				'slug'     => 'La dirección (la última parte del enlace), en minúsculas y con guiones.',
				'date'     => 'Fecha de publicación, AAAA-MM-DD HH:MM en la hora del sitio. Para programar a futuro algo publicado usa post-manage (schedule).',
				'comments' => 'true o false: comentarios abiertos o cerrados.',
				'pings'    => 'true o false: avisos de enlaces desde otros sitios.',
				'format'   => 'Formato de la entrada: ' . self::join( self::formats( 'post' ), ' o ' ) . '.',
				'sticky'   => 'true o false: fijar la entrada al principio del blog (sólo entradas).',
				'order'    => 'Número de orden (las páginas se ordenan de menor a mayor).',
			),
			'create'  => 'set admite ' . self::join( self::NEW_FIELDS ) . '; nace en borrador (status pending: pendiente de revisión). Publicar es post-manage (publish); lo demás se pone después con update.',
			'campos'  => 'set_field (field: su nombre; value) crea o cambia un campo personalizado de un solo valor (texto o número); delete_field lo borra. Los internos (empiezan con guion bajo) sólo si WordPress deja editarlos; los que guardan claves, nunca.',
			'en_otra' => 'Estado, programar, contraseña, papelera, versiones, imagen destacada, página padre y plantilla: post-manage. Autor, categorías y etiquetas: post-terms. Un solo bloque o un patrón: content-blocks. Páginas del constructor: get-page-structure y manage-elements.',
		);
	}

	/** Los formatos de entrada que valen en este sitio para ese tipo (con «standard»); vacío si el tipo no tiene. */
	private static function formats( $type ) {
		if ( ! function_exists( 'post_type_supports' ) || ! post_type_supports( $type, 'post-formats' ) ) {
			return array();
		}
		$theme = function_exists( 'get_theme_support' ) ? get_theme_support( 'post-formats' ) : false;
		$theme = is_array( $theme ) && is_array( $theme[0] ?? null ) ? array_map( 'strval', $theme[0] ) : array();
		$all   = function_exists( 'get_post_format_slugs' ) ? array_values( (array) get_post_format_slugs() ) : array( 'standard' );
		return array_values( array_unique( array_merge( array( 'standard' ), array_intersect( $all, $theme ) ) ) );
	}

	/** Cómo está hoy lo que esta herramienta cambia (lo que no aplica a ese tipo, null). */
	private static function state( $post ) {
		$id      = (int) $post->ID;
		$formats = self::formats( (string) $post->post_type );
		$format  = $formats && function_exists( 'get_post_format' ) ? get_post_format( $id ) : null;
		return array(
			'title'    => (string) $post->post_title,
			'content'  => (string) $post->post_content,
			'excerpt'  => (string) $post->post_excerpt,
			'slug'     => (string) ( $post->post_name ?? '' ),
			'date'     => (string) ( $post->post_date ?? '' ),
			'comments' => 'open' === (string) ( $post->comment_status ?? '' ),
			'pings'    => 'open' === (string) ( $post->ping_status ?? '' ),
			'format'   => $formats ? ( is_string( $format ) && '' !== $format ? $format : 'standard' ) : null,
			'sticky'   => 'post' === (string) $post->post_type && function_exists( 'is_sticky' ) ? (bool) is_sticky( $id ) : null,
			'order'    => (int) ( $post->menu_order ?? 0 ),
		);
	}

	/** La huella de un contenido: todo lo que esta herramienta escribe o regresa al deshacer. */
	private static function hash( $post ) {
		return md5( (string) wp_json_encode( array( self::state( $post ), (string) ( $post->post_date_gmt ?? '' ), (string) $post->post_status, (string) $post->post_type, (int) ( $post->post_parent ?? 0 ) ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* El plan (sin escribir nada).                                         */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		$action = (string) ( $input['action'] ?? '' );
		switch ( $action ) {
			case 'create':
				return self::plan_create( $input );
			case 'update':
				return self::plan_update( $input );
			case 'duplicate':
				return self::plan_duplicate( $input );
			case 'set_field':
			case 'delete_field':
				return self::plan_field( $action, $input );
		}
		return self::error( 'action', 'Esa acción no existe.' );
	}

	/** Un valor de `set`, ya limpio y comprobado, o el error. */
	private static function value( $key, $raw, $post, $type ) {
		$id = $post ? (int) $post->ID : 0;
		switch ( $key ) {
			case 'title':
			case 'content':
			case 'excerpt':
				if ( ! is_string( $raw ) && ! is_numeric( $raw ) ) {
					return self::error( 'value', 'En ' . $key . ' va un texto.' );
				}
				$text = 'content' === $key ? (string) $raw : trim( (string) $raw );
				if ( 'title' === $key && '' === $text ) {
					return self::error( 'value', 'El título no puede quedar vacío.' );
				}
				if ( Digitalisimo_AI_Content_Secrets::masked( $text ) ) {
					return self::error( 'masked', Digitalisimo_AI_Content_Secrets::MASKED );
				}
				if ( strlen( $text ) > self::MAX_CONTENT ) {
					return self::error( 'too_big', 'Ese texto es demasiado largo para cambiarlo desde aquí sin riesgo.' );
				}
				if ( 'content' === $key ) {
					if ( $post && self::is_builder( $post ) ) {
						return self::error( 'builder', self::ucfirst( self::phrase( $post ) ) . self::BUILDER_NOTE );
					}
					$why = self::markup_error( $text );
					if ( '' !== $why ) {
						return self::error( 'markup', $why . ' No cambié nada.' );
					}
					if ( $post && self::has_blocks( $post->post_content ) && '' !== trim( $text ) && ! self::has_blocks( $text ) ) {
						return self::error( 'needs_blocks', self::ucfirst( self::phrase( $post ) ) . ' usa el editor de bloques: manda el contenido con su marcado de bloques (léelo con get e include content), o cambia un solo bloque con content-blocks. No cambié nada.' );
					}
				}
				if ( self::would_save( self::COLUMNS[ $key ], $text, $id ) !== $text ) {
					return self::filtered( self::COLUMNS[ $key ], $text, $id );
				}
				return $text;
			case 'slug':
				$slug = is_scalar( $raw ) ? sanitize_title( (string) $raw ) : '';
				if ( '' === $slug ) {
					return self::error( 'value', 'Esa dirección no es válida: usa letras, números y guiones.' );
				}
				if ( $post && $slug !== (string) $post->post_name && function_exists( 'wp_unique_post_slug' ) && wp_unique_post_slug( $slug, $id, (string) $post->post_status, (string) $post->post_type, (int) $post->post_parent ) !== $slug ) {
					return self::error( 'slug_taken', 'La dirección «' . self::clip( $slug ) . '» ya la usa otro contenido de tu sitio. No cambié nada.' );
				}
				return $slug;
			case 'date':
				$time = self::parse_date( $raw );
				if ( ! $time ) {
					return self::error( 'value', 'La fecha va como AAAA-MM-DD HH:MM, en la hora del sitio.' );
				}
				$status = $post ? (string) $post->post_status : '';
				if ( 'future' === $status || ( in_array( $status, array( 'publish', 'private' ), true ) && $time->getTimestamp() > time() + 60 ) ) {
					return self::error( 'future', 'Para programar a futuro o mover la fecha de algo programado usa post-manage (schedule). Aquí se cambia la fecha de lo ya publicado o de un borrador. No cambié nada.' );
				}
				return $time->format( 'Y-m-d H:i:s' );
			case 'comments':
			case 'pings':
			case 'sticky':
				$flag = self::yes_no( $raw );
				if ( null === $flag ) {
					return self::error( 'value', 'En ' . $key . ' vale true o false.' );
				}
				if ( 'sticky' === $key ) {
					if ( 'post' !== (string) $type->name ) {
						return self::error( 'not_here', 'Fijar al principio del blog sólo existe para las entradas.' );
					}
					if ( ! current_user_can( self::type_cap( $type, 'publish_posts' ) ) || ! current_user_can( self::type_cap( $type, 'edit_others_posts' ) ) ) {
						return self::forbidden( 'Tu usuario no puede fijar entradas en la portada del blog (eso lo hace un editor o quien administra el sitio).' );
					}
				}
				return $flag;
			case 'format':
				$valid  = self::formats( (string) $type->name );
				$format = self::norm( is_scalar( $raw ) ? (string) $raw : '' );
				$format = in_array( $format, array( 'estandar', 'normal', '' ), true ) ? 'standard' : $format;
				foreach ( $valid as $slug ) {
					// También por su nombre en el idioma del sitio («galería»).
					if ( function_exists( 'get_post_format_string' ) && self::norm( (string) get_post_format_string( $slug ) ) === $format ) {
						$format = $slug;
					}
				}
				if ( ! $valid ) {
					return self::error( 'not_here', 'Ese tipo de contenido no tiene formatos.' );
				}
				if ( ! in_array( $format, $valid, true ) ) {
					return self::error( 'value', 'Ese formato no vale en tu sitio. Vale: ' . self::join( $valid, ' o ' ) . '.' );
				}
				return $format;
			case 'order':
				if ( ! is_numeric( $raw ) || (string) (int) $raw !== trim( (string) $raw ) ) {
					return self::error( 'value', 'El orden es un número entero.' );
				}
				return (int) $raw;
		}
		return self::error( 'unknown_key', 'No conozco «' . self::clip( $key, 40 ) . '».' );
	}

	private static function parse_date( $raw ) {
		$text = is_scalar( $raw ) ? trim( (string) $raw ) : '';
		if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2})(?:[ T](\d{2}:\d{2})(?::\d{2})?)?$/', $text, $m ) ) {
			return null;
		}
		$zone = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		$time = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $m[1] . ' ' . ( $m[2] ?? '00:00' ), $zone );
		return $time && $time->format( 'Y-m-d' ) === $m[1] ? $time : null;
	}

	/** `set` comprobado contra las claves que valen: clave => valor limpio, o el error. */
	private static function set_values( array $input, array $allowed, $post, $type ) {
		$set = $input['set'] ?? null;
		if ( ! is_array( $set ) || ! $set ) {
			return self::error( 'missing_set', 'Falta qué se pone o se cambia: set con ' . self::join( $allowed, ' o ' ) . '.' );
		}
		$bad = self::keys( $set, $allowed, 'set' );
		if ( $bad ) {
			return $bad;
		}
		$out = array();
		foreach ( $allowed as $key ) {
			if ( ! array_key_exists( $key, $set ) ) {
				continue;
			}
			$value = self::value( $key, $set[ $key ], $post, $type );
			if ( is_wp_error( $value ) ) {
				return $value;
			}
			$out[ $key ] = $value;
		}
		return $out;
	}

	private static function plan_update( array $input ) {
		$bad = self::keys( $input, array( 'post', 'post_id', 'post_type', 'set' ), 'update' );
		if ( $bad ) {
			return $bad;
		}
		$post = self::find_post( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$type   = get_post_type_object( (string) $post->post_type );
		$values = self::set_values( $input, self::FIELDS, $post, $type );
		if ( is_wp_error( $values ) ) {
			return $values;
		}
		$state   = self::state( $post );
		$changes = array();
		foreach ( $values as $key => $value ) {
			$same = 'date' === $key ? substr( (string) $state[ $key ], 0, 16 ) === substr( (string) $value, 0, 16 ) : $state[ $key ] === $value;
			if ( ! $same ) {
				$changes[ $key ] = array( $state[ $key ], $value );
			}
		}
		if ( ! $changes ) {
			return self::nothing( self::ucfirst( self::phrase( $post ) ) . ' ya está así.' );
		}
		$stale = self::stale( $post, array_keys( $changes ) );
		if ( $stale ) {
			return $stale;
		}
		return array( 'action' => 'update', 'post' => $post, 'changes' => $changes, 'before' => self::hash( $post ) );
	}

	/**
	 * Guardar una entrada la vuelve a pasar entera por los filtros del usuario de ahora: si eso le quitaría algo al
	 * título, al contenido o al resumen que ya tiene (código que puso alguien con más permisos), no se guarda nada.
	 */
	private static function stale( $post, array $keys ) {
		if ( ! array_intersect( $keys, array( 'title', 'content', 'excerpt', 'slug', 'date', 'comments', 'pings', 'order' ) ) ) {
			return null;
		}
		foreach ( array( 'title', 'content', 'excerpt' ) as $key ) {
			$column = self::COLUMNS[ $key ];
			if ( ! in_array( $key, $keys, true ) && self::would_save( $column, (string) $post->$column, (int) $post->ID ) !== (string) $post->$column ) {
				return self::error( 'filtered', self::ucfirst( self::phrase( $post ) ) . ' tiene código que tu usuario no puede publicar (lo puso alguien con más permisos) y WordPress se lo quitaría al guardar. No cambié nada: que lo haga quien administra el sitio.' );
			}
		}
		return null;
	}

	private static function plan_create( array $input ) {
		$bad = self::keys( $input, array( 'post_type', 'set', 'status' ), 'create' );
		if ( $bad ) {
			return $bad;
		}
		$type = self::type( $input['post_type'] ?? '', 'page' );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		if ( ! current_user_can( self::type_cap( $type, 'create_posts' ) ) ) {
			return self::forbidden( 'Tu usuario no puede crear ese tipo de contenido.' );
		}
		$status = self::norm( $input['status'] ?? 'draft' );
		$status = array( 'borrador' => 'draft', 'pendiente' => 'pending' )[ $status ] ?? $status;
		if ( ! in_array( $status, self::NEW_STATUS, true ) ) {
			return self::error( 'value', 'En status vale ' . self::join( self::NEW_STATUS, ' o ' ) . ': lo nuevo nace sin publicar; publicarlo es post-manage (publish). No creé nada.' );
		}
		$values = self::set_values( $input, self::NEW_FIELDS, null, $type );
		if ( is_wp_error( $values ) ) {
			return $values;
		}
		if ( ! isset( $values['title'] ) ) {
			return self::error( 'missing_title', 'Falta el título (set.title).' );
		}
		$same = get_posts( array( 'post_type' => (string) $type->name, 'post_status' => self::STATUSES, 'title' => $values['title'], 'posts_per_page' => 5, 'no_found_rows' => true, 'suppress_filters' => true ) );
		foreach ( (array) $same as $have ) {
			if ( is_object( $have ) && (string) $have->post_type === (string) $type->name && self::norm( $have->post_title ) === self::norm( $values['title'] ) ) {
				return self::error( 'exists', 'Ya existe ' . self::phrase( $have ) . ' (post_id ' . (int) $have->ID . ', ' . self::status_word( $have ) . '). Para cambiar ese contenido usa update; para tener otro, dale otro título. No creé nada.' );
			}
		}
		return array( 'action' => 'create', 'type' => (string) $type->name, 'status' => $status, 'values' => $values );
	}

	private static function plan_duplicate( array $input ) {
		$bad = self::keys( $input, array( 'post', 'post_id', 'post_type' ), 'duplicate' );
		if ( $bad ) {
			return $bad;
		}
		$post = self::find_post( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$type = get_post_type_object( (string) $post->post_type );
		if ( in_array( (string) $post->post_type, self::NO_COPY, true ) ) {
			return self::error( 'not_here', 'Los productos se duplican con las funciones de la tienda (pide el grupo tienda), que copian también sus variaciones y su inventario. No cambié nada.' );
		}
		if ( ! current_user_can( self::type_cap( $type, 'create_posts' ) ) ) {
			return self::forbidden( 'Tu usuario no puede crear ese tipo de contenido.' );
		}
		foreach ( array( 'title', 'content', 'excerpt' ) as $key ) {
			$column = self::COLUMNS[ $key ];
			if ( self::would_save( $column, (string) $post->$column, 0 ) !== (string) $post->$column ) {
				return self::error( 'filtered', self::ucfirst( self::phrase( $post ) ) . ' tiene código que tu usuario no puede publicar: la copia quedaría distinta. No cambié nada: que la duplique quien administra el sitio.' );
			}
		}
		return array( 'action' => 'duplicate', 'post' => $post, 'title' => trim( (string) $post->post_title ) . ' (copia)', 'before' => self::hash( $post ) ) + self::copy_fields( $post );
	}

	/**
	 * Los campos que lleva una copia: `fields` (nombre => valores), `omitted` (los que guardan una clave: no se copian) y
	 * `inside` (el contenido o el diseño llevan algo con forma de clave: se copian enteros, y se dice).
	 */
	private static function copy_fields( $post ) {
		$fields  = array();
		$omitted = array();
		$inside  = Digitalisimo_AI_Content_Secrets::text( (string) $post->post_content ) !== (string) $post->post_content;
		$all     = get_post_meta( (int) $post->ID );
		foreach ( is_array( $all ) ? array_keys( $all ) : array() as $key ) {
			$key = (string) $key;
			if ( in_array( $key, self::SKIP_META, true ) ) {
				continue;
			}
			foreach ( self::field_values( (int) $post->ID, $key ) as $value ) {
				if ( is_string( $value ) && preg_match( '/^\s*[\[{]/', $value ) ) {
					$inside = $inside || Digitalisimo_AI_Content_Secrets::text( $value ) !== $value;
				} else {
					list( $value, $count ) = Digitalisimo_AI_Content_Secrets::strip( $value, $key );
					if ( $count ) {
						$omitted[ $key ] = $key;
					}
					if ( null === $value ) {
						continue;
					}
				}
				$fields[ $key ][] = $value;
			}
		}
		return array( 'fields' => $fields, 'omitted' => array_values( $omitted ), 'inside' => $inside );
	}

	/* ------------------------------------------------------------------ */
	/* Campos personalizados.                                               */
	/* ------------------------------------------------------------------ */

	protected static function locks( array $plan ) {
		return 'create' === ( $plan['action'] ?? '' ) ? array( 'new|' . $plan['type'] . '|' . self::norm( $plan['values']['title'] ) ) : parent::locks( $plan );
	}

	/** Todos los valores de un campo, como están guardados. */
	private static function field_values( $id, $key ) {
		$all = get_post_meta( (int) $id );
		$raw = is_array( $all ) && isset( $all[ $key ] ) ? (array) $all[ $key ] : array();
		return array_values( array_map( function ( $v ) { return function_exists( 'maybe_unserialize' ) ? maybe_unserialize( $v ) : $v; }, $raw ) );
	}

	/** ¿Se puede tocar ese campo por aquí? '' o el porqué. `$cap`: edit_post_meta, add_post_meta o delete_post_meta. */
	private static function field_block( $post, $key, $cap = 'edit_post_meta' ) {
		if ( Digitalisimo_AI_Content_Secrets::sure( $key ) ) {
			return 'El campo «' . self::clip( $key, 60 ) . '» guarda una clave o un dato secreto: no lo leo ni lo cambio desde aquí.';
		}
		// Un campo interno sólo se toca si quien lo registró dijo quién puede (como en el editor); si no, nadie, tampoco
		// quien administra la red.
		$open = function_exists( 'has_filter' ) && ( has_filter( 'auth_post_meta_' . $key ) || has_filter( 'auth_post_' . $post->post_type . '_meta_' . $key ) );
		if ( function_exists( 'is_protected_meta' ) && is_protected_meta( $key, 'post' ) && ( ! $open || ! current_user_can( $cap, (int) $post->ID, $key ) ) ) {
			return 'El campo «' . self::clip( $key, 60 ) . '» es interno de WordPress o de un complemento: no se edita a mano.';
		}
		if ( ! current_user_can( $cap, (int) $post->ID, $key ) ) {
			return 'Tu usuario no puede cambiar ese campo.';
		}
		return '';
	}

	/** @return array{0:array,1:int} Los campos que se pueden leer (nombre y valor recortado) y cuántos no. */
	private static function fields( $post ) {
		$out    = array();
		$hidden = 0;
		$all    = get_post_meta( (int) $post->ID );
		foreach ( is_array( $all ) ? array_keys( $all ) : array() as $key ) {
			$key = (string) $key;
			if ( '' !== self::field_block( $post, $key ) ) {
				++$hidden;
				continue;
			}
			$values = self::field_values( (int) $post->ID, $key );
			if ( Digitalisimo_AI_Content_Secrets::holds( $values, $key ) ) {
				++$hidden; // Un valor con forma de clave no sale, se llame como se llame el campo.
				continue;
			}
			$shown  = array_map( function ( $v ) { return is_scalar( $v ) ? Digitalisimo_AI_Assistant_Tools::clip( (string) $v, 300 ) : '(dato con varias partes, de otro complemento)'; }, $values );
			$out[]  = array( 'campo' => $key, 'valor' => 1 === count( $shown ) ? $shown[0] : $shown );
			if ( count( $out ) >= 100 ) {
				break;
			}
		}
		return array( $out, $hidden );
	}

	private static function plan_field( $action, array $input ) {
		$delete = 'delete_field' === $action;
		$bad    = self::keys( $input, $delete ? array( 'post', 'post_id', 'post_type', 'field' ) : array( 'post', 'post_id', 'post_type', 'field', 'value' ), $action );
		if ( $bad ) {
			return $bad;
		}
		$post = self::find_post( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$key = is_scalar( $input['field'] ?? null ) ? trim( (string) $input['field'] ) : '';
		if ( '' === $key || strlen( $key ) > 255 || preg_match( '/[\x00-\x1f]/', $key ) ) {
			return self::error( 'missing_key', 'Falta el nombre del campo personalizado (field).' );
		}
		$have = self::field_values( (int) $post->ID, $key );
		$why  = self::field_block( $post, $key, $delete ? 'delete_post_meta' : ( $have ? 'edit_post_meta' : 'add_post_meta' ) );
		if ( '' !== $why ) {
			return self::error( 'field_blocked', $why . ' No cambié nada.', 403 );
		}
		if ( Digitalisimo_AI_Content_Secrets::holds( $have, $key ) || ( ! $delete && ( Digitalisimo_AI_Content_Secrets::holds( $input['value'] ?? null, $key ) || Digitalisimo_AI_Content_Secrets::masked( $input['value'] ?? null ) ) ) ) {
			return self::error( 'field_blocked', 'El campo «' . self::clip( $key, 60 ) . '» guarda o guardaría algo con forma de clave: las claves no se leen ni se escriben desde aquí. No cambié nada.', 403 );
		}
		$plan = array( 'action' => $action, 'post' => $post, 'key' => $key, 'have' => $have );
		if ( $delete ) {
			return $have ? $plan : self::nothing( self::ucfirst( self::phrase( $post ) ) . ' no tiene el campo «' . self::clip( $key, 60 ) . '».' );
		}
		$value = $input['value'] ?? null;
		if ( ! is_scalar( $value ) ) {
			return self::error( 'value', 'Falta el valor del campo (value): un texto o un número.' );
		}
		$value = is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value;
		if ( strlen( $value ) > 20000 ) {
			return self::error( 'too_big', 'Ese valor es demasiado largo para un campo personalizado.' );
		}
		if ( count( $have ) > 1 ) {
			return self::error( 'many_values', 'El campo «' . self::clip( $key, 60 ) . '» tiene varios valores a la vez: no lo cambio desde aquí para no perder ninguno. No cambié nada.' );
		}
		if ( $have && ! is_scalar( $have[0] ) ) {
			return self::error( 'structured', 'El campo «' . self::clip( $key, 60 ) . '» guarda un dato con varias partes que maneja otro complemento: no lo cambio a mano. No cambié nada.' );
		}
		if ( $have && (string) $have[0] === $value ) {
			return self::nothing( 'El campo «' . self::clip( $key, 60 ) . '» ya dice eso.' );
		}
		$would = function_exists( 'sanitize_meta' ) ? sanitize_meta( $key, $value, 'post', (string) $post->post_type ) : $value;
		if ( ! is_scalar( $would ) || (string) $would !== $value ) {
			return self::error( 'filtered', 'Ese campo no acepta ese valor tal cual' . ( is_scalar( $would ) ? ' (lo guardaría como «' . self::clip( (string) $would, 60 ) . '»)' : '' ) . '. No cambié nada.' );
		}
		return $plan + array( 'value' => $value );
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar.                                                             */
	/* ------------------------------------------------------------------ */

	protected static function apply( array $plan ) {
		switch ( $plan['action'] ) {
			case 'create':
				return self::apply_create( $plan );
			case 'duplicate':
				return self::apply_duplicate( $plan );
			case 'update':
				return self::apply_update( $plan );
		}
		return self::apply_field( $plan );
	}

	private static function apply_update( array $plan ) {
		$post   = $plan['post'];
		$id     = (int) $post->ID;
		$before = array();
		$after  = array();
		foreach ( $plan['changes'] as $key => $pair ) {
			$before[ $key ] = $pair[0];
			$after[ $key ]  = $pair[1];
		}
		if ( isset( $before['date'] ) ) {
			// Un borrador sin fecha fija la lleva en ceros: así vuelve al deshacer, y al publicarlo toma la de ese día.
			$before['date_gmt'] = (string) ( $post->post_date_gmt ?? '' );
		}
		// La copia para deshacer se guarda ANTES de escribir; y una versión de WordPress de cómo estaba, si el tipo las lleva.
		$change   = self::add( array( 'action' => 'update', 'post' => $id, 'title' => (string) $post->post_title, 'before' => $before, 'after' => '' ) );
		$revision = array_intersect( array_keys( $after ), array( 'title', 'content', 'excerpt' ) ) && function_exists( 'wp_save_post_revision' ) && function_exists( 'post_type_supports' ) && post_type_supports( (string) $post->post_type, 'revisions' ) ? wp_save_post_revision( $id ) : 0;
		if ( ! self::write( $id, $after ) ) {
			$now = get_post( $id );
			if ( $now && self::hash( $now ) === $plan['before'] ) {
				self::drop( $change );
				return self::error( 'save_failed', 'No pude guardar el cambio. No cambié nada.', 500 );
			}
		}
		$now   = get_post( $id );
		$state = self::state( $now );
		$off   = array();
		foreach ( $after as $key => $value ) {
			if ( 'date' === $key ? substr( (string) $state[ $key ], 0, 16 ) !== substr( (string) $value, 0, 16 ) : $state[ $key ] !== $value ) {
				$off[] = $key;
			}
		}
		self::update_entry( $change, array( 'after' => self::hash( $now ), 'title' => (string) $now->post_title ) );
		$out = array( 'ok' => true, 'change_id' => $change, 'post_id' => $id, 'titulo' => (string) $now->post_title, 'cambiado' => array_keys( $after ), 'enlace' => function_exists( 'get_permalink' ) ? (string) get_permalink( $id ) : '' );
		if ( $off ) {
			$out['aviso'] = 'WordPress guardó distinto de lo pedido: ' . self::join( $off ) . '. Revísalo con get; se puede deshacer.';
		}
		$out['nota'] = 'Se puede deshacer con action undo y este change_id.' . ( $revision && ! is_wp_error( $revision ) ? ' Además quedó una versión de cómo estaba en el historial de WordPress.' : '' );
		return $out;
	}

	/** Escribe esos valores en un contenido que ya existe. */
	private static function write( $id, array $values ) {
		$data = array();
		foreach ( self::COLUMNS as $key => $column ) {
			if ( array_key_exists( $key, $values ) ) {
				$data[ $column ] = $values[ $key ];
			}
		}
		foreach ( array( 'comments' => 'comment_status', 'pings' => 'ping_status' ) as $key => $column ) {
			if ( array_key_exists( $key, $values ) ) {
				$data[ $column ] = $values[ $key ] ? 'open' : 'closed';
			}
		}
		if ( array_key_exists( 'date', $values ) ) {
			$data['post_date']     = (string) $values['date'];
			$data['post_date_gmt'] = function_exists( 'get_gmt_from_date' ) ? get_gmt_from_date( (string) $values['date'] ) : (string) $values['date'];
			$data['post_date_gmt'] = '' !== (string) ( $values['date_gmt'] ?? '' ) ? (string) $values['date_gmt'] : $data['post_date_gmt'];
			$data['edit_date']     = true;
		}
		$ok = true;
		if ( $data ) {
			$done = wp_update_post( wp_slash( array( 'ID' => (int) $id ) + $data ), true );
			$ok   = ! is_wp_error( $done ) && (bool) $done;
		}
		if ( array_key_exists( 'format', $values ) && null !== $values['format'] && function_exists( 'set_post_format' ) ) {
			set_post_format( (int) $id, 'standard' === $values['format'] ? '' : (string) $values['format'] );
		}
		if ( array_key_exists( 'sticky', $values ) && null !== $values['sticky'] && function_exists( 'stick_post' ) ) {
			$values['sticky'] ? stick_post( (int) $id ) : unstick_post( (int) $id );
		}
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( (int) $id );
		}
		return $ok;
	}

	private static function apply_create( array $plan ) {
		$values = $plan['values'];
		$data   = array( 'post_type' => $plan['type'], 'post_status' => $plan['status'], 'post_title' => $values['title'], 'post_content' => (string) ( $values['content'] ?? '' ), 'post_excerpt' => (string) ( $values['excerpt'] ?? '' ), 'post_author' => (int) get_current_user_id() );
		if ( isset( $values['slug'] ) ) {
			$data['post_name'] = $values['slug'];
		}
		$id = wp_insert_post( wp_slash( $data ), true );
		if ( is_wp_error( $id ) || ! $id ) {
			return self::error( 'create_failed', 'No pude crear el contenido. No cambié nada.', 500 );
		}
		return self::created( 'create', (int) $id, 'Quedó ' . ( 'pending' === $plan['status'] ? 'pendiente de revisión' : 'en borrador' ) . ': no se ve en el sitio hasta publicarlo (post-manage, publish).' );
	}

	/** Anota lo creado (su huella es la de cómo quedó) y arma la respuesta. */
	private static function created( $action, $id, $note ) {
		$post   = get_post( $id );
		$change = self::add( array( 'action' => $action, 'post' => $id, 'title' => (string) $post->post_title, 'before' => null, 'after' => self::whole( $post ) ) );
		return array(
			'ok'        => true,
			'change_id' => $change,
			'post_id'   => $id,
			'titulo'    => (string) $post->post_title,
			'estado'    => self::status_word( $post ),
			'enlace'    => function_exists( 'get_permalink' ) ? (string) get_permalink( $id ) : '',
			'editar'    => function_exists( 'get_edit_post_link' ) ? (string) get_edit_post_link( $id, 'raw' ) : '',
			'nota'      => $note . ' Se puede deshacer con action undo y este change_id (manda lo creado a la papelera).',
		);
	}

	private static function apply_duplicate( array $plan ) {
		$post = $plan['post'];
		$data = array(
			'post_type'      => (string) $post->post_type,
			'post_status'    => 'draft',
			'post_title'     => $plan['title'],
			'post_content'   => (string) $post->post_content,
			'post_excerpt'   => (string) $post->post_excerpt,
			'post_parent'    => (int) ( $post->post_parent ?? 0 ),
			'menu_order'     => (int) ( $post->menu_order ?? 0 ),
			'comment_status' => (string) ( $post->comment_status ?? 'closed' ),
			'ping_status'    => (string) ( $post->ping_status ?? 'closed' ),
			'post_password'  => (string) ( $post->post_password ?? '' ),
			'post_author'    => (int) get_current_user_id(),
		);
		$id = wp_insert_post( wp_slash( $data ), true );
		if ( is_wp_error( $id ) || ! $id ) {
			return self::error( 'create_failed', 'No pude crear la copia. No cambié nada.', 500 );
		}
		$id  = (int) $id;
		foreach ( function_exists( 'add_post_meta' ) ? $plan['fields'] : array() as $key => $values ) {
			foreach ( $values as $value ) {
				add_post_meta( $id, (string) $key, wp_slash( $value ) );
			}
		}
		foreach ( function_exists( 'get_object_taxonomies' ) ? (array) get_object_taxonomies( (string) $post->post_type ) : array() as $tax ) {
			$terms = wp_get_object_terms( (int) $post->ID, (string) $tax, array( 'fields' => 'ids' ) );
			if ( is_array( $terms ) && $terms ) {
				wp_set_object_terms( $id, array_map( 'intval', $terms ), (string) $tax );
			}
		}
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $id );
		}
		return self::created( 'duplicate', $id, 'La copia quedó en borrador: no se ve en el sitio hasta publicarla.' . self::omitted_words( $plan ) );
	}

	/** Lo que la copia no lleva por ser una clave, y lo que sí lleva y conviene revisar. */
	private static function omitted_words( array $plan ) {
		$names = array_map( function ( $key ) { return '«' . self::clip( $key, 40 ) . '»'; }, $plan['omitted'] );
		$rest  = count( $names ) - 5;
		$names = $rest > 0 ? array_merge( array_slice( $names, 0, 5 ), array( $rest . ' más' ) ) : $names;
		return ( $names ? ' No copio lo que guarda una clave: ' . self::join( $names ) . '; si la copia la necesita, hay que ponerla a mano.' : '' ) . ( $plan['inside'] ? ' Ojo: el texto o el diseño lleva algo que parece una clave, y la copia también lo llevará.' : '' );
	}

	private static function apply_field( array $plan ) {
		$post   = $plan['post'];
		$id     = (int) $post->ID;
		$key    = (string) $plan['key'];
		$change = self::add( array( 'action' => $plan['action'], 'post' => $id, 'title' => (string) $post->post_title, 'key' => $key, 'before' => $plan['have'], 'after' => '' ) );
		if ( 'delete_field' === $plan['action'] ) {
			delete_post_meta( $id, $key );
		} else {
			update_post_meta( $id, $key, wp_slash( (string) $plan['value'] ) );
		}
		$now = self::field_values( $id, $key );
		self::update_entry( $change, array( 'after' => md5( serialize( $now ) ) ) );
		$out = array( 'ok' => true, 'change_id' => $change, 'post_id' => $id, 'campo' => $key, 'nota' => 'Se puede deshacer con action undo y este change_id.' );
		if ( 'set_field' === $plan['action'] && ( 1 !== count( $now ) || (string) ( is_scalar( $now[0] ) ? $now[0] : '' ) !== (string) $plan['value'] ) ) {
			$out['aviso'] = 'WordPress guardó ese campo distinto de lo pedido. Revísalo con get; se puede deshacer.';
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer.                                                            */
	/* ------------------------------------------------------------------ */

	protected static function took_effect( array $entry ) {
		return '' !== (string) ( $entry['after'] ?? '' );
	}

	protected static function undo_check( array $entry ) {
		$action = (string) ( $entry['action'] ?? '' );
		$post   = get_post( (int) ( $entry['post'] ?? 0 ) );
		if ( ! $post || 'trash' === (string) $post->post_status ) {
			return self::error( 'gone', 'Ese contenido ya no existe o está en la papelera: no hay nada que deshacer ahí.', 412 );
		}
		$made = in_array( $action, array( 'create', 'duplicate' ), true );
		if ( ! current_user_can( $made ? 'delete_post' : 'edit_post', (int) $post->ID ) ) {
			return self::forbidden( 'Tu usuario no puede deshacer ese cambio.' );
		}
		$since = 'Después de ese cambio alguien volvió a cambiar ' . self::phrase( $post ) . ': no lo deshago para no borrar ese cambio.';
		if ( in_array( $action, array( 'set_field', 'delete_field' ), true ) ) {
			$key = (string) $entry['key'];
			if ( '' !== self::field_block( $post, $key, 'edit_post_meta' ) ) {
				return self::forbidden( 'Tu usuario no puede cambiar ese campo.' );
			}
			if ( md5( serialize( self::field_values( (int) $post->ID, $key ) ) ) !== (string) $entry['after'] ) {
				return self::error( 'changed_since', $since, 412 );
			}
			return array( 'post' => $post, 'state' => (string) $entry['after'] );
		}
		if ( ( $made ? self::whole( $post ) : self::hash( $post ) ) !== (string) $entry['after'] ) {
			return self::error( 'changed_since', $since, 412 );
		}
		if ( 'update' === $action ) {
			foreach ( array( 'title', 'content', 'excerpt' ) as $key ) {
				$column = self::COLUMNS[ $key ];
				$value  = array_key_exists( $key, (array) $entry['before'] ) ? (string) $entry['before'][ $key ] : (string) $post->$column;
				if ( self::would_save( $column, $value, (int) $post->ID ) !== $value ) {
					return self::error( 'filtered', 'Lo que había antes tiene código que tu usuario no puede publicar: no puedo regresarlo igual. Que lo deshaga quien administra el sitio.', 403 );
				}
			}
		}
		return array( 'post' => $post, 'state' => (string) $entry['after'] );
	}

	protected static function apply_undo( array $plan ) {
		$entry  = $plan['entry'];
		$post   = $plan['post'];
		$id     = (int) $post->ID;
		$action = (string) $entry['action'];
		if ( in_array( $action, array( 'create', 'duplicate' ), true ) ) {
			return self::throw_away( $post );
		}
		if ( in_array( $action, array( 'set_field', 'delete_field' ), true ) ) {
			$key = (string) $entry['key'];
			delete_post_meta( $id, $key );
			foreach ( (array) $entry['before'] as $value ) {
				add_post_meta( $id, $key, wp_slash( $value ) );
			}
			$now = self::field_values( $id, $key );
			if ( $now != $entry['before'] ) { // phpcs:ignore
				self::update_entry( (string) $entry['id'], array( 'after' => md5( serialize( $now ) ) ) );
				return self::error( 'undo_partial', 'No pude dejar el campo como estaba. Puedes pedir otra vez que lo deshaga.', 500 );
			}
			return array( 'ok' => true, 'post_id' => $id, 'campo' => $key, 'nota' => 'El campo quedó como estaba.' );
		}
		$done  = self::write( $id, (array) $entry['before'] );
		$now   = get_post( $id );
		$state = self::state( $now );
		$off   = array_filter( array_keys( (array) $entry['before'] ), function ( $key ) use ( $entry, $state ) { return 'date_gmt' !== $key && $state[ $key ] !== $entry['before'][ $key ]; } );
		if ( ! $done || $off ) {
			// A medias no cuenta como deshecho: se anota cómo quedó para poder intentarlo otra vez.
			self::update_entry( (string) $entry['id'], array( 'after' => self::hash( $now ) ) );
			return self::error( 'undo_partial', 'No pude regresar todo' . ( $off ? ' (faltó: ' . self::join( $off ) . ')' : '' ) . '. Lo de antes sigue guardado: puedes pedir otra vez que lo deshaga.', 500 );
		}
		return array( 'ok' => true, 'post_id' => $id, 'titulo' => (string) $now->post_title, 'nota' => 'Quedó como estaba antes de ese cambio.' );
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta, en llano.                                                */
	/* ------------------------------------------------------------------ */

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) || isset( $plan['nothing'] ) ) {
			return null;
		}
		switch ( $plan['action'] ) {
			case 'create':
				$type   = get_post_type_object( $plan['type'] );
				$values = $plan['values'];
				$text   = 'Voy a crear ' . self::type_word( $type ) . ' «' . self::clip( $values['title'] ) . '»';
				$text  .= 'pending' === $plan['status'] ? ', pendiente de revisión' : ' en borrador';
				$body   = self::summary( (string) ( $values['content'] ?? '' ), 120 );
				$text  .= '' !== $body ? ', con un texto que empieza: «' . $body . '».' : ', sin contenido todavía.';
				$text  .= ' No se ve en tu sitio hasta que se publique.';
				return self::with_parts( array( 'text' => $text, 'undo' => true ), '', $values['title'] . ' ' . ( $values['content'] ?? '' ) . ' ' . ( $values['excerpt'] ?? '' ) );
			case 'duplicate':
				$post = $plan['post'];
				return array( 'text' => 'Voy a hacer una copia de ' . self::phrase( $post ) . ' con el título «' . self::clip( $plan['title'] ) . '», en borrador' . ( self::is_builder( $post ) ? ' y con su diseño' : '' ) . '. La copia no se ve en tu sitio hasta que la publiques; la original no cambia.' . self::omitted_words( $plan ), 'undo' => true );
			case 'set_field':
				$have = $plan['have'];
				$text = $have ? 'Voy a cambiar el campo personalizado «' . self::clip( $plan['key'], 60 ) . '» de ' . self::phrase( $plan['post'] ) . ': hoy dice «' . self::clip( (string) $have[0], 100 ) . '» y dirá «' . self::clip( $plan['value'], 100 ) . '».' : 'Voy a crear el campo personalizado «' . self::clip( $plan['key'], 60 ) . '» en ' . self::phrase( $plan['post'] ) . ' con el valor «' . self::clip( $plan['value'], 100 ) . '».';
				return self::with_parts( array( 'text' => $text . self::field_warning( $plan['post'] ), 'undo' => true ), $have ? (string) $have[0] : '', $plan['value'] );
			case 'delete_field':
				$have = $plan['have'];
				$now  = 1 === count( $have ) && is_scalar( $have[0] ) ? ' (hoy dice «' . self::clip( (string) $have[0], 100 ) . '»)' : '';
				return array( 'text' => 'Voy a borrar el campo personalizado «' . self::clip( $plan['key'], 60 ) . '»' . $now . ' de ' . self::phrase( $plan['post'] ) . '.' . self::field_warning( $plan['post'] ), 'undo' => true );
		}
		$post  = $plan['post'];
		$parts = array();
		$notes = array();
		foreach ( $plan['changes'] as $key => $pair ) {
			$parts[] = self::change_words( $key, $pair[0], $pair[1], $post, $notes );
		}
		$text = 'Voy a cambiar ' . self::phrase( $post ) . ': ' . self::join( $parts ) . '.';
		$tail = '';
		if ( self::live( $post ) ) {
			$tail .= ' Está ' . self::status_word( $post ) . ': el cambio se verá enseguida.';
		}
		$old = '';
		$new = '';
		foreach ( array( 'title', 'content', 'excerpt' ) as $key ) {
			if ( isset( $plan['changes'][ $key ] ) ) {
				$old .= ' ' . $plan['changes'][ $key ][0];
				$new .= ' ' . $plan['changes'][ $key ][1];
			}
		}
		return self::with_parts( array( 'text' => $text, 'undo' => true ), $old, $new, $tail . ( $notes ? ' ' . implode( ' ', array_unique( $notes ) ) : '' ) . ' Se guarda cómo estaba.' );
	}

	private static function field_warning( $post ) {
		return self::live( $post ) ? ' Si tu tema o un complemento usan ese campo, el cambio se verá enseguida.' : '';
	}

	/** Un cambio en palabras, a partir de lo que hay y de lo que quedará. */
	private static function change_words( $key, $old, $new, $post, array &$notes ) {
		$she = self::female( $post );
		switch ( $key ) {
			case 'title':
				return 'su título será «' . self::clip( $new, 120 ) . '»';
			case 'content':
				return self::content_words( (string) $old, (string) $new );
			case 'excerpt':
				return '' === $new ? 'se queda sin resumen (hoy: «' . self::summary( $old, 100 ) . '»)' : 'su resumen será «' . self::summary( $new, 140 ) . '»';
			case 'slug':
				if ( self::live( $post ) ) {
					$notes[] = 'Los enlaces que apunten a la dirección de antes pueden dejar de funcionar.';
				}
				return 'su dirección pasa de «' . self::clip( $old, 80 ) . '» a «' . self::clip( $new, 80 ) . '»';
			case 'date':
				return 'su fecha pasa del ' . self::when( $old ) . ' al ' . self::when( $new );
			case 'comments':
				return $new ? 'se abren sus comentarios' : 'se cierran sus comentarios (los que ya tiene se quedan)';
			case 'pings':
				return $new ? 'acepta avisos de enlaces desde otros sitios' : 'deja de aceptar avisos de enlaces desde otros sitios';
			case 'format':
				$name = function_exists( 'get_post_format_string' ) ? (string) get_post_format_string( $new ) : (string) $new;
				return 'su formato será «' . self::clip( '' !== $name ? $name : (string) $new, 40 ) . '»';
			case 'sticky':
				return $new ? 'queda fij' . ( $she ? 'a' : 'o' ) . ' al principio del blog' : 'deja de estar fij' . ( $she ? 'a' : 'o' ) . ' al principio del blog';
		}
		return 'su número de orden pasa de ' . (int) $old . ' a ' . (int) $new;
	}

	/** El antes y el después del contenido, resumidos alrededor de lo que de verdad cambia. */
	private static function content_words( $old, $new ) {
		$a = self::summary( $old, 1000000 );
		$b = self::summary( $new, 1000000 );
		if ( '' === $b ) {
			// Sin texto no es sin contenido: puede quedar un video, una imagen o un dibujo.
			$left = Digitalisimo_AI_Content_Parts::seen( $new );
			$was  = '' !== $a ? ' (hoy empieza: «' . Digitalisimo_AI_Assistant_Tools::clip( $a, 120 ) . '»)' : '';
			return '' !== $left ? ( '' !== $was ? 'se queda sin texto' . $was . ', sólo con ' : 'cambia su contenido, que no tiene texto: queda ' ) . $left : 'se queda SIN contenido' . $was;
		}
		if ( '' === $a ) {
			return 'su contenido, ' . ( '' !== Digitalisimo_AI_Content_Parts::seen( $old ) ? 'hoy sin texto' : 'hoy vacío' ) . ', empezará: «' . Digitalisimo_AI_Assistant_Tools::clip( $b, 160 ) . '»';
		}
		if ( $a === $b ) {
			return 'cambia el formato de su contenido, no sus palabras';
		}
		$wa   = preg_split( '/\s+/u', $a );
		$wb   = preg_split( '/\s+/u', $b );
		$head = 0;
		while ( $head < count( $wa ) && $head < count( $wb ) && $wa[ $head ] === $wb[ $head ] ) {
			++$head;
		}
		$tail = 0;
		while ( $tail < count( $wa ) - $head && $tail < count( $wb ) - $head && $wa[ count( $wa ) - 1 - $tail ] === $wb[ count( $wb ) - 1 - $tail ] ) {
			++$tail;
		}
		$ma = implode( ' ', array_slice( $wa, $head, count( $wa ) - $head - $tail ) );
		$mb = implode( ' ', array_slice( $wb, $head, count( $wb ) - $head - $tail ) );
		$ma = Digitalisimo_AI_Assistant_Tools::clip( $ma, 140 );
		$mb = Digitalisimo_AI_Assistant_Tools::clip( $mb, 140 );
		if ( '' === $ma ) {
			return 'a su contenido se le agrega «' . $mb . '»';
		}
		if ( '' === $mb ) {
			return 'de su contenido se quita «' . $ma . '»';
		}
		return 'en su contenido, donde hoy dice «' . $ma . '» dirá «' . $mb . '»';
	}

	/** «5 de marzo de 2026 a las 10:30». */
	private static function when( $mysql ) {
		$months = array( 1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/', (string) $mysql, $m ) ) {
			return (string) $mysql;
		}
		return (int) $m[3] . ' de ' . $months[ (int) $m[2] ] . ' de ' . $m[1] . ' a las ' . $m[4] . ':' . $m[5];
	}

	/** Lo que hay y lo que vuelve al deshacer (ver Digitalisimo_AI_Sealed_Tool::returned()). */
	protected static function returned( array $plan ) {
		$entry  = $plan['entry'];
		$post   = $plan['post'];
		$action = (string) $entry['action'];
		if ( 'set_field' === $action || 'delete_field' === $action ) {
			return array( self::field_values( (int) $post->ID, (string) $entry['key'] ), $entry['before'] );
		}
		return 'update' === $action ? array( array( $post->post_title, $post->post_content, $post->post_excerpt ), array_intersect_key( (array) $entry['before'], self::COLUMNS ) ) : array( '', '' );
	}

	protected static function undo_card( array $plan ) {
		$entry = $plan['entry'];
		$post  = $plan['post'];
		switch ( (string) $entry['action'] ) {
			case 'create':
				return self::throw_card( self::phrase( $post ), ', que creé en ese cambio. Nadie ' . ( self::female( $post ) ? 'la' : 'lo' ) . ' cambió después.' );
			case 'duplicate':
				return self::throw_card( self::phrase( $post ), ', la copia que hice en ese cambio. La original no cambia.' );
			case 'set_field':
			case 'delete_field':
				return array( 'text' => 'Voy a dejar el campo personalizado «' . self::clip( (string) $entry['key'], 60 ) . '» de ' . self::phrase( $post ) . ' como estaba antes de mi cambio.', 'undo' => false );
		}
		return array( 'text' => 'Voy a dejar ' . self::phrase( $post ) . ' como estaba antes de mi cambio' . ( self::live( $post ) ? '. Se verá enseguida en tu sitio' : '' ) . '.', 'undo' => false );
	}
}
