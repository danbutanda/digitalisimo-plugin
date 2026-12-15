<?php

defined( 'ABSPATH' ) || exit;

final class Digitalisimo_Elements_Updater {
	const CACHE_KEY = 'digitalisimo_elements_release';
	const ACTION = 'digitalisimo_elements_check_updates';
	const FILE = 'digitalisimo-elements/pro-elements.php';
	const SLUG = 'digitalisimo-elements';
	const REPOSITORY = 'danbutanda/digitalisimo-plugin';
	/**
	 * Índice de versiones adjunto a cada Release (el ZIP vigente de los siete plugins). Se descarga como un archivo
	 * de la última Release, no por la API de GitHub, que limita a 60 consultas por hora a cada servidor sin
	 * autenticar y que agotan entre todos los plugins Digitalisimo.
	 */
	const MANIFEST_URL = 'https://github.com/danbutanda/digitalisimo-plugin/releases/latest/download/digitalisimo-plugins.json';
	/** Caché compartida del índice: un solo archivo sirve a todos los plugins que lo lean. */
	const MANIFEST_CACHE = 'digitalisimo_plugins_manifest';
	/** Última versión encontrada: si GitHub no responde, la actualización sigue a la vista en lugar de desaparecer. */
	const LAST_KNOWN = 'digitalisimo_elements_last_release';
	/**
	 * Versión B de la marca propia (docs/MARCA_PROPIA.md, «Versión B»): la Release publica, además del ZIP de siempre, el
	 * paquete transformado como `digitalisimo-elements-b-<versión>.zip`, y el índice lo anota en `plugins.digitalisimo-elements.b`.
	 * La entrada principal del índice sigue siendo el ZIP de siempre: es la única que leen los actualizadores anteriores a
	 * éste, y una versión sin Digitalisimo_Elements_Core::guard_moved_core() (hasta 4.3.0.231) que instalara la B cambiaría
	 * de carpeta el núcleo a mitad de la petición y terminaría en error crítico. Así un sitio viejo sube primero al ZIP de
	 * siempre y, ya con este código, pasa a la B. Sólo desde B_MIN, la primera versión con el puente del cambio de carpeta
	 * (Digitalisimo_Elements_Core::bridge_moved_core()) y con este actualizador, y sólo si el servidor puede armar el puente
	 * (bridge_available()). Un sitio se queda en el ZIP de siempre con `define( 'DIGITALISIMO_ELEMENTS_PAQUETE', 'normal' );`
	 * en wp-config.php (y vuelve a él si estaba en la B).
	 */
	const B_MIN = '4.3.0.233';
	/** Constante de wp-config.php: 'normal' deja el sitio en el ZIP de siempre aunque la Release traiga la B. */
	const PACKAGE_CONSTANT = 'DIGITALISIMO_ELEMENTS_PAQUETE';

	/**
	 * Un fallo de GitHub (índice o API, por separado) detiene dos minutos las consultas de todos los plugins Digitalisimo
	 * y del tema: antes cada actualizador lo reintentaba por su cuenta en la misma carga del escritorio.
	 */
	const MANIFEST_RETRY = 'digitalisimo_plugins_manifest_retry';
	const API_RETRY = 'digitalisimo_github_api_retry';
	/** Índice recién descargado (cuatro minutos): la consulta periódica de otro plugin lo reutiliza en vez de bajarlo otra vez. */
	const MANIFEST_FRESH = 'digitalisimo_plugins_manifest_fresh';
	/** Acción explícita en esta petición («Buscar actualizaciones», «Buscar de nuevo», «Ver detalles»): 10 s y sin la espera. */
	private static $explicit = false;
	/** La última consulta no obtuvo nada de GitHub y se usó la última versión conocida. */
	private static $failed = false;
	/** Lectura de la caché de actualizaciones en curso (check_known()): sin peticiones a GitHub salvo en el cron, WP-CLI o una acción explícita. */
	private static $offline = false;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'prime' ), 0 );
		// WordPress consulta actualizaciones (pre_set_…: el cron, Plugins, Actualizaciones, wp_update_plugins): puede descargar el índice.
		foreach ( array( 'pre_set_site_transient_update_plugins', 'pre_set_transient_update_plugins' ) as $hook ) add_filter( $hook, array( __CLASS__, 'check' ), 30 );
		// Lectura de update_plugins (cada pantalla del escritorio, por el contador del menú): sólo lo ya sabido, sin esperar a GitHub.
		foreach ( array( 'site_transient_update_plugins', 'transient_update_plugins' ) as $hook ) add_filter( $hook, array( __CLASS__, 'check_known' ), 30 );
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'uri_update' ), 30, 4 );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 20, 3 );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'auto_update' ), 10, 2 );
		add_filter( 'plugin_action_links_' . self::file(), array( __CLASS__, 'action_link' ) );
		add_filter( 'network_admin_plugin_action_links_' . self::file(), array( __CLASS__, 'action_link' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'force_check' ) );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'keep_folder' ), 10, 4 );
		// «Buscar actualizaciones de nuevo» de WordPress (update-core.php?force-check=1): vaciar las cachés propias antes de que WordPress vuelva a consultar.
		add_action( 'load-update-core.php', array( __CLASS__, 'native_force_check' ), 1 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'network_admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear_after_upgrade' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_inline_update' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'schedule_interval' ) );
		add_action( 'digitalisimo_elements_refresh_updates', array( __CLASS__, 'refresh' ) );
		if ( ( ! is_multisite() || is_main_site() ) && ! wp_next_scheduled( 'digitalisimo_elements_refresh_updates' ) ) wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'digitalisimo_elements_five_minutes', 'digitalisimo_elements_refresh_updates' );
	}

	/** @var string|null archivo principal tal como está instalado (carpeta real incluida). */
	private static $file = null;

	/**
	 * Las cachés de todos los actualizadores Digitalisimo en una sola consulta, en init: el menú del escritorio
	 * (wp-admin/menu.php, antes de admin_init) lee update_plugins y update_themes en cada pantalla, y cada
	 * actualizador leía entonces la suya con su propia consulta (WordPress nunca carga con autoload un transitorio de red).
	 */
	public static function prime() {
		if ( ! is_admin() || wp_doing_ajax() || wp_using_ext_object_cache() ) return;
		// Sólo quien ve el contador de actualizaciones del menú; nunca en los envíos de formularios ni en las subidas.
		if ( in_array( $GLOBALS['pagenow'] ?? '', array( 'admin-post.php', 'async-upload.php' ), true ) || ! ( current_user_can( 'update_plugins' ) || current_user_can( 'update_themes' ) ) ) return;
		$keys = array();
		foreach ( array( 'digitalisimo_plugins_manifest', 'digitalisimo_releases_index', 'digitalisimo_backups_release', 'digitalisimo_tools_release', 'digitalisimo_elements_release', 'digitalisimo_migration_release', 'digitalisimo_seo_release_check', 'digitalisimo_theme_release', 'digitalisimo_tools_theme_release', 'digitalisimo_tools_bridge_release', 'digitalisimo_plugins_manifest_retry', 'digitalisimo_github_api_retry' ) as $key ) { $keys[] = '_site_transient_' . $key; $keys[] = '_site_transient_timeout_' . $key; }
		// Las últimas versiones conocidas (opciones de red sin autoload): la lectura sin red las usa cuando vence una caché.
		foreach ( array( 'digitalisimo_releases_last_known', 'digitalisimo_backups_last_release', 'digitalisimo_tools_last_release', 'digitalisimo_elements_last_release', 'digitalisimo_migration_last_release', 'digitalisimo_seo_last_release', 'digitalisimo_tools_theme_last_release', 'digitalisimo_tools_bridge_last_release' ) as $key ) $keys[] = $key;
		if ( is_multisite() ) { if ( function_exists( 'wp_prime_network_option_caches' ) ) wp_prime_network_option_caches( get_current_network_id(), $keys ); }
		elseif ( function_exists( 'wp_prime_option_caches' ) ) wp_prime_option_caches( $keys );
	}

	/**
	 * El archivo principal con su carpeta real: un plugin subido a mano con otro nombre de carpeta
	 * (`digitalisimo-x-1.0.5/`) seguía buscándose en la carpeta habitual y perdía «Buscar actualizaciones» y sus
	 * actualizaciones. FILE queda como valor habitual.
	 */
	public static function file() {
		if ( null === self::$file ) {
			self::$file = defined( 'DIGITALISIMO_ELEMENTS_FILE' ) && function_exists( 'plugin_basename' ) ? plugin_basename( DIGITALISIMO_ELEMENTS_FILE ) : self::FILE;
		}
		return self::$file;
	}

	/**
	 * Al actualizar, el ZIP de la Release trae la carpeta habitual: si el plugin está instalado en otra, la copia nueva
	 * se deja en esa misma carpeta, para que el plugin siga activo en su sitio en lugar de moverse y desactivarse.
	 */
	public static function keep_folder( $source, $remote_source = '', $upgrader = null, $hook_extra = array() ) {
		global $wp_filesystem;
		if ( ( function_exists( 'is_wp_error' ) && is_wp_error( $source ) ) || self::file() !== ( $hook_extra['plugin'] ?? '' ) ) {
			return $source;
		}
		$folder = dirname( self::file() );
		$source = rtrim( (string) $source, '/\\' );
		if ( '.' === $folder || basename( $source ) === $folder || ! $wp_filesystem || ! $wp_filesystem->exists( $source . '/' . basename( self::file() ) ) ) {
			return $source . '/';
		}
		$target = dirname( $source ) . '/' . $folder;
		return $wp_filesystem->move( $source, $target, true ) ? $target . '/' : $source . '/';
	}

	public static function schedule_interval( $schedules ) {
		$schedules['digitalisimo_elements_five_minutes'] = array( 'interval' => 5 * MINUTE_IN_SECONDS, 'display' => 'Cada cinco minutos · DIGITALÍSIMO Elements' );
		return $schedules;
	}

	/** Usa la actualización AJAX de WordPress dentro de la lista de Plugins. */
	public static function enqueue_inline_update( $hook ) {
		if ( 'plugins.php' !== $hook || ! self::can_update() ) return;
		wp_enqueue_script( 'digitalisimo-inline-plugin-update', plugins_url( 'assets/js/update-in-place.js', WP_PLUGIN_DIR . '/' . self::file() ), array( 'updates' ), DIGITALISIMO_ELEMENTS_VERSION, true );
		wp_add_inline_script( 'digitalisimo-inline-plugin-update', 'window.digitalisimoPluginUpdateFiles=window.digitalisimoPluginUpdateFiles||{};window.digitalisimoPluginUpdateFiles[' . wp_json_encode( self::file() ) . ']=true;', 'before' );
	}

	private static function can_update() { return is_multisite() ? current_user_can( 'manage_network_plugins' ) : current_user_can( 'update_plugins' ); }

	public static function action_link( $links ) {
		if ( ! self::can_update() ) return $links;
		$url = wp_nonce_url( add_query_arg( array( 'action' => self::ACTION, 'digitalisimo_context' => is_network_admin() ? 'network' : 'site' ), admin_url( 'admin-post.php' ) ), self::ACTION );
		$links[] = '<a href="' . esc_url( $url ) . '">Buscar actualizaciones</a>';
		return $links;
	}

	/** El botón nativo de WordPress consulta de inmediato: se olvidan la versión conocida y el índice compartido. */
	public static function native_force_check() {
		if ( empty( $_GET['force-check'] ) ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sólo vacía cachés propias.
		self::$explicit = true;
		self::clear();
	}
	public static function force_check() {
		if ( ! self::can_update() ) wp_die( 'No autorizado.' );
		check_admin_referer( self::ACTION );
		self::$explicit = true;
		self::$failed = false;
		self::clear();
		self::refresh();
		$context = sanitize_key( wp_unslash( $_GET['digitalisimo_context'] ?? '' ) );
		$default = is_multisite() && 'network' === $context ? network_admin_url( 'plugins.php' ) : admin_url( 'plugins.php' );
		$back = wp_get_referer();
		wp_safe_redirect( add_query_arg( 'digitalisimo-elements-checked', self::$failed ? 'failed' : '1', $back ? $back : $default ) );
		exit;
	}

	public static function notice() {
		if ( empty( $_GET['digitalisimo-elements-checked'] ) || ! self::can_update() ) return;
		if ( 'failed' === sanitize_key( wp_unslash( $_GET['digitalisimo-elements-checked'] ) ) ) { echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( 'No se pudo consultar GitHub para DIGITALÍSIMO Elements: no respondió a tiempo. Se muestra la última versión conocida; vuelve a intentarlo en unos minutos.' ) . '</p></div>'; return; }
		$release = self::release();
		$pending = self::pending( $release );
		$message = $pending ? 'DIGITALÍSIMO Elements ' . $release['version'] . ( empty( $release['switch'] ) ? '' : ( empty( $release['b'] ) ? ' (el paquete de siempre)' : ' (paquete de la marca propia)' ) ) . ' está disponible para actualizar.' : 'DIGITALÍSIMO Elements está al día.';
		echo '<div class="notice notice-' . ( $pending ? 'warning' : 'success' ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}

	public static function clear() {
		delete_site_transient( self::CACHE_KEY );
		delete_site_transient( self::MANIFEST_CACHE );
		delete_site_transient( self::MANIFEST_RETRY );
		delete_site_transient( self::API_RETRY );
	}

	/**
	 * Consulta periódica (cada cinco minutos) y, tras clear(), «Buscar actualizaciones»: la versión propia se vuelve a leer y
	 * el índice compartido sólo se descarga de nuevo si nadie lo bajó en los últimos cuatro minutos (las consultas
	 * periódicas de los plugins Digitalisimo bajan un solo índice por vuelta, no uno cada una).
	 */
	public static function refresh() {
		delete_site_transient( self::CACHE_KEY );
		if ( false === get_site_transient( self::MANIFEST_FRESH ) ) delete_site_transient( self::MANIFEST_CACHE );
		$updates = get_site_transient( 'update_plugins' );
		if ( is_object( $updates ) && isset( $updates->checked ) && is_array( $updates->checked ) ) {
			set_site_transient( 'update_plugins', self::check( $updates ) );
		} else {
			wp_update_plugins();
		}
	}

	public static function clear_after_upgrade( $upgrader, $options ) {
		if ( 'update' === ( $options['action'] ?? '' ) && 'plugin' === ( $options['type'] ?? '' ) && in_array( self::file(), (array) ( $options['plugins'] ?? array() ), true ) ) self::clear();
	}

	private static function release() {
		$cached = get_site_transient( self::CACHE_KEY );
		if ( false !== $cached ) return (array) $cached;
		// Una lectura de update_plugins usa lo ya sabido: descargan el cron, WP-CLI, las consultas de WordPress y las acciones explícitas.
		if ( self::$offline && ! self::may_download() ) return self::known();
		$best = self::from_manifest();
		// La API sólo conoce los ZIP de siempre: con la versión B instalada, sin índice no se ofrece nada (volvería al de siempre).
		if ( ! $best && ! self::installed_b() ) $best = self::from_api();
		if ( $best ) {
			update_site_option( self::LAST_KNOWN, $best );
			set_site_transient( self::CACHE_KEY, $best, 10 * MINUTE_IN_SECONDS );
			return $best;
		}
		// GitHub no respondió o limitó las consultas: se conserva lo último encontrado y se reintenta pronto.
		self::$failed = true;
		$known = get_site_option( self::LAST_KNOWN, array() );
		$known = is_array( $known ) ? $known : array();
		set_site_transient( self::CACHE_KEY, $known, 2 * MINUTE_IN_SECONDS );
		return $known;
	}

	/**
	 * Puede consultar GitHub también al leer la caché de actualizaciones: el cron, WP-CLI, una acción explícita, las
	 * pantallas Plugins y Actualizaciones y una actualización en curso (update.php, o por AJAX desde Plugins o Temas),
	 * donde se mira y se instala la versión nueva (con 3 s y la espera compartida tras un fallo). El resto del escritorio, no.
	 */
	private static function may_download() {
		if ( self::$explicit || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) return true;
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) return in_array( (string) ( $_REQUEST['action'] ?? '' ), array( 'update-plugin', 'update-theme' ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sólo decide si se puede esperar a GitHub; WordPress valida la acción.
		return function_exists( 'is_admin' ) && is_admin() && in_array( (string) ( $GLOBALS['pagenow'] ?? '' ), array( 'plugins.php', 'update-core.php', 'update.php' ), true );
	}

	/**
	 * Lo ya sabido, sin red: el índice compartido si otro actualizador Digitalisimo lo bajó hace poco (el cron lo renueva
	 * cada cinco minutos) y la última versión encontrada, la más alta. No escribe nada.
	 */
	private static function known() {
		$manifest = get_site_transient( self::MANIFEST_CACHE );
		$best = is_array( $manifest ) ? self::entry( $manifest ) : array();
		$known = get_site_option( self::LAST_KNOWN, array() );
		// La más alta de las dos: el índice que otro bajó puede ser más nuevo, o haber vencido con la nueva ya conocida.
		if ( is_array( $known ) && ! empty( $known['version'] ) && ( empty( $best['version'] ) || version_compare( $known['version'], $best['version'], '>' ) ) ) $best = $known;
		return $best;
	}

	/** Una pantalla del escritorio no espera más de 3 s a GitHub; el cron y WP-CLI, hasta 10. */
	private static function timeout() { return self::$explicit || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ( defined( 'WP_CLI' ) && WP_CLI ) ? 10 : 3; }

	/** Versión de este plugin en el índice de la última Release; sólo acepta un ZIP suyo de este repositorio. */
	private static function from_manifest() {
		$manifest = get_site_transient( self::MANIFEST_CACHE );
		if ( ! is_array( $manifest ) ) {
			// GitHub falló hace menos de dos minutos (para cualquier plugin Digitalisimo): no se vuelve a intentar todavía.
			if ( ! self::$explicit && false !== get_site_transient( self::MANIFEST_RETRY ) ) return array();
			$response = wp_remote_get( self::MANIFEST_URL, array( 'timeout' => self::timeout(), 'redirection' => 5, 'headers' => array( 'Accept' => 'application/json', 'User-Agent' => 'Digitalisimo-Elements' ) ) );
			$manifest = is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
			if ( ! is_array( $manifest ) || empty( $manifest['plugins'] ) || ! is_array( $manifest['plugins'] ) ) {
				set_site_transient( self::MANIFEST_RETRY, 1, 2 * MINUTE_IN_SECONDS );
				return array();
			}
			set_site_transient( self::MANIFEST_CACHE, $manifest, 10 * MINUTE_IN_SECONDS );
			set_site_transient( self::MANIFEST_FRESH, time(), 4 * MINUTE_IN_SECONDS );
		}
		return self::entry( $manifest );
	}

	/** Entrada de este plugin en un índice ya descargado; sólo acepta un ZIP suyo de este repositorio. */
	private static function entry( array $manifest ) {
		$entry   = $manifest['plugins'][ self::SLUG ] ?? null;
		$version = is_array( $entry ) ? (string) ( $entry['version'] ?? '' ) : '';
		$package = is_array( $entry ) ? (string) ( $entry['url'] ?? '' ) : '';
		if ( ! preg_match( '/^\d+(?:\.\d+)+$/', $version ) || ! preg_match( '#^https://github\.com/' . preg_quote( self::REPOSITORY, '#' ) . '/releases/download/[A-Za-z0-9._-]+/' . self::SLUG . '-' . preg_quote( $version, '#' ) . '\.zip$#', $package ) ) return array();
		$release_url = (string) ( $manifest['release_url'] ?? '' );
		if ( 0 !== strpos( $release_url, 'https://github.com/' . self::REPOSITORY . '/releases' ) ) $release_url = 'https://github.com/' . self::REPOSITORY . '/releases';
		$main = array( 'version' => $version, 'package' => esc_url_raw( $package ), 'url' => esc_url_raw( $release_url ) );
		return self::pick( $main, self::entry_b( is_array( $entry['b'] ?? null ) ? $entry['b'] : array(), $release_url ) );
	}

	/** La versión B del índice (`plugins.digitalisimo-elements.b`): sólo un ZIP `digitalisimo-elements-b-<versión>.zip` de este repositorio. */
	private static function entry_b( array $b, $release_url ) {
		$version = (string) ( $b['version'] ?? '' );
		$package = (string) ( $b['url'] ?? '' );
		if ( ! preg_match( '/^\d+(?:\.\d+)+$/', $version ) || ! preg_match( '#^https://github\.com/' . preg_quote( self::REPOSITORY, '#' ) . '/releases/download/[A-Za-z0-9._-]+/' . self::SLUG . '-b-' . preg_quote( $version, '#' ) . '\.zip$#', $package ) ) return array();
		return array( 'version' => $version, 'package' => esc_url_raw( $package ), 'url' => esc_url_raw( (string) $release_url ) );
	}

	/** ¿Está instalado el paquete transformado de la versión B? (`marca/indice.php` y `marca/paquete.php` que no dice «normal»). */
	public static function installed_b() {
		$b = is_readable( __DIR__ . '/marca/indice.php' ) && ( ! class_exists( 'Digitalisimo_Elements_Core', false ) || ! method_exists( 'Digitalisimo_Elements_Core', 'package_kind' ) || 'normal' !== Digitalisimo_Elements_Core::package_kind( __DIR__ ) );
		return function_exists( 'apply_filters' ) ? (bool) apply_filters( 'digitalisimo_elements_updater_installed_b', $b ) : $b;
	}

	/**
	 * Qué se ofrece con el índice de una Release (B_MIN y entry_b()): con la versión B instalada, la B si es más nueva y, si
	 * la Release no trae B (su paquete no pasó las pruebas, o se retiró de la flota), el ZIP de siempre si es más nuevo; con
	 * el ZIP de siempre instalado, la B de la misma versión o más nueva que la del ZIP de siempre de la Release, como cambio
	 * de paquete (`switch`) aunque la versión sea la misma.
	 */
	private static function pick( array $main, array $b ) {
		$main += array( 'b' => false );
		// El sitio pidió quedarse en el ZIP de siempre: con la B instalada, volver a él aunque la versión sea la misma.
		if ( 'normal' === ( defined( self::PACKAGE_CONSTANT ) ? (string) constant( self::PACKAGE_CONSTANT ) : '' ) ) {
			return self::installed_b() && ! empty( $main['version'] ) && version_compare( $main['version'], DIGITALISIMO_ELEMENTS_VERSION, '>=' ) ? $main + array( 'switch' => true ) : $main;
		}
		if ( ! $b || ! version_compare( DIGITALISIMO_ELEMENTS_VERSION, self::B_MIN, '>=' ) ) return $main;
		$b += array( 'b' => true );
		if ( self::installed_b() ) return $b;
		if ( ! method_exists( 'Digitalisimo_Elements_Core', 'bridge_available' ) || ! Digitalisimo_Elements_Core::bridge_available() ) return $main;
		if ( ! empty( $main['version'] ) && version_compare( $main['version'], $b['version'], '>' ) ) return $main;
		if ( ! version_compare( $b['version'], DIGITALISIMO_ELEMENTS_VERSION, '>=' ) ) return $main;
		return $b + array( 'switch' => true );
	}

	/** ¿Hay algo que instalar? Una versión más nueva o el cambio de paquete (del ZIP de siempre a la B, o al revés). */
	private static function pending( $release ) {
		if ( ! is_array( $release ) || empty( $release['version'] ) || empty( $release['package'] ) ) return false;
		return version_compare( $release['version'], DIGITALISIMO_ELEMENTS_VERSION, '>' ) || ( ! empty( $release['switch'] ) && self::installed_b() !== ! empty( $release['b'] ) );
	}

	/** Respaldo por la API de GitHub (sujeta a su límite de consultas): el asset más reciente de este plugin. */
	private static function from_api() {
		if ( ! self::$explicit && false !== get_site_transient( self::API_RETRY ) ) return array();
		$response = wp_remote_get( 'https://api.github.com/repos/' . self::REPOSITORY . '/releases?per_page=50', array( 'timeout' => self::timeout(), 'headers' => array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'Digitalisimo-Elements' ) ) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			set_site_transient( self::API_RETRY, 1, 2 * MINUTE_IN_SECONDS );
			return array();
		}
		$best = array();
		foreach ( (array) json_decode( wp_remote_retrieve_body( $response ), true ) as $release ) {
			if ( ! is_array( $release ) || ! empty( $release['draft'] ) || ! empty( $release['prerelease'] ) ) continue;
			foreach ( (array) ( $release['assets'] ?? array() ) as $asset ) {
				if ( ! preg_match( '/^digitalisimo-elements-([0-9.]+)\.zip$/', (string) ( $asset['name'] ?? '' ), $match ) ) continue;
				if ( ! empty( $best['version'] ) && ! version_compare( $match[1], $best['version'], '>' ) ) continue;
				$best = array( 'version' => $match[1], 'package' => esc_url_raw( $asset['browser_download_url'] ?? '' ), 'url' => esc_url_raw( $release['html_url'] ?? '' ) );
			}
		}
		return $best;
	}

	/** Ficha de «Ver detalles»: sin ella WordPress la pide a wordpress.org, que no conoce este plugin y responde con un error. */
	public static function info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || self::SLUG !== ( $args->slug ?? '' ) ) return $result;
		// «Ver detalles» consulta como acción explícita sólo mientras arma su ficha.
		$was = self::$explicit;
		self::$explicit = true;
		$release = self::release();
		self::$explicit = $was;
		$version = (string) ( $release['version'] ?? DIGITALISIMO_ELEMENTS_VERSION );
		return (object) array( 'name' => 'DIGITALÍSIMO Elements', 'slug' => self::SLUG, 'version' => $version, 'author' => 'Digitalísimo', 'homepage' => 'https://digitalisimo.mx', 'download_link' => (string) ( $release['package'] ?? '' ), 'requires' => '6.8', 'requires_php' => '8.0', 'sections' => array( 'changelog' => '<p>Versión ' . esc_html( $version ) . ' publicada.</p>' ) );
	}

	public static function uri_update( $update, $plugin_data, $plugin_file, $locales ) {
		if ( self::file() !== $plugin_file ) return $update;
		$release = self::release();
		if ( ! self::pending( $release ) ) return false;
		return array( 'slug' => 'digitalisimo-elements', 'version' => $release['version'], 'package' => $release['package'], 'url' => $release['url'], 'requires_php' => '8.0', 'autoupdate' => true );
	}

	public static function auto_update( $update, $item ) { return isset( $item->plugin ) && self::file() === $item->plugin ? true : $update; }

	/** Lectura de update_plugins (cada pantalla del escritorio): la misma entrada con lo ya sabido, sin esperar a GitHub. */
	public static function check_known( $transient ) {
		self::$offline = true;
		try {
			return self::check( $transient );
		} finally {
			self::$offline = false;
		}
	}

	public static function check( $transient ) {
		// Una caché ausente o aún incompleta debe quedar en manos de WordPress.
		if ( ! is_object( $transient ) || ! isset( $transient->checked ) || ! is_array( $transient->checked ) ) return $transient;
		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) $transient->response = array();
		if ( ! isset( $transient->no_update ) || ! is_array( $transient->no_update ) ) $transient->no_update = array();
		$transient->checked[ self::file() ] = DIGITALISIMO_ELEMENTS_VERSION;
		$release = self::release();
		if ( empty( $release['version'] ) || empty( $release['package'] ) ) return $transient;
		$pending = self::pending( $release );
		$item = (object) array( 'id' => 'https://github.com/danbutanda/digitalisimo-plugin/digitalisimo-elements', 'slug' => 'digitalisimo-elements', 'plugin' => self::file(), 'new_version' => $pending ? $release['version'] : DIGITALISIMO_ELEMENTS_VERSION, 'url' => $release['url'], 'package' => $pending ? $release['package'] : '', 'tested' => get_bloginfo( 'version' ), 'requires' => '6.8', 'requires_php' => '8.0', 'autoupdate' => true );
		if ( $pending ) { unset( $transient->no_update[ self::file() ] ); $transient->response[ self::file() ] = $item; }
		else { unset( $transient->response[ self::file() ] ); $transient->no_update[ self::file() ] = $item; }
		return $transient;
	}
}
