<?php
defined( 'ABSPATH' ) || exit;

/**
 * Clústeres de contenido para el MCP (pedido del 2026-12-02 desde la conversación de Metricool): leer y validar el pilar
 * de cada contenido y vaciar las cachés que lo muestran. Las mismas metas que el editor: `digitalisimo_seo_pillar`
 * ('on' marca el pilar) y `_related_pillar` (id del pilar relacionado), que usan las migas, su BreadcrumbList, las
 * columnas y los shortcodes `[contenido_pilar]` y `[contenido_secundario]`.
 *
 * Reglas de `update-post-seo` (Digitalisimo_Integrations_SEO_Abilities_Write):
 *   - el pilar relacionado es un contenido con SEO de este sitio (los id son del sitio actual), publicado, que no es el
 *     propio contenido y que está marcado como pilar;
 *   - un pilar puede colgar de otro pilar (el pilar general de una ciudad, como en el mapa de Torreón del .mx), pero sin
 *     ciclos: subiendo por los pilares relacionados desde el nuevo nunca se llega al propio contenido;
 *   - no se desmarca un pilar que aún tiene secundarios: primero se les cambia o quita el pilar relacionado.
 */
class Digitalisimo_Integrations_SEO_Clusters {
	const PILLAR  = 'digitalisimo_seo_pillar';
	const RELATED = '_related_pillar';
	/** Estados que cuentan como contenido (sin papelera ni borradores automáticos). */
	const STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future' );
	/** Niveles que se suben buscando un ciclo. */
	const DEPTH = 50;
	/** Secundarios por pilar y problemas que lista get-clusters. */
	const LIST_MAX = 100;
	/** Contenidos con pilar relacionado que revisa issues() como mucho. */
	const SCAN_MAX = 1000;

	public static function is_pillar( $id ) { return 'on' === (string) get_post_meta( (int) $id, self::PILLAR, true ); }
	public static function related( $id ) { return absint( get_post_meta( (int) $id, self::RELATED, true ) ); }
	private static function types() { return Digitalisimo_Integrations_Editorial::content_types(); }

	/** El contenido con SEO de este sitio con ese id, o null. */
	public static function content( $id ) {
		$id   = absint( $id );
		$post = $id ? get_post( $id ) : null;
		return $post && in_array( $post->post_type, self::types(), true ) && in_array( $post->post_status, self::STATUSES, true ) ? $post : null;
	}

	/** Id, título, URL, tipo, estado y si es pilar; de uno que ya no existe, status «missing». */
	public static function item( $id ) {
		$post = self::content( $id );
		if ( ! $post ) return array( 'id' => absint( $id ), 'title' => '', 'url' => '', 'type' => '', 'status' => 'missing', 'pillar' => false );
		return array( 'id' => (int) $post->ID, 'title' => (string) get_the_title( $post->ID ), 'url' => (string) get_permalink( $post->ID ), 'type' => $post->post_type, 'status' => $post->post_status, 'pillar' => self::is_pillar( $post->ID ) );
	}

	/** Consulta de ids con tope: array( ids, total ). Total con found_posts (sin traer las filas). */
	private static function query( array $args, $per_page, $page = 1 ) {
		$query = new WP_Query( array( 'post_type' => self::types(), 'post_status' => self::STATUSES, 'fields' => 'ids', 'posts_per_page' => max( 1, (int) $per_page ), 'paged' => max( 1, (int) $page ), 'ignore_sticky_posts' => true, 'suppress_filters' => true, 'update_post_term_cache' => false ) + $args );
		return array( array_map( 'intval', (array) $query->posts ), (int) $query->found_posts );
	}

	/** Contenidos y metas de esos ids en caché de una vez (no una consulta por contenido al recorrerlos). */
	private static function prime( array $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( ! $ids ) return;
		if ( function_exists( '_prime_post_caches' ) ) _prime_post_caches( $ids, false, true );
		if ( function_exists( 'update_meta_cache' ) ) update_meta_cache( 'post', $ids );
	}

	private static function secondaries_args( $id ) { return array( 'meta_key' => self::RELATED, 'meta_value' => (string) (int) $id, 'post__not_in' => array( (int) $id ), 'orderby' => 'title', 'order' => 'ASC' ); }

	/** Ids de los contenidos que tienen a `$id` como pilar relacionado (sin él mismo), por título; como mucho `$limit`. */
	public static function secondaries( $id, $limit = self::LIST_MAX ) {
		$ids = get_posts( array( 'post_type' => self::types(), 'post_status' => self::STATUSES, 'posts_per_page' => max( 1, (int) $limit ), 'fields' => 'ids', 'no_found_rows' => true, 'suppress_filters' => true ) + self::secondaries_args( $id ) );
		return array_values( array_diff( array_map( 'intval', (array) $ids ), array( (int) $id ) ) );
	}

	/** Cuántos secundarios tiene `$id` (found_posts de una consulta de un resultado). */
	public static function count_secondaries( $id ) {
		list( , $total ) = self::query( self::secondaries_args( $id ), 1 );
		return $total;
	}

	/** «#id («título»)», con el título sólo si el usuario puede leer ese contenido. */
	private static function label( $id ) {
		$id    = (int) $id;
		$title = $id && current_user_can( 'read_post', $id ) ? (string) get_the_title( $id ) : '';
		return '#' . $id . ( '' !== $title ? ' («' . $title . '»)' : '' );
	}

	/**
	 * Null si `$related` puede ser el pilar relacionado de `$post_id`; si no, el error que lo explica.
	 *
	 * @return WP_Error|null
	 */
	public static function check_related( $post_id, $related ) {
		$post_id = (int) $post_id;
		$related = absint( $related );
		if ( $related === $post_id ) return new WP_Error( 'digitalisimo_seo_cluster_self', 'Un contenido no puede ser su propio pilar relacionado (' . self::label( $post_id ) . ').', array( 'status' => 400 ) );
		$pillar = $related ? get_post( $related ) : null;
		if ( ! $pillar || ! in_array( $pillar->post_type, self::types(), true ) || ! in_array( $pillar->post_status, self::STATUSES, true ) ) return new WP_Error( 'digitalisimo_seo_cluster_not_found', 'No hay en este sitio un contenido con SEO con el id ' . $related . ' para usarlo como pilar relacionado (no existe, está en la papelera o no es una página, entrada o producto). Los pilares están en get-clusters.', array( 'status' => 404 ) );
		if ( 'publish' !== $pillar->post_status ) return new WP_Error( 'digitalisimo_seo_cluster_not_published', 'El pilar relacionado ' . self::label( $related ) . ' no está publicado (estado: ' . $pillar->post_status . '). Publícalo o elige otro pilar.', array( 'status' => 400 ) );
		if ( ! self::is_pillar( $related ) ) return new WP_Error( 'digitalisimo_seo_cluster_not_pillar', self::label( $related ) . ' no está marcado como pilar. Márcalo antes con update-post-seo {"post_id": ' . $related . ', "pillar": true} o elige uno de get-clusters.', array( 'status' => 400 ) );
		$chain = array( $related );
		$seen  = array( $related => true );
		$next  = self::related( $related );
		for ( $i = 0; $next && $i < self::DEPTH; $i++ ) {
			if ( $next === $post_id ) {
				$chain[] = $post_id;
				return new WP_Error( 'digitalisimo_seo_cluster_cycle', 'Haría un ciclo de pilares: #' . $post_id . ' → #' . implode( ' → #', $chain ) . '. Un pilar no puede colgar de uno de los contenidos que cuelgan de él; cambia antes el pilar relacionado de ' . self::label( $related ) . '.', array( 'status' => 409, 'chain' => array_merge( array( $post_id ), $chain ) ) );
			}
			if ( isset( $seen[ $next ] ) ) break;   // Un ciclo viejo que no pasa por este contenido: no es asunto de este cambio.
			$seen[ $next ] = true;
			$chain[]       = $next;
			$next          = self::related( $next );
		}
		return null;
	}

	/** Null si `$post_id` puede dejar de ser pilar; si aún tiene secundarios, el error con sus ids. */
	public static function check_unmark( $post_id ) {
		list( $shown, $total ) = self::query( self::secondaries_args( $post_id ), 50 );
		if ( ! $total ) return null;
		return new WP_Error( 'digitalisimo_seo_cluster_has_secondaries', self::label( $post_id ) . ' sigue siendo el pilar relacionado de ' . $total . ' contenido(s) (#' . implode( ', #', $shown ) . ( $total > count( $shown ) ? ', …' : '' ) . '). No se cambió nada: primero ponles otro pilar relacionado (o 0 para quitarlo) con update-post-seo y después desmárcalo.', array( 'status' => 409, 'secondaries' => $shown, 'total' => $total ) );
	}

	/** Qué le pasa al pilar relacionado guardado de `$post_id`: null si nada; si no, missing, not_published, not_pillar, self o cycle. */
	public static function issue( $post_id ) {
		$related = self::related( $post_id );
		if ( ! $related ) return null;
		$error = self::check_related( $post_id, $related );
		if ( ! $error ) return null;
		$map = array( 'digitalisimo_seo_cluster_not_found' => 'missing', 'digitalisimo_seo_cluster_not_published' => 'not_published', 'digitalisimo_seo_cluster_not_pillar' => 'not_pillar', 'digitalisimo_seo_cluster_self' => 'self', 'digitalisimo_seo_cluster_cycle' => 'cycle' );
		return $map[ $error->get_error_code() ] ?? 'invalid';
	}

	/** Lo que añade get-post-seo: pilar, pilar relacionado, su problema, cuántos secundarios y las migas. */
	public static function read( $post ) {
		$id      = (int) $post->ID;
		$related = self::related( $id );
		$crumbs  = class_exists( 'Digitalisimo_Integrations_Breadcrumbs' ) ? Digitalisimo_Integrations_Breadcrumbs::for_post( $post ) : array();
		return array(
			'pillar'            => self::is_pillar( $id ),
			'related_pillar'    => $related ? self::item( $related ) : null,
			'cluster_issue'     => self::issue( $id ),
			'secondaries_count' => self::count_secondaries( $id ),
			'breadcrumbs'       => array_values( (array) $crumbs ),
		);
	}

	/** get-clusters: pilares por páginas (por título) con su pilar relacionado y sus secundarios; en la página 1, los problemas. */
	public static function clusters( $input ) {
		$input     = is_array( $input ) ? $input : array();
		$page      = max( 1, absint( $input['page'] ?? 1 ) );
		$per_page  = min( self::LIST_MAX, max( 1, absint( $input['per_page'] ?? 20 ) ) );
		$pillar_id = absint( $input['pillar_id'] ?? 0 );
		if ( $pillar_id ) {
			if ( ! self::content( $pillar_id ) ) return new WP_Error( 'digitalisimo_seo_not_found', 'No hay un contenido con SEO con el id ' . $pillar_id . '.', array( 'status' => 404 ) );
			$ids   = array( $pillar_id );
			$total = 1;
		} else {
			list( $ids, $total ) = self::query( array( 'meta_key' => self::PILLAR, 'meta_value' => 'on', 'orderby' => 'title', 'order' => 'ASC' ), $per_page, $page );
		}
		// Precarga: los pilares de la página, sus pilares relacionados y sus secundarios, antes de item() e issue().
		self::prime( $ids );
		$related = array();
		$lists   = array();
		foreach ( $ids as $id ) {
			$related[ $id ] = self::related( $id );
			$lists[ $id ]   = self::query( self::secondaries_args( $id ), self::LIST_MAX );
		}
		$secondary_ids = $lists ? array_merge( ...array_values( array_map( function ( $list ) { return $list[0]; }, $lists ) ) ) : array();
		self::prime( array_merge( array_values( $related ), $secondary_ids ) );
		$rows = array();
		foreach ( $ids as $id ) {
			$row                      = self::item( $id );
			$row['related_pillar']    = $related[ $id ] ? self::item( $related[ $id ] ) : null;
			$row['issue']             = self::issue( $id );
			$row['secondaries_total'] = $lists[ $id ][1];
			$row['secondaries']       = array_map( function ( $sid ) { return self::item( $sid ) + array( 'issue' => self::issue( $sid ) ); }, $lists[ $id ][0] );
			$rows[]                   = $row;
		}
		$out = array( 'total' => $total, 'page' => $page, 'per_page' => $per_page, 'pages' => max( 1, (int) ceil( $total / $per_page ) ), 'pillars' => $rows );
		if ( ! $pillar_id && 1 === $page ) $out['issues'] = self::issues();
		return $out;
	}

	/** Contenidos cuyo pilar relacionado no vale (hasta LIST_MAX, revisando hasta SCAN_MAX con pilar relacionado). */
	public static function issues() {
		$ids = array_map( 'intval', (array) get_posts( array( 'post_type' => self::types(), 'post_status' => self::STATUSES, 'posts_per_page' => self::SCAN_MAX, 'fields' => 'ids', 'no_found_rows' => true, 'suppress_filters' => true, 'meta_query' => array( array( 'key' => self::RELATED, 'compare' => 'EXISTS' ) ) ) ) );
		self::prime( $ids );
		$related = array();
		foreach ( $ids as $id ) $related[] = self::related( $id );
		self::prime( $related );
		$out = array();
		foreach ( $ids as $id ) {
			$issue = self::issue( $id );
			if ( null === $issue ) continue;
			$out[] = array( 'post_id' => $id, 'title' => (string) get_the_title( $id ), 'related_pillar' => self::related( $id ), 'issue' => $issue );
			if ( count( $out ) >= self::LIST_MAX ) break;
		}
		return $out;
	}

	/**
	 * Contenidos cuya página cambia con un cambio de clúster de `$post_id`: él (sus migas) y los pilares relacionados de
	 * antes y de ahora (su `[contenido_secundario]`). Sus secundarios no: sus migas nombran su título, que no cambia.
	 *
	 * @param array $changes Campo => array( anterior, nuevo ) de pillar y related_pillar.
	 */
	public static function affected( $post_id, array $changes ) {
		$ids = array( (int) $post_id );
		if ( isset( $changes['related_pillar'] ) ) foreach ( (array) $changes['related_pillar'] as $value ) $ids[] = absint( $value );
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Vacía la caché de objetos de esos contenidos y su caché de página en los plugins de caché conocidos, contenido por
	 * contenido (nunca la de todo el sitio). El <head> con las migas y su schema no se guarda en otra caché propia.
	 *
	 * @return array{posts:int[],page_cache:string[]}
	 */
	public static function purge( array $ids ) {
		$ids  = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		$done = array();
		foreach ( $ids as $id ) {
			if ( function_exists( 'clean_post_cache' ) ) clean_post_cache( $id );
			if ( function_exists( 'has_action' ) && has_action( 'litespeed_purge_post' ) ) { do_action( 'litespeed_purge_post', $id ); $done['litespeed'] = true; }
			foreach ( array( 'rocket_clean_post' => 'wp-rocket', 'w3tc_flush_post' => 'w3-total-cache', 'wp_cache_post_change' => 'wp-super-cache' ) as $fn => $name ) {
				if ( ! function_exists( $fn ) ) continue;
				try { $fn( $id ); $done[ $name ] = true; } catch ( \Throwable $e ) { continue; }
			}
			if ( function_exists( 'sg_cachepress_purge_cache' ) && ( $url = get_permalink( $id ) ) ) { try { sg_cachepress_purge_cache( $url ); $done['sg-optimizer'] = true; } catch ( \Throwable $e ) {} }
			if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'singleDeleteCache' ) ) { try { $GLOBALS['wp_fastest_cache']->singleDeleteCache( false, $id ); $done['wp-fastest-cache'] = true; } catch ( \Throwable $e ) {} }
		}
		if ( function_exists( 'do_action' ) ) do_action( 'digitalisimo_seo_cluster_purged', $ids, array_keys( $done ) );
		return array( 'posts' => $ids, 'page_cache' => array_keys( $done ) );
	}
}
