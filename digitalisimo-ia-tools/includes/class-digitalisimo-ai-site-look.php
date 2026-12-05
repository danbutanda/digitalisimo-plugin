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
	 * ¿Lo hicimos nosotros y nadie lo tocó después? (no es contenido del cliente). Revisión del 2026-12-04:
	 * - «Crear mi sitio» (`_digitalisimo_ai_site`) sin cambios a mano desde su huella;
	 * - el Asistente (`_digitalisimo_ai_assistant_draft`, p. ej. una landing) sin cambios a mano desde su huella;
	 * - el kit de ventas (`_digitalisimo_sales_kit`) sin cambios desde su huella;
	 * - una plantilla importada con un kit (`_elementor_import_session_id`: el kit inicial de DIGITALÍSIMO) que no se
	 *   modificó después de importarse;
	 * - la página o entrada de ejemplo de WordPress.
	 * Con cambios a mano, ya es del cliente.
	 */
	private static function ours( $id ) {
		$data  = (string) get_post_meta( $id, '_elementor_data', true );
		$stamp = function ( $meta ) use ( $id, $data ) {
			$s = (string) get_post_meta( $id, $meta, true );
			return '' !== $s && md5( $data ) === $s;
		};
		if ( '' !== (string) get_post_meta( $id, '_digitalisimo_ai_site', true ) ) {
			return class_exists( 'Digitalisimo_AI_Site_Builder' ) ? Digitalisimo_AI_Site_Builder::rebuildable( $id ) : true;
		}
		if ( '' !== (string) get_post_meta( $id, '_digitalisimo_ai_assistant_draft', true ) ) {
			return $stamp( '_digitalisimo_ai_assistant_stamp' );
		}
		$kit = get_post_meta( $id, '_digitalisimo_sales_kit', true );
		if ( '' !== $kit && null !== $kit && false !== $kit ) {
			return ! is_array( $kit ) || empty( $kit['hash'] ) || md5( $data ) === (string) $kit['hash'];
		}
		$post = get_post( $id );
		// El encabezado y el pie que generamos al cambiar de tema (Tools, class-hello-header-footer.php).
		$gen = get_post_meta( $id, '_digitalisimo_generated', true );
		if ( '' !== $gen && null !== $gen && false !== $gen ) {
			return ! $post || self::untouched_since_made( $post );
		}
		if ( '' !== (string) get_post_meta( $id, '_elementor_import_session_id', true ) ) {
			return self::untouched_since_made( $post );
		}
		return $post && in_array( (string) ( $post->post_name ?? '' ), array( 'sample-page', 'pagina-ejemplo', 'pagina-de-ejemplo', 'hello-world', 'hola-mundo' ), true );
	}

	/**
	 * ¿No se tocó desde que se creó? (modificado a lo más 10 minutos después). Ante la duda —sin fechas que leer—, se
	 * toma como tocado: se conserva lo que el sitio tiene.
	 */
	private static function untouched_since_made( $post ) {
		$made = (string) ( $post->post_date_gmt ?? '' );
		$mod  = (string) ( $post->post_modified_gmt ?? '' );
		// Sin fechas de verdad (vacías o en ceros), no se sabe: se conserva.
		$made = $post && '' !== trim( $made ) && 0 !== strpos( $made, '0000' ) ? strtotime( $made . ' UTC' ) : false;
		$mod  = $post && '' !== trim( $mod ) && 0 !== strpos( $mod, '0000' ) ? strtotime( $mod . ' UTC' ) : false;
		return $made && $mod && $mod - $made >= 0 && $mod - $made <= 600;
	}

	/**
	 * ¿Tiene el sitio contenido real? Alguna de sus páginas reales (portada, cabecera, pie, páginas publicadas) con al
	 * menos un widget o con contenido del editor, que no hayamos hecho nosotros sin que nadie la tocara (ours()). Ante la
	 * duda (contenido que no se puede leer), sí.
	 */
	private static function real_content( array $docs ) {
		foreach ( $docs as $id ) {
			if ( self::ours( $id ) ) {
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
			// Sólo páginas hechas con el constructor (en WordPress, por su meta): las legales o de la tienda sin constructor
			// no tapan a las que sí lo usan.
			foreach ( (array) get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 40, 'meta_key' => '_elementor_edit_mode', 'meta_value' => 'builder' ) ) as $p ) { // phpcs:ignore WordPress.DB.SlowDBQuery -- una vez por firma.
				if ( (int) $p->ID !== $front && $n < 6 && '' !== (string) get_post_meta( $p->ID, '_elementor_data', true ) ) {
					$ids[ 'page' . $n ] = (int) $p->ID;
					++$n;
				}
			}
		}
		return array( $ids, $parts );
	}

	/** Lo que también decide la marca: los colores elegidos en el perfil y el kit anterior guardado al publicar. */
	private static function context_key() {
		$profile = get_option( 'digitalisimo_ai_site_profile', array() );
		$prev    = self::previous_kit();
		return md5( serialize( array( is_array( $profile ) ? ( $profile['colors'] ?? array() ) : array(), $prev, $prev ? get_post_meta( $prev, '_elementor_page_settings', true ) : '', self::marked( self::kit_id() ) ) ) );
	}

	/** El kit que tenía el sitio antes de publicar «Crear mi sitio» (guardado sin tocar para poder volver). */
	private static function previous_kit() {
		$r = get_option( 'digitalisimo_ai_site_build', array() );
		return is_array( $r ) ? (int) ( $r['previous_design']['kit'] ?? 0 ) : 0;
	}

	/** La marca que deja en un kit la regla de colores de hoy: un kit con ella nunca es «dañado». */
	const PALETTE_META    = '_digitalisimo_palette_version';
	const PALETTE_VERSION = 2;

	/** ¿Escribió los colores de este kit la regla de hoy? */
	public static function marked( $kit ) {
		return (int) $kit && (int) get_post_meta( (int) $kit, self::PALETTE_META, true ) >= self::PALETTE_VERSION;
	}

	/** Quita la marca (al deshacer lo que la puso): el kit vuelve a ser como lo dejó la versión anterior. */
	public static function unmark( $kit ) {
		if ( (int) $kit ) {
			update_post_meta( (int) $kit, self::PALETTE_META, 0 );
		}
	}

	/** Marca el kit: sus colores los puso la regla de hoy. */
	public static function mark( $kit ) {
		if ( (int) $kit ) {
			update_post_meta( (int) $kit, self::PALETTE_META, self::PALETTE_VERSION );
		}
	}

	/**
	 * Las paletas fijas por tono que usaba «Crear mi sitio» antes del 2026-12-04 (Site_Profile::PALETTES): ¿los colores
	 * del sistema de estos ajustes son exactamente una de ellas? Devuelve el tono o ''.
	 */
	public static function legacy( array $settings ) {
		$sys = array();
		foreach ( (array) ( $settings['system_colors'] ?? array() ) as $row ) {
			if ( is_array( $row ) && isset( $row['_id'] ) ) {
				$sys[ (string) $row['_id'] ] = Digitalisimo_AI_Site_Profile::color( $row['color'] ?? '' );
			}
		}
		foreach ( Digitalisimo_AI_Site_Profile::PALETTES as $tone => $pal ) {
			if ( array( $pal[0], $pal[1], $pal[2], $pal[3] ) === array( $sys['primary'] ?? '', $sys['secondary'] ?? '', $sys['accent'] ?? '', $sys['text'] ?? '' ) ) {
				return (string) $tone;
			}
		}
		return '';
	}

	/** La firma de lo que se lee: si cambia, el perfil guardado ya no sirve. */
	private static function signature( $kit, array $ids, array $parts ) {
		$bits = array( self::VERSION, $kit, md5( serialize( array( get_post_meta( $kit, '_elementor_page_settings', true ), get_post_meta( $kit, '_elementor_global_variables', true ) ) ) ), (int) ( function_exists( 'get_theme_mod' ) ? get_theme_mod( 'custom_logo', 0 ) : 0 ), self::context_key() );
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
		$key = $kit . '|' . md5( serialize( array( get_post_meta( $kit, '_elementor_page_settings', true ), get_post_meta( $kit, '_elementor_global_variables', true ) ) ) ) . '|' . (int) get_option( 'page_on_front', 0 ) . '|' . (int) ( function_exists( 'get_theme_mod' ) ? get_theme_mod( 'custom_logo', 0 ) : 0 ) . '|' . self::context_key();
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
		// Sitios que la versión anterior dañó: el kit activo trae una paleta fija vieja por tono. Mientras la persona no
		// acepte volver a sus colores, lo que se escribe usa lo que el sitio MUESTRA (el kit activo): nada se mezcla. Los
		// colores del kit de antes (si eran propios) sólo se usan para ofrecer y para restore_brand (revisión del
		// 2026-12-04).
		$legacy  = array();
		$profile = get_option( 'digitalisimo_ai_site_profile', array() );
		if ( '' !== self::legacy( $settings ) && ! self::marked( $kit ) && empty( is_array( $profile ) ? $profile['colors'] ?? array() : array() ) ) {
			$prev     = self::previous_kit();
			$prev_set = $prev && $prev !== (int) $kit ? get_post_meta( $prev, '_elementor_page_settings', true ) : array();
			$before   = array();
			foreach ( (array) ( is_array( $prev_set ) ? $prev_set['system_colors'] ?? array() : array() ) as $row ) {
				$c = is_array( $row ) ? $P::color( $row['color'] ?? '' ) : '';
				// Lo mismo que cuenta como marca en el kit activo: ni de fábrica ni, sin contenido real, del kit inicial de
				// DIGITALÍSIMO (un sitio armado sobre nuestro kit no «vuelve» a nuestros colores; revisión del 2026-12-04).
				if ( isset( self::FACTORY_COLORS[ $row['_id'] ?? '' ] ) && self::own_color( $c, $row['_id'] ) ) {
					$before[ $row['_id'] ] = $c;
				}
			}
			$now = array();
			foreach ( (array) $settings['system_colors'] as $row ) {
				$now[ (string) ( $row['_id'] ?? '' ) ] = $P::color( $row['color'] ?? '' );
			}
			$to     = $before && '' === self::legacy( is_array( $prev_set ) ? $prev_set : array() ) ? $before : array();
			$system = array_intersect_key( $now, array_flip( array( 'primary', 'secondary', 'accent', 'text' ) ) );
			$legacy = array( 'from' => $system, 'to' => $to, 'kit' => $prev );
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
			if ( preg_match_all( '/"(#[0-9a-fA-F]{8}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{3,4}|rgba?\([^"()]*\)|hsla?\([^"()]*\))"/', (string) $json, $m ) ) {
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
			'real'         => self::$real,
			'body_color'   => (string) ( $settings['body_color'] ?? '' ),
			'legacy'       => $legacy,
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

	/** La saturación de un color (0 gris … 1 puro): debajo de 0,3 es un neutro (casi negro azulado, gris cálido…). */
	private static function saturation( $hex ) {
		list( $r, $g, $b ) = sscanf( $hex, '#%02x%02x%02x' );
		$max = max( $r, $g, $b ) / 255;
		$min = min( $r, $g, $b ) / 255;
		$l   = ( $max + $min ) / 2;
		return $max === $min || $l <= 0 || $l >= 1 ? 0.0 : ( $max - $min ) / ( 1 - abs( 2 * $l - 1 ) );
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
	 * Los colores de la marca que el sitio ya tiene (primary, secondary, accent, text), o array() si no tiene propios.
	 * Los papeles propios del kit mandan; los que faltan se llenan con lo que usan sus páginas, sus variables y su logo
	 * y, si aún falta, con tonos del primario propio: nunca con una paleta de giro si ya hay un color propio (revisión
	 * del 2026-12-04).
	 */
	public static function brand_colors( $look = null ) {
		$look  = is_array( $look ) ? $look : self::read();
		$own   = self::own_brand( $look );
		if ( ! $own ) {
			return array();
		}
		$P     = 'Digitalisimo_AI_Site_Profile';
		$roles = array( 'primary', 'secondary', 'accent', 'text' );
		$pool  = array();
		foreach ( array_merge( (array) ( $look['used_colors'] ?? array() ), array_values( (array) ( $look['variables']['colors'] ?? array() ) ), (array) ( $look['logo_colors'] ?? array() ) ) as $c ) {
			$c = $P::color( $c );
			if ( '' !== $c && ! in_array( $c, $own, true ) && ! in_array( $c, $pool, true ) ) {
				$pool[] = $c;
			}
		}
		// Sin tonos inventados (regla del dueño: nada de tonos derivados ajenos): los papeles que faltan repiten los
		// colores que el sitio sí tiene; el texto, el color de texto real del sitio o un neutro casi negro.
		$out     = $own;
		$colorful = array_values( array_filter( $pool, array( __CLASS__, 'colorful' ) ) );
		$primary = $own['primary'] ?? ( $own['secondary'] ?? ( $own['accent'] ?? ( $colorful[0] ?? reset( $own ) ) ) );
		$out['primary'] = $primary;
		foreach ( array( 'secondary', 'accent' ) as $role ) {
			if ( empty( $out[ $role ] ) ) {
				$out[ $role ] = $colorful ? array_shift( $colorful ) : $primary;
			}
		}
		if ( empty( $out['text'] ) ) {
			$text        = $P::color( (string) ( $look['body_color'] ?? '' ) );
			$out['text'] = '' !== $text && $P::contrast( $text, '#FFFFFF' ) >= 4.5 ? $text : '#1F2933';
		}
		return array_intersect_key( array_merge( array_flip( $roles ), $out ), array_flip( $roles ) );
	}

	/** Sólo los papeles que de verdad son del sitio (sin llenar): los del kit; si no, variables, logo o páginas. */
	public static function own_brand( $look = null ) {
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

	/**
	 * ¿El kit o las páginas del sitio son del cliente? (contenido real, o colores o letras propios en su kit). Sólo
	 * entonces se conservan su fondo, su texto, sus títulos, sus enlaces y su ancho al publicar un diseño: un logo solo,
	 * o el kit inicial sin tocar, no bastan (queja del 2026-12-01).
	 */
	public static function own_design( $look = null ) {
		$look = is_array( $look ) ? $look : self::read();
		return ! empty( $look['real'] ) || ! empty( $look['kit_colors'] ) || ! empty( $look['kit_fonts'] );
	}

	/** ¿El sitio ya tiene diseño propio (colores, letra, logo o páginas hechas)? */
	public static function existing( $look = null ) {
		$look = is_array( $look ) ? $look : self::read();
		return (bool) ( ! empty( $look['real'] ) || self::own_brand( $look ) || self::fonts( $look ) || ! empty( $look['logo'] ) );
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
		$c     = self::own_brand( $look );
		if ( ! empty( $look['legacy'] ) ) {
			// Hoy el sitio muestra una paleta que no es la suya: no se dice «mantengo tus colores» de ésa.
			$c = array();
		}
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
			// Sitio dañado por la versión anterior: hoy muestra una paleta fija que no es la suya.
			'colores_de_antes' => ! empty( $look['legacy']['to'] ) ? self::brand_words( $look['legacy']['to'] ) : '',
		);
	}

	/* ------------------------------------------------------------------ */
	/* Modernizar sin reconstruir.                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Lo que modernize() cambiaría en los ajustes del kit: sólo lo que ESTÁ definido y se lee mal (letra en px menor a
	 * 16, interlineado menor a 1,4, botones con relleno en px menor a 10, piezas a menos de 8 px). Lo que no está
	 * definido (lo pone el tema) o está en rem/em no se toca. NUNCA un color, una letra ni un global (`__globals__`).
	 */
	public static function modern_patch( array $settings ) {
		$patch   = array();
		$globals = is_array( $settings['__globals__'] ?? null ) ? $settings['__globals__'] : array();
		// La letra del cuerpo: sólo si el grupo ya es propio («custom») y no viene de un global; encenderlo podría activar
		// una letra guardada que estaba apagada.
		$group = 'custom' === ( $settings['body_typography_typography'] ?? '' ) && empty( $globals['body_typography_typography'] );
		$size  = $settings['body_typography_font_size'] ?? null;
		if ( $group && is_array( $size ) && 'px' === ( $size['unit'] ?? '' ) && (float) ( $size['size'] ?? 0 ) > 0 && (float) $size['size'] < 16 && empty( $globals['body_typography_font_size'] ) ) {
			$patch['body_typography_font_size'] = array_merge( $size, array( 'size' => 17 ) );
		}
		$lh = $settings['body_typography_line_height'] ?? null;
		if ( $group && is_array( $lh ) && in_array( (string) ( $lh['unit'] ?? '' ), array( 'em', '' ), true ) && (float) ( $lh['size'] ?? 0 ) > 0 && (float) $lh['size'] < 1.4 && empty( $globals['body_typography_line_height'] ) ) {
			$patch['body_typography_line_height'] = array_merge( $lh, array( 'unit' => 'em', 'size' => 1.6 ) );
		}
		$pad = $settings['button_padding'] ?? null;
		if ( is_array( $pad ) && 'px' === ( $pad['unit'] ?? 'px' ) && '' !== (string) ( $pad['top'] ?? '' ) && (int) $pad['top'] < 10 && empty( $globals['button_padding'] ) ) {
			$patch['button_padding'] = array_merge( $pad, array( 'top' => '14', 'bottom' => '14', 'right' => (string) max( 28, (int) ( $pad['right'] ?? 0 ) ), 'left' => (string) max( 28, (int) ( $pad['left'] ?? 0 ) ), 'isLinked' => false ) );
		}
		$space = $settings['space_between_widgets'] ?? null;
		if ( is_array( $space ) && '' !== (string) ( $space['size'] ?? '' ) && (int) $space['size'] < 8 && empty( $globals['space_between_widgets'] ) ) {
			$patch['space_between_widgets'] = array_merge( $space, array( 'column' => '20', 'row' => '20', 'size' => 20 ) );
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
			$what[] = 'el relleno de los botones';
		}
		if ( isset( $patch['space_between_widgets'] ) || isset( $patch['body_typography_line_height'] ) ) {
			$what[] = 'espacios';
		}
		if ( isset( $patch['body_typography_font_size'] ) ) {
			$what[] = 'el tamaño del texto';
		}
		$improve = $what ? 'solo mejoro ' . ( count( $what ) > 1 ? implode( ', ', array_slice( $what, 0, -1 ) ) . ' y ' . end( $what ) : $what[0] ) . ' (nunca colores ni letras)' : 'no encontré nada que afinar: tu sitio ya se lee bien';
		$before  = ! empty( $look['legacy']['to'] ) ? '. Ojo: tus colores de hoy no son los que tenía tu sitio (' . self::brand_words( $look['legacy']['to'] ) . '); puedo volver a ellos aparte' : '';
		return ( '' !== $keeps ? $keeps . '; ' : '' ) . $improve . $before;
	}

	/** La huella de unos ajustes del kit (para saber si alguien los cambió después). */
	public static function fingerprint( $settings ) {
		return md5( serialize( is_array( $settings ) ? $settings : array() ) );
	}

	/** «Moderniza mi sitio»: afina el kit activo (con respaldo exacto). Nada de colores, letras, globales ni secciones. */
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
		$new = array_merge( $old, $patch );
		if ( ! Digitalisimo_AI_Site_Builder::kit_save( $kit, $new, true ) ) {
			return new WP_Error( 'digitalisimo_site_kit_save', 'No pude guardar los estilos de tu sitio; no cambió nada. Inténtalo de nuevo en un momento.', array( 'status' => 500 ) );
		}
		// La huella de lo que quedó guardado de verdad (el núcleo puede sanear valores al guardar).
		$saved = get_post_meta( $kit, '_elementor_page_settings', true );
		$saved = is_array( $saved ) ? $saved : $new;
		update_option( self::BACKUP, array( 'kit' => $kit, 'settings' => $old, 'patch' => array_intersect_key( $saved, $patch ), 'after' => self::fingerprint( $saved ), 'time' => time() ), false );
		Digitalisimo_AI_Site_Builder::flush_css();
		return array( 'done' => true, 'changed' => array_keys( $patch ), 'note' => 'Listo: ' . $words . '. Si no te gusta, puedo dejarlo exactamente como estaba.' );
	}

	/* ------------------------------------------------------------------ */
	/* Volver a los colores que tenía el sitio (sitios dañados).            */
	/* ------------------------------------------------------------------ */

	const BRAND_BACKUP = 'digitalisimo_ai_site_brand_restore';

	/**
	 * «Volver a los colores que tenía tu sitio»: el kit activo deja la paleta fija vieja y toma los colores del kit de
	 * antes. Guarda la copia exacta para deshacer sólo esto (undo_brand()), nunca «volver al diseño anterior» completo.
	 */
	public static function restore_brand() {
		$look = self::read( true );
		$to   = (array) ( $look['legacy']['to'] ?? array() );
		if ( ! $to ) {
			return new WP_Error( 'digitalisimo_site_brand_ok', 'Tu sitio ya tiene sus colores; no hay nada que reponer.', array( 'status' => 409 ) );
		}
		$kit     = (int) $look['kit'];
		$old     = get_post_meta( $kit, '_elementor_page_settings', true );
		$old     = is_array( $old ) ? $old : array();
		$profile = Digitalisimo_AI_Site_Profile::get();
		$r       = Digitalisimo_AI_Site_Builder::get();
		$from    = (array) ( $look['legacy']['from'] ?? array() );
		$marked  = self::marked( $kit );
		// Lo que las páginas y partes del asistente tienen escrito hoy (para repintar sus colores fijos y poder volver).
		$docs = array();
		foreach ( array_merge( array_values( (array) ( $r['pages'] ?? array() ) ), array( (int) ( $r['header'] ?? 0 ), (int) ( $r['footer'] ?? 0 ) ) ) as $id ) {
			if ( (int) $id && get_post( (int) $id ) ) {
				$docs[ (int) $id ] = array( 'data' => (string) get_post_meta( (int) $id, '_elementor_data', true ), 'clean' => Digitalisimo_AI_Site_Builder::rebuildable( (int) $id ) );
			}
		}
		if ( $kit === (int) ( $r['kit'] ?? 0 ) && ! empty( $r['pages'] ) ) {
			// El kit del asistente: se rehacen también sus colores derivados (fondo oscuro, botón, títulos…).
			$out = Digitalisimo_AI_Site_Builder::edit( array( 'action' => 'colors', 'colors' => $to ) );
		} else {
			$set = $old;
			foreach ( (array) ( $set['system_colors'] ?? array() ) as $i => $row ) {
				if ( is_array( $row ) && isset( $to[ $row['_id'] ?? '' ] ) ) {
					$set['system_colors'][ $i ]['color'] = $to[ $row['_id'] ];
				}
			}
			Digitalisimo_AI_Site_Profile::save( array( 'colors' => $to ) );
			$out = Digitalisimo_AI_Site_Builder::kit_save( $kit, $set, true ) ? array( 'done' => true ) : new WP_Error( 'digitalisimo_site_kit_save', 'No pude guardar los colores de tu sitio; no cambió nada.', array( 'status' => 500 ) );
			self::mark( $kit );
			Digitalisimo_AI_Site_Builder::flush_css();
		}
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		// Los colores que las páginas llevan escritos tal cual (degradados, superposiciones) pasan de la paleta vieja a la
		// repuesta, papel por papel: el kit y las páginas quedan coherentes.
		$after = self::repaint( array_keys( $docs ), $from, $to, $profile );
		foreach ( $docs as $id => $doc ) {
			if ( $doc['clean'] && ! Digitalisimo_AI_Site_Builder::rebuildable( $id ) ) {
				Digitalisimo_AI_Site_Builder::stamp( $id ); // Repintar no es un cambio a mano.
			}
		}
		$saved = get_post_meta( $kit, '_elementor_page_settings', true );
		update_option( self::BRAND_BACKUP, array( 'kit' => $kit, 'settings' => $old, 'marked' => $marked, 'profile' => (array) $profile['colors'], 'set' => array_intersect_key( is_array( $saved ) ? $saved : array(), array_flip( array( 'system_colors', 'custom_colors' ) ) ), 'after' => self::fingerprint( $saved ), 'docs' => $docs, 'docs_after' => $after, 'time' => time() ), false );
		$out['note'] = 'Listo: tu sitio volvió a sus colores (' . self::brand_words( $to ) . '). Si quieres, lo dejo exactamente como estaba antes.';
		return $out;
	}

	/**
	 * Cambia en los documentos los colores fijos (hex) de la paleta $from por los de $to, papel por papel (también los
	 * derivados: fondo oscuro, botón, títulos…). Devuelve la huella de cada documento después.
	 */
	public static function repaint( array $ids, array $from, array $to, array $profile ) {
		// Sólo los colores de la paleta de origen, papel por papel (primario, secundario, acento y texto), exactos: nunca
		// neutros ni derivados, que en una página editada a mano pueden ser de la persona (revisión del 2026-12-04).
		$map = array();
		$P   = 'Digitalisimo_AI_Site_Profile';
		foreach ( array( 'primary', 'secondary', 'accent', 'text' ) as $role ) {
			$hex = strtoupper( $P::color( $from[ $role ] ?? '' ) );
			$new = strtoupper( $P::color( $to[ $role ] ?? '' ) );
			if ( '' !== $hex && '' !== $new && $hex !== $new && ! isset( $map[ $hex ] ) && self::saturation( $hex ) >= 0.3 ) {
				$map[ $hex ] = $new;
			}
		}
		unset( $profile );
		$out = array();
		foreach ( $ids as $id ) {
			$data = (string) get_post_meta( (int) $id, '_elementor_data', true );
			$new  = $map ? preg_replace_callback(
				'/"(#[0-9A-Fa-f]{6})"/',
				function ( $m ) use ( $map ) {
					return isset( $map[ strtoupper( $m[1] ) ] ) ? '"' . $map[ strtoupper( $m[1] ) ] . '"' : $m[0];
				},
				$data
			) : $data;
			if ( $new !== $data ) {
				update_post_meta( (int) $id, '_elementor_data', wp_slash( $new ) );
			}
			$out[ (int) $id ] = md5( (string) get_post_meta( (int) $id, '_elementor_data', true ) );
		}
		return $out;
	}

	/** ¿Hay una reposición de colores que se pueda deshacer? (su hora, o 0). */
	public static function brand_undoable() {
		$b = get_option( self::BRAND_BACKUP, array() );
		return is_array( $b ) && ! empty( $b['kit'] ) && isset( $b['settings'] ) ? (int) ( $b['time'] ?? 0 ) : 0;
	}

	/**
	 * Deshace sólo la reposición de colores: el kit vuelve EXACTO a como estaba (y el perfil a sus colores de antes). Si
	 * alguien cambió el kit después, sólo vuelven sus listas de colores si siguen como las dejó la reposición.
	 */
	public static function undo_brand() {
		$b = get_option( self::BRAND_BACKUP, array() );
		if ( ! is_array( $b ) || empty( $b['kit'] ) || ! isset( $b['settings'] ) || ! get_post( (int) $b['kit'] ) ) {
			return new WP_Error( 'digitalisimo_site_no_brand', 'No hay una reposición de colores que se pueda deshacer.', array( 'status' => 409 ) );
		}
		$kit  = (int) $b['kit'];
		$now  = get_post_meta( $kit, '_elementor_page_settings', true );
		$now  = is_array( $now ) ? $now : array();
		$note = 'Listo: tu sitio volvió exactamente a los colores que tenía antes de reponerlos.';
		if ( self::fingerprint( $now ) !== (string) ( $b['after'] ?? '' ) ) {
			$target = $now;
			foreach ( array( 'system_colors', 'custom_colors' ) as $list ) {
				if ( isset( $b['set'][ $list ] ) && ( $now[ $list ] ?? null ) === $b['set'][ $list ] ) {
					$target[ $list ] = $b['settings'][ $list ] ?? array();
				}
			}
			$note = 'Listo: devolví los colores de antes de reponerlos. Lo que cambiaste después en tu sitio se queda como lo dejaste.';
		} else {
			$target = (array) $b['settings'];
		}
		if ( $target !== $now && ! Digitalisimo_AI_Site_Builder::kit_save( $kit, $target, true ) ) {
			return new WP_Error( 'digitalisimo_site_kit_save', 'No pude volver a los colores de antes; tu sitio quedó como estaba.', array( 'status' => 500 ) );
		}
		Digitalisimo_AI_Site_Profile::save( array( 'colors' => (array) ( $b['profile'] ?? array() ) ) );
		// Las páginas que nadie tocó después vuelven a lo que tenían escrito; las editadas después se quedan y se dicen.
		$kept_docs = array();
		foreach ( (array) ( $b['docs'] ?? array() ) as $id => $doc ) {
			if ( ! get_post( (int) $id ) ) {
				continue;
			}
			if ( md5( (string) get_post_meta( (int) $id, '_elementor_data', true ) ) === (string) ( $b['docs_after'][ $id ] ?? '' ) ) {
				update_post_meta( (int) $id, '_elementor_data', wp_slash( (string) $doc['data'] ) );
				if ( ! empty( $doc['clean'] ) ) {
					Digitalisimo_AI_Site_Builder::stamp( (int) $id );
				}
			} elseif ( (string) get_post_meta( (int) $id, '_elementor_data', true ) !== (string) $doc['data'] ) {
				$kept_docs[] = '«' . get_the_title( (int) $id ) . '»';
			}
		}
		if ( $kept_docs ) {
			$last = array_pop( $kept_docs );
			$list = $kept_docs ? implode( ', ', $kept_docs ) . ' y ' . $last : $last;
			$note = str_replace( 'volvió exactamente a los colores', 'volvió a los colores', $note ) . ' No regresé ' . $list . ' porque ' . ( $kept_docs ? 'las editaste' : 'la editaste' ) . ' después de reponer los colores; se ' . ( $kept_docs ? 'quedan como las dejaste.' : 'queda como la dejaste.' );
		}
		// Sin la marca que no tenía: la oferta de volver a sus colores puede aparecer otra vez.
		if ( empty( $b['marked'] ) ) {
			self::unmark( $kit );
		}
		delete_option( self::BRAND_BACKUP );
		Digitalisimo_AI_Site_Builder::flush_css();
		return array( 'done' => true, 'note' => $note );
	}

	/** ¿Hay una modernización que se pueda deshacer? (su hora, o 0). */
	public static function undoable() {
		$b = get_option( self::BACKUP, array() );
		return is_array( $b ) && ! empty( $b['kit'] ) && isset( $b['settings'] ) ? (int) ( $b['time'] ?? 0 ) : 0;
	}

	/** ¿El kit cambió después de modernizar? (entonces deshacer sólo repone lo que tocó la modernización). */
	public static function changed_since() {
		$b = get_option( self::BACKUP, array() );
		if ( ! is_array( $b ) || empty( $b['kit'] ) || empty( $b['after'] ) ) {
			return false;
		}
		return self::fingerprint( get_post_meta( (int) $b['kit'], '_elementor_page_settings', true ) ) !== $b['after'];
	}

	/**
	 * Deshace la última modernización. Si nadie tocó el kit después, vuelve EXACTO (byte por byte) a como estaba; si
	 * hubo cambios después, sólo repone lo que tocó la modernización y que sigue como ella lo dejó: lo demás se queda.
	 */
	public static function undo() {
		$b = get_option( self::BACKUP, array() );
		if ( ! is_array( $b ) || empty( $b['kit'] ) || ! isset( $b['settings'] ) || ! get_post( (int) $b['kit'] ) ) {
			return new WP_Error( 'digitalisimo_site_no_modern', 'No hay un cambio de estilos que se pueda deshacer.', array( 'status' => 409 ) );
		}
		$kit  = (int) $b['kit'];
		$now  = get_post_meta( $kit, '_elementor_page_settings', true );
		$now  = is_array( $now ) ? $now : array();
		$note = 'Listo: tu sitio volvió exactamente a sus estilos de antes (botones, espacios y tamaño del texto).';
		if ( ! empty( $b['after'] ) && self::fingerprint( $now ) !== $b['after'] ) {
			$new  = $now;
			$back = 0;
			foreach ( (array) ( $b['patch'] ?? array() ) as $key => $value ) {
				if ( array_key_exists( $key, $now ) && $now[ $key ] === $value ) {
					if ( array_key_exists( $key, (array) $b['settings'] ) ) {
						$new[ $key ] = $b['settings'][ $key ];
					} else {
						unset( $new[ $key ] );
					}
					++$back;
				}
			}
			$target = $new;
			$note   = $back ? 'Listo: devolví lo que yo había cambiado al modernizar. Lo que cambiaste después en tu sitio se queda como lo dejaste.' : 'No cambié nada: lo que yo había ajustado ya lo cambiaste tú después, y eso se queda como lo dejaste.';
		} else {
			$target = (array) $b['settings'];
		}
		if ( $target !== $now && ! Digitalisimo_AI_Site_Builder::kit_save( $kit, $target, true ) ) {
			return new WP_Error( 'digitalisimo_site_kit_save', 'No pude volver a los estilos de antes; tu sitio quedó como estaba. Inténtalo de nuevo en un momento.', array( 'status' => 500 ) );
		}
		delete_option( self::BACKUP );
		Digitalisimo_AI_Site_Builder::flush_css();
		return array( 'done' => true, 'note' => $note );
	}
}
