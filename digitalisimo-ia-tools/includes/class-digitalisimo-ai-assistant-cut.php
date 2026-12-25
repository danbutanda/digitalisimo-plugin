<?php
defined( 'ABSPATH' ) || exit;

/**
 * Una acción confirmada que se cortó (el servidor agotó su tiempo, se perdió la conexión) o que terminó sin decir si se
 * hizo: el SERVIDOR, no el modelo, comprueba si quedó, comparando lo pedido con lo guardado (docs/ASSISTANT.md, «Una
 * acción que se corta»). Conversación real: cinco cambios de una cabecera se cortaron, la persona no se enteró hasta
 * volver a escribir, y el Asistente leyó la bitácora («started»), dijo «no sé si quedó aplicado», repitió la misma llamada
 * cuatro veces y terminó mandándola al editor.
 *
 * - proof(): la huella de lo que se va a cambiar, guardada con la acción justo ANTES de ejecutarla.
 * - verdict(): 'yes' (quedó), 'no' (no quedó) o null (no se puede saber): nunca se inventa.
 * - twice(): ¿esa misma acción sobre ese mismo documento ya se cortó dos veces? Entonces no se repite igual.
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

	const YES_TEXT     = 'Se cortó la conexión a la mitad, pero ya lo comprobé: el cambio sí quedó guardado.';
	const NO_TEXT      = 'Se cortó a la mitad y ya lo comprobé: el cambio no quedó. Tu sitio sigue como estaba.';
	const UNKNOWN_TEXT = 'Se cortó a la mitad y no pude comprobar si el cambio quedó.';
	const YES_NOTE     = 'El sitio lo comprobó comparando lo pedido con lo guardado: SÍ quedó. Dilo en una frase; no lo repitas ni digas que no sabes.';
	const NO_NOTE      = 'El sitio lo comprobó comparando lo pedido con lo guardado: NO quedó, todo sigue como estaba. Dilo así; puedes volver a proponerlo una vez o, mejor, por otra herramienta.';

	/* ------------------------------------------------------------------ */
	/* La huella y la comprobación.                                         */
	/* ------------------------------------------------------------------ */

	/** Lo guardado ahora de lo que esa acción va a tocar. */
	public static function proof( $name, $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = array( 'doc' => Digitalisimo_AI_Assistant_Tools::doc_hash( $input ) );
		$id    = is_numeric( $input['post_id'] ?? null ) ? (int) $input['post_id'] : 0;
		if ( $id > 0 && 0 === strpos( (string) $name, 'elementor/' ) ) {
			$tree          = Digitalisimo_AI_Assistant_Tools::document_tree( $id );
			$out['tree']   = null === $tree ? '' : md5( (string) wp_json_encode( $tree ) );
			$out['page']   = md5( (string) wp_json_encode( get_post_meta( $id, '_elementor_page_settings', true ) ) );
			$post          = get_post( $id );
			$out['status'] = $post ? (string) $post->post_status : '';
			if ( Digitalisimo_AI_Assistant_Tools::ELEMENTS_TOOL === $name && null !== $tree ) {
				$out['nodes'] = self::nodes( $tree, $input );
			}
		}
		return $out;
	}

	/** El estado de cada elemento que nombran las operaciones: su contenido propio y dónde está. */
	private static function nodes( array $tree, array $input ) {
		$out  = array();
		$walk = function ( array $list, $parent ) use ( &$walk, &$out ) {
			foreach ( $list as $i => $node ) {
				if ( ! is_array( $node ) ) {
					continue;
				}
				$own = $node;
				unset( $own['elements'] );
				$out[ (string) ( $node['id'] ?? '' ) ] = md5( (string) wp_json_encode( array( $own, $parent, $i ) ) );
				$walk( is_array( $node['elements'] ?? null ) ? $node['elements'] : array(), (string) ( $node['id'] ?? '' ) );
			}
		};
		$walk( $tree, '' );
		$ids = array();
		foreach ( (array) ( $input['operations'] ?? array() ) as $op ) {
			if ( is_array( $op ) && is_scalar( $op['element_id'] ?? null ) ) {
				$ids[ (string) $op['element_id'] ] = true;
			}
		}
		return array_intersect_key( $out, $ids );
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
			/** Una herramienta que sabe comprobar lo suyo: 'yes', 'no' o null. */
			$own = apply_filters( 'digitalisimo_ai_assistant_verify', null, $name, $input, $proof );
			if ( in_array( $own, array( 'yes', 'no' ), true ) ) {
				return $own;
			}
			// «Ya estaba así»: antes de la tarjeta no lo estaba, así que lo dejó así esta acción.
			if ( null !== Digitalisimo_AI_Assistant_Tools::already_so( Digitalisimo_AI_Assistant_Tools::permission( $entry, $input, 'write' ) ) ) {
				return 'yes';
			}
			if ( self::SETTINGS === $name ) {
				$same = self::settings( $input );
				if ( null !== $same ) {
					return $same;
				}
			}
			if ( ! in_array( $name, (array) apply_filters( 'digitalisimo_ai_assistant_doc_tools', self::DOC_TOOLS ), true ) || '' === (string) ( $proof['doc'] ?? '' ) ) {
				return null;
			}
			$now = self::proof( $name, $input );
			if ( $now === $proof ) {
				return 'no';
			}
			if ( self::PUBLISH === $name && 'publish' === ( $now['status'] ?? '' ) && 'publish' !== ( $proof['status'] ?? '' ) ) {
				return 'yes';
			}
			// El constructor guarda el diseño entero de una vez: si cambió cada elemento pedido, quedó todo.
			if ( isset( $proof['nodes'] ) && $proof['nodes'] ) {
				$moved = 0;
				foreach ( $proof['nodes'] as $id => $hash ) {
					$moved += ( $now['nodes'][ $id ] ?? '' ) !== $hash ? 1 : 0;
				}
				if ( count( $proof['nodes'] ) === $moved ) {
					return 'yes';
				}
				return $moved || ( $now['tree'] ?? '' ) !== ( $proof['tree'] ?? '' ) ? null : 'no';
			}
			if ( self::COMPOSE === $name && ! empty( $proof['tree'] ) ) {
				return ( $now['tree'] ?? '' ) !== $proof['tree'] ? 'yes' : 'no';
			}
		} catch ( \Throwable $e ) {
			return null;
		}
		return null;
	}

	/** Los ajustes de página pedidos contra los guardados: todos iguales, 'yes'; ninguno, 'no'; si no, null. */
	private static function settings( array $input ) {
		$id   = is_numeric( $input['post_id'] ?? null ) ? (int) $input['post_id'] : 0;
		$want = is_array( $input['settings'] ?? null ) ? $input['settings'] : array();
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || ! $want ) {
			return null;
		}
		$have = get_post_meta( $id, '_elementor_page_settings', true );
		$have = is_array( $have ) ? $have : array();
		$hits = 0;
		foreach ( $want as $key => $value ) {
			$now = in_array( $key, array( 'post_title', 'post_status', 'post_excerpt' ), true ) ? (string) ( $post->$key ?? '' ) : ( 'template' === $key ? (string) get_post_meta( $id, '_wp_page_template', true ) : ( $have[ $key ] ?? '' ) );
			$hits += self::plain( $now ) === self::plain( $value ) ? 1 : 0;
		}
		return count( $want ) === $hits ? 'yes' : ( 0 === $hits ? 'no' : null );
	}

	/** Un valor para compararlo: sin diferencias de espacios ni de número contra texto. */
	private static function plain( $value ) {
		if ( is_array( $value ) ) {
			ksort( $value );
			return array_map( array( __CLASS__, 'plain' ), $value );
		}
		return is_scalar( $value ) ? trim( (string) preg_replace( '/\s+/', ' ', is_bool( $value ) ? ( $value ? 'yes' : '' ) : (string) $value ) ) : '';
	}

	/**
	 * El resultado de una acción que se cortó o quedó sin saberse, ya comprobado: `ok` si quedó, `error` si no, o
	 * `unknown`. `$why` es lo que dijo la herramienta, si dijo algo.
	 */
	public static function result( array $entry, $input, array $proof, $why = '' ) {
		$verdict = self::verdict( $entry, $input, $proof );
		if ( 'yes' === $verdict ) {
			self::repaint( $entry, $input );
			return array( 'status' => 'ok', 'verdict' => 'yes', 'data' => array( 'ok' => true, 'comprobado' => true ), 'note' => self::YES_NOTE );
		}
		if ( 'no' === $verdict ) {
			return array( 'status' => 'error', 'verdict' => 'no', 'error' => self::NO_TEXT . ( '' !== $why ? ' (' . rtrim( $why, '. ' ) . '.)' : '' ), 'note' => self::NO_NOTE );
		}
		return array( 'status' => 'unknown', 'verdict' => '', 'error' => self::UNKNOWN_TEXT . ( '' !== $why ? ' (' . rtrim( $why, '. ' ) . '.)' : '' ) . ' Revísalo en el sitio antes de repetirlo.' );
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

	/** Qué acción es: la herramienta, su `action`, el documento y la pieza (no los valores: el mismo CSS con otro número es lo mismo). */
	public static function key( $name, $input ) {
		$input = is_array( $input ) ? $input : array();
		return md5( implode( '|', array( (string) $name, is_scalar( $input['action'] ?? null ) ? (string) $input['action'] : '', Digitalisimo_AI_Assistant_Tools::doc_key( $input ), is_scalar( $input['element_id'] ?? null ) ? (string) $input['element_id'] : '' ) ) );
	}

	/** ¿Ya se cortó LIMIT veces sin quedar, en esta conversación y sin haber salido bien después? */
	public static function twice( array $conv, $name, $input ) {
		$key  = self::key( $name, $input );
		$cuts = 0;
		foreach ( array_reverse( (array) ( $conv['messages'] ?? array() ) ) as $m ) {
			if ( 'tool' !== ( $m['role'] ?? '' ) || ! is_array( $m['cut'] ?? null ) || $key !== ( $m['cut']['key'] ?? '' ) ) {
				continue;
			}
			if ( 'yes' === ( $m['cut']['verdict'] ?? '' ) || (int) ( $m['time'] ?? 0 ) < time() - self::WINDOW ) {
				break;
			}
			++$cuts;
		}
		return $cuts >= self::LIMIT;
	}

	/** Al modelo, cuando insiste por el mismo camino. */
	public static function twice_note( $name ) {
		$other = in_array( (string) $name, array( self::SETTINGS, Digitalisimo_AI_Assistant_Tools::ELEMENTS_TOOL, self::COMPOSE ), true )
			? 'Si es de cómo se ve algo ya hecho (letra, color, espacios, un menú en una línea), usa ' . Digitalisimo_AI_Assistant_Tools::tool_name( 'digitalisimo-ia/classic-content' ) . ' con read_style y style, que cambia sólo esa pieza.'
			: 'Usa otra herramienta que haga lo mismo, o haz el cambio en partes más chicas.';
		return 'No se propuso: esta misma acción sobre este mismo documento ya se cortó ' . self::LIMIT . ' veces sin quedar, y se volvería a cortar. No la repitas: cambia de camino. ' . $other . ' Si de verdad no hay otra, dilo UNA vez, en llano: qué intentaste, que tu sitio sigue como estaba y qué sí puedes hacer tú; no mandes a la persona al editor ni «al equipo» como primera salida.';
	}
}
