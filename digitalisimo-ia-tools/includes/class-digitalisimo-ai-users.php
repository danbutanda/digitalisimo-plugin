<?php
defined( 'ABSPATH' ) || exit;

/**
 * Los usuarios del sitio desde el Asistente y el MCP del sitio (pedido del dueño del 2026-12-04: «el Asistente debe
 * poder hacer todo, preguntando antes en lenguaje claro, sobre todo en lo sensible»).
 *
 * La Ability `digitalisimo-ia/users`:
 * - `search` (sólo lee, sin tarjeta): quiénes coinciden con un nombre, con su rol en llano y cuánto contenido tienen.
 *   El correo sólo sale (y sólo se busca por correo) si la persona tiene `list_users`, como la API de WordPress.
 * - `create`: una persona nueva con su rol. WordPress le manda su correo de bienvenida para que ELLA elija su
 *   contraseña: la contraseña nunca pasa por el chat ni por el modelo. En una red, si el correo ya tiene cuenta en otro
 *   sitio, se le da acceso a éste (`promote_users`).
 * - `set_role`: cambia el rol (`promote_users` y `edit_user` de esa persona).
 * - `remove`: la quita del sitio pasando su contenido a otra persona (`reassign_to`); en una red, sólo de este sitio
 *   (`remove_users`), salvo un superadministrador con `from_network` (y nunca si tiene otros sitios). No se deshace.
 * - `reset_password`: sólo manda el correo de WordPress para elegir una contraseña nueva (`edit_user`).
 * - `undo`: regresa un cambio de rol, o quita a quien se creó si no tiene contenido.
 *
 * Reglas fijas: dar el rol de administrador lleva aviso fuerte y casilla (la exige el servidor al confirmar); nunca se
 * quita, ni se le quita el rol de administrador, al último administrador del sitio ni al usuario que chatea. Sólo se
 * dan los roles que la persona puede dar (`get_editable_roles()`). Todo se resuelve ANTES de escribir (plan()), también
 * en el permiso de la Ability: un nombre que coincide con varios, algo que no existe o un permiso que falta salen como
 * error sin tarjeta. El registro para deshacer (CHANGES, sin carga automática) guarda sólo números y roles.
 */
final class Digitalisimo_AI_Users {
	const NAME    = 'digitalisimo-ia/users';
	const CHANGES = 'digitalisimo_ai_users_changes';
	const MAX     = 100;
	const DAYS    = 30;
	/** Prefijo de sus errores: los 4xx salen antes de escribir (Digitalisimo_AI_Assistant_Tools::NOT_APPLIED_PREFIXES). */
	const ERR     = 'digitalisimo_ia_users_';
	const ACTIONS = array( 'search', 'create', 'set_role', 'remove', 'reset_password', 'undo' );
	/** Cómo se dice cada rol conocido; los demás, con su nombre traducido. */
	const ROLE_WORDS = array(
		'administrator' => 'administrador',
		'editor'        => 'editor',
		'author'        => 'autor',
		'contributor'   => 'colaborador',
		'subscriber'    => 'suscriptor',
		'customer'      => 'cliente',
		'shop_manager'  => 'encargado de la tienda',
	);
	/** Otras formas de decir un rol. */
	const ROLE_ALIASES = array(
		'admin'                 => 'administrator',
		'administradora'        => 'administrator',
		'editora'               => 'editor',
		'autora'                => 'author',
		'colaboradora'          => 'contributor',
		'suscriptora'           => 'subscriber',
		'gestor de la tienda'   => 'shop_manager',
		'gestor de tienda'      => 'shop_manager',
		'encargada de la tienda' => 'shop_manager',
		'vendedor'              => 'shop_manager',
	);

	private static $hooked = false;

	public static function register() {
		if ( ! self::$hooked ) {
			self::$hooked = true;
			add_filter( 'digitalisimo_ai_assistant_card', array( __CLASS__, 'card_filter' ), 10, 3 );
			add_filter( 'digitalisimo_ai_assistant_action_kinds', array( __CLASS__, 'action_kinds' ) );
		}
		if ( ! function_exists( 'wp_register_ability' ) || ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::NAME ) ) ) {
			return;
		}
		wp_register_ability( self::NAME, Digitalisimo_AI_Confirm::wrap( self::NAME, self::definition() ) );
	}

	/** Sólo buscar corre sin tarjeta; lo demás, con la tarjeta de un cambio que puede no tener vuelta atrás. */
	public static function action_kinds( $all ) {
		$all              = is_array( $all ) ? $all : array();
		$all[ self::NAME ] = array( 'search' => 'read', 'create' => 'destructive', 'set_role' => 'destructive', 'remove' => 'destructive', 'reset_password' => 'destructive', 'undo' => 'destructive' );
		return $all;
	}

	public static function definition() {
		return array(
			'label'               => 'Usuarios del sitio',
			'description'         => 'Las personas que entran al escritorio del sitio. action search sólo busca (user: nombre, usuario o correo; vacío lista a todos): su rol, si es tu usuario y cuánto contenido tiene, y los roles que se pueden dar. create: una persona nueva (name, email y role; WordPress le manda un correo para que ella elija su contraseña: nunca pidas, escribas ni inventes contraseñas). set_role: cambia su rol (user y role). remove: la quita del sitio y su contenido pasa a otra persona (reassign_to); no se deshace. reset_password: le manda el correo para elegir una contraseña nueva. undo (con el change_id de ese cambio): regresa un cambio de rol o quita a quien se acaba de crear si no tiene contenido. Los roles van en español (administrador, editor, autor, colaborador, suscriptor, cliente…). No quita ni le baja el rol al último administrador ni a quien chatea. Si un nombre coincide con varios, no cambia nada: pregunta cuál y vuelve a llamar con su usuario.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'       => array( 'type' => 'string', 'enum' => self::ACTIONS ),
					'user'         => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Nombre visible, usuario o correo de la persona.' ),
					'name'         => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Nombre de la persona nueva (create).' ),
					'email'        => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Correo de la persona nueva (create).' ),
					'username'     => array( 'type' => 'string', 'maxLength' => 60, 'description' => 'Usuario para entrar (create; si falta, sale del correo).' ),
					'role'         => array( 'type' => 'string', 'maxLength' => 60, 'description' => 'El rol, en español o en inglés.' ),
					'reassign_to'  => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'A quién pasa el contenido de la persona que se quita.' ),
					'from_network' => array( 'type' => 'boolean', 'description' => 'En una red, borrar su cuenta de toda la red (sólo superadministrador).' ),
					'change_id'    => array( 'type' => 'string', 'maxLength' => 32, 'description' => 'El cambio a deshacer.' ),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( __CLASS__, 'execute' ),
			'permission_callback' => array( __CLASS__, 'permission' ),
			'meta'                => array(
				'show_in_rest' => true,
				// Destructiva entera: el Asistente decide acción por acción con action_kinds().
				'annotations'  => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			),
		);
	}

	/** Alguna capacidad de usuarios para entrar; cambiar o deshacer: el plan completo, con sus permisos. */
	public static function permission( $input = null ) {
		if ( ! is_user_logged_in() || ! self::can_any() ) {
			return false;
		}
		$input  = is_array( $input ) ? $input : array();
		$action = (string) ( $input['action'] ?? '' );
		if ( 'search' === $action ) {
			return true;
		}
		$plan = self::plan( $input );
		return is_wp_error( $plan ) ? $plan : true;
	}

	public static function execute( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
		$action = (string) ( $input['action'] ?? '' );
		if ( 'search' === $action ) {
			return self::search( $input );
		}
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		switch ( $plan['action'] ) {
			case 'create':
				return self::apply_create( $plan );
			case 'set_role':
				return self::apply_role( $plan );
			case 'remove':
				return self::apply_remove( $plan );
			case 'reset_password':
				return self::apply_reset( $plan );
			default:
				return self::apply_undo( $plan );
		}
	}

	/**
	 * Cambiar el rol de esa persona: promote_users y promote_user, como «Cambiar rol» de Usuarios; en un sitio suelto,
	 * además edit_user (en una red edit_user sobre otros es sólo del superadministrador y el núcleo no lo pide aquí).
	 */
	private static function can_promote( $id ) {
		return current_user_can( 'promote_users' ) && current_user_can( 'promote_user', (int) $id ) && ( is_multisite() || current_user_can( 'edit_user', (int) $id ) );
	}

	private static function can_any() {
		foreach ( array( 'list_users', 'create_users', 'promote_users', 'delete_users', 'remove_users', 'edit_users' ) as $cap ) {
			if ( current_user_can( $cap ) ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------ */
	/* Buscar.                                                              */
	/* ------------------------------------------------------------------ */

	private static function search( array $input ) {
		$emails = current_user_can( 'list_users' );
		$text   = self::clean( $input['user'] ?? '' );
		$users  = '' === $text ? self::site_users() : self::matches( $text );
		$out    = array( 'usuarios' => array(), 'total' => count( $users ) );
		foreach ( array_slice( $users, 0, 20 ) as $user ) {
			$row = array(
				'nombre'    => self::called( $user ),
				'usuario'   => self::handle( $user ),
				'rol'       => self::roles_phrase( (array) $user->roles ),
				'contenido' => self::content_count( (int) $user->ID ),
			);
			if ( (int) $user->ID === (int) get_current_user_id() ) {
				$row['es_tu_usuario'] = true;
			}
			if ( $emails ) {
				$row['correo'] = self::masked_email( $user->user_email, $user );
			}
			$out['usuarios'][] = $row;
		}
		if ( '' !== $text && ! $users ) {
			$out['nota'] = 'No hay nadie con ese nombre en tu sitio.';
		}
		$out['roles_que_puedes_dar'] = array_values( array_map( array( __CLASS__, 'role_word' ), array_keys( self::editable_roles() ) ) );
		$last                        = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$out['ultimo_cambio'] = array( 'change_id' => $last['id'], 'que' => 'create' === $last['kind'] ? 'agregar a una persona' : 'cambiar un rol' );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* El plan de un cambio (sin escribir nada).                            */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		$action = (string) ( $input['action'] ?? '' );
		switch ( $action ) {
			case 'create':
				return self::plan_create( $input );
			case 'set_role':
				return self::plan_role( $input );
			case 'remove':
				return self::plan_remove( $input );
			case 'reset_password':
				return self::plan_reset( $input );
			case 'undo':
				return self::plan_undo( $input );
		}
		return self::error( 'action', 'Esa acción no existe: usa search, create, set_role, remove, reset_password o undo.' );
	}

	private static function plan_create( array $input ) {
		$email = sanitize_email( (string) ( $input['email'] ?? '' ) );
		$name  = self::clean( $input['name'] ?? '' );
		if ( self::is_masked( $input['email'] ?? '' ) ) {
			return self::error( 'email', self::MASKED_NOTE );
		}
		if ( '' === $email || ! is_email( $email ) ) {
			return self::error( 'email', 'Falta el correo de la persona nueva (o no es un correo válido): a ese correo le llega el aviso para elegir su contraseña.' );
		}
		$role = self::role( (string) ( $input['role'] ?? '' ), true );
		if ( is_wp_error( $role ) ) {
			return $role;
		}
		// Como el núcleo (edit_user() de wp-admin): elegir un rol distinto del de fábrica pide promote_users.
		if ( $role !== (string) get_option( 'default_role', 'subscriber' ) && ! current_user_can( 'promote_users' ) ) {
			return self::error( 'role_forbidden', 'Tu usuario puede agregar personas sólo con el rol de fábrica del sitio (' . self::role_word( (string) get_option( 'default_role', 'subscriber' ) ) . ').', 403 );
		}
		$plan     = array( 'action' => 'create', 'email' => $email, 'name' => $name, 'role' => $role, 'existing' => null, 'login' => '' );
		$existing = get_user_by( 'email', $email );
		if ( $existing ) {
			if ( ! is_multisite() || self::is_member( (int) $existing->ID ) ) {
				if ( ! current_user_can( 'create_users' ) && ! current_user_can( 'list_users' ) ) {
					return self::error( 'create_forbidden', 'Tu usuario no puede crear usuarios en este sitio.', 403 );
				}
				return self::error( 'exists', 'Ya hay alguien con ese correo en tu sitio: ' . self::called( $existing ) . '. Si quieres cambiarle el rol, eso sí se puede.' );
			}
			// En una red: ya tiene cuenta en otro sitio. Sin su aceptación sólo la agrega quien administra la red (el
			// núcleo le manda una invitación a confirmar a cualquier otro administrador): no se revela de quién es.
			if ( ! is_super_admin() || ! current_user_can( 'promote_users' ) ) {
				return self::error( 'network_forbidden', 'Ese correo ya tiene cuenta en otro sitio de tu red. Para sumarla a este sitio, la persona tiene que aceptar una invitación: eso lo hace quien administra la red.', 403 );
			}
			$plan['existing'] = $existing;
			$plan['name']     = (string) $existing->display_name;
			return $plan;
		}
		if ( ! current_user_can( 'create_users' ) ) {
			return self::error( 'create_forbidden', 'Tu usuario no puede crear usuarios en este sitio (eso lo hace quien administra el sitio' . ( is_multisite() ? ' o la red' : '' ) . ').', 403 );
		}
		$login = self::clean( $input['username'] ?? '' );
		if ( '' !== $login ) {
			$login = sanitize_user( $login, true );
			if ( '' === $login || username_exists( $login ) ) {
				return self::error( 'username', 'Ese usuario para entrar ya existe o no sirve: elige otro.' );
			}
		} else {
			$login = self::free_login( $email );
		}
		// En una red, las reglas de la red (dominios permitidos o vetados, nombres prohibidos), como al registrarse.
		if ( is_multisite() && function_exists( 'wpmu_validate_user_signup' ) ) {
			$check = wpmu_validate_user_signup( $login, $email );
			$errs  = is_array( $check ) && isset( $check['errors'] ) && is_wp_error( $check['errors'] ) ? $check['errors'] : null;
			if ( $errs && $errs->get_error_code() ) {
				return self::error( 'network_rules', 'Tu red no acepta ese usuario o ese correo: ' . wp_strip_all_tags( (string) $errs->get_error_message() ) );
			}
		}
		$plan['login'] = $login;
		if ( '' === $plan['name'] ) {
			$plan['name'] = $login;
		}
		return $plan;
	}

	private static function plan_role( array $input ) {
		$user = self::find( (string) ( $input['user'] ?? '' ) );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		if ( ! self::can_promote( (int) $user->ID ) ) {
			return self::error( 'role_forbidden', 'Tu usuario no puede cambiar el rol de ' . self::called( $user ) . '.', 403 );
		}
		if ( (int) $user->ID === (int) get_current_user_id() ) {
			return self::error( 'self', 'No cambio tu propio rol desde aquí: podrías quedarte sin acceso. Eso lo hace otra persona que administre el sitio.' );
		}
		$role = self::role( (string) ( $input['role'] ?? '' ), false );
		if ( is_wp_error( $role ) ) {
			return $role;
		}
		$before = array_values( array_map( 'strval', (array) $user->roles ) );
		if ( array( $role ) === $before ) {
			return self::error( 'nothing', self::called( $user ) . ' ya es ' . self::role_word( $role ) . ': no hay nada que cambiar.' );
		}
		if ( in_array( 'administrator', $before, true ) && 'administrator' !== $role && self::last_admin( (int) $user->ID ) ) {
			return self::error( 'last_admin', self::called( $user ) . ' es el único administrador del sitio: si le quito ese rol, nadie podría administrarlo. Primero da el rol de administrador a otra persona.' );
		}
		return array( 'action' => 'set_role', 'user' => $user, 'before' => $before, 'role' => $role );
	}

	private static function plan_remove( array $input ) {
		$user = self::find( (string) ( $input['user'] ?? '' ) );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		$id      = (int) $user->ID;
		$network = ! empty( $input['from_network'] );
		if ( $network && ! is_multisite() ) {
			$network = false;
		}
		if ( $network ) {
			if ( ! is_super_admin() || ! current_user_can( 'delete_users' ) ) {
				return self::error( 'network_forbidden', 'Sólo quien administra toda la red puede borrar una cuenta de la red. Desde aquí puedo quitarla sólo de este sitio.', 403 );
			}
			if ( is_super_admin( $id ) ) {
				return self::error( 'network_admin', self::called( $user ) . ' administra toda la red: su cuenta no se borra desde aquí.' );
			}
			if ( count( (array) get_blogs_of_user( $id ) ) > 1 ) {
				return self::error( 'other_sites', self::called( $user ) . ' también entra a otros sitios de la red: no borro su cuenta. Puedo quitarla sólo de este sitio.' );
			}
		} elseif ( is_multisite() ) {
			if ( ! current_user_can( 'remove_users' ) || ! current_user_can( 'remove_user', $id ) ) {
				return self::error( 'remove_forbidden', 'Tu usuario no puede quitar personas de este sitio.', 403 );
			}
		} elseif ( ! current_user_can( 'delete_users' ) || ! current_user_can( 'delete_user', $id ) ) {
			return self::error( 'remove_forbidden', 'Tu usuario no puede quitar personas de este sitio.', 403 );
		}
		if ( $id === (int) get_current_user_id() ) {
			return self::error( 'self', 'No te quito a ti mismo del sitio desde aquí: te quedarías sin acceso.' );
		}
		if ( in_array( 'administrator', (array) $user->roles, true ) && self::last_admin( $id ) ) {
			return self::error( 'last_admin', self::called( $user ) . ' es el único administrador del sitio: si lo quito, nadie podría administrarlo.' );
		}
		$plan = array( 'action' => 'remove', 'user' => $user, 'network' => $network, 'to' => null, 'count' => self::content_count( $id ), 'any' => self::content_count( $id, true ) );
		$to   = self::clean( $input['reassign_to'] ?? '' );
		if ( $plan['any'] > 0 ) {
			if ( '' === $to ) {
				return self::error( 'reassign', self::called( $user ) . ' tiene contenido en tu sitio (' . self::count_words( $plan['count'] ) . '): hace falta saber a quién se lo paso antes de quitarlo. Pregúntalo y vuelve a llamar con reassign_to.' );
			}
			$other = self::find( $to );
			if ( is_wp_error( $other ) ) {
				return $other;
			}
			if ( (int) $other->ID === $id ) {
				return self::error( 'reassign_same', 'Su contenido tiene que pasar a otra persona, no a la misma que se quita.' );
			}
			$plan['to'] = $other;
		}
		return $plan;
	}

	private static function plan_reset( array $input ) {
		$user = self::find( (string) ( $input['user'] ?? '' ) );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		if ( ! current_user_can( 'edit_user', (int) $user->ID ) ) {
			return self::error( 'reset_forbidden', 'Tu usuario no puede mandarle a ' . self::called( $user ) . ' el correo para cambiar su contraseña.', 403 );
		}
		if ( ! function_exists( 'retrieve_password' ) ) {
			return self::error( 'reset_missing', 'Tu WordPress es muy antiguo para mandar ese correo desde aquí.' );
		}
		return array( 'action' => 'reset_password', 'user' => $user );
	}

	private static function plan_undo( array $input ) {
		// Siempre con su change_id: «el último» se resolvería al confirmar y podría ser otro cambio que el de la tarjeta.
		$id = trim( (string) ( $input['change_id'] ?? '' ) );
		if ( '' === $id ) {
			return self::error( 'no_change', 'Falta cuál cambio deshacer: usa el change_id que devolvió ese cambio (search lo muestra en ultimo_cambio).' );
		}
		$entry = self::get( $id );
		if ( ! $entry ) {
			return self::error( 'no_change', 'No encontré ese cambio para deshacerlo (se guardan los de los últimos ' . self::DAYS . ' días).' );
		}
		if ( ! empty( $entry['undone'] ) ) {
			return self::error( 'already_undone', 'Ese cambio ya se deshizo.' );
		}
		$user = get_user_by( 'id', (int) $entry['target'] );
		if ( ! $user || ! self::is_member( (int) $user->ID ) ) {
			return self::error( 'gone', 'Esa persona ya no está en tu sitio: no hay nada que deshacer.' );
		}
		if ( (int) $user->ID === (int) get_current_user_id() ) {
			return self::error( 'self', 'Ese cambio es sobre tu propio usuario: no lo deshago desde aquí.' );
		}
		$now = array_values( array_map( 'strval', (array) $user->roles ) );
		if ( 'set_role' === $entry['kind'] ) {
			if ( ! self::can_promote( (int) $user->ID ) ) {
				return self::error( 'role_forbidden', 'Tu usuario no puede cambiar el rol de ' . self::called( $user ) . '.', 403 );
			}
			if ( self::differs( $now, (array) $entry['after'] ) ) {
				return self::error( 'changed_since', 'Después de ese cambio alguien cambió otra vez el rol de ' . self::called( $user ) . ': no lo deshago para no borrar ese cambio.', 409 );
			}
			$editable = self::editable_roles();
			foreach ( (array) $entry['before'] as $role ) {
				if ( ! isset( $editable[ $role ] ) ) {
					return self::error( 'role_forbidden', 'Tu usuario no puede volver a dar el rol de ' . self::role_word( $role ) . '.', 403 );
				}
			}
			if ( in_array( 'administrator', $now, true ) && ! in_array( 'administrator', (array) $entry['before'], true ) && self::last_admin( (int) $user->ID ) ) {
				return self::error( 'last_admin', self::called( $user ) . ' es ahora el único administrador del sitio: no le quito ese rol.' );
			}
			return array( 'action' => 'undo', 'entry' => $entry, 'user' => $user );
		}
		// Deshacer una creación: se quita a la persona si es la misma cuenta, con el rol que se le dio y sin nada suyo.
		if ( isset( $entry['registered'] ) && (string) $entry['registered'] !== (string) $user->user_registered ) {
			return self::error( 'gone', 'Esa cuenta ya no es la que agregué: no hay nada que deshacer.' );
		}
		if ( isset( $entry['role'] ) && array( (string) $entry['role'] ) !== $now ) {
			return self::error( 'changed_since', 'Después de agregarla alguien le cambió el rol a ' . self::called( $user ) . ': no la quito para no borrar ese cambio.', 409 );
		}
		if ( self::content_count( (int) $user->ID, true ) > 0 ) {
			return self::error( 'has_content', self::called( $user ) . ' ya tiene contenido en tu sitio: no la quito al deshacer. Si de verdad quieres quitarla, hay que decir a quién pasa su contenido.' );
		}
		if ( in_array( 'administrator', $now, true ) && self::last_admin( (int) $user->ID ) ) {
			return self::error( 'last_admin', self::called( $user ) . ' es ahora el único administrador del sitio: no la quito.' );
		}
		$cap = is_multisite() ? array( 'remove_users', 'remove_user' ) : array( 'delete_users', 'delete_user' );
		if ( ! current_user_can( $cap[0] ) || ! current_user_can( $cap[1], (int) $user->ID ) ) {
			return self::error( 'remove_forbidden', 'Tu usuario no puede quitar personas de este sitio.', 403 );
		}
		return array( 'action' => 'undo', 'entry' => $entry, 'user' => $user );
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar.                                                             */
	/* ------------------------------------------------------------------ */

	private static function apply_create( array $plan ) {
		$role = (string) $plan['role'];
		if ( $plan['existing'] ) {
			$id   = (int) $plan['existing']->ID;
			$done = add_user_to_blog( get_current_blog_id(), $id, $role );
			if ( is_wp_error( $done ) || ! $done ) {
				return self::error( 'create_failed', 'No pude darle acceso a este sitio. No cambié nada.', 500 );
			}
			$entry = self::add( array( 'kind' => 'create', 'target' => $id, 'role' => $role, 'registered' => (string) $plan['existing']->user_registered ) );
			return array( 'ok' => true, 'change_id' => $entry['id'], 'nombre' => self::called( $plan['existing'] ), 'rol' => self::role_word( $role ), 'nota' => 'Ya tenía cuenta en la red: entra con su contraseña de siempre. Se puede deshacer con action undo.' );
		}
		// Una contraseña al azar que nadie ve: la persona elige la suya con el enlace del correo de bienvenida.
		$pass = wp_generate_password( 24, true, true );
		if ( is_multisite() ) {
			$id = wpmu_create_user( $plan['login'], $pass, $plan['email'] );
			if ( ! $id ) {
				return self::error( 'create_failed', 'No pude crear a la persona. No cambié nada.', 500 );
			}
			$added = add_user_to_blog( get_current_blog_id(), (int) $id, $role );
			if ( is_wp_error( $added ) ) {
				// No se deja una cuenta huérfana en la red.
				if ( ! function_exists( 'wpmu_delete_user' ) ) {
					require_once ABSPATH . 'wp-admin/includes/ms.php';
				}
				wpmu_delete_user( (int) $id );
				return self::error( 'create_failed', 'No pude darle acceso a este sitio. No cambié nada.', 500 );
			}
			wp_update_user( array( 'ID' => (int) $id, 'display_name' => $plan['name'], 'nickname' => $plan['name'] ) );
		} else {
			$id = wp_insert_user( array( 'user_login' => $plan['login'], 'user_email' => $plan['email'], 'user_pass' => $pass, 'display_name' => $plan['name'], 'nickname' => $plan['name'], 'role' => $role ) );
		}
		unset( $pass );
		if ( is_wp_error( $id ) || ! $id ) {
			return self::error( 'create_failed', 'No pude crear a la persona. No cambié nada.', 500 );
		}
		$made  = get_user_by( 'id', (int) $id );
		$entry = self::add( array( 'kind' => 'create', 'target' => (int) $id, 'role' => $role, 'registered' => $made ? (string) $made->user_registered : '' ) );
		wp_send_new_user_notifications( (int) $id, 'user' );
		return array( 'ok' => true, 'change_id' => $entry['id'], 'nombre' => $plan['name'], 'rol' => self::role_word( $role ), 'nota' => 'Le llegó un correo para elegir su contraseña. Se puede deshacer con action undo mientras no tenga contenido.' );
	}

	private static function apply_role( array $plan ) {
		$user = $plan['user'];
		$user->set_role( (string) $plan['role'] );
		$entry = self::add( array( 'kind' => 'set_role', 'target' => (int) $user->ID, 'before' => $plan['before'], 'after' => array( (string) $plan['role'] ) ) );
		return array( 'ok' => true, 'change_id' => $entry['id'], 'nombre' => self::called( $user ), 'rol' => self::role_word( $plan['role'] ), 'nota' => 'Se puede deshacer con action undo y este change_id.' );
	}

	private static function apply_remove( array $plan ) {
		$user = $plan['user'];
		$id   = (int) $user->ID;
		// Siempre a alguien: sin destino, wp_delete_user() BORRA lo suyo (hasta lo que el recuento no ve).
		$to = $plan['to'] ? (int) $plan['to']->ID : (int) get_current_user_id();
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		// En una red, wp_delete_user() sólo lo quita de este sitio (con su contenido pasado a otra persona).
		if ( ! wp_delete_user( $id, $to ) ) {
			return self::error( 'remove_failed', 'No pude quitar a ' . self::called( $user ) . '.', 500 );
		}
		if ( $plan['network'] ) {
			if ( ! function_exists( 'wpmu_delete_user' ) ) {
				require_once ABSPATH . 'wp-admin/includes/ms.php';
			}
			if ( ! wpmu_delete_user( $id ) ) {
				return array( 'ok' => true, 'nombre' => self::called( $user ), 'nota' => 'La quité de este sitio, pero no pude borrar su cuenta de la red.' );
			}
		}
		return array( 'ok' => true, 'nombre' => self::called( $user ), 'contenido_pasado_a' => $plan['to'] ? self::called( $plan['to'] ) : '', 'nota' => 'No se puede deshacer.' );
	}

	private static function apply_reset( array $plan ) {
		$done = retrieve_password( (string) $plan['user']->user_login );
		if ( is_wp_error( $done ) || ! $done ) {
			return self::error( 'reset_failed', 'No pude mandar el correo (puede que tu sitio no esté mandando correos).', 500 );
		}
		return array( 'ok' => true, 'nombre' => self::called( $plan['user'] ), 'nota' => 'Le llegó el correo para elegir una contraseña nueva; la de ahora sigue sirviendo hasta que la cambie.' );
	}

	private static function apply_undo( array $plan ) {
		$entry = $plan['entry'];
		$user  = $plan['user'];
		if ( 'set_role' === $entry['kind'] ) {
			$roles = array_values( (array) $entry['before'] );
			$user->set_role( (string) ( $roles[0] ?? '' ) );
			foreach ( array_slice( $roles, 1 ) as $role ) {
				$user->add_role( (string) $role );
			}
			self::mark_undone( (string) $entry['id'] );
			return array( 'ok' => true, 'nombre' => self::called( $user ), 'rol' => self::roles_phrase( $roles ) );
		}
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		// En una red sólo la quita de este sitio (nunca borra la cuenta de la red al deshacer).
		if ( ! wp_delete_user( (int) $user->ID, (int) get_current_user_id() ) ) {
			return self::error( 'remove_failed', 'No pude quitar a ' . self::called( $user ) . '.', 500 );
		}
		self::mark_undone( (string) $entry['id'] );
		return array( 'ok' => true, 'nombre' => self::called( $user ), 'nota' => 'Ya no está en tu sitio.' );
	}

	/* ------------------------------------------------------------------ */
	/* La tarjeta del Asistente, en llano.                                  */
	/* ------------------------------------------------------------------ */

	public static function card_filter( $card, $name = '', $input = array() ) {
		if ( self::NAME !== $name ) {
			return $card;
		}
		$own = self::card( is_array( $input ) ? $input : array() );
		return is_array( $own ) ? $own : $card;
	}

	/** @return array|null `text`, `undo`, `final`, `ack` y `ack_label` (null: la tarjeta genérica). */
	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		switch ( $plan['action'] ) {
			case 'create':
				$who  = $plan['existing'] ? self::person( $plan['existing'] ) : self::clip( $plan['name'] ) . ' (' . self::cut( $plan['email'], 160 ) . ')';
				$text = $plan['existing']
					? 'Voy a darle acceso a tu sitio a ' . $who . ' como ' . self::role_word( $plan['role'] ) . '. Ya tiene cuenta en otro sitio de tu red: entra con la contraseña que ya usa.'
					: 'Voy a agregar a ' . $who . ' a tu sitio como ' . self::role_word( $plan['role'] ) . '. Le llegará un correo para que elija su propia contraseña: yo nunca la veo.';
				return array( 'text' => $text, 'undo' => true ) + self::power_warning( $plan['role'] );
			case 'set_role':
				$user = $plan['user'];
				return array( 'text' => 'Voy a cambiar el rol de ' . self::person( $user ) . ': ahora es ' . self::roles_phrase( $plan['before'] ) . ' y pasará a ser ' . self::role_word( $plan['role'] ) . '.', 'undo' => true ) + self::power_warning( $plan['role'] );
			case 'remove':
				$user = $plan['user'];
				$text = 'Voy a quitar a ' . self::person( $user ) . ' de tu sitio' . ( $plan['network'] ? ' y borrar su cuenta de toda la red' : '' ) . '.';
				if ( $plan['to'] ) {
					$text .= $plan['count'] > 0 ? ' ' . self::ucfirst( self::count_words( $plan['count'], true ) ) . ( 1 === (int) $plan['count'] ? ' pasa a ' : ' pasan a ' ) . self::person( $plan['to'] ) . '.' : ' Lo poco que tenía guardado pasa a ' . self::person( $plan['to'] ) . '.';
				} else {
					$text .= ' No tiene entradas, páginas ni productos a su nombre.';
				}
				return array( 'text' => $text, 'final' => 'Esto no se puede deshacer: ya no podrá entrar' . ( $plan['network'] ? ' a ningún sitio de la red' : ' a tu sitio' ) . '.', 'ack' => true, 'ack_label' => 'Sí, entiendo que no se puede deshacer.' );
			case 'reset_password':
				return array( 'text' => 'Voy a mandarle a ' . self::person( $plan['user'] ) . ' un correo para que elija una contraseña nueva. Su contraseña de ahora sigue sirviendo hasta que la cambie.', 'final' => 'El correo sale enseguida: eso no se puede deshacer.' );
			default:
				$entry = $plan['entry'];
				if ( 'set_role' === $entry['kind'] ) {
					$card = array( 'text' => 'Voy a regresar a ' . self::person( $plan['user'] ) . ' a su rol de antes: ' . self::roles_phrase( (array) $entry['before'] ) . '.' );
					foreach ( (array) $entry['before'] as $role ) {
						$card += self::power_warning( (string) $role );
					}
					return $card;
				}
				return array( 'text' => 'Voy a quitar de tu sitio a ' . self::person( $plan['user'] ) . ', a quien agregué antes. Todavía no tiene entradas, páginas ni productos.', 'final' => 'Quitarla no se puede deshacer: ya no podrá entrar a tu sitio.', 'ack' => true, 'ack_label' => 'Sí, entiendo que no se puede deshacer.' );
		}
	}

	/**
	 * El aviso fuerte con casilla de un rol con poder (por sus capacidades, no por su nombre): administrador, o uno que
	 * maneja personas, complementos, temas o la tienda. Vacío para los demás.
	 */
	private static function power_warning( $role ) {
		$caps = self::role_caps( (string) $role );
		if ( 'administrator' === $role || ! empty( $caps['manage_options'] ) || ! empty( $caps['manage_network'] ) ) {
			return array( 'final' => 'Un administrador puede hacer TODO en tu sitio: cambiar o borrar cualquier cosa, entrar a tus ventas y datos, y quitar a otras personas, incluso a ti. Dalo sólo a alguien de toda tu confianza.', 'ack' => true, 'ack_label' => 'Sí, confío en esta persona y quiero que administre todo el sitio.' );
		}
		foreach ( array( 'promote_users', 'edit_users', 'create_users', 'delete_users', 'remove_users', 'list_users', 'activate_plugins', 'install_plugins', 'update_plugins', 'edit_plugins', 'switch_themes', 'edit_theme_options', 'manage_woocommerce', 'unfiltered_html' ) as $cap ) {
			if ( ! empty( $caps[ $cap ] ) ) {
				return array( 'final' => 'Ese rol puede ver o cambiar datos de otras personas o partes importantes de tu sitio. Dalo sólo a alguien de toda tu confianza.', 'ack' => true, 'ack_label' => 'Sí, confío en esta persona.' );
			}
		}
		return array();
	}

	private static function role_caps( $role ) {
		$roles = function_exists( 'wp_roles' ) ? wp_roles() : null;
		$caps  = is_object( $roles ) && isset( $roles->roles[ $role ]['capabilities'] ) ? $roles->roles[ $role ]['capabilities'] : array();
		return is_array( $caps ) ? $caps : array();
	}

	/* ------------------------------------------------------------------ */
	/* Buscar personas y roles.                                             */
	/* ------------------------------------------------------------------ */

	/** Lo que se dice cuando llega un correo tapado donde hace falta el completo. */
	const MASKED_NOTE = 'Ese correo está tapado (así te lo doy yo): hace falta el completo, y lo tiene que escribir la persona. Para nombrar a alguien que ya está, usa su usuario.';

	/** @var bool Se está armando la tarjeta que ve la persona en el chat: lleva los datos completos (for_person()). */
	private static $full = false;
	/** @var bool Desde for_person() se nombró a alguien o se dijo un correo completo. */
	private static $said = false;
	/** @var bool Se está armando algo que se le contesta a un modelo: nada completo, venga de donde venga (for_model()). */
	private static $model = false;

	/** Arma algo que se le contesta a un modelo (la primera respuesta del MCP): siempre con los correos tapados. */
	public static function for_model( callable $fn ) {
		$was         = array( self::$full, self::$model );
		self::$full  = false;
		self::$model = true;
		try {
			return $fn();
		} finally {
			list( self::$full, self::$model ) = $was;
		}
	}

	public static function is_for_model() {
		return self::$model;
	}

	/**
	 * Arma algo para la persona que chatea (la tarjeta, que sólo va a su navegador): ahí person(), shown_email() y
	 * shown_text() dicen los datos completos, para que no confirme a ciegas entre dos personas parecidas. Fuera de una
	 * petición del Asistente (el MCP externo: lo lee otro modelo) se arma igual que siempre, con los correos tapados.
	 *
	 * @return array{0:mixed,1:bool} Lo que devolvió `$fn` y si lleva algún dato que el modelo no debe ver.
	 */
	public static function for_person( callable $fn ) {
		if ( self::$full || self::$model || ! self::in_chat() ) {
			return array( $fn(), false );
		}
		self::$full = true;
		self::$said = false;
		try {
			$out = $fn();
			return array( $out, self::$said );
		} finally {
			self::$full = false;
			self::$said = false;
		}
	}

	/** ¿Esta petición es del Asistente del escritorio? (Digitalisimo_AI_Assistant_Context: su nonce y su usuario). */
	private static function in_chat() {
		if ( ! class_exists( 'Digitalisimo_AI_Assistant_Context', false ) || ! class_exists( 'Digitalisimo_AI_Assistant', false ) ) {
			return false;
		}
		return true === Digitalisimo_AI_Assistant_Context::with(
			self::NAME,
			'read',
			function () {
				return null !== Digitalisimo_AI_Assistant_Context::current();
			}
		);
	}

	/** ¿Se está armando la tarjeta que ve la persona? (for_person()). */
	public static function is_full() {
		return self::$full;
	}

	/** Un dato que sólo debe ver la persona: tal cual en su tarjeta; en todo lo demás, `$safe`. */
	public static function shown( $text, $safe ) {
		if ( ! self::$full || $safe === $text ) {
			return $safe;
		}
		self::$said = true;
		return $text;
	}

	/** Un correo guardado: completo en la tarjeta de la persona; en todo lo demás, tapado. */
	public static function shown_email( $email, $who = null ) {
		return self::shown( trim( is_scalar( $email ) ? (string) $email : '' ), self::masked_email( $email, $who ) );
	}

	/** Un texto guardado que puede llevar un correo: completo en la tarjeta de la persona; en todo lo demás, tapado. */
	public static function shown_text( $text, $who = null ) {
		return self::shown( is_scalar( $text ) ? (string) $text : '', self::hide_emails( $text, $who ) );
	}

	/**
	 * ¿Un texto nuevo trae, tapado, un correo que ese mismo dato tiene hoy? El modelo lo leyó tapado y lo devuelve así:
	 * guardarlo lo echaría a perder.
	 */
	public static function kept_mask( $new, $old, $who = null ) {
		foreach ( array( self::hide_emails( $old ), self::hide_emails( $old, $who ) ) as $seen ) {
			preg_match_all( '/[^\s<>"\'(),;:«»@]\*{3}@[^\s<>"\'(),;:«»@]*[^\s<>"\'(),;:«»@.]/u', $seen, $m );
			foreach ( $m[0] as $mask ) {
				if ( false !== strpos( (string) $new, $mask ) && false === strpos( (string) $old, $mask ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Alguien, para la tarjeta de un cambio: «Ana (su usuario es ana y su correo, ana@dominio.com)». El nombre se lo
	 * pone cada quien y puede repetirse o ser un correo: el usuario y el correo dicen quién es. Completo para la persona;
	 * fuera de su tarjeta, con el correo tapado y handle(). El correo, sólo si quien chatea puede ver los de otros.
	 *
	 * @param object $user  La cuenta (WP_User o una fila de get_users()).
	 * @param string $open  Lo que abre el nombre («).
	 * @param string $close Lo que lo cierra (»).
	 */
	public static function person( $user, $open = '', $close = '' ) {
		$name  = trim( (string) preg_replace( '/\s+/u', ' ', str_replace( array( '«', '»', '“', '”', '"' ), "'", (string) ( $user->display_name ?? '' ) ) ) );
		$login = (string) ( $user->user_login ?? '' );
		$email = (string) ( $user->user_email ?? '' );
		$mail  = '' !== $email && ( current_user_can( 'list_users' ) || (int) ( $user->ID ?? 0 ) === (int) get_current_user_id() );
		if ( self::$full ) {
			self::$said = true;
			// Sin permiso para ver correos, un nombre o un usuario que es un correo tampoco se enseña.
			$name  = $mail ? $name : self::hide_emails( $name, $user );
			$login = $mail ? $login : self::handle( $user );
		} else {
			$name  = self::hide_emails( $name, $user );
			$login = self::handle( $user );
			$email = self::masked_email( $email, $user );
		}
		return $open . self::clip( '' !== $name ? $name : $login ) . $close . ' (su usuario es ' . self::cut( $login, 100 ) . ( $mail ? ' y su correo, ' . self::cut( $email, 160 ) : '' ) . ')';
	}

	/** Cómo se llama alguien, para un resultado o un error (vuelven al modelo). */
	private static function called( $user ) {
		return self::clip( self::hide_emails( $user->display_name ?? '', $user ) );
	}

	private static function cut( $text, $max ) {
		return Digitalisimo_AI_Assistant_Tools::clip( Digitalisimo_AI_Assistant_Tools::visible_text( (string) $text ), $max );
	}

	/**
	 * «juana@dominio.com» → «j***@dominio.com»: lo único del correo de una persona que le llega al modelo. Con `$who`, si
	 * su usuario (o su nombre) ya dice lo que va antes de la arroba, también se tapa el dominio: «j***@***».
	 *
	 * @param object|null $who De quién es ese correo.
	 */
	public static function masked_email( $email, $who = null ) {
		$email = trim( is_scalar( $email ) ? (string) $email : '' );
		if ( '' === $email ) {
			return '';
		}
		$at = strrpos( $email, '@' );
		if ( false === $at || 0 === $at ) {
			return '***';
		}
		$first = function_exists( 'mb_substr' ) ? mb_substr( $email, 0, 1, 'UTF-8' ) : substr( $email, 0, 1 );
		return $first . '***' . ( self::tells( $who, substr( $email, 0, $at ) ) ? '@***' : substr( $email, $at ) );
	}

	/** ¿El usuario o el nombre de esa persona, que sí se ven, son lo que va antes de la arroba de su correo? */
	private static function tells( $who, $local ) {
		if ( ! is_object( $who ) ) {
			return false;
		}
		$bare = function ( $text ) {
			return (string) preg_replace( '/[\s._+-]+/', '', self::norm( $text ) );
		};
		foreach ( array( $who->user_login ?? '', $who->user_nicename ?? '' ) as $name ) {
			if ( false === strpos( (string) $name, '@' ) && '' !== $bare( $name ) && $bare( $name ) === $bare( $local ) ) {
				return true;
			}
		}
		foreach ( array( $who->display_name ?? '', $who->nickname ?? '' ) as $name ) {
			if ( is_scalar( $name ) && '' !== self::norm( $name ) && self::norm( $name ) === self::norm( $local ) ) {
				return true;
			}
		}
		return false;
	}

	/** Un texto con los correos que lleve, tapados (hay cuentas cuyo nombre visible o usuario es su correo). */
	public static function hide_emails( $text, $who = null ) {
		return (string) preg_replace_callback(
			'/[^\s<>"\'(),;:«»@]+@[^\s<>"\'(),;:«»@]+\.[^\s<>"\'(),;:«»@]*[^\s<>"\'(),;:«»@.]/u',
			function ( $m ) use ( $who ) {
				return self::masked_email( $m[0], $who );
			},
			is_scalar( $text ) ? (string) $text : ''
		);
	}

	/** El usuario de alguien para nombrarlo ante el modelo: si es un correo, su número de cuenta (by_number() lo encuentra). */
	public static function handle( $user ) {
		$login = (string) ( $user->user_login ?? '' );
		if ( false === strpos( $login, '@' ) ) {
			return $login;
		}
		return (int) ( $user->ID ?? 0 ) > 0 ? 'cuenta ' . (int) $user->ID : self::masked_email( $login );
	}

	/** El número de «cuenta 12», como la nombra handle(); 0 si no es eso. */
	public static function by_number( $text ) {
		return is_scalar( $text ) && preg_match( '/^\s*@?cuenta\s+(\d{1,18})\s*$/iu', (string) $text, $m ) ? (int) $m[1] : 0;
	}

	/** El número de «@cuenta 12», con @: es sólo la persona que tiene ese número, nunca una que se llame así. 0 si no es eso. */
	public static function only_number( $text ) {
		return is_scalar( $text ) && 0 === strpos( ltrim( (string) $text ), '@' ) ? self::by_number( $text ) : 0;
	}

	/** Lo que se contesta si nadie de aquí tiene ese número. */
	public static function no_number( $number, $where = 'tu sitio' ) {
		return 'No hay ninguna cuenta con el número ' . $number . ' en ' . $where . '. Con @ se busca sólo por número; por su nombre, dilo sin @.';
	}

	/** Si «cuenta 12» es de dos (la persona 12 y otra que se llama así), cómo decir la primera sin duda; '' si no viene al caso. */
	public static function number_hint( $text ) {
		$number = self::by_number( $text );
		return $number && '@' !== ltrim( (string) $text )[0] ? ' «@cuenta ' . $number . '» es siempre la persona que tiene ese número.' : '';
	}

	/**
	 * ¿Lo que llegó es una dirección (o una lista de direcciones, con o sin nombre: «Ana <a***@dominio.com>») con algún
	 * correo tapado? is_email() los da por buenos. Un texto que sólo menciona uno, o un CSS, no: eso no es un correo
	 * que haga falta. Sirve también con dominios de otros alfabetos («niño.example»). Tapado es sólo como lo tapa este
	 * plugin (masked_email(): una letra, o ninguna, y tres asteriscos): un asterisco en otro lado es del dato, como el
	 * cupón de `*@empresa.com`, una contraseña o un título.
	 */
	public static function is_masked( $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 5000 || false === strpos( $value, '@' ) || ! preg_match( '/[*•]/u', $value ) ) {
			return false;
		}
		$found = false;
		foreach ( preg_split( '/[,;\r\n]+/', $value ) as $piece ) {
			$piece = trim( $piece );
			if ( '' === $piece ) {
				continue;
			}
			$list = preg_match( '/^[^<>@]*<([^<>]+)>$/u', $piece, $m ) ? array( trim( $m[1] ) ) : preg_split( '/\s+/', $piece );
			foreach ( $list as $mail ) {
				if ( ! preg_match( '/^(?:mailto:)?([^\s@<>\/{}]+)@([^\s@<>\/{}]+)$/iu', $mail, $m ) ) {
					return false;
				}
				$found = $found || preg_match( '/^[^*•]?(?:\*{3}|•{3})$/u', $m[1] );
			}
		}
		return (bool) $found;
	}

	/** ¿Algún dato de la entrada de una herramienta es un correo tapado? (Digitalisimo_AI_Confirm::wrap() lo rechaza). */
	public static function has_masked( $value, $depth = 0 ) {
		if ( is_array( $value ) ) {
			foreach ( $depth < 12 ? $value : array() as $key => $item ) {
				// Una contraseña lleva los signos que quiera.
				if ( ! preg_match( '/^(password|pass|pwd|contrasena|contraseña)$/iu', (string) $key ) && self::has_masked( $item, $depth + 1 ) ) {
					return true;
				}
			}
			return false;
		}
		return self::is_masked( $value );
	}

	private static function site_users() {
		return array_values( (array) get_users( array( 'number' => 200, 'orderby' => 'display_name' ) ) );
	}

	/** Las personas del sitio que coinciden (exactas primero; si no hay, parecidas). El correo, sólo con list_users. */
	private static function matches( $text ) {
		$only = self::only_number( $text );
		if ( $only ) {
			$user = self::is_member( $only ) ? get_user_by( 'id', $only ) : null;
			return $user ? array( $user ) : array();
		}
		$emails = current_user_can( 'list_users' );
		$key    = self::norm( $text );
		$tight  = str_replace( ' ', '', $key );
		$exact  = array();
		$like   = array();
		// Primero la búsqueda de WordPress (sin tope de usuarios del sitio); si no da nada, los primeros del sitio para
		// lo parecido sin espacios («juanperez» por «Juan Pérez»).
		$query = get_users( array( 'number' => 100, 'search' => '*' . $text . '*', 'search_columns' => $emails ? array( 'user_login', 'user_email', 'user_nicename', 'display_name' ) : array( 'user_login', 'user_nicename', 'display_name' ) ) );
		$pool  = $query ? $query : self::site_users();
		foreach ( (array) $pool as $user ) {
			if ( ! is_object( $user ) ) {
				continue;
			}
			$fields = array_map( array( __CLASS__, 'norm' ), array( $user->display_name ?? '', $user->user_login ?? '', $user->user_nicename ?? '', $emails ? ( $user->user_email ?? '' ) : '' ) );
			foreach ( $fields as $field ) {
				if ( '' !== $field && ( $field === $key || str_replace( ' ', '', $field ) === $tight ) ) {
					$exact[ (int) $user->ID ] = $user;
				}
			}
			foreach ( array_slice( $fields, 0, 3 ) as $field ) {
				if ( '' !== $field && strlen( $key ) >= 3 && false !== strpos( str_replace( ' ', '', $field ), $tight ) ) {
					$like[ (int) $user->ID ] = $user;
				}
			}
		}
		$number = self::by_number( $text );
		$named  = $number && self::is_member( $number ) ? get_user_by( 'id', $number ) : null;
		if ( $named ) {
			$exact[ $number ] = $named;
		}
		return array_values( $exact ? $exact : $like );
	}

	private static function find( $text ) {
		$text = self::clean( $text );
		if ( '' === $text ) {
			return self::error( 'missing_user', 'Falta el nombre de la persona.' );
		}
		$users = self::matches( $text );
		if ( 1 === count( $users ) ) {
			return $users[0];
		}
		if ( ! $users && self::only_number( $text ) ) {
			return self::error( 'not_found', self::no_number( self::only_number( $text ) ) );
		}
		if ( ! $users ) {
			return self::error( 'not_found', 'No encontré a nadie que se llame «' . self::clip( $text ) . '» en tu sitio.' );
		}
		$names = array();
		foreach ( array_slice( $users, 0, 6 ) as $user ) {
			$names[] = self::called( $user ) . ' (su usuario es ' . self::cut( self::handle( $user ), 100 ) . ', ' . self::roles_phrase( (array) $user->roles ) . ')';
		}
		return self::error( 'ambiguous', 'Hay ' . count( $users ) . ' personas que coinciden con «' . self::clip( $text ) . '»: ' . self::join( $names ) . '. Hace falta saber cuál es.' . self::number_hint( $text ) );
	}

	/** Los roles que esta persona puede dar. */
	private static function editable_roles() {
		if ( ! function_exists( 'get_editable_roles' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/user.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		$roles = function_exists( 'get_editable_roles' ) ? get_editable_roles() : array();
		return is_array( $roles ) ? $roles : array();
	}

	/** El rol que nombró la persona (en español, en inglés o con su nombre visible), si puede darlo. */
	private static function role( $wanted, $default ) {
		$roles = self::editable_roles();
		$key   = self::norm( $wanted );
		if ( '' === $key && $default ) {
			$key = (string) get_option( 'default_role', 'subscriber' );
		}
		if ( '' === $key ) {
			return self::error( 'role', 'Falta el rol: ' . self::join( array_map( array( __CLASS__, 'role_word' ), array_keys( $roles ) ) ) . '.' );
		}
		$found = '';
		$alias = self::ROLE_ALIASES[ $key ] ?? '';
		foreach ( $roles as $slug => $info ) {
			$label = is_array( $info ) ? (string) ( $info['name'] ?? '' ) : '';
			$words = array( (string) $slug, $label, function_exists( 'translate_user_role' ) ? translate_user_role( $label ) : $label, self::ROLE_WORDS[ $slug ] ?? '' );
			if ( $alias === $slug || in_array( $key, array_map( array( __CLASS__, 'norm' ), $words ), true ) ) {
				$found = (string) $slug;
				break;
			}
		}
		if ( '' === $found ) {
			$all = self::all_role_slugs();
			$hit = in_array( $alias, $all, true ) ? $alias : ( in_array( $key, $all, true ) ? $key : ( in_array( array_search( $key, self::ROLE_WORDS, true ), $all, true ) ? (string) array_search( $key, self::ROLE_WORDS, true ) : '' ) );
			if ( '' !== $hit ) {
				return self::error( 'role_forbidden', 'Tu usuario no puede dar el rol de ' . self::role_word( $hit ) . '.', 403 );
			}
			return self::error( 'role', 'Ese rol no existe en tu sitio. Los que puedes dar: ' . self::join( array_map( array( __CLASS__, 'role_word' ), array_keys( $roles ) ) ) . '.' );
		}
		return $found;
	}

	private static function all_role_slugs() {
		$roles = function_exists( 'wp_roles' ) ? wp_roles() : null;
		return is_object( $roles ) && isset( $roles->roles ) && is_array( $roles->roles ) ? array_map( 'strval', array_keys( $roles->roles ) ) : array_keys( self::ROLE_WORDS );
	}

	/** ¿Es la única persona con el rol de administrador en este sitio? */
	private static function last_admin( $id ) {
		$admins = array_map( 'intval', (array) get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 5 ) ) );
		return ! array_diff( $admins, array( (int) $id ) );
	}

	private static function is_member( $id ) {
		return is_multisite() ? (bool) is_user_member_of_blog( (int) $id, get_current_blog_id() ) : (bool) get_user_by( 'id', (int) $id );
	}

	/**
	 * Lo que es suyo en el sitio. `$all`: todo (también revisiones y borradores automáticos, que WordPress borraría sin
	 * reasignar); si no, lo que la persona reconoce como contenido (entradas, páginas, productos, archivos…).
	 */
	private static function content_count( $id, $all = false ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
			return 0;
		}
		$sql = $all
			? "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_author = %d"
			: "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_author = %d AND post_type NOT IN ('revision','nav_menu_item','customize_changeset','oembed_cache','user_request','wp_global_styles','digitalisimo_ai_chat') AND post_status NOT IN ('auto-draft','inherit')";
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, (int) $id ) );
	}

	/** Un usuario para entrar libre, sacado del correo. */
	private static function free_login( $email ) {
		$base = sanitize_user( (string) strstr( (string) $email, '@', true ), true );
		$base = '' !== $base ? substr( $base, 0, 50 ) : 'usuario';
		$try  = $base;
		for ( $n = 2; username_exists( $try ) && $n < 100; $n++ ) {
			$try = $base . $n;
		}
		return $try;
	}

	/* ------------------------------------------------------------------ */
	/* Registro de cambios.                                                 */
	/* ------------------------------------------------------------------ */

	public static function entries() {
		$rows   = get_option( self::CHANGES, array() );
		$cutoff = time() - self::DAYS * DAY_IN_SECONDS;
		return array_values(
			array_filter(
				is_array( $rows ) ? $rows : array(),
				function ( $row ) use ( $cutoff ) {
					return is_array( $row ) && isset( $row['id'], $row['target'], $row['kind'] ) && (int) ( $row['time'] ?? 0 ) >= $cutoff;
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

	public static function last_change( $user ) {
		foreach ( array_reverse( self::entries() ) as $row ) {
			if ( (int) ( $row['user'] ?? 0 ) === (int) $user && empty( $row['undone'] ) ) {
				return $row;
			}
		}
		return null;
	}

	private static function add( array $entry ) {
		$entry  = array_merge( array( 'id' => function_exists( 'random_bytes' ) ? bin2hex( random_bytes( 8 ) ) : substr( md5( uniqid( '', true ) ), 0, 16 ), 'time' => time(), 'user' => (int) get_current_user_id(), 'undone' => 0 ), $entry );
		$rows   = self::entries();
		$rows[] = $entry;
		update_option( self::CHANGES, array_slice( $rows, - self::MAX ), false );
		return $entry;
	}

	private static function mark_undone( $id ) {
		$rows = self::entries();
		foreach ( $rows as $i => $row ) {
			if ( (string) $row['id'] === (string) $id ) {
				$rows[ $i ]['undone'] = time();
			}
		}
		update_option( self::CHANGES, $rows, false );
	}

	/* ------------------------------------------------------------------ */
	/* Palabras.                                                            */
	/* ------------------------------------------------------------------ */

	private static function error( $code, $message, $status = 400 ) {
		return new WP_Error( self::ERR . $code, $message, array( 'status' => (int) $status ) );
	}

	public static function role_word( $slug ) {
		$slug = (string) $slug;
		if ( isset( self::ROLE_WORDS[ $slug ] ) ) {
			return self::ROLE_WORDS[ $slug ];
		}
		$roles = function_exists( 'wp_roles' ) ? wp_roles() : null;
		$name  = is_object( $roles ) && isset( $roles->roles[ $slug ]['name'] ) ? (string) $roles->roles[ $slug ]['name'] : $slug;
		$name  = function_exists( 'translate_user_role' ) ? translate_user_role( $name ) : $name;
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
	}

	private static function roles_phrase( array $roles ) {
		return $roles ? self::join( array_map( array( __CLASS__, 'role_word' ), array_values( $roles ) ) ) : 'sin rol';
	}

	/** «12 publicaciones» o «sus 12 publicaciones». */
	private static function count_words( $n, $own = false ) {
		$n = (int) $n;
		return ( $own ? ( 1 === $n ? 'su ' : 'sus ' ) : '' ) . ( 1 === $n ? '1 publicación' : $n . ' publicaciones' );
	}

	private static function differs( array $a, array $b ) {
		$a = array_map( 'strval', $a );
		$b = array_map( 'strval', $b );
		sort( $a );
		sort( $b );
		return $a !== $b;
	}

	private static function clean( $text ) {
		$text = is_scalar( $text ) ? sanitize_text_field( (string) $text ) : '';
		$text = trim( $text, " \t«»\"“”'‘’" );
		return Digitalisimo_AI_Assistant_Tools::clip( $text, 200 );
	}

	public static function norm( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		$text = function_exists( 'remove_accents' ) ? remove_accents( $text ) : $text;
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$text = str_replace( array( '«', '»', '“', '”', '"', "'", '‘', '’' ), '', $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	private static function clip( $text ) {
		return Digitalisimo_AI_Assistant_Tools::clip( Digitalisimo_AI_Assistant_Tools::visible_text( (string) $text ), 80 );
	}

	private static function join( array $parts ) {
		$parts = array_values( array_filter( array_map( 'strval', $parts ), 'strlen' ) );
		if ( count( $parts ) < 2 ) {
			return (string) ( $parts[0] ?? '' );
		}
		$last = array_pop( $parts );
		return implode( ', ', $parts ) . ' y ' . $last;
	}

	private static function ucfirst( $text ) {
		$text = (string) $text;
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $text, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $text, 1, null, 'UTF-8' ) : ucfirst( $text );
	}
}
