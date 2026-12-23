<?php
/**
 * Fuentes de Google locales que apuntan a otro dominio (bug de producción: en un sitio que cambió de dominio, las hojas
 * `uploads/elementor/google-fonts/css/<familia>.css` seguían pidiendo los `.woff2` al dominio viejo, que redirige al
 * nuevo, y el navegador bloqueaba las fuentes por CORS en todas las páginas).
 *
 * El núcleo (`Elementor\Core\Files\Fonts\Google_Font::fetch_font_data()` y `download_fonts()`) escribe en cada hoja la
 * dirección absoluta de cada archivo y anota la dirección absoluta de la hoja en `_elementor_local_google_fonts`; no
 * las vuelve a mirar. `Digitalisimo_Elements_Local_Fonts` (`digitalisimo-elements/digitalisimo-local-fonts.php`) repasa
 * las hojas una vez cuando la carpeta de subidas no es una de las ya repasadas, y entrega la dirección de cada hoja con
 * la carpeta de subidas en curso.
 *
 *   F1  la hoja con el host de otro sitio queda con direcciones relativas a la hoja (`../fonts/<archivo>`: valen en
 *       cualquier dominio) y con otra `version`; la dirección de la hoja sale con la de hoy aunque la opción guarde la
 *       vieja; la hoja que ya estaba bien no se toca; queda anotado con una huella que no lleva el dominio, y se purga
 *       la caché de página;
 *   F2  las visitas siguientes no leen el disco ni escriben nada;
 *   F3  otro cambio de dominio (con el reemplazo de direcciones de la migración aplicado a TODAS las opciones) se
 *       detecta: las hojas que quedaban con dirección absoluta pasan a relativas, las relativas no se vuelven a tocar;
 *   F4  si los archivos de la fuente no están en la carpeta, la familia se quita de la opción de este sitio para que el
 *       núcleo la descargue otra vez, y el archivo de la hoja NO se borra (puede ser de otro sitio); una hoja que no
 *       está en la carpeta de hoy no se toca: ni sale de la opción ni cambia su dirección, que ya funcionaba;
 *   F5  lo que no es una fuente local de otro sitio no se toca (`data:`, otro servidor, relativas, otra carpeta);
 *   F6  `http` deja de pedirse cuando el sitio ya es `https`; de `https` a `http` nunca, y la huella no va y viene;
 *   F7  un sitio sin fuentes locales no escribe nada ni calcula la carpeta de subidas;
 *   F8  una clave que no es del núcleo nunca arma una ruta;
 *   F9  lo que no se pudo escribir se reintenta pasado un día, no en cada visita;
 *   F10 `pro-elements.php` carga la clase, que se engancha en `wp_loaded` y en la lectura de la opción;
 *   F11 dos sitios con la MISMA carpeta de subidas (un staging enlazado a producción): el que llega después no le
 *       estropea las hojas al primero, que no vuelve a repasar;
 *   F12 un sitio que responde por dos hosts (la carpeta de subidas depende de la petición): la hoja no va y viene, cada
 *       host encola la hoja con su dirección y no se purga ni se escribe en cada visita; y con un host distinto en cada
 *       petición, a lo sumo una pasada al día;
 *   F13 una familia que el núcleo anota a mitad de la pasada no se pierde;
 *   F14 desde WP-CLI no se repasa;
 *   F15 una hoja con direcciones absolutas que REAPARECE después de la pasada (ida y vuelta staging → producción, un
 *       rsync, una restauración) se corrige: como mucho una vez al día se miran las fechas de las hojas (sin leerlas)
 *       y, si alguna cambió después de la última pasada, se repasa; si ninguna cambió no se lee nada, y ese mismo día
 *       no se vuelve a mirar; también vale la fecha del inodo (un rsync conserva la del contenido);
 *   F16 la hoja se escribe con un temporal y `rename()`: si la carpeta no deja crear el temporal, la hoja no se escribe
 *       encima (queda byte a byte como estaba) y se reintenta al día siguiente; no quedan temporales;
 *   F17 las `url()` dentro de un comentario CSS no se tocan ni cuentan como archivo que falta.
 *
 * Sin WordPress: opciones en memoria (con su filtro de lectura) y una carpeta de subidas temporal. Uso: php-wasm-cli
 * tests/elements-local-fonts-host.php. php-wasm sale con 0 aunque haya un error fatal: se juzga por la línea final.
 */
namespace Digitalisimo\Elements\Marca {
	// La purga de cachés de página que ya usa el paquete (`modules/digitalisimo-marca/class-package.php`).
	class Package { public static function purge_caches(): void { ++$GLOBALS['lf']['purged']; } }
}
namespace {
	require_once __DIR__ . '/fixtures/php74.php'; // PHP 7.4: polyfills de WordPress y reflexión abierta.
	define( 'ABSPATH', __DIR__ . '/' );

	$GLOBALS['lf_failures'] = array();
	$GLOBALS['lf']          = array( 'options' => array(), 'autoload' => array(), 'writes' => array(), 'actions' => array(), 'filters' => array(), 'uploads' => array(), 'upload_calls' => 0, 'purged' => 0, 'on_read' => null );
	function check_lf( $ok, $message ) { if ( ! $ok ) { $GLOBALS['lf_failures'][] = $message; echo 'FALLA: ' . $message . "\n"; } }
	// Como `get_option()`: el valor guardado pasa por el filtro `option_<nombre>`.
	function get_option( $name, $default = false ) {
		if ( is_callable( $GLOBALS['lf']['on_read'] ) ) {
			call_user_func( $GLOBALS['lf']['on_read'], $name );
		}
		if ( ! array_key_exists( $name, $GLOBALS['lf']['options'] ) ) {
			return $default;
		}
		$value = $GLOBALS['lf']['options'][ $name ];
		foreach ( $GLOBALS['lf']['filters'][ 'option_' . $name ] ?? array() as $callback ) {
			$value = call_user_func( $callback, $value );
		}
		return $value;
	}
	function update_option( $name, $value, $autoload = null ) { $GLOBALS['lf']['options'][ $name ] = $value; $GLOBALS['lf']['autoload'][ $name ] = $autoload; $GLOBALS['lf']['writes'][] = $name; return true; }
	function wp_get_upload_dir() { ++$GLOBALS['lf']['upload_calls']; return $GLOBALS['lf']['uploads']; }
	function wp_installing() { return false; }
	function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['lf']['actions'][] = array( $hook, $callback ); return true; }
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['lf']['filters'][ $hook ][] = $callback; return true; }

	$source = __DIR__ . '/../digitalisimo-elements/digitalisimo-local-fonts.php';
	if ( ! is_file( $source ) ) {
		echo "FALLA: falta digitalisimo-elements/digitalisimo-local-fonts.php: nada corrige las hojas que apuntan a otro dominio.\n1 fallas en las fuentes locales.\n";
		exit( 1 );
	}
	require $source;

	const REGISTRY = '_elementor_local_google_fonts';
	const CHECKED  = 'digitalisimo_elements_local_fonts_checked';
	const OLD_BASE = 'https://viejo.example/wp-content/uploads';
	const NEW_BASE = 'https://nuevo.example/wp-content/uploads';
	const MARK     = '/^[0-9a-f]{32}:[sh](,[0-9a-f]{32}:[sh])*\|0\|\d+\|\d+$/';

	// F10 (primero: el filtro de lectura de la opción hace falta en todo lo demás).
	Digitalisimo_Elements_Local_Fonts::init();
	Digitalisimo_Elements_Local_Fonts::init();
	check_lf( array( array( 'wp_loaded', array( 'Digitalisimo_Elements_Local_Fonts', 'check' ) ) ) === $GLOBALS['lf']['actions'], 'F10: init() engancha la revisión en wp_loaded, una sola vez.' );
	check_lf( array( 'option_' . REGISTRY => array( array( 'Digitalisimo_Elements_Local_Fonts', 'today' ) ) ) === $GLOBALS['lf']['filters'], 'F10: y la lectura de la opción del núcleo, una sola vez.' );
	$loader = (string) file_get_contents( __DIR__ . '/../digitalisimo-elements/pro-elements.php' );
	check_lf( 1 === substr_count( $loader, "require_once __DIR__ . '/digitalisimo-local-fonts.php';" ) && 1 === substr_count( $loader, 'Digitalisimo_Elements_Local_Fonts::init();' ), 'F10: pro-elements.php carga la clase y la inicia una vez.' );
	$code = '';
	foreach ( token_get_all( (string) file_get_contents( $source ) ) as $token ) {
		$code .= is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ? '' : ( is_array( $token ) ? $token[1] : $token );
	}
	check_lf( 0 === preg_match( '/\b(glob|scandir|opendir|RecursiveDirectoryIterator|wp_remote_get|download_url)\b/', $code ), 'F10: la clase no recorre carpetas ni sale a la red: sólo abre las hojas de las familias anotadas.' );

	$tmp = sys_get_temp_dir() . '/digi-local-fonts-' . getmypid();
	$dir = $tmp . '/uploads/elementor/google-fonts';
	$rm  = static function ( $path ) use ( &$rm ) {
		if ( is_dir( $path ) && ! is_link( $path ) ) {
			foreach ( (array) scandir( $path ) as $entry ) {
				if ( '.' !== $entry && '..' !== $entry ) {
					$rm( $path . '/' . $entry );
				}
			}
			@chmod( $path, 0777 );
			@rmdir( $path );
		} elseif ( file_exists( $path ) || is_link( $path ) ) {
			@chmod( $path, 0666 );
			@unlink( $path );
		}
	};
	register_shutdown_function( static function () use ( $rm, $tmp ) { $rm( $tmp ); } );
	mkdir( $dir . '/css', 0777, true );
	mkdir( $dir . '/fonts', 0777, true );

	// Una hoja como la escribe el núcleo (el CSS de Google con cada `url()` cambiada por la dirección absoluta del
	// archivo) o, con `$base` nulo, como queda corregida: con la dirección relativa a la hoja.
	$sheet = static function ( string $family, ?string $base, array $files ): string {
		$css = '';
		foreach ( $files as $file ) {
			$src  = null === $base ? '../fonts/' . $file : $base . '/elementor/google-fonts/fonts/' . $file;
			$css .= "/* latin */\n@font-face {\n  font-family: '{$family}';\n  font-style: normal;\n  font-weight: 400;\n  font-display: swap;\n  src: url({$src}) format('woff2');\n  unicode-range: U+0000-00FF, U+0131;\n}\n";
		}
		return $css;
	};
	$put    = static function ( string $name, string $css ) use ( $dir ) { file_put_contents( $dir . '/css/' . $name . '.css', $css ); };
	$read   = static function ( string $name ) use ( $dir ) { return (string) @file_get_contents( $dir . '/css/' . $name . '.css' ); };
	$fonts  = static function ( array $files ) use ( $dir ) { foreach ( $files as $file ) { file_put_contents( $dir . '/fonts/' . $file, 'wOF2' ); } };
	$site   = static function ( string $base ) use ( $tmp ) { $GLOBALS['lf']['uploads'] = array( 'basedir' => $tmp . '/uploads', 'baseurl' => $base, 'error' => false ); };
	$reset  = static function () { $GLOBALS['lf']['writes'] = array(); $GLOBALS['lf']['upload_calls'] = 0; $GLOBALS['lf']['purged'] = 0; };
	// Cada llamada es una petición nueva: sin lo que la clase recuerda dentro de una petición.
	$forget = static function () {
		if ( property_exists( 'Digitalisimo_Elements_Local_Fonts', 'present' ) ) {
			$memo = new ReflectionProperty( 'Digitalisimo_Elements_Local_Fonts', 'present' );
			digi_test_accessible( $memo );
			$memo->setValue( null, array() );
		}
		clearstatcache();
	};
	$run    = static function () use ( $forget ) { $forget(); Digitalisimo_Elements_Local_Fonts::check(); $forget(); };
	// Simula que pasó un día desde la última mirada a las hojas (el último campo de la huella), sin tocar la última pasada.
	$next_day = static function () { $GLOBALS['lf']['options'][ CHECKED ] = preg_replace( '/^([^|]*\|\d+\|\d+)\|\d+$/', '$1|' . ( time() - 86401 ), (string) ( $GLOBALS['lf']['options'][ CHECKED ] ?? '' ) ); };
	$stored = static function () { return $GLOBALS['lf']['options'][ REGISTRY ] ?? null; }; // lo guardado, sin el filtro
	$css_of = static function ( string $base, string $name ) { return $base . '/elementor/google-fonts/css/' . $name . '.css'; };

	// F1. El caso de producción: el sitio ya responde en el dominio nuevo y las hojas siguen con el viejo.
	$roboto  = array( 'roboto-1a2b3c4d.woff2', 'roboto-5e6f7a8b.woff2' );
	$poppins = array( 'poppins-0f0f0f0f.woff2' );
	$inter   = array( 'inter-9c9c9c9c.woff2' );
	$fonts( array_merge( $roboto, $poppins, $inter ) );
	$put( 'roboto', $sheet( 'Roboto', OLD_BASE, $roboto ) );   // la migración corrigió la opción, no el archivo
	$put( 'poppins', $sheet( 'Poppins', OLD_BASE, $poppins ) ); // ni la opción ni el archivo
	$put( 'inter', $sheet( 'Inter', NEW_BASE, $inter ) );       // descargada ya en el dominio nuevo
	$GLOBALS['lf']['options'][ REGISTRY ] = array(
		'roboto'  => array( 'url' => $css_of( NEW_BASE, 'roboto' ), 'version' => 100 ),
		'poppins' => array( 'url' => $css_of( OLD_BASE, 'poppins' ), 'version' => 100 ),
		'inter'   => array( 'url' => $css_of( NEW_BASE, 'inter' ), 'version' => 100 ),
	);
	$site( NEW_BASE );
	check_lf( false !== strpos( $read( 'roboto' ), 'https://viejo.example/' ) && false === strpos( $read( 'roboto' ), 'nuevo.example' ), 'F1: el caso se reproduce: la hoja pide los archivos al dominio viejo.' );
	check_lf( $css_of( NEW_BASE, 'poppins' ) === get_option( REGISTRY )['poppins']['url'] && $css_of( OLD_BASE, 'poppins' ) === $stored()['poppins']['url'], 'F1: la dirección de la hoja sale con la carpeta de hoy aunque la opción guarde la del dominio viejo (sin escribir nada).' );
	$inter_before = array( $read( 'inter' ), filemtime( $dir . '/css/inter.css' ) );
	$reset();
	$run();
	$registry = get_option( REGISTRY );
	check_lf( $sheet( 'Roboto', null, $roboto ) === $read( 'roboto' ), 'F1: la hoja queda con direcciones relativas a la hoja (../fonts/<archivo>), y nada más cambia en ella: ' . $read( 'roboto' ) );
	check_lf( $sheet( 'Poppins', null, $poppins ) === $read( 'poppins' ), 'F1: también la hoja cuya opción seguía con el dominio viejo.' );
	check_lf( false === strpos( $read( 'roboto' ) . $read( 'poppins' ), '.example' ), 'F1: ninguna hoja corregida nombra un dominio.' );
	check_lf( $css_of( NEW_BASE, 'roboto' ) === $registry['roboto']['url'] && $css_of( NEW_BASE, 'poppins' ) === $registry['poppins']['url'] && $css_of( NEW_BASE, 'poppins' ) === $stored()['poppins']['url'], 'F1: la dirección de cada hoja es la de hoy (y, ya que la opción se escribe, queda guardada así).' );
	check_lf( $registry['roboto']['version'] > 100 && $registry['poppins']['version'] > 100, 'F1: la hoja reescrita cambia de versión (el `?ver=` con que se encola).' );
	check_lf( array( 'url' => $css_of( NEW_BASE, 'inter' ), 'version' => 100 ) === $registry['inter'] && $inter_before === array( $read( 'inter' ), filemtime( $dir . '/css/inter.css' ) ), 'F1: la hoja que ya pide sus archivos al sitio de hoy no se toca, ni su versión.' );
	check_lf( array( 'roboto', 'poppins', 'inter' ) === array_keys( $registry ), 'F1: la opción conserva sus familias y su orden.' );
	$mark = (string) ( $GLOBALS['lf']['options'][ CHECKED ] ?? '' );
	check_lf( 1 === preg_match( MARK, $mark ) && 1 === substr_count( $mark, ':' ) && true === $GLOBALS['lf']['autoload'][ CHECKED ] && false === strpos( $mark, 'example' ), 'F1: queda anotado con una huella, en una opción con carga automática: ' . $mark );
	check_lf( 1 === count( array_keys( $GLOBALS['lf']['writes'], REGISTRY, true ) ), 'F1: la opción del núcleo se escribe una vez.' );
	check_lf( 1 === $GLOBALS['lf']['purged'], 'F1: se purgan las cachés de página (guardan el HTML con la versión de antes).' );
	check_lf( array() === glob( $dir . '/css/*.tmp' ), 'F1: no quedan temporales en la carpeta de hojas.' );

	// F2. Visitas siguientes: nada en el disco (una hoja estropeada a propósito sigue igual) y ninguna escritura.
	$put( 'roboto', $sheet( 'Roboto', OLD_BASE, $roboto ) );
	$reset();
	$run();
	$run();
	check_lf( array() === $GLOBALS['lf']['writes'] && 0 === $GLOBALS['lf']['purged'] && $sheet( 'Roboto', OLD_BASE, $roboto ) === $read( 'roboto' ), 'F2: con la huella al día no se repasa el disco ni se escribe nada en cada visita.' );
	$put( 'roboto', $sheet( 'Roboto', null, $roboto ) );

	// F3. Otro cambio de dominio, con el reemplazo de direcciones de la migración sobre todas las opciones (cadenas).
	$replace = static function ( $value ) use ( &$replace ) {
		if ( is_array( $value ) ) {
			return array_map( $replace, $value );
		}
		return is_string( $value ) ? str_replace( array( 'nuevo.example/wp-content', 'nuevo.example' ), array( 'otro.example/tienda/wp-content', 'otro.example' ), $value ) : $value;
	};
	$GLOBALS['lf']['options'] = $replace( $GLOBALS['lf']['options'] );
	$other                    = 'https://otro.example/tienda/wp-content/uploads';
	$site( $other );
	check_lf( $mark === $GLOBALS['lf']['options'][ CHECKED ], 'F3: el reemplazo de direcciones de una migración no cambia la huella (no lleva el dominio).' );
	$relative_before = array( filemtime( $dir . '/css/roboto.css' ), filemtime( $dir . '/css/poppins.css' ), $stored()['roboto']['version'] );
	$reset();
	$run();
	$registry = get_option( REGISTRY );
	check_lf( $sheet( 'Inter', null, $inter ) === $read( 'inter' ) && $registry['inter']['version'] > 100 && $css_of( $other, 'inter' ) === $registry['inter']['url'], 'F3: tras otro cambio de dominio (y de ruta), la hoja que seguía con dirección absoluta pasa a relativa: ' . $read( 'inter' ) );
	check_lf( $relative_before === array( filemtime( $dir . '/css/roboto.css' ), filemtime( $dir . '/css/poppins.css' ), $registry['roboto']['version'] ) && $sheet( 'Roboto', null, $roboto ) === $read( 'roboto' ), 'F3: las hojas que ya eran relativas no se vuelven a escribir ni cambian de versión.' );
	check_lf( 1 === preg_match( MARK, (string) $GLOBALS['lf']['options'][ CHECKED ] ) && 2 === substr_count( $GLOBALS['lf']['options'][ CHECKED ], ':' ) && 1 === $GLOBALS['lf']['purged'], 'F3: la carpeta nueva queda anotada junto a la anterior y se purga una vez: ' . $GLOBALS['lf']['options'][ CHECKED ] );
	$reset();
	$run();
	check_lf( array() === $GLOBALS['lf']['writes'], 'F3: y no se repite.' );

	// F4. Los archivos no están en la carpeta: reescribir daría un 404; la familia se descarga otra vez.
	$put( 'lato', $sheet( 'Lato', OLD_BASE, array( 'lato-aaaa0000.woff2' ) ) ); // sin su .woff2 en fonts/
	$GLOBALS['lf']['options'][ REGISTRY ]['lato']   = array( 'url' => $css_of( $other, 'lato' ), 'version' => 100 );
	$GLOBALS['lf']['options'][ REGISTRY ]['ghost']  = array( 'url' => $css_of( OLD_BASE, 'ghost' ), 'version' => 100 ); // sin hoja, de otro sitio
	$GLOBALS['lf']['options'][ REGISTRY ]['absent'] = array( 'url' => $css_of( $other, 'absent' ), 'version' => 100 );  // sin hoja, de hoy
	unset( $GLOBALS['lf']['options'][ CHECKED ] );
	$reset();
	$run();
	$registry = $stored();
	check_lf( ! isset( $registry['lato'] ), 'F4: la familia cuyos archivos no están en la carpeta sale de la opción de este sitio (el núcleo la descarga otra vez).' );
	check_lf( $sheet( 'Lato', OLD_BASE, array( 'lato-aaaa0000.woff2' ) ) === $read( 'lato' ), 'F4: y el archivo de su hoja NO se borra ni cambia (con las subidas compartidas es también la hoja de otro sitio).' );
	check_lf( array( 'url' => $css_of( OLD_BASE, 'ghost' ), 'version' => 100 ) === ( $registry['ghost'] ?? null ) && $css_of( OLD_BASE, 'ghost' ) === ( get_option( REGISTRY )['ghost']['url'] ?? null ), 'F4: una hoja que no está en la carpeta de hoy no se toca: sigue en la opción y con la dirección que ya tenía, también al leerla: ' . json_encode( get_option( REGISTRY )['ghost'] ?? null ) );
	check_lf( array( 'url' => $css_of( $other, 'absent' ), 'version' => 100 ) === ( $registry['absent'] ?? null ), 'F4: una hoja que falta con la dirección de hoy no es este caso: no se toca.' );
	check_lf( isset( $registry['roboto'], $registry['poppins'], $registry['inter'] ) && $sheet( 'Roboto', null, $roboto ) === $read( 'roboto' ) && 1 === $GLOBALS['lf']['purged'], 'F4: las demás familias siguen como estaban.' );
	unset( $GLOBALS['lf']['options'][ REGISTRY ]['absent'], $GLOBALS['lf']['options'][ REGISTRY ]['ghost'] );

	// F5. Lo que no es una fuente local de otro sitio no se toca; comillas y parámetros se resuelven.
	$fonts( array( 'mix-q.woff2', 'mix-v.woff2', 'mix-rel.woff2', 'mix-hoy.woff2' ) );
	$mixed = "@font-face { src: url(data:font/woff2;base64,d09GMgABAAAA) format('woff2'); }\n"
		. "@font-face { src: url(https://fonts.gstatic.com/s/mix/v1/remote.woff2) format('woff2'); }\n"
		. "@font-face { src: url(../fonts/mix-rel.woff2) format('woff2'); }\n"
		. "@font-face { src: url(/wp-content/uploads/elementor/google-fonts/fonts/mix-rel.woff2) format('woff2'); }\n"
		. "@font-face { src: url(https://viejo.example/wp-content/uploads/2024/01/mix-q.woff2) format('woff2'); }\n"
		. "@font-face { src: url({$other}/elementor/google-fonts/fonts/mix-hoy.woff2) format('woff2'); }\n"
		. "@font-face { src: url(%QUOTED%) format('woff2'); }\n"
		. "@font-face { src: url( %QUERY% ) format('woff2'); }\n";
	$put( 'mix', str_replace( array( '%QUOTED%', '%QUERY%' ), array( '"' . OLD_BASE . '/elementor/google-fonts/fonts/mix-q.woff2"', '//VIEJO.example/wp-content/uploads/elementor/google-fonts/fonts/mix-v.woff2?v=3#x' ), $mixed ) );
	$GLOBALS['lf']['options'][ REGISTRY ]['mix'] = array( 'url' => $css_of( $other, 'mix' ), 'version' => 100 );
	unset( $GLOBALS['lf']['options'][ CHECKED ] );
	$run();
	check_lf( str_replace( array( '%QUOTED%', ' %QUERY% ' ), array( '"../fonts/mix-q.woff2"', '../fonts/mix-v.woff2' ), $mixed ) === $read( 'mix' ), 'F5: sólo cambian las fuentes locales de otro sitio (con comillas o parámetros); lo demás queda byte a byte: ' . $read( 'mix' ) );

	// F6. De http a https con el mismo host sí; de https a http nunca, y sin ir y venir.
	$secure   = 'https://otro.example/tienda/wp-content/uploads';
	$insecure = 'http://otro.example/tienda/wp-content/uploads';
	$GLOBALS['lf']['options'] = array( REGISTRY => array( 'roboto' => array( 'url' => $css_of( $insecure, 'roboto' ), 'version' => 100 ) ) );
	$put( 'roboto', $sheet( 'Roboto', $insecure, $roboto ) );
	$site( $insecure );
	$run();
	check_lf( 1 === preg_match( '/^[0-9a-f]{32}:h\|0\|\d+\|\d+$/', (string) $GLOBALS['lf']['options'][ CHECKED ] ) && $sheet( 'Roboto', $insecure, $roboto ) === $read( 'roboto' ), 'F6: un sitio en http con sus hojas en http queda anotado sin tocar nada.' );
	$site( $secure );
	$reset();
	$run();
	check_lf( $sheet( 'Roboto', null, $roboto ) === $read( 'roboto' ) && $css_of( $secure, 'roboto' ) === get_option( REGISTRY )['roboto']['url'] && 1 === preg_match( '/^[0-9a-f]{32}:s\|0\|\d+\|\d+$/', (string) $GLOBALS['lf']['options'][ CHECKED ] ), 'F6: al pasar el sitio a https, las hojas dejan de pedir sus archivos por http.' );
	$put( 'roboto', $sheet( 'Roboto', $secure, $roboto ) ); // una hoja nueva del núcleo, ya en https
	$site( $insecure ); // una petición en la que la carpeta de subidas sale en http (un filtro que depende de is_ssl())
	$reset();
	$run();
	check_lf( $css_of( $secure, 'roboto' ) === get_option( REGISTRY )['roboto']['url'], 'F6: en una petición en http, la dirección https de la hoja no baja a http.' );
	$site( $secure );
	$run();
	check_lf( array() === $GLOBALS['lf']['writes'] && $sheet( 'Roboto', $secure, $roboto ) === $read( 'roboto' ), 'F6: una petición en http no toca las hojas en https ni cambia la huella (no va y viene).' );

	// F7. Sin fuentes locales: nada.
	foreach ( array( array(), array( REGISTRY => array() ), array( REGISTRY => '' ) ) as $options ) {
		$GLOBALS['lf']['options'] = $options;
		$reset();
		$run();
		get_option( REGISTRY, array() );
		check_lf( array() === $GLOBALS['lf']['writes'] && 0 === $GLOBALS['lf']['upload_calls'], 'F7: un sitio sin fuentes locales no escribe nada ni calcula la carpeta de subidas.' );
	}

	// F8. Una clave que no es del núcleo nunca arma una ruta.
	file_put_contents( $dir . '/evil.css', $sheet( 'Evil', OLD_BASE, $roboto ) );
	$GLOBALS['lf']['options'] = array( REGISTRY => array( '../evil' => array( 'url' => OLD_BASE . '/elementor/google-fonts/evil.css', 'version' => 1 ), 'Roboto Slab' => array( 'url' => OLD_BASE . '/x.css', 'version' => 1 ), 'texto' => 'no es una familia', 7 => array( 'url' => OLD_BASE . '/7.css' ) ) );
	$before                   = $stored();
	$reset();
	$run();
	check_lf( $sheet( 'Evil', OLD_BASE, $roboto ) === (string) file_get_contents( $dir . '/evil.css' ) && $before === $stored() && $before === get_option( REGISTRY ) && ! in_array( REGISTRY, $GLOBALS['lf']['writes'], true ), 'F8: una clave con barras, espacios o que no es una familia se ignora: ni archivo ni opción cambian.' );

	// F9. Lo que no se pudo escribir se reintenta pasado un día, no en cada visita.
	$GLOBALS['lf']['options'] = array( REGISTRY => array( 'roboto' => array( 'url' => $css_of( $secure, 'roboto' ), 'version' => 100 ) ) );
	$put( 'roboto', $sheet( 'Roboto', OLD_BASE, $roboto ) );
	chmod( $dir . '/css/roboto.css', 0444 );
	chmod( $dir . '/css', 0555 );
	clearstatcache();
	if ( is_writable( $dir . '/css' ) || is_writable( $dir . '/css/roboto.css' ) ) {
		echo "F9 omitida: este proceso escribe aunque el archivo sea de sólo lectura (root).\n";
	} else {
		$run();
		$pending = (string) $GLOBALS['lf']['options'][ CHECKED ];
		check_lf( 1 === preg_match( '/^[0-9a-f]{32}:s\|(\d+)\|\d+\|\d+$/', $pending, $m ) && (int) $m[1] > time() + 86000 && $sheet( 'Roboto', OLD_BASE, $roboto ) === $read( 'roboto' ), 'F9: si la hoja no se puede escribir, queda anotado para reintentar en un día: ' . $pending );
		$reset();
		$run();
		check_lf( array() === $GLOBALS['lf']['writes'], 'F9: mientras tanto no se reintenta en cada visita.' );
		chmod( $dir . '/css', 0777 );
		chmod( $dir . '/css/roboto.css', 0666 );
		$GLOBALS['lf']['options'][ CHECKED ] = preg_replace( '/\|\d+\|/', '|' . ( time() - 1 ) . '|', $pending );
		$run();
		check_lf( $sheet( 'Roboto', null, $roboto ) === $read( 'roboto' ) && 1 === preg_match( MARK, (string) $GLOBALS['lf']['options'][ CHECKED ] ), 'F9: pasado el plazo se reintenta y, ya con permisos, la hoja queda corregida.' );
	}
	@chmod( $dir . '/css', 0777 );
	@chmod( $dir . '/css/roboto.css', 0666 );

	// F11. Dos sitios, cada uno con su base de datos, con la MISMA carpeta de subidas.
	$prod    = 'https://produccion.example/wp-content/uploads';
	$staging = 'https://staging.produccion.example/wp-content/uploads';
	$put( 'roboto', $sheet( 'Roboto', $prod, $roboto ) );
	$db_prod    = array( REGISTRY => array( 'roboto' => array( 'url' => $css_of( $prod, 'roboto' ), 'version' => 100 ) ) );
	$db_staging = array( REGISTRY => array( 'roboto' => array( 'url' => $css_of( $staging, 'roboto' ), 'version' => 100 ) ) ); // copia de la base con las direcciones reemplazadas
	$GLOBALS['lf']['options'] = $db_prod;
	$site( $prod );
	$run();
	$db_prod = $GLOBALS['lf']['options'];
	check_lf( $sheet( 'Roboto', $prod, $roboto ) === $read( 'roboto' ) && 100 === $db_prod[ REGISTRY ]['roboto']['version'], 'F11: producción repasa y no cambia nada (sus hojas piden a producción).' );
	$GLOBALS['lf']['options'] = $db_staging;
	$site( $staging );
	$run();
	check_lf( $sheet( 'Roboto', null, $roboto ) === $read( 'roboto' ) && false === strpos( $read( 'roboto' ), 'staging' ), 'F11: el staging deja la hoja compartida con direcciones relativas, nunca con su propio dominio: ' . $read( 'roboto' ) );
	$GLOBALS['lf']['options'] = $db_prod;
	$site( $prod );
	$reset();
	$run();
	check_lf( array() === $GLOBALS['lf']['writes'] && $css_of( $prod, 'roboto' ) === get_option( REGISTRY )['roboto']['url'] && $sheet( 'Roboto', null, $roboto ) === $read( 'roboto' ), 'F11: producción no vuelve a repasar y su hoja sigue valiendo (encolada desde producción, con direcciones relativas).' );

	// F12. Un sitio que responde por dos hosts: la carpeta de subidas depende de la petición.
	$plain = 'https://ejemplo.example/wp-content/uploads';
	$www   = 'https://www.ejemplo.example/wp-content/uploads';
	$put( 'roboto', $sheet( 'Roboto', $plain, $roboto ) );
	$GLOBALS['lf']['options'] = array( REGISTRY => array( 'roboto' => array( 'url' => $css_of( $plain, 'roboto' ), 'version' => 100 ) ) );
	$reset();
	$seen = array();
	foreach ( array( $plain, $www, $plain, $www, $plain, $www ) as $visit => $host ) {
		$site( $host );
		$run();
		$seen[] = get_option( REGISTRY )['roboto']['url'] === $css_of( $host, 'roboto' );
		if ( 1 === $visit ) {
			$after_second = array( $read( 'roboto' ), filemtime( $dir . '/css/roboto.css' ), $GLOBALS['lf']['writes'], $GLOBALS['lf']['purged'] );
		}
	}
	check_lf( array( true, true, true, true, true, true ) === $seen, 'F12: en cada host, la hoja se encola con la dirección de ese host.' );
	check_lf( $sheet( 'Roboto', null, $roboto ) === $read( 'roboto' ) && $after_second === array( $read( 'roboto' ), filemtime( $dir . '/css/roboto.css' ), $GLOBALS['lf']['writes'], $GLOBALS['lf']['purged'] ), 'F12: tras ver los dos hosts, las visitas siguientes no reescriben la hoja ni escriben opciones.' );
	check_lf( 1 === $GLOBALS['lf']['purged'] && 1 === count( array_keys( $GLOBALS['lf']['writes'], REGISTRY, true ) ), 'F12: en total, una purga y una escritura de la opción del núcleo (no una por visita): ' . implode( ',', $GLOBALS['lf']['writes'] ) );
	// Un host distinto en cada petición (una cabecera Host inventada): se recuerdan 8 carpetas y después, una pasada al día.
	for ( $i = 1; $i <= 6; $i++ ) {
		$site( "https://h{$i}.ejemplo.example/wp-content/uploads" );
		$run();
	}
	check_lf( 8 === substr_count( (string) $GLOBALS['lf']['options'][ CHECKED ], ':' ), 'F12: se recuerdan hasta 8 carpetas: ' . $GLOBALS['lf']['options'][ CHECKED ] );
	$reset();
	for ( $i = 7; $i <= 30; $i++ ) {
		$site( "https://h{$i}.ejemplo.example/wp-content/uploads" );
		$run();
	}
	check_lf( array() === $GLOBALS['lf']['writes'] && 0 === $GLOBALS['lf']['purged'], 'F12: con las 8 llenas, otro host más no repasa ni escribe nada ese día: ' . count( $GLOBALS['lf']['writes'] ) . ' escrituras.' );
	$GLOBALS['lf']['options'][ CHECKED ] = preg_replace( '/\|\d+\|\d+$/', '|' . ( time() - 86401 ) . '|' . ( time() - 86401 ), (string) $GLOBALS['lf']['options'][ CHECKED ] );
	$site( 'https://mudanza.example/wp-content/uploads' );
	$run();
	$run();
	check_lf( 8 === substr_count( (string) $GLOBALS['lf']['options'][ CHECKED ], ':' ) && 2 === count( $GLOBALS['lf']['writes'] ) && array( CHECKED ) === array_values( array_unique( $GLOBALS['lf']['writes'] ) ), 'F12: al día siguiente una carpeta nueva (una mudanza de verdad) sí se repasa, una vez, y sale la más antigua: ' . implode( ',', $GLOBALS['lf']['writes'] ) );

	// F13. El núcleo anota otra familia mientras corre la pasada: no se pierde.
	$put( 'roboto', $sheet( 'Roboto', OLD_BASE, $roboto ) );
	$GLOBALS['lf']['options'] = array( REGISTRY => array( 'roboto' => array( 'url' => $css_of( NEW_BASE, 'roboto' ), 'version' => 100 ) ) );
	$site( NEW_BASE );
	$reads                    = 0;
	$GLOBALS['lf']['on_read'] = static function ( $name ) use ( &$reads, $css_of ) {
		if ( REGISTRY === $name && 2 === ++$reads ) {
			$GLOBALS['lf']['options'][ REGISTRY ]['nueva'] = array( 'url' => $css_of( NEW_BASE, 'nueva' ), 'version' => 555 );
		}
	};
	$run();
	$GLOBALS['lf']['on_read'] = null;
	check_lf( array( 'url' => $css_of( NEW_BASE, 'nueva' ), 'version' => 555 ) === ( $stored()['nueva'] ?? null ) && $stored()['roboto']['version'] > 100 && $sheet( 'Roboto', null, $roboto ) === $read( 'roboto' ), 'F13: la familia que el núcleo anotó a mitad de la pasada sigue en la opción: ' . json_encode( $stored() ) );

	// F15. Una hoja con direcciones absolutas que reaparece después de la pasada.
	$GLOBALS['lf']['options'] = array( REGISTRY => array( 'roboto' => array( 'url' => $css_of( NEW_BASE, 'roboto' ), 'version' => 100 ), 'inter' => array( 'url' => $css_of( NEW_BASE, 'inter' ), 'version' => 100 ) ) );
	$put( 'roboto', $sheet( 'Roboto', OLD_BASE, $roboto ) );
	$put( 'inter', $sheet( 'Inter', null, $inter ) );
	$site( NEW_BASE );
	$run();
	$first = $stored()['roboto']['version'];
	check_lf( $sheet( 'Roboto', null, $roboto ) === $read( 'roboto' ) && $first > 100, 'F15: la primera pasada corrige la hoja.' );
	$put( 'roboto', $sheet( 'Roboto', OLD_BASE, $roboto ) ); // vuelve de un staging, de un rsync o de una restauración
	$GLOBALS['lf']['options'][ REGISTRY ]['roboto']['version'] = 100;
	$reset();
	$run();
	check_lf( array() === $GLOBALS['lf']['writes'] && $sheet( 'Roboto', OLD_BASE, $roboto ) === $read( 'roboto' ), 'F15: ese mismo día no se mira el disco (nunca en cada visita).' );
	$next_day();
	$run();
	check_lf( $sheet( 'Roboto', null, $roboto ) === $read( 'roboto' ) && $stored()['roboto']['version'] > 100 && 1 === $GLOBALS['lf']['purged'], 'F15: al día siguiente, la hoja que reapareció con direcciones absolutas (más nueva que la última pasada) se corrige otra vez: ' . $read( 'roboto' ) );
	check_lf( 1 === preg_match( MARK, (string) $GLOBALS['lf']['options'][ CHECKED ] ) && 1 === substr_count( (string) $GLOBALS['lf']['options'][ CHECKED ], ':' ), 'F15: sin anotar otra carpeta: ' . $GLOBALS['lf']['options'][ CHECKED ] );
	// Ninguna hoja cambió después de la última pasada: la mirada del día no lee nada y no se repite ese día.
	$put( 'roboto', $sheet( 'Roboto', OLD_BASE, $roboto ) );
	sleep( 1 ); // la última pasada, anotada a continuación, queda después de las fechas de las hojas
	$GLOBALS['lf']['options'][ CHECKED ] = preg_replace( '/\|\d+\|\d+$/', '|' . time() . '|' . time(), (string) $GLOBALS['lf']['options'][ CHECKED ] );
	$next_day();
	$reset();
	$run();
	check_lf( array( CHECKED ) === $GLOBALS['lf']['writes'] && $sheet( 'Roboto', OLD_BASE, $roboto ) === $read( 'roboto' ) && 0 === $GLOBALS['lf']['purged'] && 1 === preg_match( MARK, (string) $GLOBALS['lf']['options'][ CHECKED ] ), 'F15: si ninguna hoja cambió después de la última pasada, la mirada del día sólo anota que miró (no lee ni escribe hojas): ' . implode( ',', $GLOBALS['lf']['writes'] ) );
	$reset();
	$run();
	$run();
	check_lf( array() === $GLOBALS['lf']['writes'], 'F15: y ese día no se vuelve a mirar.' );
	// Una hoja que llega conservando la fecha de su contenido (rsync -a, tar): cuenta la fecha del inodo.
	$forget();
	touch( $dir . '/css/roboto.css', time() - 5000 );
	$forget();
	if ( filectime( $dir . '/css/roboto.css' ) <= filemtime( $dir . '/css/roboto.css' ) ) {
		echo "F15 (fecha del inodo) omitida: este sistema de archivos no la distingue de la del contenido.\n";
	} else {
		$next_day();
		$run();
		check_lf( $sheet( 'Roboto', null, $roboto ) === $read( 'roboto' ), 'F15: una hoja que llega con la fecha del contenido conservada (rsync, tar) también se repasa: cuenta la fecha del inodo.' );
	}
	$put( 'roboto', $sheet( 'Roboto', null, $roboto ) );

	// F16. Escritura con temporal y rename(): si no se puede crear el temporal, la hoja no se escribe encima.
	$GLOBALS['lf']['options'] = array( REGISTRY => array( 'roboto' => array( 'url' => $css_of( NEW_BASE, 'roboto' ), 'version' => 100 ) ) );
	$put( 'roboto', $sheet( 'Roboto', OLD_BASE, $roboto ) );
	chmod( $dir . '/css/roboto.css', 0666 ); // la hoja sí se puede escribir; la carpeta no
	chmod( $dir . '/css', 0555 );
	clearstatcache();
	if ( is_writable( $dir . '/css' ) ) {
		echo "F16 omitida: este proceso escribe aunque la carpeta sea de sólo lectura (root).\n";
	} else {
		$reset();
		$run();
		check_lf( $sheet( 'Roboto', OLD_BASE, $roboto ) === $read( 'roboto' ) && 100 === $stored()['roboto']['version'] && 0 === $GLOBALS['lf']['purged'], 'F16: sin poder crear el temporal, la hoja queda byte a byte como estaba (nunca se escribe sobre la original): ' . $read( 'roboto' ) );
		check_lf( 1 === preg_match( '/^[0-9a-f]{32}:s\|(\d+)\|\d+\|\d+$/', (string) $GLOBALS['lf']['options'][ CHECKED ], $m ) && (int) $m[1] > time() + 86000, 'F16: y queda anotado para reintentar en un día: ' . $GLOBALS['lf']['options'][ CHECKED ] );
	}
	chmod( $dir . '/css', 0777 );
	unset( $GLOBALS['lf']['options'][ CHECKED ] );
	$inode = fileinode( $dir . '/css/roboto.css' );
	$run();
	clearstatcache();
	check_lf( $sheet( 'Roboto', null, $roboto ) === $read( 'roboto' ) && array() === glob( $dir . '/css/*.tmp' ), 'F16: con permisos, la hoja queda corregida y sin temporales en la carpeta.' );
	check_lf( false === $inode || 0 === $inode || $inode !== fileinode( $dir . '/css/roboto.css' ), 'F16: la hoja corregida es el temporal renombrado (otro archivo), no una escritura sobre la original.' );

	// F17. Las url() dentro de un comentario CSS no se tocan ni cuentan como archivo que falta.
	$fonts( array( 'cmt-a.woff2' ) );
	$old_fonts = OLD_BASE . '/elementor/google-fonts/fonts/';
	$commented = "/* antes: url({$old_fonts}cmt-a.woff2) */\n"
		. "/* falta: url({$old_fonts}cmt-falta.woff2) format('woff2') */\n"
		. "@font-face { font-family: 'Cmt'; src: url(%REAL%) format('woff2'); /* url({$old_fonts}cmt-a.woff2) */ }\n"
		. "/* sin cerrar: url({$old_fonts}cmt-a.woff2) y url({$old_fonts}cmt-falta.woff2)\n";
	$put( 'cmt', str_replace( '%REAL%', $old_fonts . 'cmt-a.woff2', $commented ) );
	$GLOBALS['lf']['options'] = array( REGISTRY => array( 'cmt' => array( 'url' => $css_of( NEW_BASE, 'cmt' ), 'version' => 100 ) ) );
	$run();
	check_lf( str_replace( '%REAL%', '../fonts/cmt-a.woff2', $commented ) === $read( 'cmt' ), 'F17: sólo cambia la url() de la regla; las de los comentarios (también uno sin cerrar) quedan byte a byte: ' . $read( 'cmt' ) );
	check_lf( isset( $stored()['cmt'] ) && $stored()['cmt']['version'] > 100, 'F17: una url() comentada cuyo archivo no está no saca la familia de la opción: ' . json_encode( $stored() ) );

	// F14. Desde WP-CLI no se repasa (escribiría las hojas con otro dueño): lo hace la primera visita.
	$put( 'roboto', $sheet( 'Roboto', OLD_BASE, $roboto ) );
	unset( $GLOBALS['lf']['options'][ CHECKED ] );
	define( 'WP_CLI', true );
	$reset();
	$run();
	check_lf( array() === $GLOBALS['lf']['writes'] && $sheet( 'Roboto', OLD_BASE, $roboto ) === $read( 'roboto' ), 'F14: desde WP-CLI no se toca ninguna hoja ni se anota nada.' );

	if ( $GLOBALS['lf_failures'] ) {
		echo count( $GLOBALS['lf_failures'] ) . " fallas en las fuentes locales.\n";
		exit( 1 );
	}
	echo "OK: fuentes de Google locales: la hoja que apunta a otro dominio queda con direcciones relativas (también si reaparece: una mirada al día), la dirección de la hoja sale con la carpeta de hoy, las visitas siguientes no tocan el disco, dos sitios o dos hosts sobre la misma carpeta no se estorban, nunca se borra ni se trunca una hoja, lo que falta se vuelve a descargar y lo ajeno no se toca.\n";
}
