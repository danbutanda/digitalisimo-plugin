<?php
defined( 'ABSPATH' ) || exit;

/**
 * Lo común de las herramientas de administración del Asistente (mandato del dueño del 2026-12-27 y decisión D-0072: el
 * Asistente puede hacer todo lo que su usuario puede hacer en el escritorio de WordPress, y lo que borra para siempre,
 * mueve dinero, da o quita permisos o cambia cómo encuentran el sitio se confirma antes en llano): los demás ajustes,
 * el perfil y las contraseñas de aplicación, borrar complementos y temas y las actualizaciones, las herramientas, las
 * opciones del tema y la red de sitios. Son hijas de Digitalisimo_AI_Change_Tool (tarjeta, copia para deshacer, `undo`)
 * con las lecciones ya pagadas en otras herramientas puestas desde el principio:
 *
 * - Claves desconocidas: la entrada sólo admite `static::INPUT`; otra clave es un error que dice las válidas, antes de
 *   cualquier plan (no se confía en `additionalProperties` del esquema).
 * - La tarjeta va sellada: la que no pide casilla guarda en `server_input` la huella del plan que mostró (seal_of()) y
 *   al confirmar se vuelve a armar el plan; si la huella es otra (alguien cambió algo de lo que la tarjeta decía), no
 *   se escribe. La que pide casilla ya va sellada por Digitalisimo_AI_Confirm, cuya huella lleva el plan resuelto.
 * - Ningún 4xx después de escribir: los errores de plan() son 4xx (prefijo en NOT_APPLIED_PREFIXES); lo que falla al
 *   aplicar, con failed(), es 500 y dice cómo quedó.
 * - La copia para deshacer se guarda ANTES de escribir (begin()) y se marca hecha después (done()): «deshaz lo último»
 *   nunca se queda en un cambio que no llegó a hacerse (took_effect()).
 *
 * Todas van en grupos a pedido (Digitalisimo_AI_Assistant_Tools::GROUPS): no viajan en cada petición al modelo.
 */
abstract class Digitalisimo_AI_Admin_Tool extends Digitalisimo_AI_Change_Tool {
	/** La huella de lo que mostró la tarjeta: la pone el servidor al confirmar, nunca el modelo. */
	const SEAL  = 'seal';
	/** Las claves que acepta la entrada de cada herramienta (además de `seal`). */
	const INPUT = array( 'action', 'change_id' );
	const CHANGED = 'Desde que te mostré este cambio, algo de lo que decía la tarjeta cambió en tu sitio. No hice nada: pídelo otra vez para ver la tarjeta de nuevo.';

	/** La limpieza diaria de los registros de cambios de estas herramientas (guardan el valor de antes, a veces un correo). */
	const PURGE = 'digitalisimo_ai_admin_purge';

	/** @var bool La limpieza ya está enganchada en esta petición. */
	private static $purge_on = false;

	public static function hooks() {
		parent::hooks();
		if ( ! self::$purge_on && function_exists( 'add_action' ) ) {
			self::$purge_on = true;
			add_action( self::PURGE, array( __CLASS__, 'purge' ) );
		}
	}

	/**
	 * Borra lo vencido (DAYS) de cada registro aunque nadie vuelva a usar la herramienta; sin nada guardado, se quita la
	 * tarea. Se programa al guardar un cambio (begin()).
	 */
	public static function purge() {
		$left = 0;
		foreach ( array_merge( Digitalisimo_AI_Assistant_Ability::ADMIN_TOOLS, Digitalisimo_AI_Assistant_Ability::BUILDER_TOOLS ) as $class ) {
			$left += class_exists( $class ) ? $class::prune() : 0;
		}
		if ( ! $left && function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( self::PURGE );
		}
	}

	/** Lo que contestó pick(); si «cuenta 12» era de dos, con cómo decir la primera sin duda. */
	protected static function numbered( $hit, $text ) {
		$hint = is_wp_error( $hit ) && self::ERR_AMBIGUOUS === substr( (string) $hit->get_error_code(), -strlen( self::ERR_AMBIGUOUS ) ) ? Digitalisimo_AI_Users::number_hint( $text ) : '';
		return '' === $hint ? $hit : new WP_Error( $hit->get_error_code(), $hit->get_error_message() . $hint, $hit->get_error_data() );
	}

	const ERR_AMBIGUOUS = 'ambiguous';

	/** ¿Aplica en este sitio? (la de la red, sólo en una red de sitios). Si no, ni se registra. */
	public static function available() {
		return true;
	}

	/**
	 * «Cambio importante» acción por acción y, además, cuando lo pedido es delicado (delicate(): p. ej. la dirección del
	 * sitio entre los ajustes).
	 */
	public static function kind_filter( $kind, $name = '', $input = array() ) {
		if ( static::NAME !== (string) $name ) {
			return $kind;
		}
		$mine = parent::kind_filter( $kind, $name, $input );
		if ( 'write' !== $mine ) {
			return $mine;
		}
		try {
			return static::delicate( self::strip( $input ) ) ? 'destructive' : 'write';
		} catch ( \Throwable $e ) {
			return 'destructive';
		}
	}

	/** ¿Esta llamada, de una acción que normalmente es un cambio sencillo, toca algo delicado? */
	protected static function delicate( array $input ) {
		return false;
	}

	/**
	 * ¿Pide el segundo paso fuera del chat? Todo lo que es «cambio importante» (kind_filter()), lleve o no casilla en el
	 * chat, donde la persona siempre ve la tarjeta. Una herramienta puede sumar lo suyo (un correo de acceso, p. ej.).
	 */
	protected static function second_step( array $input ) {
		return 'destructive' === static::kind_filter( 'write', static::NAME, $input );
	}

	/**
	 * ¿Esta petición es del chat del escritorio, donde la tarjeta la ve la persona en su navegador? El contexto del
	 * Asistente sólo se abre en una petición suya (su nonce, sin contraseña de aplicación) y para el mismo usuario; fuera
	 * de ahí (el MCP externo) lo que se contesta lo lee otro modelo.
	 */
	protected static function in_chat() {
		if ( ! class_exists( 'Digitalisimo_AI_Assistant_Context', false ) || ! class_exists( 'Digitalisimo_AI_Assistant', false ) ) {
			return false;
		}
		return true === Digitalisimo_AI_Assistant_Context::with(
			static::NAME,
			'read',
			function () {
				return Digitalisimo_AI_Assistant_Context::allows( static::NAME );
			}
		);
	}

	/** ¿Lo que se está armando sólo lo ve la persona, en su navegador? */
	protected static function to_person() {
		return self::in_chat() && ! Digitalisimo_AI_Users::is_for_model();
	}

	/**
	 * El correo de una persona para «Ver detalles» y la casilla: completo en el chat (sólo van a su navegador) y tapado
	 * fuera. En la frase de la tarjeta, Digitalisimo_AI_Users::shown_email(): completo para la persona y tapado en lo que
	 * vuelve al modelo; en los resultados y los errores, siempre tapado.
	 */
	protected static function email_for_person( $email ) {
		return self::to_person() ? self::clip( (string) $email, 160 ) : Digitalisimo_AI_Users::masked_email( $email );
	}

	/**
	 * Un nombre que puso otra persona, para una frase nuestra: corto, sin comillas que la cierren y sin correos (salvo en
	 * la tarjeta que ve la persona).
	 */
	protected static function foreign( $text, $max = 60, $who = null ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', str_replace( array( '«', '»', '“', '”', '"' ), "'", (string) $text ) ) );
		return self::clip( Digitalisimo_AI_Users::shown_text( $text, $who ), $max );
	}

	public static function permission( $input = null ) {
		if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
			return false;
		}
		$input  = self::strip( $input );
		$action = is_scalar( $input['action'] ?? '' ) ? (string) ( $input['action'] ?? '' ) : '';
		$can    = static::can( $action, $input );
		if ( true !== $can ) {
			return $can;
		}
		$bad = static::unknown( $input );
		if ( $bad ) {
			return $bad;
		}
		if ( in_array( $action, static::READS, true ) ) {
			return true;
		}
		if ( ! in_array( $action, static::ACTIONS, true ) ) {
			return self::error( 'action', 'Esa acción no existe: usa ' . self::join( array_merge( static::READS, static::ACTIONS ), ' o ' ) . '.' );
		}
		$plan = 'undo' === $action ? static::undo_plan( $input ) : static::plan( $input );
		return is_wp_error( $plan ) ? $plan : true;
	}

	public static function execute( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
		$seal   = array_key_exists( self::SEAL, $input ) ? $input[ self::SEAL ] : null;
		$input  = self::strip( $input );
		$action = is_scalar( $input['action'] ?? '' ) ? (string) ( $input['action'] ?? '' ) : '';
		// El permiso otra vez: WP_Ability::execute() ya lo comprobó, pero una llamada directa no.
		$can = function_exists( 'is_user_logged_in' ) && is_user_logged_in() ? static::can( $action, $input ) : false;
		if ( true !== $can ) {
			return is_wp_error( $can ) ? $can : self::forbidden( 'Tu usuario no tiene el permiso que pide esto.' );
		}
		$bad = static::unknown( $input );
		if ( $bad ) {
			return $bad;
		}
		if ( in_array( $action, static::READS, true ) ) {
			return static::read( $action, $input );
		}
		if ( ! in_array( $action, static::ACTIONS, true ) ) {
			return self::error( 'action', 'Esa acción no existe: usa ' . self::join( array_merge( static::READS, static::ACTIONS ), ' o ' ) . '.' );
		}
		if ( null !== $seal ) {
			$plan = 'undo' === $action ? static::undo_plan( $input ) : static::plan( $input );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			if ( ! is_string( $seal ) || ! hash_equals( self::seal_of( $plan ), $seal ) ) {
				return self::error( 'changed', self::CHANGED, 422 );
			}
		}
		return parent::execute( $input );
	}

	/** La tarjeta de la herramienta, sellada con la huella de su plan cuando no pide casilla. */
	public static function card_filter( $card, $name = '', $input = array() ) {
		if ( static::NAME !== (string) $name ) {
			return $card;
		}
		$input = self::strip( $input );
		$mine  = parent::card_filter( null, $name, $input );
		if ( ! is_array( $mine ) ) {
			return $card;
		}
		$mine['details']      = isset( $mine['details'] ) && is_array( $mine['details'] ) ? $mine['details'] : array();
		$mine['server_input'] = array();
		if ( empty( $mine['ack'] ) && ! self::in_chat() ) {
			try {
				$twice = static::second_step( $input );
			} catch ( \Throwable $e ) {
				$twice = true;
			}
			if ( $twice ) {
				$mine['ack']       = true;
				$mine['ack_label'] = 'Sí, entiendo y quiero hacerlo.';
			}
		}
		if ( empty( $mine['ack'] ) ) {
			try {
				$plan = 'undo' === (string) ( $input['action'] ?? '' ) ? static::undo_plan( $input ) : static::plan( $input );
			} catch ( \Throwable $e ) {
				$plan = null;
			}
			if ( is_array( $plan ) ) {
				$mine['server_input'][ self::SEAL ] = self::seal_of( $plan );
			}
		}
		return $mine;
	}

	/** La huella de un plan: lo que se va a cambiar, de qué valor a qué valor. Nada que dependa del reloj. */
	public static function seal_of( array $plan ) {
		$json = wp_json_encode( array( static::NAME, (int) get_current_user_id(), self::plain( $plan ) ) );
		return hash( 'sha256', is_string( $json ) && '' !== $json ? $json : serialize( $plan ) );
	}

	/** Un plan como dato estable: de cada objeto, sólo quién es. */
	private static function plain( $value, $depth = 0 ) {
		if ( is_wp_error( $value ) ) {
			return array( 'error' => (string) $value->get_error_code() );
		}
		if ( is_object( $value ) ) {
			foreach ( array( 'ID', 'term_id', 'id', 'blog_id', 'name' ) as $key ) {
				if ( isset( $value->$key ) && is_scalar( $value->$key ) ) {
					return $key . ':' . $value->$key;
				}
			}
			return 'objeto';
		}
		if ( is_array( $value ) ) {
			if ( $depth >= 8 ) {
				return 'hondo';
			}
			$out = array();
			foreach ( $value as $key => $item ) {
				$out[ $key ] = self::plain( $item, $depth + 1 );
			}
			return $out;
		}
		return is_scalar( $value ) || null === $value ? $value : 'otro';
	}

	/** La entrada sin la huella (el plan, la tarjeta y el permiso nunca la ven). */
	protected static function strip( $input ) {
		$input = is_array( $input ) ? $input : array();
		unset( $input[ self::SEAL ] );
		return $input;
	}

	/** @return WP_Error|null El error de una clave que la herramienta no conoce, con las que sí. */
	protected static function unknown( array $input ) {
		foreach ( array_keys( $input ) as $key ) {
			if ( ! in_array( (string) $key, static::INPUT, true ) ) {
				return self::error( 'unknown_key', 'Esta herramienta no conoce «' . self::clip( (string) $key ) . '». Sólo admite: ' . self::join( static::INPUT ) . '.' );
			}
		}
		// Un correo tapado lo rechaza, para todas las herramientas que escriben, Digitalisimo_AI_Confirm::wrap().
		return null;
	}

	/** Una clave de una lista cerrada, o el error que dice las válidas. */
	protected static function one_of( $value, array $valid, $what ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		foreach ( $valid as $item ) {
			if ( 0 === strcasecmp( (string) $item, $value ) ) {
				return (string) $item;
			}
		}
		return self::error( 'value', ( '' === $value ? 'Falta ' . $what : '«' . self::clip( $value ) . '» no sirve para ' . $what ) . ': usa ' . self::join( array_map( 'strval', $valid ), ' o ' ) . '.' );
	}

	/** Sí o no, como lo diga el modelo; null si no es ninguno de los dos. */
	protected static function yes_no( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_int( $value ) && ( 0 === $value || 1 === $value ) ) {
			return 1 === $value;
		}
		$key = is_string( $value ) ? self::norm( $value ) : '';
		if ( in_array( $key, array( 'true', '1', 'si', 'yes', 'on', 'activar', 'activado', 'encendido' ), true ) ) {
			return true;
		}
		if ( in_array( $key, array( 'false', '0', 'no', 'off', 'desactivar', 'desactivado', 'apagado' ), true ) ) {
			return false;
		}
		return null;
	}

	/* ------------------------------------------------------------------ */
	/* El registro: la copia antes de escribir.                            */
	/* ------------------------------------------------------------------ */

	/** Guarda la copia para deshacer ANTES de escribir; devuelve su identificador. */
	protected static function begin( array $entry ) {
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::PURGE ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::PURGE );
		}
		return self::add( array_merge( $entry, array( 'done' => 0 ) ) );
	}

	/** El cambio se hizo: desde aquí cuenta para «deshaz lo último». */
	protected static function done( $id, array $fields = array() ) {
		self::update_entry( $id, array_merge( $fields, array( 'done' => 1 ) ) );
	}

	protected static function took_effect( array $entry ) {
		return ! empty( $entry['done'] );
	}

	/**
	 * La falla de un cambio que ya empezó a escribir: siempre 500 (nunca un 4xx después de escribir), con lo que quedó.
	 *
	 * @param string $what     Qué no se pudo («No pude guardar…»).
	 * @param bool   $restored Todo lo hecho se regresó y el sitio quedó como estaba.
	 */
	protected static function failed( $what, $restored, $left = '' ) {
		$tail = $restored ? ' Regresé lo que alcancé a cambiar: tu sitio quedó como estaba.' : ' No pude dejar todo como estaba' . ( '' !== $left ? ': ' . $left : '' ) . '. Revísalo antes de volver a intentarlo.';
		return self::error( $restored ? 'apply_failed' : 'apply_partial', rtrim( $what, '. ' ) . '.' . $tail, 500 );
	}

	/* ------------------------------------------------------------------ */
	/* Opciones de WordPress: valor exacto, escribir y regresar.           */
	/* ------------------------------------------------------------------ */

	/** El valor exacto guardado y si existía (para devolverlo tal cual al deshacer). */
	protected static function raw( $option, $network = false ) {
		$missing = "\0digitalisimo-missing\0";
		$value   = $network ? get_site_option( $option, $missing ) : get_option( $option, $missing );
		return $missing === $value ? array( 'exists' => false, 'value' => null ) : array( 'exists' => true, 'value' => $value );
	}

	/** Regresa una opción a su copia (la borra si no existía); true si quedó así. */
	protected static function put_back( $option, array $before, $network = false ) {
		if ( empty( $before['exists'] ) ) {
			$network ? delete_site_option( $option ) : delete_option( $option );
			return false === self::raw( $option, $network )['exists'];
		}
		$network ? update_site_option( $option, $before['value'] ) : update_option( $option, $before['value'] );
		return self::same( self::raw( $option, $network )['value'], $before['value'] );
	}

	/** ¿Dos valores guardados son el mismo? (WordPress devuelve como texto lo que se guardó como número). */
	protected static function same( $a, $b ) {
		if ( is_array( $a ) || is_array( $b ) || is_object( $a ) || is_object( $b ) ) {
			return wp_json_encode( $a ) === wp_json_encode( $b );
		}
		return (string) $a === (string) $b;
	}

	/** El nombre del sitio como lo escribe la persona: su dominio, sin «https://» ni «www.». */
	protected static function site() {
		$url  = home_url( '/' );
		$host = (string) preg_replace( '/^www\./i', '', (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$path = rtrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		return '' !== $host ? $host . $path : 'tu sitio';
	}

	/** Las funciones del escritorio que por REST no están cargadas: función => archivo de wp-admin/includes. */
	protected static function load_admin( array $files ) {
		foreach ( $files as $function => $file ) {
			if ( ! function_exists( $function ) && ! class_exists( $function, false ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/' . $file ) ) {
				require_once ABSPATH . 'wp-admin/includes/' . $file;
			}
		}
	}

	/** La definición común de la Ability: sin `additionalProperties` (las claves se validan en el código, con `seal`). */
	protected static function ability( $label, $description, array $properties, $destructive = true ) {
		return array(
			'label'               => $label,
			'description'         => $description,
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'action' ),
				'properties' => array_merge( array( 'action' => array( 'type' => 'string', 'enum' => array_merge( static::READS, static::ACTIONS ) ) ), $properties ),
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( static::class, 'execute' ),
			'permission_callback' => array( static::class, 'permission' ),
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array( 'readonly' => false, 'destructive' => (bool) $destructive, 'idempotent' => false ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			),
		);
	}
}
