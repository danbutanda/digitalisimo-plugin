<?php
defined( 'ABSPATH' ) || exit;

/**
 * Las direcciones secretas de webhooks escritas dentro de un texto: un JSON (aunque esté roto o repita una clave), un
 * atributo, un código corto o un programa. Se cambia sólo cada dirección; lo demás del texto queda byte por byte.
 *
 * Cuenta como secreta la que es el VALOR de un webhook: `webhook: "…"`, `data-webhook="…"`, `{"key":"webhooks","value":"…"}`,
 * `<input name="webhook" value="…">`. Un enlace cualquiera en un texto que habla de webhooks, no. Límites conocidos: una
 * dirección suelta en un párrafo, guardada con otro nombre, armada por partes o codificada como parte de otra dirección.
 */
final class Digitalisimo_AI_Webhook_Text {
	/** Lo que esconde una letra en un JSON, en un atributo o en un programa: `\u0068`, `\x68`, `\/`, `\"`, `&quot;`, `&amp;`. */
	const TOKENS = '/\\\\+u(d[89ab][0-9a-f]{2})\\\\+u(d[c-f][0-9a-f]{2})|\\\\+u([0-9a-f]{4})|\\\\+u\{([0-9a-f]{1,6})\}|\\\\+x([0-9a-f]{2})|\\\\+(["\'\/`])|&(?:amp;)*(?:(quot|apos|amp|sol|colon)|#0*([0-9]{1,7})|#x0*([0-9a-f]{1,6}));/i';
	const NAMED  = array( 'quot' => '"', 'apos' => "'", 'amp' => '&', 'sol' => '/', 'colon' => ':' );
	/** Una dirección completa: con «https://» (o «//»), o con su servidor y su ruta. */
	const FULL   = '(?:https?:[\/\\\\]*|[a-z][a-z0-9+.-]*:[\/\\\\]{2}|[\/\\\\]{2})[^\s\/\\\\]|[a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,}(?::\d+)?[\/?#][^\s]';
	/** Hasta dónde se busca la otra mitad de una pareja, o el final de una lista. */
	const REACH  = 20000;
	/** Cuántas letras se recorren en total buscando grupos: más, sólo un texto hecho de miles sin cerrar, y ése se tapa entero. */
	const MOST   = 3000000;

	/** @var int Las que quedan en este texto. */
	private static $left = 0;

	/** ¿Puede decir «webhook» en alguna parte? */
	public static function mentions( $text ) {
		if ( false !== stripos( $text, 'webhook' ) ) {
			return true;
		}
		return preg_match( '/\\\\+[ux]|&/i', $text ) && false !== stripos( self::read( $text )[0], 'webhook' );
	}

	/** ¿Ese texto entero es la dirección de algo? `$exact`: su nombre es justo el de un webhook, y vale sin servidor completo. */
	public static function is_address( $value, $exact = false ) {
		$value = trim( (string) $value );
		if ( '' === $value || '' === Digitalisimo_AI_Widget_Schema::webhook_host( 'webhook', $value ) ) {
			return false;
		}
		return preg_match( '/^(?:' . self::FULL . ')/i', $value ) && ( ! preg_match( '/\s/', $value ) || preg_match( '#^(?:[a-z][a-z0-9+.-]*:|[/\\\\]{2})#i', $value ) )
			|| ( $exact && preg_match( '#^[\w.-]*(?::\d+)?/[^\s/]\S*$#', $value ) );
	}

	/**
	 * El texto con cada dirección de un webhook cambiada por `$with( dirección, servidor, true, como está escrita )`.
	 *
	 * @param string   $key   Cómo se llama el ajuste: si dice «webhook» y el texto son datos, cuentan todas sus direcciones.
	 * @param string[] $known Otras que se sabe que lleva (las que salieron al leerlo como JSON).
	 * @return string|null null si no se pudo asegurar que no quede ninguna.
	 */
	public static function swap( $text, callable $with, $key = '', array $known = array() ) {
		list( $plain, $maps ) = self::read( $text );
		self::$left = self::MOST;
		$spans = self::spans( $plain, false !== stripos( (string) $key, 'webhook' ) && self::is_data( $plain ) );
		if ( null === $spans || ! self::known( $plain, $known, $spans ) ) {
			return null;
		}
		$spans = self::joined( self::repeated( $plain, $spans ) );
		$out   = '';
		$at    = 0;
		foreach ( $spans as list( $from, $to ) ) {
			$url  = substr( $plain, $from, $to - $from );
			$a    = self::back( $maps, $from, false );
			$b    = self::back( $maps, $to, true );
			$raw  = substr( $text, $a, $b - $a );
			$out .= substr( $text, $at, $a - $at ) . call_user_func( $with, $url, Digitalisimo_AI_Widget_Schema::webhook_host( 'webhook', $url ), true, $raw );
			$at   = $b;
		}
		return $out . substr( $text, $at );
	}

	/** ¿Empieza como unos datos? Un «[» solo también abre un código corto o un «[Nuevo]». */
	public static function is_data( $text ) {
		return 1 === preg_match( '/^\s*(?:\{|\[\s*["\'`{\[])/', (string) $text );
	}

	/** El texto sin sus escapes, y con qué volver de cada lugar suyo al del original. */
	private static function read( $text ) {
		$maps = array();
		for ( $i = 0; $i < 3; $i++ ) {
			if ( ! preg_match_all( self::TOKENS, $text, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
				break;
			}
			$out = '';
			$at  = 0;
			$map = array();
			foreach ( $m as $one ) {
				list( $raw, $from ) = $one[0];
				$char = self::letter( array_map( function ( $part ) { return (string) $part[0]; }, $one ) );
				if ( null === $char ) {
					continue;
				}
				$out  .= substr( $text, $at, $from - $at );
				$map[] = array( strlen( $out ), strlen( $char ), $from, strlen( $raw ) );
				$out  .= $char;
				$at    = $from + strlen( $raw );
			}
			if ( ! $map ) {
				break;
			}
			$text   = $out . substr( $text, $at );
			$maps[] = $map;
		}
		return array( $text, $maps );
	}

	private static function letter( array $m ) {
		if ( '' !== ( $m[1] ?? '' ) ) { // Un emoji: dos partes.
			return html_entity_decode( '&#' . ( 0x10000 + ( ( hexdec( $m[1] ) - 0xD800 ) << 10 ) + hexdec( $m[2] ) - 0xDC00 ) . ';', ENT_QUOTES, 'UTF-8' );
		}
		if ( '' !== ( $m[6] ?? '' ) ) {
			return $m[6];
		}
		if ( '' !== ( $m[7] ?? '' ) ) {
			return self::NAMED[ strtolower( $m[7] ) ];
		}
		$code = '' !== ( $m[8] ?? '' ) ? (int) $m[8] : hexdec( implode( '', array( $m[3] ?? '', $m[4] ?? '', $m[5] ?? '', $m[9] ?? '' ) ) );
		// Una letra de control, o la mitad de un emoji, se queda como está.
		if ( $code < 32 || $code > 0x10FFFF || ( $code >= 0xD800 && $code <= 0xDFFF ) ) {
			return null;
		}
		return $code < 128 ? chr( $code ) : html_entity_decode( '&#' . $code . ';', ENT_QUOTES, 'UTF-8' );
	}

	/** El lugar del original que corresponde a uno del texto leído; `$end`, si es donde termina algo. */
	private static function back( array $maps, $at, $end ) {
		foreach ( array_reverse( $maps ) as $map ) {
			$low  = 0;
			$high = count( $map ) - 1;
			$hit  = -1;
			while ( $low <= $high ) {
				$mid = ( $low + $high ) >> 1;
				if ( $map[ $mid ][0] < $at || ( ! $end && $map[ $mid ][0] === $at ) ) {
					$hit = $mid;
					$low = $mid + 1;
				} else {
					$high = $mid - 1;
				}
			}
			if ( $hit >= 0 ) {
				list( $from, $size, $raw, $long ) = $map[ $hit ];
				if ( $at < $from + $size ) {
					$at = $end ? $raw + $long : $raw;
				} else {
					$at += $raw + $long - $from - $size;
				}
			}
		}
		return $at;
	}

	/** Dónde están las direcciones que son el valor de un webhook: pares [ desde, hasta ]. null si no se pudo leer. */
	private static function spans( $text, $all ) {
		$spans = array();
		if ( $all ) {
			$spans = self::quoted( $text, 0, strlen( $text ) );
		}
		$at = 0;
		while ( null !== $spans && false !== ( $hit = stripos( $text, 'webhook', $at ) ) ) {
			$from = max( 0, $hit - 64 );
			preg_match( '/[\w$-]*$/', substr( $text, $from, $hit - $from ), $head );
			$from = $hit - strlen( (string) ( $head[0] ?? '' ) );
			$to   = $hit + strspn( $text, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_$-', $hit, 128 );
			$at   = $to;
			$more = self::value_of( $text, substr( $text, $from, $to - $from ), $from, $to );
			$pair = null === $more ? null : self::pair_of( $text, $from, $to );
			$spans = null === $pair ? null : array_merge( $spans, $more, $pair );
		}
		return $spans;
	}

	/** El valor que se le da a ese nombre: `webhook: "…"`, `webhook = {…}`, `"webhook", "…"`, `webhook( "…" )`. */
	private static function value_of( $text, $name, $from, $to ) {
		$before = $from > 0 ? $text[ $from - 1 ] : '';
		$quote  = false !== strpos( '"\'`', '' !== $before ? $before : ' ' ) && ( $text[ $to ] ?? '' ) === $before ? '["\'`]' : '';
		// Entre el nombre y su valor: el signo, y a lo más una función, un paréntesis o un «si no hay».
		$way = '/\G["\'`]?\s*\]?\s*(?:(?<eq>=>|={1,3}|:\s*[a-z]{1,20}\s*=(?![=>]))|:)\s*(?:[\w$. ]{0,40}\(\s*|[\w$.]{1,60}\s*(?:\|\||\?\?)\s*)?/i';
		if ( ! preg_match( $way, $text, $m, 0, $to ) && ! preg_match( '/\G\s*\(\s*(?=["\'`{\[])/', $text, $m, 0, $to ) && ( ! $quote || ! preg_match( '/\G' . $quote . '\s*,\s*(?=["\'`{\[])/', $text, $m, 0, $to ) ) ) {
			return false === preg_last_error() || PREG_NO_ERROR === preg_last_error() ? array() : null;
		}
		$at    = $to + strlen( $m[0] );
		$sign  = $text[ $at ] ?? '';
		$exact = 1 === preg_match( '/(^|[_-])webhooks?([_-]?(url|uri|endpoint))?([_-]?\d+)?$/i', $name );
		if ( '' !== $sign && false !== strpos( '"\'`', $sign ) ) {
			if ( preg_match( '/\G.\s*[{\[]/s', $text, $open, 0, $at ) ) {
				return self::inside( $text, $at + strlen( $open[0] ) - 1 );
			}
			$end   = strpos( $text, $sign, $at + 1 );
			$value = false === $end ? (string) strtok( substr( $text, $at + 1, 2000 ), " \t\r\n<>" ) : substr( $text, $at + 1, $end - $at - 1 );
			return self::is_address( $value, $exact ) ? array( self::trimmed( $value, $at + 1 ) ) : array();
		}
		if ( '{' === $sign || '[' === $sign ) {
			return self::inside( $text, $at );
		}
		if ( ( '' !== ( $m['eq'] ?? '' ) || '' !== $quote ) && preg_match( '/\G(?:[a-z][a-z0-9+.-]*:)?[\/\\\\]{2}[^\s"\'`<>]+/i', $text, $bare, 0, $at ) && self::is_address( $bare[0] ) ) {
			return array( array( $at, $at + strlen( $bare[0] ) ) );
		}
		return array();
	}

	/** Cuando el nombre es a su vez un valor: `{"key":"webhooks","value":"…"}`, `<input name="webhook" value="…">`. */
	private static function pair_of( $text, $from, $to ) {
		$sign = $from > 0 ? $text[ $from - 1 ] : '';
		if ( '' === $sign || false === strpos( '"\'`', $sign ) || ( $text[ $to ] ?? '' ) !== $sign || ! preg_match( '/(?<![\w$-])(key|control|name|setting|field|option|type|id)["\'`]?\s*(=>|[:=])\s*$/i', substr( $text, max( 0, $from - 41 ), min( $from, 41 ) - 1 ), $m ) ) {
			return array();
		}
		$head = substr( $text, max( 0, $from - self::REACH ), $from - max( 0, $from - self::REACH ) );
		if ( '=' === $m[2] && false !== ( $open = strrpos( $head, '<' ) ) && preg_match( '/^<[a-z]/i', substr( $head, $open, 2 ) ) && false === strpos( substr( $head, $open ), '>' ) ) {
			$open += $from - strlen( $head );
			$close = strpos( $text, '>', $to );
			$close = false === $close ? strlen( $text ) : $close;
			if ( ! self::spend( $close - $open ) ) {
				return null;
			}
			$out   = array();
			if ( false === preg_match_all( '/(?<=\s)(?:value|content|action|data-[\w-]+)\s*=\s*(?:(["\'])(.*?)\1|([^\s"\'>]+))/is', substr( $text, $open, $close - $open ), $all, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
				return null;
			}
			foreach ( $all as $one ) {
				$value = $one[3] ?? $one[2];
				if ( self::is_address( $value[0] ) ) {
					$out[] = self::trimmed( $value[0], $open + $value[1] );
				}
			}
			return $out;
		}
		if ( 'id' === strtolower( $m[1] ) ) {
			return array();
		}
		// El principio de ese mismo grupo de datos.
		for ( $i = strlen( $head ) - 1, $deep = 0; $i >= 0; $i-- ) {
			$deep += '}' === $head[ $i ] || ']' === $head[ $i ] ? 1 : ( '{' === $head[ $i ] || '[' === $head[ $i ] ? -1 : 0 );
			if ( $deep < 0 ) {
				break;
			}
		}
		if ( ! self::spend( strlen( $head ) - $i ) ) {
			return null;
		}
		return $i >= 0 ? self::inside( $text, $from - strlen( $head ) + $i ) : array();
	}

	/** Las direcciones entre comillas de un grupo de datos, desde donde abre hasta donde cierra. */
	private static function inside( $text, $open ) {
		$end  = min( strlen( $text ), $open + self::REACH );
		$stop = stripos( substr( $text, $open, $end - $open ), '</script' );
		$end  = false === $stop ? $end : $open + $stop;
		for ( $i = $open, $deep = 0; $i < $end; $i++ ) {
			$deep += '{' === $text[ $i ] || '[' === $text[ $i ] ? 1 : ( '}' === $text[ $i ] || ']' === $text[ $i ] ? -1 : 0 );
			if ( 0 === $deep ) {
				$end = $i;
			}
		}
		if ( ! self::spend( $end - $open ) ) {
			return null;
		}
		return self::quoted( $text, $open, $end );
	}

	/** ¿Alcanza para recorrer otras tantas? Si no, no se sabe si quedó alguna: null hasta arriba, y el texto se tapa entero. */
	private static function spend( $size ) {
		self::$left -= $size;
		return self::$left >= 0;
	}

	private static function quoted( $text, $from, $end ) {
		if ( false === preg_match_all( '/(["\'`])(\s*(?:' . self::FULL . ')(?:(?!\1)[^\r\n])*+)/i', substr( $text, $from, $end - $from ), $m, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		$out = array();
		foreach ( $m[2] as list( $value, $at ) ) {
			if ( self::is_address( $value ) ) {
				$out[] = self::trimmed( $value, $from + $at );
			}
		}
		return $out;
	}

	private static function trimmed( $value, $at ) {
		$from = $at + strlen( $value ) - strlen( ltrim( $value ) );
		return array( $from, $from + strlen( trim( $value ) ) );
	}

	/** Agrega las que se sabe que lleva. false si alguna no se encuentra. */
	private static function known( $text, array $known, array &$spans ) {
		foreach ( $known as $url ) {
			$found = false;
			foreach ( array_unique( array( trim( $url ), substr( (string) wp_json_encode( trim( $url ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), 1, -1 ) ) ) as $one ) {
				// Una corta, sólo como dato suelto: sale en cualquier parte.
				$way = strlen( $one ) > 8 ? '/' . preg_quote( $one, '/' ) . '/' : '/(?<=["\'`])\s*\K' . preg_quote( $one, '/' ) . '(?=\s*["\'`])/';
				if ( '' !== $one && preg_match_all( $way, $text, $m, PREG_OFFSET_CAPTURE ) ) {
					$found = true;
					foreach ( $m[0] as $hit ) {
						$spans[] = array( $hit[1], $hit[1] + strlen( $hit[0] ) );
					}
				}
			}
			if ( ! $found ) {
				return false;
			}
		}
		return true;
	}

	/** Las mismas direcciones donde se repitan («va a https://…»), enteras si ahí siguen. */
	private static function repeated( $text, array $spans ) {
		$seen = array();
		foreach ( $spans as list( $from, $to ) ) {
			$seen[ substr( $text, $from, $to - $from ) ] = true;
		}
		foreach ( array_keys( $seen ) as $url ) {
			$url = (string) $url;
			for ( $at = 0; strlen( $url ) > 8 && false !== ( $hit = strpos( $text, $url, $at ) ); $at = $end ) {
				$end = $hit + strlen( $url );
				if ( preg_match( '/\G[\w\/?=&%~+#-]++(?:[.:@,;!][\w\/?=&%~+#-]++)*+/', $text, $m, 0, $end ) ) {
					$end += strlen( $m[0] );
				}
				$spans[] = array( $hit, $end );
			}
		}
		return $spans;
	}

	private static function joined( array $spans ) {
		sort( $spans );
		$out = array();
		foreach ( $spans as $one ) {
			$last = count( $out ) - 1;
			if ( $last >= 0 && $one[0] < $out[ $last ][1] ) {
				$out[ $last ][1] = max( $out[ $last ][1], $one[1] );
			} else {
				$out[] = $one;
			}
		}
		return $out;
	}
}
