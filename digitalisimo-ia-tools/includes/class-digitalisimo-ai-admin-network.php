<?php
defined( 'ABSPATH' ) || exit;

/**
 * La red de sitios desde el Asistente (`digitalisimo-ia/admin-network`; mandato del dueño del 2026-12-27, D-0072): lo que
 * hace quien administra una red en «Mis sitios → Administrador de la red». Sólo existe en una red de sitios
 * (available()) y sólo para quien administra la red (`manage_network`), con el permiso exacto de cada acción.
 *
 * Lecturas: `sites`, `users`, `plugins`, `themes`, `settings` y `options` (la ayuda: qué claves lleva cada acción).
 * Cambios:
 * - `site_create`: como Sitios → Añadir (mismas reglas de dirección, wpmu_create_blog()). Si la persona que lo va a
 *   administrar no tiene cuenta, se crea con una contraseña al azar que nadie ve y WordPress le manda el correo para
 *   elegir la suya; el correo de bienvenida va sin contraseña. Ninguna contraseña pasa por el chat, el modelo, el
 *   resultado ni el registro. Casilla (da permisos de administrador de ese sitio); no se deshace solo.
 * - `site_status`: archivar, desactivar, spam, visible para buscadores y contenido para adultos (update_blog_status());
 *   nunca esconde el sitio principal ni el sitio desde el que se chatea; se deshace exacto.
 * - `site_delete`: borra un sitio con todo (wpmu_delete_blog( $id, true )). Casilla siempre, sin deshacer; nunca el
 *   principal ni el sitio desde el que se chatea.
 * - `user_super`: da o quita la administración de la red (casilla; nunca a quien chatea, al último ni a quien tiene el
 *   correo de administración de la red; si la lista la fija el archivo de configuración, se dice).
 * - `user_delete`: borra una cuenta de toda la red (casilla, sin deshacer; nunca quien chatea ni quien administra la
 *   red); su contenido se borra o pasa a otra persona que sea miembro de cada sitio.
 * - `user_spam`: marca o desmarca una cuenta como spam (no puede entrar); se deshace.
 * - `plugin_network`: activa o desactiva complementos para toda la red (nunca desactiva los que sostienen al Asistente).
 * - `theme_network`: habilita o deshabilita temas para la red, diciendo cuántos sitios los usan.
 * - `settings_update`: los ajustes de la pantalla Ajustes de la red, de una tabla cerrada (fields()); el correo de
 *   administración de la red va con el flujo de confirmación del núcleo; abrir el registro pide casilla.
 *
 * Los ajustes de la red se leen con get_network_option() (lo que hay debajo de get_site_option()) para tener el valor
 * exacto guardado y si existía. Los temas habilitados se leen de su opción y no de WP_Theme::get_allowed_on_network(),
 * que guarda el valor del principio de la petición.
 *
 * Fuera a propósito: cambiar la dirección de un sitio ya creado (lo deja sin acceso si el dominio no apunta al
 * servidor: se hace en Sitios → Editar, donde se ve el resultado), los temas habilitados sitio por sitio, añadir una
 * cuenta suelta a la red sin sitio (la crea la herramienta de usuarios dentro de un sitio), y «Actualizar la red»
 * (lo pide WordPress en su escritorio después de actualizar el núcleo).
 */
final class Digitalisimo_AI_Admin_Network extends Digitalisimo_AI_Admin_Tool {
	const NAME        = 'digitalisimo-ia/admin-network';
	const CHANGES     = 'digitalisimo_ai_admin_network_changes';
	const ERR         = 'digitalisimo_ia_admin_network_';
	const ACTIONS     = array( 'site_create', 'site_status', 'site_delete', 'user_super', 'user_delete', 'user_spam', 'plugin_network', 'theme_network', 'settings_update', 'undo' );
	const READS       = array( 'sites', 'users', 'plugins', 'themes', 'settings', 'options' );
	const DESTRUCTIVE = array( 'site_create', 'site_delete', 'user_super', 'user_delete' );
	const WHAT        = 'la red de sitios';
	const INPUT       = array( 'action', 'change_id', 'site', 'user', 'set', 'address', 'title', 'admin', 'language', 'grant', 'spam', 'content', 'to', 'names', 'activate', 'enable', 'search', 'page' );
	/** Las claves de cada acción (además de `action`): una de otra acción es un error, no se ignora. */
	const KEYS = array(
		'sites'           => array( 'search', 'page' ),
		'users'           => array( 'search', 'page' ),
		'plugins'         => array(),
		'themes'          => array(),
		'settings'        => array(),
		'options'         => array(),
		'site_create'     => array( 'address', 'title', 'admin', 'language' ),
		'site_status'     => array( 'site', 'set' ),
		'site_delete'     => array( 'site' ),
		'user_super'      => array( 'user', 'grant' ),
		'user_delete'     => array( 'user', 'content', 'to' ),
		'user_spam'       => array( 'user', 'spam' ),
		'plugin_network'  => array( 'names', 'activate' ),
		'theme_network'   => array( 'names', 'enable' ),
		'settings_update' => array( 'set' ),
		'undo'            => array( 'change_id' ),
	);
	/** El permiso exacto de WordPress de cada acción (además de administrar la red). */
	const CAPS = array(
		'sites'           => array( 'manage_sites' ),
		'users'           => array( 'manage_network_users' ),
		'plugins'         => array( 'manage_network_plugins' ),
		'themes'          => array( 'manage_network_themes' ),
		'settings'        => array( 'manage_network_options' ),
		'site_create'     => array( 'manage_sites', 'create_sites' ),
		'site_status'     => array( 'manage_sites' ),
		'site_delete'     => array( 'manage_sites', 'delete_sites' ),
		'user_super'      => array( 'manage_network_users', 'manage_network_options' ),
		'user_delete'     => array( 'manage_network_users', 'delete_users' ),
		'user_spam'       => array( 'manage_network_users' ),
		'plugin_network'  => array( 'manage_network_plugins' ),
		'theme_network'   => array( 'manage_network_themes' ),
		'settings_update' => array( 'manage_network_options' ),
	);
	/** Qué permiso pide deshacer cada clase de cambio. */
	const UNDO_OF = array( 'site_status' => 'site_status', 'super' => 'user_super', 'spam' => 'user_spam', 'plugins' => 'plugin_network', 'themes' => 'theme_network', 'settings' => 'settings_update' );
	/** Los estados de un sitio que se pueden cambiar: como se piden => columna del sitio. */
	const STATUS    = array( 'archived' => 'archived', 'deactivated' => 'deleted', 'spam' => 'spam', 'public' => 'public', 'mature' => 'mature' );
	const PER_PAGE  = 20;
	const MAX_SITES = 500;
	const BATCH     = 10;
	const MAX_TEXT  = 20000;
	const MISSING   = "\0digitalisimo-missing\0";

	/** @var array<string,int>|null Cuántos sitios usan cada tema, ya contado en esta petición (null: demasiados sitios). */
	private static $usage = false;

	public static function available() {
		return function_exists( 'is_multisite' ) && is_multisite();
	}

	/** Cada petición empieza sin lo contado en la anterior (las pruebas corren varias en un proceso). */
	public static function reset() {
		self::$usage = false;
	}

	public static function definition() {
		return self::ability(
			'Red de sitios',
			'La red de sitios (sólo quien la administra). Leen: sites y users (search, page), plugins, themes, settings y options (qué claves lleva cada acción y los ajustes válidos). Cambian: site_create (address, title, admin, language), site_status (site, set: archived, deactivated, spam, public, mature), site_delete (site), user_super (user, grant), user_delete (user, content delete o reassign con to), user_spam (user, spam), plugin_network (names, activate), theme_network (names, enable), settings_update (set) y undo (change_id).',
			array(
				'site'      => array( 'type' => 'string' ),
				'user'      => array( 'type' => 'string' ),
				'set'       => array( 'type' => 'object' ),
				'address'   => array( 'type' => 'string' ),
				'title'     => array( 'type' => 'string' ),
				'admin'     => array( 'type' => 'string' ),
				'language'  => array( 'type' => 'string' ),
				'grant'     => array( 'type' => 'boolean' ),
				'spam'      => array( 'type' => 'boolean' ),
				'content'   => array( 'type' => 'string', 'enum' => array( 'delete', 'reassign' ) ),
				'to'        => array( 'type' => 'string' ),
				'names'     => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				'activate'  => array( 'type' => 'boolean' ),
				'enable'    => array( 'type' => 'boolean' ),
				'search'    => array( 'type' => 'string' ),
				'page'      => array( 'type' => 'integer' ),
				'change_id' => array( 'type' => 'string' ),
			),
			true
		);
	}

	protected static function can( $action, array $input ) {
		if ( ! self::available() ) {
			return self::error( 'single', 'Este sitio no es una red de sitios: aquí no hay nada de la red que ver ni cambiar.', 404 );
		}
		if ( ! current_user_can( 'manage_network' ) ) {
			return self::forbidden( 'La red de sitios sólo la maneja quien administra la red, y tu usuario no la administra.' );
		}
		return self::allowed( (string) $action ) ? true : self::forbidden( 'Tu usuario administra la red, pero no tiene el permiso que pide esto.' );
	}

	private static function allowed( $action ) {
		foreach ( self::CAPS[ $action ] ?? array() as $cap ) {
			if ( ! current_user_can( $cap ) ) {
				return false;
			}
		}
		return true;
	}

	/** Las claves que la herramienta no conoce y las que son de otra acción. */
	protected static function unknown( array $input ) {
		$bad = parent::unknown( $input );
		if ( $bad ) {
			return $bad;
		}
		$action = is_scalar( $input['action'] ?? '' ) ? (string) ( $input['action'] ?? '' ) : '';
		if ( ! isset( self::KEYS[ $action ] ) ) {
			return null;
		}
		foreach ( array_keys( $input ) as $key ) {
			if ( 'action' !== $key && ! in_array( (string) $key, self::KEYS[ $action ], true ) ) {
				return self::error( 'unknown_key', '«' . $key . '» no va con ' . $action . ( self::KEYS[ $action ] ? ', que sólo lleva: ' . self::join( self::KEYS[ $action ] ) . '.' : ', que no lleva nada más.' ) );
			}
		}
		return null;
	}

	protected static function delicate( array $input ) {
		$action = is_scalar( $input['action'] ?? '' ) ? (string) ( $input['action'] ?? '' ) : '';
		$set    = is_array( $input['set'] ?? null ) ? $input['set'] : array();
		switch ( $action ) {
			case 'plugin_network':
				return true;
			case 'user_spam':
				return false !== self::yes_no( $input['spam'] ?? null );
			case 'site_status':
				foreach ( array( 'archived', 'deactivated', 'spam' ) as $key ) {
					if ( array_key_exists( $key, $set ) && false !== self::yes_no( $set[ $key ] ) ) {
						return true;
					}
				}
				return false;
			case 'settings_update':
				return array_key_exists( 'registration', $set ) || array_key_exists( 'admin_email', $set );
			case 'undo':
				// Según lo que haría de verdad al deshacer, no según qué clase de cambio fue.
				$plan = self::undo_plan( $input );
				return ! is_array( $plan ) || self::heavy( $plan );
		}
		return false;
	}

	/** ¿Lo que haría este plan esconde un sitio, deja a alguien fuera, toca permisos o complementos, o abre el registro? */
	private static function heavy( array $plan ) {
		switch ( $plan['action'] ) {
			case 'user_spam':
				return (bool) $plan['spam'];
			case 'site_status':
				foreach ( array( 'archived', 'deleted', 'spam' ) as $col ) {
					if ( 1 === (int) ( $plan['changes'][ $col ][1] ?? 0 ) ) {
						return true;
					}
				}
				return false;
			case 'settings_update':
				return isset( $plan['changes']['registration'] ) || isset( $plan['changes']['admin_email'] );
			case 'theme_network':
				return false;
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Leer.                                                               */
	/* ------------------------------------------------------------------ */

	protected static function read( $action, array $input ) {
		switch ( $action ) {
			case 'sites':
				return self::read_sites( $input );
			case 'users':
				return self::read_users( $input );
			case 'plugins':
				return self::read_plugins();
			case 'themes':
				return self::read_themes();
			case 'settings':
				return self::read_settings();
		}
		$help = array();
		foreach ( self::KEYS as $name => $keys ) {
			$help[ $name ] = $keys ? implode( ', ', $keys ) : '(sin más claves)';
		}
		$settings = array();
		foreach ( self::fields() as $key => $field ) {
			$settings[ $key ] = self::field_help( $field );
		}
		return array(
			'ok'     => true,
			'ayuda'  => array(
				'claves_por_accion' => $help,
				'site'              => 'La dirección completa del sitio (la más segura), su nombre o su número (id de sites).',
				'user'              => 'El usuario de la persona (@usuario busca sólo por usuario), su correo completo o su nombre.',
				'site_status.set'   => 'archived, deactivated, spam, public y mature, cada uno true o false.',
				'site_create'       => 'address es sólo la parte propia (letras, números y guiones): ' . ( self::subdomains() ? 'queda como subdominio de la red.' : 'queda como carpeta de la red.' ) . ' admin es alguien con cuenta o un correo nuevo.',
				'settings_update'   => $settings,
			),
		);
	}

	private static function read_sites( array $input ) {
		$page   = max( 1, (int) ( is_scalar( $input['page'] ?? 1 ) ? ( $input['page'] ?? 1 ) : 1 ) );
		$search = self::clean( $input['search'] ?? '', 100 );
		$args   = array( 'network_id' => self::network_id(), 'number' => self::PER_PAGE, 'offset' => ( $page - 1 ) * self::PER_PAGE, 'orderby' => 'id' );
		if ( '' !== $search ) {
			$args['search'] = $search;
		}
		$total = (int) get_sites( array_merge( $args, array( 'count' => true, 'number' => 0, 'offset' => 0 ) ) );
		$rows  = array();
		foreach ( (array) get_sites( $args ) as $site ) {
			$rows[] = self::site_row( $site );
		}
		$out = array( 'ok' => true, 'sitios' => $rows, 'total' => $total, 'pagina' => $page, 'paginas' => (int) max( 1, ceil( $total / self::PER_PAGE ) ), 'direcciones' => self::subdomains() ? 'cada sitio es un subdominio de la red' : 'cada sitio es una carpeta de la red' );
		if ( '' !== $search ) {
			$out['nota'] = 'search busca en la dirección del sitio, no en su nombre.';
		}
		return $out;
	}

	private static function site_row( $site ) {
		$id  = (int) $site->blog_id;
		$row = array(
			'id'          => $id,
			'nombre'      => self::site_title( $id ),
			'direccion'   => self::address( $site ),
			'estado'      => self::state_words( $site ),
			'creado'      => substr( (string) ( $site->registered ?? '' ), 0, 10 ),
			'actualizado' => substr( (string) ( $site->last_updated ?? '' ), 0, 10 ),
			'usuarios'    => self::site_users( $id ),
		);
		if ( self::is_main( $id ) ) {
			$row['principal'] = true;
		}
		if ( $id === (int) get_current_blog_id() ) {
			$row['es_este_sitio'] = true;
		}
		return $row;
	}

	private static function read_users( array $input ) {
		$page   = max( 1, (int) ( is_scalar( $input['page'] ?? 1 ) ? ( $input['page'] ?? 1 ) : 1 ) );
		$search = self::clean( $input['search'] ?? '', 100 );
		$args   = array( 'blog_id' => 0, 'number' => self::PER_PAGE, 'offset' => ( $page - 1 ) * self::PER_PAGE, 'orderby' => 'login' );
		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'user_nicename', 'display_name' );
		}
		$rows = array();
		foreach ( (array) get_users( $args ) as $user ) {
			$id  = (int) $user->ID;
			$row = array(
				'nombre'  => Digitalisimo_AI_Users::hide_emails( $user->display_name, $user ),
				'usuario' => Digitalisimo_AI_Users::handle( $user ),
				'correo'  => Digitalisimo_AI_Users::masked_email( $user->user_email, $user ),
				// También los archivados, desactivados o marcados como spam: ahí también tiene acceso y contenido.
				'sitios'  => count( (array) get_blogs_of_user( $id, true ) ),
			);
			if ( is_super_admin( $id ) ) {
				$row['administra_la_red'] = true;
			}
			if ( self::spammy( $user ) ) {
				$row['spam'] = true;
			}
			if ( $id === (int) get_current_user_id() ) {
				$row['es_tu_usuario'] = true;
			}
			$rows[] = $row;
		}
		$total = function_exists( 'get_user_count' ) ? (int) get_user_count() : count( $rows );
		$out   = array( 'ok' => true, 'usuarios' => $rows, 'pagina' => $page, 'correos' => 'Van tapados; search sí encuentra por el correo completo. Para decir de quién se trata usa su usuario.' );
		if ( '' === $search ) {
			$out['total']   = $total;
			$out['paginas'] = (int) max( 1, ceil( $total / self::PER_PAGE ) );
		} elseif ( count( $rows ) >= self::PER_PAGE ) {
			$out['nota'] = 'Puede haber más: pide la página siguiente.';
		}
		return $out;
	}

	private static function read_plugins() {
		$on  = array();
		$off = array();
		$net = self::network_plugins();
		foreach ( self::plugins() as $file => $data ) {
			$name = self::plugin_name( $file, $data );
			if ( in_array( (string) $file, $net, true ) ) {
				$on[] = $name;
			} else {
				$off[] = $name;
			}
		}
		return array( 'ok' => true, 'activos_en_toda_la_red' => $on, 'instalados_sin_activar_para_la_red' => $off, 'nota' => 'Lo activo para toda la red funciona en todos los sitios y los administradores de cada sitio no lo pueden apagar. Lo demás, cada sitio lo prende o lo apaga por su cuenta.' );
	}

	private static function read_themes() {
		$allowed = self::allowed_themes();
		$usage   = self::theme_usage();
		$rows    = array();
		foreach ( self::themes() as $slug => $name ) {
			$row = array( 'nombre' => $name, 'habilitado_en_la_red' => isset( $allowed[ $slug ] ) );
			if ( null !== $usage ) {
				$row['sitios_que_lo_usan'] = (int) ( $usage[ $slug ] ?? 0 );
			}
			$rows[] = $row;
		}
		$out = array( 'ok' => true, 'temas' => $rows, 'nota' => 'Un tema habilitado en la red lo puede elegir cualquier sitio. Uno deshabilitado sigue en los sitios que ya lo usan.' );
		if ( null === $usage ) {
			$out['aviso'] = 'Tu red tiene demasiados sitios para contar cuántos usan cada tema.';
		}
		return $out;
	}

	private static function read_settings() {
		$out = array();
		foreach ( self::fields() as $key => $field ) {
			$value = self::current( $key );
			if ( in_array( $field['t'], array( 'long' ), true ) ) {
				$value = self::clip( (string) $value, 600 );
			}
			$out[ $key ] = in_array( $field['t'], array( 'mail', 'email' ), true ) ? Digitalisimo_AI_Users::masked_email( $value ) : $value;
		}
		$pending = self::pending_email();
		if ( '' !== $pending ) {
			$out['admin_email_pendiente'] = Digitalisimo_AI_Users::masked_email( $pending ) . ' (falta que abran el enlace del correo de confirmación)';
		}
		return array( 'ok' => true, 'ajustes_de_la_red' => $out, 'nota' => 'Los textos largos van recortados y los correos, tapados. options dice qué admite cada ajuste.' );
	}

	/* ------------------------------------------------------------------ */
	/* El plan de cada cambio (sin escribir nada).                         */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		$action = is_scalar( $input['action'] ?? '' ) ? (string) ( $input['action'] ?? '' ) : '';
		if ( ! self::allowed( $action ) ) {
			return self::forbidden( 'Tu usuario administra la red, pero no tiene el permiso que pide esto.' );
		}
		switch ( $action ) {
			case 'site_create':
				return self::plan_create( $input );
			case 'site_status':
				return self::plan_status( $input );
			case 'site_delete':
				return self::plan_delete( $input );
			case 'user_super':
				return self::plan_super( $input );
			case 'user_delete':
				return self::plan_user_delete( $input );
			case 'user_spam':
				return self::plan_spam( $input );
			case 'plugin_network':
				return self::plan_plugins( $input );
			case 'theme_network':
				return self::plan_themes( $input );
			case 'settings_update':
				return self::plan_settings( $input );
		}
		return self::error( 'action', 'Esa acción no existe: usa ' . self::join( array_merge( self::READS, self::ACTIONS ), ' o ' ) . '.' );
	}

	private static function plan_create( array $input ) {
		$raw = is_scalar( $input['address'] ?? '' ) ? trim( (string) ( $input['address'] ?? '' ) ) : '';
		// Como Sitios → Añadir: sólo la parte propia de la dirección, con letras, números y guiones.
		if ( ! preg_match( '/^[a-zA-Z0-9-]+$/', $raw ) || strlen( $raw ) > 60 ) {
			return self::error( 'value', ( '' === $raw ? 'Falta address' : '«' . self::clip( $raw ) . '» no sirve para address' ) . ': es sólo la parte propia de la dirección del sitio nuevo, con letras, números y guiones (sin espacios, puntos ni diagonales).' );
		}
		$slug = strtolower( $raw );
		$sub  = self::subdomains();
		if ( ! $sub && function_exists( 'get_subdirectory_reserved_names' ) && in_array( $slug, (array) get_subdirectory_reserved_names(), true ) ) {
			return self::error( 'value', '«' . $slug . '» es una palabra que WordPress usa para otra cosa y no puede ser la dirección de un sitio. Elige otra.' );
		}
		$title = self::clean( $input['title'] ?? '', 200 );
		if ( '' === $title ) {
			return self::error( 'value', 'Falta title: el nombre del sitio nuevo.' );
		}
		$net    = get_network();
		$domain = $sub ? $slug . '.' . preg_replace( '/^www\./', '', (string) $net->domain ) : (string) $net->domain;
		$path   = $sub ? (string) $net->path : (string) $net->path . $slug . '/';
		if ( function_exists( 'domain_exists' ) && domain_exists( $domain, $path, self::network_id() ) ) {
			return self::error( 'exists', 'Ya hay un sitio en ' . rtrim( $domain . $path, '/' ) . '. Elige otra dirección.', 422 );
		}
		$plan  = array( 'action' => 'site_create', 'domain' => $domain, 'path' => $path, 'address' => rtrim( $domain . $path, '/' ), 'title' => $title, 'user' => 0, 'owner' => array(), 'email' => '', 'login' => '', 'lang' => null );
		$admin = is_scalar( $input['admin'] ?? '' ) ? trim( (string) ( $input['admin'] ?? '' ) ) : '';
		if ( '' === $admin ) {
			return self::error( 'value', 'Falta admin: quién va a administrar el sitio (alguien que ya tiene cuenta, o un correo para crearle una).' );
		}
		if ( is_email( $admin ) && ! email_exists( $admin ) ) {
			// Como el núcleo: la cuenta nueva lleva de usuario la dirección del sitio.
			if ( username_exists( $slug ) ) {
				return self::error( 'exists', 'Para ese correo habría que crear una cuenta que se llame «' . $slug . '», y ya hay una con ese nombre. Elige otra dirección para el sitio o dime una persona que ya tenga cuenta.', 422 );
			}
			$plan['email'] = sanitize_email( $admin );
			$plan['login'] = $slug;
		} else {
			$user = self::find_user( $admin );
			if ( is_wp_error( $user ) ) {
				return 'not_found' === substr( (string) $user->get_error_code(), -9 ) ? self::error( 'not_found', 'No encontré en la red a nadie que se llame «' . self::clip( $admin ) . '». Para crearle una cuenta nueva, dame su correo en admin.' ) : $user;
			}
			$plan['user']  = (int) $user->ID;
			$plan['owner'] = self::who( $user );
		}
		if ( array_key_exists( 'language', $input ) ) {
			$lang = self::language( $input['language'] );
			if ( is_wp_error( $lang ) ) {
				return $lang;
			}
			$plan['lang'] = $lang;
		}
		return $plan;
	}

	private static function plan_status( array $input ) {
		$site = self::find_site( $input['site'] ?? '' );
		if ( is_wp_error( $site ) ) {
			return $site;
		}
		$set = $input['set'] ?? null;
		if ( ! is_array( $set ) || ! $set ) {
			return self::error( 'value', 'Falta set: qué cambiar del sitio (' . self::join( array_keys( self::STATUS ), ' o ' ) . ', cada uno true o false).' );
		}
		return self::status_of( $site, $set );
	}

	/** El plan de dejar un sitio con esos estados: el mismo para el cambio directo y para deshacer uno. */
	private static function status_of( $site, array $set ) {
		$id      = (int) $site->blog_id;
		$name    = self::site_title( $id );
		$place   = self::place( self::address( $site ), $name );
		$changes = array();
		foreach ( $set as $key => $value ) {
			if ( ! isset( self::STATUS[ $key ] ) ) {
				return self::error( 'unknown_key', 'set no conoce «' . self::clip( (string) $key ) . '». Sólo admite: ' . self::join( array_keys( self::STATUS ) ) . '.' );
			}
			$want = self::yes_no( $value );
			if ( null === $want ) {
				return self::error( 'value', $key . ' sólo admite true o false.' );
			}
			$col  = self::STATUS[ $key ];
			$have = (int) ( $site->$col ?? 0 );
			if ( ! in_array( $have, array( 0, 1 ), true ) ) {
				return self::setting( 'fixed', 'Eso de ' . $place . ' lo maneja otro complemento de tu red: no se cambia desde aquí.' );
			}
			if ( ( 1 === $have ) === $want ) {
				continue;
			}
			if ( $want && 'public' !== $key && 'mature' !== $key ) {
				if ( self::is_main( $id ) ) {
					return self::error( 'main', $place . ' es el sitio principal de la red: no se puede archivar, desactivar ni marcar como spam.', 422 );
				}
				if ( $id === (int) get_current_blog_id() ) {
					return self::error( 'current', $place . ' es el sitio desde el que estás hablando conmigo: si lo escondo, este chat deja de funcionar. Hazlo desde otro sitio de la red.', 422 );
				}
			}
			$changes[ $col ] = array( $have, $want ? 1 : 0 );
		}
		if ( ! $changes ) {
			return self::error( 'nothing', 'El sitio ' . $place . ' ya está así: no hay nada que cambiar.' );
		}
		return array( 'action' => 'site_status', 'id' => $id, 'name' => $name, 'address' => self::address( $site ), 'registered' => substr( (string) ( $site->registered ?? '' ), 0, 10 ), 'changes' => $changes );
	}

	private static function plan_delete( array $input ) {
		$site = self::find_site( $input['site'] ?? '' );
		if ( is_wp_error( $site ) ) {
			return $site;
		}
		$id   = (int) $site->blog_id;
		$name = self::site_title( $id );
		$place = self::place( self::address( $site ), $name );
		if ( self::is_main( $id ) ) {
			return self::error( 'main', $place . ' es el sitio principal de la red: no se puede borrar.', 422 );
		}
		if ( $id === (int) get_current_blog_id() ) {
			return self::error( 'current', $place . ' es el sitio desde el que estás hablando conmigo: no lo borro desde aquí. Si de verdad hay que borrarlo, pídelo desde otro sitio de la red.', 422 );
		}
		if ( ! current_user_can( 'delete_site', $id ) ) {
			return self::forbidden( 'Tu usuario no puede borrar el sitio ' . $place . '.' );
		}
		// Donde wpmu_delete_blog() no borra: sólo le quitaría sus usuarios y lo dejaría desactivado, sin decirlo.
		$net = get_network();
		if ( 1 === $id || ( $net && (string) $site->domain === (string) $net->domain && (string) $site->path === (string) $net->path ) ) {
			return self::error( 'undeletable', $place . ' es el primer sitio de la red: WordPress no lo borra; sólo le quitaría sus usuarios y lo dejaría desactivado. Si lo que quieres es que deje de verse, lo puedo archivar.', 422 );
		}
		if ( self::net_get( 'ms_files_rewriting' ) && '' === trim( (string) get_blog_option( $id, 'upload_path' ) ) ) {
			return self::error( 'undeletable', 'Por cómo guarda tu red los archivos (es una red antigua), WordPress no borra ' . $place . ': sólo le quitaría sus usuarios y lo dejaría desactivado. Si lo que quieres es que deje de verse, lo puedo archivar.', 422 );
		}
		$counts = self::site_counts( $id );
		return array( 'action' => 'site_delete', 'id' => $id, 'name' => $name, 'address' => self::address( $site ), 'posts' => $counts['posts'], 'pages' => $counts['pages'], 'users' => self::site_users( $id ), 'registered' => substr( (string) ( $site->registered ?? '' ), 0, 10 ) );
	}

	private static function plan_super( array $input ) {
		$grant = self::yes_no( $input['grant'] ?? null );
		if ( null === $grant ) {
			return self::error( 'value', 'Falta grant: true para darle la administración de la red o false para quitársela.' );
		}
		$user = self::find_user( $input['user'] ?? '' );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		return self::super_of( $user, $grant );
	}

	/** El plan de darle o quitarle la administración de la red a esa cuenta: el mismo para el cambio directo y para deshacer. */
	private static function super_of( $user, $grant ) {
		if ( isset( $GLOBALS['super_admins'] ) ) {
			return self::setting( 'fixed', 'Quién administra la red está fijado en el archivo de configuración del servidor: no se cambia desde aquí ni desde el escritorio.' );
		}
		$id   = (int) $user->ID;
		$name = self::person( $user );
		$is   = (bool) is_super_admin( $id );
		if ( $is === $grant ) {
			return self::error( 'nothing', $grant ? $name . ' ya administra la red.' : $name . ' ya no administra la red.' );
		}
		if ( ! $grant ) {
			if ( $id === (int) get_current_user_id() ) {
				return self::error( 'self', 'No te quito a ti la administración de la red desde este chat: te quedarías sin poder regresar.', 422 );
			}
			if ( count( (array) get_super_admins() ) < 2 ) {
				return self::error( 'last', $name . ' es la única persona que administra la red: no se le puede quitar.', 422 );
			}
			if ( 0 === strcasecmp( (string) $user->user_email, (string) self::net_get( 'admin_email', '' ) ) ) {
				return self::error( 'network_email', $name . ' tiene el correo de administración de la red: WordPress no deja quitarle la administración mientras lo tenga. Primero hay que cambiar ese correo en los ajustes de la red.', 422 );
			}
		}
		return array( 'action' => 'user_super', 'grant' => (bool) $grant ) + self::who( $user );
	}

	private static function plan_user_delete( array $input ) {
		$user = self::find_user( $input['user'] ?? '' );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		$id   = (int) $user->ID;
		$name = self::person( $user );
		if ( $id === (int) get_current_user_id() ) {
			return self::error( 'self', 'No borro tu propia cuenta desde este chat.', 422 );
		}
		if ( is_super_admin( $id ) ) {
			return self::error( 'super', $name . ' administra la red: WordPress no deja borrar su cuenta. Primero habría que quitarle la administración de la red.', 422 );
		}
		if ( ! current_user_can( 'delete_user', $id ) ) {
			return self::forbidden( 'Tu usuario no puede borrar la cuenta de ' . $name . '.' );
		}
		$mode = self::one_of( $input['content'] ?? '', array( 'delete', 'reassign' ), 'content (qué pasa con lo que escribió: delete lo borra, reassign se lo pasa a otra persona)' );
		if ( is_wp_error( $mode ) ) {
			return $mode;
		}
		$sites = self::user_sites( $id );
		$plan  = array( 'action' => 'user_delete', 'mode' => $mode, 'to' => 0, 'heir' => array(), 'sites' => array_values( $sites ), 'count' => (int) array_sum( array_column( $sites, 'count' ) ) ) + self::who( $user );
		if ( 'reassign' !== $mode ) {
			if ( array_key_exists( 'to', $input ) ) {
				return self::error( 'value', 'to sólo va con content reassign.' );
			}
			return $plan;
		}
		$to = self::find_user( $input['to'] ?? '' );
		if ( is_wp_error( $to ) ) {
			return '' === trim( (string) ( is_scalar( $input['to'] ?? '' ) ? ( $input['to'] ?? '' ) : '' ) ) ? self::error( 'value', 'Falta to: a quién le pasa su contenido.' ) : $to;
		}
		if ( (int) $to->ID === $id ) {
			return self::error( 'value', 'El contenido no se puede pasar a la misma cuenta que se borra.' );
		}
		// Con la lista completa: is_user_member_of_blog() contesta que no en los sitios archivados, desactivados o spam.
		$member = array();
		foreach ( (array) get_blogs_of_user( (int) $to->ID, true ) as $blog ) {
			$member[ (int) $blog->userblog_id ] = true;
		}
		foreach ( $sites as $site ) {
			if ( ! isset( $member[ (int) $site['id'] ] ) ) {
				return self::error( 'not_member', self::person( $to ) . ' no es parte del sitio ' . $site['place'] . ', donde ' . $name . ' tiene contenido o acceso: no le puedo pasar lo de ese sitio. Primero hay que agregarla a ese sitio, o elegir a otra persona.', 422 );
			}
		}
		$plan['to']   = (int) $to->ID;
		$plan['heir'] = self::who( $to );
		return $plan;
	}

	private static function plan_spam( array $input ) {
		$spam = self::yes_no( $input['spam'] ?? null );
		if ( null === $spam ) {
			return self::error( 'value', 'Falta spam: true para marcar la cuenta como spam o false para quitarle la marca.' );
		}
		$user = self::find_user( $input['user'] ?? '' );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		return self::spam_of( $user, $spam );
	}

	/** El plan de poner o quitar la marca de spam a esa cuenta: el mismo para el cambio directo y para deshacer. */
	private static function spam_of( $user, $spam ) {
		$id   = (int) $user->ID;
		$name = self::person( $user );
		if ( $id === (int) get_current_user_id() ) {
			return self::error( 'self', 'No marco tu propia cuenta como spam: te quedarías sin poder entrar.', 422 );
		}
		if ( is_super_admin( $id ) ) {
			return self::error( 'super', $name . ' administra la red: WordPress no deja marcar su cuenta.', 422 );
		}
		if ( self::spammy( $user ) === $spam ) {
			return self::error( 'nothing', $spam ? $name . ' ya está marcada como spam.' : $name . ' ya no está marcada como spam.' );
		}
		return array( 'action' => 'user_spam', 'spam' => (bool) $spam ) + self::who( $user );
	}

	private static function plan_plugins( array $input ) {
		$on = self::yes_no( $input['activate'] ?? null );
		if ( null === $on ) {
			return self::error( 'value', 'Falta activate: true para activar para toda la red o false para desactivar.' );
		}
		$names = self::names( $input );
		if ( is_wp_error( $names ) ) {
			return $names;
		}
		$plugins = self::plugins();
		$net     = self::network_plugins();
		$find    = array();
		foreach ( $plugins as $file => $data ) {
			$find[ $file ] = array( self::plugin_name( $file, $data ), dirname( (string) $file ) );
		}
		$items = array();
		$same  = array();
		foreach ( $names as $wanted ) {
			$file = self::pick( $wanted, $find, 'ningún complemento instalado' );
			if ( is_wp_error( $file ) ) {
				return $file;
			}
			$file = (string) $file;
			$name = $find[ $file ][0];
			if ( in_array( $file, $net, true ) === $on ) {
				$same[] = '«' . self::foreign( $name ) . '»';
				continue;
			}
			$items[ $file ] = array( 'file' => $file, 'name' => $name );
		}
		if ( ! $items ) {
			return self::error( 'nothing', self::join( $same ) . ( 1 === count( $same ) ? ' ya está ' : ' ya están ' ) . ( $on ? 'activo para toda la red.' : 'sin activar para toda la red.' ) );
		}
		return self::plugins_of( $items, $on );
	}

	/**
	 * El plan de activar o desactivar esos complementos para toda la red: el mismo para el cambio directo y para deshacer.
	 *
	 * @param array<string,array{file:string,name:string}> $items
	 */
	private static function plugins_of( array $items, $on ) {
		self::load_admin( array( 'validate_plugin' => 'plugin.php' ) );
		$guard = class_exists( 'Digitalisimo_AI_Plugins' ) ? Digitalisimo_AI_Plugins::protected_files( self::plugins() ) : array();
		$deps  = class_exists( 'WP_Plugin_Dependencies' ) && method_exists( 'WP_Plugin_Dependencies', 'get_dependents' );
		$batch = array();
		foreach ( array_keys( $items ) as $file ) {
			$batch[ self::plugin_slug( $file ) ] = (string) $file;
		}
		$needs = array();
		foreach ( $items as $file => $item ) {
			$file = (string) $file;
			$name = self::foreign( $item['name'] );
			if ( $deps && method_exists( 'WP_Plugin_Dependencies', 'initialize' ) ) {
				WP_Plugin_Dependencies::initialize();
			}
			$needs[ $file ] = $deps ? array_values( array_intersect( (array) WP_Plugin_Dependencies::get_dependencies( $file ), array_keys( $batch ) ) ) : array();
			if ( ! $on ) {
				if ( in_array( $file, $guard, true ) ) {
					return self::error( 'protected', '«' . $name . '» sostiene a este Asistente en toda la red: no se desactiva desde aquí.', 403 );
				}
				foreach ( $deps ? (array) WP_Plugin_Dependencies::get_dependents( self::plugin_slug( $file ) ) : array() as $other ) {
					// Uno que se desactiva en esta misma lista no estorba, salvo que este sitio lo tenga activo por su cuenta.
					if ( is_plugin_active( $other ) && ( ! isset( $items[ $other ] ) || in_array( (string) $other, (array) get_option( 'active_plugins', array() ), true ) ) ) {
						return self::error( 'dependents', 'Otros complementos activos necesitan a «' . $name . '»: si lo desactivo, dejarían de funcionar. Primero hay que desactivar esos.', 422 );
					}
				}
				continue;
			}
			if ( class_exists( 'Digitalisimo_Elements_Core' ) && method_exists( 'Digitalisimo_Elements_Core', 'bundled' ) && defined( 'Digitalisimo_Elements_Core::EXTERNAL_PLUGINS' ) && Digitalisimo_Elements_Core::bundled() && in_array( $file, (array) Digitalisimo_Elements_Core::EXTERNAL_PLUGINS, true ) ) {
				return self::error( 'bundled', '«' . $name . '» ya viene incluido en DIGITALÍSIMO Elements: activarlo aparte rompería los sitios.', 422 );
			}
			$valid = function_exists( 'validate_plugin' ) ? validate_plugin( $file ) : 0;
			if ( is_wp_error( $valid ) ) {
				return self::error( 'invalid', 'No encuentro los archivos de «' . $name . '»: puede que esté incompleto.', 422 );
			}
			$bad = function_exists( 'validate_plugin_requirements' ) ? validate_plugin_requirements( $file ) : true;
			if ( is_wp_error( $bad ) && ! self::met_by_batch( $bad, $batch ) ) {
				return self::error( 'requirements', '«' . $name . '» no se puede activar en tu red: ' . wp_strip_all_tags( (string) $bad->get_error_message() ), 422 );
			}
		}
		// Primero lo que otros de la lista necesitan; al desactivar, al revés.
		$order = array();
		while ( $items ) {
			$ready = array_filter(
				array_keys( $items ),
				function ( $file ) use ( $needs, $items, $batch ) {
					foreach ( $needs[ $file ] as $slug ) {
						if ( isset( $items[ $batch[ $slug ] ] ) && $batch[ $slug ] !== (string) $file ) {
							return false;
						}
					}
					return true;
				}
			);
			foreach ( $ready ? $ready : array_keys( $items ) as $file ) {
				$order[] = $items[ $file ];
				unset( $items[ $file ] );
			}
		}
		return array( 'action' => 'plugin_network', 'activate' => (bool) $on, 'items' => $on || ! array_filter( $needs ) ? $order : array_reverse( $order ) );
	}

	/** ¿Lo único que falta para activarlo es otro complemento de esta misma lista, que se activa antes? */
	private static function met_by_batch( $error, array $batch ) {
		if ( 'plugin_missing_dependencies' !== $error->get_error_code() ) {
			return false;
		}
		$lacks = (array) $error->get_error_data();
		return empty( $lacks['not_installed'] ) && ! array_diff( array_map( 'strval', array_keys( (array) ( $lacks['inactive'] ?? array() ) ) ), array_map( 'strval', array_keys( $batch ) ) );
	}

	/** Con qué nombre lo piden otros complementos en su «Requires Plugins» (como el núcleo). */
	private static function plugin_slug( $file ) {
		$file = (string) $file;
		return 'hello.php' === $file ? 'hello-dolly' : ( false !== strpos( $file, '/' ) ? dirname( $file ) : str_replace( '.php', '', $file ) );
	}

	private static function plan_themes( array $input ) {
		$on = self::yes_no( $input['enable'] ?? null );
		if ( null === $on ) {
			return self::error( 'value', 'Falta enable: true para habilitar el tema en la red o false para deshabilitarlo.' );
		}
		$names = self::names( $input );
		if ( is_wp_error( $names ) ) {
			return $names;
		}
		$themes  = self::themes();
		$allowed = self::allowed_themes();
		$find    = array();
		foreach ( $themes as $slug => $name ) {
			$find[ $slug ] = array( $name, (string) $slug );
		}
		$items = array();
		$same  = array();
		foreach ( $names as $wanted ) {
			$slug = self::pick( $wanted, $find, 'ningún tema instalado' );
			if ( is_wp_error( $slug ) ) {
				return $slug;
			}
			$slug = (string) $slug;
			if ( isset( $allowed[ $slug ] ) === $on ) {
				$same[] = '«' . self::foreign( $themes[ $slug ] ) . '»';
				continue;
			}
			$items[ $slug ] = $themes[ $slug ];
		}
		if ( ! $items ) {
			return self::error( 'nothing', self::join( $same ) . ( 1 === count( $same ) ? ' ya está ' : ' ya están ' ) . ( $on ? 'habilitado en la red.' : 'deshabilitado en la red.' ) );
		}
		return self::themes_of( $items, $on );
	}

	/** El plan de habilitar o deshabilitar esos temas (carpeta => nombre): el mismo para el cambio directo y para deshacer. */
	private static function themes_of( array $names, $on ) {
		$usage = $on ? array() : self::theme_usage();
		$main  = function_exists( 'get_blog_option' ) ? (string) get_blog_option( self::main_id(), 'stylesheet' ) : '';
		$items = array();
		foreach ( $names as $slug => $name ) {
			$slug    = (string) $slug;
			$items[] = array( 'slug' => $slug, 'name' => (string) $name, 'used' => $on ? 0 : ( null === $usage ? -1 : (int) ( $usage[ $slug ] ?? 0 ) ), 'main' => ! $on && $slug === $main );
		}
		return array( 'action' => 'theme_network', 'enable' => (bool) $on, 'items' => $items );
	}

	private static function plan_settings( array $input ) {
		$set = $input['set'] ?? null;
		if ( ! is_array( $set ) || ! $set ) {
			return self::error( 'value', 'Falta set: los ajustes de la red por cambiar, cada uno con su valor. options dice cuáles hay.' );
		}
		$fields  = self::fields();
		$changes = array();
		foreach ( $set as $key => $value ) {
			$key = (string) $key;
			if ( preg_match( '/pass|contrase/i', $key ) ) {
				return self::error( 'unknown_key', 'Las contraseñas no pasan por este chat ni se guardan en los ajustes de la red.' );
			}
			if ( ! isset( $fields[ $key ] ) ) {
				return self::error( 'unknown_key', 'No hay un ajuste de la red que se llame «' . self::clip( $key ) . '». Los que hay: ' . self::join( array_keys( $fields ) ) . '.' );
			}
			$want = self::wanted( $key, $value );
			if ( is_wp_error( $want ) ) {
				return $want;
			}
			$have = self::current( $key );
			if ( self::equal( $fields[ $key ], $have, $want ) ) {
				continue;
			}
			if ( 'mail' === $fields[ $key ]['t'] && 0 === strcasecmp( (string) $want, self::pending_email() ) ) {
				return self::error( 'nothing', 'Ese correo ya está pendiente: falta que abran el enlace del mensaje de confirmación que WordPress le mandó.' );
			}
			$changes[ $key ] = array( $have, $want );
		}
		if ( ! $changes ) {
			return self::error( 'nothing', 'Los ajustes de la red ya están así: no hay nada que cambiar.' );
		}
		return array( 'action' => 'settings_update', 'changes' => $changes, 'opens' => isset( $changes['registration'] ) && self::opens( $changes['registration'][0], $changes['registration'][1] ) );
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar.                                                            */
	/* ------------------------------------------------------------------ */

	protected static function apply( array $plan ) {
		switch ( $plan['action'] ) {
			case 'site_create':
				return self::apply_create( $plan );
			case 'site_status':
				return self::apply_status( $plan );
			case 'site_delete':
				return self::apply_delete( $plan );
			case 'user_super':
				return self::apply_super( $plan );
			case 'user_delete':
				return self::apply_user_delete( $plan );
			case 'user_spam':
				return self::apply_spam( $plan );
			case 'plugin_network':
				return self::apply_plugins( $plan );
			case 'theme_network':
				return self::apply_themes( $plan );
		}
		return self::apply_settings( $plan );
	}

	private static function apply_create( array $plan ) {
		if ( ! function_exists( 'wpmu_create_blog' ) ) {
			return self::error( 'unavailable', 'Este WordPress no me deja crear sitios desde aquí. No hice nada.', 422 );
		}
		$user = (int) $plan['user'];
		$new  = 0 === $user;
		if ( $new ) {
			// La contraseña nace y muere aquí: nadie la ve. La persona elige la suya con el correo de WordPress.
			$made = wpmu_create_user( (string) $plan['login'], wp_generate_password( 24, true, true ), (string) $plan['email'] );
			if ( ! $made || is_wp_error( $made ) ) {
				return self::error( 'create_failed', 'No pude crear la cuenta de quien va a administrar el sitio. No hice nada.', 422 );
			}
			$user = (int) $made;
		}
		$meta = array( 'public' => 1 );
		if ( null !== $plan['lang'] ) {
			$meta['WPLANG'] = (string) $plan['lang'];
		}
		ob_start();
		try {
			$id = wpmu_create_blog( (string) $plan['domain'], (string) $plan['path'], (string) $plan['title'], $user, $meta, self::network_id() );
		} catch ( \Throwable $e ) {
			$id = new WP_Error( 'exception', $e->getMessage() );
		}
		ob_end_clean();
		if ( is_wp_error( $id ) || ! $id ) {
			$clean = true;
			if ( $new ) {
				self::load_admin( array( 'wpmu_delete_user' => 'ms.php' ) );
				$clean = function_exists( 'wpmu_delete_user' ) && wpmu_delete_user( $user );
			}
			return self::failed( 'No pude crear el sitio' . ( is_wp_error( $id ) ? ': ' . self::clip( wp_strip_all_tags( (string) $id->get_error_message() ), 160 ) : '' ), (bool) $clean, 'quedó creada la cuenta «' . $plan['login'] . '» sin sitio' );
		}
		$id = (int) $id;
		if ( function_exists( 'get_user_option' ) && ! is_super_admin( $user ) && ! get_user_option( 'primary_blog', $user ) ) {
			update_user_option( $user, 'primary_blog', $id, true );
		}
		// Los avisos del núcleo, como la pantalla, pero el de bienvenida va sin contraseña («N/A», como con una cuenta que ya existía).
		if ( function_exists( 'wpmu_new_site_admin_notification' ) ) {
			wpmu_new_site_admin_notification( $id, $user );
		}
		if ( function_exists( 'wpmu_welcome_notification' ) ) {
			wpmu_welcome_notification( $id, $user, 'N/A', (string) $plan['title'], array( 'public' => 1 ) );
		}
		if ( $new ) {
			if ( function_exists( 'wp_send_new_user_notifications' ) ) {
				wp_send_new_user_notifications( $user, 'user' );
			} elseif ( function_exists( 'wp_new_user_notification' ) ) {
				wp_new_user_notification( $user, null, 'user' );
			}
		}
		$out = array(
			'ok'    => true,
			'hecho' => 'Creé el sitio ' . self::place( $plan['address'], $plan['title'] ) . '.',
			'sitio' => array( 'id' => $id, 'direccion' => $plan['address'] ),
			'nota'  => ( $new ? 'A ' . Digitalisimo_AI_Users::masked_email( $plan['email'] ) . ' le llegó un correo de WordPress para elegir su contraseña (su usuario es «' . $plan['login'] . '») y otro de bienvenida. ' : 'A ' . self::person( $plan['owner'] ) . ' le llegó el correo de bienvenida del sitio. ' ) . 'Crear un sitio no se deshace solo: para quitarlo está site_delete.',
		);
		if ( function_exists( 'get_admin_url' ) ) {
			$out['sitio']['escritorio'] = (string) get_admin_url( $id );
		}
		return $out;
	}

	private static function apply_status( array $plan ) {
		$id     = (int) $plan['id'];
		$before = array();
		$after  = array();
		foreach ( $plan['changes'] as $col => $pair ) {
			$before[ $col ] = (int) $pair[0];
			$after[ $col ]  = (int) $pair[1];
		}
		$entry = self::begin( array( 'kind' => 'site_status', 'site' => $id, 'before' => $before, 'after' => $after ) );
		$bad   = self::write_status( $id, $after );
		if ( null !== $bad ) {
			$back = null === self::write_status( $id, $before );
			if ( $back ) {
				self::drop( $entry );
			}
			return self::failed( 'No pude cambiar el estado del sitio ' . self::place( $plan['address'], $plan['name'] ), $back, 'el sitio quedó a medio cambiar' );
		}
		self::done( $entry );
		return array( 'ok' => true, 'change_id' => $entry, 'hecho' => 'El sitio ' . self::place( $plan['address'], $plan['name'] ) . ' ' . self::join( self::status_words( $plan, true ) ) . '.', 'nota' => 'Se puede deshacer con action undo y este change_id.' );
	}

	/** Escribe esos estados de un sitio como la pantalla; devuelve la columna que no quedó, o null si quedaron todas. */
	private static function write_status( $id, array $values ) {
		foreach ( $values as $col => $value ) {
			if ( 'deleted' === $col && 1 === (int) $value ) {
				do_action( 'deactivate_blog', $id );
			}
			update_blog_status( $id, $col, (string) (int) $value );
			if ( 'deleted' === $col && 0 === (int) $value ) {
				do_action( 'activate_blog', $id );
			}
		}
		if ( function_exists( 'clean_blog_cache' ) ) {
			clean_blog_cache( $id );
		}
		$site = get_site( $id );
		foreach ( $values as $col => $value ) {
			if ( ! $site || (int) ( $site->$col ?? -9 ) !== (int) $value ) {
				return (string) $col;
			}
		}
		return null;
	}

	private static function apply_delete( array $plan ) {
		$id = (int) $plan['id'];
		self::load_admin( array( 'wpmu_delete_blog' => 'ms.php' ) );
		if ( ! function_exists( 'wpmu_delete_blog' ) ) {
			return self::error( 'unavailable', 'Este WordPress no me deja borrar sitios desde aquí. No borré nada.', 422 );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		ob_start();
		try {
			wpmu_delete_blog( $id, true );
			$error = '';
		} catch ( \Throwable $e ) {
			$error = $e->getMessage();
		}
		ob_end_clean();
		if ( function_exists( 'clean_blog_cache' ) ) {
			clean_blog_cache( $id );
		}
		$left = get_site( $id );
		$what = 'el sitio ' . self::place( $plan['address'], $plan['name'] );
		if ( $left ) {
			// Ya empezó: nunca es un «no se hizo». Las redes antiguas sólo lo dejan marcado y sin usuarios.
			return self::error( 'delete_failed', 'No pude terminar de borrar ' . $what . ': sigue en la red' . ( 1 === (int) ( $left->deleted ?? 0 ) ? ', desactivado y quizá ya sin sus usuarios' : '' ) . '. Revísalo en el escritorio de la red → Sitios antes de volver a intentarlo.', 500 );
		}
		return array( 'ok' => true, 'hecho' => 'Borré ' . $what . ' con todo su contenido, sus archivos y sus ajustes.', 'nota' => 'No se puede deshacer. Las cuentas de sus usuarios siguen en la red.' );
	}

	private static function apply_super( array $plan ) {
		$id    = (int) $plan['id'];
		$grant = (bool) $plan['grant'];
		$entry = self::begin( array( 'kind' => 'super', 'target' => $id, 'grant' => $grant ) );
		$done  = $grant ? grant_super_admin( $id ) : revoke_super_admin( $id );
		if ( ! $done || (bool) is_super_admin( $id ) !== $grant ) {
			$same = (bool) is_super_admin( $id ) !== $grant;
			if ( $same ) {
				self::drop( $entry );
			}
			return self::failed( $grant ? 'No pude darle a ' . self::person( $plan ) . ' la administración de la red' : 'No pude quitarle a ' . self::person( $plan ) . ' la administración de la red', $same, 'revisa quién administra la red' );
		}
		self::done( $entry );
		return array( 'ok' => true, 'change_id' => $entry, 'hecho' => $grant ? self::person( $plan ) . ' ya administra toda la red.' : self::person( $plan ) . ' ya no administra la red; conserva su cuenta.', 'nota' => 'Se puede deshacer con action undo y este change_id.' );
	}

	/**
	 * Algo del núcleo donde un complemento puede fallar a la mitad (sus avisos corren ahí dentro): un fallo es un «no» y
	 * se vuelve al sitio en que se estaba. @return mixed|false
	 */
	private static function caught( callable $fn ) {
		$depth = count( (array) ( $GLOBALS['_wp_switched_stack'] ?? array() ) );
		try {
			return $fn();
		} catch ( \Throwable $e ) {
			for ( $left = count( (array) ( $GLOBALS['_wp_switched_stack'] ?? array() ) ) - $depth; $left > 0; $left-- ) {
				restore_current_blog();
			}
			return false;
		}
	}

	private static function apply_user_delete( array $plan ) {
		$id = (int) $plan['id'];
		self::load_admin( array( 'wpmu_delete_user' => 'ms.php' ) );
		if ( ! function_exists( 'wpmu_delete_user' ) ) {
			return self::error( 'unavailable', 'Este WordPress no me deja borrar cuentas de la red desde aquí. No borré nada.', 422 );
		}
		if ( 'reassign' === $plan['mode'] ) {
			// Como la pantalla: en cada sitio se le quita el acceso pasando su contenido, y al final se borra la cuenta.
			foreach ( $plan['sites'] as $i => $site ) {
				$moved = self::caught( function () use ( $id, $site, $plan ) {
					return remove_user_from_blog( $id, (int) $site['id'], (int) $plan['to'] );
				} );
				if ( is_wp_error( $moved ) || ! $moved ) {
					return self::error( 'delete_failed', 'No pude pasar lo que tiene ' . self::person( $plan ) . ' en el sitio ' . $site['place'] . ' a ' . self::person( $plan['heir'] ) . ', así que no borré su cuenta' . ( $i ? '; en ' . self::how_many( $i, 'sitio', 'sitios' ) . ' su contenido ya pasó y ya no tiene acceso' : '' ) . '. Revísalo en el escritorio de la red → Usuarios.', 500 );
				}
			}
		}
		// El núcleo sólo borra lo de los sitios a la vista: en los archivados, desactivados o spam dejaría su contenido sin
		// dueño. Mientras borra esta cuenta, su lista de sitios es la completa, la misma que contó la tarjeta.
		$all  = (array) get_blogs_of_user( $id, true );
		$full = function ( $sites, $user, $every = false ) use ( $id, $all ) {
			return null === $sites && ! $every && (int) $user === $id ? array_filter( $all, function ( $blog ) { return (bool) get_site( (int) $blog->userblog_id ); } ) : $sites;
		};
		add_filter( 'pre_get_blogs_of_user', $full, 10, 3 );
		try {
			$done = self::caught( function () use ( $id ) {
				return wpmu_delete_user( $id );
			} );
		} finally {
			remove_filter( 'pre_get_blogs_of_user', $full, 10 );
		}
		if ( function_exists( 'clean_user_cache' ) ) {
			clean_user_cache( $id );
		}
		if ( ! $done || get_user_by( 'id', $id ) ) {
			return self::error( 'delete_failed', 'No pude terminar de borrar la cuenta de ' . self::person( $plan ) . ': sigue en la red' . ( 'reassign' === $plan['mode'] ? ', pero su contenido ya pasó a ' . self::person( $plan['heir'] ) . ' y ya no tiene acceso a sus sitios' : '' ) . '. Revísalo en el escritorio de la red → Usuarios.', 500 );
		}
		return array( 'ok' => true, 'hecho' => 'Borré la cuenta de ' . self::person( $plan ) . ' de toda la red.' . ( 'reassign' === $plan['mode'] ? ' Su contenido pasó a ' . self::person( $plan['heir'] ) . '.' : '' ), 'nota' => 'No se puede deshacer.' );
	}

	private static function apply_spam( array $plan ) {
		$id    = (int) $plan['id'];
		$spam  = (bool) $plan['spam'];
		$entry = self::begin( array( 'kind' => 'spam', 'target' => $id, 'spam' => $spam ) );
		$done  = wp_update_user( array( 'ID' => $id, 'spam' => $spam ? '1' : '0' ) );
		if ( function_exists( 'clean_user_cache' ) ) {
			clean_user_cache( $id );
		}
		$user = get_user_by( 'id', $id );
		if ( is_wp_error( $done ) || ! $user || self::spammy( $user ) !== $spam ) {
			$same = $user && self::spammy( $user ) !== $spam;
			if ( $same ) {
				self::drop( $entry );
			}
			return self::failed( 'No pude cambiar la marca de spam de ' . self::person( $plan ), (bool) $same, 'revisa su cuenta' );
		}
		self::done( $entry );
		return array( 'ok' => true, 'change_id' => $entry, 'hecho' => $spam ? 'Marqué la cuenta de ' . self::person( $plan ) . ' como spam: ya no puede entrar.' : 'Le quité la marca de spam a ' . self::person( $plan ) . ': ya puede entrar otra vez.', 'nota' => 'Se puede deshacer con action undo y este change_id.' );
	}

	private static function apply_plugins( array $plan ) {
		$on    = (bool) $plan['activate'];
		$files = array_column( $plan['items'], 'file' );
		$entry = self::begin( array( 'kind' => 'plugins', 'activate' => $on, 'files' => $files, 'names' => array_column( $plan['items'], 'name' ) ) );
		$did   = array();
		foreach ( $plan['items'] as $item ) {
			$bad = self::toggle_plugin( (string) $item['file'], $on );
			if ( '' !== $bad ) {
				$back = true;
				foreach ( array_reverse( $did ) as $file ) {
					$back = '' === self::toggle_plugin( $file, ! $on ) && $back;
				}
				if ( $back ) {
					self::drop( $entry );
				}
				return self::failed( ( $on ? 'No pude activar «' : 'No pude desactivar «' ) . self::foreign( $item['name'] ) . '» para toda la red' . ( 'x' !== $bad ? ': ' . $bad : '' ), $back, 'revisa los complementos de la red' );
			}
			$did[] = (string) $item['file'];
		}
		self::done( $entry );
		return array( 'ok' => true, 'change_id' => $entry, 'hecho' => self::plugin_words( $plan, true ), 'nota' => 'Se puede deshacer con action undo y este change_id.' );
	}

	/** Activa o desactiva para toda la red; '' si quedó, o el motivo ('x' si no se sabe). */
	private static function toggle_plugin( $file, $on ) {
		self::load_admin( array( 'activate_plugin' => 'plugin.php' ) );
		ob_start();
		try {
			$res = $on ? activate_plugin( $file, '', true ) : deactivate_plugins( $file, false, true );
		} catch ( \Throwable $e ) {
			$res = new WP_Error( 'exception', $e->getMessage() );
		}
		ob_end_clean();
		if ( in_array( (string) $file, self::network_plugins(), true ) === (bool) $on ) {
			return '';
		}
		return is_wp_error( $res ) ? self::clip( wp_strip_all_tags( (string) $res->get_error_message() ), 160 ) : 'x';
	}

	private static function apply_themes( array $plan ) {
		$on    = (bool) $plan['enable'];
		$slugs = array_column( $plan['items'], 'slug' );
		$entry = self::begin( array( 'kind' => 'themes', 'enable' => $on, 'slugs' => $slugs, 'names' => array_column( $plan['items'], 'name' ) ) );
		$on ? WP_Theme::network_enable_theme( $slugs ) : WP_Theme::network_disable_theme( $slugs );
		$now  = self::allowed_themes();
		$good = true;
		foreach ( $slugs as $slug ) {
			$good = $good && isset( $now[ $slug ] ) === $on;
		}
		if ( ! $good ) {
			$on ? WP_Theme::network_disable_theme( $slugs ) : WP_Theme::network_enable_theme( $slugs );
			$now  = self::allowed_themes();
			$back = true;
			foreach ( $slugs as $slug ) {
				$back = $back && isset( $now[ $slug ] ) !== $on;
			}
			if ( $back ) {
				self::drop( $entry );
			}
			return self::failed( 'No pude guardar los temas de la red', $back, 'revisa los temas habilitados en la red' );
		}
		self::done( $entry );
		return array( 'ok' => true, 'change_id' => $entry, 'hecho' => self::theme_words( $plan, true ), 'nota' => 'Se puede deshacer con action undo y este change_id.' );
	}

	private static function apply_settings( array $plan ) {
		$fields = self::fields();
		$before = array();
		$after  = array();
		foreach ( $plan['changes'] as $key => $pair ) {
			$after[ $key ] = $pair[1];
			if ( 'mail' !== $fields[ $key ]['t'] ) {
				$before[ $fields[ $key ]['o'] ] = self::net( $fields[ $key ]['o'] );
			}
		}
		// Del correo sólo se anota si había otro esperando: el pedido lleva el código de su enlace, y ése no se guarda.
		$entry = self::begin( array( 'kind' => 'settings', 'before' => $before, 'after' => $after ) + ( isset( $after['admin_email'] ) ? array( 'waiting' => '' !== self::pending_email() ? 1 : 0 ) : array() ) );
		if ( isset( $after['admin_email'] ) ) {
			$before['new_admin_email']    = self::net( 'new_admin_email' );
			$before['network_admin_hash'] = self::net( 'network_admin_hash' );
		}
		$bad   = '';
		foreach ( $plan['changes'] as $key => $pair ) {
			$field = $fields[ $key ];
			if ( 'mail' === $field['t'] ) {
				$good = self::ask_email( (string) $pair[1] );
			} else {
				update_network_option( null, $field['o'], self::stored( $field, $pair[1] ) );
				$good = self::equal( $field, self::current( $key ), $pair[1] );
			}
			if ( ! $good ) {
				$bad = $key;
				break;
			}
		}
		if ( '' !== $bad ) {
			$back = true;
			foreach ( $before as $option => $copy ) {
				$back = self::net_back( $option, $copy ) && $back;
			}
			if ( $back ) {
				self::drop( $entry );
			}
			return self::failed( 'No pude guardar ' . $fields[ $bad ]['say'], $back, 'algún ajuste de la red quedó a medio cambiar' );
		}
		do_action( 'update_wpmu_options' );
		self::done( $entry );
		return array( 'ok' => true, 'change_id' => $entry, 'hecho' => 'Cambié en los ajustes de la red: ' . self::join( self::setting_words( $plan, false, true ) ) . '.', 'nota' => 'Se puede deshacer con action undo y este change_id.' );
	}

	/** El correo de administración de la red, con la confirmación del núcleo: queda pendiente hasta abrir el enlace. */
	private static function ask_email( $email ) {
		$old = self::net_get( 'new_admin_email', '' );
		update_network_option( null, 'new_admin_email', $email );
		// El núcleo manda el mensaje al guardar; si ese correo ya estaba guardado de antes, guardar no dispara nada.
		if ( 0 !== strcasecmp( self::pending_email(), $email ) && function_exists( 'update_network_option_new_admin_email' ) ) {
			update_network_option_new_admin_email( $old, $email );
		}
		return 0 === strcasecmp( self::pending_email(), $email );
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer.                                                           */
	/* ------------------------------------------------------------------ */

	protected static function undo_check( array $entry ) {
		$kind = (string) ( $entry['kind'] ?? '' );
		if ( ! isset( self::UNDO_OF[ $kind ] ) ) {
			return self::error( 'no_change', 'Ese cambio no dejó nada que deshacer.' );
		}
		if ( ! self::allowed( self::UNDO_OF[ $kind ] ) ) {
			return self::forbidden( 'Tu usuario no tiene el permiso que pide deshacer eso.' );
		}
		// Cada deshacer arma el mismo plan que el cambio directo al revés: con sus mismos «no».
		$of   = function ( $plan ) use ( $kind ) {
			return is_wp_error( $plan ) ? $plan : array_merge( $plan, array( 'kind' => $kind ) );
		};
		$late = self::error( 'changed_since', 'Después de ese cambio alguien volvió a cambiar lo mismo: no lo deshago para no borrar ese cambio.', 409 );
		switch ( $kind ) {
			case 'site_status':
				$site = get_site( (int) ( $entry['site'] ?? 0 ) );
				if ( ! $site ) {
					return self::error( 'gone', 'Ese sitio ya no existe en la red: no hay nada que deshacer.', 409 );
				}
				foreach ( (array) ( $entry['after'] ?? array() ) as $col => $value ) {
					if ( (int) ( $site->$col ?? -9 ) !== (int) $value ) {
						return $late;
					}
				}
				$set = array();
				foreach ( (array) ( $entry['before'] ?? array() ) as $col => $value ) {
					$set[ (string) array_search( $col, self::STATUS, true ) ] = 1 === (int) $value;
				}
				return $of( self::status_of( $site, $set ) );
			case 'super':
				$user = get_user_by( 'id', (int) ( $entry['target'] ?? 0 ) );
				if ( ! $user ) {
					return self::error( 'gone', 'Esa cuenta ya no existe: no hay nada que deshacer.', 409 );
				}
				if ( (bool) is_super_admin( (int) $user->ID ) !== ! empty( $entry['grant'] ) ) {
					return $late;
				}
				return $of( self::super_of( $user, empty( $entry['grant'] ) ) );
			case 'spam':
				$user = get_user_by( 'id', (int) ( $entry['target'] ?? 0 ) );
				if ( ! $user ) {
					return self::error( 'gone', 'Esa cuenta ya no existe: no hay nada que deshacer.', 409 );
				}
				if ( self::spammy( $user ) !== ! empty( $entry['spam'] ) ) {
					return $late;
				}
				return $of( self::spam_of( $user, empty( $entry['spam'] ) ) );
			case 'plugins':
				$on    = ! empty( $entry['activate'] );
				$net   = self::network_plugins();
				$items = array();
				foreach ( array_values( (array) ( $entry['files'] ?? array() ) ) as $i => $file ) {
					if ( in_array( (string) $file, $net, true ) !== $on ) {
						return $late;
					}
					$items[ (string) $file ] = array( 'file' => (string) $file, 'name' => (string) ( $entry['names'][ $i ] ?? $file ) );
				}
				return $of( self::plugins_of( $items, ! $on ) );
			case 'themes':
				$on    = ! empty( $entry['enable'] );
				$now   = self::allowed_themes();
				$items = array();
				foreach ( array_values( (array) ( $entry['slugs'] ?? array() ) ) as $i => $slug ) {
					if ( isset( $now[ $slug ] ) !== $on ) {
						return $late;
					}
					$items[ (string) $slug ] = (string) ( $entry['names'][ $i ] ?? $slug );
				}
				if ( ! $on && array_diff_key( $items, self::themes() ) ) {
					return self::error( 'gone', 'Un tema de ese cambio ya no está instalado: no lo puedo volver a habilitar.', 409 );
				}
				return $of( self::themes_of( $items, ! $on ) );
		}
		$fields  = self::fields();
		$changes = array();
		foreach ( (array) ( $entry['after'] ?? array() ) as $key => $value ) {
			if ( ! isset( $fields[ $key ] ) ) {
				return self::error( 'no_change', 'Ese cambio no dejó nada que deshacer.' );
			}
			$field = $fields[ $key ];
			$copy  = (array) ( $entry['before'][ $field['o'] ] ?? array() );
			if ( 'mail' === $field['t'] ) {
				if ( 0 === strcasecmp( (string) self::net_get( 'admin_email', '' ), (string) $value ) ) {
					return self::error( 'confirmed', 'Ese correo ya se confirmó desde su enlace y ya es el de administración de la red: no lo deshago. Si hay que regresarlo, pide el cambio al correo de antes.', 409 );
				}
				if ( 0 !== strcasecmp( self::pending_email(), (string) $value ) ) {
					return $late;
				}
				$changes[ $key ] = array( $value, '' );
				continue;
			}
			if ( ! self::equal( $field, self::current( $key ), $value ) ) {
				return $late;
			}
			$back = self::read_as( $field, ! empty( $copy['exists'] ) ? $copy['value'] : self::MISSING );
			if ( 'lang' === $field['t'] && is_wp_error( self::language( $back ) ) ) {
				return self::error( 'gone', 'El idioma de antes («' . self::clip( $back ) . '») ya no está instalado en la red: no lo puedo regresar.', 409 );
			}
			$changes[ $key ] = array( $value, $back );
		}
		return array( 'action' => 'settings_update', 'kind' => $kind, 'changes' => $changes, 'opens' => isset( $changes['registration'] ) && self::opens( $changes['registration'][0], $changes['registration'][1] ), 'waiting' => isset( $changes['admin_email'] ) && ! empty( $entry['waiting'] ) );
	}

	protected static function apply_undo( array $plan ) {
		$entry = $plan['entry'];
		switch ( $plan['kind'] ) {
			case 'site_status':
				$bad = self::write_status( (int) $plan['id'], (array) ( $entry['before'] ?? array() ) );
				return null === $bad ? array( 'ok' => true, 'hecho' => 'El sitio ' . self::place( $plan['address'], $plan['name'] ) . ' quedó como estaba antes de mi cambio.' ) : self::error( 'undo_failed', 'No pude regresar el sitio ' . self::place( $plan['address'], $plan['name'] ) . ' a como estaba. Revísalo en el escritorio de la red → Sitios.', 500 );
			case 'super':
				$done = $plan['grant'] ? grant_super_admin( (int) $plan['id'] ) : revoke_super_admin( (int) $plan['id'] );
				return $done && (bool) is_super_admin( (int) $plan['id'] ) === (bool) $plan['grant'] ? array( 'ok' => true, 'hecho' => $plan['grant'] ? self::person( $plan ) . ' vuelve a administrar la red.' : self::person( $plan ) . ' ya no administra la red, como antes de mi cambio.' ) : self::error( 'undo_failed', 'No pude dejar la administración de la red como estaba. Revísalo en el escritorio de la red → Usuarios.', 500 );
			case 'spam':
				wp_update_user( array( 'ID' => (int) $plan['id'], 'spam' => $plan['spam'] ? '1' : '0' ) );
				if ( function_exists( 'clean_user_cache' ) ) {
					clean_user_cache( (int) $plan['id'] );
				}
				$user = get_user_by( 'id', (int) $plan['id'] );
				return $user && self::spammy( $user ) === (bool) $plan['spam'] ? array( 'ok' => true, 'hecho' => 'La cuenta de ' . self::person( $plan ) . ' quedó como estaba antes de mi cambio.' ) : self::error( 'undo_failed', 'No pude regresar la cuenta de ' . self::person( $plan ) . ' a como estaba.', 500 );
			case 'plugins':
				foreach ( $plan['items'] as $item ) {
					if ( '' !== self::toggle_plugin( (string) $item['file'], (bool) $plan['activate'] ) ) {
						return self::error( 'undo_failed', 'No pude regresar «' . self::foreign( $item['name'] ) . '» a como estaba. Revísalo en el escritorio de la red → Plugins.', 500 );
					}
				}
				return array( 'ok' => true, 'hecho' => self::plugin_words( $plan, true ) );
			case 'themes':
				$slugs = array_column( $plan['items'], 'slug' );
				$plan['enable'] ? WP_Theme::network_enable_theme( $slugs ) : WP_Theme::network_disable_theme( $slugs );
				$now = self::allowed_themes();
				foreach ( $slugs as $slug ) {
					if ( isset( $now[ $slug ] ) !== (bool) $plan['enable'] ) {
						return self::error( 'undo_failed', 'No pude regresar los temas de la red a como estaban. Revísalo en el escritorio de la red → Temas.', 500 );
					}
				}
				return array( 'ok' => true, 'hecho' => self::theme_words( $plan, true ) );
		}
		$good = true;
		foreach ( (array) ( $entry['before'] ?? array() ) as $option => $copy ) {
			$good = self::net_back( (string) $option, (array) $copy ) && $good;
		}
		if ( isset( $plan['changes']['admin_email'] ) ) {
			// Como «Cancelar» en Ajustes de la red. Si antes esperaba otro correo, ese pedido no vuelve: la tarjeta lo dice.
			foreach ( array( 'network_admin_hash', 'new_admin_email' ) as $option ) {
				$good = self::net_back( $option, array( 'exists' => false ) ) && $good;
			}
		}
		if ( ! $good ) {
			return self::error( 'undo_failed', 'No pude regresar todos los ajustes de la red a como estaban. Revísalos en el escritorio de la red → Ajustes.', 500 );
		}
		do_action( 'update_wpmu_options' );
		return array( 'ok' => true, 'hecho' => 'Los ajustes de la red quedaron como estaban antes de mi cambio.' );
	}

	/* ------------------------------------------------------------------ */
	/* Las tarjetas.                                                        */
	/* ------------------------------------------------------------------ */

	public static function card( array $input ) {
		$plan = self::plan( $input );
		return is_wp_error( $plan ) ? null : self::card_of( $plan, false );
	}

	protected static function undo_card( array $plan ) {
		return self::card_of( $plan, true );
	}

	private static function card_of( array $plan, $undo ) {
		$base = array( 'undo' => ! $undo, 'ack' => false, 'details' => array() );
		$back = $undo ? ' (así estaba antes de mi cambio)' : '';
		switch ( $plan['action'] ) {
			case 'site_create':
				$who  = $plan['user'] ? 'Lo va a administrar ' . self::person( $plan['owner'] ) . ', que ya tiene cuenta: le llega el correo de bienvenida del sitio.' : 'Lo va a administrar una cuenta nueva, con el correo ' . $plan['email'] . ' y el usuario «' . $plan['login'] . '»: WordPress le manda un correo para que elija su contraseña y otro de bienvenida.';
				$lang = null === $plan['lang'] ? '' : ' Su idioma: ' . ( '' === $plan['lang'] ? 'inglés' : $plan['lang'] ) . '.';
				return array( 'text' => 'Voy a crear un sitio nuevo en tu red: ' . self::place( $plan['address'], $plan['title'] ) . '. ' . $who . $lang, 'undo' => false, 'final' => 'Crear un sitio no se deshace solo: para quitarlo hay que borrarlo.', 'ack' => true, 'ack_label' => 'Sí, crea el sitio y que ' . ( $plan['user'] ? self::person( $plan['owner'] ) : $plan['email'] ) . ' lo administre.', 'details' => $plan['user'] ? array( array( 'Lo va a administrar', self::foreign( $plan['owner']['name'] ) ), array( 'Usuario', self::to_person() ? (string) $plan['owner']['login'] : (string) $plan['owner']['handle'] ), array( 'Correo', self::email_for_person( $plan['owner']['email'] ) ) ) : array() );
			case 'site_status':
				return array_merge( $base, array( 'text' => 'Voy a cambiar el sitio ' . self::place( $plan['address'], $plan['name'] ) . ' de tu red: ' . self::join( self::status_words( $plan, false ) ) . $back . '.', 'details' => self::site_details( $plan ) ) );
			case 'site_delete':
				$has  = array();
				$has[] = self::how_many( (int) $plan['posts'], 'entrada', 'entradas' );
				$has[] = self::how_many( (int) $plan['pages'], 'página', 'páginas' );
				$text = 'Voy a borrar de tu red el sitio ' . self::place( $plan['address'], $plan['name'] ) . ': se borra TODO lo suyo: su contenido (tiene ' . self::join( $has ) . '), sus archivos subidos y sus ajustes. Las cuentas de sus usuarios (' . self::how_many( (int) $plan['users'], 'persona', 'personas' ) . ') no se borran: siguen en la red. Antes conviene tener un respaldo reciente de ese sitio.';
				return array( 'text' => $text, 'undo' => false, 'final' => 'Borrar un sitio no se puede deshacer.', 'ack' => true, 'ack_label' => 'Sí, entiendo que el sitio ' . self::place( $plan['address'], $plan['name'] ) . ' se borra para siempre.', 'details' => self::site_details( $plan ) );
			case 'user_super':
				$mail = Digitalisimo_AI_Users::masked_email( $plan['email'], self::as_user( $plan ) );
				$text = $plan['grant']
					? 'Voy a hacer a ' . self::person( $plan, '' !== $mail ? ' y su correo, ' . $mail : '' ) . ' administrador de toda la red: va a poder hacer todo en todos los sitios, también crear y borrar sitios, cuentas, complementos y temas.'
					: 'Voy a quitarle a ' . self::person( $plan ) . ' la administración de la red: conserva su cuenta y el papel que tenga en cada sitio, pero ya no maneja la red.';
				return array( 'text' => $text . $back, 'undo' => ! $undo, 'ack' => true, 'ack_label' => $plan['grant'] ? 'Sí, que ' . self::person( $plan, '' !== $mail ? ' y su correo, ' . ( self::to_person() ? self::email_for_person( $plan['email'] ) : $mail ) : '' ) . ' administre toda la red.' : 'Sí, quítale a ' . self::person( $plan ) . ' la administración de la red.', 'details' => self::user_details( $plan ) );
			case 'user_delete':
				$sites = array_column( $plan['sites'], 'place' );
				$where = $sites ? 'Está en ' . self::how_many( count( $sites ), 'sitio', 'sitios' ) . ': ' . self::some( $sites, 8, false ) : 'No está en ningún sitio';
				$what  = ! $plan['count'] ? ', y no tiene contenido propio.' : ', y tiene ' . self::how_many( (int) $plan['count'], 'contenido', 'contenidos' ) . ' a su nombre: ' . ( 'reassign' === $plan['mode'] ? 'pasan a ' . self::person( $plan['heir'] ) . ' en cada sitio.' : 'se borran con la cuenta (las entradas y las páginas van a la papelera de su sitio).' );
				return array( 'text' => 'Voy a borrar la cuenta de ' . self::person( $plan ) . ' de toda la red: ya no va a poder entrar a ningún sitio. ' . $where . $what, 'undo' => false, 'final' => 'Borrar una cuenta no se puede deshacer.', 'ack' => true, 'ack_label' => 'Sí, entiendo que la cuenta de ' . self::person( $plan ) . ' se borra para siempre.', 'details' => array_merge( self::user_details( $plan ), array_map( function ( $site ) { return array( 'Sitio', $site['place'] . ': ' . self::how_many( (int) $site['count'], 'contenido', 'contenidos' ) ); }, $plan['sites'] ) ) );
			case 'user_spam':
				return array_merge( $base, array( 'text' => ( $plan['spam'] ? 'Voy a marcar la cuenta de ' . self::person( $plan ) . ' como spam en la red: ya no va a poder entrar a ningún sitio. Su contenido no se borra.' : 'Voy a quitarle la marca de spam a la cuenta de ' . self::person( $plan ) . ': va a poder entrar otra vez.' ) . $back, 'details' => self::user_details( $plan ) ) );
			case 'plugin_network':
				return array_merge( $base, array( 'text' => self::plugin_words( $plan, false ) . $back ) );
			case 'theme_network':
				return array_merge( $base, array( 'text' => self::theme_words( $plan, false ) . $back ) );
		}
		$fields  = self::fields();
		$details = array();
		foreach ( $plan['changes'] as $key => $pair ) {
			if ( 'long' === $fields[ $key ]['t'] ) {
				$details[] = array( self::ucfirst( $fields[ $key ]['say'] ), (string) $pair[1] );
			} elseif ( in_array( $fields[ $key ]['t'], array( 'mail', 'email' ), true ) ) {
				// Los de hoy, completos sólo donde los ve la persona; el nuevo es el que se pidió en esta llamada.
				$details[] = array( self::ucfirst( $fields[ $key ]['say'] ) . ' (hoy)', self::email_for_person( 'mail' === $fields[ $key ]['t'] ? self::net_get( 'admin_email', '' ) : $pair[0] ) );
				$details[] = array( self::ucfirst( $fields[ $key ]['say'] ) . ( 'mail' === $fields[ $key ]['t'] && $undo ? ' (el que se cancela)' : ( $undo ? ' (al que vuelve)' : ' (nuevo)' ) ), $undo ? self::email_for_person( 'mail' === $fields[ $key ]['t'] ? $pair[0] : $pair[1] ) : (string) $pair[1] );
			}
		}
		$card = array_merge( $base, array( 'text' => ( $undo ? 'Voy a regresar los ajustes de la red a como estaban antes de mi cambio: ' : 'Voy a cambiar en los ajustes de la red: ' ) . self::join( self::setting_words( $plan, $undo ) ) . '.', 'details' => $details ) );
		foreach ( $plan['changes'] as $key => $pair ) {
			if ( in_array( $fields[ $key ]['t'], array( 'words', 'domains', 'exts' ), true ) && count( (array) $pair[1] ) > 12 ) {
				$card['details'][] = array( self::ucfirst( $fields[ $key ]['say'] ) . ' (la lista completa)', implode( ', ', (array) $pair[1] ) );
			}
		}
		if ( ! empty( $plan['opens'] ) ) {
			$card['ack']       = true;
			$card['ack_label'] = 'Sí, entiendo que con esto gente que no conozco puede registrarse en mi red.';
		} elseif ( ! $undo && isset( $plan['changes']['admin_email'] ) ) {
			// Manda un mensaje al correo que diga quien llama: por el MCP externo va en dos pasos.
			$card['ack']       = true;
			$card['ack_label'] = 'Sí, manda el mensaje de confirmación a ' . $plan['changes']['admin_email'][1] . '.';
		}
		return $card;
	}

	/** Con qué reconocer sin duda el sitio del que habla la tarjeta. */
	private static function site_details( array $plan ) {
		$rows = array( array( 'Dirección', (string) $plan['address'] ), array( 'Sitio', self::foreign( $plan['name'], 200 ) ), array( 'Número de sitio', (string) (int) $plan['id'] ) );
		if ( '' !== (string) ( $plan['registered'] ?? '' ) ) {
			$rows[] = array( 'Creado', (string) $plan['registered'] );
		}
		return $rows;
	}

	/** Con qué reconocer sin duda la cuenta de la que habla la tarjeta. */
	private static function user_details( array $plan ) {
		$rows = array( array( 'Nombre', self::foreign( $plan['name'], 200 ) ), array( 'Usuario', self::to_person() ? (string) $plan['login'] : (string) $plan['handle'] ), array( 'Correo', self::email_for_person( $plan['email'] ) ) );
		if ( '' !== (string) ( $plan['registered'] ?? '' ) ) {
			$rows[] = array( 'Cuenta creada', (string) $plan['registered'] );
		}
		return $rows;
	}

	/** Qué pasa con el sitio, estado por estado («queda archivado: deja de verse…»). */
	private static function status_words( array $plan, $done ) {
		$says = array(
			'archived' => array( 'queda archivado: deja de verse para sus visitantes y sus usuarios no pueden entrar, sin borrar nada', 'deja de estar archivado: vuelve a verse y sus usuarios pueden entrar' ),
			'deleted'  => array( 'queda desactivado: deja de verse para sus visitantes y sus usuarios no pueden entrar, sin borrar nada', 'se reactiva: vuelve a verse y sus usuarios pueden entrar' ),
			'spam'     => array( 'queda marcado como spam: deja de verse para todos', 'deja de estar marcado como spam: vuelve a verse' ),
			'public'   => array( 'vuelve a dejar que los buscadores lo muestren', 'les pide a los buscadores que no lo muestren' ),
			'mature'   => array( 'queda marcado como contenido para adultos', 'deja de estar marcado como contenido para adultos' ),
		);
		$out = array();
		foreach ( $plan['changes'] as $col => $pair ) {
			$out[] = $says[ $col ][ 1 === (int) $pair[1] ? 0 : 1 ];
		}
		return $out;
	}

	private static function plugin_words( array $plan, $done ) {
		$names = self::some( array_column( $plan['items'], 'name' ), self::BATCH );
		$one   = 1 === count( $plan['items'] );
		if ( $done ) {
			return ( $plan['activate'] ? 'Activé ' : 'Desactivé ' ) . $names . ' para toda la red.';
		}
		return $plan['activate']
			? 'Voy a activar ' . $names . ' para toda la red: ' . ( $one ? 'queda activo' : 'quedan activos' ) . ' en todos los sitios a la vez, y los administradores de cada sitio no ' . ( $one ? 'lo' : 'los' ) . ' pueden apagar.'
			: 'Voy a desactivar ' . $names . ' para toda la red: ' . ( $one ? 'deja' : 'dejan' ) . ' de funcionar en todos los sitios a la vez (menos en los que ' . ( $one ? 'lo' : 'los' ) . ' tengan activado por su cuenta). No se borra nada.';
	}

	private static function theme_words( array $plan, $done ) {
		$names = self::some( array_column( $plan['items'], 'name' ), self::BATCH );
		$one   = 1 === count( $plan['items'] );
		if ( $done ) {
			return ( $plan['enable'] ? 'Habilité ' : 'Deshabilité ' ) . $names . ' en la red.';
		}
		if ( $plan['enable'] ) {
			return 'Voy a habilitar ' . ( $one ? 'el tema ' : 'los temas ' ) . $names . ' en la red: los administradores de cada sitio ya ' . ( $one ? 'lo' : 'los' ) . ' van a poder elegir. Ningún sitio cambia de tema solo.';
		}
		$text = 'Voy a deshabilitar ' . ( $one ? 'el tema ' : 'los temas ' ) . $names . ' en la red: ya no se ' . ( $one ? 'puede' : 'pueden' ) . ' elegir en los sitios.';
		foreach ( $plan['items'] as $item ) {
			if ( $item['used'] > 0 ) {
				$text .= ' «' . self::foreign( $item['name'] ) . '» lo ' . ( 1 === $item['used'] ? 'usa ' : 'usan ' ) . self::how_many( (int) $item['used'], 'sitio', 'sitios' ) . ': ' . ( 1 === $item['used'] ? 'sigue' : 'siguen' ) . ' con él, pero si ' . ( 1 === $item['used'] ? 'cambia' : 'cambian' ) . ' de tema ya no lo ' . ( 1 === $item['used'] ? 'puede' : 'pueden' ) . ' volver a elegir.';
			} elseif ( $item['used'] < 0 ) {
				$text .= ' Tu red tiene demasiados sitios para contar cuántos usan «' . self::foreign( $item['name'] ) . '»: los que lo usen siguen con él.';
			}
			if ( ! empty( $item['main'] ) ) {
				$text .= ' ¡Ojo! «' . self::foreign( $item['name'] ) . '» es el tema del sitio principal de la red.';
			}
		}
		return $text;
	}

	/**
	 * Cada ajuste de la red que cambia, en llano: de qué a qué. Los correos guardados van completos en
	 * la tarjeta que ve la persona y tapados en lo que vuelve al modelo; el que se pidió en esta misma llamada va completo
	 * en la tarjeta y tapado en el resultado (`$done`).
	 */
	private static function setting_words( array $plan, $undo = false, $done = false ) {
		$changes = $plan['changes'];
		$veil    = array( 'Digitalisimo_AI_Users', 'shown_email' );
		$given   = function ( $email ) use ( $veil, $undo, $done ) {
			return $undo || $done ? $veil( $email ) : self::clip( (string) $email, 160 );
		};
		$fields = self::fields();
		$out    = array();
		foreach ( $changes as $key => $pair ) {
			$field = $fields[ $key ];
			$say   = $field['say'];
			switch ( $field['t'] ) {
				case 'bool':
				case 'menu':
					$out[] = $pair[1] ? $field['yes'] : $field['no'];
					break;
				case 'enum':
					$out[] = $say . ': de «' . $field['values'][ $pair[0] ] . '» a «' . $field['values'][ $pair[1] ] . '»';
					break;
				case 'int':
					$out[] = $say . ': de ' . $pair[0] . ' a ' . $pair[1] . ' ' . $field['unit'];
					break;
				case 'words':
				case 'domains':
				case 'exts':
					$add   = array_values( array_diff( (array) $pair[1], (array) $pair[0] ) );
					$del   = array_values( array_diff( (array) $pair[0], (array) $pair[1] ) );
					$parts = array();
					if ( $add ) {
						$parts[] = 'agrego ' . self::some( $add, 12 );
					}
					if ( $del ) {
						$parts[] = 'quito ' . self::some( $del, 12 );
					}
					$out[] = $say . ': ' . ( $parts ? self::join( $parts ) : 'cambia el orden' ) . ( ! $pair[1] && 'domains' === $field['t'] ? ' (la lista queda vacía: ' . $field['empty'] . ')' : '' );
					break;
				case 'long':
					$out[] = $say . ( '' === (string) $pair[1] ? ': queda vacío' : ' (el texto ' . ( $undo ? 'de antes' : 'nuevo' ) . ' va completo en los detalles)' );
					break;
				case 'mail':
					$out[] = $undo ? 'cancelo el cambio del correo de administración de la red a ' . $veil( $pair[0] ) . ' que estaba pendiente de confirmar' . ( empty( $plan['waiting'] ) ? '' : ' (el otro correo que esperaba antes no vuelve a quedar pendiente: si lo quieres, hay que pedirlo otra vez)' ) : $say . ' pasa a ' . $given( $pair[1] ) . ': WordPress manda un mensaje a ese correo y el cambio se hace hasta que alguien abra su enlace; mientras tanto sigue el de ahora';
					break;
				case 'email':
					$out[] = $say . ': de ' . ( '' === (string) $pair[0] ? 'ninguno' : $veil( $pair[0] ) ) . ' a ' . ( '' === (string) $pair[1] ? 'ninguno' : $given( $pair[1] ) );
					break;
				case 'lang':
					$out[] = $say . ': de «' . ( '' === (string) $pair[0] ? 'inglés' : $pair[0] ) . '» a «' . ( '' === (string) $pair[1] ? 'inglés' : $pair[1] ) . '»';
					break;
				default:
					$out[] = $say . ': de «' . self::foreign( $pair[0], 120 ) . '» a «' . ( $undo || $done ? self::foreign( $pair[1], 120 ) : self::clip( (string) $pair[1], 120 ) ) . '»';
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Los ajustes de la red: la tabla cerrada.                            */
	/* ------------------------------------------------------------------ */

	/** clave => o (opción de la red), t (tipo), say (cómo se dice) y lo propio de cada tipo. */
	private static function fields() {
		return array(
			'network_name'              => array( 'o' => 'site_name', 't' => 'text', 'say' => 'el nombre de la red', 'd' => '' ),
			'admin_email'               => array( 'o' => 'new_admin_email', 't' => 'mail', 'say' => 'el correo de administración de la red', 'd' => '' ),
			'registration'              => array( 'o' => 'registration', 't' => 'enum', 'say' => 'quién puede registrarse en la red', 'd' => 'none', 'values' => array( 'none' => 'nadie', 'user' => 'cualquiera puede crear una cuenta', 'blog' => 'quien ya tiene cuenta puede crear sitios', 'all' => 'cualquiera puede crear una cuenta y un sitio' ) ),
			'registration_notification' => array( 'o' => 'registrationnotification', 't' => 'bool', 'on' => 'yes', 'off' => 'no', 'd' => 'no', 'say' => 'el aviso de registros', 'yes' => 'WordPress le avisa por correo a quien administra la red cada vez que alguien registra un sitio o una cuenta', 'no' => 'WordPress deja de avisar por correo de cada sitio o cuenta que se registra' ),
			'admins_add_users'          => array( 'o' => 'add_new_users', 't' => 'bool', 'on' => 1, 'off' => 0, 'd' => 0, 'say' => 'añadir usuarios desde cada sitio', 'yes' => 'los administradores de cada sitio pueden crear cuentas nuevas desde su escritorio', 'no' => 'los administradores de cada sitio ya no pueden crear cuentas nuevas (sólo quien administra la red)' ),
			'plugins_menu'              => array( 'o' => 'menu_items', 't' => 'menu', 'd' => array(), 'say' => 'el menú de complementos', 'yes' => 'los administradores de cada sitio ven el menú de complementos y pueden prender y apagar los instalados', 'no' => 'los administradores de cada sitio dejan de ver el menú de complementos' ),
			'banned_names'              => array( 'o' => 'illegal_names', 't' => 'words', 'd' => array(), 'say' => 'los nombres que nadie puede usar para su cuenta o su sitio' ),
			'allowed_email_domains'     => array( 'o' => 'limited_email_domains', 't' => 'domains', 'd' => array(), 'say' => 'los dominios de correo con los que se puede registrar alguien', 'empty' => 'se admite cualquier correo' ),
			'blocked_email_domains'     => array( 'o' => 'banned_email_domains', 't' => 'domains', 'd' => array(), 'say' => 'los dominios de correo que no se pueden registrar', 'empty' => 'no se bloquea ninguno' ),
			'welcome_email'             => array( 'o' => 'welcome_email', 't' => 'long', 'd' => '', 'say' => 'el correo de bienvenida de un sitio nuevo' ),
			'welcome_user_email'        => array( 'o' => 'welcome_user_email', 't' => 'long', 'd' => '', 'say' => 'el correo de bienvenida de una cuenta nueva' ),
			'first_post'                => array( 'o' => 'first_post', 't' => 'long', 'd' => '', 'say' => 'la primera entrada de cada sitio nuevo' ),
			'first_page'                => array( 'o' => 'first_page', 't' => 'long', 'd' => '', 'say' => 'la primera página de cada sitio nuevo' ),
			'first_comment'             => array( 'o' => 'first_comment', 't' => 'long', 'd' => '', 'say' => 'el primer comentario de cada sitio nuevo' ),
			'first_comment_author'      => array( 'o' => 'first_comment_author', 't' => 'text', 'd' => '', 'say' => 'quién firma el primer comentario' ),
			'first_comment_email'       => array( 'o' => 'first_comment_email', 't' => 'email', 'd' => '', 'say' => 'el correo de quien firma el primer comentario' ),
			'first_comment_url'         => array( 'o' => 'first_comment_url', 't' => 'url', 'd' => '', 'say' => 'la dirección web de quien firma el primer comentario' ),
			'upload_space_check'        => array( 'o' => 'upload_space_check_disabled', 't' => 'bool', 'on' => 0, 'off' => 1, 'd' => 1, 'say' => 'el límite de espacio', 'yes' => 'cada sitio tiene un tope de espacio para sus archivos', 'no' => 'los sitios dejan de tener tope de espacio para sus archivos' ),
			'upload_space_mb'           => array( 'o' => 'blog_upload_space', 't' => 'int', 'd' => 100, 'min' => 1, 'max' => 10000000, 'unit' => 'MB', 'say' => 'el espacio para archivos de cada sitio' ),
			'upload_file_types'         => array( 'o' => 'upload_filetypes', 't' => 'exts', 'd' => array(), 'say' => 'los tipos de archivo que se pueden subir' ),
			'max_upload_kb'             => array( 'o' => 'fileupload_maxk', 't' => 'int', 'd' => 1500, 'min' => 1, 'max' => 100000000, 'unit' => 'KB', 'say' => 'el tamaño máximo de cada archivo que se sube' ),
			'default_language'          => array( 'o' => 'WPLANG', 't' => 'lang', 'd' => '', 'say' => 'el idioma de los sitios nuevos' ),
		);
	}

	private static function field_help( array $field ) {
		switch ( $field['t'] ) {
			case 'bool':
			case 'menu':
				return $field['say'] . ': true o false';
			case 'enum':
				$says = array();
				foreach ( $field['values'] as $value => $word ) {
					$says[] = $value . ' (' . $word . ')';
				}
				return $field['say'] . ': ' . implode( ', ', $says );
			case 'int':
				return $field['say'] . ': un número, en ' . $field['unit'];
			case 'words':
			case 'domains':
			case 'exts':
				return $field['say'] . ': la lista completa como debe quedar';
			case 'mail':
				return $field['say'] . ': un correo; queda pendiente hasta abrir el enlace del mensaje de confirmación';
			case 'lang':
				return $field['say'] . ': un idioma instalado (' . implode( ', ', array_merge( array( 'en_US' ), self::languages() ) ) . ')';
		}
		return $field['say'] . ': texto';
	}

	/** El valor de hoy de un ajuste, ya en la forma en que se compara. */
	private static function current( $key ) {
		$field = self::fields()[ $key ];
		if ( 'mail' === $field['t'] ) {
			return (string) self::net_get( 'admin_email', '' );
		}
		return self::read_as( $field, self::net_get( $field['o'], self::MISSING ) );
	}

	/** Un valor guardado (o self::MISSING) en la forma en que se compara. */
	private static function read_as( array $field, $raw ) {
		if ( self::MISSING === $raw ) {
			$raw = $field['d'];
		}
		switch ( $field['t'] ) {
			case 'bool':
				return (string) $raw === (string) $field['on'];
			case 'menu':
				return is_array( $raw ) && ! empty( $raw['plugins'] );
			case 'int':
				return (int) $raw;
			case 'words':
			case 'domains':
				return array_values( array_filter( array_map( 'strval', is_array( $raw ) ? $raw : preg_split( '/\s+/', (string) $raw ) ), 'strlen' ) );
			case 'exts':
				return array_values( array_filter( is_array( $raw ) ? array_map( 'strval', $raw ) : preg_split( '/\s+/', (string) $raw ), 'strlen' ) );
			case 'enum':
				return isset( $field['values'][ (string) $raw ] ) ? (string) $raw : (string) $field['d'];
		}
		return is_scalar( $raw ) ? (string) $raw : '';
	}

	/** Lo pedido para un ajuste, validado y en la forma en que se compara; o el error que dice qué sirve. */
	private static function wanted( $key, $value ) {
		$field = self::fields()[ $key ];
		$list  = function ( $value ) {
			$items = is_array( $value ) ? $value : preg_split( '/[\s,;]+/', is_scalar( $value ) ? (string) $value : '' );
			return array_values( array_unique( array_filter( array_map( function ( $item ) { return is_scalar( $item ) ? trim( (string) $item ) : ''; }, (array) $items ), 'strlen' ) ) );
		};
		switch ( $field['t'] ) {
			case 'bool':
			case 'menu':
				$yes = self::yes_no( $value );
				return null === $yes ? self::error( 'value', $key . ' sólo admite true o false.' ) : $yes;
			case 'enum':
				return self::one_of( $value, array_keys( $field['values'] ), $key );
			case 'int':
				if ( ! is_scalar( $value ) || ! preg_match( '/^\d+$/', trim( (string) $value ) ) || (int) $value < $field['min'] || (int) $value > $field['max'] ) {
					return self::error( 'value', $key . ' es un número entero de ' . $field['min'] . ' en adelante, en ' . $field['unit'] . '.' );
				}
				return (int) $value;
			case 'words':
				$items = $list( $value );
				foreach ( $items as $item ) {
					if ( strlen( $item ) > 60 || preg_match( '/[<>"\']/', $item ) ) {
						return self::error( 'value', '«' . self::clip( $item ) . '» no sirve para ' . $key . ': son palabras sueltas.' );
					}
				}
				return $items;
			case 'domains':
				$items = array_map( 'strtolower', $list( $value ) );
				foreach ( $items as $item ) {
					if ( preg_match( '/(--|\.\.)/', $item ) || ! preg_match( '/^[a-z0-9.-]+\.[a-z0-9-]+$/', $item ) ) {
						return self::error( 'value', '«' . self::clip( $item ) . '» no es un dominio de correo (como ejemplo.com, sin arroba).' );
					}
				}
				return $items;
			case 'exts':
				$items = array_map( 'strtolower', $list( $value ) );
				foreach ( $items as $item ) {
					if ( ! preg_match( '/^[a-z0-9]{1,10}$/', $item ) ) {
						return self::error( 'value', '«' . self::clip( $item ) . '» no es un tipo de archivo: van sólo las letras de la extensión (jpg, pdf…), sin punto.' );
					}
				}
				if ( ! $items ) {
					return self::error( 'value', $key . ' no puede quedar vacío: nadie podría subir archivos.' );
				}
				return $items;
			case 'mail':
			case 'email':
				$mail = is_scalar( $value ) ? sanitize_email( (string) $value ) : '';
				if ( '' === $mail && 'email' === $field['t'] && is_scalar( $value ) && '' === trim( (string) $value ) ) {
					return '';
				}
				return '' !== $mail && is_email( $mail ) ? $mail : self::error( 'value', $key . ' pide un correo válido.' );
			case 'url':
				$url = is_scalar( $value ) ? trim( (string) $value ) : '';
				if ( '' !== $url && ! preg_match( '#^https?://[^\s<>"\']+$#i', $url ) ) {
					return self::error( 'value', $key . ' pide una dirección web completa (con https://) o vacío.' );
				}
				return $url;
			case 'lang':
				return self::language( $value );
			case 'long':
				if ( ! is_scalar( $value ) || strlen( (string) $value ) > self::MAX_TEXT ) {
					return self::error( 'value', $key . ' es un texto de hasta ' . self::MAX_TEXT . ' caracteres.' );
				}
				return str_replace( "\r\n", "\n", (string) $value );
		}
		$text = self::clean( $value, 200 );
		return '' === $text && 'network_name' === $key ? self::error( 'value', 'El nombre de la red no puede quedar vacío.' ) : $text;
	}

	/** Lo que se guarda en la opción para ese valor. */
	private static function stored( array $field, $value ) {
		switch ( $field['t'] ) {
			case 'bool':
				return $value ? $field['on'] : $field['off'];
			case 'menu':
				return $value ? array( 'plugins' => '1' ) : array();
			case 'words':
			case 'domains':
				return $value ? array_values( (array) $value ) : '';
			case 'exts':
				return implode( ' ', (array) $value );
		}
		return $value;
	}

	private static function equal( array $field, $a, $b ) {
		if ( in_array( $field['t'], array( 'words', 'domains', 'exts' ), true ) ) {
			$a = array_values( (array) $a );
			$b = array_values( (array) $b );
			sort( $a );
			sort( $b );
			return $a === $b;
		}
		if ( in_array( $field['t'], array( 'mail', 'email' ), true ) ) {
			return 0 === strcasecmp( (string) $a, (string) $b );
		}
		return 'long' === $field['t'] ? str_replace( "\r\n", "\n", (string) $a ) === (string) $b : $a === $b;
	}

	/** ¿Ese cambio del registro deja entrar a alguien que antes no podía? */
	private static function opens( $from, $to ) {
		$allow = array( 'none' => array(), 'user' => array( 'u' ), 'blog' => array( 'b' ), 'all' => array( 'u', 'b' ) );
		return (bool) array_diff( $allow[ $to ] ?? array(), $allow[ $from ] ?? array() );
	}

	/** El correo de administración de la red que espera confirmación, o ''. */
	private static function pending_email() {
		$hash = self::net_get( 'network_admin_hash', array() );
		return is_array( $hash ) && is_string( $hash['newemail'] ?? null ) ? $hash['newemail'] : '';
	}

	/** Un idioma instalado ('' es inglés), o el error con los que hay. */
	private static function language( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $value || 'en_US' === $value ) {
			return '';
		}
		foreach ( self::languages() as $lang ) {
			if ( 0 === strcasecmp( $lang, $value ) ) {
				return $lang;
			}
		}
		return self::error( 'value', 'El idioma «' . self::clip( $value ) . '» no está instalado en la red. Hay: ' . self::join( array_merge( array( 'en_US' ), self::languages() ) ) . '. Uno nuevo se instala primero desde los ajustes del sitio.' );
	}

	private static function languages() {
		return function_exists( 'get_available_languages' ) ? array_values( array_map( 'strval', (array) get_available_languages() ) ) : array();
	}

	/* ------------------------------------------------------------------ */
	/* Ayudas: la red, sus sitios, su gente, sus complementos y temas.     */
	/* ------------------------------------------------------------------ */

	private static function setting( $code, $message ) {
		return new WP_Error( self::ERR . $code, $message, array( 'status' => 403, 'digitalisimo_setting' => true ) );
	}

	/** El valor de un ajuste de la red (lo que hay debajo de get_site_option()). */
	private static function net_get( $option, $default = false ) {
		return get_network_option( null, $option, $default );
	}

	/** El valor exacto guardado en la red y si existía. */
	private static function net( $option ) {
		$value = self::net_get( $option, self::MISSING );
		return self::MISSING === $value ? array( 'exists' => false, 'value' => null ) : array( 'exists' => true, 'value' => $value );
	}

	/** Regresa un ajuste de la red a su copia (lo borra si no existía); true si quedó así. */
	private static function net_back( $option, array $before ) {
		if ( empty( $before['exists'] ) ) {
			delete_network_option( null, $option );
			return false === self::net( $option )['exists'];
		}
		// Regresar un correo que ya estaba pendiente no le manda otra vez su mensaje de confirmación.
		$mail = 'new_admin_email' === $option && function_exists( 'remove_action' ) && function_exists( 'has_action' ) && false !== has_action( 'update_site_option_new_admin_email', 'update_network_option_new_admin_email' );
		if ( $mail ) {
			remove_action( 'update_site_option_new_admin_email', 'update_network_option_new_admin_email', 10 );
		}
		update_network_option( null, $option, $before['value'] );
		if ( $mail ) {
			add_action( 'update_site_option_new_admin_email', 'update_network_option_new_admin_email', 10, 2 );
		}
		return self::same( self::net( $option )['value'], $before['value'] );
	}

	private static function network_id() {
		return function_exists( 'get_current_network_id' ) ? (int) get_current_network_id() : 1;
	}

	private static function main_id() {
		return function_exists( 'get_main_site_id' ) ? (int) get_main_site_id() : 1;
	}

	private static function is_main( $id ) {
		return function_exists( 'is_main_site' ) ? (bool) is_main_site( (int) $id ) : (int) $id === self::main_id();
	}

	private static function subdomains() {
		return function_exists( 'is_subdomain_install' ) && is_subdomain_install();
	}

	private static function address( $site ) {
		return rtrim( (string) $site->domain . (string) $site->path, '/' );
	}

	private static function site_title( $id ) {
		$title = function_exists( 'get_blog_option' ) ? trim( wp_strip_all_tags( (string) get_blog_option( (int) $id, 'blogname' ) ) ) : '';
		return '' !== $title ? html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) : 'Sin nombre';
	}

	private static function site_users( $id ) {
		if ( ! function_exists( 'count_users' ) ) {
			return 0;
		}
		$count = count_users( 'time', (int) $id );
		return (int) ( $count['total_users'] ?? 0 );
	}

	private static function site_counts( $id ) {
		$out = array( 'posts' => 0, 'pages' => 0 );
		if ( ! function_exists( 'switch_to_blog' ) || ! function_exists( 'wp_count_posts' ) ) {
			return $out;
		}
		switch_to_blog( (int) $id );
		foreach ( array( 'post' => 'posts', 'page' => 'pages' ) as $type => $key ) {
			$count = wp_count_posts( $type );
			foreach ( array( 'publish', 'draft', 'pending', 'private', 'future' ) as $status ) {
				$out[ $key ] += (int) ( $count->$status ?? 0 );
			}
		}
		restore_current_blog();
		return $out;
	}

	private static function state_words( $site ) {
		$says = array();
		if ( 1 === (int) ( $site->deleted ?? 0 ) ) {
			$says[] = 'desactivado';
		}
		if ( 1 === (int) ( $site->archived ?? 0 ) ) {
			$says[] = 'archivado';
		}
		if ( 1 === (int) ( $site->spam ?? 0 ) ) {
			$says[] = 'spam';
		}
		if ( ! $says ) {
			$says[] = 1 === (int) ( $site->public ?? 1 ) ? 'público' : 'activo, pero pide a los buscadores que no lo muestren';
		}
		if ( 1 === (int) ( $site->mature ?? 0 ) ) {
			$says[] = 'para adultos';
		}
		return implode( ', ', $says );
	}

	/** Un sitio para una frase: su dirección, que es sólo suya, y entre paréntesis el nombre que le puso alguien. */
	private static function place( $address, $name, $state = '' ) {
		return self::clip( (string) $address, 120 ) . ' («' . self::foreign( $name ) . '»' . ( '' !== $state ? ', ' . $state : '' ) . ')';
	}

	/**
	 * Una persona para una frase, con su usuario: el nombre se lo pone ella y puede repetirse. En la tarjeta que ve la
	 * persona, también su correo, todo completo (Digitalisimo_AI_Users::person()). @param array|object $who
	 */
	private static function person( $who, $more = '' ) {
		$user = is_object( $who ) ? $who : self::as_user( $who );
		if ( Digitalisimo_AI_Users::is_full() ) {
			return Digitalisimo_AI_Users::person( $user, '«', '»' );
		}
		return '«' . self::foreign( $user->display_name ?? '', 60, $user ) . '» (su usuario es ' . self::clip( Digitalisimo_AI_Users::handle( $user ), 60 ) . $more . ')';
	}

	/** Lo que un plan guardó de una cuenta (who()), como la cuenta: sirve también cuando ya se borró. */
	private static function as_user( array $who ) {
		return (object) array( 'ID' => (int) ( $who['id'] ?? 0 ), 'display_name' => (string) ( $who['name'] ?? '' ), 'user_login' => (string) ( $who['login'] ?? '' ), 'user_email' => (string) ( $who['email'] ?? '' ) );
	}

	/** Lo que un plan guarda de una cuenta. */
	private static function who( $user ) {
		return array( 'id' => (int) $user->ID, 'name' => (string) $user->display_name, 'login' => (string) $user->user_login, 'handle' => Digitalisimo_AI_Users::handle( $user ), 'email' => (string) $user->user_email, 'registered' => substr( (string) ( $user->user_registered ?? '' ), 0, 10 ) );
	}

	/**
	 * Un sitio de la red por su dirección, su nombre o su número; o el error en llano. La dirección completa manda: es sólo
	 * suya. Después cuenta lo exacto (su carpeta o subdominio, su nombre y, si es un número, su número): si eso señala a
	 * más de un sitio, se pregunta, porque un sitio puede llamarse «7» o como la carpeta de otro. Lo parecido, sólo sin
	 * nada exacto.
	 */
	private static function find_site( $wanted ) {
		$wanted = is_scalar( $wanted ) ? trim( (string) $wanted, " \t\n\r«»\"“”" ) : '';
		if ( '' === $wanted ) {
			return self::error( 'missing_site', 'Falta site: la dirección del sitio, su nombre o su número.' );
		}
		$net   = self::network_id();
		$root  = get_network();
		$clean = strtolower( rtrim( (string) preg_replace( '#^https?://#i', '', $wanted ), '/' ) );
		$at    = function ( $domain, $path ) use ( $net ) {
			return array_values( (array) get_sites( array( 'network_id' => $net, 'domain' => $domain, 'path' => $path, 'number' => 2 ) ) );
		};
		$parts = explode( '/', $clean, 2 );
		$full  = $at( $parts[0], isset( $parts[1] ) && '' !== $parts[1] ? '/' . $parts[1] . '/' : '/' );
		if ( 1 === count( $full ) ) {
			return $full[0];
		}
		$hits = array();
		$own  = preg_match( '/^[a-z0-9-]+$/', $clean ) ? $at( self::subdomains() ? $clean . '.' . preg_replace( '/^www\./', '', (string) $root->domain ) : (string) $root->domain, self::subdomains() ? (string) $root->path : (string) $root->path . $clean . '/' ) : array();
		foreach ( $own as $site ) {
			$hits[ (int) $site->blog_id ] = $site;
		}
		if ( preg_match( '/^\d{1,18}$/', $wanted ) ) {
			$site = get_site( (int) $wanted );
			if ( $site && (int) ( $site->site_id ?? $net ) === $net ) {
				$hits[ (int) $site->blog_id ] = $site;
			}
		}
		$sites = (array) get_sites( array( 'network_id' => $net, 'number' => self::MAX_SITES + 1, 'orderby' => 'id' ) );
		$big   = count( $sites ) > self::MAX_SITES;
		$like  = array();
		$key   = self::norm( $wanted );
		// En una red enorme no se lee el nombre de cada sitio: sólo por dirección o número.
		foreach ( $big ? array() : $sites as $site ) {
			$id   = (int) $site->blog_id;
			$name = self::norm( self::site_title( $id ) );
			if ( $name === $key ) {
				$hits[ $id ] = $site;
			} elseif ( '' !== $key && ( false !== strpos( $name, $key ) || false !== strpos( self::address( $site ), $clean ) ) ) {
				$like[ $id ] = $site;
			}
		}
		if ( ! $hits && ! preg_match( '/^\d+$/', $wanted ) ) {
			$hits = $like;
		}
		if ( 1 === count( $hits ) ) {
			return reset( $hits );
		}
		$list = function ( array $some, $max ) {
			return self::join( array_map( function ( $site ) { return self::place( self::address( $site ), self::site_title( (int) $site->blog_id ), 'número ' . (int) $site->blog_id ); }, array_slice( array_values( $some ), 0, $max ) ) );
		};
		if ( ! $hits ) {
			if ( preg_match( '/^\d+$/', $wanted ) ) {
				return self::error( 'not_found', 'No hay un sitio con el número ' . self::clip( $wanted ) . ' en tu red.' );
			}
			return self::error( 'not_found', 'No encontré ningún sitio de la red que se llame «' . self::clip( $wanted ) . '».' . ( $big ? ' Tu red tiene demasiados sitios para buscarlos por nombre: hace falta su dirección completa o su número.' : ' Hay: ' . $list( $sites, 12 ) . '.' ) );
		}
		ksort( $hits );
		return self::error( 'ambiguous', 'Hay ' . self::count_words( count( $hits ) ) . ' que coinciden con «' . self::clip( $wanted ) . '»: ' . $list( $hits, 8 ) . '. Hace falta saber cuál es: pregúntalo y usa su dirección completa.' );
	}

	/**
	 * Una persona de la red por su correo completo, su usuario o su nombre; o el error en llano. Primero lo exacto: si el
	 * usuario de alguien es el nombre visible de otra persona, se pregunta. «@usuario» busca sólo por usuario.
	 */
	private static function find_user( $wanted ) {
		$wanted = is_scalar( $wanted ) ? trim( (string) $wanted, " \t\n\r«»\"“”" ) : '';
		if ( '' === $wanted || '@' === $wanted ) {
			return self::error( 'missing_user', 'Falta user: el usuario, el correo completo o el nombre de la persona.' );
		}
		$hits = array();
		$add  = function ( $user ) use ( &$hits ) {
			if ( is_object( $user ) && ! empty( $user->ID ) ) {
				$hits[ (int) $user->ID ] = $user;
			}
		};
		$only = '@' === $wanted[0];
		$text = $only ? substr( $wanted, 1 ) : $wanted;
		if ( Digitalisimo_AI_Users::by_number( $text ) ) {
			$add( get_user_by( 'id', Digitalisimo_AI_Users::by_number( $text ) ) );
			if ( $only ) {
				// «@cuenta 12» es siempre la del número, como en las demás herramientas; nunca alguien que se llame así.
				return $hits ? reset( $hits ) : self::error( 'not_found', Digitalisimo_AI_Users::no_number( Digitalisimo_AI_Users::by_number( $text ), 'tu red' ) );
			}
		}
		$add( get_user_by( 'login', $text ) );
		$add( get_user_by( 'slug', $text ) );
		if ( ! $only && is_email( $text ) ) {
			$add( get_user_by( 'email', $text ) );
		} elseif ( ! $only ) {
			$columns = array( 'user_login', 'user_nicename', 'display_name' );
			$clean   = self::clean( $text, 100 );
			$key     = self::norm( $text );
			foreach ( (array) get_users( array( 'blog_id' => 0, 'number' => 50, 'search' => $clean, 'search_columns' => $columns ) ) as $user ) {
				$add( $user );
			}
			$like = (array) get_users( array( 'blog_id' => 0, 'number' => 50, 'search' => '*' . $clean . '*', 'search_columns' => $columns ) );
			foreach ( $like as $user ) {
				if ( self::norm( $user->display_name ) === $key ) {
					$add( $user );
				}
			}
			if ( ! $hits ) {
				array_map( $add, $like );
			}
		}
		if ( 1 === count( $hits ) ) {
			return reset( $hits );
		}
		if ( ! $hits ) {
			return self::error( 'not_found', 'No encontré a nadie en la red que se llame «' . self::clip( $wanted ) . '».' );
		}
		ksort( $hits );
		return self::error( 'ambiguous', 'Hay ' . self::count_words( count( $hits ) ) . ( count( $hits ) >= 50 ? ' o más' : '' ) . ' que coinciden con «' . self::clip( $wanted ) . '»: ' . self::join( array_map( function ( $user ) { return self::person( $user ); }, array_slice( array_values( $hits ), 0, 8 ) ) ) . '. Hace falta saber cuál es: pregúntalo y usa su usuario con @ adelante.' . Digitalisimo_AI_Users::number_hint( $text ) );
	}

	private static function spammy( $user ) {
		return function_exists( 'is_user_spammy' ) ? (bool) is_user_spammy( $user ) : 1 === (int) ( $user->spam ?? 0 );
	}

	/** Los sitios donde está esa persona, también los archivados, desactivados o spam, con cuánto contenido tiene en cada uno. */
	private static function user_sites( $id ) {
		$out   = array();
		$types = function_exists( 'get_post_types' ) ? array_values( array_diff( array_map( 'strval', (array) get_post_types() ), array( 'revision', 'nav_menu_item', 'customize_changeset', 'oembed_cache' ) ) ) : array( 'post', 'page' );
		foreach ( (array) get_blogs_of_user( (int) $id, true ) as $blog ) {
			$blog_id = (int) $blog->userblog_id;
			$count   = 0;
			if ( function_exists( 'switch_to_blog' ) && function_exists( 'count_user_posts' ) ) {
				switch_to_blog( $blog_id );
				$count = (int) count_user_posts( (int) $id, $types, false );
				restore_current_blog();
			}
			$hidden = 1 === (int) ( $blog->archived ?? 0 ) || 1 === (int) ( $blog->deleted ?? 0 ) || 1 === (int) ( $blog->spam ?? 0 );
			$out[ $blog_id ] = array( 'id' => $blog_id, 'place' => self::place( self::address( $blog ), self::site_title( $blog_id ), $hidden ? self::state_words( $blog ) : '' ), 'count' => $count );
		}
		return $out;
	}

	private static function plugins() {
		self::load_admin( array( 'get_plugins' => 'plugin.php' ) );
		return function_exists( 'get_plugins' ) ? (array) get_plugins() : array();
	}

	private static function plugin_name( $file, $data ) {
		$name = trim( wp_strip_all_tags( (string) ( is_array( $data ) ? ( $data['Name'] ?? '' ) : '' ) ) );
		return '' !== $name ? $name : (string) $file;
	}

	/** Los archivos de los complementos activos para toda la red. */
	private static function network_plugins() {
		$active = self::net_get( 'active_sitewide_plugins', array() );
		return is_array( $active ) ? array_map( 'strval', array_keys( $active ) ) : array();
	}

	/** Los temas instalados: carpeta => nombre. */
	private static function themes() {
		$out = array();
		foreach ( function_exists( 'wp_get_themes' ) ? (array) wp_get_themes() : array() as $slug => $theme ) {
			$name         = trim( wp_strip_all_tags( (string) $theme->get( 'Name' ) ) );
			$out[ (string) $slug ] = '' !== $name ? $name : (string) $slug;
		}
		return $out;
	}

	/** Los temas habilitados en la red, de su opción (carpeta => true). */
	private static function allowed_themes() {
		$allowed = self::net_get( 'allowedthemes', array() );
		return is_array( $allowed ) ? array_filter( $allowed ) : array();
	}

	/** @return array<string,int>|null Cuántos sitios usan cada tema; null si la red tiene demasiados para contarlos. */
	private static function theme_usage() {
		if ( false !== self::$usage ) {
			return self::$usage;
		}
		$ids = (array) get_sites( array( 'network_id' => self::network_id(), 'number' => self::MAX_SITES + 1, 'fields' => 'ids' ) );
		if ( count( $ids ) > self::MAX_SITES ) {
			self::$usage = null;
			return null;
		}
		$count = array();
		foreach ( $ids as $id ) {
			foreach ( array_unique( array( (string) get_blog_option( $id, 'stylesheet' ), (string) get_blog_option( $id, 'template' ) ) ) as $slug ) {
				if ( '' !== $slug ) {
					$count[ $slug ] = ( $count[ $slug ] ?? 0 ) + 1;
				}
			}
		}
		self::$usage = $count;
		return $count;
	}

	/** @return string[]|WP_Error Los nombres pedidos en `names` (una lista o uno solo). */
	private static function names( array $input ) {
		$raw   = $input['names'] ?? array();
		$names = array();
		foreach ( is_array( $raw ) ? $raw : array( $raw ) as $name ) {
			$name = self::clean( $name, 120 );
			if ( '' !== $name ) {
				$names[] = $name;
			}
		}
		$names = array_values( array_unique( $names ) );
		if ( ! $names ) {
			return self::error( 'missing_name', 'Falta names: de cuál o de cuáles.' );
		}
		return count( $names ) > self::BATCH ? self::error( 'value', 'Son demasiados de una vez: hasta ' . self::BATCH . ' por llamada.' ) : $names;
	}

	/** «A», «A y B» o los primeros y «N más». */
	private static function some( array $names, $max = 8, $quote = true ) {
		$names = array_values( array_map( 'strval', $names ) );
		$show  = array_map(
			function ( $name ) use ( $quote ) {
				return $quote ? '«' . self::foreign( $name, 80 ) . '»' : $name;
			},
			array_slice( $names, 0, $max )
		);
		if ( count( $names ) > $max ) {
			$show[] = ( count( $names ) - $max ) . ' más';
		}
		return self::join( $show );
	}

	private static function how_many( $n, $one, $many ) {
		$n = (int) $n;
		if ( 0 === $n ) {
			return ( preg_match( '/a$/u', $one ) ? 'ninguna ' : 'ningún ' ) . $one;
		}
		return 1 === $n ? ( preg_match( '/a$/u', $one ) ? 'una ' : 'un ' ) . $one : $n . ' ' . $many;
	}
}
