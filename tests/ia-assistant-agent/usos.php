<?php
/**
 * La base de datos de mentira donde se busca dónde se usa un archivo (Digitalisimo_AI_Content_Uses): contenido y extracto,
 * datos, ajustes, comentarios, categorías y perfiles, con el LIKE de MySQL (% y _ con su escape), y las fichas que
 * comparten archivos. Cuenta las consultas. Una consulta sin LIKE lo devuelve todo
 * (el recorrido de «sin usar»). Una consulta que no conoce, truena.
 */
class Fake_DB_Usos extends Fake_DB {
	public $postmeta = 'wp_postmeta'; public $comments = 'wp_comments'; public $termmeta = 'wp_termmeta'; public $term_taxonomy = 'wp_term_taxonomy'; public $usermeta = 'wp_usermeta';
	public $queries = 0; public $last_error = ''; public $db_down = false;
	public function esc_like( $t ) { return addcslashes( (string) $t, '_%\\' ); }
	public static function like( $value, $pattern ) {
		$re = '';
		for ( $i = 0, $n = strlen( $pattern ); $i < $n; $i++ ) {
			$c = $pattern[ $i ];
			if ( '\\' === $c && $i + 1 < $n ) { $re .= preg_quote( $pattern[ ++$i ], '/' ); continue; }
			$re .= '%' === $c ? '.*' : ( '_' === $c ? '.' : preg_quote( $c, '/' ) );
		}
		return (bool) preg_match( '/^' . $re . '$/si', (string) $value );
	}
	private static function args( $q ) { list( $sql, $args ) = is_array( $q ) ? $q : array( $q, array() ); return array( $sql, 1 === count( $args ) && is_array( $args[0] ?? null ) ? $args[0] : $args ); }
	public function get_col( $q ) {
		$this->queries++;
		list( $sql, $args ) = self::args( $q );
		if ( false === strpos( $sql, "meta_key = '_wp_attached_file' AND meta_value LIKE %s" ) ) throw new RuntimeException( 'Consulta que la prueba no conoce: ' . $sql );
		$out = array();
		foreach ( $GLOBALS['meta'] as $id => $all ) if ( (int) $id !== (int) $args[1] && isset( $all['_wp_attached_file'] ) && self::like( $all['_wp_attached_file'], $args[0] ) ) $out[] = (string) $id;
		return $out;
	}
	public function get_results( $q ) {
		$this->queries++;
		list( $sql, $args ) = self::args( $q );
		$limit = (int) array_pop( $args );
		$last  = (int) array_pop( $args );
		$raw   = function ( $v ) { return is_array( $v ) || is_object( $v ) ? serialize( $v ) : (string) $v; };
		$likes = array_values( array_filter( $args, function ( $a ) { return is_string( $a ) && false !== strpos( $a, '%' ); } ) );
		$equal = false !== strpos( $sql, '_value = %s' ) ? array_values( array_filter( $args, function ( $a ) { return is_string( $a ) && ctype_digit( $a ); } ) ) : array();
		$whole = false === strpos( $sql, 'LIKE %s' );
		$any   = function ( $v ) use ( $likes, $equal, $raw, $whole ) { $v = $raw( $v ); if ( $whole ) return '' !== $v; if ( in_array( $v, $equal, true ) ) return true; foreach ( $likes as $l ) if ( self::like( $v, $l ) ) return true; return false; };
		$rows  = array(); $n = 0;
		$this->last_error = $this->db_down ? 'No hay conexión' : '';
		if ( $this->db_down ) return array();
		if ( false !== strpos( $sql, 'FROM wp_postmeta m INNER JOIN wp_posts p' ) ) {
			foreach ( $GLOBALS['meta'] as $id => $all ) foreach ( $all as $k => $v ) { $n++; $type = $GLOBALS['posts'][ $id ]->post_type ?? null; if ( null !== $type && false === strpos( $sql, "'" . $type . "'" ) && false === strpos( $sql, "'" . $k . "'" ) && '' !== $raw( $v ) ) $rows[] = array( 'row_id' => $n, 'post_id' => $id, 'meta_key' => $k, 'meta_value' => $raw( $v ) ); }
		} else		if ( false !== strpos( $sql, 'FROM wp_posts WHERE' ) ) {
			foreach ( $GLOBALS['posts'] as $p ) if ( false === strpos( $sql, "'" . $p->post_type . "'" ) && ( $any( $p->post_content ?? '' ) || $any( $p->post_excerpt ?? '' ) ) ) $rows[] = array( 'row_id' => $p->ID, 'post_content' => $p->post_content ?? '', 'post_excerpt' => $p->post_excerpt ?? '' );
		} elseif ( false !== strpos( $sql, 'FROM wp_postmeta WHERE' ) ) {
			$own = (int) end( $args );
			foreach ( $GLOBALS['meta'] as $id => $all ) foreach ( $all as $k => $v ) { $n++; if ( (int) $id !== $own && false === strpos( $sql, "'" . $k . "'" ) && $any( $v ) ) $rows[] = array( 'row_id' => $n, 'post_id' => $id, 'meta_key' => $k, 'meta_value' => $raw( $v ) ); }
		} elseif ( false !== strpos( $sql, 'FROM wp_options WHERE' ) ) {
			$all_named = false !== strpos( $sql, "option_name LIKE 'widget" );
			foreach ( $GLOBALS['options'] as $k => $v ) { $n++; if ( 0 !== strpos( $k, 'digitalisimo_ai_' ) && false === strpos( $k, 'transient_' ) && ( $any( $v ) || ( $all_named && preg_match( '/^(widget_|theme_mods_)/', $k ) ) ) ) $rows[] = array( 'row_id' => $n, 'option_name' => $k, 'option_value' => $raw( $v ) ); }
		} elseif ( false !== strpos( $sql, 'FROM wp_comments WHERE' ) ) {
			foreach ( $GLOBALS['comments'] ?? array() as $c ) { $c = (array) $c; if ( $any( $c['comment_content'] ?? '' ) ) $rows[] = array( 'row_id' => $c['comment_ID'], 'comment_content' => $c['comment_content'] ); }
		} elseif ( false !== strpos( $sql, 'FROM wp_termmeta WHERE' ) ) {
			foreach ( $GLOBALS['termmeta'] ?? array() as $t => $all ) foreach ( $all as $k => $v ) { $n++; if ( $any( $v ) ) $rows[] = array( 'row_id' => $n, 'term_id' => $t, 'meta_key' => $k, 'meta_value' => $raw( $v ) ); }
		} elseif ( false !== strpos( $sql, 'FROM wp_term_taxonomy WHERE' ) ) {
			foreach ( $GLOBALS['terms'] ?? array() as $t ) if ( $any( $t->description ?? '' ) ) $rows[] = array( 'row_id' => $t->term_id, 'description' => $t->description );
		} elseif ( false !== strpos( $sql, 'FROM wp_usermeta WHERE' ) ) {
			foreach ( $GLOBALS['usermeta'] ?? array() as $uid => $all ) foreach ( (array) $all as $k => $v ) { $n++; if ( $any( $v ) ) $rows[] = array( 'row_id' => $n, 'user_id' => $uid, 'meta_key' => $k, 'meta_value' => $raw( $v ) ); }
		} else {
			throw new RuntimeException( 'Consulta que la prueba no conoce: ' . $sql );
		}
		$rows = array_values( array_filter( $rows, function ( $r ) use ( $last ) { return (int) $r['row_id'] > $last; } ) );
		usort( $rows, function ( $a, $b ) { return $a['row_id'] <=> $b['row_id']; } );
		return array_map( function ( $r ) { return (object) $r; }, array_slice( $rows, 0, $limit ) );
	}
}
if ( ! function_exists( 'get_term_meta' ) ) { function get_term_meta( $t, $k = '', $single = false ) { return $GLOBALS['termmeta'][ (int) $t ][ $k ] ?? ''; } }
if ( ! function_exists( 'get_user_meta' ) ) { function get_user_meta( $u, $k = '', $single = false ) { return $GLOBALS['usermeta'][ (int) $u ][ $k ] ?? ''; } }
$GLOBALS['wpdb'] = new Fake_DB_Usos();
