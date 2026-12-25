<?php
defined( 'ABSPATH' ) || exit;

/**
 * Una acción confirmada que se cortó (el servidor agotó su tiempo, se perdió la conexión) o que terminó sin decir si se
 * hizo: el SERVIDOR, no el modelo, comprueba si quedó, comparando lo pedido con lo guardado (docs/ASSISTANT.md, «Una
 * acción que se corta»).
 *
 * - proof(): la huella de lo que se va a cambiar, guardada con la acción justo ANTES de ejecutarla.
 * - verdict(): 'yes' (quedó), 'no' (no quedó) o null (no se puede saber). «No» sólo si la huella de antes y la de ahora son
 *   idénticas: si algo cambió y no se puede afirmar que es lo pedido, no se sabe. Nunca se invita a repetir algo que pudo
 *   haber quedado.
 * - twice(): ¿esa misma acción (la misma operación sobre los mismos objetos) ya se cortó dos veces? Entonces, una vez, se
 *   le pide al modelo otro camino; si la persona insiste después, sale: nunca queda sin salida.
 */
final class Digitalisimo_AI_Assistant_Cut {
	/**
	 * Herramientas que sólo escriben en el documento de su `post_id` (o `product_id`): si ese documento sigue idéntico, no
	 * hicieron nada. Las demás pueden hacer algo fuera (mandar un correo, crear una guía): de ellas no se deduce.
	 */
	const DOC_TOOLS = array( 'elementor/update-page-settings', 'elementor/manage-elements', 'elementor/build-composition', 'elementor/publish-document', 'digitalisimo-ia/classic-content', 'digitalisimo-seo/update-post-seo', 'digitalisimo-seo/revert-post-seo' );
	const PUBLISH   = 'elementor/publish-document';
	const SETTINGS  = 'elementor/update-page-settings';
	const COMPOSE   = 'elementor/build-composition';
	/** Cuántos cortes de la misma acción y en cuánto tiempo hacen que ya no se repita igual. */
	const LIMIT     = 2;
	const WINDOW    = 86400;

	/** Mientras el proceso original pueda seguir vivo (perdió su candado por tiempo, no porque terminara), un «no» no vale. */
	const ALIVE_MAX = 1800;
	/** Lo que se le dice de una acción cortada, y de una que falló sin decir si se hizo. */
	const YES_TEXT     = 'Se cortó la conexión a la mitad, pero ya lo comprobé: el cambio sí quedó guardado.';
	const NO_TEXT      = 'Se cortó a la mitad y ya lo comprobé: el cambio no quedó. Tu sitio sigue como estaba.';
	const UNKNOWN_TEXT = 'Se cortó a la mitad y no pude comprobar si el cambio quedó.';
	const YES_NOTE     = 'El sitio lo comprobó comparando lo pedido con lo guardado: SÍ quedó. Dilo en una frase; no lo repitas ni digas que no sabes.';
	const NO_NOTE      = 'El sitio lo comprobó: lo guardado es idéntico a lo de antes, así que NO quedó. Dilo así; puedes volver a proponerlo o hacerlo por otra herramienta.';
	const UNKNOWN_NOTE = 'No se sabe si quedó: pudo haberse aplicado. No lo repitas ni digas que no se hizo: primero lee el estado real con una consulta y dile a la persona lo que veas.';
	const NO_ERROR     = 'No se hizo, y lo comprobé: todo sigue como estaba.';

	/* ------------------------------------------------------------------ */
	/* La huella y la comprobación.                                         */
	/* ------------------------------------------------------------------ */

	/** Lo guardado ahora de lo que esa acción va a tocar: la entrada entera, sus metadatos y, del constructor, su diseño. */
	public static function proof( $name, $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = array( 'doc' => Digitalisimo_AI_Assistant_Tools::doc_hash( $input ) );
		foreach ( array( 'post_id', 'product_id', 'page_id' ) as $key ) {
			$post = is_numeric( $input[ $key ] ?? null ) && (int) $input[ $key ] > 0 ? get_post( (int) $input[ $key ] ) : null;
			if ( $post ) {
				// doc_hash() no mira la dirección, el orden ni los comentarios: la fila entera, sí.
				$out['row']    = md5( (string) wp_json_encode( get_object_vars( $post ) ) );
				$out['status'] = (string) ( $post->post_status ?? '' );
				break;
			}
		}
		$id = is_numeric( $input['post_id'] ?? null ) ? (int) $input['post_id'] : 0;
		if ( $id > 0 && 0 === strpos( (string) $name, 'elementor/' ) ) {
			$tree        = Digitalisimo_AI_Assistant_Tools::document_tree( $id );
			$out['tree'] = null === $tree ? '' : md5( (string) wp_json_encode( $tree ) );
			$out['page'] = md5( (string) wp_json_encode( get_post_meta( $id, '_elementor_page_settings', true ) ) );
			if ( Digitalisimo_AI_Assistant_Tools::ELEMENTS_TOOL === $name && null !== $tree ) {
				$out['nodes'] = self::nodes( $tree, $input );
			}
		}
		return $out;
	}

	/** Cada elemento que nombran las operaciones: su contenido propio, su contenedor y su lugar, por separado. */
	private static function nodes( array $tree, array $input ) {
		$out  = array();
		$walk = function ( array $list, $parent ) use ( &$walk, &$out ) {
			foreach ( $list as $i => $node ) {
				if ( ! is_array( $node ) ) {
					continue;
				}
				$own = $node;
				unset( $own['elements'] );
				$out[ (string) ( $node['id'] ?? '' ) ] = array( 'own' => md5( (string) wp_json_encode( $own ) ), 'in' => $parent, 'at' => $i );
				$walk( is_array( $node['elements'] ?? null ) ? $node['elements'] : array(), (string) ( $node['id'] ?? '' ) );
			}
		};
		$walk( $tree, '' );
		$ids = array();
		foreach ( self::operations( $input ) as $op ) {
			$ids[ $op['id'] ] = true;
		}
		return array_intersect_key( $out, $ids );
	}

	/** Las operaciones de manage-elements: qué se hace, a quién y a dónde. */
	private static function operations( array $input ) {
		$out = array();
		foreach ( (array) ( $input['operations'] ?? array() ) as $op ) {
			if ( is_array( $op ) && is_scalar( $op['element_id'] ?? null ) ) {
				$out[] = array( 'do' => is_scalar( $op['action'] ?? null ) ? (string) $op['action'] : '', 'id' => (string) $op['element_id'], 'to' => is_scalar( $op['new_parent_id'] ?? null ) ? (string) $op['new_parent_id'] : '' );
			}
		}
		return $out;
	}

	/** ¿Se ve hecha CADA operación, por lo suyo? (que una pieza se corra porque se quitó su vecina no cuenta). */
	private static function all_done( array $input, array $before, array $now ) {
		$ops = self::operations( $input );
		foreach ( $ops as $op ) {
			$was = $before[ $op['id'] ] ?? null;
			$is  = $now[ $op['id'] ] ?? null;
			if ( null === $was ) {
				return false;
			}
			if ( 'delete' === $op['do'] ) {
				$ok = null === $is;
			} elseif ( 'move' === $op['do'] ) {
				$to = 'document' === $op['to'] ? '' : $op['to'];
				$ok = null !== $is && $is['in'] === $to && $was['in'] !== $to;
			} else {
				$ok = 'update' === $op['do'] && null !== $is && $is['own'] !== $was['own'];
			}
			if ( ! $ok ) {
				return false;
			}
		}
		return (bool) $ops;
	}

	/**
	 * ¿Quedó lo que se pidió? 'yes', 'no' o null (no se puede saber).
	 *
	 * @param array $proof La huella de antes (proof()), o vacía.
	 */
	public static function verdict( array $entry, $input, array $proof = array() ) {
		$name  = (string) ( $entry['name'] ?? '' );
		$input = is_array( $input ) ? $input : array();
		try {
			/** Una herramienta que sabe comprobar lo suyo: 'yes', 'no' o null. Un 'no' vale sólo si además nada cambió. */
			$own = apply_filters( 'digitalisimo_ai_assistant_verify', null, $name, $input, $proof );
			if ( 'yes' === $own ) {
				return 'yes';
			}
			// «Ya estaba así»: antes de la tarjeta no lo estaba, así que lo dejó así esta acción.
			if ( null !== Digitalisimo_AI_Assistant_Tools::already_so( Digitalisimo_AI_Assistant_Tools::permission( $entry, $input, 'write' ) ) ) {
				return 'yes';
			}
			if ( self::SETTINGS === $name && self::settings_saved( $input ) ) {
				return 'yes';
			}
			$now = self::proof( $name, $input );
			if ( self::PUBLISH === $name && 'publish' === ( $now['status'] ?? '' ) && 'publish' !== ( $proof['status'] ?? 'publish' ) ) {
				return 'yes';
			}
			// El constructor guarda el diseño entero de una vez.
			if ( isset( $proof['nodes'] ) && self::all_done( $input, $proof['nodes'], $now['nodes'] ?? array() ) ) {
				return 'yes';
			}
			if ( self::COMPOSE === $name && ! empty( $proof['tree'] ) && ( $now['tree'] ?? '' ) !== $proof['tree'] ) {
				return 'yes';
			}
			$sure = in_array( $name, (array) apply_filters( 'digitalisimo_ai_assistant_doc_tools', self::DOC_TOOLS ), true ) && '' !== (string) ( $proof['doc'] ?? '' ) && ! self::elsewhere( $name, $input );
			return ( $sure || 'no' === $own ) && $proof && $now === $proof ? 'no' : null;
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/** Ajustes que se guardan fuera del documento (nombre y logo del sitio, páginas de la tienda): si nada cambió en él, no se sabe. */
	private static function elsewhere( $name, array $input ) {
		return self::SETTINGS === $name && (bool) preg_grep( '/^(?:site_|woocommerce_)/', array_map( 'strval', array_keys( (array) ( $input['settings'] ?? array() ) ) ) );
	}

	/** Los que no van en los ajustes de la página sino en la entrada (o en un metadato suyo). */
	const POST_KEYS = array( 'post_title', 'post_status', 'post_excerpt', 'post_name', 'menu_order', 'comment_status', 'ping_status', 'post_parent' );
	const META_KEYS = array( 'template' => '_wp_page_template', 'post_featured_image' => '_thumbnail_id' );

	/** ¿Están guardados todos los ajustes pedidos? La herramienta combina: una lista o un mapa parcial está si lo pedido está dentro. */
	private static function settings_saved( array $input ) {
		$id   = is_numeric( $input['post_id'] ?? null ) ? (int) $input['post_id'] : 0;
		$want = is_array( $input['settings'] ?? null ) ? $input['settings'] : array();
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || ! $want ) {
			return false;
		}
		$have = get_post_meta( $id, '_elementor_page_settings', true );
		$have = is_array( $have ) ? $have : array();
		foreach ( $want as $key => $value ) {
			if ( in_array( $key, self::POST_KEYS, true ) ) {
				$now = $post->$key ?? null;
			} elseif ( isset( self::META_KEYS[ $key ] ) ) {
				$now   = get_post_meta( $id, self::META_KEYS[ $key ], true );
				$value = is_array( $value ) ? ( $value['id'] ?? '' ) : $value;
			} else {
				$now = $have[ $key ] ?? null;
			}
			if ( ! self::within( $value, $now ) ) {
				return false;
			}
		}
		return true;
	}

	/** ¿Lo pedido está en lo guardado? Un mapa, clave por clave; una lista con `_id`, cada fila en la suya; un valor, igual. */
	private static function within( $want, $have ) {
		if ( ! is_array( $want ) ) {
			return ! is_array( $have ) && self::plain( $want ) === self::plain( $have );
		}
		if ( ! is_array( $have ) ) {
			return false;
		}
		$rows = array_filter( $want, function ( $row ) { return is_array( $row ) && is_scalar( $row['_id'] ?? null ); } );
		if ( $want && count( $rows ) === count( $want ) ) {
			$by = array();
			foreach ( $have as $row ) {
				if ( is_array( $row ) && is_scalar( $row['_id'] ?? null ) ) {
					$by[ (string) $row['_id'] ] = $row;
				}
			}
			foreach ( $want as $row ) {
				if ( ! self::within( array_diff_key( $row, array( '_id' => 1 ) ), $by[ (string) $row['_id'] ] ?? null ) ) {
					return false;
				}
			}
			return true;
		}
		foreach ( $want as $key => $value ) {
			if ( ! array_key_exists( $key, $have ) || ! self::within( $value, $have[ $key ] ) ) {
				return false;
			}
		}
		return true;
	}

	/** Un valor suelto para compararlo: sin diferencias de espacios ni de número contra texto. */
	private static function plain( $value ) {
		return is_scalar( $value ) ? trim( (string) preg_replace( '/\s+/', ' ', is_bool( $value ) ? ( $value ? 'yes' : '' ) : (string) $value ) ) : '';
	}

	/**
	 * El resultado de una acción que se cortó o quedó sin saberse, ya comprobado: `ok` si quedó, `error` si no, o
	 * `unknown`.
	 *
	 * @param string|null $why   Lo que dijo la herramienta si falló; null, se cortó de verdad.
	 * @param bool        $alive El proceso original podría seguir vivo: un «no» de ahora puede dejar de serlo.
	 */
	public static function result( array $entry, $input, array $proof, $why = null, $alive = false ) {
		$verdict = self::verdict( $entry, $input, $proof );
		$tail    = null !== $why && '' !== trim( $why ) ? ' (' . rtrim( $why, '. ' ) . '.)' : '';
		if ( 'yes' === $verdict ) {
			self::repaint( $entry, $input );
			return array( 'status' => 'ok', 'verdict' => 'yes', 'data' => array( 'ok' => true, 'comprobado' => true ), 'note' => self::YES_NOTE );
		}
		if ( 'no' === $verdict && ! $alive ) {
			return array( 'status' => 'error', 'verdict' => 'no', 'error' => ( null === $why ? self::NO_TEXT : self::NO_ERROR ) . $tail, 'note' => self::NO_NOTE );
		}
		return array( 'status' => 'unknown', 'verdict' => '', 'maybe_applied' => true, 'error' => self::UNKNOWN_TEXT . $tail, 'note' => self::UNKNOWN_NOTE );
	}

	/**
	 * Se cortó después de guardar: puede faltar lo que el constructor hace al final. Se borran el CSS y la caché de ESE
	 * documento para que la página se vuelva a pintar con lo nuevo.
	 */
	private static function repaint( array $entry, $input ) {
		$id = is_array( $input ) && is_numeric( $input['post_id'] ?? null ) ? (int) $input['post_id'] : 0;
		if ( $id <= 0 || ! preg_match( '#^(?:elementor/|digitalisimo-ia/classic-content$)#', (string) ( $entry['name'] ?? '' ) ) ) {
			return;
		}
		try {
			if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
				\Elementor\Core\Files\CSS\Post::create( $id )->delete();
			}
			if ( function_exists( 'delete_post_meta' ) ) {
				delete_post_meta( $id, '_elementor_element_cache' );
			}
			if ( function_exists( 'clean_post_cache' ) ) {
				clean_post_cache( $id );
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/* ------------------------------------------------------------------ */
	/* La misma acción cortada dos veces.                                   */
	/* ------------------------------------------------------------------ */

	/** Con esto empieza la nota de twice_note() (y así se reconoce que ya se dijo). */
	const TWICE_START = 'No se propuso todavía: esta misma acción ya se cortó';

	/**
	 * Qué acción es. De lo que escribe en un documento: la herramienta, el documento y QUÉ toca (cada pieza y operación, o
	 * qué ajustes), sin los valores: el mismo CSS con otro número es lo mismo; otra pieza, no. De cualquier otra (un pedido,
	 * una persona, un cupón), la llamada entera: sólo la idéntica es la misma.
	 */
	public static function key( $name, $input ) {
		$input = is_array( $input ) ? $input : array();
		$what  = $input;
		if ( in_array( (string) $name, self::DOC_TOOLS, true ) ) {
			$sorted = function ( array $list ) {
				sort( $list );
				return $list;
			};
			$what = array(
				Digitalisimo_AI_Assistant_Tools::doc_key( $input ),
				is_scalar( $input['action'] ?? null ) ? (string) $input['action'] : '',
				is_scalar( $input['element_id'] ?? null ) ? (string) $input['element_id'] : '',
				is_scalar( $input['change_id'] ?? null ) ? (string) $input['change_id'] : '',
				is_scalar( $input['parent_id'] ?? null ) ? (string) $input['parent_id'] : '',
				$sorted( array_map( function ( $op ) { return implode( ':', $op ); }, self::operations( $input ) ) ),
				$sorted( array_map( 'strval', array_keys( is_array( $input['settings'] ?? null ) ? $input['settings'] : array() ) ) ),
				$sorted( array_map( function ( $c ) { return is_array( $c ) && is_scalar( $c['key'] ?? null ) ? (string) $c['key'] : ''; }, is_array( $input['changes'] ?? null ) ? $input['changes'] : array() ) ),
			);
		}
		return md5( (string) $name . '|' . (string) wp_json_encode( $what ) );
	}

	/**
	 * ¿Ya se cortó LIMIT veces sin quedar, en esta conversación y sin haber salido bien después? Se dice una vez: si ya se
	 * dijo y la persona volvió a escribir (sabe lo que pasó y lo quiere igual), la tarjeta sale.
	 */
	public static function twice( array $conv, $name, $input ) {
		$key   = self::key( $name, $input );
		$cuts  = 0;
		$wrote = false;
		foreach ( array_reverse( (array) ( $conv['messages'] ?? array() ) ) as $m ) {
			if ( 'user' === ( $m['role'] ?? '' ) && empty( $m['confirms'] ) ) {
				// El mensaje que abrió este turno, y los de antes.
				$wrote = true;
				continue;
			}
			if ( 'tool' !== ( $m['role'] ?? '' ) ) {
				continue;
			}
			if ( $key === ( $m['twice'] ?? '' ) ) {
				// En este turno, no; después, sólo si desde que se dijo se volvió a cortar otras tantas veces.
				return ! $wrote || $cuts >= self::LIMIT;
			}
			if ( ! is_array( $m['cut'] ?? null ) || $key !== ( $m['cut']['key'] ?? '' ) ) {
				continue;
			}
			if ( 'yes' === ( $m['cut']['verdict'] ?? '' ) || (int) ( $m['time'] ?? 0 ) < time() - self::WINDOW ) {
				break;
			}
			++$cuts;
		}
		return $cuts >= self::LIMIT;
	}

	/** Al modelo, cuando insiste por el mismo camino: el que de verdad aplica a lo que quería cambiar. */
	public static function twice_note( $name, $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$ways  = array();
		$id    = is_numeric( $input['post_id'] ?? null ) ? (int) $input['post_id'] : 0;
		if ( self::SETTINGS === $name && isset( $input['settings']['custom_css'] ) && $id > 0 && self::has_classic( (array) Digitalisimo_AI_Assistant_Tools::document_tree( $id ) ) ) {
			$ways[] = 'si es cómo se ve una pieza clásica de esa página (letra, color, espacios, un menú en una línea), ' . Digitalisimo_AI_Assistant_Tools::tool_name( 'digitalisimo-ia/classic-content' ) . ' con read_style y style';
		}
		if ( count( (array) ( $input['operations'] ?? array() ) ) > 1 || count( (array) ( $input['settings'] ?? array() ) ) > 1 || count( (array) ( $input['changes'] ?? array() ) ) > 1 ) {
			$ways[] = 'hazlo en partes, una pieza o un ajuste por llamada';
		}
		$ways[] = 'otra herramienta que logre lo mismo, si la hay';
		return self::TWICE_START . ' ' . self::LIMIT . ' veces sin que se sepa que quedó, y es fácil que se vuelva a cortar. No la repitas igual en este turno. Cambia de camino: ' . implode( '; o ', $ways ) . '. Si no hay otro, díselo UNA vez en llano (qué intentaste y que se cortó) y pregúntale si lo intentas de nuevo: si dice que sí, vuelve a llamarla y saldrá su tarjeta. No la mandes al editor ni «al equipo» como primera salida.';
	}

	private static function has_classic( array $nodes, $depth = 0 ) {
		foreach ( $depth > 32 ? array() : $nodes as $node ) {
			if ( is_array( $node ) && ( Digitalisimo_AI_Assistant_Tools::is_classic( $node ) || self::has_classic( is_array( $node['elements'] ?? null ) ? $node['elements'] : array(), $depth + 1 ) ) ) {
				return true;
			}
		}
		return false;
	}
}
