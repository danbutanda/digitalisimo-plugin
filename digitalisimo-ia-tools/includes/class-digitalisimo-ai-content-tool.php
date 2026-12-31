<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-digitalisimo-ai-sealed-tool.php';

/**
 * Lo común de las herramientas de contenido del Asistente (mandato del dueño del 2026-12-27 y decisión D-0072: el
 * Asistente puede hacer todo lo que su usuario hace en el escritorio; lo que no se puede deshacer se confirma antes en
 * llano): `digitalisimo-ia/content-edit`, `content-blocks` y `content-media`. Viajan a pedido, en el grupo `contenido`
 * (Digitalisimo_AI_Assistant_Tools::GROUPS), y sus errores empiezan con `digitalisimo_ia_content_`
 * (NOT_APPLIED_PREFIXES: todo 4xx sale antes de escribir). Sobre Digitalisimo_AI_Sealed_Tool agrega:
 *
 * - Lo que una acción no conoce (claves o valores) se rechaza en el código diciendo lo que sí vale (keys()).
 * - Sello, candados, «ya está así» y claves tapadas: Digitalisimo_AI_Sealed_Tool.
 * - Encontrar un contenido por su número o su título entre los tipos con pantalla en el escritorio que la persona
 *   puede editar, y saber si es del constructor de páginas (su contenido no se toca por aquí).
 */
abstract class Digitalisimo_AI_Content_Tool extends Digitalisimo_AI_Sealed_Tool {
	const BUILDER_MODE = '_elementor_edit_mode';
	const STATUSES     = array( 'publish', 'future', 'draft', 'pending', 'private' );
	/** Tipos que no son contenido de la persona, o que tienen su propia herramienta (medios, tienda, constructor). */
	const SKIP_TYPES = array( 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face', 'elementor_library', 'e-floating-buttons', 'e-landing-page', 'product_variation', 'shop_order', 'shop_order_refund', 'shop_order_placehold', 'shop_coupon', 'digitalisimo_ai_chat' );
	const SCAN       = 100;

	/**
	 * Las claves que esa acción no conoce: el error dice cuáles valen (el esquema no basta: no todo cliente lo valida).
	 *
	 * @param string[] $allowed Las claves de la acción (sin `action`).
	 * @return WP_Error|null
	 */
	protected static function keys( array $input, array $allowed, $where = 'esa acción' ) {
		$extra = array_values( array_diff( array_map( 'strval', array_keys( $input ) ), $allowed, array( 'action' ) ) );
		if ( ! $extra ) {
			return null;
		}
		return self::error( 'unknown_key', 'No conozco ' . self::join( array_map( function ( $k ) { return '«' . self::clip( $k, 40 ) . '»'; }, array_slice( $extra, 0, 6 ) ) ) . ' en ' . $where . '. Vale: ' . self::join( $allowed ) . '. No cambié nada.' );
	}

	/** Sí o no, de lo que mande el modelo (true, «sí», «abiertos», 1…); null si no se entiende. */
	protected static function yes_no( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		$key = self::norm( is_scalar( $value ) ? (string) $value : '' );
		if ( in_array( $key, array( '1', 'true', 'si', 'yes', 'on', 'open', 'abierto', 'abiertos', 'abierta', 'abiertas', 'activado', 'activados' ), true ) ) {
			return true;
		}
		return in_array( $key, array( '0', 'false', 'no', 'off', 'closed', 'cerrado', 'cerrados', 'cerrada', 'cerradas', 'desactivado', 'desactivados' ), true ) ? false : null;
	}

	/* ------------------------------------------------------------------ */
	/* Tipos de contenido y contenidos.                                     */
	/* ------------------------------------------------------------------ */

	/** @return array<string,object> Los tipos con pantalla en el escritorio que son contenido de la persona. */
	protected static function types() {
		$out = array();
		foreach ( function_exists( 'get_post_types' ) ? (array) get_post_types( array( 'show_ui' => true ), 'names' ) : array( 'post', 'page' ) as $name ) {
			$type = get_post_type_object( (string) $name );
			if ( is_object( $type ) && ! in_array( (string) $name, static::SKIP_TYPES, true ) ) {
				$out[ (string) $name ] = $type;
			}
		}
		return $out;
	}

	/** El tipo que nombró la persona (nombre interno o como se llama en el escritorio); sin nombre, `$default`. */
	protected static function type( $wanted, $default = '' ) {
		$types  = static::types();
		$wanted = self::clean( $wanted, 60 );
		if ( '' === $wanted ) {
			$wanted = $default;
		}
		if ( isset( $types[ $wanted ] ) ) {
			return $types[ $wanted ];
		}
		$names = array();
		$alias = array( 'post' => array( 'entrada', 'entradas', 'nota', 'articulo' ), 'page' => array( 'pagina', 'paginas' ), 'product' => array( 'producto', 'productos' ) );
		foreach ( $types as $name => $type ) {
			$labels         = isset( $type->labels ) ? (array) $type->labels : array();
			$names[ $name ] = array_values( array_filter( array_merge( array( $name, (string) ( $labels['singular_name'] ?? '' ), (string) ( $labels['name'] ?? '' ), (string) ( $type->label ?? '' ) ), $alias[ $name ] ?? array() ), 'strlen' ) );
		}
		$hits = self::matches( $wanted, $names );
		if ( 1 === count( $hits ) ) {
			return $types[ $hits[0] ];
		}
		return self::error( 'type', 'Tu sitio no tiene un tipo de contenido «' . self::clip( $wanted, 40 ) . '» que se pueda editar aquí. Hay: ' . self::join( array_map( array( __CLASS__, 'type_label' ), array_values( $types ) ) ) . '.' );
	}

	/** La capacidad de ese tipo (`create_posts`, `publish_posts`, `edit_others_posts`…). */
	protected static function type_cap( $type, $cap ) {
		return is_object( $type ) && isset( $type->cap->$cap ) && is_string( $type->cap->$cap ) ? $type->cap->$cap : ( 'create_posts' === $cap ? 'edit_posts' : $cap );
	}

	protected static function type_label( $type ) {
		$labels = isset( $type->labels ) ? (array) $type->labels : array();
		$label  = (string) ( $labels['singular_name'] ?? ( $type->label ?? $type->name ) );
		return self::clip( '' !== trim( $label ) ? $label : (string) $type->name, 40 ) . ' (' . $type->name . ')';
	}

	/** «la página», «la entrada» o «el contenido de tipo X». */
	protected static function type_word( $type ) {
		$name  = is_object( $type ) ? (string) $type->name : (string) $type;
		$known = array( 'post' => 'la entrada', 'page' => 'la página', 'product' => 'el producto', 'wp_block' => 'el patrón', 'attachment' => 'el archivo' );
		if ( isset( $known[ $name ] ) ) {
			return $known[ $name ];
		}
		$type   = is_object( $type ) ? $type : get_post_type_object( $name );
		$labels = is_object( $type ) && isset( $type->labels ) ? (array) $type->labels : array();
		$label  = trim( (string) ( $labels['singular_name'] ?? '' ) );
		return 'el contenido' . ( '' !== $label ? ' de «' . self::clip( $label, 40 ) . '»' : '' );
	}

	/** «la página «Contacto»». */
	protected static function phrase( $post ) {
		$title = trim( wp_strip_all_tags( (string) $post->post_title ) );
		return self::type_word( (string) $post->post_type ) . ' «' . self::clip( '' !== $title ? $title : '(sin título)' ) . '»';
	}

	protected static function female( $post ) {
		return 0 === strpos( self::type_word( (string) $post->post_type ), 'la ' );
	}

	/**
	 * El contenido por su número (`post_id`) o su título (`post`), entre lo que la persona puede editar.
	 *
	 * @param string[]|null $types Nombres de tipos; null, los de types() (o el de `post_type`).
	 * @return object|WP_Error
	 */
	protected static function find_post( array $input, $types = null, array $statuses = self::STATUSES ) {
		if ( null === $types ) {
			if ( '' !== self::clean( $input['post_type'] ?? '', 60 ) ) {
				$type = static::type( $input['post_type'] );
				if ( is_wp_error( $type ) ) {
					return $type;
				}
				$types = array( (string) $type->name );
			} else {
				$types = array_keys( static::types() );
			}
		}
		$id = (int) ( $input['post_id'] ?? 0 );
		if ( $id > 0 ) {
			$post = get_post( $id );
			if ( ! $post || ! in_array( (string) $post->post_type, $types, true ) || ! in_array( (string) $post->post_status, $statuses, true ) || ! current_user_can( 'edit_post', $id ) ) {
				return self::error( 'not_found', 'No encontré ese contenido, o tu usuario no puede editarlo.' );
			}
			return $post;
		}
		$title = self::clean( $input['post'] ?? '', 300 );
		if ( '' === $title ) {
			return self::error( 'missing_post', 'Falta de qué contenido se trata: su título (post) o su número (post_id).' );
		}
		$names = array();
		$posts = array();
		$base  = array( 'post_type' => $types, 'post_status' => $statuses, 'posts_per_page' => static::SCAN, 'no_found_rows' => true, 'suppress_filters' => true, 'orderby' => 'modified', 'order' => 'DESC' );
		foreach ( array( get_posts( $base + array( 'title' => $title ) ), get_posts( $base + array( 's' => $title ) ) ) as $list ) {
			foreach ( (array) $list as $post ) {
				if ( is_object( $post ) && in_array( (string) $post->post_type, $types, true ) && in_array( (string) $post->post_status, $statuses, true ) && current_user_can( 'edit_post', (int) $post->ID ) ) {
					$posts[ (int) $post->ID ] = $post;
					$names[ (int) $post->ID ] = array( (string) $post->post_title, (string) ( $post->post_name ?? '' ) );
				}
			}
		}
		$hits = self::matches( $title, $names );
		if ( 1 === count( $hits ) ) {
			return $posts[ $hits[0] ];
		}
		if ( ! $hits ) {
			return self::error( 'not_found', 'No encontré ningún contenido que se llame «' . self::clip( $title ) . '» y que tu usuario pueda editar.' );
		}
		$list = array();
		foreach ( array_slice( $hits, 0, 8 ) as $hit ) {
			$list[] = self::phrase( $posts[ $hit ] ) . ' (post_id ' . (int) $hit . ', ' . self::status_word( $posts[ $hit ] ) . ')';
		}
		return self::error( 'ambiguous', 'Hay ' . self::count_words( count( $hits ) ) . ' contenidos que coinciden con «' . self::clip( $title ) . '»: ' . self::join( $list ) . '. Hace falta saber cuál es.' );
	}

	protected static function status_word( $post ) {
		$words = array( 'publish' => 'publicad', 'future' => 'programad', 'draft' => 'en borrador', 'pending' => 'pendiente de revisión', 'private' => 'privad', 'trash' => 'en la papelera' );
		$word  = $words[ (string) $post->post_status ] ?? (string) $post->post_status;
		return 'd' === substr( $word, -1 ) ? $word . ( self::female( $post ) ? 'a' : 'o' ) : $word;
	}

	/** ¿Se ve en el sitio? (publicado o privado: lo ve al menos quien entra). */
	protected static function live( $post ) {
		return in_array( (string) $post->post_status, array( 'publish', 'private' ), true );
	}

	/** ¿Su contenido lo lleva el constructor de páginas? Entonces `post_content` no es lo que se ve. */
	protected static function is_builder( $post ) {
		return 'builder' === (string) get_post_meta( (int) $post->ID, self::BUILDER_MODE, true );
	}

	const BUILDER_NOTE = ' está hecha con el constructor de páginas: su contenido se cambia con las funciones del constructor (get-page-structure y manage-elements), no por aquí.';

	/** Un texto largo resumido para la tarjeta: sin marcas, en una línea. */
	protected static function summary( $html, $max = 140 ) {
		$text = (string) preg_replace( '/<!--.*?-->/s', ' ', (string) $html );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) ) );
		return Digitalisimo_AI_Assistant_Tools::clip( $text, $max );
	}

	/** Cuántas palabras tiene un texto (para decir «de unas N palabras» en letra cuando son pocas). */
	protected static function words( $html ) {
		$text = self::summary( $html, 1000000 );
		return '' === $text ? 0 : count( preg_split( '/\s+/u', $text ) );
	}

	/** El candado de un contenido (el del plan de casi todas las acciones). */
	protected static function locks( array $plan ) {
		return isset( $plan['post']->ID ) ? array( 'post|' . (int) $plan['post']->ID ) : array();
	}

	/* ------------------------------------------------------------------ */
	/* Lo que se creó: su huella completa y cómo se deshace.                */
	/* ------------------------------------------------------------------ */

	/** Lo que cambia solo, sin que nadie trabaje en el contenido: candados del editor, copias calculadas, contadores. */
	const VOLATILE = '/^(_edit_lock|_edit_last|_encloseme|_pingme|_oembed_.*|_elementor_(css|page_assets|element_cache|controls_usage|version|pro_version|inline_svg|screenshot.*|migrations_state.*)|_wp_old_(slug|date)|_wp_trash_meta_.*|_wp_desired_post_slug|.*(views?|visitas|hits)(_count)?)$/i';

	/**
	 * La huella COMPLETA de un contenido: sus columnas, sus campos (imagen destacada, diseño del constructor, SEO…) y sus
	 * categorías. Lo creado por el Asistente sólo se deshace si nadie trabajó encima, en nada.
	 */
	protected static function whole( $post ) {
		$columns = array();
		foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_name', 'post_status', 'post_type', 'post_parent', 'post_password', 'post_author', 'menu_order', 'comment_status', 'ping_status' ) as $column ) {
			$columns[ $column ] = (string) ( $post->$column ?? '' );
		}
		$fields = array();
		foreach ( (array) get_post_meta( (int) $post->ID ) as $key => $values ) {
			if ( ! preg_match( self::VOLATILE, (string) $key ) ) {
				$fields[ (string) $key ] = array_map( function ( $v ) { return is_scalar( $v ) ? (string) $v : serialize( $v ); }, array_values( (array) $values ) );
			}
		}
		ksort( $fields );
		$terms = array();
		foreach ( function_exists( 'get_object_taxonomies' ) ? (array) get_object_taxonomies( (string) $post->post_type ) : array() as $tax ) {
			$ids = wp_get_object_terms( (int) $post->ID, (string) $tax, array( 'fields' => 'ids' ) );
			if ( is_array( $ids ) && $ids ) {
				$ids = array_map( 'intval', $ids );
				sort( $ids );
				$terms[ (string) $tax ] = $ids;
			}
		}
		ksort( $terms );
		return md5( serialize( array( $columns, $fields, $terms ) ) );
	}

	/** ¿La papelera de contenidos está encendida? */
	protected static function bin_on() {
		return ! defined( 'EMPTY_TRASH_DAYS' ) || (int) EMPTY_TRASH_DAYS > 0;
	}

	/** Deshacer lo creado: a la papelera, de donde todavía se puede sacar (o para siempre, si el sitio la tiene apagada). */
	protected static function throw_away( $post ) {
		$done = self::bin_on() ? wp_trash_post( (int) $post->ID ) : wp_delete_post( (int) $post->ID, true );
		if ( ! $done ) {
			return self::error( 'delete_failed', 'No pude quitar lo que creé.', 500 );
		}
		return array( 'ok' => true, 'titulo' => (string) $post->post_title, 'nota' => self::bin_on() ? 'Mandé a la papelera lo que había creado ese cambio: ahí se puede recuperar.' : 'Borré para siempre lo que había creado ese cambio.' );
	}

	protected static function throw_card( $what, $more ) {
		if ( self::bin_on() ) {
			return array( 'text' => 'Voy a mandar a la papelera ' . $what . $more . ' De ahí todavía se puede sacar.', 'undo' => false );
		}
		return array( 'text' => 'Voy a borrar para siempre ' . $what . $more . ' En este sitio la papelera está apagada: no se puede recuperar.', 'undo' => false, 'final' => 'No se puede deshacer.', 'ack' => true, 'ack_label' => 'Sí, quiero borrarlo para siempre.' );
	}

	/**
	 * Le agrega a una tarjeta lo que su texto no deja ver (imágenes, enlaces, mapas, formularios… que se quitan o se
	 * agregan) y, si se agrega código que correría en el navegador de quien visita, la casilla (por el MCP, el segundo
	 * paso).
	 */
	protected static function with_parts( array $card, $old, $new, $tail = '' ) {
		$card['text'] .= Digitalisimo_AI_Content_Parts::words( (string) $old, (string) $new ) . $tail;
		if ( Digitalisimo_AI_Content_Parts::code( (string) $old, (string) $new ) ) {
			$card['text']     .= self::NEW_CODE;
			$card['ack']       = true;
			$card['ack_label'] = self::CODE_LABEL;
		}
		return $card;
	}

	/** Frases de contenidos con los que esta persona no puede leer sólo contados. @param array<int,object> $posts */
	protected static function readable( array $posts ) {
		$out    = array();
		$hidden = 0;
		foreach ( $posts as $post ) {
			if ( current_user_can( 'read_post', (int) $post->ID ) ) {
				$out[ (int) $post->ID ] = self::phrase( $post );
			} else {
				++$hidden;
			}
		}
		if ( $hidden ) {
			$out['x'] = 1 === $hidden ? 'un contenido que tu usuario no puede ver' : $hidden . ' contenidos que tu usuario no puede ver';
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Marcado de bloques.                                                  */
	/* ------------------------------------------------------------------ */

	protected static function has_blocks( $content ) {
		return false !== strpos( (string) $content, '<!-- wp:' );
	}

	/**
	 * '' si ese marcado de bloques está completo y WordPress lo vuelve a leer igual después de escribirlo (parse_blocks()
	 * y serialize_blocks()); si no, el porqué en llano.
	 * Un texto sin bloques pasa: es contenido del editor clásico.
	 */
	protected static function markup_error( $content ) {
		$content = (string) $content;
		if ( ! preg_match( '/<!--\s*\/?wp:/', $content ) ) {
			return '';
		}
		if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_blocks' ) ) {
			return 'Este sitio no tiene el editor de bloques: no puedo comprobar ese marcado.';
		}
		$tree  = parse_blocks( $content );
		$again = serialize_blocks( $tree );
		foreach ( self::flat_blocks( $tree ) as $block ) {
			if ( null === ( $block['blockName'] ?? null ) && preg_match( '/<!--\s*\/?wp:/', (string) ( $block['innerHTML'] ?? '' ) ) ) {
				return 'El marcado de bloques no está completo: hay un bloque sin abrir o sin cerrar.';
			}
		}
		if ( $again === $content ) {
			return '';
		}
		if ( substr_count( $content, '<!-- wp:' ) !== substr_count( $again, '<!-- wp:' ) || substr_count( $content, '<!-- /wp:' ) !== substr_count( $again, '<!-- /wp:' ) ) {
			return 'El marcado de bloques no está completo: hay un bloque sin abrir o sin cerrar.';
		}
		// Los mismos bloques con otra forma de escribirlos (espacios en sus datos): vale; quien lo use decide si lo guarda
		// tal cual o como WordPress lo escribe (canonical()).
		return parse_blocks( $again ) == $tree ? '' : 'WordPress no leería ese marcado como está escrito: revisa los datos de cada bloque.';
	}

	/** Ese marcado (ya comprobado con markup_error()) como lo escribe WordPress: los mismos bloques, byte a byte suyos. */
	protected static function canonical( $content ) {
		return function_exists( 'parse_blocks' ) && function_exists( 'serialize_blocks' ) ? serialize_blocks( parse_blocks( (string) $content ) ) : (string) $content;
	}

	/** Todos los bloques de un árbol, con los de adentro. */
	protected static function flat_blocks( array $tree ) {
		$out = array();
		foreach ( $tree as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$out[] = $block;
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$out = array_merge( $out, self::flat_blocks( $block['innerBlocks'] ) );
			}
		}
		return $out;
	}

	/**
	 * Lo que WordPress guardaría de ese texto con el usuario de ahora (sus filtros de guardado quitan el código que la
	 * persona no puede publicar). Si no es lo mismo que se pide, el cambio no se hace: nada se guarda distinto de lo
	 * que dice la tarjeta.
	 */
	protected static function would_save( $field, $value, $post_id = 0 ) {
		if ( ! function_exists( 'sanitize_post_field' ) ) {
			return (string) $value;
		}
		return (string) wp_unslash( sanitize_post_field( $field, wp_slash( (string) $value ), (int) $post_id, 'db' ) );
	}

	/** Por qué ese texto no se guardaría igual. Un correo entre «<» y «>» no es código, y así se le dice a la persona. */
	protected static function filtered( $field, $text, $post_id = 0, $why = self::FILTERED ) {
		$bare = Digitalisimo_AI_Assistant_Tools::bare_mails( (string) $text );
		return self::error( 'filtered', $bare !== (string) $text && self::would_save( $field, $bare, $post_id ) === $bare ? self::MAIL_HIDDEN : $why );
	}

	const MAIL_HIDDEN = 'Un correo escrito entre los signos de menor y mayor que no se ve en la página: el navegador lo toma por una etiqueta, y al guardar desde tu usuario WordPress lo quitaría. Escribe el correo sin esos signos. No cambié nada.';

	const FILTERED = 'Al guardar, WordPress quitaría de ahí código que tu usuario no puede publicar, y quedaría distinto de lo que pides. No cambié nada.';
}
