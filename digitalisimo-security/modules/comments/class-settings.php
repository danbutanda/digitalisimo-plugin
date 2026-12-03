<?php
/**
 * Ajustes del módulo Comentarios: valores de fábrica encendidos al instalar o actualizar, red que define lo que heredan
 * los sitios y sitio que puede personalizar (contenido → sitio → red → valor de fábrica). Todo se elige con listas
 * desplegables y casillas; sólo la lista de palabras es un texto (una palabra por línea).
 *
 * Además: «Aplicar recomendado» (los ajustes de comentarios de WordPress que frenan el spam, con «Volver a como
 * estaba»), y desde cuándo está activa la protección en este sitio (la gracia de las páginas guardadas en caché).
 */
namespace Digitalisimo\Security\Comments;

defined( 'ABSPATH' ) || exit;

final class Settings {
	const SITE    = 'digitalisimo_security_comments';
	const NETWORK = 'digitalisimo_security_comments_network';
	/** Desde cuándo protege este sitio (marca de tiempo). Mientras dure la gracia, lo que llega sin ficha va a moderación. */
	const SINCE = 'digitalisimo_security_comments_since';
	/** Valores anteriores de los ajustes de WordPress que cambió «Aplicar recomendado». */
	const PREVIOUS = 'digitalisimo_security_comments_recommended_prev';
	/** Horas de gracia tras activar la protección: las páginas en caché aún pueden no traer la ficha. */
	const GRACE_HOURS = 48;

	/**
	 * Palabras típicas del spam (editable; una por línea). Cuentan como palabra completa («diploma» no atrapa
	 * «diplomado»). Sin «préstamos», «slots» ni «apuestas»: también los escriben personas («prestamos atención», «slots de RAM»,
	 * «¿por qué apuestas por…?»).
	 */
	const WORDS = "casino\ncasinos\npoker\nbetting\nloan\nloans\ndiploma\ndiplomas\nviagra\ncialis\nporno\nporn\nxxx\nescort\nescorts\nforex\nseo services";

	const DEFAULTS = array(
		'protect'          => 1,
		'require_token'    => 1,
		'min_seconds'      => 3,
		'per_ip_hour'      => 10,
		'max_links'        => 1,
		'scripts_auto'     => 1,
		'scripts'          => array(),
		'words'            => self::WORDS,
		'block_author_url' => 1,
		'no_pings'         => 1,
		'action'           => 'spam',
		'alert_hour'       => 30,
		'alert_post'       => 500,
		'alert_email'      => 1,
		'close_days'       => 30,
	);

	/** Opciones de las listas desplegables: valor => texto. */
	public static function choices( $key ) {
		switch ( $key ) {
			case 'min_seconds':
				return array( 2 => '2 segundos', 3 => '3 segundos', 5 => '5 segundos', 8 => '8 segundos', 15 => '15 segundos' );
			case 'per_ip_hour':
				return array( 3 => '3 por hora', 5 => '5 por hora', 10 => '10 por hora', 20 => '20 por hora', 50 => '50 por hora', 0 => 'Sin límite' );
			case 'max_links':
				return array( 0 => 'Ninguno', 1 => '1 enlace', 2 => '2 enlaces', 3 => '3 enlaces', 5 => '5 enlaces', -1 => 'Sin límite' );
			case 'action':
				return array( 'spam' => 'Mandarlo a spam (se puede revisar)', 'reject' => 'Rechazarlo sin guardarlo' );
			case 'alert_hour':
				return array( 10 => 'Más de 10 por hora', 30 => 'Más de 30 por hora', 60 => 'Más de 60 por hora', 120 => 'Más de 120 por hora', 0 => 'No avisar' );
			case 'alert_post':
				return array( 200 => 'Más de 200', 500 => 'Más de 500', 1000 => 'Más de 1,000', 5000 => 'Más de 5,000', 0 => 'No avisar' );
			case 'close_days':
				return array( 7 => '7 días', 14 => '14 días', 30 => '30 días', 60 => '60 días', 90 => '90 días', 180 => '6 meses', 365 => '1 año' );
		}
		return array();
	}

	/* ------------------------------------------------------------------ Valores */

	public static function network_values() {
		if ( ! is_multisite() ) return self::DEFAULTS;
		$stored = get_site_option( self::NETWORK, array() );
		return array_merge( self::DEFAULTS, array_intersect_key( is_array( $stored ) ? $stored : array(), self::DEFAULTS ) );
	}

	/** array( values, inherit ) del sitio actual. */
	public static function site_data() {
		$stored = get_option( self::SITE, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'values'  => array_intersect_key( isset( $stored['values'] ) && is_array( $stored['values'] ) ? $stored['values'] : array(), self::DEFAULTS ),
			'inherit' => isset( $stored['inherit'] ) && is_array( $stored['inherit'] ) ? $stored['inherit'] : array(),
		);
	}

	public static function inherits( $key ) {
		if ( ! is_multisite() ) return false;
		$data = self::site_data();
		return ! array_key_exists( $key, $data['inherit'] ) || ! empty( $data['inherit'][ $key ] );
	}

	/** contenido → sitio → red → valor de fábrica. */
	public static function get( $key ) {
		if ( ! array_key_exists( $key, self::DEFAULTS ) ) return null;
		if ( self::inherits( $key ) ) return self::network_values()[ $key ];
		$data = self::site_data();
		return array_key_exists( $key, $data['values'] ) ? $data['values'][ $key ] : self::DEFAULTS[ $key ];
	}

	/** Todos los valores efectivos del sitio actual. */
	public static function all() {
		$out = array();
		foreach ( array_keys( self::DEFAULTS ) as $key ) $out[ $key ] = self::get( $key );
		return $out;
	}

	/** Lista de palabras como arreglo (minúsculas, sin vacíos ni repetidas). */
	public static function words( $text = null ) {
		$text  = null === $text ? (string) self::get( 'words' ) : (string) $text;
		$words = array();
		foreach ( preg_split( '/[\r\n,]+/', $text ) as $word ) {
			$word = trim( function_exists( 'mb_strtolower' ) ? mb_strtolower( $word, 'UTF-8' ) : strtolower( $word ) );
			if ( '' !== $word && strlen( $word ) <= 60 ) $words[ $word ] = true;
		}
		return array_slice( array_keys( $words ), 0, 300 );
	}

	/** Configuración que usan las reglas de contenido. */
	public static function rules_config() {
		$auto = (bool) self::get( 'scripts_auto' );
		return array(
			'max_links'        => (int) self::get( 'max_links' ),
			'scripts'          => $auto ? Rules::blocked_scripts( self::site_locales() ) : array_values( array_intersect( (array) self::get( 'scripts' ), array_keys( Rules::SCRIPTS ) ) ),
			'words'            => self::words(),
			'block_author_url' => (bool) self::get( 'block_author_url' ),
		);
	}

	/**
	 * Idiomas en los que publica el sitio: el del sitio y, con un plugin de idiomas, todos los que tiene activos (así un
	 * sitio en español y ruso no bloquea el cirílico).
	 */
	public static function site_locales() {
		$locales = array( function_exists( 'get_locale' ) ? (string) get_locale() : 'es_MX' );
		if ( function_exists( 'pll_languages_list' ) ) {
			$list = pll_languages_list( array( 'fields' => 'locale' ) );
			if ( is_array( $list ) ) $locales = array_merge( $locales, $list );
		}
		if ( function_exists( 'apply_filters' ) && function_exists( 'has_filter' ) && has_filter( 'wpml_active_languages' ) ) {
			$list = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
			if ( is_array( $list ) ) foreach ( $list as $lang ) if ( is_array( $lang ) && ! empty( $lang['default_locale'] ) ) $locales[] = (string) $lang['default_locale'];
		}
		return array_values( array_unique( array_filter( array_map( 'strval', $locales ) ) ) );
	}

	/* ------------------------------------------------------------------ Gracia */

	/** Desde cuándo protege el sitio; la primera vez lo anota (y pide vaciar la caché de página para que salga la ficha). */
	public static function since() {
		$since = (int) get_option( self::SINCE, 0 );
		if ( $since > 0 ) return $since;
		$since = time();
		update_option( self::SINCE, $since, true );
		if ( class_exists( __NAMESPACE__ . '\\Cache', false ) ) Cache::purge_pages( array() );
		return $since;
	}

	public static function in_grace( $now = null ) {
		$now = null === $now ? time() : (int) $now;
		return $now - self::since() < self::GRACE_HOURS * 3600;
	}

	/* ------------------------------------------------------------------ Sanitizar */

	/** Valida un valor según su clave; devuelve el valor limpio (lo inválido conserva $current). */
	public static function sanitize( $key, $value, $current ) {
		switch ( $key ) {
			case 'words':
				return implode( "\n", self::words( is_scalar( $value ) ? (string) $value : '' ) );
			case 'scripts':
				$value = is_array( $value ) ? array_map( 'strval', $value ) : array();
				return array_values( array_intersect( array_keys( Rules::SCRIPTS ), $value ) );
			case 'action':
				return in_array( $value, array( 'spam', 'reject' ), true ) ? $value : $current;
			case 'min_seconds':
			case 'per_ip_hour':
			case 'max_links':
			case 'alert_hour':
			case 'alert_post':
			case 'close_days':
				$value = is_scalar( $value ) ? (int) $value : null;
				return null !== $value && array_key_exists( $value, self::choices( $key ) ) ? $value : $current;
		}
		return empty( $value ) ? 0 : 1;
	}

	/** Guarda lo enviado por el formulario (red o sitio). */
	public static function save_input( $network, array $input, array $inherit = array() ) {
		if ( $network ) {
			$values = self::network_values();
			foreach ( self::DEFAULTS as $key => $default ) {
				if ( array_key_exists( $key, $input ) || 'scripts' === $key ) $values[ $key ] = self::sanitize( $key, $input[ $key ] ?? array(), $values[ $key ] );
			}
			update_site_option( self::NETWORK, $values );
			return;
		}
		$data = self::site_data();
		foreach ( self::DEFAULTS as $key => $default ) {
			if ( is_multisite() ) $data['inherit'][ $key ] = ! empty( $inherit[ $key ] );
			if ( ! array_key_exists( $key, $input ) && 'scripts' !== $key ) continue;
			$current = array_key_exists( $key, $data['values'] ) ? $data['values'][ $key ] : $default;
			$data['values'][ $key ] = self::sanitize( $key, $input[ $key ] ?? array(), $current );
		}
		update_option( self::SITE, $data, false );
	}

	/* ------------------------------------------------------------------ Ajustes recomendados de WordPress */

	/**
	 * Lo que cambia «Aplicar recomendado»: opción => array( valor recomendado, texto llano ). Sin paginar comentarios
	 * mientras DIGITALÍSIMO SEO no trate las direcciones /comment-page-N/ (se reactiva cuando lo haga). Cerrar los
	 * comentarios de las entradas nuevas no apaga las reseñas de los productos nuevos (product_reviews_default()).
	 */
	public static function recommended() {
		$days = (int) self::get( 'close_days' );
		return array(
			'comment_moderation'           => array( '1', 'Un comentario nuevo espera tu aprobación antes de publicarse.' ),
			'default_comment_status'       => array( 'closed', 'Las entradas nuevas nacen con los comentarios cerrados; los abres sólo donde quieras conversación.' ),
			'default_ping_status'          => array( 'closed', 'Las entradas nuevas no aceptan avisos de enlaces de otros sitios (pingbacks y trackbacks), la vía favorita del spam.' ),
			'close_comments_for_old_posts' => array( '1', sprintf( 'Las entradas de más de %d días dejan de recibir comentarios (los productos y sus reseñas no se tocan).', $days ) ),
			'close_comments_days_old'      => array( (string) $days, '' ),
		);
	}

	/**
	 * `get_default_comment_status`: con «Aplicar recomendado», los productos nuevos conservan las reseñas como estaban
	 * antes (abiertas si lo estaban): cerrar los comentarios por defecto es para entradas, no para la tienda.
	 */
	public static function product_reviews_default( $status, $post_type = '', $comment_type = '' ) {
		if ( 'product' !== $post_type || 'pingback' === $comment_type ) return $status;
		$previous = get_option( self::PREVIOUS, array() );
		if ( is_array( $previous ) && array_key_exists( 'default_comment_status', $previous ) && 'open' === $previous['default_comment_status'] ) return 'open';
		return $status;
	}

	/** ¿Ya está todo como se recomienda? */
	public static function recommended_applied() {
		foreach ( self::recommended() as $option => $row ) if ( (string) get_option( $option ) !== $row[0] ) return false;
		return true;
	}

	/** Aplica lo recomendado y guarda lo anterior para «Volver a como estaba». Devuelve las opciones que cambiaron. */
	public static function apply_recommended() {
		$previous = get_option( self::PREVIOUS, array() );
		$previous = is_array( $previous ) ? $previous : array();
		$changed  = array();
		foreach ( self::recommended() as $option => $row ) {
			$now = get_option( $option );
			if ( (string) $now === $row[0] ) continue;
			if ( ! array_key_exists( $option, $previous ) ) $previous[ $option ] = $now;
			update_option( $option, $row[0] );
			$changed[] = $option;
		}
		update_option( self::PREVIOUS, $previous, false );
		return $changed;
	}

	/** Vuelve a dejar los valores que había antes de «Aplicar recomendado». */
	public static function revert_recommended() {
		$previous = get_option( self::PREVIOUS, array() );
		$changed  = array();
		foreach ( is_array( $previous ) ? $previous : array() as $option => $value ) {
			if ( ! array_key_exists( $option, self::recommended() ) ) continue;
			update_option( $option, $value );
			$changed[] = $option;
		}
		delete_option( self::PREVIOUS );
		return $changed;
	}
}
