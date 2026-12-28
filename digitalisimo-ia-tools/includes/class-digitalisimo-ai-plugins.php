<?php
defined( 'ABSPATH' ) || exit;

/**
 * Complementos (plugins) y temas desde el Asistente y el MCP del sitio (pedido del dueño del 2026-12-04: «el Asistente
 * debe poder hacer todo, preguntando antes en lenguaje claro, sobre todo en lo sensible»).
 *
 * La Ability `digitalisimo-ia/plugins`:
 * - `list` y `search_directory` (sólo leen, sin tarjeta): lo instalado con su versión, si está activo y si tiene
 *   actualización; y lo que hay en el directorio oficial de WordPress.org con ese nombre.
 * - `activate` / `deactivate` un complemento y `switch_theme` (activar otro tema): con tarjeta y se pueden deshacer.
 * - `update`: complementos o temas con la API del núcleo (`Plugin_Upgrader` / `Theme_Upgrader::bulk_upgrade()` con
 *   una piel sin pantalla, como la actualización por AJAX del escritorio). No se deshace; la tarjeta avisa que conviene
 *   un respaldo (Backups ya no lo hace solo antes de actualizar).
 * - `install`: un complemento o un tema SÓLO del directorio oficial (el paquete tiene que venir de
 *   downloads.wordpress.org). Queda instalado y apagado: activarlo es otra tarjeta.
 * - `undo`: regresa una activación, una desactivación o un cambio de tema, si nadie lo cambió después.
 *
 * Aparte, en `digitalisimo-ia/admin-system` (Digitalisimo_AI_Admin_System, grupo a pedido «sistema»; D-0072): borrar
 * complementos y temas (con casilla siempre: borra archivos y, muchas veces, datos y ajustes, sin vuelta atrás), las
 * actualizaciones automáticas, actualizar WordPress, las traducciones y todo lo pendiente junto. La descripción de aquí
 * sólo apunta allá.
 *
 * Reglas fijas: IA Tools y DIGITALÍSIMO Elements (el servidor MCP del sitio y el constructor) nunca se desactivan desde
 * aquí: el Asistente dejaría de funcionar y no podría volver a prenderlos (filtro `digitalisimo_ai_protected_plugins`).
 * Con DISALLOW_FILE_MODS (o `file_mod_allowed` en falso) no se instala ni se actualiza nada, y se dice en llano; activar,
 * desactivar y cambiar de tema siguen. Capacidades: `activate_plugins`, `update_plugins` / `update_themes`,
 * `install_plugins` / `install_themes` y `switch_themes` (en una red, el núcleo ya las limita al superadministrador
 * donde toca). Todo se resuelve ANTES de escribir (plan()), también en el permiso de la Ability.
 */
final class Digitalisimo_AI_Plugins {
	const NAME    = 'digitalisimo-ia/plugins';
	const CHANGES = 'digitalisimo_ai_plugins_changes';
	const MAX     = 100;
	const DAYS    = 30;
	/** Prefijo de sus errores: los 4xx salen antes de escribir (Digitalisimo_AI_Assistant_Tools::NOT_APPLIED_PREFIXES). */
	const ERR     = 'digitalisimo_ia_plugins_';
	const ACTIONS = array( 'list', 'search_directory', 'activate', 'deactivate', 'update', 'install', 'switch_theme', 'undo' );
	/** De dónde se aceptan paquetes para instalar. */
	const DIRECTORY_HOST = 'downloads.wordpress.org';
	/** Los que sostienen el Asistente y el MCP del sitio, por su nombre (además de su archivo real). */
	const PROTECTED_NAMES = array( 'digitalisimo ia tools', 'digitalisimo elements' );
	const BACKUP_NOTE     = 'Antes conviene tener un respaldo reciente de tu sitio: actualizar no hace uno solo.';

	private static $hooked = false;
	/** Lo que devolvió el directorio en esta petición (el plan se arma en el permiso, la tarjeta y la ejecución). */
	private static $api = array();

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

	public static function action_kinds( $all ) {
		$all               = is_array( $all ) ? $all : array();
		$all[ self::NAME ] = array( 'list' => 'read', 'search_directory' => 'read', 'activate' => 'destructive', 'deactivate' => 'destructive', 'update' => 'destructive', 'install' => 'destructive', 'switch_theme' => 'destructive', 'undo' => 'destructive' );
		return $all;
	}

	public static function definition() {
		return array(
			'label'               => 'Complementos y temas',
			'description'         => 'Los complementos (plugins) y temas del sitio. type: plugin (por defecto) o theme. action list sólo lee: lo instalado, su versión, si está activo y si tiene actualización. search_directory sólo lee: busca en el directorio oficial de WordPress.org (name) y da su slug. activate / deactivate un complemento (name); switch_theme activa otro tema (name): los tres se pueden deshacer (undo, con el change_id de ese cambio). update actualiza (name, o names con varios de los que list dice que tienen actualización); no se deshace y conviene un respaldo antes. install instala del directorio oficial (slug de search_directory) y queda apagado: después ofrece activarlo. Borrar complementos o temas, actualizar WordPress o todo lo pendiente junto: herramienta admin-system (grupo sistema). IA Tools y Elements no se desactivan desde aquí (el Asistente dejaría de funcionar). Si el sitio no permite instalar ni actualizar, dilo como lo dice la herramienta. Si un nombre coincide con varios, pregunta cuál. En el Asistente, la persona confirma cada cambio en su tarjeta.',
			'category'            => Digitalisimo_AI_Assistant_Ability::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action' ),
				'properties'           => array(
					'action'    => array( 'type' => 'string', 'enum' => self::ACTIONS ),
					'type'      => array( 'type' => 'string', 'enum' => array( 'plugin', 'theme' ) ),
					'name'      => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Nombre del complemento o del tema, como lo dijo la persona.' ),
					'slug'      => array( 'type' => 'string', 'maxLength' => 120, 'description' => 'Su nombre en el directorio oficial (lo da search_directory).' ),
					'names'     => array( 'type' => 'array', 'maxItems' => 30, 'items' => array( 'type' => 'string', 'maxLength' => 200 ), 'description' => 'update: varios a la vez, por nombre.' ),
					'change_id' => array( 'type' => 'string', 'maxLength' => 32, 'description' => 'El cambio a deshacer.' ),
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

	public static function permission( $input = null ) {
		if ( ! is_user_logged_in() || ! self::can_any() ) {
			return false;
		}
		$input  = is_array( $input ) ? $input : array();
		$action = (string) ( $input['action'] ?? '' );
		if ( 'list' === $action ) {
			return true;
		}
		if ( 'search_directory' === $action ) {
			$type = self::type( $input );
			$deny = self::file_mods_denial() ?: self::need( 'theme' === $type ? 'install_themes' : 'install_plugins', 'theme' === $type ? 'Tu usuario no puede instalar temas.' : 'Tu usuario no puede instalar complementos.' );
			return $deny ? $deny : true;
		}
		$plan = self::plan( $input );
		return is_wp_error( $plan ) ? $plan : true;
	}

	public static function execute( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
		$action = (string) ( $input['action'] ?? '' );
		if ( 'list' === $action ) {
			return self::listing();
		}
		if ( 'search_directory' === $action ) {
			return self::search_directory( $input );
		}
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		switch ( $plan['action'] ) {
			case 'activate':
				return self::apply_activate( $plan );
			case 'deactivate':
				return self::apply_deactivate( $plan );
			case 'update':
				return self::apply_update( $plan );
			case 'install':
				return self::apply_install( $plan );
			case 'switch_theme':
				return self::apply_theme( $plan );
			default:
				return self::apply_undo( $plan );
		}
	}

	private static function can_any() {
		foreach ( array( 'activate_plugins', 'update_plugins', 'install_plugins', 'switch_themes', 'update_themes', 'install_themes' ) as $cap ) {
			if ( current_user_can( $cap ) ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------ */
	/* Leer.                                                                */
	/* ------------------------------------------------------------------ */

	private static function listing() {
		$plugins   = self::plugins();
		$protected = self::protected_files( $plugins );
		$updates   = self::updates( 'plugin' );
		$out       = array( 'complementos' => array(), 'temas' => array() );
		foreach ( $plugins as $file => $data ) {
			$row = array( 'nombre' => self::plugin_name( $data ), 'version' => (string) ( $data['Version'] ?? '' ), 'activo' => self::state_word( $file ), 'carpeta' => self::folder( $file ) );
			if ( isset( $updates[ $file ] ) ) {
				$row['actualizacion'] = $updates[ $file ];
			}
			if ( in_array( $file, $protected, true ) ) {
				$row['lo_necesita_el_asistente'] = true;
			}
			$out['complementos'][] = $row;
		}
		$active  = function_exists( 'get_stylesheet' ) ? (string) get_stylesheet() : '';
		$updates = self::updates( 'theme' );
		foreach ( self::themes() as $slug => $theme ) {
			$row = array( 'nombre' => self::theme_name( $theme ), 'version' => (string) $theme->get( 'Version' ), 'activo' => $slug === $active ? 'sí' : 'no', 'carpeta' => (string) $slug );
			if ( isset( $updates[ $slug ] ) ) {
				$row['actualizacion'] = $updates[ $slug ];
			}
			$out['temas'][] = $row;
		}
		if ( self::file_mods_denial() ) {
			$out['nota'] = self::file_mods_text();
		}
		$last = self::last_change( (int) get_current_user_id() );
		if ( $last ) {
			$out['ultimo_cambio'] = array( 'change_id' => $last['id'] );
		}
		return $out;
	}

	private static function search_directory( array $input ) {
		$type = self::type( $input );
		$name = self::clean( $input['name'] ?? ( $input['slug'] ?? '' ) );
		if ( '' === $name ) {
			return self::error( 'missing_name', 'Falta qué buscar en el directorio.' );
		}
		self::load_admin();
		$args = array( 'search' => $name, 'per_page' => 6, 'fields' => array( 'short_description' => true, 'icons' => false, 'sections' => false, 'description' => false ) );
		$res  = 'theme' === $type ? themes_api( 'query_themes', $args ) : plugins_api( 'query_plugins', $args );
		if ( is_wp_error( $res ) || ! is_object( $res ) ) {
			return self::error( 'directory_failed', 'No pude consultar el directorio oficial ahora. Inténtalo en un momento.', 503 );
		}
		$out = array( 'resultados' => array() );
		foreach ( array_slice( (array) ( 'theme' === $type ? ( $res->themes ?? array() ) : ( $res->plugins ?? array() ) ), 0, 6 ) as $item ) {
			$item  = (array) $item;
			$row   = array( 'nombre' => self::plain( $item['name'] ?? '' ), 'slug' => (string) ( $item['slug'] ?? '' ), 'version' => (string) ( $item['version'] ?? '' ) );
			$extra = array( 'rating' => 'calificacion', 'active_installs' => 'sitios_que_lo_usan', 'last_updated' => 'ultima_actualizacion', 'tested' => 'probado_hasta' );
			foreach ( $extra as $key => $word ) {
				if ( isset( $item[ $key ] ) && is_scalar( $item[ $key ] ) && '' !== (string) $item[ $key ] ) {
					$row[ $word ] = (string) $item[ $key ];
				}
			}
			if ( ! empty( $item['short_description'] ) ) {
				$row['descripcion'] = Digitalisimo_AI_Assistant_Tools::clip( self::plain( $item['short_description'] ), 200 );
			}
			$row['instalado']      = 'theme' === $type ? self::theme_installed( $row['slug'] ) : (bool) self::installed_plugin( $row['slug'] );
			$out['resultados'][] = $row;
		}
		if ( ! $out['resultados'] ) {
			$out['nota'] = 'No hay nada con ese nombre en el directorio oficial.';
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* El plan de un cambio (sin escribir nada).                            */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		$action = (string) ( $input['action'] ?? '' );
		if ( 'activate' === $action && 'theme' === self::type( $input ) ) {
			$action = 'switch_theme';
		}
		switch ( $action ) {
			case 'activate':
			case 'deactivate':
				return self::plan_toggle( $action, $input );
			case 'update':
				return self::plan_update( $input );
			case 'install':
				return self::plan_install( $input );
			case 'switch_theme':
				return self::plan_theme( $input );
			case 'undo':
				return self::plan_undo( $input );
		}
		return self::error( 'action', 'Esa acción no existe: usa list, search_directory, activate, deactivate, update, install, switch_theme o undo.' );
	}

	private static function plan_toggle( $action, array $input ) {
		$deny = self::need( 'activate_plugins', 'Tu usuario no puede activar ni desactivar complementos.' );
		if ( $deny ) {
			return $deny;
		}
		$file = self::find_plugin( (string) ( $input['name'] ?? '' ) );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		return self::check_toggle( $action, $file );
	}

	/** Lo que impide activar o desactivar ese archivo; o el plan. */
	private static function check_toggle( $action, $file ) {
		$plugins = self::plugins();
		$name    = self::plugin_name( $plugins[ $file ] ?? array() );
		if ( ! current_user_can( 'deactivate' === $action ? 'deactivate_plugin' : 'activate_plugin', $file ) ) {
			return self::error( 'cap_forbidden', 'Tu usuario no puede ' . ( 'deactivate' === $action ? 'desactivar' : 'activar' ) . ' «' . $name . '».', 403 );
		}
		if ( 'deactivate' === $action ) {
			if ( in_array( $file, self::protected_files( $plugins ), true ) ) {
				return self::error( 'protected', '«' . $name . '» es lo que hace funcionar este Asistente (y la conexión de tu sitio con otras IA): si lo desactivo desde aquí, el Asistente deja de funcionar y ya no podría volver a activarlo. Por eso no lo hago desde el chat. Si de verdad quieres apagarlo, hazlo tú en el menú Plugins de tu escritorio.' );
			}
			if ( is_multisite() && is_plugin_active_for_network( $file ) ) {
				return self::error( 'network', '«' . $name . '» está activado para toda la red: sólo quien administra la red puede desactivarlo.' );
			}
			if ( ! is_plugin_active( $file ) ) {
				return self::error( 'nothing', '«' . $name . '» ya está desactivado.' );
			}
			// Como el escritorio: no se apaga algo de lo que dependen otros complementos activos.
			if ( class_exists( 'WP_Plugin_Dependencies' ) && method_exists( 'WP_Plugin_Dependencies', 'has_active_dependents' ) && WP_Plugin_Dependencies::has_active_dependents( $file ) ) {
				return self::error( 'dependents', 'Otros complementos activos necesitan a «' . $name . '»: si lo desactivo, dejarían de funcionar. Primero hay que desactivar esos.' );
			}
		} else {
			// El constructor que ya viene dentro de DIGITALÍSIMO Elements no se activa aparte: chocaría con él.
			if ( class_exists( 'Digitalisimo_Elements_Core' ) && method_exists( 'Digitalisimo_Elements_Core', 'bundled' ) && defined( 'Digitalisimo_Elements_Core::EXTERNAL_PLUGINS' ) && Digitalisimo_Elements_Core::bundled() && in_array( $file, (array) Digitalisimo_Elements_Core::EXTERNAL_PLUGINS, true ) ) {
				return self::error( 'bundled', '«' . $name . '» ya viene incluido en DIGITALÍSIMO Elements: activarlo aparte rompería tu sitio.' );
			}
			if ( is_plugin_active( $file ) ) {
				return self::error( 'nothing', '«' . $name . '» ya está activo.' );
			}
			if ( is_multisite() && function_exists( 'is_network_only_plugin' ) && is_network_only_plugin( $file ) ) {
				return self::error( 'network', '«' . $name . '» sólo se puede activar para toda la red, y eso lo hace quien administra la red.' );
			}
			$valid = function_exists( 'validate_plugin' ) ? validate_plugin( $file ) : 0;
			if ( is_wp_error( $valid ) ) {
				return self::error( 'invalid', 'No encuentro los archivos de «' . $name . '»: puede que esté incompleto.' );
			}
			$needs = function_exists( 'validate_plugin_requirements' ) ? validate_plugin_requirements( $file ) : true;
			if ( is_wp_error( $needs ) ) {
				return self::error( 'requirements', '«' . $name . '» no se puede activar en tu sitio: ' . wp_strip_all_tags( (string) $needs->get_error_message() ) );
			}
		}
		return array( 'action' => $action, 'file' => $file, 'name' => $name );
	}

	private static function plan_update( array $input ) {
		$type = self::type( $input );
		$deny = self::file_mods_denial() ?: self::need( 'theme' === $type ? 'update_themes' : 'update_plugins', 'theme' === $type ? 'Tu usuario no puede actualizar temas.' : 'Tu usuario no puede actualizar complementos.' );
		if ( $deny ) {
			return $deny;
		}
		$updates = self::updates( $type );
		$items   = array();
		// Siempre por nombre: la lista queda fija en la tarjeta (un «todos» se resolvería otra vez al confirmar).
		$names = array_values( array_filter( array_map( 'strval', array_merge( array( (string) ( $input['name'] ?? '' ) ), (array) ( $input['names'] ?? array() ) ) ), 'strlen' ) );
		if ( ! $names ) {
			return self::error( 'missing_name', 'Falta qué actualizar: el nombre, o varios en names (list dice cuáles tienen actualización).' );
		}
		$keys = array();
		foreach ( array_slice( $names, 0, 30 ) as $name ) {
			$key = 'theme' === $type ? self::find_theme( $name ) : self::find_plugin( $name );
			if ( is_wp_error( $key ) ) {
				return $key;
			}
			if ( ! isset( $updates[ $key ] ) ) {
				return self::error( 'nothing', '«' . self::name_of( $type, $key ) . '» ya tiene su versión más reciente (no hay actualización pendiente).' );
			}
			$keys[ $key ] = $key;
		}
		foreach ( $keys as $key ) {
			$items[] = array( 'key' => (string) $key, 'name' => self::name_of( $type, $key ), 'from' => self::version_of( $type, $key ), 'to' => (string) $updates[ $key ] );
		}
		return array( 'action' => 'update', 'type' => $type, 'items' => $items );
	}

	private static function plan_install( array $input ) {
		$type = self::type( $input );
		$deny = self::file_mods_denial() ?: self::need( 'theme' === $type ? 'install_themes' : 'install_plugins', 'theme' === $type ? 'Tu usuario no puede instalar temas.' : 'Tu usuario no puede instalar complementos.' );
		if ( $deny ) {
			return $deny;
		}
		$slug = sanitize_key( (string) ( $input['slug'] ?? '' ) );
		if ( '' === $slug ) {
			$slug = self::slug_by_name( $type, self::clean( $input['name'] ?? '' ) );
			if ( is_wp_error( $slug ) ) {
				return $slug;
			}
		}
		$info = self::info( $type, $slug );
		if ( is_wp_error( $info ) ) {
			return $info;
		}
		if ( 'theme' === $type ? self::theme_installed( $slug ) : self::installed_plugin( $slug ) ) {
			return self::error( 'nothing', '«' . $info['name'] . '» ya está instalado en tu sitio.' . ( 'theme' === $type ? '' : ' Si quieres, lo activo.' ) );
		}
		return array( 'action' => 'install', 'type' => $type, 'slug' => $slug ) + $info;
	}

	private static function plan_theme( array $input ) {
		$deny = self::need( 'switch_themes', 'Tu usuario no puede cambiar el tema del sitio.' );
		if ( $deny ) {
			return $deny;
		}
		$slug = self::find_theme( (string) ( $input['name'] ?? '' ) );
		if ( is_wp_error( $slug ) ) {
			return $slug;
		}
		return self::check_theme( $slug );
	}

	private static function check_theme( $slug ) {
		$theme = wp_get_theme( $slug );
		$name  = self::theme_name( $theme );
		$now   = (string) get_stylesheet();
		if ( $slug === $now ) {
			return self::error( 'nothing', 'Tu sitio ya usa el tema «' . $name . '».' );
		}
		if ( ! $theme->exists() || $theme->errors() ) {
			return self::error( 'invalid', 'El tema «' . $name . '» está incompleto o le falta el tema del que depende: no lo activo para no dejar tu sitio sin diseño.' );
		}
		$needs = function_exists( 'validate_theme_requirements' ) ? validate_theme_requirements( $slug ) : true;
		if ( is_wp_error( $needs ) ) {
			return self::error( 'requirements', 'El tema «' . $name . '» no funciona en tu sitio: ' . wp_strip_all_tags( (string) $needs->get_error_message() ) );
		}
		if ( is_multisite() && ! $theme->is_allowed() ) {
			return self::error( 'network', 'El tema «' . $name . '» no está habilitado para los sitios de tu red: eso lo hace quien administra la red.' );
		}
		return array( 'action' => 'switch_theme', 'slug' => $slug, 'name' => $name, 'from' => $now, 'from_name' => self::theme_name( wp_get_theme( $now ) ) );
	}

	private static function plan_undo( array $input ) {
		// Siempre con su change_id: «el último» se resolvería al confirmar y podría ser otro cambio que el de la tarjeta.
		$id = trim( (string) ( $input['change_id'] ?? '' ) );
		if ( '' === $id ) {
			return self::error( 'no_change', 'Falta cuál cambio deshacer: usa el change_id que devolvió ese cambio (list lo muestra en ultimo_cambio).' );
		}
		$entry = self::get( $id );
		if ( ! $entry ) {
			return self::error( 'no_change', 'No encontré ese cambio para deshacerlo (se guardan los de los últimos ' . self::DAYS . ' días).' );
		}
		if ( ! empty( $entry['undone'] ) ) {
			return self::error( 'already_undone', 'Ese cambio ya se deshizo.' );
		}
		if ( 'theme' === $entry['kind'] ) {
			$deny = self::need( 'switch_themes', 'Tu usuario no puede cambiar el tema del sitio.' );
			if ( $deny ) {
				return $deny;
			}
			if ( (string) get_stylesheet() !== (string) $entry['to'] ) {
				return self::error( 'changed_since', 'Después de ese cambio alguien cambió otra vez el tema: no lo deshago para no borrar ese cambio.', 409 );
			}
			$plan = self::check_theme( (string) $entry['from'] );
			return is_wp_error( $plan ) ? $plan : array( 'action' => 'undo', 'entry' => $entry, 'do' => $plan );
		}
		$deny = self::need( 'activate_plugins', 'Tu usuario no puede activar ni desactivar complementos.' );
		if ( $deny ) {
			return $deny;
		}
		$file = (string) $entry['file'];
		if ( ! isset( self::plugins()[ $file ] ) ) {
			return self::error( 'gone', 'Ese complemento ya no está instalado: no hay nada que deshacer.' );
		}
		$active = is_plugin_active( $file );
		if ( ( 'activate' === $entry['kind'] ) !== $active ) {
			return self::error( 'changed_since', 'Después de ese cambio alguien ' . ( $active ? 'lo volvió a activar' : 'lo desactivó' ) . ': no lo deshago para no borrar ese cambio.', 409 );
		}
		$plan = self::check_toggle( 'activate' === $entry['kind'] ? 'deactivate' : 'activate', $file );
		return is_wp_error( $plan ) ? $plan : array( 'action' => 'undo', 'entry' => $entry, 'do' => $plan );
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar.                                                             */
	/* ------------------------------------------------------------------ */

	private static function apply_activate( array $plan, $record = true ) {
		$level = ob_get_level();
		try {
			$done = activate_plugin( $plan['file'] );
		} catch ( \Throwable $e ) {
			$done = new WP_Error( 'fatal', $e->getMessage() );
		}
		// Un error a medio activar deja abierto el búfer del núcleo.
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
		// Algo que imprime al activarse queda activo aunque el núcleo lo avise con un error.
		if ( is_wp_error( $done ) && ! is_plugin_active( $plan['file'] ) ) {
			return self::error( 'activate_failed', 'No pude activar «' . $plan['name'] . '»: al encenderlo dio un error, así que lo dejé apagado. Tu sitio sigue igual.', 500 );
		}
		$out = array( 'ok' => true, 'complemento' => $plan['name'], 'activo' => true );
		if ( $record ) {
			$entry            = self::add( array( 'kind' => 'activate', 'file' => $plan['file'] ) );
			$out['change_id'] = $entry['id'];
			$out['nota']      = 'Se puede deshacer con action undo.';
		}
		return $out;
	}

	private static function apply_deactivate( array $plan, $record = true ) {
		deactivate_plugins( $plan['file'], false, false );
		if ( is_plugin_active( $plan['file'] ) ) {
			return self::error( 'deactivate_failed', 'No pude desactivar «' . $plan['name'] . '».', 500 );
		}
		$out = array( 'ok' => true, 'complemento' => $plan['name'], 'activo' => false );
		if ( $record ) {
			$entry            = self::add( array( 'kind' => 'deactivate', 'file' => $plan['file'] ) );
			$out['change_id'] = $entry['id'];
			$out['nota']      = 'Se puede deshacer con action undo.';
		}
		return $out;
	}

	private static function apply_theme( array $plan, $record = true ) {
		switch_theme( $plan['slug'] );
		if ( (string) get_stylesheet() !== (string) $plan['slug'] ) {
			return self::error( 'theme_failed', 'No pude cambiar el tema. Tu sitio sigue con el de antes.', 500 );
		}
		$out = array( 'ok' => true, 'tema' => $plan['name'], 'antes' => $plan['from_name'] );
		if ( $record ) {
			$entry            = self::add( array( 'kind' => 'theme', 'from' => $plan['from'], 'to' => $plan['slug'] ) );
			$out['change_id'] = $entry['id'];
			$out['nota']      = 'Se puede deshacer con action undo.';
		}
		return $out;
	}

	private static function apply_update( array $plan ) {
		self::load_upgrader();
		$skin     = new WP_Ajax_Upgrader_Skin();
		$upgrader = 'theme' === $plan['type'] ? new Theme_Upgrader( $skin ) : new Plugin_Upgrader( $skin );
		$results  = $upgrader->bulk_upgrade( array_column( $plan['items'], 'key' ) );
		if ( ! is_array( $results ) ) {
			return self::error( 'update_failed', 'No pude actualizar: tu sitio no me deja escribir sus archivos. Eso lo revisa tu proveedor de hosting.', 500 );
		}
		$done = array();
		$fail = array();
		$same = array();
		foreach ( $plan['items'] as $item ) {
			$r = $results[ $item['key'] ] ?? null;
			if ( true === $r ) {
				// bulk_upgrade() da true cuando ya no había nada que actualizar.
				$same[] = $item['name'];
			} elseif ( $r && ! is_wp_error( $r ) ) {
				$done[] = $item['name'];
			} else {
				$fail[] = $item['name'];
			}
		}
		$out = array( 'ok' => ! $fail, 'actualizados' => $done );
		if ( $same ) {
			$out['ya_estaban_al_dia'] = $same;
		}
		if ( $fail ) {
			$out['no_se_pudo'] = $fail;
			$out['nota']       = 'Los que no se pudieron quedaron con su versión de antes.';
		}
		return $out;
	}

	private static function apply_install( array $plan ) {
		self::load_upgrader();
		$skin     = new WP_Ajax_Upgrader_Skin();
		$upgrader = 'theme' === $plan['type'] ? new Theme_Upgrader( $skin ) : new Plugin_Upgrader( $skin );
		$done     = $upgrader->install( $plan['link'] );
		if ( ! $done || is_wp_error( $done ) ) {
			return self::error( 'install_failed', 'No pude instalar «' . $plan['name'] . '». Tu sitio sigue igual.', 500 );
		}
		return array( 'ok' => true, 'instalado' => $plan['name'], 'activo' => false, 'nota' => 'theme' === $plan['type'] ? 'Quedó instalado sin usarse: para usarlo, action switch_theme.' : 'Quedó apagado: ofrece activarlo (action activate).' );
	}

	private static function apply_undo( array $plan ) {
		$do = $plan['do'];
		if ( 'switch_theme' === $do['action'] ) {
			$out = self::apply_theme( $do, false );
		} elseif ( 'activate' === $do['action'] ) {
			$out = self::apply_activate( $do, false );
		} else {
			$out = self::apply_deactivate( $do, false );
		}
		if ( ! is_wp_error( $out ) ) {
			self::mark_undone( (string) $plan['entry']['id'] );
		}
		return $out;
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

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		$look = ' Cambia cómo se ve todo tu sitio: colores, letras, encabezado, pie y menús pueden verse distintos.';
		switch ( $plan['action'] ) {
			case 'activate':
				return array( 'text' => 'Voy a activar «' . $plan['name'] . '» en tu sitio. Empieza a funcionar enseguida.', 'undo' => true );
			case 'deactivate':
				return array( 'text' => 'Voy a desactivar «' . $plan['name'] . '». Lo que hace en tu sitio deja de funcionar hasta que lo actives otra vez.', 'undo' => true );
			case 'switch_theme':
				return array( 'text' => 'Voy a cambiar el tema de tu sitio: de «' . $plan['from_name'] . '» a «' . $plan['name'] . '».' . $look, 'undo' => true );
			case 'install':
				$what = 'theme' === $plan['type'] ? 'el tema' : 'el complemento';
				$then = 'theme' === $plan['type'] ? ' Queda instalado sin usarse: tu sitio se ve igual hasta que lo actives.' : ' Queda instalado pero apagado: no cambia nada de tu sitio hasta que lo actives.';
				return array( 'text' => 'Voy a instalar ' . $what . ' «' . $plan['name'] . '» del directorio oficial de WordPress.' . $then );
			case 'update':
				$items = $plan['items'];
				if ( 1 === count( $items ) ) {
					$i    = $items[0];
					$text = 'Voy a actualizar «' . $i['name'] . '»' . ( '' !== $i['from'] && '' !== $i['to'] ? ' de la versión ' . $i['from'] . ' a la ' . $i['to'] : '' ) . '.';
				} else {
					$names = array_map(
						function ( $i ) {
							return '«' . $i['name'] . '»';
						},
						array_slice( $items, 0, 8 )
					);
					$more  = count( $items ) > 8 ? ' y ' . ( count( $items ) - 8 ) . ' más' : '';
					$text  = 'Voy a actualizar ' . count( $items ) . ( 'theme' === $plan['type'] ? ' temas: ' : ' complementos: ' ) . ( $more ? implode( ', ', $names ) . $more : self::join( $names ) ) . '.';
				}
				return array( 'text' => $text . ' ' . self::BACKUP_NOTE, 'final' => 'Actualizar no se puede deshacer.' );
			default:
				$do = $plan['do'];
				if ( 'switch_theme' === $do['action'] ) {
					return array( 'text' => 'Voy a regresar tu sitio a su tema de antes, «' . $do['name'] . '».' . $look );
				}
				return array( 'text' => 'Voy a ' . ( 'activate' === $do['action'] ? 'activar' : 'desactivar' ) . ' otra vez «' . $do['name'] . '», como estaba antes de mi cambio.' );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Buscar complementos, temas y lo que se puede.                        */
	/* ------------------------------------------------------------------ */

	private static function type( array $input ) {
		return 'theme' === ( $input['type'] ?? '' ) || 'switch_theme' === ( $input['action'] ?? '' ) ? 'theme' : 'plugin';
	}

	private static function need( $cap, $message ) {
		return current_user_can( $cap ) ? null : self::error( 'cap_forbidden', $message, 403 );
	}

	/** ¿El sitio prohíbe instalar y actualizar desde el escritorio? Lo dice en llano, como un ajuste. */
	private static function file_mods_denial() {
		$blocked = ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) || ( function_exists( 'wp_is_file_mod_allowed' ) && ! wp_is_file_mod_allowed( 'digitalisimo_ai_plugins' ) );
		return $blocked ? new WP_Error( self::ERR . 'file_mods', self::file_mods_text(), array( 'status' => 403, 'digitalisimo_setting' => true ) ) : null;
	}

	private static function file_mods_text() {
		return 'Tu sitio está configurado para que nadie pueda instalar ni actualizar complementos ni temas desde el escritorio (lo decide quien administra el servidor, casi siempre tu proveedor de hosting). Activar, desactivar o cambiar de tema sí se puede.';
	}

	private static function load_admin() {
		$files = array( 'get_plugins' => 'plugin.php', 'plugins_api' => 'plugin-install.php', 'themes_api' => 'theme.php', 'request_filesystem_credentials' => 'file.php' );
		foreach ( $files as $function => $file ) {
			if ( ! function_exists( $function ) && file_exists( ABSPATH . 'wp-admin/includes/' . $file ) ) {
				require_once ABSPATH . 'wp-admin/includes/' . $file;
			}
		}
	}

	private static function load_upgrader() {
		self::load_admin();
		if ( ! class_exists( 'Plugin_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
	}

	/** @return array<string,array> archivo => cabecera. */
	private static function plugins() {
		self::load_admin();
		$all = function_exists( 'get_plugins' ) ? get_plugins() : array();
		return is_array( $all ) ? $all : array();
	}

	/** @return array<string,WP_Theme> */
	private static function themes() {
		$all = function_exists( 'wp_get_themes' ) ? wp_get_themes() : array();
		return is_array( $all ) ? $all : array();
	}

	/** Los que sostienen el Asistente y el MCP del sitio: IA Tools y Elements, por su archivo real y por su nombre. */
	public static function protected_files( array $plugins ) {
		$out = array();
		foreach ( array( 'DIGITALISIMO_CHATBOT_FILE', 'DIGITALISIMO_ELEMENTS_FILE' ) as $constant ) {
			if ( defined( $constant ) && function_exists( 'plugin_basename' ) ) {
				$out[] = plugin_basename( constant( $constant ) );
			}
		}
		foreach ( $plugins as $file => $data ) {
			if ( in_array( self::norm( $data['Name'] ?? '' ), self::PROTECTED_NAMES, true ) ) {
				$out[] = (string) $file;
			}
		}
		return array_values( array_unique( array_map( 'strval', (array) apply_filters( 'digitalisimo_ai_protected_plugins', $out ) ) ) );
	}

	/** @return array<string,string> archivo o tema => versión nueva. */
	private static function updates( $type ) {
		$data = get_site_transient( 'theme' === $type ? 'update_themes' : 'update_plugins' );
		$out  = array();
		foreach ( (array) ( is_object( $data ) && isset( $data->response ) ? $data->response : array() ) as $key => $item ) {
			$item = (array) $item;
			if ( ! empty( $item['new_version'] ) && ! empty( $item['package'] ) ) {
				$out[ (string) $key ] = (string) $item['new_version'];
			}
		}
		$have = 'theme' === $type ? self::themes() : self::plugins();
		return array_intersect_key( $out, $have );
	}

	private static function find_plugin( $name ) {
		$list = array();
		foreach ( self::plugins() as $file => $data ) {
			$list[ $file ] = array( self::plugin_name( $data ), self::folder( $file ), (string) $file );
		}
		return self::pick( $name, $list, 'complemento', 'complementos' );
	}

	private static function find_theme( $name ) {
		$list = array();
		foreach ( self::themes() as $slug => $theme ) {
			$list[ (string) $slug ] = array( self::theme_name( $theme ), (string) $slug );
		}
		return self::pick( $name, $list, 'tema', 'temas' );
	}

	/** El único que coincide (nombre visible o carpeta; exactos primero), o el error que pregunta cuál. */
	private static function pick( $name, array $list, $one, $many ) {
		$name = self::clean( $name );
		if ( '' === $name ) {
			return self::error( 'missing_name', 'Falta el nombre del ' . $one . '.' );
		}
		$key   = self::norm( $name );
		$exact = array();
		$like  = array();
		foreach ( $list as $id => $words ) {
			foreach ( $words as $word ) {
				$word = self::norm( $word );
				if ( '' === $word ) {
					continue;
				}
				if ( $word === $key ) {
					$exact[ $id ] = $words[0];
				} elseif ( strlen( $key ) >= 3 && false !== strpos( $word, $key ) ) {
					$like[ $id ] = $words[0];
				}
			}
		}
		$found = $exact ? $exact : $like;
		if ( 1 === count( $found ) ) {
			return (string) array_keys( $found )[0];
		}
		if ( ! $found ) {
			return self::error( 'not_found', 'No encontré ningún ' . $one . ' instalado que se llame «' . self::clip( $name ) . '».' );
		}
		$names = array_map(
			function ( $n ) {
				return '«' . $n . '»';
			},
			array_slice( array_values( $found ), 0, 6 )
		);
		return self::error( 'ambiguous', 'Hay ' . count( $found ) . ' ' . $many . ' que coinciden con «' . self::clip( $name ) . '»: ' . self::join( $names ) . '. Hace falta saber cuál es.' );
	}

	/** El slug del directorio cuyo nombre es exactamente ése (si hay uno solo). */
	private static function slug_by_name( $type, $name ) {
		if ( '' === $name ) {
			return self::error( 'missing_name', 'Falta qué instalar.' );
		}
		$found = self::search_directory( array( 'type' => $type, 'name' => $name ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$hits = array();
		foreach ( $found['resultados'] as $row ) {
			if ( self::norm( $row['nombre'] ) === self::norm( $name ) || $row['slug'] === sanitize_key( $name ) ) {
				$hits[] = $row['slug'];
			}
		}
		if ( 1 === count( $hits ) ) {
			return $hits[0];
		}
		$names = array_map(
			function ( $row ) {
				return '«' . $row['nombre'] . '» (' . $row['slug'] . ')';
			},
			array_slice( $found['resultados'], 0, 5 )
		);
		return self::error( 'ambiguous', $names ? 'En el directorio hay varios parecidos: ' . self::join( $names ) . '. Hace falta saber cuál es (vuelve a llamar con su slug).' : 'No hay nada con ese nombre en el directorio oficial.' );
	}

	/** Nombre, versión y enlace de descarga del directorio oficial (sólo de downloads.wordpress.org). */
	private static function info( $type, $slug ) {
		$key = $type . ':' . $slug;
		if ( ! isset( self::$api[ $key ] ) ) {
			self::load_admin();
			$args              = array( 'slug' => $slug, 'fields' => array( 'sections' => false, 'description' => false, 'short_description' => false, 'icons' => false, 'reviews' => false, 'banners' => false ) );
			self::$api[ $key ] = 'theme' === $type ? themes_api( 'theme_information', $args ) : plugins_api( 'plugin_information', $args );
		}
		$res = self::$api[ $key ];
		if ( is_wp_error( $res ) || ! is_object( $res ) || empty( $res->download_link ) ) {
			return self::error( 'not_in_directory', 'No encontré «' . self::clip( $slug ) . '» en el directorio oficial de WordPress. Sólo instalo desde ahí.' );
		}
		$link  = (string) $res->download_link;
		$parts = wp_parse_url( $link );
		if ( 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || self::DIRECTORY_HOST !== strtolower( (string) ( $parts['host'] ?? '' ) ) ) {
			return self::error( 'not_in_directory', 'Ese paquete no viene del directorio oficial de WordPress: no lo instalo.' );
		}
		return array( 'name' => self::plain( $res->name ?? $slug ), 'version' => (string) ( $res->version ?? '' ), 'link' => $link );
	}

	private static function installed_plugin( $slug ) {
		foreach ( array_keys( self::plugins() ) as $file ) {
			if ( self::folder( $file ) === (string) $slug ) {
				return (string) $file;
			}
		}
		return '';
	}

	private static function theme_installed( $slug ) {
		return '' !== (string) $slug && isset( self::themes()[ (string) $slug ] );
	}

	private static function state_word( $file ) {
		if ( is_multisite() && is_plugin_active_for_network( $file ) ) {
			return 'en toda la red';
		}
		return is_plugin_active( $file ) ? 'sí' : 'no';
	}

	private static function name_of( $type, $key ) {
		if ( 'theme' === $type ) {
			return self::theme_name( wp_get_theme( $key ) );
		}
		return self::plugin_name( self::plugins()[ $key ] ?? array() );
	}

	private static function version_of( $type, $key ) {
		if ( 'theme' === $type ) {
			return (string) wp_get_theme( $key )->get( 'Version' );
		}
		return (string) ( self::plugins()[ $key ]['Version'] ?? '' );
	}

	private static function plugin_name( $data ) {
		return self::clip( self::plain( is_array( $data ) ? ( $data['Name'] ?? '' ) : '' ) );
	}

	private static function theme_name( $theme ) {
		return is_object( $theme ) ? self::clip( self::plain( $theme->get( 'Name' ) ) ) : '';
	}

	private static function folder( $file ) {
		$dir = dirname( (string) $file );
		return '.' === $dir ? (string) preg_replace( '/\.php$/', '', (string) $file ) : $dir;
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
					return is_array( $row ) && isset( $row['id'], $row['kind'] ) && (int) ( $row['time'] ?? 0 ) >= $cutoff;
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

	private static function plain( $text ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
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
}
