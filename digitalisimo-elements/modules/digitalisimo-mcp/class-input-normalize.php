<?php
namespace Digitalisimo\Elements\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Entradas razonables de `build-composition` y `manage-elements` que el núcleo rechaza o deja a medias, normalizadas
 * antes de llegar a él, y respuestas que dicen lo que falta. Nada de `elementor/` se edita. Detalle en
 * `docs/ELEMENTS_MCP_CSS.md` («Entradas normalizadas»).
 *
 * Caso real (2026-12-07 a 09, un Asistente armando una portada con elementos atómicos):
 * - `style` de `build-composition` llegó como texto (un JSON con `{"css"}` en vez de `"css"`) y la Abilities API lo
 *   rechazó entero («input[style] no es del tipo object»). Aquí el esquema acepta también texto y se convierte cuando
 *   la forma es inequívoca: JSON (también con ese error reparado o entre comillas), bloques `configuration-id { … }`, o
 *   declaraciones sueltas cuando el XML tiene un solo elemento. Si no, un error que dice la forma correcta y no
 *   aplica nada. `manage-elements` acepta además un objeto de propiedades o JSON en su `style` (texto CSS).
 * - `e-image` con `src` `{id, url}` a la vez: el núcleo exige uno u otro (`Image_Src_Prop_Type::validate_value()`,
 *   «invalid_value»). Si la `url` es el archivo de ese adjunto (o un tamaño `-WxH`), se usa el `id`; si no (en una red
 *   los ids se repiten entre sitios), la `url`. La respuesta avisa qué se quitó.
 *   También `image` como texto (url), número (id) o `{id|url}` sin `src`.
 * - `link` en un elemento atómico llegó como `{url}` («could not be resolved»): la forma del núcleo es
 *   `{destination, isTargetBlank, tag}`. Un texto, `{url}`, `{href}` y `target: _blank` / `is_external` se pasan a esa
 *   forma. Si el elemento no acepta `link`, o el valor sigue sin resolverse, la respuesta dice exactamente qué hacer
 *   (el enlace en el contenedor `e-flexbox`/`e-div-block` de la tarjeta). No se envuelve solo: e-heading, e-paragraph,
 *   e-image, e-button y e-svg ya aceptan `link`, y envolver cambiaría ids, estilos y estructura que el modelo planeó.
 * - `manage-elements` `duplicate` respondía sólo con el id del original: cada copia hecha añade `new_element_id` (su
 *   raíz) e `id_map` (original → copia, de todo el subárbol, hasta ID_MAP_MAX, con `id_map_truncated` si se cortó). Para eso la herramienta corre con un
 *   `Document_Mutator` que anota los ids que reparte (`Duplicate_Ids_Mutator`), en una instancia nueva de la misma
 *   clase del núcleo; si la clase no está, la respuesta sale como antes.
 *
 * Se engancha antes que los demás envoltorios (prioridad 5 de `wp_register_ability_args`), así que la bitácora y el
 * CSS ven la entrada como llegó y el núcleo, la normalizada. Por el proxy del editor (`execute_guarded()` directo) no
 * cambia nada.
 */
final class Input_Normalize {
	const BUILD         = 'elementor/build-composition';
	const MANAGE        = 'elementor/manage-elements';
	const ABILITY_CLASS = 'Elementor\\Modules\\Mcp\\Abilities\\Manage_Elements_Ability';
	const MUTATOR_CLASS = 'Elementor\\Core\\Utils\\Document\\Document_Mutator';
	const PRIORITY      = 5;
	const ID_MAP_MAX    = 60;

	const BUILD_STYLE_NOTE = ' A CSS string is accepted only when its target is unambiguous (JSON text, `configuration-id { … }` blocks, or bare CSS when the XML has a single element); otherwise it is rejected with the right shape.';
	const MANAGE_STYLE_NOTE = ' A CSS property object ({"padding":"16px"}) is converted to CSS text.';
	const RESULTS_NOTE      = 'Per-operation results. A successful duplicate adds new_element_id (root of the copy) and id_map (source id → copy id for the whole subtree; id_map_truncated: true when cut).';

	const SHAPE_STYLE = 'style en build-composition es un objeto que asigna CSS en texto a cada configuration-id, por ejemplo {"card-1": "padding: 16px; border-radius: 10px;", "card-1-title": "font-size: 20px;"} (o bloques en texto: "card-1 { padding: 16px; } card-1-title { font-size: 20px; }").';
	const HINT_LINK_SHAPE = 'La forma de link es {"destination": "https://…", "isTargetBlank": false}.';
	const HINT_LINK_WRAP  = 'Para que toda la tarjeta sea clicable, pon link en su contenedor e-flexbox o e-div-block ("link": {"destination": "https://…"}); e-heading, e-paragraph, e-image, e-button y e-svg también aceptan link. No pongas link en el contenedor y en sus hijos a la vez (enlaces dentro de enlaces).';
	const HINT_IMAGE      = 'image.src lleva id (imagen de la biblioteca) o url (externa), nunca los dos: {"src": {"id": 123}, "size": "full"} o {"src": {"url": "https://…"}}.';

	/** @var bool */
	private static $initialized = false;

	/** @var string[] Avisos de la normalización de los ajustes en curso (qué se descartó). */
	private static $notes = array();

	public static function init(): void {
		if ( self::$initialized || ! function_exists( 'add_filter' ) ) {
			return;
		}
		self::$initialized = true;
		add_filter( 'wp_register_ability_args', array( __CLASS__, 'wrap_ability' ), self::PRIORITY, 2 );
	}

	/** `wp_register_ability_args`: esquemas que aceptan las otras formas y la ejecución envuelta. */
	public static function wrap_ability( $args, $name = '' ) {
		if ( ! is_array( $args ) || empty( $args['execute_callback'] ) || ! is_callable( $args['execute_callback'] ) ) {
			return $args;
		}
		$inner = $args['execute_callback'];
		if ( self::BUILD === $name ) {
			if ( isset( $args['input_schema']['properties']['style'] ) && is_array( $args['input_schema']['properties']['style'] ) ) {
				$style         = &$args['input_schema']['properties']['style'];
				$style['type'] = array( 'object', 'string' );
				if ( isset( $style['additionalProperties'] ) && is_array( $style['additionalProperties'] ) ) {
					$style['additionalProperties']['type'] = array( 'string', 'object' );
				}
				$style['description'] = rtrim( (string) ( $style['description'] ?? '' ) ) . self::BUILD_STYLE_NOTE;
				unset( $style );
			}
			$args['execute_callback'] = static function ( ...$params ) use ( $inner ) {
				return self::build( $inner, $params );
			};
		} elseif ( self::MANAGE === $name ) {
			if ( isset( $args['input_schema']['properties']['operations']['items']['properties']['style'] ) && is_array( $args['input_schema']['properties']['operations']['items']['properties']['style'] ) ) {
				$style         = &$args['input_schema']['properties']['operations']['items']['properties']['style'];
				$style['type'] = array( 'string', 'object' );
				$style['description'] = rtrim( (string) ( $style['description'] ?? '' ) ) . self::MANAGE_STYLE_NOTE;
				unset( $style );
			}
			if ( isset( $args['output_schema']['properties']['results'] ) && is_array( $args['output_schema']['properties']['results'] ) ) {
				$args['output_schema']['properties']['results']['description'] = self::RESULTS_NOTE;
			}
			$args['execute_callback'] = static function ( ...$params ) use ( $inner ) {
				return self::manage( $inner, $params );
			};
		}
		return $args;
	}

	/* ------------------------------------------------------------------ build-composition */

	public static function build( callable $inner, array $params ) {
		$input = $params[0] ?? null;
		if ( ! is_array( $input ) ) {
			return call_user_func_array( $inner, $params );
		}
		$xml   = is_string( $input['xml_structure'] ?? null ) ? $input['xml_structure'] : '';
		$tags  = self::xml_tags( $xml );
		$notes = array();
		if ( array_key_exists( 'style', $input ) && ! is_array( $input['style'] ) && null !== $input['style'] ) {
			$style = self::style_from_text( (string) $input['style'], $tags, self::xml_roots( $xml ), $notes );
			if ( is_wp_error( $style ) ) {
				return $style;
			}
			$input['style'] = $style;
		} elseif ( isset( $input['style'] ) && is_array( $input['style'] ) ) {
			$input['style'] = self::style_map( $input['style'], $tags );
		}
		if ( isset( $input['element_config'] ) && is_array( $input['element_config'] ) ) {
			foreach ( $input['element_config'] as $config_id => $settings ) {
				if ( is_array( $settings ) ) {
					self::$notes = array();
					$input['element_config'][ $config_id ] = self::settings( $settings, $tags[ (string) $config_id ] ?? '' );
					foreach ( self::$notes as $note ) {
						$notes[] = '[' . $config_id . '] ' . $note;
					}
				}
			}
			self::$notes = array();
		}
		$params[0] = $input;
		$result    = call_user_func_array( $inner, $params );
		if ( is_wp_error( $result ) ) {
			return self::explain_error( $result );
		}
		if ( is_array( $result ) ) {
			$warnings = isset( $result['warnings'] ) && is_array( $result['warnings'] ) ? array_values( $result['warnings'] ) : array();
			$warnings = array_merge( $notes, self::explain_list( $warnings ) );
			if ( ! empty( $warnings ) ) {
				$result['warnings'] = $warnings;
			}
		}
		return $result;
	}

	/** configuration-id => etiqueta del XML (sin validarlo: eso lo hace el núcleo). */
	public static function xml_tags( string $xml ): array {
		$tags = array();
		$xml = (string) preg_replace( '/<!--.*?-->/s', '', $xml );
		if ( preg_match_all( '/<\s*([A-Za-z][\w.-]*)\b[^>]*?\sconfiguration-id\s*=\s*(["\'])(.*?)\2/s', $xml, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $one ) {
				$tags[ $one[3] ] = strtolower( $one[1] );
			}
		}
		return $tags;
	}

	/** Los configuration-id de los elementos de primer nivel del XML (vacío si no se puede leer). */
	public static function xml_roots( string $xml ): array {
		if ( '' === trim( $xml ) || ! class_exists( 'DOMDocument' ) ) {
			return array();
		}
		$dom      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$ok       = $dom->loadXML( '<digi-root>' . $xml . '</digi-root>', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( ! $ok || ! $dom->documentElement ) {
			return array();
		}
		$roots = array();
		foreach ( $dom->documentElement->childNodes as $node ) {
			if ( XML_ELEMENT_NODE === $node->nodeType ) {
				$roots[] = $node instanceof \DOMElement ? (string) $node->getAttribute( 'configuration-id' ) : '';
			}
		}
		return $roots;
	}

	/**
	 * `style` llegó como texto: el mapa configuration-id => CSS si la forma es inequívoca, o un error con la forma.
	 *
	 * @param array<string,string> $tags  configuration-id => etiqueta.
	 * @param string[]             $roots configuration-id de primer nivel.
	 * @param string[]             $notes Avisos para la respuesta.
	 * @return array|\WP_Error
	 */
	public static function style_from_text( string $text, array $tags, array $roots, array &$notes ) {
		$text = trim( $text );
		if ( '' === $text ) {
			return array();
		}
		$decoded = json_decode( $text, true );
		if ( is_string( $decoded ) ) {
			// Un texto JSON entre comillas ("padding: 16px;"): su contenido.
			$text    = trim( $decoded );
			$decoded = json_decode( $text, true );
			if ( '' === $text ) {
				return array();
			}
		}
		if ( ! is_array( $decoded ) && '{' === $text[0] ) {
			// El error visto: "id": {"css; en texto;"} (un objeto con un solo texto y sin clave) en vez de "id": "css".
			$repaired = preg_replace( '/:\s*\{\s*("(?:[^"\\\\]|\\\\.)*")\s*\}/s', ':$1', $text );
			$decoded  = is_string( $repaired ) ? json_decode( $repaired, true ) : null;
		}
		if ( is_array( $decoded ) && self::keys_known( $decoded, $tags ) ) {
			return self::style_map( $decoded, $tags );
		}
		$blocks = self::css_blocks( $text, $tags );
		if ( null !== $blocks ) {
			return $blocks;
		}
		$ids = array_keys( $tags );
		// Declaraciones de un solo elemento: texto CSS, o un objeto de propiedades sin ningún configuration-id.
		$css = is_array( $decoded ) ? ( self::mentions_ids( $decoded, $tags ) ? null : self::css_text( $decoded ) ) : $text;
		if ( null !== $css && '' !== $css && ! self::has_selectors( $css ) ) {
			if ( 1 === count( $ids ) ) {
				return array( (string) $ids[0] => $css );
			}
		}
		$why = count( $roots ) > 1 ? sprintf( 'hay %d elementos raíz', count( $roots ) ) : sprintf( 'hay %d elementos', count( $ids ) );
		return new \WP_Error(
			'invalid_input',
			'DIGITALÍSIMO: style llegó como texto y no se puede saber a qué elemento va (' . $why . '). ' . self::SHAPE_STYLE . ' No se aplicó nada.',
			array( 'status' => 400 )
		);
	}

	/** ¿Todas las claves son configuration-id del XML (también con # o . delante)? */
	private static function keys_known( array $map, array $tags ): bool {
		if ( empty( $map ) || array_values( $map ) === $map ) {
			return false;
		}
		foreach ( array_keys( $map ) as $key ) {
			if ( null === self::config_id( (string) $key, $tags ) ) {
				return false;
			}
		}
		return true;
	}

	/** ¿Alguna clave es un configuration-id del XML? */
	private static function mentions_ids( array $map, array $tags ): bool {
		foreach ( array_keys( $map ) as $key ) {
			if ( null !== self::config_id( (string) $key, $tags ) ) {
				return true;
			}
		}
		return false;
	}

	/** La clave tal cual o sin `#`, `.` o `[configuration-id="…"]` si así es un configuration-id del XML. */
	private static function config_id( string $key, array $tags ) {
		$key = trim( $key );
		if ( isset( $tags[ $key ] ) ) {
			return $key;
		}
		if ( preg_match( '/^\[\s*configuration-id\s*=\s*["\']?([^"\'\]]+)["\']?\s*\]$/', $key, $m ) && isset( $tags[ $m[1] ] ) ) {
			return $m[1];
		}
		$bare = ltrim( $key, '#.' );
		return '' !== $bare && isset( $tags[ $bare ] ) ? $bare : null;
	}

	/** Un mapa configuration-id => CSS con valores en texto (un objeto de propiedades o un JSON pasan a texto CSS). */
	public static function style_map( array $style, array $tags ): array {
		$out = array();
		foreach ( $style as $key => $css ) {
			$id = self::config_id( (string) $key, $tags ) ?? (string) $key;
			if ( is_string( $css ) && is_array( $decoded = json_decode( $css, true ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
				$css = $decoded;
			}
			$css        = self::css_text( $css );
			$out[ $id ] = isset( $out[ $id ] ) && '' !== $out[ $id ] ? rtrim( $out[ $id ] ) . ' ' . $css : $css;
		}
		return $out;
	}

	/** `id { … } otro { … }` con todos los selectores configuration-id del XML; null si no es eso. */
	private static function css_blocks( string $text, array $tags ) {
		$out = array();
		$len = strlen( $text );
		$i   = 0;
		while ( $i < $len ) {
			$open = strpos( $text, '{', $i );
			if ( false === $open ) {
				return '' === trim( substr( $text, $i ), " \t\r\n;" ) && ! empty( $out ) ? $out : null;
			}
			$selector = trim( substr( $text, $i, $open - $i ), " \t\r\n;" );
			$id       = self::config_id( $selector, $tags );
			if ( null === $id ) {
				return null;
			}
			$depth = 0;
			for ( $j = $open; $j < $len; $j++ ) {
				if ( '{' === $text[ $j ] ) {
					++$depth;
				} elseif ( '}' === $text[ $j ] && 0 === --$depth ) {
					break;
				}
			}
			if ( $j >= $len ) {
				return null;
			}
			$body       = trim( substr( $text, $open + 1, $j - $open - 1 ) );
			$out[ $id ] = isset( $out[ $id ] ) ? $out[ $id ] . ' ' . $body : $body;
			$i          = $j + 1;
		}
		return empty( $out ) ? null : $out;
	}

	/** ¿El CSS trae bloques con selector propio (no `&…` ni `@media`)? Entonces no son declaraciones de un elemento. */
	private static function has_selectors( string $css ): bool {
		$depth = 0;
		$start = 0;
		$len   = strlen( $css );
		for ( $i = 0; $i < $len; $i++ ) {
			$c = $css[ $i ];
			if ( '{' === $c ) {
				if ( 0 === $depth ) {
					$head = substr( $css, $start, $i - $start );
					$semi = strrpos( $head, ';' );
					$head = trim( false === $semi ? $head : substr( $head, $semi + 1 ) );
					if ( '' === $head || ( '&' !== $head[0] && '@' !== $head[0] ) ) {
						return true;
					}
				}
				++$depth;
			} elseif ( '}' === $c ) {
				$depth = max( 0, $depth - 1 );
				if ( 0 === $depth ) {
					$start = $i + 1;
				}
			}
		}
		return false;
	}

	/** Un objeto de propiedades CSS (también anidado: `&:hover`, `@media(--mobile)`) como texto CSS. */
	public static function css_text( $style, int $depth = 0 ): string {
		if ( is_string( $style ) ) {
			return $style;
		}
		if ( ! is_array( $style ) || $depth > 4 ) {
			return '';
		}
		$out = array();
		foreach ( $style as $prop => $value ) {
			$prop = is_int( $prop ) ? '' : trim( (string) $prop );
			if ( '' !== $prop && ! preg_match( '/^[&@-]/', $prop ) ) {
				$vendor = (bool) preg_match( '/^(?:Webkit|Moz|Ms|O|webkit|moz|ms)[A-Z]/', $prop ); // WebkitLineClamp → -webkit-line-clamp.
				$prop   = strtolower( (string) preg_replace( '/([a-z0-9])([A-Z])/', '$1-$2', $prop ) );
				$prop   = $vendor ? '-' . $prop : $prop;
			}
			if ( is_array( $value ) ) {
				$inner = self::css_text( $value, $depth + 1 );
				$out[] = '' === $prop ? $inner : $prop . ' { ' . $inner . ' }';
			} elseif ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
				$value = rtrim( trim( (string) $value ), '; ' );
				$out[] = '' === $prop ? $value . ';' : $prop . ': ' . $value . ';';
			}
		}
		return implode( ' ', array_filter( $out, 'strlen' ) );
	}

	/* ------------------------------------------------------------------ ajustes de un elemento atómico */

	/** Los ajustes de un elemento atómico (`e-…`) con `image` y `link` en la forma del núcleo; los demás, igual. */
	public static function settings( array $settings, string $tag ): array {
		if ( 0 !== strpos( $tag, 'e-' ) ) {
			return $settings;
		}
		if ( array_key_exists( 'link', $settings ) && null !== $settings['link'] ) {
			$settings['link'] = self::link( $settings['link'] );
		}
		if ( 'e-image' === $tag && array_key_exists( 'image', $settings ) && null !== $settings['image'] ) {
			$settings['image'] = self::image( $settings['image'] );
		}
		foreach ( $settings as $key => $value ) {
			if ( 'link' !== $key && is_array( $value ) && ( isset( $value['src'] ) || isset( $value['value']['src'] ) ) ) {
				$settings[ $key ] = self::with_src( $value );
			}
		}
		return $settings;
	}

	/** `link` como `{destination, isTargetBlank, tag}` desde un texto, `{url}`, `{href}`, `target: _blank`… */
	public static function link( $link ) {
		if ( is_string( $link ) ) {
			return '' === trim( $link ) ? $link : array( 'destination' => trim( $link ) );
		}
		if ( ! is_array( $link ) || isset( $link['$$type'] ) ) {
			return $link;
		}
		$out = array();
		foreach ( array( 'destination', 'url', 'href', 'link', 'to' ) as $key ) {
			if ( isset( $link[ $key ] ) && '' !== $link[ $key ] ) {
				$dest = $link[ $key ];
				if ( is_array( $dest ) && ! isset( $dest['$$type'] ) ) {
					$dest = $dest['url'] ?? $dest['href'] ?? $dest;
				}
				$out['destination'] = $dest;
				break;
			}
		}
		if ( ! isset( $out['destination'] ) ) {
			return $link;
		}
		if ( array_key_exists( 'isTargetBlank', $link ) ) {
			$out['isTargetBlank'] = $link['isTargetBlank'];
		} else {
			foreach ( array( 'is_external', 'isExternal', 'newTab', 'new_tab', 'targetBlank', 'target_blank', 'blank', 'openInNewTab', 'open_in_new_tab' ) as $key ) {
				if ( array_key_exists( $key, $link ) ) {
					$out['isTargetBlank'] = in_array( $link[ $key ], array( true, 1, '1', 'true', 'yes', 'on' ), true );
					break;
				}
			}
			if ( ! isset( $out['isTargetBlank'] ) && isset( $link['target'] ) && is_string( $link['target'] ) ) {
				$out['isTargetBlank'] = '_blank' === strtolower( trim( $link['target'] ) );
			}
		}
		if ( isset( $link['tag'] ) ) {
			$out['tag'] = $link['tag'];
		}
		return $out;
	}

	/** `image` de `e-image` con `src`: un texto es url, un número es id, `{id|url}` sin `src` va dentro de `src`. */
	public static function image( $image ) {
		if ( is_string( $image ) && '' !== trim( $image ) ) {
			return ctype_digit( trim( $image ) ) ? array( 'src' => array( 'id' => (int) $image ) ) : array( 'src' => array( 'url' => trim( $image ) ) );
		}
		if ( is_int( $image ) ) {
			return array( 'src' => array( 'id' => $image ) );
		}
		if ( is_array( $image ) && ! isset( $image['$$type'] ) && ! isset( $image['src'] ) && ( isset( $image['id'] ) || isset( $image['url'] ) ) ) {
			$src = array_intersect_key( $image, array_flip( array( 'id', 'url', 'alt' ) ) );
			$out = array_diff_key( $image, $src );
			$out['src'] = $src;
			return self::with_src( $out );
		}
		return $image;
	}

	/** Un valor con `src` (plano o con `$$type`) que trae `id` y `url`: queda uno solo. */
	private static function with_src( array $value ): array {
		if ( isset( $value['$$type'] ) ) {
			if ( isset( $value['value'] ) && is_array( $value['value'] ) ) {
				$value['value'] = self::with_src( $value['value'] );
			}
			return $value;
		}
		if ( isset( $value['src'] ) && is_array( $value['src'] ) ) {
			$value['src'] = self::src( $value['src'] );
		}
		return $value;
	}

	/** `{id, url}` (plano o `{$$type: image-src, value: {…}}`): el id si es un adjunto de la biblioteca; si no, la url. */
	public static function src( array $src ): array {
		if ( isset( $src['$$type'] ) ) {
			if ( isset( $src['value'] ) && is_array( $src['value'] ) ) {
				$src['value'] = self::src( $src['value'] );
			}
			return $src;
		}
		$id  = self::plain( $src['id'] ?? null );
		$url = self::plain( $src['url'] ?? null );
		if ( empty( $id ) || empty( $url ) ) {
			return $src;
		}
		$own = is_numeric( $id ) && function_exists( 'get_post_type' ) && 'attachment' === get_post_type( (int) $id ) && function_exists( 'wp_get_attachment_url' ) ? wp_get_attachment_url( (int) $id ) : false;
		if ( is_string( $own ) && is_string( $url ) && self::same_file( $own, $url ) ) {
			unset( $src['url'] );
			self::$notes[] = sprintf( 'DIGITALÍSIMO: image.src traía id %d y la url de ese mismo archivo; se usó el id (imagen de la biblioteca) y se quitó la url.', (int) $id );
		} else {
			unset( $src['id'] );
			self::$notes[] = sprintf( 'DIGITALÍSIMO: image.src traía id %s y una url que no es de ese adjunto; se usó la url y se quitó el id. Manda sólo uno: {"id": …} o {"url": …}.', is_scalar( $id ) ? (string) $id : '?' );
		}
		return $src;
	}

	/** ¿La url es el archivo del adjunto (o uno de sus tamaños `-WxH` / `-scaled`)? Se compara el nombre base. */
	public static function same_file( string $own, string $url ): bool {
		$base = static function ( string $u ): string {
			$path = (string) ( function_exists( 'wp_parse_url' ) ? wp_parse_url( $u, PHP_URL_PATH ) : parse_url( $u, PHP_URL_PATH ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
			$name = strtolower( rawurldecode( basename( $path ) ) );
			$name = (string) preg_replace( '/\.[a-z0-9]+$/', '', $name );
			return (string) preg_replace( '/(?:-\d+x\d+|-scaled|-rotated)+$/', '', $name );
		};
		$a = $base( $own );
		return '' !== $a && $a === $base( $url );
	}

	private static function plain( $value ) {
		return is_array( $value ) && array_key_exists( 'value', $value ) ? $value['value'] : $value;
	}

	/* ------------------------------------------------------------------ manage-elements */

	public static function manage( callable $inner, array $params ) {
		$input = $params[0] ?? null;
		if ( ! is_array( $input ) || ! isset( $input['operations'] ) || ! is_array( $input['operations'] ) ) {
			return call_user_func_array( $inner, $params );
		}
		$types     = null;
		$duplicate = false;
		$op_notes  = array();
		foreach ( $input['operations'] as $i => $op ) {
			if ( ! is_array( $op ) ) {
				continue;
			}
			if ( 'duplicate' === ( $op['action'] ?? '' ) ) {
				$duplicate = true;
			}
			if ( isset( $op['style'] ) && is_string( $op['style'] ) && is_string( $quoted = json_decode( $op['style'], true ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
				$op['style']                        = $quoted;
				$input['operations'][ $i ]['style'] = $quoted;
			}
			if ( isset( $op['style'] ) && is_array( $op['style'] ) && empty( $op['style'] ) ) {
				// `{}` pasado a texto sería "" y, con replace, borraría todos los estilos locales del elemento.
				unset( $input['operations'][ $i ]['style'] );
				$op_notes[ $i ][] = 'DIGITALÍSIMO: style vacío ({}) se ignoró. Para borrar los estilos locales del elemento manda style "" con style_apply_mode replace.';
			} elseif ( isset( $op['style'] ) && ! is_string( $op['style'] ) ) {
				$input['operations'][ $i ]['style'] = self::css_text( $op['style'] );
			} elseif ( isset( $op['style'] ) && is_array( $decoded = json_decode( $op['style'], true ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
				$input['operations'][ $i ]['style'] = self::css_text( $decoded );
			}
			if ( isset( $op['settings'] ) && is_array( $op['settings'] ) && is_string( $op['element_id'] ?? null ) && self::needs_type( $op['settings'] ) ) {
				if ( null === $types ) {
					$types = self::element_types( (int) ( $input['post_id'] ?? 0 ) );
				}
				self::$notes                           = array();
				$input['operations'][ $i ]['settings'] = self::settings( $op['settings'], $types[ $op['element_id'] ] ?? '' );
				foreach ( self::$notes as $note ) {
					$op_notes[ $i ][] = $note;
				}
				self::$notes = array();
			}
		}
		$params[0] = $input;
		$mutator   = null;
		$call      = $inner;
		if ( $duplicate && is_array( $inner ) && isset( $inner[0] ) && 'execute_guarded' === ( $inner[1] ?? '' ) && is_a( $inner[0], self::ABILITY_CLASS ) && class_exists( self::MUTATOR_CLASS ) ) {
			require_once __DIR__ . '/class-duplicate-ids-mutator.php';
			$class   = get_class( $inner[0] );
			$mutator = Duplicate_Ids_Mutator::make();
			$call    = array( new $class( $mutator ), 'execute_guarded' );
		}
		$result = call_user_func_array( $call, $params );
		if ( is_wp_error( $result ) ) {
			return self::explain_error( $result );
		}
		if ( ! is_array( $result ) || ! isset( $result['results'] ) || ! is_array( $result['results'] ) ) {
			return $result;
		}
		$copies = $mutator && empty( $result['save_error'] ) && 'error' !== ( $result['status'] ?? '' ) ? $mutator->copies() : array();
		foreach ( $result['results'] as $k => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( 'duplicate' === ( $row['action'] ?? '' ) && 'ok' === ( $row['status'] ?? '' ) && ! empty( $copies ) ) {
				$copy                  = array_shift( $copies );
				$row['new_element_id'] = $copy['root'];
				$row['id_map']         = $copy['map'];
				if ( count( $copy['map'] ) > self::ID_MAP_MAX ) {
					$row['id_map']           = array_slice( $copy['map'], 0, self::ID_MAP_MAX, true );
					$row['id_map_truncated'] = true;
				}
			}
			$index = isset( $row['index'] ) ? (int) $row['index'] : (int) $k;
			if ( ! empty( $op_notes[ $index ] ) ) {
				$row['warnings'] = array_merge( isset( $row['warnings'] ) && is_array( $row['warnings'] ) ? array_values( $row['warnings'] ) : array(), $op_notes[ $index ] );
			}
			if ( isset( $row['message'] ) && is_string( $row['message'] ) ) {
				$row['message'] = self::explain_text( $row['message'] );
			}
			if ( isset( $row['warnings'] ) && is_array( $row['warnings'] ) ) {
				$row['warnings'] = self::explain_list( array_values( $row['warnings'] ) );
			}
			$result['results'][ $k ] = $row;
		}
		return $result;
	}

	/** ¿Hay en estos ajustes algo que dependa del tipo de elemento (`link`, `image` o un `src`)? */
	private static function needs_type( array $settings ): bool {
		foreach ( $settings as $key => $value ) {
			if ( 'link' === $key || 'image' === $key || ( is_array( $value ) && ( isset( $value['src'] ) || isset( $value['value']['src'] ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** id => tipo de los elementos del documento que editan las herramientas (el autoguardado de la persona si es más nuevo). */
	public static function element_types( int $post_id ): array {
		if ( $post_id <= 0 || ! class_exists( 'Elementor\\Plugin' ) || empty( \Elementor\Plugin::$instance->documents ) ) {
			return array();
		}
		$documents = \Elementor\Plugin::$instance->documents;
		$document  = method_exists( $documents, 'get_doc_or_auto_save' ) ? $documents->get_doc_or_auto_save( $post_id, get_current_user_id() ) : null;
		$document  = $document ? $document : $documents->get( $post_id );
		$tree      = $document ? $document->get_elements_data() : array();
		$types     = array();
		$walk      = static function ( $nodes ) use ( &$walk, &$types ) {
			foreach ( (array) $nodes as $node ) {
				if ( is_array( $node ) && isset( $node['id'] ) ) {
					$types[ (string) $node['id'] ] = (string) ( $node['widgetType'] ?? $node['elType'] ?? '' );
					$walk( $node['elements'] ?? array() );
				}
			}
		};
		$walk( is_array( $tree ) ? $tree : array() );
		return $types;
	}

	/* ------------------------------------------------------------------ respuestas que dicen qué hacer */

	public static function explain_error( \WP_Error $error ): \WP_Error {
		$message = $error->get_error_message();
		$better  = self::explain_text( $message );
		return $better === $message ? $error : new \WP_Error( $error->get_error_code(), $better, $error->get_error_data() );
	}

	public static function explain_list( array $warnings ): array {
		return array_map(
			static function ( $w ) {
				return is_string( $w ) ? self::explain_text( $w ) : $w;
			},
			$warnings
		);
	}

	/** El texto del núcleo con la pista que le falta (una vez cada una). */
	public static function explain_text( string $text ): string {
		$hints = array();
		if ( preg_match( '/Property "link" on "[^"]*" could not be resolved|was saved without "link\./', $text ) ) {
			$hints[] = self::HINT_LINK_SHAPE;
		}
		if ( preg_match( '/Property "link" is not supported on element type/', $text ) ) {
			$hints[] = self::HINT_LINK_WRAP;
		}
		if ( preg_match( '/"e-image"[^.]*\bimage: invalid_value|Property "image" on "e-image" could not be resolved/', $text ) ) {
			$hints[] = self::HINT_IMAGE;
		}
		foreach ( $hints as $hint ) {
			if ( false === strpos( $text, $hint ) ) {
				$text = rtrim( $text ) . ' ' . $hint;
			}
		}
		return $text;
	}
}
