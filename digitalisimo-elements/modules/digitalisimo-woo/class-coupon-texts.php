<?php
namespace Digitalisimo\Elements\Woo;

defined( 'ABSPATH' ) || exit;

/**
 * Textos del formulario del cupón del carrito y de finalizar compra (los widgets de PRO incluidos y los propios), listos
 * para pintar a partir del valor de su control:
 * - en un sitio que no está en inglés, vacío o igual al texto en inglés que PRO traía antes por defecto (lo guardaban la
 *   conversión y algunos kits) sale el texto por defecto en español;
 * - en un sitio en inglés, vacío o igual al texto español por defecto sale el inglés de siempre (un «Apply coupon»
 *   guardado se respeta);
 * - cualquier otro valor se respeta. Sin escapar.
 */
final class Coupon_Texts {
	/** Control => texto por defecto en inglés de antes. */
	const ENGLISH = array(
		'apply_coupon_button_text'       => 'Apply coupon',
		'coupon_placeholder_text'        => 'Coupon code',
		'coupon_section_title_text'      => 'Have a coupon?',
		'coupon_section_title_link_text' => 'Click here to enter your coupon code',
		'coupon_description_text'        => 'If you have a coupon code, please apply it below.',
		'coupon_button_text'             => 'Apply',
	);

	/** Control => texto por defecto en español (el `default` de los controles). */
	public static function spanish( string $key ): string {
		switch ( $key ) {
			case 'apply_coupon_button_text':
				return __( 'Aplicar cupón', 'pro-elements' );
			case 'coupon_placeholder_text':
				return __( 'Código de cupón', 'pro-elements' );
			case 'coupon_section_title_text':
				return __( '¿Tienes un cupón?', 'pro-elements' );
			case 'coupon_section_title_link_text':
				return __( 'Haz clic aquí para introducir tu código de cupón', 'pro-elements' );
			case 'coupon_description_text':
				return __( 'Si tienes un código de cupón, aplícalo abajo.', 'pro-elements' );
			case 'coupon_button_text':
				return __( 'Aplicar', 'pro-elements' );
		}
		return '';
	}

	/** ¿Está el sitio (la petición) en inglés? */
	public static function english_site(): bool {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : ( function_exists( 'get_locale' ) ? get_locale() : '' );
		return 0 === strpos( (string) $locale, 'en' );
	}

	/** El texto de un control del cupón listo para pintar (ver la clase). */
	public static function text( string $key, $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( ! isset( self::ENGLISH[ $key ] ) ) {
			return $value;
		}
		if ( self::english_site() ) {
			return '' === $value || self::spanish( $key ) === $value ? self::ENGLISH[ $key ] : $value;
		}
		return '' === $value || self::ENGLISH[ $key ] === $value ? self::spanish( $key ) : $value;
	}
}
