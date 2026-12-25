<?php
defined( 'ABSPATH' ) || exit;

/**
 * Encuentra en un documento del constructor las secciones armadas con tarjetas escritas a mano (un título y, debajo,
 * varias tarjetas con su foto, su título y su enlace), para que `digitalisimo-ia/dynamic-list` (action convert) las
 * cambie por listados que se actualizan solos. Sólo lee el árbol: no toca WordPress ni guarda nada.
 *
 * Sirve con elementos clásicos (secciones y columnas, contenedores) y atómicos (V4), a cualquier profundidad:
 * - una tarjeta es el elemento más grande con una sola foto, como mucho un título y algún texto; sin fotos, dos o más
 *   hermanos seguidos con un título enlazado cada uno;
 * - una sección (bloque) es un título seguido de esas tarjetas; lo que se cambia (`parts`) son sólo las tarjetas, o el
 *   contenedor que no lleva otra cosa: el título, los botones y lo demás de la sección se quedan donde están;
 * - `parts` es siempre un tramo seguido de hermanos, así deshacer deja el orden exacto;
 * - de cada bloque se lee también su acomodo, para que el listado que lo sustituye se vea igual: cuántas tarjetas van
 *   por fila (`columns`), si tienen marco (`framed`), el tamaño de su título (`title_px`) y su foto (`image_id`).
 */
final class Digitalisimo_AI_Fixed_Cards {
	const HEADINGS = array( 'heading', 'e-heading', 'animated-headline', 'digitalisimo-advanced-heading' );
	/** Widgets que ya traen su título (y su foto). */
	const BOXES    = array( 'image-box', 'call-to-action', 'icon-box', 'flip-box' );
	const IMAGES   = array( 'image', 'e-image', 'image-box' );
	/** Lo que ya es un listado: nunca se toma por tarjeta ni se quita. */
	const DYNAMIC  = '/(^|-)(posts|loop|portfolio|products|archive|taxonomy-filter)(-|$)/';
	const DATE     = '/\b\d{1,2}[\/.-]\d{1,2}[\/.-]\d{2,4}\b|\b(ene|feb|mar|abr|may|jun|jul|ago|sep|oct|nov|dic|jan|apr|aug|dec)[a-z]*\.?\s+\d{1,2}\b|\b\d{1,2}\s+(de\s+)?(ene|feb|mar|abr|may|jun|jul|ago|sep|oct|nov|dic|jan|apr|aug|dec)[a-z]*/iu';

	/**
	 * Los bloques de tarjetas fijas, en el orden de la página.
	 *
	 * @return array<int,array{title:string,parts:string[],cards:int,links:string[],image:bool,excerpt:bool,date:bool,layout:string,columns:int,framed:bool,title_px:int,image_id:int}>
	 */
	public static function find( array $tree ) {
		$ctx = array( 'title' => '', 'open' => null, 'blocks' => array() );
		self::scan( array_values( array_filter( $tree, 'is_array' ) ), null, $ctx );
		$out = array();
		foreach ( $ctx['blocks'] as $block ) {
			if ( $block['cards'] < 2 ) {
				continue;
			}
			$cards = array();
			foreach ( $block['nodes'] as $node ) {
				self::cards( $node, $cards, $block['weak'] );
			}
			$row = array( 'title' => $block['title'], 'parts' => array(), 'cards' => $block['cards'], 'links' => array(), 'image' => false, 'excerpt' => false, 'date' => false, 'layout' => '' );
			foreach ( $block['nodes'] as $node ) {
				$row['parts'][] = (string) $node['id'];
			}
			foreach ( $cards as $card ) {
				$f              = self::facts( $card );
				$row['image']   = $row['image'] || $f['images'] > 0;
				$row['links']   = array_merge( $row['links'], array_slice( array_values( array_unique( $f['links'] ) ), 0, 1 ) );
				foreach ( $f['texts'] as $text ) {
					$row['date']    = $row['date'] || ( mb_strlen( $text ) < 40 && preg_match( self::DATE, $text ) );
					$row['excerpt'] = $row['excerpt'] || ( ! in_array( $text, $f['titles'], true ) && mb_strlen( $text ) >= 60 );
				}
			}
			$row['layout']  = ! $row['image'] ? 'headlines' : self::layout( $block, $cards );
			$row['columns'] = 'featured' === $row['layout'] || 'list' === $row['layout'] ? 1 : self::per_row( $block, $tree );
			$row           += self::style_of( $cards[0] );
			$out[]          = $row;
		}
		return $out;
	}

	/** Recorre hermanos: cada título abre un bloque y las tarjetas que lo siguen, seguidas, son suyas. */
	private static function scan( array $nodes, $parent, array &$ctx ) {
		$last = -2;
		foreach ( $nodes as $i => $node ) {
			$f    = self::facts( $node );
			$weak = self::weak( $nodes, $i );
			$c    = $weak ? array( 'n' => 1, 'clean' => true ) : self::cover( $node );
			$ok   = '' !== (string) ( $node['id'] ?? '' ) && $c['clean'] && ( $c['n'] >= 2 || ( 1 === $c['n'] && null !== $parent ) );
			if ( $ok ) {
				$open = $ctx['open'];
				if ( null !== $open && $last >= 0 && $ctx['blocks'][ $open ]['parent'] === $parent ) {
					// Lo que quedó en medio sin texto ni foto (un separador) va con ellas: el tramo se quita y se repone entero.
					for ( $k = $last + 1; $k <= $i; $k++ ) {
						$ctx['blocks'][ $open ]['nodes'][] = $nodes[ $k ];
					}
					$ctx['blocks'][ $open ]['cards'] += $c['n'];
				} else {
					$ctx['blocks'][] = array( 'title' => $ctx['title'], 'parent' => $parent, 'nodes' => array( $node ), 'cards' => $c['n'], 'weak' => $weak );
					$ctx['open']     = count( $ctx['blocks'] ) - 1;
					$ctx['title']    = '';
				}
				$last = $i;
				continue;
			}
			if ( ! $f['texts'] && ! $f['images'] && ! $f['dynamic'] ) {
				continue; // Un separador no cierra el bloque.
			}
			$last        = -2;
			$ctx['open'] = null;
			if ( $f['dynamic'] && ! self::children( $node ) ) {
				$ctx['title'] = '';
			} elseif ( $f['titles'] && ! $f['images'] && ! $f['dynamic'] && 0 === $c['n'] ) {
				$ctx['title'] = (string) $f['titles'][0];
			} elseif ( 1 === $c['n'] && $c['clean'] ) {
				$ctx['title'] = ''; // Una sección suelta con una foto y un título (una portada, un aviso): no es una tarjeta.
			} elseif ( self::children( $node ) ) {
				self::scan( self::children( $node ), (string) ( $node['id'] ?? '' ), $ctx );
				$ctx['open'] = null;
			}
		}
	}

	/** ¿Una tarjeta con foto? El elemento más grande con una sola foto, como mucho un título y algún texto. */
	private static function strong( array $f ) {
		return ! $f['dynamic'] && 1 === $f['images'] && count( $f['titles'] ) <= 1 && (bool) $f['texts'];
	}

	/** ¿Una tarjeta sin foto? Un contenedor con un solo título y un enlace, junto a otro igual. */
	private static function weak( array $nodes, $i ) {
		$is = function ( $node ) {
			if ( ! is_array( $node ) || ! self::children( $node ) ) {
				return false;
			}
			$f = self::facts( $node );
			return ! $f['dynamic'] && 0 === $f['images'] && 1 === count( $f['titles'] ) && (bool) $f['links'];
		};
		return $is( $nodes[ $i ] ?? null ) && ( $is( $nodes[ $i - 1 ] ?? null ) || $is( $nodes[ $i + 1 ] ?? null ) );
	}

	/** Cuántas tarjetas lleva un elemento y si no lleva nada más (`clean`). */
	private static function cover( array $node ) {
		$f = self::facts( $node );
		if ( self::strong( $f ) ) {
			return array( 'n' => 1, 'clean' => true );
		}
		$kids = self::children( $node );
		$own  = ! $kids && ( $f['texts'] || $f['images'] );
		$out  = array( 'n' => 0, 'clean' => ! $own && ! $f['dynamic'] );
		foreach ( $kids as $i => $kid ) {
			$c            = self::weak( $kids, $i ) ? array( 'n' => 1, 'clean' => true ) : self::cover( $kid );
			$out['n']    += $c['n'];
			$out['clean'] = $out['clean'] && $c['clean'];
		}
		return $out;
	}

	/** Las tarjetas que hay en un elemento. */
	private static function cards( array $node, array &$out, $weak = false ) {
		if ( $weak || self::strong( self::facts( $node ) ) ) {
			$out[] = $node;
			return;
		}
		$kids = self::children( $node );
		foreach ( $kids as $i => $kid ) {
			self::cards( $kid, $out, self::weak( $kids, $i ) );
		}
	}

	/** Lo que tiene un elemento con todo lo que lleva dentro. */
	private static function facts( array $node ) {
		$type = (string) ( $node['widgetType'] ?? '' );
		$s    = is_array( $node['settings'] ?? null ) ? $node['settings'] : array();
		$out  = array( 'images' => 0, 'titles' => array(), 'texts' => array(), 'links' => array(), 'dynamic' => '' !== $type && (bool) preg_match( self::DYNAMIC, $type ) || 0 === strpos( (string) ( $node['elType'] ?? '' ), 'e-collection-loop' ) );
		$bg   = is_array( $s['background_image'] ?? null ) ? (string) ( $s['background_image']['url'] ?? '' ) : '';
		if ( in_array( $type, self::IMAGES, true ) || '' !== $bg || ( 'call-to-action' === $type && ! empty( $s['bg_image']['url'] ) ) || false !== strpos( (string) wp_json_encode( $node['styles'] ?? array() ), '"image-src"' ) ) {
			$out['images'] = 1;
		}
		$own          = $node;
		$own['elements'] = array();
		$out['texts'] = Digitalisimo_AI_Dynamic_List::texts( $own );
		if ( in_array( $type, self::HEADINGS, true ) || in_array( $type, self::BOXES, true ) ) {
			$out['titles'] = array_slice( $out['texts'], 0, 1 );
		} elseif ( is_string( $s['editor'] ?? null ) && preg_match_all( '#<h[1-6]\b[^>]*>(.*?)</h[1-6]>#is', $s['editor'], $m ) ) {
			$out['titles'] = array_map( function ( $t ) { return trim( wp_strip_all_tags( $t ) ); }, $m[1] );
		}
		foreach ( $s as $key => $value ) {
			if ( preg_match( '/link$/', (string) $key ) && is_array( $value ) ) {
				array_walk_recursive(
					$value,
					function ( $leaf ) use ( &$out ) {
						if ( is_string( $leaf ) && preg_match( '#^(https?://|/|\?)#i', $leaf ) ) {
							$out['links'][] = $leaf;
						}
					}
				);
			} elseif ( is_string( $value ) && in_array( (string) $key, array( 'editor', 'html' ), true ) && preg_match_all( '/<a\b[^>]*href=["\']([^"\']+)["\']/i', $value, $m ) ) {
				$out['links'] = array_merge( $out['links'], $m[1] );
			}
		}
		foreach ( self::children( $node ) as $kid ) {
			$k               = self::facts( $kid );
			$out['images'] += $k['images'];
			$out['dynamic']  = $out['dynamic'] || $k['dynamic'];
			foreach ( array( 'titles', 'texts', 'links' ) as $key ) {
				$out[ $key ] = array_merge( $out[ $key ], $k[ $key ] );
			}
		}
		return $out;
	}

	/**
	 * El diseño más parecido al de las tarjetas: una grande y varias chicas; por renglón con la foto a un lado (si cada
	 * tarjeta ya la tenía a un lado); o tarjetas en filas, con las columnas del original (per_row()).
	 */
	private static function layout( array $block, array $cards ) {
		$first = $block['nodes'][0];
		$kids  = self::children( $first );
		if ( 1 === count( $block['nodes'] ) && 2 === count( $kids ) && $block['cards'] >= 3 ) {
			$n = array( self::cover( $kids[0] )['n'], self::cover( $kids[1] )['n'] );
			if ( 1 === min( $n ) && max( $n ) >= 2 ) {
				return 'featured';
			}
		}
		$card = $cards[0];
		$side = self::children( $card ) && ! self::stacked( $card ) && 0 === self::grid_columns( $card ) && 'section' !== ( $card['elType'] ?? '' );
		return $side && 1 === self::per_row( $block, array() ) ? 'list' : 'grid';
	}

	/** Cuántas tarjetas van por fila en el original (1: una debajo de otra). */
	private static function per_row( array $block, array $tree ) {
		$nodes = $block['nodes'];
		$cards = array();
		foreach ( $nodes as $i => $node ) {
			if ( $block['weak'] ? self::weak( $nodes, $i ) : self::strong( self::facts( $node ) ) ) {
				$cards[] = $node;
			}
		}
		if ( $cards ) {
			// Las tarjetas van sueltas junto al título: manda el contenedor de todas.
			$at = null !== $block['parent'] && $tree ? self::locate( $tree, $block['parent'] ) : null;
			return self::row_of( $at ? $at['node'] : null, $cards );
		}
		return self::rows( $nodes[0] );
	}

	/** Baja por los contenedores hasta la primera fila de tarjetas y dice cuántas lleva. */
	private static function rows( array $node, $depth = 0 ) {
		$kids  = self::children( $node );
		$cards = array();
		$with  = array();
		foreach ( $kids as $i => $kid ) {
			if ( self::weak( $kids, $i ) || self::strong( self::facts( $kid ) ) ) {
				$cards[] = $kid;
			} elseif ( self::cover( $kid )['n'] > 0 ) {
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
	 * Cómo es una tarjeta: si tiene marco (fondo, borde o sombra propios), el tamaño en px del título (0 si no lo dice)
	 * y el adjunto de su foto (0 si no es de la biblioteca).
	 *
	 * @return array{framed:bool,title_px:int,image_id:int}
	 */
	private static function style_of( array $card ) {
		$s      = (array) ( $card['settings'] ?? array() );
		$framed = in_array( (string) ( $s['background_background'] ?? '' ), array( 'classic', 'gradient' ), true ) || '' !== (string) ( $s['border_border'] ?? '' ) || 'yes' === (string) ( $s['box_shadow_box_shadow_type'] ?? '' );
		foreach ( array( 'background', 'background-color', 'border', 'border-width', 'box-shadow' ) as $name ) {
			$framed = $framed || ! in_array( self::prop( $card, $name ), array( '', 'null', 'none', '[]' ), true );
		}
		$out  = array( 'framed' => $framed, 'title_px' => 0, 'image_id' => 0 );
		$walk = function ( array $node ) use ( &$walk, &$out ) {
			$type = (string) ( $node['widgetType'] ?? '' );
			$set  = (array) ( $node['settings'] ?? array() );
			if ( 0 === $out['title_px'] && ( in_array( $type, self::HEADINGS, true ) || 'image-box' === $type ) ) {
				$key  = 'image-box' === $type ? 'title_typography_font_size' : 'typography_font_size';
				$size = is_array( $set[ $key ] ?? null ) ? $set[ $key ] : json_decode( self::prop( $node, 'font-size' ), true );
				if ( is_array( $size ) && 'px' === (string) ( $size['unit'] ?? 'px' ) && is_numeric( $size['size'] ?? null ) ) {
					$out['title_px'] = (int) round( (float) $size['size'] );
				}
			}
			if ( 0 === $out['image_id'] && in_array( $type, self::IMAGES, true ) && is_array( $set['image'] ?? null ) ) {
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

	/** El valor de una propiedad en los estilos locales (escritorio) de un elemento atómico, como texto. */
	private static function prop( array $node, $name ) {
		foreach ( (array) ( $node['styles'] ?? array() ) as $style ) {
			foreach ( (array) ( is_array( $style ) ? ( $style['variants'] ?? array() ) : array() ) as $variant ) {
				if ( is_array( $variant ) && 'desktop' === (string) ( $variant['meta']['breakpoint'] ?? 'desktop' ) && empty( $variant['meta']['state'] ) && isset( $variant['props'][ $name ] ) ) {
					$value = $variant['props'][ $name ];
					$value = is_array( $value ) ? ( $value['value'] ?? '' ) : $value;
					return is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );
				}
			}
		}
		return '';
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

	private static function background( array $node, $inherited ) {
		$s   = (array) ( $node['settings'] ?? array() );
		$hex = is_string( $s['background_color'] ?? null ) && empty( $s['__globals__']['background_color'] ) ? $s['background_color'] : '';
		if ( '' === $hex && preg_match( '/#[0-9a-f]{6}\b/i', self::prop( $node, 'background' ) . self::prop( $node, 'background-color' ), $m ) ) {
			$hex = $m[0];
		}
		return '' !== $hex ? $hex : $inherited;
	}

	/** Cambia elementos por otros en cualquier nivel: id => los que van en su lugar (ninguno: se quita). */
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

	private static function children( array $node ) {
		return is_array( $node['elements'] ?? null ) ? array_values( array_filter( $node['elements'], 'is_array' ) ) : array();
	}
}
