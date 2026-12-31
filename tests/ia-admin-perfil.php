<?php
/**
 * IA Tools · el Asistente cambia el perfil de una persona y sus contraseñas de aplicación
 * (`digitalisimo-ia/admin-profile`; mandato del dueño del 2026-12-27, D-0072). Sin WordPress y con el modelo simulado:
 *   P1  va en el grupo a pedido «ajustes», el MCP del sitio la ofrece, descripción corta, y la pantalla que muestra
 *       una contraseña nueva queda enganchada;
 *   P2  get y options sólo leen: el perfil y las contraseñas de aplicación (nombre y fechas), sin su valor, su huella,
 *       su identificador ni la dirección IP;
 *   P3  un cambio sencillo: tarjeta derivada de la diferencia, nada antes de «Sí», deshacer deja todo idéntico;
 *   P4  un valor igual al de hoy no cambia nada y no sale en la tarjeta;
 *   P5  claves y valores desconocidos se rechazan diciendo lo válido; una contraseña nunca pasa;
 *   P6  el nombre a mostrar sólo admite las combinaciones de la pantalla, con los datos que quedarían;
 *   P7  el correo propio queda pendiente con el mensaje de confirmación de WordPress; deshacer lo cancela;
 *   P8  el correo de otra persona pide casilla: SIN marcarla no pasa nada; el correo ya usado se niega;
 *   P9  permisos: nadie cambia a quien no puede editar, cada quien sí su perfil; buscar por nombre, usuario o correo;
 *   P10 crear una contraseña de aplicación: casilla siempre; su valor no llega al modelo, al registro ni a la bitácora;
 *   P11 la pantalla la muestra una sola vez, sólo a quien la pidió y sólo por POST con nonce;
 *   P12 deshacer una contraseña creada la revoca;
 *   P13 revocar una o todas: casilla, sin deshacer; la que conecta a este programa se avisa;
 *   P14 por el MCP externo, lo delicado va en dos pasos;
 *   P15 la tarjeta va sellada: si algo cambió entre mostrarla y confirmarla, no se escribe;
 *   P16 lo que falla después de escribir es 500 y regresa lo hecho.
 * Falla con el código de 1019e04f (la herramienta no existe). Uso: php tests/ia-admin-perfil.php
 */
$admin = array( 'settings', 'profile' );
require __DIR__ . '/ia-assistant-agent/admin.php';

/* ---------------- Usuarios, permisos y perfil mínimos ---------------- */
$GLOBALS['wp_version'] = '7.2';
$GLOBALS['blog']       = 1;
$GLOBALS['languages']  = array( 'es_MX', 'fr_FR' );
$GLOBALS['mails']      = array();
$person = function ( $login, $email, $first, $last, array $roles = array( 1 => array( 'subscriber' ) ) ) {
	return array( 'login' => $login, 'email' => $email, 'url' => '', 'roles' => $roles, 'apps' => array(), 'meta' => array( 'first_name' => $first, 'last_name' => $last, 'nickname' => $login, 'description' => '', 'locale' => '', 'rich_editing' => 'true', 'syntax_highlighting' => 'true', 'comment_shortcuts' => 'false', 'show_admin_bar_front' => 'true' ) );
};
$GLOBALS['users'][1] += $person( 'ana', 'ana@ejemplo.test', 'Ana', 'Admin', array( 1 => array( 'administrator' ) ) );
$GLOBALS['users'][2] += $person( 'eli', 'eli@ejemplo.test', 'Eli', 'Editora', array( 1 => array( 'editor' ) ) );
$GLOBALS['users'][3] += $person( 'sus', 'sus@ejemplo.test', 'Sus', 'Suscrita' );
$GLOBALS['users'][4]  = array( 'name' => 'Luis Pérez', 'caps' => array( 'read' ) ) + $person( 'lperez', 'luis@ejemplo.test', 'Luis', 'Pérez' );
$GLOBALS['users'][5]  = array( 'name' => 'Luis Gómez', 'caps' => array( 'read' ) ) + $person( 'lgomez', 'gomez@ejemplo.test', 'Luis', 'Gómez' );
$GLOBALS['users'][6]  = array( 'name' => 'Fuera Desitio', 'caps' => array( 'read' ) ) + $person( 'fuera', 'fuera@ejemplo.test', 'Fuera', 'Desitio', array( 2 => array( 'editor' ) ) );
$GLOBALS['users'][1]['caps'] = array_merge( $GLOBALS['users'][1]['caps'], array( 'list_users', 'edit_users' ) );

function get_current_blog_id() { return $GLOBALS['blog']; }
function is_user_member_of_blog( $id, $blog ) { return isset( $GLOBALS['users'][ $id ]['roles'][ $blog ] ); }
function get_available_languages() { return $GLOBALS['languages']; }
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $u ) { return htmlspecialchars( (string) $u, ENT_QUOTES ); }
}
function wp_kses( $t, $context ) { return strip_tags( (string) $t, '<a><strong><em>' ); }
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $id => $u ) {
		if ( isset( $u['email'] ) && ( ( 'id' === $field && (int) $value === (int) $id ) || ( 'email' === $field && 0 === strcasecmp( $u['email'], (string) $value ) ) || ( 'login' === $field && $u['login'] === $value ) ) ) {
			return (object) array( 'ID' => (int) $id, 'display_name' => $u['name'], 'user_login' => $u['login'], 'user_nicename' => $u['login'], 'user_email' => $u['email'], 'user_url' => $u['url'], 'roles' => $u['roles'][ get_current_blog_id() ] ?? array() );
		}
	}
	return false;
}
// Como WordPress: sólo los miembros de este sitio; `search` con comodines sobre las columnas pedidas.
function get_users( $args = array() ) {
	$GLOBALS['user_queries'][] = $args;
	$needle = strtolower( trim( (string) ( $args['search'] ?? '' ), '*' ) );
	$out    = array();
	foreach ( array_keys( $GLOBALS['users'] ) as $id ) {
		$user = get_user_by( 'id', $id );
		if ( ! $user || ! is_user_member_of_blog( $id, get_current_blog_id() ) ) continue;
		if ( '' !== $needle ) {
			$hit = false;
			foreach ( (array) ( $args['search_columns'] ?? array( 'user_login' ) ) as $column ) $hit = $hit || false !== strpos( strtolower( (string) $user->$column ), $needle );
			if ( ! $hit ) continue;
		}
		$out[] = $user;
	}
	return array_slice( $out, 0, (int) ( $args['number'] ?? 100 ) );
}
function get_user_meta( $id, $key = '', $single = false ) { $v = $GLOBALS['users'][ $id ]['meta'][ $key ] ?? ''; return $single ? $v : array( $v ); }
function update_user_meta( $id, $key, $value ) { $GLOBALS['users'][ $id ]['meta'][ $key ] = wp_unslash( $value ); return true; }
function delete_user_meta( $id, $key ) { unset( $GLOBALS['users'][ $id ]['meta'][ $key ] ); return true; }
function email_exists( $mail ) { $u = get_user_by( 'email', $mail ); return $u ? $u->ID : false; }
// El permiso de WordPress sobre una persona: cada quien su propia cuenta; la de otra, sólo quien edita usuarios (y en
// una red, quien administra sus usuarios). $GLOBALS['deny_caps']: un sitio que además lo niega con un filtro.
function user_can( $user, $cap, ...$args ) {
	$id   = is_object( $user ) ? (int) $user->ID : (int) $user;
	$caps = $GLOBALS['users'][ $id ]['caps'] ?? array();
	if ( $id < 1 || ! isset( $GLOBALS['users'][ $id ] ) ) return false;
	if ( in_array( $cap, array( 'edit_user', 'create_app_password', 'list_app_passwords', 'read_app_password', 'edit_app_password', 'delete_app_password', 'delete_app_passwords' ), true ) ) {
		if ( ! empty( $GLOBALS['deny_caps'][ $cap ] ) ) return false;
		if ( isset( $args[0] ) && $id === (int) $args[0] ) return true;
		if ( is_multisite() && ! in_array( 'manage_network_users', $caps, true ) ) return false;
		return in_array( 'edit_users', $caps, true );
	}
	return in_array( $cap, $caps, true );
}
// Como el núcleo: junta lo que llega con lo guardado; un correo que ya usa otra cuenta es un error; al cambiar el correo
// avisa a la dirección de antes. $GLOBALS['fail_user_field']: un dato que no llega a guardarse.
function wp_update_user( $data ) {
	$data = wp_unslash( $data );
	$id   = (int) ( $data['ID'] ?? 0 );
	if ( ! isset( $GLOBALS['users'][ $id ] ) ) return new WP_Error( 'invalid_user_id', 'Invalid user ID.' );
	if ( isset( $data['user_pass'] ) ) $GLOBALS['password_writes'][] = $id;
	if ( isset( $data['user_email'] ) && email_exists( $data['user_email'] ) && email_exists( $data['user_email'] ) !== $id ) return new WP_Error( 'existing_user_email', 'Sorry, that email address is already used!' );
	$GLOBALS['user_updates'][] = $data;
	foreach ( $data as $key => $value ) {
		if ( 'ID' === $key || ! empty( $GLOBALS['fail_user_field'][ $key ] ) ) continue;
		if ( 'display_name' === $key ) $GLOBALS['users'][ $id ]['name'] = $value;
		elseif ( 'user_email' === $key ) { if ( $GLOBALS['users'][ $id ]['email'] !== $value ) $GLOBALS['mails'][] = array( 'changed', $GLOBALS['users'][ $id ]['email'] ); $GLOBALS['users'][ $id ]['email'] = $value; }
		elseif ( 'user_url' === $key ) $GLOBALS['users'][ $id ]['url'] = $value;
		else $GLOBALS['users'][ $id ]['meta'][ $key ] = $value;
	}
	return $id;
}
// El pedido de cambio del correo propio, como el núcleo: lee el formulario, sólo para quien tiene la sesión, deja el
// pedido en `_new_email`, «manda» el mensaje y regresa el formulario al correo de hoy. $GLOBALS['confirm_fail']: no lo deja.
function send_confirmation_on_profile_email( $user_id = 0 ) {
	global $errors;
	$current = get_user_by( 'id', get_current_user_id() );
	if ( ! is_object( $errors ) ) $errors = new WP_Error();
	if ( $current->ID !== (int) ( $_POST['user_id'] ?? 0 ) || $current->ID !== (int) $user_id ) return false;
	if ( $current->user_email !== $_POST['email'] ) {
		if ( ! is_email( $_POST['email'] ) || email_exists( $_POST['email'] ) || ! empty( $GLOBALS['confirm_fail'] ) ) { delete_user_meta( $current->ID, '_new_email' ); return; }
		update_user_meta( $current->ID, '_new_email', array( 'hash' => md5( $_POST['email'] . wp_rand() ), 'newemail' => $_POST['email'] ) );
		$GLOBALS['mails'][] = array( 'confirm', $_POST['email'] );
		$_POST['email']     = $current->user_email;
	}
}
function wp_is_application_passwords_available_for_user( $user ) { return empty( $GLOBALS['app_off'] ); }
// Las contraseñas de aplicación como las guarda el núcleo: de cada una, su huella (nunca el valor), cuándo y desde dónde.
class WP_Application_Passwords {
	public static function get_user_application_passwords( $id ) { return array_values( $GLOBALS['users'][ $id ]['apps'] ?? array() ); }
	public static function get_user_application_password( $id, $uuid ) { foreach ( self::get_user_application_passwords( $id ) as $item ) if ( $item['uuid'] === $uuid ) return $item; return null; }
	public static function application_name_exists_for_user( $id, $name ) { foreach ( self::get_user_application_passwords( $id ) as $item ) if ( strtolower( $item['name'] ) === strtolower( $name ) ) return true; return false; }
	public static function create_new_application_password( $id, $args = array() ) {
		if ( empty( $args['name'] ) || ! empty( $GLOBALS['app_create_fail'] ) ) return new WP_Error( 'application_password_empty_name', 'An application name is required to create an application password.' );
		$plain = 'Zq' . substr( bin2hex( random_bytes( 16 ) ), 0, 22 );
		$item  = array( 'uuid' => t_uuid(), 'app_id' => '', 'name' => $args['name'], 'password' => '$generic$' . md5( $plain ), 'created' => $GLOBALS['app_clock'] ?? time(), 'last_used' => null, 'last_ip' => null );
		$GLOBALS['users'][ $id ]['apps'][] = $item;
		$GLOBALS['app_plain'][]            = $plain;
		return array( $plain, $item );
	}
	public static function delete_application_password( $id, $uuid ) {
		foreach ( $GLOBALS['users'][ $id ]['apps'] ?? array() as $i => $item ) {
			if ( $item['uuid'] === $uuid ) {
				if ( ! empty( $GLOBALS['app_delete_fail'][ $item['name'] ] ) ) return new WP_Error( 'db_error', 'Could not delete application password.' );
				unset( $GLOBALS['users'][ $id ]['apps'][ $i ] );
				$GLOBALS['users'][ $id ]['apps'] = array_values( $GLOBALS['users'][ $id ]['apps'] );
				return true;
			}
		}
		return new WP_Error( 'application_password_not_found', 'Could not find an application password with that id.' );
	}
	public static function chunk_password( $raw ) { return trim( chunk_split( $raw, 4, ' ' ) ); }
}
function t_uuid() { $h = bin2hex( random_bytes( 16 ) ); return substr( $h, 0, 8 ) . '-' . substr( $h, 8, 4 ) . '-' . substr( $h, 12, 4 ) . '-' . substr( $h, 16, 4 ) . '-' . substr( $h, 20, 12 ); }
$seed = function ( $id, $name, $created, $used = null, $ip = null ) {
	$item = array( 'uuid' => t_uuid(), 'app_id' => '', 'name' => $name, 'password' => '$generic$' . md5( $name . $created ), 'created' => $created, 'last_used' => $used, 'last_ip' => $ip );
	$GLOBALS['users'][ $id ]['apps'][] = $item;
	return $item;
};
$phone  = $seed( 1, 'Celular', gmmktime( 10, 30, 0, 12, 1, 2026 ), gmmktime( 8, 0, 0, 12, 20, 2026 ), '203.0.113.9' );
$backup = $seed( 1, 'Respaldo', gmmktime( 9, 0, 0, 12, 2, 2026 ) );
$again  = $seed( 1, 'Respaldo', gmmktime( 18, 45, 0, 12, 3, 2026 ) );
$reader = $seed( 2, 'Lector', gmmktime( 12, 0, 0, 11, 15, 2026 ), gmmktime( 7, 0, 0, 12, 26, 2026 ), '198.51.100.20' );

Digitalisimo_AI_Assistant_Ability::init();
Digitalisimo_AI_Assistant_Ability::register();
$T    = 'Digitalisimo_AI_Assistant_Tools';
$P    = 'Digitalisimo_AI_Admin_Profile';
$AB   = 'digitalisimo-ia/admin-profile';
$NAME = 'digitalisimo-ia-admin-profile';
$as   = function ( $id ) { $GLOBALS['user'] = $id; };
$um   = function ( $id, $key ) { return $GLOBALS['users'][ $id ]['meta'][ $key ] ?? null; };
$mail = function ( $id ) { return $GLOBALS['users'][ $id ]['email']; };
$apps = function ( $id ) { return array_column( $GLOBALS['users'][ $id ]['apps'], 'name' ); };
$snap = function () { return serialize( $GLOBALS['users'] ); };
// Todo lo que ve el modelo y todo lo que queda guardado fuera de la cuenta: peticiones al modelo, opciones (registro de
// cambios y bitácora), conversaciones y lo que espera en los transients.
$trail = function ( $more = null ) { return serialize( array( $GLOBALS['model_calls'] ?? array(), $GLOBALS['options'], $GLOBALS['posts'], $GLOBALS['meta'], $GLOBALS['transients'] ?? array(), $more ) ); };
$boxes = function () { return array_values( array_filter( array_keys( $GLOBALS['transients'] ?? array() ), function ( $k ) { return 0 === strpos( $k, 'digitalisimo_ai_apw_' ); } ) ); };
$link  = function ( $url ) { parse_str( (string) parse_url( (string) $url, PHP_URL_QUERY ), $q ); return (string) ( $q['id'] ?? '' ); };

/* ---------------- P1: grupo a pedido, MCP, descripción y pantalla ---------------- */
$catalog = $T::catalog();
check( isset( $catalog[ $AB ] ) && ! isset( $T::offered( $catalog )[ $AB ] ) && isset( $T::offered( $catalog, array( 'ajustes' ) )[ $AB ] ), 'P1: no viaja en cada petición; entra con el grupo «ajustes»' );
check( 'ajustes' === $T::group_of( $AB ) && in_array( $AB, Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'P1: su grupo es «ajustes» y el MCP del sitio la ofrece' );
check( class_exists( $P ) && $T::not_applied( new WP_Error( $P::ERR . 'value', 'x', array( 'status' => 400 ) ) ) && ! $T::not_applied( new WP_Error( $P::ERR . 'apply_failed', 'x', array( 'status' => 500 ) ) ), 'P1: un 4xx suyo es «no se aplicó»; un 500, no' );
$def = wp_get_ability( $AB );
check( $def && ! isset( $def->get_input_schema()['properties']['seal'] ) && strlen( $def->get_description() ) < 1200 && false !== strpos( $def->get_description(), 'nunca pasa por el chat' ), 'P1: descripción corta, sin la huella en el esquema, y dice que la contraseña no pasa por el chat' );
check( ! empty( $GLOBALS['hooks']['admin_post_digitalisimo_ai_app_password'] ) && ! empty( $GLOBALS['hooks']['admin_post_nopriv_digitalisimo_ai_app_password'] ), 'P1: la pantalla que muestra una contraseña nueva queda enganchada (con y sin sesión)' );

/* ---------------- P2: leer ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'get' ), '¿cómo está mi perfil?' );
$data = t_sent()['datos'] ?? array();
$prof = $data['perfil'] ?? array();
check( ! t_card( $ev ) && 'Ana Admin' === ( $prof['persona'] ?? '' ) && true === ( $prof['es_tu_usuario'] ?? null ) && 'Ana' === ( $prof['first_name'] ?? '' ) && 'a***@***' === ( $prof['email']['actual'] ?? '' ) && 'sitio' === ( $prof['language'] ?? '' ) && true === ( $prof['show_toolbar'] ?? null ) && false === ( $prof['keyboard_shortcuts'] ?? null ), 'P2: get sin user es el perfil de quien chatea, sin tarjeta: ' . t_json( $prof ) );
check( array( 'ana', 'Ana', 'Admin', 'Ana Admin', 'Admin Ana' ) === ( $prof['display_name']['opciones'] ?? null ) && 'Ana Admin' === ( $prof['display_name']['actual'] ?? '' ), 'P2: el nombre a mostrar con las combinaciones de la pantalla: ' . t_json( $prof['display_name'] ?? null ) );
$list = $data['contrasenas_de_aplicacion']['lista'] ?? array();
check( 3 === count( $list ) && array( 'nombre' => 'Celular', 'creada' => '2026-12-01 10:30', 'ultimo_uso' => '2026-12-20' ) === $list[0] && 'nunca' === $list[1]['ultimo_uso'] && true === ( $data['contrasenas_de_aplicacion']['disponibles'] ?? null ), 'P2: de cada contraseña de aplicación, nombre, cuándo se creó y cuándo se usó: ' . t_json( $list ) );
$seen = t_json( t_sent() );
check( false === strpos( $seen, '203.0.113.9' ) && false === strpos( $seen, $phone['uuid'] ) && false === strpos( $seen, $phone['password'] ) && false === strpos( $seen, '$generic$' ), 'P2: no salen la dirección IP, el identificador ni la huella de ninguna' );
$ev   = t_ask( $NAME, array( 'action' => 'get', 'user' => 'eli' ), '¿y el de Eli?' );
$data = t_sent()['datos'] ?? array();
check( 'Eli Editora' === ( $data['perfil']['persona'] ?? '' ) && false === ( $data['perfil']['es_tu_usuario'] ?? null ) && 'Lector' === ( $data['contrasenas_de_aplicacion']['lista'][0]['nombre'] ?? '' ) && false === strpos( t_json( t_sent() ), '198.51.100.20' ), 'P2: quien administra ve el perfil de otra persona, también sin IP: ' . t_json( $data ) );
$ev   = t_ask( $NAME, array( 'action' => 'options' ), '¿qué puedo cambiar de mi perfil?' );
$help = t_sent()['datos'] ?? array();
check( ! t_card( $ev ) && array_keys( $P::FIELDS ) === array_keys( $help['claves'] ?? array() ) && array( 'sitio (el mismo del sitio)', 'en_US', 'es_MX', 'fr_FR' ) === ( $help['claves']['language']['valores'] ?? null ) && false !== strpos( (string) ( $help['nota'] ?? '' ), 'nunca pasa por el chat' ), 'P2: options dice cada clave y sus valores: ' . t_json( $help ) );

/* ---------------- P3: un cambio sencillo y su deshacer ---------------- */
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'first_name' => 'Anita', 'website' => 'ejemplo.test/ana', 'bio' => 'Dueña de la <script>x</script>tienda.', 'show_toolbar' => false, 'keyboard_shortcuts' => 'sí' ) ), 'actualiza mi perfil' );
$card   = t_card( $ev );
check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'P3: un cambio sencillo va a la tarjeta, sin casilla y con deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'En tu perfil: El nombre va a ser «Anita» (antes: «Ana»). La página web va a ser «https://ejemplo.test/ana» (antes: ninguna). La biografía va a decir: «Dueña de la xtienda.» (antes no tenía). Al ver el sitio ya no va a aparecer la barra de herramientas de arriba. Los atajos de teclado para moderar comentarios quedan activados.' === $card['text'], 'P3: la tarjeta dice cada cambio, en llano: ' . ( $card['text'] ?? '' ) );
check( $before === $snap(), 'P3: antes de «Sí» no cambia nada' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && 'Anita' === $um( 1, 'first_name' ) && 'https://ejemplo.test/ana' === $GLOBALS['users'][1]['url'] && 'Dueña de la xtienda.' === $um( 1, 'description' ) && 'false' === $um( 1, 'show_admin_bar_front' ) && 'true' === $um( 1, 'comment_shortcuts' ), 'P3: con «Sí» queda guardado, con el saneado del núcleo: ' . t_json( $step ) );
check( 1 === count( $GLOBALS['user_updates'] ) && array( 'ID', 'first_name', 'user_url', 'description', 'show_admin_bar_front', 'comment_shortcuts' ) === array_keys( $GLOBALS['user_updates'][0] ) && empty( $GLOBALS['password_writes'] ), 'P3: una sola escritura, sólo con lo que cambia y sin tocar la contraseña' );
$change = t_sent()['datos']['change_id'] ?? '';
$ev     = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ), 'deshazlo' );
$card   = t_card( $ev );
check( $card && false === $card['undo'] && false === $card['ack'] && 0 === strpos( $card['text'], 'Voy a dejar tu perfil como estaba antes de mi cambio: El nombre va a ser «Ana» (antes: «Anita»). La página web se quita (antes: «https://ejemplo.test/ana»).' ), 'P3: la tarjeta de deshacer dice a qué vuelve: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( $before === $snap(), 'P3: deshacer deja el perfil idéntico' );
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'ya se deshizo' ), 'P3: no se deshace dos veces' );

/* ---------------- P4: igual al valor de hoy ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'first_name' => 'Ana', 'show_toolbar' => true, 'language' => 'sitio' ) ) );
check( ! t_card( $ev ) && 'ok' === t_status( $ev ) && false !== strpos( t_json( t_sent() ), 'ya está así' ) && $before === $snap(), 'P4: pedir lo que ya está no cambia nada ni es una falla: ' . t_json( t_sent() ) );
$ev   = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'first_name' => 'Ana', 'language' => 'español de México' ) ) );
$card = t_card( $ev );
check( $card && 'En tu perfil: El idioma del escritorio va a ser español de México (antes: el mismo del sitio).' === $card['text'], 'P4: de dos pedidos, la tarjeta sólo nombra el que cambia (y el idioma por su nombre): ' . ( $card['text'] ?? t_error( $ev ) ) );

/* ---------------- P5: claves y valores desconocidos; contraseñas ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'role' => 'administrator' ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'first_name, last_name, nickname, display_name, email, website, bio, language' ), 'P5: una clave que el perfil no tiene dice las válidas: ' . t_error( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'first_name' => 'Ana' ), 'meta' => array( 'wp_capabilities' => 'x' ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'Sólo admite' ), 'P5: una clave de entrada desconocida se rechaza: ' . t_error( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'first_name' => 'Anita' ), 'name' => 'Celular' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'no va con update' ), 'P5: una clave de otra acción no se ignora en silencio: ' . t_error( $ev ) );
foreach ( array(
	array( array( 'show_toolbar' => 'quizá' ), 'true o false' ),
	array( array( 'nickname' => '  ' ), 'no puede quedar vacío' ),
	array( array( 'website' => 'javascript:alert(1)' ), 'http o https' ),
	array( array( 'language' => 'de_DE' ), 'no está instalado' ),
	array( array( 'email' => 'no-es-correo' ), 'no es una dirección válida' ),
	array( array( 'first_name' => array( 'Ana' ) ), 'un solo valor' ),
	array( array(), 'Falta set' ),
) as $case ) {
	$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => $case[0] ) );
	check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), $case[1] ), 'P5: un valor que no sirve dice qué sí (' . $case[1] . '): ' . t_error( $ev ) );
}
foreach ( array( 'password', 'pass', 'user_pass', 'contraseña' ) as $key ) {
	$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( $key => 'Secreta-Nueva-2026', 'first_name' => 'Anita' ) ), 'cámbiame la contraseña' );
	check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'nunca pasa por el chat' ) && false !== strpos( t_error( $ev ), 'reset_password' ), 'P5: una contraseña (' . $key . ') nunca pasa y dice quién manda el correo: ' . t_error( $ev ) );
}
check( $before === $snap() && empty( $GLOBALS['password_writes'] ), 'P5: nada de eso escribió algo' );

/* ---------------- P6: el nombre a mostrar ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'display_name' => 'La Jefa' ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), '«ana», «Ana», «Admin», «Ana Admin» o «Admin Ana»' ), 'P6: un nombre a mostrar libre se rechaza con las combinaciones: ' . t_error( $ev ) );
$ev   = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'display_name' => 'apellido nombre' ) ) );
$card = t_card( $ev );
check( $card && 'En tu perfil: El nombre que se muestra en el sitio va a ser «Admin Ana» (antes: «Ana Admin»).' === $card['text'], 'P6: se pide por combinación: ' . ( $card['text'] ?? t_error( $ev ) ) );
$ev   = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'first_name' => 'Ana María', 'last_name' => 'Ríos & Hijos', 'display_name' => 'Ana María Ríos & Hijos' ) ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'El nombre que se muestra en el sitio va a ser «Ana María Ríos & Hijos» (antes: «Ana Admin»).' ), 'P6: vale la combinación de los datos que quedarían: ' . ( $card['text'] ?? t_error( $ev ) ) );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && 'Ana María Ríos & Hijos' === $GLOBALS['users'][1]['name'], 'P6: y queda guardado' );
// WordPress guarda «&» como entidad: pedir lo mismo no es un cambio, y la combinación sigue valiendo.
$GLOBALS['users'][1]['meta']['last_name'] = 'Ríos &amp; Hijos';
$GLOBALS['users'][1]['name']              = 'Ana María Ríos &amp; Hijos';
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'last_name' => 'Ríos & Hijos', 'display_name' => 'Ana María Ríos & Hijos' ) ) );
check( ! t_card( $ev ) && 'ok' === t_status( $ev ) && false !== strpos( t_json( t_sent() ), 'ya está así' ), 'P6: un nombre guardado con «&amp;» se compara como lo escribió la persona: ' . t_error( $ev ) );
$GLOBALS['users'] = unserialize( $before );

/* ---------------- P7: el correo propio ---------------- */
$_POST  = array( 'otra' => 'cosa' );
$ev     = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'email' => 'Ana.Nueva@ejemplo.test' ) ), 'cambia mi correo' );
$card   = t_card( $ev );
check( $card && 'write' === $card['kind'] && false === $card['ack'] && 'En tu perfil: WordPress va a mandar un mensaje a «Ana.Nueva@ejemplo.test» para confirmarlo: tu correo sigue siendo «ana@ejemplo.test» hasta que abras el enlace de ese mensaje.' === $card['text'] && in_array( 'ana@ejemplo.test', array_column( $card['details'], 1 ), true ), 'P7: la tarjeta dice que el cambio espera a un mensaje: ' . ( $card['text'] ?? t_error( $ev ) ) );
check( $before === $snap() && array() === $GLOBALS['mails'], 'P7: antes de «Sí» no sale ningún mensaje' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && 'Ana.Nueva@ejemplo.test' === ( $um( 1, '_new_email' )['newemail'] ?? '' ) && 'ana@ejemplo.test' === $mail( 1 ) && array( array( 'confirm', 'Ana.Nueva@ejemplo.test' ) ) === $GLOBALS['mails'], 'P7: con «Sí» WordPress deja el pedido y manda su mensaje; el correo todavía no cambia: ' . t_json( $step ) );
check( array( 'otra' => 'cosa' ) === $_POST && ! isset( $GLOBALS['errors'] ), 'P7: el formulario que lee el núcleo queda como estaba' );
check( false !== strpos( (string) ( t_sent()['datos']['nota'] ?? '' ), 'todavía no cambia' ), 'P7: al modelo se le dice que todavía no cambia: ' . t_json( t_sent() ) );
$change = t_sent()['datos']['change_id'] ?? '';
t_ask( $NAME, array( 'action' => 'get' ) );
check( 'A***@ejemplo.test' === ( t_sent()['datos']['perfil']['email']['pendiente_de_confirmar'] ?? '' ), 'P7: get enseña el correo que espera confirmación' );
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'email' => 'ana.nueva@ejemplo.test' ) ) );
check( ! t_card( $ev ) && 'ok' === t_status( $ev ) && false !== strpos( t_json( t_sent() ), 'ya está pendiente' ) && 1 === count( $GLOBALS['mails'] ), 'P7: pedir el mismo correo no manda otro mensaje: ' . t_json( t_sent() ) );
$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ), 'cancélalo' );
$card = t_card( $ev );
check( $card && 'Voy a dejar tu perfil como estaba antes de mi cambio: Se cancela el cambio de correo a «Ana.Nueva@ejemplo.test» que espera confirmación: tu correo sigue siendo «ana@ejemplo.test».' === $card['text'], 'P7: deshacer es cancelar el pedido: ' . ( $card['text'] ?? t_error( $ev ) ) );
t_yes( $ev );
check( $before === $snap(), 'P7: cancelado, el perfil queda idéntico (sin pedido pendiente)' );
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'email' => 'ana.nueva@ejemplo.test' ) ) );
t_yes( $ev );
$change = t_sent()['datos']['change_id'] ?? '';
// La persona abre el enlace del mensaje: WordPress cambia el correo y quita el pedido.
$GLOBALS['users'][1]['email'] = 'ana.nueva@ejemplo.test';
unset( $GLOBALS['users'][1]['meta']['_new_email'] );
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'ya se confirmó' ) && 'ana.nueva@ejemplo.test' === $mail( 1 ), 'P7: confirmado desde el mensaje, ya no se cancela y se dice: ' . t_error( $ev ) );
$GLOBALS['users'] = unserialize( $before );
$GLOBALS['mails'] = array();
$_POST            = array();

/* ---------------- P8: el correo de otra persona ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'update', 'user' => 'Eli Editora', 'set' => array( 'email' => 'eli.nueva@ejemplo.test' ) ), 'cámbiale el correo a Eli' );
$card = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['ack'] && 'Sí, entiendo que quien controle ese correo puede entrar a esa cuenta.' === $card['ack_label'], 'P8: el correo de otra persona es un cambio importante, con casilla: ' . t_json( $card ?: t_error( $ev ) ) );
check( $card && 'En el perfil de «Eli Editora» (su usuario es eli y su correo, eli@ejemplo.test): El correo va a ser «eli.nueva@ejemplo.test» (antes: «eli@ejemplo.test»). Quien controle ese correo puede cambiar la contraseña de esa cuenta y entrar como «Eli Editora». WordPress le avisa del cambio a su correo de antes.' === $card['text'], 'P8: la tarjeta avisa fuerte qué significa: ' . ( $card['text'] ?? '' ) );
$no = t_unchecked( $ev );
check( is_wp_error( $no ) && $before === $snap() && array() === $GLOBALS['mails'], 'P8: SIN marcar la casilla no pasa nada' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && 'eli.nueva@ejemplo.test' === $mail( 2 ) && array( array( 'changed', 'eli@ejemplo.test' ) ) === $GLOBALS['mails'] && ! isset( $GLOBALS['users'][2]['meta']['_new_email'] ), 'P8: con la casilla cambia de inmediato y WordPress avisa al correo de antes: ' . t_json( $step ) );
$change = t_sent()['datos']['change_id'] ?? '';
$ev     = t_ask( $NAME, array( 'action' => 'update', 'user' => 'eli', 'set' => array( 'email' => 'SUS@ejemplo.test' ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'ya lo usa otra cuenta' ), 'P8: un correo que ya usa otra cuenta se niega: ' . t_error( $ev ) );
$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ) );
$card = t_card( $ev );
check( $card && true === $card['ack'] && false !== strpos( $card['text'], 'Voy a dejar el perfil de «Eli Editora» (su usuario es eli y su correo, eli.nueva@ejemplo.test) como estaba antes de mi cambio: El correo va a ser «eli@ejemplo.test» (antes: «eli.nueva@ejemplo.test»).' ) && in_array( 'eli@ejemplo.test', array_column( $card['details'], 1 ), true ), 'P8: deshacerlo también pide casilla y dice a cuál vuelve: ' . ( $card['text'] ?? t_error( $ev ) ) );
$GLOBALS['mails'] = array();
t_yes( $ev );
check( $before === $snap(), 'P8: deshacer regresa el correo de antes' );
$res = $P::execute( array( 'action' => 'update', 'user' => 'eli', 'set' => array( 'email' => 'eli.otra@ejemplo.test' ) ) );
$GLOBALS['users'][2]['email'] = 'eli.tercera@ejemplo.test';
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $res['change_id'] ?? '' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'alguien cambió el correo' ) && 'eli.tercera@ejemplo.test' === $mail( 2 ), 'P8: no deshace si alguien cambió el correo después: ' . t_error( $ev ) );
$GLOBALS['users'] = unserialize( $before );
$GLOBALS['mails'] = array();

/* ---------------- P9: permisos y búsqueda ---------------- */
$as( 2 );
$ev = t_ask( $NAME, array( 'action' => 'get', 'user' => 'Ana Admin' ), '¿qué correo tiene Ana?' );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'sólo puede ver y cambiar su propio perfil' ) && false === strpos( t_json( t_sent() ), 'ana@ejemplo.test' ), 'P9: una editora no ve el perfil de otra persona (ni su correo): ' . t_error( $ev ) );
$GLOBALS['user_queries'] = array();
$ev = t_ask( $NAME, array( 'action' => 'get', 'user' => 'nadie-que-exista' ) );
check( false !== strpos( t_error( $ev ), 'su propio perfil' ) && array() === $GLOBALS['user_queries'], 'P9: quien no lista usuarios no averigua quién existe (ni se busca)' );
$ev = t_ask( $NAME, array( 'action' => 'update', 'user' => 'ana@ejemplo.test', 'set' => array( 'first_name' => 'Otra' ) ) );
check( ! t_card( $ev ) && $before === $snap() && false !== strpos( t_error( $ev ), 'propio perfil' ), 'P9: ni la cambia: ' . t_error( $ev ) );
$ev   = t_ask( $NAME, array( 'action' => 'update', 'user' => 'Eli Editora', 'set' => array( 'nickname' => 'Eli' ) ), 'ponme de alias Eli' );
$card = t_card( $ev );
check( $card && 'En tu perfil: El alias va a ser «Eli» (antes: «eli»).' === $card['text'], 'P9: su propio perfil sí (también nombrándose): ' . ( $card['text'] ?? t_error( $ev ) ) );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && 'Eli' === $um( 2, 'nickname' ), 'P9: y queda guardado: ' . t_json( $step ) );
// Un sitio que no deja a sus usuarios editar su perfil (un filtro sobre el permiso): aquí tampoco.
$GLOBALS['deny_caps'] = array( 'edit_user' => true );
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'nickname' => 'Otra' ) ) );
check( ! t_card( $ev ) && 'Eli' === $um( 2, 'nickname' ) && false !== strpos( t_error( $ev ), 'no puede ver ni cambiar' ), 'P9: nunca más de lo que WordPress le deja a la persona: ' . t_error( $ev ) );
unset( $GLOBALS['deny_caps'] );
$as( 1 );
$GLOBALS['users'] = unserialize( $before );
$ev = t_ask( $NAME, array( 'action' => 'get', 'user' => 'Luis' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), '«Luis Pérez» (su usuario es lperez)' ) && false !== strpos( t_error( $ev ), '«Luis Gómez» (su usuario es lgomez)' ) && false !== strpos( t_error( $ev ), 'Hace falta saber cuál es' ) && false === strpos( t_error( $ev ), '@' ), 'P9: si coinciden varias personas pide cuál, sin enseñar correos: ' . t_error( $ev ) );
t_ask( $NAME, array( 'action' => 'get', 'user' => 'gomez@ejemplo.test' ) );
check( 'Luis Gómez' === ( t_sent()['datos']['perfil']['persona'] ?? '' ), 'P9: quien lista usuarios la encuentra por su correo' );
$ev = t_ask( $NAME, array( 'action' => 'get', 'user' => 'Fuera Desitio' ) );
check( false !== strpos( t_error( $ev ), 'No encontré a nadie en tu sitio' ), 'P9: quien no es de este sitio no se encuentra: ' . t_error( $ev ) );
$GLOBALS['multisite'] = true;
$net = t_mcp( $AB, array( 'action' => 'update', 'user' => 'lperez', 'set' => array( 'first_name' => 'Lucho' ) ) );
check( is_wp_error( $net ) && 'Luis' === $um( 4, 'first_name' ), 'P9: en una red, quien administra un sitio no edita a otra persona (lo hace quien administra la red)' );
$own = t_mcp( $AB, array( 'action' => 'update', 'set' => array( 'nickname' => 'Anita' ) ) );
check( is_array( $own ) && ! empty( $own['ok'] ) && 'Anita' === $um( 1, 'nickname' ), 'P9: y su propio perfil sí, también en una red' );
$GLOBALS['multisite'] = false;
$GLOBALS['users']     = unserialize( $before );
$GLOBALS['user_updates'] = array();

/* ---------------- P10: crear una contraseña de aplicación ---------------- */
if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
	// Un servidor sin con qué cifrarla: no se crea nada y se dice dónde hacerlo a mano.
	$ev = t_ask( $NAME, array( 'action' => 'app_password_create', 'name' => 'Tablet' ), 'créame una contraseña de aplicación' );
	check( ! t_card( $ev ) && $before === $snap() && false !== strpos( t_error( $ev ), 'profile.php#application-passwords-section' ) && empty( $GLOBALS['app_plain'] ), 'P10: sin poder guardarla cifrada no se crea y da el enlace exacto del perfil: ' . t_error( $ev ) );
	// De aquí en adelante, un cifrado de prueba con la misma interfaz (el servidor de pruebas no trae sodium).
	function t_stream( $len, $nonce, $key ) { $out = ''; for ( $i = 0; strlen( $out ) < $len; $i++ ) $out .= hash_hmac( 'sha256', $nonce . pack( 'N', $i ), $key, true ); return substr( $out, 0, $len ); }
	function sodium_crypto_secretbox( $m, $n, $k ) { if ( ! empty( $GLOBALS['box_fail'] ) || 24 !== strlen( $n ) || 32 !== strlen( $k ) ) throw new Exception( 'no se pudo cifrar' ); $c = $m ^ t_stream( strlen( $m ), $n, $k ); return hash_hmac( 'sha256', $n . $c, $k, true ) . $c; }
	function sodium_crypto_secretbox_open( $c, $n, $k ) { $body = substr( $c, 32 ); return hash_equals( hash_hmac( 'sha256', $n . $body, $k, true ), substr( $c, 0, 32 ) ) ? $body ^ t_stream( strlen( $body ), $n, $k ) : false; }
}
$GLOBALS['app_off'] = true;
$ev = t_ask( $NAME, array( 'action' => 'app_password_create', 'user' => 'eli', 'name' => 'Tablet' ) );
check( ! t_card( $ev ) && $before === $snap() && false !== strpos( t_error( $ev ), 'user-edit.php?user_id=2#application-passwords-section' ) && false !== strpos( t_error( $ev ), 'No creé nada' ), 'P10: si WordPress las tiene apagadas no se crea y da el enlace exacto: ' . t_error( $ev ) );
unset( $GLOBALS['app_off'] );
$ev = t_ask( $NAME, array( 'action' => 'app_password_create' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'Falta name' ), 'P10: sin nombre no se crea: ' . t_error( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'app_password_create', 'name' => 'celular' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'ya tiene una contraseña de aplicación que se llama «celular»' ), 'P10: un nombre repetido se rechaza: ' . t_error( $ev ) );
$GLOBALS['app_clock'] = gmmktime( 15, 0, 0, 12, 27, 2026 );
$ev   = t_ask( $NAME, array( 'action' => 'app_password_create', 'name' => '«Tablet»' ), 'créame una contraseña de aplicación para la tablet' );
$card = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['ack'] && true === $card['undo'] && 'Sí, entiendo que con esa contraseña un programa entra con todo lo que puede hacer esa cuenta.' === $card['ack_label'], 'P10: crear una pide casilla siempre: ' . t_json( $card ?: t_error( $ev ) ) );
check( $card && 'Voy a crear una contraseña de aplicación llamada «Tablet» para tu cuenta. Con esa contraseña un programa entra a tu sitio con tu cuenta, con todo lo que tú puedes hacer. No te la voy a decir aquí: te doy un enlace donde la ves una sola vez.' === $card['text'], 'P10: la tarjeta dice qué puede hacer quien la tenga: ' . ( $card['text'] ?? '' ) );
$no = t_unchecked( $ev );
check( is_wp_error( $no ) && $before === $snap() && empty( $GLOBALS['app_plain'] ) && array() === $boxes(), 'P10: SIN marcar la casilla no se crea nada' );
$conv = $ev;
$GLOBALS['script'] = array( 'Listo.' );
$done = t_route( 'rest_confirm', t_req( array( 'conversation' => $ev[0]['id'] ?? 0, 'action' => $card['id'], 'decision' => 'approve', 'explicit' => '1' ) ) );
$step = t_of( $done, 'tool' )[0]['message'] ?? array();
$made = t_sent()['datos'] ?? array();
$secret = (string) ( $GLOBALS['app_plain'][0] ?? 'no-se-creó' );
$chunks = WP_Application_Passwords::chunk_password( $secret );
$new    = end( $GLOBALS['users'][1]['apps'] );
check( 'ok' === ( $step['status'] ?? '' ) && array( 'Celular', 'Respaldo', 'Respaldo', 'Tablet' ) === $apps( 1 ) && 24 === strlen( $secret ), 'P10: con la casilla, WordPress la crea: ' . t_json( $step ) );
check( 'https://sitio.test/wp-admin/admin-post.php?action=digitalisimo_ai_app_password&id=' . $new['uuid'] === ( $made['ver_en'] ?? '' ) && ! empty( $made['change_id'] ) && array( 'Creé la contraseña de aplicación «Tablet» para tu cuenta.' ) === ( $made['hecho'] ?? null ), 'P10: el resultado sólo trae el enlace donde se ve: ' . t_json( $made ) );
$all = $trail( array( $done, $conv ) );
check( false === strpos( $all, $secret ) && false === strpos( $all, $chunks ) && false === strpos( $all, substr( $secret, 0, 12 ) ) && false === strpos( $all, base64_encode( $secret ) ), 'P10: el valor no está en lo que ve el modelo, en los eventos, en el registro de cambios, en la bitácora, en la conversación ni en claro en lo que espera' );
check( false !== strpos( $all, $new['uuid'] ) && false === strpos( serialize( $GLOBALS['options'] ), $new['password'] ), 'P10: (la búsqueda sí ve lo guardado: el identificador está; la huella de WordPress no)' );
$box = $GLOBALS['transients'][ 'digitalisimo_ai_apw_' . md5( $new['uuid'] ) ] ?? array();
check( 1 === count( $boxes() ) && 1 === ( $box['by'] ?? 0 ) && 1 === ( $box['for'] ?? 0 ) && 'Tablet' === ( $box['name'] ?? '' ) && strlen( (string) base64_decode( $box['box'] ?? '' ) ) > 24 + strlen( $secret ), 'P10: espera cifrada, atada a quien la pidió: ' . t_json( array_keys( $box ) ) );
$change_app = (string) $made['change_id'];
$uuid       = $new['uuid'];

/* ---------------- P11: la pantalla que la muestra una sola vez ---------------- */
$as( 2 );
$page = $P::reveal_html( $uuid, true, wp_create_nonce( 'digitalisimo_ai_app_password_' . $uuid ) );
check( false !== strpos( $page, 'sólo la puede ver la persona que la pidió' ) && false === strpos( $page, $chunks ) && false === strpos( $page, $secret ) && ! empty( $box ) && isset( $GLOBALS['transients'][ 'digitalisimo_ai_apw_' . md5( $uuid ) ] ), 'P11: otra persona, aun con el enlace y su propio nonce, no la ve ni la gasta' );
$as( 0 );
$page = $P::reveal_html( $uuid, true, 'x' );
check( false !== strpos( $page, 'primero entra a tu sitio' ) && false === strpos( $page, $chunks ), 'P11: sin sesión, nada' );
$as( 1 );
$page = $P::reveal_html( $uuid );
check( false !== strpos( $page, '<form method="post" action="https://sitio.test/wp-admin/admin-post.php">' ) && false !== strpos( $page, 'name="_wpnonce" value="' . wp_create_nonce( 'digitalisimo_ai_app_password_' . $uuid ) . '"' ) && false !== strpos( $page, 'Mostrar la contraseña' ) && false !== strpos( $page, 'Se muestra una sola vez' ), 'P11: al abrir el enlace sale un botón, en español' );
check( false === strpos( $page, $chunks ) && false === strpos( $page, $secret ) && isset( $GLOBALS['transients'][ 'digitalisimo_ai_apw_' . md5( $uuid ) ] ), 'P11: abrir el enlace (GET) no la muestra ni la gasta: un programa que siga el enlace no la quema' );
foreach ( array( '', 'nonce-falso', wp_create_nonce( 'digitalisimo_ai_app_password_otra' ) ) as $bad ) {
	$page = $P::reveal_html( $uuid, true, $bad );
	check( false === strpos( $page, $chunks ) && false !== strpos( $page, 'Ábrela de nuevo' ) && isset( $GLOBALS['transients'][ 'digitalisimo_ai_apw_' . md5( $uuid ) ] ), 'P11: un POST sin el nonce de esa pantalla no la muestra ni la gasta' );
}
check( false !== strpos( $P::reveal_html( 'no-es-un-identificador', true, 'x' ), 'ya se mostró una vez' ) && false !== strpos( $P::reveal_html( t_uuid() ), 'ya se mostró una vez' ), 'P11: un identificador que no existe no dice nada más' );
$page = $P::reveal_html( strtoupper( $uuid ), true, wp_create_nonce( 'digitalisimo_ai_app_password_' . $uuid ) );
check( 1 === substr_count( $page, $chunks ) && false !== strpos( $page, '<code>ana</code>' ) && false !== strpos( $page, 'No se va a volver a mostrar' ) && false !== strpos( $page, '«Tablet»' ), 'P11: el botón (POST con su nonce) la muestra, con el usuario que la acompaña' );
check( array() === $boxes(), 'P11: al mostrarla deja de existir fuera de WordPress' );
$page = $P::reveal_html( $uuid, true, wp_create_nonce( 'digitalisimo_ai_app_password_' . $uuid ) );
check( false === strpos( $page, $chunks ) && false !== strpos( $page, 'ya se mostró una vez' ), 'P11: la segunda vez ya no se ve' );
check( false === strpos( $trail(), $secret ) && false === strpos( $trail(), $chunks ), 'P11: y sigue sin estar en ningún registro' );

// Para la cuenta de otra persona (como en «Editar usuario»): la ve quien la pidió, no la dueña de la cuenta.
$ev   = t_ask( $NAME, array( 'action' => 'app_password_create', 'user' => 'eli', 'name' => 'Sincronizador' ), 'créale una a Eli' );
$card = t_card( $ev );
check( $card && true === $card['ack'] && 'Voy a crear una contraseña de aplicación llamada «Sincronizador» para la cuenta de «Eli Editora» (su usuario es eli y su correo, eli@ejemplo.test). Con esa contraseña un programa entra a tu sitio como «Eli Editora», con todo lo que esa persona puede hacer. No te la voy a decir aquí: te doy un enlace donde la ves una sola vez.' === $card['text'], 'P11: para otra persona, la tarjeta dice como quién entra el programa: ' . ( $card['text'] ?? t_error( $ev ) ) );
t_yes( $ev );
$other = $link( t_sent()['datos']['ver_en'] ?? '' );
$value = WP_Application_Passwords::chunk_password( (string) end( $GLOBALS['app_plain'] ) );
check( array( 'Lector', 'Sincronizador' ) === $apps( 2 ) && '' !== $other && false === strpos( $trail(), (string) end( $GLOBALS['app_plain'] ) ), 'P11: se crea en la cuenta de esa persona, sin que el valor pase por ningún lado' );
$as( 2 );
$page = $P::reveal_html( $other, true, wp_create_nonce( 'digitalisimo_ai_app_password_' . $other ) );
check( false === strpos( $page, $value ) && false !== strpos( $page, 'sólo la puede ver la persona que la pidió' ), 'P11: la dueña de la cuenta no la ve con el enlace de otra persona' );
$as( 1 );
$page = $P::reveal_html( $other, true, wp_create_nonce( 'digitalisimo_ai_app_password_' . $other ) );
check( 1 === substr_count( $page, $value ) && false !== strpos( $page, '<code>eli</code>' ) && false !== strpos( $page, 'la cuenta de «Eli Editora»' ), 'P11: quien la pidió la ve una vez, con el usuario de esa cuenta' );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
t_yes( $ev );
check( array( 'Lector' ) === $apps( 2 ), 'P11: «deshaz lo último» la revoca' );

/* ---------------- P12: deshacer una contraseña creada ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change_app ), 'mejor quítala' );
$card = t_card( $ev );
check( $card && true === $card['ack'] && false === $card['undo'] && 'Voy a revocar la contraseña de aplicación «Tablet» que creé para tu cuenta.' === $card['text'] && false !== strpos( (string) ( $card['final'] ?? '' ), 'No se puede deshacer' ), 'P12: deshacer es revocarla, con casilla: ' . t_json( $card ?: t_error( $ev ) ) );
$no = t_unchecked( $ev );
check( is_wp_error( $no ) && in_array( 'Tablet', $apps( 1 ), true ), 'P12: SIN la casilla sigue ahí' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && $before === $snap(), 'P12: con la casilla se revoca y la cuenta queda como antes: ' . t_json( $step ) );
// Otra, que alguien revoca a mano antes de deshacer; y una cuya pantalla ya no sirve porque se revocó.
$made = $P::execute( array( 'action' => 'app_password_create', 'name' => 'Reloj' ) );
$uuid = $link( $made['ver_en'] ?? '' );
check( is_array( $made ) && ! empty( $made['change_id'] ) && '' !== $uuid && false === strpos( serialize( $made ), (string) end( $GLOBALS['app_plain'] ) ), 'P12: una llamada directa tampoco devuelve el valor' );
WP_Application_Passwords::delete_application_password( 1, $uuid );
$page = $P::reveal_html( $uuid, true, wp_create_nonce( 'digitalisimo_ai_app_password_' . $uuid ) );
check( false === strpos( $page, WP_Application_Passwords::chunk_password( end( $GLOBALS['app_plain'] ) ) ) && false !== strpos( $page, 'ya se revocó' ) && array() === $boxes(), 'P12: una contraseña ya revocada no se muestra' );
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $made['change_id'] ) );
check( ! t_card( $ev ) && 'ok' === t_status( $ev ) && false !== strpos( t_json( t_sent() ), 'ya no existe' ), 'P12: si ya la revocaron, deshacer no es una falla: ' . t_json( t_sent() ) );
// Aunque alguien cambie en la base a quién le toca verla, la llave sale de quien la pidió: no se abre.
$made = $P::execute( array( 'action' => 'app_password_create', 'name' => 'Caja' ) );
$uuid = $link( $made['ver_en'] ?? '' );
$GLOBALS['transients'][ 'digitalisimo_ai_apw_' . md5( $uuid ) ]['by'] = 2;
$as( 2 );
$page = $P::reveal_html( $uuid, true, wp_create_nonce( 'digitalisimo_ai_app_password_' . $uuid ) );
check( false === strpos( $page, WP_Application_Passwords::chunk_password( end( $GLOBALS['app_plain'] ) ) ) && false !== strpos( $page, 'no se pudo leer' ), 'P12: cambiar en la base a quién pertenece no la abre' );
$as( 1 );
WP_Application_Passwords::delete_application_password( 1, $uuid );
check( $before === $snap(), 'P12: (la cuenta vuelve a su punto de partida)' );

/* ---------------- P13: revocar ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'app_password_revoke', 'name' => 'celular' ), 'revoca la del celular' );
$card = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['ack'] && false === $card['undo'] && 'Voy a revocar la contraseña de aplicación «Celular» de tu cuenta, creada el 1 de December de 2026.' === $card['text'] && 'Los programas que la usan dejan de poder entrar a tu sitio. No se puede deshacer.' === ( $card['final'] ?? '' ), 'P13: revocar pide casilla y dice que no se deshace: ' . t_json( $card ?: t_error( $ev ) ) );
$no = t_unchecked( $ev );
check( is_wp_error( $no ) && $before === $snap(), 'P13: SIN la casilla no se revoca' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && array( 'Respaldo', 'Respaldo' ) === $apps( 1 ) && empty( t_sent()['datos']['change_id'] ) && false !== strpos( (string) ( t_sent()['datos']['nota'] ?? '' ), 'No se puede deshacer' ), 'P13: con la casilla se va, y no deja nada que deshacer: ' . t_json( t_sent() ) );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( ! t_card( $ev ) || false === strpos( t_card( $ev )['text'], 'Celular' ), 'P13: «deshaz lo último» no la regresa' );
$ev = t_ask( $NAME, array( 'action' => 'app_password_revoke', 'name' => 'Respaldo' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), '«Respaldo» (creada el 2026-12-02 09:00) y «Respaldo» (creada el 2026-12-03 18:45)' ) && false !== strpos( t_error( $ev ), 'created' ), 'P13: dos con el mismo nombre: pide cuál por su fecha: ' . t_error( $ev ) );
$ev   = t_ask( $NAME, array( 'action' => 'app_password_revoke', 'name' => 'Respaldo', 'created' => '2026-12-03' ) );
$card = t_card( $ev );
check( $card && 'Voy a revocar la contraseña de aplicación «Respaldo» de tu cuenta, creada el 3 de December de 2026.' === $card['text'], 'P13: con la fecha queda una sola: ' . ( $card['text'] ?? t_error( $ev ) ) );
$ev = t_ask( $NAME, array( 'action' => 'app_password_revoke', 'name' => 'Impresora' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'No encontré una contraseña de aplicación que se llame «Impresora»' ) && false !== strpos( t_error( $ev ), '«Respaldo»' ), 'P13: una que no existe dice las que hay: ' . t_error( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'app_password_revoke', 'name' => 'Respaldo', 'all' => true ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'una sola cosa' ), 'P13: una o todas, no las dos: ' . t_error( $ev ) );
// La contraseña que conecta a este programa (el que llama por fuera del navegador).
$GLOBALS['wp_rest_application_password_uuid'] = $again['uuid'];
t_ask( $NAME, array( 'action' => 'get' ) );
$list = t_sent()['datos']['contrasenas_de_aplicacion']['lista'] ?? array();
check( ! isset( $list[0]['es_la_de_este_programa'] ) && true === ( $list[1]['es_la_de_este_programa'] ?? null ), 'P13: get marca la contraseña con la que está conectado este programa' );
$ev   = t_ask( $NAME, array( 'action' => 'app_password_revoke', 'all' => true ), 'revoca todas' );
$card = t_card( $ev );
check( $card && true === $card['ack'] && 'Voy a revocar las dos contraseñas de aplicación de tu cuenta: «Respaldo» y «Respaldo». Una de ellas es la contraseña con la que está conectado este programa: al revocarla, este programa deja de poder entrar a tu sitio.' === $card['text'] && 0 === strpos( (string) $card['final'], 'Los programas que las usan dejan' ), 'P13: todas, con sus nombres y el aviso de la que conecta a este programa: ' . t_json( $card ?: t_error( $ev ) ) );
$no = t_unchecked( $ev );
check( is_wp_error( $no ) && 2 === count( $apps( 1 ) ), 'P13: SIN la casilla no se revoca ninguna' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && array() === $apps( 1 ) && array( 'Lector' ) === $apps( 2 ), 'P13: con la casilla se van todas las de esa cuenta, y sólo las de esa cuenta: ' . t_json( $step ) );
unset( $GLOBALS['wp_rest_application_password_uuid'] );
$ev = t_ask( $NAME, array( 'action' => 'app_password_revoke', 'all' => true ) );
check( ! t_card( $ev ) && 'ok' === t_status( $ev ) && false !== strpos( t_json( t_sent() ), 'no hay nada que revocar' ), 'P13: sin contraseñas no hay nada que revocar, y no es una falla: ' . t_json( t_sent() ) );
$ev   = t_ask( $NAME, array( 'action' => 'app_password_revoke', 'user' => 'eli', 'name' => 'Lector' ) );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a revocar la contraseña de aplicación «Lector» de la cuenta de «Eli Editora» (su usuario es eli y su correo, eli@ejemplo.test), creada el' ), 'P13: la de otra persona, diciendo de quién es: ' . ( $card['text'] ?? t_error( $ev ) ) );
$as( 2 );
$GLOBALS['deny_caps'] = array( 'delete_app_password' => true );
$ev = t_ask( $NAME, array( 'action' => 'app_password_revoke', 'name' => 'Lector' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'no puede revocar' ) && array( 'Lector' ) === $apps( 2 ), 'P13: con su propio permiso de WordPress, que aquí falta: ' . t_error( $ev ) );
unset( $GLOBALS['deny_caps'] );
$ev = t_ask( $NAME, array( 'action' => 'app_password_create', 'user' => 'ana', 'name' => 'Intrusa' ) );
check( ! t_card( $ev ) && array() === $apps( 1 ) && false !== strpos( t_error( $ev ), 'propio perfil' ), 'P13: una editora no crea contraseñas para la cuenta de quien administra: ' . t_error( $ev ) );
$as( 1 );
$GLOBALS['users'] = unserialize( $before );

/* ---------------- P14: por el MCP externo ---------------- */
$count = count( $GLOBALS['app_plain'] );
$first = t_mcp( $AB, array( 'action' => 'app_password_create', 'name' => 'Agente' ) );
check( Digitalisimo_AI_Confirm::is_pending( $first ) && $before === $snap() && $count === count( $GLOBALS['app_plain'] ) && false !== strpos( (string) $first['text'], 'con todo lo que tú puedes hacer' ), 'P14: por el MCP, crear una primero devuelve el aviso y un código, sin crear nada' );
$second = t_mcp( $AB, array( 'action' => 'app_password_create', 'name' => 'Agente', 'confirm_code' => $first['confirm_code'] ) );
$secret = (string) end( $GLOBALS['app_plain'] );
check( is_array( $second ) && ! empty( $second['ok'] ) && in_array( 'Agente', $apps( 1 ), true ) && 0 === strpos( (string) ( $second['ver_en'] ?? '' ), 'https://sitio.test/wp-admin/admin-post.php?action=digitalisimo_ai_app_password&id=' ) && false === strpos( serialize( $second ), $secret ) && false === strpos( serialize( $second ), WP_Application_Passwords::chunk_password( $secret ) ), 'P14: con el código se crea, y el programa de fuera tampoco recibe el valor: sólo el enlace para la persona' );
$first = t_mcp( $AB, array( 'action' => 'app_password_revoke', 'name' => 'Agente' ) );
check( Digitalisimo_AI_Confirm::is_pending( $first ) && in_array( 'Agente', $apps( 1 ), true ) && false === ( $first['can_undo'] ?? null ), 'P14: revocar también va en dos pasos' );
$again2 = t_mcp( $AB, array( 'action' => 'app_password_revoke', 'name' => 'Celular', 'confirm_code' => $first['confirm_code'] ) );
check( is_wp_error( $again2 ) && in_array( 'Celular', $apps( 1 ), true ), 'P14: el código de una no sirve para revocar otra' );
$first  = t_mcp( $AB, array( 'action' => 'app_password_revoke', 'name' => 'Agente' ) );
$second = t_mcp( $AB, array( 'action' => 'app_password_revoke', 'name' => 'Agente', 'confirm_code' => $first['confirm_code'] ) );
check( is_array( $second ) && ! empty( $second['ok'] ) && $before === $snap(), 'P14: con su código, se revoca' );
$first = t_mcp( $AB, array( 'action' => 'update', 'user' => 'eli', 'set' => array( 'email' => 'eli.nueva@ejemplo.test' ) ) );
check( Digitalisimo_AI_Confirm::is_pending( $first ) && $before === $snap() && false !== strpos( (string) $first['text'], 'Quien controle ese correo' ), 'P14: el correo de otra persona, en dos pasos' );
$plain = t_mcp( $AB, array( 'action' => 'update', 'set' => array( 'syntax_highlighting' => false ) ) );
check( is_array( $plain ) && ! empty( $plain['ok'] ) && 'false' === $um( 1, 'syntax_highlighting' ), 'P14: lo sencillo, en una sola llamada' );
$bad = t_mcp( $AB, array( 'action' => 'update', 'set' => array( 'syntax_highlighting' => true ), 'seal' => str_repeat( 'a', 64 ) ) );
check( is_wp_error( $bad ) && $P::ERR . 'changed' === $bad->get_error_code() && 'false' === $um( 1, 'syntax_highlighting' ), 'P14: una huella que no corresponde no escribe' );
$GLOBALS['users'] = unserialize( $before );

/* ---------------- P15: la tarjeta va sellada ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'last_name' => 'Administradora' ) ) );
$GLOBALS['users'][1]['meta']['last_name'] = 'Otra';
$step = t_yes( $ev );
check( 'error' === ( $step['status'] ?? '' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'algo de lo que decía la tarjeta cambió' ) && 'Otra' === $um( 1, 'last_name' ), 'P15: si el dato cambió desde que se mostró, no se escribe: ' . t_json( $step ) );
$GLOBALS['users'] = unserialize( $before );
$ev = t_ask( $NAME, array( 'action' => 'app_password_revoke', 'all' => true ) );
$seed( 1, 'Nueva de alguien', gmmktime( 1, 0, 0, 12, 27, 2026 ) );
$step = t_yes( $ev );
check( 'error' === ( $step['status'] ?? '' ) && 4 === count( $apps( 1 ) ), 'P15: lo que pide casilla también va atado a lo que mostró (apareció otra contraseña: no se revoca ninguna): ' . t_json( $step ) );
$GLOBALS['users'] = unserialize( $before );

/* ---------------- P16: fallas al escribir ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'first_name' => 'Anita', 'last_name' => 'Administradora' ) ) );
$GLOBALS['fail_user_field'] = array( 'last_name' => true );
$step = t_yes( $ev );
unset( $GLOBALS['fail_user_field'] );
check( 'unknown' === ( $step['status'] ?? '' ) && $before === $snap() && false !== strpos( (string) ( $step['detail'] ?? '' ), 'No pude guardar el apellido' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'quedó como estaba' ), 'P16: si un dato no se guarda, lo ya escrito se regresa y se dice (después de escribir nunca es un «no se aplicó»): ' . t_json( $step ) );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( ! t_card( $ev ) || false === strpos( t_card( $ev )['text'], 'Anita' ), 'P16: y «deshaz lo último» no se queda en ese cambio que no fue' );
$GLOBALS['confirm_fail'] = true;
$fail = $P::execute( array( 'action' => 'update', 'set' => array( 'nickname' => 'Anita', 'email' => 'ana.nueva@ejemplo.test' ) ) );
unset( $GLOBALS['confirm_fail'] );
check( is_wp_error( $fail ) && 500 === $fail->get_error_data()['status'] && $before === $snap() && array() === $GLOBALS['mails'] && false !== strpos( $fail->get_error_message(), 'No pude guardar el correo' ), 'P16: si WordPress no deja el pedido del correo, lo demás se regresa y no queda nada pendiente: ' . ( is_wp_error( $fail ) ? $fail->get_error_message() : '' ) );
$GLOBALS['app_create_fail'] = true;
$fail = $P::execute( array( 'action' => 'app_password_create', 'name' => 'Tablet' ) );
unset( $GLOBALS['app_create_fail'] );
check( is_wp_error( $fail ) && 422 === $fail->get_error_data()['status'] && $T::not_applied( $fail ) && $before === $snap(), 'P16: si WordPress no la crea, es un «no se hizo»' );
if ( function_exists( 't_stream' ) ) {
	$GLOBALS['box_fail'] = true;
	$count = count( $GLOBALS['app_plain'] );
	$fail  = $P::execute( array( 'action' => 'app_password_create', 'name' => 'Tablet' ) );
	unset( $GLOBALS['box_fail'] );
	check( is_wp_error( $fail ) && 500 === $fail->get_error_data()['status'] && $count + 1 === count( $GLOBALS['app_plain'] ) && $before === $snap() && false === strpos( serialize( array( $fail, $GLOBALS['options'] ) ), (string) end( $GLOBALS['app_plain'] ) ) && false !== strpos( $fail->get_error_message(), 'quedó como estaba' ), 'P16: una contraseña que no se pudo guardar para enseñarla se revoca en el acto: no queda una que nadie conoce' );
}
$GLOBALS['app_delete_fail'] = array( 'Respaldo' => true );
$fail = $P::execute( array( 'action' => 'app_password_revoke', 'all' => true ) );
unset( $GLOBALS['app_delete_fail'] );
check( is_wp_error( $fail ) && 500 === $fail->get_error_data()['status'] && ! $T::not_applied( $fail ) && array( 'Respaldo', 'Respaldo' ) === $apps( 1 ) && false !== strpos( $fail->get_error_message(), 'Revoqué «Celular»' ), 'P16: revocar varias que falla a medias es 500 y dice hasta dónde llegó: ' . ( is_wp_error( $fail ) ? $fail->get_error_message() : '' ) );
$GLOBALS['users'] = unserialize( $before );
check( empty( $GLOBALS['password_writes'] ), 'P16: en toda la prueba, ninguna escritura tocó la contraseña de una cuenta' );

/* ---------------- P17: el correo propio por el MCP, tapado, y sin guardar su código ---------------- */
$GLOBALS['users'][1]['meta']['_new_email'] = array( 'hash' => 'codigo-de-antes', 'newemail' => 'otra@ejemplo.test' );
$GLOBALS['mails'] = array();
$in    = array( 'action' => 'update', 'set' => array( 'email' => 'mcp@ejemplo.test' ) );
$first = t_mcp( $AB, $in );
check( Digitalisimo_AI_Confirm::is_pending( $first ) && array() === $GLOBALS['mails'] && 'otra@ejemplo.test' === ( $um( 1, '_new_email' )['newemail'] ?? '' ) && false === strpos( t_json( $first ), $mail( 1 ) ), 'P17: por el MCP, el correo propio también va en dos pasos y el de hoy, tapado: ' . t_json( $first ) );
$done = t_mcp( $AB, $in + array( 'confirm_code' => is_array( $first ) ? ( $first['confirm_code'] ?? '' ) : '' ) );
check( is_array( $done ) && ! empty( $done['ok'] ) && 'mcp@ejemplo.test' === ( $um( 1, '_new_email' )['newemail'] ?? '' ) && false === strpos( t_json( $done ), 'mcp@ejemplo.test' ), 'P17: con el código se pide, y el resultado va tapado: ' . t_json( $done ) );
$log = t_json( $GLOBALS['options']['digitalisimo_ai_admin_profile_changes'] ?? array() );
check( false === strpos( $log, 'codigo-de-antes' ) && false === strpos( $log, 'pending_before' ) && false === strpos( $log, (string) ( $um( 1, '_new_email' )['hash'] ?? 'x' ) ), 'P17: el registro no guarda el código de ningún pedido: ' . $log );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( t_card( $ev ) && false !== strpos( t_card( $ev )['text'], 'no vuelve a quedar pendiente' ), 'P17: la tarjeta avisa que el pedido anterior no vuelve: ' . t_json( t_card( $ev ) ) );
t_yes( $ev );
check( empty( $um( 1, '_new_email' ) ), 'P17: y deshacer cancela el pedido' );
$plain = t_mcp( $AB, array( 'action' => 'update', 'set' => array( 'nickname' => 'Anita' ) ) );
check( is_array( $plain ) && ! empty( $plain['ok'] ), 'P17: lo sencillo sigue en una sola llamada: ' . t_json( $plain ) );
$GLOBALS['users'] = unserialize( $before );

/* ---------------- P18: cuentas cuyo usuario, alias y nombre son su correo ---------------- */
$before = serialize( $GLOBALS['users'] );
$caps   = array( 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'subscriber' ) ) );
foreach ( array( 21 => 'jose.ruiz@correo.test', 22 => 'juana.perez@correo.test' ) as $id => $m ) {
	$GLOBALS['users'][ $id ] = array_merge( $GLOBALS['users'][2], array( 'name' => $m, 'login' => $m, 'email' => $m, 'meta' => array( 'nickname' => $m, 'first_name' => '', 'last_name' => '', 'description' => 'Escríbeme a ' . $m . ', contesto pronto.' ) ) );
}
$GLOBALS['model_calls'] = array();
foreach ( array( 'get', 'options' ) as $do ) {
	t_ask( $NAME, array( 'action' => $do, 'user' => 'juana.perez' ) );
	check( 'ok' === ( t_sent()['estado'] ?? 'ok' ) && false === strpos( t_json( t_sent() ), 'juana.perez@correo.test' ) && false !== strpos( t_json( t_sent() ), 'alias' ), 'P18: ' . $do . ' no le da al modelo el correo aunque sea usuario, alias, nombre o esté en la biografía: ' . t_json( t_sent() ) );
}
$ev = t_ask( $NAME, array( 'action' => 'get', 'user' => 'cuenta 22' ) );
check( 'cuenta 22' === ( t_sent()['datos']['perfil']['usuario'] ?? '' ), 'P18: el usuario que es un correo se nombra con su número de cuenta, y con él se encuentra: ' . t_json( t_sent() ) );
$seen = array();
foreach ( array( 21, 22 ) as $id ) {
	$card        = t_card( t_ask( $NAME, array( 'action' => 'app_password_create', 'user' => 'cuenta ' . $id, 'name' => 'Prueba' ) ) );
	$seen[ $id ] = $card ? $card['text'] : '';
	check( $card && false !== strpos( $card['text'], 'su correo, ' . $GLOBALS['users'][ $id ]['email'] ), 'P18: la tarjeta de la persona dice de quién es la cuenta, completo: ' . $seen[ $id ] );
}
check( $seen[21] !== $seen[22], 'P18: dos personas distintas, dos tarjetas distintas' );
$ev = t_ask( $NAME, array( 'action' => 'update', 'user' => 'cuenta 22', 'set' => array( 'display_name' => 'Otro' ) ) );
check( ! t_card( $ev ) && false === strpos( t_error( $ev ), 'juana.perez@' ) && false !== strpos( t_error( $ev ), '«alias»' ), 'P18: el error de las combinaciones tampoco lo dice: ' . t_error( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'user' => 'cuenta 22', 'set' => array( 'nickname' => 'Juanita', 'display_name' => 'usuario' ) ) );
t_yes( $ev );
check( 'Juanita' === ( $GLOBALS['users'][22]['meta']['nickname'] ?? '' ) && false === strpos( t_json( t_sent() ), 'juana.perez@' ), 'P18: el resultado de un cambio, tapado: ' . t_json( t_sent() ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'user' => 'cuenta 22', 'set' => array( 'bio' => 'Escríbeme a ' . Digitalisimo_AI_Users::masked_email( 'juana.perez@correo.test', get_user_by( 'id', 22 ) ) . ', contesto muy pronto.' ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'se pierde el de verdad' ), 'P18: la biografía leída tapada no se guarda tapada encima de la de verdad: ' . t_error( $ev ) );
$GLOBALS['users'] = unserialize( $before );

/* ---------------- P19: «cuenta N» si otra persona se llama justo así ---------------- */
$before = serialize( $GLOBALS['users'] );
$GLOBALS['users'][22] = array_merge( $GLOBALS['users'][2], array( 'name' => 'Juana', 'login' => 'juana.perez@correo.test', 'email' => 'juana.perez@correo.test' ) );
$GLOBALS['users'][23] = array_merge( $GLOBALS['users'][2], array( 'name' => 'Cuenta 22', 'login' => 'pedro', 'email' => 'pedro@correo.test' ) );
$ev = t_ask( $NAME, array( 'action' => 'app_password_create', 'user' => 'cuenta 22', 'name' => 'Prueba' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'pedro' ) && false !== strpos( t_error( $ev ), 'Juana' ), 'P19: dos personas a las que les queda «cuenta 22»: se pregunta: ' . t_error( $ev ) );
check( false !== strpos( t_error( $ev ), '«@cuenta 22»' ), 'P19: y se dice cómo nombrar a la 22 sin duda: ' . t_error( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'app_password_create', 'user' => '@cuenta 22', 'name' => 'Prueba' ) );
check( t_card( $ev ) && false !== strpos( t_card( $ev )['text'], 'juana.perez@correo.test' ), 'P19: «@cuenta 22» es la 22: ' . t_error( $ev ) );
$GLOBALS['users'][23]['name'] = 'Cuenta 977';
$ev = t_ask( $NAME, array( 'action' => 'app_password_create', 'user' => '@cuenta 977', 'name' => 'Prueba' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'número 977' ), 'P19: con @ y sin nadie con ese número, no se toma a quien se llama así: ' . t_json( t_card( $ev ) ) . t_error( $ev ) );
$GLOBALS['users'][23]['name'] = 'Cuenta 221';
$ev = t_ask( $NAME, array( 'action' => 'app_password_create', 'user' => 'cuenta 22', 'name' => 'Prueba' ) );
check( t_card( $ev ) && false !== strpos( t_card( $ev )['text'], 'juana.perez@correo.test' ), 'P19: si sólo se parece, es la 22: ' . t_error( $ev ) );
$GLOBALS['users'] = unserialize( $before );

if ( ! empty( $GLOBALS['fallas'] ) ) {
	echo 'FALLARON ' . $GLOBALS['fallas'] . " comprobaciones.\n";
	exit( 1 );
}
echo "Asistente IA, perfil y contraseñas de aplicación: $checks comprobaciones correctas.\n";
