<?php
/**
 * Plugin Name: DIGITALÍSIMO Elements
 * Description: Constructor visual completo de DIGITALÍSIMO: editor, funciones avanzadas, kits, plantillas y widgets propios en un solo plugin, compatible con el contenido, los kits y los complementos ya creados para el constructor.
 * Plugin URI: https://digitalisimo.mx/
 * Version: 4.3.0.236
 * Update URI: https://github.com/danbutanda/digitalisimo-plugin/digitalisimo-elements
 * Author: DIGITALÍSIMO
 * Author URI: https://digitalisimo.mx/
 * Requires PHP: 8.0
 * Requires at least: 6.8
 * Elementor tested up to: 4.3.5
 * Text Domain: pro-elements
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

define( 'DIGITALISIMO_ELEMENTS_VERSION', '4.3.0.236' );
define( 'DIGITALISIMO_ELEMENTS_FILE', __FILE__ );
// Las opciones que el constructor lee en cada petición, en una sola consulta antes de cargarlo, y el MCP del
// navegador a demanda (digitalisimo-admin-load.php).
require_once __DIR__ . '/digitalisimo-admin-load.php';
// Avisos de administración con la X y el cierre recordado por usuario (copia idéntica en los siete plugins).
require_once __DIR__ . '/digitalisimo-notices.php';
// Origen privado de las actualizaciones (D-0038): las Releases, desde el servidor de DIGITALÍSIMO con la clave del sitio.
require_once __DIR__ . '/digitalisimo-update-source.php';
Digitalisimo_Elements_Admin_Load::init();
// Núcleo de Elementor incluido: se carga antes que todo lo demás y sólo si el plugin Elementor no está activo.
require_once __DIR__ . '/digitalisimo-core.php';
Digitalisimo_Elements_Core::load();
// Alias de URL del escritorio y del editor (marca propia, D-3): se traducen ya, antes de que el núcleo, sus guardas de
// widgets (`Unknown_Guard`, `Inert`) o su App lean `action` y `page` de la petición.
require_once __DIR__ . '/modules/digitalisimo-marca/class-map.php';
require_once __DIR__ . '/modules/digitalisimo-marca/class-toggle.php';
require_once __DIR__ . '/modules/digitalisimo-marca/class-admin-urls.php';
require_once __DIR__ . '/modules/digitalisimo-marca/class-transform.php';
require_once __DIR__ . '/modules/digitalisimo-marca/class-front-layer.php';
\Digitalisimo\Elements\Marca\Admin_Urls::translate_request();
// Paquete transformado (marca propia, opción A): las URL de lo publicado con otro nombre, o los originales desplegados
// si la marca está apagada. Va antes de que el núcleo calcule ELEMENTOR_URL (al cargar su archivo, ya hecho, sólo
// define constantes que se usan después de plugins_loaded).
require_once __DIR__ . '/modules/digitalisimo-marca/class-addons.php';
require_once __DIR__ . '/modules/digitalisimo-marca/class-package.php';
require_once __DIR__ . '/modules/digitalisimo-marca/class-editor-layer.php';
\Digitalisimo\Elements\Marca\Package::boot();
register_activation_hook( __FILE__, array( 'Digitalisimo_Elements_Core', 'activate' ) );
// La lista de opciones que se piden juntas es una caché: se borra al desactivar.
register_deactivation_hook( __FILE__, array( 'Digitalisimo_Elements_Admin_Load', 'deactivate' ) );
add_action( 'admin_notices', array( 'Digitalisimo_Elements_Core', 'external_notice' ) );
add_action( 'network_admin_notices', array( 'Digitalisimo_Elements_Core', 'external_notice' ) );
add_action( 'admin_notices', array( 'Digitalisimo_Elements_Core', 'duplicate_copies_notice' ) );
add_action( 'network_admin_notices', array( 'Digitalisimo_Elements_Core', 'duplicate_copies_notice' ) );
require_once __DIR__ . '/digitalisimo-ui/digitalisimo-ui.php';
require_once __DIR__ . '/digitalisimo-compat.php';
require_once __DIR__ . '/digitalisimo-updater.php';
require_once __DIR__ . '/digitalisimo-sibling-updates.php';
require_once __DIR__ . '/digitalisimo-brand.php';
require_once __DIR__ . '/digitalisimo-identity.php';
require_once __DIR__ . '/digitalisimo-vendor-free.php';
require_once __DIR__ . '/digitalisimo-duplicator.php';
require_once __DIR__ . '/modules/digitalisimo-widgets/class-google-reviews-service.php';
Digitalisimo_Elements_Updater::init();
// Los plugins Digitalisimo instalados pero inactivos (Migración antes de usarse) también se actualizan.
Digitalisimo_Elements_Sibling_Updates::init();
Digitalisimo_Elements_Brand::init();
Digitalisimo_Elements_Identity::init();
Digitalisimo_Elements_Vendor_Free::init();
Digitalisimo_Elements_Duplicator::init();
\Digitalisimo\Elements\Google_Reviews_Service::init();


function pro_elements_plugin_load_plugin() {
	if ( digitalisimo_elements_conflicting_plugin_active() ) {
		add_action( 'admin_notices', 'digitalisimo_elements_conflict_notice' );
		add_action( 'network_admin_notices', 'digitalisimo_elements_conflict_notice' );
		digitalisimo_elements_health_problem( 'DIGITALÍSIMO Elements no se cargó porque Elementor Pro u otra versión derivada ya está activa. Deja activo sólo uno de estos plugins.' );
		return;
	}
	if ( ! did_action( 'elementor/loaded' ) ) {
		add_action( 'admin_notices', 'pro_elements_plugin_fail_load' );
		digitalisimo_elements_health_problem( 'No se pudo cargar el constructor incluido en DIGITALÍSIMO Elements: falta o no se puede leer su carpeta elementor/. Vuelve a instalar DIGITALÍSIMO Elements desde su ZIP.' );

		return;
	}
	if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
		add_action( 'admin_notices', 'digitalisimo_elements_conflict_notice' );
		add_action( 'network_admin_notices', 'digitalisimo_elements_conflict_notice' );
		digitalisimo_elements_health_problem( 'DIGITALÍSIMO Elements no se cargó porque Elementor Pro u otra versión derivada ya está activa. Deja activo sólo uno de estos plugins.' );
		return;
	}

	define( 'ELEMENTOR_PRO_VERSION', '4.3.0' );

/**
 * All versions should be `major.minor`, without patch, in order to compare them properly.
 * Therefore, we can't set a patch version as a requirement.
 * (e.g. Core 3.14.0-beta1 and Core 3.14.0-cloud2 should be fine when requiring 3.14, while
 * requiring 3.14.2 is not allowed)
 */
define( 'ELEMENTOR_PRO_REQUIRED_CORE_VERSION', '4.0' );
define( 'ELEMENTOR_PRO_RECOMMENDED_CORE_VERSION', '4.3' );

define( 'ELEMENTOR_PRO__FILE__', __FILE__ );
define( 'ELEMENTOR_PRO_PLUGIN_BASE', plugin_basename( ELEMENTOR_PRO__FILE__ ) );
define( 'ELEMENTOR_PRO_PATH', plugin_dir_path( ELEMENTOR_PRO__FILE__ ) );
define( 'ELEMENTOR_PRO_ASSETS_PATH', ELEMENTOR_PRO_PATH . 'assets/' );
define( 'ELEMENTOR_PRO_MODULES_PATH', ELEMENTOR_PRO_PATH . 'modules/' );
define( 'ELEMENTOR_PRO_URL', plugins_url( '/', ELEMENTOR_PRO__FILE__ ) );
define( 'ELEMENTOR_PRO_ASSETS_URL', ELEMENTOR_PRO_URL . 'assets/' );
define( 'ELEMENTOR_PRO_MODULES_URL', ELEMENTOR_PRO_URL . 'modules/' );
	define( 'IS_PRO_ELEMENTS', 'true' );
	pro_elements_load_plugin_func();
}



/**
 * Load gettext translate for our text domain.
 *
 * @since 1.0.0
 *
 * @return void
 */
function pro_elements_load_plugin_func() {
	$core_version = ELEMENTOR_VERSION;
	$core_version_required = ELEMENTOR_PRO_REQUIRED_CORE_VERSION;
	$core_version_recommended = ELEMENTOR_PRO_RECOMMENDED_CORE_VERSION;

	if ( ! pro_elements_compare_major_version( $core_version, $core_version_required, '>=' ) ) {
		add_action( 'admin_notices', 'pro_elements_plugin_fail_load_out_of_date' );

		return;
	}

	if ( ! pro_elements_compare_major_version( $core_version, $core_version_recommended, '>=' ) ) {
		add_action( 'admin_notices', 'pro_elements_admin_notice_upgrade_recommendation' );
	}

	require ELEMENTOR_PRO_PATH . 'plugin.php';
	require_once __DIR__ . '/modules/digitalisimo-slider/class-module.php';
	\Digitalisimo\Elements\Elementor_Slider::init();
	require_once __DIR__ . '/modules/digitalisimo-widgets/class-registry.php';
	\Digitalisimo\Elements\Widget_Registry::init();
	require_once __DIR__ . '/modules/digitalisimo-conditions/class-module.php';
	\Digitalisimo\Elements\Display_Conditions::init();
	require_once __DIR__ . '/modules/digitalisimo-theme/class-module.php';
	\Digitalisimo\Elements\Theme_Compat::init();
	require_once __DIR__ . '/modules/digitalisimo-import/class-module.php';
	\Digitalisimo\Elements\Import\Module::init();
	// Rendimiento del front (F-front): antes de `init` 0, donde el núcleo crea los experimentos.
	require_once __DIR__ . '/modules/digitalisimo-front/class-module.php';
	\Digitalisimo\Elements\Front\Module::init();
	// Capacidades de diseño (F7a): presets, fondos, sticky, documento y prioridad; cada submódulo sólo si existe.
	require_once __DIR__ . '/modules/digitalisimo-design/class-module.php';
	\Digitalisimo\Elements\Design\Module::init();
	require_once __DIR__ . '/modules/digitalisimo-filters/class-module.php'; \Digitalisimo\Elements\Filters\Module::init(); // Filtros del Loop Grid (F7b): base neutra, antes de F4-Woo.
	// WooCommerce visual (F4-Woo): sin WooCommerce, sólo el registro oculto del editor y el filtro de partes de kits.
	require_once __DIR__ . '/modules/digitalisimo-woo/class-module.php';
	\Digitalisimo\Elements\Woo\Module::init();
	// Capacidades de F7b (acciones, consultas, anidados…): base de usos y contadores, y cada submódulo sólo si existe.
	require_once __DIR__ . '/modules/digitalisimo-f7b/class-module.php';
	\Digitalisimo\Elements\F7b\Module::init();
	// Sustitución de los widgets de PRO por widgets propios (docs/PRO_WIDGETS_OBJECTIVE.md): conversión y panel.
	require_once __DIR__ . '/modules/digitalisimo-convert/class-module.php';
	\Digitalisimo\Elements\Convert\Module::init();
	// Carruseles propios (C1): motor digi-crs y los widgets que sustituyen a los carruseles de PRO.
	require_once __DIR__ . '/modules/digitalisimo-carousel/class-module.php';
	\Digitalisimo\Elements\Carousel\Module::init();
	// Widgets de contenido propios (C2): widgets que sustituyen a los de PRO de la etapa.
	require_once __DIR__ . '/modules/digitalisimo-content/class-module.php';
	\Digitalisimo\Elements\Content\Module::init();
	// Elementos de tema propios (C4): widgets que sustituyen a los de PRO de la etapa.
	require_once __DIR__ . '/modules/digitalisimo-theme-elements/class-module.php';
	\Digitalisimo\Elements\Theme_Elements\Module::init();
	// Navegación y búsqueda propias (C3): widgets que sustituyen a los de PRO de la etapa.
	require_once __DIR__ . '/modules/digitalisimo-navigation/class-module.php';
	\Digitalisimo\Elements\Navigation\Module::init();
	// Entradas y bucles propios (C5): widgets que sustituyen a los de PRO de la etapa.
	require_once __DIR__ . '/modules/digitalisimo-loop/class-module.php';
	\Digitalisimo\Elements\Loop\Module::init();

	// Formularios propios (C6): widgets que sustituyen a los de PRO de la etapa.
	require_once __DIR__ . '/modules/digitalisimo-forms/class-module.php';
	\Digitalisimo\Elements\Forms\Module::init();

	// Botones flotantes y Link in Bio propios (C8): widgets que sustituyen a los de PRO de la etapa.
	require_once __DIR__ . '/modules/digitalisimo-floating/class-module.php';
	\Digitalisimo\Elements\Floating\Module::init();

	// Servicios y plantillas propios (C9): widgets que sustituyen a los de PRO de la etapa.
	require_once __DIR__ . '/modules/digitalisimo-services/class-module.php';
	\Digitalisimo\Elements\Services\Module::init();

	// MCP del constructor: el CSS de cada documento que cambia una herramienta queda al día (docs/ELEMENTS_MCP_CSS.md).
	require_once __DIR__ . '/modules/digitalisimo-marca/class-module.php';
	\Digitalisimo\Elements\Marca\Module::init();

	require_once __DIR__ . '/modules/digitalisimo-mcp/class-module.php';
	\Digitalisimo\Elements\Mcp\Module::init();

	// Kit de ventas (docs/ELEMENTS_SALES_KIT.md): plantillas, guía y herramientas del MCP, y el aviso al importar un ZIP.
	require_once __DIR__ . '/modules/digitalisimo-sales/class-module.php';
	\Digitalisimo\Elements\Sales\Module::init();

	// DIGITALÍSIMO Hosting en el MCP (docs/ELEMENTS_MCP_HOSTING.md): ajustes y productos de dominio, sólo con Hosting cargado.
	require_once __DIR__ . '/modules/digitalisimo-hosting/class-module.php';
	\Digitalisimo\Elements\Hosting\Module::init();
	// DIGITALÍSIMO Tienda en el MCP (módulos y reglas de pago y envío): sólo existe con Tienda cargado.
	require_once __DIR__ . '/modules/digitalisimo-store/class-module.php';
	\Digitalisimo\Elements\Store\Module::init();

	// Fuentes de Google locales: las hojas que apuntan a otro dominio (un sitio que cambió de dirección) se corrigen una vez.
	require_once __DIR__ . '/digitalisimo-local-fonts.php';
	Digitalisimo_Elements_Local_Fonts::init();
}

function pro_elements_compare_major_version( $left, $right, $operator ) {
	$pattern = '/^(\d+\.\d+).*/';
	$replace = '$1.0';

	$left  = preg_replace( $pattern, $replace, $left );
	$right = preg_replace( $pattern, $replace, $right );

	return version_compare( $left, $right, $operator );
}

// En Multisite este archivo puede cargarse antes que Elementor aunque ambos estén activos.
// Esperar a que WordPress termine de cargar todos los plugins evita un aviso falso.
add_action( 'plugins_loaded', 'pro_elements_plugin_load_plugin', 10 );

function digitalisimo_elements_conflict_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) return;
	Digitalisimo_Notices::show( Digitalisimo_Notices::site( 'elements-conflict' ), 'error', '<p>DIGITALÍSIMO Elements no se cargó porque Elementor Pro u otra versión derivada ya está activa. Deja activo sólo uno de estos plugins.</p>', array( 'cap' => 'activate_plugins' ) );
}

/**
 * Elements no cargó: queda como prueba crítica de «Salud del sitio», a la vista aunque se cierre el aviso.
 */
function digitalisimo_elements_health_problem( $text ) {
	$GLOBALS['digitalisimo_elements_health_problem'] = (string) $text;
	add_filter( 'site_status_tests', 'digitalisimo_elements_health_tests' );
}
function digitalisimo_elements_health_tests( $tests ) {
	$tests['direct']['digitalisimo_elements_loaded'] = array( 'label' => 'DIGITALÍSIMO Elements cargado', 'test' => 'digitalisimo_elements_health' );
	return $tests;
}
function digitalisimo_elements_health() {
	return array( 'label' => 'DIGITALÍSIMO Elements no se cargó', 'status' => 'critical', 'badge' => array( 'label' => 'DIGITALÍSIMO', 'color' => 'red' ), 'description' => '<p>' . esc_html( (string) ( $GLOBALS['digitalisimo_elements_health_problem'] ?? '' ) ) . '</p>', 'actions' => '', 'test' => 'digitalisimo_elements_loaded' );
}

/**
 * Errores de carga de Elements: con la X (queja del propietario del 2026-11-22: «no poder quitarlas»); cerrado, vuelve
 * al día si el problema sigue. $id distingue cada caso.
 */
function pro_elements_print_error( $message, $id = 'elements-load' ) {
	if ( ! $message ) {
		return;
	}
	// PHPCS - $message should not be escaped
	Digitalisimo_Notices::show( $id, 'error', $message, array( 'cap' => 'activate_plugins' ) );
}
/**
 * Show in WP Dashboard notice about the plugin is not activated.
 *
 * @since 1.0.0
 *
 * @return void
 */
function pro_elements_plugin_fail_load() {
	$screen = get_current_screen();
	if ( isset( $screen->parent_file ) && 'plugins.php' === $screen->parent_file && 'update' === $screen->id ) {
		return;
	}
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	// El constructor viene incluido: nunca se pide instalar ni activar otro plugin.
	$message  = '<h3>' . esc_html__( 'No se pudo cargar el constructor incluido en DIGITALÍSIMO Elements.', 'elementor-pro' ) . '</h3>';
	$message .= '<p>' . esc_html__( 'Falta o no se puede leer su carpeta elementor/. Vuelve a instalar DIGITALÍSIMO Elements desde su ZIP.', 'elementor-pro' ) . '</p>';
	pro_elements_print_error( $message, 'elements-fail-load' );
}

/** Un plugin Elementor externo anterior a 4.0 sigue activo y manda: basta desactivarlo. */
function pro_elements_external_builder_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	$message  = '<h3>' . esc_html__( 'Hay otro constructor activo que reemplaza al incluido en DIGITALÍSIMO Elements.', 'elementor-pro' ) . '</h3>';
	$message .= '<p>' . esc_html__( 'Desactívalo en Plugins: DIGITALÍSIMO Elements trae su propio constructor y lo usa en cuanto el otro deja de estar activo.', 'elementor-pro' ) . '</p>';
	$message .= '<p>' . sprintf( '<a href="%s" class="button-primary">%s</a>', esc_url( self_admin_url( 'plugins.php' ) ), esc_html__( 'Ir a Plugins', 'elementor-pro' ) ) . '</p>';
	pro_elements_print_error( $message, Digitalisimo_Notices::site( 'elements-external-builder' ) );
}

function pro_elements_plugin_fail_load_out_of_date() {
	pro_elements_external_builder_notice();
}

/** Con un Elementor externo más viejo que el recomendado no se pide actualizarlo: la pantalla Plugins ya explica que sobra. */
function pro_elements_admin_notice_upgrade_recommendation() {
}

if ( ! function_exists( '_is_elementor_installed' ) ) {

	function _is_elementor_installed() {
		$file_path = 'elementor/elementor.php';
		$installed_plugins = get_plugins();

		return isset( $installed_plugins[ $file_path ] );
	}
}
