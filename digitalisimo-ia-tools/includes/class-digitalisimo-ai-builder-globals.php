<?php
defined( 'ABSPATH' ) || exit;

/**
 * Las variables, las clases y los estilos de fábrica del editor nuevo se cambian con las herramientas del propio constructor
 * (`elementor/manage-global-variable`, `manage-classes`, `manage-default-styles` y `reorder-classes`): no se duplican. Sólo se
 * envuelven, sin tocar el núcleo (docs/ASSISTANT.md, «El diseño general»):
 *
 * - Su tarjeta dice qué estilo cambia, a qué valor y quién lo usa: las páginas y, si es una variable, también las clases y los
 *   estilos de fábrica que la llevan, con las páginas de esas clases (filtro `digitalisimo_ai_assistant_style_card`).
 * - Lleva la huella de cómo están esos estilos (`digitalisimo_seal`): si cambiaron entre la tarjeta y el sí, no se escribe.
 * - Un candado para las cuatro, y una copia de lo de antes en el registro de `digitalisimo-ia/builder-design`, que lo deshace.
 *   Quitar una clase que alguna página usa no se puede deshacer (el constructor la quita también de esas páginas): se dice antes.
 */
final class Digitalisimo_AI_Builder_Globals {
	const TOOLS = array( 'elementor/manage-global-variable' => 'variables', 'elementor/manage-classes' => 'classes', 'elementor/reorder-classes' => 'classes', 'elementor/manage-default-styles' => 'tags' );
	const SEAL  = 'digitalisimo_seal';
	const VARS  = '_elementor_global_variables';
	const REPO  = 'Elementor\\Modules\\GlobalClasses\\Global_Classes_Repository';
	const TAGS  = 'Elementor\\Modules\\DefaultStyles\\Default_Styles_Repository';

	/** @var bool */
	private static $hooked = false;

	public static function hooks() {
		if ( self::$hooked || ! function_exists( 'add_filter' ) ) {
			return;
		}
		self::$hooked = true;
		add_filter( 'wp_register_ability_args', array( __CLASS__, 'wrap' ), 30, 2 );
		add_filter( 'digitalisimo_ai_assistant_style_card', array( __CLASS__, 'card' ), 10, 3 );
	}

	private static function kit_id() {
		$plugin = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance : null;
		return $plugin && isset( $plugin->kits_manager ) ? (int) $plugin->kits_manager->get_active_id() : 0;
	}

	/** Cómo están hoy esos estilos, o null si no se pueden leer. */
	private static function state( $what ) {
		try {
			if ( 'variables' === $what ) {
				$raw = get_post_meta( self::kit_id(), self::VARS, true );
				return array( 'raw' => is_string( $raw ) ? $raw : (string) wp_json_encode( $raw ) );
			}
			if ( 'classes' === $what && class_exists( self::REPO ) ) {
				$all = call_user_func( array( self::REPO, 'make' ) )->all( true );
				return array( 'items' => $all->get_items()->all(), 'order' => $all->get_order()->all() );
			}
			if ( 'tags' === $what && class_exists( self::TAGS ) ) {
				return array( 'items' => call_user_func( array( self::TAGS, 'make' ) )->all( true ) );
			}
		} catch ( \Throwable $e ) {
			return null;
		}
		return null;
	}

	private static function hash( $state ) {
		return is_array( $state ) ? md5( (string) wp_json_encode( $state ) ) : '';
	}

	/** Las operaciones de la entrada, con el id de cada estilo resuelto: [ [ acción, id, nombre, la operación ], … ]. */
	private static function ops( $what, array $input, $state ) {
		$labels = array();
		if ( 'classes' === $what ) {
			foreach ( (array) ( $state['items'] ?? array() ) as $id => $item ) {
				$labels[ (string) $id ] = (string) ( $item['label'] ?? '' );
			}
		} elseif ( 'variables' === $what ) {
			$data = json_decode( (string) ( $state['raw'] ?? '' ), true );
			foreach ( (array) ( $data['data'] ?? array() ) as $id => $item ) {
				$labels[ (string) $id ] = (string) ( $item['label'] ?? '' );
			}
		}
		$out = array();
		foreach ( is_array( $input['operations'] ?? null ) ? $input['operations'] : array() as $op ) {
			if ( ! is_array( $op ) ) {
				continue;
			}
			$id    = is_scalar( $op['id'] ?? null ) ? (string) $op['id'] : ( is_scalar( $op['tag'] ?? null ) ? (string) $op['tag'] : '' );
			$label = is_scalar( $op['label'] ?? null ) ? (string) $op['label'] : '';
			$id    = '' === $id && '' !== $label ? (string) array_search( $label, $labels, true ) : $id;
			$out[] = array( (string) ( $op['action'] ?? '' ), $id, '' !== ( $labels[ $id ] ?? '' ) ? $labels[ $id ] : ( '' !== $label ? $label : $id ), $op );
		}
		return $out;
	}

	/**
	 * Quién usa ese estilo: las piezas lo llevan por su id, entre comillas. Una variable puede estar dentro de una clase o de un
	 * estilo de fábrica, y entonces se nota en las páginas de esa clase aunque no la nombren.
	 *
	 * @return array{count:int,names:string[],by:string[]} `by`: las clases y etiquetas que la llevan.
	 */
	private static function uses( $id, $what = 'classes' ) {
		if ( ! preg_match( '/^[A-Za-z0-9_-]{2,60}$/', (string) $id ) ) {
			return array( 'count' => 0, 'names' => array(), 'by' => array() );
		}
		$needles = array( '"' . $id . '"' );
		$by      = array();
		if ( 'variables' === $what ) {
			foreach ( array( 'classes' => 'la clase «%s»', 'tags' => 'el estilo de fábrica de «%s»' ) as $kind => $says ) {
				foreach ( (array) ( self::state( $kind )['items'] ?? array() ) as $key => $item ) {
					if ( false === strpos( (string) wp_json_encode( $item ), '"' . $id . '"' ) ) {
						continue;
					}
					$by[] = sprintf( $says, Digitalisimo_AI_Assistant_Tools::clip( (string) ( 'classes' === $kind ? ( $item['label'] ?? $key ) : $key ), 40 ) );
					if ( 'classes' === $kind ) {
						$needles[] = '"' . $key . '"';
					}
				}
			}
		}
		return Digitalisimo_AI_Builder_Design::uses_of( $needles ) + array( 'by' => $by );
	}

	/** «la usan la clase «boton» y dos páginas (…)» o «no lo usa ninguna página». */
	private static function uses_words( array $uses ) {
		if ( ! $uses['by'] ) {
			return Digitalisimo_AI_Builder_Design::say_uses( $uses );
		}
		$by   = array_slice( $uses['by'], 0, 4 );
		$more = count( $uses['by'] ) - count( $by );
		$list = Digitalisimo_AI_Builder_Design::listed( array_merge( $by, $more > 0 ? array( $more . ' más' ) : array() ) );
		return ( 1 === count( $uses['by'] ) ? 'lo lleva ' : 'lo llevan ' ) . $list . ', y ' . ( $uses['count'] ? 'así ' . Digitalisimo_AI_Builder_Design::say_uses( $uses ) : 'todavía no lo usa ninguna página' );
	}

	/** El valor de una variable, en corto: «#0a3b7a», «16px». */
	private static function value_words( $value ) {
		$value = is_array( $value ) && array_key_exists( 'value', $value ) ? $value['value'] : $value;
		if ( is_array( $value ) && isset( $value['size'] ) ) {
			$value = $value['size'] . ( $value['unit'] ?? '' );
		}
		return Digitalisimo_AI_Assistant_Tools::clip( is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value, JSON_UNESCAPED_UNICODE ), 60 );
	}

	/** «de #0a3b7a a #ff0000; se llamará «marca»» para lo que cambia de una variable. */
	private static function change_words( array $op, $state ) {
		$now  = json_decode( (string) ( $state['raw'] ?? '' ), true )['data'][ $op[1] ] ?? array();
		$out  = array();
		if ( isset( $op[3]['value'] ) && self::value_words( $op[3]['value'] ) !== self::value_words( $now['value'] ?? '' ) ) {
			$out[] = 'de ' . self::value_words( $now['value'] ?? '' ) . ' a ' . self::value_words( $op[3]['value'] );
		}
		if ( isset( $op[3]['label'] ) && is_scalar( $op[3]['label'] ) && (string) $op[3]['label'] !== (string) ( $now['label'] ?? '' ) ) {
			$out[] = 'se llamará «' . Digitalisimo_AI_Assistant_Tools::clip( (string) $op[3]['label'], 40 ) . '»';
		}
		return $out ? implode( '; ', $out ) : '';
	}

	/** ¿Se quita una clase que alguna página usa? Deshacerlo no la devolvería a esas páginas. */
	private static function loses( $what, array $ops ) {
		foreach ( 'classes' === $what ? $ops : array() as $op ) {
			if ( 'delete' === $op[0] && self::uses( $op[1] )['count'] ) {
				return true;
			}
		}
		return false;
	}

	public static function card( $card, $name = '', $input = array() ) {
		$what = self::TOOLS[ (string) $name ] ?? '';
		if ( '' === $what || ! is_array( $card ) || ! is_array( $input ) ) {
			return $card;
		}
		$state = self::state( $what );
		if ( null === $state ) {
			return $card;
		}
		$ops   = self::ops( $what, $input, $state );
		$words  = array();
		$broken = false;
		foreach ( $ops as $op ) {
			if ( 'create' === $op[0] || '' === $op[1] ) {
				continue;
			}
			if ( 'tags' === $what ) {
				continue;
			}
			$uses    = self::uses( $op[1], $what );
			$change  = 'variables' === $what && 'update' === $op[0] ? self::change_words( $op, $state ) : '';
			$words[] = '«' . Digitalisimo_AI_Assistant_Tools::clip( $op[2], 40 ) . '»: ' . ( '' !== $change ? $change . ' (' . self::uses_words( $uses ) . ')' : self::uses_words( $uses ) );
			if ( 'delete' === $op[0] && $uses['by'] ) {
				$broken = true;
			}
		}
		$words = array_values( array_filter( $words ) );
		if ( $words ) {
			$more         = count( $words ) - 5;
			$card['text'] = rtrim( (string) $card['text'], '. ' ) . '. ' . implode( '; ', array_slice( $words, 0, 5 ) ) . ( $more > 0 ? '; y otros ' . $more : '' );
		} elseif ( 'tags' === $what ) {
			$card['text'] = rtrim( (string) $card['text'], '. ' ) . '. Es el estilo de fábrica de todo el sitio: cambia en cada página que no tenga el suyo propio';
		}
		$lost         = self::loses( $what, $ops );
		$card['undo'] = ! $lost;
		if ( $lost ) {
			$card['final'] = 'Al quitarlo se quita también de las páginas que lo usan, y eso no se puede deshacer.';
		}
		if ( $broken ) {
			$card['final'] = trim( ( $card['final'] ?? '' ) . ' Las clases y los estilos que la llevan se quedan sin ese valor en todas sus páginas.' );
		}
		$card['server_input'] = array( self::SEAL => self::hash( $state ) );
		return $card;
	}

	public static function wrap( $args, $name = '' ) {
		$what = self::TOOLS[ (string) $name ] ?? '';
		if ( '' === $what || ! is_array( $args ) || ! is_callable( $args['execute_callback'] ?? null ) ) {
			return $args;
		}
		$inner = $args['execute_callback'];
		if ( isset( $args['output_schema']['properties'] ) && is_array( $args['output_schema']['properties'] ) ) {
			$args['output_schema']['properties']['change_id'] = array( 'type' => 'string', 'description' => 'Undo it with digitalisimo-ia/builder-design, action undo.' );
			$args['output_schema']['properties']['nota']      = array( 'type' => 'string' );
		}
		$args['execute_callback'] = static function ( ...$params ) use ( $inner, $what, $name ) {
			$input = is_array( $params[0] ?? null ) ? $params[0] : array();
			$seal  = is_string( $input[ self::SEAL ] ?? null ) ? $input[ self::SEAL ] : '';
			unset( $input[ self::SEAL ] );
			$params[0] = $input;
			$key       = Digitalisimo_AI_Change_Tool::take_lock( 'globales_diseno', 120 );
			if ( false === $key ) {
				return new WP_Error( 'digitalisimo_ia_builder_globals_busy', 'Hay otro cambio en curso en los estilos del sitio. No hice nada: inténtalo en un momento.', array( 'status' => 423 ) );
			}
			try {
				Digitalisimo_AI_Change_Tool::reread_post( self::kit_id() );
				$was = self::state( $what );
				if ( '' !== $seal && ! hash_equals( self::hash( $was ), $seal ) ) {
					return new WP_Error( 'digitalisimo_ia_builder_globals_changed', 'Los estilos del sitio cambiaron después de mostrarse este cambio: no hice nada. Vuelve a proponerlo para que la persona vea lo que hay ahora.', array( 'status' => 412 ) );
				}
				$ops  = self::ops( $what, $input, $was );
				$keep = null !== $was && ! self::loses( $what, $ops ) && strlen( (string) wp_json_encode( $was ) ) < 4 * Digitalisimo_AI_Builder_Design::COPY_MAX;
				$id   = '';
				if ( $keep ) {
					$id = Digitalisimo_AI_Builder_Design::log( array( 'kind' => 'globals', 'what' => $what, 'doc' => self::kit_id(), 'id_kit' => self::kit_id(), 'was' => self::part( $what, $was, $ops ), 'names' => array_slice( array_values( array_unique( array_filter( array_column( $ops, 2 ) ) ) ), 0, 8 ), 'pending' => 1 ) );
				}
				$result = call_user_func_array( $inner, $params );
				$now    = self::state( $what );
				if ( '' !== $id ) {
					if ( self::hash( $now ) === self::hash( $was ) ) {
						Digitalisimo_AI_Builder_Design::log_done( $id, null ); // No cambió nada.
						$id = '';
					} else {
						// En una creación el id lo pone el constructor: lo tocado se sabe al comparar.
						$ids = self::touched( $what, $was, $now );
						Digitalisimo_AI_Builder_Design::log_done( $id, array( 'pending' => 0, 'ids' => $ids, 'was' => self::part( $what, $was, array(), $ids ), 'now' => self::hash( self::part( $what, $now, array(), $ids ) ) ) );
					}
				}
				if ( is_array( $result ) && '' !== $id ) {
					$result['change_id'] = $id;
					$result['nota']      = 'Se puede deshacer con digitalisimo-ia/builder-design, action undo y este change_id.';
				}
				return $result;
			} finally {
				Digitalisimo_AI_Change_Tool::free_lock( $key );
			}
		};
		return $args;
	}

	/** Los estilos que entran, salen o cambian entre dos estados. @return string[] */
	private static function touched( $what, $was, $now ) {
		$a   = 'variables' === $what ? (array) ( json_decode( (string) $was['raw'], true )['data'] ?? array() ) : (array) $was['items'];
		$b   = 'variables' === $what ? (array) ( json_decode( (string) $now['raw'], true )['data'] ?? array() ) : (array) $now['items'];
		$out = array();
		foreach ( array_unique( array_merge( array_keys( $a ), array_keys( $b ) ) ) as $id ) {
			if ( wp_json_encode( $a[ $id ] ?? null ) !== wp_json_encode( $b[ $id ] ?? null ) ) {
				$out[] = (string) $id;
			}
		}
		return $out;
	}

	/** De un estado, sólo lo que hace falta para regresar esos estilos (y el orden de las clases). */
	private static function part( $what, $state, array $ops, $ids = null ) {
		$ids = null === $ids ? array_filter( array_column( $ops, 1 ), 'strlen' ) : $ids;
		$all = 'variables' === $what ? (array) ( json_decode( (string) $state['raw'], true )['data'] ?? array() ) : (array) $state['items'];
		return array( 'items' => array_intersect_key( $all, array_flip( $ids ) ) ) + ( 'classes' === $what ? array( 'order' => $state['order'] ) : array() );
	}

	/* ---------------- Deshacer (desde builder-design) ---------------- */

	public static function undo_check( array $entry, $late ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'digitalisimo_ia_builder_design_forbidden', 'Los estilos generales sólo los cambia quien administra el sitio.', array( 'status' => 403 ) );
		}
		if ( self::kit_id() !== (int) $entry['id_kit'] ) {
			return $late;
		}
		$now = self::state( $entry['what'] );
		if ( null === $now || ! empty( $entry['pending'] ) || self::hash( self::part( $entry['what'], $now, array(), (array) $entry['ids'] ) ) !== (string) $entry['now'] ) {
			return $late;
		}
		// Un estilo que se creó y alguna página ya usa: quitarlo la descompondría.
		foreach ( array_diff( (array) $entry['ids'], array_map( 'strval', array_keys( (array) $entry['was']['items'] ) ) ) as $id ) {
			$uses = 'tags' !== $entry['what'] ? self::uses( $id, $entry['what'] ) : array( 'count' => 0, 'by' => array() );
			if ( $uses['count'] || $uses['by'] ) {
				return new WP_Error( 'digitalisimo_ia_builder_design_in_use', 'Ese estilo se creó con ese cambio y ya se usa (' . self::uses_words( $uses ) . '): no lo quito para no descomponerlo.', array( 'status' => 409 ) );
			}
		}
		return array( 'state' => self::hash( $now ) );
	}

	public static function apply_undo( array $plan ) {
		$entry = $plan['entry'];
		$what  = (string) $entry['what'];
		$was   = (array) $entry['was'];
		$ids   = (array) $entry['ids'];
		$fail  = new WP_Error( 'digitalisimo_ia_builder_design_save_failed', 'No pude dejar esos estilos como estaban: revísalos antes de repetir. La copia sigue guardada.', array( 'status' => 500 ) );
		try {
			if ( 'variables' === $what ) {
				$kit  = self::kit_id();
				$data = json_decode( (string) self::state( $what )['raw'], true );
				$data = is_array( $data ) ? $data : array();
				foreach ( $ids as $id ) {
					unset( $data['data'][ $id ] );
				}
				$data['data'] = (object) ( (array) ( $data['data'] ?? array() ) + (array) $was['items'] );
				// La marca de versión sube: un editor abierto sabe que cambió y vuelve a leer.
				$data['watermark'] = (int) ( $data['watermark'] ?? 0 ) + 1;
				update_post_meta( $kit, self::VARS, wp_slash( (string) wp_json_encode( $data ) ) );
			} elseif ( 'classes' === $what ) {
				$now   = self::state( $what );
				$have  = array_map( 'strval', array_keys( $now['items'] ) );
				$back  = (array) $was['items'];
				$order = array_values( array_unique( array_merge( array_values( array_intersect( (array) $was['order'], array_merge( array_diff( $have, $ids ), array_keys( $back ) ) ) ), array_diff( $have, $ids ) ) ) );
				call_user_func( array( self::REPO, 'make' ) )->apply_changes( $back, array( 'added' => array_values( array_diff( array_keys( $back ), $have ) ), 'modified' => array_values( array_intersect( array_keys( $back ), $have ) ), 'deleted' => array_values( array_diff( array_intersect( $ids, $have ), array_keys( $back ) ) ), 'order' => $order !== $now['order'] ), $order );
			} else {
				$repo = call_user_func( array( self::TAGS, 'make' ) );
				foreach ( $ids as $tag ) {
					if ( isset( $was['items'][ $tag ] ) ) {
						$repo->put( $tag, (array) $was['items'][ $tag ] );
					} else {
						$repo->delete( $tag );
					}
				}
			}
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		} catch ( \Throwable $e ) {
			return $fail;
		}
		Digitalisimo_AI_Change_Tool::reread_post( self::kit_id() );
		$now = self::state( $what );
		return null !== $now && wp_json_encode( self::part( $what, $now, array(), $ids )['items'] ) === wp_json_encode( (array) $was['items'] ) ? array( 'ok' => true, 'nota' => 'Esos estilos quedaron como estaban antes de ese cambio.' ) : $fail;
	}

	public static function undo_card( array $plan ) {
		$names = array_map( function ( $n ) { return '«' . Digitalisimo_AI_Assistant_Tools::clip( (string) $n, 40 ) . '»'; }, (array) ( $plan['entry']['names'] ?? array() ) );
		return array( 'text' => 'Voy a dejar los estilos generales de tu sitio como estaban antes de ese cambio' . ( $names ? ' (' . implode( ', ', $names ) . ')' : '' ) . '. Se notará en todas las páginas que los usan.', 'undo' => false );
	}
}
