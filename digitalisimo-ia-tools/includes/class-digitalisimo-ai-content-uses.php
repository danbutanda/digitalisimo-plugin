<?php
defined( 'ABSPATH' ) || exit;

/**
 * Dónde se usa un archivo de la biblioteca (para `content-media`, `post-manage` y la tarjeta que lo borra). Decir «no se
 * usa» de algo que sí se usa cuesta la foto, así que se busca de las dos formas en que un sitio la guarda:
 *
 * - Por su dirección, con TODOS sus archivos: el principal, el original sin escalar o girar, los tamaños y los de antes
 *   de editarlo en WordPress (`_wp_attachment_backup_sizes`): una página puede seguir usando cualquiera de ellos. En
 *   las formas en que se guarda: tal cual, con «\/» (constructor), codificada y con «\u…» (JSON).
 * - Por su número: `wp-image-N`, los datos de los bloques (`id`, `mediaId`, `ids`), los códigos cortos
 *   (`[gallery ids="…"]`), el constructor (`"id"` junto a su `url` y el `image-attachment-id` de la versión 4), los
 *   campos (imagen destacada, galería de un producto, ACF y parecidos, sueltos o serializados), los widgets, el tema
 *   (logo, cabecera, fondo) y los ajustes.
 *
 * La base da candidatos (LIKE) y PHP confirma cada uno: un «12» suelto no es la foto 12. Lo que la persona no puede
 * leer se cuenta sin decir su título. Una vez por petición (memo).
 */
final class Digitalisimo_AI_Content_Uses {
	const BATCH = 25;
	const ROWS  = 500;
	/** Lo que no es del sitio: versiones, adjuntos y lo interno. */
	const NOT_USES = array( 'revision', 'attachment', 'digitalisimo_ai_chat', 'customize_changeset', 'oembed_cache', 'user_request' );
	/** Un dato con uno de estos nombres guarda una imagen o un archivo… */
	const HINT = '/(imag|img|media|photo|foto|pic|logo|icon|attach|adjunt|thumb|galer|galler|poster|video|audio|file|archivo|fichero|background|fondo|(^|[_-])bg|portada|banner|slide|cover|pdf|document|avatar)/i';
	/** …salvo que sea una medida o una cantidad. */
	const QUANTITY = '/(width|height|size|count|column|speed|opacity|position|duration|delay|space|gap|radius|overlay|ratio|zoom|quality|margin|padding|number|numero|limit|per_page|order|version|time|date|fecha|precio|price|cost|stock|qty|cantidad|sku|sale|venta|rating|view|total|year|weight|peso|tel|phone|edad|author|autor|user|parent|index)/i';
	/** Bloques cuyo `id` o `ref` es de otra cosa. */
	const OTHER_BLOCKS = '/^(core\/)?(block|navigation|navigation-link|navigation-submenu|page-list|query|latest-posts|template-part|legacy-widget|widget-group)$/';
	const OTHER_CODES  = '/^(contact-form|wpforms|gravityform|formidable|ninja_form|mc4wp|elementor-template|rev_slider|products?|product_page|add_to_cart)/i';

	/** @var array<string,array> */
	private static $memo = array();
	private static $number = 0;
	private static $files = '';

	public static function forget() {
		self::$memo = array();
	}

	/**
	 * Los archivos de un adjunto: nombre => [ancho, alto, tipo]. El principal va primero.
	 *
	 * @return array<string,array{0:int,1:int,2:string}>
	 */
	public static function files( $id, $backups = true ) {
		$main = wp_basename( (string) get_post_meta( (int) $id, '_wp_attached_file', true ) );
		$meta = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( (int) $id, true ) : get_post_meta( (int) $id, '_wp_attachment_metadata', true );
		$meta = is_array( $meta ) ? $meta : array();
		$out  = '' !== $main ? array( $main => array( (int) ( $meta['width'] ?? 0 ), (int) ( $meta['height'] ?? 0 ), 'main' ) ) : array();
		$add  = function ( $row, $kind ) use ( &$out ) {
			if ( ! is_array( $row ) ) {
				return;
			}
			if ( ! empty( $row['file'] ) && is_string( $row['file'] ) ) {
				$out += array( wp_basename( $row['file'] ) => array( (int) ( $row['width'] ?? 0 ), (int) ( $row['height'] ?? 0 ), $kind ) );
			}
			// La misma imagen en otro formato (WebP o AVIF junto al JPG).
			foreach ( is_array( $row['sources'] ?? null ) ? $row['sources'] : array() as $source ) {
				if ( is_array( $source ) && ! empty( $source['file'] ) && is_string( $source['file'] ) ) {
					$out += array( wp_basename( $source['file'] ) => array( (int) ( $row['width'] ?? 0 ), (int) ( $row['height'] ?? 0 ), $kind ) );
				}
			}
		};
		if ( ! empty( $meta['original_image'] ) && is_string( $meta['original_image'] ) ) {
			$out += array( wp_basename( $meta['original_image'] ) => array( 0, 0, 'original' ) );
		}
		$add( array( 'width' => $meta['width'] ?? 0, 'height' => $meta['height'] ?? 0, 'sources' => $meta['sources'] ?? null ), 'main' );
		foreach ( is_array( $meta['sizes'] ?? null ) ? $meta['sizes'] : array() as $row ) {
			$add( $row, 'size' );
		}
		if ( $backups ) {
			$kept = get_post_meta( (int) $id, '_wp_attachment_backup_sizes', true );
			foreach ( is_array( $kept ) ? $kept : array() as $row ) {
				$add( $row, 'backup' );
			}
		}
		return $out;
	}

	/** Las raíces de esos nombres: «2026/03/foto» sirve para foto.jpg, foto-scaled.jpg, foto-300x200.jpg y foto-e123….jpg. */
	private static function roots( $id ) {
		$rel   = (string) get_post_meta( (int) $id, '_wp_attached_file', true );
		$dir   = false !== strpos( $rel, '/' ) ? dirname( $rel ) . '/' : '/';
		$roots = array();
		foreach ( self::files( $id ) as $name => $row ) {
			$stem = (string) preg_replace( '/\.[a-z0-9]{2,5}$/i', '', $name );
			if ( in_array( $row[2], array( 'size', 'backup' ), true ) ) {
				$stem = (string) preg_replace( '/-\d+x\d+$/', '', $stem );
			}
			do {
				$was  = $stem;
				$less = (string) preg_replace( '/-(scaled|rotated|e\d{10,})$/', '', $stem );
				$stem = '' !== $less ? $less : $stem;
			} while ( $was !== $stem );
			$roots[ $dir . $stem ] = true;
		}
		return array_map( 'strval', array_keys( $roots ) );
	}

	/** Las otras fichas de la biblioteca que comparten algún archivo con ésta (traducciones, copias de un complemento). @return int[] */
	public static function twins( $id ) {
		global $wpdb;
		$id  = (int) $id;
		$rel = (string) get_post_meta( $id, '_wp_attached_file', true );
		if ( '' === $rel || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_col' ) ) {
			return array();
		}
		$key = 'twins|' . $id . '|' . md5( serialize( self::files( $id ) ) );
		if ( isset( self::$memo[ $key ] ) ) {
			return self::$memo[ $key ];
		}
		$out  = array();
		$mine = self::files( $id );
		foreach ( self::roots( $id ) as $root ) {
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s AND post_id <> %d LIMIT %d", $wpdb->esc_like( ltrim( $root, '/' ) ) . '%', $id, self::ROWS ) ) as $other ) {
				if ( dirname( (string) get_post_meta( (int) $other, '_wp_attached_file', true ) ) === dirname( $rel ) && array_intersect_key( self::files( (int) $other ), $mine ) ) {
					$out[ (int) $other ] = (int) $other;
				}
			}
		}
		self::$memo[ $key ] = array_values( $out );
		return self::$memo[ $key ];
	}

	/**
	 * Las frases de dónde se usa («la página «Inicio»», «el logo de tu sitio»); lo que esta persona no puede leer, sólo
	 * contado. Vacío si no se encontró.
	 *
	 * @param bool $by_id También por su número (no sólo por su dirección).
	 * @return string[]
	 */
	public static function of( $att, $by_id = true ) {
		$found = self::search( $att, $by_id );
		$out   = array_values( $found['uses'] );
		if ( $found['hidden'] ) {
			$out[] = 1 === $found['hidden'] ? 'un contenido que tu usuario no puede ver' : $found['hidden'] . ' contenidos que tu usuario no puede ver';
		}
		return $out;
	}

	/** ¿La búsqueda se quedó sin revisar todo (un sitio con muchísimo contenido)? */
	public static function partial( $att, $by_id = true ) {
		return self::search( $att, $by_id )['partial'];
	}

	/** @return array{uses:array<string,string>,hidden:int,partial:bool} */
	private static function search( $att, $by_id ) {
		global $wpdb;
		$id    = (int) $att->ID;
		$empty = array( 'uses' => array(), 'hidden' => 0, 'partial' => false );
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return $empty;
		}
		$roots = self::roots( $id );
		$key   = 'uses|' . $id . '|' . ( $by_id ? 1 : 0 ) . '|' . (int) get_current_user_id() . '|' . md5( implode( '|', $roots ) );
		if ( isset( self::$memo[ $key ] ) ) {
			return self::$memo[ $key ];
		}
		$paths = array();
		$forms = array();
		foreach ( $roots as $root ) {
			$json = trim( (string) wp_json_encode( $root ), '"' );
			foreach ( array( $root, str_replace( '/', '\\/', $root ), implode( '/', array_map( 'rawurlencode', explode( '/', $root ) ) ), $json, addslashes( $json ), htmlspecialchars( $root, ENT_QUOTES, 'UTF-8' ) ) as $form ) {
				$paths[ $form ] = '%' . $wpdb->esc_like( $form ) . '%';
				$forms[ $form ] = ( '/' === $root[0] ? '' : '(?<![\w-])' ) . preg_quote( $form, '#' );
			}
		}
		self::$number = $by_id ? $id : 0;
		self::$files  = $forms ? '#(?:' . implode( '|', $forms ) . ')(?:-(?:scaled|rotated|e\d{10,}|\d+x\d+|pdf))*\.[a-z0-9]{2,5}\b#iu' : '';
		$n            = (string) $id;
		$text         = array( 'wp-image-' . $n, 'attachment_' . $n, '"' . $n . '"', "'" . $n . "'", ':' . $n . ',', ':' . $n . '}', ':' . $n . ';', '[' . $n . ',', '[' . $n . ']', ',' . $n . ',', ',' . $n . ']', ',' . $n . '"', ", $n,", ", $n\"", '"' . $n . ',', "'" . $n . ',', ',' . $n . "'", '=' . $n );
		$likes        = array_values( $paths );
		if ( $by_id ) {
			foreach ( $text as $one ) {
				$likes[] = '%' . $wpdb->esc_like( $one ) . '%';
			}
		}
		$out   = $empty;
		$posts = array();
		$maybe = array();
		// El contenido y el extracto.
		$out['partial'] = self::each(
			"SELECT ID AS row_id, post_content, post_excerpt FROM {$wpdb->posts} WHERE ( " . self::any( 'post_content', $likes ) . ' OR ' . self::any( 'post_excerpt', $likes ) . " ) AND post_type NOT IN ('" . implode( "','", self::NOT_USES ) . "') AND ID > %d ORDER BY ID ASC LIMIT %d",
			array_merge( $likes, $likes ),
			function ( $row ) use ( &$posts ) {
				if ( self::in_text( $row->post_content ) || self::in_text( $row->post_excerpt ) ) {
					$posts[ (int) $row->row_id ] = true;
				}
			}
		) || $out['partial'];
		// Los datos de cada contenido: el diseño del constructor, la imagen destacada, los campos.
		$loose          = $by_id ? ' OR meta_value = %s OR meta_value LIKE %s OR meta_value LIKE %s' : '';
		$loose_args     = $by_id ? array( $n, $n . ',%', '%,' . $n ) : array();
		$out['partial'] = self::each(
			"SELECT meta_id AS row_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE ( " . self::any( 'meta_value', $likes ) . $loose . " ) AND post_id <> %d AND meta_key NOT IN ('_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes','_edit_last','_edit_lock','_elementor_element_cache','_elementor_css','_elementor_page_assets','_oembed_time') AND meta_id > %d ORDER BY meta_id ASC LIMIT %d",
			array_merge( $likes, $loose_args, array( $id ) ),
			function ( $row ) use ( &$posts, &$maybe ) {
				$post = (int) $row->post_id;
				if ( isset( $posts[ $post ] ) ) {
					return;
				}
				$hit = self::in_field( (string) $row->meta_key, (string) $row->meta_value, function ( $key ) use ( $post ) { return get_post_meta( $post, $key, true ); } );
				if ( 2 === $hit ) {
					$posts[ $post ] = true;
				} elseif ( 1 === $hit ) {
					$maybe[ $post ] = true;
				}
			}
		) || $out['partial'];
		foreach ( $posts + $maybe as $post_id => $yes ) {
			$post = get_post( (int) $post_id );
			if ( ! $post || in_array( (string) $post->post_type, self::NOT_USES, true ) ) {
				continue;
			}
			if ( ! current_user_can( 'read_post', (int) $post->ID ) ) {
				$out['hidden']++;
				continue;
			}
			$out['uses'][ 'p' . (int) $post->ID ] = ( isset( $posts[ $post_id ] ) ? '' : 'quizá ' ) . self::phrase( $post );
		}
		$out['uses'] += self::site( $likes, $n, $by_id, $out['partial'] );
		self::$memo[ $key ] = $out;
		return $out;
	}

	/** Lo que no es un contenido: ajustes, tema, widgets, comentarios, categorías y perfiles. */
	private static function site( array $likes, $n, $by_id, &$partial ) {
		global $wpdb;
		$found = array();
		$names = $by_id ? " OR option_value = %s OR option_name LIKE 'widget\\_%%' OR option_name LIKE 'theme\\_mods\\_%%'" : '';
		// Sin los registros del Asistente (guardan la dirección de lo que cambió) ni lo temporal.
		$partial = self::each(
			"SELECT option_id AS row_id, option_name, option_value FROM {$wpdb->options} WHERE ( " . self::any( 'option_value', $likes ) . $names . " ) AND option_name NOT LIKE 'digitalisimo\\_ai\\_%%' AND option_name NOT LIKE '%%transient\\_%%' AND option_name NOT IN ('cron','rewrite_rules') AND option_id > %d ORDER BY option_id ASC LIMIT %d",
			array_merge( $likes, $by_id ? array( $n ) : array() ),
			function ( $row ) use ( &$found ) {
				$name = (string) $row->option_name;
				$raw  = (string) $row->option_value;
				if ( 0 === strpos( $name, 'theme_mods_' ) ) {
					$mods   = self::plain( $raw );
					$mods   = is_array( $mods ) ? $mods : array();
					$header = $mods['header_image_data'] ?? null;
					$logo   = self::$number && (int) ( $mods['custom_logo'] ?? 0 ) === self::$number;
					$head   = self::$number && is_array( $header ) && (int) ( $header['attachment_id'] ?? 0 ) === self::$number;
					if ( $logo ) {
						$found['logo'] = 'el logo de tu sitio';
					}
					if ( $head ) {
						$found['header'] = 'la imagen de la cabecera';
					}
					unset( $mods['custom_logo'], $mods['header_image_data'] );
					if ( $head ) {
						unset( $mods['header_image'] );
					}
					if ( self::walk( $mods, '', array() ) ) {
						$found['site'] = 'un ajuste de tu sitio (la cabecera, el pie o un bloque lateral)';
					}
					return;
				}
				if ( 'site_icon' === $name && self::$number && (int) $raw === self::$number ) {
					$found['icon'] = 'el ícono de tu sitio';
					return;
				}
				if ( 'site_logo' === $name && self::$number && (int) $raw === self::$number ) {
					$found['logo'] = 'el logo de tu sitio';
					return;
				}
				if ( 0 === strpos( $name, 'widget_' ) ? self::in_path( $raw ) || self::walk( self::plain( $raw ), '', array() ) : 2 === self::in_field( $name, $raw, function ( $key ) { return get_option( $key ); } ) ) {
					$found['site'] = 'un ajuste de tu sitio (la cabecera, el pie o un bloque lateral)';
				}
			}
		) || $partial;
		if ( isset( $wpdb->comments ) ) {
			$partial = self::each( "SELECT comment_ID AS row_id, comment_content FROM {$wpdb->comments} WHERE " . self::any( 'comment_content', $likes ) . ' AND comment_ID > %d ORDER BY comment_ID ASC LIMIT %d', $likes, function ( $row ) use ( &$found ) { if ( self::in_text( $row->comment_content ) ) { $found['comment'] = 'un comentario'; } } ) || $partial;
		}
		if ( isset( $wpdb->termmeta, $wpdb->term_taxonomy ) ) {
			$partial = self::each(
				"SELECT meta_id AS row_id, term_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE ( " . self::any( 'meta_value', $likes ) . ( $by_id ? ' OR meta_value = %s' : '' ) . ' ) AND meta_id > %d ORDER BY meta_id ASC LIMIT %d',
				array_merge( $likes, $by_id ? array( $n ) : array() ),
				function ( $row ) use ( &$found ) {
					if ( 2 === self::in_field( (string) $row->meta_key, (string) $row->meta_value, function ( $key ) use ( $row ) { return get_term_meta( (int) $row->term_id, $key, true ); } ) ) {
						$found['term'] = self::in_path( $row->meta_value ) ? 'una categoría o etiqueta' : 'la imagen de una categoría';
					}
				}
			) || $partial;
			$partial = self::each( "SELECT term_taxonomy_id AS row_id, description FROM {$wpdb->term_taxonomy} WHERE " . self::any( 'description', $likes ) . ' AND term_taxonomy_id > %d ORDER BY term_taxonomy_id ASC LIMIT %d', $likes, function ( $row ) use ( &$found ) { if ( self::in_text( $row->description ) ) { $found += array( 'term' => 'una categoría o etiqueta' ); } } ) || $partial;
		}
		if ( isset( $wpdb->usermeta ) ) {
			$partial = self::each(
				"SELECT umeta_id AS row_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE ( " . self::any( 'meta_value', $likes ) . ( $by_id ? ' OR meta_value = %s' : '' ) . ' ) AND umeta_id > %d ORDER BY umeta_id ASC LIMIT %d',
				array_merge( $likes, $by_id ? array( $n ) : array() ),
				function ( $row ) use ( &$found ) {
					if ( self::in_path( $row->meta_value ) || ( self::$number && (string) self::$number === trim( (string) $row->meta_value ) && preg_match( self::HINT, (string) $row->meta_key ) && ! preg_match( self::QUANTITY, (string) $row->meta_key ) ) ) {
						$found['user'] = 'el perfil de una persona';
					}
				}
			) || $partial;
		}
		return $found;
	}

	private static function any( $column, array $likes ) {
		return '(' . implode( ' OR ', array_fill( 0, max( 1, count( $likes ) ), $column . ' LIKE %s' ) ) . ')';
	}

	/** Recorre por tandas las filas de una consulta (que termina en «> %d … LIMIT %d»). true si quedó sin revisar todo. */
	private static function each( $sql, array $args, callable $use ) {
		global $wpdb;
		if ( ! $args ) {
			return false;
		}
		for ( $last = 0, $seen = 0; $seen < self::ROWS; ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- las tablas son de $wpdb y todo dato va en prepare().
			$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $args, array( $last, self::BATCH ) ) ) );
			foreach ( $rows as $row ) {
				$last = max( $last, (int) $row->row_id );
				$use( $row );
			}
			$seen += count( $rows );
			if ( count( $rows ) < self::BATCH ) {
				return false;
			}
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* ¿De verdad está ahí?                                                 */
	/* ------------------------------------------------------------------ */

	private static function in_path( $text ) {
		return '' !== self::$files && 1 === @preg_match( self::$files, (string) $text ); // phpcs:ignore
	}

	private static function plain( $raw ) {
		if ( ! is_string( $raw ) || ! preg_match( '/^[aOsibd]:/', $raw ) ) {
			return $raw;
		}
		$value = @unserialize( $raw, array( 'allowed_classes' => array( 'stdClass' ) ) ); // phpcs:ignore
		return false === $value ? $raw : json_decode( (string) wp_json_encode( $value ), true );
	}

	/** Un texto con marcas: por su dirección, su clase, los datos de sus bloques o sus códigos cortos. */
	private static function in_text( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return false;
		}
		if ( self::in_path( $text ) ) {
			return true;
		}
		$n = self::$number;
		if ( ! $n || false === strpos( $text, (string) $n ) ) {
			return false;
		}
		if ( preg_match( '/\b(?:wp-image-|attachment_)' . $n . '(?!\d)|\bdata-(?:id|image|media|attachment)(?:-id)?=["\']?' . $n . '(?!\d)/', $text ) ) {
			return true;
		}
		if ( preg_match_all( '/<!--\s+wp:([a-z][a-z0-9_\/-]*)\s+(\{.*?\})\s+\/?-->/s', $text, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $one ) {
				$attrs = json_decode( $one[2], true );
				if ( ! is_array( $attrs ) ) {
					continue;
				}
				if ( preg_match( self::OTHER_BLOCKS, $one[1] ) ) {
					unset( $attrs['id'], $attrs['ref'] );
				} elseif ( (int) ( is_scalar( $attrs['id'] ?? null ) ? $attrs['id'] : 0 ) === $n ) {
					return true;
				}
				if ( self::walk( $attrs, '', array() ) ) {
					return true;
				}
			}
		}
		if ( preg_match_all( '/\[([a-z][\w-]*)\s+([^\[\]]*)\]/i', $text, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $one ) {
				preg_match_all( '/([\w-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'\]]+))/', $one[2], $pairs, PREG_SET_ORDER );
				foreach ( $pairs as $pair ) {
					$key = strtolower( $pair[1] );
					if ( self::listed( (string) end( $pair ) ) && ( in_array( $key, array( 'ids', 'include', 'exclude' ), true ) || ( 'id' === $key && ! preg_match( self::OTHER_CODES, $one[1] ) ) || self::hinted( $key ) ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/** ¿El número está en esa lista («12», «3, 12, 40»)? */
	private static function listed( $value ) {
		return self::$number && is_scalar( $value ) && ! is_bool( $value ) && preg_match( '/^\s*\d+(\s*[,|]\s*\d+)*\s*$/', (string) $value ) && in_array( self::$number, array_map( 'intval', preg_split( '/[,|]/', (string) $value ) ), true );
	}

	private static function hinted( $key ) {
		return 1 === preg_match( self::HINT, (string) $key ) && ! preg_match( self::QUANTITY, (string) $key );
	}

	/**
	 * Un dato con nombre (de un contenido, una categoría o un ajuste): 2, lo usa; 1, quizá (un campo suelto con su
	 * número y un nombre que no dice qué guarda); 0, no.
	 */
	private static function in_field( $key, $raw, callable $other ) {
		if ( self::in_path( $raw ) ) {
			return 2;
		}
		if ( ! self::$number ) {
			return 0;
		}
		if ( in_array( $key, array( '_thumbnail_id', '_product_image_gallery', 'thumbnail_id' ), true ) ) {
			return self::listed( $raw ) ? 2 : 0;
		}
		// Los campos de ACF y parecidos guardan junto a cada uno a cuál definición corresponde («_foto» = «field_…»).
		$field = '' !== $key && '_' !== $key[0] ? $other( '_' . $key ) : '';
		$field = is_string( $field ) && 0 === strpos( $field, 'field_' ) && ! preg_match( self::QUANTITY, $key );
		if ( self::listed( $raw ) ) {
			if ( $field || self::hinted( $key ) ) {
				return 2;
			}
			return (string) self::$number === trim( $raw ) && '' !== $key && '_' !== $key[0] && ! preg_match( self::QUANTITY, $key ) ? 1 : 0;
		}
		$value = self::plain( $raw );
		if ( is_string( $value ) ) {
			$first = substr( ltrim( $value ), 0, 1 );
			$json  = '{' === $first || '[' === $first ? json_decode( $value, true ) : null;
			return is_array( $json ) ? ( self::walk( $json, $key, array() ) ? 2 : 0 ) : ( self::in_text( $value ) ? 2 : 0 );
		}
		if ( $field && is_array( $value ) && self::has( $value ) ) {
			return 2;
		}
		return self::walk( $value, $key, array() ) ? 2 : 0;
	}

	private static function has( array $list ) {
		foreach ( $list as $item ) {
			if ( is_array( $item ) ? self::has( $item ) : self::listed( $item ) ) {
				return true;
			}
		}
		return false;
	}

	/** Recorre un dato con otros adentro: ¿alguno es este archivo? `$key`, el nombre con el que se le conoce. */
	private static function walk( $value, $key, array $around, $depth = 0 ) {
		if ( $depth > 60 ) {
			return false;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $item ) {
				$name = is_int( $k ) || ctype_digit( (string) $k ) ? $key : (string) $k;
				// «id» de una pieza del constructor no es el de una imagen; en `image: {id, url}`, sí.
				if ( is_array( $item ) ) {
					if ( self::walk( $item, 'value' === $name || 'src' === $name ? $key : $name, $item, $depth + 1 ) ) {
						return true;
					}
				} elseif ( self::leaf( $item, $name, $key, $value ) ) {
					return true;
				}
			}
			return false;
		}
		return self::leaf( $value, $key, '', $around );
	}

	private static function leaf( $value, $key, $parent, array $around ) {
		if ( is_string( $value ) && strlen( $value ) > 12 ) {
			$first = substr( ltrim( $value ), 0, 1 );
			$json  = '{' === $first || '[' === $first ? json_decode( $value, true ) : null;
			return is_array( $json ) ? self::walk( $json, $key, array() ) : self::in_text( $value );
		}
		if ( ! self::listed( $value ) ) {
			return false;
		}
		if ( 'value' === $key ) {
			return 1 === preg_match( '/attachment-id$/', (string) ( $around['$$type'] ?? '' ) );
		}
		if ( 'id' === strtolower( (string) $key ) ) {
			return ! isset( $around['elType'] ) && ( isset( $around['url'] ) || isset( $around['src'] ) || isset( $around['source'] ) || isset( $around['sizes'] ) || self::hinted( $parent ) );
		}
		$field = $around[ '_' . $key ] ?? '';
		return 'ids' === $key || self::hinted( $key ) || ( is_string( $field ) && 0 === strpos( $field, 'field_' ) && ! preg_match( self::QUANTITY, (string) $key ) );
	}

	/* ------------------------------------------------------------------ */

	private static function phrase( $post ) {
		$types = array( 'post' => 'la entrada', 'page' => 'la página', 'product' => 'el producto', 'wp_block' => 'el patrón', 'wp_template' => 'la plantilla', 'wp_template_part' => 'la plantilla', 'elementor_library' => 'la plantilla' );
		$title = Digitalisimo_AI_Assistant_Tools::clip( trim( wp_strip_all_tags( (string) $post->post_title ) ), 60 );
		return ( $types[ $post->post_type ] ?? 'un contenido' ) . ( '' !== $title ? ' «' . $title . '»' : '' ) . ( 'trash' === (string) ( $post->post_status ?? '' ) ? ' (en la papelera)' : '' );
	}
}
