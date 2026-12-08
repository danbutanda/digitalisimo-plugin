<?php
/**
 * Clúster por MCP (pedido del 2026-12-02 desde la conversación de Metricool): en digitalisimo.mx las migas ponían la
 * página nacional por encima del pilar de Torreón y por MCP no se podía corregir, porque `update-post-seo` no exponía
 * `digitalisimo_seo_pillar` ni `_related_pillar`. Sin WordPress, con las abilities reales y las migas reales:
 *   C1  update-post-seo acepta pillar (booleano) y related_pillar (id; 0 lo quita); get-clusters existe, es de lectura
 *       y está en el servidor MCP del sitio;
 *   C2  marcar y desmarcar pilar (desmarcar borra la meta), idempotente;
 *   C3  asignar y quitar el pilar relacionado; las migas y su BreadcrumbList reflejan el pilar nuevo;
 *   C4  validaciones sin escribir nada: no existe, no es contenido con SEO, en la papelera, no publicado, no es pilar,
 *       él mismo, ciclos (directo y largo), y desmarcar un pilar que aún tiene secundarios;
 *   C5  un pilar puede colgar de otro pilar (el pilar general de la ciudad), como pide el mapa de Torreón;
 *   C6  revert-post-seo lo deja exacto: meta ausente vuelve a ausente, vacía vuelve a vacía, 'on' vuelve a 'on';
 *   C7  tras escribir o deshacer se vacía la caché de página del contenido, sus secundarios y los pilares de antes y de
 *       ahora;
 *   C8  get-post-seo devuelve pillar, related_pillar (con título y URL), secundarios, problema y migas; get-clusters
 *       lista pilares por páginas con sus secundarios y los problemas del sitio;
 *   C9  permisos (editar ese contenido; get-clusters, administrar el sitio) y registro por parte «cluster» sólo con ids;
 *   C10 (revisión del 2026-12-02) ninguna consulta sin tope; el recuento de secundarios con found_posts; get-clusters
 *       precarga contenidos y metas antes de recorrerlos; la caché sólo del contenido y de los pilares de antes y de
 *       ahora (nunca de todos sus secundarios ni de todo el sitio);
 *   C11 los mensajes de error sólo nombran el título de un contenido que el usuario puede leer.
 * Falla con el código de main dba9df5b (SEO 1.0.274). Uso: php tests/seo-cluster-pillar.php
 */
define( 'ABSPATH', __DIR__ );
$GLOBALS['opt'] = array(); $GLOBALS['meta'] = array(); $GLOBALS['posts'] = array(); $GLOBALS['caps'] = null; $GLOBALS['purged'] = array(); $GLOBALS['actions'] = array(); $GLOBALS['cleaned'] = array();
function add_action() {} function add_filter() {}
function is_multisite() { return false; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opt'] ) ? $GLOBALS['opt'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opt'][ $k ] = $v; return true; }
function get_site_option( $k, $d = false ) { return $d; }
function get_post_meta( $id, $k, $s = false ) { return $GLOBALS['meta'][ (int) $id ][ $k ] ?? ''; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['meta'][ (int) $id ][ $k ] = is_int( $v ) ? (string) $v : $v; return true; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ (int) $id ][ $k ] ); return true; }
function metadata_exists( $type, $id, $k ) { return array_key_exists( $k, $GLOBALS['meta'][ (int) $id ] ?? array() ); }
function get_post( $id ) { $id = is_object( $id ) ? (int) $id->ID : (int) $id; return isset( $GLOBALS['posts'][ $id ] ) ? (object) $GLOBALS['posts'][ $id ] : null; }
function get_post_status( $id ) { $p = get_post( $id ); return $p ? $p->post_status : false; }
function get_post_type( $id ) { $p = get_post( $id ); return $p ? $p->post_type : false; }
function get_the_title( $id = 0 ) { $p = get_post( $id ); return $p ? $p->post_title : ''; }
function get_permalink( $id = 0 ) { $p = get_post( $id ); return $p ? 'https://sitio.test/' . $p->post_name . '/' : false; }
function home_url( $path = '' ) { return 'https://sitio.test' . $path; }
/** Lo justo de get_posts: tipo, estado, meta_key/meta_value, meta_query EXISTS, exclusión, orden por título, ids. */
$GLOBALS['queries'] = array(); $GLOBALS['primed'] = array(); $GLOBALS['meta_primed'] = array();
function get_posts( $args ) {
	$GLOBALS['queries'][] = $args;
	return stub_find( $args );
}
/** WP_Query con fields ids: posts de la página pedida y found_posts. */
class WP_Query {
	public $posts = array(); public $found_posts = 0;
	public function __construct( $args ) {
		$GLOBALS['queries'][] = $args;
		$all  = stub_find( array( 'posts_per_page' => -1 ) + $args );
		$per  = (int) ( $args['posts_per_page'] ?? 10 );
		$page = max( 1, (int) ( $args['paged'] ?? 1 ) );
		$this->found_posts = count( $all );
		$this->posts       = $per > 0 ? array_slice( $all, ( $page - 1 ) * $per, $per ) : $all;
	}
}
function _prime_post_caches( $ids, $terms = true, $meta = true ) { $GLOBALS['primed'] = array_merge( $GLOBALS['primed'], array_map( 'intval', $ids ) ); }
function update_meta_cache( $type, $ids ) { $GLOBALS['meta_primed'] = array_merge( $GLOBALS['meta_primed'], array_map( 'intval', $ids ) ); return array(); }
function stub_find( $args ) {
	$out = array();
	foreach ( $GLOBALS['posts'] as $id => $p ) {
		if ( ! in_array( $p['post_type'], (array) ( $args['post_type'] ?? array( 'post' ) ), true ) ) continue;
		$statuses = (array) ( $args['post_status'] ?? array( 'publish' ) );
		if ( ! in_array( 'any', $statuses, true ) && ! in_array( $p['post_status'], $statuses, true ) ) continue;
		if ( isset( $args['meta_key'] ) && ! array_key_exists( $args['meta_key'], $GLOBALS['meta'][ $id ] ?? array() ) ) continue;
		if ( isset( $args['meta_key'], $args['meta_value'] ) && (string) $GLOBALS['meta'][ $id ][ $args['meta_key'] ] !== (string) $args['meta_value'] ) continue;
		foreach ( (array) ( $args['meta_query'] ?? array() ) as $q ) if ( is_array( $q ) && 'EXISTS' === ( $q['compare'] ?? '' ) && ! array_key_exists( $q['key'], $GLOBALS['meta'][ $id ] ?? array() ) ) continue 2;
		if ( in_array( $id, (array) ( $args['post__not_in'] ?? array() ), true ) ) continue;
		$out[ $id ] = $p['post_title'];
	}
	if ( 'title' === ( $args['orderby'] ?? '' ) ) asort( $out ); else ksort( $out );
	$ids = array_keys( $out );
	if ( isset( $args['posts_per_page'] ) && (int) $args['posts_per_page'] > 0 ) $ids = array_slice( $ids, 0, (int) $args['posts_per_page'] );
	return 'ids' === ( $args['fields'] ?? '' ) ? $ids : array_map( 'get_post', $ids );
}
function current_user_can( $cap = '', $id = null ) { if ( null === $GLOBALS['caps'] ) return true; return in_array( null === $id ? $cap : $cap . ':' . $id, $GLOBALS['caps'], true ); }
function get_current_user_id() { return 1; }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $v ) ); }
function wp_unslash( $v ) { return $v; }
function sanitize_text_field( $v ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $v ) ) ); }
function sanitize_textarea_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function esc_url_raw( $v, $p = null ) { return preg_match( '#^https?://#i', (string) $v ) ? (string) $v : ''; }
function wp_strip_all_tags( $t ) { return trim( strip_tags( (string) $t ) ); }
function is_post_type_hierarchical( $type ) { return 'page' === $type; }
function get_post_ancestors( $post ) { return array(); }
function get_post_type_object( $type ) { return (object) array( 'has_archive' => false, 'labels' => (object) array( 'name' => 'Entradas', 'singular_name' => 'Entrada' ) ); }
function get_post_type_archive_link( $type ) { return false; }
function get_object_taxonomies( $type, $out = 'names' ) { return array(); }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function clean_post_cache( $id ) { $GLOBALS['cleaned'][] = (int) $id; }
function has_action( $hook ) { return 'litespeed_purge_post' === $hook; }
function do_action( $hook, ...$args ) { $GLOBALS['actions'][] = array( $hook, $args ); }
/** WP Rocket activo: su purga por contenido. */
function rocket_clean_post( $id ) { $GLOBALS['purged'][] = (int) $id; return true; }
class WP_Error { public $code; public $message; public $data; public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; } public function get_error_code() { return $this->code; } public function get_error_message() { return $this->message; } public function get_error_data() { return $this->data; } }
class Digitalisimo_Integrations_Editorial { public static function content_types() { return array( 'post', 'page' ); } }
class Digitalisimo_Integrations_SEO_Resolver { public static function option( $k, $d = null ) { return $d; } public static function foreign_seo() { return ''; } }
class Digitalisimo_Integrations_SEO_Suite { public static function snippet_for( $post ) { return array( 'title' => $post->post_title, 'description' => '' ); } public static function breadcrumbs_for( $post ) { return Digitalisimo_Integrations_Breadcrumbs::for_post( $post ); } }
class Digitalisimo_Integrations_SEO_Variables { public static function primary_term( $id, $tax ) { return null; } }
class Digitalisimo_Integrations_Content_Analysis { const SCORE = 'digitalisimo_seo_score'; }
class Digitalisimo_Integrations_Schema_Graph { public static function chosen_type( $id ) { return ''; } public static function effective_choice( $post ) { return ''; } public static function entity_type( $post ) { return 'WebPage'; } }
require __DIR__ . '/../digitalisimo-seo/includes/class-settings.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-breadcrumbs.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-seo-abilities.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-seo-abilities-write.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-seo-settings-abilities.php';
if ( is_file( __DIR__ . '/../digitalisimo-seo/includes/class-seo-clusters.php' ) ) require __DIR__ . '/../digitalisimo-seo/includes/class-seo-clusters.php';
function check( $condition, $message ) { if ( ! $condition ) { fwrite( STDERR, "FALLA: $message\n" ); exit( 1 ); } }
$W = 'Digitalisimo_Integrations_SEO_Abilities_Write';
$A = 'Digitalisimo_Integrations_SEO_Abilities';
$P = 'digitalisimo_seo_pillar';
$R = '_related_pillar';
$code = function ( $r ) { return $r instanceof WP_Error ? $r->code : ( is_array( $r ) ? 'ok' : gettype( $r ) ); };
$page = function ( $id, $title, $slug, $status = 'publish', $type = 'page' ) { $GLOBALS['posts'][ $id ] = array( 'ID' => $id, 'post_title' => $title, 'post_name' => $slug, 'post_status' => $status, 'post_type' => $type, 'post_parent' => 0 ); };
$reset = function () use ( $page, $P, $R ) {
	$GLOBALS['opt'] = array(); $GLOBALS['meta'] = array(); $GLOBALS['posts'] = array(); $GLOBALS['caps'] = null; $GLOBALS['purged'] = array(); $GLOBALS['actions'] = array(); $GLOBALS['cleaned'] = array();
	$page( 468, 'Agencia digital en Torreón', 'torreon' );           // Pilar general de la ciudad.
	$page( 2613, 'Diseño web en Torreón', 'diseno-web-torreon' );    // Pilar de Torreón.
	$page( 2607, 'Diseño web en México', 'diseno-web-mexico' );      // Nacional que hoy es pilar y deja de serlo.
	$page( 2608, 'Tiendas en línea', 'tiendas', 'publish', 'post' ); // Secundario de la nacional.
	$page( 40, 'Borrador pilar', 'borrador', 'draft' );
	$page( 50, 'Página suelta', 'suelta' );
	$page( 60, 'Una imagen', 'imagen', 'inherit', 'attachment' );
	$page( 70, 'En la papelera', 'papelera', 'trash' );
	$GLOBALS['meta'] = array(
		468  => array( $P => 'on' ),
		2613 => array(),
		2607 => array( $P => 'on' ),
		2608 => array( $R => '2607' ),
		40   => array( $P => 'on' ),
		50   => array( $P => '' ),                                    // El editor guarda la casilla vacía como ''.
		60   => array( $P => 'on' ),
		70   => array( $P => 'on' ),
	);
};

// C1. Esquemas y registro.
$defs  = $W::definitions();
$props = $defs['update-post-seo'][2]['properties'];
check( 'boolean' === ( $props['pillar']['type'] ?? '' ), 'C1: update-post-seo acepta pillar como booleano.' );
check( 'integer' === ( $props['related_pillar']['type'] ?? '' ) && 0 === ( $props['related_pillar']['minimum'] ?? null ), 'C1: update-post-seo acepta related_pillar (entero, 0 lo quita).' );
check( false !== stripos( $defs['update-post-seo'][1], 'related_pillar' ) && false !== stripos( $defs['update-post-seo'][1], 'pillar' ), 'C1: la descripción explica el clúster.' );
$read = $A::definitions();
check( isset( $read['get-clusters'] ) && 'can_manage' === $read['get-clusters'][4][1] && false === $read['get-clusters'][2]['additionalProperties'], 'C1: get-clusters existe, cerrada, con permiso de administrar el sitio.' );
foreach ( array( 'page', 'per_page', 'pillar_id' ) as $k ) check( isset( $read['get-clusters'][2]['properties'][ $k ] ), "C1: get-clusters acepta $k." );
check( in_array( 'digitalisimo-seo/get-clusters', $A::server_tools( array() ), true ), 'C1: get-clusters en el servidor MCP del sitio.' );
check( isset( $W::PARTS['cluster'] ) && 'cluster' === ( $W::FIELD_PART['pillar'] ?? '' ) && 'cluster' === ( $W::FIELD_PART['related_pillar'] ?? '' ), 'C1: el registro tiene su parte «cluster».' );

// C2. Marcar y desmarcar pilar.
$reset();
$r = $W::update_post_seo( array( 'post_id' => 2613, 'pillar' => true ) );
check( 'ok' === $code( $r ) && array( 'pillar' ) === $r['changed'] && 'on' === get_post_meta( 2613, $P ), 'C2: marca como pilar: ' . json_encode( $r ) );
$h = get_post_meta( 2613, $W::HISTORY );
check( 1 === count( $h ) && array( 'pillar' => '' ) === $h[0]['before'] && array( 'pillar' ) === ( $h[0]['absent'] ?? null ), 'C2: el historial guarda que la meta no existía: ' . json_encode( $h ) );
$r = $W::update_post_seo( array( 'post_id' => 2613, 'pillar' => true ) );
check( array() === $r['changed'] && 1 === count( get_post_meta( 2613, $W::HISTORY ) ), 'C2: repetirlo no cambia ni registra nada.' );
$r = $W::update_post_seo( array( 'post_id' => 50, 'pillar' => false ) );
check( array() === $r['changed'], 'C2: una casilla vacía ya es «no pilar».' );
$r = $W::update_post_seo( array( 'post_id' => 2613, 'pillar' => false ) );
check( 'ok' === $code( $r ) && array( 'pillar' ) === $r['changed'] && ! metadata_exists( 'post', 2613, $P ), 'C2: desmarcar borra la meta.' );
$r = $W::update_post_seo( array( 'post_id' => 2613, 'pillar' => 'true' ) );
check( 'on' === get_post_meta( 2613, $P ), 'C2: «true» como texto también marca (como la REST).' );

// C3 y C5. Asignar y quitar el pilar relacionado; un pilar cuelga del pilar general; migas y schema.
$reset();
$W::update_post_seo( array( 'post_id' => 2613, 'pillar' => true ) );
$r = $W::update_post_seo( array( 'post_id' => 2613, 'related_pillar' => 468 ) );
check( 'ok' === $code( $r ) && array( 'related_pillar' ) === $r['changed'] && 468 === absint( get_post_meta( 2613, $R ) ), 'C5: un pilar puede tener como pilar relacionado al pilar general: ' . json_encode( $code( $r ) ) );
$r = $W::update_post_seo( array( 'post_id' => 2607, 'pillar' => false, 'related_pillar' => 2613 ) );
check( 'digitalisimo_seo_cluster_has_secondaries' === $code( $r ) && array( 2608 ) === ( $r->data['secondaries'] ?? null ), 'C4: no se desmarca un pilar que aún tiene secundarios (dice cuáles): ' . json_encode( $code( $r ) ) );
check( 'on' === get_post_meta( 2607, $P ) && '' === get_post_meta( 2607, $R ) && '' === get_post_meta( 2607, $W::HISTORY ), 'C4: con el error no se escribió nada (ni el pilar relacionado de la misma llamada).' );
$GLOBALS['purged'] = array(); $GLOBALS['cleaned'] = array(); $GLOBALS['actions'] = array();
$r = $W::update_post_seo( array( 'post_id' => 2608, 'related_pillar' => 2613 ) );
check( 'ok' === $code( $r ) && 2613 === absint( get_post_meta( 2608, $R ) ), 'C3: cambia el pilar relacionado del secundario.' );
sort( $GLOBALS['purged'] );
check( array( 2607, 2608, 2613 ) === $GLOBALS['purged'], 'C7: se vacía la caché del contenido y de los pilares de antes y de ahora: ' . json_encode( $GLOBALS['purged'] ) );
check( in_array( 2608, $GLOBALS['cleaned'], true ) && in_array( array( 'litespeed_purge_post', array( 2608 ) ), $GLOBALS['actions'], true ), 'C7: también la caché de objetos y LiteSpeed por contenido.' );
check( in_array( 'wp-rocket', $r['cache']['page_cache'] ?? array(), true ) && in_array( 'litespeed', $r['cache']['page_cache'] ?? array(), true ), 'C7: la respuesta dice qué cachés vació: ' . json_encode( $r['cache'] ?? null ) );
$GLOBALS['purged'] = array();
$r = $W::update_post_seo( array( 'post_id' => 2607, 'pillar' => false, 'related_pillar' => 2613 ) );
check( 'ok' === $code( $r ) && array( 'pillar', 'related_pillar' ) === $r['changed'] && ! metadata_exists( 'post', 2607, $P ) && 2613 === absint( get_post_meta( 2607, $R ) ), 'C2/C3: la nacional deja de ser pilar y cuelga del pilar de Torreón en una llamada: ' . json_encode( $code( $r ) ) );
$crumbs = Digitalisimo_Integrations_Breadcrumbs::for_post( get_post( 2607 ) );
check( array( 'Inicio', 'Diseño web en Torreón', 'Diseño web en México' ) === array_column( $crumbs, 'name' ), 'C3: las migas ponen el pilar de Torreón encima de la nacional: ' . json_encode( $crumbs ) );
$schema = Digitalisimo_Integrations_Breadcrumbs::schema_items( Digitalisimo_Integrations_SEO_Suite::breadcrumbs_for( get_post( 2607 ) ) );
check( 2 === $schema[1]['position'] && 'https://sitio.test/diseno-web-torreon/' === $schema[1]['item'], 'C3: el BreadcrumbList del schema también.' );
check( array( 'Inicio', 'Agencia digital en Torreón', 'Diseño web en Torreón' ) === array_column( Digitalisimo_Integrations_Breadcrumbs::for_post( get_post( 2613 ) ), 'name' ), 'C5: el pilar de Torreón cuelga del pilar general en sus migas.' );
// C3b. Si el pilar relacionado es la portada (página de inicio estática), las migas no la repiten: «Inicio» ya es esa página.
$GLOBALS['opt']['show_on_front'] = 'page';
$GLOBALS['opt']['page_on_front'] = 468;
$crumbs = Digitalisimo_Integrations_Breadcrumbs::for_post( get_post( 2613 ) );
check( array( 'Inicio', 'Diseño web en Torreón' ) === array_column( $crumbs, 'name' ), 'C3b: con el pilar en la portada, las migas no repiten la portada: ' . json_encode( $crumbs ) );
$schema = Digitalisimo_Integrations_Breadcrumbs::schema_items( Digitalisimo_Integrations_SEO_Suite::breadcrumbs_for( get_post( 2613 ) ) );
check( 2 === count( $schema ), 'C3b: el BreadcrumbList del schema tampoco la repite: ' . json_encode( $schema ) );
$GLOBALS['opt']['show_on_front'] = 'posts';
check( array( 'Inicio', 'Agencia digital en Torreón', 'Diseño web en Torreón' ) === array_column( Digitalisimo_Integrations_Breadcrumbs::for_post( get_post( 2613 ) ), 'name' ), 'C3b: con las últimas entradas en la portada, el pilar sí se muestra.' );
unset( $GLOBALS['opt']['show_on_front'], $GLOBALS['opt']['page_on_front'] );
$r = $W::update_post_seo( array( 'post_id' => 2608, 'related_pillar' => 0 ) );
check( 'ok' === $code( $r ) && ! metadata_exists( 'post', 2608, $R ), 'C3: 0 quita el pilar relacionado (borra la meta).' );
check( ! in_array( 'Diseño web en Torreón', array_column( Digitalisimo_Integrations_Breadcrumbs::for_post( get_post( 2608 ) ), 'name' ), true ), 'C3: sin pilar relacionado las migas ya no lo ponen.' );

// C4. Validaciones: nada se escribe.
$reset();
$before = $GLOBALS['meta'];
foreach ( array(
	array( 999, 'digitalisimo_seo_cluster_not_found', 'no existe' ),
	array( 60, 'digitalisimo_seo_cluster_not_found', 'no es contenido con SEO (adjunto)' ),
	array( 70, 'digitalisimo_seo_cluster_not_found', 'está en la papelera' ),
	array( 40, 'digitalisimo_seo_cluster_not_published', 'no está publicado' ),
	array( 50, 'digitalisimo_seo_cluster_not_pillar', 'no es pilar' ),
	array( 2613, 'digitalisimo_seo_cluster_not_pillar', 'no es pilar (sin meta)' ),
	array( 2608, 'digitalisimo_seo_cluster_self', 'él mismo' ),
) as $case ) {
	$r = $W::update_post_seo( array( 'post_id' => 2608, 'title' => 'Título nuevo', 'related_pillar' => $case[0] ) );
	check( $case[1] === $code( $r ) && is_string( $r->message ) && '' !== $r->message, 'C4: ' . $case[2] . ' → ' . $case[1] . ', no ' . $code( $r ) );
	check( $before === $GLOBALS['meta'] && array() === get_option( $W::LOG, array() ), 'C4: ' . $case[2] . ': no se escribió nada, ni el título de la misma llamada.' );
}
$r = $W::update_post_seo( array( 'post_id' => 2608, 'related_pillar' => -5 ) );
check( $r instanceof WP_Error, 'C4: un id negativo no vale.' );
// Ciclo directo: 468 → 2613 y 2613 → 468.
$W::update_post_seo( array( 'post_id' => 2613, 'pillar' => true, 'related_pillar' => 468 ) );
$r = $W::update_post_seo( array( 'post_id' => 468, 'related_pillar' => 2613 ) );
check( 'digitalisimo_seo_cluster_cycle' === $code( $r ) && '' === get_post_meta( 468, $R ), 'C4: ciclo directo rechazado: ' . $code( $r ) );
// Ciclo largo: 468 → 2613 → 2607 y 2607 → 468.
$W::update_post_seo( array( 'post_id' => 2607, 'related_pillar' => 2613 ) );
$r = $W::update_post_seo( array( 'post_id' => 468, 'related_pillar' => 2607 ) );
check( 'digitalisimo_seo_cluster_cycle' === $code( $r ) && false !== strpos( $r->message, '#468' ), 'C4: ciclo largo rechazado y explicado: ' . $code( $r ) );
// Un ciclo viejo ajeno (guardado a mano) no cuelga la validación.
$page( 80, 'Pilar A', 'a' ); $page( 81, 'Pilar B', 'b' );
$GLOBALS['meta'][80] = array( $P => 'on', $R => '81' ); $GLOBALS['meta'][81] = array( $P => 'on', $R => '80' );
$r = $W::update_post_seo( array( 'post_id' => 2608, 'related_pillar' => 80 ) );
check( 'ok' === $code( $r ), 'C4: un ciclo viejo que no incluye al contenido no bloquea ni cuelga.' );

// C6. Revert exacto.
$reset();
$W::update_post_seo( array( 'post_id' => 50, 'pillar' => true ) );
$W::update_post_seo( array( 'post_id' => 50, 'related_pillar' => 468, 'title' => 'Suelta' ) );
check( '468' === get_post_meta( 50, $R ) && 'Suelta' === get_post_meta( 50, 'digitalisimo_seo_title' ), 'C6: dos cambios.' );
$GLOBALS['purged'] = array();
$r = $W::revert_post_seo( array( 'post_id' => 50 ) );
check( 'ok' === $code( $r ) && ! metadata_exists( 'post', 50, $R ) && '' === get_post_meta( 50, 'digitalisimo_seo_title' ) && 'on' === get_post_meta( 50, $P ), 'C6: deshace el último: el pilar relacionado vuelve a no existir: ' . json_encode( $GLOBALS['meta'][50] ) );
check( in_array( 50, $GLOBALS['purged'], true ) && in_array( 468, $GLOBALS['purged'], true ), 'C7: deshacer también vacía la caché: ' . json_encode( $GLOBALS['purged'] ) );
$r = $W::revert_post_seo( array( 'post_id' => 50 ) );
check( 'ok' === $code( $r ) && metadata_exists( 'post', 50, $P ) && '' === get_post_meta( 50, $P ), 'C6: la casilla vacía vuelve a estar vacía (no borrada).' );
$snapshot = $GLOBALS['meta'];
$W::update_post_seo( array( 'post_id' => 2607, 'pillar' => false ) );   // Rechazado: tiene secundarios.
$W::update_post_seo( array( 'post_id' => 2608, 'related_pillar' => 468 ) );
$W::update_post_seo( array( 'post_id' => 2607, 'pillar' => false, 'related_pillar' => 468 ) );
$W::revert_post_seo( array( 'post_id' => 2607 ) );
$W::revert_post_seo( array( 'post_id' => 2608 ) );
foreach ( array( 2607, 2608 ) as $id ) { unset( $GLOBALS['meta'][ $id ][ $W::HISTORY ] ); }
check( $snapshot === $GLOBALS['meta'], 'C6: deshacer deja todo exactamente como estaba: ' . json_encode( array( $snapshot[2607], $GLOBALS['meta'][2607], $snapshot[2608], $GLOBALS['meta'][2608] ) ) );

// C8. Lectura: get-post-seo y get-clusters.
$reset();
$W::update_post_seo( array( 'post_id' => 2613, 'pillar' => true, 'related_pillar' => 468 ) );
$W::update_post_seo( array( 'post_id' => 2608, 'related_pillar' => 2613 ) );
$seo = $A::get_post_seo( array( 'post_id' => 2608 ) );
check( false === ( $seo['pillar'] ?? null ) && 2613 === ( $seo['related_pillar']['id'] ?? null ) && 'Diseño web en Torreón' === $seo['related_pillar']['title'] && 'https://sitio.test/diseno-web-torreon/' === $seo['related_pillar']['url'] && true === $seo['related_pillar']['pillar'], 'C8: get-post-seo da pillar y related_pillar con título y URL: ' . json_encode( $seo ) );
check( array_key_exists( 'cluster_issue', $seo ) && null === $seo['cluster_issue'] && array( 'Inicio', 'Diseño web en Torreón', 'Tiendas en línea' ) === array_column( $seo['breadcrumbs'] ?? array(), 'name' ), 'C8: sin problema y con sus migas.' );
$seo = $A::get_post_seo( array( 'post_id' => 2613 ) );
check( true === $seo['pillar'] && 468 === $seo['related_pillar']['id'] && 1 === ( $seo['secondaries_count'] ?? null ), 'C8: un pilar dice cuántos secundarios tiene.' );
$seo = $A::get_post_seo( array( 'post_id' => 50 ) );
check( false === $seo['pillar'] && null === $seo['related_pillar'] && 0 === $seo['secondaries_count'], 'C8: sin clúster, null.' );
$GLOBALS['meta'][50][ $R ] = '40';                                      // Un dato viejo inválido: pilar en borrador.
check( 'not_published' === ( $A::get_post_seo( array( 'post_id' => 50 ) )['cluster_issue'] ?? null ), 'C8: get-post-seo avisa si el pilar relacionado no vale.' );
$c = $A::get_clusters( array( 'per_page' => 2 ) );
check( is_array( $c ) && 4 === $c['total'] && 2 === $c['pages'] && 2 === count( $c['pillars'] ), 'C8: get-clusters pagina los pilares (468, 2613, 2607 y el borrador 40): ' . json_encode( $c ) );
$all = array_merge( $c['pillars'], $A::get_clusters( array( 'per_page' => 2, 'page' => 2 ) )['pillars'] );
$by  = array_column( $all, null, 'id' );
check( array( 2613 ) === array_column( $by[468]['secondaries'], 'id' ) && array( 2608 ) === array_column( $by[2613]['secondaries'], 'id' ) && 468 === $by[2613]['related_pillar']['id'] && 0 === $by[2607]['secondaries_total'], 'C8: cada pilar con su pilar relacionado y sus secundarios: ' . json_encode( $by ) );
$issues = array_column( $c['issues'] ?? array(), 'issue', 'post_id' );
check( array( 50 => 'not_published' ) === $issues, 'C8: la página 1 lista los contenidos con un pilar relacionado inválido: ' . json_encode( $c['issues'] ?? null ) );
$one = $A::get_clusters( array( 'pillar_id' => 2613 ) );
check( 1 === $one['total'] && 2613 === $one['pillars'][0]['id'] && ! isset( $one['issues'] ), 'C8: pillar_id da sólo ese pilar.' );
check( 'digitalisimo_seo_not_found' === $code( $A::get_clusters( array( 'pillar_id' => 999 ) ) ), 'C8: pillar_id inexistente, error claro.' );

// C10. Consultas con tope, recuento con found_posts, precarga y caché sólo de lo que cambia.
$unbounded = function () { return array_values( array_filter( $GLOBALS['queries'], function ( $q ) { return (int) ( $q['posts_per_page'] ?? 0 ) <= 0; } ) ); };
check( array() === $unbounded(), 'C10: ninguna consulta sin tope (posts_per_page -1): ' . json_encode( $unbounded() ) );
$reset();
$W::update_post_seo( array( 'post_id' => 2613, 'pillar' => true, 'related_pillar' => 468 ) );
for ( $i = 0; $i < 205; $i++ ) { $page( 5000 + $i, 'Secundario ' . $i, 's' . $i, 'publish', 'post' ); $GLOBALS['meta'][ 5000 + $i ] = array( $R => '2613' ); }
$GLOBALS['queries'] = array(); $GLOBALS['purged'] = array();
$r = $W::update_post_seo( array( 'post_id' => 2613, 'related_pillar' => 0 ) );
sort( $GLOBALS['purged'] );
check( 'ok' === $code( $r ) && array( 468, 2613 ) === $GLOBALS['purged'] && empty( $r['cache']['site'] ), 'C10: con 205 secundarios se vacía sólo el contenido y su pilar de antes, no los secundarios ni el sitio: ' . json_encode( array( count( $GLOBALS['purged'] ), $r['cache'] ?? null ) ) );
check( 205 === $r['seo']['secondaries_count'], 'C10: get-post-seo cuenta todos los secundarios.' );
$counts = array_filter( $GLOBALS['queries'], function ( $q ) { return 1 === (int) ( $q['posts_per_page'] ?? 0 ) && '2613' === (string) ( $q['meta_value'] ?? '' ); } );
check( (bool) $counts && array() === $unbounded(), 'C10: el recuento usa una consulta de un solo resultado (found_posts) y nada va sin tope.' );
$GLOBALS['queries'] = array(); $GLOBALS['primed'] = array(); $GLOBALS['meta_primed'] = array();
$c   = $A::get_clusters( array( 'pillar_id' => 2613 ) );
check( 205 === $c['pillars'][0]['secondaries_total'] && 100 === count( $c['pillars'][0]['secondaries'] ) && array() === $unbounded(), 'C10: get-clusters da el total y como mucho cien secundarios, sin consultas sin tope.' );
check( in_array( 5000, $GLOBALS['primed'], true ) && in_array( 5000, $GLOBALS['meta_primed'], true ) && in_array( 2613, $GLOBALS['meta_primed'], true ), 'C10: precarga contenidos y metas (el pilar y sus secundarios) antes de recorrerlos.' );
$GLOBALS['queries'] = array(); $GLOBALS['primed'] = array();
$c = $A::get_clusters( array() );
check( isset( $c['issues'] ) && array() === $unbounded() && in_array( 5000, $GLOBALS['primed'], true ), 'C10: issues con tope y con precarga.' );
$W::update_post_seo( array( 'post_id' => 2613, 'related_pillar' => 468 ) );
$GLOBALS['purged'] = array();
$r = $W::revert_post_seo( array( 'post_id' => 2613 ) );
sort( $GLOBALS['purged'] );
check( array( 468, 2613 ) === $GLOBALS['purged'], 'C10: deshacer tampoco vacía la caché de los secundarios: ' . count( $GLOBALS['purged'] ) );

// C11. Títulos en los errores sólo si se pueden leer.
$reset();
$GLOBALS['caps'] = array( 'edit_post:2608' );
$r = $W::update_post_seo( array( 'post_id' => 2608, 'related_pillar' => 40 ) );
check( 'digitalisimo_seo_cluster_not_published' === $code( $r ) && false !== strpos( $r->message, '#40' ) && false === strpos( $r->message, 'Borrador pilar' ), 'C11: sin permiso de leer el borrador, el error sólo dice su número: ' . $r->message );
$r = $W::update_post_seo( array( 'post_id' => 2608, 'related_pillar' => 50 ) );
check( false !== strpos( $r->message, '#50' ) && false === strpos( $r->message, 'Página suelta' ), 'C11: tampoco el de una página que no puede leer: ' . $r->message );
$GLOBALS['caps'] = array( 'edit_post:2608', 'read_post:40' );
$r = $W::update_post_seo( array( 'post_id' => 2608, 'related_pillar' => 40 ) );
check( false !== strpos( $r->message, 'Borrador pilar' ), 'C11: con permiso de leerlo, también su título.' );
$GLOBALS['caps'] = null;
$W::update_post_seo( array( 'post_id' => 2613, 'pillar' => true, 'related_pillar' => 468 ) );
$W::update_post_seo( array( 'post_id' => 2608, 'related_pillar' => 2613 ) );

// C9. Permisos y registro.
$GLOBALS['caps'] = array( 'edit_post:2608' );
check( true === $A::can_edit( array( 'post_id' => 2608 ) ) && false === $A::can_edit( array( 'post_id' => 2613 ) ), 'C9: cambia el clúster quien puede editar ese contenido, y sólo ése.' );
check( false === $A::can_manage(), 'C9: get-clusters exige administrar el sitio.' );
$GLOBALS['caps'] = null;
$log = array_values( array_filter( get_option( $W::LOG, array() ), function ( $row ) { return 'cluster' === $row['part']; } ) );
check( 2 === count( $log ) && 'mcp' === $log[0]['via'] && 'post' === $log[0]['object'] && array( 'pillar' => array( '', 'on' ), 'related_pillar' => array( '', '468' ) ) === $log[0]['fields'], 'C9: el registro guarda el cambio por la parte «cluster», sólo con ids y la marca: ' . json_encode( $log ) );
check( false === $defs['update-post-seo'][5]['readonly'], 'C9: update-post-seo sigue anotada como escritura (la bitácora del MCP la anota).' );

echo "Clúster por MCP: pilar, pilar relacionado, validaciones, ciclos, deshacer exacto, cachés, migas, lectura y permisos.\n";
