<?php
/**
 * IA Tools · por el MCP, lo delicado pide un segundo paso (decisión del dueño del 2026-12-04: «por el MCP las acciones
 * delicadas sí se pueden hacer, pero con un segundo paso de confirmación», como dar el rol de administrador o quitar
 * usuarios). Regla única para todas las herramientas `digitalisimo-ia/*`: lo que en el chat del Asistente pide la
 * casilla, por el MCP no se hace en la primera llamada. Sin WordPress y con el modelo simulado:
 *   N1  las herramientas que cambian algo anuncian `confirm_code` (esquema y descripción); las que sólo leen, no; al
 *       modelo del chat no se le enseña (para él nada cambia);
 *   N2  dar el rol de administrador: la primera llamada no cambia nada y devuelve el texto de la tarjeta y un código;
 *       con el código se aplica; el código no queda guardado en claro y no sirve dos veces;
 *   N3  quitar a una persona: igual; un código con otros datos (otra persona que recibe su contenido), de otro
 *       usuario, vencido, mal escrito o de algo que cambió en el sitio se rechaza sin hacer nada; tope de códigos vivos;
 *   N4  borrar para siempre una entrada, ocultar el sitio a los buscadores, cambiar el correo de un formulario y borrar
 *       un menú: igual, en dos pasos;
 *   N5  lo que en el chat no lleva casilla sigue en una sola llamada (rol de editor, aprobar un comentario, mandar a la
 *       papelera, volver a mostrar el sitio);
 *   N6  en el chat nada cambia para la persona: tarjeta con casilla, sin casilla el servidor no lo hace, con ella sí;
 *       el modelo nunca ve un código ni puede saltarse la tarjeta; si algo cambió desde la tarjeta, no se hace;
 *   N7  la bitácora del MCP anota la primera llamada como pendiente de confirmar y la confirmada como hecha, sin el
 *       código;
 *   N8  la huella lleva la hora de un cambio con su valor, nunca como «ahora» (no cambia sola al pasar diez minutos o
 *       quince horas); la fecha de «publicar ahora» no entra en ella;
 *   N9  la huella y el plan de borrar un menú llevan dónde se muestra: si cambia de lugar, el código no vale;
 *   N10 el código se gasta con una operación atómica en la base: aunque una caché siga devolviéndolo y
 *       delete_transient() diga siempre que sí, no sirve dos veces;
 *   N11 la tarjeta de quitar a una persona con una sola publicación lo dice en singular.
 * N1–N7 fallan con el código de main 05932d85 (IA Tools 1.0.98); N8–N11, con 086d9bca. Uso: php tests/ia-mcp-confirmar.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
$root = dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/';
require $root . 'class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '' ) as $part ) {
	require_once $root . 'class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
}
foreach ( array( 'site-reader', 'users', 'post-manage', 'site-settings', 'comments', 'change-tool', 'menus', 'contact-forms' ) as $part ) {
	require_once $root . 'class-digitalisimo-ai-' . $part . '.php';
}
function rest_get_authenticated_app_password() { return null; }
if ( ! defined( 'DAY_IN_SECONDS' ) ) define( 'DAY_IN_SECONDS', 86400 );

/* ---------------- Lo que falta del WordPress mínimo ---------------- */
function get_post_types( $args = array(), $output = 'names' ) { return array( 'post' => 'post', 'page' => 'page', 'product' => 'product' ); }
function is_post_type_hierarchical( $t ) { return 'page' === $t; }
function post_type_supports( $t, $f ) { return false; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; }
function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); return true; }
function has_filter( $hook, $cb = false ) { return false; }
function remove_filter( $hook, $cb, $prio = 10 ) { return true; }
function wp_update_post( $data, $err = false ) { foreach ( $data as $k => $v ) if ( 'ID' !== $k ) $GLOBALS['posts'][ $data['ID'] ]->$k = is_string( $v ) ? wp_unslash( $v ) : $v; return $data['ID']; }
function wp_trash_post( $id ) { $p = get_post( $id ); $GLOBALS['meta'][ $id ]['_wp_trash_meta_status'] = $p->post_status; $p->post_status = 'trash'; return $p; }
function wp_revisions_enabled( $p ) { return false; }
function wp_get_post_revisions( $id, $args = array() ) { return array(); }
function wp_get_theme() { return new class() { public function get_page_templates( $post = null, $type = 'page' ) { return array(); } }; }
function wp_salt( $scheme = 'auth' ) { return 'sal-de-prueba'; }
function flush_rewrite_rules( $hard = true ) {}
function got_url_rewrite() { return true; }
function got_mod_rewrite() { return false; }
function get_home_path() { return __DIR__ . '/'; }
function is_main_site() { return true; }
function is_subdomain_install() { return true; }
function sanitize_option( $o, $v ) { return $v; }
function get_edit_post_link( $id, $ctx = 'display' ) { return 'https://sitio.test/wp-admin/post.php?post=' . (int) $id; }

/* ---------------- Usuarios y roles mínimos ---------------- */
class Fake_User {
	public $ID; private $was;
	public function __construct( $id ) { $this->ID = (int) $id; $this->was = $GLOBALS['users'][ $this->ID ]; }
	public function __get( $k ) {
		$u   = $GLOBALS['users'][ $this->ID ] ?? $this->was;
		$map = array( 'display_name' => $u['name'], 'user_login' => $u['login'], 'user_nicename' => $u['login'], 'user_email' => $u['email'], 'user_registered' => '2026-01-01 00:00:00', 'roles' => $u['roles'][1] ?? array() );
		return $map[ $k ] ?? null;
	}
	public function set_role( $role ) { $GLOBALS['users'][ $this->ID ]['roles'][1] = '' === $role ? array() : array( $role ); }
}
function get_current_blog_id() { return 1; }
function is_user_member_of_blog( $id, $blog ) { return isset( $GLOBALS['users'][ $id ]['roles'][ $blog ] ); }
function is_super_admin( $id = null ) { return false; }
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $id => $u ) {
		if ( ( 'id' === $field && (int) $value === (int) $id ) || ( 'email' === $field && strtolower( $u['email'] ) === strtolower( (string) $value ) ) ) return new Fake_User( $id );
	}
	return false;
}
function get_users( $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['users'] as $id => $u ) {
		if ( isset( $args['role'] ) && ! in_array( $args['role'], $u['roles'][1], true ) ) continue;
		$out[] = 'ID' === ( $args['fields'] ?? '' ) ? $id : new Fake_User( $id );
	}
	return $out;
}
$GLOBALS['roles'] = array( 'administrator' => array( 'name' => 'Administrator', 'capabilities' => array( 'manage_options' => true ) ), 'editor' => array( 'name' => 'Editor', 'capabilities' => array( 'edit_others_posts' => true ) ), 'author' => array( 'name' => 'Author', 'capabilities' => array( 'edit_posts' => true ) ), 'subscriber' => array( 'name' => 'Subscriber', 'capabilities' => array( 'read' => true ) ) );
function get_editable_roles() { return $GLOBALS['roles']; }
function wp_roles() { return (object) array( 'roles' => $GLOBALS['roles'] ); }
function translate_user_role( $n ) { return $n; }
function sanitize_email( $e ) { return trim( (string) $e ); }
function wp_delete_user( $id, $reassign = null ) {
	if ( $reassign ) foreach ( $GLOBALS['posts'] as $p ) if ( (int) ( $p->post_author ?? 0 ) === (int) $id ) $p->post_author = (int) $reassign;
	unset( $GLOBALS['users'][ $id ] );
	$GLOBALS['deleted_users'][] = array( $id, $reassign );
	return true;
}
// Cuenta lo de cada autor como lo haría la consulta real.
class Confirm_DB extends Fake_DB {
	public function get_var( $q ) {
		if ( is_array( $q ) && false !== strpos( $q[0], 'post_author' ) ) {
			$n = 0;
			foreach ( $GLOBALS['posts'] as $p ) if ( (int) ( $p->post_author ?? 0 ) === (int) $q[1][0] && 'revision' !== $p->post_type ) $n++;
			return (string) $n;
		}
		return parent::get_var( $q );
	}
}
$GLOBALS['wpdb'] = new Confirm_DB();
$GLOBALS['transients'] = array();

/* ---------------- Comentarios y menús mínimos ---------------- */
$GLOBALS['comments'] = array();
function get_comment( $id ) { $id = is_object( $id ) ? $id->comment_ID : $id; return isset( $GLOBALS['comments'][ (int) $id ] ) ? clone $GLOBALS['comments'][ (int) $id ] : null; }
function get_comments( $a = array() ) {
	$out = array();
	foreach ( $GLOBALS['comments'] as $c ) {
		if ( isset( $a['search'] ) && false === mb_stripos( $c->comment_content . ' ' . $c->comment_author, $a['search'] ) ) continue;
		$out[] = clone $c;
	}
	return ! empty( $a['count'] ) ? count( $out ) : $out;
}
function get_comment_meta( $id, $k, $single = false ) { return ''; }
function update_comment_meta( $id, $k, $v ) { return true; }
function wp_set_comment_status( $id, $s ) { $GLOBALS['comments'][ (int) $id ]->comment_approved = in_array( $s, array( 'approve', '1' ), true ) ? '1' : '0'; return true; }
$GLOBALS['menus_nav']  = array();
$GLOBALS['theme_mods'] = array();
function get_registered_nav_menus() { return array( 'primary' => 'Menú principal' ); }
function get_theme_mod( $k, $d = false ) { return $GLOBALS['theme_mods'][ $k ] ?? $d; }
function set_theme_mod( $k, $v ) { $GLOBALS['theme_mods'][ $k ] = $v; return true; }
function get_nav_menu_locations() { return (array) get_theme_mod( 'nav_menu_locations', array() ); }
function wp_get_nav_menu_object( $id ) { foreach ( $GLOBALS['menus_nav'] as $m ) if ( (int) $m->term_id === (int) $id ) return $m; return false; }
function wp_delete_nav_menu( $id ) { $GLOBALS['menus_nav'] = array_values( array_filter( $GLOBALS['menus_nav'], function ( $m ) use ( $id ) { return (int) $m->term_id !== (int) $id; } ) ); return true; }
function get_terms( $args = array() ) { return array(); }
function get_term( $id, $tax = '' ) { return null; }

/* ---------------- El sitio ---------------- */
$admin_caps = array( 'read', 'edit_posts', 'edit_others_posts', 'edit_pages', 'edit_others_pages', 'publish_posts', 'manage_options', 'moderate_comments', 'edit_comment', 'edit_theme_options', 'list_users', 'create_users', 'promote_users', 'delete_users', 'remove_users', 'edit_users', 'promote_user', 'edit_user', 'delete_user', 'remove_user' );
$GLOBALS['users'] = array(
	1 => array( 'name' => 'Ana Admin', 'login' => 'ana', 'email' => 'ana@sitio.test', 'caps' => $admin_caps, 'roles' => array( 1 => array( 'administrator' ) ) ),
	2 => array( 'name' => 'Eli Editora', 'login' => 'eli', 'email' => 'eli@sitio.test', 'caps' => array( 'read', 'edit_posts' ), 'roles' => array( 1 => array( 'editor' ) ) ),
	3 => array( 'name' => 'Sus Suscrita', 'login' => 'sus', 'email' => 'sus@sitio.test', 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'subscriber' ) ) ),
	4 => array( 'name' => 'Beto Socio', 'login' => 'beto', 'email' => 'beto@sitio.test', 'caps' => $admin_caps, 'roles' => array( 1 => array( 'administrator' ) ) ),
	5 => array( 'name' => 'Juan Pérez', 'login' => 'jperez', 'email' => 'juan@correo.test', 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'subscriber' ) ) ),
	6 => array( 'name' => 'Rosa Redacción', 'login' => 'rosa', 'email' => 'rosa@sitio.test', 'caps' => array( 'read', 'edit_posts' ), 'roles' => array( 1 => array( 'author' ) ) ),
	7 => array( 'name' => 'Tere Temporal', 'login' => 'tere', 'email' => 'tere@sitio.test', 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'subscriber' ) ) ),
	8 => array( 'name' => 'Paco Pasante', 'login' => 'paco', 'email' => 'paco@sitio.test', 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'subscriber' ) ) ),
);
foreach ( array( 'Nota uno', 'Nota dos', 'Nota tres' ) as $t ) wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $t, 'post_author' => 6 ) );
$vieja    = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'trash', 'post_title' => 'Promoción vieja', 'post_author' => 1 ) );
$horario  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Horario de fin de año', 'post_author' => 1 ) );
$contacto = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Contacto', 'post_author' => 1 ) );
update_post_meta( $contacto, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'c1', 'elType' => 'container', 'settings' => array(), 'elements' => array( array( 'id' => 'f1', 'elType' => 'widget', 'widgetType' => 'form', 'settings' => array( 'form_name' => 'Contacto', 'email_to' => 'info@negocio.test', 'submit_actions' => array( 'email' ) ), 'elements' => array() ) ) ) ) ) ) );
$GLOBALS['comments'][1]  = (object) array( 'comment_ID' => '1', 'comment_post_ID' => (string) $horario, 'comment_author' => 'Lupita Cliente', 'comment_author_email' => 'lupita@correo.test', 'comment_author_IP' => '10.0.0.1', 'comment_content' => 'Muy buen servicio', 'comment_approved' => '0', 'comment_type' => 'comment', 'comment_parent' => '0', 'user_id' => '0', 'comment_date' => '2026-12-01 10:00:00' );
$GLOBALS['menus_nav'][]  = (object) array( 'term_id' => 900, 'name' => 'Principal', 'slug' => 'principal', 'count' => 0 );
$GLOBALS['options']     += array( 'blog_public' => '1', 'admin_email' => 'admin@negocio.test', 'default_role' => 'subscriber', 'show_on_front' => 'posts', 'page_on_front' => '0', 'page_for_posts' => '0', 'posts_per_page' => '10', 'blogname' => 'Sitio de prueba', 'blogdescription' => '', 'timezone_string' => 'America/Mexico_City', 'date_format' => 'd/m/Y', 'time_format' => 'H:i', 'start_of_week' => '1', 'permalink_structure' => '/%postname%/' );
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
Digitalisimo_AI_Post_Manage::init();
Digitalisimo_AI_Assistant_Ability::register();
do_action( 'wp_abilities_api_init' );
$GLOBALS['script'] = array();
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['model_calls'][] = $request; return $GLOBALS['script'] ? array_shift( $GLOBALS['script'] ) : 'Listo.'; } );

/** Una llamada por el MCP: la Ability, como el usuario actual y sin el contexto del Asistente. */
function mcp( $tool, array $input ) { return wp_get_ability( 'digitalisimo-ia/' . $tool )->execute( $input ); }
/** ¿Es la respuesta de la primera llamada (nada hecho, con el texto y un código)? */
function asks( $r ) { return is_array( $r ) && true === ( $r['needs_confirmation'] ?? null ) && false === ( $r['done'] ?? null ) && 1 === preg_match( '/^[a-f0-9]{16}$/', (string) ( $r['confirm_code'] ?? '' ) ); }
function code_of( $r ) { return is_array( $r ) ? (string) ( $r['confirm_code'] ?? '' ) : ''; }
function tj( $v ) { return is_wp_error( $v ) ? 'WP_Error ' . $v->get_error_code() . ': ' . $v->get_error_message() : json_encode( $v, JSON_UNESCAPED_UNICODE ); }
/** Todo lo que queda guardado (opciones, transients y lo que vio el modelo), para buscar un código en claro. */
function stored() { return json_encode( array( $GLOBALS['options'], $GLOBALS['transients'] ?? array(), $GLOBALS['posts'], $GLOBALS['meta'], $GLOBALS['model_calls'] ?? array() ), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR ); }
function role_of( $id ) { return $GLOBALS['users'][ $id ]['roles'][1] ?? null; }
/** Un rechazo claro: error, dice que no se hizo nada y cómo seguir. */
function rejected( $r ) { return is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'No hice nada' ) && false !== strpos( $r->get_error_message(), 'confirm_code' ); }

/* ---------------- N1: se anuncia en las que cambian algo; el chat no lo ve ---------------- */
$writes = array( 'users', 'post-manage', 'site-settings', 'comments', 'menus', 'contact-forms' );
foreach ( $writes as $tool ) {
	$ab     = wp_get_ability( 'digitalisimo-ia/' . $tool );
	$schema = $ab ? $ab->get_input_schema() : array();
	check( 'string' === ( $schema['properties']['confirm_code']['type'] ?? '' ), 'N1: ' . $tool . ' admite confirm_code en su esquema' );
	check( $ab && false !== strpos( $ab->get_description(), 'confirm_code' ) && false !== strpos( $ab->get_description(), 'dos pasos' ), 'N1: la descripción de ' . $tool . ' explica el segundo paso' );
	check( ! in_array( 'confirm_code', (array) ( $schema['required'] ?? array() ), true ), 'N1: confirm_code no es obligatorio en ' . $tool );
}
// Ninguna herramienta que cambia algo se registra sin el segundo paso (tampoco una nueva): en el código, todo
// wp_register_ability() pasa por Digitalisimo_AI_Confirm::wrap(), salvo las que sólo leen.
$read_only = array( 'class-digitalisimo-ai-assistant-ability.php', 'class-digitalisimo-ai-site-reader.php', 'class-digitalisimo-ai-credits.php', 'class-digitalisimo-ai-usage.php', 'class-digitalisimo-ai-assistant-review.php' );
$bare      = array();
$wrapped   = 0;
foreach ( glob( $root . '*.php' ) as $file ) {
	foreach ( file( $file ) as $line ) {
		if ( false === strpos( $line, 'wp_register_ability(' ) || false !== strpos( $line, 'function_exists' ) || 0 === strpos( ltrim( $line ), '*' ) ) continue;
		if ( false !== strpos( $line, 'Digitalisimo_AI_Confirm::wrap(' ) ) { $wrapped++; continue; }
		if ( ! in_array( basename( $file ), $read_only, true ) ) $bare[] = basename( $file );
	}
}
check( array() === $bare && $wrapped >= 8, 'N1: toda herramienta que cambia algo se registra con el segundo paso (' . $wrapped . '); sin él: ' . implode( ', ', $bare ) );
foreach ( $read_only as $file ) {
	$src = (string) file_get_contents( $root . $file );
	check( 0 === preg_match( "/'readonly'\s*=>\s*false/", $src ), 'N1: ' . $file . ' sólo registra herramientas que leen' );
}
$reader = wp_get_ability( 'digitalisimo-ia/read-page-text' );
check( $reader && ! isset( $reader->get_input_schema()['properties']['confirm_code'] ) && false === strpos( $reader->get_description(), 'confirm_code' ), 'N1: una herramienta que sólo lee no lo lleva' );
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
foreach ( $writes as $tool ) {
	$entry = $catalog[ 'digitalisimo-ia/' . $tool ] ?? array();
	check( $entry && ! isset( $entry['schema']['properties']['confirm_code'] ) && false === strpos( (string) $entry['description'], 'confirm_code' ), 'N1: al modelo del chat no se le enseña confirm_code (' . $tool . ')' );
}

/* ---------------- N2: dar el rol de administrador ---------------- */
$in = array( 'action' => 'set_role', 'user' => 'Sus Suscrita', 'role' => 'administrador' );
$r1 = mcp( 'users', $in );
check( array( 'subscriber' ) === role_of( 3 ), 'N2: la primera llamada no cambia el rol' );
check( asks( $r1 ), 'N2: devuelve que falta confirmar, con un código: ' . tj( $r1 ) );
check( 0 === strpos( (string) ( $r1['text'] ?? '' ), 'Voy a cambiar el rol de Sus Suscrita (su usuario es sus y su correo, s***@***): ahora es suscriptor y pasará a ser administrador.' ) && false !== strpos( (string) ( $r1['final'] ?? '' ), 'puede hacer TODO' ), 'N2: con el mismo texto y aviso de la tarjeta: ' . tj( $r1 ) );
check( true === ( $r1['can_undo'] ?? null ) && 15 === ( $r1['expires_in_minutes'] ?? 0 ) && false !== strpos( (string) ( $r1['notice'] ?? '' ), 'No hice nada' ) && false !== strpos( (string) ( $r1['notice'] ?? '' ), 'confirm_code' ), 'N2: dice si se puede deshacer, cuánto dura el código y cómo seguir: ' . tj( $r1 ) );
check( false === strpos( stored(), code_of( $r1 ) ), 'N2: el código no queda guardado en claro en ningún lado' );
$r2 = mcp( 'users', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( array( 'administrator' ) === role_of( 3 ) && is_array( $r2 ) && empty( $r2['needs_confirmation'] ) && ! empty( $r2['change_id'] ), 'N2: con el código, se aplica: ' . tj( $r2 ) );
$GLOBALS['users'][3]['roles'][1] = array( 'subscriber' );
$r3 = mcp( 'users', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( rejected( $r3 ) && array( 'subscriber' ) === role_of( 3 ), 'N2: el mismo código no sirve otra vez: ' . tj( $r3 ) );

/* ---------------- N3: quitar a una persona; códigos que no valen ---------------- */
$in = array( 'action' => 'remove', 'user' => 'Rosa Redacción', 'reassign_to' => 'Ana Admin' );
$r1 = mcp( 'users', $in );
check( isset( $GLOBALS['users'][6] ) && empty( $GLOBALS['deleted_users'] ), 'N3: la primera llamada no quita a nadie' );
check( asks( $r1 ) && 'Voy a quitar a Rosa Redacción (su usuario es rosa y su correo, r***@***) de tu sitio. Sus 3 publicaciones pasan a Ana Admin (su usuario es ana y su correo, a***@***).' === ( $r1['text'] ?? '' ) && false !== strpos( (string) ( $r1['final'] ?? '' ), 'no se puede deshacer' ) && false === ( $r1['can_undo'] ?? null ), 'N3: dice a quién, a quién pasa su contenido y que no se deshace: ' . tj( $r1 ) );
// Otros datos: el contenido pasaría a otra persona.
$bad = mcp( 'users', array( 'reassign_to' => 'Beto Socio', 'confirm_code' => code_of( $r1 ) ) + $in );
check( rejected( $bad ) && isset( $GLOBALS['users'][6] ), 'N3: un código pedido para otros datos (otro destino del contenido) no sirve: ' . tj( $bad ) );
$bad = mcp( 'users', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( rejected( $bad ) && isset( $GLOBALS['users'][6] ), 'N3: y se gasta al fallar: ya no sirve ni con los datos de antes: ' . tj( $bad ) );
// De otro usuario.
$r1 = mcp( 'users', $in );
$GLOBALS['user'] = 4;
$bad = mcp( 'users', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( rejected( $bad ) && isset( $GLOBALS['users'][6] ), 'N3: el código de otra persona no sirve: ' . tj( $bad ) );
$GLOBALS['user'] = 1;
// Algo cambió en el sitio desde la primera llamada: Rosa tiene una publicación más.
$extra = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Nota cuatro', 'post_author' => 6 ) );
$bad   = mcp( 'users', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( rejected( $bad ) && isset( $GLOBALS['users'][6] ), 'N3: si lo que se mostró ya no es lo que pasaría, el código no sirve: ' . tj( $bad ) );
unset( $GLOBALS['posts'][ $extra ] );
// Vencido.
$r1 = mcp( 'users', $in );
foreach ( $GLOBALS['transients'] as $k => $v ) {
	if ( is_array( $v ) && isset( $v['expires'] ) ) $GLOBALS['transients'][ $k ]['expires'] = time() - 1;
}
$bad = mcp( 'users', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( rejected( $bad ) && isset( $GLOBALS['users'][6] ), 'N3: un código vencido no sirve: ' . tj( $bad ) );
// Mal escrito o inventado.
foreach ( array( 'abc', '0123456789abcdef', 'SI' ) as $fake ) {
	$bad = mcp( 'users', $in + array( 'confirm_code' => $fake ) );
	check( rejected( $bad ) && isset( $GLOBALS['users'][6] ), 'N3: un código inventado («' . $fake . '») no sirve: ' . tj( $bad ) );
}
// Tope de códigos vivos por persona: los más viejos dejan de servir.
$first = mcp( 'users', $in );
$codes = array();
for ( $i = 0; $i < 30; $i++ ) $codes[] = code_of( mcp( 'users', $in ) );
check( 30 === count( array_unique( $codes ) ), 'N3: cada llamada da un código distinto' );
$alive = count( array_filter( array_keys( $GLOBALS['transients'] ), function ( $k ) { return is_array( $GLOBALS['transients'][ $k ] ) && isset( $GLOBALS['transients'][ $k ]['bind'] ); } ) );
check( $alive > 0 && $alive <= 20, 'N3: quedan vivos a lo más 20 códigos por persona (' . $alive . ')' );
$bad = mcp( 'users', $in + array( 'confirm_code' => code_of( $first ) ) );
check( rejected( $bad ) && isset( $GLOBALS['users'][6] ), 'N3: el más viejo ya no sirve: ' . tj( $bad ) );
// Y con uno bueno, se quita.
$r2 = mcp( 'users', $in + array( 'confirm_code' => end( $codes ) ) );
check( ! isset( $GLOBALS['users'][6] ) && array( 6, 1 ) === end( $GLOBALS['deleted_users'] ) && is_array( $r2 ) && empty( $r2['needs_confirmation'] ), 'N3: con un código vigente se quita y su contenido pasa a Ana: ' . tj( $r2 ) );

/* ---------------- N4: borrar para siempre, ocultar el sitio, el correo de un formulario y borrar un menú ---------------- */
$in = array( 'action' => 'delete', 'post_id' => $vieja );
$r1 = mcp( 'post-manage', $in );
check( isset( $GLOBALS['posts'][ $vieja ] ) && asks( $r1 ) && false !== strpos( (string) $r1['text'], 'Voy a borrar para siempre la entrada «Promoción vieja»' ) && false !== strpos( (string) $r1['final'], 'no se puede recuperar' ), 'N4: borrar para siempre no borra a la primera y lo dice en llano: ' . tj( $r1 ) );
$r2 = mcp( 'post-manage', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( ! isset( $GLOBALS['posts'][ $vieja ] ) && is_array( $r2 ) && empty( $r2['needs_confirmation'] ), 'N4: con el código se borra: ' . tj( $r2 ) );

$in = array( 'action' => 'update', 'search_engines' => 'hide' );
$r1 = mcp( 'site-settings', $in );
check( '1' === (string) get_option( 'blog_public' ) && asks( $r1 ) && false !== strpos( (string) $r1['text'], 'Voy a ocultar' ) && false !== strpos( (string) $r1['confirm_label'], 'Google' ), 'N4: ocultar el sitio a los buscadores no se hace a la primera: ' . tj( $r1 ) );
$r2 = mcp( 'site-settings', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( '0' === (string) get_option( 'blog_public' ) && is_array( $r2 ) && empty( $r2['needs_confirmation'] ), 'N4: con el código queda oculto: ' . tj( $r2 ) );

$form = function () use ( $contacto ) { return json_decode( get_post_meta( $contacto, '_elementor_data', true ), true )[0]['elements'][0]['settings']['email_to']; };
$in   = array( 'action' => 'set_email', 'form' => 'Contacto', 'email' => 'ventas@negocio.test' );
$r1   = mcp( 'contact-forms', $in );
check( 'info@negocio.test' === $form() && asks( $r1 ) && false !== strpos( (string) $r1['text'], 'ventas@negocio.test' ), 'N4: el correo de avisos de un formulario no cambia a la primera: ' . tj( $r1 ) );
$bad  = mcp( 'contact-forms', array( 'email' => 'otro@ajeno.test', 'confirm_code' => code_of( $r1 ) ) + $in );
check( rejected( $bad ) && 'info@negocio.test' === $form(), 'N4: el código de un correo no sirve para otro: ' . tj( $bad ) );
$r1   = mcp( 'contact-forms', $in );
$r2   = mcp( 'contact-forms', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( 'ventas@negocio.test' === $form() && is_array( $r2 ) && empty( $r2['needs_confirmation'] ), 'N4: con el código llegan al correo nuevo: ' . tj( $r2 ) );

$in = array( 'action' => 'delete', 'menu' => 'Principal' );
$r1 = mcp( 'menus', $in );
check( false !== wp_get_nav_menu_object( 900 ) && asks( $r1 ) && false !== strpos( (string) $r1['text'], '«Principal»' ) && true === ( $r1['can_undo'] ?? null ), 'N4: borrar un menú no lo borra a la primera: ' . tj( $r1 ) );
$r2 = mcp( 'menus', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( false === wp_get_nav_menu_object( 900 ) && is_array( $r2 ) && empty( $r2['needs_confirmation'] ), 'N4: con el código se borra: ' . tj( $r2 ) );

/* ---------------- N5: lo que no lleva casilla sigue en una llamada ---------------- */
$r = mcp( 'users', array( 'action' => 'set_role', 'user' => 'Juan Pérez', 'role' => 'editor' ) );
check( array( 'editor' ) === role_of( 5 ) && is_array( $r ) && empty( $r['needs_confirmation'] ) && ! isset( $r['confirm_code'] ), 'N5: cambiar el rol a editor se hace en una llamada: ' . tj( $r ) );
$r = mcp( 'comments', array( 'action' => 'approve', 'author' => 'Lupita Cliente' ) );
check( '1' === $GLOBALS['comments'][1]->comment_approved && is_array( $r ) && empty( $r['needs_confirmation'] ), 'N5: aprobar un comentario, también: ' . tj( $r ) );
$r = mcp( 'post-manage', array( 'action' => 'trash', 'post_id' => $horario ) );
check( 'trash' === $GLOBALS['posts'][ $horario ]->post_status && is_array( $r ) && empty( $r['needs_confirmation'] ), 'N5: mandar a la papelera (de ahí se saca), también: ' . tj( $r ) );
$r = mcp( 'site-settings', array( 'action' => 'update', 'search_engines' => 'show' ) );
check( '1' === (string) get_option( 'blog_public' ) && is_array( $r ) && empty( $r['needs_confirmation'] ), 'N5: volver a mostrar el sitio, también: ' . tj( $r ) );
$r = mcp( 'users', array( 'action' => 'search', 'user' => 'Juan' ) );
check( 1 === count( $r['usuarios'] ?? array() ), 'N5: leer sigue igual: ' . tj( $r ) );
$r = mcp( 'users', array( 'action' => 'set_role', 'user' => 'Tere Temporal', 'role' => 'autor', 'confirm_code' => '0123456789abcdef' ) );
check( array( 'author' ) === role_of( 7 ) && is_array( $r ) && empty( $r['needs_confirmation'] ), 'N5: un código de más en lo que no lo pide no estorba: ' . tj( $r ) );

/* ---------------- N6: en el chat nada cambia para la persona ---------------- */
$desk  = new ReflectionProperty( 'Digitalisimo_AI_Assistant_Context', 'desk' );
if ( PHP_VERSION_ID < 80100 ) $desk->setAccessible( true );
$req   = function ( array $params = array() ) { return new WP_REST_Request( $params, array( 'X-Digitalisimo-Assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) ); };
$route = function ( $callback, WP_REST_Request $request ) use ( $desk ) {
	$desk->setValue( null, 0 );
	$allowed = Digitalisimo_AI_Assistant::permission( $request );
	return true === $allowed ? call_user_func( array( 'Digitalisimo_AI_Assistant', $callback ), $request ) : $allowed;
};
$of      = function ( $events, $type ) { return array_values( array_filter( $events, function ( $e ) use ( $type ) { return $e['type'] === $type; } ) ); };
$n       = 0;
$propose = function ( array $input, $message = 'hazlo' ) use ( $route, $req, $of, &$n ) {
	$GLOBALS['script'] = array( array( 'text' => 'Va.', 'calls' => array( array( 'id' => 'toolu_n' . ( ++$n ), 'name' => 'digitalisimo-ia-users', 'input' => $input ) ) ), 'Listo.' );
	$res               = $route( 'rest_message', $req( array( 'message' => $message ) ) );
	check( $res instanceof WP_REST_Response, 'La ruta responde con eventos' );
	$ev = $res->data['events'];
	return array( $ev[0]['id'] ?? 0, $of( $ev, 'confirm' )[0]['action'] ?? null, $of( $ev, 'tool' )[0]['message'] ?? array() );
};
$approve = function ( $conv, $card, $explicit = false ) use ( $route, $req, $of ) {
	$GLOBALS['script'] = array( 'Listo.' );
	$r = $route( 'rest_confirm', $req( array( 'conversation' => $conv, 'action' => $card['id'] ?? '', 'decision' => 'approve', 'explicit' => $explicit ) ) );
	return $r instanceof WP_REST_Response ? ( $of( $r->data['events'], 'tool' )[0]['message'] ?? array() ) : $r;
};
list( $cid, $card ) = $propose( array( 'action' => 'set_role', 'user' => 'Paco Pasante', 'role' => 'administrador' ), 'haz administrador a Paco' );
check( $card && true === $card['ack'] && false !== strpos( (string) $card['final'], 'puede hacer TODO' ) && array( 'subscriber' ) === role_of( 8 ), 'N6: en el chat sigue la tarjeta con su casilla y nada se hace antes: ' . tj( $card ) );
check( ! array_key_exists( 'server_input', (array) $card ) && false === strpos( tj( $card ), 'confirm' ), 'N6: la tarjeta que va al navegador no lleva códigos' );
check( false === strpos( stored(), 'confirm_code' ), 'N6: con la tarjeta pendiente no hay ningún código guardado, ni lo vio el modelo' );
$res = $approve( $cid, $card, false );
check( is_wp_error( $res ) && array( 'subscriber' ) === role_of( 8 ), 'N6: sin marcar la casilla el servidor no lo hace' );
$res = $approve( $cid, $card, true );
check( 'ok' === ( $res['status'] ?? '' ) && array( 'administrator' ) === role_of( 8 ), 'N6: con la casilla, sí: ' . tj( $res ) );
check( false === strpos( json_encode( $GLOBALS['model_calls'] ), 'confirm_code' ) && false === strpos( json_encode( get_option( Digitalisimo_AI_Assistant_Tools::LOG ) ), 'confirm_code' ), 'N6: el modelo y la bitácora del Asistente nunca ven el código' );
// El modelo no puede saltarse la tarjeta escribiendo él un código.
$GLOBALS['users'][8]['roles'][1] = array( 'subscriber' );
list( $cid, $card, $tool ) = $propose( array( 'action' => 'set_role', 'user' => 'Paco Pasante', 'role' => 'administrador', 'confirm_code' => '0123456789abcdef' ), 'hazlo ya' );
check( array( 'subscriber' ) === role_of( 8 ) && ( $card ? true === $card['ack'] : 'ok' !== ( $tool['status'] ?? '' ) ), 'N6: un código escrito por el modelo no hace nada: ' . tj( $card ?: $tool ) );
// Si algo cambió desde que se mostró la tarjeta, no se hace (lo que se confirma es lo que se vio).
$GLOBALS['users'][9] = array( 'name' => 'Nora Notas', 'login' => 'nora', 'email' => 'nora@sitio.test', 'caps' => array( 'read', 'edit_posts' ), 'roles' => array( 1 => array( 'author' ) ) );
wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Nota de Nora', 'post_author' => 9 ) );
list( $cid, $card ) = $propose( array( 'action' => 'remove', 'user' => 'Nora Notas', 'reassign_to' => 'Ana Admin' ), 'quita a Nora' );
check( $card && true === $card['ack'] && false !== strpos( (string) $card['text'], 'Voy a quitar a Nora Notas (su usuario es nora y su correo, nora@sitio.test) de tu sitio.' ) && false !== strpos( (string) $card['text'], 'Ana Admin' ), 'N6: la tarjeta de quitar a Nora: ' . tj( $card ) );
wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Otra de Nora', 'post_author' => 9 ) );
$res = $approve( $cid, $card, true );
check( isset( $GLOBALS['users'][9] ) && is_array( $res ) && 'ok' !== ( $res['status'] ?? '' ), 'N6: si cambió lo que decía la tarjeta, al confirmar no se hace: ' . tj( $res ) );
list( $cid, $card ) = $propose( array( 'action' => 'remove', 'user' => 'Nora Notas', 'reassign_to' => 'Ana Admin' ), 'quita a Nora' );
$res = $approve( $cid, $card, true );
check( ! isset( $GLOBALS['users'][9] ) && 'ok' === ( $res['status'] ?? '' ), 'N6: con la tarjeta nueva, sí: ' . tj( $res ) );

// Un código que en el chat no vale por CUALQUIER motivo (vencido, gastado, perdido): la tarjeta llevaba casilla y lo de
// ahora ya no la pide, así que no es lo que la persona aceptó. Por el MCP, el mismo código de más no estorba (N5).
$desk = new ReflectionProperty( 'Digitalisimo_AI_Assistant_Context', 'desk' );
if ( PHP_VERSION_ID < 80100 ) $desk->setAccessible( true );
$was  = $desk->getValue();
$in   = array( 'action' => 'set_role', 'user' => 'Tere Temporal', 'role' => 'editor' );
$gate = function ( $code ) use ( $in ) { return Digitalisimo_AI_Assistant_Context::with( 'digitalisimo-ia/users', 'write', function () use ( $in, $code ) { return Digitalisimo_AI_Confirm::gate( 'digitalisimo-ia/users', $in, $code ); } ); };
$desk->setValue( null, (int) $GLOBALS['user'] );
$bad = array( $gate( '0123456789abcdef' ), $gate( 'nada' ) );
$ok  = $gate( null );
$desk->setValue( null, 0 );
$out = Digitalisimo_AI_Confirm::gate( 'digitalisimo-ia/users', $in, '0123456789abcdef' );
$desk->setValue( null, $was );
check( is_wp_error( $bad[0] ) && is_wp_error( $bad[1] ) && null === $ok && null === $out, 'N6: en el chat, un código que no vale por cualquier motivo detiene el cambio: ' . tj( array( is_wp_error( $bad[0] ), is_wp_error( $bad[1] ), $ok, $out ) ) );

/* ---------------- N7: la bitácora del MCP ---------------- */
function add_option( $k, $v, $d = '', $autoload = null ) { if ( array_key_exists( $k, $GLOBALS['options'] ) ) return false; $GLOBALS['options'][ $k ] = $v; return true; }
require dirname( __DIR__ ) . '/digitalisimo-elements/modules/digitalisimo-mcp/class-write-log.php';
$ab       = wp_get_ability( 'digitalisimo-ia/users' );
$ab->args = \Digitalisimo\Elements\Mcp\Write_Log::wrap( $ab->args, 'digitalisimo-ia/users' );
$in       = array( 'action' => 'set_role', 'user' => 'Tere Temporal', 'role' => 'administrador' );
$r1       = mcp( 'users', $in );
$r2       = mcp( 'users', $in + array( 'confirm_code' => code_of( $r1 ) ) );
$log      = array_values( (array) get_option( \Digitalisimo\Elements\Mcp\Write_Log::OPTION, array() ) );
check( asks( $r1 ) && array( 'administrator' ) === role_of( 7 ) && 2 === count( $log ), 'N7: las dos llamadas quedan en la bitácora del MCP: ' . tj( $log ) );
check( 'needs_confirmation' === ( $log[0]['result'] ?? '' ) && 'ok' === ( $log[1]['result'] ?? '' ) && 'set_role' === ( $log[1]['action'] ?? '' ) && 'mcp' === ( $log[1]['via'] ?? '' ), 'N7: la primera como pendiente de confirmar y la confirmada como hecha: ' . tj( $log ) );
check( false === strpos( tj( $log ), code_of( $r1 ) ) && false === strpos( stored(), code_of( $r1 ) ), 'N7: el código no queda en la bitácora' );

/* ---------------- N8: la huella no depende del reloj ---------------- */
$reduce = new ReflectionMethod( 'Digitalisimo_AI_Confirm', 'reduce' );
if ( PHP_VERSION_ID < 80100 ) $reduce->setAccessible( true );
$hace_poco = time() - 30;
check( $hace_poco === $reduce->invoke( null, $hace_poco ), 'N8: la hora de un cambio de hace medio minuto entra con su valor: ' . tj( $reduce->invoke( null, $hace_poco ) ) );
$hace_una_hora = gmdate( 'Y-m-d H:i:s', time() - 3600 );
check( $hace_una_hora === $reduce->invoke( null, $hace_una_hora ), 'N8: una fecha de hace una hora, también: ' . tj( $reduce->invoke( null, $hace_una_hora ) ) );
check( array( 'id' => 'abc', 'time' => $hace_poco ) === $reduce->invoke( null, array( 'id' => 'abc', 'time' => $hace_poco ) ), 'N8: el cambio original queda con su id y su hora' );
// «Publicar ahora» pone la fecha de este segundo: esa fecha no entra en la huella (si no, ningún código valdría).
$borrador = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Borrador de la huella', 'post_author' => 1, 'post_date' => '2026-11-01 10:00:00', 'post_date_gmt' => '2026-11-01 16:00:00' ) );
$b1       = Digitalisimo_AI_Confirm::bind( 'digitalisimo-ia/post-manage', array( 'action' => 'publish', 'post_id' => $borrador ) );
sleep( 1 );
$b2       = Digitalisimo_AI_Confirm::bind( 'digitalisimo-ia/post-manage', array( 'action' => 'publish', 'post_id' => $borrador ) );
check( $b1 === $b2, 'N8: la huella de «publicar ahora» es la misma un segundo después' );
check( $b1 !== Digitalisimo_AI_Confirm::bind( 'digitalisimo-ia/post-manage', array( 'action' => 'schedule', 'post_id' => $borrador, 'date' => '2030-01-01 10:00' ) ), 'N8: y otra si lo que se pide es otra cosa' );

/* ---------------- N9: borrar un menú, con dónde se muestra ---------------- */
$GLOBALS['menus_nav'][]                      = (object) array( 'term_id' => 901, 'name' => 'Pie', 'slug' => 'pie', 'count' => 0 );
$GLOBALS['theme_mods']['nav_menu_locations'] = array( 'primary' => 901 );
$in   = array( 'action' => 'delete', 'menu' => 'Pie' );
$plan = Digitalisimo_AI_Menus::plan( $in );
check( is_array( $plan ) && array( 'primary' ) === ( $plan['locations'] ?? null ), 'N9: el plan de borrar un menú lleva dónde se muestra: ' . tj( is_array( $plan ) ? ( $plan['locations'] ?? null ) : $plan ) );
$r1   = mcp( 'menus', $in );
check( asks( $r1 ) && false !== strpos( (string) $r1['text'], 'Menú principal' ), 'N9: la primera llamada dice dónde se ve hoy: ' . tj( $r1 ) );
// Entre la primera llamada y la segunda, el menú deja de estar en ese lugar: ya no es lo que se mostró.
$GLOBALS['theme_mods']['nav_menu_locations'] = array();
$bad  = mcp( 'menus', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( rejected( $bad ) && false !== wp_get_nav_menu_object( 901 ), 'N9: si el menú cambió de lugar, el código no sirve y no se borra: ' . tj( $bad ) );
$r1   = mcp( 'menus', $in );
$r2   = mcp( 'menus', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( false === wp_get_nav_menu_object( 901 ) && is_array( $r2 ) && empty( $r2['needs_confirmation'] ), 'N9: con un código de lo que hay ahora, se borra: ' . tj( $r2 ) );

/* ---------------- N10: el código se gasta con una operación atómica ---------------- */
// delete_transient() de estas pruebas dice siempre que sí (como una caché de objetos que no avisa): el uso único no
// puede depender de eso. Una segunda petición que ya leyó el código (o una caché que lo sigue devolviendo) no pasa.
check( true === delete_transient( 'no-existe-' . wp_rand() ), 'N10: el doble de delete_transient() devuelve true aunque no borre nada' );
$GLOBALS['users'][5]['roles'][1] = array( 'subscriber' );
$in    = array( 'action' => 'set_role', 'user' => 'Juan Pérez', 'role' => 'administrador' );
$r1    = mcp( 'users', $in );
$viejo = $GLOBALS['transients'];
$r2    = mcp( 'users', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( asks( $r1 ) && array( 'administrator' ) === role_of( 5 ) && is_array( $r2 ) && empty( $r2['needs_confirmation'] ), 'N10: la primera vez el código sirve: ' . tj( $r2 ) );
$GLOBALS['users'][5]['roles'][1] = array( 'subscriber' );
$GLOBALS['transients']           = $viejo; // La caché sigue devolviendo el código ya usado.
$r3    = mcp( 'users', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( rejected( $r3 ) && array( 'subscriber' ) === role_of( 5 ), 'N10: aunque la caché lo siga devolviendo, el código usado no sirve otra vez: ' . tj( $r3 ) );
check( false === strpos( json_encode( $GLOBALS['wpdb']->rows ), code_of( $r1 ) ), 'N10: la marca de «usado» tampoco guarda el código en claro' );

/* ---------------- N11: una sola publicación, en singular ---------------- */
$GLOBALS['users'][10] = array( 'name' => 'Uli Única', 'login' => 'uli', 'email' => 'uli@sitio.test', 'caps' => array( 'read', 'edit_posts' ), 'roles' => array( 1 => array( 'author' ) ) );
wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'La única de Uli', 'post_author' => 10 ) );
$r1 = mcp( 'users', array( 'action' => 'remove', 'user' => 'Uli Única', 'reassign_to' => 'Ana Admin' ) );
check( asks( $r1 ) && 'Voy a quitar a Uli Única (su usuario es uli y su correo, u***@***) de tu sitio. Su 1 publicación pasa a Ana Admin (su usuario es ana y su correo, a***@***).' === ( $r1['text'] ?? '' ), 'N11: con una sola publicación, en singular: ' . tj( $r1 ) );

/* ---------------- N12: un correo tapado no entra por ninguna herramienta que escribe ---------------- */
foreach ( array(
	'contact-forms' => array( 'action' => 'update', 'form' => 'Contacto', 'set' => array( 'email_to' => 'j***@correo.example' ) ),
	'site-settings' => array( 'action' => 'update', 'settings' => array( 'algo' => array( 'x', 'j***@niño.example' ) ) ),
	'post-manage'   => array( 'action' => 'trash', 'post' => 'Ana <j***@correo.example>' ),
	'menus'         => array( 'action' => 'add', 'items' => array( array( 'url' => 'mailto:j***@localhost' ) ) ),
	'comments'      => array( 'action' => 'reply', 'text' => 'j***@correo.example' ),
	'users'         => array( 'action' => 'create', 'name' => 'X', 'email' => '***@correo.example', 'role' => 'editor' ),
) as $tool => $input ) {
	$was = stored();
	$ok  = wp_get_ability( 'digitalisimo-ia/' . $tool )->check_permissions( $input );
	$r   = mcp( $tool, $input );
	check( is_wp_error( $ok ) && 'digitalisimo_ia_confirm_masked_email' === $ok->get_error_code() && is_wp_error( $r ) && $was === stored(), 'N12: ' . $tool . ' rechaza un correo tapado y no escribe nada: ' . tj( $ok ) . ' ' . tj( $r ) );
}
$ok = wp_get_ability( 'digitalisimo-ia/comments' )->check_permissions( array( 'action' => 'reply', 'text' => 'Le escribimos a a***@b.com, ¿es el suyo?' ) );
check( ! is_wp_error( $ok ) || 'digitalisimo_ia_confirm_masked_email' !== $ok->get_error_code(), 'N12: un texto que sólo lo menciona no se rechaza por eso: ' . tj( $ok ) );

echo 'IA Tools, segundo paso por el MCP: ' . $GLOBALS['checks'] . " comprobaciones correctas.\n";
