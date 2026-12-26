<?php
defined( 'ABSPATH' ) || exit;

/**
 * El diseño del sitio desde cero (docs/ASSISTANT.md, «Sitio desde cero», «El diseño»): qué secciones lleva cada página
 * según el giro (recetas), con qué variante, colores, letra y forma, y qué foto va en cada lugar.
 *
 * - **Familias y recetas.** Cada giro pertenece a una familia (salud, restaurante, belleza, profesional, industrial,
 *   tienda, educación, hogar, turismo, tecnología, gimnasio, general) y cada familia dice qué secciones lleva cada
 *   página y en qué orden (recipe()). Una sección sin datos reales se omite sola (testimonios sin testimonios, mapa sin
 *   dirección…) y la página se completa con las de reserva hasta su mínimo (size(), según el nivel).
 * - **Variedad con semilla.** style() elige con una semilla (del nombre, el giro y la ciudad, más «otro diseño») la
 *   variante de cada sección, la pareja tipográfica, el radio de las esquinas, la sombra, el espacio y el estilo de las
 *   tarjetas, con preferencias por familia y tono: dos negocios del mismo giro no salen iguales y el mismo negocio sale
 *   igual cada vez que se rehace (hasta pedir otro diseño). El modelo puede elegir variantes (choices); lo que no esté
 *   en la lista se ignora.
 * - **Colores sólo de la marca, legibles.** La paleta es la del perfil: la elegida, la que el sitio ya tiene
 *   (Site_Look: un sitio que existe conserva sus colores, su letra y sus botones) o la del logo; se suman sólo neutros (blanco, un
 *   casi blanco y un casi negro) y se decide qué texto va sobre cada color con el contraste WCAG (4,5:1 para texto):
 *   nunca tonos derivados ni colores ajenos. El acento de la marca llega siempre a los botones y a la llamada final
 *   (lively()); como texto sobre claro sólo si se lee.
 * - **Fotos.** allocate() reparte TODAS las fotos de la persona entre los lugares del sitio sin repetir ninguna (regla del
 *   dueño): primero la portada, luego la foto principal de cada página, luego lo secundario, y lo que sobra a la galería.
 *   Sin fotos, las secciones usan su variante sin foto (degradados, formas e íconos con la paleta), nunca fotos ajenas.
 * - **Kit.** kit_settings() arma los ajustes de un kit global NUEVO (colores del sistema y propios `digi_*`, tipografías,
 *   botones, títulos, ancho del contenido) que el constructor crea en borrador para este sitio.
 */
final class Digitalisimo_AI_Site_Design {
	/**
	 * Secciones por página según el nivel (`nivel`, en pantalla «¿Qué tan completo quieres tu sitio?»): [mínimo, máximo]
	 * para la portada, las páginas de venta (Servicios y la de cada servicio) y las demás. Galería y el aviso de
	 * privacidad son cortas en todos los niveles.
	 */
	const LEVEL_SIZE = array(
		// En Inicio cabe una quinta sección: la galería con las fotos que sobran (ninguna foto se queda fuera).
		'esencial'  => array( 'inicio' => array( 4, 5 ), 'sales' => array( 3, 4 ), '*' => array( 3, 4 ) ),
		'completo'  => array( 'inicio' => array( 8, 12 ), 'sales' => array( 7, 10 ), '*' => array( 6, 8 ) ),
		'detallado' => array( 'inicio' => array( 10, 14 ), 'sales' => array( 9, 12 ), '*' => array( 8, 12 ) ),
	);
	const SHORT_PAGES = array( 'galeria' => array( 3, 5 ), 'politicas' => array( 3, 3 ), 'mapa' => array( 2, 2 ), 'transparencia' => array( 3, 4 ), 'noticias' => array( 3, 4 ) );

	/**
	 * El orden de una página de venta (cerebro, oficio/ventas-en-linea.md, «El orden de una página de venta», el de la
	 * plantilla «venta completa» del kit de ventas de Elements, `digitalisimo-sales`): se pueden quitar bloques, pero los
	 * que quedan van en este orden. promesa → para quién es → quién está detrás → beneficios → autoridad (datos reales) →
	 * prueba social → qué es / qué incluye → cómo funciona → nunca estarás sin apoyo (equipo) → galería → oferta →
	 * garantía → preguntas → WhatsApp y ubicación → cierre.
	 */
	const ORDER = array( 'hero', 'page_hero', 'accesos', 'entradas', 'productos', 'detalle', 'para_quien', 'about', 'beneficios', 'cifras', 'testimonios', 'servicios', 'proceso', 'equipo', 'galeria', 'trayectoria', 'impacto', 'precios', 'oferta', 'donar', 'garantia', 'transparencia', 'faq', 'legal', 'mapa_sitio', 'horario', 'contacto', 'cta' );

	/** Lo que lleva el nivel Esencial (lo indispensable). */
	const ESSENTIAL = array( 'accesos', 'entradas', 'transparencia', 'mapa_sitio', 'donar', 'hero', 'page_hero', 'productos', 'detalle', 'servicios', 'about', 'beneficios', 'galeria', 'precios', 'faq', 'legal', 'contacto', 'horario', 'cta' );

	/** Variantes de cada sección (la primera es la de reserva). */
	const VARIANTS = array(
		'hero'        => array( 'split', 'overlay', 'gradient', 'centered' ),
		'page_hero'   => array( 'band', 'photo', 'minimal' ),
		'beneficios'  => array( 'icons_row', 'icons_left', 'dark_band' ),
		'servicios'   => array( 'cards', 'image_cards', 'numbered' ),
		'about'       => array( 'image_left', 'image_right', 'quote' ),
		'proceso'     => array( 'steps_row', 'steps_vertical' ),
		'galeria'     => array( 'grid3', 'grid4', 'carousel' ),
		'cifras'      => array( 'band', 'row' ),
		'testimonios' => array( 'cards', 'quote' ),
		'equipo'      => array( 'cards', 'list' ),
		'precios'     => array( 'list', 'cards' ),
		'cta'         => array( 'band', 'split', 'photo' ),
		'faq'         => array( 'single', 'two_cols' ),
		'contacto'    => array( 'cards_map', 'split_map' ),
		'horario'     => array( 'card_map', 'band' ),
		'productos'   => array( 'grid' ),
		'para_quien'  => array( 'list', 'cards' ),
		'oferta'      => array( 'stack', 'card' ),
		'garantia'    => array( 'band' ),
		'detalle'     => array( 'split' ),
		'legal'       => array( 'text' ),
		'accesos'     => array( 'grid' ),
		'trayectoria' => array( 'list', 'timeline' ),
		'impacto'     => array( 'band', 'row' ),
		'donar'       => array( 'band' ),
		'entradas'    => array( 'cards' ),
		'transparencia' => array( 'text' ),
		'mapa_sitio'  => array( 'list' ),
		'header'      => array( 'clasico', 'barra', 'centrado' ),
		'footer'      => array( 'columnas', 'cta', 'minimo' ),
	);

	/** Familia de cada giro (los que agregue un filtro caen en «general»). */
	const FAMILY = array(
		'salud'        => 'salud',
		'dental'       => 'salud',
		'veterinaria'  => 'salud',
		'restaurante'  => 'restaurante',
		'belleza'      => 'belleza',
		'abogado'      => 'profesional',
		'contable'     => 'profesional',
		'agencia'      => 'profesional',
		'inmobiliaria' => 'profesional',
		'construccion' => 'industrial',
		'industria'    => 'industrial',
		'taller'       => 'industrial',
		'ropa'         => 'tienda',
		'ferreteria'   => 'tienda',
		'tienda'       => 'tienda',
		'escuela'      => 'educacion',
		'hogar'        => 'hogar',
		'hotel'        => 'turismo',
		'turismo'      => 'turismo',
		'tecnologia'   => 'tecnologia',
		'gimnasio'     => 'gimnasio',
		'otro'         => 'general',
		'independiente' => 'persona',
		'conferencista' => 'persona',
		'blog'         => 'blog',
		'portafolio'   => 'portafolio',
		'ong'          => 'ong',
		'entidad'      => 'gobierno',
	);

	/**
	 * Las secciones de la portada por familia, en orden (las que no tengan datos se omiten). `galeria` sólo entra si hay
	 * fotos para ella; `testimonios` y `equipo` sólo con lo que escribió la persona; `cifras` sólo con datos reales.
	 */
	const HOME = array(
		'salud'       => array( 'hero', 'beneficios', 'servicios', 'about', 'proceso', 'cifras', 'testimonios', 'equipo', 'galeria', 'faq', 'horario', 'cta' ),
		'restaurante' => array( 'hero', 'about', 'servicios', 'galeria', 'testimonios', 'horario', 'beneficios', 'cta' ),
		'belleza'     => array( 'hero', 'servicios', 'about', 'galeria', 'proceso', 'testimonios', 'equipo', 'horario', 'cta' ),
		'profesional' => array( 'hero', 'beneficios', 'servicios', 'about', 'proceso', 'cifras', 'equipo', 'testimonios', 'faq', 'cta' ),
		'industrial'  => array( 'hero', 'servicios', 'beneficios', 'galeria', 'proceso', 'cifras', 'testimonios', 'contacto', 'cta' ),
		'tienda'      => array( 'hero', 'productos', 'servicios', 'beneficios', 'about', 'galeria', 'testimonios', 'horario', 'cta' ),
		'educacion'   => array( 'hero', 'servicios', 'beneficios', 'about', 'proceso', 'equipo', 'testimonios', 'faq', 'cta' ),
		'hogar'       => array( 'hero', 'servicios', 'beneficios', 'proceso', 'galeria', 'testimonios', 'faq', 'contacto', 'cta' ),
		'turismo'     => array( 'hero', 'about', 'servicios', 'galeria', 'testimonios', 'horario', 'cta' ),
		'tecnologia'  => array( 'hero', 'beneficios', 'servicios', 'proceso', 'cifras', 'about', 'testimonios', 'faq', 'cta' ),
		'gimnasio'    => array( 'hero', 'servicios', 'beneficios', 'galeria', 'equipo', 'testimonios', 'horario', 'cta' ),
		'general'     => array( 'hero', 'beneficios', 'servicios', 'about', 'proceso', 'galeria', 'testimonios', 'horario', 'cta' ),
		// Personal: centrado en la persona (su foto, «Sobre mí», trayectoria, testimonios y contenido).
		'persona'     => array( 'hero', 'about', 'trayectoria', 'servicios', 'proceso', 'testimonios', 'galeria', 'entradas', 'faq', 'contacto', 'cta' ),
		'blog'        => array( 'hero', 'entradas', 'about', 'trayectoria', 'beneficios', 'cta' ),
		'portafolio'  => array( 'hero', 'about', 'galeria', 'trayectoria', 'servicios', 'testimonios', 'cta' ),
		// Institución: misión, impacto con cifras de la persona, programas, cómo ayudar y aliados; sin venta agresiva.
		'ong'         => array( 'hero', 'about', 'impacto', 'servicios', 'proceso', 'galeria', 'donar', 'testimonios', 'contacto', 'cta' ),
		'gobierno'    => array( 'hero', 'accesos', 'entradas', 'servicios', 'about', 'horario', 'contacto' ),
	);

	/** Las demás páginas (iguales para todas las familias; la variante y el estilo cambian). */
	const PAGES = array(
		'nosotros'  => array( 'page_hero', 'about', 'beneficios', 'cifras', 'equipo', 'testimonios', 'cta' ),
		'servicios' => array( 'page_hero', 'servicios', 'proceso', 'faq', 'cta' ),
		'tienda'    => array( 'page_hero', 'productos', 'beneficios', 'cta' ),
		'precios'   => array( 'page_hero', 'precios', 'faq', 'cta' ),
		'galeria'   => array( 'page_hero', 'galeria', 'cta' ),
		'citas'     => array( 'page_hero', 'proceso', 'horario', 'cta' ),
		'preguntas' => array( 'page_hero', 'faq', 'contacto', 'cta' ),
		'contacto'  => array( 'page_hero', 'contacto', 'horario', 'cta' ),
		'tramites'  => array( 'page_hero', 'servicios', 'proceso', 'faq', 'horario', 'contacto' ),
		'programas' => array( 'page_hero', 'servicios', 'impacto', 'contacto' ),
		'transparencia' => array( 'page_hero', 'transparencia', 'contacto' ),
		'noticias'  => array( 'page_hero', 'entradas', 'contacto' ),
		'convocatorias' => array( 'page_hero', 'entradas', 'faq', 'contacto' ),
		'agenda'    => array( 'page_hero', 'entradas', 'horario', 'contacto' ),
		'mapa'      => array( 'page_hero', 'mapa_sitio' ),
		'blog'      => array( 'page_hero', 'entradas', 'about', 'cta' ),
		'proyectos' => array( 'page_hero', 'galeria', 'trayectoria', 'testimonios', 'cta' ),
		'admisiones' => array( 'page_hero', 'proceso', 'faq', 'horario', 'contacto', 'cta' ),
		'donar'     => array( 'page_hero', 'impacto', 'donar', 'proceso', 'faq', 'cta' ),
	);

	/** De reserva, en orden, si una página queda con menos secciones que su mínimo. */
	const RESERVE = array( 'beneficios', 'proceso', 'para_quien', 'about', 'servicios', 'oferta', 'cifras', 'faq', 'contacto', 'horario', 'garantia', 'testimonios' );

	/** Lo que no se quita al recortar una página a su máximo. */
	const KEEP = array( 'hero', 'page_hero', 'detalle', 'legal', 'productos', 'servicios', 'oferta', 'galeria', 'faq', 'cta' );

	/** Las páginas de venta (con la estructura completa en Completo y Detallado). */
	public static function is_sales( $page ) {
		return 'servicios' === $page || 0 === strpos( (string) $page, 'servicio-' );
	}

	/** [mínimo, máximo] de secciones de una página con su nivel. */
	public static function size( $page, array $profile ) {
		if ( isset( self::SHORT_PAGES[ $page ] ) ) {
			return self::SHORT_PAGES[ $page ];
		}
		$level = Digitalisimo_AI_Site_Profile::level( $profile, $page );
		$size  = self::LEVEL_SIZE[ $level ] ?? self::LEVEL_SIZE['completo'];
		return 'inicio' === $page ? $size['inicio'] : ( self::is_sales( $page ) ? $size['sales'] : $size['*'] );
	}

	/** Ordena secciones con el orden de una página de venta (las desconocidas, antes del cierre). */
	public static function sort( array $list ) {
		$rank = array_flip( self::ORDER );
		$list = array_values( array_unique( $list ) );
		usort(
			$list,
			function ( $a, $b ) use ( $rank ) {
				return ( $rank[ $a ] ?? 90 ) - ( $rank[ $b ] ?? 90 );
			}
		);
		return $list;
	}

	/** Parejas tipográficas (títulos, texto) por tono y por familia (todas de Google Fonts, como las del kit). */
	const FONT_PAIRS = array(
		'cercano'     => array( array( 'Poppins', 'Open Sans' ), array( 'Nunito Sans', 'Nunito Sans' ), array( 'Rubik', 'Karla' ), array( 'Quicksand', 'Mulish' ) ),
		'profesional' => array( array( 'Montserrat', 'Roboto' ), array( 'Inter', 'Inter' ), array( 'Raleway', 'Lato' ), array( 'Manrope', 'Source Sans 3' ) ),
		'alegre'      => array( array( 'Fredoka', 'Nunito' ), array( 'Baloo 2', 'Nunito Sans' ), array( 'Rubik', 'Rubik' ), array( 'Poppins', 'Open Sans' ) ),
		'elegante'    => array( array( 'Playfair Display', 'Lato' ), array( 'Cormorant Garamond', 'Montserrat' ), array( 'DM Serif Display', 'Inter' ), array( 'Libre Baskerville', 'Source Sans 3' ) ),
		'industrial'  => array( array( 'Oswald', 'Roboto' ), array( 'Barlow Condensed', 'Barlow' ), array( 'Archivo', 'Archivo' ) ),
		'tecnologia'  => array( array( 'Space Grotesk', 'Inter' ), array( 'Sora', 'Inter' ), array( 'Plus Jakarta Sans', 'Plus Jakarta Sans' ) ),
		'restaurante' => array( array( 'Playfair Display', 'Lato' ), array( 'Bitter', 'Open Sans' ), array( 'Rubik', 'Karla' ) ),
		'belleza'     => array( array( 'Cormorant Garamond', 'Montserrat' ), array( 'Playfair Display', 'Lato' ), array( 'Quicksand', 'Mulish' ) ),
	);

	/** Preferencias de forma por familia: radios posibles (px) y si las sombras van. */
	const SHAPES = array(
		'salud'       => array( array( 10, 16, 24 ), array( 'soft', 'none', 'outline' ) ),
		'restaurante' => array( array( 4, 10, 18 ), array( 'soft', 'lifted', 'none' ) ),
		'belleza'     => array( array( 18, 28, 40 ), array( 'soft', 'none' ) ),
		'profesional' => array( array( 0, 4, 8 ), array( 'outline', 'none', 'soft' ) ),
		'industrial'  => array( array( 0, 2, 6 ), array( 'none', 'lifted', 'outline' ) ),
		'tienda'      => array( array( 6, 12, 18 ), array( 'soft', 'lifted', 'outline' ) ),
		'educacion'   => array( array( 10, 16, 24 ), array( 'soft', 'outline' ) ),
		'hogar'       => array( array( 6, 10, 16 ), array( 'lifted', 'soft', 'none' ) ),
		'turismo'     => array( array( 8, 16, 24 ), array( 'soft', 'lifted' ) ),
		'tecnologia'  => array( array( 12, 16, 20 ), array( 'soft', 'outline', 'lifted' ) ),
		'gimnasio'    => array( array( 0, 6, 12 ), array( 'lifted', 'none' ) ),
		'general'     => array( array( 6, 12, 20 ), array( 'soft', 'outline', 'none' ) ),
		'persona'     => array( array( 12, 20, 28 ), array( 'soft', 'none' ) ),
		'blog'        => array( array( 4, 10, 16 ), array( 'outline', 'none' ) ),
		'portafolio'  => array( array( 0, 6, 14 ), array( 'none', 'lifted' ) ),
		'ong'         => array( array( 10, 16, 24 ), array( 'soft', 'outline' ) ),
		'gobierno'    => array( array( 4, 6, 8 ), array( 'outline', 'none' ) ),
	);

	/** Variantes que cada familia prefiere (se elige entre éstas con la semilla; las demás quedan para «otro diseño»). */
	const PREFER = array(
		'restaurante' => array( 'hero' => array( 'overlay', 'split' ), 'servicios' => array( 'image_cards', 'cards' ) ),
		'turismo'     => array( 'hero' => array( 'overlay', 'split' ), 'servicios' => array( 'image_cards', 'cards' ) ),
		'belleza'     => array( 'hero' => array( 'split', 'centered', 'overlay' ), 'servicios' => array( 'image_cards', 'cards' ) ),
		'profesional' => array( 'hero' => array( 'centered', 'split', 'gradient' ), 'servicios' => array( 'numbered', 'cards' ) ),
		'industrial'  => array( 'hero' => array( 'overlay', 'gradient' ), 'beneficios' => array( 'dark_band', 'icons_row' ) ),
		'tecnologia'  => array( 'hero' => array( 'gradient', 'centered' ), 'cifras' => array( 'band' ) ),
		'gimnasio'    => array( 'hero' => array( 'overlay', 'gradient' ), 'beneficios' => array( 'dark_band', 'icons_row' ) ),
		'persona'     => array( 'hero' => array( 'split', 'centered' ), 'about' => array( 'image_left', 'image_right' ) ),
		'portafolio'  => array( 'galeria' => array( 'grid3', 'grid4' ) ),
		// Entidad pública: sin carruseles automáticos y con lo más legible.
		'gobierno'    => array( 'hero' => array( 'split', 'centered' ), 'galeria' => array( 'grid3', 'grid4' ), 'header' => array( 'barra', 'clasico' ) ),
	);

	/** Fondos casi blancos (neutros, sin tono de marca): cálido, frío y neutro. */
	const LIGHTS = array( 'warm' => '#FAF7F2', 'cool' => '#F3F6FA', 'neutral' => '#F5F5F3' );

	/* ------------------------------------------------------------------ */
	/* Semilla y elecciones.                                                */
	/* ------------------------------------------------------------------ */

	public static function family( array $profile ) {
		return self::FAMILY[ (string) ( $profile['giro'] ?? '' ) ] ?? 'general';
	}

	/** La semilla del negocio: su nombre, giro y ciudad, más las veces que pidió «otro diseño». */
	public static function seed( array $profile, $round = 0 ) {
		$key = strtolower( remove_accents( (string) ( $profile['name'] ?? '' ) . '|' . ( $profile['giro'] ?? '' ) . '|' . ( $profile['city'] ?? '' ) ) );
		return (int) ( crc32( $key . '|' . (int) $round ) & 0x7FFFFFFF );
	}

	/** Un número estable de 0 a $n-1 para una decisión (la misma semilla y la misma decisión dan lo mismo). */
	public static function pick( $seed, $what, $n ) {
		$n = max( 1, (int) $n );
		return (int) ( ( crc32( $seed . ':' . $what ) & 0x7FFFFFFF ) % $n );
	}

	/**
	 * El estilo completo del sitio.
	 *
	 * @param array $profile El perfil saneado.
	 * @param int   $round   Cuántas veces se pidió «otro diseño».
	 * @param array $choices Variantes elegidas por el modelo (sección => variante); lo que no exista se ignora.
	 * @param bool|null $keep ¿Se conserva la regla de colores de un sitio que ya existía? (palette()); null, según el sitio.
	 */
	public static function style( array $profile, $round = 0, array $choices = array(), $keep = null ) {
		$seed    = self::seed( $profile, $round );
		$family  = self::family( $profile );
		$tone    = (string) ( $profile['tone'] ?? 'cercano' );
		$variant = array();
		foreach ( self::VARIANTS as $section => $list ) {
			$prefer = self::PREFER[ $family ][ $section ] ?? $list;
			// En otra ronda se puede salir de las preferidas: más variedad cuando la persona pide otro diseño.
			$pool = $round > 0 && 0 === self::pick( $seed, 'free-' . $section, 3 ) ? $list : $prefer;
			$variant[ $section ] = $pool[ self::pick( $seed, 'v-' . $section, count( $pool ) ) ];
			if ( isset( $choices[ $section ] ) && in_array( $choices[ $section ], $list, true ) ) {
				$variant[ $section ] = $choices[ $section ];
			}
		}
		$shape  = self::SHAPES[ $family ] ?? self::SHAPES['general'];
		$radius = $shape[0][ self::pick( $seed, 'radius', count( $shape[0] ) ) ];
		$cards  = $shape[1][ self::pick( $seed, 'cards', count( $shape[1] ) ) ];
		$space  = array( 72, 88, 104 )[ self::pick( $seed, 'space', 3 ) ];
		$scale  = 'gobierno' === $family ? 'grande' : array( 'normal', 'grande', 'compacta' )[ self::pick( $seed, 'scale', 3 ) ];
		// Lo nuevo hereda la forma de los botones que el sitio ya tiene.
		$look   = class_exists( 'Digitalisimo_AI_Site_Look' ) ? Digitalisimo_AI_Site_Look::read() : array();
		$own_br = isset( $look['button_radius'] ) && null !== $look['button_radius'] && Digitalisimo_AI_Site_Look::existing( $look ) ? (int) $look['button_radius'] : null;
		return array(
			'seed'    => $seed,
			'round'   => (int) $round,
			'family'  => $family,
			'variant' => $variant,
			'palette' => self::palette( $profile, $seed, $keep ),
			'lively'  => self::lively( $profile, $keep ),
			'fonts'   => self::fonts( $profile, $seed ),
			'radius'  => (int) $radius,
			'button_radius' => null !== $own_br ? $own_br : ( 'belleza' === $family || 0 === self::pick( $seed, 'pill', 3 ) ? 999 : (int) $radius ),
			'cards'   => $cards,
			'space'   => $space,
			'scale'   => $scale,
			'eyebrow' => 0 !== self::pick( $seed, 'eyebrow', 3 ),
			'upper'   => in_array( $family, array( 'industrial', 'gimnasio' ), true ) || ( 'profesional' === $family && 0 === self::pick( $seed, 'upper', 2 ) ),
			'tone'    => $tone,
			// Accesibilidad reforzada (entidad pública): letra más grande y nada que se mueva solo.
			'accessible' => 'gobierno' === $family,
		);
	}

	/** La pareja tipográfica: la que eligió la persona o una de su tono/familia con la semilla. */
	public static function fonts( array $profile, $seed ) {
		$chosen = (array) ( $profile['fonts'] ?? array() );
		if ( ! empty( $chosen['headings'] ) && ! empty( $chosen['body'] ) ) {
			return array( 'headings' => (string) $chosen['headings'], 'body' => (string) $chosen['body'] );
		}
		// Un sitio que ya existe conserva su letra (Site_Look); lo que la persona eligió gana.
		$site = class_exists( 'Digitalisimo_AI_Site_Look' ) ? Digitalisimo_AI_Site_Look::fonts() : array();
		if ( $site ) {
			return array( 'headings' => ! empty( $chosen['headings'] ) ? (string) $chosen['headings'] : $site['headings'], 'body' => ! empty( $chosen['body'] ) ? (string) $chosen['body'] : $site['body'] );
		}
		$family = self::family( $profile );
		$tone   = (string) ( $profile['tone'] ?? 'cercano' );
		$pairs  = array_merge( self::FONT_PAIRS[ $tone ] ?? self::FONT_PAIRS['cercano'], self::FONT_PAIRS[ $family ] ?? array() );
		$pair   = $pairs[ self::pick( $seed, 'fonts', count( $pairs ) ) ];
		return array( 'headings' => ! empty( $chosen['headings'] ) ? (string) $chosen['headings'] : $pair[0], 'body' => ! empty( $chosen['body'] ) ? (string) $chosen['body'] : $pair[1] );
	}

	/* ------------------------------------------------------------------ */
	/* Colores.                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * ¿El acento de la marca va a los botones y a la llamada final aunque no llegue a 3:1 sobre blanco? (naranjas, dorados,
	 * amarillos: el botón se reconoce por su texto, que sí llega a 4,5:1). No en un sitio que ya existía con su diseño y
	 * del que la persona no eligió otros colores, ni en una entidad pública (contraste reforzado): ahí, la regla de antes.
	 */
	public static function lively( array $profile, $keep = null ) {
		return ! self::keeps( $profile, $keep ) && 'gobierno' !== self::family( $profile );
	}

	/** ¿Un sitio que ya existía con su diseño (o uno hecho con las reglas de antes) conserva sus colores tal cual? */
	private static function keeps( array $profile, $keep ) {
		return null !== $keep ? (bool) $keep : empty( $profile['colors'] ) && class_exists( 'Digitalisimo_AI_Site_Look' ) && Digitalisimo_AI_Site_Look::own_design();
	}

	/**
	 * La paleta del sitio: los cuatro colores de la marca (perfil) y, para que todo se lea, sólo neutros y la decisión
	 * de qué texto va sobre cada fondo (contraste WCAG). Roles: primary, secondary, accent, text (los del sistema del
	 * kit) y light, dark, heading, button, on_button, on_primary, on_secondary, on_dark, border; `mark` (el acento cuando
	 * es texto sobre claro), `band` (la llamada final) y los botones sobre oscuro y sobre la llamada, con su texto.
	 */
	public static function palette( array $profile, $seed = 0, $keep = null ) {
		$P      = 'Digitalisimo_AI_Site_Profile';
		$base   = $P::palette( $profile );
		$lively = self::lively( $profile, $keep );
		$white = '#FFFFFF';
		$ink   = '#14181F';
		$ok    = function ( $a, $b, $min ) use ( $P ) {
			return $P::contrast( $a, $b ) >= $min;
		};
		list( $r, $g, $b ) = sscanf( $base['primary'], '#%02x%02x%02x' );
		$temp  = $r > $b + 30 ? 'warm' : ( $b > $r + 30 ? 'cool' : 'neutral' );
		// Títulos, texto, contornos y enlaces van sobre blanco y sobre el fondo claro: tienen que leerse en el menos claro.
		$paper = self::keeps( $profile, $keep ) ? $white : self::LIGHTS[ $temp ];
		$text  = $ok( $base['text'], $paper, 4.5 ) ? $base['text'] : '#1F2933';
		// El fondo oscuro: el color de la marca más oscuro que deja leer blanco (7:1, o 4,5:1); si ninguno, casi negro.
		$dark = '';
		foreach ( array( 7, 4.5 ) as $min ) {
			foreach ( array( $base['secondary'], $base['primary'], $base['text'] ) as $c ) {
				if ( '' === $dark && $ok( $c, $white, $min ) ) {
					$dark = $c;
				}
			}
		}
		$dark    = '' !== $dark ? $dark : $ink;
		$heading = $ok( $base['primary'], $paper, 4.5 ) ? $base['primary'] : ( $ok( $base['secondary'], $paper, 4.5 ) ? $base['secondary'] : $text );
		// Qué texto va sobre un color: blanco si se lee (4,5:1); si no, el que más contraste dé (texto o casi negro).
		$on = function ( $bg ) use ( $P, $white, $text, $ink, $lively ) {
			if ( $P::contrast( $bg, $white ) >= 4.5 ) {
				return $white;
			}
			$best = $white;
			foreach ( array( $text, $ink ) as $c ) {
				if ( $P::contrast( $bg, $c ) > $P::contrast( $bg, $best ) ) {
					$best = $c;
				}
			}
			// Un color medio en el que ni el blanco ni el casi negro llegan: el negro sí (siempre hay uno de los dos).
			return ! $lively || $P::contrast( $bg, $best ) >= 4.5 ? $best : '#000000';
		};
		// El botón: el primer color de la marca que se distingue del blanco (3:1) y deja leer su texto (4,5:1).
		$button = $dark;
		foreach ( array( $base['accent'], $base['primary'], $base['secondary'] ) as $c ) {
			// Con el acento de la marca vivo basta con que se vea sobre blanco (nunca un crema ni un gris claro).
			$seen = $ok( $c, $white, 3 ) || ( $lively && $ok( $c, $white, 1.25 ) && $P::colorful( $c ) );
			if ( $seen && $P::contrast( $on( $c ), $c ) >= 4.5 ) {
				$button = $c;
				break;
			}
		}
		// La llamada final va en ese mismo color; sin él vivo, en el primero de la marca que deja leer blanco.
		$band = $dark;
		foreach ( $lively ? array( $button ) : array( $base['primary'], $base['secondary'] ) as $c ) {
			if ( $lively || $ok( $c, $white, 4.5 ) ) {
				$band = $c;
				break;
			}
		}
		// El botón sobre el fondo oscuro y sobre la llamada: de la marca si se distingue (3:1); si no, blanco.
		$on_dark_bg = $lively && $ok( $button, $dark, 3 );
		$on_band_bg = $lively && $ok( $dark, $band, 3 );
		return array(
			'primary'      => $base['primary'],
			'secondary'    => $base['secondary'],
			'accent'       => $base['accent'],
			// El texto de la marca se queda como es (es un global del sitio: otras páginas lo usan); lo que pintan las
			// páginas nuevas sobre fondos claros es «ink», el texto que se lee (revisión del 2026-12-04).
			'text'         => $base['text'],
			'ink'          => $text,
			'light'        => self::LIGHTS[ $temp ],
			'dark'         => $dark,
			'heading'      => $heading,
			'button'       => $button,
			'on_button'    => $on( $button ),
			'on_primary'   => $on( $base['primary'] ),
			'on_secondary' => $on( $base['secondary'] ),
			'on_accent'    => $on( $base['accent'] ),
			'on_dark'      => $white,
			'border'       => '#E3E5E8',
			'white'        => $white,
			'mark'           => ! $lively || $ok( $button, self::LIGHTS[ $temp ], 4.5 ) ? $button : $heading,
			'band'           => $band,
			'on_band'        => $on( $band ),
			'band_button'    => $on_band_bg ? $dark : $white,
			'on_band_button' => $on_band_bg ? $white : $heading,
			'dark_button'    => $on_dark_bg ? $button : $white,
			'on_dark_button' => $on_dark_bg ? $on( $button ) : $heading,
		);
	}

	/**
	 * Paletas de partida por familia de giro (primario, secundario, acento, texto), SÓLO para un sitio sin colores propios
	 * ni logo: la semilla del negocio elige una, así dos negocios no salen con la misma. Un sitio que ya existe conserva
	 * los suyos (Site_Profile::palette()).
	 */
	const FAMILY_PALETTES = array(
		'salud'       => array( array( '#0E7C86', '#0B3C49', '#F4A259', '#1F2933' ), array( '#2A7DE1', '#123A5E', '#3CC4A0', '#1F2933' ), array( '#5B8E7D', '#21403A', '#F2B880', '#1F2933' ) ),
		'restaurante' => array( array( '#B5381F', '#3B1F14', '#E9A23B', '#2B1D16' ), array( '#2F5D3A', '#1E2B20', '#D98E04', '#1F2933' ), array( '#8C2F39', '#2D1418', '#E0A458', '#2B1D16' ) ),
		'belleza'     => array( array( '#C0507A', '#3A2233', '#E7B7A3', '#2B2230' ), array( '#8E6C8A', '#2E2433', '#D4A373', '#2B2230' ), array( '#B5838D', '#3D2C2E', '#6D9886', '#2B2230' ) ),
		'profesional' => array( array( '#0F3D5C', '#132331', '#2A9D8F', '#1F2933' ), array( '#1D3557', '#0D1B2A', '#B08D57', '#1F2933' ), array( '#5A3E85', '#1F1633', '#E0A526', '#1F2933' ) ),
		'industrial'  => array( array( '#E07A1F', '#1E2328', '#F2C14E', '#1E2328' ), array( '#C62828', '#212529', '#FFB300', '#212529' ), array( '#1F6FB2', '#14202B', '#F28C28', '#14202B' ) ),
		'tienda'      => array( array( '#6A3EA1', '#24123F', '#F2A20C', '#1F2933' ), array( '#E63E6D', '#2A2C40', '#FFB703', '#1F2933' ), array( '#0B8457', '#10302A', '#F25C54', '#1F2933' ) ),
		'educacion'   => array( array( '#2563B0', '#132F55', '#F5B700', '#1F2933' ), array( '#3A7D44', '#1B3A20', '#F2A541', '#1F2933' ), array( '#C2410C', '#3B1A0B', '#0E7490', '#1F2933' ) ),
		'hogar'       => array( array( '#4F772D', '#233318', '#E9C46A', '#1F2933' ), array( '#2B6F9E', '#14324A', '#F4A261', '#1F2933' ), array( '#A0522D', '#3A1F10', '#6B8F71', '#1F2933' ) ),
		'turismo'     => array( array( '#0096C7', '#023E58', '#F4A261', '#1F2933' ), array( '#2A9D8F', '#163C38', '#E9C46A', '#1F2933' ), array( '#D1495B', '#3A1520', '#00798C', '#1F2933' ) ),
		'tecnologia'  => array( array( '#4F46E5', '#111827', '#06B6D4', '#111827' ), array( '#0EA5E9', '#0F172A', '#22C55E', '#0F172A' ), array( '#7C3AED', '#1E1B2E', '#F59E0B', '#1E1B2E' ) ),
		'gimnasio'    => array( array( '#E11D48', '#111111', '#FACC15', '#111111' ), array( '#F97316', '#18181B', '#22D3EE', '#18181B' ), array( '#16A34A', '#0F1A12', '#FDE047', '#0F1A12' ) ),
		'gobierno'    => array( array( '#7A1F3D', '#2B1520', '#B38E5D', '#1F2933' ), array( '#1F4E79', '#0F2740', '#C9A227', '#1F2933' ) ),
		'general'     => array( array( '#2F6690', '#16324F', '#E09F3E', '#1F2933' ), array( '#5B3E96', '#231942', '#F4A259', '#1F2933' ), array( '#2A7F62', '#123C30', '#E76F51', '#1F2933' ), array( '#B23A48', '#3A1520', '#2A9D8F', '#1F2933' ) ),
		'blog'        => array( array( '#3D5A80', '#1B2A41', '#EE6C4D', '#1F2933' ), array( '#6D597A', '#2D2235', '#E56B6F', '#1F2933' ), array( '#2B9348', '#13401F', '#F2A541', '#1F2933' ) ),
		'portafolio'  => array( array( '#111827', '#374151', '#F43F5E', '#111827' ), array( '#264653', '#132A33', '#E9C46A', '#1F2933' ), array( '#7F5539', '#3B2719', '#3A86FF', '#1F2933' ) ),
		'persona'     => array( array( '#1D4E89', '#0E2747', '#F79824', '#1F2933' ), array( '#7B2CBF', '#2E1150', '#FFB703', '#1F2933' ), array( '#386641', '#1B3320', '#BC4749', '#1F2933' ) ),
		'ong'         => array( array( '#2E8B57', '#173F2A', '#F2A541', '#1F2933' ), array( '#E76F51', '#3D1F16', '#2A9D8F', '#1F2933' ) ),
	);

	/** Los colores propios del kit (`digi_*`) que usan las páginas por su id global. */
	const KIT_COLORS = array(
		'ink'          => 'Texto legible',
		'light'        => 'Fondo claro',
		'dark'         => 'Fondo oscuro',
		'heading'      => 'Títulos',
		'button'       => 'Botón',
		'on_button'    => 'Texto del botón',
		'on_primary'   => 'Texto sobre el primario',
		'on_secondary' => 'Texto sobre el secundario',
		'on_accent'    => 'Texto sobre el acento',
		'on_dark'      => 'Texto sobre oscuro',
		'border'       => 'Bordes',
		'white'        => 'Blanco',
		'mark'           => 'Acento en textos',
		'band'           => 'Llamada final',
		'on_band'        => 'Texto de la llamada',
		'band_button'    => 'Botón de la llamada',
		'on_band_button' => 'Texto del botón de la llamada',
		'dark_button'    => 'Botón sobre oscuro',
		'on_dark_button' => 'Texto del botón sobre oscuro',
	);

	/** El id global de un rol de color (los cuatro del sistema o uno propio `digi_*`). */
	public static function color_id( $role ) {
		return in_array( $role, array( 'primary', 'secondary', 'accent', 'text' ), true ) ? $role : 'digi_' . $role;
	}

	/* ------------------------------------------------------------------ */
	/* Kit global nuevo.                                                    */
	/* ------------------------------------------------------------------ */

	/** Los ajustes del kit nuevo: colores, tipografías, cuerpo, enlaces, botones y ancho del contenido. */
	public static function kit_settings( array $style ) {
		$c     = $style['palette'];
		$f     = $style['fonts'];
		$names = array( 'primary' => 'Primario', 'secondary' => 'Secundario', 'text' => 'Texto', 'accent' => 'Acento' );
		$sys   = array();
		foreach ( $names as $id => $title ) {
			$sys[] = array( '_id' => $id, 'title' => $title, 'color' => $c[ $id ] );
		}
		$custom = array();
		foreach ( self::KIT_COLORS as $role => $title ) {
			$custom[] = array( '_id' => self::color_id( $role ), 'title' => $title, 'color' => $c[ $role ] );
		}
		$typo = array();
		foreach ( array( 'primary' => array( $f['headings'], '700' ), 'secondary' => array( $f['headings'], '600' ), 'text' => array( $f['body'], '400' ), 'accent' => array( $f['body'], '600' ) ) as $id => $t ) {
			$typo[] = array( '_id' => $id, 'title' => $names[ $id ], 'typography_typography' => 'custom', 'typography_font_family' => $t[0], 'typography_font_weight' => $t[1] );
		}
		$px = function ( $n ) {
			return array( 'unit' => 'px', 'size' => $n, 'sizes' => array() );
		};
		$box = function ( $t, $r ) {
			return array( 'unit' => 'px', 'top' => (string) $t, 'right' => (string) $r, 'bottom' => (string) $t, 'left' => (string) $r, 'isLinked' => false );
		};
		$br  = (int) $style['button_radius'];
		$out = array(
			'system_colors'                  => $sys,
			'custom_colors'                  => $custom,
			'system_typography'              => $typo,
			'custom_typography'              => array(),
			'body_background_background'     => 'classic',
			'body_background_color'          => '#FFFFFF',
			'body_color'                     => $c['ink'],
			'body_typography_typography'     => 'custom',
			'body_typography_font_family'    => $f['body'],
			'body_typography_font_size'      => $px( 17 ),
			'body_typography_line_height'    => array( 'unit' => 'em', 'size' => 1.65, 'sizes' => array() ),
			'link_normal_color'              => ! empty( $style['lively'] ) ? $c['mark'] : $c['heading'],
			'link_hover_color'               => $c['dark'],
			'button_typography_typography'   => 'custom',
			'button_typography_font_family'  => $f['body'],
			'button_typography_font_weight'  => '600',
			'button_text_color'              => $c['on_button'],
			'button_background_color'        => $c['button'],
			'button_hover_text_color'        => $c['on_dark'],
			'button_hover_background_color'  => $c['dark'],
			'button_border_radius'           => array( 'unit' => 'px', 'top' => (string) $br, 'right' => (string) $br, 'bottom' => (string) $br, 'left' => (string) $br, 'isLinked' => true ),
			'button_padding'                 => $box( 16, 30 ),
			'container_width'                => $px( 1200 ),
			'space_between_widgets'          => array( 'column' => '20', 'row' => '20', 'isLinked' => true, 'unit' => 'px', 'size' => 20 ),
			'page_title_selector'            => 'h1.entry-title',
			'viewport_md'                    => 768,
			'viewport_lg'                    => 1025,
		);
		foreach ( array( 'h1', 'h2', 'h3' ) as $h ) {
			$out[ $h . '_color' ]                  = $c['heading'];
			$out[ $h . '_typography_typography' ]  = 'custom';
			$out[ $h . '_typography_font_family' ] = $f['headings'];
			$out[ $h . '_typography_font_weight' ] = '700';
		}
		return $out;
	}

	/**
	 * El kit nuevo parte de los ajustes del kit que ya tenía el sitio y sólo cambia lo del diseño: así las páginas que no
	 * hizo el asistente conservan sus colores y letras propios (`custom_*` por su id) y los cortes del teléfono y la
	 * tableta (`viewport_*`, `active_breakpoints`).
	 */
	public static function merge_kit( array $base, array $design, array $keep = array() ) {
		// Del kit anterior no se heredan su nombre, logo, icono ni CSS propio, ni los globales de lo que pinta el diseño
		// (un global gana al valor y pisaría los colores y la letra nuevos).
		foreach ( array( 'site_name', 'site_description', 'site_logo', 'site_favicon', 'custom_css' ) as $key ) {
			unset( $base[ $key ] );
		}
		// Un sitio que ya existe conserva lo de su kit ORIGINAL que diga $keep (Builder::kept_style(): su fondo, su texto,
		// su ancho y, si la persona no eligió otros colores, sus títulos y enlaces), con sus globales: el diseño no los
		// fuerza (revisión del 2026-12-04). Sobre el kit del propio asistente, manda lo que la persona eligió.
		foreach ( array_keys( (array) ( $keep['values'] ?? array() ) + (array) ( $keep['globals'] ?? array() ) ) as $key ) {
			unset( $design[ $key ] );
		}
		$base = self::strip_globals( $base, array_keys( $design ) );
		$out  = array_merge( $base, $design );
		foreach ( (array) ( $keep['values'] ?? array() ) as $key => $value ) {
			$out[ $key ] = $value;
		}
		foreach ( (array) ( $keep['globals'] ?? array() ) as $key => $link ) {
			$out['__globals__'][ $key ] = $link;
		}
		foreach ( array( 'custom_colors', 'custom_typography' ) as $list ) {
			$mine = array_column( (array) ( $design[ $list ] ?? array() ), '_id' );
			$keep = array_values( array_filter( (array) ( $base[ $list ] ?? array() ), function ( $row ) use ( $mine ) { return is_array( $row ) && ! in_array( $row['_id'] ?? '', $mine, true ); } ) );
			$out[ $list ] = array_merge( $keep, (array) ( $design[ $list ] ?? array() ) );
		}
		foreach ( $base as $key => $value ) {
			if ( 0 === strpos( (string) $key, 'viewport_' ) || 'active_breakpoints' === $key ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/** Lo que un sitio que ya existe conserva de su kit al publicar un diseño nuevo (merge_kit()). */
	const KEEP_STYLE = '/^(body_background_[a-z_]+|body_color|link_(normal|hover)_color|h[1-6]_color|container_width)$/';
	/** Lo mismo cuando la persona eligió otros colores: sus títulos y enlaces siguen a lo elegido. */
	const KEEP_STYLE_CHOSEN = '/^(body_background_[a-z_]+|body_color|container_width)$/';

	/** Quita los globales (`__globals__`) de los controles que escribe el diseño: cuerpo, enlaces, botones, h1–h3 y tipografías. */
	public static function strip_globals( array $settings, array $keys ) {
		if ( empty( $settings['__globals__'] ) || ! is_array( $settings['__globals__'] ) ) {
			return $settings;
		}
		foreach ( array_keys( $settings['__globals__'] ) as $control ) {
			if ( in_array( $control, $keys, true ) || preg_match( '/^(body_|link_|button_|h[1-3]_)|_typography$/', (string) $control ) ) {
				unset( $settings['__globals__'][ $control ] );
			}
		}
		return $settings;
	}

	/* ------------------------------------------------------------------ */
	/* Recetas.                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Las secciones previstas de una página (antes de omitir las que no tienen datos), en el orden de una página de venta.
	 * Completo y Detallado: Inicio y Servicios llevan la estructura completa (promesa, para quién es, beneficios, prueba
	 * social, cómo funciona, oferta, garantía, preguntas, contacto y llamados a la acción). Esencial: lo indispensable.
	 */
	public static function recipe( $page, array $profile ) {
		$level = Digitalisimo_AI_Site_Profile::level( $profile, $page );
		// La estructura de página de venta sólo en Empresa (y Personal que da servicios); Institución, sin venta.
		$clase  = Digitalisimo_AI_Site_Profile::clase( $profile );
		$family = self::family( $profile );
		$sales  = array( 'para_quien', 'beneficios', 'testimonios', 'servicios', 'proceso', 'oferta', 'garantia', 'faq', 'cta' );
		if ( 'institucion' === $clase ) {
			$sales = 'gobierno' === $family ? array( 'servicios', 'proceso', 'faq', 'horario', 'contacto' ) : array( 'beneficios', 'testimonios', 'servicios', 'proceso', 'faq', 'cta' );
		} elseif ( in_array( $family, array( 'blog', 'portafolio' ), true ) ) {
			$sales = array( 'beneficios', 'testimonios', 'servicios', 'faq', 'cta' );
		}
		if ( 'inicio' === $page ) {
			$list = self::HOME[ self::family( $profile ) ] ?? self::HOME['general'];
			if ( 'esencial' !== $level ) {
				$list = array_merge( $list, $sales, array( 'contacto' ) );
			}
			if ( 'landing' === Digitalisimo_AI_Site_Profile::site_type( $profile ) ) {
				$list = array_merge( $list, array( 'faq', 'contacto', 'cta' ) );
			}
		} elseif ( 'servicios' === $page && 'institucion' === $clase ) {
			$list = 'esencial' === $level ? array( 'page_hero', 'servicios', 'cta' ) : array( 'page_hero', 'servicios', 'beneficios', 'proceso', 'testimonios', 'faq', 'contacto', 'cta' );
		} elseif ( 'servicios' === $page ) {
			$list = 'esencial' === $level ? array( 'page_hero', 'servicios', 'cta' ) : array_merge( array( 'page_hero' ), $sales );
		} elseif ( 0 === strpos( (string) $page, 'servicio-' ) ) {
			$list = array( 'page_hero', 'detalle', 'para_quien', 'proceso', 'beneficios', 'oferta', 'garantia', 'faq', 'contacto', 'cta' );
		} elseif ( 'politicas' === $page ) {
			$list = array( 'page_hero', 'legal', 'contacto' );
		} else {
			$list = self::PAGES[ $page ] ?? array( 'page_hero', 'about', 'cta' );
		}
		if ( 'gobierno' === $family ) {
			// Entidad pública: sin llamados de venta ni pagos (los trámites con enlace de pago van en su texto).
			$list = array_values( array_diff( $list, array( 'oferta', 'garantia', 'para_quien', 'cta', 'precios', 'testimonios' ) ) );
		}
		if ( 'esencial' === $level ) {
			$list = array_values( array_intersect( $list, self::ESSENTIAL ) );
		}
		return self::sort( $list );
	}

	/** El mínimo de secciones de una página (con el nivel del perfil, o Completo). */
	public static function min_sections( $page, ?array $profile = null ) {
		return self::size( $page, $profile ?? array( 'nivel' => 'completo' ) )[0];
	}


	/* ------------------------------------------------------------------ */
	/* Fotos.                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Los lugares con foto de cada página, del más importante al menos: [página, lugar, prioridad]. Prioridad 1: la
	 * portada; 2: la foto principal de cada página; 3: lo secundario (presentación, fondos de llamadas); 4: tarjetas.
	 */
	public static function slots( array $plan, array $profile, array $style ) {
		$out = array();
		$v   = $style['variant'];
		foreach ( $plan as $page ) {
			$recipe = self::recipe( $page, $profile );
			$about  = in_array( 'about', $recipe, true );
			foreach ( $recipe as $section ) {
				switch ( $section ) {
					case 'hero':
						$out[] = array( $page, 'portada', 1 );
						break;
					case 'about':
						$out[] = array( $page, 'inicio' === $page ? 'presentacion' : 'principal', 'inicio' === $page ? 3 : 2 );
						break;
					case 'page_hero':
						// La foto principal de la página va arriba si no tiene presentación; con presentación, la banda
						// lleva foto sólo en su variante con foto.
						if ( ! $about ) {
							$out[] = array( $page, 'principal', 2 );
						} elseif ( 'photo' === $v['page_hero'] ) {
							$out[] = array( $page, 'banda', 3 );
						}
						break;
					case 'cta':
						if ( 'photo' === $v['cta'] && 'inicio' === $page ) {
							$out[] = array( $page, 'llamada', 3 );
						}
						break;
					case 'servicios':
						if ( 'image_cards' === $v['servicios'] ) {
							// Un lugar por cada servicio que se muestra (Site_Sections::offers(): hasta 8), no menos.
							foreach ( array_slice( (array) $profile['offers'], 0, 8 ) as $i => $offer ) {
								$out[] = array( $page, 'servicio-' . ( $i + 1 ), 4 );
							}
						}
						break;
				}
			}
		}
		return $out;
	}

	/**
	 * Reparte TODAS las fotos sin repetir ninguna: lugares por prioridad y lo que sobra a la galería (la página Galería
	 * o, sin ella, una galería en la portada). Con página Galería se le guardan al menos tres fotos si hay con qué.
	 *
	 * @return array{slots:array<string,array<string,int>>,gallery:array<string,int[]>}
	 */
	public static function allocate( array $plan, array $profile, array $style, array $fixed = array() ) {
		// Sólo fotos y materiales del negocio: un logo o icono nunca va en una sección, galería ni fondo.
		$logos  = array_map( 'intval', array_merge( array( (int) ( $profile['logo'] ?? 0 ) ), (array) ( $profile['logos'] ?? array() ), (array) ( $profile['found_logos'] ?? array() ) ) );
		$photos = array_values( array_diff( array_unique( array_map( 'intval', (array) $profile['images'] ) ), $logos ) );
		// Sitio personal: la foto de la persona va primero (la portada).
		if ( ! empty( $profile['portrait'] ) && ! in_array( (int) $profile['portrait'], $logos, true ) ) {
			$photos = array_values( array_unique( array_merge( array( (int) $profile['portrait'] ), $photos ) ) );
		}
		// Al ampliar: lo que ya tienen las páginas que existen se queda (`$fixed`); sólo lo libre va a los lugares nuevos.
		$taken = array();
		foreach ( (array) ( $fixed['slots'] ?? array() ) as $list ) {
			$taken = array_merge( $taken, array_values( array_map( 'intval', (array) $list ) ) ); // Por valor: «principal» se repite entre páginas.
		}
		foreach ( (array) ( $fixed['gallery'] ?? array() ) as $list ) {
			$taken = array_merge( $taken, array_values( array_map( 'intval', (array) $list ) ) ); // Por valor: «principal» se repite entre páginas.
		}
		$photos = array_values( array_diff( $photos, $taken ) );
		$slots  = array_values(
			array_filter(
				self::slots( $plan, $profile, $style ),
				function ( $s ) use ( $fixed ) {
					return empty( $fixed['slots'][ $s[0] ][ $s[1] ] );
				}
			)
		);
		usort(
			$slots,
			function ( $a, $b ) {
				return $a[2] - $b[2];
			}
		);
		$n       = count( $photos );
		$gallery = in_array( 'galeria', $plan, true ) ? 'galeria' : 'inicio';
		$keep    = 'galeria' === $gallery ? min( 3, max( 0, $n - 1 ) ) : 0;
		$budget  = max( 0, $n - $keep );
		// Las tarjetas sólo llevan foto si alcanza para todas (una tarjeta sí y otra no se ve dispareja).
		$cards = array_filter( $slots, function ( $s ) { return 4 === $s[2]; } );
		$rest  = array_filter( $slots, function ( $s ) { return 4 !== $s[2]; } );
		if ( count( $rest ) + count( $cards ) > $budget ) {
			$slots = array_values( $rest );
		}
		$out = array( 'slots' => (array) ( $fixed['slots'] ?? array() ), 'gallery' => (array) ( $fixed['gallery'] ?? array() ) );
		$i   = 0;
		foreach ( $slots as $s ) {
			if ( $i >= $budget ) {
				break;
			}
			$out['slots'][ $s[0] ][ $s[1] ] = $photos[ $i++ ];
		}
		$left = array_slice( $photos, $i );
		if ( $left ) {
			$out['gallery'][ $gallery ] = array_values( array_merge( (array) ( $out['gallery'][ $gallery ] ?? array() ), $left ) );
		}
		return $out;
	}
}
