<?php
namespace Digitalisimo\Elements\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * El segundo paso de lo delicado en las herramientas de DIGITALÍSIMO Elements del MCP (decisiones del dueño del
 * 2026-12-04: «las acciones delicadas por el MCP sí se pueden hacer, pero confirmando» y «todo lo que afecte las
 * finanzas se pregunta y se dice claro»). El mismo contrato que `Digitalisimo_AI_Confirm` de IA Tools, sin depender de
 * ese plugin (cada uno puede estar sin el otro):
 *
 * - Qué es delicado es lo que en el chat del Asistente pide la casilla. Cada módulo lo sabe decir de sus herramientas
 *   sin IA Tools (`SPECS`: la tienda, Hosting y Tienda), y con IA Tools activo manda además su tarjeta (filtro
 *   `digitalisimo_mcp_confirm_card`): basta que uno de los dos lo marque. `tests/elements-mcp-confirmar.php` comprueba
 *   que las reglas de los módulos y la tarjeta dicen lo mismo, acción por acción.
 * - La primera llamada (sin `confirm_code`) no hace nada: devuelve en llano qué va a pasar (el texto de la tarjeta si
 *   IA Tools está, o el del módulo), si se puede deshacer y un código de un solo uso que dura `TTL`, atado al sitio, a
 *   la persona, a la herramienta, a la acción, a la entrada y a lo que el módulo resolvió con ella (la ruta, el cambio
 *   que se deshace, de quién es la cuenta). La segunda, con la misma entrada y el código, se ejecuta. Vencido, usado,
 *   de otra persona o de otros datos: un error que dice que no se hizo nada.
 * - Sólo se pregunta por lo que de verdad se haría: una entrada que no vale, sin permiso, una simulación (`dry_run`) o
 *   una lectura siguen su camino de siempre y responden lo de siempre.
 * - En el chat del Asistente nada cambia para la persona: la casilla es la confirmación. Por dentro, IA Tools pide
 *   aquí la huella de lo que muestra la tarjeta (`digitalisimo_mcp_confirm_bind`) y, al confirmar, un código para ella
 *   (`digitalisimo_mcp_confirm_code`); el modelo nunca lo ve. Con un IA Tools anterior a ese acuerdo (no responde a
 *   `digitalisimo_mcp_confirm_seals`), la tarjeta confirmada en su contexto vale como hasta ahora.
 * - Los códigos se guardan como transients con la huella del código (nunca el código) y un índice por persona con el
 *   tope de códigos vivos (`MAX`). Gastar uno es marcarlo como usado con una fila propia (`INSERT IGNORE`, que sólo
 *   logra el primero): no depende de lo que devuelva `delete_transient()` ni de una caché de objetos.
 * - Las guías de Skydropx tienen su propio código (`Skydropx_Labels`) y no pasan por aquí.
 */
final class Confirm {
	const FIELD   = 'confirm_code';
	const TTL     = 900;
	/** Códigos vivos por persona: al pasar de aquí, los más viejos dejan de servir. */
	const MAX     = 20;
	const STORE   = 'digitalisimo_mcp_confirm_';
	/** Las marcas de «código usado»: una fila por código gastado, con su vencimiento como valor. */
	const USED    = 'digitalisimo_mcp_confirm_used_';
	const ERR     = 'digitalisimo_mcp_confirm_';
	/** El resultado de una primera llamada en la bitácora del MCP (`code` de una respuesta con `success` false). */
	const PENDING = 'needs_confirmation';
	const NOTE    = 'Lo delicado va en dos pasos: sin confirm_code no hace nada y devuelve el aviso con un código; con el visto bueno de la persona, repite la misma llamada con confirm_code (un uso, 15 minutos).';
	const AGAIN   = ' No hice nada. Repite la llamada sin confirm_code para ver qué va a pasar y recibir un código nuevo.';

	/**
	 * Quién dice, en cada espacio de nombres, si una llamada pide el segundo paso: `confirm_spec( $tool, $input )` del
	 * ejecutor de su módulo (sólo si está cargado). Devuelve null si la llamada no es un cambio que se vaya a hacer
	 * (lee, simula, no vale o no hay permiso), o `needs` (¿lo pide?), `text`, `final`, `label`, `undo` y `resolved`.
	 */
	const SPECS = array(
		'digitalisimo-woo/'     => array( 'Digitalisimo\\Elements\\Woo\\Mcp\\Executor', 'confirm_spec' ),
		'digitalisimo-hosting/' => array( 'Digitalisimo\\Elements\\Hosting\\Mcp\\Executor', 'confirm_spec' ),
		'digitalisimo-store/'   => array( 'Digitalisimo\\Elements\\Store\\Mcp\\Executor', 'confirm_spec' ),
	);

	/** @var bool */
	private static $initialized = false;

	/** Lo que IA Tools le pide a este plugin para que la casilla del chat sea el mismo segundo paso. */
	public static function init(): void {
		if ( self::$initialized || ! function_exists( 'add_filter' ) ) {
			return;
		}
		self::$initialized = true;
		add_filter( 'digitalisimo_mcp_confirm_bind', array( __CLASS__, 'bind_filter' ), 10, 3 );
		add_filter( 'digitalisimo_mcp_confirm_code', array( __CLASS__, 'code_filter' ), 10, 3 );
	}

	/**
	 * La definición de una herramienta con el segundo paso anunciado: `confirm_code` en su esquema, la nota en su
	 * descripción y la marca `meta.digitalisimo.confirm` (con ella, el chat del Asistente no le enseña ninguna de las
	 * dos cosas a su modelo).
	 */
	public static function announce( array $definition ): array {
		$schema                                = isset( $definition['input_schema'] ) && is_array( $definition['input_schema'] ) ? $definition['input_schema'] : array( 'type' => 'object' );
		$schema['properties']                  = isset( $schema['properties'] ) && is_array( $schema['properties'] ) ? $schema['properties'] : array();
		$schema['properties'][ self::FIELD ]   = array(
			'type'        => 'string',
			'maxLength'   => 64,
			'description' => 'El código que devolvió la primera llamada de un cambio delicado.',
		);
		$definition['input_schema']            = $schema;
		$definition['description']             = rtrim( (string) ( $definition['description'] ?? '' ) ) . ' ' . self::NOTE;
		$definition['meta']                    = isset( $definition['meta'] ) && is_array( $definition['meta'] ) ? $definition['meta'] : array();
		$definition['meta']['digitalisimo']    = isset( $definition['meta']['digitalisimo'] ) && is_array( $definition['meta']['digitalisimo'] ) ? $definition['meta']['digitalisimo'] : array();
		$definition['meta']['digitalisimo']['confirm'] = array(
			'field' => self::FIELD,
			'note'  => self::NOTE,
		);
		return $definition;
	}

	/** ¿Esta herramienta pasa por aquí? */
	public static function covers( $name ): bool {
		return null !== self::resolver( (string) $name );
	}

	/** La entrada sin el código (lo que ve el permiso, el enrutador y la bitácora de cada módulo). */
	public static function strip( $input ) {
		if ( is_array( $input ) ) {
			unset( $input[ self::FIELD ] );
		}
		return $input;
	}

	/**
	 * Una llamada por el MCP: si pide el segundo paso y no trae un código que valga, devuelve la primera respuesta o el
	 * error sin ejecutar nada; si no, ejecuta `$run` con la entrada ya sin el código.
	 *
	 * @param string   $name  Nombre de la ability.
	 * @param mixed    $input Entrada del cliente.
	 * @param callable $run   `function( $input )`: la ejecución de siempre.
	 * @return mixed
	 */
	public static function call( string $name, $input, callable $run ) {
		if ( is_object( $input ) ) {
			$input = json_decode( (string) wp_json_encode( $input ), true );
		}
		$code  = is_array( $input ) && array_key_exists( self::FIELD, $input ) ? $input[ self::FIELD ] : null;
		$clean = self::strip( $input );
		$stop  = self::gate( $name, is_array( $clean ) ? $clean : array(), $code );
		return null !== $stop ? $stop : call_user_func( $run, $clean );
	}

	/**
	 * Antes de ejecutar: null si la llamada sigue (no pide el segundo paso, o trae un código que vale); si no, lo que se
	 * devuelve sin ejecutar nada: la primera respuesta (texto y código) o el error.
	 *
	 * @param string $name  Nombre de la ability.
	 * @param array  $input La entrada, ya sin el código.
	 * @param mixed  $code  El `confirm_code` que llegó, o null.
	 * @return array|\WP_Error|null
	 */
	public static function gate( string $name, array $input, $code = null ) {
		try {
			$ask = self::needs( $name, $input );
		} catch ( \Throwable $e ) {
			return self::error( 'unknown', 'No pude comprobar si este cambio pide confirmación, así que no lo hice. No se hizo nada.' );
		}
		if ( null === $ask ) {
			return null;
		}
		$chat = self::in_chat( $name );
		$bind = self::bind( $name, $input, $ask['resolved'] );
		if ( null === $code || '' === $code ) {
			if ( ! $chat ) {
				return self::ask( $ask, $bind );
			}
			// En el chat el código lo pone IA Tools al confirmar la tarjeta con su casilla. Uno anterior a ese acuerdo
			// no lo pone: ahí la tarjeta ya confirmada en su contexto es la confirmación, como hasta ahora.
			if ( ! apply_filters( 'digitalisimo_mcp_confirm_seals', false ) ) {
				return null;
			}
			return self::error( 'card', 'Este cambio se confirma marcando la casilla de su tarjeta, y esa tarjeta ya no corresponde a lo que se haría. No se hizo nada: pídelo otra vez para ver la tarjeta de nuevo.' );
		}
		$why = self::take( $code, $bind );
		if ( '' === $why ) {
			return null;
		}
		if ( $chat ) {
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
	public static function is_pending( $result ): bool {
		return is_array( $result ) && true === ( $result['needs_confirmation'] ?? null ) && self::PENDING === ( $result['code'] ?? null );
	}

	/**
	 * `digitalisimo_mcp_confirm_bind` (IA Tools, al proponer una acción en el chat): la huella de esa llamada si aquí
	 * pide el segundo paso; si no, lo que venía. No emite ningún código.
	 */
	public static function bind_filter( $bind, $name = '', $input = null ) {
		if ( ! is_string( $name ) || ! self::covers( $name ) || ! is_array( $input ) ) {
			return $bind;
		}
		try {
			$input = self::strip( $input );
			$ask   = self::needs( $name, $input );
			return null === $ask ? $bind : self::bind( $name, $input, $ask['resolved'] );
		} catch ( \Throwable $e ) {
			return $bind;
		}
	}

	/**
	 * `digitalisimo_mcp_confirm_code` (IA Tools, cuando la persona ya marcó la casilla y el servidor lo comprobó): un
	 * código recién emitido para esa huella. Sólo código del servidor llega aquí; el modelo no llama filtros.
	 */
	public static function code_filter( $code, $name = '', $bind = '' ) {
		if ( ! is_string( $name ) || ! self::covers( $name ) || ! is_string( $bind ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $bind ) ) {
			return $code;
		}
		return self::issue( $bind );
	}

	/* ------------------------------------------------------------------ */
	/* Qué pide el segundo paso y qué se le dice a quien llama.             */
	/* ------------------------------------------------------------------ */

	/** El ejecutor que sabe de esa herramienta: [llamable, nombre corto], o null. */
	private static function resolver( string $name ) {
		foreach ( self::SPECS as $prefix => $callable ) {
			if ( 0 === strpos( $name, $prefix ) && is_callable( $callable ) ) {
				return array( $callable, substr( $name, strlen( $prefix ) ) );
			}
		}
		return null;
	}

	/**
	 * Lo que se le dirá a quien llama si esta llamada pide el segundo paso (`text`, `final`, `label`, `undo`, `warnings`,
	 * `details` y `resolved`), o null si no lo pide. Lo pide si lo dice su módulo o si lo dice la tarjeta del Asistente.
	 */
	private static function needs( string $name, array $input ) {
		$resolver = self::resolver( $name );
		if ( null === $resolver ) {
			return null;
		}
		$spec = call_user_func( $resolver[0], $resolver[1], $input );
		if ( ! is_array( $spec ) ) {
			// No es un cambio que se vaya a hacer: la herramienta responde lo de siempre (su error, su lectura).
			return null;
		}
		$card = apply_filters( 'digitalisimo_mcp_confirm_card', null, $name, $input );
		$card = is_array( $card ) && is_string( $card['text'] ?? null ) && '' !== trim( $card['text'] ) ? $card : null;
		if ( empty( $spec['needs'] ) && ( null === $card || empty( $card['ack'] ) ) ) {
			return null;
		}
		$from = null !== $card ? $card : $spec;
		return array(
			'text'     => (string) ( $from['text'] ?? '' ),
			'final'    => (string) ( $from['final'] ?? '' ),
			'label'    => (string) ( null !== $card ? ( $card['ack_label'] ?? '' ) : ( $spec['label'] ?? '' ) ),
			'undo'     => ! empty( $from['undo'] ),
			'warnings' => null !== $card ? array_values( array_map( 'strval', (array) ( $card['warnings'] ?? array() ) ) ) : array(),
			'details'  => null !== $card ? array_values( array_filter( (array) ( $card['details'] ?? array() ), 'is_array' ) ) : array(),
			'resolved' => $spec['resolved'] ?? null,
		);
	}

	/** La primera respuesta: nada hecho, lo que va a pasar y el código para la segunda llamada. */
	private static function ask( array $ask, string $bind ): array {
		$minutes = (int) ( self::TTL / 60 );
		$out     = array(
			'done'               => false,
			'needs_confirmation' => true,
			'success'            => false,
			'code'               => self::PENDING,
			'text'               => $ask['text'],
			'final'              => $ask['final'],
			'can_undo'           => $ask['undo'],
			'warnings'           => $ask['warnings'],
			'confirm_label'      => '' !== $ask['label'] ? $ask['label'] : 'Sí, entiendo y quiero hacerlo.',
			self::FIELD          => self::issue( $bind ),
			'expires_in_minutes' => $minutes,
			'notice'             => 'No hice nada todavía. Enséñale a la persona este texto tal cual, con su aviso, y sólo si dice que sí repite exactamente la misma llamada agregando confirm_code (sirve una sola vez y dura ' . $minutes . ' minutos).',
		);
		if ( $ask['details'] ) {
			$out['details'] = $ask['details'];
		}
		return $out;
	}

	/** ¿La llamada viene de una tarjeta que la persona confirmó en el chat del Asistente de IA Tools? */
	private static function in_chat( string $name ): bool {
		$context = 'Digitalisimo_AI_Assistant_Context';
		return class_exists( $context, false ) && is_callable( array( $context, 'allows' ) ) && true === call_user_func( array( $context, 'allows' ), $name );
	}

	private static function error( string $code, string $message ): \WP_Error {
		return new \WP_Error( self::ERR . $code, $message, array( 'status' => 422 ) );
	}

	/* ------------------------------------------------------------------ */
	/* La huella de lo que se va a hacer.                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * A qué queda atado un código: el sitio, la persona, la herramienta, la acción, la entrada tal cual y lo que el
	 * módulo resolvió con ella. Si algo de eso cambia entre la primera llamada y la segunda, la huella es otra. Nada se
	 * mide contra el reloj.
	 */
	private static function bind( string $name, array $input, $resolved ): string {
		$parts = array(
			function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1,
			(int) get_current_user_id(),
			$name,
			is_scalar( $input['action'] ?? null ) ? (string) $input['action'] : '',
			self::normal( $input ),
			self::normal( $resolved ),
		);
		$json = wp_json_encode( $parts );
		// Sin JSON (un texto mal codificado) la huella no puede quedar vacía: sería la misma para cualquier pedido.
		return hash( 'sha256', is_string( $json ) && '' !== $json ? $json : serialize( $parts ) );
	}

	/** Un valor con sus claves en orden: el mismo pedido da la misma huella aunque llegue en otro orden. */
	private static function normal( $value ) {
		if ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$value = array_map( array( __CLASS__, 'normal' ), $value );
		if ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
			ksort( $value );
		}
		return $value;
	}

	/* ------------------------------------------------------------------ */
	/* Los códigos.                                                         */
	/* ------------------------------------------------------------------ */

	/** Emite un código para una huella. Se guarda la huella del código, nunca el código. */
	private static function issue( string $bind ): string {
		$code    = bin2hex( random_bytes( 8 ) );
		$user    = (int) get_current_user_id();
		$key     = self::key( $code );
		$expires = time() + self::TTL;
		set_transient(
			$key,
			array(
				'user'    => $user,
				'bind'    => $bind,
				'expires' => $expires,
			),
			self::TTL
		);
		// El índice de la persona: sólo para el tope de códigos vivos.
		$index = get_transient( self::STORE . 'u' . $user );
		$index = array_filter(
			is_array( $index ) ? $index : array(),
			static function ( $until ) {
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
	 * sólo para quien logra marcarlo como usado (`claim()`): dos llamadas a la vez con el mismo código no pasan las dos.
	 */
	private static function take( $code, string $bind ): string {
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
		return hash_equals( (string) $saved['bind'], $bind ) ? '' : 'changed';
	}

	/**
	 * Marca un código como usado; true sólo para quien lo logra primero. Una fila propia en la tabla de opciones con
	 * `INSERT IGNORE` (el candado de `WP_Upgrader::create_lock()`): atómico en la base, con o sin caché de objetos, y sin
	 * depender de lo que devuelva `delete_transient()` (`add_option()` no sirve: hace `ON DUPLICATE KEY UPDATE`). El
	 * valor es cuándo vence el código; `sweep()` borra las marcas vencidas.
	 */
	private static function claim( string $key, int $expires ): bool {
		global $wpdb;
		$name = self::USED . substr( $key, strlen( self::STORE ) );
		if ( isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->options ) && method_exists( $wpdb, 'query' ) && method_exists( $wpdb, 'prepare' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- candado atómico; la tabla es la de opciones del sitio.
			return 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, (string) $expires ) );
		}
		// Sin base de datos a la mano (no pasa en WordPress): al menos no vale dos veces seguidas.
		return function_exists( 'add_option' ) && (bool) add_option( $name, (string) $expires, '', false );
	}

	/** Borra las marcas de códigos usados que ya vencieron (el código ya no existe: la marca no hace falta). */
	private static function sweep(): void {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! isset( $wpdb->options ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'esc_like' ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- limpieza por prefijo de las marcas propias.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d", $wpdb->esc_like( self::USED ) . '%', time() - 60 ) );
	}

	private static function key( string $code ): string {
		return self::STORE . substr( hash_hmac( 'sha256', $code, function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : self::STORE ), 0, 40 );
	}

	/** Para las pruebas. */
	public static function reset(): void {
		self::$initialized = false;
	}
}
