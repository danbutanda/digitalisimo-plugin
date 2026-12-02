<?php
/**
 * Código QR propio de DIGITALÍSIMO Tienda (módulo «Códigos QR por pedido»), escrito según la norma ISO/IEC 18004: modo
 * byte, corrección de errores M (se recupera hasta un 15 % dañado), versiones 1 a 10 (hasta 213 bytes; el código de un
 * pedido usa la versión 1), las ocho máscaras con su penalización y la información de formato y de versión.
 *
 * Puro: no llama a WordPress. Devuelve la matriz (true = módulo oscuro), sin la zona de silencio; Image la dibuja.
 */
namespace Digitalisimo\Store\Codes;

defined( 'ABSPATH' ) || exit;

final class Qr {
	/** Nivel M: código de nivel en la información de formato. */
	const LEVEL_BITS = 0;

	/** Por versión (nivel M): array( códigos de corrección por bloque, array( array( bloques, datos por bloque ), … ) ). */
	const BLOCKS = array(
		1  => array( 10, array( array( 1, 16 ) ) ),
		2  => array( 16, array( array( 1, 28 ) ) ),
		3  => array( 26, array( array( 1, 44 ) ) ),
		4  => array( 18, array( array( 2, 32 ) ) ),
		5  => array( 24, array( array( 2, 43 ) ) ),
		6  => array( 16, array( array( 4, 27 ) ) ),
		7  => array( 18, array( array( 4, 31 ) ) ),
		8  => array( 22, array( array( 2, 38 ), array( 2, 39 ) ) ),
		9  => array( 22, array( array( 3, 36 ), array( 2, 37 ) ) ),
		10 => array( 26, array( array( 4, 43 ), array( 1, 44 ) ) ),
	);

	/** Centros de los patrones de alineación por versión. */
	const ALIGN = array( 1 => array(), 2 => array( 6, 18 ), 3 => array( 6, 22 ), 4 => array( 6, 26 ), 5 => array( 6, 30 ), 6 => array( 6, 34 ), 7 => array( 6, 22, 38 ), 8 => array( 6, 24, 42 ), 9 => array( 6, 26, 46 ), 10 => array( 6, 28, 50 ) );

	/** @var bool[][] */
	private $modules = array();
	/** @var bool[][] */
	private $function = array();
	/** @var int */
	private $size = 0;
	/** @var int */
	private $version = 1;

	/**
	 * Matriz del QR de un texto.
	 *
	 * @param string $text Texto (bytes; UTF-8 tal cual).
	 * @return bool[][] Filas de módulos (true = oscuro).
	 * @throws \InvalidArgumentException Si no cabe en la versión 10.
	 */
	public static function matrix( $text ) {
		$qr = new self();
		return $qr->build( (string) $text );
	}

	/** Versión que usó el último QR (para las pruebas). */
	public static function version_for( $length ) {
		foreach ( self::BLOCKS as $version => $spec ) {
			if ( self::capacity( $version ) >= $length ) {
				return $version;
			}
		}
		return 0;
	}

	/** Bytes que caben en modo byte en una versión. */
	private static function capacity( $version ) {
		$bits = self::data_codewords( $version ) * 8 - 4 - ( $version < 10 ? 8 : 16 );
		return (int) floor( $bits / 8 );
	}

	private static function data_codewords( $version ) {
		$total = 0;
		foreach ( self::BLOCKS[ $version ][1] as $group ) {
			$total += $group[0] * $group[1];
		}
		return $total;
	}

	private function build( $text ) {
		$this->version = self::version_for( strlen( $text ) );
		if ( ! $this->version ) {
			throw new \InvalidArgumentException( 'El texto no cabe en un código QR de versión 10.' );
		}
		$this->size     = 17 + 4 * $this->version;
		$this->modules  = array_fill( 0, $this->size, array_fill( 0, $this->size, false ) );
		$this->function = $this->modules;
		$this->function_patterns();
		$this->place( $this->codewords( $text ) );
		$best    = 0;
		$penalty = PHP_INT_MAX;
		$base    = $this->modules;
		for ( $mask = 0; $mask < 8; $mask++ ) {
			$this->modules = $base;
			$this->apply_mask( $mask );
			$this->format_bits( $mask );
			$score = $this->penalty();
			if ( $score < $penalty ) {
				$penalty = $score;
				$best    = $mask;
			}
		}
		$this->modules = $base;
		$this->apply_mask( $best );
		$this->format_bits( $best );
		return $this->modules;
	}

	/* ---------------------------------------------------------------- Datos y corrección */

	/** Codewords finales (datos y corrección, intercalados). */
	private function codewords( $text ) {
		$bits = array();
		$push = static function ( $value, $length ) use ( &$bits ) {
			for ( $i = $length - 1; $i >= 0; $i-- ) {
				$bits[] = ( $value >> $i ) & 1;
			}
		};
		$push( 4, 4 ); // Modo byte.
		$push( strlen( $text ), $this->version < 10 ? 8 : 16 );
		foreach ( unpack( 'C*', $text ) ?: array() as $byte ) {
			$push( $byte, 8 );
		}
		$capacity = self::data_codewords( $this->version ) * 8;
		$push( 0, min( 4, $capacity - count( $bits ) ) );
		while ( count( $bits ) % 8 ) {
			$bits[] = 0;
		}
		$data = array();
		foreach ( array_chunk( $bits, 8 ) as $byte ) {
			$data[] = (int) bindec( implode( '', $byte ) );
		}
		for ( $pad = 0xEC; count( $data ) < self::data_codewords( $this->version ); $pad ^= 0xEC ^ 0x11 ) {
			$data[] = $pad;
		}
		list( $ecc_length, $groups ) = self::BLOCKS[ $this->version ];
		$divisor = self::rs_divisor( $ecc_length );
		$blocks  = array();
		$offset  = 0;
		foreach ( $groups as $group ) {
			for ( $b = 0; $b < $group[0]; $b++ ) {
				$chunk    = array_slice( $data, $offset, $group[1] );
				$offset  += $group[1];
				$blocks[] = array( $chunk, self::rs_remainder( $chunk, $divisor ) );
			}
		}
		$out = array();
		$max = 0;
		foreach ( $blocks as $block ) {
			$max = max( $max, count( $block[0] ) );
		}
		for ( $i = 0; $i < $max; $i++ ) {
			foreach ( $blocks as $block ) {
				if ( $i < count( $block[0] ) ) {
					$out[] = $block[0][ $i ];
				}
			}
		}
		for ( $i = 0; $i < $ecc_length; $i++ ) {
			foreach ( $blocks as $block ) {
				$out[] = $block[1][ $i ];
			}
		}
		return $out;
	}

	/** Multiplicación en GF(256) con el polinomio 0x11D. */
	private static function gf_multiply( $x, $y ) {
		$z = 0;
		for ( $i = 7; $i >= 0; $i-- ) {
			$z = ( ( $z << 1 ) ^ ( ( $z >> 7 ) * 0x11D ) ) & 0xFF;
			$z ^= ( ( $y >> $i ) & 1 ) * $x;
		}
		return $z;
	}

	/** Divisor de Reed-Solomon de un grado. */
	public static function rs_divisor( $degree ) {
		$result                = array_fill( 0, $degree, 0 );
		$result[ $degree - 1 ] = 1;
		$root                  = 1;
		for ( $i = 0; $i < $degree; $i++ ) {
			for ( $j = 0; $j < $degree; $j++ ) {
				$result[ $j ] = self::gf_multiply( $result[ $j ], $root );
				if ( $j + 1 < $degree ) {
					$result[ $j ] ^= $result[ $j + 1 ];
				}
			}
			$root = self::gf_multiply( $root, 0x02 );
		}
		return $result;
	}

	/** Codewords de corrección de unos datos. */
	public static function rs_remainder( array $data, array $divisor ) {
		$result = array_fill( 0, count( $divisor ), 0 );
		foreach ( $data as $byte ) {
			$factor = $byte ^ array_shift( $result );
			$result[] = 0;
			foreach ( $divisor as $i => $coefficient ) {
				$result[ $i ] ^= self::gf_multiply( $coefficient, $factor );
			}
		}
		return $result;
	}

	/* ---------------------------------------------------------------- Patrones */

	private function set( $x, $y, $dark ) {
		$this->modules[ $y ][ $x ]  = (bool) $dark;
		$this->function[ $y ][ $x ] = true;
	}

	private function function_patterns() {
		for ( $i = 0; $i < $this->size; $i++ ) {
			$this->set( 6, $i, 0 === $i % 2 );
			$this->set( $i, 6, 0 === $i % 2 );
		}
		foreach ( array( array( 3, 3 ), array( $this->size - 4, 3 ), array( 3, $this->size - 4 ) ) as $center ) {
			for ( $dy = -4; $dy <= 4; $dy++ ) {
				for ( $dx = -4; $dx <= 4; $dx++ ) {
					$x = $center[0] + $dx;
					$y = $center[1] + $dy;
					if ( $x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size ) {
						$distance = max( abs( $dx ), abs( $dy ) );
						$this->set( $x, $y, 2 !== $distance && 4 !== $distance );
					}
				}
			}
		}
		$align = self::ALIGN[ $this->version ];
		$count = count( $align );
		for ( $i = 0; $i < $count; $i++ ) {
			for ( $j = 0; $j < $count; $j++ ) {
				if ( ( 0 === $i && 0 === $j ) || ( 0 === $i && $count - 1 === $j ) || ( $count - 1 === $i && 0 === $j ) ) {
					continue;
				}
				for ( $dy = -2; $dy <= 2; $dy++ ) {
					for ( $dx = -2; $dx <= 2; $dx++ ) {
						$this->set( $align[ $i ] + $dx, $align[ $j ] + $dy, 1 !== max( abs( $dx ), abs( $dy ) ) );
					}
				}
			}
		}
		$this->format_bits( 0 ); // Reserva las zonas del formato.
		if ( $this->version >= 7 ) {
			$rem = $this->version;
			for ( $i = 0; $i < 12; $i++ ) {
				$rem = ( $rem << 1 ) ^ ( ( $rem >> 11 ) * 0x1F25 );
			}
			$bits = ( $this->version << 12 ) | $rem;
			for ( $i = 0; $i < 18; $i++ ) {
				$bit = ( $bits >> $i ) & 1;
				$a   = $this->size - 11 + $i % 3;
				$b   = intdiv( $i, 3 );
				$this->set( $a, $b, $bit );
				$this->set( $b, $a, $bit );
			}
		}
	}

	/** Información de formato (nivel y máscara), en sus dos copias, y el módulo oscuro fijo. */
	private function format_bits( $mask ) {
		$data = ( self::LEVEL_BITS << 3 ) | $mask;
		$rem  = $data;
		for ( $i = 0; $i < 10; $i++ ) {
			$rem = ( $rem << 1 ) ^ ( ( $rem >> 9 ) * 0x537 );
		}
		$bits = ( ( $data << 10 ) | $rem ) ^ 0x5412;
		$bit  = static function ( $i ) use ( $bits ) {
			return 1 === ( ( $bits >> $i ) & 1 );
		};
		for ( $i = 0; $i <= 5; $i++ ) {
			$this->set( 8, $i, $bit( $i ) );
		}
		$this->set( 8, 7, $bit( 6 ) );
		$this->set( 8, 8, $bit( 7 ) );
		$this->set( 7, 8, $bit( 8 ) );
		for ( $i = 9; $i < 15; $i++ ) {
			$this->set( 14 - $i, 8, $bit( $i ) );
		}
		for ( $i = 0; $i < 8; $i++ ) {
			$this->set( $this->size - 1 - $i, 8, $bit( $i ) );
		}
		for ( $i = 8; $i < 15; $i++ ) {
			$this->set( 8, $this->size - 15 + $i, $bit( $i ) );
		}
		$this->set( 8, $this->size - 8, true );
	}

	/** Coloca los codewords en zigzag desde la esquina inferior derecha. */
	private function place( array $codewords ) {
		$total = count( $codewords ) * 8;
		$i     = 0;
		for ( $right = $this->size - 1; $right >= 1; $right -= 2 ) {
			if ( 6 === $right ) {
				$right = 5;
			}
			for ( $vert = 0; $vert < $this->size; $vert++ ) {
				for ( $j = 0; $j < 2; $j++ ) {
					$x      = $right - $j;
					$upward = 0 === ( ( $right + 1 ) & 2 );
					$y      = $upward ? $this->size - 1 - $vert : $vert;
					if ( ! $this->function[ $y ][ $x ] && $i < $total ) {
						$this->modules[ $y ][ $x ] = 1 === ( ( $codewords[ $i >> 3 ] >> ( 7 - ( $i & 7 ) ) ) & 1 );
						$i++;
					}
				}
			}
		}
	}

	private function apply_mask( $mask ) {
		for ( $y = 0; $y < $this->size; $y++ ) {
			for ( $x = 0; $x < $this->size; $x++ ) {
				if ( $this->function[ $y ][ $x ] ) {
					continue;
				}
				switch ( $mask ) {
					case 0:
						$invert = 0 === ( $x + $y ) % 2;
						break;
					case 1:
						$invert = 0 === $y % 2;
						break;
					case 2:
						$invert = 0 === $x % 3;
						break;
					case 3:
						$invert = 0 === ( $x + $y ) % 3;
						break;
					case 4:
						$invert = 0 === ( intdiv( $x, 3 ) + intdiv( $y, 2 ) ) % 2;
						break;
					case 5:
						$invert = 0 === ( $x * $y % 2 + $x * $y % 3 );
						break;
					case 6:
						$invert = 0 === ( $x * $y % 2 + $x * $y % 3 ) % 2;
						break;
					default:
						$invert = 0 === ( ( $x + $y ) % 2 + $x * $y % 3 ) % 2;
				}
				if ( $invert ) {
					$this->modules[ $y ][ $x ] = ! $this->modules[ $y ][ $x ];
				}
			}
		}
	}

	/** Penalización de la norma (rachas, bloques 2×2, patrones parecidos a los de esquina y balance). */
	private function penalty() {
		$score = 0;
		$size  = $this->size;
		$lines = array();
		for ( $y = 0; $y < $size; $y++ ) {
			$lines[] = $this->modules[ $y ];
		}
		for ( $x = 0; $x < $size; $x++ ) {
			$lines[] = array_column( $this->modules, $x );
		}
		foreach ( $lines as $line ) {
			$run = 1;
			for ( $i = 1; $i <= $size; $i++ ) {
				if ( $i < $size && $line[ $i ] === $line[ $i - 1 ] ) {
					$run++;
					continue;
				}
				if ( $run >= 5 ) {
					$score += 3 + ( $run - 5 );
				}
				$run = 1;
			}
			$text = '';
			foreach ( $line as $dark ) {
				$text .= $dark ? '1' : '0';
			}
			$score += 40 * ( substr_count( $text, '10111010000' ) + substr_count( $text, '00001011101' ) );
		}
		$dark = 0;
		for ( $y = 0; $y < $size; $y++ ) {
			for ( $x = 0; $x < $size; $x++ ) {
				if ( $this->modules[ $y ][ $x ] ) {
					$dark++;
				}
				if ( $x < $size - 1 && $y < $size - 1 ) {
					$c = $this->modules[ $y ][ $x ];
					if ( $c === $this->modules[ $y ][ $x + 1 ] && $c === $this->modules[ $y + 1 ][ $x ] && $c === $this->modules[ $y + 1 ][ $x + 1 ] ) {
						$score += 3;
					}
				}
			}
		}
		$total  = $size * $size;
		$score += 10 * (int) floor( abs( $dark * 20 - $total * 10 ) / $total );
		return $score;
	}
}
