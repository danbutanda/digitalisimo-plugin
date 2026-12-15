<?php
/**
 * Núcleo de Elementor incluido en DIGITALÍSIMO Elements (carpeta elementor/, copia sin cambios de la versión
 * publicada en wordpress.org; se actualiza con scripts/sync-elementor-core.sh).
 *
 * Se carga sólo si el plugin Elementor no está activo en el sitio ni en la red: con Elementor activo, éste
 * manda y el núcleo incluido no se toca. El contenido, los ajustes y las tablas son los mismos (mismas
 * claves `_elementor_*` y opciones `elementor_*`), así que basta con desactivar Elementor para que el
 * núcleo incluido siga pintando todo igual.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Digitalisimo_Elements_Core {
	const EXTERNAL     = 'elementor/elementor.php';
	const EXTERNAL_PRO = 'elementor-pro/elementor-pro.php';

	/**
	 * Carpeta del núcleo. En el repositorio es `elementor/` (copia de wordpress.org, con su huella); el paquete puede
	 * publicarla con un nombre neutro, `motor/` (D-9 de docs/MARCA_PROPIA.md), para que ninguna URL lleve el nombre.
	 */
	public static function dir() {
		static $dir = null;
		if ( null === $dir ) {
			self::stale_bridge( __DIR__ );
			$dir = self::core_folder( __DIR__ );
		}
		return $dir;
	}

	/**
	 * La carpeta del núcleo de una instalación de Elements: `motor/` si es el paquete transformado de la versión B y
	 * `elementor/` si no. No cuenta un puente de bridge_moved_core() (carpeta con `.digitalisimo-puente`) ni un enlace, y
	 * manda `marca/paquete.php` (package_kind()): el ZIP de siempre extraído por FTP encima de la B deja `motor/` y
	 * `marca/indice.php`, pero trae su `marca/paquete.php` con «normal».
	 */
	public static function core_folder( $root ) {
		$motor = $root . '/motor';
		$b     = is_readable( $motor . '/elementor.php' ) && ! is_link( $motor ) && ! is_file( $motor . '/' . self::BRIDGE_MARK ) && 'normal' !== self::package_kind( $root );
		return $b ? $motor . '/' : $root . '/elementor/';
	}

	/**
	 * Qué paquete dice ser esta instalación (`marca/paquete.php`, que cada ZIP sobrescribe): 'b' (transformado), 'normal'
	 * (el de siempre) o '' (un paquete anterior a este archivo: entonces decide `marca/indice.php`).
	 */
	public static function package_kind( $root = null ) {
		$file = ( null === $root ? __DIR__ : (string) $root ) . '/marca/paquete.php';
		$kind = is_readable( $file ) ? include $file : '';
		return in_array( $kind, array( 'b', 'normal' ), true ) ? $kind : '';
	}

	/** Versión de Elementor incluida, leída del manifiesto que deja el script de sincronización. */
	public static function version() {
		// En el paquete con la marca propia, el manifiesto se publica como PHP (scripts/marca-empaquetar.mjs).
		if ( is_readable( self::dir() . 'digitalisimo-core.php' ) ) {
			$manifest = include self::dir() . 'digitalisimo-core.php';
			return is_array( $manifest ) && ! empty( $manifest['version'] ) ? (string) $manifest['version'] : '';
		}
		$manifest = self::read_json( self::dir() . 'digitalisimo-core.json' );
		return is_array( $manifest ) && ! empty( $manifest['version'] ) ? (string) $manifest['version'] : '';
	}

	/**
	 * Un JSON del plugin que el empaquetado puede haber pasado a `<nombre>.json.php` con `<?php __halt_compiler();` en la
	 * primera línea (scripts/build-packages.sh, cero rastro: pedido por URL no devuelve nada). Si están los dos, manda el
	 * `.json.php`.
	 *
	 * @return array|null
	 */
	public static function read_json( string $file ) {
		$text = false;
		// Si están los dos, manda el del paquete: tras actualizar por FTP encima de un ZIP anterior queda el .json viejo
		// (que además se seguiría sirviendo por URL), y el .json.php es el de esta versión.
		if ( is_readable( $file . '.php' ) ) {
			$raw  = @file_get_contents( $file . '.php' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- archivo local opcional.
			$text = is_string( $raw ) && 0 === strpos( $raw, '<?php __halt_compiler();' ) ? (string) substr( $raw, (int) strpos( $raw . "\n", "\n" ) + 1 ) : false;
		}
		$data = is_string( $text ) ? json_decode( $text, true ) : null;
		if ( is_array( $data ) ) {
			return $data;
		}
		// Un .json.php truncado o roto (una subida por FTP cortada) no tapa un .json bueno.
		$text = false;
		if ( is_readable( $file ) ) {
			$text = @file_get_contents( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- archivo local opcional.
		}
		$data = is_string( $text ) ? json_decode( $text, true ) : null;
		return is_array( $data ) ? $data : null;
	}

	/** ¿Está activo el plugin Elementor en este sitio o en toda la red? */
	public static function external_active() {
		if ( in_array( self::EXTERNAL, (array) get_option( 'active_plugins', array() ), true ) ) {
			return true;
		}
		return is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ self::EXTERNAL ] );
	}

	/**
	 * ¿Esta petición activa el plugin Elementor? Entonces el núcleo incluido no se carga: WordPress incluye
	 * Elementor para activarlo y las dos copias chocarían. Desde la siguiente petición manda Elementor.
	 */
	public static function activating_external( ?array $request = null ) {
		$request = null === $request ? $_REQUEST : $request; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sólo se lee para no cargar código; WordPress valida la activación.
		$actions = array( (string) ( $request['action'] ?? '' ), (string) ( $request['action2'] ?? '' ) );
		if ( in_array( 'activate', $actions, true ) && self::EXTERNAL === wp_unslash( (string) ( $request['plugin'] ?? '' ) ) ) {
			return true;
		}
		return in_array( 'activate-selected', $actions, true ) && in_array( self::EXTERNAL, array_map( 'wp_unslash', (array) ( $request['checked'] ?? array() ) ), true );
	}

	/** Carga el núcleo incluido cuando hace falta; devuelve si quedó cargado. */
	public static function load() {
		add_action( 'init', array( __CLASS__, 'track_mode' ), 1 );
		if ( defined( 'ELEMENTOR_VERSION' ) || ! is_readable( self::dir() . 'elementor.php' ) || self::external_active() || ( is_admin() && self::activating_external() ) ) {
			return false;
		}
		// El latido del escritorio que no le pide nada al constructor no lo carga (digitalisimo-admin-load.php, punto 4).
		if ( class_exists( 'Digitalisimo_Elements_Admin_Load', false ) && Digitalisimo_Elements_Admin_Load::light_heartbeat() ) {
			return false;
		}
		define( 'DIGITALISIMO_ELEMENTS_CORE', self::version() );
		// Sin telemetría del proveedor en el editor (sólo para el núcleo incluido: el plugin original no se toca).
		if ( ! defined( 'ELEMENTOR_EDITOR_EVENTS_MIXPANEL_TOKEN' ) ) {
			define( 'ELEMENTOR_EDITOR_EVENTS_MIXPANEL_TOKEN', '' );
		}
		self::hooks();
		require self::dir() . 'elementor.php';
		return true;
	}

	public static function bundled() {
		return defined( 'DIGITALISIMO_ELEMENTS_CORE' );
	}

	private static function hooks() {
		// Traducciones: si el idioma de Elementor no está en wp-content/languages (por ejemplo, tras borrar el
		// plugin Elementor), se usan las que trae el núcleo incluido.
		add_filter( 'lang_dir_for_domain', array( __CLASS__, 'lang_dir' ), 10, 3 );
		add_filter( 'load_script_textdomain_relative_path', array( __CLASS__, 'script_relative_path' ), 10, 2 );
		add_filter( 'load_script_translation_file', array( __CLASS__, 'script_translation_file' ), 10, 3 );
		// Los plugins que declaran «Requires Plugins: elementor» se satisfacen con DIGITALÍSIMO Elements.
		add_filter( 'wp_plugin_dependencies_slug', array( __CLASS__, 'dependency_slug' ) );
		// La reversión de versiones y el canal beta de Elementor actualizarían la carpeta del plugin entero: la
		// versión del núcleo la decide cada publicación de DIGITALÍSIMO Elements.
		add_filter( 'elementor/settings/rollback/versions', '__return_empty_array', 99 );
		add_action( 'admin_post_elementor_rollback', array( __CLASS__, 'block_rollback' ), 1 );
		add_filter( 'pre_option_elementor_beta', array( __CLASS__, 'no_beta' ) );
		add_filter( 'site_transient_update_plugins', array( __CLASS__, 'drop_core_updates' ) );
		// Un sitio nuevo de la red recibe su kit por defecto, como hace Elementor activado en la red.
		add_action( 'wp_initialize_site', array( __CLASS__, 'initialize_site' ), 20 );
		// El contenido guardado con el plugin Elementor apunta a sus archivos (imágenes de ejemplo, por ejemplo):
		// al leerlo se apunta a los del núcleo incluido, y una petición que aún llegue a la ruta antigua se redirige.
		add_filter( 'get_post_metadata', array( __CLASS__, 'old_asset_urls' ), 10, 4 );
		add_action( 'init', array( __CLASS__, 'redirect_old_asset' ), 0 );
		// El plugin Elementor (y Elementor Pro) instalado pero desactivado no se toca: su fila en la lista de plugins muestra
		// sus propias cabeceras, sin que los filtros de identidad las conviertan en un segundo «DIGITALÍSIMO Elements»; una
		// nota aditiva explica que no hace falta; y borrarlo no carga su archivo principal, que chocaría con el núcleo incluido.
		add_filter( 'all_plugins', array( __CLASS__, 'external_rows' ) );
		foreach ( self::EXTERNAL_PLUGINS as $file ) {
			// Tras la fila de actualización de WordPress (prioridad 10), para que no se mezclen.
			add_action( 'after_plugin_row_' . $file, array( __CLASS__, 'external_row_note' ), 11, 2 );
		}
		add_filter( 'option_uninstall_plugins', array( __CLASS__, 'skip_external_uninstall' ) );
		// Al instalar un paquete encima (actualizar, subir un ZIP) la carpeta del núcleo puede cambiar a mitad de la
		// petición: guard_moved_core().
		add_filter( 'upgrader_pre_install', array( __CLASS__, 'guard_moved_core' ), 1 );
		add_filter( 'upgrader_post_install', array( __CLASS__, 'guard_moved_core' ), 1 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'guard_moved_core' ), 1 );
	}

	/**
	 * Al pasar de un paquete de Elements al otro (el de siempre, con el núcleo en `elementor/`, ↔ la versión B de la marca
	 * propia, con el núcleo en `motor/`; docs/MARCA_PROPIA.md), WordPress cambia la carpeta del plugin a mitad de la
	 * petición. El código ya cargado sigue buscando sus clases en la carpeta anterior, que ya no existe, y el núcleo pide una
	 * al terminar cualquier actualización (`Files\Manager::on_upgrader_process_complete()` → `clear_cache()` → `Assets`):
	 * «Class … not found», error crítico en Plugins y, en la actualización automática, el sitio en modo de mantenimiento
	 * hasta que caduca. Desde que empieza a instalarse un paquete se registra, al final de la cola, un cargador de reserva
	 * que busca en la otra carpeta la clase del núcleo que su cargador ya no encontró. Las peticiones sin instalaciones no
	 * lo registran. El arreglo vale desde la versión que lo trae: la actualización la ejecuta el código de la versión
	 * instalada, así que esta versión tiene que publicarse con el paquete de siempre antes de la primera con la versión B.
	 *
	 * El cargador sólo alcanza a las clases `Elementor\…`. El núcleo también incluye archivos por su ruta
	 * (`require ELEMENTOR_PATH . 'includes/base/widget-base.php'` al preparar los widgets, los elementos o las pieles, la
	 * librería de miniaturas) y el cargador de Jetpack de `vendor/` hace `require` sin comprobar: para eso, en cuanto el
	 * paquete nuevo está en su sitio (`upgrader_post_install`), la carpeta anterior vuelve a existir durante el resto de la
	 * petición como un puente de enlaces duros a la nueva (bridge_moved_core()), que se quita al terminar (y, si la petición
	 * muere antes, la próxima pasadas unas horas: stale_bridge()). Sin poder armarlo (bridge_available()), el actualizador
	 * no ofrece pasar a la versión B.
	 *
	 * @param mixed $value Lo que pasa por los filtros `upgrader_pre_install` y `upgrader_post_install` (sale igual).
	 * @return mixed
	 */
	public static function guard_moved_core( $value = null ) {
		static $done = false;
		if ( ! self::bundled() ) {
			return $value;
		}
		if ( ! $done ) {
			$done = true;
			spl_autoload_register( array( __CLASS__, 'autoload_moved_core' ) );
		}
		self::bridge_moved_core();
		return $value;
	}

	/** Marca de un puente de bridge_moved_core(): la carpeta no es un núcleo y se puede borrar. */
	const BRIDGE_MARK = '.digitalisimo-puente';
	/** Un puente que quedó de una petición cortada se borra pasado este tiempo (segundos): una corrida larga lo sigue usando. */
	const BRIDGE_STALE = 21600;
	/** Si este servidor puede armar el puente (bridge_available()), por un día. */
	const BRIDGE_CHECK = 'digitalisimo_elements_puente';
	/** Un puente sobrado que no se pudo borrar (otro dueño): no se reintenta hasta que caduque (una hora). */
	const BRIDGE_FAILED = 'digitalisimo_elements_puente_fallo';
	/** Espacio libre que hace falta para armar el puente con copias en vez de enlaces duros (bytes). */
	const BRIDGE_COPY_ROOM = 314572800;

	/** @var string puente armado por bridge_moved_core() en esta petición ('' si ninguno). */
	private static $bridge = '';

	/**
	 * Si la carpeta del núcleo en uso (ELEMENTOR_PATH) ya no está y la otra sí, la vuelve a armar hasta el final de la
	 * petición como una carpeta real cuyos archivos son enlaces duros (o copias) de los de la otra, con `.digitalisimo-puente`.
	 * No es un enlace simbólico: si WordPress borra la carpeta del plugin en esta misma petición (la vuelta atrás de una
	 * actualización automática con `restore_temp_backup()`, o borrar el plugin), `WP_Filesystem_Direct::delete()` la recorre
	 * como cualquier carpeta y borrar un enlace duro no toca el original; con un enlace simbólico entraba por él, vaciaba la
	 * carpeta nueva, no podía quitarlo y la vuelta atrás no terminaba (el plugin desaparecía). Devuelve el puente ('' si no
	 * hizo falta o no se pudo; un puente a medias se quita).
	 */
	public static function bridge_moved_core() {
		if ( '' !== self::$bridge || ! defined( 'ELEMENTOR_PATH' ) || is_readable( ELEMENTOR_PATH . 'elementor.php' ) ) {
			return '';
		}
		$sibling = self::sibling_core_dir( ELEMENTOR_PATH );
		$tree    = rtrim( (string) ELEMENTOR_PATH, '/\\' );
		if ( '' === $sibling || ! is_readable( $sibling . 'elementor.php' ) || file_exists( $tree ) || is_link( $tree ) ) {
			return '';
		}
		if ( ! self::mirror( rtrim( $sibling, '/\\' ), $tree ) ) {
			self::remove_bridge( $tree );
			return '';
		}
		clearstatcache();
		self::$bridge = $tree;
		register_shutdown_function( array( __CLASS__, 'unbridge_moved_core' ) );
		return $tree;
	}

	/** Copia el árbol `$src` en `$dst` (carpeta nueva) con enlaces duros o, si no se puede, copias; con la marca primero. */
	private static function mirror( $src, $dst ) {
		if ( ! @mkdir( $dst, 0755 ) || false === @file_put_contents( $dst . '/' . self::BRIDGE_MARK, (string) time() ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
			return false;
		}
		try {
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $src, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
			foreach ( $it as $file ) {
				$path = (string) $file;
				$to   = $dst . substr( $path, strlen( $src ) );
				if ( is_link( $path ) ) {
					continue;
				}
				if ( is_dir( $path ) ) {
					if ( ! is_dir( $to ) && ! @mkdir( $to, 0755 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
						return false;
					}
					continue;
				}
				if ( @link( $path, $to ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					continue;
				}
				// Sin enlaces duros, copias (unos 100 MB): sólo si queda espacio de sobra en el disco.
				if ( ! isset( $room ) ) {
					$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $dst ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$room = false === $free || $free >= self::BRIDGE_COPY_ROOM;
				}
				if ( ! $room || ! @copy( $path, $to ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
					return false;
				}
			}
		} catch ( \Throwable $e ) {
			return false;
		}
		return true;
	}

	/** Borra un puente (sólo una carpeta real con la marca; los enlaces que encuentre se quitan sin seguirlos). */
	public static function remove_bridge( $tree ) {
		$tree = rtrim( (string) $tree, '/\\' );
		if ( is_link( $tree ) || ! is_file( $tree . '/' . self::BRIDGE_MARK ) ) {
			return false;
		}
		$mark = $tree . '/' . self::BRIDGE_MARK;
		try {
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $tree, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
			foreach ( $it as $file ) {
				$path = (string) $file;
				if ( $path === $mark ) {
					continue; // La marca, al final: si el borrado se corta, lo que quede se sigue reconociendo como puente.
				}
				if ( is_dir( $path ) && ! is_link( $path ) ) {
					@rmdir( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				} else {
					@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
			}
		} catch ( \Throwable $e ) {
			return false;
		}
		$rest = @scandir( $tree ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $rest ) || array_diff( $rest, array( '.', '..', self::BRIDGE_MARK ) ) ) {
			return false; // Algo no se pudo borrar: la marca se queda.
		}
		@unlink( $mark ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return @rmdir( $tree ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/** Al terminar la petición: quita el puente que armó bridge_moved_core() (si sigue ahí: una vuelta atrás ya lo borró). */
	public static function unbridge_moved_core() {
		if ( '' !== self::$bridge ) {
			self::remove_bridge( self::$bridge );
		}
		self::$bridge = '';
	}

	/**
	 * Un puente que dejó una actualización cortada antes de quitarlo: se borra si tiene más de `$age` segundos (uno más nuevo
	 * puede ser de una actualización en curso en otra petición; la edad sale de la marca o, si está vacía o no se lee, de
	 * su fecha), si la carpeta real del núcleo es la otra y si es de verdad su espejo (`elementor.php` el mismo archivo o
	 * con el mismo contenido). Si la carpeta con la marca es la del núcleo en uso (un ZIP subido por FTP encima de un puente
	 * sobrado) o no es espejo de la otra, sólo se quita la marca: sus archivos no se tocan. Si no se puede borrar (otro
	 * dueño), se anota y no se reintenta hasta pasada una hora, y nunca desde el front. Lo llama dir() una vez por petición
	 * (una comprobación de archivo si no hay nada).
	 *
	 * @return string[] puentes quitados (o desmarcados)
	 */
	public static function stale_bridge( $root, $age = self::BRIDGE_STALE ) {
		$gone = array();
		foreach ( array( 'elementor' => 'motor', 'motor' => 'elementor' ) as $name => $other ) {
			$tree = $root . '/' . $name;
			$mark = $tree . '/' . self::BRIDGE_MARK;
			if ( ! is_file( $mark ) || ! is_readable( $root . '/' . $other . '/elementor.php' ) || is_file( $root . '/' . $other . '/' . self::BRIDGE_MARK ) ) {
				continue;
			}
			$when = (int) trim( (string) @file_get_contents( $mark ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
			if ( $when <= 0 ) {
				$when = (int) @filemtime( $mark ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
			if ( $when <= 0 ) {
				$when = time(); // Sin fecha: reciente.
			}
			if ( time() - $when < $age ) {
				continue;
			}
			// La carpeta que manda (marca/paquete.php) o una que no es espejo de la otra: es un núcleo, no un puente.
			if ( $tree . '/' === self::core_folder( $root ) || ! self::mirrors( $tree, $root . '/' . $other ) ) {
				if ( @unlink( $mark ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$gone[] = $name;
				}
				continue;
			}
			if ( ! self::may_retry_removal() ) {
				continue;
			}
			if ( self::remove_bridge( $tree ) ) {
				$gone[] = $name;
			} elseif ( function_exists( 'set_site_transient' ) ) {
				set_site_transient( self::BRIDGE_FAILED, time(), 3600 );
			}
		}
		return $gone;
	}

	/** ¿`$tree` es espejo de `$core`? Su `elementor.php` es el mismo archivo (enlace duro) o tiene el mismo contenido. */
	public static function mirrors( $tree, $core ) {
		$a = $tree . '/elementor.php';
		$b = $core . '/elementor.php';
		if ( ! is_file( $a ) || ! is_file( $b ) ) {
			return false;
		}
		$sa = @stat( $a ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$sb = @stat( $b ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( is_array( $sa ) && is_array( $sb ) && $sa['ino'] && $sa['ino'] === $sb['ino'] && $sa['dev'] === $sb['dev'] ) {
			return true;
		}
		return @md5_file( $a ) === @md5_file( $b ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/** Borrar un puente sobrado: no desde el front, y no si el último intento falló hace menos de una hora. */
	private static function may_retry_removal() {
		if ( function_exists( 'is_admin' ) && ! is_admin() && ! ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return false;
		}
		return ! function_exists( 'get_site_transient' ) || false === get_site_transient( self::BRIDGE_FAILED );
	}

	/**
	 * ¿Puede este servidor armar el puente en la carpeta del plugin? (bridge_moved_core(): crear una carpeta y un enlace duro
	 * o una copia desde PHP, como el usuario del servidor web). Sin eso, el cambio de carpeta del núcleo no se cubre y el
	 * actualizador no ofrece pasar a la versión B. Se prueba de verdad (crear y quitar) y se recuerda un día.
	 */
	public static function bridge_available( $root = null, $cache = true ) {
		$root   = null === $root ? __DIR__ : (string) $root;
		$cached = $cache && function_exists( 'get_site_transient' ) ? get_site_transient( self::BRIDGE_CHECK ) : false;
		if ( 'si' === $cached || 'no' === $cached ) {
			return 'si' === $cached;
		}
		// Con otro método de escritura (ftpext, ssh2), la vuelta atrás de WordPress borra la carpeta del plugin por ese medio y
		// el puente, escrito por PHP, puede quedar sin borrar: sólo con escritura directa.
		if ( ! function_exists( 'get_filesystem_method' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/file.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$direct = function_exists( 'get_filesystem_method' ) && 'direct' === get_filesystem_method( array(), $root );
		$test   = $root . '/.digitalisimo-puente-prueba-' . getmypid();
		$ok     = false;
		if ( $direct && @mkdir( $test, 0755 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$ok = false !== @file_put_contents( $test . '/a.php', '<?php return 1;' ) && ( @link( $test . '/a.php', $test . '/b.php' ) || @copy( $test . '/a.php', $test . '/b.php' ) ) && is_readable( $test . '/b.php' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
			@unlink( $test . '/a.php' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@unlink( $test . '/b.php' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$ok = @rmdir( $test ) && $ok; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		if ( $cache && function_exists( 'set_site_transient' ) ) {
			set_site_transient( self::BRIDGE_CHECK, $ok ? 'si' : 'no', 86400 );
		}
		return $ok;
	}

	/** La otra carpeta del núcleo incluido en disco (`…/digitalisimo-elements/motor/` ↔ `…/elementor/`); '' si no aplica. */
	public static function sibling_core_dir( $path ) {
		if ( ! preg_match( '#^(.*[/\\\\])(elementor|motor)[/\\\\]$#', (string) $path, $m ) || ! is_readable( $m[1] . 'pro-elements.php' ) ) {
			return '';
		}
		return $m[1] . ( 'motor' === $m[2] ? 'elementor' : 'motor' ) . '/';
	}

	/**
	 * Cargador de reserva (guard_moved_core()): sólo para clases `Elementor\…` y sólo si la carpeta del núcleo en uso
	 * (ELEMENTOR_PATH, fijada por el código cargado) ya no está y la otra sí. Usa el mismo mapa y la misma regla de nombres
	 * que el cargador del núcleo (`Elementor\Autoloader::load_class()`).
	 */
	public static function autoload_moved_core( $class ) {
		if ( 0 !== strpos( (string) $class, 'Elementor\\' ) || ! defined( 'ELEMENTOR_PATH' ) || is_readable( ELEMENTOR_PATH . 'elementor.php' ) ) {
			return;
		}
		$dir = self::sibling_core_dir( ELEMENTOR_PATH );
		if ( '' === $dir || ! is_readable( $dir . 'elementor.php' ) ) {
			return;
		}
		$relative = substr( (string) $class, strlen( 'Elementor\\' ) );
		$map      = class_exists( 'Elementor\\Autoloader', false ) ? \Elementor\Autoloader::get_classes_map() : array();
		$file     = isset( $map[ $relative ] )
			? $dir . $map[ $relative ]
			: $dir . strtolower( preg_replace( array( '/([a-z])([A-Z])/', '/_/', '/\\\\/' ), array( '$1-$2', '-', DIRECTORY_SEPARATOR ), $relative ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}

	/** Plugins externos del constructor que, instalados junto a DIGITALÍSIMO Elements, deben seguir leyéndose como lo que son. */
	const EXTERNAL_PLUGINS = array( self::EXTERNAL, self::EXTERNAL_PRO );

	/**
	 * Con el núcleo incluido, los filtros de identidad reescriben «Elementor» en los textos del dominio `elementor`, y
	 * WordPress traduce con ese dominio las cabeceras del plugin Elementor al listarlo: su fila pasaba a leerse como un
	 * segundo «DIGITALÍSIMO Elements» por «DIGITALÍSIMO Elements.com». Las cabeceras se traducen aquí con su propio
	 * dominio y sin los filtros de identidad, y se entregan sin dominio para que WordPress no las vuelva a traducir: la
	 * fila dice exactamente lo que dice el plugin. Las demás filas no se tocan.
	 */
	public static function external_rows( $plugins ) {
		if ( ! is_array( $plugins ) ) {
			return $plugins;
		}
		$brand   = array( 'Digitalisimo_Elements_Identity', 'gettext' );
		$removed = false;
		foreach ( self::EXTERNAL_PLUGINS as $file ) {
			if ( ! isset( $plugins[ $file ] ) || ! is_array( $plugins[ $file ] ) ) {
				continue;
			}
			$row    = $plugins[ $file ];
			$domain = (string) ( $row['TextDomain'] ?? '' );
			if ( '' !== $domain && function_exists( 'translate' ) ) {
				// Como _get_plugin_data_markup_translate(): las traducciones del propio plugin, si aún no están cargadas.
				if ( function_exists( 'is_textdomain_loaded' ) && ! is_textdomain_loaded( $domain ) && function_exists( 'load_plugin_textdomain' ) ) {
					load_plugin_textdomain( $domain, false, dirname( $file ) . (string) ( $row['DomainPath'] ?? '' ) );
				}
				if ( ! $removed && function_exists( 'remove_filter' ) ) {
					$removed = remove_filter( 'gettext', $brand, 20 );
				}
				foreach ( array( 'Name', 'PluginURI', 'Description', 'Author', 'AuthorURI', 'Version' ) as $field ) {
					if ( isset( $row[ $field ] ) && is_string( $row[ $field ] ) && '' !== $row[ $field ] ) {
						$row[ $field ] = translate( $row[ $field ], $domain ); // phpcs:ignore WordPress.WP.I18n.LowLevelTranslationFunction,WordPress.WP.I18n.NonSingularStringLiteralText,WordPress.WP.I18n.NonSingularStringLiteralDomain -- como _get_plugin_data_markup_translate(), con el dominio del propio plugin.
					}
				}
			}
			$row['TextDomain'] = '';
			$row['DomainPath'] = '';
			$plugins[ $file ]  = $row;
		}
		if ( $removed ) {
			add_filter( 'gettext', $brand, 20, 3 );
		}
		return $plugins;
	}

	/**
	 * Al borrar un plugin con rutina de desinstalación registrada, WordPress incluye su archivo principal para ejecutarla;
	 * con el núcleo incluido ya cargado, el de Elementor (o el de Elementor Pro) redeclara sus funciones y clases y la
	 * petición muere con un error fatal: el plugin no se podía borrar. Mientras manda el núcleo incluido, esos dos se
	 * borran sin ejecutar su rutina (la de Elementor sólo quita una tarea programada y avisa a su API): se van sus
	 * archivos y nada más.
	 */
	public static function skip_external_uninstall( $value ) {
		if ( is_array( $value ) ) {
			foreach ( self::EXTERNAL_PLUGINS as $file ) {
				unset( $value[ $file ] );
			}
		}
		return $value;
	}

	/**
	 * Nota aditiva bajo la fila del plugin externo. Conserva data-plugin (así WordPress la retira al borrar el plugin por
	 * AJAX) pero no la clase update-message, que updates.js sobrescribe con «Actualizando…» al actualizar ese plugin.
	 */
	public static function external_row_note( $plugin_file, $plugin_data ) {
		if ( ! in_array( $plugin_file, self::EXTERNAL_PLUGINS, true ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$columns = 4;
		if ( function_exists( '_get_list_table' ) && function_exists( 'get_current_screen' ) && get_current_screen() ) {
			$table   = _get_list_table( 'WP_Plugins_List_Table', array( 'screen' => get_current_screen() ) );
			$columns = $table ? (int) $table->get_column_count() : $columns;
		}
		echo '<tr class="plugin-update-tr digitalisimo-plugin-note" data-plugin="' . esc_attr( $plugin_file ) . '"><td colspan="' . esc_attr( $columns ) . '" class="plugin-update colspanchange"><div class="notice inline notice-warning notice-alt"><p>' . esc_html( self::external_note_text( $plugin_file ) ) . '</p></div></td></tr>';
	}

	/**
	 * Texto de la nota según el estado real: activo aquí (Elementor Pro puede estarlo con el núcleo incluido cargado)
	 * manda él y no se da por borrable; en Red → Plugins se cuenta sitio por sitio dónde sigue activo, porque borrarlo
	 * desde la red dejaría esos sitios sin él; en un sitio de la red se indica dónde se borra.
	 */
	public static function external_note_text( $plugin_file ) {
		$what   = self::EXTERNAL_PRO === $plugin_file
			? 'el plugin Elementor Pro original: no hace falta, porque DIGITALÍSIMO Elements ya incluye las funciones avanzadas'
			: sprintf( 'el plugin Elementor original: no hace falta, porque DIGITALÍSIMO Elements ya incluye el constructor (versión %s)', self::version() );
		$active = self::active_sites( $plugin_file );
		if ( $active['here'] ) {
			return sprintf( 'Este es %s. Está activo, así que mientras tanto manda él: desactívalo para que DIGITALÍSIMO Elements lo sustituya y entonces podrás borrarlo.', $what );
		}
		if ( $active['sites'] ) {
			return sprintf( 'Este es %s. Sigue activo en %d sitios de la red: desactívalo allí antes de borrarlo, o esos sitios se quedarían sin él.', $what, $active['sites'] );
		}
		$where = is_multisite() && ! is_network_admin() ? ' (se borra desde Red → Plugins)' : '';
		return sprintf( 'Este es %s. Desactivado no hace nada y puedes borrarlo%s; si lo activas, manda él.', $what, $where );
	}

	/**
	 * ¿Está activo un plugin aquí (sitio actual o toda la red) y, en la administración de red, en cuántos sitios más?
	 *
	 * @return array{here:bool, sites:int}
	 */
	public static function active_sites( $plugin_file ) {
		$here  = in_array( $plugin_file, (array) get_option( 'active_plugins', array() ), true ) || ( is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ $plugin_file ] ) );
		$sites = 0;
		if ( ! $here && is_multisite() && is_network_admin() && function_exists( 'get_sites' ) ) {
			foreach ( get_sites( array( 'number' => 500, 'fields' => 'ids' ) ) as $site_id ) {
				$sites += in_array( $plugin_file, (array) get_blog_option( (int) $site_id, 'active_plugins', array() ), true ) ? 1 : 0;
			}
		}
		return array( 'here' => $here, 'sites' => $sites );
	}

	/**
	 * Dos carpetas instaladas del mismo plugin Digitalísimo (misma «Update URI» de este repositorio): pasa al subir a mano
	 * un ZIP con otra carpeta raíz o al dejar una copia antigua. Sólo una puede estar activa y la otra sobra; el aviso en
	 * Plugins dice cuáles son para borrar la inactiva. Vale para los siete plugins, con o sin el núcleo incluido.
	 */
	public static function duplicate_copies_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) || ! current_user_can( 'activate_plugins' ) || ! function_exists( 'get_plugins' ) ) {
			return;
		}
		$plugins = get_plugins();
		foreach ( self::duplicate_copies( $plugins ) as $files ) {
			$list = array();
			foreach ( $files as $file ) {
				$list[] = dirname( $file ) . ( self::active_sites( $file )['here'] ? ' (activa)' : ' (inactiva)' );
			}
			// Con la X: cerrado, vuelve a los 7 días si siguen las dos copias (otras carpetas, otra huella).
			Digitalisimo_Notices::show( 'elements-duplicate-' . Digitalisimo_Notices::fingerprint( $files ), 'warning', '<p>' . esc_html( sprintf( 'Hay %d copias instaladas del plugin «%s»: %s. Sólo hace falta una; borra la inactiva desde esta lista.', count( $files ), (string) ( $plugins[ $files[0] ]['Name'] ?? $files[0] ), implode( ', ', $list ) ) ) . '</p>', array( 'hash' => $list, 'cap' => 'activate_plugins' ) );
		}
	}

	/** Agrupa por «Update URI» de este repositorio los plugins instalados; devuelve sólo los grupos con más de una carpeta. */
	public static function duplicate_copies( array $plugins ) {
		$groups = array();
		foreach ( $plugins as $file => $data ) {
			$uri = (string) ( $data['UpdateURI'] ?? '' );
			if ( 0 === strpos( $uri, 'https://github.com/danbutanda/digitalisimo-plugin/' ) ) {
				$groups[ $uri ][] = (string) $file;
			}
		}
		return array_filter( $groups, static function ( $files ) {
			return count( $files ) > 1;
		} );
	}

	/** Ruta de los archivos del plugin Elementor y la del núcleo incluido (sólo la ruta: vale con cualquier dominio). */
	public static function asset_paths() {
		$old = (string) wp_parse_url( plugins_url( '/', WP_PLUGIN_DIR . '/elementor/elementor.php' ), PHP_URL_PATH );
		$new = (string) wp_parse_url( plugins_url( '/', self::dir() . 'elementor.php' ), PHP_URL_PATH );
		return array( trailingslashit( $old ), trailingslashit( $new ) );
	}

	/**
	 * La otra carpeta del núcleo incluido dentro de Elements (D-9 de docs/MARCA_PROPIA.md): `motor/` con el paquete de
	 * siempre (`elementor/`) y `elementor/` con el transformado (`motor/`). El editor guarda en el contenido las URL de
	 * assets con la carpeta en uso (la imagen de relleno en `_elementor_data`); con esta ruta, las guardadas con la otra
	 * siguen funcionando al pasar de un paquete al otro (en los dos sentidos) sin reemplazar nada en la base. '' si la
	 * carpeta del núcleo no es ninguna de las dos.
	 */
	public static function sibling_asset_path( $new ) {
		if ( ! preg_match( '#/digitalisimo-elements/(elementor|motor)/$#', (string) $new, $m ) ) {
			return '';
		}
		return substr( (string) $new, 0, -strlen( $m[1] ) - 1 ) . ( 'motor' === $m[1] ? 'elementor' : 'motor' ) . '/';
	}

	/** Cambia la ruta antigua por la nueva en un valor guardado: texto (también JSON con barras escapadas) o lista. */
	public static function replace_asset_urls( $value, $old, $new ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::replace_asset_urls( $item, $old, $new );
			}
			return $value;
		}
		if ( ! is_string( $value ) || ( false === strpos( $value, $old ) && false === strpos( $value, str_replace( '/', '\\/', $old ) ) ) ) {
			return $value;
		}
		return str_replace( array( $old, str_replace( '/', '\\/', $old ) ), array( $new, str_replace( '/', '\\/', $new ) ), $value );
	}

	public static function old_asset_urls( $check, $object_id, $meta_key, $single ) {
		static $busy = false;
		if ( $busy || null !== $check || ! in_array( $meta_key, array( '_elementor_data', '_elementor_page_settings' ), true ) ) {
			return $check;
		}
		$busy  = true;
		$value = get_post_meta( $object_id, $meta_key, $single );
		$busy  = false;
		list( $old, $new ) = self::asset_paths();
		$sibling           = self::sibling_asset_path( $new );
		$fix               = static function ( $item ) use ( $old, $new, $sibling ) {
			$item = self::replace_asset_urls( $item, $old, $new );
			return '' === $sibling ? $item : self::replace_asset_urls( $item, $sibling, $new );
		};
		$value = $single ? $fix( $value ) : array_map( $fix, (array) $value );
		return $single ? array( $value ) : $value;
	}

	/** Un archivo pedido en la ruta del plugin Elementor (que ya no existe) se sirve desde el núcleo incluido. */
	public static function redirect_old_asset() {
		$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sólo se compara con rutas propias.
		list( $old, $new ) = self::asset_paths();
		// También la otra carpeta del núcleo incluido (`motor/` ↔ `elementor/`, sibling_asset_path()): páginas en caché o
		// enlaces guardados con la del otro paquete.
		// Entre las dos carpetas la redirección es temporal (302): al pasar de la versión B a la A y volver, un 301 guardado
		// por el navegador o la CDN haría un bucle con la imagen rota. Desde el plugin Elementor sigue el 301 de siempre.
		$sibling = self::sibling_asset_path( $new );
		$status  = 301;
		if ( '' !== $sibling && 0 === strpos( $path, $sibling ) ) {
			$old = $sibling;
			$status = 302;
		} elseif ( 0 !== strpos( $path, $old ) ) {
			return;
		}
		$relative = substr( $path, strlen( $old ) );
		if ( false !== strpos( $relative, '..' ) || ! preg_match( '/\.(?:png|jpe?g|gif|svg|webp|css|js|json|woff2?|ttf|eot|mp4)$/i', $relative ) ) {
			return;
		}
		// Paquete transformado de la marca propia: lo que cambió va con 302 a la URL que le toca según el modo (con la marca
		// apagada, su original; nunca un 301 a la copia transformada, que se queda en las cachés). `wp_redirect`: la URL la
		// arma el plugin (uploads o admin-ajax, que pueden ir por otro dominio) para un archivo de su lista cerrada.
		$changed = class_exists( '\\Digitalisimo\\Elements\\Marca\\Package', false ) ? \Digitalisimo\Elements\Marca\Package::old_asset_url( $new . $relative ) : '';
		if ( '' !== $changed ) {
			wp_redirect( $changed, 302 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- URL propia, lista cerrada.
			exit;
		}
		if ( ! is_file( self::dir() . $relative ) ) {
			return;
		}
		wp_safe_redirect( $new . $relative, $status );
		exit;
	}

	/**
	 * Al pasar del plugin Elementor al núcleo incluido en un sitio se vacía una vez la caché de CSS de Elementor:
	 * los archivos generados con el plugin podían apuntar a su carpeta.
	 */
	public static function track_mode() {
		$mode = self::bundled() ? 'bundled' : ( defined( 'ELEMENTOR_VERSION' ) ? 'plugin' : '' );
		if ( '' === $mode || get_option( 'digitalisimo_elements_core_mode' ) === $mode ) {
			return;
		}
		$previous = get_option( 'digitalisimo_elements_core_mode' );
		update_option( 'digitalisimo_elements_core_mode', $mode, true );
		if ( 'bundled' === $mode && 'plugin' === $previous && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
	}

	/**
	 * Carpeta de idiomas de Elementor para un idioma: la global si tiene archivos, si no la del núcleo. WordPress aplica
	 * este filtro en cada consulta de la carpeta (una por script con traducciones: unas 20-35 por pantalla), así que la
	 * respuesta se recuerda durante la petición en lugar de recorrer las carpetas con glob() cada vez.
	 */
	public static function lang_dir( $path, $domain, $locale ) {
		static $memo = array();
		if ( 'elementor' !== $domain ) {
			return $path;
		}
		$key = (string) $path . "\0" . (string) $locale;
		if ( ! array_key_exists( $key, $memo ) ) {
			$own          = self::dir() . 'languages/';
			$memo[ $key ] = ( $path && glob( rtrim( $path, '/' ) . '/elementor-' . $locale . '.*' ) ) || ! glob( $own . 'elementor-' . $locale . '.*' ) ? $path : $own;
		}
		return $memo[ $key ];
	}

	/** Ruta relativa de un script del núcleo como la ve Elementor (sin «elementor/»), para encontrar su JSON de idioma. */
	public static function script_relative_path( $relative, $src ) {
		$folder = basename( rtrim( self::dir(), '/' ) );
		return 0 === strpos( (string) $relative, $folder . '/' ) && false !== strpos( (string) $src, '/' . basename( __DIR__ ) . '/' . $folder . '/' ) ? substr( $relative, strlen( $folder ) + 1 ) : $relative;
	}

	public static function script_translation_file( $file, $handle, $domain ) {
		if ( 'elementor' !== $domain || ! $file || is_readable( $file ) ) {
			return $file;
		}
		$own = self::dir() . 'languages/' . basename( $file );
		return is_readable( $own ) ? $own : $file;
	}

	public static function dependency_slug( $slug ) {
		return 'elementor' === $slug ? dirname( plugin_basename( DIGITALISIMO_ELEMENTS_FILE ) ) : $slug;
	}

	public static function block_rollback() {
		wp_die( esc_html( sprintf( 'La versión del constructor (%s) viene incluida en DIGITALÍSIMO Elements y cambia con cada actualización de este plugin.', self::version() ) ), '', array( 'back_link' => true ) );
	}

	public static function no_beta() {
		return 'no';
	}

	public static function drop_core_updates( $transient ) {
		if ( is_object( $transient ) && defined( 'ELEMENTOR_PLUGIN_BASE' ) ) {
			unset( $transient->response[ ELEMENTOR_PLUGIN_BASE ], $transient->no_update[ ELEMENTOR_PLUGIN_BASE ] );
		}
		return $transient;
	}

	/** Al activar DIGITALÍSIMO Elements con el núcleo incluido se hace lo mismo que al activar Elementor. */
	public static function activate( $network_wide ) {
		if ( self::bundled() && class_exists( '\Elementor\Maintenance' ) ) {
			\Elementor\Maintenance::activation( $network_wide );
		}
	}

	public static function initialize_site( $site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( plugin_basename( DIGITALISIMO_ELEMENTS_FILE ) ) || ! class_exists( '\Elementor\Core\Kits\Manager' ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		try {
			\Elementor\Core\Kits\Manager::create_default_kit();
		} finally {
			restore_current_blog();
		}
	}

	/** Aviso en Plugins cuando Elementor sigue activo: ya no hace falta. */
	public static function external_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( self::bundled() || ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) || ! current_user_can( 'activate_plugins' ) || ! self::version() ) {
			return;
		}
		// Informativo: cerrado con la X, no vuelve mientras el constructor incluido sea la misma versión.
		Digitalisimo_Notices::show( Digitalisimo_Notices::site( 'elements-external' ), 'info', '<p>' . esc_html( sprintf( 'DIGITALÍSIMO Elements ya incluye su propio constructor (versión %s). Puedes desactivar el plugin Elementor (y después borrarlo): tus páginas, plantillas, kits y ajustes siguen igual.', self::version() ) ) . '</p>', array( 'hash' => self::version(), 'cap' => 'activate_plugins' ) );
	}
}
