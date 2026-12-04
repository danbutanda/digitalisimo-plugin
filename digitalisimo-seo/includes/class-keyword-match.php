<?php
/**
 * Comparación interna de keywords. Nunca altera el texto guardado ni publicado.
 */
defined( 'ABSPATH' ) || exit;

class Digitalisimo_Integrations_Keyword_Match {
	/** Convierte texto a una forma comparable sin perder el valor original en la interfaz. */
	public static function normalize( $value ) {
		$value = (string) $value;
		if ( class_exists( 'Normalizer' ) ) {
			$value = Normalizer::normalize( $value, Normalizer::FORM_KD );
			$value = preg_replace( '/\\p{Mn}+/u', '', $value );
		}
		$value = remove_accents( $value );
		$value = function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
		return trim( preg_replace( '/\\s+/u', ' ', $value ) );
	}

	/**
	 * Indica si una keyword aparece en un texto usando la forma normalizada. Con $forms (texto en español, fase 3 de
	 * docs/fusion/seo-lo-mejor.md) también la encuentra en otra forma: plural, género, sin artículos ni preposiciones
	 * («plomero en Monterrey» en «plomeros de Monterrey»). Sin $forms, la comparación literal de siempre.
	 */
	public static function contains( $value, $keyword, $forms = false ) {
		$needle = self::normalize( $keyword );
		if ( '' === $needle ) return false;
		$haystack = self::normalize( wp_strip_all_tags( (string) $value ) );
		if ( false !== strpos( $haystack, $needle ) ) return true;
		return $forms && self::form_count( $haystack, $needle, true ) > 0;
	}

	/** Cuenta coincidencias normalizadas sin modificar el contenido original (con $forms, también en otra forma). */
	public static function count( $value, $keyword, $forms = false ) {
		$needle = self::normalize( $keyword );
		if ( '' === $needle ) return 0;
		$haystack = self::normalize( wp_strip_all_tags( (string) $value ) );
		$literal  = substr_count( $haystack, $needle );
		return $forms ? max( $literal, self::form_count( $haystack, $needle ) ) : $literal;
	}

	/* ------------------------------------------------------------------ */
	/* Formas de palabra en español (reglas propias, sin diccionarios).     */
	/* ------------------------------------------------------------------ */

	/** Artículos, preposiciones y conjunciones que no cuentan dentro de una keyword («plomero en/de Monterrey»). */
	const IGNORABLE = array( 'a', 'al', 'ante', 'bajo', 'con', 'contra', 'de', 'del', 'desde', 'e', 'el', 'en', 'entre', 'hacia', 'hasta', 'la', 'las', 'lo', 'los', 'o', 'para', 'por', 'segun', 'sin', 'sobre', 'tras', 'u', 'un', 'una', 'unas', 'unos', 'y' );
	/** Entre dos palabras de la keyword caben como mucho estas palabras ignorables («plomero de la colonia…» no). */
	const MAX_GAP = 2;

	/** Palabras (letras y números) de un texto ya normalizado. */
	private static function tokens( $normalized ) { return preg_match_all( '/[\p{L}\p{N}]+/u', (string) $normalized, $m ) ? $m[0] : array(); }

	/** Fin de oración entre palabras: ninguna coincidencia lo cruza («…al plomero. En Monterrey…» no es la keyword). */
	const BREAK_TOKEN = "\x00";
	private static function text_tokens( $normalized ) {
		if ( ! preg_match_all( '/[\p{L}\p{N}]+|[.!?;…¿¡]+|\R/u', (string) $normalized, $m ) ) return array();
		return array_map( function( $t ) { return preg_match( '/^[\p{L}\p{N}]/u', $t ) ? $t : self::BREAK_TOKEN; }, $m[0] );
	}

	/** z final como c, para que «luz» y «luces», «lápiz» y «lápices» lleguen a la misma base. */
	private static function zc( $w ) { return 'z' === substr( $w, -1 ) ? substr( $w, 0, -1 ) . 'c' : $w; }

	/**
	 * Género sólo en terminaciones de oficios, gentilicios y personas (lista corta): plomero/plomera, veterinario/a,
	 * psicólogo/a, médico/a, mexicano/a, doctor/doctora, patrón/patrona, inglés/inglesa. Nunca una vocal suelta: «casa»
	 * no es «caso» ni «pena» es «pene».
	 */
	const GENDER = array( 'ero' => 'er', 'era' => 'er', 'ario' => 'ari', 'aria' => 'ari', 'ogo' => 'og', 'oga' => 'og', 'ico' => 'ic', 'ica' => 'ic', 'ano' => 'an', 'ana' => 'an', 'ora' => 'or', 'ona' => 'on' );
	private static function gender( $w ) {
		if ( strlen( $w ) < 5 ) return $w;
		if ( strlen( $w ) > 5 && 'esa' === substr( $w, -3 ) ) return substr( $w, 0, -1 );
		foreach ( self::GENDER as $from => $to ) if ( substr( $w, -strlen( $from ) ) === $from ) return substr( $w, 0, -strlen( $from ) ) . $to;
		return $w;
	}

	/**
	 * Bases posibles de una palabra normalizada (sin tildes, en minúsculas). Dos palabras son la misma si comparten una:
	 * singular y plural (-s, -es, -ces/-z: «clase/clases», «doctor/doctores», «luz/luces») e invariables («la crisis»,
	 * «los lunes»), y el género sólo de oficios y personas (GENDER). Una palabra terminada en s puede ser singular
	 * («país», «inglés»): por eso guarda también su forma entera, y «país» encuentra «países» con o sin tilde. Las
	 * palabras de tres letras o menos y los números no cambian (salvo z → c).
	 */
	public static function forms( $word ) {
		$w = (string) $word;
		if ( strlen( $w ) <= 3 || preg_match( '/\d/', $w ) ) return array( self::zc( $w ) );
		$out = array( $w );
		if ( 's' === substr( $w, -1 ) ) {
			$out[] = substr( $w, 0, -1 );
			if ( 'es' === substr( $w, -2 ) ) $out[] = substr( $w, 0, -2 );
		}
		foreach ( $out as $form ) $out[] = self::gender( $form );
		return array_values( array_unique( array_map( array( __CLASS__, 'zc' ), $out ) ) );
	}

	/** Palabras que cuentan de una keyword normalizada, cada una con sus bases. Sólo ignorables: todas. */
	private static function pattern( $needle ) {
		$words = self::tokens( $needle );
		$core  = array_values( array_diff( $words, self::IGNORABLE ) );
		return array_map( array( __CLASS__, 'forms' ), $core ? $core : $words );
	}

	/**
	 * Veces que aparece la keyword en un texto normalizado, en cualquier forma: sus palabras en orden, con a lo sumo
	 * MAX_GAP ignorables entre ellas. Con $first, se detiene en la primera.
	 */
	private static function form_count( $haystack, $needle, $first = false ) {
		$pattern = self::pattern( $needle );
		if ( ! $pattern ) return 0;
		$tokens = self::text_tokens( $haystack );
		$cache  = array();
		$is     = function( $i, array $forms ) use ( $tokens, &$cache ) {
			$t = $tokens[ $i ];
			if ( self::BREAK_TOKEN === $t ) return false;
			if ( ! isset( $cache[ $t ] ) ) $cache[ $t ] = self::forms( $t );
			return (bool) array_intersect( $cache[ $t ], $forms );
		};
		$count = 0;
		$n     = count( $tokens );
		for ( $i = 0; $i < $n; $i++ ) {
			if ( ! $is( $i, $pattern[0] ) ) continue;
			$pos = $i; $ok = true;
			for ( $k = 1, $m = count( $pattern ); $k < $m && $ok; $k++ ) {
				$gap = 0; $pos++;
				while ( $pos < $n && in_array( $tokens[ $pos ], self::IGNORABLE, true ) && ! $is( $pos, $pattern[ $k ] ) && $gap < self::MAX_GAP ) { $pos++; $gap++; }
				$ok = $pos < $n && $is( $pos, $pattern[ $k ] );
			}
			if ( ! $ok ) continue;
			$count++;
			if ( $first ) return 1;
			$i = $pos;
		}
		return $count;
	}

	/**
	 * Si dos keywords son la misma búsqueda con otra forma («plomero en Monterrey» y «Plomeros de Monterrey»): las
	 * mismas palabras que cuentan, en el mismo orden, cada par con una base en común.
	 */
	public static function same( $a, $b ) {
		$pa = self::pattern( self::normalize( $a ) );
		$pb = self::pattern( self::normalize( $b ) );
		if ( ! $pa || count( $pa ) !== count( $pb ) ) return false;
		foreach ( $pa as $i => $forms ) if ( ! array_intersect( $forms, $pb[ $i ] ) ) return false;
		return true;
	}

	/** Elimina duplicados equivalentes y conserva el primer texto escrito por la persona. */
	public static function unique( $keywords ) {
		$unique = array();
		$seen = array();
		foreach ( (array) $keywords as $keyword ) {
			$keyword = trim( sanitize_text_field( (string) $keyword ) );
			$key = self::normalize( $keyword );
			if ( '' === $keyword || '' === $key || isset( $seen[ $key ] ) ) continue;
			$seen[ $key ] = true;
			$unique[] = $keyword;
		}
		return $unique;
	}

	/**
	 * Un slug corto es válido cuando contiene los términos centrales de alguna
	 * keyword objetivo (principal o secundaria), sin exigir conectores.
	 */
	public static function slug_matches( $url, $keywords ) {
		$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		if ( '' === $path ) return true;
		$slug = sanitize_title( rawurldecode( basename( $path ) ) );
		if ( '' === $slug ) return true;
		$slug_terms = array_values( array_filter( explode( '-', $slug ) ) );
		$ignored = array( 'a', 'al', 'de', 'del', 'el', 'en', 'la', 'las', 'los', 'para', 'por', 'un', 'una', 'y' );
		foreach ( self::unique( $keywords ) as $keyword ) {
			$target = sanitize_title( self::normalize( $keyword ) );
			if ( '' === $target || false !== strpos( $slug, $target ) ) return true;
			$terms = array_values( array_filter( explode( '-', $target ), function ( $term ) use ( $ignored ) {
				return strlen( $term ) > 2 && ! in_array( $term, $ignored, true );
			} ) );
			if ( ! $terms ) continue;
			$required = 1 === count( $terms ) ? 1 : max( 2, (int) ceil( count( $terms ) * 0.6 ) );
			if ( count( array_intersect( $terms, $slug_terms ) ) >= $required ) return true;
		}
		return false;
	}
}
