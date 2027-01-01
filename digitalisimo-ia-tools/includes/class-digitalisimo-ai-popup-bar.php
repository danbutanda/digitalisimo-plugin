<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-digitalisimo-ai-popup-marks.php';

/**
 * ¿Esa ventana sin cómo cerrarla es una barra de aviso baja? (docs/ASSISTANT.md, «Ventana sin cierre»). Es la única que se
 * admite así: pegada arriba o abajo, sin fondo oscuro y baja, con el sitio usable debajo. Es una lista de lo PERMITIDO: sólo
 * las piezas y los ajustes de aquí, cada uno con su medida; una pieza, un ajuste, una unidad o un código que no esté en la
 * lista, y no es una barra. El alto se suma pieza por pieza en cada tamaño de pantalla, del lado de la más angosta. No escribe
 * nada. Lo que no se puede saber desde aquí: el CSS propio del sitio o de su tema.
 */
final class Digitalisimo_AI_Popup_Bar {
	/** Lo más que puede medir, en px: en un celular de 667 px de alto es menos de la cuarta parte. */
	const MAX_HEIGHT = 160;
	/** Lo más que puede llevar de lado a lado en márgenes o rellenos, y una sombra. */
	const MAX_SIDE = 60;
	/** La pantalla más angosta en la que manda cada tamaño, y de cuál toma lo que no diga. */
	const SCREENS = array( 'widescreen' => array( 1600, '' ), '' => array( 1025, '' ), 'laptop' => array( 1025, '' ), 'tablet_extra' => array( 881, 'laptop' ), 'tablet' => array( 768, 'tablet_extra' ), 'mobile_extra' => array( 481, 'tablet' ), 'mobile' => array( 360, 'mobile_extra' ) );
	/** En qué pantallas (ancho y alto a la vista) se busca un lugar libre para tocar fuera: la más chica de cada tamaño y una grande. */
	const VIEWS = array( 'widescreen' => array( array( 1600, 800 ), array( 2400, 1300 ) ), '' => array( array( 1025, 600 ), array( 1920, 1000 ) ), 'laptop' => array( array( 1025, 600 ), array( 1366, 700 ) ), 'tablet_extra' => array( array( 881, 700 ), array( 1200, 900 ) ), 'tablet' => array( array( 768, 900 ), array( 1024, 1300 ) ), 'mobile_extra' => array( array( 481, 560 ), array( 880, 900 ) ), 'mobile' => array( array( 360, 560 ), array( 430, 800 ) ) );
	/** Lo que debe sobrar, en px, a lo ancho o a lo alto, para tocar fuera sin buscarle. */
	const ROOM = 80;
	/** Lo que mide la letra de cada etiqueta si nadie dice otra cosa. */
	const TAGS = array( 'h1' => 40, 'h2' => 32, 'h3' => 28, 'h4' => 24, 'h5' => 20, 'h6' => 18, 'div' => 18, 'span' => 18, 'p' => 18 );

	/* Los ajustes que se admiten, por su nombre sin el tamaño de pantalla. Unos no cambian el alto; los demás se miden. */
	const LOOK   = '/^(?:digitalisimo_figures|_title|_element_id|_element_cache|_id|html_tag|_?z_index|_?border_border|_?border_hover_border|_?border_radius(?:_hover)?|_?(?:hover_)?border_color|_?background_(?:hover_|overlay_|overlay_hover_)?(?:background|color(?:_b)?(?:_stop)?|gradient_(?:type|angle|position)|image|position|repeat|size|attachment|xpos|ypos|opacity|transition|bg_width|slideshow_gallery)|_?background_overlay_(?:background|color(?:_b)?(?:_stop)?|gradient_(?:type|angle|position)|opacity)|_?box_shadow(?:_hover)?_box_shadow_(?:type|position)|_animation(?:_delay)?|animation(?:_duration|_delay)?|hide_(?:desktop|widescreen|laptop|tablet_extra|tablet|mobile_extra|mobile)|_flex_align_self|_element_vertical_align|text_align|align|heading_color|color_text|color_link|color_link_hover|title(?:_hover)?_color(?:_transition_duration)?|text_color|link(?:_hover)?_color(?:_transition_duration)?|(?:button_)?(?:text|hover)_color|button_(?:text|background)_(?:hover_)?color|button_background_(?:hover_)?(?:background|color(?:_b)?(?:_stop)?|gradient_(?:type|angle|position))|button_hover_(?:border_color|transition_duration)|hover_animation|digits_color|label_color|primary_color|secondary_color|hover_primary_color|hover_secondary_color|color)$/';
	const LETTER = '/^(?:digits_|label_)?typography_(?:typography|font_family|font_weight|font_style|text_transform|text_decoration)$/';
	const SHADOW = '/^_?(?:button_)?box_shadow(?:_hover)?_box_shadow$/';
	/** Las de cada pieza, además de las de todas. */
	const OWN = array(
		'popup'        => array( 'post_title', 'post_status', 'template', 'width', 'height_type', 'height', 'vertical_position', 'horizontal_position', 'content_position', 'overlay', 'close_button', 'close_button_delay', 'close_button_position', 'close_button_vertical', 'close_button_horizontal', 'close_button_color', 'close_button_hover_color', 'icon_size', 'close_automatically', 'entrance_animation', 'exit_animation', 'entrance_animation_duration', 'prevent_close_on_background_click', 'prevent_close_on_esc_key', 'prevent_scroll', 'avoid_multiple_popups', 'a11y_navigation', 'open_selector', 'content_wrapper_html_tag', 'preview_type', 'preview_id', 'preview_search_term', 'assets_loading_hidden_control', 'overlay_background_background', 'overlay_background_color', 'digitalisimo_tb_priority', 'padding', 'margin', 'border_width' ),
		'container'    => array( 'container_type', 'content_width', 'width', 'boxed_width', 'min_height', 'flex_direction', 'flex__is_row', 'flex__is_column', 'flex_justify_content', 'flex_align_items', 'flex_align_content', 'flex_wrap', 'flex_gap', 'presetTitle', 'presetIcon', 'padding', 'margin', 'border_width' ),
		'section'      => array( 'layout', 'content_width', 'gap', 'height', 'custom_height', 'column_position', 'content_position', 'stretch_section', 'structure', 'reverse_order', 'padding', 'margin', 'border_width' ),
		'column'       => array( '_column_size', '_inline_size', 'content_position', 'space_between_widgets', 'padding', 'margin', 'border_width', 'screen_sm', 'screen_sm_width' ),
		'heading'      => array( 'title', 'link', 'size', 'header_size' ),
		'text-editor'  => array( 'editor', 'paragraph_spacing' ),
		'button'       => array( 'text', 'link', 'size', 'button_type', 'selected_icon', 'icon_align', 'icon_indent', 'button_css_id', 'content_align', 'text_padding', 'border_width' ),
		'icon'         => array( 'selected_icon', 'link', 'view', 'shape', 'size', 'icon_padding', 'rotate', 'border_width' ),
		'divider'      => array( 'style', 'look', 'weight', 'gap', 'width', 'separator_type', 'pattern_spacing_flag', 'pattern_round_flag' ),
		'countdown'    => array( 'countdown_type', 'due_date', 'evergreen_counter_hours', 'evergreen_counter_minutes', 'show_days', 'show_hours', 'show_minutes', 'show_seconds', 'show_labels', 'label_display', 'container_width', 'boxes_alignment', 'box_spacing', 'box_padding' ),
		'social-icons' => array( 'social_icon_list', 'shape', 'icon_color', 'icon_primary_color', 'icon_secondary_color', 'icon_size', 'icon_padding', 'icon_spacing', 'row_gap', 'border_width' ),
		'spacer'       => array( 'space' ),
		'link'         => array( 'template_id' ),
	);
	/** Y las de cualquier widget. */
	const WIDGET = array( '_margin', '_padding', '_border_width', '_element_width', '_position', '_flex_size' );

	/** Los ajustes en los que se escribe una letra: `<prefijo>typography_…`. */
	const FONTS = array( 'heading' => array( '' ), 'text-editor' => array( '' ), 'button' => array( '' ), 'countdown' => array( 'digits_', 'label_' ) );

	/** @var array|null Lo que dice el diseño general del sitio, en esta comprobación. */
	private static $kit = null;
	/** @var int[]|null La pantalla (ancho y alto) de room(): ahí lo que no se conoce no niega, sólo se cuenta en `$unknown`. */
	private static $view = null;
	private static $unknown = 0;
	/** @var array<string,int[]> Lo que no se supo medir: su firma (Digitalisimo_AI_Popup_Marks) => cuántas veces y cuántos signos de texto. */
	private static $marks = array();

	/**
	 * @param array $settings Los ajustes de la ventana.
	 * @param array $tree     Sus piezas (con las de sus plantillas enlazadas por leer).
	 * @param array|null $on  En qué tamaños de pantalla (las claves de SCREENS); null, en todos.
	 */
	public static function fits( array $settings, array $tree, $on = null ) {
		if ( 'yes' === (string) ( $settings['overlay'] ?? 'yes' ) || ! self::blank( $settings['prevent_scroll'] ?? '' ) || ! self::known( 'popup', $settings ) ) {
			return false;
		}
		self::read_kit();
		foreach ( null === $on ? array_keys( self::SCREENS ) : $on as $screen ) {
			if ( ! ( self::whole( $settings, $tree, $screen ) <= self::MAX_HEIGHT ) ) {
				return false;
			}
		}
		return true;
	}

	/** ¿Con esos ajustes no es ni más ancha ni más alta que con los de antes, en ninguna pantalla? Lo que no se sabe comparar, no. */
	public static function shrinks( array $now, array $next ) {
		try {
			foreach ( array_keys( self::VIEWS ) as $on ) {
				foreach ( self::views( $on ) as $view ) {
					self::$view = $view;
					$wide       = function ( array $set ) use ( $on, $view ) {
						return self::wide( $set, $on, $view );
					};
					$tall = function ( array $set ) use ( $on, $view ) {
						$type = self::at( $set, 'height_type', $on, 'auto' );
						return 'fit_to_screen' === $type ? $view[1] : ( 'custom' === $type ? self::px( self::at( $set, 'height', $on, array( 'unit' => 'px', 'size' => 380 ) ) ) : 'auto' );
					};
					list( $a, $b, $c, $d ) = array( min( $view[0], $wide( $now ) ), min( $view[0], $wide( $next ) ), $tall( $now ), $tall( $next ) );
					// De lo que mida su contenido a la pantalla entera o a un alto fijo no se sabe; al revés, sólo desde la pantalla entera.
					$tops = $c === $d || ( 'auto' === $d ? $c === $view[1] : ( 'auto' !== $c && min( $view[1], $d ) <= min( $view[1], $c ) ) );
					// Más angosta con el alto de su contenido puede crecer unos renglones: aun así es achicarla.
					if ( ( $a !== $b && ( ! is_finite( $b ) || $b <= 0 || $b > $a ) ) || ! $tops ) {
						return false;
					}
					foreach ( array( 'padding', 'margin', 'border_width' ) as $key ) {
						list( $was, $is ) = array( self::sides( $now, $key, $on ), self::sides( $next, $key, $on ) );
						if ( $was !== $is && ( ! is_finite( $is[0] + $is[1] ) || $is[0] > $was[0] || $is[1] > $was[1] ) ) {
							return false;
						}
					}
				}
			}
			return true;
		} finally {
			self::$view = null;
		}
	}

	/**
	 * Desde qué ancho manda ese tamaño en este sitio: si su celular termina antes (en 480 px, por ejemplo), la tableta empieza antes y
	 * lo de en medio también cuenta; si empieza después, lo de antes es de otro tamaño. Nunca más angosto que un celular chico.
	 */
	private static function from( $on ) {
		$own = 'mobile' === $on ? 0 : Digitalisimo_AI_Widget_Schema::screen_from( '' === $on ? 'desktop' : $on );
		return $own > 0 ? max( 360, $own ) : self::SCREENS[ $on ][0];
	}

	/** Las pantallas en las que se mide ese tamaño: las de VIEWS que de verdad le tocan en este sitio, y la más angosta. */
	private static function views( $on ) {
		$from = self::from( $on );
		$tall = self::VIEWS[ $on ][0][1];
		$more = array_filter( self::VIEWS[ $on ], function ( $view ) use ( $from ) { return $view[0] > $from; } );
		return array_merge( array( array( $from, $from < 768 ? 560 : $tall ) ), array_values( $more ) );
	}

	/** Los ajustes de una ventana que sólo la pintan (a ella, a lo de atrás o a su botón): no cambian cuánto mide. */
	const PAINT = '/^(?:overlay_background|background|close_button)_/';

	/** Los ajustes de una ventana que pueden cambiar cuánto mide. */
	private static function sized( array $settings ) {
		foreach ( array( '__globals__', '__dynamic__' ) as $group ) {
			if ( is_array( $settings[ $group ] ?? null ) ) {
				$settings[ $group ] = self::sized( $settings[ $group ] );
			}
		}
		return array_filter( $settings, function ( $key ) { return ! preg_match( self::PAINT, (string) $key ); }, ARRAY_FILTER_USE_KEY );
	}

	private static function read_kit() {
		$kit       = function_exists( 'get_option' ) ? (int) get_option( 'elementor_active_kit', 0 ) : 0;
		$kit       = $kit ? get_post_meta( $kit, '_elementor_page_settings', true ) : array();
		self::$kit = is_array( $kit ) ? $kit : array();
	}

	/**
	 * ¿Queda afuera de la ventana un lugar donde tocar para cerrarla, en ese tamaño de pantalla? `yes` si sobra espacio claro en
	 * cualquiera; `no` si no sobra en ninguna ni contando sólo lo que se sabe medir; `` si no se puede saber.
	 */
	public static function room( array $settings, array $tree, $on ) {
		$out = array();
		// Con su propio CSS, o con un ajuste que no se conoce, el ancho que dice puede no ser el que tiene.
		$sure = self::known( 'popup', self::sized( $settings ) ) && ! self::styled( $tree );
		foreach ( self::views( $on ) as $view ) {
			if ( self::beside( $settings, $on, $view ) ) {
				$out[] = $sure ? 'yes' : '';
				continue;
			}
			list( $high, $unknown ) = self::weigh( $settings, $tree, $on, $view );
			$out[] = $high > $view[1] - self::ROOM ? 'no' : ( $unknown ? '' : 'yes' );
		}
		return 1 === count( array_unique( $out ) ) ? $out[0] : '';
	}

	/** ¿Por el ancho que dice, sobra espacio a los lados en esa pantalla? */
	private static function beside( array $settings, $on, array $view ) {
		$had        = self::$view;
		self::$view = $view;
		$wide       = self::wide( $settings, $on, $view ) + self::sides( $settings, 'border_width', $on )[1];
		self::$view = $had;
		return $wide <= $view[0] - self::ROOM;
	}

	/** Lo ancho de su caja: lo que dice, o lo que piden sus rellenos si es más (con 170 px a cada lado mide 340 aunque diga 250). */
	private static function wide( array $settings, $on, array $view ) {
		$width = self::at( $settings, 'width', $on, array( 'unit' => 'px', 'size' => 640 ) );
		$wide  = is_array( $width ) && is_numeric( $width['size'] ?? '' ) ? ( in_array( $width['unit'] ?? '', array( 'vw', '%' ), true ) ? $view[0] * $width['size'] / 100 : self::px( $width ) ) : INF;
		return max( $wide, self::sides( $settings, 'padding', $on )[1] );
	}

	/**
	 * Cuánto ocupa en cada una de esas pantallas, para comparar antes y después: si sobra espacio a los lados, su alto (hasta donde
	 * llega la pantalla), cuántas cosas no se saben medir y cuáles son.
	 *
	 * @param string[] $on
	 * @return array<string,array[]>
	 */
	public static function gauge( array $settings, array $tree, array $on ) {
		$out = array();
		foreach ( $on as $screen ) {
			foreach ( self::views( $screen ) as $view ) {
				list( $high, $unknown ) = self::weigh( $settings, $tree, $screen, $view );
				$out[ $screen ][]       = array( self::beside( $settings, $screen, $view ), min( $high, $view[1] ), $unknown, self::$marks );
			}
		}
		return $out;
	}

	/** El alto de la ventana en esa pantalla contando lo que se sabe medir, y cuántas cosas suyas no se saben. @return array{0:float,1:int} */
	private static function weigh( array $settings, array $tree, $on, array $view ) {
		self::read_kit();
		self::$view    = $view;
		self::$marks   = array();
		$odd           = array_filter( self::sized( $settings ), function ( $value, $key ) { return ! self::known( 'popup', array( $key => $value ) ); }, ARRAY_FILTER_USE_BOTH );
		self::$unknown = $odd ? 1 : 0;
		if ( $odd ) {
			self::mark( 'popup', $odd );
		}
		try {
			$type = self::at( $settings, 'height_type', $on, 'auto' );
			if ( 'fit_to_screen' === $type ) {
				return array( $view[1], 0 );
			}
			if ( 'custom' === $type ) {
				// Con su propio alto, lo que no cabe se recorre por dentro: no la hace crecer.
				$high = self::px( self::at( $settings, 'height', $on, array( 'unit' => 'px', 'size' => 380 ) ) );
				if ( self::styled( $tree ) ) {
					self::mark_styles( $tree );
				}
				return array( is_finite( $high ) ? min( $high, $view[1] ) : 0, self::$unknown + ( self::styled( $tree ) ? 1 : 0 ) + ( is_finite( $high ) ? 0 : 1 ) );
			}
			$width = min( $view[0], self::wide( $settings, $on, $view ) );
			$pad   = self::sides( $settings, 'padding', $on );
			$high  = self::stack( $tree, $width - ( is_finite( $pad[1] ) ? $pad[1] : 0 ), $on, 0, 0 ) + ( is_finite( $pad[0] ) ? $pad[0] : 0 );
			if ( ! is_finite( $pad[0] + $pad[1] ) ) {
				self::mark( 'padding', array( self::at( $settings, 'padding', $on, array() ) ) );
			}
			return array( $high, self::$unknown + ( is_finite( $pad[0] ) ? 0 : 1 ) );
		} finally {
			self::$view = null;
		}
	}

	private static function mark( $kind, array $set ) {
		list( $sign, $chars ) = Digitalisimo_AI_Popup_Marks::of( $kind, $set );
		self::$marks[ $sign ] = array( ( self::$marks[ $sign ][0] ?? 0 ) + 1, ( self::$marks[ $sign ][1] ?? 0 ) + $chars );
	}

	/** Con su propio alto, de sus piezas sólo cuenta el CSS que traen. */
	private static function mark_styles( array $tree, $depth = 0 ) {
		foreach ( $depth > 32 ? array() : array_filter( $tree, 'is_array' ) as $el ) {
			$css = Digitalisimo_AI_Popup_Marks::styles( is_array( $el['settings'] ?? null ) ? $el['settings'] : array() );
			if ( '' !== $css ) {
				self::mark( 'css', array( 'css' => md5( $css ) ) );
			}
			self::mark_styles( (array) ( $el['elements'] ?? array() ), $depth + 1 );
			self::mark_styles( (array) Digitalisimo_AI_Popup_Rules::linked( $el ), $depth + 8 );
		}
	}

	/** ¿Alguna de sus piezas trae CSS propio? Desde adentro también se puede agrandar la ventana. */
	private static function styled( array $tree, $depth = 0 ) {
		foreach ( array_filter( $tree, 'is_array' ) as $el ) {
			$set = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
			if ( $depth > 32 || ! self::blank( $set['custom_css'] ?? '' ) || false !== stripos( (string) wp_json_encode( $set ), '<style' ) || self::styled( (array) ( $el['elements'] ?? array() ), $depth + 1 ) || self::styled( (array) Digitalisimo_AI_Popup_Rules::linked( $el ), $depth + 8 ) ) {
				return true;
			}
		}
		return false;
	}

	/** El alto de la ventana en ese tamaño de pantalla; INF si no se sabe o no va pegada a la orilla. */
	private static function whole( array $settings, array $tree, $on ) {
		$type = self::at( $settings, 'height_type', $on, 'auto' );
		if ( ! in_array( self::at( $settings, 'vertical_position', $on, 'center' ), array( 'top', 'bottom' ), true ) || ! in_array( $type, array( 'auto', 'custom' ), true ) ) {
			return INF;
		}
		$screen = self::from( $on );
		$width  = self::at( $settings, 'width', $on, array( 'unit' => 'px', 'size' => 640 ) );
		$unit   = is_array( $width ) ? (string) ( $width['unit'] ?? 'px' ) : '';
		$size   = is_array( $width ) && is_numeric( $width['size'] ?? '' ) ? (float) $width['size'] : 0;
		$width  = in_array( $unit, array( 'vw', '%' ), true ) ? $screen * min( 100, $size ) / 100 : ( 'px' === $unit ? min( $screen, $size ) : 0 );
		if ( $width < 300 ) {
			return INF; // Angosta, el texto se va para abajo.
		}
		$around = self::sides( $settings, 'padding', $on )[1] + self::sides( $settings, 'margin', $on )[1] + self::sides( $settings, 'border_width', $on )[1];
		$high   = self::sides( $settings, 'padding', $on )[0] + self::sides( $settings, 'margin', $on )[0] + self::sides( $settings, 'border_width', $on )[0];
		$fixed  = 'custom' === $type ? self::px( self::at( $settings, 'height', $on, array( 'unit' => 'px', 'size' => 380 ) ) ) : 0;
		return $high + max( $fixed, self::stack( $tree, $width - $around, $on, 0, 0 ) );
	}

	/** Las piezas una sobre otra, con su separación. */
	private static function stack( array $tree, $width, $on, $gap, $depth ) {
		$high = 0;
		foreach ( array_values( $tree ) as $i => $el ) {
			$high += is_array( $el ) ? self::piece( $el, $width, $on, $depth ) + ( $i ? $gap : 0 ) : INF;
			if ( ! ( $high <= self::most() ) ) {
				return INF;
			}
		}
		return $high;
	}

	/** De qué alto en adelante ya no importa cuánto. */
	private static function most() {
		return null === self::$view ? self::MAX_HEIGHT : 1e5;
	}

	private static function piece( array $el, $width, $on, $depth ) {
		if ( ! Digitalisimo_AI_Popup_Rules::shown( $el, $on ) ) {
			return 0;
		}
		if ( null === self::$view || $depth > 12 ) {
			return null === self::$view ? self::measured( $el, $width, $on, $depth ) : 0;
		}
		$set  = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
		$had  = self::$marks;
		$high = self::measured( $el, $width, $on, $depth );
		if ( $high <= self::most() ) {
			return $high;
		}
		// No se sabe cuánto mide: por lo menos, lo de su pieza más alta y sus propios márgenes. Y se anota qué es.
		$high        = 0;
		self::$marks = $had;
		$own         = self::outer( $set, 'widget' === ( $el['elType'] ?? '' ) ? '_' : '', $on )[0];
		$odd         = is_finite( $own ) ? array_filter( $set, function ( $key ) { return ! preg_match( '/^_?(?:margin|padding|border_width)(?:_|$)/', (string) $key ); }, ARRAY_FILTER_USE_KEY ) : $set;
		self::mark( (string) ( $el['widgetType'] ?? ( $el['elType'] ?? '' ) ), $odd + ( self::blank( $el['styles'] ?? '' ) ? array() : array( 'styles' => $el['styles'] ) ) );
		foreach ( array_filter( (array) ( $el['elements'] ?? array() ), 'is_array' ) as $kid ) {
			$high = max( $high, self::piece( $kid, $width, $on, $depth + 1 ) );
		}
		++self::$unknown;
		return 'absolute' === ( $set['position'] ?? '' ) || 'fixed' === ( $set['position'] ?? '' ) ? 0 : $high + ( is_finite( $own ) ? $own : 0 );
	}

	private static function measured( array $el, $width, $on, $depth ) {
		$set  = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
		$kids = is_array( $el['elements'] ?? null ) ? $el['elements'] : array();
		$type = (string) ( $el['widgetType'] ?? '' );
		$type = '' !== $type ? (string) preg_replace( '/^digitalisimo-(?=heading$|text-editor$|button$|icon$|divider$|spacer$|countdown$|social-icons$|template$|global$)/', '', $type ) : (string) ( $el['elType'] ?? 'container' );
		// Las del editor nuevo llevan su estilo aparte (`styles`, clases del sitio): no se sabe cuánto miden.
		if ( $depth > 6 || ! ( $width >= 60 ) || ! self::blank( $el['styles'] ?? '' ) ) {
			return INF;
		}
		if ( 'template' === $type || 'global' === $type ) {
			$linked = Digitalisimo_AI_Popup_Rules::linked( $el );
			return null === $linked || ! self::known( 'link', $set ) ? INF : self::outer( $set, '_', $on )[0] + self::stack( $linked, $width - self::outer( $set, '_', $on )[1], $on, 20, $depth + 1 );
		}
		if ( ! isset( self::OWN[ $type ] ) || 'popup' === $type || 'link' === $type || ! self::known( $type, $set ) ) {
			return INF;
		}
		if ( in_array( $type, array( 'container', 'section', 'column' ), true ) ) {
			return self::box( $type, $set, $kids, $width, $on, $depth );
		}
		list( $high, $side ) = self::outer( $set, '_', $on );
		return $kids ? INF : $high + self::widget( $type, $set, $width - $side, $on );
	}

	/** Un contenedor (o una sección con sus columnas): lo de dentro, uno sobre otro o de lado a lado, y lo suyo. */
	private static function box( $type, array $set, array $kids, $width, $on, $depth ) {
		list( $high, $side ) = self::outer( $set, '', $on, 'section' === $type ? 0 : max( 10, self::kit_px( 'container_padding' ) / 2 ) );
		$gap = max( 20, self::kit_px( 'space_between_widgets' ) );
		$row = false;
		$min = 0;
		if ( 'container' === $type ) {
			if ( ! in_array( (string) ( $set['container_type'] ?? 'flex' ), array( '', 'flex' ), true ) ) {
				return INF;
			}
			$own = self::at( $set, 'flex_gap', $on, null );
			if ( is_array( $own ) ) {
				$gap = max( self::px( array( 'size' => $own['row'] ?? ( $own['size'] ?? 0 ) ) + $own ), self::px( array( 'size' => $own['column'] ?? ( $own['size'] ?? 0 ) ) + $own ) );
			}
			$min   = self::px( self::at( $set, 'min_height', $on, 0 ) );
			$row   = 0 === strpos( (string) self::at( $set, 'flex_direction', $on, 'column' ), 'row' );
			// El ancho de computadora no llega al celular: ahí un contenedor ocupa toda la fila si no dice otro.
			$width = self::narrow( $width, 'mobile' === $on ? ( self::blank( $set['width_mobile'] ?? '' ) ? null : $set['width_mobile'] ) : self::at( $set, 'width', $on, null ) );
			$width = 'full' === ( $set['content_width'] ?? '' ) ? $width : min( $width, self::narrow( $width, self::at( $set, 'boxed_width', $on, null ) ) );
			// En celular los de una fila bajan al siguiente renglón, salvo que se diga que no.
			$wraps = false !== strpos( (string) self::at( $set, 'flex_wrap', $on, self::SCREENS[ $on ][0] < 768 ? 'wrap' : 'nowrap' ), 'nowrap' ) ? false : true;
			if ( $row && $kids ) {
				$inner = $width - $side;
				$share = ( $inner - 10 * ( count( $kids ) - 1 ) - ( $gap > 10 ? ( min( 200, $gap ) - 10 ) * ( count( $kids ) - 1 ) : 0 ) ) / count( $kids );
				if ( $wraps ) {
					return $high + max( $min, self::stack( $kids, $inner, $on, $gap, $depth + 1 ) );
				}
				$in = 0;
				foreach ( $kids as $kid ) {
					// Un contenedor con su propio ancho lo toma de la fila entera; lo demás se la reparte.
					$own = is_array( $kid ) && ! isset( $kid['widgetType'] ) && null !== self::at( (array) ( $kid['settings'] ?? array() ), 'width', $on, null );
					$one = is_array( $kid ) ? self::piece( $kid, $own ? $inner : $share, $on, $depth + 1 ) : INF;
					if ( ! ( $one <= self::most() ) ) {
						return INF;
					}
					$in = max( $in, $one );
				}
				return $high + max( $min, $in );
			}
		} elseif ( 'section' === $type ) {
			$tall = (string) ( $set['height'] ?? 'default' );
			if ( ! in_array( $tall, array( '', 'default', 'min-height' ), true ) || ! in_array( (string) ( $set['gap'] ?? 'default' ), array( '', 'default', 'no', 'narrow', 'extended', 'wide', 'wider' ), true ) ) {
				return INF;
			}
			$min  = 'min-height' === $tall ? self::px( self::at( $set, 'custom_height', $on, array( 'unit' => 'px', 'size' => 400 ) ) ) : 0;
			$high += 2 * max( 0, array( 'extended' => 15, 'wide' => 20, 'wider' => 30 )[ $set['gap'] ?? '' ] ?? 10 ) - 20;
			if ( self::SCREENS[ $on ][0] >= 768 && count( $kids ) > 1 ) {
				$in = array();
				foreach ( $kids as $kid ) {
					$part = is_array( $kid ) ? self::at( (array) ( $kid['settings'] ?? array() ), '_inline_size', $on, $kid['settings']['_column_size'] ?? 100 / count( $kids ) ) : 0;
					$in[] = is_array( $kid ) ? self::piece( $kid, ( $width - $side ) * min( 100, is_numeric( $part ) ? (float) $part : 0 ) / 100, $on, $depth + 1 ) : INF;
				}
				return array_filter( $in, function ( $one ) { return ! ( $one <= self::most() ); } ) ? INF : $high + max( $min, max( $in ) );
			}
			$gap = 0;
		} else {
			$own = self::at( $set, 'space_between_widgets', $on, null );
			$gap = null === $own ? $gap : ( is_numeric( $own ) && $own >= 0 ? (float) $own : INF );
			// En celular, la columna ocupa todo el ancho si nadie dijo otra cosa ahí.
			$width = self::SCREENS[ $on ][0] < 768 && is_numeric( $set['_inline_size_mobile'] ?? '' ) ? $width * min( 100, (float) $set['_inline_size_mobile'] ) / 100 : $width;
		}
		return $high + max( $min, self::stack( $kids, $width - $side, $on, $gap, $depth + 1 ) );
	}

	/** El alto de una pieza suelta. */
	private static function widget( $type, array $set, $width, $on ) {
		$measure = function ( $key, $default ) use ( $set, $on ) { return self::px( self::at( $set, $key, $on, $default ) ); };
		switch ( $type ) {
			case 'heading':
				$tag = (string) ( $set['header_size'] ?? 'h2' );
				if ( ! isset( self::TAGS[ '' === $tag ? 'h2' : $tag ] ) || ! in_array( (string) ( $set['size'] ?? '' ), array( '', 'default', 'small', 'medium' ), true ) ) {
					return INF;
				}
				$tag  = '' === $tag ? 'h2' : $tag;
				$size = max( self::TAGS[ $tag ], self::kit_px( $tag . '_typography_font_size' ), self::kit_font( 'primary' ) );
				return self::text( $set['title'] ?? 'Add Your Heading Text Here', self::font( $set, '', $on, $size, 1.2 ), $width );
			case 'text-editor':
				$font = self::font( $set, '', $on, max( 16, self::kit_px( 'body_typography_font_size' ), self::kit_font( 'text' ) ), 1.6 );
				return self::text( $set['editor'] ?? str_repeat( 'x', 200 ), $font, $width, max( $font[0], $measure( 'paragraph_spacing', 0 ) ) );
			case 'button':
				$kinds = array( '' => array( 15, 12, 24 ), 'xs' => array( 13, 10, 20 ), 'sm' => array( 15, 12, 24 ), 'md' => array( 16, 15, 30 ) );
				if ( ! isset( $kinds[ (string) ( $set['size'] ?? '' ) ] ) || ! self::is_icon( $set['selected_icon'] ?? null ) ) {
					return INF;
				}
				list( $size, $high, $side ) = $kinds[ (string) ( $set['size'] ?? '' ) ];
				$font = self::font( $set, '', $on, max( $size, self::kit_px( 'button_typography_font_size' ), self::kit_font( 'accent' ) ), 1.2 );
				$pad  = self::sides( $set, 'text_padding', $on, array( max( 2 * $high, self::kit_px( 'button_padding' ) ), max( 2 * $side, self::kit_px( 'button_padding' ) ) ), $font[0] );
				$edge = self::sides( $set, 'border_width', $on );
				$icon = self::blank( $set['selected_icon'] ?? '' ) ? 0 : $font[0] * 1.3 + $measure( 'icon_indent', 5 );
				return $pad[0] + $edge[0] + self::text( $set['text'] ?? 'Click here', $font, $width - $pad[1] - $edge[1] - $icon );
			case 'icon':
				$size = $measure( 'size', 50 );
				$pad  = in_array( (string) ( $set['view'] ?? 'default' ), array( '', 'default' ), true ) ? 0 : $measure( 'icon_padding', $size / 2 );
				return self::is_icon( $set['selected_icon'] ?? null ) ? $size * 1.42 + 2 * $pad + self::sides( $set, 'border_width', $on )[0] : INF; // Girado, mide su diagonal.
			case 'spacer':
				// En una barra no va; en una ventana, lo que mida.
				return null === self::$view ? INF : $measure( 'space', 50 );
			case 'divider':
				$plain = in_array( (string) ( $set['look'] ?? 'line' ), array( '', 'line' ), true ) && in_array( (string) ( $set['style'] ?? 'solid' ), array( '', 'solid', 'double', 'dotted', 'dashed' ), true );
				return $plain ? 2 * $measure( 'gap', 15 ) + $measure( 'weight', 1 ) : INF;
			case 'countdown':
				if ( ! in_array( (string) ( $set['label_display'] ?? 'block' ), array( '', 'block' ), true ) ) {
					return INF;
				}
				$digits = self::font( $set, 'digits_', $on, max( 69, self::kit_font( 'primary' ) ), 1 );
				$label  = self::font( $set, 'label_', $on, max( 19, self::kit_font( 'text' ) ), 1 );
				return self::sides( $set, 'box_padding', $on, array( 40, 0 ) )[0] + $digits[1] + $label[1];
			case 'social-icons':
				$list = is_array( $set['social_icon_list'] ?? null ) ? count( $set['social_icon_list'] ) : 3;
				$size = $measure( 'icon_size', 25 );
				$one  = $size + 2 * self::px( self::at( $set, 'icon_padding', $on, array( 'unit' => 'em', 'size' => 0.5 ) ), $size ) + self::sides( $set, 'border_width', $on )[0];
				$fit  = $one > 0 && $one <= self::MAX_HEIGHT ? max( 1, floor( $width / ( $one + $measure( 'icon_spacing', 5 ) ) ) ) : 0;
				return $fit ? ceil( $list / $fit ) * ( $one + $measure( 'row_gap', 0 ) ) : INF;
		}
		return INF;
	}

	/* ------------------------------------------------------------------ */
	/* Medir.                                                               */
	/* ------------------------------------------------------------------ */

	/** ¿Todos esos ajustes están en la lista? Uno vacío no cuenta. */
	private static function known( $type, array $set ) {
		$own = array_merge( self::OWN[ $type ], isset( self::FONTS[ $type ] ) || in_array( $type, array( 'icon', 'divider', 'social-icons', 'spacer', 'link' ), true ) ? self::WIDGET : array() );
		foreach ( $set as $key => $value ) {
			$key = (string) $key;
			if ( self::blank( $value ) ) {
				continue; // `digitalisimo_figures` se guarda sola en cada pieza nueva y no pinta nada sin `digitalisimo_figures_enable`, que no está en la lista.
			}
			if ( '__globals__' === $key ) {
				// Un color del sitio no cambia el alto; una letra del sitio, sí, y no se sabe cuánto.
				if ( ! is_array( $value ) || array_filter( $value, function ( $v, $k ) { return ! self::blank( $v ) && ! preg_match( '/color(_b)?(_(?:' . implode( '|', array_filter( array_keys( self::SCREENS ) ) ) . '))?$/', (string) $k ); }, ARRAY_FILTER_USE_BOTH ) ) {
					return false;
				}
				continue;
			}
			if ( '__dynamic__' === $key ) {
				if ( ! is_array( $value ) || array_filter( $value, function ( $v, $k ) { return ! self::blank( $v ) && 'link' !== $k; }, ARRAY_FILTER_USE_BOTH ) ) {
					return false;
				}
				continue;
			}
			$name = (string) preg_replace( '/_(?:' . implode( '|', array_filter( array_keys( self::SCREENS ) ) ) . ')$/', '', $key );
			if ( preg_match( self::SHADOW, $name ) ) {
				foreach ( (array) $value as $part => $n ) {
					if ( 'color' !== $part && 'position' !== $part && ! self::blank( $n ) && ( ! is_numeric( $n ) || abs( (float) $n ) > self::MAX_SIDE ) ) {
						return false;
					}
				}
				continue;
			}
			if ( preg_match( '/background$/', $name ) && ! in_array( $value, array( 'classic', 'gradient' ), true ) || '_position' === $name && 'relative' !== $value || '_element_width' === $name && ! in_array( $value, array( 'auto', 'inherit' ), true ) || '_flex_size' === $name && ! in_array( $value, array( 'none', 'grow' ), true ) ) {
				return false;
			}
			$type_of = isset( self::FONTS[ $type ] ) ? implode( '|', array_filter( self::FONTS[ $type ] ) ) : '-';
			$typed   = isset( self::FONTS[ $type ] ) && preg_match( '/^(' . $type_of . ')typography_(?:font_size|line_height|letter_spacing|word_spacing)$/', $name );
			if ( ! $typed && ! in_array( $name, $own, true ) && ! in_array( $key, $own, true ) && ! preg_match( self::LOOK, $name ) && ! preg_match( self::LOOK, $key ) && ! ( isset( self::FONTS[ $type ] ) && preg_match( self::LETTER, $name ) ) ) {
				return false;
			}
		}
		return true;
	}

	/** Sin nada puesto: vacío, o un grupo cuyos valores lo están (su unidad y su candado no son un valor). */
	private static function blank( $value ) {
		if ( is_array( $value ) ) {
			foreach ( array_diff_key( $value, array( 'unit' => 1, 'isLinked' => 1, 'sizes' => 1, 'library' => 1 ) ) as $one ) {
				if ( ! self::blank( $one ) ) {
					return false;
				}
			}
			return true;
		}
		return null === $value || '' === $value || false === $value;
	}

	/** Un ajuste en ese tamaño de pantalla: el suyo o el del tamaño del que lo toma. */
	private static function at( array $set, $key, $on, $default ) {
		for ( $i = 0; $i < 7; $i++ ) {
			$value = $set[ $key . ( '' === $on ? '' : '_' . $on ) ] ?? null;
			if ( ! self::blank( $value ) ) {
				return $value;
			}
			if ( '' === $on ) {
				break;
			}
			$on = self::SCREENS[ $on ][1];
		}
		return $default;
	}

	/** Una medida en px, o INF si no se puede saber (vh, a la medida, negativa…). */
	private static function px( $value, $em = 16 ) {
		$unit = 'px';
		if ( is_array( $value ) ) {
			$unit  = (string) ( $value['unit'] ?? 'px' );
			$value = self::blank( $value['size'] ?? '' ) ? 0 : $value['size'];
			// «clamp( mínimo, …, máximo )»: su máximo.
			if ( 'custom' === $unit && is_string( $value ) && preg_match( '/^\s*clamp\([^,()]+,[^,]+,\s*([\d.]+)(px|r?em)\s*\)\s*$/i', $value, $m ) ) {
				list( , $value, $unit ) = $m;
			}
		}
		$each = array( '' => 1, 'px' => 1, 'em' => $em, 'rem' => 16 );
		if ( null !== self::$view ) {
			$each += array( 'vh' => self::$view[1] / 100, 'vw' => self::$view[0] / 100 );
		}
		return ! is_numeric( $value ) || $value < 0 ? INF : ( 0.0 === (float) $value ? 0 : ( isset( $each[ $unit ] ) ? (float) $value * $each[ $unit ] : INF ) );
	}

	/** Un grupo de cuatro lados: lo que suma a lo alto y a lo ancho. @return float[] */
	private static function sides( array $set, $key, $on, array $default = array( 0, 0 ), $em = 16 ) {
		$value = self::at( $set, $key, $on, null );
		if ( null === $value ) {
			return $default;
		}
		$one = function ( $side ) use ( $value, $em ) { return is_array( $value ) ? self::px( array( 'unit' => $value['unit'] ?? 'px', 'size' => $value[ $side ] ?? '' ), $em ) : INF; };
		$out = array( $one( 'top' ) + $one( 'bottom' ), $one( 'left' ) + $one( 'right' ) );
		return $out[1] > 2 * self::MAX_SIDE && null === self::$view ? array( INF, 0 ) : $out;
	}

	/** Margen, relleno y borde de una pieza: a lo alto y a lo ancho. */
	private static function outer( array $set, $prefix, $on, $pad = 0 ) {
		$a = self::sides( $set, $prefix . 'margin', $on );
		$b = self::sides( $set, $prefix . 'padding', $on, array( 2 * $pad, 2 * $pad ) );
		$c = self::sides( $set, $prefix . 'border_width', $on );
		return array( $a[0] + $b[0] + $c[0], $a[1] + $b[1] + $c[1] );
	}

	/** El ancho que deja un ajuste de ancho; 0 si no se sabe. */
	private static function narrow( $width, $value ) {
		if ( null === $value ) {
			return $width;
		}
		$unit = is_array( $value ) ? (string) ( $value['unit'] ?? '%' ) : '';
		$size = is_array( $value ) && is_numeric( $value['size'] ?? '' ) ? (float) $value['size'] : 0;
		return in_array( $unit, array( '%', 'vw' ), true ) ? $width * min( 100, $size ) / 100 : ( 'px' === $unit ? min( $width, $size ) : 0 );
	}

	/** La letra de una pieza: su tamaño, el alto de un renglón y lo que ocupa cada signo, en px. */
	private static function font( array $set, $prefix, $on, $size, $line ) {
		$own  = self::at( $set, $prefix . 'typography_font_size', $on, null );
		$own  = null === $own ? null : self::px( $own );
		$size = null === $own ? $size : ( 'custom' === ( $set[ $prefix . 'typography_typography' ] ?? '' ) ? $own : max( $own, $size ) );
		$tall = self::at( $set, $prefix . 'typography_line_height', $on, null );
		if ( null === $tall ) {
			$line = $size * $line;
		} else {
			$line = is_array( $tall ) && in_array( (string) ( $tall['unit'] ?? 'px' ), array( '', 'em' ), true ) ? self::px( $tall, $size ) : self::px( $tall );
		}
		$apart = self::px( self::at( $set, $prefix . 'typography_letter_spacing', $on, 0 ), $size ) + self::px( self::at( $set, $prefix . 'typography_word_spacing', $on, 0 ), $size ) / 4;
		return array( $size, $line, $size * ( 'uppercase' === ( $set[ $prefix . 'typography_text_transform' ] ?? '' ) ? 0.75 : 0.6 ) + $apart );
	}

	/** Lo que ocupa un texto en ese ancho; INF si lleva algo que no es texto (etiquetas, estilos, códigos cortos, un enlace suelto). */
	private static function text( $html, array $font, $width, $apart = 0 ) {
		if ( ! is_string( $html ) || ! ( $width >= 60 ) || ! is_finite( $font[1] ) || ! is_finite( $font[2] ) ) {
			return INF;
		}
		$safe = 'style\s*=\s*"(?:\s*(?:text-align|color|background-color|font-weight|font-style|text-decoration)\s*:[#\w(),.%\s-]*;?)*"';
		$left = (string) preg_replace( '~<(?:/?(?:p|br|strong|b|em|i|u|s)|/?span|/?a|(?:p|span|strong|em)\s+' . $safe . '|a(?:\s+(?:(?:href|target|rel|title|aria-label)\s*=\s*"[^"<>]*"|' . $safe . '))+)\s*/?>~i', '', $html );
		if ( false !== strpos( $left, '<' ) || preg_match( '#\[|https?:#i', html_entity_decode( $left, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) {
			return INF;
		}
		$parts = preg_split( '#<br\s*/?>|</p>|\r\n|\n|\r#i', trim( (string) preg_replace( '#(?:\s|<br\s*/?>|</p>)+$#i', '', $html ) ) );
		$high  = 0;
		foreach ( $parts as $part ) {
			$part = trim( html_entity_decode( (string) preg_replace( '/<[^>]*>/', '', $part ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			$long = ( function_exists( 'mb_strwidth' ) ? mb_strwidth( $part, 'UTF-8' ) : strlen( $part ) ) * $font[2];
			// Los renglones no se llenan: una palabra que no cabe baja entera.
			$high += $font[1] * ( $long <= $width ? 1 : ceil( $long / ( $width * 0.85 ) ) ) + $apart;
		}
		return $high;
	}

	/** Un ícono que mide lo que su letra: de una biblioteca, o un SVG subido. */
	private static function is_icon( $icon ) {
		return self::blank( $icon ) || ( is_array( $icon ) && ( is_string( $icon['value'] ?? null ) || 'svg' === ( $icon['library'] ?? '' ) ) );
	}

	/** Lo más grande que dice de eso el diseño general del sitio, en cualquier pantalla. 0 si no dice nada; INF si no se sabe. */
	private static function kit_px( $key ) {
		$out = 0;
		foreach ( array_keys( self::SCREENS ) as $on ) {
			$value = self::$kit[ $key . ( '' === $on ? '' : '_' . $on ) ] ?? null;
			if ( self::blank( $value ) ) {
				continue;
			}
			if ( is_array( $value ) && ! isset( $value['size'] ) ) {
				$value += array( 'top' => 0, 'bottom' => 0, 'row' => 0, 'column' => 0 );
				$unit   = array( 'unit' => $value['unit'] ?? 'px' );
				$out    = max( $out, self::px( array( 'size' => $value['top'] ) + $unit ) + self::px( array( 'size' => $value['bottom'] ) + $unit ), self::px( array( 'size' => $value['row'] ) + $unit ), self::px( array( 'size' => $value['column'] ) + $unit ) );
			} else {
				$out = max( $out, self::px( $value ) );
			}
		}
		return $out;
	}

	/** El tamaño de una de las cuatro letras del sitio. */
	private static function kit_font( $id ) {
		$out = 0;
		foreach ( is_array( self::$kit['system_typography'] ?? null ) ? self::$kit['system_typography'] : array() as $row ) {
			if ( is_array( $row ) && $id === ( $row['_id'] ?? '' ) ) {
				foreach ( $row as $key => $value ) {
					$out = 0 === strpos( (string) $key, 'typography_font_size' ) && ! self::blank( $value ) ? max( $out, self::px( $value ) ) : $out;
				}
			}
		}
		return $out;
	}
}
