<?php
defined( 'ABSPATH' ) || exit;

/**
 * El mantenimiento de WordPress desde el Asistente y el MCP del sitio (mandato del dueño del 2026-12-27, D-0072: el
 * Asistente puede hacer todo lo que su usuario puede hacer en el escritorio; lo que borra para siempre se confirma antes
 * en llano). Completa a `digitalisimo-ia/plugins` (activar, desactivar, instalar y actualizar uno por uno) con lo que
 * faltaba de las pantallas Plugins, Temas y Escritorio → Actualizaciones.
 *
 * La Ability `digitalisimo-ia/admin-system` (grupo a pedido «sistema»):
 * - `updates` (sólo lee): la versión de WordPress y la nueva, los complementos, temas y traducciones pendientes, qué se
 *   actualiza solo, si el sitio deja instalar y actualizar, y el enlace de la pantalla para subir un .zip. Así no
 *   escribe nada, no prueba a escribir archivos y no sale a la red. Con `refresh` deja de ser sólo lectura: como
 *   «Comprobar de nuevo» del escritorio, consulta a WordPress.org y guarda lo que contesta (los datos `update_core`,
 *   `update_plugins` y `update_themes`). No lleva tarjeta porque no cambia nada del sitio, sólo lo que sabe de sus
 *   actualizaciones.
 * - `delete`: borra un complemento apagado o un tema sin uso con delete_plugins() / delete_theme() del núcleo. No se
 *   deshace: casilla siempre; la tarjeta dice si además se borran sus datos y ajustes (is_uninstallable_plugin()).
 *   delete_plugins() borra la CARPETA entera del complemento: si ahí viven otros (el núcleo los lista en su pantalla de
 *   confirmación), se van con él, así que el plan los trae a todos, la tarjeta los nombra y ninguno puede estar
 *   activo ni protegido. Como el escritorio, no se borra el que otros complementos necesitan (WP_Plugin_Dependencies).
 * - `auto_update`: las actualizaciones automáticas de complementos, temas o de WordPress, como los enlaces del
 *   escritorio. Se deshace (`undo`) dejando la lista como estaba.
 * - `update_core`, `update_translations` y `update_all`: Core_Upgrader, Language_Pack_Upgrader y, para complementos y
 *   temas, la actualización de `digitalisimo-ia/plugins`. No se deshacen: casilla siempre, con el aviso del respaldo.
 *
 * Todo lo que una tarjeta afirma (qué se borra y con quién, si se van sus datos, de qué versión a cuál, la lista de un
 * lote) sale del plan, que es lo que cubre la huella de la tarjeta: si cambia antes de confirmar, no se hace.
 *
 * Reglas fijas: IA Tools y DIGITALÍSIMO Elements nunca se borran (los protegidos de Digitalisimo_AI_Plugins); tampoco un
 * complemento activo, el tema en uso ni su tema base y, en una red, nada que use algún sitio (se revisan hasta MAX_SITES;
 * con más no se puede comprobar y se niega). Con DISALLOW_FILE_MODS, o si el servidor no deja escribir los archivos
 * directamente (WordPress pediría los datos de FTP), no se intenta nada y se dice en llano. Lo que una constante o un
 * filtro fijan de las actualizaciones automáticas no se cambia.
 *
 * Fuera a propósito: subir un complemento o un tema en .zip. Por el chat no viaja el archivo y un paquete sin origen
 * comprobable no se instala a ciegas; `updates` da el enlace exacto de la pantalla donde se sube.
 */
final class Digitalisimo_AI_Admin_System extends Digitalisimo_AI_Admin_Tool {
	const NAME        = 'digitalisimo-ia/admin-system';
	const CHANGES     = 'digitalisimo_ai_admin_system_changes';
	const ERR         = 'digitalisimo_ia_admin_system_';
	const ACTIONS     = array( 'delete', 'auto_update', 'update_core', 'update_translations', 'update_all', 'undo' );
	const READS       = array( 'updates' );
	const DESTRUCTIVE = array( 'delete', 'update_core', 'update_translations', 'update_all' );
	const WHAT        = 'las actualizaciones automáticas';
	const INPUT       = array( 'action', 'change_id', 'type', 'name', 'names', 'enable', 'reinstall', 'what', 'refresh' );
	/** Lo que `update_all` sabe actualizar, en el orden en que lo hace. */
	const KINDS       = array( 'plugins', 'themes', 'core', 'translations' );
	/** Complementos o temas por tanda (lo que admite la actualización de digitalisimo-ia/plugins en una llamada). */
	const BATCH       = 30;
	/** Sitios de una red que se revisan antes de borrar algo que alguno podría estar usando. */
	const MAX_SITES   = 500;
	const NO_UNDO     = 'Actualizar no se puede deshacer.';

	/** @var array<string,int|null> Sitios de la red que usan algo, ya contados en esta petición. */
	private static $used = array();
	/** @var array<string,bool> Si WordPress puede escribir sus archivos, ya comprobado en esta petición. */
	private static $fs = array();

	public static function definition() {
		return self::ability(
			'Mantenimiento de WordPress',
			'action updates sólo lee: versión de WordPress y la nueva, complementos, temas y traducciones pendientes, qué se actualiza solo y si el sitio deja instalar (refresh: vuelve a consultar a WordPress.org). delete borra para siempre un complemento apagado o un tema sin uso (type plugin o theme, name). auto_update prende o apaga las actualizaciones automáticas (type plugin, theme o core; name o names; enable). update_core actualiza WordPress (reinstall true sólo si ya está al día). update_translations, las traducciones. update_all, todo lo pendiente (what: plugins, themes, core, translations; sin what, todo). undo deshace un auto_update. Subir un .zip no se puede: updates da su enlace.',
			array(
				'type'      => array( 'type' => 'string', 'enum' => array( 'plugin', 'theme', 'core' ) ),
				'name'      => array( 'type' => 'string' ),
				'names'     => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				'enable'    => array( 'type' => 'boolean' ),
				'reinstall' => array( 'type' => 'boolean' ),
				'refresh'   => array( 'type' => 'boolean' ),
				'what'      => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => self::KINDS ) ),
				'change_id' => array( 'type' => 'string' ),
			),
			true
		);
	}

	/** Cada petición empieza sin lo contado en la anterior (las pruebas corren varias en un proceso). */
	public static function reset() {
		self::$used = array();
		self::$fs   = array();
	}

	protected static function can( $action, array $input ) {
		// Con DISALLOW_FILE_MODS el núcleo quita las de actualizar y borrar: quien administra entra igual, para oír por qué.
		foreach ( array( 'update_core', 'update_plugins', 'update_themes', 'update_languages', 'delete_plugins', 'delete_themes', 'activate_plugins', 'switch_themes', 'manage_options' ) as $cap ) {
			if ( current_user_can( $cap ) ) {
				return true;
			}
		}
		return self::forbidden( 'Las actualizaciones y el borrado de complementos y temas sólo los puede hacer quien administra el sitio, y tu usuario no lo administra.' );
	}

	/* ------------------------------------------------------------------ */
	/* Leer: todo lo pendiente.                                            */
	/* ------------------------------------------------------------------ */

	protected static function read( $action, array $input ) {
		$blocked = self::file_mods();
		$out     = array();
		if ( true === self::yes_no( $input['refresh'] ?? null ) ) {
			$out['revisado_ahora'] = self::refresh();
		}
		$core  = self::core();
		$total = 0;
		$wp    = array( 'version' => $core['version'] );
		if ( ! $core['known'] ) {
			$wp['estado'] = 'tu sitio todavía no ha revisado si hay una versión nueva (refresh true la revisa)';
		} elseif ( $core['new'] ) {
			$wp['nueva']  = self::core_version( $core['new'] );
			$wp['estado'] = 'hay una versión nueva';
			$need         = self::php_needed( $core['new'] );
			if ( '' !== $need ) {
				$wp['aviso'] = $need;
			}
			++$total;
		} else {
			$wp['estado'] = 'al día';
		}
		$out['wordpress'] = $wp;
		foreach ( array( 'plugin' => 'complementos', 'theme' => 'temas' ) as $type => $word ) {
			if ( ! current_user_can( 'theme' === $type ? 'update_themes' : 'update_plugins' ) && ! $blocked ) {
				$out[ $word ] = array( 'nota' => 'Tu usuario no puede actualizar ' . $word . '.' );
				continue;
			}
			$rows = array();
			foreach ( self::pending( $type ) as $item ) {
				$rows[] = array( 'nombre' => $item['name'], 'de' => $item['from'], 'a' => $item['to'] );
			}
			$total       += count( $rows );
			$out[ $word ] = array( 'pendientes' => array_slice( $rows, 0, 60 ), 'total' => count( $rows ) );
		}
		$lang                 = self::translations();
		$total               += $lang['count'] ? 1 : 0;
		$out['traducciones']  = array( 'pendientes' => $lang['count'] );
		$out['automaticas']   = self::auto_state();
		$out['total_pendiente'] = $total;
		$out['se_puede_instalar_y_actualizar'] = ! $blocked;
		if ( $blocked ) {
			$out['motivo'] = $blocked->get_error_message();
		} else {
			// Saber si el servidor deja escribir sus archivos pide escribir uno de prueba: una lectura no lo hace.
			$out['nota'] = 'Que el servidor deje escribir sus archivos se comprueba al hacerlo: si no deja, se dice antes de la tarjeta.';
		}
		$out['subir_zip'] = array( 'nota' => 'Subir un complemento o un tema en .zip no se puede desde el chat: se hace en estas pantallas del escritorio.' );
		if ( ! $blocked && current_user_can( 'install_plugins' ) ) {
			$out['subir_zip']['complemento'] = self::screen( 'plugin-install.php?tab=upload' );
		}
		if ( ! $blocked && current_user_can( 'install_themes' ) ) {
			$out['subir_zip']['tema'] = self::screen( 'theme-install.php?upload' );
		}
		if ( 1 === count( $out['subir_zip'] ) ) {
			$out['subir_zip']['nota'] = $blocked ? 'Tu sitio no deja instalar complementos ni temas, tampoco subiendo un .zip.' : 'Tu usuario no puede instalar complementos ni temas, tampoco subiendo un .zip.';
		}
		return array( 'ok' => true, 'actualizaciones' => $out );
	}

	/** Le pide a WordPress que revise otra vez (como «Comprobar de nuevo» en Escritorio → Actualizaciones). */
	private static function refresh() {
		$did = array();
		if ( current_user_can( 'update_core' ) && function_exists( 'wp_version_check' ) ) {
			wp_version_check( array(), true );
			$did[] = 'WordPress';
		}
		// El permiso y el dato guardado de cada revisión se llaman igual (update_plugins, update_themes).
		foreach ( array( 'update_plugins' => array( 'wp_update_plugins', 'complementos' ), 'update_themes' => array( 'wp_update_themes', 'temas' ) ) as $transient => $how ) {
			if ( ! current_user_can( $transient ) || ! function_exists( $how[0] ) ) {
				continue;
			}
			// La revisión no se repite antes de doce horas: se le dice que ya toca, sin perder lo que ya sabía.
			$data = get_site_transient( $transient );
			if ( is_object( $data ) && function_exists( 'set_site_transient' ) ) {
				$data->last_checked = 0;
				set_site_transient( $transient, $data );
			}
			call_user_func( $how[0] );
			$did[] = $how[1];
		}
		return $did ? self::join( $did ) : 'nada (tu usuario no puede revisar actualizaciones)';
	}

	/** Cómo están las actualizaciones automáticas, en llano. */
	private static function auto_state() {
		$core = self::core_auto();
		$out  = array(
			'wordpress' => $core['major'] ? 'se actualiza solo a cada versión nueva' : ( $core['minor'] ? 'sólo instala solo las versiones de mantenimiento y seguridad' : 'no se actualiza solo' ),
		);
		if ( $core['fixed'] ) {
			$out['wordpress_fijado'] = 'Lo fija la configuración del servidor: no se puede cambiar desde aquí.';
		}
		foreach ( array( 'plugin' => 'complementos', 'theme' => 'temas' ) as $type => $word ) {
			if ( ! self::auto_enabled( $type ) ) {
				$out[ $word ] = 'apagadas desde la configuración del servidor';
				continue;
			}
			$have  = self::installed( $type );
			$names = array();
			foreach ( self::auto_list( $type ) as $key ) {
				if ( isset( $have[ $key ] ) ) {
					$names[] = $have[ $key ]['name'];
				}
			}
			$out[ $word ] = array( 'se_actualizan_solos' => array_slice( $names, 0, 60 ), 'total' => count( $names ), 'de' => count( $have ) );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* El plan de cada cambio (sin escribir nada).                         */
	/* ------------------------------------------------------------------ */

	public static function plan( array $input ) {
		switch ( is_scalar( $input['action'] ?? '' ) ? (string) ( $input['action'] ?? '' ) : '' ) {
			case 'delete':
				return self::plan_delete( $input );
			case 'auto_update':
				return self::plan_auto( $input );
			case 'update_core':
				return self::plan_core( $input );
			case 'update_translations':
				return self::plan_translations();
			case 'update_all':
				return self::plan_all( $input );
		}
		return self::error( 'action', 'Esa acción no existe: usa ' . self::join( array_merge( self::READS, self::ACTIONS ), ' o ' ) . '.' );
	}

	private static function plan_delete( array $input ) {
		$type = self::one_of( $input['type'] ?? 'plugin', array( 'plugin', 'theme' ), 'type' );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		$theme = 'theme' === $type;
		$deny  = self::file_mods();
		if ( $deny ) {
			return $deny;
		}
		if ( ! current_user_can( $theme ? 'delete_themes' : 'delete_plugins' ) ) {
			return self::forbidden( ( $theme ? 'Tu usuario no puede borrar temas.' : 'Tu usuario no puede borrar complementos.' ) . ( is_multisite() ? ' En una red de sitios sólo lo hace quien administra la red.' : '' ) );
		}
		$key = self::find( $type, $input['name'] ?? '' );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$have = self::installed( $type );
		$name = $have[ $key ]['name'];
		$plan = array( 'action' => 'delete', 'type' => $type, 'key' => $key, 'name' => $name, 'data' => false, 'also' => array(), 'children' => array() );
		if ( $theme ) {
			$active = function_exists( 'get_stylesheet' ) ? (string) get_stylesheet() : '';
			$parent = function_exists( 'get_template' ) ? (string) get_template() : '';
			if ( $key === $active ) {
				return self::error( 'active', '«' . $name . '» es el tema que tu sitio usa ahora: no se puede borrar. Primero hay que cambiar a otro tema.', 422 );
			}
			if ( $key === $parent ) {
				return self::error( 'active', '«' . $name . '» es el tema base del que usa tu sitio («' . ( $have[ $active ]['name'] ?? $active ) . '»): sin él tu sitio se queda sin diseño. No se puede borrar.', 422 );
			}
			foreach ( $have as $slug => $item ) {
				if ( (string) $slug !== $key && $key === $item['parent'] ) {
					$plan['children'][] = $item['name'];
				}
			}
		} else {
			// delete_plugins() borra la carpeta entera: lo que vale para este vale para todos los que viven en ella.
			$mates = self::folder_mates( $key, $have );
			$guard = self::protected_plugins();
			self::load_admin( array( 'is_plugin_active' => 'plugin.php' ) );
			foreach ( $mates as $file ) {
				$mate = $file === $key ? '' : '«' . $have[ $file ]['name'] . '»';
				if ( in_array( $file, $guard, true ) ) {
					return self::error( 'protected', ( '' === $mate ? '«' . $name . '» sostiene' : '«' . $name . '» está en la misma carpeta que ' . $mate . ', que sostiene' ) . ' a este Asistente: no se borra desde aquí.', 403 );
				}
				if ( ( function_exists( 'is_plugin_active' ) && is_plugin_active( $file ) ) || ( is_multisite() && function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $file ) ) ) {
					return self::error( 'active', '' === $mate ? '«' . $name . '» está activo. Primero hay que desactivarlo y después se puede borrar.' : 'Borrar «' . $name . '» se lleva su carpeta entera, y ahí también está ' . $mate . ', que está activo. Primero hay que desactivarlo.', 422 );
				}
				if ( $file !== $key ) {
					$plan['also'][] = array( 'key' => $file, 'name' => $have[ $file ]['name'] );
				}
			}
			$needed = self::dependents( $mates, $have );
			if ( $needed ) {
				return self::error( 'required', '«' . $name . '» no se puede borrar: lo ' . ( 1 === count( $needed ) ? 'necesita ' : 'necesitan ' ) . self::some( $needed ) . ' para funcionar.', 422 );
			}
			$plan['data'] = function_exists( 'is_uninstallable_plugin' ) && is_uninstallable_plugin( $key );
		}
		$with  = ! $theme && $plan['also'] ? ' (o ' . self::some( array_column( $plan['also'], 'name' ) ) . ', de su misma carpeta)' : '';
		$sites = self::used_in_network( $type, $key );
		if ( null === $sites ) {
			return self::error( 'network_unknown', 'Tu red tiene demasiados sitios para comprobar que ninguno usa «' . $name . '»' . $with . '. Eso se borra desde el escritorio de la red.', 422 );
		}
		if ( $sites > 0 ) {
			return self::error( 'active', '«' . $name . '»' . $with . ' lo ' . ( 1 === $sites ? 'usa ' : 'usan ' ) . self::how_many( $sites, 'sitio', 'sitios' ) . ' de tu red: no se puede borrar mientras esté en uso.', 422 );
		}
		if ( ! self::fs_direct( '' ) ) {
			return self::fs_denial( $theme ? 'Apariencia → Temas' : 'Plugins' );
		}
		return $plan;
	}

	private static function plan_auto( array $input ) {
		$type = self::one_of( $input['type'] ?? 'plugin', array( 'plugin', 'theme', 'core' ), 'type' );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		$enable = self::yes_no( $input['enable'] ?? null );
		if ( null === $enable ) {
			return self::error( 'value', 'Falta enable: true para que se actualice solo o false para que no.' );
		}
		$deny = self::auto_denial( $type );
		if ( $deny ) {
			return $deny;
		}
		if ( 'core' === $type ) {
			if ( self::core_auto()['major'] === $enable ) {
				return self::error( 'nothing', $enable ? 'WordPress ya se actualiza solo a cada versión nueva.' : 'WordPress ya instala solo únicamente las versiones de mantenimiento y seguridad.' );
			}
			return array( 'action' => 'auto_update', 'type' => 'core', 'enable' => $enable, 'items' => array() );
		}
		$names = self::names( $input );
		if ( ! $names ) {
			return self::error( 'missing_name', 'Falta de cuál: el nombre, o varios en names.' );
		}
		if ( count( $names ) > self::BATCH ) {
			return self::error( 'value', 'Son demasiados de una vez: hasta ' . self::BATCH . ' por llamada.' );
		}
		$have  = self::installed( $type );
		$list  = self::auto_list( $type );
		$items = array();
		$same  = array();
		foreach ( $names as $wanted ) {
			$key = self::find( $type, $wanted );
			if ( is_wp_error( $key ) ) {
				return $key;
			}
			$name   = $have[ $key ]['name'];
			$forced = self::auto_forced( $type, $key );
			if ( null !== $forced ) {
				return self::setting( 'fixed', 'Las actualizaciones automáticas de «' . $name . '» están fijadas (' . ( $forced ? 'prendidas' : 'apagadas' ) . ') por otro complemento o por la configuración del servidor: no se pueden cambiar desde aquí.' );
			}
			if ( in_array( $key, $list, true ) === $enable ) {
				$same[] = '«' . $name . '»';
			} else {
				$items[ $key ] = array( 'key' => $key, 'name' => $name );
			}
		}
		if ( ! $items ) {
			return self::error( 'nothing', self::join( $same ) . ( 1 === count( $same ) ? ' ya tiene' : ' ya tienen' ) . ' las actualizaciones automáticas ' . ( $enable ? 'prendidas.' : 'apagadas.' ) );
		}
		return array( 'action' => 'auto_update', 'type' => $type, 'enable' => $enable, 'items' => array_values( $items ) );
	}

	private static function plan_core( array $input ) {
		$again = true === self::yes_no( $input['reinstall'] ?? null );
		$deny  = self::file_mods();
		if ( $deny ) {
			return $deny;
		}
		if ( ! current_user_can( 'update_core' ) ) {
			return self::forbidden( 'Tu usuario no puede actualizar WordPress.' . ( is_multisite() ? ' En una red de sitios sólo lo hace quien administra la red.' : '' ) );
		}
		$core = self::core();
		if ( ! $core['known'] ) {
			return self::error( 'unchecked', 'Tu sitio todavía no ha revisado si hay una versión nueva de WordPress. Pide primero updates con refresh true.', 422 );
		}
		if ( $core['new'] && $again ) {
			return self::error( 'value', 'Hay una versión nueva de WordPress (' . self::core_version( $core['new'] ) . '): reinstall sólo sirve cuando ya está al día. Quita reinstall para actualizar.' );
		}
		$item = $core['new'] ? $core['new'] : ( $again ? $core['same'] : null );
		if ( ! $item ) {
			return self::error( 'nothing', 'WordPress ya está al día: tienes la versión ' . $core['version'] . ', que es la más reciente.' . ( $again ? ' Tu sitio no tiene a la mano el paquete para instalarla otra vez.' : '' ) );
		}
		$need = self::php_needed( $item );
		if ( '' !== $need ) {
			return self::setting( 'php', $need );
		}
		if ( ! self::fs_direct( defined( 'ABSPATH' ) ? ABSPATH : '', self::relaxed( $item, $again ) ) ) {
			return self::fs_denial( 'Escritorio → Actualizaciones' );
		}
		return array( 'action' => 'update_core', 'from' => $core['version'], 'to' => self::core_version( $item ), 'locale' => (string) ( $item->locale ?? '' ), 'reinstall' => $again && ! $core['new'] );
	}

	private static function plan_translations() {
		$deny = self::file_mods();
		if ( $deny ) {
			return $deny;
		}
		if ( ! current_user_can( 'update_languages' ) ) {
			return self::forbidden( 'Tu usuario no puede actualizar las traducciones.' );
		}
		$lang = self::translations();
		if ( ! $lang['count'] ) {
			return self::error( 'nothing', 'Las traducciones ya están al día: no hay ninguna pendiente.' );
		}
		if ( ! self::fs_direct( '' ) ) {
			return self::fs_denial( 'Escritorio → Actualizaciones' );
		}
		return array( 'action' => 'update_translations', 'count' => $lang['count'], 'by' => $lang['by'] );
	}

	private static function plan_all( array $input ) {
		$asked = self::kinds( $input['what'] ?? null );
		if ( is_wp_error( $asked ) ) {
			return $asked;
		}
		$deny = self::file_mods();
		if ( $deny ) {
			return $deny;
		}
		$caps  = array( 'plugins' => 'update_plugins', 'themes' => 'update_themes', 'core' => 'update_core', 'translations' => 'update_languages' );
		$words = array( 'plugins' => 'los complementos', 'themes' => 'los temas', 'core' => 'WordPress', 'translations' => 'las traducciones' );
		$kinds = $asked ? $asked : self::KINDS;
		$plan  = array( 'action' => 'update_all', 'plugins' => array(), 'themes' => array(), 'core' => null, 'translations' => 0, 'skipped' => array(), 'later' => array() );
		$core  = null;
		foreach ( self::KINDS as $kind ) {
			if ( ! in_array( $kind, $kinds, true ) ) {
				continue;
			}
			if ( ! current_user_can( $caps[ $kind ] ) ) {
				if ( $asked ) {
					return self::forbidden( 'Tu usuario no puede actualizar ' . $words[ $kind ] . '.' );
				}
				$plan['skipped'][] = $words[ $kind ] . ' (tu usuario no puede actualizarlos)';
				continue;
			}
			if ( 'plugins' === $kind || 'themes' === $kind ) {
				$items = array_values( self::pending( 'themes' === $kind ? 'theme' : 'plugin' ) );
				if ( 'plugins' === $kind ) {
					// Los que sostienen al Asistente, al final: lo demás ya quedó hecho cuando les toca.
					$guard = self::protected_plugins();
					usort(
						$items,
						function ( $a, $b ) use ( $guard ) {
							return (int) in_array( $a['key'], $guard, true ) - (int) in_array( $b['key'], $guard, true );
						}
					);
				}
				if ( count( $items ) > self::BATCH ) {
					$plan['later'][] = 'themes' === $kind ? self::how_many( count( $items ) - self::BATCH, 'tema', 'temas' ) : self::how_many( count( $items ) - self::BATCH, 'complemento', 'complementos' );
					$items           = array_slice( $items, 0, self::BATCH );
				}
				$plan[ $kind ] = $items;
			} elseif ( 'core' === $kind ) {
				$core = self::core();
				if ( $core['new'] ) {
					$need = self::php_needed( $core['new'] );
					if ( '' !== $need ) {
						$plan['skipped'][] = 'WordPress (' . rtrim( $need, '.' ) . ')';
					} elseif ( ! self::fs_direct( defined( 'ABSPATH' ) ? ABSPATH : '', self::relaxed( $core['new'], false ) ) ) {
						return self::fs_denial( 'Escritorio → Actualizaciones' );
					} else {
						$plan['core'] = array( 'from' => $core['version'], 'to' => self::core_version( $core['new'] ), 'locale' => (string) ( $core['new']->locale ?? '' ), 'reinstall' => false );
					}
				}
			} else {
				$plan['translations'] = self::translations()['count'];
			}
		}
		if ( ! $plan['plugins'] && ! $plan['themes'] && ! $plan['core'] && ! $plan['translations'] ) {
			if ( $core && ! $core['known'] ) {
				return self::error( 'unchecked', 'Tu sitio todavía no ha revisado si hay actualizaciones. Pide primero updates con refresh true.', 422 );
			}
			if ( $plan['skipped'] ) {
				return self::error( 'nothing_possible', 'No hay nada que se pueda actualizar ahora. Quedó fuera: ' . self::join( $plan['skipped'] ) . '.', 422 );
			}
			return self::error( 'nothing', 'Ya está todo al día: no hay nada pendiente de actualizar' . ( $asked ? ' en lo que pediste.' : '.' ) );
		}
		if ( ! self::fs_direct( '' ) ) {
			return self::fs_denial( 'Escritorio → Actualizaciones' );
		}
		return $plan;
	}

	/* ------------------------------------------------------------------ */
	/* Aplicar.                                                             */
	/* ------------------------------------------------------------------ */

	protected static function apply( array $plan ) {
		switch ( $plan['action'] ) {
			case 'delete':
				return self::apply_delete( $plan );
			case 'auto_update':
				return self::apply_auto( $plan );
			case 'update_core':
				$done = self::run_core( $plan );
				return is_wp_error( $done ) ? $done : array( 'ok' => true, 'hecho' => 'WordPress quedó en la versión ' . $done . '.', 'nota' => 'No se puede deshacer. Si al entrar al escritorio WordPress pide actualizar la base de datos, hay que aceptar: es parte de la actualización.' . ( is_multisite() ? ' En una red de sitios, después hay que pasar por el escritorio de la red → Actualizar la red.' : '' ) );
			case 'update_translations':
				$done = self::run_translations( (int) $plan['count'] );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				if ( $done['failed'] ) {
					return self::error( 'partial', 'No se pudieron todas las traducciones: ' . ( $done['done'] ? 'actualicé ' . $done['done'] . ' y ' : '' ) . $done['failed'] . ' no se ' . ( 1 === $done['failed'] ? 'pudo' : 'pudieron' ) . ' (quedaron como estaban).', 500 );
				}
				return array( 'ok' => true, 'hecho' => 'Las traducciones quedaron al día (' . $done['done'] . ').' );
		}
		return self::apply_all( $plan );
	}

	private static function apply_delete( array $plan ) {
		$theme = 'theme' === $plan['type'];
		$key   = (string) $plan['key'];
		self::load_admin( array( 'request_filesystem_credentials' => 'file.php', 'delete_plugins' => 'plugin.php', 'delete_theme' => 'theme.php' ) );
		if ( ! function_exists( $theme ? 'delete_theme' : 'delete_plugins' ) ) {
			return self::error( 'unavailable', 'Este WordPress no me deja borrar desde aquí. No borré nada.', 422 );
		}
		self::long_run();
		ob_start();
		try {
			$result = $theme ? delete_theme( $key ) : delete_plugins( array( $key ) );
		} catch ( \Throwable $e ) {
			$result = new WP_Error( 'exception', $e->getMessage() );
		}
		ob_end_clean();
		if ( function_exists( $theme ? 'wp_clean_themes_cache' : 'wp_clean_plugins_cache' ) ) {
			call_user_func( $theme ? 'wp_clean_themes_cache' : 'wp_clean_plugins_cache', false );
		}
		$what = ( $theme ? 'el tema «' : 'el complemento «' ) . $plan['name'] . '»';
		$also = array_column( (array) ( $plan['also'] ?? array() ), 'name', 'key' );
		$left = (bool) array_intersect_key( self::installed( $plan['type'] ), array( $key => 1 ) + $also );
		if ( true !== $result || $left ) {
			// Ya empezó (pudo correr la limpieza del complemento o borrarse una parte): nunca es un «no se hizo».
			return self::error( 'delete_failed', 'No pude terminar de borrar ' . $what . ': ' . ( $left ? 'sigue en tu sitio, pero pudo quedar incompleto' : 'WordPress avisó de un problema al borrarlo' ) . '. Revísalo en ' . ( $theme ? 'Apariencia → Temas' : 'Plugins' ) . ' antes de volver a intentarlo.', 500 );
		}
		return array( 'ok' => true, 'hecho' => 'Borré ' . $what . ( $also ? ' y, con él, ' . self::some( array_values( $also ) ) : '' ) . ( ! $theme && $plan['data'] ? ' con sus datos y ajustes.' : '.' ), 'nota' => 'No se puede deshacer.' );
	}

	private static function apply_auto( array $plan ) {
		$type    = (string) $plan['type'];
		$option  = self::auto_option( $type );
		$network = is_multisite();
		$before  = self::raw( $option, $network );
		if ( 'core' === $type ) {
			$value = $plan['enable'] ? 'enabled' : 'disabled';
		} else {
			$keys  = array_column( $plan['items'], 'key' );
			$list  = self::auto_list( $type );
			$list  = $plan['enable'] ? array_merge( $list, $keys ) : array_diff( $list, $keys );
			// Como el escritorio: sin repetidos y sólo lo que sigue instalado.
			$value = array_values( array_intersect( array_unique( $list ), array_map( 'strval', array_keys( self::installed( $type ) ) ) ) );
		}
		$id = self::begin( array( 'type' => $type, 'enable' => (bool) $plan['enable'], 'names' => array_column( $plan['items'], 'name' ), 'before' => $before ) );
		$network ? update_site_option( $option, $value ) : update_option( $option, $value );
		$now = self::raw( $option, $network );
		if ( ! $now['exists'] || ! self::same( $now['value'], $value ) ) {
			$back = self::put_back( $option, $before, $network );
			if ( $back ) {
				self::drop( $id );
			}
			return self::failed( 'No pude guardar las actualizaciones automáticas', $back, 'las actualizaciones automáticas' );
		}
		self::done( $id, array( 'after' => $now['value'] ) );
		return array( 'ok' => true, 'change_id' => $id, 'hecho' => self::auto_words( $plan, true ), 'nota' => 'Se puede deshacer con action undo y este change_id.' );
	}

	private static function apply_all( array $plan ) {
		$done  = array();
		$fail  = array();
		$stop  = false;
		$parts = array();
		self::long_run();
		foreach ( array( 'plugins' => array( 'plugin', 'complementos' ), 'themes' => array( 'theme', 'temas' ) ) as $kind => $how ) {
			if ( ! $plan[ $kind ] ) {
				continue;
			}
			if ( $stop ) {
				$parts[ $how[1] ] = 'no se intentó';
				continue;
			}
			$names  = array_column( $plan[ $kind ], 'name', 'key' );
			$result = class_exists( 'Digitalisimo_AI_Plugins' ) ? Digitalisimo_AI_Plugins::execute( array( 'action' => 'update', 'type' => $how[0], 'names' => array_map( 'strval', array_keys( $names ) ) ) ) : new WP_Error( 'missing', 'Falta la herramienta de complementos.' );
			if ( is_wp_error( $result ) ) {
				$fail[]           = $how[1] . ' (' . rtrim( self::clip( $result->get_error_message(), 140 ), '.' ) . ')';
				$parts[ $how[1] ] = 'no se pudo';
				$stop             = true;
				continue;
			}
			$parts[ $how[1] ] = $result;
			$ok               = array_merge( (array) ( $result['actualizados'] ?? array() ), (array) ( $result['ya_estaban_al_dia'] ?? array() ) );
			if ( $ok ) {
				$done[] = self::how_many( count( $ok ), 'theme' === $how[0] ? 'tema' : 'complemento', $how[1] );
			}
			if ( ! empty( $result['no_se_pudo'] ) ) {
				$fail[] = self::some( (array) $result['no_se_pudo'] ) . ( 1 === count( (array) $result['no_se_pudo'] ) ? ' (se quedó con su versión de antes)' : ' (se quedaron con su versión de antes)' );
			}
		}
		if ( $plan['core'] ) {
			if ( $stop ) {
				$parts['WordPress'] = 'no se intentó';
			} else {
				$core = self::run_core( $plan['core'] );
				if ( is_wp_error( $core ) ) {
					$data               = $core->get_error_data();
					$fail[]             = 'WordPress (' . ( is_array( $data ) && isset( $data['said'] ) ? ltrim( rtrim( self::clip( (string) $data['said'], 80 ), '.' ) . '; ', '; ' ) . 'revisa en Escritorio → Actualizaciones en qué versión quedó' : rtrim( self::clip( $core->get_error_message(), 160 ), '.' ) ) . ')';
					$parts['WordPress'] = 'no se pudo';
					$stop               = true;
				} else {
					$done[]             = 'WordPress (quedó en la versión ' . $core . ')';
					$parts['WordPress'] = $core;
				}
			}
		}
		if ( $plan['translations'] ) {
			if ( $stop ) {
				$parts['traducciones'] = 'no se intentó';
			} else {
				$lang = self::run_translations( (int) $plan['translations'] );
				if ( is_wp_error( $lang ) || $lang['failed'] ) {
					$fail[]                = is_wp_error( $lang ) ? 'las traducciones' : self::how_many( $lang['failed'], 'traducción', 'traducciones', true );
					$parts['traducciones'] = 'no se pudo';
				} else {
					$parts['traducciones'] = 'al día';
				}
				if ( ! is_wp_error( $lang ) && $lang['done'] ) {
					$done[] = 'las traducciones';
				}
			}
		}
		if ( $fail ) {
			$skipped = array_keys( $parts, 'no se intentó', true );
			return self::error( 'partial', 'No se pudo todo. ' . ( $done ? 'Sí se actualizó: ' . self::join( $done ) . '. ' : 'No se actualizó nada. ' ) . 'No se pudo: ' . self::join( $fail ) . '.' . ( $skipped ? ' Ya no intenté: ' . self::join( $skipped ) . '.' : '' ), 500 );
		}
		return array( 'ok' => true, 'hecho' => 'Actualicé ' . self::join( $done ) . '.', 'partes' => $parts, 'nota' => 'No se puede deshacer.' . ( $plan['later'] ? ' Quedan para otra vuelta: ' . self::join( $plan['later'] ) . '.' : '' ) );
	}

	/** @return string|WP_Error La versión en la que quedó WordPress. */
	private static function run_core( array $core ) {
		// Como wp_maybe_auto_update(), que actualiza el núcleo fuera del escritorio: toda la API de administración.
		if ( ! class_exists( 'Core_Upgrader', false ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/admin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/admin.php';
		}
		self::load_admin( array( 'get_core_updates' => 'update.php', 'request_filesystem_credentials' => 'file.php', 'show_message' => 'misc.php', 'Core_Upgrader' => 'class-wp-upgrader.php' ) );
		if ( ! class_exists( 'Core_Upgrader' ) || ! class_exists( 'Automatic_Upgrader_Skin' ) ) {
			return self::error( 'unavailable', 'Este WordPress no trae su actualizador a la mano. No cambié nada.', 422 );
		}
		$info = self::core();
		$item = ! empty( $core['reinstall'] ) ? $info['same'] : $info['new'];
		if ( ! $item || self::core_version( $item ) !== (string) $core['to'] || (string) ( $item->locale ?? '' ) !== (string) $core['locale'] ) {
			return self::error( 'changed', self::CHANGED, 422 );
		}
		$item = clone $item;
		if ( ! empty( $core['reinstall'] ) ) {
			$item->response = 'reinstall';
		}
		self::long_run();
		ob_start();
		try {
			$upgrader = new Core_Upgrader( new Automatic_Upgrader_Skin() );
			$result   = $upgrader->upgrade( $item, array( 'allow_relaxed_file_ownership' => self::relaxed( $item, ! empty( $core['reinstall'] ) ) ) );
		} catch ( \Throwable $e ) {
			$result = new WP_Error( 'exception', $e->getMessage() );
		}
		ob_end_clean();
		if ( is_string( $result ) && '' !== $result ) {
			return $result;
		}
		$code = is_wp_error( $result ) ? (string) $result->get_error_code() : '';
		if ( 'up_to_date' === $code ) {
			return self::error( 'nothing', 'WordPress ya está al día: no había nada que actualizar.' );
		}
		if ( 'locked' === $code ) {
			return self::error( 'locked', 'En este momento hay otra actualización de WordPress en curso. Espera unos minutos y pídelo otra vez.', 423 );
		}
		$said = is_wp_error( $result ) ? trim( wp_strip_all_tags( (string) $result->get_error_message() ) ) : '';
		return new WP_Error( self::ERR . 'core_failed', 'No pude terminar de actualizar WordPress' . ( '' !== $said ? ' (' . self::clip( $said, 160 ) . ')' : '' ) . '. Entra a Escritorio → Actualizaciones para ver en qué versión quedó antes de volver a intentarlo.', array( 'status' => 500, 'said' => $said ) );
	}

	/** @return array{done:int,failed:int}|WP_Error */
	private static function run_translations( $count ) {
		self::load_admin( array( 'request_filesystem_credentials' => 'file.php', 'show_message' => 'misc.php', 'Language_Pack_Upgrader' => 'class-wp-upgrader.php' ) );
		if ( ! class_exists( 'Language_Pack_Upgrader' ) || ! class_exists( 'Automatic_Upgrader_Skin' ) ) {
			return self::error( 'unavailable', 'Este WordPress no trae su actualizador a la mano. No cambié nada.', 422 );
		}
		self::long_run();
		ob_start();
		try {
			$upgrader = new Language_Pack_Upgrader( new Automatic_Upgrader_Skin() );
			$results  = $upgrader->bulk_upgrade();
		} catch ( \Throwable $e ) {
			$results = new WP_Error( 'exception', $e->getMessage() );
		}
		ob_end_clean();
		if ( true === $results ) {
			return array( 'done' => 0, 'failed' => 0 );
		}
		if ( ! is_array( $results ) ) {
			return self::error( 'translations_failed', 'No pude actualizar las traducciones: tu sitio no me dejó escribir sus archivos. Revísalo en Escritorio → Actualizaciones.', 500 );
		}
		$done = count( array_filter( $results, 'is_array' ) );
		return array( 'done' => $done, 'failed' => max( 0, max( (int) $count, count( $results ) ) - $done ) );
	}

	/* ------------------------------------------------------------------ */
	/* Deshacer (sólo las actualizaciones automáticas).                    */
	/* ------------------------------------------------------------------ */

	protected static function undo_check( array $entry ) {
		$type = (string) ( $entry['type'] ?? '' );
		if ( ! in_array( $type, array( 'plugin', 'theme', 'core' ), true ) || ! array_key_exists( 'after', $entry ) ) {
			return self::error( 'no_change', 'Ese cambio no dejó nada que deshacer.' );
		}
		$deny = self::auto_denial( $type );
		if ( $deny ) {
			return $deny;
		}
		$now = self::raw( self::auto_option( $type ), is_multisite() );
		if ( ! $now['exists'] || ! self::same( $now['value'], $entry['after'] ) ) {
			return self::error( 'changed_since', 'Después de ese cambio alguien cambió las actualizaciones automáticas de ' . ( 'core' === $type ? 'WordPress' : ( 'theme' === $type ? 'los temas' : 'los complementos' ) ) . ': no lo deshago para no borrar ese cambio.', 409 );
		}
		return array( 'action' => 'auto_update', 'type' => $type, 'enable' => empty( $entry['enable'] ), 'items' => array_map( function ( $name ) { return array( 'name' => (string) $name ); }, array_values( (array) ( $entry['names'] ?? array() ) ) ) );
	}

	protected static function apply_undo( array $plan ) {
		$entry = $plan['entry'];
		if ( ! self::put_back( self::auto_option( (string) $plan['type'] ), (array) ( $entry['before'] ?? array() ), is_multisite() ) ) {
			return self::error( 'undo_failed', 'No pude regresar las actualizaciones automáticas a como estaban. Revísalo antes de volver a intentarlo.', 500 );
		}
		return array( 'ok' => true, 'hecho' => self::auto_words( $plan, true ) );
	}

	/* ------------------------------------------------------------------ */
	/* Las tarjetas.                                                        */
	/* ------------------------------------------------------------------ */

	public static function card( array $input ) {
		$plan = self::plan( $input );
		if ( is_wp_error( $plan ) ) {
			return null;
		}
		$backup = class_exists( 'Digitalisimo_AI_Plugins' ) ? Digitalisimo_AI_Plugins::BACKUP_NOTE : 'Antes conviene tener un respaldo reciente de tu sitio: actualizar no hace uno solo.';
		$wait   = 'Mientras se instala, tu sitio puede mostrar un aviso de mantenimiento unos momentos.';
		switch ( $plan['action'] ) {
			case 'auto_update':
				return array( 'text' => self::auto_words( $plan ), 'undo' => true, 'ack' => false, 'details' => array() );
			case 'delete':
				$name = '«' . $plan['name'] . '»';
				if ( 'theme' === $plan['type'] ) {
					$text = 'Voy a borrar el tema ' . $name . ' de tu sitio: se borran sus archivos, con todo lo que se le haya cambiado por dentro. Tu sitio no lo está usando, así que se va a ver igual.';
					if ( $plan['children'] ) {
						$text .= ' ¡Ojo! ' . ( 1 === count( $plan['children'] ) ? 'El tema «' . $plan['children'][0] . '» depende de este: sin él deja de servir.' : 'Los temas ' . self::some( $plan['children'] ) . ' dependen de este: sin él dejan de servir.' );
					}
				} elseif ( $plan['data'] ) {
					$text = 'Voy a borrar el complemento ' . $name . ' de tu sitio: se borran sus archivos y también los datos y ajustes que guardó (lo que hayas configurado o capturado en él). Si lo instalas otra vez, empieza de cero.';
				} else {
					$text = 'Voy a borrar el complemento ' . $name . ' de tu sitio: se borran sus archivos. No trae limpieza propia, así que lo que haya guardado en tu sitio se queda ahí, sin usarse.';
				}
				$all = array( $plan['name'] );
				if ( 'plugin' === $plan['type'] && $plan['also'] ) {
					$also  = array_column( $plan['also'], 'name' );
					$all   = array_merge( $all, $also );
					$text .= 1 === count( $also ) ? ' En su misma carpeta está «' . $also[0] . '», que también se borra.' : ' En su misma carpeta están ' . self::some( $also, 20 ) . ', que también se borran.';
				}
				return array( 'text' => $text, 'undo' => false, 'final' => 'Borrar no se puede deshacer.', 'ack' => true, 'ack_label' => 'Sí, entiendo que ' . self::some( $all, 20 ) . ( 1 === count( $all ) ? ' se borra' : ' se borran' ) . ' para siempre.', 'details' => array() );
			case 'update_core':
				$big  = self::branch( $plan['from'] ) !== self::branch( $plan['to'] );
				$text = $plan['reinstall'] ? 'Voy a instalar otra vez WordPress ' . $plan['to'] . ', la versión que ya tienes: se reponen sus archivos originales. Tu contenido, tus complementos y tus temas no se tocan.' : 'Voy a actualizar WordPress de la versión ' . $plan['from'] . ' a la ' . $plan['to'] . '.' . ( $big ? ' Es una versión grande: puede cambiar cosas del escritorio y pedirle más a tus complementos.' : '' );
				return array( 'text' => $text . ' ' . $wait . ' ' . $backup, 'undo' => false, 'final' => 'No se puede regresar a la versión de antes.', 'ack' => true, 'ack_label' => 'Sí, entiendo que WordPress no se regresa a la versión de antes.', 'details' => array() );
			case 'update_translations':
				return array( 'text' => 'Voy a actualizar las traducciones de tu sitio (' . self::pending_words( (int) $plan['count'] ) . '): los textos en tu idioma de ' . self::join( self::translation_owners( (array) $plan['by'] ) ) . '. No cambia nada de tu contenido.', 'undo' => false, 'final' => self::NO_UNDO, 'ack' => true, 'ack_label' => 'Sí, actualiza las traducciones.', 'details' => array() );
		}
		$says  = array();
		$total = count( $plan['plugins'] ) + count( $plan['themes'] ) + ( $plan['core'] ? 1 : 0 );
		foreach ( array( 'plugins' => 'Complementos', 'themes' => 'Temas' ) as $kind => $label ) {
			if ( $plan[ $kind ] ) {
				$says[] = $label . ': ' . self::join( array_map( array( __CLASS__, 'item_words' ), $plan[ $kind ] ) ) . '.';
			}
		}
		if ( $plan['core'] ) {
			$says[] = 'WordPress: de la versión ' . $plan['core']['from'] . ' a la ' . $plan['core']['to'] . '.';
		}
		if ( $plan['translations'] ) {
			$says[] = 'Traducciones: ' . self::pending_words( (int) $plan['translations'] ) . '.';
		}
		$head = $total ? self::how_many( $total, 'actualización', 'actualizaciones', true ) . ( $plan['translations'] ? ' y las traducciones' : '' ) : 'las traducciones';
		$text = 'Voy a actualizar todo lo pendiente de tu sitio: ' . $head . '. ' . implode( ' ', $says );
		if ( $plan['later'] ) {
			$text .= ' Para no tardar de más, quedan para otra vuelta: ' . self::join( $plan['later'] ) . '.';
		}
		if ( $plan['skipped'] ) {
			$text .= ' No incluyo ' . self::join( $plan['skipped'] ) . '.';
		}
		return array( 'text' => $text . ' ' . $wait . ' ' . $backup, 'undo' => false, 'final' => self::NO_UNDO, 'ack' => true, 'ack_label' => 'Sí, entiendo que estas actualizaciones no se regresan.', 'details' => array() );
	}

	protected static function undo_card( array $plan ) {
		$on   = ! empty( $plan['enable'] );
		$text = 'core' === $plan['type']
			? 'Voy a dejar las actualizaciones automáticas de WordPress como estaban antes de mi cambio: ' . ( $on ? 'a cada versión nueva.' : 'sólo las versiones de mantenimiento y seguridad.' )
			: 'Voy a dejar las actualizaciones automáticas de ' . self::some( array_column( (array) $plan['items'], 'name' ) ) . ' como estaban antes de mi cambio: ' . ( $on ? 'prendidas.' : 'apagadas.' );
		return array( 'text' => $text, 'undo' => false, 'ack' => false, 'details' => array() );
	}

	/** La frase de un cambio de actualizaciones automáticas («Voy a…» o, ya hecho, «Prendí…»). */
	private static function auto_words( array $plan, $done = false ) {
		$on = ! empty( $plan['enable'] );
		if ( 'core' === $plan['type'] ) {
			if ( $done ) {
				return $on ? 'WordPress ya se actualiza solo a cada versión nueva.' : 'WordPress ya sólo instala solo las versiones de mantenimiento y seguridad.';
			}
			return $on ? 'Voy a dejar que WordPress se actualice solo a cada versión nueva, también las grandes. Hasta ahora sólo instala solo las de mantenimiento y seguridad.' : 'Voy a dejar que WordPress sólo instale solo las versiones de mantenimiento y seguridad. Las versiones grandes se van a actualizar a mano.';
		}
		$names = self::some( array_column( (array) $plan['items'], 'name' ) );
		if ( $done ) {
			return ( $on ? 'Prendí' : 'Apagué' ) . ' las actualizaciones automáticas de ' . $names . '.';
		}
		$many = count( (array) $plan['items'] ) > 1;
		return 'Voy a ' . ( $on ? 'prender' : 'apagar' ) . ' las actualizaciones automáticas de ' . $names . ': ' . ( $on ? 'cuando salga una versión nueva se ' . ( $many ? 'van a instalar solos' : 'va a instalar sola' ) . ', sin avisarte antes.' : 'las versiones nuevas ya no se instalan solas; hay que actualizar a mano.' );
	}

	/** «Nombre» (de la versión A a la B). */
	public static function item_words( array $item ) {
		$from = (string) ( $item['from'] ?? '' );
		$to   = (string) ( $item['to'] ?? '' );
		return '«' . $item['name'] . '»' . ( '' !== $to ? ' (' . ( '' !== $from ? 'de ' . $from . ' ' : '' ) . 'a ' . $to . ')' : '' );
	}

	private static function pending_words( $count ) {
		return 1 === $count ? 'una pendiente' : $count . ' pendientes';
	}

	private static function translation_owners( array $by ) {
		$out = array();
		foreach ( array( 'core' => 'WordPress', 'plugin' => 'tus complementos', 'theme' => 'tus temas' ) as $type => $word ) {
			if ( ! empty( $by[ $type ] ) ) {
				$out[] = $word;
			}
		}
		return $out ? $out : array( 'tu sitio' );
	}

	/** «A», «B» y «C» (hasta ocho; de ahí, «y N más»). */
	private static function some( array $names, $max = 8 ) {
		$names = array_values( array_map( 'strval', $names ) );
		$shown = array_map(
			function ( $name ) {
				return '«' . $name . '»';
			},
			array_slice( $names, 0, $max )
		);
		return count( $names ) > $max ? implode( ', ', $shown ) . ' y ' . ( count( $names ) - $max ) . ' más' : self::join( $shown );
	}

	/** «un tema», «una traducción», «dos complementos» (count_words() sólo acierta el género por la última letra). */
	private static function how_many( $n, $one, $many, $she = false ) {
		return 1 === (int) $n ? ( $she ? 'una ' : 'un ' ) . $one : self::count_words( (int) $n ) . ' ' . $many;
	}

	/** Las dos primeras cifras de una versión («7.2» de «7.2.1»). */
	private static function branch( $version ) {
		return implode( '.', array_slice( explode( '.', (string) $version ), 0, 2 ) );
	}

	/* ------------------------------------------------------------------ */
	/* Lo instalado y lo pendiente.                                        */
	/* ------------------------------------------------------------------ */

	/** @return array<string,array{name:string,version:string,parent:string}> Complementos (por archivo) o temas (por carpeta). */
	private static function installed( $type ) {
		$out = array();
		if ( 'theme' === $type ) {
			foreach ( (array) ( function_exists( 'wp_get_themes' ) ? wp_get_themes() : array() ) as $slug => $theme ) {
				if ( ! is_object( $theme ) ) {
					continue;
				}
				$name                   = trim( wp_strip_all_tags( (string) $theme->get( 'Name' ) ) );
				$parent                 = trim( (string) $theme->get( 'Template' ) );
				$out[ (string) $slug ] = array( 'name' => '' !== $name ? self::clip( $name ) : (string) $slug, 'version' => (string) $theme->get( 'Version' ), 'parent' => $parent === (string) $slug ? '' : $parent );
			}
			return $out;
		}
		self::load_admin( array( 'get_plugins' => 'plugin.php' ) );
		foreach ( (array) ( function_exists( 'get_plugins' ) ? get_plugins() : array() ) as $file => $data ) {
			$name                   = trim( wp_strip_all_tags( (string) ( $data['Name'] ?? '' ) ) );
			$out[ (string) $file ] = array( 'name' => '' !== $name ? self::clip( $name ) : self::folder( $file ), 'version' => (string) ( $data['Version'] ?? '' ), 'parent' => '' );
		}
		return $out;
	}

	private static function folder( $file ) {
		$dir = dirname( (string) $file );
		return '.' === $dir ? (string) preg_replace( '/\.php$/', '', (string) $file ) : $dir;
	}

	/**
	 * Los complementos que viven en la carpeta de ese (él incluido): delete_plugins() borra la carpeta entera, y el
	 * núcleo los lista igual en su pantalla de confirmación. get_plugins() ya trae los de cada carpeta.
	 *
	 * @return string[]
	 */
	private static function folder_mates( $key, array $have ) {
		$dir = dirname( (string) $key );
		if ( '.' === $dir ) {
			return array( (string) $key );
		}
		$out = array();
		foreach ( array_keys( $have ) as $file ) {
			if ( dirname( (string) $file ) === $dir ) {
				$out[] = (string) $file;
			}
		}
		return $out ? $out : array( (string) $key );
	}

	/**
	 * Los complementos instalados que declaran necesitar a alguno de esos y que no se van con ellos (como la pantalla
	 * Plugins: «no puedes borrar este complemento porque otros lo necesitan»; si se necesitan entre sí, lo deja).
	 *
	 * @return string[] Sus nombres.
	 */
	private static function dependents( array $files, array $have ) {
		if ( ! class_exists( 'WP_Plugin_Dependencies' ) ) {
			return array();
		}
		// Sólo lee las cabeceras de lo instalado (fuera de las pantallas de complementos no consulta a nadie).
		WP_Plugin_Dependencies::initialize();
		$out = array();
		foreach ( $files as $file ) {
			if ( ! WP_Plugin_Dependencies::has_dependents( $file ) || WP_Plugin_Dependencies::has_circular_dependency( $file ) ) {
				continue;
			}
			$slug = 'hello.php' === $file ? 'hello-dolly' : self::folder( $file );
			foreach ( (array) WP_Plugin_Dependencies::get_dependents( $slug ) as $other ) {
				if ( ! in_array( (string) $other, $files, true ) ) {
					$out[ (string) $other ] = $have[ (string) $other ]['name'] ?? self::folder( $other );
				}
			}
		}
		return array_values( $out );
	}

	/** @return string|WP_Error El archivo del complemento o la carpeta del tema con ese nombre. */
	private static function find( $type, $wanted ) {
		$theme  = 'theme' === $type;
		$wanted = self::clean( $wanted );
		if ( '' === $wanted ) {
			return self::error( 'missing_name', $theme ? 'Falta el nombre del tema.' : 'Falta el nombre del complemento.' );
		}
		$names = array();
		foreach ( self::installed( $type ) as $key => $item ) {
			$names[ $key ] = $theme ? array( $item['name'], (string) $key ) : array( $item['name'], self::folder( $key ), (string) $key );
		}
		$hit = self::pick( $wanted, $names, $theme ? 'ningún tema instalado' : 'ningún complemento instalado' );
		return is_wp_error( $hit ) ? $hit : (string) $hit;
	}

	/** Los nombres pedidos (name y names), sin repetidos. */
	private static function names( array $input ) {
		$out = array();
		foreach ( array_merge( array( $input['name'] ?? '' ), is_array( $input['names'] ?? null ) ? $input['names'] : array() ) as $name ) {
			$name = self::clean( $name );
			if ( '' !== $name ) {
				$out[ self::norm( $name ) ] = $name;
			}
		}
		return array_values( $out );
	}

	/** @return array<string,array{key:string,name:string,from:string,to:string}> Lo que tiene versión nueva con paquete. */
	private static function pending( $type ) {
		$data = get_site_transient( 'theme' === $type ? 'update_themes' : 'update_plugins' );
		$have = self::installed( $type );
		$out  = array();
		foreach ( (array) ( is_object( $data ) && isset( $data->response ) ? $data->response : array() ) as $key => $item ) {
			$item = (array) $item;
			$key  = (string) $key;
			if ( isset( $have[ $key ] ) && ! empty( $item['new_version'] ) && ! empty( $item['package'] ) ) {
				$out[ $key ] = array( 'key' => $key, 'name' => $have[ $key ]['name'], 'from' => $have[ $key ]['version'], 'to' => (string) $item['new_version'] );
			}
		}
		return $out;
	}

	/** Las traducciones pendientes: cuántas y de qué. */
	private static function translations() {
		$by = array( 'core' => 0, 'plugin' => 0, 'theme' => 0 );
		$n  = 0;
		foreach ( (array) ( function_exists( 'wp_get_translation_updates' ) ? wp_get_translation_updates() : array() ) as $update ) {
			$type = (string) ( ( (array) $update )['type'] ?? '' );
			++$n;
			if ( isset( $by[ $type ] ) ) {
				++$by[ $type ];
			}
		}
		return array( 'count' => $n, 'by' => $by );
	}

	/** Lo que WordPress sabe de su propia versión: la instalada, la nueva (si hay) y el paquete de la misma. */
	private static function core() {
		self::load_admin( array( 'get_core_updates' => 'update.php' ) );
		$now  = function_exists( 'wp_get_wp_version' ) ? (string) wp_get_wp_version() : (string) ( $GLOBALS['wp_version'] ?? '' );
		// También las que alguien ocultó en la pantalla: siguen siendo la versión nueva.
		$list = function_exists( 'get_core_updates' ) ? get_core_updates( array( 'dismissed' => true ) ) : false;
		$out  = array( 'version' => $now, 'known' => is_array( $list ), 'new' => null, 'same' => null );
		foreach ( is_array( $list ) ? $list : array() as $item ) {
			if ( ! is_object( $item ) ) {
				continue;
			}
			$response = (string) ( $item->response ?? '' );
			if ( 'upgrade' === $response && null === $out['new'] && version_compare( self::core_version( $item ), $now, '>' ) ) {
				$out['new'] = $item;
			} elseif ( 'latest' === $response && null === $out['same'] && ! empty( $item->packages ) ) {
				$out['same'] = $item;
			}
		}
		return $out;
	}

	private static function core_version( $item ) {
		return (string) ( $item->version ?? ( $item->current ?? '' ) );
	}

	/** Si esa versión de WordPress pide un PHP más nuevo que el del servidor, la frase que lo dice; si no, ''. */
	private static function php_needed( $item ) {
		$need = (string) ( $item->php_version ?? '' );
		if ( '' === $need || version_compare( PHP_VERSION, $need, '>=' ) ) {
			return '';
		}
		return 'WordPress ' . self::core_version( $item ) . ' pide PHP ' . $need . ' o más nuevo y tu servidor tiene PHP ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '. Eso lo cambia tu proveedor de hosting; después se puede actualizar.';
	}

	/** Como la pantalla de actualizaciones: un parche sin archivos nuevos admite archivos de otro dueño. */
	private static function relaxed( $item, $reinstall ) {
		return ! $reinstall && isset( $item->new_files ) && ! $item->new_files;
	}

	/* ------------------------------------------------------------------ */
	/* Actualizaciones automáticas.                                        */
	/* ------------------------------------------------------------------ */

	private static function auto_option( $type ) {
		return 'core' === $type ? 'auto_update_core_major' : ( 'theme' === $type ? 'auto_update_themes' : 'auto_update_plugins' );
	}

	/** Una opción que en una red es de la red. */
	private static function site_option( $option, $default ) {
		return is_multisite() ? get_site_option( $option, $default ) : get_option( $option, $default );
	}

	/** @return string[] Los que hoy se actualizan solos. */
	private static function auto_list( $type ) {
		return array_values( array_map( 'strval', (array) self::site_option( self::auto_option( $type ), array() ) ) );
	}

	/** ¿El sitio deja elegir las actualizaciones automáticas de complementos o temas? */
	private static function auto_enabled( $type ) {
		self::load_admin( array( 'wp_is_auto_update_enabled_for_type' => 'update.php' ) );
		return function_exists( 'wp_is_auto_update_enabled_for_type' ) && wp_is_auto_update_enabled_for_type( $type );
	}

	/** true o false si un filtro fija las de ese complemento o tema; null si se pueden elegir. */
	private static function auto_forced( $type, $key ) {
		if ( ! function_exists( 'wp_is_auto_update_forced_for_item' ) ) {
			return null;
		}
		$item   = array( 'id' => $key, 'slug' => 'theme' === $type ? $key : self::folder( $key ), 'new_version' => '', 'url' => '', 'package' => '', 'icons' => array(), 'banners' => array(), 'banners_rtl' => array(), 'tested' => '', 'requires_php' => '', 'compatibility' => new stdClass() );
		$item[ 'theme' === $type ? 'theme' : 'plugin' ] = $key;
		$forced = wp_is_auto_update_forced_for_item( $type, null, (object) $item );
		return null === $forced ? null : (bool) $forced;
	}

	/** ¿Las actualizaciones en segundo plano están apagadas en este sitio? */
	private static function updater_off() {
		self::load_admin( array( 'WP_Automatic_Updater' => 'class-wp-automatic-updater.php' ) );
		if ( class_exists( 'WP_Automatic_Updater', false ) ) {
			return (bool) ( new WP_Automatic_Updater() )->is_disabled();
		}
		return ( defined( 'AUTOMATIC_UPDATER_DISABLED' ) && AUTOMATIC_UPDATER_DISABLED ) || null !== self::file_mods();
	}

	/** Cómo se actualiza solo WordPress y si lo fija una constante o un filtro (como core_auto_updates_settings()). */
	private static function core_auto() {
		$major = 'enabled' === self::site_option( 'auto_update_core_major', 'unset' );
		$minor = 'enabled' === self::site_option( 'auto_update_core_minor', 'enabled' );
		$fixed = false;
		if ( defined( 'WP_AUTO_UPDATE_CORE' ) ) {
			$fixed = true;
			if ( false === WP_AUTO_UPDATE_CORE ) {
				$major = false;
				$minor = false;
			} elseif ( true === WP_AUTO_UPDATE_CORE || in_array( WP_AUTO_UPDATE_CORE, array( 'beta', 'rc', 'development', 'branch-development' ), true ) ) {
				$major = true;
				$minor = true;
			} elseif ( 'minor' === WP_AUTO_UPDATE_CORE ) {
				$major = false;
				$minor = true;
			}
		}
		if ( self::updater_off() ) {
			$fixed = true;
			$major = false;
			$minor = false;
		}
		if ( function_exists( 'has_filter' ) && has_filter( 'allow_major_auto_core_updates' ) ) {
			$fixed = true;
		}
		return array( 'major' => (bool) apply_filters( 'allow_major_auto_core_updates', $major ), 'minor' => (bool) apply_filters( 'allow_minor_auto_core_updates', $minor ), 'fixed' => $fixed );
	}

	/** @return WP_Error|null Por qué esta persona no puede cambiar esas actualizaciones automáticas. */
	private static function auto_denial( $type ) {
		$deny = self::file_mods();
		if ( $deny ) {
			return $deny;
		}
		$caps = array( 'plugin' => array( 'update_plugins', 'los complementos' ), 'theme' => array( 'update_themes', 'los temas' ), 'core' => array( 'update_core', 'WordPress' ) );
		if ( ! current_user_can( $caps[ $type ][0] ) ) {
			return self::forbidden( 'Tu usuario no puede cambiar las actualizaciones de ' . $caps[ $type ][1] . '.' );
		}
		if ( 'core' === $type ? self::core_auto()['fixed'] : ! self::auto_enabled( $type ) ) {
			return self::setting( 'fixed', 'Las actualizaciones automáticas de ' . $caps[ $type ][1] . ' están fijadas en la configuración del servidor (lo decide quien lo administra, casi siempre tu proveedor de hosting): no se pueden cambiar desde aquí.' );
		}
		return null;
	}

	/* ------------------------------------------------------------------ */
	/* Lo que el sitio deja hacer.                                         */
	/* ------------------------------------------------------------------ */

	/** Un error que no es de la persona ni del pedido: lo decide la configuración del sitio. */
	private static function setting( $code, $message ) {
		return new WP_Error( self::ERR . $code, $message, array( 'status' => 403, 'digitalisimo_setting' => true ) );
	}

	/** @return WP_Error|null El error en llano si el sitio no deja instalar, actualizar ni borrar archivos. */
	private static function file_mods() {
		$blocked = ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) || ( function_exists( 'wp_is_file_mod_allowed' ) && ! wp_is_file_mod_allowed( 'capability_update_core' ) );
		return $blocked ? self::setting( 'file_mods', 'Tu sitio está configurado para que nadie pueda instalar, actualizar ni borrar complementos, temas ni WordPress desde el escritorio (lo decide quien administra el servidor, casi siempre tu proveedor de hosting).' ) : null;
	}

	/**
	 * ¿WordPress puede escribir sus archivos sin preguntar nada? Como el REST del núcleo (is_filesystem_available()):
	 * directamente, o con los datos de acceso ya guardados en el servidor. Si no, sus funciones mostrarían el formulario
	 * de FTP en plena respuesta: no se intenta.
	 */
	private static function fs_direct( $context, $relaxed = false ) {
		$memo = $context . '|' . (int) $relaxed;
		if ( isset( self::$fs[ $memo ] ) ) {
			return self::$fs[ $memo ];
		}
		self::load_admin( array( 'get_filesystem_method' => 'file.php' ) );
		$ok = function_exists( 'get_filesystem_method' ) && 'direct' === get_filesystem_method( array(), (string) $context, (bool) $relaxed );
		if ( ! $ok && function_exists( 'get_filesystem_method' ) && function_exists( 'request_filesystem_credentials' ) ) {
			ob_start();
			$ok = (bool) request_filesystem_credentials( function_exists( 'self_admin_url' ) ? self_admin_url() : admin_url(), '', false, (string) $context, null, (bool) $relaxed );
			ob_end_clean();
		}
		self::$fs[ $memo ] = $ok;
		return $ok;
	}

	private static function fs_text( $screen ) {
		return 'Tu servidor no deja que WordPress escriba sus archivos directamente (pide los datos de acceso por FTP), así que desde el chat no se puede. Se hace en el escritorio, en ' . $screen . ', o lo arregla tu proveedor de hosting.';
	}

	private static function fs_denial( $screen ) {
		return self::setting( 'fs', self::fs_text( $screen ) );
	}

	/** La dirección de una pantalla del escritorio (en una red, las de instalar son de la red). */
	private static function screen( $path ) {
		return is_multisite() && function_exists( 'network_admin_url' ) ? network_admin_url( $path ) : admin_url( $path );
	}

	/** Los complementos que sostienen al Asistente y al MCP del sitio: nunca se borran. */
	private static function protected_plugins() {
		self::load_admin( array( 'get_plugins' => 'plugin.php' ) );
		$all = function_exists( 'get_plugins' ) ? (array) get_plugins() : array();
		if ( class_exists( 'Digitalisimo_AI_Plugins' ) ) {
			return Digitalisimo_AI_Plugins::protected_files( $all );
		}
		$out = array();
		foreach ( array( 'DIGITALISIMO_CHATBOT_FILE', 'DIGITALISIMO_ELEMENTS_FILE' ) as $constant ) {
			if ( defined( $constant ) && function_exists( 'plugin_basename' ) ) {
				$out[] = plugin_basename( constant( $constant ) );
			}
		}
		foreach ( $all as $file => $data ) {
			if ( in_array( self::norm( $data['Name'] ?? '' ), array( 'digitalisimo ia tools', 'digitalisimo elements' ), true ) ) {
				$out[] = (string) $file;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** @return int|null Cuántos sitios de la red usan ese complemento o tema; null si son demasiados para comprobarlo. */
	private static function used_in_network( $type, $key ) {
		if ( ! is_multisite() || ! function_exists( 'get_sites' ) || ! function_exists( 'get_blog_option' ) ) {
			return 0;
		}
		$memo = $type . '|' . $key;
		if ( array_key_exists( $memo, self::$used ) ) {
			return self::$used[ $memo ];
		}
		$ids = (array) get_sites( array( 'number' => self::MAX_SITES + 1, 'fields' => 'ids' ) );
		if ( count( $ids ) > self::MAX_SITES ) {
			self::$used[ $memo ] = null;
			return null;
		}
		$count = 0;
		$dir   = 'theme' === $type || '.' === dirname( $key ) ? '' : dirname( $key );
		foreach ( $ids as $id ) {
			$uses = 'theme' === $type ? array( (string) get_blog_option( $id, 'stylesheet' ), (string) get_blog_option( $id, 'template' ) ) : array_map( 'strval', (array) get_blog_option( $id, 'active_plugins', array() ) );
			foreach ( $uses as $used ) {
				// Un complemento se borra con su carpeta: cuenta cualquier cosa activa que viva en ella.
				if ( $key === $used || ( '' !== $dir && 0 === strpos( $used, $dir . '/' ) ) ) {
					++$count;
					break;
				}
			}
		}
		self::$used[ $memo ] = $count;
		return $count;
	}

	/** @return string[]|WP_Error Lo pedido en `what` (vacío: todo). */
	private static function kinds( $what ) {
		if ( null === $what || '' === $what || array() === $what ) {
			return array();
		}
		$map = array( 'plugins' => 'plugins', 'plugin' => 'plugins', 'complementos' => 'plugins', 'themes' => 'themes', 'theme' => 'themes', 'temas' => 'themes', 'core' => 'core', 'wordpress' => 'core', 'translations' => 'translations', 'traducciones' => 'translations' );
		$out = array();
		foreach ( is_array( $what ) ? $what : explode( ',', is_scalar( $what ) ? (string) $what : '' ) as $item ) {
			$key = is_scalar( $item ) ? self::norm( (string) $item ) : '';
			if ( ! isset( $map[ $key ] ) ) {
				return self::error( 'value', '«' . self::clip( is_scalar( $item ) ? (string) $item : '' ) . '» no sirve para what: usa ' . self::join( self::KINDS, ' o ' ) . '.' );
			}
			$out[ $map[ $key ] ] = $map[ $key ];
		}
		return array_values( $out );
	}

	/** Una actualización tarda: que no la corte el tiempo ni que la persona cierre la ventana. */
	private static function long_run() {
		if ( function_exists( 'ignore_user_abort' ) ) {
			ignore_user_abort( true );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
	}
}
