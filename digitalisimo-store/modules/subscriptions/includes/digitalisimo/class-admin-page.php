<?php
/**
 * Pantalla «Suscripciones» en el menú Digitalisimo (diseño compartido digitalisimo-ui/): estado, números y accesos.
 * Las pantallas de WooCommerce que se quedan del original (lista y edición de la suscripción, ajustes) siguen con su
 * estilo.
 */
namespace Digitalisimo\Subscriptions;

defined( 'ABSPATH' ) || exit;

final class Admin_Page {
	const SLUG = 'digitalisimo-subscriptions';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 25 );
	}

	/** Submenú del menú Digitalisimo (lo crea si ningún otro plugin lo creó). */
	public static function menu() {
		if ( empty( $GLOBALS['admin_page_hooks']['digitalisimo'] ) ) {
			add_menu_page( 'Digitalisimo', 'Digitalisimo', 'manage_woocommerce', 'digitalisimo', array( __CLASS__, 'page' ), 'dashicons-chart-line', 56 );
			add_submenu_page( 'digitalisimo', __( 'Subscriptions', 'digitalisimo-subscriptions' ), __( 'Subscriptions', 'digitalisimo-subscriptions' ), 'manage_woocommerce', self::SLUG, array( __CLASS__, 'page' ) );
			remove_submenu_page( 'digitalisimo', 'digitalisimo' );
			return;
		}
		add_submenu_page( 'digitalisimo', __( 'Subscriptions', 'digitalisimo-subscriptions' ), __( 'Subscriptions', 'digitalisimo-subscriptions' ), 'manage_woocommerce', self::SLUG, array( __CLASS__, 'page' ) );
	}

	/**
	 * Cuántas suscripciones hay en un estado (consulta de conteo del almacén de WooCommerce, sin cargar objetos).
	 *
	 * @param string $status Estado.
	 * @return int
	 */
	private static function count( $status ) {
		if ( ! function_exists( 'wcs_get_subscriptions' ) ) {
			return 0;
		}
		$ids = wcs_get_subscriptions(
			array(
				'subscription_status'    => $status,
				'subscriptions_per_page' => -1,
				'return'                 => 'ids',
			)
		);
		return is_array( $ids ) ? count( $ids ) : 0;
	}

	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to see this page.', 'digitalisimo-subscriptions' ) );
		}
		$list     = function_exists( 'wcs_get_page_screen_id' ) && function_exists( 'wcs_is_custom_order_tables_usage_enabled' ) && wcs_is_custom_order_tables_usage_enabled() ? admin_url( 'admin.php?page=wc-orders--shop_subscription' ) : admin_url( 'edit.php?post_type=shop_subscription' );
		$settings = class_exists( 'WC_Subscriptions_Admin' ) ? \WC_Subscriptions_Admin::settings_tab_url() : admin_url( 'admin.php?page=wc-settings' );
		$numbers  = array(
			'active'  => array( __( 'Active', 'digitalisimo-subscriptions' ), self::count( 'active' ) ),
			'on-hold' => array( __( 'On hold', 'digitalisimo-subscriptions' ), self::count( 'on-hold' ) ),
			'pending-cancel' => array( __( 'Pending cancellation', 'digitalisimo-subscriptions' ), self::count( 'pending-cancel' ) ),
		);
		echo '<div class="wrap"><h1>' . esc_html__( 'DIGITALÍSIMO Suscripciones', 'digitalisimo-subscriptions' ) . '</h1><hr class="wp-header-end">';
		echo '<div class="card" style="max-width:none"><h2>' . esc_html__( 'Subscriptions', 'digitalisimo-subscriptions' ) . '</h2><p>';
		foreach ( $numbers as $status => $row ) {
			echo '<span style="margin-right:16px">' . esc_html( $row[0] ) . ': <strong>' . esc_html( number_format_i18n( $row[1] ) ) . '</strong></span>';
		}
		echo '</p><p><a class="button button-primary" href="' . esc_url( $list ) . '">' . esc_html__( 'See subscriptions', 'digitalisimo-subscriptions' ) . '</a> <a class="button" href="' . esc_url( $settings ) . '">' . esc_html__( 'Settings', 'digitalisimo-subscriptions' ) . '</a></p></div>';
		echo '<div class="card" style="max-width:none"><h2>' . esc_html__( 'Manual renewal', 'digitalisimo-subscriptions' ) . '</h2><p>' . esc_html(
			Manual_Renewal::enabled()
				? sprintf(
					/* translators: 1-3: days in advance (yearly, half-yearly, monthly), 4-5: grace days (yearly, other). */
					__( 'On: the renewal order is created %1$d, %2$d or %3$d days before the due date (yearly, half-yearly, monthly) and an unpaid subscription stays active %4$d or %5$d days after it (yearly, other periods).', 'digitalisimo-subscriptions' ),
					Manual_Renewal::setting( 'advance_year' ),
					Manual_Renewal::setting( 'advance_half' ),
					Manual_Renewal::setting( 'advance_month' ),
					Manual_Renewal::setting( 'grace_year' ),
					Manual_Renewal::setting( 'grace_month' )
				)
				: __( 'Off: renewals work as in the original plugin (on hold on the due date, renewal order created that day).', 'digitalisimo-subscriptions' )
		) . '</p><p>' . esc_html__( 'Payments received in cash, by transfer or by deposit are recorded from each subscription with «Record manual payment».', 'digitalisimo-subscriptions' ) . '</p></div>';
		echo '<div class="card" style="max-width:none"><h2>' . esc_html__( 'About', 'digitalisimo-subscriptions' ) . '</h2><p>' . esc_html(
			sprintf(
				/* translators: 1: own version, 2: compatibility version. */
				__( 'Version %1$s. Compatible with the data, hooks and payment gateways of the original subscriptions plugin (version %2$s); see COPYING and DIGITALISIMO_CHANGES.md in the plugin folder.', 'digitalisimo-subscriptions' ),
				Plugin::version(),
				class_exists( 'WC_Subscriptions' ) ? \WC_Subscriptions::$version : '—'
			)
		) . '</p></div></div>';
	}
}
