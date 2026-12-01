<?php
/**
 * Arranque de DIGITALÍSIMO Suscripciones con el original inactivo: dependencias (WooCommerce), compatibilidad con HPOS y
 * con el pago de bloques, traducción propia, el núcleo derivado (WC_Subscriptions) y lo propio: la renovación manual
 * anticipada con gracia, «Registrar pago manual», los endpoints de Mi cuenta en español en sitios nuevos y la pantalla
 * en el menú Digitalisimo.
 */
namespace Digitalisimo\Subscriptions;

defined( 'ABSPATH' ) || exit;

final class Plugin {
	/** Versión propia instalada (la de compatibilidad, 9.4.2, sigue en wcs_plugin_version). */
	const VERSION_OPTION = 'digitalisimo_subscriptions_version';

	/** @var bool */
	private static $booted = false;

	/**
	 * Carpeta del módulo (con barra final), relativa a este archivo: sirve igual como plugin aparte o como módulo de
	 * otro plugin (digitalisimo-store/modules/subscriptions/).
	 *
	 * @return string
	 */
	public static function dir() {
		return dirname( __DIR__, 2 ) . '/';
	}

	/**
	 * Archivo principal del anfitrión (el que WordPress conoce como plugin).
	 *
	 * @return string
	 */
	public static function file() {
		if ( class_exists( 'WC_Subscriptions', false ) && \WC_Subscriptions::$plugin_file ) {
			return \WC_Subscriptions::$plugin_file;
		}
		return defined( 'DIGITALISIMO_SUBSCRIPTIONS_FILE' ) ? DIGITALISIMO_SUBSCRIPTIONS_FILE : self::dir() . 'digitalisimo-subscriptions.php';
	}

	/**
	 * Versión propia del módulo.
	 *
	 * @return string
	 */
	public static function version() {
		return defined( 'DIGITALISIMO_SUBSCRIPTIONS_VERSION' ) ? DIGITALISIMO_SUBSCRIPTIONS_VERSION : '1.0.0';
	}

	/**
	 * Se llama al cargar el archivo principal (antes de plugins_loaded, como el original).
	 */
	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		$dependencies = new \WC_Subscriptions_Dependency_Manager( \WC_Subscriptions::$wc_minimum_supported_version );
		add_action( 'update_option_active_plugins', array( $dependencies, 'delete_woocommerce_active_version_cache' ) );
		add_action( 'update_site_option_active_sitewide_plugins', array( $dependencies, 'delete_woocommerce_active_version_cache' ) );
		if ( ! $dependencies->has_valid_dependencies() ) {
			add_action( 'admin_notices', array( $dependencies, 'display_dependency_admin_notice' ) );
			return;
		}

		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_compatibility' ) );
		add_action(
			'woocommerce_init',
			static function () {
				// Como el original: la versión de WooCommerce de esta carga, para no guardar otra tras una vuelta atrás.
				set_transient( \WC_Subscriptions_Dependency_Manager::WC_ACTIVE_VERSION_TRANSIENT, WC()->version, HOUR_IN_SECONDS );
			}
		);
		add_filter( 'load_textdomain_mofile', array( __CLASS__, 'mofile' ), 10, 2 );
		add_filter( 'load_script_translation_file', array( __CLASS__, 'script_translation' ), 10, 3 );

		\WC_Subscriptions::init();

		Coexistence::guard();
		Endpoints::init();
		Manual_Renewal::init();
		Resume::init();
		Manual_Payment::init();
		Admin_Page::init();
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 20 );
	}

	/**
	 * Compatibilidad declarada con las tablas de pedidos de WooCommerce (HPOS) y con el carrito y el pago de bloques.
	 */
	public static function declare_compatibility() {
		// Dentro de DIGITALÍSIMO Tienda la declara Tienda, que es el plugin que WooCommerce conoce (con el archivo del
		// módulo, WooCommerce sólo anotaría un error: no es un plugin).
		if ( defined( 'DIGITALISIMO_STORE_FILE' ) ) {
			return;
		}
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', self::file(), true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', self::file(), true );
		}
	}

	/**
	 * La traducción en español viaja con el plugin (es_MX, revisada a mano): cualquier español usa esa si falta la suya.
	 *
	 * @param string $mofile Archivo que WordPress va a cargar.
	 * @param string $domain Dominio de texto.
	 * @return string
	 */
	public static function mofile( $mofile, $domain ) {
		if ( 'digitalisimo-subscriptions' !== $domain || is_readable( $mofile ) ) {
			return $mofile;
		}
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		if ( 0 === strpos( (string) $locale, 'es' ) ) {
			$fallback = self::dir() . 'languages/digitalisimo-subscriptions-es_MX.mo';
			if ( is_readable( $fallback ) ) {
				return $fallback;
			}
		}
		return $mofile;
	}

	/**
	 * Lo mismo para el JavaScript (carrito y pago de bloques): su JSON en español de México para cualquier español.
	 *
	 * @param string|false $file   Archivo JSON que WordPress va a cargar.
	 * @param string       $handle Script.
	 * @param string       $domain Dominio de texto.
	 * @return string|false
	 */
	public static function script_translation( $file, $handle, $domain ) {
		if ( 'digitalisimo-subscriptions' !== $domain || ( $file && is_readable( $file ) ) || ! is_string( $file ) ) {
			return $file;
		}
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		if ( 0 === strpos( (string) $locale, 'es' ) ) {
			$fallback = preg_replace( '/-' . preg_quote( (string) $locale, '/' ) . '-([0-9a-f]{32})\.json$/', '-es_MX-$1.json', $file );
			if ( $fallback && is_readable( $fallback ) ) {
				return $fallback;
			}
		}
		return $file;
	}

	/**
	 * Primera carga de una versión nueva: endpoints de Mi cuenta (sitios nuevos en español), la programación de las
	 * renovaciones manuales que ya existían y la versión propia.
	 */
	public static function maybe_upgrade() {
		$stored = (string) get_option( self::VERSION_OPTION, '' );
		if ( self::version() === $stored ) {
			return;
		}
		if ( '' === $stored && ! Endpoints::site_had_subscriptions() ) {
			// Sitio nuevo: se aceptan las renovaciones manuales con cualquier método de pago (OXXO, SPEI, transferencia,
			// depósito), que es para lo que existe este plugin. Un sitio que venía del original conserva su ajuste.
			// (update_option: la activación del original, en init 10, ya puso sus valores de fábrica.)
			update_option( 'woocommerce_subscriptions_accept_manual_renewals', 'yes' );
			// Y los productos de suscripción simple y variable (sin los planes del original, son la forma de vender).
			update_option( 'woocommerce_subscriptions_enable_simple_subscription', 'yes' );
			update_option( 'woocommerce_subscriptions_enable_variable_subscription', 'yes' );
		}
		Endpoints::install();
		Manual_Renewal::queue_backfill();
		update_option( self::VERSION_OPTION, self::version() );
	}
}
