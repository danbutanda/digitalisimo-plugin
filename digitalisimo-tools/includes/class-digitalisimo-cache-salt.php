<?php
/**
 * Sal propia de la caché de objetos, puesta por el plugin (reglas del propietario: «nadie edita wp-config.php a mano»;
 * «no se trata de bloquear el config, se trata de que uno al migrar no haga nada»; «no mezcles sitios, todo debe ser
 * perfecto»).
 *
 * Con una caché de objetos persistente compartida (Redis, Memcached, LSMCD) y sin sal ni prefijo propios, dos WordPress
 * del mismo servidor leen las mismas claves (incidente de plomerito). Qué separa las claves en cada drop-in (leído en su
 * código): Redis Object Cache usa `WP_REDIS_PREFIX` y, si falta, copia `WP_CACHE_KEY_SALT`; LiteSpeed Cache mete
 * `WP_CACHE_KEY_SALT`, `DB_NAME` y `$table_prefix` en `LSOC_PREFIX`; Memcached antepone `WP_CACHE_KEY_SALT`; W3 Total
 * Cache ignora la sal y separa por host y `W3TC_INSTANCE_ID`; Object Cache Pro usa `WP_REDIS_CONFIG['prefix']` (se
 * comprueba con una clave de prueba). Por eso el bloque define `WP_CACHE_KEY_SALT` y `WP_REDIS_PREFIX` con el mismo valor
 * y, con W3TC, `W3TC_INSTANCE_ID`; cada uno sólo si no está definido.
 *
 * La sal no es un texto fijo: el bloque la calcula en cada carga, `dgs<n>_<12 hex de md5( host | DB_NAME | DB_HOST |
 * $table_prefix )>:`. Un clon (otra base, otro servidor de base u otro prefijo) cambia de espacio de claves desde su
 * primera petición, sin escritorio ni reescritura; un clon con la misma base y el mismo prefijo comparte también los datos,
 * así que compartir la caché no mezcla nada. No usa la carpeta: con versiones enlazadas o un chroot cambiaría entre
 * despliegues o entre la web y WP-CLI. El host (literal) separa contenedores con la misma base y el mismo prefijo.
 * `<n>` sólo cambia cuando hace falta otro espacio (la sal desapareció y volvió, o la caché da datos ajenos con ella).
 *
 * Va en wp-config.php (el que carga WordPress; si es un enlace, en su destino real), antes de «That's all, stop editing»
 * o del require de wp-settings.php, después de `$table_prefix` y siempre como código de nivel superior; si wp-config.php
 * no se puede escribir, al principio de wp-content/object-cache.php (se carga antes de iniciar la caché; último recurso:
 * el plugin de caché lo reescribe al actualizarse y se repone en el escritorio, en el cron y tras una actualización).
 * Antes, una copia con fecha; la escritura es atómica (temporal `.php` y rename) si el temporal sale con el mismo dueño,
 * grupo y permisos, y si no, en su sitio sin vaciarlo (sólo desde el primer byte que cambia). Se valida con
 * token_get_all( TOKEN_PARSE ) y byte a byte; si algo falla, se repone el original. Si otro proceso cambió el archivo
 * entre la lectura y la escritura, no se escribe.
 *
 * En cada carga del escritorio (y en cada petición de Migrar):
 *  - sin sal: la escribe;
 *  - con la nuestra en vigor por primera vez: mira la clave de prueba (si el drop-in no la respeta, queda «ignored»);
 *  - con la nuestra y la caché dando datos ajenos: otro `<n>` (como mucho ROTATE_MAX veces al día);
 *  - si la nuestra estuvo en vigor y desapareció (un plugin de caché reescribió su drop-in, alguien quitó el bloque): la
 *    repone con otro `<n>` (el espacio anterior quedó viejo) y después, en esa petición sin sal y en el cron, invalida las
 *    claves de este sitio en la caché sin sal (capacidades, opciones), por si la sal vuelve a faltar.
 * Tras escribir no se toca la caché compartida: lo que se borrara ahí lo volvería a llenar esta misma petición con los
 * datos de este sitio, a la vista de los vecinos sin sal. Sólo si nada de esto es viable, el aviso de Tools da la línea.
 *
 * Copia idéntica en Tools y Migración (tests/tools-cache-salt.php lo comprueba); depende sólo del candado
 * `Digitalisimo_Same_Site`.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Digitalisimo_Cache_Salt', false ) ) {
	final class Digitalisimo_Cache_Salt {
		/** Registro (opción sin carga automática; en una red, de la red). */
		const LOG  = 'digitalisimo_tools_cache_salt';
		const MARK = '/* DIGITALÍSIMO: sal propia de la caché de objetos */';
		const END  = '/* Fin de DIGITALÍSIMO: si se quita, hay que vaciar la caché de objetos de este sitio */';
		/** Sal propia: `dgs<n>_<12 hex>:`. */
		const FORMAT = '/^dgs([0-9]*)_[a-f0-9]{12}:$/';
		/** Clave de prueba (en el grupo `default`, con la identidad de la instalación en el nombre). */
		const PROBE = 'digitalisimo_salt_probe_';
		/** Veces al día que se repone una sal desaparecida o se cambia por datos ajenos; después, el aviso. */
		const LOST_MAX   = 3;
		const ROTATE_MAX = 3;
		/** Segundos para invalidar lo viejo sin sal (sigue en el cron). */
		const BUDGET = 8;
		/** Segundos que se muestra el aviso de éxito. */
		const SHOW = 86400;

		/** Constantes de la caché definidas tarde: registro, bloque y las que se miran al ejecutar. */
		const LATE_LOG   = 'digitalisimo_tools_cache_late';
		const LATE_MARK  = '/* DIGITALÍSIMO: constantes de la caché de objetos, antes de que arranque WordPress */';
		const LATE_END   = '/* Fin de DIGITALÍSIMO: constantes de la caché de objetos */';
		const LATE_WATCH = array( 'WP_CACHE_KEY_SALT', 'WP_REDIS_PREFIX', 'WP_REDIS_CONFIG', 'WP_REDIS_IGBINARY', 'WP_REDIS_SERIALIZER', 'WP_REDIS_CLIENT', 'WP_REDIS_HOST', 'WP_REDIS_PORT', 'WP_REDIS_DATABASE', 'WP_REDIS_SELECTIVE_FLUSH', 'W3TC_INSTANCE_ID' );
		/** Funciones que un valor movido puede usar (existen antes de que arranque WordPress y no tienen efectos). */
		const LATE_FUNCS = array( 'getenv', 'md5', 'sha1', 'substr', 'strtolower', 'strtoupper', 'trim', 'rtrim', 'ltrim', 'dirname', 'intval', 'boolval', 'str_replace' );
		/**
		 * Las que se mueven solas: sólo el espacio de claves y el formato. Las de la conexión (servidor, puerto, base,
		 * cliente, WP_REDIS_CONFIG…) cambian a qué caché se conecta la web: sólo aviso (revisión crítica del 2026-12-02).
		 */
		const LATE_MOVE  = array( 'WP_REDIS_PREFIX', 'WP_CACHE_KEY_SALT', 'WP_REDIS_IGBINARY', 'WP_REDIS_SERIALIZER', 'WP_REDIS_SELECTIVE_FLUSH', 'W3TC_INSTANCE_ID' );
		const LATE_CONN  = 'son de la conexión con la caché de objetos: DIGITALÍSIMO no las mueve solo, para no dejar el sitio sin caché ni conectarlo a otra';
		/** Copias de wp-config.php de este mecanismo que se conservan (tienen las credenciales de la base). */
		const LATE_COPIES = 3;
		const LATE_RUNTIME = 'se definen después de que arranca WordPress fuera de las líneas de wp-config.php que DIGITALÍSIMO puede mover (en un archivo que wp-config.php incluye después de wp-settings.php, o en un plugin)';

		/** @var array|null resultado de esta petición. */
		private static $done = null;
		private static $hooked = false;
		private static $bypassed = false;
		/** @var array|null constantes vigiladas definidas al cargar los plugins. */
		private static $early = null;
		/** @var array|null lectura de wp-config.php de esta petición. */
		private static $scan = null;
		/** El primer paso (sin las constantes) terminó: admin_init mueve el bloque. */
		private static $late_go = false;
		/** @var array constantes tardías en el archivo que ya estaban definidas al arrancar (include, mu-plugin, auto_prepend): ni se mueven ni cuentan. */
		private static $late_skip = array();

		public static function init() {
			if ( self::$hooked ) return;
			self::$hooked = true;
			// Constantes vigiladas que ya existen al cargar los plugins (las tardías aparecen después).
			if ( null === self::$early ) self::$early = self::watched();
			add_action( 'admin_init', array( __CLASS__, 'admin' ), 1 );
			add_action( 'init', array( __CLASS__, 'background' ), 1 );
			add_action( 'upgrader_process_complete', array( __CLASS__, 'upgraded' ), 999 );
			add_action( 'init', array( __CLASS__, 'late_start' ), 0 );
			add_action( 'admin_init', array( __CLASS__, 'late_finish' ), 0 );
		}

		/** Escritorio: para quien gestiona el sitio o la red (nunca en AJAX ni en el cron). */
		public static function admin() {
			if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) ) return;
			if ( ! current_user_can( is_multisite() ? 'manage_network' : 'manage_options' ) ) return;
			if ( '' === self::need() ) return;
			self::ensure( 'admin' );
		}

		/**
		 * Cron: repone una sal que estaba en vigor y desapareció (un plugin de caché que se actualizó solo reescribió su
		 * drop-in) y sigue invalidando lo viejo sin sal mientras la petición no tenga sal. Nunca pone una sal nueva.
		 */
		public static function background() {
			if ( ! function_exists( 'wp_doing_cron' ) || ! wp_doing_cron() ) return;
			if ( 'lost' === self::need() ) {
				self::ensure( 'cron' );
				return;
			}
			self::clean( self::last() );
		}

		/** Tras actualizar plugins: si el bloque desapareció del drop-in, se repone en la misma petición. */
		public static function upgraded() {
			if ( 'lost' === self::need() ) self::ensure( 'upgrade' );
		}

		/**
		 * Qué hace falta: '' (nada), 'write' (no hay sal), 'probe' (la nuestra entra en vigor: comprobarla), 'rotate' (la
		 * caché da datos ajenos con la nuestra), 'lost' (estuvo en vigor y desapareció, o su bloque ya no está en ningún
		 * archivo) o 'pending' (escrita y aún sin efecto).
		 */
		public static function need() {
			if ( ! class_exists( 'Digitalisimo_Same_Site', false ) || ! Digitalisimo_Same_Site::external() ) return '';
			if ( self::others() ) return '';
			$salt = self::current();
			$last = self::last();
			if ( '' !== $salt ) {
				if ( '' !== (string) ( $last['target'] ?? '' ) && '' === self::holder() ) return 'lost';
				if ( ( $last['seen'] ?? '' ) !== $salt ) return 'probe';
				if ( ( $last['ignored'] ?? '' ) === $salt ) return '';
				$check = Digitalisimo_Same_Site::check( false );
				return empty( $check['ok'] ) ? 'rotate' : '';
			}
			if ( '' !== (string) ( $last['seen'] ?? '' ) ) return 'lost';
			if ( in_array( $last['state'] ?? '', array( 'written', 'pending' ), true ) && '' !== self::holder() ) return 'pending';
			return 'write';
		}

		/** ¿Tiene ya la caché una sal o un prefijo que no son nuestros? */
		public static function others() {
			$salt = defined( 'WP_CACHE_KEY_SALT' ) ? trim( (string) WP_CACHE_KEY_SALT ) : '';
			if ( '' !== $salt && ! preg_match( self::FORMAT, $salt ) ) return true;
			$redis = defined( 'WP_REDIS_PREFIX' ) ? trim( (string) WP_REDIS_PREFIX ) : '';
			if ( '' !== $redis && $redis !== $salt ) return true;
			return defined( 'WP_REDIS_CONFIG' ) && is_array( WP_REDIS_CONFIG ) && '' !== trim( (string) ( WP_REDIS_CONFIG['prefix'] ?? '' ) );
		}

		/** Nuestra sal en vigor ('' si no hay). */
		public static function current() {
			$salt = defined( 'WP_CACHE_KEY_SALT' ) ? trim( (string) WP_CACHE_KEY_SALT ) : '';
			return preg_match( self::FORMAT, $salt ) ? $salt : '';
		}

		/** ¿Aísla de verdad la caché de este sitio? (sal o prefijo ajenos, o la nuestra en vigor y respetada). */
		public static function isolated() {
			if ( ! class_exists( 'Digitalisimo_Same_Site', false ) || ! Digitalisimo_Same_Site::external() || self::others() ) return true;
			$salt = self::current();
			return '' !== $salt && ( self::last()['ignored'] ?? '' ) !== $salt;
		}

		/** Resultado de esta petición o el último registrado. */
		public static function result() {
			return null !== self::$done ? self::$done : self::last();
		}

		/**
		 * Hace lo que need() pide. Devuelve el registro con `state`: 'not_needed', 'active' (en vigor y comprobada),
		 * 'ignored' (en vigor, pero el drop-in no la respeta), 'written' (escrita: vale desde la petición siguiente),
		 * 'pending', 'manual' (no se puede: la línea para copiar) o 'failed' (la escritura no pasó la comprobación). Un
		 * intento 'manual' o 'failed' no se repite mientras los archivos sigan igual, salvo con $retry.
		 */
		public static function ensure( $via = 'admin', $retry = false ) {
			if ( null !== self::$done && ! $retry && ! in_array( self::$done['state'], array( 'manual', 'failed' ), true ) ) return self::$done;
			$need = self::need();
			$last = self::last();
			if ( '' === $need ) {
				$cur   = self::current();
				$state = '' === $cur || ! self::external_unsalted() ? 'not_needed' : ( ( $last['ignored'] ?? '' ) === $cur ? 'ignored' : 'active' );
				return self::$done = array( 'state' => $state ) + $last + array( 'message' => '', 'line' => '' );
			}
			if ( 'pending' === $need ) {
				self::nudge( (string) ( $last['file'] ?? '' ) );
				return self::$done = array( 'state' => 'pending' ) + $last;
			}
			if ( 'probe' === $need ) return self::probe( $last );
			if ( ! $retry && in_array( $last['state'] ?? '', array( 'manual', 'failed' ), true ) && ( $last['sig'] ?? '' ) === self::signature() ) return self::$done = $last;
			$out  = array( 'state' => 'manual', 'message' => '', 'line' => self::line( 0 ), 'salt' => '', 'file' => self::config_path(), 'target' => '', 'backup' => '', 'via' => (string) $via, 'at' => time(), 'kind' => self::kind() );
			$prev = '' !== self::current() ? self::current() : (string) ( $last['seen'] ?? '' );
			$gen  = in_array( $need, array( 'rotate', 'lost' ), true ) ? self::generation( $prev ) + 1 : 0;
			if ( in_array( $need, array( 'rotate', 'lost' ), true ) ) {
				$key    = 'lost' === $need ? 'lost_at' : 'rotate_at';
				$recent = array_values( array_filter( (array) ( $last[ $key ] ?? array() ), function ( $t ) { return (int) $t > time() - 86400; } ) );
				if ( count( $recent ) >= ( 'lost' === $need ? self::LOST_MAX : self::ROTATE_MAX ) ) {
					if ( 'lost' === $need ) $out['seen'] = '';
					return self::finish( $out, 'lost' === $need ? 'la sal desaparece una y otra vez de ' . basename( (string) ( $last['file'] ?? 'wp-config.php' ) ) . ' (otro plugin la quita al reescribir el archivo)' : 'la caché de objetos sigue dando datos de otro sitio aun con la sal propia de este' );
				}
				$recent[]    = time();
				$out[ $key ] = $recent;
			}
			if ( 'lost' === $need ) $out['seen'] = '';
			$out['gen']  = $gen;
			$out['line'] = self::line( $gen );
			if ( ! self::file_mods_allowed() ) return self::finish( $out, 'DISALLOW_FILE_MODS prohíbe a los plugins modificar archivos en este sitio' );
			$out = self::write( $out );
			// La sal desapareció: ya repuesta, lo que este sitio dejó sin sal está viejo. Se invalida mientras esta petición
			// (y las del cron) no tengan sal; sólo importa si la sal vuelve a faltar.
			if ( 'lost' === $need && 'written' === $out['state'] ) self::clean( $out, true );
			return $out;
		}

		/** Invalida, por tramos, las claves de este sitio en la caché sin sal (sólo desde una petición sin sal). */
		private static function clean( array $log, $start = false ) {
			if ( '' !== self::current() || ! class_exists( 'Digitalisimo_Same_Site', false ) || ! Digitalisimo_Same_Site::external() ) return;
			$plan = $log['cleanup'] ?? array();
			if ( ! $start && ( ! is_array( $plan ) || ! $plan ) ) return;
			$clean          = $start ? Digitalisimo_Same_Site::invalidate_site( is_multisite() ? 'all' : null, null, self::BUDGET ) : Digitalisimo_Same_Site::resume_invalidation( $plan, self::BUDGET );
			$log['cleanup'] = empty( $clean['done'] ) ? (array) ( $clean['plan'] ?? array() ) : array();
			self::$done     = $log;
			self::store( $log );
		}

		/** Sal que el bloque da en esta instalación (`$gen` > 0: cambiada tantas veces). */
		public static function salt( $gen = 0 ) {
			global $wpdb;
			$prefix = isset( $GLOBALS['table_prefix'] ) ? (string) $GLOBALS['table_prefix'] : ( is_object( $wpdb ) && isset( $wpdb->base_prefix ) ? $wpdb->base_prefix : '' );
			return 'dgs' . ( $gen > 0 ? (int) $gen : '' ) . '_' . substr( md5( self::host() . '|' . ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . '|' . ( defined( 'DB_HOST' ) ? DB_HOST : '' ) . '|' . $prefix ), 0, 12 ) . ':';
		}

		/** Host del sitio (en una red, del principal), saneado: va como texto en el bloque. */
		private static function host() {
			$host = preg_replace( '/[^a-z0-9.\-]/', '', Digitalisimo_Same_Site::host( self::main_home() ) );
			return '' !== $host ? $host : 'sitio';
		}

		private static function generation( $salt ) {
			return preg_match( self::FORMAT, (string) $salt, $m ) ? (int) $m[1] : 0;
		}

		/** `home` del sitio (en una red, del principal) leído de la base, nunca de la caché (podría ser la de otro sitio). */
		private static function main_home() {
			global $wpdb;
			if ( ! is_multisite() || ! function_exists( 'get_main_site_id' ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_blog_prefix' ) ) return (string) Digitalisimo_Same_Site::db_option( 'home' );
			$table = $wpdb->get_blog_prefix( (int) get_main_site_id() ) . 'options';
			return (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$table} WHERE option_name = %s LIMIT 1", 'home' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nombre de tabla del núcleo.
		}

		/** Definición de la sal, calculada en cada carga ($drop: en object-cache.php, que se incluye dentro de una función). */
		private static function line( $gen, $drop = false ) {
			$prefix = $drop ? "( isset( \$GLOBALS['table_prefix'] ) ? \$GLOBALS['table_prefix'] : '' )" : "( isset( \$table_prefix ) ? \$table_prefix : '' )";
			return "defined( 'WP_CACHE_KEY_SALT' ) || define( 'WP_CACHE_KEY_SALT', 'dgs" . ( $gen > 0 ? (int) $gen : '' ) . "_' . substr( md5( '" . self::host() . "|' . ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . '|' . ( defined( 'DB_HOST' ) ? DB_HOST : '' ) . '|' . " . $prefix . ' ), 0, 12 ) . \':\' );';
		}

		/** Bloque (sin el salto final). */
		private static function block( $gen, $eol, $kind, $drop ) {
			$lines = array( self::MARK, self::line( $gen, $drop ), "defined( 'WP_REDIS_PREFIX' ) || define( 'WP_REDIS_PREFIX', WP_CACHE_KEY_SALT );" );
			if ( 'w3tc' === $kind ) $lines[] = "defined( 'W3TC_INSTANCE_ID' ) || define( 'W3TC_INSTANCE_ID', 1 + hexdec( substr( md5( WP_CACHE_KEY_SALT ), 0, 7 ) ) );";
			$lines[] = self::END;
			return implode( $eol, $lines );
		}

		/* ------------------------------------------------------------------ Escritura */

		private static function write( array $out ) {
			$config = self::config_path();
			$dropin = self::dropin_path();
			$holder = self::holder();
			$plans  = array();
			$why    = array();
			if ( '' !== $holder ) {
				// El bloque ya está (otro <n>, o reponer uno que no entró): se reemplaza ahí mismo.
				$plans[] = array( $holder, $holder === $dropin ? 'dropin' : 'config' );
			} else {
				$plans[] = array( $config, 'config' );
				if ( '' !== $dropin ) $plans[] = array( $dropin, 'dropin' );
			}
			foreach ( $plans as $plan ) {
				list( $path, $target ) = $plan;
				$name = 'dropin' === $target ? 'object-cache.php' : 'wp-config.php';
				$real = self::real( $path );
				$bad  = self::unwritable( $real, $name );
				if ( '' !== $bad ) { $why[] = $bad; continue; }
				$original = (string) @file_get_contents( $real ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
				if ( '' === $original ) { $why[] = 'no se pudo leer ' . $name; continue; }
				$expected = self::compose( $original, (int) $out['gen'], $target, $out['kind'], $bad );
				if ( '' === $expected ) { $why[] = $bad; if ( 'config' === $target && 0 === strpos( $bad, 'wp-config.php ya' ) ) break; continue; }
				$out['file']   = $real;
				$out['target'] = $target;
				$out['salt']   = self::salt( (int) $out['gen'] );
				if ( $expected === $original ) {
					// El archivo ya dice esto (PHP aún guarda la versión anterior): nada que escribir.
					$out['state'] = 'pending';
					return self::finish( $out, $name . ' ya trae este bloque; vale en cuanto PHP lea el archivo de nuevo' );
				}
				$backup = self::backup( $real, $original );
				if ( '' === $backup ) { $why[] = 'no se pudo guardar antes una copia de ' . $name; continue; }
				$out['backup'] = $backup;
				if ( function_exists( 'wp_cache_set' ) ) {
					// Clave de prueba en el espacio de ahora: si en la petición siguiente sigue visible, el drop-in no respeta la sal.
					$out['probe'] = bin2hex( random_bytes( 8 ) );
					wp_cache_set( self::probe_key(), $out['probe'], 'default', self::SHOW );
				}
				$put = self::put( $real, $original, $expected );
				if ( 'ok' === $put && self::valid( $real, $expected ) ) {
					$out['state'] = 'written';
					return self::finish( $out, '' );
				}
				$out['state'] = 'failed';
				if ( 'changed' === $put ) return self::finish( $out, $name . ' cambió mientras se escribía (otro proceso lo editó): no se tocó y se reintenta en la carga siguiente' );
				$restored = self::restore( $real, $original );
				return self::finish( $out, $restored ? 'la escritura de ' . $name . ' no pasó la comprobación y se repuso el original' : 'la escritura de ' . $name . ' no pasó la comprobación y no se pudo reponer el original: está en ' . $backup );
			}
			$out['file'] = $config;
			return self::finish( $out, implode( '; ', array_unique( array_filter( $why ) ) ) );
		}

		/** Ruta real de $path: un wp-config.php enlazado (Bitnami) se escribe en su destino. */
		private static function real( $path ) {
			if ( '' === $path || ! is_link( $path ) ) return $path;
			$real = realpath( $path );
			return false !== $real ? $real : $path;
		}

		/** Clave de prueba de esta instalación (dos vecinos que comparten caché no pisan la del otro). */
		private static function probe_key() {
			return self::PROBE . substr( self::salt( 0 ), 4, 12 );
		}

		/** Contenido nuevo con el bloque ('' y $why si no hay un sitio seguro). */
		private static function compose( $original, $gen, $target, $kind, &$why ) {
			$eol   = false !== strpos( $original, "\r\n" ) ? "\r\n" : "\n";
			$block = self::block( $gen, $eol, $kind, 'dropin' === $target );
			$added = count( array_keys( self::code_names( "<?php\n" . $block ), 'WP_CACHE_KEY_SALT', true ) );
			$start = strpos( $original, self::MARK );
			if ( false !== $start ) {
				$end = strpos( $original, self::END, $start );
				if ( false === $end ) { $why = 'el bloque de DIGITALÍSIMO está incompleto'; return ''; }
				$old       = substr( $original, $start, $end + strlen( self::END ) - $start );
				$candidate = substr_replace( $original, $block, $start, strlen( $old ) );
				if ( self::sound( $candidate, $original, $added - count( array_keys( self::code_names( "<?php\n" . $old ), 'WP_CACHE_KEY_SALT', true ) ) ) ) return $candidate;
				$why = 'no se pudo cambiar la sal dentro del bloque de DIGITALÍSIMO';
				return '';
			}
			if ( 'config' === $target ) {
				$named = array_intersect( array( 'WP_CACHE_KEY_SALT', 'WP_REDIS_PREFIX' ), self::code_names( $original ) );
				$empty = '/\bdefine\s*\(\s*([\'"])WP_CACHE_KEY_SALT\1\s*,\s*(\'\'|"")\s*\)/';
				if ( $named && array( 'WP_CACHE_KEY_SALT' ) === array_values( $named ) && 1 === preg_match_all( $empty, $original ) && 1 === count( array_keys( self::code_names( $original ), 'WP_CACHE_KEY_SALT', true ) ) ) {
					// Una sal vacía (no aísla nada y, como se define antes, el bloque no podría poner la suya): se quita esa
					// definición y el bloque pone la propia.
					$original = preg_replace( $empty, "defined( 'DIGITALISIMO_SAL_VACIA' ) || define( 'DIGITALISIMO_SAL_VACIA', '' )", $original, 1 );
					$named    = array();
				}
				if ( $named ) { $why = 'wp-config.php ya define ' . implode( ' y ', $named ) . ' sin efecto (dentro de una condición): cámbiala por esta línea'; return ''; }
				$table = preg_match( '/^\s*\$table_prefix\s*=/m', $original, $t, PREG_OFFSET_CAPTURE ) ? (int) $t[0][1] : -1;
				foreach ( self::insertion_points( $original ) as $at ) {
					if ( $table > $at ) continue; // Después de $table_prefix, que entra en la sal.
					$candidate = substr_replace( $original, $block . $eol . $eol, $at, 0 );
					if ( self::top_level( $original, $at ) && self::sound( $candidate, $original, $added ) ) return $candidate;
				}
				$why = 'no se encontró en wp-config.php un sitio seguro para la línea (antes de «That\'s all, stop editing» o del require de wp-settings.php, después de $table_prefix, como código de nivel superior)';
				return '';
			}
			$at = self::dropin_point( $original );
			if ( null !== $at ) {
				$candidate = substr_replace( $original, ( $at[1] ? $eol : '' ) . $block . $eol, $at[0], 0 );
				if ( self::sound( $candidate, $original, $added ) ) return $candidate;
			}
			$why = 'no se encontró al principio de object-cache.php un sitio seguro para la línea';
			return '';
		}

		/** Archivo que ya tiene el bloque ('' si ninguno). */
		private static function holder() {
			foreach ( array( self::config_path(), self::dropin_path() ) as $path ) {
				if ( '' !== $path && false !== strpos( (string) @file_get_contents( $path ), self::MARK ) ) return $path; // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
			}
			return '';
		}

		/** wp-config.php que carga WordPress (wp-load.php): en ABSPATH o, si no, en la carpeta padre sin wp-settings.php. */
		public static function config_path() {
			$here = ABSPATH . 'wp-config.php';
			if ( file_exists( $here ) ) return $here;
			$up = dirname( ABSPATH ) . '/wp-config.php';
			if ( file_exists( $up ) && ! file_exists( dirname( ABSPATH ) . '/wp-settings.php' ) ) return $up;
			return '';
		}

		/** Drop-in de la caché de objetos ('' si no hay). */
		public static function dropin_path() {
			$path = ( defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : ABSPATH . 'wp-content' ) . '/object-cache.php';
			return is_file( $path ) ? $path : '';
		}

		/** Drop-in en uso: 'w3tc', 'ocp', 'litespeed', 'redis', 'memcached', 'other' o 'none'. */
		public static function kind() {
			$path = self::dropin_path();
			if ( '' === $path ) return 'none';
			$head = (string) @file_get_contents( $path, false, null, 0, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
			foreach ( array( 'w3tc' => 'W3 Total Cache', 'ocp' => 'Object Cache Pro', 'litespeed' => 'LiteSpeed', 'redis' => 'Redis Object Cache', 'memcached' => 'Memcached' ) as $kind => $needle ) {
				if ( false !== stripos( $head, $needle ) ) return $kind;
			}
			return 'other';
		}

		/** Motivo por el que no se escribe $path ('' si se puede). */
		private static function unwritable( $path, $name ) {
			if ( '' === $path ) return 'no se encontró wp-config.php en la carpeta de WordPress ni en su carpeta padre';
			if ( is_link( $path ) ) return $name . ' es un enlace simbólico que no se pudo resolver';
			clearstatcache( true, $path );
			if ( ! is_file( $path ) || ! is_readable( $path ) || ! is_writable( $path ) ) return 'PHP no puede escribir en ' . $name;
			return '';
		}

		private static function file_mods_allowed() {
			if ( function_exists( 'wp_is_file_mod_allowed' ) ) return (bool) wp_is_file_mod_allowed( 'digitalisimo_cache_salt' );
			return ! ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );
		}

		/**
		 * Posiciones posibles en wp-config.php, en orden: inicio de la línea de «That's all, stop editing» si está antes del
		 * require de wp-settings.php (la constante tiene que existir antes de que cargue la caché) y la del require.
		 */
		private static function insertion_points( $source ) {
			$req  = preg_match( '/^[^\n]*\brequire(?:_once)?\s*\(?\s*ABSPATH\s*\.\s*[\'"]wp-settings\.php[\'"][^\n]*$/m', $source, $m, PREG_OFFSET_CAPTURE ) ? (int) $m[0][1] : null;
			$stop = preg_match( "/^[^\\n]*That's all, stop editing[^\\n]*$/mi", $source, $n, PREG_OFFSET_CAPTURE ) ? (int) $n[0][1] : null;
			$out  = array();
			if ( null !== $stop && ( null === $req || $stop < $req ) ) $out[] = $stop;
			if ( null !== $req ) $out[] = $req;
			return $out;
		}

		/**
		 * ¿Se ejecuta siempre un código puesto en $at? Fuera de llaves y de la sintaxis alternativa (if: … endif;), entre
		 * dos sentencias (no detrás de un `if (…)` sin llaves) y sin un return, exit o __halt_compiler antes.
		 */
		private static function top_level( $source, $at ) {
			try {
				$tokens = token_get_all( $source );
			} catch ( \Throwable $e ) {
				return false;
			}
			$pos   = 0;
			$depth = 0;
			$prev  = null;
			$alt   = array( 'T_ENDIF', 'T_ENDWHILE', 'T_ENDFOR', 'T_ENDFOREACH', 'T_ENDSWITCH', 'T_ENDDECLARE' );
			foreach ( $tokens as $token ) {
				$id = is_array( $token ) ? $token[0] : $token;
				if ( is_int( $id ) && in_array( token_name( $id ), $alt, true ) ) return false;
			}
			foreach ( $tokens as $token ) {
				$id   = is_array( $token ) ? $token[0] : $token;
				$text = is_array( $token ) ? $token[1] : $token;
				if ( $pos >= $at ) break;
				if ( $pos + strlen( $text ) > $at ) {
					if ( T_WHITESPACE !== $id ) return false; // Dentro de un comentario, una cadena o un heredoc.
					break;
				}
				if ( '{' === $id || T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id ) $depth++;
				if ( '}' === $id ) $depth--;
				if ( 0 === $depth && in_array( $id, array( T_RETURN, T_EXIT, T_HALT_COMPILER ), true ) ) return false;
				if ( ! in_array( $id, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) $prev = $id;
				$pos += strlen( $text );
			}
			return 0 === $depth && in_array( $prev, array( ';', '}', T_OPEN_TAG ), true );
		}

		/** En object-cache.php: tras la etiqueta de apertura (o tras su declare(strict_types=1);). array( posición, ¿hace falta salto? ). */
		private static function dropin_point( $source ) {
			try {
				$tokens = token_get_all( $source );
			} catch ( \Throwable $e ) {
				return null;
			}
			if ( ! isset( $tokens[0] ) || ! is_array( $tokens[0] ) || T_OPEN_TAG !== $tokens[0][0] ) return null;
			$pos  = strlen( $tokens[0][1] );
			$at   = array( $pos, "\n" !== substr( $tokens[0][1], -1 ) );
			$seen = false;
			for ( $i = 1, $n = count( $tokens ); $i < $n; $i++ ) {
				$id   = is_array( $tokens[ $i ] ) ? $tokens[ $i ][0] : $tokens[ $i ];
				$text = is_array( $tokens[ $i ] ) ? $tokens[ $i ][1] : $tokens[ $i ];
				$pos += strlen( $text );
				if ( in_array( $id, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) continue;
				if ( ! $seen && T_DECLARE !== $id ) return T_NAMESPACE === $id ? null : $at;
				$seen = true;
				if ( ';' === $id ) return array( $pos, true );
			}
			return $at;
		}

		/** ¿PHP válido y con exactamente $added apariciones más de WP_CACHE_KEY_SALT como código (no en comentarios)? */
		private static function sound( $candidate, $original, $added ) {
			try {
				token_get_all( $candidate, defined( 'TOKEN_PARSE' ) ? TOKEN_PARSE : 0 );
			} catch ( \Throwable $e ) {
				return false;
			}
			$count = function ( $source ) { return count( array_keys( self::code_names( $source ), 'WP_CACHE_KEY_SALT', true ) ); };
			return $count( $candidate ) - $count( $original ) === (int) $added && 1 === substr_count( $candidate, self::MARK );
		}

		/** Nombres (cadenas y constantes) que aparecen como código, no en comentarios. */
		private static function code_names( $source ) {
			$names = array();
			try {
				$tokens = token_get_all( $source );
			} catch ( \Throwable $e ) {
				return array( 'WP_CACHE_KEY_SALT' ); // Sin poder leerlo, no se toca.
			}
			foreach ( $tokens as $token ) {
				if ( is_array( $token ) && in_array( $token[0], array( T_STRING, T_CONSTANT_ENCAPSED_STRING ), true ) ) $names[] = trim( $token[1], '\'"' );
			}
			return $names;
		}

		/** Copia con fecha en el almacén privado de Backups (o junto al archivo), 0600. Devuelve la ruta o ''. */
		private static function backup( $path, $contents, $label = 'antes-de-la-sal' ) {
			$dir = '';
			if ( class_exists( '\\Digitalisimo_Backups', false ) && is_callable( array( '\\Digitalisimo_Backups', 'storage_directory' ) ) ) {
				try {
					$dir = (string) \Digitalisimo_Backups::storage_directory();
				} catch ( \Throwable $e ) {
					$dir = '';
				}
			}
			$dir = (string) apply_filters( 'digitalisimo_cache_salt_backup_dir', $dir );
			if ( '' === $dir || ! is_dir( $dir ) || ! is_writable( $dir ) ) $dir = dirname( $path ); // Como UpdraftPlus con su wp-config-pre-ud-restore-backup.php.
			$file = rtrim( $dir, '/\\' ) . '/' . basename( $path, '.php' ) . '-' . $label . '-' . gmdate( 'Ymd-His' ) . '-' . substr( sha1( $contents ), 0, 6 ) . '.php';
			$ok   = false !== @file_put_contents( $file, $contents, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
			@chmod( $file, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
			$ok = $ok && (bool) apply_filters( 'digitalisimo_cache_salt_backup_ok', hash_equals( sha1( $contents ), (string) @sha1_file( $file ) ), $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( $ok && 'antes-de-mover-la-cache' === $label ) self::prune( $dir, basename( $path, '.php' ) . '-' . $label . '-', $file );
			if ( $ok ) return $file;
			if ( file_exists( $file ) ) @unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- una copia a medias (con credenciales) no se queda.
			return '';
		}

		/** Deja sólo las LATE_COPIES copias más recientes que empiezan por $prefix en $dir (siempre la recién hecha). */
		private static function prune( $dir, $prefix, $keep ) {
			$files = array();
			foreach ( (array) glob( rtrim( $dir, '/\\' ) . '/' . $prefix . '*.php' ) as $one ) {
				if ( $one !== $keep && is_file( $one ) ) $files[ $one ] = (int) @filemtime( $one ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
			uksort( $files, function ( $a, $b ) use ( $files ) { return $files[ $b ] <=> $files[ $a ] ?: strcmp( $b, $a ); } );
			foreach ( array_slice( array_keys( $files ), self::LATE_COPIES - 1 ) as $old ) @unlink( $old ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		/**
		 * Cambia $path de $original a $expected. 'ok', 'changed' (otro proceso lo cambió desde que se leyó: no se escribe) o
		 * 'error'. Temporal y rename si el temporal sale con el mismo dueño, grupo y permisos (si no, el rename le cambiaría
		 * el dueño); si no, en su sitio: sin vaciarlo, sólo desde el primer byte distinto.
		 */
		private static function put( $path, $original, $expected ) {
			clearstatcache( true, $path );
			$perms = (int) @fileperms( $path ) & 0777; // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$dir   = dirname( $path );
			// Con extensión .php: si PHP muriera antes del rename, el servidor web no lo sirve como texto.
			$tmp   = $dir . '/.digitalisimo-sal-' . bin2hex( random_bytes( 6 ) ) . '.php';
			if ( is_writable( $dir ) && strlen( $expected ) === @file_put_contents( $tmp, $expected ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
				if ( $perms ) @chmod( $tmp, $perms ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
				clearstatcache( true, $tmp );
				$same = @fileowner( $tmp ) === @fileowner( $path ) && @filegroup( $tmp ) === @filegroup( $path ) && ( (int) @fileperms( $tmp ) & 0777 ) === $perms; // phpcs:ignore WordPress.PHP.NoSilencedErrors
				if ( (bool) apply_filters( 'digitalisimo_cache_salt_same_owner', $same, $path ) ) {
					do_action( 'digitalisimo_cache_salt_before_write', $path );
					clearstatcache( true, $path );
					if ( ! hash_equals( sha1( $original ), (string) @sha1_file( $path ) ) ) { @unlink( $tmp ); return 'changed'; } // phpcs:ignore WordPress.PHP.NoSilencedErrors
					if ( @rename( $tmp, $path ) ) { self::nudge( $path ); return 'ok'; } // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
				}
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
			$handle = @fopen( $path, 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
			if ( ! $handle ) return 'error';
			if ( ! flock( $handle, LOCK_EX ) ) { fclose( $handle ); return 'error'; }
			do_action( 'digitalisimo_cache_salt_before_write', $path );
			rewind( $handle );
			if ( stream_get_contents( $handle ) !== $original ) { flock( $handle, LOCK_UN ); fclose( $handle ); return 'changed'; }
			$from = strspn( $original ^ $expected, "\0" );
			$tail = (string) substr( $expected, $from );
			$ok   = 0 === fseek( $handle, $from ) && strlen( $tail ) === fwrite( $handle, $tail ) && ( strlen( $expected ) >= strlen( $original ) || ftruncate( $handle, strlen( $expected ) ) ) && fflush( $handle );
			flock( $handle, LOCK_UN );
			fclose( $handle );
			self::nudge( $path );
			return $ok ? 'ok' : 'error';
		}

		/** Repone $original sólo si el archivo ya no es el original. */
		private static function restore( $path, $original ) {
			clearstatcache( true, $path );
			if ( hash_equals( sha1( $original ), (string) @sha1_file( $path ) ) ) return true; // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$now = (string) @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
			self::put( $path, $now, $original );
			clearstatcache( true, $path );
			return hash_equals( sha1( $original ), (string) @sha1_file( $path ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		/** Que PHP lea la versión nueva del archivo (opcache), también si la escribió otro proceso (WP-CLI). */
		private static function nudge( $path ) {
			if ( '' === (string) $path ) return;
			clearstatcache( true, $path );
			if ( function_exists( 'opcache_invalidate' ) ) @opcache_invalidate( $path, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		/** ¿Quedó exactamente lo esperado, con el bloque una sola vez, y es PHP válido? */
		private static function valid( $path, $expected ) {
			clearstatcache( true, $path );
			$now = (string) @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
			$ok  = $now === $expected && 1 === substr_count( $now, self::MARK );
			if ( $ok ) {
				try {
					token_get_all( $now, defined( 'TOKEN_PARSE' ) ? TOKEN_PARSE : 0 );
				} catch ( \Throwable $e ) {
					$ok = false;
				}
			}
			return (bool) apply_filters( 'digitalisimo_cache_salt_valid', $ok, $now );
		}

		/* ------------------------------------------------------------------ Comprobación y lecturas directas */

		/** Primera petición con la sal en vigor: ¿cambió de verdad el espacio de claves? */
		private static function probe( array $last ) {
			$salt  = self::current();
			$token = (string) ( $last['probe'] ?? '' );
			$seen  = function_exists( 'wp_cache_get' ) ? wp_cache_get( self::probe_key(), 'default', true ) : false;
			$out   = $last + array( 'file' => '', 'via' => '', 'at' => time() );
			$out['seen']  = $salt;
			$out['probe'] = '';
			$out['salt']  = $salt;
			if ( '' !== $token && is_string( $seen ) && hash_equals( $token, $seen ) ) {
				// El drop-in no separa sus claves con la sal (ni con el prefijo): no hay forma de aislarlo desde aquí.
				if ( function_exists( 'wp_cache_delete' ) ) wp_cache_delete( self::probe_key(), 'default' );
				$out['state']   = 'ignored';
				$out['ignored'] = $salt;
				return self::finish( $out, 'la caché de objetos (' . self::kind() . ') no separa sus claves con WP_CACHE_KEY_SALT ni con WP_REDIS_PREFIX' . ( defined( 'WP_REDIS_CONFIG' ) ? ": agrega 'prefix' => WP_CACHE_KEY_SALT a WP_REDIS_CONFIG (después del bloque de DIGITALÍSIMO)" : '' ) );
			}
			$out['state']   = 'active';
			$out['ignored'] = '';
			if ( in_array( $last['state'] ?? '', array( 'written', 'pending' ), true ) ) $out['done_at'] = time();
			return self::finish( $out, (string) ( $last['message'] ?? '' ) );
		}

		/** ¿Caché externa sin una sal o prefijo ajenos? */
		private static function external_unsalted() {
			return class_exists( 'Digitalisimo_Same_Site', false ) && Digitalisimo_Same_Site::external() && ! self::others();
		}

		/**
		 * Último recurso cuando la caché no se puede aislar: en esta petición, las opciones, entradas, cuentas y demás
		 * grupos de un sitio se leen de la base y no se escriben en la caché compartida (grupos no persistentes, como
		 * los admite todo drop-in), sin vaciar la caché global. Lo que esta petición ya había leído de la caché se olvida.
		 */
		public static function bypass() {
			if ( self::$bypassed ) return true;
			if ( ! class_exists( 'Digitalisimo_Same_Site', false ) || ! Digitalisimo_Same_Site::external() || ! function_exists( 'wp_cache_add_non_persistent_groups' ) ) return false;
			wp_cache_add_non_persistent_groups( array_merge( Digitalisimo_Same_Site::SITE_GROUPS, Digitalisimo_Same_Site::PLUGIN_GROUPS ) );
			Digitalisimo_Same_Site::flush_runtime();
			if ( function_exists( 'wp_cache_delete' ) ) {
				foreach ( array( 'alloptions', 'notoptions', 'home', 'siteurl', 'active_plugins', 'template', 'stylesheet', 'cron' ) as $key ) wp_cache_delete( $key, 'options' );
				$network = function_exists( 'get_current_network_id' ) ? (int) get_current_network_id() : 1;
				foreach ( array( 'notoptions', 'active_sitewide_plugins', 'siteurl' ) as $key ) wp_cache_delete( $network . ':' . $key, 'site-options' );
			}
			return self::$bypassed = true;
		}

		/** ¿Está esta petición leyendo directo de la base? */
		public static function bypassed() {
			return self::$bypassed;
		}

		/* ------------------------------------------------------------------ Constantes de la caché definidas tarde */

		/*
		 * Caso del .lat (2026-12-02): wp-config.php define las constantes de la caché de objetos (WP_REDIS_PREFIX,
		 * WP_REDIS_IGBINARY…) DESPUÉS de `require_once ABSPATH . 'wp-settings.php';`. WordPress arranca la caché sin ellas,
		 * así que lo que corre dentro de wp-settings.php (plugins_loaded, init, wp_loaded) usa un espacio de claves y lo que
		 * corre después (admin.php, auth_redirect, plantillas, REST) otro: Redis Object Cache lee WP_REDIS_PREFIX en cada
		 * clave. WP-CLI, que las define antes, usa el segundo con su serializador. Quedan dos copias de user_meta (la sesión
		 * nueva no se reconoce y pide la contraseña otra vez) y de las opciones.
		 *
		 * Se arregla moviendo sólo esas definiciones a un bloque propio antes de «That's all, stop editing» (o del require),
		 * con la escritura segura de la sal (copia con fecha, escritura atómica, token_get_all, vuelta atrás). Sólo se mueven
		 * sentencias de nivel superior `define( 'X', valor );` o `defined( 'X' ) || define( 'X', valor );` que ocupan sus
		 * propias líneas, con un valor que se puede evaluar antes de WordPress (textos, números, listas, constantes ya
		 * definidas en ese punto, `$table_prefix` y unas pocas funciones de PHP sin efectos). Lo demás (condiciones,
		 * funciones, variables, includes, otra forma) no se toca: se avisa en el escritorio con lo que hay que hacer.
		 *
		 * Orden, en una carga del escritorio de quien gestiona el sitio (en una red, la red):
		 *  1. init (aún sin las constantes): lo de este sitio en ese espacio se invalida clave por clave (puede ser el de
		 *     otros sitios sin prefijo: nada por grupo ni vaciados), por tramos y una sola vez;
		 *  2. admin_init (ya con ellas): lo de este sitio en su espacio, se mueve el bloque y se invalida otra vez;
		 *  3. la primera carga del escritorio o del cron con el bloque ya en vigor desde el arranque invalida una vez más (lo
		 *     que escribieron peticiones que seguían con el archivo anterior).
		 * Con el espacio sin prefijo propio, la invalidación es siempre clave por clave; con prefijo propio, la de siempre.
		 */

		/** Constantes vigiladas definidas en este momento. */
		private static function watched() {
			return array_values( array_filter( self::LATE_WATCH, 'defined' ) );
		}

		/** ¿Es una constante de la caché de objetos? (las de Redis Object Cache y Object Cache Pro, la sal y la de W3TC) */
		public static function cache_constant( $name ) {
			return in_array( (string) $name, array( 'WP_CACHE_KEY_SALT', 'W3TC_INSTANCE_ID' ), true ) || 1 === preg_match( '/^WP_REDIS_[A-Z0-9_]+$/', (string) $name );
		}

		/** ¿Se mueve sola? (espacio de claves y formato; la conexión, no). */
		public static function late_movable( $name ) {
			return in_array( (string) $name, self::LATE_MOVE, true );
		}

		/** Lectura de wp-config.php (una vez por petición, salvo $fresh), sin las que ya estaban definidas al arrancar. */
		public static function late_scan( $fresh = false ) {
			if ( null !== self::$scan && ! $fresh ) return self::$scan;
			$path   = self::real( self::config_path() );
			$source = '' !== $path ? (string) @file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
			return self::$scan = array( 'file' => $path, 'source' => $source ) + self::late_analyze( $source, self::$late_skip );
		}

		/**
		 * Constantes del espacio de claves que wp-config.php define tarde y que esta petición todavía no tiene: mientras sigan
		 * así, lo que se escriba ahora en la caché de objetos va a otro espacio que lo que se lea después de wp-config.php.
		 */
		public static function split() {
			if ( ! class_exists( 'Digitalisimo_Same_Site', false ) || ! Digitalisimo_Same_Site::external() ) return array();
			return array_values( array_filter( self::late_scan()['names'], function ( $name ) { return ! defined( $name ); } ) );
		}

		/** Tokens con su posición. */
		private static function tokens( $source ) {
			try {
				$raw = token_get_all( (string) $source );
			} catch ( \Throwable $e ) {
				return null;
			}
			$out = array();
			$pos = 0;
			foreach ( $raw as $token ) {
				$id    = is_array( $token ) ? $token[0] : $token;
				$text  = is_array( $token ) ? $token[1] : $token;
				$out[] = array( $id, $text, $pos );
				$pos  += strlen( $text );
			}
			return $out;
		}

		/**
		 * Constantes definidas con define( 'X', … ) en $source: en cualquier lugar o, con $sure, sólo las que se definen
		 * siempre (sentencias de nivel superior, también `defined( 'X' ) || define( 'X', … )`).
		 */
		private static function defines_in( $source, $sure = false ) {
			$names = array();
			$t     = self::tokens( $source );
			if ( null === $t ) return $names;
			$skip  = array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );
			$depth = 0;
			foreach ( $t as $i => $token ) {
				if ( '}' === $token[0] ) $depth--;
				if ( '{' === $token[0] || T_CURLY_OPEN === $token[0] || T_DOLLAR_OPEN_CURLY_BRACES === $token[0] ) $depth++;
				if ( T_STRING !== $token[0] || 'define' !== strtolower( $token[1] ) ) continue;
				for ( $j = $i + 1, $n = count( $t ); $j < $n && in_array( $t[ $j ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, '(' ), true ); $j++ );
				if ( ! isset( $t[ $j ] ) || T_CONSTANT_ENCAPSED_STRING !== $t[ $j ][0] ) continue;
				if ( $sure ) {
					if ( 0 !== $depth ) continue;
					for ( $p = $i - 1; $p >= 0 && in_array( $t[ $p ][0], $skip, true ); $p-- );
					if ( $p >= 0 && in_array( $t[ $p ][0], array( T_BOOLEAN_OR, T_LOGICAL_OR ), true ) ) {
						// `defined( 'X' ) || define( 'X', … )`: después, X existe siempre.
						for ( $p--; $p >= 0 && ( in_array( $t[ $p ][0], $skip, true ) || in_array( $t[ $p ][0], array( ')', '(', T_CONSTANT_ENCAPSED_STRING ), true ) ); $p-- );
						if ( $p < 0 || T_STRING !== $t[ $p ][0] || 'defined' !== strtolower( $t[ $p ][1] ) ) continue;
						for ( $p--; $p >= 0 && in_array( $t[ $p ][0], $skip, true ); $p-- );
					}
					if ( $p >= 0 && ! in_array( $t[ $p ][0], array( ';', '}', T_OPEN_TAG ), true ) ) continue;
				}
				$names[] = substr( $t[ $j ][1], 1, -1 );
			}
			return $names;
		}

		/**
		 * Constantes de la caché definidas después del require de wp-settings.php (sin las de $known, ya definidas al arrancar).
		 * Devuelve `names` (las tardías que se mueven solas: espacio de claves y formato), `warn` (las tardías de la
		 * conexión: sólo aviso), `why` ('' si se pueden mover todas las de `names`), `ranges` (líneas que se mueven, en
		 * orden), `consts` y `vars` (lo que usan sus valores) y `require_at` (dónde empieza el require).
		 */
		public static function late_analyze( $source, array $known = array() ) {
			$out = array( 'names' => array(), 'warn' => array(), 'why' => '', 'ranges' => array(), 'consts' => array(), 'vars' => array(), 'require_at' => -1 );
			$t   = '' !== (string) $source ? self::tokens( $source ) : null;
			if ( ! $t ) return $out;
			$n    = count( $t );
			$skip = array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );
			$next = function ( $i ) use ( $t, $n, $skip ) { for ( $i++; $i < $n; $i++ ) if ( ! in_array( $t[ $i ][0], $skip, true ) ) return $i; return -1; };
			$prev = function ( $i ) use ( $t, $skip ) { for ( $i--; $i >= 0; $i-- ) if ( ! in_array( $t[ $i ][0], $skip, true ) ) return $i; return -1; };
			$depth = array();
			$d     = 0;
			$alt   = false;
			foreach ( $t as $i => $token ) {
				if ( '}' === $token[0] ) $d--;
				$depth[ $i ] = $d;
				if ( '{' === $token[0] || T_CURLY_OPEN === $token[0] || T_DOLLAR_OPEN_CURLY_BRACES === $token[0] ) $d++;
				if ( is_int( $token[0] ) && in_array( token_name( $token[0] ), array( 'T_ENDIF', 'T_ENDWHILE', 'T_ENDFOR', 'T_ENDFOREACH', 'T_ENDSWITCH', 'T_ENDDECLARE' ), true ) ) $alt = true;
			}
			// El require de wp-settings.php de nivel superior y el final de su sentencia.
			$end = -1;
			for ( $i = 0; $i < $n && $end < 0; $i++ ) {
				if ( ! in_array( $t[ $i ][0], array( T_REQUIRE, T_REQUIRE_ONCE, T_INCLUDE, T_INCLUDE_ONCE ), true ) || 0 !== $depth[ $i ] ) continue;
				$settings = false;
				for ( $j = $i + 1; $j < $n && ';' !== $t[ $j ][0] && T_CLOSE_TAG !== $t[ $j ][0]; $j++ ) {
					if ( T_CONSTANT_ENCAPSED_STRING === $t[ $j ][0] && false !== strpos( $t[ $j ][1], 'wp-settings.php' ) ) $settings = true;
				}
				if ( $settings && $j < $n ) {
					$end               = $j;
					$out['require_at'] = $t[ $i ][2];
				}
			}
			if ( $end < 0 ) return $out;
			$before = self::defines_in( substr( $source, 0, $t[ $end ][2] ) );
			$why    = array();
			for ( $i = $end + 1; $i < $n; $i++ ) {
				if ( T_CONST === $t[ $i ][0] && ( $k = $next( $i ) ) > 0 && T_STRING === $t[ $k ][0] && self::cache_constant( $t[ $k ][1] ) && ! in_array( $t[ $k ][1], $before, true ) && ! in_array( $t[ $k ][1], $known, true ) ) {
					if ( ! self::late_movable( $t[ $k ][1] ) ) { $out['warn'][] = $t[ $k ][1]; continue; }
					$out['names'][] = $t[ $k ][1];
					$why[]          = $t[ $k ][1] . ' se declara con const (una forma que no se mueve sola)';
					continue;
				}
				if ( T_STRING !== $t[ $i ][0] || 'define' !== strtolower( $t[ $i ][1] ) ) continue;
				$open = $next( $i );
				$name = $open > 0 && '(' === $t[ $open ][0] ? $next( $open ) : -1;
				if ( $name < 0 || T_CONSTANT_ENCAPSED_STRING !== $t[ $name ][0] ) continue;
				$const = substr( $t[ $name ][1], 1, -1 );
				// Antes ya definida (en el archivo o al arrancar): la tardía no cuenta.
				if ( ! self::cache_constant( $const ) || in_array( $const, $before, true ) || in_array( $const, $known, true ) ) continue;
				if ( ! self::late_movable( $const ) ) { $out['warn'][] = $const; continue; }
				$out['names'][] = $const;
				// Inicio de la sentencia: `define(` o `defined( 'X' ) || define(`.
				$start = $i;
				$p     = $prev( $i );
				if ( $p >= 0 && in_array( $t[ $p ][0], array( T_BOOLEAN_OR, T_LOGICAL_OR ), true ) ) {
					$a = $prev( $p );
					$b = $a >= 0 ? $prev( $a ) : -1;
					$c = $b >= 0 ? $prev( $b ) : -1;
					$e = $c >= 0 ? $prev( $c ) : -1;
					if ( $e < 0 || ')' !== $t[ $a ][0] || T_CONSTANT_ENCAPSED_STRING !== $t[ $b ][0] || substr( $t[ $b ][1], 1, -1 ) !== $const || '(' !== $t[ $c ][0] || T_STRING !== $t[ $e ][0] || 'defined' !== strtolower( $t[ $e ][1] ) ) {
						$why[] = 'la definición de ' . $const . ' depende de una condición';
						continue;
					}
					$start = $e;
					$p     = $prev( $e );
				}
				if ( $alt || 0 !== $depth[ $i ] || ( $p >= 0 && ! in_array( $t[ $p ][0], array( ';', '}', T_OPEN_TAG ), true ) ) ) {
					$why[] = 'la definición de ' . $const . ' está dentro de una condición, una función o un bloque';
					continue;
				}
				// Valor: de la coma a su paréntesis de cierre; después, el punto y coma.
				$level = 0;
				$close = -1;
				$comma = -1;
				$bad   = '';
				for ( $j = $open; $j < $n; $j++ ) {
					$id = $t[ $j ][0];
					if ( '(' === $id ) $level++;
					if ( ')' === $id && 0 === --$level ) { $close = $j; break; }
					if ( ',' === $id && 1 === $level && $comma < 0 ) { $comma = $j; continue; }
					if ( $comma < 0 || $j === $open ) continue;
					$bad = '' !== $bad ? $bad : self::late_value_token( $t, $j, $next, $out );
				}
				$semi = $close > 0 ? $next( $close ) : -1;
				if ( $comma < 0 || $close < 0 || $semi < 0 || ';' !== $t[ $semi ][0] ) {
					$why[] = 'la definición de ' . $const . ' no tiene una forma prevista';
					continue;
				}
				if ( '' !== $bad ) {
					$why[] = 'el valor de ' . $const . ' usa ' . $bad . ', que no existe antes de que arranque WordPress o puede cambiar al moverlo';
					continue;
				}
				// Líneas propias: nada más que espacios antes y, después, a lo sumo un comentario de una línea.
				$from = $t[ $start ][2];
				$line = strrpos( substr( $source, 0, $from ), "\n" );
				$line = false === $line ? 0 : $line + 1;
				$to   = $t[ $semi ][2] + 1;
				$eol  = strpos( $source, "\n", $to );
				$rest = false === $eol ? substr( $source, $to ) : substr( $source, $to, $eol - $to );
				$rest = rtrim( $rest, "\r" );
				if ( '' !== trim( substr( $source, $line, $from - $line ) ) || ( '' !== trim( $rest ) && ( false !== strpos( $rest, '?>' ) || ! preg_match( '~^\s*(//[^\n]*|#(?!\[)[^\n]*|/\*(?:(?!\*/).)*\*/\s*)$~', $rest ) ) ) ) {
					$why[] = 'la definición de ' . $const . ' comparte la línea con otro código';
					continue;
				}
				$out['ranges'][] = array( $line, false === $eol ? strlen( $source ) : $eol + 1 );
			}
			$out['names']  = array_values( array_unique( $out['names'] ) );
			$out['warn']   = array_values( array_diff( array_unique( $out['warn'] ), $out['names'] ) );
			$out['consts'] = array_values( array_unique( $out['consts'] ) );
			$out['vars']   = array_values( array_unique( $out['vars'] ) );
			$out['why']    = implode( '; ', array_unique( $why ) );
			return $out;
		}

		/** ¿Puede ir este token en un valor movido? '' si sí; si no, qué usa. Anota constantes y variables. */
		private static function late_value_token( array $t, $j, callable $next, array &$out ) {
			$id   = $t[ $j ][0];
			$text = $t[ $j ][1];
			if ( in_array( $id, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER, T_ARRAY, T_DOUBLE_ARROW, T_DIR, T_FILE, T_INT_CAST, T_BOOL_CAST, T_STRING_CAST, T_COALESCE, T_IS_EQUAL, T_IS_IDENTICAL, T_IS_NOT_EQUAL, T_IS_NOT_IDENTICAL, T_BOOLEAN_AND, T_BOOLEAN_OR ), true ) ) return '';
			if ( in_array( $id, array( '(', ')', '[', ']', ',', '.', '-', '+', '*', '/', '?', ':', '!' ), true ) ) return '';
			if ( T_VARIABLE === $id ) {
				if ( '$table_prefix' !== $text ) return $text;
				$out['vars'][] = $text;
				return '';
			}
			if ( T_DOUBLE_COLON === $id ) return '';
			if ( T_STRING === $id ) {
				$k = $next( $j );
				if ( $k > 0 && '(' === $t[ $k ][0] ) return in_array( strtolower( $text ), self::LATE_FUNCS, true ) ? '' : $text . '()';
				// Constante de una extensión (Redis::SERIALIZER_IGBINARY): sólo de Redis, RedisCluster o Memcached, ya cargada.
				if ( $k > 0 && T_DOUBLE_COLON === $t[ $k ][0] ) {
					$c = $next( $k );
					$ok = in_array( $text, array( 'Redis', 'RedisCluster', 'Memcached' ), true ) && class_exists( $text, false ) && $c > 0 && T_STRING === $t[ $c ][0] && defined( $text . '::' . $t[ $c ][1] );
					return $ok ? '' : $text . '::';
				}
				for ( $p = $j - 1; $p >= 0 && in_array( $t[ $p ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ); $p-- );
				if ( $p >= 0 && T_DOUBLE_COLON === $t[ $p ][0] ) return ''; // El nombre de la constante de clase (comprobada arriba).
				if ( in_array( strtolower( $text ), array( 'true', 'false', 'null' ), true ) ) return '';
				$out['consts'][] = $text;
				return '';
			}
			return trim( $text );
		}

		/**
		 * ¿Existe en $prefix (el código que va antes del punto) todo lo que usan los valores movidos? Justo antes del require
		 * ($sure falso) basta con que se definan antes, como en su sitio original (justo después); más arriba, tienen que
		 * definirse siempre: una definición dentro de una condición podría faltar ahí y no después.
		 */
		private static function late_resolvable( $prefix, array $scan, $sure = true ) {
			$user    = (array) ( get_defined_constants( true )['user'] ?? array() );
			$defined = self::defines_in( $prefix, $sure );
			foreach ( $scan['consts'] as $const ) {
				if ( defined( $const ) && ! array_key_exists( $const, $user ) ) continue; // De PHP (PHP_EOL, E_ALL…).
				if ( in_array( $const, $defined, true ) || in_array( $const, $scan['names'], true ) ) continue;
				return false;
			}
			foreach ( $scan['vars'] as $var ) {
				if ( ! preg_match( '/^\s*' . preg_quote( $var, '/' ) . '\s*=/m', $prefix ) ) return false;
			}
			return true;
		}

		/** wp-config.php con las líneas tardías movidas al bloque ('' y $why si no hay un sitio seguro). */
		private static function late_compose( $source, array $scan, &$why ) {
			$eol   = false !== strpos( $source, "\r\n" ) ? "\r\n" : "\n";
			$moved = '';
			foreach ( $scan['ranges'] as $range ) {
				$line   = substr( $source, $range[0], $range[1] - $range[0] );
				$moved .= "\n" === substr( $line, -1 ) ? $line : $line . $eol;
			}
			$rest = $source;
			foreach ( array_reverse( $scan['ranges'] ) as $range ) $rest = substr_replace( $rest, '', $range[0], $range[1] - $range[0] );
			$mark = strpos( $rest, self::LATE_MARK );
			if ( false !== $mark ) {
				// Ya hay un bloque nuestro: las nuevas van al final de él.
				$end = strpos( $rest, self::LATE_END, $mark );
				if ( false === $end ) { $why = 'el bloque de DIGITALÍSIMO con las constantes de la caché está incompleto'; return ''; }
				$line   = strrpos( substr( $rest, 0, $end ), "\n" );
				$points = array( false === $line ? 0 : $line + 1 );
			} else {
				$points = self::insertion_points( $rest );
			}
			// Ningún punto por encima de un include o require (que podría definir lo mismo antes de las nuestras): el orden
			// respecto de ellos no cambia.
			$includes = array();
			foreach ( (array) self::tokens( $rest ) as $token ) {
				if ( in_array( $token[0], array( T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE ), true ) && $token[2] < (int) $scan['require_at'] ) $includes[] = $token[2];
			}
			$points = array_values( array_filter( $points, function ( $at ) use ( $includes ) {
				foreach ( $includes as $inc ) if ( $inc >= $at ) return false;
				return true;
			} ) );
			// Justo antes del require de wp-settings.php (la última de insertion_points(), si lo encontró).
			$require = false === $mark && preg_match( '/^[^\n]*\brequire(?:_once)?\s*\(?\s*ABSPATH\s*\.\s*[\'"]wp-settings\.php[\'"][^\n]*$/m', $rest, $r, PREG_OFFSET_CAPTURE ) ? (int) $r[0][1] : null;
			foreach ( $points as $at ) {
				if ( ! self::top_level( $rest, $at ) || ! self::late_resolvable( substr( $rest, 0, $at ), $scan, $at !== $require ) ) continue;
				$block     = false !== $mark ? $moved : self::LATE_MARK . $eol . $moved . self::LATE_END . $eol . $eol;
				$candidate = substr_replace( $rest, $block, $at, 0 );
				if ( self::late_sound( $candidate, $source ) ) return $candidate;
			}
			$why = 'no se encontró en wp-config.php un sitio seguro para ellas (antes de «That\'s all, stop editing» o del require de wp-settings.php, como código de nivel superior y después de lo que usan sus valores)';
			return '';
		}

		/** ¿PHP válido, el mismo código (sólo movido), sin constantes tardías y con un solo bloque? */
		private static function late_sound( $candidate, $original ) {
			try {
				token_get_all( $candidate, defined( 'TOKEN_PARSE' ) ? TOKEN_PARSE : 0 );
			} catch ( \Throwable $e ) {
				return false;
			}
			$code = function ( $source ) {
				$list = array();
				foreach ( (array) self::tokens( $source ) as $token ) {
					if ( ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) $list[] = $token[0] . '|' . $token[1];
				}
				sort( $list );
				return $list;
			};
			$again = self::late_analyze( $candidate, self::$late_skip );
			return $code( $candidate ) === $code( $original ) && ! $again['names'] && '' === $again['why'] && 1 === substr_count( $candidate, self::LATE_MARK ) && 1 === substr_count( $candidate, self::LATE_END );
		}

		/**
		 * ¿Petición donde se mira? Caché externa y el escritorio (nunca AJAX) o el cron (sólo para terminar). Se apaga con
		 * DIGITALISIMO_CACHE_LATE_DISABLE (wp-config.php) o con el filtro `digitalisimo_cache_late_enabled`.
		 */
		private static function late_context() {
			if ( defined( 'DIGITALISIMO_CACHE_LATE_DISABLE' ) && DIGITALISIMO_CACHE_LATE_DISABLE ) return false;
			if ( ! (bool) apply_filters( 'digitalisimo_cache_late_enabled', true ) ) return false;
			if ( ! class_exists( 'Digitalisimo_Same_Site', false ) || ! Digitalisimo_Same_Site::external() ) return false;
			if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) return false;
			if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) return true;
			return function_exists( 'is_admin' ) && is_admin();
		}

		/**
		 * ¿Puede actuar? El cron, o quien gestiona el sitio (en una red, la red). Se pregunta sólo cuando hay algo que hacer:
		 * en init 0 saber el usuario antes de tiempo podría adelantarse a un plugin que lo decide después.
		 */
		private static function late_allowed() {
			if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) return true;
			return current_user_can( is_multisite() ? 'manage_network' : 'manage_options' );
		}

		/** Firma de wp-config.php (para no repetir un intento ni una lectura mientras siga igual). */
		private static function late_sig( $path ) {
			if ( '' === (string) $path || ! file_exists( $path ) ) return 'none';
			clearstatcache( true, $path );
			return $path . '|' . (int) @filesize( $path ) . '|' . (int) @filemtime( $path ) . '|' . ( is_writable( $path ) ? 'w' : 'r' ) . '|' . ( self::file_mods_allowed() ? 'm' : '-' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		private static function late_budget() {
			return (float) apply_filters( 'digitalisimo_cache_salt_budget', self::BUDGET );
		}

		/**
		 * Invalida lo de este sitio en el espacio de claves en uso. Sin prefijo propio (puede ser el de otros sitios), clave
		 * por clave; con él, la de siempre (por grupo si se puede). Preparar el plan (en una red, recorrer sus sitios) cuenta
		 * dentro del presupuesto. Devuelve array( 'done', 'plan' ).
		 */
		private static function late_invalidate( $plan = null ) {
			$blogs = is_multisite() ? 'all' : null;
			if ( is_array( $plan ) && $plan ) return Digitalisimo_Same_Site::resume_invalidation( $plan, self::late_budget() );
			if ( Digitalisimo_Same_Site::salted() ) return Digitalisimo_Same_Site::invalidate_site( $blogs, null, self::late_budget() );
			return self::late_plan_and_run();
		}

		/** Plan clave por clave de este sitio (o de la red) y su primer tramo, todo dentro del presupuesto. */
		private static function late_plan_and_run() {
			$start = microtime( true );
			Digitalisimo_Same_Site::flush_runtime();
			$plan = Digitalisimo_Same_Site::plan_invalidation( is_multisite() ? 'all' : null, array() );
			return Digitalisimo_Same_Site::resume_invalidation( $plan, max( 0, self::late_budget() - ( microtime( true ) - $start ) ) );
		}

		/**
		 * Guarda el registro si cambió algo y si nadie lo cambió mientras tanto: lo que dejó otra carga ya movido («moved»,
		 * «settling» o «done») no vuelve a un estado de antes.
		 */
		private static function late_save( array $log, array $was ) {
			if ( $log === $was ) return $log;
			$now   = self::late_last();
			$after = array( 'moved', 'settling', 'done' );
			if ( $now !== $was && in_array( (string) ( $now['state'] ?? '' ), $after, true ) && ! in_array( (string) ( $log['state'] ?? '' ), $after, true ) ) return $now;
			self::store( $log, self::LATE_LOG );
			return $log;
		}

		/**
		 * Petición de prueba al propio sitio (la portada, sin cookies ni caché de página): array( ¿responde?, detalle ). El
		 * filtro `digitalisimo_cache_late_check` puede dar el resultado (true o false) en lugar de la petición.
		 */
		private static function late_probe() {
			$forced = apply_filters( 'digitalisimo_cache_late_check', null );
			if ( null !== $forced ) return array( (bool) $forced, 'filtro' );
			if ( ! function_exists( 'wp_remote_get' ) || ! function_exists( 'home_url' ) ) return array( false, 'sin peticiones HTTP' );
			$url = home_url( '/' ) . '?digitalisimo-cache-check=' . bin2hex( random_bytes( 6 ) );
			$r   = wp_remote_get( $url, array( 'timeout' => 20, 'redirection' => 0, 'sslverify' => false, 'cookies' => array(), 'headers' => array( 'Cache-Control' => 'no-cache' ) ) );
			if ( is_wp_error( $r ) ) return array( false, $r->get_error_message() );
			$code = (int) wp_remote_retrieve_response_code( $r );
			return array( $code >= 200 && $code < 500, 'HTTP ' . $code );
		}

		/** Paso 1 (init, aún sin las constantes) y paso 3 (con el bloque ya en vigor). */
		public static function late_start() {
			if ( ! self::late_context() ) return;
			$was   = self::late_last();
			$log   = $was;
			$state = (string) ( $log['state'] ?? '' );
			$cron  = function_exists( 'wp_doing_cron' ) && wp_doing_cron();
			if ( in_array( $state, array( 'moved', 'settling' ), true ) ) {
				$names = (array) ( $log['names'] ?? array() );
				if ( $names && ! array_filter( $names, function ( $name ) { return ! defined( $name ); } ) ) {
					// En vigor desde el arranque: lo que escribieron peticiones que seguían con el archivo anterior.
					if ( ! self::late_allowed() ) return;
					$r = self::late_invalidate( $log['post_plan'] ?? null );
					$log['post_plan'] = empty( $r['done'] ) ? (array) ( $r['plan'] ?? array() ) : array();
					$log['state']     = empty( $r['done'] ) ? 'settling' : 'done';
					if ( 'done' === $log['state'] ) $log['done_at'] = time();
					self::late_save( $log, $was );
					return;
				}
				if ( $cron || ! self::late_scan()['names'] ) return; // El archivo ya está bien: PHP aún usa la copia anterior.
				$log = array(); // Las constantes volvieron a quedar tarde (se repuso el archivo de antes): otra vez.
			}
			if ( $cron ) return;
			$path = self::real( self::config_path() );
			$sig  = self::late_sig( $path );
			// Nada nuevo mientras wp-config.php siga igual (un intento que no se pudo tampoco se repite).
			if ( $log && in_array( (string) ( $log['state'] ?? '' ), array( 'done', 'none', 'stuck', 'manual', 'failed' ), true ) && ( $log['sig'] ?? '' ) === $sig ) return;
			if ( ! self::late_allowed() ) return;
			$scan = self::late_scan();
			// Las que ya existen al arrancar (un archivo incluido antes del require, un mu-plugin, auto_prepend_file) no
			// parten nada: su definición tardía no tiene efecto. Ni se mueven ni cuentan.
			$skip = array_values( array_filter( array_merge( $scan['names'], $scan['warn'] ), 'defined' ) );
			if ( $skip ) {
				self::$late_skip = $skip;
				$scan            = self::late_scan( true );
			}
			$base = array( 'names' => $scan['names'], 'warn' => $scan['warn'], 'skip' => $skip, 'file' => $scan['file'], 'sig' => $sig );
			if ( ! $scan['names'] ) {
				// Nada que mover; con las de la conexión tarde, sólo el aviso. Se guarda igual: no se vuelve a leer el archivo.
				$out = $scan['warn'] ? array( 'state' => 'stuck', 'names' => $scan['warn'], 'warn' => array(), 'why' => self::LATE_CONN, 'kind' => 'conn', 'at' => (int) ( $log['at'] ?? time() ) ) + $base : array( 'state' => 'none' ) + $base + ( 'done' === ( $log['state'] ?? '' ) ? $log : array() );
				self::late_save( $out, $was );
				return;
			}
			if ( '' !== $scan['why'] ) {
				self::late_save( array( 'state' => 'stuck', 'why' => $scan['why'], 'at' => (int) ( $log['at'] ?? time() ) ) + $base, $was );
				return;
			}
			$why = '';
			if ( ! self::file_mods_allowed() ) $why = 'DISALLOW_FILE_MODS prohíbe a los plugins modificar archivos en este sitio';
			if ( '' === $why ) $why = self::unwritable( $scan['file'], 'wp-config.php' );
			if ( '' === $why && '' === self::late_compose( $scan['source'], $scan, $why ) && '' === $why ) $why = 'no se pudo preparar el cambio';
			if ( '' === $why ) {
				// Antes de tocar nada: el sitio tiene que responder a una petición de prueba, para comparar después.
				list( $ok, $detail ) = self::late_probe();
				if ( ! $ok ) $why = 'no se pudo comprobar el sitio con una petición a sí mismo antes del cambio (' . $detail . '), así que no se toca';
			}
			if ( '' !== $why ) {
				self::late_save( array( 'state' => 'manual', 'why' => $why, 'at' => time() ) + $base, $was );
				return;
			}
			$same = 'waiting' === ( $log['state'] ?? '' ) && ( $log['names'] ?? array() ) === $scan['names'];
			if ( ! $same || empty( $log['raw_done'] ) ) {
				// Lo de este sitio en el espacio de claves sin las constantes (una vez por arreglo, por tramos).
				$r   = $same && ! empty( $log['raw_plan'] ) ? Digitalisimo_Same_Site::resume_invalidation( (array) $log['raw_plan'], self::late_budget() ) : self::late_plan_and_run();
				$log = array( 'state' => 'waiting', 'why' => '', 'raw_done' => ! empty( $r['done'] ), 'raw_plan' => empty( $r['done'] ) ? (array) ( $r['plan'] ?? array() ) : array(), 'pre_plan' => $same ? (array) ( $log['pre_plan'] ?? array() ) : array(), 'at' => time() ) + $base;
				$saved = self::late_save( $log, $was );
				if ( $saved !== $log || empty( $r['done'] ) ) return;
			}
			self::$late_go = true;
		}

		/** Paso 2 (admin_init, ya con las constantes): invalidar este espacio, mover el bloque, comprobar e invalidar otra vez. */
		public static function late_finish() {
			if ( ! self::late_context() || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ! self::late_allowed() ) return;
			if ( ! self::$late_go ) {
				self::late_runtime();
				return;
			}
			self::$late_go = false;
			$was  = self::late_last();
			$log  = $was;
			$scan = self::late_scan( true );
			if ( ! $scan['names'] || '' !== $scan['why'] || array_filter( $scan['names'], function ( $name ) { return ! defined( $name ); } ) ) return;
			$pre = self::late_invalidate( $log['pre_plan'] ?? null );
			if ( empty( $pre['done'] ) ) {
				$log['pre_plan'] = (array) ( $pre['plan'] ?? array() );
				self::late_save( $log, $was );
				return;
			}
			$log['pre_plan'] = array();
			$log = self::late_write( $scan, $log );
			if ( 'moved' === $log['state'] ) {
				$post = self::late_invalidate();
				$log['post_plan'] = empty( $post['done'] ) ? (array) ( $post['plan'] ?? array() ) : array();
			}
			self::late_save( $log, $was );
		}

		/** Mueve las líneas al bloque con la escritura segura y comprueba el sitio; si no responde, vuelve el original. */
		private static function late_write( array $scan, array $log ) {
			$path = $scan['file'];
			$log  = array( 'names' => $scan['names'], 'warn' => $scan['warn'], 'file' => $path, 'why' => '', 'at' => time() ) + $log;
			$why  = '';
			if ( ! self::file_mods_allowed() ) $why = 'DISALLOW_FILE_MODS prohíbe a los plugins modificar archivos en este sitio';
			if ( '' === $why ) $why = self::unwritable( $path, 'wp-config.php' );
			$expected = '' === $why ? self::late_compose( $scan['source'], $scan, $why ) : '';
			if ( '' === $expected ) return array( 'state' => 'manual', 'why' => '' !== $why ? $why : 'no se pudo preparar el cambio', 'sig' => self::late_sig( $path ) ) + $log;
			$backup = self::backup( $path, $scan['source'], 'antes-de-mover-la-cache' );
			if ( '' === $backup ) return array( 'state' => 'manual', 'why' => 'no se pudo guardar antes una copia de wp-config.php', 'sig' => self::late_sig( $path ) ) + $log;
			$log['backup'] = $backup;
			$put = self::put( $path, $scan['source'], $expected );
			if ( 'ok' === $put && self::late_valid( $path, $expected ) ) {
				list( $ok, $detail ) = self::late_probe();
				if ( $ok ) {
					self::$scan = null;
					return array( 'state' => 'moved', 'sig' => self::late_sig( $path ) ) + $log;
				}
				$restored = self::restore( $path, $scan['source'] );
				return array( 'state' => 'failed', 'why' => 'el sitio no respondió bien a una petición de prueba con el cambio (' . $detail . ')' . ( $restored ? ': se repuso el original' : ' y no se pudo reponer el original: está en ' . $backup ), 'sig' => self::late_sig( $path ) ) + $log;
			}
			if ( 'changed' === $put ) {
				clearstatcache( true, $path );
				$now = (string) @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
				// Otra carga del escritorio las movió a la vez: lo suyo vale (y el paso 3 sigue igual).
				if ( 1 === substr_count( $now, self::LATE_MARK ) && ! self::late_analyze( $now, self::$late_skip )['names'] ) return array( 'state' => 'moved', 'sig' => self::late_sig( $path ) ) + $log;
				return array( 'state' => 'failed', 'why' => 'wp-config.php cambió mientras se escribía (otro proceso lo editó): no se tocó y se reintenta en la carga siguiente', 'sig' => '' ) + $log;
			}
			$restored = self::restore( $path, $scan['source'] );
			return array( 'state' => 'failed', 'why' => $restored ? 'el cambio de wp-config.php no pasó la comprobación y se repuso el original' : 'el cambio de wp-config.php no pasó la comprobación y no se pudo reponer el original: está en ' . $backup, 'sig' => self::late_sig( $path ) ) + $log;
		}

		/** ¿Quedó exactamente lo esperado, PHP válido y sin constantes tardías? */
		private static function late_valid( $path, $expected ) {
			clearstatcache( true, $path );
			$now = (string) @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
			$ok  = $now === $expected && 1 === substr_count( $now, self::LATE_MARK ) && ! self::late_analyze( $now, self::$late_skip )['names'];
			if ( $ok ) {
				try {
					token_get_all( $now, defined( 'TOKEN_PARSE' ) ? TOKEN_PARSE : 0 );
				} catch ( \Throwable $e ) {
					$ok = false;
				}
			}
			return (bool) apply_filters( 'digitalisimo_cache_salt_valid', $ok, $now );
		}

		/**
		 * Constantes vigiladas que aparecieron después de cargar los plugins sin estar en las líneas tardías de wp-config.php.
		 * Lo visto queda en el registro: mientras sea lo mismo y el archivo no cambie, no se vuelve a leer.
		 */
		private static function late_runtime() {
			if ( null === self::$early ) return;
			$new = array_values( array_diff( self::watched(), self::$early ) );
			if ( ! $new ) return;
			$was = self::late_last();
			$sig = self::late_sig( self::real( self::config_path() ) );
			if ( ( $was['rt'] ?? null ) === $new && ( $was['sig'] ?? '' ) === $sig ) return;
			$scan   = self::late_scan();
			$unseen = array_values( array_diff( $new, $scan['names'], $scan['warn'], self::$late_skip ) );
			$log    = array( 'rt' => $new ) + $was;
			if ( $unseen ) $log = array( 'state' => 'stuck', 'names' => $unseen, 'why' => self::LATE_RUNTIME, 'file' => $scan['file'], 'sig' => $sig, 'at' => time(), 'rt' => $new );
			elseif ( ! isset( $log['sig'] ) ) $log['sig'] = $sig;
			self::late_save( $log, $was );
		}

		public static function late_last() {
			return self::last( self::LATE_LOG );
		}

		/** Estado para el aviso: 'moved' (éxito, durante un día), 'stuck' (no se puede solo: lo que hay que hacer) o ''. */
		public static function late_status() {
			$log   = self::late_last();
			$state = (string) ( $log['state'] ?? '' );
			$names = implode( ', ', array_map( 'strval', (array) ( $log['names'] ?? array() ) ) );
			$warn  = implode( ', ', array_map( 'strval', (array) ( $log['warn'] ?? array() ) ) );
			$file  = basename( (string) ( $log['file'] ?? '' ) );
			$file  = '' !== $file ? $file : 'wp-config.php';
			$where = 'arriba de la línea «/* That\'s all, stop editing! */» de ' . $file . ' (si no está, arriba de require_once ABSPATH . \'wp-settings.php\'), fuera de cualquier condición';
			$conn  = '' !== $warn ? ' Las de la conexión (' . $warn . ') siguen después de require_once ABSPATH . \'wp-settings.php\': la web se conecta sin ellas y WP-CLI con ellas. DIGITALÍSIMO no las mueve solo, para no dejar el sitio sin caché ni conectarlo a otra; si hacen falta, hay que pasarlas ' . $where . ' y después vaciar la caché de objetos de este sitio.' : '';
			if ( in_array( $state, array( 'moved', 'settling', 'done' ), true ) && time() - (int) ( $log['at'] ?? 0 ) < self::SHOW ) {
				return array( 'state' => 'moved', 'names' => $names, 'message' => 'DIGITALÍSIMO movió en ' . $file . ' las constantes de la caché de objetos que separan y guardan sus claves (' . $names . ') antes de que arranque WordPress: estaban después de require_once ABSPATH . \'wp-settings.php\', así que el sitio usaba dos espacios de la caché (uno antes de leerlas y otro después; por eso podía pedir otra vez la contraseña al entrar y WP-CLI podía fallar). Invalidó en los dos espacios las claves conocidas de este sitio (opciones, cuentas, entradas, términos y comentarios), comprobó que el sitio responde y guardó una copia del archivo anterior' . ( '' !== (string) ( $log['backup'] ?? '' ) ? ' (' . basename( (string) $log['backup'] ) . ')' : '' ) . '.' . ( '' === $conn ? ' No hace falta hacer nada.' : $conn ) );
			}
			if ( 'stuck' === $state && 'conn' === ( $log['kind'] ?? '' ) ) {
				return array( 'state' => 'stuck', 'names' => $names, 'message' => 'Las constantes de la conexión con la caché de objetos ' . $names . ' están en ' . $file . ' después de require_once ABSPATH . \'wp-settings.php\': la web se conecta sin ellas y WP-CLI con ellas, así que pueden usar cachés distintas. DIGITALÍSIMO no las mueve solo, para no dejar el sitio sin caché ni conectarlo a otra. Qué hacer: pasarlas ' . $where . ' y después vaciar la caché de objetos de este sitio.' );
			}
			if ( in_array( $state, array( 'stuck', 'manual', 'failed' ), true ) ) {
				return array( 'state' => 'stuck', 'names' => $names, 'message' => 'Las constantes de la caché de objetos ' . $names . ' ' . ( self::LATE_RUNTIME === ( $log['why'] ?? '' ) ? self::LATE_RUNTIME : 'están en ' . $file . ' después de require_once ABSPATH . \'wp-settings.php\'' ) . ': WordPress arranca la caché sin ellas y el sitio usa dos espacios de claves (puede pedir otra vez la contraseña al entrar y WP-CLI puede fallar). DIGITALÍSIMO no pudo moverlas solo' . ( self::LATE_RUNTIME !== ( $log['why'] ?? '' ) && '' !== (string) ( $log['why'] ?? '' ) ? ' (' . (string) $log['why'] . ')' : '' ) . '. Qué hacer: pasar esas definiciones ' . $where . ', y después vaciar la caché de objetos de este sitio.' . $conn );
			}
			return array( 'state' => '', 'names' => $names, 'message' => '' );
		}

		/* ------------------------------------------------------------------ Registro */

		/** Firma de los archivos para no repetir un intento fallido mientras sigan igual. */
		private static function signature() {
			$sig = array();
			foreach ( array( self::config_path(), self::dropin_path() ) as $path ) {
				if ( '' === $path || ! file_exists( $path ) ) { $sig[] = 'none'; continue; }
				clearstatcache( true, $path );
				$sig[] = $path . '|' . ( (int) @fileperms( $path ) ) . '|' . ( (int) @filemtime( $path ) ) . '|' . ( is_writable( $path ) ? 'w' : 'r' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
			return implode( ';', $sig ) . ';' . ( self::file_mods_allowed() ? 'm' : '-' );
		}

		private static function finish( array $out, $why ) {
			$last = self::last();
			foreach ( array( 'seen', 'ignored', 'lost_at', 'rotate_at', 'cleanup', 'probe', 'done_at' ) as $keep ) {
				if ( ! array_key_exists( $keep, $out ) && array_key_exists( $keep, $last ) ) $out[ $keep ] = $last[ $keep ];
			}
			$out['message'] = (string) $why;
			$out['sig']     = self::signature();
			self::$done     = $out;
			self::store( $out );
			return $out;
		}

		/** Último registro, leído de la base (no de la caché: podría ser la de otro sitio). */
		public static function last( $name = self::LOG ) {
			$value = is_multisite() ? Digitalisimo_Same_Site::db_site_value( $name, array() ) : Digitalisimo_Same_Site::db_value( $name, array() );
			return is_array( $value ) ? $value : array();
		}

		/**
		 * Guarda el registro directamente en la base (sin leer y volver a guardar `alloptions`, que con la caché de otro
		 * sitio mezclaría los dos). No toca la caché: el registro sólo se lee de la base, y borrar `notoptions` en una caché
		 * compartida haría que esta petición la volviera a llenar con lo de este sitio, a la vista de los vecinos.
		 */
		private static function store( array $out, $name = self::LOG ) {
			global $wpdb;
			$value = serialize( $out ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- formato de la tabla de opciones.
			if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'query' ) ) return;
			if ( is_multisite() && ! empty( $wpdb->sitemeta ) ) {
				$network = function_exists( 'get_current_network_id' ) ? (int) get_current_network_id() : 1;
				$id      = $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->sitemeta} WHERE meta_key = %s AND site_id = %d LIMIT 1", $name, $network ) );
				if ( null !== $id ) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->sitemeta} SET meta_value = %s WHERE meta_id = %d", $value, (int) $id ) );
				else $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->sitemeta} (site_id, meta_key, meta_value) VALUES (%d, %s, %s)", $network, $name, $value ) );
				return;
			}
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)", $name, $value ) );
		}
	}
}
