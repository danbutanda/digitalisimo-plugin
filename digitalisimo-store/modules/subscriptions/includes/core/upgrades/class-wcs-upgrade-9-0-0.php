<?php
/**
 * Modificado por DIGITALÍSIMO, 2026-11-30 (cambios en DIGITALISIMO_CHANGES.md).
 * Upgrade script for version 9.0.0
 *
 * @version 9.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

class WCS_Upgrade_9_0_0 {

	/**
	 * DIGITALÍSIMO: sin la migración de productos de All Products for Subscriptions (no viene en el plugin).
	 */
	public static function init() {
	}

	/**
	 * Migrate the legacy proration option to the new first billing behavior option.
	 *
	 * Runs once on upgrade. Guarded by checking whether the new option is already set.
	 *
	 * @since 9.0.0
	 */
	public static function maybe_migrate_proration_option() {
		// If the new option is already set, migration has already run — do nothing.
		if ( false !== get_option( 'woocommerce_subscriptions_first_billing_behavior', false ) ) {
			return;
		}

		WCS_Upgrade_Logger::add( 'Migrating proration option to first billing behavior.' );

		// If sync was disabled on the old store, the proration setting was inert — always migrate to 'full'.
		if ( 'yes' !== get_option( 'woocommerce_subscriptions_sync_payments' ) ) {
			update_option( 'woocommerce_subscriptions_first_billing_behavior', 'full' );
			WCS_Upgrade_Logger::add( 'Proration option migration complete. Sync was disabled; migrated to full.' );
			return;
		}

		$old_value = get_option( 'woocommerce_subscriptions_prorate_synced_payments', 'no' );

		switch ( $old_value ) {
			case 'no':
				update_option( 'woocommerce_subscriptions_first_billing_behavior', 'next_billing_date' );
				break;
			case 'virtual':
				update_option( 'woocommerce_subscriptions_first_billing_behavior', 'prorate' );
				update_option( 'woocommerce_subscriptions_prorate_virtual', 'yes' );
				update_option( 'woocommerce_subscriptions_prorate_physical', 'no' );
				break;
			case 'yes':
				update_option( 'woocommerce_subscriptions_first_billing_behavior', 'prorate' );
				update_option( 'woocommerce_subscriptions_prorate_virtual', 'yes' );
				update_option( 'woocommerce_subscriptions_prorate_physical', 'yes' );
				break;
			case 'recurring':
			default:
				update_option( 'woocommerce_subscriptions_first_billing_behavior', 'full' );
				break;
		}

		WCS_Upgrade_Logger::add( sprintf( 'Proration option migration complete. Old value: %s.', $old_value ) );
	}

	/**
	 * Enable subscription product type creation settings if matching products exist.
	 *
	 * Checks if the store has any simple subscription or variable subscription products
	 * and enables the corresponding creation settings. Only runs for stores that had
	 * standalone APFS installed.
	 *
	 * @since 9.0.0
	 */
	public static function maybe_enable_subscription_product_types() {
		WCS_Upgrade_Logger::add( 'Checking for existing subscription product types to enable creation settings.' );

		// Check for simple subscription products.
		$simple_subscriptions = wc_get_products(
			array(
				'type'   => 'subscription',
				'limit'  => 1,
				'return' => 'ids',
				'status' => 'any',
			)
		);

		if ( ! empty( $simple_subscriptions ) ) {
			update_option( 'woocommerce_subscriptions_enable_simple_subscription', 'yes' );
			WCS_Upgrade_Logger::add( 'Simple subscription products found. Enabled simple subscription product creation.' );
		}

		// Check for variable subscription products.
		$variable_subscriptions = wc_get_products(
			array(
				'type'   => 'variable-subscription',
				'limit'  => 1,
				'return' => 'ids',
				'status' => 'any',
			)
		);

		if ( ! empty( $variable_subscriptions ) ) {
			update_option( 'woocommerce_subscriptions_enable_variable_subscription', 'yes' );
			WCS_Upgrade_Logger::add( 'Variable subscription products found. Enabled variable subscription product creation.' );
		}

		WCS_Upgrade_Logger::add( 'Subscription product type settings migration complete.' );
	}
}
