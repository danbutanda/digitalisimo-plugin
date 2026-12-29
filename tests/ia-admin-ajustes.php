<?php
/**
 * IA Tools · el Asistente cambia los demás ajustes de WordPress (`digitalisimo-ia/admin-settings`; mandato del dueño del
 * 2026-12-27, D-0072). Sin WordPress y con el modelo simulado:
 *   A1  va en el grupo a pedido «ajustes» (no viaja en cada petición), el MCP del sitio la ofrece y su prefijo de
 *       errores cuenta como «no se aplicó» sólo en los 4xx;
 *   A2  get y options sólo leen: los valores por pantalla, las claves con sus valores válidos; de las listas de
 *       comentarios no salen correos ni direcciones IP;
 *   A3  un cambio sencillo: tarjeta derivada de la diferencia, nada antes de «Sí», deshacer deja todo idéntico (también
 *       la opción que no existía);
 *   A4  un valor igual al de hoy no cambia nada y no sale en la tarjeta;
 *   A5  claves y valores desconocidos se rechazan diciendo lo válido; una contraseña nunca pasa;
 *   A6  el correo de administración queda pendiente con el mensaje de confirmación de WordPress; deshacer lo cancela;
 *   A7  abrir el registro y un rol con poder piden casilla: SIN marcarla no pasa nada;
 *   A8  la dirección del sitio: fijada por constante se dice; si la nueva no responde como este sitio se niega; si
 *       responde, casilla; deshacer comprueba la dirección de antes;
 *   A9  listas de moderación y bloqueo: agregar y quitar por palabra; quitar lo que no está es un error;
 *   A10 bases de categoría y etiqueta con casilla; en una red, lo que decide la red se dice;
 *   A11 la página de privacidad por título, con su permiso propio;
 *   A12 la tarjeta va sellada: si algo cambió entre mostrarla y confirmarla, no se escribe;
 *   A13 lo que falla después de escribir es 500 y regresa lo hecho; no deshace si alguien cambió después;
 *   A14 por el MCP externo, lo delicado (también el correo de administración) va en dos pasos;
 *   A17 el buzón para publicar por correo no se lleva su contraseña a otro servidor o cuenta;
 *   A18 deshacer con las mismas reglas del cambio directo;
 *   A19 los registros de cambios se limpian solos y se borran al desinstalar;
 *   A15 el idioma: instalado, sin permiso de descarga, y una descarga que falla no cambia nada.
 * Falla con el código de 91306381 (la herramienta no existe). Uso: php tests/ia-admin-ajustes.php
 */
$admin = array( 'settings' );
require __DIR__ . '/ia-assistant-agent/admin.php';

$GLOBALS['wp_version'] = '7.2';
$GLOBALS['users'][1]['caps'] = array_merge( $GLOBALS['users'][1]['caps'], array( 'manage_privacy_options', 'install_languages' ) );
$GLOBALS['roles'] = array( 'administrator' => array( 'name' => 'Administrator', 'capabilities' => array( 'manage_options' => true, 'edit_posts' => true ) ), 'editor' => array( 'name' => 'Editor', 'capabilities' => array( 'edit_others_posts' => true ) ), 'gerente' => array( 'name' => 'Gerente', 'capabilities' => array( 'edit_others_posts' => true ) ), 'subscriber' => array( 'name' => 'Subscriber', 'capabilities' => array( 'read' => true ) ) );
function get_editable_roles() { return $GLOBALS['roles']; }
function get_role( $slug ) { return isset( $GLOBALS['roles'][ $slug ] ) ? (object) $GLOBALS['roles'][ $slug ] : null; }
function get_available_languages() { return $GLOBALS['languages']; }
function wp_can_install_language_pack() { return ! empty( $GLOBALS['can_install_languages'] ); }
function wp_download_language_pack( $l ) { $GLOBALS['downloads'][] = $l; if ( empty( $GLOBALS['download_ok'] ) ) return false; $GLOBALS['languages'][] = $l; return $l; }
function get_post_format_strings() { return array( 'standard' => 'Estándar', 'aside' => 'Minientrada', 'gallery' => 'Galería' ); }
function get_terms( $a ) { return array_values( $GLOBALS['cats'] ); }
function get_term( $id, $tax = '' ) { return $GLOBALS['cats'][ $id ] ?? null; }
function is_main_site() { return ! empty( $GLOBALS['main_site'] ); }
function is_subdomain_install() { return false; }
// Como el núcleo en lo que importa aquí: números sin signo, listas sin repetidos ni líneas vacías.
function sanitize_option( $o, $v ) {
	if ( in_array( $o, array( 'posts_per_rss', 'comment_max_links', 'users_can_register', 'thumbnail_size_w', 'close_comments_days_old', 'default_category', 'wp_page_for_privacy_policy' ), true ) ) return abs( (int) $v );
	if ( in_array( $o, array( 'moderation_keys', 'disallowed_keys' ), true ) ) return implode( "\n", array_unique( array_filter( array_map( 'trim', explode( "\n", (string) $v ) ) ) ) );
	return $v;
}
// El correo de confirmación del núcleo: deja el pedido en `adminhash` y «manda» el mensaje.
function update_option_new_admin_email( $old, $value ) { if ( get_option( 'admin_email' ) === $value ) return; update_option( 'adminhash', array( 'hash' => md5( $value ), 'newemail' => $value ), false ); $GLOBALS['mails'][] = $value; }
// La red: la dirección contesta como este sitio sólo si está en $GLOBALS['answers'] (con lo que contesta el propio sitio).
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['gets'][] = array( $url, $args );
	$name = (string) parse_url( $url, PHP_URL_HOST );
	$host = parse_url( $url, PHP_URL_SCHEME ) . '://' . $name;
	$path = (string) parse_url( $url, PHP_URL_PATH );
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
	$time = $q[ Digitalisimo_AI_Admin_Settings::PROBE ] ?? '';
	$how  = $GLOBALS['answers'][ $host ] ?? '';
	if ( is_wp_error( $how ) || is_array( $how ) ) return $how;
	if ( 'reescribe' === $how && 0 !== strpos( $path, '/sitio/' ) ) $path = '/sitio' . $path;
	if ( empty( $how ) ) return new WP_Error( 'http_request_failed', 'no responde' );
	if ( 'otro' === $how ) return array( 'code' => 200, 'body' => '<html>Otro sitio</html>' );
	// Como un servidor web: un archivo que existe en una carpeta con WordPress lo atiende él mismo; todo lo demás, el
	// index.php de la raíz (también «/noexiste/wp-login.php»).
	$real = false;
	foreach ( $GLOBALS['folders'] ?? array( '' ) as $folder ) {
		$file = 0 === strpos( $path, $folder . '/' ) ? substr( $path, strlen( $folder ) + 1 ) : 'no';
		if ( 0 === strpos( $file, 'wp-includes/' ) && is_file( ABSPATH . $file ) && 'cambia' === $how ) return array( 'code' => 200, 'body' => 'otra cosa' );
		if ( 0 === strpos( $file, 'wp-includes/' ) && is_file( ABSPATH . $file ) && 'sinarchivos' !== $how ) return array( 'code' => 200, 'body' => file_get_contents( ABSPATH . $file ) );
		if ( 'wp-login.php' === $file || '' === $file ) $real = array( $folder . '/' . ( $file ?: 'index.php' ), ABSPATH . ( $file ?: 'index.php' ) );
	}
	$real = $real ?: array( '/index.php', ABSPATH . 'index.php' );
	list( $option, $at ) = Digitalisimo_AI_Admin_Settings::probe_script( array( 'SCRIPT_NAME' => $real[0], 'SCRIPT_FILENAME' => $real[1] ) );
	if ( method_exists( 'Digitalisimo_AI_Admin_Settings', 'probe_path' ) ) $at = Digitalisimo_AI_Admin_Settings::probe_path( $at, $q[ Digitalisimo_AI_Admin_Settings::PROBE . '_path' ] ?? null );
	// «reenvia»: otro dominio que sólo le pasa la pregunta al sitio real (que la contesta con SU nombre).
	return array( 'code' => 200, 'body' => (string) Digitalisimo_AI_Admin_Settings::probe_body( $time, 'reenvia' === $how ? 'sitio.test' : $name, $option, $at ) );
}
defined( 'WP_USE_THEMES' ) || define( 'WP_USE_THEMES', true );
// Como el núcleo: se guardan con «/» y get_option() las da sin ella (_wp_filter_taxonomy_base()).
class Fake_Rewrite { public function set_category_base( $b ) { $GLOBALS['base_set'][] = $b; update_option( 'category_base', trim( $b, '/' ) ); } public function set_tag_base( $b ) { $GLOBALS['base_set'][] = $b; update_option( 'tag_base', trim( $b, '/' ) ); } public function init() {} }
$GLOBALS['wp_rewrite'] = new Fake_Rewrite();
$GLOBALS['cron'] = array();
function wp_next_scheduled( $hook ) { return $GLOBALS['cron'][ $hook ] ?? false; }
function wp_schedule_event( $time, $every, $hook ) { $GLOBALS['cron'][ $hook ] = $time; return true; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['cron'][ $hook ] ); return 0; }

$GLOBALS['languages']  = array( 'es_MX' );
$GLOBALS['cats']       = array( 1 => (object) array( 'term_id' => 1, 'name' => 'Sin categoría', 'slug' => 'sin-categoria' ), 7 => (object) array( 'term_id' => 7, 'name' => 'Noticias', 'slug' => 'noticias' ), 8 => (object) array( 'term_id' => 8, 'name' => 'Noticias locales', 'slug' => 'noticias-locales' ) );
$GLOBALS['options']    = array_merge( $GLOBALS['options'], array(
	'admin_email' => 'duena@ejemplo.test', 'WPLANG' => 'es_MX', 'users_can_register' => '0', 'default_role' => 'subscriber', 'home' => 'http://sitio.test', 'siteurl' => 'http://sitio.test',
	'default_category' => '1', 'default_post_format' => '0', 'posts_per_rss' => '10', 'rss_use_excerpt' => '0', 'blog_public' => '1', 'ping_sites' => 'http://rpc.pingomatic.com/',
	'default_pingback_flag' => '1', 'default_ping_status' => 'open', 'default_comment_status' => 'open', 'require_name_email' => '1', 'comment_registration' => '', 'close_comments_for_old_posts' => '', 'close_comments_days_old' => '14',
	'show_comments_cookies_opt_in' => '1', 'thread_comments' => '1', 'thread_comments_depth' => '5', 'page_comments' => '', 'comments_per_page' => '50', 'default_comments_page' => 'newest', 'comment_order' => 'asc',
	'comments_notify' => '1', 'moderation_notify' => '1', 'comment_moderation' => '', 'comment_previously_approved' => '1', 'comment_max_links' => '2',
	'moderation_keys' => "casino\nvisitante@correo.test\n203.0.113.7", 'disallowed_keys' => 'apuestas', 'show_avatars' => '1', 'avatar_rating' => 'G', 'avatar_default' => 'mystery',
	'thumbnail_size_w' => '150', 'thumbnail_size_h' => '150', 'thumbnail_crop' => '1', 'medium_size_w' => '300', 'medium_size_h' => '300', 'large_size_w' => '1024', 'large_size_h' => '1024', 'uploads_use_yearmonth_folders' => '1',
	'permalink_structure' => '/%postname%/', 'category_base' => '', 'tag_base' => '', 'wp_page_for_privacy_policy' => '0',
) );
$GLOBALS['posts'][40] = new WP_Post( array( 'ID' => 40, 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Aviso de privacidad', 'post_modified_gmt' => '2026-01-01 00:00:00' ) );
$GLOBALS['posts'][41] = new WP_Post( array( 'ID' => 41, 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Aviso de privacidad nuevo', 'post_modified_gmt' => '2026-01-02 00:00:00' ) );
Digitalisimo_AI_Assistant_Ability::init();
Digitalisimo_AI_Assistant_Ability::register();
$T    = 'Digitalisimo_AI_Assistant_Tools';
$S    = 'Digitalisimo_AI_Admin_Settings';
$AB   = 'digitalisimo-ia/admin-settings';
$NAME = 'digitalisimo-ia-admin-settings';
// Cada mensaje es otra petición: las direcciones ya comprobadas se olvidan.
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre ) { if ( class_exists( 'Digitalisimo_AI_Admin_Settings' ) ) Digitalisimo_AI_Admin_Settings::reset(); return $pre; } );
$opt  = function ( $k ) { return $GLOBALS['options'][ $k ] ?? null; };
$snap = function () { $o = $GLOBALS['options']; foreach ( array_keys( $o ) as $k ) if ( 0 === strpos( $k, 'digitalisimo_' ) || 0 === strpos( $k, '_' ) ) unset( $o[ $k ] ); return $o; };

/* ---------------- A1: grupo a pedido, MCP y prefijo de errores ---------------- */
$catalog = $T::catalog();
check( isset( $catalog[ $AB ] ) && ! isset( $T::offered( $catalog )[ $AB ] ) && isset( $T::offered( $catalog, array( 'ajustes' ) )[ $AB ] ), 'A1: no viaja en cada petición; entra con el grupo «ajustes»' );
check( 'ajustes' === $T::group_of( $AB ) && in_array( $AB, $T::catalog_groups( $catalog )['ajustes'] ?? array(), true ), 'A1: su grupo es «ajustes»' );
check( false !== strpos( $T::more_tool_definition( $T::catalog_groups( $catalog ) )['description'], 'ajustes: los demás ajustes de WordPress' ), 'A1: el catálogo fijo lo dice en una línea' );
check( in_array( 'ajustes', $T::asked_groups( 'cambia los ajustes de los comentarios' ), true ) && array() === $T::asked_groups( 'cambia el título de la página de inicio' ), 'A1: entra solo cuando la persona habla de ajustes, y no con cualquier cosa' );
check( in_array( $AB, Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'A1: el MCP del sitio la ofrece' );
check( $T::not_applied( new WP_Error( 'digitalisimo_ia_admin_settings_value', 'x', array( 'status' => 400 ) ) ) && ! $T::not_applied( new WP_Error( 'digitalisimo_ia_admin_settings_apply_failed', 'x', array( 'status' => 500 ) ) ), 'A1: un 4xx suyo es «no se aplicó»; un 500, no' );
$def = wp_get_ability( $AB );
check( $def && ! isset( $def->get_input_schema()['properties']['seal'] ) && strlen( $def->get_description() ) < 900, 'A1: descripción corta (el detalle lo da options) y sin la huella en el esquema' );

/* ---------------- A2: leer ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'get', 'screen' => 'comentarios' ), '¿cómo están los comentarios?' );
$data = t_sent()['datos']['ajustes']['comentarios'] ?? array();
check( ! t_card( $ev ) && true === ( $data['comments_open'] ?? null ) && 2 === ( $data['max_links'] ?? null ) && 'older' === ( $data['order'] ?? null ) && false === ( $data['hold_all'] ?? null ), 'A2: get de una pantalla, sin tarjeta, con cada valor: ' . t_json( $data ) );
check( array( 'casino' ) === ( $data['moderation']['palabras'] ?? null ) && 3 === ( $data['moderation']['total'] ?? null ) && false === strpos( t_json( t_sent() ), 'visitante@correo.test' ) && false === strpos( t_json( t_sent() ), '203.0.113.7' ), 'A2: de la lista de moderación no salen correos ni direcciones IP: ' . t_json( $data['moderation'] ?? null ) );
$ev   = t_ask( $NAME, array( 'action' => 'get' ), '¿cómo está todo?' );
$all  = t_sent()['datos']['ajustes'] ?? array();
check( array( 'generales', 'escritura', 'lectura', 'comentarios', 'medios', 'enlaces', 'privacidad' ) === array_keys( $all ) && 'd***@ejemplo.test' === ( $all['generales']['admin_email']['actual'] ?? '' ) && 'Sin categoría' === ( $all['escritura']['default_category'] ?? '' ) && 150 === ( $all['medios']['thumb_width'] ?? 0 ), 'A2: get sin pantalla las trae todas' );
$ev   = t_ask( $NAME, array( 'action' => 'options', 'screen' => 'generales' ), '¿qué puedo cambiar?' );
$help = t_sent()['datos']['ajustes']['generales'] ?? array();
check( ! t_card( $ev ) && array( 'gerente', 'suscriptor' ) === ( $help['default_role']['valores'] ?? null ) && 'true o false' === ( $help['anyone_can_register']['valores'] ?? '' ) && false !== strpos( t_json( t_sent() ), 'options-writing.php' ), 'A2: options dice la clave y los valores válidos de cada ajuste: ' . t_json( $help ) );
$ev = t_ask( $NAME, array( 'action' => 'get', 'screen' => 'tienda' ) );
check( false !== strpos( t_error( $ev ), 'generales' ), 'A2: una pantalla que no existe dice cuáles hay: ' . t_error( $ev ) );

/* ---------------- A3: un cambio sencillo y su deshacer ---------------- */
unset( $GLOBALS['options']['comment_registration'] );
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'comment_registration' => true, 'feed_items' => 20, 'feed_shows' => 'excerpt', 'comments_open' => false ) ), 'ajusta los comentarios y el feed' );
$card   = t_card( $ev );
check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'A3: un cambio sencillo va a la tarjeta, sin casilla y con deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Las entradas que lleva el feed: 20 (antes: 10). De cada entrada, el feed muestra sólo un resumen (antes: el texto completo). Las entradas nuevas ya no van a aceptar comentarios (las que ya existen no cambian). Sólo va a poder comentar quien tenga cuenta en tu sitio y haya entrado.' === $card['text'], 'A3: la tarjeta dice cada cambio, en llano: ' . ( $card['text'] ?? '' ) );
check( $before === $snap(), 'A3: antes de «Sí» no cambia nada' );
$step = t_yes( $ev );
check( 'ok' === ( $step['status'] ?? '' ) && '1' === $opt( 'comment_registration' ) && '20' === (string) $opt( 'posts_per_rss' ) && '1' === $opt( 'rss_use_excerpt' ) && 'closed' === $opt( 'default_comment_status' ), 'A3: con «Sí» quedan guardados: ' . t_json( $step ) );
$change = t_sent()['datos']['change_id'] ?? '';
$ev     = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ), 'deshazlo' );
$card   = t_card( $ev );
check( $card && false === $card['undo'] && 0 === strpos( $card['text'], 'Voy a dejar como estaba antes de mi cambio: Las entradas que lleva el feed: 10 (antes: 20).' ), 'A3: la tarjeta de deshacer dice a qué vuelve: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( $before === $snap(), 'A3: deshacer deja todo idéntico, también la opción que no existía: ' . t_json( array_diff_assoc( array_map( 'strval', $snap() ), array_map( 'strval', $before ) ) ) );
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'ya se deshizo' ), 'A3: no se deshace dos veces' );

/* ---------------- A4: igual al valor de hoy ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'feed_items' => 10, 'comments_open' => true ) ) );
check( ! t_card( $ev ) && 'ok' === t_status( $ev ) && false !== strpos( t_json( t_sent() ), 'ya está así' ), 'A4: pedir lo que ya está no cambia nada ni es una falla: ' . t_json( t_sent() ) );
$ev   = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'feed_items' => 10, 'max_links' => 5 ) ) );
$card = t_card( $ev );
check( $card && 'Los enlaces con los que un comentario se va a revisión: 5 (antes: 2).' === $card['text'], 'A4: de dos pedidos, la tarjeta sólo nombra el que cambia: ' . ( $card['text'] ?? '' ) );

/* ---------------- A5: claves y valores desconocidos ---------------- */
$before = $snap();
foreach ( array(
	'una clave de ajuste que no existe'  => array( array( 'action' => 'update', 'set' => array( 'blogname' => 'Otro' ) ), 'feed_items' ),
	'una clave suelta en la entrada'      => array( array( 'action' => 'update', 'set' => array( 'feed_items' => 5 ), 'force' => true ), 'action, change_id, screen y set' ),
	'un número fuera de rango'            => array( array( 'action' => 'update', 'set' => array( 'thread_depth' => 40 ) ), 'de 2 a 10' ),
	'un valor que no es de la lista'      => array( array( 'action' => 'update', 'set' => array( 'avatar_rating' => 'ZZ' ) ), 'G, PG, R o X' ),
	'un sí o no que no lo es'             => array( array( 'action' => 'update', 'set' => array( 'avatars' => 'quizá' ) ), 'true o false' ),
	'una contraseña'                      => array( array( 'action' => 'update', 'set' => array( 'mail_password' => 'x' ) ), 'no pasan por el chat' ),
	'un rol que no existe'                => array( array( 'action' => 'update', 'set' => array( 'default_role' => 'jefe' ) ), 'gerente y suscriptor' ),
	'sin set'                             => array( array( 'action' => 'update' ), 'Falta qué ajuste' ),
	'una acción que no existe'            => array( array( 'action' => 'reset' ), 'get, options, update o undo' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( ! t_card( $ev ) && 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), $case[1] ) && $before === $snap(), 'A5: ' . $what . ' se rechaza diciendo lo válido, sin tarjeta: ' . t_error( $ev ) );
}

/* ---------------- A6: correo de administración ---------------- */
$GLOBALS['mails'] = array();
$ev   = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'admin_email' => 'nueva@ejemplo.test' ) ), 'cambia el correo de administración' );
$card = t_card( $ev );
check( $card && false === $card['ack'] && false !== strpos( $card['text'], 'sea «nueva@ejemplo.test» (hoy: «duena@ejemplo.test»)' ) && in_array( array( 'Correo de hoy', 'duena@ejemplo.test' ), $card['details'], true ) && false !== strpos( $card['text'], 'hasta que alguien abra el enlace' ), 'A6: la tarjeta dice que el cambio espera el enlace del mensaje: ' . ( $card['text'] ?? '' ) );
check( array() === $GLOBALS['mails'] && null === $opt( 'adminhash' ), 'A6: antes de «Sí», ni pedido ni mensaje' );
t_yes( $ev );
$change = t_sent()['datos']['change_id'] ?? '';
check( array( 'nueva@ejemplo.test' ) === $GLOBALS['mails'] && 'nueva@ejemplo.test' === ( $opt( 'adminhash' )['newemail'] ?? '' ) && 'duena@ejemplo.test' === $opt( 'admin_email' ), 'A6: queda pendiente con el mensaje de WordPress; el correo de hoy sigue' );
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'admin_email' => 'nueva@ejemplo.test' ) ) );
check( ! t_card( $ev ) && false !== strpos( t_json( t_sent() ), 'ya está así' ) && 1 === count( $GLOBALS['mails'] ), 'A6: pedir el que ya está pendiente no manda otro mensaje' );
$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'cancelar el cambio del correo de administración a «nueva@ejemplo.test»' ), 'A6: deshacer es cancelar el pedido: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( null === $opt( 'adminhash' ) && null === $opt( 'new_admin_email' ) && 'duena@ejemplo.test' === $opt( 'admin_email' ), 'A6: el pedido se cancela como en la pantalla de Ajustes' );
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'admin_email' => 'no-es-correo' ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'no es válido' ), 'A6: un correo mal escrito no pasa' );

/* ---------------- A7: registro abierto y rol con poder ---------------- */
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'anyone_can_register' => true ) ), 'abre el registro' );
$card   = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['ack'] && 'Sí, entiendo que cualquiera va a poder crear una cuenta en mi sitio.' === $card['ack_label'] && false !== strpos( $card['text'], 'con el permiso de suscriptor' ), 'A7: abrir el registro es un cambio importante con casilla: ' . t_json( $card ) );
$res = t_unchecked( $ev );
check( is_wp_error( $res ) && $before === $snap(), 'A7: SIN marcar la casilla no pasa nada' );
t_yes( $ev );
check( '1' === (string) $opt( 'users_can_register' ), 'A7: con la casilla, queda abierto' );
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'default_role' => 'administrador' ) ), 'que entren como administradores' );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'WordPress no deja que las cuentas nuevas entren con el permiso de administrador' ) && false !== strpos( t_error( $ev ), 'gerente y suscriptor' ) && $before === $snap(), 'A7: administrador (o editor) para las cuentas nuevas se niega, como en la pantalla de WordPress: ' . t_error( $ev ) );
$ev     = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'default_role' => 'gerente' ) ), 'que entren como gerentes' );
$card   = t_card( $ev );
check( $card && true === $card['ack'] && false !== strpos( $card['text'], 'con el permiso de gerente (antes: suscriptor)' ) && false !== strpos( $card['text'], '¡Ojo! Ese permiso deja cambiar cosas de tu sitio' ), 'A7: un rol con poder por omisión avisa fuerte y pide casilla: ' . ( $card['text'] ?? '' ) );
check( is_wp_error( t_unchecked( $ev ) ) && $before === $snap(), 'A7: SIN marcar la casilla el rol no cambia' );
// El permiso que la tarjeta de «abrir el registro» dijo va sellado: si cambia antes del «Sí», no se abre.
$GLOBALS['options']['users_can_register'] = '0';
$ev   = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'anyone_can_register' => true ) ) );
$GLOBALS['options']['default_role'] = 'gerente';
$step = t_yes( $ev );
check( 'error' === ( $step['status'] ?? '' ) && '0' === (string) $opt( 'users_can_register' ), 'A7: si el permiso de las cuentas nuevas cambió después de la tarjeta, el registro no se abre: ' . t_json( $step ) );
$GLOBALS['options']['default_role'] = 'subscriber';
$ev   = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'anyone_can_register' => true, 'default_role' => 'gerente' ) ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'Cada cuenta nueva entra con el permiso de gerente' ) && false === strpos( $card['text'], 'entra con el permiso de suscriptor' ), 'A7: pedidos juntos, la tarjeta dice el permiso que va a quedar: ' . ( $card['text'] ?? '' ) );
$GLOBALS['options']['users_can_register'] = '0';

/* ---------------- A8: la dirección del sitio ---------------- */
$GLOBALS['answers'] = array();
$GLOBALS['gets']    = array();
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'site_address' => 'https://nuevo.test/' ) ), 'cambia mi dominio' );
$card   = t_card( $ev );
check( $card && true === $card['ack'] && false !== strpos( $card['text'], 'va a ser «https://nuevo.test» (antes: «http://sitio.test»). Al confirmar, primero compruebo que tu sitio responde en esa dirección; si no responde, no cambio nada.' ) && false !== strpos( $card['text'], 'pueden dejar de abrir' ) && 'Sí, entiendo que mi sitio podría dejar de abrir.' === $card['ack_label'], 'A8: la tarjeta enseña la dirección entera y dice que se comprueba al confirmar: ' . ( $card['text'] ?? '' ) );
check( array() === $GLOBALS['gets'], 'A8: antes del «Sí» el servidor NO pide ninguna dirección (ni la que diga el modelo): ' . t_json( $GLOBALS['gets'] ) );
check( is_wp_error( t_unchecked( $ev ) ) && $before === $snap() && array() === $GLOBALS['gets'], 'A8: SIN marcar la casilla la dirección no cambia ni se pide' );
$step = t_yes( $ev );
check( 'error' === ( $step['status'] ?? '' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'no me contestó este sitio' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'Primero hay que lograr' ) && $before === $snap(), 'A8: si la dirección nueva no responde, se niega y dice cómo: ' . t_json( $step ) );
$last = end( $GLOBALS['gets'] );
check( is_array( $last ) && 0 === strpos( $last[0], 'https://nuevo.test/?' . $S::PROBE . '=' ) && 0 === $last[1]['redirection'] && true === $last[1]['sslverify'] && true === ( $last[1]['reject_unsafe_urls'] ?? false ), 'A8: la comprobación pide la portada de la dirección nueva, sin seguir redirecciones, verificando su certificado y sin salir a direcciones internas' );
foreach ( array( 'otro' => 'contesta OTRO sitio', 'reenvia' => 'otro dominio sólo reenvía la pregunta al sitio real' ) as $how => $what ) {
	$GLOBALS['answers']['https://nuevo.test'] = $how;
	$ev   = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'site_address' => 'https://nuevo.test' ) ) );
	$step = t_yes( $ev );
	check( 'error' === ( $step['status'] ?? '' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'no me contestó este sitio' ) && $before === $snap(), 'A8: si ' . $what . ', también se niega' );
}
$GLOBALS['answers']['https://nuevo.test'] = true;
$ev   = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'site_address' => 'https://nuevo.test', 'wordpress_address' => 'https://nuevo.test' ) ) );
$card = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['ack'], 'A8: las dos direcciones, tarjeta con casilla' );
t_yes( $ev );
$change = t_sent()['datos']['change_id'] ?? '';
check( (bool) array_filter( $GLOBALS['gets'], function ( $g ) { return 0 === strpos( $g[0], 'https://nuevo.test/wp-login.php?' ); } ), 'A8: la dirección de WordPress se comprueba en su wp-login.php' );
check( 'https://nuevo.test' === $opt( 'home' ) && 'https://nuevo.test' === $opt( 'siteurl' ) && ! empty( $opt( Digitalisimo_AI_Site_Settings::FLUSH ) ), 'A8: con la casilla y si responde, quedan las dos direcciones y las reglas se regeneran en la petición siguiente' );
$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ) );
check( t_card( $ev ) && true === t_card( $ev )['ack'], 'A8: deshacer va con su casilla' );
$step = t_yes( $ev );
check( 'error' === ( $step['status'] ?? '' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'no me contestó este sitio' ) && 'https://nuevo.test' === $opt( 'home' ), 'A8: no deshace si la dirección de antes ya no abre este sitio' );
$GLOBALS['answers']['http://sitio.test'] = true;
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ) );
t_yes( $ev );
check( 'http://sitio.test' === $opt( 'home' ) && 'http://sitio.test' === $opt( 'siteurl' ), 'A8: si la de antes responde, vuelven las dos' );
// La dirección de WordPress en una carpeta que no existe: contesta el index.php de la raíz, y no vale.
foreach ( array(
	'una carpeta que no existe'               => array( 'https://nuevo.test/noexiste', true, array( '' ) ),
	'una dirección sin los archivos de WordPress' => array( 'https://nuevo.test', 'sinarchivos', array( '' ) ),
	'la raíz, si WordPress está en una carpeta' => array( 'https://nuevo.test', true, array( '/wp' ) ),
) as $what => $case ) {
	$GLOBALS['answers']['https://nuevo.test'] = $case[1];
	$GLOBALS['folders'] = $case[2];
	$step = t_yes( t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'wordpress_address' => $case[0] ) ) ) );
	check( 'error' === ( $step['status'] ?? '' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'no me contestó este sitio' ) && 'http://sitio.test' === $opt( 'siteurl' ), 'A8: ' . $what . ' no pasa como dirección de WordPress: ' . t_json( $step ) );
}
$GLOBALS['answers']['https://nuevo.test'] = true;
$step = t_yes( t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'wordpress_address' => 'https://nuevo.test/wp' ) ) ) );
check( 'ok' === ( $step['status'] ?? '' ) && 'https://nuevo.test/wp' === $opt( 'siteurl' ), 'A8: y si de verdad está en esa carpeta, sí: ' . t_json( $step ) );
$GLOBALS['options']['siteurl'] = 'http://sitio.test';
// La raíz del dominio reescrita a la carpeta de WordPress («/wp-login.php» lo atiende «/sitio/wp-login.php»): es buena.
$GLOBALS['answers']['https://nuevo.test'] = 'reescribe';
$GLOBALS['folders'] = array( '/sitio' );
$GLOBALS['gets']    = array();
$step = t_yes( t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'site_address' => 'https://nuevo.test', 'wordpress_address' => 'https://nuevo.test' ) ) ) );
check( 'ok' === ( $step['status'] ?? '' ) && 'https://nuevo.test' === $opt( 'home' ) && 'https://nuevo.test' === $opt( 'siteurl' ), 'A8: la raíz reescrita a la carpeta de WordPress pasa: ' . t_json( $step ) );
$file = array_values( array_filter( $GLOBALS['gets'], function ( $g ) { return false !== strpos( $g[0], '/wp-includes/' ); } ) );
check( $file && preg_match( '/\?ver=\d{9,}$/', $file[0][0] ), 'A8: el archivo de wp-includes se pide con un parámetro único: ' . t_json( array_column( $file, 0 ) ) );
$GLOBALS['options']['siteurl'] = 'http://sitio.test';
$GLOBALS['options']['home']    = 'http://sitio.test';
$step = t_yes( t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'wordpress_address' => 'https://nuevo.test/noexiste' ) ) ) );
check( 'error' === ( $step['status'] ?? '' ) && 'http://sitio.test' === $opt( 'siteurl' ), 'A8: y así tampoco pasa una carpeta que no existe: ' . t_json( $step ) );
$GLOBALS['folders'] = array( '' );
// El error dice qué comprobación falló y qué hacer.
foreach ( array(
	'certificado'      => array( new WP_Error( 'http_request_failed', 'cURL error 60: SSL certificate problem' ), 'su certificado de seguridad (https) no es válido' ),
	'dominio'          => array( new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host' ), 'revisa su DNS' ),
	'tardanza'         => array( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ), 'tardó demasiado' ),
	'redirección'      => array( array( 'code' => 301, 'body' => '', 'headers' => array( 'location' => 'https://www.nuevo.test/x?clave=1' ) ), 'manda a otra dirección («https://www.nuevo.test/x») en lugar de contestar' ),
	'bloqueo'          => array( array( 'code' => 403, 'body' => '' ), 'contestó con el error 403: algo la bloquea' ),
	'otra página'      => array( 'otro', 'contestó otra página, no este WordPress' ),
	'archivos'         => array( 'sinarchivos', 'wp-includes/' ),
	'archivos, cambiados' => array( 'cambia', 'no llega igual al de este sitio' ),
) as $what => $case ) {
	$GLOBALS['answers']['https://nuevo.test'] = $case[0];
	$step = t_yes( t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'wordpress_address' => 'https://nuevo.test' ) ) ) );
	check( 'error' === ( $step['status'] ?? '' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), $case[1] ) && 'http://sitio.test' === $opt( 'siteurl' ), 'A8: el error dice qué falló (' . $what . '): ' . t_json( $step ) );
}
check( '/wp-login.php' === $S::probe_path( '/sitio/wp-login.php', '/wp-login.php' ) && '' === $S::probe_path( '/wp-login.php', '/noexiste/wp-login.php' ) && '' === $S::probe_path( '/', '/noexiste/' ) && '/a/wp-login.php' === $S::probe_path( '/a/wp-login.php' ) && '' === $S::probe_path( '', '/' ) && '' === $S::probe_path( '/wp-login.php', 'wp-login.php' ), 'A8: se firma la ruta pedida sólo si el archivo que corrió está en ella' );
$GLOBALS['answers']['https://nuevo.test'] = true;
unset( $GLOBALS['folders'] );
$now = (string) time();
check( null === $S::probe_body( $now, 'sitio.test', 'siteurl', '' ) && null === $S::probe_body( $now, 'sitio.test', 'otra', '/' ) && $S::probe_body( $now, 'sitio.test', 'siteurl', '/a/wp-login.php' ) !== $S::probe_body( $now, 'sitio.test', 'siteurl', '/wp-login.php' ) && $S::probe_body( $now, 'sitio.test', 'home', '/' ) !== $S::probe_body( $now, 'sitio.test', 'siteurl', '/' ), 'A8: la huella lleva la dirección que se comprueba y su ruta' );
check( array( '', '' ) === $S::probe_script( array( 'SCRIPT_NAME' => '/noexiste/wp-login.php', 'SCRIPT_FILENAME' => ABSPATH . 'index.php' ) ) && array( '', '' ) === $S::probe_script( array() ), 'A8: el archivo que corre manda, no la ruta pedida' );
foreach ( array( 'sin protocolo' => 'nuevo.test', 'con parámetros' => 'https://nuevo.test/?a=1', 'otro protocolo' => 'ftp://nuevo.test' ) as $what => $bad ) {
	$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'site_address' => $bad ) ) );
	check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'va completa' ), 'A8: una dirección ' . $what . ' no pasa' );
}
check( null === $S::probe_body( (string) ( time() - 4000 ), 'sitio.test' ) && null === $S::probe_body( 'abc', 'sitio.test' ) && null === $S::probe_body( (string) time(), '' ) && 64 === strlen( (string) $S::probe_body( (string) time(), 'sitio.test' ) ) && $S::probe_body( (string) time(), 'sitio.test' ) !== $S::probe_body( (string) time(), 'nuevo.test' ), 'A8: el sitio sólo contesta la comprobación de una marca de tiempo reciente, y atada al nombre con que le llegó' );

/* ---------------- A8b: servicios de actualización con el sitio oculto a los buscadores ---------------- */
// Como el núcleo (privacy_ping_filter en option_ping_sites): con el sitio oculto, la lista ni se lee ni se usa.
$GLOBALS['options']['blog_public'] = '0';
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'update_services' => 'https://otro.test/ping' ) ) );
check( ! t_card( $ev ) && 'blocked' === t_status( $ev ) && $before === $snap(), 'A8b: con el sitio oculto a los buscadores los servicios de actualización no se cambian (WordPress no deja leerlos ni usarlos): ' . t_json( t_sent() ) );
$GLOBALS['options']['blog_public'] = '1';

/* ---------------- A9: listas de moderación y de bloqueo ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'moderation_add' => array( 'ruleta', 'Casino' ), 'moderation_remove' => array( 'visitante@correo.test' ), 'blocklist_add' => 'criptomonedas, apuestas' ) ), 'ajusta las listas' );
$card = t_card( $ev );
check( $card && 'Voy a agregar a la lista de palabras que mandan un comentario a revisión: «ruleta» y quitar de ella: «visitante@correo.test». Voy a agregar a la lista de palabras que mandan un comentario directo a la papelera: «criptomonedas».' === $card['text'], 'A9: la tarjeta nombra sólo lo que de verdad entra o sale: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( "casino\n203.0.113.7\nruleta" === $opt( 'moderation_keys' ) && "apuestas\ncriptomonedas" === $opt( 'disallowed_keys' ), 'A9: las listas quedan con lo demás intacto: ' . t_json( $opt( 'moderation_keys' ) ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'blocklist_remove' => array( 'no-esta' ) ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'no está en' ), 'A9: quitar lo que no está es un error: ' . t_error( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
t_yes( $ev );
check( "casino\nvisitante@correo.test\n203.0.113.7" === $opt( 'moderation_keys' ) && 'apuestas' === $opt( 'disallowed_keys' ), 'A9: deshacer devuelve las dos listas tal cual' );

/* ---------------- A10: bases de las direcciones y la red ---------------- */
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'category_base' => 'temas' ) ) );
$card   = t_card( $ev );
check( $card && true === $card['ack'] && false !== strpos( $card['text'], 'van a llevar «/temas/» (antes: «/category/»)' ) && 'Sí, entiendo que cambian las direcciones de mis categorías.' === $card['ack_label'], 'A10: la base de categorías cambia direcciones: casilla: ' . ( $card['text'] ?? '' ) );
check( is_wp_error( t_unchecked( $ev ) ) && $before === $snap(), 'A10: SIN marcar la casilla no cambia' );
delete_option( Digitalisimo_AI_Site_Settings::FLUSH );
t_yes( $ev );
check( 'temas' === $opt( 'category_base' ) && array( '/temas' ) === ( $GLOBALS['base_set'] ?? null ) && ! empty( $opt( Digitalisimo_AI_Site_Settings::FLUSH ) ), 'A10: queda guardada y las reglas se regeneran después' );
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'tag_base' => 'wp-admin' ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'carpeta del propio WordPress' ), 'A10: una carpeta de WordPress no sirve de base' );
$GLOBALS['multisite'] = true;
$perm = wp_get_ability( $AB )->check_permissions( array( 'action' => 'update', 'set' => array( 'anyone_can_register' => true ) ) );
check( is_wp_error( $perm ) && 'setting' === $T::reason( $perm ) && 'blocked' === $T::denial( $perm )['status'] && false !== strpos( $perm->get_error_message(), 'quien administra la red' ), 'A10: en una red, el registro lo decide la red y se dice (no es un permiso que falte)' );
$read = $S::execute( array( 'action' => 'get', 'screen' => 'generales' ) );
check( ! isset( $read['ajustes']['generales']['site_address'] ) && isset( $read['ajustes']['generales']['admin_email'] ), 'A10: en una red, get no ofrece lo que no es de este sitio' );
$GLOBALS['main_site'] = true;
$perm = wp_get_ability( $AB )->check_permissions( array( 'action' => 'update', 'set' => array( 'tag_base' => 'marcas' ) ) );
check( is_wp_error( $perm ) && 'setting' === $T::reason( $perm ), 'A10: en el sitio principal de una red por carpetas, las bases las cambia la red' );
$GLOBALS['main_site'] = false;
$GLOBALS['multisite'] = false;

/* ---------------- A11: página de privacidad ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'privacy_page' => 'Aviso de privacidad' ) ) );
check( t_card( $ev ) && 'La página de la política de privacidad de tu sitio va a ser «Aviso de privacidad» (antes: no tenía).' === t_card( $ev )['text'], 'A11: por su título exacto: ' . ( t_card( $ev )['text'] ?? t_error( $ev ) ) );
t_yes( $ev );
check( '40' === (string) $opt( 'wp_page_for_privacy_policy' ), 'A11: queda guardada' );
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'privacy_page' => 'Aviso de privacidad nuevo' ) ) );
check( t_card( $ev ) && false !== strpos( t_card( $ev )['text'], 'está en borrador' ), 'A11: una página en borrador se avisa' );
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'privacy_page' => 'Términos' ) ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'No encontré' ), 'A11: una página que no existe no pasa' );
$GLOBALS['users'][1]['caps'] = array_values( array_diff( $GLOBALS['users'][1]['caps'], array( 'manage_privacy_options' ) ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'privacy_page' => '' ) ) );
check( ! t_card( $ev ) && 'denied' === t_status( $ev ), 'A11: sin el permiso de privacidad, ni tarjeta ni cambio' );
$GLOBALS['users'][1]['caps'][] = 'manage_privacy_options';
$GLOBALS['user'] = 2;
$ev = t_ask( $NAME, array( 'action' => 'get' ) );
check( 'denied' === t_status( $ev ) && false === strpos( t_json( t_sent() ), 'duena@ejemplo.test' ), 'A11: quien no administra el sitio no lee los ajustes' );
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'feed_items' => 3 ) ) );
check( ! t_card( $ev ) && 'denied' === t_status( $ev ) && '10' === (string) $opt( 'posts_per_rss' ), 'A11: ni los cambia' );
$GLOBALS['user'] = 1;

/* ---------------- A12: la tarjeta va sellada ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'per_page' => 20 ) ) );
$conv = Digitalisimo_AI_Assistant_History::get( (int) $ev[0]['id'], 1, true );
$seal = $conv['pending'][0]['card']['server_input']['seal'] ?? '';
check( 64 === strlen( $seal ) && false === strpos( t_json( t_card( $ev ) ), $seal ), 'A12: la tarjeta guarda la huella de lo que mostró (la persona y el modelo no la ven)' );
$GLOBALS['options']['comments_per_page'] = '30'; // Alguien lo cambió mientras la tarjeta esperaba.
$step = t_yes( $ev );
check( 'error' === ( $step['status'] ?? '' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'algo de lo que decía la tarjeta cambió' ) && '30' === $opt( 'comments_per_page' ), 'A12: si algo cambió desde que se mostró, no se escribe: ' . t_json( $step ) );
$GLOBALS['options']['comments_per_page'] = '50';
// Tarjeta con casilla (direcciones de categorías) y otro cambio; alguien hace la parte de la casilla y mueve lo otro:
// lo que se haría ahora ya no pide casilla, pero NO es lo que la tarjeta mostró.
$was  = $opt( 'category_base' );
$ev   = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'category_base' => 'secciones', 'per_page' => 20 ) ) );
check( true === ( t_card( $ev )['ack'] ?? null ), 'A12: una tarjeta con casilla y dos cambios' );
$GLOBALS['options']['category_base']     = '/secciones';
$GLOBALS['options']['comments_per_page'] = '35';
$step = t_yes( $ev );
check( 'error' === ( $step['status'] ?? '' ) && '35' === $opt( 'comments_per_page' ), 'A12: si la parte de la casilla ya la hizo alguien y cambió lo demás, tampoco se escribe: ' . t_json( $step ) );
$GLOBALS['options']['category_base']     = $was;
$GLOBALS['options']['comments_per_page'] = '50';
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'category_base' => 'secciones' ) ) );
$GLOBALS['options']['category_base'] = '/otra';
$step = t_yes( $ev );
check( 'error' === ( $step['status'] ?? '' ) && '/otra' === $opt( 'category_base' ), 'A12: lo que pide casilla también va atado a lo que mostró: ' . t_json( $step ) );
$GLOBALS['options']['category_base'] = '';

/* ---------------- A13: fallas al escribir y cambios posteriores ---------------- */
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'per_page' => 25, 'max_links' => 9 ) ) );
$GLOBALS['fail_option']['comment_max_links'] = true;
$step = t_yes( $ev );
unset( $GLOBALS['fail_option'] );
check( 'unknown' === ( $step['status'] ?? '' ) && $before === $snap() && false !== strpos( (string) ( $step['detail'] ?? '' ), 'quedó como estaba' ), 'A13: si un ajuste no se guarda, lo ya escrito se regresa y se dice (después de escribir nunca es un «no se aplicó»): ' . t_json( $step ) );
$res = $S::execute( array( 'action' => 'update', 'set' => array( 'per_page' => 25, 'max_links' => 9 ) ) );
check( is_array( $res ) && ! empty( $res['change_id'] ), 'A13: una llamada directa (sin tarjeta) aplica' );
$GLOBALS['fail_option']['comments_per_page'] = true;
$fail = $S::execute( array( 'action' => 'undo', 'change_id' => $res['change_id'] ) );
unset( $GLOBALS['fail_option'] );
check( is_wp_error( $fail ) && 500 === $fail->get_error_data()['status'] && ! $T::not_applied( $fail ), 'A13: un deshacer que falla a medias es 500 (nunca «no se aplicó»)' );
$GLOBALS['options']['comment_max_links'] = '9';
$GLOBALS['options']['comments_per_page'] = '33';
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $res['change_id'] ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'alguien cambió los comentarios por página' ), 'A13: no deshace si alguien cambió después: ' . t_error( $ev ) );
$GLOBALS['options']['comment_max_links'] = '2';
$GLOBALS['options']['comments_per_page'] = '50';

/* ---------------- A14: por el MCP externo ---------------- */
$before = $snap();
$first  = t_mcp( $AB, array( 'action' => 'update', 'set' => array( 'anyone_can_register' => true ) ) );
check( Digitalisimo_AI_Confirm::is_pending( $first ) && $before === $snap() && false !== strpos( (string) $first['text'], 'crear su propia cuenta' ), 'A14: por el MCP, lo delicado primero devuelve el aviso y un código, sin hacer nada' );
$second = t_mcp( $AB, array( 'action' => 'update', 'set' => array( 'anyone_can_register' => true ), 'confirm_code' => $first['confirm_code'] ) );
check( is_array( $second ) && ! empty( $second['ok'] ) && '1' === (string) $opt( 'users_can_register' ), 'A14: con el código, se hace' );
$plain = t_mcp( $AB, array( 'action' => 'update', 'set' => array( 'notify_new' => false ) ) );
check( is_array( $plain ) && ! empty( $plain['ok'] ) && '0' === (string) $opt( 'comments_notify' ), 'A14: lo sencillo, en una sola llamada' );
$bad = t_mcp( $AB, array( 'action' => 'update', 'set' => array( 'notify_new' => true ), 'seal' => str_repeat( 'a', 64 ) ) );
check( is_wp_error( $bad ) && 'digitalisimo_ia_admin_settings_changed' === $bad->get_error_code() && '0' === (string) $opt( 'comments_notify' ), 'A14: una huella que no corresponde no escribe' );

// El correo con el que se recupera la entrada: también en dos pasos, aunque en el chat baste su tarjeta.
$first = t_mcp( $AB, array( 'action' => 'update', 'set' => array( 'admin_email' => 'mcp@ejemplo.test' ) ) );
check( Digitalisimo_AI_Confirm::is_pending( $first ) && null === $opt( 'adminhash' ) && false === strpos( t_json( $first ), 'duena@ejemplo.test' ), 'A14: por el MCP, el correo de administración pide el segundo paso y el de hoy va tapado: ' . t_json( $first ) );
$second = t_mcp( $AB, array( 'action' => 'update', 'set' => array( 'admin_email' => 'mcp@ejemplo.test' ), 'confirm_code' => is_array( $first ) ? ( $first['confirm_code'] ?? '' ) : '' ) );
check( is_array( $second ) && ! empty( $second['ok'] ) && 'mcp@ejemplo.test' === ( $opt( 'adminhash' )['newemail'] ?? '' ) && false === strpos( t_json( $second ), 'mcp@ejemplo.test' ), 'A14: con el código se pide, y el resultado va tapado: ' . t_json( $second ) );
check( Digitalisimo_AI_Confirm::is_pending( t_mcp( $AB, array( 'action' => 'undo' ) ) ) && 'mcp@ejemplo.test' === ( $opt( 'adminhash' )['newemail'] ?? '' ), 'A14: cancelarlo por el MCP, también en dos pasos' );
unset( $GLOBALS['options']['adminhash'], $GLOBALS['options']['new_admin_email'] );

/* ---------------- A15: idioma ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'site_language' => 'inglés' ) ) );
check( t_card( $ev ) && 'El idioma de tu sitio va a ser inglés (antes: español de México).' === t_card( $ev )['text'], 'A15: un idioma instalado, por su nombre: ' . ( t_card( $ev )['text'] ?? t_error( $ev ) ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'site_language' => 'fr_FR' ) ) );
check( ! t_card( $ev ) && 'blocked' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'no deja descargar idiomas' ), 'A15: sin poder descargar idiomas, se dice: ' . t_error( $ev ) );
$GLOBALS['can_install_languages'] = true;
$ev   = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'site_language' => 'fr_FR' ) ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'va a ser francés (antes: español de México). Antes lo voy a descargar de WordPress.org.' ) && empty( $GLOBALS['downloads'] ), 'A15: uno que no está se descarga al confirmar, y la tarjeta lo dice' );
$step = t_yes( $ev );
check( 'error' === ( $step['status'] ?? '' ) && array( 'fr_FR' ) === $GLOBALS['downloads'] && 'es_MX' === $opt( 'WPLANG' ), 'A15: si la descarga falla, el idioma no cambia: ' . t_json( $step ) );
$GLOBALS['download_ok'] = true;
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'site_language' => 'fr_FR' ) ) );
t_yes( $ev );
check( 'fr_FR' === $opt( 'WPLANG' ), 'A15: con la descarga hecha, queda el idioma' );

/* ---------------- A16: remates de la revisión ---------------- */
// El pedido de correo que ya esperaba lleva el código de su enlace: no se guarda en el registro, y deshacer no lo revive.
$GLOBALS['options']['new_admin_email'] = 'previa@ejemplo.test';
$GLOBALS['options']['adminhash']       = array( 'hash' => 'h-previa', 'newemail' => 'previa@ejemplo.test' );
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'admin_email' => 'otra@ejemplo.test' ) ) );
t_yes( $ev );
check( 'otra@ejemplo.test' === ( $opt( 'adminhash' )['newemail'] ?? '' ), 'A16: el correo pedido queda pendiente' );
$log = t_json( $opt( 'digitalisimo_ai_admin_settings_changes' ) );
check( false === strpos( $log, 'h-previa' ) && false === strpos( $log, 'adminhash' ) && false === strpos( $log, md5( 'otra@ejemplo.test' ) ), 'A16: el registro no guarda el código de ningún correo pendiente: ' . $log );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( t_card( $ev ) && false !== strpos( t_card( $ev )['text'], 'El otro correo que esperaba antes no vuelve a quedar pendiente' ), 'A16: la tarjeta avisa que el pedido anterior no vuelve: ' . t_json( t_card( $ev ) ) );
t_yes( $ev );
check( null === $opt( 'adminhash' ) && null === $opt( 'new_admin_email' ) && 'duena@ejemplo.test' === $opt( 'admin_email' ), 'A16: deshacer cancela el pedido: ' . t_json( $opt( 'adminhash' ) ) );
unset( $GLOBALS['options']['new_admin_email'], $GLOBALS['options']['adminhash'] );
// Un rango de direcciones IP también es dato de una persona: no sale al modelo.
$GLOBALS['options']['disallowed_keys'] = "apuestas\n203.0.113.0/24\n2001:db8::/32";
t_ask( $NAME, array( 'action' => 'get', 'screen' => 'comentarios' ) );
check( false === strpos( t_json( t_sent() ), '203.0.113' ) && false === strpos( t_json( t_sent() ), '2001:db8' ) && false !== strpos( t_json( t_sent() ), 'apuestas' ), 'A16: los rangos de direcciones IP de las listas tampoco salen: ' . t_json( t_sent()['datos']['blocklist'] ?? null ) );

/* ---------------- A17: el buzón para publicar por correo ---------------- */
$GLOBALS['options'] = array_merge( $GLOBALS['options'], array( 'mailserver_url' => 'mail.ejemplo.test', 'mailserver_login' => 'entradas', 'mailserver_port' => '110', 'mailserver_pass' => 'clave-del-buzon' ) );
foreach ( array( 'mail_server' => 'mail.otro.test', 'mail_login' => 'otra-cuenta' ) as $key => $value ) {
	$GLOBALS['options']['mailserver_pass'] = 'clave-del-buzon';
	$ev   = t_ask( $NAME, array( 'action' => 'update', 'set' => array( $key => $value ) ) );
	$card = t_card( $ev );
	check( $card && true === $card['ack'] && 'Sí, entiendo que hay que escribir otra vez la contraseña del buzón.' === $card['ack_label'] && false !== strpos( $card['text'], 'La contraseña guardada de ese buzón se borra' ) && false === strpos( t_json( $card ), 'clave-del-buzon' ), 'A17: cambiar ' . $key . ' avisa que la contraseña se borra y pide casilla: ' . t_json( $card ?: t_error( $ev ) ) );
	check( is_wp_error( t_unchecked( $ev ) ) && 'clave-del-buzon' === $opt( 'mailserver_pass' ), 'A17: SIN marcar la casilla no se toca nada' );
	$step = t_yes( $ev );
	check( 'ok' === ( $step['status'] ?? '' ) && '' === $opt( 'mailserver_pass' ) && false === strpos( t_json( $GLOBALS['options'] ), 'clave-del-buzon' ), 'A17: con la casilla la contraseña queda vacía y no pasa al registro: ' . t_json( $step ) );
}
$GLOBALS['options']['mailserver_pass'] = 'clave-nueva';
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( t_card( $ev ) && true === t_card( $ev )['ack'], 'A17: deshacer también manda el buzón a otro lado: casilla' );
t_yes( $ev );
check( 'entradas' === $opt( 'mailserver_login' ) && '' === $opt( 'mailserver_pass' ), 'A17: y la contraseña no viaja con él' );
$GLOBALS['options']['mailserver_pass'] = 'clave-del-buzon';
$ev = t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'mail_port' => 995 ) ) );
check( t_card( $ev ) && false === t_card( $ev )['ack'], 'A17: el puerto no cambia a quién se le manda: sin casilla' );
t_yes( $ev );
check( 'clave-del-buzon' === $opt( 'mailserver_pass' ), 'A17: y la contraseña sigue' );
$first = t_mcp( $AB, array( 'action' => 'update', 'set' => array( 'mail_server' => 'mail.tercero.test' ) ) );
check( Digitalisimo_AI_Confirm::is_pending( $first ) && 'clave-del-buzon' === $opt( 'mailserver_pass' ), 'A17: por el MCP, en dos pasos' );

/* ---------------- A18: deshacer con las reglas del cambio directo ---------------- */
$GLOBALS['options']['default_role'] = 'administrator';
t_yes( t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'default_role' => 'suscriptor' ) ) ) );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( 'subscriber' === $opt( 'default_role' ) && ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'WordPress no lo ofrece' ), 'A18: deshacer no vuelve a dar el permiso de administrador a las cuentas nuevas: ' . t_error( $ev ) );
$GLOBALS['options']['default_category'] = '7';
t_yes( t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'default_category' => 'Sin categoría' ) ) ) );
$cat = $GLOBALS['cats'][7];
unset( $GLOBALS['cats'][7] );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'La categoría de antes ya no existe' ), 'A18: ni regresa a una categoría que ya no existe: ' . t_error( $ev ) );
$GLOBALS['cats'][7] = $cat;

/* ---------------- A19: los registros se limpian ---------------- */
$K    = 'digitalisimo_ai_admin_settings_changes';
$rows = $opt( $K );
$GLOBALS['cron'] = array( Digitalisimo_AI_Admin_Tool::PURGE => 1 );
Digitalisimo_AI_Admin_Tool::purge();
check( count( $rows ) === count( $opt( $K ) ) && isset( $GLOBALS['cron'][ Digitalisimo_AI_Admin_Tool::PURGE ] ), 'A19: la limpieza no quita lo reciente' );
$GLOBALS['options'][ $K ][0]['time'] = time() - 400 * 86400;
Digitalisimo_AI_Admin_Tool::purge();
check( count( $rows ) - 1 === count( $opt( $K ) ), 'A19: lo vencido se borra solo, sin que nadie use la herramienta' );
foreach ( array_keys( $GLOBALS['options'][ $K ] ) as $i ) $GLOBALS['options'][ $K ][ $i ]['time'] = time() - 400 * 86400;
Digitalisimo_AI_Admin_Tool::purge();
check( ! isset( $GLOBALS['options'][ $K ] ) && array() === $GLOBALS['cron'], 'A19: sin nada guardado se quitan el registro y su tarea' );
t_yes( t_ask( $NAME, array( 'action' => 'update', 'set' => array( 'max_links' => 9 ) ) ) );
check( isset( $GLOBALS['cron'][ Digitalisimo_AI_Admin_Tool::PURGE ] ) && ! empty( $GLOBALS['hooks'][ Digitalisimo_AI_Admin_Tool::PURGE ] ) && 1 === count( $opt( $K ) ), 'A19: guardar un cambio programa la limpieza' );
foreach ( Digitalisimo_AI_Assistant_Ability::ADMIN_TOOLS as $class ) {
	$name = strtolower( str_replace( 'Digitalisimo_AI_Admin_', '', $class ) );
	$GLOBALS['options'][ 'digitalisimo_ai_admin_' . $name . '_changes' ] = array( 1 );
	check( ! class_exists( $class ) || 'digitalisimo_ai_admin_' . $name . '_changes' === $class::CHANGES, 'A19: el registro de ' . $name . ' se llama como lo borra la desinstalación' );
}
$GLOBALS['options']['otra_opcion'] = 'sigue';
// Y las copias para deshacer cambios de contenido, en la carpeta de subidas.
if ( ! function_exists( 'wp_upload_dir' ) ) { function wp_upload_dir( $time = null, $create = true ) { return array( 'basedir' => $GLOBALS['subidas'] ); } }
if ( ! function_exists( 'wp_delete_file' ) ) { function wp_delete_file( $file ) { return @unlink( $file ); } }
$GLOBALS['subidas'] = sys_get_temp_dir() . '/digi-desinstala-' . uniqid();
mkdir( $GLOBALS['subidas'] . '/digitalisimo-ai-undo/abc', 0777, true );
file_put_contents( $GLOBALS['subidas'] . '/digitalisimo-ai-undo/abc/foto.jpg', 'x' );
file_put_contents( $GLOBALS['subidas'] . '/otra.jpg', 'x' );
$GLOBALS['options']['digitalisimo_ai_content_media_changes'] = array( 1 );
define( 'WP_UNINSTALL_PLUGIN', 'digitalisimo.chatbot/digitalisimo-chatbot.php' );
require $root . '../uninstall.php';
check( array() === preg_grep( '/^digitalisimo_ai_admin_/', array_keys( $GLOBALS['options'] ) ) && array() === $GLOBALS['cron'] && 'sigue' === $opt( 'otra_opcion' ), 'A19: al desinstalar se borran los registros y la tarea' );
check( ! is_dir( $GLOBALS['subidas'] . '/digitalisimo-ai-undo' ) && is_file( $GLOBALS['subidas'] . '/otra.jpg' ) && ! isset( $GLOBALS['options']['digitalisimo_ai_content_media_changes'] ), 'A19: también las copias para deshacer y su registro, y nada más de las subidas' );
@unlink( $GLOBALS['subidas'] . '/otra.jpg' );
@rmdir( $GLOBALS['subidas'] );

echo "Asistente IA, más ajustes de WordPress: $checks comprobaciones correctas.\n";
