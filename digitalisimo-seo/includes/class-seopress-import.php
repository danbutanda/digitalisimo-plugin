<?php
defined( 'ABSPATH' ) || exit;

/**
 * Importador de SEOPress y SEOPress PRO (fase 2 de docs/fusion/seo-lo-mejor.md).
 *
 * Mismas reglas que el de Yoast (`Digitalisimo_Integrations_Yoast_Import`), con sus lecciones aplicadas desde el inicio:
 * lee metas y opciones directamente, así que funciona con SEOPress desactivado; corre en cola por lotes (cron, y desde la
 * pantalla si el cron no avanza) con cerrojo; guarda una huella por contenido y término para volver a importar sólo lo que
 * cambió; nunca pisa lo editado (un robots sólo cuenta como decisión del sitio si vale 1); con SEOPress desactivado no
 * trae ajustes, ni robots ni canonical de contenidos con datos de otro plugin SEO, y sus redirecciones entran inactivas;
 * lo que no se traduce con certeza entra inactivo y con nota, y ninguna redirección importada sale activa hacia otro host.
 *
 * SEOPress guarda «sí» como 'yes': `_seopress_robots_index` = 'yes' es noindex. Sus redirecciones son entradas del tipo
 * `seopress_404` con `_seopress_redirections_type`; las que no lo tienen son su registro de 404 y no se importan.
 *
 * Las funciones `map_*`, `translate_template()` y `map_redirection()` son puras: reciben los valores y devuelven qué
 * escribir, para que la prueba no necesite WordPress (`tests/seo-seopress-import.php`).
 */
class Digitalisimo_Integrations_SEOPress_Import {
	const JOB    = 'digitalisimo_seo_seopress_job';
	const LOCK   = 'digitalisimo_seo_seopress_lock';
	const HOOK   = 'digitalisimo_seo_seopress_batch';
	const BATCH  = 100;
	const BUDGET = 20;
	const PHASES = array( 'options', 'posts', 'terms', 'redirections', 'done' );
	const PREFIX = '_seopress_';
	/** Huella de las metas de SEOPress ya importadas de un contenido o término. */
	const DONE_META = '_digitalisimo_seo_seopress_done';
	/** Claves de las redirecciones ya importadas: volver a importar no recrea las que el dueño borró. */
	const KEYS = 'digitalisimo_seo_seopress_keys';
	const PLUGIN = 'wp-seopress/seopress.php';
	const PRO    = 'wp-seopress-pro/seopress-pro.php';
	/** Tipos propios de SEOPress: sus metas no son de un contenido del sitio. */
	const OWN_TYPES = array( 'seopress_404', 'seopress_bot', 'seopress_schemas', 'seopress_backlinks', 'seopress_rankings' );
	const OPTIONS = array( 'titles' => 'seopress_titles_option_name', 'social' => 'seopress_social_option_name', 'advanced' => 'seopress_advanced_option_name', 'pro' => 'seopress_pro_option_name', 'indexing' => 'seopress_instant_indexing_option_name', 'analytics' => 'seopress_google_analytics_option_name', 'sitemap' => 'seopress_xml_sitemap_option_name' );

	/** Variables de SEOPress (sin los %%) => las propias. */
	const VARIABLES = array(
		'title' => '%title%', 'post_title' => '%title%', 'archive_title' => '%title%', 'sitetitle' => '%sitename%', 'sitename' => '%sitename%',
		'tagline' => '%sitedesc%', 'sitedesc' => '%sitedesc%', 'sep' => '%sep%', 'excerpt' => '%excerpt%', 'post_excerpt' => '%excerpt%',
		'excerpt_only' => '%excerpt%', 'term_title' => '%term%', 'category_title' => '%term%', 'tag_title' => '%term%', '_category_title' => '%term%',
		'term_description' => '%description%', 'category_description' => '%description%', 'tag_description' => '%description%',
		'_category_description' => '%description%', 'page' => '%page%', 'current_pagination' => '%page%', 'pagenumber' => '%page%',
		'target_keyword' => '%focuskw%', 'focuskw' => '%focuskw%', 'post_category' => '%category%', 'category' => '%category%',
		'primary_category' => '%category%', 'post_tag' => '%tags%', 'tag' => '%tags%', 'cpt_plural' => '%pt_plural%', 'pt_plural' => '%pt_plural%',
		'post_author' => '%name%', 'name' => '%name%', 'author_bio' => '%user_description%', 'user_description' => '%user_description%',
		'post_date' => '%date%', 'date' => '%date%', 'post_modified_date' => '%modified%', 'modified' => '%modified%',
		'currentdate' => '%currentdate%', 'currentyear' => '%currentyear%', 'currentmonth' => '%currentmonth%', 'currentday' => '%currentdate(j)%',
		'currentmonth_num' => '%currentdate(n)%', 'currentmonth_short' => '%currentdate(M)%', 'search_keywords' => '%search_query%', 'searchphrase' => '%search_query%',
	);

	/** Robots de SEOPress (meta sin prefijo) => los propios. */
	const ROBOTS = array( 'robots_index' => 'noindex', 'robots_follow' => 'nofollow', 'robots_imageindex' => 'noimageindex', 'robots_snippet' => 'nosnippet', 'robots_archive' => 'noarchive' );

	/** Textos por defecto de SEOPress en inglés: no se importan sobre los propios en español. */
	const ENGLISH_DEFAULTS = array( 'Home', 'Search query for:', 'Search results for:', '404 - Page not found', 'Error 404', 'You are here:' );

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run_batch' ) );
		add_action( 'admin_post_digitalisimo_seo_seopress_import', array( __CLASS__, 'handle_start' ) );
		add_action( 'admin_post_digitalisimo_seo_seopress_import_network', array( __CLASS__, 'handle_network' ) );
	}

	/** Texto de cada nota del informe. */
	public static function note_labels() {
		return array(
			'title_vars'               => 'Títulos o descripciones con variables sin equivalente: se quitaron esas variables.',
			'twitter_differs'          => 'Contenidos con título, descripción o imagen de X distintos de los de Facebook: DIGITALÍSIMO usa un solo juego social (se importó el de Facebook).',
			'social_vars'              => 'Títulos o descripciones sociales con variables: no se importan (DIGITALÍSIMO usa el título y la descripción SEO).',
			'schema_manual'            => 'Contenidos con schemas manuales de SEOPress PRO: todavía no se importan; revísalos en el schema del contenido.',
			'schema_auto'              => 'Schemas automáticos de SEOPress PRO: todavía no se importan; créalos como plantillas en SEO → Schema.',
			'term_canonical'           => 'Términos con canonical propio: los términos aún no tienen canonical editable.',
			'term_social'              => 'Términos con datos sociales propios: los términos aún no los tienen.',
			'separator'                => 'Separador de títulos sin equivalente: se conservó el de Identidad.',
			'person'                   => 'El sitio representaba a una persona: revisa su nombre y su imagen en SEO → Identidad.',
			'type_noindex'             => 'Tipos de contenido que SEOPress ocultaba de Google: DIGITALÍSIMO SEO no tiene ese ajuste por tipo; marca noindex en cada contenido que deba seguir oculto.',
			'tax_noindex'              => 'Taxonomías o archivos de tipo que SEOPress ocultaba de Google: DIGITALÍSIMO SEO no tiene ese ajuste; marca noindex en cada categoría o etiqueta que deba seguir oculta.',
			'site_noindex'             => 'SEOPress ocultaba todo el sitio de Google: no se importa; si de verdad lo quieres, usa «Pedir a los motores de búsqueda que no indexen este sitio» en Ajustes → Lectura.',
			'other_verify'             => 'Códigos de verificación sin campo propio (Seznam o Facebook): pásalos a «Otras etiquetas» como nombre|código.',
			'indexnow_key'             => 'Clave IndexNow de SEOPress: no se copia; genera la propia en SEO → Indexación → IndexNow.',
			'local_business'           => 'Negocio local de SEOPress PRO: no se importa; revísalo en SEO → Local.',
			'fallback_404'             => 'SEOPress PRO enviaba las páginas no encontradas a otra dirección: no se importa; configúralo en SEO → Redirecciones si lo quieres.',
			'robots_file'              => 'robots.txt propio de SEOPress PRO: no se importa; pasa tus reglas a SEO → Robots.',
			'option_kept'              => 'Ajustes ya personalizados en DIGITALÍSIMO (se conservaron).',
			'option_inherited'         => 'Ajustes que este sitio hereda de la red: se conservó el de la red.',
			'options_stale'            => 'SEOPress está desactivado: sus ajustes pueden ser viejos y no se importó ninguno. Actívalo y vuelve a importar si son los vigentes.',
			'already_imported'         => 'Contenidos o términos ya importados cuyos datos de SEOPress no cambiaron: se omitieron (no se rellena lo que vaciaste después). Marca «Importar todo de nuevo» para repetirlos.',
			'robots_kept'              => 'Contenidos o términos con robots propios: se conservaron y no se importaron los de SEOPress que no coinciden.',
			'stale_skipped'            => 'Contenidos con datos de otro plugin SEO y SEOPress desactivado: sus robots y su canonical de SEOPress pueden ser viejos y no se importaron.',
			'redirect_invalid'         => 'Redirecciones con un origen, destino o código no válido (por ejemplo una expresión regular rota): no se importan.',
			'redirect_existing'        => 'Redirecciones ya importadas antes (se omitieron).',
			'redirect_repaired'        => 'Redirecciones guardadas por una importación que se cortó: se dieron por importadas y se volvieron a servir.',
			'redirect_origin_taken'    => 'Redirecciones con un origen que ya tiene otra regla en DIGITALÍSIMO: se conservó la existente.',
			'redirect_regex_review'    => 'Redirecciones con una expresión regular que no se pudo traducir con certeza: se importaron inactivas; revísalas en SEO → Redirecciones antes de activarlas.',
			'redirect_external_review' => 'Redirecciones hacia otro dominio: se importaron inactivas (ninguna redirección importada sale sola del sitio); actívalas en SEO → Redirecciones si siguen vigentes.',
			'redirect_disabled'        => 'Redirecciones desactivadas en SEOPress: se importaron inactivas.',
			'redirect_logged_in'       => 'Redirecciones sólo para usuarios conectados: DIGITALÍSIMO redirige a todos; se importaron inactivas.',
			'redirect_stale'           => 'SEOPress (o su módulo de redirecciones) está desactivado: sus redirecciones se importaron inactivas (tampoco las servía); actívalas si siguen vigentes.',
			'redirect_unpublished'     => 'Contenidos sin publicar con una redirección de SEOPress: no se importa hasta que se publiquen.',
			'redirect_network'         => 'Redirecciones de contenidos y términos importadas desde la red: impórtalas desde la pantalla de cada sitio.',
			'redirect_params'          => 'Redirecciones que en SEOPress sólo valían sin parámetros (o los quitaban): DIGITALÍSIMO también redirige la dirección con parámetros y los pasa al destino.',
			'log_404'                  => 'Registro de páginas no encontradas de SEOPress PRO: no se importa (DIGITALÍSIMO lleva el suyo en SEO → Monitor 404).',
		);
	}

	/* ------------------------------------------------------------------ */
	/* Funciones puras.                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Traduce una plantilla de SEOPress (`%%post_title%% %%sep%% %%sitetitle%%`) a las variables propias (`%title%`…).
	 * `%%_cf_campo%%` pasa a `%customfield(campo)%`.
	 *
	 * @return array{0:string,1:string[]} Texto traducido y variables quitadas por no tener equivalente.
	 */
	public static function translate_template( $template ) {
		return Digitalisimo_Integrations_Yoast_Import::translate_with( $template, self::VARIABLES, '_cf_' );
	}

	private static function text( array $values, $key ) { $value = $values[ $key ] ?? ''; return is_scalar( $value ) ? trim( (string) $value ) : ''; }
	/** «Sí» de SEOPress: 'yes' en metas y '1' en opciones. */
	private static function yes( $value ) { return is_scalar( $value ) && in_array( strtolower( trim( (string) $value ) ), array( 'yes', '1', 'on', 'true' ), true ); }

	/** Si una meta propia de robots vale 1 (o la lista antigua trae algo): una decisión del sitio. Las vacías no lo son. */
	private static function decided( array $current ) {
		foreach ( array( 'noindex', 'nofollow', 'noarchive', 'noimageindex', 'nosnippet' ) as $flag ) if ( isset( $current[ $flag ] ) && is_scalar( $current[ $flag ] ) && '1' === (string) $current[ $flag ] ) return true;
		return ( is_array( $current['robots'] ?? null ) && array_filter( $current['robots'] ) ) || ( is_string( $current['robots'] ?? null ) && '' !== trim( $current['robots'] ) );
	}

	/** Robots de SEOPress de un objeto y qué escribir: los importa si el sitio no decidió, o informa lo que no coincide. */
	private static function robots( array $s, array $current, $stale, array &$set, array &$notes ) {
		$robots = array();
		foreach ( self::ROBOTS as $from => $to ) if ( self::yes( $s[ self::PREFIX . $from ] ?? '' ) ) $robots[ $to ] = '1';
		if ( ! $robots ) return;
		if ( ! self::decided( $current ) ) {
			if ( $stale ) $notes[] = 'stale_skipped'; else $set += $robots;
			return;
		}
		foreach ( array_keys( $robots ) as $flag ) {
			$mine = is_scalar( $current[ $flag ] ?? '' ) ? (string) ( $current[ $flag ] ?? '' ) : '';
			if ( '1' !== $mine && ! ( 'noindex' === $flag && is_array( $current['robots'] ?? null ) && in_array( 'noindex', $current['robots'], true ) ) ) { $notes[] = 'robots_kept'; return; }
		}
	}

	/** Título y descripción con sus variables traducidas, sin pisar lo editado. */
	private static function titles( array $s, array $current, array &$set, array &$notes ) {
		foreach ( array( 'titles_title' => 'title', 'titles_desc' => 'description' ) as $from => $to ) {
			$value = self::text( $s, self::PREFIX . $from );
			if ( '' === $value || ( isset( $current[ $to ] ) && '' !== $current[ $to ] ) ) continue;
			list( $text, $unknown ) = self::translate_template( $value );
			if ( $unknown ) $notes[] = 'title_vars';
			if ( '' !== $text ) $set[ $to ] = $text;
		}
	}

	/** Redirección propia de un contenido o término (`_seopress_redirections_*`), o null. */
	private static function own_redirect( array $s ) {
		$to      = html_entity_decode( self::text( $s, self::PREFIX . 'redirections_value' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$enabled = self::yes( $s[ self::PREFIX . 'redirections_enabled' ] ?? '' );
		if ( '' === $to ) return null;
		return array( 'to' => $to, 'code' => (int) ( self::text( $s, self::PREFIX . 'redirections_type' ) ?: 301 ), 'enabled' => $enabled, 'logged' => self::text( $s, self::PREFIX . 'redirections_logged_status' ) );
	}

	/**
	 * Qué escribir en un contenido.
	 *
	 * @param array $s       Metas de SEOPress (clave completa `_seopress_*` => valor).
	 * @param array $current Metas actuales de DIGITALÍSIMO sin prefijo (ausente si la meta no existe).
	 * @param array $ctx     `keyword_max`; `post_type`; `stale`: SEOPress inactivo y el contenido con datos de otro plugin
	 *                       SEO, así que sus robots y su canonical pueden ser viejos y no se importan.
	 * @return array{set:array,notes:string[]} `set['_redirect']` es la redirección propia del contenido.
	 */
	public static function map_post( array $s, array $current, array $ctx = array() ) {
		$set   = array();
		$notes = array();
		$stale = ! empty( $ctx['stale'] );
		$get   = function( $key ) use ( $s ) { return self::text( $s, self::PREFIX . $key ); };
		$empty = function( $key ) use ( $current ) { return ! isset( $current[ $key ] ) || '' === $current[ $key ] || array() === $current[ $key ]; };
		self::titles( $s, $current, $set, $notes );
		if ( $empty( 'keywords' ) && '' !== $get( 'analysis_target_kw' ) ) {
			$list     = explode( ',', $get( 'analysis_target_kw' ) );
			$keywords = Digitalisimo_Integrations_Yoast_Import::focus_keywords( (string) array_shift( $list ), $list, $ctx['keyword_max'] ?? 5 );
			if ( '' !== $keywords ) $set['keywords'] = $keywords;
		}
		if ( '' !== $get( 'robots_canonical' ) && $empty( 'canonical' ) ) {
			if ( $stale ) $notes[] = 'stale_skipped'; else $set['canonical'] = $get( 'robots_canonical' );
		}
		self::robots( $s, $current, $stale, $set, $notes );
		if ( '' !== $get( 'robots_breadcrumbs' ) && $empty( 'breadcrumb_title' ) ) $set['breadcrumb_title'] = $get( 'robots_breadcrumbs' );
		// Categoría principal: la clave antigua es de `product_cat` en un producto y de `category` en lo demás; cada otra
		// taxonomía tiene la suya (`_seopress_robots_primary_term_<taxonomía>`).
		$primary = absint( $get( 'robots_primary_cat' ) );
		if ( $primary ) {
			$taxonomy = 'product' === ( $ctx['post_type'] ?? '' ) ? 'product_cat' : 'category';
			if ( $empty( 'primary_' . $taxonomy ) ) $set[ 'primary_' . $taxonomy ] = (string) $primary;
		}
		foreach ( $s as $key => $value ) {
			if ( 0 !== strpos( (string) $key, self::PREFIX . 'robots_primary_term_' ) || ! is_scalar( $value ) || ! absint( $value ) ) continue;
			$taxonomy = sanitize_key( substr( (string) $key, strlen( self::PREFIX . 'robots_primary_term_' ) ) );
			if ( '' !== $taxonomy && $empty( 'primary_' . $taxonomy ) && ! isset( $set[ 'primary_' . $taxonomy ] ) ) $set[ 'primary_' . $taxonomy ] = (string) absint( $value );
		}
		// Un solo juego social: el de Facebook, o el de X si no hay de Facebook.
		foreach ( array( 'title' => 'social_title', 'desc' => 'social_description', 'img' => 'social_image' ) as $from => $to ) {
			$facebook = $get( 'social_fb_' . $from );
			$x        = $get( 'social_twitter_' . $from );
			if ( '' !== $facebook && '' !== $x && $facebook !== $x ) $notes[] = 'twitter_differs';
			$value = '' !== $facebook ? $facebook : $x;
			if ( 'img' !== $from && false !== strpos( $value, '%%' ) ) { $notes[] = 'social_vars'; continue; }
			if ( '' !== $value && $empty( $to ) ) $set[ $to ] = $value;
		}
		$manual = $s[ self::PREFIX . 'pro_schemas_manual' ] ?? '';
		if ( ( '' !== $get( 'pro_rich_snippets_type' ) && 'none' !== $get( 'pro_rich_snippets_type' ) ) || ( is_array( $manual ) ? array_filter( $manual ) : '' !== trim( (string) $manual ) ) ) $notes[] = 'schema_manual';
		$redirect = self::own_redirect( $s );
		if ( $redirect ) $set['_redirect'] = $redirect;
		return array( 'set' => $set, 'notes' => array_values( array_unique( $notes ) ) );
	}

	/** Qué escribir en un término (sus metas viven en `termmeta` con las mismas claves); nunca pisa lo editado. */
	public static function map_term( array $s, array $current, array $ctx = array() ) {
		$set   = array();
		$notes = array();
		self::titles( $s, $current, $set, $notes );
		self::robots( $s, $current, ! empty( $ctx['stale'] ), $set, $notes );
		$crumb = self::text( $s, self::PREFIX . 'robots_breadcrumbs' );
		if ( '' !== $crumb && ( ! isset( $current['breadcrumb_title'] ) || '' === $current['breadcrumb_title'] ) ) $set['breadcrumb_title'] = $crumb;
		if ( '' !== self::text( $s, self::PREFIX . 'robots_canonical' ) ) $notes[] = 'term_canonical';
		foreach ( array( 'social_fb_title', 'social_fb_desc', 'social_fb_img', 'social_twitter_title', 'social_twitter_desc', 'social_twitter_img' ) as $key ) {
			if ( '' !== self::text( $s, self::PREFIX . $key ) ) { $notes[] = 'term_social'; break; }
		}
		$redirect = self::own_redirect( $s );
		if ( $redirect ) $set['_redirect'] = $redirect;
		return array( 'set' => $set, 'notes' => array_values( array_unique( $notes ) ) );
	}

	/**
	 * Qué ajustes del sitio escribir. Con SEOPress inactivo ninguno (pueden ser viejos); con SEOPress activo, un ajuste que el
	 * sitio no tiene se importa y uno guardado sólo se reemplaza si está en su valor por defecto.
	 *
	 * @param array $so       Opciones de SEOPress: titles, social, advanced, pro e indexing (ver OPTIONS).
	 * @param array $site     Opción del sitio de DIGITALÍSIMO.
	 * @param array $defaults Valores por defecto de DIGITALÍSIMO.
	 * @param array $ctx      `active`: SEOPress activo; `pro_active`: SEOPress PRO activo.
	 * @return array{set:array,notes:string[]}
	 */
	public static function map_options( array $so, array $site, array $defaults, array $ctx = array() ) {
		$t     = (array) ( $so['titles'] ?? array() );
		$s     = (array) ( $so['social'] ?? array() );
		$a     = (array) ( $so['advanced'] ?? array() );
		$p     = (array) ( $so['pro'] ?? array() );
		$i     = (array) ( $so['indexing'] ?? array() );
		$want  = array();
		$notes = array();
		$text  = function( array $values, $key ) { return self::text( $values, $key ); };
		$tpl   = function( $value ) use ( &$notes ) { list( $out, $unknown ) = self::translate_template( $value ); if ( $unknown ) $notes[] = 'title_vars'; return $out; };

		if ( isset( $t['seopress_titles_sep'] ) ) {
			$sep = trim( (string) $t['seopress_titles_sep'] );
			$choices = class_exists( 'Digitalisimo_Integrations_SEO_Suite' ) ? Digitalisimo_Integrations_SEO_Suite::separator_choices() : array( '|' => '|', '-' => '-', '–' => '–', '·' => '·' );
			if ( isset( $choices[ $sep ] ) ) $want['seo_separator'] = $sep; else $notes[] = 'separator';
		}
		foreach ( array( 'seopress_titles_home_site_title' => 'seo_title_home', 'seopress_titles_home_site_desc' => 'seo_description_home', 'seopress_titles_archives_author_title' => 'seo_title_author', 'seopress_titles_archives_author_desc' => 'seo_description_author' ) as $from => $to ) {
			if ( '' !== $text( $t, $from ) && '' !== ( $value = $tpl( $t[ $from ] ) ) ) $want[ $to ] = $value;
		}
		$types = array();
		$taxes = array();
		foreach ( (array) ( $t['seopress_titles_single_titles'] ?? array() ) as $type => $row ) {
			if ( ! is_array( $row ) || 'attachment' === $type ) continue;
			$type = sanitize_key( $type );
			if ( self::yes( $row['noindex'] ?? '' ) ) $notes[] = 'type_noindex';
			foreach ( array( 'title', 'description' ) as $field ) {
				if ( '' === $text( $row, $field ) || '' === ( $value = $tpl( $row[ $field ] ) ) ) continue;
				if ( in_array( $type, array( 'post', 'page' ), true ) ) $want[ ( 'title' === $field ? 'seo_title_' : 'seo_description_' ) . $type ] = $value;
				else $types[ $type ][ $field ] = $value;
			}
		}
		foreach ( (array) ( $t['seopress_titles_archive_titles'] ?? array() ) as $type => $row ) {
			if ( ! is_array( $row ) ) continue;
			$type = sanitize_key( $type );
			if ( self::yes( $row['noindex'] ?? '' ) ) $notes[] = 'tax_noindex';
			foreach ( array( 'title', 'description' ) as $field ) if ( '' !== $text( $row, $field ) && '' !== ( $value = $tpl( $row[ $field ] ) ) ) $types[ $type ][ 'archive_' . $field ] = $value;
		}
		foreach ( (array) ( $t['seopress_titles_tax_titles'] ?? array() ) as $tax => $row ) {
			if ( ! is_array( $row ) ) continue;
			$tax = sanitize_key( $tax );
			if ( self::yes( $row['noindex'] ?? '' ) ) $notes[] = 'tax_noindex';
			foreach ( array( 'title', 'description' ) as $field ) {
				if ( '' === $text( $row, $field ) || '' === ( $value = $tpl( $row[ $field ] ) ) ) continue;
				if ( 'category' === $tax ) $want[ ( 'title' === $field ? 'seo_title_' : 'seo_description_' ) . 'taxonomy' ] = $value;
				else $taxes[ $tax ][ $field ] = $value;
			}
		}
		if ( $types ) $want['_type_templates'] = $types;
		if ( $taxes ) $want['_tax_templates'] = $taxes;
		// Las casillas de SEOPress no se guardan cuando están apagadas: con la opción guardada, ausente es «no».
		if ( $t ) {
			foreach ( array( 'seopress_titles_archives_author_noindex' => 'noindex_authors', 'seopress_titles_archives_date_noindex' => 'noindex_date_archives', 'seopress_titles_archives_author_disable' => 'seo_disable_author_archives', 'seopress_titles_archives_date_disable' => 'seo_disable_date_archives' ) as $from => $to ) $want[ $to ] = self::yes( $t[ $from ] ?? '' ) ? 1 : 0;
			if ( self::yes( $t['seopress_titles_noindex'] ?? '' ) ) $notes[] = 'site_noindex';
		}

		if ( isset( $s['seopress_social_knowledge_type'] ) && in_array( $s['seopress_social_knowledge_type'], array( 'Organization', 'Person' ), true ) ) {
			$want['seo_organization_type'] = $s['seopress_social_knowledge_type'];
			if ( 'Person' === $s['seopress_social_knowledge_type'] ) $notes[] = 'person';
			else {
				if ( '' !== $text( $s, 'seopress_social_knowledge_name' ) ) $want['seo_organization_name'] = $text( $s, 'seopress_social_knowledge_name' );
				if ( '' !== $text( $s, 'seopress_social_knowledge_img' ) ) $want['seo_logo'] = $text( $s, 'seopress_social_knowledge_img' );
			}
		}
		if ( '' !== $text( $s, 'seopress_social_knowledge_email' ) ) $want['seo_organization_email'] = $text( $s, 'seopress_social_knowledge_email' );
		if ( '' !== $text( $s, 'seopress_social_facebook_img' ) ) $want['seo_default_image'] = $text( $s, 'seopress_social_facebook_img' );
		$size = $text( $s, 'seopress_social_twitter_card_img_size' );
		if ( in_array( $size, array( 'large', 'default' ), true ) ) $want['seo_twitter_card'] = 'large' === $size ? 'summary_large_image' : 'summary';
		$handle = ltrim( $text( $s, 'seopress_social_accounts_twitter' ), '@' );
		if ( preg_match( '#^https?://(?:www\.)?(?:twitter|x)\.com/([A-Za-z0-9_]+)#i', $handle, $m ) ) $handle = $m[1];
		$handle = preg_match( '/^[A-Za-z0-9_]{1,15}$/', $handle ) ? $handle : '';
		if ( '' !== $handle ) $want['seo_twitter_user'] = '@' . $handle;
		$profiles = array();
		foreach ( array( 'facebook', 'instagram', 'linkedin', 'pinterest', 'youtube' ) as $network ) $profiles[] = $text( $s, 'seopress_social_accounts_' . $network );
		foreach ( preg_split( '/[\r\n]+/', $text( $s, 'seopress_social_accounts_extra' ) ) as $url ) $profiles[] = trim( $url );
		if ( '' !== $handle ) $profiles[] = 'https://x.com/' . $handle;
		$profiles = array_values( array_unique( array_filter( $profiles, function( $url ) { return (bool) preg_match( '#^https?://#i', $url ); } ) ) );
		if ( $profiles ) $want['_profiles'] = $profiles;

		foreach ( array( 'google' => 'seo_verify_google', 'bing' => 'seo_verify_bing', 'yandex' => 'seo_verify_yandex', 'baidu' => 'seo_verify_baidu', 'pinterest' => 'seo_verify_pinterest' ) as $from => $to ) {
			if ( '' !== $text( $a, 'seopress_advanced_advanced_' . $from ) ) $want[ $to ] = $text( $a, 'seopress_advanced_advanced_' . $from );
		}
		if ( '' !== $text( $a, 'seopress_advanced_advanced_seznam' ) || '' !== $text( $a, 'seopress_advanced_advanced_facebook' ) ) $notes[] = 'other_verify';
		if ( $a ) {
			$want['seo_strip_category_base']  = self::yes( $a['seopress_advanced_advanced_category_url'] ?? '' ) ? 1 : 0;
			$want['seo_strip_product_cat_base'] = self::yes( $a['seopress_advanced_advanced_product_cat_url'] ?? '' ) ? 1 : 0;
			$want['seo_redirect_attachments'] = self::yes( $a['seopress_advanced_advanced_attachments'] ?? '' ) || self::yes( $a['seopress_advanced_advanced_attachments_file'] ?? '' ) ? 1 : 0;
		}

		// Migas de SEOPress PRO: sólo si PRO las publicaba (con PRO inactivo no hay migas que conservar).
		if ( ! empty( $ctx['pro_active'] ) && self::yes( $p['seopress_breadcrumbs_enable'] ?? '' ) ) {
			foreach ( array( 'seopress_breadcrumbs_separator' => 'seo_breadcrumbs_separator', 'seopress_breadcrumbs_i18n_home' => 'seo_breadcrumbs_home_label', 'seopress_breadcrumbs_i18n_search' => 'seo_breadcrumbs_search_format', 'seopress_breadcrumbs_i18n_404' => 'seo_breadcrumbs_404_label' ) as $from => $to ) {
				$value = trim( html_entity_decode( $text( $p, $from ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				if ( '' === $value || in_array( $value, self::ENGLISH_DEFAULTS, true ) ) continue;
				// SEOPress guarda un prefijo («Resultados de:»); el propio es un formato con %s.
				$want[ $to ] = 'seopress_breadcrumbs_i18n_search' === $from ? $value . ' %s' : $value;
			}
			$want['seo_breadcrumbs_blog_page'] = self::yes( $p['seopress_breadcrumbs_remove_blog_page'] ?? '' ) ? 0 : 1;
		}
		foreach ( $p as $key => $value ) if ( 0 === strpos( (string) $key, 'seopress_local_business_' ) && ( is_array( $value ) ? array_filter( $value ) : '' !== trim( (string) $value ) ) ) { $notes[] = 'local_business'; break; }
		if ( in_array( $text( $p, 'seopress_404_redirect_home' ), array( 'home', 'custom' ), true ) ) $notes[] = 'fallback_404';
		if ( self::yes( $p['seopress_robots_enable'] ?? '' ) && '' !== $text( $p, 'seopress_robots_file' ) ) $notes[] = 'robots_file';
		if ( '' !== $text( $i, 'seopress_instant_indexing_bing_api_key' ) ) $notes[] = 'indexnow_key';
		if ( ! empty( $ctx['schemas'] ) ) $notes[] = 'schema_auto';

		// Su GA4 (revisión crítica B3): pasa a la medición propia, que se calla mientras SEOPress lo siga publicando.
		$ga4 = self::ga4_from( (array) ( $so['analytics'] ?? array() ), (array) ( $ctx['toggles'] ?? array() ) );
		if ( '' !== $ga4 ) { $want['perf_ga4_id'] = $ga4; $want['perf_tracking_enabled'] = 1; }

		if ( empty( $ctx['active'] ) ) {
			if ( $want ) $notes[] = 'options_stale';
			return array( 'set' => array(), 'notes' => array_values( array_unique( $notes ) ) );
		}
		$set = array();
		foreach ( $want as $key => $value ) {
			if ( in_array( $key, array( '_profiles', '_type_templates', '_tax_templates' ), true ) ) { $set[ $key ] = $value; continue; }
			if ( ! array_key_exists( $key, $site ) ) { $set[ $key ] = $value; continue; }
			if ( (string) $site[ $key ] === (string) $value ) continue;
			if ( (string) $site[ $key ] !== (string) ( $defaults[ $key ] ?? '' ) ) { $notes[] = 'option_kept'; continue; }
			$set[ $key ] = $value;
		}
		return array( 'set' => $set, 'notes' => array_values( array_unique( $notes ) ) );
	}

	/**
	 * Si un destino es de otro dominio que el del sitio. Un destino con esquema cuyo host no se lee con certeza
	 * («https:///otro.test/x», «https:\\otro.test») lo abre el navegador como otro dominio: también es externo. Sólo una ruta
	 * del sitio («/x/») no lo es.
	 */
	public static function external( $to, $home_host ) {
		$to = (string) $to;
		if ( 0 === strpos( $to, '//' ) ) $to = 'https:' . $to; // Relativo al protocolo: se juzga por su host.
		if ( ! preg_match( '#^[a-z][a-z0-9+.-]*:#i', $to ) && 0 !== strpos( $to, '//' ) && 0 !== strpos( $to, '\\' ) ) return false;
		if ( ! preg_match( '#^https?://([^/?\#\\\\@]+)(?:[/?\#]|$)#i', $to, $m ) ) return true;
		$host = strtolower( (string) preg_replace( '/:\d+$/', '', $m[1] ) );
		return $host !== strtolower( (string) $home_host );
	}

	/**
	 * Destino de SEOPress listo para la tabla propia: los relativos se resuelven con la portada, sin la subcarpeta del sitio
	 * y con la barra final de los enlaces; un esquema que no es http(s) o `//otro` no es válido. '' si no es válido.
	 */
	private static function target( $to, $home_path, $slash, $home_host = '' ) {
		$to = trim( (string) $to );
		// «//sitio.test/x» es del propio dominio: una ruta del sitio. «//otro» sigue sin valer.
		if ( 0 === strpos( $to, '//' ) && '' !== (string) $home_host && ! self::external( $to, $home_host ) ) $to = (string) preg_replace( '#^//[^/?\#]*#', '', $to );
		if ( '' === $to || preg_match( '/[\x00-\x1F\x7F]/', $to ) ) return '';
		if ( preg_match( '#^https?://#i', $to ) ) return $to;
		if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $to ) || 0 === strpos( $to, '//' ) || 0 === strpos( $to, '\\' ) ) return '';
		$path = ltrim( $to, '/' );
		$base = trim( (string) $home_path, '/' );
		if ( '' !== $base && ( $path === $base || 0 === strpos( $path, $base . '/' ) ) ) $path = ltrim( (string) substr( $path, strlen( $base ) ), '/' );
		if ( $slash && '' !== $path && ! preg_match( '/[?#$]|\.[a-z0-9]{1,5}$/i', $path ) ) $path = rtrim( $path, '/' ) . '/';
		return '/' . $path;
	}

	/**
	 * Datos de una redirección de SEOPress PRO (`seopress_404`) para `Digitalisimo_Integrations_Redirections::save()`, o null.
	 *
	 * SEOPress compara sin distinguir mayúsculas (las exactas, por la base de datos; las regex, con la bandera `i`), así
	 * que todas entran «sin distinguir mayúsculas». Una regex se traduce como las de Yoast (`translate_regex()`, misma
	 * comparación con «/ruta?query»); si no es segura entra inactiva. Sólo entra activa si SEOPress la servía (activa, para
	 * todos o para visitantes, con el módulo encendido) y su destino es de este sitio; si no, inactiva con `_note`.
	 *
	 * @param array $row {id, origin, to, code, enabled, regex, logged, param, category}.
	 * @param array $ctx `home_path`, `home_host`, `slash`, `serving` (SEOPress PRO servía sus redirecciones).
	 */
	public static function map_redirection( array $row, array $ctx = array() ) {
		$code = (int) ( $row['code'] ?? 0 );
		if ( ! in_array( $code, array( 301, 302, 307, 410, 451 ), true ) ) return null;
		$origin = trim( html_entity_decode( (string) ( $row['origin'] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $origin || preg_match( '/[\x00-\x1F\x7F]/', $origin ) ) return null;
		$regex   = ! empty( $row['regex'] );
		$home    = (string) ( $ctx['home_path'] ?? '/' );
		$to      = html_entity_decode( trim( (string) ( $row['to'] ?? '' ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$certain = true;
		if ( in_array( $code, array( 410, 451 ), true ) ) $to = '';
		else {
			$to = self::target( $to, $home, ! empty( $ctx['slash'] ), (string) ( $ctx['home_host'] ?? '' ) );
			if ( '' === $to ) return null;
		}
		$pattern = $origin;
		if ( $regex ) list( $pattern, , $certain ) = Digitalisimo_Integrations_Yoast_Import::translate_regex( $origin, $to, $home );
		$logged = (string) ( $row['logged'] ?? '' );
		$note   = '';
		if ( ! $certain ) $note = 'redirect_regex_review';
		elseif ( '' !== $to && self::external( $to, $ctx['home_host'] ?? '' ) ) $note = 'redirect_external_review';
		// Una regex sin estado de sesión nunca la servía SEOPress (su consulta lo exige): cuenta como desactivada.
		elseif ( empty( $row['enabled'] ) || ( $regex && '' === $logged ) ) $note = 'redirect_disabled';
		elseif ( 'only_logged_in' === $logged ) $note = 'redirect_logged_in';
		elseif ( empty( $ctx['serving'] ) ) $note = 'redirect_stale';
		$data = array(
			'sources'     => array( array( 'pattern' => $pattern, 'comparison' => $regex ? 'regex' : 'exact', 'ignore' => 'case' ) ),
			'url_to'      => $to,
			'header_code' => $code,
			'status'      => '' === $note ? 'active' : 'inactive',
			'origin'      => 'seopress',
			'import_key'  => 'seopress:' . md5( ( $regex ? 'regex' : 'plain' ) . '|' . $origin ),
			'category'    => (string) ( $row['category'] ?? '' ),
		);
		if ( '' !== $note ) $data['_note'] = $note;
		// SEOPress: «exact_match» (o sin valor) sólo redirigía sin parámetros y «without_param» los quitaba; aquí la regla
		// también vale con parámetros y los pasa al destino. Sólo se informa: es más amplia, no distinta.
		$param = (string) ( $row['param'] ?? '' );
		if ( ! $regex && ( 'without_param' === $param || ( in_array( $param, array( '', 'exact_match' ), true ) && false === strpos( $origin, '?' ) ) ) ) $data['_info'] = 'redirect_params';
		return $data;
	}

	/**
	 * Estado de la redirección propia de un contenido o término (la sirve SEOPress sin PRO): activa sólo si estaba
	 * encendida, para todos o para visitantes, con SEOPress activo y hacia este sitio. '' o el código de la nota.
	 */
	public static function own_redirect_note( array $redirect, $active, $home_host ) {
		if ( self::external( $redirect['to'] ?? '', $home_host ) ) return 'redirect_external_review';
		if ( empty( $redirect['enabled'] ) ) return 'redirect_disabled';
		if ( 'only_logged_in' === ( $redirect['logged'] ?? '' ) ) return 'redirect_logged_in';
		return $active ? '' : 'redirect_stale';
	}

	/**
	 * Lo que dejaría de publicarse igual si se retira SEOPress ahora (fase 2b de docs/fusion/seo-lo-mejor.md): DIGITALÍSIMO
	 * Migración lo pregunta en cada sitio después de importar y, si algo cambiaría, deja SEOPress activo y lo dice. Vacío
	 * si SEOPress no está activo aquí o si DIGITALÍSIMO SEO ya publica lo mismo, con los valores efectivos (sitio → red →
	 * defecto). Cuentan las reglas de la lista de PRO que servía (activas, para todos o para visitantes, con el módulo
	 * encendido) y la redirección propia de cada contenido publicado y de cada término (la sirve SEOPress sin PRO).
	 *
	 * @return string[]
	 */
	public static function retire_gaps() {
		if ( ! self::active() ) return array();
		$ours = array();
		foreach ( array( 'seo_verify_google', 'seo_verify_bing', 'seo_verify_yandex', 'seo_verify_baidu', 'seo_verify_pinterest', 'seo_strip_category_base', 'seo_strip_product_cat_base' ) as $key ) $ours[ $key ] = Digitalisimo_Integrations_SEO_Resolver::option( $key, '' );
		foreach ( array( 'seo_redirect_enabled', 'enable_seo', 'sitemap_enabled', 'seo_breadcrumbs', 'perf_tracking_enabled' ) as $key ) $ours[ $key ] = Digitalisimo_Integrations_SEO_Resolver::option( $key, 'perf_tracking_enabled' === $key ? 0 : 1 );
		foreach ( array( 'noindex_authors', 'noindex_date_archives', 'seo_disable_author_archives', 'seo_disable_date_archives', 'seo_redirect_attachments' ) as $key ) $ours[ $key ] = Digitalisimo_Integrations_SEO_Resolver::option( $key, 0 );
		$ours['perf_ga4_id'] = Digitalisimo_Integrations_SEO_Resolver::option( 'perf_ga4_id', '' );
		$served  = 0;
		$missing = array();
		$started = microtime( true );
		global $wpdb;
		if ( self::serving() ) {
			$after = 0;
			do {
				// Sólo las reglas (con tipo), no el registro de 404, con sus metas en una consulta por lote (revisión crítica M6).
				$posts = (array) $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT p.ID, p.post_title FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s AND pm.meta_value <> '' WHERE p.post_type = %s AND p.post_status = 'publish' AND p.ID > %d ORDER BY p.ID ASC LIMIT %d", self::PREFIX . 'redirections_type', 'seopress_404', $after, 500 ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( $posts && function_exists( 'update_meta_cache' ) ) update_meta_cache( 'post', array_map( 'intval', array_column( $posts, 'ID' ) ) );
				$ctx   = array( 'home_path' => self::home_path(), 'home_host' => self::home_host(), 'slash' => '/' === substr( (string) get_option( 'permalink_structure' ), -1 ), 'serving' => true );
				if ( microtime( true ) - $started >= self::$retire_budget ) return array( 'la comprobación de sus redirecciones no se terminó en el tiempo de una petición: se queda activo para no perder ninguna; vuelve a pulsar Migrar' );
				foreach ( $posts as $post ) {
					$id    = (int) $post['ID'];
					$after = max( $after, $id );
					$row   = array( 'origin' => (string) $post['post_title'], 'to' => (string) get_post_meta( $id, self::PREFIX . 'redirections_value', true ), 'code' => (int) get_post_meta( $id, self::PREFIX . 'redirections_type', true ), 'enabled' => self::yes( get_post_meta( $id, self::PREFIX . 'redirections_enabled', true ) ), 'regex' => self::yes( get_post_meta( $id, self::PREFIX . 'redirections_enabled_regex', true ) ), 'logged' => (string) get_post_meta( $id, self::PREFIX . 'redirections_logged_status', true ) );
					// Sin tipo es el registro de 404; desactivada, sólo para conectados o regex sin estado de sesión no se servía.
					if ( ! $row['code'] || ! $row['enabled'] || 'only_logged_in' === $row['logged'] || ( $row['regex'] && '' === $row['logged'] ) ) continue;
					$data = self::map_redirection( $row, $ctx );
					if ( ! $data ) continue; // Sin destino válido tampoco la servía.
					$served++;
					if ( ! Digitalisimo_Integrations_Redirections::serves( $data['import_key'], $data['sources'][0], $data['url_to'] ) ) $missing[] = self::excerpt( $row['origin'] );
				}
			} while ( count( $posts ) >= 500 );
		}
		// Redirección propia de contenidos publicados y de términos: SEOPress la sirve sin PRO.
		$own = array(
			'post' => array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value = 'yes' AND p.post_status = 'publish' AND p.post_type NOT IN (" . self::own_types_sql() . ')', self::PREFIX . 'redirections_enabled' ) ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			'term' => array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key = %s AND meta_value = 'yes'", self::PREFIX . 'redirections_enabled' ) ) ),
		);
		foreach ( $own as $kind => $ids ) {
			foreach ( $ids as $id ) {
				$values   = 'post' === $kind ? array( 'enabled' => get_post_meta( $id, self::PREFIX . 'redirections_enabled', true ), 'to' => get_post_meta( $id, self::PREFIX . 'redirections_value', true ), 'logged' => get_post_meta( $id, self::PREFIX . 'redirections_logged_status', true ) ) : array( 'enabled' => get_term_meta( $id, self::PREFIX . 'redirections_enabled', true ), 'to' => get_term_meta( $id, self::PREFIX . 'redirections_value', true ), 'logged' => get_term_meta( $id, self::PREFIX . 'redirections_logged_status', true ) );
				if ( ! self::yes( $values['enabled'] ) || '' === trim( (string) $values['to'] ) || 'only_logged_in' === (string) $values['logged'] ) continue;
				if ( 'post' === $kind && 'publish' !== get_post_status( $id ) ) continue;
				$url = 'post' === $kind ? (string) get_permalink( $id ) : ( function_exists( 'get_term_link' ) ? get_term_link( (int) $id ) : '' );
				list( $path ) = is_string( $url ) && '' !== $url ? Digitalisimo_Integrations_Redirections::relative( $url, self::home_path() ) : array( '' );
				$served++;
				$to = self::target( (string) $values['to'], self::home_path(), '/' === substr( (string) get_option( 'permalink_structure' ), -1 ), self::home_host() );
				if ( ! Digitalisimo_Integrations_Redirections::serves( 'seopress-' . $kind . ':' . $id, array( 'pattern' => (string) $path, 'comparison' => 'exact' ), '' !== $to ? $to : null ) ) $missing[] = '' !== (string) $path ? self::excerpt( (string) $path ) : $kind . ' ' . $id;
			}
		}
		$so      = self::options_values();
		$toggles = (array) get_option( 'seopress_toggle', array() );
		$ids     = array( 'ga4' => Digitalisimo_Integrations_SEO_Resolver::option( 'perf_ga4_id', '' ) );
		$conflict = '' !== self::ga4_from( $so['analytics'], $toggles ) && class_exists( 'Digitalisimo_Integrations_Performance_Migration' ) ? (string) Digitalisimo_Integrations_Performance_Migration::tracking_conflict( array_filter( $ids ) ) : '';
		$used    = function () {
			global $wpdb;
			if ( ! isset( $wpdb->posts ) ) return false;
			$like = array();
			foreach ( array( '[seopress_breadcrumbs', '<!-- wp:wpseopress/breadcrumbs' ) as $needle ) $like[] = $wpdb->prepare( 'post_content LIKE %s', '%' . $wpdb->esc_like( $needle ) . '%' );
			return (bool) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status IN ('publish','private','future') AND ( " . implode( ' OR ', $like ) . ' ) LIMIT 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- partes preparadas arriba.
		};
		return self::retire_gaps_from( $so, $ours, array( 'served' => $served, 'missing' => $missing ), array( 'woo' => function_exists( 'WC' ) || self::plugin_active( 'woocommerce/woocommerce.php' ), 'toggles' => $toggles, 'tracking_conflict' => $conflict, 'breadcrumbs_used' => $used() ) );
	}

	/** Segundos para comprobar las redirecciones antes de retirar (las pruebas lo bajan a 0). */
	public static $retire_budget = 15;

	/**
	 * Parte pura de retire_gaps(). `$so`: opciones de SEOPress (options_values()); `$ours`: valores efectivos de
	 * DIGITALÍSIMO SEO; `$redirects`: `served` (cuántas servía) y `missing` (las que DIGITALÍSIMO SEO no sirve); `$ctx`:
	 * `woo` (WooCommerce activo). Seznam, Facebook, el negocio local o los schemas no cambian URL ni verificación de
	 * buscadores: van al informe.
	 *
	 * @return string[]
	 */
	public static function retire_gaps_from( array $so, array $ours, array $redirects, array $ctx = array() ) {
		$a    = (array) ( $so['advanced'] ?? array() );
		$code = function( $value ) { return class_exists( 'Digitalisimo_Integrations_Verification' ) ? Digitalisimo_Integrations_Verification::sanitize_code( $value ) : trim( is_scalar( $value ) ? (string) $value : '' ); };
		$gaps = array();
		$bad  = array();
		foreach ( array( 'Google' => 'google', 'Bing' => 'bing', 'Yandex' => 'yandex', 'Baidu' => 'baidu', 'Pinterest' => 'pinterest' ) as $label => $from ) {
			$theirs = $code( $a[ 'seopress_advanced_advanced_' . $from ] ?? '' );
			if ( '' !== $theirs && $theirs !== $code( $ours[ 'seo_verify_' . $from ] ?? '' ) ) $bad[] = $label;
		}
		if ( $bad ) $gaps[] = sprintf( 'su código de verificación de %s no es el que publicaría DIGITALÍSIMO SEO (este sitio tiene otro o lo hereda de la red)', implode( ', ', $bad ) );
		$strip = self::yes( $a['seopress_advanced_advanced_category_url'] ?? '' );
		if ( $strip !== (bool) (int) ( $ours['seo_strip_category_base'] ?? 0 ) ) $gaps[] = $strip ? 'SEOPress quita la base de las categorías y DIGITALÍSIMO SEO no la quitaría (este sitio o la red lo tienen así): sus URL cambiarían' : 'DIGITALÍSIMO SEO quitaría la base de las categorías y SEOPress no la quita (lo hereda de la red): sus URL cambiarían';
		$product = self::yes( $a['seopress_advanced_advanced_product_cat_url'] ?? '' );
		if ( ! empty( $ctx['woo'] ) && $product !== (bool) (int) ( $ours['seo_strip_product_cat_base'] ?? 0 ) ) $gaps[] = $product ? 'SEOPress quita la base de las categorías de productos y DIGITALÍSIMO SEO no la quitaría: sus URL cambiarían' : 'DIGITALÍSIMO SEO quitaría la base de las categorías de productos y SEOPress no la quita: sus URL cambiarían';
		$toggles = (array) ( $ctx['toggles'] ?? array() );
		// Revisión crítica: DIGITALÍSIMO SEO apagado dejaría el sitio sin SEO; sin su mapa, sin mapa.
		if ( array_key_exists( 'enable_seo', $ours ) && ! (int) $ours['enable_seo'] ) $gaps[] = 'DIGITALÍSIMO SEO está apagado en este sitio (Ajustes → SEO): al retirar SEOPress se quedaría sin títulos, descripciones, canonical ni robots';
		if ( array_key_exists( 'sitemap_enabled', $ours ) && ! (int) $ours['sitemap_enabled'] && '1' === (string) ( $toggles['toggle-xml-sitemap'] ?? '' ) && self::yes( ( (array) ( $so['sitemap'] ?? array() ) )['seopress_xml_sitemap_general_enable'] ?? '' ) ) $gaps[] = 'el mapa del sitio de DIGITALÍSIMO SEO está apagado y SEOPress publica el suyo';
		// Robots de los archivos y adjuntos (las casillas de SEOPress sin guardar son «no»).
		$t      = (array) ( $so['titles'] ?? array() );
		$want   = array();
		if ( $t ) {
			foreach ( array( 'seopress_titles_archives_author_noindex' => 'noindex_authors', 'seopress_titles_archives_date_noindex' => 'noindex_date_archives', 'seopress_titles_archives_author_disable' => 'seo_disable_author_archives', 'seopress_titles_archives_date_disable' => 'seo_disable_date_archives' ) as $from => $to ) $want[ $to ] = self::yes( $t[ $from ] ?? '' );
		}
		if ( $a ) $want['seo_redirect_attachments'] = self::yes( $a['seopress_advanced_advanced_attachments'] ?? '' ) || self::yes( $a['seopress_advanced_advanced_attachments_file'] ?? '' );
		$labels = array( 'noindex_authors' => 'los archivos de autores (noindex)', 'noindex_date_archives' => 'los archivos por fecha (noindex)', 'seo_disable_author_archives' => 'los archivos de autores (desactivados)', 'seo_disable_date_archives' => 'los archivos por fecha (desactivados)', 'seo_redirect_attachments' => 'los adjuntos (redirigidos a su contenido)' );
		$differ = array();
		foreach ( $want as $key => $value ) if ( array_key_exists( $key, $ours ) && $value !== (bool) (int) $ours[ $key ] ) $differ[] = $labels[ $key ];
		if ( $differ ) $gaps[] = sprintf( 'SEOPress trata distinto %s que DIGITALÍSIMO SEO (este sitio lo tiene editado o lo hereda de la red)', implode( ', ', $differ ) );
		// Su Google Analytics con algo que la medición propia no hace (revisión crítica 2, A1): se queda.
		$analytics = (array) ( $so['analytics'] ?? array() );
		if ( '1' === (string) ( $toggles['toggle-google-analytics'] ?? '' ) && '1' === (string) ( $analytics['seopress_google_analytics_enable'] ?? '' ) && '' !== trim( (string) ( $analytics['seopress_google_analytics_ga4'] ?? '' ) ) && ( $issues = self::analytics_issues( $analytics ) ) ) $gaps[] = sprintf( 'SEOPress publica Google Analytics con %s, que la medición de DIGITALÍSIMO SEO no hace igual', implode( ', ', $issues ) );
		// Su GA4 (revisión crítica B3): la medición propia tiene que publicar el mismo.
		$ga4 = self::ga4_from( $analytics, $toggles );
		if ( '' !== $ga4 ) {
			$conflict = (string) ( $ctx['tracking_conflict'] ?? '' );
			if ( empty( $ours['perf_tracking_enabled'] ) || strtoupper( trim( (string) ( $ours['perf_ga4_id'] ?? '' ) ) ) !== $ga4 ) $gaps[] = sprintf( 'SEOPress publica Google Analytics (%s) y la medición de DIGITALÍSIMO SEO no publicaría el mismo (SEO → Rendimiento → Medición)', $ga4 );
			elseif ( '' !== $conflict ) $gaps[] = sprintf( 'SEOPress publica Google Analytics (%s) y la medición de DIGITALÍSIMO SEO no saldría: %s', $ga4, $conflict );
		}
		if ( ! empty( $ctx['breadcrumbs_used'] ) && array_key_exists( 'seo_breadcrumbs', $ours ) && ! (int) $ours['seo_breadcrumbs'] ) $gaps[] = 'hay contenidos con las migas de SEOPress y las migas de DIGITALÍSIMO SEO están apagadas: no se pintarían';
		if ( ! empty( $redirects['served'] ) && empty( $ours['seo_redirect_enabled'] ) ) $gaps[] = 'las redirecciones de DIGITALÍSIMO SEO están apagadas (SEO → Redirecciones): las de SEOPress dejarían de funcionar';
		elseif ( ! empty( $redirects['missing'] ) ) {
			$n      = count( $redirects['missing'] );
			$gaps[] = sprintf( 1 === $n ? '%d redirección de SEOPress no quedó activa en DIGITALÍSIMO SEO (%s): revísala y actívala en SEO → Redirecciones' : '%d redirecciones de SEOPress no quedaron activas en DIGITALÍSIMO SEO (%s): revísalas y actívalas en SEO → Redirecciones', $n, implode( ', ', array_slice( array_map( 'strval', (array) $redirects['missing'] ), 0, 5 ) ) );
		}
		return $gaps;
	}

	/** Si la red debe encolar un sitio: con datos de SEOPress, y SEOPress activo o sin datos propios ni de otro plugin SEO (pura). */
	public static function should_queue( $any, $active, $own_data, $other_data ) {
		return (bool) $any && ( $active || ( ! $own_data && ! $other_data ) );
	}

	/** Si un trabajo en curso lleva cinco minutos sin avanzar (un corte a mitad de lote): se reprograma (pura). */
	public static function stalled( array $job, $now ) {
		return 'running' === ( $job['status'] ?? '' ) && (int) $now - (int) ( $job['tick'] ?? 0 ) > 5 * 60;
	}

	/** Tras cinco lotes seguidos sin avanzar (un fatal que se repite en el mismo elemento) el trabajo se detiene (pura). */
	public static function give_up( array $job ) { return (int) ( $job['stuck'] ?? 0 ) >= 5; }

	/** Huella de unas metas de SEOPress, sin lo que SEOPress recalcula solo (análisis, Search Console, PageSpeed…). */
	public static function fingerprint( array $values ) {
		foreach ( array_keys( $values ) as $key ) if ( preg_match( '/(analysis_data|content_analysis_api|search_console_analysis|gsc_inspect|page_speed|youtube_video_data|_404_redirect_date_request|_img_(attachment_id|width|height))/', (string) $key ) ) unset( $values[ $key ] );
		ksort( $values );
		return md5( serialize( $values ) );
	}

	/* ------------------------------------------------------------------ */
	/* Tarea por lotes.                                                     */
	/* ------------------------------------------------------------------ */

	private static function plugin_active( $plugin ) {
		if ( ! function_exists( 'get_option' ) ) return false;
		if ( in_array( $plugin, (array) get_option( 'active_plugins', array() ), true ) ) return true;
		return function_exists( 'is_multisite' ) && is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ $plugin ] );
	}

	/**
	 * Archivo activo con ese nombre en una carpeta que empieza así: SEOPress sigue siendo SEOPress en `wp-seopress-10/`
	 * (revisión crítica de la fase 2b; DIGITALÍSIMO Migración lo reconoce igual). '' si no hay.
	 */
	private static function active_file( $basename, $folder ) {
		if ( ! function_exists( 'get_option' ) ) return '';
		$files = (array) get_option( 'active_plugins', array() );
		if ( function_exists( 'is_multisite' ) && is_multisite() ) $files = array_merge( $files, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		foreach ( $files as $file ) {
			$file = (string) $file;
			if ( basename( $file ) === $basename && false !== strpos( $file, '/' ) && 0 === strpos( $file, $folder ) ) return $file;
		}
		return '';
	}

	/** Si SEOPress está activo en el sitio actual: sus datos son los vigentes. */
	public static function active() { return '' !== self::active_file( basename( self::PLUGIN ), dirname( self::PLUGIN ) ); }

	/** Lo mismo, con el nombre que pregunta DIGITALÍSIMO Migración (si Migrar lo ve activo y aquí no, no lo retira). */
	public static function source_active() { return self::active(); }

	/** Si SEOPress PRO está activo (en cualquier carpeta que empiece por la suya). */
	private static function pro_active() { return '' !== self::active_file( basename( self::PRO ), dirname( self::PRO ) ); }

	/** ¿Existe el término en este sitio? get_term() y, si su taxonomía no está registrada aquí (red), por SQL. */
	private static function term_here( $term_id ) {
		$term = get_term( $term_id );
		if ( $term && ! is_wp_error( $term ) ) return true;
		if ( ! is_wp_error( $term ) || 'invalid_taxonomy' !== $term->get_error_code() ) return false;
		global $wpdb;
		return isset( $wpdb->term_taxonomy ) && (bool) $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d LIMIT 1", (int) $term_id ) );
	}

	/**
	 * ¿Publica SEOPress analítica? Su módulo (interruptor `toggle-google-analytics`) con GA4, Matomo, Clarity o código
	 * propio. Pura.
	 */
	public static function serves_analytics_from( array $ga, array $toggles ) {
		if ( '1' !== (string) ( $toggles['toggle-google-analytics'] ?? '' ) ) return false;
		if ( '1' === (string) ( $ga['seopress_google_analytics_enable'] ?? '' ) && '' !== trim( (string) ( $ga['seopress_google_analytics_ga4'] ?? '' ) ) ) return true;
		foreach ( array( 'seopress_google_analytics_matomo_enable', 'seopress_google_analytics_clarity_enable' ) as $key ) if ( self::yes( $ga[ $key ] ?? '' ) ) return true;
		foreach ( array( 'seopress_google_analytics_other_tracking', 'seopress_google_analytics_other_tracking_body', 'seopress_google_analytics_other_tracking_footer' ) as $key ) if ( '' !== trim( (string) ( $ga[ $key ] ?? '' ) ) ) return true;
		return false;
	}

	/**
	 * Lo que su Google Analytics hace y la medición propia no (revisión crítica 2, A1): consentimiento, roles excluidos,
	 * eventos de tienda o de seguimiento, dimensiones, dominios enlazados o un ID que no es GA4 («G-…»). Vacío = el caso
	 * simple, el único que se importa y deja retirar SEOPress. Pura.
	 *
	 * @return string[]
	 */
	public static function analytics_issues( array $ga ) {
		$on     = static function ( $key ) use ( $ga ) { $v = $ga[ 'seopress_google_analytics_' . $key ] ?? ''; return is_array( $v ) ? (bool) array_filter( $v ) : ( '' !== trim( (string) $v ) && '0' !== trim( (string) $v ) ); };
		$issues = array();
		if ( $on( 'disable' ) || $on( 'half_disable' ) ) $issues[] = 'consentimiento de cookies';
		if ( $on( 'roles' ) ) $issues[] = 'roles excluidos';
		foreach ( array( 'purchases', 'add_to_cart', 'remove_from_cart', 'begin_checkout', 'view_product', 'view_item_list', 'select_item', 'not_found_tracking', 'download_tracking_enable', 'link_tracking_enable', 'affiliate_tracking_enable', 'phone_tracking' ) as $key ) {
			if ( $on( $key ) ) { $issues[] = 'eventos de tienda o de seguimiento'; break; }
		}
		foreach ( array( 'cd_author', 'cd_category', 'cd_tag', 'cd_post_type', 'cd_logged_in_user' ) as $key ) {
			$v = trim( (string) ( is_scalar( $ga[ 'seopress_google_analytics_' . $key ] ?? '' ) ? ( $ga[ 'seopress_google_analytics_' . $key ] ?? '' ) : '' ) );
			if ( '' !== $v && 'none' !== $v ) { $issues[] = 'dimensiones personalizadas'; break; }
		}
		if ( $on( 'linker_domains' ) ) $issues[] = 'dominios enlazados';
		$id = strtoupper( trim( (string) ( $ga['seopress_google_analytics_ga4'] ?? '' ) ) );
		if ( '' !== $id && ! preg_match( '/^G-[A-Z0-9]{4,20}$/', $id ) ) $issues[] = 'un ID que no es G-';
		return $issues;
	}

	/** El GA4 que SEOPress publicaba (con su módulo y su casilla), sólo en el caso simple, o ''. Pura. */
	public static function ga4_from( array $ga, array $toggles ) {
		if ( '1' !== (string) ( $toggles['toggle-google-analytics'] ?? '' ) || '1' !== (string) ( $ga['seopress_google_analytics_enable'] ?? '' ) ) return '';
		if ( self::analytics_issues( $ga ) ) return '';
		$id = strtoupper( trim( (string) ( $ga['seopress_google_analytics_ga4'] ?? '' ) ) );
		return preg_match( '/^G-[A-Z0-9]{4,20}$/', $id ) ? $id : '';
	}

	/** Si SEOPress PRO servía sus redirecciones: PRO y SEOPress activos y su módulo de redirecciones encendido. */
	public static function serving() {
		if ( ! self::active() || ! self::pro_active() ) return false;
		// Como SEOPress PRO: su módulo de redirecciones sólo funciona con el interruptor en '1'.
		$toggle = get_option( 'seopress_toggle', array() );
		return is_array( $toggle ) && '1' === (string) ( $toggle['toggle-404'] ?? '' );
	}

	private static function ctx() {
		$max = class_exists( 'Digitalisimo_Integrations_SEO_Resolver' ) ? (int) Digitalisimo_Integrations_SEO_Resolver::option( 'keyword_max_count', 5 ) : 5;
		return array( 'keyword_max' => $max > 0 ? $max : 5, 'active' => self::active(), 'pro_active' => self::active() && self::pro_active(), 'toggles' => (array) get_option( 'seopress_toggle', array() ) );
	}

	/** Si el sitio ya tiene metas propias con valor, o datos de Rank Math o de Yoast. */
	private static function site_data() {
		global $wpdb;
		$own   = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key LIKE %s AND meta_value <> '' LIMIT 1", $wpdb->esc_like( 'digitalisimo_seo_' ) . '%' ) );
		$other = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key LIKE %s OR meta_key LIKE %s LIMIT 1", $wpdb->esc_like( 'rank_math_' ) . '%', $wpdb->esc_like( '_yoast_wpseo_' ) . '%' ) ) || (bool) get_option( 'rank-math-options-general' ) || (bool) get_option( 'wpseo_titles' );
		return array( 'own' => $own, 'other' => $other );
	}

	/** Metas de un objeto: las de SEOPress (con su clave completa) y las propias (sin prefijo), desserializadas. */
	private static function split_meta( array $all ) {
		$s       = array();
		$current = array();
		foreach ( $all as $key => $values ) {
			$value = Digitalisimo_Integrations_RankMath_Import::value( is_array( $values ) ? ( $values[0] ?? '' ) : $values );
			if ( 0 === strpos( (string) $key, self::PREFIX ) ) $s[ $key ] = $value;
			elseif ( 0 === strpos( (string) $key, 'digitalisimo_seo_' ) ) $current[ substr( (string) $key, 17 ) ] = $value;
		}
		return array( $s, $current );
	}

	/** Si las metas del objeto traen datos de otro plugin SEO (Rank Math o Yoast). */
	private static function other_plugin( array $all ) { return (bool) preg_grep( '/^(rank_math_|_yoast_wpseo_)/', array_map( 'strval', array_keys( $all ) ) ); }

	/** Si Yoast guardó datos de este término: viven en la opción `wpseo_taxonomy_meta[taxonomía][id]`, no en sus metas. */
	private static function yoast_term( $term_id ) {
		foreach ( (array) get_option( 'wpseo_taxonomy_meta', array() ) as $terms ) if ( is_array( $terms ) && isset( $terms[ (int) $term_id ] ) ) return true;
		return false;
	}

	private static function mark( array $all ) { $mark = $all[ self::DONE_META ] ?? ''; return (string) ( is_array( $mark ) ? ( $mark[0] ?? '' ) : $mark ); }

	/** Texto corto para los ejemplos del informe, sin cortar un carácter UTF-8 a la mitad. */
	private static function excerpt( $text ) { return function_exists( 'mb_substr' ) ? mb_substr( (string) $text, 0, 80, 'UTF-8' ) : substr( (string) $text, 0, 80 ); }

	private static function known_keys() { $keys = get_option( self::KEYS, array() ); return is_array( $keys ) ? $keys : array(); }
	private static function home_path() { return (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ); }
	private static function home_host() { return (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ); }

	private static function import_key_exists( $key ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Digitalisimo_Integrations_Redirections::table() . ' WHERE import_key = %s', $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Regla exacta desde la dirección de un contenido o término a su redirección propia de SEOPress. true si la creó activa;
	 * si no, el código de la nota (creada inactiva u omitida). `$status` queda en 'active' o 'inactive' sólo si la creó.
	 */
	private static function own_rule( $key, $url, array $redirect, array $ctx, &$status ) {
		if ( function_exists( 'ms_is_switched' ) && ms_is_switched() ) return 'redirect_network';
		if ( ! in_array( (int) $redirect['code'], array( 301, 302, 307 ), true ) ) return 'redirect_invalid';
		$to = self::target( $redirect['to'], self::home_path(), '/' === substr( (string) get_option( 'permalink_structure' ), -1 ), self::home_host() );
		if ( '' === $to ) return 'redirect_invalid';
		list( $path ) = Digitalisimo_Integrations_Redirections::relative( (string) $url, self::home_path() );
		if ( '' === $path ) return 'redirect_invalid'; // La portada nunca es un origen.
		$keys = self::known_keys();
		if ( isset( $keys[ $key ] ) ) return 'redirect_existing';
		if ( self::import_key_exists( $key ) ) {
			// Guardada por una importación cortada antes de anotarla: se anota y el índice se rehace (Playground de la fase 2b).
			$keys[ $key ] = 1;
			update_option( self::KEYS, $keys, false );
			return 'redirect_repaired';
		}
		$source = array( 'pattern' => $path, 'comparison' => 'exact' );
		if ( Digitalisimo_Integrations_Redirections::origin_taken( $source ) ) return 'redirect_origin_taken';
		$note = self::own_redirect_note( array( 'to' => $to ) + $redirect, ! empty( $ctx['active'] ), self::home_host() );
		Digitalisimo_Integrations_Redirections::maybe_install();
		$saved = Digitalisimo_Integrations_Redirections::save( array( 'sources' => array( $source ), 'url_to' => $to, 'header_code' => (int) $redirect['code'], 'status' => '' === $note ? 'active' : 'inactive', 'origin' => 'seopress', 'import_key' => $key ), 0, false );
		if ( is_wp_error( $saved ) ) return 'redirect_invalid';
		$status       = '' === $note ? 'active' : 'inactive';
		$keys[ $key ] = 1;
		update_option( self::KEYS, $keys, false );
		return '' === $note ? true : $note;
	}

	/**
	 * Importa las metas de SEOPress de un contenido. La meta `DONE_META` guarda la huella de lo importado: mientras no
	 * cambie, volver a importar no rellena lo que el dueño vació (`skipped`); con `force` se importa de nuevo.
	 *
	 * @return array{written:int,redirected:bool,activated:bool,notes:string[]}
	 */
	public static function import_post( $post_id, array $ctx = array() ) {
		$all = (array) get_post_meta( $post_id );
		list( $s, $current ) = self::split_meta( $all );
		$print = self::fingerprint( $s );
		$ctx   = $ctx ? $ctx : self::ctx();
		if ( empty( $ctx['force'] ) && $print === self::mark( $all ) ) return array( 'written' => 0, 'redirected' => false, 'activated' => false, 'notes' => array(), 'skipped' => true );
		$ctx['stale']     = empty( $ctx['active'] ) && self::other_plugin( $all );
		$ctx['post_type'] = function_exists( 'get_post_type' ) ? (string) get_post_type( $post_id ) : '';
		$result     = self::map_post( $s, $current, $ctx );
		$redirected = false;
		$activated  = false;
		if ( isset( $result['set']['_redirect'] ) ) {
			if ( 'publish' !== get_post_status( $post_id ) ) $result['notes'][] = 'redirect_unpublished';
			else {
				$status = '';
				$done   = self::own_rule( 'seopress-post:' . (int) $post_id, (string) get_permalink( $post_id ), $result['set']['_redirect'], $ctx, $status );
				if ( '' !== $status ) { $redirected = true; $activated = 'active' === $status; }
				if ( true !== $done ) $result['notes'][] = $done;
			}
			unset( $result['set']['_redirect'] );
		}
		$written = 0;
		foreach ( $result['set'] as $key => $value ) {
			$value = Digitalisimo_Integrations_RankMath_Import::clean_meta( $key, $value );
			if ( '' === $value ) continue;
			update_post_meta( $post_id, 'digitalisimo_seo_' . $key, $value );
			$written++;
		}
		// Sin marca si algo quedó pendiente: la redirección desde la red o de un borrador (se trae al publicarlo), o robots y
		// canonical omitidos por viejos.
		if ( ! array_intersect( array( 'redirect_network', 'redirect_unpublished', 'stale_skipped' ), $result['notes'] ) ) update_post_meta( $post_id, self::DONE_META, $print );
		return array( 'written' => $written, 'redirected' => $redirected, 'activated' => $activated, 'notes' => array_values( array_unique( $result['notes'] ) ) );
	}

	/** Como `import_post()`, para un término. */
	public static function import_term( $term_id, array $ctx = array() ) {
		$all = (array) get_term_meta( $term_id );
		list( $s, $current ) = self::split_meta( $all );
		$print = self::fingerprint( $s );
		$ctx   = $ctx ? $ctx : self::ctx();
		if ( empty( $ctx['force'] ) && $print === self::mark( $all ) ) return array( 'written' => 0, 'redirected' => false, 'activated' => false, 'notes' => array(), 'skipped' => true );
		$ctx['stale'] = empty( $ctx['active'] ) && ( self::other_plugin( $all ) || self::yoast_term( $term_id ) );
		$result     = self::map_term( $s, $current, $ctx );
		$redirected = false;
		$activated  = false;
		if ( isset( $result['set']['_redirect'] ) ) {
			$link   = function_exists( 'get_term_link' ) ? get_term_link( (int) $term_id ) : '';
			$status = '';
			// Desde la red, sin la taxonomía registrada no hay enlace: queda pendiente de la pantalla del sitio, sin marca.
			$done   = is_string( $link ) && '' !== $link ? self::own_rule( 'seopress-term:' . (int) $term_id, $link, $result['set']['_redirect'], $ctx, $status ) : ( function_exists( 'ms_is_switched' ) && ms_is_switched() ? 'redirect_network' : 'redirect_invalid' );
			if ( '' !== $status ) { $redirected = true; $activated = 'active' === $status; }
			if ( true !== $done ) $result['notes'][] = $done;
			unset( $result['set']['_redirect'] );
		}
		$written = 0;
		foreach ( $result['set'] as $key => $value ) {
			$value = Digitalisimo_Integrations_RankMath_Import::clean_meta( $key, $value );
			if ( '' === $value ) continue;
			update_term_meta( $term_id, 'digitalisimo_seo_' . $key, $value );
			$written++;
		}
		if ( ! array_intersect( array( 'redirect_network', 'stale_skipped' ), $result['notes'] ) ) update_term_meta( $term_id, self::DONE_META, $print );
		return array( 'written' => $written, 'redirected' => $redirected, 'activated' => $activated, 'notes' => array_values( array_unique( $result['notes'] ) ) );
	}

	private static function own_types_sql() { return "'" . implode( "','", self::OWN_TYPES ) . "','revision'"; }

	/** Cuánto hay de SEOPress en este sitio. */
	public static function detect() {
		global $wpdb;
		$like = $wpdb->esc_like( self::PREFIX ) . '%';
		$out  = array(
			'posts'        => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key LIKE %s AND p.post_type NOT IN (" . self::own_types_sql() . ')', $like ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			'terms'        => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT term_id) FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $like ) ),
			'options'      => (bool) ( get_option( self::OPTIONS['titles'] ) || get_option( self::OPTIONS['social'] ) || get_option( self::OPTIONS['advanced'] ) ),
			'redirections' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE p.post_type = %s AND p.post_status = 'publish' AND pm.meta_key = %s AND pm.meta_value <> ''", 'seopress_404', self::PREFIX . 'redirections_type' ) ),
		);
		$out['any'] = $out['posts'] || $out['terms'] || $out['options'] || $out['redirections'];
		return $out;
	}

	public static function job() { $job = get_option( self::JOB, array() ); return is_array( $job ) ? $job : array(); }
	private static function save_job( array $job ) { $job['tick'] = time(); update_option( self::JOB, $job, false ); }

	public static function start( $force = false ) {
		self::save_job( array( 'status' => 'running', 'phase' => 'options', 'cursor' => 0, 'started' => time(), 'done' => array(), 'notes' => array(), 'force' => $force ? 1 : 0 ) );
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_single_event( time(), self::HOOK );
	}

	/** Cerrojo atómico con token: INSERT IGNORE, nunca add_option. Caduca a los dos minutos. */
	private static function lock() {
		global $wpdb;
		$held = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
		if ( $held ) {
			if ( time() - (int) substr( strrchr( $held, '|' ), 1 ) < 2 * MINUTE_IN_SECONDS ) return false;
			$wpdb->delete( $wpdb->options, array( 'option_name' => self::LOCK, 'option_value' => $held ) );
		}
		$token = wp_generate_password( 16, false, false ) . '|' . time();
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK, $token ) );
		return $token === $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) ) ? $token : false;
	}
	private static function unlock( $token ) { global $wpdb; $wpdb->delete( $wpdb->options, array( 'option_name' => self::LOCK, 'option_value' => $token ) ); }

	private static function count( array &$job, $key, $n = 1 ) { $job['done'][ $key ] = (int) ( $job['done'][ $key ] ?? 0 ) + $n; }
	private static function note( array &$job, array $notes, $where = '' ) {
		foreach ( $notes as $note ) {
			$job['notes'][ $note ]['count'] = (int) ( $job['notes'][ $note ]['count'] ?? 0 ) + 1;
			if ( $where && count( $job['notes'][ $note ]['where'] ?? array() ) < 5 ) $job['notes'][ $note ]['where'][] = $where;
		}
	}

	public static function run_batch() {
		$job = self::job();
		if ( 'running' !== ( $job['status'] ?? '' ) ) return;
		$token = self::lock();
		if ( ! $token ) return;
		if ( self::give_up( $job ) ) {
			wp_clear_scheduled_hook( self::HOOK );
			$job['status'] = 'error';
			$job['error']  = sprintf( 'se detuvo tras cinco intentos sin avanzar en la fase «%s» (después del elemento %d). Revisa el registro de errores de PHP.', $job['phase'], (int) $job['cursor'] );
			self::save_job( $job );
			self::unlock( $token );
			return;
		}
		// Si la petición se corta a mitad de lote, este evento la retoma (el cerrojo caduca antes).
		$job['stuck'] = (int) ( $job['stuck'] ?? 0 ) + 1;
		self::save_job( $job );
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_single_event( time() + 3 * MINUTE_IN_SECONDS, self::HOOK );
		$started = time();
		try {
			while ( 'done' !== $job['phase'] && time() - $started < self::BUDGET ) {
				$finished = call_user_func_array( array( __CLASS__, 'phase_' . $job['phase'] ), array( &$job ) );
				if ( $finished ) { $next = array_search( $job['phase'], self::PHASES, true ) + 1; $job['phase'] = self::PHASES[ $next ]; $job['cursor'] = 0; }
				$job['stuck'] = 0;
				self::save_job( $job );
			}
			wp_clear_scheduled_hook( self::HOOK );
			if ( 'done' === $job['phase'] ) { $job['status'] = 'done'; $job['finished'] = time(); self::save_job( $job ); }
			else wp_schedule_single_event( time() + 5, self::HOOK );
		} catch ( Throwable $error ) {
			wp_clear_scheduled_hook( self::HOOK );
			$job['status'] = 'error';
			$job['error']  = $error->getMessage();
			self::save_job( $job );
		}
		self::unlock( $token );
	}

	private static function options_values() {
		$out = array();
		foreach ( self::OPTIONS as $key => $option ) { $value = get_option( $option, array() ); $out[ $key ] = is_array( $value ) ? $value : array(); }
		return $out;
	}

	/** Ajustes del sitio. Públicas, como las demás fases, para la prueba. */
	public static function phase_options( array &$job ) {
		$so = self::options_values();
		if ( ! array_filter( $so ) ) return true;
		global $wpdb;
		$site   = (array) get_option( Digitalisimo_Integrations_Settings::OPTION, array() );
		$ctx    = self::ctx() + array( 'schemas' => (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' LIMIT 1", 'seopress_schemas' ) ) );
		$result = self::map_options( $so, $site, Digitalisimo_Integrations_Settings::defaults(), $ctx );
		// La medición propia sólo sale con el inventario del Código personalizado hecho (para no duplicar un GA4 publicado
		// allí): se hace ya, si falta. Sólo lee.
		if ( isset( $result['set']['perf_ga4_id'] ) && class_exists( 'Digitalisimo_Integrations_Performance_Migration' ) && empty( ( (array) get_option( Digitalisimo_Integrations_Performance_Migration::OPTION, array() ) )['scanned_at'] ) ) Digitalisimo_Integrations_Performance_Migration::scan();
		// Las mismas reglas que el formulario del sitio (las del importador de Rank Math, que escribe las mismas claves).
		$clean   = Digitalisimo_Integrations_RankMath_Import::sanitize_options( $result['set'], $site );
		$network = is_multisite() ? (array) get_site_option( Digitalisimo_Integrations_Settings::OPTION, array() ) : array();
		foreach ( $clean as $key => $value ) {
			// Lo que el sitio hereda de la red lo decide la red: el importador no rompe esa herencia.
			if ( is_multisite() && array_key_exists( $key, $network ) && Digitalisimo_Integrations_SEO_Resolver::inherits_network( $key ) ) { $result['notes'][] = 'option_inherited'; unset( $clean[ $key ] ); continue; }
			$site[ $key ] = $value;
			self::count( $job, 'options' );
		}
		if ( $clean ) {
			global $wp_filter;
			// Los valores ya están saneados; el callback de register_setting espera el envío de una pestaña.
			$hook  = 'sanitize_option_' . Digitalisimo_Integrations_Settings::OPTION;
			$saved = $wp_filter[ $hook ] ?? null;
			unset( $wp_filter[ $hook ] );
			update_option( Digitalisimo_Integrations_Settings::OPTION, $site, true );
			if ( $saved ) $wp_filter[ $hook ] = $saved;
		}
		self::note( $job, array_values( array_unique( $result['notes'] ) ) );
		return true;
	}

	public static function phase_posts( array &$job ) {
		global $wpdb;
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.post_id > %d AND pm.meta_key LIKE %s AND p.post_type NOT IN (" . self::own_types_sql() . ') ORDER BY pm.post_id ASC LIMIT %d', (int) $job['cursor'], $wpdb->esc_like( self::PREFIX ) . '%', self::BATCH ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $ids ) return true;
		update_meta_cache( 'post', $ids );
		$ctx = self::ctx() + array( 'force' => ! empty( $job['force'] ) );
		foreach ( $ids as $id ) {
			$job['cursor'] = $id;
			$result = self::import_post( $id, $ctx );
			if ( ! empty( $result['skipped'] ) ) { self::note( $job, array( 'already_imported' ) ); continue; }
			if ( $result['written'] ) self::count( $job, 'posts' );
			if ( $result['redirected'] ) self::count( $job, 'redirections' );
			if ( $result['activated'] || in_array( 'redirect_repaired', $result['notes'], true ) ) $job['refresh'] = 1;
			self::note( $job, $result['notes'], (string) $id );
		}
		return count( $ids ) < self::BATCH;
	}

	public static function phase_terms( array &$job ) {
		global $wpdb;
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE term_id > %d AND meta_key LIKE %s ORDER BY term_id ASC LIMIT %d", (int) $job['cursor'], $wpdb->esc_like( self::PREFIX ) . '%', self::BATCH ) ) );
		if ( ! $ids ) return true;
		update_meta_cache( 'term', $ids );
		$ctx = self::ctx() + array( 'force' => ! empty( $job['force'] ) );
		foreach ( $ids as $id ) {
			$job['cursor'] = $id;
			// Metas de un término borrado. Desde la red, el de una taxonomía que sólo registra el subsitio da invalid_taxonomy:
			// existe en sus tablas y se importa (revisión crítica M2).
			if ( ! self::term_here( $id ) ) continue;
			$result = self::import_term( $id, $ctx );
			if ( ! empty( $result['skipped'] ) ) { self::note( $job, array( 'already_imported' ) ); continue; }
			if ( $result['written'] ) self::count( $job, 'terms' );
			if ( $result['redirected'] ) self::count( $job, 'redirections' );
			if ( $result['activated'] || in_array( 'redirect_repaired', $result['notes'], true ) ) $job['refresh'] = 1;
			self::note( $job, $result['notes'], 'term:' . $id );
		}
		return count( $ids ) < self::BATCH;
	}

	/** Redirecciones de SEOPress PRO, por lotes de entradas `seopress_404` publicadas. */
	public static function phase_redirections( array &$job ) {
		global $wpdb;
		$posts = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND ID > %d ORDER BY ID ASC LIMIT %d", 'seopress_404', (int) $job['cursor'], self::BATCH ), ARRAY_A );
		if ( $posts ) {
			update_meta_cache( 'post', array_map( 'intval', wp_list_pluck( $posts, 'ID' ) ) );
			Digitalisimo_Integrations_Redirections::maybe_install();
			$ctx  = array( 'home_path' => self::home_path(), 'home_host' => self::home_host(), 'slash' => '/' === substr( (string) get_option( 'permalink_structure' ), -1 ), 'serving' => self::serving() );
			$keys = self::known_keys();
			$logs = 0;
			foreach ( $posts as $post ) {
				$id   = (int) $post['ID'];
				$job['cursor'] = $id;
				$type = (string) get_post_meta( $id, self::PREFIX . 'redirections_type', true );
				// Sin tipo es una fila del registro de 404 de SEOPress, no una redirección.
				if ( '' === $type ) { $logs++; continue; }
				$terms = function_exists( 'wp_get_object_terms' ) ? wp_get_object_terms( $id, 'seopress_404_cat', array( 'fields' => 'names' ) ) : array();
				$row   = array(
					'id'       => $id,
					'origin'   => (string) $post['post_title'],
					'to'       => (string) get_post_meta( $id, self::PREFIX . 'redirections_value', true ),
					'code'     => (int) $type,
					'enabled'  => self::yes( get_post_meta( $id, self::PREFIX . 'redirections_enabled', true ) ),
					'regex'    => self::yes( get_post_meta( $id, self::PREFIX . 'redirections_enabled_regex', true ) ),
					'logged'   => (string) get_post_meta( $id, self::PREFIX . 'redirections_logged_status', true ),
					'param'    => (string) get_post_meta( $id, self::PREFIX . 'redirections_param', true ),
					'category' => is_array( $terms ) && $terms ? (string) reset( $terms ) : '',
				);
				$data  = self::map_redirection( $row, $ctx );
				$where = self::excerpt( $row['origin'] );
				if ( ! $data ) { self::note( $job, array( 'redirect_invalid' ), $where ); continue; }
				// Ya importada, aunque el dueño la haya borrado después: no se recrea.
				if ( isset( $keys[ $data['import_key'] ] ) ) { self::note( $job, array( 'redirect_existing' ) ); continue; }
				if ( self::import_key_exists( $data['import_key'] ) ) {
					// Guardada por una importación que se cortó antes de anotarla (y de rehacer el índice): se anota y el índice se
					// rehace al terminar, o la regla activa no se serviría (Playground de la fase 2b).
					$keys[ $data['import_key'] ] = 1;
					$job['refresh']              = 1;
					self::note( $job, array( 'redirect_repaired' ) );
					continue;
				}
				if ( Digitalisimo_Integrations_Redirections::origin_taken( $data['sources'][0] ) ) { self::note( $job, array( 'redirect_origin_taken' ), $where ); continue; }
				$review = $data['_note'] ?? '';
				$info   = $data['_info'] ?? '';
				unset( $data['_note'], $data['_info'] );
				$saved = Digitalisimo_Integrations_Redirections::save( $data, 0, false );
				if ( is_wp_error( $saved ) ) { self::note( $job, array( 'redirect_invalid' ), $where ); continue; }
				$keys[ $data['import_key'] ] = 1;
				self::count( $job, 'redirections' );
				if ( 'active' === $data['status'] ) $job['refresh'] = 1;
				if ( $review ) self::note( $job, array( $review ), $where );
				if ( $info ) self::note( $job, array( $info ), $where );
			}
			if ( $logs ) $job['notes']['log_404']['count'] = (int) ( $job['notes']['log_404']['count'] ?? 0 ) + $logs;
			update_option( self::KEYS, $keys, false );
			if ( count( $posts ) >= self::BATCH ) return false;
		}
		// Las reglas activas (las de la lista y las propias de contenidos y términos) se sirven al rehacer el índice, una vez.
		// Siempre (revisión crítica 2, A4): una pasada anterior cortada pudo guardar reglas activas sin rehacer el índice.
		Digitalisimo_Integrations_Redirections::refresh_index();
		unset( $job['refresh'] );
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Administración.                                                      */
	/* ------------------------------------------------------------------ */

	public static function handle_start() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'digitalisimo_seo_seopress_import' ) ) wp_die( 'No autorizado.' );
		self::start( ! empty( $_POST['digitalisimo_seopress_force'] ) ); // phpcs:ignore WordPress.Security.NonceVerification -- verificado arriba.
		self::run_batch(); // El primer lote corre ya: en sitios pequeños la importación termina aquí.
		wp_safe_redirect( admin_url( 'admin.php?page=digitalisimo-seo-import&seopress=started' ) );
		exit;
	}

	/** En una red encola cada sitio con datos de SEOPress vigentes; cada uno se importa en sus propias peticiones. */
	public static function handle_network() {
		if ( ! is_multisite() || ! current_user_can( 'manage_network_options' ) || ! is_super_admin() || ! check_admin_referer( 'digitalisimo_seo_seopress_network', 'digitalisimo_seopress_nonce' ) ) wp_die( 'No autorizado.' );
		$queued  = 0;
		$skipped = 0;
		foreach ( get_sites( array( 'number' => 0, 'fields' => 'ids' ) ) as $site_id ) {
			switch_to_blog( (int) $site_id );
			$job = self::job();
			if ( self::stalled( $job, time() ) ) {
				wp_clear_scheduled_hook( self::HOOK );
				wp_schedule_single_event( time(), self::HOOK );
				$queued++;
			} elseif ( 'running' !== ( $job['status'] ?? '' ) && self::detect()['any'] ) {
				$data = self::site_data();
				if ( self::should_queue( true, self::active(), $data['own'], $data['other'] ) ) { self::start(); $queued++; } else $skipped++;
			}
			restore_current_blog();
		}
		wp_safe_redirect( network_admin_url( 'admin.php?page=digitalisimo-network-seo&tab=import&seopress_queued=' . $queued . '&seopress_skipped=' . $skipped ) );
		exit;
	}

	private static function status_label( array $job ) {
		$phases = array( 'options' => 'ajustes', 'posts' => 'contenidos', 'terms' => 'categorías y etiquetas', 'redirections' => 'redirecciones', 'done' => 'terminado' );
		if ( ! $job ) return 'Sin importar';
		if ( 'done' === $job['status'] ) return 'Terminado el ' . wp_date( 'Y-m-d H:i', (int) ( $job['finished'] ?? time() ) );
		if ( 'error' === $job['status'] ) return 'Detenido por un error: ' . ( $job['error'] ?? '' );
		return 'En curso · ' . ( $phases[ $job['phase'] ] ?? $job['phase'] );
	}

	/**
	 * Pantalla de importar. Cero rastro: sin datos de este plugin en el sitio ni una importación anterior no pinta nada (ni
	 * su nombre) y devuelve false; si pinta, true.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) return false;
		$job = self::job();
		// Si el cron del sitio no avanza, la pantalla empuja un lote.
		if ( 'running' === ( $job['status'] ?? '' ) && time() - (int) ( $job['tick'] ?? 0 ) > MINUTE_IN_SECONDS ) { self::run_batch(); $job = self::job(); }
		$found = self::detect();
		if ( ! $found['any'] && ! $job ) return false;
		if ( $found['any'] && 'running' !== ( $job['status'] ?? '' ) && ! self::active() ) {
			$data = self::site_data();
			echo '<div class="notice notice-warning inline"><p>SEOPress está desactivado, así que lo que guardó puede ser viejo. Con SEOPress desactivado el importador no trae ningún ajuste del sitio, importa inactivas todas las redirecciones' . ( $data['own'] || $data['other'] ? ', no trae robots ni canonical de los contenidos con datos de otro plugin SEO' : '' ) . ' y nunca pisa lo editado. Si SEOPress es lo vigente, actívalo antes de importar. Revisa el informe al terminar.</p></div>';
		}
		echo '<h2>Importar desde SEOPress</h2><p>Trae a DIGITALÍSIMO SEO los datos que SEOPress y SEOPress PRO guardaron en este sitio, aunque estén desactivados: títulos y descripciones (con sus variables traducidas), keywords, canonical, robots, datos sociales, migas, categoría principal, categorías y etiquetas, plantillas de títulos, identidad, verificación de buscadores, perfiles sociales y redirecciones. Nunca sobrescribe lo que ya editaste aquí y se puede repetir sin duplicar nada. Lo que no tiene equivalente queda en el informe.</p>';
		echo '<table class="widefat striped" style="max-width:640px"><tbody><tr><th>Contenidos con datos de SEOPress</th><td>' . esc_html( number_format_i18n( $found['posts'] ) ) . '</td></tr><tr><th>Categorías y etiquetas</th><td>' . esc_html( number_format_i18n( $found['terms'] ) ) . '</td></tr><tr><th>Ajustes generales</th><td>' . ( $found['options'] ? 'Sí' : 'No' ) . '</td></tr><tr><th>Redirecciones</th><td>' . esc_html( number_format_i18n( $found['redirections'] ) ) . '</td></tr><tr><th>Estado</th><td>' . esc_html( self::status_label( $job ) ) . '</td></tr></tbody></table>';
		if ( 'running' === ( $job['status'] ?? '' ) ) echo '<p class="description">La importación sigue en segundo plano. Recarga esta pantalla para ver el avance.</p>';
		elseif ( $found['any'] ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="digitalisimo_seo_seopress_import">';
			wp_nonce_field( 'digitalisimo_seo_seopress_import' );
			if ( $job ) echo '<p><label><input type="checkbox" name="digitalisimo_seopress_force" value="1"> Importar todo de nuevo, también los contenidos y términos ya importados cuyos datos de SEOPress no cambiaron (rellena lo que hayas vaciado; nunca pisa lo editado)</label></p>';
			submit_button( $job ? 'Volver a importar' : 'Importar desde SEOPress', 'primary', 'submit', false );
			echo '</form>';
		} else echo '<p class="description">No hay datos de SEOPress en este sitio.</p>';
		if ( ! $job ) return true;
		$done = (array) ( $job['done'] ?? array() );
		echo '<h3>Informe</h3><ul><li>Ajustes importados: ' . esc_html( (int) ( $done['options'] ?? 0 ) ) . '</li><li>Contenidos actualizados: ' . esc_html( (int) ( $done['posts'] ?? 0 ) ) . '</li><li>Términos actualizados: ' . esc_html( (int) ( $done['terms'] ?? 0 ) ) . '</li><li>Redirecciones importadas: ' . esc_html( (int) ( $done['redirections'] ?? 0 ) ) . '</li></ul>';
		$labels = self::note_labels();
		if ( ! empty( $job['notes'] ) ) {
			echo '<h3>Revisar</h3><table class="widefat striped"><thead><tr><th>Qué</th><th>Cuántos</th><th>Ejemplos</th></tr></thead><tbody>';
			foreach ( $job['notes'] as $code => $note ) echo '<tr><td>' . esc_html( $labels[ $code ] ?? $code ) . '</td><td>' . esc_html( (int) $note['count'] ) . '</td><td>' . esc_html( implode( ', ', (array) ( $note['where'] ?? array() ) ) ) . '</td></tr>';
			echo '</tbody></table>';
		}
		return true;
	}

	/** Pestaña de red: estado de cada sitio y un botón que encola los que tienen datos vigentes. */
	/**
	 * Pestaña de red. Cero rastro: sólo se pinta (con el nombre del plugin) si algún sitio de la red tiene datos suyos o una
	 * importación; si no, nada y devuelve false.
	 */
	public static function render_network() {
		global $wpdb;
		$shown = false;
		ob_start();
		$queued  = isset( $_GET['seopress_queued'] ) ? absint( $_GET['seopress_queued'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification
		$skipped = isset( $_GET['seopress_skipped'] ) ? absint( $_GET['seopress_skipped'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<tr><td colspan="2"><h2>SEOPress</h2>';
		if ( null !== $queued ) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( 'Importación de SEOPress encolada en %d sitios. Cada sitio avanza con su propio cron.', $queued ) ) . ( $skipped ? ' ' . esc_html( sprintf( 'Se omitieron %d sitios con SEOPress desactivado y datos propios o de otro plugin SEO: sus datos de SEOPress pueden ser viejos; impórtalos desde la pantalla de cada sitio si hace falta.', $skipped ) ) : '' ) . '</p></div>';
		echo '<p>Importa en cada sitio de la red los datos de SEOPress que guardó ese sitio. Cada sitio sólo modifica sus propios datos y nunca sobrescribe lo que ya personalizó.</p>';
		$url = wp_nonce_url( add_query_arg( 'action', 'digitalisimo_seo_seopress_import_network', admin_url( 'admin-post.php' ) ), 'digitalisimo_seo_seopress_network', 'digitalisimo_seopress_nonce' );
		echo '<p><button type="submit" class="button button-primary" formaction="' . esc_url( $url ) . '" formnovalidate>Importar SEOPress en todos los sitios</button></p>';
		echo '<table class="widefat striped"><thead><tr><th>Sitio</th><th>Estado</th></tr></thead><tbody>';
		foreach ( get_sites( array( 'number' => 200 ) ) as $site ) {
			$job = get_blog_option( (int) $site->blog_id, self::JOB, array() );
			if ( ! $shown ) $shown = ( is_array( $job ) && $job ) || (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . $wpdb->get_blog_prefix( (int) $site->blog_id ) . 'postmeta WHERE meta_key LIKE %s LIMIT 1', $wpdb->esc_like( self::PREFIX ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
			echo '<tr><td><a href="' . esc_url( get_admin_url( (int) $site->blog_id, 'admin.php?page=digitalisimo-seo-import' ) ) . '">' . esc_html( get_home_url( (int) $site->blog_id, '/' ) ) . '</a></td><td>' . esc_html( self::status_label( is_array( $job ) ? $job : array() ) ) . '</td></tr>';
		}
		echo '</tbody></table></td></tr>';
		if ( ! $shown && null === $queued ) { ob_end_clean(); return false; }
		ob_end_flush();
		return true;
	}
}
