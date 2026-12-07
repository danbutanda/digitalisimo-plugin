<?php
/**
 * IA Tools · segunda tanda de fallas del Asistente IA vistas en conversaciones reales (2026-12-07), sin WordPress y con
 * el modelo simulado (`digitalisimo_ai_assistant_pre_model`):
 *   D8  deshacer en borradores: cada cambio sin tarjeta a un borrador del Asistente (DRAFT_EDITORS) guarda antes una
 *       copia; editar dos veces y deshacer (post-manage, action undo, con el change_id que trae la nota o el último de
 *       la persona) lo deja igual a la versión 1, sin tarjeta; un borrador retocado a mano después no se deshace; ya
 *       publicado, la tarjeta lo avisa y lo restaurado pasa por el filtro (kses) de quien deshace;
 *   N5  las notas (entradas del blog) se escriben con `digitalisimo-ia/post-create`, con el formato de las ya publicadas
 *       del sitio: en un sitio con entradas clásicas, la nota trae su HTML (limpio) en el contenido, sin datos del
 *       constructor, con su categoría, sus etiquetas, su autor, su imagen principal y su extracto, en borrador y sin
 *       tarjeta; si las del sitio son del constructor con un solo editor de texto, la nota sale igual;
 *   I6  imágenes: `image_resize` hace una COPIA de ancho × alto exactos (recorte centrado o encaje), sin tocar la
 *       original, que pasa por el WebP del sitio; `image_rename` cambia el nombre del archivo y de sus tamaños con el
 *       del título y actualiza el adjunto, o hace una copia con el nombre nuevo si la imagen se usa por su dirección;
 *       las dos con tarjeta en llano y deshacer;
 *   I7  revisión crítica: con todos los nombres ocupados no se renombra y rename() nunca pisa un archivo; una copia
 *       usada por su número (logo, cabecera, ícono, galería de un producto, imagen de una categoría, constructor) se
 *       conserva al deshacer; si otro adjunto comparte el archivo, copia; no se deshace un nombre si la dirección nueva
 *       ya se usa; los usos en extracto, dirección codificada, comentario y categoría; una búsqueda por petición; la
 *       copia de una foto girada por EXIF sale de la ya girada;
 *   V1  la tarjeta de la vista previa (`create-preview-link`) dice cuánto dura el enlace (lo pedido, 24 horas si no,
 *       de 5 minutos a 7 días; 24 horas para quien no puede publicar) y si los enlaces de antes dejan de funcionar.
 * El «ya está así» de comentarios, ajustes del sitio y post-manage (13b) está en tests/ia-assistant-comentarios.php
 * (K5), tests/ia-assistant-ajustes-sitio.php (A9) y tests/ia-assistant-contenido.php (C6).
 * Falla con be357eec. Uso: php tests/ia-assistant-fallas2.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '' ) as $part ) require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
foreach ( array( 'post-terms', 'post-manage', 'post-create' ) as $part ) {
	// Con el código anterior la clase nueva no existe: la prueba sigue hasta sus comprobaciones, que fallan.
	$file = dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-' . $part . '.php';
	if ( file_exists( $file ) ) require_once $file;
}

/* ---------------- Lo que falta del WordPress mínimo ---------------- */
function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; }
function wp_basename( $p ) { return basename( (string) $p ); }
function get_post_types( $args = array(), $output = 'names' ) { return array( 'post' => 'post', 'page' => 'page' ); }
function is_post_type_hierarchical( $t ) { return 'page' === $t; }
function post_type_supports( $t, $f ) { return 'thumbnail' === $f; }
// Como kses en WordPress: quien no tiene unfiltered_html guarda el contenido filtrado, salvo con los filtros quitados.
$GLOBALS['kses_off'] = false;
function has_filter( $hook, $cb = false ) { return 'content_save_pre' === $hook && 'wp_filter_post_kses' === $cb ? ( ! current_user_can( 'unfiltered_html' ) && ! $GLOBALS['kses_off'] ? 10 : false ) : ! empty( $GLOBALS['hooks'][ $hook ] ); }
function kses_remove_filters() { $GLOBALS['kses_off'] = true; }
function kses_init_filters() { $GLOBALS['kses_off'] = false; }
function wp_update_post( $data, $err = false ) {
	$id = (int) $data['ID'];
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) return $err ? new WP_Error( 'invalid_post', 'No existe.' ) : 0;
	if ( isset( $data['post_content'] ) && has_filter( 'content_save_pre', 'wp_filter_post_kses' ) ) $data['post_content'] = wp_slash( wp_kses_post( wp_unslash( $data['post_content'] ) ) );
	foreach ( $data as $k => $v ) if ( 'ID' !== $k ) $GLOBALS['posts'][ $id ]->$k = is_string( $v ) ? wp_unslash( $v ) : $v;
	return $id;
}

// Categorías y etiquetas, como WordPress (lo que usa Digitalisimo_AI_Post_Terms).
$tcap = (object) array( 'assign_terms' => 'edit_posts', 'edit_terms' => 'manage_categories', 'manage_terms' => 'manage_categories', 'delete_terms' => 'manage_categories' );
$GLOBALS['taxonomies'] = array(
	'category' => (object) array( 'name' => 'category', 'public' => true, 'show_ui' => true, 'hierarchical' => true, 'object_type' => array( 'post' ), 'labels' => (object) array( 'name' => 'Categorías', 'singular_name' => 'Categoría' ), 'cap' => $tcap ),
	'post_tag' => (object) array( 'name' => 'post_tag', 'public' => true, 'show_ui' => true, 'hierarchical' => false, 'object_type' => array( 'post' ), 'labels' => (object) array( 'name' => 'Etiquetas', 'singular_name' => 'Etiqueta' ), 'cap' => (object) array( 'assign_terms' => 'edit_posts', 'edit_terms' => 'edit_posts', 'manage_terms' => 'manage_categories', 'delete_terms' => 'manage_categories' ) ),
);
$GLOBALS['terms'] = array(); $GLOBALS['rel'] = array(); $GLOBALS['next_term'] = 1;
function get_taxonomy( $t ) { return $GLOBALS['taxonomies'][ $t ] ?? false; }
function taxonomy_exists( $t ) { return isset( $GLOBALS['taxonomies'][ $t ] ); }
function is_taxonomy_hierarchical( $t ) { return ! empty( $GLOBALS['taxonomies'][ $t ]->hierarchical ); }
function get_object_taxonomies( $type, $output = 'names' ) { $out = array(); foreach ( $GLOBALS['taxonomies'] as $name => $tax ) if ( in_array( is_object( $type ) ? $type->post_type : $type, $tax->object_type, true ) ) $out[ $name ] = 'objects' === $output ? $tax : $name; return 'objects' === $output ? $out : array_values( $out ); }
function make_term( $name, $tax ) { $id = $GLOBALS['next_term']++; $GLOBALS['terms'][ $id ] = (object) array( 'term_id' => $id, 'term_taxonomy_id' => $id, 'name' => $name, 'slug' => sanitize_title( remove_accents( $name ) ), 'taxonomy' => $tax, 'parent' => 0, 'description' => '', 'count' => 0 ); return $id; }
function get_term( $id, $tax = '' ) { $t = $GLOBALS['terms'][ (int) ( is_object( $id ) ? $id->term_id : $id ) ] ?? null; return $t && ( '' === $tax || $t->taxonomy === $tax ) ? clone $t : null; }
function get_terms( $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['terms'] as $t ) {
		if ( isset( $args['taxonomy'] ) && ! in_array( $t->taxonomy, (array) $args['taxonomy'], true ) ) continue;
		if ( isset( $args['parent'] ) && (int) $t->parent !== (int) $args['parent'] ) continue;
		if ( isset( $args['slug'] ) && ! in_array( $t->slug, (array) $args['slug'], true ) ) continue;
		if ( isset( $args['search'] ) && false === mb_stripos( remove_accents( $t->name ), remove_accents( (string) $args['search'] ) ) && false === stripos( $t->slug, (string) $args['search'] ) ) continue;
		$out[] = get_term( $t->term_id );
	}
	return 'ids' === ( $args['fields'] ?? '' ) ? array_map( function ( $t ) { return $t->term_id; }, $out ) : $out;
}
function wp_insert_term( $name, $tax, $args = array() ) { $name = wp_unslash( $name ); foreach ( $GLOBALS['terms'] as $t ) if ( $t->taxonomy === $tax && $t->slug === sanitize_title( remove_accents( $name ) ) ) return new WP_Error( 'term_exists', 'Ya existe.', $t->term_id ); $id = make_term( $name, $tax ); return array( 'term_id' => $id, 'term_taxonomy_id' => $id ); }
function wp_get_object_terms( $id, $tax, $args = array() ) { $ids = $GLOBALS['rel'][ (int) $id ][ $tax ] ?? array(); return 'ids' === ( $args['fields'] ?? '' ) ? $ids : array_values( array_filter( array_map( 'get_term', $ids ) ) ); }
function wp_set_object_terms( $id, $terms, $tax, $append = false ) { $ids = array_values( array_unique( array_map( 'intval', (array) $terms ) ) ); $GLOBALS['rel'][ (int) $id ][ $tax ] = $ids; return $ids; }
function get_objects_in_term( $id, $tax ) { $out = array(); foreach ( $GLOBALS['rel'] as $p => $by ) if ( in_array( (int) $id, $by[ $tax ] ?? array(), true ) ) $out[] = (string) $p; return $out; }
function get_term_meta( $id, $key = '', $single = false ) { return '' === $key ? array() : ( $single ? '' : array() ); }
function get_post_type( $id ) { $p = get_post( $id ); return $p ? $p->post_type : false; }
function user_can( $user, $cap ) { $id = is_object( $user ) ? $user->ID : (int) $user; return in_array( $cap, $GLOBALS['users'][ $id ]['caps'] ?? array(), true ); }
function get_users( $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['users'] as $id => $u ) {
		if ( isset( $args['include'] ) && ! in_array( $id, (array) $args['include'], true ) ) continue;
		if ( isset( $args['capability'] ) && ! array_intersect( (array) $args['capability'], $u['caps'] ) ) continue;
		$o = (object) array( 'ID' => $id, 'display_name' => $u['name'], 'user_login' => $u['login'] ?? '', 'user_email' => ( $u['login'] ?? '' ) . '@sitio.test', 'user_nicename' => $u['login'] ?? '' );
		$q = isset( $args['search'] ) ? mb_strtolower( trim( (string) $args['search'], '*' ) ) : '';
		if ( '' !== $q && false === mb_strpos( mb_strtolower( $o->display_name ), $q ) && false === mb_strpos( mb_strtolower( $o->user_login ), $q ) ) continue;
		$out[] = $o;
	}
	return $out;
}

$GLOBALS['users'] = array(
	1 => array( 'name' => 'Ana Admin', 'login' => 'ana', 'caps' => array( 'edit_posts', 'edit_others_posts', 'publish_posts', 'upload_files', 'manage_categories', 'manage_options', 'read', 'unfiltered_html' ) ),
	2 => array( 'name' => 'Beto Redactor', 'login' => 'beto', 'caps' => array( 'edit_posts', 'read' ) ),
);
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
$ab_meta = function ( $readonly, $destructive ) { return array( 'annotations' => array( 'readonly' => $readonly, 'destructive' => $destructive ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) ); };
$can     = function () { return current_user_can( 'edit_posts' ); };

// El constructor: crear una página en blanco y cambiar sus elementos (escribe el diseño y el texto de la página).
wp_register_ability( 'elementor/create-page', array( 'label' => 'Crear página', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'title' => array( 'type' => 'string' ), 'post_id' => array( 'type' => 'integer' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) {
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => $in['title'] ?? 'Sin título', 'post_content' => '', 'post_excerpt' => '', 'post_author' => get_current_user_id(), 'post_name' => 'borrador-' . count( $GLOBALS['posts'] ) ) );
	update_post_meta( $id, '_elementor_data', '[]' );
	return array( 'id' => $id, 'status' => 'draft' );
}, 'meta' => $ab_meta( false, false ) ) );
wp_register_ability( 'elementor/manage-elements', array( 'label' => 'Cambiar elementos', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'text' => array( 'type' => 'string' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) {
	$id   = (int) $in['post_id'];
	$data = wp_json_encode( array( array( 'id' => 'a1', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => $in['text'] ) ) ) );
	update_post_meta( $id, '_elementor_data', wp_slash( $data ) );
	update_post_meta( $id, '_elementor_page_settings', array( 'hide_title' => 'yes', 'version' => $in['text'] ) );
	$GLOBALS['posts'][ $id ]->post_content = '<h2>' . $in['text'] . '</h2>';
	return array( 'ok' => true );
}, 'meta' => $ab_meta( false, false ) ) );
if ( class_exists( 'Digitalisimo_AI_Post_Manage' ) ) Digitalisimo_AI_Post_Manage::init();
if ( class_exists( 'Digitalisimo_AI_Post_Create' ) ) Digitalisimo_AI_Post_Create::init();
Digitalisimo_AI_Assistant_Ability::register();
do_action( 'wp_abilities_api_init' );

$GLOBALS['script'] = array(); $GLOBALS['model_calls'] = array();
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['model_calls'][] = $request; $next = $GLOBALS['script'] ? array_shift( $GLOBALS['script'] ) : 'Listo.'; return $next instanceof Closure ? $next( $request ) : $next; } );
$req    = function ( array $params = array() ) { return new WP_REST_Request( $params, array( 'X-Digitalisimo-Assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) ); };
$events = function ( $response ) { check( $response instanceof WP_REST_Response, 'La ruta responde con eventos: ' . ( is_wp_error( $response ) ? $response->get_error_message() : gettype( $response ) ) ); return $response instanceof WP_REST_Response ? $response->data['events'] : array(); };
$of     = function ( $events, $type ) { return array_values( array_filter( $events, function ( $e ) use ( $type ) { return $e['type'] === $type; } ) ); };
$call   = function ( $name, array $input = array() ) { static $n = 0; return array( 'id' => 'toolu_g' . ( ++$n ), 'name' => $name, 'input' => $input ); };
$say    = function ( $text, $conversation = 0 ) use ( $events, $req ) { return $events( Digitalisimo_AI_Assistant::rest_message( $req( array_filter( array( 'message' => $text, 'conversation' => $conversation ) ) ) ) ); };
$yes    = function ( $conv, array $card ) use ( $events, $req, $of ) { $GLOBALS['script'] = array( 'Listo.' ); return $of( $events( Digitalisimo_AI_Assistant::rest_confirm( $req( array( 'conversation' => $conv, 'action' => $card['id'] ?? '', 'decision' => 'approve' ) ) ) ), 'tool' )[0]['message'] ?? array(); };
$sent   = function () { $last = end( $GLOBALS['model_calls'] )['messages']; foreach ( array_reverse( $last ) as $m ) if ( 'tool' === $m['role'] ) return json_decode( $m['content'], true ); return null; };
$tools  = function ( $ev ) use ( $of ) { return array_map( function ( $e ) { return $e['message']; }, $of( $ev, 'tool' ) ); };
$pm     = function ( $id, $k ) { return $GLOBALS['meta'][ $id ][ $k ] ?? ''; };

/* ---------------- D8: deshacer en borradores ---------------- */
$GLOBALS['user'] = 1;
$GLOBALS['script'] = array( array( 'text' => 'Creo el borrador.', 'calls' => array( $call( 'digitalisimo-create-page', array( 'title' => 'Nosotros' ) ) ) ), 'Listo.' );
$ev   = $say( 'hazme la página nosotros' );
$conv = (int) $ev[0]["id"];
$page = Digitalisimo_AI_Assistant_Tools::created_id( $sent()['datos'] ?? null );
check( $page > 0 && 'draft' === $GLOBALS['posts'][ $page ]->post_status, 'D8: el borrador existe' );
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-manage-elements', array( 'post_id' => $page, 'text' => 'Version 1' ) ) ) ), 'Listo.' );
$ev = $say( 'ponle el título Versión 1', $conv );
$v1 = array( $pm( $page, '_elementor_data' ), $GLOBALS['posts'][ $page ]->post_content, $pm( $page, '_elementor_page_settings' ) );
check( ! $of( $ev, 'confirm' ) && 'draft' === ( $tools( $ev )[0]['kind'] ?? '' ) && false !== strpos( $v1[0], 'Version 1' ), 'D8: editar el borrador corre sin tarjeta: ' . json_encode( $tools( $ev ), JSON_UNESCAPED_UNICODE ) );
$note1 = (string) ( $sent()['nota'] ?? '' );
check( (bool) preg_match( '/digitalisimo-ia-post-manage con action undo y change_id ([a-f0-9]+)/', $note1, $m1 ), 'D8: el resultado dice con qué se deshace: ' . $note1 );
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-manage-elements', array( 'post_id' => $page, 'text' => 'Version 2' ) ) ) ), 'Listo.' );
$say( 'mejor Versión 2', $conv );
check( false !== strpos( $pm( $page, '_elementor_data' ), 'Version 2' ), 'D8: la segunda edición se aplicó' );
preg_match( '/change_id ([a-f0-9]+)/', (string) ( $sent()['nota'] ?? '' ), $m2 );
check( isset( $m2[1], $m1[1] ) && $m2[1] !== $m1[1], 'D8: cada edición tiene su propio change_id' );
// Deshacer el último cambio, sin decir cuál: queda igual a la versión 1, sin tarjeta (es su borrador).
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-ia-post-manage', array( 'action' => 'undo' ) ) ) ), 'Listo.' );
$ev = $say( 'regrésalo como estaba', $conv );
check( ! $of( $ev, 'confirm' ) && 'ok' === ( $tools( $ev )[0]['status'] ?? '' ), 'D8: deshacer el cambio de su borrador corre sin tarjeta: ' . json_encode( $tools( $ev ), JSON_UNESCAPED_UNICODE ) );
check( array( $pm( $page, '_elementor_data' ), $GLOBALS['posts'][ $page ]->post_content, $pm( $page, '_elementor_page_settings' ) ) === $v1, 'D8: editar dos veces y deshacer deja la versión 1 (diseño, texto y ajustes): ' . $pm( $page, '_elementor_data' ) );
check( 'clean' === Digitalisimo_AI_Assistant_Tools::draft_state( $page, array( $page ) ), 'D8: y lo puede seguir editando sin tarjeta' );
// El de la versión 1 sigue: deshacerlo con su change_id deja el borrador como salió.
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-ia-post-manage', array( 'action' => 'undo', 'change_id' => $m1[1] ?? '' ) ) ) ), 'Listo.' );
$ev = $say( 'quítale también eso', $conv );
check( ! $of( $ev, 'confirm' ) && '[]' === $pm( $page, '_elementor_data' ) && '' === $GLOBALS['posts'][ $page ]->post_content, 'D8: con su change_id, el primero también: ' . json_encode( $tools( $ev ), JSON_UNESCAPED_UNICODE ) );
// Retocado a mano después de un cambio del Asistente: no se deshace (se perdería lo de la persona).
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-manage-elements', array( 'post_id' => $page, 'text' => 'Version 3' ) ) ) ), 'Listo.' );
$say( 'ponle Versión 3', $conv );
preg_match( '/change_id ([a-f0-9]+)/', (string) ( $sent()['nota'] ?? '' ), $m3 );
$GLOBALS['posts'][ $page ]->post_content = '<h2>Version 3</h2><p>Lo escribió la persona.</p>';
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-ia-post-manage', array( 'action' => 'undo', 'change_id' => $m3[1] ?? '' ) ) ) ), 'Listo.' );
$ev = $say( 'deshazlo', $conv );
check( ! $of( $ev, 'confirm' ) && false !== strpos( (string) ( $tools( $ev )[0]['detail'] ?? '' ), 'volvió a cambiar' ) && false !== strpos( $GLOBALS['posts'][ $page ]->post_content, 'la persona' ), 'D8: retocado a mano, no se deshace: ' . json_encode( $tools( $ev ), JSON_UNESCAPED_UNICODE ) );
check( count( (array) $pm( $page, Digitalisimo_AI_Post_Manage::DRAFT_SNAPSHOTS ) ) <= Digitalisimo_AI_Post_Manage::DRAFT_KEEP, 'D8: las copias tienen tope' );

// Ya publicado: deshacer un cambio que el Asistente hizo cuando era borrador lo avisa en la tarjeta, y lo restaurado
// pasa por el mismo filtro que cualquier escritura de quien deshace.
$GLOBALS['user'] = 1;
$pubd = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Promoción', 'post_content' => '<p>Antes</p>', 'post_excerpt' => '', 'post_author' => 1, 'post_name' => 'promocion' ) );
$tok  = Digitalisimo_AI_Post_Manage::before_draft_edit( array( 'post_id' => $pubd ) );
$GLOBALS['posts'][ $pubd ]->post_content = '<p>Después</p>';
$pcid = Digitalisimo_AI_Post_Manage::after_draft_edit( $tok );
$GLOBALS['meta'][ $pubd ][ Digitalisimo_AI_Post_Manage::DRAFT_SNAPSHOTS ][ $tok['snapshot'] ]['content'] = '<p>Antes</p><script>alert(1)</script>';
$GLOBALS['posts'][ $pubd ]->post_status = 'publish';
$card = Digitalisimo_AI_Post_Manage::card( array( 'action' => 'undo', 'change_id' => $pcid ) );
check( false !== strpos( (string) ( $card['final'] ?? '' ), 'Ya está publicada: lo que se ve en tu sitio cambia' ), 'D8: deshacer el cambio de un borrador ya publicado lo avisa: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['user'] = 2;
$r = Digitalisimo_AI_Post_Manage::execute( array( 'action' => 'undo', 'change_id' => $pcid ) );
check( is_array( $r ) && ! empty( $r['ok'] ) && false !== strpos( $GLOBALS['posts'][ $pubd ]->post_content, '<p>Antes</p>' ) && false === strpos( $GLOBALS['posts'][ $pubd ]->post_content, '<script' ) && false === $GLOBALS['kses_off'], 'D8: lo restaurado pasa por el filtro de quien deshace: ' . $GLOBALS['posts'][ $pubd ]->post_content );
$GLOBALS['user'] = 1;

/* ---------------- N5: las notas, con el formato de las entradas del sitio ---------------- */
$GLOBALS['user'] = 1;
$noticias = make_term( 'Noticias', 'category' );
$agua     = make_term( 'agua', 'post_tag' );
$clasica  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Cómo cuidar tu tinaco', 'post_content' => '<p>Lávalo cada seis meses.</p>', 'post_excerpt' => '', 'post_author' => 1, 'post_name' => 'como-cuidar-tu-tinaco' ) );
$GLOBALS['rel'][ $clasica ]['category'] = array( $noticias );
$fachada  = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/webp', 'post_title' => 'Fachada de la tienda', 'post_author' => 1 ) );
update_post_meta( $fachada, '_wp_attached_file', '2026/11/fachada.webp' );
$def = class_exists( 'Digitalisimo_AI_Post_Create' ) ? Digitalisimo_AI_Post_Create::definition() : array( 'description' => '' );
check( false !== strpos( (string) $def['description'], 'Las entradas, con el formato de las ya publicadas del sitio' ) && mb_strlen( (string) $def['description'] ) <= 2000, 'N5: la descripción lo dice y cabe sin cortarse (' . mb_strlen( (string) $def['description'] ) . ')' );
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
check( isset( Digitalisimo_AI_Assistant_Tools::offered( $catalog )['digitalisimo-ia/post-create'] ) && in_array( 'digitalisimo-ia/post-create', (array) apply_filters( 'elementor/mcp/server/tools', array() ), true ), 'N5: se le ofrece al modelo y está en el MCP del sitio' );
$nota_in = array( 'title' => 'Cinco tips para ahorrar agua', 'content' => '<h2>Tip 1</h2><p>Cierra la llave al <strong>lavarte</strong> los dientes.</p><script>alert(1)</script><ul><li>Revisa fugas</li></ul>', 'excerpt' => 'Ideas sencillas para gastar menos agua.', 'categories' => array( 'noticias' ), 'tags' => array( 'agua', 'ahorro' ), 'author' => 'Beto', 'image' => 'Fachada de la tienda' );
$GLOBALS['script'] = array( array( 'text' => 'Escribo la nota.', 'calls' => array( $call( 'digitalisimo-ia-post-create', $nota_in ) ) ), 'Listo.' );
$ev   = $say( 'escribe una nota sobre cómo ahorrar agua' );
$nconv = (int) $ev[0]['id'];
$got  = $sent();
$nota = (int) ( $got['datos']['post_id'] ?? 0 );
$np   = $GLOBALS['posts'][ $nota ] ?? null;
check( ! $of( $ev, 'confirm' ) && 'draft' === ( $tools( $ev )[0]['kind'] ?? '' ) && 'ok' === ( $tools( $ev )[0]['status'] ?? '' ), 'N5: la nota se escribe en borrador sin tarjeta: ' . json_encode( $tools( $ev ), JSON_UNESCAPED_UNICODE ) );
check( $np && 'post' === $np->post_type && 'draft' === $np->post_status && 'Cinco tips para ahorrar agua' === $np->post_title, 'N5: es una entrada, en borrador, con su título' );
check( $np && false !== strpos( $np->post_content, '<h2>Tip 1</h2>' ) && false !== strpos( $np->post_content, '<strong>lavarte</strong>' ) && false === strpos( $np->post_content, '<script' ), 'N5: su texto va en el contenido, limpio: ' . ( $np->post_content ?? '' ) );
check( '' === $pm( $nota, '_elementor_data' ) && '' === $pm( $nota, '_elementor_edit_mode' ) && false === strpos( json_encode( $GLOBALS['meta'][ $nota ] ?? array() ), 'e-' . 'heading' ), 'N5: sin datos del constructor (el sitio usa el editor clásico)' );
check( array( $noticias ) === ( $GLOBALS['rel'][ $nota ]['category'] ?? null ), 'N5: con su categoría: ' . json_encode( $GLOBALS['rel'][ $nota ] ?? null ) );
check( array( 'agua', 'ahorro' ) === ( $got['datos']['etiquetas'] ?? null ), 'N5: con sus etiquetas (la que faltaba, creada): ' . json_encode( $got['datos'] ?? null, JSON_UNESCAPED_UNICODE ) );
check( $np && 2 === (int) $np->post_author && 'Beto Redactor' === ( $got['datos']['autor'] ?? '' ), 'N5: con su autor' );
check( $fachada === (int) $pm( $nota, '_thumbnail_id' ) && 'Ideas sencillas para gastar menos agua.' === ( $np->post_excerpt ?? '' ), 'N5: con su imagen principal y su extracto' );
check( false !== strpos( (string) ( $got['datos']['formato'] ?? '' ), 'clásico' ) && false !== strpos( (string) ( $got['datos']['edit_url'] ?? '' ), 'post=' . $nota ) && '' !== (string) ( $got['datos']['preview_url'] ?? '' ), 'N5: dice el formato y trae los enlaces para verla y editarla: ' . json_encode( $got['datos'] ?? null, JSON_UNESCAPED_UNICODE ) );
check( 1 === (int) $pm( $nota, Digitalisimo_AI_Assistant_Tools::DRAFT_META ) && 'clean' === Digitalisimo_AI_Assistant_Tools::draft_state( $nota, array() ), 'N5: queda como borrador del Asistente (lo puede seguir corrigiendo)' );
// Corregirla: con su post_id, sin tarjeta, y se puede deshacer.
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-ia-post-create', array( 'post_id' => $nota, 'content' => '<p>Texto corregido.</p>' ) ) ) ), 'Listo.' );
$ev  = $say( 'cámbiale el texto', $nconv );
$got = $sent();
check( ! $of( $ev, 'confirm' ) && '<p>Texto corregido.</p>' === $GLOBALS['posts'][ $nota ]->post_content && $nota === (int) ( $got['datos']['post_id'] ?? 0 ) && 'Cinco tips para ahorrar agua' === $GLOBALS['posts'][ $nota ]->post_title, 'N5: corregir su nota la reescribe, sin tarjeta: ' . json_encode( $tools( $ev ), JSON_UNESCAPED_UNICODE ) );
preg_match( '/change_id ([a-f0-9]+)/', (string) ( $got['nota'] ?? '' ), $mn );
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-ia-post-manage', array( 'action' => 'undo', 'change_id' => $mn[1] ?? '' ) ) ) ), 'Listo.' );
$say( 'mejor como estaba', $nconv );
check( false !== strpos( $GLOBALS['posts'][ $nota ]->post_content, '<h2>Tip 1</h2>' ), 'N5: y deshacer la corrección regresa el texto de antes' );
// Retocada a mano: reescribirla pide tarjeta.
$GLOBALS['posts'][ $nota ]->post_content .= '<p>Lo agregó la persona.</p>';
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-ia-post-create', array( 'post_id' => $nota, 'content' => '<p>Otra vez.</p>' ) ) ) ), 'Listo.' );
$ev = $say( 'reescríbela', $nconv );
check( $of( $ev, 'confirm' ) && false !== strpos( $GLOBALS['posts'][ $nota ]->post_content, 'la persona' ) && 0 === strpos( (string) ( $of( $ev, 'confirm' )[0]['action']['text'] ?? '' ), 'Voy a reescribir el borrador' ), 'N5: retocada a mano, reescribirla pide tarjeta: ' . json_encode( $of( $ev, 'confirm' )[0]['action']['text'] ?? $tools( $ev ), JSON_UNESCAPED_UNICODE ) );
// Una entrada publicada no se reescribe.
$r = wp_get_ability( 'digitalisimo-ia/post-create' )->execute( array( 'post_id' => $clasica, 'content' => '<p>x</p>' ) );
check( is_wp_error( $r ) && '<p>Lávalo cada seis meses.</p>' === $GLOBALS['posts'][ $clasica ]->post_content, 'N5: una entrada publicada no se reescribe' );
// Las del sitio son del constructor con un solo editor de texto: la nota sale igual.
$builder = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Temporada de lluvias', 'post_content' => '<p>Prepárate.</p>', 'post_excerpt' => '', 'post_author' => 1, 'post_name' => 'temporada-de-lluvias' ) );
update_post_meta( $builder, '_elementor_edit_mode', 'builder' );
update_post_meta( $builder, '_elementor_template_type', 'wp-post' );
update_post_meta( $builder, '_elementor_page_settings', array( 'hide_title' => 'yes' ) );
update_post_meta( $builder, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'c0ffee1', 'elType' => 'container', 'settings' => array( 'content_width' => 'boxed' ), 'elements' => array( array( 'id' => 'beef001', 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => array( 'editor' => '<p>Prepárate.</p>', 'text_color' => '#333333' ), 'elements' => array() ) ) ) ) ) ) );
$r     = wp_get_ability( 'digitalisimo-ia/post-create' )->execute( array( 'title' => 'Tinacos para la lluvia', 'content' => '<p>Lo que debes revisar.</p>' ) );
$bnota = (int) ( $r['post_id'] ?? 0 );
$bdata = json_decode( (string) $pm( $bnota, '_elementor_data' ), true );
$bw    = $bdata[0]['elements'][0] ?? array();
check( 'builder' === $pm( $bnota, '_elementor_edit_mode' ) && 'text-editor' === ( $bw['widgetType'] ?? '' ) && '<p>Lo que debes revisar.</p>' === ( $bw['settings']['editor'] ?? '' ) && '#333333' === ( $bw['settings']['text_color'] ?? '' ) && 'beef001' !== ( $bw['id'] ?? 'beef001' ) && 'c0ffee1' !== ( $bdata[0]['id'] ?? 'c0ffee1' ), 'N5: con el constructor y un solo editor de texto, la nota sale igual (ids nuevos): ' . json_encode( $bdata ) );
check( array( 'hide_title' => 'yes' ) === $pm( $bnota, '_elementor_page_settings' ) && false !== strpos( (string) ( $r['edit_url'] ?? '' ), 'action=elementor' ) && 'draft' === $GLOBALS['posts'][ $bnota ]->post_status, 'N5: con sus ajustes, en borrador y con el enlace del constructor' );
// Con like, el formato de esa entrada.
$r = wp_get_ability( 'digitalisimo-ia/post-create' )->execute( array( 'title' => 'Otra nota', 'content' => '<p>Hola.</p>', 'like' => 'cómo cuidar tu tinaco' ) );
check( '' === $pm( (int) ( $r['post_id'] ?? 0 ), '_elementor_data' ) && false !== strpos( (string) ( $r['formato'] ?? '' ), 'clásico' ), 'N5: con like, el formato de esa entrada (clásico): ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );
$r = wp_get_ability( 'digitalisimo-ia/post-create' )->execute( array( 'title' => 'Sin texto' ) );
check( is_wp_error( $r ), 'N5: sin texto no crea nada' );

/* ---------------- I6: copia de otra medida y nombre del archivo de una imagen ---------------- */
// Los archivos, de verdad (GD), en una carpeta de subidas temporal; el WebP como lo hace DIGITALÍSIMO Tools.
check( function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagewebp' ), 'I6: PHP necesita GD con WebP para esta prueba' );
define( 'UPLOADS', sys_get_temp_dir() . '/ia-fallas2-' . getmypid() . '-' . mt_rand() );
mkdir( UPLOADS . '/2026/12', 0777, true );
function wp_upload_dir( $time = null, $create = true ) { return array( 'basedir' => UPLOADS, 'path' => UPLOADS . '/2026/12', 'baseurl' => 'https://sitio.test/wp-content/uploads' ); }
function trailingslashit( $p ) { return rtrim( $p, '/\\' ) . '/'; }
function wp_normalize_path( $p ) { return str_replace( '\\', '/', (string) $p ); }
function wp_delete_file( $f ) { if ( is_file( $f ) ) unlink( $f ); }
function wp_unique_filename( $dir, $name ) { $base = pathinfo( $name, PATHINFO_FILENAME ); $ext = pathinfo( $name, PATHINFO_EXTENSION ); $out = $name; for ( $i = 1; file_exists( $dir . '/' . $out ); $i++ ) $out = $base . '-' . $i . '.' . $ext; return $out; }
function get_post_mime_type( $id ) { return $GLOBALS['posts'][ (int) $id ]->post_mime_type ?? ''; }
function get_attached_file( $id ) { $rel = (string) get_post_meta( (int) $id, '_wp_attached_file', true ); return '' === $rel ? '' : UPLOADS . '/' . $rel; }
function rel_upload( $path ) { return ltrim( substr( $path, strlen( UPLOADS ) ), '/' ); }
function wp_get_attachment_url( $id ) { return 'https://sitio.test/wp-content/uploads/' . get_post_meta( (int) $id, '_wp_attached_file', true ); }
function wp_get_attachment_metadata( $id ) { return $GLOBALS['amd'][ (int) $id ] ?? false; }
function wp_update_attachment_metadata( $id, $m ) { $GLOBALS['amd'][ (int) $id ] = $m; return true; }
/** El editor de WordPress con GD (como WP_Image_Editor_GD): crop() con medida de salida y save(). */
class Fake_Image_Editor {
	public $img;
	public function __construct( $f ) { $this->img = imagecreatefromstring( file_get_contents( $f ) ); }
	public function get_size() { return array( 'width' => imagesx( $this->img ), 'height' => imagesy( $this->img ) ); }
	public function crop( $x, $y, $w, $h, $dw = null, $dh = null ) { $out = imagecreatetruecolor( $dw ?: $w, $dh ?: $h ); imagecopyresampled( $out, $this->img, 0, 0, $x, $y, $dw ?: $w, $dh ?: $h, $w, $h ); $this->img = $out; return true; }
	public function resize( $w, $h ) { $this->img = imagescale( $this->img, $w, $h ); return true; }
	public function save( $out ) {
		$ext = strtolower( pathinfo( $out, PATHINFO_EXTENSION ) );
		'webp' === $ext ? imagewebp( $this->img, $out, 82 ) : ( 'png' === $ext ? imagepng( $this->img, $out ) : imagejpeg( $this->img, $out, 85 ) );
		return array( 'path' => $out, 'file' => wp_basename( $out ), 'width' => imagesx( $this->img ), 'height' => imagesy( $this->img ), 'mime-type' => 'webp' === $ext ? 'image/webp' : ( 'png' === $ext ? 'image/png' : 'image/jpeg' ) );
	}
}
function wp_get_image_editor( $file ) { return is_file( $file ) && @getimagesize( $file ) ? new Fake_Image_Editor( $file ) : new WP_Error( 'image_no_editor', 'Sin editor.' ); }
/** Como WordPress: la medida y un tamaño de 150 × 150 junto al archivo. */
function wp_generate_attachment_metadata( $id, $file ) {
	$size  = getimagesize( $file );
	$thumb = dirname( $file ) . '/' . pathinfo( $file, PATHINFO_FILENAME ) . '-150x150.' . pathinfo( $file, PATHINFO_EXTENSION );
	$e     = new Fake_Image_Editor( $file );
	$e->resize( 150, 150 );
	$e->save( $thumb );
	return array( 'width' => $size[0], 'height' => $size[1], 'file' => rel_upload( $file ), 'sizes' => array( 'thumbnail' => array( 'file' => wp_basename( $thumb ), 'width' => 150, 'height' => 150 ) ) );
}
function wp_insert_attachment( $args, $file, $parent = 0, $err = false ) {
	$id = wp_insert_post( array_merge( array( 'post_type' => 'attachment', 'post_name' => sanitize_title( $args['post_title'] ?? '' ) . '-' . $GLOBALS['next_id'] ), $args ) );
	update_post_meta( $id, '_wp_attached_file', rel_upload( $file ) );
	return $id;
}
function wp_delete_attachment( $id, $force = false ) {
	$files = Digitalisimo_AI_Assistant_Uploads::files_of( (int) $id );
	foreach ( $files as $f ) wp_delete_file( $f );
	unset( $GLOBALS['amd'][ (int) $id ] );
	return wp_delete_post( (int) $id, true );
}
// El conversor de DIGITALÍSIMO Tools, como lo usa el Asistente: el adjunto pasa a WebP (archivo, tipo y tamaños).
eval( 'namespace Digitalisimo\Tools; class Media_WebP { public static function convert( $id, $file ) { return \fake_webp( $id, $file ); } }' );
function fake_webp( $id, $file ) {
	$webp = dirname( $file ) . '/' . pathinfo( $file, PATHINFO_FILENAME ) . '.webp';
	imagewebp( imagecreatefromstring( file_get_contents( $file ) ), $webp, 82 );
	update_post_meta( $id, '_wp_attached_file', rel_upload( $webp ) );
	$GLOBALS['posts'][ (int) $id ]->post_mime_type = 'image/webp';
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $webp ) );
	$GLOBALS['webp_done'][] = (int) $id;
}
/**
 * La base de datos para buscar dónde se usa una imagen: contenido y extracto, datos, ajustes, comentarios, categorías,
 * imagen principal y galería, imágenes del constructor, logo y cabecera del tema, y adjuntos con el mismo archivo. LIKE
 * como en MySQL (% y _ con su escape); cuenta las consultas.
 */
class Fake_DB_Files extends Fake_DB {
	public $postmeta = 'wp_postmeta'; public $comments = 'wp_comments'; public $termmeta = 'wp_termmeta'; public $term_taxonomy = 'wp_term_taxonomy';
	public $queries = 0;
	public function esc_like( $t ) { return addcslashes( (string) $t, '_%\\' ); }
	public static function like( $value, $pattern ) {
		$re = '';
		for ( $i = 0, $n = strlen( $pattern ); $i < $n; $i++ ) {
			$c = $pattern[ $i ];
			if ( '\\' === $c && $i + 1 < $n ) { $re .= preg_quote( $pattern[ ++$i ], '/' ); continue; }
			$re .= '%' === $c ? '.*' : ( '_' === $c ? '.' : preg_quote( $c, '/' ) );
		}
		return is_scalar( $value ) && (bool) preg_match( '/^' . $re . '$/s', (string) $value );
	}
	public function get_col( $q ) {
		$this->queries++;
		list( $sql, $args ) = is_array( $q ) ? $q : array( $q, array() );
		if ( 1 === count( $args ) && is_array( $args[0] ) ) $args = $args[0];
		$text  = function ( $v ) { return is_scalar( $v ) ? (string) $v : serialize( $v ); };
		$likes = array_values( array_filter( $args, function ( $a ) { return is_string( $a ) && '%' === substr( $a, 0, 1 ); } ) );
		$any   = function ( $value ) use ( $likes, $text ) { foreach ( $likes as $l ) if ( self::like( $text( $value ), $l ) ) return true; return false; };
		$out   = array();
		if ( false !== strpos( $sql, "meta_key = '_wp_attached_file' AND meta_value = %s" ) ) {
			foreach ( $GLOBALS['meta'] as $id => $all ) if ( (int) $id !== (int) $args[1] && ( $all['_wp_attached_file'] ?? null ) === $args[0] ) $out[] = (string) $id;
		} elseif ( false !== strpos( $sql, 'FROM wp_posts WHERE' ) ) {
			foreach ( $GLOBALS['posts'] as $p ) if ( ! in_array( $p->post_type, array( 'revision', 'attachment', 'digitalisimo_ai_chat', 'customize_changeset', 'oembed_cache', 'user_request' ), true ) && ( $any( $p->post_content ?? '' ) || ( false !== strpos( $sql, 'post_excerpt LIKE' ) && $any( $p->post_excerpt ?? '' ) ) ) ) $out[] = (string) $p->ID;
		} elseif ( false !== strpos( $sql, "meta_key IN ('_thumbnail_id','_product_image_gallery')" ) ) {
			foreach ( $GLOBALS['meta'] as $id => $all ) foreach ( array( '_thumbnail_id', '_product_image_gallery' ) as $k ) if ( isset( $all[ $k ] ) && ( (string) $all[ $k ] === $args[0] || in_array( $args[0], array_map( 'trim', explode( ',', (string) $all[ $k ] ) ), true ) ) ) $out[] = (string) $id;
		} elseif ( false !== strpos( $sql, "meta_key = '_elementor_data'" ) ) {
			foreach ( $GLOBALS['meta'] as $id => $all ) if ( isset( $all['_elementor_data'] ) && $any( $all['_elementor_data'] ) ) $out[] = (string) $id;
		} elseif ( false !== strpos( $sql, 'FROM wp_postmeta WHERE' ) ) {
			foreach ( $GLOBALS['meta'] as $id => $all ) foreach ( $all as $k => $v ) if ( (int) $id !== (int) $args[ count( $likes ) ] && ! in_array( $k, array( '_wp_attached_file', '_wp_attachment_metadata' ), true ) && $any( $v ) ) $out[] = (string) $id;
		} elseif ( false !== strpos( $sql, "option_name LIKE 'theme\\_mods\\_%'" ) ) {
			foreach ( $GLOBALS['options'] as $k => $v ) if ( 0 === strpos( $k, 'theme_mods_' ) ) $out[] = serialize( $v );
		} elseif ( false !== strpos( $sql, 'FROM wp_options WHERE' ) ) {
			foreach ( $GLOBALS['options'] as $k => $v ) if ( 0 !== strpos( $k, 'digitalisimo_ai_' ) && false === strpos( $k, 'transient_' ) && $any( $v ) ) $out[] = $k;
		} elseif ( false !== strpos( $sql, 'FROM wp_comments WHERE' ) ) {
			foreach ( $GLOBALS['comments'] ?? array() as $c ) if ( $any( $c['comment_content'] ) ) $out[] = (string) $c['comment_ID'];
		} elseif ( false !== strpos( $sql, "FROM wp_termmeta WHERE meta_key = 'thumbnail_id'" ) ) {
			foreach ( $GLOBALS['termmeta'] ?? array() as $t => $all ) if ( (string) ( $all['thumbnail_id'] ?? '' ) === $args[0] ) $out[] = (string) $t;
		} elseif ( false !== strpos( $sql, 'FROM wp_termmeta WHERE' ) ) {
			foreach ( $GLOBALS['termmeta'] ?? array() as $t => $all ) foreach ( $all as $v ) if ( $any( $v ) ) $out[] = (string) $t;
		} elseif ( false !== strpos( $sql, 'FROM wp_term_taxonomy WHERE' ) ) {
			foreach ( $GLOBALS['terms'] as $t ) if ( $any( $t->description ?? '' ) ) $out[] = (string) $t->term_id;
		} else {
			throw new RuntimeException( 'Consulta que la prueba no conoce: ' . $sql );
		}
		return array_values( array_unique( $out ) );
	}
}
$GLOBALS['wpdb'] = new Fake_DB_Files();
/** Una foto con detalle (para que el recorte se note) de w × h, como JPEG en la carpeta de subidas; su adjunto. */
function foto_adjunta( $name, $title, $w, $h ) {
	$img = imagecreatetruecolor( $w, $h );
	for ( $y = 0; $y < $h; $y += 4 ) for ( $x = 0; $x < $w; $x += 4 ) imagefilledrectangle( $img, $x, $y, $x + 3, $y + 3, imagecolorallocate( $img, (int) ( $x * 255 / $w ), (int) ( $y * 255 / $h ), 120 ) );
	$path = UPLOADS . '/2026/12/' . $name;
	imagejpeg( $img, $path, 85 );
	$id = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/jpeg', 'post_title' => $title, 'post_author' => 1, 'post_name' => sanitize_title( $title ) ) );
	update_post_meta( $id, '_wp_attached_file', '2026/12/' . $name );
	update_post_meta( $id, '_wp_attachment_image_alt', 'Tinaco azul de 1100 litros en la azotea' );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $path ) );
	return $id;
}
$PM   = 'Digitalisimo_AI_Post_Manage';
$foto = foto_adjunta( 'IMG_2041.jpg', 'Tinaco azul', 1040, 694 );
$orig = array( md5_file( UPLOADS . '/2026/12/IMG_2041.jpg' ), $pm( $foto, '_wp_attached_file' ), $GLOBALS['amd'][ $foto ] );
$GLOBALS['user'] = 1;
$def = class_exists( $PM ) ? $PM::definition() : array( 'description' => '' );
check( false !== strpos( (string) $def['description'], 'image_resize' ) && false !== strpos( (string) $def['description'], 'image_rename' ) && mb_strlen( (string) $def['description'] ) <= 2000, 'I6: la descripción de post-manage dice las dos acciones y cabe sin cortarse (' . mb_strlen( (string) $def['description'] ) . ')' );

// Una copia de 1200 × 675: tarjeta en llano, copia exacta en WebP, la original igual.
$GLOBALS['script'] = array( array( 'text' => 'Te hago la copia.', 'calls' => array( $call( 'digitalisimo-ia-post-manage', array( 'action' => 'image_resize', 'image' => 'Tinaco azul', 'width' => 1200, 'height' => 675 ) ) ) ) );
$ev    = $say( 'hazme la foto del tinaco azul de 1200 x 675' );
$iconv = (int) $ev[0]['id'];
$card  = $of( $ev, 'confirm' )[0]['action'] ?? array();
check( 'Voy a crear una copia de la imagen «Tinaco azul» de 1200 × 675 píxeles, recortada al centro para llenar esa medida. La original queda igual.' === ( $card['text'] ?? '' ) && true === ( $card['undo'] ?? null ), 'I6: copiar a otra medida pide tarjeta en llano y se puede deshacer: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
check( array( $foto ) === array_keys( array_filter( $GLOBALS['posts'], function ( $p ) { return 'attachment' === $p->post_type && 0 === strpos( (string) $p->post_title, 'Tinaco' ); } ) ), 'I6: antes del sí no se hizo nada' );
$r    = $yes( $iconv, $card );
$got  = $sent();
$copy = (int) ( $got['datos']['image_id'] ?? 0 );
$cfile = get_attached_file( $copy );
$csize = $copy && is_file( $cfile ) ? getimagesize( $cfile ) : array( 0, 0 );
check( 'ok' === ( $r['status'] ?? '' ) && $copy > 0 && $copy !== $foto, 'I6: con el sí, hace la copia: ' . json_encode( $got, JSON_UNESCAPED_UNICODE ) );
check( 1200 === $csize[0] && 675 === $csize[1] && 1200 === (int) ( $GLOBALS['amd'][ $copy ]['width'] ?? 0 ) && 675 === (int) ( $GLOBALS['amd'][ $copy ]['height'] ?? 0 ), 'I6: la copia mide 1200 × 675 exactos: ' . json_encode( $csize ) );
check( 'image/webp' === get_post_mime_type( $copy ) && '.webp' === substr( $cfile, -5 ) && in_array( $copy, $GLOBALS['webp_done'] ?? array(), true ) && ! glob( UPLOADS . '/2026/12/IMG_2041-1200x675-copia*.jpg' ), 'I6: la copia pasa por el WebP del sitio (sin dejar el JPG suelto): ' . wp_basename( $cfile ) );
check( 'Tinaco azul de 1100 litros en la azotea' === $pm( $copy, '_wp_attachment_image_alt' ) && 'IMG_2041-1200x675-copia.webp' === wp_basename( $cfile ), 'I6: con el texto alternativo de la original y un nombre que lo dice' );
check( $orig === array( md5_file( UPLOADS . '/2026/12/IMG_2041.jpg' ), $pm( $foto, '_wp_attached_file' ), $GLOBALS['amd'][ $foto ] ), 'I6: la original no cambió (archivo, dirección y datos)' );
// Deshacer: borra la copia (nadie la usa), con su tarjeta.
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-ia-post-manage', array( 'action' => 'undo', 'change_id' => (string) ( $got['datos']['change_id'] ?? '' ) ) ) ) ) );
$ev   = $say( 'mejor no, quítala', $iconv );
$card = $of( $ev, 'confirm' )[0]['action'] ?? array();
check( 0 === strpos( (string) ( $card['text'] ?? '' ), 'Voy a borrar la copia «Tinaco azul (1200 × 675)» que hice de la imagen. La original sigue igual.' ), 'I6: deshacerla lo dice en llano: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$r = $yes( $iconv, $card );
check( 'ok' === ( $r['status'] ?? '' ) && null === get_post( $copy ) && ! is_file( $cfile ) && is_file( UPLOADS . '/2026/12/IMG_2041.jpg' ), 'I6: y deshacer borra la copia y deja la original: ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );

// Encajada sin recortar: 600 × 600 da 600 × 400 (la proporción de la foto); la tarjeta lo dice.
$fit  = array( 'action' => 'image_resize', 'image_id' => $foto, 'width' => 600, 'height' => 600, 'fit' => 'fit' );
$card = class_exists( $PM ) ? $PM::card( $fit ) : null;
check( false !== strpos( (string) ( $card['text'] ?? '' ), 'de 600 × 400 píxeles, con la imagen completa, sin recortar' ), 'I6: encajarla dice la medida que sale: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$r     = class_exists( $PM ) ? $PM::execute( $fit ) : null;
$fsize = is_array( $r ) && ! empty( $r['image_id'] ) ? getimagesize( get_attached_file( (int) $r['image_id'] ) ) : array( 0, 0 );
check( 600 === $fsize[0] && 400 === $fsize[1] && '600 × 400' === ( $r['medida'] ?? '' ), 'I6: encajada mide 600 × 400: ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );
$r = class_exists( $PM ) ? $PM::execute( array( 'action' => 'image_resize', 'image_id' => $foto, 'width' => 1040, 'height' => 694 ) ) : null;
check( is_array( $r ) && ! empty( $r['sin_cambios'] ), 'I6: si ya mide eso, «ya está así» sin otra copia' );
$r = class_exists( $PM ) ? $PM::execute( array( 'action' => 'image_resize', 'image_id' => $foto, 'width' => 9000, 'height' => 10 ) ) : null;
check( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'de 16 a 5000' ), 'I6: una medida imposible no se intenta' );

// Cambiar el nombre: nadie la usa por su dirección, se renombra con el del título (y sus tamaños) y el adjunto se actualiza.
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-ia-post-manage', array( 'action' => 'image_rename', 'image_id' => $foto ) ) ) ) );
$ev   = $say( 'cámbiale el nombre al archivo de la foto del tinaco para el SEO', $iconv );
$card = $of( $ev, 'confirm' )[0]['action'] ?? array();
check( 'Voy a cambiar el nombre del archivo de la imagen «Tinaco azul»: de IMG_2041.jpg a tinaco-azul.jpg (también el de sus tamaños). No encontré en tu sitio dónde se use por su dirección.' === ( $card['text'] ?? '' ) && true === ( $card['undo'] ?? null ), 'I6: renombrar pide tarjeta en llano: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$r   = $yes( $iconv, $card );
$got = $sent();
$d   = UPLOADS . '/2026/12/';
check( 'ok' === ( $r['status'] ?? '' ) && is_file( $d . 'tinaco-azul.jpg' ) && is_file( $d . 'tinaco-azul-150x150.jpg' ) && ! is_file( $d . 'IMG_2041.jpg' ) && ! is_file( $d . 'IMG_2041-150x150.jpg' ), 'I6: el archivo y su tamaño llevan el nombre del título: ' . json_encode( array_map( 'basename', glob( $d . '*' ) ) ) );
check( '2026/12/tinaco-azul.jpg' === $pm( $foto, '_wp_attached_file' ) && '2026/12/tinaco-azul.jpg' === ( $GLOBALS['amd'][ $foto ]['file'] ?? '' ) && 'tinaco-azul-150x150.jpg' === ( $GLOBALS['amd'][ $foto ]['sizes']['thumbnail']['file'] ?? '' ) && $orig[0] === md5_file( $d . 'tinaco-azul.jpg' ), 'I6: el adjunto quedó actualizado (dirección y tamaños) y la foto es la misma: ' . json_encode( $GLOBALS['amd'][ $foto ] ?? null ) );
check( false !== strpos( (string) ( $got['datos']['url'] ?? '' ), 'tinaco-azul.jpg' ), 'I6: el resultado trae la dirección nueva' );
// Deshacer: regresa el nombre de antes.
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-ia-post-manage', array( 'action' => 'undo', 'change_id' => (string) ( $got['datos']['change_id'] ?? '' ) ) ) ) ) );
$ev   = $say( 'regrésale el nombre', $iconv );
$card = $of( $ev, 'confirm' )[0]['action'] ?? array();
check( false !== strpos( (string) ( $card['text'] ?? '' ), 'IMG_2041.jpg' ), 'I6: deshacer el nombre dice el de antes: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$r = $yes( $iconv, $card );
check( 'ok' === ( $r['status'] ?? '' ) && is_file( $d . 'IMG_2041.jpg' ) && is_file( $d . 'IMG_2041-150x150.jpg' ) && ! is_file( $d . 'tinaco-azul.jpg' ) && '2026/12/IMG_2041.jpg' === $pm( $foto, '_wp_attached_file' ) && 'IMG_2041-150x150.jpg' === ( $GLOBALS['amd'][ $foto ]['sizes']['thumbnail']['file'] ?? '' ), 'I6: y deshacerlo regresa los archivos y el adjunto como estaban' );

// Se usa por su dirección en una página: cambiarle el nombre la rompería, así que se hace una copia con el nombre nuevo.
$inicio = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inicio', 'post_content' => '', 'post_author' => 1, 'post_name' => 'inicio' ) );
update_post_meta( $inicio, '_elementor_data', '[{"settings":{"image":{"url":"https:\/\/sitio.test\/wp-content\/uploads\/2026\/12\/IMG_2041-150x150.jpg","id":' . $foto . '}}}]' );
$ren  = array( 'action' => 'image_rename', 'image_id' => $foto, 'new_name' => 'Tinaco Rotoplas 1100 L' );
$card = class_exists( $PM ) ? $PM::card( $ren ) : null;
check( 'La imagen «Tinaco azul» se usa en la página «Inicio»: cambiarle el nombre ahí la rompería, así que voy a crear una copia que se llame tinaco-rotoplas-1100-l.jpg. La original queda igual.' === ( $card['text'] ?? '' ), 'I6: si se usa (aunque sea un tamaño, en el diseño), la tarjeta avisa y ofrece la copia: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$r = class_exists( $PM ) ? $PM::execute( $ren ) : null;
$c2 = (int) ( $r['image_id'] ?? 0 );
check( ! empty( $r['copia'] ) && $c2 > 0 && $c2 !== $foto && 'tinaco-rotoplas-1100-l.webp' === wp_basename( get_attached_file( $c2 ) ) && is_file( $d . 'IMG_2041.jpg' ) && '2026/12/IMG_2041.jpg' === $pm( $foto, '_wp_attached_file' ), 'I6: y la copia lleva el nombre nuevo (en WebP) y la original sigue igual: ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );
check( false !== strpos( (string) ( $r['nota'] ?? '' ), 'la página «Inicio»' ), 'I6: el resultado dice por qué es una copia' );
// Ya se usa la copia como imagen principal: deshacer no la borra (dejaría un hueco).
$nota2 = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Tinacos', 'post_content' => '', 'post_author' => 1, 'post_name' => 'tinacos' ) );
update_post_meta( $nota2, '_thumbnail_id', $c2 );
$r = class_exists( $PM ) ? $PM::execute( array( 'action' => 'undo', 'change_id' => (string) ( $r['change_id'] ?? '' ) ) ) : null;
check( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'la entrada «Tinacos»' ) && null !== get_post( $c2 ), 'I6: una copia que ya se usa no se borra al deshacer: ' . ( is_wp_error( $r ) ? $r->get_error_message() : json_encode( $r ) ) );

/* ---------------- I7: revisión crítica de las imágenes ---------------- */
$IF = 'Digitalisimo_AI_Image_Files';
$IF::forget();
// 1. Si todos los nombres parecidos están ocupados, error y nada se pisa; rename() nunca sobrescribe.
$ocupa = foto_adjunta( 'ocupada.jpg', 'Bomba de agua', 300, 200 );
$GLOBALS['amd'][ $ocupa ]['sizes'] = array();
$pisar = array();
foreach ( array_merge( array( '' ), range( 1, 60 ) ) as $k ) { $f = $d . 'bomba-de-agua' . ( '' === $k ? '' : '-' . $k ) . '.jpg'; file_put_contents( $f, 'otro adjunto ' . $k ); $pisar[ $f ] = md5_file( $f ); }
$r = $PM::execute( array( 'action' => 'image_rename', 'image_id' => $ocupa ) );
$intact = function () use ( $pisar ) { foreach ( $pisar as $f => $h ) if ( ! is_file( $f ) || md5_file( $f ) !== $h ) return false; return true; };
check( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'Dime otro nombre' ) && $intact() && is_file( $d . 'ocupada.jpg' ) && '2026/12/ocupada.jpg' === $pm( $ocupa, '_wp_attached_file' ), 'I7.1: con todos los nombres ocupados, error y no se pisa nada: ' . ( is_wp_error( $r ) ? $r->get_error_message() : json_encode( $r, JSON_UNESCAPED_UNICODE ) ) );
$plan = $IF::plan_rename( get_post( $ocupa ), array( 'new_name' => 'bomba-nueva' ) );
file_put_contents( $d . 'bomba-nueva.jpg', 'apareció mientras tanto' );
$r = $IF::rename( get_post( $ocupa ), $plan );
check( is_wp_error( $r ) && 'apareció mientras tanto' === file_get_contents( $d . 'bomba-nueva.jpg' ) && is_file( $d . 'ocupada.jpg' ), 'I7.1: si el destino aparece entre el plan y el cambio, rename() no lo pisa' );

// 2. Deshacer una copia que se usa por su número: se conserva (logo, ícono, galería, categoría, constructor).
$copia = function () use ( $PM, $foto ) { Digitalisimo_AI_Image_Files::forget(); $r = $PM::execute( array( 'action' => 'image_resize', 'image_id' => $foto, 'width' => 320, 'height' => 320 ) ); return array( (int) ( $r['image_id'] ?? 0 ), (string) ( $r['change_id'] ?? '' ) ); };
$usos  = array(
	'el logo de tu sitio'        => function ( $c ) { $GLOBALS['options']['theme_mods_digitalisimo-theme'] = array( 'custom_logo' => $c ); },
	'la imagen de la cabecera'   => function ( $c ) { $GLOBALS['options']['theme_mods_otro'] = array( 'header_image_data' => (object) array( 'attachment_id' => $c ) ); },
	'el ícono de tu sitio'       => function ( $c ) { $GLOBALS['options']['site_icon'] = (string) $c; },
	'el producto'                => function ( $c ) { $prod = wp_insert_post( array( 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => 'Tinaco 1100 L', 'post_content' => '', 'post_author' => 1, 'post_name' => 'tinaco-1100' ) ); update_post_meta( $prod, '_product_image_gallery', '901,' . $c . ',902' ); },
	'la imagen de una categoría' => function ( $c ) { $GLOBALS['termmeta'][ make_term( 'Tinacos', 'category' ) ]['thumbnail_id'] = (string) $c; },
	'la página «Galería»'        => function ( $c ) { $g = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Galería', 'post_content' => '', 'post_author' => 1, 'post_name' => 'galeria' ) ); update_post_meta( $g, '_elementor_data', '[{"widgetType":"image","settings":{"image":{"url":"","id":' . $c . '}}}]' ); },
);
foreach ( $usos as $where => $use ) {
	list( $c, $cid ) = $copia();
	$use( $c );
	$IF::forget();
	$r = $PM::execute( array( 'action' => 'undo', 'change_id' => $cid ) );
	check( $c > 0 && is_wp_error( $r ) && false !== strpos( $r->get_error_message(), $where ) && false !== strpos( $r->get_error_message(), 'la conservo' ) && null !== get_post( $c ) && is_file( get_attached_file( $c ) ), "I7.2: una copia usada por su número ($where) no se borra al deshacer: " . ( is_wp_error( $r ) ? $r->get_error_message() : json_encode( $r, JSON_UNESCAPED_UNICODE ) ) );
}
unset( $GLOBALS['options']['theme_mods_digitalisimo-theme'], $GLOBALS['options']['theme_mods_otro'], $GLOBALS['options']['site_icon'] );

// 3. Otro adjunto comparte el archivo (traducción): no se renombra en su lugar, se hace una copia.
$IF::forget();
$gemela = foto_adjunta( 'tanque.jpg', 'Tanque azul', 300, 200 );
$trad   = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/jpeg', 'post_title' => 'Blue water tank', 'post_author' => 1 ) );
update_post_meta( $trad, '_wp_attached_file', '2026/12/tanque.jpg' );
$card = $PM::card( array( 'action' => 'image_rename', 'image_id' => $gemela ) );
check( 'La imagen «Tanque azul» se usa en otra imagen de tu biblioteca que comparte ese archivo (por ejemplo, su traducción): cambiarle el nombre ahí la rompería, así que voy a crear una copia que se llame tanque-azul.jpg. La original queda igual.' === ( $card['text'] ?? '' ), 'I7.3: si otro adjunto comparte el archivo, copia y lo dice: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$r = $PM::execute( array( 'action' => 'image_rename', 'image_id' => $gemela ) );
check( ! empty( $r['copia'] ) && is_file( $d . 'tanque.jpg' ) && '2026/12/tanque.jpg' === $pm( $trad, '_wp_attached_file' ) && '2026/12/tanque.jpg' === $pm( $gemela, '_wp_attached_file' ), 'I7.3: y el archivo compartido sigue igual: ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );
wp_delete_post( $trad, true );

// 4. Deshacer un nombre cuando la dirección nueva ya se usa: no se deshace.
$sola = foto_adjunta( 'DSC_0001.jpg', 'Cisterna de concreto', 300, 200 );
$IF::forget();
$r = $PM::execute( array( 'action' => 'image_rename', 'image_id' => $sola ) );
check( empty( $r['copia'] ) && '2026/12/cisterna-de-concreto.jpg' === $pm( $sola, '_wp_attached_file' ), 'I7.4: se renombró en su lugar: ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );
$aviso = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Cisternas', 'post_content' => '<img src="https://sitio.test/wp-content/uploads/2026/12/cisterna-de-concreto.jpg">', 'post_author' => 1, 'post_name' => 'cisternas' ) );
$IF::forget();
$r = $PM::execute( array( 'action' => 'undo', 'change_id' => (string) ( $r['change_id'] ?? '' ) ) );
check( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'la entrada «Cisternas»' ) && is_file( $d . 'cisterna-de-concreto.jpg' ) && '2026/12/cisterna-de-concreto.jpg' === $pm( $sola, '_wp_attached_file' ), 'I7.4: si la dirección nueva ya se usa, no se deshace: ' . ( is_wp_error( $r ) ? $r->get_error_message() : json_encode( $r, JSON_UNESCAPED_UNICODE ) ) );

// 5. Más lugares: extracto, dirección codificada, comentario y categoría.
$rara = foto_adjunta( 'foto niño.jpg', 'Niño junto al tinaco', 300, 200 );
$lugares = array(
	'la entrada «Extracto»' => function () { $x = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Extracto', 'post_content' => '', 'post_excerpt' => '<img src="/wp-content/uploads/2026/12/foto niño.jpg">', 'post_author' => 1, 'post_name' => 'extracto' ) ); return function () use ( $x ) { wp_delete_post( $x, true ); }; },
	'la entrada «Codificada»' => function () { $x = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Codificada', 'post_content' => '<img src="/wp-content/uploads/2026/12/foto%20ni%C3%B1o.jpg">', 'post_author' => 1, 'post_name' => 'codificada' ) ); return function () use ( $x ) { wp_delete_post( $x, true ); }; },
	'un comentario' => function () { $GLOBALS['comments'] = array( array( 'comment_ID' => 7, 'comment_content' => 'Mira: https://sitio.test/wp-content/uploads/2026/12/foto niño.jpg' ) ); return function () { $GLOBALS['comments'] = array(); }; },
	'una categoría o etiqueta' => function () { $t = make_term( 'Niños', 'category' ); $GLOBALS['termmeta'][ $t ]['banner'] = 'https://sitio.test/wp-content/uploads/2026/12/foto niño.jpg'; return function () use ( $t ) { unset( $GLOBALS['termmeta'][ $t ] ); }; },
);
foreach ( $lugares as $where => $put ) {
	$undo = $put();
	$IF::forget();
	$found = $IF::uses( get_post( $rara ) );
	check( in_array( $where, $found, true ), "I7.5: encuentra el uso en $where: " . json_encode( $found, JSON_UNESCAPED_UNICODE ) );
	$undo();
}
// 6. Una sola búsqueda por petición: la tarjeta y el cambio no repiten las consultas.
$IF::forget();
$GLOBALS['wpdb']->queries = 0;
$PM::card( array( 'action' => 'image_rename', 'image_id' => $rara, 'new_name' => 'nino-tinaco' ) );
$one = $GLOBALS['wpdb']->queries;
$PM::card( array( 'action' => 'image_rename', 'image_id' => $rara, 'new_name' => 'nino-tinaco' ) );
$PM::kind( 'write', $PM::NAME, array( 'action' => 'image_rename', 'image_id' => $rara, 'new_name' => 'nino-tinaco' ) );
check( $one > 0 && $one <= 8 && $one === $GLOBALS['wpdb']->queries, 'I7.6: los usos se buscan una vez por petición (' . $one . ' consultas, ' . $GLOBALS['wpdb']->queries . ' en total)' );

// EXIF: una foto que WordPress giró se recorta de la ya girada, no del original sin girar.
$girada = foto_adjunta( 'vertical-rotated.jpg', 'Tinaco vertical', 400, 600 );
$azul   = imagecreatetruecolor( 600, 400 );
imagefill( $azul, 0, 0, imagecolorallocate( $azul, 0, 0, 255 ) );
imagejpeg( $azul, $d . 'vertical.jpg', 90 );
$GLOBALS['amd'][ $girada ]['original_image'] = 'vertical.jpg';
$GLOBALS['amd'][ $girada ]['image_meta']     = array( 'orientation' => 6 );
if ( ! function_exists( 'wp_get_original_image_path' ) ) { function wp_get_original_image_path( $id ) { $m = wp_get_attachment_metadata( $id ); return empty( $m['original_image'] ) ? '' : dirname( get_attached_file( $id ) ) . '/' . $m['original_image']; } }
$IF::forget();
$r     = $PM::execute( array( 'action' => 'image_resize', 'image_id' => $girada, 'width' => 200, 'height' => 300 ) );
$gfile = get_attached_file( (int) ( $r['image_id'] ?? 0 ) );
$gimg  = is_file( $gfile ) ? imagecreatefromstring( file_get_contents( $gfile ) ) : null;
$blue  = $gimg ? ( imagecolorat( $gimg, 100, 150 ) & 0xFF ) : 255;
check( $gimg && 200 === imagesx( $gimg ) && 300 === imagesy( $gimg ) && $blue < 200, 'I7: la copia sale de la foto ya girada, no del original sin girar (azul ' . $blue . ')' );

// Sin permiso para subir archivos, no se toca nada.
$GLOBALS['user'] = 2;
$r = class_exists( $PM ) ? $PM::execute( array( 'action' => 'image_rename', 'image_id' => $foto, 'new_name' => 'otro' ) ) : null;
check( is_wp_error( $r ) && '2026/12/IMG_2041.jpg' === $pm( $foto, '_wp_attached_file' ), 'I6: quien no sube archivos no cambia imágenes' );
$GLOBALS['user'] = 1;
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( UPLOADS, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $f ) $f->isDir() ? rmdir( $f ) : unlink( $f );
rmdir( UPLOADS );

/* ---------------- V1: la tarjeta de la vista previa dice cuánto dura el enlace y si los de antes siguen ---------------- */
$GLOBALS['user'] = 1;
$vp    = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Servicios', 'post_content' => '', 'post_author' => 1, 'post_name' => 'servicios' ) );
$vcard = function ( array $input ) use ( $vp ) { return (string) ( Digitalisimo_AI_Assistant_Card::build( array( 'name' => 'elementor/create-preview-link' ), $input + array( 'post_id' => $vp ), 'write' )['text'] ?? '' ); };
$t = $vcard( array() );
check( 'Voy a crear un enlace para que cualquiera que lo tenga pueda ver la página «Servicios» sin entrar a tu escritorio. El enlace sirve durante 24 horas. Los enlaces que ya habías compartido de esta página siguen funcionando.' === $t, 'V1: sin pedir vigencia, 24 horas y los de antes siguen: ' . $t );
$t = $vcard( array( 'expires_in_minutes' => 90, 'revoke_previous_links' => true ) );
check( false !== strpos( $t, 'durante 1 hora y 30 minutos.' ) && false !== strpos( $t, 'Los enlaces que ya habías compartido de esta página dejan de funcionar.' ), 'V1: los minutos pedidos, y si anula los de antes lo dice: ' . $t );
$t = $vcard( array( 'expires_in_minutes' => 4320 ) );
check( false !== strpos( $t, 'durante 3 días.' ), 'V1: en días: ' . $t );
$t = $vcard( array( 'expires_in_minutes' => 50000 ) );
check( false !== strpos( $t, 'durante 7 días (lo más que se puede).' ), 'V1: hasta 7 días: ' . $t );
$t = $vcard( array( 'expires_in_minutes' => 1 ) );
check( false !== strpos( $t, 'durante 5 minutos.' ), 'V1: lo menos, 5 minutos: ' . $t );
$GLOBALS['user'] = 2;
$t = $vcard( array( 'expires_in_minutes' => 10080 ) );
check( false !== strpos( $t, 'durante 24 horas (lo más que permite tu usuario).' ), 'V1: quien no puede publicar, hasta 24 horas: ' . $t );
$GLOBALS['user'] = 1;

echo "OK ia-assistant-fallas2: {$checks} comprobaciones\n";
