<?php
namespace Digitalisimo\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Cabecera y feed sin rastro de terceros (fase 1 de «eliminar todo rastro», orden del dueño del 2026-12-09). Sólo con los
 * filtros de cada origen, sin búfer propio sobre la página (un búfer dentro de wp_head o wp_footer rompía a los plugins
 * que abren el suyo en template_redirect y lo cierran ahí, revisión del 2026-12-10):
 *
 * - `the_generator`: ni la meta generator de WordPress en la cabecera ni su `<generator>` en los feeds (rss2, atom, rdf,
 *   comment). El generator de WooCommerce se agrega dentro (`get_the_generator_*`) y se va con él. La exportación WXR
 *   conserva su comentario (sólo la descarga el administrador).
 * - Site Kit (comprobado en su versión 1.193.0): su meta generator sale por `googlesitekit_generator`, que se vacía, y
 *   los comentarios que rodean sus etiquetas («… added by Site Kit») se imprimen con su texto traducible, que en el front
 *   y en el acceso se vacía por su dominio de traducción (`gettext_google-site-kit`, en el idioma que sea): queda un
 *   comentario vacío. Sus etiquetas de verificación y de analítica no se tocan. En el escritorio, la REST, AJAX y el
 *   cron el texto no cambia: su revisión de etiquetas lo busca en la portada y, sin él, reconoce la etiqueta por su
 *   código.
 *
 * El filtro `digitalisimo_tools_clean_head` en false lo apaga; se lee en cada llamada, así que vale también desde el
 * functions.php del tema o un fragmento de código.
 */
final class Head_Trace {
	/** Texto (en inglés, el original de Site Kit) de los comentarios que rodean sus etiquetas. */
	const SITE_KIT_COMMENT = 'added by Site Kit';

	public static function init() {
		add_filter( 'the_generator', array( __CLASS__, 'generator' ), PHP_INT_MAX, 2 );
		add_filter( 'googlesitekit_generator', array( __CLASS__, 'site_kit_generator' ), PHP_INT_MAX );
		add_filter( 'gettext_google-site-kit', array( __CLASS__, 'site_kit_text' ), PHP_INT_MAX, 2 );
	}

	/** ¿Está encendida en esta llamada? */
	public static function enabled(): bool {
		return (bool) apply_filters( 'digitalisimo_tools_clean_head', true );
	}

	/** El generator de WordPress, salvo en la exportación WXR. */
	public static function generator( $html, $type = '' ) {
		return 'export' === $type || ! self::enabled() ? $html : '';
	}

	/** La meta generator de Site Kit. */
	public static function site_kit_generator( $html ) {
		return self::enabled() ? '' : $html;
	}

	/** El texto de los comentarios de Site Kit, sólo donde se imprime para un visitante (front y acceso). */
	public static function site_kit_text( $translation, $text = '' ) {
		if ( ! is_string( $text ) || false === stripos( $text, self::SITE_KIT_COMMENT ) ) {
			return $translation;
		}
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! self::enabled() ) {
			return $translation;
		}
		return '';
	}
}
