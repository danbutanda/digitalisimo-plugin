<?php
defined( 'ABSPATH' ) || exit;

/**
 * Abilities de SEO para agentes de IA (RM15 de docs/SEO_RANKMATH_OBJECTIVE.md).
 *
 * Lectura (las de escritura están en `Digitalisimo_Integrations_SEO_Abilities_Write`): ninguna de éstas cambia nada. Cada una comprueba permisos por objeto
 * (`edit_post` del contenido o `manage_options` para lo del sitio) y nunca devuelve secretos ni
 * códigos de verificación. Sin la Abilities API de WordPress (6.9) no se registra nada.
 */
class Digitalisimo_Integrations_SEO_Abilities {
	const CATEGORY = 'digitalisimo-seo';

	public static function init() {
		if ( ! function_exists( 'wp_register_ability' ) ) return;
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
		add_filter( 'elementor/mcp/server/tools', array( __CLASS__, 'server_tools' ) );
	}

	/**
	 * `elementor/mcp/server/tools`: las abilities de SEO (lectura y escritura) también en el servidor MCP del sitio
	 * (`/wp-json/elementor/mcp`, el de DIGITALÍSIMO Elements), el que enseña «Mostrar el prompt para vincular»: acceso
	 * total sin interruptores (decisión del 2026-11-27). Cada una sigue comprobando los permisos del usuario.
	 */
	public static function server_tools( $tools ) {
		$tools = is_array( $tools ) ? $tools : array();
		foreach ( array_keys( self::definitions() ) as $name ) $tools[] = self::CATEGORY . '/' . $name;
		if ( class_exists( 'Digitalisimo_Integrations_SEO_Abilities_Write' ) ) foreach ( array_keys( Digitalisimo_Integrations_SEO_Abilities_Write::definitions() ) as $name ) $tools[] = self::CATEGORY . '/' . $name;
		// Ajustes globales (get-settings, update-settings y revert-settings, 2026-11-30).
		if ( class_exists( 'Digitalisimo_Integrations_SEO_Settings_Abilities' ) ) foreach ( array_keys( Digitalisimo_Integrations_SEO_Settings_Abilities::definitions() ) as $name ) $tools[] = self::CATEGORY . '/' . $name;
		return array_values( array_unique( $tools ) );
	}

	public static function register_category() {
		wp_register_ability_category( self::CATEGORY, array( 'label' => 'DIGITALÍSIMO SEO', 'description' => 'Datos SEO del sitio: metadatos, clústeres (pilar y pilar relacionado), análisis, schema, enlaces, redirecciones (leer, crear, cambiar, borrar y deshacer), 404, ajustes globales y estado de los archivos públicos.' ) );
	}

	private static function post_input() { return array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array( 'post_id' => array( 'type' => 'integer', 'description' => 'ID del contenido.' ) ), 'additionalProperties' => false ); }
	private static function search_input() { return array( 'type' => 'object', 'default' => array(), 'properties' => array( 'search' => array( 'type' => 'string', 'description' => 'Texto a buscar (opcional).' ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Máximo de filas (100 por defecto).' ) ), 'additionalProperties' => false ); }

	private static function clusters_input() {
		return array( 'type' => 'object', 'default' => array(), 'properties' => array(
			'page'      => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Página (1 por defecto).' ),
			'per_page'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Pilares por página (20 por defecto, 100 como máximo).' ),
			'pillar_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Sólo este contenido, con sus secundarios.' ),
		), 'additionalProperties' => false );
	}

	private static function redirections_input() {
		return array( 'type' => 'object', 'default' => array(), 'properties' => array(
			'page'     => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Página (1 por defecto).' ),
			'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Reglas por página (50 por defecto, 100 como máximo).' ),
			'id'       => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Sólo la regla con este id.' ),
			'search'   => array( 'type' => 'string', 'description' => 'Texto a buscar en el origen y en el destino.' ),
			'status'   => array( 'type' => 'string', 'enum' => array( 'active', 'inactive' ), 'description' => 'Sólo las activas o sólo las inactivas.' ),
			'code'     => array( 'type' => 'integer', 'enum' => array( 301, 302, 307, 410, 451 ), 'description' => 'Sólo las de este código.' ),
			'limit'    => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Igual que per_page (se conserva por compatibilidad; también con tope de 100).' ),
		), 'additionalProperties' => false );
	}

	/** Nombre => array( etiqueta, descripción, entrada, ejecutor, permiso ). Pura: la prueba la recorre sin registrar. */
	public static function definitions() {
		$post = array( __CLASS__, 'can_edit' );
		$site = array( __CLASS__, 'can_manage' );
		return array(
			'get-post-seo'     => array( 'Metadatos SEO de un contenido', 'Título y descripción efectivos (los que publica la página), canonical, robots, keywords, datos sociales, título de miga, categoría principal, tipo de schema, puntuación del análisis y clúster: pillar (si es pilar), related_pillar (id, título, URL, estado y si es pilar, o null), cluster_issue (null o missing, not_published, not_pillar, self o cycle), secondaries_count y las migas (breadcrumbs) que publica.', self::post_input(), array( __CLASS__, 'get_post_seo' ), $post ),
			'analyze-post'     => array( 'Análisis SEO de un contenido', 'Comprobaciones del análisis de contenido (keyword, longitudes, enlaces, párrafos, medios) con su estado y su explicación, y la puntuación. En español, la keyword se reconoce también en plural, en femenino y sin artículos ni preposiciones; además trae la legibilidad (readability: oraciones y párrafos largos, voz pasiva, palabras de transición, comienzos repetidos, subtítulos e índice de lectura Szigriszt-Pazos con la escala INFLESZ, con su propia puntuación) y cada keyword secundaria (secondary: en el texto, en subtítulos, densidad, que no compita con la principal ni sea la principal de otra página). Es una guía de redacción, no una garantía de posicionamiento. En una página hecha con el constructor analiza el texto de su diseño actual (content_source: design) y no el texto guardado de la página, que puede haber quedado atrás cuando el diseño se cambió por el MCP o la REST: stored_text lo dice (current, stale…) y refresh-content-text lo rehace; por eso su puntuación puede no coincidir con la guardada (score de get-post-seo) hasta rehacerlo.', self::post_input(), array( __CLASS__, 'analyze_post' ), $post ),
			'get-post-schema'  => array( 'Schema de un contenido', 'El @graph JSON-LD propio que publica el contenido.', self::post_input(), array( __CLASS__, 'get_post_schema' ), $post ),
			'get-post-links'   => array( 'Enlaces de un contenido', 'Recuentos de enlaces internos, externos y entrantes, y las páginas internas a las que enlaza.', self::post_input(), array( __CLASS__, 'get_post_links' ), $post ),
			'get-link-report'  => array( 'Informe de enlaces internos', 'Páginas huérfanas (sin enlaces entrantes) y contenidos secundarios que no enlazan a su pilar.', array( 'type' => 'object', 'default' => array(), 'properties' => array(), 'additionalProperties' => false ), array( __CLASS__, 'get_link_report' ), $site ),
			'get-redirections' => array( 'Redirecciones', 'Reglas de redirección del sitio por páginas, de la más nueva a la más antigua: id, origen, comparación, destino, código, estado (active o inactive), visitas y fechas en UTC, sin recortar nada. Responde total y pages: pide page 2, 3… para ver el resto. Filtros opcionales: id, search (busca en el origen y en el destino), status y code. Para cambiar una regla, update-redirection con su id.', self::redirections_input(), array( __CLASS__, 'get_redirections' ), $site ),
			'get-404-log'      => array( 'Registro de 404', 'URLs que respondieron 404 con sus visitas y la última procedencia, de la más visitada a la menos.', self::search_input(), array( __CLASS__, 'get_404_log' ), $site ),
			'get-clusters'     => array( 'Clústeres de contenido', 'Pilares del sitio por páginas (por título), cada uno con su pilar relacionado (si cuelga de un pilar general), su problema (issue: null o missing, not_published, not_pillar, self o cycle) y sus contenidos secundarios (los que lo tienen como pilar relacionado; hasta 100, con secondaries_total): id, título, URL, tipo, estado y si es pilar. Responde total y pages. Con pillar_id, sólo ese contenido. En la página 1 sin pillar_id, issues lista los contenidos cuyo pilar relacionado no vale. Para cambiarlo: update-post-seo con pillar y related_pillar.', self::clusters_input(), array( __CLASS__, 'get_clusters' ), $site ),
			'get-site-status'  => array( 'Estado SEO del sitio', 'Sitemaps, robots.txt, llms.txt, buscadores verificados (sin sus códigos), redirecciones (el mismo total que get-redirections, con cuántas están activas e inactivas), registro de 404, estado del importador de Rank Math y avisos de marca (imágenes y logo rotos, en otro dominio o de demo; datos del negocio y plantillas de título por revisar).', array( 'type' => 'object', 'default' => array(), 'properties' => array(), 'additionalProperties' => false ), array( __CLASS__, 'get_site_status' ), $site ),
		);
	}

	public static function register() {
		foreach ( self::definitions() as $name => $d ) {
			wp_register_ability( self::CATEGORY . '/' . $name, array(
				'label'               => $d[0],
				'description'         => $d[1],
				'category'            => self::CATEGORY,
				'input_schema'        => $d[2],
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => $d[3],
				'permission_callback' => $d[4],
				'meta'                => array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ), 'mcp' => array( 'public' => true ) ),
			) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Permisos.                                                            */
	/* ------------------------------------------------------------------ */

	public static function can_manage() { return current_user_can( 'manage_options' ); }
	public static function can_edit( $input = array() ) { $id = absint( is_array( $input ) ? ( $input['post_id'] ?? 0 ) : 0 ); return $id && current_user_can( 'edit_post', $id ); }

	private static function post( $input ) {
		$post = get_post( absint( $input['post_id'] ?? 0 ) );
		return $post && in_array( $post->post_status, array( 'publish', 'draft', 'pending', 'private', 'future' ), true ) && in_array( $post->post_type, Digitalisimo_Integrations_Editorial::content_types(), true ) ? $post : null;
	}
	private static function missing() { return new WP_Error( 'digitalisimo_seo_not_found', 'No hay un contenido con SEO con ese ID.' ); }

	/* ------------------------------------------------------------------ */
	/* Ejecutores.                                                          */
	/* ------------------------------------------------------------------ */

	public static function get_post_seo( $input ) {
		$post = self::post( $input );
		if ( ! $post ) return self::missing();
		$m       = function( $key ) use ( $post ) { return (string) get_post_meta( $post->ID, 'digitalisimo_seo_' . $key, true ); };
		$snippet = Digitalisimo_Integrations_SEO_Suite::snippet_for( $post );
		$taxonomy = Digitalisimo_Integrations_Breadcrumbs::taxonomy_for( $post->post_type );
		$primary  = $taxonomy ? Digitalisimo_Integrations_SEO_Variables::primary_term( $post->ID, $taxonomy ) : null;
		$score    = get_post_meta( $post->ID, Digitalisimo_Integrations_Content_Analysis::SCORE, true );
		return array(
			'post_id'          => $post->ID,
			'url'              => get_permalink( $post ),
			'status'           => $post->post_status,
			'title'            => $snippet['title'],
			'description'      => $snippet['description'],
			'canonical'        => $m( 'canonical' ) ?: get_permalink( $post ),
			'robots'           => array_keys( array_filter( array( 'noindex' => '1' === $m( 'noindex' ), 'nofollow' => '1' === $m( 'nofollow' ), 'noarchive' => '1' === $m( 'noarchive' ), 'noimageindex' => '1' === $m( 'noimageindex' ), 'nosnippet' => '1' === $m( 'nosnippet' ) ) ) ),
			'keywords'         => array_values( array_filter( array_map( 'trim', explode( ',', $m( 'keywords' ) ) ) ) ),
			'social'           => array( 'title' => $m( 'social_title' ), 'description' => $m( 'social_description' ), 'image' => $m( 'social_image' ) ),
			'breadcrumb_title' => $m( 'breadcrumb_title' ),
			'primary_term'     => $primary ? array( 'taxonomy' => $taxonomy, 'id' => (int) $primary->term_id, 'name' => $primary->name ) : null,
			'schema_type'      => Digitalisimo_Integrations_Schema_Graph::effective_choice( $post ) ?: Digitalisimo_Integrations_Schema_Graph::entity_type( $post ),
			'score'            => '' === $score ? null : (int) $score,
		) + ( class_exists( 'Digitalisimo_Integrations_SEO_Clusters' ) ? Digitalisimo_Integrations_SEO_Clusters::read( $post ) : array() );
	}

	/** Pilares con sus secundarios (Digitalisimo_Integrations_SEO_Clusters::clusters()). */
	public static function get_clusters( $input ) {
		if ( ! class_exists( 'Digitalisimo_Integrations_SEO_Clusters' ) ) return new WP_Error( 'digitalisimo_seo_cluster_unavailable', 'El módulo de clústeres no está disponible.' );
		return Digitalisimo_Integrations_SEO_Clusters::clusters( $input );
	}

	public static function analyze_post( $input ) {
		$post = self::post( $input );
		if ( ! $post ) return self::missing();
		// En una página del constructor se analiza el texto del diseño actual: `post_content` puede haber quedado atrás.
		$data   = Digitalisimo_Integrations_Content_Analysis::data_for( $post, true );
		$result = Digitalisimo_Integrations_Content_Analysis::analyze( $data );
		// Fase 3: legibilidad en español (con su puntuación, índice Szigriszt-Pazos y escala INFLESZ) y cada keyword secundaria.
		return array( 'post_id' => $post->ID, 'keyword' => Digitalisimo_Integrations_Content_Analysis::primary_keyword( $post->ID ), 'keywords' => Digitalisimo_Integrations_Content_Analysis::keywords( $post->ID ), 'score' => $result['score'], 'checks' => $result['checks'], 'language' => $result['language'], 'readability' => $result['readability'], 'secondary' => $result['secondary'], 'content_source' => (string) ( $data['source'] ?? 'stored' ), 'stored_text' => (string) ( $data['stored_text'] ?? '' ) );
	}

	public static function get_post_schema( $input ) {
		$post = self::post( $input );
		if ( ! $post ) return self::missing();
		list( $graph ) = Digitalisimo_Integrations_Schema_Graph::graph_for( Digitalisimo_Integrations_Schema_Graph::site(), Digitalisimo_Integrations_Schema_Graph::post_page( $post ), $post->ID );
		return array( 'post_id' => $post->ID, 'graph' => $graph );
	}

	public static function get_post_links( $input ) {
		global $wpdb;
		$post = self::post( $input );
		if ( ! $post ) return self::missing();
		$counts  = Digitalisimo_Integrations_Links::counts( array( $post->ID ) )[ $post->ID ];
		$targets = Digitalisimo_Integrations_Links::installed() ? array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT target_post_id FROM ' . Digitalisimo_Integrations_Links::table() . ' WHERE post_id = %d AND target_post_id > 0', $post->ID ) ) ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array( 'post_id' => $post->ID, 'counts' => $counts, 'links_to' => array_map( function( $id ) { return array( 'id' => $id, 'title' => get_the_title( $id ), 'url' => get_permalink( $id ) ); }, $targets ) );
	}

	public static function get_link_report() {
		$item = function( $id ) { return array( 'id' => (int) $id, 'title' => get_the_title( (int) $id ), 'url' => get_permalink( (int) $id ) ); };
		return array(
			'orphans'     => array_map( $item, Digitalisimo_Integrations_Links::orphans() ),
			'pillar_gaps' => array_map( function( $gap ) use ( $item ) { return array( 'post' => $item( $gap['post_id'] ), 'pillar' => $item( $gap['pillar'] ) ); }, Digitalisimo_Integrations_Links::pillar_gaps() ),
			'pending'     => count( Digitalisimo_Integrations_Links::backlog( 500 ) ),
		);
	}

	private static function limit( $input ) { return min( 200, max( 1, absint( $input['limit'] ?? 100 ) ) ); }

	/**
	 * Por páginas (como mucho 100 reglas) en lugar de una lista larga que el cliente recorta: total y pages dicen cuántas
	 * páginas pedir. Cada regla completa, sin recortar su origen ni su destino.
	 */
	public static function get_redirections( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		if ( ! self::can_manage() ) return new WP_Error( 'digitalisimo_seo_forbidden', 'Hace falta poder administrar el sitio (manage_options) para las redirecciones.', array( 'status' => 403 ) );
		$per  = min( 100, max( 1, absint( $input['per_page'] ?? ( $input['limit'] ?? 50 ) ) ) );
		$page = max( 1, absint( $input['page'] ?? 1 ) );
		if ( (int) get_option( Digitalisimo_Integrations_Redirections::DB_OPTION ) < 1 ) return array( 'total' => 0, 'pages' => 0, 'page' => $page, 'per_page' => $per, 'redirections' => array() );
		$found = Digitalisimo_Integrations_Redirections::list_rules( array(
			'id'       => absint( $input['id'] ?? 0 ),
			'search'   => sanitize_text_field( (string) ( $input['search'] ?? '' ) ),
			'status'   => (string) ( $input['status'] ?? '' ),
			'code'     => absint( $input['code'] ?? 0 ),
			'page'     => $page,
			'per_page' => $per,
		) );
		return array( 'total' => $found['total'], 'pages' => (int) ceil( $found['total'] / $per ), 'page' => $page, 'per_page' => $per, 'redirections' => array_map( array( 'Digitalisimo_Integrations_Redirections', 'view' ), $found['rows'] ) );
	}

	public static function get_404_log( $input = array() ) {
		global $wpdb;
		if ( (int) get_option( Digitalisimo_Integrations_404_Monitor::DB_OPTION ) < 1 ) return array( 'enabled' => (bool) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_404_enabled', 0 ), 'urls' => array() );
		$search = sanitize_text_field( (string) ( $input['search'] ?? '' ) );
		$where  = '' !== $search ? $wpdb->prepare( 'WHERE uri LIKE %s', '%' . $wpdb->esc_like( $search ) . '%' ) : '';
		// Sin user agent: no hace falta para decidir una redirección.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT uri, hits, first_seen, last_seen, referer FROM ' . Digitalisimo_Integrations_404_Monitor::table() . " $where ORDER BY hits DESC, last_seen DESC LIMIT %d", self::limit( $input ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array( 'enabled' => (bool) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_404_enabled', 0 ), 'urls' => array_map( function( $r ) { $r['hits'] = (int) $r['hits']; return $r; }, (array) $rows ) );
	}

	public static function get_site_status() {
		$job = Digitalisimo_Integrations_RankMath_Import::job();
		// El mismo total que get-redirections (activas e inactivas) y el desglose; antes salía el indicador del front.
		$redirections = Digitalisimo_Integrations_Redirections::counts();
		return array(
			'home'          => home_url( '/' ),
			'sitemap'       => array( 'enabled' => Digitalisimo_Integrations_Sitemap::enabled(), 'url' => Digitalisimo_Integrations_Sitemap::endpoint(), 'images' => (bool) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_sitemap_images', 1 ), 'news' => Digitalisimo_Integrations_Sitemap::news_enabled() ? Digitalisimo_Integrations_Sitemap::endpoint( Digitalisimo_Integrations_Sitemap::NEWS_FILE ) : null ),
			'robots_txt'    => Digitalisimo_Integrations_Robots::preview(),
			'llms_txt'      => (bool) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_ai_llms_enabled', 0 ),
			'verified_with' => array_values( array_map( function( $engine ) { return $engine[0]; }, array_filter( Digitalisimo_Integrations_Verification::engines(), function( $engine, $key ) { return '' !== Digitalisimo_Integrations_Verification::sanitize_code( Digitalisimo_Integrations_SEO_Resolver::option( $key, '' ) ); }, ARRAY_FILTER_USE_BOTH ) ) ),
			'redirections'  => $redirections['total'],
			'redirections_by_status' => array( 'active' => $redirections['active'], 'inactive' => $redirections['inactive'] ),
			'log_404'       => (bool) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_404_enabled', 0 ),
			// Imágenes y datos de marca por revisar (Brand_Check): lo mismo que avisa el escritorio.
			'brand_warnings' => Digitalisimo_Integrations_Brand_Check::warnings(),
			// Análisis del sitio (tandas B y C): errores (shortcodes y variables sin resolver, canonical roto) y avisos.
			'site_analysis' => Digitalisimo_Integrations_Site_Analysis::summary(),
			'rankmath'      => $job ? array( 'status' => $job['status'] ?? '', 'done' => $job['done'] ?? array(), 'notes' => array_map( function( $n ) { return (int) ( $n['count'] ?? 0 ); }, (array) ( $job['notes'] ?? array() ) ) ) : null,
		);
	}
}
