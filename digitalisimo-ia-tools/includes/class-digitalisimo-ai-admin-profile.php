<?php
defined( 'ABSPATH' ) || exit;

/**
 * El perfil de una persona y sus contraseñas de aplicación desde el Asistente y el MCP del sitio (D-0072: «una
 * limitación es un defecto»). Lo que hacen las pantallas «Perfil» y «Editar usuario» del escritorio:
 *
 * - `get`: nombre, apellido, alias, nombre a mostrar (con las combinaciones que ofrece la pantalla), correo (y el que
 *   espera confirmación), web, biografía, idioma y opciones personales, más las contraseñas de aplicación: nombre,
 *   cuándo se creó y cuándo se usó. Nunca su valor, su huella ni la dirección IP desde donde se usó.
 * - `options`: las claves de `set` con sus valores válidos (el detalle no va en la descripción de la Ability).
 * - `update` con `set` {clave: valor}, lista cerrada (FIELDS). Sin `user`, el perfil de quien chatea. El correo PROPIO
 *   va por el camino del núcleo (send_confirmation_on_profile_email()): queda pendiente y cambia cuando la persona abre
 *   el enlace del mensaje. El de OTRA persona cambia de inmediato, como en «Editar usuario», con aviso fuerte y casilla:
 *   quien controle ese correo puede cambiar la contraseña de la cuenta.
 * - `app_password_create` y `app_password_revoke`: con casilla siempre. El valor de una contraseña nueva NUNCA va en el
 *   resultado, el registro ni la bitácora: se guarda cifrado quince minutos (keep()) y sólo lo muestra, una vez, la
 *   pantalla de reveal() a la persona que lo pidió, con su sesión y por POST con nonce.
 * - `undo`: regresa los datos si nadie los cambió después, cancela un correo pendiente o revoca la contraseña creada.
 *   Revocar no se deshace.
 *
 * La contraseña de una cuenta nunca pasa por aquí (el correo para elegir una nueva lo manda `digitalisimo-ia/users`).
 * El permiso es el del escritorio, persona por persona: `edit_user` de ESA persona y los de sus contraseñas de
 * aplicación; sólo se busca entre los miembros de este sitio, y por correo sólo quien puede listar usuarios.
 */
final class Digitalisimo_AI_Admin_Profile extends Digitalisimo_AI_Admin_Tool {
	const NAME        = 'digitalisimo-ia/admin-profile';
	const CHANGES     = 'digitalisimo_ai_admin_profile_changes';
	const ERR         = 'digitalisimo_ia_admin_profile_';
	const ACTIONS     = array( 'update', 'app_password_create', 'app_password_revoke', 'undo' );
	const READS       = array( 'get', 'options' );
	const DESTRUCTIVE = array( 'app_password_revoke' );
	const WHAT        = 'un perfil o sus contraseñas de aplicación';
	const INPUT       = array( 'action', 'change_id', 'user', 'set', 'name', 'all', 'created' );
	/** La acción de admin-post.php que muestra una contraseña de aplicación recién creada. */
	const SCREEN      = 'digitalisimo_ai_app_password';
	/** El transient (más la huella de su identificador) donde espera, cifrada, a que la vean. */
	const BOX         = 'digitalisimo_ai_apw_';
	const TTL         = 900;
	/** Donde el núcleo deja el correo propio que espera confirmación. */
	const PENDING     = '_new_email';
	/** Clave de `set` => `f` el dato de WordPress, `t` el tipo y `say` cómo se dice. */
	const FIELDS      = array(
		'first_name'          => array( 'f' => 'first_name', 't' => 'text', 'say' => 'el nombre' ),
		'last_name'           => array( 'f' => 'last_name', 't' => 'text', 'say' => 'el apellido' ),
		'nickname'            => array( 'f' => 'nickname', 't' => 'text', 'say' => 'el alias' ),
		'display_name'        => array( 'f' => 'display_name', 't' => 'display', 'say' => 'el nombre que se muestra' ),
		'email'               => array( 'f' => 'user_email', 't' => 'email', 'say' => 'el correo' ),
		'website'             => array( 'f' => 'user_url', 't' => 'url', 'say' => 'la página web' ),
		'bio'                 => array( 'f' => 'description', 't' => 'bio', 'say' => 'la biografía' ),
		'language'            => array( 'f' => 'locale', 't' => 'language', 'say' => 'el idioma del escritorio' ),
		'show_toolbar'        => array( 'f' => 'show_admin_bar_front', 't' => 'bool', 'say' => 'la barra de herramientas al ver el sitio' ),
		'visual_editor'       => array( 'f' => 'rich_editing', 't' => 'bool', 'say' => 'el editor visual' ),
		'syntax_highlighting' => array( 'f' => 'syntax_highlighting', 't' => 'bool', 'say' => 'los colores del código' ),
		'keyboard_shortcuts'  => array( 'f' => 'comment_shortcuts', 't' => 'bool', 'say' => 'los atajos de teclado para moderar comentarios' ),
	);
	/** Las claves que lleva cada acción, además de `action`. */
	const KEYS        = array(
		'get'                 => array( 'user' ),
		'options'             => array( 'user' ),
		'update'              => array( 'user', 'set' ),
		'app_password_create' => array( 'user', 'name' ),
		'app_password_revoke' => array( 'user', 'name', 'created', 'all' ),
		'undo'                => array( 'change_id' ),
	);

	private static $screen = false;

	public static function hooks() {
		parent::hooks();
		if ( ! self::$screen && function_exists( 'add_action' ) ) {
			self::$screen = true;
			add_action( 'admin_post_' . self::SCREEN, array( __CLASS__, 'reveal' ) );
			add_action( 'admin_post_nopriv_' . self::SCREEN, array( __CLASS__, 'reveal_login' ) );
		}
	}

	public static function definition() {
		return self::ability(
			'Perfil y contraseñas de aplicación',
			'El perfil de una persona del sitio y sus contraseñas de aplicación. user: nombre, usuario o correo (vacío: quien chatea). get: el perfil (nombre, alias, nombre a mostrar, correo, web, biografía, idioma, opciones) y sus contraseñas de aplicación (nombre y fechas; el valor nunca). options: las claves de set y sus valores; llámala antes de update. update: set {clave: valor}; el correo propio se confirma por un mensaje de WordPress. app_password_create (name): devuelve ver_en, el enlace donde la persona la ve una sola vez; nunca pasa por el chat. app_password_revoke: name (y created si hay varias iguales) o all true; no se deshace. undo: change_id o el último. La contraseña de una cuenta no se cambia aquí.',
			array(
				'user'      => array( 'type' => 'string' ),
				'set'       => array( 'type' => 'object' ),
				'name'      => array( 'type' => 'string' ),
				'created'   => array( 'type' => 'string' ),
				'all'       => array( 'type' => 'boolean' ),
				'change_id' => array( 'type' => 'string' ),
			)
		);
	}

	/** Toda persona con sesión tiene un perfil: el permiso exacto es el de cada persona (person(), may()). */
	protected static function can( $action, array $input ) {
		return true;
	}

	/** Lo que pide casilla y no está en DESTRUCTIVE: crear una contraseña de aplicación y el correo de otra persona. */
	protected static function delicate( array $input ) {
		if ( 'undo' === (string) ( $input['action'] ?? '' ) ) {
			$plan = self::undo_plan( $input );
			return is_array( $plan ) && ! empty( self::undo_card( $plan )['ack'] );
		}
		$card = self::card( $input );
		return is_array( $card ) && ! empty( $card['ack'] );
	}

	/** Fuera del chat, también el correo propio: con él se elige otra contraseña y se entra a la cuenta. */
	protected static function second_step( array $input ) {
		if ( parent::second_step( $input ) ) {
			return true;
		}
		$plan = 'undo' === (string) ( $input['action'] ?? '' ) ? self::undo_plan( $input ) : self::plan( $input );
		return ! is_array( $plan ) || isset( $plan['changes']['user_email'] );
	}

	/* ------------------------------------------------------------------ */
	/* La persona y el permiso.                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * El permiso de quien chatea sobre ESA persona, como lo decide WordPress (current_user_can() es user_can() con la
	 * persona de la sesión): su propio perfil, o el de otra si su rol —y la red— lo dejan.
	 */
	private static function may( $cap, $id ) {
		return function_exists( 'user_can' ) && (bool) user_can( (int) get_current_user_id(), $cap, (int) $id );
	}

	private static function is_member( $id ) {
		if ( (int) $id === (int) get_current_user_id() ) {
			return true;
		}
		return is_multisite() ? (bool) is_user_member_of_blog( (int) $id, get_current_blog_id() ) : (bool) get_user_by( 'id', (int) $id );
	}

	/** Una clave que no va con esa acción (con algún valor): el error dice las que sí. */
	private static function stray( array $input ) {
		$action  = is_scalar( $input['action'] ?? '' ) ? (string) ( $input['action'] ?? '' ) : '';
		$allowed = self::KEYS[ $action ] ?? null;
		if ( null === $allowed ) {
			return null;
		}
		foreach ( $input as $key => $value ) {
			if ( 'action' === $key || in_array( (string) $key, $allowed, true ) || '' === $value || null === $value || false === $value || array() === $value ) {
				continue;
			}
			return self::error( 'unknown_key', '«' . self::clip( (string) $key ) . '» no va con ' . $action . ': esa acción sólo lleva ' . self::join( $allowed, ' o ' ) . '.' );
		}
		return null;
	}

	/**
	 * La persona de la que se habla: sin `user`, quien chatea. Por nombre visible, usuario o correo, sólo entre los
	 * miembros de este sitio; quien no puede listar usuarios sólo se encuentra a sí mismo.
	 *
	 * @return int|WP_Error
	 */
	private static function person( array $input ) {
		$me  = (int) get_current_user_id();
		$raw = $input['user'] ?? '';
		if ( null !== $raw && ! is_scalar( $raw ) ) {
			return self::error( 'user', 'user lleva el nombre, el usuario o el correo de una persona (vacío: tu propio perfil).' );
		}
		$text = self::clean( $raw );
		$key  = self::norm( $text );
		if ( '' === $key || in_array( $key, array( 'yo', 'mi', 'me', 'mio', 'mi perfil', 'mi usuario', 'mi cuenta' ), true ) ) {
			return $me;
		}
		if ( ! current_user_can( 'list_users' ) ) {
			if ( Digitalisimo_AI_Users::by_number( $text ) === $me ) {
				return $me;
			}
			$key  = Digitalisimo_AI_Users::only_number( $text ) ? '' : $key; // Con @ es la de ese número, aunque ésta se llame así.
			$mine = get_user_by( 'id', $me );
			$own  = is_object( $mine ) ? array_map( array( __CLASS__, 'norm' ), array( $mine->display_name ?? '', $mine->user_login ?? '', $mine->user_nicename ?? '', $mine->user_email ?? '' ) ) : array();
			return '' !== $key && in_array( $key, $own, true ) ? $me : self::forbidden( 'Tu usuario sólo puede ver y cambiar su propio perfil.' );
		}
		$number = Digitalisimo_AI_Users::by_number( $text );
		$number = $number && is_object( get_user_by( 'id', $number ) ) && self::is_member( $number ) ? $number : 0;
		$only   = Digitalisimo_AI_Users::only_number( $text );
		if ( $only ) {
			return $number ? $number : self::error( 'not_found', Digitalisimo_AI_Users::no_number( $only ) );
		}
		$found = get_users( array( 'number' => 100, 'search' => '*' . $text . '*', 'search_columns' => array( 'user_login', 'user_email', 'user_nicename', 'display_name' ) ) );
		$pool  = $found || $number ? array_merge( (array) $found, $number ? array( get_user_by( 'id', $number ) ) : array() ) : get_users( array( 'number' => 200, 'orderby' => 'display_name' ) );
		$names = array();
		$shown = array();
		foreach ( (array) $pool as $user ) {
			if ( ! is_object( $user ) || ! self::is_member( (int) $user->ID ) ) {
				continue;
			}
			$names[ (int) $user->ID ] = array( (string) ( $user->display_name ?? '' ), (string) ( $user->user_login ?? '' ), (string) ( $user->user_nicename ?? '' ), (string) ( $user->user_email ?? '' ), $number === (int) $user->ID ? $text : '' ); // Si otra persona se llama justo así, se pregunta.
			$shown[ (int) $user->ID ] = '«' . self::foreign( (string) ( $user->display_name ?? '' ), 60, $user ) . '» (su usuario es ' . self::clip( self::handle( $user ) ) . ')';
		}
		$hit = self::numbered( self::pick( $text, $names, 'a nadie en tu sitio', $shown ), $text );
		return is_wp_error( $hit ) ? $hit : (int) $hit;
	}

	/** La persona, ya con el permiso de ver y cambiar su perfil. @return int|WP_Error */
	private static function editable( array $input ) {
		$id = self::person( $input );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( ! is_object( get_user_by( 'id', $id ) ) ) {
			return self::error( 'not_found', 'No encontré esa cuenta en tu sitio.' );
		}
		return self::may( 'edit_user', $id ) ? $id : self::forbidden( 'Tu usuario no puede ver ni cambiar el perfil de ' . self::who( $id ) . '.' );
	}

	private static function is_me( $id ) {
		return (int) $id === (int) get_current_user_id();
	}

	/** «Ana López», entre comillas, como se nombra a la persona en una frase. */
	private static function who( $id ) {
		$user = get_user_by( 'id', (int) $id );
		$name = is_object( $user ) ? trim( (string) ( $user->display_name ?? '' ) ) : '';
		if ( '' === $name ) {
			$name = is_object( $user ) ? self::handle( $user ) : '';
		}
		return '' !== $name ? '«' . self::foreign( self::plain_text( $name ), 60, $user ) . '»' : 'esa persona';
	}

	/** Como who(), la primera vez que la nombra una tarjeta: con su usuario y su correo (Digitalisimo_AI_Users::person()). */
	private static function whom( $id ) {
		$user = get_user_by( 'id', (int) $id );
		return is_object( $user ) ? Digitalisimo_AI_Users::person( $user, '«', '»' ) : 'esa persona';
	}

	/** Un texto del perfil como se le dice al modelo: sin correos completos. */
	private static function safe( $text, $id ) {
		$user = get_user_by( 'id', (int) $id );
		return Digitalisimo_AI_Users::hide_emails( $text, is_object( $user ) ? $user : null );
	}

	/** «tu cuenta» o «la cuenta de «Ana López»». */
	private static function account( $id ) {
		return self::is_me( $id ) ? 'tu cuenta' : 'la cuenta de ' . self::who( $id );
	}

	/* ------------------------------------------------------------------ */
	/* El perfil de hoy.                                                    */
	/* ------------------------------------------------------------------ */

	/** WordPress guarda los nombres con «&amp;»: aquí se leen como los escribió la persona. */
	private static function plain_text( $text ) {
		return trim( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) );
	}

	/** El perfil de hoy: dato de WordPress => valor (los de sí o no, 'true' o 'false'). */
	private static function current( $id ) {
		$user = get_user_by( 'id', (int) $id );
		$meta = function ( $key ) use ( $id ) {
			$value = get_user_meta( (int) $id, $key, true );
			return is_scalar( $value ) ? (string) $value : '';
		};
		return array(
			'first_name'           => self::plain_text( $meta( 'first_name' ) ),
			'last_name'            => self::plain_text( $meta( 'last_name' ) ),
			'nickname'             => self::plain_text( $meta( 'nickname' ) ),
			'display_name'         => self::plain_text( is_object( $user ) ? ( $user->display_name ?? '' ) : '' ),
			'user_email'           => is_object( $user ) ? (string) ( $user->user_email ?? '' ) : '',
			'user_url'             => is_object( $user ) ? (string) ( $user->user_url ?? '' ) : '',
			'description'          => trim( $meta( 'description' ) ),
			'locale'               => $meta( 'locale' ),
			'show_admin_bar_front' => 'false' === $meta( 'show_admin_bar_front' ) ? 'false' : 'true',
			'rich_editing'         => 'false' === $meta( 'rich_editing' ) ? 'false' : 'true',
			'syntax_highlighting'  => 'false' === $meta( 'syntax_highlighting' ) ? 'false' : 'true',
			'comment_shortcuts'    => 'true' === $meta( 'comment_shortcuts' ) ? 'true' : 'false',
		);
	}

	/** ¿Ese dato guardado es el mismo valor? (los correos, sin mayúsculas; los textos, sin sus entidades). */
	private static function same_value( $field, $a, $b ) {
		if ( 'user_email' === $field ) {
			return 0 === strcasecmp( trim( (string) $a ), trim( (string) $b ) );
		}
		return self::plain_text( $a ) === self::plain_text( $b );
	}

	/** El correo propio que espera confirmación, o ''. */
	private static function pending( $id ) {
		$meta = get_user_meta( (int) $id, self::PENDING, true );
		return is_array( $meta ) && is_string( $meta['newemail'] ?? null ) ? trim( $meta['newemail'] ) : '';
	}

	/**
	 * Las combinaciones que la pantalla de perfil ofrece para el nombre a mostrar, con esos datos: palabra con que se
	 * pide => cómo quedaría.
	 */
	private static function display_options( array $values, $login ) {
		$first = (string) $values['first_name'];
		$last  = (string) $values['last_name'];
		$out   = array( 'alias' => (string) $values['nickname'], 'usuario' => (string) $login );
		if ( '' !== $first ) {
			$out['nombre'] = $first;
		}
		if ( '' !== $last ) {
			$out['apellido'] = $last;
		}
		if ( '' !== $first && '' !== $last ) {
			$out['nombre apellido'] = $first . ' ' . $last;
			$out['apellido nombre'] = $last . ' ' . $first;
		}
		return array_filter( array_map( 'trim', $out ), 'strlen' );
	}

	/** Esas combinaciones como se le ofrecen al modelo: la que lleva un correo, con la palabra con que se pide («usuario»). */
	private static function shown_options( array $options ) {
		$out = array();
		foreach ( array_unique( $options ) as $word => $text ) {
			$out[] = Digitalisimo_AI_Users::hide_emails( $text ) === $text ? $text : (string) $word;
		}
		return $out;
	}

	private static function login( $id ) {
		$user = get_user_by( 'id', (int) $id );
		return is_object( $user ) ? (string) ( $user->user_login ?? '' ) : '';
	}

	private static function languages() {
		return function_exists( 'get_available_languages' ) ? array_values( array_map( 'strval', (array) get_available_languages() ) ) : array();
	}

	private static function language_names() {
		return class_exists( 'Digitalisimo_AI_Admin_Settings' ) ? array_diff_key( Digitalisimo_AI_Admin_Settings::LANGUAGES, array( '' => 1 ) ) : array( 'en_US' => 'inglés' );
	}

	private static function language_word( $code ) {
		if ( '' === (string) $code ) {
			return 'el mismo del sitio';
		}
		return self::language_names()[ (string) $code ] ?? 'el de código ' . $code;
	}

	/* ------------------------------------------------------------------ */
	/* Leer.                                                                */
	/* ------------------------------------------------------------------ */

	protected static function read( $action, array $input ) {
		$bad = self::stray( $input );
		if ( $bad ) {
			return $bad;
		}
		$id = self::editable( $input );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$now     = self::current( $id );
		$options = self::shown_options( self::display_options( $now, self::login( $id ) ) );
		if ( 'options' === $action ) {
			$mine = self::is_me( $id );
			return array(
				'persona' => self::safe( $now['display_name'], $id ),
				'claves'  => array(
					'first_name'          => 'el nombre (texto; vacío lo quita)',
					'last_name'           => 'el apellido (texto; vacío lo quita)',
					'nickname'            => 'el alias (texto, no puede quedar vacío)',
					'display_name'        => array( 'que_es' => 'el nombre que se muestra en el sitio', 'valores' => $options, 'nota' => 'Sólo esas combinaciones, armadas con el alias, el usuario, el nombre y el apellido como queden.' ),
					'email'               => $mine ? 'tu correo: WordPress manda un mensaje a la dirección nueva y cambia cuando abras su enlace' : 'su correo: cambia de inmediato y pide una confirmación especial',
					'website'             => 'la página web (con http o https; vacío la quita)',
					'bio'                 => 'la biografía (texto; vacío la quita)',
					'language'            => array( 'que_es' => 'el idioma del escritorio para esa persona', 'valores' => array_merge( array( 'sitio (el mismo del sitio)', 'en_US' ), self::languages() ) ),
					'show_toolbar'        => 'la barra de herramientas al ver el sitio: true o false',
					'visual_editor'       => 'el editor visual al escribir: true o false',
					'syntax_highlighting' => 'los colores del código al editarlo: true o false',
					'keyboard_shortcuts'  => 'los atajos de teclado para moderar comentarios: true o false',
				),
				'nota'    => 'Cambia uno o varios con action update y set {clave: valor}. La contraseña de una cuenta nunca pasa por el chat: el correo para elegir una nueva lo manda la herramienta de usuarios (reset_password). Las contraseñas de aplicación: app_password_create (name) y app_password_revoke (name, o all true).',
			);
		}
		$pending = self::pending( $id );
		$out     = array(
			'perfil' => array(
				'persona'             => self::safe( $now['display_name'], $id ),
				'usuario'             => self::handle( get_user_by( 'id', $id ) ),
				'es_tu_usuario'       => self::is_me( $id ),
				'first_name'          => self::safe( $now['first_name'], $id ),
				'last_name'           => self::safe( $now['last_name'], $id ),
				'nickname'            => self::safe( $now['nickname'], $id ),
				'display_name'        => array( 'actual' => self::safe( $now['display_name'], $id ), 'opciones' => $options ),
				'email'               => array( 'actual' => Digitalisimo_AI_Users::masked_email( $now['user_email'], get_user_by( 'id', $id ) ) ) + ( '' !== $pending ? array( 'pendiente_de_confirmar' => Digitalisimo_AI_Users::masked_email( $pending, get_user_by( 'id', $id ) ) ) : array() ),
				'website'             => self::safe( $now['user_url'], $id ),
				'bio'                 => Digitalisimo_AI_Assistant_Tools::clip( self::safe( $now['description'], $id ), 1500 ),
				'language'            => '' === $now['locale'] ? 'sitio' : $now['locale'],
				'show_toolbar'        => 'true' === $now['show_admin_bar_front'],
				'visual_editor'       => 'true' === $now['rich_editing'],
				'syntax_highlighting' => 'true' === $now['syntax_highlighting'],
				'keyboard_shortcuts'  => 'true' === $now['comment_shortcuts'],
			),
			'contrasenas_de_aplicacion' => self::app_shown( $id ),
		);
		$last = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$out['ultimo_cambio'] = array( 'change_id' => $last['id'] );
		}
		return $out;
	}

	/** Las contraseñas de aplicación de una persona como se le dicen al modelo: nombre y fechas, nada más. */
	private static function app_shown( $id ) {
		if ( ! class_exists( 'WP_Application_Passwords' ) || ! self::may( 'list_app_passwords', $id ) ) {
			return array( 'nota' => 'Tu usuario no puede ver las contraseñas de aplicación de esa cuenta.' );
		}
		$mine = self::is_me( $id ) ? self::session_uuid() : '';
		$rows = array();
		foreach ( self::app_items( $id ) as $item ) {
			$row = array(
				'nombre'     => self::clip( self::safe( $item['name'], $id ) ),
				'creada'     => self::stamp( $item['created'] ),
				'ultimo_uso' => $item['last_used'] ? self::stamp( $item['last_used'], 'Y-m-d' ) : 'nunca',
			);
			if ( '' !== $mine && $mine === $item['uuid'] ) {
				$row['es_la_de_este_programa'] = true;
			}
			$rows[] = $row;
		}
		return array(
			'disponibles' => self::app_on( $id ),
			'lista'       => $rows,
			'nota'        => 'El valor de una contraseña de aplicación no se puede leer: sólo se ve una vez, al crearla.',
		);
	}

	/** Las contraseñas de aplicación de una persona, sólo con lo que hace falta aquí. */
	private static function app_items( $id ) {
		$out = array();
		foreach ( (array) WP_Application_Passwords::get_user_application_passwords( (int) $id ) as $item ) {
			if ( is_array( $item ) && is_string( $item['uuid'] ?? null ) && '' !== $item['uuid'] ) {
				$out[] = array( 'uuid' => $item['uuid'], 'name' => (string) ( $item['name'] ?? '' ), 'created' => (int) ( $item['created'] ?? 0 ), 'last_used' => (int) ( $item['last_used'] ?? 0 ) );
			}
		}
		return $out;
	}

	private static function stamp( $time, $format = 'Y-m-d H:i' ) {
		return function_exists( 'wp_date' ) ? (string) wp_date( $format, (int) $time ) : gmdate( $format, (int) $time );
	}

	/** ¿WordPress deja usar contraseñas de aplicación con esa cuenta? (las apaga sin https, o un complemento). */
	private static function app_on( $id ) {
		return class_exists( 'WP_Application_Passwords' ) && function_exists( 'wp_is_application_passwords_available_for_user' ) && (bool) wp_is_application_passwords_available_for_user( (int) $id );
	}

	/** La contraseña de aplicación que autentica ESTA petición (un programa conectado por fuera del navegador), o ''. */
	private static function session_uuid() {
		$uuid = function_exists( 'rest_get_authenticated_app_password' ) ? rest_get_authenticated_app_password() : null;
		if ( ! is_string( $uuid ) || '' === $uuid ) {
			// Es donde el núcleo la anota al autenticar la petición.
			$uuid = $GLOBALS['wp_rest_application_password_uuid'] ?? '';
		}
		return is_string( $uuid ) ? $uuid : '';
	}

	/** Donde se ven y se crean a mano, en el escritorio. */
	private static function profile_link( $id ) {
		return admin_url( self::is_me( $id ) ? 'profile.php' : 'user-edit.php?user_id=' . (int) $id ) . '#application-passwords-section';
	}

	/* ------------------------------------------------------------------ */
	/* El plan.                                                             */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		$bad = self::stray( $input );
		if ( $bad ) {
			return $bad;
		}
		switch ( is_scalar( $input['action'] ?? '' ) ? (string) ( $input['action'] ?? '' ) : '' ) {
			case 'update':
				return self::plan_update( $input );
			case 'app_password_create':
				return self::plan_create( $input );
			case 'app_password_revoke':
				return self::plan_revoke( $input );
		}
		return self::error( 'action', 'Esa acción no existe: usa ' . self::join( array_merge( self::READS, self::ACTIONS ), ' o ' ) . '.' );
	}

	public static function undo_plan( array $input ) {
		$bad = self::stray( $input );
		return $bad ? $bad : parent::undo_plan( $input );
	}

	private static function plan_update( array $input ) {
		$id = self::editable( $input );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$set  = $input['set'] ?? null;
		$keys = array_keys( self::FIELDS );
		if ( ! is_array( $set ) || ! $set ) {
			return self::error( 'set', 'Falta set con lo que cambia: {clave: valor}. Las claves: ' . self::join( $keys ) . '.' );
		}
		$mine    = self::is_me( $id );
		$now     = self::current( $id );
		$next    = $now;
		$display = null;
		$confirm = false;
		$waiting = false;
		foreach ( $set as $key => $value ) {
			$key = strtolower( trim( (string) $key ) );
			if ( preg_match( '/pass|contrase|clave/i', $key ) ) {
				return self::error( 'password', 'Una contraseña nunca pasa por el chat: aquí no se lee ni se cambia. Para elegir una nueva, la herramienta de usuarios (action reset_password) le manda a la persona el correo de WordPress.', 403 );
			}
			if ( ! isset( self::FIELDS[ $key ] ) ) {
				return self::error( 'unknown_field', 'El perfil no tiene «' . self::clip( $key ) . '». Las claves que se pueden cambiar: ' . self::join( $keys ) . '.' );
			}
			$f = self::FIELDS[ $key ];
			if ( null !== $value && ! is_scalar( $value ) ) {
				return self::error( 'value', ucfirst( $f['say'] ) . ' lleva un solo valor, no una lista.' );
			}
			switch ( $f['t'] ) {
				case 'display':
					$display = (string) $value;
					break;
				case 'bool':
					$on = self::yes_no( $value );
					if ( null === $on ) {
						return self::error( 'value', '«' . self::clip( (string) $value ) . '» no sirve para ' . $f['say'] . ': usa true o false.' );
					}
					$next[ $f['f'] ] = $on ? 'true' : 'false';
					break;
				case 'email':
					$mail = self::email( $id, (string) $value, $now['user_email'] );
					if ( is_wp_error( $mail ) ) {
						return $mail;
					}
					if ( $mine && '' !== $mail ) {
						if ( 0 === strcasecmp( self::pending( $id ), $mail ) ) {
							$waiting = true;
							break;
						}
						if ( ! function_exists( 'send_confirmation_on_profile_email' ) ) {
							return self::error( 'unavailable', 'Aquí no puedo pedir el mensaje de confirmación de WordPress. Cambia tu correo en ' . admin_url( 'profile.php' ) . '.', 422 );
						}
						$confirm = true;
					}
					$next['user_email'] = '' !== $mail ? $mail : $now['user_email'];
					break;
				default:
					$clean = self::value( $f, $value );
					if ( is_wp_error( $clean ) ) {
						return $clean;
					}
					if ( Digitalisimo_AI_Users::kept_mask( $clean, $now[ $f['f'] ], get_user_by( 'id', $id ) ) ) {
						return self::error( 'masked_email', ucfirst( $f['say'] ) . ' lleva hoy un correo que te di tapado: si lo guardo así, se pierde el de verdad. Pídele a la persona el texto con su correo completo, o quítalo.', 422 );
					}
					$next[ $f['f'] ] = $clean;
			}
		}
		if ( null !== $display ) {
			$name = self::display( $display, $next, self::login( $id ) );
			if ( is_wp_error( $name ) ) {
				return $name;
			}
			$next['display_name'] = $name;
		}
		$changes = array();
		foreach ( $next as $field => $value ) {
			if ( ! self::same_value( $field, $now[ $field ], $value ) ) {
				$changes[ $field ] = array( $now[ $field ], $value );
			}
		}
		if ( ! $changes ) {
			return self::error( 'nothing', $waiting ? 'Ese correo ya está pendiente de confirmar: WordPress ya mandó el mensaje. No hay nada que cambiar.' : 'El perfil ya está así: no hay nada que cambiar.' );
		}
		return array( 'kind' => 'update', 'user' => $id, 'self' => $mine, 'changes' => $changes, 'confirm_email' => $confirm && isset( $changes['user_email'] ) );
	}

	/** Un texto, la web, la biografía o el idioma, como quedaría guardado; o el error que dice qué sirve. */
	private static function value( array $f, $value ) {
		$text = trim( (string) $value );
		switch ( $f['t'] ) {
			case 'url':
				if ( '' === $text ) {
					return '';
				}
				if ( ! preg_match( '#^[a-z][a-z0-9+.-]*:#i', $text ) ) {
					$text = 'https://' . $text;
				}
				$url = preg_match( '#^https?://[^\s/]+#i', $text ) ? (string) esc_url_raw( $text, array( 'http', 'https' ) ) : '';
				if ( '' === $url || strlen( $url ) > 100 ) {
					return self::error( 'value', 'La página web va con su dirección completa, con http o https, y de cien letras como mucho.' );
				}
				return $url;
			case 'bio':
				// El mismo saneado con que el núcleo guarda la biografía.
				$text = function_exists( 'wp_kses' ) ? trim( (string) wp_kses( $text, 'pre_user_description' ) ) : sanitize_textarea_field( $text );
				return strlen( $text ) > 5000 ? self::error( 'value', 'La biografía es demasiado larga: déjala en unos cuantos párrafos.' ) : $text;
			case 'language':
				return self::language( $text );
		}
		$text = sanitize_text_field( $text );
		$long = function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
		if ( 'nickname' === $f['f'] && '' === $text ) {
			return self::error( 'value', 'El alias no puede quedar vacío.' );
		}
		if ( $long > ( 'nickname' === $f['f'] ? 50 : 100 ) ) {
			return self::error( 'value', ucfirst( $f['say'] ) . ' es demasiado largo.' );
		}
		return $text;
	}

	/** El idioma del escritorio de la persona: uno instalado, inglés o el mismo del sitio (''). */
	private static function language( $text ) {
		$key = self::norm( $text );
		if ( in_array( $key, array( '', 'sitio', 'el del sitio', 'el mismo del sitio', 'sitio (el mismo del sitio)', 'site-default', 'predeterminado', 'por omision' ), true ) ) {
			return '';
		}
		$wanted = str_replace( '-', '_', $text );
		foreach ( self::language_names() as $code => $name ) {
			if ( self::norm( $name ) === $key ) {
				$wanted = (string) $code;
			}
		}
		if ( in_array( self::norm( $wanted ), array( 'en_us', 'en', 'ingles', 'english' ), true ) ) {
			return 'en_US';
		}
		foreach ( self::languages() as $code ) {
			if ( 0 === strcasecmp( $code, $wanted ) ) {
				return $code;
			}
		}
		return self::error( 'value', 'Ese idioma no está instalado en tu sitio. Los que hay: ' . self::join( array_merge( array( 'sitio (el mismo del sitio)', 'en_US' ), self::languages() ) ) . '. Uno nuevo se instala al ponerlo como idioma del sitio, en los ajustes.' );
	}

	/** El correo nuevo, limpio; '' si es el de hoy; o el error. */
	private static function email( $id, $value, $current ) {
		$mail = sanitize_email( trim( $value ) );
		if ( '' === $mail || ! is_email( $mail ) || strlen( $mail ) > 100 ) {
			return self::error( 'value', 'Ese correo no es una dirección válida.' );
		}
		if ( 0 === strcasecmp( $mail, (string) $current ) ) {
			return '';
		}
		$owner = email_exists( $mail );
		if ( $owner && (int) $owner !== (int) $id ) {
			return self::error( 'email_taken', 'Ese correo ya lo usa otra cuenta: no lo cambié.' );
		}
		return $mail;
	}

	/** El nombre a mostrar pedido, si es una de las combinaciones de la pantalla con los datos que quedarían. */
	private static function display( $wanted, array $next, $login ) {
		$options = self::display_options( $next, $login );
		$text    = self::plain_text( sanitize_text_field( $wanted ) );
		$key     = self::norm( $text );
		$alias   = array( 'nickname' => 'alias', 'username' => 'usuario', 'user_login' => 'usuario', 'first_name' => 'nombre', 'last_name' => 'apellido', 'nombre y apellido' => 'nombre apellido', 'nombre completo' => 'nombre apellido', 'apellido y nombre' => 'apellido nombre' );
		foreach ( $options as $shown ) {
			if ( $shown === $text ) {
				return $shown;
			}
		}
		foreach ( $options as $shown ) {
			if ( '' !== $key && self::norm( $shown ) === $key ) {
				return $shown;
			}
		}
		$word = $alias[ $key ] ?? $key;
		if ( isset( $options[ $word ] ) ) {
			return $options[ $word ];
		}
		return self::error( 'value', 'El nombre que se muestra sólo puede ser uno de estos: ' . self::join( array_map( function ( $o ) { return '«' . self::clip( $o ) . '»'; }, self::shown_options( $options ) ), ' o ' ) . ' (se arma con el alias, el usuario, el nombre y el apellido).' );
	}

	/** El nombre de una contraseña de aplicación como lo dijo la persona, sin las comillas de alrededor. */
	private static function unquote( $text ) {
		$text = is_scalar( $text ) ? sanitize_text_field( (string) $text ) : '';
		$bare = preg_replace( '/^[\s«»"“”]+|[\s«»"“”]+$/u', '', $text );
		return is_string( $bare ) ? $bare : $text;
	}

	private static function plan_create( array $input ) {
		$id = self::editable( $input );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( ! self::may( 'create_app_password', $id ) ) {
			return self::forbidden( 'Tu usuario no puede crear contraseñas de aplicación para ' . self::account( $id ) . '.' );
		}
		if ( ! self::app_on( $id ) ) {
			return self::error( 'unavailable', 'En este sitio las contraseñas de aplicación no están disponibles para ' . self::account( $id ) . ' (WordPress las apaga cuando el sitio no usa https, o las desactivó un complemento). No creé nada. Se ve en ' . self::profile_link( $id ), 422 );
		}
		if ( ! self::can_keep() ) {
			return self::error( 'unavailable', 'Este servidor no puede guardar cifrada la contraseña nueva para enseñártela una sola vez, así que no la creo desde aquí. Créala a mano en ' . self::profile_link( $id ), 422 );
		}
		$name = self::unquote( $input['name'] ?? '' );
		$long = function_exists( 'mb_strlen' ) ? mb_strlen( $name, 'UTF-8' ) : strlen( $name );
		if ( '' === $name || $long > 100 ) {
			return self::error( 'name', '' === $name ? 'Falta name: un nombre para reconocerla después, por ejemplo el del programa que la va a usar.' : 'Ese nombre es demasiado largo.' );
		}
		if ( WP_Application_Passwords::application_name_exists_for_user( $id, $name ) ) {
			return self::error( 'name_taken', ucfirst( self::account( $id ) ) . ' ya tiene una contraseña de aplicación que se llama «' . self::clip( $name ) . '»: ponle otro nombre.' );
		}
		return array( 'kind' => 'app_create', 'user' => $id, 'self' => self::is_me( $id ), 'name' => $name );
	}

	private static function plan_revoke( array $input ) {
		$id = self::editable( $input );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$all  = true === self::yes_no( $input['all'] ?? false );
		$name = self::unquote( $input['name'] ?? '' );
		if ( ! class_exists( 'WP_Application_Passwords' ) || ! self::may( $all ? 'delete_app_passwords' : 'delete_app_password', $id ) || ! self::may( 'list_app_passwords', $id ) ) {
			return self::forbidden( 'Tu usuario no puede revocar contraseñas de aplicación de ' . self::account( $id ) . '.' );
		}
		if ( $all && '' !== $name ) {
			return self::error( 'value', 'Di una sola cosa: name para revocar una, o all true para revocarlas todas.' );
		}
		$items = self::app_items( $id );
		if ( ! $items ) {
			return self::error( 'nothing', ucfirst( self::account( $id ) ) . ' no tiene contraseñas de aplicación: no hay nada que revocar.' );
		}
		$label = function ( array $item ) use ( $id ) {
			return '«' . self::clip( self::safe( $item['name'], $id ) ) . '» (creada el ' . self::stamp( $item['created'] ) . ')';
		};
		if ( ! $all ) {
			$when = self::clean( $input['created'] ?? '' );
			if ( '' === $name && '' === $when ) {
				return self::error( 'name', 'Falta name (cuál revocar) o all true (todas). Hay: ' . self::join( array_map( $label, array_slice( $items, 0, 12 ) ) ) . '.' );
			}
			// Sin nombre pero con su fecha y hora: así se señala la que tiene por nombre un correo, que se lee tapado.
			if ( '' !== $name ) {
				$items = array_values( array_intersect_key( $items, array_flip( self::matches( $name, array_column( $items, 'name' ) ) ) ) );
			}
			if ( '' !== $when ) {
				$items = array_values(
					array_filter(
						$items,
						function ( $item ) use ( $when ) {
							return 0 === strpos( self::stamp( $item['created'] ), $when );
						}
					)
				);
			}
			if ( ! $items ) {
				return self::error( 'not_found', 'No encontré una contraseña de aplicación' . ( '' !== $name ? ' que se llame «' . self::clip( $name ) . '»' : '' ) . ( '' !== $when ? ' creada el ' . self::clip( $when ) : '' ) . ' en ' . self::account( $id ) . '. Hay: ' . self::join( array_map( $label, array_slice( self::app_items( $id ), 0, 12 ) ) ) . '.' );
			}
			if ( count( $items ) > 1 ) {
				return self::error( 'ambiguous', 'Hay ' . self::count_words( count( $items ) ) . ' que coinciden' . ( '' !== $name ? ' con «' . self::clip( $name ) . '»' : ' con esa fecha' ) . ': ' . self::join( array_map( $label, array_slice( $items, 0, 8 ) ) ) . '. Hace falta saber cuál es: dilo con created (la fecha y la hora de arriba).' );
			}
		}
		return self::revoke_plan( $id, $items, $all );
	}

	private static function revoke_plan( $id, array $items, $all, $mine = false ) {
		$current = self::is_me( $id ) ? self::session_uuid() : '';
		return array(
			'kind'    => 'app_revoke',
			'user'    => (int) $id,
			'self'    => self::is_me( $id ),
			'all'     => (bool) $all,
			'mine'    => (bool) $mine,
			'items'   => array_map(
				function ( $item ) {
					return array( 'uuid' => $item['uuid'], 'name' => $item['name'], 'created' => $item['created'] );
				},
				array_values( $items )
			),
			'current' => '' !== $current && in_array( $current, array_column( $items, 'uuid' ), true ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar.                                                             */
	/* ------------------------------------------------------------------ */

	protected static function apply( array $plan ) {
		switch ( $plan['kind'] ) {
			case 'app_create':
				return self::create( $plan );
			case 'app_revoke':
				return self::revoke( $plan );
		}
		$id      = (int) $plan['user'];
		$mail    = ! empty( $plan['confirm_email'] ) ? (string) $plan['changes']['user_email'][1] : '';
		$before  = array();
		$want    = array();
		foreach ( $plan['changes'] as $field => $pair ) {
			$before[ $field ] = (string) $pair[0];
			if ( 'user_email' !== $field || '' === $mail ) {
				$want[ $field ] = (string) $pair[1];
			}
		}
		$entry = array( 'kind' => 'update', 'target' => $id, 'before' => $before, 'after' => array(), 'pending' => '' !== $mail ? 1 : 0 );
		$had = '' !== $mail ? get_user_meta( $id, self::PENDING, true ) : '';
		if ( '' !== $mail ) {
			// Sólo que había otro esperando: el pedido lleva el código de su enlace, y ése no se guarda en el registro.
			$entry['waiting'] = '' !== self::pending( $id ) ? 1 : 0;
		}
		$change = self::begin( $entry );
		$off    = self::write( $id, $want );
		if ( ! $off && '' !== $mail && ! self::ask_own_email( $id, $mail ) ) {
			$off = array( 'user_email' );
			self::pending_back( $id, $had );
		}
		if ( $off ) {
			$left = self::write( $id, array_intersect_key( $before, $want ) );
			if ( ! $left ) {
				self::drop( $change );
			}
			return self::failed( 'No pude guardar ' . self::join( self::says( $off ) ), ! $left, self::join( self::says( $left ) ) );
		}
		self::done( $change, array( 'after' => $want + ( '' !== $mail ? array( 'user_email' => $mail ) : array() ) ) );
		return array(
			'ok'        => true,
			'change_id' => $change,
			'hecho'     => self::sentences( $plan, false, true )['lines'],
			'nota'      => ( '' !== $mail ? 'El correo todavía no cambia: WordPress mandó un mensaje a la dirección nueva y cambia cuando la persona abra su enlace. ' : '' ) . 'Se puede deshacer con action undo y este change_id.',
		);
	}

	/** Cómo se dicen esos datos de WordPress. */
	private static function says( array $fields ) {
		$out = array();
		foreach ( self::FIELDS as $f ) {
			if ( in_array( $f['f'], $fields, true ) ) {
				$out[] = $f['say'];
			}
		}
		return $out;
	}

	/**
	 * Escribe esos datos del perfil por el camino de WordPress (wp_update_user(): sus filtros y su aviso de cambio de
	 * correo) y comprueba cómo quedaron.
	 *
	 * @return string[] Los datos que no quedaron así (vacío: todo quedó).
	 */
	private static function write( $id, array $values ) {
		if ( ! $values ) {
			return array();
		}
		wp_update_user( wp_slash( array_merge( array( 'ID' => (int) $id ), $values ) ) );
		$now = self::current( $id );
		$off = array();
		foreach ( $values as $field => $value ) {
			if ( ! self::same_value( $field, $now[ $field ] ?? '', $value ) ) {
				$off[] = $field;
			}
		}
		return $off;
	}

	/**
	 * El cambio del correo propio como lo hace la pantalla «Perfil»: queda pendiente y WordPress manda el mensaje de
	 * confirmación a la dirección nueva. La función del núcleo lee el formulario: se le pone y se deja como estaba.
	 */
	private static function ask_own_email( $id, $mail ) {
		$keep = array();
		foreach ( array( 'email', 'user_id' ) as $key ) {
			$keep[ $key ] = array_key_exists( $key, $_POST ) ? array( $_POST[ $key ] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		$errors = $GLOBALS['errors'] ?? null;
		try {
			$_POST['email']    = $mail;
			$_POST['user_id']  = (int) $id;
			$GLOBALS['errors'] = new WP_Error();
			send_confirmation_on_profile_email( (int) $id );
		} catch ( \Throwable $e ) {
			unset( $e );
		} finally {
			foreach ( $keep as $key => $had ) {
				if ( null === $had ) {
					unset( $_POST[ $key ] );
				} else {
					$_POST[ $key ] = $had[0];
				}
			}
			$GLOBALS['errors'] = $errors;
		}
		return 0 === strcasecmp( self::pending( $id ), $mail );
	}

	/** Deja el correo pendiente como estaba antes (otro pedido anterior, o ninguno). */
	private static function pending_back( $id, $had ) {
		if ( is_array( $had ) && ! empty( $had['newemail'] ) ) {
			update_user_meta( (int) $id, self::PENDING, $had );
		} else {
			delete_user_meta( (int) $id, self::PENDING );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Contraseñas de aplicación: crear, guardar cifrada, mostrar, revocar. */
	/* ------------------------------------------------------------------ */

	private static function can_keep() {
		return function_exists( 'sodium_crypto_secretbox' ) && function_exists( 'sodium_crypto_secretbox_open' ) && function_exists( 'random_bytes' );
	}

	private static function box_name( $uuid ) {
		return self::BOX . md5( (string) $uuid );
	}

	/** La llave del cifrado: sale de la sal del sitio, de quien la pidió y del identificador. No se guarda. */
	private static function box_key( $by, $uuid ) {
		return hash_hmac( 'sha256', 'digitalisimo-ai-app-password|' . (int) $by . '|' . $uuid, wp_salt( 'secure_auth' ), true );
	}

	/** Guarda cifrado el valor recién creado, quince minutos, para quien lo pidió. */
	private static function keep( $uuid, $secret, $for, $name ) {
		$by = (int) get_current_user_id();
		try {
			$nonce = random_bytes( 24 );
			$box   = sodium_crypto_secretbox( (string) $secret, $nonce, self::box_key( $by, $uuid ) );
		} catch ( \Throwable $e ) {
			return false;
		}
		if ( ! is_string( $box ) || '' === $box ) {
			return false;
		}
		return (bool) set_transient( self::box_name( $uuid ), array( 'by' => $by, 'for' => (int) $for, 'name' => (string) $name, 'box' => base64_encode( $nonce . $box ) ), self::TTL );
	}

	private static function open( array $row, $uuid ) {
		$raw = base64_decode( (string) ( $row['box'] ?? '' ), true );
		if ( ! is_string( $raw ) || strlen( $raw ) <= 24 ) {
			return '';
		}
		try {
			$plain = sodium_crypto_secretbox_open( substr( $raw, 24 ), substr( $raw, 0, 24 ), self::box_key( (int) ( $row['by'] ?? 0 ), $uuid ) );
		} catch ( \Throwable $e ) {
			return '';
		}
		return is_string( $plain ) ? $plain : '';
	}

	/** Donde la persona que la pidió la ve, una sola vez. */
	public static function link( $uuid ) {
		return admin_url( 'admin-post.php?action=' . self::SCREEN . '&id=' . rawurlencode( (string) $uuid ) );
	}

	private static function create( array $plan ) {
		$id     = (int) $plan['user'];
		$name   = (string) $plan['name'];
		$change = self::begin( array( 'kind' => 'app_create', 'target' => $id, 'name' => $name, 'uuid' => '' ) );
		$uuid   = '';
		$kept   = false;
		try {
			$made = WP_Application_Passwords::create_new_application_password( $id, array( 'name' => $name ) );
			if ( is_array( $made ) && is_string( $made[0] ?? null ) && is_string( $made[1]['uuid'] ?? null ) && '' !== $made[1]['uuid'] ) {
				$uuid = $made[1]['uuid'];
				$kept = self::keep( $uuid, $made[0], $id, $name );
			}
			unset( $made );
		} catch ( \Throwable $e ) {
			$kept = false;
		}
		if ( '' === $uuid ) {
			// WordPress no la creó: no se escribió nada.
			self::drop( $change );
			return self::error( 'not_created', 'WordPress no dejó crear la contraseña de aplicación «' . self::clip( $name ) . '». No cambié nada.', 422 );
		}
		if ( ! $kept ) {
			// Existe pero nadie podría verla: no se deja una contraseña que nadie conoce.
			$gone = true === WP_Application_Passwords::delete_application_password( $id, $uuid );
			if ( $gone ) {
				self::drop( $change );
			} else {
				self::done( $change, array( 'uuid' => $uuid ) );
			}
			return self::failed( 'Creé la contraseña de aplicación «' . self::clip( $name ) . '» pero no pude guardarla para enseñártela', $gone, 'la contraseña quedó creada y nadie conoce su valor: revócala' );
		}
		self::done( $change, array( 'uuid' => $uuid ) );
		return array(
			'ok'        => true,
			'change_id' => $change,
			'hecho'     => array( 'Creé la contraseña de aplicación «' . self::clip( $name ) . '» para ' . self::account( $id ) . '.' ),
			'ver_en'    => self::link( $uuid ),
			'nota'      => 'El valor no pasa por el chat ni lo conoces tú: dale a la persona el enlace ver_en tal cual. Ahí la ve UNA sola vez, con su sesión, en los próximos quince minutos; el programa también necesita su nombre de usuario, que sale en esa pantalla. Se revoca con action undo y este change_id.',
		);
	}

	private static function revoke( array $plan ) {
		$id   = (int) $plan['user'];
		$done = array();
		foreach ( $plan['items'] as $item ) {
			$gone = WP_Application_Passwords::delete_application_password( $id, (string) $item['uuid'] );
			if ( true !== $gone ) {
				if ( ! $done ) {
					return self::error( 'not_revoked', 'WordPress no dejó revocar la contraseña de aplicación «' . self::clip( self::safe( $item['name'], $id ) ) . '». No cambié nada.', 422 );
				}
				return self::error( 'apply_partial', 'Revoqué ' . self::join( $done ) . ', pero no pude revocar «' . self::clip( self::safe( $item['name'], $id ) ) . '». Revísalo en ' . self::profile_link( $id ), 500 );
			}
			delete_transient( self::box_name( $item['uuid'] ) );
			$done[] = '«' . self::clip( self::safe( $item['name'], $id ) ) . '»';
		}
		return array(
			'ok'    => true,
			'hecho' => array( ( 1 === count( $done ) ? 'Revoqué la contraseña de aplicación ' : 'Revoqué las contraseñas de aplicación ' ) . self::join( $done ) . ' de ' . self::account( $id ) . '.' ),
			'nota'  => 'Los programas que la usaban ya no pueden entrar. No se puede deshacer: si hace falta, se crea otra.',
		);
	}

	/**
	 * La pantalla de admin-post.php que muestra una contraseña recién creada: sólo a quien la pidió, con su sesión; al
	 * llegar enseña un botón y sólo ese botón (POST con nonce) la muestra, una vez. Después, o pasados quince minutos,
	 * ya no existe en ningún lado.
	 */
	public static function reveal() {
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		if ( ! headers_sent() ) {
			header( 'Content-Type: text/html; charset=utf-8' );
			header( 'Referrer-Policy: no-referrer' );
			header( 'X-Robots-Tag: noindex, nofollow' );
		}
		// phpcs:disable WordPress.Security.NonceVerification -- el nonce se comprueba en reveal_html().
		$post = 'POST' === strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
		$from = $post ? $_POST : $_GET;
		$id   = is_string( $from['id'] ?? null ) ? wp_unslash( $from['id'] ) : '';
		$seal = $post && is_string( $_POST['_wpnonce'] ?? null ) ? wp_unslash( $_POST['_wpnonce'] ) : '';
		// phpcs:enable
		echo self::reveal_html( $id, $post, $seal ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cada dato va escapado en reveal_html().
		exit;
	}

	/** Sin sesión: a la pantalla de entrada, y de ahí de vuelta. */
	public static function reveal_login() {
		if ( function_exists( 'auth_redirect' ) ) {
			auth_redirect();
		}
		exit;
	}

	/**
	 * El HTML de esa pantalla (aparte de la salida, para poder probarlo).
	 *
	 * @param string $uuid   El identificador del enlace.
	 * @param bool   $post   La petición es el POST del botón.
	 * @param string $nonce  El nonce que mandó el botón.
	 */
	public static function reveal_html( $uuid, $post = false, $nonce = '' ) {
		$uuid = is_string( $uuid ) ? strtolower( trim( $uuid ) ) : '';
		$me   = (int) get_current_user_id();
		$gone = '<p>Esta contraseña ya se mostró una vez, o ya pasaron los quince minutos que había para verla.</p><p>Si no alcanzaste a copiarla, pide que se revoque y que se cree otra.</p>';
		if ( ! $me ) {
			return self::page( 'Entra a tu sitio', '<p>Para ver esta contraseña primero entra a tu sitio con tu usuario.</p>' );
		}
		$row = preg_match( '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/', $uuid ) ? get_transient( self::box_name( $uuid ) ) : false;
		if ( ! is_array( $row ) || empty( $row['box'] ) ) {
			return self::page( 'Ya no se puede ver', $gone );
		}
		if ( (int) ( $row['by'] ?? 0 ) !== $me ) {
			return self::page( 'No es para este usuario', '<p>Esta contraseña sólo la puede ver la persona que la pidió, con su propia sesión.</p>' );
		}
		$for    = (int) ( $row['for'] ?? 0 );
		$name   = '«' . esc_html( (string) ( $row['name'] ?? '' ) ) . '»';
		$action = self::SCREEN . '_' . $uuid;
		if ( ! $post ) {
			return self::page(
				'Contraseña de aplicación ' . ( $row['name'] ?? '' ),
				'<p>La contraseña de aplicación ' . $name . ' de ' . esc_html( self::account( $for ) ) . ' ya está creada.</p>'
				. '<p><strong>Se muestra una sola vez.</strong> Ten a la mano el programa donde la vas a pegar: al cerrar esta página ya no se puede volver a ver.</p>'
				. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
				. '<input type="hidden" name="action" value="' . esc_attr( self::SCREEN ) . '">'
				. '<input type="hidden" name="id" value="' . esc_attr( $uuid ) . '">'
				. '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $action ) ) . '">'
				. '<button type="submit">Mostrar la contraseña</button></form>'
			);
		}
		if ( ! wp_verify_nonce( (string) $nonce, $action ) ) {
			return self::page( 'Abre el enlace otra vez', '<p>El permiso de esta página venció. <a href="' . esc_url( self::link( $uuid ) ) . '">Ábrela de nuevo</a> y oprime el botón.</p>' );
		}
		// Una sola vez: primero deja de existir, después se muestra.
		if ( ! delete_transient( self::box_name( $uuid ) ) || false !== get_transient( self::box_name( $uuid ) ) ) {
			return self::page( 'Ya no se puede ver', $gone );
		}
		$plain = class_exists( 'WP_Application_Passwords' ) && WP_Application_Passwords::get_user_application_password( $for, $uuid ) ? self::open( $row, $uuid ) : '';
		if ( '' === $plain ) {
			return self::page( 'Ya no se puede ver', '<p>Esa contraseña de aplicación ya se revocó o no se pudo leer. Pide que se cree otra.</p>' );
		}
		$shown = method_exists( 'WP_Application_Passwords', 'chunk_password' ) ? WP_Application_Passwords::chunk_password( $plain ) : $plain;
		return self::page(
			'Contraseña de aplicación ' . ( $row['name'] ?? '' ),
			'<p>Cópiala ahora y pégala en el programa que la va a usar. <strong>No se va a volver a mostrar.</strong></p>'
			. '<p>Usuario:</p><p><code>' . esc_html( self::login( $for ) ) . '</code></p>'
			. '<p>Contraseña de aplicación ' . $name . ':</p><p><code class="valor">' . esc_html( $shown ) . '</code></p>'
			. '<p>Con ella un programa entra a tu sitio con todo lo que puede hacer ' . esc_html( self::account( $for ) ) . '. Si ya no la necesitas, pide que se revoque.</p>'
		);
	}

	private static function page( $title, $body ) {
		return '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><meta name="referrer" content="no-referrer"><title>' . esc_html( $title ) . '</title>'
			. '<style>body{font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#f0f0f1;color:#1d2327;margin:0;padding:24px}hr{display:none}main{max-width:560px;margin:8vh auto;background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:24px 28px}h1{font-size:22px;margin:0 0 12px}code{display:block;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px;padding:10px 12px;font-size:18px;word-break:break-all;user-select:all}button{font:inherit;background:#2271b1;color:#fff;border:0;border-radius:4px;padding:10px 18px;cursor:pointer}a{color:#2271b1}</style>'
			. '</head><body><main><h1>' . esc_html( $title ) . '</h1><hr class="wp-header-end">' . $body . '<p><a href="' . esc_url( admin_url() ) . '">Volver al escritorio</a></p></main></body></html>';
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer.                                                            */
	/* ------------------------------------------------------------------ */

	protected static function undo_check( array $entry ) {
		$id = (int) ( $entry['target'] ?? 0 );
		if ( ! self::took_effect( $entry ) ) {
			return self::error( 'no_change', 'Ese cambio no llegó a hacerse: no hay nada que deshacer.' );
		}
		if ( ! $id || ! is_object( get_user_by( 'id', $id ) ) || ! self::is_member( $id ) ) {
			return self::error( 'gone', 'La cuenta de ese cambio ya no está en tu sitio.', 409 );
		}
		if ( 'app_create' === (string) ( $entry['kind'] ?? '' ) ) {
			if ( ! class_exists( 'WP_Application_Passwords' ) || ! self::may( 'delete_app_password', $id ) ) {
				return self::forbidden( 'Tu usuario no puede revocar contraseñas de aplicación de ' . self::account( $id ) . '.' );
			}
			$uuid = (string) ( $entry['uuid'] ?? '' );
			foreach ( self::app_items( $id ) as $item ) {
				if ( '' !== $uuid && $item['uuid'] === $uuid ) {
					return self::revoke_plan( $id, array( $item ), false, true );
				}
			}
			return self::error( 'nothing', 'Esa contraseña de aplicación ya no existe: no hay nada que revocar.' );
		}
		if ( ! self::may( 'edit_user', $id ) ) {
			return self::forbidden( 'Tu usuario no puede cambiar el perfil de ' . self::who( $id ) . '.' );
		}
		$now     = self::current( $id );
		$pending = ! empty( $entry['pending'] );
		$changes = array();
		$moved   = array();
		foreach ( (array) ( $entry['after'] ?? array() ) as $field => $after ) {
			if ( ! isset( $now[ $field ] ) ) {
				continue;
			}
			if ( 'user_email' === $field && $pending ) {
				if ( 0 === strcasecmp( $now['user_email'], (string) $after ) ) {
					return self::error( 'confirmed', 'Ese cambio de correo ya se confirmó desde el mensaje: ya no se puede cancelar. Si quieres otro correo, dime cuál.', 409 );
				}
				if ( 0 !== strcasecmp( self::pending( $id ), (string) $after ) ) {
					$moved[] = 'el correo que espera confirmación';
				}
				$changes[ $field ] = array( (string) $after, $now['user_email'] );
				continue;
			}
			if ( ! self::same_value( $field, $now[ $field ], $after ) ) {
				$moved = array_merge( $moved, self::says( array( $field ) ) );
			}
			$changes[ $field ] = array( (string) $after, (string) ( $entry['before'][ $field ] ?? '' ) );
		}
		if ( $moved ) {
			return self::error( 'changed_since', 'Después de ese cambio alguien cambió ' . self::join( array_unique( $moved ) ) . ' en ese perfil: no lo deshago para no borrar ese cambio.', 409 );
		}
		if ( ! $changes ) {
			return self::error( 'no_change', 'Ese cambio no dejó nada que deshacer.' );
		}
		if ( isset( $changes['user_email'] ) && ! $pending ) {
			$owner = email_exists( $changes['user_email'][1] );
			if ( $owner && (int) $owner !== $id ) {
				return self::error( 'email_taken', 'El correo de antes ahora lo usa otra cuenta: no lo puedo regresar.', 409 );
			}
		}
		return array( 'kind' => 'update', 'user' => $id, 'self' => self::is_me( $id ), 'changes' => $changes, 'confirm_email' => $pending && isset( $changes['user_email'] ), 'waiting' => $pending && ! empty( $entry['waiting'] ) );
	}

	protected static function apply_undo( array $plan ) {
		if ( 'app_revoke' === $plan['kind'] ) {
			return self::revoke( $plan );
		}
		$id     = (int) $plan['user'];
		$cancel = ! empty( $plan['confirm_email'] );
		$values = array();
		foreach ( $plan['changes'] as $field => $pair ) {
			if ( 'user_email' !== $field || ! $cancel ) {
				$values[ $field ] = (string) $pair[1];
			}
		}
		$left = self::says( self::write( $id, $values ) );
		if ( $cancel ) {
			// Como «Cancelar» en la pantalla «Perfil». Si antes esperaba otro, ese pedido no vuelve: la tarjeta lo dice.
			self::pending_back( $id, '' );
			if ( '' !== self::pending( $id ) ) {
				$left[] = 'el correo que espera confirmación';
			}
		}
		if ( $left ) {
			return self::error( 'undo_partial', 'No pude regresar ' . self::join( $left ) . ' a como estaba' . ( count( $left ) < count( $plan['changes'] ) ? '; lo demás sí quedó como antes' : '' ) . '. Revísalo antes de volver a intentarlo.', 500 );
		}
		return array( 'ok' => true, 'hecho' => self::sentences( $plan, true, true )['lines'] );
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta, en llano.                                                */
	/* ------------------------------------------------------------------ */

	public static function card( array $input ) {
		$plan = self::plan( $input );
		return is_wp_error( $plan ) ? null : self::card_of( $plan, false );
	}

	protected static function undo_card( array $plan ) {
		return self::card_of( $plan, true );
	}

	private static function card_of( array $plan, $undo ) {
		$id = (int) $plan['user'];
		$of = self::is_me( $id ) ? 'tu cuenta' : 'la cuenta de ' . self::whom( $id );
		if ( 'app_create' === $plan['kind'] ) {
			return array(
				'text'      => 'Voy a crear una contraseña de aplicación llamada «' . self::clip( $plan['name'] ) . '» para ' . $of . '. Con esa contraseña un programa entra a tu sitio ' . ( $plan['self'] ? 'con tu cuenta, con todo lo que tú puedes hacer' : 'como ' . self::who( $id ) . ', con todo lo que esa persona puede hacer' ) . '. No te la voy a decir aquí: te doy un enlace donde la ves una sola vez.',
				'undo'      => true,
				'details'   => array(),
				'ack'       => true,
				'ack_label' => 'Sí, entiendo que con esa contraseña un programa entra con todo lo que puede hacer esa cuenta.',
			);
		}
		if ( 'app_revoke' === $plan['kind'] ) {
			$items = $plan['items'];
			$many  = count( $items ) > 1;
			$names = array_map(
				function ( $item ) {
					return '«' . self::clip( Digitalisimo_AI_Users::shown_text( $item['name'] ) ) . '»';
				},
				array_slice( $items, 0, 12 )
			);
			if ( $many ) {
				$text = 'Voy a revocar las ' . self::count_words( count( $items ) ) . ' contraseñas de aplicación de ' . $of . ': ' . self::join( $names ) . ( count( $items ) > 12 ? ' y las demás' : '' ) . '.';
			} else {
				$text = 'Voy a revocar la contraseña de aplicación ' . $names[0] . ( ! empty( $plan['mine'] ) ? ' que creé para ' . $of : ' de ' . $of . ', creada el ' . self::stamp( $items[0]['created'], 'j \d\e F \d\e Y' ) ) . '.';
			}
			if ( ! empty( $plan['current'] ) ) {
				$text .= ( $many ? ' Una de ellas es' : ' Es' ) . ' la contraseña con la que está conectado este programa: al revocarla, este programa deja de poder entrar a tu sitio.';
			}
			return array(
				'text'      => $text,
				'undo'      => false,
				'final'     => ( $many ? 'Los programas que las usan dejan' : 'Los programas que la usan dejan' ) . ' de poder entrar a tu sitio. No se puede deshacer.',
				'details'   => array(),
				'ack'       => true,
				'ack_label' => $many ? 'Sí, entiendo que los programas que las usan dejan de poder entrar.' : 'Sí, entiendo que los programas que la usan dejan de poder entrar.',
			);
		}
		$says  = self::sentences( $plan, $undo );
		$whose = $plan['self'] ? 'tu perfil' : 'el perfil de ' . self::whom( $id );
		$card  = array( 'text' => ( $undo ? 'Voy a dejar ' . $whose . ' como estaba antes de mi cambio: ' : 'En ' . $whose . ': ' ) . implode( ' ', $says['lines'] ), 'undo' => ! $undo, 'details' => self::email_rows( $plan, $undo ) );
		return '' !== $says['ack'] ? $card + array( 'ack' => true, 'ack_label' => $says['ack'] ) : $card + array( 'ack' => false );
	}

	/**
	 * Una frase por dato que cambia, de la diferencia entre el perfil de hoy y el que quedaría, y la casilla si cambia
	 * el correo de otra persona. `$undo`: es un deshacer (el correo pendiente se cancela). `$done`: es el resultado. Los
	 * correos van completos en la tarjeta que ve la persona y tapados en lo que vuelve al modelo (shown_email()), menos el
	 * que se pidió en esta misma llamada.
	 *
	 * @return array{lines:string[],ack:string}
	 */
	private static function sentences( array $plan, $undo = false, $done = false ) {
		$user  = get_user_by( 'id', (int) $plan['user'] );
		$user  = is_object( $user ) ? $user : null;
		$veil  = function ( $email ) use ( $user ) {
			return '«' . self::clip( Digitalisimo_AI_Users::shown_email( $email, $user ), 160 ) . '»';
		};
		$given = function ( $email ) use ( $veil, $undo, $done ) {
			return $undo || $done ? $veil( $email ) : '«' . self::clip( $email, 160 ) . '»';
		};
		$lines = array();
		$ack   = '';
		$quote = function ( $text, $none, $max = 80 ) use ( $user ) {
			return '' === trim( (string) $text ) ? $none : '«' . self::clip( Digitalisimo_AI_Users::shown_text( self::plain_text( $text ), $user ), $max ) . '»';
		};
		$named = array( 'first_name' => array( 'El nombre', 'nada', 'se quita' ), 'last_name' => array( 'El apellido', 'nada', 'se quita' ), 'nickname' => array( 'El alias', 'nada', 'se quita' ), 'display_name' => array( 'El nombre que se muestra en el sitio', 'nada', 'se quita' ), 'user_url' => array( 'La página web', 'ninguna', 'se quita' ) );
		$turns = array(
			'show_admin_bar_front' => array( 'Al ver el sitio va a aparecer la barra de herramientas de arriba.', 'Al ver el sitio ya no va a aparecer la barra de herramientas de arriba.' ),
			'rich_editing'         => array( 'El editor visual queda activado al escribir.', 'El editor visual queda desactivado al escribir: sólo se va a ver el código.' ),
			'syntax_highlighting'  => array( 'El código se va a ver con colores al editarlo.', 'El código se va a ver sin colores al editarlo.' ),
			'comment_shortcuts'    => array( 'Los atajos de teclado para moderar comentarios quedan activados.', 'Los atajos de teclado para moderar comentarios quedan desactivados.' ),
		);
		foreach ( $plan['changes'] as $field => $pair ) {
			$old = (string) $pair[0];
			$new = (string) $pair[1];
			if ( isset( $named[ $field ] ) ) {
				list( $say, $none, $gone ) = $named[ $field ];
				$lines[] = '' === $new ? $say . ' ' . $gone . ' (antes: ' . $quote( $old, $none ) . ').' : $say . ' va a ser ' . $quote( $new, $none ) . ' (antes: ' . $quote( $old, $none ) . ').';
			} elseif ( isset( $turns[ $field ] ) ) {
				$lines[] = $turns[ $field ][ 'true' === $new ? 0 : 1 ];
			} elseif ( 'description' === $field ) {
				$lines[] = '' === $new ? 'La biografía se quita (antes: ' . $quote( $old, 'nada' ) . ').' : 'La biografía va a decir: ' . $quote( $new, 'nada', 300 ) . ( '' === $old ? ' (antes no tenía).' : ' (antes: ' . $quote( $old, 'nada' ) . ').' );
			} elseif ( 'locale' === $field ) {
				$lines[] = 'El idioma del escritorio va a ser ' . self::language_word( $new ) . ' (antes: ' . self::language_word( $old ) . ').';
			} elseif ( 'user_email' === $field && ! empty( $plan['confirm_email'] ) ) {
				$lines[] = $undo
					? 'Se cancela el cambio de correo a ' . $veil( $old ) . ' que espera confirmación: tu correo sigue siendo ' . $veil( $new ) . '.' . ( empty( $plan['waiting'] ) ? '' : ' El otro correo que esperaba antes no vuelve a quedar pendiente: si lo quieres, hay que pedirlo otra vez.' )
					: 'WordPress va a mandar un mensaje a ' . $given( $new ) . ' para confirmarlo: tu correo sigue siendo ' . $veil( $old ) . ' hasta que abras el enlace de ese mensaje.';
			} elseif ( 'user_email' === $field ) {
				$lines[] = 'El correo va a ser ' . $given( $new ) . ' (antes: ' . $veil( $old ) . '). Quien controle ese correo puede cambiar la contraseña de esa cuenta y entrar como ' . self::who( $plan['user'] ) . '. WordPress le avisa del cambio a su correo de antes.';
				$ack     = 'Sí, entiendo que quien controle ese correo puede entrar a esa cuenta.';
			}
		}
		return array( 'lines' => $lines, 'ack' => $ack );
	}

	/** «Ver detalles»: los correos del cambio, completos donde sólo los ve la persona (email_for_person()). */
	private static function email_rows( array $plan, $undo ) {
		if ( ! isset( $plan['changes']['user_email'] ) ) {
			return array();
		}
		list( $old, $new ) = $plan['changes']['user_email'];
		if ( $undo && ! empty( $plan['confirm_email'] ) ) {
			return array( array( 'Correo que se cancela', self::email_for_person( $old ) ), array( 'Correo de hoy', self::email_for_person( $new ) ) );
		}
		return array( array( $undo ? 'Correo al que vuelve' : 'Correo nuevo', $undo ? self::email_for_person( $new ) : self::clip( (string) $new, 160 ) ), array( 'Correo de hoy', self::email_for_person( $old ) ) );
	}

	/** Con qué usuario se nombra a esa persona ante el modelo: el suyo, o su número de cuenta si es un correo. */
	private static function handle( $user ) {
		return is_object( $user ) ? Digitalisimo_AI_Users::handle( $user ) : '';
	}
}
