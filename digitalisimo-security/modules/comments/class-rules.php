<?php
/**
 * Reglas de contenido del módulo Comentarios, sin WordPress: cuántos enlaces trae un comentario, qué alfabetos usa,
 * qué palabras típicas del spam contiene y si el autor dejó una web. Las usan la protección (al llegar un comentario),
 * la detección (muestra de los últimos) y la limpieza («los que cumplen las reglas»).
 *
 * Tipos de comentario: sólo se juzgan los que escribe una persona ('', comment, review, pingback, trackback). Las notas
 * de pedidos, los registros de tareas, las entregas de webhooks y cualquier otro tipo interno nunca se tocan.
 */
namespace Digitalisimo\Security\Comments;

defined( 'ABSPATH' ) || exit;

final class Rules {
	/** Tipos que se juzgan y se pueden limpiar. Cualquier otro (order_note, action_log, webhook_delivery…) no se toca. */
	const TYPES = array( '', 'comment', 'review', 'pingback', 'trackback' );

	/** Alfabetos que se pueden bloquear: clave => array( nombre llano, clase Unicode ). El latino nunca se bloquea. */
	const SCRIPTS = array(
		'cyrillic'   => array( 'Cirílico (ruso, ucraniano…)', '\p{Cyrillic}' ),
		'han'        => array( 'Chino', '\p{Han}' ),
		'kana'       => array( 'Japonés', '[\p{Hiragana}\p{Katakana}]' ),
		'hangul'     => array( 'Coreano', '\p{Hangul}' ),
		'arabic'     => array( 'Árabe, persa…', '\p{Arabic}' ),
		'hebrew'     => array( 'Hebreo', '\p{Hebrew}' ),
		'greek'      => array( 'Griego', '\p{Greek}' ),
		'thai'       => array( 'Tailandés', '\p{Thai}' ),
		'devanagari' => array( 'Hindi y otros de la India', '\p{Devanagari}' ),
		'armenian'   => array( 'Armenio', '\p{Armenian}' ),
		'georgian'   => array( 'Georgiano', '\p{Georgian}' ),
	);

	/** Alfabetos que usa cada idioma (por el prefijo del locale); lo que no está aquí escribe en latino. */
	const LOCALE_SCRIPTS = array(
		'ru' => array( 'cyrillic' ), 'uk' => array( 'cyrillic' ), 'bg' => array( 'cyrillic' ), 'sr' => array( 'cyrillic' ),
		'mk' => array( 'cyrillic' ), 'be' => array( 'cyrillic' ), 'kk' => array( 'cyrillic' ), 'ky' => array( 'cyrillic' ),
		'mn' => array( 'cyrillic' ), 'tg' => array( 'cyrillic' ), 'tt' => array( 'cyrillic' ),
		'zh' => array( 'han' ), 'ja' => array( 'han', 'kana' ), 'ko' => array( 'hangul', 'han' ),
		'ar' => array( 'arabic' ), 'fa' => array( 'arabic' ), 'ur' => array( 'arabic' ), 'ps' => array( 'arabic' ),
		'ckb' => array( 'arabic' ), 'ug' => array( 'arabic' ), 'he' => array( 'hebrew' ), 'yi' => array( 'hebrew' ),
		'el' => array( 'greek' ), 'th' => array( 'thai' ), 'hi' => array( 'devanagari' ), 'mr' => array( 'devanagari' ),
		'ne' => array( 'devanagari' ), 'hy' => array( 'armenian' ), 'ka' => array( 'georgian' ),
	);

	/**
	 * Un comentario no pasa por el alfabeto si trae al menos SCRIPT_MIN letras de alfabetos bloqueados y éstas son al
	 * menos SCRIPT_SHARE de sus letras o más de SCRIPT_MANY (un nombre o una cita suelta en un texto en español, sí pasa).
	 */
	const SCRIPT_MIN   = 4;
	const SCRIPT_SHARE = 0.3;
	const SCRIPT_MANY  = 40;

	/** ¿Es un tipo que escribe una persona (y que esta protección juzga y puede limpiar)? */
	public static function normal_type( $type ) {
		return in_array( (string) $type, self::TYPES, true );
	}

	/** Alfabetos que usa el sitio según sus idiomas. */
	public static function locale_scripts( array $locales ) {
		$used = array();
		foreach ( $locales as $locale ) {
			$prefix = strtolower( (string) preg_replace( '/[_-].*$/', '', (string) $locale ) );
			foreach ( self::LOCALE_SCRIPTS[ $prefix ] ?? array() as $script ) $used[ $script ] = true;
		}
		return array_keys( $used );
	}

	/** Alfabetos que el sitio no usa (y por tanto se bloquean en automático). */
	public static function blocked_scripts( array $locales ) {
		return array_values( array_diff( array_keys( self::SCRIPTS ), self::locale_scripts( $locales ) ) );
	}

	/** Cuántos enlaces trae un texto: direcciones http(s), www., etiquetas <a> y [url]. */
	public static function count_links( $text ) {
		$text = (string) $text;
		if ( '' === $text ) return 0;
		$count = preg_match_all( '~https?://|(?<![\w/.@-])www\.[a-z0-9-]+\.|\[url[=\]]~i', $text );
		// Un <a href="http…"> ya contó por su dirección; uno sin dirección completa también es un enlace.
		$count += preg_match_all( '~<a\s[^>]*href\s*=\s*["\']?(?!["\']|https?://|www\.)~i', $text );
		return (int) $count;
	}

	/** Letras de cada alfabeto bloqueado presentes en el texto: clave => cantidad (sólo las que aparecen). */
	public static function script_hits( $text, array $scripts ) {
		$hits = array();
		$text = (string) $text;
		if ( '' === $text || ! preg_match( '/[^\x00-\x7F]/', $text ) ) return $hits;
		foreach ( $scripts as $key ) {
			if ( ! isset( self::SCRIPTS[ $key ] ) ) continue;
			$n = preg_match_all( '/' . self::SCRIPTS[ $key ][1] . '/u', $text );
			if ( $n ) $hits[ $key ] = (int) $n;
		}
		return $hits;
	}

	/** ¿Pesan las letras de alfabetos bloqueados lo suficiente en el texto? */
	public static function script_heavy( $text, array $hits ) {
		$blocked = array_sum( $hits );
		if ( $blocked < self::SCRIPT_MIN ) return false;
		if ( $blocked > self::SCRIPT_MANY ) return true;
		$letters = (int) preg_match_all( '/\p{L}/u', (string) $text );
		return $letters > 0 && $blocked / $letters >= self::SCRIPT_SHARE;
	}

	/** Primera palabra de la lista que aparece como palabra completa en el texto; '' si ninguna. */
	public static function word_hit( $text, array $words ) {
		$text = (string) $text;
		if ( '' === $text || ! $words ) return '';
		$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		foreach ( $words as $word ) {
			$word = (string) $word;
			if ( '' === $word || false === strpos( $lower, $word ) ) continue;
			if ( preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $word, '/' ) . '(?![\p{L}\p{N}])/u', $lower ) ) return $word;
		}
		return '';
	}

	/**
	 * Motivos por los que un comentario no pasa las reglas de contenido (vacío: pasa). $comment usa las claves de WordPress
	 * (comment_content, comment_author, comment_author_email, comment_author_url, comment_type).
	 * $config: max_links (-1 sin límite), scripts (claves bloqueadas), words, block_author_url.
	 */
	public static function evaluate( array $comment, array $config ) {
		$reasons = array();
		$type    = (string) ( $comment['comment_type'] ?? '' );
		$content = (string) ( $comment['comment_content'] ?? '' );
		$author  = (string) ( $comment['comment_author'] ?? '' );
		$url     = trim( (string) ( $comment['comment_author_url'] ?? '' ) );
		$ping    = in_array( $type, array( 'pingback', 'trackback' ), true );
		$max     = isset( $config['max_links'] ) ? (int) $config['max_links'] : 1;
		if ( ! $ping && $max >= 0 && self::count_links( $content . ' ' . $author ) > $max ) $reasons[] = 'links';
		if ( ! $ping && ! empty( $config['block_author_url'] ) && '' !== $url && 'http://' !== $url && 'https://' !== $url ) $reasons[] = 'author_url';
		$hits = self::script_hits( $content . ' ' . $author, (array) ( $config['scripts'] ?? array() ) );
		if ( $hits && self::script_heavy( $content . ' ' . $author, $hits ) ) $reasons[] = 'script:' . implode( ',', array_keys( $hits ) );
		$word = self::word_hit( $content . ' ' . $author . ' ' . (string) ( $comment['comment_author_email'] ?? '' ) . ' ' . $url, (array) ( $config['words'] ?? array() ) );
		if ( '' !== $word ) $reasons[] = 'word:' . $word;
		return $reasons;
	}

	/** Un motivo en palabras llanas. */
	public static function describe( $reason ) {
		$reason = (string) $reason;
		if ( 'links' === $reason ) return 'demasiados enlaces';
		if ( 'author_url' === $reason ) return 'el autor dejó una dirección web';
		if ( 0 === strpos( $reason, 'script:' ) ) {
			$names = array();
			foreach ( explode( ',', substr( $reason, 7 ) ) as $key ) $names[] = isset( self::SCRIPTS[ $key ] ) ? self::SCRIPTS[ $key ][0] : $key;
			return 'escrito en un alfabeto que el sitio no usa (' . implode( ', ', $names ) . ')';
		}
		if ( 0 === strpos( $reason, 'word:' ) ) return 'contiene «' . substr( $reason, 5 ) . '»';
		$plain = array(
			'honeypot' => 'llenó el campo trampa (un robot)', 'fast' => 'se envió demasiado rápido (un robot)', 'missing' => 'no salió del formulario del sitio',
			'invalid' => 'la ficha del formulario es falsa', 'stale' => 'la ficha del formulario es vieja', 'rate' => 'demasiados comentarios desde la misma conexión',
			'pings' => 'los avisos de enlaces (pingbacks y trackbacks) están apagados',
		);
		return $plain[ $reason ] ?? $reason;
	}
}
