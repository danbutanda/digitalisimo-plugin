<?php
/**
 * Cargador de clases de DIGITALÍSIMO Suscripciones: el mapa generado por scripts/subscriptions-import.sh
 * (includes/digitalisimo/classmap.php) en lugar del cargador de Composer del original. Sólo resuelve las clases del
 * mapa, con su ruta relativa a la carpeta del plugin; cualquier otra la deja a los demás cargadores.
 */
defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'digitalisimo_subscriptions_autoload' ) ) {
	/**
	 * @param string $class Nombre completo de la clase pedida.
	 */
	function digitalisimo_subscriptions_autoload( $class ) {
		static $map = null;
		if ( null === $map ) {
			$map = require __DIR__ . '/classmap.php';
		}
		$key = strtolower( ltrim( (string) $class, '\\' ) );
		if ( isset( $map[ $key ] ) ) {
			// Rutas relativas a la carpeta del módulo (dos niveles arriba de aquí), sin constantes del plugin anfitrión.
			require_once dirname( __DIR__, 2 ) . '/' . $map[ $key ];
		}
	}
	spl_autoload_register( 'digitalisimo_subscriptions_autoload' );
}
