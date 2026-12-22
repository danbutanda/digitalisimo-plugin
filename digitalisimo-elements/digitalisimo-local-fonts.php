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
 *   versión, o cuando la carpeta de subidas cambió de dirección), repasa UNA vez las familias de la opción: en cada
 *   hoja, las direcciones de `…/elementor/google-fonts/fonts/<archivo>` de otro sitio (otro host u otra ruta, o `http`
 *   con el sitio ya en `https`) pasan a ser relativas a la hoja (`../fonts/<archivo>`), si el archivo está en la
 *   carpeta. Una dirección relativa vale para cualquier dominio y esquema: no hay que volver a escribirla en el
 *   siguiente cambio de dominio, no va y viene en un sitio que responde por varios hosts y no estropea a otro sitio
 *   que comparta la carpeta de subidas (un staging enlazado a las subidas de producción). Las hojas que ya piden sus
 *   archivos al sitio de hoy no se tocan. Si el archivo no está (o la hoja falta y su dirección es de otro sitio), la
 *   familia se quita de la opción y el núcleo la vuelve a descargar en la visita siguiente.
 * - **La dirección de la hoja.** No se reescribe en la base: al leer la opción (`option__elementor_local_google_fonts`)
 *   la dirección de cada hoja que no es la de la carpeta de subidas en curso sale con la de hoy. Así un sitio que
 *   responde por dos hosts encola en cada uno la hoja de ese host, y nada se escribe en cada visita.
 * - Una hoja reescrita sube su `version` (el `?ver=` con que se encola), y sólo entonces (o al quitar una familia) se
 *   purgan las cachés de página conocidas, que guardan el HTML con la versión de antes.
 *
 * La huella es un resumen, no la dirección: el reemplazo de dominios de una migración cambia las direcciones guardadas
 * en la base, y con la dirección anotada la carpeta «de antes» pasaría a ser la de hoy sin haber repasado nada. Se
 * recuerdan hasta `KNOWN` carpetas; con más (un host inventado en cada petición), a lo sumo una pasada al día. De
 * `https` a `http` nunca se cambia nada. Lo que no se pudo escribir se reintenta al día siguiente, no en cada visita. Desde WP-CLI no
 * se repasa (escribiría las hojas con otro dueño): lo hace la primera visita.
 */
defined( 'ABSPATH' ) || exit;

final class Digitalisimo_Elements_Local_Fonts {
	/** Opción del núcleo: `[ familia => [ 'url' => hoja, 'version' => n ] ]` (`Google_Font::set_local_google_fonts()`). */
	const REGISTRY = '_elementor_local_google_fonts';

	/** Carpeta del núcleo dentro de la de subidas (`Google_Font::FOLDER_BASE`), con sus subcarpetas `css` y `fonts`. */
	const FOLDER = 'elementor/google-fonts';

	/** Opción por sitio, con carga automática: `<huella>:<s|h>,…|<reintentar desde>|<última pasada>` (carpetas ya repasadas). */
	const CHECKED = 'digitalisimo_elements_local_fonts_checked';

	/** Carpetas de subidas distintas que se recuerdan. */
	const KNOWN = 8;

	/** Segundos hasta reintentar lo que no se pudo escribir. */
	const RETRY = 86400;

	/** Una hoja más grande no es del núcleo (las suyas pesan unas decenas de KB): no se lee. */
	const MAX_BYTES = 2097152;

	/** @var bool */
	private static $initialized = false;

	/** @var bool La opción del núcleo se está leyendo tal cual está guardada. */
	private static $raw = false;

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
	 * las que no son de hoy (otro host u otra ruta, o `http` cuando hoy es `https`); no lee el disco ni escribe nada.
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
			if ( self::foreign( $data['url'], $expected ) ) {
				$fonts[ $name ]['url'] = $expected;
			}
		}

		return $fonts;
	}

	/**
	 * `wp_loaded`: si la carpeta de subidas no es una de las ya repasadas, repasa las hojas de las familias de la opción
	 * del núcleo. Con la huella al día (todas las visitas menos una) sólo lee dos opciones con carga automática.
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
		list( $known, $retry, $last ) = self::known();
		if ( isset( $known[ $print ] ) && ( 's' === $known[ $print ] || ! $secure ) ) {
			if ( 0 === $retry || time() < $retry ) {
				return;
			}
		} elseif ( ! isset( $known[ $print ] ) && count( $known ) >= self::KNOWN && time() - $last < self::RETRY ) {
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
				// La opción apunta a otro sitio y la hoja no está en esta carpeta: el núcleo la descarga otra vez. Una
				// hoja que no se lee (un enlace, o demasiado grande para ser del núcleo) no se toca.
				$moved = isset( $data['url'] ) && is_string( $data['url'] ) && self::foreign( $data['url'], $url . '/css/' . $name . '.css' );
				if ( $moved && ! file_exists( $file ) ) {
					if ( $writable ) {
						$dropped[] = $name;
					} else {
						$failed = true;
					}
				}
				continue;
			}

			list( $rewritten, $missing ) = self::rewrite( $css, $dir . '/fonts/', $url . '/fonts/' );
			if ( $missing ) {
				// Pide archivos a otro sitio y no están en esta carpeta: reescribirla daría un 404. Se descarga otra vez.
				if ( $writable && @unlink( $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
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
	 * Lo demás (las del sitio de hoy, otras rutas, direcciones ya relativas, `data:`) no se toca.
	 *
	 * @return array{0: string, 1: bool} La hoja y si pide a otro sitio algún archivo que no está en la carpeta.
	 */
	private static function rewrite( string $css, string $fonts_dir, string $fonts_url ): array {
		$missing = false;
		$pattern = '~^(?:[a-z][a-z0-9+.\-]*:)?//[^/?#]+(?:/[^?#]*)?/' . preg_quote( self::FOLDER, '~' ) . '/fonts/([A-Za-z0-9][A-Za-z0-9._\-]*)$~i';
		$fixed   = preg_replace_callback(
			'~url\(\s*([\'"]?)([^\'")\s]+)\1\s*\)~i',
			static function ( $match ) use ( $pattern, $fonts_dir, $fonts_url, &$missing ) {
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

	/** Escribe la hoja de una vez (temporal y `rename`); si la carpeta no deja, sobre el propio archivo. */
	private static function write( string $file, string $css ): bool {
		$tmp = $file . '.' . getmypid() . '.tmp';
		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
		if ( false !== @file_put_contents( $tmp, $css, LOCK_EX ) ) {
			if ( @rename( $tmp, $file ) ) {
				return true;
			}
			@unlink( $tmp );
		}
		return self::writable( $file ) && false !== @file_put_contents( $file, $css, LOCK_EX );
		// phpcs:enable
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
	 * Las carpetas ya repasadas, la fecha de reintento (0: ninguno pendiente) y cuándo empezó la última pasada.
	 *
	 * @return array{0: array<string, string>, 1: int, 2: int}
	 */
	private static function known(): array {
		$parts = explode( '|', (string) get_option( self::CHECKED, '' ) ) + array( '', '', '' );
		$known = array();
		foreach ( explode( ',', $parts[0] ) as $item ) {
			if ( preg_match( '/^([0-9a-f]{32}):([sh])$/', $item, $found ) ) {
				$known[ $found[1] ] = $found[2];
			}
		}

		return array( $known, max( 0, (int) $parts[1] ), max( 0, (int) $parts[2] ) );
	}

	/**
	 * Anota las carpetas repasadas (las últimas `KNOWN`), desde cuándo reintentar si algo quedó pendiente (0: nada) y
	 * la hora de esta pasada.
	 */
	private static function remember( array $known, int $retry ): void {
		$items = array();
		foreach ( array_slice( $known, -self::KNOWN, null, true ) as $print => $scheme ) {
			$items[] = $print . ':' . $scheme;
		}
		update_option( self::CHECKED, implode( ',', $items ) . '|' . $retry . '|' . time(), true );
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
