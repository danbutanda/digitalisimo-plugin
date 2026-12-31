<?php
/**
 * IA Tools · el Asistente pone autor, categorías y etiquetas (pedido del dueño del 2026-12-03). En un sitio de noticias
 * pidió «autor Redacción Deportiva, categoría Deporte Local y etiqueta Liga Municipal» para la entrada «Orientan sobre la
 * importancia de la alimentación» y el Asistente contestó «con mis herramientas no puedo asignar autor, categoría ni
 * etiqueta» y le dio pasos manuales: no había ninguna herramienta para eso, y las instrucciones dicen «sólo si de verdad
 * no tienes una herramienta, dile dónde hacerlo». Sin WordPress y con el modelo simulado:
 *   X1  el caso real de punta a punta: la entrada se busca por su título, el autor por su nombre visible, la categoría
 *       existe y la etiqueta no; la tarjeta lo dice en llano («Voy a poner a Redacción Deportiva como autor, la categoría…»), sin
 *       números ni palabras técnicas, avisa que la etiqueta se crea y que se puede deshacer; nada cambia antes de «Sí»;
 *       al confirmar, autor, categoría (en lugar de «Sin categoría») y etiqueta nueva quedan puestos;
 *   X2  la herramienta se ofrece al modelo y las instrucciones la nombran (para no dar pasos manuales);
 *   X3  una etiqueta que no existe y una persona que no puede crearlas: sin tarjeta y con el motivo; si puede usar
 *       etiquetas existentes, sí;
 *   X4  sin permiso para cambiar el autor a otra persona (edit_others_posts): sin tarjeta, motivo «permiso»;
 *   X5  un nombre de autor (y un título) que coincide con varios: no cambia nada y pide cuál; con el usuario exacto, sí;
 *   X6  deshacer: con su tarjeta, deja el autor y las categorías como estaban y borra la etiqueta que creó y ya nadie usa;
 *       no deshace si alguien cambió la entrada después;
 *   X7  una categoría de producto de la tienda («categoría» en un producto es la de productos);
 *   X8  buscar sólo lee (sin tarjeta) y el servidor MCP del sitio la ofrece.
 * Falla con el código de main d8ada7a9 (IA Tools 1.0.89). Uso: php tests/ia-assistant-taxonomias.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '' ) as $part ) {
	require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
}
// Con el código anterior la clase no existe: la prueba sigue hasta sus comprobaciones, que fallan.
$terms_file = dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-post-terms.php';
if ( file_exists( $terms_file ) ) {
	require $terms_file;
}
function rest_get_authenticated_app_password() { return null; }

/* ---------------- Taxonomías, términos y usuarios mínimos ---------------- */
$cap = function ( $assign, $edit ) { return (object) array( 'assign_terms' => $assign, 'edit_terms' => $edit, 'manage_terms' => $edit, 'delete_terms' => $edit ); };
$GLOBALS['taxonomies'] = array(
	'category'    => (object) array( 'name' => 'category', 'public' => true, 'show_ui' => true, 'hierarchical' => true, 'object_type' => array( 'post' ), 'labels' => (object) array( 'name' => 'Categorías', 'singular_name' => 'Categoría' ), 'cap' => $cap( 'edit_posts', 'manage_categories' ) ),
	'post_tag'    => (object) array( 'name' => 'post_tag', 'public' => true, 'show_ui' => true, 'hierarchical' => false, 'object_type' => array( 'post' ), 'labels' => (object) array( 'name' => 'Etiquetas', 'singular_name' => 'Etiqueta' ), 'cap' => $cap( 'edit_posts', 'manage_categories' ) ),
	'post_format' => (object) array( 'name' => 'post_format', 'public' => true, 'show_ui' => false, 'hierarchical' => false, 'object_type' => array( 'post' ), 'labels' => (object) array( 'name' => 'Formats', 'singular_name' => 'Format' ), 'cap' => $cap( 'edit_posts', 'manage_categories' ) ),
	'product_cat' => (object) array( 'name' => 'product_cat', 'public' => true, 'show_ui' => true, 'hierarchical' => true, 'object_type' => array( 'product' ), 'labels' => (object) array( 'name' => 'Categorías del producto', 'singular_name' => 'Categoría' ), 'cap' => $cap( 'edit_products', 'manage_product_terms' ) ),
	'product_tag' => (object) array( 'name' => 'product_tag', 'public' => true, 'show_ui' => true, 'hierarchical' => false, 'object_type' => array( 'product' ), 'labels' => (object) array( 'name' => 'Etiquetas del producto', 'singular_name' => 'Etiqueta' ), 'cap' => $cap( 'edit_products', 'manage_product_terms' ) ),
);
$GLOBALS['terms'] = array(); $GLOBALS['rel'] = array(); $GLOBALS['next_term'] = 1;
function get_taxonomy( $t ) { return $GLOBALS['taxonomies'][ $t ] ?? false; }
function taxonomy_exists( $t ) { return isset( $GLOBALS['taxonomies'][ $t ] ); }
function get_object_taxonomies( $type, $output = 'names' ) {
	$type = is_object( $type ) ? $type->post_type : $type;
	$out  = array();
	foreach ( $GLOBALS['taxonomies'] as $name => $tax ) if ( in_array( $type, $tax->object_type, true ) ) $out[ $name ] = 'objects' === $output ? $tax : $name;
	return 'objects' === $output ? $out : array_values( $out );
}
function get_post_types( $args = array(), $output = 'names' ) { return array( 'post' => 'post', 'page' => 'page', 'product' => 'product' ); }
function make_term( $name, $tax, $parent = 0 ) { $id = $GLOBALS['next_term']++; $GLOBALS['terms'][ $id ] = (object) array( 'term_id' => $id, 'name' => $name, 'slug' => sanitize_title( remove_accents( $name ) ), 'taxonomy' => $tax, 'parent' => $parent, 'count' => 0 ); return $id; }
function get_term( $id, $tax = '' ) { $t = $GLOBALS['terms'][ (int) $id ] ?? null; return $t && ( '' === $tax || $t->taxonomy === $tax ) ? clone $t : null; }
function get_terms( $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['terms'] as $t ) {
		if ( isset( $args['taxonomy'] ) && ! in_array( $t->taxonomy, (array) $args['taxonomy'], true ) ) continue;
		if ( isset( $args['parent'] ) && (int) $t->parent !== (int) $args['parent'] ) continue;
		if ( isset( $args['slug'] ) && ! in_array( $t->slug, (array) $args['slug'], true ) ) continue;
		if ( isset( $args['name'] ) && ! in_array( mb_strtolower( $t->name ), array_map( 'mb_strtolower', (array) $args['name'] ), true ) ) continue;
		if ( isset( $args['search'] ) && false === mb_stripos( $t->name, (string) $args['search'] ) && false === stripos( $t->slug, (string) $args['search'] ) ) continue;
		$out[] = clone $t;
	}
	return 'ids' === ( $args['fields'] ?? '' ) ? array_map( function ( $t ) { return $t->term_id; }, $out ) : $out;
}
function wp_insert_term( $name, $tax, $args = array() ) {
	foreach ( $GLOBALS['terms'] as $t ) if ( $t->taxonomy === $tax && mb_strtolower( $t->name ) === mb_strtolower( $name ) ) return new WP_Error( 'term_exists', 'Ya existe.', $t->term_id );
	$id = make_term( $name, $tax, (int) ( $args['parent'] ?? 0 ) );
	$GLOBALS['inserted_terms'][] = $id;
	return array( 'term_id' => $id, 'term_taxonomy_id' => $id );
}
function wp_delete_term( $id, $tax ) { unset( $GLOBALS['terms'][ (int) $id ] ); foreach ( $GLOBALS['rel'] as $p => $by ) foreach ( $by as $t => $ids ) $GLOBALS['rel'][ $p ][ $t ] = array_values( array_diff( $ids, array( (int) $id ) ) ); return true; }
function wp_get_object_terms( $id, $tax, $args = array() ) {
	$ids = $GLOBALS['rel'][ (int) $id ][ $tax ] ?? array();
	if ( 'ids' === ( $args['fields'] ?? '' ) ) return $ids;
	return array_values( array_filter( array_map( 'get_term', $ids ) ) );
}
function wp_set_object_terms( $id, $terms, $tax, $append = false ) {
	$ids = array_values( array_unique( array_map( 'intval', (array) $terms ) ) );
	$GLOBALS['rel'][ (int) $id ][ $tax ] = $append ? array_values( array_unique( array_merge( $GLOBALS['rel'][ (int) $id ][ $tax ] ?? array(), $ids ) ) ) : $ids;
	$GLOBALS['set_terms'][] = array( $id, $tax, $ids );
	return $ids;
}
function get_objects_in_term( $id, $tax ) { $out = array(); foreach ( $GLOBALS['rel'] as $p => $by ) if ( in_array( (int) $id, $by[ $tax ] ?? array(), true ) ) $out[] = $p; return $out; }
function wp_update_post( $data, $err = false ) { foreach ( $data as $k => $v ) if ( 'ID' !== $k ) $GLOBALS['posts'][ $data['ID'] ]->$k = $v; $GLOBALS['updated_posts'][] = $data; return $data['ID']; }
function get_users( $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['users'] as $id => $u ) {
		$caps = (array) ( $args['capability'] ?? array() );
		if ( $caps && array_diff( $caps, $u['caps'] ) ) continue;
		if ( isset( $args['include'] ) && ! in_array( (int) $id, array_map( 'intval', (array) $args['include'] ), true ) ) continue;
		if ( isset( $args['search_columns'] ) && ! in_array( 'user_email', (array) $args['search_columns'], true ) && isset( $args['search'] ) && false !== strpos( $args['search'], '@' ) ) continue;
		$out[] = (object) array( 'ID' => $id, 'display_name' => $u['name'], 'user_login' => $u['login'] ?? 'u' . $id, 'user_email' => $u['email'] ?? 'u' . $id . '@sitio.test', 'user_nicename' => $u['login'] ?? 'u' . $id );
	}
	return $out;
}
function get_edit_post_link( $id, $ctx = 'display' ) { return 'https://sitio.test/wp-admin/post.php?post=' . (int) $id . '&action=edit'; }

$GLOBALS['users'] = array(
	1 => array( 'name' => 'Ana Admin', 'login' => 'ana', 'caps' => array( 'edit_posts', 'edit_others_posts', 'manage_categories', 'manage_options', 'read', 'edit_products', 'manage_product_terms', 'list_users' ) ),
	2 => array( 'name' => 'Eli Editora', 'login' => 'eli', 'caps' => array( 'edit_posts', 'read' ) ),
	3 => array( 'name' => 'Sus Suscrita', 'login' => 'sus', 'caps' => array( 'read' ) ),
	4 => array( 'name' => 'Redacción Deportiva', 'login' => 'redaccion', 'email' => 'redaccion@noticias-ejemplo.test', 'caps' => array( 'edit_posts', 'read' ) ),
	5 => array( 'name' => 'Juan Pérez', 'login' => 'jperez', 'caps' => array( 'edit_posts', 'read' ) ),
	6 => array( 'name' => 'Juan Pérez', 'login' => 'jperez2', 'caps' => array( 'edit_posts', 'read' ) ),
);
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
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
$call   = function ( array $input ) use ( &$n ) { return array( 'id' => 'toolu_' . ( ++$n ), 'name' => 'digitalisimo-ia-post-terms', 'input' => $input ); };
$say    = function ( array $calls, $text = 'Va.' ) { $GLOBALS['script'] = array( array( 'text' => $text, 'calls' => $calls ), 'Listo.' ); };
$sent   = function () { $last = end( $GLOBALS['model_calls'] )['messages']; foreach ( array_reverse( $last ) as $m ) if ( 'tool' === $m['role'] ) return json_decode( $m['content'], true ); return null; };
$names  = function ( $post, $tax ) { return array_map( function ( $t ) { return $t->name; }, wp_get_object_terms( $post, $tax ) ); };
// Lo que la tarjeta no puede decir: números, nombres internos ni palabras en inglés.
$plain  = function ( $text ) { return ! preg_match( '/\d|\b(post|posts|tag|tags|category|categories|taxonomy|term|terms|author|ID|slug|update|undo|product_cat|post_tag)\b/i', (string) $text ); };

$sin  = make_term( 'Sin categoría', 'category' );
$GLOBALS['options']['default_category'] = $sin;
$deporte = make_term( 'Deporte Local', 'category' );
make_term( 'Cultura', 'category' );
make_term( 'Futbol', 'post_tag' );
$title = 'Orientan sobre la importancia de la alimentación';
$nota  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $title, 'post_name' => 'orientan-alimentacion', 'post_author' => 1 ) );
wp_set_object_terms( $nota, array( $sin ), 'category' );
wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Arranca la liga infantil', 'post_author' => 1 ) );

/* ---------------- X2: se ofrece y las instrucciones la nombran ---------------- */
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
check( isset( $catalog['digitalisimo-ia/post-terms'] ) && isset( Digitalisimo_AI_Assistant_Tools::offered( $catalog )['digitalisimo-ia/post-terms'] ), 'X2: la herramienta de autor, categorías y etiquetas está en el catálogo y se le ofrece al modelo' );
$sys = Digitalisimo_AI_Assistant::system_prompt();
check( false !== strpos( $sys, 'digitalisimo-ia/post-terms' ) && false !== stripos( $sys, 'autor' ) && false !== strpos( $sys, 'nunca des pasos' ), 'X2: las instrucciones dicen que sí puede poner autor, categorías y etiquetas, sin pasos manuales' );

/* ---------------- X1: el caso real ---------------- */
$GLOBALS['user'] = 1;
$real = array( 'action' => 'update', 'post' => $title, 'author' => 'Redacción Deportiva', 'terms' => array( array( 'taxonomy' => 'categoría', 'names' => array( 'Deporte Local' ) ), array( 'taxonomy' => 'etiqueta', 'names' => array( 'Liga Municipal' ) ) ) );
$say( array( $call( $real ) ), 'Lo dejo listo.' );
$ev   = $events( $route( 'rest_message', $req( array( 'message' => 'Pon autor Redacción Deportiva, categoría Deporte Local y etiqueta Liga Municipal a «' . $title . '»' ) ) ) );
$cid  = $ev[0]['id'] ?? 0;
$card = $of( $ev, 'confirm' );
check( 1 === count( $card ) && 'write' === $card[0]['action']['kind'] && 'digitalisimo-ia/post-terms' === $card[0]['action']['ability'], 'X1: el cambio va a la tarjeta (un cambio en vivo, sin casilla de «no tiene vuelta atrás»): ' . json_encode( $of( $ev, 'tool' ), JSON_UNESCAPED_UNICODE ) );
$text = $card[0]['action']['text'] ?? '';
check( 0 === strpos( $text, 'Voy a poner a Redacción Deportiva como autor, la categoría Deporte Local y la etiqueta Liga Municipal en la entrada «' . $title . '»' ), 'X1: la tarjeta lo dice en llano: ' . $text );
check( false !== strpos( $text, 'La etiqueta Liga Municipal no existe todavía: la voy a crear' ), 'X1: la tarjeta avisa que la etiqueta se crea: ' . $text );
check( false !== strpos( $text, 'Ya no estará en «Sin categoría».' ), 'X1: y que deja de estar en «Sin categoría»: ' . $text );
check( $plain( $text ) && true === ( $card[0]['action']['undo'] ?? null ) && false === ( $card[0]['action']['ack'] ?? null ), 'X1: sin números ni palabras técnicas, «puedes deshacerlo» y sin casilla: ' . $text );
check( 1 === (int) $GLOBALS['posts'][ $nota ]->post_author && array( 'Sin categoría' ) === $names( $nota, 'category' ) && array() === $names( $nota, 'post_tag' ) && empty( $GLOBALS['inserted_terms'] ), 'X1: antes de «Sí» no cambia nada (ni se crea la etiqueta)' );
$GLOBALS['script'] = array( 'Listo: quedó con Redacción Deportiva como autor.' );
$ev   = $events( $route( 'rest_confirm', $req( array( 'conversation' => $cid, 'action' => $card[0]['action']['id'] ?? '', 'decision' => 'approve' ) ) ) );
$tool = $of( $ev, 'tool' );
check( 'ok' === ( $tool[0]['message']['status'] ?? '' ), 'X1: al confirmar se aplica: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
check( 4 === (int) $GLOBALS['posts'][ $nota ]->post_author, 'X1: el autor es Redacción Deportiva' );
check( array( 'Deporte Local' ) === $names( $nota, 'category' ), 'X1: la categoría es Deporte Local (sin «Sin categoría»): ' . json_encode( $names( $nota, 'category' ), JSON_UNESCAPED_UNICODE ) );
check( array( 'Liga Municipal' ) === $names( $nota, 'post_tag' ) && 1 === count( $GLOBALS['inserted_terms'] ?? array() ), 'X1: la etiqueta Liga Municipal se creó y quedó puesta' );
$data = $sent();
check( ! empty( $data['datos']['change_id'] ), 'X1: el resultado trae con qué deshacerlo: ' . json_encode( $data, JSON_UNESCAPED_UNICODE ) );
$log = get_option( Digitalisimo_AI_Assistant_Tools::LOG );
check( is_array( $log ) && 'digitalisimo-ia/post-terms' === end( $log )['ability'] && 'ok' === end( $log )['result'], 'X1: queda en la bitácora del Asistente' );

/* ---------------- X6: deshacer ---------------- */
$say( array( $call( array( 'action' => 'undo', 'change_id' => (string) ( $data['datos']['change_id'] ?? '' ) ) ) ) );
$ev   = $events( $route( 'rest_message', $req( array( 'message' => 'mejor déjalo como estaba', 'conversation' => $cid ) ) ) );
$card = $of( $ev, 'confirm' );
$text = $card[0]['action']['text'] ?? '';
check( 1 === count( $card ) && false !== strpos( $text, 'como estaba' ) && false !== strpos( $text, 'Ana Admin' ) && false !== strpos( $text, 'Liga Municipal' ) && $plain( $text ), 'X6: deshacer pide confirmación y lo dice en llano: ' . $text . json_encode( $of( $ev, 'tool' ), JSON_UNESCAPED_UNICODE ) );
check( 4 === (int) $GLOBALS['posts'][ $nota ]->post_author, 'X6: antes de «Sí» no se deshace' );
$ev = $events( $route( 'rest_confirm', $req( array( 'conversation' => $cid, 'action' => $card[0]['action']['id'] ?? '', 'decision' => 'approve' ) ) ) );
check( 'ok' === ( $of( $ev, 'tool' )[0]['message']['status'] ?? '' ), 'X6: al confirmar se deshace: ' . json_encode( $of( $ev, 'tool' ), JSON_UNESCAPED_UNICODE ) );
check( 1 === (int) $GLOBALS['posts'][ $nota ]->post_author && array( 'Sin categoría' ) === $names( $nota, 'category' ) && array() === $names( $nota, 'post_tag' ), 'X6: autor, categoría y etiquetas como estaban' );
check( ! get_terms( array( 'taxonomy' => 'post_tag', 'name' => 'Liga Municipal' ) ) && get_term( $deporte ), 'X6: la etiqueta que creó (y ya nadie usa) se borra; la categoría que ya existía, no' );
// Otra vez el mismo deshacer: ya no.
$GLOBALS['executed'] = array();
$say( array( $call( array( 'action' => 'undo', 'change_id' => (string) ( $data['datos']['change_id'] ?? '' ) ) ) ) );
$ev = $events( $route( 'rest_message', $req( array( 'message' => 'deshazlo otra vez', 'conversation' => $cid ) ) ) );
check( ! $of( $ev, 'confirm' ) && array() === $GLOBALS['executed'], 'X6: un cambio ya deshecho no se vuelve a deshacer' );
// Si alguien cambió la entrada después, no se pisa.
$say( array( $call( array( 'action' => 'update', 'post' => $title, 'terms' => array( array( 'taxonomy' => 'categoría', 'names' => array( 'Cultura' ) ) ) ) ) ) );
$ev   = $events( $route( 'rest_message', $req( array( 'message' => 'ponle Cultura', 'conversation' => $cid ) ) ) );
$card = $of( $ev, 'confirm' );
$events( $route( 'rest_confirm', $req( array( 'conversation' => $cid, 'action' => $card[0]['action']['id'] ?? '', 'decision' => 'approve' ) ) ) );
check( array( 'Cultura' ) === $names( $nota, 'category' ), 'X6: «agregar» Cultura a una entrada en «Sin categoría» la deja en Cultura' );
wp_set_object_terms( $nota, array( $deporte ), 'category' ); // Alguien la cambió a mano.
$GLOBALS['executed'] = array();
$say( array( $call( array( 'action' => 'undo' ) ) ) );
$ev   = $events( $route( 'rest_message', $req( array( 'message' => 'deshaz lo último', 'conversation' => $cid ) ) ) );
$tool = $of( $ev, 'tool' );
check( ! $of( $ev, 'confirm' ) && array() === $GLOBALS['executed'] && false !== strpos( (string) ( $tool[0]['message']['detail'] ?? '' ), 'cambió' ), 'X6: si alguien la cambió después, no se deshace y lo dice: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );

/* ---------------- X3: una etiqueta que no existe, sin poder crearla ---------------- */
$GLOBALS['user'] = 2; // Eli Editora: edita entradas, no administra categorías.
$GLOBALS['executed'] = array();
$say( array( $call( array( 'action' => 'update', 'post' => $title, 'terms' => array( array( 'taxonomy' => 'etiqueta', 'names' => array( 'Nueva Etiqueta' ) ) ) ) ) ) );
$ev   = $events( $route( 'rest_message', $req( array( 'message' => 'ponle la etiqueta Nueva Etiqueta' ) ) ) );
$tool = $of( $ev, 'tool' );
check( ! $of( $ev, 'confirm' ) && array() === $GLOBALS['executed'] && 'denied' === ( $tool[0]['message']['status'] ?? '' ), 'X3: sin poder crear etiquetas, ni tarjeta ni ejecución: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
check( false !== strpos( (string) $tool[0]['message']['detail'], 'Nueva Etiqueta' ) && false !== strpos( (string) $tool[0]['message']['detail'], 'no existe' ) && 'permiso' === ( $sent()['motivo'] ?? '' ), 'X3: dice que no existe y que su usuario no puede crearla (motivo «permiso»)' );
check( ! get_terms( array( 'taxonomy' => 'post_tag', 'name' => 'Nueva Etiqueta' ) ), 'X3: no se creó nada' );
$say( array( $call( array( 'action' => 'update', 'post' => $title, 'terms' => array( array( 'taxonomy' => 'etiqueta', 'names' => array( 'futbol' ) ) ) ) ) ) );
$card = $of( $events( $route( 'rest_message', $req( array( 'message' => 'ponle la etiqueta futbol' ) ) ) ), 'confirm' );
check( 1 === count( $card ) && false !== strpos( $card[0]['action']['text'], 'la etiqueta Futbol' ) && false === strpos( $card[0]['action']['text'], 'crear' ), 'X3: una etiqueta que ya existe sí la puede poner (con su nombre real): ' . ( $card[0]['action']['text'] ?? '' ) );

/* ---------------- X4: sin permiso para cambiar el autor ---------------- */
$GLOBALS['executed'] = array();
$say( array( $call( array( 'action' => 'update', 'post' => $title, 'author' => 'Redacción Deportiva' ) ) ) );
$ev   = $events( $route( 'rest_message', $req( array( 'message' => 'pon de autor a Redacción Deportiva' ) ) ) );
$tool = $of( $ev, 'tool' );
check( ! $of( $ev, 'confirm' ) && array() === $GLOBALS['executed'] && 'denied' === ( $tool[0]['message']['status'] ?? '' ) && 'permiso' === ( $sent()['motivo'] ?? '' ), 'X4: sin edit_others_posts no se cambia el autor a otra persona: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
check( false !== strpos( (string) $tool[0]['message']['detail'], 'autor' ) && 1 === (int) $GLOBALS['posts'][ $nota ]->post_author, 'X4: lo dice en llano y el autor sigue igual: ' . ( $tool[0]['message']['detail'] ?? '' ) );

/* ---------------- X4b: sin edit_others_posts no se listan usuarios ajenos ni se buscan correos ---------------- */
$tools_ab = wp_get_ability( 'digitalisimo-ia/post-terms' );
$found    = $tools_ab ? $tools_ab->execute( array( 'action' => 'search', 'author' => 'Redacción Deportiva' ) ) : null;
check( is_array( $found ) && array() === ( $found['autores'] ?? array() ), 'X4b: quien no puede poner a otra persona como autor no ve usuarios ajenos al buscar: ' . json_encode( $found, JSON_UNESCAPED_UNICODE ) );
$found    = $tools_ab ? $tools_ab->execute( array( 'action' => 'search', 'author' => 'redaccion@noticias-ejemplo.test' ) ) : null;
check( is_array( $found ) && array() === ( $found['autores'] ?? array() ), 'X4b: ni confirma correos: ' . json_encode( $found, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['user'] = 1;
$found    = $tools_ab ? $tools_ab->execute( array( 'action' => 'search', 'author' => 'redaccion@noticias-ejemplo.test' ) ) : null;
check( is_array( $found ) && 'Redacción Deportiva' === ( $found['autores'][0]['nombre'] ?? '' ) && false === strpos( json_encode( $found ), 'redaccion@' ), 'X4b: quien administra sí encuentra por correo, sin que se repita el correo: ' . json_encode( $found, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['user'] = 2;

/* ---------------- X5: un nombre que coincide con varios ---------------- */
$GLOBALS['user'] = 1;
$GLOBALS['executed'] = array();
$say( array( $call( array( 'action' => 'update', 'post' => $title, 'author' => 'Juan Pérez' ) ) ) );
$ev   = $events( $route( 'rest_message', $req( array( 'message' => 'pon de autor a Juan Pérez' ) ) ) );
$tool = $of( $ev, 'tool' );
$detail = (string) ( $tool[0]['message']['detail'] ?? '' );
check( ! $of( $ev, 'confirm' ) && array() === $GLOBALS['executed'] && 'error' === ( $tool[0]['message']['status'] ?? '' ), 'X5: con dos «Juan Pérez» no hay tarjeta ni cambio: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
check( false !== strpos( $detail, 'jperez' ) && false !== strpos( $detail, 'jperez2' ) && false !== strpos( $detail, 'cuál' ), 'X5: dice quiénes coinciden para preguntar cuál: ' . $detail );
$say( array( $call( array( 'action' => 'update', 'post' => $title, 'author' => 'jperez2' ) ) ) );
$card = $of( $events( $route( 'rest_message', $req( array( 'message' => 'el de usuario jperez2' ) ) ) ), 'confirm' );
check( 1 === count( $card ) && 0 === strpos( $card[0]['action']['text'], 'Voy a poner a Juan Pérez como autor' ), 'X5: con el usuario exacto, la tarjeta: ' . ( $card[0]['action']['text'] ?? '' ) );
// «cuenta N», como se nombra ante el modelo a quien tiene un correo por usuario: si otra persona se llama justo así, pregunta.
require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-users.php';
if ( ! function_exists( 'get_userdata' ) ) { function get_userdata( $id ) { $u = $GLOBALS['users'][ (int) $id ] ?? null; return $u ? (object) array( 'ID' => (int) $id, 'display_name' => $u['name'], 'user_login' => $u['login'] ?? '', 'user_email' => $u['email'] ?? '', 'roles' => array() ) : false; } }
$kept_users = $GLOBALS['users'];
$pid5       = max( array_keys( $kept_users ) );
$say( array( $call( array( 'action' => 'update', 'post' => $title, 'author' => 'cuenta ' . $pid5 ) ) ) );
$card = $of( $events( $route( 'rest_message', $req( array( 'message' => 'esa cuenta' ) ) ) ), 'confirm' );
check( 1 === count( $card ) && false !== strpos( $card[0]['action']['text'], $kept_users[ $pid5 ]['name'] ), 'X5: «cuenta N» es esa persona: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['users'][ $pid5 + 1 ] = array( 'name' => 'Cuenta ' . $pid5, 'login' => 'homonima' ) + $kept_users[ $pid5 ];
$say( array( $call( array( 'action' => 'update', 'post' => $title, 'author' => 'cuenta ' . $pid5 ) ) ) );
$ev = $events( $route( 'rest_message', $req( array( 'message' => 'esa cuenta' ) ) ) );
check( ! $of( $ev, 'confirm' ) && false !== strpos( (string) ( $of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), 'homonima' ), 'X5: y si otra se llama así, dice las dos y pregunta: ' . json_encode( $of( $ev, 'tool' ), JSON_UNESCAPED_UNICODE ) );
$say( array( $call( array( 'action' => 'update', 'post' => $title, 'author' => '@cuenta ' . $pid5 ) ) ) );
$card = $of( $events( $route( 'rest_message', $req( array( 'message' => 'esa cuenta' ) ) ) ), 'confirm' );
check( 1 === count( $card ) && false !== strpos( $card[0]['action']['text'], $kept_users[ $pid5 ]['name'] ), 'X5: «@cuenta N» es siempre esa persona: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
// Con @ y un número que no es de nadie, o de alguien que no puede escribir, no se toma a quien se llama así.
$GLOBALS['users'][ $pid5 + 1 ]['name'] = 'Cuenta 977';
$say( array( $call( array( 'action' => 'update', 'post' => $title, 'author' => '@cuenta 977' ) ) ) );
$ev = $events( $route( 'rest_message', $req( array( 'message' => 'esa cuenta' ) ) ) );
check( ! $of( $ev, 'confirm' ) && false !== strpos( (string) ( $of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), 'número 977' ), 'X5: «@cuenta 977» sin nadie con ese número: ' . json_encode( $ev, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['users'][976] = array( 'name' => 'Lectora', 'login' => 'lectora', 'caps' => array( 'read' ) ) + $kept_users[ $pid5 ];
$GLOBALS['users'][ $pid5 + 1 ]['name'] = 'Cuenta 976';
$say( array( $call( array( 'action' => 'update', 'post' => $title, 'author' => '@cuenta 976' ) ) ) );
$ev = $events( $route( 'rest_message', $req( array( 'message' => 'esa cuenta' ) ) ) );
check( ! $of( $ev, 'confirm' ) && false !== strpos( (string) ( $of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), 'no puede ser autor' ), 'X5: «@cuenta N» de quien no puede escribir lo dice: ' . json_encode( $ev, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['users'] = $kept_users;
// Un título que coincide con varias entradas también pregunta.
wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Arranca la liga infantil', 'post_author' => 1 ) );
$say( array( $call( array( 'action' => 'update', 'post' => 'arranca la liga infantil', 'terms' => array( array( 'taxonomy' => 'categoría', 'names' => array( 'Deporte Local' ) ) ) ) ) ) );
$ev   = $events( $route( 'rest_message', $req( array( 'message' => 'ponle deporte local a arranca la liga infantil' ) ) ) );
check( ! $of( $ev, 'confirm' ) && false !== strpos( (string) ( $of( $ev, 'tool' )[0]['message']['detail'] ?? '' ), 'cuál' ), 'X5: un título con dos coincidencias pregunta cuál: ' . json_encode( $of( $ev, 'tool' ), JSON_UNESCAPED_UNICODE ) );

/* ---------------- X7: una categoría de producto ---------------- */
$bombas = make_term( 'Bombas', 'product_cat' );
$prod   = wp_insert_post( array( 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => 'Bomba sumergible 1 HP', 'post_author' => 1 ) );
$say( array( $call( array( 'action' => 'update', 'post' => 'Bomba sumergible 1 HP', 'post_type' => 'product', 'terms' => array( array( 'taxonomy' => 'categoría', 'names' => array( 'bombas' ) ), array( 'taxonomy' => 'etiqueta', 'names' => array( 'Oferta' ) ) ) ) ) ) );
$ev   = $events( $route( 'rest_message', $req( array( 'message' => 'pon la bomba en la categoría Bombas con la etiqueta Oferta' ) ) ) );
$card = $of( $ev, 'confirm' );
check( 1 === count( $card ) && false !== strpos( $card[0]['action']['text'], 'la categoría Bombas y la etiqueta Oferta en el producto «Bomba sumergible 1 HP»' ), 'X7: en un producto, «categoría» es la de productos: ' . ( $card[0]['action']['text'] ?? json_encode( $of( $ev, 'tool' ), JSON_UNESCAPED_UNICODE ) ) );
$events( $route( 'rest_confirm', $req( array( 'conversation' => $ev[0]['id'], 'action' => $card[0]['action']['id'] ?? '', 'decision' => 'approve' ) ) ) );
check( array( 'Bombas' ) === $names( $prod, 'product_cat' ) && array( 'Oferta' ) === $names( $prod, 'product_tag' ) && array() === $names( $prod, 'category' ), 'X7: el producto quedó en la categoría Bombas con la etiqueta Oferta (de productos)' );

/* ---------------- X8: buscar sólo lee; el MCP del sitio la ofrece ---------------- */
$GLOBALS['executed'] = array();
$say( array( $call( array( 'action' => 'search', 'post' => 'importancia de la alimentación', 'author' => 'Juan' ) ) ) );
$ev   = $events( $route( 'rest_message', $req( array( 'message' => '¿qué autor y categorías tiene la nota de la alimentación?' ) ) ) );
$data = $sent();
check( ! $of( $ev, 'confirm' ) && 'ok' === ( $data['estado'] ?? '' ), 'X8: buscar corre sin tarjeta: ' . json_encode( $data, JSON_UNESCAPED_UNICODE ) );
$found = $data['datos']['entradas'][0] ?? array();
check( $title === ( $found['titulo'] ?? '' ) && 'Ana Admin' === ( $found['autor'] ?? '' ) && in_array( 'Deporte Local', (array) ( $found['clasificaciones']['categoría'] ?? array() ), true ), 'X8: trae la entrada con su autor y sus categorías: ' . json_encode( $found, JSON_UNESCAPED_UNICODE ) );
check( 2 === count( $data['datos']['autores'] ?? array() ), 'X8: y quiénes coinciden con el autor buscado' );
check( in_array( 'digitalisimo-ia/post-terms', Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'X8: el servidor MCP del sitio la ofrece' );

echo "OK ia-assistant-taxonomias: {$checks} comprobaciones\n";
