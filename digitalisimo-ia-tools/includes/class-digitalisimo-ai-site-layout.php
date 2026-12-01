<?php
defined( 'ABSPATH' ) || exit;

/**
 * Las plantillas fijas del sitio desde cero (docs/ASSISTANT.md, «Sitio desde cero»): cada página, la cabecera y el pie
 * como una lista de secciones (spec()), que se pinta en Elementor (elementor(), con los widgets clásicos de
 * DIGITALÍSIMO Elements y los colores y tipografías GLOBALES del kit, así un cambio de color no reescribe las páginas) o,
 * sin Elementor, en HTML con bloques del editor (html()). La estructura nunca la escribe el modelo: sólo sus textos
 * (Digitalisimo_AI_Site_Texts).
 *
 * Una sección: `bg` (white|light|primary|secondary), `cols` (1 o 2) e `items`. Un ítem: heading (text, level),
 * text (text, párrafos con línea en blanco), button (text, url), image (id, alt, slot), list (items: text, url, icon),
 * cards (items: title, text), gallery (ids), faq (items: q, a), products (limit), social (urls).
 */
final class Digitalisimo_AI_Site_Layout {
	/** Las piezas de cada página que tienen imagen (para «otra foto en el inicio»). */
	const SLOTS = array(
		'inicio'   => array( 'portada' => 0, 'presentacion' => 1 ),
		'nosotros' => array( 'principal' => 2 ),
		'citas'    => array( 'principal' => 3 ),
		'contacto' => array( 'principal' => 4 ),
	);

	/** @var array<string,bool> */
	private $used = array();
	/** @var string containers|sections */
	private $variant;
	/** @var array{headings:string,body:string} */
	private $fonts;

	/** Tamaños de los títulos por nivel (escritorio, teléfono). */
	const HEADING_SIZES = array( 'h1' => array( 44, 32 ), 'h2' => array( 32, 26 ), 'h3' => array( 22, 20 ), 'h4' => array( 18, 18 ), 'p' => array( 24, 20 ) );

	/**
	 * Los títulos llevan su tamaño por nivel con la letra de títulos del perfil (un global de tipografía del kit no deja
	 * poner tamaños distintos por nivel); el texto, los botones y el menú usan los globales del kit.
	 */
	public function __construct( $variant = '', array $fonts = array() ) {
		$this->variant = 'sections' === $variant ? 'sections' : 'containers';
		$this->fonts   = array_merge( array( 'headings' => 'Poppins', 'body' => 'Open Sans' ), $fonts );
	}

	private function heading_font( array &$s, $level, $prefix = 'typography' ) {
		$size                                = self::HEADING_SIZES[ $level ] ?? self::HEADING_SIZES['h2'];
		$s[ $prefix . '_typography' ]        = 'custom';
		$s[ $prefix . '_font_family' ]       = $this->fonts['headings'];
		$s[ $prefix . '_font_weight' ]       = '700';
		$s[ $prefix . '_font_size' ]         = self::px( $size[0] );
		$s[ $prefix . '_font_size_mobile' ]  = self::px( $size[1] );
		$s[ $prefix . '_line_height' ]       = array( 'unit' => 'em', 'size' => 1.2, 'sizes' => array() );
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
	/* Qué lleva cada página.                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Las secciones de una página.
	 *
	 * @param string $key     inicio, nosotros, servicios, tienda, precios, galeria, citas, preguntas, contacto.
	 * @param array  $profile El perfil saneado.
	 * @param array  $texts   Los textos de esa página.
	 * @param array  $ctx     `images` (slot => id elegido), `urls` (página => URL), `store` (WooCommerce activo).
	 */
	public static function spec( $key, array $profile, array $texts, array $ctx = array() ) {
		$t      = $texts;
		$images = self::images_for( $key, $profile, (array) ( $ctx['images'] ?? array() ) );
		$cta    = self::cta( $profile, $t['boton'] ?? '', (array) ( $ctx['urls'] ?? array() ) );
		$out    = array();
		switch ( $key ) {
			case 'inicio':
				$hero = array( array( 'type' => 'heading', 'text' => $t['titulo'] ?? $profile['name'], 'level' => 'h1' ) );
				if ( '' !== (string) ( $t['subtitulo'] ?? '' ) ) {
					$hero[] = array( 'type' => 'text', 'text' => $t['subtitulo'] );
				}
				$hero[] = $cta;
				$out[]  = self::section( $hero, isset( $images['portada'] ) ? array( self::image( $images['portada'], $profile['name'], 'portada' ) ) : array(), 'light' );
				$intro  = array( array( 'type' => 'heading', 'text' => $t['intro_titulo'] ?? '', 'level' => 'h2' ), array( 'type' => 'text', 'text' => $t['intro'] ?? '' ) );
				$out[]  = self::section( isset( $images['presentacion'] ) ? array( self::image( $images['presentacion'], $profile['name'], 'presentacion' ) ) : array(), $intro, 'white' );
				if ( ! empty( $t['beneficios'] ) ) {
					$out[] = self::section(
						array(
							array( 'type' => 'heading', 'text' => $t['beneficios_titulo'] ?? '', 'level' => 'h2' ),
							array( 'type' => 'list', 'items' => array_map( function ( $b ) { return array( 'text' => $b, 'icon' => 'check' ); }, (array) $t['beneficios'] ) ),
						),
						array(),
						'light'
					);
				}
				if ( $profile['offers'] && 'store' !== Digitalisimo_AI_Site_Profile::site_type( $profile ) ) {
					$out[] = self::section(
						array(
							array( 'type' => 'heading', 'text' => 'Lo que hacemos', 'level' => 'h2' ),
							array( 'type' => 'cards', 'items' => array_map( function ( $o ) { return array( 'title' => $o, 'text' => '' ); }, $profile['offers'] ) ),
						),
						array(),
						'white'
					);
				}
				if ( ! empty( $ctx['store'] ) && 'store' === Digitalisimo_AI_Site_Profile::site_type( $profile ) ) {
					$out[] = self::section( array( array( 'type' => 'heading', 'text' => 'Lo más nuevo', 'level' => 'h2' ), array( 'type' => 'products', 'limit' => 8 ) ), array(), 'white' );
				}
				if ( count( $profile['images'] ) > 2 ) {
					$out[] = self::section( array( array( 'type' => 'gallery', 'ids' => array_slice( $profile['images'], 2, 6 ) ) ), array(), 'white' );
				}
				$out[] = self::section( array( array( 'type' => 'heading', 'text' => $t['cta_titulo'] ?? '', 'level' => 'h2' ), array( 'type' => 'text', 'text' => $t['cta_texto'] ?? '' ), $cta ), array(), 'primary' );
				break;
			case 'nosotros':
				$out[] = self::section( array( array( 'type' => 'heading', 'text' => $t['titulo'] ?? '', 'level' => 'h1' ), array( 'type' => 'text', 'text' => $t['texto'] ?? '' ), $cta ), isset( $images['principal'] ) ? array( self::image( $images['principal'], $profile['name'], 'principal' ) ) : array(), 'white' );
				break;
			case 'servicios':
				$items = array();
				foreach ( (array) ( $t['items'] ?? array() ) as $item ) {
					$items[] = array( 'title' => (string) $item['nombre'], 'text' => (string) ( $item['texto'] ?? '' ) );
				}
				$out[] = self::section( array( array( 'type' => 'heading', 'text' => $t['titulo'] ?? '', 'level' => 'h1' ), array( 'type' => 'text', 'text' => $t['intro'] ?? '' ) ), array(), 'light' );
				if ( $items ) {
					$out[] = self::section( array( array( 'type' => 'cards', 'items' => $items ) ), array(), 'white' );
				}
				$out[] = self::section( array( $cta ), array(), 'white' );
				break;
			case 'tienda':
				$head  = array( array( 'type' => 'heading', 'text' => $t['titulo'] ?? '', 'level' => 'h1' ), array( 'type' => 'text', 'text' => $t['intro'] ?? '' ) );
				$out[] = self::section( $head, array(), 'light' );
				$out[] = self::section( ! empty( $ctx['store'] ) ? array( array( 'type' => 'products', 'limit' => 12 ) ) : array( $cta ), array(), 'white' );
				break;
			case 'precios':
				$list = array_map( function ( $o ) { return array( 'text' => $o, 'icon' => 'check' ); }, $profile['offers'] );
				$main = array( array( 'type' => 'heading', 'text' => $t['titulo'] ?? '', 'level' => 'h1' ), array( 'type' => 'text', 'text' => $t['intro'] ?? '' ) );
				if ( ! empty( $t['items'] ) ) {
					$main[] = array( 'type' => 'cards', 'items' => (array) $t['items'] );
				} elseif ( $list ) {
					$main[] = array( 'type' => 'list', 'items' => $list );
				}
				$main[] = $cta;
				$out[]  = self::section( $main, array(), 'white' );
				break;
			case 'galeria':
				$out[] = self::section( array( array( 'type' => 'heading', 'text' => $t['titulo'] ?? '', 'level' => 'h1' ), array( 'type' => 'text', 'text' => $t['intro'] ?? '' ) ), array(), 'light' );
				if ( $profile['images'] ) {
					$out[] = self::section( array( array( 'type' => 'gallery', 'ids' => $profile['images'] ) ), array(), 'white' );
				}
				break;
			case 'citas':
				$main  = array( array( 'type' => 'heading', 'text' => $t['titulo'] ?? '', 'level' => 'h1' ), array( 'type' => 'text', 'text' => $t['intro'] ?? '' ) );
				$hours = Digitalisimo_AI_Site_Profile::hours_lines( $profile['hours'] );
				if ( $hours ) {
					$main[] = array( 'type' => 'list', 'items' => array_map( function ( $h ) { return array( 'text' => $h, 'icon' => 'clock' ); }, $hours ) );
				}
				$main[] = $cta;
				$out[]  = self::section( $main, isset( $images['principal'] ) ? array( self::image( $images['principal'], $profile['name'], 'principal' ) ) : array(), 'white' );
				break;
			case 'preguntas':
				$out[] = self::section( array( array( 'type' => 'heading', 'text' => $t['titulo'] ?? '', 'level' => 'h1' ), array( 'type' => 'faq', 'items' => (array) ( $t['items'] ?? array() ) ), $cta ), array(), 'white' );
				break;
			case 'contacto':
				$main  = array( array( 'type' => 'heading', 'text' => $t['titulo'] ?? '', 'level' => 'h1' ), array( 'type' => 'text', 'text' => $t['intro'] ?? '' ) );
				$ways  = self::contact_list( $profile );
				if ( $ways ) {
					$main[] = array( 'type' => 'list', 'items' => $ways );
				}
				$hours = Digitalisimo_AI_Site_Profile::hours_lines( $profile['hours'] );
				if ( $hours ) {
					$main[] = array( 'type' => 'heading', 'text' => 'Horario', 'level' => 'h3' );
					$main[] = array( 'type' => 'list', 'items' => array_map( function ( $h ) { return array( 'text' => $h, 'icon' => 'clock' ); }, $hours ) );
				}
				if ( 'button' === $cta['type'] && '' !== $profile['whatsapp'] ) {
					$main[] = $cta;
				}
				$out[] = self::section( $main, isset( $images['principal'] ) ? array( self::image( $images['principal'], $profile['name'], 'principal' ) ) : array(), 'white' );
				break;
		}
		return array_values( array_filter( $out ) );
	}

	/** La cabecera: el logo (siempre, si hay; si no, el nombre), el menú y el botón principal. */
	public static function header_spec( array $profile, $menu_slug, array $ctx = array() ) {
		$brand = $profile['logo'] ? array( 'type' => 'logo', 'id' => (int) $profile['logo'], 'alt' => $profile['name'] ) : array( 'type' => 'heading', 'text' => $profile['name'], 'level' => 'p', 'link' => home_url( '/' ) );
		$cta   = self::cta( $profile, '', (array) ( $ctx['urls'] ?? array() ) );
		return array( array( 'bg' => 'white', 'row' => true, 'items' => array( $brand, array( 'type' => 'menu', 'menu' => (string) $menu_slug ), $cta ) ) );
	}

	/** El pie: quién es, cómo contactar, horario y redes, y el aviso de derechos. */
	public static function footer_spec( array $profile, array $texts = array() ) {
		$first = array( $profile['logo'] ? array( 'type' => 'logo', 'id' => (int) $profile['logo'], 'alt' => $profile['name'] ) : array( 'type' => 'heading', 'text' => $profile['name'], 'level' => 'p' ) );
		$about = '' !== trim( $profile['about'] ) ? Digitalisimo_AI_Site_Texts::clean( $profile['about'], 160 ) : '';
		if ( '' !== $about ) {
			$first[] = array( 'type' => 'text', 'text' => $about );
		}
		$second = array( array( 'type' => 'heading', 'text' => 'Contacto', 'level' => 'h4' ) );
		$ways   = self::contact_list( $profile );
		if ( $ways ) {
			$second[] = array( 'type' => 'list', 'items' => $ways );
		}
		$third = array();
		$hours = Digitalisimo_AI_Site_Profile::hours_lines( $profile['hours'] );
		if ( $hours ) {
			$third[] = array( 'type' => 'heading', 'text' => 'Horario', 'level' => 'h4' );
			$third[] = array( 'type' => 'list', 'items' => array_map( function ( $h ) { return array( 'text' => $h, 'icon' => 'clock' ); }, $hours ) );
		}
		if ( $profile['social'] ) {
			$third[] = array( 'type' => 'social', 'urls' => $profile['social'] );
		}
		$cols = array_values( array_filter( array( $first, count( $second ) > 1 ? $second : array(), $third ) ) );
		return array(
			array( 'bg' => 'secondary', 'columns' => $cols ),
			array( 'bg' => 'secondary', 'items' => array( array( 'type' => 'text', 'text' => '© ' . gmdate( 'Y' ) . ' ' . $profile['name'] . '.', 'small' => true ) ) ),
		);
	}

	/** Teléfono, WhatsApp, correo y dirección, con su enlace. */
	public static function contact_list( array $p ) {
		$out = array();
		if ( '' !== $p['whatsapp'] ) {
			$out[] = array( 'text' => 'WhatsApp: ' . $p['whatsapp'], 'url' => Digitalisimo_AI_Site_Profile::whatsapp_url( $p ), 'icon' => 'whatsapp' );
		}
		if ( '' !== $p['phone'] ) {
			$out[] = array( 'text' => 'Teléfono: ' . $p['phone'], 'url' => 'tel:+' . Digitalisimo_AI_Site_Profile::phone_full( $p ), 'icon' => 'phone' );
		}
		if ( '' !== $p['email'] ) {
			$out[] = array( 'text' => $p['email'], 'url' => 'mailto:' . $p['email'], 'icon' => 'email' );
		}
		if ( '' !== $p['address'] ) {
			$out[] = array( 'text' => Digitalisimo_AI_Site_Profile::address_line( $p ), 'icon' => 'pin' );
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

	/** Qué imagen va en cada pieza: la elegida para esa pieza o, por orden, las de la persona (nunca de otro sitio). */
	public static function images_for( $key, array $profile, array $chosen ) {
		$out = array();
		foreach ( self::SLOTS[ $key ] ?? array() as $slot => $index ) {
			$id = (int) ( $chosen[ $slot ] ?? 0 );
			if ( ! $id && $profile['images'] ) {
				$id = (int) ( $profile['images'][ $index ] ?? $profile['images'][ $index % count( $profile['images'] ) ] );
				if ( 'presentacion' === $slot && count( $profile['images'] ) < 2 ) {
					$id = 0;
				}
			}
			if ( $id ) {
				$out[ $slot ] = $id;
			}
		}
		return $out;
	}

	private static function image( $id, $alt, $slot ) {
		return array( 'type' => 'image', 'id' => (int) $id, 'alt' => (string) $alt, 'slot' => $slot );
	}

	/** Una sección de una o dos columnas (sin columnas vacías). */
	private static function section( array $left, array $right, $bg ) {
		$left  = array_values( array_filter( $left ) );
		$right = array_values( array_filter( $right ) );
		if ( ! $left && ! $right ) {
			return array();
		}
		if ( $left && $right ) {
			return array( 'bg' => $bg, 'columns' => array( $left, $right ) );
		}
		return array( 'bg' => $bg, 'items' => $left ? $left : $right );
	}

	/* ------------------------------------------------------------------ */
	/* Elementor.                                                           */
	/* ------------------------------------------------------------------ */

	/** Los elementos de Elementor (`_elementor_data`) de una lista de secciones. */
	public function elementor( array $spec ) {
		$out = array();
		foreach ( $spec as $section ) {
			$dark = in_array( $section['bg'] ?? 'white', array( 'primary', 'secondary' ), true );
			if ( ! empty( $section['columns'] ) ) {
				$cols = array();
				foreach ( $section['columns'] as $col ) {
					$cols[] = $this->widgets( $col, $dark );
				}
				$out[] = $this->wrap( $cols, $section, true );
			} else {
				$out[] = $this->wrap( array( $this->widgets( (array) ( $section['items'] ?? array() ), $dark ) ), $section, false );
			}
		}
		return $out;
	}

	private function widgets( array $items, $dark ) {
		$out = array();
		foreach ( $items as $item ) {
			$w = $this->widget_of( $item, $dark );
			if ( $w ) {
				$out[] = $w;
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

	/** Un color del kit (global) o, en fondo oscuro, blanco. */
	private static function color( array &$s, $key, $role ) {
		if ( 'white' === $role ) {
			$s[ $key ] = '#FFFFFF';
			return;
		}
		$s[ $key ]                = '';
		$s['__globals__'][ $key ] = 'globals/colors?id=' . $role;
	}

	private static function font( array &$s, $role, $prefix = 'typography' ) {
		$s['__globals__'][ $prefix . '_typography' ] = 'globals/typography?id=' . $role;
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
	);

	const SOCIAL_ICONS = array(
		'facebook'        => 'fab fa-facebook-f',
		'instagram'       => 'fab fa-instagram',
		'tiktok'          => 'fab fa-tiktok',
		'youtube'         => 'fab fa-youtube',
		'x'               => 'fab fa-twitter',
		'linkedin'        => 'fab fa-linkedin-in',
		'google_business' => 'fab fa-google',
	);

	private function widget_of( array $item, $dark ) {
		$fg = $dark ? 'white' : 'text';
		switch ( $item['type'] ?? '' ) {
			case 'heading':
				if ( '' === trim( (string) $item['text'] ) ) {
					return null;
				}
				$s = array( 'title' => esc_html( $item['text'] ), 'header_size' => $item['level'] ?? 'h2' );
				self::color( $s, 'title_color', $dark ? 'white' : ( 'h1' === ( $item['level'] ?? '' ) ? 'primary' : 'secondary' ) );
				$this->heading_font( $s, $item['level'] ?? 'h2' );
				if ( ! empty( $item['link'] ) ) {
					$s['link'] = self::link( $item['link'] );
				}
				return $this->el( 'heading', $s );
			case 'text':
				if ( '' === trim( (string) $item['text'] ) ) {
					return null;
				}
				$s = array( 'editor' => self::paragraphs( $item['text'] ) );
				self::color( $s, 'text_color', $fg );
				self::font( $s, 'text' );
				if ( ! empty( $item['small'] ) ) {
					$s['align'] = 'center';
				}
				return $this->el( 'text-editor', $s );
			case 'button':
				$s = array( 'text' => esc_html( $item['text'] ), 'link' => self::link( $item['url'] ), 'size' => 'md', 'border_radius' => self::box( 8 ) );
				self::color( $s, 'background_color', $dark ? 'white' : 'accent' );
				self::color( $s, 'button_text_color', $dark ? 'primary' : 'white' );
				self::font( $s, 'accent' );
				return $this->el( 'button', $s );
			case 'image':
			case 'logo':
				$id  = (int) $item['id'];
				$url = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $id ) : '';
				$s   = array(
					'image'      => array( 'url' => $url, 'id' => $id, 'alt' => (string) $item['alt'], 'source' => 'library' ),
					'image_size' => 'logo' === $item['type'] ? 'medium' : 'large',
				);
				if ( 'logo' === $item['type'] ) {
					$s['width']   = array( 'unit' => 'px', 'size' => 160, 'sizes' => array() );
					$s['align']   = 'left';
					$s['link_to'] = 'custom';
					$s['link']    = self::link( home_url( '/' ) );
				} else {
					$s['image_border_radius'] = self::box( 12 );
				}
				return $this->el( 'image', $s );
			case 'list':
				$rows = array();
				foreach ( (array) $item['items'] as $row ) {
					$icon   = self::ICONS[ $row['icon'] ?? 'check' ] ?? self::ICONS['check'];
					$r      = array( '_id' => $this->id(), 'text' => esc_html( (string) $row['text'] ), 'selected_icon' => array( 'value' => $icon[0], 'library' => $icon[1] ) );
					if ( ! empty( $row['url'] ) ) {
						$r['link'] = self::link( $row['url'] );
					}
					$rows[] = $r;
				}
				$s = array( 'icon_list' => $rows );
				self::color( $s, 'icon_color', $dark ? 'white' : 'accent' );
				self::color( $s, 'text_color', $fg );
				self::font( $s, 'text', 'icon_typography' );
				return $rows ? $this->el( 'icon-list', $s ) : null;
			case 'cards':
				$rows = array();
				foreach ( (array) $item['items'] as $row ) {
					$title = (string) ( $row['title'] ?? $row['nombre'] ?? '' );
					if ( '' === $title ) {
						continue;
					}
					$text = (string) ( $row['text'] ?? $row['texto'] ?? '' );
					if ( ! empty( $row['price'] ) || ! empty( $row['precio'] ) ) {
						$text = trim( (string) ( $row['price'] ?? $row['precio'] ) . ( '' !== $text ? ' · ' . $text : '' ) );
					}
					$rows[] = array( 'title' => $title, 'text' => $text );
				}
				if ( ! $rows ) {
					return null;
				}
				// Una cuadrícula de cajas (icono, título y texto): un contenedor por caja dentro de la columna.
				$boxes = array();
				foreach ( $rows as $row ) {
					$s = array( 'title_text' => esc_html( $row['title'] ), 'description_text' => esc_html( $row['text'] ), 'selected_icon' => array( 'value' => self::ICONS['check'][0], 'library' => self::ICONS['check'][1] ), 'position' => 'top', 'title_size' => 'h3' );
					self::color( $s, 'primary_color', 'accent' );
					self::color( $s, 'title_color', 'secondary' );
					self::color( $s, 'description_color', 'text' );
					$this->heading_font( $s, 'h3', 'title_typography' );
					self::font( $s, 'text', 'description_typography' );
					$boxes[] = $this->el( 'icon-box', $s );
				}
				return $this->grid( $boxes );
			case 'gallery':
				$gallery = array();
				foreach ( (array) $item['ids'] as $id ) {
					$url = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( (int) $id ) : '';
					if ( '' !== $url ) {
						$gallery[] = array( 'id' => (int) $id, 'url' => $url );
					}
				}
				return $gallery ? $this->el( 'image-gallery', array( 'wp_gallery' => $gallery, 'thumbnail_size' => 'medium_large', 'gallery_columns' => (string) min( 3, count( $gallery ) ), 'gallery_link' => 'file', 'open_lightbox' => 'yes' ) ) : null;
			case 'faq':
				$tabs = array();
				foreach ( (array) $item['items'] as $qa ) {
					$tabs[] = array( '_id' => $this->id(), 'tab_title' => esc_html( (string) $qa['pregunta'] ), 'tab_content' => self::paragraphs( (string) $qa['respuesta'] ) );
				}
				$s = array( 'tabs' => $tabs );
				self::color( $s, 'title_color', 'secondary' );
				self::color( $s, 'tab_active_color', 'accent' );
				self::color( $s, 'content_color', 'text' );
				return $tabs ? $this->el( 'toggle', $s ) : null;
			case 'products':
				return $this->el( 'shortcode', array( 'shortcode' => '[products limit="' . (int) $item['limit'] . '" columns="4" orderby="date" order="DESC"' . ( $item['limit'] > 8 ? ' paginate="true"' : '' ) . ']' ) );
			case 'menu':
				$s = array( 'menu' => (string) $item['menu'], 'layout' => 'horizontal', 'align_items' => 'center', 'pointer' => 'underline', 'dropdown' => 'tablet', 'full_width' => 'stretch', 'toggle' => 'burger' );
				self::color( $s, 'color_menu_item', 'secondary' );
				self::color( $s, 'color_menu_item_hover', 'primary' );
				self::color( $s, 'pointer_color_menu_item_hover', 'accent' );
				self::font( $s, 'accent', 'menu_typography' );
				return $this->el( 'nav-menu', $s );
			case 'social':
				$rows = array();
				foreach ( (array) $item['urls'] as $net => $url ) {
					$rows[] = array( '_id' => $this->id(), 'social_icon' => array( 'value' => self::SOCIAL_ICONS[ $net ] ?? 'fas fa-link', 'library' => 'fa-brands' ), 'link' => self::link( $url ) );
				}
				$s = array( 'social_icon_list' => $rows, 'icon_color' => 'custom', 'shape' => 'circle', 'align' => 'left' );
				self::color( $s, 'icon_primary_color', 'white' );
				self::color( $s, 'icon_secondary_color', 'secondary' );
				return $rows ? $this->el( 'social-icons', $s ) : null;
		}
		return null;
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

	/** Una fila de cajas que se acomoda: 3 por fila, 2 en tableta y 1 en el teléfono. */
	private function grid( array $boxes ) {
		if ( 'containers' !== $this->variant ) {
			$cols = array();
			foreach ( $boxes as $box ) {
				$cols[] = array( 'id' => $this->id(), 'elType' => 'column', 'settings' => array( '_column_size' => 33, '_inline_size' => null ), 'elements' => array( $box ), 'isInner' => true );
			}
			return array( 'id' => $this->id(), 'elType' => 'section', 'settings' => array( 'gap' => 'default' ), 'elements' => $cols, 'isInner' => true );
		}
		$cells = array();
		foreach ( $boxes as $box ) {
			$cells[] = array(
				'id'       => $this->id(),
				'elType'   => 'container',
				'settings' => array(
					'content_width'  => 'full',
					'flex_direction' => 'column',
					'width'          => array( 'unit' => '%', 'size' => 31, 'sizes' => array() ),
					'width_tablet'   => array( 'unit' => '%', 'size' => 47, 'sizes' => array() ),
					'width_mobile'   => array( 'unit' => '%', 'size' => 100, 'sizes' => array() ),
					'padding'        => self::box( 16 ),
				),
				'elements' => array( $box ),
				'isInner'  => true,
			);
		}
		return array(
			'id'       => $this->id(),
			'elType'   => 'container',
			'settings' => array( 'content_width' => 'full', 'flex_direction' => 'row', 'flex_wrap' => 'wrap', 'flex_gap' => array( 'unit' => 'px', 'size' => 20, 'column' => '20', 'row' => '20', 'isLinked' => true ), 'flex_justify_content' => 'center' ),
			'elements' => $cells,
			'isInner'  => true,
		);
	}

	/** Una sección con su fondo y sus columnas (contenedores o secciones clásicas). */
	private function wrap( array $columns, array $section, $split ) {
		$bg  = $section['bg'] ?? 'white';
		$row = ! empty( $section['row'] );
		$s   = array( 'padding' => $row ? self::box( 12, 20 ) : self::box( 64, 20 ), 'padding_mobile' => $row ? self::box( 10, 16 ) : self::box( 40, 16 ) );
		if ( 'light' === $bg ) {
			$s['background_background'] = 'classic';
			$s['background_color']      = '#F6F7F9';
		} elseif ( in_array( $bg, array( 'primary', 'secondary' ), true ) ) {
			$s['background_background']                = 'classic';
			$s['background_color']                     = '';
			$s['__globals__']['background_color']      = 'globals/colors?id=' . $bg;
		}
		$count = count( $columns );
		if ( 'containers' === $this->variant ) {
			if ( $row ) {
				// La cabecera: logo, menú y botón en una fila.
				$s += array( 'content_width' => 'boxed', 'flex_direction' => 'row', 'flex_align_items' => 'center', 'flex_justify_content' => 'space-between', 'flex_wrap' => 'nowrap', 'flex_wrap_mobile' => 'wrap' );
				// En el teléfono: logo y menú (hamburguesa); el botón del encabezado se oculta (va en la portada).
				foreach ( $columns[0] as $i => $w ) {
					if ( 'button' === ( $w['widgetType'] ?? '' ) ) {
						$columns[0][ $i ]['settings']['hide_mobile'] = 'hidden-mobile';
					}
				}
				return array( 'id' => $this->id(), 'elType' => 'container', 'settings' => $s, 'elements' => $columns[0], 'isInner' => false );
			}
			if ( 1 === $count ) {
				$s += array( 'content_width' => 'boxed', 'flex_direction' => 'column', 'flex_align_items' => $split ? 'stretch' : 'center', 'flex_gap' => array( 'unit' => 'px', 'size' => 16, 'column' => '16', 'row' => '16', 'isLinked' => true ) );
				return array( 'id' => $this->id(), 'elType' => 'container', 'settings' => $s, 'elements' => $columns[0], 'isInner' => false );
			}
			$width = round( 100 / $count - 2, 2 );
			$cells = array();
			foreach ( $columns as $col ) {
				$cells[] = array(
					'id'       => $this->id(),
					'elType'   => 'container',
					'settings' => array( 'content_width' => 'full', 'flex_direction' => 'column', 'flex_justify_content' => 'center', 'width' => array( 'unit' => '%', 'size' => $width, 'sizes' => array() ), 'width_mobile' => array( 'unit' => '%', 'size' => 100, 'sizes' => array() ), 'flex_gap' => array( 'unit' => 'px', 'size' => 14, 'column' => '14', 'row' => '14', 'isLinked' => true ) ),
					'elements' => $col,
					'isInner'  => true,
				);
			}
			$s += array( 'content_width' => 'boxed', 'flex_direction' => 'row', 'flex_direction_mobile' => 'column', 'flex_wrap' => 'wrap', 'flex_align_items' => 'center', 'flex_gap' => array( 'unit' => 'px', 'size' => 32, 'column' => '32', 'row' => '32', 'isLinked' => true ) );
			return array( 'id' => $this->id(), 'elType' => 'container', 'settings' => $s, 'elements' => $cells, 'isInner' => false );
		}
		$cols = array();
		foreach ( $columns as $col ) {
			$cols[] = array( 'id' => $this->id(), 'elType' => 'column', 'settings' => array( '_column_size' => (int) floor( 100 / max( 1, $count ) ), '_inline_size' => null ), 'elements' => $col, 'isInner' => false );
		}
		$s += array( 'content_width' => self::px( 1140 ), 'structure' => $count > 1 ? (string) ( $count * 10 ) : '' );
		return array( 'id' => $this->id(), 'elType' => 'section', 'settings' => $s, 'elements' => $cols, 'isInner' => false );
	}

	/* ------------------------------------------------------------------ */
	/* Sin Elementor: bloques del editor.                                   */
	/* ------------------------------------------------------------------ */

	/** HTML con bloques del editor (también el texto que Elementor guarda como contenido de respaldo). */
	public static function html( array $spec ) {
		$out = '';
		foreach ( $spec as $section ) {
			$parts = ! empty( $section['columns'] ) ? $section['columns'] : array( (array) ( $section['items'] ?? array() ) );
			$inner = '';
			foreach ( $parts as $col ) {
				foreach ( $col as $item ) {
					$inner .= self::html_item( $item );
				}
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
				$level = in_array( $item['level'] ?? 'h2', array( 'h1', 'h2', 'h3', 'h4' ), true ) ? $item['level'] : 'h2';
				return '' === trim( (string) $item['text'] ) ? '' : '<!-- wp:heading {"level":' . (int) substr( $level, 1 ) . '} --><' . $level . ' class="wp-block-heading">' . esc_html( $item['text'] ) . '</' . $level . '><!-- /wp:heading -->';
			case 'text':
				$out = '';
				foreach ( preg_split( '/\n\s*\n/', (string) $item['text'] ) as $p ) {
					if ( '' !== trim( $p ) ) {
						$out .= '<!-- wp:paragraph --><p>' . esc_html( trim( $p ) ) . '</p><!-- /wp:paragraph -->';
					}
				}
				return $out;
			case 'button':
				return '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['text'] ) . '</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';
			case 'image':
				$url = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( (int) $item['id'] ) : '';
				return '' === $url ? '' : '<!-- wp:image {"id":' . (int) $item['id'] . '} --><figure class="wp-block-image"><img src="' . esc_url( $url ) . '" alt="' . esc_attr( $item['alt'] ) . '" class="wp-image-' . (int) $item['id'] . '"/></figure><!-- /wp:image -->';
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
					$title = (string) ( $row['title'] ?? $row['nombre'] ?? '' );
					$text  = (string) ( $row['text'] ?? $row['texto'] ?? '' );
					if ( '' !== $title ) {
						$out .= '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">' . esc_html( $title ) . '</h3><!-- /wp:heading -->' . ( '' !== $text ? '<!-- wp:paragraph --><p>' . esc_html( $text ) . '</p><!-- /wp:paragraph -->' : '' );
					}
				}
				return $out;
			case 'faq':
				$out = '';
				foreach ( (array) $item['items'] as $qa ) {
					$out .= '<!-- wp:details --><details class="wp-block-details"><summary>' . esc_html( (string) $qa['pregunta'] ) . '</summary><!-- wp:paragraph --><p>' . esc_html( (string) $qa['respuesta'] ) . '</p><!-- /wp:paragraph --></details><!-- /wp:details -->';
				}
				return $out;
			case 'gallery':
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
				if ( is_string( $v ) && in_array( $k, array( 'text', 'title', 'pregunta', 'respuesta', 'nombre', 'texto' ), true ) ) {
					$out[] = $v;
				}
			}
		);
		return implode( "\n", $out );
	}
}
