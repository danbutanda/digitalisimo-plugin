<?php
/**
 * IA Tools · el Asistente maneja los usuarios del sitio (pedido del dueño del 2026-12-04: «el Asistente debe poder hacer
 * todo, preguntando antes en lenguaje claro, sobre todo en lo sensible»). Sin WordPress y con el modelo simulado:
 *   U1  se ofrece al modelo, se anota destructiva entera y el Asistente decide acción por acción (buscar sin tarjeta);
 *       el servidor MCP del sitio la ofrece;
 *   U2  buscar: sin `list_users` no salen ni se buscan correos; con él, sí;
 *   U3  crear: tarjeta en llano (sin números), nada antes de «Sí», se manda el correo de bienvenida de WordPress y la
 *       contraseña nunca pasa por el chat (ni en la tarjeta, ni en la bitácora, ni al modelo); deshacer la quita;
 *   U4  dar el rol de administrador: aviso fuerte y casilla que exige el servidor; sin `promote_users`, nada;
 *   U5  cambiar el rol y deshacerlo; no deshace si alguien lo cambió después;
 *   U6  el último administrador y el usuario actual: ni se quitan ni se les quita el rol;
 *   U7  quitar: pide a quién pasa el contenido, la tarjeta dice cuántas publicaciones pasan a quién y que no se deshace,
 *       con casilla; sin `delete_users`, nada; crear no se deshace si ya tiene contenido;
 *   U8  restablecer la contraseña: sólo el correo de WordPress, sin contraseña en ningún lado;
 *   U9  multisitio: «quitar del sitio» (remove_users) en vez de borrar de la red; borrar de la red sólo un
 *       superadministrador, nunca si tiene otros sitios; un correo con cuenta en la red se agrega al sitio.
 * Falla con el código de main 7e858ea4 (IA Tools 1.0.92). Uso: php tests/ia-assistant-usuarios.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '' ) as $part ) {
	require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
}
// Con el código anterior la clase no existe: la prueba sigue hasta sus comprobaciones, que fallan.
$users_file = dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-users.php';
if ( file_exists( $users_file ) ) {
	require $users_file;
}
function rest_get_authenticated_app_password() { return null; }

/* ---------------- Usuarios, roles y red mínimos ---------------- */
class Fake_User {
	public $ID; private $was;
	public function __construct( $id ) { $this->ID = (int) $id; $this->was = $GLOBALS['users'][ $this->ID ]; }
	public function __get( $k ) {
		// Como un WP_User ya cargado: después de borrarlo conserva sus datos.
		$u = $GLOBALS['users'][ $this->ID ] ?? $this->was;
		$map = array( 'display_name' => $u['name'], 'user_login' => $u['login'], 'user_nicename' => $u['login'], 'user_email' => $u['email'], 'user_registered' => '2026-01-01 00:00:' . sprintf( '%02d', $this->ID % 60 ), 'roles' => $u['roles'][ get_current_blog_id() ] ?? array() );
		return $map[ $k ] ?? null;
	}
	public function set_role( $role ) { $GLOBALS['users'][ $this->ID ]['roles'][ get_current_blog_id() ] = '' === $role ? array() : array( $role ); $GLOBALS['role_calls'][] = array( $this->ID, $role ); }
	public function add_role( $role ) { $GLOBALS['users'][ $this->ID ]['roles'][ get_current_blog_id() ][] = $role; }
}
$GLOBALS['blog'] = 1;
function get_current_blog_id() { return $GLOBALS['blog']; }
function is_user_member_of_blog( $id, $blog ) { return isset( $GLOBALS['users'][ $id ]['roles'][ $blog ] ); }
function get_blogs_of_user( $id ) { return array_keys( $GLOBALS['users'][ $id ]['roles'] ?? array() ); }
function is_super_admin( $id = null ) { $id = null === $id ? $GLOBALS['user'] : $id; return ! empty( $GLOBALS['users'][ $id ]['super'] ); }
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $id => $u ) {
		if ( ( 'id' === $field && (int) $value === (int) $id ) || ( 'email' === $field && isset( $u['email'] ) && strtolower( $u['email'] ) === strtolower( (string) $value ) ) ) {
			return isset( $u['email'] ) ? new Fake_User( $id ) : false;
		}
	}
	return false;
}
function get_users( $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['users'] as $id => $u ) {
		if ( ! isset( $u['email'] ) || ! isset( $u['roles'][ get_current_blog_id() ] ) ) continue;
		if ( isset( $args['role'] ) && ! in_array( $args['role'], $u['roles'][ get_current_blog_id() ], true ) ) continue;
		$out[] = 'ID' === ( $args['fields'] ?? '' ) ? $id : new Fake_User( $id );
	}
	return $out;
}
$GLOBALS['roles'] = array( 'administrator' => array( 'name' => 'Administrator', 'capabilities' => array( 'manage_options' => true ) ), 'editor' => array( 'name' => 'Editor', 'capabilities' => array( 'edit_others_posts' => true ) ), 'author' => array( 'name' => 'Author', 'capabilities' => array( 'edit_posts' => true ) ), 'contributor' => array( 'name' => 'Contributor', 'capabilities' => array() ), 'subscriber' => array( 'name' => 'Subscriber', 'capabilities' => array( 'read' => true ) ), 'jefe_personal' => array( 'name' => 'Jefe de personal', 'capabilities' => array( 'promote_users' => true, 'edit_users' => true ) ) );
function get_editable_roles() { $all = $GLOBALS['roles']; if ( empty( $GLOBALS['users'][ $GLOBALS['user'] ]['can_admin'] ) ) unset( $all['administrator'] ); return $all; }
function wp_roles() { return (object) array( 'roles' => $GLOBALS['roles'] ); }
function translate_user_role( $n ) { return $n; }
function sanitize_email( $e ) { return trim( (string) $e ); }
function sanitize_user( $u, $strict = false ) { return strtolower( preg_replace( '/[^a-z0-9_.\-@]/i', '', (string) $u ) ); }
function username_exists( $l ) { foreach ( $GLOBALS['users'] as $id => $u ) if ( ( $u['login'] ?? '' ) === $l ) return $id; return false; }
function wp_insert_user( $d ) {
	$id = 50 + count( $GLOBALS['users'] );
	$GLOBALS['users'][ $id ] = array( 'name' => $d['display_name'], 'login' => $d['user_login'], 'email' => $d['user_email'], 'caps' => array( 'read' ), 'roles' => array( get_current_blog_id() => array( $d['role'] ) ) );
	$GLOBALS['inserted_users'][] = $d;
	return $id;
}
function wpmu_create_user( $login, $pass, $email ) { $id = 50 + count( $GLOBALS['users'] ); $GLOBALS['users'][ $id ] = array( 'name' => $login, 'login' => $login, 'email' => $email, 'caps' => array( 'read' ), 'roles' => array() ); $GLOBALS['inserted_users'][] = compact( 'login', 'pass', 'email' ); return $id; }
function add_user_to_blog( $blog, $id, $role ) { $GLOBALS['users'][ $id ]['roles'][ $blog ] = array( $role ); $GLOBALS['added_to_blog'][] = array( $blog, $id, $role ); return true; }
function wp_update_user( $d ) { if ( isset( $d['display_name'] ) ) $GLOBALS['users'][ $d['ID'] ]['name'] = $d['display_name']; return $d['ID']; }
function wp_send_new_user_notifications( $id, $notify = 'both' ) { $GLOBALS['mails'][] = array( 'welcome', $id, $notify ); }
function retrieve_password( $login ) { $GLOBALS['mails'][] = array( 'reset', $login ); return true; }
function wp_delete_user( $id, $reassign = null ) {
	if ( $reassign ) foreach ( $GLOBALS['posts'] as $p ) if ( (int) ( $p->post_author ?? 0 ) === (int) $id ) $p->post_author = (int) $reassign;
	if ( is_multisite() ) unset( $GLOBALS['users'][ $id ]['roles'][ get_current_blog_id() ] ); else unset( $GLOBALS['users'][ $id ] );
	$GLOBALS['deleted_users'][] = array( $id, $reassign, is_multisite() ? 'site' : 'all' );
	return true;
}
function wpmu_validate_user_signup( $login, $email ) { $e = new WP_Error(); if ( false !== strpos( $email, '@vetado.test' ) ) { $e = new WP_Error( 'user_email', 'Ese dominio de correo no está permitido.' ); } return array( 'user_name' => $login, 'user_email' => $email, 'errors' => $e ); }
function wpmu_delete_user( $id ) { unset( $GLOBALS['users'][ $id ] ); $GLOBALS['deleted_users'][] = array( $id, null, 'network' ); return true; }
// Cuenta lo de cada autor como lo haría la consulta real (todo, o sin revisiones).
class Users_DB extends Fake_DB {
	public function get_var( $q ) {
		if ( is_array( $q ) && false !== strpos( $q[0], 'post_author' ) ) {
			$all = false === strpos( $q[0], 'revision' );
			$n   = 0;
			foreach ( $GLOBALS['posts'] as $p ) if ( (int) ( $p->post_author ?? 0 ) === (int) $q[1][0] && ( $all || 'revision' !== $p->post_type ) ) $n++;
			return (string) $n;
		}
		return parent::get_var( $q );
	}
}
$GLOBALS['wpdb'] = new Users_DB();

$admin_caps = array( 'read', 'edit_posts', 'manage_options', 'list_users', 'create_users', 'promote_users', 'delete_users', 'remove_users', 'edit_users', 'promote_user', 'edit_user', 'delete_user', 'remove_user' );
$GLOBALS['users'] = array(
	1 => array( 'name' => 'Ana Admin', 'login' => 'ana', 'email' => 'ana@sitio.test', 'caps' => $admin_caps, 'can_admin' => true, 'roles' => array( 1 => array( 'administrator' ) ) ),
	2 => array( 'name' => 'Eli Editora', 'login' => 'eli', 'email' => 'eli@sitio.test', 'caps' => array( 'read', 'edit_posts', 'promote_users', 'promote_user', 'edit_user', 'edit_users' ), 'roles' => array( 1 => array( 'editor' ) ) ),
	3 => array( 'name' => 'Sus Suscrita', 'login' => 'sus', 'email' => 'sus@sitio.test', 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'subscriber' ) ) ),
	4 => array( 'name' => 'Juan Pérez', 'login' => 'jperez', 'email' => 'juan@correo.test', 'caps' => array( 'read', 'edit_posts' ), 'roles' => array( 1 => array( 'author' ) ) ),
	5 => array( 'name' => 'Juan Pérez', 'login' => 'jperez2', 'email' => 'juan2@correo.test', 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'subscriber' ) ) ),
	6 => array( 'name' => 'Rosa Redacción', 'login' => 'rosa', 'email' => 'rosa@sitio.test', 'caps' => array( 'read', 'edit_posts' ), 'roles' => array( 1 => array( 'author' ) ) ),
);
foreach ( array( 'Nota uno', 'Nota dos', 'Nota tres' ) as $t ) wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $t, 'post_author' => 6 ) );
wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_title' => 'Nota uno', 'post_author' => 6 ) );

$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
$GLOBALS['options']['default_role'] = 'subscriber';
add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
Digitalisimo_AI_Assistant_Ability::register();
$GLOBALS['script'] = array();
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['model_calls'][] = $request; return $GLOBALS['script'] ? array_shift( $GLOBALS['script'] ) : 'Listo.'; } );

$desk   = new ReflectionProperty( 'Digitalisimo_AI_Assistant_Context', 'desk' );
if ( PHP_VERSION_ID < 80100 ) $desk->setAccessible( true );
$req    = function ( array $params = array() ) { return new WP_REST_Request( $params, array( 'X-Digitalisimo-Assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) ); };
$route  = function ( $callback, WP_REST_Request $request ) use ( $desk ) {
	$desk->setValue( null, 0 );
	$allowed = Digitalisimo_AI_Assistant::permission( $request );
	return true === $allowed ? call_user_func( array( 'Digitalisimo_AI_Assistant', $callback ), $request ) : $allowed;
};
$events = function ( $response ) { check( $response instanceof WP_REST_Response, 'La ruta responde con eventos: ' . ( is_wp_error( $response ) ? $response->get_error_message() : gettype( $response ) ) ); return $response->data['events']; };
$of     = function ( $events, $type ) { return array_values( array_filter( $events, function ( $e ) use ( $type ) { return $e['type'] === $type; } ) ); };
$n      = 0;
$call   = function ( array $input ) use ( &$n ) { return array( 'id' => 'toolu_' . ( ++$n ), 'name' => 'digitalisimo-ia-users', 'input' => $input ); };
$say    = function ( array $calls, $text = 'Va.' ) { $GLOBALS['script'] = array( array( 'text' => $text, 'calls' => $calls ), 'Listo.' ); };
$sent   = function () { $last = end( $GLOBALS['model_calls'] )['messages']; foreach ( array_reverse( $last ) as $m ) if ( 'tool' === $m['role'] ) return json_decode( $m['content'], true ); return null; };
// Propone por el chat: devuelve [conversación, tarjeta o null, evento de la herramienta].
$propose = function ( array $input, $message = 'hazlo', $conv = 0 ) use ( $say, $call, $events, $route, $req, $of ) {
	$GLOBALS['executed'] = array();
	$say( array( $call( $input ) ) );
	$ev = $events( $route( 'rest_message', $req( array_filter( array( 'message' => $message, 'conversation' => $conv ) ) ) ) );
	return array( $ev[0]['id'] ?? 0, $of( $ev, 'confirm' )[0]['action'] ?? null, $of( $ev, 'tool' )[0]['message'] ?? array() );
};
$approve = function ( $conv, $card, $explicit = false ) use ( $events, $route, $req, $of ) {
	$GLOBALS['script'] = array( 'Listo.' );
	$r = $route( 'rest_confirm', $req( array( 'conversation' => $conv, 'action' => $card['id'] ?? '', 'decision' => 'approve', 'explicit' => $explicit ) ) );
	return $r instanceof WP_REST_Response ? ( $of( $events( $r ), 'tool' )[0]['message'] ?? array() ) : $r;
};
// Lo que la tarjeta no puede decir: IDs, nombres internos ni palabras en inglés.
$plain  = function ( $text ) { return ! preg_match( '/\b(ID|user_id|administrator|subscriber|editor_role|role|reassign|undo|password|login)\b/i', (string) $text ); };
$ability = function () { return wp_get_ability( 'digitalisimo-ia/users' ); };

/* ---------------- U1: se ofrece; destructiva entera; buscar sin tarjeta; MCP ---------------- */
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
check( isset( $catalog['digitalisimo-ia/users'] ) && isset( Digitalisimo_AI_Assistant_Tools::offered( $catalog )['digitalisimo-ia/users'] ), 'U1: la herramienta de usuarios está en el catálogo y se le ofrece al modelo' );
$meta = $ability() ? $ability()->get_meta() : array();
check( true === ( $meta['annotations']['destructive'] ?? null ) && false === ( $meta['annotations']['readonly'] ?? null ), 'U1: anotada como destructiva entera' );
$entry = $catalog['digitalisimo-ia/users'] ?? array( 'name' => '', 'annotations' => array(), 'schema' => array() );
check( 'read' === Digitalisimo_AI_Assistant_Tools::kind( $entry, array( 'action' => 'search' ) ) && 'destructive' === Digitalisimo_AI_Assistant_Tools::kind( $entry, array( 'action' => 'set_role' ) ) && 'destructive' === Digitalisimo_AI_Assistant_Tools::kind( $entry, array( 'action' => 'inventada' ) ), 'U1: buscar es lectura; cambiar (y lo desconocido) pasa por la tarjeta' );
check( in_array( 'digitalisimo-ia/users', Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'U1: el servidor MCP del sitio la ofrece' );
$desc = (string) ( $ability() ? $ability()->get_description() : '' );
check( false !== stripos( $desc, 'contraseña' ) && false !== strpos( $desc, 'último administrador' ), 'U1: la descripción guía al modelo (contraseñas fuera del chat, último administrador)' );
list( $c0, $card, $tool ) = $propose( array( 'action' => 'search', 'user' => 'Juan' ), '¿quiénes son los Juan?' );
check( null === $card && 'ok' === ( $sent()['estado'] ?? '' ) && 2 === count( $sent()['datos']['usuarios'] ?? array() ), 'U1: buscar corre sin tarjeta: ' . json_encode( $sent(), JSON_UNESCAPED_UNICODE ) );

/* ---------------- U2: correos sólo con list_users ---------------- */
$found = $ability()->execute( array( 'action' => 'search', 'user' => 'juan@correo.test' ) );
check( 'Juan Pérez' === ( $found['usuarios'][0]['nombre'] ?? '' ) && 'j***@correo.test' === ( $found['usuarios'][0]['correo'] ?? '' ) && false === strpos( json_encode( $found ), 'juan@correo.test' ), 'U2: quien tiene list_users encuentra por correo y lo ve tapado: ' . json_encode( $found, JSON_UNESCAPED_UNICODE ) );
$no = Digitalisimo_AI_Users::plan( array( 'action' => 'create', 'name' => 'Nueva', 'email' => 'j***@correo.test', 'role' => 'editor' ) );
check( is_wp_error( $no ) && false !== strpos( $no->get_error_message(), 'está tapado' ), 'U2: con un correo tapado no se crea ninguna cuenta: ' . ( is_wp_error( $no ) ? $no->get_error_message() : json_encode( $no ) ) );
check( 'j***@correo.test' === Digitalisimo_AI_Users::masked_email( 'juan@correo.test' ) && 'Soy j***@correo.test.' === Digitalisimo_AI_Users::hide_emails( 'Soy juan@correo.test.' ) && 'á***@correo.test' === Digitalisimo_AI_Users::masked_email( 'ángel@correo.test' ) && '' === Digitalisimo_AI_Users::masked_email( '' ), 'U2: cómo queda un correo tapado' );
$GLOBALS['user'] = 2; // Eli: cambia roles, no lista usuarios.
$found = $ability()->execute( array( 'action' => 'search', 'user' => 'Juan' ) );
check( 2 === count( $found['usuarios'] ?? array() ) && false === strpos( json_encode( $found ), '@' ), 'U2: sin list_users encuentra por nombre pero no ve correos: ' . json_encode( $found, JSON_UNESCAPED_UNICODE ) );
$found = $ability()->execute( array( 'action' => 'search', 'user' => 'juan@correo.test' ) );
check( array() === ( $found['usuarios'] ?? null ), 'U2: ni confirma correos: ' . json_encode( $found, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['user'] = 3;
check( ! $ability()->check_permissions( array( 'action' => 'search' ) ), 'U2: un suscriptor no puede ni buscar' );
$GLOBALS['user'] = 1;

/* ---------------- U3: crear, con el correo de bienvenida y sin contraseña en el chat ---------------- */
list( $cid, $card, $tool ) = $propose( array( 'action' => 'create', 'name' => 'Marta López', 'email' => 'marta@correo.test', 'role' => 'editor' ), 'agrega a Marta López, marta@correo.test, como editora' );
$text = (string) ( $card['text'] ?? '' );
check( $card && 'destructive' === $card['kind'] && 'digitalisimo-ia/users' === $card['ability'], 'U3: crear va a la tarjeta: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
check( 0 === strpos( $text, 'Voy a agregar a Marta López (marta@correo.test) a tu sitio como editor.' ) && false !== strpos( $text, 'correo para que elija su propia contraseña' ), 'U3: la tarjeta lo dice en llano: ' . $text );
check( $plain( $text ) && ! preg_match( '/\d/', $text ) && true === $card['undo'] && false === $card['ack'], 'U3: sin números ni palabras técnicas, se puede deshacer y sin casilla: ' . $text );
check( empty( $GLOBALS['inserted_users'] ) && empty( $GLOBALS['mails'] ), 'U3: antes de «Sí» no se crea nada ni sale ningún correo' );
$res = $approve( $cid, $card );
check( 'ok' === ( $res['status'] ?? '' ), 'U3: al confirmar se crea: ' . json_encode( $res, JSON_UNESCAPED_UNICODE ) );
$new = end( $GLOBALS['inserted_users'] );
check( 'marta' === $new['user_login'] && 'editor' === $new['role'] && strlen( $new['user_pass'] ) >= 20, 'U3: con usuario sacado del correo, su rol y una contraseña al azar larga' );
check( array( 'welcome', username_exists( 'marta' ), 'user' ) === end( $GLOBALS['mails'] ), 'U3: WordPress le manda el correo de bienvenida para elegir su contraseña' );
$trail = json_encode( array( $GLOBALS['model_calls'], get_option( Digitalisimo_AI_Assistant_Tools::LOG ), $GLOBALS['options'] ), JSON_UNESCAPED_UNICODE );
check( false === strpos( $trail, $new['user_pass'] ), 'U3: la contraseña no llega al modelo, ni a la bitácora, ni a ninguna opción' );
$change = (string) ( $sent()['datos']['change_id'] ?? '' );
list( $c2, $card ) = $propose( array( 'action' => 'undo', 'change_id' => $change ), 'mejor quítala', $cid );
check( $card && false !== strpos( (string) $card['text'], 'Voy a quitar de tu sitio a Marta López' ) && true === $card['ack'] && false !== strpos( (string) $card['final'], 'no se puede deshacer' ), 'U3: deshacer la creación pide confirmación con casilla (quitarla no tiene vuelta atrás): ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$approve( $cid, $card, true );
check( ! username_exists( 'marta' ), 'U3: al confirmar, quien se creó ya no está' );
list( , $card, $tool ) = $propose( array( 'action' => 'create', 'name' => 'Otra Ana', 'email' => 'ana@sitio.test', 'role' => 'autor' ), 'agrega a ana@sitio.test' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'Ya hay alguien con ese correo' ), 'U3: un correo que ya existe no se duplica: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );

list( , $card, $tool ) = $propose( array( 'action' => 'undo' ), 'deshaz lo último' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'change_id' ), 'U3: deshacer siempre pide cuál cambio (si no, se resolvería al confirmar y podría ser otro): ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['users'][11] = array( 'name' => 'Rita Altas', 'login' => 'rita', 'email' => 'rita@sitio.test', 'caps' => array( 'read', 'edit_posts', 'create_users' ), 'roles' => array( 1 => array( 'editor' ) ) );
$GLOBALS['user'] = 11; // Sólo create_users: como el núcleo, sólo con el rol de fábrica.
list( , $card, $tool ) = $propose( array( 'action' => 'create', 'name' => 'Intruso', 'email' => 'intruso@correo.test', 'role' => 'editor' ), 'agrega a Intruso como editor' );
check( null === $card && 'permiso' === ( $sent()['motivo'] ?? '' ) && ! username_exists( 'intruso' ), 'U3: sin promote_users no se elige otro rol al crear: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
list( , $card ) = $propose( array( 'action' => 'create', 'name' => 'Intruso', 'email' => 'intruso@correo.test' ), 'agrega a Intruso' );
check( $card && false !== strpos( (string) $card['text'], 'como suscriptor' ), 'U3: con el rol de fábrica, sí' );
$GLOBALS['user'] = 1;
unset( $GLOBALS['users'][11] );

/* ---------------- U4: administrador con aviso fuerte y casilla ---------------- */
list( $cid, $card ) = $propose( array( 'action' => 'create', 'name' => 'Pepe Socio', 'email' => 'pepe@correo.test', 'role' => 'administrador' ), 'agrega a Pepe como administrador' );
check( $card && true === $card['ack'] && false !== strpos( (string) $card['final'], 'puede hacer TODO' ) && '' !== (string) $card['ack_label'], 'U4: dar administrador lleva aviso fuerte y casilla: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$res = $approve( $cid, $card, false );
check( is_wp_error( $res ) && ! username_exists( 'pepe' ), 'U4: sin marcar la casilla el servidor no lo hace' );
$res = $approve( $cid, $card, true );
check( 'ok' === ( $res['status'] ?? '' ) && 'administrator' === ( end( $GLOBALS['inserted_users'] )['role'] ?? '' ), 'U4: con la casilla, sí' );
$pepe = username_exists( 'pepe' );
list( , $card ) = $propose( array( 'action' => 'set_role', 'user' => 'jperez2', 'role' => 'Jefe de personal' ), 'jperez2 jefe de personal' );
check( $card && true === $card['ack'] && false !== strpos( (string) $card['final'], 'datos de otras personas' ), 'U4: un rol propio con poder sobre personas también lleva aviso y casilla (por sus capacidades, no por su nombre): ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
list( $cid, $card ) = $propose( array( 'action' => 'set_role', 'user' => 'Pepe Socio', 'role' => 'editor' ), 'Pepe editor' );
check( $card && false === $card['ack'], 'U4: bajar de administrador a editor no pide casilla' );
$approve( $cid, $card );
$change = (string) ( $sent()['datos']['change_id'] ?? '' );
list( , $card ) = $propose( array( 'action' => 'undo', 'change_id' => $change ), 'regrésalo a admin', $cid );
check( $card && true === $card['ack'] && false !== strpos( (string) $card['final'], 'puede hacer TODO' ), 'U4: deshacer que devuelve el rol de administrador también lleva aviso fuerte y casilla: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$approve( $cid, $card, true );
check( array( 'administrator' ) === $GLOBALS['users'][ $pepe ]['roles'][1], 'U4: con la casilla, vuelve a administrador' );
$GLOBALS['user'] = 2; // Eli puede cambiar roles pero no dar administrador.
list( , $card, $tool ) = $propose( array( 'action' => 'set_role', 'user' => 'Rosa Redacción', 'role' => 'administrador' ), 'haz admin a Rosa' );
check( null === $card && 'denied' === ( $tool['status'] ?? '' ) && 'permiso' === ( $sent()['motivo'] ?? '' ), 'U4: quien no puede dar administrador no tiene tarjeta: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['user'] = 3;
check( ! $ability()->check_permissions( array( 'action' => 'set_role', 'user' => 'Rosa Redacción', 'role' => 'editor' ) ), 'U4: sin promote_users no hay cambio de rol' );
$GLOBALS['user'] = 1;

/* ---------------- U5: cambiar el rol y deshacerlo ---------------- */
list( $cid, $card ) = $propose( array( 'action' => 'set_role', 'user' => 'jperez2', 'role' => 'colaborador' ), 'pon a jperez2 de colaborador' );
check( $card && 'Voy a cambiar el rol de Juan Pérez (su usuario es jperez2 y su correo, juan2@correo.test): ahora es suscriptor y pasará a ser colaborador.' === $card['text'] && true === $card['undo'] && false === $card['ack'], 'U5: la tarjeta del cambio de rol: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$approve( $cid, $card );
check( array( 'contributor' ) === $GLOBALS['users'][5]['roles'][1], 'U5: el rol cambió' );
$change = (string) ( $sent()['datos']['change_id'] ?? '' );
list( , $card ) = $propose( array( 'action' => 'undo', 'change_id' => $change ), 'regrésalo', $cid );
check( $card && false !== strpos( (string) $card['text'], 'a su rol de antes: suscriptor' ), 'U5: deshacer lo dice en llano: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$approve( $cid, $card );
check( array( 'subscriber' ) === $GLOBALS['users'][5]['roles'][1], 'U5: regresó a suscriptor' );
list( $cid, $card ) = $propose( array( 'action' => 'set_role', 'user' => 'jperez2', 'role' => 'autor' ), 'ahora autor' );
$approve( $cid, $card );
$change = (string) ( $sent()['datos']['change_id'] ?? '' );
$GLOBALS['users'][5]['roles'][1] = array( 'editor' ); // Alguien lo cambió a mano.
list( , $card, $tool ) = $propose( array( 'action' => 'undo', 'change_id' => $change ), 'deshaz' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'alguien cambió' ) && array( 'editor' ) === $GLOBALS['users'][5]['roles'][1], 'U5: si alguien lo cambió después, no se pisa: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
list( , $card, $tool ) = $propose( array( 'action' => 'set_role', 'user' => 'Juan Pérez', 'role' => 'editor' ), 'Juan editor' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'jperez2' ) && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'cuál' ), 'U5: un nombre con dos personas pregunta cuál: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );

/* ---------------- U6: el último administrador y el usuario actual ---------------- */
// Pepe también es administrador: se le quita a él primero para dejar a Ana como la única.
$GLOBALS['users'][ $pepe ]['roles'][1] = array( 'subscriber' );
list( , $card, $tool ) = $propose( array( 'action' => 'set_role', 'user' => 'Ana Admin', 'role' => 'editor' ), 'Ana editora' );
check( null === $card && array( 'administrator' ) === $GLOBALS['users'][1]['roles'][1], 'U6: no se cambia el rol del usuario actual: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
list( , $card, $tool ) = $propose( array( 'action' => 'remove', 'user' => 'Ana Admin', 'reassign_to' => 'Rosa Redacción' ), 'quítame' );
check( null === $card && isset( $GLOBALS['users'][1] ), 'U6: no se quita al usuario actual: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['users'][7] = array( 'name' => 'Otra Jefa', 'login' => 'jefa', 'email' => 'jefa@sitio.test', 'caps' => $admin_caps, 'can_admin' => true, 'roles' => array( 1 => array( 'editor' ) ) );
$GLOBALS['user'] = 7; // Otra persona con permisos, pero Ana es la única administradora.
list( , $card, $tool ) = $propose( array( 'action' => 'set_role', 'user' => 'Ana Admin', 'role' => 'editor' ), 'Ana editora' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'único administrador' ), 'U6: al último administrador no se le quita el rol: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
list( , $card, $tool ) = $propose( array( 'action' => 'remove', 'user' => 'Ana Admin', 'reassign_to' => 'Rosa Redacción' ), 'quita a Ana' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'único administrador' ) && isset( $GLOBALS['users'][1] ), 'U6: ni se quita al último administrador: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['user'] = 1;
unset( $GLOBALS['users'][7] );

/* ---------------- U7: quitar, con su contenido a otra persona ---------------- */
list( , $card, $tool ) = $propose( array( 'action' => 'remove', 'user' => 'Rosa Redacción' ), 'quita a Rosa' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'a quién se lo paso' ), 'U7: con contenido, pide a quién pasa antes de la tarjeta: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
list( $cid, $card ) = $propose( array( 'action' => 'remove', 'user' => 'Rosa Redacción', 'reassign_to' => 'Ana Admin' ), 'pásaselas a Ana' );
$text = (string) ( $card['text'] ?? '' );
check( $card && 'Voy a quitar a Rosa Redacción (su usuario es rosa y su correo, rosa@sitio.test) de tu sitio. Sus 3 publicaciones pasan a Ana Admin (su usuario es ana y su correo, ana@sitio.test).' === $text, 'U7: la tarjeta dice cuántas publicaciones pasan a quién: ' . $text );
check( true === $card['ack'] && false !== strpos( (string) $card['final'], 'no se puede deshacer' ) && false === $card['undo'], 'U7: dice que no se deshace y pide la casilla' );
check( isset( $GLOBALS['users'][6] ), 'U7: antes de «Sí» sigue ahí' );
$res = $approve( $cid, $card, true );
check( 'ok' === ( $res['status'] ?? '' ) && ! isset( $GLOBALS['users'][6] ) && array( 6, 1, 'all' ) === end( $GLOBALS['deleted_users'] ), 'U7: al confirmar se quita y su contenido pasa a Ana: ' . json_encode( $res, JSON_UNESCAPED_UNICODE ) );
$authors = array_map( function ( $p ) { return (int) $p->post_author; }, $GLOBALS['posts'] );
check( ! in_array( 6, $authors, true ), 'U7: ya no hay nada a nombre de quien se quitó' );
$GLOBALS['user'] = 2; // Eli no puede quitar personas.
check( ! $ability()->check_permissions( array( 'action' => 'remove', 'user' => 'Sus Suscrita' ) ) || is_wp_error( $ability()->check_permissions( array( 'action' => 'remove', 'user' => 'Sus Suscrita' ) ) ), 'U7: sin delete_users no se quita a nadie' );
$GLOBALS['user'] = 1;
// Crear no se deshace si ya tiene contenido.
list( $cid, $card ) = $propose( array( 'action' => 'create', 'name' => 'Luis Nuevo', 'email' => 'luis@correo.test', 'role' => 'autor' ), 'agrega a Luis' );
$approve( $cid, $card );
$change = (string) ( $sent()['datos']['change_id'] ?? '' );
$luis = username_exists( 'luis' );
$GLOBALS['users'][ $luis ]['roles'][1] = array( 'editor' ); // Alguien le cambió el rol a mano.
list( , $card, $tool ) = $propose( array( 'action' => 'undo', 'change_id' => $change ), 'deshaz' );
check( null === $card && username_exists( 'luis' ) && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'cambió el rol' ), 'U7: crear no se deshace si alguien le cambió el rol después: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['users'][ $luis ]['roles'][1] = array( 'author' );
wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Borrador de Luis', 'post_author' => username_exists( 'luis' ) ) );
list( , $card, $tool ) = $propose( array( 'action' => 'undo', 'change_id' => $change ), 'deshaz' );
check( null === $card && username_exists( 'luis' ) && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'ya tiene contenido' ), 'U7: crear no se deshace si ya tiene contenido: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );

/* ---------------- U8: restablecer la contraseña ---------------- */
list( $cid, $card ) = $propose( array( 'action' => 'reset_password', 'user' => 'Sus Suscrita' ), 'Sus olvidó su contraseña' );
check( $card && 0 === strpos( (string) $card['text'], 'Voy a mandarle a Sus Suscrita (su usuario es sus y su correo, sus@sitio.test) un correo para que elija una contraseña nueva.' ) && false === $card['ack'] && false === $card['undo'], 'U8: la tarjeta en llano: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$approve( $cid, $card );
check( array( 'reset', 'sus' ) === end( $GLOBALS['mails'] ), 'U8: sólo manda el correo de WordPress' );
check( false === stripos( json_encode( $sent() ), 'pass' ), 'U8: no vuelve ninguna contraseña' );
$GLOBALS['user'] = 3;
check( true !== $ability()->check_permissions( array( 'action' => 'reset_password', 'user' => 'Juan Pérez' ) ), 'U8: sin edit_user no se manda' );
$GLOBALS['user'] = 1;

/* ---------------- U9: multisitio ---------------- */
$GLOBALS['multisite'] = true;
$GLOBALS['options']['digitalisimo_ai_options']['inherit_network'] = 0; // Las claves de IA, las de este sitio.
// En una red, quien administra el sitio quita del sitio (remove_users), no borra de la red.
$GLOBALS['users'][8] = array( 'name' => 'Beto Red', 'login' => 'beto', 'email' => 'beto@correo.test', 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'author' ), 2 => array( 'author' ) ) );
list( $cid, $card ) = $propose( array( 'action' => 'remove', 'user' => 'Beto Red' ), 'quita a Beto' );
check( $card && 'Voy a quitar a Beto Red (su usuario es beto y su correo, beto@correo.test) de tu sitio. No tiene entradas, páginas ni productos a su nombre.' === $card['text'], 'U9: en una red la tarjeta dice «de tu sitio»: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$approve( $cid, $card, true );
check( isset( $GLOBALS['users'][8]['roles'][2] ) && ! isset( $GLOBALS['users'][8]['roles'][1] ) && array( 8, 1, 'site' ) === end( $GLOBALS['deleted_users'] ), 'U9: sólo se quitó de este sitio (pasando a quien chatea lo que no se ve en el recuento); su cuenta y su otro sitio siguen' );
list( , $card, $tool ) = $propose( array( 'action' => 'remove', 'user' => 'jperez', 'from_network' => true, 'reassign_to' => 'Ana Admin' ), 'bórralo de la red' );
check( null === $card && 'permiso' === ( $sent()['motivo'] ?? '' ), 'U9: borrar de la red no es para quien no administra la red: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['users'][1]['super'] = true;
$GLOBALS['users'][9] = array( 'name' => 'Caro Dos', 'login' => 'caro', 'email' => 'caro@correo.test', 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'subscriber' ), 3 => array( 'subscriber' ) ) );
list( , $card, $tool ) = $propose( array( 'action' => 'remove', 'user' => 'Caro Dos', 'from_network' => true ), 'bórrala de la red' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'otros sitios' ), 'U9: nunca borra de la red a quien tiene otros sitios: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['users'][10] = array( 'name' => 'Dani Uno', 'login' => 'dani', 'email' => 'dani@correo.test', 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'subscriber' ) ) );
list( $cid, $card ) = $propose( array( 'action' => 'remove', 'user' => 'Dani Uno', 'from_network' => true ), 'bórrala de la red' );
check( $card && false !== strpos( (string) $card['text'], 'borrar su cuenta de toda la red' ) && true === $card['ack'] && false !== strpos( (string) $card['final'], 'ningún sitio de la red' ), 'U9: un superadministrador sí, con aviso fuerte: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$approve( $cid, $card, true );
check( ! isset( $GLOBALS['users'][10] ) && array( 10, null, 'network' ) === end( $GLOBALS['deleted_users'] ), 'U9: y se borra de la red' );
unset( $GLOBALS['users'][1]['super'] );
// Un correo con cuenta en otro sitio de la red: quien no administra la red no la suma sin su aceptación (ni sabe de quién es).
list( , $card, $tool ) = $propose( array( 'action' => 'create', 'name' => 'Beto', 'email' => 'beto@correo.test', 'role' => 'editor' ), 'agrega a beto@correo.test' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'aceptar una invitación' ) && false === strpos( (string) ( $tool['detail'] ?? '' ), 'Beto Red' ), 'U9: sin administrar la red no se agrega una cuenta ajena ni se revela de quién es: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
list( , $card, $tool ) = $propose( array( 'action' => 'create', 'name' => 'Vale', 'email' => 'vale@vetado.test', 'role' => 'autor' ), 'agrega a vale@vetado.test' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'no está permitido' ), 'U9: se respetan las reglas de registro de la red: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
// Quien administra la red sí le da acceso a éste, sin cuenta nueva ni contraseña.
$GLOBALS['users'][1]['super'] = true;
$before = count( $GLOBALS['inserted_users'] );
list( $cid, $card ) = $propose( array( 'action' => 'create', 'name' => 'Beto', 'email' => 'beto@correo.test', 'role' => 'editor' ), 'agrega a beto@correo.test' );
check( $card && false !== strpos( (string) $card['text'], 'Ya tiene cuenta en otro sitio de tu red' ), 'U9: con cuenta en la red, la tarjeta lo dice: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$approve( $cid, $card );
check( array( 'editor' ) === ( $GLOBALS['users'][8]['roles'][1] ?? null ) && count( $GLOBALS['inserted_users'] ) === $before, 'U9: se le dio acceso con su rol, sin crear otra cuenta' );
unset( $GLOBALS['users'][1]['super'] );
// Una persona nueva en la red: cuenta de la red, acceso al sitio y correo de bienvenida.
list( $cid, $card ) = $propose( array( 'action' => 'create', 'name' => 'Eva Nueva', 'email' => 'eva@correo.test', 'role' => 'autor' ), 'agrega a Eva' );
$approve( $cid, $card );
$eva = username_exists( 'eva' );
check( $eva && array( 'author' ) === ( $GLOBALS['users'][ $eva ]['roles'][1] ?? null ) && 'Eva Nueva' === $GLOBALS['users'][ $eva ]['name'] && array( 'welcome', $eva, 'user' ) === end( $GLOBALS['mails'] ), 'U9: en la red se crea la cuenta, entra al sitio con su rol y le llega el correo' );
$GLOBALS['multisite'] = false;

/* ---------------- U10: dos personas cuyo nombre visible y usuario son su correo ---------------- */
$GLOBALS['users'][1]['caps'] = array_values( array_unique( array_merge( $GLOBALS['users'][1]['caps'], array( 'list_users', 'promote_users', 'remove_users', 'delete_users' ) ) ) );
$twins = array( 41 => 'jose.ruiz@correo.test', 42 => 'juana.perez@correo.test' );
foreach ( $twins as $id => $mail ) $GLOBALS['users'][ $id ] = array( 'name' => $mail, 'login' => $mail, 'email' => $mail, 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'subscriber' ) ) );
foreach ( array( 'dar un rol' => array( 'action' => 'set_role', 'role' => 'editor' ), 'quitarla' => array( 'action' => 'remove' ), 'mandarle el correo de su contraseña' => array( 'action' => 'reset_password' ) ) as $what => $input ) {
	$seen = array();
	foreach ( $twins as $id => $mail ) {
		$GLOBALS['model_calls'] = array();
		list( $cid, $card ) = $propose( $input + array( 'user' => $mail ), 'hazlo con ' . $mail );
		$seen[ $id ] = (string) ( $card['text'] ?? '' );
		check( $card && 2 === substr_count( str_replace( 'su usuario es ' . $mail . ' y su correo, ' . $mail, 'X X', $seen[ $id ] ), 'X' ) && false === strpos( $seen[ $id ], '***' ), 'U10: al ' . $what . ', la tarjeta de la persona lleva nombre, usuario y correo completos: ' . $seen[ $id ] );
		// Lo que vuelve al modelo de esa misma tarjeta: sin el correo, pero diciendo cuál de las dos es.
		$conv = (string) json_encode( get_post_meta( $cid ) ?: ( $GLOBALS['meta'][ $cid ] ?? array() ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$say  = preg_match( '/"say":"([^"]+)"/', stripslashes( $conv ), $m ) ? $m[1] : '';
		check( '' !== $say && false === strpos( $say, $mail ) && false !== strpos( $say, 'cuenta ' . $id ), 'U10: y la frase que vuelve al modelo, el número de cuenta y el correo tapado: ' . $say );
	}
	check( $seen[41] !== $seen[42], 'U10: ' . $what . ': dos personas distintas, dos tarjetas distintas' );
}
list( $cid, $card ) = $propose( array( 'action' => 'set_role', 'role' => 'editor', 'user' => 'cuenta 42' ), 'a la 42' );
check( $card && false !== strpos( $card['text'], $twins[42] ), 'U10: «cuenta 42», como la nombra el modelo, encuentra a esa persona' );
$approve( $cid, $card, ! empty( $card['ack'] ) );
check( array( 'editor' ) === $GLOBALS['users'][42]['roles'][1] && array( 'subscriber' ) === $GLOBALS['users'][41]['roles'][1] && false === strpos( json_encode( $sent(), JSON_UNESCAPED_SLASHES ), $twins[42] ), 'U10: cambia sólo a ella y el resultado va sin su correo: ' . json_encode( $sent(), JSON_UNESCAPED_UNICODE ) );
list( , $card ) = $propose( array( 'action' => 'undo', 'change_id' => (string) ( $sent()['datos']['change_id'] ?? '' ) ), 'regrésalo', $cid );
check( $card && false !== strpos( $card['text'], $twins[42] ), 'U10: deshacer también dice de quién se trata: ' . ( $card['text'] ?? '' ) );
$out = $ability()->execute( array( 'action' => 'search', 'user' => '' ) );
check( is_array( $out ) && false === strpos( json_encode( $out, JSON_UNESCAPED_SLASHES ), 'juana.perez@' ) && false !== strpos( json_encode( $out ), '"cuenta 42"' ), 'U10: la lista no lleva el correo aunque sea su usuario' );
$GLOBALS['users'][41]['name'] = 'Cuenta 977';
list( , $card ) = $propose( array( 'action' => 'set_role', 'role' => 'editor', 'user' => '@cuenta 977' ), 'a la 977' );
check( ! $card && false !== strpos( json_encode( $sent(), JSON_UNESCAPED_UNICODE ), 'número 977' ), 'U10: con @ y sin nadie con ese número, no se toma a quien se llama así: ' . json_encode( array( $card, $sent() ), JSON_UNESCAPED_UNICODE ) );
unset( $GLOBALS['users'][41], $GLOBALS['users'][42] );
// Con el usuario igual a lo que va antes de la arroba, el dominio completaría el correo.
$who = (object) array( 'ID' => 7, 'user_login' => 'marta.gil', 'user_nicename' => 'marta-gil', 'display_name' => 'Marta', 'user_email' => 'marta.gil@correo.test' );
check( 'm***@***' === Digitalisimo_AI_Users::masked_email( 'marta.gil@correo.test', $who ) && 'm***@correo.test' === Digitalisimo_AI_Users::masked_email( 'martita@correo.test', $who ), 'U10: el usuario que ya dice el correo tapa también el dominio' );
foreach ( array( 'j***@correo.example', 'J***@Correo.Example', 'j***@xn--nio-8ma.example', 'j***@niño.example', 'j***@localhost', 'ana <j***@correo.example>', '***@correo.example', 'j***@***', 'bien@correo.example, j***@correo.example', 'mailto:j***@correo.example' ) as $v ) check( true === Digitalisimo_AI_Users::is_masked( $v ), 'U10: es un correo tapado: ' . $v );
foreach ( array( 'juan@correo.example', 'juan@niño.example', '/* aviso: a***@b.com */ body{color:red}', 'a***@b.com{color:red}', 'Escríbenos a a***@b.com cuando quieras', '*', '@media print', '***', '', 'j**@correo.example', 'Clave*2026@mx', '*@empresa.com', '**@marca**', 'a[href*="@"]', 'ventas@*.example' ) as $v ) check( false === Digitalisimo_AI_Users::is_masked( $v ), 'U10: no es un correo tapado: ' . $v );
// Y en el chat, tampoco por una herramienta de otro plugin (la tienda, el constructor).
$stop = Digitalisimo_AI_Assistant_Tools::precheck( array( 'name' => 'digitalisimo-woo/customers' ), array( 'action' => 'update', 'customer_id' => 5, 'data' => array( 'email' => 'j***@correo.example' ) ) );
check( is_array( $stop ) && true === ( $stop['not_applied'] ?? null ) && false !== strpos( $stop['error'], 'está tapado' ) && null === Digitalisimo_AI_Assistant_Tools::precheck( array( 'name' => 'digitalisimo-woo/customers' ), array( 'action' => 'update', 'data' => array( 'email' => 'juan@correo.example' ) ) ), 'U10: en el chat, una herramienta de otro plugin tampoco recibe un correo tapado: ' . json_encode( $stop, JSON_UNESCAPED_UNICODE ) );
foreach ( array( array( 'password' => 'j***@casa' ), array( 'data' => array( 'email_restrictions' => array( '*@empresa.com' ) ) ), array( 'settings' => array( 'title' => '**@marca**' ) ), array( 'password' => 'Clave*2026@mx' ) ) as $v ) check( false === Digitalisimo_AI_Users::has_masked( $v ) && null === Digitalisimo_AI_Assistant_Tools::precheck( array( 'name' => 'digitalisimo-woo/coupons' ), $v ), 'U10: un dato legítimo con asteriscos pasa: ' . json_encode( $v, JSON_UNESCAPED_UNICODE ) );
check( true === Digitalisimo_AI_Users::has_masked( array( 'a' => array( 'to' => 'x@y.test, j***@y.test' ) ) ), 'U10: y un correo tapado en una lista se sigue rechazando' );

echo "OK ia-assistant-usuarios: {$checks} comprobaciones\n";
