<?php
/**
 * Sin rastro del proveedor del núcleo incluido: ni enlaces, ni vídeos, ni cuentas, ni servicios, ni peticiones.
 *
 * El núcleo se distribuye sin cambios y trae accesos a la cuenta, la biblioteca, los kits, la nube y la IA del
 * proveedor, telemetría, novedades, ayuda y promociones remotas. Con el núcleo incluido todo eso se retira en
 * tiempo de ejecución, sin editar `elementor/`:
 *  - un escudo en `pre_http_request` corta toda petición del constructor hacia los dominios del proveedor (con
 *    respuestas válidas donde el núcleo las necesita para no romper, como la información de la biblioteca, sin la
 *    cual desaparecerían también las plantillas locales);
 *  - las cachés de datos remotos se sirven vacías desde aquí, así que el núcleo nunca las pide;
 *  - telemetría, IA, cuentas, biblioteca y kits remotos, Angie, novedades, ayuda, avisos y sugerencias de productos
 *    del proveedor quedan apagados o fuera de la interfaz (assets/digitalisimo/vendor-free.js y identity.css).
 * Lo que se pierde exige una cuenta del proveedor; lo local (plantillas, kits en ZIP, Plantillas de red de
 * DIGITALÍSIMO Tools) sigue igual. Con el plugin Elementor original activo nada de esto corre: manda él.
 */
defined( 'ABSPATH' ) || exit;

final class Digitalisimo_Elements_Vendor_Free {
	const SCRIPT = 'digitalisimo-elements-vendor-free';

	/** Guarda temprana (assets/digitalisimo/vendor-early.js): en la cabecera, antes que los scripts del núcleo. */
	const EARLY = 'digitalisimo-elements-vendor-early';

	/**
	 * Dominios del proveedor del núcleo y de PRO Elements (también sus subdominios). Los de los complementos que
	 * sustituye DIGITALÍSIMO Migración no se nombran aquí: Elements no los contiene ni los pide (el empaquetado aborta si
	 * su ZIP los menciona), y la auditoría de marca los vigila desde tests/playground/brand-audit/vendors.json.
	 */
	const HOSTS = array( 'elementor.com', 'elementor.cloud', 'elementor.red', 'elementor.io', 'mxpnl.com', 'proelements.org' );

	/** Vídeos promocionales del proveedor que el núcleo usa como valor por defecto o de ejemplo. */
	const VIDEOS = '#XHOmBV4js_E|235215203|x6tqhqb|ZCAOzTNk#';

	/** Telemetría que el núcleo envía a un tercero: se corta sólo si la pide el constructor. */
	const CALLER_HOSTS = array( 'mixpanel.com' );

	/** Cachés de datos remotos del núcleo (EditorAssetsAPI). Se sirven vacías: el núcleo nunca las pide. */
	const REMOTE_CACHES = array(
		'_elementor_home_screen_data',
		'_elementor_notifications_data',
		'_elementor_apps_data',
		'_elementor_free_to_pro_upsell',
		'_elementor_v4_promotions',
		'_elementor_mixpanel_config',
		'_elementor_ab_testing_data',
		'elementor_plugins_page_assets_data',
		'elementor_side_menu_assets_data',
		'elementor_conversion_banner_assets_data',
		'elementor_pointer_assets_data',
		'elementor_connect_page_assets_data',
	);

	/** Experimentos que sólo sirven al proveedor (comentarios, guía de inicio, eventos de telemetría). */
	const EXPERIMENTS_OFF = array( 'in_editor_feedback', 'launchpad-checklist', 'editor_events' );

	/** Avisos de administración del proveedor que se dan por vistos. */
	const NOTICES = array( 'api_notice', 'api_upgrade_plugin', 'tracker', 'tracker_last_update', 'rate_us_feedback', 'role_manager_promote', 'plugin_image_optimization', 'ally_pages_promotion' );

	/** Sugerencias del editor que promocionan productos del proveedor. */
	const HINTS = array( 'image-optimization-once', 'image-optimization-once-media-modal', 'image_optimizer_hint', 'image-optimization-media-modal', 'ally_heading_notice' );

	/** Pantallas ocultas que llevan a la cuenta o a servicios del proveedor. */
	const PAGES = array( 'elementor-connect', 'e-site-planner-password-generator', 'go_elementor_pro', 'elementor-one-upgrade', 'elementor-apps' );

	/** Rutas REST de conexión, comentarios y permisos para servicios del proveedor. */
	const REST_ROUTES = '#^/(elementor/v1/library/connect|elementor/v1/angie|elementor-ai/v1|elementor-one/v1/(top-bar/feedback|feedback))#';

	/** Hosts donde viven los vídeos de VIDEOS: el identificador sólo cuenta en una dirección de vídeo. */
	const VIDEO_HOSTS = '#(^|\.)(youtube\.com|youtu\.be|youtube-nocookie\.com|vimeo\.com|dailymotion\.com|videopress\.com)$#i';

	/**
	 * Plantillas del núcleo (`<script type="text/template">`) con enlaces, insignias o direcciones del proveedor. Sólo
	 * se limpian éstas, nunca el contenido del usuario. tests/elements-vendor-guard.php falla si una versión nueva del
	 * núcleo añade otra plantilla con una dirección del proveedor.
	 */
	const TEMPLATES = array(
		'tmpl-elementor-template-library-save-template',
		'tmpl-elementor-template-library-save-template-variant-b',
		'tmpl-elementor-template-library-import',
		'tmpl-elementor-template-library-templates-empty',
		'tmpl-elementor-global-styles-dialog',
		'tmpl-elementor-panel-categories',
		'tmpl-elementor-panel-global',
		'tmpl-elementor-panel-revisions-no-revisions',
		'tmpl-elementor-beta-tester',
	);

	/** Scripts cuyos datos localizados (wp_localize_script, sin filtro propio) traen direcciones del proveedor. */
	const LOCALIZED = array( 'e-react-promotions', 'editor-one-sidebar-navigation' );

	/**
	 * Datos del usuario dentro de la configuración del editor: su contenido, los ajustes de la página, los
	 * disparadores y reglas de un popup (`displaySettings`), las condiciones de una plantilla del Theme Builder y sus
	 * preferencias. El editor los reenvía al guardar: uno vaciado aquí se perdería. Un enlace que el usuario puso
	 * hacia esos dominios es suyo y nunca se toca.
	 */
	const EDITOR_USER_DATA = array(
		array( 'initial_document', 'elements' ),
		array( 'initial_document', 'settings', 'settings' ),
		array( 'initial_document', 'displaySettings', '*', 'settings' ),
		array( 'initial_document', 'theme_builder', 'settings' ),
		array( 'settings', '*', 'settings' ),
	);

	/** Datos del usuario dentro de la configuración de la App: el historial de kits importados. */
	const APP_USER_DATA = array(
		array( 'importSessions' ),
		array( 'lastImportedSession' ),
		array( '*', 'importSessions' ),
		array( '*', 'lastImportedSession' ),
	);

	public static function init() {
		if ( ! class_exists( 'Digitalisimo_Elements_Core' ) || ! Digitalisimo_Elements_Core::bundled() ) {
			return;
		}
		add_filter( 'pre_http_request', array( __CLASS__, 'shield' ), 1, 3 );
		add_filter( 'http_request_args', array( __CLASS__, 'user_agent' ), 99, 2 );
		foreach ( self::REMOTE_CACHES as $option ) {
			add_filter( 'pre_option_' . $option, array( __CLASS__, 'empty_remote_cache' ) );
		}
		add_filter( 'pre_option_elementor_allow_tracking', array( __CLASS__, 'no' ) );
		add_filter( 'pre_option_elementor_tracker_notice', array( __CLASS__, 'one' ) );
		// Programa beta: su boletín es del proveedor y sus versiones serían las del plugin Elementor original.
		add_filter( 'pre_option_elementor_beta', array( __CLASS__, 'no' ) );
		add_action( 'current_screen', array( __CLASS__, 'no_beta_tester' ), 20 );
		foreach ( self::EXPERIMENTS_OFF as $experiment ) {
			add_filter( 'pre_option_elementor_experiment-' . $experiment, array( __CLASS__, 'inactive' ) );
		}
		// IA del constructor: es un servicio del proveedor con su propia cuenta.
		add_filter( 'get_user_option_elementor_enable_ai', array( __CLASS__, 'zero' ) );
		add_filter( 'elementor/admin/show_beta_tester', '__return_false' );
		add_filter( 'elementor_one/upgrade_available', '__return_false', PHP_INT_MAX );
		add_filter( 'get_user_metadata', array( __CLASS__, 'user_meta' ), 10, 4 );
		add_filter( 'rest_endpoints', array( __CLASS__, 'rest_endpoints' ) );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'rest_pre_dispatch' ), 10, 3 );
		add_filter( 'wp_redirect', array( __CLASS__, 'redirect' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'pages' ), 0 );
		add_action( 'elementor/init', array( __CLASS__, 'core_ready' ), 20 );
		add_action( 'elementor/admin/after_create_settings/elementor-tools', array( __CLASS__, 'tools_tabs' ) );
		add_action( 'admin_post_elementor_rollback', array( __CLASS__, 'no_rollback' ), 0 );
		add_action( 'wp_ajax_elementor_element_manager_get_admin_app_data', array( __CLASS__, 'element_manager_buffer' ), 0 );
		add_filter( 'elementor/finder/categories', array( __CLASS__, 'finder' ) );
		add_filter( 'elementor/editor-one/menu/excluded_level4_slugs', array( __CLASS__, 'menu_slugs' ) );
		add_filter( 'elementor/editor-one/menu/excluded_level3_slugs', array( __CLASS__, 'menu_slugs' ) );
		add_filter( 'elementor/document/config', array( __CLASS__, 'document_config' ), 20 );
		add_filter( 'elementor/editor/localize_settings', array( __CLASS__, 'editor_settings' ), 20 );
		// Datos localizados del núcleo: común (todas las pantallas), administración y App (también su cargador).
		add_filter( 'elementor/common/localize_settings', array( __CLASS__, 'common_settings' ), 99 );
		add_filter( 'elementor/admin/localize_settings', array( __CLASS__, 'admin_settings' ), 99 );
		add_action( 'elementor/common/after_register_scripts', array( __CLASS__, 'app_config' ), 1 );
		// Plantillas del núcleo: se limpian justo antes de imprimirse (el núcleo las imprime con prioridad 10).
		foreach ( array( 'elementor/editor/footer', 'admin_footer', 'wp_footer' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'templates' ), 9 );
		}
		add_filter( 'elementor/editor/v2/packages', array( __CLASS__, 'editor_packages' ), 20 );
		add_action( 'elementor/editor/after_enqueue_scripts', array( __CLASS__, 'editor_scripts' ), 20 );
		add_action( 'elementor/editor/v2/scripts/enqueue', array( __CLASS__, 'editor_scripts' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_script' ), 100 );
		add_action( 'elementor/app/init', array( __CLASS__, 'admin_script' ) );
		add_action( 'elementor/element/video/section_video/before_section_end', array( __CLASS__, 'video_defaults' ) );
		add_filter( 'elementor/atomic-widgets/props-schema', array( __CLASS__, 'atomic_defaults' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'plugin_row_meta' ), 20, 2 );
		// SDK de novedades del proveedor (wp-notifications-package): lo instancia Hello (y cualquier producto suyo) con la
		// copia del núcleo incluido; sin esto, cada 12 h en `admin_init`, al dejar el tema y al desactivar un plugin pide
		// sus novedades al proveedor (api/v1/notifications; el escudo la corta, pero antes genera la clave de conexión).
		add_action( 'admin_init', array( __CLASS__, 'drop_notifications' ), 0, 0 );
		add_action( 'switch_theme', array( __CLASS__, 'drop_notifications' ), 0, 0 );
		add_action( 'deactivate_plugin', array( __CLASS__, 'drop_plugin_notifications' ), 0, 1 );
	}

	/** Clase del SDK de novedades del proveedor que traen el núcleo, Hello y otros productos suyos. */
	const NOTIFICATIONS_SDK = 'Elementor\\WPNotificationsPackage\\V120\\Notifications';

	/** Métodos del SDK que piden novedades (o avisan de una baja) al proveedor, por gancho. */
	const NOTIFICATIONS_CALLS = array( 'admin_init' => 'refresh_notifications', 'switch_theme' => 'on_theme_deactivated', 'deactivate_' => 'on_plugin_deactivated' );

	/**
	 * ¿La clase del SDK cargada es la copia del núcleo incluido? Sólo entonces es una petición del constructor (como
	 * decide from_builder() en el escudo); si la cargó un producto del proveedor que el administrador instaló con su
	 * propia copia, sigue funcionando como siempre.
	 */
	public static function bundled_notifications_sdk() {
		if ( ! class_exists( self::NOTIFICATIONS_SDK, false ) ) {
			return false;
		}
		$file = wp_normalize_path( (string) ( new ReflectionClass( self::NOTIFICATIONS_SDK ) )->getFileName() );
		return 0 === strpos( $file, wp_normalize_path( dirname( DIGITALISIMO_ELEMENTS_FILE ) ) . '/' );
	}

	/** Quita del gancho en curso (o del indicado) los métodos del SDK que piden al proveedor. Devuelve cuántos quitó. */
	public static function drop_notifications( $hook = null ) {
		global $wp_filter;
		$hook   = null === $hook ? current_filter() : (string) $hook;
		$method = self::NOTIFICATIONS_CALLS[ 0 === strpos( $hook, 'deactivate_' ) ? 'deactivate_' : $hook ] ?? '';
		if ( '' === $method || ! isset( $wp_filter[ $hook ] ) || ! is_object( $wp_filter[ $hook ] ) || ! self::bundled_notifications_sdk() ) {
			return 0;
		}
		$dropped = 0;
		foreach ( (array) $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
			foreach ( (array) $callbacks as $callback ) {
				$function = $callback['function'] ?? null;
				if ( is_array( $function ) && isset( $function[0], $function[1] ) && is_a( $function[0], self::NOTIFICATIONS_SDK ) && $method === $function[1] ) {
					$dropped += remove_action( $hook, $function, $priority ) ? 1 : 0;
				}
			}
		}
		return $dropped;
	}

	/** `deactivate_plugin`: la baja que el SDK avisaría en `deactivate_{plugin}`. */
	public static function drop_plugin_notifications( $plugin ) {
		return self::drop_notifications( 'deactivate_' . $plugin );
	}

	/**
	 * ¿La URL va a un dominio del proveedor? Las del propio sitio nunca: uno alojado en un subdominio del proveedor
	 * (`mi-sitio.elementor.cloud`) sigue siendo del usuario, con sus enlaces, redirecciones y peticiones.
	 */
	public static function vendor_url( $url ) {
		$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return false;
		}
		foreach ( self::HOSTS as $vendor ) {
			if ( $host === $vendor || substr( $host, -strlen( $vendor ) - 1 ) === '.' . $vendor ) {
				return ! self::own_host( $host );
			}
		}
		return false;
	}

	/** ¿Es el host del sitio en curso o de la red? Se calcula en cada llamada: switch_to_blog() cambia de sitio. */
	private static function own_host( $host ) {
		foreach ( array( 'home_url', 'site_url', 'network_home_url' ) as $function ) {
			if ( function_exists( $function ) && strtolower( (string) wp_parse_url( (string) $function(), PHP_URL_HOST ) ) === $host ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * ¿La pide el constructor (núcleo incluido o derivado de PRO), y no otro plugin? Decide el primer archivo de la
	 * pila que no es de WordPress ni de esta clase: quien llamó a wp_remote_*() o a wp_redirect().
	 */
	private static function from_builder() {
		$dir = wp_normalize_path( dirname( DIGITALISIMO_ELEMENTS_FILE ) ) . '/';
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- sólo identifica al llamador.
			$file = isset( $frame['file'] ) ? wp_normalize_path( $frame['file'] ) : '';
			if ( '' === $file || __FILE__ === $frame['file'] || false !== strpos( $file, '/wp-includes/' ) || false !== strpos( $file, '/wp-admin/' ) ) {
				continue;
			}
			return 0 === strpos( $file, $dir );
		}
		return false;
	}

	/**
	 * Escudo: ninguna petición del constructor (núcleo incluido o derivado de PRO) sale hacia el proveedor. Donde el núcleo necesita una respuesta para
	 * seguir funcionando se la da vacía y válida; donde un error provocaría `wp_die()` (aplicaciones de cuenta) se
	 * responde 403; lo demás, error.
	 */
	public static function shield( $pre, $args, $url ) {
		if ( false !== $pre ) {
			return $pre;
		}
		$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
		$telemetry = false;
		foreach ( self::CALLER_HOSTS as $caller_host ) {
			if ( $host === $caller_host || substr( $host, -strlen( $caller_host ) - 1 ) === '.' . $caller_host ) {
				$telemetry = true;
			}
		}
		if ( ( ! $telemetry && ! self::vendor_url( $url ) ) || ! self::from_builder() ) {
			// Un plugin del proveedor que el administrador instale por su cuenta sigue funcionando: sólo se corta lo
			// que pide el constructor.
			return $pre;
		}
		$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		if ( false !== strpos( $path, '/api/v1/templates/info' ) ) {
			// Sin esta respuesta el modal de plantillas tampoco mostraría las plantillas locales; el listado REST espera
			// la lista de categorías de bloques (templates.php, reorder_categories).
			return self::response( 200, array( 'types_data' => array( 'block' => array( 'categories' => array() ) ) ) );
		}
		if ( false !== strpos( $path, '/api/v2/info' ) ) {
			return self::response( 200, array( 'digitalisimo' => true ) );
		}
		if ( preg_match( '#/(connect|api/connect|api/v1/kits-library|api/v2/ai|api/v1/cloud|cloud-library)#', $path ) || 0 === strpos( $host, 'cloud-library.' ) || 0 === strpos( $host, 'ms-' ) ) {
			// Las aplicaciones de cuenta del núcleo hacen wp_die() ante un WP_Error; un 401 borraría datos y relanzaría
			// la autorización. Un 403 las deja en «sin acceso».
			return self::response( 403, array( 'message' => 'not_available' ) );
		}
		return new WP_Error( 'digitalisimo_vendor_free', 'DIGITALÍSIMO Elements no se conecta con servicios externos del constructor.' );
	}

	private static function response( $code, $body ) {
		return array(
			'headers'  => array( 'content-type' => 'application/json' ),
			'body'     => wp_json_encode( $body ),
			'response' => array( 'code' => $code, 'message' => 200 === $code ? 'OK' : 'Forbidden' ),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/** Caché remota vigente y vacía: el núcleo la lee y no pide nada (EditorAssetsAPI::get_transient). */
	public static function empty_remote_cache() {
		return array( 'timeout' => 4102444800, 'value' => '[]' );
	}

	public static function no() {
		return 'no';
	}

	public static function one() {
		return '1';
	}

	public static function zero() {
		return '0';
	}

	public static function inactive() {
		return 'inactive';
	}

	/** Avisos y sugerencias del proveedor: vistos y descartados para todo usuario. */
	public static function user_meta( $value, $object_id, $meta_key, $single ) {
		if ( 'elementor_admin_notices' !== $meta_key && 'elementor_dismissed_editor_notices' !== $meta_key ) {
			return $value;
		}
		remove_filter( 'get_user_metadata', array( __CLASS__, 'user_meta' ), 10 );
		$stored = get_user_meta( $object_id, $meta_key, true );
		add_filter( 'get_user_metadata', array( __CLASS__, 'user_meta' ), 10, 4 );
		$stored = is_array( $stored ) ? $stored : array();
		if ( 'elementor_admin_notices' === $meta_key ) {
			foreach ( self::NOTICES as $notice ) {
				$stored[ $notice ] = array( 'is_viewed' => true, 'meta' => array() );
			}
		} else {
			$stored = array_values( array_unique( array_merge( $stored, self::HINTS ) ) );
		}
		return $single ? array( $stored ) : array( $stored );
	}

	/** Rutas REST de conexión con la cuenta, comentarios y permisos de servicios del proveedor. */
	public static function rest_endpoints( $endpoints ) {
		// Una sola pasada de preg_grep() sobre las rutas: el filtro corre en cada despacho REST (unas 60 veces al abrir el
		// editor de bloques) y un preg_match() por ruta en PHP costaba varias veces más.
		foreach ( preg_grep( self::REST_ROUTES, array_map( 'strval', array_keys( (array) $endpoints ) ) ) as $route ) {
			unset( $endpoints[ $route ] );
		}
		return $endpoints;
	}

	/** Las novedades de la barra superior se piden al proveedor en cada carga: aquí se responden vacías. */
	public static function rest_pre_dispatch( $result, $server, $request ) {
		if ( null === $result && is_object( $request ) && method_exists( $request, 'get_route' ) && 0 === strpos( (string) $request->get_route(), '/elementor-one/v1/top-bar/notifications' ) ) {
			return new WP_REST_Response( array(), 200 );
		}
		return $result;
	}

	/**
	 * Una redirección del constructor hacia el proveedor lleva a la página propia; la de cualquier otro código (un
	 * enlace de afiliado de otro plugin, el frontal) no cambia, como en el escudo. La del núcleo hacia su asistente de
	 * configuración tras activarlo (`page=elementor-app#onboarding`: cuenta, planes y tema del proveedor) lleva al
	 * Inicio rápido propio.
	 */
	public static function redirect( $location ) {
		if ( ! function_exists( 'admin_url' ) ) {
			return $location;
		}
		if ( self::vendor_url( $location ) && self::from_builder() ) {
			return admin_url( 'admin.php?page=digitalisimo-elements-about' );
		}
		return self::onboarding_url( $location ) ? admin_url( 'admin.php?page=elementor' ) : $location;
	}

	/** ¿La dirección abre el asistente de configuración del núcleo en la App? */
	public static function onboarding_url( $location ) {
		return (bool) preg_match( '#[?&]page=elementor-app(&[^\#]*)?\#/?onboarding\b#i', (string) $location );
	}

	/** Pantallas ocultas de cuenta, Site Planner, mejoras y apps del proveedor: a la página propia. */
	public static function pages() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sólo decide adónde ir.
		if ( in_array( $page, self::PAGES, true ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=digitalisimo-elements-about' ) );
			exit;
		}
	}

	/**
	 * Con el núcleo listo: fuera las fuentes remota y en la nube de la biblioteca (quedan «Mis plantillas»), la
	 * telemetría programada y las promociones del módulo de promociones.
	 */
	public static function core_ready() {
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->templates_manager ) ) {
			\Elementor\Plugin::$instance->templates_manager->unregister_source( 'remote' );
			\Elementor\Plugin::$instance->templates_manager->unregister_source( 'cloud' );
		}
		$creation = class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->modules_manager ) ? \Elementor\Plugin::$instance->modules_manager->get_modules( 'widget-creation' ) : null;
		if ( $creation ) {
			remove_action( 'elementor/elements/categories_registered', array( $creation, 'maybe_register_custom_widgets_category_fallback' ), 100 );
		}
		if ( function_exists( 'wp_next_scheduled' ) && wp_next_scheduled( 'elementor/tracker/send_event' ) ) {
			wp_clear_scheduled_hook( 'elementor/tracker/send_event' );
		}
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			// Sin lista de versiones: el núcleo la pediría a wordpress.org para ofrecer «revertir».
			add_filter( 'pre_transient_elementor_rollback_versions_' . ELEMENTOR_VERSION, array( __CLASS__, 'no_versions' ) );
		}
		self::forget_vendor_data();
	}

	public static function no_versions() {
		return array();
	}

	/**
	 * Sin la ventana del programa beta (boletín del proveedor): el núcleo la engancha en `current_screen` (prioridad
	 * 10) en Inicio rápido y Herramientas; aquí se desengancha su plantilla y su script.
	 */
	public static function no_beta_tester() {
		$admin = class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->admin ) ? \Elementor\Plugin::$instance->admin : null;
		if ( is_object( $admin ) ) {
			remove_action( 'admin_head', array( $admin, 'add_beta_tester_template' ) );
			remove_action( 'admin_enqueue_scripts', array( $admin, 'enqueue_beta_tester_scripts' ) );
		}
	}

	/**
	 * Herramientas: fuera «Control de versiones» (revertir instalaría el plugin Elementor original del directorio sobre
	 * el núcleo incluido; las versiones del constructor llegan con DIGITALÍSIMO Elements) y «Sincronizar biblioteca»
	 * (la biblioteca remota del proveedor ya no existe).
	 */
	public static function tools_tabs( $page ) {
		if ( ! is_object( $page ) || ! class_exists( '\Elementor\Settings_Page' ) || ! property_exists( '\Elementor\Settings_Page', 'tabs' ) ) {
			return;
		}
		$strip = function () {
			if ( is_array( $this->tabs ) ) {
				unset( $this->tabs['versions'], $this->tabs['general']['sections']['tools']['fields']['reset_api_data'] );
			}
		};
		\Closure::bind( $strip, $page, '\Elementor\Settings_Page' )();
	}

	/** Una petición de revertir que llegue igualmente (enlace guardado, otra pestaña) no reinstala nada. */
	public static function no_rollback() {
		wp_die( esc_html( 'Con el núcleo incluido, las versiones del constructor llegan con las actualizaciones de DIGITALÍSIMO Elements.' ), '', array( 'response' => 403, 'back_link' => true ) );
	}

	/** Administrador de elementos: su respuesta trae enlaces de mejora del proveedor; salen sin tocar lo demás. */
	public static function element_manager_buffer() {
		ob_start( array( __CLASS__, 'strip_promotion_urls' ) );
	}

	public static function strip_promotion_urls( $output ) {
		$data = json_decode( (string) $output, true );
		if ( ! is_array( $data ) || ! isset( $data['data']['promotion_data'] ) ) {
			return $output;
		}
		$data['data']['promotion_data'] = self::strip_vendor_urls( $data['data']['promotion_data'] );
		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $data ) : json_encode( $data );
		return is_string( $json ) ? $json : $output;
	}

	/** Una sola vez por versión: cachés remotas guardadas y tokens de cuenta del proveedor fuera de la base de datos. */
	private static function forget_vendor_data() {
		if ( DIGITALISIMO_ELEMENTS_VERSION === get_option( 'digitalisimo_elements_vendor_free' ) ) {
			return;
		}
		global $wpdb;
		foreach ( array_merge( self::REMOTE_CACHES, array( 'elementor_remote_info_library', 'elementor_remote_info_feed_data' ) ) as $option ) {
			delete_option( $option );
		}
		foreach ( array( 'elementor_remote_kits', 'elementor_remote_kits_taxonomies', 'elementor_migrations_manifest' ) as $transient ) {
			delete_transient( $transient );
		}
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_elementor\\_remote\\_info\\_api\\_data\\_%' OR option_name LIKE '\\_transient\\_timeout\\_elementor\\_remote\\_info\\_api\\_data\\_%' OR option_name LIKE '\\_elementor\\_onboarding\\_strings\\_%' OR option_name LIKE 'elementor\\_one\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- limpieza única de datos del proveedor.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s OR meta_key = %s", $wpdb->esc_like( $wpdb->get_blog_prefix() . 'elementor_connect_' ) . '%', 'elementor_connect_common_data' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tokens de cuenta del proveedor.
		update_option( 'digitalisimo_elements_vendor_free', DIGITALISIMO_ELEMENTS_VERSION, true );
	}

	/** Buscador del editor: sin «Base de conocimientos», apps ni kits del proveedor. */
	public static function finder( $categories ) {
		if ( is_array( $categories ) ) {
			unset( $categories['general']['items']['knowledge-base'], $categories['general']['items']['kit-library'], $categories['site']['items']['apps'] );
		}
		return $categories;
	}

	/** Menú del constructor: sin la biblioteca de kits del proveedor (importar kits en ZIP sigue en Herramientas). */
	public static function menu_slugs( $slugs ) {
		$slugs   = (array) $slugs;
		$slugs[] = 'elementor-app#/kit-library';
		if ( class_exists( '\Elementor\Plugin' ) && ! empty( \Elementor\Plugin::$instance->app ) ) {
			// Mismo cálculo que el elemento de menú del núcleo (editor-one-website-templates-menu.php), en sus dos formas.
			$full    = add_query_arg( array( 'return_to' => esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), 'source' => 'wp_db_templates_menu' ), \Elementor\Plugin::$instance->app->get_base_url() ) . '#/kit-library'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- se sanea igual que el núcleo.
			$slugs[] = $full;
			$parts   = wp_parse_url( $full );
			$slugs[] = basename( $parts['path'] ?? '' ) . ( empty( $parts['query'] ) ? '' : '?' . $parts['query'] ) . ( empty( $parts['fragment'] ) ? '' : '#' . $parts['fragment'] );
		}
		return $slugs;
	}

	/**
	 * Documento del editor (configuración adicional que el núcleo fusiona): biblioteca abierta en «Mis plantillas» y
	 * sin el enlace de ayuda del proveedor. Los «Need help» de cada widget los retira vendor-free.js.
	 */
	public static function document_config( $config ) {
		$config                                    = is_array( $config ) ? $config : array();
		$config['remoteLibrary']['default_route'] = 'templates/my-templates';
		$config['panel']['needHelpUrl']           = '';
		return $config;
	}

	/**
	 * Ajustes del editor: sin accesos a la cuenta, ayuda, documentación ni vídeos del proveedor (también los «Learn
	 * more» de las descripciones de los controles y el vídeo de ejemplo de los fondos). El contenido del usuario, los
	 * ajustes de la página y sus preferencias viajan en la misma configuración y no se tocan (EDITOR_USER_DATA).
	 */
	public static function editor_settings( $settings ) {
		if ( ! is_array( $settings ) ) {
			return $settings;
		}
		// La barra superior del editor lee estas claves sin comprobar que existan: se conservan, vacías.
		if ( isset( $settings['user']['top_bar'] ) && is_array( $settings['user']['top_bar'] ) ) {
			foreach ( array_keys( $settings['user']['top_bar'] ) as $key ) {
				$settings['user']['top_bar'][ $key ] = '';
			}
		}
		return self::strip_vendor_urls( $settings, self::EDITOR_USER_DATA );
	}

	/** Configuración común (todas las pantallas del constructor y el frontal): sin planes ni mejoras del proveedor. */
	public static function common_settings( $config ) {
		return is_array( $config ) ? self::strip_vendor_urls( $config ) : $config;
	}

	/** Configuración de la administración: los avisos de los experimentos llegan sin su «Learn more» del proveedor. */
	public static function admin_settings( $settings ) {
		return is_array( $settings ) ? self::strip_vendor_urls( $settings ) : $settings;
	}

	/**
	 * Configuración de la App (la imprime su cargador en cada pantalla y la propia App): sin la mejora del Theme Builder,
	 * los planes de la biblioteca de kits ni las direcciones del asistente de configuración (Site Planner, planes). Se
	 * limpia la de la App y la de cada componente justo antes de imprimirse; el historial de kits importados es del
	 * usuario y no se toca (APP_USER_DATA).
	 */
	public static function app_config() {
		$app = class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->app ) ? \Elementor\Plugin::$instance->app : null;
		if ( ! is_object( $app ) ) {
			return;
		}
		self::strip_settings( $app );
		if ( method_exists( $app, 'get_components' ) ) {
			foreach ( (array) $app->get_components() as $component ) {
				self::strip_settings( $component );
			}
		}
	}

	/** Ajustes de un objeto del núcleo (get_settings/set_settings) sin direcciones del proveedor. */
	public static function strip_settings( $object ) {
		if ( ! is_object( $object ) || ! method_exists( $object, 'get_settings' ) || ! method_exists( $object, 'set_settings' ) ) {
			return;
		}
		$settings = $object->get_settings();
		if ( ! is_array( $settings ) ) {
			return;
		}
		$clean = self::strip_vendor_urls( $settings, self::APP_USER_DATA );
		if ( $clean !== $settings ) {
			$object->set_settings( $clean );
		}
	}

	/**
	 * Plantillas del núcleo con enlaces o direcciones del proveedor (TEMPLATES): se limpian en la lista del núcleo
	 * justo antes de imprimirse. Sólo cambian esos bloques `<script type="text/template">`.
	 */
	public static function templates() {
		$common = class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->common ) ? \Elementor\Plugin::$instance->common : null;
		if ( ! is_object( $common ) || ! property_exists( $common, 'templates' ) ) {
			return;
		}
		$strip = function () {
			if ( is_array( $this->templates ) ) {
				foreach ( $this->templates as $index => $template ) {
					$this->templates[ $index ] = Digitalisimo_Elements_Vendor_Free::template_markup( $template );
				}
			}
		};
		// La lista es privada de la clase que la declara (core/common/app.php), no de una posible subclase.
		$scope = ( new \ReflectionProperty( $common, 'templates' ) )->getDeclaringClass()->getName();
		\Closure::bind( $strip, $common, $scope )();
	}

	/** Dentro de un texto con plantillas, sólo las de TEMPLATES pierden los enlaces y direcciones del proveedor. */
	public static function template_markup( $html ) {
		if ( ! is_string( $html ) || false === strpos( $html, 'text/template' ) ) {
			return $html;
		}
		return (string) preg_replace_callback(
			'#(<script\b([^>]*)>)(.*?)(</script>)#is',
			static function ( $m ) {
				$template = preg_match( '#\btype\s*=\s*(["\'])text/template\1#i', $m[2] ) && preg_match( '#\bid\s*=\s*(["\'])([^"\']+)\1#i', $m[2], $id );
				return $template && in_array( $id[2], self::TEMPLATES, true ) ? $m[1] . self::strip_vendor_markup( $m[3] ) . $m[4] : $m[0];
			},
			$html
		);
	}

	/**
	 * Datos localizados con wp_localize_script() que el núcleo no deja filtrar (LOCALIZED): mejoras de los widgets
	 * Pro en el editor y de la barra lateral de la administración. Se reescriben ya encolados, antes de imprimirse.
	 */
	public static function localized_data() {
		if ( ! function_exists( 'wp_scripts' ) ) {
			return;
		}
		$scripts = wp_scripts();
		foreach ( self::LOCALIZED as $handle ) {
			$data = $scripts->get_data( $handle, 'data' );
			if ( is_string( $data ) && '' !== $data ) {
				$clean = self::strip_localized( $data );
				if ( $clean !== $data ) {
					$scripts->add_data( $handle, 'data', $clean );
				}
			}
		}
	}

	/** `var nombre = {…};` (una línea por llamada) con los mismos datos, sin direcciones del proveedor. */
	public static function strip_localized( $data ) {
		return (string) preg_replace_callback(
			'/^(var\s+[\w$]+\s*=\s*)(.+);$/m',
			static function ( $m ) {
				$value = json_decode( $m[2] );
				if ( ! is_array( $value ) && ! $value instanceof \stdClass ) {
					return $m[0];
				}
				// «<» y «>» escapados (JSON_HEX_TAG): el script en línea nunca lleva un «</script>» literal.
				$json = wp_json_encode( self::strip_vendor_urls( $value ), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES );
				return is_string( $json ) ? $m[1] . $json . ';' : $m[0];
			},
			$data
		);
	}

	/**
	 * Datos del núcleo sin direcciones del proveedor (los identificadores internos no cambian):
	 *  - una cadena que es una URL del proveedor, o de uno de sus vídeos de ejemplo, queda vacía;
	 *  - en un texto con HTML, sus enlaces y direcciones salen (strip_vendor_markup()).
	 * Las rutas de $keep (con «*» como comodín) son datos del usuario y pasan intactas.
	 *
	 * @param mixed      $value Datos.
	 * @param string[][] $keep  Rutas que no se tocan.
	 * @param string[]   $path  Ruta de $value (uso interno).
	 */
	public static function strip_vendor_urls( $value, array $keep = array(), array $path = array() ) {
		if ( is_array( $value ) || $value instanceof \stdClass ) {
			$object = is_object( $value );
			$value  = $object ? clone $value : $value;
			foreach ( ( $object ? get_object_vars( $value ) : $value ) as $key => $item ) {
				$child = array_merge( $path, array( (string) $key ) );
				if ( self::kept( $child, $keep ) ) {
					continue;
				}
				if ( $object ) {
					$value->$key = self::strip_vendor_urls( $item, $keep, $child );
				} else {
					$value[ $key ] = self::strip_vendor_urls( $item, $keep, $child );
				}
			}
			return $value;
		}
		if ( ! is_string( $value ) || false === strpos( $value, '//' ) ) {
			return $value;
		}
		if ( preg_match( '#^(https?:)?//\S*$#i', $value ) ) {
			return self::vendor_link( $value ) ? '' : $value;
		}
		return self::strip_vendor_markup( $value );
	}

	/** ¿La ruta coincide con alguna de las que se conservan? */
	private static function kept( array $path, array $keep ) {
		foreach ( $keep as $pattern ) {
			if ( count( $pattern ) !== count( $path ) ) {
				continue;
			}
			foreach ( array_values( $pattern ) as $index => $segment ) {
				if ( '*' !== $segment && (string) $segment !== $path[ $index ] ) {
					continue 2;
				}
			}
			return true;
		}
		return false;
	}

	/** ¿Dirección del proveedor o de uno de sus vídeos de ejemplo (en un host de vídeo)? */
	public static function vendor_link( $url ) {
		if ( self::vendor_url( $url ) ) {
			return true;
		}
		$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
		return '' !== $host && preg_match( self::VIDEO_HOSTS, $host ) && preg_match( self::VIDEOS, (string) $url );
	}

	/**
	 * HTML o código de plantilla del núcleo sin enlaces ni direcciones del proveedor:
	 *  - un enlace que va solo, tras una frase completa o al principio («… cases. Learn more», un botón «Upgrade Now»),
	 *    sale con su texto;
	 *  - uno dentro de una frase («Learn more about the Template Library», «with Flexbox and Grid») deja su texto;
	 *  - cualquier otra dirección del proveedor (en el código de la plantilla, en un atributo) queda vacía.
	 */
	public static function strip_vendor_markup( $text ) {
		if ( ! is_string( $text ) || false === strpos( $text, '//' ) ) {
			return $text;
		}
		$original = $text;
		$text     = (string) preg_replace_callback(
			'#(\s*)<a\b[^>]*?\bhref\s*=\s*(["\'])([^"\']*)\2[^>]*>((?:(?!</a>).)*)</a>#is',
			static function ( $m ) use ( $original ) {
				if ( ! self::vendor_link( html_entity_decode( $m[3][0], ENT_QUOTES ) ) ) {
					return $m[0][0];
				}
				$before = rtrim( substr( $original, 0, $m[0][1] ) );
				$last   = '' === $before ? '' : substr( $before, -1 );
				$alone  = '' === $last || false !== strpos( '.!?:;>\'"', $last ) || self::learn_more( $m[4][0] );
				return $alone ? '' : $m[1][0] . $m[4][0];
			},
			$text,
			-1,
			$count,
			PREG_OFFSET_CAPTURE
		);
		return (string) preg_replace_callback(
			'#(?:https?:)?//[^\s"\'<>(){}\\\\]+#i',
			static function ( $m ) {
				return self::vendor_link( html_entity_decode( $m[0], ENT_QUOTES ) ) ? '' : $m[0];
			},
			$text
		);
	}

	/** ¿El texto del enlace es un «Learn more» (en inglés o en el idioma del sitio)? Esos enlaces nunca dejan su texto. */
	private static function learn_more( $html ) {
		static $labels = null;
		if ( null === $labels ) {
			$labels = array( 'learn more', 'read more' );
			if ( function_exists( '__' ) ) {
				foreach ( array( 'Learn more', 'Learn More', 'Read more' ) as $label ) {
					$labels[] = strtolower( (string) __( $label, 'elementor' ) ); // phpcs:ignore WordPress.WP.I18n -- textos del núcleo.
				}
			}
		}
		$text = strtolower( trim( html_entity_decode( strip_tags( (string) $html ), ENT_QUOTES ) ) );
		return '' !== $text && in_array( $text, $labels, true );
	}

	/** El paquete «Widget personalizado» del editor promociona Angie, el agente de IA del proveedor. */
	public static function editor_packages( $packages ) {
		return is_array( $packages ) ? array_values( array_diff( $packages, array( 'editor-widget-creation' ) ) ) : $packages;
	}

	/** Editor: fuera las novedades remotas y, con el script propio, los accesos del proveedor en sus menús. */
	public static function editor_scripts() {
		wp_dequeue_script( 'e-editor-notifications' );
		self::localized_data();
		self::enqueue_script( 'editor' );
	}

	/** Administración y App: el script propio retira enlaces y vídeos del proveedor que pinta el núcleo. */
	public static function admin_script() {
		self::localized_data();
		self::enqueue_script( did_action( 'elementor/app/init' ) && ! did_action( 'admin_enqueue_scripts' ) ? 'app' : 'admin' );
	}

	/**
	 * Los dos scripts propios: la guarda temprana, sin dependencias y en la cabecera (en la App, que sólo imprime el
	 * pie, sale antes que sus scripts porque se encola antes), para que ninguna imagen, vídeo o marco del núcleo llegue
	 * a pedir una dirección del proveedor; y vendor-free.js en el pie, que desactiva enlaces y menús ya pintados.
	 */
	private static function enqueue_script( $context ) {
		if ( wp_script_is( self::SCRIPT, 'enqueued' ) ) {
			return;
		}
		$config = 'window.digitalisimoVendorFree=' . wp_json_encode( array(
			// Invertidos: la lista sale en cada pantalla del escritorio y del editor sin el nombre del proveedor.
			'hosts'   => array_map( 'strrev', self::HOSTS ),
			'context' => $context,
			'about'   => admin_url( 'admin.php?page=digitalisimo-elements-about' ),
			// El asistente de configuración del núcleo (#/onboarding en la App) lleva al Inicio rápido propio.
			'home'    => admin_url( 'admin.php?page=elementor' ),
		) ) . ';';
		wp_enqueue_script( self::EARLY, plugins_url( 'assets/digitalisimo/vendor-early.js', DIGITALISIMO_ELEMENTS_FILE ), array(), DIGITALISIMO_ELEMENTS_VERSION, false );
		wp_add_inline_script( self::EARLY, $config, 'before' );
		$deps = 'editor' === $context && wp_script_is( 'elementor-v2-editor-app-bar', 'registered' ) ? array( 'elementor-v2-editor-app-bar' ) : array();
		wp_enqueue_script( self::SCRIPT, plugins_url( 'assets/digitalisimo/vendor-free.js', DIGITALISIMO_ELEMENTS_FILE ), $deps, DIGITALISIMO_ELEMENTS_VERSION, true );
		wp_add_inline_script( self::SCRIPT, $config, 'before' );
	}

	/**
	 * Widget Vídeo: el núcleo trae por defecto vídeos promocionales del proveedor y, como los valores por defecto no
	 * se guardan, también se ven en las páginas que nunca cambiaron la URL. Sin valor por defecto, un vídeo sin URL
	 * no se pinta en el sitio y el editor pide elegir uno.
	 */
	public static function video_defaults( $element ) {
		if ( ! is_object( $element ) || ! method_exists( $element, 'update_control' ) ) {
			return;
		}
		foreach ( array( 'youtube_url', 'vimeo_url', 'dailymotion_url', 'videopress_url' ) as $control ) {
			$element->update_control( $control, array( 'default' => '' ) );
		}
	}

	/** Elementos atómicos (YouTube): sin el vídeo del proveedor como valor por defecto. */
	public static function atomic_defaults( $schema ) {
		if ( ! is_array( $schema ) ) {
			return $schema;
		}
		foreach ( $schema as $prop ) {
			if ( ! is_object( $prop ) || ! method_exists( $prop, 'get_default' ) || ! method_exists( $prop, 'default' ) ) {
				continue;
			}
			$default = $prop->get_default();
			$value   = is_array( $default ) ? ( $default['value'] ?? null ) : $default;
			if ( is_string( $value ) && ( preg_match( self::VIDEOS, $value ) || self::vendor_url( $value ) ) ) {
				$prop->default( '' );
			}
		}
		return $schema;
	}

	/** El mu-plugin de modo seguro que crea el núcleo no enlaza al proveedor desde la lista de plugins. */
	public static function plugin_row_meta( $links, $file ) {
		if ( false === strpos( (string) $file, 'elementor-safe-mode' ) ) {
			return $links;
		}
		return array_values( array_filter( (array) $links, static function ( $link ) {
			return ! preg_match( '#https?://[^"\']*(elementor\.com)#i', (string) $link );
		} ) );
	}

	/**
	 * Agente propio en las peticiones del constructor (cero rastro): el exportador de plantillas del núcleo descarga los
	 * medios con «Elementor Template Exporter»; el servidor que los sirve no ve el nombre del motor. Cualquier agente del
	 * núcleo (el que empieza con su nombre) se cambia; los demás (WordPress, aunque la dirección del sitio contenga la
	 * palabra, y otros plugins) quedan igual.
	 */
	public static function user_agent( $args, $url = '' ) {
		if ( ! is_array( $args ) ) {
			return $args;
		}
		if ( isset( $args['user-agent'] ) && is_string( $args['user-agent'] ) && self::engine_agent( $args['user-agent'] ) ) {
			$args['user-agent'] = self::agent();
		}
		foreach ( ( isset( $args['headers'] ) && is_array( $args['headers'] ) ) ? $args['headers'] : array() as $name => $value ) {
			if ( is_string( $name ) && 0 === strcasecmp( $name, 'user-agent' ) && is_string( $value ) && self::engine_agent( $value ) ) {
				$args['headers'][ $name ] = self::agent();
			}
		}
		return $args;
	}

	/**
	 * ¿Es el agente del motor? Sólo el que empieza con su nombre («Elementor Template Exporter», «Elementor/3.x»): el de
	 * WordPress lleva la dirección del sitio, que puede contener la palabra, y se queda como está.
	 */
	private static function engine_agent( $agent ) {
		return 1 === preg_match( '/^\s*elementor(?:[\s\/;]|$)/i', (string) $agent );
	}

	/** «DIGITALISIMO Elements/<versión>». */
	private static function agent() {
		return 'DIGITALISIMO Elements/' . ( defined( 'DIGITALISIMO_ELEMENTS_VERSION' ) ? DIGITALISIMO_ELEMENTS_VERSION : '4' );
	}
}
