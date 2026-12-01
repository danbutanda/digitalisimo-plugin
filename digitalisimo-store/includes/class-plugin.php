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
		if ( is_admin() ) {
			Admin::init();
			Originals::init();
		}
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
