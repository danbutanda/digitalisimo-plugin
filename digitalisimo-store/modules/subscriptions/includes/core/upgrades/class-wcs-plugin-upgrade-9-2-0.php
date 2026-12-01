<?php
/**
 * Modificado por DIGITALÍSIMO, 2026-11-30 (cambios en DIGITALISIMO_CHANGES.md).
 * Upgrade script for version 9.2.0
 *
 * @version 9.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * WCS_Plugin_Upgrade_9_2_0 class.
 */
class WCS_Plugin_Upgrade_9_2_0 {

	/**
	 * DIGITALÍSIMO: sin la tabla de Descargas ni la migración de Regalos (no vienen en el plugin).
	 */
	public static function init() {
	}

	/**
	 * Normalize the manual/automatic renewal option pair on stores holding the contradictory state.
	 *
	 * Before 9.2.0 the pairing between "Accept manual renewals" and its child "Turn off automatic
	 * payments" was only kept consistent by the settings form; write paths that save one option at a
	 * time (the plugin's REST settings group, WP-CLI) could store the child as 'yes' with the parent
	 * off. That state behaved as forced-manual renewals, because the runtime read the child option
	 * alone. 9.2.0 makes the child take effect only while the parent is enabled
	 * ({@see WCS_Manual_Renewal_Manager::is_manual_renewal_required()}), which would silently flip
	 * such a store to automatic renewals - charging saved payment methods the merchant explicitly
	 * turned off. Preserve the store's effective behavior instead by enabling the parent, and leave a
	 * traceable log line. Note the disclosed side effect: accepting manual renewals also makes payment
	 * gateways that do not support recurring payments available at subscription checkout (that is part
	 * of what the parent option means), which the contradictory pre-upgrade state suppressed. This runs
	 * from the standard capability-gated upgrader, so a store updated without an admin request keeps
	 * the pre-normalization behavior gap until an admin next visits wp-admin - an accepted trade-off
	 * (plain option reads/writes, no fatal risk either way).
	 *
	 * @since 9.2.0
	 */
	public static function maybe_normalize_manual_renewal_options() {
		$option_prefix = WC_Subscriptions_Admin::$option_prefix;

		if ( 'yes' !== get_option( $option_prefix . '_turn_off_automatic_payments', 'no' ) || 'yes' === get_option( $option_prefix . '_accept_manual_renewals', 'no' ) ) {
			return;
		}

		/*
		 * Plain, idempotent option writes: enabling the parent makes the already-stored child value take
		 * effect again, and re-asserting the child is a defensive no-op that also repairs a store where
		 * only the parent row was missing. Safe regardless of which rows exist.
		 */
		update_option( $option_prefix . '_accept_manual_renewals', 'yes' );
		update_option( $option_prefix . '_turn_off_automatic_payments', 'yes' );

		WCS_Upgrade_Logger::add( 'Enabled "Accept Manual Renewals": the store had "Turn off automatic payments" enabled without it. 9.2.0 enforces the pairing between the two settings, and enabling the parent preserves the store\'s existing forced-manual-renewal behavior. Note: accepting manual renewals also makes payment gateways without recurring-payment support available at subscription checkout. Disable both under WooCommerce > Settings > Subscriptions to return to automatic payments.' );
	}

	/**
	 * Keep the switch button label a store was showing before 9.2.0 changed the unset default.
	 *
	 * The storefront switch link and the settings field fell back to "Upgrade or Downgrade" when the
	 * option had never been saved; 9.2.0 changed that fallback to "Switch". Storing the old label for a
	 * store with no saved value keeps its link as it was and leaves "Switch" to new installs. Any saved
	 * value, a cleared one included, is the store's own and stays.
	 *
	 * The label is stored in the site language, the language the storefront rendered the fallback in.
	 * This runs on an admin-capable request, usually in wp-admin, where a plain `__()` follows the acting
	 * user's profile language. A stored label is a single language from here on, as it already was for
	 * every store that saved the tab; a store translating the fallback per request through a
	 * multilingual plugin loses that.
	 *
	 * Only meaningful for a store updating from an earlier version; the caller skips first installs.
	 *
	 * @since 9.2.0
	 */
	public static function maybe_preserve_switch_button_text() {
		$option_name = WC_Subscriptions_Admin::$option_prefix . '_switch_button_text';

		if ( false !== get_option( $option_name ) ) {
			return;
		}

		$site_locale = get_locale();

		// WordPress refuses to switch to a site language it has no language pack for. Such a store showed the
		// untranslated default, so that is stored rather than the acting user's translation of it.
		wc_switch_to_site_locale();
		$switched = determine_locale() === $site_locale;
		$label    = $switched ? __( 'Upgrade or Downgrade', 'digitalisimo-subscriptions' ) : 'Upgrade or Downgrade';
		wc_restore_locale();

		update_option( $option_name, $label );

		WCS_Upgrade_Logger::add( 'Stored "Upgrade or Downgrade" as the switch button text: the store had no saved value and was showing that pre-9.2.0 default, which 9.2.0 changed to "Switch" for unsaved values. Change the label under WooCommerce > Settings > Subscriptions.' );
	}
}
