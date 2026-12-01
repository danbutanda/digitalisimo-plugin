<?php
/**
 * Arranque de DIGITALÍSIMO Tienda: compatibilidad declarada con WooCommerce (tablas propias de pedidos y pago de
 * bloques), la pantalla Digitalisimo → Tienda, la convivencia con los originales y la carga de los módulos encendidos.
 * Sin WooCommerce, ningún módulo hace nada (sus ganchos son de WooCommerce) y la pantalla lo dice.
 */
namespace Digitalisimo\Store;

defined( 'ABSPATH' ) || exit;

final class Plugin {
	/** Versión de la API para los plugins de nicho (sube sólo si un gancho cambia de forma incompatible). */
	const API_VERSION = 1;

	/** @var bool */
	private static $booted = false;

	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_compatibility' ) );
		Modules::load();
		add_action( 'plugins_loaded', array( Modules::class, 'load_external' ), 5 );
		add_action( 'plugins_loaded', array( __CLASS__, 'announce' ), 6 );
		// El original de un módulo se activa o se desactiva (también por WP-CLI): cuenta para la puesta al día.
		add_action( 'activated_plugin', array( Modules::class, 'original_activated' ), 10, 2 );
		add_action( 'deactivated_plugin', array( Modules::class, 'original_deactivated' ), 10, 2 );
		if ( is_admin() ) {
			Admin::init();
			Originals::init();
			if ( function_exists( 'plugin_basename' ) ) {
				add_filter( 'plugin_action_links_' . plugin_basename( DIGITALISIMO_STORE_FILE ), array( __CLASS__, 'deactivate_warning' ) );
				add_filter( 'network_admin_plugin_action_links_' . plugin_basename( DIGITALISIMO_STORE_FILE ), array( __CLASS__, 'deactivate_warning' ) );
			}
		}
	}

	/**
	 * Plugins: con suscripciones vivas, «Desactivar» Tienda pide confirmarlo (mientras esté desactivada no se renuevan ni
	 * se avisan; al volver se ponen al día).
	 *
	 * @param string[] $links Enlaces de la fila de Tienda.
	 * @return string[]
	 */
	public static function deactivate_warning( $links ) {
		if ( ! is_array( $links ) || ! isset( $links['deactivate'] ) || ! Modules::is_loaded( 'subscriptions' ) ) {
			return $links;
		}
		$live = Modules::live_subscriptions();
		if ( $live > 0 ) {
			$message             = sprintf( 'Hay %d suscripciones vivas: mientras DIGITALÍSIMO Tienda esté desactivado no se renuevan ni se avisan (no se borran; al volver a activarlo se ponen al día). ¿Desactivarlo?', $live );
			$links['deactivate'] = preg_replace( '/^<a /', '<a onclick="return confirm(' . esc_attr( wp_json_encode( $message ) ) . ');" ', (string) $links['deactivate'], 1 );
		}
		return $links;
	}

	/**
	 * Avisa a los plugins de nicho que Tienda está lista: `digitalisimo_store_loaded` con la versión de la API. Un nicho
	 * que no recibe este aviso no debe hacer nada (Tienda no está activa).
	 */
	public static function announce() {
		do_action( 'digitalisimo_store_loaded', self::API_VERSION );
	}

	/** HPOS y pago de bloques: todo acceso a pedidos pasa por la API de WooCommerce y las reglas usan sus filtros. */
	public static function declare_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', DIGITALISIMO_STORE_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', DIGITALISIMO_STORE_FILE, true );
		}
	}
}
