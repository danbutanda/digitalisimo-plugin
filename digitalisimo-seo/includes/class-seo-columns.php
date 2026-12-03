<?php
defined( 'ABSPATH' ) || exit;

/**
 * Columnas SEO de los listados del escritorio (entradas, páginas, productos y demás tipos públicos). Pedido del dueño
 * del 2026-12-03: en un sitio de 22 mil entradas migrado de Rank Math, «Opciones de pantalla» sólo ofrecía «Cluster»,
 * «Enlaces» y «Análisis», sin la palabra clave.
 *
 * Cada columna se puede activar o apagar en «Opciones de pantalla»; de fábrica se ven Palabra clave, Análisis e
 * Indexación (y Cluster, de Editorial), y Snippet, Schema y Enlaces quedan apagadas. Nada se calcula al listar: se
 * leen las metas ya guardadas (la puntuación SEO y la de legibilidad las guarda el análisis al publicar), precargadas
 * para todo el lote de la página en una consulta, y el análisis del sitio (canibalización) se lee una vez.
 */
class Digitalisimo_Integrations_SEO_Columns {
	const P = 'digitalisimo_seo_';
	const COLUMNS = array(
		'digitalisimo_keyword' => 'Palabra clave',
		'digitalisimo_score'   => 'Análisis',
		'digitalisimo_snippet' => 'Snippet',
		'digitalisimo_index'   => 'Indexación',
		'digitalisimo_schema'  => 'Schema',
	);
	/** Apagadas de fábrica (se activan en «Opciones de pantalla»). */
	const HIDDEN = array( 'digitalisimo_snippet', 'digitalisimo_schema', 'digitalisimo_links', 'digitalisimo_location' );
	const SORT = array( 'digitalisimo_score' => array( 'digitalisimo_seo_score', 'NUMERIC' ), 'digitalisimo_keyword' => array( 'digitalisimo_seo_keywords', 'CHAR' ) );
	const SCHEMA_LABELS = array( 'Article' => 'Artículo', 'BlogPosting' => 'Entrada de blog', 'NewsArticle' => 'Noticia', 'Service' => 'Servicio', 'Product' => 'Producto', 'FAQPage' => 'Preguntas frecuentes', 'LocalBusiness' => 'Negocio local', 'Person' => 'Persona', 'WebPage' => 'Página web' );

	/** Lo precargado para el lote de la página: post_id => IDs con los que compite. */
	private static $competing = null;
	/** Columnas que el usuario tiene ocultas en «Opciones de pantalla»: no se calculan. */
	private static $hidden_now = array();

	/** Engancha las columnas en cada tipo con SEO (lo llama `Content_Analysis::columns()` en admin_init). */
	public static function register( $types = null ) {
		foreach ( null === $types ? Digitalisimo_Integrations_Editorial::content_types() : (array) $types as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'columns' ) );
			add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'render' ), 10, 2 );
			add_filter( "manage_edit-{$type}_sortable_columns", array( __CLASS__, 'sortable' ) );
		}
		add_filter( 'default_hidden_columns', array( __CLASS__, 'hidden' ), 10, 2 );
		add_action( 'pre_get_posts', array( __CLASS__, 'orderby' ) );
		add_filter( 'posts_clauses', array( __CLASS__, 'clauses' ), 10, 2 );
	}

	/** Las columnas SEO, justo después del título. */
	public static function columns( $columns ) {
		$out = array();
		foreach ( (array) $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) $out += self::COLUMNS;
		}
		return $out + self::COLUMNS;
	}

	public static function hidden( $hidden, $screen ) {
		if ( ! is_object( $screen ) || 'edit' !== ( $screen->base ?? '' ) ) return $hidden;
		return array_values( array_unique( array_merge( (array) $hidden, self::HIDDEN ) ) );
	}

	public static function sortable( $columns ) { foreach ( array_keys( self::SORT ) as $key ) $columns[ $key ] = $key; return $columns; }

	/**
	 * Ordenar por una meta sin esconder las filas que no la tienen. Sin meta_query (un OR EXISTS/NOT EXISTS une todas
	 * las metas de cada contenido): sólo marca la consulta y `clauses()` añade un LEFT JOIN con la clave en el ON.
	 */
	public static function orderby( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || 'edit.php' !== ( $GLOBALS['pagenow'] ?? '' ) ) return;
		$sort = self::SORT[ (string) $query->get( 'orderby' ) ] ?? null;
		if ( ! $sort ) return;
		$query->set( 'digitalisimo_sort', array( $sort[0], $sort[1], 'ASC' === strtoupper( (string) $query->get( 'order' ) ) ? 'ASC' : 'DESC' ) );
		$query->set( 'orderby', 'none' );
	}

	/** Un LEFT JOIN a la meta de orden (clave en el ON) y las filas sin dato al final, en los dos sentidos. */
	public static function clauses( $clauses, $query ) {
		global $wpdb;
		$sort = is_object( $query ) && method_exists( $query, 'get' ) ? $query->get( 'digitalisimo_sort' ) : null;
		if ( ! is_array( $sort ) || 3 !== count( $sort ) || ! in_array( $sort[0], array_column( self::SORT, 0 ), true ) ) return $clauses;
		$order = 'ASC' === $sort[2] ? 'ASC' : 'DESC';
		$clauses['join']    = ( $clauses['join'] ?? '' ) . $wpdb->prepare( " LEFT JOIN {$wpdb->postmeta} digisort ON ( digisort.post_id = {$wpdb->posts}.ID AND digisort.meta_key = %s )", $sort[0] ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$clauses['orderby'] = 'digisort.meta_value IS NULL ASC, ' . ( 'NUMERIC' === $sort[1] ? 'CAST(digisort.meta_value AS SIGNED)' : 'digisort.meta_value' ) . " {$order}, {$wpdb->posts}.ID {$order}";
		if ( empty( $clauses['groupby'] ) ) $clauses['groupby'] = "{$wpdb->posts}.ID";
		return $clauses;
	}

	/** Para las pruebas: olvida lo precargado. */
	public static function reset() { self::$competing = null; self::$hidden_now = array(); }

	/**
	 * Una vez por página del listado: metas de todas las filas en una consulta (las de páginas jerárquicas ya vienen en
	 * caché sólo para las filas visibles: el resto no se toca), el análisis del sitio una vez y los títulos de las
	 * páginas con las que compiten en otra.
	 */
	private static function prime() {
		if ( null !== self::$competing ) return;
		self::$competing = array();
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		self::$hidden_now = $screen && function_exists( 'get_hidden_columns' ) ? array_flip( (array) get_hidden_columns( $screen ) ) : array();
		global $wp_query;
		$ids = array();
		foreach ( (array) ( $wp_query->posts ?? array() ) as $row ) { $id = is_object( $row ) ? (int) $row->ID : (int) $row; if ( $id ) $ids[] = $id; }
		// Con páginas (tipos jerárquicos) el listado trae todos los IDs sin metadatos (`id=>parent`, no WP_Post) y
		// WordPress precarga sólo las filas visibles: leer aquí las metas de todas sería una consulta enorme.
		$hierarchical = $ids && ! ( reset( $wp_query->posts ) instanceof WP_Post );
		if ( $ids && ! $hierarchical && function_exists( 'update_meta_cache' ) ) update_meta_cache( 'post', $ids );
		if ( ! class_exists( 'Digitalisimo_Integrations_Site_Analysis' ) ) return;
		$r      = Digitalisimo_Integrations_Site_Analysis::results();
		$groups = array_merge( (array) ( $r['same_kw'] ?? array() ), (array) ( $r['clusters'] ?? array() ) );
		$listed = array_flip( $ids );
		$others = array();
		foreach ( $groups as $group ) {
			if ( ! empty( $group['inform'] ) ) continue; // Productos con texto parecido: sólo se informan, no compiten.
			$members = array_map( 'intval', (array) ( $group['ids'] ?? array() ) );
			foreach ( $members as $id ) {
				if ( ! isset( $listed[ $id ] ) ) continue;
				foreach ( $members as $other ) if ( $other !== $id ) { self::$competing[ $id ][ $other ] = $other; $others[ $other ] = $other; }
			}
		}
		if ( $others && function_exists( '_prime_post_caches' ) ) _prime_post_caches( array_values( $others ), false, false );
	}

	/** IDs de los contenidos que el último análisis del sitio marcó como en competencia (filtro «compite»). */
	public static function competing_ids() {
		if ( ! class_exists( 'Digitalisimo_Integrations_Site_Analysis' ) ) return array();
		$r   = Digitalisimo_Integrations_Site_Analysis::results();
		$ids = array();
		foreach ( array_merge( (array) ( $r['same_kw'] ?? array() ), (array) ( $r['clusters'] ?? array() ) ) as $group ) if ( empty( $group['inform'] ) ) foreach ( (array) ( $group['ids'] ?? array() ) as $id ) $ids[ (int) $id ] = (int) $id;
		return array_values( $ids );
	}

	private static function m( $id, $key ) { return (string) get_post_meta( $id, self::P . $key, true ); }
	private static function muted( $text ) { return '<span style="color:#646970">' . esc_html( $text ) . '</span>'; }

	/** Bien, corto o largo según el rango recomendado. */
	public static function length_state( $length, $min, $max ) { return $length < $min ? 'corto' : ( $length > $max ? 'largo' : 'bien' ); }
	private static function length( $text ) { return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text ); }
	private static function cut( $text, $max ) { $text = trim( wp_strip_all_tags( (string) $text ) ); return self::length( $text ) > $max ? rtrim( function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max - 1, 'UTF-8' ) : substr( $text, 0, $max - 1 ) ) . '…' : $text; }
	private static function state_html( $length, $min, $max ) {
		$state = self::length_state( $length, $min, $max );
		$color = 'bien' === $state ? '#008a20' : '#b26200';
		return ' <span style="color:' . $color . '" title="' . esc_attr( sprintf( '%d caracteres; lo ideal son %d–%d', $length, $min, $max ) ) . '">(' . esc_html( $length . ', ' . $state ) . ')</span>';
	}

	/** «Pilar» si es contenido pilar; si no, el pilar al que pertenece; '' si ninguno. */
	public static function cluster_label( $id ) {
		if ( 'on' === self::m( $id, 'pillar' ) ) return 'Pilar';
		$pillar = absint( get_post_meta( $id, '_related_pillar', true ) );
		$post   = $pillar && $pillar !== (int) $id ? get_post( $pillar ) : null;
		return $post ? (string) $post->post_title : '';
	}

	public static function render( $column, $post_id ) {
		if ( ! isset( self::COLUMNS[ $column ] ) ) return;
		self::prime();
		$id = (int) $post_id;
		// Snippet y Schema cuestan (plantillas, resumen del contenido, schema): ocultas, no se calculan.
		if ( in_array( $column, array( 'digitalisimo_snippet', 'digitalisimo_schema' ), true ) && isset( self::$hidden_now[ $column ] ) ) { echo self::muted( 'Actualiza la página para verla.' ); return; } // phpcs:ignore WordPress.Security.EscapeOutput
		switch ( $column ) {
			case 'digitalisimo_keyword':
				$all = array_values( array_filter( array_map( 'trim', explode( ',', self::m( $id, 'keywords' ) ) ) ) );
				if ( ! $all ) { echo self::muted( 'Sin palabra clave' ); return; } // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<strong>' . esc_html( $all[0] ) . '</strong>';
				if ( count( $all ) > 1 ) echo '<br>' . self::muted( implode( ', ', array_slice( $all, 1 ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				if ( ! empty( self::$competing[ $id ] ) ) {
					$titles = array_map( 'get_the_title', array_slice( array_values( self::$competing[ $id ] ), 0, 3 ) );
					echo '<br><span style="color:#b32d2e" title="' . esc_attr( 'Compite por la misma búsqueda con: ' . implode( ', ', $titles ) ) . '">⚠ Compite con ' . esc_html( implode( ', ', $titles ) ) . '</span>';
				}
				return;
			case 'digitalisimo_score':
				$score = self::m( $id, 'score' );
				$read  = (string) get_post_meta( $id, Digitalisimo_Integrations_Content_Analysis::READABILITY, true );
				if ( '' === $score ) echo self::muted( 'Sin analizar' ); // phpcs:ignore WordPress.Security.EscapeOutput
				else echo 'SEO ' . Digitalisimo_Integrations_Content_Analysis::badge( (int) $score ) . ( '' !== $read ? '<br>Lectura ' . Digitalisimo_Integrations_Content_Analysis::badge( (int) $read ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput -- marcado propio con enteros.
				echo Digitalisimo_Integrations_SEO_Bulk::row_data( $id ); // phpcs:ignore WordPress.Security.EscapeOutput -- atributos escapados.
				return;
			case 'digitalisimo_snippet':
				$post = get_post( $id );
				if ( ! $post ) return;
				$s = Digitalisimo_Integrations_SEO_Suite::snippet_for( $post );
				$t = trim( wp_strip_all_tags( (string) $s['title'] ) );
				$d = trim( wp_strip_all_tags( (string) $s['description'] ) );
				echo '<strong>' . esc_html( self::cut( $t, 70 ) ) . '</strong>' . self::state_html( self::length( $t ), 30, 60 ) . '<br>'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '' === $d ? self::muted( 'Sin descripción' ) : esc_html( self::cut( $d, 120 ) ) . self::state_html( self::length( $d ), 120, 160 ); // phpcs:ignore WordPress.Security.EscapeOutput
				// Sin descripción propia ni texto, la efectiva es el lema del sitio: la misma en muchas páginas.
				if ( '' !== $d && $d === trim( wp_strip_all_tags( (string) get_bloginfo( 'description' ) ) ) ) echo ' ' . self::muted( '(lema del sitio: se repite en otras páginas)' ); // phpcs:ignore WordPress.Security.EscapeOutput
				return;
			case 'digitalisimo_index':
				$noindex   = Digitalisimo_Integrations_SEO_Suite::post_noindex( $id );
				$canonical = self::m( $id, 'canonical' );
				echo $noindex ? '<span style="color:#b32d2e">noindex</span>' : '<span style="color:#008a20">index</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
				if ( '1' === self::m( $id, 'nofollow' ) ) echo ' · nofollow';
				if ( '' !== $canonical ) echo '<br><span title="' . esc_attr( 'Canonical propio: ' . $canonical ) . '">↗ canonical: ' . esc_html( self::cut( preg_replace( '#^https?://#', '', $canonical ), 40 ) ) . '</span>';
				return;
			case 'digitalisimo_schema':
				$post = get_post( $id );
				if ( ! $post ) return;
				$type = class_exists( 'Digitalisimo_Integrations_Schema_Graph' ) ? (string) Digitalisimo_Integrations_Schema_Graph::entity_type( $post ) : '';
				$type = '' === $type ? 'WebPage' : $type;
				echo esc_html( self::SCHEMA_LABELS[ $type ] ?? $type );
				return;
		}
	}
}
