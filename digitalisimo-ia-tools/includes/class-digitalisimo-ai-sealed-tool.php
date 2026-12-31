<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-digitalisimo-ai-change-tool.php';
require_once __DIR__ . '/class-digitalisimo-ai-content-secrets.php';
require_once __DIR__ . '/class-digitalisimo-ai-content-parts.php';

/**
 * Lo que hace seguras a las herramientas que cambian contenido, menús, widgets y categorías (sobre
 * Digitalisimo_AI_Change_Tool):
 *
 * - La tarjeta va sellada: guarda en `server_input` la huella de su plan y de lo que hay hoy (seal_state()); al
 *   confirmar se vuelve a armar y, si la huella es otra, no se escribe.
 * - Un candado por objeto (locks()): dos cambios al mismo contenido, archivo, menú o área a la vez se estorbarían y
 *   sus copias para deshacer guardarían lo del otro a medias. El que llega segundo no escribe y lo dice. Con el
 *   candado puesto se vuelve a leer de la base y se rehace el plan.
 * - Deshacer a medias no cuenta como deshecho: apply_undo() devuelve un error y la copia sigue ahí.
 * - «Ya está así» no es una falla: el plan trae `nothing` y la llamada corre como lectura.
 * - Ninguna respuesta ni tarjeta lleva una clave a la vista (Digitalisimo_AI_Content_Secrets).
 */
abstract class Digitalisimo_AI_Sealed_Tool extends Digitalisimo_AI_Change_Tool {
	const CHANGED = 'Desde que te mostré este cambio, algo de lo que decía la tarjeta cambió en tu sitio. No hice nada: pídelo otra vez para ver la tarjeta de nuevo.';
	const BUSY    = 'En este momento se está haciendo otro cambio en eso mismo. No hice nada: inténtalo otra vez en un momento. Si se quedó a medias, se libera solo en unos cinco minutos.';
	/** Lo más que dura un cambio con su candado, en segundos. */
	const HOLD = 300;

	/** Los objetos que toca un plan (`post|12`, `option|sidebars_widgets`…): uno por candado. @return string[] */
	protected static function locks( array $plan ) {
		return array();
	}

	/** Lo que hay hoy de lo que toca el plan, si el plan no lo trae ya: entra en la huella. */
	protected static function seal_state( array $plan ) {
		return null;
	}

	/** La próxima lectura de lo que toca el plan sale de la base (con el candado ya puesto). */
	protected static function refresh( array $plan ) {
		foreach ( static::locks( $plan ) as $name ) {
			list( $kind, $id ) = array_pad( explode( '|', $name, 2 ), 2, '' );
			if ( 'post' === $kind && function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( (int) $id, 'posts' );
				wp_cache_delete( (int) $id, 'post_meta' );
			} elseif ( 'doc' === $kind ) {
				self::reread_post( $id );
			} elseif ( 'option' === $kind ) {
				self::reread( $id );
			}
		}
		self::reread( static::CHANGES );
	}

	public static function permission( $input = null ) {
		return parent::permission( self::unsealed( $input ) );
	}

	private static function plan_of( array $input ) {
		return 'undo' === (string) ( $input['action'] ?? '' ) ? static::undo_plan( $input ) : static::plan( $input );
	}

	public static function execute( $input = null ) {
		$seal   = is_array( $input ) && is_string( $input['seal'] ?? null ) ? $input['seal'] : '';
		$input  = self::unsealed( $input );
		$action = (string) ( $input['action'] ?? '' );
		if ( in_array( $action, static::READS, true ) || ! in_array( $action, static::ACTIONS, true ) ) {
			return self::open( parent::execute( $input ) );
		}
		$plan = self::plan_of( $input );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		if ( isset( $plan['nothing'] ) ) {
			return self::same( $plan );
		}
		$print = self::print_of( $plan );
		if ( '' !== $seal && ! hash_equals( $print, $seal ) ) {
			return self::error( 'changed', self::CHANGED, 412 );
		}
		$held = array();
		try {
			foreach ( array_unique( static::locks( $plan ) ) as $name ) {
				// `doc|12`: una página del constructor. Su candado es el de page-widgets, classic-content y dynamic-list.
				$key = self::take_lock( 0 === strpos( $name, 'doc|' ) ? 'cc_' . (int) substr( $name, 4 ) : 'obj_' . substr( md5( $name ), 0, 16 ), static::HOLD );
				if ( false === $key ) {
					return self::error( 'busy', self::BUSY, 423 );
				}
				$held[] = $key;
			}
			// Con el candado puesto: lo que se leyó antes de tenerlo pudo cambiar.
			static::refresh( $plan );
			$plan = self::plan_of( $input );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			if ( isset( $plan['nothing'] ) ) {
				return self::same( $plan );
			}
			if ( ! hash_equals( $print, self::print_of( $plan ) ) ) {
				return self::error( 'changed', self::CHANGED, 412 );
			}
			if ( 'undo' !== $action ) {
				return self::open( static::apply( $plan ) );
			}
			$done = static::apply_undo( $plan );
			if ( ! is_wp_error( $done ) ) {
				self::mark_undone( (string) $plan['entry']['id'] );
			}
			return self::open( $done );
		} finally {
			array_map( array( __CLASS__, 'free_lock' ), $held );
		}
	}

	private static function same( array $plan ) {
		return array( 'ok' => true, 'sin_cambios' => true, 'mensaje' => $plan['nothing'] . ' No se cambió nada.' );
	}

	/** Lo que sale hacia el modelo o el MCP, con lo que tenga forma de clave tapado. */
	private static function open( $result ) {
		return is_array( $result ) ? Digitalisimo_AI_Content_Secrets::filter( $result, '', false ) : $result;
	}

	/** La tarjeta de la herramienta, con la huella de su plan para comprobarla al confirmar. */
	public static function card_filter( $card, $name = '', $input = array() ) {
		if ( static::NAME !== (string) $name ) {
			return $card;
		}
		$input = self::unsealed( $input );
		$mine  = parent::card_filter( null, $name, $input );
		if ( ! is_array( $mine ) ) {
			return $card;
		}
		try {
			$plan = self::plan_of( $input );
		} catch ( \Throwable $e ) {
			$plan = null;
		}
		// También lo que pide casilla (que además va atado a su plan por Digitalisimo_AI_Confirm): si al confirmar el
		// cambio ya no pidiera casilla, Confirm lo dejaría pasar sin comparar; esta huella no.
		if ( is_array( $plan ) ) {
			$mine['server_input'] = array_merge( isset( $mine['server_input'] ) && is_array( $mine['server_input'] ) ? $mine['server_input'] : array(), array( 'seal' => self::print_of( $plan ) ) );
		}
		$mine = self::code_card( $mine, $input, $name );
		if ( is_array( $plan ) && isset( $plan['entry'] ) && empty( $mine['ack'] ) ) {
			$back = self::code_back( $plan );
			if ( $back ) {
				$mine['text']      = (string) ( $mine['text'] ?? '' ) . ' Con eso vuelve el código ' . self::join( array_slice( $back, 0, 4 ) ) . '.' . self::NEW_CODE;
				$mine['ack']       = true;
				$mine['ack_label'] = 'Sí, quiero que ese código vuelva.';
			}
		}
		if ( isset( $mine['text'] ) ) {
			$mine['text'] = Digitalisimo_AI_Content_Secrets::text( $mine['text'] );
		}
		return $mine;
	}

	/** Lo que hay hoy y lo que volvería al deshacer ese plan, para saber si regresa código. @return array{0:mixed,1:mixed} */
	protected static function returned( array $plan ) {
		return array( '', '' );
	}

	/** El código que vuelve al deshacer y que hoy no está. @return string[] */
	private static function code_back( array $plan ) {
		$text = function ( $value ) {
			$out   = '';
			$value = array( $value );
			array_walk_recursive( $value, function ( $one ) use ( &$out ) { $out .= is_string( $one ) ? "\n" . $one : ''; } );
			return $out;
		};
		list( $now, $back ) = static::returned( $plan );
		return Digitalisimo_AI_Content_Parts::code( $text( $now ), $text( $back ) );
	}

	const NEW_CODE   = ' Ese código se ejecutará en el equipo de quien vea esa parte de tu sitio: acéptalo sólo si sabes de dónde viene.';
	const CODE_TEXT  = ' Lleva código que se ejecutará en el equipo de quien vea esa parte de tu sitio: acéptalo sólo si sabes de dónde viene.';
	const CODE_LABEL = 'Sí, quiero poner este código en mi sitio.';

	/**
	 * Si lo que se va a guardar lleva código de verdad (Digitalisimo_AI_Content_Parts::runs()), pide la casilla: el aviso
	 * solo no detiene a nadie, y por el MCP sin casilla no hay segundo paso. No basta con que wp_kses_post() lo cambie:
	 * también cambia fotos y enlaces normales, y una casilla que sale por todo se acepta sin leer.
	 */
	public static function code_card( array $card, array $input, $name ) {
		unset( $input['action'], $input['seal'] );
		if ( ! empty( $card['ack'] ) || ! Digitalisimo_AI_Content_Parts::runs( $input ) ) {
			return $card;
		}
		$card['text']      = (string) ( $card['text'] ?? '' ) . self::CODE_TEXT;
		$card['ack']       = true;
		$card['ack_label'] = self::CODE_LABEL;
		return $card;
	}

	/** «Ya está así» corre como lectura: ni tarjeta ni cambio. */
	public static function kind_filter( $kind, $name = '', $input = array() ) {
		$kind = parent::kind_filter( $kind, $name, $input );
		if ( static::NAME !== (string) $name || 'read' === $kind || ! is_array( $input ) ) {
			return $kind;
		}
		$action = is_string( $input['action'] ?? null ) ? $input['action'] : '';
		if ( 'undo' === $action || ! in_array( $action, static::ACTIONS, true ) ) {
			return $kind;
		}
		try {
			$plan = static::plan( self::unsealed( $input ) );
		} catch ( \Throwable $e ) {
			return $kind;
		}
		return is_array( $plan ) && isset( $plan['nothing'] ) ? 'read' : $kind;
	}

	protected static function nothing( $message ) {
		return array( 'nothing' => (string) $message );
	}

	private static function unsealed( $input ) {
		$input = is_array( $input ) ? $input : array();
		unset( $input['seal'] );
		return $input;
	}

	/** La huella de un plan: de cada objeto, sólo quién es; lo demás, tal cual (lo que hay hoy va en el plan). */
	protected static function print_of( array $plan ) {
		return self::fingerprint_of( static::NAME, array( $plan, static::seal_state( $plan ) ) );
	}

	/** La huella de cualquier dato, atada a la herramienta y a la persona (también la usa `post-terms`). */
	public static function fingerprint_of( $name, $value ) {
		$value = self::reduce( $value );
		$json  = wp_json_encode( $value );
		return hash( 'sha256', $name . '|' . (int) get_current_user_id() . '|' . ( is_string( $json ) && '' !== $json ? $json : serialize( $value ) ) );
	}

	private static function reduce( $value, $depth = 0 ) {
		if ( is_wp_error( $value ) ) {
			return array( 'error' => (string) $value->get_error_code() );
		}
		if ( is_object( $value ) ) {
			foreach ( array( 'ID', 'term_id', 'id', 'name' ) as $key ) {
				if ( isset( $value->$key ) && is_scalar( $value->$key ) ) {
					return $key . ':' . $value->$key;
				}
			}
			return 'objeto';
		}
		if ( is_array( $value ) ) {
			if ( $depth >= 9 ) {
				return md5( serialize( $value ) );
			}
			$out = array();
			foreach ( $value as $key => $item ) {
				$out[ $key ] = self::reduce( $item, $depth + 1 );
			}
			return $out;
		}
		return is_scalar( $value ) || null === $value ? $value : 'otro';
	}
}
