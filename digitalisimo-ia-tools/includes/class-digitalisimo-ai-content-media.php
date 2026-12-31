<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-digitalisimo-ai-content-uses.php';

/**
 * La biblioteca de medios desde el Asistente y el MCP (mandato del dueño del 2026-12-27, D-0072). La Ability
 * `digitalisimo-ia/content-media` (grupo a pedido `contenido`):
 *
 * - `list` (sólo lee): buscar por nombre, tipo, fechas, tamaño y «sin usar». `get`: los detalles de un archivo y dónde
 *   se usa. `options`: qué vale y qué va en otra herramienta.
 * - `update`: leyenda y descripción (el título y el texto alternativo ya los cambia `post-manage`, image_text).
 * - `delete`: borrar para siempre uno o varios archivos. Antes dice dónde se usa cada uno; no se puede deshacer, así
 *   que pide casilla (por el MCP, el segundo paso de Digitalisimo_AI_Confirm). Con la papelera de medios encendida
 *   (`MEDIA_TRASH`), van a la papelera y se puede deshacer.
 * - `replace`: cambia el ARCHIVO de un adjunto por el de otro de la biblioteca del mismo tipo, conservando el adjunto,
 *   su dirección y sus usos. Los tamaños que existían y WordPress ya no genera se vuelven a crear con la imagen nueva
 *   para que ninguna dirección vieja quede rota. Guarda una copia de los archivos de antes y se puede deshacer.
 * - `edit_image`: girar, voltear o recortar, con el editor de imágenes de WordPress (wp_save_image(): guarda un archivo
 *   nuevo y deja el original para «Restaurar imagen original»). Deshacer regresa los datos de antes.
 * - `undo`.
 *
 * Capacidad: `upload_files` para todo; `edit_post` o `delete_post` del adjunto para cambiarlo o borrarlo.
 *
 * Fuera a propósito: traer un archivo de una dirección de internet. wp_safe_remote_get() comprueba el nombre del
 * servidor pero lo vuelve a resolver al conectarse, y hacerlo sin hueco pide fijar la IP comprobada en cada salto;
 * hasta tener eso con su revisión, la persona sube el archivo al chat (Digitalisimo_AI_Assistant_Uploads).
 */
final class Digitalisimo_AI_Content_Media extends Digitalisimo_AI_Content_Tool {
	const NAME        = 'digitalisimo-ia/content-media';
	const CHANGES     = 'digitalisimo_ai_content_media_changes';
	const ERR         = 'digitalisimo_ia_content_media_';
	const ACTIONS     = array( 'update', 'delete', 'replace', 'edit_image', 'undo' );
	const READS       = array( 'list', 'get', 'options' );
	const DESTRUCTIVE = array( 'delete' );
	const WHAT        = 'la biblioteca de medios';
	const MAX         = 30;
	const MAX_DELETE  = 20;
	const SCAN        = 300;
	const MAX_BYTES   = 67108864;
	const BACKUPS     = 'digitalisimo-ai-undo';
	const TYPES       = array( 'image' => 'image', 'video' => 'video', 'audio' => 'audio', 'document' => array( 'application', 'text' ) );
	const ONE         = array( 'media', 'media_id' );
	const FILTERS     = array( 'search', 'type', 'after', 'before', 'unused', 'min_kb', 'order', 'page', 'limit' );
	const HALF        = 'a medias';
	const PARTIAL     = ' Tu sitio tiene tanto contenido que no lo revisé todo.';
	const UNFINISHED  = 'Tu sitio tiene mucho contenido y todavía no termino de buscar dónde se usan estos archivos. Aún no digo cuáles están sin usar, para no equivocarme. Pide lo mismo otra vez y sigo donde me quedé.';
	const UNSEEN      = 'Puede usarse en lugares que no puedo ver (hojas de estilo, otros complementos, otros sitios).';

	public static function definition() {
		return array(
			'label'               => 'Biblioteca de medios',
			'description'         => 'Los archivos de la biblioteca de medios (imágenes, videos, documentos). list (sólo lee): search (nombre), type (image, video, audio, document), after y before (AAAA-MM-DD), unused true (los que no encontré en uso), min_kb, order (date, size, name), page. get (media: título o archivo, o media_id): detalles y dónde se usa. update (set con caption: leyenda, description). delete (media, media_id o ids, hasta ' . self::MAX_DELETE . '): borra para siempre; la tarjeta dice dónde se usa cada uno. replace (media y with: otro archivo de la biblioteca del mismo tipo, o with_id): cambia el archivo y conserva el adjunto, su dirección y sus usos. edit_image (media y rotate left, right o half; flip horizontal o vertical; o crop con x, y, width, height en píxeles). options (sólo lee). undo (change_id o el último). El título y el texto alternativo van con post-manage (image_text); una copia de otro tamaño, con image_resize. Traer un archivo de una dirección de internet no se puede: que la persona lo suba al chat. Si coincide con varios no cambia nada y dice cuáles: pregunta cuál.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'    => array( 'type' => 'string', 'enum' => array_merge( self::READS, self::ACTIONS ) ),
					'media'     => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Título o nombre del archivo.' ),
					'media_id'  => array( 'type' => 'integer', 'minimum' => 1 ),
					'ids'       => array( 'type' => 'array', 'maxItems' => self::MAX_DELETE, 'items' => array( 'type' => 'integer', 'minimum' => 1 ) ),
					'set'       => array( 'type' => 'object' ),
					'with'      => array( 'type' => 'string', 'maxLength' => 200 ),
					'with_id'   => array( 'type' => 'integer', 'minimum' => 1 ),
					'rotate'    => array( 'type' => 'string', 'maxLength' => 20 ),
					'flip'      => array( 'type' => 'string', 'maxLength' => 20 ),
					'crop'      => array( 'type' => 'object' ),
					'search'    => array( 'type' => 'string', 'maxLength' => 200 ),
					'type'      => array( 'type' => 'string', 'maxLength' => 20 ),
					'after'     => array( 'type' => 'string', 'maxLength' => 10 ),
					'before'    => array( 'type' => 'string', 'maxLength' => 10 ),
					'unused'    => array( 'type' => 'boolean' ),
					'min_kb'    => array( 'type' => 'integer', 'minimum' => 1 ),
					'order'     => array( 'type' => 'string', 'maxLength' => 10 ),
					'page'      => array( 'type' => 'integer', 'minimum' => 1 ),
					'limit'     => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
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
		if ( ! current_user_can( 'upload_files' ) ) {
			return in_array( $action, self::READS, true ) ? false : self::forbidden( 'Tu usuario no puede usar la biblioteca de medios.' );
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Un archivo de la biblioteca.                                         */
	/* ------------------------------------------------------------------ */

	private static function is_media( $post ) {
		return is_object( $post ) && 'attachment' === (string) ( $post->post_type ?? '' );
	}

	private static function file_name( $att ) {
		$file = (string) get_post_meta( (int) $att->ID, '_wp_attached_file', true );
		return '' !== $file ? basename( $file ) : '';
	}

	private static function title( $att ) {
		$title = trim( wp_strip_all_tags( (string) $att->post_title ) );
		return '' !== $title ? $title : self::file_name( $att );
	}

	private static function kind_word( $att ) {
		$mime = (string) ( $att->post_mime_type ?? '' );
		foreach ( array( 'image/' => 'la imagen', 'video/' => 'el video', 'audio/' => 'el audio' ) as $prefix => $word ) {
			if ( 0 === strpos( $mime, $prefix ) ) {
				return $word;
			}
		}
		return 'el archivo';
	}

	/** «la imagen «Fachada» (archivo fachada.jpg)». */
	private static function named( $att, $file = true ) {
		$name = self::file_name( $att );
		return self::kind_word( $att ) . ' «' . self::clip( self::title( $att ) ) . '»' . ( $file && '' !== $name && self::norm( $name ) !== self::norm( self::title( $att ) ) ? ' (archivo ' . self::clip( $name ) . ')' : '' );
	}

	/** El archivo por su número o por su título o nombre de archivo. */
	private static function find_media( $name, $id, $cap = 'edit_post', $what = 'media' ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$att = get_post( $id );
			if ( ! self::is_media( $att ) ) {
				return self::error( 'not_found', 'No encontré ese archivo en tu biblioteca de medios.' );
			}
			return self::allowed( $att, $cap );
		}
		$name = self::clean( $name );
		if ( '' === $name ) {
			return self::error( 'missing_media', 'Falta qué archivo de la biblioteca (' . $what . '): su título o el nombre del archivo.' );
		}
		$bare  = (string) preg_replace( '/\.[a-z0-9]{2,5}$/i', '', $name );
		$base  = array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 200, 'no_found_rows' => true, 'orderby' => 'date', 'order' => 'DESC' );
		$names = array();
		$found = array();
		foreach ( array( get_posts( $base + array( 's' => $name ) ), get_posts( $base + array( 'meta_query' => array( array( 'key' => '_wp_attached_file', 'value' => $bare, 'compare' => 'LIKE' ) ) ) ) ) as $list ) {
			foreach ( (array) $list as $att ) {
				if ( self::is_media( $att ) ) {
					$file                    = self::file_name( $att );
					$found[ (int) $att->ID ] = $att;
					$names[ (int) $att->ID ] = array( (string) $att->post_title, $file, (string) preg_replace( '/\.[a-z0-9]{2,5}$/i', '', $file ) );
				}
			}
		}
		$shown = array();
		foreach ( $found as $fid => $att ) {
			$shown[ $fid ] = self::named( $att ) . ' (media_id ' . $fid . ')';
		}
		$hit = self::pick( $name, $names, 'ningún archivo de tu biblioteca', $shown );
		if ( is_wp_error( $hit ) && 'not_found' === substr( $hit->get_error_code(), -9 ) ) {
			return self::error( 'not_found', 'No encontré ningún archivo que se llame «' . self::clip( $name ) . '» en tu biblioteca de medios. Búscalo con list; si la persona lo tiene en su equipo, que lo suba al chat.' );
		}
		return is_wp_error( $hit ) ? $hit : self::allowed( $found[ (int) $hit ], $cap );
	}

	private static function allowed( $att, $cap ) {
		if ( '' !== $cap && ! current_user_can( $cap, (int) $att->ID ) ) {
			return self::forbidden( 'Tu usuario no puede ' . ( 'delete_post' === $cap ? 'borrar' : 'cambiar' ) . ' ' . self::named( $att, false ) . ' (lo subió otra persona).' );
		}
		return $att;
	}

	private static function meta( $id ) {
		$meta = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( (int) $id, true ) : get_post_meta( (int) $id, '_wp_attachment_metadata', true );
		return is_array( $meta ) ? $meta : array();
	}

	private static function path( $id ) {
		return function_exists( 'get_attached_file' ) ? (string) get_attached_file( (int) $id, true ) : '';
	}

	private static function bytes( $id ) {
		$meta = self::meta( $id );
		if ( ! empty( $meta['filesize'] ) ) {
			return (int) $meta['filesize'];
		}
		$path = self::path( $id );
		return '' !== $path && is_file( $path ) ? (int) filesize( $path ) : 0;
	}

	/** Dónde se usa (frases): por la dirección de cualquiera de sus archivos y por su número. */
	private static function uses( $att ) {
		return Digitalisimo_AI_Content_Uses::of( $att );
	}

	private static function forget() {
		Digitalisimo_AI_Content_Uses::forget();
	}

	private static function row( $att, $full = false ) {
		$id   = (int) $att->ID;
		$meta = self::meta( $id );
		$row  = array( 'media_id' => $id, 'titulo' => (string) $att->post_title, 'archivo' => self::file_name( $att ), 'tipo' => (string) $att->post_mime_type, 'kb' => (int) ceil( self::bytes( $id ) / 1024 ), 'fecha' => substr( (string) ( $att->post_date ?? '' ), 0, 10 ) );
		if ( ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
			$row['medidas'] = (int) $meta['width'] . ' × ' . (int) $meta['height'];
		}
		if ( 0 === strpos( (string) $att->post_mime_type, 'image/' ) ) {
			$row['texto_alternativo'] = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		}
		if ( $full ) {
			$row['enlace']      = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $id ) : '';
			$row['leyenda']     = (string) $att->post_excerpt;
			$row['descripcion'] = (string) $att->post_content;
			$parent             = (int) ( $att->post_parent ?? 0 ) ? get_post( (int) $att->post_parent ) : null;
			if ( $parent ) {
				$row['subido_a'] = self::phrase( $parent );
			}
			$row['se_usa_en'] = self::uses( $att );
			$row['nota_usos'] = ( $row['se_usa_en'] ? '' : 'No encontré dónde se use. ' ) . self::UNSEEN . ( Digitalisimo_AI_Content_Uses::partial( $att ) ? self::PARTIAL : '' );
			$twins            = Digitalisimo_AI_Content_Uses::twins( $id );
			if ( $twins ) {
				$row['comparte_archivo'] = 'Otras fichas de la biblioteca usan este mismo archivo: media_id ' . self::join( $twins ) . '.';
			}
		}
		return $row;
	}

	/* ------------------------------------------------------------------ */
	/* Leer.                                                                */
	/* ------------------------------------------------------------------ */

	protected static function read( $action, array $input ) {
		if ( 'options' === $action ) {
			return array(
				'list'       => 'search (nombre o título), type (' . self::join( array_keys( self::TYPES ), ' o ' ) . '), after y before (AAAA-MM-DD, fecha de subida), unused true, min_kb, order (date: lo más nuevo primero; size: lo más pesado primero; name), page y limit (hasta 50). Con unused, min_kb u order size se revisan los ' . self::SCAN . ' más nuevos que coinciden. Con unused, si el sitio es muy grande puede contestar «incompleto»: repite la misma llamada y sigue donde iba.',
				'update'     => 'set con caption (la leyenda que se ve bajo la imagen) o description; vacío lo quita.',
				'delete'     => 'media, media_id o ids (hasta ' . self::MAX_DELETE . '). Borra para siempre el archivo y sus tamaños; no se puede deshacer' . ( self::trash_on() ? ' (en este sitio van a la papelera de medios y sí se puede).' : '.' ),
				'replace'    => 'media (el que se queda, con su dirección) y with o with_id (el archivo nuevo, que ya está en la biblioteca y es del mismo tipo: jpg con jpg, png con png, pdf con pdf). El nuevo se queda también en la biblioteca.',
				'edit_image' => 'Una sola cosa por llamada: rotate (left, right o half), flip (horizontal: como espejo; vertical: de cabeza) o crop {x, y, width, height} en píxeles desde la esquina de arriba a la izquierda (get da las medidas). Donde la imagen ya está puesta con su dirección de antes se sigue viendo la de antes.',
				'en_otra'    => 'Título y texto alternativo: post-manage (image_text). Copia de otro tamaño: post-manage (image_resize). Cambiar el nombre del archivo: post-manage (image_rename). Imagen destacada: post-manage (featured_image). Subir un archivo: la persona lo adjunta en el chat.',
				'no_se_puede' => 'Traer un archivo desde una dirección de internet: que la persona lo descargue y lo suba al chat.',
			);
		}
		if ( 'get' === $action ) {
			$bad = self::keys( $input, self::ONE, 'get' );
			if ( $bad ) {
				return $bad;
			}
			$att = self::find_media( $input['media'] ?? '', $input['media_id'] ?? 0, '' );
			return is_wp_error( $att ) ? $att : self::row( $att, true );
		}
		$bad = self::keys( $input, self::FILTERS, 'list' );
		if ( $bad ) {
			return $bad;
		}
		$args = array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'no_found_rows' => true, 'orderby' => 'date', 'order' => 'DESC' );
		if ( '' !== self::clean( $input['search'] ?? '' ) ) {
			$args['s'] = self::clean( $input['search'] );
		}
		$type = self::norm( $input['type'] ?? '' );
		$type = array( 'imagen' => 'image', 'imagenes' => 'image', 'documento' => 'document', 'documentos' => 'document', 'pdf' => 'document' )[ $type ] ?? $type;
		if ( '' !== $type ) {
			if ( ! isset( self::TYPES[ $type ] ) ) {
				return self::error( 'value', 'En type vale ' . self::join( array_keys( self::TYPES ), ' o ' ) . '.' );
			}
			$args['post_mime_type'] = self::TYPES[ $type ];
		}
		$dates = array();
		foreach ( array( 'after', 'before' ) as $key ) {
			$day = is_scalar( $input[ $key ] ?? null ) ? trim( (string) $input[ $key ] ) : '';
			if ( '' === $day ) {
				continue;
			}
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
				return self::error( 'value', 'En ' . $key . ' va una fecha como AAAA-MM-DD.' );
			}
			$dates[ $key ] = $day . ( 'after' === $key ? ' 00:00:00' : ' 23:59:59' );
		}
		if ( $dates ) {
			$args['date_query'] = array( $dates + array( 'inclusive' => true ) );
		}
		$order = self::norm( $input['order'] ?? 'date' );
		$order = array( 'fecha' => 'date', 'tamano' => 'size', 'peso' => 'size', 'nombre' => 'name' )[ $order ] ?? $order;
		if ( ! in_array( $order, array( 'date', 'size', 'name' ), true ) ) {
			return self::error( 'value', 'En order vale date, size o name.' );
		}
		$unused = ! empty( $input['unused'] );
		$min    = max( 0, (int) ( $input['min_kb'] ?? 0 ) );
		$limit  = min( 50, max( 1, (int) ( $input['limit'] ?? 20 ) ) );
		$page   = max( 1, (int) ( $input['page'] ?? 1 ) );
		if ( 'name' === $order ) {
			$args['orderby'] = 'title';
			$args['order']   = 'ASC';
		}
		$scan = $unused || $min || 'size' === $order;
		$out  = array( 'pagina' => $page );
		if ( ! $scan ) {
			$rows = array_values( array_filter( (array) get_posts( $args + array( 'posts_per_page' => $limit + 1, 'offset' => ( $page - 1 ) * $limit ) ), array( __CLASS__, 'is_media' ) ) );
			$more = count( $rows ) > $limit;
			$rows = array_slice( $rows, 0, $limit );
		} else {
			$all   = array_values( array_filter( (array) get_posts( $args + array( 'posts_per_page' => self::SCAN ) ), array( __CLASS__, 'is_media' ) ) );
			if ( $min ) {
				$all = array_values( array_filter( $all, function ( $att ) use ( $min ) { return (int) ceil( self::bytes( (int) $att->ID ) / 1024 ) >= $min; } ) ); // Como el «kb» que se muestra.
			}
			if ( 'size' === $order ) {
				usort( $all, function ( $a, $b ) { return self::bytes( (int) $b->ID ) <=> self::bytes( (int) $a->ID ); } );
			}
			if ( $unused ) {
				// Todos a la vez, recorriendo el contenido una sola vez; la página siguiente usa la misma respuesta.
				$seen = Digitalisimo_AI_Content_Uses::unused( $all, $page > 1 );
				if ( ! $seen['done'] ) {
					return array( 'pagina' => $page, 'archivos' => array(), 'incompleto' => true, 'nota' => self::UNFINISHED );
				}
				$free = array_flip( $seen['unused'] );
				$left = array_values( array_filter( $all, function ( $att ) use ( $free ) { return isset( $free[ (int) $att->ID ] ); } ) );
				$more = count( $left ) > $page * $limit;
				$rows = array_slice( $left, ( $page - 1 ) * $limit, $limit );
				$late = empty( $seen['fresh'] ) ? self::used_since( $rows ) : array( 0, 0 );
				$out['revisados'] = count( $all );
				$out['sin_usar']  = count( $left ) - $late[0];
				$out['nota']      = ( $late[0] ? ( 1 === $late[0] ? 'Dejé fuera uno que ya se usa' : 'Dejé fuera ' . $late[0] . ' que ya se usan' ) . ' desde que empecé a revisar. ' : '' ) . ( $late[1] ? 'A ' . $late[1] . ' no alcancé a volver a comprobarlos y no los nombro: ' . self::fewer( $page, $limit ) . ' ' : '' ) . 'Son los que no encontré en uso entre los ' . count( $all ) . ' revisados' . ( count( $all ) >= self::SCAN ? ' (los más nuevos; para los de antes, pide otra vez con before)' : '' ) . '. ' . self::UNSEEN;
			} else {
				$more = count( $all ) > $page * $limit;
				$rows = array_slice( $all, ( $page - 1 ) * $limit, $limit );
			}
		}
		$out['archivos'] = array_map( array( __CLASS__, 'row' ), $rows );
		if ( $more ) {
			$out['siguiente'] = 'Hay más: page ' . ( $page + 1 ) . '.';
		}
		return $out;
	}

	/** Cómo pedir los mismos archivos de menos en menos: la misma página con otro limit son otros. */
	private static function fewer( $page, $limit ) {
		if ( $limit < 2 ) {
			return 'repite la misma llamada.';
		}
		$less  = (int) ceil( $limit / 2 );
		$pages = range( intdiv( ( $page - 1 ) * $limit, $less ) + 1, (int) ceil( $page * $limit / $less ) );
		$last  = array_pop( $pages );
		return 'pide esos mismos con limit ' . $less . ', page ' . implode( ', ', $pages ) . ' y page ' . $last . '.';
	}

	/**
	 * La lista de «sin usar» puede ser de hace unos minutos (la página siguiente, o una búsqueda que se hizo en varias veces): antes de
	 * nombrar un archivo se vuelve a buscar. Quita de `$rows` los que ya se usan y los que no dio tiempo de comprobar.
	 *
	 * @return array{0:int,1:int} Cuántos ya se usan y cuántos no se comprobaron.
	 */
	private static function used_since( array &$rows ) {
		$stop = microtime( true ) + (float) apply_filters( 'digitalisimo_ai_unused_seconds', Digitalisimo_AI_Content_Uses::SECONDS );
		$keep = array();
		$used = 0;
		$left = 0;
		foreach ( $rows as $att ) {
			if ( microtime( true ) >= $stop ) {
				++$left;
			} elseif ( Digitalisimo_AI_Content_Uses::of( $att ) ) {
				++$used;
			} elseif ( Digitalisimo_AI_Content_Uses::partial( $att ) ) {
				++$left;
			} else {
				$keep[] = $att;
			}
		}
		$rows = $keep;
		return array( $used, $left );
	}

	private static function trash_on() {
		return defined( 'MEDIA_TRASH' ) && MEDIA_TRASH && ( ! defined( 'EMPTY_TRASH_DAYS' ) || (int) EMPTY_TRASH_DAYS > 0 );
	}

	/* ------------------------------------------------------------------ */
	/* El plan (sin escribir nada).                                         */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		$action = (string) ( $input['action'] ?? '' );
		switch ( $action ) {
			case 'update':
				return self::plan_update( $input );
			case 'delete':
				return self::plan_delete( $input );
			case 'replace':
				return self::plan_replace( $input );
			case 'edit_image':
				return self::plan_edit( $input );
		}
		return self::error( 'action', 'Esa acción no existe.' );
	}

	private static function plan_update( array $input ) {
		$bad = self::keys( $input, array_merge( self::ONE, array( 'set' ) ), 'update' );
		if ( $bad ) {
			return $bad;
		}
		$att = self::find_media( $input['media'] ?? '', $input['media_id'] ?? 0 );
		if ( is_wp_error( $att ) ) {
			return $att;
		}
		$set = $input['set'] ?? null;
		if ( ! is_array( $set ) || ! $set ) {
			return self::error( 'missing_set', 'Falta qué se cambia: set con caption (leyenda) o description.' );
		}
		$extra = array_diff( array_map( 'strval', array_keys( $set ) ), array( 'caption', 'description' ) );
		if ( $extra ) {
			return self::error( 'unknown_key', 'En set vale caption (la leyenda) y description. El título y el texto alternativo se cambian con post-manage (image_text). No cambié nada.' );
		}
		$changes = array();
		foreach ( array( 'caption' => 'post_excerpt', 'description' => 'post_content' ) as $key => $column ) {
			if ( ! array_key_exists( $key, $set ) ) {
				continue;
			}
			if ( ! is_scalar( $set[ $key ] ) ) {
				return self::error( 'value', 'En ' . $key . ' va un texto.' );
			}
			$text = trim( (string) $set[ $key ] );
			if ( strlen( $text ) > 20000 ) {
				return self::error( 'too_big', 'Ese texto es demasiado largo.' );
			}
			if ( self::would_save( $column, $text, (int) $att->ID ) !== $text ) {
				return self::filtered( $column, $text, (int) $att->ID );
			}
			if ( $text !== (string) $att->$column ) {
				$changes[ $key ] = array( (string) $att->$column, $text );
			}
		}
		if ( ! $changes ) {
			return self::nothing( self::ucfirst( self::named( $att, false ) ) . ' ya tiene eso.' );
		}
		// Guardar vuelve a pasar por el filtro de WordPress lo que no se cambia: si le quitaría algo, no se guarda.
		foreach ( array( 'post_title' => '', 'post_excerpt' => 'caption', 'post_content' => 'description' ) as $column => $key ) {
			if ( ! isset( $changes[ $key ] ) && self::would_save( $column, (string) $att->$column, (int) $att->ID ) !== (string) $att->$column ) {
				return self::error( 'filtered', self::ucfirst( self::named( $att, false ) ) . ' tiene código que tu usuario no puede publicar y WordPress se lo quitaría al guardar. No cambié nada.' );
			}
		}
		return array( 'action' => 'update', 'media' => $att, 'changes' => $changes, 'before' => md5( $att->post_excerpt . '|' . $att->post_content ) );
	}

	private static function plan_delete( array $input ) {
		$bad = self::keys( $input, array_merge( self::ONE, array( 'ids' ) ), 'delete' );
		if ( $bad ) {
			return $bad;
		}
		$list = array();
		if ( isset( $input['ids'] ) ) {
			if ( ! is_array( $input['ids'] ) || ! $input['ids'] || isset( $input['media'] ) || isset( $input['media_id'] ) ) {
				return self::error( 'value', 'En ids va la lista de números (media_id) de los archivos, sola: sin media ni media_id.' );
			}
			if ( count( $input['ids'] ) > self::MAX_DELETE ) {
				return self::error( 'too_many', 'Son demasiados de una vez: hasta ' . self::MAX_DELETE . ' por llamada.' );
			}
			foreach ( array_unique( array_map( 'intval', $input['ids'] ) ) as $id ) {
				$att = self::find_media( '', $id > 0 ? $id : -1, 'delete_post' );
				if ( is_wp_error( $att ) ) {
					return $id > 0 && 'not_found' === substr( $att->get_error_code(), -9 ) ? self::error( 'not_found', 'No encontré el archivo ' . $id . ' en tu biblioteca. No borré nada.' ) : $att;
				}
				$list[] = $att;
			}
		} else {
			$att = self::find_media( $input['media'] ?? '', $input['media_id'] ?? 0, 'delete_post' );
			if ( is_wp_error( $att ) ) {
				return $att;
			}
			$list[] = $att;
		}
		$items = array();
		foreach ( $list as $att ) {
			$items[] = array( 'media' => $att, 'name' => self::named( $att ), 'file' => (string) get_post_meta( (int) $att->ID, '_wp_attached_file', true ), 'uses' => self::uses( $att ), 'twins' => array_values( array_diff( Digitalisimo_AI_Content_Uses::twins( (int) $att->ID ), array_map( function ( $one ) { return (int) $one->ID; }, $list ) ) ), 'partial' => Digitalisimo_AI_Content_Uses::partial( $att ) );
		}
		return array( 'action' => 'delete', 'items' => $items, 'trash' => self::trash_on() );
	}

	private static function plan_replace( array $input ) {
		$bad = self::keys( $input, array_merge( self::ONE, array( 'with', 'with_id' ) ), 'replace' );
		if ( $bad ) {
			return $bad;
		}
		$att = self::find_media( $input['media'] ?? '', $input['media_id'] ?? 0 );
		if ( is_wp_error( $att ) ) {
			return $att;
		}
		$new = self::find_media( $input['with'] ?? '', $input['with_id'] ?? 0, '', 'with' );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		if ( (int) $new->ID === (int) $att->ID ) {
			return self::error( 'same', 'Es el mismo archivo: no hay nada que reemplazar.' );
		}
		if ( (string) $new->post_mime_type !== (string) $att->post_mime_type ) {
			return self::error( 'other_type', self::ucfirst( self::named( $new ) ) . ' es de otro tipo que ' . self::named( $att ) . ': al cambiar de tipo cambiaría su dirección y se romperían sus usos. Hace falta un archivo del mismo tipo. No cambié nada.' );
		}
		$source = self::source( (int) $new->ID );
		$target = self::path( (int) $att->ID );
		if ( '' === $source || ! is_file( $source ) || '' === $target || ! is_file( $target ) || ! is_writable( dirname( $target ) ) || ! self::inside_uploads( $target ) || ! self::inside_uploads( $source ) ) {
			return self::error( 'no_file', 'No encuentro en el servidor el archivo de uno de los dos, o no puedo escribir en su carpeta. No cambié nada.' );
		}
		if ( filesize( $source ) > self::MAX_BYTES ) {
			return self::error( 'too_big', 'El archivo nuevo es demasiado grande para cambiarlo desde aquí.' );
		}
		// Otra ficha con el mismo archivo principal (una traducción) cambia con ésta: es la misma dirección.
		$twins = array();
		foreach ( Digitalisimo_AI_Content_Uses::twins( (int) $att->ID ) as $twin ) {
			if ( self::path( $twin ) === $target ) {
				if ( ! current_user_can( 'edit_post', $twin ) ) {
					return self::forbidden( 'Otra ficha de tu biblioteca usa el mismo archivo que ' . self::named( $att, false ) . ' y tu usuario no puede cambiarla. No cambié nada.' );
				}
				$twins[] = $twin;
			}
		}
		return array( 'action' => 'replace', 'media' => $att, 'with' => $new, 'uses' => self::uses( $att ), 'twins' => $twins, 'before' => self::state( (int) $att->ID ), 'source' => md5_file( $source ) );
	}

	private static function plan_edit( array $input ) {
		$bad = self::keys( $input, array_merge( self::ONE, array( 'rotate', 'flip', 'crop' ) ), 'edit_image' );
		if ( $bad ) {
			return $bad;
		}
		$att = self::find_media( $input['media'] ?? '', $input['media_id'] ?? 0 );
		if ( is_wp_error( $att ) ) {
			return $att;
		}
		$meta = self::meta( (int) $att->ID );
		$w    = (int) ( $meta['width'] ?? 0 );
		$h    = (int) ( $meta['height'] ?? 0 );
		if ( 0 !== strpos( (string) $att->post_mime_type, 'image/' ) || 'image/svg+xml' === (string) $att->post_mime_type || ! $w || ! $h ) {
			return self::error( 'not_image', self::ucfirst( self::named( $att ) ) . ' no es una imagen que WordPress pueda girar o recortar.' );
		}
		$given = array_values( array_filter( array( 'rotate', 'flip', 'crop' ), function ( $key ) use ( $input ) { return isset( $input[ $key ] ) && '' !== $input[ $key ] && array() !== $input[ $key ]; } ) );
		if ( 1 !== count( $given ) ) {
			return self::error( 'value', 'Hace falta una sola de estas: rotate (left, right o half), flip (horizontal o vertical) o crop {x, y, width, height}.' );
		}
		// Con IMAGE_EDIT_OVERWRITE, WordPress escribe encima de una imagen ya editada: no queda nada para deshacer.
		$kept = get_post_meta( (int) $att->ID, '_wp_attachment_backup_sizes', true );
		$over = defined( 'IMAGE_EDIT_OVERWRITE' ) && IMAGE_EDIT_OVERWRITE && is_array( $kept ) && isset( $kept['full-orig']['file'] ) && (string) $kept['full-orig']['file'] !== self::file_name( $att );
		if ( $over && Digitalisimo_AI_Content_Uses::twins( (int) $att->ID ) ) {
			return self::error( 'shared', 'Otra ficha de tu biblioteca usa el mismo archivo que ' . self::named( $att, false ) . ' y este sitio escribe encima de la imagen al editarla: se cambiarían las dos. No cambié nada.' );
		}
		$plan = array( 'action' => 'edit_image', 'media' => $att, 'before' => self::state( (int) $att->ID ), 'uses' => self::uses( $att ), 'over' => $over );
		if ( 'rotate' === $given[0] ) {
			$key   = self::norm( is_scalar( $input['rotate'] ) ? (string) $input['rotate'] : '' );
			$turns = array( 'left' => 90, 'izquierda' => 90, 'right' => -90, 'derecha' => -90, 'half' => 180, 'media vuelta' => 180, '180' => 180 );
			if ( ! isset( $turns[ $key ] ) ) {
				return self::error( 'value', 'En rotate vale left (a la izquierda), right (a la derecha) o half (media vuelta).' );
			}
			return $plan + array( 'op' => array( 'r' => $turns[ $key ] ), 'words' => array( 90 => 'girar un cuarto de vuelta a la izquierda', -90 => 'girar un cuarto de vuelta a la derecha', 180 => 'girar media vuelta' )[ $turns[ $key ] ] );
		}
		if ( 'flip' === $given[0] ) {
			$key = self::norm( is_scalar( $input['flip'] ) ? (string) $input['flip'] : '' );
			if ( ! in_array( $key, array( 'horizontal', 'vertical' ), true ) ) {
				return self::error( 'value', 'En flip vale horizontal (como en un espejo) o vertical (de cabeza).' );
			}
			// Como el editor de WordPress: 1 voltea de arriba abajo; 2, de izquierda a derecha.
			return $plan + array( 'op' => array( 'f' => 'vertical' === $key ? 1 : 2 ), 'words' => 'horizontal' === $key ? 'voltear como en un espejo (izquierda y derecha cambian de lado)' : 'voltear de cabeza (arriba y abajo cambian de lado)' );
		}
		$crop  = is_array( $input['crop'] ) ? $input['crop'] : array();
		$extra = array_diff( array_map( 'strval', array_keys( $crop ) ), array( 'x', 'y', 'width', 'height' ) );
		foreach ( array( 'x', 'y', 'width', 'height' ) as $key ) {
			if ( $extra || ! isset( $crop[ $key ] ) || ! is_numeric( $crop[ $key ] ) || (int) $crop[ $key ] < 0 ) {
				return self::error( 'value', 'En crop van x, y, width y height, en píxeles (la imagen mide ' . $w . ' × ' . $h . ').' );
			}
		}
		list( $x, $y, $cw, $ch ) = array( (int) $crop['x'], (int) $crop['y'], (int) $crop['width'], (int) $crop['height'] );
		if ( $cw < 1 || $ch < 1 || $x + $cw > $w || $y + $ch > $h ) {
			return self::error( 'value', 'Ese recorte se sale de la imagen, que mide ' . $w . ' × ' . $h . ' píxeles.' );
		}
		if ( 0 === $x && 0 === $y && $cw === $w && $ch === $h ) {
			return self::nothing( self::ucfirst( self::named( $att, false ) ) . ' ya mide eso.' );
		}
		return $plan + array( 'op' => array( 'c' => array( 'x' => $x, 'y' => $y, 'w' => $cw, 'h' => $ch ) ), 'words' => 'recortar a ' . $cw . ' × ' . $ch . ' píxeles (hoy mide ' . $w . ' × ' . $h . ')' );
	}

	/* ------------------------------------------------------------------ */
	/* Archivos.                                                            */
	/* ------------------------------------------------------------------ */

	/** El archivo original de un adjunto (sin escalar, si WordPress guardó uno). */
	private static function source( $id ) {
		$orig = function_exists( 'wp_get_original_image_path' ) && function_exists( 'wp_attachment_is_image' ) && wp_attachment_is_image( (int) $id ) ? wp_get_original_image_path( (int) $id, true ) : '';
		return is_string( $orig ) && '' !== $orig && is_file( $orig ) ? $orig : self::path( $id );
	}

	/** Todos los archivos de un adjunto, también los de antes de editarlo: nombre => [ruta, ancho, alto, clase]. */
	private static function files( $id ) {
		$main = self::path( $id );
		$out  = array();
		foreach ( '' === $main ? array() : Digitalisimo_AI_Content_Uses::files( $id ) as $name => $row ) {
			$out[ $name ] = array( dirname( $main ) . '/' . $name, $row[0], $row[1], $row[2] );
		}
		return $out;
	}

	/** Los archivos de esa carpeta que WordPress puede escribir al generar los tamaños de `$orig`, los que hay hoy. @return string[] */
	private static function nearby( $orig ) {
		$out  = array();
		$stem = preg_quote( pathinfo( $orig, PATHINFO_FILENAME ), '#' );
		foreach ( (array) @scandir( dirname( $orig ) ) as $name ) { // phpcs:ignore
			if ( is_string( $name ) && preg_match( '#^' . $stem . '(?:-(?:scaled|rotated|pdf))*(?:-\d+x\d+)?(?:\.[a-z0-9]{2,5}){1,2}$#i', $name ) && is_file( dirname( $orig ) . '/' . $name ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	private static function backups_of( $id ) {
		$kept = get_post_meta( (int) $id, '_wp_attachment_backup_sizes', true );
		return is_array( $kept ) ? $kept : array();
	}

	/** Los datos de una ficha que cambian con sus archivos, y cómo se regresan. */
	private static function facts( $id ) {
		return array( 'file' => (string) get_post_meta( (int) $id, '_wp_attached_file', true ), 'meta' => self::meta( $id ), 'backup_sizes' => self::backups_of( $id ) );
	}

	private static function put_facts( $id, array $facts ) {
		update_post_meta( $id, '_wp_attached_file', wp_slash( (string) $facts['file'] ) );
		if ( empty( $facts['meta'] ) ) {
			delete_post_meta( $id, '_wp_attachment_metadata' );
		} else {
			update_post_meta( $id, '_wp_attachment_metadata', wp_slash( (array) $facts['meta'] ) );
		}
		if ( empty( $facts['backup_sizes'] ) ) {
			delete_post_meta( $id, '_wp_attachment_backup_sizes' );
		} else {
			update_post_meta( $id, '_wp_attachment_backup_sizes', wp_slash( (array) $facts['backup_sizes'] ) );
		}
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $id );
		}
		return self::facts( $id ) == $facts; // phpcs:ignore
	}

	protected static function locks( array $plan ) {
		$ids = array();
		foreach ( (array) ( $plan['items'] ?? array() ) as $item ) {
			$ids = array_merge( $ids, array( (int) $item['media']->ID ), $item['twins'] );
		}
		foreach ( (array) ( $plan['list'] ?? array() ) as $att ) {
			$ids[] = (int) $att->ID;
		}
		if ( isset( $plan['media'] ) ) {
			$ids = array_merge( $ids, array( (int) $plan['media']->ID ), Digitalisimo_AI_Content_Uses::twins( (int) $plan['media']->ID ) );
		}
		$ids = array_unique( $ids );
		sort( $ids );
		return array_map( function ( $id ) { return 'post|' . $id; }, $ids );
	}

	/** La huella de un adjunto: su archivo, sus datos, sus copias de edición y el contenido del archivo principal. */
	private static function state( $id ) {
		$main = self::path( $id );
		return md5( serialize( array( (string) get_post_meta( (int) $id, '_wp_attached_file', true ), self::meta( $id ), self::backups_of( $id ), '' !== $main && is_file( $main ) ? md5_file( $main ) : '' ) ) );
	}

	private static function backup_root() {
		$up = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : array();
		return empty( $up['basedir'] ) ? '' : rtrim( (string) $up['basedir'], '/' ) . '/' . self::BACKUPS;
	}

	private static function rmdir( $dir ) {
		if ( '' === $dir || ! is_dir( $dir ) || false === strpos( $dir, '/' . self::BACKUPS . '/' ) ) {
			return;
		}
		foreach ( (array) glob( $dir . '/*' ) as $file ) {
			if ( is_file( $file ) ) {
				@unlink( $file ); // phpcs:ignore
			}
		}
		@rmdir( $dir ); // phpcs:ignore
	}

	/** Regresa de su copia los archivos de antes. true si volvieron todos. */
	private static function restore( $keep, $dir, array $files ) {
		$ok = true;
		foreach ( $files as $file ) {
			$file = basename( (string) $file );
			$ok   = ( is_file( $keep . $file ) && @copy( $keep . $file, $dir . '/' . $file ) ) && $ok; // phpcs:ignore
		}
		return $ok;
	}

	/** ¿Ese archivo está dentro de la carpeta de subidas del sitio? (Un dato dañado no saca la escritura de ahí.) */
	private static function inside_uploads( $path ) {
		$up   = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : array();
		$base = empty( $up['basedir'] ) ? '' : realpath( (string) $up['basedir'] );
		$real = '' !== (string) $path ? realpath( dirname( (string) $path ) ) : false;
		return is_string( $base ) && '' !== $base && is_string( $real ) && 0 === strpos( $real . '/', rtrim( $base, '/' ) . '/' ) && false === strpos( (string) $path, '..' );
	}

	/** Borra las copias de seguridad de cambios que ya no se pueden deshacer (vencidos o deshechos). */
	private static function sweep() {
		$root = self::backup_root();
		if ( '' === $root || ! is_dir( $root ) ) {
			return;
		}
		$keep = array();
		foreach ( self::entries() as $row ) {
			if ( empty( $row['undone'] ) && ! empty( $row['backup'] ) ) {
				$keep[ (string) $row['backup'] ] = true;
			}
		}
		foreach ( (array) glob( $root . '/*', GLOB_ONLYDIR ) as $dir ) {
			// Una copia recién hecha puede ser de otro reemplazo que aún no anota su cambio: no se toca.
			if ( ! isset( $keep[ basename( $dir ) ] ) && (int) @filemtime( $dir ) < time() - 3600 ) { // phpcs:ignore
				self::rmdir( $dir . '/' );
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar.                                                             */
	/* ------------------------------------------------------------------ */

	protected static function apply( array $plan ) {
		switch ( $plan['action'] ) {
			case 'update':
				$att    = $plan['media'];
				$id     = (int) $att->ID;
				$before = array();
				$data   = array( 'ID' => $id );
				foreach ( $plan['changes'] as $key => $pair ) {
					$before[ $key ]                                               = $pair[0];
					$data[ 'caption' === $key ? 'post_excerpt' : 'post_content' ] = $pair[1];
				}
				$change = self::add( array( 'action' => 'update', 'media' => $id, 'title' => self::title( $att ), 'before' => $before, 'after' => '' ) );
				$done   = wp_update_post( wp_slash( $data ), true );
				$now    = get_post( $id );
				if ( ( is_wp_error( $done ) || ! $done ) && md5( $now->post_excerpt . '|' . $now->post_content ) === $plan['before'] ) {
					self::drop( $change );
					return self::error( 'save_failed', 'No pude guardar el cambio. No cambié nada.', 500 );
				}
				self::update_entry( $change, array( 'after' => md5( $now->post_excerpt . '|' . $now->post_content ) ) );
				return array( 'ok' => true, 'change_id' => $change, 'media_id' => $id, 'leyenda' => (string) $now->post_excerpt, 'descripcion' => (string) $now->post_content, 'nota' => 'Se puede deshacer con action undo y este change_id.' );
			case 'delete':
				return self::apply_delete( $plan );
			case 'replace':
				return self::apply_replace( $plan );
		}
		return self::apply_edit( $plan );
	}

	private static function apply_delete( array $plan ) {
		$ids = array();
		foreach ( $plan['items'] as $item ) {
			$ids[] = (int) $item['media']->ID;
		}
		$change = self::add( array( 'action' => 'delete', 'media' => $ids, 'title' => self::clip( $plan['items'][0]['name'], 120 ), 'before' => null, 'after' => '', 'final' => ! $plan['trash'] ) );
		$gone   = array();
		$failed = array();
		// Los archivos que también usa otra ficha que se queda no se borran con ésta.
		$shared = array();
		foreach ( $plan['items'] as $item ) {
			foreach ( $item['twins'] as $twin ) {
				foreach ( self::files( $twin ) as $row ) {
					$shared[ $row[0] ] = true;
				}
			}
		}
		$spare = function ( $file ) use ( $shared ) {
			return is_string( $file ) && isset( $shared[ $file ] ) ? '' : $file;
		};
		if ( $shared ) {
			add_filter( 'wp_delete_file', $spare, 9999 );
		}
		foreach ( $plan['items'] as $item ) {
			$id   = (int) $item['media']->ID;
			$done = $plan['trash'] ? wp_trash_post( $id ) : wp_delete_attachment( $id, true );
			if ( $done ) {
				$gone[] = $id;
			} else {
				$failed[] = $item['name'];
			}
		}
		if ( $shared ) {
			remove_filter( 'wp_delete_file', $spare, 9999 );
		}
		self::forget();
		if ( ! $gone ) {
			self::drop( $change );
			return self::error( 'delete_failed', 'No pude borrar nada. No cambié nada.', 500 );
		}
		self::update_entry( $change, array( 'after' => 'gone', 'media' => $gone ) );
		$out = array( 'ok' => true, 'change_id' => $change, 'borrados' => count( $gone ), 'nota' => $plan['trash'] ? 'Quedaron en la papelera de medios: se puede deshacer con action undo y este change_id.' : 'Se borraron para siempre: no se puede deshacer.' );
		if ( $failed ) {
			$out['no_se_pudo'] = $failed;
		}
		return $out;
	}

	private static function apply_replace( array $plan ) {
		$att  = $plan['media'];
		$id   = (int) $att->ID;
		$main = self::path( $id );
		$dir  = dirname( $main );
		$old  = self::files( $id );
		// Lo que también es de una ficha con otro archivo principal no es sólo de ésta: no se toca.
		foreach ( array_diff( Digitalisimo_AI_Content_Uses::twins( $id ), $plan['twins'] ) as $other ) {
			$old = array_diff_key( $old, self::files( $other ) );
		}
		$old += array( basename( $main ) => array( $main, 0, 0, 'main' ) );
		$orig = self::source( $id );
		$orig = isset( $old[ basename( $orig ) ] ) ? $orig : $main;
		$from = self::source( (int) $plan['with']->ID );
		$root = self::backup_root();
		$name = function_exists( 'wp_generate_password' ) ? strtolower( wp_generate_password( 16, false ) ) : md5( uniqid( '', true ) );
		$keep = $root . '/' . $name . '/';
		if ( '' === $root || ! ( function_exists( 'wp_mkdir_p' ) ? wp_mkdir_p( $keep ) : @mkdir( $keep, 0755, true ) ) ) { // phpcs:ignore
			return self::error( 'backup_failed', 'No pude guardar la copia de los archivos de antes, así que no cambié nada.', 500 );
		}
		@file_put_contents( $root . '/index.html', '' ); // phpcs:ignore
		// Copia de TODO archivo que hoy existe y que se va a cambiar o que WordPress puede pisar al hacer los tamaños.
		$had = array_values( array_unique( array_merge( array_keys( array_filter( $old, function ( $row ) { return is_file( $row[0] ); } ) ), self::nearby( $orig ) ) ) );
		foreach ( $had as $file ) {
			if ( ! @copy( $dir . '/' . $file, $keep . $file ) || filesize( $keep . $file ) !== filesize( $dir . '/' . $file ) ) { // phpcs:ignore
				self::rmdir( $keep );
				return self::error( 'backup_failed', 'No pude guardar la copia de los archivos de antes, así que no cambié nada.', 500 );
			}
		}
		$before = self::facts( $id ) + array( 'files' => $had, 'orig' => basename( $orig ), 'twins' => array() );
		foreach ( $plan['twins'] as $twin ) {
			$before['twins'][ $twin ] = self::facts( $twin );
		}
		// La copia para deshacer queda anotada ANTES de tocar un solo archivo.
		$change = self::add( array( 'action' => 'replace', 'media' => $id, 'title' => self::title( $att ), 'backup' => $name, 'before' => $before, 'after' => self::HALF, 'made' => array() ) );
		self::sweep();
		// El archivo nuevo entra con el nombre del original de antes; WordPress vuelve a generar sus tamaños. Primero se
		// escribe con otro nombre: si no se puede, no se ha tocado nada.
		$temp = $orig . '.' . $name . '.tmp';
		if ( ! @copy( $from, $temp ) || md5_file( $temp ) !== $plan['source'] ) { // phpcs:ignore
			@unlink( $temp ); // phpcs:ignore
			self::drop( $change );
			self::rmdir( $keep );
			return self::error( 'save_failed', 'No pude escribir el archivo nuevo. No cambié nada.', 500 );
		}
		foreach ( $old as $row ) {
			if ( is_file( $row[0] ) ) {
				@unlink( $row[0] ); // phpcs:ignore
			}
		}
		if ( ! @rename( $temp, $orig ) ) { // phpcs:ignore
			@unlink( $temp ); // phpcs:ignore
			// Los de antes vuelven de su copia; la copia sólo se borra si volvieron todos (si no, queda para deshacer).
			if ( self::restore( $keep, $dir, $had ) ) {
				self::drop( $change );
				self::rmdir( $keep );
				return self::error( 'save_failed', 'No pude escribir el archivo nuevo. Dejé los de antes como estaban.', 500 );
			}
			return self::error( 'save_failed', 'No pude escribir el archivo nuevo y el cambio quedó a medias: pide deshacerlo para regresar los archivos de antes.', 500 );
		}
		if ( $orig !== $main && function_exists( 'update_attached_file' ) ) {
			update_attached_file( $id, $orig );
		}
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/image.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$meta = function_exists( 'wp_generate_attachment_metadata' ) ? wp_generate_attachment_metadata( $id, $orig ) : array();
		$meta = is_array( $meta ) ? $meta : array();
		// Un tamaño que cayó encima de un archivo de otra ficha: ese archivo vuelve y el tamaño no se usa.
		foreach ( array_diff( $had, array_keys( $old ) ) as $file ) {
			if ( is_file( $dir . '/' . $file ) && md5_file( $dir . '/' . $file ) === md5_file( $keep . $file ) ) {
				continue;
			}
			self::restore( $keep, $dir, array( $file ) );
			foreach ( (array) ( $meta['sizes'] ?? array() ) as $size => $row ) {
				if ( $file === ( $row['file'] ?? '' ) ) {
					unset( $meta['sizes'][ $size ] );
				}
			}
			if ( $file === basename( self::path( $id ) ) ) {
				$dim  = @getimagesize( $orig ); // phpcs:ignore
				$meta = array_merge( $meta, array( 'file' => ltrim( dirname( (string) $before['file'] ) . '/' . basename( $orig ), './' ), 'width' => (int) ( $dim[0] ?? 0 ), 'height' => (int) ( $dim[1] ?? 0 ) ) );
				unset( $meta['original_image'] );
				update_attached_file( $id, $orig );
			}
		}
		// Las direcciones de antes que WordPress ya no generó (otro tamaño, o sin «-scaled») se vuelven a crear con la
		// imagen nueva: quien la usa por esa dirección la sigue viendo.
		$now   = self::path( $id );
		$image = self::picture( $now, $meta, (int) $plan['with']->ID );
		$stale = 0;
		$sized = self::backups_of( $id );
		foreach ( $old as $file => $row ) {
			if ( ! is_file( $row[0] ) && ! self::redraw( $image, $row, $now ) && in_array( $file, $had, true ) && self::ext( $file ) !== self::ext( $now ) ) {
				// La portada de un documento que no se pudo hacer de nuevo: se queda la de antes, y se dice.
				$stale += self::restore( $keep, $dir, array( $file ) ) ? 1 : 0;
			}
			$dim = is_file( $row[0] ) ? @getimagesize( $row[0] ) : false; // phpcs:ignore
			foreach ( $sized as $size => $one ) {
				if ( $dim && $file === ( $one['file'] ?? '' ) ) {
					$sized[ $size ] = array_merge( $one, array( 'width' => $dim[0], 'height' => $dim[1] ), isset( $one['filesize'] ) ? array( 'filesize' => filesize( $row[0] ) ) : array() );
				}
			}
		}
		if ( empty( $meta['sizes'] ) && ! empty( $before['meta']['sizes'] ) && self::ext( $now ) === 'pdf' ) {
			foreach ( $before['meta']['sizes'] as $size => $row ) {
				if ( is_array( $row ) && ! empty( $row['file'] ) && is_file( $dir . '/' . basename( (string) $row['file'] ) ) ) {
					$meta['sizes'][ $size ] = $row;
				}
			}
		}
		if ( $meta && function_exists( 'wp_update_attachment_metadata' ) ) {
			wp_update_attachment_metadata( $id, $meta );
		}
		if ( $sized ) {
			update_post_meta( $id, '_wp_attachment_backup_sizes', wp_slash( $sized ) );
		}
		foreach ( $plan['twins'] as $twin ) {
			self::put_facts( $twin, array( 'file' => (string) get_post_meta( $id, '_wp_attached_file', true ), 'meta' => self::meta( $id ), 'backup_sizes' => self::backups_of( $twin ) ) );
		}
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $id );
		}
		self::forget();
		self::update_entry( $change, array( 'after' => self::state( $id ), 'made' => self::made( $id, $dir, $before ) ) );
		$lost = array_values( array_filter( array_keys( $old ), function ( $file ) use ( $dir, $had ) { return in_array( $file, $had, true ) && ! is_file( $dir . '/' . $file ); } ) );
		$out  = array( 'ok' => true, 'change_id' => $change, 'media_id' => $id, 'archivo' => basename( $now ), 'enlace' => function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $id ) : '', 'nota' => 'Se puede deshacer con action undo y este change_id. El archivo nuevo sigue también en la biblioteca. Si no se ve el cambio, el navegador puede tener guardada la de antes.' );
		if ( $lost ) {
			$out['aviso'] = 'No pude volver a crear ' . count( $lost ) . ' de los tamaños de antes: donde se usen por su dirección puede verse un hueco. Se puede deshacer.';
		} elseif ( $stale ) {
			$out['aviso'] = 'Este servidor no puede hacer la portada del documento nuevo: su imagen de portada sigue siendo la de antes.';
		}
		return $out;
	}

	private static function ext( $name ) {
		$ext = strtolower( (string) pathinfo( (string) $name, PATHINFO_EXTENSION ) );
		return 'jpeg' === $ext ? 'jpg' : $ext;
	}

	/** De qué imagen salen los tamaños: el archivo nuevo o, si es un documento, su portada (la recién hecha o la que ya tenía). */
	private static function picture( $now, array $meta, $with ) {
		if ( @getimagesize( $now ) ) { // phpcs:ignore
			return $now;
		}
		foreach ( array( array( dirname( $now ), $meta ), array( dirname( self::path( $with ) ), self::meta( $with ) ) ) as $try ) {
			$best = array( 0, '' );
			foreach ( (array) ( $try[1]['sizes'] ?? array() ) as $row ) {
				$path = is_array( $row ) && ! empty( $row['file'] ) ? $try[0] . '/' . basename( (string) $row['file'] ) : '';
				if ( '' !== $path && (int) ( $row['width'] ?? 0 ) > $best[0] && is_file( $path ) && @getimagesize( $path ) ) { // phpcs:ignore
					$best = array( (int) $row['width'], $path );
				}
			}
			if ( '' !== $best[1] ) {
				return $best[1];
			}
		}
		return '';
	}

	/**
	 * Vuelve a hacer uno de los archivos de antes con la imagen nueva. Nunca copia los bytes de un tipo con el nombre de
	 * otro (la portada de un PDF quedaba con el PDF adentro): entre tipos distintos se convierte, y si no se puede, no.
	 */
	private static function redraw( $image, array $row, $now ) {
		$path = $row[0];
		if ( '' !== $image && function_exists( 'wp_get_image_editor' ) ) {
			$editor = wp_get_image_editor( $image );
			$fits   = ! is_wp_error( $editor ) && $row[1] && $row[2] && ! is_wp_error( $editor->resize( $row[1], $row[2], true ) );
			if ( ! is_wp_error( $editor ) && ( $fits || self::ext( $image ) !== self::ext( $path ) ) ) {
				$mime  = array( 'jpg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif' )[ self::ext( $path ) ] ?? null;
				$saved = $mime ? $editor->save( $path, $mime ) : null;
				if ( $saved && ! is_wp_error( $saved ) && is_file( $path ) ) {
					return true;
				}
				// WordPress pudo guardarla con otra terminación si el servidor no maneja ese tipo: esa sobra.
				if ( is_array( $saved ) && ! empty( $saved['path'] ) && $saved['path'] !== $path && $saved['path'] !== $image && is_file( $saved['path'] ) ) {
					@unlink( $saved['path'] ); // phpcs:ignore
				}
			}
		}
		$from = '' !== $image && self::ext( $image ) === self::ext( $path ) ? $image : $now;
		return self::ext( $from ) === self::ext( $path ) && @copy( $from, $path ); // phpcs:ignore
	}

	/** Los archivos que dejó el cambio y que antes no estaban: lo único que deshacer borra. @return string[] */
	private static function made( $id, $dir, array $before ) {
		$now = array_merge( array_keys( self::files( $id ) ), self::nearby( $dir . '/' . $before['orig'] ) );
		foreach ( Digitalisimo_AI_Content_Uses::twins( $id ) as $twin ) {
			$now = isset( $before['twins'][ $twin ] ) ? $now : array_diff( $now, array_keys( self::files( $twin ) ) );
		}
		return array_values( array_filter( array_unique( array_diff( $now, $before['files'] ) ), function ( $file ) use ( $dir ) { return is_file( $dir . '/' . $file ); } ) );
	}

	private static function apply_edit( array $plan ) {
		$att = $plan['media'];
		$id  = (int) $att->ID;
		if ( ! function_exists( 'wp_save_image' ) && defined( 'ABSPATH' ) ) {
			foreach ( array( 'image.php', 'image-edit.php' ) as $file ) {
				if ( is_readable( ABSPATH . 'wp-admin/includes/' . $file ) ) {
					require_once ABSPATH . 'wp-admin/includes/' . $file;
				}
			}
		}
		if ( ! function_exists( 'wp_save_image' ) ) {
			return self::error( 'no_editor', 'Este sitio no tiene el editor de imágenes de WordPress. No cambié nada.', 500 );
		}
		$old         = array_filter( self::files( $id ), function ( $row ) { return is_file( $row[0] ); } );
		$before_file = (string) get_post_meta( $id, '_wp_attached_file', true );
		$change      = self::add( array( 'action' => 'edit_image', 'media' => $id, 'title' => self::title( $att ), 'before' => self::facts( $id ) + array( 'files' => array_keys( $old ) ), 'after' => '', 'made' => array() ) );
		$op     = $plan['op'];
		if ( isset( $op['c'] ) ) {
			// El editor de WordPress recibe el recorte en la escala de su vista previa, o en píxeles reales con `r` 1.
			$op['c']['r'] = 1;
		}
		// wp_save_image() es la función de la pantalla «Editar imagen»: lee lo pedido de la petición.
		$saved = array();
		foreach ( array( 'history' => wp_slash( (string) wp_json_encode( array( $op ) ) ), 'target' => 'all', 'do' => 'save', 'context' => '', 'postid' => $id ) as $key => $value ) {
			$saved[ $key ]    = array_key_exists( $key, $_REQUEST ) ? $_REQUEST[ $key ] : null; // phpcs:ignore
			$_REQUEST[ $key ] = $value; // phpcs:ignore
		}
		try {
			$result = wp_save_image( $id );
		} catch ( \Throwable $e ) {
			$result = (object) array( 'error' => 'x' );
		}
		foreach ( $saved as $key => $value ) {
			if ( null === $value ) {
				unset( $_REQUEST[ $key ] ); // phpcs:ignore
			} else {
				$_REQUEST[ $key ] = $value; // phpcs:ignore
			}
		}
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $id );
		}
		self::forget();
		if ( self::state( $id ) === $plan['before'] ) {
			self::drop( $change );
			return self::error( 'save_failed', 'WordPress no pudo guardar la imagen cambiada (puede que al servidor le falte el programa de imágenes). No cambié nada.', 500 );
		}
		$dir  = dirname( self::path( $id ) );
		$gone = array_values( array_filter( array_keys( $old ), function ( $file ) use ( $dir ) { return ! is_file( $dir . '/' . $file ); } ) );
		$gone = (bool) $gone || ! empty( $plan['over'] ) || (string) get_post_meta( $id, '_wp_attached_file', true ) === (string) $before_file;
		self::update_entry( $change, array( 'after' => self::state( $id ), 'made' => array_values( array_diff( array_keys( self::files( $id ) ), array_keys( $old ) ) ), 'final' => $gone ) );
		$meta = self::meta( $id );
		return array( 'ok' => true, 'change_id' => $change, 'media_id' => $id, 'archivo' => basename( self::path( $id ) ), 'medidas' => (int) ( $meta['width'] ?? 0 ) . ' × ' . (int) ( $meta['height'] ?? 0 ), 'enlace' => function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $id ) : '', 'nota' => $gone ? 'Este sitio escribe encima de la imagen al editarla: no se puede deshacer.' : 'Se puede deshacer con action undo y este change_id. La imagen tiene ahora otra dirección: donde ya estaba puesta con la de antes se sigue viendo la de antes.' );
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer.                                                            */
	/* ------------------------------------------------------------------ */

	protected static function took_effect( array $entry ) {
		return '' !== (string) ( $entry['after'] ?? '' );
	}

	protected static function undo_check( array $entry ) {
		$action = (string) ( $entry['action'] ?? '' );
		if ( ! empty( $entry['final'] ) ) {
			return self::error( 'final', 'delete' === $action ? 'Eso se borró para siempre: no se puede deshacer.' : 'Este sitio no conservó los archivos de antes: no se puede deshacer.', 412 );
		}
		if ( 'delete' === $action ) {
			$list = array();
			foreach ( (array) $entry['media'] as $id ) {
				$att = get_post( (int) $id );
				if ( self::is_media( $att ) && 'trash' === (string) $att->post_status && current_user_can( 'delete_post', (int) $id ) ) {
					$list[] = $att;
				}
			}
			return $list ? array( 'list' => $list, 'media' => $list[0] ) : self::error( 'gone', 'Esos archivos ya no están en la papelera.', 412 );
		}
		$att = get_post( (int) ( $entry['media'] ?? 0 ) );
		if ( ! self::is_media( $att ) ) {
			return self::error( 'gone', 'Ese archivo ya no existe en tu biblioteca.', 412 );
		}
		if ( ! current_user_can( 'edit_post', (int) $att->ID ) ) {
			return self::forbidden( 'Tu usuario no puede deshacer ese cambio.' );
		}
		$since = self::error( 'changed_since', 'Después de ese cambio alguien volvió a cambiar ' . self::named( $att, false ) . ': no lo deshago para no borrar ese cambio.', 412 );
		if ( 'update' === $action ) {
			return md5( $att->post_excerpt . '|' . $att->post_content ) === (string) $entry['after'] ? array( 'media' => $att ) : $since;
		}
		$half = self::HALF === (string) $entry['after'];
		if ( $half ? self::moved_on( $entry, (int) $att->ID ) : self::state( (int) $att->ID ) !== (string) $entry['after'] ) {
			return $since;
		}
		$dir = dirname( self::path( (int) $att->ID ) );
		if ( 'replace' === $action ) {
			$keep = self::backup_root() . '/' . (string) ( $entry['backup'] ?? '' ) . '/';
			foreach ( (array) $entry['before']['files'] as $file ) {
				if ( ! is_file( $keep . basename( (string) $file ) ) ) {
					return self::error( 'no_backup', 'Ya no tengo la copia de los archivos de antes: no se puede deshacer.', 412 );
				}
			}
			return array( 'media' => $att, 'keep' => $keep, 'dir' => $dir );
		}
		foreach ( (array) $entry['before']['files'] as $file ) {
			if ( ! is_file( $dir . '/' . basename( (string) $file ) ) ) {
				return self::error( 'no_backup', 'Los archivos de antes ya no están en el servidor: no se puede deshacer.', 412 );
			}
		}
		return array( 'media' => $att, 'dir' => $dir );
	}

	protected static function apply_undo( array $plan ) {
		$entry  = $plan['entry'];
		$action = (string) $entry['action'];
		if ( 'delete' === $action ) {
			$back = 0;
			foreach ( $plan['list'] as $att ) {
				$back += wp_untrash_post( (int) $att->ID ) ? 1 : 0;
			}
			self::forget();
			return array( 'ok' => true, 'regresaron' => $back, 'nota' => 'Volvieron de la papelera de medios.' );
		}
		$att = $plan['media'];
		$id  = (int) $att->ID;
		if ( 'update' === $action ) {
			$data = array( 'ID' => $id );
			foreach ( (array) $entry['before'] as $key => $value ) {
				$data[ 'caption' === $key ? 'post_excerpt' : 'post_content' ] = (string) $value;
			}
			$done = wp_update_post( wp_slash( $data ), true );
			return is_wp_error( $done ) || ! $done ? self::error( 'save_failed', 'No pude regresar el cambio.', 500 ) : array( 'ok' => true, 'media_id' => $id, 'nota' => 'Quedó como estaba.' );
		}
		$before = (array) $entry['before'];
		$dir    = (string) $plan['dir'];
		$back   = array_map( 'basename', array_map( 'strval', (array) $before['files'] ) );
		$staged = array();
		$made   = (array) ( $entry['made'] ?? array() );
		if ( 'replace' === $action ) {
			$made = self::HALF === (string) $entry['after'] ? self::made( $id, $dir, $before ) : $made;
			// Los archivos de antes se traen primero con otro nombre: si alguno no se puede, no se ha tocado nada y la
			// copia sigue ahí.
			foreach ( $back as $file ) {
				$temp = $dir . '/' . $file . '.' . basename( rtrim( (string) $plan['keep'], '/' ) ) . '.tmp';
				if ( ! @copy( $plan['keep'] . $file, $temp ) || filesize( $temp ) !== filesize( $plan['keep'] . $file ) ) { // phpcs:ignore
					@unlink( $temp ); // phpcs:ignore
					foreach ( $staged as $done ) {
						@unlink( $done ); // phpcs:ignore
					}
					return self::error( 'restore_failed', 'No pude traer de vuelta los archivos de antes (puede faltar espacio en el servidor). No cambié nada: la copia sigue guardada.', 500 );
				}
				$staged[ $file ] = $temp;
			}
			self::update_entry( (string) $entry['id'], array( 'after' => self::HALF, 'made' => $made, 'half' => time() ) );
		}
		// Se borra sólo lo que dejó el cambio y antes no estaba.
		foreach ( array_diff( array_map( 'basename', array_map( 'strval', $made ) ), $back ) as $file ) {
			if ( is_file( $dir . '/' . $file ) ) {
				@unlink( $dir . '/' . $file ); // phpcs:ignore
			}
		}
		foreach ( $staged as $temp_of => $temp ) {
			if ( ! @rename( $temp, $dir . '/' . $temp_of ) ) { // phpcs:ignore
				@unlink( $temp ); // phpcs:ignore
			}
		}
		$whole = self::put_facts( $id, array( 'file' => (string) $before['file'], 'meta' => (array) $before['meta'], 'backup_sizes' => (array) ( $before['backup_sizes'] ?? array() ) ) );
		foreach ( (array) ( $before['twins'] ?? array() ) as $twin => $facts ) {
			$whole = ( ! get_post( (int) $twin ) || self::put_facts( (int) $twin, (array) $facts ) ) && $whole;
		}
		self::forget();
		// Deshacer a medias no es deshacer: si algo no volvió, se dice, la copia se queda y se puede intentar otra vez.
		$missing = 0;
		foreach ( $back as $file ) {
			$missing += is_file( $dir . '/' . $file ) && ( 'replace' !== $action || md5_file( $dir . '/' . $file ) === md5_file( $plan['keep'] . $file ) ) ? 0 : 1;
		}
		if ( $missing || ! $whole ) {
			self::update_entry( (string) $entry['id'], array( 'after' => 'replace' === $action ? self::HALF : self::state( $id ), 'half' => time() ) );
			return self::error( 'undo_partial', 'No pude regresar todo' . ( $missing ? ' (' . self::count_words( $missing, 'archivo no volvió', 'archivos no volvieron' ) . ' a su lugar)' : '' ) . '. La copia de antes sigue guardada: puedes pedir otra vez que lo deshaga.', 500 );
		}
		if ( 'replace' === $action ) {
			self::rmdir( (string) $plan['keep'] );
		}
		return array( 'ok' => true, 'media_id' => $id, 'archivo' => basename( self::path( $id ) ), 'nota' => 'Quedó con el archivo de antes.' );
	}

	/**
	 * Un cambio que se cortó a medias se regresa desde su copia, salvo que alguien haya cambiado el archivo después: otro
	 * cambio anotado, otro nombre de archivo o archivos escritos bastante más tarde.
	 */
	private static function moved_on( array $entry, $id ) {
		$when  = max( (int) $entry['time'], (int) ( $entry['half'] ?? 0 ) );
		$later = false;
		foreach ( self::entries() as $row ) {
			if ( (string) $row['id'] === (string) $entry['id'] ) {
				$later = true;
			} elseif ( $later && empty( $row['undone'] ) && in_array( (string) ( $row['action'] ?? '' ), array( 'replace', 'edit_image' ), true ) && (int) ( $row['media'] ?? 0 ) === (int) $id ) {
				return true;
			}
		}
		$main = basename( self::path( $id ) );
		$orig = (string) ( $entry['before']['orig'] ?? '' );
		if ( ! in_array( $main, (array) $entry['before']['files'], true ) && 0 !== strpos( $main, (string) pathinfo( $orig, PATHINFO_FILENAME ) ) ) {
			return true;
		}
		foreach ( self::files( $id ) as $row ) {
			if ( is_file( $row[0] ) && (int) @filemtime( $row[0] ) > $when + self::HOLD + 60 ) { // phpcs:ignore
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta, en llano.                                                */
	/* ------------------------------------------------------------------ */

	private static function where( array $uses, $then ) {
		return $uses ? ' Hoy ' . Digitalisimo_AI_Content_Uses::said( $uses ) . ': ' . $then : ' No encontré dónde se use; puede usarse en lugares que no puedo ver.';
	}

	private static function twin_words( array $twins ) {
		return $twins ? ' ' . ( 1 === count( $twins ) ? 'Otra ficha de tu biblioteca usa' : 'Otras fichas de tu biblioteca usan' ) . ' el mismo archivo' : '';
	}

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) || isset( $plan['nothing'] ) ) {
			return null;
		}
		switch ( $plan['action'] ) {
			case 'update':
				$parts = array();
				foreach ( $plan['changes'] as $key => $pair ) {
					$what    = 'caption' === $key ? 'su leyenda' : 'su descripción';
					$parts[] = '' === $pair[1] ? 'se queda sin ' . substr( $what, 3 ) . ' (hoy: «' . self::summary( $pair[0], 100 ) . '»)' : $what . ' dirá «' . self::summary( $pair[1], 140 ) . '»' . ( '' !== $pair[0] ? ' (hoy: «' . self::summary( $pair[0], 100 ) . '»)' : '' );
				}
				return self::with_parts( array( 'text' => 'Voy a cambiar ' . self::named( $plan['media'], false ) . ': ' . self::join( $parts ) . '.', 'undo' => true ), implode( "\n", array_column( $plan['changes'], 0 ) ), implode( "\n", array_column( $plan['changes'], 1 ) ) );
			case 'delete':
				$items = $plan['items'];
				$verb  = $plan['trash'] ? 'mandar a la papelera de medios ' : 'borrar para siempre ';
				if ( 1 === count( $items ) ) {
					$text = 'Voy a ' . $verb . $items[0]['name'] . ', con todos sus tamaños.' . ( $items[0]['uses'] ? self::where( $items[0]['uses'], 'ahí quedará un hueco.' ) . ' La búsqueda no puede asegurar que nadie más lo use.' : ' No encontré dónde se use, pero la búsqueda no puede asegurar que nadie lo use.' );
				} else {
					$text = 'Voy a ' . $verb . self::count_words( count( $items ), 'archivo', 'archivos' ) . ' de tu biblioteca: ' . self::join( array_map( function ( $item ) { return $item['name']; }, $items ) ) . '.';
					$used = array_values( array_filter( $items, function ( $item ) { return (bool) $item['uses']; } ) );
					foreach ( $used as $item ) {
						$text .= ' ' . self::ucfirst( $item['name'] ) . ' ' . Digitalisimo_AI_Content_Uses::said( $item['uses'], 4 ) . ': ahí quedará un hueco.';
					}
					$none  = count( $items ) - count( $used );
					$text .= ! $used ? ' No encontré dónde se usen, pero la búsqueda no puede asegurar que nadie los use.' : ( $none ? ' De ' . ( 1 === $none ? 'otro' : 'los otros ' . self::count_words( $none ) ) . ' no encontré uso.' : '' ) . ' La búsqueda no puede asegurar que nadie más los use.';
				}
				$text .= array_filter( array_column( $items, 'partial' ) ) ? self::PARTIAL : '';
				$twins = array_merge( ...array_column( $items, 'twins' ) );
				$text .= $twins && ! $plan['trash'] ? self::twin_words( $twins ) . ': ' . ( 1 === count( $twins ) ? 'esa se queda' : 'esas se quedan' ) . ', con su archivo.' : '';
				if ( $plan['trash'] ) {
					return array( 'text' => $text, 'undo' => true, 'ack' => (bool) array_filter( $items, function ( $item ) { return (bool) $item['uses']; } ), 'ack_label' => 'Sí, quiero quitarlos de donde se usan.' );
				}
				return array( 'text' => $text . ' No se puede deshacer.', 'undo' => false, 'final' => 'No se puede deshacer.', 'ack' => true, 'ack_label' => 1 === count( $items ) ? 'Sí, quiero borrar este archivo para siempre.' : 'Sí, quiero borrar estos archivos para siempre.' );
			case 'replace':
				return array( 'text' => 'Voy a reemplazar el archivo de ' . self::named( $plan['media'] ) . ' por el de ' . self::named( $plan['with'] ) . '. Conserva su lugar en la biblioteca y su dirección.' . self::where( $plan['uses'], 'ahí se verá la nueva.' ) . ( $plan['twins'] ? self::twin_words( $plan['twins'] ) . ': también cambiará ahí.' : '' ) . ' Guardo una copia de la de antes; ' . self::named( $plan['with'], false ) . ' se queda también en tu biblioteca.', 'undo' => true );
		}
		if ( ! empty( $plan['over'] ) ) {
			return array( 'text' => 'Voy a ' . $plan['words'] . ' ' . self::named( $plan['media'], false ) . '. Este sitio escribe encima de la imagen al editarla: donde se usa se verá la nueva. No se puede deshacer.', 'undo' => false, 'final' => 'No se puede deshacer.', 'ack' => true, 'ack_label' => 'Sí, quiero cambiar esta imagen sin poder regresarla.' );
		}
		return array( 'text' => 'Voy a ' . $plan['words'] . ' ' . self::named( $plan['media'], false ) . '. WordPress guarda la imagen cambiada con otra dirección y conserva la original.' . ( $plan['uses'] ? ' Donde ya está puesta (' . Digitalisimo_AI_Content_Uses::said( $plan['uses'], 4 ) . ') puede seguir viéndose la de antes hasta que se vuelva a elegir.' : '' ), 'undo' => true );
	}

	protected static function undo_card( array $plan ) {
		$entry = $plan['entry'];
		switch ( (string) $entry['action'] ) {
			case 'delete':
				return array( 'text' => 'Voy a sacar de la papelera de medios ' . self::count_words( count( $plan['list'] ), 'archivo', 'archivos' ) . ' (' . self::join( array_map( function ( $att ) { return '«' . self::clip( self::title( $att ) ) . '»'; }, array_slice( $plan['list'], 0, 6 ) ) ) . ').', 'undo' => false );
			case 'replace':
				return array( 'text' => 'Voy a regresar ' . self::named( $plan['media'], false ) . ' a su archivo de antes, con sus tamaños. Donde se usa se volverá a ver la de antes.', 'undo' => false );
			case 'edit_image':
				return array( 'text' => 'Voy a dejar ' . self::named( $plan['media'], false ) . ' como estaba antes de girarla o recortarla.', 'undo' => false );
		}
		return array( 'text' => 'Voy a dejar la leyenda y la descripción de ' . self::named( $plan['media'], false ) . ' como estaban antes de mi cambio.', 'undo' => false );
	}
}
