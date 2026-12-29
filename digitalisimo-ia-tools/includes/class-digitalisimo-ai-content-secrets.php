<?php
defined( 'ABSPATH' ) || exit;

/**
 * Las claves que puede haber dentro de un contenido (campos personalizados, texto, ajustes de widgets): un solo filtro,
 * recursivo, por el nombre del dato y por la forma del valor (decisión D-0070: una clave nunca sale a la vista, ni en
 * el chat ni por el MCP). Lo usan `content-edit`, `content-blocks`, `content-media`, `menus` y `widgets`:
 *
 * - name(): ¿ese nombre de campo guarda una clave? En inglés y en español, con cualquier separador o pegado
 *   («claveapi», «ClaveWifi», «wifi_pass», «passwd1»). «palabra_clave» y «focus_keyword» (el SEO) no lo son.
 * - text(): el mismo texto con cada clave tapada (MASK).
 * - value(): ¿el valor entero es una clave? Además de lo que tapa text(), una cadena larga al azar; un UUID, una
 *   dirección o un nombre con guiones no lo son.
 * - filter(): todo un dato (listas dentro de listas) con lo suyo tapado. holds(): ¿lleva alguna?
 *
 * Lo tapado nunca se vuelve a guardar: quien escribe rechaza un texto que trae la MASK (masked()).
 */
final class Digitalisimo_AI_Content_Secrets {
	const MASK = '[clave oculta]';
	/** Palabras que, sueltas en el nombre de un dato, dicen que es una clave. */
	const WORDS = array( 'clave', 'claves', 'contrasena', 'contrasenas', 'contrasenia', 'contrasenias', 'contra', 'llave', 'llaves', 'secreto', 'secretos', 'secret', 'secrets', 'credencial', 'credenciales', 'credential', 'credentials', 'licencia', 'licencias', 'license', 'licence', 'pin', 'nip', 'cvv', 'cvc', 'pwd', 'pass', 'psw', 'passwd', 'password', 'passwords', 'passphrase', 'passcode', 'token', 'tokens', 'auth', 'authorization', 'bearer', 'hmac', 'salt', 'nonce', 'signature', 'cookie', 'key', 'keys', 'apikey' );
	/** Palabras normales que llevan una de ésas pegada. */
	const PLAIN = '/^(clavel(es)?|conclaves?|enclaves?|autoclaves?|esclavas?|key(words?|notes?|boards?|frames?|chains?)|monkeys?|turkeys?|hockey|jockeys?|whiskey|donkeys?|passages?|passengers?|passions?|passports?|compass|tokeniz\w*)$/';
	/** Nombres enteros que llevan esas palabras y no son claves. */
	const OPEN  = '/^(meta_?key|max_tokens|(prompt|completion|input|output|total)_tokens|publishable_key|public_key|site_key|recaptcha_site_key|primary_key|sort_?key|order_key|cache_key|tokens_count)$/i';

	/** ¿El nombre de ese dato dice que guarda una clave? */
	public static function name( $key ) {
		$key = trim( (string) $key );
		if ( '' === $key || is_numeric( $key ) || preg_match( self::OPEN, ltrim( $key, '_' ) ) ) {
			return false;
		}
		$plain = strtr( $key, array( 'ñ' => 'n', 'Ñ' => 'N', 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U' ) );
		$plain = strtolower( (string) preg_replace( '/([a-z0-9])([A-Z])/', '$1_$2', $plain ) );
		$words = array_values( array_filter( preg_split( '/[^a-z0-9]+/', $plain ), 'strlen' ) );
		foreach ( $words as $i => $word ) {
			$word = (string) preg_replace( '/\d+$/', '', $word );
			if ( '' === $word || preg_match( self::PLAIN, $word ) ) {
				continue;
			}
			// La palabra clave del SEO: «palabra_clave», «palabras-clave», «frase_clave».
			if ( preg_match( '/^claves?$/', $word ) && $i > 0 && preg_match( '/^(palabras?|frases?)$/', $words[ $i - 1 ] ) ) {
				continue;
			}
			if ( preg_match( '/^(palabras?|frases?)claves?$/', $word ) ) {
				continue;
			}
			if ( in_array( $word, self::WORDS, true ) || preg_match( '/^claves?|claves?$|passw|contrasen|secret|token|credential|credencial|apikey|^key(api|secret|access|map)|(api|access|private|secret|map|maps|license|app|auth|client|server|web|encryption|google|stripe|consumer)keys?$/', $word ) ) {
				return true;
			}
		}
		return false;
	}

	/** El texto con cada clave tapada; lo demás, tal cual. */
	public static function text( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return $text;
		}
		$text = str_replace( '[clave oculta]', self::MASK, (string) Digitalisimo_AI_Assistant_Tools::scrub( $text ) );
		$all  = array(
			// Lo que cada proveedor le pone al principio a sus claves.
			'/(?<![A-Za-z0-9])(?:(?:sk|rk|whsec|hf|npm|shpat|shpss|glpat|dop_v1)[_-][A-Za-z0-9_-]{12,}|re_[A-Za-z0-9]{8,}_[A-Za-z0-9]{8,}|gh[opusr]_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{20,}|xox[abeprs]-[A-Za-z0-9-]{10,}|(?:AKIA|ASIA)[0-9A-Z]{12,}|AIza[0-9A-Za-z_-]{20,}|APP_USR-[A-Za-z0-9-]{8,}|TEST-\d{8,}[A-Za-z0-9-]*|SG\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}|EAA[A-Za-z0-9]{30,}|ya29\.[A-Za-z0-9_-]{20,}|[ps]k\.eyJ[A-Za-z0-9_.-]+|eyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]*)/' => self::MASK,
			'/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?(?:-----END [A-Z ]*PRIVATE KEY-----|$)/s' => self::MASK,
			// «mysql://usuario:clave@servidor» y «https://usuario:clave@sitio».
			'#(\b[a-z][a-z0-9+.-]*://[^\s/:@"\'<>]*:)[^\s/@"\'<>]+(?=@)#i' => '$1' . self::MASK,
			// Los avisos automáticos: quien tiene la dirección puede escribir ahí.
			'#(\bhttps?://(?:hooks\.[^\s/"\'<>]+|discord(?:app)?\.com/api/webhooks)/)[^\s"\'<>?]+#i' => '$1' . self::MASK,
			// «?token=…», «&api_key=…».
			'/([?&](?:amp;|#0?38;)?(?:access_?token|token|api_?key|key|secret|client_secret|sig|signature|password|passwd|pwd|pass|auth)=)[^\s&"\'<>#\[]{4,}/i' => '$1' . self::MASK,
			// «contra: 1234», «password = casa2020»: sólo si lo que sigue lleva números (no «contraseña: la de siempre»).
			'/(\b(?:contrase(?:ñ|n|ni)as?|contra|password|passwd|pass|pwd|nip|pin|token|secret|api[ _-]?key)\s*[:=]\s*)(?=[^\s<"\']*\d)[^\s<"\'\[]{4,}/iu' => '$1' . self::MASK,
		);
		foreach ( $all as $pattern => $with ) {
			$done = preg_replace( $pattern, $with, $text );
			$text = is_string( $done ) ? $done : $text;
		}
		// Un número de tarjeta de pago (con su dígito de control).
		$done = preg_replace_callback(
			'/(?<![\w.\/-])[3-6]\d{3}(?:[ -]?\d{4}){2}[ -]?\d{2,4}(?![\w\/-])/',
			function ( $m ) {
				$digits = (string) preg_replace( '/\D/', '', $m[0] );
				return self::luhn( $digits ) ? self::MASK : $m[0];
			},
			$text
		);
		return is_string( $done ) ? $done : $text;
	}

	private static function luhn( $digits ) {
		$sum = 0;
		foreach ( str_split( strrev( $digits ) ) as $i => $d ) {
			$d    = (int) $d * ( $i % 2 ? 2 : 1 );
			$sum += $d > 9 ? $d - 9 : $d;
		}
		return strlen( $digits ) >= 14 && 0 === $sum % 10;
	}

	/** ¿El valor entero es una clave, o lleva alguna? */
	public static function value( $value ) {
		if ( ! is_scalar( $value ) || is_bool( $value ) ) {
			return false;
		}
		$value = trim( (string) $value );
		if ( self::text( $value ) !== $value ) {
			return true;
		}
		// Una cadena larga al azar: sin espacios, con letras y números. No es: una dirección, un archivo, un UUID, ni
		// palabras unidas con guiones («guia-para-elegir-tu-boiler-2026»).
		if ( ! preg_match( '/^(?=.*[A-Za-z])(?=.*[0-9])[A-Za-z0-9_\-.=+\/]{32,}$/', $value ) ) {
			return false;
		}
		if ( preg_match( '#^(https?:)?//|^[\w.\-]+(/[\w.\-]+)*\.[a-z0-9]{2,5}$#i', $value ) || preg_match( '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $value ) ) {
			return false;
		}
		$random = 0;
		foreach ( preg_split( '#[-_./=+]+#', $value ) as $part ) {
			$random += preg_match( '/[A-Za-z]/', $part ) && preg_match( '/\d/', $part ) || preg_match( '/^[A-Za-z]{16,}$/', $part ) ? strlen( $part ) : 0;
		}
		return $random >= 16;
	}

	/** ¿Ese dato (con lo que tenga adentro) lleva alguna clave, por su nombre o por su valor? */
	public static function holds( $value, $key = '' ) {
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( is_array( $value ) ) {
			if ( $value && self::name( $key ) ) {
				return true;
			}
			foreach ( $value as $k => $item ) {
				if ( self::holds( $item, is_int( $k ) ? '' : $k ) ) {
					return true;
				}
			}
			return false;
		}
		if ( null === $value || is_bool( $value ) || '' === trim( (string) $value ) ) {
			return false;
		}
		return self::name( $key ) || self::value( $value );
	}

	/**
	 * Un dato con sus claves tapadas. `$names` falso: sólo por la forma del valor (lo que arma una herramienta, cuyas
	 * claves son suyas y no del sitio).
	 */
	public static function filter( $value, $key = '', $names = true, $depth = 0 ) {
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( is_array( $value ) ) {
			if ( $depth > 20 || ( $names && $value && self::name( $key ) ) ) {
				return self::MASK;
			}
			$out = array();
			foreach ( $value as $k => $item ) {
				$out[ $k ] = self::filter( $item, is_int( $k ) ? '' : $k, $names, $depth + 1 );
			}
			return $out;
		}
		if ( ! is_scalar( $value ) || is_bool( $value ) || '' === (string) $value ) {
			return $value;
		}
		if ( $names && ( self::name( $key ) || self::value( $value ) ) ) {
			$text = self::name( $key ) ? self::MASK : self::text( $value );
			return $text === (string) $value ? self::MASK : $text;
		}
		return is_string( $value ) ? self::text( $value ) : $value;
	}

	/**
	 * Un dato sin sus claves, para copiarlo a otro lado: [lo que queda (null: nada), cuántas se quitaron]. Dentro de un
	 * dato con varias partes, la clave se deja vacía y lo demás sigue igual. Aquí el nombre no basta (un interruptor
	 * «usar_clave» = 1 no es una clave): el valor tiene que poder serlo.
	 */
	public static function strip( $value, $key = '' ) {
		if ( is_array( $value ) ) {
			$count = 0;
			foreach ( $value as $k => $item ) {
				list( $item, $n ) = self::strip( $item, is_int( $k ) ? $key : (string) $k );
				$value[ $k ]      = null === $item && $n ? '' : $item;
				$count           += $n;
			}
			return array( $value, $count );
		}
		if ( ! is_scalar( $value ) || is_bool( $value ) || '' === trim( (string) $value ) ) {
			return array( $value, 0 );
		}
		$could = ! in_array( strtolower( trim( (string) $value ) ), array( '0', '1', 'yes', 'no', 'on', 'off', 'si', 'sí', 'true', 'false' ), true );
		return $could && ( self::name( $key ) || self::value( $value ) ) ? array( null, 1 ) : array( $value, 0 );
	}

	/** ¿Ese texto trae una clave tapada? Guardarlo borraría la clave de verdad. */
	public static function masked( $value ) {
		if ( is_array( $value ) ) {
			return (bool) array_filter( $value, array( __CLASS__, 'masked' ) );
		}
		return is_scalar( $value ) && ( false !== strpos( (string) $value, self::MASK ) || '******' === (string) $value );
	}

	const MASKED = 'Eso trae «' . self::MASK . '», que es donde te tapé una clave: si lo guardo así, la clave de verdad se pierde. Cambia sólo la parte que no la lleva. No cambié nada.';
}
