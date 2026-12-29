<?php
defined( 'ABSPATH' ) || exit;

/**
 * Las claves que puede haber dentro de un contenido (campos personalizados, texto, ajustes de widgets): un solo filtro,
 * recursivo, por el nombre del dato y por la forma del valor (decisión D-0070: una clave nunca sale a la vista, ni en
 * el chat ni por el MCP). Lo usan `content-edit`, `content-blocks`, `content-media`, `menus` y `widgets`:
 *
 * - level(): ¿ese nombre de campo guarda una clave? 2, seguro («api_key», «contraseña»); 1, puede («clave», «key_features»,
 *   «pin_color»: además el valor tiene que poder ser una, could_be() para taparlo y looks() para no copiarlo); 0, no.
 *   name() es «2 o 1»; sure(), sólo 2. En inglés y en español, con cualquier separador o pegado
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
	/** De ésas, las que también son palabras de todos los días: solas no bastan. */
	const MAYBE = array( 'clave', 'claves', 'contra', 'llave', 'llaves', 'secreto', 'secretos', 'licencia', 'licencias', 'license', 'licence', 'pin', 'nip', 'auth', 'salt', 'nonce', 'signature', 'cookie', 'key', 'keys' );
	/** Con una de éstas al lado, ya no hay duda («clave_wifi», «google_key», «llave_privada»). */
	const WITH  = '/^(api|access|acceso|private|privad[ao]|secret|secret[ao]|map|maps|mapas?|app|client|cliente|server|servidor|web|webhook|encryption|google|stripe|consumer|wifi|wi|admin|usuario|user|login|smtp|mail|correo|ftp|ssh|db|bd|banco|cajero|tarjeta|cvv|caja|alarma|security|recaptcha|gateway|paypal|mercadopago|openai|plugin|software)$/';
	/** De qué es la clave, en un texto («clave del wifi», «pin de la alarma»). */
	const OF = '(?:\s+(?:del?|de\s+la|para|la|el|tu|su|wi-?fi|red|internet|acceso|entrada|usuario|correo|caja|alarma|cajero|tarjeta|banco|sitio|portal|admin)){0,4}';
	/** Palabras normales que llevan una de ésas pegada. */
	const PLAIN = '/^(clavel(es)?|conclaves?|enclaves?|autoclaves?|esclavas?|key(words?|notes?|boards?|frames?|chains?)|monkeys?|turkeys?|hockey|jockeys?|whiskey|donkeys?|passages?|passengers?|passions?|passports?|compass|tokeniz\w*)$/';
	/** Nombres enteros que llevan esas palabras y no son claves. */
	const OPEN  = '/^(meta_?key|max_tokens|(prompt|completion|input|output|total)_tokens|publishable_key|public_key|site_key|recaptcha_site_key|primary_key|sort_?key|order_key|cache_key|tokens_count)$/i';

	/** ¿El nombre de ese dato dice que guarda, o puede guardar, una clave? */
	public static function name( $key ) {
		return self::level( $key ) > 0;
	}

	/** ¿El nombre solo ya lo dice, sin mirar el valor? */
	public static function sure( $key ) {
		return 2 === self::level( $key );
	}

	private static function level( $key ) {
		$key = trim( (string) $key );
		if ( '' === $key || is_numeric( $key ) || preg_match( self::OPEN, ltrim( $key, '_' ) ) ) {
			return 0;
		}
		$plain = strtr( $key, array( 'ñ' => 'n', 'Ñ' => 'N', 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U' ) );
		$plain = strtolower( (string) preg_replace( '/([a-z0-9])([A-Z])/', '$1_$2', $plain ) );
		$words = array_values( array_filter( preg_split( '/[^a-z0-9]+/', $plain ), 'strlen' ) );
		$level = 0;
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
			if ( in_array( $word, self::MAYBE, true ) ) {
				// «license_key», «auth_salt»; un «map_pin» es el alfiler de un mapa.
				$near  = array_filter( $words, function ( $w ) use ( $word ) { return preg_match( self::WITH, $w ) && ( 'pin' !== $word || ! preg_match( '/^(maps?|mapas?|web|app|plugin|google)$/', $w ) ); } );
				$level = $near || count( array_intersect( $words, self::MAYBE ) ) > 1 ? 2 : 1;
				if ( 2 === $level ) {
					return 2;
				}
				continue;
			}
			if ( in_array( $word, self::WORDS, true ) || preg_match( '/^claves?|claves?$|passw|contrasen|secret|token|credential|credencial|apikey|^key(api|secret|access|map)|(api|access|private|secret|map|maps|license|app|auth|client|server|web|encryption|google|stripe|consumer)keys?$/', $word ) ) {
				return 2;
			}
		}
		return $level;
	}

	/** Con un nombre dudoso: ¿ese valor puede ser una clave? No lo es un texto con espacios, un color, un folio («LC-2026-114») ni, si se llama «key» o «pin», una palabra. */
	private static function could_be( $value, $key ) {
		$value = trim( (string) $value );
		if ( self::is_switch( $value ) || preg_match( '/\s|^#[0-9A-Fa-f]{3,8}$|^[A-Z]{1,5}-?\d[\d-]*$/', $value ) ) {
			return self::value( $value );
		}
		return ! preg_match( '/^(?:.*[_-])?(?:keys?|pin|salt|signature|cookie)(?:[_-].*)?$/i', (string) $key ) || self::looks( $value, $key );
	}

	/** Con un nombre dudoso: ¿ese valor parece una clave? (Letras y números juntos; en un «pin» o «nip», sólo números.) */
	private static function looks( $value, $key ) {
		$value = trim( (string) $value );
		if ( self::value( $value ) ) {
			return true;
		}
		if ( preg_match( '/^\d{3,10}$/', $value ) ) {
			return 1 === preg_match( '/(^|[^a-z])(pin|nip|contra)([^a-z]|$)/i', (string) $key );
		}
		if ( preg_match( '/\s|^#[0-9A-Fa-f]{3,8}$|^\d{4}-\d{2}-\d{2}|^[A-Z]{1,5}-?\d[\d-]*$|^\d+[A-Za-z]{1,3}$|^[A-Za-z]+([-_][A-Za-z]+)*[-_]\d+$/', $value ) ) {
			return false;
		}
		return strlen( $value ) >= 6 && preg_match( '/[A-Za-z]/', $value ) && preg_match( '/\d/', $value );
	}

	private static function is_switch( $value ) {
		return in_array( strtolower( trim( (string) $value ) ), array( '', '0', '1', 'yes', 'no', 'on', 'off', 'si', 'sí', 'true', 'false' ), true );
	}

	/** ¿Ese valor, con ese nombre, se tapa? */
	private static function hides( $value, $key ) {
		$level = self::level( $key );
		return 2 === $level || ( 1 === $level && self::could_be( $value, $key ) );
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
			'/(?<![A-Za-z0-9])(?:(?:sk[_-]|glpat-|(?:rk|whsec|hf|npm|shpat|shpss|dop_v1)_)[A-Za-z0-9_-]{12,}|re_[A-Za-z0-9]{8,}_[A-Za-z0-9]{8,}|gh[opusr]_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{20,}|xox[abeprs]-[A-Za-z0-9-]{10,}|(?:AKIA|ASIA)[0-9A-Z]{12,}|AIza[0-9A-Za-z_-]{20,}|APP_USR-[A-Za-z0-9-]{8,}|TEST-\d{8,}[A-Za-z0-9-]*|SG\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}|EAA[A-Za-z0-9]{30,}|ya29\.[A-Za-z0-9_-]{20,}|[ps]k\.eyJ[A-Za-z0-9_.-]+|eyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]*)/' => self::MASK,
			'/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?(?:-----END [A-Z ]*PRIVATE KEY-----|$)/s' => self::MASK,
			// «mysql://usuario:clave@servidor» y «https://usuario:clave@sitio».
			'#(\b[a-z][a-z0-9+.-]*://[^\s/:@"\'<>]*:)[^\s/@"\'<>]+(?=@)#i' => '$1' . self::MASK,
			// Los avisos automáticos: quien tiene la dirección puede escribir ahí.
			'#(\bhttps?://(?:hooks\.[^\s/"\'<>]+|discord(?:app)?\.com/api/webhooks)/)[^\s"\'<>?]+#i' => '$1' . self::MASK,
			// «?token=…», «&api_key=…».
			'/([?&](?:amp;|#0?38;)?(?:access_?token|token|api_?key|key|secret|client_secret|sig|signature|password|passwd|pwd|pass|auth)=)[^\s&"\'<>#\[]{4,}/i' => '$1' . self::MASK,
			// «contra: 1234», «password = casa2020», «la contraseña del wifi es casa2020»: sólo si lo que sigue lleva números
			// (no «contraseña: la de siempre»).
			'/(\b(?:(?:contrase(?:ñ|n|ni)as?|password)(?:\s+(?!es\b|is\b)\p{L}+){0,4}|(?:contra|passwd|pass|pwd|nip|pin|token|secret|api[ _-]?key)' . self::OF . ')\s*(?:[:=]|\bes\b:?|\bis\b:?)\s*)(?=[^\s<"\']*\d)[^\s<"\'\[]{4,}/iu' => '$1' . self::MASK,
			// «clave: perro99»: letras y números juntos. Un folio («Clave: TX-200», «Clave del producto: 4500») no lo es.
			'/(\b(?i:(?:claves?|llaves?)' . self::OF . ')\s*(?:[:=]|\bes\b:?)\s*)(?=[^\s<"\']*[a-z])(?=[^\s<"\']*\d)(?!\d+[a-z]{1,3}\b)[A-Za-z\d][^\s<"\'\[,;]{5,}/u' => '$1' . self::MASK,
			// «clave del wifi: 12345678»: con para qué es, bastan los números.
			'/(\b(?:claves?|llaves?)\s+(?:de\s+la\s+|del?\s+)?(?:wi-?fi|acceso|red|internet|usuario|correo|caja|alarma|cajero|tarjeta|banco)\s*(?:[:=]|\bes\b:?)\s*)(?=[^\s<"\']*\d)[^\s<"\'\[]{4,}/iu' => '$1' . self::MASK,
		);
		foreach ( $all as $pattern => $with ) {
			$done = preg_replace( $pattern, $with, $text );
			$text = is_string( $done ) ? $done : $text;
		}
		// Una clave con su nombre dentro del texto: `"api_key":"…"` (JSON, también con sus comillas escapadas, y los datos de
		// un bloque) y `api_key="…"` (un código corto o una etiqueta).
		foreach ( array( '/(?<open>(?<slash>\\\\{0,7})"(?<key>[\p{L}\p{N}_ .-]{2,60})\k<slash>"\s*:\s*\k<slash>")(?<value>[^"]+?)(?=\k<slash>")/u', '/(?<open>(?<slash>\\\\{0,7})"(?<key>[\p{L}\p{N}_ .-]{2,60})\k<slash>"\s*:\s*)(?<value>\d{3,})(?=\s*[,}])/u', '/(?<open>(?<![\w-])(?<key>[A-Za-z][\w-]{1,59})\s*=\s*(?<q>["\']))(?<value>[^"\']+)(?=\k<q>)/' ) as $pattern ) {
			$done = preg_replace_callback(
				$pattern,
				function ( $m ) {
					if ( false !== strpos( $m['value'], self::MASK ) || self::is_switch( $m['value'] ) ) {
						return $m[0];
					}
					$level = self::level( $m['key'] );
					$quote = ctype_digit( $m['value'] ) && isset( $m['slash'] ) && '"' !== substr( $m['open'], -1 ) ? $m['slash'] . '"' : '';
					return 2 === $level || ( 1 === $level && self::looks( $m['value'], $m['key'] ) ) ? $m['open'] . $quote . self::MASK . $quote : $m[0];
				},
				$text
			);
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
			if ( $value && self::sure( $key ) ) {
				return true;
			}
			foreach ( $value as $k => $item ) {
				if ( self::holds( $item, is_int( $k ) ? $key : $k ) ) {
					return true;
				}
			}
			return false;
		}
		if ( null === $value || is_bool( $value ) || '' === trim( (string) $value ) ) {
			return false;
		}
		return self::hides( $value, $key ) || self::value( $value );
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
			if ( $depth > 20 || ( $names && $value && self::sure( $key ) ) ) {
				return self::MASK;
			}
			$out = array();
			foreach ( $value as $k => $item ) {
				$out[ $k ] = self::filter( $item, is_int( $k ) ? $key : $k, $names, $depth + 1 );
			}
			return $out;
		}
		if ( ! is_scalar( $value ) || is_bool( $value ) || '' === (string) $value ) {
			return $value;
		}
		if ( $names && ( self::hides( $value, $key ) || self::value( $value ) ) ) {
			$text = self::hides( $value, $key ) ? self::MASK : self::text( $value );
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
		$level = self::is_switch( $value ) ? 0 : self::level( $key );
		return 2 === $level || ( 1 === $level && self::looks( $value, $key ) ) || self::value( $value ) ? array( null, 1 ) : array( $value, 0 );
	}

	/** ¿El dato entero es una clave, o es un JSON que lleva alguna? (Un texto largo que la menciona no: su dueño puede reescribirlo.) */
	public static function whole( $value, $key = '' ) {
		$data = is_string( $value ) && preg_match( '/^\s*[\[{]/', $value ) ? json_decode( $value, true ) : null;
		return is_array( $data ) ? self::holds( $data, $key ) : self::MASK === self::filter( $value, $key );
	}

	/** ¿Ese dato trae una clave tapada? Guardarlo borraría la clave de verdad. `$stars`: también tapada con «******». */
	public static function masked( $value, $stars = true ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				if ( self::masked( $item, $stars ) ) {
					return true;
				}
			}
			return false;
		}
		return is_scalar( $value ) && ( false !== strpos( (string) $value, self::MASK ) || ( $stars && preg_match( '/^\*{6}$|[:=]\s*["\']?\*{6}(?!\*)/', (string) $value ) ) );
	}

	const MASKED = 'Eso trae «' . self::MASK . '», que es donde te tapé una clave: si lo guardo así, la clave de verdad se pierde. Cambia sólo la parte que no la lleva. No cambié nada.';
}
