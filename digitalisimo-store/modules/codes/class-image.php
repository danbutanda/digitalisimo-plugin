<?php
/**
 * Dibuja los códigos (QR o Code 128) en SVG, para la página, Mi cuenta y el escritorio, y en PNG, para los correos (los
 * clientes de correo no muestran SVG). El PNG se escribe a mano con zlib: no necesita GD ni Imagick. Puro.
 */
namespace Digitalisimo\Store\Codes;

defined( 'ABSPATH' ) || exit;

final class Image {
	/** Módulos de zona de silencio alrededor del QR y a los lados del código de barras. */
	const QUIET_QR  = 4;
	const QUIET_BAR = 10;

	/**
	 * Rejilla de módulos (true = oscuro) con su zona de silencio.
	 *
	 * @param string $text Texto.
	 * @param string $type qr o code128.
	 * @return bool[][]
	 */
	public static function grid( $text, $type ) {
		if ( 'code128' === $type ) {
			$row  = array_fill( 0, self::QUIET_BAR, false );
			$dark = true;
			foreach ( Code128::widths( $text ) as $width ) {
				for ( $i = 0; $i < $width; $i++ ) {
					$row[] = $dark;
				}
				$dark = ! $dark;
			}
			$row = array_merge( $row, array_fill( 0, self::QUIET_BAR, false ) );
			return array_fill( 0, 40, $row ); // 40 filas: un código de barras de altura cómoda.
		}
		$matrix = Qr::matrix( $text );
		$size   = count( $matrix ) + 2 * self::QUIET_QR;
		$grid   = array();
		for ( $y = 0; $y < $size; $y++ ) {
			$row = array();
			for ( $x = 0; $x < $size; $x++ ) {
				$my    = $y - self::QUIET_QR;
				$mx    = $x - self::QUIET_QR;
				$row[] = isset( $matrix[ $my ][ $mx ] ) && $matrix[ $my ][ $mx ];
			}
			$grid[] = $row;
		}
		return $grid;
	}

	/**
	 * SVG del código, escalable.
	 *
	 * @param string $text  Texto.
	 * @param string $type  qr o code128.
	 * @param string $fg    Color oscuro (#rrggbb).
	 * @param string $bg    Color claro (#rrggbb).
	 * @param string $label Texto alternativo.
	 * @return string
	 */
	public static function svg( $text, $type, $fg = '#000000', $bg = '#ffffff', $label = '' ) {
		$grid   = self::grid( $text, $type );
		$height = count( $grid );
		$width  = count( $grid[0] );
		$scale  = 'code128' === $type ? 2 : 1;
		$path   = '';
		foreach ( $grid as $y => $row ) {
			if ( 'code128' === $type && $y > 0 ) {
				break; // Todas las filas son iguales: una sola fila de barras, alargada.
			}
			$x = 0;
			while ( $x < $width ) {
				if ( ! $row[ $x ] ) {
					$x++;
					continue;
				}
				$start = $x;
				while ( $x < $width && $row[ $x ] ) {
					$x++;
				}
				$path .= 'M' . ( $start * $scale ) . ' ' . $y . 'h' . ( ( $x - $start ) * $scale ) . 'v' . ( 'code128' === $type ? $height : 1 ) . 'h-' . ( ( $x - $start ) * $scale ) . 'z';
			}
		}
		$w = $width * $scale;
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . $height . '" width="' . ( 'code128' === $type ? $w * 2 : $w * 6 ) . '" height="' . ( 'code128' === $type ? $height * 2 : $height * 6 ) . '" role="img" aria-label="' . htmlspecialchars( $label, ENT_QUOTES ) . '" shape-rendering="crispEdges" style="max-width:100%;height:auto">'
			. '<rect width="100%" height="100%" fill="' . self::color( $bg, '#ffffff' ) . '"/><path fill="' . self::color( $fg, '#000000' ) . '" d="' . $path . '"/></svg>';
	}

	/**
	 * PNG del código (RGB de 8 bits).
	 *
	 * @param string $text  Texto.
	 * @param string $type  qr o code128.
	 * @param string $fg    Color oscuro.
	 * @param string $bg    Color claro.
	 * @param int    $scale Píxeles por módulo.
	 * @return string Bytes del PNG.
	 */
	public static function png( $text, $type, $fg = '#000000', $bg = '#ffffff', $scale = 6 ) {
		$grid   = self::grid( $text, $type );
		$scale  = max( 1, min( 12, (int) $scale ) );
		$sx     = 'code128' === $type ? max( 1, (int) round( $scale / 3 ) ) : $scale;
		$sy     = 'code128' === $type ? max( 1, (int) round( $scale / 2 ) ) : $scale;
		$dark   = self::rgb( self::color( $fg, '#000000' ) );
		$light  = self::rgb( self::color( $bg, '#ffffff' ) );
		$width  = count( $grid[0] ) * $sx;
		$height = count( $grid ) * $sy;
		$raw    = '';
		foreach ( $grid as $row ) {
			$line = "\0";
			foreach ( $row as $cell ) {
				$line .= str_repeat( $cell ? $dark : $light, $sx );
			}
			$raw .= str_repeat( $line, $sy );
		}
		return "\x89PNG\r\n\x1a\n"
			. self::chunk( 'IHDR', pack( 'NNCCCCC', $width, $height, 8, 2, 0, 0, 0 ) )
			. self::chunk( 'IDAT', (string) gzcompress( $raw, 9 ) )
			. self::chunk( 'IEND', '' );
	}

	private static function chunk( $type, $data ) {
		return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', crc32( $type . $data ) );
	}

	/** Un color #rrggbb válido o el de respaldo. */
	public static function color( $color, $fallback ) {
		$color = strtolower( trim( (string) $color ) );
		if ( preg_match( '/^#[0-9a-f]{3}$/', $color ) ) {
			$color = '#' . $color[1] . $color[1] . $color[2] . $color[2] . $color[3] . $color[3];
		}
		return preg_match( '/^#[0-9a-f]{6}$/', $color ) ? $color : $fallback;
	}

	private static function rgb( $hex ) {
		return chr( hexdec( substr( $hex, 1, 2 ) ) ) . chr( hexdec( substr( $hex, 3, 2 ) ) ) . chr( hexdec( substr( $hex, 5, 2 ) ) );
	}
}
