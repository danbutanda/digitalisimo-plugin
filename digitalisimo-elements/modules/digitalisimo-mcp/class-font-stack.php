<?php
namespace Digitalisimo\Elements\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * `font-family` con varias familias en los estilos atómicos (p. ej. `"Geist Mono", ui-monospace, monospace`, como lo
 * escribe el MCP con `build-composition`, `manage-elements` o `manage-classes`).
 *
 * El transformador del núcleo (`Font_Family_Transformer`, modules/atomic-widgets/props-resolver/transformers/styles/
 * font-family-transformer.php) modela una sola familia: si el valor no empieza y termina con comillas y tiene un
 * espacio, lo envuelve entero, y una lista con una familia entre comillas sale `""Geist Mono", ui-monospace,
 * monospace"`, una declaración que el navegador descarta. Aquí, sólo cuando el valor es una lista (comas fuera de
 * comillas y paréntesis), cada familia se escribe como en CSS: la que ya va entre comillas queda igual, la de varias
 * palabras se envuelve y la de una palabra (genérica, palabra clave, `var(…)`) queda sin comillas. El valor guardado no
 * se toca: lo ya escrito se corrige al regenerarse su CSS.
 *
 * Una sola familia sigue en el transformador del núcleo, salvo la de una palabra que CSS no lee sin comillas (`L'Amour`,
 * `A(B`, `3Dimensiones`): el núcleo sólo mira si hay espacios, y un apóstrofo sin cerrar se come las reglas que siguen.
 * Lo mismo en las variables de fuente, que el núcleo escribe sin comillas en `:root` (`variable()`).
 */
final class Font_Stack {
	const KEY      = 'font-family';
	const PRIORITY = 20;

	/** @var bool */
	private static $initialized = false;

	/** Idempotente: el registro de transformadores de estilos se arma la primera vez que se pinta CSS atómico. */
	public static function init(): void {
		if ( self::$initialized || ! function_exists( 'add_action' ) ) {
			return;
		}
		self::$initialized = true;
		add_action( 'elementor/atomic-widgets/styles/transformers/register', array( __CLASS__, 'register' ), self::PRIORITY, 1 );
		add_filter( 'elementor/variables/css_entry_additional', array( __CLASS__, 'variable' ), 10, 3 );
	}

	/** Envuelve el transformador de `font-family` del núcleo (registrado antes, con prioridad 10). */
	public static function register( $registry ): void {
		$base = 'Elementor\\Modules\\AtomicWidgets\\PropsResolver\\Transformer_Base';
		if ( ! is_object( $registry ) || ! method_exists( $registry, 'register' ) || ! method_exists( $registry, 'get' ) || ! class_exists( $base ) ) {
			return;
		}
		require_once __DIR__ . '/class-font-family-transformer.php';
		$inner = $registry->get( self::KEY );
		$registry->register( self::KEY, new Font_Family_Transformer( $inner instanceof $base ? $inner : null ) );
	}

	/**
	 * Las familias de una lista separada por comas (fuera de comillas y paréntesis), sin espacios alrededor ni vacías.
	 *
	 * @return string[]
	 */
	public static function split( string $value ): array {
		$parts = array();
		$part  = '';
		$quote = '';
		$depth = 0;
		$len   = strlen( $value );
		for ( $i = 0; $i < $len; $i++ ) {
			$c = $value[ $i ];
			if ( '' !== $quote ) {
				$part .= $c;
				if ( '\\' === $c && $i + 1 < $len ) {
					$part .= $value[ ++$i ];
				} elseif ( $c === $quote ) {
					$quote = '';
				}
				continue;
			}
			// Una comilla a media palabra es parte del nombre (`L'Amour, serif`), y un paréntesis sin cerrar también.
			if ( ( '"' === $c || "'" === $c ) && ( $depth > 0 || '' === trim( $part ) ) ) {
				$quote = $c;
			} elseif ( '(' === $c && false !== strpos( $value, ')', $i ) ) {
				++$depth;
			} elseif ( ')' === $c && $depth > 0 ) {
				--$depth;
			} elseif ( ',' === $c && 0 === $depth ) {
				$parts[] = $part;
				$part    = '';
				continue;
			}
			$part .= $c;
		}
		$parts[] = $part;
		return array_values( array_filter( array_map( 'trim', $parts ), 'strlen' ) );
	}

	/** ¿Se lee bien en CSS sin tocarla? Entre comillas completas, una función cerrada o puras palabras que CSS acepta. */
	private static function is_clean( string $family ): bool {
		if ( preg_match( '/^(?:"[^"]*"|\'[^\']*\')$/', $family ) ) {
			return true;
		}
		if ( preg_match( '/^(?:var|attr|if|local|generic|--[\w-]+)\(.*\)$/is', $family ) ) {
			return '' === self::closing( $family );
		}
		foreach ( preg_split( '/\s+/', $family ) as $word ) {
			if ( ! preg_match( '/^(?:--|-?[a-z_\x80-\xff])[\w\x80-\xff-]*$/i', $word ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * ¿Es un nombre de una palabra que CSS no lee sin comillas, o uno mal encerrado (`'L'Amour'`)? Lo que trae `"`, `\`, `;`,
	 * `!` o llaves no es un nombre de fuente y se queda como estaba.
	 */
	private static function is_odd( string $family ): bool {
		return '' !== $family && ! preg_match( '/["\\\\;!{}<>\x00-\x1f\x7f]/', $family )
			&& ( ! preg_match( '/\s/', $family ) || preg_match( '/^\'.*\'.*\'$/', $family ) ) && ! self::is_clean( $family );
	}

	/** El nombre entre comillas dobles; las simples que ya lo encerraban se quitan. */
	private static function quoted( string $family ): string {
		return '"' . ( preg_match( '/^\'(.*)\'$/s', $family, $m ) ? $m[1] : $family ) . '"';
	}

	/**
	 * Lo que va después de una variable de fuente en `:root`: el núcleo ya escribió `--letra:L'Amour;` o `--letra:Exo 2;`. Se
	 * cierra lo que el nombre dejó abierto, para no perder las variables que siguen, y se vuelve a escribir bien: manda la
	 * última. Si ya se lee bien, no se agrega nada.
	 */
	public static function variable( $css, $variable, $id ) {
		if ( ! is_array( $variable ) || 'global-font-variable' !== ( $variable['type'] ?? '' ) || ! is_string( $variable['value'] ?? null ) ) {
			return $css;
		}
		$value = sanitize_text_field( $variable['value'] );
		$key   = sanitize_text_field( (string) ( array_key_exists( 'deleted_at', $variable ) ? $id : ( $variable['label'] ?? '' ) ) );
		if ( '' === $key || preg_match( '/[\\\\;!{}<>\x00-\x1f\x7f]/', $value ) ) {
			return $css;
		}
		$out = array();
		$odd = false;
		foreach ( self::split( $value ) as $family ) {
			if ( ! self::is_clean( $family ) ) {
				if ( false !== strpos( $family, '"' ) ) {
					return $css;
				}
				$odd    = true;
				$family = self::quoted( $family );
			}
			$out[] = $family;
		}
		return $odd ? self::closing( $value ) . '--' . $key . ':' . implode( ', ', $out ) . ';' . $css : $css;
	}

	/** Lo que falta para cerrar un valor ya escrito tal cual y terminado en `;`: comillas, paréntesis, corchetes o un comentario. */
	private static function closing( string $value ): string {
		$quote = '';
		$open  = '';
		$len   = strlen( $value );
		for ( $i = 0; $i < $len; $i++ ) {
			$c = $value[ $i ];
			if ( '' !== $quote ) {
				$quote = $c === $quote ? '' : $quote;
			} elseif ( '"' === $c || "'" === $c ) {
				$quote = $c;
			} elseif ( '/*' === substr( $value, $i, 2 ) ) {
				$end = strpos( $value, '*/', $i + 2 );
				if ( false === $end ) {
					$quote = '*/';
					break;
				}
				$i = $end + 1;
			} elseif ( '(' === $c || '[' === $c ) {
				$open = ( '(' === $c ? ')' : ']' ) . $open;
			} elseif ( '' !== $open && $c === $open[0] ) {
				$open = substr( $open, 1 );
			}
		}
		return '' === $quote . $open ? '' : $quote . $open . ';';
	}

	/** Una familia como debe ir en una lista: con comillas si tiene espacios o signos, y no las trae ni es una función. */
	public static function family( string $family ): string {
		$family = trim( $family );
		if ( self::is_odd( $family ) ) {
			return self::quoted( $family );
		}
		$first = substr( $family, 0, 1 );
		if ( '' === $family || ( ( '"' === $first || "'" === $first ) && substr( $family, -1 ) === $first && strlen( $family ) > 1 ) ) {
			return $family;
		}
		if ( preg_match( '/^[A-Za-z-]+\(.*\)$/s', $family ) || ! preg_match( '/\s/', $family ) ) {
			return $family;
		}
		return '"' . str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), preg_replace( '/\s+/', ' ', $family ) ) . '"';
	}

	/** La lista lista para CSS, o null si el valor es una sola familia que el núcleo escribe bien. */
	public static function normalize( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$families = self::split( $value );
		if ( count( $families ) < 2 ) {
			return $families && self::is_odd( $families[0] ) ? self::family( $families[0] ) : null;
		}
		return implode( ', ', array_map( array( __CLASS__, 'family' ), $families ) );
	}

	/** Para las pruebas. */
	public static function reset(): void {
		self::$initialized = false;
	}
}
