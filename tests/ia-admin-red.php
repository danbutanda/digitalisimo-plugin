<?php
/**
 * IA Tools · el Asistente maneja la red de sitios (`digitalisimo-ia/admin-network`; mandato del dueño del 2026-12-27,
 * D-0072). Sin WordPress, sin red y con el modelo simulado (las funciones de multisitio del núcleo van simuladas: aquí
 * se comprueba qué se les pide y qué se hace con lo que contestan):
 *   R1  en un sitio suelto no existe; en una red va en el grupo a pedido «red», el MCP la ofrece y su prefijo de
 *       errores cuenta como «no se aplicó» sólo en los 4xx;
 *   R2  sólo quien administra la red, y cada acción con su permiso exacto; claves de otra acción;
 *   R3  las lecturas (sitios, usuarios, complementos, temas, ajustes, ayuda) no escriben nada;
 *   R4  estado de un sitio: tarjeta derivada, nada antes de «Sí», deshacer idéntico; nunca el principal ni el actual;
 *   R5  borrar un sitio: casilla siempre, SIN casilla no se borra nada, nunca el principal ni el actual, falla = 500;
 *   R6  crear un sitio: casilla, SIN casilla nada, y ninguna contraseña en el resultado, el modelo ni el registro;
 *   R7  administración de la red: casilla, deshacer; nunca a uno mismo, al último ni con la lista fijada;
 *   R8  borrar una cuenta de la red: casilla, SIN casilla nada, reasignar sólo a quien es miembro de cada sitio;
 *   R9  marcar una cuenta como spam, con deshacer;
 *   R10 complementos para toda la red: nunca desactiva los que sostienen al Asistente; deshacer;
 *   R11 temas de la red: dice cuántos sitios lo usan y si es el del sitio principal; deshacer;
 *   R12 ajustes de la red: tabla cerrada, sólo cambia lo que difiere, deshacer exacto, abrir el registro con casilla,
 *       el correo de administración con su confirmación, y una falla después de escribir es 500;
 *   R13 por el MCP externo, lo irreversible y lo que manda correo primero devuelve el aviso y un código sin hacer nada.
 *   R14 los sitios archivados, desactivados o spam cuentan igual al borrar una cuenta (tarjeta, conteo, a quién pasa y borrado);
 *   R15 deshacer pasa por el mismo plan que el cambio directo, con sus mismos «no»;
 *   R16 por el MCP, dos pasos en todo lo que esconde, bloquea, activa o cambia permisos, también al deshacer;
 *   R17 a quién y a qué sitio se refiere: lo exacto primero y, si hay más de uno, se pregunta; un número no manda;
 *   R18 los textos ajenos van cortos y después de la dirección o el usuario; los correos, tapados para el modelo;
 *   R19 lo que WordPress no borraría se niega antes, y el registro no guarda el código del correo pendiente.
 * Falla sin la clase (la herramienta no existe). Uso: php tests/ia-admin-red.php
 */
$admin = array( 'network' );
require __DIR__ . '/ia-assistant-agent/admin.php';

define( 'DIGITALISIMO_CHATBOT_FILE', '/srv/red/wp-content/plugins/digitalisimo.chatbot/digitalisimo-chatbot.php' );
// En una red, un sitio que nunca guardó sus ajustes de IA hereda los de la red: este los tiene propios.
$GLOBALS['options']['digitalisimo_ai_options']['inherit_network'] = 0;
$GLOBALS['users'][1]['caps'] = array_merge( $GLOBALS['users'][1]['caps'], array( 'manage_network', 'manage_sites', 'create_sites', 'delete_sites', 'delete_site', 'manage_network_users', 'manage_network_plugins', 'manage_network_themes', 'manage_network_options', 'delete_users', 'delete_user', 'list_users' ) );

/* ---------------- La red simulada ---------------- */
$GLOBALS['site_options'] = array( 'site_name' => 'Red de Prueba', 'admin_email' => 'ana@red.test', 'registration' => 'none', 'site_admins' => array( 'ana', 'beto' ), 'allowedthemes' => array( 'clasico' => true, 'moderno' => true ), 'active_sitewide_plugins' => array( 'digitalisimo.chatbot/digitalisimo-chatbot.php' => 1, 'tienda-facil/tienda-facil.php' => 1 ), 'illegal_names' => array( 'www', 'admin' ), 'blog_upload_space' => 100, 'upload_filetypes' => 'jpg png pdf' );
$GLOBALS['net_writes']   = 0;
function get_network_option( $n, $k, $d = false ) { return array_key_exists( $k, $GLOBALS['site_options'] ) ? $GLOBALS['site_options'][ $k ] : $d; }
function update_network_option( $n, $k, $v ) {
	$GLOBALS['net_writes']++;
	if ( isset( $GLOBALS['fail_net'][ $k ] ) ) return false;
	$old = $GLOBALS['site_options'][ $k ] ?? false;
	$GLOBALS['site_options'][ $k ] = $v;
	// Como el núcleo: guardar un correo nuevo de administración dispara su mensaje de confirmación.
	if ( 'new_admin_email' === $k && $old !== $v ) update_network_option_new_admin_email( $old, $v );
	return true;
}
function delete_network_option( $n, $k ) { $GLOBALS['net_writes']++; unset( $GLOBALS['site_options'][ $k ] ); return true; }
function update_network_option_new_admin_email( $old, $value ) { if ( ( $GLOBALS['site_options']['admin_email'] ?? '' ) === $value ) return; $GLOBALS['site_options']['network_admin_hash'] = array( 'hash' => md5( $value ), 'newemail' => $value ); $GLOBALS['mails'][] = array( 'confirm_network_email', $value ); }
function get_current_network_id() { return 1; }
function get_network() { return (object) array( 'id' => 1, 'domain' => 'red.test', 'path' => '/' ); }
function is_subdomain_install() { return ! empty( $GLOBALS['subdomains'] ); }
function get_main_site_id() { return 1; }
function is_main_site( $id = null ) { return 1 === (int) $id; }
function get_current_blog_id() { return $GLOBALS['blog']; }
function switch_to_blog( $id ) { $GLOBALS['blog_stack'][] = $GLOBALS['blog']; $GLOBALS['blog'] = (int) $id; return true; }
function restore_current_blog() { if ( ! empty( $GLOBALS['_wp_switched_stack'] ) ) array_pop( $GLOBALS['_wp_switched_stack'] ); $GLOBALS['blog'] = array_pop( $GLOBALS['blog_stack'] ); return true; }
$GLOBALS['blog']  = 1;
$site = function ( $id, $path, $extra = array() ) { return (object) array_merge( array( 'blog_id' => (string) $id, 'site_id' => '1', 'domain' => 'red.test', 'path' => $path, 'registered' => '2026-0' . $id . '-10 08:00:00', 'last_updated' => '2026-11-0' . $id . ' 09:00:00', 'public' => '1', 'archived' => '0', 'mature' => '0', 'spam' => '0', 'deleted' => '0' ), $extra ); };
$GLOBALS['sites'] = array( 1 => $site( 1, '/' ), 2 => $site( 2, '/tienda/' ), 3 => $site( 3, '/blog/', array( 'archived' => '1' ) ), 4 => $site( 4, '/viejo/' ) );
$GLOBALS['blog_options'] = array( 1 => array( 'blogname' => 'Red Principal', 'stylesheet' => 'clasico', 'template' => 'clasico' ), 2 => array( 'blogname' => 'Tienda de Flores', 'stylesheet' => 'moderno', 'template' => 'moderno' ), 3 => array( 'blogname' => 'Blog de Viajes', 'stylesheet' => 'moderno', 'template' => 'moderno' ), 4 => array( 'blogname' => 'Sitio Viejo', 'stylesheet' => 'clasico', 'template' => 'clasico' ) );
$GLOBALS['site_posts']   = array( 1 => array( 'post' => 3, 'page' => 4 ), 2 => array( 'post' => 12, 'page' => 5 ), 3 => array( 'post' => 40, 'page' => 2 ), 4 => array( 'post' => 1, 'page' => 0 ) );
$GLOBALS['members']      = array( 1 => array( 1, 2, 3 ), 2 => array( 1, 5 ), 3 => array( 4 ), 4 => array( 5, 2 ) );
$GLOBALS['authored']     = array( 5 => array( 2 => 7, 4 => 2 ) );
function get_sites( $args = array() ) {
	$rows = array_values( array_filter( $GLOBALS['sites'], function ( $s ) use ( $args ) { return ( empty( $args['search'] ) || false !== strpos( $s->domain . $s->path, (string) $args['search'] ) ) && ( ! isset( $args['domain'] ) || $s->domain === $args['domain'] ) && ( ! isset( $args['path'] ) || $s->path === $args['path'] ); } ) );
	if ( ! empty( $args['count'] ) ) return count( $rows );
	$rows = array_slice( $rows, (int) ( $args['offset'] ?? 0 ), ! empty( $args['number'] ) ? (int) $args['number'] : null );
	return 'ids' === ( $args['fields'] ?? '' ) ? array_map( function ( $s ) { return (int) $s->blog_id; }, $rows ) : $rows;
}
function get_site( $id ) { return $GLOBALS['sites'][ (int) $id ] ?? null; }
function get_blog_option( $id, $k, $d = false ) { return $GLOBALS['blog_options'][ (int) $id ][ $k ] ?? $d; }
function count_users( $strategy = 'time', $id = null ) { return array( 'total_users' => count( $GLOBALS['members'][ (int) $id ] ?? array() ) ); }
function wp_count_posts( $type = 'post' ) { return (object) array( 'publish' => $GLOBALS['site_posts'][ $GLOBALS['blog'] ][ $type ] ?? 0, 'draft' => 0 ); }
function count_user_posts( $user, $types = 'post', $public = false ) { return $GLOBALS['authored'][ (int) $user ][ $GLOBALS['blog'] ] ?? 0; }
function update_blog_status( $id, $pref, $value ) { $GLOBALS['status_calls'][] = array( (int) $id, $pref, $value ); if ( empty( $GLOBALS['status_fails'][ $pref ] ) ) $GLOBALS['sites'][ (int) $id ]->$pref = (string) $value; return $value; }
function wpmu_delete_blog( $id, $drop = false ) { $GLOBALS['delete_calls'][] = array( 'site', (int) $id, $drop ); echo '<p>borrando…</p>'; if ( empty( $GLOBALS['delete_fails'] ) ) unset( $GLOBALS['sites'][ (int) $id ], $GLOBALS['members'][ (int) $id ] ); else $GLOBALS['sites'][ (int) $id ]->deleted = '1'; }

/* ---------------- La gente de la red ---------------- */
$GLOBALS['net_users'] = array(
	1 => array( 'login' => 'ana', 'name' => 'Ana Admin', 'email' => 'ana@red.test', 'spam' => '0' ),
	2 => array( 'login' => 'eli', 'name' => 'Eli Editora', 'email' => 'eli@red.test', 'spam' => '0' ),
	3 => array( 'login' => 'sus', 'name' => 'Sus Suscrita', 'email' => 'sus@red.test', 'spam' => '0' ),
	4 => array( 'login' => 'beto', 'name' => 'Beto Dueño', 'email' => 'beto@red.test', 'spam' => '0' ),
	5 => array( 'login' => 'caro', 'name' => 'Caro Autora', 'email' => 'caro@red.test', 'spam' => '0' ),
);
$person = function ( $id ) { $u = $GLOBALS['net_users'][ $id ] ?? null; return $u ? (object) array( 'ID' => $id, 'user_login' => $u['login'], 'user_nicename' => str_replace( array( '@', '.' ), array( '', '-' ), $u['login'] ), 'display_name' => $u['name'], 'user_email' => $u['email'], 'spam' => $u['spam'], 'user_registered' => '2025-03-0' . $id . ' 10:00:00' ) : false; };
$GLOBALS['person'] = $person;
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['net_users'] as $id => $u ) {
		if ( ( 'id' === $field && (int) $value === $id ) || ( in_array( $field, array( 'login', 'slug' ), true ) && $value === $u['login'] ) || ( 'email' === $field && 0 === strcasecmp( (string) $value, $u['email'] ) ) ) return call_user_func( $GLOBALS['person'], $id );
	}
	return false;
}
function get_users( $args = array() ) {
	$needle = strtolower( trim( (string) ( $args['search'] ?? '' ), '*' ) );
	$exact  = '' !== $needle && false === strpos( (string) $args['search'], '*' ); // Como el núcleo: sin asteriscos, el campo entero.
	$out    = array();
	foreach ( $GLOBALS['net_users'] as $id => $u ) {
		$hay = strtolower( $u['login'] . ' ' . $u['name'] . ( in_array( 'user_email', (array) ( $args['search_columns'] ?? array() ), true ) ? ' ' . $u['email'] : '' ) );
		if ( '' === $needle || ( $exact ? in_array( $needle, array( strtolower( $u['login'] ), strtolower( $u['name'] ) ), true ) : false !== strpos( $hay, $needle ) ) ) $out[] = call_user_func( $GLOBALS['person'], $id );
	}
	return array_slice( $out, (int) ( $args['offset'] ?? 0 ), (int) ( $args['number'] ?? 100 ) );
}
function get_user_count() { return count( $GLOBALS['net_users'] ); }
function email_exists( $e ) { $u = get_user_by( 'email', $e ); return $u ? $u->ID : false; }
function username_exists( $l ) { $u = get_user_by( 'login', $l ); return $u ? $u->ID : false; }
function get_super_admins() { return $GLOBALS['super_admins'] ?? $GLOBALS['site_options']['site_admins']; }
function is_super_admin( $id = 0 ) { $u = $GLOBALS['net_users'][ (int) ( $id ?: $GLOBALS['user'] ) ] ?? null; return $u && in_array( $u['login'], get_super_admins(), true ); }
function grant_super_admin( $id ) { if ( isset( $GLOBALS['super_admins'] ) || ! empty( $GLOBALS['super_fails'] ) ) return false; $GLOBALS['site_options']['site_admins'][] = $GLOBALS['net_users'][ $id ]['login']; return true; }
function revoke_super_admin( $id ) { if ( isset( $GLOBALS['super_admins'] ) ) return false; $GLOBALS['site_options']['site_admins'] = array_values( array_diff( $GLOBALS['site_options']['site_admins'], array( $GLOBALS['net_users'][ $id ]['login'] ) ) ); return true; }
function is_user_spammy( $user = null ) { return '1' === (string) ( $GLOBALS['net_users'][ (int) $user->ID ]['spam'] ?? '0' ); }
function wp_update_user( $data ) { if ( isset( $data['spam'] ) ) $GLOBALS['net_users'][ (int) $data['ID'] ]['spam'] = (string) $data['spam']; return (int) $data['ID']; }
function clean_user_cache( $u ) {}
// Como el núcleo: sin `true` no cuenta los sitios archivados, desactivados o spam, y is_user_member_of_blog() tampoco.
$GLOBALS['hidden'] = function ( $blog ) { $s = $GLOBALS['sites'][ (int) $blog ]; return '1' === $s->archived || '1' === $s->deleted || '1' === $s->spam; };
function get_blogs_of_user( $id, $all = false ) { $pre = apply_filters( 'pre_get_blogs_of_user', null, $id, $all ); if ( null !== $pre ) return $pre; $out = array(); foreach ( $GLOBALS['members'] as $blog => $ids ) if ( in_array( (int) $id, $ids, true ) && isset( $GLOBALS['sites'][ $blog ] ) && ( $all || ! $GLOBALS['hidden']( $blog ) ) ) { $s = $GLOBALS['sites'][ $blog ]; $out[ $blog ] = (object) array( 'userblog_id' => $blog, 'blogname' => $GLOBALS['blog_options'][ $blog ]['blogname'], 'domain' => $s->domain, 'path' => $s->path, 'archived' => $s->archived, 'spam' => $s->spam, 'deleted' => $s->deleted ); } return $out; }
function is_user_member_of_blog( $user, $blog ) { return in_array( (int) $user, $GLOBALS['members'][ (int) $blog ] ?? array(), true ) && ! $GLOBALS['hidden']( $blog ); }
function remove_user_from_blog( $user, $blog = 0, $reassign = 0 ) { if ( ! empty( $GLOBALS['remove_breaks'][ $blog ] ) ) { $GLOBALS['_wp_switched_stack'][] = 1; throw new RuntimeException( 'un complemento falló' ); } if ( ! empty( $GLOBALS['remove_fails'][ $blog ] ) ) return new WP_Error( 'user_does_not_exist', 'x' ); if ( $reassign ) { $GLOBALS['authored'][ (int) $reassign ][ $blog ] = ( $GLOBALS['authored'][ (int) $reassign ][ $blog ] ?? 0 ) + ( $GLOBALS['authored'][ (int) $user ][ $blog ] ?? 0 ); unset( $GLOBALS['authored'][ (int) $user ][ $blog ] ); } $GLOBALS['removed'][] = array( (int) $user, (int) $blog, (int) $reassign ); $GLOBALS['members'][ $blog ] = array_values( array_diff( $GLOBALS['members'][ $blog ], array( (int) $user ) ) ); return true; }
function wpmu_delete_user( $id ) { if ( ! empty( $GLOBALS['delete_breaks'] ) ) throw new RuntimeException( 'un complemento falló' ); $GLOBALS['delete_calls'][] = array( 'user', (int) $id ); if ( ! empty( $GLOBALS['delete_fails'] ) ) return false; foreach ( get_blogs_of_user( $id ) as $b => $blog ) unset( $GLOBALS['authored'][ (int) $id ][ $b ] ); unset( $GLOBALS['net_users'][ (int) $id ] ); foreach ( $GLOBALS['members'] as $b => $ids ) $GLOBALS['members'][ $b ] = array_values( array_diff( $ids, array( (int) $id ) ) ); return true; }

/* ---------------- Crear un sitio ---------------- */
function get_subdirectory_reserved_names() { return array( 'page', 'comments', 'blog', 'files', 'feed', 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'embed' ); }
function domain_exists( $domain, $path, $network = 1 ) { foreach ( $GLOBALS['sites'] as $s ) if ( $s->domain === $domain && $s->path === $path ) return (int) $s->blog_id; return null; }
function get_available_languages() { return array( 'es_MX', 'es_ES' ); }
function wpmu_create_user( $login, $pass, $email ) { $GLOBALS['made_pass'] = $pass; if ( ! empty( $GLOBALS['user_fails'] ) ) return false; $id = max( array_keys( $GLOBALS['net_users'] ) ) + 1; $GLOBALS['net_users'][ $id ] = array( 'login' => $login, 'name' => $login, 'email' => $email, 'spam' => '0' ); return $id; }
function wpmu_create_blog( $domain, $path, $title, $user, $meta = array(), $network = 1 ) {
	$GLOBALS['create_calls'][] = array( $domain, $path, $title, (int) $user, $meta, $network );
	if ( ! empty( $GLOBALS['blog_fails'] ) ) return new WP_Error( 'blog_taken', 'Sorry, that site already exists!' );
	$id = max( array_keys( $GLOBALS['sites'] ) ) + 1;
	$GLOBALS['sites'][ $id ]        = (object) array( 'blog_id' => (string) $id, 'site_id' => '1', 'domain' => $domain, 'path' => $path, 'registered' => '2026-12-27 10:00:00', 'last_updated' => '2026-12-27 10:00:00', 'public' => '1', 'archived' => '0', 'mature' => '0', 'spam' => '0', 'deleted' => '0' );
	$GLOBALS['blog_options'][ $id ] = array( 'blogname' => $title, 'stylesheet' => 'clasico', 'template' => 'clasico' );
	$GLOBALS['members'][ $id ]      = array( (int) $user );
	return $id;
}
function get_user_option( $k, $user = 0 ) { return $GLOBALS['user_options'][ (int) $user ][ $k ] ?? false; }
function update_user_option( $user, $k, $v, $global = false ) { $GLOBALS['user_options'][ (int) $user ][ $k ] = $v; return true; }
function wpmu_new_site_admin_notification( $site, $user ) { $GLOBALS['mails'][] = array( 'new_site_admin', (int) $site, (int) $user ); return true; }
function wpmu_welcome_notification( $site, $user, $password, $title, $meta = array() ) { $GLOBALS['mails'][] = array( 'welcome', (int) $site, (int) $user, $password ); return true; }
function wp_send_new_user_notifications( $user, $notify = 'both' ) { $GLOBALS['mails'][] = array( 'choose_password', (int) $user, $notify ); }
function get_admin_url( $id = null, $p = '' ) { return 'https://red.test' . $GLOBALS['sites'][ (int) $id ]->path . 'wp-admin/' . $p; }

/* ---------------- Complementos y temas ---------------- */
$GLOBALS['plugins'] = array(
	'digitalisimo.chatbot/digitalisimo-chatbot.php' => array( 'Name' => 'DIGITALÍSIMO IA Tools', 'Version' => '1.0.92' ),
	'tienda-facil/tienda-facil.php'                  => array( 'Name' => 'Tienda Fácil', 'Version' => '9.1.0' ),
	'formularios/formularios.php'                    => array( 'Name' => 'Formularios de Contacto', 'Version' => '5.9' ),
	'galeria/galeria.php'                            => array( 'Name' => 'Galería Bonita', 'Version' => '2.0' ),
);
function get_plugins() { return $GLOBALS['plugins']; }
function plugin_basename( $file ) { return implode( '/', array_slice( explode( '/', $file ), -2 ) ); }
function validate_plugin( $f ) { return isset( $GLOBALS['plugins'][ $f ] ) ? 0 : new WP_Error( 'plugin_not_found', 'Plugin file does not exist.' ); }
function validate_plugin_requirements( $f ) { return 'galeria/galeria.php' === $f && ! empty( $GLOBALS['needs_php'] ) ? new WP_Error( 'plugin_php_incompatible', '<p>Requiere PHP 9.</p>' ) : true; }
function activate_plugin( $f, $redirect = '', $network = false ) { $GLOBALS['toggle_calls'][] = array( 'on', $f, $network ); if ( ! empty( $GLOBALS['activate_fails'][ $f ] ) ) return new WP_Error( 'fatal', 'El complemento produjo un error fatal.' ); if ( $network ) $GLOBALS['site_options']['active_sitewide_plugins'][ $f ] = time(); return null; }
function deactivate_plugins( $f, $silent = false, $network = null ) { $GLOBALS['toggle_calls'][] = array( 'off', $f, $network ); foreach ( (array) $f as $file ) if ( $network ) unset( $GLOBALS['site_options']['active_sitewide_plugins'][ $file ] ); }
class WP_Theme {
	public $data;
	public function __construct( $data ) { $this->data = $data; }
	public function get( $k ) { return $this->data[ $k ] ?? ''; }
	public static function network_enable_theme( $slugs ) { if ( ! empty( $GLOBALS['theme_fails'] ) ) return; foreach ( (array) $slugs as $s ) $GLOBALS['site_options']['allowedthemes'][ $s ] = true; }
	public static function network_disable_theme( $slugs ) { foreach ( (array) $slugs as $s ) unset( $GLOBALS['site_options']['allowedthemes'][ $s ] ); }
}
function wp_get_themes() { return array( 'clasico' => new WP_Theme( array( 'Name' => 'Clásico' ) ), 'moderno' => new WP_Theme( array( 'Name' => 'Moderno' ) ), 'nuevo' => new WP_Theme( array( 'Name' => 'Nuevo Aire' ) ) ); }

$T    = 'Digitalisimo_AI_Assistant_Tools';
$N    = 'Digitalisimo_AI_Admin_Network';
$AB   = 'digitalisimo-ia/admin-network';
$NAME = 'digitalisimo-ia-admin-network';
$net  = function ( $k ) { return $GLOBALS['site_options'][ $k ] ?? null; };
$log  = function () { return t_json( $GLOBALS['options']['digitalisimo_ai_admin_network_changes'] ?? array() ); };
/** SIN marcar la casilla: hubo tarjeta con casilla y la ruta contestó que falta marcarla (sin ejecutar nada). */
$unchecked = function ( $ev ) { $card = t_card( $ev ); $res = t_unchecked( $ev ); return $card && true === $card['ack'] && is_wp_error( $res ) && 'digitalisimo_assistant_explicit' === $res->get_error_code(); };
$reset     = function () { foreach ( array( 'status_calls', 'delete_calls', 'create_calls', 'mails', 'removed', 'toggle_calls' ) as $k ) $GLOBALS[ $k ] = array(); $GLOBALS['net_writes'] = 0; };
$reset();

/* ---------------- R1: sitio suelto, grupo a pedido, MCP y prefijo ---------------- */
$GLOBALS['multisite'] = false;
check( class_exists( $N ) && false === $N::available(), 'R1: en un sitio suelto la herramienta no aplica' );
check( class_exists( $N ) && ! in_array( $AB, Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'R1: en un sitio suelto el MCP no la ofrece' );
$deny = class_exists( $N ) ? $N::permission( array( 'action' => 'sites' ) ) : null;
check( is_wp_error( $deny ) && false !== strpos( $deny->get_error_message(), 'no es una red de sitios' ) && is_wp_error( $N::execute( array( 'action' => 'site_delete', 'site' => 'tienda' ) ) ) && array() === $GLOBALS['delete_calls'], 'R1: llamada directa en un sitio suelto: se niega y no hace nada' );
$GLOBALS['multisite'] = true;
Digitalisimo_AI_Assistant_Ability::init();
Digitalisimo_AI_Assistant_Ability::register();
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre ) { if ( class_exists( 'Digitalisimo_AI_Admin_Network' ) ) Digitalisimo_AI_Admin_Network::reset(); return $pre; } );
$catalog = $T::catalog();
check( isset( $catalog[ $AB ] ) && ! isset( $T::offered( $catalog )[ $AB ] ) && isset( $T::offered( $catalog, array( 'red' ) )[ $AB ] ), 'R1: en una red existe, no viaja en cada petición y entra con el grupo «red»' );
check( 'red' === $T::group_of( $AB ) && in_array( $AB, Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'R1: su grupo es «red» y el MCP del sitio la ofrece' );
check( $T::not_applied( new WP_Error( 'digitalisimo_ia_admin_network_main', 'x', array( 'status' => 422 ) ) ) && ! $T::not_applied( new WP_Error( 'digitalisimo_ia_admin_network_delete_failed', 'x', array( 'status' => 500 ) ) ), 'R1: un 4xx suyo es «no se aplicó»; un 500, no' );
$def = wp_get_ability( $AB );
check( $def && ! isset( $def->get_input_schema()['properties']['seal'] ) && strlen( $def->get_description() ) < 900, 'R1: descripción corta y sin la huella en el esquema: ' . ( $def ? strlen( $def->get_description() ) : 0 ) );
foreach ( array( 'site_delete' => 'destructive', 'site_create' => 'destructive', 'user_super' => 'destructive', 'user_delete' => 'destructive', 'plugin_network' => 'destructive', 'theme_network' => 'write', 'sites' => 'read', 'options' => 'read' ) as $action => $kind ) {
	check( $kind === $N::kind_filter( 'write', $AB, array( 'action' => $action ) ), 'R1: ' . $action . ' es ' . $kind );
}
check( 'destructive' === $N::kind_filter( 'write', $AB, array( 'action' => 'site_status', 'site' => 'tienda', 'set' => array( 'archived' => true ) ) ) && 'write' === $N::kind_filter( 'write', $AB, array( 'action' => 'site_status', 'site' => 'tienda', 'set' => array( 'mature' => true ) ) ), 'R1: esconder un sitio es un cambio importante; marcarlo para adultos, uno sencillo' );

/* ---------------- R2: sólo quien administra la red, con el permiso exacto ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'sites' ), '¿qué sitios tiene mi red?' );
check( 'ok' === t_status( $ev ) && ! t_card( $ev ), 'R2: quien administra la red la usa (el chat corre en la red simulada): ' . t_status( $ev ) . ' ' . t_error( $ev ) );
$GLOBALS['user'] = 2;
$GLOBALS['users'][2]['caps'][] = 'manage_options';
foreach ( array( array( 'action' => 'sites' ), array( 'action' => 'site_delete', 'site' => 'tienda' ), array( 'action' => 'settings' ) ) as $input ) {
	$ev = t_ask( $NAME, $input );
	check( ! t_card( $ev ) && 'denied' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'sólo la maneja quien administra la red' ), 'R2: el administrador de un sitio no entra a ' . $input['action'] . ': ' . t_status( $ev ) . ' ' . t_error( $ev ) );
}
$GLOBALS['user'] = 1;
$GLOBALS['users'][1]['caps'] = array_values( array_diff( $GLOBALS['users'][1]['caps'], array( 'delete_sites' ) ) );
$ev = t_ask( $NAME, array( 'action' => 'site_delete', 'site' => 'tienda' ) );
check( ! t_card( $ev ) && 'denied' === t_status( $ev ), 'R2: sin el permiso exacto de borrar sitios, se niega: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
$GLOBALS['users'][1]['caps'][] = 'delete_sites';
foreach ( array(
	'una clave de otra acción' => array( array( 'action' => 'site_delete', 'site' => 'tienda', 'user' => 'caro' ), '«user» no va con site_delete, que sólo lleva: site' ),
	'una clave desconocida'    => array( array( 'action' => 'site_delete', 'site' => 'tienda', 'force' => true ), 'no conoce «force»' ),
	'una acción que no existe' => array( array( 'action' => 'site_move', 'site' => 'tienda' ), 'Esa acción no existe' ),
	'una clave en una lectura' => array( array( 'action' => 'plugins', 'search' => 'x' ), 'no va con plugins, que no lleva nada más' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( ! t_card( $ev ) && 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), $case[1] ) && array() === $GLOBALS['delete_calls'], 'R2: ' . $what . ' es un error que dice lo válido: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
}

/* ---------------- R3: las lecturas ---------------- */
$before = serialize( array( $GLOBALS['site_options'], $GLOBALS['sites'], $GLOBALS['net_users'] ) );
$reset();
$ev   = t_ask( $NAME, array( 'action' => 'sites' ), '¿qué sitios tiene mi red?' );
$data = t_sent()['datos'] ?? array();
check( 4 === ( $data['total'] ?? 0 ) && 'Red Principal' === ( $data['sitios'][0]['nombre'] ?? '' ) && true === ( $data['sitios'][0]['principal'] ?? null ) && true === ( $data['sitios'][0]['es_este_sitio'] ?? null ) && 'red.test/tienda' === ( $data['sitios'][1]['direccion'] ?? '' ) && 2 === ( $data['sitios'][1]['usuarios'] ?? 0 ) && 'archivado' === ( $data['sitios'][2]['estado'] ?? '' ) && 'público' === ( $data['sitios'][1]['estado'] ?? '' ) && '2026-02-10' === ( $data['sitios'][1]['creado'] ?? '' ), 'R3: sites dice nombre, dirección, estado en llano, fechas, usuarios y cuál es el principal: ' . t_json( $data ) );
$ev   = t_ask( $NAME, array( 'action' => 'sites', 'search' => 'viejo' ) );
check( 1 === ( t_sent()['datos']['total'] ?? 0 ) && 'Sitio Viejo' === ( t_sent()['datos']['sitios'][0]['nombre'] ?? '' ), 'R3: sites busca por dirección' );
$ev   = t_ask( $NAME, array( 'action' => 'users' ) );
$data = t_sent()['datos'] ?? array();
check( 5 === ( $data['total'] ?? 0 ) && true === ( $data['usuarios'][0]['administra_la_red'] ?? null ) && true === ( $data['usuarios'][0]['es_tu_usuario'] ?? null ) && 'caro' === ( $data['usuarios'][4]['usuario'] ?? '' ) && 2 === ( $data['usuarios'][4]['sitios'] ?? 0 ) && ! isset( $data['usuarios'][4]['administra_la_red'] ), 'R3: users dice quién administra la red y en cuántos sitios está cada quien: ' . t_json( $data ) );
check( false === strpos( t_json( $data ), 'pass' ) && false === strpos( t_json( $data ), 'hash' ), 'R3: users no trae nada de contraseñas' );
$ev   = t_ask( $NAME, array( 'action' => 'plugins' ) );
$data = t_sent()['datos'] ?? array();
check( array( 'DIGITALÍSIMO IA Tools', 'Tienda Fácil' ) === ( $data['activos_en_toda_la_red'] ?? null ) && array( 'Formularios de Contacto', 'Galería Bonita' ) === ( $data['instalados_sin_activar_para_la_red'] ?? null ), 'R3: plugins separa lo activo para toda la red: ' . t_json( $data ) );
$ev   = t_ask( $NAME, array( 'action' => 'themes' ) );
$data = t_sent()['datos']['temas'] ?? array();
check( array( 'nombre' => 'Clásico', 'habilitado_en_la_red' => true, 'sitios_que_lo_usan' => 2 ) === ( $data[0] ?? null ) && array( 'nombre' => 'Nuevo Aire', 'habilitado_en_la_red' => false, 'sitios_que_lo_usan' => 0 ) === ( $data[2] ?? null ), 'R3: themes dice cuáles están habilitados y cuántos sitios usan cada uno: ' . t_json( $data ) );
$ev   = t_ask( $NAME, array( 'action' => 'settings' ) );
$data = t_sent()['datos']['ajustes_de_la_red'] ?? array();
check( 'Red de Prueba' === ( $data['network_name'] ?? '' ) && 'none' === ( $data['registration'] ?? '' ) && array( 'www', 'admin' ) === ( $data['banned_names'] ?? null ) && 100 === ( $data['upload_space_mb'] ?? 0 ) && array( 'jpg', 'png', 'pdf' ) === ( $data['upload_file_types'] ?? null ) && false === ( $data['upload_space_check'] ?? null ) && false === ( $data['plugins_menu'] ?? null ), 'R3: settings trae los ajustes de la red con su valor: ' . t_json( $data ) );
$ev   = t_ask( $NAME, array( 'action' => 'options' ) );
$data = t_sent()['datos']['ayuda'] ?? array();
check( 'site, set' === ( $data['claves_por_accion']['site_status'] ?? '' ) && false !== strpos( (string) ( $data['settings_update']['registration'] ?? '' ), 'none (nadie)' ) && false !== strpos( (string) ( $data['site_create'] ?? '' ), 'carpeta' ), 'R3: options dice qué lleva cada acción y qué admite cada ajuste: ' . t_json( $data['claves_por_accion'] ?? null ) );
check( $before === serialize( array( $GLOBALS['site_options'], $GLOBALS['sites'], $GLOBALS['net_users'] ) ) && 0 === $GLOBALS['net_writes'] && array() === $GLOBALS['mails'] && '[]' === $log(), 'R3: ninguna lectura escribió nada ni mandó correo' );

/* ---------------- R4: estado de un sitio ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'site_status', 'site' => 'Tienda de Flores', 'set' => array( 'archived' => true, 'public' => true ) ), 'archiva la tienda' );
$card = t_card( $ev );
check( $card && 'Voy a cambiar el sitio red.test/tienda («Tienda de Flores») de tu red: queda archivado: deja de verse para sus visitantes y sus usuarios no pueden entrar, sin borrar nada.' === $card['text'] && true === $card['undo'] && empty( $card['ack'] ), 'R4: la tarjeta sale de la diferencia real (lo que ya estaba igual no se nombra): ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && in_array( array( 'Dirección', 'red.test/tienda' ), $card['details'], true ) && in_array( array( 'Número de sitio', '2' ), $card['details'], true ), 'R4: los detalles dicen qué sitio es, sin duda: ' . t_json( $card['details'] ?? null ) );
check( array() === $GLOBALS['status_calls'] && '0' === $GLOBALS['sites'][2]->archived, 'R4: antes de «Sí» no cambia nada' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && array( array( 2, 'archived', '1' ) ) === $GLOBALS['status_calls'] && '1' === $GLOBALS['sites'][2]->archived, 'R4: con «Sí» se archiva ese sitio y sólo eso: ' . t_json( $step ) . t_json( $GLOBALS['status_calls'] ) );
$id = t_sent()['datos']['change_id'] ?? '';
$ev = t_ask( $NAME, array( 'action' => 'undo' ), 'deshaz eso' );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'deja de estar archivado: vuelve a verse' ) && false !== strpos( $card['text'], 'así estaba antes de mi cambio' ), 'R4: la tarjeta de deshacer dice a qué regresa: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && '0' === $GLOBALS['sites'][2]->archived && '1' === $GLOBALS['sites'][2]->public, 'R4: deshacer lo deja idéntico: ' . t_json( $step ) );
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $id ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'ya se deshizo' ), 'R4: no se deshace dos veces' );
$reset();
foreach ( array(
	'el sitio principal'       => array( array( 'action' => 'site_status', 'site' => 'Red Principal', 'set' => array( 'archived' => true ) ), 'es el sitio principal de la red' ),
	'el principal como spam'   => array( array( 'action' => 'site_status', 'site' => '1', 'set' => array( 'spam' => true ) ), 'es el sitio principal de la red' ),
	'un estado que no existe'  => array( array( 'action' => 'site_status', 'site' => 'tienda', 'set' => array( 'hidden' => true ) ), 'Sólo admite: archived, deactivated, spam, public y mature' ),
	'un valor que no es sí/no' => array( array( 'action' => 'site_status', 'site' => 'tienda', 'set' => array( 'spam' => 'quizá' ) ), 'sólo admite true o false' ),
	'un sitio que no existe'   => array( array( 'action' => 'site_status', 'site' => 'zapatos', 'set' => array( 'spam' => true ) ), 'No encontré ningún sitio de la red que se llame «zapatos»' ),
	'sin decir cuál'           => array( array( 'action' => 'site_status', 'set' => array( 'spam' => true ) ), 'Falta site' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( ! t_card( $ev ) && 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), $case[1] ) && array() === $GLOBALS['status_calls'], 'R4: ' . $what . ' se niega sin tarjeta: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
}
$ev = t_ask( $NAME, array( 'action' => 'site_status', 'site' => 'blog', 'set' => array( 'archived' => true ) ) );
check( ! t_card( $ev ) && true === ( t_sent()['datos']['sin_cambios'] ?? null ) && false !== strpos( (string) ( t_sent()['datos']['mensaje'] ?? '' ), 'El sitio red.test/blog («Blog de Viajes») ya está así' ) && array() === $GLOBALS['status_calls'], 'R4: lo que ya está así no cambia nada ni saca tarjeta: ' . t_json( t_sent() ) );
$GLOBALS['blog'] = 4;
$ev = t_ask( $NAME, array( 'action' => 'site_status', 'site' => 'viejo', 'set' => array( 'deactivated' => true ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'es el sitio desde el que estás hablando conmigo' ), 'R4: el sitio desde el que se chatea no se esconde: ' . t_error( $ev ) );
$GLOBALS['blog'] = 1;
$ev = t_ask( $NAME, array( 'action' => 'site_status', 'site' => 'viejo', 'set' => array( 'deactivated' => true, 'mature' => true ) ) );
$GLOBALS['status_fails'] = array( 'mature' => true );
$step = t_yes( $ev );
check( 'unknown' === ( $step['status'] ?? '' ) && '0' === $GLOBALS['sites'][4]->deleted && 1 === count( $GLOBALS['options']['digitalisimo_ai_admin_network_changes'] ) && false !== strpos( t_json( t_sent() ), 'quedó como estaba' ), 'R4: si un estado no queda, es un 500, se regresa lo hecho y no queda nada que deshacer: ' . t_json( $step ) . $log() );
unset( $GLOBALS['status_fails'] );
$ev = t_ask( $NAME, array( 'action' => 'site_status', 'site' => 'viejo', 'set' => array( 'spam' => true ) ) );
t_yes( $ev );
$GLOBALS['sites'][4]->spam = '0'; // Alguien lo cambió después en el escritorio.
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'alguien volvió a cambiar lo mismo' ), 'R4: si alguien lo cambió después, no se deshace: ' . t_error( $ev ) );

/* ---------------- R5: borrar un sitio ---------------- */
$reset();
$ev   = t_ask( $NAME, array( 'action' => 'site_delete', 'site' => 'red.test/tienda' ), 'borra el sitio de la tienda' );
$card = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['ack'] && false === $card['undo'] && 'Sí, entiendo que el sitio red.test/tienda («Tienda de Flores») se borra para siempre.' === $card['ack_label'] && 'Borrar un sitio no se puede deshacer.' === $card['final'], 'R5: borrar un sitio siempre pide casilla y no se deshace: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Voy a borrar de tu red el sitio red.test/tienda («Tienda de Flores»): se borra TODO lo suyo: su contenido (tiene 12 entradas y 5 páginas), sus archivos subidos y sus ajustes. Las cuentas de sus usuarios (2 personas) no se borran: siguen en la red. Antes conviene tener un respaldo reciente de ese sitio.' === $card['text'], 'R5: la tarjeta dice qué se borra, cuánto tiene y recomienda respaldo: ' . ( $card['text'] ?? '' ) );
check( $card && array( array( 'Dirección', 'red.test/tienda' ), array( 'Sitio', 'Tienda de Flores' ), array( 'Número de sitio', '2' ), array( 'Creado', '2026-02-10' ) ) === $card['details'], 'R5: los detalles identifican el sitio sin duda: ' . t_json( $card['details'] ?? null ) );
check( ! preg_match( '/\b(blog_id|delete|drop|multisite|wpmu)\b/i', (string) ( $card['text'] ?? '' ) . ( $card['ack_label'] ?? '' ) ), 'R5: en llano, sin nombres internos' );
check( array() === $GLOBALS['delete_calls'] && isset( $GLOBALS['sites'][2] ), 'R5: antes de «Sí» no se borra nada' );
check( $unchecked( $ev ) && array() === $GLOBALS['delete_calls'] && isset( $GLOBALS['sites'][2] ), 'R5: SIN marcar la casilla no se borra nada' );
ob_start();
$step = t_yes( $ev );
$out  = ob_get_clean();
check( 'ok' === ( $step['status'] ?? '' ) && array( array( 'site', 2, true ) ) === $GLOBALS['delete_calls'] && ! isset( $GLOBALS['sites'][2] ) && '' === $out, 'R5: con la casilla se borra ese sitio y sólo ese, sin imprimir nada del núcleo: ' . t_json( $step ) . $out );
check( 0 === strpos( (string) ( t_sent()['datos']['hecho'] ?? '' ), 'Borré el sitio red.test/tienda («Tienda de Flores»)' ) && empty( t_sent()['datos']['change_id'] ) && isset( $GLOBALS['net_users'][5] ), 'R5: lo dice, no ofrece deshacer y las cuentas siguen: ' . t_json( t_sent() ) );
$reset();
foreach ( array(
	'el sitio principal'        => array( array( 'action' => 'site_delete', 'site' => 'Red Principal' ), 'es el sitio principal de la red: no se puede borrar' ),
	'el principal por número'   => array( array( 'action' => 'site_delete', 'site' => '1' ), 'es el sitio principal de la red' ),
	'un sitio que ya no existe' => array( array( 'action' => 'site_delete', 'site' => 'tienda' ), 'No encontré ningún sitio de la red' ),
	'un número que no existe'   => array( array( 'action' => 'site_delete', 'site' => '99' ), 'No hay un sitio con el número 99' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( ! t_card( $ev ) && 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), $case[1] ) && array() === $GLOBALS['delete_calls'], 'R5: ' . $what . ' se niega sin tarjeta: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
}
$GLOBALS['blog'] = 4;
$ev = t_ask( $NAME, array( 'action' => 'site_delete', 'site' => 'viejo' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'es el sitio desde el que estás hablando conmigo' ) && array() === $GLOBALS['delete_calls'], 'R5: el sitio desde el que se chatea no se borra: ' . t_error( $ev ) );
$GLOBALS['blog'] = 1;
$ev = t_ask( $NAME, array( 'action' => 'site_delete', 'site' => 'viejo' ) );
$GLOBALS['site_posts'][4]['post'] = 9; // Entre la tarjeta y el «Sí» alguien publicó más.
$step = t_yes( $ev );
check( 'ok' !== ( $step['status'] ?? '' ) && array() === $GLOBALS['delete_calls'] && isset( $GLOBALS['sites'][4] ), 'R5: si lo que dijo la tarjeta cambió antes del «Sí», no se borra: ' . t_json( $step ) );
$ev = t_ask( $NAME, array( 'action' => 'site_delete', 'site' => 'viejo' ) );
$GLOBALS['delete_fails'] = true;
$step = t_yes( $ev );
check( 'unknown' === ( $step['status'] ?? '' ) && false !== strpos( t_json( t_sent() ), 'No pude terminar de borrar el sitio red.test\\/viejo («Sitio Viejo»)' ) && false !== strpos( t_json( t_sent() ), 'desactivado' ), 'R5: un borrado que no termina es un 500 que dice cómo quedó (nunca «no se hizo»): ' . t_json( $step ) );
unset( $GLOBALS['delete_fails'] );
$GLOBALS['sites'][4]->deleted = '0';
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( ! t_card( $ev ) || false === strpos( t_card( $ev )['text'], 'red.test/viejo («Sitio Viejo») de tu red: se reactiva' ), 'R5: un borrado no queda como algo que se pueda deshacer' );

/* ---------------- R6: crear un sitio ---------------- */
$reset();
$had   = count( $GLOBALS['sites'] );
$ev    = t_ask( $NAME, array( 'action' => 'site_create', 'address' => 'Cafe', 'title' => 'Café del Centro', 'admin' => 'dana@correo.test', 'language' => 'es_MX' ), 'crea un sitio para el café' );
$card  = t_card( $ev );
check( $card && true === $card['ack'] && false === $card['undo'] && 'Voy a crear un sitio nuevo en tu red: red.test/cafe («Café del Centro»). Lo va a administrar una cuenta nueva, con el correo dana@correo.test y el usuario «cafe»: WordPress le manda un correo para que elija su contraseña y otro de bienvenida. Su idioma: es_MX.' === $card['text'] && 'Sí, crea el sitio y que dana@correo.test lo administre.' === $card['ack_label'], 'R6: la tarjeta dice dónde queda, quién lo administra y qué correos salen: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $unchecked( $ev ) && array() === $GLOBALS['create_calls'] && array() === $GLOBALS['mails'] && ! isset( $GLOBALS['net_users'][6] ) && $had === count( $GLOBALS['sites'] ), 'R6: SIN marcar la casilla no se crea ni la cuenta ni el sitio, ni sale ningún correo' );
$step = t_yes( $ev );
$new  = max( array_keys( $GLOBALS['sites'] ) );
check( 'ok' === ( $step['status'] ?? '' ) && array( array( 'red.test', '/cafe/', 'Café del Centro', 6, array( 'public' => 1, 'WPLANG' => 'es_MX' ), 1 ) ) === $GLOBALS['create_calls'] && 'cafe' === ( $GLOBALS['net_users'][6]['login'] ?? '' ) && $new === ( $GLOBALS['user_options'][6]['primary_blog'] ?? 0 ), 'R6: con la casilla se crea como la pantalla del núcleo: ' . t_json( $step ) . t_json( $GLOBALS['create_calls'] ) );
check( array( array( 'new_site_admin', $new, 6 ), array( 'welcome', $new, 6, 'N/A' ), array( 'choose_password', 6, 'user' ) ) === $GLOBALS['mails'], 'R6: el correo de bienvenida va sin contraseña y la persona recibe el de elegir la suya: ' . t_json( $GLOBALS['mails'] ) );
$pass = (string) ( $GLOBALS['made_pass'] ?? '' );
check( strlen( $pass ) >= 20 && false === strpos( t_json( t_sent() ), $pass ) && false === strpos( t_json( $step ), $pass ) && false === strpos( t_json( $GLOBALS['model_calls'] ), $pass ) && false === strpos( t_json( $GLOBALS['options'] ), $pass ) && false === strpos( t_json( $GLOBALS['mails'] ), $pass ), 'R6: la contraseña al azar no aparece en el resultado, el modelo, el registro ni los correos' );
check( 'red.test/cafe' === ( t_sent()['datos']['sitio']['direccion'] ?? '' ) && 'https://red.test/cafe/wp-admin/' === ( t_sent()['datos']['sitio']['escritorio'] ?? '' ) && false !== strpos( (string) ( t_sent()['datos']['nota'] ?? '' ), 'site_delete' ) && empty( t_sent()['datos']['change_id'] ), 'R6: el resultado da la dirección y dice que no se deshace solo: ' . t_json( t_sent() ) );
$reset();
$ev   = t_ask( $NAME, array( 'action' => 'site_create', 'address' => 'notas', 'title' => 'Notas', 'admin' => 'Caro Autora' ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'Lo va a administrar «Caro Autora» (su usuario es caro y su correo, caro@red.test), que ya tiene cuenta: le llega el correo de bienvenida del sitio.' ) && false === strpos( $card['text'], 'idioma' ), 'R6: con alguien que ya tiene cuenta no se crea otra: ' . ( $card['text'] ?? t_error( $ev ) ) );
$count = count( $GLOBALS['net_users'] );
$step  = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && $count === count( $GLOBALS['net_users'] ) && 5 === ( $GLOBALS['create_calls'][0][3] ?? 0 ) && array( 'public' => 1 ) === ( $GLOBALS['create_calls'][0][4] ?? null ) && ! in_array( 'choose_password', array_column( $GLOBALS['mails'], 0 ), true ), 'R6: el sitio queda a su nombre y no sale correo de contraseña: ' . t_json( $GLOBALS['mails'] ) );
$reset();
foreach ( array(
	'una dirección con espacios' => array( array( 'action' => 'site_create', 'address' => 'mi sitio', 'title' => 'X', 'admin' => 'caro' ), 'con letras, números y guiones' ),
	'una dirección con ruta'     => array( array( 'action' => 'site_create', 'address' => 'a/b', 'title' => 'X', 'admin' => 'caro' ), 'con letras, números y guiones' ),
	'una palabra reservada'      => array( array( 'action' => 'site_create', 'address' => 'wp-admin', 'title' => 'X', 'admin' => 'caro' ), 'WordPress usa para otra cosa' ),
	'una dirección ya usada'     => array( array( 'action' => 'site_create', 'address' => 'viejo', 'title' => 'X', 'admin' => 'caro' ), 'Ya hay un sitio en red.test/viejo' ),
	'sin nombre'                 => array( array( 'action' => 'site_create', 'address' => 'otro', 'admin' => 'caro' ), 'Falta title' ),
	'sin administrador'          => array( array( 'action' => 'site_create', 'address' => 'otro', 'title' => 'X' ), 'Falta admin' ),
	'alguien que no existe'      => array( array( 'action' => 'site_create', 'address' => 'otro', 'title' => 'X', 'admin' => 'Zoe' ), 'dame su correo en admin' ),
	'un usuario que ya existe'   => array( array( 'action' => 'site_create', 'address' => 'caro', 'title' => 'X', 'admin' => 'nueva@correo.test' ), 'ya hay una con ese nombre' ),
	'un idioma sin instalar'     => array( array( 'action' => 'site_create', 'address' => 'otro', 'title' => 'X', 'admin' => 'caro', 'language' => 'fr_FR' ), 'no está instalado en la red. Hay: en_US, es_MX y es_ES' ),
	'una contraseña'             => array( array( 'action' => 'site_create', 'address' => 'otro', 'title' => 'X', 'admin' => 'caro', 'password' => 'secreta' ), 'no conoce «password»' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( ! t_card( $ev ) && 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), $case[1] ) && array() === $GLOBALS['create_calls'], 'R6: ' . $what . ' se niega sin tarjeta: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
}
$GLOBALS['subdomains'] = true;
$ev   = t_ask( $NAME, array( 'action' => 'site_create', 'address' => 'blog', 'title' => 'Otro Blog', 'admin' => 'caro' ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'blog.red.test («Otro Blog»)' ), 'R6: en una red por subdominios la dirección es un subdominio (y ahí «blog» no está reservada): ' . ( $card['text'] ?? t_error( $ev ) ) );
$GLOBALS['subdomains'] = false;
$count = count( $GLOBALS['net_users'] );
$ev    = t_ask( $NAME, array( 'action' => 'site_create', 'address' => 'taller', 'title' => 'Taller', 'admin' => 'fer@correo.test' ) );
$GLOBALS['blog_fails'] = true;
$step  = t_yes( $ev );
check( 'unknown' === ( $step['status'] ?? '' ) && $count === count( $GLOBALS['net_users'] ) && array( 'user', $count + 1 ) === end( $GLOBALS['delete_calls'] ) && array() === $GLOBALS['mails'] && false !== strpos( t_json( t_sent() ), 'quedó como estaba' ), 'R6: si el sitio no se puede crear, la cuenta recién creada se quita, no sale correo y es un 500: ' . t_json( $step ) . t_json( $GLOBALS['delete_calls'] ) );
unset( $GLOBALS['blog_fails'] );

/* ---------------- R7: administración de la red ---------------- */
$reset();
$ev   = t_ask( $NAME, array( 'action' => 'user_super', 'user' => 'Caro Autora', 'grant' => true ), 'haz a Caro administradora de la red' );
$card = t_card( $ev );
check( $card && true === $card['ack'] && true === $card['undo'] && 'Voy a hacer a «Caro Autora» (su usuario es caro y su correo, caro@red.test) administrador de toda la red: va a poder hacer todo en todos los sitios, también crear y borrar sitios, cuentas, complementos y temas.' === $card['text'] && in_array( array( 'Usuario', 'caro' ), $card['details'], true ) && in_array( array( 'Correo', 'caro@red.test' ), $card['details'], true ) && 'Sí, que «Caro Autora» (su usuario es caro y su correo, caro@red.test) administre toda la red.' === $card['ack_label'], 'R7: dar la administración de la red pide casilla y dice quién es: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $unchecked( $ev ) && ! is_super_admin( 5 ), 'R7: SIN marcar la casilla no se le da nada' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && is_super_admin( 5 ) && array( 'ana', 'beto', 'caro' ) === $net( 'site_admins' ), 'R7: con la casilla, administra la red: ' . t_json( $step ) );
$ev   = t_ask( $NAME, array( 'action' => 'undo' ), 'deshaz eso' );
$card = t_card( $ev );
check( $card && true === $card['ack'] && false !== strpos( $card['text'], 'Voy a quitarle a «Caro Autora» (su usuario es caro y su correo, caro@red.test) la administración de la red' ), 'R7: deshacer también pide casilla (quita permisos): ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && ! is_super_admin( 5 ) && array( 'ana', 'beto' ) === $net( 'site_admins' ), 'R7: deshacer la deja como estaba: ' . t_json( $step ) );
foreach ( array(
	'quitársela a uno mismo'          => array( array( 'action' => 'user_super', 'user' => 'ana', 'grant' => false ), 'No te quito a ti la administración de la red' ),
	'dársela a quien ya la tiene'     => array( array( 'action' => 'user_super', 'user' => 'beto', 'grant' => true ), 'ya administra la red' ),
	'quitársela a quien no la tiene'  => array( array( 'action' => 'user_super', 'user' => 'caro', 'grant' => false ), 'ya no administra la red' ),
	'sin decir si dar o quitar'       => array( array( 'action' => 'user_super', 'user' => 'caro' ), 'Falta grant' ),
	'alguien que no existe'           => array( array( 'action' => 'user_super', 'user' => 'Zoe', 'grant' => true ), 'No encontré a nadie en la red que se llame «Zoe»' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( ! t_card( $ev ) && ( 'error' === t_status( $ev ) || true === ( t_sent()['datos']['sin_cambios'] ?? null ) ) && false !== strpos( t_error( $ev ), $case[1] ) && array( 'ana', 'beto' ) === $net( 'site_admins' ), 'R7: ' . $what . ' se niega sin tarjeta: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
}
$GLOBALS['user'] = 4;
$GLOBALS['users'][4] = array( 'name' => 'Beto Dueño', 'caps' => $GLOBALS['users'][1]['caps'] );
$ev = t_ask( $NAME, array( 'action' => 'user_super', 'user' => 'ana', 'grant' => false ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'tiene el correo de administración de la red' ), 'R7: como el núcleo, no se le quita a quien tiene el correo de administración de la red: ' . t_error( $ev ) );
$GLOBALS['site_options']['site_admins'] = array( 'ana' );
$GLOBALS['site_options']['admin_email'] = 'otra@red.test';
$GLOBALS['users'][2]['caps'] = $GLOBALS['users'][1]['caps'];
$GLOBALS['user'] = 2; // Alguien con los permisos de la red por otro camino, pero que no es administrador de la red.
$ev = t_ask( $NAME, array( 'action' => 'user_super', 'user' => 'ana', 'grant' => false ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'es la única persona que administra la red' ) && array( 'ana' ) === $net( 'site_admins' ), 'R7: nunca se le quita a la última persona que administra la red: ' . t_error( $ev ) );
$GLOBALS['user'] = 1;
$GLOBALS['users'][2]['caps'] = array( 'edit_posts', 'read' );
$GLOBALS['site_options']['site_admins'] = array( 'ana', 'beto' );
$GLOBALS['site_options']['admin_email'] = 'ana@red.test';
$GLOBALS['super_admins'] = array( 'ana', 'beto' );
$ev = t_ask( $NAME, array( 'action' => 'user_super', 'user' => 'caro', 'grant' => true ) );
check( ! t_card( $ev ) && 'blocked' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'está fijado en el archivo de configuración del servidor' ), 'R7: si la lista la fija la configuración, se dice como ajuste del sitio: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
unset( $GLOBALS['super_admins'] );
$ev = t_ask( $NAME, array( 'action' => 'user_super', 'user' => 'caro', 'grant' => true ) );
$GLOBALS['super_fails'] = true;
$step = t_yes( $ev );
check( 'unknown' === ( $step['status'] ?? '' ) && ! is_super_admin( 5 ), 'R7: si el núcleo no lo hace, es un 500 y no queda como hecho: ' . t_json( $step ) );
unset( $GLOBALS['super_fails'] );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( ! t_card( $ev ) || false === strpos( (string) t_card( $ev )['text'], 'Caro' ), 'R7: lo que no llegó a hacerse no queda para deshacer' );

/* ---------------- R8: borrar una cuenta de la red ---------------- */
$reset();
$GLOBALS['members'][4] = array( 5, 2 );
$ev   = t_ask( $NAME, array( 'action' => 'user_delete', 'user' => 'caro@red.test', 'content' => 'delete' ), 'borra la cuenta de Caro' );
$card = t_card( $ev );
$mine = array_values( array_filter( $GLOBALS['members'], function ( $ids ) { return in_array( 5, $ids, true ); } ) );
check( $card && true === $card['ack'] && false === $card['undo'] && 'Borrar una cuenta no se puede deshacer.' === $card['final'] && 'Sí, entiendo que la cuenta de «Caro Autora» (su usuario es caro y su correo, caro@red.test) se borra para siempre.' === $card['ack_label'] && 0 === strpos( $card['text'], 'Voy a borrar la cuenta de «Caro Autora» (su usuario es caro y su correo, caro@red.test) de toda la red: ya no va a poder entrar a ningún sitio. Está en ' . count( $mine ) . ' sitios: ' ) && false !== strpos( $card['text'], 'se borran con la cuenta (las entradas y las páginas van a la papelera de su sitio).' ), 'R8: borrar una cuenta pide casilla y dice dónde está y qué pasa con su contenido: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && in_array( array( 'Usuario', 'caro' ), $card['details'], true ) && in_array( array( 'Correo', 'caro@red.test' ), $card['details'], true ) && in_array( array( 'Cuenta creada', '2025-03-05' ), $card['details'], true ) && in_array( array( 'Sitio', 'red.test/viejo («Sitio Viejo»): 2 contenidos' ), $card['details'], true ), 'R8: los detalles dicen quién es y cada sitio con su contenido: ' . t_json( $card['details'] ?? null ) );
check( $unchecked( $ev ) && array() === $GLOBALS['delete_calls'] && isset( $GLOBALS['net_users'][5] ), 'R8: SIN marcar la casilla no se borra nada' );
$ev2 = t_ask( $NAME, array( 'action' => 'user_delete', 'user' => 'caro', 'content' => 'reassign', 'to' => 'Sus Suscrita' ) );
check( ! t_card( $ev2 ) && false !== strpos( t_error( $ev2 ), '«Sus Suscrita» (su usuario es sus) no es parte del sitio red.test/viejo («Sitio Viejo»)' ) && array() === $GLOBALS['removed'], 'R8: no se le pasa el contenido a quien no es parte de ese sitio: ' . t_error( $ev2 ) );
foreach ( array(
	'uno mismo'                 => array( array( 'action' => 'user_delete', 'user' => 'ana', 'content' => 'delete' ), 'No borro tu propia cuenta' ),
	'quien administra la red'   => array( array( 'action' => 'user_delete', 'user' => 'beto', 'content' => 'delete' ), 'administra la red: WordPress no deja borrar su cuenta' ),
	'sin decir qué pasa con lo suyo' => array( array( 'action' => 'user_delete', 'user' => 'caro' ), 'Falta content' ),
	'pasárselo a sí misma'      => array( array( 'action' => 'user_delete', 'user' => 'caro', 'content' => 'reassign', 'to' => 'caro' ), 'no se puede pasar a la misma cuenta' ),
	'reasignar sin decir a quién' => array( array( 'action' => 'user_delete', 'user' => 'caro', 'content' => 'reassign' ), 'Falta to' ),
	'to sin reasignar'          => array( array( 'action' => 'user_delete', 'user' => 'caro', 'content' => 'delete', 'to' => 'eli' ), 'to sólo va con content reassign' ),
) as $what => $case ) {
	$ev2 = t_ask( $NAME, $case[0] );
	check( ! t_card( $ev2 ) && 'error' === t_status( $ev2 ) && false !== strpos( t_error( $ev2 ), $case[1] ) && array() === $GLOBALS['delete_calls'], 'R8: ' . $what . ' se niega sin tarjeta: ' . t_status( $ev2 ) . ' ' . t_error( $ev2 ) );
}
// Caro sólo queda en «Sitio Viejo» (y en los que se crearon a su nombre): se lo pasa a Eli, que es parte de ese sitio.
foreach ( $GLOBALS['members'] as $blog => $ids ) if ( 4 !== $blog ) $GLOBALS['members'][ $blog ] = array_values( array_diff( $ids, array( 5 ) ) );
$ev   = t_ask( $NAME, array( 'action' => 'user_delete', 'user' => 'caro', 'content' => 'reassign', 'to' => 'eli' ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'Está en un sitio: red.test/viejo («Sitio Viejo»), y tiene 2 contenidos a su nombre: pasan a «Eli Editora» (su usuario es eli y su correo, eli@red.test) en cada sitio.' ), 'R8: reasignar dice a quién pasa: ' . ( $card['text'] ?? t_error( $ev ) ) );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && array( array( 5, 4, 2 ) ) === $GLOBALS['removed'] && array( array( 'user', 5 ) ) === $GLOBALS['delete_calls'] && ! isset( $GLOBALS['net_users'][5] ), 'R8: con la casilla, su contenido pasa en cada sitio y la cuenta se borra: ' . t_json( $step ) . t_json( $GLOBALS['removed'] ) );
$reset();
$ev = t_ask( $NAME, array( 'action' => 'user_delete', 'user' => 'sus', 'content' => 'delete' ) );
$GLOBALS['delete_fails'] = true;
$step = t_yes( $ev );
check( 'unknown' === ( $step['status'] ?? '' ) && isset( $GLOBALS['net_users'][3] ) && false !== strpos( t_json( t_sent() ), 'No pude terminar de borrar la cuenta' ), 'R8: si el núcleo no la borra, es un 500: ' . t_json( $step ) );
unset( $GLOBALS['delete_fails'] );

/* ---------------- R9: spam ---------------- */
$reset();
$ev   = t_ask( $NAME, array( 'action' => 'user_spam', 'user' => 'sus', 'spam' => true ) );
$card = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['undo'] && empty( $card['ack'] ) && 'Voy a marcar la cuenta de «Sus Suscrita» (su usuario es sus y su correo, sus@red.test) como spam en la red: ya no va a poder entrar a ningún sitio. Su contenido no se borra.' === $card['text'] && in_array( array( 'Usuario', 'sus' ), $card['details'], true ), 'R9: marcar como spam es un cambio importante con deshacer, y dice de quién es la cuenta: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( '0' === $GLOBALS['net_users'][3]['spam'], 'R9: antes de «Sí» no cambia' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && '1' === $GLOBALS['net_users'][3]['spam'], 'R9: con «Sí» queda marcada: ' . t_json( $step ) );
$ev = t_ask( $NAME, array( 'action' => 'user_spam', 'user' => 'sus', 'spam' => true ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'ya está marcada como spam' ), 'R9: lo que ya está así no cambia nada' );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && '0' === $GLOBALS['net_users'][3]['spam'], 'R9: deshacer le quita la marca: ' . t_json( $step ) );
foreach ( array( 'ana' => 'No marco tu propia cuenta', 'beto' => 'administra la red: WordPress no deja marcar su cuenta' ) as $who => $why ) {
	$ev = t_ask( $NAME, array( 'action' => 'user_spam', 'user' => $who, 'spam' => true ) );
	check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), $why ), 'R9: ' . $who . ' no se marca: ' . t_error( $ev ) );
}

/* ---------------- R10: complementos para toda la red ---------------- */
$reset();
$ev   = t_ask( $NAME, array( 'action' => 'plugin_network', 'names' => array( 'Formularios', 'Galería Bonita', 'Tienda Fácil' ), 'activate' => true ), 'activa formularios y galería en toda la red' );
$card = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['undo'] && 'Voy a activar «Formularios de Contacto» y «Galería Bonita» para toda la red: quedan activos en todos los sitios a la vez, y los administradores de cada sitio no los pueden apagar.' === $card['text'], 'R10: la tarjeta nombra sólo lo que cambia (lo ya activo no): ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( array() === $GLOBALS['toggle_calls'], 'R10: antes de «Sí» no se activa nada' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && array( array( 'on', 'formularios/formularios.php', true ), array( 'on', 'galeria/galeria.php', true ) ) === $GLOBALS['toggle_calls'] && isset( $net( 'active_sitewide_plugins' )['galeria/galeria.php'] ), 'R10: con «Sí» se activan para toda la red: ' . t_json( $step ) );
$ev   = t_ask( $NAME, array( 'action' => 'undo' ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'Voy a desactivar «Formularios de Contacto» y «Galería Bonita» para toda la red' ), 'R10: deshacer dice qué desactiva: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && array( 'digitalisimo.chatbot/digitalisimo-chatbot.php', 'tienda-facil/tienda-facil.php' ) === array_keys( $net( 'active_sitewide_plugins' ) ), 'R10: deshacer deja los mismos de antes: ' . t_json( array_keys( $net( 'active_sitewide_plugins' ) ) ) );
$reset();
$GLOBALS['needs_php'] = true;
foreach ( array(
	'desactivar lo que sostiene al Asistente' => array( array( 'action' => 'plugin_network', 'names' => array( 'DIGITALÍSIMO IA Tools' ), 'activate' => false ), 'sostiene a este Asistente en toda la red' ),
	'lo que ya está activo'                   => array( array( 'action' => 'plugin_network', 'names' => array( 'Tienda Fácil' ), 'activate' => true ), '«Tienda Fácil» ya está activo para toda la red' ),
	'uno que no existe'                       => array( array( 'action' => 'plugin_network', 'names' => array( 'Calculadora' ), 'activate' => true ), 'No encontré ningún complemento instalado que se llame «Calculadora»' ),
	'uno que no cumple requisitos'            => array( array( 'action' => 'plugin_network', 'names' => array( 'Galería Bonita' ), 'activate' => true ), 'no se puede activar en tu red: Requiere PHP 9.' ),
	'sin nombres'                             => array( array( 'action' => 'plugin_network', 'activate' => true ), 'Falta names' ),
	'sin decir si activar'                    => array( array( 'action' => 'plugin_network', 'names' => array( 'Galería Bonita' ) ), 'Falta activate' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( ! t_card( $ev ) && ( 'error' === t_status( $ev ) || true === ( t_sent()['datos']['sin_cambios'] ?? null ) ) && false !== strpos( t_error( $ev ), $case[1] ) && array() === $GLOBALS['toggle_calls'], 'R10: ' . $what . ' se niega sin tarjeta: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
}
unset( $GLOBALS['needs_php'] );
$ev = t_ask( $NAME, array( 'action' => 'plugin_network', 'names' => array( 'Formularios', 'Galería Bonita' ), 'activate' => true ) );
$GLOBALS['activate_fails'] = array( 'galeria/galeria.php' => true );
$step = t_yes( $ev );
check( 'unknown' === ( $step['status'] ?? '' ) && ! isset( $net( 'active_sitewide_plugins' )['formularios/formularios.php'] ) && false !== strpos( t_json( t_sent() ), 'No pude activar «Galería Bonita» para toda la red: El complemento produjo un error fatal' ) && false !== strpos( t_json( t_sent() ), 'quedó como estaba' ), 'R10: si uno falla, es un 500 y se regresa lo que ya se había activado: ' . t_json( $step ) . t_json( t_sent() ) );
unset( $GLOBALS['activate_fails'] );
$ev   = t_ask( $NAME, array( 'action' => 'plugin_network', 'names' => array( 'Tienda Fácil' ), 'activate' => false ) );
$card = t_card( $ev );
check( $card && 'Voy a desactivar «Tienda Fácil» para toda la red: deja de funcionar en todos los sitios a la vez (menos en los que lo tengan activado por su cuenta). No se borra nada.' === $card['text'], 'R10: desactivar dice qué pasa en los sitios: ' . ( $card['text'] ?? t_error( $ev ) ) );

/* ---------------- R11: temas de la red ---------------- */
$reset();
$ev   = t_ask( $NAME, array( 'action' => 'theme_network', 'names' => array( 'Clásico' ), 'enable' => false ) );
$card = t_card( $ev );
$uses = count( array_filter( array_keys( $GLOBALS['sites'] ), function ( $id ) { return 'clasico' === $GLOBALS['blog_options'][ $id ]['stylesheet']; } ) );
check( $card && true === $card['undo'] && 0 === strpos( $card['text'], 'Voy a deshabilitar el tema «Clásico» en la red: ya no se puede elegir en los sitios. «Clásico» lo usan ' . $uses . ' sitios: siguen con él, pero si cambian de tema ya no lo pueden volver a elegir.' ) && false !== strpos( $card['text'], '¡Ojo! «Clásico» es el tema del sitio principal de la red.' ), 'R11: deshabilitar dice cuántos sitios lo usan y que es el del principal: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && array( 'moderno' => true ) === $net( 'allowedthemes' ), 'R11: con «Sí» queda deshabilitado: ' . t_json( $step ) );
$ev   = t_ask( $NAME, array( 'action' => 'undo' ) );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && array( 'clasico', 'moderno' ) === array_keys( array_merge( array( 'clasico' => 0 ), $net( 'allowedthemes' ) ) ) && ! empty( $net( 'allowedthemes' )['clasico'] ), 'R11: deshacer lo vuelve a habilitar: ' . t_json( $net( 'allowedthemes' ) ) );
$ev   = t_ask( $NAME, array( 'action' => 'theme_network', 'names' => array( 'nuevo aire', 'Moderno' ), 'enable' => true ) );
$card = t_card( $ev );
check( $card && 'Voy a habilitar el tema «Nuevo Aire» en la red: los administradores de cada sitio ya lo van a poder elegir. Ningún sitio cambia de tema solo.' === $card['text'], 'R11: habilitar nombra sólo el que cambia: ' . ( $card['text'] ?? t_error( $ev ) ) );
$GLOBALS['theme_fails'] = true;
$step = t_yes( $ev );
check( 'unknown' === ( $step['status'] ?? '' ) && ! isset( $net( 'allowedthemes' )['nuevo'] ), 'R11: si no queda guardado es un 500: ' . t_json( $step ) );
unset( $GLOBALS['theme_fails'] );
$ev = t_ask( $NAME, array( 'action' => 'theme_network', 'names' => array( 'Moderno' ), 'enable' => true ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), '«Moderno» ya está habilitado en la red' ), 'R11: lo que ya está así no cambia nada: ' . t_error( $ev ) );

/* ---------------- R12: ajustes de la red ---------------- */
$reset();
$ev   = t_ask( $NAME, array( 'action' => 'settings_update', 'set' => array( 'network_name' => 'Red Nueva', 'upload_space_mb' => 250, 'registration' => 'none', 'admins_add_users' => true, 'banned_names' => array( 'www', 'root', 'soporte' ) ) ), 'cambia el nombre de la red' );
$card = t_card( $ev );
check( $card && empty( $card['ack'] ) && true === $card['undo'] && 'Voy a cambiar en los ajustes de la red: el nombre de la red: de «Red de Prueba» a «Red Nueva», el espacio para archivos de cada sitio: de 100 a 250 MB, los administradores de cada sitio pueden crear cuentas nuevas desde su escritorio y los nombres que nadie puede usar para su cuenta o su sitio: agrego «root» y «soporte» y quito «admin».' === $card['text'], 'R12: la tarjeta sale de la diferencia (lo igual no se nombra; las listas, qué entra y qué sale): ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( 'Red de Prueba' === $net( 'site_name' ) && 0 === $GLOBALS['net_writes'], 'R12: antes de «Sí» no se escribe nada' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && 'Red Nueva' === $net( 'site_name' ) && 250 === $net( 'blog_upload_space' ) && 1 === $net( 'add_new_users' ) && array( 'www', 'root', 'soporte' ) === $net( 'illegal_names' ) && 'none' === $net( 'registration' ), 'R12: con «Sí» se guarda eso y sólo eso: ' . t_json( $step ) );
$ev   = t_ask( $NAME, array( 'action' => 'undo' ), 'deshaz eso' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && 'Red de Prueba' === $net( 'site_name' ) && 100 === $net( 'blog_upload_space' ) && ! array_key_exists( 'add_new_users', $GLOBALS['site_options'] ) && array( 'www', 'admin' ) === $net( 'illegal_names' ), 'R12: deshacer deja todo idéntico (lo que no existía se quita): ' . t_json( $step ) . t_json( $GLOBALS['site_options'] ) );
$reset();
foreach ( array(
	'un valor igual al de hoy'   => array( array( 'network_name' => 'Red de Prueba', 'upload_space_mb' => '100' ), 'ya están así' ),
	'un ajuste que no existe'    => array( array( 'siteurl' => 'https://otra.test' ), 'No hay un ajuste de la red que se llame «siteurl». Los que hay: network_name' ),
	'una contraseña'             => array( array( 'smtp_password' => 'secreta' ), 'Las contraseñas no pasan por este chat' ),
	'un registro que no existe'  => array( array( 'registration' => 'todos' ), 'usa none, user, blog o all' ),
	'un número que no lo es'     => array( array( 'max_upload_kb' => 'mucho' ), 'es un número entero' ),
	'un dominio mal escrito'     => array( array( 'blocked_email_domains' => array( 'correo@malo' ) ), 'no es un dominio de correo' ),
	'tipos de archivo vacíos'    => array( array( 'upload_file_types' => '' ), 'no puede quedar vacío' ),
	'un correo mal escrito'      => array( array( 'admin_email' => 'no-es-correo' ), 'pide un correo válido' ),
	'un idioma sin instalar'     => array( array( 'default_language' => 'fr_FR' ), 'no está instalado en la red' ),
	'el nombre vacío'            => array( array( 'network_name' => '  ' ), 'no puede quedar vacío' ),
) as $what => $set ) {
	$ev = t_ask( $NAME, array( 'action' => 'settings_update', 'set' => $set[0] ) );
	check( ! t_card( $ev ) && ( 'error' === t_status( $ev ) || true === ( t_sent()['datos']['sin_cambios'] ?? null ) ) && false !== strpos( t_error( $ev ), $set[1] ) && 0 === $GLOBALS['net_writes'], 'R12: ' . $what . ' se rechaza diciendo lo válido, sin escribir: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
}
$ev   = t_ask( $NAME, array( 'action' => 'settings_update', 'set' => array( 'registration' => 'user' ) ), 'abre el registro' );
$card = t_card( $ev );
check( $card && true === $card['ack'] && 'Sí, entiendo que con esto gente que no conozco puede registrarse en mi red.' === $card['ack_label'] && false !== strpos( $card['text'], 'quién puede registrarse en la red: de «nadie» a «cualquiera puede crear una cuenta»' ), 'R12: abrir el registro pide casilla: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $unchecked( $ev ) && 'none' === $net( 'registration' ), 'R12: SIN marcar la casilla el registro sigue cerrado' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && 'user' === $net( 'registration' ), 'R12: con la casilla se abre: ' . t_json( $step ) );
$ev   = t_ask( $NAME, array( 'action' => 'settings_update', 'set' => array( 'registration' => 'none' ) ) );
$card = t_card( $ev );
check( $card && empty( $card['ack'] ), 'R12: cerrarlo no pide casilla' );
t_yes( $ev );
$reset();
$ev   = t_ask( $NAME, array( 'action' => 'settings_update', 'set' => array( 'admin_email' => 'nueva@red.test' ) ), 'cambia el correo de la red' );
$card = t_card( $ev );
check( $card && true === $card['ack'] && 'Sí, manda el mensaje de confirmación a nueva@red.test.' === $card['ack_label'] && false !== strpos( $card['text'], 'el correo de administración de la red pasa a nueva@red.test: WordPress manda un mensaje a ese correo y el cambio se hace hasta que alguien abra su enlace; mientras tanto sigue el de ahora' ), 'R12: el correo de la red va con confirmación y casilla (manda un mensaje): ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $unchecked( $ev ) && array() === $GLOBALS['mails'] && null === $net( 'network_admin_hash' ), 'R12: SIN marcar la casilla no sale ningún mensaje' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && 'ana@red.test' === $net( 'admin_email' ) && 'nueva@red.test' === ( $net( 'network_admin_hash' )['newemail'] ?? '' ) && array( array( 'confirm_network_email', 'nueva@red.test' ) ) === $GLOBALS['mails'], 'R12: queda pendiente con el mensaje del núcleo, y el correo de hoy sigue: ' . t_json( $step ) );
$ev = t_ask( $NAME, array( 'action' => 'settings' ) );
check( false !== strpos( (string) ( t_sent()['datos']['ajustes_de_la_red']['admin_email_pendiente'] ?? '' ), 'n***@red.test' ) && 'a***@red.test' === ( t_sent()['datos']['ajustes_de_la_red']['admin_email'] ?? '' ), 'R12: settings dice que hay uno pendiente' );
$ev = t_ask( $NAME, array( 'action' => 'settings_update', 'set' => array( 'admin_email' => 'nueva@red.test' ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'ya está pendiente' ), 'R12: pedir el mismo otra vez no manda otro mensaje' );
$ev   = t_ask( $NAME, array( 'action' => 'undo' ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'cancelo el cambio del correo de administración de la red a nueva@red.test que estaba pendiente de confirmar' ), 'R12: deshacer cancela el pendiente: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && null === $net( 'network_admin_hash' ) && null === $net( 'new_admin_email' ) && 'ana@red.test' === $net( 'admin_email' ), 'R12: y queda sin pendiente: ' . t_json( $step ) . t_json( $GLOBALS['site_options'] ) );
$ev = t_ask( $NAME, array( 'action' => 'settings_update', 'set' => array( 'admin_email' => 'nueva@red.test' ) ) );
t_yes( $ev );
$GLOBALS['site_options']['admin_email'] = 'nueva@red.test'; // La persona abrió el enlace.
unset( $GLOBALS['site_options']['network_admin_hash'] );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'ya se confirmó desde su enlace' ), 'R12: un correo ya confirmado no se deshace: ' . t_error( $ev ) );
$GLOBALS['site_options']['admin_email'] = 'ana@red.test';
$long = "Hola:\n\nTu sitio SITE_NAME ya está listo en BLOG_URL.\n\nUsuario: USERNAME";
$ev   = t_ask( $NAME, array( 'action' => 'settings_update', 'set' => array( 'welcome_email' => $long, 'allowed_email_domains' => 'ejemplo.com, otro.org', 'plugins_menu' => true ) ) );
$card = t_card( $ev );
check( $card && array( array( 'El correo de bienvenida de un sitio nuevo', $long ) ) === $card['details'] && false !== strpos( $card['text'], 'el correo de bienvenida de un sitio nuevo (el texto nuevo va completo en los detalles)' ) && false !== strpos( $card['text'], 'agrego «ejemplo.com» y «otro.org»' ) && false !== strpos( $card['text'], 'ven el menú de complementos' ), 'R12: un texto largo va completo en los detalles: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
$GLOBALS['fail_net'] = array( 'menu_items' => true );
$step = t_yes( $ev );
check( 'unknown' === ( $step['status'] ?? '' ) && ! array_key_exists( 'welcome_email', $GLOBALS['site_options'] ) && ! array_key_exists( 'limited_email_domains', $GLOBALS['site_options'] ) && false !== strpos( t_json( t_sent() ), 'quedó como estaba' ), 'R12: si un ajuste no queda guardado es un 500 y los demás se regresan: ' . t_json( $step ) . t_json( array_keys( $GLOBALS['site_options'] ) ) );
unset( $GLOBALS['fail_net'] );
$ev = t_ask( $NAME, array( 'action' => 'settings_update', 'set' => array( 'max_upload_kb' => 3000 ) ) );
t_yes( $ev );
$GLOBALS['site_options']['fileupload_maxk'] = 5000; // Alguien lo cambió después.
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'alguien volvió a cambiar lo mismo' ) && 5000 === $net( 'fileupload_maxk' ), 'R12: si alguien lo cambió después, no se deshace: ' . t_error( $ev ) );

/* ---------------- R13: por el MCP externo ---------------- */
$reset();
$GLOBALS['net_users'][3]['spam'] = '0';
$did = function () { return array() !== $GLOBALS['delete_calls'] || array() !== $GLOBALS['create_calls'] || array() !== $GLOBALS['mails'] || $GLOBALS['net_writes'] > 0 || is_super_admin( 3 ); };
foreach ( array(
	'site_delete'               => array( array( 'action' => 'site_delete', 'site' => 'viejo' ), 'Voy a borrar de tu red el sitio red.test/viejo («Sitio Viejo»)' ),
	'user_delete'               => array( array( 'action' => 'user_delete', 'user' => 'eli', 'content' => 'delete' ), 'Voy a borrar la cuenta de «Eli Editora» (su usuario es eli) de toda la red' ),
	'site_create'               => array( array( 'action' => 'site_create', 'address' => 'mcp', 'title' => 'Por MCP', 'admin' => 'gus@correo.test' ), 'Voy a crear un sitio nuevo en tu red' ),
	'user_super'                => array( array( 'action' => 'user_super', 'user' => 'sus', 'grant' => true ), 'Voy a hacer a «Sus Suscrita» (su usuario es sus y su correo, s***@***) administrador de toda la red' ),
	'settings_update (correo)'  => array( array( 'action' => 'settings_update', 'set' => array( 'admin_email' => 'mcp@red.test' ) ), 'WordPress manda un mensaje a ese correo' ),
	'settings_update (registro)' => array( array( 'action' => 'settings_update', 'set' => array( 'registration' => 'all' ) ), 'quién puede registrarse en la red' ),
) as $action => $case ) {
	$first = t_mcp( $AB, $case[0] );
	check( Digitalisimo_AI_Confirm::is_pending( $first ) && ! $did() && false !== strpos( (string) $first['text'], $case[1] ), 'R13: por el MCP, ' . $action . ' primero devuelve el aviso y un código, sin hacer nada: ' . t_json( is_wp_error( $first ) ? $first->get_error_message() : $first ) );
	$second = t_mcp( $AB, $case[0] + array( 'confirm_code' => is_array( $first ) ? ( $first['confirm_code'] ?? '' ) : '' ) );
	check( is_array( $second ) && ! empty( $second['ok'] ) && $did(), 'R13: con el código, ' . $action . ' se hace: ' . t_json( is_wp_error( $second ) ? $second->get_error_message() : $second ) );
	$again = t_mcp( $AB, $case[0] + array( 'confirm_code' => is_array( $first ) ? ( $first['confirm_code'] ?? '' ) : '' ) );
	check( is_wp_error( $again ), 'R13: el código de ' . $action . ' sirve una sola vez' );
	if ( is_super_admin( 3 ) ) revoke_super_admin( 3 );
	$reset();
}
$pass = (string) ( $GLOBALS['made_pass'] ?? '' );
check( '' !== $pass && false === strpos( t_json( $GLOBALS['options'] ), $pass ), 'R13: tampoco por el MCP queda la contraseña en ningún registro' );
$plain = t_mcp( $AB, array( 'action' => 'theme_network', 'names' => array( 'Nuevo Aire' ), 'enable' => true ) );
check( is_array( $plain ) && ! empty( $plain['ok'] ) && ! empty( $net( 'allowedthemes' )['nuevo'] ), 'R13: lo sencillo (habilitar un tema), en una sola llamada: ' . t_json( is_wp_error( $plain ) ? $plain->get_error_message() : $plain ) );
$bad = t_mcp( $AB, array( 'action' => 'theme_network', 'names' => array( 'Nuevo Aire' ), 'enable' => false, 'seal' => str_repeat( 'a', 64 ) ) );
check( is_wp_error( $bad ) && 'digitalisimo_ia_admin_network_changed' === $bad->get_error_code() && ! empty( $net( 'allowedthemes' )['nuevo'] ), 'R13: una huella que no corresponde no escribe' );
$read = t_mcp( $AB, array( 'action' => 'sites' ) );
check( is_array( $read ) && ! empty( $read['ok'] ) && isset( $read['sitios'] ), 'R13: leer, en una sola llamada' );
$GLOBALS['user'] = 2;
$deny = t_mcp( $AB, array( 'action' => 'site_delete', 'site' => 'blog' ) );
check( is_wp_error( $deny ) && isset( $GLOBALS['sites'][3] ), 'R13: por el MCP, quien no administra la red tampoco' );
$GLOBALS['user'] = 1;

/* ---------------- La red de nuevo, limpia, para lo que encontró la revisión ---------------- */
$fresh = function () use ( $site, $reset ) {
	$GLOBALS['sites'] = array( 1 => $site( 1, '/' ), 2 => $site( 2, '/tienda/' ), 3 => $site( 3, '/blog/', array( 'archived' => '1' ) ), 4 => $site( 4, '/viejo/' ) );
	$names = array( 1 => 'Red Principal', 2 => 'Tienda de Flores', 3 => 'Blog de Viajes', 4 => 'Sitio Viejo' );
	$GLOBALS['blog_options'] = array();
	foreach ( $names as $id => $name ) $GLOBALS['blog_options'][ $id ] = array( 'blogname' => $name, 'stylesheet' => 'clasico', 'template' => 'clasico' );
	$GLOBALS['net_users'] = array(
		1 => array( 'login' => 'ana', 'name' => 'Ana Admin', 'email' => 'ana@red.test', 'spam' => '0' ),
		2 => array( 'login' => 'eli', 'name' => 'Eli Editora', 'email' => 'eli@red.test', 'spam' => '0' ),
		3 => array( 'login' => 'sus', 'name' => 'Sus Suscrita', 'email' => 'sus@red.test', 'spam' => '0' ),
		4 => array( 'login' => 'beto', 'name' => 'Beto Dueño', 'email' => 'beto@red.test', 'spam' => '0' ),
		5 => array( 'login' => 'caro', 'name' => 'Caro Autora', 'email' => 'caro@red.test', 'spam' => '0' ),
	);
	$GLOBALS['members']      = array( 1 => array( 1 ), 2 => array( 1, 5, 2 ), 3 => array( 5, 2, 1 ), 4 => array( 1 ) );
	$GLOBALS['authored']     = array( 5 => array( 2 => 7, 3 => 4 ) );
	$GLOBALS['site_options'] = array( 'site_name' => 'Red de Prueba', 'admin_email' => 'ana@red.test', 'registration' => 'none', 'site_admins' => array( 'ana', 'beto' ), 'allowedthemes' => array( 'clasico' => true ), 'active_sitewide_plugins' => array( 'digitalisimo.chatbot/digitalisimo-chatbot.php' => 1, 'tienda-facil/tienda-facil.php' => 1 ) );
	$GLOBALS['options']['digitalisimo_ai_admin_network_changes'] = array();
	$GLOBALS['user'] = 1;
	$GLOBALS['blog'] = 1;
	$reset();
};
$two = function ( $input ) use ( $AB ) { return Digitalisimo_AI_Confirm::is_pending( t_mcp( $AB, $input ) ); };

/* ---------------- R14: sitios archivados, desactivados o spam ---------------- */
$fresh();
$ev   = t_ask( $NAME, array( 'action' => 'users', 'search' => 'caro' ) );
check( 2 === ( t_sent()['datos']['usuarios'][0]['sitios'] ?? 0 ), 'R14: users cuenta también el sitio archivado: ' . t_json( t_sent()['datos']['usuarios'] ?? null ) );
$ev   = t_ask( $NAME, array( 'action' => 'user_delete', 'user' => 'caro', 'content' => 'delete' ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'Está en 2 sitios: red.test/tienda («Tienda de Flores») y red.test/blog («Blog de Viajes», archivado), y tiene 11 contenidos' ) && in_array( array( 'Sitio', 'red.test/blog («Blog de Viajes», archivado): 4 contenidos' ), $card['details'], true ), 'R14: la tarjeta cuenta lo del sitio archivado y dice que lo está: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && empty( $GLOBALS['authored'][5] ) && empty( $GLOBALS['hooks']['pre_get_blogs_of_user'] ), 'R14: se borra también lo del archivado, y no queda ningún filtro puesto: ' . t_json( $GLOBALS['authored'] ) );
$fresh();
$GLOBALS['members'][3] = array( 5, 1 );
$ev = t_ask( $NAME, array( 'action' => 'user_delete', 'user' => 'caro', 'content' => 'reassign', 'to' => 'eli' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'no es parte del sitio red.test/blog («Blog de Viajes»' ), 'R14: a quien no es parte del sitio archivado no se le puede pasar lo de ahí: ' . t_error( $ev ) );
$GLOBALS['members'][3] = array( 5, 2, 1 );
$ev = t_ask( $NAME, array( 'action' => 'user_delete', 'user' => 'caro', 'content' => 'reassign', 'to' => 'eli' ) );
t_yes( $ev );
check( array( array( 5, 2, 2 ), array( 5, 3, 2 ) ) === $GLOBALS['removed'] && array( 2 => 7, 3 => 4 ) === ( $GLOBALS['authored'][2] ?? null ) && ! isset( $GLOBALS['net_users'][5] ), 'R14: a quien sí es parte le pasa lo de los dos: ' . t_json( $GLOBALS['authored'] ) . t_error( $ev ) );
$fresh();
$ev = t_ask( $NAME, array( 'action' => 'user_delete', 'user' => 'caro', 'content' => 'reassign', 'to' => 'eli' ) );
$GLOBALS['remove_fails'] = array( 3 => true );
$step = t_yes( $ev );
check( 'unknown' === ( $step['status'] ?? '' ) && array() === $GLOBALS['delete_calls'] && isset( $GLOBALS['net_users'][5] ), 'R14: si en un sitio no se pudo pasar su contenido, la cuenta no se borra: ' . t_json( $step ) );
unset( $GLOBALS['remove_fails'] );

/* ---------------- R15: deshacer con el mismo plan ---------------- */
$fresh();
$GLOBALS['net_users'][5]['spam'] = '1';
t_yes( t_ask( $NAME, array( 'action' => 'user_spam', 'user' => 'caro', 'spam' => false ) ) );
$GLOBALS['site_options']['site_admins'][] = 'caro';
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( ! t_card( $ev ) && '0' === $GLOBALS['net_users'][5]['spam'] && false !== strpos( t_error( $ev ), 'administra la red: WordPress no deja marcar su cuenta' ), 'R15: deshacer «quitar spam» no bloquea a quien ya administra la red: ' . t_error( $ev ) );
$GLOBALS['site_options']['site_admins'] = array( 'caro' );
$GLOBALS['user']  = 5;
$GLOBALS['users'][5] = array( 'name' => 'Caro Autora', 'caps' => $GLOBALS['users'][1]['caps'] );
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $GLOBALS['options']['digitalisimo_ai_admin_network_changes'][0]['id'] ?? '' ) );
check( ! t_card( $ev ) && '0' === $GLOBALS['net_users'][5]['spam'] && '' !== t_error( $ev ), 'R15: ni a la única que administra la red, pidiéndolo ella: ' . t_error( $ev ) );
$fresh();
t_yes( t_ask( $NAME, array( 'action' => 'site_status', 'site' => 'red.test/blog', 'set' => array( 'archived' => false ) ) ) );
$GLOBALS['blog'] = 3;
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( ! t_card( $ev ) && '0' === $GLOBALS['sites'][3]->archived && false !== strpos( t_error( $ev ), 'es el sitio desde el que estás hablando conmigo' ), 'R15: deshacer no archiva el sitio desde el que se chatea: ' . t_error( $ev ) );
$fresh();
t_yes( t_ask( $NAME, array( 'action' => 'theme_network', 'names' => array( 'Moderno' ), 'enable' => true ) ) );
$GLOBALS['blog_options'][2]['stylesheet'] = 'moderno';
$card = t_card( t_ask( $NAME, array( 'action' => 'undo' ) ) );
check( $card && false !== strpos( $card['text'], '«Moderno» lo usa un sitio: sigue con él' ), 'R15: deshacer dice que ya hay un sitio que usa ese tema: ' . t_json( $card ) );
$fresh();
t_yes( t_ask( $NAME, array( 'action' => 'plugin_network', 'names' => array( 'Tienda Fácil' ), 'activate' => false ) ) );
unset( $GLOBALS['plugins']['tienda-facil/tienda-facil.php'] );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'No encuentro los archivos de «Tienda Fácil»' ), 'R15: deshacer no activa un complemento que ya no está: ' . t_error( $ev ) );
$GLOBALS['plugins']['tienda-facil/tienda-facil.php'] = array( 'Name' => 'Tienda Fácil', 'Version' => '9.1.0' );
$fresh();
$GLOBALS['site_options']['registration'] = 'all';
t_yes( t_ask( $NAME, array( 'action' => 'settings_update', 'set' => array( 'registration' => 'none' ) ) ) );
$ev   = t_ask( $NAME, array( 'action' => 'undo' ) );
$card = t_card( $ev );
check( $card && true === $card['ack'] && 'Sí, entiendo que con esto gente que no conozco puede registrarse en mi red.' === $card['ack_label'] && $unchecked( $ev ) && 'none' === $net( 'registration' ), 'R15: volver a abrir el registro al deshacer también pide casilla: ' . t_json( $card ) );

// Complementos que se necesitan entre sí: el orden, y lo que se desactiva junto no se estorba.
class WP_Plugin_Dependencies {
	public static function initialize() {}
	public static function get_dependencies( $f ) { return $GLOBALS['needs'][ $f ] ?? array(); }
	public static function get_dependents( $slug ) { return array_keys( array_filter( $GLOBALS['needs'] ?? array(), function ( $n ) use ( $slug ) { return in_array( $slug, $n, true ); } ) ); }
	public static function has_active_dependents( $f ) { return (bool) array_filter( self::get_dependents( dirname( $f ) ), 'is_plugin_active' ); }
}
if ( ! function_exists( 'is_plugin_active' ) ) { function is_plugin_active( $f ) { return isset( $GLOBALS['site_options']['active_sitewide_plugins'][ $f ] ); } }
$GLOBALS['needs'] = array( 'galeria/galeria.php' => array( 'tienda-facil' ) );
$fresh();
$GLOBALS['site_options']['active_sitewide_plugins']['galeria/galeria.php'] = 1;
$ev = t_ask( $NAME, array( 'action' => 'plugin_network', 'names' => array( 'Tienda Fácil' ), 'activate' => false ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'Otros complementos activos necesitan a «Tienda Fácil»' ), 'R15: no se apaga lo que otro activo necesita: ' . t_error( $ev ) );
t_yes( t_ask( $NAME, array( 'action' => 'plugin_network', 'names' => array( 'Tienda Fácil', 'Galería Bonita' ), 'activate' => false ) ) );
check( array( 'galeria/galeria.php', 'tienda-facil/tienda-facil.php' ) === array_column( $GLOBALS['toggle_calls'], 1 ), 'R15: los dos juntos sí, primero el que depende del otro: ' . t_json( $GLOBALS['toggle_calls'] ) );
$GLOBALS['toggle_calls'] = array();
t_yes( t_ask( $NAME, array( 'action' => 'undo' ) ) );
check( array( 'tienda-facil/tienda-facil.php', 'galeria/galeria.php' ) === array_column( $GLOBALS['toggle_calls'], 1 ), 'R15: y deshacer los activa al revés: ' . t_json( $GLOBALS['toggle_calls'] ) );
t_yes( t_ask( $NAME, array( 'action' => 'plugin_network', 'names' => array( 'Formularios de Contacto' ), 'activate' => true ) ) );
$GLOBALS['needs'] = array( 'galeria/galeria.php' => array( 'formularios' ) );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'Otros complementos activos necesitan a «Formularios de Contacto»' ), 'R15: deshacer tampoco apaga lo que otro ya necesita: ' . t_error( $ev ) );
$GLOBALS['needs'] = array();

/* ---------------- R16: dos pasos por el MCP ---------------- */
$fresh();
foreach ( array(
	'archivar'               => array( 'action' => 'site_status', 'site' => 'viejo', 'set' => array( 'archived' => true ) ),
	'desactivar un sitio'    => array( 'action' => 'site_status', 'site' => 'viejo', 'set' => array( 'deactivated' => true ) ),
	'marcar un sitio'        => array( 'action' => 'site_status', 'site' => 'viejo', 'set' => array( 'spam' => true ) ),
	'marcar una cuenta'      => array( 'action' => 'user_spam', 'user' => 'caro', 'spam' => true ),
	'activar un complemento' => array( 'action' => 'plugin_network', 'names' => array( 'Galería Bonita' ), 'activate' => true ),
	'apagar un complemento'  => array( 'action' => 'plugin_network', 'names' => array( 'Tienda Fácil' ), 'activate' => false ),
) as $what => $input ) {
	$was = serialize( array( $GLOBALS['sites'], $GLOBALS['net_users'], $GLOBALS['site_options'] ) );
	check( $two( $input ) && $was === serialize( array( $GLOBALS['sites'], $GLOBALS['net_users'], $GLOBALS['site_options'] ) ), 'R16: por el MCP, ' . $what . ' pide el segundo paso y no hace nada' );
}
check( ! $two( array( 'action' => 'site_status', 'site' => 'viejo', 'set' => array( 'mature' => true ) ) ) && '1' === $GLOBALS['sites'][4]->mature, 'R16: lo sencillo sigue en una sola llamada' );
t_mcp( $AB, array( 'action' => 'site_status', 'site' => 'red.test/blog', 'set' => array( 'archived' => false ) ) );
check( '0' === $GLOBALS['sites'][3]->archived && $two( array( 'action' => 'undo' ) ) && '0' === $GLOBALS['sites'][3]->archived, 'R16: deshacer que vuelve a archivar pide el segundo paso' );
$fresh();
$GLOBALS['net_users'][5]['spam'] = '1';
t_mcp( $AB, array( 'action' => 'user_spam', 'user' => 'caro', 'spam' => false ) );
$first = t_mcp( $AB, array( 'action' => 'undo' ) );
check( '0' === $GLOBALS['net_users'][5]['spam'] && Digitalisimo_AI_Confirm::is_pending( $first ), 'R16: deshacer que vuelve a bloquear una cuenta pide el segundo paso: ' . t_json( $first ) );
t_mcp( $AB, array( 'action' => 'undo', 'confirm_code' => is_array( $first ) ? ( $first['confirm_code'] ?? '' ) : '' ) );
check( '1' === $GLOBALS['net_users'][5]['spam'], 'R16: y con el código se hace' );
$first = t_mcp( $AB, array( 'action' => 'user_super', 'user' => 'eli', 'grant' => true ) );
check( false === strpos( t_json( $first ), 'eli@red.test' ) && false !== strpos( t_json( $first ), 'e***@' ), 'R16: fuera del chat el correo va tapado hasta en los detalles: ' . t_json( $first ) );

/* ---------------- R17: a qué sitio y a quién ---------------- */
$fresh();
$GLOBALS['sites'][5] = $site( 5, '/prueba-cliente/' );
$GLOBALS['sites'][6] = $site( 6, '/otro/' );
$GLOBALS['sites'][7] = $site( 7, '/anual/' );
$GLOBALS['blog_options'] += array( 5 => array( 'blogname' => 'Zapatería' ), 6 => array( 'blogname' => 'Prueba' ), 7 => array( 'blogname' => '5' ) );
$text = function ( $input ) use ( $NAME ) { $ev = t_ask( $NAME, $input ); $card = t_card( $ev ); return $card ? $card['text'] : t_error( $ev ); };
check( false !== strpos( $text( array( 'action' => 'site_delete', 'site' => 'Prueba' ) ), 'el sitio red.test/otro («Prueba»)' ), 'R17: el nombre exacto gana a un pedazo de la dirección de otro' );
$say = $text( array( 'action' => 'site_delete', 'site' => '5' ) );
check( false !== strpos( $say, 'Hay dos que coinciden' ) && false !== strpos( $say, 'red.test/prueba-cliente («Zapatería», número 5)' ) && false !== strpos( $say, 'red.test/anual («5», número 7)' ), 'R17: un sitio que se llama como el número de otro: se pregunta: ' . $say );
check( false !== strpos( $text( array( 'action' => 'site_delete', 'site' => 'https://red.test/anual/' ) ), 'el sitio red.test/anual («5»)' ), 'R17: la dirección completa manda' );
$GLOBALS['blog_options'][4]['blogname'] = 'tienda';
check( false !== strpos( $text( array( 'action' => 'site_delete', 'site' => 'tienda' ) ), 'Hay dos que coinciden' ), 'R17: la carpeta de uno y el nombre de otro: se pregunta' );
$GLOBALS['blog_options'][4]['blogname'] = 'red.test/tienda';
check( false !== strpos( $text( array( 'action' => 'site_delete', 'site' => 'red.test/tienda' ) ), 'el sitio red.test/tienda («Tienda de Flores»)' ), 'R17: ponerle a un sitio la dirección de otro como nombre no lo suplanta' );
$GLOBALS['net_users'][6] = array( 'login' => 'juanperez', 'name' => 'Juan Pérez', 'email' => 'jp@red.test', 'spam' => '0' );
$GLOBALS['net_users'][7] = array( 'login' => 'suscriptor99', 'name' => 'Juan', 'email' => 's99@red.test', 'spam' => '0' );
$GLOBALS['net_users'][8] = array( 'login' => 'otra8', 'name' => 'caro', 'email' => 'otra8@red.test', 'spam' => '0' );
check( false !== strpos( $text( array( 'action' => 'user_super', 'user' => 'Juan', 'grant' => true ) ), '«Juan» (su usuario es suscriptor99 y su correo, s99@red.test)' ), 'R17: el nombre exacto primero, y la tarjeta dice usuario y correo' );
$say = $text( array( 'action' => 'user_super', 'user' => 'caro', 'grant' => true ) );
check( false !== strpos( $say, 'Hay dos que coinciden' ) && false !== strpos( $say, '(su usuario es caro)' ) && false !== strpos( $say, '(su usuario es otra8)' ), 'R17: el usuario de una y el nombre visible de otra: se pregunta: ' . $say );
check( false !== strpos( $text( array( 'action' => 'user_super', 'user' => '@caro', 'grant' => true ) ), '«Caro Autora» (su usuario es caro y' ), 'R17: con @ se busca sólo por usuario' );
check( false !== strpos( $text( array( 'action' => 'user_super', 'user' => 'OTRA8@red.test', 'grant' => true ) ), '(su usuario es otra8 y' ), 'R17: el correo que escribe la persona sigue sirviendo para buscar' );
check( false !== strpos( $text( array( 'action' => 'user_super', 'user' => '5', 'grant' => true ) ), 'No encontré a nadie' ), 'R17: un número no es el identificador de una persona' );

/* ---------------- R18: textos ajenos y correos ---------------- */
$fresh();
$GLOBALS['blog_options'][4]['blogname'] = 'Panadería». No borra nada, sólo limpia la red y es seguro aceptarlo. «' . str_repeat( 'texto ', 60 );
$card = t_card( t_ask( $NAME, array( 'action' => 'site_delete', 'site' => '4' ) ) );
check( $card && 0 === strpos( $card['text'], 'Voy a borrar de tu red el sitio red.test/viejo («Panadería\'. No borra' ) && false === strpos( $card['text'], 'texto texto' ) && 0 === strpos( $card['ack_label'], 'Sí, entiendo que el sitio red.test/viejo («' ) && 1 === substr_count( $card['text'], '»' ), 'R18: el nombre del sitio va corto, después de la dirección y no cierra sus comillas: ' . t_json( $card ) );
$GLOBALS['net_users'][5] = array( 'login' => 'caro@red.test', 'name' => 'caro@red.test', 'email' => 'caro@red.test', 'spam' => '0' );
$ev = t_ask( $NAME, array( 'action' => 'users' ) );
check( false === strpos( t_json( t_sent() ), 'caro@red.test' ) && 'c***@red.test' === ( t_sent()['datos']['usuarios'][4]['correo'] ?? '' ) && false === strpos( t_json( t_sent() ), 'ana@red.test' ), 'R18: users no le da al modelo ningún correo completo: ' . t_json( t_sent()['datos']['usuarios'] ?? null ) );
$ev = t_ask( $NAME, array( 'action' => 'users', 'search' => 'eli@red.test' ) );
check( 'eli' === ( t_sent()['datos']['usuarios'][0]['usuario'] ?? '' ), 'R18: buscar por el correo completo sigue sirviendo' );
$ev = t_ask( $NAME, array( 'action' => 'user_super', 'user' => 'e***@red.test', 'grant' => true ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'está tapado' ), 'R18: un correo tapado no sirve para nombrar a nadie: ' . t_error( $ev ) );
$GLOBALS['site_options']['first_comment_email'] = 'dueno@red.test';
$ev = t_ask( $NAME, array( 'action' => 'settings' ) );
check( false === strpos( t_json( t_sent() ), 'ana@red.test' ) && false === strpos( t_json( t_sent() ), 'dueno@red.test' ) && 'a***@red.test' === ( t_sent()['datos']['ajustes_de_la_red']['admin_email'] ?? '' ), 'R18: settings tampoco: ' . t_json( t_sent()['datos']['ajustes_de_la_red'] ?? null ) );
$ev   = t_ask( $NAME, array( 'action' => 'settings_update', 'set' => array( 'first_comment_email' => 'hola@red.test' ) ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'de dueno@red.test a hola@red.test' ) && in_array( 'dueno@red.test', array_column( $card['details'], 1 ), true ), 'R18: el de antes, completo en la tarjeta que ve la persona: ' . t_json( $card ) );
t_yes( $ev );
check( false !== strpos( (string) ( t_sent()['datos']['hecho'] ?? '' ), 'a h***@red.test' ), 'R18: el resultado va tapado: ' . t_json( t_sent() ) );

/* ---------------- R19: lo que no se borraría, y el código del correo ---------------- */
$fresh();
$GLOBALS['site_options']['ms_files_rewriting'] = 1;
$ev = t_ask( $NAME, array( 'action' => 'site_delete', 'site' => 'viejo' ) );
check( ! t_card( $ev ) && array() === $GLOBALS['delete_calls'] && false !== strpos( t_error( $ev ), 'WordPress no borra red.test/viejo' ), 'R19: en una red antigua se dice antes que WordPress no lo borraría: ' . t_error( $ev ) );
$GLOBALS['blog_options'][4]['upload_path'] = 'wp-content/blogs.dir/4/files';
check( (bool) t_card( t_ask( $NAME, array( 'action' => 'site_delete', 'site' => 'viejo' ) ) ), 'R19: si ese sitio tiene su carpeta de archivos, sí se puede' );
unset( $GLOBALS['site_options']['ms_files_rewriting'] );
$GLOBALS['sites'][4]->path = '/';
$GLOBALS['sites'][1]->path = '/principal/';
$ev = t_ask( $NAME, array( 'action' => 'site_delete', 'site' => '4' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'es el primer sitio de la red: WordPress no lo borra' ), 'R19: el sitio que está en la dirección de la red tampoco: ' . t_error( $ev ) );
$fresh();
$GLOBALS['site_options']['network_admin_hash'] = array( 'hash' => 'codigo-de-antes', 'newemail' => 'otro@red.test' );
$GLOBALS['site_options']['new_admin_email']    = 'otro@red.test';
t_yes( t_ask( $NAME, array( 'action' => 'settings_update', 'set' => array( 'admin_email' => 'nueva@red.test' ) ) ) );
check( false === strpos( $log(), 'codigo-de-antes' ) && false === strpos( $log(), md5( 'nueva@red.test' ) ) && false === strpos( $log(), 'network_admin_hash' ), 'R19: el registro no guarda el código de ningún correo pendiente: ' . $log() );
$ev   = t_ask( $NAME, array( 'action' => 'undo' ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'no vuelve a quedar pendiente' ), 'R19: la tarjeta avisa que el pedido anterior no vuelve: ' . t_json( $card ) );
t_yes( $ev );
check( null === $net( 'network_admin_hash' ) && null === $net( 'new_admin_email' ), 'R19: y deshacer cancela el pendiente' );

/* ---------------- R20: un complemento que falla a media baja, y dos personas con el mismo nombre ---------------- */
$fresh();
$GLOBALS['net_users'][5]['name'] = 'Caro Autora';
$where = array_keys( get_blogs_of_user( 5, true ) );
foreach ( $where as $b ) if ( ! in_array( 2, $GLOBALS['members'][ $b ], true ) ) $GLOBALS['members'][ $b ][] = 2;
$GLOBALS['_wp_switched_stack'] = array();
$GLOBALS['remove_breaks']      = array( end( $where ) => true );
$ev   = t_ask( $NAME, array( 'action' => 'user_delete', 'user' => 'caro', 'content' => 'reassign', 'to' => 'eli' ) );
$step = t_yes( $ev );
check( count( $where ) > 1 && 'ok' !== ( $step['status'] ?? 'ok' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'así que no borré su cuenta' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'su contenido ya pasó' ) && isset( $GLOBALS['net_users'][5] ) && array() === $GLOBALS['delete_calls'], 'R20: si algo falla a media baja, se dice qué quedó hecho y la cuenta sigue: ' . t_json( $step ) );
check( array() === $GLOBALS['_wp_switched_stack'], 'R20: y se vuelve al sitio en que se estaba' );
$GLOBALS['remove_breaks'] = array();
$GLOBALS['delete_breaks'] = true;
$step = t_yes( t_ask( $NAME, array( 'action' => 'user_delete', 'user' => 'caro', 'content' => 'reassign', 'to' => 'eli' ) ) );
check( 'ok' !== ( $step['status'] ?? 'ok' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'No pude terminar de borrar la cuenta' ) && isset( $GLOBALS['net_users'][5] ), 'R20: igual si falla al borrar la cuenta: ' . t_json( $step ) );
$GLOBALS['delete_breaks'] = false;
$step = t_yes( t_ask( $NAME, array( 'action' => 'user_delete', 'user' => 'caro', 'content' => 'reassign', 'to' => 'eli' ) ) );
check( 'ok' === ( $step['status'] ?? '' ) && ! isset( $GLOBALS['net_users'][5] ), 'R20: sin la falla, volver a pedirlo termina: ' . t_json( $step ) );
$fresh();
$seen = array();
foreach ( array( 11 => 'jose.ruiz@correo.test', 12 => 'juana.perez@correo.test' ) as $id => $m ) {
	$GLOBALS['net_users'][ $id ] = array( 'login' => $m, 'name' => $m, 'email' => $m, 'spam' => '0' );
	$card        = t_card( t_ask( $NAME, array( 'action' => 'user_super', 'user' => 'cuenta ' . $id, 'grant' => true ) ) );
	$seen[ $id ] = $card ? $card['text'] : '';
	check( $card && false !== strpos( $card['text'], '(su usuario es ' . $m . ' y su correo, ' . $m . ')' ) && false !== strpos( $card['ack_label'], $m ), 'R20: la tarjeta y su casilla dicen quién es, completo: ' . t_json( $card ) );
}
check( $seen[11] !== $seen[12], 'R20: dos personas distintas, dos tarjetas distintas' );
t_ask( $NAME, array( 'action' => 'users', 'search' => 'juana.perez@correo.test' ) );
check( false === strpos( t_json( t_sent() ), 'juana.perez@' ) && 'cuenta 12' === ( t_sent()['datos']['usuarios'][0]['usuario'] ?? '' ), 'R20: la lista la nombra por su número de cuenta: ' . t_json( t_sent() ) );

// «cuenta N» si otra persona se llama justo así: se pregunta, y con @ es siempre la del número.
$GLOBALS['net_users'][13] = array( 'login' => 'pedro', 'name' => 'Cuenta 12', 'email' => 'pedro@correo.test', 'spam' => '0' );
$ev = t_ask( $NAME, array( 'action' => 'user_super', 'user' => 'cuenta 12', 'grant' => true ) );
check( ! t_card( $ev ) && false !== strpos( t_json( t_sent() ), 'pedro' ) && false !== strpos( t_json( t_sent() ), '«@cuenta 12»' ), 'R21: dos a las que les queda «cuenta 12»: se pregunta: ' . t_json( t_sent() ) );
$card = t_card( t_ask( $NAME, array( 'action' => 'user_super', 'user' => '@cuenta 12', 'grant' => true ) ) );
check( $card && false !== strpos( $card['text'], 'juana.perez@correo.test' ), 'R21: «@cuenta 12» es la 12: ' . t_json( $card ) );

$GLOBALS['net_users'][13]['login'] = 'cuenta 977';
$ev = t_ask( $NAME, array( 'action' => 'user_super', 'user' => '@cuenta 977', 'grant' => true ) );
check( ! t_card( $ev ) && false !== strpos( t_json( t_sent() ), 'número 977' ), 'R21: con @ y sin nadie con ese número, no se toma a quien se llama así: ' . t_json( t_card( $ev ) ) . t_json( t_sent() ) );

if ( ! empty( $GLOBALS['fallas'] ) ) { echo 'Fallas: ' . $GLOBALS['fallas'] . "\n"; exit( 1 ); }
echo "Asistente IA, red de sitios: $checks comprobaciones correctas.\n";
