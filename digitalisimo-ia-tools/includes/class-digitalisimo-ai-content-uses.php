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
 *
 * Un nombre que no deja claro qué guarda («imagen_venta», un campo suelto con ese número) sale como «quizá»: ante la
 * duda nunca se calla.
 *
 * Para saber cuáles de muchos archivos no se usan, unused() recorre el contenido UNA vez y busca a todos a la vez, por
 * tandas y con un tope de tiempo; si no alcanza, guarda por dónde iba y la siguiente petición sigue de ahí.
 */
final class Digitalisimo_AI_Content_Uses {
	const BATCH = 25;
	const ROWS  = 500;
	/** Una búsqueda con más de ROWS candidatos sigue sólo este tiempo, en segundos. */
	const MORE  = 3;
	/** unused(): cuánto recorre por petición (segundos), filas por tanda y cuánto guarda por dónde iba. */
	const SECONDS = 8;
	const CHUNK   = 100;
	const KEEP    = 900;
	/** Lo que no es del sitio: versiones, adjuntos y lo interno. */
	const NOT_USES = array( 'revision', 'attachment', 'digitalisimo_ai_chat', 'customize_changeset', 'oembed_cache', 'user_request' );
	/** Datos de los propios adjuntos, y lo que otros guardan ya calculado. */
	const OWN_META = "('_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes','_edit_last','_edit_lock','_elementor_element_cache','_elementor_css','_elementor_page_assets','_oembed_time')";
	/** Un dato con uno de estos nombres guarda una imagen o un archivo… */
	const HINT = '/(imag|img|media|photo|foto|pic|logo|icon|attach|adjunt|thumb|galer|galler|poster|video|audio|file|archivo|fichero|background|fondo|(^|[_-])bg|portada|banner|slide|cover|pdf|document|avatar)/i';
	/** …salvo que termine en una medida de diseño («image_width», «gallery_columns»). Palabras enteras. */
	const MEASURE  = array( 'width', 'height', 'w', 'h', 'x', 'y', 'size', 'sizes', 'column', 'columns', 'cols', 'count', 'speed', 'opacity', 'duration', 'delay', 'gap', 'radius', 'ratio', 'zoom', 'quality', 'margin', 'padding', 'limit', 'spacing', 'ancho', 'alto', 'tamano', 'columnas', 'velocidad', 'opacidad', 'calidad' );
	/** Lo que guarda una cantidad u otra cosa que no es un archivo. Con un nombre de imagen («foto_precio»), quizá. Palabras enteras. */
	const QUANTITY = array( 'position', 'space', 'number', 'numero', 'num', 'per', 'order', 'orden', 'version', 'time', 'date', 'fecha', 'hora', 'precio', 'precios', 'price', 'cost', 'costo', 'stock', 'qty', 'quantity', 'cantidad', 'sku', 'sale', 'sales', 'venta', 'ventas', 'rating', 'view', 'views', 'vistas', 'total', 'year', 'ano', 'anio', 'weight', 'peso', 'tel', 'phone', 'telefono', 'edad', 'author', 'autor', 'user', 'usuario', 'parent', 'index' );
	/** Bloques cuyo `id` o `ref` es de otra cosa. */
	const OTHER_BLOCKS = '/^(core\/)?(block|navigation|navigation-link|navigation-submenu|page-list|query|latest-posts|template-part|legacy-widget|widget-group)$/';
	const OTHER_CODES  = '/^(contact-form|wpforms|gravityform|formidable|ninja_form|mc4wp|elementor-template|rev_slider|products?|product_page|add_to_cart)/i';

	/** @var array<string,array> */
	private static $memo = array();
	/** El archivo que se busca ahora: su número (0: sólo por su dirección) y la expresión de sus direcciones. */
	private static $number = 0;
	private static $files  = '';
	/** El último dato leído con otros adentro: con varios archivos por fila se lee una vez. */
	private static $last = array( null, null );
	private static $until = 0.0;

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
		// Lo seguro primero: una tarjeta que nombra sólo unos cuantos no deja fuera lo que de verdad lo usa.
		$sure  = array_filter( $found['uses'], function ( $one ) { return 0 !== strpos( $one, self::PERHAPS ); } );
		$out   = array_values( $sure + $found['uses'] );
		if ( $found['hidden'] ) {
			$out[] = 1 === $found['hidden'] ? 'un contenido que tu usuario no puede ver' : $found['hidden'] . ' contenidos que tu usuario no puede ver';
		}
		return $out;
	}

	const PERHAPS = 'quizá ';

	/** «se usa en la página «A» y quizá en el producto «B»», o «quizá se usa en…» si nada es seguro. `$max`: cuántos se nombran. */
	public static function said( array $uses, $max = 6 ) {
		$bare  = function ( $one ) { return 0 === strpos( $one, self::PERHAPS ) ? substr( $one, strlen( self::PERHAPS ) ) : $one; };
		$maybe = array_filter( $uses, function ( $one ) { return 0 === strpos( $one, self::PERHAPS ); } );
		$all   = count( $maybe ) === count( $uses );
		$rest  = count( $uses ) - $max;
		$shown = array_map( function ( $one ) use ( $bare, $all ) { return $bare( $one ) === $one ? $one : ( $all ? '' : 'quizá en ' ) . $bare( $one ); }, array_slice( array_values( $uses ), 0, $max ) );
		if ( $rest > 0 ) {
			$shown[] = 1 === $rest ? 'otro lugar' : 'otros ' . $rest . ' lugares';
		}
		$last = array_pop( $shown );
		return ( $all ? 'quizá se usa en ' : 'se usa en ' ) . ( $shown ? implode( ', ', $shown ) . ' y ' : '' ) . $last;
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
		$likes = array();
		foreach ( self::aim( $id, $roots, $by_id ) as $form ) {
			$likes[] = '%' . $wpdb->esc_like( $form ) . '%';
		}
		$n = (string) $id;
		if ( $by_id ) {
			foreach ( array( 'wp-image-' . $n, 'attachment_' . $n, '"' . $n . '"', "'" . $n . "'", ':' . $n . ',', ':' . $n . '}', ':' . $n . ';', '[' . $n . ',', '[' . $n . ']', ',' . $n . ',', ',' . $n . ']', ',' . $n . '"', ", $n,", ", $n\"", '"' . $n . ',', "'" . $n . ',', ',' . $n . "'", '=' . $n, '%3A' . $n . '%', '%22' . $n . '%22' ) as $one ) {
				$likes[] = '%' . $wpdb->esc_like( $one ) . '%';
			}
		}
		self::$until = microtime( true ) + self::MORE;
		$out   = $empty;
		$posts = array();
		$maybe = array();
		// El contenido y el extracto.
		$out['partial'] = self::each(
			"SELECT ID AS row_id, post_content, post_excerpt FROM {$wpdb->posts} WHERE ( " . self::any( 'post_content', $likes ) . ' OR ' . self::any( 'post_excerpt', $likes ) . " ) AND post_type NOT IN ('" . implode( "','", self::NOT_USES ) . "') AND ID > %d ORDER BY ID ASC LIMIT %d",
			array_merge( $likes, $likes ),
			function ( $row ) use ( &$posts, &$maybe ) {
				$hit = self::in_post( $row );
				if ( 2 === $hit ) {
					$posts[ (int) $row->row_id ] = true;
				} elseif ( 1 === $hit ) {
					$maybe[ (int) $row->row_id ] = true;
				}
			}
		) || $out['partial'];
		// Los datos de cada contenido: el diseño del constructor, la imagen destacada, los campos.
		$loose          = $by_id ? ' OR meta_value = %s OR meta_value LIKE %s OR meta_value LIKE %s' : '';
		$loose_args     = $by_id ? array( $n, $n . ',%', '%,' . $n ) : array();
		$out['partial'] = self::each(
			"SELECT meta_id AS row_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE ( " . self::any( 'meta_value', $likes ) . $loose . " ) AND post_id <> %d AND meta_key NOT IN " . self::OWN_META . " AND meta_id > %d ORDER BY meta_id ASC LIMIT %d",
			array_merge( $likes, $loose_args, array( $id ) ),
			function ( $row ) use ( &$posts, &$maybe ) {
				$post = (int) $row->post_id;
				if ( isset( $posts[ $post ] ) ) {
					return;
				}
				$hit = self::in_meta( $row );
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
			$out['uses'][ 'p' . (int) $post->ID ] = ( isset( $posts[ $post_id ] ) ? '' : self::PERHAPS ) . self::phrase( $post );
		}
		$out['uses'] += self::site( $likes, $n, $by_id, $out['partial'] );
		self::$memo[ $key ] = $out;
		return $out;
	}

	/** Lo que no es un contenido: ajustes, tema, widgets, comentarios, categorías y perfiles. */
	private static function site( array $likes, $n, $by_id, &$partial ) {
		global $wpdb;
		$found = array();
		$note  = function ( array $hits ) use ( &$found ) {
			foreach ( $hits as $what => $level ) {
				$found[ $what ] = max( $level, $found[ $what ] ?? 0 );
			}
		};
		$names = $by_id ? " OR option_value = %s OR option_name LIKE 'widget\\_%%' OR option_name LIKE 'theme\\_mods\\_%%'" : '';
		// Sin los registros del Asistente (guardan la dirección de lo que cambió) ni lo temporal.
		$partial = self::each(
			"SELECT option_id AS row_id, option_name, option_value FROM {$wpdb->options} WHERE ( " . self::any( 'option_value', $likes ) . $names . " ) AND option_name NOT LIKE 'digitalisimo\\_ai\\_%%' AND option_name NOT LIKE '%%transient\\_%%' AND option_name NOT IN ('cron','rewrite_rules') AND option_id > %d ORDER BY option_id ASC LIMIT %d",
			array_merge( $likes, $by_id ? array( $n ) : array() ),
			function ( $row ) use ( $note ) {
				$note( self::in_option( $row ) );
			}
		) || $partial;
		if ( isset( $wpdb->comments ) ) {
			$partial = self::each( "SELECT comment_ID AS row_id, comment_content FROM {$wpdb->comments} WHERE " . self::any( 'comment_content', $likes ) . ' AND comment_ID > %d ORDER BY comment_ID ASC LIMIT %d', $likes, function ( $row ) use ( $note ) { $note( array( 'comment' => self::in_text( $row->comment_content ) ) ); } ) || $partial;
		}
		if ( isset( $wpdb->termmeta, $wpdb->term_taxonomy ) ) {
			$partial = self::each(
				"SELECT meta_id AS row_id, term_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE ( " . self::any( 'meta_value', $likes ) . ( $by_id ? ' OR meta_value = %s' : '' ) . ' ) AND meta_id > %d ORDER BY meta_id ASC LIMIT %d',
				array_merge( $likes, $by_id ? array( $n ) : array() ),
				function ( $row ) use ( $note ) { $note( array( self::in_path( $row->meta_value ) ? 'term' : 'term_image' => self::in_term_meta( $row ) ) ); }
			) || $partial;
			$partial = self::each( "SELECT term_taxonomy_id AS row_id, description FROM {$wpdb->term_taxonomy} WHERE " . self::any( 'description', $likes ) . ' AND term_taxonomy_id > %d ORDER BY term_taxonomy_id ASC LIMIT %d', $likes, function ( $row ) use ( $note ) { $note( array( 'term' => self::in_text( $row->description ) ) ); } ) || $partial;
		}
		if ( isset( $wpdb->usermeta ) ) {
			$partial = self::each(
				"SELECT umeta_id AS row_id, user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE ( " . self::any( 'meta_value', $likes ) . ( $by_id ? ' OR meta_value = %s' : '' ) . ' ) AND umeta_id > %d ORDER BY umeta_id ASC LIMIT %d',
				array_merge( $likes, $by_id ? array( $n ) : array() ),
				function ( $row ) use ( $note ) { $note( array( 'user' => self::in_user_meta( $row ) ) ); }
			) || $partial;
		}
		$out = array();
		foreach ( array_filter( $found ) as $what => $level ) {
			$out[ $what ] = ( 2 === $level ? '' : self::PERHAPS ) . self::PLACES[ $what ];
		}
		if ( isset( $out['term'], $out['term_image'] ) ) {
			unset( $out['term'] );
		}
		return $out;
	}

	const PLACES = array(
		'logo'       => 'el logo de tu sitio',
		'icon'       => 'el ícono de tu sitio',
		'header'     => 'la imagen de la cabecera',
		'site'       => 'un ajuste de tu sitio (la cabecera, el pie o un bloque lateral)',
		'comment'    => 'un comentario',
		'term'       => 'una categoría o etiqueta',
		'term_image' => 'la imagen de una categoría',
		'user'       => 'el perfil de una persona',
	);

	/* ------------------------------------------------------------------ */
	/* Cada clase de fila: 2, lo usa; 1, quizá; 0, no.                      */
	/* ------------------------------------------------------------------ */

	private static function in_post( $row ) {
		return max( self::in_text( $row->post_content ), self::in_text( $row->post_excerpt ) );
	}

	private static function in_meta( $row ) {
		$post = (int) $row->post_id;
		if ( '_menu_item_object_id' === (string) $row->meta_key ) {
			// Un elemento de menú que abre la página del archivo.
			return self::listed( $row->meta_value ) && 'attachment' === get_post_meta( $post, '_menu_item_object', true ) ? 2 : 0;
		}
		return self::in_field( (string) $row->meta_key, (string) $row->meta_value, function ( $key ) use ( $post ) { return get_post_meta( $post, $key, true ); } );
	}

	private static function in_term_meta( $row ) {
		return self::in_field( (string) $row->meta_key, (string) $row->meta_value, function ( $key ) use ( $row ) { return get_term_meta( (int) $row->term_id, $key, true ); } );
	}

	/** En los perfiles y los ajustes hay muchos números sueltos: uno sin nombre de imagen ni campo no dice nada. */
	private static function in_user_meta( $row ) {
		return self::in_field( (string) $row->meta_key, (string) $row->meta_value, function ( $key ) use ( $row ) { return function_exists( 'get_user_meta' ) ? get_user_meta( (int) $row->user_id, $key, true ) : ''; }, false );
	}

	/** @return array<string,int> Qué del sitio lo usa (PLACES) => cuánto. */
	private static function in_option( $row ) {
		$name = (string) $row->option_name;
		$raw  = (string) $row->option_value;
		if ( 0 === strpos( $name, 'theme_mods_' ) ) {
			$mods   = self::plain( $raw );
			$mods   = is_array( $mods ) ? $mods : array();
			$header = $mods['header_image_data'] ?? null;
			$head   = self::$number && is_array( $header ) && (int) ( $header['attachment_id'] ?? 0 ) === self::$number;
			$out    = array( 'logo' => self::$number && (int) ( $mods['custom_logo'] ?? 0 ) === self::$number ? 2 : 0, 'header' => $head ? 2 : 0 );
			unset( $mods['custom_logo'], $mods['header_image_data'] );
			if ( $head ) {
				unset( $mods['header_image'] );
			}
			return $out + array( 'site' => self::walk( $mods, '', array() ) );
		}
		if ( in_array( $name, array( 'site_icon', 'site_logo' ), true ) && self::$number && (int) $raw === self::$number ) {
			return array( 'site_icon' === $name ? 'icon' : 'logo' => 2 );
		}
		if ( 0 === strpos( $name, 'widget_' ) ) {
			return array( 'site' => self::in_path( $raw ) ? 2 : self::walk( self::plain( $raw ), '', array() ) );
		}
		return array( 'site' => self::in_field( $name, $raw, function ( $key ) { return get_option( $key ); }, false ) );
	}

	/* ------------------------------------------------------------------ */
	/* Muchos archivos a la vez.                                            */
	/* ------------------------------------------------------------------ */

	/** Lo que recorre unused(), una consulta por tabla: [consulta (termina en «> %d … LIMIT %d»), los textos de la fila, cómo se comprueba]. */
	private static function tables() {
		global $wpdb;
		$not  = "('" . implode( "','", self::NOT_USES ) . "')";
		$list = array(
			// Los ajustes primero: el logo y la cabecera salen de la búsqueda enseguida.
			array( "SELECT option_id AS row_id, option_name, option_value FROM {$wpdb->options} WHERE option_value <> '' AND option_name NOT LIKE 'digitalisimo\\_ai\\_%%' AND option_name NOT LIKE '%%transient\\_%%' AND option_name NOT IN ('cron','rewrite_rules') AND option_id > %d ORDER BY option_id ASC LIMIT %d", array( 'option_value' ), function ( $row ) { return max( self::in_option( $row ) ); } ),
			array( "SELECT ID AS row_id, post_content, post_excerpt FROM {$wpdb->posts} WHERE post_type NOT IN $not AND ID > %d ORDER BY ID ASC LIMIT %d", array( 'post_content', 'post_excerpt' ), function ( $row ) { return self::in_post( $row ); } ),
			array( "SELECT m.meta_id AS row_id, m.post_id, m.meta_key, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_value <> '' AND m.meta_key NOT IN " . self::OWN_META . " AND p.post_type NOT IN $not AND m.meta_id > %d ORDER BY m.meta_id ASC LIMIT %d", array( 'meta_value' ), function ( $row ) { return self::in_meta( $row ); } ),
		);
		if ( isset( $wpdb->termmeta, $wpdb->term_taxonomy ) ) {
			$list[] = array( "SELECT meta_id AS row_id, term_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_value <> '' AND meta_id > %d ORDER BY meta_id ASC LIMIT %d", array( 'meta_value' ), function ( $row ) { return self::in_term_meta( $row ); } );
			$list[] = array( "SELECT term_taxonomy_id AS row_id, description FROM {$wpdb->term_taxonomy} WHERE description <> '' AND term_taxonomy_id > %d ORDER BY term_taxonomy_id ASC LIMIT %d", array( 'description' ), function ( $row ) { return self::in_text( $row->description ); } );
		}
		if ( isset( $wpdb->comments ) ) {
			$list[] = array( "SELECT comment_ID AS row_id, comment_content FROM {$wpdb->comments} WHERE comment_content <> '' AND comment_ID > %d ORDER BY comment_ID ASC LIMIT %d", array( 'comment_content' ), function ( $row ) { return self::in_text( $row->comment_content ); } );
		}
		if ( isset( $wpdb->usermeta ) ) {
			$list[] = array( "SELECT umeta_id AS row_id, user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_value <> '' AND meta_key NOT IN ('session_tokens','nickname','first_name','last_name','rich_editing','syntax_highlighting','comment_shortcuts','admin_color','use_ssl','show_admin_bar_front','locale','dismissed_wp_pointers') AND umeta_id > %d ORDER BY umeta_id ASC LIMIT %d", array( 'meta_value' ), function ( $row ) { return self::in_user_meta( $row ); } );
		}
		return $list;
	}

	/**
	 * De estos archivos, los que no se encontraron en ningún lado. Recorre todo el contenido una sola vez (no busca
	 * archivo por archivo) y se detiene al llegar a su tope de tiempo: `done` falso dice que falta, y la misma pregunta
	 * otra vez sigue desde ahí.
	 *
	 * @param object[] $atts
	 * @param bool     $again Vale la respuesta que ya se terminó hace poco (la página siguiente de la misma lista).
	 * @return array{unused:int[],done:bool,fresh?:bool} `fresh`: se revisó todo ahora mismo, en esta petición.
	 */
	public static function unused( array $atts, $again = false ) {
		global $wpdb;
		$ids = array_map( function ( $att ) { return (int) $att->ID; }, array_values( $atts ) );
		if ( ! $ids ) {
			return array( 'unused' => array(), 'done' => true );
		}
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return array( 'unused' => array(), 'done' => false );
		}
		$key   = 'digitalisimo_ai_unused_' . md5( implode( ',', $ids ) );
		$state = get_transient( $key );
		if ( ! is_array( $state ) || ! isset( $state['left'], $state['table'], $state['last'] ) || ( ! empty( $state['done'] ) && ! $again ) ) {
			$state = array( 'left' => $ids, 'table' => 0, 'last' => 0, 'done' => false );
			$fresh = true;
		}
		if ( ! $state['done'] ) {
			$state = self::walk_all( $state );
			set_transient( $key, $state, self::KEEP );
		}
		return array( 'unused' => array_map( 'intval', $state['left'] ), 'done' => (bool) $state['done'], 'fresh' => ! empty( $fresh ) );
	}

	private static function walk_all( array $state ) {
		global $wpdb;
		$stop    = microtime( true ) + (float) apply_filters( 'digitalisimo_ai_unused_seconds', self::SECONDS );
		$targets = array();
		foreach ( $state['left'] as $id ) {
			$targets[ (int) $id ] = array( 'roots' => self::roots( (int) $id ), 'files' => null );
		}
		$index  = self::index( $targets );
		$tables = self::tables();
		while ( $targets && isset( $tables[ $state['table'] ] ) ) {
			list( $sql, $columns, $check ) = $tables[ $state['table'] ];
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- las tablas son de $wpdb y todo dato va en prepare().
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, $state['last'], self::CHUNK ) );
			if ( ! is_array( $rows ) || '' !== (string) ( $wpdb->last_error ?? '' ) ) {
				break; // La base no contestó: no se da por revisado.
			}
			foreach ( $rows as $row ) {
				$state['last'] = max( $state['last'], (int) $row->row_id );
				$text          = '';
				foreach ( $columns as $column ) {
					$text .= ' ' . $row->$column;
				}
				foreach ( self::mentioned( $text, $targets, $index ) as $id ) {
					if ( null === $targets[ $id ]['files'] ) {
						self::aim( $id, $targets[ $id ]['roots'], true );
						$targets[ $id ]['files'] = self::$files;
					}
					self::$number = $id;
					self::$files  = $targets[ $id ]['files'];
					if ( $check( $row ) ) {
						unset( $targets[ $id ] );
					}
				}
			}
			if ( count( $rows ) < self::CHUNK ) {
				++$state['table'];
				$state['last'] = 0;
			}
			if ( microtime( true ) >= $stop ) {
				break;
			}
		}
		$state['left'] = array_keys( $targets );
		$state['done'] = ! $targets || ! isset( $tables[ $state['table'] ] );
		return $state;
	}

	/** Los nombres de archivo (sin medida ni extensión) de lo que se busca: nombre => números; y los que no se pueden buscar por palabra. */
	private static function index( array $targets ) {
		$names = array();
		$odd   = array();
		foreach ( $targets as $id => $one ) {
			foreach ( $one['roots'] as $root ) {
				$name = self::lower( basename( $root ) );
				if ( preg_match( '/^' . self::NAME . '+$/u', $name ) ) {
					$names[ $name ][ $id ] = $id;
				} else {
					$odd[ $id ] = $id;
				}
			}
		}
		return array( $names, $odd );
	}

	const NAME = '[^\s"\'<>()\/\\\\,;=&?#|%]';

	private static function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
	}

	/** De lo que se busca, lo que PODRÍA estar en ese texto (su número o el nombre de un archivo suyo): barato, y después se comprueba. @return int[] */
	private static function mentioned( $text, array $targets, array $index ) {
		$forms = array( $text );
		if ( false !== strpos( $text, '%' ) ) {
			$forms[] = rawurldecode( $text );
		}
		if ( false !== strpos( $text, '\\u' ) ) {
			$forms[] = (string) preg_replace_callback( '/\\\\+u([0-9a-f]{4})/i', function ( $m ) { return html_entity_decode( '&#x' . $m[1] . ';', ENT_QUOTES, 'UTF-8' ); }, $text );
		}
		if ( false !== strpos( $text, '&' ) ) {
			$forms[] = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		$out = array_intersect_key( $index[1], $targets ); // Con espacios u otros signos en su nombre: se comprueban siempre.
		foreach ( $forms as $form ) {
			// Las medidas del constructor («"size":12») son casi todos los números de una página y nunca son un archivo.
			$bare = false === strpos( $form, 'field_' ) ? preg_replace( '/"(?:size|width|height|top|right|bottom|left|zoom|opacity)"\s*:\s*"?-?[\d.]+"?/', '', $form ) : $form;
			// Un número que es un archivo va solo o tras una comilla, dos puntos, coma, igual…; no entre las palabras de un texto.
			preg_match_all( '/(?:^|["\'\[:=,|_-])\s*(\d+)/', is_string( $bare ) ? $bare : $form, $m );
			foreach ( $m[1] as $n ) {
				if ( isset( $targets[ (int) $n ] ) ) {
					$out[ (int) $n ] = (int) $n;
				}
			}
			$form  = function_exists( 'wp_check_invalid_utf8' ) ? wp_check_invalid_utf8( $form, true ) : $form;
			$found = preg_match_all( '/' . self::NAME . '+\.[a-z0-9]{2,5}(?![a-z0-9])/iu', $form, $m );
			if ( false === $found ) {
				return array_keys( $targets ); // No se pudo leer por palabras: se comprueban todos.
			}
			foreach ( $m[0] as $file ) {
				$at = 0;
				while ( false !== ( $at = strpos( $file, '.', $at + 1 ) ) ) {
					$name = self::lower( substr( $file, 0, $at ) );
					do {
						$out += array_intersect_key( $index[0][ $name ] ?? array(), $targets );
						$was  = $name;
						$name = (string) preg_replace( '/-(scaled|rotated|e\d{10,}|\d+x\d+|pdf)$/', '', $name );
					} while ( $was !== $name );
				}
			}
		}
		return array_values( $out );
	}

	/** Apunta a un archivo: desde aquí las comprobaciones son de él. Devuelve las formas en que se guarda su dirección. @return string[] */
	private static function aim( $id, array $roots, $by_id ) {
		$forms = array();
		foreach ( $roots as $root ) {
			$json = trim( (string) wp_json_encode( $root ), '"' );
			foreach ( array( $root, str_replace( '/', '\\/', $root ), implode( '/', array_map( 'rawurlencode', explode( '/', $root ) ) ), $json, addslashes( $json ), trim( (string) wp_json_encode( $json ), '"' ), htmlspecialchars( $root, ENT_QUOTES, 'UTF-8' ) ) as $form ) {
				$forms[ $form ] = ( '/' === $root[0] ? '' : '(?<![\w-])' ) . preg_quote( $form, '#' );
			}
			// Metida entera dentro de otra dirección o de una etiqueta del constructor (todo codificado, también las diagonales).
			foreach ( array( $root, $json ) as $form ) {
				$form           = '%2F' . rawurlencode( ltrim( $form, '\\/' ) );
				$forms[ $form ] = preg_quote( $form, '#' );
			}
		}
		self::$number = $by_id ? (int) $id : 0;
		self::$files  = $forms ? '#(?:' . implode( '|', $forms ) . ')(?:-(?:scaled|rotated|e\d{10,}|\d+x\d+|pdf))*\.[a-z0-9]{2,5}\b#iu' : '';
		return array_map( 'strval', array_keys( $forms ) );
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
		for ( $last = 0, $seen = 0; $seen < self::ROWS || microtime( true ) < self::$until; ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- las tablas son de $wpdb y todo dato va en prepare().
			$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $args, array( $last, self::BATCH ) ) ) );
			if ( '' !== (string) ( $wpdb->last_error ?? '' ) ) {
				return true; // La base no contestó: no se da por revisado.
			}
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

	/** Un texto con marcas: por su dirección, su clase, la página del archivo, los datos de sus bloques o sus códigos cortos. */
	private static function in_text( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return 0;
		}
		if ( self::in_path( $text ) ) {
			return 2;
		}
		$n = self::$number;
		if ( ! $n || false === strpos( $text, (string) $n ) ) {
			return 0;
		}
		if ( preg_match( '/\b(?:wp-image-|attachment_)' . $n . '(?!\d)|[?&;]attachment_id=' . $n . '(?!\d)|\bdata-(?:id|image|media|attachment)(?:-id)?=["\']?' . $n . '(?!\d)/', $text ) ) {
			return 2;
		}
		$best = 0;
		if ( preg_match_all( '/<!--\s+wp:([a-z][a-z0-9_\/-]*)\s+(\{.*?\})\s+\/?-->/s', $text, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $one ) {
				$attrs = json_decode( $one[2], true );
				if ( ! is_array( $attrs ) ) {
					continue;
				}
				if ( preg_match( self::OTHER_BLOCKS, $one[1] ) ) {
					unset( $attrs['id'], $attrs['ref'] );
				} elseif ( (int) ( is_scalar( $attrs['id'] ?? null ) ? $attrs['id'] : 0 ) === $n ) {
					return 2;
				}
				$best = max( $best, self::walk( $attrs, '', array() ) );
				if ( 2 === $best ) {
					return 2;
				}
			}
		}
		// Los valores entre comillas pueden llevar corchetes adentro; con una comilla suelta, hasta el primer corchete.
		foreach ( array( '/\[([a-z][\w-]*)\s+((?:[^\[\]"\']|"[^"]*"|\'[^\']*\')*+)\]/i', '/\[([a-z][\w-]*)\s+([^\[\]]*)\]/i' ) as $code ) {
			preg_match_all( $code, $text, $m, PREG_SET_ORDER );
			foreach ( (array) $m as $one ) {
				preg_match_all( '/([\w-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'\]]+))/', $one[2], $pairs, PREG_SET_ORDER );
				foreach ( $pairs as $pair ) {
					$key   = strtolower( $pair[1] );
					$value = (string) end( $pair );
					if ( preg_match( '/^%(7B|5B)/i', $value ) ) {
						// Las etiquetas dinámicas del constructor: sus ajustes (con la imagen de respaldo) van codificados.
						$data = json_decode( rawurldecode( $value ), true );
						$best = max( $best, is_array( $data ) ? self::walk( $data, '', array() ) : 0 );
					} elseif ( self::listed( $value ) ) {
						$sure = in_array( $key, array( 'ids', 'include', 'exclude' ), true ) || ( 'id' === $key && ! preg_match( self::OTHER_CODES, $one[1] ) );
						$best = max( $best, $sure ? 2 : max( 0, self::level( $key ) ) );
					}
				}
				if ( 2 === $best ) {
					return 2;
				}
			}
		}
		return $best;
	}

	/** ¿El número está en esa lista («12», «3, 12, 40»)? */
	private static function listed( $value ) {
		return self::$number && is_scalar( $value ) && ! is_bool( $value ) && preg_match( '/^\s*\d+(\s*[,|]\s*\d+)*\s*$/', (string) $value ) && in_array( self::$number, array_map( 'intval', preg_split( '/[,|]/', (string) $value ) ), true );
	}

	/** Lo que dice el nombre de un dato: 2, guarda un archivo; 1, quizá; 0, una medida o una cantidad; -1, no dice nada. */
	private static function level( $key ) {
		$plain = function_exists( 'remove_accents' ) ? remove_accents( (string) $key ) : (string) $key;
		$plain = strtolower( (string) preg_replace( '/([a-z0-9])([A-Z])/', '$1_$2', $plain ) );
		$words = array_values( array_filter( preg_split( '/[^a-z0-9]+/', $plain ), function ( $w ) { return '' !== $w && ! ctype_digit( $w ) && ! in_array( $w, array( 'mobile', 'tablet', 'laptop', 'desktop', 'widescreen', 'movil' ), true ); } ) );
		$last  = $words ? $words[ count( $words ) - 1 ] : '';
		if ( in_array( $last, self::MEASURE, true ) ) {
			return 0;
		}
		$other = array_intersect( $words, array_merge( self::MEASURE, self::QUANTITY ) );
		if ( preg_match( self::HINT, (string) $key ) ) {
			return ! $other || preg_match( self::HINT, $last ) ? 2 : 1;
		}
		return $other ? 0 : -1;
	}

	/**
	 * Un dato que trae el número: cuánto dice que es el archivo. Uno que ACF (o parecido) anotó como campo suyo lo usa,
	 * se llame como se llame; si su nombre es de una medida o una cantidad, quizá.
	 *
	 * @param bool $loose ¿Un nombre que no dice nada cuenta como «quizá»?
	 */
	private static function weigh( $key, $field, $loose ) {
		$level = self::level( $key );
		if ( $field ) {
			return 0 === $level ? 1 : 2;
		}
		return -1 === $level ? ( $loose ? 1 : 0 ) : $level;
	}

	/** Los campos de ACF y parecidos guardan junto a cada uno a cuál definición corresponde («_foto» = «field_…»). */
	private static function is_field( $value ) {
		return is_string( $value ) && 0 === strpos( $value, 'field_' );
	}

	/**
	 * Un dato con nombre (de un contenido, una categoría, un perfil o un ajuste): 2, lo usa; 1, quizá; 0, no.
	 *
	 * @param bool $loose ¿Cuenta como «quizá» un número suelto cuyo nombre no dice qué guarda?
	 */
	private static function in_field( $key, $raw, callable $other, $loose = true ) {
		if ( self::in_path( $raw ) ) {
			return 2;
		}
		if ( ! self::$number ) {
			return 0;
		}
		if ( in_array( $key, array( '_thumbnail_id', '_product_image_gallery', 'thumbnail_id' ), true ) ) {
			return self::listed( $raw ) ? 2 : 0;
		}
		$open  = '' !== $key && '_' !== $key[0];
		$field = $open && self::is_field( $other( '_' . $key ) );
		if ( self::listed( $raw ) ) {
			return self::weigh( $key, $field, $loose && $open );
		}
		$value = self::decoded( $raw );
		if ( is_string( $value ) ) {
			return self::in_text( $value );
		}
		if ( $field && is_array( $value ) && self::has( $value ) ) {
			return self::weigh( $key, true, false );
		}
		return self::walk( $value, $key, array() );
	}

	/** Un dato guardado como texto (serializado o JSON), ya abierto; si es un texto normal, el texto. */
	private static function decoded( $raw ) {
		if ( self::$last[0] !== $raw ) {
			$value = self::plain( $raw );
			if ( is_string( $value ) ) {
				$first = substr( ltrim( $value ), 0, 1 );
				$json  = '{' === $first || '[' === $first ? json_decode( $value, true ) : null;
				$value = is_array( $json ) ? $json : $value;
			}
			self::$last = array( $raw, $value );
		}
		return self::$last[1];
	}

	private static function has( array $list ) {
		foreach ( $list as $item ) {
			if ( is_array( $item ) ? self::has( $item ) : self::listed( $item ) ) {
				return true;
			}
		}
		return false;
	}

	/** Recorre un dato con otros adentro: ¿alguno es este archivo? (2, 1 o 0). `$key`, el nombre con el que se le conoce. */
	private static function walk( $value, $key, array $around, $depth = 0 ) {
		if ( $depth > 60 ) {
			return 0;
		}
		if ( ! is_array( $value ) ) {
			return self::leaf( $value, $key, '', $around );
		}
		$best = 0;
		foreach ( $value as $k => $item ) {
			$name = is_int( $k ) || ctype_digit( (string) $k ) ? $key : (string) $k;
			if ( ! is_array( $item ) ) {
				$best = max( $best, self::leaf( $item, $name, $key, $value ) );
			} elseif ( self::is_field( $value[ '_' . $k ] ?? null ) && self::has( $item ) ) {
				$best = max( $best, self::weigh( $name, true, false ) );
			} else {
				// «id» de una pieza del constructor no es el de una imagen; en `image: {id, url}`, sí.
				$best = max( $best, self::walk( $item, 'value' === $name || 'src' === $name ? $key : $name, $item, $depth + 1 ) );
			}
			if ( 2 === $best ) {
				return 2;
			}
		}
		return $best;
	}

	private static function leaf( $value, $key, $parent, array $around ) {
		if ( is_string( $value ) && strlen( $value ) > 12 ) {
			$first = substr( ltrim( $value ), 0, 1 );
			$json  = '{' === $first || '[' === $first ? json_decode( $value, true ) : null;
			return is_array( $json ) ? self::walk( $json, $key, array() ) : self::in_text( $value );
		}
		if ( ! self::listed( $value ) ) {
			return 0;
		}
		if ( 'value' === $key ) {
			return preg_match( '/attachment-id$/', (string) ( $around['$$type'] ?? '' ) ) ? 2 : 0;
		}
		if ( 'id' === strtolower( (string) $key ) ) {
			if ( isset( $around['elType'] ) ) {
				return 0;
			}
			return isset( $around['url'] ) || isset( $around['src'] ) || isset( $around['source'] ) || isset( $around['sizes'] ) ? 2 : max( 0, self::level( $parent ) );
		}
		return 'ids' === $key ? 2 : self::weigh( $key, self::is_field( $around[ '_' . $key ] ?? null ), false );
	}

	/* ------------------------------------------------------------------ */

	private static function phrase( $post ) {
		$types = array( 'post' => 'la entrada', 'page' => 'la página', 'product' => 'el producto', 'wp_block' => 'el patrón', 'wp_template' => 'la plantilla', 'wp_template_part' => 'la plantilla', 'elementor_library' => 'la plantilla', 'nav_menu_item' => 'un elemento de un menú' );
		$title = Digitalisimo_AI_Assistant_Tools::clip( trim( wp_strip_all_tags( (string) $post->post_title ) ), 60 );
		return ( $types[ $post->post_type ] ?? 'un contenido' ) . ( '' !== $title ? ' «' . $title . '»' : '' ) . ( 'trash' === (string) ( $post->post_status ?? '' ) ? ' (en la papelera)' : '' );
	}
}
