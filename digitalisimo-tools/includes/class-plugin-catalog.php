<?php
namespace Digitalisimo\Tools;
defined( 'ABSPATH' ) || exit;

/** Catálogo instalable sin exponer al administrador al flujo de GitHub. */
final class Plugin_Catalog {
	const ACTION = 'digitalisimo_tools_install_plugin';
	/** «Instalar todos»: instala los plugins que faltan uno por petición (cada paso con su propio tiempo de ejecución) y vuelve al catálogo con el resumen. */
	const INSTALL_ALL = 'digitalisimo_tools_install_all';
	const CACHE = 'digitalisimo_tools_catalog_releases';
	const REPOSITORY = 'danbutanda/digitalisimo-plugin';
	/** Índice de versiones adjunto a cada Release (el ZIP vigente de los nueve plugins): se descarga como un archivo, sin el límite de 60 consultas por hora de la API de GitHub que los plugins Digitalisimo agotan entre todos. */
	const MANIFEST_URL = 'https://github.com/danbutanda/digitalisimo-plugin/releases/latest/download/digitalisimo-plugins.json';
	/** Caché compartida del índice: un solo archivo sirve a todos los plugins que lo lean. */
	const MANIFEST_CACHE = 'digitalisimo_plugins_manifest';
	/** Un fallo de GitHub (índice o API, por separado) detiene dos minutos las consultas de todos los plugins Digitalisimo y del tema. */
	// El catálogo es una acción explícita: no respeta la espera tras un fallo, pero la deja para las lecturas del escritorio.
	const MANIFEST_RETRY = 'digitalisimo_plugins_manifest_retry';
	const API_RETRY      = 'digitalisimo_github_api_retry';
	/** Índice recién descargado (cuatro minutos): la consulta periódica de otro plugin lo reutiliza en vez de bajarlo otra vez. */
	const MANIFEST_FRESH = 'digitalisimo_plugins_manifest_fresh';
	/** Último índice encontrado: si GitHub no responde, el catálogo sigue ofreciendo lo último publicado en lugar de vaciarse. */
	const LAST_KNOWN = 'digitalisimo_tools_catalog_last_known';
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		if ( is_multisite() ) add_action( 'network_admin_menu', array( __CLASS__, 'network_menu' ), 99 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'install' ) );
		add_action( 'admin_post_' . self::INSTALL_ALL, array( __CLASS__, 'install_all' ) );
		// «Buscar actualizaciones» de cualquier plugin Digitalisimo (y la limpieza tras actualizar) borra el índice compartido: el catálogo se rehace entonces con el índice nuevo.
		add_action( 'delete_site_transient_' . self::MANIFEST_CACHE, array( __CLASS__, 'clear' ) );
	}
	/** Vacía la caché propia; el índice compartido lo vacía quien lo descarga de nuevo. */
	public static function clear() { delete_site_transient( self::CACHE ); }
	/** Instalar plugins: `install_plugins` (WordPress la niega con DISALLOW_FILE_MODS y, en una red, a quien no es superadministrador) y, en una red, además `manage_network_plugins`. */
	private static function can_manage() { return current_user_can( 'install_plugins' ) && ( ! is_multisite() || current_user_can( 'manage_network_plugins' ) ); }
	/** El menú Digitalisimo lo crea el primer módulo que lo registra (el núcleo de SEO, las herramientas de Tools…): sólo se añade si aún no existe. */
	private static function ensure_parent( $slug, $capability ) {
		if ( empty( $GLOBALS['admin_page_hooks'][ $slug ] ) ) add_menu_page( 'Digitalisimo', 'Digitalisimo', $capability, $slug, array( __CLASS__, 'page' ), 'dashicons-chart-line', 56 );
	}
	public static function menu() {
		if ( class_exists( 'Digitalisimo_Plugin_Catalog' ) ) return;
		self::ensure_parent( 'digitalisimo', 'manage_options' );
		add_submenu_page( 'digitalisimo', 'Plugins · Digitalisimo', 'Plugins', 'install_plugins', 'digitalisimo-plugins', array( __CLASS__, 'page' ) );
	}
	public static function network_menu() {
		if ( class_exists( 'Digitalisimo_Plugin_Catalog' ) ) return;
		self::ensure_parent( 'digitalisimo-network', 'manage_network_options' );
		add_submenu_page( 'digitalisimo-network', 'Plugins · Digitalisimo', 'Plugins', 'manage_network_plugins', 'digitalisimo-plugins', array( __CLASS__, 'page' ) );
	}
	/** Plugins que se ofrecen para instalar. DIGITALÍSIMO Hosting no está: es privado de DIGITALÍSIMO, se instala a mano y se actualiza con su propio actualizador (sigue en el índice de la Release). */
	private static function catalog() { return array(
		'digitalisimo-seo' => array( 'name' => 'DIGITALÍSIMO SEO', 'file' => 'digitalisimo-seo/digitalisimo-integrations.php', 'description' => 'SEO técnico, schema, contenido y SEO AI.' ),
		'digitalisimo-ia-tools' => array( 'name' => 'DIGITALÍSIMO IA Tools', 'file' => 'digitalisimo.chatbot/digitalisimo-chatbot.php', 'description' => 'Chatbot, proveedores IA, RAG y generación de imágenes.' ),
		'digitalisimo-backups' => array( 'name' => 'DIGITALÍSIMO Backups', 'file' => 'digitalisimo-backups/digitalisimo-backups.php', 'description' => 'Respaldos de sitio y red.' ),
		'digitalisimo-tools' => array( 'name' => 'DIGITALÍSIMO Tools', 'file' => 'digitalisimo-tools/digitalisimo-tools.php', 'description' => 'Herramientas internas, plantillas de red, WebP, ajustes del sitio y código PHP propio.' ),
		'digitalisimo-elements' => array( 'name' => 'DIGITALÍSIMO Elements', 'file' => 'digitalisimo-elements/pro-elements.php', 'description' => 'Constructor visual completo: editor, funciones avanzadas, kits, plantillas y widgets propios.' ),
		'digitalisimo-store' => array( 'name' => 'DIGITALÍSIMO Tienda', 'file' => 'digitalisimo-store/digitalisimo-store.php', 'description' => 'Lo que le falta a la tienda, en módulos que enciendes por separado (todos apagados de fábrica): reglas de pago y envío por monto, código postal, estado y tipo de cliente, y más en cada versión.', 'requires' => 'woocommerce' ),
		'digitalisimo-security' => array( 'name' => 'DIGITALÍSIMO Seguridad', 'file' => 'digitalisimo-security/digitalisimo-security.php', 'description' => 'Protección del sitio con buenos valores de fábrica: hoy, comentarios sin spam (bloqueo automático, ajustes seguros y limpieza con respaldo); después, el acceso y el endurecimiento.' ),
		'digitalisimo-migration' => array( 'name' => 'DIGITALÍSIMO Migración', 'file' => 'digitalisimo-migration/digitalisimo-migration.php', 'description' => 'Migra un sitio o una red a DIGITALÍSIMO con un botón: respalda, instala los plugins DIGITALÍSIMO que reemplazan a los del sitio (Elementor, Element Pack, Rank Math, Yoast, UpdraftPlus…), importa, cambia al tema DIGITALÍSIMO si es seguro y limpia lo reemplazado. Desinstálalo al terminar.' ),
	); }
	/**
	 * ¿Se cumple el requisito de un plugin del catálogo? Hoy sólo existe «woocommerce» (DIGITALÍSIMO Tienda): WooCommerce
	 * activo en este sitio o en toda la red, en su carpeta `woocommerce/` (la que exige «Requires Plugins: woocommerce»).
	 */
	private static function requirement_met( $plugin ) {
		if ( empty( $plugin['requires'] ) ) return true;
		if ( 'woocommerce' !== $plugin['requires'] ) return false;
		if ( class_exists( 'WooCommerce', false ) ) return true;
		$active = get_option( 'active_plugins', array() ); $active = is_array( $active ) ? $active : array();
		if ( is_multisite() ) { $wide = get_site_option( 'active_sitewide_plugins', array() ); $active = array_merge( $active, is_array( $wide ) ? array_keys( $wide ) : array() ); }
		foreach ( $active as $file ) if ( 'woocommerce/woocommerce.php' === (string) $file ) return true;
		return false;
	}
	private static function releases() {
		$cached = get_site_transient( self::CACHE ); if ( false !== $cached ) return (array) $cached;
		// Cada plugin con entrada válida en el índice la usa; sólo si alguno del catálogo queda sin entrada se completa con la API, de respaldo.
		$index = self::from_manifest(); if ( array_diff_key( self::catalog(), $index ) ) $index += self::from_api();
		if ( $index ) { update_site_option( self::LAST_KNOWN, $index ); set_site_transient( self::CACHE, $index, 10 * MINUTE_IN_SECONDS ); return $index; }
		// GitHub no respondió o limitó las consultas: se conserva lo último encontrado y se reintenta pronto.
		$known = get_site_option( self::LAST_KNOWN, array() ); $known = is_array( $known ) ? $known : array(); set_site_transient( self::CACHE, $known, 2 * MINUTE_IN_SECONDS ); return $known;
	}
	/** Índice según el archivo de la última Release; cada entrada sólo se acepta si es un ZIP de su propio slug en este repositorio, y una rechazada no invalida las demás. */
	private static function from_manifest() {
		$manifest = get_site_transient( self::MANIFEST_CACHE );
		if ( ! is_array( $manifest ) ) { $response = wp_remote_get( self::MANIFEST_URL, array( 'timeout' => 12, 'redirection' => 5, 'headers' => array( 'Accept' => 'application/json', 'User-Agent' => 'Digitalisimo-Plugin-Catalog' ) ) ); if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) { set_site_transient( self::MANIFEST_RETRY, 1, 2 * MINUTE_IN_SECONDS ); return array(); } $manifest = json_decode( wp_remote_retrieve_body( $response ), true ); if ( ! is_array( $manifest ) || empty( $manifest['plugins'] ) || ! is_array( $manifest['plugins'] ) ) { set_site_transient( self::MANIFEST_RETRY, 1, 2 * MINUTE_IN_SECONDS ); return array(); } set_site_transient( self::MANIFEST_CACHE, $manifest, 10 * MINUTE_IN_SECONDS ); set_site_transient( self::MANIFEST_FRESH, time(), 4 * MINUTE_IN_SECONDS ); }
		$index = array(); foreach ( $manifest['plugins'] as $slug => $entry ) { $slug = (string) $slug; $version = is_array( $entry ) ? (string) ( $entry['version'] ?? '' ) : ''; $package = is_array( $entry ) ? (string) ( $entry['url'] ?? '' ) : ''; if ( preg_match( '/^digitalisimo-[a-z]+(?:-[a-z]+)*$/', $slug ) && preg_match( '/^\d+(?:\.\d+)+$/', $version ) && preg_match( '#^https://github\.com/' . preg_quote( self::REPOSITORY, '#' ) . '/releases/download/[A-Za-z0-9._-]+/' . preg_quote( $slug . '-' . $version, '#' ) . '\.zip$#', $package ) ) $index[ $slug ] = array( 'version' => $version, 'package' => esc_url_raw( $package ) ); }
		return $index;
	}
	/** Respaldo por la API de GitHub (sujeta a su límite de consultas): el asset más reciente de cada plugin. */
	private static function from_api() {
		$response = wp_remote_get( 'https://api.github.com/repos/' . self::REPOSITORY . '/releases?per_page=50', array( 'timeout' => 12, 'headers' => array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'Digitalisimo-Plugin-Catalog' ) ) );
		$index = array(); if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) set_site_transient( self::API_RETRY, 1, 2 * MINUTE_IN_SECONDS ); if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) foreach ( (array) json_decode( wp_remote_retrieve_body( $response ), true ) as $release ) { if ( ! empty( $release['draft'] ) || ! empty( $release['prerelease'] ) ) continue; foreach ( (array) ( $release['assets'] ?? array() ) as $asset ) if ( preg_match( '/^(digitalisimo-[a-z]+(?:-[a-z]+)*)-([0-9.]+)\.zip$/', $asset['name'] ?? '', $match ) && ( empty( $index[ $match[1] ] ) || version_compare( $match[2], $index[ $match[1] ]['version'], '>' ) ) ) $index[ $match[1] ] = array( 'version' => $match[2], 'package' => esc_url_raw( $asset['browser_download_url'] ?? '' ) ); }
		return $index;
	}
	/**
	 * Fase «privado» de D-0038 (docs/ACTUALIZACIONES-PRIVADAS.md): un sitio sin clave del servidor de actualizaciones,
	 * o que el servidor no atiende (fuera del hosting), no ve ni instala nada. En la transición siempre está abierto.
	 */
	private static function closed() { return class_exists( 'Digitalisimo_Update_Source', false ) && method_exists( 'Digitalisimo_Update_Source', 'catalog_closed' ) && \Digitalisimo_Update_Source::catalog_closed(); }
	public static function page() {
		if ( ! self::can_manage() ) return; if ( self::closed() ) { echo '<div class="wrap"><h1>Plugins · Digitalisimo</h1><hr class="wp-header-end">' . \Digitalisimo_Update_Source::closed_html() . '</div>'; return; } $releases = self::releases(); echo '<div class="wrap"><h1>Plugins · Digitalisimo</h1><hr class="wp-header-end"><p>Instala módulos publicados de Digitalisimo sin descargar ni subir ZIPs manualmente.</p>'; self::install_all_box( $releases ); echo '<table class="widefat striped"><thead><tr><th>Plugin</th><th>Descripción</th><th>Versión publicada</th><th>Estado</th><th>Acción</th></tr></thead><tbody>';
		foreach ( self::catalog() as $slug => $plugin ) { $installed = file_exists( WP_PLUGIN_DIR . '/' . $plugin['file'] ); $release = $releases[ $slug ] ?? array(); $met = self::requirement_met( $plugin ); echo '<tr><td><strong>' . esc_html( $plugin['name'] ) . '</strong></td><td>' . esc_html( $plugin['description'] ) . '</td><td>' . esc_html( $release['version'] ?? 'Sin Release publicada' ) . '</td><td>' . ( $installed ? 'Instalado' : ( $met ? 'Disponible' : 'Requiere WooCommerce' ) ) . '</td><td>'; if ( ! $installed && ! $met ) { echo 'Requiere WooCommerce'; } elseif ( ! $installed && ! empty( $release['package'] ) ) { $url = wp_nonce_url( add_query_arg( array( 'action' => self::ACTION, 'slug' => $slug, 'digitalisimo_context' => is_network_admin() ? 'network' : 'site' ), admin_url( 'admin-post.php' ) ), self::ACTION . '_' . $slug ); echo '<a class="button button-primary" href="' . esc_url( $url ) . '">Instalar</a>'; } elseif ( $installed ) echo '<a class="button" href="' . esc_url( is_network_admin() ? network_admin_url( 'plugins.php' ) : admin_url( 'plugins.php' ) ) . '">Ver plugin</a>'; else echo 'Pendiente de publicar'; echo '</td></tr>'; }
		echo '</tbody></table>'; do_action( 'digitalisimo_plugin_catalog_after', is_network_admin() ? 'network' : 'site' ); echo '</div>';
	}
	/** Plugins del catálogo que faltan, tienen paquete publicado y cumplen su requisito (Tienda, con WooCommerce activo), en el orden del catálogo (Elements antes que Migración, que lo necesita), sin los ya intentados. */
	private static function missing( $releases, $skip = array() ) {
		$missing = array(); foreach ( self::catalog() as $slug => $plugin ) if ( ! in_array( $slug, $skip, true ) && ! file_exists( WP_PLUGIN_DIR . '/' . $plugin['file'] ) && ! empty( $releases[ $slug ]['package'] ) && self::requirement_met( $plugin ) ) $missing[] = $slug;
		return $missing;
	}
	/** Plugins ya intentados en esta corrida de «Instalar todos»: sólo slugs del catálogo, sin repetir; así la cadena siempre termina. */
	private static function tried() {
		$raw = isset( $_GET['tried'] ) && is_string( $_GET['tried'] ) ? sanitize_text_field( wp_unslash( $_GET['tried'] ) ) : ''; $tried = array();
		foreach ( explode( ',', $raw ) as $slug ) { $slug = sanitize_key( $slug ); if ( isset( self::catalog()[ $slug ] ) && ! in_array( $slug, $tried, true ) ) $tried[] = $slug; }
		return $tried;
	}
	private static function network_context() { return is_multisite() && 'network' === sanitize_key( wp_unslash( $_GET['digitalisimo_context'] ?? '' ) ); }
	private static function install_all_url( $network, $tried = array() ) {
		$args = array( 'action' => self::INSTALL_ALL, 'digitalisimo_context' => $network ? 'network' : 'site' ); if ( $tried ) $args['tried'] = implode( ',', $tried );
		$args['_wpnonce'] = wp_create_nonce( self::INSTALL_ALL ); return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}
	/** Botón «Instalar todos» (sólo si falta alguno) y, al volver de la corrida, el resumen de lo instalado y lo que falló. */
	private static function install_all_box( $releases ) {
		if ( 'done' === sanitize_key( wp_unslash( $_GET['digitalisimo_install_all'] ?? '' ) ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), self::INSTALL_ALL ) ) {
			$installed = array(); $failed = array(); foreach ( self::tried() as $slug ) { $plugin = self::catalog()[ $slug ]; if ( file_exists( WP_PLUGIN_DIR . '/' . $plugin['file'] ) ) $installed[] = $plugin['name']; else $failed[] = $plugin['name']; }
			$plugins_url = is_network_admin() ? network_admin_url( 'plugins.php' ) : admin_url( 'plugins.php' );
			if ( $installed ) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( 1 === count( $installed ) ? 'Se instaló %s.' : 'Se instalaron %s.', implode( ', ', $installed ) ) ) . ' <a href="' . esc_url( $plugins_url ) . '">' . esc_html( 1 === count( $installed ) ? 'Actívalo en Plugins' : 'Actívalos en Plugins' ) . '</a>.</p></div>';
			if ( $failed ) echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( sprintf( 'No se pudo instalar: %s. Suele pasar si WordPress no puede escribir en la carpeta de plugins (pide datos de FTP) o si ya existe una carpeta con ese nombre: revísalo en Plugins o instálalo con su botón «Instalar» para ver el error.', implode( ', ', $failed ) ) ) . '</p></div>';
		}
		$missing = self::missing( $releases ); if ( ! $missing || ! self::can_manage() ) return;
		$label = 1 === count( $missing ) ? 'Instalar el plugin que falta' : sprintf( 'Instalar todos (%d)', count( $missing ) );
		echo '<p><a class="button button-primary button-hero" href="' . esc_url( self::install_all_url( is_network_admin() ) ) . '" onclick="if(this.getAttribute(\'aria-disabled\')){return false;}this.setAttribute(\'aria-disabled\',\'true\');this.textContent=\'Instalando… puede tardar un par de minutos\';">' . esc_html( $label ) . '</a></p><p class="description">' . esc_html( 'Instala uno tras otro los plugins que faltan, sin activarlos; después los activas en Plugins.' ) . '</p>';
	}
	/** Un paso de «Instalar todos»: instala el siguiente plugin que falta y pasa al siguiente; al terminar vuelve al catálogo con el resumen. Un paquete que falla no detiene a los demás. */
	public static function install_all() {
		if ( ! self::can_manage() ) wp_die( esc_html__( 'No autorizado.', 'digitalisimo-tools' ) ); check_admin_referer( self::INSTALL_ALL ); if ( self::closed() ) wp_die( esc_html( \Digitalisimo_Update_Source::closed_message() ) ); $network = self::network_context(); $tried = self::tried(); $releases = self::releases(); $next = self::missing( $releases, $tried );
		if ( ! $next ) { wp_safe_redirect( add_query_arg( array( 'page' => 'digitalisimo-plugins', 'digitalisimo_install_all' => 'done', 'tried' => implode( ',', $tried ), '_wpnonce' => wp_create_nonce( self::INSTALL_ALL ) ), $network ? network_admin_url( 'admin.php' ) : admin_url( 'admin.php' ) ) ); exit; }
		$tried[] = $next[0]; require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php'; require_once ABSPATH . 'wp-admin/includes/file.php'; ( new \Plugin_Upgrader( new \Automatic_Upgrader_Skin() ) )->install( $releases[ $next[0] ]['package'] );
		wp_safe_redirect( self::install_all_url( $network, $tried ) ); exit;
	}
	public static function install() {
		$slug = sanitize_key( $_GET['slug'] ?? '' ); if ( ! self::can_manage() ) wp_die( esc_html__( 'No autorizado.', 'digitalisimo-tools' ) ); check_admin_referer( self::ACTION . '_' . $slug ); if ( self::closed() ) wp_die( esc_html( \Digitalisimo_Update_Source::closed_message() ) ); $plugin = self::catalog()[ $slug ] ?? null; $release = self::releases()[ $slug ] ?? null; if ( ! $plugin || empty( $release['package'] ) ) wp_die( esc_html__( 'El paquete solicitado no está disponible.', 'digitalisimo-tools' ) ); if ( ! self::requirement_met( $plugin ) ) wp_die( esc_html( $plugin['name'] . ' requiere WooCommerce activo: actívalo primero y vuelve a intentarlo.' ) );
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php'; require_once ABSPATH . 'wp-admin/includes/file.php'; $upgrader = new \Plugin_Upgrader( new \Automatic_Upgrader_Skin() ); $result = $upgrader->install( $release['package'] ); if ( is_wp_error( $result ) || ! $result ) wp_die( esc_html__( 'No se pudo instalar el plugin.', 'digitalisimo-tools' ) ); wp_safe_redirect( is_multisite() && 'network' === sanitize_key( wp_unslash( $_GET['digitalisimo_context'] ?? '' ) ) ? network_admin_url( 'plugins.php' ) : admin_url( 'plugins.php' ) ); exit;
	}
}
