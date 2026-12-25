<?php
defined( 'ABSPATH' ) || exit;

/**
 * La biblioteca de secciones del sitio desde cero (docs/ASSISTANT.md, «Sitio desde cero», «El diseño»): portada, banda
 * de página, beneficios, servicios en tarjetas, presentación, proceso, galería, cifras, testimonios, equipo, precios,
 * llamada a la acción, preguntas, contacto con mapa, horario y ubicación, productos, encabezado y pie, cada una con
 * varias variantes (Site_Design::VARIANTS). Arma nodos que pinta Digitalisimo_AI_Site_Layout.
 *
 * Contenido sólo real: los textos (Site_Texts, de la IA o de base) y los datos del perfil. Una sección sin datos se
 * omite (testimonios y equipo sólo con lo que escribió la persona, cifras sólo con números que salen de sus datos,
 * mapa sólo con dirección, precios sólo con los que dio la persona). Cada foto la decide Site_Design::allocate(): una
 * sección sin foto usa su versión con degradado, forma e ícono de la paleta.
 */
final class Digitalisimo_AI_Site_Sections {
	/** Ícono principal y de tarjetas por familia (y por giro cuando hay uno más claro). */
	const ICONS = array(
		'salud'       => array( 'medkit', 'calendar', 'heart', 'shield', 'user', 'check' ),
		'restaurante' => array( 'utensils', 'mug', 'truck', 'calendar', 'star', 'heart' ),
		'belleza'     => array( 'cut', 'spa', 'star', 'heart', 'calendar', 'check' ),
		'profesional' => array( 'balance', 'briefcase', 'file', 'handshake', 'shield', 'check' ),
		'industrial'  => array( 'hardhat', 'tools', 'truck', 'shield', 'bolt', 'check' ),
		'tienda'      => array( 'bag', 'tag', 'truck', 'star', 'heart', 'check' ),
		'educacion'   => array( 'graduate', 'book', 'users', 'calendar', 'star', 'check' ),
		'hogar'       => array( 'wrench', 'home', 'tools', 'bolt', 'shield', 'check' ),
		'turismo'     => array( 'bed', 'map', 'star', 'leaf', 'mug', 'check' ),
		'tecnologia'  => array( 'laptop', 'chip', 'bolt', 'shield', 'users', 'check' ),
		'gimnasio'    => array( 'dumbbell', 'bolt', 'heart', 'users', 'calendar', 'check' ),
		'general'     => array( 'star', 'handshake', 'heart', 'check', 'calendar', 'shield' ),
	);
	const GIRO_ICON = array( 'dental' => 'tooth', 'veterinaria' => 'paw', 'hotel' => 'bed', 'taller' => 'wrench', 'inmobiliaria' => 'home', 'escuela' => 'graduate' );

	/** @var string */
	private $page;
	/** @var array */
	private $p;
	/** @var array Los textos de esta página (con los de base debajo). */
	private $t;
	/** @var array Todos los textos (para usar los de otra página: servicios, preguntas). */
	private $all;
	/** @var array */
	private $style;
	/** @var array */
	private $ctx;

	private function __construct( $page, array $profile, array $texts, array $ctx ) {
		$this->page  = $page;
		$this->p     = $profile;
		$this->ctx   = $ctx + array( 'images' => array(), 'gallery' => array(), 'urls' => array(), 'store' => false );
		$this->style = (array) ( $ctx['style'] ?? Digitalisimo_AI_Site_Design::style( $profile ) );
		// Los textos de base de todas las páginas del plan (y de Servicios y Preguntas, que la portada también usa).
		$pages       = array_values( array_intersect( array_keys( Digitalisimo_AI_Site_Profile::PAGES ), array_merge( Digitalisimo_AI_Site_Profile::pages( $profile ), array( $page, 'servicios', 'preguntas' ) ) ) );
		$base        = Digitalisimo_AI_Site_Texts::fallback( $profile, $pages );
		$all         = (array) ( $ctx['all'] ?? array() );
		foreach ( $base as $k => $v ) {
			$all[ $k ] = self::fill( (array) $v, (array) ( $all[ $k ] ?? array() ) );
		}
		$all[ $page ] = self::fill( (array) ( $all[ $page ] ?? array() ), $texts );
		$this->all    = $all;
		$this->t      = $all[ $page ];
	}

	/** Lo dado encima de lo de base (lo vacío deja lo de base). */
	private static function fill( array $base, array $given ) {
		foreach ( $given as $k => $v ) {
			if ( '' !== $v && array() !== $v && null !== $v ) {
				$base[ $k ] = $v;
			}
		}
		return $base;
	}

	/* ------------------------------------------------------------------ */
	/* Páginas.                                                             */
	/* ------------------------------------------------------------------ */

	public static function page( $key, array $profile, array $texts, array $ctx = array() ) {
		return ( new self( $key, $profile, $texts, $ctx ) )->build();
	}

	private function build() {
		$recipe  = Digitalisimo_AI_Site_Design::recipe( $this->page, $this->p );
		$gallery = (array) ( $this->ctx['gallery'] ?? array() );
		// Las fotos que tocaron a esta página para galería siempre se muestran (ninguna foto de la persona se queda fuera).
		if ( $gallery && ! in_array( 'galeria', $recipe, true ) ) {
			array_splice( $recipe, max( 1, count( $recipe ) - 1 ), 0, array( 'galeria' ) );
		}
		$out  = array();
		$used = array();
		foreach ( $recipe as $name ) {
			$sec = $this->section( $name );
			if ( $sec ) {
				$out[]  = $sec;
				$used[] = $name;
			}
		}
		list( $min, $max ) = Digitalisimo_AI_Site_Design::size( $this->page, $this->p );
		$level             = Digitalisimo_AI_Site_Profile::level( $this->p, $this->page );
		foreach ( 'esencial' === $level ? array() : Digitalisimo_AI_Site_Design::RESERVE as $name ) {
			if ( count( $out ) >= $min ) {
				break;
			}
			if ( in_array( $name, $used, true ) ) {
				continue;
			}
			$sec = $this->section( $name );
			if ( $sec ) {
				$out[]  = $sec;
				$used[] = $name;
			}
		}
		// En el orden de una página de venta; si sobran, se quitan las opcionales del final (nunca la portada, lo
		// principal de la página, la oferta, las preguntas ni el cierre).
		$rank = array_flip( Digitalisimo_AI_Site_Design::ORDER );
		usort(
			$out,
			function ( $a, $b ) use ( $rank ) {
				return ( $rank[ $a['name'] ] ?? 90 ) - ( $rank[ $b['name'] ] ?? 90 );
			}
		);
		// Esencial: la quinta sección de Inicio es sólo para la galería de las fotos que sobran.
		if ( 'esencial' === $level && 'inicio' === $this->page && ! in_array( 'galeria', array_column( $out, 'name' ), true ) ) {
			$max = min( $max, 4 );
		}
		for ( $i = count( $out ) - 1; count( $out ) > $max && $i >= 0; $i-- ) {
			if ( ! in_array( $out[ $i ]['name'], Digitalisimo_AI_Site_Design::KEEP, true ) ) {
				array_splice( $out, $i, 1 );
			}
		}
		// Si aún sobran (nivel Esencial), se quitan del final hacia atrás, menos la portada y el cierre.
		for ( $i = count( $out ) - 2; count( $out ) > $max && $i > 0; $i-- ) {
			if ( ! in_array( $out[ $i ]['name'], array( 'hero', 'page_hero', 'cta', 'detalle', 'legal', 'galeria' ), true ) ) {
				array_splice( $out, $i, 1 );
			}
		}
		$out = array_values( $out );
		// Las fotos de las secciones que no entraron (por datos o por el recorte del nivel) pasan a la galería de esta
		// página: ninguna foto de la persona se queda fuera ni se repite.
		$kept  = array_column( $out, 'name' );
		$shown = Digitalisimo_AI_Site_Layout::photos( $out );
		$extra = array();
		foreach ( (array) $this->ctx['images'] as $slot => $id ) {
			if ( $id && ! in_array( (int) $id, $shown, true ) && ! in_array( (int) $id, array_map( 'intval', (array) $this->ctx['gallery'] ), true ) ) {
				$extra[] = (int) $id;
			}
		}
		if ( $extra ) {
			$this->ctx['gallery'] = array_values( array_merge( (array) $this->ctx['gallery'], $extra ) );
			$gal = $this->section( 'galeria' );
			if ( $gal ) {
				$at = array_search( 'galeria', $kept, true );
				if ( false !== $at ) {
					$out[ $at ] = $gal;
				} else {
					$last = end( $out );
					array_splice( $out, $last && 'cta' === ( $last['name'] ?? '' ) ? count( $out ) - 1 : count( $out ), 0, array( $gal ) );
				}
			}
		}
		return array_values( $out );
	}

	private function section( $name ) {
		$method = 'sec_' . $name;
		return method_exists( $this, $method ) ? $this->$method( $this->v( $name ) ) : null;
	}

	/* ------------------------------------------------------------------ */
	/* Ayudas.                                                              */
	/* ------------------------------------------------------------------ */

	private function v( $section ) {
		return (string) ( $this->style['variant'][ $section ] ?? Digitalisimo_AI_Site_Design::VARIANTS[ $section ][0] ?? '' );
	}

	private function img( $slot ) {
		return (int) ( $this->ctx['images'][ $slot ] ?? 0 );
	}

	private function icons() {
		$list = self::ICONS[ (string) ( $this->style['family'] ?? 'general' ) ] ?? self::ICONS['general'];
		$giro = self::GIRO_ICON[ (string) $this->p['giro'] ] ?? '';
		if ( '' !== $giro ) {
			array_unshift( $list, $giro );
		}
		return array_values( array_unique( $list ) );
	}

	private function t( $key, $default = '' ) {
		$v = $this->t[ $key ] ?? $default;
		return is_string( $v ) ? $v : $default;
	}

	private function cta_button( $text = '', $extra = array() ) {
		$b = Digitalisimo_AI_Site_Layout::cta( $this->p, '' !== $text ? $text : (string) ( $this->all['inicio']['boton'] ?? '' ), (array) $this->ctx['urls'] );
		if ( $b && '' !== $this->p['whatsapp'] ) {
			$b['icon'] = 'whatsapp';
		}
		return $b ? array_merge( $b, $extra ) : array();
	}

	/** Un botón que lleva a otra página del sitio (si existe y no es ésta). */
	private function page_button( $page, $text, $variant = 'outline' ) {
		$url = (string) ( $this->ctx['urls'][ $page ] ?? '' );
		return '' !== $url && $page !== $this->page ? array( 'type' => 'button', 'text' => $text, 'url' => $url, 'variant' => $variant ) : array();
	}

	/** Antetítulo (o barra de acento), título e introducción. */
	private function head( $eyebrow, $title, $intro = '', $align = 'center', $level = 'h2' ) {
		$out = array();
		if ( ! empty( $this->style['eyebrow'] ) && '' !== trim( (string) $eyebrow ) ) {
			$out[] = array( 'type' => 'eyebrow', 'text' => $eyebrow, 'align' => $align );
		}
		$out[] = array( 'type' => 'heading', 'text' => $title, 'level' => $level, 'align' => $align );
		if ( empty( $this->style['eyebrow'] ) ) {
			$out[] = array( 'type' => 'divider', 'align' => $align );
		}
		if ( '' !== trim( (string) $intro ) ) {
			$out[] = array( 'type' => 'text', 'text' => $intro, 'align' => $align );
		}
		return $out;
	}

	/** El título de una sección que no repita el de arriba de la página (H1): el primero de la lista que sea distinto. */
	private function distinct( array $titles ) {
		$norm = function ( $t ) { return trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( (string) $t ) ) ) ); };
		$top  = $norm( $this->t( 'titulo', Digitalisimo_AI_Site_Profile::page_label( $this->page, $this->p ) ) );
		foreach ( $titles as $title ) {
			if ( '' !== $norm( $title ) && $norm( $title ) !== $top ) {
				return (string) $title;
			}
		}
		return (string) end( $titles );
	}

	private function box( array $children, array $props = array() ) {
		return array_merge( array( 'kind' => 'box', 'dir' => 'column', 'children' => array_values( array_filter( $children ) ) ), $props );
	}

	private function row( array $children, array $props = array() ) {
		return array_merge( array( 'kind' => 'box', 'dir' => 'row', 'wrap' => true, 'gap' => 24, 'justify' => 'center', 'align' => 'stretch', 'children' => array_values( array_filter( $children ) ) ), $props );
	}

	private function sec( $name, $variant, array $children, array $props = array() ) {
		$children = array_values( array_filter( $children ) );
		return $children ? array_merge( array( 'kind' => 'section', 'name' => $name, 'variant' => $variant, 'dir' => 'column', 'bg' => 'white', 'gap' => 28, 'children' => $children ), $props ) : null;
	}

	/** Ancho de una tarjeta en una cuadrícula de $n por fila. */
	private static function cell( $n ) {
		$w = array( 1 => 100, 2 => 48, 3 => 31, 4 => 23 );
		return array( 'width' => $w[ max( 1, min( 4, $n ) ) ], 'width_tablet' => $n > 1 ? 47 : 100, 'width_mobile' => 100 );
	}

	/** ¿Se lee bien el texto blanco sobre este rol? (4,5:1). */
	private function white_on( $role ) {
		$p = (array) ( $this->style['palette'] ?? array() );
		return isset( $p[ $role ] ) && Digitalisimo_AI_Site_Profile::contrast( '#FFFFFF', $p[ $role ] ) >= 4.5;
	}

	/** El fondo oscuro de marca: degradado si los dos colores dejan leer blanco; si no, el oscuro liso. */
	private function brand_dark() {
		$p = (array) ( $this->style['palette'] ?? array() );
		foreach ( array( 'primary', 'secondary' ) as $role ) {
			if ( ! empty( $this->style['lively'] ) && ( $p[ $role ] ?? '' ) === ( $p['dark_button'] ?? '' ) ) {
				continue; // El botón va de ese color: sobre él no se vería.
			}
			if ( $this->white_on( $role ) && $this->white_on( 'dark' ) && ( $p[ $role ] ?? '' ) !== ( $p['dark'] ?? '' ) ) {
				return array( 'gradient' => array( 'dark', $role ), 'angle' => 120 + Digitalisimo_AI_Site_Design::pick( $this->style['seed'] ?? 0, 'angle', 4 ) * 15 );
			}
		}
		return array( 'bg' => 'dark' );
	}

	/** Un color de banda que deja leer blanco: primario, secundario u oscuro. */
	private function band_bg() {
		foreach ( array( 'primary', 'secondary' ) as $role ) {
			if ( $this->white_on( $role ) ) {
				return $role;
			}
		}
		return 'dark';
	}

	/** Un panel sin foto: degradado de la marca con el ícono del giro (nunca una foto ajena). */
	private function art( $icon = '', $height = 420 ) {
		return $this->box(
			array( array( 'type' => 'icon', 'icon' => '' !== $icon ? $icon : $this->icons()[0], 'size' => 72, 'view' => 'framed' ) ),
			$this->brand_dark() + array( 'min_height' => $height, 'center' => true, 'justify' => 'center', 'radius' => (int) $this->style['radius'], 'pad' => 32 )
		);
	}

	/** Los beneficios: los de los textos (cadenas o título y texto) o los de base. */
	private function items( $key, $from = null ) {
		$list = (array) ( $from ?? $this->t[ $key ] ?? array() );
		$out  = array();
		foreach ( $list as $row ) {
			if ( is_string( $row ) && '' !== trim( $row ) ) {
				$out[] = array( 'titulo' => $row, 'texto' => '' );
			} elseif ( is_array( $row ) && '' !== trim( (string) ( $row['titulo'] ?? $row['nombre'] ?? '' ) ) ) {
				$out[] = array( 'titulo' => (string) ( $row['titulo'] ?? $row['nombre'] ), 'texto' => (string) ( $row['texto'] ?? '' ) );
			}
		}
		return $out;
	}

	/** Lo que ofrece: los textos de Servicios (con su descripción) o lo que escribió la persona. */
	private function offers() {
		$items = $this->items( 'items', $this->all['servicios']['items'] ?? null );
		if ( ! $items ) {
			foreach ( (array) $this->p['offers'] as $o ) {
				$items[] = array( 'titulo' => $o, 'texto' => '' );
			}
		}
		return array_slice( $items, 0, 8 );
	}

	/* ------------------------------------------------------------------ */
	/* Secciones.                                                           */
	/* ------------------------------------------------------------------ */

	private function sec_hero( $v ) {
		$img   = $this->img( 'portada' );
		$title = $this->t( 'titulo', $this->p['name'] );
		$eye   = $this->t( 'eyebrow', $this->p['name'] );
		$sub   = $this->t( 'subtitulo' );
		$cta   = $this->cta_button( $this->t( 'boton' ), array( 'size' => 'lg' ) );
		$more  = $this->page_button( isset( $this->ctx['urls']['servicios'] ) ? 'servicios' : 'nosotros', isset( $this->ctx['urls']['servicios'] ) ? 'Ver servicios' : Digitalisimo_AI_Site_Profile::page_label( 'nosotros', $this->p ) );
		$text  = function ( $align ) use ( $title, $eye, $sub, $cta, $more ) {
			return array(
				array( 'type' => 'eyebrow', 'text' => $eye, 'align' => $align ),
				array( 'type' => 'heading', 'text' => $title, 'level' => 'h1', 'align' => $align, 'size' => 0 ),
				array( 'type' => 'text', 'text' => $sub, 'lead' => true, 'align' => $align ),
				$this->row( array( $cta, $more ), array( 'gap' => 12, 'justify' => 'center' === $align ? 'center' : 'flex-start', 'align' => 'center' ) ),
			);
		};
		if ( ( 'overlay' === $v && ! $img ) ) {
			$v = 'gradient';
		}
		switch ( $v ) {
			case 'overlay':
				return $this->sec( 'hero', $v, array( $this->box( $text( 'center' ), array( 'center' => true, 'gap' => 18, 'width' => 80, 'width_mobile' => 100 ) ) ), array( 'image' => $img, 'overlay' => 'dark', 'opacity' => 0.6, 'min_height' => 78, 'center' => true, 'justify' => 'center', 'pad' => 120 ) );
			case 'gradient':
				$right = $img ? array( 'type' => 'image', 'id' => $img, 'alt' => $this->p['name'], 'height' => 460, 'shadow' => true ) : $this->art( '', 380 );
				return $this->sec( 'hero', $v, array( $this->box( $text( 'left' ), array( 'width' => 52, 'gap' => 18 ) ), $this->box( array( $right ), array( 'width' => 44 ) ) ), $this->brand_dark() + array( 'dir' => 'row', 'min_height' => 70, 'pad' => 96 ) );
			case 'centered':
				$below = $img ? array( 'type' => 'image', 'id' => $img, 'alt' => $this->p['name'], 'height' => 460, 'shadow' => true ) : null;
				$chips = $img ? null : array( 'type' => 'list', 'inline' => true, 'align' => 'center', 'items' => array_map( function ( $b ) { return array( 'text' => $b['titulo'], 'icon' => 'check' ); }, array_slice( $this->items( 'beneficios', $this->all['inicio']['beneficios'] ?? array() ), 0, 3 ) ) );
				return $this->sec( 'hero', $v, array( $this->box( $text( 'center' ), array( 'center' => true, 'gap' => 18, 'width' => 78, 'width_mobile' => 100 ) ), $below, $chips ), array( 'bg' => 'light', 'center' => true, 'pad' => 104 ) );
			default:
				$right = $img ? array( 'type' => 'image', 'id' => $img, 'alt' => $this->p['name'], 'height' => 520, 'shadow' => true ) : $this->art( '', 440 );
				return $this->sec( 'hero', 'split', array( $this->box( $text( 'left' ), array( 'width' => 50, 'gap' => 18 ) ), $this->box( array( $right ), array( 'width' => 46 ) ) ), array( 'bg' => 'light', 'dir' => 'row', 'min_height' => 72, 'pad' => 88 ) );
		}
	}

	private function sec_page_hero( $v ) {
		$img   = $this->img( 'principal' ) ? $this->img( 'principal' ) : $this->img( 'banda' );
		$about = in_array( 'about', Digitalisimo_AI_Site_Design::recipe( $this->page, $this->p ), true );
		if ( $about ) {
			$img = $this->img( 'banda' ); // La principal va en la presentación.
		}
		$title = $this->t( 'titulo', Digitalisimo_AI_Site_Profile::page_label( $this->page, $this->p ) );
		$intro = 'nosotros' === $this->page ? '' : $this->t( 'intro' );
		$eye   = $this->p['name'];
		if ( $img && 'minimal' === $v ) {
			return $this->sec( 'page_hero', $v, array( $this->box( $this->head( $eye, $title, $intro, 'left', 'h1' ), array( 'width' => 52, 'gap' => 14 ) ), $this->box( array( array( 'type' => 'image', 'id' => $img, 'alt' => $title, 'height' => 340 ) ), array( 'width' => 44 ) ) ), array( 'bg' => 'light', 'dir' => 'row', 'pad' => 72 ) );
		}
		if ( $img ) {
			return $this->sec( 'page_hero', 'photo', $this->head( $eye, $title, $intro, 'center', 'h1' ), array( 'image' => $img, 'overlay' => 'dark', 'opacity' => 0.62, 'center' => true, 'pad' => 110, 'narrow' => true ) );
		}
		if ( 'minimal' === $v ) {
			return $this->sec( 'page_hero', $v, $this->head( $eye, $title, $intro, 'left', 'h1' ), array( 'bg' => 'light', 'pad' => 72, 'narrow' => true ) );
		}
		return $this->sec( 'page_hero', 'band', $this->head( $eye, $title, $intro, 'center', 'h1' ), $this->brand_dark() + array( 'center' => true, 'pad' => 96, 'narrow' => true ) );
	}

	private function sec_beneficios( $v ) {
		$nos   = 'nosotros' === $this->page;
		$items = $nos ? $this->items( 'valores' ) : $this->items( 'beneficios', $this->all['inicio']['beneficios'] ?? array() );
		if ( count( $items ) < 2 ) {
			return null;
		}
		$items = array_slice( $items, 0, 4 );
		$icons = array_slice( $this->icons(), 1 );
		$title = $nos ? $this->t( 'valores_titulo', 'Cómo trabajamos' ) : (string) ( $this->all['inicio']['beneficios_titulo'] ?? 'Por qué elegirnos' );
		$n     = count( $items );
		$cards = array();
		foreach ( $items as $i => $b ) {
			$left    = 'icons_left' === $v;
			$cards[] = $this->box( array( array( 'type' => 'icon_box', 'icon' => $icons[ $i % count( $icons ) ], 'title' => $b['titulo'], 'text' => $b['texto'], 'position' => $left ? 'left' : 'top', 'view' => $left ? 'framed' : 'stacked' ) ), self::cell( $left ? 2 : $n ) + array( 'card' => 'dark_band' !== $v ) );
		}
		switch ( $v ) {
			case 'icons_left':
				return $this->sec( 'beneficios', $v, array( $this->box( $this->head( $this->p['name'], $title, '', 'left' ), array( 'width' => 32, 'gap' => 12 ) ), $this->row( $cards, array( 'width' => 64 ) ) ), array( 'bg' => 'light', 'dir' => 'row', 'align' => 'flex-start' ) );
			case 'dark_band':
				return $this->sec( 'beneficios', $v, array_merge( $this->head( $this->p['name'], $title ), array( $this->row( $cards ) ) ), $this->brand_dark() + array( 'center' => true ) );
			default:
				return $this->sec( 'beneficios', 'icons_row', array_merge( $this->head( $this->p['name'], $title ), array( $this->row( $cards ) ) ), array( 'bg' => 'white', 'center' => true ) );
		}
	}

	private function sec_servicios( $v ) {
		$items = $this->offers();
		if ( ! $items ) {
			return null;
		}
		$home  = 'inicio' === $this->page;
		$title = $home ? (string) ( $this->all['inicio']['servicios_titulo'] ?? '' ) : '';
		$title = '' !== $title ? $title : ( $home ? 'Lo que hacemos' : (string) ( $this->all['servicios']['titulo'] ?? 'Lo que hacemos' ) );
		$mine  = 'personal' === Digitalisimo_AI_Site_Profile::clase( $this->p );
		$title = $this->distinct( array( $title, $mine ? 'Todo lo que ofrezco' : 'Todo lo que ofrecemos' ) );
		$intro = $home ? (string) ( $this->all['inicio']['servicios_intro'] ?? '' ) : '';
		$icons = $this->icons();
		$n     = count( $items ) >= 4 && 0 === count( $items ) % 4 ? 4 : ( count( $items ) % 3 === 1 && count( $items ) > 3 ? 2 : 3 );
		$more  = $home ? $this->page_button( 'servicios', 'Ver todos los servicios' ) : array();
		$cards = array();
		if ( 'image_cards' === $v ) {
			foreach ( $items as $i => $it ) {
				if ( ! $this->img( 'servicio-' . ( $i + 1 ) ) ) {
					$v = 'cards'; // Sin foto para cada una, todas con ícono (parejas).
					break;
				}
			}
		}
		foreach ( $items as $i => $it ) {
			if ( 'image_cards' === $v ) {
				$cards[] = $this->box( array( array( 'type' => 'image_box', 'id' => $this->img( 'servicio-' . ( $i + 1 ) ), 'alt' => $it['titulo'], 'title' => $it['titulo'], 'text' => $it['texto'] ) ), self::cell( $n ) + array( 'card' => true, 'pad' => 16 ) );
			} elseif ( 'numbered' === $v ) {
				$cards[] = $this->box( array( array( 'type' => 'number', 'text' => sprintf( '%02d', $i + 1 ), 'size' => 40 ), array( 'type' => 'heading', 'text' => $it['titulo'], 'level' => 'h3' ), array( 'type' => 'text', 'text' => $it['texto'] ) ), self::cell( 2 ) + array( 'gap' => 8, 'card' => true ) );
			} else {
				$cards[] = $this->box( array( array( 'type' => 'icon_box', 'icon' => $icons[ $i % count( $icons ) ], 'title' => $it['titulo'], 'text' => $it['texto'] ) ), self::cell( $n ) + array( 'card' => true ) );
			}
		}
		$bg = 'numbered' === $v ? 'white' : 'light';
		return $this->sec( 'servicios', $v, array_merge( $this->head( 'Servicios', $title, $intro ), array( $this->row( $cards ), $more ) ), array( 'bg' => $bg, 'center' => true ) );
	}

	private function sec_about( $v ) {
		$home  = 'inicio' === $this->page;
		$img   = $this->img( $home ? 'presentacion' : 'principal' );
		$title = $home ? $this->t( 'intro_titulo', 'Conoce ' . $this->p['name'] ) : $this->t( 'titulo', 'Conoce ' . $this->p['name'] );
		$text  = $home ? $this->t( 'intro' ) : $this->t( 'texto' );
		if ( '' === trim( $text ) ) {
			return null;
		}
		$facts = array();
		if ( '' !== $this->p['city'] ) {
			$facts[] = array( 'text' => 'En ' . $this->p['city'] . ( '' !== $this->p['region'] ? ', ' . $this->p['region'] : '' ), 'icon' => 'pin' );
		}
		$hours = Digitalisimo_AI_Site_Profile::hours_lines( $this->p['hours'] );
		if ( $hours ) {
			$facts[] = array( 'text' => $hours[0], 'icon' => 'clock' );
		}
		$button = $home ? $this->page_button( 'nosotros', Digitalisimo_AI_Site_Profile::page_label( 'nosotros', $this->p ), 'outline' ) : $this->cta_button();
		$who    = 'personal' === Digitalisimo_AI_Site_Profile::clase( $this->p ) ? 'Sobre mí' : 'Quiénes somos';
		$title  = $home ? $title : $this->distinct( array( $title, $who, 'Conoce ' . $this->p['name'] ) );
		$copy   = array_merge( $this->head( $home ? $who : $this->p['name'], $title, '', 'left', $home ? 'h2' : 'h2' ), array( array( 'type' => 'text', 'text' => $text ), $facts ? array( 'type' => 'list', 'items' => $facts ) : null, $button ) );
		// Con foto, la forma «cita» (sin foto) cede a la de foto: el diseño nunca deja una foto fuera.
		$v = $img && 'quote' === $v ? 'image_left' : $v;
		if ( ! $img ) {
			$quote = array( array( 'type' => 'icon', 'icon' => 'quote', 'size' => 28, 'view' => 'default' ), array( 'type' => 'text', 'text' => $text, 'lead' => true, 'align' => 'center' ), array( 'type' => 'heading', 'text' => $this->p['name'], 'level' => 'p', 'size' => 18, 'align' => 'center' ), $facts ? array( 'type' => 'list', 'items' => $facts, 'inline' => true, 'align' => 'center' ) : null, $button );
			return $this->sec( 'about', 'quote', array_merge( $this->head( $home ? $who : $this->p['name'], $title ), $quote ), array( 'bg' => 'light', 'center' => true, 'narrow' => true ) );
		}
		$pic   = $this->box( array( array( 'type' => 'image', 'id' => $img, 'alt' => $this->p['name'], 'height' => 480, 'shadow' => true ) ), array( 'width' => 46 ) );
		$words = $this->box( $copy, array( 'width' => 50, 'gap' => 14 ) );
		return $this->sec( 'about', $v, 'image_right' === $v ? array( $words, $pic ) : array( $pic, $words ), array( 'bg' => 'white', 'dir' => 'row', 'reverse_mobile' => 'image_right' === $v ) );
	}

	private function sec_proceso( $v ) {
		$steps = $this->items( 'proceso', $this->all['inicio']['proceso'] ?? array() );
		if ( count( $steps ) < 3 ) {
			return null;
		}
		$steps = array_slice( $steps, 0, 4 );
		$title = (string) ( $this->all['inicio']['proceso_titulo'] ?? 'Así de fácil' );
		if ( 'citas' === $this->page ) {
			$title = 'Cómo agendar';
		}
		if ( 'steps_vertical' === $v ) {
			$rows = array();
			foreach ( $steps as $i => $s ) {
				$rows[] = $this->row( array( $this->box( array( array( 'type' => 'number', 'text' => (string) ( $i + 1 ), 'size' => 36 ) ), array( 'width' => 14, 'width_mobile' => 20 ) ), $this->box( array( array( 'type' => 'heading', 'text' => $s['titulo'], 'level' => 'h3' ), array( 'type' => 'text', 'text' => $s['texto'] ) ), array( 'width' => 80, 'width_mobile' => 76, 'gap' => 6 ) ) ), array( 'justify' => 'flex-start', 'gap' => 12, 'wrap' => false ) );
			}
			return $this->sec( 'proceso', $v, array( $this->box( array_merge( $this->head( 'Paso a paso', $title, '', 'left' ), array( $this->cta_button() ) ), array( 'width' => 38, 'gap' => 14 ) ), $this->box( $rows, array( 'width' => 56, 'gap' => 22 ) ) ), array( 'bg' => 'white', 'dir' => 'row', 'align' => 'flex-start' ) );
		}
		$cards = array();
		foreach ( $steps as $i => $s ) {
			$cards[] = $this->box( array( array( 'type' => 'number', 'text' => (string) ( $i + 1 ), 'size' => 44, 'align' => 'center' ), array( 'type' => 'heading', 'text' => $s['titulo'], 'level' => 'h3', 'align' => 'center' ), array( 'type' => 'text', 'text' => $s['texto'], 'align' => 'center' ) ), self::cell( count( $steps ) ) + array( 'card' => true, 'gap' => 8, 'center' => true ) );
		}
		return $this->sec( 'proceso', 'steps_row', array_merge( $this->head( 'Paso a paso', $title ), array( $this->row( $cards ), $this->cta_button() ) ), array( 'bg' => 'light', 'center' => true ) );
	}

	private function sec_galeria( $v ) {
		$ids = array_values( array_unique( array_map( 'intval', (array) ( $this->ctx['gallery'] ?? array() ) ) ) );
		if ( ! $ids ) {
			return null;
		}
		$home  = 'inicio' === $this->page;
		$title = $home ? (string) ( $this->all['inicio']['galeria_titulo'] ?? '' ) : (string) ( $this->all['galeria']['titulo'] ?? 'Galería' );
		$title = '' !== $title ? $title : 'Así es ' . $this->p['name'];
		$more  = $home ? $this->page_button( 'galeria', 'Ver la galería' ) : array();
		$item  = 'carousel' === $v && count( $ids ) >= 3 && empty( $this->style['accessible'] ) ? array( 'type' => 'carousel', 'ids' => $ids ) : array( 'type' => 'gallery', 'ids' => $ids, 'cols' => 'grid4' === $v && count( $ids ) >= 4 ? 4 : 3 );
		$head  = 'galeria' === $this->page ? array() : $this->head( 'Galería', $title );
		return $this->sec( 'galeria', 'carousel' === $item['type'] ? 'carousel' : ( 4 === ( $item['cols'] ?? 3 ) ? 'grid4' : 'grid3' ), array_merge( $head, array( $item, $more ) ), array( 'bg' => 'white', 'center' => true ) );
	}

	/** Cifras sólo con números que salen de los datos: cuántos servicios, días y horas de atención, formas de contacto. */
	private function facts() {
		$out    = array();
		$offers = count( (array) $this->p['offers'] );
		if ( $offers >= 2 ) {
			$out[] = array( 'number' => $offers, 'title' => 'store' === Digitalisimo_AI_Site_Profile::site_type( $this->p ) ? 'líneas de productos' : 'servicios' );
		}
		$days = 0;
		$h24  = false;
		foreach ( (array) $this->p['hours'] as $row ) {
			if ( in_array( $row['state'] ?? '', array( 'open', 'always' ), true ) ) {
				$days++;
			}
			$h24 = $h24 || 'always' === ( $row['state'] ?? '' );
		}
		if ( $days ) {
			$out[] = array( 'number' => $days, 'title' => 1 === $days ? 'día de atención a la semana' : 'días de atención a la semana' );
		}
		if ( $h24 ) {
			$out[] = array( 'number' => 24, 'suffix' => ' h', 'title' => 'de atención' );
		}
		$ways = count( Digitalisimo_AI_Site_Layout::contact_list( $this->p ) ) - ( '' !== $this->p['address'] ? 1 : 0 ) + count( (array) $this->p['social'] );
		if ( $ways >= 2 ) {
			$out[] = array( 'number' => $ways, 'title' => 'formas de contactarnos' );
		}
		return $out;
	}

	private function sec_cifras( $v ) {
		$facts = $this->facts();
		if ( count( $facts ) < 3 ) {
			return null;
		}
		$cells = array();
		foreach ( $facts as $f ) {
			$cells[] = $this->box( array( array( 'type' => 'counter', 'number' => $f['number'], 'suffix' => $f['suffix'] ?? '', 'title' => $f['title'] ) ), self::cell( count( $facts ) ) + array( 'center' => true ) );
		}
		if ( 'row' === $v ) {
			return $this->sec( 'cifras', $v, array( $this->row( $cells ) ), array( 'bg' => 'light', 'center' => true, 'pad' => 64 ) );
		}
		return $this->sec( 'cifras', 'band', array( $this->row( $cells ) ), array( 'bg' => $this->band_bg(), 'center' => true, 'pad' => 64 ) );
	}

	private function sec_testimonios( $v ) {
		$list = array_slice( (array) ( $this->p['testimonials'] ?? array() ), 0, 6 );
		if ( ! $list ) {
			return null;
		}
		if ( 'quote' === $v || 1 === count( $list ) ) {
			$first = $list[0];
			$rest  = array();
			foreach ( array_slice( $list, 1 ) as $tt ) { // Todos: la forma «cita» no deja testimonios fuera.
				$rest[] = $this->box( array( array( 'type' => 'testimonial', 'text' => $tt['text'], 'name' => $tt['name'] ) ), self::cell( min( 3, count( $list ) - 1 ) ) + array( 'card' => true ) );
			}
			return $this->sec( 'testimonios', 'quote', array_merge( $this->head( 'Testimonios', 'Lo que dicen de nosotros' ), array( array( 'type' => 'icon', 'icon' => 'quote', 'size' => 28, 'view' => 'default' ), array( 'type' => 'text', 'text' => $first['text'], 'lead' => true, 'align' => 'center' ), array( 'type' => 'heading', 'text' => $first['name'], 'level' => 'p', 'size' => 18, 'align' => 'center' ), $rest ? $this->row( $rest ) : null ) ), array( 'bg' => 'light', 'center' => true ) );
		}
		$cards = array();
		foreach ( $list as $tt ) {
			$cards[] = $this->box( array( array( 'type' => 'testimonial', 'text' => $tt['text'], 'name' => $tt['name'] ) ), self::cell( min( 3, count( $list ) ) ) + array( 'card' => true ) );
		}
		return $this->sec( 'testimonios', 'cards', array_merge( $this->head( 'Testimonios', 'Lo que dicen de nosotros' ), array( $this->row( $cards ) ) ), array( 'bg' => 'white', 'center' => true ) );
	}

	private function sec_equipo( $v ) {
		$list = array_slice( (array) ( $this->p['team'] ?? array() ), 0, 8 );
		if ( ! $list ) {
			return null;
		}
		$cards = array();
		foreach ( $list as $m ) {
			$cards[] = 'list' === $v
				? $this->box( array( array( 'type' => 'icon_box', 'icon' => 'user', 'title' => $m['name'], 'text' => $m['role'], 'position' => 'left', 'view' => 'framed' ) ), self::cell( 2 ) )
				: $this->box( array( array( 'type' => 'icon_box', 'icon' => 'user', 'title' => $m['name'], 'text' => $m['role'] ) ), self::cell( min( 4, count( $list ) ) ) + array( 'card' => true ) );
		}
		return $this->sec( 'equipo', 'list' === $v ? 'list' : 'cards', array_merge( $this->head( 'Equipo', 'Quiénes te atienden' ), array( $this->row( $cards ) ) ), array( 'bg' => 'list' === $v ? 'light' : 'white', 'center' => true ) );
	}

	private function sec_precios( $v ) {
		$items = array();
		foreach ( (array) ( $this->t['items'] ?? array() ) as $it ) {
			if ( is_array( $it ) && '' !== trim( (string) ( $it['nombre'] ?? '' ) ) ) {
				$items[] = array( 'nombre' => (string) $it['nombre'], 'texto' => (string) ( $it['texto'] ?? '' ), 'precio' => (string) ( $it['precio'] ?? '' ) );
			}
		}
		$priced = array_filter( $items, function ( $it ) { return '' !== trim( $it['precio'] ); } );
		if ( $priced && 'list' === $v ) {
			return $this->sec( 'precios', 'list', array( $this->box( array( array( 'type' => 'price_list', 'items' => $items ) ), array( 'card' => true, 'width' => 100 ) ), $this->cta_button() ), array( 'bg' => 'light', 'center' => true, 'narrow' => true ) );
		}
		if ( ! $items ) {
			// Sin precios dados: lo que ofrece y que pregunten (nunca un precio inventado).
			foreach ( (array) $this->p['offers'] as $o ) {
				$items[] = array( 'nombre' => $o, 'texto' => 'Pregunta por el precio', 'precio' => '' );
			}
		}
		if ( ! $items ) {
			return null;
		}
		$cards = array();
		foreach ( $items as $it ) {
			$cards[] = $this->box( array( array( 'type' => 'heading', 'text' => $it['nombre'], 'level' => 'h3', 'align' => 'center' ), '' !== $it['precio'] ? array( 'type' => 'number', 'text' => $it['precio'], 'size' => 34, 'align' => 'center' ) : null, array( 'type' => 'text', 'text' => $it['texto'], 'align' => 'center' ) ), self::cell( min( 3, count( $items ) ) ) + array( 'card' => true, 'center' => true, 'gap' => 8 ) );
		}
		return $this->sec( 'precios', 'cards', array( $this->row( $cards ), $this->cta_button() ), array( 'bg' => 'light', 'center' => true ) );
	}

	private function sec_cta( $v ) {
		$cta = $this->cta_button( '', array( 'size' => 'lg' ) );
		if ( ! $cta ) {
			return null;
		}
		$title = (string) ( $this->all['inicio']['cta_titulo'] ?? '¿Hablamos?' );
		$text  = (string) ( $this->all['inicio']['cta_texto'] ?? '' );
		if ( 'citas' === $this->page ) {
			$title = $this->distinct( array( 'Agenda tu cita', $title ) );
		}
		$img = $this->img( 'llamada' );
		if ( 'photo' === $v && $img ) {
			return $this->sec( 'cta', $v, array( array( 'type' => 'heading', 'text' => $title, 'level' => 'h2', 'align' => 'center' ), array( 'type' => 'text', 'text' => $text, 'align' => 'center' ), $cta ), array( 'image' => $img, 'overlay' => 'dark', 'opacity' => 0.66, 'center' => true, 'pad' => 110, 'narrow' => true ) );
		}
		if ( 'split' === $v ) {
			$inner = $this->row( array( $this->box( array( array( 'type' => 'heading', 'text' => $title, 'level' => 'h2' ), array( 'type' => 'text', 'text' => $text ) ), array( 'width' => 62, 'gap' => 8 ) ), $this->box( array( $cta ), array( 'width' => 32, 'align' => 'flex-end', 'center' => false ) ) ), array( 'pad' => 48, 'radius' => (int) $this->style['radius'], 'align' => 'center', 'justify' => 'space-between' ) + ( empty( $this->style['lively'] ) ? $this->brand_dark() : array( 'bg' => 'band' ) ) );
			return $this->sec( 'cta', 'split', array( $inner ), array( 'bg' => 'white', 'pad' => 64 ) );
		}
		return $this->sec( 'cta', 'band', array( array( 'type' => 'heading', 'text' => $title, 'level' => 'h2', 'align' => 'center' ), array( 'type' => 'text', 'text' => $text, 'align' => 'center' ), $cta ), array( 'bg' => 'band', 'center' => true, 'narrow' => true, 'pad' => 88 ) );
	}

	private function sec_faq( $v ) {
		$items = array();
		foreach ( (array) ( $this->all['preguntas']['items'] ?? array() ) as $qa ) {
			if ( is_array( $qa ) && '' !== trim( (string) ( $qa['pregunta'] ?? '' ) ) && '' !== trim( (string) ( $qa['respuesta'] ?? '' ) ) ) {
				$items[] = $qa;
			}
		}
		if ( ! $items ) {
			return null;
		}
		if ( 'preguntas' !== $this->page ) {
			$items = array_slice( $items, 0, 4 );
		}
		$title = 'preguntas' === $this->page ? 'Lo que más nos preguntan' : 'Preguntas frecuentes';
		$more  = 'preguntas' !== $this->page ? $this->page_button( 'preguntas', 'Ver todas las preguntas' ) : null;
		if ( 'two_cols' === $v ) {
			return $this->sec( 'faq', $v, array( $this->box( array_merge( $this->head( 'Dudas', $title, '¿Tienes otra pregunta? Escríbenos.', 'left' ), array( $this->cta_button(), $more ) ), array( 'width' => 36, 'gap' => 14 ) ), $this->box( array( array( 'type' => 'faq', 'items' => $items ) ), array( 'width' => 60 ) ) ), array( 'bg' => 'white', 'dir' => 'row', 'align' => 'flex-start' ) );
		}
		return $this->sec( 'faq', 'single', array_merge( $this->head( 'Dudas', $title ), array( $this->box( array( array( 'type' => 'faq', 'items' => $items ) ), array( 'width' => 100 ) ), $more ) ), array( 'bg' => 'white', 'center' => true, 'narrow' => true ) );
	}

	private function sec_contacto( $v ) {
		$ways = Digitalisimo_AI_Site_Layout::contact_list( $this->p );
		if ( ! $ways ) {
			return null;
		}
		$addr  = '' !== $this->p['address'] ? Digitalisimo_AI_Site_Profile::address_line( $this->p ) : '';
		$mapq  = Digitalisimo_AI_Site_Profile::map_query( $this->p );
		$title = 'contacto' === $this->page ? 'Estamos para atenderte' : '¿Cómo nos encuentras?';
		$go    = $this->directions();
		if ( 'split_map' === $v ) {
			$right = '' !== $mapq ? array( 'type' => 'map', 'address' => $mapq, 'height' => 420 ) : ( $this->img( 'principal' ) && 'contacto' !== $this->page ? array( 'type' => 'image', 'id' => $this->img( 'principal' ), 'height' => 420 ) : $this->art( 'comment', 380 ) );
			return $this->sec( 'contacto', $v, array( $this->box( array_merge( $this->head( 'Contacto', $title, '', 'left' ), array( array( 'type' => 'list', 'items' => $ways ), $this->cta_button(), $go ) ), array( 'width' => 44, 'gap' => 14 ) ), $this->box( array( $right ), array( 'width' => 52 ) ) ), array( 'bg' => 'white', 'dir' => 'row' ) );
		}
		$cards = array();
		foreach ( $ways as $w ) {
			$cards[] = $this->box( array( array( 'type' => 'icon_box', 'icon' => $w['icon'], 'title' => $w['label'], 'text' => $w['value'], 'url' => $w['url'] ?? '' ) ), self::cell( min( 4, count( $ways ) ) ) + array( 'card' => true ) );
		}
		$map = '' !== $mapq ? $this->box( array( array( 'type' => 'map', 'address' => $mapq, 'height' => 380 ) ), array( 'width' => 100 ) ) : null;
		return $this->sec( 'contacto', 'cards_map', array_merge( $this->head( 'Contacto', $title ), array( $this->row( $cards ), $map, $go ) ), array( 'bg' => 'light', 'center' => true ) );
	}

	private function sec_horario( $v ) {
		$hours = Digitalisimo_AI_Site_Profile::hours_lines( $this->p['hours'] );
		$addr  = '' !== $this->p['address'] ? Digitalisimo_AI_Site_Profile::address_line( $this->p ) : '';
		$mapq  = Digitalisimo_AI_Site_Profile::map_query( $this->p );
		$go    = $this->directions();
		if ( ! $hours && '' === $addr && '' === $mapq ) {
			return null;
		}
		$list = array_map( function ( $h ) { return array( 'text' => $h, 'icon' => 'clock' ); }, $hours );
		if ( '' !== $addr ) {
			$list[] = array( 'text' => $addr, 'icon' => 'pin' );
		}
		$title = $hours ? ( '' !== $addr ? 'Horario y ubicación' : 'Horario' ) : 'Dónde estamos';
		if ( 'band' === $v || ( '' === $mapq && ! $this->img( 'principal' ) ) ) {
			return $this->sec( 'horario', 'band', array_merge( $this->head( 'Visítanos', $title ), array( array( 'type' => 'list', 'items' => $list, 'inline' => true, 'align' => 'center' ), $this->cta_button(), $go ) ), array( 'bg' => 'light', 'center' => true, 'narrow' => true ) );
		}
		// La foto principal ya se usó arriba en contacto y citas: al lado, el mapa (o el panel de la marca).
		$side = '' !== $mapq ? array( 'type' => 'map', 'address' => $mapq, 'height' => 400 ) : $this->art( 'clock', 360 );
		$card = $this->box( array_merge( $this->head( 'Visítanos', $title, '', 'left' ), array( array( 'type' => 'list', 'items' => $list ), $this->cta_button(), $go ) ), array( 'width' => 42, 'card' => true, 'gap' => 14 ) );
		return $this->sec( 'horario', 'card_map', array( $card, $this->box( array( $side ), array( 'width' => 54 ) ) ), array( 'bg' => 'light', 'dir' => 'row' ) );
	}

	private function sec_productos( $v ) {
		if ( 'store' !== Digitalisimo_AI_Site_Profile::site_type( $this->p ) && 'tienda' !== $this->page ) {
			return null;
		}
		if ( ! empty( $this->ctx['store'] ) ) {
			$title = 'tienda' === $this->page ? 'Nuestros productos' : 'Lo más nuevo';
			return $this->sec( 'productos', 'grid', array_merge( 'tienda' === $this->page ? array() : $this->head( 'Tienda', $title ), array( array( 'type' => 'products', 'limit' => 'tienda' === $this->page ? 12 : 8 ), 'inicio' === $this->page ? $this->page_button( 'tienda', 'Ver la tienda', 'solid' ) : null ) ), array( 'bg' => 'white', 'center' => true ) );
		}
		// Sin WooCommerce todavía: lo que vende y cómo pedirlo (sin productos de muestra).
		$items = $this->offers();
		if ( ! $items ) {
			return null;
		}
		$icons = $this->icons();
		$cards = array();
		foreach ( $items as $i => $it ) {
			$cards[] = $this->box( array( array( 'type' => 'icon_box', 'icon' => $icons[ $i % count( $icons ) ], 'title' => $it['titulo'], 'text' => '' !== $it['texto'] ? $it['texto'] : 'Pregunta por lo que tenemos.' ) ), self::cell( min( 4, count( $items ) ) ) + array( 'card' => true ) );
		}
		return $this->sec( 'productos', 'grid', array_merge( $this->head( 'Tienda', 'Lo que encuentras aquí' ), array( $this->row( $cards ), $this->cta_button() ) ), array( 'bg' => 'white', 'center' => true ) );
	}

	/** Accesos rápidos (entidad pública): una tarjeta por página principal del sitio. */
	private function sec_accesos( $v ) {
		$cards = array();
		$icons = array( 'tramites' => 'file', 'transparencia' => 'shield', 'noticias' => 'comment', 'convocatorias' => 'calendar', 'programas' => 'users', 'contacto' => 'phone', 'nosotros' => 'users', 'agenda' => 'calendar' );
		foreach ( (array) $this->ctx['urls'] as $key => $url ) {
			if ( isset( $icons[ $key ] ) && count( $cards ) < 6 ) {
				$cards[] = $this->box( array( array( 'type' => 'icon_box', 'icon' => $icons[ $key ], 'title' => Digitalisimo_AI_Site_Profile::page_label( $key, $this->p ), 'text' => '', 'url' => $url ) ), self::cell( 3 ) + array( 'card' => true ) );
			}
		}
		return count( $cards ) >= 2 ? $this->sec( 'accesos', 'grid', array_merge( $this->head( '', 'Accesos rápidos' ), array( $this->row( $cards ) ) ), array( 'bg' => 'light', 'center' => true ) ) : null;
	}

	/** Trayectoria y logros (sitio personal): sólo lo que escribió la persona. */
	private function sec_trayectoria( $v ) {
		$list = (array) ( $this->p['achievements'] ?? array() );
		if ( ! $list ) {
			return null;
		}
		$items = array_map( function ( $x ) { return array( 'text' => $x, 'icon' => 'star' ); }, $list );
		return $this->sec( 'trayectoria', $v, array_merge( $this->head( 'Trayectoria', 'Lo que he hecho' ), array( $this->box( array( array( 'type' => 'list', 'items' => $items ) ), array( 'width' => 100, 'card' => 'timeline' === $v ) ) ) ), array( 'bg' => 'light', 'center' => true, 'narrow' => true ) );
	}

	/** Impacto en cifras (institución): sólo las cifras que escribió la persona. */
	private function sec_impacto( $v ) {
		$cells = array();
		foreach ( (array) ( $this->p['impact'] ?? array() ) as $row ) {
			$n = (int) preg_replace( '/\D+/', '', (string) $row['number'] );
			if ( $n > 0 ) {
				$cells[] = $this->box( array( array( 'type' => 'counter', 'number' => $n, 'suffix' => preg_match( '/\+\s*$/', (string) $row['number'] ) ? '+' : '', 'title' => $row['text'] ) ), self::cell( 4 ) + array( 'center' => true ) );
			}
		}
		if ( ! $cells ) {
			return null;
		}
		return $this->sec( 'impacto', $v, array_merge( $this->head( 'Impacto', 'Lo que hemos logrado' ), array( $this->row( $cells ) ) ), array( 'bg' => 'row' === $v ? 'light' : $this->band_bg(), 'center' => true ) );
	}

	/** Cómo ayudar con un donativo: sólo con el enlace de pago que dio la persona. */
	private function sec_donar( $v ) {
		$url = (string) ( $this->p['donate_url'] ?? '' );
		if ( '' === $url ) {
			return null;
		}
		return $this->sec( 'donar', 'band', array( array( 'type' => 'heading', 'text' => 'Tu donativo hace la diferencia', 'level' => 'h2', 'align' => 'center' ), array( 'type' => 'text', 'text' => 'Puedes donar en línea de forma segura.', 'align' => 'center' ), array( 'type' => 'button', 'text' => 'Quiero donar', 'url' => $url, 'size' => 'lg', 'icon' => 'heart' ) ), $this->brand_dark() + array( 'center' => true, 'narrow' => true ) );
	}

	/** Las entradas más recientes (blog, noticias, convocatorias, agenda): las que se publiquen en el sitio. */
	private function sec_entradas( $v ) {
		$title = array( 'noticias' => 'Noticias y comunicados', 'convocatorias' => 'Convocatorias vigentes', 'agenda' => 'Próximas actividades', 'inicio' => 'gobierno' === ( $this->style['family'] ?? '' ) ? 'Avisos' : 'Lo más reciente' )[ $this->page ] ?? 'Artículos';
		return $this->sec( 'entradas', 'cards', array_merge( $this->head( '', $title ), array( array( 'type' => 'posts', 'limit' => 'inicio' === $this->page ? 3 : 6 ), array( 'type' => 'text', 'text' => 'Aquí aparecen las publicaciones del sitio en cuanto se publican.', 'small' => true ) ) ), array( 'bg' => 'white', 'center' => true ) );
	}

	/** Transparencia (entidad pública): dónde se publican las obligaciones y los datos abiertos. */
	private function sec_transparencia( $v ) {
		$who = $this->p['email'] ? ' Para solicitudes de información escribe a ' . $this->p['email'] . '.' : '';
		return $this->sec( 'transparencia', 'text', array( array( 'type' => 'heading', 'text' => 'Obligaciones de transparencia', 'level' => 'h2' ), array( 'type' => 'text', 'text' => 'En esta sección publicamos la información que la ley obliga a difundir y los datos abiertos de ' . $this->p['name'] . '.' . $who ), array( 'type' => 'heading', 'text' => 'Datos abiertos', 'level' => 'h3' ), array( 'type' => 'text', 'text' => 'Los documentos se agregan aquí conforme se publican.' ) ), array( 'bg' => 'white', 'narrow' => true ) );
	}

	/** El mapa del sitio: todas sus páginas. */
	private function sec_mapa_sitio( $v ) {
		$items = array();
		foreach ( (array) $this->ctx['urls'] as $key => $url ) {
			$items[] = array( 'text' => Digitalisimo_AI_Site_Profile::page_label( $key, $this->p ), 'url' => $url, 'icon' => 'arrow' );
		}
		return $items ? $this->sec( 'mapa_sitio', 'list', array( array( 'type' => 'list', 'items' => $items ) ), array( 'bg' => 'white', 'narrow' => true ) ) : null;
	}

	/** «Cómo llegar»: la ficha de Google Maps del negocio (sólo si la dio). */
	private function directions() {
		return '' !== (string) ( $this->p['maps_url'] ?? '' ) ? array( 'type' => 'button', 'text' => 'Cómo llegar', 'url' => $this->p['maps_url'], 'variant' => 'outline', 'icon' => 'map' ) : array();
	}

	/** Las redes y la ficha de Google Maps (en el pie). */
	private static function social_of( array $p ) {
		$urls = (array) $p['social'];
		if ( '' !== (string) ( $p['maps_url'] ?? '' ) ) {
			$urls['google_maps'] = $p['maps_url'];
		}
		return $urls;
	}

	/** ¿Es para ti? Lo que busca quien visita (de lo que ofrece) y WhatsApp para quien no se ve en la lista. */
	private function sec_para_quien( $v ) {
		$list = array();
		foreach ( (array) ( $this->t['para_quien'] ?? $this->all['inicio']['para_quien'] ?? array() ) as $row ) {
			if ( is_string( $row ) && '' !== trim( $row ) ) {
				$list[] = $row;
			}
		}
		if ( 0 === strpos( $this->page, 'servicio-' ) ) {
			$offer = Digitalisimo_AI_Site_Profile::page_label( $this->page, $this->p );
			$list  = array_merge( array( 'Buscas ' . self::lower_first( $offer ) . '.' ), array_slice( $list, 0, 2 ) );
		}
		if ( count( $list ) < 2 ) {
			return null;
		}
		$items = array_map( function ( $x ) { return array( 'text' => $x, 'icon' => 'check' ); }, array_slice( $list, 0, 5 ) );
		$ask   = $this->cta_button( 'Quiero preguntar', array( 'variant' => 'outline' ) );
		$note  = array( 'type' => 'text', 'text' => '¿No ves lo que buscas? Pregúntanos.' );
		if ( 'cards' === $v ) {
			$cards = array();
			foreach ( array_slice( $list, 0, 4 ) as $x ) {
				$cards[] = $this->box( array( array( 'type' => 'icon_box', 'icon' => 'check', 'title' => $x, 'text' => '', 'position' => 'left', 'view' => 'framed' ) ), self::cell( 2 ) + array( 'card' => true ) );
			}
			return $this->sec( 'para_quien', $v, array_merge( $this->head( 'Para quién', '¿Es para ti?' ), array( $this->row( $cards ), $note, $ask ) ), array( 'bg' => 'white', 'center' => true ) );
		}
		return $this->sec( 'para_quien', 'list', array( $this->box( $this->head( 'Para quién', '¿Es para ti?', '', 'left' ), array( 'width' => 36, 'gap' => 12 ) ), $this->box( array( array( 'type' => 'list', 'items' => $items ), $note, $ask ), array( 'width' => 58, 'gap' => 14 ) ) ), array( 'bg' => 'white', 'dir' => 'row', 'align' => 'flex-start' ) );
	}

	/**
	 * La oferta: todo lo que se puede pedir, el precio sólo si la persona lo dio (se revela tarde, aquí) y el botón de
	 * compra. Sin precios, cómo pedir el precio exacto (nunca uno inventado).
	 */
	private function sec_oferta( $v ) {
		$cta = $this->cta_button( '', array( 'size' => 'lg' ) );
		$offers = $this->offers();
		if ( ! $cta || ! $offers ) {
			return null;
		}
		$prices = array();
		foreach ( (array) ( $this->all['precios']['items'] ?? array() ) as $it ) {
			if ( is_array( $it ) && '' !== trim( (string) ( $it['precio'] ?? '' ) ) && '' !== trim( (string) ( $it['nombre'] ?? '' ) ) ) {
				$prices[] = array( 'nombre' => (string) $it['nombre'], 'texto' => (string) ( $it['texto'] ?? '' ), 'precio' => (string) $it['precio'] );
			}
		}
		$only  = 0 === strpos( $this->page, 'servicio-' ) ? array( array( 'titulo' => Digitalisimo_AI_Site_Profile::page_label( $this->page, $this->p ) ) ) : $offers;
		$title = (string) ( $this->all['inicio']['oferta_titulo'] ?? 'Lo que puedes pedir' );
		$text  = (string) ( $this->all['inicio']['oferta_texto'] ?? '' );
		$list  = array( 'type' => 'list', 'items' => array_map( function ( $o ) { return array( 'text' => $o['titulo'], 'icon' => 'check' ); }, $only ) );
		$body  = array_merge( $this->head( 'Oferta', $title, '', 'card' === $v ? 'center' : 'left' ), array( $prices ? array( 'type' => 'price_list', 'items' => $prices ) : $list, array( 'type' => 'text', 'text' => $text ), $cta ) );
		if ( 'card' === $v ) {
			return $this->sec( 'oferta', $v, array( $this->box( $body, array( 'width' => 100, 'pad' => 48, 'radius' => (int) $this->style['radius'], 'center' => true, 'gap' => 14 ) + $this->brand_dark() ) ), array( 'bg' => 'white', 'narrow' => true ) );
		}
		return $this->sec( 'oferta', 'stack', array( $this->box( $body, array( 'card' => true, 'width' => 100, 'gap' => 14 ) ) ), array( 'bg' => 'light', 'narrow' => true ) );
	}

	/** La garantía o el compromiso: SÓLO si la persona la escribió (nunca se inventa). */
	private function sec_garantia( $v ) {
		$text = trim( (string) ( $this->p['guarantee'] ?? '' ) );
		if ( '' === $text ) {
			return null;
		}
		return $this->sec( 'garantia', 'band', array( array( 'type' => 'icon', 'icon' => 'shield', 'size' => 36 ), array( 'type' => 'heading', 'text' => 'Nuestro compromiso', 'level' => 'h2', 'align' => 'center' ), array( 'type' => 'text', 'text' => $text, 'lead' => true, 'align' => 'center' ) ), array( 'bg' => 'light', 'center' => true, 'narrow' => true ) );
	}

	/** La página de un servicio (nivel Detallado): qué es, qué incluye y dónde, con subtítulos para los buscadores. */
	private function sec_detalle( $v ) {
		$name = Digitalisimo_AI_Site_Profile::page_label( $this->page, $this->p );
		$t    = (array) ( $this->all[ $this->page ] ?? array() );
		$intro = (string) ( $t['intro'] ?? '' );
		foreach ( $this->offers() as $o ) {
			if ( $o['titulo'] === $name && '' === $intro ) {
				$intro = $o['texto'];
			}
		}
		$facts = array();
		foreach ( Digitalisimo_AI_Site_Layout::contact_list( $this->p ) as $w ) {
			$facts[] = array( 'text' => $w['text'], 'icon' => $w['icon'], 'url' => $w['url'] ?? '' );
		}
		$hours = Digitalisimo_AI_Site_Profile::hours_lines( $this->p['hours'] );
		$left  = array( array( 'type' => 'heading', 'text' => 'Qué es ' . self::lower_first( $name ), 'level' => 'h2' ), array( 'type' => 'text', 'text' => '' !== $intro ? $intro : $name . ' en ' . $this->p['name'] . ( '' !== $this->p['city'] ? ', ' . $this->p['city'] : '' ) . '.' ), array( 'type' => 'heading', 'text' => 'Dónde y cuándo', 'level' => 'h3' ), array( 'type' => 'list', 'items' => array_merge( $hours ? array( array( 'text' => $hours[0], 'icon' => 'clock' ) ) : array(), array_slice( $facts, -1 ) ) ) );
		return $this->sec( 'detalle', 'split', array( $this->box( $left, array( 'width' => 58, 'gap' => 12 ) ), $this->box( array( array( 'type' => 'heading', 'text' => 'Pídelo hoy', 'level' => 'h3' ), array( 'type' => 'list', 'items' => array_slice( $facts, 0, 3 ) ), $this->cta_button() ), array( 'width' => 36, 'card' => true, 'gap' => 12 ) ) ), array( 'bg' => 'white', 'dir' => 'row', 'align' => 'flex-start' ) );
	}

	/** El aviso de privacidad (base con los datos del negocio: se pide revisarlo antes de publicar). */
	private function sec_legal( $v ) {
		return $this->sec( 'legal', 'text', array( array( 'type' => 'text', 'text' => Digitalisimo_AI_Site_Texts::privacy( $this->p ) ) ), array( 'bg' => 'white', 'narrow' => true ) );
	}

	private static function lower_first( $text ) {
		$text = (string) $text;
		return '' === $text || preg_match( '/^[A-ZÁÉÍÓÚÑ]{2}/u', $text ) ? $text : mb_strtolower( mb_substr( $text, 0, 1 ) ) . mb_substr( $text, 1 );
	}

	/* ------------------------------------------------------------------ */
	/* Encabezado y pie.                                                    */
	/* ------------------------------------------------------------------ */

	/** El logo que contrasta con el fondo (claro u oscuro, el horizontal si hay); sin logo, el nombre. */
	private function brand( $align = 'left', $width = 170, $bg = '#FFFFFF' ) {
		$logo = Digitalisimo_AI_Site_Profile::logo_for( $this->p, $bg );
		return $logo['id']
			? array( 'type' => 'logo', 'id' => $logo['id'], 'alt' => $this->p['name'], 'align' => $align, 'width' => $width, 'width_mobile' => 130 )
			: array( 'type' => 'wordmark', 'text' => Digitalisimo_AI_Site_Profile::site_name( $this->p ), 'link' => home_url( '/' ), 'align' => $align );
	}

	/** El encabezado: el logo SIEMPRE (también en el teléfono; sin logo, el nombre), el menú y el botón principal. */
	public static function header( array $profile, $menu_slug, array $ctx = array() ) {
		$self = new self( 'header', $profile, array(), $ctx );
		$v    = $self->v( 'header' );
		$menu = array( 'type' => 'menu', 'menu' => (string) $menu_slug, 'align' => 'centrado' === $v ? 'center' : 'end' );
		$cta  = $self->cta_button( '', array( 'size' => 'sm' ) );
		unset( $cta['icon'] );
		if ( 'centrado' === $v ) {
			return array(
				array( 'kind' => 'section', 'name' => 'header', 'variant' => $v, 'dir' => 'row', 'row' => true, 'bg' => 'white', 'pad' => 16, 'justify' => 'space-between', 'children' => array( $self->brand( 'left', 180 ), $self->box( array( $menu ), array( 'width' => 60, 'width_mobile' => 30 ) ), $cta ) ),
			);
		}
		$main = array( 'kind' => 'section', 'name' => 'header', 'variant' => $v, 'dir' => 'row', 'row' => true, 'bg' => 'white', 'pad' => 14, 'justify' => 'space-between', 'children' => array( $self->brand(), $menu, $cta ) );
		if ( 'barra' === $v ) {
			$bits = array();
			foreach ( Digitalisimo_AI_Site_Layout::contact_list( $profile ) as $w ) {
				if ( 'pin' !== $w['icon'] ) {
					$bits[] = array( 'text' => $w['value'], 'url' => $w['url'] ?? '', 'icon' => $w['icon'] );
				}
			}
			$hours = Digitalisimo_AI_Site_Profile::hours_lines( $profile['hours'] );
			if ( $hours ) {
				$bits[] = array( 'text' => $hours[0], 'icon' => 'clock' );
			}
			if ( $bits ) {
				$top = array( 'kind' => 'section', 'name' => 'topbar', 'dir' => 'row', 'row' => true, 'bg' => 'dark', 'pad' => 8, 'hide_mobile' => true, 'justify' => 'space-between', 'children' => array( array( 'type' => 'list', 'items' => array_slice( $bits, 0, 3 ), 'inline' => true ), $profile['social'] ? array( 'type' => 'social', 'urls' => $profile['social'], 'align' => 'right' ) : null ) );
				return array( $top, $main );
			}
		}
		return array( $main );
	}

	/** El pie: quién es, las páginas, cómo contactar, horario y redes, y el aviso de derechos. */
	public static function footer( array $profile, array $texts = array(), array $ctx = array() ) {
		$self  = new self( 'footer', $profile, array(), $ctx );
		$v     = $self->v( 'footer' );
		$about = '' !== trim( $profile['about'] ) ? Digitalisimo_AI_Site_Texts::clean( $profile['about'], 160 ) : '';
		$ways  = Digitalisimo_AI_Site_Layout::contact_list( $profile );
		$hours = Digitalisimo_AI_Site_Profile::hours_lines( $profile['hours'] );
		$links = array();
		foreach ( (array) ( $ctx['urls'] ?? array() ) as $key => $url ) {
			$links[] = array( 'text' => Digitalisimo_AI_Site_Profile::page_label( $key, $profile ), 'url' => $url, 'icon' => 'arrow' );
		}
		// Sobre el fondo oscuro, la versión clara del logo; si no hay, el logo va en una placa blanca para que se vea.
		$dark  = (string) ( $self->style['palette']['dark'] ?? '#14181F' );
		$pick  = Digitalisimo_AI_Site_Profile::logo_for( $profile, 'minimo' === $v || 'cta' === $v ? '#FFFFFF' : $dark );
		$logo  = $pick['plate'] ? $self->box( array( $self->brand( 'left', 150, '#FFFFFF' ) ), array( 'bg' => 'white', 'pad' => 12, 'radius' => 10, 'align' => 'flex-start' ) ) : $self->brand( 'left', 150, 'minimo' === $v || 'cta' === $v ? '#FFFFFF' : $dark );
		$copy  = array( 'kind' => 'section', 'name' => 'copyright', 'dir' => 'column', 'center' => true, 'pad' => 18, 'children' => array( array( 'type' => 'text', 'text' => '© ' . gmdate( 'Y' ) . ' ' . $profile['name'] . '.', 'small' => true ) ) );
		$cols  = array(
			$self->box( array( $logo, array( 'type' => 'text', 'text' => $about ), self::social_of( $profile ) ? array( 'type' => 'social', 'urls' => self::social_of( $profile ) ) : null ), array( 'width' => 30, 'gap' => 14 ) ),
			$links ? $self->box( array( array( 'type' => 'heading', 'text' => 'Páginas', 'level' => 'h2', 'size' => 18 ), array( 'type' => 'list', 'items' => $links ) ), array( 'width' => 18 ) ) : null,
			$ways ? $self->box( array( array( 'type' => 'heading', 'text' => 'Contacto', 'level' => 'h2', 'size' => 18 ), array( 'type' => 'list', 'items' => $ways ) ), array( 'width' => 26 ) ) : null,
			$hours ? $self->box( array( array( 'type' => 'heading', 'text' => 'Horario', 'level' => 'h2', 'size' => 18 ), array( 'type' => 'list', 'items' => array_map( function ( $h ) { return array( 'text' => $h, 'icon' => 'clock' ); }, $hours ) ) ), array( 'width' => 20 ) ) : null,
		);
		if ( 'minimo' === $v ) {
			$center = array( $self->brand( 'center', 150 ), $links ? array( 'type' => 'list', 'items' => array_map( function ( $l ) { unset( $l['icon'] ); $l['icon'] = 'link'; return $l; }, $links ), 'inline' => true, 'align' => 'center' ) : null, $ways ? array( 'type' => 'list', 'items' => $ways, 'inline' => true, 'align' => 'center' ) : null, self::social_of( $profile ) ? array( 'type' => 'social', 'urls' => self::social_of( $profile ), 'align' => 'center' ) : null );
			return array( array( 'kind' => 'section', 'name' => 'footer', 'variant' => $v, 'bg' => 'light', 'center' => true, 'pad' => 56, 'gap' => 18, 'children' => $center ), $copy + array( 'bg' => 'light' ) );
		}
		$main = array( 'kind' => 'section', 'name' => 'footer', 'variant' => $v, 'dir' => 'row', 'align' => 'flex-start', 'justify' => 'space-between', 'pad' => 64, 'children' => $cols ) + ( 'cta' === $v ? array( 'bg' => 'light' ) : array( 'bg' => 'dark' ) );
		if ( 'cta' === $v ) {
			$cta  = $self->cta_button( '', array( 'size' => 'lg' ) );
			// Otra pregunta que la de la llamada final: en casi todas las páginas va justo encima.
			$band = $cta ? array( 'kind' => 'section', 'name' => 'footer-cta', 'dir' => 'row', 'justify' => 'space-between', 'pad' => 48, 'children' => array( array( 'type' => 'heading', 'text' => '¿Hablamos?', 'level' => 'h2' ), $cta ) ) + array( 'bg' => $self->band_bg() ) : null;
			return array_values( array_filter( array( $band, $main, $copy + array( 'bg' => 'light' ) ) ) );
		}
		return array( $main, $copy + array( 'bg' => 'dark' ) );
	}
}
