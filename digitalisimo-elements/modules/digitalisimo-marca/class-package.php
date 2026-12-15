<?php
namespace Digitalisimo\Elements\Marca;

defined( 'ABSPATH' ) || exit;

/**
 * El paquete transformado al empaquetar (docs/MARCA_PROPIA.md, opción A de DECISIONES; scripts/marca-empaquetar.mjs):
 * el ZIP publica sólo copias transformadas y renombradas de lo que se puede pedir por URL, y guarda los originales en
 * `marca/originales.php`, un archivo de datos que empieza con `<?php exit;` (pedido por URL no devuelve nada).
 *
 * - Marca propia EN VIGOR: las URL que el código registra con los nombres originales se renombran como en el paquete
 *   (`elementor` → `dg` en cada tramo de la ruta), en `plugins_url`, `style_loader_src` y `script_loader_src`.
 * - Marca APAGADA o BLOQUEADA (o el sitio aún sin decidir): los originales se despliegan una vez por versión en una
 *   carpeta de nombre neutro de la instalación, `uploads/digitalisimo-elements/base-<versión>/` (el árbol completo del
 *   núcleo sin PHP, con los originales donde cambiaron, y `p/` con los originales de PRO y de los módulos), y las URL
 *   del núcleo (`ELEMENTOR_URL`, por `plugins_url`) y de cada archivo cambiado apuntan ahí: el sitio funciona como hoy.
 *   Se despliega al actualizar (`upgrader_process_complete`, con la versión NUEVA leída del disco) y, si falta, después
 *   de responder la primera petición web que lo necesita (`deploy_later()`, en `shutdown`). Nunca desde WP-CLI (P-5: corrido
 *   como root dejaría carpetas que el servidor web no puede borrar). Con un cerrojo `flock` (el sistema lo suelta si la
 *   petición muere, P-2), en una carpeta temporal única que se valida contra el índice antes de marcarla lista y se
 *   cambia de una vez. Las carpetas de otras versiones y las de un sitio que enciende la marca no se borran enseguida:
 *   quedan marcadas (`.retirar`) y se borran un día después (las páginas en caché las siguen pidiendo), y al encender la
 *   marca se purgan las cachés conocidas.
 * - Mientras los originales no están desplegados (se están desplegando, el despliegue falló o `uploads` no se puede
 *   escribir), la petición sigue con la marca APAGADA y los originales salen del propio paquete por PHP
 *   (`?digitalisimo_elements_original=<versión>/<ruta>`, `serve()`): sólo los archivos que cambiaron; lo que no cambió sale
 *   del plugin como siempre. Así nunca se sirve el HTML original con los assets transformados (B-1) ni la marca encendida
 *   sin sus guardas (P-1: complementos de terceros, capa del editor sin validar). Un fallo queda anotado con espera
 *   creciente entre intentos (también un intento que se cortó por tiempo o memoria) y se avisa en el escritorio y en
 *   «Salud del sitio».
 * - Sin el paquete transformado (el repositorio, o el ZIP de siempre), nada de esto corre.
 * El modo se decide una sola vez por petición, al cargar Elements (antes que el núcleo calcule `ELEMENTOR_URL`), y es el
 * que usan después la capa del front, la del editor y `Toggle::active()` (I-4).
 */
final class Package {
	const BASE = 'digitalisimo-elements/base-';
	/** Último fallo del despliegue: versión, intentos fallidos, hora y motivo (sin carga automática). */
	const FAIL_OPTION = 'digitalisimo_elements_marca_despliegue';
	/**
	 * Una carpeta marcada para retirar se borra pasado este tiempo (segundos): una semana, porque una página guardada en una
	 * caché que no se purga sola (CDN, Varnish, fastcgi_cache) puede seguir pidiendo los originales de la versión anterior.
	 */
	const RETIRE_AFTER = 604800;
	/** Última versión del paquete con la que este sitio purgó sus cachés de página conocidas (autoload). */
	const PURGED_OPTION = 'digitalisimo_elements_marca_purga';
	/** Parámetro de la URL con la que el paquete sirve un original por PHP mientras no están desplegados (P-1). */
	const STREAM_PARAM = 'digitalisimo_elements_original';
	/** Motivo anotado al empezar un despliegue: si la petición muere a medias, queda como fallo (P-2). */
	const RUNNING = 'el despliegue no terminó (la petición se cortó por tiempo o por memoria)';
	/** Un temporal de otra versión sin tocar por más de esto (segundos) es de un despliegue que murió. */
	const STALE_TMP = 3600;
	/** Extensiones de lo que se puede servir o desplegar de `p/` (PRO y módulos) y su tipo. */
	const TYPES = array(
		'css'   => 'text/css; charset=UTF-8',
		'js'    => 'application/javascript; charset=UTF-8',
		'json'  => 'application/json; charset=UTF-8',
		'svg'   => 'image/svg+xml',
		'png'   => 'image/png',
		'jpg'   => 'image/jpeg',
		'jpeg'  => 'image/jpeg',
		'gif'   => 'image/gif',
		'webp'  => 'image/webp',
		'woff'  => 'font/woff',
		'woff2' => 'font/woff2',
		'ttf'   => 'font/ttf',
		'otf'   => 'font/otf',
		'eot'   => 'application/vnd.ms-fontobject',
	);
	const CLEANUP_HOOK = 'digitalisimo_elements_marca_limpiar';
	/** Lo que un servidor web podría ejecutar como PHP: nunca se despliega en uploads ni se sirve desde ahí. */
	const EXECUTABLE = '/\.(php\d*|phtml|phar|pht|phps)$/i';

	/** @var bool marca apagada sin los originales desplegados: salen del paquete por PHP (`serve()`) */
	private static $fallback = false;
	/** @var string motivo del último fallo de deploy() en esta petición */
	public static $error = '';

	/** @var array|null */
	private static $index = null;
	/** @var string|null `on`, `off` o `` (sin paquete transformado) */
	private static $mode = null;

	public static function plugin_dir(): string {
		return dirname( __DIR__, 2 );
	}

	/**
	 * ¿Es el paquete transformado? Lleva `marca/indice.php` y su `marca/paquete.php` no dice «normal» (el ZIP de siempre
	 * extraído por FTP encima de la B deja el índice, pero trae su `paquete.php`: Digitalisimo_Elements_Core::package_kind()).
	 */
	public static function transformed(): bool {
		if ( null === self::$transformed ) {
			$file              = self::plugin_dir() . '/marca/paquete.php';
			self::$transformed = is_readable( self::plugin_dir() . '/marca/indice.php' ) && 'normal' !== ( is_readable( $file ) ? include $file : '' );
		}
		return self::$transformed;
	}

	/** @var bool|null transformed(), una vez por petición (reset() lo vuelve a mirar). */
	private static $transformed = null;

	/** @return array<string,string|null> ruta original → ruta publicada (null: no se publica). */
	public static function index(): array {
		if ( null === self::$index ) {
			$data        = self::transformed() ? include self::plugin_dir() . '/marca/indice.php' : array();
			self::$index = is_array( $data ) ? $data : array();
		}
		return self::$index;
	}

	/** Para pruebas. */
	public static function reset( ?array $index = null, ?string $mode = null, bool $fallback = false ): void {
		self::$index    = $index;
		self::$mode     = $mode;
		self::$entries   = null;
		self::$published = null;
		self::$buffer    = false;
		self::$fallback  = $fallback;
		self::$error    = '';
		self::$uploads  = null;
		self::$transformed = null;
	}

	/** ¿Ya se decidió el modo de esta petición? */
	public static function decided(): bool {
		return null !== self::$mode;
	}

	/**
	 * ¿Corre esta petición con la marca apagada y sin los originales desplegados? Entonces los originales salen del
	 * paquete por PHP (`serve()`); la marca NO está en vigor y ni la capa del front ni la del editor corren (P-1).
	 */
	public static function fallback(): bool {
		return self::$fallback;
	}

	/** Nombre publicado de una ruta relativa al plugin (`elementor` → `dg` en cada tramo; `elementor/` → `motor/`). */
	public static function rename( string $rel ): string {
		$parts = explode( '/', $rel );
		foreach ( $parts as $i => $seg ) {
			if ( 0 === $i && ( 'elementor' === $seg || 'motor' === $seg ) ) {
				$parts[ $i ] = 'motor';
				continue;
			}
			$done        = preg_replace_callback(
				'/elementor/i',
				static function ( $m ) {
					return 'E' === $m[0][0] ? 'Dg' : Transform::P;
				},
				$seg
			);
			$parts[ $i ] = is_string( $done ) ? $done : $seg;
		}
		return implode( '/', $parts );
	}

	/** `on` (marca en vigor), `off` (originales desplegados) o `` (sin paquete transformado). */
	public static function mode(): string {
		if ( null === self::$mode ) {
			self::$mode = ! self::transformed() ? '' : ( Toggle::active() ? 'on' : 'off' );
		}
		return self::$mode;
	}

	public static function version(): string {
		return defined( 'DIGITALISIMO_ELEMENTS_VERSION' ) ? (string) DIGITALISIMO_ELEMENTS_VERSION : 'x';
	}

	/** La versión del plugin que está en el disco (tras actualizar, la nueva, aunque corra el código de la anterior). */
	public static function disk_version(): string {
		$head = (string) @file_get_contents( self::plugin_dir() . '/pro-elements.php', false, null, 0, 8192 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
		return preg_match( '/^[ \t\/*#@]*Version:\s*(\S+)/mi', $head, $m ) ? $m[1] : self::version();
	}

	/** Carpeta y URL de los originales desplegados (de la instalación, una por versión). */
	public static function base( ?string $version = null ): array {
		$root = self::uploads_root();
		$name = self::BASE . preg_replace( '/[^0-9a-z.]/i', '', null === $version ? self::version() : $version );
		return array( 'dir' => $root['dir'] . '/' . $name, 'url' => $root['url'] . '/' . $name );
	}

	/** @var array{dir:string,url:string}|null */
	private static $uploads = null;

	/**
	 * La carpeta de subidas de la instalación (la del sitio principal: en una red la copia es una para todos), respetando
	 * `UPLOADS` y la opción `upload_path` (`wp_upload_dir()`). La URL va por `content_url()` del sitio actual si la carpeta
	 * está dentro de `wp-content` (cada sitio la pide a su propio dominio, P-4); si no, la de `wp_upload_dir()`.
	 *
	 * @return array{dir:string,url:string,stream:bool}
	 */
	private static function uploads_root(): array {
		if ( null !== self::$uploads ) {
			return self::$uploads;
		}
		$dir = defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR . '/uploads' : self::plugin_dir() . '/../../uploads';
		$url = function_exists( 'content_url' ) ? rtrim( content_url( 'uploads/' ), '/' ) : '/wp-content/uploads';
		if ( function_exists( 'wp_upload_dir' ) ) {
			$switch = function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'is_main_site' ) && ! is_main_site() && function_exists( 'get_main_site_id' );
			if ( $switch ) {
				switch_to_blog( get_main_site_id() );
			}
			$up = wp_upload_dir( null, false );
			if ( $switch ) {
				restore_current_blog();
			}
			if ( is_array( $up ) && empty( $up['error'] ) && ! empty( $up['basedir'] ) ) {
				$dir     = rtrim( str_replace( '\\', '/', (string) $up['basedir'] ), '/' );
				$content = defined( 'WP_CONTENT_DIR' ) ? rtrim( str_replace( '\\', '/', WP_CONTENT_DIR ), '/' ) . '/' : '';
				if ( '' !== $content && 0 === strpos( $dir . '/', $content ) && function_exists( 'content_url' ) ) {
					$url = rtrim( content_url( substr( $dir, strlen( $content ) ) . '/' ), '/' );
				} elseif ( ! empty( $up['baseurl'] ) ) {
					$url = rtrim( (string) $up['baseurl'], '/' );
				}
			}
		}
		// Subidas en un servicio remoto (un plugin de S3 o similar con su envoltorio `s3://…`): la copia no se intenta y los
		// originales salen por PHP (resolve()).
		$stream        = function_exists( 'wp_is_stream' ) ? (bool) wp_is_stream( $dir ) : (bool) preg_match( '#^[a-z][a-z0-9+.-]*://#i', $dir );
		self::$uploads = array( 'dir' => $dir, 'url' => $url, 'stream' => $stream );
		return self::$uploads;
	}

	/**
	 * ¿Están los originales copiados y el servidor los sirve? (`.sin-http`: la comprobación por HTTP vio que `uploads`
	 * niega esos tipos de archivo, revisión F3-2; entonces siguen saliendo por PHP).
	 */
	public static function deployed(): bool {
		$dir = self::base()['dir'];
		return is_file( $dir . '/.listo' ) && ! is_file( $dir . '/.sin-http' );
	}

	/** ¿La carpeta en uso quedó marcada para retirar (otro sitio de la red encendió la marca)? */
	private static function retiring(): bool {
		return is_file( self::base()['dir'] . '/.retirar' );
	}

	/** Engancha los filtros de URL; lo llama pro-elements.php antes de cargar el núcleo. */
	public static function boot(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		// La limpieza programada también corre con el paquete de siempre (P-5): al pasar de un paquete transformado a uno de
		// siempre, las carpetas de originales quedan para retirar y las borra esta tarea un día después.
		if ( function_exists( 'add_action' ) ) {
			add_action( self::CLEANUP_HOOK, array( __CLASS__, 'cleanup' ) );
		}
		if ( '' === self::mode() ) {
			return;
		}
		$done = true;
		// Al cambiar de versión (del paquete de siempre a éste, o de una versión B a otra) se purgan una vez las cachés de
		// página conocidas, aunque el despliegue falle: el HTML guardado apunta a `elementor/assets/…` o a
		// `base-<versión anterior>/`. Después de responder.
		if ( function_exists( 'get_option' ) && function_exists( 'add_action' ) && self::version() !== (string) get_option( self::PURGED_OPTION, '' ) ) {
			add_action( 'shutdown', array( __CLASS__, 'purge_once' ), PHP_INT_MAX - 1 );
		}
		// Un original pedido por URL mientras no están desplegados (P-1): se sirve y la petición termina aquí.
		if ( self::stream_request() ) {
			self::serve( (string) $_GET[ self::STREAM_PARAM ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- archivo público del paquete, lista cerrada.
		}
		self::resolve();
		// Antes de `init` sin la lista de complementos en caché, la marca se decide «apagada» (I-4): se arma la lista
		// cuando todo cargó, para las peticiones siguientes.
		if ( class_exists( Addons::class ) && 'on' === Toggle::values()['mode'] && ! Toggle::values()['force'] && null === Addons::cached() ) {
			add_action( 'wp_loaded', array( Addons::class, 'detect' ) );
		}
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'network_admin_notices', array( __CLASS__, 'notice' ) );
		add_filter( 'site_status_tests', array( __CLASS__, 'health_tests' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'rest_routes' ) );
		add_filter( 'plugins_url', array( __CLASS__, 'plugins_url' ), 1, 3 );
		add_filter( 'style_loader_src', array( __CLASS__, 'asset_src' ), 1 );
		add_filter( 'script_loader_src', array( __CLASS__, 'asset_src' ), 1 );
		add_filter( 'load_script_translation_file', array( __CLASS__, 'translation_file' ), 20, 3 );
		add_filter( 'pre_load_script_translations', array( __CLASS__, 'original_translations' ), 10, 4 );
		add_filter( 'lang_dir_for_domain', array( __CLASS__, 'lang_dir' ), 20, 3 );
		add_filter( 'load_translation_file', array( __CLASS__, 'php_translation_file' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'after_update' ), 20, 2 );
		// Marca apagada: el núcleo calcula ELEMENTOR_URL al incluirse (antes de este filtro), así que lo que arma con
		// `urls.assets` de su configuración (los trozos de webpack, las librerías) apuntaría a las copias transformadas. Se
		// corrige en su origen, en la configuración del front, del escritorio, del editor y de la consola (revisión F3-2):
		// así el escritorio y admin-ajax no necesitan búfer (lo que el editor vuelve a guardar no se reescribe). El HTML del
		// front pasa además por un búfer entero (URL sueltas y la palabra enmascarada).
		if ( 'off' === self::mode() ) {
			add_filter( 'elementor/frontend/assets_url', array( __CLASS__, 'off_assets_url' ), 999 );
			foreach ( array( 'elementor/frontend/localize_settings', 'elementor/common/localize_settings', 'elementor/editor/localize_settings', 'elementor/admin/localize_settings' ) as $hook ) {
				add_filter( $hook, array( __CLASS__, 'off_settings' ), 999 );
			}
			add_action( 'template_redirect', array( __CLASS__, 'start_off_buffer' ), 0 );
			// El contenido del constructor también al pintarse: si otro búfer de más arriba junta la página con
			// `ob_get_clean()` (el fragmento «final_output»), PHP no la pasa por el nuestro (revisión F3-3, N-7).
			add_filter( 'elementor/frontend/the_content', array( __CLASS__, 'off_content' ), 999 );
			// La API REST no pasa por el búfer (P-3): lo que arma con `ELEMENTOR_ASSETS_URL` también va a los originales.
			add_filter( 'rest_pre_echo_response', array( __CLASS__, 'off_rest' ), 999, 3 );
		}
		// El JS transformado abre la vista previa del editor con `dg-preview` (D-12): se traduce antes de que el núcleo
		// mire la petición.
		if ( 'on' === self::mode() && class_exists( Editor_Layer::class ) ) {
			Editor_Layer::preview_request();
		}
	}

	/** Pantallas del escritorio que descargan, suben o redirigen: su salida no pasa por el búfer. */
	const OFF_SKIP = array( 'admin-post.php', 'async-upload.php', 'export.php', 'media-upload.php', 'download.php' );

	/**
	 * Marca apagada: que estén los originales desplegados. Si no están (se están desplegando, falló el despliegue o
	 * `uploads` no se puede escribir), la petición sigue con la marca APAGADA y los originales que cambiaron salen del
	 * paquete por PHP (`serve()`): el HTML de siempre con los assets de siempre, sin la capa de marca, así que ni los
	 * complementos de terceros ni el editor sin validar quedan expuestos (P-1). El despliegue se hace después de responder
	 * (`deploy_later()`), nunca desde WP-CLI (P-5) ni durante la espera tras un fallo.
	 */
	public static function resolve(): void {
		if ( 'off' !== self::mode() ) {
			return;
		}
		if ( self::deployed() && ( ! self::retiring() || self::unretire( self::version() ) ) ) {
			return;
		}
		self::$fallback = true;
		if ( ! self::cli() && ! self::in_backoff() && ! self::uploads_root()['stream'] && function_exists( 'add_action' ) ) {
			add_action( 'shutdown', array( __CLASS__, 'deploy_later' ), PHP_INT_MAX );
		}
	}

	/**
	 * ¿Corre en la línea de órdenes? WP-CLI y también `php wp-cron.php` desde el cron del sistema (revisión F3-2), que
	 * puede correr como root: ahí nunca se copia (dejaría carpetas que el servidor web no puede borrar). Filtrable para
	 * las pruebas.
	 */
	private static function cli(): bool {
		// Sin método HTTP, con cualquier SAPI (también `php-cgi` desde el cron, revisión F3-3); Playground (php-wasm) dice
		// `cli` pero atiende peticiones web y sí lo tiene.
		$cli = ( defined( 'WP_CLI' ) && WP_CLI ) || empty( $_SERVER['REQUEST_METHOD'] );
		return function_exists( 'apply_filters' ) ? (bool) apply_filters( 'digitalisimo_elements_marca_cli', $cli ) : $cli;
	}

	/**
	 * Al terminar la petición (ya respondida, con `fastcgi_finish_request` o `litespeed_finish_request` si existen): se
	 * despliega. Si queda listo, se purgan las cachés de página: las páginas guardadas mientras tanto piden los originales
	 * por PHP, que siguen funcionando pero son más lentos.
	 */
	public static function deploy_later(): void {
		if ( self::cli() || self::deployed() ) {
			return;
		}
		$dir = self::base()['dir'];
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			@fastcgi_finish_request(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			@litespeed_finish_request(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		@ignore_user_abort( true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_file( $dir . '/.sin-http' ) ) {
			// La copia nueva se comprueba por HTTP dentro de deploy(), antes de darla por lista.
			if ( self::ensure() && self::deployed() ) {
				self::purge_caches();
			}
			return;
		}
		// Una copia que el servidor no servía: tras la espera se vuelve a comprobar.
		if ( self::in_backoff() ) {
			return;
		}
		$stamp   = json_decode( (string) @file_get_contents( $dir . '/.listo' ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
		$problem = self::http_check( array_keys( is_array( $stamp ) && is_array( $stamp['list'] ?? null ) ? $stamp['list'] : array() ), self::base()['url'] );
		if ( '' !== $problem ) {
			@file_put_contents( $dir . '/.sin-http', $problem ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
			self::record_failure( self::version(), 'el servidor no sirve los archivos copiados en uploads (' . $problem . ')' );
			return;
		}
		@unlink( $dir . '/.sin-http' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( function_exists( 'delete_option' ) ) {
			delete_option( self::FAIL_OPTION );
		}
		self::purge_caches();
	}

	/** Lo que se pide por HTTP para saber si el servidor sirve la copia: archivos que el front carga y su tipo. */
	const HTTP_PROBES = array(
		'js'   => array( 'motor/assets/js/frontend.min.js', '#javascript|ecmascript#i' ),
		'css'  => array( 'motor/assets/css/frontend.min.css', '#text/css#i' ),
		'svg'  => array( 'motor/assets/shapes/', '#image/svg\+xml#i' ),
		// Un JSON lo pide el front con fetch y lo lee sea cual sea su tipo: también vale `text/plain` (Apache sin el tipo
		// de .json). Una página de error con 200 (`text/html`), no.
		'json' => array( 'motor/assets/', '#json|text/plain#i' ),
	);

	/**
	 * Pide por HTTP, bajo `$url` (la carpeta de la copia), un archivo de cada tipo de `motor/assets/` que el front carga
	 * de verdad (revisión F3-3, N-3): `frontend.min.js`, `frontend.min.css`, un separador SVG y un JSON de `motor/assets/`.
	 * Mira también el tipo: un 200 con `text/plain` y `nosniff` no ejecuta el JS. '' si responden bien o si no se puede
	 * saber (el sitio no se llama a sí mismo, o responde 5xx o una redirección: un sitio en mantenimiento no manda a toda
	 * la red por PHP); si no, el primero que falló.
	 *
	 * @param string[] $list rutas de la copia
	 */
	public static function http_check( array $list, string $url ): string {
		if ( ! function_exists( 'wp_remote_get' ) || ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
			return '';
		}
		$picks = array();
		foreach ( self::HTTP_PROBES as $ext => $probe ) {
			foreach ( $list as $rel ) {
				$rel = (string) $rel;
				if ( ( $rel === $probe[0] || ( '/' === substr( $probe[0], -1 ) && 0 === strpos( $rel, $probe[0] ) && strtolower( (string) pathinfo( $rel, PATHINFO_EXTENSION ) ) === $ext ) ) ) {
					$picks[ $ext ] = $rel;
					break;
				}
			}
		}
		foreach ( $picks as $ext => $rel ) {
			$res = wp_remote_get( $url . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $rel ) ) ), array( 'timeout' => 5, 'redirection' => 0, 'sslverify' => false ) );
			if ( function_exists( 'is_wp_error' ) && is_wp_error( $res ) ) {
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			if ( in_array( $code, array( 401, 403, 404, 406, 410, 415 ), true ) ) {
				return 'HTTP ' . $code . ' en ' . $rel;
			}
			if ( 200 !== $code ) {
				continue; // 5xx, redirección: no se sabe.
			}
			$type = function_exists( 'wp_remote_retrieve_header' ) ? self::last_header( wp_remote_retrieve_header( $res, 'content-type' ) ) : '';
			if ( '' !== $type && ! preg_match( self::HTTP_PROBES[ $ext ][1], $type ) ) {
				return 'tipo ' . $type . ' en ' . $rel;
			}
		}
		return '';
	}

	/**
	 * Una cabecera de `wp_remote_retrieve_header()`: con la cabecera repetida es una lista, y el navegador se queda con la
	 * última.
	 *
	 * @param mixed $value
	 */
	private static function last_header( $value ): string {
		if ( is_array( $value ) ) {
			$value = array() === $value ? '' : end( $value );
		}
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/** Despliega si no hay un fallo reciente (espera creciente). `cerrojo`: otra petición lo está haciendo. */
	public static function ensure(): bool {
		if ( self::cli() || self::in_backoff() ) {
			return false;
		}
		return self::deploy();
	}

	/** @return array{version:string,fails:int,at:int,error:string} el último fallo anotado ('' si ninguno). */
	public static function failure(): array {
		$raw = function_exists( 'get_option' ) ? get_option( self::FAIL_OPTION, array() ) : array();
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'version' => (string) ( $raw['version'] ?? '' ),
			'fails'   => (int) ( $raw['fails'] ?? 0 ),
			'at'      => (int) ( $raw['at'] ?? 0 ),
			'error'   => (string) ( $raw['error'] ?? '' ),
		);
	}

	/** Espera tras el fallo n: 5 min, 10, 20… hasta 6 h. */
	public static function backoff( int $fails ): int {
		return (int) min( 21600, 300 * ( 2 ** max( 0, min( 7, $fails - 1 ) ) ) );
	}

	/** ¿Hay que esperar antes de reintentar? (un fallo reciente de esta misma versión) */
	public static function in_backoff( ?int $now = null ): bool {
		$f = self::failure();
		return $f['fails'] > 0 && $f['version'] === self::version() && ( $now ?? time() ) < $f['at'] + self::backoff( $f['fails'] );
	}

	/**
	 * Anota un fallo. `$counted`: el intento ya se contó al empezar (`start_attempt()`), sólo cambia el motivo.
	 */
	private static function record_failure( string $version, string $error, bool $counted = false ): void {
		if ( ! function_exists( 'update_option' ) ) {
			return;
		}
		$f     = self::failure();
		$fails = $f['version'] === $version ? $f['fails'] : 0;
		update_option(
			self::FAIL_OPTION,
			array(
				'version' => $version,
				'fails'   => $counted ? max( 1, $fails ) : $fails + 1,
				'at'      => time(),
				'error'   => substr( $error, 0, 300 ),
			),
			false
		);
	}

	/** Veces seguidas que el cerrojo puede estar ocupado sin un despliegue anotado antes de contarlo como fallo. */
	const LOCK_LIMIT = 3;

	/**
	 * El cerrojo está ocupado. Si hay un despliegue anotado y reciente, es lo normal. Si no (un `flock` colgado en un NFS
	 * o un FUSE, revisión F3-2), tras `LOCK_LIMIT` veces seguidas cuenta como fallo: espera creciente y aviso, en vez de
	 * servir por PHP para siempre sin decir nada.
	 */
	private static function note_lock( string $version ): void {
		if ( ! function_exists( 'update_option' ) ) {
			return;
		}
		$f = self::failure();
		if ( self::RUNNING === $f['error'] && $f['version'] === $version && time() - $f['at'] < 600 ) {
			return;
		}
		$raw   = get_option( self::FAIL_OPTION, array() );
		$raw   = is_array( $raw ) ? $raw : array();
		$locks = ( ( $raw['version'] ?? '' ) === $version ? (int) ( $raw['locks'] ?? 0 ) : 0 ) + 1;
		if ( $locks >= self::LOCK_LIMIT ) {
			self::record_failure( $version, 'el cerrojo de la copia sigue ocupado sin que nadie copie (¿el sistema de archivos no admite flock?)' );
			return;
		}
		$raw['version'] = $version;
		$raw['locks']   = $locks;
		update_option( self::FAIL_OPTION, $raw, false );
	}

	/**
	 * Antes de desplegar se anota el intento como un fallo «no terminó» (P-2): si la petición muere por tiempo o por
	 * memoria (nada lo atrapa), cuenta como fallo, las demás peticiones no reintentan enseguida (espera creciente) y se
	 * avisa. Al terminar bien se borra; si falla con un motivo, se cambia el motivo sin contarlo dos veces.
	 */
	private static function start_attempt( string $version ): void {
		self::record_failure( $version, self::RUNNING );
	}

	/**
	 * El cerrojo de una versión: `flock` sobre `base-<versión>.lock`, que el sistema suelta solo si la petición muere
	 * (P-2: ni cerrojos colgados ni dos peticiones que toman a la vez uno «vencido»). Mientras el plugin está activo el
	 * archivo no se borra (borrarlo dejaría a otra petición con un cerrojo sobre un archivo que ya no es el de todos); al
	 * desactivarlo o desinstalarlo, sí (`remove_all()`).
	 *
	 * @return resource|null|false el cerrojo; null si otra petición lo tiene; false si no se puede crear el archivo.
	 */
	private static function lock( string $version, bool $wait = false ) {
		$file = self::base( $version )['dir'] . '.lock';
		if ( is_dir( $file ) ) {
			@rmdir( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- el cerrojo de carpeta de versiones anteriores.
		}
		// El archivo del cerrojo se borra al terminar (deploy(), delete_retired()): quien lo tomó esperando sobre el archivo
		// ya borrado no tiene el cerrojo de todos, así que lo suelta y lo vuelve a pedir sobre el archivo actual.
		for ( $try = 0; $try < 3; $try++ ) {
			$h = @fopen( $file, 'c' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
			if ( ! $h ) {
				return false;
			}
			if ( ! flock( $h, $wait ? LOCK_EX : LOCK_EX | LOCK_NB ) ) {
				fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				return null;
			}
			if ( self::same_lock_file( $h, $file ) ) {
				return $h;
			}
			self::unlock( $h );
		}
		return null;
	}

	/** ¿Es `$h` (ya con flock) el archivo que hoy está en `$file`? Si lo borraron mientras se esperaba, no. */
	public static function same_lock_file( $h, string $file ): bool {
		clearstatcache( true, $file );
		$disk = @stat( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$open = @fstat( $h ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return is_array( $disk ) && is_array( $open ) && $disk['ino'] === $open['ino'] && $disk['dev'] === $open['dev'];
	}

	/** @param resource $h */
	private static function unlock( $h ): void {
		flock( $h, LOCK_UN );
		fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Una carpeta desplegada y marcada para retirar vuelve a estar en uso (otro sitio de la red apagó la marca): se
	 * desmarca con el cerrojo de su versión, así `cleanup()` no la borra entre medio (P-5).
	 */
	private static function unretire( string $version ): bool {
		$h = self::lock( $version );
		if ( ! $h ) {
			return false;
		}
		$base = self::base( $version );
		clearstatcache();
		$ok = is_file( $base['dir'] . '/.listo' );
		if ( $ok && is_file( $base['dir'] . '/.retirar' ) ) {
			@unlink( $base['dir'] . '/.retirar' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		self::unlock( $h );
		return $ok;
	}

	/**
	 * El búfer de la marca apagada, sólo en el front y uno por petición, entero (revisión F3-2: por bloques desordenaba y
	 * perdía bytes cuando otro búfer de más arriba junta la página en `shutdown`, con búferes anidados y con
	 * `ob_end_clean`). El escritorio y admin-ajax no llevan búfer: lo que necesitan (`urls.assets`) se corrige en su
	 * origen (`off_settings()`), y así nada de lo que el editor vuelve a guardar se reescribe.
	 */
	public static function start_off_buffer(): void {
		// También sin la copia desplegada (P-1): entonces las URL de lo que cambió van por PHP.
		if ( self::$buffer || 'off' !== self::mode() || self::cli() || ( function_exists( 'is_admin' ) && is_admin() ) || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) ) {
			return;
		}
		if ( in_array( (string) ( $GLOBALS['pagenow'] ?? '' ), self::OFF_SKIP, true ) ) {
			return;
		}
		self::$buffer = true;
		ob_start( array( __CLASS__, 'off_urls' ) );
	}

	/** @var bool ¿ya empezó el búfer de esta petición? (guarda de reentrada) */
	private static $buffer = false;

	/**
	 * `elementor/frontend/the_content`: las URL del contenido pintado (la de la imagen de relleno guardada, etc.). Menos
	 * dentro del transformador de componentes (revisión breve de la ronda 3): lo que pinta un componente va a la caché de
	 * elementos (`_elementor_element_cache`, 24 h) y la carpeta `base-<versión>` se borra al actualizar; el filtro del
	 * documento entero (`Frontend::get_builder_content()`) corre después sobre todo, también lo que sale de esa caché.
	 */
	public static function off_content( $content ) {
		if ( ! is_string( $content ) || 'off' !== self::mode() || ( function_exists( 'is_admin' ) && is_admin() ) || self::in_component() ) {
			return $content;
		}
		return self::off_text( $content );
	}

	/** Clase del núcleo que pinta un componente y pasa su HTML por `elementor/frontend/the_content`. */
	const COMPONENT_TRANSFORMER = 'Elementor\\Modules\\Components\\Transformers\\Component_Instance_Transformer';

	/** ¿Llega el filtro desde el transformador de componentes? (unos pocos marcos: el filtro, `apply_filters` y él) */
	private static function in_component(): bool {
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 8 ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
			if ( isset( $frame['class'] ) && self::COMPONENT_TRANSFORMER === ltrim( (string) $frame['class'], '\\' ) ) {
				return true;
			}
		}
		return false;
	}

	/** `elementor/frontend/assets_url`: la carpeta de los originales (copia desplegada o por PHP). */
	public static function off_assets_url( $url ) {
		return is_string( $url ) && 'off' === self::mode() ? self::off_text( $url ) : $url;
	}

	/**
	 * Configuración del núcleo para el JS (`urls`): sus URL de `…/motor/assets/` (la carpeta, de donde webpack arma sus
	 * trozos, y los archivos que cambiaron) a los originales. Sólo `urls`: el resto (documentos, ajustes) es del cliente.
	 *
	 * @param mixed $settings
	 * @return mixed
	 */
	public static function off_settings( $settings ) {
		if ( 'off' !== self::mode() || ! is_array( $settings ) || ! isset( $settings['urls'] ) || '' === self::plugin_url() ) {
			return $settings;
		}
		$settings['urls'] = self::off_deep( $settings['urls'], self::plugin_url() . 'motor/assets/', 0 );
		return $settings;
	}

	/**
	 * ¿La respuesta es texto que puede llevar URL de assets (HTML, JSON, JavaScript, XML)? Una descarga (adjunto o tipo
	 * binario) sale tal cual. Sin Content-Type declarado, WordPress sirve HTML.
	 */
	public static function textual_response( ?array $headers = null ): bool {
		$headers = null === $headers ? ( function_exists( 'headers_list' ) ? headers_list() : array() ) : $headers;
		foreach ( $headers as $header ) {
			if ( 0 === stripos( $header, 'content-disposition:' ) && false !== stripos( $header, 'attachment' ) ) {
				return false;
			}
		}
		foreach ( $headers as $header ) {
			if ( 0 === stripos( $header, 'content-type:' ) ) {
				return (bool) preg_match( '#(text/html|json|javascript|xml)#i', $header );
			}
		}
		return true;
	}

	/**
	 * Con la marca apagada: `…/motor/assets/` del plugin → la carpeta de los originales (también con `\/`), y la palabra
	 * enmascarada de vuelta.
	 */
	public static function off_urls( $out ) {
		if ( ! is_string( $out ) || '' === $out || ! self::textual_response() ) {
			return $out;
		}
		return self::off_text( $out );
	}

	/** Lo mismo que `off_urls()` sobre un texto cualquiera (sin mirar las cabeceras de la respuesta). */
	public static function off_text( string $out ): string {
		// Lo que el paquete enmascara para el servidor (separadores SVG y twig: `&#101;lementor-…`) sale con la palabra,
		// como en el paquete de siempre (M-6 de la revisión F2): quien lea el HTML en el servidor (análisis de CSS usado,
		// cachés, otros plugins) ve lo mismo que hoy.
		if ( false !== strpos( $out, '&#101;lementor' ) ) {
			$out = str_replace( '&#101;lementor', 'elementor', $out );
		}
		$from = self::plugin_url() . 'motor/assets/';
		// URL guardadas con la carpeta del repositorio (`…/elementor/assets/`, p. ej. la imagen de relleno en
		// `_elementor_data`): en el paquete la carpeta es `motor/` (revisión F3-2).
		$legacy = self::plugin_url() . 'elementor/assets/';
		if ( '' !== self::plugin_url() && ( false !== strpos( $out, $legacy ) || false !== strpos( $out, str_replace( '/', '\\/', $legacy ) ) ) ) {
			$out = str_replace( array( $legacy, str_replace( '/', '\\/', $legacy ) ), array( $from, str_replace( '/', '\\/', $from ) ), $out );
		}
		if ( false === strpos( $out, 'motor' ) ) {
			return $out;
		}
		// Cada URL de un archivo que cambió, y la carpeta suelta (`urls.assets`, de donde webpack arma sus trozos), a los
		// originales (la copia desplegada o, sin ella, por PHP, P-1); lo que no cambió es igual en el plugin y sale de ahí.
		foreach ( array( false, true ) as $escaped ) {
			$prefix = $escaped ? str_replace( '/', '\\/', $from ) : $from;
			if ( false === strpos( $out, $prefix ) ) {
				continue;
			}
			$new = preg_replace_callback(
				'#' . preg_quote( $prefix, '#' ) . '((?:[A-Za-z0-9._~%@+-]|' . ( $escaped ? '\\\\/' : '/' ) . ')*)#',
				static function ( $m ) use ( $escaped ) {
					$rel = 'motor/assets/' . ( $escaped ? str_replace( '\\/', '/', $m[1] ) : $m[1] );
					$url = '' === $m[1] || '/' === substr( $rel, -1 ) || self::changed( $rel ) ? self::origin_url( $rel ) : self::plugin_url() . $rel;
					return $escaped ? str_replace( '/', '\\/', $url ) : $url;
				},
				$out
			);
			// Si PCRE falla (límite de retroceso en una página enorme), la página sale como estaba, nunca en blanco.
			$out = is_string( $new ) ? $new : $out;
		}
		return $out;
	}

	/** URL del original de `$rel` (`motor/…` o `p/…`): en la copia desplegada o, sin ella, por PHP. */
	private static function origin_url( string $rel ): string {
		return self::streaming() ? self::stream_url( $rel ) : self::base()['url'] . '/' . $rel;
	}

	/**
	 * Respuestas REST con la marca apagada (P-3): cada cadena con una URL de `…/motor/assets/` que cambió va a los
	 * originales, como en el HTML. Nunca con `context=edit` (datos en bruto que el cliente vuelve a guardar: no se escribe
	 * en su contenido una URL de uploads), y la palabra enmascarada no se toca (es contenido del cliente).
	 *
	 * @param mixed $result
	 * @param mixed $server
	 * @param mixed $request
	 * @return mixed
	 */
	public static function off_rest( $result, $server = null, $request = null ) {
		if ( 'off' !== self::mode() || ( is_object( $request ) && method_exists( $request, 'get_param' ) && 'edit' === $request->get_param( 'context' ) ) ) {
			return $result;
		}
		$from = self::plugin_url() . 'motor/assets/';
		return '' === self::plugin_url() ? $result : self::off_deep( $result, $from, 0 );
	}

	/**
	 * @param mixed $value
	 * @return mixed
	 */
	private static function off_deep( $value, string $from, int $depth ) {
		if ( is_string( $value ) ) {
			return false !== strpos( $value, $from ) || false !== strpos( $value, str_replace( '/', '\\/', $from ) ) ? self::off_urls_only( $value ) : $value;
		}
		if ( $depth > 64 ) {
			return $value;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::off_deep( $item, $from, $depth + 1 );
			}
		} elseif ( $value instanceof \stdClass ) {
			foreach ( get_object_vars( $value ) as $key => $item ) {
				$value->$key = self::off_deep( $item, $from, $depth + 1 );
			}
		}
		return $value;
	}

	/** `off_text()` sin devolver la palabra enmascarada. */
	private static function off_urls_only( string $text ): string {
		$parts = explode( '&#101;lementor', $text );
		foreach ( $parts as $i => $part ) {
			$parts[ $i ] = self::off_text( $part );
		}
		return implode( '&#101;lementor', $parts );
	}

	/** ¿Salen los originales por PHP en esta petición? (marca apagada sin la copia desplegada) */
	public static function streaming(): bool {
		return self::$fallback || ! self::deployed();
	}

	/** ¿El paquete publicó este original con otro nombre o transformado? (lo demás es igual al original) */
	public static function changed( string $rel ): bool {
		return array_key_exists( $rel, self::index() );
	}

	/**
	 * URL con la que el paquete sirve un original por PHP (`serve()`): en `admin-ajax.php`, que no es una página (una
	 * caché que no mire la consulta nunca guarda un CSS como la portada, revisión F3-2) y que las cachés de página y los
	 * CDN ya no guardan. La ruta va al final de la consulta: webpack le suma el nombre de sus trozos.
	 */
	public static function stream_url( string $rel ): string {
		$ajax = function_exists( 'admin_url' ) ? admin_url( 'admin-ajax.php' ) : '/wp-admin/admin-ajax.php';
		$path = implode( '/', array_map( 'rawurlencode', explode( '/', $rel ) ) );
		return $ajax . '?' . self::STREAM_PARAM . '=' . rawurlencode( self::version() ) . '/' . $path;
	}

	/**
	 * «Salud del sitio» con los originales por PHP: ¿el servidor deja pedirlos? (revisión F3-3, N-5: un `/wp-admin/`
	 * restringido por IP o contraseña sin excepción para `admin-ajax.php`). '' si responde o no se sabe; si no, el código.
	 */
	public static function ajax_check(): string {
		if ( ! function_exists( 'wp_remote_get' ) || ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
			return '';
		}
		$res = wp_remote_get( self::stream_url( 'motor/assets/js/frontend.min.js' ), array( 'timeout' => 5, 'redirection' => 0, 'sslverify' => false ) );
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $res ) ) {
			return '';
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		return in_array( $code, array( 401, 403, 429 ), true ) ? 'HTTP ' . $code . ' en admin-ajax.php' : '';
	}

	/** ¿Pide esta petición un original por PHP? Sólo en admin-ajax.php: en una página el parámetro se ignora. */
	public static function stream_request(): bool {
		return defined( 'DOING_AJAX' ) && DOING_AJAX && isset( $_GET[ self::STREAM_PARAM ] ) && is_string( $_GET[ self::STREAM_PARAM ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Un original del paquete por su ruta (`motor/…` del núcleo o `p/…` de PRO y de los módulos), con la misma lista
	 * cerrada que el despliegue: nada que un servidor pueda ejecutar, ni idiomas, ni lo que no se publica, y sólo los tipos
	 * de `TYPES`. Las hojas de estilo llevan sus url() relativos ya resueltos (la URL tiene la ruta en la consulta).
	 *
	 * @return array{0:string,1:string}|null tipo y contenido, o null si no existe o no se sirve.
	 */
	public static function original_response( string $raw ): ?array {
		$raw = (string) preg_replace( '/[?#].*$/s', '', rawurldecode( $raw ) );
		// El JS del núcleo arma a veces `urls.assets + '/shapes/…'` (doble barra): se colapsa (revisión F3-3, N-6).
		$raw = (string) preg_replace( '#/{2,}#', '/', $raw );
		if ( false !== strpbrk( $raw, "\\\0" ) || ! preg_match( '#^[0-9A-Za-z.]+/((?:motor|p)/.+)$#', $raw, $m ) || preg_match( '#(^|/)\.{1,2}(/|$)|//#', $m[1] ) ) {
			return null;
		}
		$rel  = $m[1];
		$ext  = strtolower( (string) pathinfo( $rel, PATHINFO_EXTENSION ) );
		$type = self::TYPES[ $ext ] ?? '';
		if ( '' === $type || preg_match( self::EXECUTABLE, $rel ) ) {
			return null;
		}
		$index = self::index();
		$data  = null;
		if ( 0 === strpos( $rel, 'p/' ) ) {
			$original = substr( $rel, 2 );
			if ( array_key_exists( $original, $index ) && self::deployable_extra( $original ) ) {
				$data = self::original( $original );
			}
		} elseif ( ! self::blocked( $rel ) ) {
			if ( array_key_exists( $rel, $index ) ) {
				$data = is_string( $index[ $rel ] ) && ! preg_match( self::EXECUTABLE, $index[ $rel ] ) ? self::original( $rel ) : null;
			} else {
				$file = self::inside( self::plugin_dir() . '/motor', self::plugin_dir() . '/' . $rel );
				$data = '' !== $file ? (string) @file_get_contents( $file ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
		if ( null === $data ) {
			return null;
		}
		if ( 'css' === $ext ) {
			$data = self::stream_css( $data, 0 === strpos( $rel, 'p/' ) ? substr( $rel, 2 ) : $rel );
		}
		return array( $type, $data );
	}

	/**
	 * ¿Queda fuera lo que se sirve del árbol `motor/` sin pasar por el índice? Los idiomas y los nombres publicados, y
	 * cualquier variante en mayúsculas de un original del índice (en un sistema de archivos que no distingue mayúsculas,
	 * `motor/Assets/…` abriría el archivo publicado o un idioma) (revisión F3-2).
	 */
	private static function blocked( string $rel ): bool {
		static $lower = null;
		$lc = strtolower( $rel );
		if ( 0 === strpos( $lc, 'motor/languages/' ) ) {
			return true;
		}
		if ( null === $lower ) {
			$lower = array( 'index' => array(), 'published' => array() );
			foreach ( self::index() as $original => $new ) {
				$lower['index'][ strtolower( (string) $original ) ] = (string) $original;
				if ( is_string( $new ) ) {
					$lower['published'][ strtolower( $new ) ] = true;
				}
			}
		}
		if ( isset( $lower['index'][ $lc ] ) ) {
			return $lower['index'][ $lc ] !== $rel; // un original del índice: sólo con su nombre exacto.
		}
		return isset( $lower['published'][ $lc ] );
	}

	/**
	 * La ruta real de `$file` si es un archivo dentro de `$root` (sin seguir enlaces simbólicos hacia fuera), o ''.
	 */
	private static function inside( string $root, string $file ): string {
		$root = realpath( $root );
		$real = is_link( $file ) ? false : realpath( $file );
		if ( false === $root || false === $real || ! is_file( $real ) ) {
			return '';
		}
		$root = rtrim( str_replace( '\\', '/', $root ), '/' ) . '/';
		return 0 === strpos( str_replace( '\\', '/', $real ), $root ) ? $real : '';
	}

	/** Los url() relativos de una hoja servida por PHP: a lo que cambió, por PHP; a lo demás, al plugin. */
	private static function stream_css( string $css, string $original ): string {
		$plugin = self::plugin_url();
		return self::rewrite_css(
			$css,
			$original,
			static function ( $target ) use ( $plugin, $original ) {
				if ( ! self::changed( $target ) ) {
					return $plugin . $target;
				}
				return self::stream_url( 0 === strpos( $original, 'motor/' ) ? $target : 'p/' . $target );
			}
		);
	}

	/** Cambia cada url() relativo de una hoja (`$original`: su ruta) por lo que devuelve `$resolve( ruta normalizada )`. */
	private static function rewrite_css( string $css, string $original, callable $resolve ): string {
		$out = preg_replace_callback(
			'#url\(\s*([\'"]?)(?!data:|https?:|//|\#|/)([^\'")]+)\1\s*\)#i',
			static function ( $m ) use ( $original, $resolve ) {
				$path = explode( '?', $m[2], 2 );
				$rest = isset( $path[1] ) ? '?' . $path[1] : '';
				return 'url(' . $m[1] . $resolve( self::normalize( dirname( $original ) . '/' . $path[0] ) ) . $rest . $m[1] . ')';
			},
			$css
		);
		return is_string( $out ) ? $out : $css;
	}

	/**
	 * Cabeceras de la respuesta de `serve()`: sin cookies; `private` (revisión F3-3, N-5: `admin-ajax.php` siempre
	 * respondía sin caché, y una caché compartida que ignore la consulta no debe guardar ahí un CSS), un año con
	 * `immutable` sólo si la versión de la URL es la instalada (otra versión, cinco minutos); `Content-Length` sólo si
	 * nadie comprime la salida (con `ob_gzhandler` o `zlib.output_compression` no coincidiría); 404 sin caché.
	 *
	 * @return string[]
	 */
	public static function response_headers( string $raw, ?array $res, ?bool $compressing = null ): array {
		$headers = array( 'X-Content-Type-Options: nosniff' );
		if ( null === $res ) {
			$headers[] = 'Cache-Control: no-store';
			return $headers;
		}
		$compressing = null === $compressing ? self::compressing() : $compressing;
		$version     = (string) strtok( rawurldecode( $raw ), '/' );
		$headers[]   = 'Content-Type: ' . $res[0];
		if ( ! $compressing ) {
			$headers[] = 'Content-Length: ' . strlen( $res[1] );
		}
		$headers[] = $version === self::version() ? 'Cache-Control: private, max-age=31536000, immutable' : 'Cache-Control: private, max-age=300';
		return $headers;
	}

	/** ¿Comprime alguien la salida? (un `ob_gzhandler` abierto por otro plugin o la compresión de zlib) */
	private static function compressing(): bool {
		$zlib = strtolower( (string) ini_get( 'zlib.output_compression' ) );
		return in_array( 'ob_gzhandler', (array) ob_list_handlers(), true ) || ( '' !== $zlib && '0' !== $zlib && 'off' !== $zlib );
	}

	/**
	 * Responde un original pedido por URL y termina la petición (sólo con la marca apagada: encendida no hacen falta y
	 * no se exponen).
	 */
	public static function serve( string $raw ): void {
		$res = 'off' === self::mode() ? self::original_response( $raw ) : null;
		if ( ! headers_sent() ) {
			header_remove( 'Set-Cookie' );
			header_remove( 'Cache-Control' );
			header_remove( 'Expires' );
			header_remove( 'Pragma' );
			foreach ( self::response_headers( $raw, $res ) as $header ) {
				header( $header );
			}
			http_response_code( null === $res ? 404 : 200 );
		}
		echo null === $res ? '' : $res[1]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- archivo del paquete.
		exit;
	}

	/** URL base del plugin (…/plugins/<carpeta>/). */
	private static function plugin_url(): string {
		return function_exists( 'plugins_url' ) ? trailingslashit( plugins_url( '', self::plugin_dir() . '/pro-elements.php' ) ) : '';
	}

	public static function plugins_url( $url, $path = '', $plugin = '' ) {
		return is_string( $url ) ? self::map_url( $url ) : $url;
	}

	public static function asset_src( $src ) {
		return is_string( $src ) ? self::map_url( $src ) : $src;
	}

	/** Una URL del plugin según el modo. Las demás salen igual. */
	public static function map_url( string $url ): string {
		$mark = '/plugins/' . basename( self::plugin_dir() ) . '/';
		$pos  = strpos( $url, $mark );
		if ( false === $pos ) {
			return $url;
		}
		$head  = substr( $url, 0, $pos + strlen( $mark ) );
		$tail  = substr( $url, $pos + strlen( $mark ) );
		$query = '';
		if ( false !== ( $q = strcspn( $tail, '?#' ) ) && $q < strlen( $tail ) ) {
			$query = substr( $tail, $q );
			$tail  = substr( $tail, 0, $q );
		}
		$rel = 0 === strpos( $tail, 'elementor/' ) ? 'motor/' . substr( $tail, 10 ) : $tail;
		// El paquete no trae el JS ni el CSS sin minificar del núcleo que tienen su `.min` (SCRIPT_DEBUG): se sirve el `.min`.
		if ( 0 === strpos( $rel, 'motor/' ) && preg_match( '/(?<!\.min)\.(js|css)$/', $rel ) && array_key_exists( $rel, self::index() ) && null === self::index()[ $rel ] ) {
			$rel = (string) preg_replace( '/\.(js|css)$/', '.min.$1', $rel );
		}
		if ( 'on' === self::mode() ) {
			return $head . self::rename( $rel ) . $query;
		}
		if ( 'off' !== self::mode() ) {
			return $url;
		}
		// Una carpeta (`…/motor/`, la de `Digitalisimo_Elements_Core::asset_paths()`) nunca se mapea: con ella se arman URL
		// que se guardan en `_elementor_data` y el 301 de las URL del plugin Elementor, y la carpeta de la copia lleva la
		// versión y se borra al actualizar (revisión F3-3, N-2). Sólo los archivos van a los originales.
		if ( '' === $rel || '/' === substr( $rel, -1 ) || 'motor' === $rel ) {
			return $head . $rel . $query;
		}
		// Sin la copia desplegada (P-1), lo que cambió sale del paquete por PHP y lo demás del plugin, como siempre.
		$stream = self::streaming();
		$base   = self::base()['url'];
		if ( 0 === strpos( $rel, 'motor/' ) && ! preg_match( self::EXECUTABLE, $rel ) ) {
			if ( ! $stream ) {
				return $base . '/' . $rel . $query;
			}
			return self::changed( $rel ) ? self::stream_url( $rel ) . str_replace( '?', '&', $query ) : $head . $rel . $query;
		}
		if ( 0 === strpos( $rel, 'motor' ) || ! array_key_exists( $rel, self::index() ) ) {
			return $url;
		}
		return $stream ? self::stream_url( 'p/' . $rel ) . str_replace( '?', '&', $query ) : $base . '/p/' . $rel . $query;
	}

	/**
	 * La redirección de una URL del plugin Elementor (`Digitalisimo_Elements_Core::redirect_old_asset()`), ya pasada a la
	 * ruta del núcleo incluido (`…/motor/<archivo>`): si el paquete transformado cambió ese archivo (o lo publicó con otro
	 * nombre), la URL que le toca según el modo (`map_url()`: con la marca apagada, su original en la copia desplegada o
	 * por PHP; encendida, el nombre publicado), para un 302. El 301 de siempre llevaba a la copia transformada con la marca
	 * apagada, y se queda en las cachés del navegador y de los CDN (revisión breve de la ronda 3). '' si no cambió, si no
	 * se publica o con el paquete de siempre: el 301 de siempre.
	 */
	public static function old_asset_url( string $path ): string {
		$mark = '/plugins/' . basename( self::plugin_dir() ) . '/motor/';
		$pos  = strpos( $path, $mark );
		if ( '' === self::mode() || false === $pos ) {
			return '';
		}
		$rel = 'motor/' . substr( $path, $pos + strlen( $mark ) );
		return self::changed( $rel ) && null !== self::index()[ $rel ] ? self::map_url( $path ) : '';
	}

	/** Traducciones JSON de scripts del núcleo: el paquete las publica renombradas (`dg-<idioma>-<md5>.json`). */
	public static function translation_file( $file, $handle = '', $domain = '' ) {
		if ( ! is_string( $file ) || '' === $file || is_readable( $file ) ) {
			return $file;
		}
		$renamed = dirname( $file ) . '/' . self::rename( basename( $file ) );
		if ( is_readable( $renamed ) ) {
			return $renamed;
		}
		$own = self::plugin_dir() . '/motor/languages/' . self::rename( basename( $file ) );
		return is_readable( $own ) ? $own : $file;
	}

	/**
	 * Idiomas del núcleo en el paquete: `elementor-<idioma>.l10n.php` se publica como `dg-<idioma>.l10n.php` (D-8). La
	 * carpeta del núcleo vale para el dominio `elementor` si trae ese idioma con el nombre nuevo (el cargador del núcleo
	 * sólo busca el viejo).
	 */
	public static function lang_dir( $path, $domain = '', $locale = '' ) {
		if ( 'elementor' !== $domain || ! is_string( $locale ) || '' === $locale ) {
			return $path;
		}
		$own = self::plugin_dir() . '/motor/languages/';
		if ( ( $path && glob( rtrim( (string) $path, '/' ) . '/elementor-' . $locale . '.*' ) ) || ! is_readable( $own . self::rename( 'elementor-' . $locale . '.l10n.php' ) ) ) {
			return $path;
		}
		return $own;
	}

	/** `load_translation_file`: el `.l10n.php` del núcleo con su nombre publicado. */
	public static function php_translation_file( $file, $domain = '' ) {
		if ( ! is_string( $file ) || false === stripos( basename( $file ), 'elementor' ) || is_readable( $file ) ) {
			return $file;
		}
		$renamed = dirname( $file ) . '/' . self::rename( basename( $file ) );
		return is_readable( $renamed ) ? $renamed : $file;
	}

	/**
	 * Marca apagada: las traducciones de los scripts del núcleo salen del original (sus claves son las cadenas del JS
	 * original; la copia publicada las trae transformadas, como el JS transformado).
	 */
	public static function original_translations( $translations, $file = '', $handle = '', $domain = '' ) {
		if ( null !== $translations || 'off' !== self::mode() || ! is_string( $file ) || false === strpos( str_replace( '\\', '/', $file ), '/languages/' ) ) {
			return $translations;
		}
		$name = basename( $file );
		foreach ( self::index() as $original => $published ) {
			if ( is_string( $published ) && 0 === strpos( $original, 'motor/languages/' ) && ( basename( $published ) === $name || basename( $original ) === $name ) ) {
				$data = self::original( $original );
				return null !== $data ? $data : $translations;
			}
		}
		return $translations;
	}

	/** @var array|null entradas del archivo de originales (ruta => [desplazamiento, largo, tamaño, sha256]) */
	private static $entries = null;
	/** @var int */
	private static $entries_start = 0;

	/** Lee un original del archivo de datos (el índice del archivo se lee una vez por petición). */
	public static function original( string $rel ): ?string {
		$archive = self::plugin_dir() . '/marca/originales.php';
		$h       = @fopen( $archive, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
		if ( ! $h ) {
			return null;
		}
		if ( null === self::$entries ) {
			fgets( $h );
			self::$entries = array();
			foreach ( (array) json_decode( (string) fgets( $h ), true ) as $e ) {
				self::$entries[ $e[0] ] = $e;
			}
			self::$entries_start = (int) ftell( $h );
		}
		$out = null;
		if ( isset( self::$entries[ $rel ] ) ) {
			$e = self::$entries[ $rel ];
			fseek( $h, self::$entries_start + (int) $e[1] );
			$data = gzinflate( (string) fread( $h, (int) $e[2] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$out  = false !== $data && hash( 'sha256', $data ) === $e[4] ? $data : null;
		}
		fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $out;
	}

	/**
	 * Despliega los originales (una vez por versión, con cerrojo `flock`): el árbol del núcleo sin PHP ni idiomas, con el
	 * original donde el paquete lo transformó, y `p/` con los originales de PRO y de los módulos. Escribe en una carpeta
	 * temporal única, la valida contra el índice (cada archivo esperado, con su tamaño, y nada de más) y sólo entonces la
	 * marca lista (`.listo`, con el recuento) y la cambia de una vez: nadie ve un árbol a medias (P-2). Se corta en el
	 * primer error, que queda anotado (espera creciente antes del siguiente intento); un intento que muere también queda
	 * anotado (`start_attempt()`). Tras desplegar, las carpetas de otras versiones quedan para retirar.
	 * Devuelve si quedó desplegado; si no, el motivo en `$error` (`cerrojo`: otra petición está desplegando).
	 */
	public static function deploy( ?string $version = null ): bool {
		self::$error = '';
		if ( ! self::transformed() ) {
			return false;
		}
		$version = null === $version ? self::version() : $version;
		$base    = self::base( $version );
		if ( self::uploads_root()['stream'] ) {
			self::$error = 'las subidas están en un servicio remoto: los originales salen por PHP';
			return false;
		}
		if ( is_file( $base['dir'] . '/.listo' ) ) {
			return is_file( $base['dir'] . '/.retirar' ) ? self::unretire( $version ) : true;
		}
		if ( ! is_dir( dirname( $base['dir'] ) ) && ! @mkdir( dirname( $base['dir'] ), 0755, true ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			self::$error = 'no se puede escribir en ' . dirname( $base['dir'] );
			self::record_failure( $version, self::$error );
			return false;
		}
		$lock = self::lock( $version );
		if ( null === $lock ) {
			self::$error = 'cerrojo';
			self::note_lock( $version );
			return false;
		}
		if ( false === $lock ) {
			self::$error = 'no se puede escribir en ' . dirname( $base['dir'] );
			self::record_failure( $version, self::$error );
			return false;
		}
		clearstatcache();
		if ( is_file( $base['dir'] . '/.listo' ) ) { // otra petición terminó mientras ésta llegaba al cerrojo.
			self::unlock( $lock );
			return true;
		}
		self::start_attempt( $version );
		self::remove_orphans( $version );
		$tmp      = $base['dir'] . '.tmp-' . getmypid() . '-' . self::token();
		$expected = array();
		$http     = '';
		$ok       = true;
		try {
			$published = self::published();
			$plugin    = self::plugin_dir();
			$iterator  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $plugin . '/motor', \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $iterator as $file ) {
				$rel      = 'motor/' . str_replace( '\\', '/', substr( (string) $file, strlen( $plugin . '/motor/' ) ) );
				$original = $published[ $rel ] ?? $rel;
				// Sin nada que un servidor pueda ejecutar (`.php`, `.PHP`, `.phtml`, `.phar`, `.php7`…), por el nombre
				// publicado o por el original.
				if ( preg_match( self::EXECUTABLE, $rel ) || preg_match( self::EXECUTABLE, $original ) || 0 === strpos( $rel, 'motor/languages/' ) ) {
					continue;
				}
				$data = isset( $published[ $rel ] ) ? self::original( $original ) : @file_get_contents( (string) $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged
				if ( null === $data || false === $data ) {
					throw new \RuntimeException( 'original dañado o ilegible: ' . $original );
				}
				if ( ! self::write( $tmp . '/' . $original, (string) $data ) ) {
					throw new \RuntimeException( 'no se pudo escribir ' . $original . ' (¿permisos o disco lleno?)' );
				}
				$expected[ $original ] = strlen( (string) $data );
			}
			foreach ( self::index() as $original => $new ) {
				if ( ! self::deployable_extra( $original ) ) {
					continue;
				}
				$data = self::original( $original );
				if ( null === $data ) {
					throw new \RuntimeException( 'original dañado o ilegible: ' . $original );
				}
				if ( preg_match( '/\.css$/i', $original ) ) {
					$data = self::absolute_urls( $data, $original, $base['url'] );
				}
				if ( ! self::write( $tmp . '/p/' . $original, $data ) ) {
					throw new \RuntimeException( 'no se pudo escribir ' . $original . ' (¿permisos o disco lleno?)' );
				}
				$expected[ 'p/' . $original ] = strlen( $data );
			}
			$problem = self::verify( $tmp, $expected );
			if ( '' !== $problem ) {
				throw new \RuntimeException( 'la copia quedó incompleta: ' . $problem );
			}
			// Antes de darla por lista, que el servidor la sirva (revisión F3-3, N-1 y N-4: también al actualizar, y nadie
			// la usa antes de comprobarla): se piden por HTTP los archivos de la carpeta temporal, que está en la misma
			// carpeta de uploads. Si no, la copia queda con `.sin-http` y los originales siguen saliendo por PHP.
			$http = self::http_check( array_keys( $expected ), dirname( $base['url'] ) . '/' . basename( $tmp ) );
			if ( '' !== $http && false === file_put_contents( $tmp . '/.sin-http', $http ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				throw new \RuntimeException( 'no se pudo escribir .sin-http' );
			}
			$stamp = (string) json_encode( array( 'version' => $version, 'files' => count( $expected ), 'bytes' => array_sum( $expected ), 'list' => $expected ), JSON_UNESCAPED_SLASHES );
			if ( false === file_put_contents( $tmp . '/.listo', $stamp ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				throw new \RuntimeException( 'no se pudo escribir .listo' );
			}
			self::rmdir( $base['dir'] ); // lo que dejó un despliegue anterior sin terminar (no tiene .listo).
			if ( ! @rename( $tmp, $base['dir'] ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				throw new \RuntimeException( 'no se pudo mover la carpeta temporal a ' . $base['dir'] );
			}
		} catch ( \Throwable $e ) {
			$ok          = false;
			self::$error = $e->getMessage();
		}
		if ( ! $ok ) {
			self::rmdir( $tmp );
			self::record_failure( $version, self::$error, true );
		} elseif ( '' !== $http ) {
			self::$error = 'el servidor no sirve los archivos copiados en uploads (' . $http . ')';
			self::record_failure( $version, self::$error, true );
			self::retire_others( $base['dir'] );
		} else {
			if ( function_exists( 'delete_option' ) && '' !== self::failure()['version'] ) {
				delete_option( self::FAIL_OPTION );
			}
			self::retire_others( $base['dir'] );
		}
		// Lista la copia, el cerrojo ya no hace falta: quien llegue después ve `.listo` antes de pedirlo, y quien ya esperaba
		// lo vuelve a mirar al tomarlo. Se borra con el cerrojo en mano.
		if ( $ok && is_file( $base['dir'] . '/.listo' ) ) {
			@unlink( $base['dir'] . '.lock' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		self::unlock( $lock );
		return $ok;
	}

	/** Lo que va a `p/`: originales de PRO y de los módulos con una extensión que se sirve. */
	private static function deployable_extra( string $original ): bool {
		return 0 !== strpos( $original, 'motor/' ) && (bool) preg_match( '/\.(css|js|svg|json|woff2?|ttf|eot|png|jpe?g|gif|webp)$/i', $original );
	}

	/** @var array|null ruta publicada → original (sólo lo que el paquete publicó con otro nombre o transformado) */
	private static $published = null;

	/** @return array<string,string> */
	private static function published(): array {
		if ( null === self::$published ) {
			self::$published = array_flip( array_filter( self::index(), 'is_string' ) );
		}
		return self::$published;
	}

	private static function token(): string {
		try {
			return bin2hex( random_bytes( 4 ) );
		} catch ( \Throwable $e ) {
			return (string) mt_rand( 100000, 999999 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand
		}
	}

	/**
	 * Temporales que dejó un despliegue que murió (P-2): los de esta versión (con su cerrojo en mano nadie más escribe
	 * ahí) y, de otras versiones, sólo los viejos (otra versión puede estar desplegando ahora mismo).
	 */
	private static function remove_orphans( string $version, ?int $now = null ): void {
		$now  = $now ?? time();
		$mine = self::base( $version )['dir'] . '.tmp-';
		$up   = dirname( self::base( $version )['dir'] );
		foreach ( array_merge( (array) glob( $up . '/base-[0-9]*.tmp-*', GLOB_ONLYDIR ), (array) glob( $up . '/base-[0-9]*.borrar-*', GLOB_ONLYDIR ) ) as $orphan ) {
			$orphan = (string) $orphan;
			if ( 0 === strpos( $orphan, $mine ) || $now - (int) @filemtime( $orphan ) > self::STALE_TMP ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				self::rmdir( $orphan );
			}
		}
	}

	/**
	 * La carpeta tiene exactamente lo esperado (ruta → tamaño), y lo esperado cubre el índice: cada original publicado del
	 * núcleo (salvo PHP e idiomas) y cada original de PRO y de los módulos que se sirve. '' si está bien; si no, qué falta.
	 */
	private static function verify( string $dir, array $expected ): string {
		foreach ( self::index() as $original => $new ) {
			if ( 0 === strpos( $original, 'motor/' ) ? is_string( $new ) && ! preg_match( self::EXECUTABLE, $original ) && ! preg_match( self::EXECUTABLE, $new ) && 0 !== strpos( $original, 'motor/languages/' ) && ! isset( $expected[ $original ] ) : self::deployable_extra( $original ) && ! isset( $expected[ 'p/' . $original ] ) ) {
				return 'no se copió ' . $original;
			}
		}
		$count = 0;
		if ( is_dir( $dir ) ) {
			$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $f ) {
				$rel = str_replace( '\\', '/', substr( (string) $f, strlen( $dir ) + 1 ) );
				if ( '.listo' === $rel || '.retirar' === $rel ) {
					continue;
				}
				if ( ! isset( $expected[ $rel ] ) || $f->getSize() !== $expected[ $rel ] ) {
					return ( isset( $expected[ $rel ] ) ? 'tamaño distinto en ' : 'sobra ' ) . $rel;
				}
				++$count;
			}
		}
		return count( $expected ) === $count ? '' : 'faltan ' . ( count( $expected ) - $count ) . ' archivos';
	}

	/**
	 * ¿La carpeta desplegada sigue entera? (lo comprueba «Salud del sitio» contra la lista de `.listo`: cada archivo con
	 * su tamaño; lo que otros agreguen, como un `index.php` de una herramienta de seguridad, no cuenta, revisión F3-2).
	 * Si falta algo, se quita `.listo` y la petición siguiente la vuelve a desplegar (mientras tanto, por PHP).
	 *
	 * @return bool|null null si no hay lista que comparar (despliegue de una versión anterior o sin desplegar).
	 */
	public static function deployed_ok(): ?bool {
		$dir   = self::base()['dir'];
		$stamp = json_decode( (string) @file_get_contents( $dir . '/.listo' ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
		if ( ! is_array( $stamp ) || ! isset( $stamp['list'] ) || ! is_array( $stamp['list'] ) ) {
			return null;
		}
		clearstatcache();
		foreach ( $stamp['list'] as $rel => $size ) {
			$file = $dir . '/' . $rel;
			if ( ! is_file( $file ) || filesize( $file ) !== (int) $size ) {
				@unlink( $dir . '/.listo' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return false;
			}
		}
		return true;
	}

	/**
	 * Las carpetas de originales que no son `$keep` quedan para retirar (`.retirar` con la hora) y se borran las que ya
	 * cumplieron RETIRE_AFTER. Con `$keep` vacío, todas (al encender la marca).
	 */
	public static function retire_others( string $keep = '', ?int $now = null ): void {
		$now  = $now ?? time();
		$wait = false;
		foreach ( (array) glob( dirname( self::base()['dir'] ) . '/base-[0-9]*', GLOB_ONLYDIR ) as $dir ) {
			$dir = (string) $dir;
			if ( $dir === $keep || preg_match( '/\.(tmp|borrar)-[\w-]+$/', $dir ) ) {
				continue;
			}
			$mark = $dir . '/.retirar';
			if ( ! is_file( $mark ) ) {
				@file_put_contents( $mark, (string) $now ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
				$wait = true;
			} elseif ( $now - (int) @file_get_contents( $mark ) >= self::RETIRE_AFTER ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
				if ( ! self::delete_retired( $dir ) ) {
					$wait = true;
				}
			} else {
				$wait = true;
			}
		}
		if ( $wait && function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_single_event( $now + self::RETIRE_AFTER + 60, self::CLEANUP_HOOK );
		}
	}

	/**
	 * Borra una carpeta marcada para retirar con el cerrojo de su versión y mirando otra vez la marca: una petición que
	 * la vuelve a usar la desmarca con el mismo cerrojo (`unretire()`), así nunca se borra una carpeta en uso (P-5; también
	 * desde `retire_others()`, revisión F3-2). Se aparta de una vez antes de borrarla. false si el cerrojo está ocupado.
	 */
	private static function delete_retired( string $dir ): bool {
		$h = self::lock( substr( basename( $dir ), strlen( basename( self::BASE ) ) ) );
		if ( ! $h ) {
			return false;
		}
		clearstatcache();
		if ( is_file( $dir . '/.retirar' ) ) {
			$gone = $dir . '.borrar-' . self::token();
			self::rmdir( @rename( $dir, $gone ) ? $gone : $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@unlink( $dir . '.lock' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- con la carpeta, su cerrojo.
		}
		self::unlock( $h );
		return true;
	}

	/** Evento programado: borra las carpetas marcadas que ya cumplieron su plazo (las que vuelven a estar en uso, no). */
	public static function cleanup( ?int $now = null ): void {
		$now  = $now ?? time();
		$wait = false;
		// Temporales de un despliegue cortado hace más de una hora (el que está en curso es reciente).
		$up = dirname( self::base()['dir'] );
		foreach ( array_merge( (array) glob( $up . '/base-[0-9]*.tmp-*', GLOB_ONLYDIR ), (array) glob( $up . '/base-[0-9]*.borrar-*', GLOB_ONLYDIR ) ) as $orphan ) {
			if ( $now - (int) @filemtime( (string) $orphan ) > self::STALE_TMP ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				self::rmdir( (string) $orphan );
			}
		}
		foreach ( (array) glob( $up . '/base-[0-9]*/.retirar' ) as $mark ) {
			$dir = dirname( (string) $mark );
			if ( preg_match( '/\.(tmp|borrar)-[\w-]+$/', $dir ) ) {
				continue;
			}
			if ( $now - (int) @file_get_contents( (string) $mark ) < self::RETIRE_AFTER ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
				$wait = true;
				continue;
			}
			// Con el cerrojo de su versión y mirando otra vez la marca (P-5).
			if ( ! self::delete_retired( $dir ) ) {
				$wait = true;
			}
		}
		if ( $wait && function_exists( 'wp_schedule_single_event' ) ) {
			wp_schedule_single_event( $now + 3600, self::CLEANUP_HOOK );
		}
	}

	/**
	 * En la copia de una hoja de PRO o de un módulo, los url() relativos apuntan al plugin (o a otra copia). La copia es
	 * de toda la instalación (en una red, de todos los sitios): las URL van sin el dominio (P-4), así cada sitio las pide
	 * a su propio dominio y un cambio de dominio no las deja viejas. Sólo si el plugin y la copia están en dominios
	 * distintos (una CDN para uno de los dos) van enteras.
	 */
	private static function absolute_urls( string $css, string $original, ?string $base = null ): string {
		$plugin = self::plugin_url();
		$base   = null === $base ? self::base()['url'] : $base;
		$index  = self::index();
		return self::rewrite_css(
			$css,
			$original,
			static function ( $target ) use ( $plugin, $base, $index ) {
				return self::site_relative( array_key_exists( $target, $index ) ? $base . '/p/' . $target : $plugin . $target, $base );
			}
		);
	}

	/** `$url` sin esquema ni dominio si es del mismo dominio que `$ref` (donde se sirve la hoja). */
	public static function site_relative( string $url, string $ref ): string {
		$origin = static function ( $u ) {
			return preg_match( '#^(?:https?:)?//[^/]+#i', $u, $m ) ? strtolower( (string) preg_replace( '#^https?:#i', '', $m[0] ) ) : '';
		};
		$host = $origin( $url );
		return '' !== $host && $host === $origin( $ref ) ? (string) preg_replace( '#^(?:https?:)?//[^/]+#i', '', $url ) : $url;
	}

	private static function normalize( string $path ): string {
		$out = array();
		foreach ( explode( '/', $path ) as $seg ) {
			if ( '..' === $seg ) {
				array_pop( $out );
			} elseif ( '' !== $seg && '.' !== $seg ) {
				$out[] = $seg;
			}
		}
		return implode( '/', $out );
	}

	private static function write( string $file, string $data ): bool {
		if ( ! is_dir( dirname( $file ) ) && ! @mkdir( dirname( $file ), 0755, true ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return false;
		}
		return false !== file_put_contents( $file, $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/** Borra una carpeta y lo que tiene, sin seguir enlaces simbólicos (un enlace se quita, no lo que apunta). */
	public static function rmdir( string $dir ): void {
		if ( is_link( $dir ) ) {
			@unlink( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return;
		}
		if ( ! is_dir( $dir ) ) {
			return;
		}
		// Una subcarpeta ilegible lanza una excepción del iterador: nunca un error fatal al desactivar (revisión F3-3, N-7).
		try {
			$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
			foreach ( $it as $f ) {
				$f->isDir() && ! $f->isLink() ? @rmdir( (string) $f ) : @unlink( (string) $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		} catch ( \Throwable $e ) {
			return;
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * Tras actualizar Elements: los originales de la versión NUEVA quedan listos antes de la primera visita (B-3). Este
	 * gancho corre con el código de la versión anterior, así que la versión se lee del disco y el índice y el archivo de
	 * originales se vuelven a leer. Las carpetas de las versiones anteriores quedan para retirar.
	 */
	public static function after_update( $upgrader = null, $extra = array() ) {
		if ( ! is_array( $extra ) || 'plugin' !== ( $extra['type'] ?? '' ) ) {
			return;
		}
		$mine    = basename( self::plugin_dir() ) . '/pro-elements.php';
		$plugins = isset( $extra['plugins'] ) ? (array) $extra['plugins'] : ( isset( $extra['plugin'] ) ? array( $extra['plugin'] ) : array() );
		if ( $plugins && ! in_array( $mine, $plugins, true ) ) {
			return;
		}
		self::$index       = null;
		self::$entries     = null;
		self::$published   = null;
		self::$transformed = null; // El paquete nuevo, ya en el disco.
		if ( ! self::transformed() ) {
			// Del paquete transformado al de siempre (P-5): las carpetas de originales ya no hacen falta. Quedan para retirar
			// (las páginas en caché las siguen pidiendo un día) y se purgan las cachés conocidas.
			self::retire_others( '' );
			self::purge_caches();
			return;
		}
		// Con la marca en vigor no hacen falta. Desde WP-CLI no se despliega (P-5: como root dejaría carpetas que el
		// servidor web no puede borrar): lo hace la primera petición web, y mientras tanto los originales salen por PHP.
		if ( ( 'on' === self::mode() && ! self::$fallback ) || self::cli() ) {
			return;
		}
		self::deploy( self::disk_version() );
	}

	/**
	 * Al desactivar Elements (P-5): las carpetas de originales se borran y la tarea de limpieza se quita (sin el plugin
	 * activo nada las usa; al volver a activarlo se despliegan de nuevo y, mientras tanto, salen por PHP). En una red,
	 * sólo al desactivarlo en toda la red: la carpeta es de la instalación y otros sitios pueden seguir usándola.
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( function_exists( 'is_multisite' ) && is_multisite() && ! $network_wide ) {
			return;
		}
		self::remove_all();
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( self::CLEANUP_HOOK );
		}
	}

	/**
	 * Borra todas las carpetas de originales (de cualquier versión: `base-<número>…`), sus temporales y sus cerrojos, como
	 * `uninstall.php`: un enlace simbólico no se sigue ni se borra.
	 */
	public static function remove_all(): void {
		$up = dirname( self::base()['dir'] );
		foreach ( (array) glob( $up . '/base-[0-9]*' ) as $path ) {
			$path = (string) $path;
			if ( is_link( $path ) ) {
				continue;
			}
			if ( is_dir( $path ) ) {
				self::rmdir( $path );
			} elseif ( '.lock' === substr( $path, -5 ) ) {
				@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
	}

	/**
	 * Al encender la marca propia, los originales desplegados se borran (los de toda versión). La carpeta es una por
	 * instalación (`wp-content/uploads/digitalisimo-elements/base-<versión>/`): en una red la comparten todos los sitios,
	 * así que sólo se borra si en todos la marca propia queda encendida (`network_all_on()`). Si después un sitio la apaga
	 * o queda bloqueado, su primera petición los vuelve a desplegar (`boot()`): borrar nunca deja un sitio roto.
	 */
	public static function remove_originals( ?int $now = null ): bool {
		// Sin paquete transformado no hay originales desplegados: nada que retirar ni cachés que purgar.
		if ( ! self::transformed() ) {
			return false;
		}
		if ( function_exists( 'is_multisite' ) && is_multisite() && ! self::network_all_on() ) {
			return false;
		}
		// No se borran enseguida (I-6): las páginas en caché de una caché de página o de un CDN siguen pidiendo esos
		// archivos. Se purgan las cachés conocidas y las carpetas se borran un día después (`cleanup()`).
		self::retire_others( '', $now );
		self::purge_caches();
		return true;
	}

	/** Una vez por versión y por sitio (boot()): anota la versión y purga las cachés de página conocidas. */
	public static function purge_once(): void {
		if ( ! function_exists( 'update_option' ) || self::version() === (string) get_option( self::PURGED_OPTION, '' ) ) {
			return;
		}
		update_option( self::PURGED_OPTION, self::version(), true );
		self::purge_caches();
	}

	/** Purga las cachés de página conocidas (LiteSpeed, WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest Cache). */
	public static function purge_caches(): void {
		if ( function_exists( 'do_action' ) ) {
			do_action( 'litespeed_purge_all', 'digitalisimo-elements: marca propia' );
		}
		foreach ( array( 'rocket_clean_domain', 'w3tc_flush_all', 'wp_cache_clear_cache' ) as $fn ) {
			if ( function_exists( $fn ) ) {
				try {
					$fn();
				} catch ( \Throwable $e ) {
					continue;
				}
			}
		}
		if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
			$GLOBALS['wp_fastest_cache']->deleteCache( true );
		}
	}

	/**
	 * ¿Queda la marca propia EN VIGOR en todos los sitios de la red? (estado de cada sitio: con su valor propio o heredado
	 * de la red, y ni bloqueada por complementos ni no disponible). Con más de `$limit` sitios no se recorre y se responde
	 * que no: los originales se quedan. Sólo lee: la lista de complementos en caché de cada sitio, sin calcularla ni
	 * escribirla (un sitio sin ella cuenta como apagado). Sin paquete transformado no hay originales que retirar: responde que no sin recorrer
	 * la red (cada `Toggle::status()` escribiría el transitorio de complementos en cada sitio).
	 */
	public static function network_all_on( int $limit = 500 ): bool {
		if ( ! self::transformed() || ! function_exists( 'get_sites' ) || ! function_exists( 'switch_to_blog' ) ) {
			return false;
		}
		$sites = get_sites(
			array(
				'fields'   => 'ids',
				'number'   => $limit + 1,
				'deleted'  => 0,
				'archived' => 0,
			)
		);
		if ( count( $sites ) > $limit ) {
			return false;
		}
		$all = true;
		foreach ( $sites as $id ) {
			switch_to_blog( (int) $id );
			Toggle::reset();
			// El estado en vigor, no sólo el valor guardado (I-5): bloqueada o no disponible, el sitio usa los originales.
			// Sólo con la lista de complementos que el sitio ya tiene en caché: recorrer la red no la calcula ni escribe un
			// transitorio en cada sitio; un sitio sin la lista cuenta como apagado (los originales se quedan).
			$all = 'on' === Toggle::status( false, true )['state'];
			restore_current_blog();
			if ( ! $all ) {
				break;
			}
		}
		Toggle::reset();
		return $all;
	}

	/** Aviso en el escritorio a quien puede arreglarlo: el despliegue de los originales falló. */
	public static function notice(): void {
		$f = self::failure();
		if ( $f['fails'] < 1 || $f['version'] !== self::version() || self::deployed() || ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Un intento que acaba de empezar no es un fallo todavía.
		if ( self::RUNNING === $f['error'] && time() - $f['at'] < 600 ) {
			return;
		}
		$text = '<p><strong>' . esc_html( 'DIGITALÍSIMO Elements no pudo preparar los archivos originales del constructor.' ) . '</strong> '
			. esc_html( 'Motivo: ' . $f['error'] . '. Mientras tanto el sitio se ve igual, pero esos archivos salen por PHP y las páginas cargan más lento; se reintenta solo cada cierto tiempo. Revisa los permisos y el espacio de wp-content/uploads.' ) . '</p>';
		// Con la X (AGENTS.md, avisos que se pueden quitar): cerrado, no vuelve hasta que cambie la situación (otra versión u
		// otro motivo de fallo; `snooze` 0).
		if ( class_exists( 'Digitalisimo_Notices' ) ) {
			\Digitalisimo_Notices::show( 'elements-marca-despliegue', 'error', $text, array( 'hash' => $f['version'] . '|' . $f['error'], 'cap' => 'manage_options', 'snooze' => 0 ) );
		} else {
			echo '<div class="notice notice-error is-dismissible">' . $text . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado arriba.
		}
	}

	/** Ruta REST de la prueba de «Salud del sitio» (`digitalisimo-elements/v1` + esto). */
	const HEALTH_ROUTE = '/salud-archivos';

	/**
	 * «Salud del sitio»: los originales desplegados y la huella del paquete. Prueba asíncrona por REST (revisión breve de
	 * la ronda 3): sin la copia desplegada pide un archivo por HTTP (`ajax_check()`, hasta 5 s) y la huella puede leer
	 * todo el paquete, así que no se corre al cargar la pantalla. `async_direct_test` la corre de una vez (WP-CLI).
	 */
	public static function health_tests( $tests ) {
		if ( is_array( $tests ) ) {
			$url = function_exists( 'rest_url' ) ? rest_url( 'digitalisimo-elements/v1' . self::HEALTH_ROUTE ) : '';
			$tests['async']['digitalisimo_elements_marca_paquete'] = array(
				'label'             => 'Archivos del constructor de DIGITALÍSIMO Elements',
				'test'              => $url,
				'has_rest'          => true,
				'async_direct_test' => array( __CLASS__, 'health' ),
			);
		}
		return $tests;
	}

	/** `rest_api_init`: la ruta de la prueba, sólo para quien puede ver «Salud del sitio». */
	public static function rest_routes(): void {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}
		register_rest_route(
			'digitalisimo-elements/v1',
			self::HEALTH_ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'health' ),
				'permission_callback' => static function () {
					return function_exists( 'current_user_can' ) && current_user_can( 'view_site_health_checks' );
				},
			)
		);
	}

	/** @return array resultado de «Salud del sitio» */
	public static function health(): array {
		$f      = self::failure();
		$tree   = self::tree_ok();
		$status = 'good';
		$lines  = array();
		$labels = array( 'good' => 'Los archivos del constructor están bien', 'recommended' => 'Los archivos del constructor salen más lento de lo normal', 'critical' => 'Hay un problema con los archivos del constructor' );
		if ( 'off' === self::mode() || self::$fallback ) {
			if ( self::deployed() && false === self::deployed_ok() ) {
				$status  = 'recommended';
				$lines[] = 'A la copia de los archivos originales del constructor le faltan archivos (alguien los borró): se vuelve a preparar en la próxima visita.';
			} elseif ( self::deployed() ) {
				$lines[] = 'Los archivos originales del constructor están listos en ' . self::base()['dir'] . '.';
			} elseif ( '' !== ( $blocked = self::ajax_check() ) ) {
				$status  = 'critical';
				$lines[] = 'Los archivos originales del constructor no están copiados en uploads y el servidor no deja pedirlos por PHP (' . $blocked . '): las páginas pueden salir sin estilos. Si /wp-admin/ está restringido por IP o contraseña, abre una excepción para /wp-admin/admin-ajax.php (y en robots.txt, «Allow: /wp-admin/admin-ajax.php»).';
			} else {
				$status  = 'recommended';
				$lines[] = 'Los archivos originales del constructor todavía no están copiados en uploads: el sitio se ve igual, pero salen por PHP y las páginas cargan más lento. ' . ( $f['fails'] ? 'Último error: ' . $f['error'] . '.' : 'Se preparan después de la próxima visita.' );
			}
		}
		if ( false === $tree ) {
			$status  = 'critical';
			$lines[] = 'Los archivos del plugin no coinciden con los del paquete publicado (alguien los cambió): vuelve a instalar DIGITALÍSIMO Elements.';
		} elseif ( true === $tree ) {
			$lines[] = 'Los archivos del plugin coinciden con los del paquete publicado.';
		}
		return array(
			'label'       => $labels[ $status ],
			'status'      => $status,
			'badge'       => array( 'label' => 'DIGITALÍSIMO', 'color' => 'critical' === $status ? 'red' : ( 'recommended' === $status ? 'orange' : 'blue' ) ),
			'description' => '<p>' . esc_html( implode( ' ', $lines ) ) . '</p>',
			'test'        => 'digitalisimo_elements_marca_paquete',
		);
	}

	/** Transitorio con el último resultado de `tree_ok()` y la firma (tamaños y fechas) con la que se calculó. */
	const TREE_CACHE = 'digitalisimo_elements_marca_arbol';

	/**
	 * ¿El árbol publicado es el del paquete? (huella de marca/arbol.php). Lo usa «Salud del sitio» (P-5):
	 * - sólo mira los archivos que el paquete publicó (`paths`): lo que otros plugins escriben en la carpeta (cachés,
	 *   `.htaccess`, idiomas) no cuenta;
	 * - la huella de cada archivo se calcula sólo cuando cambia la firma de tamaños y fechas, o una vez al día.
	 * Con un `arbol.php` sin `paths` (paquete anterior), todo el árbol, como antes.
	 */
	public static function tree_ok(): ?bool {
		$file = self::plugin_dir() . '/marca/arbol.php';
		if ( ! is_readable( $file ) ) {
			return null;
		}
		$want  = include $file;
		$root  = self::plugin_dir();
		$paths = is_array( $want ) && isset( $want['paths'] ) && is_array( $want['paths'] ) ? array_map( 'strval', $want['paths'] ) : null;
		if ( null === $paths ) {
			$paths = array();
			$it    = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $f ) {
				$rel = str_replace( '\\', '/', substr( (string) $f, strlen( $root ) + 1 ) );
				if ( 'marca/arbol.php' !== $rel ) {
					$paths[] = $rel;
				}
			}
		}
		$sign = self::version();
		foreach ( $paths as $rel ) {
			$st = @stat( $root . '/' . $rel ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! $st ) {
				return false; // falta un archivo del paquete.
			}
			$sign .= '|' . $st['size'] . ':' . $st['mtime'];
		}
		$sign   = md5( $sign );
		$cached = function_exists( 'get_transient' ) ? get_transient( self::TREE_CACHE ) : false;
		if ( is_array( $cached ) && ( $cached['sign'] ?? '' ) === $sign && isset( $cached['ok'] ) ) {
			return (bool) $cached['ok'];
		}
		$list = array();
		foreach ( $paths as $rel ) {
			$list[ $rel ] = hash_file( 'sha256', $root . '/' . $rel );
		}
		ksort( $list, SORT_STRING );
		$text = '';
		foreach ( $list as $rel => $sum ) {
			$text .= $sum . '  ' . $rel . "\n";
		}
		$ok = is_array( $want ) && hash( 'sha256', $text ) === ( $want['tree_sha256'] ?? '' ) && count( $list ) === (int) ( $want['files'] ?? -1 );
		if ( function_exists( 'set_transient' ) ) {
			set_transient( self::TREE_CACHE, array( 'sign' => $sign, 'ok' => $ok ), 86400 );
		}
		return $ok;
	}
}
