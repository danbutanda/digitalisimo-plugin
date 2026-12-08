<?php
namespace Digitalisimo\Tools;
defined( 'ABSPATH' ) || exit;

/**
 * Oculta el acceso al escritorio tras una ruta privada.
 *
 * Con una ruta configurada, `wp-login.php`, `/wp-admin`, `/admin` y `/dashboard`
 * dejan de responder a las visitas sin sesión: el formulario de acceso se sirve
 * únicamente desde la ruta elegida. Con la sesión ya iniciada, `/wp-admin`
 * funciona exactamente igual que siempre.
 *
 * Salida de emergencia: definir `DIGITALISIMO_HIDE_LOGIN_DISABLE` como true en
 * wp-config.php restaura el acceso estándar sin tocar la base de datos.
 */
final class Hide_Login {
	/**
	 * Ruta interna a la que se cambia una petición a wp-login.php para que WordPress responda un 404 real. El monitor
	 * de 404 de DIGITALÍSIMO SEO la descarta (Digitalisimo_Integrations_404_Monitor::HIDDEN_LOGIN_URI): son intentos
	 * contra el acceso original, no enlaces rotos. Igual en SEO y en Tools.
	 */
	const BLOCKED_URI = '/-/-/-/-/-/-/-/-/-/-/';
	private static $booted = false;

	/** Rutas que no pueden usarse porque son las que se quiere ocultar o las reserva WordPress. */
	private static $reserved = array( 'wp-admin', 'wp-login', 'wp-login-php', 'admin', 'dashboard', 'login', 'wp-content', 'wp-includes', 'wp-json', 'wp-signup', 'wp-activate', 'feed', 'robots-txt', 'sitemap', 'wp-sitemap-xml' );

	/** Acciones del formulario de acceso que deben seguir respondiendo sin sesión. */
	/** La petición era para wp-login.php y debe terminar en 404. */
	private static $blocked = false;

	private static $public_actions = array( 'logout', 'rp', 'resetpass', 'postpass', 'lostpassword', 'confirmaction' );

	/** Se engancha al cargar el archivo principal: `plugins_loaded` es demasiado tarde para decidir la ruta. */
	public static function boot() {
		if ( self::$booted ) return;
		self::$booted = true;
		add_action( 'plugins_loaded', array( __CLASS__, 'prepare' ), 1 );
		add_action( 'wp_loaded', array( __CLASS__, 'serve' ), 1 );
	}

	/** Ruta privada activa, o cadena vacía cuando la función está desactivada. */
	public static function slug() {
		if ( defined( 'DIGITALISIMO_HIDE_LOGIN_DISABLE' ) && DIGITALISIMO_HIDE_LOGIN_DISABLE ) return '';
		$value = Site_Options::get( 'login_slug' );
		return is_string( $value ) ? self::sanitize_slug( $value ) : '';
	}

	/** Normaliza la ruta; devuelve cadena vacía si queda vacía o es una ruta reservada. */
	public static function sanitize_slug( $value ) {
		$slug = sanitize_title_with_dashes( remove_accents( (string) $value ) );
		return ( '' === $slug || in_array( $slug, self::$reserved, true ) ) ? '' : $slug;
	}

	/**
	 * Valida el campo del formulario. Vacío desactiva la función; una ruta
	 * inválida u ocupada conserva la anterior. Devuelve array( valor, error ).
	 */
	public static function sanitize_option( $input, $current ) {
		$current = (string) $current;
		if ( '' === trim( (string) $input ) ) return array( '', '' );
		$slug = self::sanitize_slug( $input );
		if ( '' === $slug ) return array( $current, 'La ruta privada de acceso no es válida o está reservada por WordPress. Se conservó la configuración anterior.' );
		if ( $slug !== $current && self::slug_taken( $slug ) ) return array( $current, 'Ya existe contenido publicado en esa ruta. Elige otra para no dejarla inaccesible.' );
		return array( $slug, '' );
	}

	/** Evita chocar con una entrada, página o término que ya use ese slug. */
	private static function slug_taken( $slug ) {
		if ( get_page_by_path( $slug, OBJECT, array( 'post', 'page' ) ) ) return true;
		foreach ( array( 'category', 'post_tag' ) as $taxonomy ) if ( get_term_by( 'slug', $slug, $taxonomy ) ) return true;
		return false;
	}

	/** URL pública del formulario de acceso con la ruta privada aplicada. */
	public static function login_url( $scheme = null ) {
		$slug = self::slug();
		if ( '' === $slug ) return site_url( 'wp-login.php', $scheme );
		$home = home_url( '/', $scheme );
		return get_option( 'permalink_structure' ) ? self::trailing( $home . $slug ) : $home . '?' . $slug;
	}

	/**
	 * Decide, antes de que WordPress resuelva la petición, si la URL pedida es
	 * el acceso oculto o un intento contra la ruta original.
	 */
	public static function prepare() {
		if ( '' === ( $slug = self::slug() ) ) return;
		global $pagenow;

		// WordPress redirige /admin, /dashboard y /login a wp-admin: eso delataría el escritorio.
		remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );

		foreach ( array( 'site_url', 'network_site_url', 'wp_redirect', 'login_url', 'logout_url', 'lostpassword_url', 'register_url' ) as $filter ) {
			add_filter( $filter, array( __CLASS__, 'filter_url' ), 10, 1 );
		}

		$uri  = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		$path = untrailingslashit( (string) wp_parse_url( $uri, PHP_URL_PATH ) );

		if ( ! is_admin() && ( false !== strpos( $uri, 'wp-login.php' ) || $path === untrailingslashit( site_url( 'wp-login', 'relative' ) ) ) ) {
			// La ruta original deja de existir: la petición se convierte en un 404 real.
			$_SERVER['REQUEST_URI'] = self::BLOCKED_URI;
			$pagenow                = 'index.php';
			self::$blocked          = true;
		} elseif ( $path === untrailingslashit( home_url( $slug, 'relative' ) ) || ( ! get_option( 'permalink_structure' ) && isset( $_GET[ $slug ] ) ) ) {
			$pagenow = 'wp-login.php';
		}
	}

	/** Sirve el formulario en la ruta privada y bloquea el escritorio a quien no tiene sesión. */
	public static function serve() {
		if ( '' === self::slug() ) return;
		global $pagenow;

		// wp-login.php sigue ejecutándose después de los plugins: hay que cortar
		// aquí o el formulario se pintaría igual en la ruta original.
		if ( self::$blocked ) self::not_found();

		if ( is_admin() && ! is_user_logged_in() && ! wp_doing_ajax() && ! wp_doing_cron() && 'admin-post.php' !== $pagenow && ! in_array( self::requested_action(), self::$public_actions, true ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}

		if ( 'wp-login.php' !== $pagenow ) return;

		$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
		if ( get_option( 'permalink_structure' ) && $path !== self::trailing( $path ) ) {
			// Una sola URL canónica evita que la barra final genere un 404.
			wp_safe_redirect( self::login_url() . ( empty( $_SERVER['QUERY_STRING'] ) ? '' : '?' . $_SERVER['QUERY_STRING'] ) );
			exit;
		}

		if ( self::front_controller() && self::split() ) {
			// Con la caché partida (constantes de la caché definidas en wp-config.php después de wp-settings.php, el .lat
			// del 2026-12-02), en wp_loaded todavía faltan, y la sesión nueva se guardaba en otro espacio de la caché que el
			// que lee /wp-admin/. Entonces el formulario corre cuando wp-config.php ya terminó, como el wp-login.php
			// original: wp() empieza por do_parse_request, antes de consultar nada y de enviar cabeceras. En los demás
			// sitios, como siempre (aquí, en wp_loaded).
			self::forget_login_user();
			add_filter( 'do_parse_request', array( __CLASS__, 'parse_request' ), -9999, 1 );
			return;
		}
		self::render();
	}

	/** El formulario, en lugar de resolver la petición (wp(), con wp-config.php completo). */
	public static function parse_request( $parse ) {
		if ( 'wp-login.php' !== ( $GLOBALS['pagenow'] ?? '' ) || '' === self::slug() ) return $parse;
		self::render();
		return $parse;
	}

	/** Ejecuta wp-login.php con las variables globales que sus funciones esperan. */
	private static function render() {
		global $error, $interim_login, $action, $user_login;
		require_once ABSPATH . 'wp-login.php';
		exit;
	}

	/** ¿Entró la petición por index.php (wp-blog-header.php llama a wp() al terminar wp-config.php)? */
	private static function front_controller() {
		foreach ( get_included_files() as $file ) {
			if ( 'wp-blog-header.php' === basename( $file ) ) return true;
		}
		return false;
	}

	/** Constantes de la caché que esta petición aún no tiene (Digitalisimo_Cache_Salt::split(); vacío sin esa clase). */
	private static function split() {
		if ( ! class_exists( '\\Digitalisimo_Cache_Salt', false ) || ! method_exists( '\\Digitalisimo_Cache_Salt', 'split' ) ) return array();
		return (array) \Digitalisimo_Cache_Salt::split();
	}

	/**
	 * Con la caché partida, lo que corre dentro de wp-settings.php (init: el usuario de la petición) lee otro espacio de la
	 * caché que el formulario, que corre después. Antes de entrar, pedir una contraseña o poner la nueva (resetpass: la
	 * cuenta sale de la cookie wp-resetpass-*), la cuenta se olvida en este espacio para que la petición siguiente la lea
	 * de la base, con la sesión o la contraseña nuevas; en el otro la olvida WordPress al guardarla. Sólo la cuenta pedida,
	 * nunca la caché entera.
	 */
	private static function forget_login_user() {
		if ( 'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) return;
		$logins = array( $_POST['log'] ?? ( $_POST['user_login'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- sólo decide qué cuenta se olvida en la caché.
		if ( in_array( self::requested_action(), array( 'resetpass', 'rp' ), true ) && defined( 'COOKIEHASH' ) ) {
			$cookie   = $_COOKIE[ 'wp-resetpass-' . COOKIEHASH ] ?? '';
			$logins[] = is_string( $cookie ) && false !== strpos( $cookie, ':' ) ? explode( ':', wp_unslash( $cookie ), 2 )[0] : '';
		}
		global $wpdb;
		$ids = array();
		foreach ( $logins as $login ) {
			if ( ! is_string( $login ) || '' === trim( $login ) ) continue;
			$login = trim( wp_unslash( $login ) );
			$ids   = array_merge( $ids, (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE user_login = %s OR user_email = %s LIMIT 5", sanitize_user( $login ), $login ) ) );
		}
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) return;
		if ( class_exists( '\\Digitalisimo_Same_Site', false ) ) {
			\Digitalisimo_Same_Site::forget_users( $ids );
			return;
		}
		foreach ( $ids as $id ) {
			wp_cache_delete( $id, 'users' );
			wp_cache_delete( $id, 'user_meta' );
		}
	}

	/** Responde con la página 404 del tema, como cualquier URL inexistente. */
	private static function not_found() {
		if ( ! defined( 'WP_USE_THEMES' ) ) define( 'WP_USE_THEMES', true );
		wp();
		status_header( 404 );
		nocache_headers();
		require_once ABSPATH . WPINC . '/template-loader.php';
		exit;
	}

	/** Acción solicitada, ignorando valores no escalares que sólo buscan romper la comparación. */
	private static function requested_action() {
		$action = $_REQUEST['action'] ?? '';
		return is_scalar( $action ) ? (string) $action : '';
	}

	/** Reescribe cualquier URL que apunte a wp-login.php hacia la ruta privada. */
	public static function filter_url( $url ) {
		if ( ! is_string( $url ) || false === strpos( $url, 'wp-login.php' ) || '' === self::slug() ) return $url;
		$target = self::login_url( is_ssl() ? 'https' : null );
		$parts  = explode( '?', $url, 2 );
		if ( ! isset( $parts[1] ) ) return $target;
		parse_str( $parts[1], $args );
		if ( isset( $args['login'] ) ) $args['login'] = rawurlencode( $args['login'] );
		return add_query_arg( $args, $target );
	}

	/**
	 * Respeta la preferencia de barra final del sitio. Antes de que exista $wp_rewrite (el enlace de rescate de Código PHP
	 * pide la URL en plugins_loaded) la deduce de la estructura de enlaces, como WP_Rewrite::init(): sin esto, la dirección
	 * salía sin barra y costaba una redirección más.
	 */
	private static function trailing( $value ) {
		$rewrite = $GLOBALS['wp_rewrite'] ?? null;
		$slash   = $rewrite ? ! empty( $rewrite->use_trailing_slashes ) : '/' === substr( (string) get_option( 'permalink_structure' ), -1 );
		return $slash ? trailingslashit( $value ) : untrailingslashit( $value );
	}
}
