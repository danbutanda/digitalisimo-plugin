<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-digitalisimo-ai-image-files.php';

/**
 * Publicar, programar y organizar entradas y páginas por su título (pedido del dueño del 2026-12-04: «el Asistente debe
 * poder hacer todo», sin mandar a la persona a hacerlo a mano). Sigue el molde de `digitalisimo-ia/post-terms`
 * (Digitalisimo_AI_Post_Terms): Ability pública para MCP, todo resuelto antes de escribir (también en el permiso),
 * tarjeta en llano armada por el servidor y deshacer con un registro propio.
 *
 * La Ability `digitalisimo-ia/post-manage`, para el Asistente y para el MCP del sitio:
 * - `search` (sólo lee): la entrada con su estado, su fecha programada, su contraseña (sólo si tiene), su página padre,
 *   su plantilla, su imagen principal y sus versiones anteriores (fecha y quién); las plantillas que ofrece el tema; las
 *   imágenes de la biblioteca que coinciden con `image`.
 * - `schedule` (en `date`, hora del sitio), `publish` (ya), `draft`, `private`, `password` y `remove_password`.
 * - `trash`, `restore` (sale de la papelera como estaba) y `delete` (para siempre, sólo lo que ya está en la papelera).
 * - `restore_revision` (`revision_id`, o la versión anterior distinta de la de ahora).
 * - `featured_image` (`image`: título o nombre de archivo, o `image_id`) y `remove_featured_image`.
 * - `image_text`: el texto alternativo (`alt`) y el título (`image_title`) de una imagen de la biblioteca.
 * - `image_resize` (una copia de `width` × `height`, `fit` crop o fit) e `image_rename` (`new_name`, o el del título):
 *   los archivos de una imagen, con Digitalisimo_AI_Image_Files; nunca destruyen la original.
 * - `undo` también deshace los cambios del Asistente a sus borradores (`draft_edit`: before_draft_edit()).
 * - `parent` (`parent`: el título de la página padre) y `remove_parent`.
 * - `template` (`template`: una de las que ofrece el tema, o «normal»).
 * - `undo`: deja como estaba lo que cambió una de estas acciones (`change_id`, o el último cambio de la persona). No
 *   deshace si alguien cambió después lo mismo. Borrar para siempre no se deshace, y la tarjeta lo dice.
 *
 * Permisos por acción: `edit_post` de la entrada; publicar, programar, hacer privada o poner contraseña piden además
 * `publish_posts` del tipo (en páginas, `publish_pages`), como la REST del núcleo; papelera y borrar, `delete_post`; el
 * texto de una imagen y ver la biblioteca, `upload_files` y `edit_post` de la imagen. El registro para deshacer
 * (CHANGES, sin carga automática) guarda números, fechas y la huella del contenido; de una contraseña, la nueva sólo
 * como huella y la de antes cifrada (para poder regresarla).
 *
 * Revisión crítica del 2026-12-04 (sondas en WordPress real): con la papelera apagada (`EMPTY_TRASH_DAYS` 0)
 * `wp_trash_post()` borra para siempre, así que «trash» pasa a borrar con casilla y sin deshacer; una plantilla que el
 * tema ya no ofrece hace fallar `wp_update_post()` DESPUÉS de escribir, así que pasa a la normal dentro del mismo cambio
 * (avisado y con deshacer); algo programado cuya fecha pasó sale de la papelera en borrador (nunca se publica solo);
 * cambiar el estado no vuelve a filtrar el contenido de quien no tiene `unfiltered_html`; la huella de una versión
 * incluye el diseño del constructor (`_elementor_data`).
 */
final class Digitalisimo_AI_Post_Manage {
	const NAME    = 'digitalisimo-ia/post-manage';
	const CHANGES = 'digitalisimo_ai_post_manage_changes';
	const MAX     = 100;
	const DAYS    = 30;
	/** Prefijo de sus errores: los 4xx salen antes de escribir (Digitalisimo_AI_Assistant_Tools::NOT_APPLIED_PREFIXES). */
	const ERR     = 'digitalisimo_ia_post_manage_';
	const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );
	const ACTIONS  = array( 'search', 'schedule', 'publish', 'draft', 'private', 'password', 'remove_password', 'trash', 'restore', 'delete', 'restore_revision', 'featured_image', 'remove_featured_image', 'image_text', 'image_resize', 'image_rename', 'parent', 'remove_parent', 'template', 'undo' );
	/** Las que trabajan sobre una imagen de la biblioteca (sin entrada). */
	const IMAGE_ACTIONS = array( 'image_text', 'image_resize', 'image_rename' );
	/** Las que cambian el estado, la fecha o la contraseña (los mismos campos y el mismo deshacer). */
	const STATUS_ACTIONS = array( 'schedule', 'publish', 'draft', 'private', 'password', 'remove_password' );
	/** Cómo se nombra el contenido en la frase y si es femenino. */
	const TYPES = array( 'post' => array( 'la entrada', true ), 'page' => array( 'la página', true ), 'product' => array( 'el producto', false ) );
	const STATUS_WORDS = array( 'publish' => 'publicad', 'future' => 'programad', 'draft' => 'en borrador', 'pending' => 'pendiente de revisión', 'private' => 'privad', 'trash' => 'en la papelera' );
	const DAYS_ES   = array( 'domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado' );
	const MONTHS_ES = array( 1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );
	/** Lo que la persona dice para volver a la plantilla de siempre. */
	const DEFAULT_TEMPLATE = array( 'default', 'normal', 'predeterminada', 'la normal', 'la de siempre', 'plantilla predeterminada', 'por defecto', 'ninguna' );
	/** Cuántos parecidos se revisan al buscar por título: si hay más, se pide precisar (nunca se elige entre unos cuantos). */
	const SCAN = 100;
	/** El diseño de una página del constructor: también cuenta para saber si dos versiones son iguales. */
	const BUILDER_META = '_elementor_data';
	/** Las acciones que pasan por wp_update_post() (y por eso por la validación de la plantilla del núcleo). */
	const SAVES_POST = array( 'schedule', 'publish', 'draft', 'private', 'password', 'remove_password', 'trash', 'restore', 'restore_revision', 'parent', 'remove_parent' );
	const TRASH_OFF = 'En este sitio la papelera está apagada: se borra para siempre y no se puede deshacer.';
	const PASSWORD_LOST = 'No puedo regresar la contraseña de antes; ponle una nueva.';
	/**
	 * Copias de un borrador antes de cada cambio que el Asistente le hace sin tarjeta (DRAFT_EDITORS y rehacer con
	 * `post_id`): `change_id` => título, contenido, extracto, diseño del constructor y ajustes de la página. Se guardan
	 * las últimas DRAFT_KEEP por borrador; `undo` con ese `change_id` lo deja como estaba (action `draft_edit`).
	 */
	const DRAFT_SNAPSHOTS = '_digitalisimo_ai_draft_snapshots';
	const DRAFT_KEEP      = 5;
	/** Los ajustes de la página del constructor (también los cambia update-page-settings). */
	const PAGE_SETTINGS   = '_elementor_page_settings';
	/** Lo que el modelo recibe tras cambiar un borrador: con qué se deshace (el nombre de la herramienta, aparte). */
	const DRAFT_UNDO_NOTE = 'Si la persona quiere regresar este cambio de su borrador: %s con action undo y change_id %s.';

	public static function init() {
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
		add_filter( 'elementor/mcp/server/tools', array( __CLASS__, 'server_tools' ) );
		add_filter( 'digitalisimo_ai_assistant_card', array( __CLASS__, 'card_filter' ), 10, 3 );
		add_filter( 'digitalisimo_ai_assistant_tool_kind', array( __CLASS__, 'kind' ), 10, 3 );
		add_filter( 'digitalisimo_ai_assistant_draft_mode', array( __CLASS__, 'draft_mode' ), 10, 4 );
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

	/**
	 * Buscar sólo lee; borrar para siempre (y la papelera cuando el sitio la tiene apagada) no tiene vuelta atrás:
	 * tarjeta con casilla. Lo demás es un cambio con deshacer, aunque la Ability se anote destructiva para el MCP.
	 */
	public static function kind( $kind, $name, $input ) {
		if ( self::NAME !== $name ) {
			return $kind;
		}
		$action = is_array( $input ) ? strtolower( (string) ( $input['action'] ?? '' ) ) : '';
		if ( 'search' === $action ) {
			return 'read';
		}
		if ( 'undo' !== $action && '' !== $action && is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			$plan = self::plan( $input );
			if ( is_array( $plan ) && isset( $plan['nothing'] ) ) {
				return 'read';
			}
		}
		return 'delete' === $action || ( 'trash' === $action && ! self::trash_on() ) ? 'destructive' : 'write';
	}

	/**
	 * ¿Manda WordPress a la papelera? Con `EMPTY_TRASH_DAYS` en 0, wp_trash_post() borra para siempre. El filtro
	 * `digitalisimo_ai_post_manage_trash_on` sólo puede apagarla (nunca prometer una papelera que no hay).
	 */
	public static function trash_on() {
		$on = ! defined( 'EMPTY_TRASH_DAYS' ) || self::trash_days_on( EMPTY_TRASH_DAYS );
		return $on && (bool) apply_filters( 'digitalisimo_ai_post_manage_trash_on', true );
	}

	/** Como wp_trash_post(): sólo un valor vacío (0, «0», «», false) apaga la papelera; un negativo o un texto, no. */
	public static function trash_days_on( $days ) {
		return (bool) $days;
	}

	public static function card_filter( $card, $name, $input ) {
		if ( is_array( $card ) || self::NAME !== $name ) {
			return $card;
		}
		return self::card( is_array( $input ) ? $input : array() );
	}

	public static function definition() {
		return array(
			'label'               => 'Publicar y organizar entradas y páginas',
			'description'         => 'Para una entrada, página o producto que se busca por su título (post) o por post_id: programarla (schedule, con date AAAA-MM-DD HH:MM en la hora del sitio), publicarla ya (publish), pasarla a borrador (draft), hacerla privada (private), ponerle contraseña (password, con password) o quitársela (remove_password); mandarla a la papelera (trash; si el sitio la tiene apagada, la borra para siempre y la tarjeta lo dice), sacarla de ahí (restore) o borrarla para siempre (delete, sólo si está en la papelera); regresarla a una versión anterior (restore_revision, con revision_id de search o la anterior); ponerle imagen principal (featured_image, con image: título o archivo de la biblioteca, o image_id) o quitársela (remove_featured_image); página padre (parent, con su título) o quitársela (remove_parent); plantilla del tema (template, o «normal»). Para una imagen de la biblioteca (image o image_id; sin post): image_text pone su texto alternativo (alt) y su título (image_title); image_resize hace una COPIA de width × height píxeles exactos (fit: crop recorta al centro, fit la encaja sin recortar), la original no cambia; image_rename cambia el nombre de su archivo (new_name, o el de su título) y, si el sitio la usa por su dirección, hace una copia con ese nombre. search sólo lee: cómo está la entrada, sus versiones, las plantillas y las imágenes que coinciden con image. Cada cambio lo confirma la persona y se deshace con undo (change_id, o el último de la persona); undo también regresa un cambio tuyo a un borrador (el change_id de la nota). Si el título, la imagen o la página padre coinciden con varios, no cambia nada y dice cuáles: pregunta cuál y vuelve a llamar con el post_id o el image_id de search. Quitar de la vista algo publicado (draft, private, trash) sólo si la persona lo pide, nunca como arreglo de un error.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'      => array( 'type' => 'string', 'enum' => self::ACTIONS ),
					'post'        => array( 'type' => 'string', 'maxLength' => 300, 'description' => 'Título de la entrada, página o producto (completo o una parte).' ),
					'post_id'     => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Número de la entrada, si ya lo sabes por search.' ),
					'post_type'   => array( 'type' => 'string', 'maxLength' => 40, 'description' => 'Tipo de contenido (post, page, product…), si lo sabes.' ),
					'date'        => array( 'type' => 'string', 'maxLength' => 40, 'description' => 'Fecha y hora para programar: AAAA-MM-DD HH:MM, en la hora del sitio (la que dijo la persona).' ),
					'password'    => array( 'type' => 'string', 'maxLength' => 255, 'description' => 'La contraseña que pidió la persona.' ),
					'revision_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'La versión a la que se regresa (de search).' ),
					'image'       => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Título o nombre de archivo de una imagen de la biblioteca.' ),
					'image_id'    => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Número de la imagen, si ya lo sabes por search.' ),
					'alt'         => array( 'type' => 'string', 'maxLength' => 300, 'description' => 'Texto alternativo de la imagen (lo que describe la foto).' ),
					'image_title' => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Título de la imagen en la biblioteca.' ),
					'width'       => array( 'type' => 'integer', 'minimum' => 16, 'maximum' => 5000, 'description' => 'Ancho de la copia, en píxeles.' ),
					'height'      => array( 'type' => 'integer', 'minimum' => 16, 'maximum' => 5000, 'description' => 'Alto de la copia, en píxeles.' ),
					'fit'         => array( 'type' => 'string', 'enum' => array( 'crop', 'fit' ) ),
					'new_name'    => array( 'type' => 'string', 'maxLength' => 120, 'description' => 'Nombre nuevo del archivo (sin la extensión).' ),
					'parent'      => array( 'type' => 'string', 'maxLength' => 300, 'description' => 'Título de la página padre.' ),
					'template'    => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Nombre de la plantilla del tema, o «normal».' ),
					'change_id'   => array( 'type' => 'string', 'maxLength' => 32, 'description' => 'El cambio a deshacer (lo devuelve cada cambio).' ),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( __CLASS__, 'execute' ),
			'permission_callback' => array( __CLASS__, 'permission' ),
			'meta'                => array(
				'show_in_rest' => true,
				// Puede borrar para siempre: destructiva para el MCP. En el Asistente, kind() dice acción por acción.
				'annotations'  => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			),
		);
	}

	/** Buscar: quien edita entradas. Lo demás: el plan completo, con sus permisos, antes de cualquier tarjeta. */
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

	/* ------------------------------------------------------------------ */
	/* Buscar.                                                              */
	/* ------------------------------------------------------------------ */

	private static function search( array $input ) {
		$types = self::types( (string) ( $input['post_type'] ?? '' ) );
		if ( is_wp_error( $types ) ) {
			return $types;
		}
		$out   = array( 'entradas' => array() );
		$title = self::clean( $input['post'] ?? '' );
		$posts = array();
		$all   = array_merge( self::STATUSES, array( 'trash' ) );
		if ( ! empty( $input['post_id'] ) ) {
			$post  = self::find_post( $input, $all );
			$posts = is_wp_error( $post ) ? array() : array( $post );
		} elseif ( '' !== $title ) {
			$found = self::posts_like( $title, $types, $all );
			$posts = $found['exact'] ? $found['exact'] : $found['like'];
			if ( ! $found['exact'] && $found['more'] ) {
				$out['hay_mas'] = 'Hay más de ' . self::SCAN . ' contenidos que se parecen a ese título: pídele a la persona el título completo o una parte más larga.';
			}
		}
		foreach ( array_slice( $posts, 0, 10 ) as $post ) {
			$out['entradas'][] = self::describe( $post );
		}
		if ( '' !== $title && ! $out['entradas'] ) {
			$out['nota'] = 'No hay ninguna entrada, página o producto con ese título que tu usuario pueda editar.';
		}
		if ( ! self::trash_on() ) {
			$out['papelera'] = 'apagada: mandar a la papelera borra para siempre';
		}
		$image = self::clean( $input['image'] ?? '' );
		if ( ( '' !== $image || ! empty( $input['image_id'] ) ) && ! current_user_can( 'upload_files' ) ) {
			// La biblioteca de medios sólo la ve quien puede subir archivos (como en el escritorio).
			$out['imagenes_nota'] = 'Tu usuario no puede ver la biblioteca de medios.';
		} elseif ( '' !== $image || ! empty( $input['image_id'] ) ) {
			$out['imagenes'] = array();
			foreach ( array_slice( self::images_like( $input ), 0, 10 ) as $att ) {
				$out['imagenes'][] = array( 'image_id' => (int) $att->ID, 'titulo' => self::title( $att ), 'archivo' => self::file_name( $att ), 'texto_alternativo' => (string) get_post_meta( (int) $att->ID, '_wp_attachment_image_alt', true ) );
			}
		}
		$last = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$post                 = get_post( (int) $last['post'] );
			$out['ultimo_cambio'] = array( 'change_id' => $last['id'], 'entrada' => $post ? self::title( $post ) : '' );
		}
		return $out;
	}

	/** Cómo está una entrada, para el modelo (sin la contraseña). */
	private static function describe( $post ) {
		$row = array(
			'post_id'  => (int) $post->ID,
			'titulo'   => self::title( $post ),
			'tipo'     => self::type_word( $post->post_type ),
			'estado'   => self::status_word( $post ),
		);
		if ( 'future' === $post->post_status ) {
			$row['se_publica'] = self::when( self::post_time( $post ) );
		}
		$row['con_contrasena'] = '' !== (string) ( $post->post_password ?? '' );
		$thumb                 = (int) get_post_meta( (int) $post->ID, '_thumbnail_id', true );
		$att                   = $thumb > 0 ? get_post( $thumb ) : null;
		$row['imagen_principal'] = $att ? self::title( $att ) : '';
		if ( self::hierarchical( $post->post_type ) ) {
			$parent        = (int) ( $post->post_parent ?? 0 ) > 0 ? get_post( (int) $post->post_parent ) : null;
			$row['dentro_de'] = $parent ? self::title( $parent ) : '';
		}
		$templates = self::templates( $post );
		if ( $templates ) {
			$current                    = (string) get_post_meta( (int) $post->ID, '_wp_page_template', true );
			$row['plantilla']           = isset( $templates[ $current ] ) ? $templates[ $current ] : 'normal';
			$row['plantillas_del_tema'] = array_values( array_merge( array( 'normal' ), $templates ) );
		}
		$row['versiones'] = array();
		foreach ( array_slice( self::revisions( $post ), 0, 10 ) as $rev ) {
			$row['versiones'][] = array( 'revision_id' => (int) $rev->ID, 'fecha' => self::when( self::post_time( $rev, 'post_modified' ) ), 'quien' => self::user_name( (int) $rev->post_author ), 'igual_a_la_de_ahora' => self::hash( $rev ) === self::hash( $post ) );
		}
		return $row;
	}

	/* ------------------------------------------------------------------ */
	/* El plan de un cambio (sin escribir nada).                            */
	/* ------------------------------------------------------------------ */

	/**
	 * @return array|WP_Error `action`, `post` y, según la acción, `fields` (campo => array( antes, después )), `time`,
	 *                        `revision`, `image`, `parent`, `template` o el error que impide hacerlo.
	 */
	public static function plan( array $input ) {
		$action = strtolower( (string) ( $input['action'] ?? '' ) );
		if ( ! in_array( $action, self::ACTIONS, true ) || in_array( $action, array( 'search', 'undo' ), true ) ) {
			return self::error( 'action', 'Esa acción no existe.' );
		}
		if ( 'image_text' === $action ) {
			return self::plan_image_text( $input );
		}
		if ( in_array( $action, array( 'image_resize', 'image_rename' ), true ) ) {
			return self::plan_image_file( $action, $input );
		}
		$statuses = in_array( $action, array( 'restore', 'delete' ), true ) ? array( 'trash' ) : self::STATUSES;
		$post     = self::find_post( $input, $statuses );
		if ( is_wp_error( $post ) && in_array( $action, array( 'restore', 'delete' ), true ) && self::ERR . 'not_found' === $post->get_error_code() ) {
			// Fuera de la papelera: borrar para siempre o sacarla de ahí no aplica (nunca se borra algo a la vista).
			$live = self::find_post( $input, self::STATUSES );
			if ( ! is_wp_error( $live ) ) {
				return 'delete' === $action
					? self::error( 'not_in_trash', self::ucfirst( self::phrase( $live ) ) . ' no está en la papelera: sólo se puede borrar para siempre lo que ya está ahí. ' . ( self::trash_on() ? 'Si de verdad quieres quitarla, primero va a la papelera (de ahí se puede recuperar).' : 'En este sitio la papelera está apagada: mandarla ahí la borra para siempre y no se puede deshacer.' ) )
					: self::error( 'not_in_trash', self::ucfirst( self::phrase( $live ) ) . ' no está en la papelera: ya está ' . self::status_word( $live ) . '.' );
			}
		}
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$type = get_post_type_object( $post->post_type );
		$plan = array( 'action' => $action, 'post' => $post, 'type' => $type, 'fields' => array() );
		$plan = self::plan_action( $plan, $input );
		return is_wp_error( $plan ) || isset( $plan['nothing'] ) ? $plan : self::template_reset( $plan );
	}

	private static function plan_action( array $plan, array $input ) {
		$action = $plan['action'];
		$post   = $plan['post'];
		if ( in_array( $action, self::STATUS_ACTIONS, true ) ) {
			return self::plan_status( $plan, $input );
		}
		switch ( $action ) {
			case 'trash':
			case 'restore':
			case 'delete':
				if ( ! current_user_can( 'delete_post', (int) $post->ID ) ) {
					return self::error( 'delete_forbidden', 'Tu usuario no puede mandar a la papelera ni borrar ' . self::phrase( $post ) . '.', 403 );
				}
				if ( 'trash' === $action && 'trash' === $post->post_status ) {
					return self::nothing( self::ucfirst( self::phrase( $post ) ) . ' ya está en la papelera.' );
				}
				if ( 'restore' === $action ) {
					$plan = self::untrash_plan( $plan, self::trashed_status( $post ) );
				}
				return $plan;
			case 'restore_revision':
				return self::plan_revision( $plan, $input );
			case 'featured_image':
			case 'remove_featured_image':
				return self::plan_featured( $plan, $input );
			case 'parent':
			case 'remove_parent':
				return self::plan_parent( $plan, $input );
			case 'template':
				return self::plan_template( $plan, $input );
		}
		return self::error( 'action', 'Esa acción no existe.' );
	}

	/**
	 * El plan para la huella del segundo paso del MCP (Digitalisimo_AI_Confirm): «publicar ahora» lleva la fecha de este
	 * segundo, que sería otra en la segunda llamada; lo demás del plan (y la fecha que tenía) queda igual.
	 */
	public static function confirm_plan( $plan ) {
		if ( is_array( $plan ) && ! empty( $plan['dated_now'] ) && isset( $plan['fields'] ) && is_array( $plan['fields'] ) ) {
			foreach ( array( 'post_date', 'post_date_gmt' ) as $key ) {
				if ( isset( $plan['fields'][ $key ] ) && is_array( $plan['fields'][ $key ] ) ) {
					$plan['fields'][ $key ] = array( $plan['fields'][ $key ][0] ?? '', 'now' );
				}
			}
		}
		return $plan;
	}

	/**
	 * Al salir de la papelera vuelve con el estado que tenía, salvo algo programado cuya fecha ya pasó: WordPress lo
	 * publicaría en ese momento, así que queda en borrador (y la tarjeta lo dice).
	 */
	private static function untrash_plan( array $plan, $status ) {
		$plan['back']    = $status;
		$plan['expired'] = 0;
		if ( 'future' === $status ) {
			$time = self::post_time( $plan['post'] );
			if ( $time && $time <= time() + 60 ) {
				$plan['back']    = 'draft';
				$plan['expired'] = $time;
			}
		}
		return $plan;
	}

	/**
	 * Una plantilla que el tema ya no ofrece (de un tema anterior) hace que wp_update_post() falle DESPUÉS de guardar, o
	 * que la cambie a la normal sin decirlo. Se resuelve antes: pasa a la normal dentro del mismo cambio, se dice en la
	 * tarjeta y se deshace con él.
	 */
	private static function template_reset( array $plan ) {
		if ( ! in_array( $plan['action'], self::SAVES_POST, true ) || ( 'trash' === $plan['action'] && ! self::trash_on() ) ) {
			return $plan;
		}
		$old = (string) get_post_meta( (int) $plan['post']->ID, '_wp_page_template', true );
		if ( self::template_ok( $plan['post'], $old ) ) {
			return $plan;
		}
		$plan['reset_template'] = $old;
		if ( ! in_array( $plan['action'], array( 'trash', 'restore', 'restore_revision' ), true ) ) {
			$plan['fields']['_wp_page_template'] = array( $old, 'default' );
		}
		return $plan;
	}

	private static function template_ok( $post, $template ) {
		$template = (string) $template;
		if ( '' === $template || 'default' === $template ) {
			return true;
		}
		$list = self::templates( $post );
		return isset( $list[ $template ] );
	}

	private static function plan_status( array $plan, array $input ) {
		$post   = $plan['post'];
		$action = $plan['action'];
		$now    = array( 'post_status' => (string) $post->post_status, 'post_date' => (string) ( $post->post_date ?? '' ), 'post_date_gmt' => (string) ( $post->post_date_gmt ?? '' ), 'post_password' => (string) ( $post->post_password ?? '' ) );
		$after  = $now;
		// Como la REST del núcleo: poner contraseña también pide poder publicar.
		$publishes = in_array( $action, array( 'schedule', 'publish', 'private', 'password' ), true );
		if ( $publishes && ! current_user_can( self::cap( $plan['type'], 'publish_posts' ) ) ) {
			return 'password' === $action
				? self::error( 'publish_forbidden', 'Tu usuario no puede ponerle contraseña a ' . self::phrase( $post ) . ' (eso lo puede hacer quien publica en el sitio).', 403 )
				: self::error( 'publish_forbidden', 'Tu usuario no puede publicar ' . self::phrase( $post ) . ' (eso lo puede hacer quien edita o administra el sitio). Puede dejarla lista en borrador.', 403 );
		}
		switch ( $action ) {
			case 'schedule':
				$time = self::parse_date( $input['date'] ?? '' );
				if ( is_wp_error( $time ) ) {
					return $time;
				}
				$plan['time']           = $time;
				$after['post_status']   = 'future';
				$after['post_date']     = self::local( $time );
				$after['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', $time );
				break;
			case 'publish':
				if ( 'publish' === $now['post_status'] ) {
					return self::nothing( self::ucfirst( self::phrase( $post ) ) . ' ya está ' . self::adj( 'publicad', $post ) . ': no hay nada que cambiar.' );
				}
				$after['post_status'] = 'publish';
				if ( 'private' !== $now['post_status'] ) {
					// Como «Publicar ahora» del editor: lo programado o en borrador sale con la fecha de hoy.
					$after['post_date']     = self::local( time() );
					$after['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', time() );
					$plan['dated_now']      = true;
				}
				break;
			case 'draft':
				if ( 'draft' === $now['post_status'] ) {
					return self::nothing( self::ucfirst( self::phrase( $post ) ) . ' ya está en borrador.' );
				}
				$after['post_status'] = 'draft';
				break;
			case 'private':
				if ( 'private' === $now['post_status'] ) {
					return self::nothing( self::ucfirst( self::phrase( $post ) ) . ' ya es ' . self::adj( 'privad', $post ) . '.' );
				}
				// WordPress no deja que algo privado tenga además contraseña.
				$after['post_status']   = 'private';
				$after['post_password'] = '';
				break;
			case 'password':
				$password = is_scalar( $input['password'] ?? null ) ? trim( (string) $input['password'] ) : '';
				if ( '' === $password ) {
					return self::error( 'missing_password', 'Falta la contraseña que quiere poner la persona.' );
				}
				if ( strlen( $password ) > 255 || preg_match( '/[\x00-\x1F\x7F]/', $password ) ) {
					return self::error( 'bad_password', 'Esa contraseña es demasiado larga o trae caracteres que no se pueden escribir.' );
				}
				if ( $password === $now['post_password'] ) {
					return self::nothing( self::ucfirst( self::phrase( $post ) ) . ' ya tiene esa contraseña.' );
				}
				$after['post_password'] = $password;
				if ( 'private' === $now['post_status'] ) {
					$after['post_status'] = 'publish';
				}
				break;
			case 'remove_password':
				if ( '' === $now['post_password'] ) {
					return self::nothing( self::ucfirst( self::phrase( $post ) ) . ' no tiene contraseña.' );
				}
				$after['post_password'] = '';
				break;
		}
		foreach ( $now as $key => $value ) {
			if ( $value !== $after[ $key ] ) {
				$plan['fields'][ $key ] = array( $value, $after[ $key ] );
			}
		}
		if ( ! $plan['fields'] ) {
			return self::nothing( self::ucfirst( self::phrase( $post ) ) . ' ya está así: no hay nada que cambiar.' );
		}
		return $plan;
	}

	private static function plan_revision( array $plan, array $input ) {
		$post = $plan['post'];
		if ( function_exists( 'wp_revisions_enabled' ) && ! wp_revisions_enabled( $post ) ) {
			return self::error( 'no_revisions', 'Tu sitio no guarda versiones anteriores de ' . self::phrase( $post ) . ', así que no hay a cuál regresar.' );
		}
		$list   = self::revisions( $post );
		$id     = (int) ( $input['revision_id'] ?? 0 );
		$chosen = null;
		foreach ( $list as $rev ) {
			if ( $id > 0 ? (int) $rev->ID === $id : self::hash( $rev ) !== self::hash( $post ) ) {
				$chosen = $rev;
				break;
			}
		}
		if ( ! $chosen ) {
			return self::error( 'revision_not_found', $id > 0 ? 'No encontré esa versión de ' . self::phrase( $post ) . '. Busca sus versiones de nuevo.' : self::ucfirst( self::phrase( $post ) ) . ' no tiene versiones anteriores distintas de la de ahora.' );
		}
		if ( self::hash( $chosen ) === self::hash( $post ) ) {
			return self::nothing( 'Esa versión es igual a la de ahora: no hay nada que regresar.' );
		}
		$plan['revision'] = $chosen;
		return $plan;
	}

	private static function plan_featured( array $plan, array $input ) {
		$post = $plan['post'];
		if ( ! current_user_can( 'edit_post', (int) $post->ID ) ) {
			return self::error( 'edit_forbidden', 'Tu usuario no puede editar ' . self::phrase( $post ) . '.', 403 );
		}
		if ( function_exists( 'post_type_supports' ) && ! post_type_supports( $post->post_type, 'thumbnail' ) ) {
			return self::error( 'no_thumbnail', 'En tu sitio ' . self::plural( $post->post_type ) . ' no llevan imagen principal.' );
		}
		$now = (int) get_post_meta( (int) $post->ID, '_thumbnail_id', true );
		if ( 'remove_featured_image' === $plan['action'] ) {
			if ( $now <= 0 ) {
				return self::nothing( self::ucfirst( self::phrase( $post ) ) . ' no tiene imagen principal.' );
			}
			$plan['fields']['_thumbnail_id'] = array( $now, 0 );
			return $plan;
		}
		$image = self::find_image( $input );
		if ( is_wp_error( $image ) ) {
			return $image;
		}
		if ( (int) $image->ID === $now ) {
			return self::nothing( self::ucfirst( self::phrase( $post ) ) . ' ya tiene esa imagen principal.' );
		}
		$plan['image']                   = $image;
		$plan['fields']['_thumbnail_id'] = array( $now, (int) $image->ID );
		return $plan;
	}

	private static function plan_image_text( array $input ) {
		$image = self::find_image( $input );
		if ( is_wp_error( $image ) ) {
			return $image;
		}
		if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', (int) $image->ID ) ) {
			return self::error( 'media_forbidden', 'Tu usuario no puede cambiar las imágenes de la biblioteca (eso lo puede hacer quien sube archivos al sitio).', 403 );
		}
		$plan = array( 'action' => 'image_text', 'post' => $image, 'image' => $image, 'type' => get_post_type_object( 'attachment' ), 'fields' => array() );
		if ( array_key_exists( 'alt', $input ) && is_scalar( $input['alt'] ) ) {
			$alt = self::clean( $input['alt'], 300 );
			$now = (string) get_post_meta( (int) $image->ID, '_wp_attachment_image_alt', true );
			if ( $alt !== $now ) {
				$plan['fields']['_wp_attachment_image_alt'] = array( $now, $alt );
			}
		}
		if ( array_key_exists( 'image_title', $input ) && is_scalar( $input['image_title'] ) ) {
			$title = self::clean( $input['image_title'] );
			if ( '' !== $title && $title !== (string) $image->post_title ) {
				$plan['fields']['post_title'] = array( (string) $image->post_title, $title );
			}
		}
		if ( ! $plan['fields'] ) {
			return ! array_key_exists( 'alt', $input ) && ! array_key_exists( 'image_title', $input ) ? self::error( 'nothing', 'Falta el texto alternativo o el título que quiere ponerle a la imagen.' ) : self::nothing( 'La imagen ya tiene ese texto: no hay nada que cambiar.' );
		}
		return $plan;
	}

	/** Una copia de otra medida o el nombre del archivo de una imagen (Digitalisimo_AI_Image_Files). */
	private static function plan_image_file( $action, array $input ) {
		$image = self::find_image( $input );
		if ( is_wp_error( $image ) ) {
			return $image;
		}
		if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', (int) $image->ID ) ) {
			return self::error( 'media_forbidden', 'Tu usuario no puede cambiar las imágenes de la biblioteca (eso lo puede hacer quien sube archivos al sitio).', 403 );
		}
		$file = 'image_resize' === $action ? Digitalisimo_AI_Image_Files::plan_resize( $image, $input ) : Digitalisimo_AI_Image_Files::plan_rename( $image, $input );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( isset( $file['nothing'] ) ) {
			return self::nothing( $file['nothing'] );
		}
		return array( 'action' => $action, 'post' => $image, 'image' => $image, 'type' => get_post_type_object( 'attachment' ), 'fields' => array(), 'file' => $file );
	}

	/** Aplica una acción de archivos de imagen y la anota para deshacerla. */
	private static function apply_image_file( array $plan ) {
		$image = $plan['image'];
		$file  = $plan['file'];
		$entry = array( 'id' => self::new_id(), 'time' => time(), 'user' => (int) get_current_user_id(), 'action' => $plan['action'], 'post' => (int) $image->ID, 'before' => array(), 'after' => array(), 'undone' => 0, 'source' => (int) $image->ID );
		if ( 'image_resize' === $plan['action'] || ! empty( $file['copy'] ) ) {
			$copy = 'image_resize' === $plan['action'] ? Digitalisimo_AI_Image_Files::resize( $image, $file ) : Digitalisimo_AI_Image_Files::copy_named( $image, $file );
			if ( is_wp_error( $copy ) ) {
				return $copy;
			}
			$entry['post'] = (int) $copy;
			$entry['copy'] = true;
			self::add( $entry );
			$meta = wp_get_attachment_metadata( (int) $copy );
			$out  = array( 'ok' => true, 'change_id' => $entry['id'], 'copia' => true, 'image_id' => (int) $copy, 'imagen' => self::title( get_post( (int) $copy ) ), 'archivo' => self::file_name( get_post( (int) $copy ) ), 'url' => (string) wp_get_attachment_url( (int) $copy ) );
			if ( is_array( $meta ) && ! empty( $meta['width'] ) ) {
				$out['medida'] = (int) $meta['width'] . ' × ' . (int) $meta['height'];
			}
			$out['nota'] = ( empty( $file['uses'] ) ? '' : 'La imagen se usa en ' . Digitalisimo_AI_Image_Files::join( $file['uses'] ) . ', así que la original quedó igual y ésta es una copia con el nombre nuevo. ' ) . 'Se puede deshacer con action undo y este change_id (borra la copia si nadie la usa).';
			return $out;
		}
		$before = (string) get_post_meta( (int) $image->ID, '_wp_attached_file', true );
		$done   = Digitalisimo_AI_Image_Files::rename( $image, $file );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$entry['before'] = array( '_wp_attached_file' => $before );
		$entry['after']  = self::read( (int) $image->ID, array( '_wp_attached_file' ) );
		$entry['moves']  = $file['moves'];
		$entry['dir']    = $file['dir'];
		self::add( $entry );
		return array( 'ok' => true, 'change_id' => $entry['id'], 'imagen' => self::title( $image ), 'archivo' => self::file_name( get_post( (int) $image->ID ) ), 'url' => (string) wp_get_attachment_url( (int) $image->ID ), 'nota' => 'Se puede deshacer con action undo y este change_id.' );
	}

	private static function plan_parent( array $plan, array $input ) {
		$post = $plan['post'];
		if ( ! self::hierarchical( $post->post_type ) ) {
			return self::error( 'not_hierarchical', 'Sólo las páginas pueden ir dentro de otra; ' . self::phrase( $post ) . ' no.' );
		}
		if ( ! current_user_can( 'edit_post', (int) $post->ID ) ) {
			return self::error( 'edit_forbidden', 'Tu usuario no puede editar ' . self::phrase( $post ) . '.', 403 );
		}
		$now = (int) ( $post->post_parent ?? 0 );
		if ( 'remove_parent' === $plan['action'] ) {
			if ( $now <= 0 ) {
				return self::nothing( self::ucfirst( self::phrase( $post ) ) . ' no está dentro de ninguna otra página.' );
			}
			$plan['fields']['post_parent'] = array( $now, 0 );
			return $plan;
		}
		$title = self::clean( $input['parent'] ?? '' );
		if ( '' === $title ) {
			return self::error( 'missing_parent', 'Falta el título de la página dentro de la que va.' );
		}
		$found = self::posts_like( $title, array( $post->post_type ), self::STATUSES, false );
		if ( ! $found['exact'] && $found['more'] ) {
			return self::error( 'too_many', 'Hay más de ' . self::SCAN . ' páginas que se parecen a «' . self::clip( $title ) . '». Hace falta el título completo de la página padre.' );
		}
		$list  = array_values(
			array_filter(
				$found['exact'] ? $found['exact'] : $found['like'],
				function ( $p ) use ( $post ) {
					return (int) $p->ID !== (int) $post->ID;
				}
			)
		);
		if ( ! $list ) {
			return self::error( 'parent_not_found', 'No encontré ninguna página que se llame «' . self::clip( $title ) . '».' );
		}
		if ( count( $list ) > 1 ) {
			return self::error( 'ambiguous_parent', 'Hay ' . count( $list ) . ' páginas que se llaman parecido a «' . self::clip( $title ) . '»: ' . self::list_posts( $list ) . '. Hace falta saber cuál es.' );
		}
		$parent = $list[0];
		// Nunca dentro de sí misma ni de una de sus páginas hijas (se haría un círculo).
		for ( $up = $parent, $guard = 0; $up && $guard < 50; $guard++ ) {
			if ( (int) $up->ID === (int) $post->ID ) {
				return self::error( 'parent_loop', self::ucfirst( self::phrase( $parent ) ) . ' ya está dentro de ' . self::phrase( $post ) . ': no puede ir al revés.' );
			}
			$up = (int) ( $up->post_parent ?? 0 ) > 0 ? get_post( (int) $up->post_parent ) : null;
		}
		if ( (int) $parent->ID === $now ) {
			return self::nothing( self::ucfirst( self::phrase( $post ) ) . ' ya está dentro de «' . self::clip( self::title( $parent ) ) . '».' );
		}
		$plan['parent']                = $parent;
		$plan['fields']['post_parent'] = array( $now, (int) $parent->ID );
		return $plan;
	}

	private static function plan_template( array $plan, array $input ) {
		$post = $plan['post'];
		if ( ! current_user_can( 'edit_post', (int) $post->ID ) ) {
			return self::error( 'edit_forbidden', 'Tu usuario no puede editar ' . self::phrase( $post ) . '.', 403 );
		}
		$templates = self::templates( $post );
		$wanted    = self::clean( $input['template'] ?? '' );
		if ( '' === $wanted ) {
			return self::error( 'missing_template', 'Falta qué plantilla quiere.' );
		}
		$file = null;
		if ( in_array( self::norm( $wanted ), self::DEFAULT_TEMPLATE, true ) ) {
			$file = 'default';
		} else {
			foreach ( $templates as $key => $name ) {
				if ( (string) $key === $wanted || self::norm( $name ) === self::norm( $wanted ) ) {
					$file = (string) $key;
					break;
				}
			}
		}
		if ( null === $file ) {
			$names = array_map(
				function ( $name ) {
					return '«' . self::clip( $name ) . '»';
				},
				array_values( $templates )
			);
			$names[] = 'la normal';
			return self::error( 'template_not_found', 'Tu tema no tiene una plantilla «' . self::clip( $wanted ) . '» para ' . self::plural( $post->post_type ) . '. Tiene ' . self::join( $names ) . '.' );
		}
		$now = (string) get_post_meta( (int) $post->ID, '_wp_page_template', true );
		$now = '' === $now ? 'default' : $now;
		if ( $now === $file || ( 'default' === $file && ! isset( $templates[ $now ] ) ) ) {
			return self::nothing( self::ucfirst( self::phrase( $post ) ) . ' ya usa esa plantilla.' );
		}
		$plan['template']                    = 'default' === $file ? '' : (string) $templates[ $file ];
		$plan['fields']['_wp_page_template'] = array( $now, $file );
		return $plan;
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar.                                                             */
	/* ------------------------------------------------------------------ */

	private static function apply( array $plan ) {
		$post   = $plan['post'];
		$id     = (int) $post->ID;
		$action = $plan['action'];
		if ( in_array( $action, array( 'image_resize', 'image_rename' ), true ) ) {
			return self::apply_image_file( $plan );
		}
		$entry  = array( 'id' => self::new_id(), 'time' => time(), 'user' => (int) get_current_user_id(), 'action' => $action, 'post' => $id, 'before' => array(), 'after' => array(), 'undone' => 0 );
		switch ( $action ) {
			case 'delete':
				$done = wp_delete_post( $id, true );
				if ( ! $done ) {
					return self::error( 'delete_failed', 'No pude borrar ' . self::phrase( $post ) . '. Sigue en la papelera.', 500 );
				}
				return array( 'ok' => true, 'entrada' => self::title( $post ), 'nota' => 'Se borró para siempre: no se puede deshacer.' );
			case 'trash':
				if ( ! self::trash_on() ) {
					// Sin papelera, wp_trash_post() borraría igual: se dice y se hace como lo que es.
					$done = wp_delete_post( $id, true );
					if ( ! $done ) {
						return self::error( 'delete_failed', 'No pude borrar ' . self::phrase( $post ) . '. Sigue igual.', 500 );
					}
					return array( 'ok' => true, 'entrada' => self::title( $post ), 'nota' => 'La papelera del sitio está apagada: se borró para siempre y no se puede deshacer.' );
				}
				$was  = (string) $post->post_status;
				$done = self::unfiltered(
					function () use ( $id ) {
						return function_exists( 'wp_trash_post' ) ? wp_trash_post( $id ) : false;
					}
				);
				if ( ! $done ) {
					return self::error( 'trash_failed', 'No pude mandar ' . self::phrase( $post ) . ' a la papelera. No cambié nada.', 500 );
				}
				$entry['before']['post_status'] = $was;
				$entry['after']['post_status']  = 'trash';
				break;
			case 'restore':
				$done = self::untrash( $id, (string) $plan['back'] );
				if ( ! $done ) {
					return self::error( 'restore_failed', 'No pude sacar ' . self::phrase( $post ) . ' de la papelera.', 500 );
				}
				$entry['before']['post_status'] = 'trash';
				$entry['after']['post_status']  = (string) get_post( $id )->post_status;
				break;
			case 'restore_revision':
				// La versión de ahora queda guardada antes de regresar: es a la que vuelve «deshacer». Mientras tanto no se
				// recorta el historial (con un tope de versiones, guardar la de ahora borraría justo la pedida).
				$hash_before = self::hash( $post );
				$keep_all    = self::keep_revisions();
				if ( function_exists( 'wp_save_post_revision' ) ) {
					wp_save_post_revision( $id );
				}
				$back = self::revision_like( $post );
				if ( ! $back && function_exists( '_wp_put_post_revision' ) ) {
					// WordPress no guarda una versión si sólo cambió el diseño del constructor: se guarda a mano.
					$made = _wp_put_post_revision( get_post( $id ) );
					$back = $made && ! is_wp_error( $made ) ? self::revision_like( $post ) : 0;
				}
				$done = $back ? wp_restore_post_revision( (int) $plan['revision']->ID ) : false;
				self::keep_revisions( $keep_all );
				if ( ! $back ) {
					return self::error( 'revision_failed', 'No pude guardar la versión de ahora antes de regresar. No cambié nada.', 500 );
				}
				if ( ! $done || is_wp_error( $done ) ) {
					return self::error( 'revision_failed', 'No pude regresar a esa versión. No cambié nada.', 500 );
				}
				$entry['before']['hash']     = $hash_before;
				$entry['before']['revision'] = $back;
				$entry['after']['hash']      = self::hash( get_post( $id ) );
				break;
			default:
				$done = self::write( $id, self::column( $plan['fields'], 1 ) );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				$entry['before'] = self::column( $plan['fields'], 0 );
				// Lo que quedó de verdad (WordPress puede ajustar una fecha o un estado al guardar).
				$entry['after'] = self::read( $id, array_keys( $plan['fields'] ) );
		}
		if ( isset( $plan['reset_template'] ) && ! array_key_exists( '_wp_page_template', $entry['before'] ) ) {
			// La papelera, sacarla o regresar una versión: WordPress pasó la plantilla a la normal; deshacer la regresa.
			$entry['before']['_wp_page_template'] = (string) $plan['reset_template'];
			$entry['after']['_wp_page_template']  = self::read( $id, array( '_wp_page_template' ) )['_wp_page_template'];
		}
		$entry = self::seal_entry( $entry );
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $id );
		}
		self::add( $entry );
		$now = get_post( $id );
		$out = array( 'ok' => true, 'change_id' => $entry['id'], 'entrada' => self::title( $now ) );
		if ( 'attachment' !== $now->post_type ) {
			$out['estado'] = self::status_word( $now );
			if ( 'future' === $now->post_status ) {
				$out['se_publica'] = self::when( self::post_time( $now ) );
			}
		}
		$out['nota'] = 'Se puede deshacer con action undo y este change_id.';
		return $out;
	}

	/** Escribe campos de la entrada y metadatos; un error 500 si WordPress no lo guardó. */
	private static function write( $id, array $values, $undo = false ) {
		$post_fields = array( 'post_status', 'post_date', 'post_date_gmt', 'post_password', 'post_parent', 'post_title' );
		$data        = array( 'ID' => (int) $id );
		// Sólo al deshacer la contraseña viene cifrada del registro; una nueva se guarda tal cual la escribió la persona.
		if ( $undo && array_key_exists( 'post_password', $values ) ) {
			$values['post_password'] = self::unseal( (string) $values['post_password'] );
			if ( null === $values['post_password'] ) {
				return self::error( 'password_lost', self::PASSWORD_LOST, 409 );
			}
		}
		foreach ( $values as $key => $value ) {
			if ( in_array( $key, $post_fields, true ) ) {
				$data[ $key ] = $value;
			}
		}
		if ( isset( $data['post_date'] ) || isset( $data['post_status'] ) ) {
			$data['edit_date'] = true;
		}
		$raw_template = null;
		if ( count( $data ) > 1 ) {
			$post = get_post( (int) $id );
			// La plantilla va con el guardado para que WordPress la valide antes (y no falle después de escribir). Una que
			// el tema ya no ofrece (deshacer la regresa) pasa por la normal y se repone después, tal cual estaba.
			$template = array_key_exists( '_wp_page_template', $values ) ? (string) $values['_wp_page_template'] : (string) get_post_meta( (int) $id, '_wp_page_template', true );
			if ( ! self::template_ok( $post, $template ) ) {
				if ( ! array_key_exists( '_wp_page_template', $values ) ) {
					return self::error( 'template_invalid', 'La plantilla de ' . self::phrase( $post ) . ' ya no existe en tu tema. No cambié nada: vuelve a pedirlo.', 409 );
				}
				$raw_template = $template;
				$template     = 'default';
			}
			if ( '' !== $template ) {
				$data['page_template'] = $template;
			}
			unset( $values['_wp_page_template'] );
			$write = function () use ( $data ) {
				return wp_update_post( wp_slash( $data ), true );
			};
			// Un título nuevo sí pasa por los filtros; el estado, la fecha y la contraseña no tocan el contenido.
			$done = isset( $data['post_title'] ) ? $write() : self::unfiltered( $write );
			if ( is_wp_error( $done ) || ! $done ) {
				return self::error( 'save_failed', 'WordPress no guardó el cambio. No cambié nada.', 500 );
			}
			if ( null !== $raw_template ) {
				update_post_meta( (int) $id, '_wp_page_template', wp_slash( $raw_template ) );
			}
		}
		foreach ( $values as $key => $value ) {
			if ( in_array( $key, $post_fields, true ) ) {
				continue;
			}
			if ( ( '_thumbnail_id' === $key && (int) $value <= 0 ) || ( '_wp_page_template' === $key && '' === (string) $value ) ) {
				delete_post_meta( (int) $id, $key );
			} else {
				update_post_meta( (int) $id, $key, '_thumbnail_id' === $key ? (int) $value : wp_slash( (string) $value ) );
			}
		}
		return true;
	}

	/** Los valores de ahora de esos campos. */
	private static function read( $id, array $keys ) {
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( (int) $id );
		}
		$post = get_post( (int) $id );
		$out  = array();
		foreach ( $keys as $key ) {
			if ( 'hash' === $key ) {
				$out[ $key ] = $post ? self::hash( $post ) : '';
			} elseif ( 'draft' === $key ) {
				$out[ $key ] = $post ? self::draft_hash( $post ) : '';
			} elseif ( 'revision' === $key ) {
				continue;
			} elseif ( 0 === strpos( $key, '_' ) ) {
				$value       = get_post_meta( (int) $id, $key, true );
				$out[ $key ] = '_thumbnail_id' === $key ? (int) $value : ( '_wp_page_template' === $key && '' === (string) $value ? 'default' : (string) $value );
			} else {
				$out[ $key ] = $post ? ( 'post_parent' === $key ? (int) $post->$key : (string) ( $post->$key ?? '' ) ) : null;
			}
		}
		return $out;
	}

	/** Sale de la papelera con el estado del plan (no en borrador, como hace WordPress desde la 5.6). */
	private static function untrash( $id, $status ) {
		$keep = function ( $new, $post_id = 0, $previous = '' ) use ( $id, $status ) {
			return (int) $post_id === (int) $id && '' !== $status ? $status : $new;
		};
		add_filter( 'wp_untrash_post_status', $keep, 10, 3 );
		$done = self::unfiltered(
			function () use ( $id ) {
				return function_exists( 'wp_untrash_post' ) ? wp_untrash_post( (int) $id ) : false;
			}
		);
		if ( function_exists( 'remove_filter' ) ) {
			remove_filter( 'wp_untrash_post_status', $keep, 10 );
		}
		return (bool) $done;
	}

	/**
	 * Guarda sin volver a filtrar el contenido: cambiar el estado, la fecha o la contraseña no debe quitarle a una
	 * entrada lo que puso alguien con más permisos (un mapa, un formulario) cuando lo hace quien no tiene
	 * `unfiltered_html`. Los filtros vuelven como estaban.
	 */
	private static function unfiltered( $callback ) {
		$had = function_exists( 'has_filter' ) && function_exists( 'kses_remove_filters' ) && false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $had ) {
			kses_remove_filters();
		}
		try {
			return call_user_func( $callback );
		} finally {
			if ( $had && function_exists( 'kses_init_filters' ) ) {
				kses_init_filters();
			}
		}
	}

	/**
	 * Sin recortar el historial mientras dura un regreso de versión: sin argumento pone el filtro y lo devuelve; con él,
	 * lo quita.
	 */
	private static function keep_revisions( $filter = null ) {
		if ( null !== $filter ) {
			if ( function_exists( 'remove_filter' ) ) {
				remove_filter( 'wp_revisions_to_keep', $filter, PHP_INT_MAX );
			}
			return null;
		}
		$filter = function () {
			return -1;
		};
		add_filter( 'wp_revisions_to_keep', $filter, PHP_INT_MAX );
		return $filter;
	}

	/** La versión guardada igual a como está ahora la entrada (0 si no hay). */
	private static function revision_like( $post ) {
		$hash = self::hash( $post );
		foreach ( self::revisions( $post ) as $rev ) {
			if ( self::hash( $rev ) === $hash ) {
				return (int) $rev->ID;
			}
		}
		return 0;
	}

	private static function trashed_status( $post ) {
		$status = (string) get_post_meta( (int) $post->ID, '_wp_trash_meta_status', true );
		return in_array( $status, self::STATUSES, true ) ? $status : 'draft';
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer.                                                            */
	/* ------------------------------------------------------------------ */

	public static function undo_plan( array $input ) {
		$id    = trim( (string) ( $input['change_id'] ?? '' ) );
		$entry = '' !== $id ? self::get( $id ) : self::last_change( (int) get_current_user_id() );
		if ( ! $entry ) {
			return self::error( 'no_change', '' !== $id ? 'No encontré ese cambio para deshacerlo (se guardan los de los últimos ' . self::DAYS . ' días).' : 'No encontré ningún cambio tuyo de publicación, papelera, versiones o imágenes para deshacer.' );
		}
		if ( ! empty( $entry['undone'] ) ) {
			return self::error( 'already_undone', 'Ese cambio ya se deshizo.' );
		}
		$post = get_post( (int) $entry['post'] );
		if ( ! $post || ! current_user_can( 'edit_post', (int) $post->ID ) ) {
			return self::error( 'undo_forbidden', 'Tu usuario no puede editar eso, o ya no existe.', 403 );
		}
		$action = (string) $entry['action'];
		$type   = get_post_type_object( $post->post_type );
		if ( in_array( $action, array( 'trash', 'restore' ), true ) && ! current_user_can( 'delete_post', (int) $post->ID ) ) {
			return self::error( 'delete_forbidden', 'Tu usuario no puede sacar ni mandar ' . self::phrase( $post ) . ' a la papelera.', 403 );
		}
		if ( in_array( $action, self::IMAGE_ACTIONS, true ) && ! current_user_can( 'upload_files' ) ) {
			return self::error( 'media_forbidden', 'Tu usuario no puede cambiar las imágenes de la biblioteca.', 403 );
		}
		$back = (string) ( $entry['before']['post_status'] ?? '' );
		if ( in_array( $action, self::STATUS_ACTIONS, true ) && in_array( $back, array( 'publish', 'future', 'private' ), true ) && $back !== (string) ( $entry['after']['post_status'] ?? '' ) && ! current_user_can( self::cap( $type, 'publish_posts' ) ) ) {
			return self::error( 'publish_forbidden', 'Tu usuario no puede publicar ' . self::phrase( $post ) . ', así que no puede regresarla como estaba.', 403 );
		}
		$now = self::read( (int) $post->ID, array_keys( (array) $entry['after'] ) );
		foreach ( (array) $entry['after'] as $key => $value ) {
			$have = 'post_password' === $key ? self::fingerprint( (string) $now[ $key ] ) : (string) $now[ $key ];
			if ( 'revision' !== $key && $have !== (string) $value ) {
				return self::error( 'changed_since', 'Después de ese cambio alguien volvió a cambiar ' . self::phrase( $post ) . ': no lo deshago para no borrar ese cambio.', 409 );
			}
		}
		// La fecha de antes: la que se guardó si el cambio la movió; si no (pasar a borrador o a privada), la de ahora.
		$gmt = (string) ( $entry['before']['post_date_gmt'] ?? ( $post->post_date_gmt ?? '' ) );
		if ( in_array( $action, self::STATUS_ACTIONS, true ) && 'future' === $back && self::mysql_time( $gmt, true ) <= time() + 60 ) {
			return self::error( 'date_passed', 'Estaba programada para una fecha que ya pasó: si la regreso así, se publicaría enseguida. Dime si la publico o la paso a borrador.', 409 );
		}
		if ( array_key_exists( 'post_password', (array) $entry['before'] ) && null === self::unseal( (string) $entry['before']['post_password'] ) ) {
			// Sin poder descifrarla (cambiaron las claves del sitio), deshacer la dejaría sin contraseña: no se hace.
			return self::error( 'password_lost', self::PASSWORD_LOST, 409 );
		}
		if ( 'restore' === $action && ! self::trash_on() ) {
			return self::error( 'trash_off', 'La papelera de este sitio está apagada: deshacer esto borraría ' . self::phrase( $post ) . ' para siempre. No lo hice.', 409 );
		}
		if ( in_array( $action, array( 'parent', 'remove_parent' ), true ) && (int) ( $entry['before']['post_parent'] ?? 0 ) > 0 ) {
			// Si después se armó la relación al revés, regresarla haría un círculo (WordPress la soltaría sin decirlo).
			$parent = get_post( (int) $entry['before']['post_parent'] );
			for ( $up = $parent, $guard = 0; $up && $guard < 50; $guard++ ) {
				if ( (int) $up->ID === (int) $post->ID ) {
					return self::error( 'parent_loop', 'No puedo deshacerlo: ' . self::phrase( $parent ) . ' ahora está dentro de ' . self::phrase( $post ) . ' y quedarían una dentro de la otra.', 409 );
				}
				$up = (int) ( $up->post_parent ?? 0 ) > 0 ? get_post( (int) $up->post_parent ) : null;
			}
		}
		if ( 'image_rename' === $action && empty( $entry['copy'] ) ) {
			// Desde el cambio, algo pudo empezar a usar la dirección nueva: regresarla lo rompería.
			$uses = Digitalisimo_AI_Image_Files::uses( $post );
			if ( $uses ) {
				return self::error( 'renamed_in_use', 'La imagen ya se usa con su nombre nuevo en ' . Digitalisimo_AI_Image_Files::join( array_slice( $uses, 0, 3 ) ) . ': si le regreso el nombre de antes, ahí se rompería. No lo deshice.', 409 );
			}
		}
		if ( 'draft_edit' === $action && ! self::snapshot( (int) $post->ID, (string) ( $entry['before']['snapshot'] ?? '' ) ) ) {
			return self::error( 'revision_not_found', 'Ya no está guardada la versión de antes de ese cambio.', 409 );
		}
		if ( 'restore_revision' === $action ) {
			$rev = get_post( (int) ( $entry['before']['revision'] ?? 0 ) );
			if ( ! $rev || (int) $rev->post_parent !== (int) $post->ID ) {
				return self::error( 'revision_not_found', 'Ya no está guardada la versión de antes de ese cambio.', 409 );
			}
		}
		$plan = array( 'entry' => $entry, 'post' => $post, 'type' => $type );
		if ( 'trash' === $action ) {
			$plan = self::untrash_plan( $plan, in_array( $back, self::STATUSES, true ) ? $back : 'draft' );
		}
		return $plan;
	}

	private static function apply_undo( array $plan ) {
		$entry  = $plan['entry'];
		$post   = $plan['post'];
		$id     = (int) $post->ID;
		$action = (string) $entry['action'];
		$core   = in_array( $action, array( 'trash', 'restore', 'restore_revision' ), true );
		if ( 'trash' === $action ) {
			$done = self::untrash( $id, (string) $plan['back'] );
		} elseif ( 'restore' === $action ) {
			$done = (bool) self::unfiltered(
				function () use ( $id ) {
					return function_exists( 'wp_trash_post' ) ? wp_trash_post( $id ) : false;
				}
			);
		} elseif ( ! empty( $entry['copy'] ) ) {
			// La copia que hizo image_resize o image_rename: se borra si nadie la usa (la original nunca cambió).
			$done = Digitalisimo_AI_Image_Files::drop_copy( $post );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			self::mark_undone( (string) $entry['id'] );
			return array( 'ok' => true, 'imagen' => self::title( $post ), 'nota' => 'Se borró la copia; la imagen original sigue igual.' );
		} elseif ( 'image_rename' === $action ) {
			$done = Digitalisimo_AI_Image_Files::rename_back( $id, (array) ( $entry['moves'] ?? array() ), (string) ( $entry['dir'] ?? '' ) );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		} elseif ( 'draft_edit' === $action ) {
			$done = self::restore_snapshot( $id, (string) $entry['before']['snapshot'] );
		} elseif ( 'restore_revision' === $action ) {
			$keep_all = self::keep_revisions();
			if ( function_exists( 'wp_save_post_revision' ) ) {
				wp_save_post_revision( $id );
			}
			$done = wp_restore_post_revision( (int) $entry['before']['revision'] );
			self::keep_revisions( $keep_all );
			$done = $done && ! is_wp_error( $done );
		} else {
			$done = self::write( $id, (array) $entry['before'], true );
			if ( is_wp_error( $done ) && self::ERR . 'password_lost' === $done->get_error_code() ) {
				return $done;
			}
			$done = ! is_wp_error( $done );
		}
		if ( ! $done ) {
			return self::error( 'undo_failed', 'No pude dejarlo como estaba. Revísalo antes de repetir.', 500 );
		}
		if ( $core && array_key_exists( '_wp_page_template', (array) $entry['before'] ) ) {
			// La plantilla que tenía (aunque el tema ya no la ofrezca), tal cual.
			update_post_meta( $id, '_wp_page_template', wp_slash( (string) $entry['before']['_wp_page_template'] ) );
		}
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $id );
		}
		self::mark_undone( (string) $entry['id'] );
		$now = get_post( $id );
		return array( 'ok' => true, 'entrada' => self::title( $now ), 'estado' => 'attachment' === $now->post_type ? '' : self::status_word( $now ) );
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta del Asistente, en llano.                                  */
	/* ------------------------------------------------------------------ */

	/** @return array|null `text`, `undo`, `final`, `ack` (null si no se puede armar: la tarjeta genérica). */
	public static function card( array $input ) {
		$action = strtolower( (string) ( $input['action'] ?? '' ) );
		if ( 'undo' === $action ) {
			return self::undo_card( $input );
		}
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		if ( isset( $plan['nothing'] ) ) {
			return array( 'text' => $plan['nothing'], 'undo' => false, 'final' => '', 'ack' => false, 'details' => array() );
		}
		$post  = $plan['post'];
		$it    = self::phrase( $post );
		$live  = in_array( $post->post_status, array( 'publish', 'private' ), true );
		$final = '';
		switch ( $action ) {
			case 'schedule':
				$text = $it . ' se publicará ' . self::when( $plan['time'] ) . '.';
				if ( 'publish' === $post->post_status ) {
					$text .= ' Mientras tanto deja de verse en tu sitio.';
				}
				break;
			case 'publish':
				$text = $it . ' se publicará ahora y se verá en tu sitio.';
				if ( 'future' === $post->post_status ) {
					$text .= ' Ya no espera a ' . self::when( self::post_time( $post ) ) . '.';
				} elseif ( 'private' === $post->post_status ) {
					$text .= ' Dejará de ser ' . self::adj( 'privad', $post ) . ': ' . self::pron( $post ) . ' verá todo el mundo.';
				}
				if ( '' !== (string) $post->post_password ) {
					$text .= ' Sigue pidiendo su contraseña.';
				}
				break;
			case 'draft':
				$text = $it . ' pasará a borrador' . ( in_array( $post->post_status, array( 'publish', 'private', 'future' ), true ) ? ': deja de verse en tu sitio hasta que ' . self::pron( $post ) . ' vuelvas a publicar' : '' ) . '.';
				break;
			case 'private':
				$text = $it . ' quedará ' . self::adj( 'privad', $post ) . ': sólo ' . self::pron( $post ) . ' verán, con su usuario, quienes editan o administran tu sitio.';
				if ( '' !== (string) $post->post_password ) {
					$text .= ' Ya no pedirá contraseña.';
				}
				break;
			case 'password':
				$text = $it . ' quedará ' . self::adj( 'protegid', $post ) . ' con la contraseña que diste: sólo ' . self::pron( $post ) . ' verá quien la escriba.';
				if ( 'private' === $post->post_status ) {
					$text .= ' Dejará de ser ' . self::adj( 'privad', $post ) . ' para que se pueda abrir con la contraseña.';
				}
				break;
			case 'remove_password':
				$text = $it . ' ya no pedirá contraseña' . ( 'publish' === $post->post_status ? ': ' . self::pron( $post ) . ' verá todo el mundo' : '' ) . '.';
				break;
			case 'trash':
				if ( ! self::trash_on() ) {
					return array(
						'text'      => self::tidy( 'Voy a borrar para siempre ' . $it . '.' ),
						'final'     => self::TRASH_OFF,
						'undo'      => false,
						'ack'       => true,
						'ack_label' => 'Sí, entiendo que se borra para siempre.',
						'details'   => array(),
					);
				}
				$text = 'Voy a mandar ' . $it . ' a la papelera' . ( in_array( $post->post_status, array( 'publish', 'private' ), true ) ? ': deja de verse en tu sitio' : '' ) . '.';
				$final = 'De la papelera se puede sacar si cambias de idea.';
				break;
			case 'restore':
				$text = $plan['expired']
					? $it . ' sale de la papelera en borrador: estaba programada para publicarse ' . self::when( $plan['expired'] ) . ', que ya pasó. Queda lista para que la publiques o la programes otra vez.'
					: $it . ' sale de la papelera y vuelve como estaba: ' . self::status_word( (object) array( 'post_status' => $plan['back'], 'post_type' => $post->post_type ) ) . '.';
				break;
			case 'delete':
				return array(
					'text'      => 'Voy a borrar para siempre ' . $it . ', que está en la papelera.',
					'final'     => 'Se borra para siempre, con sus versiones anteriores: no se puede recuperar ni deshacer.',
					'undo'      => false,
					'ack'       => true,
					'ack_label' => 'Sí, entiendo que se borra para siempre.',
					'details'   => array(),
				);
			case 'restore_revision':
				$who  = (int) $plan['revision']->post_author > 0 ? get_userdata( (int) $plan['revision']->post_author ) : null;
				$who  = $who ? ( class_exists( 'Digitalisimo_AI_Users' ) ? Digitalisimo_AI_Users::person( $who ) : self::clip( (string) $who->display_name ) ) : '';
				$text = $it . ' vuelve a la versión ' . self::when( self::post_time( $plan['revision'], 'post_modified' ), 'del' ) . ( '' !== $who ? ', que guardó ' . $who : '' ) . '. La versión de ahora queda guardada en su historial.';
				break;
			case 'featured_image':
				$text = 'Voy a poner la imagen «' . self::clip( self::image_name( $plan['image'] ) ) . '» como imagen principal de ' . $it . '.';
				$old  = (int) $plan['fields']['_thumbnail_id'][0];
				if ( $old > 0 && get_post( $old ) ) {
					$text .= ' Reemplaza a «' . self::clip( self::image_name( get_post( $old ) ) ) . '».';
				}
				break;
			case 'remove_featured_image':
				$text = 'Voy a quitarle la imagen principal a ' . $it . '. La imagen sigue en tu biblioteca.';
				break;
			case 'image_text':
				$parts = array();
				if ( isset( $plan['fields']['_wp_attachment_image_alt'] ) ) {
					$alt     = (string) $plan['fields']['_wp_attachment_image_alt'][1];
					$parts[] = '' === $alt ? 'sin texto alternativo' : 'el texto alternativo «' . self::clip( $alt ) . '» (lo que leen Google y quienes no pueden ver la imagen)';
				}
				if ( isset( $plan['fields']['post_title'] ) ) {
					$parts[] = 'el título «' . self::clip( $plan['fields']['post_title'][1] ) . '»';
				}
				$text = 'La imagen «' . self::clip( self::image_name( $plan['image'] ) ) . '» de tu biblioteca quedará con ' . self::join( $parts ) . '.';
				break;
			case 'image_resize':
				$f    = $plan['file'];
				$text = 'Voy a crear una copia de la imagen «' . self::clip( self::image_name( $plan['image'] ) ) . '» de ' . $f['width'] . ' × ' . $f['height'] . ' píxeles, ' . ( 'crop' === $f['fit'] ? 'recortada al centro para llenar esa medida' : 'con la imagen completa, sin recortar' ) . '. La original queda igual.';
				break;
			case 'image_rename':
				$f    = $plan['file'];
				$old  = $f['base'] . '.' . $f['ext'];
				$new  = $f['new'] . '.' . $f['ext'];
				$text = $f['copy']
					? 'La imagen «' . self::clip( self::image_name( $plan['image'] ) ) . '» se usa en ' . Digitalisimo_AI_Image_Files::join( array_slice( $f['uses'], 0, 3 ) ) . ': cambiarle el nombre ahí la rompería, así que voy a crear una copia que se llame ' . $new . '. La original queda igual.'
					: 'Voy a cambiar el nombre del archivo de la imagen «' . self::clip( self::image_name( $plan['image'] ) ) . '»: de ' . $old . ' a ' . $new . ' (también el de sus tamaños). No encontré en tu sitio dónde se use por su dirección.';
				break;
			case 'parent':
				$text = $it . ' quedará dentro de «' . self::clip( self::title( $plan['parent'] ) ) . '».';
				break;
			case 'remove_parent':
				$old  = get_post( (int) $plan['fields']['post_parent'][0] );
				$text = $it . ' dejará de estar dentro de «' . self::clip( $old ? self::title( $old ) : '' ) . '» y quedará como página principal.';
				break;
			case 'template':
				$text = $it . ' usará ' . ( '' === $plan['template'] ? 'la plantilla normal de tu tema' : 'la plantilla «' . self::clip( $plan['template'] ) . '» de tu tema' ) . '.';
				break;
			default:
				return null;
		}
		if ( $live && ! in_array( $action, array( 'trash', 'draft', 'private', 'restore', 'image_text', 'image_resize', 'image_rename' ), true ) && false === strpos( $text, 'tu sitio' ) ) {
			$text .= ' Ya está a la vista en tu sitio: el cambio se verá enseguida.';
		}
		if ( isset( $plan['reset_template'] ) ) {
			$text .= ' Su plantilla ya no existe en tu tema: quedará con la plantilla normal.';
		}
		return array( 'text' => self::tidy( $text ), 'undo' => true, 'final' => $final, 'ack' => false, 'details' => array() );
	}

	private static function undo_card( array $input ) {
		$plan = self::undo_plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		$entry  = $plan['entry'];
		$post   = $plan['post'];
		$before = (array) $entry['before'];
		$it     = self::phrase( $post );
		$final  = '';
		if ( ! empty( $entry['copy'] ) ) {
			return array( 'text' => 'Voy a borrar la copia «' . self::clip( self::image_name( $post ) ) . '» que hice de la imagen. La original sigue igual.', 'undo' => false, 'ack' => false, 'details' => array() );
		}
		switch ( (string) $entry['action'] ) {
			case 'image_rename':
				$how = 'con el nombre de archivo de antes, ' . self::clip( wp_basename( (string) ( $before['_wp_attached_file'] ?? '' ) ) );
				break;
			case 'trash':
				$how = $plan['expired']
					? 'fuera de la papelera, en borrador (estaba programada para publicarse ' . self::when( $plan['expired'] ) . ', que ya pasó)'
					: 'fuera de la papelera, ' . self::status_word( (object) array( 'post_status' => $plan['back'], 'post_type' => $post->post_type ) );
				break;
			case 'restore':
				$how = 'de nuevo en la papelera';
				break;
			case 'restore_revision':
				$how = 'con el contenido que tenía antes de regresarla a otra versión';
				break;
			case 'draft_edit':
				$how = 'con el contenido y el diseño que tenía antes de ese cambio';
				if ( in_array( (string) $post->post_status, array( 'publish', 'private', 'future' ), true ) ) {
					// Ya no es un borrador: lo que se ve en el sitio cambia.
					$final = 'future' === (string) $post->post_status ? 'Ya está programada: se publicará así.' : 'Ya está publicada: lo que se ve en tu sitio cambia en cuanto lo confirmes.';
				}
				break;
			case 'featured_image':
			case 'remove_featured_image':
				$old = (int) ( $before['_thumbnail_id'] ?? 0 ) > 0 ? get_post( (int) $before['_thumbnail_id'] ) : null;
				$how = $old ? 'con su imagen principal de antes, «' . self::clip( self::image_name( $old ) ) . '»' : 'sin imagen principal';
				break;
			case 'image_text':
				$parts = array();
				if ( array_key_exists( '_wp_attachment_image_alt', $before ) ) {
					$parts[] = '' === (string) $before['_wp_attachment_image_alt'] ? 'sin texto alternativo' : 'su texto alternativo de antes, «' . self::clip( $before['_wp_attachment_image_alt'] ) . '»';
				}
				if ( array_key_exists( 'post_title', $before ) ) {
					$parts[] = 'su título de antes, «' . self::clip( $before['post_title'] ) . '»';
				}
				$how = 'con ' . self::join( $parts );
				break;
			case 'parent':
			case 'remove_parent':
				$old = (int) ( $before['post_parent'] ?? 0 ) > 0 ? get_post( (int) $before['post_parent'] ) : null;
				$how = $old ? 'dentro de «' . self::clip( self::title( $old ) ) . '»' : 'como página principal';
				break;
			case 'template':
				$templates = self::templates( $post );
				$old       = (string) ( $before['_wp_page_template'] ?? 'default' );
				$how       = isset( $templates[ $old ] ) ? 'con la plantilla «' . self::clip( $templates[ $old ] ) . '»' : 'con la plantilla normal de tu tema';
				break;
			default:
				$state = (object) array( 'post_status' => (string) ( $before['post_status'] ?? $post->post_status ), 'post_type' => $post->post_type, 'post_date_gmt' => (string) ( $before['post_date_gmt'] ?? $post->post_date_gmt ), 'post_date' => (string) ( $before['post_date'] ?? $post->post_date ) );
				$how   = 'future' === $state->post_status ? 'programada para publicarse ' . self::when( self::post_time( $state ) ) : self::status_word( $state );
				$pass  = (string) ( $before['post_password'] ?? $post->post_password );
				$pass  = '' !== $pass ? 'x' : '';
				if ( array_key_exists( 'post_password', $before ) ) {
					$how .= '' !== $pass ? ', con su contraseña de antes' : ', sin contraseña';
				}
		}
		return array( 'text' => self::tidy( 'Voy a dejar ' . $it . ' como estaba antes de mi cambio: ' . $how . '.' ), 'undo' => false, 'final' => $final, 'ack' => false, 'details' => array() );
	}

	/* ------------------------------------------------------------------ */
	/* Buscar la entrada, la imagen, las versiones y las plantillas.        */
	/* ------------------------------------------------------------------ */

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

	private static function find_post( array $input, array $statuses ) {
		$types = self::types( (string) ( $input['post_type'] ?? '' ) );
		if ( is_wp_error( $types ) ) {
			return $types;
		}
		$id = (int) ( $input['post_id'] ?? 0 );
		if ( $id > 0 ) {
			$post = get_post( $id );
			if ( ! $post || ! in_array( (string) $post->post_type, $types, true ) || ! in_array( (string) $post->post_status, $statuses, true ) || ! current_user_can( 'edit_post', $id ) ) {
				return self::error( 'not_found', 'No encontré esa entrada' . ( array( 'trash' ) === $statuses ? ' en la papelera' : '' ) . ', o tu usuario no puede editarla.' );
			}
			return $post;
		}
		$title = self::clean( $input['post'] ?? '' );
		if ( '' === $title ) {
			return self::error( 'missing_post', 'Falta el título de la entrada, página o producto.' );
		}
		$found = self::posts_like( $title, $types, $statuses );
		$list  = $found['exact'] ? $found['exact'] : $found['like'];
		if ( ! $found['exact'] && $found['more'] ) {
			return self::error( 'too_many', 'Hay más de ' . self::SCAN . ' contenidos que se parecen a «' . self::clip( $title ) . '». Hace falta el título completo o una parte más larga para saber cuál es.' );
		}
		if ( 1 === count( $list ) ) {
			return $list[0];
		}
		if ( ! $list ) {
			return self::error( 'not_found', 'No encontré ninguna entrada, página o producto que se llame «' . self::clip( $title ) . '»' . ( array( 'trash' ) === $statuses ? ' en la papelera' : '' ) . ' y que tu usuario pueda editar.' );
		}
		return self::error( 'ambiguous_post', 'Hay ' . count( $list ) . ' contenidos que coinciden con «' . self::clip( $title ) . '»: ' . self::list_posts( $list ) . '. Hace falta saber cuál es.' );
	}

	/** @return array{exact:WP_Post[],like:WP_Post[]} Lo que esta persona puede editar, por título igual o parecido. */
	private static function posts_like( $title, array $types, array $statuses, $editable = true ) {
		$key  = self::norm( $title );
		$base = array( 'post_type' => $types, 'post_status' => $statuses, 'posts_per_page' => 50, 'no_found_rows' => true, 'orderby' => 'date', 'order' => 'DESC' );
		$keep = function ( $posts, $exact ) use ( $key, $types, $statuses, $editable ) {
			$out = array();
			foreach ( (array) $posts as $post ) {
				if ( ! is_object( $post ) || ! in_array( (string) $post->post_type, $types, true ) || ! in_array( (string) $post->post_status, $statuses, true ) || ( $editable && ! current_user_can( 'edit_post', (int) $post->ID ) ) ) {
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
			return array( 'exact' => $exact, 'like' => array(), 'more' => false );
		}
		// Una más de las que se revisan: si llega, hay más parecidas de las que se pueden ver y se pide precisar.
		$raw = get_posts( array( 'posts_per_page' => self::SCAN + 1 ) + $base + array( 's' => $title, 'search_columns' => array( 'post_title' ) ) );
		return array( 'exact' => array(), 'like' => $keep( array_slice( (array) $raw, 0, self::SCAN ), false ), 'more' => count( (array) $raw ) > self::SCAN );
	}

	/** «La entrada «A» (publicada, del 3 de diciembre de 2026) y la página «A» (borrador…)». */
	private static function list_posts( array $list ) {
		$names = array();
		foreach ( array_slice( $list, 0, 6 ) as $post ) {
			$time    = self::post_time( $post );
			$names[] = '«' . self::clip( self::title( $post ) ) . '» (' . self::type_word( $post->post_type ) . ', ' . self::status_word( $post ) . ( $time ? ', del ' . self::day( $time ) : '' ) . ')';
		}
		return self::join( $names );
	}

	/** Las imágenes de la biblioteca que coinciden con `image` (título o nombre de archivo) o `image_id`. */
	private static function images_like( array $input ) {
		$id = (int) ( $input['image_id'] ?? 0 );
		if ( $id > 0 ) {
			$att = get_post( $id );
			return $att && self::is_image( $att ) ? array( $att ) : array();
		}
		$name = self::clean( $input['image'] ?? '' );
		if ( '' === $name ) {
			return array();
		}
		$key   = self::norm( $name );
		$bare  = self::norm( preg_replace( '/\.[a-z0-9]{2,5}$/i', '', $name ) );
		$base  = array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image', 'posts_per_page' => 200, 'no_found_rows' => true, 'orderby' => 'date', 'order' => 'DESC' );
		$lists = array(
			get_posts( $base + array( 's' => $name ) ),
			get_posts( $base + array( 'meta_query' => array( array( 'key' => '_wp_attached_file', 'value' => $bare, 'compare' => 'LIKE' ) ) ) ),
		);
		$exact = array();
		$like  = array();
		foreach ( $lists as $posts ) {
			foreach ( (array) $posts as $att ) {
				if ( ! is_object( $att ) || ! self::is_image( $att ) ) {
					continue;
				}
				$file  = self::norm( self::file_name( $att ) );
				$stem  = self::norm( preg_replace( '/\.[a-z0-9]{2,5}$/i', '', self::file_name( $att ) ) );
				$title = self::norm( self::title( $att ) );
				if ( in_array( $key, array( $file, $stem, $title ), true ) || ( '' !== $bare && $bare === $stem ) ) {
					$exact[ (int) $att->ID ] = $att;
				} elseif ( strlen( $bare ) >= 3 && ( false !== strpos( $title, $bare ) || false !== strpos( $stem, $bare ) ) ) {
					$like[ (int) $att->ID ] = $att;
				}
			}
		}
		return array_values( $exact ? $exact : $like );
	}

	/** La imagen de la biblioteca por `image` (título o archivo) o `image_id`; también para las notas (post-create). */
	public static function find_image( array $input ) {
		$list = self::images_like( $input );
		if ( 1 === count( $list ) ) {
			return $list[0];
		}
		$name = self::clean( $input['image'] ?? '' );
		if ( ! $list ) {
			if ( '' === $name && empty( $input['image_id'] ) ) {
				return self::error( 'missing_image', 'Falta qué imagen de la biblioteca: su título o el nombre del archivo.' );
			}
			return self::error( 'image_not_found', '' !== $name ? 'No encontré ninguna imagen que se llame «' . self::clip( $name ) . '» en tu biblioteca de medios. Si la persona la tiene en su equipo, que la suba al chat.' : 'No encontré esa imagen en tu biblioteca de medios.' );
		}
		if ( ! current_user_can( 'upload_files' ) ) {
			// Quien no puede ver la biblioteca no recibe la lista de lo que hay en ella.
			return self::error( 'ambiguous_image', 'Hay varias imágenes que coinciden con «' . self::clip( $name ) . '». Hace falta el nombre exacto del archivo.' );
		}
		$names = array();
		foreach ( array_slice( $list, 0, 6 ) as $att ) {
			$time    = self::post_time( $att );
			$names[] = '«' . self::clip( self::title( $att ) ) . '» (archivo ' . self::clip( self::file_name( $att ) ) . ( $time ? ', subida el ' . self::day( $time ) : '' ) . ')';
		}
		return self::error( 'ambiguous_image', 'Hay ' . count( $list ) . ' imágenes que coinciden con «' . self::clip( $name ) . '»: ' . self::join( $names ) . '. Hace falta saber cuál es.' );
	}

	private static function is_image( $att ) {
		return 'attachment' === (string) ( $att->post_type ?? '' ) && 0 === strpos( (string) ( $att->post_mime_type ?? '' ), 'image/' );
	}

	private static function file_name( $att ) {
		$file = (string) get_post_meta( (int) $att->ID, '_wp_attached_file', true );
		return '' !== $file ? wp_basename( $file ) : '';
	}

	/** El título de la imagen o, si no tiene, su archivo. */
	private static function image_name( $att ) {
		$title = self::title( $att );
		return '' !== $title ? $title : self::file_name( $att );
	}

	/** Las versiones anteriores (sin los autoguardados), de la más nueva a la más vieja. */
	private static function revisions( $post ) {
		if ( ! function_exists( 'wp_get_post_revisions' ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) wp_get_post_revisions( (int) $post->ID, array( 'order' => 'DESC', 'orderby' => 'date ID' ) ) as $rev ) {
			if ( is_object( $rev ) && ! ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $rev ) ) ) {
				$out[] = $rev;
			}
		}
		return $out;
	}

	/** Las plantillas que ofrece el tema para esa entrada: archivo => nombre visible. */
	private static function templates( $post ) {
		if ( ! function_exists( 'wp_get_theme' ) ) {
			return array();
		}
		$theme = wp_get_theme();
		$list  = is_object( $theme ) && method_exists( $theme, 'get_page_templates' ) ? $theme->get_page_templates( $post, $post->post_type ) : array();
		$out   = array();
		foreach ( (array) $list as $file => $name ) {
			if ( is_string( $file ) && '' !== $file && 'default' !== $file ) {
				$out[ $file ] = wp_strip_all_tags( (string) $name );
			}
		}
		return $out;
	}

	private static function hierarchical( $type ) {
		return function_exists( 'is_post_type_hierarchical' ) ? (bool) is_post_type_hierarchical( $type ) : 'page' === $type;
	}

	/** La huella del contenido (para saber si alguien lo cambió después), sin guardar el texto. */
	private static function hash( $post ) {
		$design = isset( $post->ID ) ? get_post_meta( (int) $post->ID, self::BUILDER_META, true ) : '';
		$design = is_scalar( $design ) ? (string) $design : (string) wp_json_encode( $design );
		return md5( (string) ( $post->post_title ?? '' ) . "\0" . (string) ( $post->post_content ?? '' ) . "\0" . (string) ( $post->post_excerpt ?? '' ) . "\0" . $design );
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer los cambios del Asistente a sus borradores.                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Antes de que el Asistente cambie un borrador sin tarjeta: guarda una copia de cómo está (título, contenido,
	 * extracto, diseño del constructor y ajustes de la página). Devuelve con qué anotarlo después (after_draft_edit()),
	 * o null si la entrada no apunta a un borrador que esta persona pueda editar.
	 *
	 * @return array|null
	 */
	public static function before_draft_edit( $input ) {
		$id   = is_array( $input ) && isset( $input['post_id'] ) && is_numeric( $input['post_id'] ) ? (int) $input['post_id'] : 0;
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || ! in_array( (string) $post->post_status, array( 'draft', 'auto-draft' ), true ) || ! current_user_can( 'edit_post', $id ) ) {
			return null;
		}
		$key  = self::new_id();
		$list = get_post_meta( $id, self::DRAFT_SNAPSHOTS, true );
		$list = is_array( $list ) ? $list : array();
		$list[ $key ] = array(
			'time'     => time(),
			'title'    => (string) ( $post->post_title ?? '' ),
			'content'  => (string) ( $post->post_content ?? '' ),
			'excerpt'  => (string) ( $post->post_excerpt ?? '' ),
			'data'     => self::meta_text( $id, self::BUILDER_META ),
			'settings' => get_post_meta( $id, self::PAGE_SETTINGS, true ),
		);
		update_post_meta( $id, self::DRAFT_SNAPSHOTS, wp_slash( array_slice( $list, - self::DRAFT_KEEP, null, true ) ) );
		return array( 'post' => $id, 'snapshot' => $key, 'hash' => self::draft_hash( $post ) );
	}

	/**
	 * Después del cambio: si el borrador cambió de verdad, anota el cambio para deshacerlo (`draft_edit`) y devuelve su
	 * `change_id`; si quedó igual, quita la copia y devuelve ''.
	 */
	public static function after_draft_edit( $token ) {
		if ( ! is_array( $token ) || empty( $token['post'] ) ) {
			return '';
		}
		$id = (int) $token['post'];
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $id );
		}
		$post = get_post( $id );
		$now  = $post ? self::draft_hash( $post ) : '';
		if ( ! $post || $now === (string) $token['hash'] ) {
			self::drop_snapshot( $id, (string) $token['snapshot'] );
			return '';
		}
		$entry = array( 'id' => (string) $token['snapshot'], 'time' => time(), 'user' => (int) get_current_user_id(), 'action' => 'draft_edit', 'post' => $id, 'before' => array( 'snapshot' => (string) $token['snapshot'] ), 'after' => array( 'draft' => $now ), 'undone' => 0 );
		self::add( $entry );
		return $entry['id'];
	}

	/** La nota para el modelo con el `change_id` de un cambio a un borrador. */
	public static function draft_undo_note( $change_id ) {
		return sprintf( self::DRAFT_UNDO_NOTE, Digitalisimo_AI_Assistant_Tools::tool_name( self::NAME ), (string) $change_id );
	}

	/**
	 * Filtro `digitalisimo_ai_assistant_draft_mode`: deshacer un cambio del Asistente a un borrador suyo, que sigue en
	 * borrador y sin tocar a mano, es otro cambio a ese borrador (sin tarjeta). Publicado o retocado, con tarjeta.
	 */
	public static function draft_mode( $mode, $entry = array(), $input = array(), $drafts = array() ) {
		if ( '' !== (string) $mode || self::NAME !== (string) ( $entry['name'] ?? '' ) || 'undo' !== (string) ( $input['action'] ?? '' ) ) {
			return $mode;
		}
		$plan = self::undo_plan( (array) $input );
		if ( is_wp_error( $plan ) || 'draft_edit' !== (string) $plan['entry']['action'] ) {
			return $mode;
		}
		return Digitalisimo_AI_Assistant_Tools::own_draft( (int) $plan['post']->ID, (array) $drafts ) ? 'edit' : $mode;
	}

	/** La copia guardada de un borrador, o null. */
	private static function snapshot( $id, $key ) {
		$list = get_post_meta( (int) $id, self::DRAFT_SNAPSHOTS, true );
		return is_array( $list ) && '' !== (string) $key && isset( $list[ $key ] ) && is_array( $list[ $key ] ) ? $list[ $key ] : null;
	}

	private static function drop_snapshot( $id, $key ) {
		$list = get_post_meta( (int) $id, self::DRAFT_SNAPSHOTS, true );
		if ( is_array( $list ) && isset( $list[ $key ] ) ) {
			unset( $list[ $key ] );
			update_post_meta( (int) $id, self::DRAFT_SNAPSHOTS, wp_slash( $list ) );
		}
	}

	/**
	 * Deja el borrador como en la copia: los campos con el mismo filtro que cualquier escritura de quien deshace (sin
	 * `unfiltered_html`, el HTML se limpia) y el diseño y los ajustes tal cual; el estilo que el constructor guardó de
	 * la versión deshecha se regenera. Si estaba como lo dejó el Asistente, su huella se actualiza (lo puede seguir
	 * editando sin tarjeta).
	 */
	private static function restore_snapshot( $id, $key ) {
		$snap = self::snapshot( $id, $key );
		if ( ! $snap ) {
			return false;
		}
		$stamp = class_exists( 'Digitalisimo_AI_Assistant_Tools' ) ? (string) get_post_meta( (int) $id, Digitalisimo_AI_Assistant_Tools::STAMP_META, true ) : '';
		$clean = '' !== $stamp && $stamp === Digitalisimo_AI_Assistant_Tools::fingerprint( $id );
		$data  = array( 'ID' => (int) $id, 'post_title' => (string) $snap['title'], 'post_content' => (string) $snap['content'], 'post_excerpt' => (string) $snap['excerpt'] );
		$done  = wp_update_post( wp_slash( $data ), true );
		if ( is_wp_error( $done ) || ! $done ) {
			return false;
		}
		foreach ( array( self::BUILDER_META => (string) $snap['data'], self::PAGE_SETTINGS => $snap['settings'] ) as $meta => $value ) {
			if ( '' === $value || null === $value || array() === $value ) {
				delete_post_meta( (int) $id, $meta );
			} else {
				update_post_meta( (int) $id, $meta, wp_slash( $value ) );
			}
		}
		delete_post_meta( (int) $id, '_elementor_css' );
		delete_post_meta( (int) $id, '_elementor_element_cache' );
		if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
			try {
				\Elementor\Core\Files\CSS\Post::create( (int) $id )->delete();
			} catch ( \Throwable $e ) {
				unset( $e ); // El estilo se vuelve a generar al abrirla.
			}
		}
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( (int) $id );
		}
		if ( $clean ) {
			Digitalisimo_AI_Assistant_Tools::stamp( $id );
		}
		self::drop_snapshot( $id, $key );
		return true;
	}

	/** Un metadato como texto (el diseño del constructor puede llegar como arreglo). */
	private static function meta_text( $id, $key ) {
		$value = get_post_meta( (int) $id, $key, true );
		return is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );
	}

	/** La huella de un borrador: contenido, diseño y ajustes de la página. */
	private static function draft_hash( $post ) {
		$settings = isset( $post->ID ) ? get_post_meta( (int) $post->ID, self::PAGE_SETTINGS, true ) : '';
		return md5( self::hash( $post ) . "\0" . ( is_scalar( $settings ) ? (string) $settings : (string) wp_json_encode( $settings ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* Contraseñas en el registro.                                          */
	/* ------------------------------------------------------------------ */

	/** La contraseña nueva sólo como huella; la de antes, cifrada (para regresarla al deshacer). */
	private static function seal_entry( array $entry ) {
		if ( array_key_exists( 'post_password', $entry['before'] ) ) {
			$entry['before']['post_password'] = self::seal( (string) $entry['before']['post_password'] );
		}
		if ( array_key_exists( 'post_password', $entry['after'] ) ) {
			$entry['after']['post_password'] = self::fingerprint( (string) $entry['after']['post_password'] );
		}
		return $entry;
	}

	private static function secret_key() {
		$salt = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' );
		return hash( 'sha256', 'digitalisimo-post-manage|' . $salt, true );
	}

	private static function fingerprint( $password ) {
		return '' === (string) $password ? '' : 'h:' . hash_hmac( 'sha256', (string) $password, self::secret_key() );
	}

	private static function seal( $password ) {
		$password = (string) $password;
		if ( '' === $password || ! function_exists( 'openssl_encrypt' ) ) {
			return $password;
		}
		$iv  = random_bytes( 16 );
		$box = openssl_encrypt( $password, 'aes-256-cbc', self::secret_key(), OPENSSL_RAW_DATA, $iv );
		// Con su sello (HMAC): con otras claves del sitio no «descifra» basura, se nota y deshacer se niega.
		return false === $box ? $password : 'dgpm1:' . base64_encode( $iv . $box . hash_hmac( 'sha256', $iv . $box, self::secret_key(), true ) );
	}

	/** La contraseña guardada en el registro, o null si no se puede descifrar (otras claves del sitio, sin openssl). */
	private static function unseal( $sealed ) {
		$sealed = (string) $sealed;
		if ( 0 !== strpos( $sealed, 'dgpm1:' ) ) {
			return $sealed;
		}
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return null;
		}
		$raw = (string) base64_decode( substr( $sealed, 6 ), true );
		if ( strlen( $raw ) <= 48 || ! hash_equals( substr( $raw, -32 ), hash_hmac( 'sha256', substr( $raw, 0, -32 ), self::secret_key(), true ) ) ) {
			return null;
		}
		$plain = openssl_decrypt( substr( $raw, 16, -32 ), 'aes-256-cbc', self::secret_key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
		return false === $plain || '' === $plain ? null : $plain;
	}

	/* ------------------------------------------------------------------ */
	/* Fechas.                                                              */
	/* ------------------------------------------------------------------ */

	/** «AAAA-MM-DD HH:MM» en la hora del sitio → marca de tiempo; error en llano si está mal escrita o ya pasó. */
	private static function parse_date( $text ) {
		$text = is_scalar( $text ) ? trim( (string) $text ) : '';
		if ( '' === $text ) {
			return self::error( 'missing_date', 'Falta la fecha y la hora en que se publica.' );
		}
		if ( preg_match( '/^\d{4}-\d{1,2}-\d{1,2}$/', $text ) ) {
			return self::error( 'missing_time', 'Falta la hora: ¿a qué hora se publica?' );
		}
		// Año-mes-día y hora de 24 horas (con «T» o espacio y segundos opcionales); nada de adivinar otros formatos.
		if ( ! preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})(?:T|\s+)(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $text, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || (int) $m[4] > 23 || (int) $m[5] > 59 || ( isset( $m[6] ) && (int) $m[6] > 59 ) ) {
			return self::error( 'bad_date', 'No entendí la fecha «' . self::clip( $text ) . '». Va como año-mes-día y hora de 24 horas, por ejemplo 2026-12-08 09:00, en la hora del sitio.' );
		}
		$date = new DateTime( 'now', function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ) );
		$date->setDate( (int) $m[1], (int) $m[2], (int) $m[3] );
		$date->setTime( (int) $m[4], (int) $m[5], isset( $m[6] ) ? (int) $m[6] : 0 );
		$time = (int) $date->getTimestamp();
		if ( $time <= time() + 60 ) {
			return self::error( 'past_date', 'Esa fecha (' . self::when( $time ) . ') ya pasó. Para que salga ya, se publica ahora; si no, dime otra fecha.' );
		}
		return $time;
	}

	/** «2026-12-08 09:00:00» en la hora del sitio. */
	private static function local( $time ) {
		$date = new DateTime( '@' . (int) $time );
		$date->setTimezone( function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ) );
		return $date->format( 'Y-m-d H:i:s' );
	}

	/** La fecha de una entrada (o de una versión) como marca de tiempo: la GMT si la tiene, si no la del sitio. */
	private static function post_time( $post, $field = 'post_date' ) {
		$gmt = self::mysql_time( (string) ( $post->{$field . '_gmt'} ?? '' ), true );
		return $gmt ? $gmt : self::mysql_time( (string) ( $post->$field ?? '' ), false );
	}

	private static function mysql_time( $text, $gmt ) {
		if ( '' === $text || 0 === strpos( $text, '0000-00-00' ) ) {
			return 0;
		}
		$date = DateTime::createFromFormat( 'Y-m-d H:i:s', $text, $gmt ? new DateTimeZone( 'UTC' ) : ( function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ) ) );
		return $date ? (int) $date->getTimestamp() : 0;
	}

	/** «el lunes 8 de diciembre a las 9:00 a. m.» (con el año si no es este). */
	private static function when( $time, $article = 'el' ) {
		if ( ! $time ) {
			return '';
		}
		$date = new DateTime( '@' . (int) $time );
		$date->setTimezone( function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ) );
		$hour = (int) $date->format( 'G' );
		$h12  = 0 === $hour % 12 ? 12 : $hour % 12;
		$at   = ( 1 === $h12 ? 'a la ' : 'a las ' ) . $h12 . ':' . $date->format( 'i' ) . ( $hour < 12 ? ' a. m.' : ' p. m.' );
		return $article . ' ' . self::DAYS_ES[ (int) $date->format( 'w' ) ] . ' ' . self::day( $time ) . ' ' . $at;
	}

	/** «8 de diciembre» (con «de 2027» si no es este año). */
	private static function day( $time ) {
		$tz   = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		$date = new DateTime( '@' . (int) $time );
		$date->setTimezone( $tz );
		$now  = new DateTime( 'now', $tz );
		return (int) $date->format( 'j' ) . ' de ' . self::MONTHS_ES[ (int) $date->format( 'n' ) ] . ( $date->format( 'Y' ) !== $now->format( 'Y' ) ? ' de ' . $date->format( 'Y' ) : '' );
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
					return is_array( $row ) && isset( $row['id'], $row['post'], $row['action'] ) && (int) ( $row['time'] ?? 0 ) >= $cutoff;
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

	private static function new_id() {
		return function_exists( 'random_bytes' ) ? bin2hex( random_bytes( 8 ) ) : substr( md5( uniqid( '', true ) ), 0, 16 );
	}

	/* ------------------------------------------------------------------ */
	/* Palabras.                                                            */
	/* ------------------------------------------------------------------ */

	private static function error( $code, $message, $status = 400 ) {
		return new WP_Error( self::ERR . $code, $message, array( 'status' => (int) $status ) );
	}

	/** La capacidad del tipo (`cap->x`) o, si no la trae, la de siempre. */
	private static function cap( $object, $name ) {
		$caps = is_object( $object ) && isset( $object->cap ) ? (array) $object->cap : array();
		return (string) ( $caps[ $name ] ?? $name );
	}

	private static function column( array $fields, $index ) {
		$out = array();
		foreach ( $fields as $key => $pair ) {
			$out[ $key ] = $pair[ $index ];
		}
		return $out;
	}

	/** ¿Se nombra en femenino? (entradas y páginas sí; productos y lo demás, «el contenido», no). */
	private static function female( $post ) {
		return isset( self::TYPES[ $post->post_type ] ) ? self::TYPES[ $post->post_type ][1] : ( 'attachment' === $post->post_type );
	}

	/** «la» o «lo». */
	private static function pron( $post ) {
		return self::female( $post ) ? 'la' : 'lo';
	}

	private static function adj( $stem, $post ) {
		return $stem . ( self::female( $post ) ? 'a' : 'o' );
	}

	private static function status_word( $post ) {
		$word = self::STATUS_WORDS[ $post->post_status ] ?? (string) $post->post_status;
		return in_array( $post->post_status, array( 'publish', 'future', 'private' ), true ) ? self::adj( $word, $post ) : $word;
	}

	private static function type_word( $type ) {
		if ( isset( self::TYPES[ $type ] ) ) {
			return (string) preg_replace( '/^(la|el) /', '', self::TYPES[ $type ][0] );
		}
		$object = get_post_type_object( $type );
		$label  = is_object( $object ) && isset( $object->labels->singular_name ) ? (string) $object->labels->singular_name : 'contenido';
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $label, 'UTF-8' ) : strtolower( $label );
	}

	/** «las entradas», «las páginas», «los productos». */
	private static function plural( $type ) {
		$map = array( 'post' => 'las entradas', 'page' => 'las páginas', 'product' => 'los productos' );
		return $map[ $type ] ?? 'esos contenidos';
	}

	/** «la entrada «Título»», «el producto «Título»», «la imagen «Título»» o «el contenido «Título»». */
	private static function phrase( $post ) {
		$title = '«' . self::clip( self::title( $post ) ) . '»';
		if ( isset( self::TYPES[ $post->post_type ] ) ) {
			return self::TYPES[ $post->post_type ][0] . ' ' . $title;
		}
		return ( 'attachment' === $post->post_type ? 'la imagen ' : 'el contenido ' ) . $title;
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

	/** Lo que escribió la persona, sin comillas alrededor ni espacios de más. */
	private static function clean( $text, $max = 200 ) {
		$text = is_scalar( $text ) ? sanitize_text_field( (string) $text ) : '';
		$text = trim( $text, " \t«»\"“”'‘’" );
		return Digitalisimo_AI_Assistant_Tools::clip( $text, $max );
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

	/** Empieza en mayúscula y sin «a. m..» (la hora ya termina en punto). */
	private static function tidy( $text ) {
		return self::ucfirst( (string) preg_replace( '/([ap])\. m\.\./u', '$1. m.', (string) $text ) );
	}

	private static function ucfirst( $text ) {
		$text = (string) $text;
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $text, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $text, 1, null, 'UTF-8' ) : ucfirst( $text );
	}
}
