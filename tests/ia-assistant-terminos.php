<?php
/**
 * IA Tools · el Asistente administra las categorías y etiquetas del blog (pedido del dueño del 2026-12-04: «el
 * Asistente debe poder hacer todo», sin mandar a la persona a hacerlo a mano). `digitalisimo-ia/post-terms` sólo
 * ponía, creaba o quitaba categorías y etiquetas de una entrada; ahora también, con su tarjeta en llano y deshacer:
 *   M1  la herramienta se ofrece con las acciones nuevas y las instrucciones las nombran;
 *   M2  buscar una categoría por nombre trae cuántas entradas tiene, dentro de cuál está y su descripción (sin tarjeta);
 *   M3  renombrar (nombre y, si se pide, la dirección): la tarjeta dice cuántas entradas tiene, nada cambia antes de
 *       «Sí», y deshacer regresa nombre y dirección; un nombre que ya usa otra categoría no se pisa;
 *   M4  la descripción y la categoría de arriba (también «ninguna»), con deshacer; sin ciclos; una etiqueta no va
 *       dentro de otra;
 *   M5  fusionar: todas sus entradas pasan a la otra (las que ya estaban ahí no se repiten), las de adentro suben un
 *       nivel, el enlace del menú lleva a la otra y la de origen se borra; deshacer la recrea con su mismo nombre,
 *       dirección, descripción, categoría de arriba y datos propios (imagen…), le devuelve sus entradas, quita la otra
 *       sólo de las que no la tenían, regresa las de adentro y el enlace del menú; no se deshace dos veces;
 *   M6  borrar una categoría: las entradas que sólo tenían ésa quedan en «Sin categoría», como en WordPress; el menú
 *       la pierde; deshacer la recrea completa, le devuelve sus entradas, las saca de «Sin categoría» sólo si no
 *       estaban ahí antes y vuelve a poner su enlace en el menú en el mismo lugar (con lo que colgaba de él);
 *   M7  borrar una etiqueta y deshacerlo;
 *   M8  permisos: quien no administra categorías no las cambia, ni junta, ni borra (sin tarjeta, motivo «permiso»);
 *   M9  nombres que coinciden con varias: pregunta cuál; con el número que da buscar, sí;
 *   M10 «Sin categoría» no se borra ni se junta (WordPress no lo permite), pero sí se renombra;
 *   M11 deshacer no pisa: si después alguien creó otra con el mismo nombre o la renombró, no deshace;
 *   M12 cadenas: borrar una de adentro, luego la de arriba, y deshacer las dos en orden inverso deja todo igual;
 *   M13 si borrar falla a la mitad de una fusión, las entradas quedan como estaban;
 *   M14 «deshaz lo último» sin decir cuál deshace la última fusión.
 *   M21 un nombre escrito sin espacio, con guion o pegado encuentra su categoría; uno casi igual devuelve los
 *       parecidos en vez de fallar (falla con fe8fe31b).
 *   M22 crear una categoría o etiqueta sin ponerla en nada (dentro de otra, con descripción y, si se pide, dirección):
 *       tarjeta, deshacer (la borra si nadie la usó ni la cambió), permiso de quien las administra; la que ya existe
 *       no se repite;
 *   M23 las clasificaciones propias con pantalla en el escritorio valen aunque no sean públicas; las internas, no;
 *   M24 lo que una acción no usa se rechaza diciendo lo que sí vale. M22–M24 fallan con 91306381.
 * Falla con el código de main 7e858ea4 (IA Tools 1.0.92). Uso: php tests/ia-assistant-terminos.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '' ) as $part ) {
	require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
}
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-post-terms.php';
function rest_get_authenticated_app_password() { return null; }

/* ---------------- Taxonomías, términos, metadatos y menús, como WordPress ---------------- */
$cap = function ( $assign, $edit ) { return (object) array( 'assign_terms' => $assign, 'edit_terms' => $edit, 'manage_terms' => $edit, 'delete_terms' => $edit ); };
$GLOBALS['taxonomies'] = array(
	'category' => (object) array( 'name' => 'category', 'public' => true, 'show_ui' => true, 'hierarchical' => true, 'object_type' => array( 'post' ), 'labels' => (object) array( 'name' => 'Categorías', 'singular_name' => 'Categoría' ), 'cap' => $cap( 'edit_posts', 'manage_categories' ) ),
	'post_tag' => (object) array( 'name' => 'post_tag', 'public' => true, 'show_ui' => true, 'hierarchical' => false, 'object_type' => array( 'post' ), 'labels' => (object) array( 'name' => 'Etiquetas', 'singular_name' => 'Etiqueta' ), 'cap' => $cap( 'edit_posts', 'manage_categories' ) ),
);
$GLOBALS['terms'] = array(); $GLOBALS['rel'] = array(); $GLOBALS['next_term'] = 1; $GLOBALS['tmeta'] = array();
function get_taxonomy( $t ) { return $GLOBALS['taxonomies'][ $t ] ?? false; }
function taxonomy_exists( $t ) { return isset( $GLOBALS['taxonomies'][ $t ] ); }
function is_taxonomy_hierarchical( $t ) { return ! empty( $GLOBALS['taxonomies'][ $t ]->hierarchical ); }
function get_object_taxonomies( $type, $output = 'names' ) {
	$type = is_object( $type ) ? $type->post_type : $type;
	$out  = array();
	foreach ( $GLOBALS['taxonomies'] as $name => $tax ) if ( in_array( $type, $tax->object_type, true ) ) $out[ $name ] = 'objects' === $output ? $tax : $name;
	return 'objects' === $output ? $out : array_values( $out );
}
function get_post_types( $args = array(), $output = 'names' ) { return array( 'post' => 'post', 'page' => 'page' ); }
function term_count( $id ) { $n = 0; foreach ( $GLOBALS['rel'] as $p => $by ) foreach ( $by as $t => $ids ) if ( 'nav_menu' !== $t && in_array( (int) $id, $ids, true ) ) $n++; return $n; }
function make_term( $name, $tax, $parent = 0, $slug = null, $desc = '' ) { $id = $GLOBALS['next_term']++; $GLOBALS['terms'][ $id ] = (object) array( 'term_id' => $id, 'term_taxonomy_id' => $id, 'name' => $name, 'slug' => null === $slug ? sanitize_title( remove_accents( $name ) ) : $slug, 'taxonomy' => $tax, 'parent' => (int) $parent, 'description' => $desc, 'count' => 0 ); return $id; }
function get_term( $id, $tax = '' ) { $t = $GLOBALS['terms'][ (int) ( is_object( $id ) ? $id->term_id : $id ) ] ?? null; if ( ! $t || ( '' !== $tax && $t->taxonomy !== $tax ) ) return null; $t = clone $t; $t->count = term_count( $t->term_id ); return $t; }
function term_exists( $id, $tax = '' ) { return get_term( $id, $tax ) ? array( 'term_id' => (int) $id ) : null; }
function get_terms( $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['terms'] as $t ) {
		if ( isset( $args['taxonomy'] ) && ! in_array( $t->taxonomy, (array) $args['taxonomy'], true ) ) continue;
		if ( isset( $args['parent'] ) && (int) $t->parent !== (int) $args['parent'] ) continue;
		if ( isset( $args['slug'] ) && ! in_array( $t->slug, (array) $args['slug'], true ) ) continue;
		if ( isset( $args['name'] ) && ! in_array( mb_strtolower( $t->name ), array_map( 'mb_strtolower', (array) $args['name'] ), true ) ) continue;
		if ( isset( $args['search'] ) && false === mb_stripos( remove_accents( $t->name ), remove_accents( (string) $args['search'] ) ) && false === stripos( $t->slug, (string) $args['search'] ) ) continue;
		$out[] = get_term( $t->term_id );
	}
	return 'ids' === ( $args['fields'] ?? '' ) ? array_map( function ( $t ) { return $t->term_id; }, $out ) : $out;
}
// Como el núcleo: el nombre y los datos llegan con barras (wp_slash) y se les quitan al guardar.
function wp_insert_term( $name, $tax, $args = array() ) {
	if ( ! empty( $GLOBALS['fail_insert'] ) ) return new WP_Error( 'db', 'falla' );
	$name = wp_unslash( $name ); $args = array_map( 'wp_unslash', (array) $args );
	$given = isset( $args['slug'] ) && '' !== $args['slug'];
	$slug  = $given ? $args['slug'] : sanitize_title( remove_accents( $name ) );
	// Como el núcleo: un nombre repetido sólo choca si no se dio otra dirección; una dirección repetida, siempre.
	foreach ( $GLOBALS['terms'] as $t ) if ( $t->taxonomy === $tax && ( $t->slug === $slug || ( ! $given && mb_strtolower( $t->name ) === mb_strtolower( $name ) && (int) $t->parent === (int) ( $args['parent'] ?? 0 ) ) ) ) return new WP_Error( 'term_exists', 'Ya existe.', $t->term_id );
	$id = make_term( $name, $tax, (int) ( $args['parent'] ?? 0 ), $slug, (string) ( $args['description'] ?? '' ) );
	$GLOBALS['inserted_terms'][] = $id;
	return array( 'term_id' => $id, 'term_taxonomy_id' => $id );
}
function wp_update_term( $id, $tax, $args = array() ) {
	$t = $GLOBALS['terms'][ (int) $id ] ?? null;
	if ( ! $t || $t->taxonomy !== $tax ) return new WP_Error( 'invalid_term', 'No existe.' );
	$args = array_map( 'wp_unslash', (array) $args );
	if ( isset( $args['slug'] ) ) foreach ( $GLOBALS['terms'] as $o ) if ( $o->taxonomy === $tax && $o->term_id !== $t->term_id && $o->slug === $args['slug'] ) return new WP_Error( 'duplicate_term_slug', 'Dirección en uso.' );
	foreach ( array( 'name', 'slug', 'description', 'parent' ) as $k ) if ( array_key_exists( $k, $args ) ) $t->$k = 'parent' === $k ? (int) $args[ $k ] : $args[ $k ];
	$GLOBALS['updated_terms'][] = array( $id, $args );
	return array( 'term_id' => (int) $id, 'term_taxonomy_id' => (int) $id );
}
function get_term_meta( $id, $key = '', $single = false ) {
	$all = $GLOBALS['tmeta'][ (int) $id ] ?? array();
	if ( '' === $key ) return $all; // Como el núcleo: sin clave, los valores crudos (serializados).
	$vals = array_map( 'maybe_unserialize', $all[ $key ] ?? array() );
	return $single ? ( $vals[0] ?? '' ) : $vals;
}
function add_term_meta( $id, $key, $value, $unique = false ) { $GLOBALS['tmeta'][ (int) $id ][ $key ][] = maybe_serialize( wp_unslash( $value ) ); return true; }
function maybe_serialize( $v ) { return is_array( $v ) || is_object( $v ) ? serialize( $v ) : $v; }
function maybe_unserialize( $v ) { if ( is_string( $v ) && preg_match( '/^(a|O|s|i|b|d):/', $v ) ) { $u = @unserialize( $v ); if ( false !== $u || 'b:0;' === $v ) return $u; } return $v; }
function wp_get_object_terms( $id, $tax, $args = array() ) {
	$ids = $GLOBALS['rel'][ (int) $id ][ $tax ] ?? array();
	if ( 'ids' === ( $args['fields'] ?? '' ) ) return $ids;
	return array_values( array_filter( array_map( 'get_term', $ids ) ) );
}
function wp_set_object_terms( $id, $terms, $tax, $append = false ) {
	if ( ! empty( $GLOBALS['fail_set'] ) && in_array( (int) $id, $GLOBALS['fail_set'], true ) ) return new WP_Error( 'db', 'falla' );
	$ids = array_values( array_unique( array_map( 'intval', (array) $terms ) ) );
	$GLOBALS['rel'][ (int) $id ][ $tax ] = $append ? array_values( array_unique( array_merge( $GLOBALS['rel'][ (int) $id ][ $tax ] ?? array(), $ids ) ) ) : $ids;
	return $ids;
}
function wp_remove_object_terms( $id, $terms, $tax ) { $GLOBALS['rel'][ (int) $id ][ $tax ] = array_values( array_diff( $GLOBALS['rel'][ (int) $id ][ $tax ] ?? array(), array_map( 'intval', (array) $terms ) ) ); return true; }
function get_objects_in_term( $id, $tax ) { $out = array(); foreach ( $GLOBALS['rel'] as $p => $by ) if ( in_array( (int) $id, $by[ $tax ] ?? array(), true ) ) $out[] = (string) $p; return $out; }
/** Como wp_delete_term() del núcleo: no borra la de base; sube a las de adentro; las entradas que sólo tenían ésa pasan a la de base; borra sus datos propios y sus enlaces del menú. */
function wp_delete_term( $id, $tax, $args = array() ) {
	$id = (int) $id;
	$t  = $GLOBALS['terms'][ $id ] ?? null;
	if ( ! $t || $t->taxonomy !== $tax ) return false;
	if ( ! empty( $GLOBALS['fail_delete'] ) ) return new WP_Error( 'db', 'falla' );
	$default = 'category' === $tax ? (int) get_option( 'default_category' ) : 0;
	if ( $default === $id ) return 0;
	foreach ( $GLOBALS['terms'] as $o ) if ( $o->taxonomy === $tax && (int) $o->parent === $id ) $o->parent = (int) $t->parent;
	$step = 0;
	foreach ( get_objects_in_term( $id, $tax ) as $obj ) {
		// La petición se corta a la mitad (tiempo, memoria): lo hecho hasta aquí queda hecho.
		if ( isset( $GLOBALS['die_after'] ) && $step++ >= $GLOBALS['die_after'] ) throw new RuntimeException( 'cortada' );
		$now = $GLOBALS['rel'][ (int) $obj ][ $tax ];
		$GLOBALS['rel'][ (int) $obj ][ $tax ] = 1 === count( $now ) && $default ? array( $default ) : array_values( array_diff( $now, array( $id ) ) );
	}
	unset( $GLOBALS['terms'][ $id ], $GLOBALS['tmeta'][ $id ] );
	foreach ( wp_get_associated_nav_menu_items( $id, 'taxonomy', $tax ) as $item ) wp_delete_post( $item, true );
	$GLOBALS['deleted_terms'][] = $id;
	return true;
}
// Menús: los enlaces son entradas nav_menu_item con sus datos en metadatos, en un menú (taxonomía nav_menu).
function wp_get_associated_nav_menu_items( $object_id, $type = 'post_type', $taxonomy = '' ) {
	$out = array();
	foreach ( $GLOBALS['posts'] as $p ) if ( 'nav_menu_item' === $p->post_type && $type === get_post_meta( $p->ID, '_menu_item_type' ) && (string) $object_id === (string) get_post_meta( $p->ID, '_menu_item_object_id' ) && $taxonomy === get_post_meta( $p->ID, '_menu_item_object' ) ) $out[] = (int) $p->ID;
	return $out;
}
function wp_update_nav_menu_item( $menu_id, $item_id, $args ) {
	$id = $item_id ? $item_id : wp_insert_post( array( 'post_type' => 'nav_menu_item', 'post_status' => $args['menu-item-status'] ?? 'draft', 'post_title' => $args['menu-item-title'] ?? '', 'post_excerpt' => $args['menu-item-attr-title'] ?? '', 'post_content' => $args['menu-item-description'] ?? '', 'menu_order' => (int) ( $args['menu-item-position'] ?? 0 ) ) );
	foreach ( array( 'type' => 'menu-item-type', 'object' => 'menu-item-object', 'object_id' => 'menu-item-object-id', 'menu_item_parent' => 'menu-item-parent-id', 'target' => 'menu-item-target', 'xfn' => 'menu-item-xfn' ) as $meta => $arg ) update_post_meta( $id, '_menu_item_' . $meta, (string) ( $args[ $arg ] ?? '' ) );
	update_post_meta( $id, '_menu_item_classes', array_filter( explode( ' ', (string) ( $args['menu-item-classes'] ?? '' ) ) ) );
	$GLOBALS['rel'][ $id ]['nav_menu'] = array( (int) $menu_id );
	return $id;
}
function get_post_custom( $id ) { $out = array(); foreach ( $GLOBALS['meta'][ (int) $id ] ?? array() as $k => $v ) $out[ $k ] = array( maybe_serialize( $v ) ); return $out; }
function add_post_meta( $id, $k, $v ) { $GLOBALS['meta'][ (int) $id ][ $k ] = wp_unslash( $v ); return true; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ (int) $id ][ $k ] ); return true; }
function menu_link( $menu, $term, $tax, $title = '', $position = 1, $parent = 0 ) { return wp_update_nav_menu_item( $menu, 0, array( 'menu-item-type' => 'taxonomy', 'menu-item-object' => $tax, 'menu-item-object-id' => $term, 'menu-item-title' => $title, 'menu-item-position' => $position, 'menu-item-parent-id' => $parent, 'menu-item-status' => 'publish', 'menu-item-classes' => 'destacado' ) ); }
function menu_items( $menu ) { $out = array(); foreach ( $GLOBALS['posts'] as $p ) if ( 'nav_menu_item' === $p->post_type && in_array( (int) $menu, $GLOBALS['rel'][ $p->ID ]['nav_menu'] ?? array(), true ) ) $out[] = $p; return $out; }
function wp_update_post( $data, $err = false ) { foreach ( $data as $k => $v ) if ( 'ID' !== $k ) $GLOBALS['posts'][ $data['ID'] ]->$k = $v; return $data['ID']; }
function get_post_type( $id ) { $p = get_post( $id ); return $p ? $p->post_type : false; }
function get_users( $args = array() ) { return array(); }
function get_edit_post_link( $id, $ctx = 'display' ) { return 'https://sitio.test/wp-admin/post.php?post=' . (int) $id . '&action=edit'; }

$GLOBALS['users'] = array(
	1 => array( 'name' => 'Ana Admin', 'login' => 'ana', 'caps' => array( 'edit_posts', 'edit_others_posts', 'manage_categories', 'manage_options', 'read' ) ),
	2 => array( 'name' => 'Eli Editora', 'login' => 'eli', 'caps' => array( 'edit_posts', 'read' ) ),
);
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
Digitalisimo_AI_Assistant_Ability::register();
$GLOBALS['script'] = array();
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['model_calls'][] = $request; return $GLOBALS['script'] ? array_shift( $GLOBALS['script'] ) : 'Listo.'; } );

$desk  = new ReflectionProperty( 'Digitalisimo_AI_Assistant_Context', 'desk' );
if ( PHP_VERSION_ID < 80100 ) $desk->setAccessible( true );
$req   = function ( array $params = array() ) { return new WP_REST_Request( $params, array( 'X-Digitalisimo-Assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) ); };
$route = function ( $callback, WP_REST_Request $request ) use ( $desk ) {
	$desk->setValue( null, 0 );
	$allowed = Digitalisimo_AI_Assistant::permission( $request );
	return true === $allowed ? call_user_func( array( 'Digitalisimo_AI_Assistant', $callback ), $request ) : $allowed;
};
$events = function ( $response ) { check( $response instanceof WP_REST_Response, 'La ruta responde con eventos: ' . ( is_wp_error( $response ) ? $response->get_error_message() : gettype( $response ) ) ); return $response instanceof WP_REST_Response ? $response->data['events'] : array(); };
$of     = function ( $events, $type ) { return array_values( array_filter( $events, function ( $e ) use ( $type ) { return $e['type'] === $type; } ) ); };
$n      = 0;
$call   = function ( array $input ) use ( &$n ) { return array( 'id' => 'toolu_' . ( ++$n ), 'name' => 'digitalisimo-ia-post-terms', 'input' => $input ); };
$sent   = function () { $last = end( $GLOBALS['model_calls'] )['messages']; foreach ( array_reverse( $last ) as $m ) if ( 'tool' === $m['role'] ) return json_decode( $m['content'], true ); return null; };
// Pide el cambio y devuelve la tarjeta (o el resultado de la herramienta si no hubo tarjeta).
$ask    = function ( array $input, $message = 'hazlo' ) use ( $route, $req, $events, $of, $call ) {
	$GLOBALS['script'] = array( array( 'text' => 'Va.', 'calls' => array( $call( $input ) ) ), 'Listo.' );
	$GLOBALS['executed'] = array();
	$ev = $events( $route( 'rest_message', $req( array( 'message' => $message ) ) ) );
	return array( 'conv' => $ev[0]['id'] ?? 0, 'card' => $of( $ev, 'confirm' )[0]['action'] ?? null, 'tool' => $of( $ev, 'tool' )[0]['message'] ?? null );
};
$yes    = function ( array $asked ) use ( $route, $req, $events, $of ) {
	$GLOBALS['script'] = array( 'Listo.' );
	$ev = $events( $route( 'rest_confirm', $req( array( 'conversation' => $asked['conv'], 'action' => $asked['card']['id'] ?? '', 'decision' => 'approve' ) ) ) );
	return $of( $ev, 'tool' )[0]['message'] ?? null;
};
$tname  = function ( $id ) { $t = get_term( $id ); return $t ? $t->name : null; };
$names  = function ( $post, $tax = 'category' ) { $out = array_map( function ( $t ) { return $t->name; }, wp_get_object_terms( $post, $tax ) ); sort( $out ); return $out; };
$by     = function ( $name, $tax = 'category' ) { foreach ( $GLOBALS['terms'] as $t ) if ( $t->taxonomy === $tax && $t->name === $name ) return get_term( $t->term_id ); return null; };
// Lo que la tarjeta no puede decir: IDs, nombres internos ni palabras en inglés (los números de entradas sí).
$plain  = function ( $text ) { return ! preg_match( '/\b(ID|post|posts|tag|tags|category|categories|taxonomy|term|terms|slug|update|undo|merge|delete|parent|edit_term|merge_term|delete_term|term_id)\b/i', (string) $text ); };
$post   = function ( $title, array $cats, array $tags = array() ) { $id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $title, 'post_author' => 1 ) ); wp_set_object_terms( $id, $cats, 'category' ); if ( $tags ) wp_set_object_terms( $id, $tags, 'post_tag' ); return $id; };

$sin      = make_term( 'Sin categoría', 'category' );
$GLOBALS['options']['default_category'] = $sin;
$noticias = make_term( 'Noticias', 'category' );
$deportes = make_term( 'Deportes', 'category', $noticias, 'deportes', 'Todo el deporte de la ciudad.' );
$local    = make_term( 'Deporte Local', 'category' );
$cultura  = make_term( 'Cultura', 'category', 0, 'cultura', 'Arte, música y teatro.' );
$teatro   = make_term( 'Teatro', 'category', $cultura );
$futbol   = make_term( 'Futbol', 'post_tag' );
add_term_meta( $deportes, 'imagen', 'https://sitio.test/deportes.jpg' );
add_term_meta( $deportes, 'seo', array( 'titulo' => 'Deportes en la ciudad', 'indexar' => true ) );
add_term_meta( $cultura, 'color', '#aa0000' );
$a = $post( 'Gana el equipo local', array( $deportes ), array( $futbol ) );
$b = $post( 'Torneo de verano', array( $deportes, $local ) );
$c = $post( 'Carrera por la ciudad', array( $deportes, $cultura ) );
$d = $post( 'Obra de teatro en el centro', array( $cultura ) );
$e = $post( 'Concierto y partido', array( $cultura, $local ) );
$f = $post( 'Agenda cultural', array( $cultura, $sin ) );
$g = $post( 'Taller de actuación', array( $teatro ) );
$menu      = make_term( 'Principal', 'nav_menu' );
$link_dep  = menu_link( $menu, $deportes, 'category', '', 2 );
$link_cul  = menu_link( $menu, $cultura, 'category', 'Arte y cultura', 3 );
$link_tea  = menu_link( $menu, $teatro, 'category', '', 4, $link_cul ); // Cuelga del enlace de Cultura.
update_post_meta( $link_cul, '_menu_item_icono', 'estrella' );         // Lo pone el tema.
update_post_meta( $link_cul, '_mega_menu', array( 'columnas' => 3 ) );
$GLOBALS['user'] = 1;

/* ---------------- M1: se ofrece con las acciones nuevas ---------------- */
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
$schema  = $catalog['digitalisimo-ia/post-terms']['schema'] ?? array();
check( ! array_diff( array( 'edit_term', 'merge_term', 'delete_term' ), (array) ( $schema['properties']['action']['enum'] ?? array() ) ), 'M1: post-terms ofrece cambiar, juntar y borrar categorías y etiquetas: ' . json_encode( $schema['properties']['action']['enum'] ?? null ) );
check( strlen( Digitalisimo_AI_Post_Terms::definition()['description'] ) <= 2000, 'M1: la descripción cabe sin cortarse (2000 caracteres): ' . strlen( Digitalisimo_AI_Post_Terms::definition()['description'] ) );
$sys = Digitalisimo_AI_Assistant::system_prompt();
check( false !== strpos( $sys, 'merge_term' ) && false !== strpos( $sys, 'delete_term' ) && false !== strpos( $sys, 'edit_term' ), 'M1: las instrucciones dicen que puede renombrar, juntar y borrar categorías y etiquetas' );

/* ---------------- M2: buscar una categoría ---------------- */
$found = wp_get_ability( 'digitalisimo-ia/post-terms' )->execute( array( 'action' => 'search', 'term' => 'deportes' ) );
$row   = $found['terminos'][0] ?? array();
check( 'Deportes' === ( $row['nombre'] ?? '' ) && 3 === ( $row['entradas'] ?? 0 ) && 'Noticias' === ( $row['dentro_de'] ?? '' ) && 'Todo el deporte de la ciudad.' === ( $row['descripcion'] ?? '' ) && 'categoría' === ( $row['clasificacion'] ?? '' ) && $deportes === ( $row['term_id'] ?? 0 ), 'M2: buscar trae la categoría con sus entradas, dónde está y su descripción: ' . json_encode( $found, JSON_UNESCAPED_UNICODE ) );

/* ---------------- M3: renombrar ---------------- */
$asked = $ask( array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term' => 'Deportes', 'new_name' => 'Deportes y más' ), 'cámbiale el nombre a Deportes' );
$text  = $asked['card']['text'] ?? '';
check( $asked['card'] && 'digitalisimo-ia/post-terms' === $asked['card']['ability'] && true === $asked['card']['undo'] && false === $asked['card']['ack'], 'M3: renombrar va a la tarjeta, con «puedes deshacerlo» y sin casilla: ' . json_encode( $asked, JSON_UNESCAPED_UNICODE ) );
check( 0 === strpos( $text, 'Voy a cambiarle el nombre a la categoría «Deportes» por «Deportes y más»' ) && false !== strpos( $text, '3 entradas' ) && $plain( $text ), 'M3: la tarjeta lo dice en llano y cuántas entradas tiene: ' . $text );
check( 'Deportes' === $tname( $deportes ) && array() === $GLOBALS['executed'], 'M3: antes de «Sí» no cambia nada' );
$done = $yes( $asked );
check( 'ok' === ( $done['status'] ?? '' ) && 'Deportes y más' === $tname( $deportes ) && 'deportes' === get_term( $deportes )->slug, 'M3: al confirmar cambia el nombre y la dirección se queda igual: ' . json_encode( $done, JSON_UNESCAPED_UNICODE ) );
$rename = $sent()['datos']['change_id'] ?? '';
check( '' !== $rename, 'M3: devuelve con qué deshacerlo' );
// Con la dirección.
$asked = $ask( array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term' => 'Deportes y más', 'new_name' => 'Deportes', 'new_slug' => 'deportes-ciudad' ) );
check( false !== strpos( (string) ( $asked['card']['text'] ?? '' ), 'su dirección en la web pasa a terminar en «deportes-ciudad»' ), 'M3: si se pide, también la dirección: ' . ( $asked['card']['text'] ?? json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $asked );
check( 'Deportes' === $tname( $deportes ) && 'deportes-ciudad' === get_term( $deportes )->slug, 'M3: nombre y dirección nuevos' );
$asked = $ask( array( 'action' => 'undo' ), 'deshazlo' );
check( false !== strpos( (string) ( $asked['card']['text'] ?? '' ), 'como estaba' ) && $plain( $asked['card']['text'] ?? '' ), 'M3: deshacer con su tarjeta en llano: ' . ( $asked['card']['text'] ?? json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $asked );
check( 'Deportes y más' === $tname( $deportes ) && 'deportes' === get_term( $deportes )->slug, 'M3: deshacer regresa el nombre y la dirección de antes' );
$asked = $ask( array( 'action' => 'undo', 'change_id' => $rename ) );
$yes( $asked );
check( 'Deportes' === $tname( $deportes ), 'M3: y el primer cambio de nombre también se deshace' );
// Un nombre o una dirección que ya usa otra.
$asked = $ask( array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term' => 'Deportes', 'new_name' => 'Cultura' ) );
check( ! $asked['card'] && array() === $GLOBALS['executed'] && false !== strpos( (string) $asked['tool']['detail'], 'Ya hay' ) && false !== strpos( (string) $asked['tool']['detail'], 'juntar' ), 'M3: no le pone el nombre de otra categoría y ofrece juntarlas: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term' => 'Deportes', 'new_slug' => 'cultura' ) );
check( ! $asked['card'] && array() === $GLOBALS['executed'], 'M3: ni la dirección de otra: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );

/* ---------------- M4: descripción y categoría de arriba ---------------- */
$asked = $ask( array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term' => 'Deportes', 'description' => 'Futbol, beisbol y más.', 'parent' => '' ) );
$text  = $asked['card']['text'] ?? '';
check( false !== strpos( $text, 'su descripción pasa a «Futbol, beisbol y más.»' ) && false !== strpos( $text, 'deja de estar dentro de «Noticias»' ) && $plain( $text ), 'M4: descripción y «ninguna de arriba», en llano: ' . ( $text ?: json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $asked );
check( 'Futbol, beisbol y más.' === get_term( $deportes )->description && 0 === get_term( $deportes )->parent, 'M4: quedó con la descripción nueva y suelta' );
$asked = $ask( array( 'action' => 'undo' ) );
$yes( $asked );
check( 'Todo el deporte de la ciudad.' === get_term( $deportes )->description && $noticias === get_term( $deportes )->parent, 'M4: deshacer regresa la descripción y la categoría de arriba' );
$asked = $ask( array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term' => 'Noticias', 'parent' => 'Deportes' ) );
check( ! $asked['card'] && array() === $GLOBALS['executed'] && false !== strpos( (string) $asked['tool']['detail'], 'dentro de' ), 'M4: no pone a una categoría dentro de una de las suyas: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'edit_term', 'taxonomy' => 'etiqueta', 'term' => 'Futbol', 'parent' => 'Deportes' ) );
check( ! $asked['card'] && array() === $GLOBALS['executed'] && false !== strpos( (string) $asked['tool']['detail'], 'etiquetas' ), 'M4: una etiqueta no va dentro de otra: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term' => 'Teatro', 'parent' => 'Noticias' ) );
check( false !== strpos( (string) ( $asked['card']['text'] ?? '' ), 'queda dentro de «Noticias»' ), 'M4: mover a otra categoría de arriba: ' . ( $asked['card']['text'] ?? '' ) );

/* ---------------- M5: fusionar, y deshacerlo completo ---------------- */
$before_meta = $GLOBALS['tmeta'][ $deportes ];
$asked = $ask( array( 'action' => 'merge_term', 'taxonomy' => 'categoría', 'term' => 'Deportes', 'into' => 'Deporte Local' ), 'junta Deportes con Deporte Local' );
$text  = $asked['card']['text'] ?? '';
check( 0 === strpos( $text, 'Voy a juntar la categoría «Deportes» con «Deporte Local»' ) && false !== strpos( $text, '3 entradas' ) && false !== strpos( $text, 'se borra' ) && $plain( $text ) && true === ( $asked['card']['undo'] ?? null ), 'M5: la tarjeta dice cuántas entradas pasan y que la de origen se borra: ' . ( $text ?: json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
check( false !== strpos( $text, 'menú' ), 'M5: y que el enlace del menú llevará a la otra: ' . $text );
check( $by( 'Deportes' ) && array() === $GLOBALS['executed'], 'M5: antes de «Sí» no cambia nada' );
$done = $yes( $asked );
$merge = $sent()['datos']['change_id'] ?? '';
check( 'ok' === ( $done['status'] ?? '' ) && ! get_term( $deportes ) && '' !== $merge, 'M5: al confirmar, Deportes ya no existe: ' . json_encode( $done, JSON_UNESCAPED_UNICODE ) );
check( array( 'Deporte Local' ) === $names( $a ) && array( 'Deporte Local' ) === $names( $b ) && array( 'Cultura', 'Deporte Local' ) === $names( $c ), 'M5: todas sus entradas quedaron en Deporte Local, sin repetir: ' . json_encode( array( $names( $a ), $names( $b ), $names( $c ) ), JSON_UNESCAPED_UNICODE ) );
check( (string) $local === get_post_meta( $link_dep, '_menu_item_object_id' ) && get_post( $link_dep ), 'M5: el enlace del menú lleva ahora a Deporte Local' );
// Deshacer: la recrea completa.
$asked = $ask( array( 'action' => 'undo', 'change_id' => $merge ), 'deshaz la fusión' );
$text  = $asked['card']['text'] ?? '';
check( false !== strpos( $text, 'Voy a regresar la categoría «Deportes»' ) && false !== strpos( $text, '3 entradas' ) && $plain( $text ), 'M5: deshacer dice qué regresa: ' . ( $text ?: json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$done = $yes( $asked );
$new  = $by( 'Deportes' );
check( 'ok' === ( $done['status'] ?? '' ) && $new, 'M5: Deportes existe otra vez: ' . json_encode( $done, JSON_UNESCAPED_UNICODE ) );
check( $new && 'deportes' === $new->slug && 'Todo el deporte de la ciudad.' === $new->description && $noticias === $new->parent, 'M5: con su misma dirección, descripción y categoría de arriba: ' . json_encode( $new, JSON_UNESCAPED_UNICODE ) );
$saved = $new ? get_term_meta( $new->term_id ) : array();
check( $before_meta === $saved && array( 'titulo' => 'Deportes en la ciudad', 'indexar' => true ) === get_term_meta( $new->term_id, 'seo', true ), 'M5: con sus datos propios (imagen y lo del buscador) tal cual: ' . json_encode( $saved, JSON_UNESCAPED_UNICODE ) );
check( array( 'Deportes' ) === $names( $a ) && array( 'Deporte Local', 'Deportes' ) === $names( $b ) && array( 'Cultura', 'Deportes' ) === $names( $c ), 'M5: sus entradas regresan y Deporte Local sólo queda en la que ya la tenía: ' . json_encode( array( $names( $a ), $names( $b ), $names( $c ) ), JSON_UNESCAPED_UNICODE ) );
check( $new && (string) $new->term_id === get_post_meta( $link_dep, '_menu_item_object_id' ), 'M5: el enlace del menú vuelve a llevar a Deportes' );
$deportes = $new ? $new->term_id : 0;
$asked = $ask( array( 'action' => 'undo', 'change_id' => $merge ) );
check( ! $asked['card'] && array() === $GLOBALS['executed'], 'M5: una fusión ya deshecha no se deshace otra vez' );
// Lo de adentro sube un nivel y regresa.
$infantil = make_term( 'Infantil', 'category', $deportes );
$asked = $ask( array( 'action' => 'merge_term', 'taxonomy' => 'categoría', 'term' => 'Deportes', 'into' => 'Deporte Local' ) );
check( false !== strpos( (string) ( $asked['card']['text'] ?? '' ), 'Infantil' ) && false !== strpos( (string) ( $asked['card']['text'] ?? '' ), '«Noticias»' ), 'M5: la tarjeta dice a dónde se van las de adentro: ' . ( $asked['card']['text'] ?? '' ) );
$yes( $asked );
check( $noticias === get_term( $infantil )->parent, 'M5: Infantil sube a Noticias' );
$asked = $ask( array( 'action' => 'undo' ) );
$yes( $asked );
$deportes = $by( 'Deportes' ) ? $by( 'Deportes' )->term_id : 0;
check( $deportes && $deportes === get_term( $infantil )->parent, 'M5: al deshacer, Infantil vuelve dentro de Deportes' );

/* ---------------- M6: borrar una categoría, y deshacerlo completo ---------------- */
$asked = $ask( array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term' => 'Cultura' ), 'borra la categoría Cultura' );
$text  = $asked['card']['text'] ?? '';
check( 0 === strpos( $text, 'Voy a borrar la categoría «Cultura»' ) && false !== strpos( $text, '4 entradas' ) && false !== strpos( $text, '«Sin categoría»' ) && $plain( $text ), 'M6: la tarjeta dice cuántas entradas tiene y cuántas quedan en «Sin categoría»: ' . ( $text ?: json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
check( false !== strpos( $text, 'una queda en «Sin categoría»' ) || false !== strpos( $text, '1 queda en «Sin categoría»' ), 'M6: sólo la que no tiene otra categoría queda en «Sin categoría»: ' . $text );
check( false !== strpos( $text, 'menú' ) && false !== strpos( $text, 'Teatro' ) && true === ( $asked['card']['undo'] ?? null ), 'M6: también dice que sale del menú, a dónde va Teatro y que se puede deshacer: ' . $text );
$done = $yes( $asked );
$del  = $sent()['datos']['change_id'] ?? '';
check( 'ok' === ( $done['status'] ?? '' ) && ! get_term( $cultura ), 'M6: Cultura se borró: ' . json_encode( $done, JSON_UNESCAPED_UNICODE ) );
check( array( 'Sin categoría' ) === $names( $d ) && array( 'Deporte Local' ) === $names( $e ) && array( 'Sin categoría' ) === $names( $f ) && array( 'Deportes' ) === $names( $c ), 'M6: como en WordPress, la que sólo tenía Cultura queda en «Sin categoría»: ' . json_encode( array( $names( $d ), $names( $e ), $names( $f ), $names( $c ) ), JSON_UNESCAPED_UNICODE ) );
check( ! get_post( $link_cul ) && 0 === get_term( $teatro )->parent && ! isset( $GLOBALS['tmeta'][ $cultura ] ), 'M6: su enlace del menú y sus datos se fueron y Teatro quedó suelta' );
$asked = $ask( array( 'action' => 'undo', 'change_id' => $del ), 'regrésala' );
check( $asked['card'] && false !== strpos( $asked['card']['text'], 'Voy a regresar la categoría «Cultura»' ) && false !== strpos( $asked['card']['text'], 'menú' ) && $plain( $asked['card']['text'] ), 'M6: deshacer el borrado con su tarjeta: ' . ( $asked['card']['text'] ?? json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$done = $yes( $asked );
$new  = $by( 'Cultura' );
check( 'ok' === ( $done['status'] ?? '' ) && $new && 'cultura' === $new->slug && 'Arte, música y teatro.' === $new->description && 0 === $new->parent && array( 'color' => array( '#aa0000' ) ) === get_term_meta( $new->term_id ), 'M6: Cultura vuelve con su nombre, dirección, descripción y datos propios: ' . json_encode( array( $done, $new ), JSON_UNESCAPED_UNICODE ) );
check( array( 'Cultura' ) === $names( $d ) && array( 'Cultura', 'Deporte Local' ) === $names( $e ) && array( 'Cultura', 'Sin categoría' ) === $names( $f ) && array( 'Cultura', 'Deportes' ) === $names( $c ), 'M6: sus entradas regresan; sale de «Sin categoría» sólo la que no estaba ahí antes: ' . json_encode( array( $names( $d ), $names( $e ), $names( $f ), $names( $c ) ), JSON_UNESCAPED_UNICODE ) );
check( $new && $new->term_id === get_term( $teatro )->parent, 'M6: Teatro vuelve dentro de Cultura' );
$links = array_values( array_filter( menu_items( $menu ), function ( $p ) use ( $new ) { return $new && (string) $new->term_id === get_post_meta( $p->ID, '_menu_item_object_id' ) && 'category' === get_post_meta( $p->ID, '_menu_item_object' ); } ) );
check( 1 === count( $links ) && 'Arte y cultura' === $links[0]->post_title && 3 === (int) $links[0]->menu_order && 'publish' === $links[0]->post_status && array( 'destacado' ) === array_values( (array) get_post_meta( $links[0]->ID, '_menu_item_classes' ) ), 'M6: su enlace vuelve al menú con su texto, su lugar y su estilo: ' . json_encode( $links, JSON_UNESCAPED_UNICODE ) );
check( $links && (string) $links[0]->ID === get_post_meta( $link_tea, '_menu_item_menu_item_parent' ), 'M6: y lo que colgaba de él (Teatro) vuelve a colgar de él' );
check( $links && 'estrella' === get_post_meta( $links[0]->ID, '_menu_item_icono' ) && array( 'columnas' => 3 ) === get_post_meta( $links[0]->ID, '_mega_menu' ), 'M6: con lo que le puso el tema (ícono, mega menú): ' . json_encode( $links ? $GLOBALS['meta'][ $links[0]->ID ] : null, JSON_UNESCAPED_UNICODE ) );
$cultura = $new ? $new->term_id : 0;

/* ---------------- M7: borrar una etiqueta ---------------- */
$asked = $ask( array( 'action' => 'delete_term', 'taxonomy' => 'etiqueta', 'term' => 'futbol' ) );
check( 0 === strpos( (string) ( $asked['card']['text'] ?? '' ), 'Voy a borrar la etiqueta «Futbol»' ) && false !== strpos( (string) ( $asked['card']['text'] ?? '' ), 'una entrada' ), 'M7: borrar una etiqueta: ' . ( $asked['card']['text'] ?? json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $asked );
check( array() === $names( $a, 'post_tag' ) && ! get_term( $futbol ), 'M7: la etiqueta se borró' );
$yes( $ask( array( 'action' => 'undo' ) ) );
check( array( 'Futbol' ) === $names( $a, 'post_tag' ), 'M7: deshacer la regresa a su entrada' );

/* ---------------- M8: permisos ---------------- */
$GLOBALS['user'] = 2;
foreach ( array( array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term' => 'Deportes', 'new_name' => 'Deportes Ya' ), array( 'action' => 'merge_term', 'taxonomy' => 'categoría', 'term' => 'Deportes', 'into' => 'Deporte Local' ), array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term' => 'Deportes' ) ) as $input ) {
	$asked = $ask( $input );
	check( ! $asked['card'] && array() === $GLOBALS['executed'] && 'denied' === ( $asked['tool']['status'] ?? '' ) && 'permiso' === ( $sent()['motivo'] ?? '' ), 'M8: sin administrar categorías no hay tarjeta (' . $input['action'] . '): ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
}
check( $by( 'Deportes' ) && ! $by( 'Deportes Ya' ), 'M8: nada cambió' );
$GLOBALS['user'] = 1;

/* ---------------- M9: nombres que coinciden con varias ---------------- */
$liga1 = make_term( 'Liga', 'category', $deportes, 'liga' );
$liga2 = make_term( 'Liga', 'category', $cultura, 'liga-cultural' );
$post( 'Liga de lectura', array( $liga2 ) );
$asked = $ask( array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term' => 'Liga' ) );
check( ! $asked['card'] && array() === $GLOBALS['executed'] && false !== strpos( (string) $asked['tool']['detail'], 'Deportes' ) && false !== strpos( (string) $asked['tool']['detail'], 'Cultura' ) && false !== strpos( (string) $asked['tool']['detail'], 'cuál' ), 'M9: dos «Liga»: pregunta cuál, con dónde está cada una: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'merge_term', 'taxonomy' => 'categoría', 'term' => 'Teatro', 'into' => 'Liga' ) );
check( ! $asked['card'] && false !== strpos( (string) $asked['tool']['detail'], 'cuál' ), 'M9: también si la de destino es ambigua' );
$asked = $ask( array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term_id' => $liga1 ) );
check( $asked['card'] && false !== strpos( $asked['card']['text'], '«Liga»' ) && $plain( $asked['card']['text'] ), 'M9: con el número que da buscar, la tarjeta (sin el número a la vista): ' . ( $asked['card']['text'] ?? json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$asked = $ask( array( 'action' => 'merge_term', 'term' => 'Nada Parecido', 'into' => 'Cultura' ) );
check( ! $asked['card'] && false !== strpos( (string) $asked['tool']['detail'], 'No encontré' ), 'M9: una que no existe: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'merge_term', 'taxonomy' => 'categoría', 'term' => 'Teatro', 'into' => 'Teatro' ) );
check( ! $asked['card'] && array() === $GLOBALS['executed'], 'M9: no la junta consigo misma' );

/* ---------------- M10: «Sin categoría» ---------------- */
foreach ( array( array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term' => 'Sin categoría' ), array( 'action' => 'merge_term', 'taxonomy' => 'categoría', 'term' => 'Sin categoría', 'into' => 'Noticias' ) ) as $input ) {
	$asked = $ask( $input );
	check( ! $asked['card'] && array() === $GLOBALS['executed'] && false !== strpos( (string) $asked['tool']['detail'], 'cambiar el nombre' ), 'M10: «Sin categoría» no se borra ni se junta, y ofrece cambiarle el nombre (' . $input['action'] . '): ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
}
$asked = $ask( array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term' => 'Sin categoría', 'new_name' => 'General' ) );
check( (bool) $asked['card'], 'M10: sí se le cambia el nombre' );

/* ---------------- M11: deshacer no pisa ---------------- */
$asked = $ask( array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term' => 'Teatro' ) );
$yes( $asked );
$gone = $sent()['datos']['change_id'] ?? '';
make_term( 'Teatro', 'category' ); // Alguien la volvió a crear a mano.
$asked = $ask( array( 'action' => 'undo', 'change_id' => $gone ) );
check( ! $asked['card'] && array() === $GLOBALS['executed'] && false !== strpos( (string) $asked['tool']['detail'], 'Teatro' ), 'M11: si ya hay otra «Teatro», no la regresa encima: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term' => 'Noticias', 'new_name' => 'Noticias del día' ) );
$yes( $asked );
$ren = $sent()['datos']['change_id'] ?? '';
wp_update_term( $noticias, 'category', array( 'name' => 'Lo nuevo' ) ); // Alguien la renombró después.
$asked = $ask( array( 'action' => 'undo', 'change_id' => $ren ) );
check( ! $asked['card'] && array() === $GLOBALS['executed'] && false !== strpos( (string) $asked['tool']['detail'], 'cambió' ), 'M11: si alguien la renombró después, no se deshace: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
wp_update_term( $noticias, 'category', array( 'name' => 'Noticias' ) );

/* ---------------- M12: borrar la de adentro y la de arriba, y deshacer en orden inverso ---------------- */
$padre = make_term( 'Eventos', 'category', 0, 'eventos', 'Lo que pasa.' );
$hija  = make_term( 'Ferias', 'category', $padre, 'ferias', 'Ferias del año.' );
$h1    = $post( 'Feria del libro', array( $hija ) );
$yes( $ask( array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term' => 'Ferias' ) ) );
$c1 = $sent()['datos']['change_id'] ?? '';
$yes( $ask( array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term' => 'Eventos' ) ) );
$c2 = $sent()['datos']['change_id'] ?? '';
$yes( $ask( array( 'action' => 'undo', 'change_id' => $c2 ) ) );
$yes( $ask( array( 'action' => 'undo', 'change_id' => $c1 ) ) );
$p2 = $by( 'Eventos' );
$h2 = $by( 'Ferias' );
check( $p2 && $h2 && $p2->term_id === $h2->parent && 'ferias' === $h2->slug && array( 'Ferias' ) === $names( $h1 ), 'M12: Ferias vuelve dentro de Eventos (aunque Eventos se recreó) y con su entrada: ' . json_encode( array( $p2, $h2, $names( $h1 ) ), JSON_UNESCAPED_UNICODE ) );

/* ---------------- M13: si borrar falla a la mitad de una fusión ---------------- */
$x1 = $post( 'Nota uno', array( $by( 'Eventos' )->term_id ) );
$GLOBALS['fail_delete'] = true;
$asked = $ask( array( 'action' => 'merge_term', 'taxonomy' => 'categoría', 'term' => 'Eventos', 'into' => 'Noticias' ) );
$done  = $yes( $asked );
$GLOBALS['fail_delete'] = false;
check( 'ok' !== ( $done['status'] ?? '' ) && array( 'Eventos' ) === $names( $x1 ) && $by( 'Eventos' ), 'M13: si no se pudo borrar la de origen, las entradas quedan como estaban: ' . json_encode( array( $done, $names( $x1 ) ), JSON_UNESCAPED_UNICODE ) );
check( false !== strpos( (string) ( $done['detail'] ?? '' ), 'No cambié nada' ), 'M13: y lo dice: ' . json_encode( $done, JSON_UNESCAPED_UNICODE ) );

/* ---------------- M14: «deshaz lo último» ---------------- */
$yes( $ask( array( 'action' => 'merge_term', 'taxonomy' => 'categoría', 'term' => 'Eventos', 'into' => 'Noticias' ) ) );
check( ! $by( 'Eventos' ) && array( 'Noticias' ) === $names( $x1 ), 'M14: se juntaron' );
$asked = $ask( array( 'action' => 'undo' ), 'deshaz lo último' );
check( $asked['card'] && false !== strpos( $asked['card']['text'], '«Eventos»' ), 'M14: «deshaz lo último» propone regresar la fusión: ' . ( $asked['card']['text'] ?? json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $asked );
check( $by( 'Eventos' ) && array( 'Eventos' ) === $names( $x1 ), 'M14: y la regresa' );

/* ---------------- M15: juntar duplicados (se llaman igual) y deshacerlo ---------------- */
$cine1 = make_term( 'Cine', 'post_tag', 0, 'cine' );
$cine2 = make_term( 'Cine', 'post_tag', 0, 'cine-2' );
$p15   = $post( 'Estreno de la semana', array( $noticias ), array( $cine2 ) );
$yes( $ask( array( 'action' => 'merge_term', 'taxonomy' => 'etiqueta', 'term_id' => $cine2, 'into_id' => $cine1 ) ) );
check( ! get_term( $cine2 ) && array( 'Cine' ) === $names( $p15, 'post_tag' ) && $cine1 === wp_get_object_terms( $p15, 'post_tag', array( 'fields' => 'ids' ) )[0], 'M15: los duplicados quedaron en uno' );
$asked = $ask( array( 'action' => 'undo' ) );
check( $asked['card'] && 'ok' === ( $yes( $asked )['status'] ?? '' ), 'M15: deshacer la fusión de dos que se llamaban igual sí se puede: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$back = wp_get_object_terms( $p15, 'post_tag' );
check( 1 === count( $back ) && 'cine-2' === $back[0]->slug, 'M15: la entrada vuelve a la suya (la de dirección «cine-2»), sin la otra: ' . json_encode( $back, JSON_UNESCAPED_UNICODE ) );

/* ---------------- M16: barras invertidas y «&» no se pierden ---------------- */
$acdc = make_term( 'AC\\DC', 'category', 0, 'acdc', 'Ruta C:\\temp\\nuevo' );
$yes( $ask( array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term_id' => $acdc, 'new_name' => 'Uno\\Dos' ) ) );
check( 'Uno\\Dos' === $tname( $acdc ), 'M16: el nombre nuevo conserva su barra: ' . $tname( $acdc ) );
$yes( $ask( array( 'action' => 'undo' ) ) );
check( 'AC\\DC' === $tname( $acdc ), 'M16: deshacer regresa el nombre con su barra: ' . $tname( $acdc ) );
$yes( $ask( array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term_id' => $acdc ) ) );
$yes( $ask( array( 'action' => 'undo' ) ) );
$re = $by( 'AC\\DC' );
check( $re && 'Ruta C:\\temp\\nuevo' === $re->description, 'M16: recreada con sus barras en el nombre y la descripción: ' . json_encode( $re, JSON_UNESCAPED_UNICODE ) );
$hogar = make_term( 'Hogar &amp; Jardín', 'category', 0, 'hogar-jardin' ); // Como lo guarda WordPress.
$yes( $ask( array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term_id' => $hogar, 'description' => 'Plantas & muebles' ) ) );
$asked = $ask( array( 'action' => 'undo' ) );
check( (bool) $asked['card'], 'M16: con «&» en el nombre, deshacer no dice que alguien lo cambió: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );

/* ---------------- M17: deshacer en cadena no deja una entrada sin categoría ---------------- */
$museos = make_term( 'Museos', 'category' );
$p17    = $post( 'Noche de museos', array( $museos ) );
$GLOBALS['script'] = array();
$yes( $ask( array( 'action' => 'update', 'post' => 'Noche de museos', 'terms' => array( array( 'taxonomy' => 'categoría', 'mode' => 'replace', 'names' => array( 'Noticias' ) ) ) ) ) );
$upd = $sent()['datos']['change_id'] ?? '';
$yes( $ask( array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term' => 'Museos' ) ) );
$asked = $ask( array( 'action' => 'undo', 'change_id' => $upd ) );
check( ! $asked['card'] && array( 'Noticias' ) === $names( $p17 ) && false !== strpos( (string) $asked['tool']['detail'], 'ya no existe' ), 'M17: si la categoría de antes se borró, no deshace (no la deja sin categoría): ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$yes( $ask( array( 'action' => 'undo' ) ) ); // Regresa Museos (con otro número).
$yes( $ask( array( 'action' => 'undo', 'change_id' => $upd ) ) );
check( array( 'Museos' ) === $names( $p17 ), 'M17: con Museos de regreso, deshacer el cambio de la entrada la deja en Museos: ' . json_encode( $names( $p17 ), JSON_UNESCAPED_UNICODE ) );

/* ---------------- M18: si la petición se corta a la mitad, deshacer recupera todo ---------------- */
$expo = make_term( 'Exposiciones', 'category', 0, 'exposiciones', 'Arte en la ciudad.' );
$e1 = $post( 'Expo uno', array( $expo ) );
$e2 = $post( 'Expo dos', array( $expo ) );
$e3 = $post( 'Expo tres', array( $expo, $noticias ) );
$e4 = $post( 'Expo cuatro', array( $expo ) );
$GLOBALS['die_after'] = 2;
$done = $yes( $ask( array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term' => 'Exposiciones' ) ) );
unset( $GLOBALS['die_after'] );
check( 'ok' !== ( $done['status'] ?? '' ) && get_term( $expo ), 'M18: el borrado se cortó a la mitad: ' . json_encode( $done, JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term' => 'Exposiciones' ), 'bórrala otra vez' );
check( ! $asked['card'] && array() === $GLOBALS['executed'] && false !== strpos( (string) $asked['tool']['detail'], 'se cortó a la mitad' ), 'M18: repetirlo antes de deshacer el que se cortó no se permite (partiría el registro): ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'undo' ), 'deshaz eso' );
$done  = $yes( $asked );
check( 'ok' === ( $done['status'] ?? '' ) && get_term( $expo ) && 1 === count( array_filter( $GLOBALS['terms'], function ( $t ) { return 'Exposiciones' === $t->name; } ) ), 'M18: deshacer usa la que quedó (no crea otra): ' . json_encode( array( $asked['tool'], $done ), JSON_UNESCAPED_UNICODE ) );
check( array( 'Exposiciones' ) === $names( $e1 ) && array( 'Exposiciones' ) === $names( $e2 ) && array( 'Exposiciones', 'Noticias' ) === $names( $e3 ) && array( 'Exposiciones' ) === $names( $e4 ), 'M18: y todas sus entradas quedan como antes, sin «Sin categoría»: ' . json_encode( array( $names( $e1 ), $names( $e2 ), $names( $e3 ), $names( $e4 ) ), JSON_UNESCAPED_UNICODE ) );
// Un deshacer que se corta también se puede repetir.
$yes( $ask( array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term' => 'Exposiciones' ) ) );
$gone = $sent()['datos']['change_id'] ?? '';
$GLOBALS['fail_set'] = array( $e2 );
$done = $yes( $ask( array( 'action' => 'undo', 'change_id' => $gone ) ) );
$GLOBALS['fail_set'] = array();
$asked = $ask( array( 'action' => 'undo', 'change_id' => $gone ) );
check( (bool) $asked['card'], 'M18: tras un deshacer a medias, se puede volver a intentar: ' . json_encode( array( $done, $asked['tool'] ), JSON_UNESCAPED_UNICODE ) );
$yes( $asked );
check( 1 === count( array_filter( $GLOBALS['terms'], function ( $t ) { return 'Exposiciones' === $t->name; } ) ) && array( 'Exposiciones' ) === $names( $e2 ) && array( 'Exposiciones' ) === $names( $e1 ), 'M18: y termina sin duplicarla: ' . json_encode( array( $names( $e1 ), $names( $e2 ) ), JSON_UNESCAPED_UNICODE ) );

/* ---------------- M19: un deshacer que se corta al recrear el menú no duplica el enlace ---------------- */
$talleres = make_term( 'Talleres', 'category', 0, 'talleres' );
$t1       = $post( 'Taller de pintura', array( $talleres ) );
$link_t   = menu_link( $menu, $talleres, 'category', 'Talleres', 6 );
$yes( $ask( array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term' => 'Talleres' ) ) );
$gone = $sent()['datos']['change_id'] ?? '';
$GLOBALS['fail_set'] = array( $t1 ); // El primer intento no termina.
$yes( $ask( array( 'action' => 'undo', 'change_id' => $gone ) ) );
$GLOBALS['fail_set'] = array();
$yes( $ask( array( 'action' => 'undo', 'change_id' => $gone ) ) );
$new   = $by( 'Talleres' );
$links = array_filter( menu_items( $menu ), function ( $p ) use ( $new ) { return $new && (string) $new->term_id === get_post_meta( $p->ID, '_menu_item_object_id' ); } );
check( 1 === count( $links ) && array( 'Talleres' ) === $names( $t1 ), 'M19: al repetir el deshacer queda un solo enlace en el menú y la entrada de regreso: ' . count( $links ) );

/* ---------------- M20: «ya está así» no es una falla ---------------- */
$gastro = make_term( 'Gastronomía', 'category', 0, 'gastronomia' );
$p20    = $post( 'Ruta de tacos', array( $gastro ) );
$log20  = count( Digitalisimo_AI_Post_Terms::entries() );
$asked  = $ask( array( 'action' => 'update', 'post' => 'Ruta de tacos', 'terms' => array( array( 'taxonomy' => 'categoría', 'mode' => 'add', 'names' => array( 'Gastronomía' ) ) ) ), 'ponle la categoría Gastronomía' );
$got    = $sent();
check( ! $asked['card'] && 'ok' === ( $asked['tool']['status'] ?? '' ) && 'ok' === ( $got['estado'] ?? '' ) && true === ( $got['datos']['sin_cambios'] ?? null ) && false !== strpos( (string) ( $got['datos']['mensaje'] ?? '' ), 'ya está así' ) && ! isset( $got['motivo'] ), 'M20: pedir lo que la entrada ya tiene responde bien, «sin cambios», sin tarjeta ni falla: ' . json_encode( array( $asked['tool'], $got ), JSON_UNESCAPED_UNICODE ) );
check( array( 'Gastronomía' ) === $names( $p20 ) && $log20 === count( Digitalisimo_AI_Post_Terms::entries() ), 'M20: y no cambia nada (ni queda un cambio que deshacer)' );
$asked = $ask( array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term' => 'Gastronomía', 'new_name' => 'Gastronomía' ), 'renómbrala Gastronomía' );
$got   = $sent();
check( ! $asked['card'] && 'ok' === ( $asked['tool']['status'] ?? '' ) && true === ( $got['datos']['sin_cambios'] ?? null ), 'M20: renombrarla con el mismo nombre, igual: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$direct = wp_get_ability( 'digitalisimo-ia/post-terms' )->execute( array( 'action' => 'update', 'post_id' => $p20, 'terms' => array( array( 'taxonomy' => 'categoría', 'mode' => 'add', 'names' => array( 'Gastronomía' ) ) ) ) );
check( is_array( $direct ) && true === ( $direct['sin_cambios'] ?? null ), 'M20: por el MCP, también una respuesta «sin cambios» (no un error)' );
check( is_wp_error( Digitalisimo_AI_Post_Terms::permission( array( 'action' => 'update', 'post_id' => $p20 ) ) ), 'M20: sin decir qué cambiar sigue siendo un error' );

/* ---------------- M21: el nombre escrito sin espacio, con guion o casi igual (2026-12-22) ---------------- */
// Conversación real: una categoría de dos palabras escrita pegada falló tres veces («No encontré ninguna…») y el
// Asistente sacó el dato de otra fuente sin decirlo. Vale para cualquier clasificación de cualquier sitio.
$PT    = 'Digitalisimo_AI_Post_Terms';
$exec  = function ( array $in ) { return wp_get_ability( 'digitalisimo-ia/post-terms' )->execute( $in ); };
$GLOBALS['user'] = 1;
$fa    = make_term( 'Fútbol Americano', 'category' );
$lv    = make_term( 'Liga de Verano', 'category' );
$p21   = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Crónica del domingo', 'post_author' => 1, 'post_date' => '2026-12-20 10:00:00' ) );
wp_set_object_terms( $p21, array( $fa ), 'category' );
check( method_exists( $PT, 'squash' ) && $PT::squash( 'Fútbol Americano' ) === $PT::squash( 'futbol-americano' ) && $PT::squash( 'futbolamericano' ) === $PT::squash( ' FUTBOL  americano ' ), 'M21: sin espacios, guiones, acentos ni mayúsculas, es el mismo nombre' );
foreach ( array( 'futbolamericano', 'Futbol-Americano', 'FUTBOL_AMERICANO', 'fútbol  americano' ) as $typed ) {
	$r = $exec( array( 'action' => 'search', 'term' => $typed ) );
	check( is_array( $r ) && $fa === (int) ( $r['terminos'][0]['term_id'] ?? 0 ), 'M21: buscar «' . $typed . '» encuentra la categoría: ' . json_encode( $r['terminos'] ?? $r, JSON_UNESCAPED_UNICODE ) );
	check( $fa === (int) ( $r['entradas_del_termino']['term_id'] ?? 0 ) && $p21 === (int) ( $r['entradas_del_termino']['entradas'][0]['post_id'] ?? 0 ) && ! isset( $r['nota_entradas'] ), 'M21: y trae sus entradas, sin fallar: ' . json_encode( $r['nota_entradas'] ?? ( $r['entradas_del_termino'] ?? null ), JSON_UNESCAPED_UNICODE ) );
}
// Sólo parecido (una letra de menos): no se elige sola; salen los nombres parecidos y la nota para no usar otra fuente.
$r = $exec( array( 'action' => 'search', 'term' => 'Futbol Amerciano' ) );
check( is_array( $r ) && $fa === (int) ( $r['terminos'][0]['term_id'] ?? 0 ) && 'se parece' === ( $r['terminos'][0]['parecido'] ?? '' ), 'M21: un nombre casi igual devuelve los parecidos, marcados: ' . json_encode( $r['terminos'] ?? $r, JSON_UNESCAPED_UNICODE ) );
check( false !== strpos( (string) ( $r['nota_terminos'] ?? '' ), 'se parecen' ) && false !== strpos( (string) ( $r['nota_terminos'] ?? '' ), 'sin avisar' ), 'M21: con la nota de usar ese nombre o decirlo: ' . ( $r['nota_terminos'] ?? '' ) );
check( false !== strpos( (string) ( $r['nota_entradas'] ?? '' ), '«Fútbol Americano»' ), 'M21: y el aviso de sus entradas nombra la parecida: ' . ( $r['nota_entradas'] ?? '' ) );
$r = $exec( array( 'action' => 'search', 'term' => 'Ajedrez' ) );
check( is_array( $r ) && array() === ( $r['terminos'] ?? null ) && ! isset( $r['nota_terminos'] ), 'M21: lo que no se parece a nada sigue sin resultados: ' . json_encode( $r['terminos'] ?? $r, JSON_UNESCAPED_UNICODE ) );
// Al ponerle la categoría a una entrada con el nombre pegado, usa la que ya existe en vez de crear otra casi igual.
$p22  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Previa del sábado', 'post_author' => 1, 'post_date' => '2026-12-21 10:00:00' ) );
$plan = $PT::plan( array( 'action' => 'update', 'post_id' => $p22, 'terms' => array( array( 'taxonomy' => 'categoría', 'mode' => 'add', 'names' => array( 'futbolamericano' ) ) ) ) );
$tp   = is_array( $plan ) ? ( array_values( $plan['taxes'] ?? array() )[0] ?? array() ) : array();
check( is_array( $plan ) && in_array( $fa, (array) ( $tp['after'] ?? array() ), true ) && array() === ( $tp['create'] ?? null ), 'M21: asignar «futbolamericano» usa «Fútbol Americano» y no crea otra: ' . ( is_wp_error( $plan ) ? $plan->get_error_message() : json_encode( array( 'after' => $tp['after'] ?? null, 'create' => $tp['create'] ?? null ) ) ) );
// Renombrar sigue estricto: «Liga de Verano» puede pasar a «Liga-de-verano» (es ella misma) y un nombre libre no choca.
$rn = $PT::term_plan( array( 'action' => 'edit_term', 'term' => 'Liga de Verano', 'new_name' => 'Liga Verano' ) );
check( is_array( $rn ) && ! isset( $rn['nothing'] ), 'M21: un nombre nuevo parecido a otro no se bloquea al renombrar: ' . ( is_wp_error( $rn ) ? $rn->get_error_message() : 'ok' ) );

/* ---------------- M22: crear una categoría o etiqueta sin ponerla en nada ---------------- */
$GLOBALS['user'] = 1;
$guias  = make_term( 'Guías de compra', 'category' );
$before = count( $GLOBALS['terms'] );
$made   = count( $GLOBALS['inserted_terms'] ?? array() );
$asked  = $ask( array( 'action' => 'create_term', 'taxonomy' => 'categoría', 'term' => 'Lavadoras', 'parent' => 'Guías de compra', 'description' => 'Cómo elegir una lavadora.' ) );
$card   = $asked['card'];
check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'M22: crear una categoría va a la tarjeta, sin casilla y con deshacer: ' . json_encode( $card ?: $asked['tool'], JSON_UNESCAPED_UNICODE ) );
check( $card && 'Voy a crear la categoría «Lavadoras», dentro de «Guías de compra»: su descripción es «Cómo elegir una lavadora.». Queda vacía: no se la pongo a ningún contenido.' === $card['text'] && $plain( $card['text'] ), 'M22: la tarjeta en llano: ' . ( $card['text'] ?? '' ) );
check( $before === count( $GLOBALS['terms'] ), 'M22: antes de «Sí» no se crea nada' );
$yes( $asked );
$lav = $by( 'Lavadoras' );
$cid = $sent()['datos']['change_id'] ?? '';
check( $lav && $guias === (int) $lav->parent && 'Cómo elegir una lavadora.' === $lav->description && 'lavadoras' === $lav->slug && 0 === $lav->count && array() === get_objects_in_term( $lav->term_id, 'category' ) && $made + 1 === count( $GLOBALS['inserted_terms'] ) && (int) $lav->term_id === ( $sent()['datos']['term_id'] ?? 0 ), 'M22: queda creada dentro de la otra, con su descripción, y sin ponerla en ninguna entrada: ' . json_encode( $sent(), JSON_UNESCAPED_UNICODE ) );
// La misma en el mismo lugar ya existe: sin tarjeta y sin cambio. En otro lugar es otra distinta, y la tarjeta lo dice.
$asked = $ask( array( 'action' => 'create_term', 'taxonomy' => 'categoría', 'term' => 'lavadoras', 'parent' => 'Guías de compra' ) );
check( ! $asked['card'] && true === ( $sent()['datos']['sin_cambios'] ?? null ) && $made + 1 === count( $GLOBALS['inserted_terms'] ), 'M22: la que ya existe ahí no se crea otra vez (sin tarjeta, sin cambio): ' . json_encode( $sent(), JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'create_term', 'taxonomy' => 'categoría', 'term' => 'Lavadoras', 'new_slug' => 'Lavadoras de Oferta' ) );
check( $asked['card'] && false !== strpos( $asked['card']['text'], 'su dirección en la web termina en «lavadoras-de-oferta»' ) && false !== strpos( $asked['card']['text'], 'Ya hay otra con ese nombre' ) && false === strpos( $asked['card']['text'], 'dentro de' ), 'M22: con la dirección que pidió, y avisa que hay otra con ese nombre en otro lugar: ' . ( $asked['card']['text'] ?? json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $asked );
$twin = null;
foreach ( $GLOBALS['terms'] as $t ) if ( 'lavadoras-de-oferta' === $t->slug ) $twin = $t;
check( $twin && 0 === (int) $twin->parent && 'Lavadoras' === $twin->name, 'M22: y queda con esa dirección, suelta' );
$yes( $ask( array( 'action' => 'undo' ) ) );
check( ! isset( $GLOBALS['terms'][ $twin->term_id ] ) && $by( 'Lavadoras' ), 'M22: deshacer borra sólo la que creó ese cambio' );
// Lo que no vale se rechaza antes de la tarjeta, diciendo lo que sí.
$count = count( $GLOBALS['terms'] );
foreach ( array(
	'sin decir qué es'                        => array( array( 'action' => 'create_term', 'term' => 'Secadoras' ), 'categoría' ),
	'sin nombre'                              => array( array( 'action' => 'create_term', 'taxonomy' => 'categoría' ), 'Falta el nombre' ),
	'una etiqueta dentro de otra'             => array( array( 'action' => 'create_term', 'taxonomy' => 'etiqueta', 'term' => 'Ahorro', 'parent' => 'Guías de compra' ), 'no van dentro' ),
	'dentro de una que no existe'             => array( array( 'action' => 'create_term', 'taxonomy' => 'categoría', 'term' => 'Secadoras', 'parent' => 'Línea blanca total' ), 'No encontré' ),
	'con una dirección que ya usa otra'       => array( array( 'action' => 'create_term', 'taxonomy' => 'categoría', 'term' => 'Secadoras', 'new_slug' => 'lavadoras' ), 'ya la usa' ),
	'pidiendo de paso ponerla en una entrada' => array( array( 'action' => 'create_term', 'taxonomy' => 'categoría', 'term' => 'Secadoras', 'post' => 'Una entrada' ), 'update' ),
	'con un dato de otra acción'              => array( array( 'action' => 'create_term', 'taxonomy' => 'categoría', 'term' => 'Secadoras', 'into' => 'Lavadoras' ), 'valen' ),
) as $what => $case ) {
	$asked = $ask( $case[0] );
	check( ! $asked['card'] && $count === count( $GLOBALS['terms'] ) && false !== strpos( (string) ( $asked['tool']['detail'] ?? '' ), $case[1] ), 'M22: crear ' . $what . ' no hace nada y dice por qué: ' . json_encode( $asked['tool']['detail'] ?? $asked['tool'], JSON_UNESCAPED_UNICODE ) );
}
$GLOBALS['user'] = 2;
$asked = $ask( array( 'action' => 'create_term', 'taxonomy' => 'categoría', 'term' => 'Secadoras' ) );
check( ! $asked['card'] && $count === count( $GLOBALS['terms'] ) && 'denied' === ( $asked['tool']['status'] ?? '' ), 'M22: quien no administra las categorías no puede crearlas: ni tarjeta ni cambio: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$GLOBALS['user'] = 1;
// Deshacer: si ya se usó o alguien la cambió, no se borra.
$pid = $post( 'Qué lavadora comprar', array() );
wp_set_object_terms( $pid, array( (int) $lav->term_id ), 'category', true );
$asked = $ask( array( 'action' => 'undo', 'change_id' => $cid ) );
check( ! $asked['card'] && $by( 'Lavadoras' ) && false !== strpos( (string) $asked['tool']['detail'], 'una entrada' ), 'M22: si ya se puso en una entrada, deshacer no la borra: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
wp_remove_object_terms( $pid, array( (int) $lav->term_id ), 'category' );
$GLOBALS['terms'][ $lav->term_id ]->description = 'Otra descripción, puesta a mano.';
$asked = $ask( array( 'action' => 'undo', 'change_id' => $cid ) );
check( ! $asked['card'] && $by( 'Lavadoras' ) && false !== strpos( (string) $asked['tool']['detail'], 'la descripción' ), 'M22: si alguien la cambió, tampoco: ' . json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$GLOBALS['terms'][ $lav->term_id ]->description = 'Cómo elegir una lavadora.';
$asked = $ask( array( 'action' => 'undo', 'change_id' => $cid ) );
check( $asked['card'] && 'Voy a borrar la categoría «Lavadoras», que creé en ese cambio. Nadie la ha usado ni cambiado desde entonces.' === $asked['card']['text'], 'M22: la tarjeta de deshacer: ' . ( $asked['card']['text'] ?? json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $asked );
check( ! $by( 'Lavadoras' ) && $by( 'Guías de compra' ), 'M22: deshacer la borra (la de arriba sigue)' );
$plan = $PT::term_plan( array( 'action' => 'create_term', 'taxonomy' => 'categoría', 'term' => 'Secadoras', 'parent' => 'ninguna' ) );
check( is_array( $plan ) && 0 === ( $plan['new']['parent'] ?? -1 ), 'M22: «ninguna» de arriba es crearla suelta: ' . ( is_wp_error( $plan ) ? $plan->get_error_message() : 'ok' ) );
// Por el MCP: una sola llamada (se puede deshacer), con el permiso completo.
$r = $exec( array( 'action' => 'create_term', 'taxonomy' => 'etiqueta', 'term' => 'Bajo consumo' ) );
check( is_array( $r ) && true === ( $r['ok'] ?? null ) && $by( 'Bajo consumo', 'post_tag' ) && ! empty( $r['change_id'] ), 'M22: por el MCP crea la etiqueta en una llamada y da con qué deshacerla: ' . json_encode( is_wp_error( $r ) ? $r->get_error_message() : $r, JSON_UNESCAPED_UNICODE ) );

/* ---------------- M23: una clasificación propia con pantalla en el escritorio, aunque no sea pública ---------------- */
$GLOBALS['taxonomies']['zona_reparto'] = (object) array( 'name' => 'zona_reparto', 'public' => false, 'show_ui' => true, 'hierarchical' => true, 'object_type' => array( 'post' ), 'labels' => (object) array( 'name' => 'Zonas de reparto', 'singular_name' => 'Zona de reparto' ), 'cap' => $cap( 'edit_posts', 'manage_categories' ) );
$GLOBALS['taxonomies']['formato_interno'] = (object) array( 'name' => 'formato_interno', 'public' => true, 'show_ui' => false, 'hierarchical' => false, 'object_type' => array( 'post' ), 'labels' => (object) array( 'name' => 'Formatos', 'singular_name' => 'Formato' ), 'cap' => $cap( 'edit_posts', 'manage_categories' ) );
$asked = $ask( array( 'action' => 'create_term', 'taxonomy' => 'zona de reparto', 'term' => 'Centro' ) );
check( $asked['card'] && 0 === strpos( $asked['card']['text'], 'Voy a crear «Centro» (zona de reparto).' ), 'M23: se puede crear en una clasificación propia que no es pública: ' . ( $asked['card']['text'] ?? json_encode( $asked['tool'], JSON_UNESCAPED_UNICODE ) ) );
$yes( $asked );
$centro = $by( 'Centro', 'zona_reparto' );
check( (bool) $centro, 'M23: y queda creada' );
$asked = $ask( array( 'action' => 'update', 'post_id' => $pid, 'terms' => array( array( 'taxonomy' => 'Zonas de reparto', 'names' => array( 'Centro' ) ) ) ) );
check( (bool) $asked['card'], 'M23: y ponérsela a una entrada: ' . json_encode( $asked['card']['text'] ?? $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$yes( $asked );
check( $centro && in_array( (int) $centro->term_id, array_map( 'intval', $GLOBALS['rel'][ $pid ]['zona_reparto'] ?? array() ), true ), 'M23: queda puesta' );
$ask( array( 'action' => 'search', 'post_id' => $pid ) );
$row = $sent()['datos']['entradas'][0]['clasificaciones'] ?? array();
check( array( 'Centro' ) === ( $row['zona de reparto'] ?? null ) && ! isset( $row['formato'] ), 'M23: buscar la entrada la muestra; la interna sin pantalla, no: ' . json_encode( $row, JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'edit_term', 'taxonomy' => 'zona de reparto', 'term' => 'Centro', 'new_name' => 'Centro histórico' ) );
check( (bool) $asked['card'], 'M23: y renombrarla: ' . json_encode( $asked['card']['text'] ?? $asked['tool'], JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'create_term', 'taxonomy' => 'formato', 'term' => 'Galería' ) );
check( ! $asked['card'] && ! $by( 'Galería', 'formato_interno' ), 'M23: una clasificación interna sin pantalla sigue fuera: ' . json_encode( $asked['tool']['detail'] ?? $asked['tool'], JSON_UNESCAPED_UNICODE ) );

/* ---------------- M24: lo que una acción no usa se rechaza diciendo lo que vale ---------------- */
foreach ( array(
	'renombrar con un dato de juntar' => array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term' => 'Guías de compra', 'new_name' => 'Guías', 'into' => 'Centro' ),
	'poner categoría con un nombre nuevo' => array( 'action' => 'update', 'post_id' => $pid, 'terms' => array( array( 'taxonomy' => 'categoría', 'names' => array( 'Guías de compra' ) ) ), 'new_name' => 'Guías' ),
	'borrar con una descripción' => array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term' => 'Guías de compra', 'description' => 'x' ),
	'deshacer con otro dato' => array( 'action' => 'undo', 'term' => 'Guías de compra' ),
) as $what => $in ) {
	$asked = $ask( $in );
	check( ! $asked['card'] && $by( 'Guías de compra' ) && false !== strpos( (string) ( $asked['tool']['detail'] ?? '' ), 'valen' ), 'M24: ' . $what . ' no hace nada y dice qué vale: ' . json_encode( $asked['tool']['detail'] ?? $asked['tool'], JSON_UNESCAPED_UNICODE ) );
}

/* ================= Revisión del 2026-12-28 ================= */
$X   = 'Digitalisimo_AI_Post_Terms';
$say = function ( $r ) { return is_wp_error( $r ) ? $r->get_error_code() . ': ' . $r->get_error_message() : json_encode( $r, JSON_UNESCAPED_UNICODE ); };
$see = function () { return serialize( array( $GLOBALS['terms'], $GLOBALS['rel'], $GLOBALS['tmeta'] ?? null ) ); };
$uno = make_term( 'Consejos', 'category' );
$dos = make_term( 'Recomendaciones', 'category' );
$GLOBALS['rel'][ $pid ]['category'] = array( $uno );

/* ---------------- M25: el sello y el candado, en todas las acciones (create_term se comprueba sola: si alguien la creó antes, no hace nada) ---------------- */
foreach ( array(
	'update'      => array( array( 'action' => 'update', 'post_id' => $pid, 'terms' => array( array( 'taxonomy' => 'categoría', 'names' => array( 'Recomendaciones' ) ) ) ), function () use ( $pid ) { $GLOBALS['posts'][ $pid ]->post_title .= ' (nueva)'; } ),
	'edit_term'   => array( array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term_id' => $uno, 'new_name' => 'Tips' ), function () use ( $uno ) { $GLOBALS['terms'][ $uno ]->description = 'Lo que alguien escribió'; } ),
	'merge_term'  => array( array( 'action' => 'merge_term', 'taxonomy' => 'categoría', 'term_id' => $uno, 'into_id' => $dos ), function () use ( $dos ) { $GLOBALS['terms'][ $dos ]->name = 'Otra cosa'; } ),
	'delete_term' => array( array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term_id' => $uno ), function () use ( $uno ) { $GLOBALS['terms'][ $uno ]->name = 'Consejos del taller'; } ),
) as $what => $case ) {
	$asked = $ask( $case[0] );
	$case[1]();
	$was = $see();
	$yes( $asked );
	check( $asked['card'] && $was === $see() && false !== strpos( json_encode( $sent(), JSON_UNESCAPED_UNICODE ), 'la tarjeta' ), 'M25: ' . $what . ': si algo cambió después de la tarjeta, no se hace: ' . json_encode( $sent(), JSON_UNESCAPED_UNICODE ) );
}
$GLOBALS['terms'][ $dos ]->name = 'Recomendaciones';
$held = Digitalisimo_AI_Assistant_Guard::lock( 'obj_' . substr( md5( 'tax|category' ), 0, 16 ) );
$was  = $see();
$r    = $X::execute( array( 'action' => 'delete_term', 'taxonomy' => 'categoría', 'term_id' => $uno ) );
Digitalisimo_AI_Assistant_Guard::unlock( $held );
check( is_wp_error( $r ) && 'digitalisimo_ia_post_terms_busy' === $r->get_error_code() && Digitalisimo_AI_Assistant_Tools::not_applied( $r ) && $was === $see(), 'M25: dos cambios a la vez no se pisan: ' . $say( $r ) );

/* ---------------- M26: un deshacer a medias no cuenta como deshecho ---------------- */
$GLOBALS['posts'][ $pid ]->post_author = 1;
$did = $X::execute( array( 'action' => 'update', 'post_id' => $pid, 'terms' => array( array( 'taxonomy' => 'categoría', 'mode' => 'replace', 'names' => array( 'Tornillería' ) ), array( 'taxonomy' => 'etiqueta', 'names' => array( 'Rebajas de enero' ) ) ) ) );
$key = is_array( $did ) ? $did['change_id'] : '';
$tag = $by( 'Rebajas de enero', 'post_tag' );
$GLOBALS['fail_set'] = array( $pid );
$r   = $X::execute( array( 'action' => 'undo', 'change_id' => $key ) );
$GLOBALS['fail_set'] = array();
check( $tag && is_wp_error( $r ) && 'digitalisimo_ia_post_terms_undo_partial' === $r->get_error_code() && empty( $X::get( $key )['undone'] ), 'M26: a medias, se dice y no se marca: ' . $say( $did ) . $say( $r ) );
$GLOBALS['rel'][ $pid ]['category'] = array( $uno ); // La mitad ya había regresado.
$r = $X::execute( array( 'action' => 'undo', 'change_id' => $key ) );
check( is_array( $r ) && array( $uno ) === array_values( $GLOBALS['rel'][ $pid ]['category'] ) && ! empty( $X::get( $key )['undone'] ), 'M26: pedido otra vez, termina aunque una parte ya estuviera: ' . $say( $r ) );

/* ---------------- M27: lo que se ve tapado no se guarda, y el código pide casilla (revisión del 2026-12-29) ---------------- */
$was   = $see();
$asked = $ask( array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term_id' => $uno, 'description' => 'Entrada de socios. Contraseña: [clave oculta]' ) );
check( ! $asked['card'] && $was === $see() && false !== strpos( json_encode( $sent(), JSON_UNESCAPED_UNICODE ), 'la clave de verdad se pierde' ), 'M27: una descripción con la clave tapada no llega ni a tarjeta: ' . json_encode( $sent(), JSON_UNESCAPED_UNICODE ) );
$asked = $ask( array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term_id' => $uno, 'description' => 'Socios <img src=x onerror=a()>' ) );
check( ! $asked['card'] || ! empty( $asked['card']['ack'] ), 'M27: una descripción con código pide casilla: ' . json_encode( $asked['card'], JSON_UNESCAPED_UNICODE ) );

echo "OK ia-assistant-terminos: {$checks} comprobaciones\n";
