<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-digitalisimo-ai-assistant-card.php';

/**
 * El segundo paso de lo delicado por el MCP (decisión del dueño del 2026-12-04: «por el MCP las acciones delicadas sí
 * se pueden hacer, pero con un segundo paso de confirmación», como dar el rol de administrador o quitar usuarios).
 * Regla única, en todos los sitios y sin interruptores, para las herramientas `digitalisimo-ia/*` que cambian algo:
 *
 * - Qué es delicado no se decide aquí: es lo que en el chat del Asistente pide la casilla, o sea la tarjeta que arma el
 *   servidor para esa llamada (Digitalisimo_AI_Assistant_Card::build() con la clase de Digitalisimo_AI_Assistant_Tools::
 *   kind()) cuando trae `ack`. Lo que no lleva casilla sigue en una sola llamada.
 * - La primera llamada (sin `confirm_code`) no hace nada: devuelve el texto y los avisos de esa tarjeta y un código de
 *   un solo uso, con TTL de vida, atado al usuario, al sitio, a la herramienta, a la acción, a la entrada y a lo que el
 *   plan resolvió (bind()). La segunda, con la misma entrada y el código, se ejecuta. Un código vencido, usado, de otra
 *   persona o de otra cosa es un error que dice que no se hizo nada.
 * - En el chat la confirmación sigue siendo la casilla. Por dentro es lo mismo: la tarjeta guarda en `server_input` la
 *   huella de lo que mostró (seal()) y, cuando la persona marca la casilla y confirma, el servidor la cambia por un
 *   código recién emitido (redeem()). El modelo nunca ve un código y no puede saltarse la tarjeta; y si algo cambió
 *   desde que se mostró, el código no vale y no se hace.
 * - Los códigos se guardan como transients con la huella del código (nunca el código): uno por código, y un índice
 *   por persona con el tope de códigos vivos (MAX). Gastar uno es marcarlo como usado con una fila propia en la base
 *   (`INSERT IGNORE`, que sólo logra el primero): no depende de lo que diga delete_transient() ni de una caché de
 *   objetos que siga devolviendo el código.
 *
 * Cada herramienta se envuelve al registrarse (wrap()): admite `confirm_code` en su esquema, lo dice en su descripción
 * (no en las instrucciones del Asistente, que están en su tope de precio) y pasa por gate() antes de ejecutarse.
 *
 * Las herramientas de DIGITALÍSIMO Elements (tienda, Hosting, Tienda) tienen el mismo segundo paso en su plugin
 * (`Digitalisimo\Elements\Mcp\Confirm`), sin que ninguno dependa del otro: se hablan por filtros (shared()). Este
 * plugin le da la tarjeta de cada llamada (`digitalisimo_mcp_confirm_card`: el mismo texto y la misma casilla que el
 * chat) y, en el chat, le pide la huella de lo que la tarjeta muestra (`digitalisimo_mcp_confirm_bind`) y, cuando la
 * persona confirma, un código para ella (`digitalisimo_mcp_confirm_code`): la casilla sigue siendo la confirmación.
 */
final class Digitalisimo_AI_Confirm {
	const FIELD  = 'confirm_code';
	/** La huella que la tarjeta del chat guarda en `server_input` hasta que la persona confirma. */
	const BIND   = 'confirm_bind';
	const TTL    = 900;
	/** Códigos vivos por persona: al pasar de aquí, los más viejos dejan de servir. */
	const MAX    = 20;
	const STORE  = 'digitalisimo_ai_confirm_';
	/** Las marcas de «código usado»: una fila por código gastado, con su vencimiento como valor. */
	const USED   = 'digitalisimo_ai_confirm_used_';
	const ERR    = 'digitalisimo_ia_confirm_';
	/** El resultado de una primera llamada en la bitácora del MCP (`code` de una respuesta con `success` false). */
	const PENDING = 'needs_confirmation';
	const NOTE   = 'Lo delicado va en dos pasos: sin confirm_code no hace nada y devuelve el aviso con un código; con el visto bueno de la persona, repite la misma llamada con confirm_code (un uso, 15 minutos).';
	const AGAIN  = ' No hice nada. Repite la llamada sin confirm_code para ver qué va a pasar y recibir un código nuevo.';

	/** @var array<string,array> Herramientas envueltas: nombre => lo que hace falta para armar su tarjeta y su plan. */
	private static $tools = array();

	/**
	 * La definición de una Ability con el segundo paso puesto. Las que sólo leen (`readonly` estricto) quedan igual.
	 *
	 * @param string $name       Nombre de la Ability.
	 * @param array  $definition Lo que se le pasa a wp_register_ability().
	 * @param callable|null $when Para una herramienta ajena que casi nunca lo pide: con la entrada, qué hay que preguntar antes
	 *                            (`doubt`, el aviso; `state`, a qué queda atado el código) o []. Sin nada que preguntar, sigue de largo.
	 * @return array
	 */
	public static function wrap( $name, array $definition, $when = null ) {
		$name        = (string) $name;
		$annotations = isset( $definition['meta']['annotations'] ) && is_array( $definition['meta']['annotations'] ) ? $definition['meta']['annotations'] : array();
		$execute     = $definition['execute_callback'] ?? null;
		if ( true === ( $annotations['readonly'] ?? null ) || ! is_callable( $execute ) ) {
			return $definition;
		}
		$definition['input_schema']                               = isset( $definition['input_schema'] ) && is_array( $definition['input_schema'] ) ? $definition['input_schema'] : array( 'type' => 'object' );
		$definition['input_schema']['properties']                 = isset( $definition['input_schema']['properties'] ) && is_array( $definition['input_schema']['properties'] ) ? $definition['input_schema']['properties'] : array();
		$definition['input_schema']['properties'][ self::FIELD ] = array( 'type' => 'string', 'maxLength' => 64, 'description' => 'El código que devolvió la primera llamada de un cambio delicado.' );
		$definition['description']                                = rtrim( (string) ( $definition['description'] ?? '' ) ) . ' ' . self::NOTE;
		self::$tools[ $name ] = array(
			'name'        => $name,
			'label'       => (string) ( $definition['label'] ?? '' ),
			'description' => (string) $definition['description'],
			'schema'      => $definition['input_schema'],
			'annotations' => $annotations,
			'class'       => is_array( $execute ) && is_string( $execute[0] ?? null ) ? $execute[0] : '',
			'when'        => $when,
		);
		$definition['execute_callback'] = static function ( $input = null ) use ( $execute, $name ) {
			$clean = self::strip( $input );
			$bad   = self::covered( $clean );
			if ( $bad ) {
				return $bad;
			}
			$stop = self::gate( $name, is_array( $clean ) ? $clean : array(), is_array( $input ) && array_key_exists( self::FIELD, $input ) ? $input[ self::FIELD ] : null );
			return null !== $stop ? $stop : call_user_func( $execute, $clean );
		};
		$permission = $definition['permission_callback'] ?? null;
		if ( is_callable( $permission ) ) {
			// El permiso de cada herramienta arma su plan con la entrada: el código no es parte de ella.
			$definition['permission_callback'] = static function ( $input = null ) use ( $permission ) {
				$clean = self::strip( $input );
				$bad   = self::covered( $clean );
				return $bad ? $bad : call_user_func( $permission, $clean );
			};
		}
		return $definition;
	}

	/**
	 * Lo que el Asistente ve tapado no se puede volver a guardar: escribiría la tapa encima del dato de verdad. Es el
	 * punto común de todas las herramientas que cambian algo (corre antes del plan, o sea antes de la tarjeta, y otra vez
	 * al ejecutar). Aquí va también el rechazo de cualquier otro dato tapado (los correos).
	 *
	 * @return WP_Error|null
	 */
	private static function covered( $input ) {
		if ( class_exists( 'Digitalisimo_AI_Content_Secrets' ) && Digitalisimo_AI_Content_Secrets::masked( $input, false ) ) {
			return new WP_Error( self::ERR . 'masked', Digitalisimo_AI_Content_Secrets::MASKED, array( 'status' => 400 ) );
		}
		// Un correo tapado, aunque is_email() lo acepte. Sólo un dato que es una dirección: un texto que la menciona, no.
		if ( is_array( $input ) && class_exists( 'Digitalisimo_AI_Users' ) && Digitalisimo_AI_Users::has_masked( $input ) ) {
			return self::error( 'masked_email', Digitalisimo_AI_Users::MASKED_NOTE );
		}
		return null;
	}

	/** Lo que hay que preguntar de esa llamada a una herramienta ajena (ver wrap()); [] si nada. */
	private static function when( $name, $input ) {
		$when = self::$tools[ (string) $name ]['when'] ?? null;
		return is_callable( $when ) && is_array( $input ) ? (array) call_user_func( $when, self::strip( $input ) ) : array();
	}

	/** El aviso de esa llamada, para su tarjeta; '' si no lleva. */
	public static function doubt( $name, $input ) {
		return (string) ( self::when( $name, $input )['doubt'] ?? '' );
	}

	/** ¿Esta herramienta tiene el segundo paso puesto? */
	public static function covers( $name ) {
		return isset( self::$tools[ (string) $name ] );
	}

	/**
	 * Para el modelo del chat nada cambia: su catálogo no lleva `confirm_code` ni la nota del segundo paso. Tampoco los
	 * de una herramienta de otro plugin que anuncia el suyo con `meta.digitalisimo.confirm` (`field` y `note`).
	 *
	 * @param array $meta El `meta` de la Ability.
	 * @return array{0:array,1:string} El esquema y la descripción como se le enseñan al modelo del Asistente.
	 */
	public static function for_chat( $name, array $schema, $description, array $meta = array() ) {
		if ( self::covers( $name ) ) {
			// `seal` y `plan_seal` (la huella de una tarjeta) las pone el servidor al confirmar: el modelo no las escribe.
			unset( $schema['properties'][ self::FIELD ], $schema['properties']['seal'], $schema['properties']['plan_seal'] );
			$description = trim( str_replace( self::NOTE, '', (string) $description ) );
			return array( $schema, (string) $description );
		}
		$other = $meta['digitalisimo']['confirm'] ?? null;
		$note  = is_array( $other ) && is_string( $other['note'] ?? null ) && '' !== $other['note'] ? $other['note'] : self::NOTE;
		// Con la marca, o sin ella si la descripción termina con la nota del segundo paso (la de Elements es la misma
		// frase): el campo y la nota son para el MCP. Una herramienta con su propio `confirm_code` y sin esa nota (las
		// guías de Skydropx) queda como está.
		if ( ( is_array( $other ) && self::FIELD === ( $other['field'] ?? '' ) ) || false !== strpos( (string) $description, $note ) ) {
			unset( $schema['properties'][ self::FIELD ] );
			if ( isset( $schema['required'] ) && is_array( $schema['required'] ) ) {
				$schema['required'] = array_values( array_diff( $schema['required'], array( self::FIELD ) ) );
			}
			$description = trim( str_replace( $note, '', (string) $description ) );
		}
		return array( $schema, (string) $description );
	}

	/**
	 * Lo que este plugin le contesta a DIGITALÍSIMO Elements para que sus herramientas delicadas usen la misma tarjeta
	 * y, en el chat, la misma casilla. Sin Elements, nadie pregunta.
	 */
	public static function shared() {
		static $done = false;
		if ( $done || ! function_exists( 'add_filter' ) ) {
			return;
		}
		$done = true;
		add_filter( 'digitalisimo_mcp_confirm_card', array( __CLASS__, 'shared_card' ), 10, 3 );
		add_filter( 'digitalisimo_mcp_confirm_seals', array( __CLASS__, 'seals' ) );
	}

	/** `digitalisimo_mcp_confirm_seals`: este Asistente guarda la huella de la tarjeta y pide el código al confirmar. */
	public static function seals() {
		return true;
	}

	/**
	 * `digitalisimo_mcp_confirm_card`: la tarjeta que el chat armaría para esa llamada a una herramienta de otro plugin
	 * (con su `ack` si pide la casilla), o lo que venía si aquí no se sabe (no existe, o sólo lee).
	 */
	public static function shared_card( $card, $name = '', $input = null ) {
		if ( ! is_string( $name ) || '' === $name || self::covers( $name ) || ! is_array( $input ) || ! function_exists( 'wp_get_ability' ) ) {
			return $card;
		}
		$ability = wp_get_ability( $name );
		if ( ! is_object( $ability ) ) {
			return $card;
		}
		$meta   = (array) $ability->get_meta();
		$schema = $ability->get_input_schema();
		list( $schema, $description ) = self::for_chat( $name, is_array( $schema ) ? $schema : array(), (string) $ability->get_description(), $meta );
		$entry = array(
			'name'        => $name,
			'label'       => (string) $ability->get_label(),
			'description' => $description,
			'schema'      => $schema,
			'annotations' => isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) ? $meta['annotations'] : array(),
		);
		$input = self::strip( $input );
		$kind  = Digitalisimo_AI_Assistant_Tools::kind( $entry, $input );
		return 'read' === $kind ? $card : self::build( $entry, $input, $kind );
	}

	/**
	 * Antes de ejecutar: null si la llamada sigue (no pide casilla, o trae un código que vale); si no, lo que se
	 * devuelve sin ejecutar nada: la primera respuesta (texto y código) o el error.
	 *
	 * @param string $name  Nombre de la Ability.
	 * @param array  $input La entrada, ya sin el código.
	 * @param mixed  $code  El `confirm_code` que llegó, o null.
	 * @return array|WP_Error|null
	 */
	public static function gate( $name, array $input, $code = null ) {
		try {
			$card = self::card( $name, $input );
		} catch ( \Throwable $e ) {
			return self::error( 'unknown', 'No pude comprobar si este cambio pide confirmación, así que no lo hice. No se hizo nada.' );
		}
		if ( null === $card && ( null === $code || '' === $code ) ) {
			return null;
		}
		if ( null === $code || '' === $code ) {
			if ( self::in_chat( $name ) ) {
				// En el chat el código lo pone el servidor al confirmar la tarjeta con su casilla: sin él, nada.
				return self::error( 'card', 'Este cambio se confirma marcando la casilla de su tarjeta, y esa tarjeta ya no corresponde a lo que se haría. No se hizo nada: pídelo otra vez para ver la tarjeta de nuevo.' );
			}
			return self::ask( $name, $input, $card );
		}
		$why = self::take( $code, self::bind( $name, $input ) );
		if ( '' === $why ) {
			return null;
		}
		if ( null === $card ) {
			// Lo que se haría AHORA no pide casilla. Un código de más (inventado, vencido, ya usado o ajeno) no estorba,
			// como siempre; pero un código VIVO de esta persona que era para otra cosa es el de una tarjeta con casilla
			// cuyo cambio ya no es el que se mostró (el sitio cambió entretanto): seguir de largo podía pisar lo que hizo
			// otra persona. Entonces no se hace. En el chat el código lo puso este servidor al confirmar una tarjeta con
			// casilla: si no vale, por lo que sea, esa tarjeta ya no es la de este cambio.
			if ( 'changed' !== $why && ! self::in_chat( $name ) ) {
				return null;
			}
		}
		if ( self::in_chat( $name ) ) {
			return self::error( 'changed', 'Desde que te mostré este cambio, algo de lo que decía la tarjeta cambió en tu sitio. No se hizo nada: pídelo otra vez para ver la tarjeta de nuevo.' );
		}
		$texts = array(
			'format'  => 'Ese confirm_code no es un código de confirmación: es el que devolvió la primera llamada (16 letras y números).',
			'missing' => 'Ese confirm_code no existe, ya se usó o venció (sirve una sola vez y dura ' . (int) ( self::TTL / 60 ) . ' minutos).',
			'user'    => 'Ese confirm_code lo pidió otra persona: no sirve con tu usuario.',
			'changed' => 'Ese confirm_code era para otra cosa: lo que pides ahora no es exactamente lo que se mostró (cambió algún dato de la llamada o algo del sitio).',
		);
		return self::error( $why, $texts[ $why ] . self::AGAIN );
	}

	/** ¿Es la respuesta de una primera llamada (nada hecho, falta confirmar)? */
	public static function is_pending( $result ) {
		return is_array( $result ) && true === ( $result['needs_confirmation'] ?? null ) && self::PENDING === ( $result['code'] ?? null );
	}

	/**
	 * Al proponer una acción en el chat: si su tarjeta pide casilla, guarda con ella (`server_input`) la huella de lo
	 * que muestra. No emite ningún código todavía.
	 */
	public static function seal( $name, $input, array $card ) {
		if ( ! self::covers( $name ) ) {
			// Una herramienta de DIGITALÍSIMO Elements con su propio segundo paso: la huella la calcula ese plugin (y sólo
			// si esa llamada lo pide). Lo demás (las guías de Skydropx, con su código propio) queda como venía.
			$bind = is_array( $input ) ? apply_filters( 'digitalisimo_mcp_confirm_bind', null, (string) $name, (array) Digitalisimo_AI_Assistant_Tools::marca_in( self::strip( $input ) ) ) : null;
			if ( isset( $card['server_input'] ) && is_array( $card['server_input'] ) ) {
				// La huella sólo la pone este servidor, aquí: la que traiga la tarjeta de otro plugin no cuenta.
				unset( $card['server_input'][ self::BIND ] );
			}
			if ( is_string( $bind ) && 1 === preg_match( '/^[a-f0-9]{64}$/', $bind ) ) {
				$card['server_input'] = isset( $card['server_input'] ) && is_array( $card['server_input'] ) ? $card['server_input'] : array();
				unset( $card['server_input'][ self::FIELD ] );
				$card['server_input'][ self::BIND ] = $bind;
			}
			return $card;
		}
		// La huella sólo la pone este servidor, y sólo en lo que pide casilla.
		$card['server_input'] = isset( $card['server_input'] ) && is_array( $card['server_input'] ) ? $card['server_input'] : array();
		unset( $card['server_input'][ self::BIND ], $card['server_input'][ self::FIELD ] );
		if ( ! empty( $card['ack'] ) && is_array( $input ) ) {
			$card['server_input'][ self::BIND ] = self::bind( $name, (array) Digitalisimo_AI_Assistant_Tools::marca_in( self::strip( $input ) ) );
		}
		return $card;
	}

	/**
	 * Al confirmar en el chat (la persona ya marcó la casilla y el servidor lo comprobó): cambia la huella guardada por
	 * un código recién emitido para ella. Lo que no trae huella queda igual.
	 *
	 * @param string $name  Nombre de la Ability.
	 * @param array  $extra El `server_input` guardado con la acción.
	 * @return array Lo que se agrega a la entrada al ejecutar.
	 */
	public static function redeem( $name, array $extra ) {
		if ( ! self::covers( $name ) ) {
			// La huella que guardó seal() para una herramienta de DIGITALÍSIMO Elements: el código lo emite ese plugin.
			$bind = $extra[ self::BIND ] ?? null;
			if ( is_string( $bind ) && 1 === preg_match( '/^[a-f0-9]{64}$/', $bind ) ) {
				unset( $extra[ self::BIND ], $extra[ self::FIELD ] );
				$code = apply_filters( 'digitalisimo_mcp_confirm_code', null, (string) $name, $bind );
				if ( is_string( $code ) && 1 === preg_match( '/^[a-f0-9]{16}$/', $code ) ) {
					$extra[ self::FIELD ] = $code;
				}
			}
			return $extra;
		}
		$bind = $extra[ self::BIND ] ?? null;
		unset( $extra[ self::BIND ], $extra[ self::FIELD ] );
		if ( is_string( $bind ) && 1 === preg_match( '/^[a-f0-9]{64}$/', $bind ) ) {
			$extra[ self::FIELD ] = self::issue( $bind );
		}
		return $extra;
	}

	/* ------------------------------------------------------------------ */
	/* Qué pide casilla y qué se le dice a quien llama.                     */
	/* ------------------------------------------------------------------ */

	/** La tarjeta de esa llamada si en el chat pediría la casilla; null si no la pide (o si sólo lee). */
	private static function card( $name, array $input ) {
		$entry = self::$tools[ (string) $name ] ?? null;
		if ( ! $entry || ( $entry['when'] && '' === self::doubt( $name, $input ) ) ) {
			return null;
		}
		$kind = Digitalisimo_AI_Assistant_Tools::kind( $entry, $input );
		if ( 'read' === $kind ) {
			return null;
		}
		$card = self::build( $entry, $input, $kind );
		return ! empty( $card['ack'] ) ? $card : null;
	}

	/** Esa tarjeta se le contesta a un modelo: los correos, siempre tapados (Digitalisimo_AI_Users::for_model()). */
	private static function build( array $entry, $input, $kind ) {
		$make = function () use ( $entry, $input, $kind ) {
			return Digitalisimo_AI_Assistant_Card::build( $entry, $input, $kind );
		};
		return class_exists( 'Digitalisimo_AI_Users' ) ? Digitalisimo_AI_Users::for_model( $make ) : $make();
	}

	/** La primera respuesta: nada hecho, lo que dice la tarjeta y el código para la segunda llamada. */
	private static function ask( $name, array $input, array $card ) {
		$minutes = (int) ( self::TTL / 60 );
		$out     = array(
			'done'               => false,
			'needs_confirmation' => true,
			'success'            => false,
			'code'               => self::PENDING,
			'text'               => (string) ( $card['text'] ?? '' ),
			'final'              => (string) ( $card['final'] ?? '' ),
			'can_undo'           => ! empty( $card['undo'] ),
			'warnings'           => array_values( array_map( 'strval', (array) ( $card['warnings'] ?? array() ) ) ),
			'confirm_label'      => (string) ( $card['ack_label'] ?? '' ),
			self::FIELD          => self::issue( self::bind( $name, $input ) ),
			'expires_in_minutes' => $minutes,
			'notice'             => 'No hice nada todavía. Enséñale a la persona este texto tal cual, con su aviso, y sólo si dice que sí repite exactamente la misma llamada agregando confirm_code (sirve una sola vez y dura ' . $minutes . ' minutos).',
		);
		$details = array_values( array_filter( (array) ( $card['details'] ?? array() ), 'is_array' ) );
		if ( $details ) {
			$out['details'] = $details;
		}
		return $out;
	}

	/** ¿La llamada viene de una tarjeta que la persona confirmó en el chat del Asistente? */
	private static function in_chat( $name ) {
		return class_exists( 'Digitalisimo_AI_Assistant_Context', false ) && Digitalisimo_AI_Assistant_Context::allows( $name );
	}

	private static function strip( $input ) {
		if ( is_array( $input ) ) {
			unset( $input[ self::FIELD ] );
		}
		return $input;
	}

	private static function error( $code, $message ) {
		return new WP_Error( self::ERR . $code, $message, array( 'status' => 422 ) );
	}

	/* ------------------------------------------------------------------ */
	/* La huella de lo que se va a hacer.                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * A qué queda atado un código: el sitio, la persona, la herramienta, la acción, la entrada tal cual y lo que el plan
	 * de la herramienta resolvió con ella (a quién se quita, a quién pasa su contenido, qué se borra…). Si algo de eso
	 * cambia entre la primera llamada y la segunda, la huella es otra.
	 */
	public static function bind( $name, array $input ) {
		// La huella propia de una tarjeta (`seal`) la agrega el servidor al confirmar: no es parte de lo que se pidió.
		unset( $input['seal'], $input['plan_seal'] );
		$parts = array(
			function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1,
			(int) get_current_user_id(),
			(string) $name,
			is_scalar( $input['action'] ?? null ) ? (string) $input['action'] : '',
			self::normal( $input ),
			self::resolved( $name, $input ),
		);
		$json = wp_json_encode( $parts );
		// Sin JSON (un texto mal codificado) la huella no puede quedar vacía: sería la misma para cualquier pedido.
		return hash( 'sha256', is_string( $json ) && '' !== $json ? $json : serialize( $parts ) );
	}

	/** La entrada con sus claves en orden: el mismo pedido da la misma huella aunque llegue en otro orden. */
	private static function normal( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$value = array_map( array( __CLASS__, 'normal' ), $value );
		if ( array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
			ksort( $value );
		}
		return $value;
	}

	/** Lo que resolvió el plan de la herramienta (el mismo que arma al ejecutar), reducido; null si no tiene plan. */
	private static function resolved( $name, array $input ) {
		if ( ! empty( self::$tools[ (string) $name ]['when'] ) ) {
			return md5( (string) wp_json_encode( self::when( $name, $input ) ) );
		}
		$class  = (string) ( self::$tools[ (string) $name ]['class'] ?? '' );
		$action = is_scalar( $input['action'] ?? null ) ? (string) $input['action'] : '';
		if ( '' === $class || ! class_exists( $class ) ) {
			return null;
		}
		$method = 'plan';
		if ( 'undo' === $action && is_callable( array( $class, 'undo_plan' ) ) ) {
			$method = 'undo_plan';
		} elseif ( defined( $class . '::TERM_ACTIONS' ) && in_array( $action, (array) constant( $class . '::TERM_ACTIONS' ), true ) ) {
			$method = 'term_plan';
		}
		if ( ! is_callable( array( $class, $method ) ) ) {
			return null;
		}
		try {
			$plan = call_user_func( array( $class, $method ), $input );
			// Una herramienta cuyo plan lleva «ahora» (la fecha con que se publicaría) lo quita aquí: confirm_plan().
			if ( is_array( $plan ) && is_callable( array( $class, 'confirm_plan' ) ) ) {
				$plan = call_user_func( array( $class, 'confirm_plan' ), $plan );
			}
			return self::reduce( $plan );
		} catch ( \Throwable $e ) {
			return 'error';
		}
	}

	/**
	 * Un plan como dato estable: de cada objeto (usuario, entrada, término, comentario) sólo quién es; lo demás, tal
	 * cual. Nada se mide contra el reloj: la hora o la fecha de un cambio guardado entra con su valor (antes, una de
	 * hace menos de diez minutos entraba como «ahora» y la huella cambiaba sola al pasar ese rato). El plan que lleva
	 * la hora de este instante la quita su herramienta (confirm_plan()).
	 */
	private static function reduce( $value, $depth = 0 ) {
		if ( is_wp_error( $value ) ) {
			return array( 'error' => (string) $value->get_error_code() );
		}
		if ( is_object( $value ) ) {
			foreach ( array( 'ID', 'term_id', 'comment_ID', 'id', 'name' ) as $key ) {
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
				$out[ $key ] = self::reduce( $item, $depth + 1 );
			}
			return $out;
		}
		return is_scalar( $value ) || null === $value ? $value : 'otro';
	}

	/* ------------------------------------------------------------------ */
	/* Los códigos.                                                         */
	/* ------------------------------------------------------------------ */

	/** Emite un código para una huella. Se guarda la huella del código, nunca el código. */
	private static function issue( $bind ) {
		$code    = bin2hex( random_bytes( 8 ) );
		$user    = (int) get_current_user_id();
		$key     = self::key( $code );
		$expires = time() + self::TTL;
		set_transient( $key, array( 'user' => $user, 'bind' => (string) $bind, 'expires' => $expires ), self::TTL );
		// El índice de la persona: sólo para el tope de códigos vivos.
		$index = get_transient( self::STORE . 'u' . $user );
		$index = array_filter(
			is_array( $index ) ? $index : array(),
			function ( $until ) {
				return (int) $until >= time();
			}
		);
		$index[ $key ] = $expires;
		while ( count( $index ) > self::MAX ) {
			reset( $index );
			$old = (string) key( $index );
			unset( $index[ $old ] );
			delete_transient( $old );
		}
		set_transient( self::STORE . 'u' . $user, $index, self::TTL );
		self::sweep();
		return $code;
	}

	/**
	 * Gasta un código: '' si vale para esta persona y esta huella; si no, por qué no (`format`, `missing`, `user` o
	 * `changed`). Se gasta al comprobarlo, sirva o no (salvo el de otra persona, que no es suyo para gastarlo), y vale
	 * sólo para quien logra marcarlo como usado (claim()): dos llamadas a la vez con el mismo código no pasan las dos.
	 */
	private static function take( $code, $bind ) {
		if ( ! is_string( $code ) || 1 !== preg_match( '/^[a-f0-9]{16}$/', $code ) ) {
			return 'format';
		}
		$key   = self::key( $code );
		$saved = get_transient( $key );
		if ( ! is_array( $saved ) || ! isset( $saved['user'], $saved['bind'], $saved['expires'] ) ) {
			return 'missing';
		}
		if ( (int) $saved['user'] !== (int) get_current_user_id() ) {
			return 'user';
		}
		$first = self::claim( $key, (int) $saved['expires'] );
		delete_transient( $key );
		if ( ! $first || time() > (int) $saved['expires'] ) {
			return 'missing';
		}
		// Ya no cuenta para el tope de códigos vivos de la persona.
		$index = get_transient( self::STORE . 'u' . (int) $saved['user'] );
		if ( is_array( $index ) && isset( $index[ $key ] ) ) {
			unset( $index[ $key ] );
			set_transient( self::STORE . 'u' . (int) $saved['user'], $index, self::TTL );
		}
		return hash_equals( (string) $saved['bind'], (string) $bind ) ? '' : 'changed';
	}

	/**
	 * Marca un código como usado; true sólo para quien lo logra primero. Es una fila propia en la tabla de opciones con
	 * `INSERT IGNORE` (el candado de WP_Upgrader::create_lock()): atómico en la base, con o sin caché de objetos, y sin
	 * depender de lo que devuelva delete_transient() (add_option() no sirve: hace `ON DUPLICATE KEY UPDATE`). El valor es
	 * cuándo vence el código; sweep() borra las marcas vencidas.
	 */
	private static function claim( $key, $expires ) {
		global $wpdb;
		$name = self::USED . substr( (string) $key, strlen( self::STORE ) );
		if ( isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->options ) && method_exists( $wpdb, 'query' ) && method_exists( $wpdb, 'prepare' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- candado atómico; la tabla es la de opciones del sitio.
			return 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, (string) (int) $expires ) );
		}
		// Sin base de datos a la mano (no pasa en WordPress): al menos no vale dos veces seguidas.
		return function_exists( 'add_option' ) && (bool) add_option( $name, (string) (int) $expires, '', false );
	}

	/** Borra las marcas de códigos usados que ya vencieron (el código ya no existe: la marca no hace falta). */
	private static function sweep() {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! isset( $wpdb->options ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'esc_like' ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- limpieza por prefijo de las marcas propias.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d", $wpdb->esc_like( self::USED ) . '%', time() - 60 ) );
	}

	private static function key( $code ) {
		return self::STORE . substr( hash_hmac( 'sha256', (string) $code, function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : self::STORE ), 0, 40 );
	}
}

// Con DIGITALÍSIMO Elements: sus herramientas delicadas usan la misma tarjeta y la casilla del chat.
Digitalisimo_AI_Confirm::shared();
