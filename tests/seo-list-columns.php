<?php
/**
 * Columnas SEO de los listados (entradas, páginas, productos y tipos públicos), sin WordPress. Pedido del dueño del
 * 2026-12-03 tras ver un sitio con 22 mil entradas migrado de Rank Math: en «Opciones de pantalla» sólo había
 * «Cluster», «Enlaces» y «Análisis», sin la palabra clave. Comprueba:
 *   1. columnas registradas en cada tipo (Palabra clave, Análisis, Snippet, Indexación, Schema), en «Opciones de
 *      pantalla» con lo más útil encendido y el resto apagado de fábrica;
 *   2. sus valores: principal y secundarias, aviso de canibalización del análisis del sitio, puntuaciones SEO y de
 *      legibilidad guardadas («sin analizar» si no hay), título y descripción efectivos con su longitud, index/noindex,
 *      nofollow y canonical propio, tipo de schema y «Pilar» en Cluster;
 *   3. sin consultas por fila: con 50 filas, las mismas consultas que con 10 (metas precargadas del lote);
 *   4. ordenar por puntuación y por palabra clave sin perder las filas sin dato, y los filtros «SEO: …»;
 *   5. la edición rápida guarda título, descripción y palabra clave con su nonce y respeta el permiso de editar.
 * Dominios y textos inventados.
 */
require_once __DIR__ . '/fixtures/php74.php';
define( 'ABSPATH', __DIR__ );

$GLOBALS['hooks'] = array(); $GLOBALS['meta'] = array(); $GLOBALS['meta_cached'] = array(); $GLOBALS['posts'] = array(); $GLOBALS['post_cached'] = array(); $GLOBALS['queries'] = 0; $GLOBALS['caps'] = true; $GLOBALS['analysis'] = array();
function add_filter( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['hooks'][ $hook ][] = $cb; return true; }
function add_action( $hook, $cb, $prio = 10, $args = 1 ) { return add_filter( $hook, $cb, $prio, $args ); }
function apply_filters( $hook, $value ) { $args = array_slice( func_get_args(), 1 ); foreach ( $GLOBALS['hooks'][ $hook ] ?? array() as $cb ) { $args[0] = call_user_func_array( $cb, $args ); } return $args[0]; }
function do_action( $hook ) { $args = array_slice( func_get_args(), 1 ); foreach ( $GLOBALS['hooks'][ $hook ] ?? array() as $cb ) call_user_func_array( $cb, $args ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $url, $protocols = null ) { return preg_match( '#^https?://#i', (string) $url ) ? (string) $url : ''; }
function sanitize_text_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ); }
function wp_unslash( $v ) { return $v; }
function remove_accents( $t ) { return strtr( (string) $t, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n' ) ); }
function wp_strip_all_tags( $t ) { return trim( strip_tags( (string) $t ) ); }
function is_admin() { return true; }
function absint( $v ) { return abs( (int) $v ); }
// Metas y contenidos con su caché: leer algo que no está en caché cuesta una consulta, como en WordPress.
function get_post_meta( $id, $key = '', $single = false ) { $id = (int) $id; if ( empty( $GLOBALS['meta_cached'][ $id ] ) ) { $GLOBALS['queries']++; $GLOBALS['meta_cached'][ $id ] = true; } return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
function update_meta_cache( $type, $ids ) { $todo = array_filter( array_map( 'intval', (array) $ids ), function( $id ) { return empty( $GLOBALS['meta_cached'][ $id ] ); } ); if ( $todo ) { $GLOBALS['queries']++; foreach ( $todo as $id ) $GLOBALS['meta_cached'][ $id ] = true; } return true; }
function wp_cache_get( $id, $group ) { return 'post_meta' === $group && ! empty( $GLOBALS['meta_cached'][ (int) $id ] ) ? array() : false; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['meta'][ (int) $id ][ $key ] = $value; return true; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['meta'][ (int) $id ][ $key ] ); return true; }
function get_post( $id ) { $id = (int) ( is_object( $id ) ? $id->ID : $id ); if ( empty( $GLOBALS['post_cached'][ $id ] ) ) { $GLOBALS['queries']++; $GLOBALS['post_cached'][ $id ] = true; } return $GLOBALS['posts'][ $id ] ?? null; }
function _prime_post_caches( $ids ) { $todo = array_filter( array_map( 'intval', (array) $ids ), function( $id ) { return empty( $GLOBALS['post_cached'][ $id ] ); } ); if ( $todo ) { $GLOBALS['queries']++; foreach ( $todo as $id ) $GLOBALS['post_cached'][ $id ] = true; } }
function get_the_title( $id ) { $p = get_post( $id ); return $p ? $p->post_title : ''; }
function get_post_status( $id ) { $p = get_post( $id ); return $p ? $p->post_status : false; }
function get_post_type( $id ) { $p = get_post( $id ); return $p ? $p->post_type : false; }
function get_permalink( $id ) { return 'https://s.test/p' . (int) ( is_object( $id ) ? $id->ID : $id ) . '/'; }
function wp_is_post_revision( $id ) { return false; }
function current_user_can( $cap, $id = 0 ) { return $GLOBALS['caps']; }
function wp_verify_nonce( $nonce, $action ) { return 'ok-' . $action === $nonce; }
function wp_nonce_field( $action, $name ) { echo '<input type="hidden" name="' . $name . '" value="ok-' . $action . '">'; }

class WP_Post { public $ID; public $post_title = ''; public $post_type = 'post'; public $post_status = 'publish'; public $post_content = ''; public $post_excerpt = ''; public function __construct( $a ) { foreach ( $a as $k => $v ) $this->$k = $v; } }
class Digitalisimo_Integrations_Settings { public static function get( $k, $d = '' ) { return $d; } public static function sanitize_template( $v, $desc = false ) { return trim( strip_tags( (string) $v ) ); } }
class Digitalisimo_Integrations_SEO_Resolver { public static function option( $k, $d = null ) { return $d; } }
class Digitalisimo_Integrations_Editorial { public static function content_types() { return array( 'post', 'page', 'product', 'servicio' ); } }
// Opciones: la primera lectura de una opción que no se carga sola cuesta una consulta.
$GLOBALS['options'] = array(); $GLOBALS['options_read'] = array(); $GLOBALS['hidden_cols'] = array();
function get_option( $key, $default = false ) { if ( empty( $GLOBALS['options_read'][ $key ] ) ) { $GLOBALS['options_read'][ $key ] = true; $GLOBALS['queries']++; } return array_key_exists( $key, $GLOBALS['options'] ) ? $GLOBALS['options'][ $key ] : $default; }
function get_bloginfo( $k ) { return 'description' === $k ? 'Lema del sitio.' : 'Sitio de Prueba'; }
function strip_shortcodes( $t ) { return (string) $t; }
function get_post_field( $f, $id ) { $p = get_post( $id ); return $p ? (string) ( $p->$f ?? '' ) : ''; }
function is_paged() { return false; }
function is_search() { return false; }
function wp_date( $f ) { return gmdate( $f ); }
function get_the_terms( $id, $tax ) { return array(); }
function is_protected_meta( $k ) { return false; }
function taxonomy_exists( $t ) { return false; }
function get_current_screen() { return (object) array( 'id' => 'edit-post', 'base' => 'edit', 'post_type' => 'post' ); }
function get_hidden_columns( $screen ) { return $GLOBALS['hidden_cols']; }
function sanitize_title( $t ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( (string) $t ) ) ), '-' ); }
function wp_list_pluck( $list, $field ) { return array_map( function( $o ) use ( $field ) { return is_object( $o ) ? $o->$field : $o[ $field ]; }, (array) $list ); }
define( 'WEEK_IN_SECONDS', 604800 ); define( 'MINUTE_IN_SECONDS', 60 ); define( 'HOUR_IN_SECONDS', 3600 ); define( 'DAY_IN_SECONDS', 86400 );
$GLOBALS['wpdb'] = new class {
	public $prefix = 'wp_'; public $posts = 'wp_posts'; public $postmeta = 'wp_postmeta';
	public function prepare( $q, ...$a ) { foreach ( $a as $v ) $q = preg_replace( '/%[sd]/', is_int( $v ) ? (string) $v : "'" . addslashes( (string) $v ) . "'", $q, 1 ); return $q; }
	public function get_results( $q, $o = null ) { $GLOBALS['queries']++; return array(); }
	public function esc_like( $t ) { return $t; }
};

// Las clases reales que pintan las columnas (título y descripción efectivos, noindex, schema, análisis del sitio).
foreach ( array( 'class-seo-variables.php', 'class-seo-suite.php', 'schema/class-schema-graph.php', 'class-site-analysis.php', 'class-index-hygiene.php', 'class-links.php' ) as $f ) require __DIR__ . '/../digitalisimo-seo/includes/' . $f;
require_once __DIR__ . '/../digitalisimo-seo/includes/class-keyword-match.php';
require_once __DIR__ . '/../digitalisimo-seo/includes/class-content-analysis.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-seo-bulk.php';
$file = __DIR__ . '/../digitalisimo-seo/includes/class-seo-columns.php';
function check( $ok, $message ) { if ( ! $ok ) throw new RuntimeException( $message ); }
check( is_file( $file ), 'Faltan las columnas SEO de los listados (includes/class-seo-columns.php).' );
require $file;
$C = 'Digitalisimo_Integrations_SEO_Columns';

// 1. Registro y «Opciones de pantalla».
$C::register();
foreach ( array( 'post', 'page', 'product', 'servicio' ) as $type ) {
	check( ! empty( $GLOBALS['hooks'][ "manage_{$type}_posts_columns" ] ) && ! empty( $GLOBALS['hooks'][ "manage_{$type}_posts_custom_column" ] ) && ! empty( $GLOBALS['hooks'][ "manage_edit-{$type}_sortable_columns" ] ), "Columnas registradas en {$type}." );
}
$cols = apply_filters( 'manage_post_posts_columns', array( 'cb' => '', 'title' => 'Título', 'author' => 'Autor', 'date' => 'Fecha' ) );
check( array( 'cb', 'title', 'digitalisimo_keyword', 'digitalisimo_score', 'digitalisimo_snippet', 'digitalisimo_index', 'digitalisimo_schema', 'author', 'date' ) === array_keys( $cols ), 'Las columnas SEO van tras el título: ' . implode( ', ', array_keys( $cols ) ) );
check( 'Palabra clave' === $cols['digitalisimo_keyword'] && 'Análisis' === $cols['digitalisimo_score'] && 'Indexación' === $cols['digitalisimo_index'], 'Nombres en español llano.' );
$hidden = apply_filters( 'default_hidden_columns', array(), (object) array( 'base' => 'edit', 'post_type' => 'post' ) );
check( in_array( 'digitalisimo_snippet', $hidden, true ) && in_array( 'digitalisimo_schema', $hidden, true ) && in_array( 'digitalisimo_links', $hidden, true ) && ! in_array( 'digitalisimo_keyword', $hidden, true ) && ! in_array( 'digitalisimo_score', $hidden, true ) && ! in_array( 'digitalisimo_index', $hidden, true ), 'Encendidas de fábrica: palabra clave, análisis e indexación; el resto, en Opciones de pantalla.' );
check( array( 'x' ) === apply_filters( 'default_hidden_columns', array( 'x' ), (object) array( 'base' => 'upload', 'post_type' => '' ) ), 'Otras pantallas no cambian.' );
$sortable = apply_filters( 'manage_edit-post_sortable_columns', array() );
check( isset( $sortable['digitalisimo_score'], $sortable['digitalisimo_keyword'] ), 'Ordenables por puntuación y por palabra clave.' );

// 2. Valores, con 50 filas y sin consultas por fila.
$build = function( $n ) {
	$GLOBALS['meta'] = array(); $GLOBALS['meta_cached'] = array(); $GLOBALS['posts'] = array(); $GLOBALS['post_cached'] = array(); $GLOBALS['queries'] = 0;
	$rows = array();
	for ( $i = 1; $i <= $n; $i++ ) {
		$GLOBALS['posts'][ $i ] = $rows[] = new WP_Post( array( 'ID' => $i, 'post_title' => "Entrada {$i}" ) );
		$GLOBALS['post_cached'][ $i ] = true; // El listado ya trae las filas.
		$GLOBALS['meta'][ $i ] = array( 'digitalisimo_seo_keywords' => "plomero {$i}, fugas, drenajes", 'digitalisimo_seo_score' => '85', 'digitalisimo_seo_readability' => '45', '_related_pillar' => 900 );
	}
	$GLOBALS['posts'][900] = new WP_Post( array( 'ID' => 900, 'post_title' => 'Guía de plomería' ) );
	$GLOBALS['posts'][901] = new WP_Post( array( 'ID' => 901, 'post_title' => 'Plomero 3 (otra)' ) );
	$GLOBALS['posts'][902] = new WP_Post( array( 'ID' => 902, 'post_title' => 'Producto parecido' ) );
	$GLOBALS['wp_query'] = (object) array( 'posts' => $rows );
	$GLOBALS['options'] = array( 'digitalisimo_seo_analysis_results' => array( 'same_kw' => array( array( 'keyword' => 'plomero 3', 'ids' => array( 3, 901 ) ) ), 'clusters' => array( array( 'inform' => true, 'ids' => array( 7, 902 ), 'max' => 0.9 ) ) ) ); $GLOBALS['options_read'] = array();
	$C = 'Digitalisimo_Integrations_SEO_Columns';
	$C::reset();
	$out = array();
	foreach ( $rows as $row ) foreach ( array( 'digitalisimo_keyword', 'digitalisimo_score', 'digitalisimo_snippet', 'digitalisimo_index', 'digitalisimo_schema' ) as $col ) { ob_start(); do_action( 'manage_post_posts_custom_column', $col, $row->ID ); $out[ $row->ID ][ $col ] = ob_get_clean(); }
	return array( $out, $GLOBALS['queries'] );
};
list( , $q10 ) = $build( 10 );
list( $out, $q50 ) = $build( 50 );
check( $q50 === $q10 && $q50 <= 5, "Sin consultas por fila: {$q10} con 10 filas y {$q50} con 50." );
check( false !== strpos( $out[1]['digitalisimo_keyword'], '<strong>plomero 1</strong>' ) && false !== strpos( $out[1]['digitalisimo_keyword'], 'fugas, drenajes' ), 'Principal en negrita y secundarias aparte: ' . $out[1]['digitalisimo_keyword'] );
check( false !== strpos( $out[3]['digitalisimo_keyword'], 'Compite' ) && false !== strpos( $out[3]['digitalisimo_keyword'], 'Plomero 3 (otra)' ) && false === strpos( $out[1]['digitalisimo_keyword'], 'Compite' ), 'Aviso de canibalización sólo donde el análisis del sitio la vio, con la otra página.' );
check( false === strpos( $out[7]['digitalisimo_keyword'], 'Compite' ), 'Un grupo informativo del análisis del sitio (productos parecidos, sin 301) no es «Compite».' );
check( false !== strpos( strip_tags( $out[1]['digitalisimo_score'] ), 'SEO 85/100' ) && false !== strpos( strip_tags( $out[1]['digitalisimo_score'] ), 'Lectura 45/100' ) && false !== strpos( $out[1]['digitalisimo_score'], 'digitalisimo-seo-inline' ), 'Puntuaciones guardadas y los datos de la edición rápida: ' . $out[1]['digitalisimo_score'] );

// Valores de una fila concreta.
$GLOBALS['meta'][2] = array( 'digitalisimo_seo_title' => 'Plomero urgente', 'digitalisimo_seo_description' => str_repeat( 'Reparamos fugas en Monterrey las 24 horas. ', 5 ), 'digitalisimo_seo_noindex' => '1', 'digitalisimo_seo_nofollow' => '1', 'digitalisimo_seo_canonical' => 'https://otro.test/x/' );
$GLOBALS['meta'][4] = array();
$GLOBALS['posts'][5] = new WP_Post( array( 'ID' => 5, 'post_title' => 'Página de servicios', 'post_type' => 'page' ) );
$GLOBALS['meta'][5] = array( 'digitalisimo_seo_pillar' => 'on', 'digitalisimo_seo_description' => str_repeat( 'Plomería profesional para casas y negocios de toda la ciudad. ', 2 ) );
$cell = function( $col, $id ) { ob_start(); do_action( 'manage_post_posts_custom_column', $col, $id ); return ob_get_clean(); };
$s = $cell( 'digitalisimo_snippet', 2 );
check( false !== strpos( $s, 'Plomero urgente' ) && false !== strpos( $s, 'corto' ) && false !== strpos( $s, 'largo' ), 'Snippet: título corto y descripción larga, con su indicador: ' . $s );
$s = $cell( 'digitalisimo_snippet', 5 );
check( false !== strpos( $s, 'bien' ), 'Snippet: longitudes correctas: ' . $s );
$s = $cell( 'digitalisimo_snippet', 4 );
check( false !== strpos( $s, 'Lema del sitio.' ) && false !== strpos( $s, 'lema del sitio' ), 'Snippet: sin descripción propia ni texto, la efectiva es el lema del sitio y lo dice: ' . $s );
$s = $cell( 'digitalisimo_index', 2 );
check( false !== strpos( $s, 'noindex' ) && false !== strpos( $s, 'nofollow' ) && false !== strpos( $s, 'canonical' ) && false !== strpos( $s, 'otro.test' ), 'Indexación: noindex, nofollow y canonical propio: ' . $s );
check( false !== strpos( $cell( 'digitalisimo_index', 1 ), 'index' ) && false === strpos( $cell( 'digitalisimo_index', 1 ), 'noindex' ), 'Indexación: index.' );
check( false !== strpos( $cell( 'digitalisimo_schema', 1 ), 'Entrada de blog' ) && false !== strpos( $cell( 'digitalisimo_schema', 5 ), 'Página web' ), 'Schema: el tipo en español.' );
// Revisión: con Snippet y Schema ocultas en «Opciones de pantalla» no se calculan.
$GLOBALS['hidden_cols'] = array( 'digitalisimo_snippet', 'digitalisimo_schema' ); $C::reset();
$s = $cell( 'digitalisimo_snippet', 2 ) . $cell( 'digitalisimo_schema', 1 );
check( false === strpos( $s, 'Plomero urgente' ) && false === strpos( $s, 'Entrada de blog' ), 'Columnas ocultas: sin calcular título, descripción ni schema: ' . $s );
$GLOBALS['hidden_cols'] = array(); $C::reset();
check( false !== strpos( $cell( 'digitalisimo_score', 4 ), 'Sin analizar' ) && false !== strpos( $cell( 'digitalisimo_keyword', 4 ), 'Sin palabra clave' ), 'Sin datos: «Sin analizar» y «Sin palabra clave».' );
check( false !== strpos( $cell( 'digitalisimo_score', 1 ), 'is-inactive' ) || false !== strpos( $cell( 'digitalisimo_score', 1 ), 'digi-score-' ), 'Las puntuaciones llevan color.' );
check( 'Pilar' === $C::cluster_label( 5 ) && 'Guía de plomería' === $C::cluster_label( 1 ) && '' === $C::cluster_label( 4 ), 'Cluster: «Pilar» o el pilar al que pertenece.' );

// 4. Ordenar y filtrar.
$query = new class {
	public $vars = array( 'orderby' => 'digitalisimo_score' );
	public function get( $k ) { return $this->vars[ $k ] ?? ''; }
	public function set( $k, $v ) { $this->vars[ $k ] = $v; }
	public function is_main_query() { return true; }
};
$GLOBALS['pagenow'] = 'edit.php';
do_action( 'pre_get_posts', $query );
// Revisión: sin meta_query OR EXISTS/NOT EXISTS (une todas las metas); un solo LEFT JOIN con la clave en el ON.
check( empty( $query->vars['meta_query'] ), 'Ordenar no añade meta_query: ' . json_encode( $query->vars ) );
$clauses = apply_filters( 'posts_clauses', array( 'join' => '', 'orderby' => 'wp_posts.post_date DESC', 'where' => '', 'groupby' => '' ), $query );
check( false !== strpos( $clauses['join'], 'LEFT JOIN wp_postmeta' ) && false !== strpos( $clauses['join'], "meta_key = 'digitalisimo_seo_score'" ) && 1 === substr_count( $clauses['join'], 'JOIN' ), 'Un LEFT JOIN con la clave en el ON: ' . $clauses['join'] );
check( 0 === strpos( $clauses['orderby'], 'digisort.meta_value IS NULL' ) && false !== strpos( $clauses['orderby'], 'DESC' ), 'Sin dato al final y por puntuación: ' . $clauses['orderby'] );
$other = new class { public function get( $k ) { return ''; } public function is_main_query() { return true; } };
check( 'x' === apply_filters( 'posts_clauses', array( 'join' => 'x' ), $other )['join'], 'Otras consultas no cambian.' );
$b = 'Digitalisimo_Integrations_SEO_Bulk';
$choices = $b::filter_choices();
foreach ( array( 'no_keyword' => 'SEO: sin palabra clave', 'noindex' => 'SEO: con noindex', 'low_score' => 'SEO: puntuación baja', 'no_description' => 'SEO: sin descripción', 'not_analyzed' => 'SEO: sin analizar', 'low_readability' => 'SEO: lectura difícil', 'competing' => 'SEO: compite con otra página' ) as $key => $label ) check( isset( $choices[ $key ] ) && 0 === strpos( $choices[ $key ], $label ), "Filtro «{$label}»: " . ( $choices[ $key ] ?? 'falta' ) );
check( 'NOT EXISTS' === $b::filter_meta( 'not_analyzed' )[0]['compare'] && 'digitalisimo_seo_readability' === $b::filter_meta( 'low_readability' )[0]['key'], 'Sin analizar y lectura difícil consultan sus metas.' );
check( array( 3, 901 ) === $b::filter_ids( 'competing' ), 'Compite: los contenidos que el análisis del sitio marcó.' );

// 5. Edición rápida.
$_POST = array( 'digitalisimo_seo_quick_nonce' => 'ok-digitalisimo_seo_quick', 'digitalisimo_seo_quick' => array( 'seo_title' => 'Plomero en Monterrey 24 h', 'seo_description' => 'Fugas y drenajes con garantía.', 'keywords' => 'plomero en Monterrey, fugas' ) );
$GLOBALS['caps'] = false; $GLOBALS['meta'][1] = array();
$b::save( 1 );
check( ! isset( $GLOBALS['meta'][1]['digitalisimo_seo_title'] ), 'Sin permiso de editar, la edición rápida no guarda.' );
$GLOBALS['caps'] = true; $_POST['digitalisimo_seo_quick_nonce'] = 'otro';
$b::save( 1 );
check( ! isset( $GLOBALS['meta'][1]['digitalisimo_seo_title'] ), 'Con un nonce inválido no guarda.' );
$_POST['digitalisimo_seo_quick_nonce'] = 'ok-digitalisimo_seo_quick';
$b::save( 1 );
check( 'Plomero en Monterrey 24 h' === $GLOBALS['meta'][1]['digitalisimo_seo_title'] && 'Fugas y drenajes con garantía.' === $GLOBALS['meta'][1]['digitalisimo_seo_description'] && 'plomero en Monterrey, fugas' === $GLOBALS['meta'][1]['digitalisimo_seo_keywords'], 'La edición rápida guarda título, descripción y palabra clave.' );
ob_start(); $b::quick_box( 'digitalisimo_score', 'product' ); $box = ob_get_clean();
check( false !== strpos( $box, 'digitalisimo_seo_quick[seo_title]' ) && false !== strpos( $box, 'Palabra clave' ) && false !== strpos( $box, 'digitalisimo_seo_quick_nonce' ), 'La caja de edición rápida (también en productos) con su nonce y en español llano.' );
echo "Columnas SEO del listado: registradas, con valores, sin consultas por fila, ordenables, filtros y edición rápida.\n";
