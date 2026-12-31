<?php
/**
 * IA Tools · el Asistente usa las Herramientas de WordPress (`digitalisimo-ia/admin-site-tools`; mandato del dueño del
 * 2026-12-27, D-0072): exportar, importar, Salud del sitio y solicitudes de datos personales. Sin WordPress y con el
 * modelo simulado:
 *   H1  va en el grupo a pedido «sistema», el MCP del sitio la ofrece y su prefijo de errores cuenta como «no se
 *       aplicó» sólo en los 4xx;
 *   H2  export sólo lee: cuenta cuánto saldría y da el enlace de WordPress con los parámetros de la pantalla; filtros
 *       por categoría, autor, meses y estado; un tipo o un filtro que no existe dice los válidos; nada se escribe;
 *   H3  import dice qué importador falta (y con qué se instala), cuál está apagado y cuál está listo con su enlace;
 *   H4  site_health por partes: el estado guardado, las pruebas corridas aquí (las de red sólo se nombran y ninguna
 *       petición sale) y la información sin datos privados, claves, rutas, correos ni tamaños;
 *   H5  privacy_requests lista las solicitudes con el correo tapado, por tipo y por estado;
 *   H6  registrar una solicitud: tarjeta con el correo que dio la persona, nada antes de «Sí», el correo de
 *       confirmación sale, se deshace mientras siga pendiente; repetida, correo malo o un correo que no sale;
 *   H7  terminar un borrado: pendiente se niega; confirmada pide casilla, SIN marcarla no se borra nada, y con ella
 *       corren los borradores y queda completada; el resultado dice qué se quitó y qué se conservó, sin el correo;
 *       la tarjeta dice siempre cuál solicitud es (número y fechas) y el correo completo va sólo a «Ver detalles», que
 *       el modelo no ve: dos personas con el mismo correo tapado no se confunden; un borrado largo se retoma;
 *   H8  terminar una exportación: los exportadores página por página, el archivo, el correo con el enlace y completada;
 *       lo que no cabe en una pasada se retoma en la siguiente;
 *   H9  un wp_send_json_error() del núcleo o de un exportador no mata el proceso: sale un 500 con el motivo, sin el
 *       correo, y no queda ningún filtro puesto;
 *   H10 quitar una solicitud pide casilla y no borra datos;
 *   H11 por el MCP externo lo irreversible va en dos pasos, y también registrar una solicitud (manda un correo);
 *       ahí el correo completo no sale ni en los detalles;
 *   H12 permisos: quien no administra no pasa; borrar pide su propio permiso;
 *   H13 claves, acciones y valores desconocidos se rechazan diciendo lo válido, con el prefijo de la herramienta.
 * Falla con el código de 1019e04f (la herramienta no existe). Uso: php tests/ia-admin-herramientas.php
 */
$admin = array( 'site-tools' );
require __DIR__ . '/ia-assistant-agent/admin.php';

/* ---------------- Lo de WordPress que usa esta herramienta ---------------- */
function remove_filter( $hook, $cb, $prio = 10 ) { foreach ( $GLOBALS['hooks'][ $hook ] ?? array() as $i => $have ) if ( $have === $cb ) { unset( $GLOBALS['hooks'][ $hook ][ $i ] ); $GLOBALS['hooks'][ $hook ] = array_values( $GLOBALS['hooks'][ $hook ] ); return true; } return false; }
function has_filter( $hook, $cb = false ) { if ( false === $cb ) return ! empty( $GLOBALS['hooks'][ $hook ] ); return in_array( $cb, $GLOBALS['hooks'][ $hook ] ?? array(), true ) ? 10 : false; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; }
function get_post_stati( $args = array(), $output = 'names' ) { return empty( $args ) ? array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit', 'request-pending', 'request-confirmed', 'request-failed', 'request-completed' ) : array( 'publish', 'future', 'draft', 'pending', 'private' ); }
// Los tipos que se exportan; con `_builtin` false, sólo los propios (como objetos).
function get_post_types( $args = array(), $output = 'names' ) {
	if ( isset( $args['_builtin'] ) && false === $args['_builtin'] ) return array( 'product' => (object) array( 'name' => 'product', 'label' => 'Productos', 'labels' => (object) array( 'singular_name' => 'Producto' ) ) );
	return array( 'post' => 'post', 'page' => 'page', 'attachment' => 'attachment', 'nav_menu_item' => 'nav_menu_item', 'product' => 'product' );
}
function get_users( $a ) {
	$out = array();
	$key = strtolower( trim( (string) ( $a['search'] ?? '' ), '*' ) );
	foreach ( $GLOBALS['users'] as $id => $u ) if ( '' === $key || false !== strpos( strtolower( $u['name'] . ' ' . ( $u['login'] ?? '' ) ), $key ) ) $out[] = (object) array( 'ID' => $id, 'display_name' => $u['name'], 'user_login' => $u['login'] ?? '' );
	return $out;
}
function get_terms( $a ) { return array_values( $GLOBALS['cats'] ); }
// Lo que cuenta WP_Query con los argumentos de la herramienta: tipo, estado, autor, categoría exacta y fechas.
class WP_Query {
	public $found_posts = 0;
	public function __construct( $a = array() ) {
		$GLOBALS['queries'][] = $a;
		foreach ( $GLOBALS['posts'] as $p ) {
			if ( ! in_array( $p->post_type, (array) $a['post_type'], true ) || ! in_array( $p->post_status, (array) $a['post_status'], true ) ) continue;
			if ( isset( $a['author'] ) && (int) ( $p->post_author ?? 0 ) !== (int) $a['author'] ) continue;
			if ( isset( $a['category__in'] ) && ! array_intersect( $a['category__in'], $GLOBALS['post_cats'][ $p->ID ] ?? array() ) ) continue;
			foreach ( $a['date_query'] ?? array() as $d ) {
				if ( ( isset( $d['after'] ) && $p->post_date < $d['after'] ) || ( isset( $d['before'] ) && $p->post_date >= $d['before'] ) ) continue 2;
			}
			$this->found_posts++;
		}
	}
}
function export_wp( $args = array() ) { $GLOBALS['export_calls'][] = $args; }
function get_plugins() { return $GLOBALS['plugins']; }
function is_plugin_active( $file ) { return in_array( $file, $GLOBALS['active_plugins'], true ); }
function get_importers() { return $GLOBALS['wp_importers']; }
// La red, como el núcleo: `pre_http_request` puede contestar antes de que salga la petición.
function wp_remote_get( $url, $args = array() ) { $pre = apply_filters( 'pre_http_request', false, $args, $url ); if ( false !== $pre ) return $pre; $GLOBALS['gets'][] = $url; return array( 'code' => 200, 'body' => '' ); }
class WP_Site_Health {
	private static $one = null;
	public static function get_instance() { if ( null === self::$one ) self::$one = new self(); return self::$one; }
	public static function get_tests() {
		return array(
			'direct' => array(
				'wordpress_version' => array( 'label' => 'Versión de WordPress', 'test' => 'wordpress_version' ),
				'php_version'       => array( 'label' => 'Versión de PHP', 'test' => 'php_version' ),
				'file_uploads'      => array( 'label' => 'Subida de archivos', 'test' => 'file_uploads' ),
				'rest_availability' => array( 'label' => 'Disponibilidad de la API REST', 'test' => 'rest_availability', 'skip_cron' => true ),
				'propia'            => array( 'label' => 'Prueba de un complemento', 'test' => 'test_plugin_health' ),
				'rota'              => array( 'label' => 'Prueba que truena', 'test' => 'test_broken_health' ),
			),
			'async'  => array(
				'dotorg_communication' => array( 'label' => 'Comunicación con WordPress.org', 'test' => 'https://sitio.test/wp-json/wp-site-health/v1/tests/dotorg-communication', 'has_rest' => true, 'async_direct_test' => array( self::get_instance(), 'get_test_dotorg_communication' ) ),
			),
		);
	}
	public function get_test_wordpress_version() { $GLOBALS['ran'][] = 'wordpress'; return array( 'label' => 'Tu versión de WordPress está al día', 'status' => 'good', 'description' => '<p>Bien.</p>' ); }
	// Como wp_check_php_version(): pregunta a WordPress.org.
	public function get_test_php_version() { $GLOBALS['ran'][] = 'php'; wp_remote_get( 'https://api.wordpress.org/core/serve-happy/1.0/' ); return array( 'label' => 'Tu PHP está al día', 'status' => 'good', 'description' => '' ); }
	public function get_test_file_uploads() { $GLOBALS['ran'][] = 'uploads'; echo 'ruido'; return array( 'label' => 'No se pueden subir archivos', 'status' => 'critical', 'description' => '<p>La carpeta <code>/home/cuenta/public_html/wp-content/uploads</code> no deja escribir. Avisa a soporte@hosting.test.</p>' ); }
	public function get_test_rest_availability() { $GLOBALS['ran'][] = 'rest'; return array( 'label' => 'REST', 'status' => 'good' ); }
	public function get_test_dotorg_communication() { $GLOBALS['ran'][] = 'dotorg'; return array( 'label' => 'WordPress.org', 'status' => 'good' ); }
}
function test_plugin_health() { $GLOBALS['ran'][] = 'propia'; return array( 'label' => 'Conviene activar una caché', 'status' => 'recommended', 'description' => '<p>Un <strong>complemento</strong> de caché hace tu sitio más rápido.</p>' ); }
function test_broken_health() { throw new RuntimeException( 'trueno' ); }
class WP_Debug_Data {
	public static function debug_data() {
		// Como get_wp_core(): pregunta a WordPress.org.
		$reply = wp_remote_get( 'https://wordpress.org' );
		return array(
			'wp-core'           => array( 'label' => 'WordPress', 'fields' => array(
				'version'              => array( 'label' => 'Versión', 'value' => '7.2' ),
				'https_status'         => array( 'label' => '¿Usa HTTPS?', 'value' => true ),
				'home_url'             => array( 'label' => 'URL de inicio', 'value' => 'https://sitio.test', 'private' => true ),
				'dotorg_communication' => array( 'label' => 'Comunicación con WordPress.org', 'value' => is_wp_error( $reply ) ? 'No responde WordPress.org en 198.51.100.7' : 'bien' ),
			) ),
			'wp-paths-sizes'    => array( 'label' => 'Carpetas y tamaños', 'fields' => array( 'wordpress_path' => array( 'label' => 'Carpeta de WordPress', 'value' => '/home/cuenta/public_html' ), 'wordpress_size' => array( 'label' => 'Tamaño', 'value' => 'Cargando…' ) ) ),
			'wp-server'         => array( 'label' => 'Servidor', 'fields' => array(
				'php_version' => array( 'label' => 'Versión de PHP', 'value' => '8.3.1' ),
				'tmp'         => array( 'label' => 'Carpeta temporal', 'value' => '/var/lib/php/sessions' ),
				'server_ip'   => array( 'label' => 'Dirección', 'value' => '203.0.113.9' ),
			) ),
			'wp-database'       => array( 'label' => 'Base de datos', 'fields' => array(
				'extension'     => array( 'label' => 'Extensión', 'value' => 'mysqli' ),
				'database_user' => array( 'label' => 'Usuario', 'value' => 'usuario_bd', 'private' => true ),
				'database_host' => array( 'label' => 'Servidor', 'value' => 'bd-interna' ),
				'database_name' => array( 'label' => 'Nombre', 'value' => 'base_sitio' ),
			) ),
			'wp-constants'      => array( 'label' => 'Constantes', 'fields' => array(
				'ABSPATH'        => array( 'label' => 'ABSPATH', 'value' => '/home/cuenta/public_html/', 'private' => true ),
				'WP_CONTENT_DIR' => array( 'label' => 'WP_CONTENT_DIR', 'value' => '/home/cuenta/public_html/wp-content' ),
				'WP_DEBUG'       => array( 'label' => 'WP_DEBUG', 'value' => 'Desactivado' ),
			) ),
			'complemento-pagos' => array( 'label' => 'Pagos', 'fields' => array(
				'api_key' => array( 'label' => 'Llave', 'value' => 'llave-corta-NOSALE' ),
				'webhook' => array( 'label' => 'Firma del aviso', 'value' => 'whsec_ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789' ),
				'owner'   => array( 'label' => 'Titular', 'value' => 'pagos@sitio.test' ),
				'mode'    => array( 'label' => 'Modo', 'value' => 'pruebas' ),
			) ),
			'reservado'         => array( 'label' => 'Reservado', 'private' => true, 'fields' => array( 'x' => array( 'label' => 'x', 'value' => 'TAMPOCOSALE' ) ) ),
		);
	}
}
// Las solicitudes de datos personales, como el núcleo en lo que importa aquí.
function wp_create_user_request( $email = '', $action = '', $data = array(), $status = 'pending' ) {
	if ( ! is_email( $email ) ) return new WP_Error( 'invalid_email', 'Invalid email address.' );
	foreach ( $GLOBALS['posts'] as $p ) if ( 'user_request' === $p->post_type && $p->post_name === $action && $p->post_title === $email && in_array( $p->post_status, array( 'request-pending', 'request-confirmed' ), true ) ) return new WP_Error( 'duplicate_request', 'An incomplete personal data request for this email address already exists.' );
	return wp_insert_post( array( 'post_author' => 0, 'post_name' => $action, 'post_title' => $email, 'post_content' => '[]', 'post_status' => 'request-' . $status, 'post_type' => 'user_request', 'post_date_gmt' => '2026-12-20 10:00:00' ) );
}
function wp_send_user_request( $id ) { if ( ! empty( $GLOBALS['mail_fails'] ) ) return new WP_Error( 'privacy_email_error', 'Unable to send personal data export confirmation email.' ); $GLOBALS['mails'][] = array( 'confirma', get_post( $id )->post_title ); return true; }
// Fuera de una petición AJAX, wp_send_json_error() mata el proceso: aquí, la prueba.
function wp_send_json_error( $data = null ) {
	echo json_encode( array( 'success' => false, 'data' => $data ) );
	if ( apply_filters( 'wp_doing_ajax', false ) ) call_user_func( apply_filters( 'wp_die_ajax_handler', 'test_dies' ), '', '', array( 'response' => null ) );
	test_dies();
}
function test_dies() { while ( ob_get_level() ) ob_end_clean(); echo "FALLA: WordPress «murió» con wp_send_json_error() y se llevó el proceso.\n"; exit( 1 ); }
function _wp_privacy_completed_request( $id ) { update_post_meta( $id, '_wp_user_request_completed_timestamp', 1798000000 ); $GLOBALS['posts'][ $id ]->post_status = 'request-completed'; return $id; }
function wp_privacy_exports_dir() { return $GLOBALS['exports_dir']; }
function wp_privacy_process_personal_data_export_page( $response, $index, $email, $page, $id, $send, $key ) {
	$GLOBALS['export_pages'][] = $key . ':' . $page;
	$request = get_post( $id );
	if ( ! $request || 'export_personal_data' !== $request->post_name ) wp_send_json_error( 'Invalid request ID when merging personal data to export.' );
	$raw = 1 === $index && 1 === $page ? array() : get_post_meta( $id, '_export_data_raw', true );
	$raw = array_merge( is_array( $raw ) ? $raw : array(), $response['data'] );
	update_post_meta( $id, '_export_data_raw', $raw );
	if ( count( apply_filters( 'wp_privacy_personal_data_exporters', array() ) ) !== $index || ! $response['done'] ) return $response;
	delete_post_meta( $id, '_export_data_raw' );
	$GLOBALS['export_items'] = count( $raw );
	do_action( 'wp_privacy_personal_data_export_file', $id );
	if ( $send ) {
		if ( ! empty( $GLOBALS['mail_fails'] ) ) wp_send_json_error( 'Unable to send personal data export email to ' . $email . '.' );
		$GLOBALS['mails'][] = array( 'archivo', $email );
		_wp_privacy_completed_request( $id );
	}
	return $response;
}
function wp_privacy_generate_personal_data_export_file( $id ) { $GLOBALS['files'][] = $id; }
function wp_privacy_process_personal_data_erasure_page( $response, $index, $email, $page, $id ) {
	$request = get_post( $id );
	if ( ! $request || 'remove_personal_data' !== $request->post_name ) wp_send_json_error( 'Invalid request ID when processing personal data to erase.' );
	if ( count( apply_filters( 'wp_privacy_personal_data_erasers', array() ) ) !== $index || ! $response['done'] ) return $response;
	_wp_privacy_completed_request( $id );
	do_action( 'wp_privacy_personal_data_erased', $id );
	return $response;
}
function _wp_privacy_send_erasure_fulfillment_notification( $id ) { $GLOBALS['mails'][] = array( 'borrado', get_post( $id )->post_title ); }

$CAPS = array( 'export', 'import', 'view_site_health_checks', 'export_others_personal_data', 'erase_others_personal_data', 'delete_users' );
$GLOBALS['users'][1]['caps'] = array_merge( $GLOBALS['users'][1]['caps'], $CAPS );
$GLOBALS['cats']             = array( 7 => (object) array( 'term_id' => 7, 'name' => 'Noticias', 'slug' => 'noticias' ), 8 => (object) array( 'term_id' => 8, 'name' => 'Recetas', 'slug' => 'recetas' ) );
$GLOBALS['plugins']          = array( 'otro/otro.php' => array( 'Name' => 'Otro' ) );
$GLOBALS['active_plugins']   = array();
$GLOBALS['wp_importers']     = array();
$GLOBALS['exports_dir']      = rtrim( sys_get_temp_dir(), '/' ) . '/';
$GLOBALS['mails']            = array();
foreach ( array(
	201 => array( 'post', 'publish', 1, '2026-01-15 09:00:00' ),
	202 => array( 'post', 'draft', 2, '2026-02-10 09:00:00' ),
	203 => array( 'post', 'publish', 1, '2026-03-05 09:00:00' ),
	204 => array( 'post', 'auto-draft', 1, '2026-03-06 09:00:00' ),
	205 => array( 'page', 'publish', 1, '2026-02-01 09:00:00' ),
	206 => array( 'attachment', 'inherit', 1, '2026-02-02 09:00:00' ),
	207 => array( 'product', 'publish', 1, '2026-02-03 09:00:00' ),
) as $id => $row ) {
	$GLOBALS['posts'][ $id ] = new WP_Post( array( 'ID' => $id, 'post_type' => $row[0], 'post_status' => $row[1], 'post_author' => $row[2], 'post_date' => $row[3], 'post_title' => 'Contenido ' . $id, 'post_modified_gmt' => $row[3] ) );
}
$GLOBALS['post_cats'] = array( 201 => array( 7 ), 202 => array( 7 ), 203 => array( 8 ) );
// Una solicitud guardada: tipo, estado y correo (el de una persona que no es de la casa).
$request = function ( $id, $type, $status, $email, $day = '2026-12-01 08:00:00' ) {
	$GLOBALS['posts'][ $id ] = new WP_Post( array( 'ID' => $id, 'post_type' => 'user_request', 'post_name' => $type . '_personal_data', 'post_title' => $email, 'post_status' => 'request-' . $status, 'post_author' => 0, 'post_content' => '[]', 'post_date_gmt' => $day, 'post_modified_gmt' => $day ) );
	if ( in_array( $status, array( 'confirmed', 'completed' ), true ) ) $GLOBALS['meta'][ $id ]['_wp_user_request_confirmed_timestamp'] = 1796000000;
	return $id;
};
// Fuera del chat: la petición ya no es del escritorio del Asistente (como un cliente MCP externo, en otra petición).
function t_out( $name, array $input ) {
	$desk = new ReflectionProperty( 'Digitalisimo_AI_Assistant_Context', 'desk' );
	if ( PHP_VERSION_ID < 80100 ) $desk->setAccessible( true );
	$desk->setValue( null, 0 );
	return t_mcp( $name, $input );
}
// Sin marcar la casilla la ruta contesta el error de la casilla, y sólo ése.
$unchecked = function ( array $ev ) { $deny = t_unchecked( $ev ); return is_wp_error( $deny ) && 'digitalisimo_assistant_explicit' === $deny->get_error_code(); };
$when_1 = gmdate( 'd/m/Y H:i', 1796000000 );
$when_2 = gmdate( 'd/m/Y H:i', 1796100000 );
$status = function ( $id ) { return isset( $GLOBALS['posts'][ $id ] ) ? $GLOBALS['posts'][ $id ]->post_status : null; };
$of     = function ( $email, $type ) { $out = array(); foreach ( $GLOBALS['posts'] as $p ) if ( 'user_request' === $p->post_type && $p->post_title === $email && $p->post_name === $type . '_personal_data' ) $out[] = $p->ID; return $out; };
// Lo que hay en el sitio de cada persona: comentarios (los quita el borrador) y pedidos (se conservan).
$GLOBALS['comments'] = array( array( 'visitante@correo.test', 'Buen artículo' ), array( 'visitante@correo.test', 'Gracias' ), array( 'otra@correo.test', 'Hola' ) );
add_filter( 'wp_privacy_personal_data_exporters', function ( $list ) {
	$list['usuario'] = array( 'exporter_friendly_name' => 'Usuario', 'callback' => function ( $email, $page ) { $GLOBALS['exported'][] = 'usuario:' . $page; return array( 'data' => array( array( 'group_id' => 'user', 'item_id' => 'u', 'data' => array() ) ), 'done' => true ); } );
	$list['comentarios'] = array( 'exporter_friendly_name' => 'Comentarios', 'callback' => function ( $email, $page ) {
		$GLOBALS['exported'][] = 'comentarios:' . $page;
		if ( ! empty( $GLOBALS['exporter_dies'] ) ) wp_send_json_error( 'El exportador no pudo leer los comentarios de ' . $email . '.' );
		if ( ! empty( $GLOBALS['exporter_wrong'] ) ) return 'no es un arreglo';
		return array( 'data' => array( array( 'group_id' => 'comments', 'item_id' => 'c' . $page, 'data' => array() ) ), 'done' => $page >= ( $GLOBALS['comment_pages'] ?? 2 ) );
	} );
	return $list;
} );
add_filter( 'wp_privacy_personal_data_erasers', function ( $list ) {
	$list['comentarios'] = array( 'eraser_friendly_name' => 'Comentarios', 'callback' => function ( $email, $page ) {
		$hit = false;
		$GLOBALS['erased'][] = 'comentarios:' . $page;
		foreach ( $GLOBALS['comments'] as $i => $c ) if ( $c[0] === $email ) { $GLOBALS['comments'][ $i ] = array( '', $c[1] ); $hit = true; }
		return array( 'items_removed' => $hit, 'items_retained' => false, 'messages' => array(), 'done' => true );
	} );
	$list['pedidos'] = array( 'eraser_friendly_name' => 'Pedidos', 'callback' => function ( $email, $page ) { $GLOBALS['erased'][] = 'pedidos:' . $page; return array( 'items_removed' => false, 'items_retained' => true, 'messages' => array( 'Un pedido de <b>' . $email . '</b> se conserva por ley.' ), 'done' => $page >= ( $GLOBALS['order_pages'] ?? 1 ) ); } );
	return $list;
} );

Digitalisimo_AI_Assistant_Ability::init();
Digitalisimo_AI_Assistant_Ability::register();
$T    = 'Digitalisimo_AI_Assistant_Tools';
$AB   = 'digitalisimo-ia/admin-site-tools';
$NAME = 'digitalisimo-ia-admin-site-tools';
$ERR  = 'digitalisimo_ia_admin_site_tools_';
$snap = function () { $o = $GLOBALS['options']; foreach ( array_keys( $o ) as $k ) if ( 0 === strpos( $k, 'digitalisimo_' ) || 0 === strpos( $k, '_' ) ) unset( $o[ $k ] ); $posts = array(); foreach ( $GLOBALS['posts'] as $id => $p ) if ( 'digitalisimo_ai_chat' !== $p->post_type ) $posts[ $id ] = (array) $p; $meta = array(); foreach ( $posts as $id => $p ) $meta[ $id ] = $GLOBALS['meta'][ $id ] ?? array(); return array( $o, $posts, $meta, $GLOBALS['comments'], $GLOBALS['mails'] ); };
// Lo último que vio el modelo, como texto (con las diagonales tal cual, para buscar rutas).
$seen = function () { return json_encode( t_sent(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); };
$data = function () { return t_sent()['datos'] ?? array(); };
// Los filtros que la herramienta pone mientras corre algo del núcleo: al terminar no queda ninguno.
$clean = function () { foreach ( array( 'wp_doing_ajax', 'wp_die_ajax_handler', 'pre_http_request', 'wp_privacy_personal_data_export_page', 'wp_privacy_personal_data_export_file', 'wp_privacy_personal_data_erasure_page', 'wp_privacy_personal_data_erased' ) as $hook ) if ( ! empty( $GLOBALS['hooks'][ $hook ] ) ) return false; return true; };

/* ---------------- H1: grupo a pedido, MCP y prefijo de errores ---------------- */
$catalog = $T::catalog();
check( isset( $catalog[ $AB ] ) && ! isset( $T::offered( $catalog )[ $AB ] ) && isset( $T::offered( $catalog, array( 'sistema' ) )[ $AB ] ), 'H1: no viaja en cada petición; entra con el grupo «sistema»' );
check( 'sistema' === $T::group_of( $AB ) && in_array( $AB, $T::catalog_groups( $catalog )['sistema'] ?? array(), true ), 'H1: su grupo es «sistema»' );
check( in_array( 'sistema', $T::asked_groups( 'quiero exportar el contenido de mi sitio' ), true ) && in_array( 'sistema', $T::asked_groups( 'una persona pide que borremos sus datos personales' ), true ), 'H1: entra sola cuando la persona habla de exportar o de datos personales' );
check( in_array( $AB, Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'H1: el MCP del sitio la ofrece' );
check( $T::not_applied( new WP_Error( $ERR . 'value', 'x', array( 'status' => 400 ) ) ) && ! $T::not_applied( new WP_Error( $ERR . 'core_stopped', 'x', array( 'status' => 500 ) ) ), 'H1: un 4xx suyo es «no se aplicó»; un 500, no' );
$def = wp_get_ability( $AB );
check( $def && ! isset( $def->get_input_schema()['properties']['seal'] ) && strlen( $def->get_description() ) < 1100 && true === ( $def->get_meta()['annotations']['destructive'] ?? null ), 'H1: descripción corta, sin la huella en el esquema y anotada como destructiva' );
check( class_exists( 'Digitalisimo_AI_Admin_Site_Tools' ) && array( 'privacy_request_complete', 'privacy_request_remove' ) === Digitalisimo_AI_Admin_Site_Tools::DESTRUCTIVE, 'H1: lo irreversible está en la lista de cambios importantes' );

/* ---------------- H2: exportar ---------------- */
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'export' ), 'quiero bajar todo mi contenido' );
$d      = $data();
check( ! t_card( $ev ) && 'ok' === t_status( $ev ) && 6 === ( $d['cuantos'] ?? null ) && 'todo el contenido' === ( $d['contenido'] ?? '' ) && 'https://sitio.test/wp-admin/export.php?download=true&content=all' === ( $d['enlace'] ?? '' ), 'H2: todo el contenido, sin tarjeta: cuánto sale (sin los borradores automáticos) y el enlace de WordPress: ' . t_json( $d ) );
$ev = t_ask( $NAME, array( 'action' => 'export', 'content' => 'entradas', 'category' => 'noticias', 'author' => 'ana', 'from' => '2026-01', 'to' => '2026-02-20', 'status' => 'publicadas' ), 'las noticias publicadas de Ana de enero y febrero' );
$d  = $data();
check( 1 === ( $d['cuantos'] ?? null ) && 'https://sitio.test/wp-admin/export.php?download=true&content=posts&cat=7&post_author=1&post_start_date=2026-01&post_end_date=2026-02&post_status=publish' === ( $d['enlace'] ?? '' ), 'H2: las entradas con todos sus filtros, con los parámetros que manda la pantalla: ' . t_json( $d ) );
check( array( 'categoria' => 'Noticias', 'autor' => 'Ana Admin', 'desde' => '2026-01', 'hasta' => '2026-02', 'estado' => 'publicado' ) === ( $d['filtros'] ?? null ), 'H2: dice los filtros como los entendió: ' . t_json( $d['filtros'] ?? null ) );
$q = end( $GLOBALS['queries'] );
check( array( 'post' ) === $q['post_type'] && array( 'publish' ) === $q['post_status'] && array( 7 ) === $q['category__in'] && 1 === $q['author'] && '2026-01-01 00:00:00' === $q['date_query'][0]['after'] && '2026-03-01 00:00:00' === $q['date_query'][1]['before'] && false === $q['date_query'][1]['inclusive'], 'H2: cuenta lo mismo que filtra WordPress: el mes final entero y la categoría exacta' );
$ev = t_ask( $NAME, array( 'action' => 'export', 'content' => 'posts' ) );
$d  = $data();
check( 3 === ( $d['cuantos'] ?? null ) && false !== strpos( (string) ( $d['enlace'] ?? '' ), 'content=posts&cat=0&post_author=0&post_start_date=0&post_end_date=0&post_status=0' ), 'H2: sin filtros van en cero, como los deja la pantalla (el núcleo los lee sin comprobar que existan): ' . t_json( $d ) );
$ev = t_ask( $NAME, array( 'action' => 'export', 'content' => 'páginas', 'status' => 'publish' ) );
$d  = $data();
check( 1 === ( $d['cuantos'] ?? null ) && false !== strpos( (string) ( $d['enlace'] ?? '' ), 'content=pages&page_author=0&page_start_date=0&page_end_date=0&page_status=publish' ), 'H2: las páginas llevan sus propios parámetros: ' . t_json( $d ) );
$ev = t_ask( $NAME, array( 'action' => 'export', 'content' => 'media', 'from' => '2026-02' ) );
$d  = $data();
check( 1 === ( $d['cuantos'] ?? null ) && false !== strpos( (string) ( $d['enlace'] ?? '' ), 'content=attachment&attachment_start_date=2026-02&attachment_end_date=0' ), 'H2: los medios, por meses: ' . t_json( $d ) );
$ev = t_ask( $NAME, array( 'action' => 'export', 'content' => 'productos' ) );
$d  = $data();
check( 1 === ( $d['cuantos'] ?? null ) && '«Productos»' === ( $d['contenido'] ?? '' ) && 'https://sitio.test/wp-admin/export.php?download=true&content=product' === ( $d['enlace'] ?? '' ), 'H2: un tipo de contenido propio, por su nombre: ' . t_json( $d ) );
$ev = t_ask( $NAME, array( 'action' => 'export', 'content' => 'posts', 'from' => '2025-01', 'to' => '2025-02' ) );
$d  = $data();
check( 0 === ( $d['cuantos'] ?? null ) && ! isset( $d['enlace'] ) && false !== strpos( (string) ( $d['nota'] ?? '' ), 'no saldría nada' ), 'H2: si no saldría nada, lo dice y no da enlace: ' . t_json( $d ) );
foreach ( array(
	'un tipo de contenido que no existe' => array( array( 'content' => 'recetario' ), 'all (todo), posts (entradas), pages (páginas), media (medios) o product' ),
	'un filtro que no va con ese contenido' => array( array( 'content' => 'pages', 'category' => 'noticias' ), 'author (autor), from (desde qué mes), to (hasta qué mes) y status (estado)' ),
	'un filtro con todo el contenido'    => array( array( 'author' => 'ana' ), 'no hay filtros' ),
	'una categoría que no existe'        => array( array( 'content' => 'posts', 'category' => 'deportes' ), '«Noticias» y «Recetas»' ),
	'un autor que no existe'             => array( array( 'content' => 'posts', 'author' => 'zutano' ), 'No encontré a ninguna persona de tu sitio' ),
	'una fecha que no es un mes'         => array( array( 'content' => 'posts', 'from' => 'ayer' ), 'AAAA-MM' ),
	'los meses al revés'                 => array( array( 'content' => 'posts', 'from' => '2026-03', 'to' => '2026-01' ), 'dalos al revés' ),
	'un estado que no existe'            => array( array( 'content' => 'posts', 'status' => 'roto' ), 'publish (publicado), future (programado), draft (borrador)' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, array( 'action' => 'export' ) + $case[0] );
	check( ! t_card( $ev ) && 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), $case[1] ), 'H2: ' . $what . ' se rechaza diciendo lo válido: ' . t_error( $ev ) );
}
check( $before === $snap() && empty( $GLOBALS['export_calls'] ) && empty( $GLOBALS['files'] ), 'H2: exportar no escribe nada ni arma ningún archivo en el servidor' );

/* ---------------- H3: importar ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'import' ), 'quiero importar un archivo de WordPress' );
$d  = $data();
$wp = $d['importadores'][0] ?? array();
check( ! t_card( $ev ) && 'WordPress' === ( $wp['nombre'] ?? '' ) && 'falta instalarlo' === ( $wp['estado'] ?? '' ) && ! isset( $wp['enlace'] ) && 7 === count( $d['importadores'] ?? array() ), 'H3: sin el importador, dice que falta: ' . t_json( $wp ) );
check( false !== strpos( (string) ( $d['falta'] ?? '' ), '«WordPress Importer» (slug wordpress-importer)' ) && false !== strpos( $d['falta'], 'digitalisimo-ia/plugins, action install' ) && false !== strpos( (string) ( $d['nota'] ?? '' ), 'subir el archivo en el navegador' ), 'H3: dice exactamente qué falta, con qué se instala y que la importación se hace en la pantalla: ' . t_json( $d['falta'] ?? '' ) );
$GLOBALS['plugins']['wordpress-importer/wordpress-importer.php'] = array( 'Name' => 'WordPress Importer' );
t_ask( $NAME, array( 'action' => 'import' ) );
$d = $data();
check( 'instalado pero apagado' === ( $d['importadores'][0]['estado'] ?? '' ) && false !== strpos( (string) ( $d['falta'] ?? '' ), 'action activate' ) && false === strpos( $d['falta'], 'install' ), 'H3: instalado y apagado: sólo falta activarlo: ' . t_json( $d['falta'] ?? '' ) );
$GLOBALS['active_plugins'][] = 'wordpress-importer/wordpress-importer.php';
$GLOBALS['wp_importers']     = array( 'tienda_csv' => array( 'Productos (CSV)', 'Importa <b>productos</b> a tu tienda.', 'x' ) );
t_ask( $NAME, array( 'action' => 'import' ) );
$d    = $data();
$last = end( $d['importadores'] );
check( 'listo' === ( $d['importadores'][0]['estado'] ?? '' ) && 'https://sitio.test/wp-admin/admin.php?import=wordpress' === ( $d['importadores'][0]['enlace'] ?? '' ) && ! isset( $d['falta'] ), 'H3: activo, da el enlace para correrlo y ya no falta nada: ' . t_json( $d['importadores'][0] ?? null ) );
check( 'Productos (CSV)' === ( $last['nombre'] ?? '' ) && 'Importa productos a tu tienda.' === ( $last['trae'] ?? '' ) && 'https://sitio.test/wp-admin/admin.php?import=tienda_csv' === ( $last['enlace'] ?? '' ), 'H3: el importador que registró otro complemento también sale: ' . t_json( $last ) );

/* ---------------- H4: salud del sitio ---------------- */
$GLOBALS['transients']['health-check-site-status-result'] = '{"good":14,"recommended":3,"critical":1}';
$GLOBALS['gets'] = array();
$GLOBALS['ran']  = array();
$ev = t_ask( $NAME, array( 'action' => 'site_health' ), '¿cómo está la salud de mi sitio?' );
$d  = $data();
$tx = $seen();
check( ! t_card( $ev ) && array( 'estado', 'pruebas', 'nota', 'pantalla' ) === array_keys( $d ) && 'debería mejorar' === ( $d['estado']['resumen'] ?? '' ) && 1 === ( $d['estado']['criticas'] ?? 0 ) && 'https://sitio.test/wp-admin/site-health.php' === $d['pantalla'], 'H4: sin parte, el estado guardado y las pruebas: ' . t_json( array_keys( $d ) ) );
$p = $d['pruebas'] ?? array();
check( array( 'Tu versión de WordPress está al día' ) === ( $p['bien'] ?? null ) && 'Conviene activar una caché' === ( $p['recomendadas'][0]['que'] ?? '' ) && 'Un complemento de caché hace tu sitio más rápido.' === ( $p['recomendadas'][0]['detalle'] ?? '' ) && 'No se pueden subir archivos' === ( $p['criticas'][0]['que'] ?? '' ) && '1 críticas, 1 recomendadas y 1 bien' === ( $p['resumen'] ?? '' ), 'H4: las pruebas directas se corren aquí y salen en palabras, sin HTML: ' . t_json( $p ) );
check( array( 'Versión de PHP', 'Disponibilidad de la API REST', 'Prueba que truena', 'Comunicación con WordPress.org' ) === ( $p['se_revisan_en_la_pantalla'] ?? null ) && array( 'wordpress', 'php', 'uploads', 'propia' ) === $GLOBALS['ran'] && array() === $GLOBALS['gets'], 'H4: las que piden red sólo se nombran y ninguna petición sale del servidor: ' . t_json( array( $p['se_revisan_en_la_pantalla'] ?? null, $GLOBALS['ran'], $GLOBALS['gets'] ) ) );
check( false === strpos( $tx, '/home/cuenta' ) && false === strpos( $tx, 'soporte@hosting.test' ) && false !== strpos( $tx, '(una carpeta del servidor)' ) && false === strpos( $tx, 'ruido' ), 'H4: de una prueba no salen rutas del servidor ni correos: ' . t_json( $p['criticas'] ?? null ) );
unset( $GLOBALS['transients']['health-check-site-status-result'] );
t_ask( $NAME, array( 'action' => 'site_health', 'section' => 'status' ) );
$d = $data();
check( array( 'estado', 'pantalla' ) === array_keys( $d ) && false !== strpos( (string) ( $d['estado']['resumen'] ?? '' ), 'todavía no ha guardado un estado' ), 'H4: section status sola; sin estado guardado, lo dice: ' . t_json( $d ) );
$GLOBALS['transients']['health-check-site-status-result'] = '{"good":18,"recommended":2,"critical":0}';
t_ask( $NAME, array( 'action' => 'site_health', 'section' => 'estado' ) );
check( 'bien' === ( $data()['estado']['resumen'] ?? '' ), 'H4: la misma cuenta que la pantalla: sin críticas y con pocas recomendaciones, «bien»' );
$GLOBALS['gets'] = array();
t_ask( $NAME, array( 'action' => 'site_health', 'section' => 'info' ), 'dame la información técnica' );
$d     = $data();
$tx    = $seen();
$parts = array_column( $d['informacion'] ?? array(), 'datos', 'parte' );
check( array( 'wordpress', 'servidor', 'base de datos', 'constantes', 'complemento-pagos' ) === array_keys( $parts ) && array( 'Versión' => '7.2', '¿Usa HTTPS?' => 'sí' ) === $parts['wordpress'] && array( 'Versión de PHP' => '8.3.1' ) === $parts['servidor'] && array( 'Extensión' => 'mysqli' ) === $parts['base de datos'] && array( 'WP_DEBUG' => 'Desactivado' ) === $parts['constantes'] && array( 'Modo' => 'pruebas' ) === $parts['complemento-pagos'], 'H4: la información sale por partes, sólo con lo que no es privado: ' . t_json( $parts ) );
foreach ( array( '/home/cuenta', '/var/lib', 'usuario_bd', 'bd-interna', 'base_sitio', 'NOSALE', 'whsec_', 'pagos@sitio.test', 'TAMPOCOSALE', '198.51.100.7', '203.0.113.9', 'Cargando', 'WordPress.org' ) as $secret ) {
	check( false === strpos( $tx, $secret ), 'H4: de la información del sitio no sale «' . $secret . '»' );
}
check( array() === $GLOBALS['gets'] && $clean(), 'H4: la información tampoco hace peticiones de red, y no queda ningún filtro puesto' );
t_ask( $NAME, array( 'action' => 'site_health', 'section' => 'info', 'part' => 'servidor' ) );
$d = $data();
check( 1 === count( $d['informacion'] ?? array() ) && 'servidor' === ( $d['informacion'][0]['parte'] ?? '' ), 'H4: una sola parte de la información: ' . t_json( $d['informacion'] ?? null ) );
foreach ( array(
	'una parte que no existe'          => array( array( 'section' => 'todo' ), 'status, tests o info' ),
	'una parte de la información que no existe' => array( array( 'section' => 'info', 'part' => 'correo' ), '«wordpress», «servidor», «base de datos»' ),
	'part sin section info'            => array( array( 'part' => 'servidor' ), 'sólo sirve con section info' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, array( 'action' => 'site_health' ) + $case[0] );
	check( 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), $case[1] ), 'H4: ' . $what . ' dice las válidas: ' . t_error( $ev ) );
}

/* ---------------- H5: las solicitudes, con el correo tapado ---------------- */
$r_pend = $request( 301, 'remove', 'pending', 'visitante@correo.test' );
$r_done = $request( 302, 'export', 'completed', 'cliente@tienda.test', '2026-11-20 08:00:00' );
$GLOBALS['meta'][302]['_wp_user_request_completed_timestamp'] = 1797000000;
$ev   = t_ask( $NAME, array( 'action' => 'privacy_requests' ), '¿qué solicitudes de datos personales hay?' );
$d    = $data();
$tx   = $seen();
$rows = array_column( $d['solicitudes'] ?? array(), null, 'request_id' );
check( ! t_card( $ev ) && 2 === ( $d['total'] ?? 0 ) && 'borrar' === ( $rows[301]['tipo'] ?? '' ) && 'pendiente' === ( $rows[301]['estado'] ?? '' ) && 'v•••@correo.test' === ( $rows[301]['correo'] ?? '' ) && '2026-12-01 08:00' === ( $rows[301]['pedida'] ?? '' ) && ! isset( $rows[301]['confirmada'] ), 'H5: cada solicitud con su tipo, su estado y sus fechas: ' . t_json( $rows[301] ?? null ) );
check( 'exportar' === ( $rows[302]['tipo'] ?? '' ) && 'completada' === ( $rows[302]['estado'] ?? '' ) && 'c•••@tienda.test' === ( $rows[302]['correo'] ?? '' ) && isset( $rows[302]['confirmada'], $rows[302]['completada'] ), 'H5: la completada dice cuándo se confirmó y cuándo se terminó: ' . t_json( $rows[302] ?? null ) );
check( false === strpos( $tx, 'visitante@' ) && false === strpos( $tx, 'cliente@' ), 'H5: el correo completo de una persona nunca le llega al modelo' );
t_ask( $NAME, array( 'action' => 'privacy_requests', 'type' => 'borrar', 'status' => 'pendiente' ) );
check( array( 301 ) === array_column( $data()['solicitudes'] ?? array(), 'request_id' ), 'H5: por tipo y por estado' );
$ev = t_ask( $NAME, array( 'action' => 'privacy_requests', 'status' => 'vieja' ) );
check( false !== strpos( t_error( $ev ), 'pendiente, confirmada, fallida o completada' ), 'H5: un estado que no existe dice los válidos: ' . t_error( $ev ) );

/* ---------------- H6: registrar una solicitud y deshacerla ---------------- */
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'privacy_request_create', 'type' => 'export', 'email' => 'lector@correo.test' ), 'lector@correo.test pide una copia de sus datos' );
$card   = t_card( $ev );
check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'H6: registrar va a la tarjeta, sin casilla y con deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Voy a registrar una solicitud para mandarle a lector@correo.test una copia de sus datos personales. Le va a llegar un correo para que confirme que fue quien la pidió. Sus datos se le mandan después, cuando confirme y tú me lo pidas.' === $card['text'] && false !== strpos( (string) $card['final'], 'no se puede recoger' ) && t_plain( $card['text'] ), 'H6: la tarjeta dice a quién (el correo que dio la persona) y que le llega un correo que no se recoge: ' . t_json( array( $card['text'] ?? '', $card['final'] ?? '' ) ) );
check( $before === $snap(), 'H6: antes de «Sí» no se registra nada ni sale ningún correo' );
$step = t_yes( $ev );
$d    = $data();
$new  = $of( 'lector@correo.test', 'export' );
check( 'ok' === ( $step['status'] ?? '' ) && 1 === count( $new ) && 'request-pending' === $status( $new[0] ) && array( array( 'confirma', 'lector@correo.test' ) ) === $GLOBALS['mails'] && $new[0] === ( $d['request_id'] ?? 0 ), 'H6: con «Sí» queda pendiente y sale el correo de confirmación: ' . t_json( $step ) );
check( false === strpos( t_json( t_sent() ), 'lector@' ) && false !== strpos( (string) ( $d['hecho'] ?? '' ), 'l•••@correo.test' ), 'H6: el resultado lleva el correo tapado: ' . t_json( $d ) );
check( false === strpos( t_json( $GLOBALS['options']['digitalisimo_ai_admin_site_tools_changes'] ?? null ), 'lector' ), 'H6: la copia para deshacer no guarda el correo de la persona' );
$change = $d['change_id'] ?? '';
$ev     = t_ask( $NAME, array( 'action' => 'privacy_request_create', 'type' => 'exportar', 'email' => 'lector@correo.test' ) );
check( ! t_card( $ev ) && 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'Ya hay una solicitud igual sin terminar' ) && false !== strpos( t_error( $ev ), 'pendiente' ) && 1 === count( $GLOBALS['mails'] ), 'H6: una igual sin terminar no se repite: ' . t_error( $ev ) );
$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ), 'deshazlo' );
$card = t_card( $ev );
check( $card && false === $card['undo'] && false !== strpos( $card['text'], 'Voy a quitar la solicitud de l•••@correo.test' ) && false !== strpos( $card['text'], 'no se puede recoger' ), 'H6: la tarjeta de deshacer dice que el correo ya no se recoge: ' . ( $card['text'] ?? t_error( $ev ) ) );
t_yes( $ev );
check( array() === $of( 'lector@correo.test', 'export' ), 'H6: deshacer quita la solicitud' );
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'ya se deshizo' ), 'H6: no se deshace dos veces' );
// La persona ya confirmó desde su correo: deshacer ya no la quita sola.
t_yes( t_ask( $NAME, array( 'action' => 'privacy_request_create', 'type' => 'erase', 'email' => 'lector@correo.test' ) ) );
$change = $data()['change_id'] ?? '';
$r_new  = $of( 'lector@correo.test', 'remove' )[0] ?? 0;
$GLOBALS['posts'][ $r_new ]->post_status = 'request-confirmed';
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $change ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'ya confirmó esa solicitud' ) && 'request-confirmed' === $status( $r_new ), 'H6: si la persona ya confirmó, deshacer no la quita: ' . t_error( $ev ) );
wp_delete_post( $r_new, true );
// Sin preguntarle a la persona: nace confirmada y no sale correo.
$GLOBALS['mails'] = array();
$ev   = t_ask( $NAME, array( 'action' => 'privacy_request_create', 'type' => 'export', 'email' => 'lector@correo.test', 'send_confirmation' => false ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'Queda confirmada sin preguntarle a la persona: no le llega ningún correo.' ), 'H6: sin correo de confirmación, la tarjeta lo dice: ' . ( $card['text'] ?? t_error( $ev ) ) );
t_yes( $ev );
$r_new = $of( 'lector@correo.test', 'export' )[0] ?? 0;
check( 'request-confirmed' === $status( $r_new ) && array() === $GLOBALS['mails'], 'H6: queda confirmada y no sale ningún correo' );
t_yes( t_ask( $NAME, array( 'action' => 'undo' ) ) );
check( null === $status( $r_new ), 'H6: «deshaz lo último» la quita mientras nadie la haya movido' );
// El correo de confirmación no sale: la solicitud no se deja a medias.
$GLOBALS['mail_fails'] = true;
$step = t_yes( t_ask( $NAME, array( 'action' => 'privacy_request_create', 'type' => 'export', 'email' => 'lector@correo.test' ) ) );
check( in_array( $step['status'] ?? '', array( 'unknown', 'error' ), true ) && array() === $of( 'lector@correo.test', 'export' ) && false !== strpos( t_json( t_sent() ), 'No pude mandar el correo de confirmación' ), 'H6: si el correo no sale, se dice y no queda la solicitud: ' . t_json( $step ) );
unset( $GLOBALS['mail_fails'] );
$ev = t_ask( $NAME, array( 'action' => 'undo' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'ya no está en tu sitio' ), 'H6: un registro que no llegó a hacerse no cuenta para «deshaz lo último» (queda el anterior): ' . t_error( $ev ) );
foreach ( array(
	'un correo mal escrito' => array( array( 'type' => 'export', 'email' => 'lector-arroba' ), 'correo completo' ),
	'sin tipo'              => array( array( 'email' => 'lector@correo.test' ), 'export (mandarle a la persona una copia de sus datos) o erase' ),
	'un tipo que no existe' => array( array( 'type' => 'vender', 'email' => 'lector@correo.test' ), 'no sirve para type' ),
	'un sí o no que no lo es' => array( array( 'type' => 'export', 'email' => 'lector@correo.test', 'send_confirmation' => 'quizá' ), 'true (mandarle el correo' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, array( 'action' => 'privacy_request_create' ) + $case[0] );
	check( ! t_card( $ev ) && 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), $case[1] ), 'H6: ' . $what . ' se rechaza diciendo lo válido: ' . t_error( $ev ) );
}

/* ---------------- H7: terminar un borrado ---------------- */
$GLOBALS['mails'] = array();
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_pend ), 'borra ya los datos de esa persona' );
check( ! t_card( $ev ) && 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'todavía no la confirma la persona' ) && $before === $snap(), 'H7: una solicitud pendiente no se termina: la persona tiene que confirmar: ' . t_error( $ev ) );
$GLOBALS['posts'][ $r_pend ]->post_status = 'request-confirmed';
$GLOBALS['meta'][ $r_pend ]['_wp_user_request_confirmed_timestamp'] = 1796000000;
$before = $snap();
$ev     = t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_pend ), 'ya confirmó: borra sus datos' );
$card   = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['ack'] && false === $card['undo'] && 'Sí, entiendo que sus datos se borran para siempre.' === $card['ack_label'], 'H7: borrar es un cambio importante, con casilla y sin deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Voy a borrar los datos personales de v•••@correo.test en tu sitio: sus comentarios y sus datos se borran o se vuelven anónimos. Su cuenta de usuario no se borra. Es la solicitud número 301, pedida el 01/12/2026 08:00 y confirmada por la persona el ' . $when_1 . '. Al terminar le llega un correo avisándole. Su correo completo está en «Ver detalles»: revisa que sea la persona correcta.' === $card['text'] && false !== strpos( (string) $card['final'], 'para siempre' ), 'H7: la tarjeta avisa fuerte, dice cuál solicitud es y, sin que la persona haya escrito el correo, lo lleva tapado: ' . t_json( array( $card['text'] ?? '', $card['final'] ?? '' ) ) );
check( $card && true === $card['ack'] && $unchecked( $ev ) && $before === $snap() && 'request-confirmed' === $status( $r_pend ), 'H7: hubo tarjeta con casilla y, SIN marcarla, no se borra nada' );
$ev   = t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'email' => 'visitante@correo.test', 'type' => 'erase' ), 'borra los datos de visitante@correo.test' );
$card = t_card( $ev );
check( $card && true === $card['ack'] && false !== strpos( $card['text'], 'los datos personales de visitante@correo.test en tu sitio' ) && false !== strpos( $card['text'], 'solicitud número 301' ) && false === strpos( $card['text'], 'Ver detalles' ), 'H7: por correo y tipo; como la persona lo escribió, la tarjeta lo dice completo: ' . ( $card['text'] ?? t_error( $ev ) ) );
$step = t_yes( $ev );
$d    = $data();
check( 'ok' === ( $step['status'] ?? '' ) && 'request-completed' === $status( $r_pend ) && array( array( '', 'Buen artículo' ), array( '', 'Gracias' ), array( 'otra@correo.test', 'Hola' ) ) === $GLOBALS['comments'], 'H7: con la casilla corren los borradores (sólo lo de esa persona) y queda completada: ' . t_json( $step ) );
check( true === ( $d['terminado'] ?? null ) && true === ( $d['se_quitaron_datos'] ?? null ) && true === ( $d['se_conservaron_datos'] ?? null ) && array( 'Un pedido de v•••@correo.test se conserva por ley.' ) === ( $d['avisos'] ?? null ) && false === strpos( t_json( t_sent() ), 'visitante@' ), 'H7: el resultado dice qué se quitó y qué se conservó, con los avisos y sin el correo: ' . t_json( $d ) );
check( array( array( 'borrado', 'visitante@correo.test' ) ) === $GLOBALS['mails'] && $clean(), 'H7: a la persona le llega el aviso de WordPress, y no queda ningún filtro puesto' );
$ev = t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_pend ) );
check( ! t_card( $ev ) && 'ok' === t_status( $ev ) && false !== strpos( t_json( t_sent() ), 'ya está terminada' ), 'H7: una ya terminada no se repite ni es una falla: ' . t_json( t_sent() ) );
$r_fail = $request( 303, 'remove', 'failed', 'visitante@correo.test' );
$ev     = t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_fail ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'no confirmó esa solicitud a tiempo' ), 'H7: la que venció sin confirmar tampoco: ' . t_error( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'email' => 'visitante@correo.test', 'type' => 'erase' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'Hay dos solicitudes así con ese correo' ) && false !== strpos( t_error( $ev ), 'la 303 (fallida)' ) && false === strpos( t_error( $ev ), 'visitante@' ), 'H7: si hay varias de ese correo, pregunta cuál: ' . t_error( $ev ) );
$ev = t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => 201 ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'No encontré esa solicitud' ), 'H7: un número que no es de una solicitud no pasa: ' . t_error( $ev ) );

// Dos personas cuyo correo tapado es el mismo: la tarjeta dice cuál solicitud es y, sólo a quien confirma, de quién.
$GLOBALS['comments'][] = array( 'jorge@dominio.test', 'Uno' );
$GLOBALS['comments'][] = array( 'julia@dominio.test', 'Dos' );
$r_a = $request( 311, 'remove', 'confirmed', 'jorge@dominio.test', '2026-12-02 08:00:00' );
$r_b = $request( 312, 'remove', 'confirmed', 'julia@dominio.test', '2026-12-03 09:30:00' );
$GLOBALS['meta'][ $r_b ]['_wp_user_request_confirmed_timestamp'] = 1796100000;
$ev_a   = t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_a ), 'borra los datos de la primera' );
$ev_b   = t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_b ), 'borra los datos de la segunda' );
$card_a = t_card( $ev_a );
$card_b = t_card( $ev_b );
check( $card_a && $card_b && $card_a['text'] !== $card_b['text'] && false !== strpos( $card_a['text'], 'de j•••@dominio.test en tu sitio' ) && false !== strpos( $card_b['text'], 'de j•••@dominio.test en tu sitio' ), 'H7: dos solicitudes con el mismo correo tapado no dan la misma tarjeta: ' . t_json( array( $card_a['text'] ?? '', $card_b['text'] ?? '' ) ) );
check( $card_a && $card_b && false !== strpos( $card_a['text'], 'Es la solicitud número 311, pedida el 02/12/2026 08:00 y confirmada por la persona el ' . $when_1 . '.' ) && false !== strpos( $card_b['text'], 'Es la solicitud número 312, pedida el 03/12/2026 09:30 y confirmada por la persona el ' . $when_2 . '.' ) && false === strpos( $card_a['text'] . $card_b['text'], 'jorge@' ) && false === strpos( $card_a['text'] . $card_b['text'], 'julia@' ), 'H7: la frase dice el número y las fechas de cada una, sin el correo completo: ' . ( $card_b['text'] ?? '' ) );
$rows = array_column( $card_b['details'] ?? array(), 1, 0 );
check( array( 'Solicitud' => 'Número 312', 'Correo de la persona' => 'julia@dominio.test', 'Qué pide' => 'Borrar sus datos personales', 'Estado' => 'Confirmada: la persona ya confirmó: se puede terminar', 'Se pidió' => '03/12/2026 09:30', 'La persona confirmó' => $when_2, 'Verla en WordPress' => 'https://sitio.test/wp-admin/erase-personal-data.php?s=julia%40dominio.test&filter-status=request-confirmed' ) === $rows, 'H7: «Ver detalles» le dice a quien confirma de quién es, con el enlace a la pantalla de WordPress que la busca: ' . t_json( $rows ) );
// Entre mostrar la tarjeta y confirmarla cambia algo de lo que decía (la fecha en que confirmó): no se borra.
$GLOBALS['meta'][ $r_a ]['_wp_user_request_confirmed_timestamp'] = 1796100000;
$step = t_yes( $ev_a );
check( 'error' === ( $step['status'] ?? '' ) && false !== strpos( (string) ( $step['detail'] ?? '' ), 'algo de lo que decía la tarjeta cambió' ) && 'request-confirmed' === $status( $r_a ) && array( 'jorge@dominio.test', 'Uno' ) === $GLOBALS['comments'][3], 'H7: lo que la tarjeta dice de la solicitud va atado a la confirmación: si cambia, no se borra: ' . t_json( $step ) );
$step = t_yes( $ev_b );
check( 'ok' === ( $step['status'] ?? '' ) && 'request-completed' === $status( $r_b ) && array( '', 'Dos' ) === $GLOBALS['comments'][4] && array( 'jorge@dominio.test', 'Uno' ) === $GLOBALS['comments'][3] && 'request-confirmed' === $status( $r_a ), 'H7: se borran los datos de la solicitud confirmada y sólo de ésa: ' . t_json( $step ) );
$model = json_encode( $GLOBALS['model_calls'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
check( false === strpos( $model, 'julia@' ) && false === strpos( $model, 'julia%40' ) && false === strpos( $model, 'jorge@' ) && false === strpos( $model, 'jorge%40' ) && false !== strpos( $model, 'j•••@dominio.test' ), 'H7: el correo completo que vio la persona en la tarjeta nunca pasó por el modelo' );
// Un borrado largo, con muchas páginas de datos que se conservan: cada pasada sigue donde se quedó la anterior.
$GLOBALS['order_pages'] = 70;
$GLOBALS['erased']      = array();
$GLOBALS['mails']       = array();
$step = t_yes( t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_a ) ) );
$d    = $data();
check( 'ok' === ( $step['status'] ?? '' ) && false === ( $d['terminado'] ?? null ) && 60 === count( $GLOBALS['erased'] ) && 'request-confirmed' === $status( $r_a ) && true === ( $d['se_quitaron_datos'] ?? null ) && array( '', 'Uno' ) === $GLOBALS['comments'][3] && array() === $GLOBALS['mails'], 'H7: una pasada de borrado tiene tope: dice que no terminó: ' . t_json( $d ) );
$step = t_yes( t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_a ) ) );
$d    = $data();
check( true === ( $d['terminado'] ?? null ) && 71 === count( $GLOBALS['erased'] ) && 'pedidos:60' === ( $GLOBALS['erased'][60] ?? '' ) && 'request-completed' === $status( $r_a ) && true === ( $d['se_quitaron_datos'] ?? null ) && true === ( $d['se_conservaron_datos'] ?? null ) && '' === get_post_meta( $r_a, '_digitalisimo_ai_erase_next', true ), 'H7: la segunda pasada sigue donde se quedó la primera, termina y recuerda lo que ya había quitado: ' . t_json( array( count( $GLOBALS['erased'] ), $d ) ) );
unset( $GLOBALS['order_pages'] );

/* ---------------- H8: terminar una exportación ---------------- */
$GLOBALS['mails']    = array();
$GLOBALS['exported'] = array();
$r_exp  = $request( 304, 'export', 'confirmed', 'cliente@tienda.test' );
$ev     = t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_exp ), 'mándale sus datos' );
$card   = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['ack'] && false === $card['undo'] && 'Voy a reunir los datos personales de c•••@tienda.test que hay en tu sitio y a mandarle por correo un enlace para descargarlos. Es la solicitud número 304, pedida el 01/12/2026 08:00 y confirmada por la persona el ' . $when_1 . '. La solicitud queda terminada. Su correo completo está en «Ver detalles»: revisa que sea la persona correcta.' === $card['text'] && 'cliente@tienda.test' === ( array_column( $card['details'], 1, 0 )['Correo de la persona'] ?? '' ) && false !== strpos( (string) ( array_column( $card['details'], 1, 0 )['Verla en WordPress'] ?? '' ), 'export-personal-data.php?s=cliente%40tienda.test' ) && false !== strpos( (string) $card['final'], 'no se puede deshacer' ), 'H8: mandar los datos pide casilla y dice que va por correo: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && true === $card['ack'] && $unchecked( $ev ) && array() === $GLOBALS['exported'] && array() === $GLOBALS['mails'] && 'request-confirmed' === $status( $r_exp ), 'H8: hubo tarjeta con casilla y, SIN marcarla, no se reúne ni se manda nada' );
$step = t_yes( t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_exp ) ) );
$d    = $data();
check( 'ok' === ( $step['status'] ?? '' ) && array( 'usuario:1', 'comentarios:1', 'comentarios:2' ) === $GLOBALS['exported'] && array( 'usuario:1', 'comentarios:1', 'comentarios:2' ) === $GLOBALS['export_pages'] && 3 === $GLOBALS['export_items'], 'H8: cada exportador, página por página, pasa por el filtro del núcleo: ' . t_json( array( $step, $GLOBALS['exported'] ) ) );
check( array( $r_exp ) === $GLOBALS['files'] && array( array( 'archivo', 'cliente@tienda.test' ) ) === $GLOBALS['mails'] && 'request-completed' === $status( $r_exp ) && true === ( $d['terminado'] ?? null ) && false === strpos( t_json( t_sent() ), 'cliente@' ) && $clean(), 'H8: el núcleo arma el archivo, manda el enlace y la deja completada: ' . t_json( $d ) );
// Muchas páginas: lo que no cabe en una pasada se retoma en la siguiente, sin empezar de nuevo.
$GLOBALS['comment_pages'] = 70;
$GLOBALS['exported']      = array();
$GLOBALS['export_pages']  = array();
$GLOBALS['mails']         = array();
$r_big = $request( 305, 'export', 'confirmed', 'cliente@tienda.test' );
$step  = t_yes( t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_big ) ) );
$d     = $data();
check( 'ok' === ( $step['status'] ?? '' ) && false === ( $d['terminado'] ?? null ) && 60 === count( $GLOBALS['exported'] ) && 'request-confirmed' === $status( $r_big ) && array() === $GLOBALS['mails'] && false !== strpos( (string) ( $d['nota'] ?? '' ), 'Repite la misma acción' ), 'H8: una pasada tiene tope: dice que no terminó y que se repite: ' . t_json( $d ) );
$step = t_yes( t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_big ) ) );
check( true === ( $data()['terminado'] ?? null ) && 71 === count( $GLOBALS['exported'] ) && 'comentarios:60' === $GLOBALS['exported'][60] && 71 === $GLOBALS['export_items'] && 'request-completed' === $status( $r_big ) && '' === get_post_meta( $r_big, '_digitalisimo_ai_export_next', true ), 'H8: la segunda pasada sigue donde se quedó la primera y termina: ' . t_json( array( count( $GLOBALS['exported'] ), $GLOBALS['export_items'] ) ) );
unset( $GLOBALS['comment_pages'] );
// La carpeta de las copias no deja escribir: se dice antes de empezar.
$r_dir = $request( 306, 'export', 'confirmed', 'cliente@tienda.test' );
$GLOBALS['exports_dir'] = '/no-existe/subidas/wp-personal-data-exports/';
$ev = t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_dir ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'no puede escribir en la carpeta' ) && 'request-confirmed' === $status( $r_dir ), 'H8: lo que el núcleo revisa antes de morir se revisa antes, sin tarjeta: ' . t_error( $ev ) );
$GLOBALS['exports_dir'] = rtrim( sys_get_temp_dir(), '/' ) . '/';

/* ---------------- H9: el «morir» de WordPress no se lleva el proceso ---------------- */
$GLOBALS['exporter_dies'] = true;
$GLOBALS['mails']         = array();
$step = t_yes( t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_dir ) ) );
$tx   = $seen();
check( in_array( $step['status'] ?? '', array( 'unknown', 'error' ), true ) && false !== strpos( $tx, 'No pude terminar de armar la copia de los datos: WordPress dijo «El exportador no pudo leer los comentarios de c•••@tienda.test»' ) && false === strpos( $tx, 'cliente@' ), 'H9: un wp_send_json_error() dentro de un exportador da el motivo, sin el correo, y la prueba sigue viva: ' . $tx );
check( 'request-confirmed' === $status( $r_dir ) && array() === $GLOBALS['mails'] && false !== strpos( $tx, 'se puede volver a intentar' ) && $clean() && false === apply_filters( 'wp_doing_ajax', false ), 'H9: la solicitud sigue confirmada, no salió ningún correo y no queda ningún filtro puesto' );
$direct = t_out( $AB, array( 'action' => 'privacy_request_complete', 'request_id' => $r_dir ) );
$direct = Digitalisimo_AI_Confirm::is_pending( $direct ) ? t_out( $AB, array( 'action' => 'privacy_request_complete', 'request_id' => $r_dir, 'confirm_code' => $direct['confirm_code'] ) ) : $direct;
check( is_wp_error( $direct ) && $ERR . 'core_stopped' === $direct->get_error_code() && 500 === $direct->get_error_data()['status'] && ! $T::not_applied( $direct ), 'H9: es un 500 con el prefijo de la herramienta (nunca «no se aplicó»)' );
unset( $GLOBALS['exporter_dies'] );
// El propio núcleo muere al mandar el correo del archivo.
$GLOBALS['mail_fails'] = true;
$step = t_yes( t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_dir ) ) );
$tx   = $seen();
check( in_array( $step['status'] ?? '', array( 'unknown', 'error' ), true ) && false !== strpos( $tx, 'WordPress dijo «Unable to send personal data export email to c•••@tienda.test»' ) && 'request-confirmed' === $status( $r_dir ) && $clean(), 'H9: si el núcleo no puede mandar el correo, se dice y la solicitud no queda como terminada: ' . $tx );
unset( $GLOBALS['mail_fails'] );
// Un exportador que no contesta como debe.
$GLOBALS['exporter_wrong'] = true;
$step = t_yes( t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_dir ) ) );
check( in_array( $step['status'] ?? '', array( 'unknown', 'error' ), true ) && false !== strpos( t_json( t_sent() ), '(«Comentarios») no entregó los datos como WordPress los pide' ) && 'request-confirmed' === $status( $r_dir ), 'H9: un exportador que contesta mal se nombra: ' . t_json( t_sent() ) );
unset( $GLOBALS['exporter_wrong'] );
$step = t_yes( t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_dir ) ) );
check( 'ok' === ( $step['status'] ?? '' ) && 'request-completed' === $status( $r_dir ), 'H9: arreglado lo que fallaba, el mismo pedido termina' );

/* ---------------- H10: quitar una solicitud ---------------- */
$comments = $GLOBALS['comments'];
$ev       = t_ask( $NAME, array( 'action' => 'privacy_request_remove', 'request_id' => $r_fail ), 'quita esa solicitud' );
$card     = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['ack'] && false === $card['undo'] && 'Voy a quitar la solicitud número 303, pedida el 01/12/2026 08:00, de v•••@correo.test para borrar sus datos personales, que está fallida. No se borra ningún dato de la persona: sólo la solicitud. Su correo completo está en «Ver detalles»: revisa que sea la persona correcta.' === $card['text'] && 'visitante@correo.test' === ( array_column( $card['details'], 1, 0 )['Correo de la persona'] ?? '' ), 'H10: quitar pide casilla y dice que no borra datos: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && true === $card['ack'] && $unchecked( $ev ) && 'request-failed' === $status( $r_fail ), 'H10: hubo tarjeta con casilla y, SIN marcarla, la solicitud sigue ahí' );
$step = t_yes( t_ask( $NAME, array( 'action' => 'privacy_request_remove', 'request_id' => $r_fail ) ) );
check( 'ok' === ( $step['status'] ?? '' ) && null === $status( $r_fail ) && $comments === $GLOBALS['comments'] && false === strpos( t_json( t_sent() ), 'visitante@' ), 'H10: con la casilla se quita, sin tocar los datos de la persona: ' . t_json( $step ) );
$ev = t_ask( $NAME, array( 'action' => 'privacy_request_remove', 'request_id' => $r_fail ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'No encontré esa solicitud' ), 'H10: la que ya no existe no se quita dos veces' );
$ev = t_ask( $NAME, array( 'action' => 'privacy_request_remove' ) );
check( ! t_card( $ev ) && false !== strpos( t_error( $ev ), 'su request_id' ), 'H10: sin decir cuál, pregunta: ' . t_error( $ev ) );

/* ---------------- H11: por el MCP externo ---------------- */
$GLOBALS['comments'][] = array( 'otra@correo.test', 'Segundo' );
$r_mcp  = $request( 307, 'remove', 'confirmed', 'otra@correo.test' );
$before = $snap();
$first  = t_out( $AB, array( 'action' => 'privacy_request_complete', 'request_id' => $r_mcp ) );
check( Digitalisimo_AI_Confirm::is_pending( $first ) && $before === $snap() && false !== strpos( (string) $first['text'], 'Voy a borrar los datos personales de o•••@correo.test' ) && false !== strpos( (string) $first['final'], 'para siempre' ), 'H11: por el MCP, borrar primero devuelve el aviso y un código, sin hacer nada: ' . t_json( is_wp_error( $first ) ? $first->get_error_message() : $first ) );
$rows = is_array( $first ) ? array_column( $first['details'] ?? array(), 1, 0 ) : array();
check( false !== strpos( (string) ( $first['text'] ?? '' ), 'Es la solicitud número 307, pedida el 01/12/2026 08:00' ) && false !== strpos( (string) $first['text'], 'Revisa en la pantalla de solicitudes de WordPress' ) && 'o•••@correo.test (completo en la pantalla de WordPress)' === ( $rows['Correo de la persona'] ?? '' ) && 'https://sitio.test/wp-admin/erase-personal-data.php?filter-status=request-confirmed' === ( $rows['Verla en WordPress'] ?? '' ) && false === strpos( json_encode( $first, JSON_UNESCAPED_SLASHES ), 'otra@' ) && false === strpos( json_encode( $first ), 'otra%40' ), 'H11: fuera del chat todo lo lee otro modelo: dice cuál solicitud es, pero el correo completo no sale ni en los detalles: ' . t_json( $rows ) );
$wrong = t_out( $AB, array( 'action' => 'privacy_request_remove', 'request_id' => $r_mcp, 'confirm_code' => $first['confirm_code'] ?? '' ) );
check( is_wp_error( $wrong ) && $before === $snap(), 'H11: el código de una cosa no sirve para otra' );
$first  = t_out( $AB, array( 'action' => 'privacy_request_complete', 'request_id' => $r_mcp ) );
$second = t_out( $AB, array( 'action' => 'privacy_request_complete', 'request_id' => $r_mcp, 'confirm_code' => $first['confirm_code'] ?? '' ) );
check( is_array( $second ) && ! empty( $second['ok'] ) && true === $second['terminado'] && 'request-completed' === $status( $r_mcp ) && array( '', 'Hola' ) === $GLOBALS['comments'][2] && array( '', 'Segundo' ) === end( $GLOBALS['comments'] ) && false === strpos( t_json( $second ), 'otra@' ), 'H11: con el código, se hace: ' . t_json( is_wp_error( $second ) ? $second->get_error_message() : $second ) );
// Registrar manda un correo a quien diga la llamada: por el MCP, segundo paso (en el chat basta su tarjeta: H6).
$GLOBALS['mails'] = array();
$before = $snap();
$first  = t_out( $AB, array( 'action' => 'privacy_request_create', 'type' => 'export', 'email' => 'otra@correo.test' ) );
check( Digitalisimo_AI_Confirm::is_pending( $first ) && $before === $snap() && array() === $of( 'otra@correo.test', 'export' ) && false !== strpos( (string) ( $first['text'] ?? '' ), 'Le va a llegar un correo' ) && true === ( $first['can_undo'] ?? null ), 'H11: por el MCP, registrar una solicitud con su correo de confirmación primero devuelve el aviso y un código: ni solicitud ni correo: ' . t_json( is_wp_error( $first ) ? $first->get_error_message() : $first ) );
$made = t_out( $AB, array( 'action' => 'privacy_request_create', 'type' => 'export', 'email' => 'otra@correo.test', 'confirm_code' => $first['confirm_code'] ?? '' ) );
check( is_array( $made ) && ! empty( $made['ok'] ) && 'request-pending' === $status( $made['request_id'] ?? 0 ) && array( array( 'confirma', 'otra@correo.test' ) ) === $GLOBALS['mails'], 'H11: con el código se registra y sale el correo: ' . t_json( is_wp_error( $made ) ? $made->get_error_message() : $made ) );
$quiet = t_out( $AB, array( 'action' => 'privacy_request_create', 'type' => 'erase', 'email' => 'sincorreo@correo.test', 'send_confirmation' => false ) );
check( is_array( $quiet ) && ! empty( $quiet['ok'] ) && 'request-confirmed' === $status( $quiet['request_id'] ?? 0 ) && 1 === count( $GLOBALS['mails'] ), 'H11: sin correo de confirmación no sale nada del sitio: va en una sola llamada (terminarla sí pide el segundo paso)' );
wp_delete_post( $quiet['request_id'] ?? 0, true );
$list = t_out( $AB, array( 'action' => 'privacy_requests', 'status' => 'pendiente' ) );
check( is_array( $list ) && array( $made['request_id'] ) === array_column( $list['solicitudes'], 'request_id' ) && 'o•••@correo.test' === $list['solicitudes'][0]['correo'], 'H11: las lecturas, también con el correo tapado' );
$bad = t_out( $AB, array( 'action' => 'privacy_request_create', 'type' => 'erase', 'email' => 'otra@correo.test', 'send_confirmation' => false, 'seal' => str_repeat( 'a', 64 ) ) );
check( is_wp_error( $bad ) && $ERR . 'changed' === $bad->get_error_code() && array( $r_mcp ) === $of( 'otra@correo.test', 'remove' ) && 1 === count( array_filter( $GLOBALS['posts'], function ( $p ) { return 'user_request' === $p->post_type && 'request-pending' === $p->post_status; } ) ), 'H11: una huella que no corresponde no escribe' );

/* ---------------- H12: permisos ---------------- */
$GLOBALS['user'] = 2;
foreach ( array( 'export', 'import', 'site_health', 'privacy_requests' ) as $action ) {
	$ev = t_ask( $NAME, array( 'action' => $action ) );
	check( ! t_card( $ev ) && 'denied' === t_status( $ev ), 'H12: quien no administra el sitio no usa «' . $action . '»: ' . t_status( $ev ) . ' ' . t_error( $ev ) );
}
$ev = t_ask( $NAME, array( 'action' => 'privacy_request_create', 'type' => 'export', 'email' => 'lector@correo.test' ) );
check( ! t_card( $ev ) && 'denied' === t_status( $ev ) && array() === $of( 'lector@correo.test', 'export' ), 'H12: ni registra solicitudes' );
// Con permiso para exportar datos personales pero no para borrarlos.
$GLOBALS['users'][2]['caps'][] = 'export_others_personal_data';
$r_two = $request( 308, 'remove', 'confirmed', 'lector@correo.test' );
t_ask( $NAME, array( 'action' => 'privacy_requests' ) );
check( array() === array_values( array_filter( array_column( $data()['solicitudes'] ?? array( array( 'tipo' => 'borrar' ) ), 'tipo' ), function ( $t ) { return 'borrar' === $t; } ) ), 'H12: sin permiso de borrar, las solicitudes de borrado ni se ven' );
foreach ( array( array( 'action' => 'privacy_request_complete', 'request_id' => $r_two ), array( 'action' => 'privacy_request_remove', 'request_id' => $r_two ), array( 'action' => 'privacy_request_create', 'type' => 'erase', 'email' => 'lector@correo.test' ) ) as $input ) {
	$ev = t_ask( $NAME, $input );
	check( ! t_card( $ev ) && 'denied' === t_status( $ev ) && 'request-confirmed' === $status( $r_two ), 'H12: borrar datos personales pide su propio permiso («' . $input['action'] . '»): ' . t_status( $ev ) . ' ' . t_error( $ev ) );
}
$ev = t_ask( $NAME, array( 'action' => 'export' ) );
check( 'denied' === t_status( $ev ), 'H12: y ese permiso no da el de exportar el contenido' );
$GLOBALS['user'] = 1;
// Como las pantallas del núcleo: borrar pide además poder quitar usuarios.
$GLOBALS['users'][1]['caps'] = array_values( array_diff( $GLOBALS['users'][1]['caps'], array( 'delete_users' ) ) );
$ev = t_ask( $NAME, array( 'action' => 'privacy_request_complete', 'request_id' => $r_two ) );
check( ! t_card( $ev ) && 'denied' === t_status( $ev ), 'H12: sin poder quitar usuarios tampoco se borra, como en la pantalla de WordPress' );
$GLOBALS['users'][1]['caps'][] = 'delete_users';

/* ---------------- H13: claves, acciones y prefijo ---------------- */
$before = $snap();
foreach ( array(
	'una clave suelta en la entrada' => array( array( 'action' => 'privacy_request_complete', 'request_id' => $r_two, 'force' => true ), 'Sólo admite: action, change_id, content' ),
	'una acción que no existe'       => array( array( 'action' => 'privacy_request_force' ), 'export, import, site_health, privacy_requests, privacy_request_create, privacy_request_complete, privacy_request_remove o undo' ),
	'un deshacer sin nada que deshacer' => array( array( 'action' => 'undo', 'change_id' => 'nada' ), 'No encontré ese cambio' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( ! t_card( $ev ) && 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), $case[1] ) && $before === $snap(), 'H13: ' . $what . ' se rechaza diciendo lo válido, sin tarjeta: ' . t_error( $ev ) );
}
$err = t_out( $AB, array( 'action' => 'export', 'content' => 'recetario' ) );
check( is_wp_error( $err ) && $ERR . 'content' === $err->get_error_code() && 400 === $err->get_error_data()['status'] && $T::not_applied( $err ), 'H13: sus errores llevan su prefijo y, en los 4xx, cuentan como «no se aplicó»' );
$err = wp_get_ability( $AB )->check_permissions( array( 'action' => 'privacy_request_complete', 'request_id' => $made['request_id'] ) );
check( is_wp_error( $err ) && $ERR . 'pending' === $err->get_error_code() && $T::not_applied( $err ) && 'request-pending' === $status( $made['request_id'] ), 'H13: la solicitud pendiente, por el MCP, es un error de plan: ni aviso ni código' );
check( 'm•••@ejemplo.test' === Digitalisimo_AI_Admin_Site_Tools::masked( 'maria.lopez@ejemplo.test' ) && '•••' === Digitalisimo_AI_Admin_Site_Tools::masked( 'sin-arroba' ), 'H13: del correo sólo queda la primera letra y el dominio' );

/* ---------------- H14: «cuenta N» si otra persona se llama justo así ---------------- */
$kept = $GLOBALS['users'];
if ( ! function_exists( 'is_user_member_of_blog' ) ) { function is_user_member_of_blog( $id = 0, $blog = 0 ) { return isset( $GLOBALS['users'][ (int) $id ] ); } }
if ( ! function_exists( 'get_user_by' ) ) { function get_user_by( $by, $id ) { $u = $GLOBALS['users'][ (int) $id ] ?? null; return $u ? (object) array( 'ID' => (int) $id, 'display_name' => $u['name'], 'user_login' => $u['login'] ?? '', 'user_email' => '' ) : false; } }
$ev   = t_ask( $NAME, array( 'action' => 'export', 'content' => 'entradas', 'author' => 'cuenta 1' ) );
check( false !== strpos( (string) ( $data()['enlace'] ?? '' ), 'post_author=1&' ), 'H14: «cuenta 1» es la persona 1: ' . t_json( t_sent() ) );
$GLOBALS['users'][31] = array_merge( $GLOBALS['users'][1], array( 'name' => 'Cuenta 1', 'login' => 'otra' ) );
$ev   = t_ask( $NAME, array( 'action' => 'export', 'content' => 'entradas', 'author' => 'cuenta 1' ) );
check( 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'otra' ) && false !== strpos( t_error( $ev ), 'coinciden' ), 'H14: y si otra se llama así, se pregunta: ' . t_error( $ev ) );
$ev   = t_ask( $NAME, array( 'action' => 'export', 'content' => 'entradas', 'author' => '@cuenta 1' ) );
check( false !== strpos( (string) ( $data()['enlace'] ?? '' ), 'post_author=1&' ), 'H14: «@cuenta 1» es la 1: ' . t_json( t_sent() ) );
$GLOBALS['users'][31]['name'] = 'Cuenta 977';
$ev   = t_ask( $NAME, array( 'action' => 'export', 'content' => 'entradas', 'author' => '@cuenta 977' ) );
check( 'error' === t_status( $ev ) && false !== strpos( t_error( $ev ), 'número 977' ), 'H14: con @ y sin nadie con ese número, no se toma a quien se llama así: ' . t_error( $ev ) . t_json( t_sent() ) );
$GLOBALS['users'] = $kept;

echo "Asistente IA, herramientas de WordPress: $checks comprobaciones correctas.\n";
