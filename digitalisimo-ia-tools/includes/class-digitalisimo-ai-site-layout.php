<?php
defined( 'ABSPATH' ) || exit;

/**
 * Pinta el sitio desde cero (docs/ASSISTANT.md, «Sitio desde cero»): cada página, el encabezado y el pie son una lista
 * de secciones (las arma Digitalisimo_AI_Site_Sections con la receta del giro y el estilo de
 * Digitalisimo_AI_Site_Design) que aquí se convierten en contenedores de Elementor con los widgets de DIGITALÍSIMO
 * Elements (elementor()) o, sin Elementor, en bloques del editor (html()). La estructura nunca la escribe el modelo.
 *
 * Una sección es un nodo `kind: section` y dentro hay cajas (`kind: box`) y widgets (`type`). Nodo: `dir` (row|column),
 * `children`, `bg` (rol de color: white, light, primary, secondary, accent, dark), `gradient` ([rol, rol]), `image`
 * (foto de fondo) con `overlay` (rol) y `opacity`, `width`/`width_tablet`/`width_mobile` (%), `card` (tarjeta con el
 * estilo del sitio), `pad`, `gap`, `align`, `justify`, `center`, `min_height` (vh en secciones, px en cajas),
 * `narrow` (ancho de lectura), `hide_mobile`. Widgets: heading, eyebrow, text, button, buttons, image, logo, icon,
 * number, list, cards (compatibilidad), counter, testimonial, map, price_list, gallery, carousel, faq, products, social,
 * menu, divider.
 *
 * Todos los colores son GLOBALES del kit nuevo del sitio (`globals/colors?id=primary`, `…?id=digi_light`…): cambiar un
 * color sólo cambia el kit. Qué color va sobre cada fondo lo decide la paleta (contraste WCAG en Site_Design).
 */
final class Digitalisimo_AI_Site_Layout {
	/** @var array<string,bool> */
	private $used = array();
	/** @var string containers|sections */
	private $variant;
	/** @var array{headings:string,body:string} */
	private $fonts;
	/** @var array El estilo del sitio (Site_Design::style()). */
	private $style;

	/** Tamaños de los títulos por nivel (escritorio, teléfono) y escala. */
	const HEADING_SIZES = array( 'h1' => array( 48, 34 ), 'h2' => array( 36, 28 ), 'h3' => array( 22, 20 ), 'h4' => array( 18, 18 ), 'p' => array( 24, 20 ) );
	const SCALE         = array( 'normal' => 1.0, 'grande' => 1.12, 'compacta' => 0.92 );

	/** Fondos sobre los que el texto es el «sobre-color» de la paleta. */
	const SURFACES = array( 'primary', 'secondary', 'accent', 'dark', 'band' );

	public function __construct( $variant = '', array $fonts = array(), array $style = array() ) {
		$this->variant = 'sections' === $variant ? 'sections' : 'containers';
		$this->fonts   = array_merge( array( 'headings' => 'Poppins', 'body' => 'Open Sans' ), $style['fonts'] ?? array(), $fonts );
		$this->style   = $style + array( 'radius' => 12, 'button_radius' => 12, 'cards' => 'soft', 'space' => 88, 'scale' => 'normal', 'upper' => false, 'palette' => array() );
	}

	/** La variante del sitio: contenedores con el experimento del constructor encendido (lo normal en Elements 4.3). */
	public static function variant() {
		$plugin = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance : null;
		$exp    = $plugin && isset( $plugin->experiments ) && is_object( $plugin->experiments ) ? $plugin->experiments : null;
		if ( $exp && method_exists( $exp, 'is_feature_active' ) ) {
			return $exp->is_feature_active( 'container' ) ? 'containers' : 'sections';
		}
		return 'containers';
	}

	/* ------------------------------------------------------------------ */
	/* Qué lleva cada página (Site_Sections).                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Las secciones de una página.
	 *
	 * @param string $key     inicio, nosotros, servicios, tienda, precios, galeria, citas, preguntas, contacto.
	 * @param array  $profile El perfil saneado.
	 * @param array  $texts   Todos los textos (o sólo los de esa página, como antes).
	 * @param array  $ctx     `style`, `images` (lugar => foto), `gallery` (fotos de la galería), `urls`, `store`, `all`.
	 */
	public static function spec( $key, array $profile, array $texts, array $ctx = array() ) {
		return Digitalisimo_AI_Site_Sections::page( $key, $profile, $texts, $ctx );
	}

	public static function header_spec( array $profile, $menu_slug, array $ctx = array() ) {
		return Digitalisimo_AI_Site_Sections::header( $profile, (string) $menu_slug, $ctx );
	}

	public static function footer_spec( array $profile, array $texts = array(), array $ctx = array() ) {
		return Digitalisimo_AI_Site_Sections::footer( $profile, $texts, $ctx );
	}

	/** Teléfono, WhatsApp, correo y dirección, con su enlace. */
	public static function contact_list( array $p ) {
		$out = array();
		if ( '' !== $p['whatsapp'] ) {
			$out[] = array( 'text' => 'WhatsApp: ' . $p['whatsapp'], 'url' => Digitalisimo_AI_Site_Profile::whatsapp_url( $p ), 'icon' => 'whatsapp', 'label' => 'WhatsApp', 'value' => $p['whatsapp'] );
		}
		if ( '' !== $p['phone'] ) {
			$out[] = array( 'text' => 'Teléfono: ' . $p['phone'], 'url' => 'tel:+' . Digitalisimo_AI_Site_Profile::phone_full( $p ), 'icon' => 'phone', 'label' => 'Teléfono', 'value' => $p['phone'] );
		}
		if ( '' !== $p['email'] ) {
			$out[] = array( 'text' => $p['email'], 'url' => 'mailto:' . $p['email'], 'icon' => 'email', 'label' => 'Correo', 'value' => $p['email'] );
		}
		if ( '' !== $p['address'] ) {
			$out[] = array( 'text' => Digitalisimo_AI_Site_Profile::address_line( $p ), 'icon' => 'pin', 'label' => 'Dirección', 'value' => Digitalisimo_AI_Site_Profile::address_line( $p ) );
		}
		return $out;
	}

	/** El botón principal: a WhatsApp con un saludo, al teléfono o a la página de contacto. */
	public static function cta( array $p, $text, array $urls ) {
		$giros = Digitalisimo_AI_Site_Profile::giros();
		$text  = '' !== trim( (string) $text ) ? (string) $text : (string) ( $giros[ $p['giro'] ]['cta'] ?? 'Quiero más información' );
		if ( '' !== $p['whatsapp'] ) {
			$url = Digitalisimo_AI_Site_Profile::whatsapp_url( $p ) . '?text=' . rawurlencode( 'Hola, ' . self::lower( $text ) . '.' );
		} elseif ( 'store' === Digitalisimo_AI_Site_Profile::site_type( $p ) && ! empty( $urls['tienda'] ) ) {
			$url = $urls['tienda'];
		} elseif ( '' !== $p['phone'] ) {
			$url = 'tel:+' . Digitalisimo_AI_Site_Profile::phone_full( $p );
		} elseif ( ! empty( $urls['contacto'] ) ) {
			$url = $urls['contacto'];
		} elseif ( '' !== $p['email'] ) {
			$url = 'mailto:' . $p['email'];
		} else {
			return array();
		}
		return array( 'type' => 'button', 'text' => $text, 'url' => $url );
	}

	private static function lower( $t ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $t ) : strtolower( (string) $t );
	}

	/* ------------------------------------------------------------------ */
	/* Elementor.                                                           */
	/* ------------------------------------------------------------------ */

	/** Los elementos de Elementor (`_elementor_data`) de una lista de secciones. */
	public function elementor( array $spec ) {
		$out = array();
		foreach ( $spec as $section ) {
			$section = self::normalize( $section );
			if ( ! $section ) {
				continue;
			}
			$node = 'containers' === $this->variant ? $this->container( $section, 'light', true ) : $this->classic( $section );
			if ( $node ) {
				$out[] = $node;
			}
		}
		return $out;
	}

	/** Lo de antes (`columns`/`items`/`row`) como nodos. */
	private static function normalize( $s ) {
		if ( ! is_array( $s ) || ! $s ) {
			return array();
		}
		if ( isset( $s['kind'] ) ) {
			return $s;
		}
		if ( ! empty( $s['columns'] ) ) {
			$cols = array();
			foreach ( $s['columns'] as $col ) {
				$cols[] = array( 'kind' => 'box', 'dir' => 'column', 'width' => round( 100 / max( 1, count( $s['columns'] ) ) - 2, 2 ), 'width_mobile' => 100, 'children' => $col );
			}
			return array( 'kind' => 'section', 'bg' => $s['bg'] ?? 'white', 'dir' => 'row', 'children' => $cols );
		}
		return array( 'kind' => 'section', 'bg' => $s['bg'] ?? 'white', 'dir' => empty( $s['row'] ) ? 'column' : 'row', 'row' => ! empty( $s['row'] ), 'center' => empty( $s['row'] ), 'children' => (array) ( $s['items'] ?? array() ) );
	}

	/** El fondo de un nodo: devuelve la superficie que ve el texto de dentro (light o un rol oscuro). */
	private function surface( array $node, $parent ) {
		if ( ! empty( $node['image'] ) ) {
			return 'dark';
		}
		if ( ! empty( $node['gradient'] ) ) {
			return 'dark';
		}
		$bg = (string) ( $node['bg'] ?? '' );
		if ( in_array( $bg, self::SURFACES, true ) ) {
			return $this->on( $bg ) === 'white' ? $bg : 'light-on-' . $bg;
		}
		if ( in_array( $bg, array( 'white', 'light' ), true ) || ! empty( $node['card'] ) ) {
			return 'light';
		}
		return $parent;
	}

	/** ¿El texto sobre este rol es blanco? (según la paleta; sin paleta, los oscuros sí). */
	private function on( $role ) {
		$p = (array) $this->style['palette'];
		if ( ! $p ) {
			return 'white';
		}
		$on = (string) ( $p[ 'on_' . $role ] ?? '#FFFFFF' );
		return '#FFFFFF' === strtoupper( $on ) ? 'white' : 'ink';
	}

	private function is_dark( $surface ) {
		return in_array( $surface, self::SURFACES, true );
	}

	/** El rol del texto sobre una superficie. */
	private function fg( $surface, $kind = 'text' ) {
		if ( $this->is_dark( $surface ) ) {
			return 'dark' === $surface ? 'on_dark' : 'on_' . $surface;
		}
		if ( 0 === strpos( (string) $surface, 'light-on-' ) ) {
			return 'on_' . substr( $surface, 9 );
		}
		return 'heading' === $kind ? 'heading' : 'ink';
	}

	/** El botón (o el disco de un ícono) y su texto sobre una superficie: [rol, rol del texto]. */
	private function button_on( $surface ) {
		if ( 'light' === $surface ) {
			return array( 'button', 'on_button' );
		}
		if ( in_array( $surface, array( 'band', 'light-on-band' ), true ) ) {
			return array( 'band_button', 'on_band_button' );
		}
		return 'dark' === $surface ? array( 'dark_button', 'on_dark_button' ) : array( 'white', 'heading' );
	}

	private function container( array $node, $parent, $top ) {
		$surface  = $this->surface( $node, $parent );
		$children = array();
		foreach ( (array) ( $node['children'] ?? array() ) as $child ) {
			if ( ! is_array( $child ) || ! $child ) {
				continue;
			}
			if ( isset( $child['kind'] ) ) {
				$el = $this->container( $child, $surface, false );
			} else {
				$el = $this->widget_of( $child, $surface );
			}
			if ( $el ) {
				$children[] = $el;
			}
		}
		if ( ! $children ) {
			return null;
		}
		$s   = array();
		$dir = 'row' === ( $node['dir'] ?? 'column' ) ? 'row' : 'column';
		if ( $top ) {
			$pad  = (int) ( $node['pad'] ?? ( ! empty( $node['row'] ) ? 14 : $this->style['space'] ) );
			$side = 24;
			$s['padding']        = self::box( $pad, $side );
			$s['padding_mobile'] = self::box( ! empty( $node['row'] ) ? 10 : max( 44, (int) round( $pad * 0.6 ) ), 18 );
			$s['content_width']  = empty( $node['full'] ) ? 'boxed' : 'full';
			if ( ! empty( $node['narrow'] ) ) {
				$s['boxed_width'] = self::px( 860 );
			}
		} else {
			$s['content_width'] = 'full';
			if ( isset( $node['pad'] ) ) {
				$s['padding']        = self::box( (int) $node['pad'], (int) $node['pad'] );
				$s['padding_mobile'] = self::box( min( 24, (int) $node['pad'] ), min( 20, (int) $node['pad'] ) );
			}
		}
		$s['flex_direction'] = $dir;
		if ( 'row' === $dir ) {
			$s['flex_direction_mobile'] = ! empty( $node['row'] ) ? 'row' : 'column';
			$s['flex_wrap']             = ! empty( $node['wrap'] ) ? 'wrap' : ( ! empty( $node['row'] ) ? 'nowrap' : 'wrap' );
			$s['flex_align_items']      = $node['align'] ?? 'center';
			if ( ! empty( $node['reverse_mobile'] ) ) {
				$s['flex_direction_mobile'] = 'column-reverse';
			}
		} else {
			$s['flex_align_items'] = ! empty( $node['center'] ) ? 'center' : ( $node['align'] ?? 'stretch' );
		}
		if ( ! empty( $node['justify'] ) ) {
			$s['flex_justify_content'] = $node['justify'];
		} elseif ( 'column' === $dir && ! empty( $node['center'] ) ) {
			$s['flex_justify_content'] = 'center';
		}
		$gap = (int) ( $node['gap'] ?? ( 'row' === $dir ? 32 : 16 ) );
		$s['flex_gap'] = array( 'unit' => 'px', 'size' => $gap, 'column' => (string) $gap, 'row' => (string) $gap, 'isLinked' => true );
		foreach ( array( 'width', 'width_tablet', 'width_mobile' ) as $w ) {
			if ( isset( $node[ $w ] ) ) {
				$s[ $w ] = array( 'unit' => '%', 'size' => (float) $node[ $w ], 'sizes' => array() );
			}
		}
		if ( isset( $node['width'] ) && ! isset( $node['width_mobile'] ) ) {
			$s['width_mobile'] = array( 'unit' => '%', 'size' => 100, 'sizes' => array() );
		}
		if ( ! empty( $node['center'] ) ) {
			$s['text_align'] = 'center';
		}
		if ( ! empty( $node['min_height'] ) ) {
			$s['min_height']        = array( 'unit' => $top ? 'vh' : 'px', 'size' => (int) $node['min_height'], 'sizes' => array() );
			$s['min_height_mobile'] = array( 'unit' => $top ? 'vh' : 'px', 'size' => $top ? (int) round( $node['min_height'] * 0.8 ) : (int) $node['min_height'], 'sizes' => array() );
		}
		$this->background( $s, $node );
		if ( ! empty( $node['card'] ) ) {
			$this->card( $s, (string) ( $node['card_on'] ?? $parent ) );
		} elseif ( isset( $node['radius'] ) ) {
			$s['border_radius'] = self::corners( (int) $node['radius'] );
		}
		if ( ! empty( $node['hide_mobile'] ) ) {
			$s['hide_mobile'] = 'hidden-mobile';
		}
		if ( ! empty( $node['name'] ) ) {
			// La sección y su variante como clases (para las pruebas y para quien quiera darle estilo).
			$clean            = function ( $v ) {
				return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $v );
			};
			$s['css_classes'] = 'dsw-' . $clean( $node['name'] ) . ( ! empty( $node['variant'] ) ? ' dsw-v-' . $clean( $node['variant'] ) : '' );
		}
		// En la cabecera, el botón no cabe en el teléfono (va en la portada); el logo y el menú siempre.
		if ( ! empty( $node['row'] ) && $top ) {
			foreach ( $children as $i => $w ) {
				if ( 'button' === ( $w['widgetType'] ?? '' ) ) {
					$children[ $i ]['settings']['hide_mobile'] = 'hidden-mobile';
				}
			}
		}
		return array( 'id' => $this->id(), 'elType' => 'container', 'settings' => $s, 'elements' => $children, 'isInner' => ! $top );
	}

	/** Fondo: color global, degradado entre dos globales o foto con un velo del color oscuro. */
	private function background( array &$s, array $node ) {
		if ( ! empty( $node['image'] ) ) {
			$id                         = (int) $node['image'];
			$s['background_background'] = 'classic';
			$s['background_image']      = array( 'url' => function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $id ) : '', 'id' => $id, 'size' => '', 'source' => 'library' );
			$s['background_position']   = 'center center';
			$s['background_size']       = 'cover';
			$s['background_repeat']     = 'no-repeat';
			$s['background_overlay_background'] = 'classic';
			$s['background_overlay_color']      = '';
			$s['__globals__']['background_overlay_color'] = 'globals/colors?id=' . Digitalisimo_AI_Site_Design::color_id( $node['overlay'] ?? 'dark' );
			$s['background_overlay_opacity']    = array( 'unit' => 'px', 'size' => (float) ( $node['opacity'] ?? 0.62 ), 'sizes' => array() );
			return;
		}
		if ( ! empty( $node['gradient'] ) ) {
			// Robusto: debajo, el fondo oscuro LISO de la paleta (global; siempre se pinta y deja leer el texto claro);
			// encima, el degradado como velo, con su tipo y sus paradas explícitos (sin «gradient_type», Elementor no
			// escribe la regla del degradado: en Chrome la banda salía transparente, texto blanco sobre blanco).
			list( $a, $b )                        = $node['gradient'];
			$s['background_background']           = 'classic';
			$s['background_color']                = '';
			$s['__globals__']['background_color'] = 'globals/colors?id=' . Digitalisimo_AI_Site_Design::color_id( $a );
			$pal = (array) $this->style['palette'];
			if ( ! empty( $pal[ $a ] ) && ! empty( $pal[ $b ] ) ) {
				$s['background_overlay_background']     = 'gradient';
				$s['background_overlay_gradient_type']  = 'linear';
				$s['background_overlay_color']          = $pal[ $a ];
				$s['background_overlay_color_stop']     = array( 'unit' => '%', 'size' => 0, 'sizes' => array() );
				$s['background_overlay_color_b']        = $pal[ $b ];
				$s['background_overlay_color_b_stop']   = array( 'unit' => '%', 'size' => 100, 'sizes' => array() );
				$s['background_overlay_gradient_angle'] = array( 'unit' => 'deg', 'size' => (int) ( $node['angle'] ?? 135 ), 'sizes' => array() );
				$s['background_overlay_opacity']        = array( 'unit' => 'px', 'size' => 1, 'sizes' => array() );
			}
			return;
		}
		$bg = (string) ( $node['bg'] ?? '' );
		if ( '' !== $bg && 'none' !== $bg ) {
			$s['background_background']               = 'classic';
			$s['background_color']                    = '';
			$s['__globals__']['background_color']     = 'globals/colors?id=' . Digitalisimo_AI_Site_Design::color_id( $bg );
		}
	}

	/** Una tarjeta con el estilo del sitio: sombra suave, marcada, borde o plana. */
	private function card( array &$s, $on ) {
		$r                  = (int) $this->style['radius'];
		$s['border_radius'] = self::corners( $r );
		$style              = (string) $this->style['cards'];
		if ( ! isset( $s['background_background'] ) ) {
			$s['background_background']           = 'classic';
			$s['background_color']                = '';
			$s['__globals__']['background_color'] = 'globals/colors?id=' . Digitalisimo_AI_Site_Design::color_id( 'none' === $style && 'light' !== $on ? 'light' : 'white' );
		}
		if ( 'soft' === $style || 'lifted' === $style ) {
			$s['box_shadow_box_shadow_type'] = 'yes';
			$s['box_shadow_box_shadow']      = 'soft' === $style
				? array( 'horizontal' => 0, 'vertical' => 8, 'blur' => 28, 'spread' => 0, 'color' => 'rgba(16,24,40,0.08)' )
				: array( 'horizontal' => 0, 'vertical' => 18, 'blur' => 40, 'spread' => -6, 'color' => 'rgba(16,24,40,0.18)' );
		} elseif ( 'outline' === $style ) {
			$s['border_border']                   = 'solid';
			$s['border_width']                    = self::box( 1, 1 );
			$s['border_color']                    = '';
			$s['__globals__']['border_color']     = 'globals/colors?id=digi_border';
		}
		if ( ! isset( $s['padding'] ) ) {
			$s['padding']        = self::box( 32, 28 );
			$s['padding_mobile'] = self::box( 24, 20 );
		}
	}

	/** Secciones clásicas (sitios sin contenedores): sección > columnas > widgets (lo más hondo se aplana). */
	private function classic( array $section ) {
		$surface = $this->surface( $section, 'light' );
		$cols    = array();
		$parts   = 'row' === ( $section['dir'] ?? 'column' ) ? (array) $section['children'] : array( array( 'kind' => 'box', 'children' => (array) $section['children'] ) );
		foreach ( $parts as $part ) {
			$widgets = array();
			foreach ( self::flatten( isset( $part['kind'] ) ? $part : array( 'kind' => 'box', 'children' => array( $part ) ) ) as $item ) {
				$w = $this->widget_of( $item, $surface );
				if ( $w ) {
					$widgets[] = $w;
				}
			}
			if ( $widgets ) {
				$cols[] = $widgets;
			}
		}
		if ( ! $cols ) {
			return null;
		}
		$s = array( 'padding' => self::box( (int) ( $section['pad'] ?? $this->style['space'] ), 20 ), 'padding_mobile' => self::box( 44, 16 ) );
		$this->background( $s, $section );
		$count = count( $cols );
		$out   = array();
		foreach ( $cols as $widgets ) {
			$out[] = array( 'id' => $this->id(), 'elType' => 'column', 'settings' => array( '_column_size' => (int) floor( 100 / $count ), '_inline_size' => null ), 'elements' => $widgets, 'isInner' => false );
		}
		$s += array( 'content_width' => self::px( 1200 ), 'structure' => $count > 1 ? (string) ( min( $count, 6 ) * 10 ) : '' );
		return array( 'id' => $this->id(), 'elType' => 'section', 'settings' => $s, 'elements' => $out, 'isInner' => false );
	}

	/** Los widgets de un árbol, en orden. */
	public static function flatten( array $node ) {
		$out = array();
		foreach ( (array) ( $node['children'] ?? array() ) as $child ) {
			if ( ! is_array( $child ) || ! $child ) {
				continue;
			}
			if ( isset( $child['kind'] ) ) {
				$out = array_merge( $out, self::flatten( $child ) );
			} else {
				$out[] = $child;
			}
		}
		return $out;
	}

	private function id() {
		do {
			$id = substr( md5( uniqid( '', true ) . count( $this->used ) . wp_rand() ), 0, 7 );
		} while ( isset( $this->used[ $id ] ) || ctype_digit( $id ) );
		$this->used[ $id ] = true;
		return $id;
	}

	private static function px( $size ) {
		return array( 'unit' => 'px', 'size' => $size, 'sizes' => array() );
	}

	private static function box( $t, $r = null ) {
		$r = null === $r ? $t : $r;
		return array( 'unit' => 'px', 'top' => (string) $t, 'right' => (string) $r, 'bottom' => (string) $t, 'left' => (string) $r, 'isLinked' => $t === $r );
	}

	private static function corners( $r ) {
		return array( 'unit' => 'px', 'top' => (string) $r, 'right' => (string) $r, 'bottom' => (string) $r, 'left' => (string) $r, 'isLinked' => true );
	}

	/** Un color global del kit. */
	private static function color( array &$s, $key, $role ) {
		$s[ $key ]                = '';
		$s['__globals__'][ $key ] = 'globals/colors?id=' . Digitalisimo_AI_Site_Design::color_id( $role );
	}

	private static function font( array &$s, $role, $prefix = 'typography' ) {
		$s['__globals__'][ $prefix . '_typography' ] = 'globals/typography?id=' . $role;
	}

	private function heading_font( array &$s, $level, $prefix = 'typography', $size = 0 ) {
		$sizes = self::HEADING_SIZES[ $level ] ?? self::HEADING_SIZES['h2'];
		$k     = self::SCALE[ $this->style['scale'] ] ?? 1.0;
		$s[ $prefix . '_typography' ]       = 'custom';
		$s[ $prefix . '_font_family' ]      = $this->fonts['headings'];
		$s[ $prefix . '_font_weight' ]      = '700';
		$s[ $prefix . '_font_size' ]        = self::px( $size ? $size : (int) round( $sizes[0] * ( in_array( $level, array( 'h1', 'h2' ), true ) ? $k : 1 ) ) );
		$s[ $prefix . '_font_size_mobile' ] = self::px( $size ? min( $size, 40 ) : $sizes[1] );
		$s[ $prefix . '_line_height' ]      = array( 'unit' => 'em', 'size' => 1.18, 'sizes' => array() );
		if ( ! empty( $this->style['upper'] ) && in_array( $level, array( 'h1', 'h2' ), true ) ) {
			$s[ $prefix . '_text_transform' ] = 'uppercase';
			$s[ $prefix . '_letter_spacing' ] = array( 'unit' => 'px', 'size' => 0.5, 'sizes' => array() );
		}
	}

	private static function link( $url ) {
		return array( 'url' => (string) $url, 'is_external' => 0 === strpos( (string) $url, 'http' ) && 0 !== strpos( (string) $url, home_url( '/' ) ) ? 'on' : '', 'nofollow' => '' );
	}

	private function el( $type, array $settings ) {
		return array( 'id' => $this->id(), 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => array() );
	}

	const ICONS = array(
		'check'    => array( 'fas fa-check-circle', 'fa-solid' ),
		'clock'    => array( 'far fa-clock', 'fa-regular' ),
		'whatsapp' => array( 'fab fa-whatsapp', 'fa-brands' ),
		'phone'    => array( 'fas fa-phone-alt', 'fa-solid' ),
		'email'    => array( 'far fa-envelope', 'fa-regular' ),
		'pin'      => array( 'fas fa-map-marker-alt', 'fa-solid' ),
		'star'     => array( 'fas fa-star', 'fa-solid' ),
		'heart'    => array( 'fas fa-heart', 'fa-solid' ),
		'user'     => array( 'fas fa-user', 'fa-solid' ),
		'users'    => array( 'fas fa-users', 'fa-solid' ),
		'calendar' => array( 'far fa-calendar-check', 'fa-regular' ),
		'comment'  => array( 'far fa-comments', 'fa-regular' ),
		'quote'    => array( 'fas fa-quote-left', 'fa-solid' ),
		'medkit'   => array( 'fas fa-stethoscope', 'fa-solid' ),
		'tooth'    => array( 'fas fa-tooth', 'fa-solid' ),
		'paw'      => array( 'fas fa-paw', 'fa-solid' ),
		'utensils' => array( 'fas fa-utensils', 'fa-solid' ),
		'mug'      => array( 'fas fa-mug-hot', 'fa-solid' ),
		'cut'      => array( 'fas fa-cut', 'fa-solid' ),
		'spa'      => array( 'fas fa-spa', 'fa-solid' ),
		'balance'  => array( 'fas fa-balance-scale', 'fa-solid' ),
		'briefcase' => array( 'fas fa-briefcase', 'fa-solid' ),
		'file'     => array( 'far fa-file-alt', 'fa-regular' ),
		'hardhat'  => array( 'fas fa-hard-hat', 'fa-solid' ),
		'tools'    => array( 'fas fa-tools', 'fa-solid' ),
		'truck'    => array( 'fas fa-truck', 'fa-solid' ),
		'bag'      => array( 'fas fa-shopping-bag', 'fa-solid' ),
		'tag'      => array( 'fas fa-tag', 'fa-solid' ),
		'book'     => array( 'fas fa-book-open', 'fa-solid' ),
		'graduate' => array( 'fas fa-graduation-cap', 'fa-solid' ),
		'home'     => array( 'fas fa-home', 'fa-solid' ),
		'wrench'   => array( 'fas fa-wrench', 'fa-solid' ),
		'bed'      => array( 'fas fa-bed', 'fa-solid' ),
		'map'      => array( 'fas fa-map-marked-alt', 'fa-solid' ),
		'laptop'   => array( 'fas fa-laptop-code', 'fa-solid' ),
		'chip'     => array( 'fas fa-microchip', 'fa-solid' ),
		'dumbbell' => array( 'fas fa-dumbbell', 'fa-solid' ),
		'bolt'     => array( 'fas fa-bolt', 'fa-solid' ),
		'shield'   => array( 'fas fa-shield-alt', 'fa-solid' ),
		'handshake' => array( 'far fa-handshake', 'fa-regular' ),
		'leaf'     => array( 'fas fa-leaf', 'fa-solid' ),
		'arrow'    => array( 'fas fa-arrow-right', 'fa-solid' ),
		'link'     => array( 'fas fa-link', 'fa-solid' ),
	);

	const SOCIAL_ICONS = array(
		'facebook'        => 'fab fa-facebook-f',
		'instagram'       => 'fab fa-instagram',
		'tiktok'          => 'fab fa-tiktok',
		'youtube'         => 'fab fa-youtube',
		'x'               => 'fab fa-twitter',
		'linkedin'        => 'fab fa-linkedin-in',
		'google_business' => 'fab fa-google',
		'google_maps'     => 'fas fa-map-marker-alt',
	);

	private static function icon( $name ) {
		$i = self::ICONS[ $name ] ?? self::ICONS['check'];
		return array( 'value' => $i[0], 'library' => $i[1] );
	}

	private function widget_of( array $item, $surface ) {
		$dark    = $this->is_dark( $surface ) || 0 === strpos( (string) $surface, 'light-on-' );
		$fg      = $this->fg( $surface );
		$head    = $this->fg( $surface, 'heading' );
		$align   = (string) ( $item['align'] ?? '' );
		$set_align = function ( array &$s, $key = 'align' ) use ( $align ) {
			if ( '' !== $align ) {
				$s[ $key ] = $align;
			}
		};
		switch ( $item['type'] ?? '' ) {
			case 'heading':
				if ( '' === trim( (string) ( $item['text'] ?? '' ) ) ) {
					return null;
				}
				$level = $item['level'] ?? 'h2';
				$s     = array( 'title' => esc_html( $item['text'] ), 'header_size' => $level );
				self::color( $s, 'title_color', $item['color'] ?? $head );
				$this->heading_font( $s, $level, 'typography', (int) ( $item['size'] ?? 0 ) );
				$set_align( $s );
				if ( ! empty( $item['link'] ) ) {
					$s['link'] = self::link( $item['link'] );
				}
				return $this->el( 'heading', $s );
			case 'wordmark':
				// Sin logo: el nombre del sitio como logotipo tipográfico (letra de títulos del kit, gruesa, con su color),
				// también en el teléfono.
				$s = array( 'title' => esc_html( (string) $item['text'] ), 'header_size' => 'p', 'link' => self::link( (string) ( $item['link'] ?? home_url( '/' ) ) ) );
				self::color( $s, 'title_color', $dark ? $fg : 'heading' );
				$s['typography_typography']       = 'custom';
				$s['typography_font_family']      = $this->fonts['headings'];
				$s['typography_font_weight']      = '800';
				$s['typography_font_size']        = self::px( 26 );
				$s['typography_font_size_mobile'] = self::px( 20 );
				$s['typography_letter_spacing']   = array( 'unit' => 'px', 'size' => -0.5, 'sizes' => array() );
				$s['typography_line_height']      = array( 'unit' => 'em', 'size' => 1, 'sizes' => array() );
				$s['_css_classes']                = 'dsw-wordmark';
				$set_align( $s );
				return $this->el( 'heading', $s );
			case 'eyebrow':
				if ( '' === trim( (string) ( $item['text'] ?? '' ) ) ) {
					return null;
				}
				$s = array( 'title' => esc_html( $item['text'] ), 'header_size' => 'p' );
				self::color( $s, 'title_color', $dark ? $fg : 'heading' );
				$s['typography_typography']       = 'custom';
				$s['typography_font_family']      = $this->fonts['body'];
				$s['typography_font_weight']      = '700';
				$s['typography_font_size']        = self::px( 14 );
				$s['typography_font_size_mobile'] = self::px( 16 );
				$s['typography_line_height']      = array( 'unit' => 'em', 'size' => 1.4, 'sizes' => array() );
				$s['typography_text_transform']   = 'uppercase';
				$s['typography_letter_spacing']   = array( 'unit' => 'px', 'size' => 2, 'sizes' => array() );
				$s['typography_letter_spacing_mobile'] = array( 'unit' => 'px', 'size' => 1, 'sizes' => array() );
				$set_align( $s );
				return $this->el( 'heading', $s );
			case 'number':
				$s = array( 'title' => esc_html( (string) $item['text'] ), 'header_size' => 'p' );
				self::color( $s, 'title_color', $dark ? $fg : 'mark' );
				$this->heading_font( $s, 'h1', 'typography', (int) ( $item['size'] ?? 44 ) );
				$set_align( $s );
				return $this->el( 'heading', $s );
			case 'text':
				if ( '' === trim( (string) ( $item['text'] ?? '' ) ) ) {
					return null;
				}
				$s = array( 'editor' => self::paragraphs( $item['text'] ) );
				self::color( $s, 'text_color', $fg );
				self::font( $s, 'text' );
				if ( ! empty( $item['small'] ) ) {
					$s['align'] = 'center';
				}
				if ( ! empty( $item['lead'] ) ) {
					unset( $s['__globals__']['typography_typography'] );
					$s['typography_typography']  = 'custom';
					$s['typography_font_family'] = $this->fonts['body'];
					$s['typography_font_size']   = self::px( 20 );
					$s['typography_font_size_mobile'] = self::px( 18 );
					$s['typography_line_height'] = array( 'unit' => 'em', 'size' => 1.6, 'sizes' => array() );
				}
				$set_align( $s );
				return $this->el( 'text-editor', $s );
			case 'button':
				if ( empty( $item['url'] ) || '' === trim( (string) ( $item['text'] ?? '' ) ) ) {
					return null;
				}
				$r = (int) $this->style['button_radius'];
				$s = array( 'text' => esc_html( $item['text'] ), 'link' => self::link( $item['url'] ), 'size' => $item['size'] ?? 'md', 'border_radius' => self::corners( $r ) );
				$outline = 'outline' === ( $item['variant'] ?? '' );
				if ( $outline ) {
					$s['background_color']   = 'transparent';
					$s['border_border']      = 'solid';
					$s['border_width']       = self::box( 2, 2 );
					self::color( $s, 'border_color', $dark ? $fg : 'heading' );
					self::color( $s, 'button_text_color', $dark ? $fg : 'heading' );
				} else {
					list( $bg, $on ) = $this->button_on( $surface );
					self::color( $s, 'background_color', $bg );
					self::color( $s, 'button_text_color', $on );
				}
				self::color( $s, 'button_background_hover_color', $dark ? 'light' : 'dark' );
				self::color( $s, 'hover_color', $dark ? 'heading' : 'on_dark' );
				self::font( $s, 'accent' );
				$s['text_padding'] = self::box( 16, 30 );
				if ( ! empty( $item['icon'] ) ) {
					$s['selected_icon'] = self::icon( $item['icon'] );
					$s['icon_align']    = 'row';
					$s['icon_indent']   = self::px( 8 );
				}
				$set_align( $s );
				return $this->el( 'button', $s );
			case 'image':
			case 'logo':
				$id  = (int) ( $item['id'] ?? 0 );
				$url = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $id ) : '';
				if ( ! $id ) {
					return null;
				}
				$s = array(
					'image'      => array( 'url' => $url, 'id' => $id, 'alt' => (string) ( $item['alt'] ?? '' ), 'source' => 'library' ),
					'image_size' => 'logo' === $item['type'] ? 'medium' : 'large',
				);
				if ( 'logo' === $item['type'] ) {
					// El logo siempre se ve: también en el teléfono (sólo más chico).
					$s['width']        = array( 'unit' => 'px', 'size' => (int) ( $item['width'] ?? 170 ), 'sizes' => array() );
					$s['width_mobile'] = array( 'unit' => 'px', 'size' => (int) ( $item['width_mobile'] ?? 130 ), 'sizes' => array() );
					$s['align']        = $item['align'] ?? 'left';
					$s['link_to']      = 'custom';
					$s['link']         = self::link( home_url( '/' ) );
				} else {
					$s['width']               = array( 'unit' => '%', 'size' => 100, 'sizes' => array() );
					$s['image_border_radius'] = self::corners( isset( $item['radius'] ) ? (int) $item['radius'] : (int) $this->style['radius'] );
					if ( ! empty( $item['height'] ) ) {
						$s['height']        = array( 'unit' => 'px', 'size' => (int) $item['height'], 'sizes' => array() );
						$s['height_mobile'] = array( 'unit' => 'px', 'size' => min( 300, (int) $item['height'] ), 'sizes' => array() );
						$s['object-fit']    = 'cover';
					}
					if ( ! empty( $item['shadow'] ) && in_array( $this->style['cards'], array( 'soft', 'lifted' ), true ) ) {
						$s['image_box_shadow_box_shadow_type'] = 'yes';
						$s['image_box_shadow_box_shadow']      = array( 'horizontal' => 0, 'vertical' => 20, 'blur' => 50, 'spread' => -10, 'color' => 'rgba(16,24,40,0.25)' );
					}
				}
				return $this->el( 'image', $s );
			case 'icon':
				$s = array( 'selected_icon' => self::icon( $item['icon'] ?? 'star' ), 'view' => $item['view'] ?? 'stacked', 'shape' => 'circle', 'size' => self::px( (int) ( $item['size'] ?? 40 ) ), 'icon_padding' => self::px( (int) round( ( $item['size'] ?? 40 ) * 0.5 ) ) );
				$this->icon_colors( $s, $surface );
				$set_align( $s );
				return $this->el( 'icon', $s );
			case 'divider':
				$s = array( 'width' => array( 'unit' => 'px', 'size' => 64, 'sizes' => array() ), 'weight' => self::px( 4 ), 'align' => $align ? $align : 'left', 'gap' => self::px( 4 ) );
				self::color( $s, 'color', 'dark' === $surface ? 'dark_button' : ( $dark ? $fg : 'button' ) );
				return $this->el( 'divider', $s );
			case 'list':
				$rows = array();
				foreach ( (array) ( $item['items'] ?? array() ) as $row ) {
					if ( '' === trim( (string) ( $row['text'] ?? '' ) ) ) {
						continue;
					}
					$r = array( '_id' => $this->id(), 'text' => esc_html( (string) $row['text'] ), 'selected_icon' => self::icon( $row['icon'] ?? 'check' ) );
					if ( ! empty( $row['url'] ) ) {
						$r['link'] = self::link( $row['url'] );
					}
					$rows[] = $r;
				}
				$s = array( 'icon_list' => $rows, 'space_between' => self::px( 10 ), 'icon_size' => self::px( 18 ) );
				if ( ! empty( $item['inline'] ) ) {
					$s['view'] = 'inline';
				}
				self::color( $s, 'icon_color', $dark ? $fg : 'button' );
				self::color( $s, 'text_color', $fg );
				self::font( $s, 'text', 'icon_typography' );
				if ( array_filter( array_column( $rows, 'link' ) ) ) {
					// Con enlaces: en el teléfono, renglones de 44 px para tocarlos sin fallar.
					unset( $s['__globals__']['icon_typography_typography'] );
					$s['icon_typography_typography']         = 'custom';
					$s['icon_typography_font_family']        = $this->fonts['body'];
					$s['icon_typography_line_height_mobile'] = self::px( 44 );
					$s['space_between_mobile']               = self::px( empty( $item['inline'] ) ? 0 : 20 ); // En línea, es lo que separa un enlace de otro.
				}
				$set_align( $s, 'icon_align' );
				return $rows ? $this->el( 'icon-list', $s ) : null;
			case 'cards':
				// Compatibilidad: una cuadrícula de cajas con icono, título y texto.
				$boxes = array();
				foreach ( (array) ( $item['items'] ?? array() ) as $row ) {
					$title = (string) ( $row['title'] ?? $row['nombre'] ?? '' );
					if ( '' === $title ) {
						continue;
					}
					$text = (string) ( $row['text'] ?? $row['texto'] ?? '' );
					if ( ! empty( $row['price'] ) || ! empty( $row['precio'] ) ) {
						$text = trim( (string) ( $row['price'] ?? $row['precio'] ) . ( '' !== $text ? ' · ' . $text : '' ) );
					}
					$boxes[] = array( 'kind' => 'box', 'card' => true, 'width' => 31, 'width_tablet' => 47, 'children' => array( array( 'type' => 'icon_box', 'icon' => $row['icon'] ?? 'check', 'title' => $title, 'text' => $text ) ) );
				}
				return $boxes ? $this->container( array( 'kind' => 'box', 'dir' => 'row', 'wrap' => true, 'justify' => 'center', 'gap' => 24, 'children' => $boxes ), $surface, false ) : null;
			case 'icon_box':
				$s = array( 'title_text' => esc_html( (string) $item['title'] ), 'description_text' => esc_html( (string) ( $item['text'] ?? '' ) ), 'selected_icon' => self::icon( $item['icon'] ?? 'check' ), 'position' => $item['position'] ?? 'top', 'title_size' => 'h3', 'view' => $item['view'] ?? 'stacked', 'shape' => 'circle', 'icon_size' => self::px( 26 ), 'icon_padding' => self::px( 16 ) );
				if ( ! empty( $item['url'] ) ) {
					$s['link'] = self::link( $item['url'] );
				}
				$this->icon_colors( $s, $surface );
				self::color( $s, 'title_color', $head );
				self::color( $s, 'description_color', $fg );
				$this->heading_font( $s, 'h3', 'title_typography' );
				self::font( $s, 'text', 'description_typography' );
				$s['text_align'] = $item['align'] ?? ( 'left' === ( $item['position'] ?? 'top' ) ? 'left' : 'center' );
				return $this->el( 'icon-box', $s );
			case 'image_box':
				$id = (int) ( $item['id'] ?? 0 );
				$s  = array( 'image' => array( 'url' => $id && function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $id ) : '', 'id' => $id, 'alt' => (string) ( $item['alt'] ?? '' ), 'source' => 'library' ), 'thumbnail_size' => 'medium_large', 'title_text' => esc_html( (string) $item['title'] ), 'description_text' => esc_html( (string) ( $item['text'] ?? '' ) ), 'position' => 'top', 'title_size' => 'h3', 'image_size' => array( 'unit' => '%', 'size' => 100, 'sizes' => array() ), 'image_border_radius' => self::corners( (int) $this->style['radius'] ) );
				self::color( $s, 'title_color', $head );
				self::color( $s, 'description_color', $fg );
				$this->heading_font( $s, 'h3', 'title_typography' );
				self::font( $s, 'text', 'description_typography' );
				$s['text_align'] = 'left';
				return $this->el( 'image-box', $s );
			case 'counter':
				// Arranca en su valor: sin animación desde 0 (se lee igual sin JavaScript, en capturas y sin movimiento).
				$s = array( 'starting_number' => (int) $item['number'], 'ending_number' => (int) $item['number'], 'suffix' => (string) ( $item['suffix'] ?? '' ), 'title' => esc_html( (string) $item['title'] ), 'thousand_separator' => '' );
				self::color( $s, 'number_color', $dark ? $fg : 'heading' );
				self::color( $s, 'title_color', $fg );
				$this->heading_font( $s, 'h1', 'typography_number', 52 );
				self::font( $s, 'text', 'typography_title' );
				return $this->el( 'counter', $s );
			case 'testimonial':
				$s = array( 'testimonial_content' => esc_html( (string) $item['text'] ), 'testimonial_name' => esc_html( (string) $item['name'] ), 'testimonial_job' => esc_html( (string) ( $item['role'] ?? '' ) ), 'testimonial_alignment' => $item['align'] ?? 'left', 'testimonial_image_position' => 'aside' );
				self::color( $s, 'content_content_color', $fg );
				self::color( $s, 'name_text_color', $head );
				self::color( $s, 'job_text_color', $fg );
				self::font( $s, 'text', 'content_typography' );
				return $this->el( 'testimonial', $s );
			case 'map':
				// Mapa con la dirección, sin clave de API (el widget de mapas del constructor).
				if ( '' === trim( (string) ( $item['address'] ?? '' ) ) ) {
					return null;
				}
				return $this->el( 'google_maps', array( 'address' => (string) $item['address'], 'zoom' => array( 'unit' => 'px', 'size' => 15, 'sizes' => array() ), 'height' => array( 'unit' => 'px', 'size' => (int) ( $item['height'] ?? 380 ), 'sizes' => array() ), 'height_mobile' => array( 'unit' => 'px', 'size' => 280, 'sizes' => array() ), '_border_radius' => self::corners( (int) $this->style['radius'] ), '_css_classes' => 'dsw-map' ) );
			case 'price_list':
				$rows = array();
				foreach ( (array) ( $item['items'] ?? array() ) as $row ) {
					$rows[] = array( '_id' => $this->id(), 'title' => esc_html( (string) $row['nombre'] ), 'item_description' => esc_html( (string) ( $row['texto'] ?? '' ) ), 'price' => esc_html( (string) ( $row['precio'] ?? '' ) ), 'link' => array( 'url' => '' ) );
				}
				$s = array( 'price_list' => $rows );
				self::color( $s, 'heading_color', $head );
				self::color( $s, 'price_color', 'heading' );
				self::color( $s, 'description_color', $fg );
				self::color( $s, 'separator_color', 'border' );
				$this->heading_font( $s, 'h3', 'heading_typography' );
				return $rows ? $this->el( 'price-list', $s ) : null;
			case 'gallery':
				$gallery = array();
				foreach ( (array) ( $item['ids'] ?? array() ) as $id ) {
					$url = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( (int) $id ) : '';
					if ( '' !== $url ) {
						$gallery[] = array( 'id' => (int) $id, 'url' => $url );
					}
				}
				$cols = (int) min( (int) ( $item['cols'] ?? 3 ), max( 1, count( $gallery ) ) );
				return $gallery ? $this->el( 'image-gallery', array( 'wp_gallery' => $gallery, 'thumbnail_size' => 'medium_large', 'gallery_columns' => (string) $cols, 'gallery_columns_mobile' => '1', 'gallery_link' => 'file', 'open_lightbox' => 'yes', 'image_spacing' => 'custom', 'image_spacing_custom' => self::px( 12 ), 'image_border_radius' => self::corners( (int) $this->style['radius'] ) ) ) : null;
			case 'carousel':
				$slides = array();
				foreach ( (array) ( $item['ids'] ?? array() ) as $id ) {
					$url = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( (int) $id ) : '';
					if ( '' !== $url ) {
						$slides[] = array( 'id' => (int) $id, 'url' => $url );
					}
				}
				return $slides ? $this->el( 'image-carousel', array( 'carousel' => $slides, 'thumbnail_size' => 'medium_large', 'slides_to_show' => (string) min( 3, count( $slides ) ), 'slides_to_show_mobile' => '1', 'navigation' => 'both', 'autoplay' => 'no', 'image_stretch' => 'yes', 'image_spacing_custom' => self::px( 16 ), 'image_border_radius' => self::corners( (int) $this->style['radius'] ) ) ) : null;
			case 'faq':
				$tabs = array();
				foreach ( (array) ( $item['items'] ?? array() ) as $qa ) {
					$tabs[] = array( '_id' => $this->id(), 'tab_title' => esc_html( (string) $qa['pregunta'] ), 'tab_content' => self::paragraphs( (string) $qa['respuesta'] ) );
				}
				$s = array( 'tabs' => $tabs, 'border_width' => self::px( 1 ), 'title_padding' => self::box( 14, 8 ) );
				self::color( $s, 'title_color', $head );
				self::color( $s, 'tab_active_color', 'mark' );
				self::color( $s, 'content_color', $fg );
				self::color( $s, 'border_color', 'border' );
				$this->heading_font( $s, 'h4', 'title_typography' );
				return $tabs ? $this->el( 'toggle', $s ) : null;
			case 'posts':
				// Las entradas más recientes del sitio (tarjetas del constructor).
				$s = array( '_skin' => 'cards', 'cards_columns' => '3', 'cards_columns_mobile' => '1', 'cards_posts_per_page' => (int) ( $item['limit'] ?? 3 ), 'cards_show_excerpt' => 'yes', 'cards_meta_data' => array( 'date' ), 'cards_read_more_text' => 'Leer más', 'nothing_found_message' => 'Pronto habrá publicaciones aquí.' );
				return $this->el( 'posts', $s );
			case 'products':
				return $this->el( 'shortcode', array( 'shortcode' => '[products limit="' . (int) $item['limit'] . '" columns="4" orderby="date" order="DESC"' . ( $item['limit'] > 8 ? ' paginate="true"' : '' ) . ']' ) );
			case 'menu':
				$s = array( 'menu' => (string) $item['menu'], 'layout' => 'horizontal', 'align_items' => $item['align'] ?? 'center', 'pointer' => 'underline', 'dropdown' => 'tablet', 'full_width' => 'stretch', 'toggle' => 'burger', 'toggle_align' => 'right', 'toggle_size' => self::px( 30 ), 'padding_vertical_dropdown_item' => self::px( 14 ) );
				self::color( $s, 'color_menu_item', $dark ? $fg : 'heading' );
				self::color( $s, 'color_menu_item_hover', $dark ? $fg : 'mark' );
				self::color( $s, 'pointer_color_menu_item_hover', $dark ? $fg : 'button' );
				self::color( $s, 'toggle_color', $dark ? $fg : 'heading' );
				self::font( $s, 'accent', 'menu_typography' );
				return $this->el( 'nav-menu', $s );
			case 'social':
				$rows = array();
				foreach ( (array) $item['urls'] as $net => $url ) {
					$icon   = self::SOCIAL_ICONS[ $net ] ?? 'fas fa-link';
					$rows[] = array( '_id' => $this->id(), 'social_icon' => array( 'value' => $icon, 'library' => 0 === strpos( $icon, 'fab' ) ? 'fa-brands' : 'fa-solid' ), 'link' => self::link( $url ) );
				}
				$s = array( 'social_icon_list' => $rows, 'icon_color' => 'custom', 'shape' => 'circle', 'align' => $align ? $align : 'left', 'icon_size' => self::px( 22 ) );
				list( $bg, $on ) = $this->button_on( $surface );
				self::color( $s, 'icon_primary_color', $bg );
				self::color( $s, 'icon_secondary_color', $on );
				return $rows ? $this->el( 'social-icons', $s ) : null;
			case 'spacer':
				return $this->el( 'spacer', array( 'space' => self::px( (int) ( $item['size'] ?? 24 ) ) ) );
		}
		return null;
	}

	/** Un ícono en su disco (como el botón) o, enmarcado, el ícono en el acento sobre el mismo fondo. */
	private function icon_colors( array &$s, $surface ) {
		list( $bg, $on ) = $this->button_on( $surface );
		if ( 'framed' === $s['view'] ) {
			$on = 'light' === $surface ? 'white' : ( 'dark' === $surface ? 'dark' : $on );
			$bg = 'light' === $surface ? 'mark' : $bg;
		} elseif ( 'default' === $s['view'] && 'light' === $surface && ! empty( $this->style['lively'] ) && Digitalisimo_AI_Site_Profile::contrast( $this->style['palette']['button'], $this->style['palette']['light'] ) < 3 ) {
			$bg = 'mark'; // Suelto, sin disco (las comillas): un acento claro casi no se vería sobre el fondo claro.
		}
		self::color( $s, 'primary_color', $bg );
		self::color( $s, 'secondary_color', $on );
	}

	private static function paragraphs( $text ) {
		$out = array();
		foreach ( preg_split( '/\n\s*\n/', (string) $text ) as $p ) {
			$p = trim( $p );
			if ( '' !== $p ) {
				$out[] = '<p>' . esc_html( $p ) . '</p>';
			}
		}
		return implode( '', $out );
	}

	/* ------------------------------------------------------------------ */
	/* Sin Elementor: bloques del editor.                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * HTML con bloques del editor (también el texto que Elementor guarda como contenido de respaldo). Con la paleta, los
	 * botones principales llevan el color de la marca: sin el constructor no hay kit que se los dé.
	 */
	public static function html( array $spec, array $palette = array() ) {
		$out = '';
		foreach ( $spec as $section ) {
			$section = self::normalize( $section );
			if ( ! $section ) {
				continue;
			}
			$inner = '';
			foreach ( self::flatten( $section ) as $item ) {
				if ( 'button' === ( $item['type'] ?? '' ) && $palette ) {
					$item['colors'] = array( $palette['button'], $palette['on_button'] );
				}
				$inner .= self::html_item( $item );
			}
			if ( '' !== $inner ) {
				$out .= "<!-- wp:group -->\n<div class=\"wp-block-group\">" . $inner . "</div>\n<!-- /wp:group -->\n\n";
			}
		}
		return $out;
	}

	private static function html_item( array $item ) {
		switch ( $item['type'] ?? '' ) {
			case 'heading':
				if ( 'p' === ( $item['level'] ?? '' ) ) {
					return self::html_item( array( 'type' => 'eyebrow', 'text' => $item['text'] ?? '' ) );
				}
				$level = in_array( $item['level'] ?? 'h2', array( 'h1', 'h2', 'h3', 'h4' ), true ) ? $item['level'] : 'h2';
				return '' === trim( (string) $item['text'] ) ? '' : '<!-- wp:heading {"level":' . (int) substr( $level, 1 ) . '} --><' . $level . ' class="wp-block-heading">' . esc_html( $item['text'] ) . '</' . $level . '><!-- /wp:heading -->';
			case 'eyebrow':
				return '' === trim( (string) ( $item['text'] ?? '' ) ) ? '' : '<!-- wp:paragraph --><p><strong>' . esc_html( $item['text'] ) . '</strong></p><!-- /wp:paragraph -->';
			case 'text':
				$out = '';
				foreach ( preg_split( '/\n\s*\n/', (string) $item['text'] ) as $p ) {
					if ( '' !== trim( $p ) ) {
						$out .= '<!-- wp:paragraph --><p>' . esc_html( trim( $p ) ) . '</p><!-- /wp:paragraph -->';
					}
				}
				return $out;
			case 'button':
				if ( empty( $item['url'] ) ) {
					return '';
				}
				$attrs = '';
				$box   = 'wp-block-button';
				$link  = 'wp-block-button__link wp-element-button';
				$css   = '';
				if ( 'outline' === ( $item['variant'] ?? '' ) ) {
					$attrs = ' {"className":"is-style-outline"}';
					$box  .= ' is-style-outline';
				} elseif ( ! empty( $item['colors'] ) ) {
					list( $bg, $fg ) = array_map( 'strtolower', $item['colors'] );
					$attrs = ' ' . wp_json_encode( array( 'style' => array( 'color' => array( 'background' => $bg, 'text' => $fg ) ) ) );
					$link  = 'wp-block-button__link has-text-color has-background wp-element-button';
					$css   = ' style="color:' . $fg . ';background-color:' . $bg . '"';
				}
				return '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button' . $attrs . ' --><div class="' . $box . '"><a class="' . $link . '" href="' . esc_url( $item['url'] ) . '"' . $css . '>' . esc_html( $item['text'] ) . '</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';
			case 'image':
				$url = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( (int) ( $item['id'] ?? 0 ) ) : '';
				return '' === $url ? '' : '<!-- wp:image {"id":' . (int) $item['id'] . '} --><figure class="wp-block-image"><img src="' . esc_url( $url ) . '" alt="' . esc_attr( (string) ( $item['alt'] ?? '' ) ) . '" class="wp-image-' . (int) $item['id'] . '"/></figure><!-- /wp:image -->';
			case 'list':
				$li = '';
				foreach ( (array) $item['items'] as $row ) {
					$text = esc_html( (string) $row['text'] );
					$li  .= '<li>' . ( ! empty( $row['url'] ) ? '<a href="' . esc_url( $row['url'] ) . '">' . $text . '</a>' : $text ) . '</li>';
				}
				return '' === $li ? '' : '<!-- wp:list --><ul class="wp-block-list">' . $li . '</ul><!-- /wp:list -->';
			case 'cards':
				$out = '';
				foreach ( (array) $item['items'] as $row ) {
					$out .= self::html_item( array( 'type' => 'icon_box', 'title' => (string) ( $row['title'] ?? $row['nombre'] ?? '' ), 'text' => (string) ( $row['text'] ?? $row['texto'] ?? '' ) ) );
				}
				return $out;
			case 'icon_box':
			case 'image_box':
				$title = (string) ( $item['title'] ?? '' );
				$text  = (string) ( $item['text'] ?? '' );
				return '' === $title ? '' : '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">' . esc_html( $title ) . '</h3><!-- /wp:heading -->' . ( '' !== $text ? '<!-- wp:paragraph --><p>' . esc_html( $text ) . '</p><!-- /wp:paragraph -->' : '' );
			case 'counter':
				return '<!-- wp:paragraph --><p><strong>' . (int) $item['number'] . esc_html( (string) ( $item['suffix'] ?? '' ) ) . '</strong> ' . esc_html( (string) $item['title'] ) . '</p><!-- /wp:paragraph -->';
			case 'testimonial':
				return '<!-- wp:quote --><blockquote class="wp-block-quote"><p>' . esc_html( (string) $item['text'] ) . '</p><cite>' . esc_html( (string) $item['name'] ) . '</cite></blockquote><!-- /wp:quote -->';
			case 'price_list':
				$li = '';
				foreach ( (array) $item['items'] as $row ) {
					$li .= '<li>' . esc_html( trim( (string) $row['nombre'] . ' · ' . (string) ( $row['precio'] ?? '' ), ' ·' ) ) . '</li>';
				}
				return '<!-- wp:list --><ul class="wp-block-list">' . $li . '</ul><!-- /wp:list -->';
			case 'faq':
				$out = '';
				foreach ( (array) $item['items'] as $qa ) {
					$out .= '<!-- wp:details --><details class="wp-block-details"><summary>' . esc_html( (string) $qa['pregunta'] ) . '</summary><!-- wp:paragraph --><p>' . esc_html( (string) $qa['respuesta'] ) . '</p><!-- /wp:paragraph --></details><!-- /wp:details -->';
				}
				return $out;
			case 'gallery':
			case 'carousel':
				$out = '';
				foreach ( (array) $item['ids'] as $id ) {
					$out .= self::html_item( array( 'type' => 'image', 'id' => $id, 'alt' => '' ) );
				}
				return $out;
			case 'products':
				return '<!-- wp:shortcode -->[products limit="' . (int) $item['limit'] . '" columns="4"]<!-- /wp:shortcode -->';
		}
		return '';
	}

	/** Todos los textos que se ven de una lista de secciones (para comprobar que no quedó nada de muestra). */
	public static function visible_text( array $spec ) {
		$out = array();
		array_walk_recursive(
			$spec,
			function ( $v, $k ) use ( &$out ) {
				if ( is_string( $v ) && in_array( $k, array( 'text', 'title', 'pregunta', 'respuesta', 'nombre', 'texto', 'name', 'role', 'precio' ), true ) ) {
					$out[] = $v;
				}
			}
		);
		return implode( "\n", $out );
	}

	/**
	 * El texto alternativo de cada foto de una lista de secciones (adjunto => texto): el que dice la sección y, en una
	 * galería, el del negocio con su número.
	 */
	public static function alts( array $spec, $name ) {
		$out  = array();
		$walk = function ( $node ) use ( &$walk, &$out, $name ) {
			if ( ! is_array( $node ) ) {
				return;
			}
			if ( in_array( $node['type'] ?? '', array( 'image', 'image_box', 'logo' ), true ) && ! empty( $node['id'] ) ) {
				$out[ (int) $node['id'] ] = trim( (string) ( $node['alt'] ?? '' ) );
			}
			foreach ( in_array( $node['type'] ?? '', array( 'gallery', 'carousel' ), true ) ? array_values( (array) $node['ids'] ) : array() as $i => $id ) {
				$out[ (int) $id ] = 'Foto ' . ( $i + 1 ) . ' de ' . $name;
			}
			foreach ( (array) ( $node['children'] ?? array() ) as $child ) {
				$walk( $child );
			}
		};
		foreach ( $spec as $section ) {
			$walk( $section );
		}
		return array_filter( $out, 'strlen' );
	}

	/** Las fotos (adjuntos) que usa una lista de secciones, en orden y con repetidas (para comprobar que no se repiten). */
	public static function photos( array $spec ) {
		$out  = array();
		$walk = function ( $node ) use ( &$walk, &$out ) {
			if ( ! is_array( $node ) ) {
				return;
			}
			if ( ! empty( $node['image'] ) && isset( $node['kind'] ) ) {
				$out[] = (int) $node['image'];
			}
			if ( in_array( $node['type'] ?? '', array( 'image', 'image_box' ), true ) && ! empty( $node['id'] ) ) {
				$out[] = (int) $node['id'];
			}
			if ( in_array( $node['type'] ?? '', array( 'gallery', 'carousel' ), true ) ) {
				$out = array_merge( $out, array_map( 'intval', (array) $node['ids'] ) );
			}
			foreach ( (array) ( $node['children'] ?? array() ) as $child ) {
				$walk( $child );
			}
		};
		foreach ( $spec as $section ) {
			$walk( $section );
		}
		return $out;
	}
}
