<?php
/**
 * Convivencia con el WooCommerce Subscriptions original (docs/SUSCRIPCIONES.md, 1.5), dentro de DIGITALÍSIMO Tienda.
 *
 * Las clases se llaman igual (la API pública se conserva), así que nunca pueden cargarse los dos: PHP daría «Cannot
 * declare class». Tienda (Digitalisimo\Store\Originals) deja el módulo dormido mientras el original está activo, con su
 * aviso y el cambio en un clic, y no deja activar el original con el módulo encendido. Aquí queda lo propio de las
 * suscripciones: reconocer el original también antes de cargar una clase (module.php lo pregunta otra vez), saber si
 * sus datos se pueden usar (versión, PayPal, funciones que no vienen), contar las suscripciones vivas y, en la primera
 * carga después del cambio, confirmar que las tareas programadas tienen quién las atienda.
 *
 * Se carga sin el cargador de clases (antes de saber si se puede cargar nada más) y sin WooCommerce.
 */
namespace Digitalisimo\Subscriptions;

defined( 'ABSPATH' ) || exit;

final class Coexistence {
	/** Marca del cambio recién hecho: la siguiente carga (ya con el módulo) lo confirma. */
	const SWITCHED_OPTION = 'digitalisimo_subscriptions_switched';
	/** Versión mínima de los datos del original que este plugin sabe usar. */
	const MIN_ORIGINAL_VERSION = '9.0.0';
	/** Versión máxima: la del código del que deriva (datos de un original más nuevo podrían no entenderse). */
	const MAX_ORIGINAL_VERSION = '9.4.2';
	/** Estados de una suscripción que sigue viva (renueva o puede volver a renovar). */
	const LIVE = array( 'wc-active', 'wc-on-hold', 'wc-pending-cancel', 'wc-pending' );
	/** Estados terminados de una suscripción (no cuentan para lo que deja de funcionar). */
	const ENDED = array( 'wc-cancelled', 'wc-expired', 'wc-switched', 'trash', 'wc-trash' );

	/** @var string|null Archivo del original activo en esta petición (carpeta/archivo), o '' si no hay. */
	private static $original = null;

	/**
	 * ¿Va a cargarse el original en esta petición (o ya se cargó)? Mira lo mismo que WordPress usa para cargar los
	 * plugins (los del sitio y, en una red, los de toda la red), en cualquier carpeta.
	 *
	 * @return bool
	 */
	public static function original_active() {
		return '' !== self::original_file() || class_exists( 'WC_Subscriptions', false );
	}

	/**
	 * Archivo del original activo (relativo a la carpeta de plugins), o '' si no está activo.
	 *
	 * @return string
	 */
	public static function original_file() {
		if ( null !== self::$original ) {
			return self::$original;
		}
		self::$original = '';
		foreach ( self::active_plugins() as $file ) {
			if ( self::is_original( $file ) ) {
				self::$original = $file;
				break;
			}
		}
		return self::$original;
	}

	/** Olvida lo calculado (tras activar o desactivar plugins en la misma petición, y en las pruebas). */
	public static function reset() {
		self::$original = null;
	}

	/**
	 * Plugins activos en esta petición: los del sitio y, en una red, los de toda la red (como wp_get_active_and_valid_plugins()).
	 *
	 * @return string[]
	 */
	public static function active_plugins() {
		$plugins = array();
		$site    = function_exists( 'get_option' ) ? get_option( 'active_plugins', array() ) : array();
		foreach ( is_array( $site ) ? $site : array() as $file ) {
			$plugins[] = (string) $file;
		}
		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) ) {
			$wide = get_site_option( 'active_sitewide_plugins', array() );
			foreach ( is_array( $wide ) ? array_keys( $wide ) : array() as $file ) {
				$plugins[] = (string) $file;
			}
		}
		return array_values( array_unique( $plugins ) );
	}

	/**
	 * ¿Es este archivo de plugin el WooCommerce Subscriptions original? Por su nombre (en cualquier carpeta) o por la
	 * cabecera «Woo: 27147:» de su actualizador (una copia renombrada). Nunca este plugin.
	 *
	 * @param string $file Ruta relativa a la carpeta de plugins.
	 * @return bool
	 */
	public static function is_original( $file ) {
		$file = str_replace( '\\', '/', (string) $file );
		if ( '' === $file || ( defined( 'DIGITALISIMO_SUBSCRIPTIONS_FILE' ) && function_exists( 'plugin_basename' ) && plugin_basename( DIGITALISIMO_SUBSCRIPTIONS_FILE ) === $file ) ) {
			return false;
		}
		if ( 'woocommerce-subscriptions.php' === basename( $file ) ) {
			// WordPress sólo carga un plugin activo cuyo archivo existe: uno borrado por FTP no cuenta.
			return ! defined( 'WP_PLUGIN_DIR' ) || is_file( WP_PLUGIN_DIR . '/' . $file );
		}
		// Una copia renombrada: sólo se lee la cabecera de los que dicen «subscription» en su ruta (barato en cada carga).
		if ( false === stripos( $file, 'subscription' ) || ! defined( 'WP_PLUGIN_DIR' ) ) {
			return false;
		}
		$path = WP_PLUGIN_DIR . '/' . $file;
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return false;
		}
		$head = (string) file_get_contents( $path, false, null, 0, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- sólo la cabecera del plugin.
		return 1 === preg_match( '/^[ \t\/*#@]*Woo:\s*27147:/mi', $head );
	}

	/**
	 * ¿Está el original activo en toda la red?
	 *
	 * @return bool
	 */
	public static function original_network_wide() {
		$file = self::original_file();
		if ( '' === $file || ! function_exists( 'is_multisite' ) || ! is_multisite() ) {
			return false;
		}
		$wide = get_site_option( 'active_sitewide_plugins', array() );
		return is_array( $wide ) && isset( $wide[ $file ] );
	}

	/**
	 * Versión de los datos que dejó el original (opción compartida), o '' si no la dejó.
	 *
	 * @return string
	 */
	public static function original_data_version() {
		return (string) get_option( 'wcs_plugin_version', '' );
	}

	/**
	 * ¿Puede este plugin usar los datos del original? Sí si nunca dejó datos o si son de 9.0 o más.
	 *
	 * @return bool
	 */
	public static function data_supported() {
		$version = self::original_data_version();
		if ( '' === $version ) {
			// Sin versión del plugin: o nunca corrió (sitio nuevo) o es anterior a 7.7, cuando aún no la guardaba.
			return false === get_option( 'woocommerce_subscriptions_active_version', false );
		}
		return version_compare( $version, self::MIN_ORIGINAL_VERSION, '>=' ) && version_compare( $version, self::MAX_ORIGINAL_VERSION, '<=' );
	}

	/**
	 * Lo que el sitio usa del original y este módulo no trae (docs/SUSCRIPCIONES.md, D5), leído directo de la base (el
	 * código del original está cargado, pero no se depende de él):
	 *  - paypal: suscripciones vivas con PayPal Standard o Reference Transactions. Bloquea el cambio: PayPal seguiría
	 *    cobrando por su lado (Standard) o nadie cobraría (Reference), y los avisos de PayPal (IPN) no los atiende nadie;
	 *  - gifting, apfs, downloads: Regalos, planes de All Products for Subscriptions y Descargas por suscripción. No
	 *    bloquean, pero dejan de funcionar: el cambio pide confirmarlo.
	 *
	 * @return array{paypal: int, gifting: bool, apfs: bool, downloads: bool}
	 */
	public static function unsupported() {
		global $wpdb;
		$out = array( 'paypal' => 0, 'gifting' => false, 'apfs' => false, 'downloads' => false );
		if ( ! is_object( $wpdb ) ) {
			return $out;
		}
		$hpos          = 'yes' === get_option( 'woocommerce_custom_orders_table_enabled', 'no' );
		$out['paypal'] = (int) $wpdb->get_var( 'SELECT COUNT(*) ' . self::paypal_sql() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- nombres fijos.
		$out['gifting']   = 'yes' === get_option( 'woocommerce_subscriptions_gifting_enable_gifting', 'no' ) || (bool) $wpdb->get_var( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_recipient_user' LIMIT 1" ) || ( $hpos && (bool) $wpdb->get_var( "SELECT 1 FROM {$wpdb->prefix}wc_orders_meta WHERE meta_key = '_recipient_user' LIMIT 1" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out['apfs']      = ! empty( get_option( 'wcsatt_subscribe_to_cart_schemes', array() ) ) || (bool) $wpdb->get_var( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_wcsatt_schemes' AND meta_value NOT IN ('', 'a:0:{}') LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out['downloads'] = 'yes' === get_option( 'woocommerce_subscriptions_enable_downloadable_file_linking', 'no' ) || (bool) $wpdb->get_var( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_subscription_downloads_ids' AND meta_value NOT IN ('', 'a:0:{}') LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $out;
	}

	/**
	 * FROM y WHERE de las suscripciones vivas con PayPal Standard o Reference y renovación AUTOMÁTICA (una de renovación
	 * manual con el PayPal de WooCommerce sólo guarda el método con que se pagó: no la cobra PayPal por su lado).
	 *
	 * @return string
	 */
	private static function paypal_sql() {
		global $wpdb;
		$ended = "'" . implode( "','", array_map( 'esc_sql', self::ENDED ) ) . "'";
		if ( 'yes' === get_option( 'woocommerce_custom_orders_table_enabled', 'no' ) ) {
			$table = $wpdb->prefix . 'wc_orders';
			$meta  = $wpdb->prefix . 'wc_orders_meta';
			return "FROM {$table} o WHERE o.type = 'shop_subscription' AND o.payment_method = 'paypal' AND o.status NOT IN ({$ended}) AND NOT EXISTS (SELECT 1 FROM {$meta} om WHERE om.order_id = o.id AND om.meta_key = '_requires_manual_renewal' AND om.meta_value = 'true')";
		}
		return "FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_payment_method' AND m.meta_value = 'paypal' WHERE p.post_type = 'shop_subscription' AND p.post_status NOT IN ({$ended}) AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} mm WHERE mm.post_id = p.ID AND mm.meta_key = '_requires_manual_renewal' AND mm.meta_value = 'true')";
	}

	/**
	 * IDs de esas suscripciones (para pasarlas a renovación manual, la salida de «detenido»).
	 *
	 * @return int[]
	 */
	public static function paypal_ids() {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return array();
		}
		$column = 'yes' === get_option( 'woocommerce_custom_orders_table_enabled', 'no' ) ? 'o.id' : 'p.ID';
		return array_map( 'intval', (array) $wpdb->get_col( "SELECT {$column} " . self::paypal_sql() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- nombres fijos.
	}

	/* ---------------------------------------------------------------- Activo */

	/**
	 * Con el módulo cargado: en la primera carga tras el cambio, se confirma que las tareas programadas de las
	 * suscripciones tienen quién las atienda. (Activar el original lo detiene Tienda.)
	 */
	public static function guard() {
		add_action( 'admin_notices', array( __CLASS__, 'switch_notice' ) );
		add_action( 'network_admin_notices', array( __CLASS__, 'switch_notice' ) );
	}

	/**
	 * Suscripciones vivas (activas, suspendidas, por cancelar o pendientes), leídas directo de la base: sirve con el
	 * módulo dormido o apagado. Apagar el módulo con suscripciones vivas las deja sin renovar: Tienda pide confirmarlo.
	 *
	 * @return int
	 */
	public static function live() {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return 0;
		}
		$live = "'" . implode( "','", array_map( 'esc_sql', self::LIVE ) ) . "'";
		if ( 'yes' === get_option( 'woocommerce_custom_orders_table_enabled', 'no' ) ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders WHERE type = 'shop_subscription' AND status IN ({$live})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- nombres fijos.
		}
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'shop_subscription' AND post_status IN ({$live})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- nombres fijos.
	}

	/** La confirmación de las tareas programadas en la primera carga después del cambio. */
	public static function switch_notice() {
		$switched = get_option( self::SWITCHED_OPTION );
		if ( ! is_array( $switched ) || ! current_user_can( 'activate_plugins' ) || ! class_exists( 'Digitalisimo_Notices' ) ) {
			return;
		}
		$pending  = self::pending_actions();
		$attended = has_action( 'woocommerce_scheduled_subscription_payment' ) && has_action( 'woocommerce_scheduled_subscription_expiration' );
		if ( $attended ) {
			$message = sprintf(
				/* translators: %d: number of pending scheduled actions. */
				_n( 'DIGITALÍSIMO Suscripciones is now active with the same data. The original plugin is inactive (not deleted). %d scheduled subscription task is still pending and is handled by this plugin.', 'DIGITALÍSIMO Suscripciones is now active with the same data. The original plugin is inactive (not deleted). %d scheduled subscription tasks are still pending and are handled by this plugin.', $pending, 'digitalisimo-subscriptions' ),
				$pending
			);
			\Digitalisimo_Notices::show( \Digitalisimo_Notices::site( 'subscriptions-switched' ), 'success', '<p>' . esc_html( $message ) . '</p>', array( 'hash' => (string) ( $switched['time'] ?? '' ), 'cap' => 'activate_plugins' ) );
			delete_option( self::SWITCHED_OPTION );
		} else {
			\Digitalisimo_Notices::show( \Digitalisimo_Notices::site( 'subscriptions-switched' ), 'error', '<p>' . esc_html__( 'DIGITALÍSIMO Suscripciones is active, but the scheduled subscription tasks have no handler yet. Reload this page; if it persists, check that WooCommerce is active.', 'digitalisimo-subscriptions' ) . '</p>', array( 'hash' => (string) ( $switched['time'] ?? '' ), 'cap' => 'activate_plugins' ) );
		}
	}

	/**
	 * Tareas programadas de las suscripciones aún pendientes (las mismas que dejó el original: no se reprograma nada).
	 *
	 * @return int
	 */
	public static function pending_actions() {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return 0;
		}
		$ids = as_get_scheduled_actions(
			array(
				'group'    => 'wc_subscription_scheduled_event',
				'status'   => 'pending',
				'per_page' => 1000,
			),
			'ids'
		);
		return is_array( $ids ) ? count( $ids ) : 0;
	}
}
