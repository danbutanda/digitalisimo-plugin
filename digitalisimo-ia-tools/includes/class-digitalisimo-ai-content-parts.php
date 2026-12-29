<?php
defined( 'ABSPATH' ) || exit;

/**
 * Lo que un contenido lleva y su texto no deja ver: imágenes, videos y audios, enlaces, recuadros de otros sitios
 * (mapas, videos), formularios, código, estilos, códigos cortos y bloques de otros complementos. La tarjeta compara el
 * antes y el después de cada clase por separado y nombra lo que se quita y lo que se agrega, también dentro de grupos:
 * sin esto, cambiar una palabra podía llevarse el mapa y el formulario sin decirlo.
 *
 * code(): lo que se ejecutaría en el navegador de quien visita (scripts, `on…=`, `javascript:`). Agregarlo pide casilla
 * en el chat y, por el MCP, el segundo paso.
 */
final class Digitalisimo_AI_Content_Parts {
	const SHOWN = 6;
	/** Clase => [uno, varios, artículo de uno]. En el orden en que se dicen. */
	const KINDS = array(
		'image'     => array( 'la imagen', 'imágenes' ),
		'media'     => array( 'el video o audio', 'videos o audios' ),
		'frame'     => array( 'el recuadro de', 'recuadros de otros sitios' ),
		'form'      => array( 'el formulario', 'formularios' ),
		'link'      => array( 'el enlace', 'enlaces' ),
		'shortcode' => array( 'el código corto', 'códigos cortos' ),
		'block'     => array( 'el bloque', 'bloques' ),
		'script'    => array( 'el código', 'códigos' ),
		'style'     => array( 'los estilos', 'hojas de estilo' ),
	);

	/**
	 * Clase => huella => [nombre, cuántas veces].
	 *
	 * @return array<string,array<string,array{0:string,1:int}>>
	 */
	public static function of( $html ) {
		$html = (string) $html;
		$deep = '';
		$out  = array_fill_keys( array_keys( self::KINDS ), array() );
		$add  = function ( $kind, $key, $name ) use ( &$out ) {
			$key                  = md5( (string) $key );
			$out[ $kind ][ $key ] = array( (string) $name, ( $out[ $kind ][ $key ][1] ?? 0 ) + 1 );
		};
		// Los datos de cada bloque van aparte: una dirección ahí no es un enlace, y un bloque sin HTML no se ve en el texto.
		if ( preg_match_all( '/<!--\s+wp:([a-z][a-z0-9_-]*(?:\/[a-z][a-z0-9_-]*)?)\s+(\{.*?\}\s+)?(\/)?-->/s', $html, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $one ) {
				// Algunos bloques guardan su HTML en sus datos: el código que lleve ahí también corre.
				$data = json_decode( trim( $one[2] ?? '' ), true );
				if ( is_array( $data ) ) {
					array_walk_recursive( $data, function ( $v ) use ( &$deep ) { $deep .= is_string( $v ) && false !== strpos( $v, '<' ) ? ' ' . $v : ''; } );
				}
				$name  = 0 === strpos( $one[1], 'core/' ) ? substr( $one[1], 5 ) : $one[1];
				$attrs = trim( $one[2] ?? '' );
				if ( false !== strpos( $name, '/' ) || ( ! empty( $one[3] ) && ! in_array( $name, array( 'block', 'separator', 'spacer' ), true ) ) ) {
					$add( 'block', $name . '|' . $attrs, '«' . self::clip( $name, 40 ) . '»' );
				} elseif ( 'block' === $name ) {
					$post = preg_match( '/"ref":(\d+)/', $attrs, $r ) && function_exists( 'get_post' ) ? get_post( (int) $r[1] ) : null;
					$add( 'block', 'block|' . $attrs, 'del patrón' . ( $post ? ' «' . self::clip( $post->post_title ) . '»' : '' ) );
				}
			}
		}
		$html = (string) preg_replace( '/<!--.*?-->/s', '', $html );
		$code = $html . $deep;
		foreach ( self::tags( $code, 'script' ) as $tag ) {
			$src = self::attr( $tag[0], 'src' );
			$add( 'script', $tag[0] . $tag[1], '' !== $src ? 'que trae de ' . self::host( $src ) : 'escrito ahí («' . self::clip( trim( $tag[1] ), 60 ) . '»)' );
		}
		foreach ( self::tags( $html, 'style' ) as $tag ) {
			$add( 'style', $tag[1], 'escritos ahí' );
		}
		$html = (string) preg_replace( '#<(script|style)\b.*?</\1\s*>#is', '', $html );
		$code = (string) preg_replace( '#<(script|style)\b.*?</\1\s*>#is', '', $code );
		if ( preg_match_all( '#<[a-z][^>]*?[\s/"\'](on[a-z]{3,})\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', $code, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $one ) {
				$add( 'script', strtolower( $one[1] ) . $one[2], 'que corre solo al ver o tocar algo' );
			}
		}
		if ( preg_match_all( '#\s(?:href|src|action|formaction|data|xlink:href)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', $code, $m ) ) {
			foreach ( $m[1] as $url ) {
				$url = (string) preg_replace( '/[\x00-\x20]+/', '', html_entity_decode( trim( $url, '"\'' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				if ( preg_match( '#^(javascript|vbscript|data:text/html)#i', $url ) ) {
					$add( 'script', $url, 'dentro de un enlace' );
				}
			}
		}
		foreach ( self::tags( $html, 'img', false ) as $tag ) {
			$src = self::attr( $tag[0], 'src' );
			$alt = trim( self::attr( $tag[0], 'alt' ) );
			$add( 'image', $src, '«' . self::clip( '' !== $src ? self::file( $src ) : ( '' !== $alt ? $alt : 'sin archivo' ) ) . '»' );
		}
		foreach ( array( 'video', 'audio', 'object', 'embed' ) as $name ) {
			foreach ( self::tags( $html, $name, 'embed' !== $name ) as $tag ) {
				$src = self::attr( $tag[0], 'src' );
				$src = '' !== $src ? $src : ( self::attr( $tag[1], 'src' ) ?: self::attr( $tag[0], 'data' ) );
				$add( 'media', $src, '«' . self::clip( '' !== $src ? self::file( $src ) : $name ) . '»' );
			}
		}
		foreach ( self::tags( $html, 'iframe' ) as $tag ) {
			$src = self::attr( $tag[0], 'src' );
			$add( 'frame', $src . self::attr( $tag[0], 'srcdoc' ), '' !== $src ? self::host( $src ) : 'este sitio' );
			if ( '' !== self::attr( $tag[0], 'srcdoc' ) ) {
				$add( 'script', self::attr( $tag[0], 'srcdoc' ), 'dentro de un recuadro' );
			}
		}
		foreach ( self::tags( $html, 'form' ) as $tag ) {
			$to = self::attr( $tag[0], 'action' );
			$n  = preg_match_all( '#<(input|select|textarea)\b(?![^>]*type\s*=\s*["\']?(hidden|submit|button))#i', $tag[1] );
			$add( 'form', $to . '|' . preg_replace( '/\s+/', ' ', $tag[1] ), 'de ' . ( 1 === $n ? 'un dato' : $n . ' datos' ) . ( '' !== $to && preg_match( '#^(https?:)?//#i', $to ) ? ' que envía a ' . self::host( $to ) : '' ) );
		}
		foreach ( self::tags( $html, 'a' ) as $tag ) {
			$to = self::attr( $tag[0], 'href' );
			if ( '' === $to ) {
				continue;
			}
			$text = self::clip( self::plain( $tag[1] ), 60 );
			$add( 'link', $to . '|' . $text, ( '' !== $text ? '«' . $text . '» ' : '' ) . 'a ' . self::clip( (string) preg_replace( '#^https?://#i', '', $to ), 90 ) );
		}
		// Los códigos cortos: sólo los que hacen algo en este sitio (un texto entre corchetes no lo es).
		if ( preg_match_all( '/\[([A-Za-z][\w-]*)(?=[\s\]\/])((?:[^\[\]"\']|"[^"]*"|\'[^\']*\')*)\/?\]/', $html, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $one ) {
				if ( function_exists( 'shortcode_exists' ) ? shortcode_exists( $one[1] ) : preg_match( '/[_=]|gallery|form|shop|cart/i', $one[0] ) ) {
					$add( 'shortcode', trim( $one[0] ), '«' . self::clip( $one[1], 40 ) . '»' );
				}
			}
		}
		return $out;
	}

	/** El código que se agrega: lo que lleva el nuevo y no llevaba el de antes. @return string[] */
	public static function code( $old, $new ) {
		$old  = self::of( $old )['script'];
		$more = array();
		foreach ( self::of( $new )['script'] as $key => $one ) {
			if ( $one[1] > ( $old[ $key ][1] ?? 0 ) ) {
				$more[] = $one[0];
			}
		}
		return array_values( array_unique( $more ) );
	}

	/** «Se quita la imagen «a.jpg» y el formulario de 3 datos. Se agrega el enlace…», o '' si nada de eso cambia. */
	public static function words( $old, $new ) {
		$a     = self::of( $old );
		$b     = self::of( $new );
		$gone  = array();
		$added = array();
		foreach ( array_keys( self::KINDS ) as $kind ) {
			$less = self::minus( $a[ $kind ], $b[ $kind ] );
			$more = self::minus( $b[ $kind ], $a[ $kind ] );
			if ( $less ) {
				$gone[] = self::named( $kind, $less );
			}
			if ( $more ) {
				$added[] = self::named( $kind, $more );
			}
		}
		return ( $gone ? ' Se quita: ' . self::join( $gone ) . '.' : '' ) . ( $added ? ' Se agrega: ' . self::join( $added ) . '.' : '' );
	}

	/** Lo que hay en `$a` y ya no en `$b`, contando repetidos. @return string[] */
	private static function minus( array $a, array $b ) {
		$out = array();
		foreach ( $a as $key => $one ) {
			for ( $n = $one[1] - ( $b[ $key ][1] ?? 0 ); $n > 0; $n-- ) {
				$out[] = $one[0];
			}
		}
		return $out;
	}

	private static function named( $kind, array $names ) {
		list( $one, $many ) = self::KINDS[ $kind ];
		if ( 1 === count( $names ) ) {
			return $one . ' ' . $names[0];
		}
		$shown = array_slice( $names, 0, self::SHOWN );
		$rest  = count( $names ) - count( $shown );
		return count( $names ) . ' ' . $many . ' (' . self::join( $rest ? array_merge( $shown, array( $rest . ' más' ) ) : $shown ) . ')';
	}

	/** Cada etiqueta: [la que abre, lo de adentro]. */
	private static function tags( $html, $name, $closes = true ) {
		$open = '<' . $name . '\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>';
		// Sin cerrar también cuenta: el navegador la usa igual.
		preg_match_all( $closes ? '#(' . $open . ')(.*?)(?:</' . $name . '\s*>|$)#is' : '#(' . $open . ')#i', (string) $html, $m, PREG_SET_ORDER );
		return array_map( function ( $one ) { return array( $one[1], $one[2] ?? '' ); }, $m );
	}

	private static function attr( $tag, $name ) {
		return preg_match( '#\s' . preg_quote( $name, '#' ) . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))#i', (string) $tag, $m ) ? trim( html_entity_decode( (string) end( $m ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
	}

	private static function host( $url ) {
		$host = wp_parse_url( 0 === strpos( (string) $url, '//' ) ? 'https:' . $url : (string) $url, PHP_URL_HOST );
		return is_string( $host ) && '' !== $host ? self::clip( $host, 80 ) : 'este sitio';
	}

	private static function file( $url ) {
		if ( 0 === stripos( $url, 'data:' ) ) {
			return 'imagen pegada';
		}
		$path = wp_parse_url( (string) $url, PHP_URL_PATH );
		$name = is_string( $path ) ? basename( rawurldecode( $path ) ) : '';
		return '' !== $name ? $name : (string) $url;
	}

	private static function plain( $html ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	private static function clip( $text, $max = 80 ) {
		return Digitalisimo_AI_Assistant_Tools::clip( Digitalisimo_AI_Assistant_Tools::visible_text( (string) $text ), $max );
	}

	private static function join( array $parts ) {
		if ( count( $parts ) < 2 ) {
			return (string) ( $parts[0] ?? '' );
		}
		$last = array_pop( $parts );
		return implode( ', ', $parts ) . ' y ' . $last;
	}
}
