<?php
/**
 * Código de barras Code 128 (juego B: letras, números y signos ASCII imprimibles), propio de DIGITALÍSIMO Tienda, para
 * lectores de una sola línea. Puro: no llama a WordPress. Devuelve los anchos de barras y espacios (empieza con barra),
 * sin la zona de silencio; Image lo dibuja.
 */
namespace Digitalisimo\Store\Codes;

defined( 'ABSPATH' ) || exit;

final class Code128 {
	/** Anchos de cada símbolo (0 a 106): barra, espacio, barra, espacio, barra, espacio (y barra en el de cierre). */
	const PATTERNS = array(
		'212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
		'221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
		'221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
		'212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
		'231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
		'231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
		'314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
		'112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
		'111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
		'214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
		'114131', '311141', '411131', '211412', '211214', '211232', '2331112',
	);
	const START_B = 104;
	const STOP    = 106;

	/**
	 * Anchos (en módulos) de barras y espacios alternados, empezando por barra.
	 *
	 * @param string $text Texto ASCII imprimible (32 a 126).
	 * @return int[]
	 * @throws \InvalidArgumentException Con un carácter fuera del juego B.
	 */
	public static function widths( $text ) {
		$text = (string) $text;
		if ( '' === $text || strlen( $text ) > 80 || ! preg_match( '/^[\x20-\x7E]+$/', $text ) ) {
			throw new \InvalidArgumentException( 'Code 128 sólo admite de 1 a 80 caracteres ASCII imprimibles.' );
		}
		$values   = array( self::START_B );
		$checksum = self::START_B;
		$length   = strlen( $text );
		for ( $i = 0; $i < $length; $i++ ) {
			$value     = ord( $text[ $i ] ) - 32;
			$values[]  = $value;
			$checksum += $value * ( $i + 1 );
		}
		$values[] = $checksum % 103;
		$values[] = self::STOP;
		$widths   = array();
		foreach ( $values as $value ) {
			foreach ( str_split( self::PATTERNS[ $value ] ) as $width ) {
				$widths[] = (int) $width;
			}
		}
		return $widths;
	}
}
