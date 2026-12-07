<?php
defined( 'ABSPATH' ) || exit;

/**
 * Los archivos de las imágenes de la biblioteca, para `digitalisimo-ia/post-manage` (Digitalisimo_AI_Post_Manage):
 *
 * - `image_resize`: una COPIA nueva de ancho × alto exactos, recortada al centro (`crop`, como el recorte de las
 *   imágenes de IA, Digitalisimo_AI_Images) o encajada sin recortar (`fit`). Nunca toca la original. La copia pasa por
 *   el WebP del sitio (el conversor de DIGITALÍSIMO Tools, como las subidas del Asistente) si está.
 * - `image_rename`: el nombre del archivo y de sus tamaños (`new_name`, o el de su título). Si nada del sitio usa la
 *   imagen por su dirección (contenido, diseño del constructor, ajustes), se renombra en su lugar y se actualizan sus
 *   datos (quien la usa por su número, como la imagen principal, sigue igual); si se usa, no es seguro cambiarla: se
 *   hace una copia con el nombre nuevo y la original queda igual.
 *   Si otro adjunto comparte el archivo (traducciones), también copia. Nunca se pisa un archivo que ya existe.
 * - Deshacer: una copia se borra si nadie la usa todavía (ni por su dirección ni por su número); un nombre cambiado
 *   vuelve al de antes si nadie lo cambió ni usa ya el nuevo (lo revisa Digitalisimo_AI_Post_Manage::undo_plan()).
 *
 * Todo se resuelve en el plan, antes de escribir; los errores se arman con el prefijo de post-manage.
 */
final class Digitalisimo_AI_Image_Files {
	const MIN = 16;
	const MAX = 5000;
	/** Cuántos usos por su dirección se buscan (para decirlos; con uno basta para no renombrar en su lugar). */
	const USES = 10;
	/** Cuántos nombres parecidos (nombre, nombre-1…) se prueban antes de pedir otro. */
	const TRIES = 50;
	/** Lo ya buscado en esta petición (la tarjeta, el permiso y el cambio planean lo mismo varias veces). */
	private static $memo = array();
	/** Lo que no es del sitio: versiones, adjuntos y lo interno (las conversaciones del Asistente guardan las direcciones). */
	const NOT_USES = array( 'revision', 'attachment', 'digitalisimo_ai_chat', 'customize_changeset', 'oembed_cache', 'user_request' );

	/* ------------------------------------------------------------------ */
	/* Planes.                                                              */
	/* ------------------------------------------------------------------ */

	/** @return array|WP_Error */
	public static function plan_resize( $image, array $input ) {
		$file = self::source( $image );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$size = self::size( $image, $file );
		$w    = (int) ( $input['width'] ?? 0 );
		$h    = (int) ( $input['height'] ?? 0 );
		if ( $w <= 0 || $h <= 0 ) {
			return self::error( 'missing_size', 'Falta el ancho y el alto que quiere la persona, en píxeles (por ejemplo 1200 × 675).' );
		}
		if ( $w < self::MIN || $h < self::MIN || $w > self::MAX || $h > self::MAX ) {
			return self::error( 'bad_size', 'Esa medida no se puede: el ancho y el alto van de ' . self::MIN . ' a ' . self::MAX . ' píxeles.' );
		}
		$fit = 'fit' === strtolower( (string) ( $input['fit'] ?? 'crop' ) ) ? 'fit' : 'crop';
		if ( 'fit' === $fit ) {
			$scale = min( $w / $size[0], $h / $size[1] );
			$w     = max( 1, (int) round( $size[0] * $scale ) );
			$h     = max( 1, (int) round( $size[1] * $scale ) );
		}
		if ( $w === $size[0] && $h === $size[1] ) {
			return array( 'nothing' => 'La imagen ya mide ' . $w . ' × ' . $h . ' píxeles: no hace falta otra copia.' );
		}
		return array( 'file' => $file, 'src' => $size, 'width' => $w, 'height' => $h, 'fit' => $fit );
	}

	/** @return array|WP_Error */
	public static function plan_rename( $image, array $input ) {
		$main = (string) get_attached_file( (int) $image->ID );
		if ( '' === $main || ! is_file( $main ) ) {
			return self::error( 'file_missing', 'No encontré el archivo de esa imagen en tu sitio.', 404 );
		}
		$ext    = strtolower( (string) pathinfo( $main, PATHINFO_EXTENSION ) );
		$stem   = (string) pathinfo( $main, PATHINFO_FILENAME );
		$scaled = (bool) preg_match( '/-scaled$/', $stem );
		$base   = $scaled ? substr( $stem, 0, -7 ) : $stem;
		$wanted = is_scalar( $input['new_name'] ?? null ) && '' !== trim( (string) $input['new_name'] ) ? (string) $input['new_name'] : (string) $image->post_title;
		$wanted = (string) preg_replace( '/\.(jpe?g|png|gif|webp|avif|svg)$/i', '', trim( $wanted ) );
		$new    = sanitize_title( function_exists( 'remove_accents' ) ? remove_accents( $wanted ) : $wanted );
		$new    = trim( (string) preg_replace( '/[^a-z0-9-]+/', '-', strtolower( $new ) ), '-' );
		if ( '' === $new ) {
			return self::error( 'missing_name', 'Falta el nombre nuevo del archivo (o un título de la imagen con letras o números).' );
		}
		$new = substr( $new, 0, 90 );
		if ( $new === $base ) {
			return array( 'nothing' => 'El archivo de esa imagen ya se llama ' . $base . '.' . $ext . '.' );
		}
		$dir  = dirname( $main );
		$meta = wp_get_attachment_metadata( (int) $image->ID );
		$meta = is_array( $meta ) ? $meta : array();
		// El nombre nuevo, sin pisar ningún archivo que ya exista (ni de los tamaños).
		$moves = null;
		for ( $n = 1, $try = $new; $n <= self::TRIES; $n++, $try = $new . '-' . $n ) {
			$list = self::moves( $main, $meta, $base, $try );
			if ( ! self::taken( $dir, $list ) ) {
				$moves    = $list;
				$stem_new = $try;
				break;
			}
		}
		if ( null === $moves ) {
			// Nunca se pisa un archivo: si todos los nombres parecidos ya existen, no se cambia nada.
			return self::error( 'name_taken', 'Ya hay muchos archivos que se llaman ' . $new . ' en tu sitio. Dime otro nombre para esa imagen.', 409 );
		}
		$uses = self::uses( $image );
		// Otra imagen de la biblioteca con el mismo archivo (p. ej. la traducción de un plugin de idiomas): se haría pedazos.
		$twins = self::twins( $image );
		if ( $twins ) {
			$uses[] = $twins > 1 ? 'otras ' . $twins . ' imágenes de tu biblioteca que comparten ese archivo (por ejemplo, sus traducciones)' : 'otra imagen de tu biblioteca que comparte ese archivo (por ejemplo, su traducción)';
		}
		return array( 'base' => $base, 'ext' => $ext, 'new' => $stem_new, 'dir' => $dir, 'main' => $main, 'meta' => $meta, 'moves' => $moves, 'uses' => $uses, 'copy' => (bool) $uses );
	}

	/** Archivos a renombrar: [nombre de ahora, nombre nuevo] (el principal, sus tamaños y su original sin escalar). */
	private static function moves( $main, array $meta, $base, $new ) {
		$swap  = function ( $name ) use ( $base, $new ) {
			return 0 === strpos( $name, $base ) ? $new . substr( $name, strlen( $base ) ) : '';
		};
		$names = array( wp_basename( $main ) );
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $one ) {
			if ( ! empty( $one['file'] ) ) {
				$names[] = wp_basename( (string) $one['file'] );
			}
		}
		if ( ! empty( $meta['original_image'] ) ) {
			$names[] = wp_basename( (string) $meta['original_image'] );
		}
		$out = array();
		foreach ( array_unique( $names ) as $name ) {
			$to = $swap( $name );
			if ( '' !== $to && $to !== $name ) {
				$out[] = array( $name, $to );
			}
		}
		return $out;
	}

	/** ¿Ya existe alguno de los archivos de destino? */
	private static function taken( $dir, array $moves ) {
		foreach ( $moves as $pair ) {
			if ( file_exists( $dir . '/' . $pair[1] ) ) {
				return true;
			}
		}
		return false;
	}

	/** Cuántos adjuntos más usan el mismo archivo. */
	private static function twins( $image ) {
		global $wpdb;
		$rel = (string) get_post_meta( (int) $image->ID, '_wp_attached_file', true );
		if ( '' === $rel || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_col' ) ) {
			return 0;
		}
		$key = 'twins|' . (int) $image->ID . '|' . $rel;
		if ( ! isset( self::$memo[ $key ] ) ) {
			self::$memo[ $key ] = count( (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s AND post_id <> %d LIMIT %d", $rel, (int) $image->ID, self::USES ) ) );
		}
		return self::$memo[ $key ];
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar.                                                             */
	/* ------------------------------------------------------------------ */

	/** La copia de otra medida: el adjunto nuevo (`id`) o el error. */
	public static function resize( $image, array $plan ) {
		$editor = wp_get_image_editor( $plan['file'] );
		if ( is_wp_error( $editor ) ) {
			return self::error( 'editor', 'El servidor no puede editar esa imagen. No se hizo nada.', 500 );
		}
		list( $sw, $sh ) = $plan['src'];
		$w = (int) $plan['width'];
		$h = (int) $plan['height'];
		if ( 'crop' === $plan['fit'] ) {
			// Recorte centrado con la proporción pedida (como Digitalisimo_AI_Images::optimize_to_webp()).
			$ratio = $w / $h;
			if ( $sw / $sh > $ratio ) {
				$ch = $sh;
				$cw = (int) round( $sh * $ratio );
				$x  = (int) floor( ( $sw - $cw ) / 2 );
				$y  = 0;
			} else {
				$cw = $sw;
				$ch = (int) round( $sw / $ratio );
				$x  = 0;
				$y  = (int) floor( ( $sh - $ch ) / 2 );
			}
		} else {
			list( $x, $y, $cw, $ch ) = array( 0, 0, $sw, $sh );
		}
		$done = $editor->crop( $x, $y, $cw, $ch, $w, $h );
		if ( is_wp_error( $done ) ) {
			return self::error( 'editor', 'No pude cambiar la medida de esa imagen. No se hizo nada.', 500 );
		}
		$ext  = strtolower( (string) pathinfo( $plan['file'], PATHINFO_EXTENSION ) );
		$stem = (string) preg_replace( '/-scaled$/', '', (string) pathinfo( $plan['file'], PATHINFO_FILENAME ) );
		$dir  = dirname( $plan['file'] );
		$name = wp_unique_filename( $dir, $stem . '-' . $w . 'x' . $h . '-copia.' . $ext );
		$save = $editor->save( $dir . '/' . $name );
		if ( is_wp_error( $save ) || empty( $save['path'] ) ) {
			return self::error( 'save', 'No pude guardar la copia. No se hizo nada.', 500 );
		}
		return self::attach( $image, (string) $save['path'], (string) ( $save['mime-type'] ?? get_post_mime_type( (int) $image->ID ) ), self::title( $image ) . ' (' . $w . ' × ' . $h . ')' );
	}

	/** Renombra en su lugar. true o el error (lo hecho se regresa si algo falla a la mitad). */
	public static function rename( $image, array $plan ) {
		if ( self::taken( $plan['dir'], $plan['moves'] ) ) {
			return self::error( 'name_taken', 'Mientras tanto apareció otro archivo con ese nombre. No cambié nada; vuelve a pedirlo.', 409 );
		}
		$done = array();
		foreach ( $plan['moves'] as $pair ) {
			if ( file_exists( $plan['dir'] . '/' . $pair[1] ) || ! @rename( $plan['dir'] . '/' . $pair[0], $plan['dir'] . '/' . $pair[1] ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				foreach ( array_reverse( $done ) as $back ) {
					@rename( $plan['dir'] . '/' . $back[1], $plan['dir'] . '/' . $back[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
				}
				return self::error( 'rename', 'El servidor no dejó cambiar el nombre del archivo. No cambié nada.', 500 );
			}
			$done[] = $pair;
		}
		self::rewrite( (int) $image->ID, $plan['moves'], $plan['meta'] );
		self::forget();
		return true;
	}

	/** La copia con el nombre nuevo (cuando la imagen se usa por su dirección): el adjunto nuevo o el error. */
	public static function copy_named( $image, array $plan ) {
		$source = self::source( $image );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$ext  = strtolower( (string) pathinfo( $source, PATHINFO_EXTENSION ) );
		$name = wp_unique_filename( $plan['dir'], $plan['new'] . '.' . $ext );
		$path = $plan['dir'] . '/' . $name;
		if ( ! @copy( $source, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return self::error( 'copy', 'No pude crear la copia con el nombre nuevo. No se hizo nada.', 500 );
		}
		return self::attach( $image, $path, (string) get_post_mime_type( (int) $image->ID ), self::title( $image ) );
	}

	/** Deshace un nombre: los archivos y los datos como estaban. true o el error. */
	public static function rename_back( $id, array $moves, $dir ) {
		foreach ( $moves as $pair ) {
			if ( file_exists( $dir . '/' . $pair[0] ) ) {
				return self::error( 'name_taken', 'Ya hay otro archivo con el nombre de antes: no lo deshago para no pisarlo.', 409 );
			}
		}
		$done = array();
		foreach ( $moves as $pair ) {
			if ( file_exists( $dir . '/' . $pair[0] ) || ! @rename( $dir . '/' . $pair[1], $dir . '/' . $pair[0] ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				foreach ( array_reverse( $done ) as $back ) {
					@rename( $dir . '/' . $back[0], $dir . '/' . $back[1] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
				}
				return self::error( 'rename', 'El servidor no dejó regresar el nombre del archivo. Sigue con el nombre nuevo.', 500 );
			}
			$done[] = $pair;
		}
		$back = array_map(
			function ( $pair ) {
				return array( $pair[1], $pair[0] );
			},
			$moves
		);
		$meta = wp_get_attachment_metadata( (int) $id );
		self::rewrite( (int) $id, $back, is_array( $meta ) ? $meta : array() );
		self::forget();
		return true;
	}

	/** La dirección del archivo y sus datos con los nombres nuevos. */
	private static function rewrite( $id, array $moves, array $meta ) {
		$map  = array();
		foreach ( $moves as $pair ) {
			$map[ $pair[0] ] = $pair[1];
		}
		$rel  = (string) get_post_meta( $id, '_wp_attached_file', true );
		$file = wp_basename( $rel );
		if ( isset( $map[ $file ] ) ) {
			$rel = ( false !== strpos( $rel, '/' ) ? dirname( $rel ) . '/' : '' ) . $map[ $file ];
			update_post_meta( $id, '_wp_attached_file', wp_slash( $rel ) );
		}
		if ( isset( $meta['file'] ) ) {
			$name         = wp_basename( (string) $meta['file'] );
			$meta['file'] = isset( $map[ $name ] ) ? ( false !== strpos( (string) $meta['file'], '/' ) ? dirname( (string) $meta['file'] ) . '/' : '' ) . $map[ $name ] : $meta['file'];
		}
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $key => $one ) {
			if ( isset( $one['file'], $map[ $one['file'] ] ) ) {
				$meta['sizes'][ $key ]['file'] = $map[ $one['file'] ];
			}
		}
		if ( ! empty( $meta['original_image'] ) && isset( $map[ $meta['original_image'] ] ) ) {
			$meta['original_image'] = $map[ $meta['original_image'] ];
		}
		if ( $meta ) {
			wp_update_attachment_metadata( $id, $meta );
		}
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $id );
		}
	}

	/**
	 * Un adjunto nuevo para un archivo ya guardado junto a la imagen: sus tamaños, su texto alternativo y el WebP del
	 * sitio (como las subidas del Asistente: el JPG o PNG intermedio se borra, nadie lo enlaza).
	 */
	private static function attach( $image, $path, $mime, $title ) {
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) && defined( 'ABSPATH' ) && is_file( ABSPATH . 'wp-admin/includes/image.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$id = wp_insert_attachment( array( 'post_mime_type' => $mime, 'post_title' => $title, 'post_content' => '', 'post_status' => 'inherit', 'post_author' => (int) get_current_user_id() ), $path, 0, true );
		if ( is_wp_error( $id ) || ! $id ) {
			wp_delete_file( $path );
			return self::error( 'attach', 'No pude agregar la copia a tu biblioteca. No se hizo nada.', 500 );
		}
		$id = (int) $id;
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $path ) );
		$alt = (string) get_post_meta( (int) $image->ID, '_wp_attachment_image_alt', true );
		if ( '' !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
		}
		if ( class_exists( 'Digitalisimo_AI_Assistant_Uploads' ) ) {
			$before = Digitalisimo_AI_Assistant_Uploads::files_of( $id );
			$done   = Digitalisimo_AI_Assistant_Uploads::optimize( $id );
			if ( '' === $done['reason'] && 'image/webp' === get_post_mime_type( $id ) ) {
				Digitalisimo_AI_Assistant_Uploads::drop_replaced( $before, Digitalisimo_AI_Assistant_Uploads::files_of( $id ) );
			}
		}
		self::forget();
		return $id;
	}

	/** Borra una copia hecha por estas acciones si nadie la usa todavía. true o el error. */
	public static function drop_copy( $copy ) {
		$uses = self::uses( $copy, true );
		if ( $uses ) {
			return self::error( 'copy_in_use', 'La copia ya se usa en ' . self::join( $uses ) . ': la conservo en tu biblioteca para no dejar ahí un hueco.', 409 );
		}
		self::forget();
		return wp_delete_attachment( (int) $copy->ID, true ) ? true : self::error( 'delete', 'No pude borrar la copia. Sigue en tu biblioteca.', 500 );
	}

	/* ------------------------------------------------------------------ */
	/* Dónde se usa una imagen.                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Dónde se usa la imagen por su dirección (el nombre de su archivo, sin la extensión, para contar también sus
	 * tamaños; también con «\/» como lo guarda el constructor y codificado como en una dirección): contenido y extracto
	 * de entradas y páginas, sus datos (el diseño del constructor), ajustes del sitio, comentarios y categorías. Con
	 * `$by_id`, también quien la usa por su número: imagen principal, galería de un producto, imagen de una categoría,
	 * logo, cabecera o ícono del sitio y las imágenes del constructor. Devuelve frases («la página «Inicio»», «el logo de
	 * tu sitio»); vacío si nadie. Una vez por petición (memo).
	 *
	 * @return string[]
	 */
	public static function uses( $image, $by_id = false ) {
		global $wpdb;
		$id  = (int) $image->ID;
		$rel = (string) get_post_meta( $id, '_wp_attached_file', true );
		if ( '' === $rel || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_col' ) ) {
			return array();
		}
		$key = $id . '|' . $rel . '|' . ( $by_id ? 1 : 0 );
		if ( isset( self::$memo[ $key ] ) ) {
			return self::$memo[ $key ];
		}
		$stem  = (string) preg_replace( '/(-scaled)?\.[a-z0-9]+$/i', '', $rel );
		$forms = array_values( array_unique( array( $stem, str_replace( '/', '\\/', $stem ), implode( '/', array_map( 'rawurlencode', explode( '/', $stem ) ) ) ) ) );
		$likes = array();
		foreach ( $forms as $form ) {
			$likes[] = '%' . $wpdb->esc_like( $form ) . '%';
		}
		$any   = function ( $column ) use ( $likes ) {
			return '(' . implode( ' OR ', array_fill( 0, count( $likes ), $column . ' LIKE %s' ) ) . ')';
		};
		$found = array();
		$posts = (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ( " . $any( 'post_content' ) . ' OR ' . $any( 'post_excerpt' ) . " ) AND post_type NOT IN ('revision','attachment','digitalisimo_ai_chat','customize_changeset','oembed_cache','user_request') LIMIT %d", array_merge( $likes, $likes, array( self::USES ) ) ) );
		$posts = array_merge( $posts, (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE " . $any( 'meta_value' ) . " AND post_id <> %d AND meta_key NOT IN ('_wp_attached_file','_wp_attachment_metadata') LIMIT %d", array_merge( $likes, array( $id, self::USES ) ) ) ) );
		// Sin los registros del Asistente (guardan la dirección de lo que cambió) ni lo temporal.
		if ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE " . $any( 'option_value' ) . " AND option_name NOT LIKE 'digitalisimo\\_ai\\_%%' AND option_name NOT LIKE '%%transient\\_%%' LIMIT 1", $likes ) ) ) {
			$found['site'] = 'un ajuste de tu sitio (la cabecera, el pie o un bloque lateral)';
		}
		if ( isset( $wpdb->comments ) && (array) $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE " . $any( 'comment_content' ) . ' LIMIT 1', $likes ) ) ) {
			$found['comment'] = 'un comentario';
		}
		if ( isset( $wpdb->termmeta, $wpdb->term_taxonomy ) && ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->termmeta} WHERE " . $any( 'meta_value' ) . ' LIMIT 1', $likes ) ) || (array) $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE " . $any( 'description' ) . ' LIMIT 1', $likes ) ) ) ) {
			$found['term'] = 'una categoría o etiqueta';
		}
		if ( $by_id ) {
			$n     = (string) $id;
			$posts = array_merge( $posts, (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('_thumbnail_id','_product_image_gallery') AND ( meta_value = %s OR CONCAT(',', REPLACE(meta_value, ' ', ''), ',') LIKE %s ) LIMIT %d", $n, '%,' . $n . ',%', self::USES ) ) );
			// Las imágenes del constructor guardan su número: «"id":123» o «"id":"123"».
			$posts = array_merge( $posts, (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data' AND ( meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s ) LIMIT %d", '%"id":' . $n . ',%', '%"id":' . $n . '}%', '%"id":"' . $n . '"%', self::USES ) ) );
			if ( isset( $wpdb->termmeta ) && (array) $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->termmeta} WHERE meta_key = 'thumbnail_id' AND meta_value = %s LIMIT 1", $n ) ) ) {
				$found['term'] = 'la imagen de una categoría';
			}
			if ( (int) get_option( 'site_icon' ) === $id ) {
				$found['icon'] = 'el ícono de tu sitio';
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- consulta fija, sin datos de nadie.
			foreach ( (array) $wpdb->get_col( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE 'theme\\_mods\\_%'" ) as $mods ) {
				$mods = function_exists( 'maybe_unserialize' ) ? maybe_unserialize( $mods ) : @unserialize( (string) $mods ); // phpcs:ignore
				if ( ! is_array( $mods ) ) {
					continue;
				}
				if ( (int) ( $mods['custom_logo'] ?? 0 ) === $id ) {
					$found['logo'] = 'el logo de tu sitio';
				}
				$header = $mods['header_image_data'] ?? null;
				if ( (int) ( is_object( $header ) ? ( $header->attachment_id ?? 0 ) : ( is_array( $header ) ? ( $header['attachment_id'] ?? 0 ) : 0 ) ) === $id ) {
					$found['header'] = 'la imagen de la cabecera';
				}
			}
		}
		foreach ( $posts as $one ) {
			$post = get_post( (int) $one );
			if ( $post && ! in_array( (string) $post->post_type, self::NOT_USES, true ) ) {
				$found[ 'p' . (int) $post->ID ] = self::phrase( $post );
			}
		}
		self::$memo[ $key ] = array_values( $found );
		return self::$memo[ $key ];
	}

	/** Olvida lo buscado (tras cambiar un archivo, o en una petición nueva). */
	public static function forget() {
		self::$memo = array();
	}

	/* ------------------------------------------------------------------ */
	/* Palabras y archivos.                                                 */
	/* ------------------------------------------------------------------ */

	/** El archivo de la imagen (el original sin escalar, si WordPress lo guardó). */
	private static function source( $image ) {
		// El original sin escalar sólo si no hubo que girarlo (orientación EXIF): girado, el bueno es el del adjunto.
		$meta = wp_get_attachment_metadata( (int) $image->ID );
		$turn = is_array( $meta ) && (int) ( $meta['image_meta']['orientation'] ?? 1 ) > 1;
		$file = ! $turn && function_exists( 'wp_get_original_image_path' ) ? (string) wp_get_original_image_path( (int) $image->ID ) : '';
		$file = '' !== $file && is_file( $file ) ? $file : (string) get_attached_file( (int) $image->ID );
		if ( '' === $file || ! is_file( $file ) ) {
			return self::error( 'file_missing', 'No encontré el archivo de esa imagen en tu sitio.', 404 );
		}
		return $file;
	}

	/** Ancho y alto del archivo. */
	private static function size( $image, $file ) {
		$info = @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( is_array( $info ) && $info[0] > 0 && $info[1] > 0 ) {
			return array( (int) $info[0], (int) $info[1] );
		}
		$meta = wp_get_attachment_metadata( (int) $image->ID );
		return array( max( 1, (int) ( $meta['width'] ?? 1 ) ), max( 1, (int) ( $meta['height'] ?? 1 ) ) );
	}

	public static function title( $image ) {
		$title = trim( wp_strip_all_tags( (string) ( $image->post_title ?? '' ) ) );
		return '' !== $title ? $title : wp_basename( (string) get_post_meta( (int) $image->ID, '_wp_attached_file', true ) );
	}

	private static function phrase( $post ) {
		$types = array( 'post' => 'la entrada', 'page' => 'la página', 'product' => 'el producto' );
		$title = Digitalisimo_AI_Assistant_Tools::clip( trim( wp_strip_all_tags( (string) $post->post_title ) ), 60 );
		return ( $types[ $post->post_type ] ?? 'un contenido' ) . ( '' !== $title ? ' «' . $title . '»' : '' );
	}

	public static function join( array $parts ) {
		$parts = array_values( array_unique( array_filter( array_map( 'strval', $parts ), 'strlen' ) ) );
		if ( count( $parts ) < 2 ) {
			return (string) ( $parts[0] ?? '' );
		}
		$last = array_pop( $parts );
		return implode( ', ', $parts ) . ' y ' . $last;
	}

	private static function error( $code, $message, $status = 400 ) {
		return new WP_Error( Digitalisimo_AI_Post_Manage::ERR . $code, $message, array( 'status' => (int) $status ) );
	}
}
