<?php
defined( 'ABSPATH' ) || exit;

/**
 * El diseño REAL del sitio que ya existe (queja del dueño del 2026-12-04: «está metiendo los mismos colores a todos los
 * sitios web; debe respetar si ya existe un sitio, sus colores, y sólo modernizarlo sin cambiarlo tanto»; «rascar el
 * sitio web a fondo para detectar lo que tiene: sus colores, fuentes, todo»).
 *
 * - read(): el perfil de diseño del sitio actual, leído a fondo y sin servicios externos: los colores globales del kit
 *   activo de Elementor (sistema y propios), sus variables globales V4 (`_elementor_global_variables`), los colores que
 *   de verdad usan la portada, las páginas principales, la cabecera y el pie (los más frecuentes en `_elementor_data`) y
 *   los del logo (`custom_logo`, leídos en el servidor); las tipografías del kit y las de títulos y textos de las
 *   páginas; la cabecera y el pie, el menú y las secciones de la portada en orden con su título; y el estilo (esquinas
 *   y relleno de los botones, ancho, tamaño de la letra). Se guarda con una firma (kit, logo, portada y las fechas de
 *   las páginas leídas): cambia el sitio, cambia la firma y se vuelve a leer.
 * - brand_colors() y fonts(): lo propio del sitio (los de fábrica de Elementor no cuentan). El perfil de «Crear mi
 *   sitio» y el diseño parten de aquí: un sitio que ya existe conserva sus colores y su letra.
 * - modernize(): «moderniza mi sitio» sin reconstruirlo: en el kit activo sólo se afina lo que se lee mal (letra chica,
 *   renglones apretados, botones sin relleno, sin espacio entre piezas). Colores, letras, páginas, secciones, cabecera
 *   y pie no se tocan nunca. Lo anterior del kit se guarda entero y undo() lo deja exacto.
 */
final class Digitalisimo_AI_Site_Look {
	const OPTION = 'digitalisimo_ai_site_look';
	const BACKUP = 'digitalisimo_ai_site_modernize';
	const VERSION = 3;

	/** Los colores y letras de fábrica del kit de Elementor (no son de la marca). */
	const FACTORY_COLORS = array( 'primary' => '#6EC1E4', 'secondary' => '#54595F', 'text' => '#7A7A7A', 'accent' => '#61CE70' );
	const FACTORY_FONTS  = array( 'Roboto', 'Roboto Slab' );

	/**
	 * El kit inicial de DIGITALÍSIMO tampoco es la marca del cliente (queja del dueño del 2026-12-01: «usó el diseño de
	 * digitalisimo»): los colores y las letras del Manual de identidad v1.0 (cerebro, agencia/identidad-digitalisimo.md;
	 * la misma paleta que `Brand::DIGITALISIMO` del kit de ventas). Se descartan SÓLO si el sitio no tiene contenido
	 * propio (el kit sin tocar en un sitio nuevo o recién hecho por «Crear mi sitio»): si sus páginas reales (portada,
	 * cabecera, pie y páginas publicadas que no hizo el asistente) tienen contenido, esos colores y letras son su marca
	 * real (los sitios de DIGITALÍSIMO, un cliente armado con ellos) y se conservan. Ante la duda, se conserva.
	 */
	const OUR_COLORS = array( '#0F141A', '#0B2A45', '#161D25', '#26313C', '#1592DA', '#0A6FCF', '#1F252C', '#4E5863', '#00A86B', '#00FF99', '#F5F8FB', '#E1E6EC', '#E9EEF3', '#9AA6B2', '#DCEBFA' );
	const OUR_FONTS  = array( 'Geist', 'Geist Mono', 'Rajdhani' );

	/** Mientras se lee: ¿el sitio tiene contenido real? (entonces los valores del kit inicial son su marca). */
	private static $real = false;

	/** ¿Un color propio del sitio? (ni el de fábrica de ese papel ni, sin contenido real, uno del kit inicial). */
	private static function own_color( $hex, $role = '' ) {
		return '' !== $hex && ( self::$real || ! in_array( $hex, self::OUR_COLORS, true ) ) && ( self::FACTORY_COLORS[ $role ] ?? '' ) !== $hex;
	}

	/** ¿Una letra propia del sitio? (ni de fábrica ni, sin contenido real, una del kit inicial). */
	private static function own_font( $font ) {
		$f = strtolower( trim( (string) $font ) );
		return '' !== $f && ! in_array( $f, array_map( 'strtolower', self::FACTORY_FONTS ), true ) && ( self::$real || ! in_array( $f, array_map( 'strtolower', self::OUR_FONTS ), true ) );
	}

	/**
	 * ¿Tiene el sitio contenido real? Alguna de sus páginas reales (portada, cabecera, pie, páginas publicadas) con al
	 * menos un widget y que no la haya hecho «Crear mi sitio». Ante la duda (contenido que no se puede leer), sí.
	 */
	private static function real_content( array $docs ) {
		foreach ( $docs as $id ) {
			if ( '' !== (string) get_post_meta( $id, '_digitalisimo_ai_site', true ) ) {
				continue;
			}
			$data = get_post_meta( $id, '_elementor_data', true );
			$json = is_string( $data ) ? $data : wp_json_encode( $data );
			$post = get_post( $id );
			if ( ( '' === (string) $json && $post && '' !== trim( (string) ( $post->post_content ?? '' ) ) ) || false !== strpos( (string) $json, '"widgetType"' ) || ( '' !== (string) $json && null === json_decode( (string) $json ) && '""' !== (string) $json ) ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------ */
	/* Leer el sitio.                                                       */
	/* ------------------------------------------------------------------ */

	/** El kit activo de verdad (sin el de la vista previa de «Crear mi sitio»). */
	public static function kit_id() {
		$all = get_option( 'elementor_active_kit', 0 );
		return (int) $all;
	}

	/** Las páginas que se leen: portada, cabecera y pie publicados y las páginas publicadas más recientes. */
	private static function documents() {
		$ids   = array();
		$front = (int) get_option( 'page_on_front', 0 );
		if ( $front ) {
			$ids['front'] = $front;
		}
		$parts = array( 'header' => array(), 'footer' => array() );
		if ( function_exists( 'get_posts' ) ) {
			foreach ( (array) get_posts( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'posts_per_page' => 40 ) ) as $p ) {
				$type = (string) get_post_meta( $p->ID, '_elementor_template_type', true );
				if ( isset( $parts[ $type ] ) && count( $parts[ $type ] ) < 2 ) {
					$parts[ $type ][] = (int) $p->ID;
				}
			}
			$n = 0;
			foreach ( (array) get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 12 ) ) as $p ) {
				if ( (int) $p->ID !== $front && $n < 6 && '' !== (string) get_post_meta( $p->ID, '_elementor_data', true ) ) {
					$ids[ 'page' . $n ] = (int) $p->ID;
					++$n;
				}
			}
		}
		return array( $ids, $parts );
	}

	/** La firma de lo que se lee: si cambia, el perfil guardado ya no sirve. */
	private static function signature( $kit, array $ids, array $parts ) {
		$bits = array( self::VERSION, $kit, md5( serialize( array( get_post_meta( $kit, '_elementor_page_settings', true ), get_post_meta( $kit, '_elementor_global_variables', true ) ) ) ), (int) ( function_exists( 'get_theme_mod' ) ? get_theme_mod( 'custom_logo', 0 ) : 0 ) );
		foreach ( array_merge( array_values( $ids ), $parts['header'], $parts['footer'] ) as $id ) {
			$p      = get_post( $id );
			$bits[] = $id . ':' . ( $p ? (string) ( $p->post_modified_gmt ?? '' ) : '' ) . ':' . md5( (string) get_post_meta( $id, '_elementor_data', true ) );
		}
		return md5( implode( '|', $bits ) );
	}

	/** El perfil de diseño del sitio actual (guardado mientras el sitio no cambie). */
	public static function read( $fresh = false ) {
		static $memo = array();
		$kit = self::kit_id();
		// En la misma petición (el diseño pide la paleta muchas veces) basta con que no cambien el kit, el logo ni la portada.
		$key = $kit . '|' . md5( serialize( array( get_post_meta( $kit, '_elementor_page_settings', true ), get_post_meta( $kit, '_elementor_global_variables', true ) ) ) ) . '|' . (int) get_option( 'page_on_front', 0 ) . '|' . (int) ( function_exists( 'get_theme_mod' ) ? get_theme_mod( 'custom_logo', 0 ) : 0 );
		if ( ! $fresh && isset( $memo[ $key ] ) ) {
			return $memo[ $key ];
		}
		$memo[ $key ]          = self::read_saved( $kit, $fresh );
		return $memo[ $key ];
	}

	private static function read_saved( $kit, $fresh ) {
		list( $ids, $parts )   = self::documents();
		$sig                   = self::signature( $kit, $ids, $parts );
		$saved                 = get_option( self::OPTION, array() );
		if ( ! $fresh && is_array( $saved ) && ( $saved['sig'] ?? '' ) === $sig && isset( $saved['look'] ) ) {
			return $saved['look'];
		}
		$look = self::scan( $kit, $ids, $parts );
		update_option( self::OPTION, array( 'sig' => $sig, 'look' => $look ), false );
		return $look;
	}

	private static function scan( $kit, array $ids, array $parts ) {
		$P        = 'Digitalisimo_AI_Site_Profile';
		$settings = $kit ? get_post_meta( $kit, '_elementor_page_settings', true ) : array();
		$settings = is_array( $settings ) ? $settings : array();
		self::$real = self::real_content( array_merge( array_values( $ids ), $parts['header'], $parts['footer'] ) );
		// Colores del kit: los del sistema (si no son los de fábrica) y los propios.
		$system = array();
		foreach ( (array) ( $settings['system_colors'] ?? array() ) as $row ) {
			$c = is_array( $row ) ? $P::color( $row['color'] ?? '' ) : '';
			// Sólo lo que la persona cambió: ni el de fábrica de ese papel ni uno del kit inicial de DIGITALÍSIMO.
			if ( isset( self::FACTORY_COLORS[ $row['_id'] ?? '' ] ) && self::own_color( $c, $row['_id'] ) ) {
				$system[ $row['_id'] ] = $c;
			}
		}
		$custom  = array();
		foreach ( (array) ( $settings['custom_colors'] ?? array() ) as $row ) {
			$c = is_array( $row ) ? $P::color( $row['color'] ?? '' ) : '';
			if ( self::own_color( $c ) ) {
				$custom[ (string) ( $row['title'] ?? $row['_id'] ?? '' ) ] = $c;
			}
		}
		// Variables globales V4 (Elementor 3.30+): sus colores y letras.
		$vars = array( 'colors' => array(), 'fonts' => array() );
		$raw  = $kit ? get_post_meta( $kit, '_elementor_global_variables', true ) : '';
		$raw  = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		foreach ( (array) ( is_array( $raw ) ? ( $raw['data'] ?? $raw ) : array() ) as $v ) {
			if ( ! is_array( $v ) || ! empty( $v['deleted'] ) ) {
				continue;
			}
			$value = is_array( $v['value'] ?? null ) ? ( $v['value']['value'] ?? '' ) : ( $v['value'] ?? '' );
			if ( 'global-color-variable' === ( $v['type'] ?? '' ) && self::own_color( $P::color( $value ) ) ) {
				$vars['colors'][ (string) ( $v['label'] ?? '' ) ] = $P::color( $value );
			} elseif ( 'global-font-variable' === ( $v['type'] ?? '' ) && is_scalar( $value ) && self::own_font( $value ) ) {
				$vars['fonts'][ (string) ( $v['label'] ?? '' ) ] = trim( (string) $value );
			}
		}
		// Lo que de verdad usan las páginas.
		$used   = array();
		$fonts  = array( 'headings' => array(), 'body' => array() );
		$radius = array();
		$sections = array();
		foreach ( array_merge( array_values( $ids ), $parts['header'], $parts['footer'] ) as $id ) {
			$data = get_post_meta( $id, '_elementor_data', true );
			$json = is_string( $data ) ? $data : wp_json_encode( $data );
			$tree = is_string( $data ) ? json_decode( $data, true ) : $data;
			if ( preg_match_all( '/"(#[0-9a-fA-F]{6}|#[0-9a-fA-F]{3})"/', (string) $json, $m ) ) {
				foreach ( $m[1] as $hex ) {
					$hex = $P::color( $hex );
					if ( self::own_color( $hex ) && self::colorful( $hex ) ) {
						$used[ $hex ] = ( $used[ $hex ] ?? 0 ) + 1;
					}
				}
			}
			if ( is_array( $tree ) ) {
				self::walk( $tree, $fonts, $radius );
				if ( ( $ids['front'] ?? 0 ) === $id ) {
					foreach ( $tree as $el ) {
						if ( is_array( $el ) && count( $sections ) < 20 ) {
							$sections[] = self::first_text( $el );
						}
					}
				}
			}
		}
		arsort( $used );
		foreach ( $fonts as $k => $list ) {
			arsort( $list );
			$fonts[ $k ] = array_keys( $list );
		}
		arsort( $radius );
		// El logo (leído en el servidor, sin servicios externos).
		$logo        = function_exists( 'get_theme_mod' ) ? (int) get_theme_mod( 'custom_logo', 0 ) : 0;
		$logo_colors = $logo ? $P::logo_colors( $logo ) : array();
		// Tipografías del kit (si no son las de fábrica).
		$kit_fonts = array();
		foreach ( (array) ( $settings['system_typography'] ?? array() ) as $row ) {
			$f = is_array( $row ) ? trim( (string) ( $row['typography_font_family'] ?? '' ) ) : '';
			if ( self::own_font( $f ) ) {
				$kit_fonts[ (string) ( $row['_id'] ?? '' ) ] = $f;
			}
		}
		foreach ( array( 'h1_typography_font_family' => 'primary', 'body_typography_font_family' => 'text' ) as $key => $role ) {
			if ( ! empty( $settings[ $key ] ) && is_string( $settings[ $key ] ) && self::own_font( $settings[ $key ] ) ) {
				$kit_fonts[ $role ] = $settings[ $key ];
			}
		}
		$menu = array();
		if ( function_exists( 'get_nav_menu_locations' ) && function_exists( 'wp_get_nav_menu_items' ) ) {
			foreach ( (array) get_nav_menu_locations() as $menu_id ) {
				foreach ( (array) wp_get_nav_menu_items( $menu_id ) as $item ) {
					if ( is_object( $item ) && count( $menu ) < 12 && empty( $item->menu_item_parent ) ) {
						$menu[] = (string) ( $item->title ?? '' );
					}
				}
				break;
			}
		}
		$br = $settings['button_border_radius'] ?? null;
		return array(
			'kit'          => (int) $kit,
			'kit_colors'   => $system,
			'custom_colors' => array_slice( $custom, 0, 12, true ),
			'variables'    => $vars,
			'used_colors'  => array_slice( array_keys( $used ), 0, 6 ),
			'logo'         => $logo,
			'logo_colors'  => $logo_colors,
			'kit_fonts'    => $kit_fonts,
			'page_fonts'   => array( 'headings' => array_slice( $fonts['headings'], 0, 3 ), 'body' => array_slice( $fonts['body'], 0, 3 ) ),
			'header'       => $parts['header'],
			'footer'       => $parts['footer'],
			'menu'         => array_values( array_filter( $menu ) ),
			'front'        => (int) ( $ids['front'] ?? 0 ),
			'sections'     => $sections,
			'button_radius' => is_array( $br ) && isset( $br['top'] ) && '' !== (string) $br['top'] ? (int) $br['top'] : ( $radius ? (int) array_key_first( $radius ) : null ),
			'body_size'    => (int) ( $settings['body_typography_font_size']['size'] ?? 0 ),
			'container'    => (int) ( $settings['container_width']['size'] ?? 0 ),
		);
	}

	/** Recorre los elementos: letras de títulos y de textos, y las esquinas de los botones. */
	private static function walk( array $elements, array &$fonts, array &$radius ) {
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$s    = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
			$type = (string) ( $el['widgetType'] ?? '' );
			foreach ( $s as $key => $value ) {
				// Lo que las páginas usan con valores propios (las letras del kit inicial de DIGITALÍSIMO no cuentan).
				if ( is_string( $value ) && '' !== trim( $value ) && ( self::$real || ! in_array( strtolower( trim( $value ) ), array_map( 'strtolower', self::OUR_FONTS ), true ) ) && preg_match( '/typography_font_family$/', (string) $key ) ) {
					$k                   = in_array( $type, array( 'heading', 'e-heading', 'animated-headline' ), true ) || 0 === strpos( (string) $key, 'title_' ) ? 'headings' : 'body';
					$fonts[ $k ][ $value ] = ( $fonts[ $k ][ $value ] ?? 0 ) + 1;
				}
			}
			if ( 'button' === $type && is_array( $s['border_radius'] ?? null ) && '' !== (string) ( $s['border_radius']['top'] ?? '' ) ) {
				$r            = (int) $s['border_radius']['top'];
				$radius[ $r ] = ( $radius[ $r ] ?? 0 ) + 1;
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				self::walk( $el['elements'], $fonts, $radius );
			}
		}
	}

	/** El primer texto de una sección (su título), para nombrarla. */
	private static function first_text( array $el ) {
		foreach ( array( 'title', 'editor', 'text', 'heading' ) as $key ) {
			$v = $el['settings'][ $key ] ?? null;
			$v = is_array( $v ) ? ( $v['value'] ?? '' ) : $v;
			if ( is_string( $v ) && '' !== trim( wp_strip_all_tags( $v ) ) ) {
				return mb_substr( trim( wp_strip_all_tags( $v ) ), 0, 60 );
			}
		}
		foreach ( (array) ( $el['elements'] ?? array() ) as $child ) {
			$t = is_array( $child ) ? self::first_text( $child ) : '';
			if ( '' !== $t ) {
				return $t;
			}
		}
		return '';
	}

	/** Un color con tono (ni blanco, ni negro, ni gris). */
	private static function colorful( $hex ) {
		list( $r, $g, $b ) = sscanf( $hex, '#%02x%02x%02x' );
		$max = max( $r, $g, $b ) / 255;
		$min = min( $r, $g, $b ) / 255;
		$l   = ( $max + $min ) / 2;
		if ( $l > 0.93 || $l < 0.08 || $max === $min ) {
			return false;
		}
		return ( $max - $min ) / ( 1 - abs( 2 * $l - 1 ) ) >= 0.15;
	}

	/* ------------------------------------------------------------------ */
	/* Lo propio del sitio.                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Los colores de la marca que el sitio ya tiene (primary, secondary, accent, text), o array() si no tiene propios:
	 * los del kit; si no, sus variables V4; si no, los del logo; si no, los que más usan sus páginas.
	 */
	public static function brand_colors( $look = null ) {
		$look = is_array( $look ) ? $look : self::read();
		$P    = 'Digitalisimo_AI_Site_Profile';
		if ( ! empty( $look['kit_colors'] ) ) {
			return array_intersect_key( $look['kit_colors'], array_flip( array( 'primary', 'secondary', 'accent', 'text' ) ) );
		}
		foreach ( array( array_values( (array) ( $look['variables']['colors'] ?? array() ) ), (array) ( $look['logo_colors'] ?? array() ), (array) ( $look['used_colors'] ?? array() ) ) as $list ) {
			$list = array_values( array_filter( $list, array( __CLASS__, 'colorful' ) ) );
			if ( $list ) {
				$pal = $P::palettes_from( $list );
				return $pal ? array_intersect_key( $pal[0], array_flip( array( 'primary', 'secondary', 'accent', 'text' ) ) ) : array();
			}
		}
		return array();
	}

	/** Las letras que el sitio ya usa (headings, body), o array() si sólo tiene las de fábrica. */
	public static function fonts( $look = null ) {
		$look = is_array( $look ) ? $look : self::read();
		$kit  = (array) ( $look['kit_fonts'] ?? array() );
		$page = (array) ( $look['page_fonts'] ?? array() );
		$vars = array_values( (array) ( $look['variables']['fonts'] ?? array() ) );
		$head = (string) ( $kit['primary'] ?? ( $page['headings'][0] ?? ( $vars[0] ?? '' ) ) );
		$body = (string) ( $kit['text'] ?? ( $page['body'][0] ?? ( $vars[1] ?? ( $vars[0] ?? '' ) ) ) );
		if ( '' === $head && '' === $body ) {
			return array();
		}
		$head = '' !== $head ? $head : $body;
		return array( 'headings' => (string) $head, 'body' => (string) ( '' !== $body ? $body : $head ) );
	}

	/** ¿El sitio ya tiene diseño propio (colores, letra, logo o páginas hechas)? */
	public static function existing( $look = null ) {
		$look = is_array( $look ) ? $look : self::read();
		return (bool) ( self::brand_colors( $look ) || self::fonts( $look ) || ! empty( $look['logo'] ) || ! empty( $look['sections'] ) );
	}

	/** «rojo y verde» (los nombres llanos de unos colores, sin repetir). */
	public static function color_words( array $colors ) {
		$out = array();
		foreach ( array_values( $colors ) as $hex ) {
			$name = class_exists( 'Digitalisimo_AI_Assistant_Card' ) ? Digitalisimo_AI_Assistant_Card::color_name( $hex ) : '';
			$name = '' !== $name ? $name : (string) $hex;
			if ( ! in_array( $name, $out, true ) ) {
				$out[] = $name;
			}
		}
		if ( count( $out ) > 1 ) {
			$last = array_pop( $out );
			return implode( ', ', $out ) . ' y ' . $last;
		}
		return (string) ( $out[0] ?? '' );
	}

	/** Los colores de marca para decir en llano (primario, secundario y acento). */
	public static function brand_words( array $palette ) {
		return self::color_words( array_values( array_intersect_key( $palette, array_flip( array( 'primary', 'secondary', 'accent' ) ) ) ) );
	}

	/** «Mantengo tus colores (rojo y verde), tu letra (Montserrat) y tus secciones» con lo que se detectó. */
	public static function keeps( $look = null ) {
		$look  = is_array( $look ) ? $look : self::read();
		$parts = array();
		$c     = self::brand_colors( $look );
		if ( $c && '' !== self::brand_words( $c ) ) {
			$parts[] = 'tus colores (' . self::brand_words( $c ) . ')';
		}
		$f = self::fonts( $look );
		if ( $f ) {
			$parts[] = 'tu letra (' . ( $f['headings'] === $f['body'] ? $f['headings'] : $f['headings'] . ' y ' . $f['body'] ) . ')';
		}
		if ( ! empty( $look['sections'] ) || ! empty( $look['header'] ) ) {
			$parts[] = 'tus secciones, tu encabezado y tu pie';
		}
		if ( ! $parts ) {
			return '';
		}
		$last = array_pop( $parts );
		return 'Mantengo ' . ( $parts ? implode( ', ', $parts ) . ' y ' : '' ) . $last;
	}

	/** Lo que el Asistente ve del sitio actual (datos cortos para site-profile). */
	public static function as_data( $look = null ) {
		$look = is_array( $look ) ? $look : self::read();
		return array(
			'existe'     => self::existing( $look ),
			'colores'    => self::brand_colors( $look ),
			'letras'     => self::fonts( $look ),
			'secciones'  => array_values( array_filter( (array) ( $look['sections'] ?? array() ) ) ),
			'menu'       => (array) ( $look['menu'] ?? array() ),
			'botones'    => null === ( $look['button_radius'] ?? null ) ? '' : ( (int) $look['button_radius'] . ' px de esquina' ),
			'conserva'   => self::keeps( $look ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Modernizar sin reconstruir.                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Lo que modernize() cambiaría en los ajustes del kit: sólo tamaño del texto, interlineado, relleno de los botones y
	 * espacios. NUNCA un color ni una letra, en ningún caso.
	 */
	public static function modern_patch( array $settings ) {
		$patch = array();
		// Encender el grupo de letra del cuerpo nunca puede activar una letra que estaba apagada: si el grupo no está en
		// «custom» y ya trae familia, peso o estilo guardados, el tamaño y el interlineado no se tocan.
		$group = 'custom' === ( $settings['body_typography_typography'] ?? '' ) || ! array_filter( array_intersect_key( $settings, array_flip( array( 'body_typography_font_family', 'body_typography_font_weight', 'body_typography_font_style' ) ) ) );
		if ( ! $group ) {
			$settings['body_typography_font_size']   = array( 'unit' => 'px', 'size' => 16 );
			$settings['body_typography_line_height'] = array( 'unit' => 'em', 'size' => 1.5 );
		}
		$size  = $settings['body_typography_font_size'] ?? null;
		if ( ! is_array( $size ) || (float) ( $size['size'] ?? 0 ) < 16 || 'px' !== ( $size['unit'] ?? 'px' ) ) {
			$patch['body_typography_font_size'] = array( 'unit' => 'px', 'size' => 17, 'sizes' => array() );
			$patch['body_typography_typography'] = 'custom';
		}
		$lh = $settings['body_typography_line_height'] ?? null;
		if ( ! is_array( $lh ) || ( 'em' === ( $lh['unit'] ?? '' ) && (float) ( $lh['size'] ?? 0 ) < 1.5 ) || '' === (string) ( $lh['size'] ?? '' ) ) {
			$patch['body_typography_line_height'] = array( 'unit' => 'em', 'size' => 1.6, 'sizes' => array() );
			$patch['body_typography_typography']  = 'custom';
		}
		$pad = $settings['button_padding'] ?? null;
		if ( ! is_array( $pad ) || '' === (string) ( $pad['top'] ?? '' ) || (int) $pad['top'] < 12 ) {
			$patch['button_padding'] = array( 'unit' => 'px', 'top' => '14', 'right' => '28', 'bottom' => '14', 'left' => '28', 'isLinked' => false );
		}
		$space = $settings['space_between_widgets'] ?? null;
		if ( ! is_array( $space ) || '' === (string) ( $space['size'] ?? ( $space['row'] ?? '' ) ) ) {
			$patch['space_between_widgets'] = array( 'column' => '20', 'row' => '20', 'isLinked' => true, 'unit' => 'px', 'size' => 20 );
		}
		return $patch;
	}

	/** Lo que la tarjeta dice antes de modernizar: lo que conserva y lo que mejora. */
	public static function modernize_words() {
		$look  = self::read();
		$kit   = (int) $look['kit'];
		$patch = $kit ? self::modern_patch( (array) get_post_meta( $kit, '_elementor_page_settings', true ) ) : array();
		$keeps = self::keeps( $look );
		$what  = array();
		if ( isset( $patch['button_padding'] ) ) {
			$what[] = 'botones';
		}
		if ( isset( $patch['space_between_widgets'] ) || isset( $patch['body_typography_line_height'] ) ) {
			$what[] = 'espacios';
		}
		if ( isset( $patch['body_typography_font_size'] ) ) {
			$what[] = 'el tamaño del texto';
		}
		$improve = $what ? 'solo mejoro ' . ( count( $what ) > 1 ? implode( ', ', array_slice( $what, 0, -1 ) ) . ' y ' . end( $what ) : $what[0] ) : 'tu sitio ya se lee bien: no hay nada que cambiar';
		return ( '' !== $keeps ? $keeps . '; ' : '' ) . $improve;
	}

	/** «Moderniza mi sitio»: afina el kit activo (con respaldo exacto). Nada de colores de marca, letras ni secciones. */
	public static function modernize() {
		$look = self::read( true );
		$kit  = (int) $look['kit'];
		if ( ! $kit || ! get_post( $kit ) ) {
			return new WP_Error( 'digitalisimo_site_no_kit', 'Tu sitio no tiene estilos generales del constructor que se puedan afinar.', array( 'status' => 409 ) );
		}
		$old   = get_post_meta( $kit, '_elementor_page_settings', true );
		$old   = is_array( $old ) ? $old : array();
		$patch = self::modern_patch( $old );
		$words = self::modernize_words();
		if ( ! $patch ) {
			return array( 'done' => true, 'changed' => array(), 'note' => 'Listo: ' . $words . '.' );
		}
		update_option( self::BACKUP, array( 'kit' => $kit, 'settings' => $old, 'time' => time() ), false );
		Digitalisimo_AI_Site_Builder::kit_save( $kit, array_merge( Digitalisimo_AI_Site_Design::strip_globals( $old, array_keys( $patch ) ), $patch ), true );
		Digitalisimo_AI_Site_Builder::flush_css();
		return array( 'done' => true, 'changed' => array_keys( $patch ), 'note' => 'Listo: ' . $words . '. Si no te gusta, puedo dejarlo exactamente como estaba.' );
	}

	/** ¿Hay una modernización que se pueda deshacer? (su hora, o 0). */
	public static function undoable() {
		$b = get_option( self::BACKUP, array() );
		return is_array( $b ) && ! empty( $b['kit'] ) && isset( $b['settings'] ) ? (int) ( $b['time'] ?? 0 ) : 0;
	}

	/** Deshace la última modernización: el kit vuelve EXACTO a como estaba. */
	public static function undo() {
		$b = get_option( self::BACKUP, array() );
		if ( ! is_array( $b ) || empty( $b['kit'] ) || ! isset( $b['settings'] ) || ! get_post( (int) $b['kit'] ) ) {
			return new WP_Error( 'digitalisimo_site_no_modern', 'No hay un cambio de estilos que se pueda deshacer.', array( 'status' => 409 ) );
		}
		Digitalisimo_AI_Site_Builder::kit_save( (int) $b['kit'], (array) $b['settings'], true );
		update_post_meta( (int) $b['kit'], '_elementor_page_settings', (array) $b['settings'] );
		delete_option( self::BACKUP );
		Digitalisimo_AI_Site_Builder::flush_css();
		return array( 'done' => true, 'note' => 'Listo: tu sitio volvió exactamente a sus estilos de antes (colores, letra, botones y espacios).' );
	}
}
