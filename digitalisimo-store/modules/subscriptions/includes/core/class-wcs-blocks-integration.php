<?php
use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

/**
 * Modificado por DIGITALÍSIMO, 2026-11-30 (cambios en DIGITALISIMO_CHANGES.md).
 * Class for integrating with WooCommerce Blocks
 *
 * @package WooCommerce Subscriptions
 * @since   1.0.0 - Migrated from WooCommerce Subscriptions v3.1.0
 */
class WCS_Blocks_Integration implements IntegrationInterface {

	/** Handle propio del script del carrito y el pago de bloques. */
	const SCRIPT_HANDLE = 'digitalisimo-subscriptions-blocks';
	/**
	 * The name of the integration.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'subscriptions';
	}

	/**
	 * When called invokes any initialization/setup for the integration.
	 */
	public function initialize() {
		// DIGITALÍSIMO: JavaScript propio y legible, sin compilación (el compilado del original, build/index.js, no
		// traía fuente y no se distribuye).
		$script_path = 'assets/digitalisimo/blocks.js';
		$script_url  = \WC_Subscriptions_Core_Plugin::instance()->get_subscriptions_core_directory_url( $script_path );

		wp_register_script(
			self::SCRIPT_HANDLE,
			$script_url,
			array( 'wc-blocks-checkout', 'wc-price-format', 'wc-settings', 'wp-data', 'wp-element', 'wp-i18n', 'wp-plugins' ),
			self::get_file_version( \WC_Subscriptions_Plugin::instance()->get_plugin_directory( $script_path ) ),
			true
		);
		wp_set_script_translations(
			self::SCRIPT_HANDLE,
			'digitalisimo-subscriptions',
			\WC_Subscriptions_Plugin::instance()->get_plugin_directory( 'languages' )
		);
	}

	/**
	 * Returns an array of script handles to enqueue in the frontend context.
	 *
	 * @return string[]
	 */
	public function get_script_handles() {
		return array( self::SCRIPT_HANDLE );
	}

	/**
	 * Returns an array of script handles to enqueue in the editor context.
	 *
	 * @return string[]
	 */
	public function get_editor_script_handles() {
		return array( self::SCRIPT_HANDLE );
	}

	/**
	 * An array of key, value pairs of data made available to the block on the client side.
	 *
	 * @return array
	 */
	public function get_script_data() {
		return array(
			'woocommerce-subscriptions-blocks' => 'active',
			'place_order_override'             => $this->get_place_order_button_text_override(),
		);
	}

	/**
	 * Get the file modified time as a cache buster if we're in dev mode.
	 *
	 * @param string $file Local path to the file.
	 * @return string The cache buster value to use for the given file.
	 */
	public static function get_file_version( $file ) {
		if ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG && file_exists( $file ) ) {
			return filemtime( $file );
		}
		return defined( 'DIGITALISIMO_SUBSCRIPTIONS_VERSION' ) ? DIGITALISIMO_SUBSCRIPTIONS_VERSION : \WC_Subscriptions_Core_Plugin::instance()->get_library_version();
	}

	/**
	 * Fetches the place order button text if it has been overridden by one of Woo Subscription's methods.
	 *
	 * @return string|null The overridden place order button text or null if it hasn't been overridden.
	 */
	protected function get_place_order_button_text_override() {
		$default           = null;
		$order_button_text = $default;

		// Check if any of our button text override functions (hooked onto 'woocommerce_order_button_text') change the default text.
		$callbacks = [
			[ 'WC_Subscriptions_Checkout', 'order_button_text' ],
			[ \WC_Subscriptions_Core_Plugin::instance()->get_cart_handler( 'WCS_Cart_Renewal' ), 'order_button_text' ],
			[ \WC_Subscriptions_Core_Plugin::instance()->get_cart_handler( 'WCS_Cart_Switch' ), 'order_button_text' ],
			[ \WC_Subscriptions_Core_Plugin::instance()->get_cart_handler( 'WCS_Cart_Resubscribe' ), 'order_button_text' ],
		];

		foreach ( $callbacks as $callback ) {
			if ( ! is_callable( $callback ) ) {
				continue;
			}

			$order_button_text = call_user_func( $callback, $default );

			if ( $order_button_text !== $default ) {
				break;
			}
		}

		return $order_button_text;
	}
}
