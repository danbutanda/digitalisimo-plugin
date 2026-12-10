<?php
namespace Digitalisimo\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Cabecera y feed sin rastro de terceros (fase 1 de «eliminar todo rastro», orden del dueño del 2026-12-09).
 *
 * - `the_generator`: ni la meta generator de WordPress en la cabecera ni su `<generator>` en los feeds (rss2, atom, rdf,
 *   comment). Como el generator de WooCommerce se agrega dentro (`get_the_generator_*`), también se va. La exportación
 *   WXR conserva su comentario (sólo la descarga el administrador).
 * - wp_head, wp_body_open, wp_footer, login_head y login_footer se envuelven en un búfer de punta a punta
 *   (PHP_INT_MIN → PHP_INT_MAX) y se quitan toda `<meta name="generator">` (Site Kit la imprime con una función
 *   anónima que no se puede desenganchar) y los comentarios HTML de Site Kit («… added by Site Kit», también
 *   traducidos). Sus etiquetas de verificación y de analítica no se tocan, ni ningún otro comentario.
 * Si un tercero deja abierto un búfer dentro del gancho (o cierra el nuestro), no se toca nada: la salida sale completa,
 * sin limpiar. El filtro `digitalisimo_tools_clean_head` en false lo apaga.
 */
final class Head_Trace {
	const HOOKS = array( 'wp_head', 'wp_body_open', 'wp_footer', 'login_head', 'login_footer' );

	/** @var int[] nivel de búfer de cada vuelta abierta */
	private static $levels = array();

	public static function init() {
		if ( ! apply_filters( 'digitalisimo_tools_clean_head', true ) ) {
			return;
		}
		add_filter( 'the_generator', array( __CLASS__, 'generator' ), PHP_INT_MAX, 2 );
		foreach ( self::HOOKS as $hook ) {
			add_action( $hook, array( __CLASS__, 'start' ), PHP_INT_MIN );
			add_action( $hook, array( __CLASS__, 'stop' ), PHP_INT_MAX );
		}
	}

	/** El generator de WordPress, salvo en la exportación WXR. */
	public static function generator( $html, $type = '' ) {
		return 'export' === $type ? $html : '';
	}

	public static function start() {
		if ( ob_start() ) {
			self::$levels[] = ob_get_level();
		}
	}

	public static function stop() {
		$level = array_pop( self::$levels );
		if ( null === $level || ob_get_level() !== $level ) {
			return; // Un búfer ajeno quedó abierto encima del nuestro, o el nuestro ya se cerró: no se toca.
		}
		echo self::clean( (string) ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- salida de otros ganchos, sólo recortada.
	}

	/** Sin `<meta name="generator">` ni comentarios HTML de Site Kit. */
	public static function clean( string $html ): string {
		if ( false === stripos( $html, 'generator' ) && false === stripos( $html, 'kit' ) ) {
			return $html;
		}
		$html = preg_replace( '/[ \t]*<meta\s[^>]*\bname\s*=\s*(["\']?)generator\1[\s\/>][^>]*>?[ \t]*\r?\n?/i', '', $html ) ?? $html;
		$html = preg_replace( '/[ \t]*<!--(?:(?!-->).)*?\bsite[\s_-]*kit\b(?:(?!-->).)*-->[ \t]*\r?\n?/is', '', $html ) ?? $html;
		return $html;
	}
}
