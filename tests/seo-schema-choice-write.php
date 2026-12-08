<?php
/**
 * Revisión de seo/aceptacion (8-dic): elegir el tipo de schema compara con lo EFECTIVO, no con la meta cruda.
 *   R1 una entrada con Service heredado (sin marca) puede volver a elegir Service: se guarda y queda explícito;
 *   R2 revert-post-seo deja también la marca schema_type_explicit como estaba;
 *   R3 elegir «Automático» cuando ya es automático no borra la meta heredada: sólo se escribe lo que cambió.
 * Mismo camino para el editor (Schema_Graph::apply_choice) y para update-post-seo.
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
class Digitalisimo_Integrations_SEO_Suite { const P = 'digitalisimo_seo_'; public static function snippet_for( $post ) { return array( 'title' => $post->post_title, 'description' => '' ); } public static function breadcrumbs_for( $post ) { return Digitalisimo_Integrations_Breadcrumbs::for_post( $post ); } }
class Digitalisimo_Integrations_SEO_Variables { public static function primary_term( $id, $tax ) { return null; } }
class Digitalisimo_Integrations_Content_Analysis { const SCORE = 'digitalisimo_seo_score'; }
require __DIR__ . '/../digitalisimo-seo/includes/class-settings.php';
require __DIR__ . '/../digitalisimo-seo/includes/schema/class-schema-graph.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-breadcrumbs.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-seo-abilities.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-seo-abilities-write.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-seo-settings-abilities.php';
$fails = 0;
function check( $ok, $message ) { global $fails; if ( $ok ) { echo "OK: {$message}\n"; return; } $fails++; echo "FALLA: {$message}\n"; }
$W = 'Digitalisimo_Integrations_SEO_Abilities_Write';
$G = 'Digitalisimo_Integrations_Schema_Graph';
$T = 'digitalisimo_seo_schema_type';
$X = 'digitalisimo_seo_schema_type_explicit';
$GLOBALS['posts'][7] = array( 'ID' => 7, 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Noticia', 'post_name' => 'noticia', 'post_parent' => 0 );
$news = get_post( 7 );

// R3 (MCP): «Automático» sobre un Service heredado no escribe nada.
$GLOBALS['meta'][7] = array( $T => 'Service' );
$out = $W::update_post_seo( array( 'post_id' => 7, 'schema_type' => '' ) );
check( ! is_wp_error( $out ) && ! in_array( 'schema_type', (array) ( $out['changed'] ?? array() ), true ), 'MCP: Automático sobre lo ya automático no es un cambio' );
check( 'Service' === ( $GLOBALS['meta'][7][ $T ] ?? null ), 'MCP: la meta heredada sigue intacta (sin migración)' );

// R1 (MCP): volver a elegir Service lo guarda explícito.
$out = $W::update_post_seo( array( 'post_id' => 7, 'schema_type' => 'Service' ) );
check( in_array( 'schema_type', (array) ( $out['changed'] ?? array() ), true ), 'MCP: elegir Service sobre un Service heredado sí es un cambio' );
check( '1' === ( $GLOBALS['meta'][7][ $X ] ?? '' ) && 'Service' === $G::entity_type( $news ), 'MCP: queda Service explícito y se publica Service' );

// R2: deshacer devuelve también la marca (aquí, sin marca: vuelve el Service heredado que no cuenta).
$out = $W::revert_post_seo( array( 'post_id' => 7 ) );
check( ! is_wp_error( $out ) && 'Service' === ( $GLOBALS['meta'][7][ $T ] ?? null ) && ! isset( $GLOBALS['meta'][7][ $X ] ), 'MCP: revert-post-seo quita la marca que puso: ' . json_encode( $GLOBALS['meta'][7] ) );
check( 'BlogPosting' === $G::entity_type( $news ), 'MCP: y la entrada vuelve a ser artículo' );

// R2 al revés: con Service explícito, pasar a Artículo y deshacer devuelve la marca.
$GLOBALS['meta'][7] = array( $T => 'Service', $X => '1' );
$W::update_post_seo( array( 'post_id' => 7, 'schema_type' => 'Article' ) );
check( 'Article' === ( $GLOBALS['meta'][7][ $T ] ?? null ), 'MCP: cambia a Artículo' );
$W::revert_post_seo( array( 'post_id' => 7 ) );
check( 'Service' === ( $GLOBALS['meta'][7][ $T ] ?? null ) && '1' === ( $GLOBALS['meta'][7][ $X ] ?? '' ) && 'Service' === $G::entity_type( $news ), 'MCP: deshacer devuelve Service con su marca: ' . json_encode( $GLOBALS['meta'][7] ) );

// Editor: el mismo criterio.
check( method_exists( $G, 'apply_choice' ), 'el editor usa el mismo criterio (Schema_Graph::apply_choice)' );
if ( method_exists( $G, 'apply_choice' ) ) {
	$GLOBALS['meta'][7] = array( $T => 'Service' );
	check( false === $G::apply_choice( $news, '' ) && 'Service' === ( $GLOBALS['meta'][7][ $T ] ?? null ), 'editor: guardar con Automático no borra el Service heredado' );
	check( true === $G::apply_choice( $news, 'Service' ) && '1' === ( $GLOBALS['meta'][7][ $X ] ?? '' ), 'editor: elegir Service lo marca explícito' );
	check( false === $G::apply_choice( $news, 'Service' ), 'editor: volver a guardar sin cambios no escribe' );
	check( true === $G::apply_choice( $news, '' ) && ! isset( $GLOBALS['meta'][7][ $T ] ) && ! isset( $GLOBALS['meta'][7][ $X ] ), 'editor: pasar a Automático quita el tipo y la marca' );
	$GLOBALS['posts'][8] = array( 'ID' => 8, 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Servicio', 'post_name' => 'servicio', 'post_parent' => 0 );
	$GLOBALS['meta'][8] = array( $T => 'service' );
	check( false === $G::apply_choice( get_post( 8 ), 'Service' ), 'una página con service en minúsculas (versiones viejas) no cambia al guardar' );
}

echo $fails ? "FALLA: {$fails} comprobación(es)\n" : "Elección de schema contra lo efectivo: OK\n";
exit( $fails ? 1 : 0 );
