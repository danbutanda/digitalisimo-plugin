<?php
defined( 'ABSPATH' ) || exit;

/**
 * Lo común de las herramientas del Asistente que cambian una parte del sitio con su tarjeta en llano y su deshacer
 * (pedido del dueño del 2026-12-04: «el Asistente debe poder hacer todo» y preguntar antes en lenguaje claro, sobre todo
 * cuando algo es sensible; vale en todos los sitios, sin interruptores). Mismo modelo que Digitalisimo_AI_Post_Terms:
 *
 * - Una Ability del MCP del sitio por herramienta (`static::NAME`), con `action`.
 * - Las acciones de `static::READS` sólo leen (sin tarjeta); las demás arman su plan ANTES de escribir, también en el
 *   permiso de la Ability: lo que no existe, lo que coincide con varios o un permiso que falta sale como error sin
 *   tarjeta y sin tocar nada, y el Asistente pregunta cuál.
 * - La frase de la tarjeta entra por el filtro `digitalisimo_ai_assistant_card` (card()), sin números internos ni
 *   nombres técnicos; la clase de cada acción, por `digitalisimo_ai_assistant_tool_kind` (las de `static::DESTRUCTIVE`
 *   son «cambio importante»; las demás, un cambio con tarjeta).
 * - `undo` deshace un cambio de la herramienta (`change_id`, o el último de la persona) si nadie lo cambió después; el
 *   registro (`static::CHANGES`, sin carga automática) se queda 30 días.
 *
 * Toda la guía para el modelo va en la descripción de cada herramienta, no en las instrucciones del Asistente (están
 * en el tope de precio de tests/ia-assistant-contexto.php, C6).
 */
abstract class Digitalisimo_AI_Change_Tool {
	const DAYS = 30;
	const MAX  = 40;
	/** Cada herramienta pone los suyos: nombre, registro, prefijo de errores, acciones y qué cambia (en llano). */
	const NAME        = '';
	const CHANGES     = '';
	const ERR         = 'digitalisimo_ia_change_';
	const ACTIONS     = array();
	const READS       = array();
	const DESTRUCTIVE = array();
	const WHAT        = 'esto';

	/** @var array<string,bool> Clases con sus filtros ya puestos. */
	private static $hooked = array();

	/** Los filtros de la tarjeta y de la clase de cada acción (una vez por clase; también en cada petición). */
	public static function hooks() {
		$class = static::class;
		if ( ! empty( self::$hooked[ $class ] ) || ! function_exists( 'add_filter' ) ) {
			return;
		}
		self::$hooked[ $class ] = true;
		add_filter( 'digitalisimo_ai_assistant_card', array( $class, 'card_filter' ), 10, 3 );
		add_filter( 'digitalisimo_ai_assistant_tool_kind', array( $class, 'kind_filter' ), 10, 3 );
	}

	public static function register() {
		static::hooks();
		if ( ! function_exists( 'wp_register_ability' ) || ( function_exists( 'wp_has_ability' ) && wp_has_ability( static::NAME ) ) ) {
			return;
		}
		wp_register_ability( static::NAME, static::outer( Digitalisimo_AI_Confirm::wrap( static::NAME, static::definition() ) ) );
	}

	/** Lo que una herramienta ponga por fuera del segundo paso. */
	protected static function outer( array $definition ) {
		return $definition;
	}

	/** La definición de la Ability (etiqueta, descripción con la guía para el modelo, esquema, anotaciones). */
	abstract public static function definition();

	/** ¿Puede esta persona usar esa acción? true, false o el error que lo dice en llano. */
	abstract protected static function can( $action, array $input );

	/** Lo que devuelve una acción de lectura. */
	abstract protected static function read( $action, array $input );

	/** @return array|WP_Error El plan de un cambio, sin escribir nada. */
	abstract public static function plan( array $input );

	/** Aplica un plan; devuelve lo hecho (con `change_id`) o el error. */
	abstract protected static function apply( array $plan );

	/** @return array|WP_Error Lo que falta para deshacer una entrada del registro, o por qué no se puede. */
	abstract protected static function undo_check( array $entry );

	/** Deshace con lo que devolvió undo_check(). */
	abstract protected static function apply_undo( array $plan );

	/** @return array|null La tarjeta (`text`, `undo`, `ack`…) de un cambio, o null (la genérica). */
	abstract public static function card( array $input );

	/** @return array|null La tarjeta de un deshacer. */
	abstract protected static function undo_card( array $plan );

	public static function permission( $input = null ) {
		if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
			return false;
		}
		$input  = is_array( $input ) ? $input : array();
		$action = (string) ( $input['action'] ?? '' );
		$can    = static::can( $action, $input );
		if ( true !== $can ) {
			return $can;
		}
		if ( in_array( $action, static::READS, true ) ) {
			return true;
		}
		if ( ! in_array( $action, static::ACTIONS, true ) ) {
			return self::error( 'action', 'Esa acción no existe: usa ' . self::join( static::ACTIONS, ' o ' ) . '.' );
		}
		$plan = 'undo' === $action ? static::undo_plan( $input ) : static::plan( $input );
		return is_wp_error( $plan ) ? $plan : true;
	}

	public static function execute( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
		$action = (string) ( $input['action'] ?? '' );
		if ( in_array( $action, static::READS, true ) ) {
			return static::read( $action, $input );
		}
		if ( ! in_array( $action, static::ACTIONS, true ) ) {
			return self::error( 'action', 'Esa acción no existe: usa ' . self::join( static::ACTIONS, ' o ' ) . '.' );
		}
		if ( 'undo' === $action ) {
			$plan = static::undo_plan( $input );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			$done = static::apply_undo( $plan );
			if ( ! is_wp_error( $done ) ) {
				self::mark_undone( (string) $plan['entry']['id'] );
			}
			return $done;
		}
		$plan = static::plan( $input );
		return is_wp_error( $plan ) ? $plan : static::apply( $plan );
	}

	/** La frase en llano de la tarjeta (filtro `digitalisimo_ai_assistant_card`). */
	public static function card_filter( $card, $name = '', $input = array() ) {
		if ( static::NAME !== (string) $name ) {
			return $card;
		}
		$input = is_array( $input ) ? $input : array();
		try {
			if ( 'undo' === (string) ( $input['action'] ?? '' ) ) {
				$plan = static::undo_plan( $input );
				$mine = is_wp_error( $plan ) ? null : static::undo_card( $plan );
			} else {
				$mine = static::card( $input );
			}
		} catch ( \Throwable $e ) {
			$mine = null;
		}
		return is_array( $mine ) ? $mine : $card;
	}

	/** Lectura, cambio con tarjeta o cambio importante, acción por acción (filtro `digitalisimo_ai_assistant_tool_kind`). */
	public static function kind_filter( $kind, $name = '', $input = array() ) {
		if ( static::NAME !== (string) $name ) {
			return $kind;
		}
		$action = is_array( $input ) && is_string( $input['action'] ?? null ) ? $input['action'] : '';
		if ( in_array( $action, static::READS, true ) ) {
			return 'read';
		}
		if ( ! in_array( $action, static::ACTIONS, true ) ) {
			return 'destructive';
		}
		return in_array( $action, static::DESTRUCTIVE, true ) ? 'destructive' : 'write';
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer y registro de cambios.                                      */
	/* ------------------------------------------------------------------ */

	public static function undo_plan( array $input ) {
		$id    = trim( (string) ( $input['change_id'] ?? '' ) );
		$entry = '' !== $id ? self::get( $id ) : self::last_change( (int) get_current_user_id() );
		if ( ! $entry ) {
			return self::error( 'no_change', '' !== $id ? 'No encontré ese cambio para deshacerlo (se guardan los de los últimos ' . self::DAYS . ' días).' : 'No encontré ningún cambio tuyo de ' . static::WHAT . ' para deshacer.' );
		}
		if ( ! empty( $entry['undone'] ) ) {
			return self::error( 'already_undone', 'Ese cambio ya se deshizo.' );
		}
		$plan = static::undo_check( $entry );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$plan['entry'] = $entry;
		return $plan;
	}

	public static function entries() {
		$rows   = get_option( static::CHANGES, array() );
		$cutoff = time() - self::DAYS * DAY_IN_SECONDS;
		return array_values(
			array_filter(
				is_array( $rows ) ? $rows : array(),
				function ( $row ) use ( $cutoff ) {
					return is_array( $row ) && isset( $row['id'] ) && (int) ( $row['time'] ?? 0 ) >= $cutoff;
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
			if ( (int) ( $row['user'] ?? 0 ) === (int) $user && empty( $row['undone'] ) && static::took_effect( $row ) ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * ¿Ese cambio llegó a hacerse? La copia para deshacer se guarda antes de escribir: si el proceso murió en medio, queda
	 * anotado uno que no fue, y «deshaz lo último» no puede quedarse en él. Cada herramienta lo sabe de lo suyo.
	 */
	protected static function took_effect( array $entry ) {
		return true;
	}

	/** Guarda un cambio hecho y devuelve su identificador. */
	protected static function add( array $entry ) {
		$entry = array_merge( array( 'id' => self::new_id(), 'time' => time(), 'user' => (int) get_current_user_id(), 'undone' => 0 ), $entry );
		self::rewrite(
			function ( array $rows ) use ( $entry ) {
				$rows[] = $entry;
				return array_slice( $rows, - static::MAX );
			}
		);
		return (string) $entry['id'];
	}

	/**
	 * Completa una entrada ya guardada (la copia para deshacer se guarda ANTES de escribir; lo que sólo se sabe después,
	 * como la huella de cómo quedó, se agrega aquí).
	 */
	protected static function update_entry( $id, array $fields ) {
		self::rewrite(
			function ( array $rows ) use ( $id, $fields ) {
				foreach ( $rows as $i => $row ) {
					if ( (string) $row['id'] === (string) $id ) {
						$rows[ $i ] = array_merge( $row, $fields );
					}
				}
				return $rows;
			}
		);
	}

	/** Quita una entrada cuyo cambio no llegó a escribir nada. */
	protected static function drop( $id ) {
		self::rewrite(
			function ( array $rows ) use ( $id ) {
				return array_values( array_filter( $rows, function ( $row ) use ( $id ) { return (string) $row['id'] !== (string) $id; } ) );
			}
		);
	}

	protected static function mark_undone( $id ) {
		self::update_entry( $id, array( 'undone' => time() ) );
	}

	/**
	 * Cambia el registro, que es una sola opción para todos: con su candado y leyéndolo de la base en ese momento. Sin
	 * esto, dos cambios a la vez se pisaban y el que se perdía ya no se podía deshacer.
	 *
	 * @param callable $change Recibe las entradas de ahora y devuelve las que se guardan.
	 */
	private static function rewrite( callable $change ) {
		// Un cambio escribe el registro dos veces: lo que se espera es para toda la petición, no 12 segundos cada una. El candado
		// de quien murió con él puesto vence a los 10.
		$from          = microtime( true );
		$key           = self::take_lock( 'reg_' . substr( md5( static::CHANGES ), 0, 12 ), 10, max( 0, (float) apply_filters( 'digitalisimo_ai_registry_wait', 12 ) - self::$waited ) );
		self::$waited += microtime( true ) - $from;
		self::reread( static::CHANGES );
		update_option( static::CHANGES, $change( self::entries() ), false );
		self::free_lock( $key );
	}

	/** @var float Segundos que esta petición ya esperó por el registro. */
	private static $waited = 0.0;

	/** Quita del registro lo vencido, con su candado y releyéndolo. @return int Los cambios que quedan. */
	public static function prune() {
		$key = self::take_lock( 'reg_' . substr( md5( static::CHANGES ), 0, 12 ), 10 );
		if ( false === $key ) {
			return count( self::entries() ); // Otro proceso lo está escribiendo: la siguiente limpieza lo atiende.
		}
		self::reread( static::CHANGES );
		$had  = get_option( static::CHANGES, null );
		$rows = self::entries();
		if ( null !== $had && ! $rows ) {
			delete_option( static::CHANGES );
		} elseif ( null !== $had && count( $rows ) !== ( is_array( $had ) ? count( $had ) : -1 ) ) {
			update_option( static::CHANGES, $rows, false );
		}
		self::free_lock( $key );
		return count( $rows );
	}

	/**
	 * La próxima lectura de una página sale de la base: la página, sus autoguardados y lo que el constructor ya tenía
	 * abierto de ella. Se llama con el candado puesto: lo que esta petición leyó antes de tenerlo pudo cambiar, y volver a
	 * guardarlo borraba lo de otro.
	 */
	public static function reread_post( $post_id ) {
		$post_id = (int) $post_id;
		$ids     = array( $post_id );
		if ( isset( $GLOBALS['wpdb'] ) && method_exists( $GLOBALS['wpdb'], 'get_col' ) && method_exists( $GLOBALS['wpdb'], 'esc_like' ) ) {
			$db  = $GLOBALS['wpdb'];
			$ids = array_merge( $ids, array_map( 'intval', (array) $db->get_col( $db->prepare( "SELECT ID FROM {$db->posts} WHERE post_parent = %d AND post_type = 'revision' AND post_name LIKE %s", $post_id, $db->esc_like( $post_id . '-autosave' ) . '%' ) ) ) ); // phpcs:ignore WordPress.DB
		}
		if ( function_exists( 'wp_cache_delete' ) ) {
			foreach ( $ids as $id ) {
				wp_cache_delete( $id, 'posts' );
				wp_cache_delete( $id, 'post_meta' );
			}
		}
		$plugin = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance : null;
		if ( $plugin && isset( $plugin->documents ) && is_object( $plugin->documents ) && method_exists( $plugin->documents, 'get' ) ) {
			$plugin->documents->get( $post_id, false );
		}
	}

	/** En el autoguardado: la huella del diseño de la página sobre el que se hizo, y la del suyo como lo dejó esta herramienta. */
	const BASE_META = '_digitalisimo_ai_base';

	protected static function own_autosave( $post_id ) {
		$auto = function_exists( 'wp_get_post_autosave' ) ? wp_get_post_autosave( (int) $post_id, get_current_user_id() ) : false;
		return $auto ? $auto : null;
	}

	/**
	 * ¿Sobre qué diseño de la página se hizo ese autoguardado? '' si no se sabe: lo hizo otra herramienta, o ésta y después
	 * otra lo volvió a escribir (WordPress reutiliza el mismo autoguardado de cada persona).
	 */
	public static function base_of( $autosave_id ) {
		$mark = function_exists( 'get_metadata' ) ? get_metadata( 'post', (int) $autosave_id, self::BASE_META, true ) : '';
		return is_array( $mark ) && (string) ( $mark['suyo'] ?? '' ) === self::design_of( $autosave_id ) ? (string) ( $mark['base'] ?? '' ) : '';
	}

	/** ¿Ese autoguardado es de un diseño que la página ya no tiene? */
	public static function is_outdated( $autosave_id, $post_id ) {
		$base = self::base_of( $autosave_id );
		return '' !== $base && self::design_of( $post_id ) !== $base;
	}

	/**
	 * El autoguardado de esta persona con cambios confirmados que el constructor no ve, o 0. El constructor sólo reconoce uno
	 * MÁS NUEVO que la página, y cambiar el título, la contraseña o el autor la hace más nueva. Vale si se hizo sobre el
	 * diseño que la página tiene ahora. Nunca se le cambia la fecha para que lo vea: con otra persona guardando a la vez, lo
	 * viejo tapaba su rediseño.
	 */
	public static function hidden_pending( $post_id ) {
		$post_id = (int) $post_id;
		$auto    = $post_id > 0 ? self::own_autosave( $post_id ) : null;
		$page    = $auto ? get_post( $post_id ) : null;
		if ( ! $page || (string) $auto->post_modified_gmt > (string) $page->post_modified_gmt ) {
			return 0;
		}
		$base = self::base_of( $auto->ID );
		return '' !== $base && self::design_of( $post_id ) === $base && self::design_of( $auto->ID ) !== $base ? (int) $auto->ID : 0;
	}

	/** El autoguardado de esta persona, si se hizo sobre otro diseño de la página, pasa a ser una revisión más. */
	protected static function shelve_old_design( $post_id ) {
		self::reread_post( $post_id );
		$auto = self::own_autosave( $post_id );
		if ( ! $auto || ! self::is_outdated( $auto->ID, $post_id ) || ! isset( $GLOBALS['wpdb'] ) ) {
			return false;
		}
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_name' => (int) $post_id . '-revision-v1' ), array( 'ID' => (int) $auto->ID ) ); // phpcs:ignore WordPress.DB
		self::reread_post( $post_id );
		clean_post_cache( (int) $auto->ID );
		return true;
	}

	/**
	 * Antes de que otra herramienta guarde con el constructor en el autoguardado de esta persona: lo hecho sobre un diseño que
	 * la página ya no tiene pasa al historial (WordPress reutiliza el mismo autoguardado y lo borraría). Devuelve, para
	 * `after_draft()`, sobre qué diseño queda lo que se va a guardar ('' si no se sabe, porque se suma a algo sin huella, o si
	 * la página no está publicada) y qué había antes en el autoguardado.
	 *
	 * @return array{0:string,1:string}
	 */
	public static function before_draft( $post_id ) {
		$page = $post_id && function_exists( 'get_metadata' ) ? get_post( (int) $post_id ) : null;
		if ( ! $page || ! in_array( (string) $page->post_status, array( 'publish', 'private' ), true ) ) {
			return array( '', '' );
		}
		$auto = self::own_autosave( $post_id );
		if ( $auto && (string) $auto->post_modified_gmt > (string) $page->post_modified_gmt ) {
			return array( self::base_of( $auto->ID ), self::design_of( $auto->ID ) );
		}
		$had = $auto && ! self::shelve_old_design( $post_id ) ? self::design_of( $auto->ID ) : '';
		return array( self::design_of( $post_id ), $had );
	}

	/**
	 * Lo que esa herramienta acaba de dejar pendiente, con su huella: así se reconoce y no se pierde (Digitalisimo_AI_Pending_Guard).
	 * Si no escribió nada (el autoguardado sigue igual), tampoco se marca: podría ser uno viejo hecho sobre otro diseño.
	 */
	public static function after_draft( $post_id, array $was ) {
		$auto = '' !== $was[0] ? self::own_autosave( $post_id ) : null;
		$mine = $auto && function_exists( 'update_metadata' ) ? self::design_of( $auto->ID ) : '';
		if ( '' !== $mine && $mine !== $was[1] ) {
			update_metadata( 'post', (int) $auto->ID, self::BASE_META, array( 'base' => $was[0], 'suyo' => $mine ) );
		}
	}

	/**
	 * ¿Tiene esta persona cambios suyos del constructor sin publicar en esa página? (su autoguardado, más nuevo que la
	 * página y con otro diseño). Lo que se escriba directo en la página se perdería al publicarlos.
	 */
	public static function own_pending( $post_id ) {
		if ( ! isset( $GLOBALS['wpdb'] ) || ! method_exists( $GLOBALS['wpdb'], 'get_col' ) || ! method_exists( $GLOBALS['wpdb'], 'esc_like' ) ) {
			return false;
		}
		$db  = $GLOBALS['wpdb'];
		$ids = (array) $db->get_col( $db->prepare( "SELECT a.ID FROM {$db->posts} a INNER JOIN {$db->posts} p ON p.ID = a.post_parent WHERE a.post_parent = %d AND a.post_type = 'revision' AND a.post_name LIKE %s AND a.post_modified_gmt > p.post_modified_gmt AND a.post_author = %d", (int) $post_id, $db->esc_like( (int) $post_id . '-autosave' ) . '%', (int) get_current_user_id() ) ); // phpcs:ignore WordPress.DB
		foreach ( $ids as $id ) {
			// Por lo que dicen, no por cómo están escritos: el constructor reordena al guardar.
			$draft = self::design_of( $id );
			if ( '' !== $draft && self::design_of( $post_id ) !== $draft ) {
				return true;
			}
			// O por sus ajustes (el ancho de una ventana, su CSS): publicarlos los pondría encima de los de la página.
			if ( self::data_print( self::page_settings( $id ) ) !== self::data_print( self::page_settings( $post_id ) ) ) {
				return true;
			}
		}
		return self::hidden_pending( $post_id ) > 0;
	}

	/** La huella del diseño guardado en una página o en un autoguardado, sin lo que el constructor acomoda; '' si no tiene. */
	public static function design_of( $id ) {
		$raw  = function_exists( 'get_metadata' ) ? get_metadata( 'post', (int) $id, '_elementor_data', true ) : get_post_meta( (int) $id, '_elementor_data', true );
		$tree = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $tree ) || ! $tree ) {
			return '';
		}
		$flat = function ( $value ) use ( &$flat ) {
			if ( ! is_array( $value ) ) {
				return $value;
			}
			if ( isset( $value['elType'] ) && empty( $value['isInner'] ) ) {
				unset( $value['isInner'] );
			}
			$value = array_map( $flat, $value );
			if ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
				ksort( $value );
			}
			return $value;
		};
		return md5( (string) wp_json_encode( $flat( $tree ) ) );
	}

	/** La huella de un dato cualquiera, sin que cuente el orden de sus claves. */
	protected static function data_print( $value ) {
		$sort = function ( $v ) use ( &$sort ) {
			if ( ! is_array( $v ) ) {
				return is_int( $v ) || is_float( $v ) ? (string) $v : $v;
			}
			$v = array_map( $sort, $v );
			if ( $v && array_keys( $v ) !== range( 0, count( $v ) - 1 ) ) {
				ksort( $v );
			}
			return $v;
		};
		return md5( (string) wp_json_encode( $sort( $value ) ) );
	}

	/** ¿Está guardada esa meta? Leyendo la lista entera: metadata_exists() se deja contestar por un filtro, y decía que sí de más. */
	protected static function has_meta( $id, $key ) {
		$all = get_metadata( 'post', (int) $id );
		return is_array( $all ) && array_key_exists( $key, $all );
	}

	/** Los otros sitios de los que ese código trae algo o a los que manda algo. @return string[] */
	protected static function hosts( $code ) {
		$own = function_exists( 'home_url' ) ? strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) : '';
		$out = array();
		$raw = str_replace( '\\/', '/', html_entity_decode( (string) $code, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( preg_match_all( '#(?:https?:|wss?:)?//([a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\.[a-z]{2,24})(?![a-z0-9.-]*@)#i', $raw, $m ) ) {
			foreach ( $m[1] as $host ) {
				$host = strtolower( $host );
				if ( $host !== $own && ! in_array( $host, array( 'www.w3.org', 'schema.org' ), true ) ) {
					$out[ $host ] = true;
				}
			}
		}
		return array_keys( $out );
	}

	/**
	 * Cómo quedaría ese dato al guardarlo esta persona, sin guardarlo: a quien no tiene `unfiltered_html` WordPress y el
	 * constructor se lo limpian, también cuando se escribe directo la meta. Se pregunta antes de escribir, por TODO lo que se
	 * va a escribir: lo que ya estaba y puso otra persona se dañaría igual.
	 */
	protected static function washed( $value, $key, $type ) {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return $value;
		}
		$value = map_deep( $value, function ( $v ) { return is_string( $v ) ? wp_kses_post( $v ) : $v; } );
		return function_exists( 'sanitize_meta' ) ? sanitize_meta( $key, $value, 'post', $type ) : $value;
	}

	/**
	 * Lo que YA estaba en el diseño y esta persona no toca, byte por byte, mientras corre `$fn` (un guardado del constructor).
	 * Sin `unfiltered_html`, el constructor limpia el diseño ENTERO al guardarlo, dos veces: un «&» en el enlace de otra pieza
	 * pasaba a «&amp;» y un mapa se borraba. El saneado sigue corriendo igual; después, a cada valor que el cambio no toca se le
	 * regresa el que tiene AHORA la base en esa misma pieza y ese mismo ajuste. Lo que se guarda es, siempre, o lo saneado o lo
	 * que ya estaba ahí: nada de lo que escriba esta persona se salta la limpieza.
	 *
	 * @param array   $after El diseño que se va a guardar.
	 * @param array[] $bases El diseño (o sus dos formas: guardado y como lo carga el constructor) que hay ahora en la base.
	 * @param int     $post_id La página, para saber qué filtro usa su tipo.
	 */
	protected static function keeping( array $after, array $bases, callable $fn, $post_id = 0 ) {
		if ( current_user_can( 'unfiltered_html' ) || ! function_exists( 'add_filter' ) || ! function_exists( 'remove_filter' ) ) {
			return $fn();
		}
		$same = self::kept_values( $after, $bases );
		$back = static function ( $value ) use ( $same ) {
			$tree = is_string( $value ) && $same ? json_decode( $value, true ) : null;
			if ( ! is_array( $tree ) ) {
				return $value;
			}
			$new = wp_json_encode( self::give_back( $tree, $same ) );
			return is_string( $new ) ? $new : $value;
		};
		// WordPress usa uno u otro según el tipo tenga o no el suyo: agregar el de un tipo que no lo tiene apagaría el general.
		$hooks = array( 'sanitize_post_meta__elementor_data' );
		$type  = (string) ( get_post( (int) $post_id )->post_type ?? '' );
		if ( '' !== $type && function_exists( 'has_filter' ) && has_filter( 'sanitize_post_meta__elementor_data_for_' . $type ) ) {
			$hooks[] = 'sanitize_post_meta__elementor_data_for_' . $type;
		}
		foreach ( $hooks as $hook ) {
			add_filter( $hook, $back, PHP_INT_MAX );
		}
		try {
			return $fn();
		} finally {
			foreach ( $hooks as $hook ) {
				remove_filter( $hook, $back, PHP_INT_MAX );
			}
		}
	}

	/** «de la cabecera» y «del pie de página»; «a la cabecera» y «al pie de página». */
	protected static function del( $name ) {
		return 0 === strpos( (string) $name, 'el ' ) ? 'd' . $name : 'de ' . $name;
	}

	protected static function al( $name ) {
		return 0 === strpos( (string) $name, 'el ' ) ? 'a' . substr( (string) $name, 1 ) : 'a ' . $name;
	}

	/** Un diseño con lo intacto de vuelta: lo saneado, salvo los valores de `$same` (kept_values()). */
	protected static function give_back( array $tree, array $same ) {
		foreach ( $tree as $i => $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$one = $same[ (string) ( $el['id'] ?? '' ) ] ?? null;
			if ( $one && self::kind_print( $el ) === $one['kind'] ) {
				$el = self::put_same( $el, $one['has'] ); // `has` nunca trae `elements`.
			}
			if ( is_array( $el['elements'] ?? null ) ) {
				$el['elements'] = self::give_back( $el['elements'], $same );
			}
			$tree[ $i ] = $el;
		}
		return $tree;
	}

	/** De cada pieza que sigue siendo la misma, los textos que quedan como están en la base y que el saneado cambiaría. */
	protected static function kept_values( array $after, array $bases ) {
		$index = function ( array $tree ) use ( &$index ) {
			$out = array();
			foreach ( $tree as $el ) {
				if ( is_array( $el ) ) {
					$out[] = $el;
					$out   = array_merge( $out, $index( is_array( $el['elements'] ?? null ) ? $el['elements'] : array() ) );
				}
			}
			return $out;
		};
		// Un id repetido no dice cuál es cuál: esa pieza se sanea como siempre.
		$by_id = function ( array $tree ) use ( $index ) {
			$out = array();
			foreach ( $index( $tree ) as $el ) {
				$id         = (string) ( $el['id'] ?? '' );
				$out[ $id ] = '' === $id || array_key_exists( $id, $out ) ? null : $el;
			}
			return array_filter( $out );
		};
		$bases = array_map( $by_id, $bases );
		$out   = array();
		foreach ( $by_id( $after ) as $id => $el ) {
			foreach ( $bases as $base ) {
				if ( ! isset( $base[ $id ] ) || self::kind_print( $base[ $id ] ) !== self::kind_print( $el ) ) {
					continue;
				}
				$was = $base[ $id ];
				$now = $el;
				unset( $was['elements'], $now['elements'] );
				$has = self::same_values( $now, $was );
				if ( $has ) {
					$out[ $id ] = array( 'kind' => self::kind_print( $el ), 'has' => isset( $out[ $id ] ) ? array_replace_recursive( $has, $out[ $id ]['has'] ) : $has );
				}
			}
		}
		return $out;
	}

	private static function kind_print( array $el ) {
		return (string) ( $el['elType'] ?? '' ) . '|' . (string) ( $el['widgetType'] ?? '' );
	}

	/** Los textos iguales en `$now` y `$was` que el saneado cambiaría, con la forma de `$now`; en una lista, cada elemento con el de su `_id`. */
	private static function same_values( array $now, array $was ) {
		$out = array();
		foreach ( $now as $k => $v ) {
			$old = $was[ $k ] ?? null;
			if ( is_int( $k ) && is_array( $v ) && is_scalar( $v['_id'] ?? null ) && '' !== (string) $v['_id'] ) {
				$hits = array_values( array_filter( $was, function ( $one ) use ( $v ) { return is_array( $one ) && (string) ( $one['_id'] ?? '' ) === (string) $v['_id']; } ) );
				$old  = 1 === count( $hits ) ? $hits[0] : null;
			}
			if ( is_array( $v ) && is_array( $old ) ) {
				$in = self::same_values( $v, $old );
				if ( $in ) {
					$out[ $k ] = $in;
				}
			} elseif ( is_string( $v ) && $v === $old && wp_kses_post( $v ) !== $v ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}

	/** Regresa cada texto intacto, sólo donde quedó su versión saneada: si algo más lo cambió al guardar, no se pisa. */
	private static function put_same( array $value, array $has ) {
		foreach ( $has as $k => $v ) {
			if ( ! array_key_exists( $k, $value ) ) {
				continue;
			}
			if ( is_array( $v ) ) {
				$value[ $k ] = is_array( $value[ $k ] ) ? self::put_same( $value[ $k ], $v ) : $value[ $k ];
			} elseif ( is_string( $value[ $k ] ) && in_array( $value[ $k ], array( wp_kses_post( $v ), wp_kses_post( wp_kses_post( $v ) ) ), true ) ) {
				$value[ $k ] = $v;
			}
		}
		return $value;
	}

	/** Los de esos ajustes que a esta persona se le guardarían distintos: [] si puede guardarlos todos tal cual. @return string[] */
	protected static function would_alter( array $settings, $key, $type ) {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return array();
		}
		$safe = self::washed( $settings, $key, $type );
		return array_map( 'strval', array_keys( array_filter( $settings, function ( $value, $name ) use ( $safe ) { return ! is_array( $safe ) || ! array_key_exists( $name, $safe ) || self::data_print( $safe[ $name ] ) !== self::data_print( $value ); }, ARRAY_FILTER_USE_BOTH ) ) );
	}

	/** Los ajustes del constructor de una página o de un autoguardado. */
	private static function page_settings( $id ) {
		$set = function_exists( 'get_metadata' ) ? get_metadata( 'post', (int) $id, '_elementor_page_settings', true ) : get_post_meta( (int) $id, '_elementor_page_settings', true );
		return is_array( $set ) ? $set : array();
	}

	/** Quién más tiene cambios suyos sin publicar en esa página, más nuevos que ella: sus nombres. @return string[] */
	public static function others_pending( $post_id ) {
		if ( ! isset( $GLOBALS['wpdb'] ) || ! method_exists( $GLOBALS['wpdb'], 'get_col' ) || ! method_exists( $GLOBALS['wpdb'], 'esc_like' ) ) {
			return array();
		}
		$db   = $GLOBALS['wpdb'];
		$rows = (array) $db->get_col( $db->prepare( "SELECT a.post_author FROM {$db->posts} a INNER JOIN {$db->posts} p ON p.ID = a.post_parent WHERE a.post_parent = %d AND a.post_type = 'revision' AND a.post_name LIKE %s AND a.post_modified_gmt > p.post_modified_gmt AND a.post_author <> %d", (int) $post_id, $db->esc_like( (int) $post_id . '-autosave' ) . '%', (int) get_current_user_id() ) ); // phpcs:ignore WordPress.DB
		return array_values(
			array_unique(
				array_map(
					function ( $id ) {
						$who = get_userdata( (int) $id );
						return $who && '' !== (string) ( $who->display_name ?? '' ) ? self::clip( (string) $who->display_name, 60 ) : 'Otra persona';
					},
					$rows
				)
			)
		);
	}

	/** Toma un candado (Digitalisimo_AI_Assistant_Guard), esperando hasta `$wait` segundos. Su clave, o false. */
	public static function take_lock( $name, $ttl, $wait = 0 ) {
		if ( ! class_exists( 'Digitalisimo_AI_Assistant_Guard' ) ) {
			return '';
		}
		$until = microtime( true ) + $wait;
		do {
			$key = Digitalisimo_AI_Assistant_Guard::lock( $name, $ttl );
			if ( false !== $key || microtime( true ) >= $until ) {
				return $key;
			}
			usleep( 60000 );
		} while ( true );
	}

	public static function free_lock( $key ) {
		if ( is_string( $key ) && '' !== $key ) {
			Digitalisimo_AI_Assistant_Guard::unlock( $key );
		}
	}

	/**
	 * La próxima lectura de ese ajuste sale de la base, no de lo que esta petición ya tenía leído.
	 *
	 * WordPress guarda juntos los ajustes de carga automática (`alloptions`). Con una caché compartida (Redis, Memcached)
	 * esa lista es de todas las peticiones, y la copia de ésta puede llevar un rato leída: volver a guardarla regresaba
	 * otros ajustes a su valor de antes. Por eso aquí nunca se escribe: si el ajuste está en la lista, se borra entera y
	 * WordPress la vuelve a armar desde la base.
	 */
	public static function reread( $option ) {
		if ( ! function_exists( 'wp_cache_delete' ) || ! function_exists( 'wp_cache_get' ) ) {
			return;
		}
		wp_cache_delete( $option, 'options' );
		foreach ( array( 'notoptions', 'alloptions' ) as $list ) {
			$known = wp_cache_get( $list, 'options', true );
			if ( is_array( $known ) && array_key_exists( $option, $known ) ) {
				wp_cache_delete( $list, 'options' );
			}
		}
	}

	private static function new_id() {
		return function_exists( 'random_bytes' ) ? bin2hex( random_bytes( 8 ) ) : substr( md5( uniqid( '', true ) ), 0, 16 );
	}

	/* ------------------------------------------------------------------ */
	/* Elegir por nombre.                                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * Lo que coincide con lo que dijo la persona: los exactos (sin acentos ni mayúsculas) o, si no hay, los que lo
	 * contienen.
	 *
	 * @param array<int|string,string|string[]> $names Clave => nombre (o varios nombres con los que se le conoce).
	 * @return array<int|string> Las claves que coinciden.
	 */
	protected static function matches( $wanted, array $names ) {
		$key   = self::norm( $wanted );
		$exact = array();
		$like  = array();
		if ( '' === $key ) {
			return array();
		}
		foreach ( $names as $id => $aliases ) {
			foreach ( (array) $aliases as $name ) {
				$have = self::norm( $name );
				if ( '' === $have ) {
					continue;
				}
				if ( $have === $key ) {
					$exact[ $id ] = true;
				} elseif ( false !== strpos( $have, $key ) ) {
					$like[ $id ] = true;
				}
			}
		}
		return array_keys( $exact ? $exact : $like );
	}

	/**
	 * Uno solo, o el error en llano: «No encontré…» (con lo que sí hay) o «Hay N … que coinciden: …. Hace falta saber
	 * cuál es.».
	 *
	 * @param array<int|string,string|string[]> $names Clave => nombre(s) para buscar.
	 * @param array<int|string,string>          $shown Clave => cómo se nombra en el error (por omisión, su nombre).
	 * @return int|string|WP_Error
	 */
	protected static function pick( $wanted, array $names, $what, array $shown = array() ) {
		$hits = self::matches( $wanted, $names );
		$show = function ( $id ) use ( $names, $shown ) {
			return $shown[ $id ] ?? '«' . self::clip( (string) ( (array) $names[ $id ] )[0] ) . '»';
		};
		if ( 1 === count( $hits ) ) {
			return $hits[0];
		}
		if ( ! $hits ) {
			$have = array_map( $show, array_slice( array_keys( $names ), 0, 12 ) );
			return self::error( 'not_found', 'No encontré ' . $what . ' que se llame «' . self::clip( $wanted ) . '».' . ( $have ? ' Hay: ' . self::join( $have ) . '.' : '' ) );
		}
		$list = array_map( $show, array_slice( $hits, 0, 8 ) );
		return self::error( 'ambiguous', 'Hay ' . self::count_words( count( $hits ) ) . ' que coinciden con «' . self::clip( $wanted ) . '»: ' . self::join( $list ) . '. Hace falta saber cuál es.' );
	}

	/* ------------------------------------------------------------------ */
	/* Palabras.                                                            */
	/* ------------------------------------------------------------------ */

	protected static function error( $code, $message, $status = 400 ) {
		return new WP_Error( static::ERR . $code, $message, array( 'status' => (int) $status ) );
	}

	protected static function forbidden( $message ) {
		return self::error( 'forbidden', $message, 403 );
	}

	/** Lo que escribió la persona, sin comillas alrededor ni espacios de más. */
	protected static function clean( $text, $max = 200 ) {
		$text = is_scalar( $text ) ? sanitize_text_field( (string) $text ) : '';
		$text = trim( $text, " \t«»\"“”'‘’" );
		return Digitalisimo_AI_Assistant_Tools::clip( $text, $max );
	}

	/** Para comparar: sin acentos, sin mayúsculas, sin comillas y con espacios simples. */
	public static function norm( $text ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
		$text = function_exists( 'remove_accents' ) ? remove_accents( $text ) : $text;
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$text = str_replace( array( '«', '»', '“', '”', '"', "'", '‘', '’' ), '', $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	protected static function clip( $text, $max = 80 ) {
		return Digitalisimo_AI_Assistant_Tools::clip( Digitalisimo_AI_Assistant_Tools::visible_text( (string) $text ), $max );
	}

	/** «A», «A y B», «A, B y C» (o con otra última unión). */
	public static function join( array $parts, $last_glue = ' y ' ) {
		$parts = array_values( array_filter( array_map( 'strval', $parts ), 'strlen' ) );
		if ( count( $parts ) < 2 ) {
			return (string) ( $parts[0] ?? '' );
		}
		$last = array_pop( $parts );
		return implode( ', ', $parts ) . $last_glue . $last;
	}

	protected static function ucfirst( $text ) {
		$text = (string) $text;
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $text, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $text, 1, null, 'UTF-8' ) : ucfirst( $text );
	}

	/** «uno», «dos»… hasta doce en letra (la tarjeta no lleva números); de ahí en adelante, la cifra. */
	public static function count_words( $n, $one = '', $many = '' ) {
		$words = array( 'ninguno', 'uno', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve', 'diez', 'once', 'doce' );
		$n     = (int) $n;
		if ( '' === $one ) {
			return $words[ $n ] ?? (string) $n;
		}
		if ( 1 === $n ) {
			return ( preg_match( '/a$/u', $one ) ? 'una ' : 'un ' ) . $one;
		}
		return ( $words[ $n ] ?? (string) $n ) . ' ' . $many;
	}

	/** «al principio», «al final» o «después de «X»» (la posición, sin números). */
	protected static function place_words( array $siblings, $index ) {
		if ( 0 === $index ) {
			return count( $siblings ) > 1 ? 'al principio' : '';
		}
		if ( $index >= count( $siblings ) - 1 ) {
			return 'al final';
		}
		return 'después de «' . self::clip( (string) $siblings[ $index - 1 ] ) . '»';
	}
}
