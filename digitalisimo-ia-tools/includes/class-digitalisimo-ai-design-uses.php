<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-digitalisimo-ai-change-tool.php';

/**
 * Quién usa algo del diseño: la ÚNICA cuenta de usos de las tarjetas (docs/ASSISTANT.md, «El diseño general»). Un color o una
 * tipografía global, una fuente subida, un conjunto de íconos, una variable, una clase o un widget global se buscan en todos los
 * lugares donde se pueden usar, y cada lugar vale para todos: agregar uno aquí lo agrega para todo lo que se puede quitar.
 *
 * - Piezas (`_elementor_data`), ajustes de cada página (`_elementor_page_settings`), código propio (`_elementor_code`) y el
 *   contenido de WordPress, que trae también el CSS adicional del tema.
 * - Los menús (a dónde lleva cada opción) y los widgets puestos en una barra lateral.
 * - El diseño general (el kit): lo que sigue a un global, sus letras y su CSS. No es una página: se dice aparte.
 * - Variables, clases y estilos de fábrica del editor nuevo. Lo que está dentro de una variable o de una clase se usa también donde
 *   se usa ella: se sigue la cadena. Su CSS propio va en base64 y se lee descifrado.
 *
 * La consulta sólo aparta candidatos; lo que cuenta lo decide PHP sobre el texto ya descifrado. Con una sola cosa, lo que la nombra
 * con todas sus letras (`sure`) se cuenta sin leer la página, que puede pesar mucho. Varias cosas se cuentan en una sola pasada. Al llegar al tope se deja de contar, y se dice. Nunca se afirma que nadie lo usa: se dice que no se encontró.
 */
final class Digitalisimo_AI_Design_Uses {
	const METAS = array( '_elementor_data', '_elementor_page_settings', '_elementor_code', '_menu_item_url' );
	/** Hasta aquí se revisan filas de cada fuente, y de cuántas en cuántas. */
	const MAX   = 4000;
	const BATCH = 60;
	/** Lo que pesa más que esto no viene en la tanda: se lee solo, después. Así una tanda nunca pasa de unos 12 MB. */
	const HEAVY = 200000;
	const NONE  = array( 'count' => 0, 'names' => array(), 'by' => array(), 'kit' => array(), 'capped' => 0 );
	const REPO  = 'Elementor\\Modules\\GlobalClasses\\Global_Classes_Repository';
	const TAGS  = 'Elementor\\Modules\\DefaultStyles\\Default_Styles_Repository';

	/** Una sola cosa: `color`, `typography`, `font`, `icons`, `variable`, `class`, `global` o `template`. */
	public static function one( $kind, $id, array $more = array() ) {
		return self::of( array( array( 'kind' => $kind, 'id' => (string) $id ) + $more ) )[0];
	}

	/**
	 * @param array[] $things Cada una con `kind`, `id` (el nombre, en una fuente o un conjunto) y, si va, `label` (una variable o una
	 *                        clase) o `prefix` (íconos).
	 * @param array   $opt    `pending`: también lo que alguien puso y no ha publicado (los autoguardados, por su página). `but`: sin
	 *                        contar esa página.
	 * @return array[] Con las mismas claves: `count` y `names` (páginas y plantillas), `by` (clases, variables, códigos… en llano),
	 *                 `kit` (los ajustes del diseño general) y `capped` (0, o en cuántas se dejó de contar).
	 */
	public static function of( array $things, array $opt = array() ) {
		$out  = array_fill_keys( array_keys( $things ), self::NONE );
		$find = array_map( array( __CLASS__, 'signs' ), $things );
		$kit  = self::kit_id();
		self::in_new_editor( $things, $find, $out, $kit );
		foreach ( self::kit_texts( $kit ) as $row ) {
			foreach ( self::hits( $row[1], $find ) as $key ) {
				$out[ $key ]['kit'][] = $row[0];
			}
		}
		$seen   = array();
		$capped = self::everywhere(
			$find,
			$kit,
			! empty( $opt['pending'] ),
			function ( $row, array $keys, $by = '' ) use ( &$out, &$seen, $opt ) {
				$id   = (int) ( $row->ID ?? 0 );
				$type = (string) ( $row->post_type ?? '' );
				if ( $id && $id === (int) ( $opt['but'] ?? 0 ) ) {
					return;
				}
				if ( '' !== $by ) {
					foreach ( $keys as $key ) {
						$out[ $key ]['by'] = array_values( array_unique( array_merge( $out[ $key ]['by'], array( $by ) ) ) );
					}
					return;
				}
				$title = '' !== trim( (string) $row->post_title ) ? self::clip( (string) $row->post_title, 50 ) : 'sin título';
				foreach ( $keys as $key ) {
					if ( isset( $seen[ $key ][ $id ] ) ) {
						continue;
					}
					$seen[ $key ][ $id ] = true;
					if ( 'elementor_snippet' === $type || 'custom_css' === $type ) {
						$out[ $key ]['by'][] = 'custom_css' === $type ? 'el CSS adicional de tu tema' : 'el código propio «' . $title . '»';
						continue;
					}
					++$out[ $key ]['count'];
					if ( count( $out[ $key ]['names'] ) < 3 ) {
						$out[ $key ]['names'][] = $title;
					}
				}
			}
		);
		foreach ( $capped ? array_keys( $out ) : array() as $key ) {
			$out[ $key ]['capped'] = $capped;
		}
		return $out;
	}

	/**
	 * Cada lugar donde sale una sola cosa, uno por uno, con lo guardado ahí: para quien además de contar tiene que decir qué pasa en
	 * cada uno (Digitalisimo_AI_Template_Uses). También lo que alguien no ha publicado.
	 *
	 * @param callable $found Recibe la entrada (o null), el texto guardado, de quién es el autoguardado (0 si está publicado) y cómo se
	 *                        dice el lugar si no es una entrada («el menú «Principal»»).
	 * @return int 0, o en cuántas filas se dejó de buscar.
	 */
	public static function each( array $thing, callable $found ) {
		return self::everywhere( array( self::signs( $thing ) ), self::kit_id(), true, function ( $row, array $keys, $by = '', $text = '', $who = 0 ) use ( $found ) { $found( $row, $text, $who, $by ); } );
	}

	/** Todos los lugares, los mismos para cualquier cosa. */
	private static function everywhere( array $find, $kit, $pending, callable $found ) {
		$capped = 0;
		foreach ( array( 'metas', 'posts' ) as $source ) {
			$capped = max( $capped, self::scan( $source, $find, $kit, $pending, function ( $row, array $keys ) use ( $found ) {
				$who  = 0;
				$text = (string) $row->texto;
				if ( 'revision' === (string) $row->post_type ) {
					$auto = get_post( (int) $row->ID );
					$who  = (int) ( $auto->post_author ?? 0 );
					$row  = false !== strpos( (string) $row->post_name, '-autosave' ) ? get_post( (int) $row->post_parent ) : null; // Una versión del historial no cuenta.
					if ( ! $row || in_array( (string) $row->post_status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
						return;
					}
					// Ni uno más viejo que la página, salvo que siga pendiente sobre el diseño que ella tiene (ver hidden_pending()).
					if ( $auto && (string) ( $auto->post_modified_gmt ?? '' ) < (string) ( $row->post_modified_gmt ?? '' ) && ( '' === Digitalisimo_AI_Change_Tool::base_of( $auto->ID ) || Digitalisimo_AI_Change_Tool::is_outdated( $auto->ID, $row->ID ) ) ) {
						return;
					}
				}
				$found( $row, $keys, 'nav_menu_item' === (string) $row->post_type ? self::menu_of( (int) $row->ID ) : '', $text, $who );
			} ) );
		}
		foreach ( self::sidebar_texts() as $text ) {
			$keys = self::hits( $text, $find );
			if ( $keys ) {
				$found( null, $keys, 'una barra lateral o el pie del tema', $text, 0 );
			}
		}
		return $capped;
	}

	private static function menu_of( $item ) {
		$names = function_exists( 'wp_get_object_terms' ) ? wp_get_object_terms( $item, 'nav_menu', array( 'fields' => 'names' ) ) : array();
		return is_array( $names ) && $names ? 'el menú «' . self::clip( (string) reset( $names ), 40 ) . '»' : 'un menú';
	}

	/** Lo guardado en cada widget que está puesto en una barra lateral. @return string[] */
	private static function sidebar_texts() {
		$out  = array();
		$bars = function_exists( 'wp_get_sidebars_widgets' ) ? (array) wp_get_sidebars_widgets() : array();
		unset( $bars['wp_inactive_widgets'] );
		foreach ( $bars as $widgets ) {
			foreach ( is_array( $widgets ) ? $widgets : array() as $name ) {
				$one = preg_match( '/^(.+)-(\d+)$/', (string) $name, $m ) ? ( (array) get_option( 'widget_' . $m[1], array() ) )[ (int) $m[2] ] ?? null : null;
				if ( is_array( $one ) ) {
					$out[] = (string) wp_json_encode( array( 'widget' => $m[1] ) + $one );
				}
			}
		}
		return $out;
	}

	/** ¿Lo usa algo? */
	public static function used( array $uses ) {
		return $uses['count'] || $uses['by'] || $uses['kit'];
	}

	/** «lo usan el diseño general de todo tu sitio (Fondo de Botones), la clase «boton» y dos páginas o plantillas («Inicio» y «Blog»)». */
	public static function words( array $uses, $it = 'lo' ) {
		$cap = $uses['capped'] ? ' (dejé de contar en ' . number_format( $uses['capped'] ) . ': puede haber más)' : '';
		if ( ! self::used( $uses ) ) {
			return 'no encontré ninguna página que ' . $it . ' use' . $cap;
		}
		$parts = array();
		if ( $uses['kit'] ) {
			$keys    = array_values( array_unique( $uses['kit'] ) );
			$names   = array_slice( $keys, 0, 4 );
			$names   = class_exists( 'Digitalisimo_AI_Builder_Design' ) ? Digitalisimo_AI_Builder_Design::kit_labels( $names ) : $names;
			$parts[] = 'el diseño general de todo tu sitio (' . self::join( array_merge( $names, count( $keys ) > 4 ? array( ( count( $keys ) - 4 ) . ' ajustes más' ) : array() ) ) . ')';
		}
		$parts = array_merge( $parts, array_slice( $uses['by'], 0, 5 ), count( $uses['by'] ) > 5 ? array( ( count( $uses['by'] ) - 5 ) . ' estilos o códigos más' ) : array() );
		if ( $uses['count'] ) {
			$names   = array_map( function ( $n ) { return '«' . $n . '»'; }, $uses['names'] );
			$parts[] = Digitalisimo_AI_Change_Tool::count_words( $uses['count'], 'página o plantilla', 'páginas o plantillas' ) . ' (' . ( $uses['count'] > count( $names ) ? implode( ', ', $names ) . '…' : self::join( $names ) ) . ')';
		}
		return $it . ( 1 === count( $parts ) && $uses['count'] < 2 ? ' usa ' : ' usan ' ) . self::join( $parts ) . $cap;
	}

	/* ------------------------------------------------------------------ */
	/* Cómo se reconoce cada cosa.                                          */
	/* ------------------------------------------------------------------ */

	/** Las señas de una cosa: `tokens` (referencias exactas), `regex` (sobre el texto descifrado), `font` (sólo donde se dice una letra) `like` (para apartar candidatos) y `sure` (si está así en la base, lo usa). */
	private static function signs( array $thing ) {
		$id   = (string) $thing['id'];
		$out  = array( 'tokens' => array(), 'regex' => array(), 'font' => array(), 'like' => array(), 'sure' => array() );
		$safe = preg_match( '/^[A-Za-z0-9_-]{1,80}$/', $id );
		switch ( $thing['kind'] ) {
			case 'color':
			case 'typography':
				$color = 'color' === $thing['kind'];
				if ( $safe ) {
					$out['tokens'][] = $thing['kind'] . ':' . $id;
					$out['sure'][]   = ( $color ? 'colors?id=' : 'typography?id=' ) . $id . '"';
					$out['like']     = array( ( $color ? 'colors?id=' : 'typography?id=' ) . $id, '--e-global-' . $thing['kind'] . '-' . $id );
				}
				break;
			case 'variable':
			case 'class':
				if ( $safe ) {
					self::carry( $out, $thing['kind'], $id, (string) ( $thing['label'] ?? '' ) );
				}
				break;
			case 'font':
				if ( '' !== trim( $id ) ) {
					// El nombre entero: al principio de su valor, tras una coma, comillas o paréntesis, o después del tamaño, el renglón o una
					// palabra de `font:` (`font: 700 32px/normal Sans`). «Sans» no es «Open Sans» ni «Sans Pro». Ante la duda, cuenta: es peor
					// decir que nadie la usa. Ver font_values().
					$name           = (string) preg_replace( '/\s+/u', '\s+', preg_quote( $id, '#' ) );
					$out['font'][]  = '#(?:^|[,:=("\')\[|`]|(?<![\w-])(?:[\d.]+(?:[a-z][\w./%-]*|%)|/\s*[^\s,;"\'()]+|' . self::FONT_WORDS . ')(?=\s))\s*' . $name . '\s*(?=$|[,:;)"\'!|\]}`<>&]|(?<=\s)[\w-]+\s*[=>])#imu';
					$out['sure']    = array( 'font_family":' . wp_json_encode( $id ), 'font_family";s:' . strlen( $id ) . ':"' . $id . '"' );
					// El nombre pudo quedar escrito de muchos modos (`Marca%20Uno`, con dos espacios, con un comentario en medio, con entidades):
					// se aparta por su palabra más larga, y lo exacto lo decide PHP.
					preg_match_all( '/[A-Za-z0-9]{3,}/', $id, $runs );
					usort( $runs[0], function ( $a, $b ) { return strlen( $b ) - strlen( $a ); } );
					$out['like']    = $runs[0] ? array( $runs[0][0] ) : array_values( array_unique( array( $id, trim( (string) wp_json_encode( $id ), '"' ), str_replace( '&', '&amp;', $id ), rawurlencode( $id ) ) ) );
				}
				break;
			case 'icons':
				$out['regex'][] = '#["\']?library["\']?\s*:\s*["\']' . preg_quote( $id, '#' ) . '["\']#i';
				$out['like'][]  = $id;
				$out['sure'][]  = '"library":' . wp_json_encode( $id );
				$prefix         = (string) ( $thing['prefix'] ?? '' );
				$icons          = array_filter( array_map( 'trim', explode( ',', implode( ',', array_filter( (array) ( $thing['names'] ?? array() ), 'is_string' ) ) ) ), 'strlen' );
				if ( '' !== $prefix && $icons ) {
					// «icon-» lo usa medio mundo: cuenta sólo si es un ícono de este conjunto.
					$out['icons']  = array( '#class\s*=\s*["\']([^"\'>]*)#i', $prefix, array_flip( $icons ) );
					$out['like'][] = $prefix;
				} elseif ( '' !== $prefix ) {
					$out['regex'][] = '#class\s*=\s*["\'](?:[^"\'>]*\s)?' . preg_quote( $prefix, '#' ) . '[A-Za-z0-9_-]#';
					$out['like'][]  = $prefix;
				}
				break;
			case 'global':
				$out['regex'][] = '#["\']templateID["\']\s*:\s*["\']?' . (int) $id . '(?!\d)|\[elementor-template\b[^\]]*\bid\s*=\s*["\']?' . (int) $id . '(?!\d)#';
				$out['sure']    = array( '"templateID":' . (int) $id . ',', '"templateID":' . (int) $id . '}', '"templateID":"' . (int) $id . '"' );
				$out['like']    = array( '"templateID":' . (int) $id, '"templateID":"' . (int) $id . '"', '[elementor-template' );
				break;
			case 'template':
				// Una plantilla o una ventana emergente: qué ajuste la lleva depende de cada pieza.
				$out['like'] = Digitalisimo_AI_Template_Uses::likes( (int) $id );
				$out['test'] = function ( $raw ) use ( $id ) { return null !== Digitalisimo_AI_Template_Uses::how( $raw, (int) $id ); };
		}
		if ( in_array( $thing['kind'], array( 'color', 'typography', 'variable', 'font' ), true ) ) {
			$out['like'][] = '"raw":"'; // El CSS propio de una pieza del editor nuevo, en base64: se aparta y se lee descifrado.
		}
		return $out;
	}

	/** Las señas de una variable o de una clase: su id entre comillas y, por su nombre, `var(--nombre)` o class="nombre". */
	private static function carry( array &$signs, $kind, $id, $label ) {
		$signs['tokens'][] = 'id:' . $id;
		$signs['like'][]   = '"' . $id . '"';
		$signs['sure'][]   = '"' . $id . '"';
		if ( preg_match( '/^[A-Za-z0-9_-]{1,80}$/', $label ) ) {
			if ( 'variable' === $kind ) {
				$signs['tokens'][] = 'var:' . $label;
				$signs['like'][]   = '--' . $label;
			} else {
				$signs['regex'][] = '#class\s*=\s*["\'](?:[^"\'>]*\s)?' . preg_quote( $label, '#' ) . '(?=[\s"\'])#';
				$signs['like'][]  = $label;
			}
		}
	}

	/** Un texto guardado, listo para leerse: ajustes serializados, CSS en base64, escapes de JSON y entidades. */
	private static function plain( $raw ) {
		if ( ! is_string( $raw ) ) {
			$raw = (string) wp_json_encode( $raw );
		} elseif ( preg_match( '/^a:\d+:\{/', $raw ) ) {
			$set = @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP
			$raw = is_array( $set ) ? (string) wp_json_encode( $set ) : $raw;
		}
		if ( false !== strpos( $raw, '"raw"' ) ) {
			$raw = (string) preg_replace_callback( '#"raw"\s*:\s*"([A-Za-z0-9+/=\\\\]+)"#', function ( $m ) {
				$css = base64_decode( str_replace( '\\', '', $m[1] ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				return '"raw":' . ( false === $css ? '""' : (string) wp_json_encode( $css ) );
			}, $raw );
		}
		if ( false !== strpos( $raw, '\u' ) ) {
			$raw = (string) preg_replace_callback( '#(?:\\\\u[0-9a-f]{4})+#i', function ( $m ) {
				$text = json_decode( '"' . $m[0] . '"' );
				return is_string( $text ) ? $text : ' ';
			}, $raw );
		}
		if ( preg_match( '#\\\\(?=[0-9a-f]{2})#i', $raw ) ) {
			// Así escriben algunos programas una letra con acento en el CSS: `\d1 and\fa`.
			$raw = (string) preg_replace_callback( '#\\\\{1,2}([0-9a-f]{2,6}) ?#i', function ( $m ) { return function_exists( 'mb_chr' ) ? ( mb_chr( hexdec( $m[1] ), 'UTF-8' ) ?: $m[0] ) : $m[0]; }, $raw );
		}
		$raw = strtr( $raw, array( '\\n' => ' ', '\\t' => ' ', '\\r' => ' ', '\\' => '' ) );
		return false !== strpos( $raw, '&' ) ? str_replace( array( '&quot;', '&#34;', '&#034;', '&#039;', '&#39;', '&apos;', '&amp;', '&#038;' ), array( '"', '"', '"', "'", "'", "'", '&', '&' ), $raw ) : $raw;
	}

	/** Lo que puede ir antes del nombre en `font:`, además de las medidas. */
	const FONT_WORDS = '(?:normal|italic|oblique|bold(?:er)?|lighter|small-caps|(?:(?:ultra|extra|semi)-)?(?:condensed|expanded)|(?:x{1,3}-)?(?:small|large)(?:er|r)?|medium)';
	/** Dónde se dice una letra: una clave o propiedad que hable de ellas, una variable de CSS, `<font face=` o `.css("font-family", …)`. */
	const FONT_KEYS  = '#(?:(?:font|famil(?:y|ia)|typeface|tipograf)[\w-]*["\']?\s*[:=]|--[\w-]+\s*:|<font\b[^>]*?\bface\s*=|font-?family["\']\s*,)#i';

	/**
	 * Lo que ese texto dice de letras: el valor de cada clave o propiedad que hable de ellas (`typography_font_family`,
	 * `font-family`, `font`), hasta donde acaba. El nombre de una fuente suelto en un párrafo no es usarla. Se lee tal cual y además
	 * sin los comentarios del CSS, con sus entidades y con lo que venga codificado como dirección (`Marca%20Uno%3Aregular`).
	 */
	private static function font_values( $text ) {
		$out   = array();
		$forms = array( $text );
		if ( false !== strpos( $text, '/*' ) ) {
			$forms[] = (string) preg_replace( '#/\*.*?\*/#s', ' ', $text );
		}
		if ( false !== strpos( $text, '&' ) ) {
			$forms[] = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		foreach ( $forms as $form ) {
			if ( ! preg_match_all( self::FONT_KEYS, $form, $m, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			foreach ( $m[0] as $one ) {
				$bit = substr( $form, $one[1] + strlen( $one[0] ), 1000 );
				$bit = substr( $bit, 0, strcspn( $bit, ';}' ) );
				// En JSON acaba en la clave siguiente; `$$type` y `value` son del mismo dato.
				$bit         = (string) preg_split( '#["\'\]],\s*["\'](?!value["\']|\$\$type["\'])[\w$-]+["\']\s*:#', $bit )[0];
				$out[ $bit ] = true;
				$url         = false !== strpos( $bit, '%' ) || false !== strpos( $bit, '+' ) ? urldecode( $bit ) : $bit;
				$out[ $url ] = true;
			}
		}
		$out = implode( "\n", array_map( 'strval', array_keys( $out ) ) );
		return function_exists( 'mb_convert_encoding' ) ? mb_convert_encoding( $out, 'UTF-8', 'UTF-8' ) : $out; // El corte pudo partir una letra.
	}

	/** Cuáles de las cosas buscadas salen en ese texto. @return array Sus claves. */
	private static function hits( $raw, array $find ) {
		// Descifrar cuesta: una referencia sola se lee igual sin hacerlo, salvo que haya CSS en base64.
		$bare   = is_string( $raw ) && false === strpos( $raw, '"raw"' ) && ! array_filter( $find, function ( $signs ) { return $signs['regex'] || $signs['font']; } );
		$text   = $bare ? $raw : self::plain( $raw );
		$tokens = array();
		if ( preg_match_all( '#(color|typography)s?\?id=([A-Za-z0-9_-]+)#', $text, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $one ) {
				$tokens[ $one[1] . ':' . $one[2] ] = true;
			}
		}
		if ( preg_match_all( '#--([A-Za-z0-9_-]+)#', $text, $m ) ) {
			foreach ( array_unique( $m[1] ) as $name ) {
				if ( 0 === strpos( $name, 'e-global-color-' ) ) {
					$tokens[ 'color:' . substr( $name, 15 ) ] = true;
				} elseif ( preg_match( '/^e-global-typography-(.+)-(?:font|line|letter|word|text)-[a-z]+$/', $name, $one ) ) {
					$tokens[ 'typography:' . $one[1] ] = true;
				} else {
					$tokens[ 'var:' . $name ] = true;
				}
			}
		}
		$out   = array();
		$fonts = null;
		foreach ( $find as $key => $signs ) {
			$hit = isset( $signs['test'] ) && call_user_func( $signs['test'], $raw );
			foreach ( $signs['tokens'] as $token ) {
				$hit = $hit || isset( $tokens[ $token ] ) || ( 0 === strpos( $token, 'id:' ) && false !== strpos( $text, '"' . substr( $token, 3 ) . '"' ) );
			}
			foreach ( $hit ? array() : $signs['regex'] as $regex ) {
				$hit = $hit || 1 === preg_match( $regex, $text );
			}
			if ( ! $hit && isset( $signs['icons'] ) && preg_match_all( $signs['icons'][0], $text, $m ) ) {
				foreach ( preg_split( '/\s+/', implode( ' ', array_unique( $m[1] ) ) ) as $class ) {
					$hit = $hit || ( 0 === strpos( $class, $signs['icons'][1] ) && isset( $signs['icons'][2][ substr( $class, strlen( $signs['icons'][1] ) ) ] ) );
				}
			}
			foreach ( $hit ? array() : $signs['font'] as $regex ) {
				$fonts = null === $fonts ? self::font_values( $text ) : $fonts;
				$hit   = $hit || 1 === preg_match( $regex, $fonts );
			}
			if ( $hit ) {
				$out[] = $key;
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Dónde se busca.                                                      */
	/* ------------------------------------------------------------------ */

	private static function kit_id() {
		$plugin = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance : null;
		return $plugin && isset( $plugin->kits_manager ) ? (int) $plugin->kits_manager->get_active_id() : 0;
	}

	/** El diseño general, ajuste por ajuste (y lo que sigue a un global, uno por uno): [ clave, texto ]. */
	private static function kit_texts( $kit ) {
		$set = $kit ? get_post_meta( $kit, '_elementor_page_settings', true ) : array();
		$out = array();
		foreach ( is_array( $set ) ? $set : array() as $key => $value ) {
			foreach ( '__globals__' === $key && is_array( $value ) ? $value : array( $key => $value ) as $name => $one ) {
				$out[] = array( (string) $name, (string) wp_json_encode( array( (string) $name => $one ) ) );
			}
		}
		return $out;
	}

	/** Las variables, las clases y los estilos de fábrica que lo llevan; y desde ahí, sus señas cuentan como las de la cosa. */
	private static function in_new_editor( array $things, array &$find, array &$out, $kit ) {
		$data = $kit ? get_post_meta( $kit, '_elementor_global_variables', true ) : '';
		$data = is_string( $data ) ? json_decode( $data, true ) : $data;
		$rows = array();
		foreach ( (array) ( $data['data'] ?? array() ) as $id => $item ) {
			if ( ! is_array( $item ) || ! empty( $item['deleted'] ) || ! empty( $item['deleted_at'] ) ) {
				continue;
			}
			$value  = (string) wp_json_encode( $item['value'] ?? '' );
			$rows[] = array( 'variable', (string) $id, (string) ( $item['label'] ?? '' ), false !== strpos( (string) ( $item['type'] ?? '' ), 'font' ) ? 'font-family: ' . $value : $value );
		}
		foreach ( array( 'class' => self::REPO, 'tag' => self::TAGS ) as $kind => $class ) {
			try {
				$items = class_exists( $class ) ? call_user_func( array( $class, 'make' ) )->all( true ) : array();
				$items = 'class' === $kind && is_object( $items ) ? $items->get_items()->all() : $items;
			} catch ( \Throwable $e ) {
				$items = array();
			}
			foreach ( is_array( $items ) ? $items : array() as $id => $item ) {
				$body   = is_array( $item ) ? array_diff_key( $item, array( 'id' => 1, 'label' => 1 ) ) : $item; // Su propio nombre no es un uso.
				$rows[] = array( $kind, (string) $id, 'class' === $kind ? (string) ( $item['label'] ?? $id ) : (string) $id, (string) wp_json_encode( $body ) );
			}
		}
		$says = array( 'variable' => 'la variable «%s»', 'class' => 'la clase «%s»', 'tag' => 'el estilo de fábrica de «%s»' );
		foreach ( $rows as $row ) {
			foreach ( self::hits( $row[3], $find ) as $key ) {
				if ( $row[0] === $things[ $key ]['kind'] && $row[1] === (string) $things[ $key ]['id'] ) {
					continue;
				}
				$out[ $key ]['by'][] = sprintf( $says[ $row[0] ], self::clip( $row[2], 40 ) );
				if ( 'tag' !== $row[0] ) {
					self::carry( $find[ $key ], $row[0], $row[1], $row[2] );
				}
			}
		}
	}

	/** Las filas que podrían llevarlo, de tanda en tanda. @return int 0, o el tope donde se dejó de contar. */
	private static function scan( $source, array $find, $kit, $pending, callable $found ) {
		$db = $GLOBALS['wpdb'] ?? null;
		if ( ! is_object( $db ) || ! method_exists( $db, 'get_results' ) || ! method_exists( $db, 'esc_like' ) ) {
			return 0;
		}
		$like = array_values( array_unique( array_merge( array(), ...array_values( array_column( $find, 'like' ) ) ) ) );
		if ( count( $like ) > 40 ) {
			// Muchas a la vez: se aparta por lo que tienen en común, y lo exacto lo decide hits().
			$like = array_values( array_unique( array_map( function ( $one ) { return (string) preg_replace( '/^(colors\?id=|typography\?id=|--e-global-(?:color|typography)-).*$/s', '$1', $one ); }, $like ) ) );
		}
		if ( ! $like ) {
			return 0;
		}
		$sure  = 1 === count( $find ) ? array_values( array_unique( current( $find )['sure'] ) ) : array();
		$key   = key( $find );
		$metas = 'metas' === $source;
		$text  = $metas ? 'm.meta_value' : 'p.post_content';
		$row   = $metas ? 'm.meta_id' : 'p.ID';
		$any   = function ( array $list ) use ( $text ) { return '( ' . implode( ' OR ', array_fill( 0, count( $list ), "{$text} LIKE %s" ) ) . ' )'; };
		$sql   = "SELECT {$row} AS fila, %%s AS texto, p.ID, p.post_title, p.post_type, p.post_name, p.post_parent, p.post_status FROM " . ( $metas ? "{$db->postmeta} m INNER JOIN {$db->posts} p ON p.ID = m.post_id" : "{$db->posts} p" )
			. " WHERE {$row} > %d AND p.ID <> %d AND p.post_status NOT IN ( 'trash', 'auto-draft'" . ( $pending ? '' : ", 'inherit'" ) . " ) AND p.post_type NOT IN ( 'attachment', 'digitalisimo_ai_chat'" . ( $pending && $metas ? '' : ", 'revision'" ) . ' )'
			. ( $metas ? ' AND m.meta_key IN ( ' . implode( ', ', array_fill( 0, count( self::METAS ), '%s' ) ) . ' )' : '' )
			. ' AND %%s' . " ORDER BY {$row} ASC LIMIT %d";
		$wild  = function ( array $list ) use ( $db ) { return array_map( function ( $one ) use ( $db ) { return '%' . $db->esc_like( $one ) . '%'; }, $list ); };
		$heavy = (int) apply_filters( 'digitalisimo_ai_design_uses_heavy', self::HEAVY );
		$alone = 'SELECT ' . $text . ' AS texto FROM ' . ( $metas ? "{$db->postmeta} m" : "{$db->posts} p" ) . " WHERE {$row} = %d";
		$runs  = array( array( "CASE WHEN LENGTH( {$text} ) <= {$heavy} THEN {$text} ELSE NULL END", $any( $like ) . ( $sure ? ' AND NOT ' . $any( $sure ) : '' ), array_merge( $wild( $like ), $wild( $sure ) ), self::BATCH, false ) );
		if ( $sure ) {
			array_unshift( $runs, array( "''", $any( $sure ), $wild( $sure ), 1000, true ) );
		}
		$max   = (int) apply_filters( 'digitalisimo_ai_design_uses_max', self::MAX );
		$total = 0;
		foreach ( $runs as $run ) {
			list( $column, $where, $args, $batch, $certain ) = $run;
			$last = 0;
			do {
				$rows = (array) $db->get_results( $db->prepare( str_replace( array( '%%s AS texto', 'AND %%s' ), array( $column . ' AS texto', 'AND ' . $where ), $sql ), array_merge( array( $last, (int) $kit ), $metas ? self::METAS : array(), $args, array( $batch ) ) ) ); // phpcs:ignore WordPress.DB
				foreach ( $rows as $one ) {
					$last = (int) $one->fila;
					if ( ++$total > $max ) {
						return $max;
					}
					if ( null === $one->texto ) {
						$big        = (array) $db->get_results( $db->prepare( $alone, $last ) ); // phpcs:ignore WordPress.DB
						$one->texto = (string) ( $big[0]->texto ?? '' );
						unset( $big );
					}
					$keys = $certain ? array( $key ) : self::hits( (string) $one->texto, $find );
					if ( $keys ) {
						$found( $one, $keys );
					}
					$one->texto = ''; // Ya se leyó: no se guarda hasta el final de la tanda.
				}
			} while ( count( $rows ) === $batch );
		}
		return 0;
	}

	private static function clip( $text, $max ) {
		return Digitalisimo_AI_Assistant_Tools::clip( $text, $max );
	}

	private static function join( array $items ) {
		return Digitalisimo_AI_Change_Tool::join( $items );
	}
}
