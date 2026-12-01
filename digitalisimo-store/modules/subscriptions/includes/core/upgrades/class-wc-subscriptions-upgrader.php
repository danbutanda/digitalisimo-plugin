<?php
/**
 * Modificado por DIGITALÍSIMO, 2026-11-30 (cambios en DIGITALISIMO_CHANGES.md).
 * A timeout resistant, single-serve upgrader for WC Subscriptions.
 *
 * This class is used to make all reasonable attempts to neatly upgrade data between versions of Subscriptions.
 *
 * For example, the way subscription data is stored changed significantly between v1.n and v2.0. It was imperative
 * the data be upgraded to the new schema without hassle. A hassle could easily occur if 100,000 orders were being
 * modified - memory exhaustion, script time out etc.
 *
 * ⚠️ Since 7.7.0, when triggering migrations and upgrade routines we should reference self::$active_plugin_version
 *    (which corresponds with the actual plugin version) and not self::$active_core_library_version (which is the
 *    Subscriptions Core library version, and therefore a historic side-effect of a time when development was split
 *    across two repositories).
 *
 * @author      Prospress
 * @category    Admin
 * @package     WooCommerce Subscriptions/Admin/Upgrades
 * @version     1.0.0 - Migrated from WooCommerce Subscriptions v2.0.0
 * @since       1.0.0 - Migrated from WooCommerce Subscriptions v1.2
 * @since       7.7.0 Added support for upgrades based on the plugin version number, as opposed to the core library version number.
 *
 * DIGITALÍSIMO: sólo quedan la instalación nueva y las rutinas de 9.0.0 y 9.2.0. Un sitio que trae datos de
 * WooCommerce Subscriptions anterior a 9.0 debe actualizar primero el original (docs/SUSCRIPCIONES.md, 1.5): las
 * actualizaciones de datos anteriores no vienen en este plugin.
 */
class WC_Subscriptions_Upgrader {
	/**
	 * DIGITALÍSIMO: hasta qué versión corrieron aquí las rutinas (aparte de wcs_plugin_version, que es un dato compartido
	 * con el original y sólo sube hasta donde las rutinas corrieron enteras).
	 */
	const UPGRADED_OPTION = 'digitalisimo_subscriptions_wcs_upgraded';

	/**
	 * @var   string The database-persisted version number of the Subscriptions Core framework. Retained to support historic migrations.
	 * @since 7.7.0
	 */
	private static string $stored_core_library_version = '0';

	/**
	 * @var   string The database-persisted version number of WooCommerce Subscriptions.
	 * @since 7.7.0
	 */
	private static string $stored_plugin_version = '0';

	/**
	 * Indicates if plugin upgrade routines should potentially be triggered.
	 *
	 * @var   bool
	 * @since 7.7.0
	 */
	private static bool $plugin_upgrades_may_be_needed = false;

	/**
	 * @var string The minimum plugin version whose data this plugin can upgrade (DIGITALÍSIMO: 9.0).
	 */
	private static $minimum_supported_version = '9.0.0';

	/**
	 * Indicates if core library upgrades are needed (only the first install, in this plugin).
	 *
	 * @var   bool
	 * @since 7.7.0
	 */
	private static bool $core_library_upgrades_may_be_needed = false;

	/**
	 * Deprecated variables.
	 *
	 * @deprecated subscriptions-core 7.7.0
	 */
	public static $is_wc_version_2 = false;
	public static $updated_to_wc_2_0;

	/**
	 * Hooks upgrade function to init.
	 *
	 * @since 1.0.0 - Migrated from WooCommerce Subscriptions v1.2
	 */
	public static function init() {
		self::$stored_core_library_version         = (string) get_option( WC_Subscriptions_Admin::$option_prefix . '_active_version', '0' );
		self::$stored_plugin_version               = (string) get_option( WC_Subscriptions::PLUGIN_VERSION_OPTION_NAME, '0' );
		self::$plugin_upgrades_may_be_needed       = version_compare( self::$stored_plugin_version, WC_Subscriptions::$version, '<' ) && WC_Subscriptions::$version !== get_option( self::UPGRADED_OPTION, '' );
		self::$core_library_upgrades_may_be_needed = version_compare( self::$stored_core_library_version, WC_Subscriptions_Core_Plugin::instance()->get_library_version(), '<' );

		if ( self::is_unsupported_upgrade_path() ) {
			add_action( 'admin_notices', array( __CLASS__, 'show_unsupported_upgrade_path_notice' ) );
			return;
		}

		if ( @current_user_can( 'activate_plugins' ) && ( self::$plugin_upgrades_may_be_needed || self::$core_library_upgrades_may_be_needed ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			// Run upgrades as soon as admin hits site
			add_action( 'wp_loaded', [ __CLASS__, 'upgrade' ], 11 );
		}

		WCS_Upgrade_9_0_0::init();
		WCS_Plugin_Upgrade_9_2_0::init();
	}

	/**
	 * DIGITALÍSIMO: data from WooCommerce Subscriptions older than 9.0 is not upgraded here.
	 *
	 * @return bool
	 */
	public static function is_unsupported_upgrade_path() {
		if ( '0' === self::$stored_core_library_version ) {
			return false; // First install.
		}
		return '0' === self::$stored_plugin_version || version_compare( self::$stored_plugin_version, self::$minimum_supported_version, '<' );
	}

	/**
	 * Checks which upgrades need to run and calls the necessary functions for that upgrade.
	 *
	 * @since 1.0.0 - Migrated from WooCommerce Subscriptions v1.2
	 */
	public static function upgrade() {
		update_option( WC_Subscriptions_Admin::$option_prefix . '_previous_version', self::$stored_core_library_version );
		update_option( WC_Subscriptions::PLUGIN_VERSION_OPTION_NAME . '_previous', self::$stored_plugin_version );

		/**
		 * Runs before the plugin upgrade process begins.
		 *
		 * @since 7.7.0 Added $plugin_version and $active_plugin_version.
		 *
		 * @param string $core_library_version        The current Subscriptions Core library version number.
		 * @param string $stored_core_library_version The database-persisted Subscriptions Core library version number (what we are updating from).
		 * @param string $plugin_version              The current plugin version number.
		 * @param string $stored_plugin_version       The database-persisted plugin version number (what we are updating from).
		 */
		do_action(
			'woocommerce_subscriptions_before_upgrade',
			WC_Subscriptions_Core_Plugin::instance()->get_library_version(),
			self::$stored_core_library_version,
			WC_Subscriptions::$version,
			self::$stored_plugin_version
		);

		if ( '0' === self::$stored_core_library_version ) {
			self::first_install();
		}

		if ( self::$plugin_upgrades_may_be_needed ) {
			self::plugin_upgrades();
		}

		self::upgrade_complete();
	}

	/**
	 * First install: the defaults the original set when its stored core library version was still 0.
	 *
	 * @return void
	 */
	private static function first_install(): void {
		// Update the hold stock notification to be one week (if it's still at the default 60 minutes) to prevent cancelling subscriptions using manual renewals and payment methods that can take more than 1 hour.
		$hold_stock_duration = get_option( 'woocommerce_hold_stock_minutes' );

		if ( 60 == $hold_stock_duration ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
			update_option( 'woocommerce_hold_stock_minutes', 60 * 24 * 7 );
		}

		// Allow products & subscriptions to be purchased in the same transaction
		update_option( 'woocommerce_subscriptions_multiple_purchase', 'yes' );

		// Keep track of site url to prevent duplicate payments from staging sites.
		WCS_Staging::set_duplicate_site_url_lock();
	}

	/**
	 * Plugin upgrades (9.0.0 and 9.2.0; the older ones are not included in this plugin).
	 *
	 * @return void
	 */
	private static function plugin_upgrades(): void {
		if ( version_compare( self::$stored_plugin_version, '9.0.0', '<' ) ) {
			WCS_Upgrade_9_0_0::maybe_migrate_proration_option();
			WCS_Upgrade_9_0_0::maybe_enable_subscription_product_types();
		}

		if ( version_compare( self::$stored_plugin_version, '9.2.0', '<' ) ) {
			WCS_Plugin_Upgrade_9_2_0::maybe_normalize_manual_renewal_options();

			// A first install starts on the new switch button default; only a store updating from an earlier version was
			// showing the old one.
			if ( '0' !== self::$stored_core_library_version ) {
				WCS_Plugin_Upgrade_9_2_0::maybe_preserve_switch_button_text();
			}
		}
	}

	/**
	 * When an upgrade is complete, set the active version and fire a hook.
	 *
	 * @since 1.0.0 - Migrated from WooCommerce Subscriptions v1.2
	 */
	public static function upgrade_complete() {
		update_option( WC_Subscriptions_Admin::$option_prefix . '_active_version', WC_Subscriptions_Core_Plugin::instance()->get_library_version() );
		update_option( WC_Subscriptions::PLUGIN_VERSION_OPTION_NAME, self::version_to_store() );
		update_option( self::UPGRADED_OPTION, WC_Subscriptions::$version );

		/**
		 * Runs after plugin upgrades have been set in motion.
		 *
		 * @since 7.7.0 Added $plugin_version and $active_plugin_version.
		 *
		 * @param string $core_library_version        The current Subscriptions Core library version number.
		 * @param string $stored_core_library_version The database-persisted Subscriptions Core library version number (what we are updating from).
		 * @param string $plugin_version              The current plugin version number.
		 * @param string $stored_plugin_version       The database-persisted plugin version number (what we are updating from).
		 */
		do_action(
			'woocommerce_subscriptions_upgraded',
			WC_Subscriptions_Core_Plugin::instance()->get_library_version(),
			self::$stored_core_library_version,
			WC_Subscriptions::$version,
			self::$stored_plugin_version
		);
	}

	/**
	 * DIGITALÍSIMO: la versión de datos que se anota para el original. Con datos de 9.0 o 9.1, las partes de 9.2.0 de
	 * Descargas (su tabla) y de Regalos (la migración de productos) no corren aquí: se deja la versión que había, para que
	 * el original las corra si se vuelve a él (docs/SUSCRIPCIONES.md, «De vuelta»).
	 *
	 * @return string
	 */
	public static function version_to_store() {
		if ( '0' !== self::$stored_plugin_version && version_compare( self::$stored_plugin_version, '9.2.0', '<' ) ) {
			return self::$stored_plugin_version;
		}
		return WC_Subscriptions::$version;
	}

	/**
	 * Load and initialise the background updaters (none left in this plugin).
	 *
	 * @since 1.0.0 - Migrated from WooCommerce Subscriptions v2.4.0
	 */
	public static function initialise_background_updaters() {
	}

	/**
	 * Repair a single item's subtracted base tax meta (a 3.1.0 repair; nothing to do for stores on 9.0 or later).
	 *
	 * @since 3.1.0
	 * @param int $item_id The ID of the item which needs repairing.
	 */
	public static function repair_subtracted_base_taxes( $item_id ) {
	}

	/**
	 * Show an admin notice if the store has data from a Subscriptions version this plugin cannot upgrade.
	 *
	 * @since 7.7.0
	 */
	public static function show_unsupported_upgrade_path_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$message = __( 'DIGITALÍSIMO Subscriptions cannot use this store\'s subscription data yet: it comes from a version older than 9.0 of the original plugin. Reactivate the original plugin, update it to version 9.0 or later so it upgrades its data, and then switch back to DIGITALÍSIMO Subscriptions.', 'digitalisimo-subscriptions' );
		if ( class_exists( 'Digitalisimo_Notices' ) ) {
			Digitalisimo_Notices::show( Digitalisimo_Notices::site( 'subscriptions-old-data' ), 'error', '<p>' . esc_html( $message ) . '</p>', array( 'hash' => self::$stored_core_library_version . '|' . self::$stored_plugin_version, 'cap' => 'activate_plugins' ) );
		}
	}

	/* Deprecated Functions */

	/**
	 * Display an admin notice if the database version is greater than the active version of the plugin.
	 *
	 * @since 2.3.0
	 * @deprecated 1.2.0
	 */
	public static function maybe_add_downgrade_notice() {
		wcs_deprecated_function( __METHOD__, '1.2.0' );
	}
}
