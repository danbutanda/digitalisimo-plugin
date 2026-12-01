<?php
/**
 * Endpoints de Mi cuenta (docs/SUSCRIPCIONES.md, D11): en un sitio nuevo, «suscripciones» y «ver-suscripcion»; un sitio
 * que ya usaba el original conserva los suyos («subscriptions» y «view-subscription», o los que haya configurado) para no
 * romper enlaces. Siguen siendo configurables en WooCommerce → Ajustes → Avanzado, como siempre.
 */
namespace Digitalisimo\Subscriptions;

defined( 'ABSPATH' ) || exit;

final class Endpoints {
	const LIST_OPTION = 'woocommerce_myaccount_subscriptions_endpoint';
	const VIEW_OPTION = 'woocommerce_myaccount_view_subscription_endpoint';
	const SPANISH     = array( self::LIST_OPTION => 'suscripciones', self::VIEW_OPTION => 'ver-suscripcion' );
	const ORIGINAL    = array( self::LIST_OPTION => 'subscriptions', self::VIEW_OPTION => 'view-subscription' );

	public static function init() {
		foreach ( array( self::LIST_OPTION, self::VIEW_OPTION ) as $option ) {
			add_filter( 'default_option_' . $option, array( __CLASS__, 'default_value' ), 10, 2 );
		}
	}

	/**
	 * ¿Ya corrió aquí el original (o este plugin en una versión anterior)? Sus opciones de versión lo dicen.
	 *
	 * @return bool
	 */
	public static function site_had_subscriptions() {
		foreach ( array( 'woocommerce_subscriptions_active_version', 'wcs_plugin_version', Plugin::VERSION_OPTION ) as $option ) {
			if ( false !== get_option( $option, false ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Valor por omisión mientras la opción no existe (la primera carga, antes de install()).
	 *
	 * @param mixed  $default Valor por omisión pedido.
	 * @param string $option  Opción.
	 * @return mixed
	 */
	public static function default_value( $default, $option ) {
		if ( ! isset( self::SPANISH[ $option ] ) ) {
			return $default;
		}
		return self::site_had_subscriptions() ? self::ORIGINAL[ $option ] : self::SPANISH[ $option ];
	}

	/**
	 * Guarda los endpoints la primera vez (nunca cambia uno que ya existe) y regenera los enlaces permanentes.
	 */
	public static function install() {
		$values  = self::site_had_subscriptions() ? self::ORIGINAL : self::SPANISH;
		$changed = false;
		foreach ( $values as $option => $value ) {
			// Sin el valor por omisión propio: aquí importa si la opción existe de verdad.
			remove_filter( 'default_option_' . $option, array( __CLASS__, 'default_value' ), 10 );
			if ( false === get_option( $option, false ) ) {
				$changed = add_option( $option, $value ) || $changed;
			}
			add_filter( 'default_option_' . $option, array( __CLASS__, 'default_value' ), 10, 2 );
		}
		if ( $changed ) {
			add_action( 'wp_loaded', 'flush_rewrite_rules' );
		}
	}
}
