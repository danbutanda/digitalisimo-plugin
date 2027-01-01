<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-digitalisimo-ai-widget-schema.php';

/**
 * Lo que no se sabe medir de una ventana (una foto, un HTML, su propio CSS), resumido para saber si cambió: una firma de lo que
 * puede cambiar su tamaño y, aparte, cuánto texto lleva. Cambiar un color, un enlace, un margen chico o unas palabras da la misma
 * firma; otra foto, otra medida u otra estructura, no. Ver Digitalisimo_AI_Popup_Rules::grew(). No mide ni escribe nada.
 */
final class Digitalisimo_AI_Popup_Marks {
	/** Un margen o un relleno que no cambia si la ventana cabe, en px. */
	const SMALL = 20;
	/** Ajustes que no cambian cuánto mide una pieza. */
	const PAINT = '/color|opacity|shadow|radius|transition|animation|css_filters|text_align|font_(?:family|weight|style)|text_decoration|(?:^|_)link$|^(?:align|_id|id|alt|source|label|aria_label|html_tag|_title|close_button.*|overlay_background.*|background_(?!size).*)$/i';
	/** Ni los de lo que hace un formulario o un enlace. */
	const DOES  = '/^(?:email_(?:to|to_cc|to_bcc|from|from_name|reply_to|subject|content|content_type)(?:_2)?|redirect_to|submit_actions|form_name|required|link_to)$/';
	/** Las clases pueden traer cualquier medida de una hoja de estilos: cuentan completas. */
	const CLASSES = '/^_?(?:css_)?classes$/';
	/** Campos que se pintan como texto, además de Digitalisimo_AI_Widget_Schema::PAINTED. Lo que no esté aquí puede ser una medida. */
	const TEXTS = '/^(?:editor|html|paragraph|excerpt|field_(?:label|html|value)|label|placeholder|(?:next|step_next|step_previous|password|hotspot|chat_aria|contact_aria)_label|(?:user|password)_placeholder|acceptance_text|(?:success|error|server|invalid|required_field|coupon_success|no_headings|nothing_found|load_more_no_posts|load_more_no_posts_custom)_message|message_after_expire|message_bubble_(?:body|name)|blockquote_content|author_name|hotspot_tooltip_content|inner_tab_(?:title|content)_[12]|(?:cta|read_more|icon|submit_button|send_button|coupon_button|cta_section_button|tweet_button|cta_link|contact_cta|rotating)_text|rotating_text|custom_text|contact_(?:title|description|tooltip)|top_bar_(?:title|subtitle)|event_(?:title|description|location)|product_name|playlist_title)$/';
	/** Y lo mismo en CSS. */
	const CSS   = '/^(?:-webkit-|-moz-)?(?:[\w-]*color|background(?!-size)[\w-]*|opacity|(?:box|text)-shadow|text-(?:align|decoration)[\w-]*|font-(?:weight|style|family)|cursor|transition[\w-]*|border(?:-[a-z]+)*-radius|outline[\w-]*|fill|stroke|filter|z-index|user-select|pointer-events)$/i';
	const SPACE = '/margin|padding|(?:^|[-_])gap|spacing|indent|border/i';
	/** Etiquetas que sólo llevan texto, y cuántos signos valen: lo que bajan. */
	const PLAIN = array( 'a' => 0, 'b' => 0, 'strong' => 0, 'i' => 0, 'em' => 0, 'u' => 0, 's' => 0, 'span' => 0, 'small' => 0, 'mark' => 0, 'p' => 40, 'br' => 40, 'div' => 40, 'li' => 40, 'ul' => 20, 'ol' => 20, 'blockquote' => 40, 'h1' => 60, 'h2' => 60, 'h3' => 60, 'h4' => 60, 'h5' => 60, 'h6' => 60 );

	/** @var int Los signos de texto de lo que se está leyendo. */
	private static $chars = 0;

	/**
	 * @param string $kind Qué es (su tipo de pieza).
	 * @param array  $set  Sus ajustes.
	 * @return array{0:string,1:int} La firma y los signos de texto.
	 */
	public static function of( $kind, array $set ) {
		self::$chars = 0;
		$sign        = md5( (string) wp_json_encode( array( (string) $kind, self::walk( $set, '', 0 ) ) ) );
		return array( $sign, self::$chars );
	}

	/** El CSS que lleva una pieza en cualquiera de sus ajustes: el suyo y el de un `<style>`. '' si nada que cambie una medida. */
	public static function styles( array $set ) {
		$out = '';
		array_walk_recursive( $set, function ( $value, $key ) use ( &$out ) {
			if ( is_string( $value ) && 'custom_css' === $key ) {
				$out .= self::css( $value );
			} elseif ( is_string( $value ) && preg_match_all( '#<style\b[^>]*>(.*?)(?:</style|$)#is', $value, $m ) ) {
				$out .= implode( '', array_map( array( __CLASS__, 'css' ), $m[1] ) );
			}
		} );
		return $out;
	}

	private static function walk( array $set, $name, $depth ) {
		$out = array();
		foreach ( $depth < 24 ? $set : array() as $key => $value ) {
			// El editor nuevo guarda cada dato con su tipo: `{"$$type":"string","value":…}`. Manda el nombre del de afuera.
			$own = is_int( $key ) || ( '' !== $name && in_array( $key, array( 'value', 'content', '$$type', 'size', 'unit', 'variants', 'props' ), true ) ) ? $name : (string) $key;
			if ( null === $value || '' === $value || array() === $value || false === $value || ( ! is_int( $key ) && ( preg_match( self::PAINT, $key ) || preg_match( self::DOES, $key ) ) ) || ( preg_match( self::SPACE, $own ) && self::is_small( $value ) ) ) {
				continue;
			}
			$value = is_array( $value ) ? self::walk( $value, $own, $depth + 1 ) : ( is_string( $value ) && ! in_array( $key, array( 'size', 'unit' ), true ) ? self::text( $value, $own ) : $value );
			if ( '' !== $value && array() !== $value ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	private static function text( $value, $name ) {
		if ( 'custom_css' === $name ) {
			return self::css( $value );
		}
		if ( preg_match( self::CLASSES, $name ) ) {
			return trim( (string) preg_replace( '/\s+/', ' ', $value ) );
		}
		$text = preg_match( Digitalisimo_AI_Widget_Schema::PAINTED, $name ) || preg_match( self::TEXTS, $name );
		if ( preg_match( '/<[a-z!\/]/i', $value ) || ( $text && preg_match( '/\[[a-z]/i', $value ) ) ) {
			return self::html( $value );
		}
		if ( $text ) {
			self::$chars += self::long( $value );
			return '';
		}
		return $value;
	}

	private static function long( $text ) {
		$text = trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	/** De un HTML, lo que puede cambiar cuánto mide: sus estilos, sus programas, sus códigos cortos y las etiquetas que no son sólo texto. */
	private static function html( $html ) {
		$keep = array();
		$html = (string) preg_replace( '/<!--.*?-->/s', '', $html );
		$html = (string) preg_replace_callback( '#<(style|script|svg)\b([^>]*)>(.*?)(?:</\1\s*>|$)#is', function ( $m ) use ( &$keep ) {
			$keep[] = strtolower( $m[1] ) . self::attributes( $m[2] ) . ( 'style' === strtolower( $m[1] ) ? self::css( $m[3] ) : md5( $m[3] ) );
			return ' ';
		}, $html );
		$html = (string) preg_replace_callback( '/\[[a-z][^\]]*\]/i', function ( $m ) use ( &$keep ) { $keep[] = $m[0]; return ' '; }, $html );
		$html = (string) preg_replace_callback( '#<(/?)([a-z][\w-]*)((?:"[^"]*"|\'[^\']*\'|[^"\'>])*)>#i', function ( $m ) use ( &$keep ) {
			$tag  = strtolower( $m[2] );
			$more = '' === $m[1] ? self::attributes( $m[3] ) : '';
			if ( isset( self::PLAIN[ $tag ] ) && '' === $more ) {
				self::$chars += '' === $m[1] ? self::PLAIN[ $tag ] : 0;
			} elseif ( '' === $m[1] ) {
				$keep[] = $tag . $more;
			}
			return ' ';
		}, $html );
		self::$chars += self::long( $html );
		return implode( '|', $keep );
	}

	private static function attributes( $text ) {
		$out = '';
		preg_match_all( '/([a-z_:][\w:.-]*)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?/i', $text, $m, PREG_SET_ORDER );
		foreach ( $m as $one ) {
			$name  = strtolower( $one[1] );
			$value = trim( $one[2] ?? '', '"\'' );
			if ( preg_match( '/^(?:href|target|rel|alt|title|role|aria-.*|loading|decoding|fetchpriority|color|bgcolor|lang|name|value|placeholder)$/', $name ) ) {
				continue;
			}
			$value = 'style' === $name ? self::declared( $value ) : $value;
			$out  .= 'style' === $name && '' === $value ? '' : " $name=$value";
		}
		return $out;
	}

	/** Un CSS sin lo que sólo pinta. */
	private static function css( $css ) {
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		for ( $i = 0; $i < 6; $i++ ) {
			$css = (string) preg_replace_callback( '/([^{}]*)\{([^{}]*)\}/', function ( $m ) {
				$at   = strrpos( $m[1], ';' );
				$rest = false === $at ? '' : substr( $m[1], 0, $at + 1 );
				$body = false !== strpos( $m[2], "\x01" ) ? trim( $m[2] ) : self::declared( $m[2] );
				return $rest . ( '' === $body ? '' : "\x01" . md5( (string) preg_replace( '/\s+/', ' ', trim( substr( $m[1], strlen( $rest ) ) ) ) . $body ) . "\x02" );
			}, $css, -1, $count );
			if ( ! $count ) {
				break;
			}
		}
		return trim( (string) preg_replace( '/\s+/', ' ', $css ) );
	}

	/** Las declaraciones que pueden cambiar una medida. */
	private static function declared( $text ) {
		$out = array();
		foreach ( explode( ';', $text ) as $one ) {
			$part = explode( ':', $one, 2 );
			$name = strtolower( trim( $part[0] ) );
			if ( '' === trim( $one ) || ( isset( $part[1] ) && ( preg_match( self::CSS, $name ) || ( preg_match( self::SPACE, $name ) && self::is_small( $part[1] ) ) ) ) ) {
				continue;
			}
			$out[] = $name . ':' . preg_replace( '/\s+/', ' ', trim( $part[1] ?? '' ) );
		}
		return implode( ';', $out );
	}

	/** ¿Todas las medidas de ese margen son chicas? */
	private static function is_small( $value ) {
		if ( is_array( $value ) ) {
			$unit = is_string( $value['unit'] ?? null ) ? $value['unit'] : '';
			foreach ( $value as $key => $one ) {
				if ( in_array( $key, array( 'unit', 'isLinked', 'sizes', '$$type' ), true ) || null === $one || '' === $one || is_bool( $one ) ) {
					continue;
				}
				if ( ! self::is_small( is_scalar( $one ) ? $one . ( is_numeric( $one ) ? $unit : '' ) : $one ) ) {
					return false;
				}
			}
			return true;
		}
		$value = (string) preg_replace( '/#[0-9a-f]{3,8}\b|(?:rgb|hsl)a?\([^)]*\)|!important/i', '', (string) $value );
		preg_match_all( '/(\d*\.?\d+)([a-z%]*)/i', $value, $m, PREG_SET_ORDER );
		foreach ( $m as $one ) {
			$each = array( '' => 1, 'px' => 1, 'em' => 16, 'rem' => 16 )[ strtolower( $one[2] ) ] ?? null;
			if ( (float) $one[1] > 0 && ( null === $each || $one[1] * $each > self::SMALL ) ) {
				return false;
			}
		}
		return ! preg_match( '/\(|--/', $value );
	}
}
