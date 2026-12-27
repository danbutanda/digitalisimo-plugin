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
	const DATE       = '/\b\d{1,2}[\/.-]\d{1,2}[\/.-]\d{2,4}\b|\b(ene|feb|mar|abr|may|jun|jul|ago|sep|oct|nov|dic|jan|apr|aug|dec)[a-z]*\.?\s+\d{1,2}\b|\b\d{1,2}\s+(de\s+)?(ene|feb|mar|abr|may|jun|jul|ago|sep|oct|nov|dic|jan|apr|aug|dec)[a-z]*/iu';
	/** Cómo se dice lo que impide tocar una sección. */
	const WORDS      = array( 'heading' => 'un título', 'e-heading' => 'un título', 'text-editor' => 'un texto', 'e-paragraph' => 'un texto', 'button' => 'un botón', 'e-button' => 'un botón', 'image' => 'una imagen', 'e-image' => 'una imagen', 'image-box' => 'una imagen con texto', 'container' => 'otro bloque', 'section' => 'otro bloque', 'column' => 'otro bloque', 'e-flexbox' => 'otro bloque', 'e-div-block' => 'otro bloque', 'form' => 'un formulario', 'video' => 'un video', 'shortcode' => 'un código corto', 'html' => 'un código', 'google_maps' => 'un mapa', 'icon-list' => 'una lista', 'testimonial' => 'un testimonio', 'image-carousel' => 'un carrusel', 'social-icons' => 'los íconos de redes', 'countdown' => 'un contador', 'global' => 'un elemento global', 'e-component' => 'un componente', 'template' => 'una plantilla', 'icon-box' => 'una caja con ícono', 'call-to-action' => 'un llamado a la acción', 'nav-menu' => 'un menú' );
	/** Tope de elementos de un documento que se analizan (uno más grande no se analiza: se dice). */
	const MAX_NODES  = 6000;

	/** @var array<int,array> Lo que tiene cada elemento con lo que lleva dentro (por su número de orden). */
	private static $memo = array();
	/** @var callable|null */
	private static $resolve = null;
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
	 * @return array<int,array{title:string,parts:string[],cards:int,posts:int[],type:string,image:bool,excerpt:bool,date:bool,extras:string[],layout:string,columns:int,framed:bool,title_px:int,image_id:int,hidden:string}>
	 */
	public static function find( array $tree, $resolve = null, &$rejected = array() ) {
		self::$memo    = array();
		self::$ids     = array();
		self::$resolve = is_callable( $resolve ) ? $resolve : null;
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
		$out  = array( 'images' => 0, 'titles' => array(), 'texts' => array(), 'links' => array(), 'pieces' => array(), 'foreign' => '', 'own' => false );
		if ( 'widget' === $el ) {
			$out['own'] = '' !== self::anchor( $node ) || (bool) self::hidden( $node );
			$known      = array_merge( self::HEADINGS, self::IMAGES, self::BOXES, self::TEXTS, self::BUTTONS, self::SEPARATORS );
			if ( ! in_array( $type, $known, true ) ) {
				$out['foreign'] = '' !== $type ? $type : 'widget';
			} elseif ( ! in_array( $type, self::SEPARATORS, true ) ) {
				$out['pieces'][] = $type;
			}
			if ( in_array( $type, self::IMAGES, true ) || in_array( $type, self::BOXES, true ) ) {
				$out['images'] = 1;
			}
			$own             = $node;
			$own['elements'] = array();
			$out['texts']    = class_exists( 'Digitalisimo_AI_Dynamic_List' ) ? Digitalisimo_AI_Dynamic_List::texts( $own ) : array();
			if ( in_array( $type, self::HEADINGS, true ) || in_array( $type, self::BOXES, true ) ) {
				$out['titles'] = array_slice( $out['texts'], 0, 1 ) ?: array( '' );
			} elseif ( is_string( $s['editor'] ?? null ) && preg_match_all( '#<h[1-6]\b[^>]*>(.*?)</h[1-6]>#is', $s['editor'], $m ) ) {
				$out['titles'] = array_map(
					function ( $t ) {
						return trim( wp_strip_all_tags( $t ) );
					},
					$m[1]
				);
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
				} elseif ( is_string( $value ) && in_array( (string) $key, array( 'editor', 'paragraph' ), true ) && preg_match_all( '/<a\b[^>]*href=["\']([^"\']+)["\']/i', $value, $m ) ) {
					$out['links'] = array_merge( $out['links'], $m[1] );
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
			$out['own'] = '' !== self::anchor( $node ) || (bool) self::hidden( $node );
		}
		foreach ( self::children( $node ) as $kid ) {
			$f               = self::facts( $kid );
			$out['images'] += $f['images'];
			$out['foreign']  = '' !== $out['foreign'] ? $out['foreign'] : $f['foreign'];
			$out['own']      = $out['own'] || $f['own'];
			foreach ( array( 'titles', 'texts', 'links', 'pieces' ) as $key ) {
				$out[ $key ] = array_merge( $out[ $key ], $f[ $key ] );
			}
		}
		if ( $k ) {
			self::$memo[ $k ] = $out;
		}
		return $out;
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
		if ( $f['own'] ) {
			return array( 'why' => 'sus tarjetas tienen ajustes propios (un ancla o estar ocultas en algún dispositivo) que se perderían' );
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

	private static function is_separator( array $node ) {
		return 'widget' === ( $node['elType'] ?? '' ) && in_array( (string) ( $node['widgetType'] ?? '' ), self::SEPARATORS, true );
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
			if ( null === $inner || '' !== self::anchor( $kid ) || self::hidden( $kid ) ) {
				return null;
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
		foreach ( $nodes as $i => $node ) {
			if ( self::is_separator( $node ) ) {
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
			// Sin ajustes propios que se perderían al juntarlo con otro: ni ancla, ni oculto en algún dispositivo, ni fondo.
			$plain = '' === self::anchor( $node ) && ! self::hidden( $node ) && '' === self::own_background( $node );
			if ( self::is_card( $node ) ) {
				if ( null !== $open && $plain && $found[ $open ]['plain'] && in_array( (string) ( $node['elType'] ?? '' ), self::HOLDERS, true ) ) {
					// La última fila de una rejilla, con una sola tarjeta: va con las filas de arriba.
					$found[ $open ]['nodes'][] = $node;
					$found[ $open ]['cards'][] = $node;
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
					$found[ $open ]['nodes'][] = $node;
					$found[ $open ]['cards']   = array_merge( $found[ $open ]['cards'], $cards );
				} elseif ( null !== $open && ! self::twins( $found[ $open ]['nodes'][0], $node ) ) {
					// Varias filas seguidas con ajustes propios (fondo, ancla): juntarlas en una lista perdería esos ajustes
					// y dejarlas aparte repetiría las mismas publicaciones en cada fila.
					$found[ $open ]['dead'] = 'sus tarjetas van en varios bloques seguidos con ajustes propios (fondo, ancla u ocultos en algún dispositivo): no se pueden juntar en una sola lista sin perderlos';
				} else {
					$twin    = null !== $open; // La misma sección para la otra pantalla: con ella el título ya dio todo lo suyo.
					$found[] = array( 'title' => $title, 'parent' => $parent, 'nodes' => array( $node ), 'cards' => $cards, 'holder' => true, 'plain' => $plain, 'dead' => '' );
					$open    = $twin ? null : count( $found ) - 1;
					$title   = $twin ? '' : $title;
					$used    = true;
				}
				continue; // El título sigue valiendo para el contenedor siguiente (otra fila, o la versión de celular de la sección).
			}
			$open = null;
			if ( self::children( $node ) ) {
				self::walk( self::children( $node ), $node, $used ? '' : $title, $found, $rejected );
				self::reject_if_cards( $node, $used ? '' : $title, $rejected );
			}
			$title = '';
		}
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
			foreach ( $f['texts'] as $text ) {
				$row['date']    = $row['date'] || ( mb_strlen( $text ) < 40 && preg_match( self::DATE, $text ) );
				$row['excerpt'] = $row['excerpt'] || ( ! in_array( $text, $f['titles'], true ) && mb_strlen( $text ) >= 60 );
				if ( ! in_array( $text, $f['titles'], true ) && mb_strlen( $text ) < 60 && preg_match( '/[$€£]\s?\d|\d\s?(mxn|usd|eur|pesos)\b/iu', $text ) ) {
					$row['extras'][] = 'precio';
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
			if ( 0 === $out['title_px'] && ( in_array( $type, self::HEADINGS, true ) || in_array( $type, self::BOXES, true ) ) ) {
				$key  = in_array( $type, self::BOXES, true ) ? 'title_typography_font_size' : 'typography_font_size';
				$size = is_array( $set[ $key ] ?? null ) ? $set[ $key ] : json_decode( self::prop( $node, 'font-size' ), true );
				if ( is_array( $size ) && 'px' === (string) ( $size['unit'] ?? 'px' ) && is_numeric( $size['size'] ?? null ) ) {
					$out['title_px'] = (int) round( (float) $size['size'] );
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
