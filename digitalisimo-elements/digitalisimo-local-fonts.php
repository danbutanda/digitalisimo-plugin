<?php
/**
 * Fuentes de Google locales que apuntan a otro sitio (bug de producción: un sitio que cambió de dominio dejó de mostrar
 * sus fuentes en todas las páginas).
 *
 * El núcleo descarga cada familia una vez (`Elementor\Core\Files\Fonts\Google_Font::fetch_font_data()`): guarda los
 * `.woff2` en `uploads/elementor/google-fonts/fonts/`, escribe la hoja `uploads/elementor/google-fonts/css/<familia>.css`
 * con la dirección ABSOLUTA de cada archivo (la de la carpeta de subidas de ese momento) y anota la dirección absoluta
 * de la hoja en la opción `_elementor_local_google_fonts`. Nunca las vuelve a mirar: mientras la opción tenga la
 * familia, encola esa hoja. Al cambiar de dominio (una migración, «Migrar», un cambio de `siteurl`), el reemplazo de
 * direcciones de la base corrige la opción, pero las hojas son archivos: siguen pidiendo los `.woff2` al dominio viejo,
 * que redirige al nuevo, y el navegador bloquea una fuente de otro origen (CORS). El núcleo sólo lo resuelve en su
 * herramienta «Reemplazar URL», borrando todas las fuentes para descargarlas otra vez.
 *
 * Qué hace esta clase, sin editar nada de `elementor/`:
 * - **La hoja.** En `wp_loaded` (con los filtros de `upload_dir` de los demás plugins ya puestos) compara la huella de
 *   la carpeta de subidas en curso con las ya repasadas (opción con carga automática): si está, no hay nada más que
 *   hacer, sin tocar el disco; un sitio sin fuentes locales ni siquiera la anota. Si no está (la primera vez con esta
 *   versión, o cuando la carpeta de subidas cambió de dirección), repasa las familias de la opción: en cada
 *   hoja, las direcciones de `…/elementor/google-fonts/fonts/<archivo>` de otro sitio (otro host u otra ruta, o `http`
 *   con el sitio ya en `https`) pasan a ser relativas a la hoja (`../fonts/<archivo>`), si el archivo está en la
 *   carpeta. Una dirección relativa vale para cualquier dominio y esquema: no hay que volver a escribirla en el
 *   siguiente cambio de dominio, no va y viene en un sitio que responde por varios hosts y no estropea a otro sitio
 *   que comparta la carpeta de subidas (un staging enlazado a las subidas de producción). Las hojas que ya piden sus
 *   archivos al sitio de hoy no se tocan, ni lo que está dentro de un comentario. La hoja se escribe entera en un
 *   temporal de la misma carpeta y se cambia con `rename()`: si algo falla, queda como estaba. Si el archivo de la
 *   fuente no está en la carpeta, la familia se quita de la opción de ESTE sitio y el núcleo la vuelve a descargar en
 *   la visita siguiente; el archivo de la hoja nunca se borra (puede ser también de otro sitio).
 * - **Hojas que reaparecen.** Una hoja con direcciones absolutas puede volver después de la pasada: una ida y vuelta
 *   staging → producción, un rsync, una restauración de archivos, o el propio núcleo al descargar otra vez una familia
 *   en otro sitio que comparte la carpeta. Como mucho una vez al día (nunca en cada visita) se miran las fechas de la
 *   carpeta `css` y de las hojas de las familias anotadas (un `stat` por archivo, sin leerlos): si alguna cambió
 *   después de la última pasada, se repasa otra vez.
 * - **La dirección de la hoja.** No se reescribe en la base: al leer la opción (`option__elementor_local_google_fonts`)
 *   la dirección de cada hoja que no es la de la carpeta de subidas en curso sale con la de hoy, sólo si la hoja está
 *   en esa carpeta (una dirección que funciona y cuya hoja no está aquí no se cambia; sólo entonces hay un `stat`).
 *   Así un sitio que responde por dos hosts encola en cada uno la hoja de ese host, y nada se escribe en cada visita.
 * - Una hoja reescrita sube su `version` (el `?ver=` con que se encola), y sólo entonces (o al quitar una familia) se
 *   purgan las cachés de página conocidas, que guardan el HTML con la versión de antes.
 *
 * La huella es un resumen, no la dirección: el reemplazo de dominios de una migración cambia las direcciones guardadas
 * en la base, y con la dirección anotada la carpeta «de antes» pasaría a ser la de hoy sin haber repasado nada. Se
 * recuerdan hasta `KNOWN` carpetas; con más (un host inventado en cada petición), a lo sumo una pasada al día. De
 * `https` a `http` nunca se cambia nada. Una hoja que no está en la carpeta (o que no se lee) no se toca. Lo que no se pudo escribir se reintenta al día siguiente, no en cada visita. Desde WP-CLI no
 * se repasa (escribiría las hojas con otro dueño): lo hace la primera visita.
 */
defined( 'ABSPATH' ) || exit;

final class Digitalisimo_Elements_Local_Fonts {
	/** Opción del núcleo: `[ familia => [ 'url' => hoja, 'version' => n ] ]` (`Google_Font::set_local_google_fonts()`). */
	const REGISTRY = '_elementor_local_google_fonts';

	/** Carpeta del núcleo dentro de la de subidas (`Google_Font::FOLDER_BASE`), con sus subcarpetas `css` y `fonts`. */
	const FOLDER = 'elementor/google-fonts';

	/**
	 * Opción por sitio, con carga automática: `<huella>:<s|h>,…|<reintentar desde>|<última pasada>|<última mirada>`
	 * (carpetas ya repasadas; la mirada es el `stat` diario de las hojas).
	 */
	const CHECKED = 'digitalisimo_elements_local_fonts_checked';

	/** Carpetas de subidas distintas que se recuerdan. */
	const KNOWN = 8;

	/** Segundos hasta reintentar lo que no se pudo escribir, y entre dos miradas a las fechas de las hojas. */
	const RETRY = 86400;

	/** Una hoja más grande no es del núcleo (las suyas pesan unas decenas de KB): no se lee. */
	const MAX_BYTES = 2097152;

	/** @var bool */
	private static $initialized = false;

	/** @var bool La opción del núcleo se está leyendo tal cual está guardada. */
	private static $raw = false;

	/** @var array<string, bool> Hojas que están (o no) en la carpeta de subidas, vistas en esta petición. */
	private static $present = array();

	/** Idempotente. */
	public static function init(): void {
		if ( self::$initialized || ! function_exists( 'add_action' ) ) {
			return;
		}
		self::$initialized = true;
		add_action( 'wp_loaded', array( __CLASS__, 'check' ) );
		add_filter( 'option_' . self::REGISTRY, array( __CLASS__, 'today' ) );
	}

	/**
	 * `option__elementor_local_google_fonts`: la dirección de cada hoja, con la carpeta de subidas en curso. Sólo cambia
	 * las que no son de hoy (otro host u otra ruta, o `http` cuando hoy es `https`) y cuya hoja ESTÁ en la carpeta de
	 * subidas de hoy: si no está, la dirección guardada (que ya funcionaba) se deja. No escribe nada; el disco sólo se
	 * mira (un `stat` por hoja y petición) cuando la dirección guardada no es la de hoy.
	 *
	 * @param mixed $fonts Opción del núcleo.
	 * @return mixed
	 */
	public static function today( $fonts ) {
		if ( self::$raw || ! is_array( $fonts ) || ! $fonts ) {
			return $fonts;
		}
		$base = self::base();
		if ( null === $base ) {
			return $fonts;
		}
		foreach ( $fonts as $name => $data ) {
			if ( ! self::is_family( $name ) || ! is_array( $data ) || ! isset( $data['url'] ) || ! is_string( $data['url'] ) ) {
				continue;
			}
			$expected = $base[1] . '/css/' . $name . '.css';
			if ( self::foreign( $data['url'], $expected ) && self::present( $base[0] . '/css/' . $name . '.css' ) ) {
				$fonts[ $name ]['url'] = $expected;
			}
		}

		return $fonts;
	}

	/**
	 * `wp_loaded`: si la carpeta de subidas no es una de las ya repasadas, repasa las hojas de las familias de la opción
	 * del núcleo. Con la huella al día sólo lee dos opciones con carga automática; como mucho una vez al día mira además
	 * las fechas de las hojas (sin leerlas) y, si alguna cambió después de la última pasada, las repasa otra vez.
	 */
	public static function check(): void {
		if ( ! function_exists( 'get_option' ) || ( defined( 'WP_CLI' ) && WP_CLI ) || ( function_exists( 'wp_installing' ) && wp_installing() ) ) {
			return;
		}
		$fonts = self::registry( true );
		if ( ! $fonts ) {
			return;
		}
		$base = self::base();
		if ( null === $base ) {
			return;
		}
		list( $dir, $url )     = $base;
		$print                 = md5( self::place( $url ) );
		$secure                = self::secure( $url );
		list( $known, $retry, $last, $looked ) = self::known();
		$now                                   = time();
		if ( isset( $known[ $print ] ) && ( 's' === $known[ $print ] || ! $secure ) ) {
			if ( $retry > 0 ) {
				if ( $now < $retry ) {
					return;
				}
			} elseif ( $now - $looked < self::RETRY ) {
				return;
			} elseif ( ! self::touched( $dir, $fonts, $last ) ) {
				// La mirada del día: ninguna hoja cambió después de la última pasada. Se anota para no mirar hasta mañana.
				self::remember( $known, 0, $last );
				return;
			}
		} elseif ( ! isset( $known[ $print ] ) && count( $known ) >= self::KNOWN && $now - $last < self::RETRY ) {
			// Ya se recuerdan `KNOWN` carpetas: otra más (un host inventado en cada petición) espera un día.
			return;
		}

		// Se anota antes de empezar, con fecha de reintento: si la pasada se corta, no se repite en cada visita.
		$known[ $print ] = $secure ? 's' : 'h';
		self::remember( $known, time() + self::RETRY );

		list( $bumped, $dropped, $failed ) = self::repair( $fonts, $dir, $url );
		if ( $bumped || $dropped ) {
			// Sobre lo que la opción tiene AHORA (el núcleo pudo anotar otra familia mientras tanto), sólo lo que cambió.
			$fresh = self::registry( false );
			foreach ( $dropped as $name ) {
				unset( $fresh[ $name ] );
			}
			foreach ( $bumped as $name ) {
				if ( isset( $fresh[ $name ] ) && is_array( $fresh[ $name ] ) ) {
					$fresh[ $name ]['version'] = time();
				}
			}
			update_option( self::REGISTRY, $fresh );
			if ( is_callable( array( '\\Digitalisimo\\Elements\\Marca\\Package', 'purge_caches' ) ) ) {
				\Digitalisimo\Elements\Marca\Package::purge_caches();
			}
		}
		if ( ! $failed ) {
			self::remember( $known, 0 );
		}
	}

	/**
	 * Repasa las hojas de las familias: cuáles se reescribieron, cuáles hay que volver a descargar y si algo no se pudo.
	 *
	 * Nunca borra un archivo.
	 *
	 * @param array  $fonts Opción del núcleo, tal cual está guardada.
	 * @param string $dir   Carpeta `…/uploads/elementor/google-fonts` en el disco.
	 * @param string $url   Su dirección de hoy.
	 * @return array{0: string[], 1: string[], 2: bool}
	 */
	private static function repair( array $fonts, string $dir, string $url ): array {
		$bumped   = array();
		$dropped  = array();
		$failed   = false;
		$writable = self::writable( $dir . '/css' ) && self::writable( $dir . '/fonts' );

		foreach ( $fonts as $name => $data ) {
			if ( ! self::is_family( $name ) || ! is_array( $data ) ) {
				continue;
			}
			$file = $dir . '/css/' . $name . '.css';
			$css  = is_file( $file ) && ! is_link( $file ) && filesize( $file ) <= self::MAX_BYTES ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions

			if ( ! is_string( $css ) ) {
				// La hoja no está en la carpeta de subidas de hoy (o no se lee: un enlace, o demasiado grande para ser
				// del núcleo): no se toca nada, tampoco la dirección anotada, que puede estar funcionando.
				continue;
			}

			list( $rewritten, $missing ) = self::rewrite( $css, $dir . '/fonts/', $url . '/fonts/' );
			if ( $missing ) {
				// Pide archivos a otro sitio y no están en esta carpeta: reescribirla daría un 404. La familia sale de la
				// opción de este sitio y el núcleo la descarga otra vez (y escribe la hoja de nuevo). El archivo de la
				// hoja NO se borra: con la carpeta de subidas compartida es también la hoja de otro sitio.
				if ( $writable ) {
					$dropped[] = $name;
				} else {
					$failed = true;
				}
				continue;
			}
			if ( $rewritten !== $css ) {
				if ( self::write( $file, $rewritten ) ) {
					$bumped[] = $name;
				} else {
					$failed = true;
				}
			}
		}

		return array( $bumped, $dropped, $failed );
	}

	/**
	 * Las direcciones `url(…/elementor/google-fonts/fonts/<archivo>)` de otro sitio pasan a `url(../fonts/<archivo>)`.
	 * Lo demás (las del sitio de hoy, otras rutas, direcciones ya relativas, `data:`) no se toca, ni lo que está dentro
	 * de un comentario CSS (tampoco cuenta como archivo que falta).
	 *
	 * @return array{0: string, 1: bool} La hoja y si pide a otro sitio algún archivo que no está en la carpeta.
	 */
	private static function rewrite( string $css, string $fonts_dir, string $fonts_url ): array {
		$missing = false;
		$pattern = '~^(?:[a-z][a-z0-9+.\-]*:)?//[^/?#]+(?:/[^?#]*)?/' . preg_quote( self::FOLDER, '~' ) . '/fonts/([A-Za-z0-9][A-Za-z0-9._\-]*)$~i';
		$fixed   = preg_replace_callback(
			'~/\*.*?(?:\*/|\z)|url\(\s*([\'"]?)([^\'")\s]+)\1\s*\)~is',
			static function ( $match ) use ( $pattern, $fonts_dir, $fonts_url, &$missing ) {
				if ( 0 === strpos( $match[0], '/*' ) ) {
					return $match[0]; // un comentario entero (o sin cerrar, hasta el final): tal cual
				}
				$address = (string) preg_replace( '/[?#].*$/s', '', $match[2] );
				if ( ! preg_match( $pattern, $address, $file ) || ! self::foreign( $address, $fonts_url . $file[1] ) ) {
					return $match[0];
				}
				if ( ! is_file( $fonts_dir . $file[1] ) ) {
					$missing = true;
					return $match[0];
				}
				return 'url(' . $match[1] . '../fonts/' . $file[1] . $match[1] . ')';
			},
			$css
		);

		return array( is_string( $fixed ) ? $fixed : $css, $missing );
	}

	/**
	 * Escribe la hoja de una vez: el contenido completo en un temporal de la misma carpeta, se comprueba su tamaño y
	 * `rename()` lo pone en el lugar de la hoja. Si algo falla se borra el temporal y la hoja queda como estaba: nunca
	 * se escribe sobre la original (una escritura a medias la dejaría truncada).
	 */
	private static function write( string $file, string $css ): bool {
		$tmp = $file . '.' . getmypid() . '-' . substr( md5( uniqid( '', true ) ), 0, 8 ) . '.tmp';
		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
		$written = @file_put_contents( $tmp, $css, LOCK_EX );
		clearstatcache( true, $tmp );
		if ( strlen( $css ) === $written && @filesize( $tmp ) === $written ) {
			$mode = @fileperms( $file );
			if ( false !== $mode ) {
				@chmod( $tmp, $mode & 0777 );
			}
			if ( @rename( $tmp, $file ) ) {
				clearstatcache( true, $file );
				return true;
			}
		}
		if ( file_exists( $tmp ) ) {
			@unlink( $tmp );
		}
		return false;
		// phpcs:enable
	}

	/** ¿Cambió la carpeta `css` o la hoja de alguna familia después de `$since`? Sólo `stat`: no lee ni recorre nada. */
	private static function touched( string $dir, array $fonts, int $since ): bool {
		if ( self::stamp( $dir . '/css' ) >= $since ) {
			return true;
		}
		foreach ( $fonts as $name => $data ) {
			if ( self::is_family( $name ) && self::stamp( $dir . '/css/' . $name . '.css' ) >= $since ) {
				return true;
			}
		}

		return false;
	}

	/** La fecha más reciente de un archivo: la de su contenido o la de su inodo (un rsync o un tar conservan la primera). */
	private static function stamp( string $path ): int {
		clearstatcache( true, $path );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return max( (int) @filemtime( $path ), (int) @filectime( $path ) );
	}

	/** ¿Está la hoja en la carpeta? Una vez por archivo y petición. */
	private static function present( string $file ): bool {
		if ( ! isset( self::$present[ $file ] ) ) {
			self::$present[ $file ] = is_file( $file );
		}

		return self::$present[ $file ];
	}

	private static function writable( string $path ): bool {
		return function_exists( 'wp_is_writable' ) ? wp_is_writable( $path ) : is_writable( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/** La opción del núcleo: tal cual está guardada (`$raw`) o como la lee el núcleo, con las direcciones de hoy. */
	private static function registry( bool $raw ): array {
		$before    = self::$raw;
		self::$raw = $raw;
		try {
			$fonts = get_option( self::REGISTRY, array() );
		} finally {
			self::$raw = $before;
		}

		return is_array( $fonts ) ? $fonts : array();
	}

	/**
	 * La carpeta `…/uploads/elementor/google-fonts` en curso: ruta en el disco y dirección, o null si no se sabe.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	private static function base(): ?array {
		if ( ! function_exists( 'wp_get_upload_dir' ) ) {
			return null;
		}
		$uploads = wp_get_upload_dir();
		if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
			return null;
		}

		return array( rtrim( (string) $uploads['basedir'], '/\\' ) . '/' . self::FOLDER, rtrim( (string) $uploads['baseurl'], '/' ) . '/' . self::FOLDER );
	}

	/**
	 * Las carpetas ya repasadas, la fecha de reintento (0: ninguno pendiente), la de la última pasada y la de la última
	 * mirada a las fechas de las hojas.
	 *
	 * @return array{0: array<string, string>, 1: int, 2: int, 3: int}
	 */
	private static function known(): array {
		$parts = explode( '|', (string) get_option( self::CHECKED, '' ) ) + array( '', '', '', '' );
		$known = array();
		foreach ( explode( ',', $parts[0] ) as $item ) {
			if ( preg_match( '/^([0-9a-f]{32}):([sh])$/', $item, $found ) ) {
				$known[ $found[1] ] = $found[2];
			}
		}

		$last = max( 0, (int) $parts[2] );

		return array( $known, max( 0, (int) $parts[1] ), $last, '' === $parts[3] ? $last : max( 0, (int) $parts[3] ) );
	}

	/**
	 * Anota las carpetas repasadas (las últimas `KNOWN`), desde cuándo reintentar si algo quedó pendiente (0: nada), la
	 * hora de la última pasada (`$last`; sin él, ahora: se acaba de repasar) y la de esta mirada.
	 */
	private static function remember( array $known, int $retry, ?int $last = null ): void {
		$items = array();
		foreach ( array_slice( $known, -self::KNOWN, null, true ) as $print => $scheme ) {
			$items[] = $print . ':' . $scheme;
		}
		$now = time();
		update_option( self::CHECKED, implode( ',', $items ) . '|' . $retry . '|' . ( null === $last ? $now : $last ) . '|' . $now, true );
	}

	/** El núcleo nombra la hoja con `sanitize_key()` de la familia; otra clave no es suya y nunca arma una ruta. */
	private static function is_family( $name ): bool {
		return is_string( $name ) && 1 === preg_match( '/^[a-z0-9_\-]+$/', $name );
	}

	/** Host (en minúsculas) y ruta de una dirección, sin el esquema; una dirección sin host queda tal cual. */
	private static function place( string $url ): string {
		$url = (string) preg_replace( '#^[a-z][a-z0-9+.\-]*:(?=//)#i', '', trim( $url ) );
		if ( ! preg_match( '#^//([^/?\#]*)(.*)$#s', $url, $parts ) ) {
			return $url;
		}
		return '//' . strtolower( $parts[1] ) . $parts[2];
	}

	private static function secure( string $url ): bool {
		return 0 === stripos( ltrim( $url ), 'https:' );
	}

	/** ¿La dirección no es la de hoy? Otro host u otra ruta, o `http` cuando hoy es `https` (nunca al revés). */
	private static function foreign( string $url, string $expected ): bool {
		return self::place( $url ) !== self::place( $expected ) || ( self::secure( $expected ) && 0 === stripos( ltrim( $url ), 'http:' ) );
	}
}
