<?php
/**
 * IA Tools · el Asistente publica, programa y organiza entradas y páginas (pedido del dueño del 2026-12-04: «el
 * Asistente debe poder hacer todo», sin mandar a la persona a hacerlo a mano). Sin WordPress y con el modelo simulado,
 * la Ability `digitalisimo-ia/post-manage`:
 *   C1  se ofrece al modelo, el MCP del sitio la tiene y las instrucciones la nombran (sin pasos manuales);
 *   C2  programar: la tarjeta en llano («… se publicará el lunes 10 de diciembre de 2040 a las 9:00 a. m.»), nada cambia
 *       antes de «Sí», al confirmar queda programada con la hora del sitio, y deshacer la regresa a borrador;
 *   C3  fechas pasadas, mal escritas, imposibles o sin hora: sin tarjeta y con el motivo;
 *   C4  permisos: sin poder publicar no programa; sin poder subir archivos no cambia el texto de una imagen; sin poder
 *       editar, nada;
 *   C5  un título que coincide con varias: pregunta cuál; con el número que da search, sí;
 *   C6  publicar ya, borrador, privada, contraseña (que nunca se ve en la tarjeta ni en la búsqueda) y quitarla;
 *   C7  papelera, sacarla como estaba, deshacer la papelera y borrar para siempre (con casilla, sin deshacer);
 *   C8  borrar para siempre algo que no está en la papelera: se rechaza y no se borra nada;
 *   C9  versiones: search las lista en llano (fecha y quién), regresar a una y deshacerlo;
 *   C10 imagen principal por título y por archivo, una que no existe, quitarla y deshacer;
 *   C11 texto alternativo y título de una imagen de la biblioteca, con deshacer;
 *   C12 página padre (y nunca en círculo) y quitarla;
 *   C13 plantilla del tema: una que ofrece, una que no existe y volver a la normal;
 *   C14 deshacer no pisa un cambio posterior;
 *   C15 ninguna tarjeta lleva números de entradas o imágenes ni palabras técnicas;
 *   C16 las instrucciones nombran herramientas que existen (el nombre de «crear una página en blanco»).
 * Revisión crítica del 2026-12-04 (sondas en WordPress real; fallan con 26cea3fb):
 *   R1  papelera apagada: borrar para siempre con casilla, sin deshacer, y deshacer «sacarla» no la borra;
 *   R2  plantilla que el tema ya no ofrece: pasa a la normal dentro del mismo cambio, avisado y con deshacer;
 *   R3  programada en la papelera con su fecha vencida: sale en borrador (también al deshacer), nunca publicada;
 *   R4  deshacer «borrador» o «privada» de algo programado la vuelve a programar;
 *   R5  versiones de una página del constructor: el diseño cuenta para saber cuál es la anterior;
 *   R6  sin poder publicar no se pone contraseña; R7 cambiar el estado no vuelve a filtrar el contenido y la biblioteca
 *       no se lista a quien no sube archivos; R8 ninguna contraseña en claro en el registro;
 *   R9  anotada destructiva para el MCP; R10 con más de cien títulos parecidos pide precisar;
 *   R11 deshacer «quitar padre» no arma un círculo; R12 regresar una versión con el tope de versiones lleno.
 * Segunda revisión (fallan con 53aa182a): R13 una contraseña que no se puede descifrar no se «regresa» vacía y una nueva
 *   que empieza como las cifradas se guarda tal cual; R14 sin upload_files no se listan imágenes parecidas, la papelera
 *   se apaga sólo como la apaga WordPress y con ella apagada no se promete recuperar.
 * Falla con el código de main 7e858ea4 (IA Tools 1.0.92). Uso: php tests/ia-assistant-contenido.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '' ) as $part ) {
	require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
}
// Con el código anterior la clase no existe: la prueba sigue hasta sus comprobaciones, que fallan.
$manage_file = dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-post-manage.php';
if ( file_exists( $manage_file ) ) {
	require $manage_file;
}
function rest_get_authenticated_app_password() { return null; }

/* ---------------- Lo que falta del WordPress mínimo ---------------- */
function get_post_types( $args = array(), $output = 'names' ) { return array( 'post' => 'post', 'page' => 'page', 'product' => 'product' ); }
function is_post_type_hierarchical( $t ) { return 'page' === $t; }
function post_type_supports( $t, $f ) { return 'thumbnail' === $f && in_array( $t, array( 'post', 'page', 'product' ), true ); }
function wp_basename( $p ) { return basename( (string) $p ); }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; }
// Los filtros de kses: activos para quien no tiene unfiltered_html (como kses_init()).
$GLOBALS['kses'] = false;
function has_filter( $hook, $cb = false ) { return 'content_save_pre' === $hook && $GLOBALS['kses'] ? 10 : false; }
function kses_remove_filters() { $GLOBALS['kses'] = false; }
function kses_init_filters() { $GLOBALS['kses'] = true; }
function remove_filter( $hook, $cb, $prio = 10 ) { foreach ( $GLOBALS['hooks'][ $hook ] ?? array() as $i => $f ) if ( $f === $cb ) unset( $GLOBALS['hooks'][ $hook ][ $i ] ); return true; }
// Como wp_update_post() del núcleo en lo que importa aquí: mezcla con la entrada guardada (también su plantilla), vuelve a
// filtrar TODO el contenido si kses está activo, guarda, y DESPUÉS valida la plantilla (con $err, error con lo ya escrito;
// sin él, la pasa a la normal); algo «programado» con fecha pasada se publica.
function wp_update_post( $data, $err = false ) {
	$id = (int) $data['ID'];
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) return $err ? new WP_Error( 'invalid_post', 'No existe.' ) : 0;
	$p = $GLOBALS['posts'][ $id ];
	foreach ( $data as $k => $v ) if ( ! in_array( $k, array( 'ID', 'edit_date', 'page_template' ), true ) ) $p->$k = is_string( $v ) ? wp_unslash( $v ) : $v;
	if ( $GLOBALS['kses'] ) $p->post_content = preg_replace( '#<(iframe|script|form)\b.*?</\1>#is', '', (string) ( $p->post_content ?? '' ) );
	if ( 'future' === $p->post_status && '' !== (string) ( $p->post_date_gmt ?? '' ) && strtotime( $p->post_date_gmt . ' UTC' ) <= time() ) $p->post_status = 'publish';
	$GLOBALS['updated_posts'][] = $data;
	$tpl = array_key_exists( 'page_template', $data ) ? (string) $data['page_template'] : (string) get_post_meta( $id, '_wp_page_template', true );
	if ( '' !== $tpl ) {
		$ok = 'default' === $tpl || isset( ( new Fake_Theme() )->get_page_templates( $p, $p->post_type )[ $tpl ] );
		if ( ! $ok && $err ) return new WP_Error( 'invalid_page_template', 'Invalid page template.' );
		$GLOBALS['meta'][ $id ]['_wp_page_template'] = $ok ? $tpl : 'default';
	}
	return $id;
}
// Con la papelera apagada (EMPTY_TRASH_DAYS 0) wp_trash_post() borra para siempre.
$GLOBALS['trash_days'] = 30;
function wp_trash_post( $id ) {
	$p = get_post( $id );
	if ( ! $p || 'trash' === $p->post_status ) return false;
	if ( ! $GLOBALS['trash_days'] ) return wp_delete_post( $id, true );
	$GLOBALS['meta'][ $id ]['_wp_trash_meta_status'] = $p->post_status;
	wp_update_post( array( 'ID' => $id, 'post_status' => 'trash' ) );
	return $p;
}
function wp_untrash_post( $id ) {
	$p = get_post( $id );
	if ( ! $p || 'trash' !== $p->post_status ) return false;
	$prev = $GLOBALS['meta'][ $id ]['_wp_trash_meta_status'] ?? 'draft';
	// Como WordPress desde la 5.6: sale como borrador salvo que el filtro diga otra cosa.
	wp_update_post( array( 'ID' => $id, 'post_status' => apply_filters( 'wp_untrash_post_status', 'draft', $id, $prev ) ) );
	unset( $GLOBALS['meta'][ $id ]['_wp_trash_meta_status'] );
	return $p;
}
function wp_revisions_enabled( $p ) { return empty( $GLOBALS['no_revisions'] ); }
function wp_is_post_autosave( $p ) { return false !== strpos( (string) ( $p->post_name ?? '' ), 'autosave' ); }
function wp_get_post_revisions( $id, $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['posts'] as $p ) if ( 'revision' === $p->post_type && (int) $p->post_parent === (int) $id ) $out[ $p->ID ] = $p;
	krsort( $out );
	return $out;
}
function make_revision( $parent, $author, $when ) {
	$p  = get_post( $parent );
	$id = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $parent, 'post_title' => $p->post_title, 'post_content' => $p->post_content, 'post_excerpt' => $p->post_excerpt ?? '', 'post_author' => $author, 'post_name' => $parent . '-revision-v1' ) );
	// La hora del sitio y la GMT, como las guarda WordPress (Ciudad de México: UTC-6).
	$GLOBALS['posts'][ $id ]->post_modified     = $when;
	$GLOBALS['posts'][ $id ]->post_modified_gmt = gmdate( 'Y-m-d H:i:s', strtotime( $when . ' UTC' ) + 6 * HOUR_IN_SECONDS );
	// Como el constructor: la versión lleva su diseño.
	if ( isset( $GLOBALS['meta'][ $parent ]['_elementor_data'] ) ) $GLOBALS['meta'][ $id ]['_elementor_data'] = $GLOBALS['meta'][ $parent ]['_elementor_data'];
	return $id;
}
function _wp_put_post_revision( $post ) { return make_revision( (int) $post->ID, get_current_user_id(), gmdate( 'Y-m-d H:i:s', time() - 6 * HOUR_IN_SECONDS ) ); }
function wp_save_post_revision( $id ) {
	$p    = get_post( $id );
	$last = array_values( wp_get_post_revisions( $id ) )[0] ?? null;
	if ( $last && $last->post_title === $p->post_title && $last->post_content === $p->post_content && ( $last->post_excerpt ?? '' ) === ( $p->post_excerpt ?? '' ) ) return null;
	$new = make_revision( $id, get_current_user_id(), gmdate( 'Y-m-d H:i:s', time() - 6 * HOUR_IN_SECONDS ) );
	// Como el núcleo: con un tope de versiones, guardar una borra las más viejas.
	$keep = (int) apply_filters( 'wp_revisions_to_keep', $GLOBALS['rev_limit'] ?? -1, get_post( $id ) );
	if ( $keep > 0 ) foreach ( array_slice( array_keys( wp_get_post_revisions( $id ) ), $keep ) as $old ) unset( $GLOBALS['posts'][ $old ] );
	return $new;
}
function wp_restore_post_revision( $rid ) {
	$r = get_post( $rid );
	if ( ! $r || 'revision' !== $r->post_type ) return false;
	$p = get_post( $r->post_parent );
	$u = array( 'ID' => $p->ID );
	foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $k ) $u[ $k ] = $r->$k ?? '';
	wp_update_post( $u );
	// Como el constructor (wp_restore_post_revision): también regresa el diseño.
	if ( isset( $GLOBALS['meta'][ $rid ]['_elementor_data'] ) ) $GLOBALS['meta'][ $p->ID ]['_elementor_data'] = $GLOBALS['meta'][ $rid ]['_elementor_data'];
	wp_save_post_revision( $p->ID );
	return $p->ID;
}
class Fake_Theme { public function get_page_templates( $post = null, $type = 'page' ) { return 'page' === $type ? array( 'templates/full-width.php' => 'Ancho completo', 'templates/no-sidebar.php' => 'Sin barra lateral' ) : array(); } }
function wp_get_theme() { return new Fake_Theme(); }
// Las claves del sitio (cambian, por ejemplo, al regenerar las sales de wp-config.php).
function wp_salt( $scheme = 'auth' ) { return $GLOBALS['salt'] ?? 'sal-uno'; }

$GLOBALS['users'] = array(
	1 => array( 'name' => 'Ana Admin', 'caps' => array( 'edit_posts', 'edit_others_posts', 'publish_posts', 'upload_files', 'manage_options', 'read' ) ),
	2 => array( 'name' => 'Eli Editora', 'caps' => array( 'edit_posts', 'read' ) ),
	3 => array( 'name' => 'Sus Suscrita', 'caps' => array( 'read' ) ),
	4 => array( 'name' => 'Aída Autora', 'caps' => array( 'edit_posts', 'publish_posts', 'read' ) ), // Publica, sin unfiltered_html.
);
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
add_filter( 'digitalisimo_ai_post_manage_trash_on', function ( $on ) { return $on && $GLOBALS['trash_days'] > 0; } );
add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
if ( class_exists( 'Digitalisimo_AI_Post_Manage' ) ) {
	Digitalisimo_AI_Post_Manage::init();
}
Digitalisimo_AI_Assistant_Ability::register();
do_action( 'wp_abilities_api_init' );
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
$call   = function ( array $input ) use ( &$n ) { return array( 'id' => 'toolu_' . ( ++$n ), 'name' => 'digitalisimo-ia-post-manage', 'input' => $input ); };
$sent   = function () { $last = end( $GLOBALS['model_calls'] )['messages']; foreach ( array_reverse( $last ) as $m ) if ( 'tool' === $m['role'] ) return json_decode( $m['content'], true ); return null; };
$texts  = array();
// Pide el cambio: devuelve la tarjeta (o null) y lo que respondió la herramienta si no hubo tarjeta.
$ask    = function ( array $input, $message = 'hazlo' ) use ( $call, $route, $req, $events, $of, &$texts ) {
	$GLOBALS['executed'] = array();
	$GLOBALS['script']   = array( array( 'text' => 'Va.', 'calls' => array( $call( $input ) ) ), 'Listo.' );
	$ev                  = $events( $route( 'rest_message', $req( array( 'message' => $message ) ) ) );
	$card                = $of( $ev, 'confirm' );
	if ( $card ) $texts[] = (string) ( $card[0]['action']['text'] ?? '' ) . ' ' . (string) ( $card[0]['action']['final'] ?? '' );
	return array( 'conv' => $ev[0]['id'] ?? 0, 'card' => $card[0]['action'] ?? null, 'tool' => $of( $ev, 'tool' )[0]['message'] ?? array() );
};
$yes    = function ( array $asked, $explicit = false ) use ( $route, $req, $events, $of ) {
	$GLOBALS['script'] = array( 'Listo.' );
	// Quitar de la vista algo publicado pide la casilla (tests/ia-assistant-confirmado.php, F4): aquí se marca.
	$explicit = $explicit || preg_grep( '/está publicad[ao]: con esto deja de verse/', (array) ( $asked['card']['warnings'] ?? array() ) );
	$ev = $events( $route( 'rest_confirm', $req( array( 'conversation' => $asked['conv'], 'action' => $asked['card']['id'] ?? '', 'decision' => 'approve', 'explicit' => $explicit ) ) ) );
	return $of( $ev, 'tool' )[0]['message'] ?? array();
};
$change = function () use ( $sent ) { return (string) ( $sent()['datos']['change_id'] ?? '' ); };
$undo   = function ( $id ) use ( $ask, $yes ) { $a = $ask( array( 'action' => 'undo', 'change_id' => $id ), 'deshazlo' ); return array( $a, $a['card'] ? $yes( $a ) : array() ); };
$no_card = function ( array $asked ) { return null === $asked['card'] && array() === $GLOBALS['executed']; };
$detail  = function ( array $asked ) { return (string) ( $asked['tool']['detail'] ?? '' ); };
$P       = function ( $id ) { return $GLOBALS['posts'][ $id ] ?? null; };

/* ---------------- El sitio ---------------- */
$GLOBALS['user'] = 1;
$promo   = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Promoción de diciembre', 'post_content' => 'Texto', 'post_date' => '2026-12-01 10:00:00', 'post_date_gmt' => '0000-00-00 00:00:00', 'post_password' => '', 'post_author' => 1 ) );
$nota    = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Horario de fin de año', 'post_content' => 'Abrimos de 9 a 6.', 'post_date' => '2026-11-20 08:00:00', 'post_date_gmt' => '2026-11-20 14:00:00', 'post_password' => '', 'post_author' => 1 ) );
$liga1   = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Arranca la liga', 'post_content' => '', 'post_date' => '2026-11-02 08:00:00', 'post_date_gmt' => '2026-11-02 14:00:00', 'post_password' => '', 'post_author' => 1 ) );
$liga2   = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Arranca la liga', 'post_content' => '', 'post_date' => '2026-11-03 08:00:00', 'post_date_gmt' => '0000-00-00 00:00:00', 'post_password' => '', 'post_author' => 1, 'post_parent' => 0 ) );
$serv    = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Servicios', 'post_content' => '', 'post_date' => '2026-10-01 08:00:00', 'post_date_gmt' => '2026-10-01 14:00:00', 'post_password' => '', 'post_author' => 1, 'post_parent' => 0 ) );
$precios = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Precios', 'post_content' => '', 'post_date' => '2026-10-02 08:00:00', 'post_date_gmt' => '2026-10-02 14:00:00', 'post_password' => '', 'post_author' => 1, 'post_parent' => 0 ) );
$fachada = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/webp', 'post_title' => 'Fachada de la tienda', 'post_date' => '2026-11-30 10:00:00', 'post_date_gmt' => '2026-11-30 16:00:00', 'post_author' => 1 ) );
update_post_meta( $fachada, '_wp_attached_file', '2026/11/fachada.webp' );
$local   = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/jpeg', 'post_title' => 'IMG_2041', 'post_date' => '2026-11-30 11:00:00', 'post_date_gmt' => '2026-11-30 17:00:00', 'post_author' => 1 ) );
update_post_meta( $local, '_wp_attached_file', '2026/11/local-centro.jpg' );
$pdf     = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'application/pdf', 'post_title' => 'Menú', 'post_author' => 1 ) );
update_post_meta( $pdf, '_wp_attached_file', '2026/11/menu.pdf' );
$ids = array( $promo, $nota, $liga1, $liga2, $serv, $precios, $fachada, $local, $pdf );

/* ---------------- C1: se ofrece, el MCP la tiene y las instrucciones la nombran ---------------- */
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
check( isset( $catalog['digitalisimo-ia/post-manage'] ) && isset( Digitalisimo_AI_Assistant_Tools::offered( $catalog )['digitalisimo-ia/post-manage'] ), 'C1: la herramienta de publicar y organizar está en el catálogo y se le ofrece al modelo' );
check( in_array( 'digitalisimo-ia/post-manage', (array) apply_filters( 'elementor/mcp/server/tools', array() ), true ), 'C1: el servidor MCP del sitio la ofrece' );
$sys = Digitalisimo_AI_Assistant::system_prompt();
check( false !== strpos( $sys, 'digitalisimo-ia/post-manage' ) && false !== strpos( $sys, 'programar' ) && false !== strpos( $sys, 'papelera' ) && false !== strpos( $sys, 'plantilla del tema' ), 'C1: las instrucciones dicen que sí puede publicar, programar, la papelera y la plantilla' );

/* ---------------- C2: programar y deshacer ---------------- */
$a = $ask( array( 'action' => 'schedule', 'post' => 'promoción de diciembre', 'date' => '2040-12-10 09:00' ), 'programa la promoción de diciembre para el lunes 10 de diciembre de 2040 a las 9' );
check( null !== $a['card'] && 'write' === ( $a['card']['kind'] ?? '' ) && 'digitalisimo-ia/post-manage' === ( $a['card']['ability'] ?? '' ), 'C2: programar va a la tarjeta, como un cambio con deshacer: ' . json_encode( $a['tool'], JSON_UNESCAPED_UNICODE ) );
check( 'La entrada «Promoción de diciembre» se publicará el lunes 10 de diciembre de 2040 a las 9:00 a. m.' === ( $a['card']['text'] ?? '' ), 'C2: la tarjeta lo dice en llano: ' . ( $a['card']['text'] ?? '' ) );
check( true === ( $a['card']['undo'] ?? null ) && false === ( $a['card']['ack'] ?? null ), 'C2: «puedes deshacerlo» y sin casilla' );
check( 'draft' === $P( $promo )->post_status && array() === $GLOBALS['executed'], 'C2: antes de «Sí» no cambia nada' );
$r = $yes( $a );
check( 'ok' === ( $r['status'] ?? '' ) && 'future' === $P( $promo )->post_status, 'C2: al confirmar queda programada: ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );
check( '2040-12-10 09:00:00' === $P( $promo )->post_date && '2040-12-10 15:00:00' === $P( $promo )->post_date_gmt, 'C2: con la hora del sitio (Ciudad de México): ' . $P( $promo )->post_date . ' / ' . $P( $promo )->post_date_gmt );
$cid = $change();
check( '' !== $cid && false !== strpos( (string) ( $sent()['datos']['se_publica'] ?? '' ), '10 de diciembre de 2040' ), 'C2: el resultado trae con qué deshacerlo y cuándo sale: ' . json_encode( $sent(), JSON_UNESCAPED_UNICODE ) );
list( $u, $r ) = $undo( $cid );
check( null !== $u['card'] && 'Voy a dejar la entrada «Promoción de diciembre» como estaba antes de mi cambio: en borrador.' === $u['card']['text'], 'C2: deshacer pide confirmación en llano: ' . ( $u['card']['text'] ?? json_encode( $u['tool'], JSON_UNESCAPED_UNICODE ) ) );
check( 'ok' === ( $r['status'] ?? '' ) && 'draft' === $P( $promo )->post_status && '2026-12-01 10:00:00' === $P( $promo )->post_date && '0000-00-00 00:00:00' === $P( $promo )->post_date_gmt, 'C2: deshacer la regresa a borrador con su fecha de antes' );
$u = $ask( array( 'action' => 'undo', 'change_id' => $cid ) );
check( $no_card( $u ) && false !== strpos( $detail( $u ), 'ya se deshizo' ), 'C2: un cambio ya deshecho no se vuelve a deshacer' );

/* ---------------- C3: fechas pasadas o mal escritas ---------------- */
foreach ( array(
	array( '2020-01-06 10:00', 'ya pasó', 'una fecha pasada' ),
	array( '8 de diciembre 9am', 'No entendí la fecha', 'una fecha escrita a la carrera' ),
	array( '2040-02-30 10:00', 'No entendí la fecha', 'un día que no existe' ),
	array( '2040-12-10 25:00', 'No entendí la fecha', 'una hora que no existe' ),
	array( '2040-12-10', 'Falta la hora', 'sin hora' ),
	array( '', 'Falta la fecha', 'sin fecha' ),
) as $case ) {
	$a = $ask( array( 'action' => 'schedule', 'post' => 'Promoción de diciembre', 'date' => $case[0] ) );
	check( $no_card( $a ) && false !== strpos( $detail( $a ), $case[1] ) && 'draft' === $P( $promo )->post_status, 'C3: ' . $case[2] . ' no se programa y lo dice: ' . json_encode( $a['tool'], JSON_UNESCAPED_UNICODE ) );
}
check( false !== strpos( $detail( $ask( array( 'action' => 'schedule', 'post' => 'Promoción de diciembre', 'date' => '2020-01-06 10:00' ) ) ), 'el lunes 6 de enero de 2020 a las 10:00 a. m.' ), 'C3: la fecha pasada se dice en llano' );

/* ---------------- C4: permisos ---------------- */
$GLOBALS['user'] = 2; // Eli Editora: edita, pero no publica ni sube archivos.
$a = $ask( array( 'action' => 'schedule', 'post' => 'Promoción de diciembre', 'date' => '2040-12-10 09:00' ) );
check( $no_card( $a ) && 'denied' === ( $a['tool']['status'] ?? '' ) && 'permiso' === ( $sent()['motivo'] ?? '' ) && false !== strpos( $detail( $a ), 'no puede publicar' ), 'C4: sin publish_posts no se programa: ' . json_encode( $a['tool'], JSON_UNESCAPED_UNICODE ) );
$a = $ask( array( 'action' => 'image_text', 'image' => 'Fachada de la tienda', 'alt' => 'Fachada' ) );
check( $no_card( $a ) && 'denied' === ( $a['tool']['status'] ?? '' ) && '' === get_post_meta( $fachada, '_wp_attachment_image_alt', true ), 'C4: sin upload_files no cambia el texto de una imagen: ' . json_encode( $a['tool'], JSON_UNESCAPED_UNICODE ) );
$a = $ask( array( 'action' => 'draft', 'post' => 'Horario de fin de año' ) );
check( null !== $a['card'], 'C4: pasar a borrador sólo pide poder editarla' );
$GLOBALS['user'] = 3;
$ab = wp_get_ability( 'digitalisimo-ia/post-manage' );
$r  = $ab ? $ab->execute( array( 'action' => 'trash', 'post' => 'Horario de fin de año' ) ) : null;
check( is_wp_error( $r ) && 'publish' === $P( $nota )->post_status, 'C4: quien no edita entradas no puede nada' );
$GLOBALS['user'] = 1;

/* ---------------- C5: títulos ambiguos ---------------- */
$a = $ask( array( 'action' => 'trash', 'post' => 'arranca la liga' ) );
check( $no_card( $a ) && 'error' === ( $a['tool']['status'] ?? '' ) && false !== strpos( $detail( $a ), 'cuál' ) && false !== strpos( $detail( $a ), 'página' ) && false !== strpos( $detail( $a ), 'entrada' ), 'C5: dos con el mismo título: pregunta cuál, con su tipo: ' . $detail( $a ) );
$ab    = wp_get_ability( 'digitalisimo-ia/post-manage' );
$found = $ab ? $ab->execute( array( 'action' => 'search', 'post' => 'arranca la liga' ) ) : array();
check( 2 === count( $found['entradas'] ?? array() ), 'C5: search trae las dos con su número' );
$a = $ask( array( 'action' => 'trash', 'post_id' => (int) ( $found['entradas'][1]['post_id'] ?? 0 ) ) );
check( null !== $a['card'] && false !== strpos( $a['card']['text'], '«Arranca la liga»' ), 'C5: con el número de search, la tarjeta' );

/* ---------------- C6: publicar ya, borrador, privada, contraseña ---------------- */
$a = $ask( array( 'action' => 'publish', 'post' => 'Promoción de diciembre' ) );
check( 'La entrada «Promoción de diciembre» se publicará ahora y se verá en tu sitio.' === ( $a['card']['text'] ?? '' ), 'C6: publicar ya: ' . ( $a['card']['text'] ?? json_encode( $a['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $a );
check( 'publish' === $P( $promo )->post_status, 'C6: queda publicada' );
$a = $ask( array( 'action' => 'draft', 'post' => 'Promoción de diciembre' ) );
check( false !== strpos( $a['card']['text'] ?? '', 'pasará a borrador: deja de verse en tu sitio' ), 'C6: a borrador: ' . ( $a['card']['text'] ?? '' ) );
$yes( $a );
check( 'draft' === $P( $promo )->post_status, 'C6: queda en borrador' );
$a = $ask( array( 'action' => 'private', 'post' => 'Horario de fin de año' ) );
check( false !== strpos( $a['card']['text'] ?? '', 'quedará privada: sólo la verán' ), 'C6: privada: ' . ( $a['card']['text'] ?? '' ) );
$yes( $a );
check( 'private' === $P( $nota )->post_status, 'C6: queda privada' );
list( , $r ) = $undo( $change() );
check( 'publish' === $P( $nota )->post_status, 'C6: deshacer la vuelve a publicar' );
$a = $ask( array( 'action' => 'password', 'post' => 'Horario de fin de año', 'password' => 'Clientes2026' ) );
$shown = json_encode( $a['card'], JSON_UNESCAPED_UNICODE );
check( false !== strpos( $a['card']['text'] ?? '', 'quedará protegida con la contraseña que diste' ) && false === strpos( $shown, 'Clientes2026' ), 'C6: la tarjeta de la contraseña no la muestra: ' . $shown );
$yes( $a );
check( 'Clientes2026' === $P( $nota )->post_password && 'publish' === $P( $nota )->post_status, 'C6: la contraseña quedó puesta' );
$found = $ab->execute( array( 'action' => 'search', 'post' => 'Horario de fin de año' ) );
check( true === ( $found['entradas'][0]['con_contrasena'] ?? null ) && false === strpos( json_encode( $found ), 'Clientes2026' ), 'C6: search dice que tiene contraseña, sin decir cuál' );
$a = $ask( array( 'action' => 'remove_password', 'post' => 'Horario de fin de año' ) );
check( false !== strpos( $a['card']['text'] ?? '', 'ya no pedirá contraseña: la verá todo el mundo' ), 'C6: quitar la contraseña: ' . ( $a['card']['text'] ?? '' ) );
$yes( $a );
check( '' === $P( $nota )->post_password, 'C6: ya no tiene contraseña' );
list( , $r ) = $undo( $change() );
check( 'Clientes2026' === $P( $nota )->post_password, 'C6: deshacer regresa la contraseña de antes' );
$a = $ask( array( 'action' => 'remove_password', 'post' => 'Promoción de diciembre' ) );
$got = $sent();
check( null === $a['card'] && 'ok' === ( $a['tool']['status'] ?? '' ) && true === ( $got['datos']['sin_cambios'] ?? null ) && false !== strpos( (string) ( $got['datos']['mensaje'] ?? '' ), 'no tiene contraseña' ) && ! isset( $got['datos']['change_id'] ), 'C6: quitar una contraseña que no tiene: «sin cambios», sin tarjeta ni falla (13b): ' . json_encode( array( $a['tool'], $got ), JSON_UNESCAPED_UNICODE ) );
$a   = $ask( array( 'action' => 'draft', 'post' => 'Promoción de diciembre' ) );
$got = $sent();
check( null === $a['card'] && 'ok' === ( $a['tool']['status'] ?? '' ) && true === ( $got['datos']['sin_cambios'] ?? null ) && false !== strpos( (string) ( $got['datos']['mensaje'] ?? '' ), 'ya está en borrador' ), 'C6: pasar a borrador lo que ya está en borrador, igual: ' . json_encode( $got, JSON_UNESCAPED_UNICODE ) );
$direct = wp_get_ability( 'digitalisimo-ia/post-manage' )->execute( array( 'action' => 'draft', 'post' => 'Promoción de diciembre' ) );
check( is_array( $direct ) && true === ( $direct['sin_cambios'] ?? null ), 'C6: por el MCP, también «sin cambios»: ' . json_encode( $direct, JSON_UNESCAPED_UNICODE ) );

/* ---------------- C7: papelera, sacarla, borrar para siempre ---------------- */
$a = $ask( array( 'action' => 'trash', 'post' => 'Horario de fin de año' ) );
check( 0 === strpos( $a['card']['text'] ?? '', 'Voy a mandar la entrada «Horario de fin de año» a la papelera: deja de verse en tu sitio.' ) && false !== strpos( $a['card']['final'] ?? '', 'se puede sacar' ) && true === $a['card']['undo'] && true === $a['card']['ack'] && preg_grep( '/está publicada: con esto deja de verse/', $a['card']['warnings'] ), 'C7: a la papelera, en llano y con deshacer (publicada: con aviso y casilla, ia-assistant-confirmado F4): ' . json_encode( $a['card'], JSON_UNESCAPED_UNICODE ) );
$yes( $a );
check( 'trash' === $P( $nota )->post_status, 'C7: está en la papelera' );
list( $u, $r ) = $undo( $change() );
check( 'publish' === $P( $nota )->post_status && false !== strpos( $u['card']['text'] ?? '', 'fuera de la papelera, publicada' ), 'C7: deshacer la saca como estaba (publicada, no en borrador): ' . ( $u['card']['text'] ?? '' ) );
$yes( $ask( array( 'action' => 'trash', 'post' => 'Horario de fin de año' ) ) );
$a = $ask( array( 'action' => 'restore', 'post' => 'Horario de fin de año' ) );
check( 'La entrada «Horario de fin de año» sale de la papelera y vuelve como estaba: publicada.' === ( $a['card']['text'] ?? '' ), 'C7: sacarla de la papelera: ' . ( $a['card']['text'] ?? json_encode( $a['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $a );
check( 'publish' === $P( $nota )->post_status, 'C7: vuelve publicada' );
$yes( $ask( array( 'action' => 'trash', 'post' => 'Horario de fin de año' ) ) );
$a = $ask( array( 'action' => 'delete', 'post' => 'Horario de fin de año' ) );
check( null !== $a['card'] && 'destructive' === ( $a['card']['kind'] ?? '' ) && true === $a['card']['ack'] && false === $a['card']['undo'], 'C7: borrar para siempre lleva casilla y no ofrece deshacer: ' . json_encode( $a['card'], JSON_UNESCAPED_UNICODE ) );
check( false !== strpos( $a['card']['text'], 'borrar para siempre la entrada «Horario de fin de año», que está en la papelera' ) && false !== strpos( $a['card']['final'], 'no se puede recuperar ni deshacer' ) && false !== strpos( $a['card']['ack_label'], 'para siempre' ), 'C7: y lo dice claro: ' . $a['card']['text'] . ' ' . $a['card']['final'] );
$r = $route( 'rest_confirm', $req( array( 'conversation' => $a['conv'], 'action' => $a['card']['id'] ?? '', 'decision' => 'approve' ) ) );
check( is_wp_error( $r ) && 'digitalisimo_assistant_explicit' === $r->get_error_code() && null !== $P( $nota ) && 'trash' === $P( $nota )->post_status, 'C7: sin marcar la casilla no se borra' );
$r = $yes( $a, true );
check( 'ok' === ( $r['status'] ?? '' ) && null === $P( $nota ), 'C7: con la casilla se borra para siempre: ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );
check( '' === (string) ( $sent()['datos']['change_id'] ?? '' ) && false !== strpos( (string) ( $sent()['datos']['nota'] ?? '' ), 'no se puede deshacer' ), 'C7: el resultado dice que no se deshace' );

/* ---------------- C8: borrar para siempre fuera de la papelera ---------------- */
$a = $ask( array( 'action' => 'delete', 'post' => 'Precios' ) );
check( $no_card( $a ) && false !== strpos( $detail( $a ), 'no está en la papelera' ) && null !== $P( $precios ) && 'publish' === $P( $precios )->post_status, 'C8: algo publicado no se borra para siempre: ' . $detail( $a ) );
$r = $ab->execute( array( 'action' => 'delete', 'post_id' => $precios ) );
check( is_wp_error( $r ) && null !== $P( $precios ), 'C8: tampoco por el MCP ni con su número' );
$a = $ask( array( 'action' => 'restore', 'post' => 'Precios' ) );
check( $no_card( $a ) && false !== strpos( $detail( $a ), 'no está en la papelera' ), 'C8: ni se saca de la papelera lo que no está ahí' );

/* ---------------- C9: versiones ---------------- */
// El año sólo se dice cuando no es el de hoy: desde 2027 estas fechas lo llevan y la prueba no debe caducar.
$sin_ano = static function ( $t ) { return str_replace( 'diciembre de 2026 a las', 'diciembre a las', $t ); };
$P( $promo )->post_content = 'Primera versión';
$v1 = make_revision( $promo, 2, '2026-12-02 16:15:00' );
$P( $promo )->post_content = 'Segunda versión';
$v2 = make_revision( $promo, 1, '2026-12-03 10:05:00' );
$ids[] = $v1; $ids[] = $v2;
$found = $ab->execute( array( 'action' => 'search', 'post' => 'Promoción de diciembre' ) );
$vers  = $found['entradas'][0]['versiones'] ?? array();
check( 2 === count( $vers ) && 'Eli Editora' === ( $vers[1]['quien'] ?? '' ) && false !== strpos( $sin_ano( (string) ( $vers[1]['fecha'] ?? '' ) ), 'miércoles 2 de diciembre a las 4:15 p. m.' ) && true === ( $vers[0]['igual_a_la_de_ahora'] ?? null ), 'C9: search lista las versiones en llano (fecha y quién): ' . json_encode( $vers, JSON_UNESCAPED_UNICODE ) );
$a = $ask( array( 'action' => 'restore_revision', 'post' => 'Promoción de diciembre', 'revision_id' => $v1 ) );
check( 0 === strpos( $sin_ano( $a['card']['text'] ?? '' ), 'La entrada «Promoción de diciembre» vuelve a la versión del miércoles 2 de diciembre a las 4:15 p. m., que guardó Eli Editora.' ), 'C9: la tarjeta dice a qué versión: ' . ( $a['card']['text'] ?? json_encode( $a['tool'], JSON_UNESCAPED_UNICODE ) ) );
check( 'Segunda versión' === $P( $promo )->post_content, 'C9: antes de «Sí» no cambia' );
$yes( $a );
check( 'Primera versión' === $P( $promo )->post_content, 'C9: regresa a la versión elegida' );
$a = $ask( array( 'action' => 'restore_revision', 'post' => 'Promoción de diciembre', 'revision_id' => 999999 ) );
check( $no_card( $a ) && false !== strpos( $detail( $a ), 'No encontré esa versión' ), 'C9: una versión que no existe' );
list( $u, $r ) = $undo( $change() );
check( 'ok' === ( $r['status'] ?? '' ) && 'Segunda versión' === $P( $promo )->post_content, 'C9: deshacer la deja con el contenido de antes: ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );
$a = $ask( array( 'action' => 'restore_revision', 'post' => 'Promoción de diciembre' ) );
check( null !== $a['card'] && false !== strpos( $a['card']['text'], 'vuelve a la versión' ), 'C9: sin decir cuál, la anterior distinta de la de ahora' );

/* ---------------- C10: imagen principal ---------------- */
$a = $ask( array( 'action' => 'featured_image', 'post' => 'Promoción de diciembre', 'image' => 'fachada de la tienda' ) );
check( 'Voy a poner la imagen «Fachada de la tienda» como imagen principal de la entrada «Promoción de diciembre».' === ( $a['card']['text'] ?? '' ), 'C10: por título: ' . ( $a['card']['text'] ?? json_encode( $a['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $a );
check( $fachada === (int) get_post_meta( $promo, '_thumbnail_id', true ), 'C10: quedó puesta' );
$a = $ask( array( 'action' => 'featured_image', 'post' => 'Promoción de diciembre', 'image' => 'local-centro.jpg' ) );
check( false !== strpos( $a['card']['text'] ?? '', 'la imagen «IMG_2041»' ) && false !== strpos( $a['card']['text'], 'Reemplaza a «Fachada de la tienda»' ), 'C10: por nombre de archivo, y dice a cuál reemplaza: ' . ( $a['card']['text'] ?? json_encode( $a['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $a );
check( $local === (int) get_post_meta( $promo, '_thumbnail_id', true ), 'C10: cambiada' );
list( , $r ) = $undo( $change() );
check( $fachada === (int) get_post_meta( $promo, '_thumbnail_id', true ), 'C10: deshacer regresa la de antes' );
$a = $ask( array( 'action' => 'featured_image', 'post' => 'Promoción de diciembre', 'image' => 'foto-que-no-existe.jpg' ) );
check( $no_card( $a ) && false !== strpos( $detail( $a ), 'No encontré ninguna imagen' ) && $fachada === (int) get_post_meta( $promo, '_thumbnail_id', true ), 'C10: una imagen que no existe: sin tarjeta y lo dice: ' . $detail( $a ) );
$a = $ask( array( 'action' => 'featured_image', 'post' => 'Promoción de diciembre', 'image' => 'Menú' ) );
check( $no_card( $a ), 'C10: un PDF no es imagen' );
$a = $ask( array( 'action' => 'remove_featured_image', 'post' => 'Promoción de diciembre' ) );
check( false !== strpos( $a['card']['text'] ?? '', 'quitarle la imagen principal' ) && false !== strpos( $a['card']['text'], 'sigue en tu biblioteca' ), 'C10: quitarla: ' . ( $a['card']['text'] ?? '' ) );
$yes( $a );
check( '' === get_post_meta( $promo, '_thumbnail_id', true ), 'C10: quitada' );
list( , $r ) = $undo( $change() );
check( $fachada === (int) get_post_meta( $promo, '_thumbnail_id', true ), 'C10: deshacer la vuelve a poner' );

/* ---------------- C11: texto alternativo y título de una imagen ---------------- */
$a = $ask( array( 'action' => 'image_text', 'image' => 'local-centro.jpg', 'alt' => 'Local del centro con su letrero', 'image_title' => 'Local del centro' ) );
check( 'La imagen «IMG_2041» de tu biblioteca quedará con el texto alternativo «Local del centro con su letrero» (lo que leen Google y quienes no pueden ver la imagen) y el título «Local del centro».' === ( $a['card']['text'] ?? '' ), 'C11: la tarjeta: ' . ( $a['card']['text'] ?? json_encode( $a['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $a );
check( 'Local del centro con su letrero' === get_post_meta( $local, '_wp_attachment_image_alt', true ) && 'Local del centro' === $P( $local )->post_title, 'C11: quedaron puestos' );
list( $u, $r ) = $undo( $change() );
check( '' === (string) get_post_meta( $local, '_wp_attachment_image_alt', true ) && 'IMG_2041' === $P( $local )->post_title && false !== strpos( $u['card']['text'] ?? '', 'sin texto alternativo' ), 'C11: deshacer los regresa: ' . ( $u['card']['text'] ?? '' ) );

/* ---------------- C12: página padre ---------------- */
$a = $ask( array( 'action' => 'parent', 'post' => 'Precios', 'parent' => 'servicios' ) );
check( 0 === strpos( $a['card']['text'] ?? '', 'La página «Precios» quedará dentro de «Servicios».' ), 'C12: la tarjeta: ' . ( $a['card']['text'] ?? json_encode( $a['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $a );
check( $serv === (int) $P( $precios )->post_parent, 'C12: quedó dentro' );
$a = $ask( array( 'action' => 'parent', 'post' => 'Servicios', 'parent' => 'Precios' ) );
check( $no_card( $a ) && false !== strpos( $detail( $a ), 'no puede ir al revés' ) && 0 === (int) $P( $serv )->post_parent, 'C12: nunca en círculo: ' . $detail( $a ) );
$a = $ask( array( 'action' => 'parent', 'post' => 'Promoción de diciembre', 'parent' => 'Servicios' ) );
check( $no_card( $a ) && false !== strpos( $detail( $a ), 'Sólo las páginas' ), 'C12: una entrada no va dentro de otra' );
$a = $ask( array( 'action' => 'remove_parent', 'post' => 'Precios' ) );
check( false !== strpos( $a['card']['text'] ?? '', 'dejará de estar dentro de «Servicios» y quedará como página principal' ), 'C12: quitarla: ' . ( $a['card']['text'] ?? '' ) );
$yes( $a );
check( 0 === (int) $P( $precios )->post_parent, 'C12: quitada' );

/* ---------------- C13: plantilla del tema ---------------- */
$a = $ask( array( 'action' => 'template', 'post' => 'Precios', 'template' => 'ancho completo' ) );
check( 0 === strpos( $a['card']['text'] ?? '', 'La página «Precios» usará la plantilla «Ancho completo» de tu tema.' ), 'C13: la tarjeta: ' . ( $a['card']['text'] ?? json_encode( $a['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $a );
check( 'templates/full-width.php' === get_post_meta( $precios, '_wp_page_template', true ), 'C13: quedó puesta' );
$a = $ask( array( 'action' => 'template', 'post' => 'Precios', 'template' => 'Plantilla de lujo' ) );
check( $no_card( $a ) && false !== strpos( $detail( $a ), 'no tiene una plantilla «Plantilla de lujo»' ) && false !== strpos( $detail( $a ), '«Sin barra lateral»' ) && 'templates/full-width.php' === get_post_meta( $precios, '_wp_page_template', true ), 'C13: una que no existe: sin tarjeta y dice cuáles hay: ' . $detail( $a ) );
$found = $ab->execute( array( 'action' => 'search', 'post' => 'Precios' ) );
check( 'Ancho completo' === ( $found['entradas'][0]['plantilla'] ?? '' ) && in_array( 'Sin barra lateral', (array) ( $found['entradas'][0]['plantillas_del_tema'] ?? array() ), true ), 'C13: search dice cuál tiene y cuáles ofrece el tema' );
$a = $ask( array( 'action' => 'template', 'post' => 'Precios', 'template' => 'normal' ) );
check( false !== strpos( $a['card']['text'] ?? '', 'usará la plantilla normal de tu tema' ), 'C13: volver a la normal: ' . ( $a['card']['text'] ?? '' ) );
$yes( $a );
check( 'default' === get_post_meta( $precios, '_wp_page_template', true ), 'C13: con la normal' );

/* ---------------- C14: deshacer no pisa un cambio posterior ---------------- */
$yes( $ask( array( 'action' => 'template', 'post' => 'Precios', 'template' => 'Sin barra lateral' ) ) );
$late = $change();
update_post_meta( $precios, '_wp_page_template', 'templates/full-width.php' ); // Alguien la cambió a mano.
$u = $ask( array( 'action' => 'undo', 'change_id' => $late ) );
check( $no_card( $u ) && false !== strpos( $detail( $u ), 'volvió a cambiar' ) && 'templates/full-width.php' === get_post_meta( $precios, '_wp_page_template', true ), 'C14: no se deshace y lo dice: ' . json_encode( $u['tool'], JSON_UNESCAPED_UNICODE ) );

/* ---------------- C15: ninguna tarjeta lleva números ni palabras técnicas ---------------- */
check( count( $texts ) >= 20, 'C15: se revisaron las tarjetas: ' . count( $texts ) );
foreach ( $texts as $text ) {
	check( ! preg_match( '/\b(' . implode( '|', array_map( 'intval', $ids ) ) . ')\b/', $text ) && ! preg_match( '/\b(post|posts|ID|slug|draft|publish|trash|revision|template|featured|attachment|alt|undo|status)\b/i', $text ), 'C15: sin números de entradas o imágenes ni palabras técnicas: ' . $text );
}

/* ---------------- C16: las instrucciones nombran herramientas que existen ---------------- */
// Los nombres con «/» son Abilities; los de sólo guiones, nombres de herramienta (tool_name()) de las del constructor que
// el Asistente usa siempre (BUILDER_BASE) o de las Abilities que las instrucciones nombran.
preg_match_all( '/\bdigitalisimo-[a-z0-9-]+(?:\/[a-z0-9-]+)?/', $sys, $m );
$named = array_values( array_unique( array_filter( $m[0], function ( $name ) { return false !== strpos( $name, '/' ); } ) ) );
$known     = array( Digitalisimo_AI_Assistant_Tools::MORE_TOOL );
foreach ( array_merge( Digitalisimo_AI_Assistant_Tools::BUILDER_BASE, $named ) as $ability ) {
	$known[] = Digitalisimo_AI_Assistant_Tools::tool_name( $ability );
}
foreach ( array_unique( $m[0] ) as $name ) {
	check( false !== strpos( $name, '/' ) || in_array( $name, $known, true ), 'C16: «' . $name . '» de las instrucciones es una herramienta que existe' );
}
check( false !== strpos( $sys, 'créala con digitalisimo-create-page' ) && 'digitalisimo-create-page' === Digitalisimo_AI_Assistant_Tools::tool_name( 'elementor/create-page' ) && in_array( 'elementor/create-page', Digitalisimo_AI_Assistant_Tools::BUILDER_BASE, true ), 'C16: la página en blanco se crea con la herramienta del constructor (no con la del kit de ventas)' );


/* ================= Revisión crítica del 2026-12-04 (sondas en WordPress real) ================= */
$GLOBALS['user'] = 1;
$mk = function ( array $d ) { return wp_insert_post( $d + array( 'post_type' => 'post', 'post_status' => 'publish', 'post_content' => 'x', 'post_date' => '2026-11-10 08:00:00', 'post_date_gmt' => '2026-11-10 14:00:00', 'post_password' => '', 'post_author' => 1, 'post_parent' => 0 ) ); };
$gmt_in = function ( $secs ) { return array( 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + $secs ), 'post_date' => gmdate( 'Y-m-d H:i:s', time() + $secs - 6 * HOUR_IN_SECONDS ) ); };

/* ---------------- R1: papelera apagada: borra para siempre, con casilla y sin deshacer ---------------- */
$aviso = $mk( array( 'post_title' => 'Aviso temporal' ) );
$GLOBALS['trash_days'] = 0;
$a = $ask( array( 'action' => 'trash', 'post' => 'Aviso temporal' ) );
check( null !== $a['card'] && 'destructive' === ( $a['card']['kind'] ?? '' ) && true === ( $a['card']['ack'] ?? null ) && false === ( $a['card']['undo'] ?? null ), 'R1: sin papelera, mandar a la papelera lleva casilla y no promete deshacer: ' . json_encode( $a['card'], JSON_UNESCAPED_UNICODE ) );
check( 'En este sitio la papelera está apagada: se borra para siempre y no se puede deshacer.' === ( $a['card']['final'] ?? '' ) && false !== strpos( $a['card']['text'] ?? '', 'borrar para siempre la entrada «Aviso temporal»' ), 'R1: y lo dice claro: ' . ( $a['card']['text'] ?? '' ) . ' ' . ( $a['card']['final'] ?? '' ) );
$r = $route( 'rest_confirm', $req( array( 'conversation' => $a['conv'], 'action' => $a['card']['id'] ?? '', 'decision' => 'approve' ) ) );
check( is_wp_error( $r ) && null !== $P( $aviso ), 'R1: sin marcar la casilla no se borra' );
$r = $yes( $a, true );
check( 'ok' === ( $r['status'] ?? '' ) && null === $P( $aviso ) && '' === (string) ( $sent()['datos']['change_id'] ?? '' ) && false !== strpos( (string) ( $sent()['datos']['nota'] ?? '' ), 'no se puede deshacer' ), 'R1: con la casilla se borra y el resultado no ofrece deshacer: ' . json_encode( $sent(), JSON_UNESCAPED_UNICODE ) );
$ab = wp_get_ability( 'digitalisimo-ia/post-manage' );
check( 'apagada: mandar a la papelera borra para siempre' === ( $ab->execute( array( 'action' => 'search', 'post' => 'Precios' ) )['papelera'] ?? '' ), 'R1: search avisa que la papelera está apagada' );
// Deshacer «sacar de la papelera» la mandaría de vuelta: sin papelera, eso la borraría.
$GLOBALS['trash_days'] = 30;
$volver = $mk( array( 'post_title' => 'Nota para volver' ) );
$yes( $ask( array( 'action' => 'trash', 'post' => 'Nota para volver' ) ) );
$yes( $ask( array( 'action' => 'restore', 'post' => 'Nota para volver' ) ) );
$rid = $change();
$GLOBALS['trash_days'] = 0;
$u = $ask( array( 'action' => 'undo', 'change_id' => $rid ) );
check( $no_card( $u ) && false !== strpos( $detail( $u ), 'papelera de este sitio está apagada' ) && 'publish' === $P( $volver )->post_status, 'R1: deshacer «sacar de la papelera» sin papelera no la borra: ' . $detail( $u ) );
$GLOBALS['trash_days'] = 30;

/* ---------------- R2: una plantilla que el tema ya no ofrece ---------------- */
$old_tpl = 'plantilla-del-tema-anterior.php';
$vieja1 = $mk( array( 'post_type' => 'page', 'post_title' => 'Vieja uno' ) );
update_post_meta( $vieja1, '_wp_page_template', $old_tpl );
$a = $ask( array( 'action' => 'draft', 'post' => 'Vieja uno' ) );
check( false !== strpos( $a['card']['text'] ?? '', 'Su plantilla ya no existe en tu tema: quedará con la plantilla normal.' ), 'R2: la tarjeta avisa que pasa a la plantilla normal: ' . ( $a['card']['text'] ?? json_encode( $a['tool'], JSON_UNESCAPED_UNICODE ) ) );
$r = $yes( $a );
check( 'ok' === ( $r['status'] ?? '' ) && 'draft' === $P( $vieja1 )->post_status && 'default' === get_post_meta( $vieja1, '_wp_page_template', true ) && '' !== $change(), 'R2: el cambio se aplica entero (borrador y plantilla normal) y queda para deshacer: ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );
list( , $r ) = $undo( $change() );
check( 'publish' === $P( $vieja1 )->post_status && $old_tpl === get_post_meta( $vieja1, '_wp_page_template', true ), 'R2: deshacer la regresa publicada y con su plantilla de antes: ' . $P( $vieja1 )->post_status . ' ' . get_post_meta( $vieja1, '_wp_page_template', true ) );
$vieja2 = $mk( array( 'post_type' => 'page', 'post_title' => 'Vieja dos', 'post_status' => 'draft' ) );
update_post_meta( $vieja2, '_wp_page_template', $old_tpl );
$r = $yes( $ask( array( 'action' => 'schedule', 'post' => 'Vieja dos', 'date' => '2040-03-01 09:00' ) ) );
check( 'ok' === ( $r['status'] ?? '' ) && 'future' === $P( $vieja2 )->post_status && 'default' === get_post_meta( $vieja2, '_wp_page_template', true ), 'R2: programar también: ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );
$vieja3 = $mk( array( 'post_type' => 'page', 'post_title' => 'Vieja tres' ) );
update_post_meta( $vieja3, '_wp_page_template', $old_tpl );
$a = $ask( array( 'action' => 'trash', 'post' => 'Vieja tres' ) );
check( false !== strpos( $a['card']['text'] ?? '', 'quedará con la plantilla normal' ), 'R2: la papelera también lo avisa' );
$yes( $a );
list( , $r ) = $undo( $change() );
check( 'publish' === $P( $vieja3 )->post_status && $old_tpl === get_post_meta( $vieja3, '_wp_page_template', true ), 'R2: y deshacer la papelera regresa su plantilla' );

/* ---------------- R3: programada en la papelera cuya fecha ya pasó ---------------- */
$prog1 = $mk( array( 'post_title' => 'Oferta programada uno', 'post_status' => 'future' ) + $gmt_in( 2 * HOUR_IN_SECONDS ) );
$yes( $ask( array( 'action' => 'trash', 'post' => 'Oferta programada uno' ) ) );
$P( $prog1 )->post_date_gmt = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ); // Pasó su fecha estando en la papelera.
$a = $ask( array( 'action' => 'restore', 'post' => 'Oferta programada uno' ) );
check( false !== strpos( $a['card']['text'] ?? '', 'sale de la papelera en borrador' ) && false !== strpos( $a['card']['text'], 'que ya pasó' ), 'R3: la tarjeta dice que sale en borrador porque su fecha pasó: ' . ( $a['card']['text'] ?? json_encode( $a['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $a );
check( 'draft' === $P( $prog1 )->post_status, 'R3: queda en borrador, no publicada: ' . $P( $prog1 )->post_status );
$prog2 = $mk( array( 'post_title' => 'Oferta programada dos', 'post_status' => 'future' ) + $gmt_in( 2 * HOUR_IN_SECONDS ) );
$yes( $ask( array( 'action' => 'trash', 'post' => 'Oferta programada dos' ) ) );
$tid = $change();
$P( $prog2 )->post_date_gmt = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
list( $u, $r ) = $undo( $tid );
check( false !== strpos( $u['card']['text'] ?? '', 'en borrador' ) && 'draft' === $P( $prog2 )->post_status, 'R3: deshacer la papelera tampoco la publica: ' . ( $u['card']['text'] ?? '' ) . ' → ' . $P( $prog2 )->post_status );

/* ---------------- R4: deshacer «borrador» o «privada» de algo programado ---------------- */
foreach ( array( 'draft', 'private' ) as $act ) {
	$lanz = $mk( array( 'post_title' => 'Lanzamiento ' . $act, 'post_status' => 'future' ) + $gmt_in( 2 * DAY_IN_SECONDS ) );
	$date = $P( $lanz )->post_date_gmt;
	$yes( $ask( array( 'action' => $act, 'post' => 'Lanzamiento ' . $act ) ) );
	list( $u, $r ) = $undo( $change() );
	check( null !== $u['card'] && 'future' === $P( $lanz )->post_status && $date === $P( $lanz )->post_date_gmt, 'R4: deshacer «' . $act . '» de una programada la vuelve a programar: ' . json_encode( $u['tool'], JSON_UNESCAPED_UNICODE ) );
}

/* ---------------- R5: versiones de una página del constructor ---------------- */
$cons = $mk( array( 'post_type' => 'page', 'post_title' => 'Inicio del constructor', 'post_content' => 'Hola mundo' ) );
update_post_meta( $cons, '_elementor_data', '[{"color":"rojo"}]' );
$vr = make_revision( $cons, 1, '2026-12-01 09:00:00' );
update_post_meta( $cons, '_elementor_data', '[{"color":"verde"}]' );
$vv = make_revision( $cons, 2, '2026-12-02 10:00:00' );
update_post_meta( $cons, '_elementor_data', '[{"color":"azul"}]' ); // Lo de ahora, sin versión propia (sólo cambió el diseño).
$vers = $ab->execute( array( 'action' => 'search', 'post' => 'Inicio del constructor' ) )['entradas'][0]['versiones'] ?? array();
check( 2 === count( $vers ) && false === ( $vers[0]['igual_a_la_de_ahora'] ?? null ), 'R5: una versión con otro diseño no es «igual a la de ahora»: ' . json_encode( $vers, JSON_UNESCAPED_UNICODE ) );
$a = $ask( array( 'action' => 'restore_revision', 'post' => 'Inicio del constructor' ) );
check( false !== strpos( $a['card']['text'] ?? '', 'que guardó Eli Editora' ), 'R5: «la anterior» es la de verdad anterior (la del diseño verde): ' . ( $a['card']['text'] ?? json_encode( $a['tool'], JSON_UNESCAPED_UNICODE ) ) );
$r = $yes( $a );
check( 'ok' === ( $r['status'] ?? '' ) && '[{"color":"verde"}]' === get_post_meta( $cons, '_elementor_data', true ), 'R5: regresa el diseño verde: ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );
list( , $r ) = $undo( $change() );
check( 'ok' === ( $r['status'] ?? '' ) && '[{"color":"azul"}]' === get_post_meta( $cons, '_elementor_data', true ), 'R5: deshacer regresa el diseño de antes (el azul, que no tenía versión): ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );

/* ---------------- R6 y R7: quien no publica (y no tiene unfiltered_html) ---------------- */
$mapa_html = '<p>Hola</p><iframe src="https://example.com/mapa"></iframe>';
$mapa = $mk( array( 'post_title' => 'Entrada con mapa', 'post_content' => $mapa_html ) );
$borr = $mk( array( 'post_title' => 'Borrador de Eli', 'post_status' => 'draft', 'post_author' => 2 ) );
$GLOBALS['user'] = 2;
$GLOBALS['kses'] = true;
$a = $ask( array( 'action' => 'password', 'post' => 'Borrador de Eli', 'password' => 'Secreta-1' ) );
check( $no_card( $a ) && 'denied' === ( $a['tool']['status'] ?? '' ) && '' === $P( $borr )->post_password, 'R6: sin poder publicar no pone contraseña (como la REST del núcleo): ' . json_encode( $a['tool'], JSON_UNESCAPED_UNICODE ) );
$GLOBALS['user'] = 4;
$r = $yes( $ask( array( 'action' => 'draft', 'post' => 'Entrada con mapa' ) ) );
check( 'draft' === $P( $mapa )->post_status && $mapa_html === $P( $mapa )->post_content, 'R7: pasar a borrador no le quita el mapa (no vuelve a filtrar el contenido): ' . json_encode( $P( $mapa )->post_content ) );
list( , $r ) = $undo( $change() );
check( 'publish' === $P( $mapa )->post_status && $mapa_html === $P( $mapa )->post_content && true === $GLOBALS['kses'], 'R7: deshacer tampoco, y los filtros vuelven como estaban' );
$GLOBALS['user'] = 2;
$found = $ab->execute( array( 'action' => 'search', 'image' => 'Fachada de la tienda' ) );
check( ! isset( $found['imagenes'] ) && isset( $found['imagenes_nota'] ), 'R7: quien no sube archivos no ve la biblioteca al buscar: ' . json_encode( $found, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['kses'] = false;
$GLOBALS['user'] = 1;

/* ---------------- R8: la contraseña no queda en claro en el registro ---------------- */
$yes( $ask( array( 'action' => 'password', 'post' => 'Entrada con mapa', 'password' => 'Clave-Nueva-77' ) ) );
$pid = $change();
$yes( $ask( array( 'action' => 'remove_password', 'post' => 'Entrada con mapa' ) ) );
$log = serialize( get_option( 'digitalisimo_ai_post_manage_changes' ) );
check( false === strpos( $log, 'Clave-Nueva-77' ) && false === strpos( $log, 'Clientes2026' ), 'R8: ninguna contraseña queda en claro en el registro' );
list( , $r ) = $undo( $change() );
check( 'Clave-Nueva-77' === $P( $mapa )->post_password, 'R8: y deshacer regresa la de antes' );

/* ---------------- R9: anotada destructiva para el MCP; en el Asistente, por acción ---------------- */
$def = Digitalisimo_AI_Post_Manage::definition();
check( true === ( $def['meta']['annotations']['destructive'] ?? null ) && 'write' === Digitalisimo_AI_Post_Manage::kind( 'destructive', 'digitalisimo-ia/post-manage', array( 'action' => 'schedule' ) ) && 'destructive' === Digitalisimo_AI_Post_Manage::kind( 'write', 'digitalisimo-ia/post-manage', array( 'action' => 'DELETE' ) ), 'R9: el MCP la ve destructiva; el Asistente, acción por acción' );

/* ---------------- R11: deshacer «quitar padre» si después se armó al revés ---------------- */
$alfa = $mk( array( 'post_type' => 'page', 'post_title' => 'Pagina Alfa' ) );
$beta = $mk( array( 'post_type' => 'page', 'post_title' => 'Pagina Beta' ) );
$P( $alfa )->post_parent = $beta;
$yes( $ask( array( 'action' => 'remove_parent', 'post' => 'Pagina Alfa' ) ) );
$c1 = $change();
$yes( $ask( array( 'action' => 'parent', 'post' => 'Pagina Beta', 'parent' => 'Pagina Alfa' ) ) );
$u = $ask( array( 'action' => 'undo', 'change_id' => $c1 ) );
check( $no_card( $u ) && false !== strpos( $detail( $u ), 'una dentro de la otra' ) && 0 === (int) $P( $alfa )->post_parent && $alfa === (int) $P( $beta )->post_parent, 'R11: no se deshace si haría un círculo, y lo dice: ' . $detail( $u ) );

/* ---------------- R12: regresar una versión con tope de versiones ---------------- */
$tope = $mk( array( 'post_title' => 'Tope de versiones', 'post_content' => 'Versión C' ) );
$vc = make_revision( $tope, 1, '2026-12-01 09:00:00' );
$P( $tope )->post_content = 'Versión D';
make_revision( $tope, 1, '2026-12-02 09:00:00' );
$P( $tope )->post_content = 'Versión E (sin versión propia)';
$GLOBALS['rev_limit'] = 2;
$r = $yes( $ask( array( 'action' => 'restore_revision', 'post' => 'Tope de versiones', 'revision_id' => $vc ) ) );
check( 'ok' === ( $r['status'] ?? '' ) && 'Versión C' === $P( $tope )->post_content, 'R12: con el tope lleno, regresar a la más vieja funciona (guardar la de ahora no la borra antes): ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );
list( , $r ) = $undo( $change() );
check( 'Versión E (sin versión propia)' === $P( $tope )->post_content, 'R12: y deshacer regresa lo que había, aunque no tuviera versión' );
unset( $GLOBALS['rev_limit'] );

/* ---------------- R13: la contraseña cifrada del registro ---------------- */
$clave = $mk( array( 'post_title' => 'Entrada con clave', 'post_password' => 'Vieja-1' ) );
$yes( $ask( array( 'action' => 'remove_password', 'post' => 'Entrada con clave' ) ) );
$rm = $change();
$GLOBALS['salt'] = 'sal-dos'; // Cambiaron las claves del sitio: la de antes ya no se puede descifrar.
$u = $ask( array( 'action' => 'undo', 'change_id' => $rm ) );
check( $no_card( $u ) && false !== strpos( $detail( $u ), 'No puedo regresar la contraseña de antes; ponle una nueva' ) && '' === $P( $clave )->post_password, 'R13: sin poder descifrarla, deshacer se niega (no la deja como si nada): ' . json_encode( $u['tool'], JSON_UNESCAPED_UNICODE ) );
$r = Digitalisimo_AI_Post_Manage::permission( array( 'action' => 'undo', 'change_id' => $rm ) );
check( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'ponle una nueva' ) && '' === $P( $clave )->post_password, 'R13: tampoco por el MCP (el permiso ya lo niega con el motivo)' );
unset( $GLOBALS['salt'] );
$yes( $ask( array( 'action' => 'password', 'post' => 'Entrada con clave', 'password' => 'dgpm1:mi-clave' ) ) );
check( 'dgpm1:mi-clave' === $P( $clave )->post_password, 'R13: una contraseña nueva que empieza como las cifradas se guarda tal cual: ' . json_encode( $P( $clave )->post_password ) );
list( , $r ) = $undo( $change() );
check( '' === $P( $clave )->post_password, 'R13: y deshacerla la quita (no tenía)' );

/* ---------------- R14: detalles ---------------- */
foreach ( array( 'Foto del equipo uno', 'Foto del equipo dos' ) as $i => $t ) {
	$f = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/jpeg', 'post_title' => $t, 'post_author' => 1 ) );
	update_post_meta( $f, '_wp_attached_file', '2026/12/foto-equipo-' . $i . '.jpg' );
}
$GLOBALS['user'] = 2; // Sin upload_files.
$a = $ask( array( 'action' => 'featured_image', 'post' => 'Promoción de diciembre', 'image' => 'foto del equipo' ) );
check( $no_card( $a ) && false !== strpos( $detail( $a ), 'Hace falta el nombre exacto' ) && false === strpos( $detail( $a ), 'Foto del equipo uno' ) && false === strpos( $detail( $a ), 'foto-equipo' ), 'R14: a quien no ve la biblioteca no se le listan las imágenes parecidas: ' . $detail( $a ) );
$GLOBALS['user'] = 1;
$a = $ask( array( 'action' => 'featured_image', 'post' => 'Promoción de diciembre', 'image' => 'foto del equipo' ) );
check( false !== strpos( $detail( $a ), 'Foto del equipo uno' ), 'R14: a quien sí la ve, se le dicen cuáles' );
check( is_callable( array( 'Digitalisimo_AI_Post_Manage', 'trash_days_on' ) ) && Digitalisimo_AI_Post_Manage::trash_days_on( -1 ) && Digitalisimo_AI_Post_Manage::trash_days_on( 'abc' ) && Digitalisimo_AI_Post_Manage::trash_days_on( 30 ) && ! Digitalisimo_AI_Post_Manage::trash_days_on( 0 ) && ! Digitalisimo_AI_Post_Manage::trash_days_on( '0' ) && ! Digitalisimo_AI_Post_Manage::trash_days_on( '' ), 'R14: la papelera se considera apagada sólo cuando WordPress la apaga (0 o vacío; un negativo o un texto, no)' );
$GLOBALS['trash_days'] = 0;
$a = $ask( array( 'action' => 'delete', 'post' => 'Precios' ) );
check( $no_card( $a ) && false === strpos( $detail( $a ), 'se puede recuperar' ) && false !== strpos( $detail( $a ), 'papelera está apagada' ), 'R14: con la papelera apagada no promete recuperarla: ' . $detail( $a ) );
$GLOBALS['trash_days'] = 30;

/* ---------------- R10: más parecidas de las que se pueden revisar ---------------- */
for ( $i = 1; $i <= 101; $i++ ) {
	$mk( array( 'post_title' => 'Jornada ' . $i . ' de la liga local' ) );
}
$a = $ask( array( 'action' => 'trash', 'post' => 'liga local' ) );
check( $no_card( $a ) && false !== strpos( $detail( $a ), 'Hay más de 100' ), 'R10: con más de cien parecidas pide precisar: ' . $detail( $a ) );
check( false !== strpos( (string) ( $ab->execute( array( 'action' => 'search', 'post' => 'liga local' ) )['hay_mas'] ?? '' ), 'más de 100' ), 'R10: search también lo avisa' );

echo "OK ia-assistant-contenido: {$checks} comprobaciones\n";
