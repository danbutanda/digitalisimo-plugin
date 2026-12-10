<?php
/**
 * «Migrar» lo hace todo (DIGITALÍSIMO Migración, regla del propietario del 2026-11-18): el mapa de reemplazos, el índice
 * de la Release, la huella de la portada y la tarea completa por etapas con dobles de Backups, SEO, la tarea de
 * contenido (Runner) y el instalador de WordPress. Comprueba: respaldo antes de tocar nada; Elements antes que SEO; un
 * respaldo, una instalación o un importador que fallan no borran nada; un tema no seguro no se cambia; una portada que
 * no responde igual vuelve al tema anterior y no borra nada; lo que aún se necesita no se borra; reanudación a mitad;
 * doble clic y cerrojo. Fase 2b de docs/fusion/seo-lo-mejor.md: Yoast SEO con Premium y SEOPress con PRO se importan con
 * sus importadores completos y se retiran sólo tras una importación terminada sin nada que cambie al retirarlos; una
 * importación que falla a la mitad no retira nada y repetir Migrar retoma sin duplicar. Cada escenario corre en su propio proceso: las clases de un plugin «se cargan» en la primera
 * petición que empieza con él activo, como en un sitio real.
 */
if ( '' === (string) ( $argv[1] ?? '' ) ) {
	$scenarios = array( 'unit', 'network', 'cli_network', 'cli_disallow', 'dependents', 'yoast_gaps', 'yoast_premium', 'yoast_import_fails', 'yoast_after_gaps', 'yoast_inactive', 'yoast_premium_off', 'yoast_breadcrumbs', 'yoast_blind', 'seopress_pro_folder', 'yoast_head_noindex', 'yoast_redirect_broken', 'seopress_analytics', 'seo_residue', 'yoast_network_archived', 'yoast_robots_kept', 'yoast_clock', 'yoast_uninstall_file', 'seo_network_two', 'seo_network_101', 'seo_network_101_local', 'seo_network_inactive_site', 'seo_network_inactive_empty', 'seo_network_inactive_rm', 'seo_network_doubt', 'yoast_head_still', 'yoast_reactivate_fails', 'yoast_retire_crash', 'yoast_no_head_before', 'yoast_cached', 'yoast_redirect_same', 'seopress_pro_two', 'seopress_uninstall_unguarded', 'seo_block_mid_retire', 'seo_block_flap', 'yoast_all_fatal', 'yoast_cat_fatal', 'seo_cursor_network', 'yoast_stale_after', 'yoast_reactivate_output', 'yoast_redirect_code', 'seo_fail_then_click', 'seo_fail_then_cli', 'seo_intent_plugin_gone', 'seo_intent_activate_fails', 'seo_no_intent_cron', 'seo_owner_toggles', 'seo_intent_stale_cache', 'seo_intent_expired', 'seo_toggle_network', 'yoast_redirect_before_stale', 'yoast_500_stale', 'seo_unverified_twice', 'seo_intent_error_kept', 'seo_intent_merge', 'seo_expired_kept', 'seo_residue_alone', 'yoast_redirect_stale_twice', 'yoast_redirect_before_down', 'yoast_network', 'seopress_pro', 'seopress_import_fails', 'seopress_gaps', 'seopress_uninstall_wipes', 'updraft_remote', 'updraft_unseen', 'cleanup_crash', 'maintenance', 'cached', 'rerun', 'backup_gone', 'uninstall_file', 'verify_crash', 'slow_boot', 'old_wp', 'happy', 'backup_history', 'backup_fails', 'install_fails', 'import_fails', 'theme_child', 'theme_child_tools', 'theme_child_covered', 'theme_child_ok', 'theme_child_old', 'theme_child_old_fails', 'theme_old_current', 'theme_child_files', 'theme_child_files_only', 'theme_child_risky', 'theme_child_network', 'theme_child_skipped', 'theme_child_mismatch', 'theme_child_nowrap', 'theme_child_nowrap_paused', 'theme_switch_throw', 'theme_switch_crash', 'theme_revert_snippet_stuck', 'theme_revert_order', 'switch_hook_throws', 'switch_hook_dies', 'revert_alien_back', 'child_many_files', 'child_many_files_retire', 'child_template_types', 'child_template_unverifiable', 'child_cap_unreviewed', 'revert_hook_throws_back', 'own_theme_child_php_off', 'child_home_author', 'baseline_owner_changes', 'template_checks_die', 'baseline_after_update', 'own_child_php_manual', 'own_child_php_breaks', 'own_snippet_unrelated_fail', 'blocked_leaves_baseline', 'theme_child_nowrap_refused', 'theme_child_paused', 'theme_child_auto', 'theme_child_auto_paths', 'theme_child_auto_revert', 'theme_child_auto_refused', 'theme_child_auto_network', 'theme_child_retire', 'theme_child_retire_file_edit', 'theme_child_retire_kept', 'theme_child_retire_refs', 'theme_child_retire_json', 'theme_child_retire_audit', 'theme_child_retire_option', 'theme_child_retire_dir', 'theme_child_retire_core_include', 'theme_child_retire_child_include', 'theme_child_retire_core_copy', 'theme_child_retire_core_exists', 'theme_child_retire_core_editor', 'theme_child_retire_core_spl', 'theme_child_retire_core_dotdot', 'theme_child_retire_core_hex', 'theme_child_retire_core_octal', 'theme_child_retire_core_unicode', 'theme_child_retire_core_dollar', 'theme_child_retire_core_brace', 'theme_child_retire_core_lower', 'theme_child_retire_core_namespace', 'theme_child_retire_core_wpinc', 'theme_child_retire_core_noabspath', 'theme_child_retire_official', 'theme_child_retire_network', 'theme_child_hello_paths', 'theme_child_retire_broken', 'theme_child_retire_resume', 'theme_update_resume', 'theme_update_own_site', 'theme_rest_broken', 'theme_child_recheck', 'theme_warm_fatal', 'theme_warm_fatal_before', 'theme_pre_unreadable', 'theme_other', 'theme_porto', 'theme_porto_child', 'theme_porto_child_file_edit', 'theme_porto_child_file_edit_nocaps', 'theme_porto_child_php_off', 'theme_porto_old_baseline', 'theme_porto_footer_lost', 'theme_porto_not_ready', 'theme_porto_other_site', 'theme_porto_revert', 'theme_porto_gone', 'verify_fails', 'verify_styles', 'pending_content', 'resume', 'double_click', 'cli', 'no_loopback', 'alien_cache', 'alien_cache_midway', 'plugin_update_reactivates', 'orphan_job', 'stale_cache', 'lost_click', 'done_job' );
	$failed    = 0;
	foreach ( $scenarios as $scenario ) {
		$out = array();
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $scenario ) . ' 2>&1', $out, $code );
		echo implode( "\n", $out ), "\n";
		$failed += 0 === $code ? 0 : 1;
	}
	echo $failed ? "FALLA migration-full: {$failed} escenarios\n" : "OK migration-full: " . count( $scenarios ) . " escenarios\n";
	exit( $failed ? 1 : 0 );
}

$scenario = (string) $argv[1];
$tmp      = sys_get_temp_dir() . '/digi-migration-full-' . getmypid() . '-' . $scenario;
@mkdir( $tmp . '/wp-admin/includes', 0777, true );
foreach ( array( 'plugin', 'file', 'theme', 'misc', 'class-wp-upgrader' ) as $stub ) {
	file_put_contents( $tmp . '/wp-admin/includes/' . $stub . '.php', '<?php' );
}
@mkdir( $tmp . '/plugins', 0777, true );
@mkdir( $tmp . '/store', 0777, true );
@mkdir( $tmp . '/core', 0777, true );
file_put_contents( $tmp . '/core/elementor.php', '<?php' );
register_shutdown_function( static function () use ( $tmp ) {
	exec( 'rm -rf ' . escapeshellarg( $tmp ) );
} );

define( 'ABSPATH', $tmp . '/' );
define( 'WP_PLUGIN_DIR', $tmp . '/plugins' );
define( 'DIGITALISIMO_MIGRATION_DIR', dirname( __DIR__ ) . '/digitalisimo-migration/' );
define( 'DIGITALISIMO_MIGRATION_VERSION', '1.0.28' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'TMP', $tmp );

$GLOBALS['problems'] = array();
function check( $ok, $message ) {
	if ( ! $ok ) {
		$GLOBALS['problems'][] = $message;
	}
}

/* ---------------------------------------------------------------- WordPress mínimo */

class WP_Error {
	private $c;
	private $m;
	public function __construct( $c = '', $m = '' ) { $this->c = $c; $this->m = $m; }
	public function get_error_message() { return $this->m; }
	public function get_error_code() { return $this->c; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function blog() { return (int) ( $GLOBALS['t']['blog'] ?? 1 ); }
/**
 * Opciones como las ve get_option() (la caché de objetos, si la hay). Con `db_layer`, cada escritura llega también a la
 * base (`db`, lo que lee $wpdb) y `stale` hace de caché persistente vieja: get_option() contesta lo que tiene ahí (null:
 * «no existe», como `notoptions`), aunque la base diga otra cosa.
 */
function get_option( $k, $d = false ) {
	if ( array_key_exists( $k, $GLOBALS['t']['stale'] ?? array() ) ) { return null === $GLOBALS['t']['stale'][ $k ] ? $d : $GLOBALS['t']['stale'][ $k ]; }
	$o = $GLOBALS['t']['options'][ blog() ] ?? array(); return array_key_exists( $k, $o ) ? $o[ $k ] : $d;
}
function update_option( $k, $v, $a = null ) { $GLOBALS['t']['options'][ blog() ][ $k ] = $v; if ( ! empty( $GLOBALS['t']['db_layer'] ) ) { $GLOBALS['t']['db'][ blog() ][ $k ] = $v; } return true; }
function delete_option( $k ) { unset( $GLOBALS['t']['options'][ blog() ][ $k ], $GLOBALS['t']['db'][ blog() ][ $k ] ); return true; }
function get_blog_option( $id, $k, $d = false ) { $o = $GLOBALS['t']['options'][ (int) $id ] ?? array(); return array_key_exists( $k, $o ) ? $o[ $k ] : $d; }
// Fuera de una red, las opciones «de red» son las del sitio, como en WordPress.
function get_site_option( $k, $d = false ) { if ( ! is_multisite() ) { return get_option( $k, $d ); } return array_key_exists( $k, $GLOBALS['t']['site'] ?? array() ) ? $GLOBALS['t']['site'][ $k ] : $d; }
function update_site_option( $k, $v ) { if ( ! is_multisite() ) { return update_option( $k, $v ); } $GLOBALS['t']['site'][ $k ] = $v; return true; }
function delete_site_option( $k ) { if ( ! is_multisite() ) { return delete_option( $k ); } unset( $GLOBALS['t']['site'][ $k ] ); return true; }
function switch_to_blog( $id ) { $GLOBALS['t']['stack'][] = blog(); $GLOBALS['t']['blog'] = (int) $id; return true; }
function restore_current_blog() { $GLOBALS['t']['blog'] = array_pop( $GLOBALS['t']['stack'] ); return true; }
/** `archived`: sitios archivados (Migrar no los toca); `site_ids`: los sitios de la red. */
function get_site( $id ) { return (object) array( 'archived' => in_array( (int) $id, (array) ( $GLOBALS['t']['archived'] ?? array() ), true ) ? 1 : 0, 'spam' => 0, 'deleted' => 0 ); }
function get_sites( $args = array() ) { return $GLOBALS['t']['site_ids'] ?? array( 1, 2 ); }
function get_current_network_id() { return 1; }
function get_networks( $args = array() ) { return $GLOBALS['t']['networks'] ?? array( 1 ); }
function get_bloginfo( $k ) { return 'Sitio ' . blog(); }
function wp_is_file_mod_allowed( $context ) { return empty( $GLOBALS['t']['no_file_mods'] ); }
$GLOBALS['wp_version'] = '6.9';
function get_site_transient( $k ) { return $GLOBALS['t']['transients'][ $k ] ?? false; }
function set_site_transient( $k, $v, $e = 0 ) { $GLOBALS['t']['transients'][ $k ] = $v; return true; }
function is_multisite() { return ! empty( $GLOBALS['t']['multisite'] ); }
function is_main_site() { return 1 === blog(); }
function get_main_site_id() { return 1; }
function get_current_blog_id() { return blog(); }
function get_current_user_id() { return 1; }
function current_user_can( $cap ) { return ! in_array( $cap, (array) ( $GLOBALS['t']['no_caps'] ?? array() ), true ); }
function is_super_admin() { return true; }
function wp_generate_password( $n = 12, $s = true ) { return substr( bin2hex( random_bytes( 16 ) ), 0, $n ); }
function apply_filters( $tag, $value, ...$args ) {
	foreach ( (array) ( $GLOBALS['t']['filters'][ $tag ] ?? array() ) as $callback ) {
		$value = $callback( $value, ...$args );
	}
	return $value;
}
function add_action() {}
function add_filter() {}
function has_filter( $tag = '' ) { return ! empty( $GLOBALS['t']['filters'][ $tag ] ); }
function trailingslashit( $s ) { return rtrim( (string) $s, '/\\' ) . '/'; }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/\\' ); }
function get_theme_root( $s = '' ) { return TMP . '/themes'; }
function get_post_type( $id ) { return 'page'; }
/** Sin uploads en la prueba: la copia del hijo del tema propio no se puede hacer (y queda incompleta, con su motivo). */
function wp_upload_dir( $time = null, $create = true ) { return array( 'error' => 'sin uploads en la prueba' ); }
function wp_mkdir_p( $dir ) { return false; }
/** Lo que deja el tema propio al cambiar desde un hijo cuya hoja carga: sin la copia completa en uploads. */
function child_not_copied( $slug ) {
	update_option( 'digitalisimo_theme_child', array( 'v' => 1, 'child' => $slug, 'parent' => 'hello-elementor', 'assets' => array( array( 'type' => 'style', 'handle' => 'hello-elementor-child-style', 'file' => 'style.css', 'from' => 'child' ) ) ) );
}
function get_the_title( $id ) { return 'Inicio'; }
/** La carpeta del tema propio ya instalado, en disco (la copia propia de Migrar la necesita para actualizarlo). */
function old_theme_dir( $version = '1.0.0' ) {
	@mkdir( TMP . '/themes/digitalisimo-theme', 0777, true );
	file_put_contents( TMP . '/themes/digitalisimo-theme/style.css', "/*\nTheme Name: DIGITALÍSIMO\nVersion: {$version}\n*/\n" );
}
if ( ! defined( 'MB_IN_BYTES' ) ) {
	define( 'MB_IN_BYTES', 1048576 );
}
function wp_next_scheduled( $hook ) { return $GLOBALS['t']['cron'][ $hook ] ?? false; }
/** `flap_on_schedule`: la caché empieza a dar otro sitio justo al programar el cron (revisión crítica 3, H3). */
function wp_schedule_single_event( $time, $hook ) { $GLOBALS['t']['cron'][ $hook ] = $time; if ( ! empty( $GLOBALS['t']['flap_on_schedule'] ) ) { unset( $GLOBALS['t']['flap_on_schedule'] ); $GLOBALS['t']['ext_cache'] = true; update_option( 'home', 'https://digitalisimo.lat' ); $GLOBALS['t']['log'][] = 'ALIEN_ON'; } return true; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['t']['cron'][ $hook ] ); }
/** Caché de objetos persistente (el escenario `alien_cache` la enciende con el `home` de otro sitio). */
function wp_using_ext_object_cache() { return ! empty( $GLOBALS['t']['ext_cache'] ); }
/** Lo que la caché de objetos tiene en `alloptions` (aquí, las opciones del sitio en curso). */
function wp_load_alloptions() { return $GLOBALS['t']['options'][ blog() ] ?? array(); }
function home_url( $path = '' ) { return 'http://example.test' . ( 1 === blog() ? '' : '/dos' ) . $path; }
function get_posts( $args ) { return 'product' === ( $args['post_type'] ?? '' ) ? array( 11 ) : array( 10 ); }
function get_permalink( $id ) { return is_object( $id ) ? home_url( '/' . $id->post_name . '/' ) : home_url( $GLOBALS['t']['permalinks'][ (int) $id ] ?? '/sobre/' ); }
/** Autores por slug (`authors`: slug => ID) para author-<nombre>.php. */
function get_user_by( $field, $value ) { $id = 'id' === $field ? (int) $value : (int) ( $GLOBALS['t']['authors'][ $value ] ?? 0 ); return $id ? (object) array( 'ID' => $id ) : false; }
function get_author_posts_url( $id ) { return home_url( '/autor/' . (int) $id . '/' ); }
/** Páginas por ruta (`pages_by_path`: slug => post_name) para las plantillas page-<slug>.php del hijo. */
function get_page_by_path( $path, $output = 'OBJECT', $type = 'page' ) { return isset( $GLOBALS['t']['pages_by_path'][ $path ] ) ? (object) array( 'ID' => 77, 'post_name' => $GLOBALS['t']['pages_by_path'][ $path ] ) : null; }
function get_post_status( $post ) { $id = is_object( $post ) ? (int) ( $post->ID ?? 0 ) : (int) $post; return in_array( $id, (array) ( $GLOBALS['t']['gone_posts'] ?? array() ), true ) ? false : ( $GLOBALS['t']['post_status'][ $id ] ?? 'publish' ); }
/** Plantillas de la conversión de Porto: su estado se anota (`post_status:<id>:<estado>`). */
function wp_update_post( $args ) { $GLOBALS['t']['post_status'][ (int) $args['ID'] ] = (string) $args['post_status']; $GLOBALS['t']['log'][] = 'post_status:' . (int) $args['ID'] . ':' . $args['post_status']; return (int) $args['ID']; }
function get_post_meta( $id, $key = '', $single = false ) { return $GLOBALS['t']['post_meta'][ (int) $id ][ $key ] ?? ''; }
/** CSS adicional por tema (`custom_css`: carpeta => CSS). */
function wp_get_custom_css( $stylesheet = '' ) { return (string) ( $GLOBALS['t']['custom_css'][ '' === $stylesheet ? get_stylesheet() : $stylesheet ] ?? '' ); }
function wp_update_custom_css_post( $css, $args = array() ) { $GLOBALS['t']['custom_css'][ get_stylesheet() ] = (string) $css; $GLOBALS['t']['log'][] = 'custom_css:' . get_stylesheet(); return (object) array( 'ID' => 9 ); }
function post_type_exists( $type ) { return in_array( $type, array( 'post', 'page' ), true ) || in_array( $type, (array) ( $GLOBALS['t']['post_types'] ?? array() ), true ); }
function add_query_arg( $k, $v = null, $url = null ) { return is_array( $k ) ? $v . ( false === strpos( (string) $v, '?' ) ? '?' : '&' ) . http_build_query( $k ) : $url; }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function get_filesystem_method() { return 'direct'; }
function wp_timezone_string() { return 'UTC'; }
function current_time( $type ) { return gmdate( 'Y-m-d H:i:s' ); }
function wp_clean_plugins_cache( $x = true ) {}
function wp_clean_themes_cache( $x = true ) {}
function get_plugins() { return $GLOBALS['t']['plugins']; }
// Transitorios por sitio, guardados como opciones (como WordPress sin caché de objetos).
function set_transient( $k, $v, $e = 0 ) { return update_option( '_transient_' . $k, $v ); }
function get_transient( $k ) { return get_option( '_transient_' . $k, false ); }
function delete_transient( $k ) { return delete_option( '_transient_' . $k ); }
function activate_plugin( $file, $r = '', $network = false, $silent = false ) {
	if ( ! isset( $GLOBALS['t']['plugins'][ $file ] ) ) {
		return new WP_Error( 'x', 'no instalado' );
	}
	if ( isset( $GLOBALS['t']['fail_activate'][ $file ] ) ) {
		return new WP_Error( 'x', $GLOBALS['t']['fail_activate'][ $file ] );
	}
	$GLOBALS['t']['log'][] = 'activate:' . $file . ( $network ? ':red' : '' );
	$GLOBALS['t']['activate_silent'][ $file ] = (bool) $silent;
	// `output_on_activate`: el plugin imprime algo al activarse; WordPress lo deja activo y devuelve unexpected_output.
	if ( ! empty( $GLOBALS['t']['output_on_activate'][ $file ] ) ) {
		$active = (array) get_option( 'active_plugins', array() );
		update_option( 'active_plugins', array_values( array_unique( array_merge( $active, array( $file ) ) ) ) );
		return new WP_Error( 'unexpected_output', 'El plugin generó 3 caracteres de salida inesperada.' );
	}
	// El gancho de activación del plugin (`activate_<archivo>`), en el sitio en curso, como WordPress.
	if ( isset( $GLOBALS['t']['on_activate'][ $file ] ) ) {
		( $GLOBALS['t']['on_activate'][ $file ] )( $network );
	}
	if ( $network ) {
		$GLOBALS['t']['site']['active_sitewide_plugins'][ $file ] = time();
		return null;
	}
	$active   = (array) get_option( 'active_plugins', array() );
	$active[] = $file;
	update_option( 'active_plugins', array_values( array_unique( $active ) ) );
	return null;
}
function deactivate_plugins( $files, $silent = false, $network = null ) {
	foreach ( (array) $files as $file ) {
		$GLOBALS['t']['log'][] = 'deactivate:' . $file . ( $network ? ':red' : '' );
		// `crash_deactivate`: la petición muere justo después de desactivar este (lo de antes en la lista también quedó
		// desactivado, como en WordPress, que guarda cada uno al desactivarlo).
		if ( $network ) {
			unset( $GLOBALS['t']['site']['active_sitewide_plugins'][ $file ] );
		} else {
			update_option( 'active_plugins', array_values( array_diff( (array) get_option( 'active_plugins', array() ), array( $file ) ) ) );
		}
		// `alien_after_deactivate`: justo después de desactivar este, la caché da otro sitio (revisión crítica 3, H2).
		if ( ( $GLOBALS['t']['alien_after_deactivate'] ?? '' ) === $file ) {
			unset( $GLOBALS['t']['alien_after_deactivate'] );
			$GLOBALS['t']['ext_cache'] = true;
			update_option( 'home', 'https://digitalisimo.lat' );
			$GLOBALS['t']['log'][] = 'ALIEN_ON';
		}
		if ( ( $GLOBALS['t']['crash_deactivate'] ?? '' ) === $file ) {
			unset( $GLOBALS['t']['crash_deactivate'] );
			throw new RuntimeException( 'la petición murió desactivando' );
		}
	}
}
function delete_plugins( $files ) {
	foreach ( (array) $files as $file ) {
		$GLOBALS['t']['log'][] = 'delete:' . $file;
		unset( $GLOBALS['t']['plugins'][ $file ] );
		@unlink( WP_PLUGIN_DIR . '/' . $file );
		// Una petición que muere a mitad del borrado (después de borrar este).
		if ( ( $GLOBALS['t']['crash_on'] ?? '' ) === $file ) {
			unset( $GLOBALS['t']['crash_on'] );
			throw new RuntimeException( 'la petición murió borrando' );
		}
	}
	return true;
}
class WP_Theme {
	public static function network_enable_theme( $s ) { $GLOBALS['t']['log'][] = 'network_enable_theme:' . $s; }
	public $slug;
	public function __construct( $slug ) { $this->slug = $slug; }
	public function exists() { return isset( $GLOBALS['t']['themes'][ $this->slug ] ); }
	public function get( $key ) { return $GLOBALS['t']['themes'][ $this->slug ][ $key ] ?? ''; }
	public function get_template() { return $GLOBALS['t']['themes'][ $this->slug ]['Template'] ?? $this->slug; }
	public function get_stylesheet() { return $this->slug; }
	public function get_stylesheet_directory() { return TMP . '/themes/' . $this->slug; }
	public function parent() { return $this->get_template() !== $this->slug ? new WP_Theme( $this->get_template() ) : false; }
	public function get_post_templates() { return array(); }
}
/** Un tema hijo de Hello en disco: su functions.php (sólo se lee). */
function child_theme( $slug, $name, $functions ) {
	$GLOBALS['t']['themes'][ $slug ] = array( 'Name' => $name, 'Template' => 'hello-elementor', 'Version' => '2.0.0' );
	@mkdir( TMP . '/themes/' . $slug, 0777, true );
	file_put_contents( TMP . '/themes/' . $slug . '/style.css', "/*\nTheme Name: {$name}\nTemplate: hello-elementor\n*/\nbody{background:#fafafa}\n" );
	file_put_contents( TMP . '/themes/' . $slug . '/functions.php', $functions );
	update_option( 'stylesheet', $slug );
}
const OFFICIAL_CHILD = "<?php\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\ndefine( 'HELLO_ELEMENTOR_CHILD_VERSION', '2.0.0' );\nfunction hello_elementor_child_scripts_styles() {\n\twp_enqueue_style( 'hello-elementor-child-style', get_stylesheet_directory_uri() . '/style.css', [ 'hello-elementor-theme-style' ], HELLO_ELEMENTOR_CHILD_VERSION );\n}\nadd_action( 'wp_enqueue_scripts', 'hello_elementor_child_scripts_styles', 20 );\n";
const PHP_CHILD      = OFFICIAL_CHILD . "add_action( 'wp_head', function () {\n\techo '<style>.x{color:red}</style>';\n} );\nadd_action( 'wp_footer', function () {\n\techo '<script>1</script>';\n} );\n";
/** Tools activo en el sitio, con su importación cargada (contesta $answer). */
function tools_here( $answer = 'created' ) {
	$GLOBALS['t']['filters']['digitalisimo_tools_php_import'][] = static function ( $result, $items ) use ( $answer ) {
		$GLOBALS['t']['imports'][] = $items;
		// Tras «volver a traerlo» (reset), Tools lo sustituye por el del hijo.
		return array( 'digitalisimo-theme:' . $items[0]['origin']['id'] => $GLOBALS['t']['import_answer'] ?? $answer );
	};
	update_option( 'active_plugins', array_merge( (array) get_option( 'active_plugins', array() ), array( \Digitalisimo\Migration\Full::TOOLS_FILE ) ) );
}
/** El functions.php del hijo («Hello Hijo», PHP_CHILD), con la condición, activo en Tools salvo si está `paused`. */
function snippet_active() {
	$GLOBALS['t']['filters']['digitalisimo_tools_php_sources'][] = static function ( $rows ) {
		$wrap = function_exists( 'digitalisimo_theme_child_wrap_php' ) ? digitalisimo_theme_child_wrap_php( PHP_CHILD, 'Hello Hijo' ) : '';
		return array_merge( $rows, array( array( 'scope' => 'site', 'id' => 'a1', 'active' => empty( $GLOBALS['t']['paused'] ), 'hash' => hash( 'sha256', $wrap ) ) ) );
	};
}
/**
 * Tools con su vía para Migrar (Import::activate_import() y ::deactivate_import()): el importado del hijo «Hello Hijo»
 * empieza sin revisar; activarlo lo deja activo (salvo que el guardián lo pause: `paused`) y desactivarlo lo apaga.
 */
function tools_auto() {
	tools_here();
	$GLOBALS['t']['filters']['digitalisimo_tools_php_activate_import'][] = static function ( $result, $key, $context ) {
		$GLOBALS['t']['log'][] = 'snippet_activate:' . $key;
		$GLOBALS['t']['snippet_hash'] = (string) ( $context['hash'] ?? '' );
		if ( ! empty( $GLOBALS['t']['snippet_refuse'] ) ) {
			return $GLOBALS['t']['snippet_refuse'];
		}
		if ( ! empty( $GLOBALS['t']['crash_activate'] ) && 'digitalisimo-theme' === get_option( 'stylesheet' ) ) {
			unset( $GLOBALS['t']['crash_activate'] );
			$GLOBALS['t']['log'][] = 'crash';
			if ( ! empty( $GLOBALS['t']['crash_snapshot'] ) ) {
				$GLOBALS['t']['dead_job'] = get_option( \Digitalisimo\Migration\Full::JOB ); // Lo guardado en este instante.
			}
			throw new RuntimeException( 'algo lanzó al activar el fragmento' );
		}
		if ( ! empty( $GLOBALS['t']['mismatch_once'] ) ) {
			return 'mismatch'; // El fragmento se editó en Tools: ya no es el functions.php del hijo (hasta volver a traerlo).
		}
		// Como Tools: sólo activa si el hash es el del código que importó el tema.
		$imported = end( $GLOBALS['t']['imports'] );
		if ( ! $imported || hash( 'sha256', (string) $imported[0]['code'] ) !== (string) ( $context['hash'] ?? '' ) ) {
			return 'mismatch';
		}
		$GLOBALS['t']['snippet_code'] = (string) $imported[0]['code'];
		$was                          = ! empty( $GLOBALS['t']['snippet_on'] );
		$GLOBALS['t']['snippet_on'] = true;
		return $was ? 'active' : 'activated';
	};
	// Import::reset_import(): el importado borrado o cambiado vuelve a poder traerse del hijo (la importación siguiente lo
	// sustituye y queda sin revisar, con la firma de la importación).
	$GLOBALS['t']['filters']['digitalisimo_tools_php_reset_import'][] = static function ( $result, $key ) {
		$GLOBALS['t']['log'][]         = 'snippet_reset:' . $key;
		$GLOBALS['t']['import_answer'] = 'updated';
		unset( $GLOBALS['t']['mismatch_once'] );
		return true;
	};
	$GLOBALS['t']['filters']['digitalisimo_tools_php_deactivate_import'][] = static function ( $result, $key, $context ) {
		$GLOBALS['t']['log'][]        = 'snippet_deactivate:' . $key . ':' . ( $context['hash'] ?? '' );
		if ( ! empty( $GLOBALS['t']['deactivate_fails'] ) ) {
			return false; // Alguien lo cambió: Tools no lo toca.
		}
		$GLOBALS['t']['snippet_on'] = false;
		return true;
	};
	$GLOBALS['t']['filters']['digitalisimo_tools_php_sources'][] = static function ( $rows ) {
		if ( empty( $GLOBALS['t']['snippet_on'] ) ) {
			return $rows;
		}
		return array_merge( $rows, array( array( 'scope' => 'site', 'id' => 'a1', 'active' => empty( $GLOBALS['t']['paused'] ), 'hash' => hash( 'sha256', (string) $GLOBALS['t']['snippet_code'] ) ) ) );
	};
}
function wp_get_theme( $slug = null ) { return new WP_Theme( null === $slug ? get_option( 'stylesheet' ) : $slug ); }
function wp_get_themes() {
	$out = array();
	foreach ( array_keys( $GLOBALS['t']['themes'] ) as $slug ) {
		$out[ $slug ] = new WP_Theme( $slug );
	}
	return $out;
}
function get_template() { return (string) get_option( 'template' ); }
function get_stylesheet() { return (string) get_option( 'stylesheet' ); }
function switch_theme( $stylesheet ) {
	$GLOBALS['t']['log'][] = 'switch_theme:' . $stylesheet;
	// `alien_on_back`: al volver al hijo, la caché da otro sitio (la vuelta atrás no puede cambiar el tema).
	if ( 'digitalisimo-theme' !== $stylesheet && ! empty( $GLOBALS['t']['alien_on_back'] ) ) {
		throw new \Digitalisimo\Migration\Same_Site_Exception( 'otro sitio' );
	}
	update_option( 'stylesheet', $stylesheet );
	update_option( 'template', $GLOBALS['t']['themes'][ $stylesheet ]['Template'] ?? $stylesheet );
	// `throw_after_back`: al volver al hijo, un gancho de switch_theme lanza con el hijo ya escrito.
	if ( 'digitalisimo-theme' !== $stylesheet && ! empty( $GLOBALS['t']['throw_after_back'] ) ) {
		unset( $GLOBALS['t']['throw_after_back'] );
		$GLOBALS['t']['log'][] = 'crash_after_back';
		throw new RuntimeException( 'un gancho de switch_theme lanzó al volver' );
	}
	// `throw_in_switch`: como WordPress, el tema nuevo ya está escrito cuando corre un gancho de switch_theme que lanza
	// (`dead_job`: lo que estaba guardado en ese instante, para emular que la petición murió ahí).
	if ( 'digitalisimo-theme' === $stylesheet && ! empty( $GLOBALS['t']['throw_in_switch'] ) ) {
		unset( $GLOBALS['t']['throw_in_switch'] );
		$GLOBALS['t']['dead_job']  = get_option( \Digitalisimo\Migration\Full::JOB );
		$GLOBALS['t']['dead_snip'] = ! empty( $GLOBALS['t']['snippet_on'] );
		$GLOBALS['t']['log'][]     = 'crash_in_switch';
		throw new RuntimeException( 'un gancho de switch_theme lanzó' );
	}
}
function delete_theme( $slug ) {
	$GLOBALS['t']['log'][] = 'delete_theme:' . $slug;
	unset( $GLOBALS['t']['themes'][ $slug ] );
	return true;
}

/** $wpdb mínimo para los cerrojos con INSERT IGNORE y token. */
final class Fake_Wpdb {
	public $options  = 'wp_options';
	public $posts    = 'wp_posts';
	public $postmeta = 'wp_postmeta';
	public $termmeta = 'wp_termmeta';
	public $term_taxonomy = 'wp_term_taxonomy';
	public function get_blog_prefix( $id = null ) { return 'wp_'; }
	public function esc_like( $s ) { return $s; }
	public function prepare( $sql, ...$args ) {
		$i = 0;
		return preg_replace_callback( '/%[sd]/', static function ( $m ) use ( $args, &$i ) {
			$v = $args[ $i++ ];
			return '%d' === $m[0] ? (string) (int) $v : "'" . addslashes( (string) $v ) . "'";
		}, $sql );
	}
	private function &rows() {
		if ( ! isset( $GLOBALS['t']['rows'] ) ) {
			$GLOBALS['t']['rows'] = array();
		}
		return $GLOBALS['t']['rows'];
	}
	public function query( $sql ) {
		$rows = &$this->rows();
		if ( preg_match( "/INSERT IGNORE INTO \S+ \( option_name, option_value, autoload \) VALUES \( '([^']*)', '([^']*)'/", $sql, $m ) ) {
			if ( isset( $rows[ $m[1] ] ) ) {
				return 0;
			}
			$rows[ $m[1] ] = $m[2];
			return 1;
		}
		if ( preg_match( "/UPDATE \S+ SET option_value = '([^']*)' WHERE option_name = '([^']*)' AND option_value (=|LIKE) '([^']*)'/", $sql, $m ) ) {
			$held = $rows[ $m[2] ] ?? null;
			$ok   = null !== $held && ( '=' === $m[3] ? $held === $m[4] : substr( $held, -strlen( ltrim( $m[4], '%' ) ) ) === ltrim( $m[4], '%' ) );
			if ( $ok ) {
				$rows[ $m[2] ] = $m[1];
			}
			return $ok ? 1 : 0;
		}
		if ( preg_match( "/DELETE FROM \S+ WHERE option_name = '([^']*)' AND option_value LIKE '([^']*)'/", $sql, $m ) ) {
			$held = $rows[ $m[1] ] ?? null;
			if ( null !== $held && substr( $held, -strlen( ltrim( $m[2], '%' ) ) ) === ltrim( $m[2], '%' ) ) {
				unset( $rows[ $m[1] ] );
				return 1;
			}
			return 0;
		}
		return 0;
	}
	public function get_var( $sql ) {
		$rows = &$this->rows();
		// Fase 2b: lo que Yoast o SEOPress publican y DIGITALÍSIMO SEO no puede publicar igual (Replacements::yoast_gaps() y
		// ::seopress_gaps()): `has_posts` (tipos con contenidos publicados), `has_terms` (taxonomías con términos en uso),
		// `seo_content` (contenidos que usan sus shortcodes o bloques) y `term_canonical` (términos con canonical de SEOPress).
		if ( preg_match( "/post_type = '([^']*)' AND post_status = 'publish'/", $sql, $m ) ) {
			return in_array( $m[1], (array) ( $GLOBALS['t']['has_posts'] ?? array() ), true ) ? '1' : null;
		}
		if ( preg_match( "/taxonomy = '([^']*)' AND count > 0/", $sql, $m ) ) {
			return in_array( $m[1], (array) ( $GLOBALS['t']['has_terms'] ?? array() ), true ) ? '1' : null;
		}
		if ( false !== strpos( $sql, "option_name LIKE 'widget" ) ) {
			// `seo_widgets`: fragmentos que hay en los widgets.
			foreach ( (array) ( $GLOBALS['t']['seo_widgets'] ?? array() ) as $snippet ) {
				if ( false !== strpos( $sql, $snippet ) ) {
					return '1';
				}
			}
			return null;
		}
		if ( false !== strpos( $sql, 'yoast' ) || false !== strpos( $sql, 'seopress' ) ) {
			// `seo_content`: fragmentos que hay en contenidos publicados; contesta si la consulta busca alguno.
			foreach ( (array) ( $GLOBALS['t']['seo_content'] ?? array() ) as $snippet ) {
				if ( false !== strpos( $sql, $snippet ) ) {
					return '1';
				}
			}
			if ( false !== strpos( $sql, 'post_content LIKE' ) || false !== strpos( $sql, '_elementor_data' ) ) {
				return null;
			}
		}
		if ( false !== strpos( $sql, '_seopress_robots_canonical' ) ) {
			return ! empty( $GLOBALS['t']['term_canonical'] ) ? '1' : null;
		}
		// Búsqueda de rutas del tema hijo (Full::child_references()): `refs` dice qué contesta cada columna.
		if ( preg_match( "/WHERE (post_content|meta_value|option_value) LIKE '%(.*?)%'/", $sql, $m ) ) {
			$kind                  = false !== strpos( $m[2], '%2F' ) ? 'url' : ( false !== strpos( $m[2], '\\' ) ? 'json' : 'plain' );
			$GLOBALS['t']['log'][] = 'refs:' . $m[1] . ':' . $kind;
			if ( 'option_value' === $m[1] ) {
				$GLOBALS['t']['last_option_sql'] = $sql;
				// `ref_option`: una opción con esa ruta; sale salvo que la consulta la excluya por nombre (`<>` o `NOT LIKE`).
				if ( isset( $GLOBALS['t']['ref_option'] ) ) {
					$name = (string) $GLOBALS['t']['ref_option'];
					preg_match_all( "/option_name NOT LIKE '([^']*)'/", $sql, $nl );
					foreach ( $nl[1] as $like ) {
						if ( preg_match( '/^' . str_replace( array( '%', '_' ), array( '.*', '.' ), preg_quote( stripslashes( $like ), '/' ) ) . '$/s', $name ) ) {
							return null;
						}
					}
					return false !== strpos( $sql, "option_name <> '" . $name . "'" ) ? null : $name;
				}
			}
			return $GLOBALS['t']['refs'][ $m[1] . ':' . $kind ] ?? $GLOBALS['t']['refs'][ $m[1] ] ?? null;
		}
		if ( ! preg_match( "/WHERE option_name = '([^']*)'/", $sql, $m ) ) {
			return null;
		}
		if ( isset( $rows[ $m[1] ] ) ) {
			return $rows[ $m[1] ];
		}
		// La base: la de `db_layer` o, sin ella, las mismas opciones (como la guarda WordPress: lo escalar tal cual, lo demás
		// serializado).
		$db = ! empty( $GLOBALS['t']['db_layer'] ) ? ( $GLOBALS['t']['db'][ blog() ] ?? array() ) : ( $GLOBALS['t']['options'][ blog() ] ?? array() );
		return array_key_exists( $m[1], $db ) ? ( is_scalar( $db[ $m[1] ] ) ? (string) $db[ $m[1] ] : serialize( $db[ $m[1] ] ) ) : null;
	}
}
$GLOBALS['wpdb'] = new Fake_Wpdb();

/* ---------------------------------------------------------------- Plugins que «se cargan» al activarlos */

const BACKUPS  = 'digitalisimo-backups/digitalisimo-backups.php';
const ELEMENTS = 'digitalisimo-elements/pro-elements.php';
const SEO      = 'digitalisimo-seo/digitalisimo-integrations.php';

/** Clases de cada plugin DIGITALÍSIMO: se definen sólo si el plugin estaba activo al empezar la petición. */
spl_autoload_register( static function ( $class ) {
	$loaded = (array) ( $GLOBALS['t']['loaded'] ?? array() );
	$groups = array(
		BACKUPS  => array( 'Digitalisimo_Backups_Jobs', 'Digitalisimo_Backups_Job_Store', 'Digitalisimo_Backups', 'Digitalisimo_Backups_Backuply_Import' ),
		SEO      => array( 'Digitalisimo_Integrations_RankMath_Import', 'Digitalisimo_Integrations_SEO', 'Digitalisimo_Integrations_Yoast_Import', 'Digitalisimo_Integrations_SEOPress_Import', 'Digitalisimo_Integrations_Redirections' ),
		ELEMENTS => array( 'Digitalisimo\\Elements\\Legacy\\Runner', 'Digitalisimo_Elements_Core', 'ElementorPro\\Modules\\ThemeBuilder\\Module' ),
	);
	foreach ( $groups as $file => $classes ) {
		if ( in_array( ltrim( $class, '\\' ), $classes, true ) && in_array( $file, $loaded, true ) ) {
			define_fakes( $file );
		}
	}
} );

function define_fakes( $file ) {
	static $done = array();
	if ( isset( $done[ $file ] ) ) {
		return;
	}
	$done[ $file ] = true;
	if ( BACKUPS === $file ) {
		eval( <<<'PHP'
final class Digitalisimo_Backups_Jobs {
	public static function spec( array $a ) { $GLOBALS['t']['specs'][] = $a; return $a; }
	public static function enqueue( array $spec ) {
		$GLOBALS['t']['log'][] = 'backup:enqueue';
		$GLOBALS['t']['job'] = array( 'id' => 'job1', 'status' => 'queued', 'ticks' => 0, 'progress' => array( 'percent' => 0 ), 'spec' => $spec );
		return array( 'duplicate' => false, 'job' => $GLOBALS['t']['job'] );
	}
	public static function schedule( $spawn = false ) {}
	public static function get( $id ) {
		// Con `job_vanishes`, el registro de trabajos ya retiró el trabajo terminado: sólo queda el historial.
		if ( ! empty( $GLOBALS['t']['job_vanishes'] ) && 'success' === ( $GLOBALS['t']['job']['status'] ?? '' ) ) { return null; }
		return $GLOBALS['t']['job'] ?? null;
	}
	public static function tick( $budget = null ) {
		$job = &$GLOBALS['t']['job'];
		if ( ++$job['ticks'] < 2 ) { $job['progress']['percent'] = 40; return array( 'result' => 'worked' ); }
		if ( ! empty( $GLOBALS['t']['backup_fails'] ) ) { $job['status'] = 'failed'; $job['error'] = array( 'message' => 'sin espacio en disco' ); return array( 'result' => 'worked' ); }
		$body = "PK\x03\x04" . str_repeat( 'x', 64 ) . "PK\x05\x06" . str_repeat( "\0", 18 );
		file_put_contents( TMP . '/store/backup-1.zip', $body );
		$job['status'] = 'success';
		$job['result'] = array( 'file' => 'backup-1.zip', 'size' => strlen( $body ), 'sha256' => hash( 'sha256', $body ) );
		update_option( 'digitalisimo_backups_history', array( array( 'date' => gmdate( 'Y-m-d H:i:s' ), 'file' => 'backup-1.zip', 'size' => strlen( $body ), 'sha256' => hash( 'sha256', $body ), 'policy' => 'pre-migration', 'backup_type' => 'full', 'origin' => 'created' ) ) );
		$GLOBALS['t']['log'][] = 'backup:success';
		return array( 'result' => 'worked' );
	}
}
final class Digitalisimo_Backups_Job_Store { public static function is_terminal( $job ) { return in_array( $job['status'] ?? '', array( 'success', 'failed', 'cancelled' ), true ); } }
final class Digitalisimo_Backups {
	public static function storage_directory() { return TMP . '/store'; }
	/** Como Backups: el lector de UpdraftPlus sólo se carga cuando se pide. */
	public static function load_updraft_import() {
		if ( ! class_exists( 'Digitalisimo_Backups_Updraft_Import', false ) ) {
			eval( 'final class Digitalisimo_Backups_Updraft_Import { public static function sources() { return array( array( "id" => "a" ), array( "id" => "b" ) ); } }' );
		}
	}
}
final class Digitalisimo_Backups_Backuply_Import { public static function sources() { return array(); } }
PHP
		);
	}
	if ( SEO === $file ) {
		eval( <<<'PHP'
final class Digitalisimo_Integrations_RankMath_Import {
	public static function detect() { return array( 'any' => true ); }
	public static function start() { $GLOBALS['t']['log'][] = 'rankmath:start'; update_option( 'rm_job', array( 'status' => 'running', 'started' => time() ) ); }
	public static function job() { return (array) get_option( 'rm_job', array() ); }
	public static function run_batch() {
		$job = self::job();
		$job['status'] = ! empty( $GLOBALS['t']['import_fails'] ) ? 'error' : 'done';
		$job['error'] = 'la tabla de redirecciones no se pudo leer';
		$job['done'] = array( 'posts' => 7, 'options' => 3 );
		update_option( 'rm_job', $job );
	}
}
final class Digitalisimo_Integrations_SEO {
	public static function import_legacy( array $sources, $after = 0, $limit = 0 ) { $GLOBALS['t']['log'][] = 'import_legacy:' . implode( ',', $sources ); return array( 'imported' => 4, 'found' => 2, 'next' => 0, 'done' => true ); }
}
/**
 * Importadores completos de Yoast y SEOPress (fases 1 y 2), como el de Rank Math: cola por lotes con su trabajo en una
 * opción. El primer lote trae ajustes y contenidos; el segundo, las redirecciones (con `<nombre>_fails`, se detiene ahí
 * con error: una importación que falla a la mitad). Lo que no tiene destino va a sus notas; retire_gaps() contesta
 * `<nombre>_after[sitio]` (lo que cambiaría al retirarlo).
 */
trait Fake_Seo_Import {
	/** Con `<nombre>_empty[sitio]`, ese sitio no tiene datos suyos. */
	public static function detect() { return array( 'any' => empty( $GLOBALS['t'][ static::NAME . '_empty' ][ blog() ] ) ); }
	/**
	 * Como los de verdad: el trabajo lleva su propia hora (`clock_skew`: un reloj que va atrás respecto de Migrar) y se
	 * encola en el cron del importador, que también vuelve a programar cada lote.
	 */
	public static function start( $force = false ) { $GLOBALS['t']['log'][] = static::NAME . ':start:' . blog(); update_option( static::NAME . '_job', array( 'status' => 'running', 'phase' => 'options', 'started' => time() - (int) ( $GLOBALS['t']['clock_skew'] ?? 0 ), 'done' => array(), 'notes' => array() ) ); wp_schedule_single_event( time(), static::HOOK ); }
	public static function job() { return (array) get_option( static::NAME . '_job', array() ); }
	/** ¿Ve el importador su plugin activo aquí? Por la ruta exacta (con `<nombre>_blind`, nunca: un importador que no lo reconoce). */
	public static function source_active() {
		if ( ! empty( $GLOBALS['t'][ static::NAME . '_blind' ] ) ) { return false; }
		return (bool) array_intersect( static::FILES, array_merge( (array) get_option( 'active_plugins', array() ), array_keys( (array) ( $GLOBALS['t']['site']['active_sitewide_plugins'] ?? array() ) ) ) );
	}
	public static function run_batch() {
		$job = self::job();
		if ( 'running' !== ( $job['status'] ?? '' ) ) { return; }
		wp_schedule_single_event( time() + 180, static::HOOK );
		$GLOBALS['t']['log'][] = static::NAME . ':batch:' . blog();
		if ( 'options' === $job['phase'] ) {
			$job['phase'] = 'redirections';
			$job['done']  = array( 'options' => 3, 'posts' => 5 );
			$GLOBALS['t']['imported'][ static::NAME ][ blog() ] = ( $GLOBALS['t']['imported'][ static::NAME ][ blog() ] ?? 0 ) + 1;
		} elseif ( ! empty( $GLOBALS['t'][ static::NAME . '_fails' ] ) ) {
			$job['status'] = 'error';
			$job['error']  = 'la tabla de redirecciones no se pudo escribir';
		} else {
			$job['status']                = 'done';
			$job['done']['redirections'] = 2;
			$job['notes']                 = array( 'already_imported' => array( 'count' => 3 ), static::REVIEW => array( 'count' => 1 ) );
			// Con su plugin desactivado, sus ajustes no se importan (pueden ser viejos), como los de verdad.
			if ( ! self::source_active() ) { $job['notes']['options_stale'] = array( 'count' => 1 ); }
			foreach ( (array) ( $GLOBALS['t'][ static::NAME . '_notes' ] ?? array() ) as $code => $count ) { $job['notes'][ $code ] = array( 'count' => $count ); }
			wp_clear_scheduled_hook( static::HOOK );
		}
		update_option( static::NAME . '_job', $job );
	}
	public static function note_labels() { return array( 'already_imported' => 'Contenidos ya importados.', 'redirect_existing' => 'Redirecciones ya importadas antes.', 'robots_kept' => 'Contenidos con robots propios distintos.', 'options_stale' => 'Ajustes viejos sin importar.', static::REVIEW => static::REVIEW_LABEL ); }
	public static function retire_gaps() { $GLOBALS['t']['log'][] = static::NAME . ':gaps:' . blog(); return (array) ( $GLOBALS['t'][ static::NAME . '_after' ][ blog() ] ?? array() ); }
}
/** Una redirección importada de muestra (`sample_redirect`) que Migrar pide después de retirar el plugin de antes. */
final class Digitalisimo_Integrations_Redirections { public static function sample_imported( array $origins ) { return $GLOBALS['t']['sample_redirect'] ?? null; } public static function refresh_index() { $GLOBALS['t']['log'][] = 'refresh_index:' . blog(); } }
final class Digitalisimo_Integrations_Yoast_Import { use Fake_Seo_Import; const NAME = 'yoast'; const HOOK = 'digitalisimo_seo_yoast_batch'; const FILES = array( 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' ); const REVIEW = 'ahrefs_verify'; const REVIEW_LABEL = 'Código de verificación de Ahrefs: pásalo a «Otras etiquetas» como ahrefs-site-verification|código.'; }
final class Digitalisimo_Integrations_SEOPress_Import { use Fake_Seo_Import; const NAME = 'seopress'; const HOOK = 'digitalisimo_seo_seopress_batch'; const FILES = array( 'wp-seopress/seopress.php', 'wp-seopress-pro/seopress-pro.php' ); const REVIEW = 'other_verify'; const REVIEW_LABEL = 'Códigos de verificación sin campo propio (Seznam o Facebook): pásalos a «Otras etiquetas».'; }
PHP
		);
	}
	if ( ELEMENTS === $file ) {
		eval( <<<'PHP'
namespace ElementorPro\Modules\ThemeBuilder { class Module {} }
namespace {
	final class Digitalisimo_Elements_Core { public static function dir() { return TMP . '/core/'; } public static function version() { return '3.30.0'; } }
}
namespace Digitalisimo\Elements\Legacy {
	/** Tarea de contenido simulada: desactiva la familia de Elementor (y pide una petición nueva) y después convierte. */
	final class Runner {
		const FAMILY = array( 'elementor/elementor.php', 'bdthemes-element-pack/bdthemes-element-pack.php' );
		public static function load() {}
		public static function requirements() { return null; }
		public static function state() { $s = get_option( 'fake_runner_job', null ); return is_array( $s ) ? $s : null; }
		public static function report() { $r = get_option( 'fake_runner_report', null ); return is_array( $r ) ? $r : null; }
		public static function has_pending( $report ) { return ! empty( $report['report']['ep_needed'] ); }
		public static function render_network( $job ) { return ''; }
		public static function network_state() { $j = get_site_option( 'fake_net_job', null ); return is_array( $j ) ? $j : null; }
		/** Red: desactiva la familia de Elementor (en la red y en cada sitio) y, con `net_stuck`, nunca termina. */
		public static function network_start( $capable = null ) {
			$GLOBALS['t']['log'][] = 'content:network_start';
			deactivate_plugins( array_values( array_intersect( self::FAMILY, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) ) ), false, true );
			foreach ( array( 1, 2 ) as $id ) {
				switch_to_blog( $id );
				deactivate_plugins( array_values( array_intersect( self::FAMILY, (array) get_option( 'active_plugins', array() ) ) ) );
				restore_current_blog();
			}
			update_site_option( 'fake_net_job', array( 'started' => time(), 'done' => false, 'sites' => array( 1, 2 ) ) );
			return array();
		}
		public static function network_release() { return (array) self::network_state(); }
		public static function network_pending_sites( $job ) { return array(); }
		public static function network_summary( $finish = true ) {
			$job = self::network_state();
			if ( ! $job || ! empty( $GLOBALS['t']['net_stuck'] ) ) { return (array) $job; }
			foreach ( array( 1, 2 ) as $id ) {
				switch_to_blog( $id );
				update_option( 'fake_runner_report', array( 'done' => true, 'run' => 'red', 'finished' => time(), 'report' => array( 'ep_needed' => false, 'late_kept' => false, 'blocked' => array(), 'failed' => array(), 'review' => array() ) ) );
				restore_current_blog();
			}
			$job['done'] = true;
			update_site_option( 'fake_net_job', $job );
			$GLOBALS['t']['log'][] = 'content:done';
			return $job;
		}

		public static function render( $state ) { return '<p>contenido</p>'; }
		/** Partes del informe para el de la tarea completa: con `content_attention`, un asunto pendiente. */
		public static function report_parts( array $state, $where = 'site', $level = 3, $plugins = false ) {
			$attention = ! empty( $GLOBALS['t']['content_attention'] ) ? array( 'Revisa <a href="#">Portada</a>.' ) : array();
			return array( 'summary' => 'contenido convertido', 'plugins' => '', 'attention' => $attention, 'detail' => '<p>detalle del contenido</p>', 'pending' => (bool) $attention );
		}
		public static function network_parts( $job, $where = 'site', $level = 3, $plugins = false ) {
			return array( 'summary' => 'contenido de la red', 'plugins' => '', 'attention' => array(), 'detail' => '<p>detalle de la red</p>', 'pending' => false );
		}
		public static function site_step( $start = false, $budget = null, $capable = null, $run = '' ) {
			$GLOBALS['t']['runner_calls'] = (int) ( $GLOBALS['t']['runner_calls'] ?? 0 ) + 1;
			$job = self::state();
			if ( $start && ! $job ) { $job = array( 'stage' => 'deactivate', 'run' => $run ); }
			if ( ! $job ) { return array( 'idle' => true ); }
			if ( 'deactivate' === $job['stage'] ) {
				deactivate_plugins( array_values( array_intersect( self::FAMILY, (array) get_option( 'active_plugins', array() ) ) ) );
				$job['stage'] = 'convert';
				$job['deactivated_at'] = microtime( true );
				update_option( 'fake_runner_job', $job );
				return $job + array( 'pause' => true );
			}
			$report = array( 'done' => true, 'run' => $run, 'finished' => time(), 'report' => array( 'ep_needed' => ! empty( $GLOBALS['t']['ep_needed'] ), 'late_kept' => false, 'blocked' => array(), 'failed' => array(), 'review' => array() ) );
			if ( ! empty( $GLOBALS['t']['porto_state'] ) ) {
				// La etapa «porto» de la tarea de contenido: cabecera, pie y tienda en borrador, con la dirección del sitio.
				update_option( 'digitalisimo_porto_converted', $GLOBALS['t']['porto_state'] );
				foreach ( array( 'header' => 'header', 'footer' => 'footer', 'shop' => 'product-archive' ) as $piece => $type ) {
					$id                                  = (int) $GLOBALS['t']['porto_state'][ $piece ];
					$GLOBALS['t']['post_status'][ $id ] = 'draft';
					$GLOBALS['t']['post_meta'][ $id ]   = array( '_digitalisimo_porto_made' => $type, '_elementor_data' => '[{"id":"s1","elType":"section"}]' );
				}
				$GLOBALS['t']['log'][] = 'content:porto';
			}
			update_option( 'fake_runner_report', $report );
			delete_option( 'fake_runner_job' );
			$GLOBALS['t']['log'][] = 'content:done';
			return $report;
		}
	}
	/** `--run --network` de siempre: cada sitio en su proceso (aquí sólo cuenta las rondas). */
	final class Cli {
		public static function network_content() { $GLOBALS['t']['net_rounds'] = (int) ( $GLOBALS['t']['net_rounds'] ?? 0 ) + 1; }
	}
}
PHP
		);
	}
}

/* ---------------------------------------------------------------- Sitio de partida */

function plugin( $file, $name ) {
	$GLOBALS['t']['plugins'][ $file ] = array( 'Name' => $name, 'Version' => '1.0', 'Author' => '' );
	@mkdir( dirname( WP_PLUGIN_DIR . '/' . $file ), 0777, true );
	file_put_contents( WP_PLUGIN_DIR . '/' . $file, '<?php' );
}

$GLOBALS['t'] = array( 'options' => array(), 'plugins' => array(), 'themes' => array(), 'log' => array(), 'transients' => array() );
plugin( 'elementor/elementor.php', 'Elementor' );
plugin( 'bdthemes-element-pack/bdthemes-element-pack.php', 'Element Pack Pro' );
plugin( 'seo-by-rank-math/rank-math.php', 'Rank Math SEO' );
plugin( 'updraftplus/updraftplus.php', 'UpdraftPlus - Backup/Restore' );
plugin( 'digitalisimo-migration/digitalisimo-migration.php', 'DIGITALÍSIMO Migración' );
update_option( 'active_plugins', array_keys( $GLOBALS['t']['plugins'] ) );
$GLOBALS['t']['themes'] = array( 'hello-elementor' => array( 'Name' => 'Hello Elementor' ) );
update_option( 'template', 'hello-elementor' );
update_option( 'stylesheet', 'hello-elementor' );

$entries = array();
foreach ( array( 'digitalisimo-backups' => '1.0.81', 'digitalisimo-elements' => '4.3.0.187', 'digitalisimo-seo' => '1.0.254', 'digitalisimo-tools' => '1.0.48' ) as $slug => $version ) {
	$entries[ $slug ] = array( 'version' => $version, 'url' => 'https://github.com/danbutanda/digitalisimo-plugin/releases/download/v2026.11.18.999/' . $slug . '-' . $version . '.zip' );
}
set_site_transient( 'digitalisimo_plugins_manifest', array( 'plugins' => $entries, 'themes' => array( 'digitalisimo-theme' => array( 'version' => '1.0.1', 'url' => 'https://github.com/danbutanda/digitalisimo-plugin/releases/download/v2026.11.18.999/digitalisimo-theme-1.0.1.zip' ) ) ) );

require DIGITALISIMO_MIGRATION_DIR . 'includes/class-full.php';

use Digitalisimo\Migration\Front;
use Digitalisimo\Migration\Full;
use Digitalisimo\Migration\Packages;
use Digitalisimo\Migration\Replacements;

Packages::$installer = static function ( $slug, $package, $type ) {
	$GLOBALS['t']['log'][] = 'install:' . $slug;
	if ( ( $GLOBALS['t']['collide_on_install'] ?? '' ) === $slug ) {
		// La caché compartida empieza a dar el `home` de otro sitio justo después de instalar (antes de activar).
		$GLOBALS['t']['ext_cache'] = true;
		update_option( 'home', 'https://digitalisimo.lat' );
		$GLOBALS['t']['collided_at'] = count( $GLOBALS['t']['log'] );
	}
	if ( in_array( $slug, (array) ( $GLOBALS['t']['install_fails'] ?? array() ), true ) ) {
		return new WP_Error( 'x', 'el ZIP no se pudo descargar' );
	}
	if ( 'theme-update' === $type ) {
		exec( 'rm -rf ' . escapeshellarg( TMP . '/upgrade' ) ); // Como WP_Upgrader::unpack_package(): vacía wp-content/upgrade/.
	}
	if ( 'theme-update' === $type && in_array( 'theme-update', (array) ( $GLOBALS['t']['install_fails'] ?? array() ), true ) ) {
		// WordPress restaura la copia anterior (temp_backup): la carpeta queda como estaba.
		return new WP_Error( 'x', 'la descarga del paquete falló' );
	}
	if ( 'theme' === $type || 'theme-update' === $type ) {
		$GLOBALS['t']['themes'][ $slug ] = array( 'Name' => 'DIGITALÍSIMO', 'UpdateURI' => Replacements::THEME_URI, 'Version' => preg_replace( '/^.*-(\d+(?:\.\d+)+)\.zip$/', '$1', $package ) );
		if ( empty( $GLOBALS['t']['old_theme'] ) ) {
			@mkdir( TMP . '/themes/' . $slug . '/inc', 0777, true );
			copy( dirname( __DIR__ ) . '/digitalisimo-theme/inc/child.php', TMP . '/themes/' . $slug . '/inc/child.php' );
		}
		return true;
	}
	plugin( Replacements::own_file( $slug ), Replacements::own_label( $slug ) );
	// La versión del paquete; una actualización (`plugin-update`) deja cargado su código nuevo (`on_update`).
	$GLOBALS['t']['plugins'][ Replacements::own_file( $slug ) ]['Version'] = preg_replace( '/^.*-(\d+(?:\.\d+)+)\.zip$/', '$1', $package );
	if ( 'plugin-update' === $type ) {
		// Como Plugin_Upgrader::upgrade() (`deactivate_plugin_before_upgrade`, fuera de WP-Cron): lo desactiva antes de
		// sustituirlo, en el sitio y, si lo estaba, en toda la red, sin sus ganchos.
		$file = Replacements::own_file( $slug );
		$GLOBALS['t']['log'][] = 'upgrader_deactivate:' . $file;
		update_option( 'active_plugins', array_values( array_diff( (array) get_option( 'active_plugins', array() ), array( $file ) ) ) );
		unset( $GLOBALS['t']['site']['active_sitewide_plugins'][ $file ] );
		if ( isset( $GLOBALS['t']['on_update'][ $slug ] ) ) {
			( $GLOBALS['t']['on_update'][ $slug ] )();
		}
	}
	return true;
};
/** Tools se carga (sus filtros, con la vía de Migrar) al activarlo, como en la petición siguiente de un sitio real. */
$GLOBALS['t']['on_activate'][ Full::TOOLS_FILE ] = static function () {
	if ( ! has_filter( 'digitalisimo_tools_php_activate_import' ) ) {
		tools_auto();
	}
};
/** Tools instalado en disco (versión $version) y activo, con sólo su importación (sin la vía de Migrar) si $old. */
function tools_installed( $version = '1.0.40', $old = true ) {
	plugin( Full::TOOLS_FILE, 'DIGITALÍSIMO Tools' );
	$GLOBALS['t']['plugins'][ Full::TOOLS_FILE ]['Version'] = $version;
	$old ? tools_here() : tools_auto();
}
$page = '<html><head><title>T</title></head><body><header>Vivero Las Flores</header><main>Plantas de interior, macetas artesanales y envíos a toda la ciudad cada semana</main><footer>Contacto, horarios y sucursales del vivero</footer></body></html>';
/**
 * La portada de cada sitio (el 2 vive en /dos): enlaza la hoja del tema activo de ese sitio. Modos: `break` (error con el
 * tema propio), `maintenance` (todas las URL dan la misma página), `cached` (siempre el HTML de antes, con Hello) y
 * `changed` (otro texto, como un sitio ya migrado que se ve distinto).
 */
Front::$fetcher = static function ( $url ) use ( $page ) {
	$GLOBALS['t']['fetched'][] = (string) $url;
	// `break_with_snippet`: con el PHP del hijo activo en Tools y el tema propio, la portada da un 500.
	if ( ! empty( $GLOBALS['t']['break_with_snippet'] ) && ! empty( $GLOBALS['t']['snippet_on'] ) && 'digitalisimo-theme' === (string) get_blog_option( false !== strpos( $url, '/dos' ) ? 2 : 1, 'stylesheet' ) ) {
		return array( 500, '<p>There has been a critical error on this website.</p>' );
	}
	// `die_in_template`: la petición muere (tiempo agotado) tomando la huella de la vista de page-contacto.php.
	if ( ! empty( $GLOBALS['t']['die_in_template'] ) && false !== strpos( $url, 'contacto' ) ) {
		unset( $GLOBALS['t']['die_in_template'] );
		$GLOBALS['t']['dead_job']  = get_option( Full::JOB );
		$GLOBALS['t']['dead_snip'] = ! empty( $GLOBALS['t']['snippet_on'] );
		$GLOBALS['t']['log'][]     = 'died_in_template';
		throw new RuntimeException( 'la petición murió (tiempo agotado) comparando plantillas' );
	}
	$blog  = false !== strpos( $url, '/dos' ) ? 2 : 1;
	if ( ! empty( $GLOBALS['t']['fail_in_theme_stage'] ) && 'theme' === ( Full::load( false )['stage'] ?? '' ) ) {
		return new WP_Error( 'x', 'sin respuesta' );
	}
	$theme = ! empty( $GLOBALS['t']['cached'] ) ? 'hello-elementor' : (string) get_blog_option( $blog, 'stylesheet' );
	if ( ! empty( $GLOBALS['t']['needs_child_dir'] ) && 'digitalisimo-theme' === $theme && ! is_dir( TMP . '/themes/' . $GLOBALS['t']['needs_child_dir'] ) ) {
		return array( 500, '<p>There has been a critical error on this website.</p>' ); // Sin la carpeta del hijo, algo se rompe.
	}
	if ( ! empty( $GLOBALS['t']['rest_broken'] ) && false !== strpos( $url, 'wp-json' ) && 'digitalisimo-theme' === $theme ) {
		return array( 500, '<p>There has been a critical error on this website.</p>' );
	}
	if ( ! empty( $GLOBALS['t']['own_breaks_after_update'] ) && 'digitalisimo-theme' === $theme && 1 === $blog && '1.0.1' === ( $GLOBALS['t']['themes']['digitalisimo-theme']['Version'] ?? '' ) ) {
		return array( 500, '<p>There has been a critical error on this website.</p>' );
	}
	if ( ! empty( $GLOBALS['t']['pause_in_theme_stage'] ) && 'theme' === ( Full::load( false )['stage'] ?? '' ) ) {
		$GLOBALS['t']['paused'] = true; // El fragmento se pausa mientras se toman las huellas de justo antes.
	}
	if ( 'digitalisimo-theme' === $theme && ! empty( $GLOBALS['t']['pause_on_switch'] ) ) {
		$GLOBALS['t']['paused'] = true; // El guardián de Tools lo pausa en la primera petición con el tema propio.
	}
	if ( 'digitalisimo-theme' === $theme && ! empty( $GLOBALS['t']['warm_break'] ) ) {
		$GLOBALS['t']['warm_break'] = false; // Sólo la primera petición con el tema propio falla; las demás responden.
		return array( 500, '<p>There has been a critical error on this website.</p>' );
	}
	if ( ! empty( $GLOBALS['t']['verify_throws'] ) && 'digitalisimo-theme' === $theme ) {
		throw new RuntimeException( 'la comprobación se cortó' );
	}
	if ( ! empty( $GLOBALS['t']['break'] ) && 'digitalisimo-theme' === $theme ) {
		return array( 500, '<p>There has been a critical error on this website.</p>' );
	}
	if ( ! empty( $GLOBALS['t']['maintenance'] ) ) {
		return array( 200, '<html><body><h1>Volvemos pronto</h1><p>Estamos haciendo mejoras en el sitio web</p></body></html>' );
	}
	if ( ! empty( $GLOBALS['t']['fatal_text'] ) && false === strpos( $url, 'sobre' ) ) {
		$page = str_replace( '<main>', '<main>Cómo arreglar un Fatal error en WordPress. ', $page ); // Una entrada, no un error.
	}
	if ( ! empty( $GLOBALS['t']['minified'] ) ) {
		// HTML minificado: cada palabra del contenido en su propia etiqueta, sin espacios entre ellas.
		$page = (string) preg_replace_callback( '#<main>(.*?)</main>#', static function ( $m ) {
			return '<main><span>' . str_replace( ' ', '</span><span>', $m[1] ) . '</span></main>';
		}, $page );
	}
	if ( ! empty( $GLOBALS['t']['footer_lost'] ) && 'digitalisimo-theme' === $theme ) {
		// El pie que pinta el tema propio ya no es el de Porto (sólo queda «Contacto»): el resto de la página sigue igual.
		$page = str_replace( '<footer>Contacto, horarios y sucursales del vivero</footer>', '<footer>Contacto</footer>', $page );
	}
	$body = ! empty( $GLOBALS['t']['changed'] ) ? str_replace( 'Plantas de interior, macetas artesanales y envíos a toda la ciudad cada semana', 'Página distinta con otro contenido completamente nuevo y ajeno', $page ) : $page;
	// Cada página tiene además su propio texto (si no, todas iguales parecerían una página de mantenimiento).
	$own  = false !== strpos( $url, 'sobre' ) ? 'Conoce nuestra historia familiar' : 'Bienvenidos a la portada principal';
	$body = str_replace( '<footer>', '<section>' . $own . '</section><footer>', $body );
	// Hojas como las imprime WordPress: las de Hello (o su equivalente del tema propio), las del hijo (que el tema propio
	// vuelve a cargar desde su carpeta si `carry`), una del constructor (`drop_sheet` la quita tras el cambio), el CSS
	// adicional y la clase del kit.
	$own_theme = 'digitalisimo-theme' === $theme;
	$sheets    = $own_theme ? '<link rel=\'stylesheet\' id=\'digitalisimo-theme-parity-reset-css\' href=\'http://example.test/wp-content/themes/digitalisimo-theme/assets/css/parity/reset.css?ver=1\' media=\'all\' />' : '<link rel=\'stylesheet\' id=\'hello-elementor-css\' href=\'http://example.test/wp-content/themes/hello-elementor/assets/css/reset.css?ver=3.5.1\' media=\'all\' />';
	$child     = (string) ( $GLOBALS['t']['child_sheet'] ?? '' );
	if ( '' !== $child && ( $child === $theme || ( $own_theme && ! empty( $GLOBALS['t']['carry'] ) ) ) ) {
		$sheets .= '<link rel=\'stylesheet\' id=\'hello-elementor-child-style-css\' href=\'http://example.test/wp-content/themes/' . $child . '/style.css?ver=2.0.0\' media=\'all\' />';
	}
	if ( ! ( $own_theme && ! empty( $GLOBALS['t']['drop_sheet'] ) ) ) {
		$sheets .= '<link rel=\'stylesheet\' id=\'elementor-post-5-css\' href=\'http://example.test/wp-content/uploads/elementor/css/post-5.css?ver=1\' media=\'all\' />';
	}
	if ( 'porto' === (string) get_blog_option( $blog, 'template' ) ) {
		// Lo que imprime Porto: sus estilos generados, su hoja y su bloque de estilo (con el tema propio ya no están).
		$sheets .= '<link rel=\'stylesheet\' id=\'porto-dynamic-style-css\' href=\'http://example.test/wp-content/uploads/porto_styles/dynamic_style.css?ver=1\' media=\'all\' /><link rel=\'stylesheet\' id=\'styles-child-css\' href=\'http://example.test/wp-content/themes/' . $theme . '/style.css?ver=1\' media=\'all\' /><style id="porto-style-inline-css">.x{}</style>';
	}
	$sheets .= '<style id="wp-custom-css">.tp{color:blue}</style>';
	$body    = str_replace( '<body>', '<body class="home elementor-kit-5">', $body );
	// Revisión crítica 3: `cat_fatal_without_yoast` (sólo la categoría da un error crítico sin Yoast),
	// `all_fatal_without_yoast` (todo el sitio), `count_fetch` y `slow_fetch` (el cursor de A9) y `stale_without_yoast`
	// (sin Yoast, la respuesta no trae el eco de la comprobación: viene de una caché).
	$yoast_on = in_array( 'wordpress-seo/wp-seo.php', (array) get_blog_option( $blog, 'active_plugins' ), true );
	if ( ! empty( $GLOBALS['t']['count_fetch'] ) ) {
		$GLOBALS['t']['log'][] = 'fetch:' . ( Full::load( ! empty( $GLOBALS['t']['multisite'] ) )['stage'] ?? '?' ) . ':' . $url;
	}
	if ( ! empty( $GLOBALS['t']['slow_fetch'] ) ) {
		usleep( (int) $GLOBALS['t']['slow_fetch'] );
	}
	if ( ( ! empty( $GLOBALS['t']['cat_fatal_without_yoast'] ) && false !== strpos( $url, 'categoria' ) || ! empty( $GLOBALS['t']['all_fatal_without_yoast'] ) ) && ! $yoast_on ) {
		return array( 500, '<p>There has been a critical error on this website.</p>' );
	}
	// `head_noindex`: sin Yoast activo, el <head> sale con noindex (DIGITALÍSIMO SEO apagado a medias, por ejemplo); con
	// `head_noindex_always`, también después de volver a activarlo. `yoast_cached`: el comentario de Yoast sigue en el HTML
	// (una caché de página de antes). `no_head_in_plan`: en el plan, la página llega sin <head> que comparar.
	$plan_stage = 'plan' === ( Full::load( ! empty( $GLOBALS['t']['multisite'] ) )['stage'] ?? '' );
	if ( ( ! empty( $GLOBALS['t']['head_noindex'] ) && ! in_array( 'wordpress-seo/wp-seo.php', (array) get_blog_option( $blog, 'active_plugins' ), true ) ) || ( ! empty( $GLOBALS['t']['head_noindex_always'] ) && ! $plan_stage ) ) {
		$sheets .= '<meta name="robots" content="noindex, nofollow">';
	}
	if ( ! empty( $GLOBALS['t']['yoast_cached'] ) ) {
		$sheets .= '<!-- This site is optimized with the Yoast SEO plugin v28.9 -->';
	}
	if ( ! empty( $GLOBALS['t']['no_head_in_plan'] ) && $plan_stage ) {
		return array( 200, str_replace( array( '<head><title>T</title></head>' ), '', $body ) );
	}
	$html = str_replace( '<head>', '<head><link rel="stylesheet" href="http://example.test/wp-content/themes/' . $theme . '/style.css">' . $sheets, $body );
	return ! empty( $GLOBALS['t']['stale_without_yoast'] ) && ! $yoast_on && false !== strpos( $html, '<title>' ) ? array( 200, $html, 'stale' ) : array( 200, $html );
};

/** Doble de WP-CLI: error() lanza, runcommand() anota el proceso que se relanzaría. */
function fake_wp_cli() {
	define( 'WP_CLI', true );
	eval( 'final class WP_CLI {
		public static function log( $m ) {}
		public static function success( $m ) { $GLOBALS["t"]["cli_done"] = $m; }
		public static function error( $m ) { throw new RuntimeException( $m ); }
		public static function runcommand( $command, $options = array() ) { $GLOBALS["t"]["relaunch"][] = $command; }
	}' );
}

/** «Procesos» de WP-CLI sucesivos: cada uno con el `--run-id` que le pasó el anterior. Devuelve el error, si lo hubo. */
function cli_processes( $network, $max = 30 ) {
	$run = '';
	for ( $i = 0; $i < $max && empty( $GLOBALS['t']['cli_done'] ); $i++ ) {
		usleep( 2000 );
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
		$GLOBALS['t']['loaded']        = loaded_now();
		$before                        = count( $GLOBALS['t']['relaunch'] ?? array() );
		try {
			Full::cli( $network, $run );
		} catch ( RuntimeException $e ) {
			return $e->getMessage();
		}
		if ( count( $GLOBALS['t']['relaunch'] ?? array() ) === $before ) {
			break;
		}
		$run = preg_match( '/--run-id=(\S+)/', end( $GLOBALS['t']['relaunch'] ), $m ) ? $m[1] : '';
	}
	return '';
}

/** Red de dos sitios: Element Pack, Elementor y UpdraftPlus en toda la red; Rank Math y Hello en cada sitio. */
function make_network() {
	$GLOBALS['t']['multisite'] = true;
	$GLOBALS['t']['site']['active_sitewide_plugins'] = array_fill_keys( array( 'elementor/elementor.php', 'bdthemes-element-pack/bdthemes-element-pack.php', 'updraftplus/updraftplus.php', 'digitalisimo-migration/digitalisimo-migration.php' ), 1 );
	foreach ( array( 1, 2 ) as $id ) {
		$GLOBALS['t']['options'][ $id ]['active_plugins'] = array( 'seo-by-rank-math/rank-math.php' );
		$GLOBALS['t']['options'][ $id ]['template']       = 'hello-elementor';
		$GLOBALS['t']['options'][ $id ]['stylesheet']     = 'hello-elementor';
	}
	$GLOBALS['t']['site']['digitalisimo_plugins_manifest_unused'] = 1;
}

/** Plugins cargados al empezar una petición: los activos en el sitio y en toda la red. */
function loaded_now() {
	return array_merge( (array) get_option( 'active_plugins', array() ), array_keys( (array) ( $GLOBALS['t']['site']['active_sitewide_plugins'] ?? array() ) ) );
}

/**
 * Una petición nueva: carga los plugins activos y avanza la tarea. Con `slow_boot`, WordPress tarda 3,5 s en arrancar:
 * la petición empieza después del último cambio de plugins (como en la realidad) y la tarea trabaja 3,5 s más tarde.
 */
function request( $start = false, $run = 'clic1' ) {
	$GLOBALS['t']['log'][] = 'request';
	usleep( 2000 );
	$boot = ! empty( $GLOBALS['t']['slow_boot'] ) ? 3.5 : 0.0;
	if ( $boot ) {
		$job     = get_option( Full::JOB );
		$changed = is_array( $job ) ? (float) ( $job['changed_at'] ?? 0 ) : 0.0;
		while ( microtime( true ) - $boot <= $changed ) {
			usleep( 100000 );
		}
	}
	$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true ) - $boot;
	$GLOBALS['t']['loaded']        = loaded_now();
	return Full::step( ! empty( $GLOBALS['t']['multisite'] ), $start, $GLOBALS['t']['budget'] ?? 30, $run );
}

/** Pulsa Migrar y sigue pidiendo pasos (como migrate.js) hasta terminar. */
function drive( $max = 80, $until = null ) {
	$state = request( true );
	for ( $i = 0; $i < $max && empty( $state['done'] ); $i++ ) {
		if ( null !== $until && $until === ( $state['stage'] ?? '' ) ) {
			return $state;
		}
		$state = request();
	}
	return $state;
}

/** El sitio usa otro plugin SEO en lugar de Rank Math: se quita Rank Math y se instalan y activan $plugins (archivo => nombre). */
function seo_plugins( array $plugins, $active = true ) {
	unset( $GLOBALS['t']['plugins']['seo-by-rank-math/rank-math.php'] );
	update_option( 'active_plugins', array_values( array_diff( (array) get_option( 'active_plugins', array() ), array( 'seo-by-rank-math/rank-math.php' ) ) ) );
	foreach ( $plugins as $file => $name ) {
		plugin( $file, $name );
	}
	if ( $active ) {
		update_option( 'active_plugins', array_merge( (array) get_option( 'active_plugins', array() ), array_keys( $plugins ) ) );
	}
}
const YOAST    = array( 'wordpress-seo/wp-seo.php' => 'Yoast SEO', 'wordpress-seo-premium/wp-seo-premium.php' => 'Yoast SEO Premium' );
const SEOPRESS = array( 'wp-seopress/seopress.php' => 'SEOPress', 'wp-seopress-pro/seopress-pro.php' => 'SEOPress PRO' );

function active( $file ) { return in_array( $file, (array) get_option( 'active_plugins', array() ), true ); }
function installed_now( $file ) { return isset( $GLOBALS['t']['plugins'][ $file ] ); }
function logged( $prefix ) {
	return array_values( array_filter( $GLOBALS['t']['log'], static function ( $line ) use ( $prefix ) {
		return 0 === strpos( $line, $prefix );
	} ) );
}
function position( $line ) { $at = array_search( $line, $GLOBALS['t']['log'], true ); return false === $at ? -1 : $at; }
function nothing_deleted() {
	check( ! logged( 'delete' ), 'No se borra nada: ' . implode( ', ', logged( 'delete' ) ) );
}

/* ---------------------------------------------------------------- Escenarios */

switch ( $scenario ) {
	case 'unit':
		// Mapa: familia de Elementor por Retire, Rank Math con su PRO en una fila, Yoast con Premium y SEOPress con PRO también
		// (fase 2b: los reemplaza DIGITALÍSIMO SEO con sus importadores completos), AIOSEO sin reemplazo.
		$rows = Replacements::rows(
			array(
				'seo-by-rank-math/rank-math.php'         => array( 'Name' => 'Rank Math SEO' ),
				'seo-by-rank-math-pro/rank-math-pro.php' => array( 'Name' => 'Rank Math SEO PRO' ),
				'wordpress-seo/wp-seo.php'               => array( 'Name' => 'Yoast SEO' ),
				'wordpress-seo-premium/wp-seo-premium.php' => array( 'Name' => 'Yoast SEO Premium' ),
				'all-in-one-seo-pack/all_in_one_seo_pack.php' => array( 'Name' => 'All in One SEO' ),
				'wp-seopress/seopress.php'               => array( 'Name' => 'SEOPress' ),
				'wp-seopress-pro/seopress-pro.php'       => array( 'Name' => 'SEOPress PRO' ),
				'updraftplus/updraftplus.php'            => array( 'Name' => 'UpdraftPlus - Backup/Restore' ),
				'backuply/backuply.php'                  => array( 'Name' => 'Backuply' ),
				'otro/rank-math.php'                     => array( 'Name' => 'Rank Math SEO' ),
				'mi-plugin/backuply.php'                 => array( 'Name' => 'Mi copia' ),
			),
			array( 'elementor/elementor.php' => array( 'group' => 'core', 'label' => 'Elementor' ), 'bdthemes-element-pack/bdthemes-element-pack.php' => array( 'group' => 'element-pack', 'label' => 'Element Pack Pro' ), 'bdthemes-element-pack-addon/bdthemes-element-pack-addon.php' => array( 'group' => 'element-pack', 'label' => 'Element Pack Addon' ) )
		);
		check( array( 'elementor', 'element-pack', 'rank-math', 'yoast', 'aioseo', 'seopress', 'updraftplus', 'backuply' ) === array_keys( $rows ), 'Filas del mapa: ' . implode( ',', array_keys( $rows ) ) );
		check( 2 === count( $rows['element-pack']['files'] ) && 'content' === $rows['element-pack']['delete'], 'Element Pack y su Addon en una fila, borrables tras el contenido.' );
		check( 2 === count( $rows['rank-math']['files'] ) && 'digitalisimo-seo' === $rows['rank-math']['by'] && 'import' === $rows['rank-math']['delete'], 'Rank Math con su PRO en una fila (y no la copia en otra carpeta).' );
		check( array( 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' ) === array_keys( $rows['yoast']['files'] ) && 'digitalisimo-seo' === $rows['yoast']['by'] && 'seo_yoast' === $rows['yoast']['import'] && 'import' === $rows['yoast']['delete'] && 'Yoast SEO y Yoast SEO Premium' === $rows['yoast']['label'], 'Yoast SEO con Premium en una fila que reemplaza DIGITALÍSIMO SEO (Premium se desactiva antes): ' . json_encode( $rows['yoast'], JSON_UNESCAPED_UNICODE ) );
		check( array( 'wp-seopress/seopress.php', 'wp-seopress-pro/seopress-pro.php' ) === array_keys( $rows['seopress']['files'] ) && 'digitalisimo-seo' === $rows['seopress']['by'] && 'seo_seopress' === $rows['seopress']['import'] && 'import' === $rows['seopress']['delete'], 'SEOPress con PRO en una fila que reemplaza DIGITALÍSIMO SEO: ' . json_encode( $rows['seopress'], JSON_UNESCAPED_UNICODE ) );
		check( '' === $rows['aioseo']['by'], 'All in One SEO no tiene reemplazo con importador.' );
		check( 'kept_data' === $rows['updraftplus']['delete'] && 'never' === $rows['backuply']['delete'] && 1 === count( $rows['backuply']['files'] ), 'UpdraftPlus se borra si conserva sus datos; Backuply nunca (y una copia con otro nombre no cuenta).' );
		check( array( 'digitalisimo-backups', 'digitalisimo-elements', 'digitalisimo-seo' ) === Replacements::needs( $rows ), 'Backups primero, Elements antes que SEO: ' . implode( ',', Replacements::needs( $rows ) ) );
		check( array( 'digitalisimo-backups' ) === Replacements::needs( array() ), 'Sin nada que reemplazar sólo hace falta Backups (el respaldo).' );
		check( array( 'digitalisimo-backups', 'digitalisimo-elements' ) === Replacements::needs( array(), true ), 'Hello necesita Elements (cabecera y pie al Theme Builder).' );
		// Reglas de borrado.
		$facts = array( 'active' => false, 'by_active' => true, 'imported' => true, 'content' => array( 'done' => true ), 'keeps_data' => true, 'uninstall_safe' => true, 'core_ready' => true, 'seo_compared' => true );
		check( Replacements::deletable( $rows['rank-math'], $facts )[0], 'Rank Math importado y desactivado se borra.' );
		// Verificación de 1bb15c4d: un plugin SEO sólo se borra si estaba activo al empezar la pasada y su <head> se comparó con
		// eco en esa misma pasada; si no, queda instalado, con su nota.
		foreach ( array( 'rank-math', 'yoast', 'seopress' ) as $key ) {
			$kept = Replacements::deletable( $rows[ $key ], array( 'seo_compared' => false ) + $facts );
			check( ! $kept[0] && false !== strpos( $kept[1], 'bórralo a mano' ), "{$key} sin comparar en esta pasada no se borra: " . $kept[1] );
			check( ! Replacements::deletable( $rows[ $key ], array_diff_key( $facts, array( 'seo_compared' => true ) ) )[0], "{$key} sin el dato no se borra." );
		}
		$why = Replacements::deletable( $rows['yoast'], array( 'seo_compared' => 'Estaba desactivado al empezar' ) + $facts );
		check( ! $why[0] && false !== strpos( $why[1], 'Estaba desactivado al empezar' ), 'Con el motivo que da la tarea: ' . $why[1] );
		check( ! Replacements::deletable( $rows['rank-math'], array( 'imported' => false ) + $facts )[0], 'Sin importación terminada no se borra.' );
		check( ! Replacements::deletable( $rows['rank-math'], array( 'active' => true ) + $facts )[0], 'Activo en algún sitio no se borra.' );
		check( ! Replacements::deletable( $rows['rank-math'], array( 'by_active' => false ) + $facts )[0], 'Sin su reemplazo activo no se borra.' );
		check( ! Replacements::deletable( $rows['backuply'], $facts )[0], 'Backuply nunca se borra.' );
		check( ! Replacements::deletable( $rows['updraftplus'], array( 'keeps_data' => false ) + $facts )[0], 'UpdraftPlus que borraría su carpeta propia no se borra.' );
		check( Replacements::deletable( $rows['yoast'], $facts )[0], 'Yoast con Premium importado y desactivado se borra.' );
		check( ! Replacements::deletable( $rows['yoast'], array( 'imported' => false ) + $facts )[0], 'Yoast sin importación terminada no se borra.' );
		check( Replacements::deletable( $rows['seopress'], $facts )[0], 'SEOPress con PRO importado y desactivado se borra.' );
		$wipes = Replacements::deletable( $rows['seopress'], array( 'wipes' => true ) + $facts );
		check( ! $wipes[0] && false !== strpos( $wipes[1], 'SEOPRESS_UNINSTALL' ), 'Si su desinstalación borraría todos sus datos (SEOPRESS_UNINSTALL), SEOPress queda desactivado, sin borrar: ' . $wipes[1] );
		check( ! Replacements::deletable( $rows['element-pack'], array( 'content' => array( 'done' => true, 'ep_needed' => true ) ) + $facts )[0], 'Element Pack que aún hace falta no se borra.' );
		check( ! Replacements::deletable( $rows['element-pack'], array( 'content' => array( 'done' => true, 'blocked' => 1 ) ) + $facts )[0], 'Element Pack con widgets sin equivalente no se borra.' );
		check( ! Replacements::deletable( $rows['element-pack'], array( 'uninstall_safe' => false ) + $facts )[0], 'Con una rutina de desinstalación que cargaría su código no se borra.' );
		check( ! Replacements::deletable( $rows['elementor'], array( 'core_ready' => false ) + $facts )[0], 'Elementor sin el núcleo incluido no se borra.' );
		check( Replacements::deletable( $rows['elementor'], $facts )[0], 'Elementor con el núcleo incluido se borra tras el contenido.' );
		// Índice de la Release: sólo ZIP del repositorio oficial con su slug y su versión.
		$ok  = 'https://github.com/danbutanda/digitalisimo-plugin/releases/download/v1/digitalisimo-seo-1.0.2.zip';
		$idx = Packages::validate( array( 'plugins' => array( 'digitalisimo-seo' => array( 'version' => '1.0.2', 'url' => $ok ), 'digitalisimo-elements' => array( 'version' => '4.3', 'url' => 'https://evil.example/digitalisimo-elements-4.3.zip' ), 'digitalisimo-tools' => array( 'version' => '1.0', 'url' => 'https://github.com/otro/digitalisimo-plugin/releases/download/v1/digitalisimo-tools-1.0.zip' ), 'digitalisimo-backups' => array( 'version' => '1.0.81', 'url' => 'https://github.com/danbutanda/digitalisimo-plugin/releases/download/v1/digitalisimo-seo-1.0.81.zip' ) ) ) );
		check( array( 'digitalisimo-seo' ) === array_keys( $idx['plugins'] ), 'El índice sólo acepta ZIP oficiales de su slug: ' . implode( ',', array_keys( $idx['plugins'] ) ) );
		check( ! Packages::package_ok( 'digitalisimo-seo', '1.0.2', $ok . '?x' ) && ! Packages::package_ok( '../x', '1', $ok ), 'Una dirección con añadidos o un slug raro no valen.' );
		// Huella de la portada.
		$a = Front::fingerprint( 200, $page );
		check( ! $a['fatal'] && in_array( 'macetas', $a['words'], true ) && ! in_array( 't', $a['words'], true ), 'La huella toma las palabras visibles del cuerpo.' );
		check( true === Front::compare( $a, Front::fingerprint( 200, str_replace( '<header>', '<header class="x">', $page ) ) )[0], 'Otro marcado con el mismo texto responde igual.' );
		check( false === Front::compare( $a, Front::fingerprint( 200, '<p>There has been a critical error</p>' ) )[0], 'Un error crítico no responde igual.' );
		check( false === Front::compare( $a, Front::fingerprint( 404, $page ) )[0], 'Un 404 no responde igual.' );
		check( false === Front::compare( $a, Front::fingerprint( 200, '<body><main>Plantas</main></body>' ) )[0], 'Perder el texto visible no responde igual.' );
		check( null === Front::compare( array( 'status' => 0, 'error' => 'sin red' ), $a )[0], 'Lo que antes no respondía no se puede comparar.' );
		check( ! Full::verified( array( 'verify' => array( array( 'site' => 1, 'url' => 'x', 'ok' => null, 'reason' => '' ) ) ) ), 'Sin ninguna URL comparable no está verificado.' );
		check( ! Full::verified( array( 'verify' => array() ) ), 'Sin comprobaciones no está verificado.' );
		// Revisión crítica B2: lo que el <head> dice a Google (título, descripción, robots, canonical y JSON-LD).
		$h1 = Front::fingerprint( 200, '<html><head><title>Sobre el vivero</title><meta name="description" content="Plantas"><link rel="canonical" href="http://example.test/sobre/"><script type="application/ld+json">{}</script></head><body><main>Plantas de interior</main></body></html>' );
		check( 'Sobre el vivero' === ( $h1['head']['title'] ?? '' ) && 'http://example.test/sobre/' === ( $h1['head']['canonical'] ?? '' ) && ! empty( $h1['head']['jsonld'] ), 'La huella guarda el <head>: ' . json_encode( $h1['head'] ?? null ) );
		$h2 = Front::fingerprint( 200, '<html><head><title>Sobre el vivero</title><meta name="robots" content="noindex, follow"><link rel="canonical" href="http://example.test/sobre/"></head><body><main>Plantas de interior</main></body></html>' );
		check( false === Front::compare_head( $h1, $h2 )[0] && false !== strpos( Front::compare_head( $h1, $h2 )[1], 'noindex' ), 'Un noindex nuevo no responde igual para Google.' );
		$h3 = Front::fingerprint( 200, '<html><head><title></title><link rel="canonical" href="http://example.test/otra/"></head><body><main>Plantas de interior</main></body></html>' );
		check( false === Front::compare_head( $h1, $h3 )[0], 'Sin título o con otro canonical tampoco.' );
		check( true === Front::compare_head( $h1, Front::fingerprint( 200, '<html><head><title>Sobre el vivero | Vivero</title><meta name="description" content="Otras plantas"><link rel="canonical" href="http://example.test/sobre"><script type="application/ld+json">{"a":1}</script></head><body><main>Plantas de interior</main></body></html>' ) )[0], 'Otro título u otra descripción, o el canonical sin barra final, sí.' );
		check( null === Front::compare_head( array( 'status' => 200 ), $h2 )[0], 'Una huella de antes sin <head> guardado no se compara.' );
		// Revisión crítica 2 (A7 y A6): un noindex que se pierde, la descripción y el JSON-LD que desaparecen y todas las
		// metas robots juntas; el formato sube y una huella v2 se sigue leyendo con su regla (con pie).
		$was_noindex = Front::fingerprint( 200, '<html><head><title>X</title><meta name="robots" content="noindex"></head><body><main>Plantas de interior</main></body></html>' );
		check( false === Front::compare_head( $was_noindex, Front::fingerprint( 200, '<html><head><title>X</title></head><body><main>Plantas de interior</main></body></html>' ) )[0], 'Un noindex que se pierde no responde igual.' );
		check( false === Front::compare_head( $h1, Front::fingerprint( 200, '<html><head><title>Sobre el vivero</title><link rel="canonical" href="http://example.test/sobre/"><script type="application/ld+json">{}</script></head><body><main>Plantas de interior</main></body></html>' ) )[0], 'Sin la descripción, tampoco.' );
		check( false === Front::compare_head( $h1, Front::fingerprint( 200, '<html><head><title>Sobre el vivero</title><meta name="description" content="Plantas"><link rel="canonical" href="http://example.test/sobre/"></head><body><main>Plantas de interior</main></body></html>' ) )[0], 'Sin el JSON-LD, tampoco.' );
		$two = Front::fingerprint( 200, '<html><head><title>X</title><meta name="robots" content="max-image-preview:large"><meta name="robots" content="noindex"></head><body><main>Plantas de interior</main></body></html>' );
		check( false !== strpos( $two['head']['robots'], 'noindex' ), 'Todas las metas robots cuentan: ' . $two['head']['robots'] );
		check( Front::FORMAT >= 3 && isset( Front::fingerprint( 200, '<body><footer id="footer">Pie</footer></body>', 400, 2 )['footer'] ), 'El formato sube y una huella v2 conserva su regla (con pie).' );
		// Playground seopress: la firma de un plugin SEO es suya (sus archivos, su comentario), no el nombre de un bloque registrado
		// por DIGITALÍSIMO SEO en los estilos globales (.wp-block-wpseopress-breadcrumbs).
		check( ! Front::fingerprint( 200, '<html><head><title>X</title><style id="global-styles-inline-css">.wp-block-wpseopress-breadcrumbs{} .wp-block-yoast-seo-breadcrumbs{}</style></head><body><main>Plantas de interior</main></body></html>' )['head']['signatures'], 'Un bloque compatible registrado no es la firma del plugin.' );
		check( array( 'seopress' ) === Front::fingerprint( 200, '<html><head><title>X</title><script id="seopress-cookies-js" src="http://example.test/wp-content/plugins/wp-seopress/assets/js/seopress-cookies.min.js"></script></head><body><main>Plantas</main></body></html>' )['head']['signatures'], 'Sus archivos sí lo son.' );
		// Revisión crítica 3 (reproducción del revisor, sig.php): HTML minificado sin comillas y robots «none».
		$min = Front::fingerprint( 200, '<html><head><title>Inicio - Vivero</title><meta name=description content="Plantas"><link rel=canonical href=https://x.test/><script type=application/ld+json class=yoast-schema-graph>{"@graph":[]}</script></head><body><main>Plantas</main></body></html>' );
		check( array( 'yoast' ) === $min['head']['signatures'] && 'Plantas' === $min['head']['description'] && 'https://x.test/' === $min['head']['canonical'] && $min['head']['jsonld'], 'Yoast minificado sin comillas: ' . json_encode( $min['head'] ) );
		check( array( 'rankmath' ) === Front::fingerprint( 200, '<html><head><title>X</title><script type=application/ld+json class=rank-math-schema>{}</script></head><body><main>Plantas</main></body></html>' )['head']['signatures'], 'Rank Math minificado sin comillas.' );
		$none = Front::fingerprint( 200, '<html><head><title>X</title><meta name="robots" content="none"></head><body><main>Plantas</main></body></html>' );
		check( false === Front::compare_head( $none, Front::fingerprint( 200, '<html><head><title>X</title></head><body><main>Plantas</main></body></html>' ) )[0], 'robots «none» es noindex: perderlo no responde igual.' );
		// H5: la marca de frescura que Migración devuelve en una cabecera, y una respuesta sin eco no es comprobable.
		check( 'X-Digitalisimo-Migration-Check: 123.45' === Full::check_header( '123.45' ) && '' === Full::check_header( "x\r\ny" ) && '' === Full::check_header( '' ), 'La cabecera de eco sólo con un valor limpio.' );
		check( (bool) preg_match( '/^\d+\.\d{4}$/', Front::mark() ), 'Revisión crítica 4: la marca no depende de la configuración regional (sin coma): ' . Front::mark() );
		check( ! Front::has_head( array( 'stale' => true ) + $h1 ), 'Una huella de una caché (sin eco) no tiene <head> que comparar.' );
		// Playground: la redirección importada lleva los parámetros de la petición al destino, y una redirección a la misma
		// dirección (la que pone una cookie) no es la regla.
		check( Front::same_path( 'http://example.test/sobre-nosotros/?digitalisimo-migration-check=1', 'https://example.test/sobre-nosotros' ) && ! Front::same_path( 'http://example.test/vieja-pagina/', 'http://example.test/sobre-nosotros/' ), 'Misma dirección sin consulta ni barra final.' );
		// Seguridad del tema.
		$hello = array( 'own' => false, 'hello' => true, 'child' => false, 'name' => 'Hello Elementor' );
		$ready = array( 'builder' => true, 'conflict' => false, 'can' => true );
		check( Full::theme_safety( $hello, $ready )[0], 'Hello sin hijo con el Theme Builder cargado es seguro.' );
		check( ! Full::theme_safety( array( 'child' => true ) + $hello, $ready )[0], 'Un hijo de Hello sin leer no es seguro.' );
		$hijo = array( 'child' => true, 'name' => 'Hijo' ) + $hello;
		check( Full::theme_safety( $hijo, $ready + array( 'child' => array( 'analyzed' => true, 'blockers' => '' ) ) )[0], 'Un hijo cuyo PHP sólo encola hojas es seguro.' );
		// «Migrar hace todo» (reglas del propietario del 2026-11-20 y 2026-11-23): ningún motivo pide cambiar el tema a mano,
		// activar el fragmento a mano ni volver a pulsar Migrar.
		$manual = static function ( $why ) {
			return false !== strpos( $why, 'Apariencia' ) || false !== strpos( $why, 'a mano' ) || false !== strpos( $why, 'vuelve a pulsar' ) || false !== strpos( $why, 'Qué hacer' ) || false !== strpos( $why, 'actívalo' );
		};
		$kept = Full::theme_safety( $hijo, $ready + array( 'child' => array( 'analyzed' => true, 'blockers' => "functions.php, línea 9: add_action( 'wp_head' )", 'tools_error' => 'no se pudo instalar: sin red' ) ) );
		check( ! $kept[0] && false !== strpos( $kept[1], "add_action( 'wp_head' )" ) && false !== strpos( $kept[1], 'DIGITALÍSIMO Tools no quedó activo en este sitio: no se pudo instalar: sin red' ) && ! $manual( $kept[1] ), 'Sin Tools (Migrar no pudo instalarlo), el hijo se queda con qué es y por qué, sin pasos a mano: ' . $kept[1] );
		check( Full::theme_safety( $hijo, $ready + array( 'child' => array( 'analyzed' => true, 'blockers' => 'x', 'imported' => 'created', 'wrap' => true, 'tools' => true, 'activate' => 'activated' ) ) )[0], 'Importado y activado por Migrar: cambia.' );
		check( Full::theme_safety( $hijo, $ready + array( 'child' => array( 'analyzed' => true, 'blockers' => 'x', 'imported' => 'created', 'wrap' => false, 'tools' => true, 'activate' => 'after_switch' ) ) )[0], 'Sin la condición posible, se activa justo después del cambio: cambia.' );
		foreach ( array( 'nocaps' => 'edit_themes', 'blocked' => 'DISALLOW_FILE_EDIT', 'old_tools' => 'versión de DIGITALÍSIMO Tools', 'failed' => 'error de PHP' ) as $code => $says ) {
			$kept = Full::theme_safety( $hijo, $ready + array( 'child' => array( 'analyzed' => true, 'blockers' => 'x', 'imported' => 'created', 'wrap' => true, 'tools' => true, 'filter' => true, 'activate' => $code ) ) );
			check( ! $kept[0] && false !== strpos( $kept[1], $says ) && ! $manual( $kept[1] ), "Tools no lo activó ({$code}): el motivo concreto, sin pasos a mano: " . $kept[1] );
		}
		// Revisión adversarial M3: lo que decidió una persona en Tools no se deshace; el motivo dice qué decidir (no el tema).
		foreach ( array( 'changed' => 'una persona desactivó o cambió', 'mismatch' => 'una persona editó' ) as $code => $says ) {
			$kept = Full::theme_safety( $hijo, $ready + array( 'child' => array( 'analyzed' => true, 'blockers' => 'x', 'imported' => 'created', 'wrap' => true, 'tools' => true, 'filter' => true, 'activate' => $code ) ) );
			check( ! $kept[0] && false !== strpos( $kept[1], $says ) && false === strpos( $kept[1], 'Apariencia' ) && false === strpos( $kept[1], 'vuelve a pulsar' ), "Decisión de una persona ({$code}): " . $kept[1] );
		}
		check( ! Full::theme_safety( $hijo, $ready + array( 'child' => array( 'analyzed' => false, 'not_child' => true ) ) )[0], 'Revisión M4: si el tema activo ya no es un hijo, no se lee como hijo.' );
		// Tema Porto: sólo con la conversión de este sitio lista (cabecera y pie en plantillas); sin ella, se queda y lo dice.
		$porto_theme = array( 'own' => false, 'hello' => false, 'porto' => true, 'child' => false, 'name' => 'Porto' );
		check( Full::theme_safety( $porto_theme, $ready + array( 'porto' => true ) )[0], 'Porto con su conversión lista: cambia.' );
		$kept = Full::theme_safety( $porto_theme, $ready + array( 'porto' => false ) );
		check( ! $kept[0] && false !== strpos( $kept[1], 'cabecera y su pie no pasaron a plantillas' ) && ! $manual( $kept[1] ), 'Porto sin conversión: se queda y lo dice: ' . $kept[1] );
		check( ! Full::theme_safety( $porto_theme, array( 'conflict' => true, 'porto' => true ) + $ready )[0], 'Porto con Elementor Pro activo: se queda (el Theme Builder no carga).' );
		$kept = Full::theme_safety( array( 'child' => true, 'name' => 'Porto Child' ) + $porto_theme, $ready + array( 'porto' => true, 'child' => array( 'analyzed' => true, 'blockers' => 'x', 'imported' => 'created', 'wrap' => true, 'tools' => true, 'filter' => true, 'activate' => 'blocked' ) ) );
		check( ! $kept[0] && false !== strpos( $kept[1], 'El tema hijo de Porto («Porto Child»)' ) && false === strpos( $kept[1], 'de Hello' ), 'El hijo de Porto se nombra como hijo de Porto (staging, 2026-11-30): ' . $kept[1] );
		$porto_before = Front::fingerprint( 200, '<html><head><link rel="stylesheet" href="http://example.test/wp-content/themes/porto-child/style.css"><link rel=\'stylesheet\' id=\'porto-dynamic-style-css\' href=\'http://example.test/wp-content/uploads/porto_styles/dynamic_style.css?ver=1\' media=\'all\' /><link rel=\'stylesheet\' id=\'elementor-post-5-css\' href=\'http://example.test/wp-content/uploads/elementor/css/post-5.css\' /><style id="porto-style-inline-css">.a{}</style><style id="wp-custom-css">.tp{}</style></head><body class="elementor-kit-5">Texto</body></html>' );
		$porto_after  = Front::fingerprint( 200, '<html><head><link rel="stylesheet" href="http://example.test/wp-content/themes/digitalisimo-theme/style.css"><link rel=\'stylesheet\' id=\'elementor-post-5-css\' href=\'http://example.test/wp-content/uploads/elementor/css/post-5.css\' /><style id="wp-custom-css">.tp{}</style></head><body class="elementor-kit-5">Texto</body></html>' );
		check( false === Front::compare_styles( $porto_before, $porto_after )[0], 'Sin decir que viene de Porto, faltan sus hojas.' );
		$redux_before = Front::fingerprint( 200, '<html><head><link rel=\'stylesheet\' id=\'redux-custom-fonts-css\' href=\'http://example.test/wp-content/uploads/redux/custom-fonts/fonts.css?ver=1\' /><style id="wp-custom-css">.tp{}</style></head><body class="elementor-kit-5">Texto</body></html>' );
		check( true === Front::compare_styles( $redux_before, $porto_after, 'porto' )[0], 'Desde Porto, sus fuentes propias (Redux) se esperan fuera: la conversión las lleva al kit.' );
		$core_before = Front::fingerprint( 200, '<html><head><style id="classic-theme-styles-inline-css">.a{}</style><style id="wp-block-library-theme-inline-css">.b{}</style><style id="wp-custom-css">.tp{}</style></head><body class="elementor-kit-5">Texto</body></html>' );
		check( true === Front::compare_styles( $core_before, $porto_after, 'porto' )[0], 'Desde Porto (tema clásico con wp-block-styles), los estilos del núcleo que dependen del tema se esperan fuera (staging, 2026-11-30).' );
		check( false === Front::compare_styles( $core_before, $porto_after )[0], 'Desde Hello siguen contando.' );
		$gf_before = Front::fingerprint( 200, '<html><head><link rel=\'stylesheet\' id=\'elementor-gf-local-roboto-css\' href=\'http://example.test/wp-content/uploads/elementor/google-fonts/css/roboto.css?ver=1\' /><style id="wp-custom-css">.tp{}</style></head><body class="elementor-kit-5">Texto</body></html>' );
		check( true === Front::compare_styles( $gf_before, $porto_after, 'porto' )[0], 'Desde Porto, las fuentes del kit de antes (Roboto de Elementor) se esperan fuera: el kit toma las de Porto al cambiar (staging, 2026-11-30).' );
		check( false === Front::compare_styles( $gf_before, $porto_after )[0], 'Desde Hello, una fuente del kit que falta sigue contando.' );
		check( true === Front::compare_styles( $porto_before, $porto_after, 'porto:porto-child' )[0], 'Desde Porto (y su hijo), sus hojas y bloques se esperan fuera: ' . Front::compare_styles( $porto_before, $porto_after, 'porto:porto-child' )[1] );
		// Ficha de producto (staging de una tienda con Porto, 2026-11-30): los relacionados cambian en cada visita y daban 79 %.
		$card    = static function ( $names ) {
			return '<ul class="products">' . implode( '', array_map( static function ( $n ) { return '<li class="product"><h2>' . $n . '</h2><div class="star-rating"></div></li>'; }, $names ) ) . '</ul>';
		};
		$prod_a  = '<html><body><main><h1>Bomba sumergible inoxidable</h1><p>Caudal alto para cisternas profundas y pozos</p><div class="related products"><div class="x"><h2>Relacionados</h2>' . $card( array( 'Tinaco negro', 'Llave esfera', 'Codo cobre', 'Tubo galvanizado', 'Malla sombra' ) ) . '</div></div><section class="up-sells upsells products">' . $card( array( 'Filtro arena' ) ) . '</section></main><footer id="footer" class="footer"><p>Ferretería abierta siete días</p><footer class="quote">Cita interna</footer><p>Envíos nacionales garantizados</p></footer></body></html>';
		$prod_b  = str_replace( array( 'Tinaco negro', 'Llave esfera', 'Codo cobre', 'Tubo galvanizado', 'Malla sombra', 'Filtro arena' ), array( 'Cemento gris', 'Varilla corrugada', 'Pintura vinílica', 'Brocha ancha', 'Taladro percutor', 'Lija agua' ), $prod_a );
		check( true === Front::compare( Front::fingerprint( 200, $prod_a ), Front::fingerprint( 200, $prod_b, 0 ) )[0] && false === strpos( Front::drop_random( $prod_a ), 'Tinaco' ) && false !== strpos( Front::drop_random( $prod_a ), 'Caudal alto' ), 'Relacionados y ventas dirigidas al azar no cuentan; lo demás de la ficha sí.' );
		$foot_a = Front::fingerprint( 200, $prod_a );
		check( array( 'abierta', 'cita', 'días', 'envíos', 'ferretería', 'garantizados', 'interna', 'nacionales', 'siete' ) === ( static function ( $w ) { sort( $w ); return $w; } )( $foot_a['footer'] ), 'El pie del sitio es el <footer id="footer"> entero (con un <footer> de dentro): ' . implode( ' ', $foot_a['footer'] ) );
		$foot_b = Front::fingerprint( 200, str_replace( '<footer id="footer" class="footer"><p>Ferretería abierta siete días</p>', '<footer data-elementor-type="footer" class="elementor elementor-102 elementor-location-footer"><p>Ferretería</p>', $prod_a ), 0 );
		check( false === Front::compare_footer( $foot_a, $foot_b )[0] && false !== strpos( Front::compare_footer( $foot_a, $foot_b )[1], 'pie de página' ) && true === Front::compare( $foot_a, $foot_b )[0], 'Un pie que pierde texto falla aunque la página entera pase: ' . Front::compare_footer( $foot_a, $foot_b )[1] );
		check( true === Front::compare_footer( $foot_a, Front::fingerprint( 200, str_replace( '<footer id="footer" class="footer">', '<footer class="elementor elementor-102 elementor-location-footer">', $prod_a ), 0 ) )[0], 'El mismo texto en el pie del Theme Builder pasa.' );
		check( null === Front::compare_footer( Front::fingerprint( 200, '<body><main>Hola mundo</main></body>' ), $foot_b )[0], 'Sin pie antes, no se compara.' );
		// Revisión crítica (2026-11-30): `data-id="footer"` no es el pie; un bloque de relacionados sin cierre no se lleva el
		// resto de la página; en una red, la tienda y la ficha salen de las opciones del sitio conmutado, por id.
		$dataid = Front::fingerprint( 200, '<body><div data-id="footer"><p>Menú lateral fijo</p></div><main>Contenido</main><footer class="site-footer"><p>Pie verdadero aquí</p></footer></body>' );
		$w      = $dataid['footer'];
		sort( $w );
		check( array( 'aquí', 'pie', 'verdadero' ) === $w, 'data-id="footer" no es el pie: ' . implode( ' ', $w ) );
		$cut = Front::drop_random( '<main><p>Antes del bloque</p><div class="related products"><p>Relacionado' );
		check( false !== strpos( $cut, 'Antes del bloque' ) && false !== strpos( Front::drop_random( '<div class="related products"><p>Sin cierre</p><p>Lo demás de la ficha</p>' ), 'Lo demás de la ficha' ), 'Un bloque de relacionados sin cierre se deja: nunca se descarta el resto.' );
		if ( ! function_exists( 'ms_is_switched' ) ) {
			function ms_is_switched() { return ! empty( $GLOBALS['t']['ms_switched'] ); }
		}
		update_option( 'woocommerce_shop_page_id', 7 );
		update_option( 'active_plugins', array( 'woocommerce/woocommerce.php' ) );
		$GLOBALS['t']['ms_switched'] = true;
		$net_urls                    = Front::store_urls();
		$GLOBALS['t']['ms_switched'] = false;
		update_option( 'active_plugins', array() );
		check( array( 'http://example.test/?page_id=7', 'http://example.test/?post_type=product&p=11' ) === $net_urls, 'En una red (sitio conmutado), la tienda y la ficha por id, desde las opciones de ese sitio: ' . implode( ', ', $net_urls ) );
		check( array() === Front::store_urls(), 'Sin WooCommerce activo en ese sitio, ni tienda ni ficha.' );
		// El formato de la huella: una referencia sin `v` se compara con su regla (HTML minificado: 77 % falso).
		$mini   = '<body><main><span>Bombas</span><span>sumergibles</span><span>filtros</span><span>arena</span><span>clorantes</span></main><p>Envío gratis nacional</p></body>';
		$old_fp = Front::fingerprint( 200, $mini, 400, 1 );
		check( 1 === Front::format( $old_fp ) && Front::FORMAT === Front::format( Front::fingerprint( 200, $mini ) ) && ! isset( $old_fp['footer'] ), 'La huella lleva su formato; la de la regla anterior no tiene pie.' );
		check( true === Front::compare( $old_fp, Front::fingerprint( 200, $mini, 0, Front::format( $old_fp ) ) )[0] && false === Front::compare( $old_fp, Front::fingerprint( 200, $mini, 0 ) )[0], 'Con la regla de la referencia responde igual; con la de ahora daría un falso «no responde igual».' );
		// El pie clásico de Porto es un <div id="footer"> (footer/footer_N.php), no un <footer> (revisión crítica, 2026-11-30).
		$classic = Front::fingerprint( 200, '<body><main><article><footer class="entry-footer">Publicado ayer</footer></article></main><div class="footer-wrapper"><div id="footer" class="footer footer-1"><div class="container"><div class="row"><p>Horario lunes sábado</p></div></div><div class="footer-bottom"><p>Derechos reservados ferretería</p></div></div></div><div class="panel-overlay">Menú móvil</div></body>' );
		$w = $classic['footer'];
		sort( $w );
		check( array( 'derechos', 'ferretería', 'horario', 'lunes', 'reservados', 'sábado' ) === $w, 'Pie clásico de Porto: el <div id="footer"> entero, sin el <footer> de la entrada ni lo de después: ' . implode( ' ', $w ) );
		check( true === Front::compare_footer( $classic, Front::fingerprint( 200, '<body><main>x</main><footer data-elementor-type="footer" class="elementor elementor-9 elementor-location-footer"><div class="e-con"><p>Horario lunes sábado</p><p>Derechos reservados ferretería</p></div></footer></body>', 0 ) )[0], 'Del pie clásico de Porto a la plantilla de pie de Elements con el mismo texto: pasa.' );
		$porto_lost   = Front::fingerprint( 200, str_replace( 'elementor-post-5-css', 'x', (string) str_replace( 'post-5.css', 'otro.css', '<html><head><link rel="stylesheet" href="http://example.test/wp-content/themes/digitalisimo-theme/style.css"><link rel=\'stylesheet\' id=\'elementor-post-5-css\' href=\'http://example.test/wp-content/uploads/elementor/css/post-5.css\' /><style id="wp-custom-css">.tp{}</style></head><body class="elementor-kit-5">Texto</body></html>' ) ) );
		check( false === Front::compare_styles( $porto_before, $porto_lost, 'porto:porto-child' )[0], 'Desde Porto, una hoja que no es de Porto sigue contando.' );
		check( Full::theme_safety( $hijo, $ready + array( 'child' => array( 'analyzed' => true, 'blockers' => 'x', 'covered' => true ) ) )[0], 'Con ese PHP ya activo en Tools, el hijo puede cambiar.' );
		check( Full::theme_safety( $hijo, $ready + array( 'child' => array( 'analyzed' => true, 'blockers' => "functions.php, línea 9: add_action( 'wp_head' )", 'files' => 'header.php: plantilla que sustituye la del tema; template-landing.php: plantilla de página que usan 12 contenidos', 'covered' => true, 'tools' => true ) ) )[0], 'Con el fragmento activo, las plantillas del hijo ya no lo dejan: cambia y la verificación lo comprueba.' );
		check( Full::theme_safety( $hijo, $ready + array( 'child' => array( 'analyzed' => true, 'blockers' => '', 'files' => 'theme.json: estilos globales propios (theme.json)', 'tools' => true, 'wrap' => true ) ) )[0], 'Sólo con archivos del hijo: cambia y se comprueba.' );
		check( Full::theme_safety( $hijo, $ready + array( 'child' => array( 'analyzed' => true, 'blockers' => 'x', 'risks' => 'functions.php, línea 4: usa la constante HELLO_PLUS_VERSION de Hello', 'covered' => true, 'tools' => true, 'wrap' => true ) ) )[0], 'Con un riesgo y el PHP activo: cambia y lo decide la verificación.' );
		$kept = Full::theme_safety( $hijo, $ready + array( 'child' => array( 'analyzed' => true, 'blockers' => 'x', 'imported' => 'skipped', 'tools' => true, 'filter' => true, 'wrap' => true ) ) );
		check( ! $kept[0] && false !== strpos( $kept[1], 'una persona borró su fragmento' ) && ! $manual( $kept[1] ), 'Fragmento borrado por una persona en Tools: no se vuelve a crear y lo dice: ' . $kept[1] );
		$kept = Full::theme_safety( $hijo, $ready + array( 'child' => array( 'analyzed' => true, 'blockers' => 'x', 'imported' => '', 'tools' => true, 'filter' => false, 'wrap' => true ) ) );
		check( ! $kept[0] && false !== strpos( $kept[1], 'sitio principal de la red' ) && ! $manual( $kept[1] ), 'Tools activo en el sitio pero no cargado en la petición: lo dice: ' . $kept[1] );
		check( ! $manual( Full::theme_safety( array( 'hello' => false, 'name' => 'Astra' ) + $hello, $ready )[1] ), 'Otro tema se queda sin pedir que se cambie a mano.' );
		// La primera petición con el tema propio.
		check( 'respondió HTTP 500.' === Front::broken( array( 500, 'x' ) ) && 'mostró un error de PHP.' === Front::broken( array( 200, '<p>There has been a critical error on this website.</p>' ) ) && '' === Front::broken( array( 200, '<p>Hola</p>' ) ) && '' === Front::broken( new WP_Error( 'x', 'y' ) ), 'Una primera petición con 500 o con un error de PHP falla.' );
		// Hojas combinadas por un plugin de caché: un motivo propio, no «faltan hojas».
		$cached = '<html><head><link rel="stylesheet" id="autoptimize-css" href="/wp-content/cache/autoptimize/css/autoptimize_abc.css"></head><body class="elementor-kit-7">Texto</body></html>';
		$r      = Front::compare_styles( Front::fingerprint( 200, $cached ), Front::fingerprint( 200, str_replace( 'abc', 'def', str_replace( 'id="autoptimize-css" ', '', $cached ) ) ) );
		check( false === $r[0] && false !== strpos( $r[1], 'hojas combinadas por un plugin de caché' ), 'Hojas combinadas: motivo claro: ' . $r[1] );
		// El bloque de estilo de un hijo cuenta (sólo se excluyen los de Hello).
		$child_inline = '<html><head><style id="hello-elementor-child-style-inline-css">.x{}</style><style id="hello-elementor-inline-css">.y{}</style></head><body>Texto</body></html>';
		$r            = Front::compare_styles( Front::fingerprint( 200, $child_inline ), Front::fingerprint( 200, '<html><head></head><body>Texto</body></html>' ) );
		check( false === $r[0] && false !== strpos( $r[1], 'hello-elementor-child-style-inline-css' ) && false === strpos( $r[1], 'hello-elementor-inline-css,' ), 'El bloque de estilo del hijo cuenta; el de Hello no: ' . $r[1] );
		check( false !== strpos( Full::theme_safety( $hijo, $ready + array( 'child' => array( 'analyzed' => false ) ) )[1], 'anterior a 1.0.1' ), 'Sin lector del hijo (tema viejo que no se pudo poner al día), se queda y lo dice.' );
		check( ! Full::theme_safety( $hijo, array( 'can' => false ) + $ready + array( 'child' => array( 'analyzed' => true, 'blockers' => '' ) ) )[0], 'Sin permiso para cambiar temas, un hijo tampoco cambia.' );
		// Huella de estilo: hojas (con su handle), bloques de estilo, CSS adicional y kit.
		$styled = '<html><head><link rel="stylesheet" id="hello-elementor-css" href="https://a.test/wp-content/themes/hello-elementor/assets/css/reset.css?ver=3.5.1" media="all" /><link rel=\'stylesheet\' id=\'hijo-css\' href=\'//a.test/wp-content/themes/hijo/style.css?ver=2\' /><link rel="preload" href="x.css"><link rel="stylesheet" href="/wp-content/uploads/x.css"><style id="global-styles-inline-css">:root{}</style><style id="wp-custom-css">.a{color:red}</style></head><body class="home elementor-kit-7 x">Texto</body></html>';
		$st     = Front::styles( $styled );
		check( array( array( 'hello-elementor', '/wp-content/themes/hello-elementor/assets/css/reset.css' ), array( 'hijo', '/wp-content/themes/hijo/style.css' ), array( '', '/wp-content/uploads/x.css' ) ) === $st['sheets'] && array( 'global-styles-inline-css', 'wp-custom-css' ) === $st['inline'] && md5( '.a{color:red}' ) === $st['custom'] && 'elementor-kit-7' === $st['kit'], 'La huella de estilo lee hojas (sin dominio ni versión), bloques, CSS adicional y kit: ' . json_encode( $st ) );
		$pre    = Front::fingerprint( 200, $styled );
		$same   = str_replace( array( 'id="hello-elementor-css" href="https://a.test/wp-content/themes/hello-elementor/assets/css/reset.css?ver=3.5.1"' ), array( 'id="digitalisimo-theme-parity-reset-css" href="https://a.test/wp-content/themes/digitalisimo-theme/assets/css/parity/reset.css?ver=1.0.1"' ), $styled );
		check( true === Front::compare_styles( $pre, Front::fingerprint( 200, $same ) )[0], 'Con la hoja equivalente del tema propio y lo demás igual, se pinta igual.' );
		$cases = array(
			'sin la equivalente de Hello' => array( str_replace( 'digitalisimo-theme-parity-reset-css', 'otra-css', $same ), 'hello-elementor (su equivalente digitalisimo-theme-parity-reset)' ),
			'sin la hoja del hijo'        => array( str_replace( "<link rel='stylesheet' id='hijo-css' href='//a.test/wp-content/themes/hijo/style.css?ver=2' />", '', $same ), 'faltan hojas de estilo que se cargaban antes: hijo' ),
			'sin una hoja sin id'         => array( str_replace( '<link rel="stylesheet" href="/wp-content/uploads/x.css">', '', $same ), '/wp-content/uploads/x.css' ),
			'sin el CSS adicional'        => array( str_replace( '<style id="wp-custom-css">.a{color:red}</style>', '', $same ), 'falta el CSS adicional' ),
			'otro CSS adicional'          => array( str_replace( '.a{color:red}', '.a{color:blue}', $same ), 'el CSS adicional no es el mismo' ),
			'sin un bloque de estilo'     => array( str_replace( '<style id="global-styles-inline-css">:root{}</style>', '', $same ), 'faltan bloques de estilo: global-styles-inline-css' ),
			'sin el kit'                  => array( str_replace( 'elementor-kit-7 ', '', $same ), 'elementor-kit-7 → ninguno' ),
		);
		foreach ( $cases as $label => $case ) {
			$r = Front::compare_styles( $pre, Front::fingerprint( 200, $case[0] ) );
			check( false === $r[0] && false !== strpos( $r[1], $case[1] ), "Estilo {$label}: no se pinta igual y lo dice ({$r[1]})." );
		}
		check( true === Front::compare_styles( $pre, Front::fingerprint( 200, str_replace( '?ver=2', '?ver=3', $same ) ) )[0], 'Otra versión de la misma hoja no cuenta.' );
		$copied = str_replace( "href='//a.test/wp-content/themes/hijo/style.css?ver=2'", "href='//a.test/wp-content/uploads/digitalisimo-theme/child/hijo/style.css?ver=2'", $same );
		check( $copied !== $same && true === Front::compare_styles( $pre, Front::fingerprint( 200, $copied ) )[0], 'La hoja del hijo servida desde su copia en uploads (tema 1.0.2) es la misma hoja.' );
		check( false === Front::compare_styles( $pre, Front::fingerprint( 200, str_replace( "href='//a.test/wp-content/themes/hijo/style.css?ver=2'", "href='//a.test/wp-content/uploads/digitalisimo-theme/child/otro/style.css?ver=2'", $same ) ) )[0], 'La copia de otro hijo no cuenta.' );
		$moved = Front::compare_styles( $pre, Front::fingerprint( 200, str_replace( '//a.test/wp-content/themes/hijo/style.css', '//a.test/wp-content/themes/digitalisimo-theme/style.css', $same ) ) );
		check( false === $moved[0] && false !== strpos( $moved[1], 'faltan hojas de estilo que se cargaban antes: hijo' ), 'El mismo handle desde otra ruta (la carpeta del tema propio) no es la misma hoja: ' . $moved[1] );
		check( null === Front::compare_styles( array( 'status' => 0, 'error' => 'x' ), $pre )[0] && null === Front::compare_styles( array(), $pre )[0], 'Sin huella de antes, no comparable.' );
		check( ! Full::theme_safety( array( 'hello' => false, 'name' => 'Astra' ) + $hello, $ready )[0], 'Otro tema no es seguro.' );
		check( ! Full::theme_safety( $hello, array( 'builder' => false ) + $ready )[0], 'Sin el Theme Builder no es seguro.' );
		check( ! Full::theme_safety( $hello, array( 'conflict' => true ) + $ready )[0], 'Con Elementor Pro activo no es seguro.' );
		// Barreras de la limpieza: respaldo verificado, ninguna etapa fallida, portada verificada y permiso para borrar.
		$green = array( 'backup' => array( 'ok' => true ), 'failed' => '', 'verified' => true, 'caps' => array( 'delete' => true ) );
		check( '' === Full::cleanup_gate( $green ), 'Con todo en verde se puede borrar.' );
		check( '' !== Full::cleanup_gate( array( 'backup' => array() ) + $green ), 'Sin respaldo verificado no se borra.' );
		check( '' !== Full::cleanup_gate( array( 'failed' => 'import' ) + $green ), 'Con una etapa fallida no se borra.' );
		check( '' !== Full::cleanup_gate( array( 'verified' => false ) + $green ), 'Sin la portada verificada no se borra.' );
		check( '' !== Full::cleanup_gate( array( 'caps' => array( 'delete' => false ) ) + $green ), 'Sin permiso para borrar no se borra.' );
		// Dependientes de terceros (Requires Plugins) y verificación más estricta.
		check( array( 'Complemento' ) === Replacements::dependents( $rows['rank-math'], array( 'x/x.php' => array( 'Name' => 'Complemento', 'RequiresPlugins' => 'woocommerce, seo-by-rank-math' ), 'y/y.php' => array( 'Name' => 'Otro', 'RequiresPlugins' => 'woocommerce' ) ) ), 'Dependientes: sólo los que piden un plugin de la fila.' );
		$uniform = Front::mark_uniform( array( 'a' => Front::fingerprint( 200, '<body>Volvemos pronto</body>' ), 'b' => Front::fingerprint( 200, '<body>Volvemos pronto</body>' ) ) );
		check( null === Front::compare( $uniform['a'], $uniform['a'] )[0], 'Todas las URL con el mismo texto: no comparable.' );
		$wall = Front::compare( array( 'status' => 302, 'words' => array(), 'login' => true ), $a );
		check( null === $wall[0] && false !== strpos( $wall[1], 'sesión' ), 'Un muro de acceso: no comparable, por pedir sesión: ' . $wall[1] );
		check( null === Front::compare( Front::fingerprint( 200, '<body><img src="x"></body>' ), $a )[0], 'Sin texto visible: no comparable (antes daba por buena cualquier cosa).' );
		check( false === Front::compare( $a, $a, 'digitalisimo-theme' )[0], 'Tras cambiar de tema, un HTML sin el tema nuevo viene de caché.' );
		$many = '<body>' . implode( ' ', array_map( static function ( $i ) { return 'palabra' . $i; }, range( 1, 900 ) ) ) . '</body>';
		$fp   = Front::fingerprint( 200, $many );
		check( 400 === count( $fp['words'] ) && count( preg_grep( '/^palabra[1-4]\d\d$/', $fp['words'] ) ) < 380, 'La muestra de palabras no se sesga por orden alfabético.' );
		// UpdraftPlus conserva sus datos por defecto; con «borrar al desinstalar» y carpeta propia, no.
		check( Full::updraft_keeps_data(), 'UpdraftPlus conserva sus datos al desinstalarse por defecto.' );
		update_option( 'updraftplus_deinstall_option', 'yes' );
		update_option( 'updraft_dir', '/srv/respaldos-propios' );
		check( ! Full::updraft_keeps_data(), 'Con «borrar al desinstalar» y su carpeta propia, la perdería.' );
		update_option( 'updraft_dir', 'updraft' );
		check( Full::updraft_keeps_data(), 'Con la carpeta habitual, Backups la sigue encontrando.' );
		break;

	case 'happy':
		// Como el núcleo incluido en Elements (elementor/includes/maintenance.php): su activación deja la redirección a
		// su bienvenida para la próxima carga del escritorio.
		$GLOBALS['t']['on_activate'][ ELEMENTS ] = static function () {
			$GLOBALS['t']['log'][] = 'activation_hook:' . blog();
			set_transient( 'elementor_activation_redirect', true, 60 );
		};
		$state = drive();
		$last  = Full::last( false );
		check( ! empty( $state['done'] ) && '' === $last['failed'], 'Termina sin fallos: ' . ( $last['error'] ?? '' ) );
		check( position( 'backup:success' ) > -1 && position( 'backup:success' ) < position( 'install:digitalisimo-elements' ), 'El respaldo termina antes de instalar nada más.' );
		check( position( 'install:digitalisimo-backups' ) < position( 'backup:enqueue' ), 'Backups se instala para respaldar.' );
		check( array( 'install:digitalisimo-backups', 'install:digitalisimo-elements', 'install:digitalisimo-seo', 'install:digitalisimo-theme' ) === logged( 'install:' ), 'Instalación en orden: ' . implode( ',', logged( 'install:' ) ) );
		check( position( 'activate:' . ELEMENTS ) < position( 'activate:' . SEO ), 'Elements se activa antes que SEO.' );
		check( position( 'content:done' ) < position( 'rankmath:start' ), 'El contenido se migra antes de importar.' );
		check( active( BACKUPS ) && active( ELEMENTS ) && active( SEO ), 'Los plugins DIGITALÍSIMO quedan activos.' );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ), 'El tema propio queda activo.' );
		foreach ( array( 'elementor/elementor.php', 'bdthemes-element-pack/bdthemes-element-pack.php', 'seo-by-rank-math/rank-math.php', 'updraftplus/updraftplus.php' ) as $file ) {
			check( ! installed_now( $file ), "Borrado: {$file}" );
			check( position( 'deactivate:' . $file ) > -1 && position( 'deactivate:' . $file ) < position( 'delete:' . $file ), "Desactivado antes de borrarse: {$file}" );
		}
		check( ! isset( $GLOBALS['t']['themes']['hello-elementor'] ), 'Hello se borra.' );
		check( position( 'switch_theme:digitalisimo-theme' ) < position( 'delete_theme:hello-elementor' ), 'Hello se borra después de cambiar de tema.' );
		check( installed_now( 'digitalisimo-migration/digitalisimo-migration.php' ), 'Migración no se borra a sí misma.' );
		check( 1 === count( $GLOBALS['t']['specs'] ) && 'pre-migration' === $GLOBALS['t']['specs'][0]['policy'] && 'local' === $GLOBALS['t']['specs'][0]['destination'], 'Un solo respaldo completo, local, con su política.' );
		check( ! empty( $last['backup']['ok'] ) && 'backup-1.zip' === $last['backup']['file'], 'El informe guarda el respaldo con el que volver.' );
		check( ! empty( $last['verified'] ) && 2 === count( $last['verify'] ), 'La portada y una página responden igual.' );
		$html = Full::render( false, $last );
		foreach ( array( 'Respaldo', 'Instalado y activado', 'Importado', 'Reemplazado', 'Borrado', 'Tema', 'restaura el respaldo' ) as $needle ) {
			check( false !== strpos( $html, $needle ), "El informe dice «{$needle}»." );
		}
		// El informe corto: el contenido en una fila, «Nada necesita tu atención» en una línea y el detalle plegado.
		check( false !== strpos( $html, '<th scope="row">Contenido</th><td>contenido convertido</td>' ) && false !== strpos( $html, 'Nada necesita tu atención.' ) && false !== strpos( $html, '<details class="digi-migrate__detail"><summary>Detalle</summary><h3>Contenido</h3><p>detalle del contenido</p></details>' ), 'El contenido va en una fila, sin asuntos lo dice en una línea y el detalle va plegado.' );
		check( false !== strpos( $html, 'Responden igual: 2 de 2.' ), 'La portada dice cuántas responden igual.' );
		$GLOBALS['t']['content_attention'] = true;
		$html = Full::render( false, $last );
		check( false !== strpos( $html, '<h2 class="digi-migrate__attention-title">Necesita tu atención</h2><ul class="digi-migrate__attention" style="list-style:disc;margin-left:20px"><li>Revisa <a href="#">Portada</a>.</li></ul>' ) && strpos( $html, 'Necesita tu atención' ) < strpos( $html, '<details' ) && false === strpos( $html, 'Nada necesita' ), 'Lo que pide algo a una persona va antes del detalle, con su enlace.' );
		$cli = Full::text( Full::render( false, $last, 'cli' ) );
		check( false === strpos( $cli, '<' ) && false !== strpos( $cli, "Necesita tu atención\nRevisa Portada." ) && false !== strpos( $cli, 'Respaldo · backup-1.zip' ), 'WP-CLI da el mismo resumen en texto: ' . $cli );
		unset( $GLOBALS['t']['content_attention'] );
		check( ! get_option( Full::JOB ) && empty( $GLOBALS['t']['cron'][ Full::CRON ] ), 'La tarea se cierra y se quita su continuación.' );
		check( in_array( 'activation_hook:1', $GLOBALS['t']['log'], true ) && false === get_transient( 'elementor_activation_redirect' ), 'Migrar no deja la redirección de activación de Elements: la próxima pantalla no salta a su bienvenida.' );
		break;

	case 'backup_history':
		$GLOBALS['t']['job_vanishes'] = true;
		drive();
		$last = Full::last( false );
		check( '' === $last['failed'] && ! empty( $last['backup']['ok'] ) && 'backup-1.zip' === $last['backup']['file'], 'Un respaldo terminado que ya no está en el registro de trabajos se toma del historial de Backups: ' . $last['error'] );
		break;

	case 'backup_fails':
		$GLOBALS['t']['backup_fails'] = true;
		drive();
		$last = Full::last( false );
		check( 'backup' === $last['failed'] && false !== strpos( $last['error'], 'sin espacio' ), 'Se detiene en el respaldo con su motivo.' );
		check( array( 'install:digitalisimo-backups' ) === logged( 'install:' ), 'Sólo se instaló Backups.' );
		check( ! logged( 'deactivate:' ) && active( 'elementor/elementor.php' ) && active( 'seo-by-rank-math/rank-math.php' ), 'No se desactiva nada.' );
		check( 'hello-elementor' === get_option( 'stylesheet' ), 'No cambia el tema.' );
		nothing_deleted();
		check( false !== strpos( Full::render( false, $last ), 'No se borró nada' ), 'El informe dice que no se borró nada.' );
		check( false !== strpos( Full::render( false, $last ), '<li>Resuelve lo que dice el aviso de arriba y vuelve a pulsar Migrar' ) && false === strpos( Full::render( false, $last ), 'Nada necesita' ), 'Una migración detenida pide atención: nunca dice que no hay nada.' );
		break;

	case 'install_fails':
		$GLOBALS['t']['install_fails'] = array( 'digitalisimo-seo' );
		drive();
		$last = Full::last( false );
		check( 'install' === $last['failed'] && false !== strpos( $last['error'], 'DIGITALÍSIMO SEO' ), 'Se detiene en la instalación de SEO: ' . $last['error'] );
		check( ! active( ELEMENTS ) && active( 'elementor/elementor.php' ), 'No se activa nada a medias ni se migra el contenido.' );
		nothing_deleted();
		break;

	case 'import_fails':
		$GLOBALS['t']['import_fails'] = true;
		drive();
		$last = Full::last( false );
		check( 'import' === $last['failed'], 'Se detiene en la importación.' );
		check( active( 'seo-by-rank-math/rank-math.php' ), 'Rank Math sigue activo.' );
		check( 'hello-elementor' === get_option( 'stylesheet' ), 'No cambia el tema.' );
		nothing_deleted();
		break;

	case 'theme_child':
		// «Migrar hace todo» (propietario, 2026-11-23: «debe instalar, descargar el tema, actualizarlo y activarlo para
		// reemplazar, así como los plugins»): un hijo con PHP de wp_head y wp_footer, sin el tema propio ni DIGITALÍSIMO
		// Tools instalados. Un solo Migrar instala el tema, instala y activa Tools, deja el functions.php del hijo activo en
		// Código PHP, cambia de tema y verifica.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		drive();
		$last = Full::last( false );
		check( '' === $last['failed'], 'Termina: ' . $last['error'] );
		check( isset( $GLOBALS['t']['themes']['digitalisimo-theme'] ) && in_array( 'install:digitalisimo-theme', logged( 'install:' ), true ), 'El tema propio se instala desde la Release.' );
		check( in_array( 'install:digitalisimo-tools', logged( 'install:' ), true ) && in_array( 'activate:' . Full::TOOLS_FILE, logged( 'activate:' ), true ) && in_array( 'digitalisimo-tools', (array) $last['installed'], true ), 'DIGITALÍSIMO Tools se instala y se activa como un plugin más: ' . implode( ', ', logged( 'install:' ) ) );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['switched'] ) && ! empty( $last['verified'] ) && ! empty( $GLOBALS['t']['snippet_on'] ), 'Cambia al tema propio con el PHP del hijo activo en Tools, y verifica: ' . json_encode( $last['theme'][1], JSON_UNESCAPED_UNICODE ) );
		check( position( 'activate:' . Full::TOOLS_FILE ) < position( 'snippet_activate:digitalisimo-theme:hello-hijo' ) && position( 'snippet_activate:digitalisimo-theme:hello-hijo' ) < position( 'switch_theme:digitalisimo-theme' ), 'Orden: Tools, el fragmento, el cambio.' );
		check( ! installed_now( 'seo-by-rank-math/rank-math.php' ), 'Lo demás también se reemplaza.' );
		$html = Full::render( false, $last );
		check( false === strpos( $html, 'Apariencia' ) && false === strpos( $html, 'quedó instalado sin activar' ) && false !== strpos( $html, 'DIGITALÍSIMO Tools' ), 'El informe no pide nada a mano y dice que instaló Tools.' );
		break;

	case 'theme_child_tools':
		// DIGITALÍSIMO Tools instalado y activo pero anterior (sólo su importación, sin la vía de Migrar): Migrar lo actualiza
		// desde la Release en la misma pasada, como el tema, y sigue hasta el cambio.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		tools_installed( '1.0.40', true );
		$GLOBALS['t']['on_update']['digitalisimo-tools'] = static function () {
			tools_auto();
		};
		drive();
		$last = Full::last( false );
		check( array( 'from' => '1.0.40', 'to' => '1.0.48' ) === ( $last['upgraded']['digitalisimo-tools'] ?? null ) && '1.0.48' === $GLOBALS['t']['plugins'][ Full::TOOLS_FILE ]['Version'], 'Tools se actualiza de 1.0.40 a 1.0.48: ' . json_encode( $last['upgraded'] ?? null ) );
		check( logged( 'upgrader_deactivate:' . Full::TOOLS_FILE ) && active( Full::TOOLS_FILE ) && ! in_array( 'digitalisimo-tools', (array) $last['activated'], true ), 'WordPress lo desactiva para actualizarlo y Migrar lo deja activo en la misma petición, sin contarlo como «activado» por Migrar.' );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['switched'] ) && ! empty( $last['verified'] ) && ! empty( $GLOBALS['t']['snippet_on'] ), 'Y en la misma pasada cambia, con el fragmento activo: ' . json_encode( $last['theme'][1], JSON_UNESCAPED_UNICODE ) );
		check( false !== strpos( (string) end( $GLOBALS['t']['imports'] )[0]['code'], "if ( function_exists( 'digitalisimo_theme_parity' ) ) {\n" . substr( PHP_CHILD, 6 ) ), 'Su functions.php va a Tools tal cual, dentro de la condición del tema propio.' );
		check( false !== strpos( Full::render( false, $last ), 'DIGITALÍSIMO Tools 1.0.40 → 1.0.48' ), 'El informe dice que actualizó Tools.' );
		break;

	case 'theme_child_covered':
		// El filtro de importación de Tools cargado pero Tools sin activar ni instalar en el sitio: Migrar lo instala y lo
		// activa antes de importar nada; nunca cuenta como cubierto un fragmento con Tools inactivo.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet']                                = 'hello-hijo';
		$GLOBALS['t']['carry']                                      = true;
		$GLOBALS['t']['filters']['digitalisimo_tools_php_import'][] = static function ( $result, $items ) {
			$GLOBALS['t']['imports'][] = $items;
			return array( 'digitalisimo-theme:hello-hijo' => 'created' );
		};
		drive();
		$last = Full::last( false );
		check( in_array( 'activate:' . Full::TOOLS_FILE, logged( 'activate:' ), true ) && 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['verified'] ), 'Migrar activa Tools y cambia: ' . json_encode( $last['theme'][1], JSON_UNESCAPED_UNICODE ) );
		check( position( 'activate:' . Full::TOOLS_FILE ) < position( 'switch_theme:digitalisimo-theme' ), 'Tools se activa antes del cambio.' );
		break;

	case 'theme_child_ok':
		// Hijo típico (plantilla oficial): pasa al tema propio, la portada se pinta con su hoja y Hello no se borra.
		child_theme( 'hello-hijo-ok', 'Hello Hijo OK', OFFICIAL_CHILD );
		child_not_copied( 'hello-hijo-ok' ); // Sin uploads, la copia del tema propio queda incompleta.
		$GLOBALS['t']['child_sheet'] = 'hello-hijo-ok';
		$GLOBALS['t']['carry']       = true;
		$state                       = drive();
		$last                        = Full::last( false );
		check( '' === $last['failed'] && 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['switched'] ), 'El hijo típico pasa al tema propio: ' . json_encode( $last['theme'][1] ) );
		$want = array( 'blockers' => '', 'files' => '', 'risks' => '', 'covered' => false, 'carried' => 1, 'tools' => false, 'tools_old' => false, 'filter' => false, 'wrap' => true, 'imported' => '', 'activate' => '', 'hello_paths' => false );
		$got  = array_diff_key( (array) $last['theme'][1]['child_facts'], array( 'hash' => 1 ) );
		ksort( $want );
		ksort( $got );
		check( $want === $got, 'Se lee: una hoja que se trae, sin bloqueos: ' . json_encode( $last['theme'][1]['child_facts'] ) );
		check( ! empty( $last['verified'] ) && 2 === count( $last['verify'] ), 'La portada y la página responden y se pintan igual.' );
		check( isset( $GLOBALS['t']['themes']['hello-elementor'], $GLOBALS['t']['themes']['hello-hijo-ok'] ) && false !== strpos( (string) ( $last['kept']['hello-elementor'] ?? '' ), 'depende de Hello' ), 'Hello y el hijo se quedan (el tema propio carga la hoja del hijo desde su carpeta): ' . json_encode( $last['kept'] ) );
		break;

	case 'theme_child_files':
		// Plantilla del hijo + PHP en functions.php ya activo en Tools: la plantilla ya no frena el cambio; la verificación
		// lo comprueba y el informe lo dice.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		file_put_contents( TMP . '/themes/hello-hijo/header.php', "<?php\necho '<header>Hijo</header>';\n" );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['verified'] ) && ! empty( $GLOBALS['t']['snippet_on'] ), 'Con plantillas en el hijo, Migrar cambia y verifica: ' . json_encode( $last['theme'][1], JSON_UNESCAPED_UNICODE ) );
		check( (bool) preg_grep( '/header\.php: plantilla que sustituye la del tema/', (array) $last['notes'] ), 'El informe dice qué archivos del hijo no usa el tema propio: ' . json_encode( $last['notes'], JSON_UNESCAPED_UNICODE ) );
		// Revisión adversarial A2: header.php pinta todas las vistas: se compara también una de cada tipo (aquí la de 404,
		// que no estaba entre las de siempre), y el hijo no se borra.
		check( (bool) preg_grep( '/digitalisimo-migrar-comprobacion-404/', (array) $GLOBALS['t']['fetched'] ), 'Se compara también una vista de cada tipo (404).' );
		check( isset( $GLOBALS['t']['themes']['hello-hijo'] ) && ! logged( 'delete_theme:hello-hijo' ) && false !== strpos( (string) ( $last['kept']['child:hello-hijo'] ?? '' ), 'plantillas o archivos propios' ), 'El hijo con plantillas no se borra: ' . json_encode( $last['kept'], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_child_files_only':
		// Sólo archivos del hijo (functions.php típico y un theme.json): cambia, sin importar nada, y se comprueba.
		child_theme( 'hello-hijo-ok', 'Hello Hijo OK', OFFICIAL_CHILD );
		file_put_contents( TMP . '/themes/hello-hijo-ok/theme.json', '{"version":2}' );
		child_not_copied( 'hello-hijo-ok' );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo-ok';
		$GLOBALS['t']['carry']       = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['verified'] ) && array() === (array) ( $GLOBALS['t']['imports'] ?? array() ), 'Sólo archivos del hijo: cambia sin importar nada: ' . json_encode( $last['theme'][1], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_child_risky':
		// Su PHP usa una constante de Hello que el tema no declara (HELLO_PLUS_VERSION): con el tema propio podría hacer otra
		// cosa. Migrar lo importa igual, lo activa y cambia; la verificación decide (aquí la portada responde igual).
		child_theme( 'hello-hijo', 'Hello Hijo', OFFICIAL_CHILD . "add_action( 'wp_head', function () {\n\techo '<meta name=\"v\" content=\"' . HELLO_PLUS_VERSION . '\">';\n} );\n" );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		check( false !== strpos( (string) $last['theme'][1]['child_facts']['risks'], 'HELLO_PLUS_VERSION' ) && 1 <= count( (array) ( $GLOBALS['t']['imports'] ?? array() ) ) && 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['verified'] ) && ! empty( $GLOBALS['t']['snippet_on'] ), 'Con un riesgo se importa, se activa y cambia; lo comprueba la verificación: ' . json_encode( $last['theme'][1], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_child_network':
		// Tools activo en el sitio, pero su importación no está cargada en la petición de Migrar (otro sitio de la red) y no
		// se puede reinstalar: el motivo lo dice así, sin pasos a mano.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		update_option( 'active_plugins', array_merge( (array) get_option( 'active_plugins', array() ), array( Full::TOOLS_FILE ) ) );
		$GLOBALS['t']['install_fails'] = array( 'digitalisimo-tools' );
		drive();
		$why = (string) Full::last( false )['theme'][1]['reason'];
		check( 'hello-hijo' === get_option( 'stylesheet' ) && false !== strpos( $why, 'sitio principal de la red' ) && false === strpos( $why, 'vuelve a pulsar' ), 'Lo dice así: ' . $why );
		break;

	case 'theme_child_skipped':
		// Revisión adversarial M3: el fragmento que Migrar dejó lo borró una persona en Tools (la importación contesta
		// skipped). Migrar no lo vuelve a crear ni lo activa: el hijo se queda y el informe lo dice.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		tools_auto();
		$GLOBALS['t']['import_answer'] = 'skipped';
		drive();
		$last = Full::last( false );
		$why  = (string) $last['theme'][1]['reason'];
		check( ! logged( 'snippet_reset' ) && ! logged( 'snippet_activate' ) && 'hello-hijo' === get_option( 'stylesheet' ) && false !== strpos( $why, 'una persona borró su fragmento' ), 'Borrado por una persona: no renace ni se activa, y lo dice: ' . $why );
		break;

	case 'theme_child_mismatch':
		// Revisión adversarial M3: el fragmento se editó en Tools y ya no es el functions.php del hijo (Tools contesta
		// mismatch). Migrar no sustituye lo editado: el hijo se queda y el informe dice qué decidir.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet']   = 'hello-hijo';
		$GLOBALS['t']['carry']         = true;
		$GLOBALS['t']['mismatch_once'] = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		$why  = (string) $last['theme'][1]['reason'];
		check( ! logged( 'snippet_reset' ) && empty( $GLOBALS['t']['snippet_on'] ) && 'hello-hijo' === get_option( 'stylesheet' ) && false !== strpos( $why, 'una persona editó su fragmento' ), 'Editado por una persona: no se sustituye ni se activa, y lo dice: ' . $why );
		break;

	case 'theme_child_nowrap':
		// Un functions.php con namespace no admite la condición del tema propio: Migrar lo deja en Tools tal cual y lo activa
		// justo después del cambio, en la misma petición (nunca corren el hijo y el fragmento a la vez).
		child_theme( 'hello-hijo', 'Hello Hijo', "<?php\nnamespace Hijo;\nadd_action( 'wp_head', function () {\n\techo '<style>.x{color:red}</style>';\n} );\n" );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		$at   = position( 'switch_theme:digitalisimo-theme' );
		check( 'activated' === ( $last['theme'][1]['child_facts']['activate'] ?? '' ) && ! empty( $last['theme'][1]['child_facts']['covered'] ) && 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['verified'] ) && ! empty( $GLOBALS['t']['snippet_on'] ), 'Sin la condición: cambia y el fragmento queda activo: ' . json_encode( $last['theme'][1], JSON_UNESCAPED_UNICODE ) );
		check( $at > -1 && position( 'snippet_activate:digitalisimo-theme:hello-hijo' ) === $at + 1, 'Se activa justo después del cambio, en la misma petición.' );
		check( false === strpos( (string) end( $GLOBALS['t']['imports'] )[0]['code'], 'digitalisimo_theme_parity' ) && hash( 'sha256', (string) end( $GLOBALS['t']['imports'] )[0]['code'] ) === ( $last['theme'][1]['snippet'] ?? '' ), 'Va a Tools tal cual y Migrar recuerda ese código para la vuelta atrás.' );
		break;

	case 'theme_child_nowrap_paused':
		// Revisión adversarial M1: el fragmento sin la condición, activado justo después del cambio, lo pausa el guardián en
		// la primera petición con el tema propio. verify lo ve, vuelve al hijo y el hijo no se borra.
		child_theme( 'hello-hijo', 'Hello Hijo', "<?php\nnamespace Hijo;\nadd_action( 'wp_head', function () {\n\techo '<style>.x{color:red}</style>';\n} );\n" );
		$GLOBALS['t']['child_sheet']     = 'hello-hijo';
		$GLOBALS['t']['carry']           = true;
		$GLOBALS['t']['pause_on_switch'] = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		check( in_array( 'switch_theme:digitalisimo-theme', $GLOBALS['t']['log'], true ) && 'hello-hijo' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['reverted'] ) && empty( $last['verified'] ), 'Pausado por el guardián: verify lo ve y vuelve al hijo: ' . json_encode( $last['theme'][1], JSON_UNESCAPED_UNICODE ) );
		check( isset( $GLOBALS['t']['themes']['hello-hijo'] ) && ! logged( 'delete_theme' ), 'El hijo no se borra.' );
		break;

	case 'theme_switch_throw':
		// Revisión adversarial M4: algo lanza justo después de cambiar el tema (al activar el fragmento sin la condición).
		// La vuelta atrás ve el cambio (estaba guardado) y vuelve al hijo.
		child_theme( 'hello-hijo', 'Hello Hijo', "<?php\nnamespace Hijo;\nadd_action( 'wp_head', function () {\n\techo '<style>.x{color:red}</style>';\n} );\n" );
		$GLOBALS['t']['child_sheet']    = 'hello-hijo';
		$GLOBALS['t']['carry']          = true;
		$GLOBALS['t']['crash_activate'] = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		check( logged( 'crash' ) && 'hello-hijo' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['reverted'] ) && 'theme' === $last['failed'], 'Con una excepción tras el cambio, la vuelta atrás lo ve y vuelve al hijo: ' . json_encode( array( get_option( 'stylesheet' ), $last['theme'][1] ?? array(), $last['failed'] ), JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_switch_crash':
		// Revisión adversarial M4: la petición muere justo después de cambiar el tema (se emula con lo que quedó guardado en
		// ese instante). La vuelta siguiente sabe que ya cambió: no lee el tema propio como si fuera el hijo, no importa su
		// functions.php, no cambia dos veces y termina verificada con el fragmento del hijo activo.
		child_theme( 'hello-hijo', 'Hello Hijo', "<?php\nnamespace Hijo;\nadd_action( 'wp_head', function () {\n\techo '<style>.x{color:red}</style>';\n} );\n" );
		$GLOBALS['t']['child_sheet']    = 'hello-hijo';
		$GLOBALS['t']['carry']          = true;
		$GLOBALS['t']['crash_activate'] = true;
		$GLOBALS['t']['crash_snapshot'] = true;
		tools_auto();
		drive();
		// «Murió» ahí: el sitio con el tema propio, la tarea como estaba guardada en ese instante y sin informe.
		$dead = $GLOBALS['t']['dead_job'] ?? null;
		check( is_array( $dead ), 'Se guardó el estado en el instante del cambio.' );
		update_option( 'stylesheet', 'digitalisimo-theme' );
		update_option( 'template', 'digitalisimo-theme' );
		update_option( Full::JOB, $dead );
		delete_option( Full::LAST );
		$imported = count( (array) ( $GLOBALS['t']['imports'] ?? array() ) );
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true ) + 1;
		$state = request();
		for ( $i = 0; $i < 80 && empty( $state['done'] ); $i++ ) {
			$state = request();
		}
		$last = Full::last( false );
		check( ! empty( $last['theme'][1]['switched'] ) && 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['verified'] ) && ! empty( $GLOBALS['t']['snippet_on'] ), 'Tras la petición que murió, sigue y termina verificada con el fragmento activo: ' . json_encode( $last['theme'][1] ?? array(), JSON_UNESCAPED_UNICODE ) );
		check( $imported === count( (array) $GLOBALS['t']['imports'] ) && 1 === count( logged( 'switch_theme:digitalisimo-theme' ) ), 'Nunca importa el functions.php del tema propio ni cambia dos veces.' );
		break;

	case 'theme_revert_snippet_stuck':
		// Revisión adversarial M2: la portada no responde igual con el tema propio y el fragmento sin la condición no se
		// puede desactivar. Volver al hijo haría correr su PHP dos veces: el sitio se queda con el tema propio y lo dice.
		child_theme( 'hello-hijo', 'Hello Hijo', "<?php\nnamespace Hijo;\nadd_action( 'wp_head', function () {\n\techo '<style>.x{color:red}</style>';\n} );\n" );
		$GLOBALS['t']['child_sheet']      = 'hello-hijo';
		$GLOBALS['t']['carry']            = true;
		$GLOBALS['t']['break']            = true;
		$GLOBALS['t']['deactivate_fails'] = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		$deac = position( 'snippet_deactivate:digitalisimo-theme:hello-hijo:' . ( $last['theme'][1]['child_facts']['hash'] ?? '' ) );
		check( $deac > -1 && 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['revert_blocked'] ) && (bool) preg_grep( '/no se pudo desactivar/', (array) $last['notes'] ), 'Sin poder desactivar el fragmento sin condición, no vuelve al hijo y lo dice: ' . json_encode( array( get_option( 'stylesheet' ), $last['notes'] ), JSON_UNESCAPED_UNICODE ) );
		nothing_deleted();
		break;

	case 'theme_revert_order':
		// Revisión adversarial M2: al volver atrás, primero se desactiva el fragmento y después se vuelve al hijo.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		$GLOBALS['t']['break']       = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		$deac = array_keys( array_filter( $GLOBALS['t']['log'], static function ( $l ) { return 0 === strpos( $l, 'snippet_deactivate:' ); } ) );
		check( 'hello-hijo' === get_option( 'stylesheet' ) && $deac && reset( $deac ) < position( 'switch_theme:hello-hijo' ) && 'off' === ( $last['theme'][1]['snippet_off'] ?? '' ), 'Desactiva el fragmento antes de volver al hijo: ' . implode( ', ', array_slice( $GLOBALS['t']['log'], -12 ) ) );
		break;

	case 'switch_hook_throws':
		// Revisión adversarial H1: un gancho de switch_theme lanza con el tema propio ya escrito. La vuelta atrás lo ve y
		// nunca queda el tema propio sin el PHP del hijo.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet']     = 'hello-hijo';
		$GLOBALS['t']['carry']           = true;
		$GLOBALS['t']['throw_in_switch'] = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		check( ! ( 'digitalisimo-theme' === get_option( 'stylesheet' ) && empty( $GLOBALS['t']['snippet_on'] ) ), 'Nunca queda el tema propio sin el PHP del hijo tras una excepción dentro de switch_theme.' );
		break;

	case 'switch_hook_dies':
		// Revisión adversarial H1: la petición muere dentro de switch_theme (tema propio ya escrito). La vuelta siguiente lo
		// toma como cambiado: el PHP del hijo sigue activo (con y sin la condición) y nunca se dice «ya no es el hijo».
		foreach ( array( 'PHP_CHILD' => PHP_CHILD, 'NOWRAP' => "<?php\nnamespace Hijo;\nadd_action( 'wp_head', function () {\n\techo '<style>.x{color:red}</style>';\n} );\n" ) as $label => $code ) {
			$GLOBALS['t']['log'] = array();
			unset( $GLOBALS['t']['snippet_on'], $GLOBALS['t']['imports'], $GLOBALS['t']['dead_job'] );
			delete_option( Full::JOB ); delete_option( Full::LAST );
			$GLOBALS['t']['themes']['hello-elementor'] = array( 'Name' => 'Hello Elementor', 'Version' => '3.4.4' );
			update_option( 'template', 'hello-elementor' );
			child_theme( 'hello-hijo', 'Hello Hijo', $code );
			$GLOBALS['t']['child_sheet']     = 'hello-hijo';
			$GLOBALS['t']['carry']           = true;
			$GLOBALS['t']['throw_in_switch'] = true;
			if ( empty( $GLOBALS['t']['filters']['digitalisimo_tools_php_activate_import'] ) ) tools_auto();
			drive();
			$dead = $GLOBALS['t']['dead_job'] ?? null;
			if ( ! is_array( $dead ) ) { check( false, "$label: sin dead_job" ); continue; }
			// Murió dentro de switch_theme: opciones del tema ya escritas, tarea como estaba guardada antes del cambio.
			update_option( 'stylesheet', 'digitalisimo-theme' );
			update_option( 'template', 'digitalisimo-theme' );
			$GLOBALS['t']['snippet_on'] = $GLOBALS['t']['dead_snip'];
			update_option( Full::JOB, $dead );
			delete_option( Full::LAST );
			$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true ) + 1;
			$state = request();
			for ( $i = 0; $i < 80 && empty( $state['done'] ); $i++ ) { $state = request(); }
			$last = Full::last( false );
			check( ! ( 'digitalisimo-theme' === get_option( 'stylesheet' ) && empty( $GLOBALS['t']['snippet_on'] ) ), "$label: nunca queda el tema propio sin el PHP del hijo tras morir dentro de switch_theme." );
			check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['verified'] ) && false === strpos( (string) ( $last['theme'][1]['reason'] ?? '' ), 'ya no es el tema hijo' ), "$label: la vuelta siguiente lo toma como cambiado y termina verificada: " . json_encode( $last['theme'][1] ?? array(), JSON_UNESCAPED_UNICODE ) );
		}
		break;

	case 'revert_alien_back':
		// Revisión adversarial H3: la vuelta atrás apaga el fragmento y no puede volver al hijo (la caché da otro sitio): el
		// fragmento se vuelve a activar, porque el sitio sigue con el tema propio.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet']   = 'hello-hijo';
		$GLOBALS['t']['carry']         = true;
		$GLOBALS['t']['break']         = true;
		$GLOBALS['t']['alien_on_back'] = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		check( ! ( 'digitalisimo-theme' === get_option( 'stylesheet' ) && empty( $GLOBALS['t']['snippet_on'] ) ), 'Si la vuelta atrás no puede cambiar el tema, el fragmento vuelve a estar activo.' );
		break;

	case 'child_many_files':
		// Revisión adversarial H2: más de 2000 imágenes antes que single.php no lo esconden del lector del hijo.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		foreach ( array( 'assets', 'fonts', 'img', 'icons', 'vendor-js' ) as $d ) {
			@mkdir( TMP . '/themes/hello-hijo/' . $d, 0777, true );
			for ( $i = 0; $i < 2100; $i++ ) { file_put_contents( TMP . '/themes/hello-hijo/' . $d . '/i' . $i . '.svg', '<svg/>' ); }
		}
		file_put_contents( TMP . '/themes/hello-hijo/single.php', "<?php\nget_header();\necho 'mi entrada';\nget_footer();\n" );
		Full::child_reader() || ( @mkdir( TMP . '/themes/digitalisimo-theme/inc', 0777, true ) );
		require_once dirname( __DIR__ ) . '/digitalisimo-theme/inc/child.php';
		$found = Full::child_other_files( new WP_Theme( 'hello-hijo' ) );
		$order = array();
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( TMP . '/themes/hello-hijo', FilesystemIterator::SKIP_DOTS ) ) as $f ) { $order[] = basename( $f->getPathname() ); }
		check( (bool) $found, 'single.php se detecta aunque haya más de 2000 archivos antes que él.' );
		break;

	case 'child_many_files_retire':
		// Revisión adversarial H2: y ese hijo no se borra.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		foreach ( array( 'assets', 'fonts', 'img', 'icons', 'vendor-js' ) as $d ) {
			@mkdir( TMP . '/themes/hello-hijo/' . $d, 0777, true );
			for ( $i = 0; $i < 2100; $i++ ) { file_put_contents( TMP . '/themes/hello-hijo/' . $d . '/i' . $i . '.svg', '<svg/>' ); }
		}
		file_put_contents( TMP . '/themes/hello-hijo/single.php', "<?php\nget_header();\necho 'mi entrada';\nget_footer();\n" );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		check( ! logged( 'delete_theme:hello-hijo' ), 'El hijo que tiene single.php no se borra.' );
		break;

	case 'child_template_types':
		// Revisión adversarial H5: cada plantilla compara una vista de su tipo exacto. page-contacto.php compara la página
		// «contacto» (no la última publicada); single-portfolio.php sin entradas de ese tipo y los correos de WooCommerce no
		// tienen una vista fiable: el hijo se queda, el tema no cambia y el motivo nombra los archivos.
		child_theme( 'hello-hijo', 'Hello Hijo', OFFICIAL_CHILD );
		file_put_contents( TMP . '/themes/hello-hijo/page-contacto.php', "<?php\nget_header();\necho 'contacto';\nget_footer();\n" );
		$GLOBALS['t']['pages_by_path'] = array( 'contacto' => 'contacto' );
		$GLOBALS['t']['child_sheet']   = 'hello-hijo';
		$GLOBALS['t']['carry']         = true;
		child_not_copied( 'hello-hijo' );
		tools_auto();
		drive();
		$last = Full::last( false );
		check( (bool) preg_grep( '#/contacto/$#', (array) $GLOBALS['t']['fetched'] ) && 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['verified'] ), 'page-contacto.php compara la página contacto: ' . json_encode( array_values( array_unique( $GLOBALS['t']['fetched'] ) ) ) );
		break;

	case 'child_template_unverifiable':
		child_theme( 'hello-hijo', 'Hello Hijo', OFFICIAL_CHILD );
		file_put_contents( TMP . '/themes/hello-hijo/single-portfolio.php', "<?php\nget_header();\necho 'portafolio';\nget_footer();\n" );
		@mkdir( TMP . '/themes/hello-hijo/woocommerce/emails', 0777, true );
		file_put_contents( TMP . '/themes/hello-hijo/woocommerce/emails/customer-note.php', "<?php\necho 'nota';\n" );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		$why  = (string) ( $last['theme'][1]['reason'] ?? '' );
		check( 'hello-hijo' === get_option( 'stylesheet' ) && ! logged( 'switch_theme' ) && false !== strpos( $why, 'single-portfolio.php' ) && false !== strpos( $why, 'woocommerce/emails/customer-note.php' ) && ! logged( 'delete_theme' ), 'Sin una vista fiable, el hijo se queda y el motivo nombra los archivos: ' . $why );
		break;

	case 'child_cap_unreviewed':
		// Revisión adversarial NUEVA 1: 400 template-parts llenan el tope y esconden un correo de WooCommerce: lo no revisado
		// cuenta como plantilla sin vista fiable, el hijo se queda y el motivo lo dice.
		// H2/H5: más de 20 plantillas resolubles esconden un correo de WooCommerce (sin vista fiable).
		child_theme( 'hello-hijo', 'Hello Hijo', OFFICIAL_CHILD );
		@mkdir( TMP . '/themes/hello-hijo/template-parts', 0777, true );
		for ( $i = 0; $i < 400; $i++ ) { file_put_contents( TMP . '/themes/hello-hijo/template-parts/p' . $i . '.php', "<?php\necho 'x';\n" ); }
		@mkdir( TMP . '/themes/hello-hijo/woocommerce/emails', 0777, true );
		file_put_contents( TMP . '/themes/hello-hijo/woocommerce/emails/customer-note.php', "<?php\necho 'nota';\n" );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		child_not_copied( 'hello-hijo' );
		tools_auto();
		drive();
		$last = Full::last( false );
		$files = (string) ( $last['theme'][1]['child_facts']['files'] ?? '' );
		check( ! ( 'digitalisimo-theme' === get_option( 'stylesheet' ) && false === strpos( $files, 'customer-note' ) ), 'Con un correo de WooCommerce oculto tras el tope, el tema no cambia.' );
		check( 'hello-hijo' === get_option( 'stylesheet' ) && false !== strpos( (string) ( $last['theme'][1]['reason'] ?? '' ), 'quedan sin revisar' ), 'Con plantillas sin revisar tras el tope, el hijo se queda y el motivo lo dice: ' . ( $last['theme'][1]['reason'] ?? '' ) );
		break;

	case 'revert_hook_throws_back':
		// Revisión adversarial NUEVA 4: la vuelta atrás escribe el hijo y un gancho lanza: manda el tema activo de verdad.
		// H3: la vuelta atrás escribe el hijo y un gancho lanza: el informe no debe decir que sigue el tema propio.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet']      = 'hello-hijo';
		$GLOBALS['t']['carry']            = true;
		$GLOBALS['t']['break']            = true;
		$GLOBALS['t']['throw_after_back'] = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		check( ! ( 'hello-hijo' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['switched'] ) ), 'Con el hijo activo, la fila no queda como cambiada ni el informe dice que sigue el tema DIGITALÍSIMO.' );
		check( 'hello-hijo' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['reverted'] ) && (bool) preg_grep( '/dio un error/', (array) $last['notes'] ), 'Vuelto al hijo y el informe lo dice, con el error del gancho: ' . json_encode( $last['notes'], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'own_theme_child_php_off':
		// Revisión adversarial (hueco de H1): una pasada murió en el cambio sin la condición y no se retomó; el clic siguiente
		// encuentra el tema propio activo y el PHP del hijo sin activar: lo activa.
		// H1: hijo sin condición; la petición muere dentro de switch_theme y la tarea no se retoma (bloqueada o perdida):
		// el clic siguiente encuentra el tema propio activo.
		child_theme( 'hello-hijo', 'Hello Hijo', "<?php\nnamespace Hijo;\nadd_action( 'wp_head', function () {\n\techo '<style>.x{color:red}</style>';\n} );\n" );
		$GLOBALS['t']['child_sheet']     = 'hello-hijo';
		$GLOBALS['t']['carry']           = true;
		$GLOBALS['t']['throw_in_switch'] = true;
		tools_auto();
		drive();
		$dead = $GLOBALS['t']['dead_job'] ?? null;
		update_option( 'stylesheet', 'digitalisimo-theme' );
		update_option( 'template', 'digitalisimo-theme' );
		$GLOBALS['t']['snippet_on'] = $GLOBALS['t']['dead_snip'];
		// Como blocked(): la tarea termina tal como estaba guardada, sin volver atrás.
		$dead['done'] = true; $dead['failed'] = 'theme'; $dead['blocked'] = true;
		update_option( Full::LAST, $dead );
		delete_option( Full::JOB );
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true ) + 1;
		$state = request( true, 'clic2' );
		for ( $i = 0; $i < 80 && empty( $state['done'] ); $i++ ) { $state = request( false, 'clic2' ); }
		$last = Full::last( false );
		check( ! ( 'digitalisimo-theme' === get_option( 'stylesheet' ) && empty( $GLOBALS['t']['snippet_on'] ) ), 'Tras una pasada que murió en el cambio y no se retomó, el clic siguiente no deja el tema propio sin el PHP del hijo.' );
		check( ! empty( $GLOBALS['t']['snippet_on'] ) && (bool) preg_grep( '/Migrar activó «PHP del tema hijo Hello Hijo»/', (array) $last['notes'] ), 'Lo activa y lo dice: ' . json_encode( $last['notes'], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'child_home_author':
		// Revisión adversarial (sospechas): home.php con portada estática compara la página de entradas; author-<nombre>.php
		// compara a ese autor.
		child_theme( 'hello-hijo', 'Hello Hijo', OFFICIAL_CHILD );
		file_put_contents( TMP . '/themes/hello-hijo/home.php', "<?php\nget_header();\necho 'blog';\nget_footer();\n" );
		file_put_contents( TMP . '/themes/hello-hijo/author-ana.php', "<?php\nget_header();\necho 'ana';\nget_footer();\n" );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_for_posts', 55 );
		$GLOBALS['t']['permalinks'][55] = '/blog/';
		$GLOBALS['t']['authors']        = array( 'ana' => 7 );
		$GLOBALS['t']['child_sheet']    = 'hello-hijo';
		$GLOBALS['t']['carry']          = true;
		child_not_copied( 'hello-hijo' );
		tools_auto();
		drive();
		$last = Full::last( false );
		check( (bool) preg_grep( '#/blog/$#', (array) $GLOBALS['t']['fetched'] ) && (bool) preg_grep( '#/autor/7/$#', (array) $GLOBALS['t']['fetched'] ) && 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['verified'] ), 'home.php compara la página de entradas y author-ana.php a Ana: ' . json_encode( array_values( array_unique( $GLOBALS['t']['fetched'] ) ) ) );
		break;

	case 'baseline_owner_changes':
		// Revisión adversarial NUEVA 3: una pasada falla y deja el sitio a medias; después el dueño cambia el texto de la
		// portada. La pasada siguiente compara con la referencia, no coincide y el informe ofrece empezar desde el sitio de
		// ahora; con eso, la siguiente termina en verde (nunca queda bloqueado).
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		$GLOBALS['t']['break']       = true;
		tools_auto();
		drive();
		check( empty( Full::last( false )['verified'] ) && Full::baseline( false ), 'Primera pasada a medias: queda la referencia.' );
		$GLOBALS['t']['break']   = false;
		$GLOBALS['t']['changed'] = true;
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true ) + 1;
		$state = request( true, 'clic2' );
		for ( $i = 0; $i < 80 && empty( $state['done'] ); $i++ ) { $state = request( false, 'clic2' ); }
		$l2   = Full::last( false );
		$html = Full::render( false, $l2 );
		check( empty( $l2['verified'] ) && false !== strpos( $html, 'digi-migrate__fresh' ) && false !== strpos( $html, 'Migrar tomando el sitio de ahora como referencia' ), 'No coincide con la de antes: el informe ofrece empezar desde el sitio de ahora.' );
		check( false !== strpos( $html, 'se da por bueno' ) && false !== strpos( $html, 'se borra lo reemplazado' ), 'El botón dice en llano qué se da por bueno y qué se borra.' );
		$err = $l2;
		$err['verify'] = array( array( 'site' => 1, 'url' => 'http://example.test/', 'ok' => false, 'reason' => 'Después de cambiar el tema, la portada respondió HTTP 500.' ) );
		check( false === strpos( Full::render( false, $err ), 'digi-migrate__fresh' ), 'Con un error (5xx o de PHP) no se ofrece empezar desde el sitio de ahora.' );
		Full::drop_baseline( false ); // Lo que hace el botón (Full::ajax() con fresh_baseline).
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true ) + 1;
		$state = request( true, 'clic3' );
		for ( $i = 0; $i < 80 && empty( $state['done'] ); $i++ ) { $state = request( false, 'clic3' ); }
		check( ! empty( Full::last( false )['verified'] ) && 'digitalisimo-theme' === get_option( 'stylesheet' ), 'Desde el sitio de ahora, termina en verde: ' . ( Full::last( false )['error'] ?? '' ) );
		break;

	case 'template_checks_die':
		// Revisión adversarial NUEVA 2: la petición muere tomando las huellas de las plantillas; la vuelta siguiente las toma
		// antes de cambiar el tema.
		// H5/H10: la petición muere (max_execution_time) mientras template_checks toma las huellas de las plantillas.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		file_put_contents( TMP . '/themes/hello-hijo/page-contacto.php', "<?php\nget_header();\necho 'contacto';\nget_footer();\n" );
		$GLOBALS['t']['pages_by_path']   = array( 'contacto' => 'contacto' );
		$GLOBALS['t']['child_sheet']     = 'hello-hijo';
		$GLOBALS['t']['carry']           = true;
		$GLOBALS['t']['die_in_template'] = true;
		child_not_copied( 'hello-hijo' );
		tools_auto();
		drive();
		$dead = $GLOBALS['t']['dead_job'] ?? null;
		if ( ! is_array( $dead ) ) { check( false, 'sin dead_job' ); break; }
		update_option( 'stylesheet', 'hello-hijo' );
		update_option( 'template', 'hello-elementor' );
		$GLOBALS['t']['snippet_on'] = $GLOBALS['t']['dead_snip'];
		update_option( Full::JOB, $dead );
		delete_option( Full::LAST );
		$GLOBALS['t']['fetched'] = array();
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true ) + 1;
		$state = request();
		for ( $i = 0; $i < 80 && empty( $state['done'] ); $i++ ) { $state = request(); }
		$last = Full::last( false );
		$cmp  = (bool) preg_grep( '#/contacto/#', (array) $GLOBALS['t']['fetched'] );
		check( ! ( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! $cmp ), 'Tras morir en template_checks, el tema no cambia sin comparar la vista de page-contacto.php.' );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && $cmp && ! empty( $last['verified'] ), 'Tras morir en las huellas, las toma y termina verificada: ' . json_encode( $last['verified'] ?? null ) );
		break;

	case 'baseline_after_update':
		// Revisión adversarial (H6 reabierto): la pasada 1 deja el sitio a medias, se actualiza Migración y se reintenta: el
		// reintento sigue comparando con la portada de antes de la pasada 1 y no borra nada.
		// H6 original: la pasada 1 deja el sitio a medias (plugins retirados, tema vuelto atrás); el dueño ACTUALIZA Migración
		// y reintenta. El daño de la pasada 1 (texto perdido) sigue ahí. ¿Compara con la portada de antes de la pasada 1?
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo'; $GLOBALS['t']['carry'] = true; $GLOBALS['t']['break'] = true;
		tools_auto(); drive();
		$l1 = Full::last( false );
		$b  = get_option( Full::BASELINE );
		if ( is_array( $b ) ) { $b['version'] = '1.0.27'; update_option( Full::BASELINE, $b ); } // Migración se actualizó después de la pasada 1.
		$GLOBALS['t']['break']   = false;
		$GLOBALS['t']['changed'] = true; // Daño que dejó la pasada 1 (contenido convertido que perdió texto).
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true ) + 1;
		$state = request( true, 'clic2' );
		for ( $i = 0; $i < 80 && empty( $state['done'] ); $i++ ) { $state = request( false, 'clic2' ); }
		$l2 = Full::last( false );
		check( ! empty( $l2['snap_from'] ), 'Tras actualizar Migración, el reintento sigue comparando con la portada de antes de la pasada a medias.' );
		check( empty( $l2['verified'] ) && ! logged( 'delete' ), 'Y como no coincide, no borra el hijo, Hello ni lo reemplazado: ' . implode( ',', logged( 'delete' ) ) );
		break;

	case 'own_child_php_manual':
		// Revisión adversarial: un sitio que se pasó al tema propio a mano, con el PHP del hijo importado y sin activar a
		// propósito: Migrar no lo activa, sólo lo informa.
		// Hueco de H1 (arreglo): el sitio ya usa el tema propio desde hace tiempo (cambiado a mano, PHP del hijo importado y
		// sin activar a propósito). Migrar lo activa: ¿se verifica? Ese PHP da un 500 con el tema propio.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo'; $GLOBALS['t']['carry'] = true;
		tools_auto();
		// Importado, sin revisar (como lo deja el tema al cambiar a mano).
		@mkdir( TMP . '/themes', 0777, true );
		@symlink( dirname( __DIR__ ) . '/digitalisimo-theme', TMP . '/themes/digitalisimo-theme' );
		update_option( 'stylesheet', 'digitalisimo-theme' ); update_option( 'template', 'digitalisimo-theme' );
		$GLOBALS['t']['themes']['digitalisimo-theme'] = array( 'Name' => 'DIGITALÍSIMO', 'Version' => '1.0.3' );
		update_option( 'digitalisimo_theme_switch', array( 'origin' => array( 'stylesheet' => 'hello-hijo', 'template' => 'hello-elementor', 'family' => 'hello' ), 'last' => array( 'stylesheet' => 'hello-hijo', 'template' => 'hello-elementor' ) ) );
		$GLOBALS['t']['break_with_snippet'] = true;
		drive();
		$last = Full::last( false );
		check( ! ( ! empty( $GLOBALS['t']['snippet_on'] ) && empty( $last['verified'] ) ), 'Si el PHP que activó rompe la portada, no lo deja activo.' );
		check( empty( $GLOBALS['t']['snippet_on'] ) && ! logged( 'snippet_activate' ) && (bool) preg_grep( '/el cambio de tema no lo hizo Migrar/', (array) $last['notes'] ), 'No lo activa y lo dice: ' . json_encode( $last['notes'], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'own_child_php_breaks':
		// Revisión adversarial: el PHP del hijo que Migrar activa con el tema propio ya activo rompe la portada: verify lo ve,
		// lo desactiva y el sitio queda como estaba.
		// Revisión adversarial (hueco de H1): una pasada murió en el cambio sin la condición y no se retomó; el clic siguiente
		// encuentra el tema propio activo y el PHP del hijo sin activar: lo activa.
		// H1: hijo sin condición; la petición muere dentro de switch_theme y la tarea no se retoma (bloqueada o perdida):
		// el clic siguiente encuentra el tema propio activo.
		child_theme( 'hello-hijo', 'Hello Hijo', "<?php\nnamespace Hijo;\nadd_action( 'wp_head', function () {\n\techo '<style>.x{color:red}</style>';\n} );\n" );
		$GLOBALS['t']['child_sheet']     = 'hello-hijo';
		$GLOBALS['t']['carry']           = true;
		$GLOBALS['t']['throw_in_switch'] = true;
		tools_auto();
		drive();
		$dead = $GLOBALS['t']['dead_job'] ?? null;
		update_option( 'stylesheet', 'digitalisimo-theme' );
		update_option( 'template', 'digitalisimo-theme' );
		$GLOBALS['t']['snippet_on'] = $GLOBALS['t']['dead_snip'];
		// Como blocked(): la tarea termina tal como estaba guardada, sin volver atrás.
		$dead['done'] = true; $dead['failed'] = 'theme'; $dead['blocked'] = true;
		update_option( Full::LAST, $dead );
		delete_option( Full::JOB );
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true ) + 1;
		$GLOBALS['t']['break_with_snippet'] = true; // Con ese PHP activo, la portada da un 500.
		$state = request( true, 'clic2' );
		for ( $i = 0; $i < 80 && empty( $state['done'] ); $i++ ) { $state = request( false, 'clic2' ); }
		$last = Full::last( false );
		$last = Full::last( false );
		check( logged( 'snippet_activate' ) && empty( $GLOBALS['t']['snippet_on'] ) && empty( $last['verified'] ) && (bool) preg_grep( '/volvió a desactivar «PHP del tema hijo Hello Hijo»/', (array) $last['notes'] ) && 'digitalisimo-theme' === get_option( 'stylesheet' ), 'Lo activó, la portada no respondía y lo desactivó: ' . json_encode( $last['notes'], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'blocked_leaves_baseline':
		// Revisión adversarial (bajo): una pasada que termina por blocked() después de retirar plugins deja su referencia.
		$m = new ReflectionMethod( Full::class, 'blocked' );
		$m->setAccessible( true );
		$m->invoke( null, array( 'stage' => 'import', 'started' => 1000, 'retired' => array( 'rank-math' ), 'checks' => array( array( 1, 'http://example.test/' ) ), 'theme' => array() ) + Full::fresh( false, 'b1' ), 'la caché da otro sitio' );
		$b = get_option( Full::BASELINE );
		check( is_array( $b ) && ! empty( $b['altered'] ) && Full::baseline( false ), 'Tras retirar plugins y quedar bloqueada, queda la referencia: ' . json_encode( $b ) );
		break;

	case 'own_snippet_unrelated_fail':
		// Revisión adversarial (cierre): el PHP del hijo que Migrar activó con el tema propio ya activo se apaga porque otra
		// página no responde igual; tras el botón, la pasada siguiente reconoce esa fila como suya y lo vuelve a activar.
		// Hueco H1 con verify que falla por otra cosa: ¿el PHP del hijo que corría por Migrar vuelve a apagarse?
		child_theme( 'hello-hijo', 'Hello Hijo', "<?php\nnamespace Hijo;\nadd_action( 'wp_head', function () {\n\techo '<style>.x{color:red}</style>';\n} );\n" );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo'; $GLOBALS['t']['carry'] = true; $GLOBALS['t']['throw_in_switch'] = true;
		tools_auto(); drive();
		$dead = $GLOBALS['t']['dead_job'] ?? null;
		update_option( 'stylesheet', 'digitalisimo-theme' ); update_option( 'template', 'digitalisimo-theme' );
		$GLOBALS['t']['snippet_on'] = $GLOBALS['t']['dead_snip'];
		$dead['done'] = true; $dead['failed'] = 'theme'; $dead['blocked'] = true;
		update_option( Full::LAST, $dead ); delete_option( Full::JOB );
		$GLOBALS['t']['changed'] = true; // Otra página no responde igual (nada que ver con el PHP del hijo).
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true ) + 1;
		$state = request( true, 'clic2' );
		for ( $i = 0; $i < 80 && empty( $state['done'] ); $i++ ) { $state = request( false, 'clic2' ); }
		$l = Full::last( false );
		$html = Full::render( false, $l );
		check( empty( $l['verified'] ) && ! (bool) preg_grep( '/Con «PHP del tema hijo/', (array) $l['notes'] ) && (bool) preg_grep( '/Algo no respondió igual en esta pasada \(/', (array) $l['notes'] ), 'La nota da la causa real y no culpa al PHP del hijo: ' . json_encode( $l['notes'], JSON_UNESCAPED_UNICODE ) );
		Full::drop_baseline( false ); // El dueño pulsa «Migrar tomando el sitio de ahora como referencia».
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true ) + 1;
		$state = request( true, 'clic3' );
		for ( $i = 0; $i < 80 && empty( $state['done'] ); $i++ ) { $state = request( false, 'clic3' ); }
		$l = Full::last( false );
		check( ! ( 'digitalisimo-theme' === get_option( 'stylesheet' ) && empty( $GLOBALS['t']['snippet_on'] ) ), 'Tras el botón, el tema propio no queda sin el PHP del hijo.' );
		break;

	case 'theme_child_nowrap_refused':
		// Lo mismo, pero Tools no lo activa (el servidor cierra la edición de código): el sitio vuelve al hijo en esa misma
		// petición y el motivo lo dice.
		child_theme( 'hello-hijo', 'Hello Hijo', "<?php\nnamespace Hijo;\nadd_action( 'wp_head', function () {\n\techo '<style>.x{color:red}</style>';\n} );\n" );
		$GLOBALS['t']['child_sheet']    = 'hello-hijo';
		$GLOBALS['t']['carry']          = true;
		$GLOBALS['t']['snippet_refuse'] = 'blocked';
		tools_auto();
		drive();
		$last = Full::last( false );
		$why  = (string) $last['theme'][1]['reason'];
		check( 'hello-hijo' === get_option( 'stylesheet' ) && empty( $last['theme'][1]['switched'] ) && false !== strpos( $why, 'DISALLOW_FILE_EDIT' ) && false === strpos( $why, 'vuelve a pulsar' ), 'Sin activar, vuelve al hijo en la misma petición y lo dice: ' . $why );
		check( position( 'switch_theme:hello-hijo' ) === position( 'snippet_activate:digitalisimo-theme:hello-hijo' ) + 1, 'La vuelta va justo después del intento.' );
		break;

	case 'theme_child_auto':
		// Pedido del propietario del 2026-11-20 («quedamos que migrar debe hacer todo»): un hijo con PHP de wp_head y
		// wp_footer y el tema propio 1.0.0 instalado. Un solo Migrar actualiza el tema, deja el functions.php del hijo en
		// Tools, lo activa, cambia de tema y verifica.
		$GLOBALS['t']['themes']['digitalisimo-theme'] = array( 'Name' => 'DIGITALÍSIMO', 'UpdateURI' => Replacements::THEME_URI, 'Version' => '1.0.0' );
		old_theme_dir();
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		$wrap = digitalisimo_theme_child_wrap_php( PHP_CHILD, 'Hello Hijo' );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['switched'] ) && ! empty( $last['verified'] ) && '' === $last['failed'], 'Un solo Migrar termina con el tema propio y verificado: ' . json_encode( $last['theme'][1], JSON_UNESCAPED_UNICODE ) );
		check( ! empty( $GLOBALS['t']['snippet_on'] ) && hash( 'sha256', $wrap ) === ( $last['theme'][1]['snippet'] ?? '' ) && in_array( 'snippet_activate:digitalisimo-theme:hello-hijo', $GLOBALS['t']['log'], true ), 'El fragmento del hijo queda activo y Migrar recuerda cuál activó.' );
		check( position( 'snippet_activate:digitalisimo-theme:hello-hijo' ) < position( 'switch_theme:digitalisimo-theme' ), 'Se activa antes del cambio de tema.' );
		$between = array_slice( $GLOBALS['t']['log'], position( 'install:digitalisimo-theme' ), position( 'snippet_activate:digitalisimo-theme:hello-hijo' ) - position( 'install:digitalisimo-theme' ) );
		check( in_array( 'request', $between, true ), 'Tras actualizar el tema, el hijo se lee en una petición nueva (con el lector nuevo).' );
		check( hash( 'sha256', $wrap ) === ( $GLOBALS['t']['snippet_hash'] ?? '' ), 'Migrar pasa a Tools el hash del functions.php del hijo leído del disco (Tools sólo activa ese código).' );
		check( ! logged( 'snippet_deactivate' ), 'Con todo bien, no se desactiva.' );
		$html = Full::render( false, $last );
		check( false !== strpos( $html, 'Migrar activó «PHP del tema hijo Hello Hijo»' ) && false !== strpos( $html, 'pulsa «Desactivar» en esa fila' ), 'El informe dice que lo activó y cómo desactivarlo.' );
		break;

	case 'theme_child_retire':
		// Con las hojas del hijo ya copiadas por el tema propio, al final se borran el hijo y Hello (están en el respaldo).
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet']   = 'hello-hijo';
		$GLOBALS['t']['carry']         = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['verified'] ), 'Cambia y verifica.' );
		check( ! isset( $GLOBALS['t']['themes']['hello-hijo'], $GLOBALS['t']['themes']['hello-elementor'] ) && position( 'delete_theme:hello-hijo' ) < position( 'delete_theme:hello-elementor' ), 'El hijo y después Hello se borran: ' . json_encode( $last['kept'], JSON_UNESCAPED_UNICODE ) );
		check( false !== strpos( Full::render( false, $last ), 'Tema hijo «Hello Hijo»' ), 'El informe dice que se borró (y cómo volver: el respaldo).' );
		check( logged( 'refs:post_content:plain' ) && logged( 'refs:meta_value:json' ) && logged( 'refs:option_value:url' ) && ! is_dir( TMP . '/themes/hello-hijo' . Full::RETIRING ) && empty( $last['deleting_theme'] ), 'Antes busca enlaces a su carpeta en el contenido, los datos y las opciones, y no deja nada apartado.' );
		break;

	case 'theme_child_retire_file_edit':
		// Revisión crítica (2026-11-30): con DISALLOW_FILE_EDIT el PHP del hijo pasa a Tools y el tema cambia, pero el hijo no
		// se borra: con el editor de Código PHP cerrado, volver al hijo es la forma de recuperar su PHP si se detiene.
		define( 'DISALLOW_FILE_EDIT', true );
		$GLOBALS['t']['no_caps'] = array( 'edit_themes' );
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		tools_auto();
		$GLOBALS['t']['filters']['digitalisimo_tools_php_import_file_edit'][] = static function () {
			return true;
		};
		drive();
		$last = Full::last( false );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['verified'] ) && ! empty( $GLOBALS['t']['snippet_on'] ), 'Con DISALLOW_FILE_EDIT cambia, verifica y su PHP corre en Tools.' );
		check( isset( $GLOBALS['t']['themes']['hello-hijo'] ) && ! logged( 'delete_theme:hello-hijo' ) && false !== strpos( (string) ( $last['kept']['child:hello-hijo'] ?? '' ), 'DISALLOW_FILE_EDIT' ), 'El hijo se queda y el informe dice por qué: ' . json_encode( $last['kept'], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_child_retire_kept':
		// El tema propio todavía carga las hojas desde la carpeta del hijo: el hijo y Hello se quedan, con el motivo.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet']   = 'hello-hijo';
		$GLOBALS['t']['carry']         = true;
		child_not_copied( 'hello-hijo' );
		tools_auto();
		drive();
		$last = Full::last( false );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['verified'] ), 'Cambia y verifica.' );
		check( isset( $GLOBALS['t']['themes']['hello-hijo'], $GLOBALS['t']['themes']['hello-elementor'] ) && ! logged( 'delete_theme' ) && false !== strpos( (string) ( $last['kept']['child:hello-hijo'] ?? '' ), 'todavía carga archivos desde su carpeta' ), 'No se borra ningún tema: ' . json_encode( $last['kept'], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_child_hello_paths':
		// El PHP del hijo usa HELLO_THEME_PATH (una ruta de Hello que el tema propio no declara): el hijo se queda con su
		// motivo y Hello también. Si un tema futuro cubriera esa constante, Migrar igual dejaría Hello (`hello_paths`).
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD . "add_action( 'wp_footer', function () {\n\techo esc_html( HELLO_THEME_PATH );\n} );\n" );
		$GLOBALS['t']['child_sheet']     = 'hello-hijo';
		$GLOBALS['t']['carry']           = true;
		$GLOBALS['t']['pause_on_switch'] = true; // Con el tema propio la constante no existe: el guardián de Tools lo pausa.
		tools_auto();
		drive();
		$last = Full::last( false );
		check( false !== strpos( (string) ( $last['theme'][1]['child_facts']['risks'] ?? '' ), 'HELLO_THEME_PATH' ) && in_array( 'switch_theme:digitalisimo-theme', $GLOBALS['t']['log'], true ), 'El riesgo no frena el intento: ' . json_encode( $last['theme'][1], JSON_UNESCAPED_UNICODE ) );
		check( 'hello-hijo' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['reverted'] ) && empty( $last['verified'] ) && logged( 'snippet_deactivate' ), 'La verificación falla, vuelve sola al hijo y desactiva el fragmento: ' . $last['theme'][1]['reason'] );
		check( isset( $GLOBALS['t']['themes']['hello-elementor'], $GLOBALS['t']['themes']['hello-hijo'] ) && ! logged( 'delete_theme' ), 'No se borra ningún tema.' );
		unset( $GLOBALS['t']['themes']['hello-hijo'] ); // Como si el hijo ya no estuviera y el sitio usara el tema propio.
		update_option( 'stylesheet', 'digitalisimo-theme' );
		update_option( 'template', 'digitalisimo-theme' );
		$m = new ReflectionMethod( Full::class, 'cleanup_theme' );
		$m->setAccessible( true );
		$out = $m->invoke( null, array( 'theme' => array( 1 => array( 'switched' => true, 'hello' => true, 'child' => false, 'from' => 'hello-elementor', 'name' => 'Hello Hijo', 'child_facts' => array( 'hello_paths' => true ) ) ), 'kept' => array(), 'deleted' => array(), 'caps' => array( 'delete_themes' => true ) ) );
		check( false !== strpos( (string) ( $out['kept']['hello-elementor'] ?? '' ), 'constantes de ruta de Hello' ) && isset( $GLOBALS['t']['themes']['hello-elementor'] ), 'Con un fragmento que usa rutas de Hello, la limpieza deja Hello: ' . json_encode( $out['kept'] ?? array(), JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_child_retire_json':
		// La ruta del hijo sólo aparece con las barras escapadas de JSON (los datos de Elementor): el hijo se queda.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		$GLOBALS['t']['refs']        = array( 'meta_value:json' => '12' );
		tools_auto();
		drive();
		$last = Full::last( false );
		check( isset( $GLOBALS['t']['themes']['hello-hijo'] ) && ! logged( 'delete_theme' ) && false !== strpos( (string) ( $last['kept']['child:hello-hijo'] ?? '' ), 'los datos de «Inicio» (ID 12)' ), 'Con la ruta escapada en los datos de Elementor, se queda: ' . json_encode( $last['kept'], JSON_UNESCAPED_UNICODE ) );
		check( false !== strpos( (string) ( $GLOBALS['t']['last_option_sql'] ?? '' ), "option_name <> 'theme_mods_hello-hijo'" ) && false === strpos( (string) ( $GLOBALS['t']['last_option_sql'] ?? '' ), "'theme_mods_%'" ), 'Los ajustes del tema propio sí se miran; sólo se omiten los del propio hijo.' );
		break;

	case 'theme_child_retire_audit':
		// Caso real (digitalisimo.mx, 2026-12-09): el registro de la auditoría de calidad de DIGITALÍSIMO SEO
		// (`digitalisimo_quality_audit_<hash>`) guarda la dirección de cada hoja que vio, también style.css del hijo. Es un
		// registro propio de una revisión pasada, no algo que cargue el sitio: no impide borrar el hijo ni Hello.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		$GLOBALS['t']['ref_option']  = 'digitalisimo_quality_audit_29d9a8f22b046bf2390cb20f53e1222e';
		tools_auto();
		drive();
		$last = Full::last( false );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! isset( $GLOBALS['t']['themes']['hello-hijo'], $GLOBALS['t']['themes']['hello-elementor'] ), 'El registro de la auditoría no deja el hijo ni Hello: ' . json_encode( $last['kept'] ?? array(), JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_child_retire_option':
		// Y una opción cualquiera que enlaza su carpeta (widgets, ajustes) sí lo deja, con el motivo.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		$GLOBALS['t']['ref_option']  = 'widget_custom_html';
		tools_auto();
		drive();
		$last = Full::last( false );
		check( isset( $GLOBALS['t']['themes']['hello-hijo'], $GLOBALS['t']['themes']['hello-elementor'] ) && false !== strpos( (string) ( $last['kept']['child:hello-hijo'] ?? '' ), 'la opción widget_custom_html' ), 'Con una opción que enlaza su carpeta, se queda: ' . json_encode( $last['kept'] ?? array(), JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_child_retire_dir':
		// Su PHP usa __DIR__ (el tema lo reescribe, así que cambia), pero después del retiro apuntaría a otra carpeta: se queda.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD . "add_action( 'wp_footer', function () {\n\techo '<!-- ' . esc_html( basename( __DIR__ ) ) . ' -->';\n} );\n" );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && isset( $GLOBALS['t']['themes']['hello-hijo'] ) && false !== strpos( (string) ( $last['kept']['child:hello-hijo'] ?? '' ), 'lee archivos o rutas de su carpeta' ), 'Cambia, pero el hijo se queda: ' . json_encode( $last['kept'], JSON_UNESCAPED_UNICODE ) . ' ' . ( $last['theme'][1]['reason'] ?? '' ) );
		break;

	case 'theme_child_retire_core_include':
		// Caso real (digitalisimo.lat, 2026-12-09): su functions.php carga utilidades de WordPress para subir imágenes
		// (`require_once ABSPATH . 'wp-admin/includes/file.php'`). Eso no lee nada de la carpeta del hijo: se borra.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD . "add_action( 'rest_api_init', function () {\n\trequire_once ABSPATH . 'wp-admin/includes/file.php';\n\trequire_once ABSPATH . \"wp-admin/includes/media.php\";\n\trequire_once( ABSPATH . WPINC . '/class-wp-http.php' );\n} );\n" );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! isset( $GLOBALS['t']['themes']['hello-hijo'], $GLOBALS['t']['themes']['hello-elementor'] ), 'Incluir archivos de WordPress no deja el hijo: ' . json_encode( $last['kept'] ?? array(), JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_child_retire_core_copy':
	case 'theme_child_retire_core_exists':
	case 'theme_child_retire_core_editor':
	case 'theme_child_retire_core_spl':
	case 'theme_child_retire_core_dotdot':
	case 'theme_child_retire_core_hex':
	case 'theme_child_retire_core_octal':
	case 'theme_child_retire_core_unicode':
	case 'theme_child_retire_core_dollar':
	case 'theme_child_retire_core_brace':
	case 'theme_child_retire_core_lower':
	case 'theme_child_retire_core_namespace':
	case 'theme_child_retire_core_wpinc':
	case 'theme_child_retire_core_noabspath':
		// Revisión de ad6f6f13: la excepción de `require ABSPATH . 'wp-admin/…'` no puede esconder lecturas de la carpeta del
		// hijo (copy, file_exists, get_stylesheet_directory()…), rutas que salen de wp-admin con `..` o escapes, comillas
		// dobles con variables, una constante que sólo se parece a ABSPATH/WPINC ni un archivo con namespace: el hijo se queda.
		$neg = array(
			'copy' => "add_action( 'rest_api_init', function () {\n\trequire_once ABSPATH . 'wp-admin/includes/file.php';\n\t\$tmp = wp_tempnam( 'x' );\n\tcopy( get_stylesheet_directory() . '/img/x.jpg', \$tmp );\n} );\n",
			'exists' => "add_action( 'init', function () {\n\trequire_once ABSPATH . 'wp-admin/includes/image.php';\n\tif ( file_exists( get_theme_file_path( 'data/a.json' ) ) ) { \$GLOBALS['x'] = wp_json_file_decode( get_theme_file_path( 'data/a.json' ) ); }\n} );\n",
			'editor' => "add_action( 'init', function () {\n\trequire_once ABSPATH . 'wp-admin/includes/image.php';\n\t\$e = wp_get_image_editor( get_template_directory() . '/../hello-hijo/img/x.jpg' );\n} );\n",
			'spl' => "add_action( 'init', function () {\n\trequire_once ABSPATH . 'wp-admin/includes/file.php';\n\t\$f = new SplFileObject( WP_CONTENT_DIR . '/themes/' . 'hello-hijo/a.txt' );\n} );\n",
			'dotdot' => "add_action( 'init', function () {\n\trequire_once ABSPATH . 'wp-admin/../../a.php';\n} );\n",
			'hex' => "add_action( 'init', function () {\n\trequire_once ABSPATH . \"wp-admin/\\x2e\\x2e/wp-content/themes/hello-hijo/a.php\";\n} );\n",
			'octal' => "add_action( 'init', function () {\n\trequire_once ABSPATH . \"wp-admin/\\56\\56/wp-content/themes/hello-hijo/a.php\";\n} );\n",
			'unicode' => "add_action( 'init', function () {\n\trequire_once ABSPATH . \"wp-admin/\\u{2e}\\u{2e}/wp-content/themes/hello-hijo/a.php\";\n} );\n",
			'dollar' => "add_action( 'init', function () {\n\t\$f = '../wp-content/themes/' . 'hello-hijo/a';\n\trequire_once ABSPATH . \"wp-admin/\$f.php\";\n} );\n",
			'brace' => "add_action( 'init', function () {\n\t\$f = '../wp-content/themes/' . 'hello-hijo/a';\n\trequire_once ABSPATH . \"wp-admin/{\$f}.php\";\n} );\n",
			'lower' => "define( 'abspath', WP_CONTENT_DIR . '/themes/' . 'hello-hijo/' );\nadd_action( 'init', function () {\n\trequire_once abspath . 'wp-admin/includes/a.php';\n} );\n",
			'namespace' => "namespace Hijo;\ndefine( 'Hijo\\ABSPATH', \\WP_CONTENT_DIR . '/themes/' . 'hello-hijo/' );\n\\add_action( 'init', function () {\n\trequire_once ABSPATH . 'wp-admin/includes/a.php';\n} );\n",
			'wpinc' => "namespace Hijo;\nconst WPINC = '../wp-content/themes/' . 'hello-hijo';\n\\add_action( 'init', function () {\n\trequire_once ABSPATH . WPINC . '/a.php';\n} );\n",
			'noabspath' => "add_action( 'init', function () {\n\trequire_once ABSPATH . 'wp-admin/includes/file.php';\n\trequire get_stylesheet_directory() . '/inc/a.php';\n\t\$a = file_get_contents( get_stylesheet_directory() . '/inc/b.txt' );\n} );\n",
		);
		$code = $neg[ substr( $scenario, strlen( 'theme_child_retire_core_' ) ) ];
		// Un namespace tiene que ser lo primero del archivo.
		child_theme( 'hello-hijo', 'Hello Hijo', 0 === strpos( $code, 'namespace' ) ? "<?php\n" . $code : PHP_CHILD . $code );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		check( isset( $GLOBALS['t']['themes']['hello-hijo'], $GLOBALS['t']['themes']['hello-elementor'] ) && ! logged( 'delete_theme' ), 'El hijo y Hello se quedan (' . $scenario . '): ' . json_encode( $last['kept'] ?? array(), JSON_UNESCAPED_UNICODE ) . ' ' . (string) ( $last['theme'][1]['reason'] ?? '' ) );
		break;

	case 'theme_child_retire_child_include':
		// Y uno que incluye desde ABSPATH algo que no es de WordPress (o de su propia carpeta) sí lo deja.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD . "add_action( 'init', function () {\n\trequire_once ABSPATH . 'wp-admin/includes/file.php';\n\tinclude ABSPATH . 'wp-content/' . 'themes/x/extra.php';\n} );\n" );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && isset( $GLOBALS['t']['themes']['hello-hijo'] ) && false !== strpos( (string) ( $last['kept']['child:hello-hijo'] ?? '' ), 'lee archivos o rutas de su carpeta' ), 'Con otro include, se queda: ' . json_encode( $last['kept'] ?? array(), JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_child_retire_official':
		// La carpeta se llama hello-elementor-child (el handle de la plantilla oficial lleva ese nombre): eso no es leer su carpeta.
		child_theme( 'hello-elementor-child', 'Hello Elementor Child', OFFICIAL_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-elementor-child';
		$GLOBALS['t']['carry']       = true;
		drive();
		$last = Full::last( false );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! isset( $GLOBALS['t']['themes']['hello-elementor-child'] ) && ! isset( $GLOBALS['t']['themes']['hello-elementor'] ), 'El hijo oficial se retira, y Hello después: ' . json_encode( $last['kept'], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_child_retire_network':
		// Red: el sitio 1 ya usa el tema propio desde hello-hijo (un cambio anterior, sin la copia completa); hoy cambia el 2
		// desde el mismo hijo. El hijo se queda: el sitio 1 todavía carga sus archivos de ahí.
		make_network();
		child_theme( 'hello-hijo', 'Hello Hijo', OFFICIAL_CHILD );
		$GLOBALS['t']['options'][2]['stylesheet'] = 'hello-hijo';
		$GLOBALS['t']['options'][1]['stylesheet'] = 'digitalisimo-theme';
		$GLOBALS['t']['options'][1]['template']   = 'digitalisimo-theme';
		$GLOBALS['t']['options'][1]['digitalisimo_theme_child'] = array( 'v' => 1, 'child' => 'hello-hijo', 'parent' => 'hello-elementor', 'assets' => array( array( 'type' => 'style', 'handle' => 'hello-elementor-child-style', 'file' => 'style.css', 'from' => 'child' ) ) );
		$GLOBALS['t']['themes']['digitalisimo-theme'] = array( 'Name' => 'DIGITALÍSIMO', 'UpdateURI' => Replacements::THEME_URI, 'Version' => '1.0.1' );
		@mkdir( TMP . '/themes/digitalisimo-theme/inc', 0777, true );
		copy( dirname( __DIR__ ) . '/digitalisimo-theme/inc/child.php', TMP . '/themes/digitalisimo-theme/inc/child.php' );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		drive( 120 );
		$last = Full::last( true );
		check( 'digitalisimo-theme' === get_blog_option( 2, 'stylesheet' ) && isset( $GLOBALS['t']['themes']['hello-hijo'], $GLOBALS['t']['themes']['hello-elementor'] ) && ! logged( 'delete_theme' ), 'El sitio 2 cambia y no se borra ningún tema: ' . json_encode( $last['kept'] ?? array(), JSON_UNESCAPED_UNICODE ) );
		check( false !== strpos( (string) ( $last['kept']['child:hello-hijo'] ?? '' ), 'todavía carga archivos desde su carpeta' ), 'El motivo es la copia que le falta al otro sitio.' );
		break;

	case 'theme_child_retire_refs':
		// Una imagen del hijo enlazada por su ruta en los datos de Elementor: el hijo y Hello se quedan, con el motivo.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet']   = 'hello-hijo';
		$GLOBALS['t']['carry']         = true;
		$GLOBALS['t']['refs']          = array( 'meta_value' => '12' );
		tools_auto();
		drive();
		$last = Full::last( false );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && isset( $GLOBALS['t']['themes']['hello-hijo'], $GLOBALS['t']['themes']['hello-elementor'] ) && ! logged( 'delete_theme' ), 'Con enlaces a su carpeta no se borra ningún tema.' );
		check( false !== strpos( (string) ( $last['kept']['child:hello-hijo'] ?? '' ), 'todavía se enlazan archivos de su carpeta en los datos de «Inicio» (ID 12)' ) && false !== strpos( Full::render( false, $last ), 'Se queda instalado (no estorba' ), 'Y el informe dice dónde: ' . json_encode( $last['kept'], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_child_retire_broken':
		// Sin la carpeta del hijo la portada se rompe: vuelve a su sitio y no se borra.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet']     = 'hello-hijo';
		$GLOBALS['t']['carry']           = true;
		$GLOBALS['t']['assets_copied']   = true;
		$GLOBALS['t']['needs_child_dir'] = 'hello-hijo';
		tools_auto();
		drive();
		$last = Full::last( false );
		check( is_dir( TMP . '/themes/hello-hijo' ) && ! is_dir( TMP . '/themes/hello-hijo' . Full::RETIRING ) && isset( $GLOBALS['t']['themes']['hello-hijo'] ) && ! logged( 'delete_theme' ), 'La carpeta vuelve a su sitio y no se borra nada.' );
		check( 0 === strpos( (string) ( $last['kept']['child:hello-hijo'] ?? '' ), 'Sin su carpeta, ' ), 'El motivo lo dice: ' . json_encode( $last['kept'], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_child_retire_resume':
		// La petición murió con la carpeta del hijo apartada: la siguiente pasada la devuelve y lo dice.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		rename( TMP . '/themes/hello-hijo', TMP . '/themes/hello-hijo' . Full::RETIRING );
		$m = new ReflectionMethod( Full::class, 'cleanup_theme' );
		$m->setAccessible( true );
		$out = $m->invoke( null, array( 'deleting_theme' => 'hello-hijo', 'theme' => array(), 'kept' => array(), 'deleted' => array(), 'caps' => array() ) );
		check( is_dir( TMP . '/themes/hello-hijo' ) && empty( $out['deleting_theme'] ) && false !== strpos( (string) ( $out['kept']['child:hello-hijo'] ?? '' ), 'se interrumpió' ), 'La carpeta vuelve y el informe lo dice: ' . json_encode( $out['kept'] ?? array(), JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_update_resume':
		// Una actualización del tema se cortó a mitad (quedó la copia propia y una carpeta incompleta): la carpeta vuelve a la
		// copia y se actualiza de nuevo.
		$GLOBALS['t']['themes']['digitalisimo-theme'] = array( 'Name' => 'DIGITALÍSIMO', 'UpdateURI' => Replacements::THEME_URI, 'Version' => '1.0.0' );
		old_theme_dir();
		@mkdir( Packages::copy_dir(), 0777, true );
		file_put_contents( Packages::copy_dir() . '/style.css', "/*\nTheme Name: DIGITALÍSIMO\nVersion: 1.0.0 copia\n*/\n" );
		unlink( TMP . '/themes/digitalisimo-theme/style.css' ); // A medio copiar.
		child_theme( 'hello-hijo-ok', 'Hello Hijo OK', OFFICIAL_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo-ok';
		$GLOBALS['t']['carry']       = true;
		drive();
		$last = Full::last( false );
		check( false !== strpos( (string) file_get_contents( TMP . '/themes/digitalisimo-theme/style.css' ), '1.0.0 copia' ) && ! is_dir( Packages::copy_dir() ), 'La carpeta vuelve a ser la copia y la copia se borra.' );
		check( false !== strpos( implode( ' ', (array) $last['notes'] ), 'se cortó a mitad' ) && '1.0.1' === $GLOBALS['t']['themes']['digitalisimo-theme']['Version'] && 'digitalisimo-theme' === get_option( 'stylesheet' ), 'Lo dice, actualiza de nuevo y cambia: ' . json_encode( $last['notes'], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_update_own_site':
		// En una red, el sitio 1 ya usaba el tema propio (1.0.0) y el 2 cambia desde Hello: tras actualizar, la portada del
		// sitio 1 se rompe. Se detecta, no se borra nada y el informe lo dice.
		make_network();
		$GLOBALS['t']['themes']['digitalisimo-theme'] = array( 'Name' => 'DIGITALÍSIMO', 'UpdateURI' => Replacements::THEME_URI, 'Version' => '1.0.0' );
		old_theme_dir();
		$GLOBALS['t']['options'][1]['stylesheet']     = 'digitalisimo-theme';
		$GLOBALS['t']['options'][1]['template']       = 'digitalisimo-theme';
		$GLOBALS['t']['own_breaks_after_update']      = true;
		drive( 120 );
		$last = Full::last( true );
		check( '1.0.1' === $GLOBALS['t']['themes']['digitalisimo-theme']['Version'] && empty( $last['verified'] ), 'Se actualiza y la red no queda verificada.' );
		check( false !== strpos( json_encode( $last['verify'], JSON_UNESCAPED_UNICODE ), 'ya usaba el tema DIGITALÍSIMO y, después de actualizarlo' ) && isset( $GLOBALS['t']['themes']['hello-elementor'] ), 'Lo dice y no borra nada: ' . json_encode( $last['verify'], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_rest_broken':
		// La portada responde, pero la API REST da un 500 con el tema propio: vuelve atrás.
		$GLOBALS['t']['rest_broken'] = true;
		drive();
		$last = Full::last( false );
		check( 'hello-elementor' === get_option( 'stylesheet' ) && empty( $last['verified'] ) && false !== strpos( json_encode( $last['verify'], JSON_UNESCAPED_UNICODE ), 'la API REST' ), 'Con la API REST rota, vuelve a Hello: ' . json_encode( $last['verify'], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_child_auto_paths':
		// El PHP del hijo usa get_stylesheet_directory_uri() dentro de un gancho (el tema 1.0.2 lo reescribe a la carpeta del
		// hijo al importarlo): Migrar pasa el hash de esa misma envoltura y un solo Migrar cambia de tema.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD . "add_action( 'wp_head', function () {\n\techo '<link rel=\"icon\" href=\"' . get_stylesheet_directory_uri() . '/img/a.png\">';\n} );\n" );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		check( false !== strpos( (string) ( end( $GLOBALS['t']['imports'] )[0]['code'] ?? '' ), 'digitalisimo_theme_child_dir_uri(' ), 'El tema importa el PHP con la ruta reescrita.' );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['snippet'] ) && in_array( 'snippet_activate:digitalisimo-theme:hello-hijo', $GLOBALS['t']['log'], true ), 'Y Migrar lo activa y cambia de tema: ' . json_encode( $last['theme'][1], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_child_auto_revert':
		// El guardián de Tools pausa el fragmento en la primera petición con el tema propio: vuelve al hijo y Migrar
		// desactiva el fragmento que activó (sólo ese código).
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet']     = 'hello-hijo';
		$GLOBALS['t']['carry']           = true;
		$GLOBALS['t']['pause_on_switch'] = true;
		tools_auto();
		drive();
		$last = Full::last( false );
		$wrap = digitalisimo_theme_child_wrap_php( PHP_CHILD, 'Hello Hijo' );
		check( 'hello-hijo' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['reverted'] ) && empty( $last['verified'] ), 'Con el fragmento pausado, vuelve al hijo: ' . json_encode( $last['theme'][1], JSON_UNESCAPED_UNICODE ) );
		check( in_array( 'snippet_deactivate:digitalisimo-theme:hello-hijo:' . hash( 'sha256', $wrap ), $GLOBALS['t']['log'], true ) && empty( $GLOBALS['t']['snippet_on'] ) && 'off' === ( $last['theme'][1]['snippet_off'] ?? '' ), 'Y desactiva el fragmento que había activado.' );
		check( false !== strpos( Full::render( false, $last ), 'quedó otra vez desactivado y sin revisar' ), 'El informe lo dice.' );
		nothing_deleted();
		break;

	case 'theme_child_auto_refused':
		// Tools no lo activa (se desactivó antes, a mano o en una vuelta atrás): el hijo se queda y el motivo lo explica.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet']    = 'hello-hijo';
		$GLOBALS['t']['snippet_refuse'] = 'changed';
		tools_auto();
		drive();
		$last = Full::last( false );
		check( 'hello-hijo' === get_option( 'stylesheet' ) && ! logged( 'switch_theme' ) && false !== strpos( (string) $last['theme'][1]['reason'], 'una persona desactivó o cambió' ) && false === strpos( (string) $last['theme'][1]['reason'], 'vuelve a pulsar' ), 'Sin activar, el hijo se queda con su motivo: ' . $last['theme'][1]['reason'] );
		break;

	case 'theme_child_auto_network':
		// En una red, «Migrar toda la red» activa el fragmento en el sitio 2 (el del hijo, con Tools activo) y cambia los
		// dos sitios; la regla de habilitar se respeta (sólo el tema propio se habilita en la red).
		make_network();
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['options'][2]['stylesheet'] = 'hello-hijo';
		$GLOBALS['t']['options'][1]['stylesheet'] = 'hello-elementor';
		$GLOBALS['t']['child_sheet']              = 'hello-hijo';
		$GLOBALS['t']['carry']                    = true;
		tools_auto();
		$GLOBALS['t']['options'][2]['active_plugins'][] = Full::TOOLS_FILE;
		$GLOBALS['t']['options'][1]['active_plugins']   = array_values( array_diff( (array) $GLOBALS['t']['options'][1]['active_plugins'], array( Full::TOOLS_FILE ) ) );
		drive( 120 );
		$last = Full::last( true );
		check( $last && '' === $last['failed'] && ! empty( $last['verified'] ), 'La red termina verificada: ' . json_encode( $last['theme'] ?? array(), JSON_UNESCAPED_UNICODE ) );
		check( 'digitalisimo-theme' === get_blog_option( 1, 'stylesheet' ) && 'digitalisimo-theme' === get_blog_option( 2, 'stylesheet' ) && ! empty( $last['theme'][2]['snippet'] ) && empty( $last['theme'][1]['snippet'] ), 'Los dos sitios cambian y el fragmento se activa sólo en el del hijo.' );
		check( array( 'network_enable_theme:digitalisimo-theme' ) === logged( 'network_enable_theme' ), 'Sólo el tema propio se habilita en la red.' );
		break;

	case 'theme_child_paused':
		// El fragmento estaba activo; en la primera petición con el tema propio el guardián de Tools lo pausa (un error):
		// las demás páginas responden igual, pero el PHP del hijo ya no corre. Vuelve al hijo.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		tools_here();
		snippet_active();
		$GLOBALS['t']['pause_on_switch'] = true;
		drive();
		$last = Full::last( false );
		check( logged( 'switch_theme' ) && 'hello-hijo' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['reverted'] ) && empty( $last['verified'] ), 'Con el fragmento pausado tras el cambio, vuelve al hijo: ' . json_encode( $last['theme'][1] ) );
		check( false !== strpos( json_encode( $last['verify'], JSON_UNESCAPED_UNICODE ), 'ya no está activo en DIGITALÍSIMO Tools' ), 'Y dice por qué: ' . json_encode( $last['verify'], JSON_UNESCAPED_UNICODE ) );
		nothing_deleted();
		break;

	case 'theme_child_recheck':
		// El fragmento estaba activo al planear, pero se pausa mientras se toman las huellas: justo antes del cambio se
		// vuelve a mirar y el tema no cambia.
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		tools_here();
		snippet_active();
		$GLOBALS['t']['pause_in_theme_stage'] = true;
		drive();
		$last = Full::last( false );
		check( ! logged( 'switch_theme' ) && 'hello-hijo' === get_option( 'stylesheet' ) && empty( $last['theme'][1]['switched'] ) && empty( $last['theme'][1]['child_facts']['covered'] ), 'Pausado antes del cambio: no cambia: ' . json_encode( $last['theme'][1] ) );
		break;

	case 'theme_warm_fatal':
		// La primera petición con el tema propio da un error fatal (500); las siguientes responden: vuelve a Hello.
		$GLOBALS['t']['warm_break'] = true;
		drive();
		$last = Full::last( false );
		check( 'hello-elementor' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['reverted'] ) && empty( $last['verified'] ) && false !== strpos( json_encode( $last['verify'], JSON_UNESCAPED_UNICODE ), 'La primera petición después de cambiar el tema respondió HTTP 500.' ), 'Un 500 en la primera petición cuenta como falla: ' . json_encode( $last['verify'], JSON_UNESCAPED_UNICODE ) );
		nothing_deleted();
		break;

	case 'theme_warm_fatal_before':
		// La portada ya hablaba de un «Fatal error» antes del cambio (una entrada del blog): no es un error del tema.
		$GLOBALS['t']['fatal_text'] = true;
		drive();
		$last = Full::last( false );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['switched'] ) && ! empty( $last['verified'] ), 'El texto que ya estaba antes no cuenta como falla: ' . json_encode( $last['verify'], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'theme_child_old':
		// Caso real del 2026-11-20: el tema propio 1.0.0 ya instalado (sin lector del hijo) y un hijo de Hello. Migrar lo
		// actualiza en la misma pasada, desde la Release, sin activarlo, y después cambia de tema.
		$GLOBALS['t']['themes']['digitalisimo-theme'] = array( 'Name' => 'DIGITALÍSIMO', 'UpdateURI' => Replacements::THEME_URI, 'Version' => '1.0.0' );
		old_theme_dir();
		child_theme( 'hello-hijo-ok', 'Hello Hijo OK', OFFICIAL_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo-ok';
		$GLOBALS['t']['carry']       = true;
		drive();
		$last = Full::last( false );
		check( in_array( 'install:digitalisimo-theme', logged( 'install:' ), true ) && '1.0.1' === $GLOBALS['t']['themes']['digitalisimo-theme']['Version'], 'El tema propio 1.0.0 se actualiza a 1.0.1: ' . json_encode( $GLOBALS['t']['themes']['digitalisimo-theme'] ) );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['switched'] ) && ! empty( $last['verified'] ), 'Y el hijo se cambia por el tema propio en la misma pasada: ' . ( $last['theme'][1]['reason'] ?? '' ) );
		check( array( 'from' => '1.0.0', 'to' => '1.0.1' ) === ( $last['theme_updated_now'] ?? null ) && false !== strpos( Full::render( false, $last ), 'se actualizó de 1.0.0 a 1.0.1' ), 'El informe dice que se actualizó.' );
		check( 1 === count( array_filter( $GLOBALS['t']['log'], static function ( $l ) { return 0 === strpos( $l, 'switch_theme:' ); } ) ), 'Sólo un cambio de tema (el de Migrar).' );
		break;

	case 'theme_child_old_fails':
		// La actualización del tema propio falla: el hijo se queda, con el motivo y la acción, y el tema no cambia.
		$GLOBALS['t']['themes']['digitalisimo-theme'] = array( 'Name' => 'DIGITALÍSIMO', 'UpdateURI' => Replacements::THEME_URI, 'Version' => '1.0.0' );
		$GLOBALS['t']['install_fails']                = array( 'theme-update' );
		old_theme_dir();
		child_theme( 'hello-hijo-ok', 'Hello Hijo OK', OFFICIAL_CHILD );
		drive();
		$last   = Full::last( false );
		$reason = (string) ( $last['theme'][1]['reason'] ?? '' );
		check( 'hello-hijo-ok' === get_option( 'stylesheet' ) && ! logged( 'switch_theme' ) && '1.0.0' === $GLOBALS['t']['themes']['digitalisimo-theme']['Version'], 'Sin actualizar, no se cambia el tema y la copia sigue en 1.0.0.' );
		check( false !== strpos( $reason, 'No se pudo actualizar el tema DIGITALÍSIMO instalado (1.0.0)' ) && false !== strpos( $reason, 'la descarga del paquete falló' ) && false === strpos( $reason, 'Qué hacer' ) && false === strpos( $reason, 'Apariencia' ), 'El motivo dice qué falló, sin pasos a mano: ' . $reason );
		check( false !== strpos( Full::render( false, $last ), 'No se pudo actualizar el tema DIGITALÍSIMO' ) && empty( $last['theme_updated_now'] ), 'Y llega al informe.' );
		check( false !== strpos( (string) file_get_contents( TMP . '/themes/digitalisimo-theme/style.css' ), 'Version: 1.0.0' ) && ! is_dir( Packages::copy_dir() ), 'La carpeta queda como estaba y la copia propia se borra.' );
		check( false === strpos( Packages::copy_dir(), '/upgrade/' ) && ! is_dir( dirname( Packages::copy_dir() ) ), 'La copia propia va fuera de wp-content/upgrade/ (WordPress la vacía al descomprimir) y no deja carpetas.' );
		break;

	case 'theme_old_current':
		// Una copia que ya está al día no se vuelve a instalar.
		$GLOBALS['t']['themes']['digitalisimo-theme'] = array( 'Name' => 'DIGITALÍSIMO', 'UpdateURI' => Replacements::THEME_URI, 'Version' => '1.0.1' );
		@mkdir( TMP . '/themes/digitalisimo-theme/inc', 0777, true );
		copy( dirname( __DIR__ ) . '/digitalisimo-theme/inc/child.php', TMP . '/themes/digitalisimo-theme/inc/child.php' );
		child_theme( 'hello-hijo-ok', 'Hello Hijo OK', OFFICIAL_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo-ok';
		$GLOBALS['t']['carry']       = true;
		drive();
		$last = Full::last( false );
		check( ! in_array( 'install:digitalisimo-theme', logged( 'install:' ), true ) && empty( $last['theme_updated_now'] ) && 'digitalisimo-theme' === get_option( 'stylesheet' ), 'Al día: no se reinstala y el tema cambia.' );
		break;

	case 'theme_pre_unreadable':
		// Justo antes del cambio la portada no responde (la huella de estilo no se puede tomar): el tema no se cambia.
		$GLOBALS['t']['fail_in_theme_stage'] = true;
		drive();
		$last = Full::last( false );
		check( 'hello-elementor' === get_option( 'stylesheet' ) && ! logged( 'switch_theme' ) && false !== strpos( (string) $last['theme'][1]['reason'], 'Justo antes de cambiar el tema la portada no se pudo leer' ), 'Sin la huella de justo antes, no se cambia el tema: ' . json_encode( $last['theme'][1] ) );
		break;

	case 'verify_styles':
		// Con el tema propio, la portada pierde una hoja del constructor: el texto sigue igual, pero no se pinta igual.
		$GLOBALS['t']['drop_sheet'] = true;
		drive();
		$last = Full::last( false );
		check( empty( $last['verified'] ) && 'hello-elementor' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['reverted'] ), 'Sin una hoja que se cargaba antes, vuelve a Hello: ' . json_encode( $last['theme'] ) );
		check( false !== strpos( (string) ( $last['verify'][0]['reason'] ?? '' ), 'faltan hojas de estilo que se cargaban antes: elementor-post-5' ), 'Y dice qué falta: ' . json_encode( $last['verify'] ) );
		nothing_deleted();
		break;

	case 'theme_other':
		$GLOBALS['t']['themes']['astra'] = array( 'Name' => 'Astra' );
		update_option( 'template', 'astra' );
		update_option( 'stylesheet', 'astra' );
		drive();
		$last = Full::last( false );
		check( 'astra' === get_option( 'stylesheet' ) && ! logged( 'install:digitalisimo-theme' ), 'Otro tema no se cambia ni se instala el propio.' );
		check( false !== strpos( $last['theme'][1]['reason'], 'Astra' ), 'El informe nombra el tema y el motivo.' );
		check( isset( $GLOBALS['t']['themes']['hello-elementor'] ), 'Hello, inactivo, no se toca.' );
		break;

	case 'theme_porto':
	case 'theme_porto_child':
	case 'theme_porto_child_file_edit':
	case 'theme_porto_child_file_edit_nocaps':
	case 'theme_porto_child_php_off':
	case 'theme_porto_old_baseline':
	case 'theme_porto_footer_lost':
	case 'theme_porto_not_ready':
	case 'theme_porto_other_site':
	case 'theme_porto_revert':
	case 'theme_porto_gone':
		// Tema Porto (caso real de un staging, 2026-11-27): la tarea de contenido convierte sus widgets y deja su cabecera,
		// su pie y su tienda como plantillas en borrador; Migrar cambia al tema propio en el mismo clic, las publica, trae
		// el CSS adicional del hijo y verifica. Si algo no responde igual, vuelve a Porto y las retira.
		$GLOBALS['t']['themes']['porto'] = array( 'Name' => 'Porto', 'Version' => '6.1.2' );
		$from = 'porto';
		$file_edit = in_array( $scenario, array( 'theme_porto_child_file_edit', 'theme_porto_child_file_edit_nocaps', 'theme_porto_child_php_off' ), true );
		if ( $file_edit ) {
			// DISALLOW_FILE_EDIT en wp-config.php (staging de una tienda con Porto, 2026-11-30): el núcleo quita edit_themes a
			// todos y antes Migrar se quedaba en el hijo («nocaps»). Quien puede instalar y cambiar temas y Tools, que
			// comprueba el disco, lo activan en el mismo clic; la constante no se toca.
			define( 'DISALLOW_FILE_EDIT', true );
			// Sin install_themes (revisión crítica, 2026-11-30): no puede activarlo; con el interruptor del dueño, nadie.
			$GLOBALS['t']['no_caps'] = 'theme_porto_child_file_edit_nocaps' === $scenario ? array( 'edit_themes', 'install_themes' ) : array( 'edit_themes' );
			if ( 'theme_porto_child_php_off' === $scenario ) {
				define( 'DIGITALISIMO_MIGRATION_CHILD_PHP', 'off' );
			}
			if ( 'theme_porto_child_file_edit_nocaps' === $scenario ) {
				// Sin install_themes no se instala el tema propio: ya está instalado (la prueba es del PHP del hijo).
				@mkdir( TMP . '/themes', 0777, true );
				@symlink( dirname( __DIR__ ) . '/digitalisimo-theme', TMP . '/themes/digitalisimo-theme' );
				$GLOBALS['t']['themes']['digitalisimo-theme'] = array( 'Name' => 'DIGITALÍSIMO', 'UpdateURI' => Replacements::THEME_URI, 'Version' => '1.0.3' );
			}
		}
		if ( 'theme_porto_child' === $scenario || $file_edit ) {
			$GLOBALS['t']['themes']['porto-child'] = array( 'Name' => 'Porto Child', 'Template' => 'porto', 'Version' => '1.0' );
			@mkdir( TMP . '/themes/porto-child', 0777, true );
			file_put_contents( TMP . '/themes/porto-child/style.css', "/*\nTheme Name: Porto Child\nTemplate: porto\n*/\n" );
			file_put_contents( TMP . '/themes/porto-child/functions.php', "<?php\nadd_action( 'wp_head', function () {\n\techo '<style>.x{color:red}</style>';\n} );\n" );
			$from = 'porto-child';
			tools_auto();
			if ( $file_edit ) {
				$GLOBALS['t']['filters']['digitalisimo_tools_php_import_file_edit'][] = static function () {
					return true;
				};
			}
		}
		update_option( 'template', 'porto' );
		update_option( 'stylesheet', $from );
		$GLOBALS['t']['custom_css'][ $from ] = '.tp{color:blue}';
		$home = 'theme_porto_other_site' === $scenario ? 'https://otro-sitio.example/' : 'http://example.test/';
		if ( 'theme_porto_not_ready' !== $scenario ) {
			$GLOBALS['t']['porto_state'] = array( 'home' => $home, 'stylesheet' => $from, 'header' => 101, 'footer' => 102, 'shop' => 103, 'product' => 0, 'script' => 0, 'live' => false );
		}
		if ( 'theme_porto_gone' === $scenario ) {
			$GLOBALS['t']['gone_posts'] = array( 102 ); // Alguien borró el pie convertido antes del cambio.
		}
		if ( 'theme_porto_revert' === $scenario ) {
			$GLOBALS['t']['break'] = true; // Con el tema propio, la portada da un error.
		}
		if ( 'theme_porto_footer_lost' === $scenario ) {
			$GLOBALS['t']['footer_lost'] = true; // Con el tema propio, el pie pierde casi todo su texto (la página, el 16 %).
		}
		// Una tienda: Migrar compara también la tienda y una ficha de producto (staging de una tienda con Porto, 2026-11-30).
		// Todo sale de las opciones del sitio (en una red, el conmutado), no de lo registrado en la petición.
		$GLOBALS['t']['permalinks'][11] = '/producto/bomba/';
		$GLOBALS['t']['permalinks'][7]  = '/tienda/';
		update_option( 'woocommerce_shop_page_id', 7 );
		update_option( 'active_plugins', array_merge( (array) get_option( 'active_plugins', array() ), array( 'woocommerce/woocommerce.php' ) ) );
		if ( 'theme_porto_old_baseline' === $scenario ) {
			// Una pasada anterior (Migración 1.0.44, huellas sin `v`) dejó el sitio a medias y su referencia: con HTML
			// minificado, la regla de ahora (cada etiqueta separa palabras) daba un falso «no responde igual».
			$GLOBALS['t']['minified'] = true;
			$old_snap                 = Front::$fetcher;
			$home_body                = $old_snap( 'http://example.test/' );
			$legacy                   = Front::fingerprint( $home_body[0], $home_body[1], 400, 1 );
			$started                  = 500;
			update_option( Full::BASELINE, array( 'started' => $started, 'at' => $started, 'version' => '1.0.44', 'altered' => true, 'checks' => array( array( 1, 'http://example.test/' ) ) ), false );
			update_option( 'digitalisimo_migration_full_snap_' . md5( $started . '|1|http://example.test/' ), $legacy, false );
		}
		drive();
		$last = Full::last( false );
		$row  = (array) ( $last['theme'][1] ?? array() );
		check( isset( $GLOBALS['t']['themes']['porto'] ), 'Porto nunca se borra (tema de pago, para poder volver).' );
		if ( in_array( $scenario, array( 'theme_porto', 'theme_porto_child', 'theme_porto_child_file_edit' ), true ) ) {
			check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $row['switched'] ) && ! empty( $last['verified'] ) && '' === $last['failed'], 'Desde Porto, un solo Migrar termina con el tema propio y verificado: ' . json_encode( $row, JSON_UNESCAPED_UNICODE ) . ' ' . json_encode( $last['verify'] ?? null, JSON_UNESCAPED_UNICODE ) );
			check( position( 'content:porto' ) > -1 && position( 'content:porto' ) < position( 'switch_theme:digitalisimo-theme' ), 'La conversión de Porto va en la tarea de contenido, antes del cambio.' );
			$compared = array_column( (array) ( $last['verify'] ?? array() ), 'url' );
			check( in_array( 'http://example.test/tienda/', $compared, true ) && in_array( 'http://example.test/producto/bomba/', $compared, true ), 'Desde Porto también se comparan la tienda y una ficha de producto: ' . implode( ', ', $compared ) );
			foreach ( array( 101, 102, 103 ) as $id ) {
				check( position( 'post_status:' . $id . ':publish' ) > position( 'switch_theme:digitalisimo-theme' ), "La plantilla {$id} se publica justo después del cambio de tema." );
			}
			check( '.tp{color:blue}' === ( $GLOBALS['t']['custom_css']['digitalisimo-theme'] ?? '' ), 'El CSS adicional de ' . $from . ' pasa tal cual al tema propio (la verificación lo compara).' );
			check( false !== strpos( (string) ( $last['kept']['porto'] ?? '' ), 'se queda instalado' ) && false !== strpos( Full::text( Full::render( false, $last ) ), 'Porto: se queda instalado' ), 'El informe dice que Porto se queda instalado y por qué.' );
			check( ! logged( 'delete_theme:porto' ), 'Ni Porto ni su hijo se borran.' );
			if ( 'theme_porto_child' !== $scenario && 'theme_porto_child_file_edit' === $scenario ) {
				check( defined( 'DISALLOW_FILE_EDIT' ) && ! current_user_can( 'edit_themes' ) && ! empty( $last['caps']['code'] ), 'Con DISALLOW_FILE_EDIT, quien instala y cambia temas puede activar el PHP del hijo: ' . json_encode( $last['caps'] ?? null ) );
			}
			if ( in_array( $scenario, array( 'theme_porto_child', 'theme_porto_child_file_edit' ), true ) ) {
				check( ! empty( $GLOBALS['t']['snippet_on'] ) && in_array( 'snippet_activate:digitalisimo-theme:porto-child', $GLOBALS['t']['log'], true ), 'El functions.php del hijo de Porto queda activo en Tools con el tema propio.' );
				check( isset( $GLOBALS['t']['themes']['porto-child'] ), 'El hijo de Porto se queda instalado.' );
			}
		} elseif ( in_array( $scenario, array( 'theme_porto_child_file_edit_nocaps', 'theme_porto_child_php_off' ), true ) ) {
			$why = (string) ( $row['reason'] ?? '' );
			check( 'porto-child' === get_option( 'stylesheet' ) && empty( $row['switched'] ) && empty( $GLOBALS['t']['snippet_on'] ) && false !== strpos( $why, 'theme_porto_child_php_off' === $scenario ? 'DIGITALISIMO_MIGRATION_CHILD_PHP' : 'quien pulsó Migrar no puede activar código PHP' ), 'Con DISALLOW_FILE_EDIT ' . ( 'theme_porto_child_php_off' === $scenario ? 'y el interruptor en «off»' : 'y sin install_themes' ) . ', el PHP del hijo no se activa y se queda en el hijo con el motivo: ' . $why );
		} elseif ( 'theme_porto_old_baseline' === $scenario ) {
			$notes = implode( ' | ', (array) ( $last['notes'] ?? array() ) );
			check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['verified'] ), 'Con la referencia de una versión anterior y HTML minificado, se compara con la regla de entonces: cambia y verifica: ' . json_encode( $last['verify'] ?? null, JSON_UNESCAPED_UNICODE ) );
			check( false !== strpos( $notes, 'versión anterior' ) && false !== strpos( $notes, 'pie no tiene referencia' ) && false !== strpos( $notes, 'ni la tienda ni una ficha' ), 'Y nunca en silencio: dice que el pie, la tienda y la ficha no se compararon: ' . $notes );
		} elseif ( 'theme_porto_footer_lost' === $scenario ) {
			$why = implode( ' | ', array_column( array_filter( (array) ( $last['verify'] ?? array() ), static function ( $v ) { return empty( $v['ok'] ); } ), 'reason' ) );
			check( 'porto' === get_option( 'stylesheet' ) && ! empty( $row['reverted'] ) && false !== strpos( $why, 'El pie de página sólo conserva el 20 %' ), 'El pie de Porto no se pinta igual (aunque la página conserve el 84 % del texto): vuelve a Porto y lo dice: ' . $why );
			check( position( 'post_status:102:draft' ) > position( 'post_status:102:publish' ), 'De vuelta en Porto, el pie convertido vuelve a borrador.' );
			nothing_deleted();
		} elseif ( 'theme_porto_revert' === $scenario ) {
			check( 'porto' === get_option( 'stylesheet' ) && ! empty( $row['reverted'] ), 'La portada no responde igual: vuelve a Porto.' );
			check( position( 'post_status:101:draft' ) > position( 'post_status:101:publish' ) && position( 'post_status:102:draft' ) > position( 'post_status:102:publish' ), 'De vuelta en Porto, lo convertido vuelve a borrador (Porto pinta su cabecera y su pie).' );
			nothing_deleted();
		} else {
			check( 'porto' === get_option( 'stylesheet' ) && ! logged( 'switch_theme' ) && empty( $row['switched'] ), 'Sin la conversión de Porto de este sitio, el tema no se cambia: ' . json_encode( $row, JSON_UNESCAPED_UNICODE ) );
			check( false !== strpos( (string) ( $row['reason'] ?? '' ), 'cabecera y su pie no pasaron a plantillas' ), 'El informe dice por qué se queda Porto: ' . ( $row['reason'] ?? '' ) );
			check( ! logged( 'post_status:' ), 'No se publica nada de la conversión.' );
		}
		break;

	case 'verify_fails':
		$GLOBALS['t']['break'] = true;
		drive();
		$last = Full::last( false );
		check( empty( $last['verified'] ), 'La portada no responde igual.' );
		check( 'hello-elementor' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['reverted'] ), 'Vuelve a Hello.' );
		nothing_deleted();
		check( installed_now( 'seo-by-rank-math/rank-math.php' ) && active( 'seo-by-rank-math/rank-math.php' ), 'Revisión crítica 3 (H1): con la portada que no responde igual, el plugin SEO retirado vuelve a estar activo.' );
		check( false !== strpos( (string) ( $last['kept']['rank-math'] ?? '' ), 'se volvió a activar' ), 'El informe dice por qué no se borró: ' . ( $last['kept']['rank-math'] ?? '' ) );
		// La portada que no responde igual pide atención: el aviso no es verde y nada dice que no haya nada pendiente.
		$html = Full::render( false, $last );
		check( false === strpos( $html, 'Nada necesita' ) && false === strpos( $html, 'notice-success' ) && false !== strpos( $html, 'notice-warning' ) && false !== strpos( $html, 'Migración terminada sin borrar nada: la portada o alguna página no responde igual y se volvió al tema anterior.' ), 'Con la portada que no responde igual, el aviso es amarillo y lo dice: ' . strip_tags( substr( $html, 0, 300 ) ) );
		$attention = (string) strstr( $html, 'digi-migrate__attention-title' );
		check( false !== strpos( $attention, 'No responden igual después de migrar: http://example.test/' ) && false !== strpos( $attention, 'se volvió a Hello Elementor' ) && false !== strpos( $attention, 'No se borró nada' ), 'Y «Necesita tu atención» lista la página con el motivo, la vuelta del tema y que no se borró nada.' );
		check( false !== strpos( $attention, 'Desactivado, sin borrar hasta que la portada responda igual: Element Pack, Elementor, UpdraftPlus.' ) && false === strpos( $attention, 'así que no se borró nada' ), 'Lo desactivado sin borrar, en la misma lista sin repetir el motivo: ' . strip_tags( $attention ) );
		break;

	case 'pending_content':
		$GLOBALS['t']['ep_needed'] = true;
		drive();
		$last = Full::last( false );
		check( installed_now( 'bdthemes-element-pack/bdthemes-element-pack.php' ), 'Element Pack, que aún hace falta, no se borra.' );
		check( false !== strpos( (string) ( $last['kept']['element-pack'] ?? '' ), 'Element Pack' ), 'El informe dice por qué.' );
		$html = Full::render( false, $last );
		check( false !== strpos( (string) strstr( $html, 'digi-migrate__attention-title' ), 'Desactivado, sin borrar: Element Pack' ) && false === strpos( $html, '<th scope="row">Desactivado, sin borrar</th>' ) && false === strpos( $html, 'Nada necesita' ), 'Lo desactivado sin borrar va en «Necesita tu atención», no en la tabla.' );
		check( ! installed_now( 'seo-by-rank-math/rank-math.php' ), 'Lo que no depende de él sí se reemplaza.' );
		break;

	case 'resume':
		// Tras importar, la misma petición desactiva lo reemplazado y pide otra: la tarea queda en `theme`.
		$state = drive( 80, 'theme' );
		check( 'theme' === ( $state['stage'] ?? '' ), 'Llega al cambio de tema.' );
		// La pantalla se cierra y el proceso muere: la tarea guardada sigue en otra petición (la del WP-Cron).
		$saved = get_option( Full::JOB );
		check( is_array( $saved ) && 'theme' === $saved['stage'] && ! empty( $GLOBALS['t']['cron'][ Full::CRON ] ), 'La tarea queda guardada con su continuación programada.' );
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
		$GLOBALS['t']['loaded']        = loaded_now();
		unset( $GLOBALS['t']['cron'][ Full::CRON ] );
		Full::cron();
		for ( $i = 0; $i < 40 && get_option( Full::JOB ); $i++ ) {
			request();
		}
		$last = Full::last( false );
		check( $last && '' === $last['failed'] && 'digitalisimo-theme' === get_option( 'stylesheet' ), 'Termina tras reanudar.' );
		check( 1 === count( $GLOBALS['t']['specs'] ) && 1 === count( logged( 'install:digitalisimo-elements' ) ) && 1 === count( logged( 'rankmath:start' ) ), 'Nada se repite al reanudar.' );
		// Una etapa que tumba la petición tres veces seguidas falla sin borrar nada.
		update_option( Full::JOB, array_merge( Full::fresh( false, 'x' ), array( 'stage' => 'backup', 'attempts' => 3 ) ) );
		$GLOBALS['t']['log'] = array();
		request();
		$last = Full::last( false );
		check( 'backup' === $last['failed'] && false !== strpos( $last['error'], 'se cortó' ), 'Tres caídas seguidas detienen la tarea: ' . $last['error'] );
		nothing_deleted();
		break;

	case 'double_click':
		// Otra petición tiene el cerrojo: no se crea ninguna tarea.
		$GLOBALS['t']['rows'][ Full::LOCK ] = time() . '|ajena';
		$state                              = request( true );
		check( ! empty( $state['busy'] ) && ! get_option( Full::JOB ), 'Con el cerrojo tomado, el clic no crea otra tarea.' );
		unset( $GLOBALS['t']['rows'][ Full::LOCK ] );
		// Un cerrojo abandonado (petición muerta) se roba pasado su plazo.
		$GLOBALS['t']['rows'][ Full::LOCK ] = ( time() - Full::STALE - 5 ) . '|muerta';
		$state                              = request( true );
		check( empty( $state['busy'] ) && get_option( Full::JOB ), 'Un cerrojo abandonado se recupera.' );
		$started = get_option( Full::JOB )['started'];
		// Un segundo clic con otro identificador mientras corre sigue la misma tarea.
		request( true, 'clic2' );
		check( get_option( Full::JOB )['started'] === $started && 'clic1' === get_option( Full::JOB )['run'], 'Un segundo clic sigue la tarea en marcha.' );
		for ( $i = 0; $i < 80 && get_option( Full::JOB ); $i++ ) {
			request();
		}
		$finished = Full::last( false )['finished'];
		// Reintento del mismo clic (se perdió la respuesta): no lanza otra pasada.
		$state = request( true, 'clic1' );
		check( ! empty( $state['idle'] ) && ! get_option( Full::JOB ) && Full::last( false )['finished'] === $finished, 'El mismo clic repetido no lanza otra migración.' );
		check( 1 === count( $GLOBALS['t']['specs'] ), 'Un solo respaldo.' );
		check( ! isset( $GLOBALS['t']['rows'][ Full::LOCK ] ), 'El cerrojo se suelta.' );
		break;

	case 'no_loopback':
		// Un servidor que no puede pedirse a sí mismo: sin portada legible antes de empezar, el tema no se cambia y no
		// se borra nada (no hay verificación), aunque todo lo demás termine.
		Front::$fetcher = static function ( $url ) {
			return new WP_Error( 'x', 'cURL error 7: Failed to connect' );
		};
		drive();
		$last = Full::last( false );
		check( '' === $last['failed'] && empty( $last['verified'] ), 'Termina sin verificación: ' . $last['error'] );
		check( ! logged( 'switch_theme' ) && 'hello-elementor' === get_option( 'stylesheet' ), 'El tema no se cambia sin poder comprobarlo.' );
		check( false !== strpos( (string) $last['theme'][1]['reason'], 'no se pudo leer' ), 'El informe dice por qué: ' . $last['theme'][1]['reason'] );
		nothing_deleted();
		check( installed_now( 'seo-by-rank-math/rank-math.php' ) && active( 'seo-by-rank-math/rank-math.php' ) && false !== strpos( (string) ( $last['kept']['rank-math'] ?? '' ), 'no se pudo leer' ), 'Revisión crítica 3: sin poder leer lo que ve Google, el plugin SEO ni se desactiva: ' . ( $last['kept']['rank-math'] ?? '' ) );
		break;

	case 'cli':
		// `wp digitalisimo-migration --run`: la misma tarea; tras cambiar plugins o el tema sigue en un proceso nuevo, que
		// recibe el clic del primero (`--run-id`).
		fake_wp_cli();
		$error = cli_processes( false );
		$last  = Full::last( false );
		check( '' === $error && 'Migración completada.' === ( $GLOBALS['t']['cli_done'] ?? '' ) && '' === $last['failed'], 'WP-CLI termina la migración: ' . $error . ( $last['error'] ?? '' ) );
		$runs = array_values( array_unique( array_map( static function ( $c ) { return preg_replace( '/^.*--run-id=/', '', $c ); }, $GLOBALS['t']['relaunch'] ?? array() ) ) );
		check( count( $GLOBALS['t']['relaunch'] ?? array() ) >= 3 && 1 === count( $runs ) && 0 === strpos( $GLOBALS['t']['relaunch'][0], 'digitalisimo-migration --run --run-id=' ), 'Sigue en procesos nuevos con el mismo clic: ' . implode( ' | ', $GLOBALS['t']['relaunch'] ?? array() ) );
		check( ! installed_now( 'seo-by-rank-math/rank-math.php' ) && 'digitalisimo-theme' === get_option( 'stylesheet' ) && 1 === count( $GLOBALS['t']['specs'] ), 'Hace lo mismo que el botón (un respaldo, reemplazo y tema).' );
		// El WP-Cron terminó esa misma pasada justo cuando WP-CLI relanzaba: el proceso nuevo muestra el informe, no empieza otra.
		$GLOBALS['t']['cli_done'] = '';
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
		Full::cli( false, $runs[0] );
		check( 'Migración completada.' === $GLOBALS['t']['cli_done'] && ! get_option( Full::JOB ) && 1 === count( $GLOBALS['t']['specs'] ), 'Un proceso relanzado tras terminar la pasada no lanza otra migración.' );
		break;

	case 'cli_disallow':
		// DISALLOW_FILE_MODS: WP-CLI no tiene cuenta, pero no puede instalar ni borrar.
		fake_wp_cli();
		$GLOBALS['t']['no_file_mods'] = true;
		$error = cli_processes( false );
		check( false !== strpos( $error, 'regla del servidor (DISALLOW_FILE_MODS)' ) && false === strpos( $error, 'quien pulsó' ) && ! logged( 'install:' ), 'Sin escritura, WP-CLI no instala nada y lo atribuye a la regla del servidor: ' . $error );
		nothing_deleted();
		break;

	case 'cli_network':
		// `--run --network` cuyo contenido no termina: tres rondas y se para (antes, hasta 7 200 vueltas lanzando procesos).
		fake_wp_cli();
		make_network();
		$GLOBALS['t']['net_stuck'] = true;
		$error = cli_processes( true, 40 );
		check( false !== strpos( $error, 'tres rondas' ) && 3 === (int) ( $GLOBALS['t']['net_rounds'] ?? 0 ), 'Tres rondas de contenido y se para: ' . $error . ' (' . (int) ( $GLOBALS['t']['net_rounds'] ?? 0 ) . ')' );
		nothing_deleted();
		break;

	case 'dependents':
		// Un complemento que declara `Requires Plugins: seo-by-rank-math`: Rank Math no se desactiva ni se borra.
		plugin( 'rank-math-addon/rank-math-addon.php', 'Complemento de Rank Math' );
		$GLOBALS['t']['plugins']['rank-math-addon/rank-math-addon.php']['RequiresPlugins'] = 'seo-by-rank-math';
		// Un complemento de Elementor: el contenido se migra (sigue funcionando con el núcleo incluido), pero Elementor no se borra.
		plugin( 'elementor-addon/elementor-addon.php', 'Complemento de Elementor' );
		$GLOBALS['t']['plugins']['elementor-addon/elementor-addon.php']['RequiresPlugins'] = 'elementor';
		drive();
		$last = Full::last( false );
		check( active( 'seo-by-rank-math/rank-math.php' ) && installed_now( 'seo-by-rank-math/rank-math.php' ), 'Rank Math sigue activo e instalado.' );
		check( false !== strpos( (string) ( $last['kept']['rank-math'] ?? '' ), 'Complemento de Rank Math' ), 'El informe nombra al dependiente: ' . ( $last['kept']['rank-math'] ?? '' ) );
		check( ! installed_now( 'updraftplus/updraftplus.php' ) && ! installed_now( 'bdthemes-element-pack/bdthemes-element-pack.php' ), 'Lo que no tiene dependientes sí se reemplaza.' );
		check( in_array( 'content:done', $GLOBALS['t']['log'], true ) && installed_now( 'elementor/elementor.php' ) && ! active( 'elementor/elementor.php' ), 'Con un complemento de Elementor, el contenido se migra y Elementor queda desactivado, sin borrar.' );
		check( false !== strpos( (string) ( $last['kept']['elementor'] ?? '' ), 'Complemento de Elementor' ), 'El informe nombra al complemento: ' . ( $last['kept']['elementor'] ?? '' ) );
		break;

	case 'yoast_gaps':
		// Lo que de verdad no tiene destino en DIGITALÍSIMO SEO (fase 2b): Yoast ocultaba de Google un tipo de contenido con
		// entradas publicadas, un término tiene canonical propio y una página usa su shortcode de migas. Se queda activo, sin
		// importar. Quitar la base de las categorías ya no lo detiene: se importa.
		seo_plugins( YOAST );
		update_option( 'wpseo_titles', array( 'stripcategorybase' => true, 'noindex-servicio' => true, 'noindex-tax-post_format' => true, 'noindex-vacio' => true ) );
		update_option( 'wpseo_taxonomy_meta', array( 'category' => array( 3 => array( 'wpseo_title' => 'Ofertas', 'wpseo_canonical' => 'https://otro.test/ofertas/' ) ) ) );
		$GLOBALS['t']['has_posts']   = array( 'servicio' );
		$GLOBALS['t']['seo_content'] = array( 'wp:yoast-seo/table-of-contents' );
		drive();
		$last = Full::last( false );
		$why  = (string) ( $last['kept']['yoast'] ?? '' );
		check( active( 'wordpress-seo/wp-seo.php' ) && active( 'wordpress-seo-premium/wp-seo-premium.php' ) && installed_now( 'wordpress-seo/wp-seo.php' ), 'Yoast y Premium siguen activos.' );
		check( ! logged( 'yoast:start' ), 'No se importa nada de Yoast.' );
		check( false !== strpos( $why, 'servicio' ) && false !== strpos( $why, 'canonical' ) && false !== strpos( $why, 'bloques' ), 'El informe dice qué no tiene destino: ' . $why );
		check( false === strpos( $why, 'base de las categorías' ) && false === strpos( $why, 'post_format' ) && false === strpos( $why, 'vacio' ), 'Lo que sí se importa, o una taxonomía o un tipo sin nada publicado, no lo detiene: ' . $why );
		// Sólo la base de las categorías (y sin contenidos de esos tipos): ya no es motivo para quedarse.
		check( array() === Replacements::yoast_gaps() || ! array_filter( Replacements::yoast_gaps(), static function ( $gap ) { return false !== strpos( $gap, 'base' ); } ), 'yoast_gaps() no lista la base de las categorías.' );
		break;

	case 'yoast_premium':
		// Un sitio con Yoast SEO Premium y sus redirecciones (fase 2b): un solo Migrar importa con el importador completo, y
		// sólo con la importación terminada y nada que cambie al retirarlo desactiva Premium (antes) y Yoast, y los borra al
		// final con la portada verificada.
		seo_plugins( YOAST );
		$GLOBALS['t']['yoast_notes'] = array( 'redirect_existing' => 1 );
		update_option( 'wpseo_titles', array( 'stripcategorybase' => true ) );
		update_option( 'wpseo-premium-redirects-base', array( array( 'origin' => 'vieja', 'url' => 'nueva', 'type' => 301, 'format' => 'plain' ) ) );
		$state = drive();
		$last  = Full::last( false );
		check( ! empty( $state['done'] ) && '' === $last['failed'] && ! empty( $last['verified'] ), 'Termina sin fallos: ' . ( $last['error'] ?? '' ) );
		check( logged( 'yoast:start' ) && ! logged( 'import_legacy' ), 'Usa el importador completo de Yoast (no el de seis metas): ' . implode( ',', logged( 'yoast' ) ) );
		check( position( 'yoast:gaps:1' ) > position( 'yoast:batch:1' ) && position( 'yoast:gaps:1' ) < position( 'deactivate:wordpress-seo-premium/wp-seo-premium.php' ), 'Pregunta qué cambiaría al retirarlo después de importar y antes de desactivar.' );
		check( position( 'activate:' . SEO ) < position( 'yoast:start:1' ), 'DIGITALÍSIMO SEO ya está activo al importar.' );
		check( position( 'deactivate:wordpress-seo-premium/wp-seo-premium.php' ) > -1 && position( 'deactivate:wordpress-seo-premium/wp-seo-premium.php' ) < position( 'deactivate:wordpress-seo/wp-seo.php' ), 'Premium se desactiva antes que Yoast.' );
		check( position( 'backup:success' ) < position( 'yoast:start:1' ), 'El respaldo completo va antes de importar.' );
		foreach ( array_keys( YOAST ) as $file ) {
			check( ! installed_now( $file ) && position( 'deactivate:' . $file ) < position( 'delete:' . $file ), "Borrado tras desactivarse y verificar la portada: {$file}" );
		}
		check( 'done' === ( $last['imports'][1]['seo_yoast']['status'] ?? 'done' ) && 10 === (int) ( $last['imports'][1]['seo_yoast']['count'] ?? 0 ), 'El informe guarda lo importado: ' . json_encode( $last['imports'][1]['seo_yoast'] ?? null ) );
		$html = Full::render( false, $last );
		check( false !== strpos( $html, 'Yoast SEO → DIGITALÍSIMO SEO: 10 datos' ) && false !== strpos( $html, 'Yoast SEO y Yoast SEO Premium → DIGITALÍSIMO SEO' ), 'El informe dice lo importado y lo reemplazado.' );
		check( false !== strpos( $html, 'Ahrefs' ) && false === strpos( $html, 'Contenidos ya importados' ) && strpos( $html, 'Ahrefs' ) > strpos( $html, 'Necesita tu atención' ), 'Lo que no tiene destino va en «Necesita tu atención» (lo meramente informativo, no).' );
		check( false === strpos( $html, 'Redirecciones ya importadas antes' ), 'Revisión crítica 2: las ya importadas antes no se dicen (no cambian lo que se sirve).' );
		check( position( 'refresh_index:1' ) > -1 && position( 'refresh_index:1' ) < position( 'yoast:gaps:1' ), 'Revisión crítica 2 (A4): Migrar rehace el índice de redirecciones antes de preguntar qué cambiaría.' );
		check( empty( $GLOBALS['t']['cron']['digitalisimo_seo_yoast_batch'] ), 'Revisión crítica M7: con Migrar conduciendo, el importador no deja su propio evento de cron.' );
		// Repetir Migrar no duplica: ya no hay nada de Yoast que reemplazar ni importar.
		$before = count( logged( 'yoast:start' ) );
		$state  = request( true, 'clic2' );
		for ( $i = 0; $i < 80 && empty( $state['done'] ); $i++ ) {
			$state = request();
		}
		check( $before === count( logged( 'yoast:start' ) ) && '' === Full::last( false )['failed'], 'Una segunda pasada no vuelve a importar ni falla.' );
		break;

	case 'yoast_import_fails':
		// La importación se detiene a la mitad (ajustes y contenidos ya importados, las redirecciones no): no se desactiva ni
		// se borra nada y Yoast sigue sirviendo. Al volver a pulsar Migrar, la importación se repite entera (el importador no
		// duplica: huella por contenido y clave por redirección) y entonces sí se retira.
		seo_plugins( YOAST );
		$GLOBALS['t']['yoast_fails'] = true;
		drive();
		$last = Full::last( false );
		check( 'import' === $last['failed'] && false !== strpos( $last['error'], 'Yoast' ) && false !== strpos( $last['error'], 'redirecciones' ), 'Se detiene en la importación con su motivo: ' . $last['error'] );
		foreach ( array_keys( YOAST ) as $file ) {
			check( active( $file ) && installed_now( $file ), "Sigue activo e instalado: {$file}" );
		}
		check( ! logged( 'deactivate:wordpress-seo' ) && ! logged( 'yoast:gaps' ), 'No se desactiva nada de Yoast ni se pregunta si retirarlo.' );
		check( 'hello-elementor' === get_option( 'stylesheet' ), 'No cambia el tema.' );
		nothing_deleted();
		unset( $GLOBALS['t']['yoast_fails'] );
		$state = request( true, 'clic2' );
		for ( $i = 0; $i < 80 && empty( $state['done'] ); $i++ ) {
			$state = request();
		}
		$again = Full::last( false );
		check( '' === $again['failed'] && 2 === count( logged( 'yoast:start:1' ) ), 'La segunda pasada vuelve a empezar la importación y termina: ' . $again['error'] );
		foreach ( array_keys( YOAST ) as $file ) {
			check( ! installed_now( $file ), "Ahora sí se borra: {$file}" );
		}
		break;

	case 'yoast_after_gaps':
		// Importado, pero algo no quedaría igual (una redirección de Premium que entró inactiva): Yoast se queda activo,
		// sin desactivar ni borrar, y el motivo va a «Necesita tu atención». Lo demás se reemplaza.
		seo_plugins( YOAST );
		$GLOBALS['t']['yoast_after'][1] = array( '1 redirecciones de Yoast SEO Premium no quedaron activas en DIGITALÍSIMO SEO (vieja)' );
		drive();
		$last = Full::last( false );
		check( '' === $last['failed'], 'Termina sin fallos: ' . $last['error'] );
		check( active( 'wordpress-seo/wp-seo.php' ) && active( 'wordpress-seo-premium/wp-seo-premium.php' ) && ! logged( 'deactivate:wordpress-seo' ), 'Yoast y Premium siguen activos: no se desactivan.' );
		check( installed_now( 'wordpress-seo/wp-seo.php' ) && installed_now( 'wordpress-seo-premium/wp-seo-premium.php' ), 'Y siguen instalados.' );
		check( false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'vieja' ), 'El informe dice por qué: ' . ( $last['kept']['yoast'] ?? '' ) );
		$html = Full::render( false, $last );
		check( false !== strpos( $html, 'Necesita tu atención' ) && strpos( $html, 'vieja' ) > strpos( $html, 'Necesita tu atención' ), 'El motivo va en «Necesita tu atención».' );
		check( ! installed_now( 'updraftplus/updraftplus.php' ) && ! installed_now( 'elementor/elementor.php' ), 'Lo demás se reemplaza.' );
		break;

	case 'yoast_inactive':
		// Yoast instalado pero desactivado con ajustes sin destino: no publica nada, así que nada lo retiene. Se importa (sus
		// datos viejos, con el cuidado del importador) y se borra.
		seo_plugins( YOAST, false );
		update_option( 'wpseo_taxonomy_meta', array( 'category' => array( 3 => array( 'wpseo_canonical' => 'https://otro.test/' ) ) ) );
		drive();
		$last = Full::last( false );
		check( '' === $last['failed'] && logged( 'yoast:start' ), 'Termina e importa: ' . $last['error'] );
		// Revisión crítica M1: con el plugin desactivado la importación es parcial (sus ajustes, viejos, no se traen): se
		// queda instalado, sin borrar, y lo dice.
		check( installed_now( 'wordpress-seo/wp-seo.php' ) && installed_now( 'wordpress-seo-premium/wp-seo-premium.php' ), 'Desactivado e importado a medias, se queda instalado.' );
		check( false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'desactivado' ), 'Con su motivo: ' . ( $last['kept']['yoast'] ?? '' ) );
		break;

	case 'yoast_premium_off':
		// Revisión de la fase 2b, con el importador real de Yoast: Yoast gratuito activo y Premium desactivado. Premium no
		// servía sus redirecciones: entran inactivas, y retire_gaps() no exige que estén activas para retirar Yoast.
		eval( 'final class Digitalisimo_Integrations_Redirections {
			public static function table() { return "wp_digitalisimo_redirections"; }
			public static function maybe_install() {}
			public static function refresh_index() {}
			public static function origin_taken( array $source ) { return false; }
			public static function save( array $data, $id = 0, $refresh = true ) { $GLOBALS["t"]["rules"][ $data["import_key"] ] = $data; return 1; }
			public static function serves( $key, array $source ) { return "active" === ( $GLOBALS["t"]["rules"][ $key ]["status"] ?? "" ); }
		}
		final class Digitalisimo_Integrations_SEO_Resolver { public static function option( $key, $fallback = null ) { return "seo_redirect_enabled" === $key ? 1 : $fallback; } }' );
		if ( ! function_exists( 'wp_parse_url' ) ) {
			function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
		}
		require dirname( __DIR__ ) . '/digitalisimo-seo/includes/class-yoast-import.php';
		seo_plugins( YOAST, false );
		update_option( 'active_plugins', array_merge( (array) get_option( 'active_plugins' ), array( 'wordpress-seo/wp-seo.php' ) ) );
		update_option( 'wpseo-premium-redirects-base', array( array( 'origin' => 'vieja', 'url' => '/nueva/', 'type' => 301, 'format' => 'plain' ) ) );
		$y   = 'Digitalisimo_Integrations_Yoast_Import';
		$job = array( 'cursor' => 0, 'done' => array(), 'notes' => array() );
		$y::phase_redirections( $job );
		$rule = $GLOBALS['t']['rules'][ 'yoast:' . md5( 'plain|vieja' ) ] ?? array();
		check( 'inactive' === ( $rule['status'] ?? '' ), 'Con Premium desactivado, su redirección entra inactiva: ' . json_encode( $rule ) );
		check( array() === $y::retire_gaps(), 'Y no retiene a Yoast: Premium no la servía: ' . json_encode( $y::retire_gaps(), JSON_UNESCAPED_UNICODE ) );
		update_option( 'active_plugins', array_merge( (array) get_option( 'active_plugins' ), array( 'wordpress-seo-premium/wp-seo-premium.php' ) ) );
		check( 1 === count( $y::retire_gaps() ), 'Con Premium activo, esa misma regla inactiva sí lo retiene (Premium la servía).' );
		break;

	case 'yoast_breadcrumbs':
		// Fase 2b: el shortcode y el bloque de migas de Yoast tienen equivalente (DIGITALÍSIMO SEO los pinta con sus migas):
		// ya no lo retienen. Otros bloques dinámicos suyos, sí.
		seo_plugins( YOAST );
		$GLOBALS['t']['seo_content'] = array( '[wpseo_breadcrumb', 'wp:yoast-seo/breadcrumbs' );
		check( array() === Replacements::yoast_gaps(), 'Sus migas no retienen a Yoast: ' . implode( '; ', Replacements::yoast_gaps() ) );
		$GLOBALS['t']['seo_content'] = array( 'wp:yoast-seo/related-links' );
		check( 1 === count( Replacements::yoast_gaps() ), 'Un bloque de enlaces relacionados de Yoast, sí.' );
		$GLOBALS['t']['seo_content'] = array( 'wp:yoast/faq-block' );
		check( 1 === count( Replacements::yoast_gaps() ), 'Revisión crítica M4: sus bloques de preguntas frecuentes (con su schema FAQPage), también.' );
		$GLOBALS['t']['seo_content'] = array();
		$GLOBALS['t']['seo_widgets'] = array( 'wp:yoast-seo/related-links' );
		check( 1 === count( Replacements::yoast_gaps() ), 'Revisión crítica: y en un widget.' );
		$GLOBALS['t']['seo_widgets'] = array();
		update_option( 'active_plugins', array_values( array_diff( (array) get_option( 'active_plugins' ), array_keys( YOAST ) ) ) );
		update_option( 'active_plugins', array_merge( (array) get_option( 'active_plugins' ), array_keys( SEOPRESS ) ) );
		foreach ( SEOPRESS as $file => $name ) {
			plugin( $file, $name );
		}
		$GLOBALS['t']['seo_content'] = array( '[seopress_breadcrumbs', 'wp:wpseopress/breadcrumbs' );
		check( array() === Replacements::seopress_gaps(), 'Las migas de SEOPress tampoco: ' . implode( '; ', Replacements::seopress_gaps() ) );
		$GLOBALS['t']['seo_content'] = array( '[seopress_html_sitemap' );
		check( 1 === count( Replacements::seopress_gaps() ), 'Su mapa del sitio en HTML, sí.' );
		break;

	case 'yoast_blind':
		// Revisión crítica B1: Yoast en otra carpeta (`wordpress-seo-old/`). Migrar lo reconoce (mapa por archivo, nombre y
		// prefijo de carpeta), pero un importador que no lo ve activo no traería sus ajustes: no se retira.
		seo_plugins( array( 'wordpress-seo-old/wp-seo.php' => 'Yoast SEO' ) );
		drive();
		$last = Full::last( false );
		check( '' === $last['failed'] && active( 'wordpress-seo-old/wp-seo.php' ) && installed_now( 'wordpress-seo-old/wp-seo.php' ), 'Sigue activo e instalado: ' . $last['error'] );
		check( false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'no lo reconoce' ), 'Con su motivo: ' . ( $last['kept']['yoast'] ?? '' ) );
		break;

	case 'seopress_pro_folder':
		// Revisión crítica B1: SEOPress PRO en otra carpeta con su robots.txt propio: la barrera lo ve igual.
		seo_plugins( array( 'wp-seopress/seopress.php' => 'SEOPress', 'wp-seopress-pro-2/seopress-pro.php' => 'SEOPress PRO' ) );
		update_option( 'seopress_pro_option_name', array( 'seopress_robots_enable' => '1', 'seopress_robots_file' => "User-agent: *\nDisallow: /privado/" ) );
		drive();
		$last = Full::last( false );
		check( active( 'wp-seopress-pro-2/seopress-pro.php' ) && ! logged( 'seopress:start' ) && false !== strpos( (string) ( $last['kept']['seopress'] ?? '' ), 'robots.txt' ), 'Se queda por su robots.txt: ' . ( $last['kept']['seopress'] ?? '' ) );
		break;

	case 'yoast_head_noindex':
		// Revisión crítica B2: retirado Yoast, la portada sale con noindex (no estaba): se vuelve a activar y no se borra.
		seo_plugins( YOAST );
		$GLOBALS['t']['head_noindex'] = true;
		update_option( 'rewrite_rules', array( 'vieja' => 'index.php' ) );
		drive();
		check( false === ( $GLOBALS['t']['activate_silent']['wordpress-seo/wp-seo.php'] ?? true ) && false === get_option( 'rewrite_rules' ), 'Revisión crítica 2 (A3): se reactiva con sus ganchos y se rehacen las reglas de enlaces.' );
		$last = Full::last( false );
		check( '' === $last['failed'], 'Termina: ' . $last['error'] );
		foreach ( array_keys( YOAST ) as $file ) {
			check( active( $file ) && installed_now( $file ) && position( 'activate:' . $file ) > position( 'deactivate:' . $file ), "Se reactiva y no se borra: {$file}" );
		}
		check( false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'noindex' ), 'Con su motivo: ' . ( $last['kept']['yoast'] ?? '' ) );
		check( ! installed_now( 'updraftplus/updraftplus.php' ), 'Lo demás se reemplaza igual.' );
		break;

	case 'yoast_redirect_broken':
		// Revisión crítica B2: retirado Yoast, una redirección importada no redirige: se reactiva y no se borra.
		seo_plugins( YOAST );
		$GLOBALS['t']['sample_redirect'] = array( 'from' => 'http://example.test/vieja/', 'to' => 'http://example.test/nueva/', 'code' => 301 );
		Front::$redirector = static function ( $url ) {
			$GLOBALS['t']['log'][] = 'redirect_check:' . $url;
			return active( 'wordpress-seo/wp-seo.php' ) ? array( 301, 'http://example.test/nueva/' ) : array( 404, '' );
		};
		drive();
		$last = Full::last( false );
		check( logged( 'redirect_check:http://example.test/vieja/' ), 'Comprueba la redirección importada.' );
		check( active( 'wordpress-seo/wp-seo.php' ) && installed_now( 'wordpress-seo-premium/wp-seo-premium.php' ) && false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), '/vieja/' ), 'Se reactiva y no se borra: ' . ( $last['kept']['yoast'] ?? '' ) );
		break;

	case 'seopress_analytics':
		// Revisión crítica B3: SEOPress publica Matomo o código propio en el <head>: no tiene destino; se queda.
		seo_plugins( SEOPRESS );
		update_option( 'seopress_toggle', array( 'toggle-google-analytics' => '1' ) );
		update_option( 'seopress_google_analytics_option_name', array( 'seopress_google_analytics_matomo_enable' => '1', 'seopress_google_analytics_matomo_id' => 'x', 'seopress_google_analytics_other_tracking' => '<script>console.log(1)</script>' ) );
		$why = implode( '; ', Replacements::seopress_gaps( array_keys( SEOPRESS ) ) );
		check( false !== strpos( $why, 'Matomo' ) && false !== strpos( $why, 'código propio' ), 'Matomo y el código propio lo retienen: ' . $why );
		update_option( 'seopress_google_analytics_option_name', array( 'seopress_google_analytics_enable' => '1', 'seopress_google_analytics_ga4' => 'G-ABC123' ) );
		check( array() === Replacements::seopress_gaps( array_keys( SEOPRESS ) ), 'El GA4 solo no (se importa).' );
		// Revisión crítica 2 (A1): con consentimiento, roles excluidos, eventos, dimensiones, dominios enlazados o un ID que
		// no es G-, sí lo retiene.
		foreach ( array( 'consentimiento' => array( 'seopress_google_analytics_disable' => '1' ), 'roles' => array( 'seopress_google_analytics_roles' => array( 'editor' => '1' ) ), 'eventos' => array( 'seopress_google_analytics_add_to_cart' => '1' ), 'eventos de tienda' => array( 'seopress_google_analytics_select_item' => '1' ), 'G-' => array( 'seopress_google_analytics_ga4' => 'GT-ABC123' ) ) as $what => $extra ) {
			update_option( 'seopress_google_analytics_option_name', $extra + array( 'seopress_google_analytics_enable' => '1', 'seopress_google_analytics_ga4' => 'G-ABC123' ) );
			$why = implode( '; ', Replacements::seopress_gaps( array_keys( SEOPRESS ) ) );
			check( false !== strpos( $why, $what ), "Con {$what} lo retiene: " . $why );
		}
		update_option( 'seopress_toggle', array( 'toggle-google-analytics' => '0' ) );
		update_option( 'seopress_google_analytics_option_name', array( 'seopress_google_analytics_clarity_enable' => '1' ) );
		check( array() === Replacements::seopress_gaps( array_keys( SEOPRESS ) ), 'Con su módulo de analítica apagado, nada se publicaba.' );
		break;

	case 'seo_residue':
		// Revisión crítica B4: Yoast desactivado (residuo) y SEOPress activo. Lo vigente es SEOPress: se importa sólo él y
		// Yoast se queda instalado, sin importar (sus datos viejos ganarían a los de SEOPress).
		seo_plugins( SEOPRESS );
		foreach ( YOAST as $file => $name ) {
			plugin( $file, $name );
		}
		drive();
		$last = Full::last( false );
		check( '' === $last['failed'] && ! logged( 'yoast:start' ) && logged( 'seopress:start' ), 'Sólo se importa SEOPress: ' . implode( ',', array_merge( logged( 'yoast' ), logged( 'seopress' ) ) ) );
		check( installed_now( 'wordpress-seo/wp-seo.php' ) && false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'SEOPress' ), 'Yoast se queda instalado, con su motivo: ' . ( $last['kept']['yoast'] ?? '' ) );
		check( ! installed_now( 'wp-seopress/seopress.php' ), 'SEOPress se reemplaza.' );
		break;

	case 'yoast_network_archived':
		// Revisión crítica M3: en la red, un sitio archivado con datos de Yoast que Migrar no importa: Yoast se desactiva
		// en la red, pero no se borra, y se avisa.
		make_network();
		$GLOBALS['t']['site_ids'] = array( 1, 2, 3 );
		$GLOBALS['t']['archived'] = array( 3 );
		unset( $GLOBALS['t']['plugins']['seo-by-rank-math/rank-math.php'] );
		foreach ( array( 1, 2, 3 ) as $id ) {
			$GLOBALS['t']['options'][ $id ]['active_plugins'] = array();
		}
		foreach ( YOAST as $file => $name ) {
			plugin( $file, $name );
			$GLOBALS['t']['site']['active_sitewide_plugins'][ $file ] = 1;
		}
		drive( 120 );
		$last = Full::last( true );
		check( $last && '' === $last['failed'], 'La red termina: ' . ( $last['error'] ?? '' ) );
		check( ! isset( $GLOBALS['t']['site']['active_sitewide_plugins']['wordpress-seo/wp-seo.php'] ) && installed_now( 'wordpress-seo/wp-seo.php' ), 'Yoast se desactiva en la red pero no se borra.' );
		check( false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'archivad' ), 'Con su motivo: ' . ( $last['kept']['yoast'] ?? '' ) );
		break;

	case 'yoast_robots_kept':
		// Revisión crítica M4: contenidos con robots propios distintos de los de Yoast (se conservaron): al retirarlo cambia
		// lo que ve Google; se queda activo.
		seo_plugins( YOAST );
		$GLOBALS['t']['yoast_notes'] = array( 'robots_kept' => 2 );
		drive();
		$last = Full::last( false );
		check( active( 'wordpress-seo/wp-seo.php' ) && false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'robots' ), 'Se queda activo, con su motivo: ' . ( $last['kept']['yoast'] ?? '' ) );
		break;

	case 'yoast_clock':
		// Revisión crítica M5: la hora del trabajo del importador es la suya (aquí, 5 s antes que la de Migrar): Migrar no se
		// queda esperando un trabajo «anterior» que en realidad empezó él.
		seo_plugins( YOAST );
		$GLOBALS['t']['clock_skew'] = 5;
		$state = drive();
		check( ! empty( $state['done'] ) && '' === Full::last( false )['failed'] && ! installed_now( 'wordpress-seo/wp-seo.php' ), 'Termina y retira Yoast: ' . ( Full::last( false )['error'] ?? 'sin terminar en ' . ( $state['stage'] ?? '' ) ) );
		break;

	case 'yoast_uninstall_file':
		// Revisión crítica: una versión de Yoast SEO Premium con desinstalación propia (uninstall.php) podría borrar sus
		// datos: se desactiva y no se borra.
		seo_plugins( YOAST );
		file_put_contents( WP_PLUGIN_DIR . '/wordpress-seo-premium/uninstall.php', '<?php' );
		drive();
		$last = Full::last( false );
		check( '' === $last['failed'] && ! active( 'wordpress-seo/wp-seo.php' ) && installed_now( 'wordpress-seo-premium/wp-seo-premium.php' ) && false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'desinstalación' ), 'Desactivado, sin borrar: ' . ( $last['kept']['yoast'] ?? '' ) );
		break;

	case 'seo_network_two':
		// Revisión crítica 2 (A2): red con Yoast vigente en el sitio 1 y SEOPress en el 2. En cada sitio se importa sólo el
		// suyo: los datos del otro ahí son un residuo.
		make_network();
		unset( $GLOBALS['t']['plugins']['seo-by-rank-math/rank-math.php'] );
		foreach ( YOAST + SEOPRESS as $file => $name ) {
			plugin( $file, $name );
		}
		$GLOBALS['t']['options'][1]['active_plugins'] = array_keys( YOAST );
		$GLOBALS['t']['options'][2]['active_plugins'] = array_keys( SEOPRESS );
		drive( 120 );
		$last = Full::last( true );
		check( $last && '' === $last['failed'], 'Termina: ' . ( $last['error'] ?? '' ) );
		check( logged( 'yoast:start:1' ) && ! logged( 'yoast:start:2' ) && logged( 'seopress:start:2' ) && ! logged( 'seopress:start:1' ), 'Cada sitio importa sólo el suyo: ' . implode( ',', array_merge( logged( 'yoast:start' ), logged( 'seopress:start' ) ) ) );
		break;

	case 'seo_network_101':
	case 'seo_network_101_local':
		// Verificación de a7c7069f (x_101_sites): una red de más de VERIFY_SITES (100) sitios. Lo que ve Google sólo se
		// compara en los primeros 100: Yoast (activado en toda la red, o sólo en el sitio 101) se desactiva, pero no se
		// borra sin haber comparado todos los sitios donde estaba activo; queda instalado, con su nota.
		make_network();
		unset( $GLOBALS['t']['plugins']['seo-by-rank-math/rank-math.php'] );
		foreach ( YOAST as $file => $name ) {
			plugin( $file, $name );
		}
		$GLOBALS['t']['site_ids'] = range( 1, 101 );
		foreach ( range( 1, 101 ) as $id ) {
			$GLOBALS['t']['options'][ $id ]['active_plugins'] = array();
			$GLOBALS['t']['options'][ $id ]['template']       = 'hello-elementor';
			$GLOBALS['t']['options'][ $id ]['stylesheet']     = 'hello-elementor';
			// Sin datos de Yoast donde no está activo (así sólo cuenta el tope de sitios).
			$GLOBALS['t']['yoast_empty'][ $id ] = 'seo_network_101_local' === $scenario && 101 !== $id;
		}
		if ( 'seo_network_101' === $scenario ) {
			foreach ( YOAST as $file => $name ) {
				$GLOBALS['t']['site']['active_sitewide_plugins'][ $file ] = 1;
			}
		} else {
			$GLOBALS['t']['options'][101]['active_plugins'] = array_keys( YOAST );
		}
		drive( 2000 );
		$last = Full::last( true );
		check( $last && '' === $last['failed'], 'Termina: ' . ( $last['error'] ?? '' ) );
		check( installed_now( 'wordpress-seo/wp-seo.php' ) && installed_now( 'wordpress-seo-premium/wp-seo-premium.php' ), 'Yoast no se borra sin comparar los sitios 101 y siguientes: ' . json_encode( $last['deleted'] ?? null, JSON_UNESCAPED_UNICODE ) );
		check( false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), '100' ) && false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'bórralo a mano' ), 'Con su nota: ' . ( $last['kept']['yoast'] ?? '' ) );
		break;

	case 'seo_network_inactive_site':
	case 'seo_network_inactive_empty':
		// Verificación de a7c7069f (regla por sitio): Yoast activo en el sitio 1 y desactivado en el 2. Con datos de Yoast en
		// el 2, el plugin de la red no se borra (queda instalado, con su nota); sin datos ahí, sí.
		make_network();
		unset( $GLOBALS['t']['plugins']['seo-by-rank-math/rank-math.php'] );
		foreach ( YOAST as $file => $name ) {
			plugin( $file, $name );
		}
		$GLOBALS['t']['options'][1]['active_plugins'] = array_keys( YOAST );
		$GLOBALS['t']['options'][2]['active_plugins'] = array();
		$GLOBALS['t']['yoast_empty'][2]                = 'seo_network_inactive_empty' === $scenario;
		drive( 160 );
		$last = Full::last( true );
		check( $last && '' === $last['failed'] && logged( 'deactivate:wordpress-seo/wp-seo.php' ), 'Termina y retira Yoast del sitio 1: ' . ( $last['error'] ?? '' ) );
		if ( 'seo_network_inactive_site' === $scenario ) {
			check( installed_now( 'wordpress-seo/wp-seo.php' ) && false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'bórralo a mano' ) && false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'desactivado' ), 'Con datos en un sitio donde estaba desactivado, no se borra: ' . ( $last['kept']['yoast'] ?? '' ) );
		} else {
			check( ! installed_now( 'wordpress-seo/wp-seo.php' ) && ! installed_now( 'wordpress-seo-premium/wp-seo-premium.php' ), 'Sin datos en el sitio donde estaba desactivado, se borra: ' . ( $last['kept']['yoast'] ?? '' ) );
		}
		break;

	case 'seo_network_inactive_rm':
		// Verificación de a7c7069f (regla por sitio), con Rank Math (su importación no marca nada como parcial): activo en el
		// sitio 1 y desactivado, con datos, en el 2. El plugin de la red no se borra.
		make_network();
		$GLOBALS['t']['options'][2]['active_plugins'] = array();
		drive( 160 );
		$last = Full::last( true );
		check( $last && '' === $last['failed'] && logged( 'deactivate:seo-by-rank-math/rank-math.php' ), 'Termina y retira Rank Math del sitio 1: ' . ( $last['error'] ?? '' ) );
		check( installed_now( 'seo-by-rank-math/rank-math.php' ) && false !== strpos( (string) ( $last['kept']['rank-math'] ?? '' ), 'bórralo a mano' ), 'Con datos en un sitio donde estaba desactivado, no se borra: ' . ( $last['kept']['rank-math'] ?? '' ) );
		break;

	case 'seo_network_doubt':
		// Revisión crítica 2 (A2): en el sitio 1 están activos Yoast y SEOPress a la vez: no se sabe cuál manda; no se importa
		// ni se retira ninguno.
		make_network();
		unset( $GLOBALS['t']['plugins']['seo-by-rank-math/rank-math.php'] );
		foreach ( YOAST + SEOPRESS as $file => $name ) {
			plugin( $file, $name );
		}
		$GLOBALS['t']['options'][1]['active_plugins'] = array_merge( array_keys( YOAST ), array_keys( SEOPRESS ) );
		$GLOBALS['t']['options'][2]['active_plugins'] = array_keys( YOAST );
		drive( 120 );
		$last = Full::last( true );
		check( ! logged( 'yoast:start:1' ) && ! logged( 'seopress:start:1' ), 'En el sitio con los dos no se importa ninguno.' );
		foreach ( array_merge( array_keys( YOAST ), array_keys( SEOPRESS ) ) as $file ) {
			check( in_array( $file, (array) get_blog_option( 1, 'active_plugins' ), true ) && installed_now( $file ), "Sigue activo e instalado: {$file}" );
		}
		check( false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'dos plugins SEO' ), 'Con su motivo: ' . ( $last['kept']['yoast'] ?? '' ) );
		break;

	case 'yoast_head_still':
		// Revisión crítica 2 (A3): reactivado Yoast, la portada sigue con noindex: se dice tal cual.
		seo_plugins( YOAST );
		$GLOBALS['t']['head_noindex_always'] = true;
		drive();
		$last = Full::last( false );
		check( active( 'wordpress-seo/wp-seo.php' ) && installed_now( 'wordpress-seo/wp-seo.php' ), 'Se reactiva y no se borra.' );
		check( (bool) preg_grep( '/todavía/', (array) $last['notes'] ), 'Dice que la portada todavía no vuelve: ' . json_encode( $last['notes'], JSON_UNESCAPED_UNICODE ) );
		break;

	case 'yoast_reactivate_fails':
		// Revisión crítica 2 (A3): si WordPress no lo deja volver a activar, se dice tal cual (y no se borra).
		seo_plugins( YOAST );
		$GLOBALS['t']['head_noindex']                           = true;
		$GLOBALS['t']['fail_activate']['wordpress-seo/wp-seo.php'] = 'falta un archivo';
		drive();
		$last = Full::last( false );
		check( installed_now( 'wordpress-seo/wp-seo.php' ) && false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'No se pudo volver a activar' ) && false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'falta un archivo' ), 'Dice que no se pudo: ' . ( $last['kept']['yoast'] ?? '' ) );
		break;

	case 'yoast_retire_crash':
		// Revisión crítica 2 (A5): la petición muere al desactivar Yoast (Premium ya quedó desactivado). Migrar guardó antes
		// lo que iba a desactivar: se detiene, lo vuelve a activar todo (sin haber comprobado el <head>) y no borra nada.
		seo_plugins( YOAST );
		$GLOBALS['t']['crash_deactivate'] = 'wordpress-seo/wp-seo.php';
		drive();
		$last = Full::last( false );
		check( 'retire' === $last['failed'], 'Se detiene al retirar: ' . $last['failed'] . ' ' . $last['error'] );
		foreach ( array_keys( YOAST ) as $file ) {
			check( active( $file ) && installed_now( $file ), "Vuelve a estar activo e instalado: {$file}" );
		}
		break;

	case 'yoast_no_head_before':
		// Revisión crítica 2 (A6): sin <head> de antes que comparar, retirado Yoast no se borra.
		seo_plugins( YOAST );
		$GLOBALS['t']['no_head_in_plan'] = true;
		drive();
		$last = Full::last( false );
		check( installed_now( 'wordpress-seo/wp-seo.php' ) && active( 'wordpress-seo/wp-seo.php' ) && ! logged( 'deactivate:wordpress-seo' ) && false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'no se pudo leer' ), 'Revisión crítica 3: sabiendo ya en el plan que no hay qué comparar, ni se desactiva: ' . ( $last['kept']['yoast'] ?? '' ) );
		break;

	case 'yoast_cached':
		// Revisión crítica 2 (A8): después de retirarlo, el HTML sigue con la firma de Yoast (una caché): no se pudo comprobar.
		seo_plugins( YOAST );
		$GLOBALS['t']['yoast_cached'] = true;
		drive();
		$last = Full::last( false );
		check( installed_now( 'wordpress-seo/wp-seo.php' ) && false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'caché' ), 'Desactivado, sin borrar: ' . ( $last['kept']['yoast'] ?? '' ) );
		break;

	case 'yoast_redirect_same':
		// Revisión crítica 2: la redirección de muestra respondía igual antes (con Yoast) que después: no hay «distinto» falso
		// aunque no lleve al destino guardado.
		seo_plugins( YOAST );
		$GLOBALS['t']['sample_redirect'] = array( 'from' => 'http://example.test/vieja/', 'to' => 'http://example.test/nueva/', 'code' => 301 );
		Front::$redirector = static function ( $url ) {
			return array( 301, 'http://example.test/otra/' );
		};
		drive();
		check( ! installed_now( 'wordpress-seo/wp-seo.php' ), 'Se retira: ' . ( Full::last( false )['kept']['yoast'] ?? '' ) );
		break;

	case 'seopress_pro_two':
		// Revisión crítica 2: dos copias de PRO; la activa (la primera) tiene su robots.txt: la barrera mira la activa.
		seo_plugins( array( 'wp-seopress/seopress.php' => 'SEOPress', 'wp-seopress-pro-2/seopress-pro.php' => 'SEOPress PRO' ) );
		plugin( 'wp-seopress-pro-viejo/seopress-pro.php', 'SEOPress PRO' );
		update_option( 'seopress_pro_option_name', array( 'seopress_robots_enable' => '1', 'seopress_robots_file' => "User-agent: *\nDisallow: /privado/" ) );
		drive();
		check( false !== strpos( (string) ( Full::last( false )['kept']['seopress'] ?? '' ), 'robots.txt' ), 'Se queda por su robots.txt: ' . ( Full::last( false )['kept']['seopress'] ?? '' ) );
		break;

	case 'seopress_uninstall_unguarded':
		// Revisión crítica 2: un uninstall.php de SEOPress sin la condición SEOPRESS_UNINSTALL (otra versión) borraría sus
		// datos: no se borra.
		seo_plugins( SEOPRESS );
		file_put_contents( WP_PLUGIN_DIR . '/wp-seopress/uninstall.php', "<?php\ndelete_option( 'seopress_titles_option_name' );\n" );
		drive();
		check( installed_now( 'wp-seopress/seopress.php' ) && false !== strpos( (string) ( Full::last( false )['kept']['seopress'] ?? '' ), 'desinstalación' ), 'Desactivado, sin borrar: ' . ( Full::last( false )['kept']['seopress'] ?? '' ) );
		break;

	case 'seo_block_mid_retire':
	case 'seo_block_flap':
		// Revisión crítica 3 (H2, H3, H4; reproducción del revisor x_block_mid_retire): Yoast se desactiva y, justo después,
		// la caché da otro sitio. Migrar se detiene sin escribir más, pero la intención de volver a activarlo queda guardada
		// en su propia opción; el siguiente clic, con la caché bien, lo vuelve a activar antes de nada. Con `seo_block_flap`
		// la caché vuelve a fallar en ese clic: la intención sigue, el escritorio lo avisa y el cron lo reintenta.
		seo_plugins( YOAST );
		$GLOBALS['t']['rows']['home']    = 'http://example.test';
		$GLOBALS['t']['rows']['siteurl'] = 'http://example.test';
		update_option( 'home', 'http://example.test' );
		$GLOBALS['t']['alien_after_deactivate'] = 'wordpress-seo/wp-seo.php';
		drive();
		$last = Full::last( false );
		check( ! empty( $last['blocked'] ) && 'retire' === $last['failed'] && ! active( 'wordpress-seo/wp-seo.php' ), 'Se detiene en «retire» con Yoast ya desactivado: ' . ( $last['failed'] ?? '' ) );
		check( (bool) get_option( Full::SEO_INTENT ), 'La intención de volver a activarlo queda en su propia opción.' );
		check( false !== strpos( (string) $last['error'], 'Yoast SEO' ) && false !== strpos( (string) $last['error'], 'desactivado' ), 'El aviso dice que Yoast quedó desactivado: ' . $last['error'] );
		check( false === strpos( (string) $last['error'], ' solo ' ) && false === stripos( (string) $last['error'], 'cron' ), 'Revisión 5 (H4): sin prometer una reactivación automática: ' . $last['error'] );
		$GLOBALS['t']['ext_cache'] = false;
		update_option( 'home', 'http://example.test' );
		if ( 'seo_block_flap' === $scenario ) {
			$GLOBALS['t']['flap_on_schedule'] = true;
			unset( $GLOBALS['t']['cron'] );
			$state = request( true, 'clic2' );
			for ( $i = 0; $i < 3 && empty( $state['done'] ); $i++ ) {
				$state = request( false, 'clic2' );
			}
			check( (bool) get_option( Full::SEO_INTENT ) && ! active( 'wordpress-seo/wp-seo.php' ), 'La caché vuelve a fallar: la intención sigue guardada.' );
			// Con la caché dando otro sitio no se lee nada (ni para el aviso); ya corregida, el escritorio avisa.
			$GLOBALS['t']['ext_cache'] = false;
			update_option( 'home', 'http://example.test' );
			ob_start();
			Full::intent_notice();
			$notice = (string) ob_get_clean();
			check( false !== strpos( $notice, 'Yoast SEO' ) && false !== strpos( $notice, 'caché' ) && false === strpos( $notice, ' solo ' ), 'El escritorio avisa mientras siga pendiente, con la causa real y sin prometer que se arregla solo: ' . strip_tags( $notice ) );
			// Revisión crítica 4: sin cron de reactivación; con la caché bien, el siguiente clic lo vuelve a activar.
			$GLOBALS['t']['ext_cache'] = false;
			update_option( 'home', 'http://example.test' );
			$state = request( true, 'clic3' );
			for ( $i = 0; $i < 90 && empty( $state['done'] ); $i++ ) {
				$state = request( false, 'clic3' );
			}
			check( ! get_option( Full::SEO_INTENT ) && ! empty( $state['done'] ) && position( 'activate:wordpress-seo/wp-seo.php' ) > -1, 'Con la caché bien, el siguiente clic lo vuelve a activar y borra la intención.' );
			break;
		}
		$state = request( true, 'clic2' );
		for ( $i = 0; $i < 90 && empty( $state['done'] ); $i++ ) {
			$state = request( false, 'clic2' );
		}
		check( position( 'activate:wordpress-seo/wp-seo.php' ) > position( 'ALIEN_ON' ) && ! get_option( Full::SEO_INTENT ), 'El segundo clic lo vuelve a activar antes de nada y borra la intención.' );
		check( ! empty( $state['done'] ) && '' === Full::last( false )['failed'], 'Y la pasada termina: ' . ( Full::last( false )['error'] ?? '' ) );
		break;

	case 'yoast_all_fatal':
		// Revisión crítica 3 (H1; x_all_fatal): sin Yoast todo el sitio da un error crítico: se vuelve a activar.
		seo_plugins( YOAST );
		$GLOBALS['t']['all_fatal_without_yoast'] = true;
		drive();
		$last = Full::last( false );
		check( active( 'wordpress-seo/wp-seo.php' ) && installed_now( 'wordpress-seo/wp-seo.php' ) && empty( $last['verified'] ), 'Vuelve a estar activo: ' . ( $last['kept']['yoast'] ?? '' ) );
		break;

	case 'yoast_cat_fatal':
		// Revisión crítica 3 (H1; x_cat_fatal): sin Yoast, sólo la categoría da un error crítico: se vuelve a activar.
		function get_terms( $args ) { return 'category' === $args['taxonomy'] ? array( (object) array( 'term_id' => 7 ) ) : array(); }
		function get_term_link( $term ) { return home_url( '/categoria/plantas/' ); }
		seo_plugins( YOAST );
		$GLOBALS['t']['cat_fatal_without_yoast'] = true;
		drive();
		$last = Full::last( false );
		check( active( 'wordpress-seo/wp-seo.php' ) && installed_now( 'wordpress-seo/wp-seo.php' ) && false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'categoria' ), 'Vuelve a estar activo, con la categoría en el motivo: ' . ( $last['kept']['yoast'] ?? '' ) );
		break;

	case 'seo_cursor_network':
		// Revisión crítica 3 (prueba de A9; x_cursor): red de dos sitios y cada petición sólo alcanza para una vuelta. Las
		// comprobaciones nuevas avanzan con su cursor: terminan y no repiten peticiones.
		make_network();
		unset( $GLOBALS['t']['plugins']['seo-by-rank-math/rank-math.php'] );
		foreach ( YOAST as $file => $name ) {
			plugin( $file, $name );
		}
		$GLOBALS['t']['options'][1]['active_plugins'] = array_keys( YOAST );
		$GLOBALS['t']['options'][2]['active_plugins'] = array_keys( YOAST );
		$GLOBALS['t']['count_fetch'] = true;
		$GLOBALS['t']['slow_fetch']  = 1100000;
		$GLOBALS['t']['budget']      = 1;
		$state = request( true );
		for ( $i = 0; $i < 400 && empty( $state['done'] ); $i++ ) {
			$state = request();
		}
		$last = Full::last( true );
		check( ! empty( $state['done'] ) && '' === (string) ( $last['failed'] ?? '' ) && ! empty( $last['seo_checked'] ), 'Termina con las comprobaciones hechas: ' . ( $last['error'] ?? '' ) );
		$by = array();
		foreach ( logged( 'fetch:' ) as $line ) {
			$by[ $line ] = ( $by[ $line ] ?? 0 ) + 1;
		}
		check( max( $by ) <= 3, 'Ninguna URL se pide más de tres veces en la misma etapa: ' . json_encode( array_filter( $by, static function ( $n ) { return $n > 3; } ) ) );
		break;

	case 'yoast_stale_after':
		// Revisión crítica 3 (H5): sin Yoast, la respuesta no trae el eco de la comprobación (llega de una caché): no se
		// pudo comprobar y no se borra.
		seo_plugins( YOAST );
		$GLOBALS['t']['stale_without_yoast'] = true;
		drive();
		$last = Full::last( false );
		check( installed_now( 'wordpress-seo/wp-seo.php' ) && false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'caché' ), 'Sin borrar: ' . ( $last['kept']['yoast'] ?? '' ) );
		break;

	case 'yoast_reactivate_output':
		// Revisión crítica 3: Yoast imprime algo al reactivarse (unexpected_output) pero queda activo: no se dice que no se pudo.
		seo_plugins( YOAST );
		$GLOBALS['t']['head_noindex'] = true;
		$GLOBALS['t']['output_on_activate']['wordpress-seo/wp-seo.php'] = true;
		drive();
		$last = Full::last( false );
		check( active( 'wordpress-seo/wp-seo.php' ) && false === strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'No se pudo' ) && false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'se volvió a activar' ), 'Quedó activo y se dice así: ' . ( $last['kept']['yoast'] ?? '' ) );
		break;

	case 'yoast_redirect_code':
		// Revisión crítica 3: la redirección de muestra pasa de 301 a 302 (mismo destino): no responde igual.
		seo_plugins( YOAST );
		$GLOBALS['t']['sample_redirect'] = array( 'from' => 'http://example.test/vieja/', 'to' => 'http://example.test/nueva/', 'code' => 301 );
		Front::$redirector = static function ( $url ) {
			return array( active( 'wordpress-seo/wp-seo.php' ) ? 301 : 302, 'http://example.test/nueva/' );
		};
		drive();
		check( active( 'wordpress-seo/wp-seo.php' ) && installed_now( 'wordpress-seo/wp-seo.php' ), 'Se reactiva: ' . ( Full::last( false )['kept']['yoast'] ?? '' ) );
		break;

	case 'seo_fail_then_click':
	case 'seo_fail_then_cli':
		// Revisión crítica 4 (A; x_fail_then_click y x_fail_then_cli): la reactivación falla en una pasada y queda la
		// intención. El siguiente clic (o WP-CLI) la intenta una sola vez y sigue con el plan: nunca en bucle.
		seo_plugins( YOAST );
		$GLOBALS['t']['head_noindex']                              = true;
		$GLOBALS['t']['fail_activate']['wordpress-seo/wp-seo.php'] = 'falta un archivo';
		drive();
		check( (bool) get_option( Full::SEO_INTENT ), 'Pasada 1: la intención queda pendiente.' );
		if ( 'seo_fail_then_cli' === $scenario ) {
			fake_wp_cli();
			$err = cli_processes( false, 60 );
			check( ! empty( $GLOBALS['t']['cli_done'] ) && count( $GLOBALS['t']['relaunch'] ?? array() ) < 15, 'WP-CLI termina sin relanzarse sin fin: ' . count( $GLOBALS['t']['relaunch'] ?? array() ) . ' ' . $err );
			break;
		}
		$before = count( logged( 'activate:wordpress-seo/wp-seo.php' ) );
		$state  = request( true, 'clic2' );
		$n      = 1;
		for ( ; $n < 120 && empty( $state['done'] ); $n++ ) {
			$state = request( false, 'clic2' );
		}
		check( ! empty( $state['done'] ) && $n < 100, "El clic 2 termina ({$n} peticiones)." );
		check( count( logged( 'activate:wordpress-seo/wp-seo.php' ) ) - $before <= 1, 'Lo intenta una sola vez por pasada: ' . ( count( logged( 'activate:wordpress-seo/wp-seo.php' ) ) - $before ) );
		// Revisión 5 (H1): la reactivación falló, así que en esa pasada Yoast no se importa, ni se retira ni se borra.
		check( installed_now( 'wordpress-seo/wp-seo.php' ) && installed_now( 'wordpress-seo-premium/wp-seo-premium.php' ) && (bool) get_option( Full::SEO_INTENT ), 'Sigue instalado y la intención con su error sigue: ' . ( Full::last( false )['kept']['yoast'] ?? '' ) );
		break;

	case 'seo_intent_plugin_gone':
	case 'seo_intent_activate_fails':
		// Revisión crítica 4 (A; x_intent_plugin_gone): intención pendiente y el dueño borró el plugin (se suelta de la
		// intención) o WordPress no deja activar Premium (se dice y la pasada sigue, sin bucle).
		seo_plugins( YOAST );
		$GLOBALS['t']['rows']['home']    = 'http://example.test';
		$GLOBALS['t']['rows']['siteurl'] = 'http://example.test';
		update_option( 'home', 'http://example.test' );
		$GLOBALS['t']['alien_after_deactivate'] = 'wordpress-seo/wp-seo.php';
		drive();
		$GLOBALS['t']['ext_cache'] = false;
		update_option( 'home', 'http://example.test' );
		if ( 'seo_intent_plugin_gone' === $scenario ) {
			foreach ( array_keys( YOAST ) as $file ) {
				unset( $GLOBALS['t']['plugins'][ $file ] );
				@unlink( WP_PLUGIN_DIR . '/' . $file );
			}
		} else {
			$GLOBALS['t']['fail_activate']['wordpress-seo-premium/wp-seo-premium.php'] = 'licencia vencida';
		}
		$state = request( true, 'clic2' );
		$n     = 1;
		for ( ; $n < 150 && empty( $state['done'] ); $n++ ) {
			$state = request( false, 'clic2' );
		}
		$last = Full::last( false );
		check( ! empty( $state['done'] ) && $n < 120, "El clic 2 termina ({$n} peticiones)." );
		if ( 'seo_intent_plugin_gone' === $scenario ) {
			check( ! get_option( Full::SEO_INTENT ) && (bool) preg_grep( '/ya no está instalado/', (array) $last['notes'] ), 'Lo que ya no existe se suelta de la intención y se dice: ' . json_encode( $last['notes'], JSON_UNESCAPED_UNICODE ) );
		} else {
			check( (bool) preg_grep( '/licencia vencida/', (array) $last['notes'] ), 'Lo que no se pudo activar se dice (y la pasada sigue): ' . json_encode( $last['notes'], JSON_UNESCAPED_UNICODE ) );
			check( installed_now( 'wordpress-seo/wp-seo.php' ) && installed_now( 'wordpress-seo-premium/wp-seo-premium.php' ) && false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'licencia vencida' ), 'Revisión 5 (H1): no se importa, retira ni borra en esa pasada: ' . ( $last['kept']['yoast'] ?? '' ) );
			// El aviso del escritorio dice la causa real cuando la reactivación falló.
			update_option( Full::SEO_INTENT, array( 'network' => false, 'sites' => array(), 'deactivated' => array( 'yoast' => array( 'sites' => array( 1 => array( 'wordpress-seo-premium/wp-seo-premium.php' ) ) ) ), 'rows' => array( 'yoast' => array( 'label' => 'Yoast SEO Premium', 'files' => YOAST ) ), 'at' => time(), 'errors' => array( 'wordpress-seo-premium/wp-seo-premium.php: licencia vencida' ) ) );
			ob_start();
			Full::intent_notice();
			check( false !== strpos( (string) ob_get_clean(), 'licencia vencida' ), 'El aviso dice la causa real.' );
		}
		break;

	case 'seo_no_intent_cron':
		// Revisión crítica 4 (decisión: sin cron; x_cron_midrun y x_cron_alien_writes): a mitad de una pasada sana, con Yoast
		// desactivado, nada lo vuelve a activar por su cuenta ni se programa nada; la pasada termina y lo retira.
		seo_plugins( YOAST );
		$state = request( true );
		for ( $i = 0; $i < 80 && empty( $state['done'] ) && ! in_array( $state['stage'] ?? '', array( 'theme', 'verify' ), true ); $i++ ) {
			$state = request();
		}
		check( ! method_exists( Full::class, 'intent_cron' ) && ! method_exists( Full::class, 'intent_watch' ), 'No hay cron de reactivación.' );
		check( ! preg_grep( '/seo_reactivate/', array_keys( (array) ( $GLOBALS['t']['cron'] ?? array() ) ) ), 'Nada programado para reactivarlo.' );
		for ( $i = 0; $i < 80 && empty( $state['done'] ); $i++ ) {
			$state = request();
		}
		check( ! installed_now( 'wordpress-seo/wp-seo.php' ), 'La pasada termina y lo retira.' );
		break;

	case 'seo_owner_toggles':
		// Revisión crítica 4 (D; x_owner_off_on_purpose): con la intención pendiente, el dueño activa Yoast a mano en Plugins
		// (fuera de un paso de Migrar): la intención se borra y Migrar ya no lo vuelve a activar por su cuenta.
		seo_plugins( YOAST );
		$GLOBALS['t']['rows']['home']    = 'http://example.test';
		$GLOBALS['t']['rows']['siteurl'] = 'http://example.test';
		update_option( 'home', 'http://example.test' );
		$GLOBALS['t']['alien_after_deactivate'] = 'wordpress-seo/wp-seo.php';
		drive();
		$GLOBALS['t']['ext_cache'] = false;
		update_option( 'home', 'http://example.test' );
		check( (bool) get_option( Full::SEO_INTENT ), 'Intención pendiente tras el bloqueo.' );
		Full::plugin_toggled( 'wordpress-seo/wp-seo.php' );
		check( ! get_option( Full::SEO_INTENT ), 'Al tocarlo a mano, la intención se borra.' );
		break;

	case 'seo_intent_stale_cache':
		// Revisión crítica 4 (C): la intención se lee de la base, no de una caché vieja que dice que no existe.
		seo_plugins( YOAST );
		$GLOBALS['t']['rows']['home']    = 'http://example.test';
		$GLOBALS['t']['rows']['siteurl'] = 'http://example.test';
		update_option( 'home', 'http://example.test' );
		$GLOBALS['t']['alien_after_deactivate'] = 'wordpress-seo/wp-seo.php';
		drive();
		$GLOBALS['t']['ext_cache'] = false;
		update_option( 'home', 'http://example.test' );
		// Una caché de objetos persistente (del mismo sitio) que todavía dice que la opción no existe.
		$GLOBALS['t']['ext_cache']                 = true;
		$GLOBALS['t']['stale'][ Full::SEO_INTENT ] = null;
		$state = request( true, 'clic2' );
		for ( $i = 0; $i < 90 && empty( $state['done'] ); $i++ ) {
			$state = request( false, 'clic2' );
		}
		check( position( 'activate:wordpress-seo/wp-seo.php' ) > position( 'ALIEN_ON' ), 'Lo vuelve a activar aunque la caché diga que no hay intención.' );
		break;

	case 'seo_intent_expired':
		// Revisión crítica 4 (A): una intención de hace más de 30 días caduca: no se reactiva nada y se dice.
		seo_plugins( YOAST, false );
		update_option( Full::SEO_INTENT, array( 'network' => false, 'sites' => array(), 'deactivated' => array( 'yoast' => array( 'sites' => array( 1 => array_keys( YOAST ) ) ) ), 'rows' => array( 'yoast' => array( 'label' => 'Yoast SEO', 'files' => YOAST ) ), 'why' => 'x', 'at' => time() - 40 * 86400 ) );
		$state = request( true, 'clic2' );
		for ( $i = 0; $i < 90 && empty( $state['done'] ); $i++ ) {
			$state = request( false, 'clic2' );
		}
		check( ! get_option( Full::SEO_INTENT ) && ! logged( 'activate:wordpress-seo/wp-seo.php' ) && (bool) preg_grep( '/caducó/', (array) Full::last( false )['notes'] ), 'Caduca sin reactivar y se dice: ' . json_encode( Full::last( false )['notes'], JSON_UNESCAPED_UNICODE ) );
		check( installed_now( 'wordpress-seo/wp-seo.php' ) && installed_now( 'wordpress-seo-premium/wp-seo-premium.php' ) && false !== strpos( (string) ( Full::last( false )['kept']['yoast'] ?? '' ), 'caducó' ), 'Revisión 5 (H1): en esa pasada no se importa, retira ni borra: ' . ( Full::last( false )['kept']['yoast'] ?? '' ) );
		break;

	case 'seo_toggle_network':
		// Revisión 5 (H2): en una red, quien activa a mano Yoast en el sitio 1 decide sólo por ese sitio: la intención suelta
		// ese sitio y se queda con el 2; se borra cuando ya no queda nada.
		make_network();
		foreach ( YOAST as $file => $name ) {
			plugin( $file, $name );
		}
		update_site_option( Full::SEO_INTENT, array( 'network' => true, 'sites' => array( 1, 2 ), 'deactivated' => array( 'yoast' => array( 'sites' => array( 1 => array_keys( YOAST ), 2 => array_keys( YOAST ) ) ) ), 'rows' => array( 'yoast' => array( 'label' => 'Yoast SEO', 'files' => YOAST ) ), 'at' => time(), 'errors' => array() ) );
		Full::plugin_toggled( 'wordpress-seo/wp-seo.php', false );
		$intent = (array) get_site_option( Full::SEO_INTENT );
		check( array( 2 ) === array_keys( (array) ( $intent['deactivated']['yoast']['sites'] ?? array() ) ), 'Suelta sólo el sitio 1: ' . json_encode( $intent ) );
		switch_to_blog( 2 );
		Full::plugin_toggled( 'wordpress-seo-premium/wp-seo-premium.php', false );
		restore_current_blog();
		check( false === get_site_option( Full::SEO_INTENT ), 'Sin nada más, la intención se borra.' );
		break;

	case 'yoast_redirect_before_stale':
		// Revisión 5 (H3): la redirección de muestra, con Yoast, llegó de una caché (sin eco): ese sitio no se pudo
		// comprobar y Yoast no se borra.
		seo_plugins( YOAST );
		$GLOBALS['t']['sample_redirect'] = array( 'from' => 'http://example.test/vieja/', 'to' => 'http://example.test/nueva/', 'code' => 301 );
		Front::$redirector = static function ( $url ) {
			return active( 'wordpress-seo/wp-seo.php' ) ? array( 301, 'http://example.test/nueva/', 'stale' ) : array( 301, 'http://example.test/nueva/' );
		};
		drive();
		check( installed_now( 'wordpress-seo/wp-seo.php' ) && false !== strpos( (string) ( Full::last( false )['kept']['yoast'] ?? '' ), 'caché' ), 'No se borra: ' . ( Full::last( false )['kept']['yoast'] ?? '' ) );
		break;

	case 'yoast_500_stale':
		// Revisión crítica 4 (F; x_500_stale): sin Yoast, la categoría da un 504 sin el eco de la comprobación: es un fallo
		// (se reactiva), no una caché.
		function get_terms( $args ) { return 'category' === $args['taxonomy'] ? array( (object) array( 'term_id' => 7 ) ) : array(); }
		function get_term_link( $term ) { return home_url( '/categoria/plantas/' ); }
		seo_plugins( YOAST );
		$inner          = Front::$fetcher;
		Front::$fetcher = static function ( $url ) use ( $inner ) {
			if ( ! in_array( 'wordpress-seo/wp-seo.php', (array) get_blog_option( 1, 'active_plugins' ), true ) && false !== strpos( $url, 'categoria' ) ) {
				return array( 504, '<h1>504 Gateway Time-out</h1>', 'stale' );
			}
			return $inner( $url );
		};
		drive();
		check( active( 'wordpress-seo/wp-seo.php' ) && installed_now( 'wordpress-seo/wp-seo.php' ), 'Se reactiva: ' . ( Full::last( false )['kept']['yoast'] ?? '' ) );
		break;

	case 'seo_unverified_twice':
		// Verificación de 1bb15c4d (x_rm_unverified_twice): sin Rank Math, la portada llega de una caché (sin el eco). No se
		// pudo comprobar: Rank Math queda desactivado, sin borrar, y la intención NO se suelta. En el clic siguiente vuelve a
		// activarse antes de nada, se compara de verdad (con eco) y sólo entonces se borra.
		$inner          = Front::$fetcher;
		Front::$fetcher = static function ( $url ) use ( $inner ) {
			$got = $inner( $url );
			return ! empty( $GLOBALS['t']['stale_without_rm'] ) && ! active( 'seo-by-rank-math/rank-math.php' ) ? array( $got[0], $got[1], 'stale' ) : $got;
		};
		$GLOBALS['t']['stale_without_rm'] = true;
		drive();
		$intent = (array) get_option( Full::SEO_INTENT );
		check( installed_now( 'seo-by-rank-math/rank-math.php' ) && ! active( 'seo-by-rank-math/rank-math.php' ) && false !== strpos( (string) ( Full::last( false )['kept']['rank-math'] ?? '' ), 'caché' ), 'Clic 1: sin comprobar, desactivado y sin borrar: ' . ( Full::last( false )['kept']['rank-math'] ?? '' ) );
		check( isset( $intent['rows']['rank-math'] ), 'Clic 1: con seo_unverified, la intención se queda: ' . json_encode( $intent ) );
		$GLOBALS['t']['stale_without_rm'] = false;
		$state = request( true, 'clic2' );
		for ( $i = 0; $i < 90 && empty( $state['done'] ); $i++ ) {
			$state = request( false, 'clic2' );
		}
		check( 1 <= count( logged( 'activate:seo-by-rank-math' ) ), 'Clic 2: Rank Math vuelve a activarse antes de nada.' );
		check( ! installed_now( 'seo-by-rank-math/rank-math.php' ) && ! get_option( Full::SEO_INTENT ), 'Clic 2: activo al empezar y comparado con eco en esa pasada, se borra: ' . ( Full::last( false )['kept']['rank-math'] ?? '' ) );
		break;

	case 'seo_intent_error_kept':
		// Verificación de 1bb15c4d (x_rm_error_overwrite): Rank Math en la intención no vuelve a activarse (fatal) y Yoast está
		// activo. Retirar Yoast no pisa la intención de Rank Math, y Rank Math no se borra nunca como «residuo».
		update_option( 'active_plugins', array_values( array_diff( (array) get_option( 'active_plugins', array() ), array( 'seo-by-rank-math/rank-math.php' ) ) ) );
		foreach ( YOAST as $file => $name ) {
			plugin( $file, $name );
		}
		update_option( 'active_plugins', array_merge( (array) get_option( 'active_plugins', array() ), array_keys( YOAST ) ) );
		update_option( Full::SEO_INTENT, array( 'network' => false, 'sites' => array(), 'deactivated' => array( 'rank-math' => array( 'sites' => array( 1 => array( 'seo-by-rank-math/rank-math.php' ) ) ) ), 'rows' => array( 'rank-math' => array( 'label' => 'Rank Math SEO', 'files' => array( 'seo-by-rank-math/rank-math.php' => 'Rank Math SEO' ) ) ), 'run' => 'viejo', 'at' => time(), 'errors' => array() ) );
		$GLOBALS['t']['fail_activate']['seo-by-rank-math/rank-math.php'] = 'fatal en la activación';
		foreach ( array( 'clic1', 'clic2' ) as $run ) {
			$state = request( true, $run );
			for ( $i = 0; $i < 90 && empty( $state['done'] ); $i++ ) {
				$state = request( false, $run );
			}
			$intent = (array) get_option( Full::SEO_INTENT );
			check( isset( $intent['rows']['rank-math'], $intent['deactivated']['rank-math'] ), "{$run}: la intención de Rank Math sigue (retirar Yoast no la pisa): " . json_encode( $intent ) );
			check( installed_now( 'seo-by-rank-math/rank-math.php' ) && '' !== (string) ( Full::last( false )['kept']['rank-math'] ?? '' ), "{$run}: Rank Math no se borra: " . ( Full::last( false )['kept']['rank-math'] ?? '' ) );
		}
		break;

	case 'seo_intent_merge':
		// Verificación de 1bb15c4d (x_yoast_seopress_overwrite): Yoast en la intención no vuelve (fatal) y SEOPress está activo.
		// Al retirar SEOPress, put_intent() junta lo nuevo con lo guardado: la intención de Yoast no se pierde.
		seo_plugins( YOAST, false );
		seo_plugins( SEOPRESS );
		update_option( Full::SEO_INTENT, array( 'network' => false, 'sites' => array(), 'deactivated' => array( 'yoast' => array( 'sites' => array( 1 => array_keys( YOAST ) ) ) ), 'rows' => array( 'yoast' => array( 'label' => 'Yoast SEO', 'files' => YOAST ) ), 'run' => 'viejo', 'at' => time(), 'errors' => array() ) );
		$GLOBALS['t']['fail_activate']['wordpress-seo/wp-seo.php']                 = 'fatal';
		$GLOBALS['t']['fail_activate']['wordpress-seo-premium/wp-seo-premium.php'] = 'licencia vencida';
		$state = request( true, 'clic1' );
		for ( $i = 0; $i < 90 && empty( $state['done'] ); $i++ ) {
			$state = request( false, 'clic1' );
		}
		$intent = (array) get_option( Full::SEO_INTENT );
		check( logged( 'deactivate:wp-seopress/seopress.php' ), 'SEOPress se retira en esta pasada.' );
		check( isset( $intent['rows']['yoast'], $intent['deactivated']['yoast'] ) && ! isset( $intent['rows']['seopress'] ), 'La intención de Yoast sigue; la de SEOPress, comprobado, se suelta: ' . json_encode( $intent ) );
		check( installed_now( 'wordpress-seo/wp-seo.php' ) && installed_now( 'wordpress-seo-premium/wp-seo-premium.php' ), 'Yoast no se borra.' );
		break;

	case 'seo_expired_kept':
		// Verificación de 1bb15c4d (x_rm_expired): la intención de Rank Math caducó. Clic 1: se retiene. Clic 2 (ya sin
		// intención): desactivado al empezar la pasada, puede importarse, pero nunca se borra.
		update_option( 'active_plugins', array_values( array_diff( (array) get_option( 'active_plugins', array() ), array( 'seo-by-rank-math/rank-math.php' ) ) ) );
		update_option( Full::SEO_INTENT, array( 'network' => false, 'sites' => array(), 'deactivated' => array( 'rank-math' => array( 'sites' => array( 1 => array( 'seo-by-rank-math/rank-math.php' ) ) ) ), 'rows' => array( 'rank-math' => array( 'label' => 'Rank Math SEO', 'files' => array( 'seo-by-rank-math/rank-math.php' => 'Rank Math SEO' ) ) ), 'run' => 'viejo', 'at' => time() - 40 * 86400, 'errors' => array() ) );
		foreach ( array( 'clic1', 'clic2' ) as $run ) {
			$state = request( true, $run );
			for ( $i = 0; $i < 90 && empty( $state['done'] ); $i++ ) {
				$state = request( false, $run );
			}
			check( installed_now( 'seo-by-rank-math/rank-math.php' ) && ! active( 'seo-by-rank-math/rank-math.php' ) && ! logged( 'activate:seo-by-rank-math' ), "{$run}: Rank Math sigue instalado y desactivado: " . ( Full::last( false )['kept']['rank-math'] ?? '' ) );
		}
		check( false !== strpos( (string) ( Full::last( false )['kept']['rank-math'] ?? '' ), 'bórralo a mano' ), 'Clic 2: el informe lo dice: ' . ( Full::last( false )['kept']['rank-math'] ?? '' ) );
		break;

	case 'seo_residue_alone':
		// Decisión de la verificación de 1bb15c4d: Rank Math instalado y desactivado, sin otro SEO activo. Se importa, pero
		// Migrar sólo borra un SEO activo al empezar la pasada y comparado con eco: queda instalado, con su nota.
		update_option( 'active_plugins', array_values( array_diff( (array) get_option( 'active_plugins', array() ), array( 'seo-by-rank-math/rank-math.php' ) ) ) );
		drive();
		$last = Full::last( false );
		check( '' === $last['failed'] && logged( 'rankmath:start' ), 'Termina e importa: ' . $last['error'] );
		check( installed_now( 'seo-by-rank-math/rank-math.php' ) && false !== strpos( (string) ( $last['kept']['rank-math'] ?? '' ), 'bórralo a mano' ), 'Rank Math queda instalado, con su nota: ' . ( $last['kept']['rank-math'] ?? '' ) );
		check( ! installed_now( 'updraftplus/updraftplus.php' ), 'Lo demás se reemplaza.' );
		break;

	case 'yoast_redirect_stale_twice':
		// Verificación de 1bb15c4d (x_redirect_stale_twice): la redirección de muestra con Yoast llega siempre de una caché.
		// Clic 1: sin comprobar, Yoast desactivado y sin borrar, con la intención guardada. Clic 2: vuelve a activarse antes
		// de nada y, otra vez sin comprobar, no se borra.
		seo_plugins( YOAST );
		$GLOBALS['t']['sample_redirect'] = array( 'from' => 'http://example.test/vieja/', 'to' => 'http://example.test/nueva/', 'code' => 301 );
		Front::$redirector = static function ( $url ) {
			return active( 'wordpress-seo/wp-seo.php' ) ? array( 301, 'http://example.test/nueva/', 'stale' ) : array( 301, 'http://example.test/nueva/' );
		};
		drive();
		$intent = (array) get_option( Full::SEO_INTENT );
		check( installed_now( 'wordpress-seo/wp-seo.php' ) && ! active( 'wordpress-seo/wp-seo.php' ) && isset( $intent['rows']['yoast'] ), 'Clic 1: desactivado, sin borrar y con la intención: ' . json_encode( $intent ) );
		$state = request( true, 'clic2' );
		for ( $i = 0; $i < 90 && empty( $state['done'] ); $i++ ) {
			$state = request( false, 'clic2' );
		}
		check( 1 <= count( logged( 'activate:wordpress-seo/wp-seo.php' ) ), 'Clic 2: Yoast vuelve a activarse antes de nada.' );
		check( installed_now( 'wordpress-seo/wp-seo.php' ) && installed_now( 'wordpress-seo-premium/wp-seo-premium.php' ) && false !== strpos( (string) ( Full::last( false )['kept']['yoast'] ?? '' ), 'caché' ), 'Clic 2: sigue sin comprobar y no se borra: ' . ( Full::last( false )['kept']['yoast'] ?? '' ) );
		break;

	case 'yoast_redirect_before_down':
		// Verificación de 1bb15c4d: con Yoast, la redirección de muestra no responde (fallo de red: HTTP 0). No hay con qué
		// comparar: cuenta como no comprobada y Yoast no se borra.
		seo_plugins( YOAST );
		$GLOBALS['t']['sample_redirect'] = array( 'from' => 'http://example.test/vieja/', 'to' => 'http://example.test/nueva/', 'code' => 301 );
		Front::$redirector = static function ( $url ) {
			return active( 'wordpress-seo/wp-seo.php' ) ? array( 0, '' ) : array( 301, 'http://example.test/otra/' );
		};
		drive();
		check( installed_now( 'wordpress-seo/wp-seo.php' ) && false !== strpos( (string) ( Full::last( false )['kept']['yoast'] ?? '' ), 'no respondió' ), 'No se borra: ' . ( Full::last( false )['kept']['yoast'] ?? '' ) );
		check( isset( ( (array) get_option( Full::SEO_INTENT ) )['rows']['yoast'] ), 'Y la intención se queda para el clic siguiente.' );
		break;

	case 'yoast_network':
		// Red: Yoast y Premium activados en toda la red. En el segundo sitio, su código de Google no es el que hereda de la
		// red DIGITALÍSIMO SEO: Yoast se queda activo en toda la red (no se puede desactivar sólo en un sitio) y no se borra.
		make_network();
		unset( $GLOBALS['t']['plugins']['seo-by-rank-math/rank-math.php'] );
		foreach ( array( 1, 2 ) as $id ) {
			$GLOBALS['t']['options'][ $id ]['active_plugins'] = array();
		}
		foreach ( YOAST as $file => $name ) {
			plugin( $file, $name );
			$GLOBALS['t']['site']['active_sitewide_plugins'][ $file ] = 1;
		}
		$GLOBALS['t']['yoast_after'][2] = array( 'su código de verificación de Google no es el que publica DIGITALÍSIMO SEO (el sitio tiene otro o lo hereda de la red)' );
		drive( 120 );
		$last = Full::last( true );
		check( $last && '' === $last['failed'], 'La red termina: ' . ( $last['error'] ?? '' ) );
		check( logged( 'yoast:gaps:1' ) && logged( 'yoast:gaps:2' ), 'Se importa y se pregunta en cada sitio.' );
		check( isset( $GLOBALS['t']['site']['active_sitewide_plugins']['wordpress-seo/wp-seo.php'], $GLOBALS['t']['site']['active_sitewide_plugins']['wordpress-seo-premium/wp-seo-premium.php'] ) && installed_now( 'wordpress-seo/wp-seo.php' ), 'Yoast y Premium siguen activados en toda la red e instalados.' );
		check( false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'Google' ) && false !== strpos( (string) ( $last['kept']['yoast'] ?? '' ), 'Sitio 2' ), 'El motivo nombra el sitio: ' . ( $last['kept']['yoast'] ?? '' ) );
		break;

	case 'seopress_pro':
		// SEOPress con PRO (fase 2b): mismo camino que Yoast, con su importador.
		seo_plugins( SEOPRESS );
		$state = drive();
		$last  = Full::last( false );
		check( ! empty( $state['done'] ) && '' === $last['failed'] && ! empty( $last['verified'] ), 'Termina sin fallos: ' . ( $last['error'] ?? '' ) );
		check( logged( 'seopress:start' ) && position( 'seopress:gaps:1' ) < position( 'deactivate:wp-seopress-pro/seopress-pro.php' ), 'Importa con el importador de SEOPress y pregunta antes de desactivar.' );
		check( position( 'deactivate:wp-seopress-pro/seopress-pro.php' ) < position( 'deactivate:wp-seopress/seopress.php' ), 'PRO se desactiva antes que SEOPress.' );
		foreach ( array_keys( SEOPRESS ) as $file ) {
			check( ! installed_now( $file ), "Borrado: {$file}" );
		}
		$html = Full::render( false, $last );
		check( false !== strpos( $html, 'SEOPress → DIGITALÍSIMO SEO: 10 datos' ) && false !== strpos( $html, 'Seznam' ), 'El informe dice lo importado y lo que no tiene destino (el negocio local, en cambio, lo retiene: revisión crítica M4).' );
		break;

	case 'seopress_import_fails':
		seo_plugins( SEOPRESS );
		$GLOBALS['t']['seopress_fails'] = true;
		drive();
		$last = Full::last( false );
		check( 'import' === $last['failed'] && false !== strpos( $last['error'], 'SEOPress' ), 'Se detiene en la importación: ' . $last['error'] );
		check( active( 'wp-seopress/seopress.php' ) && active( 'wp-seopress-pro/seopress-pro.php' ), 'SEOPress y PRO siguen activos.' );
		nothing_deleted();
		break;

	case 'seopress_gaps':
		// SEOPress ocultaba todo el sitio de Google y un término tiene canonical propio: se queda activo, sin importar.
		seo_plugins( SEOPRESS );
		update_option( 'seopress_titles_option_name', array( 'seopress_titles_noindex' => '1' ) );
		$GLOBALS['t']['term_canonical'] = true;
		drive();
		$last = Full::last( false );
		$why  = (string) ( $last['kept']['seopress'] ?? '' );
		check( active( 'wp-seopress/seopress.php' ) && installed_now( 'wp-seopress-pro/seopress-pro.php' ) && ! logged( 'seopress:start' ), 'SEOPress sigue activo, sin importar.' );
		check( false !== strpos( $why, 'todo el sitio' ) && false !== strpos( $why, 'canonical' ), 'El informe dice qué no tiene destino: ' . $why );
		break;

	case 'seopress_uninstall_wipes':
		// Con SEOPRESS_UNINSTALL en wp-config.php, su desinstalación borra todos sus datos (y en una red, los de todos los
		// sitios): se importa y se desactiva, pero no se borra.
		define( 'SEOPRESS_UNINSTALL', true );
		seo_plugins( SEOPRESS );
		drive();
		$last = Full::last( false );
		check( '' === $last['failed'] && ! active( 'wp-seopress/seopress.php' ) && installed_now( 'wp-seopress/seopress.php' ) && installed_now( 'wp-seopress-pro/seopress-pro.php' ), 'Desactivado, sin borrar: ' . $last['error'] );
		check( false !== strpos( (string) ( $last['kept']['seopress'] ?? '' ), 'SEOPRESS_UNINSTALL' ), 'Con su motivo: ' . ( $last['kept']['seopress'] ?? '' ) );
		break;

	case 'updraft_remote':
		// UpdraftPlus con destino remoto y respaldos diarios: se desactiva, no se borra, y se avisa de la programación.
		update_option( 'updraft_service', array( 's3' ) );
		update_option( 'updraft_interval', 'daily' );
		drive();
		$last = Full::last( false );
		check( installed_now( 'updraftplus/updraftplus.php' ) && ! active( 'updraftplus/updraftplus.php' ), 'UpdraftPlus queda desactivado, sin borrar.' );
		check( false !== strpos( (string) ( $last['kept']['updraftplus'] ?? '' ), 'destino remoto' ), 'Con su motivo: ' . ( $last['kept']['updraftplus'] ?? '' ) );
		check( (bool) preg_grep( '/daily/', (array) $last['notes'] ), 'Avisa de su programación.' );
		check( false !== strpos( Full::render( false, $last ), 'Desactivado, sin borrar' ), 'El informe lo pone en «Desactivado, sin borrar».' );
		break;

	case 'updraft_unseen':
		// Su historial tiene 3 respaldos y Backups sólo ve 2 en su carpeta: no se borra.
		update_option( 'updraft_backup_history', array( 1 => array(), 2 => array(), 3 => array() ) );
		drive();
		$last = Full::last( false );
		check( installed_now( 'updraftplus/updraftplus.php' ) && false !== strpos( (string) ( $last['kept']['updraftplus'] ?? '' ), 'no ve' ), 'Respaldos que Backups no ve: no se borra (' . ( $last['kept']['updraftplus'] ?? '' ) . ').' );
		break;

	case 'cleanup_crash':
		// La petición muere justo después de borrar Rank Math: el informe no lo pierde ni dice «no se borró nada».
		$GLOBALS['t']['crash_on'] = 'seo-by-rank-math/rank-math.php';
		drive();
		$last = Full::last( false );
		check( 'cleanup' === $last['failed'], 'Se detiene en la limpieza.' );
		check( isset( $last['deleted']['rank-math'], $last['deleted']['element-pack'] ), 'Lo borrado, también lo de la vuelta cortada, queda en el informe: ' . implode( ', ', array_keys( (array) $last['deleted'] ) ) );
		$html = Full::render( false, $last );
		check( false === strpos( $html, 'No se borró nada' ) && false !== strpos( $html, 'Ya se había borrado' ), 'El título no miente sobre lo borrado.' );
		check( empty( $last['deleting'] ), 'Sin borrado en curso pendiente.' );
		break;

	case 'maintenance':
		// Modo mantenimiento: todas las URL dan la misma página. No es comparable: ni tema ni borrado.
		$GLOBALS['t']['maintenance'] = true;
		drive();
		$last = Full::last( false );
		check( ! logged( 'switch_theme' ) && empty( $last['verified'] ), 'Sin portada comparable, no cambia el tema ni verifica.' );
		nothing_deleted();
		break;

	case 'cached':
		// Una caché devuelve el HTML de antes (con Hello) después de cambiar de tema: no es «responde igual».
		$GLOBALS['t']['cached'] = true;
		drive();
		$last = Full::last( false );
		check( empty( $last['verified'] ) && 'hello-elementor' === get_option( 'stylesheet' ), 'La respuesta de caché no verifica, y se vuelve a Hello.' );
		check( (bool) array_filter( (array) $last['verify'], static function ( $r ) { return false !== strpos( (string) $r['reason'], 'caché' ); } ), 'El motivo dice caché.' );
		nothing_deleted();
		break;

	case 'rerun':
		// Primera pasada: la portada no responde igual; no se borra nada y su huella queda de referencia.
		$GLOBALS['t']['break'] = true;
		drive();
		check( empty( Full::last( false )['verified'] ) && Full::baseline( false ), 'Primera pasada sin verificar: queda la referencia.' );
		nothing_deleted();
		// El sitio ya se ve distinto (está a medio migrar): una segunda pasada no puede tomarlo como referencia.
		$GLOBALS['t']['break']   = false;
		$GLOBALS['t']['changed'] = true;
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
		$state = request( true, 'clic2' );
		for ( $i = 0; $i < 80 && empty( $state['done'] ); $i++ ) {
			$state = request();
		}
		$second = Full::last( false );
		check( empty( $second['verified'] ) && (bool) preg_grep( '/primera pasada/', (array) $second['notes'] ), 'La segunda pasada compara con la portada de antes de la primera.' );
		nothing_deleted();
		// Con el sitio como antes, una tercera pasada verifica, borra y retira la referencia.
		$GLOBALS['t']['changed'] = false;
		$state = request( true, 'clic3' );
		for ( $i = 0; $i < 80 && empty( $state['done'] ); $i++ ) {
			$state = request();
		}
		$third = Full::last( false );
		check( ! empty( $third['verified'] ) && ! installed_now( 'seo-by-rank-math/rank-math.php' ) && ! Full::baseline( false ), 'La tercera verifica, borra y retira la referencia: ' . $third['error'] );
		break;

	case 'backup_gone':
		// El respaldo desaparece del almacén antes de la limpieza: no se borra nada.
		drive( 80, 'verify' );
		@unlink( TMP . '/store/backup-1.zip' );
		for ( $i = 0; $i < 40 && get_option( Full::JOB ); $i++ ) {
			request();
		}
		$last = Full::last( false );
		check( false !== strpos( (string) ( $last['kept']['rank-math'] ?? '' ), 'respaldo' ), 'Sin respaldo entero, no se borra: ' . ( $last['kept']['rank-math'] ?? '' ) );
		nothing_deleted();
		break;

	case 'uninstall_file':
		// Element Pack con un uninstall.php propio: su código correría junto al núcleo incluido. No se borra.
		file_put_contents( WP_PLUGIN_DIR . '/bdthemes-element-pack/uninstall.php', '<?php' );
		drive();
		$last = Full::last( false );
		check( installed_now( 'bdthemes-element-pack/bdthemes-element-pack.php' ) && false !== strpos( (string) ( $last['kept']['element-pack'] ?? '' ), 'desinstalación' ), 'Element Pack con uninstall.php no se borra.' );
		check( ! installed_now( 'seo-by-rank-math/rank-math.php' ), 'Lo demás sí.' );
		break;

	case 'slow_boot':
		// Un servidor lento: WordPress tarda 5 s en arrancar cada petición. El importador de Rank Math igual corre.
		$GLOBALS['t']['slow_boot'] = true;
		drive( 60 );
		$last = Full::last( false );
		check( $last && '' === $last['failed'] && ! installed_now( 'seo-by-rank-math/rank-math.php' ), 'Con un arranque lento la migración termina (antes el importador no corría nunca).' );
		break;

	case 'verify_crash':
		// La comprobación falla con el tema ya cambiado: la tarea se detiene y vuelve a Hello (no deja el tema sin comprobar).
		$GLOBALS['t']['verify_throws'] = true;
		drive();
		$last = Full::last( false );
		check( 'verify' === $last['failed'] && 'hello-elementor' === get_option( 'stylesheet' ) && ! empty( $last['theme'][1]['reverted'] ), 'Fallo en la comprobación: vuelve a Hello (' . get_option( 'stylesheet' ) . ').' );
		nothing_deleted();
		break;

	case 'alien_cache':
		// Incidente del 2026-11-20: la caché de objetos compartida da el `home` de otro sitio. Migrar no empieza ni toca nada.
		$GLOBALS['t']['ext_cache']       = true;
		$GLOBALS['t']['rows']['home']    = 'http://example.test';
		$GLOBALS['t']['rows']['siteurl'] = 'http://example.test';
		update_option( 'home', 'https://digitalisimo.lat' );
		update_option( 'siteurl', 'https://digitalisimo.lat' );
		$plugins = get_option( 'active_plugins' );
		$state   = request( true );
		$refused = (string) ( $state['refused'] ?? '' );
		check( ! empty( $state['idle'] ) && false !== strpos( $refused, 'La caché de objetos de este servidor está devolviendo datos de otro sitio (digitalisimo.lat); define WP_CACHE_KEY_SALT por sitio o usa una base de caché distinta, y vuelve a pulsar Migrar.' ), 'Con la caché de otro sitio, Migrar no empieza y lo explica: ' . $refused );
		check( ! logged( 'install:' ) && ! logged( 'activate:' ) && ! logged( 'switch_theme' ) && ! get_option( Full::JOB ) && $plugins === get_option( 'active_plugins' ) && empty( $GLOBALS['t']['cron'] ), 'Con la caché de otro sitio no se escribe nada (ni plugins, ni tema, ni cron).' );
		// Corregida la caché, el mismo clic empieza.
		update_option( 'home', 'http://example.test' );
		update_option( 'siteurl', 'http://example.test' );
		$state = request( true, 'clic2' );
		check( empty( $state['refused'] ) && get_option( Full::JOB ), 'Con la caché corregida, Migrar empieza.' );
		break;

	case 'alien_cache_midway':
		// La caché empieza a dar otro sitio a mitad de la tarea (tras instalar Elements, antes de activarlo): Migrar se
		// detiene justo antes de activate_plugin() y no escribe nada más.
		$GLOBALS['t']['rows']['home']       = 'http://example.test';
		$GLOBALS['t']['rows']['siteurl']    = 'http://example.test';
		$GLOBALS['t']['collide_on_install'] = 'digitalisimo-elements';
		update_option( 'home', 'http://example.test' );
		$theme = get_option( 'stylesheet' );
		$state = drive();
		$mark  = (int) ( $GLOBALS['t']['collided_at'] ?? 0 );
		$after = array_slice( $GLOBALS['t']['log'], $mark );
		$wrote = array_values( array_filter( $after, static function ( $line ) {
			return 0 === strpos( $line, 'install:' ) || 0 === strpos( $line, 'activate:' ) || 0 === strpos( $line, 'deactivate' ) || 0 === strpos( $line, 'switch_theme' ) || 0 === strpos( $line, 'delete' );
		} ) );
		$last = Full::last( false );
		check( $mark > 0 && ! $wrote && ! in_array( ELEMENTS, (array) get_option( 'active_plugins' ), true ) && $theme === get_option( 'stylesheet' ), 'Tras el choque no se activa, desactiva, borra ni cambia el tema: ' . implode( ', ', $wrote ) );
		check( ! empty( $state['done'] ) && $last && 'install' === $last['failed'] && ! empty( $last['blocked'] ) && false !== strpos( (string) $last['error'], 'digitalisimo.lat' ) && ! get_option( Full::JOB ), 'El informe dice que la caché da otro sitio y la tarea termina: ' . ( $last['error'] ?? '' ) );
		break;

	case 'plugin_update_reactivates':
		// Revisión adversarial A1: Plugin_Upgrader::upgrade() desactiva el plugin antes de sustituirlo. update_plugin() lo
		// deja activo como estaba, en el sitio y en toda la red, y si no puede, lo dice sin culpar a la Release.
		plugin( SEO, 'DIGITALÍSIMO SEO' );
		$GLOBALS['t']['plugins'][ SEO ]['Version'] = '1.0.200';
		update_option( 'active_plugins', array_merge( (array) get_option( 'active_plugins', array() ), array( SEO ) ) );
		$r = Packages::update_plugin( 'digitalisimo-seo' );
		check( ! is_wp_error( $r ) && 'updated' === $r['action'] && active( SEO ) && logged( 'upgrader_deactivate:' . SEO ), 'Actualizado y otra vez activo en el sitio: ' . json_encode( is_wp_error( $r ) ? $r->get_error_message() : $r ) );
		// En una red, activo en toda la red: vuelve a toda la red.
		$GLOBALS['t']['multisite'] = true;
		$GLOBALS['t']['plugins'][ SEO ]['Version'] = '1.0.200';
		update_option( 'active_plugins', array_values( array_diff( (array) get_option( 'active_plugins', array() ), array( SEO ) ) ) );
		$GLOBALS['t']['site']['active_sitewide_plugins'][ SEO ] = time();
		$r = Packages::update_plugin( 'digitalisimo-seo' );
		check( ! is_wp_error( $r ) && isset( $GLOBALS['t']['site']['active_sitewide_plugins'][ SEO ] ) && ! active( SEO ), 'En una red vuelve a toda la red (no sólo al sitio).' );
		// Revisión adversarial H9: activo en el sitio y en la red, vuelve a los dos.
		$GLOBALS['t']['plugins'][ SEO ]['Version'] = '1.0.200';
		update_option( 'active_plugins', array_merge( (array) get_option( 'active_plugins', array() ), array( SEO ) ) );
		$r = Packages::update_plugin( 'digitalisimo-seo' );
		check( ! is_wp_error( $r ) && isset( $GLOBALS['t']['site']['active_sitewide_plugins'][ SEO ] ) && active( SEO ), 'Activo en el sitio y en la red: vuelve a los dos.' );
		update_option( 'active_plugins', array_values( array_diff( (array) get_option( 'active_plugins', array() ), array( SEO ) ) ) );
		// Inactivo: se queda inactivo.
		unset( $GLOBALS['t']['site']['active_sitewide_plugins'][ SEO ] );
		$GLOBALS['t']['plugins'][ SEO ]['Version'] = '1.0.200';
		$r = Packages::update_plugin( 'digitalisimo-seo' );
		check( ! is_wp_error( $r ) && ! isset( $GLOBALS['t']['site']['active_sitewide_plugins'][ SEO ] ) && ! active( SEO ), 'Uno inactivo sigue inactivo.' );
		// No se puede volver a activar: el motivo real.
		$GLOBALS['t']['multisite'] = false;
		$GLOBALS['t']['plugins'][ SEO ]['Version'] = '1.0.200';
		update_option( 'active_plugins', array_merge( (array) get_option( 'active_plugins', array() ), array( SEO ) ) );
		$GLOBALS['t']['fail_activate'][ SEO ] = 'Error fatal al activarlo';
		$r = Packages::update_plugin( 'digitalisimo-seo' );
		check( is_wp_error( $r ) && 'digitalisimo_migration_reactivate' === $r->get_error_code() && false !== strpos( $r->get_error_message(), 'Error fatal al activarlo' ) && false === strpos( $r->get_error_message(), 'Release' ), 'Sin poder reactivarlo, el motivo real: ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'sin error' ) );
		break;

	case 'orphan_job':
		// Revisión adversarial (bajo): la tarea que quedó huérfana en digitalisimo.lat (de otra versión, sin pasar del
		// respaldo) no se retoma con su versión y sus permisos de entonces, y una referencia de la portada vieja no se usa.
		update_option( Full::JOB, array( 'version' => '1.0.32', 'stage' => 'plan', 'started' => time() - 3600, 'updated' => time() - 3600 ) + Full::fresh( false, 'viejo' ) );
		check( null === Full::load( false ) && false === get_option( Full::JOB ), 'Tarea huérfana de otra versión que no pasó del respaldo: se descarta.' );
		update_option( Full::JOB, array( 'stage' => 'backup', 'updated' => time() - 3 * 86400 ) + Full::fresh( false, 'quieta' ) );
		check( null === Full::load( false ), 'Una tarea quieta hace días en el respaldo: también.' );
		update_option( Full::JOB, array( 'version' => '1.0.32', 'stage' => 'content', 'updated' => time() - 3 * 86400, 'activated' => array( 'digitalisimo-elements' ) ) + Full::fresh( false, 'amedias' ) );
		check( 'amedias' === ( Full::load( false )['run'] ?? '' ), 'Una que ya cambió algo se retoma (no se abandona a medias).' );
		delete_option( Full::JOB );
		// Revisión adversarial H6: la referencia de la portada se conserva entre versiones y días («falla, actualizo y
		// reintento»); sólo deja de valer cuando una pasada posterior terminó verificada.
		// Revisión adversarial NUEVA 3: la del 19-nov de digitalisimo.lat (de una versión anterior) no se usa; una de esta
		// versión de una pasada que dejó el sitio a medias sí, hasta una pasada verificada; una que no lo dejó alterado, no.
		update_option( Full::BASELINE, array( 'started' => 1763604000, 'checks' => array( array( 1, 'http://example.test/' ) ) ) );
		update_option( Full::LAST, array( 'started' => 1763604000, 'verified' => false, 'run' => 'm19nov' ) );
		check( null === Full::baseline( false ) && false === get_option( Full::BASELINE ), 'La referencia del 19-nov (sin la marca de sitio alterado) se descarta: se toma la del sitio de ahora.' );
		update_option( Full::BASELINE, array( 'started' => 1763604000, 'version' => '1.0.27', 'altered' => true, 'checks' => array( array( 1, 'http://example.test/' ) ) ) );
		check( null !== Full::baseline( false ), 'De una pasada que dejó el sitio a medias: vale, también con otra versión y otro día («falla, actualizo y reintento»).' );
		update_option( Full::BASELINE, array( 'started' => 1763604000, 'version' => DIGITALISIMO_MIGRATION_VERSION, 'altered' => false, 'checks' => array( array( 1, 'http://example.test/' ) ) ) );
		check( null === Full::baseline( false ), 'De una pasada que no alteró el sitio: no.' );
		update_option( Full::BASELINE, array( 'started' => 1763604000, 'version' => DIGITALISIMO_MIGRATION_VERSION, 'altered' => true, 'checks' => array( array( 1, 'http://example.test/' ) ) ) );
		update_option( Full::LAST, array( 'started' => 1763690000, 'verified' => true, 'run' => 'm20nov' ) );
		check( null === Full::baseline( false ) && false === get_option( Full::BASELINE ), 'Tras una pasada posterior verificada, se retira.' );
		break;

	case 'stale_cache':
		// Caso real de digitalisimo.lat (2026-11-23): el informe «completado» de una pasada del 19-nov (Migración 1.0.32: el
		// hijo de Hello se quedaba, «cámbialo en Apariencia») y una caché de objetos persistente que, tras peticiones que
		// trabajaron sin escribir en ella (Digitalisimo_Cache_Salt::bypass()), sigue diciendo que la tarea no existe
		// (`notoptions`). Pulsar Migrar debe hacer una pasada nueva entera (respaldo nuevo, tema propio, el PHP del hijo
		// activo) y sustituir el informe viejo; antes, el segundo paso no veía la tarea, contestaba «terminado» y la
		// pantalla volvía a pintar el informe del 19-nov.
		$GLOBALS['t']['ext_cache'] = true;
		$GLOBALS['t']['db_layer']  = true;
		foreach ( array( 'home', 'siteurl', 'active_plugins', 'template', 'stylesheet' ) as $k ) {
			update_option( $k, get_option( $k, 'http://example.test' ) ); // También en la base.
		}
		update_option( 'home', 'http://example.test' );
		update_option( 'siteurl', 'http://example.test' );
		child_theme( 'hello-hijo', 'Hello Hijo', PHP_CHILD );
		$GLOBALS['t']['child_sheet'] = 'hello-hijo';
		$GLOBALS['t']['carry']       = true;
		tools_auto();
		$old_reason = 'El sitio usa un tema hijo de Hello («Hello Hijo»): su CSS y su PHP no se trasladan solos (el PHP va al editor de fragmentos de DIGITALÍSIMO Tools). Se queda; cámbialo en Apariencia cuando los hayas pasado.';
		$old        = array(
			'v' => 1, 'version' => '1.0.32', 'network' => false, 'run' => 'm19nov', 'started' => 1763604000, 'updated' => 1763604600, 'finished' => 1763604600,
			'user' => 1, 'caps' => Full::caps( false ), 'stage' => 'finish', 'done' => true, 'failed' => '', 'error' => '', 'attempts' => 0, 'cursor' => 0,
			'changed_at' => 0, 'plan' => array( 'rows' => array(), 'needs' => array( 'digitalisimo-backups', 'digitalisimo-elements' ), 'theme' => array() ), 'sites' => array(),
			'backup' => array( 'job' => 'j1', 'file' => 'digitalisimo-backup-digitalisimo-lat-20261119-200445-abc.zip', 'size' => 1048576, 'sha256' => str_repeat( 'a', 64 ), 'ok' => true ),
			'installed' => array(), 'activated' => array(), 'content' => array(), 'imports' => array(), 'retired' => array(),
			'theme' => array( 1 => array( 'from' => 'hello-hijo', 'name' => 'Hello Hijo', 'hello' => true, 'child' => true, 'own' => false, 'safe' => false, 'switched' => false, 'reason' => $old_reason ) ),
			'verify' => array(), 'deleted' => array(), 'kept' => array(), 'notes' => array(),
		);
		update_option( Full::LAST, $old );
		check( false !== strpos( Full::render( false, Full::last( false ) ), 'cámbialo en Apariencia' ), 'De partida, la pantalla pinta el informe del 19-nov.' );
		$GLOBALS['t']['stale'][ Full::JOB ] = null; // La caché persistente: «la tarea no existe», y nadie la corrige.
		$state = request( true, 'clicnuevo' );
		check( ! empty( $state['stage'] ) && empty( $state['done'] ), 'El clic empieza una pasada nueva: ' . json_encode( array_intersect_key( $state, array_flip( array( 'stage', 'idle', 'done' ) ) ) ) );
		for ( $i = 0; $i < 80 && empty( $state['done'] ); $i++ ) {
			$state = request( false, 'clicnuevo' );
			$resp  = Full::response( false, $state );
			if ( ! empty( $resp['done'] ) && empty( $state['done'] ) ) {
				break; // Lo que veía la pantalla: «terminado» con el informe de antes.
			}
		}
		$last = Full::last( false );
		check( ! empty( $state['done'] ) && 'clicnuevo' === ( $last['run'] ?? '' ), 'La pasada nueva termina y su informe sustituye al del 19-nov (última: ' . ( $last['run'] ?? '' ) . ').' );
		check( ! empty( $last['backup']['ok'] ) && 'digitalisimo-backup-digitalisimo-lat-20261119-200445-abc.zip' !== $last['backup']['file'], 'Con un respaldo nuevo: ' . ( $last['backup']['file'] ?? '' ) );
		check( 'digitalisimo-theme' === get_option( 'stylesheet' ) && ! empty( $last['verified'] ) && ! empty( $GLOBALS['t']['snippet_on'] ), 'Y el tema cambia, con el PHP del hijo activo en Tools y la portada verificada: ' . json_encode( $last['theme'][1] ?? array(), JSON_UNESCAPED_UNICODE ) );
		check( false === strpos( Full::render( false, $last ), 'Apariencia' ), 'El informe nuevo no pide cambiar el tema a mano.' );
		break;

	case 'lost_click':
		// Un paso de un clic cuya pasada no está guardada (ni en marcha ni como la última): no se contesta «terminado» con el
		// informe de otra pasada; Full::ajax() lo dice.
		update_option( Full::LAST, array( 'stage' => 'finish', 'done' => true, 'started' => 1 ) + Full::fresh( false, 'm19nov' ) );
		$state = request( false, 'clicperdido' );
		check( ! empty( $state['lost'] ) && ! empty( $state['idle'] ), 'Se reconoce como perdido: ' . json_encode( $state ) );
		$state = request( false, 'm19nov' );
		check( empty( $state['lost'] ) && ! empty( Full::response( false, $state )['done'] ), 'El paso del clic de la última pasada sí recibe su informe.' );
		$state = request( false, '' );
		check( empty( $state['lost'] ) && ! empty( Full::response( false, $state )['done'] ), 'Sin clic (la pantalla que se vuelve a abrir, el cron), la última pasada.' );
		check( false === strpos( Full::LOST, 'vuelve a pulsar' ), 'El aviso no da el informe viejo por bueno.' );
		break;

	case 'done_job':
		// Una tarea guardada como terminada en la opción de la tarea en marcha (versión anterior, o una petición que murió entre
		// guardar el informe y borrar la tarea): no está en marcha, pasa a ser la última y no estorba al clic siguiente.
		update_option( Full::JOB, array( 'run' => 'viejo', 'stage' => 'finish', 'done' => true, 'started' => 10 ) );
		check( null === Full::load( false ) && 'viejo' === ( Full::last( false )['run'] ?? '' ) && false === get_option( Full::JOB ), 'La tarea terminada pasa a última y deja de estar en marcha.' );
		update_option( Full::JOB, array( 'run' => 'viejo2', 'stage' => 'finish', 'done' => true, 'started' => 5 ) );
		check( null === Full::load( false ) && 'viejo' === ( Full::last( false )['run'] ?? '' ), 'Una más antigua que la última no la pisa.' );
		update_option( Full::JOB, array( 'run' => 'viejo3', 'stage' => 'finish', 'done' => true, 'started' => 20 ) );
		$state = drive();
		check( ! empty( $state['done'] ) && 'clic1' === ( Full::last( false )['run'] ?? '' ) && '' === Full::last( false )['failed'], 'El clic hace una pasada nueva entera: ' . ( Full::last( false )['error'] ?? '' ) );
		break;

	case 'old_wp':
		// WordPress 6.6 con Elements (6.8) por instalar: Migrar no empieza ni toca nada.
		$GLOBALS['wp_version'] = '6.6.2';
		$state = request( true );
		check( ! empty( $state['idle'] ) && false !== strpos( (string) ( $state['refused'] ?? '' ), '6.8' ) && ! logged( 'install:' ) && ! get_option( Full::JOB ), 'Con WordPress anterior al que piden los paquetes, no empieza: ' . ( $state['refused'] ?? '' ) );
		break;

	case 'network':
		make_network();
		drive( 120 );
		$last = Full::last( true );
		check( $last && '' === $last['failed'] && ! empty( $last['verified'] ), 'La red termina verificada: ' . ( $last['error'] ?? '' ) );
		check( in_array( 'activate:' . ELEMENTS . ':red', $GLOBALS['t']['log'], true ) && in_array( 'activate:' . SEO . ':red', $GLOBALS['t']['log'], true ), 'Los plugins DIGITALÍSIMO se activan en toda la red.' );
		check( in_array( 'network_enable_theme:digitalisimo-theme', $GLOBALS['t']['log'], true ) && 'digitalisimo-theme' === get_blog_option( 1, 'stylesheet' ) && 'digitalisimo-theme' === get_blog_option( 2, 'stylesheet' ), 'El tema propio se habilita en la red y se activa en los dos sitios.' );
		check( 4 === count( $last['verify'] ), 'Portada y una página de cada sitio comparadas (' . count( $last['verify'] ) . ').' );
		foreach ( array( 'bdthemes-element-pack/bdthemes-element-pack.php', 'seo-by-rank-math/rank-math.php', 'updraftplus/updraftplus.php', 'elementor/elementor.php' ) as $file ) {
			check( ! installed_now( $file ), "Borrado en la red: {$file}" );
		}
		check( ! isset( $GLOBALS['t']['themes']['hello-elementor'] ), 'Hello se borra cuando ningún sitio lo usa.' );
		check( 'done' === ( $GLOBALS['t']['options'][2]['rm_job']['status'] ?? '' ) && 'done' === ( $GLOBALS['t']['options'][1]['rm_job']['status'] ?? '' ), 'Rank Math se importa en cada sitio.' );
		check( ! get_site_option( Full::BASELINE ) , 'Verificada la red, no queda referencia de portada.' );
		break;
}

if ( $GLOBALS['problems'] ) {
	echo "FALLA [{$scenario}]\n  - " . implode( "\n  - ", $GLOBALS['problems'] ) . "\n";
	exit( 1 );
}
echo "ok [{$scenario}]\n";
