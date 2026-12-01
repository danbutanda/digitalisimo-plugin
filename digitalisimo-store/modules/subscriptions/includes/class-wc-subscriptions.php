<?php
/**
 * Modificado por DIGITALÍSIMO, 2026-11-30 (cambios en DIGITALISIMO_CHANGES.md).
 * The main subscriptions class (antes en woocommerce-subscriptions.php, el archivo principal del original).
 *
 * DIGITALÍSIMO: el archivo principal es digitalisimo-subscriptions.php, que decide si este código se carga (convivencia
 * con el original) y arranca el plugin con Digitalisimo\Subscriptions\Plugin. Aquí queda sólo la clase.
 *
 * Original: WooCommerce Subscriptions 9.4.2.
 * License: GNU General Public License v3.0
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 * Copyright: © 2025 WooCommerce
 *
 * @package WooCommerce Subscriptions
 * @author  WooCommerce.
 * @since   1.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * The main subscriptions class.
 *
 * @since 1.0
 */
class WC_Subscriptions {
	/**
	 * Name of the option field used to store the active plugin version. This is principally
	 * used in support of plugin update logic.
	 */
	public const PLUGIN_VERSION_OPTION_NAME = 'wcs_plugin_version';

	/** @var string */
	public static $name = 'subscription';

	/** @var string */
	public static $activation_transient = 'woocommerce_subscriptions_activated';

	/** @var string */
	public static $plugin_file = DIGITALISIMO_SUBSCRIPTIONS_FILE; // DIGITALÍSIMO: el archivo principal propio, no este.

	/**
	 * The version this install reports and stores.
	 *
	 * During a release candidate this deliberately differs from the `Version:` plugin header
	 * above: the header carries the `-rcN` suffix, this does not. The header is what WordPress
	 * and the original's updater compare, so it has to sort below the final release or a
	 * tester is never offered the update. This value is what
	 * {@see WC_Subscriptions_Upgrader::upgrade_complete()} writes into the `wcs_plugin_version`
	 * option, and every upgrade routine gates on that option - carrying `-rcN` here would make
	 * `version_compare( '9.2.0-rc2', '9.2.0', '<' )` true and re-run the whole 9.2.0 upgrade
	 * block when a tester updates to the release, on a store that has been in use for a week.
	 *
	 * Do not "fix" the mismatch. See `.ai/commands/release-candidate.md`.
	 *
	 * @var string
	 */
	public static $version = '9.4.2'; // WRCS: DEFINED_VERSION. No RC suffix: prevent upgrades from running again at final release.

	/** @var string */
	public static $wc_minimum_supported_version = '7.7';

	/** @var WCS_Cache_Manager */
	public static $cache;

	/**
	 * Set up the class, including it's hooks & filters, when the file is loaded.
	 *
	 * @since 1.0
	 * @since 8.8.0 The $autoloader parameter is no longer used; classes are loaded via Composer.
	 *
	 * @param mixed $autoloader Unused. Retained for backwards compatibility.
	 */
	public static function init( $autoloader = null ) {
		$plugin      = new WC_Subscriptions_Plugin( $autoloader );
		self::$cache = $plugin->cache;
	}

	/*
	 * Plugin House Keeping
	 */

	/**
	 * Called when WooCommerce is inactive or running and out-of-date version to display an inactive notice.
	 *
	 * @deprecated 5.0.0
	 *
	 * @since 1.2
	 */
	public static function woocommerce_inactive_notice() {
		_deprecated_function( __METHOD__, '5.0.0', 'WC_Subscriptions_Dependency_Manager::display_dependency_admin_notice' );
		$dependency_manager = new WC_Subscriptions_Dependency_Manager( self::$wc_minimum_supported_version );
		$dependency_manager->display_dependency_admin_notice();
	}

	/* Deprecated Functions */

	/**
	 * Handle deprecation function calls.
	 *
	 * @since 4.0.0
	 *
	 * @param string $method    The name of the method being called.
	 * @param array  $arguments An array containing the parameters passed to the method.
	 *
	 * @return void|mixed The value returned from a deprecated function replacement or null.
	 */
	public static function __callStatic( $method, $arguments ) {
		static $deprecation_handler = null;

		// Initialise the handler if we dont have one already.
		if ( ! $deprecation_handler ) {
			$deprecation_handler = new WC_Subscriptions_Deprecation_Handler();
		}

		if ( $deprecation_handler->is_deprecated( $method ) ) {
			$deprecation_handler->trigger_notice( $method );

			return $deprecation_handler->call_replacement( $method, $arguments );
		} else {
			// Trigger an error consistant with PHP if the function called doesn't exist.
			$class = __CLASS__;
			$trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 1 ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace, QITStandard.PHP.DebugCode.DebugFunctionFound -- Reports the caller in the error below, mirroring PHP's native undefined-method message. Not leftover debug output.
			$file  = $trace[0]['file'];
			$line  = $trace[0]['line'];
			throw new Error( "Call to undefined method $class::$method() in $file on line $line" ); //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
}

/**
 * Add woocommerce_inbox_variant for the Remote Inbox Notification.
 *
 * P2 post can be found at https://wp.me/paJDYF-1uJ.
 */
