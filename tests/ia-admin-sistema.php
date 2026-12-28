<?php
/**
 * IA Tools · el Asistente hace el mantenimiento de WordPress (`digitalisimo-ia/admin-system`; mandato del dueño del
 * 2026-12-27, D-0072). Sin WordPress, sin red y con el modelo simulado (los actualizadores del núcleo también van
 * simulados: aquí se comprueba qué se les pide y qué se hace con lo que contestan):
 *   S1  va en el grupo a pedido «sistema» (no viaja en cada petición), el MCP del sitio la ofrece y su prefijo de
 *       errores cuenta como «no se aplicó» sólo en los 4xx;
 *   S2  updates sólo lee y resume todo: WordPress, complementos, temas, traducciones, lo que se actualiza solo, si el
 *       sitio deja instalar y dónde se sube un .zip; refresh vuelve a revisar;
 *   S3  borrar un complemento: casilla siempre, la tarjeta dice si se van sus datos, SIN casilla no se borra nada;
 *   S4  lo que nunca se borra (protegidos, activo, tema en uso y su tema base) se niega sin tarjeta; claves desconocidas;
 *   S5  DISALLOW_FILE_MODS y un servidor que pide FTP se dicen en llano como ajuste del sitio;
 *   S6  borrar un tema sin uso, con el aviso de los que dependen de él;
 *   S7  un borrado que falla es 500 (nunca «no se aplicó»);
 *   S8  actualizaciones automáticas: tarjeta sencilla y sellada, deshacer deja la lista idéntica, lo fijado se dice;
 *   S9  actualizar WordPress: sin casilla no corre el actualizador, con casilla sí; al día no cambia nada; sin permiso;
 *   S10 traducciones;
 *   S11 todo lo pendiente: lista completa con versiones, orden, falla parcial y lo que no se incluye;
 *   S12 por el MCP externo, cada acción irreversible primero devuelve el aviso y un código sin hacer nada;
 *   S13 en una red no se borra lo que usa otro sitio, ni cuando hay demasiados para comprobarlo;
 *   S14 una constante que fija las actualizaciones de WordPress se respeta;
 *   S15 borrar un complemento se lleva su carpeta entera: si ahí hay otro activo o protegido se niega, y si no, la
 *       tarjeta nombra a todos los que se van;
 *   S16 no se borra el complemento que otros necesitan (como el escritorio).
 * Falla con el código de 1019e04f (la herramienta no existe). Uso: php tests/ia-admin-sistema.php
 */
$admin = array( 'system' );
require __DIR__ . '/ia-assistant-agent/admin.php';

define( 'DIGITALISIMO_CHATBOT_FILE', '/srv/sitio/wp-content/plugins/digitalisimo.chatbot/digitalisimo-chatbot.php' );
$GLOBALS['wp_version'] = '7.2';
$GLOBALS['users'][1]['caps'] = array_merge( $GLOBALS['users'][1]['caps'], array( 'update_core', 'update_plugins', 'update_themes', 'update_languages', 'delete_plugins', 'delete_themes', 'install_plugins', 'install_themes', 'activate_plugins' ) );
function wp_get_wp_version() { return $GLOBALS['wp_version']; }
function has_filter( $hook, $cb = false ) { return ! empty( $GLOBALS['hooks'][ $hook ] ); }
function network_admin_url( $p = '' ) { return 'https://sitio.test/wp-admin/network/' . $p; }

/* ---------------- Complementos y temas instalados ---------------- */
$GLOBALS['plugins'] = array(
	'digitalisimo.chatbot/digitalisimo-chatbot.php' => array( 'Name' => 'DIGITALÍSIMO IA Tools', 'Version' => '1.0.92' ),
	'constructor-propio/principal.php'               => array( 'Name' => 'DIGITALÍSIMO Elements', 'Version' => '4.3.0.216' ),
	'tienda-facil/tienda-facil.php'                  => array( 'Name' => 'Tienda Fácil', 'Version' => '9.1.0' ),
	'formularios/formularios.php'                    => array( 'Name' => 'Formularios de Contacto', 'Version' => '5.9' ),
	'galeria/galeria.php'                            => array( 'Name' => 'Galería Bonita', 'Version' => '2.0' ),
	'reloj/reloj.php'                                => array( 'Name' => 'Reloj Mundial', 'Version' => '0.4' ),
);
$GLOBALS['active']         = array( 'digitalisimo.chatbot/digitalisimo-chatbot.php', 'constructor-propio/principal.php', 'tienda-facil/tienda-facil.php' );
$GLOBALS['network_active'] = array();
$GLOBALS['uninstallable']  = array( 'galeria/galeria.php', 'formularios/formularios.php' );
$GLOBALS['delete_calls']   = array();
function get_plugins() { return $GLOBALS['plugins']; }
function plugin_basename( $file ) { return implode( '/', array_slice( explode( '/', $file ), -2 ) ); }
function is_plugin_active( $f ) { return in_array( $f, $GLOBALS['active'], true ) || in_array( $f, $GLOBALS['network_active'], true ); }
function is_plugin_active_for_network( $f ) { return in_array( $f, $GLOBALS['network_active'], true ); }
function is_uninstallable_plugin( $f ) { return in_array( $f, $GLOBALS['uninstallable'], true ); }
// Como el núcleo: true si se borró, un error si no pudo con alguno (y entonces sigue instalado).
function delete_plugins( $files ) {
	$GLOBALS['delete_calls'][] = array( 'plugin', $files );
	if ( ! empty( $GLOBALS['delete_fails'] ) ) return new WP_Error( 'could_not_remove_plugin', 'Could not fully remove the plugin.' );
	// Como el real: un complemento en su carpeta se va con la carpeta entera, y con todo lo que haya en ella.
	foreach ( $files as $f ) if ( empty( $GLOBALS['delete_lies'] ) ) foreach ( array_keys( $GLOBALS['plugins'] ) as $k ) if ( $k === $f || ( '.' !== dirname( $f ) && dirname( $k ) === dirname( $f ) ) ) unset( $GLOBALS['plugins'][ $k ] );
	return true;
}
// Como WP_Plugin_Dependencies: quién declara que necesita a quién (por la carpeta), sin salir a la red.
class WP_Plugin_Dependencies {
	public static function initialize() { $GLOBALS['deps_init'] = ( $GLOBALS['deps_init'] ?? 0 ) + 1; }
	public static function get_dependents( $slug ) { $out = array(); foreach ( $GLOBALS['requires'] ?? array() as $file => $slugs ) if ( in_array( $slug, $slugs, true ) && isset( $GLOBALS['plugins'][ $file ] ) ) $out[] = $file; return $out; }
	public static function has_dependents( $file ) { return (bool) self::get_dependents( dirname( $file ) ); }
	public static function has_circular_dependency( $file ) { return ! empty( $GLOBALS['circular'] ); }
}
class WP_Theme {
	public $slug; public $data;
	public function __construct( $slug, $data ) { $this->slug = $slug; $this->data = $data; }
	public function get( $k ) { return $this->data[ $k ] ?? ''; }
	public function exists() { return null !== $this->data; }
}
$GLOBALS['themes'] = array(
	'clasico'      => new WP_Theme( 'clasico', array( 'Name' => 'Clásico', 'Version' => '1.0' ) ),
	'moderno'      => new WP_Theme( 'moderno', array( 'Name' => 'Moderno', 'Version' => '3.1' ) ),
	'moderno-hijo' => new WP_Theme( 'moderno-hijo', array( 'Name' => 'Moderno a la Medida', 'Version' => '1.0', 'Template' => 'moderno' ) ),
	'viejo'        => new WP_Theme( 'viejo', array( 'Name' => 'Viejo', 'Version' => '0.9' ) ),
);
$GLOBALS['stylesheet'] = 'clasico';
function wp_get_themes() { return $GLOBALS['themes']; }
function wp_get_theme( $s = null ) { $s = null === $s ? $GLOBALS['stylesheet'] : $s; return $GLOBALS['themes'][ $s ] ?? new WP_Theme( $s, null ); }
function get_stylesheet() { return $GLOBALS['stylesheet']; }
function get_template() { $t = $GLOBALS['themes'][ $GLOBALS['stylesheet'] ]->get( 'Template' ); return '' !== $t ? $t : $GLOBALS['stylesheet']; }
function delete_theme( $slug ) {
	$GLOBALS['delete_calls'][] = array( 'theme', $slug );
	if ( ! empty( $GLOBALS['delete_fails'] ) ) return new WP_Error( 'could_not_remove_theme', 'Could not fully remove the theme.' );
	unset( $GLOBALS['themes'][ $slug ] );
	return true;
}

/* ---------------- Lo que el sitio deja hacer ---------------- */
function wp_is_file_mod_allowed( $context ) { return empty( $GLOBALS['no_file_mods'] ); }
function get_filesystem_method( $args = array(), $context = '', $relaxed = false ) { $GLOBALS['fs_asked'][] = array( $context, $relaxed ); return $GLOBALS['fs_method'] ?? 'direct'; }
// Como el núcleo: los datos de acceso guardados en el servidor, o false tras imprimir el formulario que los pide.
function request_filesystem_credentials( $url, $type = '', $error = false, $context = '', $extra = null, $relaxed = false ) { if ( ! empty( $GLOBALS['fs_stored'] ) ) return array( 'hostname' => 'localhost' ); echo '<form>FTP</form>'; return false; }
function wp_is_auto_update_enabled_for_type( $type ) { return empty( $GLOBALS['auto_off'] ); }
function wp_is_auto_update_forced_for_item( $type, $update, $item ) { return apply_filters( "auto_update_{$type}", $update, $item ); }
class WP_Automatic_Updater { public function is_disabled() { return ! empty( $GLOBALS['auto_off'] ); } }
function get_sites( $args = array() ) { return array_slice( $GLOBALS['sites'], 0, $args['number'] ?? 100 ); }
function get_blog_option( $id, $k, $d = false ) { return $GLOBALS['blog_options'][ $id ][ $k ] ?? $d; }

/* ---------------- Lo pendiente y los actualizadores del núcleo, simulados ---------------- */
$GLOBALS['site_transients'] = array();
function get_site_transient( $k ) { return $GLOBALS['site_transients'][ $k ] ?? false; }
function set_site_transient( $k, $v ) { $GLOBALS['site_transients'][ $k ] = $v; return true; }
function get_core_updates( $options = array() ) { $t = get_site_transient( 'update_core' ); return isset( $t->updates ) && is_array( $t->updates ) ? $t->updates : false; }
function wp_get_translation_updates() { $out = array(); foreach ( array( 'update_core', 'update_plugins', 'update_themes' ) as $k ) { $t = get_site_transient( $k ); foreach ( (array) ( $t->translations ?? array() ) as $tr ) $out[] = (object) $tr; } return $out; }
function wp_version_check( $extra = array(), $force = false ) { $GLOBALS['checks_run'][] = array( 'core', $force ); }
function wp_update_plugins() { $GLOBALS['checks_run'][] = array( 'plugins', get_site_transient( 'update_plugins' )->last_checked ?? null ); }
function wp_update_themes() { $GLOBALS['checks_run'][] = array( 'themes', get_site_transient( 'update_themes' )->last_checked ?? null ); }
$core_item = function ( $response, $version, $extra = array() ) { return (object) array_merge( array( 'response' => $response, 'current' => $version, 'version' => $version, 'locale' => 'es_MX', 'php_version' => '7.4', 'packages' => (object) array( 'full' => 'https://downloads.wordpress.org/release/es_MX/wordpress-' . $version . '.zip', 'partial' => false, 'new_bundled' => false, 'no_content' => false, 'rollback' => false ) ), $extra ); };
$pending   = function () use ( $core_item ) {
	$GLOBALS['wp_version'] = '7.2';
	$GLOBALS['plugins']['tienda-facil/tienda-facil.php']['Version'] = '9.1.0';
	$GLOBALS['plugins']['formularios/formularios.php']['Version']   = '5.9';
	$GLOBALS['themes']['clasico']->data['Version']                  = '1.0';
	$GLOBALS['site_transients']['update_core']    = (object) array( 'last_checked' => time() - 3600, 'updates' => array( $core_item( 'upgrade', '7.3' ), $core_item( 'autoupdate', '7.2.1' ) ), 'translations' => array( array( 'type' => 'core', 'slug' => 'default', 'language' => 'es_MX', 'version' => '7.2', 'package' => 'https://downloads.wordpress.org/translation/core/7.2/es_MX.zip' ) ) );
	$GLOBALS['site_transients']['update_plugins'] = (object) array( 'last_checked' => time() - 3600, 'response' => array(
		'tienda-facil/tienda-facil.php' => (object) array( 'new_version' => '9.3.0', 'package' => 'https://downloads.wordpress.org/plugin/tienda-facil.9.3.0.zip' ),
		'formularios/formularios.php'   => (object) array( 'new_version' => '6.0', 'package' => 'https://downloads.wordpress.org/plugin/formularios.6.0.zip' ),
		'de-paga/de-paga.php'           => (object) array( 'new_version' => '2.0', 'package' => 'https://downloads.wordpress.org/plugin/de-paga.2.0.zip' ),
	), 'translations' => array( array( 'type' => 'plugin', 'slug' => 'tienda-facil', 'language' => 'es_MX', 'version' => '9.1.0', 'package' => 'https://downloads.wordpress.org/translation/plugin/tienda-facil/9.1.0/es_MX.zip' ), array( 'type' => 'plugin', 'slug' => 'formularios', 'language' => 'es_MX', 'version' => '5.9', 'package' => 'https://downloads.wordpress.org/translation/plugin/formularios/5.9/es_MX.zip' ) ) );
	$GLOBALS['site_transients']['update_themes']  = (object) array( 'last_checked' => time() - 3600, 'response' => array( 'clasico' => array( 'new_version' => '1.2', 'package' => 'https://downloads.wordpress.org/theme/clasico.1.2.zip' ) ) );
	$GLOBALS['runs'] = array();
};
class WP_Ajax_Upgrader_Skin {}
class Automatic_Upgrader_Skin {}
class Fake_Bulk_Upgrader {
	const KIND = '';
	public function __construct( $skin = null ) {}
	public function bulk_upgrade( $keys ) {
		$kind = static::KIND;
		$GLOBALS['runs'][] = array( $kind, array_values( $keys ) );
		if ( ! empty( $GLOBALS['fs_broken'] ) ) return false;
		$out = array();
		foreach ( $keys as $key ) {
			if ( in_array( $key, $GLOBALS['update_fails'] ?? array(), true ) ) { $out[ $key ] = new WP_Error( 'download_failed', 'Download failed.' ); continue; }
			$new = ( (array) $GLOBALS['site_transients'][ 'update_' . $kind ]->response[ $key ] )['new_version'];
			if ( 'plugins' === $kind ) $GLOBALS['plugins'][ $key ]['Version'] = $new; else $GLOBALS['themes'][ $key ]->data['Version'] = $new;
			unset( $GLOBALS['site_transients'][ 'update_' . $kind ]->response[ $key ] );
			$out[ $key ] = array( 'destination' => '/srv/' . $key );
		}
		return $out;
	}
}
class Plugin_Upgrader extends Fake_Bulk_Upgrader { const KIND = 'plugins'; }
class Theme_Upgrader extends Fake_Bulk_Upgrader { const KIND = 'themes'; }
class Core_Upgrader {
	public function __construct( $skin = null ) { $GLOBALS['core_skin'] = is_object( $skin ) ? get_class( $skin ) : ''; }
	public function upgrade( $item, $args = array() ) {
		$GLOBALS['runs'][] = array( 'core', $item->version, $item->response, $args );
		echo '<p>Descargando…</p>'; // Lo que el núcleo imprime no puede llegar a la respuesta.
		if ( ! empty( $GLOBALS['core_fails'] ) ) return new WP_Error( 'copy_failed', 'Could not copy files.' );
		$GLOBALS['wp_version'] = $item->version;
		$GLOBALS['site_transients']['update_core']->updates = array( (object) array_merge( (array) $item, array( 'response' => 'latest' ) ) );
		return $item->version;
	}
}
class Language_Pack_Upgrader {
	public function __construct( $skin = null ) {}
	public function bulk_upgrade( $updates = array(), $args = array() ) {
		$all = wp_get_translation_updates();
		$GLOBALS['runs'][] = array( 'translations', count( $all ) );
		if ( ! $all ) return true;
		$out = array();
		foreach ( $all as $i => $u ) $out[] = $i < (int) ( $GLOBALS['lang_fails'] ?? 0 ) ? new WP_Error( 'download_failed', 'Download failed.' ) : array( 'destination' => '/srv/languages' );
		foreach ( array( 'update_core', 'update_plugins', 'update_themes' ) as $k ) if ( isset( $GLOBALS['site_transients'][ $k ]->translations ) ) $GLOBALS['site_transients'][ $k ]->translations = array();
		return $out;
	}
}

Digitalisimo_AI_Assistant_Ability::init();
Digitalisimo_AI_Assistant_Ability::register();
$T    = 'Digitalisimo_AI_Assistant_Tools';
$S    = 'Digitalisimo_AI_Admin_System';
$AB   = 'digitalisimo-ia/admin-system';
$NAME = 'digitalisimo-ia-admin-system';
// Cada mensaje es otra petición: lo contado de la red se olvida.
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre ) { if ( class_exists( 'Digitalisimo_AI_Admin_System' ) ) Digitalisimo_AI_Admin_System::reset(); return $pre; } );
/** SIN marcar la casilla: hubo tarjeta con casilla y la ruta la rechazó por eso, no por otra cosa. */
function s_refused( array $events ) {
	$card = t_card( $events );
	$res  = t_unchecked( $events );
	return $card && true === ( $card['ack'] ?? null ) && is_wp_error( $res ) && 'digitalisimo_assistant_explicit' === $res->get_error_code();
}
$opt   = function ( $k ) { return $GLOBALS['options'][ $k ] ?? null; };
$has   = function ( $k ) { return array_key_exists( $k, $GLOBALS['options'] ); };
$kinds = function () { return array_column( $GLOBALS['runs'], 0 ); };
$pending();

/* ---------------- S1: grupo a pedido, MCP y prefijo de errores ---------------- */
$catalog = $T::catalog();
check( isset( $catalog[ $AB ] ) && ! isset( $T::offered( $catalog )[ $AB ] ) && isset( $T::offered( $catalog, array( 'sistema' ) )[ $AB ] ), 'S1: no viaja en cada petición; entra con el grupo «sistema»' );
check( 'sistema' === $T::group_of( $AB ) && in_array( $AB, $T::catalog_groups( $catalog )['sistema'] ?? array(), true ), 'S1: su grupo es «sistema»' );
check( in_array( 'sistema', $T::asked_groups( 'borra el complemento del reloj' ), true ) && in_array( 'sistema', $T::asked_groups( '¿qué actualizaciones tengo pendientes?' ), true ) && array() === $T::asked_groups( 'cambia el título de la página de inicio' ), 'S1: entra solo cuando la persona habla de borrar o actualizar, y no con cualquier cosa' );
check( in_array( $AB, Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'S1: el MCP del sitio la ofrece' );
check( $T::not_applied( new WP_Error( 'digitalisimo_ia_admin_system_active', 'x', array( 'status' => 422 ) ) ) && ! $T::not_applied( new WP_Error( 'digitalisimo_ia_admin_system_delete_failed', 'x', array( 'status' => 500 ) ) ), 'S1: un 4xx suyo es «no se aplicó»; un 500, no' );
$def = wp_get_ability( $AB );
check( $def && ! isset( $def->get_input_schema()['properties']['seal'] ) && strlen( $def->get_description() ) < 900, 'S1: descripción corta y sin la huella en el esquema: ' . ( $def ? strlen( $def->get_description() ) : 0 ) );
foreach ( array( 'delete' => 'destructive', 'update_core' => 'destructive', 'update_translations' => 'destructive', 'update_all' => 'destructive', 'auto_update' => 'write', 'updates' => 'read' ) as $action => $kind ) {
	check( $kind === $S::kind_filter( 'write', $AB, array( 'action' => $action ) ), 'S1: ' . $action . ' es ' . $kind );
}

/* ---------------- S2: updates resume todo ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'updates' ), '¿qué actualizaciones tengo pendientes?' );
$data = t_sent()['datos']['actualizaciones'] ?? array();
check( ! t_card( $ev ) && '7.2' === ( $data['wordpress']['version'] ?? '' ) && '7.3' === ( $data['wordpress']['nueva'] ?? '' ), 'S2: la versión de WordPress y la nueva, sin tarjeta: ' . t_json( $data['wordpress'] ?? null ) );
check( 2 === ( $data['complementos']['total'] ?? 0 ) && array( 'nombre' => 'Tienda Fácil', 'de' => '9.1.0', 'a' => '9.3.0' ) === ( $data['complementos']['pendientes'][0] ?? null ) && array( array( 'nombre' => 'Clásico', 'de' => '1.0', 'a' => '1.2' ) ) === ( $data['temas']['pendientes'] ?? null ), 'S2: complementos y temas con actualización (sólo los instalados), de qué versión a cuál: ' . t_json( $data['complementos'] ?? null ) );
check( 3 === ( $data['traducciones']['pendientes'] ?? 0 ) && 5 === ( $data['total_pendiente'] ?? 0 ), 'S2: traducciones y el total: ' . t_json( $data['traducciones'] ?? null ) . ' ' . ( $data['total_pendiente'] ?? '' ) );
check( false !== strpos( (string) ( $data['automaticas']['wordpress'] ?? '' ), 'mantenimiento y seguridad' ) && 0 === ( $data['automaticas']['complementos']['total'] ?? null ) && 6 === ( $data['automaticas']['complementos']['de'] ?? null ), 'S2: qué se actualiza solo: ' . t_json( $data['automaticas'] ?? null ) );
check( true === ( $data['se_puede_instalar_y_actualizar'] ?? null ) && 'https://sitio.test/wp-admin/plugin-install.php?tab=upload' === ( $data['subir_zip']['complemento'] ?? '' ) && 'https://sitio.test/wp-admin/theme-install.php?upload' === ( $data['subir_zip']['tema'] ?? '' ) && false !== strpos( (string) $data['subir_zip']['nota'], 'no se puede desde el chat' ), 'S2: el sitio deja instalar y dice dónde se sube un .zip: ' . t_json( $data['subir_zip'] ?? null ) );
check( empty( $GLOBALS['checks_run'] ), 'S2: sin refresh no llama a nadie' );
$world = function () { return serialize( array( $GLOBALS['options'], $GLOBALS['site_transients'], $GLOBALS['transients'] ?? array(), count( $GLOBALS['http'] ), $GLOBALS['fs_asked'] ?? array(), $GLOBALS['checks_run'] ?? array(), $GLOBALS['gets'] ?? array() ) ); };
$was   = $world();
$read  = $S::execute( array( 'action' => 'updates' ) );
check( ! empty( $read['ok'] ) && $was === $world(), 'S2: sin refresh la lectura no escribe nada, no prueba a escribir archivos y no sale a la red' );
$GLOBALS['fs_method'] = 'ftpext';
$read = $S::execute( array( 'action' => 'updates' ) );
unset( $GLOBALS['fs_method'] );
check( $was === $world() && true === ( $read['actualizaciones']['se_puede_instalar_y_actualizar'] ?? null ) && false !== strpos( (string) ( $read['actualizaciones']['nota'] ?? '' ), 'se comprueba al hacerlo' ), 'S2: si el servidor deja escribir archivos no se prueba al leer: se dice que se comprueba al hacerlo' );
$ev   = t_ask( $NAME, array( 'action' => 'updates', 'refresh' => true ), 'revisa otra vez' );
check( array( array( 'core', true ), array( 'plugins', 0 ), array( 'themes', 0 ) ) === $GLOBALS['checks_run'] && 'WordPress, complementos y temas' === ( t_sent()['datos']['actualizaciones']['revisado_ahora'] ?? '' ), 'S2: refresh le pide a WordPress revisar otra vez, sin perder lo que ya sabía: ' . t_json( $GLOBALS['checks_run'] ) );
$pending();
$keep = $GLOBALS['site_transients']['update_core'];
$GLOBALS['site_transients']['update_core'] = false;
$ev   = t_ask( $NAME, array( 'action' => 'updates' ) );
check( false !== strpos( (string) ( t_sent()['datos']['actualizaciones']['wordpress']['estado'] ?? '' ), 'todavía no ha revisado' ), 'S2: lo que no se sabe se dice' );
$GLOBALS['site_transients']['update_core'] = $keep;
$GLOBALS['user'] = 2;
$ev = t_ask( $NAME, array( 'action' => 'updates' ) );
check( 'denied' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'quien administra el sitio' ), 'S2: quien no administra no la usa: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
$GLOBALS['user'] = 1;

/* ---------------- S3: borrar un complemento ---------------- */
$count = count( $GLOBALS['plugins'] );
$ev    = t_ask( $NAME, array( 'action' => 'delete', 'name' => 'Galería Bonita' ), 'borra el complemento de la galería' );
$card  = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['ack'] && false === $card['undo'] && 'Sí, entiendo que «Galería Bonita» se borra para siempre.' === $card['ack_label'] && 'Borrar no se puede deshacer.' === $card['final'], 'S3: borrar siempre pide casilla y no se deshace: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Voy a borrar el complemento «Galería Bonita» de tu sitio: se borran sus archivos y también los datos y ajustes que guardó (lo que hayas configurado o capturado en él). Si lo instalas otra vez, empieza de cero.' === $card['text'], 'S3: la tarjeta dice que también se van sus datos: ' . ( $card['text'] ?? '' ) );
check( ! preg_match( '/\b(plugin|delete|uninstall|slug|file)\b|\.php/i', (string) ( $card['text'] ?? '' ) . ( $card['ack_label'] ?? '' ) ), 'S3: en llano, sin nombres internos' );
check( array() === $GLOBALS['delete_calls'] && $count === count( $GLOBALS['plugins'] ), 'S3: antes de «Sí» no se borra nada' );
check( s_refused( $ev ) && array() === $GLOBALS['delete_calls'] && $count === count( $GLOBALS['plugins'] ) && isset( $GLOBALS['plugins']['galeria/galeria.php'] ), 'S3: SIN marcar la casilla la tarjeta se rechaza por eso y no se borra nada' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && array( array( 'plugin', array( 'galeria/galeria.php' ) ) ) === $GLOBALS['delete_calls'] && ! isset( $GLOBALS['plugins']['galeria/galeria.php'] ), 'S3: con la casilla se borra ese y sólo ese: ' . t_json( $step ) );
check( false !== strpos( t_json( t_sent() ), 'Borré el complemento «Galería Bonita» con sus datos y ajustes.' ) && empty( t_sent()['datos']['change_id'] ), 'S3: lo dice y no ofrece deshacer: ' . t_json( t_sent() ) );
$ev   = t_ask( $NAME, array( 'action' => 'delete', 'type' => 'plugin', 'name' => 'reloj' ) );
$card = t_card( $ev );
check( $card && true === $card['ack'] && false !== strpos( $card['text'], 'No trae limpieza propia, así que lo que haya guardado en tu sitio se queda ahí' ), 'S3: el que no limpia sus datos también lo dice: ' . ( $card['text'] ?? '' ) );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'No encontré ningún cambio tuyo' ), 'S3: un borrado no queda como algo que se pueda deshacer: ' . t_error( $ev ) );

/* ---------------- S4: lo que nunca se borra y las claves desconocidas ---------------- */
$GLOBALS['delete_calls'] = array();
$GLOBALS['active']       = array( 'tienda-facil/tienda-facil.php' ); // Ni apagados se borran los protegidos.
foreach ( array(
	'IA Tools (por su archivo)'      => array( array( 'action' => 'delete', 'name' => 'DIGITALÍSIMO IA Tools' ), 'sostiene a este Asistente' ),
	'Elements (por su nombre)'       => array( array( 'action' => 'delete', 'name' => 'Elements' ), 'sostiene a este Asistente' ),
	'un complemento activo'          => array( array( 'action' => 'delete', 'name' => 'Tienda Fácil' ), 'Primero hay que desactivarlo' ),
	'el tema en uso'                 => array( array( 'action' => 'delete', 'type' => 'theme', 'name' => 'Clásico' ), 'es el tema que tu sitio usa ahora' ),
	'uno que no existe'              => array( array( 'action' => 'delete', 'name' => 'Calculadora' ), 'No encontré ningún complemento instalado que se llame «Calculadora». Hay: ' ),
	'el núcleo como si fuera borrar' => array( array( 'action' => 'delete', 'type' => 'core', 'name' => 'WordPress' ), 'usa plugin o theme' ),
	'sin nombre'                     => array( array( 'action' => 'delete', 'type' => 'theme' ), 'Falta el nombre del tema' ),
	'una clave suelta'               => array( array( 'action' => 'delete', 'name' => 'reloj', 'force' => true ), 'Sólo admite: action, change_id, type, name, names, enable, reinstall, what y refresh' ),
	'una acción que no existe'       => array( array( 'action' => 'install_zip', 'name' => 'reloj' ), 'Esa acción no existe' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( ! t_card( $ev ) && 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), $case[1] ) && array() === $GLOBALS['delete_calls'], 'S4: ' . $what . ' se niega sin tarjeta y sin tocar nada: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
}
$GLOBALS['active']     = array( 'digitalisimo.chatbot/digitalisimo-chatbot.php', 'constructor-propio/principal.php', 'tienda-facil/tienda-facil.php' );
$GLOBALS['stylesheet'] = 'moderno-hijo';
$ev = t_ask( $NAME, array( 'action' => 'delete', 'type' => 'theme', 'name' => 'Moderno' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'es el tema base del que usa tu sitio («Moderno a la Medida»)' ) && array() === $GLOBALS['delete_calls'], 'S4: el tema base del que está en uso tampoco: ' . t_error( $ev ) );
$GLOBALS['stylesheet'] = 'clasico';
$GLOBALS['users'][1]['caps'] = array_values( array_diff( $GLOBALS['users'][1]['caps'], array( 'delete_plugins' ) ) );
$ev = t_ask( $NAME, array( 'action' => 'delete', 'name' => 'reloj' ) );
check( ! t_card( $ev ) && 'denied' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'Tu usuario no puede borrar complementos' ), 'S4: sin el permiso de borrar, se niega: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
$GLOBALS['users'][1]['caps'][] = 'delete_plugins';

/* ---------------- S5: lo que el sitio no deja ---------------- */
$GLOBALS['no_file_mods'] = true;
foreach ( array( array( 'action' => 'delete', 'name' => 'reloj' ), array( 'action' => 'update_core' ), array( 'action' => 'update_translations' ), array( 'action' => 'update_all' ), array( 'action' => 'auto_update', 'name' => 'reloj', 'enable' => true ) ) as $input ) {
	$ev = t_ask( $NAME, $input );
	check( ! t_card( $ev ) && 'blocked' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'nadie pueda instalar, actualizar ni borrar' ), 'S5: con DISALLOW_FILE_MODS, ' . $input['action'] . ' se dice en llano como ajuste del sitio: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
}
$ev = t_ask( $NAME, array( 'action' => 'updates' ) );
$data = t_sent()['datos']['actualizaciones'] ?? array();
check( false === ( $data['se_puede_instalar_y_actualizar'] ?? null ) && ! isset( $data['subir_zip']['complemento'] ) && 2 === ( $data['complementos']['total'] ?? 0 ), 'S5: updates lo avisa y sigue diciendo lo pendiente: ' . t_json( $data['subir_zip'] ?? null ) );
unset( $GLOBALS['no_file_mods'] );
$GLOBALS['fs_method'] = 'ftpext';
foreach ( array( array( 'action' => 'delete', 'name' => 'reloj' ), array( 'action' => 'update_core' ), array( 'action' => 'update_translations' ), array( 'action' => 'update_all' ) ) as $input ) {
	$ev = t_ask( $NAME, $input );
	check( ! t_card( $ev ) && 'blocked' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'pide los datos de acceso por FTP' ), 'S5: si el servidor pide FTP, ' . $input['action'] . ' no se intenta y se dice: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
}
check( array() === $GLOBALS['delete_calls'] && array() === $GLOBALS['runs'], 'S5: nada de eso llegó a borrar ni a actualizar' );
$GLOBALS['fs_stored'] = true;
$ev = t_ask( $NAME, array( 'action' => 'delete', 'name' => 'reloj' ) );
check( null !== t_card( $ev ), 'S5: con los datos de acceso ya guardados en el servidor sí se puede (como el núcleo): ' . t_error( $ev ) );
unset( $GLOBALS['fs_stored'] );
ob_start();
$ev  = t_ask( $NAME, array( 'action' => 'delete', 'name' => 'reloj' ) );
$out = ob_get_clean();
check( '' === $out && 'blocked' === t_status( $ev ), 'S5: el formulario de FTP del núcleo nunca se imprime en la respuesta: ' . $out );
unset( $GLOBALS['fs_method'] );

/* ---------------- S6: borrar un tema ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'delete', 'type' => 'theme', 'name' => 'viejo' ), 'borra el tema viejo' );
$card = t_card( $ev );
check( $card && true === $card['ack'] && 'Voy a borrar el tema «Viejo» de tu sitio: se borran sus archivos, con todo lo que se le haya cambiado por dentro. Tu sitio no lo está usando, así que se va a ver igual.' === $card['text'], 'S6: la tarjeta de un tema sin uso: ' . ( $card['text'] ?? '' ) );
check( s_refused( $ev ) && array() === $GLOBALS['delete_calls'] && isset( $GLOBALS['themes']['viejo'] ), 'S6: SIN casilla la tarjeta se rechaza por eso y el tema sigue' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && array( array( 'theme', 'viejo' ) ) === $GLOBALS['delete_calls'] && ! isset( $GLOBALS['themes']['viejo'] ), 'S6: con casilla se borra: ' . t_json( $step ) );
$ev   = t_ask( $NAME, array( 'action' => 'delete', 'type' => 'theme', 'name' => 'Moderno' ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], '¡Ojo! El tema «Moderno a la Medida» depende de este: sin él deja de servir.' ), 'S6: avisa del tema que depende de él: ' . ( $card['text'] ?? t_error( $ev ) ) );

/* ---------------- S7: un borrado que falla ---------------- */
$GLOBALS['delete_calls'] = array();
$ev = t_ask( $NAME, array( 'action' => 'delete', 'name' => 'reloj' ) );
$GLOBALS['delete_fails'] = true;
$step = t_yes( $ev );
check( 'unknown' === ( $step['status'] ?? '' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'No pude terminar de borrar el complemento «Reloj Mundial»' ), 'S7: un borrado que falla no es un «no se aplicó»: ' . t_json( $step ) );
$fail = $S::execute( array( 'action' => 'delete', 'name' => 'reloj' ) );
check( is_wp_error( $fail ) && 500 === $fail->get_error_data()['status'] && ! $T::not_applied( $fail ), 'S7: es 500' );
unset( $GLOBALS['delete_fails'] );
$GLOBALS['delete_lies'] = true;
$fail = $S::execute( array( 'action' => 'delete', 'name' => 'reloj' ) );
check( is_wp_error( $fail ) && 500 === $fail->get_error_data()['status'] && false !== strpos( $fail->get_error_message(), 'sigue en tu sitio' ), 'S7: si WordPress dice que sí pero sigue ahí, no se da por borrado' );
unset( $GLOBALS['delete_lies'] );

/* ---------------- S15: borrar se lleva la carpeta entera ---------------- */
$GLOBALS['delete_calls'] = array();
$GLOBALS['plugins']['pagos/pagos.php'] = array( 'Name' => 'Pagos en Línea', 'Version' => '1.0' );
$GLOBALS['plugins']['pagos/extra.php'] = array( 'Name' => 'Recibos de Pagos', 'Version' => '1.0' );
$GLOBALS['active'][] = 'pagos/extra.php';
$ev = t_ask( $NAME, array( 'action' => 'delete', 'name' => 'Pagos en Línea' ) );
check( ! t_card( $ev ) && 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), '«Recibos de Pagos», que está activo' ) && array() === $GLOBALS['delete_calls'], 'S15: si en su carpeta hay otro complemento activo, se niega sin tarjeta (se iría con él): ' . t_status( $ev ) . ' ' . t_error( $ev ) );
$GLOBALS['active'] = array_values( array_diff( $GLOBALS['active'], array( 'pagos/extra.php' ) ) );
$ev   = t_ask( $NAME, array( 'action' => 'delete', 'name' => 'Pagos en Línea' ) );
$card = t_card( $ev );
$plan = $S::plan( array( 'action' => 'delete', 'name' => 'Pagos en Línea' ) );
check( $card && true === $card['ack'] && false !== strpos( $card['text'], 'En su misma carpeta está «Recibos de Pagos», que también se borra.' ) && 'Sí, entiendo que «Pagos en Línea» y «Recibos de Pagos» se borran para siempre.' === $card['ack_label'], 'S15: la tarjeta nombra a todos los que se van: ' . t_json( $card ?: t_error( $ev ) ) );
check( is_array( $plan ) && array( array( 'key' => 'pagos/extra.php', 'name' => 'Recibos de Pagos' ) ) === ( $plan['also'] ?? null ), 'S15: y eso va en el plan (lo cubre la huella de la tarjeta): ' . t_json( $plan['also'] ?? null ) );
check( s_refused( $ev ) && array() === $GLOBALS['delete_calls'] && isset( $GLOBALS['plugins']['pagos/pagos.php'], $GLOBALS['plugins']['pagos/extra.php'] ), 'S15: SIN casilla siguen los dos' );
$GLOBALS['plugins']['pagos/tercero.php'] = array( 'Name' => 'Pagos a Plazos', 'Version' => '1.0' ); // Apareció otro mientras la tarjeta esperaba.
$step = t_yes( $ev );
check( 'error' === ( $step['status'] ?? '' ) && array() === $GLOBALS['delete_calls'] && isset( $GLOBALS['plugins']['pagos/pagos.php'] ), 'S15: si la carpeta ya trae otro que la tarjeta no dijo, no se borra: ' . t_json( $step ) );
unset( $GLOBALS['plugins']['pagos/tercero.php'] );
$ev   = t_ask( $NAME, array( 'action' => 'delete', 'name' => 'Pagos en Línea' ) );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && ! isset( $GLOBALS['plugins']['pagos/pagos.php'] ) && ! isset( $GLOBALS['plugins']['pagos/extra.php'] ) && false !== strpos( t_json( t_sent() ), 'Borré el complemento «Pagos en Línea» y, con él, «Recibos de Pagos».' ), 'S15: con casilla se van los dos y se dice: ' . t_json( t_sent() ) );
$GLOBALS['delete_calls'] = array();
$GLOBALS['plugins']['constructor-propio/ayudante.php'] = array( 'Name' => 'Ayudante de Plantillas', 'Version' => '1.0' );
$GLOBALS['active'] = array( 'tienda-facil/tienda-facil.php' ); // Ni con el protegido apagado.
$ev = t_ask( $NAME, array( 'action' => 'delete', 'name' => 'Ayudante de Plantillas' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'sostiene a este Asistente' ) && array() === $GLOBALS['delete_calls'], 'S15: tampoco el que comparte carpeta con un protegido: ' . t_error( $ev ) );
unset( $GLOBALS['plugins']['constructor-propio/ayudante.php'] );
$GLOBALS['active'] = array( 'digitalisimo.chatbot/digitalisimo-chatbot.php', 'constructor-propio/principal.php', 'tienda-facil/tienda-facil.php' );

/* ---------------- S16: el complemento que otros necesitan ---------------- */
$GLOBALS['requires'] = array( 'tienda-facil/tienda-facil.php' => array( 'reloj' ), 'formularios/formularios.php' => array( 'reloj', 'otro' ) );
$ev = t_ask( $NAME, array( 'action' => 'delete', 'name' => 'reloj' ) );
check( ! t_card( $ev ) && 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'lo necesitan «Tienda Fácil» y «Formularios de Contacto»' ) && array() === $GLOBALS['delete_calls'] && ! empty( $GLOBALS['deps_init'] ), 'S16: no se borra el complemento que otros necesitan, y se dice cuáles: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
$GLOBALS['circular'] = true;
$ev = t_ask( $NAME, array( 'action' => 'delete', 'name' => 'reloj' ) );
check( null !== t_card( $ev ), 'S16: si se necesitan entre sí (dependencia circular), el escritorio lo deja borrar y aquí también' );
unset( $GLOBALS['circular'] );
$GLOBALS['requires'] = array();
$ev = t_ask( $NAME, array( 'action' => 'delete', 'name' => 'reloj' ) );
check( null !== t_card( $ev ), 'S16: sin nadie que lo necesite, sí se puede' );

/* ---------------- S8: actualizaciones automáticas ---------------- */
$GLOBALS['options']['auto_update_plugins'] = array( 'formularios/formularios.php' );
$ev   = t_ask( $NAME, array( 'action' => 'auto_update', 'names' => array( 'Tienda Fácil', 'Formularios de Contacto', 'reloj' ), 'enable' => true ), 'que se actualicen solos' );
$card = t_card( $ev );
check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'S8: prender las automáticas es un cambio sencillo, con deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Voy a prender las actualizaciones automáticas de «Tienda Fácil» y «Reloj Mundial»: cuando salga una versión nueva se van a instalar solos, sin avisarte antes.' === $card['text'], 'S8: la tarjeta nombra sólo los que cambian: ' . ( $card['text'] ?? '' ) );
check( array( 'formularios/formularios.php' ) === $opt( 'auto_update_plugins' ), 'S8: antes de «Sí» no cambia nada' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && array( 'formularios/formularios.php', 'tienda-facil/tienda-facil.php', 'reloj/reloj.php' ) === $opt( 'auto_update_plugins' ), 'S8: con «Sí» queda la lista como la deja el escritorio: ' . t_json( $opt( 'auto_update_plugins' ) ) );
$change = t_sent()['datos']['change_id'] ?? '';
$ev     = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ), 'deshazlo' );
$card   = t_card( $ev );
check( $card && false === $card['undo'] && 'Voy a dejar las actualizaciones automáticas de «Tienda Fácil» y «Reloj Mundial» como estaban antes de mi cambio: apagadas.' === $card['text'], 'S8: la tarjeta de deshacer dice a qué vuelve: ' . ( $card['text'] ?? t_error( $ev ) ) );
t_yes( $ev );
check( array( 'formularios/formularios.php' ) === $opt( 'auto_update_plugins' ), 'S8: deshacer deja la lista idéntica' );
$ev = t_ask( $NAME, array( 'action' => 'auto_update', 'name' => 'Formularios de Contacto', 'enable' => true ) );
check( ! t_card( $ev ) && 'ok' === t_status( $ev ) && false !== strpos( t_json( t_sent() ), 'ya tiene las actualizaciones automáticas prendidas' ), 'S8: pedir lo que ya está no cambia nada ni es una falla: ' . t_json( t_sent() ) );
unset( $GLOBALS['options']['auto_update_themes'] );
$ev = t_ask( $NAME, array( 'action' => 'auto_update', 'type' => 'theme', 'name' => 'Clásico', 'enable' => true ) );
t_yes( $ev );
check( array( 'clasico' ) === $opt( 'auto_update_themes' ), 'S8: también los temas' );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
t_yes( $ev );
check( ! $has( 'auto_update_themes' ), 'S8: deshacer lo último borra la opción que no existía' );
$ev   = t_ask( $NAME, array( 'action' => 'auto_update', 'type' => 'core', 'enable' => true ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'Voy a dejar que WordPress se actualice solo a cada versión nueva, también las grandes.' ) && ! $has( 'auto_update_core_major' ), 'S8: las de WordPress, en llano: ' . ( $card['text'] ?? t_error( $ev ) ) );
t_yes( $ev );
check( 'enabled' === $opt( 'auto_update_core_major' ), 'S8: queda como el enlace del escritorio' );
$ev = t_ask( $NAME, array( 'action' => 'auto_update', 'type' => 'core', 'enable' => false ) );
t_yes( $ev );
check( 'disabled' === $opt( 'auto_update_core_major' ), 'S8: y se regresa a sólo mantenimiento y seguridad' );
// La tarjeta va sellada: otro cambió uno de los dos mientras esperaba.
$ev = t_ask( $NAME, array( 'action' => 'auto_update', 'names' => array( 'Tienda Fácil', 'reloj' ), 'enable' => true ) );
$GLOBALS['options']['auto_update_plugins'] = array( 'formularios/formularios.php', 'reloj/reloj.php' );
$step = t_yes( $ev );
check( 'error' === ( $step['status'] ?? '' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'algo de lo que decía la tarjeta cambió' ) && array( 'formularios/formularios.php', 'reloj/reloj.php' ) === $opt( 'auto_update_plugins' ), 'S8: si algo cambió desde que se mostró, no se escribe: ' . t_json( $step ) );
// No deshace encima del cambio de otra persona.
$res = $S::execute( array( 'action' => 'auto_update', 'name' => 'Tienda Fácil', 'enable' => true ) );
$GLOBALS['options']['auto_update_plugins'][] = 'galeria/otro.php';
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $res['change_id'] ?? '' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'alguien cambió las actualizaciones automáticas de los complementos' ), 'S8: no deshace si alguien cambió después: ' . t_error( $ev ) );
// Lo que no se guarda es 500 y no deja rastro para deshacer.
$GLOBALS['options']['auto_update_plugins'] = array();
$GLOBALS['fail_option']['auto_update_plugins'] = true;
$kept = count( $S::entries() );
$fail = $S::execute( array( 'action' => 'auto_update', 'name' => 'reloj', 'enable' => true ) );
unset( $GLOBALS['fail_option'] );
check( is_wp_error( $fail ) && 500 === $fail->get_error_data()['status'] && ! $T::not_applied( $fail ) && array() === $opt( 'auto_update_plugins' ) && $kept === count( $S::entries() ), 'S8: lo que no se guarda es 500, el sitio queda como estaba y no deja nada que deshacer' );
// Lo que fija un filtro o el servidor se dice, sin tarjeta.
add_filter( 'auto_update_plugin', function ( $update, $item ) { return 'reloj/reloj.php' === ( $item->plugin ?? '' ) ? true : $update; }, 10, 2 );
$ev = t_ask( $NAME, array( 'action' => 'auto_update', 'name' => 'reloj', 'enable' => false ) );
check( ! t_card( $ev ) && 'blocked' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'están fijadas (prendidas)' ), 'S8: lo que fija un filtro no se cambia y se dice: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
remove_all_filters( 'auto_update_plugin' );
$GLOBALS['auto_off'] = true;
foreach ( array( 'plugin', 'theme', 'core' ) as $type ) {
	$ev = t_ask( $NAME, array( 'action' => 'auto_update', 'type' => $type, 'name' => 'core' === $type ? '' : ( 'theme' === $type ? 'Clásico' : 'reloj' ), 'enable' => true ) );
	check( ! t_card( $ev ) && 'blocked' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'fijadas en la configuración del servidor' ), 'S8: con las automáticas apagadas en el servidor (' . $type . '), se dice: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
}
unset( $GLOBALS['auto_off'] );
$ev = t_ask( $NAME, array( 'action' => 'auto_update', 'name' => 'reloj' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'Falta enable' ), 'S8: sin decir si prender o apagar, pregunta' );
$GLOBALS['options']['auto_update_plugins'] = array();

/* ---------------- S9: actualizar WordPress ---------------- */
$pending();
$ev   = t_ask( $NAME, array( 'action' => 'update_core' ), 'actualiza WordPress' );
$card = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['ack'] && false === $card['undo'] && 'Sí, entiendo que WordPress no se regresa a la versión de antes.' === $card['ack_label'], 'S9: actualizar WordPress pide casilla: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Voy a actualizar WordPress de la versión 7.2 a la 7.3. Es una versión grande: puede cambiar cosas del escritorio y pedirle más a tus complementos. Mientras se instala, tu sitio puede mostrar un aviso de mantenimiento unos momentos. ' . Digitalisimo_AI_Plugins::BACKUP_NOTE === $card['text'], 'S9: la tarjeta dice de qué versión a cuál, el mantenimiento y el respaldo: ' . ( $card['text'] ?? '' ) );
check( s_refused( $ev ) && array() === $GLOBALS['runs'] && '7.2' === $GLOBALS['wp_version'], 'S9: SIN casilla la tarjeta se rechaza por eso y el actualizador no corre' );
ob_start();
$step = t_yes( $ev );
$out  = ob_get_clean();
check( '' === $out, 'S9: lo que imprime el actualizador del núcleo no sale en la respuesta: ' . $out );
check( 'ok' === ( $step['status'] ?? '' ) && array( array( 'core', '7.3', 'upgrade', array( 'allow_relaxed_file_ownership' => false ) ) ) === $GLOBALS['runs'] && 'Automatic_Upgrader_Skin' === $GLOBALS['core_skin'] && '7.3' === $GLOBALS['wp_version'], 'S9: con casilla corre el actualizador del núcleo, sin pantalla: ' . t_json( $step ) . t_json( $GLOBALS['runs'] ) );
check( false !== strpos( t_json( t_sent() ), 'WordPress quedó en la versión 7.3.' ), 'S9: dice en qué versión quedó: ' . t_json( t_sent() ) );
$GLOBALS['runs'] = array();
$ev = t_ask( $NAME, array( 'action' => 'update_core' ) );
check( ! t_card( $ev ) && 'ok' === t_status( $ev ) && false !== strpos( t_json( t_sent() ), 'WordPress ya está al día: tienes la versión 7.3' ) && array() === $GLOBALS['runs'], 'S9: al día, no cambia nada ni es una falla: ' . t_json( t_sent() ) );
$ev   = t_ask( $NAME, array( 'action' => 'update_core', 'reinstall' => true ) );
$card = t_card( $ev );
check( $card && true === $card['ack'] && 0 === strpos( $card['text'], 'Voy a instalar otra vez WordPress 7.3, la versión que ya tienes' ), 'S9: reinstalar la misma versión, con su tarjeta: ' . ( $card['text'] ?? t_error( $ev ) ) );
t_yes( $ev );
check( array( array( 'core', '7.3', 'reinstall', array( 'allow_relaxed_file_ownership' => false ) ) ) === $GLOBALS['runs'], 'S9: se le pide reinstalar: ' . t_json( $GLOBALS['runs'] ) );
$pending();
$ev = t_ask( $NAME, array( 'action' => 'update_core', 'reinstall' => true ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'reinstall sólo sirve cuando ya está al día' ), 'S9: reinstalar no sustituye a actualizar: ' . t_error( $ev ) );
$GLOBALS['users'][1]['caps'] = array_values( array_diff( $GLOBALS['users'][1]['caps'], array( 'update_core' ) ) );
$ev = t_ask( $NAME, array( 'action' => 'update_core' ) );
check( ! t_card( $ev ) && 'denied' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'Tu usuario no puede actualizar WordPress' ), 'S9: sin permiso, denegado: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
$GLOBALS['users'][1]['caps'][] = 'update_core';
$GLOBALS['site_transients']['update_core']->updates[0]->php_version = '99.0';
$ev = t_ask( $NAME, array( 'action' => 'update_core' ) );
check( ! t_card( $ev ) && 'blocked' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'pide PHP 99.0 o más nuevo' ), 'S9: si pide un PHP más nuevo, se dice antes: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
$pending();
$keep = $GLOBALS['site_transients']['update_core'];
$GLOBALS['site_transients']['update_core'] = false;
$ev = t_ask( $NAME, array( 'action' => 'update_core' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'todavía no ha revisado' ), 'S9: si el sitio no ha revisado, se dice (no «ya está al día»): ' . t_error( $ev ) );
$GLOBALS['site_transients']['update_core'] = $keep;
$ev = t_ask( $NAME, array( 'action' => 'update_core' ) );
$GLOBALS['core_fails'] = true;
$step = t_yes( $ev );
unset( $GLOBALS['core_fails'] );
check( 'unknown' === ( $step['status'] ?? '' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'No pude terminar de actualizar WordPress' ) && false !== strpos( (string) $step['detail'], 'Escritorio → Actualizaciones' ), 'S9: una actualización que falla no es un «no se aplicó» y dice dónde revisar: ' . t_json( $step ) );
// La tarjeta va atada a lo que mostró: si la versión nueva ya es otra, no corre.
$pending();
$ev = t_ask( $NAME, array( 'action' => 'update_core' ) );
$GLOBALS['site_transients']['update_core']->updates[0] = $core_item( 'upgrade', '7.4' );
$step = t_yes( $ev );
check( 'error' === ( $step['status'] ?? '' ) && array() === $GLOBALS['runs'], 'S9: si la versión nueva cambió desde la tarjeta, no corre: ' . t_json( $step ) );

/* ---------------- S10: traducciones ---------------- */
$pending();
$ev   = t_ask( $NAME, array( 'action' => 'update_translations' ), 'actualiza las traducciones' );
$card = t_card( $ev );
check( $card && true === $card['ack'] && 'Voy a actualizar las traducciones de tu sitio (3 pendientes): los textos en tu idioma de WordPress y tus complementos. No cambia nada de tu contenido.' === $card['text'], 'S10: la tarjeta de las traducciones: ' . ( $card['text'] ?? t_error( $ev ) ) );
check( s_refused( $ev ) && array() === $GLOBALS['runs'] && 3 === count( wp_get_translation_updates() ), 'S10: SIN casilla la tarjeta se rechaza por eso y no corre' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && array( array( 'translations', 3 ) ) === $GLOBALS['runs'] && false !== strpos( t_json( t_sent() ), 'Las traducciones quedaron al día (3).' ), 'S10: con casilla, se actualizan: ' . t_json( $step ) );
$ev = t_ask( $NAME, array( 'action' => 'update_translations' ) );
check( ! t_card( $ev ) && 'ok' === t_status( $ev ) && false !== strpos( t_json( t_sent() ), 'Las traducciones ya están al día' ), 'S10: sin pendientes, no cambia nada: ' . t_json( t_sent() ) );
$pending();
$GLOBALS['lang_fails'] = 1;
$fail = $S::execute( array( 'action' => 'update_translations' ) );
unset( $GLOBALS['lang_fails'] );
check( is_wp_error( $fail ) && 500 === $fail->get_error_data()['status'] && false !== strpos( $fail->get_error_message(), 'actualicé 2 y 1 no se pudo' ), 'S10: una falla a medias es 500 y dice cuántas sí y cuántas no: ' . ( is_wp_error( $fail ) ? $fail->get_error_message() : t_json( $fail ) ) );

/* ---------------- S11: todo lo pendiente ---------------- */
$pending();
$GLOBALS['site_transients']['update_plugins']->response = array_merge( array( 'digitalisimo.chatbot/digitalisimo-chatbot.php' => (object) array( 'new_version' => '1.0.93', 'package' => 'https://ejemplo.test/ia-tools.zip' ) ), $GLOBALS['site_transients']['update_plugins']->response );
$ev   = t_ask( $NAME, array( 'action' => 'update_all' ), 'actualiza todo' );
$card = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['ack'] && false === $card['undo'] && 'Sí, entiendo que estas actualizaciones no se regresan.' === $card['ack_label'] && 'Actualizar no se puede deshacer.' === $card['final'], 'S11: actualizar todo pide casilla: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Voy a actualizar todo lo pendiente de tu sitio: cinco actualizaciones y las traducciones. Complementos: «Tienda Fácil» (de 9.1.0 a 9.3.0), «Formularios de Contacto» (de 5.9 a 6.0) y «DIGITALÍSIMO IA Tools» (de 1.0.92 a 1.0.93). Temas: «Clásico» (de 1.0 a 1.2). WordPress: de la versión 7.2 a la 7.3. Traducciones: 3 pendientes. Mientras se instala, tu sitio puede mostrar un aviso de mantenimiento unos momentos. ' . Digitalisimo_AI_Plugins::BACKUP_NOTE === $card['text'], 'S11: la tarjeta trae la lista completa, de qué versión a cuál, el total y el respaldo: ' . ( $card['text'] ?? '' ) );
check( s_refused( $ev ) && array() === $GLOBALS['runs'] && '9.1.0' === $GLOBALS['plugins']['tienda-facil/tienda-facil.php']['Version'] && '1.0' === $GLOBALS['themes']['clasico']->get( 'Version' ) && '7.2' === $GLOBALS['wp_version'], 'S11: SIN casilla la tarjeta se rechaza por eso y no se actualiza nada' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && array( 'plugins', 'themes', 'core', 'translations' ) === $kinds(), 'S11: con casilla, en orden: complementos, temas, WordPress y traducciones: ' . t_json( $step ) . t_json( $kinds() ) );
check( array( 'tienda-facil/tienda-facil.php', 'formularios/formularios.php', 'digitalisimo.chatbot/digitalisimo-chatbot.php' ) === $GLOBALS['runs'][0][1] && array( 'clasico' ) === $GLOBALS['runs'][1][1], 'S11: se actualiza justo lo de la tarjeta, y el que sostiene al Asistente al final: ' . t_json( $GLOBALS['runs'][0][1] ) );
check( '9.3.0' === $GLOBALS['plugins']['tienda-facil/tienda-facil.php']['Version'] && '1.2' === $GLOBALS['themes']['clasico']->get( 'Version' ) && '7.3' === $GLOBALS['wp_version'] && false !== strpos( t_json( t_sent() ), 'Actualicé tres complementos, un tema, WordPress (quedó en la versión 7.3) y las traducciones.' ), 'S11: y lo dice por partes: ' . t_json( t_sent() ) );
$ev = t_ask( $NAME, array( 'action' => 'update_all' ) );
check( ! t_card( $ev ) && 'ok' === t_status( $ev ) && false !== strpos( t_json( t_sent() ), 'Ya está todo al día' ), 'S11: sin nada pendiente, no cambia nada: ' . t_json( t_sent() ) );
$pending();
$ev   = t_ask( $NAME, array( 'action' => 'update_all', 'what' => array( 'plugins', 'translations' ) ) );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a actualizar todo lo pendiente de tu sitio: dos actualizaciones y las traducciones. Complementos: «Tienda Fácil» (de 9.1.0 a 9.3.0) y «Formularios de Contacto» (de 5.9 a 6.0). Traducciones: 3 pendientes.' ) && false === strpos( $card['text'], 'WordPress:' ), 'S11: con what, sólo lo pedido: ' . ( $card['text'] ?? t_error( $ev ) ) );
t_yes( $ev );
check( array( 'plugins', 'translations' ) === $kinds() && '7.2' === $GLOBALS['wp_version'], 'S11: y sólo eso corre: ' . t_json( $kinds() ) );
$ev = t_ask( $NAME, array( 'action' => 'update_all', 'what' => array( 'plugins', 'base de datos' ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'no sirve para what: usa plugins, themes, core o translations' ), 'S11: un what que no existe dice los válidos: ' . t_error( $ev ) );
// Falla parcial: un complemento no se pudo; lo demás sigue y se dice qué sí y qué no.
$pending();
$GLOBALS['update_fails'] = array( 'formularios/formularios.php' );
$fail = $S::execute( array( 'action' => 'update_all' ) );
unset( $GLOBALS['update_fails'] );
check( is_wp_error( $fail ) && 500 === $fail->get_error_data()['status'] && ! $T::not_applied( $fail ) && array( 'plugins', 'themes', 'core', 'translations' ) === $kinds(), 'S11: una falla a medias es 500 y lo demás sí se intenta: ' . t_json( $kinds() ) );
check( is_wp_error( $fail ) && 'No se pudo todo. Sí se actualizó: un complemento, un tema, WordPress (quedó en la versión 7.3) y las traducciones. No se pudo: «Formularios de Contacto» (se quedó con su versión de antes).' === $fail->get_error_message(), 'S11: dice qué sí y qué no: ' . ( is_wp_error( $fail ) ? $fail->get_error_message() : '' ) );
// Si falla WordPress, ya no se sigue con lo demás.
$pending();
$GLOBALS['core_fails'] = true;
$fail = $S::execute( array( 'action' => 'update_all' ) );
unset( $GLOBALS['core_fails'] );
check( is_wp_error( $fail ) && 500 === $fail->get_error_data()['status'] && array( 'plugins', 'themes', 'core' ) === $kinds() && 'No se pudo todo. Sí se actualizó: dos complementos y un tema. No se pudo: WordPress (Could not copy files; revisa en Escritorio → Actualizaciones en qué versión quedó). Ya no intenté: traducciones.' === $fail->get_error_message(), 'S11: si falla WordPress, no se sigue y se dice lo que ya no se intentó: ' . ( is_wp_error( $fail ) ? $fail->get_error_message() : '' ) );
// Si el servidor no deja escribir, se corta en lo primero.
$pending();
$GLOBALS['fs_broken'] = true;
$fail = $S::execute( array( 'action' => 'update_all' ) );
unset( $GLOBALS['fs_broken'] );
check( is_wp_error( $fail ) && 500 === $fail->get_error_data()['status'] && array( 'plugins' ) === $kinds() && false !== strpos( $fail->get_error_message(), 'No se actualizó nada.' ) && false !== strpos( $fail->get_error_message(), 'Ya no intenté: temas, WordPress y traducciones.' ), 'S11: si no se pueden escribir los archivos, se corta en lo primero: ' . ( is_wp_error( $fail ) ? $fail->get_error_message() : '' ) );
// Lo que el usuario no puede: sin pedirlo, se deja fuera y se dice; pidiéndolo, se niega.
$pending();
$GLOBALS['users'][1]['caps'] = array_values( array_diff( $GLOBALS['users'][1]['caps'], array( 'update_themes' ) ) );
$ev   = t_ask( $NAME, array( 'action' => 'update_all' ) );
$card = t_card( $ev );
check( $card && false === strpos( $card['text'], 'Temas:' ) && false !== strpos( $card['text'], 'No incluyo los temas (tu usuario no puede actualizarlos).' ), 'S11: lo que su usuario no puede queda fuera y se dice: ' . ( $card['text'] ?? t_error( $ev ) ) );
$ev = t_ask( $NAME, array( 'action' => 'update_all', 'what' => array( 'themes' ) ) );
check( ! t_card( $ev ) && 'denied' === t_status( $ev ), 'S11: y pedido expresamente, se niega: ' . t_status( $ev ) );
$GLOBALS['users'][1]['caps'][] = 'update_themes';
// Más de una tanda: se hace la primera y se dice cuántos quedan.
$pending();
for ( $i = 1; $i <= 33; $i++ ) {
	$GLOBALS['plugins'][ "extra-$i/extra-$i.php" ] = array( 'Name' => "Extra $i", 'Version' => '1.0' );
	$GLOBALS['site_transients']['update_plugins']->response[ "extra-$i/extra-$i.php" ] = (object) array( 'new_version' => '1.1', 'package' => 'https://downloads.wordpress.org/plugin/extra.zip' );
}
$plan = $S::plan( array( 'action' => 'update_all', 'what' => array( 'plugins' ) ) );
$card = $S::card( array( 'action' => 'update_all', 'what' => array( 'plugins' ) ) );
check( is_array( $plan ) && 30 === count( $plan['plugins'] ) && array( 'cinco complementos' ) === $plan['later'] && false !== strpos( $card['text'], 'quedan para otra vuelta: cinco complementos.' ), 'S11: con muchos, una tanda y dice cuántos quedan: ' . t_json( $plan['later'] ?? null ) );
for ( $i = 1; $i <= 33; $i++ ) {
	unset( $GLOBALS['plugins'][ "extra-$i/extra-$i.php" ] );
}

/* ---------------- S12: por el MCP externo ---------------- */
$pending();
$GLOBALS['delete_calls'] = array();
foreach ( array(
	'delete'              => array( array( 'action' => 'delete', 'name' => 'reloj' ), 'Voy a borrar el complemento «Reloj Mundial»' ),
	'update_translations' => array( array( 'action' => 'update_translations' ), 'Voy a actualizar las traducciones' ),
	'update_core'         => array( array( 'action' => 'update_core' ), 'Voy a actualizar WordPress de la versión 7.2 a la 7.3' ),
	'update_all'          => array( array( 'action' => 'update_all', 'what' => array( 'plugins', 'themes' ) ), 'Voy a actualizar todo lo pendiente' ),
) as $action => $case ) {
	$first = t_mcp( $AB, $case[0] );
	check( Digitalisimo_AI_Confirm::is_pending( $first ) && array() === $GLOBALS['delete_calls'] && array() === $GLOBALS['runs'] && false !== strpos( (string) $first['text'], $case[1] ), 'S12: por el MCP, ' . $action . ' primero devuelve el aviso y un código, sin hacer nada: ' . t_json( is_wp_error( $first ) ? $first->get_error_message() : $first ) );
	$second = t_mcp( $AB, $case[0] + array( 'confirm_code' => $first['confirm_code'] ) );
	check( is_array( $second ) && ! empty( $second['ok'] ) && ( array() !== $GLOBALS['delete_calls'] || array() !== $GLOBALS['runs'] ), 'S12: con el código, ' . $action . ' se hace: ' . t_json( is_wp_error( $second ) ? $second->get_error_message() : $second ) );
	$again = t_mcp( $AB, $case[0] + array( 'confirm_code' => $first['confirm_code'] ) );
	check( is_wp_error( $again ), 'S12: el código de ' . $action . ' sirve una sola vez' );
	$GLOBALS['delete_calls'] = array();
	$GLOBALS['runs']         = array();
}
$plain = t_mcp( $AB, array( 'action' => 'auto_update', 'name' => 'Tienda Fácil', 'enable' => true ) );
check( is_array( $plain ) && ! empty( $plain['ok'] ) && array( 'tienda-facil/tienda-facil.php' ) === $opt( 'auto_update_plugins' ), 'S12: lo sencillo (las automáticas), en una sola llamada' );
$bad = t_mcp( $AB, array( 'action' => 'auto_update', 'name' => 'Tienda Fácil', 'enable' => false, 'seal' => str_repeat( 'a', 64 ) ) );
check( is_wp_error( $bad ) && 'digitalisimo_ia_admin_system_changed' === $bad->get_error_code() && array( 'tienda-facil/tienda-facil.php' ) === $opt( 'auto_update_plugins' ), 'S12: una huella que no corresponde no escribe' );
$read = t_mcp( $AB, array( 'action' => 'updates' ) );
check( is_array( $read ) && ! empty( $read['ok'] ) && isset( $read['actualizaciones']['wordpress'] ), 'S12: leer, en una sola llamada' );

/* ---------------- S13: en una red de sitios ---------------- */
$GLOBALS['plugins']['reloj/reloj.php'] = array( 'Name' => 'Reloj Mundial', 'Version' => '0.4' );
$GLOBALS['multisite']    = true;
$GLOBALS['sites']        = array( 1, 2, 3 );
$GLOBALS['blog_options'] = array( 1 => array( 'stylesheet' => 'clasico', 'template' => 'clasico' ), 2 => array( 'stylesheet' => 'moderno-hijo', 'template' => 'moderno', 'active_plugins' => array( 'reloj/reloj.php' ) ), 3 => array( 'stylesheet' => 'clasico', 'template' => 'clasico', 'active_plugins' => array( 'reloj/reloj.php' ) ) );
$perm = wp_get_ability( $AB )->check_permissions( array( 'action' => 'delete', 'type' => 'theme', 'name' => 'Moderno' ) );
check( is_wp_error( $perm ) && false !== strpos( $perm->get_error_message(), '«Moderno» lo usa un sitio de tu red' ) && $T::not_applied( $perm ), 'S13: en una red, no se borra el tema que usa otro sitio (tampoco como tema base): ' . ( is_wp_error( $perm ) ? $perm->get_error_message() : 'pasó' ) );
$S::reset();
$perm = wp_get_ability( $AB )->check_permissions( array( 'action' => 'delete', 'name' => 'reloj' ) );
check( is_wp_error( $perm ) && false !== strpos( $perm->get_error_message(), '«Reloj Mundial» lo usan dos sitios de tu red' ), 'S13: ni el complemento activo en otros sitios: ' . ( is_wp_error( $perm ) ? $perm->get_error_message() : 'pasó' ) );
$GLOBALS['blog_options'][2]['active_plugins'] = array( 'reloj/husos.php' );
$GLOBALS['blog_options'][3]['active_plugins'] = array();
$GLOBALS['plugins']['reloj/husos.php'] = array( 'Name' => 'Husos Horarios', 'Version' => '0.1' );
$S::reset();
$perm = wp_get_ability( $AB )->check_permissions( array( 'action' => 'delete', 'name' => 'Reloj Mundial' ) );
check( is_wp_error( $perm ) && false !== strpos( $perm->get_error_message(), 'lo usa un sitio de tu red' ) && false !== strpos( $perm->get_error_message(), 'Husos Horarios' ), 'S13: ni cuando otro sitio usa uno de su misma carpeta: ' . ( is_wp_error( $perm ) ? $perm->get_error_message() : 'pasó' ) );
unset( $GLOBALS['plugins']['reloj/husos.php'] );
$GLOBALS['blog_options'][2]['active_plugins'] = array();
$GLOBALS['network_active'] = array( 'reloj/reloj.php' );
$S::reset();
$perm = wp_get_ability( $AB )->check_permissions( array( 'action' => 'delete', 'name' => 'reloj' ) );
check( is_wp_error( $perm ) && false !== strpos( $perm->get_error_message(), 'está activo' ), 'S13: ni el activo para toda la red' );
$GLOBALS['network_active'] = array();
$S::reset();
check( true === wp_get_ability( $AB )->check_permissions( array( 'action' => 'delete', 'name' => 'reloj' ) ), 'S13: el que nadie usa sí se puede' );
$GLOBALS['sites'] = range( 1, 600 );
$S::reset();
$perm = wp_get_ability( $AB )->check_permissions( array( 'action' => 'delete', 'name' => 'reloj' ) );
check( is_wp_error( $perm ) && false !== strpos( $perm->get_error_message(), 'demasiados sitios para comprobar' ), 'S13: con demasiados sitios para comprobarlo, se niega' );
$read = $S::execute( array( 'action' => 'updates' ) );
check( 'https://sitio.test/wp-admin/network/plugin-install.php?tab=upload' === ( $read['actualizaciones']['subir_zip']['complemento'] ?? '' ), 'S13: en una red, el .zip se sube en el escritorio de la red' );
$GLOBALS['multisite'] = false;
$GLOBALS['sites']     = array();
$S::reset();

/* ---------------- S14: una constante que fija las actualizaciones de WordPress ---------------- */
define( 'WP_AUTO_UPDATE_CORE', 'minor' );
$before = $opt( 'auto_update_core_major' );
$ev     = t_ask( $NAME, array( 'action' => 'auto_update', 'type' => 'core', 'enable' => true ) );
check( ! t_card( $ev ) && 'blocked' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'Las actualizaciones automáticas de WordPress están fijadas en la configuración del servidor' ) && $before === $opt( 'auto_update_core_major' ), 'S14: lo que fija una constante no se cambia y se dice: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
$read = $S::execute( array( 'action' => 'updates' ) );
check( false !== strpos( (string) ( $read['actualizaciones']['automaticas']['wordpress'] ?? '' ), 'mantenimiento y seguridad' ) && ! empty( $read['actualizaciones']['automaticas']['wordpress_fijado'] ), 'S14: updates lo dice' );

if ( ! empty( $GLOBALS['fallas'] ) ) {
	echo "FALLARON {$GLOBALS['fallas']} comprobaciones.\n";
	exit( 1 );
}
echo "Asistente IA, mantenimiento de WordPress: $checks comprobaciones correctas.\n";
