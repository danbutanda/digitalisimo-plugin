<?php
defined( 'ABSPATH' ) || exit;

/**
 * Encuentra en un documento del constructor las secciones armadas con tarjetas de publicaciones escritas a mano (un
 * título y, debajo, varias tarjetas con su foto, su título y su enlace), para que `digitalisimo-ia/dynamic-list` (action
 * convert) las cambie por listados que se actualizan solos. Sólo lee el árbol: no guarda nada.
 *
 * Regla de fondo: **sólo se quita lo que se entiende**. Convertir borra elementos de una página publicada, así que ante
 * la duda una sección se deja como está y se dice por qué (`$rejected`).
 *
 * - Una **tarjeta** es un contenedor que SÓLO lleva piezas de una lista cerrada (HEADINGS, IMAGES, BOXES, TEXTS, BUTTONS
 *   y SEPARATORS: foto, título, texto, botón, separador), con una foto como mucho, un título y todos sus enlaces a UNA
 *   misma publicación del sitio de un tipo con listado (`$resolve`). Cualquier otra pieza dentro (un formulario, un
 *   video, un código corto, un mapa, un widget global, un componente…) hace que no sea una tarjeta. Tampoco lo es la que
 *   tiene ajustes propios que se perderían (ancla, ocultar por dispositivo).
 * - Un **bloque** son dos tarjetas o más, hermanas e iguales entre sí (las mismas piezas: un cartel con botón al lado
 *   de tres notas no es «otra tarjeta»), con sus publicaciones del mismo tipo. Va en un contenedor que no lleva otra
 *   cosa (se cambia el contenedor; quien lo cambia le pasa al listado su ancho, su ancla, su fondo y su visibilidad) o
 *   como tramo seguido de hermanas, una debajo de otra (se cambia el tramo: el título, los botones y lo demás se
 *   quedan). Entre tarjetas sólo puede haber separadores: cualquier otra cosa en medio, o al lado en la misma fila,
 *   deja la sección sin tocar.
 * - Varias filas seguidas de una rejilla son un solo bloque si ninguna tiene ajustes propios (ancla, fondo, ocultar);
 *   dos contenedores seguidos que se ocultan cada uno en una pantalla son la misma sección hecha dos veces (`hidden`),
 *   y cada uno es su bloque; cualquier otra mezcla se deja.
 * - De cada bloque se lee su acomodo, para que el listado se vea igual: cuántas tarjetas van por fila (`columns`), si
 *   tienen marco (`framed`), el tamaño de su título (`title_px`) y su foto (`image_id`).
 * - `parts` es siempre un tramo seguido de hermanos con id único en el documento, así deshacer deja el orden exacto.
 */
final class Digitalisimo_AI_Fixed_Cards {
	const HEADINGS   = array( 'heading', 'e-heading' );
	const IMAGES     = array( 'image', 'e-image' );
	/** Un widget que ya trae foto y título. */
	const BOXES      = array( 'image-box' );
	const TEXTS      = array( 'text-editor', 'e-paragraph' );
	const BUTTONS    = array( 'button', 'e-button' );
	/** Lo único que puede ir entre tarjetas (o dentro de una) sin ser contenido. */
	const SEPARATORS = array( 'spacer', 'divider', 'e-divider' );
	/** Los contenedores del constructor (clásicos y atómicos). */
	const HOLDERS    = array( 'container', 'section', 'column', 'e-flexbox', 'e-div-block' );
	/** Ajustes de un contenedor que se perderían al quitarlo si nadie los pasa al listado. */
	const HIDE_KEYS  = array( 'hide_desktop', 'hide_laptop', 'hide_tablet', 'hide_tablet_extra', 'hide_mobile', 'hide_mobile_extra', 'hide_widescreen' );
	/** Cómo se dice lo que impide tocar una sección. */
	const WORDS      = array( 'heading' => 'un título', 'e-heading' => 'un título', 'text-editor' => 'un texto', 'e-paragraph' => 'un texto', 'button' => 'un botón', 'e-button' => 'un botón', 'image' => 'una imagen', 'e-image' => 'una imagen', 'image-box' => 'una imagen con texto', 'container' => 'otro bloque', 'section' => 'otro bloque', 'column' => 'otro bloque', 'e-flexbox' => 'otro bloque', 'e-div-block' => 'otro bloque', 'form' => 'un formulario', 'video' => 'un video', 'shortcode' => 'un código corto', 'html' => 'un código', 'google_maps' => 'un mapa', 'icon-list' => 'una lista', 'testimonial' => 'un testimonio', 'image-carousel' => 'un carrusel', 'social-icons' => 'los íconos de redes', 'countdown' => 'un contador', 'global' => 'un elemento global', 'e-component' => 'un componente', 'template' => 'una plantilla', 'icon-box' => 'una caja con ícono', 'call-to-action' => 'un llamado a la acción', 'nav-menu' => 'un menú', 'spacer' => 'un espacio con ajustes propios', 'divider' => 'un separador con texto o ajustes propios', 'e-divider' => 'un separador con texto o ajustes propios', 'iframe' => 'algo incrustado de otro sitio (un video, un mapa…)', 'audio' => 'un audio', 'table' => 'una tabla', 'img' => 'otra imagen dentro del texto', 'nested-tabs' => 'unas pestañas', 'tabs' => 'unas pestañas', 'e-tabs' => 'unas pestañas', 'nested-accordion' => 'un acordeón', 'accordion' => 'un acordeón', 'toggle' => 'un acordeón', 'nested-carousel' => 'un carrusel', 'e-carousel' => 'un carrusel' );
	/**
	 * Lista blanca de ajustes. Un contenedor que se quita o se junta con otro sólo puede llevar ajustes que acomodan lo
	 * de dentro o le dan tamaño y espacio (LAYOUT); el de una tarjeta, además, su marco (FRAME). Un widget de una tarjeta,
	 * su contenido (CONTENT) y su aspecto (STYLE). Cualquier otro ajuste con valor es algo que la lista no llevaría: la
	 * sección no se toca.
	 */
	const LAYOUT     = '/^(content_width|boxed_width|width|min_height|height|custom_height|flex_|container_type|grid_|gap|structure|layout|column_gap|columns_gap|content_position|align|text_align|overflow|html_tag|_title|_column_size|_inline_size|padding|margin|space_between_widgets|stretch_section|presetTitle|presetIcon)/';
	const FRAME      = '/^(background_|border_|box_shadow_|z_index$)/';
	const CONTENT    = array( 'title', 'editor', 'text', 'description_text', 'title_text', 'paragraph', 'image', 'link', 'link_to', 'header_size', 'title_size', 'tag', 'view', 'button_type', 'selected_icon', 'icon', 'icon_align', 'drop_cap', 'text_columns', 'look', 'style', 'weight', 'classes', 'caption_source', 'caption', 'image_size', 'image_custom_dimension', 'thumbnail_size' );
	const STYLE      = '/(color|typography|border|shadow|padding|margin|radius|opacity|filter|hover|transition|stroke|blend|space|gap|size|width|height|align|position|object|indent|z_index)/i';
	/** Propiedades de estilo de un contenedor atómico que sólo acomodan o dan tamaño y espacio. */
	const ATOMIC_LAYOUT = array( 'display', 'flex-direction', 'flex-wrap', 'gap', 'row-gap', 'column-gap', 'grid-template-columns', 'grid-template-rows', 'grid-auto-flow', 'justify-content', 'justify-items', 'align-items', 'align-content', 'width', 'max-width', 'min-width', 'height', 'min-height', 'padding', 'margin' );
	/** Lo único que puede traer el HTML de un texto de una tarjeta: formato y enlaces. */
	const HTML_TAGS  = array( 'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'span', 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'small', 'sup', 'sub', 'mark', 'div', 'blockquote', 'ul', 'ol', 'li' );
	/** Tope de elementos de un documento que se analizan (uno más grande no se analiza: se dice). */
	const MAX_NODES  = 6000;
	/** Lo que una tarjeta (o una pieza suya) tiene de suyo en la página y un listado no puede llevar por ella. */
	const OWN_PLACE  = 'un ancla o estar ocultas en algún dispositivo';

	/** @var array<int,array> Lo que tiene cada elemento con lo que lleva dentro (por su número de orden). */
	private static $memo = array();
	/** @var callable|null */
	private static $resolve = null;
	/** @var callable|null */
	private static $known = null;
	/** @var array<string,int> Cuántas veces aparece cada id en el documento. */
	private static $ids = array();

	/**
	 * Los bloques de tarjetas fijas, en el orden de la página.
	 *
	 * @param array         $tree     El documento.
	 * @param callable|null $resolve  function ( string $url ): ?array{id:int,type:string}: la publicación del sitio a la
	 *                                que lleva un enlace, si es de un tipo con listado. Sin ella basta con que la tarjeta
	 *                                tenga un enlace (para pruebas de la forma).
	 * @param array         $rejected (sale) Secciones que parecen de tarjetas y no se tocan: `title`, `why` (en llano) y
	 *                                `piece` (el tipo de la pieza que lo impide, si es una).
	 * @param callable|null $known    function ( int $post_id ): string[]: los textos que son de esa publicación (su
	 *                                título, su resumen, sus categorías, su autor), normalizados. Un texto corto de una
	 *                                tarjeta que no es ninguno de ésos es de la persona: la sección no se toca.
	 * @return array<int,array{title:string,parts:string[],cards:int,posts:int[],type:string,image:bool,excerpt:bool,date:bool,extras:string[],layout:string,columns:int,framed:bool,title_px:int,image_id:int,hidden:string}>
	 */
	public static function find( array $tree, $resolve = null, &$rejected = array(), $known = null ) {
		self::$memo    = array();
		self::$ids     = array();
		self::$resolve = is_callable( $resolve ) ? $resolve : null;
		self::$known   = is_callable( $known ) ? $known : null;
		$rejected      = array();
		$count         = 0;
		$tree          = self::number( array_values( array_filter( $tree, 'is_array' ) ), $count );
		if ( $count > self::MAX_NODES ) {
			$rejected[] = array( 'title' => '', 'why' => 'la página es demasiado grande para revisarla entera', 'piece' => '' );
			return array();
		}
		$found = array();
		self::walk( $tree, null, '', $found, $rejected );
		$out = array();
		foreach ( $found as $block ) {
			$row = self::describe( $block, $tree, $why );
			if ( null === $row ) {
				$rejected[] = array( 'title' => $block['title'], 'why' => $why, 'piece' => '' );
				continue;
			}
			$out[] = $row;
		}
		self::$memo = array();
		return $out;
	}

	/** Numera cada elemento (para no recalcular lo mismo) y cuenta los ids. */
	private static function number( array $nodes, &$count ) {
		$out = array();
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$node['__k'] = ++$count;
			$id          = (string) ( $node['id'] ?? '' );
			self::$ids[ $id ] = ( self::$ids[ $id ] ?? 0 ) + 1;
			$node['elements'] = self::number( is_array( $node['elements'] ?? null ) ? $node['elements'] : array(), $count );
			$out[]       = $node;
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Qué es cada elemento.                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Lo que tiene un elemento con todo lo que lleva dentro: fotos, títulos, textos, enlaces, las piezas (en orden) y la
	 * primera pieza que no es de una tarjeta (`foreign`: '' si ninguna).
	 */
	private static function facts( array $node ) {
		$k = (int) ( $node['__k'] ?? 0 );
		if ( $k && isset( self::$memo[ $k ] ) ) {
			return self::$memo[ $k ];
		}
		$el   = (string) ( $node['elType'] ?? '' );
		$type = (string) ( $node['widgetType'] ?? '' );
		$s    = is_array( $node['settings'] ?? null ) ? $node['settings'] : array();
		$out  = array( 'images' => 0, 'titles' => array(), 'texts' => array(), 'notes' => array(), 'links' => array(), 'pieces' => array(), 'foreign' => '', 'own' => '', 'odd' => false );
		$kids = self::children( $node );
		if ( 'widget' === $el ) {
			$known = array_merge( self::HEADINGS, self::IMAGES, self::BOXES, self::TEXTS, self::BUTTONS, self::SEPARATORS );
			if ( ! in_array( $type, $known, true ) || $kids ) {
				// Un widget que no es de una tarjeta, o uno con hijos (pestañas, acordeón, carrusel): su frontera no se cruza.
				$out['foreign'] = '' !== $type ? $type : 'widget';
			} elseif ( in_array( $type, self::SEPARATORS, true ) ) {
				$out['foreign'] = self::is_separator( $node ) ? '' : $type;
			} else {
				$out['pieces'][] = $type;
				$out['own']      = self::widget_own( $node );
			}
			if ( in_array( $type, self::IMAGES, true ) || in_array( $type, self::BOXES, true ) ) {
				$out['images'] = 1;
			}
			$own             = $node;
			$own['elements'] = array();
			$out['texts']    = class_exists( 'Digitalisimo_AI_Dynamic_List' ) ? Digitalisimo_AI_Dynamic_List::texts( $own ) : array();
			if ( in_array( $type, self::HEADINGS, true ) || in_array( $type, self::BOXES, true ) ) {
				$out['titles'] = array_slice( $out['texts'], 0, 1 ) ?: array( '' );
				$out['notes']  = in_array( $type, self::BOXES, true ) ? array_slice( $out['texts'], 1 ) : array();
			} elseif ( in_array( $type, self::TEXTS, true ) ) {
				$out['notes'] = $out['texts'];
				if ( is_string( $s['editor'] ?? null ) && preg_match_all( '#<h[1-6]\b[^>]*>(.*?)</h[1-6]>#is', $s['editor'], $m ) ) {
					$out['titles'] = array_map(
						function ( $t ) {
							return trim( wp_strip_all_tags( $t ) );
						},
						$m[1]
					);
				}
			}
			if ( in_array( $type, self::IMAGES, true ) ) {
				// El pie de foto es texto de la persona (escrito aquí) o de la biblioteca: la lista no lo muestra.
				$source = is_string( $s['caption_source'] ?? null ) ? $s['caption_source'] : '';
				if ( 'custom' === $source && is_string( $s['caption'] ?? null ) && '' !== trim( wp_strip_all_tags( $s['caption'] ) ) ) {
					$out['notes'][] = trim( wp_strip_all_tags( $s['caption'] ) );
				} elseif ( ! in_array( $source, array( '', 'none', 'custom' ), true ) && '' === $out['own'] ) {
					$out['own'] = 'un pie de foto';
				}
			}
			foreach ( self::raw_texts( $s ) as $raw ) {
				$piece = self::html_piece( $raw );
				if ( '' !== $piece && '' === $out['foreign'] ) {
					$out['foreign'] = $piece;
				}
			}
		} elseif ( ! in_array( $el, self::HOLDERS, true ) ) {
			$out['foreign'] = '' !== $el ? $el : 'elemento';
		} else {
			$bg = is_array( $s['background_image'] ?? null ) ? (string) ( $s['background_image']['url'] ?? '' ) : '';
			if ( '' !== $bg || false !== strpos( (string) wp_json_encode( $node['styles'] ?? array() ), '"image-src"' ) ) {
				$out['images'] = 1;
			}
			// Ajustes del propio contenedor que se perderían si se quita como parte de una tarjeta.
			$out['own'] = self::holder_own( $node );
		}
		list( $out['links'], $out['odd'] ) = self::links_of( $s );
		foreach ( $kids as $kid ) {
			$f               = self::facts( $kid );
			$out['images'] += $f['images'];
			$out['foreign']  = '' !== $out['foreign'] ? $out['foreign'] : $f['foreign'];
			$out['own']      = '' !== $out['own'] ? $out['own'] : $f['own'];
			$out['odd']      = $out['odd'] || $f['odd'];
			foreach ( array( 'titles', 'texts', 'notes', 'links', 'pieces' ) as $key ) {
				$out[ $key ] = array_merge( $out[ $key ], $f[ $key ] );
			}
		}
		if ( $k ) {
			self::$memo[ $k ] = $out;
		}
		return $out;
	}

	/** Lo que no dice nada: vacío, nulo, o un arreglo sin ningún valor dentro. */
	private static function blank( $value ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $inner ) {
				if ( ! self::blank( $inner ) ) {
					return false;
				}
			}
			return true;
		}
		return null === $value || false === $value || '' === trim( (string) $value );
	}

	/** Cómo se dice, en llano, un ajuste que la lista no llevaría. */
	private static function own_word( $key ) {
		$key = (string) $key;
		if ( '__dynamic__' === $key ) {
			return 'contenido dinámico (lo llena otra cosa o abre una ventana)';
		}
		if ( preg_match( '/display_conditions|visibility/', $key ) ) {
			return 'condiciones de quién las ve';
		}
		if ( preg_match( '/css|attributes|classes/', $key ) ) {
			return 'código o clases propias';
		}
		if ( preg_match( '/motion|sticky|animation|transform/', $key ) ) {
			return 'efectos de movimiento';
		}
		return 'ajustes que una lista automática no tiene';
	}

	/**
	 * Lo que un widget de una tarjeta tiene de suyo y la lista no llevaría ('' si nada): sólo se entienden su contenido
	 * (CONTENT) y su aspecto (STYLE, y las referencias a colores y letras del sitio).
	 */
	private static function widget_own( array $node ) {
		if ( '' !== self::anchor( $node ) || self::hidden( $node ) ) {
			return self::OWN_PLACE;
		}
		$extra = self::atomic_own( $node );
		if ( '' !== $extra ) {
			return $extra;
		}
		$s = is_array( $node['settings'] ?? null ) ? $node['settings'] : array();
		foreach ( $s as $key => $value ) {
			$key = (string) $key;
			// `_title` es sólo el nombre del elemento en el navegador del editor: no se ve ni hace nada en la página.
			if ( '__globals__' === $key || '_title' === $key || self::blank( $value ) || in_array( $key, self::CONTENT, true ) || preg_match( self::STYLE, $key ) ) {
				continue;
			}
			return self::own_word( $key );
		}
		return 'file' === (string) ( is_string( $s['link_to'] ?? null ) ? $s['link_to'] : '' ) ? 'una foto que se abre en grande al tocarla' : '';
	}

	/**
	 * Lo que un elemento atómico guarda fuera de sus ajustes y la lista no llevaría: sus interacciones (animaciones al
	 * entrar, al pasar el cursor…) y el CSS propio de sus estilos. '' si no tiene.
	 */
	private static function atomic_own( array $node ) {
		$moves = $node['interactions'] ?? null;
		$moves = is_string( $moves ) ? json_decode( $moves, true ) : $moves;
		if ( is_array( $moves ) && ! empty( array_key_exists( 'items', $moves ) ? $moves['items'] : $moves ) ) {
			return 'efectos de movimiento';
		}
		foreach ( (array) ( $node['styles'] ?? array() ) as $style ) {
			foreach ( (array) ( is_array( $style ) ? ( $style['variants'] ?? array() ) : array() ) as $variant ) {
				$css = is_array( $variant ) ? ( $variant['custom_css'] ?? null ) : null;
				$css = is_array( $css ) ? ( $css['raw'] ?? '' ) : $css;
				if ( is_string( $css ) && '' !== trim( $css ) ) {
					return 'código o clases propias';
				}
			}
		}
		return '';
	}

	/** Lo mismo de un contenedor de una tarjeta: se entienden su acomodo (LAYOUT), su marco (FRAME) y su enlace. */
	private static function holder_own( array $node ) {
		if ( '' !== self::anchor( $node ) || self::hidden( $node ) ) {
			return self::OWN_PLACE;
		}
		$extra = self::atomic_own( $node );
		if ( '' !== $extra ) {
			return $extra;
		}
		$s = is_array( $node['settings'] ?? null ) ? $node['settings'] : array();
		if ( in_array( (string) ( is_string( $s['background_background'] ?? null ) ? $s['background_background'] : '' ), array( 'video', 'slideshow' ), true ) ) {
			return 'un video o un pase de fotos de fondo';
		}
		$atomic = self::is_atomic( $node );
		foreach ( $s as $key => $value ) {
			$key = (string) $key;
			if ( '__globals__' === $key || 'link' === $key || self::blank( $value ) ) {
				continue;
			}
			if ( $atomic ? in_array( $key, array( 'classes', 'tag' ), true ) : ( preg_match( self::LAYOUT, $key ) || preg_match( self::FRAME, $key ) ) ) {
				continue;
			}
			return self::own_word( $key );
		}
		return '';
	}

	private static function is_atomic( array $node ) {
		return in_array( (string) ( $node['elType'] ?? '' ), array( 'e-flexbox', 'e-div-block' ), true );
	}

	/**
	 * ¿Un contenedor que sólo acomoda lo de dentro? (nada suyo que se pierda si se quita o se junta con otro: ni ancla, ni
	 * estar oculto, ni fondo, ni borde, ni enlace, ni condiciones, ni clases). Con $carried, uno atómico puede llevar lo
	 * que sí pasa al contenedor del listado: su ancla, su color de fondo y dónde se oculta.
	 */
	public static function layout_only( array $node, $carried = false ) {
		if ( ! $carried && ( '' !== self::anchor( $node ) || self::hidden( $node ) ) ) {
			return false;
		}
		if ( '' !== self::atomic_own( $node ) ) {
			return false; // Interacciones o CSS propio de un contenedor atómico: se perderían con él.
		}
		$s = is_array( $node['settings'] ?? null ) ? $node['settings'] : array();
		if ( ! self::is_atomic( $node ) ) {
			foreach ( $s as $key => $value ) {
				if ( self::blank( $value ) ) {
					continue;
				}
				foreach ( '__globals__' === (string) $key && is_array( $value ) ? array_keys( array_filter( $value ) ) : array( $key ) as $name ) {
					if ( ! preg_match( self::LAYOUT, (string) $name ) ) {
						return false;
					}
				}
			}
			return true;
		}
		$local = array_map( 'strval', array_keys( (array) ( $node['styles'] ?? array() ) ) );
		foreach ( $s as $key => $value ) {
			if ( self::blank( $value ) || 'tag' === (string) $key || ( $carried && '_cssid' === (string) $key ) ) {
				continue;
			}
			if ( 'classes' !== (string) $key ) {
				return false;
			}
			$ids = is_array( $value ) ? ( $value['value'] ?? $value ) : array();
			foreach ( is_array( $ids ) ? $ids : array() as $id ) {
				if ( ! in_array( (string) ( is_scalar( $id ) ? $id : '' ), $local, true ) ) {
					return false; // Una clase de estilos del sitio: no se sabe qué trae.
				}
			}
		}
		foreach ( (array) ( $node['styles'] ?? array() ) as $style ) {
			foreach ( (array) ( is_array( $style ) ? ( $style['variants'] ?? array() ) : array() ) as $variant ) {
				if ( ! is_array( $variant ) ) {
					continue;
				}
				if ( ! empty( $variant['meta']['state'] ) || ! self::blank( $variant['custom_css'] ?? null ) ) {
					return false;
				}
				foreach ( array_keys( (array) ( $variant['props'] ?? array() ) ) as $prop ) {
					$base = (string) preg_replace( '/^(padding|margin)-.*/', '$1', (string) $prop );
					if ( ! in_array( $base, self::ATOMIC_LAYOUT, true ) && ! ( $carried && in_array( $base, array( 'background', 'background-color' ), true ) && preg_match( '/^#[0-9a-f]{3,8}$/i', self::prop( $node, $base ) ) ) ) {
						return false;
					}
				}
			}
		}
		return true;
	}

	/** Los textos de un elemento tal como están guardados (con su HTML), clásicos y atómicos. */
	private static function raw_texts( array $s ) {
		$out  = array();
		$keys = class_exists( 'Digitalisimo_AI_Dynamic_List' ) ? Digitalisimo_AI_Dynamic_List::TEXT_KEYS : array( 'title', 'editor', 'text', 'title_text', 'description_text', 'paragraph' );
		foreach ( array_merge( $keys, array( 'caption' ) ) as $key ) {
			$value = $s[ $key ] ?? null;
			$depth = 0;
			while ( is_array( $value ) && $depth++ < 4 ) {
				$value = $value['value'] ?? ( $value['content'] ?? null );
			}
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$out[] = $value;
			}
		}
		return $out;
	}

	/**
	 * Lo que trae el HTML de un texto y no es formato ni enlaces ('' si nada): un código corto, un formulario, algo
	 * incrustado, un video, un audio, otra imagen, una tabla o código.
	 */
	private static function html_piece( $raw ) {
		$raw = (string) $raw;
		if ( false !== strpos( $raw, '[' ) && preg_match_all( '/\[([a-z][a-z0-9_-]*)(\s[^\]]*)?\/?\]/i', $raw, $m ) ) {
			foreach ( $m[1] as $tag ) {
				// En WordPress, sólo los códigos cortos que existen; sin él (pruebas), cualquiera que lo parezca.
				if ( ! function_exists( 'shortcode_exists' ) || shortcode_exists( $tag ) ) {
					return 'shortcode';
				}
			}
		}
		if ( false === strpos( $raw, '<' ) || ! preg_match_all( '#<\s*([a-z][a-z0-9-]*)#i', $raw, $m ) ) {
			return '';
		}
		$words = array( 'form' => 'form', 'input' => 'form', 'select' => 'form', 'textarea' => 'form', 'button' => 'form', 'iframe' => 'iframe', 'embed' => 'iframe', 'object' => 'iframe', 'video' => 'video', 'audio' => 'audio', 'img' => 'img', 'picture' => 'img', 'svg' => 'img', 'table' => 'table' );
		foreach ( $m[1] as $tag ) {
			$tag = strtolower( $tag );
			if ( ! in_array( $tag, self::HTML_TAGS, true ) ) {
				return $words[ $tag ] ?? 'html';
			}
		}
		return '';
	}

	/**
	 * A dónde llevan los enlaces de un elemento: los de sus ajustes (`link`, clásico o atómico, también por número de
	 * página) y los escritos dentro de sus textos. `odd`: alguno no lleva a una dirección (llama, escribe, abre una
	 * ventana o no se entiende), así que no puede ser «la publicación».
	 *
	 * @return array{0:string[],1:bool}
	 */
	private static function links_of( array $s ) {
		$links = array();
		$odd   = false;
		$take  = function ( $url ) use ( &$links, &$odd ) {
			$url = trim( (string) $url );
			if ( '' === $url ) {
				return;
			}
			if ( preg_match( '#^(https?://|/|\?)#i', $url ) ) {
				$links[] = $url;
			} else {
				$odd = true;
			}
		};
		foreach ( $s as $key => $value ) {
			if ( ! preg_match( '/link$/', (string) $key ) || ! is_array( $value ) ) {
				continue;
			}
			$dest = is_array( $value['value'] ?? null ) ? ( $value['value']['destination'] ?? null ) : null;
			if ( is_array( $dest ) ) {
				$to = $dest['value'] ?? null;
				if ( is_string( $to ) ) {
					$take( $to );
				} elseif ( is_array( $to ) && isset( $to['id'] ) ) {
					$id = is_array( $to['id'] ) ? ( $to['id']['value'] ?? 0 ) : $to['id'];
					$take( is_numeric( $id ) && (int) $id > 0 ? '?p=' . (int) $id : '#' );
				} elseif ( ! self::blank( $to ) ) {
					$odd = true;
				}
			} elseif ( array_key_exists( 'url', $value ) ) {
				$take( is_string( $value['url'] ) ? $value['url'] : '' );
				$odd = $odd || ! self::blank( $value['custom_attributes'] ?? null );
			} else {
				array_walk_recursive(
					$value,
					function ( $leaf ) use ( $take ) {
						if ( is_string( $leaf ) && preg_match( '#^(https?://|/|\?|\#|[a-z][a-z0-9+.-]*:)#i', $leaf ) ) {
							$take( $leaf );
						}
					}
				);
			}
		}
		foreach ( self::raw_texts( $s ) as $raw ) {
			if ( false !== stripos( $raw, '<a' ) && preg_match_all( '/<a\b[^>]*?\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+))/i', $raw, $m, PREG_SET_ORDER ) ) {
				foreach ( $m as $hit ) {
					// Con comillas dobles, sencillas o sin comillas (HTML lo admite): es un enlace igual.
					$take( html_entity_decode( (string) ( $hit[3] ?? ( '' !== (string) ( $hit[2] ?? '' ) ? $hit[2] : $hit[1] ) ), ENT_QUOTES, 'UTF-8' ) );
				}
			}
		}
		return array( $links, $odd );
	}

	/**
	 * ¿Es una tarjeta de una publicación? Devuelve lo suyo (`post`, `type`, `shape`) o, si se parece pero no lo es, por
	 * qué (`why`); null si ni se parece.
	 */
	private static function card( array $node ) {
		$k = (int) ( $node['__k'] ?? 0 );
		if ( $k && array_key_exists( 'card', self::$memo[ $k ] ?? array() ) ) {
			return self::$memo[ $k ]['card'];
		}
		$f    = self::facts( $node );
		$kind = 'widget' === ( $node['elType'] ?? '' ) ? in_array( (string) ( $node['widgetType'] ?? '' ), self::BOXES, true ) : (bool) self::children( $node );
		$out  = null;
		if ( $kind && $f['images'] <= 1 && 1 === count( $f['titles'] ) && ( $f['images'] || $f['links'] ) && $f['pieces'] ) {
			$out = self::card_checks( $node, $f );
		} elseif ( $kind && '' === $f['foreign'] && ( $f['images'] > 1 || count( $f['titles'] ) > 1 ) && $f['links'] && count( $f['pieces'] ) <= 8 && ! self::nested( $node ) ) {
			// Parece una tarjeta, pero con dos títulos o varias fotos: no se sabe cuál es el título ni la foto.
			$out = array( 'why' => $f['images'] > 1 ? 'sus tarjetas llevan más de una foto cada una' : 'sus tarjetas llevan más de un título cada una' );
		}
		if ( $k ) {
			self::$memo[ $k ]['card'] = $out;
		}
		return $out;
	}

	/** ¿Lleva dentro algún contenedor que ya tiene forma de tarjeta (título con foto o enlace)? Entonces es una sección. */
	private static function nested( array $node ) {
		foreach ( self::children( $node ) as $kid ) {
			$f = self::facts( $kid );
			if ( in_array( (string) ( $kid['elType'] ?? '' ), self::HOLDERS, true ) && $f['titles'] && ( $f['images'] || $f['links'] ) ) {
				return true;
			}
		}
		return false;
	}

	private static function card_checks( array $node, array $f ) {
		if ( '' !== $f['foreign'] ) {
			return array( 'why' => 'sus tarjetas llevan ' . self::word( $f['foreign'] ) . ', que se perdería', 'piece' => (string) $f['foreign'] );
		}
		if ( '' !== $f['own'] ) {
			return array( 'why' => 'sus tarjetas tienen ajustes propios (' . $f['own'] . ') que se perderían' );
		}
		if ( $f['odd'] ) {
			return array( 'why' => 'sus tarjetas llevan un enlace o un botón que no lleva a la publicación (llama, escribe o abre otra cosa)' );
		}
		$links = array_values( array_unique( array_map( 'strval', $f['links'] ) ) );
		if ( ! $links ) {
			return array( 'why' => 'sus tarjetas no enlazan a nada: no se sabe si son publicaciones' );
		}
		$post = array( 'id' => 0, 'type' => '' );
		if ( self::$resolve ) {
			$seen = array();
			foreach ( array_slice( $links, 0, 4 ) as $url ) {
				$hit = call_user_func( self::$resolve, $url );
				if ( ! is_array( $hit ) || empty( $hit['id'] ) ) {
					return array( 'why' => 'sus tarjetas no enlazan a publicaciones del sitio (llevan a páginas o a otros sitios)' );
				}
				$seen[ (int) $hit['id'] ] = $hit;
			}
			if ( 1 !== count( $seen ) || count( $links ) > 4 ) {
				return array( 'why' => 'cada tarjeta enlaza a más de una publicación' );
			}
			$post = reset( $seen );
		} elseif ( count( $links ) > 1 ) {
			return array( 'why' => 'cada tarjeta enlaza a más de un lugar' );
		}
		$shape = array_values( array_unique( $f['pieces'] ) );
		sort( $shape );
		return array( 'post' => (int) $post['id'], 'type' => (string) $post['type'], 'shape' => implode( ',', $shape ), 'image' => $f['images'] > 0, 'why' => '' );
	}

	private static function is_card( array $node ) {
		$card = self::card( $node );
		return is_array( $card ) && '' === $card['why'];
	}

	/** ¿Un espacio o una línea y nada más? Con texto, ícono, ancla u otro ajuste propio ya es contenido. */
	private static function is_separator( array $node ) {
		if ( 'widget' !== ( $node['elType'] ?? '' ) || ! in_array( (string) ( $node['widgetType'] ?? '' ), self::SEPARATORS, true ) || self::children( $node ) ) {
			return false;
		}
		$s    = is_array( $node['settings'] ?? null ) ? $node['settings'] : array();
		$look = is_string( $s['look'] ?? null ) ? $s['look'] : '';
		return in_array( $look, array( '', 'line' ), true ) && self::blank( $s['text'] ?? null ) && self::blank( $s['icon'] ?? null ) && self::blank( $s['selected_icon'] ?? null ) && '' === self::widget_own( $node );
	}

	/**
	 * ¿Sólo un título (y nada más)? Devuelve su texto, o null. Puede llevar un enlace (al archivo de su categoría),
	 * pero no a una publicación: eso sería un titular.
	 */
	private static function title_of( array $node ) {
		$f = self::facts( $node );
		if ( '' !== $f['foreign'] || 0 !== $f['images'] || 1 !== count( $f['titles'] ) || 1 !== count( $f['pieces'] ) ) {
			return null;
		}
		foreach ( array_slice( array_unique( $f['links'] ), 0, 2 ) as $url ) {
			if ( ! self::$resolve || is_array( call_user_func( self::$resolve, $url ) ) ) {
				return null;
			}
		}
		return (string) $f['titles'][0];
	}

	/**
	 * ¿Un contenedor que sólo lleva tarjetas (y separadores, o contenedores que sólo llevan tarjetas)? Devuelve sus
	 * tarjetas, en orden; null si lleva otra cosa o ninguna tarjeta.
	 */
	private static function holds( array $node, $depth = 0 ) {
		if ( ! in_array( (string) ( $node['elType'] ?? '' ), self::HOLDERS, true ) || $depth > 8 ) {
			return null;
		}
		$cards = array();
		foreach ( self::children( $node ) as $kid ) {
			if ( self::is_separator( $kid ) ) {
				continue;
			}
			if ( self::is_card( $kid ) ) {
				$cards[] = $kid;
				continue;
			}
			$inner = self::holds( $kid, $depth + 1 );
			if ( null === $inner || ! self::layout_only( $kid ) ) {
				return null; // Un contenedor intermedio con algo suyo (fondo, ancla, enlace…) no se disuelve.
			}
			$cards = array_merge( $cards, $inner );
		}
		return $cards ? $cards : null;
	}

	/* ------------------------------------------------------------------ */
	/* Los bloques.                                                         */
	/* ------------------------------------------------------------------ */

	/** Recorre hermanos: un título abre un bloque; las tarjetas (o el contenedor de tarjetas) que lo siguen son suyas. */
	private static function walk( array $nodes, $parent, $title, array &$found, array &$rejected ) {
		$direct = array();
		foreach ( $nodes as $i => $node ) {
			if ( self::is_card( $node ) ) {
				$direct[] = $i;
			}
		}
		$skip = array();
		if ( count( $direct ) >= 2 ) {
			// Tarjetas sueltas, hermanas de otras cosas (el título, un botón): sólo si van una debajo de otra y entre la
			// primera y la última no hay más que tarjetas y separadores. Lo demás del contenedor no se toca.
			$from  = $direct[0];
			$to    = $direct[ count( $direct ) - 1 ];
			$run   = array_slice( $nodes, $from, $to - $from + 1 );
			$skip  = range( $from, $to );
			$named = self::title_before( $nodes, $from, $title );
			$why   = '';
			$piece = '';
			$kind  = function ( array $node ) {
				$f = self::facts( $node );
				return '' !== $f['foreign'] ? (string) $f['foreign'] : (string) ( $node['widgetType'] ?? ( $node['elType'] ?? '' ) );
			};
			foreach ( $run as $node ) {
				if ( ! self::is_card( $node ) && ! self::is_separator( $node ) ) {
					$piece = $kind( $node );
					$why   = 'entre sus tarjetas hay ' . self::word( $piece ) . ', que se perdería o quedaría fuera de lugar';
					break;
				}
			}
			if ( '' === $why && null !== $parent && ! self::stacked( $parent ) ) {
				foreach ( $nodes as $i => $node ) {
					if ( ! in_array( $i, $skip, true ) && ! self::is_separator( $node ) ) {
						$piece = $kind( $node );
						$why   = 'sus tarjetas comparten fila con ' . self::word( $piece ) . ', que se descuadraría';
						break;
					}
				}
			}
			if ( '' !== $why ) {
				$rejected[] = array( 'title' => $named, 'why' => $why, 'piece' => $piece );
			} else {
				$found[] = array( 'title' => $named, 'parent' => $parent, 'nodes' => $run, 'cards' => array_values( array_filter( $run, array( __CLASS__, 'is_card' ) ) ), 'holder' => false, 'plain' => false, 'dead' => '' );
			}
		}
		$open = null;  // El bloque de contenedores seguidos que se está juntando (filas de una misma rejilla).
		$used = false; // ¿El título vigente ya dio un bloque? Entonces no nombra también lo que haya más adentro después.
		$gaps = array(); // Los separadores que van desde la última fila del bloque abierto: si llega otra fila, son suyos.
		foreach ( $nodes as $i => $node ) {
			if ( self::is_separator( $node ) ) {
				if ( null !== $open ) {
					$gaps[] = $node;
				}
				continue;
			}
			if ( in_array( $i, $skip, true ) ) {
				$open  = null;
				$title = '';
				continue;
			}
			$text = self::title_of( $node );
			if ( null !== $text ) {
				$title = $text;
				$open  = null;
				$used  = false;
				continue;
			}
			// Nada suyo que se perdería al juntarlo con otro: ni ancla, ni oculto, ni fondo, ni borde, ni enlace, ni condiciones.
			$plain = self::layout_only( $node );
			if ( self::is_card( $node ) ) {
				if ( null !== $open && $plain && $found[ $open ]['plain'] && in_array( (string) ( $node['elType'] ?? '' ), self::HOLDERS, true ) ) {
					// La última fila de una rejilla, con una sola tarjeta: va con las filas de arriba (y los separadores de en medio).
					$found[ $open ]['nodes']   = array_merge( $found[ $open ]['nodes'], $gaps, array( $node ) );
					$found[ $open ]['cards'][] = $node;
					$gaps                      = array();
				} else {
					$open  = null;
					$title = ''; // Una sola tarjeta suelta (una nota destacada escrita a mano): no es un bloque.
				}
				continue;
			}
			$cards = self::holds( $node );
			if ( null !== $cards ) {
				if ( null !== $open && '' !== $found[ $open ]['dead'] ) {
					continue; // Otra fila de una rejilla que no se sabe juntar: tampoco se toca.
				}
				if ( null !== $open && $plain && $found[ $open ]['plain'] ) {
					// Otra fila de la misma rejilla. Los separadores de en medio van con el bloque: al deshacer vuelve todo en su orden.
					$found[ $open ]['nodes'] = array_merge( $found[ $open ]['nodes'], $gaps, array( $node ) );
					$found[ $open ]['cards'] = array_merge( $found[ $open ]['cards'], $cards );
					$gaps                    = array();
				} elseif ( null !== $open && ! self::twins( $found[ $open ]['nodes'][0], $node ) ) {
					// Varias filas seguidas con ajustes propios (fondo, ancla): juntarlas en una lista perdería esos ajustes
					// y dejarlas aparte repetiría las mismas publicaciones en cada fila.
					$found[ $open ]['dead'] = 'sus tarjetas van en varios bloques seguidos con ajustes propios (fondo, ancla, enlace, condiciones u ocultos en algún dispositivo): no se pueden juntar en una sola lista sin perderlos';
				} else {
					$twin    = null !== $open; // La misma sección para la otra pantalla: con ella el título ya dio todo lo suyo.
					// Uno atómico no pasa tal cual al contenedor del listado: sólo su ancla, su color de fondo y dónde se oculta.
					$dead    = self::is_atomic( $node ) && ! self::layout_only( $node, true ) ? 'su contenedor tiene estilos o ajustes propios (borde, sombra, relleno de imagen, clases del sitio o un enlace) que la lista no llevaría' : '';
					$found[] = array( 'title' => $title, 'parent' => $parent, 'nodes' => array( $node ), 'cards' => $cards, 'holder' => true, 'plain' => $plain, 'dead' => $dead );
					$open    = $twin ? null : count( $found ) - 1;
					$gaps    = array();
					$title   = $twin ? '' : $title;
					$used    = true;
				}
				continue; // El título sigue valiendo para el contenedor siguiente (otra fila, o la versión de celular de la sección).
			}
			$open = null;
			if ( self::children( $node ) ) {
				if ( in_array( (string) ( $node['elType'] ?? '' ), self::HOLDERS, true ) ) {
					self::walk( self::children( $node ), $node, $used ? '' : $title, $found, $rejected );
					self::reject_if_cards( $node, $used ? '' : $title, $rejected );
				} elseif ( self::cards_inside( $node ) ) {
					// Pestañas, acordeón, carrusel o cualquier elemento con hijos: cada hijo es contenido aparte (una pestaña,
					// una diapositiva). Su frontera no se cruza: ni se convierte lo de dentro ni se juntan sus hijos.
					$piece      = (string) ( $node['widgetType'] ?? ( $node['elType'] ?? '' ) );
					$rejected[] = array( 'title' => $used ? '' : (string) $title, 'why' => 'sus tarjetas están dentro de ' . self::word( $piece ) . ' (cada pestaña, panel o diapositiva es contenido aparte) y ahí no se cambia nada', 'piece' => $piece );
				}
			}
			$title = '';
		}
	}

	/** ¿Hay tarjetas (o algo con forma de tarjeta) en lo que lleva dentro un elemento, a cualquier profundidad? */
	private static function cards_inside( array $node, $depth = 0 ) {
		foreach ( self::children( $node ) as $kid ) {
			if ( null !== self::card( $kid ) || ( $depth < 12 && self::cards_inside( $kid, $depth + 1 ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** ¿Son la misma sección hecha dos veces, una para cada pantalla? (una oculta donde la otra se ve) */
	private static function twins( array $a, array $b ) {
		$x = self::screen( $a );
		$y = self::screen( $b );
		return '' !== $x && '' !== $y && $x !== $y;
	}

	/** En qué pantalla se ve un contenedor que se oculta en la otra: 'celular', 'escritorio' o '' (en todas, o en ninguna). */
	private static function screen( array $node ) {
		$hide = self::hidden( $node );
		if ( isset( $hide['hide_desktop'] ) && ! isset( $hide['hide_mobile'] ) ) {
			return 'celular';
		}
		return isset( $hide['hide_mobile'] ) && ! isset( $hide['hide_desktop'] ) ? 'escritorio' : '';
	}

	/** El título que va justo antes de las tarjetas sueltas (o el que venía de arriba). */
	private static function title_before( array $nodes, $from, $inherited ) {
		for ( $i = $from - 1; $i >= 0; $i-- ) {
			if ( self::is_separator( $nodes[ $i ] ) ) {
				continue;
			}
			$text = self::title_of( $nodes[ $i ] );
			return null !== $text ? $text : '';
		}
		return (string) $inherited;
	}

	/**
	 * Una sección con cosas que parecen tarjetas y no lo son (enlazan a páginas, llevan un formulario, tienen dos
	 * títulos): se nombra con su motivo, una vez, para que el Asistente lo diga en vez de callarlo.
	 */
	private static function reject_if_cards( array $node, $title, array &$rejected ) {
		$like = array();
		foreach ( self::children( $node ) as $kid ) {
			$card = self::card( $kid );
			if ( is_array( $card ) && '' !== $card['why'] ) {
				$like[] = $card;
			}
		}
		if ( count( $like ) < 2 ) {
			return;
		}
		$name = self::title_before( self::children( $node ), count( self::children( $node ) ), $title );
		foreach ( self::children( $node ) as $kid ) {
			$text = self::title_of( $kid );
			if ( null !== $text ) {
				$name = $text;
				break;
			}
		}
		$rejected[] = array( 'title' => '' !== $name ? $name : (string) $title, 'why' => $like[0]['why'], 'piece' => (string) ( $like[0]['piece'] ?? '' ) );
	}

	/** Lo que se sabe de un bloque, o null y por qué no se toca. */
	private static function describe( array $block, array $tree, &$why ) {
		$why   = (string) ( $block['dead'] ?? '' );
		$cards = $block['cards'];
		if ( '' !== $why ) {
			return null;
		}
		if ( count( $cards ) < 2 ) {
			$why = 'sólo tiene una tarjeta';
			return null;
		}
		$info  = array_map( array( __CLASS__, 'card' ), $cards );
		$big   = self::featured( $block );
		$shape = array();
		$types = array();
		foreach ( $info as $i => $card ) {
			$types[ $card['type'] ] = true;
			if ( ! $big || $i > 0 ) {
				$shape[ $card['shape'] ] = true;
			}
		}
		if ( count( $shape ) > 1 ) {
			$why = 'sus tarjetas no son iguales entre sí (alguna lleva otras piezas): puede haber algo que no es una publicación';
			return null;
		}
		if ( count( $types ) > 1 ) {
			$why = 'sus tarjetas mezclan tipos de contenido distintos';
			return null;
		}
		$row = array( 'title' => (string) $block['title'], 'parts' => array(), 'cards' => count( $cards ), 'posts' => array(), 'type' => (string) $info[0]['type'], 'image' => false, 'excerpt' => false, 'date' => false, 'extras' => array(), 'layout' => '', 'columns' => 1 );
		foreach ( $block['nodes'] as $node ) {
			$id = (string) ( $node['id'] ?? '' );
			if ( '' === $id || 1 !== ( self::$ids[ $id ] ?? 0 ) ) {
				$why = 'la página tiene elementos con el mismo identificador (se arregla abriéndola y guardándola en el editor)';
				return null;
			}
			$row['parts'][] = $id;
		}
		foreach ( $cards as $i => $card ) {
			$f               = self::facts( $card );
			$row['posts'][]  = (int) $info[ $i ]['post'];
			$row['image']    = $row['image'] || $f['images'] > 0;
			$row['extras']   = array_merge( $row['extras'], array_intersect( $f['pieces'], self::BUTTONS ) );
			// Los textos de la tarjeta que no son su título: un resumen (largo), una fecha o un precio se entienden; un texto
			// corto sólo si es de la publicación (su título otra vez, su categoría, su autor). Otro es de la persona: no se quita.
			$mine = null;
			foreach ( $f['notes'] as $text ) {
				if ( in_array( $text, $f['titles'], true ) ) {
					continue;
				}
				$key = class_exists( 'Digitalisimo_AI_Dynamic_List' ) ? Digitalisimo_AI_Dynamic_List::norm( $text ) : strtolower( $text );
				if ( mb_strlen( $text ) >= 60 ) {
					$row['excerpt'] = true;
				} elseif ( self::$known && (int) $info[ $i ]['post'] > 0 && mb_strlen( $text ) < 60 && self::dated( $key, (array) call_user_func( self::$known, (int) $info[ $i ]['post'], true ), (array) call_user_func( self::$known, (int) $info[ $i ]['post'] ) ) ) {
					// Sólo es «la fecha» si el texto es nada más que la fecha de ESA publicación (cuándo se publicó o se
					// modificó), con un adorno habitual si acaso: «Inscríbete antes del 12 de octubre» o la fecha de un
					// evento son texto de la persona.
					$row['date'] = true;
				} elseif ( preg_match( '/^\s*((desde|from|precio|price)\s*:?\s*)?(mxn|usd|eur|mx)?\s*[$€£]?\s?\d[\d.,]*\s?([$€£]|mxn|usd|eur|pesos)?\s*$/iu', $text ) && preg_match( '/[$€£]\s?\d|\d\s?([$€£]|mxn|usd|eur|pesos)\b/iu', $text ) ) {
					// Sólo si el texto es nada más que el precio: «Inscríbete por $500 antes del 12» es texto de la persona.
					$row['extras'][] = 'precio';
				} else {
					$mine = null === $mine ? ( self::$known && (int) $info[ $i ]['post'] > 0 ? array_map( 'strval', (array) call_user_func( self::$known, (int) $info[ $i ]['post'] ) ) : array() ) : $mine;
					if ( ! in_array( $key, $mine, true ) ) {
						$why = 'sus tarjetas llevan un texto propio («' . ( mb_strlen( $text ) > 40 ? mb_substr( $text, 0, 39 ) . '…' : $text ) . '») que una lista automática no muestra';
						return null;
					}
				}
			}
		}
		$row['extras']  = array_values( array_unique( $row['extras'] ) );
		$row['layout']  = ! $row['image'] ? 'headlines' : ( $big ? 'featured' : self::layout( $block, $tree ) );
		$row['columns'] = in_array( $row['layout'], array( 'featured', 'list' ), true ) ? 1 : self::per_row( $block, $tree );
		$row           += self::style_of( $cards[ $big && count( $cards ) > 1 ? 1 : 0 ] );
		$holder         = $block['holder'] && 1 === count( $block['nodes'] ) ? $block['nodes'][0] : null;
		// La misma sección hecha dos veces, una para cada pantalla: cada una sigue en la suya.
		$row['hidden']  = $holder ? self::screen( $holder ) : '';
		return $row;
	}

	/**
	 * ¿El texto de una tarjeta es la fecha de su publicación y nada más? Vale la fecha sola o con un adorno habitual:
	 * «Publicado el 12 de marzo», y junto a ella, separado, algo que también es de la publicación («12 de marzo de 2026 ·
	 * <su categoría>»). Cualquier otra palabra («Hasta el…», «Inscríbete antes del…») lo hace texto de la persona.
	 *
	 * @param string   $key   El texto, ya normalizado (sin acentos ni mayúsculas).
	 * @param string[] $dates Cómo puede estar escrita la fecha de la publicación (ya con date_key()).
	 * @param string[] $mine  Los textos que son de la publicación (su categoría, su autor…), normalizados.
	 */
	private static function dated( $key, array $dates, array $mine ) {
		$key  = ' ' . self::date_key( $key ) . ' ';
		$mine = array_map( array( __CLASS__, 'date_key' ), array_map( 'strval', $mine ) );
		usort( $dates, function ( $a, $b ) { return strlen( (string) $b ) - strlen( (string) $a ); } ); // La más completa primero.
		$word = '(publicad[oa]|actualizad[oa]|modificad[oa]|posted|published|updated|fecha|on|el|dia|de)';
		foreach ( $dates as $date ) {
			$at = '' !== (string) $date ? strpos( $key, ' ' . $date . ' ' ) : false;
			if ( false === $at ) {
				continue;
			}
			$rest = substr( $key, 0, $at ) . ' | ' . substr( $key, $at + strlen( (string) $date ) + 1 );
			foreach ( (array) preg_split( '/[|·•–—:()]+|\s-\s/u', $rest ) as $chunk ) {
				$chunk = trim( (string) $chunk );
				if ( '' !== $chunk && ! in_array( $chunk, $mine, true ) && ! preg_match( '/^' . $word . '( ' . $word . ')*$/', $chunk ) ) {
					continue 2;
				}
			}
			return true;
		}
		return false;
	}

	/** Una fecha escrita, para compararla: sin puntos, comas ni «del», con un solo espacio. */
	public static function date_key( $text ) {
		$text = preg_replace( '/\bdel\b/u', 'de', (string) $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) preg_replace( '/[.,]+/u', ' ', (string) $text ) ) );
	}

	/** ¿Una grande y varias chicas? Un contenedor con dos partes: una tarjeta y un contenedor con dos o más. */
	private static function featured( array $block ) {
		if ( ! $block['holder'] || 1 !== count( $block['nodes'] ) || count( $block['cards'] ) < 3 ) {
			return false;
		}
		$kids = array_values( array_filter( self::children( $block['nodes'][0] ), function ( $kid ) { return ! self::is_separator( $kid ); } ) );
		if ( 2 !== count( $kids ) || ! self::is_card( $kids[0] ) || self::is_card( $kids[1] ) ) {
			return false;
		}
		$small = self::holds( $kids[1] );
		return null !== $small && count( $small ) >= 2 && ! self::stacked( $block['nodes'][0] );
	}

	/**
	 * El diseño más parecido: por renglón con la foto a un lado (si cada tarjeta ya la tenía a un lado y van una debajo
	 * de otra) o tarjetas en filas, con las columnas del original (per_row()).
	 */
	private static function layout( array $block, array $tree ) {
		$card = $block['cards'][0];
		$side = self::children( $card ) && ! self::stacked( $card ) && 0 === self::grid_columns( $card ) && 'section' !== ( $card['elType'] ?? '' );
		return $side && 1 === self::per_row( $block, $tree ) ? 'list' : 'grid';
	}

	/** Cuántas tarjetas van por fila en el original (1: una debajo de otra). */
	private static function per_row( array $block, array $tree ) {
		if ( ! $block['holder'] ) {
			// Las tarjetas van sueltas junto al título: manda el contenedor de todas.
			return self::row_of( is_array( $block['parent'] ) ? $block['parent'] : null, $block['cards'] );
		}
		return self::rows( $block['nodes'][0] );
	}

	/** Baja por los contenedores hasta la primera fila de tarjetas y dice cuántas lleva. */
	private static function rows( array $node, $depth = 0 ) {
		$cards = array();
		$with  = array();
		foreach ( self::children( $node ) as $kid ) {
			if ( self::is_card( $kid ) ) {
				$cards[] = $kid;
			} elseif ( null !== self::holds( $kid ) ) {
				$with[] = $kid;
			}
		}
		if ( $cards ) {
			return self::row_of( $node, $cards );
		}
		if ( ! $with || $depth > 8 ) {
			return 1;
		}
		if ( self::stacked( $node ) || 1 === count( $with ) ) {
			return self::rows( $with[0], $depth + 1 ); // Filas una debajo de otra: cuenta la primera.
		}
		$sum = 0; // Columnas lado a lado, cada una con sus tarjetas.
		foreach ( $with as $kid ) {
			$sum += self::rows( $kid, $depth + 1 );
		}
		return max( 1, $sum );
	}

	/** Cuántas de esas tarjetas, hermanas dentro de $holder, caben en una fila. */
	private static function row_of( $holder, array $cards ) {
		$n = count( $cards );
		if ( ! is_array( $holder ) ) {
			return 1;
		}
		$grid = self::grid_columns( $holder );
		if ( $grid > 0 ) {
			return $grid;
		}
		if ( self::stacked( $holder ) ) {
			return 1;
		}
		$width = self::own_width( $cards[0] );
		// Con ancho propio (25 %: cuatro) caben ésas aunque haya más y envuelvan; sin él, todas en una fila.
		return $width > 0 && $width < 100 ? max( 1, min( $n, (int) round( 100 / $width ) ) ) : $n;
	}

	/** Las columnas de un contenedor en rejilla (CSS grid), o 0 si no lo es. */
	private static function grid_columns( array $node ) {
		$s = (array) ( $node['settings'] ?? array() );
		if ( 'container' === ( $node['elType'] ?? '' ) && 'grid' === (string) ( $s['container_type'] ?? '' ) ) {
			return max( 1, (int) ( is_array( $s['grid_columns_grid'] ?? null ) ? ( $s['grid_columns_grid']['size'] ?? 3 ) : 3 ) );
		}
		$tracks = self::prop( $node, 'grid-template-columns' );
		if ( '' === $tracks || 'grid' !== self::prop( $node, 'display' ) ) {
			return 0;
		}
		if ( preg_match( '/repeat\(\s*(\d+)/', $tracks, $m ) ) {
			return max( 1, (int) $m[1] );
		}
		return max( 1, count( preg_split( '/\s+/', trim( $tracks ) ) ) );
	}

	/**
	 * Cómo es una tarjeta: si tiene marco (fondo, borde o sombra propios), el tamaño en px del título (0 si no lo dice),
	 * su color (`global`: un color del sitio por referencia; `hex`: uno fijo) y su peso, el relleno de la tarjeta en px
	 * (null si no tiene) y el adjunto de su foto (0 si no es de la biblioteca).
	 *
	 * `title_default` y `weight_default`: el título es un widget clásico que no dice color (o letra) propios, así que se
	 * ve con los de fábrica del constructor para un título (el color y la letra «primarios» del sitio): quien arma el
	 * listado los resuelve, para que el título no cambie de color al pasar a lista.
	 *
	 * @return array{framed:bool,title_px:int,title_color:array,title_weight:string,title_font:string,title_default:bool,weight_default:bool,pad:?array,image_id:int}
	 */
	private static function style_of( array $card ) {
		$s      = (array) ( $card['settings'] ?? array() );
		$framed = in_array( (string) ( $s['background_background'] ?? '' ), array( 'classic', 'gradient' ), true ) || '' !== (string) ( $s['border_border'] ?? '' ) || 'yes' === (string) ( $s['box_shadow_box_shadow_type'] ?? '' );
		foreach ( array( 'background', 'background-color', 'border', 'border-width', 'box-shadow' ) as $name ) {
			$framed = $framed || ! in_array( self::prop( $card, $name ), array( '', 'null', 'none', '[]' ), true );
		}
		$out  = array( 'framed' => $framed, 'title_px' => 0, 'title_color' => array(), 'title_weight' => '', 'title_font' => '', 'title_default' => false, 'weight_default' => false, 'pad' => null, 'image_id' => 0 );
		$pad  = is_array( $s['padding'] ?? null ) ? $s['padding'] : null;
		if ( $pad && 'px' === (string) ( $pad['unit'] ?? 'px' ) ) {
			$sides = array();
			foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
				$sides[ $side ] = is_numeric( $pad[ $side ] ?? null ) ? max( 0, min( 80, (int) round( (float) $pad[ $side ] ) ) ) : 0;
			}
			$out['pad'] = array_sum( $sides ) > 0 ? $sides : null;
		}
		$seen = false;
		$walk = function ( array $node ) use ( &$walk, &$out, &$seen ) {
			$type = (string) ( $node['widgetType'] ?? '' );
			$set  = (array) ( $node['settings'] ?? array() );
			if ( ! $seen && ( in_array( $type, self::HEADINGS, true ) || in_array( $type, self::BOXES, true ) ) ) {
				$seen = true; // El título de la tarjeta: su tamaño, su color y su peso.
				$pre  = in_array( $type, self::BOXES, true ) ? 'title_' : '';
				$size = is_array( $set[ $pre . 'typography_font_size' ] ?? null ) ? $set[ $pre . 'typography_font_size' ] : json_decode( self::prop( $node, 'font-size' ), true );
				if ( is_array( $size ) && 'px' === (string) ( $size['unit'] ?? 'px' ) && is_numeric( $size['size'] ?? null ) ) {
					$out['title_px'] = (int) round( (float) $size['size'] );
				}
				$global = is_array( $set['__globals__'] ?? null ) && is_string( $set['__globals__']['title_color'] ?? null ) ? $set['__globals__']['title_color'] : '';
				$fixed  = is_string( $set['title_color'] ?? null ) ? trim( $set['title_color'] ) : self::prop( $node, 'color' );
				if ( preg_match( '/^globals\/colors\?id=([A-Za-z0-9_-]+)$/', $global, $m ) ) {
					$out['title_color'] = array( 'global' => $m[1] );
				} elseif ( preg_match( '/^#[0-9a-f]{3,8}$/i', $fixed ) ) {
					$out['title_color'] = array( 'hex' => $fixed );
				}
				$weight = is_scalar( $set[ $pre . 'typography_font_weight' ] ?? null ) ? (string) $set[ $pre . 'typography_font_weight' ] : self::prop( $node, 'font-weight' );
				if ( preg_match( '/^(normal|bold|[1-9]00)$/', $weight ) ) {
					$out['title_weight'] = $weight;
				}
				// La letra que el título dice de suyo (la del sitio no hace falta copiarla: el listado ya la toma).
				$family            = is_string( $set[ $pre . 'typography_font_family' ] ?? null ) ? $set[ $pre . 'typography_font_family' ] : self::prop( $node, 'font-family' );
				$out['title_font'] = is_string( $family ) && preg_match( '/^[\p{L}\p{N} _-]{1,60}$/u', trim( $family, " \t\"'" ) ) ? trim( $family, " \t\"'" ) : '';
				$globals = is_array( $set['__globals__'] ?? null ) ? $set['__globals__'] : array();
				if ( 0 !== strpos( $type, 'e-' ) ) {
					$out['title_default']  = array() === $out['title_color'] && ! array_key_exists( 'title_color', $globals ) && ! array_key_exists( 'title_color', $set );
					$out['weight_default'] = '' === $out['title_weight'] && ! array_key_exists( $pre . 'typography_typography', $globals ) && '' === (string) ( $set[ $pre . 'typography_typography' ] ?? '' );
				}
			}
			if ( 0 === $out['image_id'] && ( in_array( $type, self::IMAGES, true ) || in_array( $type, self::BOXES, true ) ) && is_array( $set['image'] ?? null ) ) {
				array_walk_recursive(
					$set['image'],
					function ( $leaf, $key ) use ( &$out ) {
						if ( 0 === $out['image_id'] && in_array( (string) $key, array( 'id', 'value' ), true ) && is_int( $leaf ) && $leaf > 0 ) {
							$out['image_id'] = $leaf;
						}
					}
				);
			}
			foreach ( self::children( $node ) as $kid ) {
				$walk( $kid );
			}
		};
		$walk( $card );
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Ajustes de un contenedor.                                            */
	/* ------------------------------------------------------------------ */

	/** ¿El contenedor pone lo suyo una cosa debajo de otra? */
	private static function stacked( array $node ) {
		$type = (string) ( $node['elType'] ?? '' );
		$s    = (array) ( $node['settings'] ?? array() );
		if ( 'column' === $type ) {
			return true;
		}
		if ( 'container' === $type ) {
			return 'grid' !== (string) ( $s['container_type'] ?? '' ) && in_array( (string) ( $s['flex_direction'] ?? 'column' ), array( '', 'column', 'column-reverse' ), true );
		}
		$display = self::prop( $node, 'display' );
		if ( 'e-div-block' === $type && ! in_array( $display, array( 'flex', 'inline-flex', 'grid' ), true ) ) {
			return true; // Un bloque normal: lo suyo va uno debajo de otro.
		}
		return in_array( $type, array( 'e-flexbox', 'e-div-block' ), true ) && 0 === strpos( self::prop( $node, 'flex-direction' ), 'column' ) && 'grid' !== $display;
	}

	/** El valor de una propiedad en los estilos locales de un elemento atómico (en ese punto de quiebre), como texto. */
	private static function prop( array $node, $name, $breakpoint = 'desktop' ) {
		foreach ( (array) ( $node['styles'] ?? array() ) as $style ) {
			foreach ( (array) ( is_array( $style ) ? ( $style['variants'] ?? array() ) : array() ) as $variant ) {
				if ( is_array( $variant ) && $breakpoint === (string) ( $variant['meta']['breakpoint'] ?? 'desktop' ) && empty( $variant['meta']['state'] ) && isset( $variant['props'][ $name ] ) ) {
					$value = $variant['props'][ $name ];
					$value = is_array( $value ) ? ( $value['value'] ?? '' ) : $value;
					return is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );
				}
			}
		}
		return '';
	}

	/** El ancla (id de HTML) de un elemento, o ''. */
	public static function anchor( array $node ) {
		$s  = (array) ( $node['settings'] ?? array() );
		$id = $s['_element_id'] ?? ( $s['_cssid'] ?? '' );
		$id = is_array( $id ) ? ( $id['value'] ?? '' ) : $id;
		return is_string( $id ) ? trim( $id ) : '';
	}

	/**
	 * En qué pantallas está oculto un elemento, con las claves del constructor clásico (`hide_mobile` => 'hidden-mobile').
	 * Un atómico oculta con `display: none` en un punto de quiebre: escritorio manda hacia abajo salvo que otro lo cambie.
	 */
	public static function hidden( array $node ) {
		$s   = (array) ( $node['settings'] ?? array() );
		$out = array();
		foreach ( self::HIDE_KEYS as $key ) {
			if ( ! empty( $s[ $key ] ) && is_string( $s[ $key ] ) ) {
				$out[ $key ] = $s[ $key ];
			}
		}
		if ( ! empty( $node['styles'] ) ) {
			$off = 'none' === self::prop( $node, 'display', 'desktop' );
			if ( $off ) {
				$out['hide_desktop'] = 'hidden-desktop';
			}
			foreach ( array( 'tablet' => 'hide_tablet', 'mobile' => 'hide_mobile' ) as $point => $key ) {
				$here = self::prop( $node, 'display', $point );
				$off  = '' === $here ? $off : 'none' === $here;
				if ( $off ) {
					$out[ $key ] = 'hidden-' . $point;
				}
			}
		}
		return $out;
	}

	/** El ancho propio de un elemento, en %, o 0 si no lo dice. */
	public static function own_width( array $node ) {
		$s = (array) ( $node['settings'] ?? array() );
		if ( 'column' === ( $node['elType'] ?? '' ) ) {
			return (float) ( ! empty( $s['_inline_size'] ) ? $s['_inline_size'] : ( $s['_column_size'] ?? 100 ) );
		}
		if ( 'container' === ( $node['elType'] ?? '' ) ) {
			return is_array( $s['width'] ?? null ) && '%' === ( $s['width']['unit'] ?? '' ) ? (float) ( $s['width']['size'] ?? 0 ) : 0.0;
		}
		$size = json_decode( self::prop( $node, 'width' ), true );
		return is_array( $size ) && '%' === ( $size['unit'] ?? '' ) && is_numeric( $size['size'] ?? null ) ? (float) $size['size'] : 0.0;
	}

	/** El color de fondo propio de un elemento, o ''. */
	public static function own_background( array $node ) {
		return self::background( $node, '' );
	}

	/**
	 * Dónde está un elemento: él, su contenedor, qué parte del ancho de la página le toca y el color de fondo más
	 * cercano que lo rodea ('' si ninguno lo dice).
	 *
	 * @return array{node:array,parent:?array,width:float,bg:string}|null
	 */
	public static function locate( array $tree, $id, $parent = null, $width = 1.0, $bg = '' ) {
		foreach ( $tree as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			if ( '' !== (string) $id && (string) ( $node['id'] ?? '' ) === (string) $id ) {
				return array( 'node' => $node, 'parent' => $parent, 'width' => $width, 'bg' => $bg );
			}
			$own   = self::own_width( $node );
			$found = self::locate( self::children( $node ), $id, $node, $own > 0 && $own <= 100 ? $width * $own / 100 : $width, self::background( $node, $bg ) );
			if ( $found ) {
				return $found;
			}
		}
		return null;
	}

	/** Cuántos elementos del documento tienen ese id (debe ser uno para cambiarlo sin tocar otro). */
	public static function count_id( array $tree, $id ) {
		$n = 0;
		foreach ( $tree as $node ) {
			if ( is_array( $node ) ) {
				$n += ( (string) ( $node['id'] ?? '' ) === (string) $id ? 1 : 0 ) + self::count_id( self::children( $node ), $id );
			}
		}
		return $n;
	}

	private static function background( array $node, $inherited ) {
		$s   = (array) ( $node['settings'] ?? array() );
		$hex = is_string( $s['background_color'] ?? null ) && empty( $s['__globals__']['background_color'] ) ? $s['background_color'] : '';
		if ( '' === $hex && preg_match( '/#[0-9a-f]{6}\b/i', self::prop( $node, 'background' ) . self::prop( $node, 'background-color' ), $m ) ) {
			$hex = $m[0];
		}
		return '' !== $hex ? $hex : $inherited;
	}

	/**
	 * Cambia elementos por otros en cualquier nivel: id => los que van en su lugar (ninguno: se quita). Quien llama
	 * comprueba antes que cada id es único (count_id()).
	 */
	public static function swap( array $tree, array $map ) {
		$out = array();
		foreach ( $tree as $node ) {
			$id = is_array( $node ) ? (string) ( $node['id'] ?? '' ) : '';
			if ( '' !== $id && array_key_exists( $id, $map ) ) {
				$out = array_merge( $out, array_values( $map[ $id ] ) );
				continue;
			}
			if ( is_array( $node ) && ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$node['elements'] = self::swap( $node['elements'], $map );
			}
			$out[] = $node;
		}
		return $out;
	}

	/** Cómo se dice una pieza que impide tocar la sección. */
	private static function word( $type ) {
		return self::WORDS[ (string) $type ] ?? 'otra pieza que no es de una tarjeta';
	}

	private static function children( array $node ) {
		return is_array( $node['elements'] ?? null ) ? array_values( array_filter( $node['elements'], 'is_array' ) ) : array();
	}
}
