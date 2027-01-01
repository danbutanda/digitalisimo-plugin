<?php
defined( 'ABSPATH' ) || exit;

/**
 * Lo que un contenido lleva y su texto no deja ver: imágenes, videos y audios, enlaces, recuadros de otros sitios
 * (mapas, videos), formularios, código, estilos, códigos cortos y bloques de otros complementos. La tarjeta compara el
 * antes y el después de cada clase por separado y nombra lo que se quita y lo que se agrega, también dentro de grupos:
 * sin esto, cambiar una palabra podía llevarse el mapa y el formulario sin decirlo.
 *
 * code(): lo que se ejecutaría en el navegador de quien visita (scripts, `on…=`, `javascript:`) o se lo llevaría a otro
 * lado (`meta refresh`, `base`). Agregarlo pide casilla en el chat y, por el MCP, el segundo paso. Las etiquetas se leen
 * una por una y como las lee el navegador (scan()), no con expresiones sueltas: un `>` dentro de un atributo, un
 * comentario mal cerrado o un segundo `on…=` escondían el código.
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
		$deep = array();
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
					array_walk_recursive( $data, function ( $v ) use ( &$deep ) { if ( is_string( $v ) && false !== strpos( $v, '<' ) ) { $deep[] = $v; } } );
					// El fondo de un grupo: WordPress lo pinta desde estos datos, no está en el HTML.
					$back = $data['style']['background']['backgroundImage']['url'] ?? '';
					if ( is_string( $back ) && '' !== $back ) {
						$add( 'image', 'fondo|' . $back, 'de fondo «' . self::clip( self::file( $back ) ) . '»' );
					}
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
		$html = self::scan( $html, $tags );
		foreach ( $deep as $inside ) {
			self::scan( $inside, $more );
			// De lo que va en los datos de un bloque sólo cuenta el código: lo demás ya lo nombra su bloque.
			$tags = array_merge( $tags, array_map( function ( $tag ) { return array( 'style' === $tag[0] ? 'div' : $tag[0], array_filter( $tag[1], function ( $one ) { return 'style' !== $one[0]; } ), $tag[2] ); }, $more ) );
		}
		foreach ( $tags as $tag ) {
			list( $name, $attrs, $inner ) = $tag;
			$get = function ( $want ) use ( $attrs ) { foreach ( $attrs as $one ) { if ( $want === $one[0] ) { return trim( $one[1] ); } } return ''; };
			if ( 'script' === $name ) {
				$src = '' !== $get( 'src' ) ? $get( 'src' ) : ( '' !== $get( 'href' ) ? $get( 'href' ) : $get( 'xlink:href' ) );
				$add( 'script', wp_json_encode( $attrs ) . $inner, '' !== $src ? 'que trae de ' . self::host( $src ) : 'escrito ahí («' . self::clip( trim( $inner ), 60 ) . '»)' );
			} elseif ( 'style' === $name ) {
				$add( 'style', $inner, 'escritos ahí' );
			} elseif ( 'link' === $name && '' !== $get( 'href' ) ) {
				$code = preg_match( '/import|script/i', $get( 'rel' ) . $get( 'as' ) );
				$add( $code ? 'script' : 'style', $get( 'rel' ) . $get( 'href' ), ( $code ? 'que trae de ' : 'que vienen de ' ) . self::host( $get( 'href' ) ) );
			} elseif ( 'meta' === $name && preg_match( '/refresh/i', $get( 'http-equiv' ) ) ) {
				$add( 'script', $get( 'content' ), 'que manda a otra página a quien entra' );
			} elseif ( 'base' === $name ) {
				$add( 'script', $get( 'href' ), 'que cambia a dónde llevan los enlaces' );
			}
			foreach ( $attrs as $one ) {
				list( $attr, $value ) = $one;
				if ( preg_match( '/^on[a-z]{3,}/', $attr ) ) {
					$add( 'script', $attr . $value, 'que corre solo al ver o tocar algo' );
				} elseif ( 'srcdoc' === $attr && '' !== trim( $value ) ) {
					$add( 'script', $value, 'dentro de un recuadro' );
				} elseif ( 'style' === $attr && preg_match_all( '/url\(\s*["\']?([^"\')]+)/i', $value, $m ) ) {
					foreach ( $m[1] as $back ) {
						$add( 'image', 'fondo|' . $back, 'de fondo «' . self::clip( self::file( trim( $back ) ) ) . '»' );
					}
				} elseif ( ! in_array( $attr, array( 'alt', 'title', 'placeholder', 'content' ), true ) && preg_match( '#^(javascript|vbscript|data:(text/html|image/svg|application/x))#i', (string) preg_replace( '/[\x00-\x20]+/', '', $value ) ) && ! ( 'img' === $name && 'src' === $attr ) ) {
					$add( 'script', $value, 'dentro de un enlace' );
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

	/**
	 * ¿Este dato lleva algo que se ejecuta (también si ya estaba)? Etiquetas con código, hojas de estilo de otro lado, CSS
	 * que carga o ejecuta, o un enlace suelto que corre. Un enlace, una foto o un botón normales no.
	 */
	public static function runs( $value, $depth = 0 ) {
		if ( is_array( $value ) ) {
			if ( $depth > 32 ) {
				return true;
			}
			foreach ( $value as $key => $one ) {
				if ( ( is_string( $key ) && self::runs( $key, $depth + 1 ) ) || self::runs( $one, $depth + 1 ) ) {
					return true;
				}
			}
			return false;
		}
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return false;
		}
		$bare = (string) preg_replace( '/[\x00-\x20]+/', '', strtolower( html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		if ( preg_match( '#^(javascript:|vbscript:|data:(text/|application/|image/svg))#', $bare ) || preg_match( '#@import|expression\(|(?<![a-z-])behavior:|-moz-binding#', $bare ) || preg_match( '#<link\b[^>]*\bhref#i', $value ) ) {
			return true;
		}
		return (bool) self::code( '', $value );
	}

	/**
	 * El código que hay en `$back` y no está, tal cual, en `$now`: CUÁL corre, no si hoy hay alguno (cambiar un programa por otro y
	 * deshacer regresa el primero). Cada dato se lee por su cuenta: junto a los demás, uno sin cerrar escondía al siguiente.
	 *
	 * @param mixed $now  Un texto o datos con textos adentro.
	 * @param mixed $back Lo mismo, como quedaría.
	 * @return string[] Cómo se dice cada uno.
	 */
	public static function comes_back( $now, $back ) {
		list( $now, $back ) = self::awake( $now, $back );
		$marks = function ( $value ) {
			$out  = array();
			$add  = function ( $key, $name ) use ( &$out ) { $out[ $key ] = array( $name, ( $out[ $key ][1] ?? 0 ) + 1 ); };
			$read = function ( $one, $name = '' ) use ( $add ) {
				$one = (string) $one;
				if ( ! self::runs( $one ) ) {
					return;
				}
				foreach ( self::of( $one )['script'] as $key => $hit ) {
					for ( $n = 0; $n < $hit[1]; $n++ ) {
						$add( $key, $hit[0] );
					}
				}
				$plain = html_entity_decode( $one, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$bare  = (string) preg_replace( '/[\x00-\x20]+/', '', $plain );
				if ( preg_match( '#^(javascript:|vbscript:|data:(text/|application/|image/svg))#i', $bare ) ) {
					$add( md5( $bare ), 'dentro de un enlace' );
				}
				preg_match_all( '#<link\b[^>]*\bhref[^>]*#i', $one, $links );
				$found = array( '' => $links[0] );
				// Un `@import` escrito en un párrafo no carga nada y en un estilo sí: cuenta también dónde está.
				foreach ( self::sheets( $one, $name ) as $place => $css ) {
					$css = (string) preg_replace( '/[\x00-\x20]+/', '', html_entity_decode( $css, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
					preg_match_all( '#@import[^;]*|expression\([^;}]*|(?<![a-z-])behavior:[^;}]*|-moz-binding[^;}]*#i', $css, $hits );
					$found[ $place ] = $hits[0];
				}
				foreach ( $found as $place => $hits ) {
					foreach ( $hits as $hit ) {
						$add( md5( $place . '|' . $hit ), 'que se carga con los estilos («' . self::clip( $hit, 60 ) . '»)' );
					}
				}
			};
			$walk = function ( $value ) use ( &$walk, $read ) {
				foreach ( is_array( $value ) ? $value : array( $value ) as $key => $one ) {
					if ( is_string( $key ) ) {
						$read( $key );
					}
					is_array( $one ) ? $walk( $one ) : ( is_string( $one ) ? $read( $one, is_string( $key ) ? $key : '' ) : null );
				}
			};
			$walk( $value );
			return $out;
		};
		return array_values( array_unique( self::minus( $marks( $back ), $marks( $now ) ) ) );
	}

	/** Lo que un texto lleva de CSS, según dónde: en sus estilos, en lo demás que se lee, o todo él si no lleva etiquetas (`custom_css`). */
	private static function sheets( $text, $name ) {
		if ( ! preg_match( '#<[a-z/!]#i', $text ) ) {
			return array( 'dato ' . $name => $text );
		}
		$css  = '';
		$rest = (string) preg_replace_callback( '#<style\b[^>]*>(.*?)(?:</style\s*>|$)|\sstyle\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#is', function ( $m ) use ( &$css ) { $css .= ( $m[2] ?? $m[1] ) . ';'; return ' '; }, $text );
		return array( 'estilo' => $css, 'texto' => $rest );
	}

	/** Lo que un navegador usa para cargar o anunciar y no se ve: que se pierda no cambia la página. Los datos para buscadores (`itemprop`…) sí cuentan. */
	const UNSEEN = '/^(?:fetchpriority|decoding|loading|tabindex|role|aria-.*)$/';

	/**
	 * ¿Qué se pierde si `$was` se guarda como `$is`? `code` si código o estilos; `seen` si algo que se ve (un mapa, un formulario, un
	 * dibujo, palabras, un estilo); '' si es lo mismo escrito de otra forma: `<hr/>` por `<hr>`, «&» por `&amp;`, los atributos en
	 * otro orden.
	 */
	public static function strips( $was, $is ) {
		if ( (string) $was === (string) $is ) {
			return '';
		}
		list( $a, $b ) = array( self::shape( $was, 0, $rules ), self::shape( $is, 0, $left ) );
		if ( $a === $b ) {
			return '';
		}
		$code = function ( array $shape ) { return array_filter( $shape[0], function ( $tag ) { return in_array( $tag[0], array( 'script', 'style' ), true ); } ); };
		return self::comes_back( array( (string) $is, $b[2] ), array( (string) $was, $a[2] ) ) || count( $code( $a ) ) > count( $code( $b ) ) || $rules !== $left ? 'code' : 'seen';
	}

	/** Un contenido sin la forma en que está escrito: sus etiquetas con sus atributos, su texto y los datos de sus bloques. En `$rules`, el CSS que va en esos datos. @return array{0:array,1:string,2:array} */
	private static function shape( $html, $depth = 0, &$rules = array() ) {
		$html  = (string) $html;
		$rules = (array) $rules;
		$text = (string) preg_replace( '#</?[a-z](?:[^>"\']|"[^"]*"|\'[^\']*\')*>#i', '', self::scan( $html, $tags ) );
		foreach ( $tags as $i => $tag ) {
			$own = array();
			foreach ( $tag[1] as list( $name, $value ) ) {
				if ( ! isset( $own[ $name ] ) && ! preg_match( self::UNSEEN, $name ) ) {
					$own[ $name ] = 'style' === $name ? array_values( array_filter( array_map( function ( $one ) { return (string) preg_replace( '/\s+/', '', $one ); }, explode( ';', $value ) ), 'strlen' ) ) : trim( (string) preg_replace( '/\s+/u', ' ', $value ) );
				}
			}
			// Con otras medidas de la misma foto se ve igual; si es la única dirección que trae, no.
			if ( 'img' === $tag[0] && '' !== ( $own['src'] ?? '' ) ) {
				unset( $own['srcset'], $own['sizes'] );
			}
			ksort( $own );
			$tags[ $i ] = array( $tag[0], $own, in_array( $tag[0], array( 'script', 'style' ), true ) ? $tag[2] : '' );
		}
		$data = array();
		$each = function ( $value, $key = '' ) use ( &$each, &$rules, $depth ) {
			if ( is_array( $value ) ) {
				$out = array();
				foreach ( $value as $name => $one ) {
					$out[ $name ] = $each( $one, $name );
				}
				return $out;
			}
			// El CSS de un bloque (`style.css`) sale tal cual en una hoja de estilos: ahí un «&gt;» no es un «>», es una regla rota.
			if ( is_string( $value ) && preg_match( '/css$/i', (string) $key ) ) {
				return $rules[] = $value;
			}
			return is_string( $value ) && $depth < 3 ? ( false !== strpos( $value, '<' ) ? self::shape( $value, $depth + 1, $rules ) : html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : $value;
		};
		preg_match_all( '#<!--\s*(/?)wp:([a-z][a-z0-9_/-]*)\s*(\{.*?\})?\s*/?-->#s', $html, $blocks, PREG_SET_ORDER );
		foreach ( $blocks as $one ) {
			$data[] = array( $one[1] . $one[2], $each( json_decode( $one[3] ?? '', true ) ) );
		}
		return array( $tags, trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ), $data );
	}

	/** Donde un código está escrito y no corre: el navegador lo toma por texto o por plantilla. Un `<plaintext>` no se cierra. */
	const ASLEEP = '#<(textarea|template|noscript|title|xmp|noembed|noframes|style)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>.*?(?:</\1\s*>|$)|<plaintext\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>.*$#is';

	/**
	 * Lo de hoy sin lo que está dormido (un programa dentro de un `<textarea>` no corre, y «ya estaba» no vale como respuesta), y lo que
	 * volvería sin esos mismos trozos, idénticos: lo que seguiría dormido igual no regresa. Dentro de un dibujo (`<svg>`) ésas son
	 * etiquetas como cualquier otra, así que el mismo trozo adentro no es el de afuera. De un estilo se quedan sus reglas, que sí
	 * corren, sin las etiquetas que lleve escritas. Ante la duda, corre.
	 *
	 * @return array{0:mixed,1:mixed}
	 */
	private static function awake( $now, $back ) {
		$same = array();
		$each = function ( $value, callable $do ) use ( &$each ) {
			if ( is_array( $value ) ) {
				foreach ( $value as $key => $one ) {
					$value[ $key ] = $each( $one, $do );
				}
				return $value;
			}
			return is_string( $value ) && false !== strpos( $value, '<' ) ? self::each_asleep( $value, $do ) : $value;
		};
		// El mismo trozo con su cierre o sin él (hasta el final del texto) está igual de dormido.
		$open = function ( $piece, $name ) { return '' === $name ? $piece : (string) preg_replace( '#</' . $name . '\s*>$#i', '', $piece ); };
		$now  = $each( $now, function ( $piece, $place, $name ) use ( &$same, $open ) {
			return $same[ $place ][ $open( $piece, $name ) ] = 'style' === $name ? (string) preg_replace( '#(?!^)<(?=[a-z!?]|/(?!style))#i', ' ', $piece ) : '';
		} );
		return array( $now, $same ? $each( $back, function ( $piece, $place, $name ) use ( $same, $open ) { return $same[ $place ][ $open( $piece, $name ) ] ?? $piece; } ) : $back );
	}

	/**
	 * Cambia cada trozo dormido de ese texto por lo que diga `$do( trozo, 'dentro' o 'fuera' de un dibujo, etiqueta )`, de una sola
	 * pasada: lo que tarda crece con el texto, no con el texto por sus trozos. Si no se pudo leer, el texto queda como estaba.
	 */
	private static function each_asleep( $text, callable $do ) {
		if ( ! preg_match_all( self::ASLEEP, $text, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return $text;
		}
		$out  = '';
		$at   = 0;
		$from = 0; // Desde dónde faltan por contar los dibujos que abren y cierran.
		$deep = 0;
		foreach ( $found as $m ) {
			list( $piece, $start ) = $m[0];
			preg_match_all( '#<(/?)(?:svg|math)(?=[\s/>])(?:[^>"\']|"[^"]*"|\'[^\']*\')*#i', substr( $text, $from, $start - $from ), $tags, PREG_SET_ORDER );
			foreach ( $tags as $tag ) {
				$deep = '' !== $tag[1] ? max( 0, $deep - 1 ) : $deep + ( '/' === substr( $tag[0], -1 ) ? 0 : 1 );
			}
			$end  = $start + strlen( $piece );
			$from = $deep ? $start : $end; // Lo escrito en un trozo dormido no abre ningún dibujo.
			$out .= substr( $text, $at, $start - $at ) . $do( $piece, $deep ? 'dentro' : 'fuera', strtolower( $m[1][0] ?? '' ) );
			$at   = $end;
		}
		return $out . substr( $text, $at );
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

	/** Lo que se ve en un contenido aunque no tenga texto: «el video «a.mp4» y un dibujo»; '' si nada. */
	public static function seen( $html ) {
		$all = self::of( $html );
		$out = array();
		foreach ( array( 'image', 'media', 'frame', 'form', 'shortcode', 'block' ) as $kind ) {
			$names = self::minus( $all[ $kind ], array() );
			if ( $names ) {
				$out[] = self::named( $kind, $names );
			}
		}
		$bare = (string) preg_replace( '#<!--.*?-->|<(script|style|template)\b.*?</\1\s*>#is', '', (string) $html );
		$n    = preg_match_all( '#<(?:svg|canvas)\b#i', $bare );
		if ( $n ) {
			$out[] = 1 === $n ? 'un dibujo' : $n . ' dibujos';
		}
		return self::join( $out );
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

	/** Lo que el navegador lee como texto y no como etiquetas, hasta su cierre. */
	const RAW = array( 'script', 'style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript', 'plaintext' );

	/**
	 * Lee el HTML como el navegador: devuelve el mismo sin comentarios, scripts ni estilos, y deja en `$tags` cada
	 * etiqueta que abre: [nombre, [[atributo, valor]…] (todos, también los repetidos), lo de adentro si es de RAW].
	 */
	private static function scan( $html, &$tags, $depth = 0 ) {
		$tags = array();
		$html = (string) $html;
		$out  = '';
		$at   = 0;
		$end  = strlen( $html );
		while ( $at < $end ) {
			$open = strpos( $html, '<', $at );
			if ( false === $open ) {
				break;
			}
			$out .= substr( $html, $at, $open - $at );
			$next = $html[ $open + 1 ] ?? '';
			if ( 0 === substr_compare( $html, '<!--', $open, 4 ) ) {
				// Un comentario también se cierra con «<!-->», «<!--->» y «--!>»; sin cerrar, llega hasta el final.
				if ( preg_match( '/\G<!---?>/', $html, $m, 0, $open ) ) {
					$at = $open + strlen( $m[0] );
				} else {
					$one = strpos( $html, '-->', $open + 4 );
					$two = strpos( $html, '--!>', $open + 4 );
					$at  = min( false === $one ? $end : $one + 3, false === $two ? $end : $two + 4 );
				}
				continue;
			}
			if ( '!' === $next || '?' === $next || ( '/' === $next && ! preg_match( '/\G<\/[a-z]/i', $html, $m, 0, $open ) ) ) {
				$close = strpos( $html, '>', $open );
				$at    = false === $close ? $end : $close + 1;
				continue;
			}
			if ( ! preg_match( '/\G<(\/?)([a-z][^\s\/>]*)/i', $html, $m, 0, $open ) ) {
				$out .= '<';
				$at   = $open + 1;
				continue;
			}
			$name  = strtolower( $m[2] );
			$pos   = $open + strlen( $m[0] );
			$attrs = array();
			// Un atributo termina en espacio, «/», «=» o «>»; su valor, en su comilla o, sin ella, en un espacio o «>».
			while ( preg_match( '/\G[\s\/]*+([^\s\/>][^\s\/>=]*+)(?:\s*+=\s*+(?:"([^"]*+)(?:"|\z)|\'([^\']*+)(?:\'|\z)|([^\s>"\'][^\s>]*+)|(?=>)))?+/', $html, $a, PREG_UNMATCHED_AS_NULL, $pos ) ) {
				$attrs[] = array( strtolower( $a[1] ), html_entity_decode( (string) ( $a[2] ?? $a[3] ?? $a[4] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				$pos    += strlen( $a[0] );
			}
			$close = strpos( $html, '>', min( $pos, $end ) );
			$at    = false === $close ? $end : $close + 1;
			if ( '/' === $m[1] ) {
				$out .= 'script' === $name || 'style' === $name ? '' : substr( $html, $open, $at - $open );
				continue;
			}
			$inner = '';
			$kept  = substr( $html, $open, $at - $open );
			if ( in_array( $name, self::RAW, true ) ) {
				$stop  = preg_match( '/<\/' . $name . '(?=[\s\/>])/i', $html, $c, PREG_OFFSET_CAPTURE, $at ) ? $c[0][1] : $end;
				$inner = substr( $html, $at, $stop - $at );
				$at    = $stop;
				$kept .= in_array( $name, array( 'script', 'style' ), true ) ? '' : $inner;
			}
			$tags[] = array( $name, $attrs, $inner );
			$out   .= in_array( $name, array( 'script', 'style' ), true ) ? '' : $kept;
			if ( '' !== $inner && 'script' !== $name && $depth < 5 && false !== strpos( $inner, '<' ) ) {
				// Dentro de un dibujo (svg) o sin scripts, el navegador sí lee esto como etiquetas.
				self::scan( $inner, $inside, $depth + 1 );
				$tags = array_merge( $tags, $inside );
			}
		}
		return $out . ( $at < $end ? substr( $html, $at ) : '' );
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
