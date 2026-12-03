<?php
defined( 'ABSPATH' ) || exit;

/**
 * Importador completo de Yoast SEO y Yoast SEO Premium (fase 1 de docs/fusion/seo-lo-mejor.md).
 *
 * Mismas reglas que el de Rank Math (`Digitalisimo_Integrations_RankMath_Import`): lee metas y opciones directamente,
 * así que funciona con Yoast desactivado; corre en cola por lotes (cron, y desde la pantalla si el cron no avanza); es
 * idempotente y nunca pisa un valor que el sitio ya editó en DIGITALÍSIMO SEO. Lo que no se puede traducir con certeza
 * queda en el informe y no se activa.
 *
 * Las funciones `map_*`, `translate_template()`, `focus_keywords()` y `redirect_rows()` son puras: reciben los valores y
 * devuelven qué escribir, para que la prueba no necesite WordPress (`tests/seo-yoast-import.php`).
 */
class Digitalisimo_Integrations_Yoast_Import {
	const JOB    = 'digitalisimo_seo_yoast_job';
	const LOCK   = 'digitalisimo_seo_yoast_lock';
	const HOOK   = 'digitalisimo_seo_yoast_batch';
	const BATCH  = 100;
	const BUDGET = 20;
	const PHASES = array( 'options', 'posts', 'terms', 'redirections', 'done' );
	const PREFIX = '_yoast_wpseo_';
	/** Marca de un contenido ya importado: volver a importar no rellena lo que el dueño vació después. */
	const DONE_META = '_digitalisimo_seo_yoast_done';
	/** Claves de las redirecciones ya importadas: volver a importar no recrea las que el dueño borró. */
	const KEYS = 'digitalisimo_seo_yoast_keys';
	/** Plugins de Yoast cuyo estado decide si sus datos son los vigentes. */
	const PLUGINS = array( 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' );

	/** Metas de contenido que el importador sin pantalla busca. */
	const POST_KEYS = array( 'title', 'metadesc', 'focuskw', 'focuskeywords', 'canonical', 'meta-robots-noindex', 'meta-robots-nofollow', 'meta-robots-adv', 'is_cornerstone', 'opengraph-title', 'opengraph-description', 'opengraph-image', 'twitter-title', 'twitter-description', 'twitter-image', 'bctitle', 'schema_page_type', 'schema_article_type', 'redirect', 'primary_category', 'primary_product_cat' );

	/** Variables de Yoast (sin los %%) => las propias. */
	const VARIABLES = array(
		'title' => '%title%', 'archive_title' => '%title%', 'sitename' => '%sitename%', 'sitedesc' => '%sitedesc%', 'sep' => '%sep%',
		'excerpt' => '%excerpt%', 'excerpt_only' => '%excerpt%', 'term_title' => '%term%', 'category_title' => '%term%',
		'term_description' => '%description%', 'category_description' => '%description%', 'tag_description' => '%description%',
		'page' => '%page%', 'pagenumber' => '%page%', 'parent_title' => '%parent_title%', 'focuskw' => '%focuskw%',
		'category' => '%category%', 'primary_category' => '%primary_category%', 'tag' => '%tags%', 'pt_single' => '%pt_single%',
		'pt_plural' => '%pt_plural%', 'name' => '%name%', 'user_description' => '%user_description%', 'date' => '%date%',
		'modified' => '%modified%', 'currentdate' => '%currentdate%', 'currentyear' => '%currentyear%', 'currentmonth' => '%currentmonth%',
		'searchphrase' => '%search_query%', 'post_year' => '%date(Y)%', 'post_month' => '%date(F)%', 'post_day' => '%date(j)%',
		'ct_category' => '%category%', 'ct_post_tag' => '%tags%',
	);

	/** Separadores de Yoast con equivalente en Identidad. */
	const SEPARATORS = array( 'sc-pipe' => '|', 'sc-dash' => '-', 'sc-ndash' => '–', 'sc-middot' => '·' );

	/** Tipos de artículo de Yoast que corresponden a «Artículo» del selector. */
	const ARTICLE_TYPES = array( 'Article', 'BlogPosting', 'SocialMediaPosting', 'NewsArticle', 'AdvertiserContentArticle', 'SatiricalArticle', 'ScholarlyArticle', 'TechArticle', 'Report' );

	/** Textos por defecto de Yoast en inglés: no se importan sobre los propios en español. */
	const ENGLISH_DEFAULTS = array( 'Home', 'Archives for', 'You searched for', 'Error 404: Page not found' );

	/** Opciones de los complementos de Yoast que este importador no trae: sólo se informa que existían. */
	const ADDONS = array( 'wpseo_local' => 'Local SEO', 'wpseo_news' => 'News SEO', 'wpseo_video' => 'Video SEO', 'wpseo_woo' => 'WooCommerce SEO' );

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run_batch' ) );
		add_action( 'admin_post_digitalisimo_seo_yoast_import', array( __CLASS__, 'handle_start' ) );
		add_action( 'admin_post_digitalisimo_seo_yoast_import_network', array( __CLASS__, 'handle_network' ) );
	}

	/** Texto de cada nota del informe. */
	public static function note_labels() {
		return array(
			'title_vars'           => 'Títulos o descripciones con variables sin equivalente: se quitaron esas variables.',
			'twitter_differs'      => 'Contenidos con título, descripción o imagen de X distintos de los de Facebook: DIGITALÍSIMO usa un solo juego social (se importó el de Facebook).',
			'schema_other'         => 'Contenidos con un tipo de página o de artículo sin equivalente en el selector de schema (quedan en Automático).',
			'synonyms'             => 'Sinónimos de keywords: DIGITALÍSIMO SEO todavía no analiza sinónimos (no se importan).',
			'term_canonical'       => 'Términos con canonical propio: los términos aún no tienen canonical editable.',
			'term_social'          => 'Términos con datos sociales propios: los términos aún no los tienen.',
			'separator'            => 'Separador de títulos sin equivalente: se conservó el de Identidad.',
			'person'               => 'El sitio representaba a una persona: revisa su nombre y su imagen en SEO → Identidad.',
			'type_noindex'         => 'Tipos de contenido que Yoast ocultaba de Google: DIGITALÍSIMO SEO no tiene ese ajuste por tipo; marca noindex en cada contenido que deba seguir oculto.',
			'ahrefs_verify'        => 'Código de verificación de Ahrefs: pásalo a «Otras etiquetas» como ahrefs-site-verification|código.',
			'indexnow_key'         => 'Clave IndexNow de Yoast: no se copia; genera la propia en SEO AI → IndexNow.',
			'addons'               => 'Complementos de Yoast con datos propios (Local, News, Video o WooCommerce): sus ajustes no se importan; revisa SEO → Local y SEO → Sitemap.',
			'redirect_invalid'     => 'Redirecciones con un origen o destino inválido (por ejemplo una expresión regular rota o un código no admitido): no se importan.',
			'redirect_existing'    => 'Redirecciones ya importadas antes (se omitieron).',
			'redirect_repaired'    => 'Redirecciones guardadas por una importación que se cortó: se dieron por importadas y se sirven al rehacer el índice.',
			'redirect_unpublished' => 'Contenidos sin publicar con una redirección de Yoast: no se importa hasta que se publiquen.',
			'option_kept'          => 'Ajustes ya personalizados en DIGITALÍSIMO (se conservaron).',
			'options_stale'        => 'Yoast está desactivado: sus ajustes pueden ser viejos y no se importó ninguno. Actívalo y vuelve a importar si son los vigentes.',
			'already_imported'     => 'Contenidos o términos ya importados cuyos datos de Yoast no cambiaron: se omitieron (no se rellena lo que vaciaste después). Marca «Importar todo de nuevo» para repetirlos.',
			'robots_kept'          => 'Contenidos con robots propios: se conservaron y no se importaron los de Yoast que no coinciden.',
			'redirect_stale'       => 'Yoast está desactivado: sus redirecciones se importaron inactivas (Yoast tampoco las servía); actívalas en SEO → Redirecciones si siguen vigentes.',
			'redirect_premium_off' => 'Yoast SEO Premium está desactivado: sus redirecciones se importaron inactivas (tampoco las servía); actívalas en SEO → Redirecciones si siguen vigentes.',
			'option_inherited'     => 'Ajustes que este sitio hereda de la red: se conservó el de la red.',
			'tax_noindex'          => 'Taxonomías o archivos de tipo que Yoast ocultaba de Google: DIGITALÍSIMO SEO no tiene ese ajuste; marca noindex en cada categoría o etiqueta que deba seguir oculta.',
			'social_vars'          => 'Títulos o descripciones sociales con variables: no se importan (DIGITALÍSIMO usa el título y la descripción SEO).',
			'stale_skipped'        => 'Contenidos con datos de otro plugin SEO (Rank Math o SEOPress) y Yoast desactivado: sus robots y su canonical de Yoast pueden ser viejos y no se importaron.',
			'redirect_regex_review'=> 'Redirecciones con una expresión regular que no se pudo traducir con certeza: se importaron inactivas; revísalas en SEO → Redirecciones antes de activarlas.',
			'redirect_post_review' => 'Contenidos con una redirección propia de Yoast (función antigua): se importó inactiva; actívala en SEO → Redirecciones si sigue vigente.',
			'redirect_external'    => 'Contenidos con una redirección de Yoast a otro dominio: no se importa (Yoast tampoco la seguía).',
			'redirect_origin_taken'=> 'Redirecciones con un origen que ya tiene otra regla en DIGITALÍSIMO: se conservó la existente.',
			'redirect_network'     => 'Redirecciones de contenidos importadas desde la red: impórtalas desde la pantalla de cada sitio.',
		);
	}

	/* ------------------------------------------------------------------ */
	/* Funciones puras.                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Traduce una plantilla de Yoast (`%%title%% %%sep%% %%sitename%%`) a las variables de DIGITALÍSIMO (`%title%`…).
	 *
	 * @return array{0:string,1:string[]} Texto traducido y variables quitadas por no tener equivalente.
	 */
	public static function translate_template( $template ) {
		return self::translate_with( $template, self::VARIABLES, 'cf_' );
	}

	/**
	 * Traduce una plantilla con variables `%%x%%` (Yoast, SEOPress) con el mapa de variables de su plugin; `%%<prefijo>campo%%`
	 * es un campo personalizado. Lo comparten los importadores.
	 *
	 * @return array{0:string,1:string[]} Texto traducido y variables quitadas por no tener equivalente.
	 */
	public static function translate_with( $template, array $variables, $custom_field_prefix ) {
		$unknown = array();
		$prefix  = (string) $custom_field_prefix;
		$text    = preg_replace_callback( '/%%([a-z0-9_-]+)%%/i', function( $m ) use ( &$unknown, $variables, $prefix ) {
			$name = strtolower( $m[1] );
			if ( isset( $variables[ $name ] ) ) return $variables[ $name ];
			if ( '' !== $prefix && 0 === strpos( $name, $prefix ) && strlen( $m[1] ) > strlen( $prefix ) ) return '%customfield(' . substr( $m[1], strlen( $prefix ) ) . ')%';
			$unknown[ $name ] = true;
			return '';
		}, (string) $template );
		$text = preg_replace( '/\s+/', ' ', (string) $text );
		// Dos separadores seguidos (quedó una variable quitada entre ellos) son uno; uno en un extremo sobra.
		$text = preg_replace( '/%sep%(\s*%sep%)+/', '%sep%', (string) $text );
		$text = preg_replace( '/^\s*(%sep%\s*)+|(\s*%sep%)+\s*$/', '', (string) $text );
		return array( trim( (string) $text ), array_keys( $unknown ) );
	}

	/**
	 * Keywords como las guarda DIGITALÍSIMO («una,dos»): la principal de Yoast y las adicionales de Premium (JSON con
	 * `keyword`, o `focuskw` en el formato antiguo), sin repetir y hasta el máximo del sitio.
	 */
	public static function focus_keywords( $focus, $extra, $max ) {
		$list  = array( (string) $focus );
		$extra = is_string( $extra ) ? json_decode( $extra, true ) : $extra;
		foreach ( is_array( $extra ) ? $extra : array() as $item ) {
			if ( is_array( $item ) ) $list[] = (string) ( $item['keyword'] ?? ( $item['focuskw'] ?? '' ) );
			elseif ( is_string( $item ) ) $list[] = $item;
		}
		$out  = array();
		$seen = array();
		foreach ( $list as $keyword ) {
			// Una coma dentro de una keyword la partiría en dos al guardarla.
			$keyword = trim( preg_replace( '/\s+/u', ' ', str_replace( ',', ' ', $keyword ) ) );
			$key     = function_exists( 'mb_strtolower' ) ? mb_strtolower( $keyword, 'UTF-8' ) : strtolower( $keyword );
			if ( '' === $keyword || isset( $seen[ $key ] ) ) continue;
			$seen[ $key ] = true;
			$out[] = $keyword;
		}
		return implode( ',', array_slice( $out, 0, max( 1, (int) $max ) ) );
	}

	private static function text( array $values, $key ) { $value = $values[ $key ] ?? ''; return is_scalar( $value ) ? trim( (string) $value ) : ''; }
	private static function flag( $value ) { return in_array( $value, array( true, 1, '1', 'on', 'true' ), true ); }

	/**
	 * Qué escribir en un contenido.
	 *
	 * @param array $y       Metas de Yoast (clave completa `_yoast_wpseo_*` => valor).
	 * @param array $current Metas actuales de DIGITALÍSIMO sin prefijo (ausente si la meta no existe).
	 * @param array $ctx     `keyword_max`; `stale`: Yoast inactivo y el contenido con datos de Rank Math, así que sus robots
	 *                       y su canonical pueden ser viejos y no se importan.
	 * @return array{set:array,notes:string[]} `set['_redirect']` es el destino de la redirección del contenido.
	 */
	public static function map_post( array $y, array $current, array $ctx = array() ) {
		$set   = array();
		$notes = array();
		$stale = ! empty( $ctx['stale'] );
		$get   = function( $key ) use ( $y ) { return self::text( $y, self::PREFIX . $key ); };
		$empty = function( $key ) use ( $current ) { return ! isset( $current[ $key ] ) || '' === $current[ $key ] || array() === $current[ $key ]; };
		foreach ( array( 'title' => 'title', 'metadesc' => 'description' ) as $from => $to ) {
			// Un valor igual al de Yoast con «%%» lo dejó crudo una importación anterior (Migrar antes de la fase 1): se repara.
			$raw = isset( $current[ $to ] ) && is_string( $current[ $to ] ) && false !== strpos( $current[ $to ], '%%' ) && $current[ $to ] === $get( $from );
			if ( '' === $get( $from ) || ( ! $empty( $to ) && ! $raw ) ) continue;
			list( $text, $unknown ) = self::translate_template( $get( $from ) );
			if ( $unknown ) $notes[] = 'title_vars';
			if ( '' !== $text ) $set[ $to ] = $text;
		}
		if ( $empty( 'keywords' ) ) {
			$keywords = self::focus_keywords( $get( 'focuskw' ), $y[ self::PREFIX . 'focuskeywords' ] ?? '', $ctx['keyword_max'] ?? 5 );
			if ( '' !== $keywords ) $set['keywords'] = $keywords;
		}
		if ( '' !== $get( 'canonical' ) && $empty( 'canonical' ) ) {
			if ( $stale ) $notes[] = 'stale_skipped'; else $set['canonical'] = $get( 'canonical' );
		}
		// Una meta de robots en 1, o la lista antigua con algo, es una decisión del sitio (también la de una importación
		// anterior que sólo trajo nofollow). Las vacías no: el editor guarda las cinco en cada guardado.
		$decided = false;
		foreach ( array( 'noindex', 'nofollow', 'noarchive', 'noimageindex', 'nosnippet' ) as $flag ) {
			if ( isset( $current[ $flag ] ) && is_scalar( $current[ $flag ] ) && '1' === (string) $current[ $flag ] ) $decided = true;
		}
		$decided = $decided || ( is_array( $current['robots'] ?? null ) && array_filter( $current['robots'] ) ) || ( is_string( $current['robots'] ?? null ) && '' !== trim( $current['robots'] ) );
		$robots  = array();
		if ( '1' === $get( 'meta-robots-noindex' ) ) $robots['noindex'] = '1';
		if ( '1' === $get( 'meta-robots-nofollow' ) ) $robots['nofollow'] = '1';
		$advanced = array_map( 'trim', explode( ',', strtolower( $get( 'meta-robots-adv' ) ) ) );
		foreach ( array( 'noimageindex', 'noarchive', 'nosnippet' ) as $flag ) if ( in_array( $flag, $advanced, true ) ) $robots[ $flag ] = '1';
		if ( $robots && ! $decided ) {
			if ( $stale ) $notes[] = 'stale_skipped'; else $set += $robots;
		} elseif ( $robots ) {
			// Con un robots propio en 1 se conservan los del sitio: lo de Yoast que no coincide se informa.
			foreach ( array_keys( $robots ) as $flag ) if ( '1' !== (string) ( is_scalar( $current[ $flag ] ?? '' ) ? ( $current[ $flag ] ?? '' ) : '' ) && ! ( 'noindex' === $flag && is_array( $current['robots'] ?? null ) && in_array( 'noindex', $current['robots'], true ) ) ) { $notes[] = 'robots_kept'; break; }
		}
		if ( in_array( $get( 'is_cornerstone' ), array( '1', 'true' ), true ) && $empty( 'pillar' ) ) $set['pillar'] = 'on';
		// Un solo juego social: el de Facebook, o el de X si no hay de Facebook (Yoast toma el de Facebook para X).
		foreach ( array( 'title' => 'social_title', 'description' => 'social_description', 'image' => 'social_image' ) as $from => $to ) {
			$facebook = $get( 'opengraph-' . $from );
			$x        = $get( 'twitter-' . $from );
			if ( '' !== $facebook && '' !== $x && $facebook !== $x ) $notes[] = 'twitter_differs';
			$value = '' !== $facebook ? $facebook : $x;
			// El front publica los textos sociales tal cual: con variables no se importan y manda el título SEO.
			if ( 'image' !== $from && false !== strpos( $value, '%%' ) ) { $notes[] = 'social_vars'; continue; }
			if ( '' !== $value && $empty( $to ) ) $set[ $to ] = $value;
		}
		if ( '' !== $get( 'bctitle' ) && $empty( 'breadcrumb_title' ) ) $set['breadcrumb_title'] = $get( 'bctitle' );
		foreach ( $y as $key => $value ) {
			if ( 0 !== strpos( (string) $key, self::PREFIX . 'primary_' ) || ! is_scalar( $value ) || ! absint( $value ) ) continue;
			$taxonomy = sanitize_key( substr( (string) $key, strlen( self::PREFIX . 'primary_' ) ) );
			if ( '' !== $taxonomy && $empty( 'primary_' . $taxonomy ) ) $set[ 'primary_' . $taxonomy ] = (string) absint( $value );
		}
		$page    = $get( 'schema_page_type' );
		$article = $get( 'schema_article_type' );
		$choice  = '';
		if ( 'FAQPage' === $page ) $choice = 'FAQPage';
		elseif ( in_array( $article, self::ARTICLE_TYPES, true ) ) $choice = 'Article';
		if ( ( '' !== $page && ! in_array( $page, array( 'WebPage', 'FAQPage' ), true ) ) || ( '' !== $article && 'None' !== $article && ! in_array( $article, self::ARTICLE_TYPES, true ) ) ) $notes[] = 'schema_other';
		if ( $choice && $empty( 'schema_type' ) ) $set['schema_type'] = $choice;
		if ( '' !== $get( 'redirect' ) ) $set['_redirect'] = $get( 'redirect' );
		$synonyms = $y[ self::PREFIX . 'keywordsynonyms' ] ?? '';
		$synonyms = is_string( $synonyms ) ? json_decode( $synonyms, true ) : $synonyms;
		if ( is_array( $synonyms ) && array_filter( array_map( function( $s ) { return is_scalar( $s ) ? trim( (string) $s ) : ''; }, $synonyms ) ) ) $notes[] = 'synonyms';
		return array( 'set' => $set, 'notes' => array_values( array_unique( $notes ) ) );
	}

	/** Qué escribir en un término (`wpseo_taxonomy_meta[taxonomía][id]`); mismas reglas: nunca pisa lo editado. */
	public static function map_term( array $y, array $current, array $ctx = array() ) {
		$set   = array();
		$notes = array();
		$empty = function( $key ) use ( $current ) { return ! isset( $current[ $key ] ) || '' === $current[ $key ]; };
		foreach ( array( 'wpseo_title' => 'title', 'wpseo_desc' => 'description' ) as $from => $to ) {
			if ( '' === self::text( $y, $from ) || ! $empty( $to ) ) continue;
			list( $text, $unknown ) = self::translate_template( self::text( $y, $from ) );
			if ( $unknown ) $notes[] = 'title_vars';
			if ( '' !== $text ) $set[ $to ] = $text;
		}
		// Como en los contenidos: sólo un noindex en 1 es una decisión del sitio (el editor del término guarda '' al desmarcar).
		if ( 'noindex' === self::text( $y, 'wpseo_noindex' ) && '1' !== (string) ( is_scalar( $current['noindex'] ?? '' ) ? ( $current['noindex'] ?? '' ) : '' ) ) $set['noindex'] = '1';
		if ( '' !== self::text( $y, 'wpseo_bctitle' ) && $empty( 'breadcrumb_title' ) ) $set['breadcrumb_title'] = self::text( $y, 'wpseo_bctitle' );
		if ( '' !== self::text( $y, 'wpseo_canonical' ) ) $notes[] = 'term_canonical';
		foreach ( array( 'wpseo_opengraph-title', 'wpseo_opengraph-description', 'wpseo_opengraph-image', 'wpseo_twitter-title', 'wpseo_twitter-description', 'wpseo_twitter-image' ) as $key ) {
			if ( '' !== self::text( $y, $key ) ) { $notes[] = 'term_social'; break; }
		}
		return array( 'set' => $set, 'notes' => array_values( array_unique( $notes ) ) );
	}

	/**
	 * Qué ajustes del sitio escribir. Un ajuste se importa sólo si el sitio no lo personalizó (no existe o tiene el valor
	 * por defecto), como en el importador de Rank Math.
	 *
	 * @param array $yo       Opciones de Yoast: titles (`wpseo_titles`), main (`wpseo`), social (`wpseo_social`).
	 * @param array $site     Opción del sitio de DIGITALÍSIMO.
	 * @param array $defaults Valores por defecto de DIGITALÍSIMO.
	 * @param array $ctx      `addons`: nombres de los complementos de Yoast con datos.
	 * @return array{set:array,notes:string[]}
	 */
	public static function map_options( array $yo, array $site, array $defaults, array $ctx = array() ) {
		$t     = (array) ( $yo['titles'] ?? array() );
		$w     = (array) ( $yo['main'] ?? array() );
		$s     = (array) ( $yo['social'] ?? array() );
		$want  = array();
		$notes = array();
		$text  = function( array $values, $key ) { return self::text( $values, $key ); };

		if ( isset( $t['separator'] ) ) {
			if ( is_string( $t['separator'] ) && isset( self::SEPARATORS[ $t['separator'] ] ) ) $want['seo_separator'] = self::SEPARATORS[ $t['separator'] ];
			else $notes[] = 'separator';
		}
		if ( '' !== $text( $t, 'website_name' ) ) $want['seo_site_name'] = $text( $t, 'website_name' );
		if ( isset( $t['company_or_person'] ) ) {
			$person = 'person' === $t['company_or_person'];
			$want['seo_organization_type'] = $person ? 'Person' : 'Organization';
			if ( $person ) $notes[] = 'person';
			else {
				if ( '' !== $text( $t, 'company_name' ) ) $want['seo_organization_name'] = $text( $t, 'company_name' );
				if ( '' !== $text( $t, 'company_logo' ) ) $want['seo_logo'] = $text( $t, 'company_logo' );
			}
		}
		if ( '' !== $text( $t, 'org-email' ) ) $want['seo_organization_email'] = $text( $t, 'org-email' );

		$common = array( 'title-home-wpseo' => 'seo_title_home', 'metadesc-home-wpseo' => 'seo_description_home', 'title-post' => 'seo_title_post', 'metadesc-post' => 'seo_description_post', 'title-page' => 'seo_title_page', 'metadesc-page' => 'seo_description_page', 'title-tax-category' => 'seo_title_taxonomy', 'metadesc-tax-category' => 'seo_description_taxonomy', 'title-author-wpseo' => 'seo_title_author', 'metadesc-author-wpseo' => 'seo_description_author' );
		foreach ( $common as $from => $to ) {
			if ( '' === $text( $t, $from ) ) continue;
			list( $translated, $unknown ) = self::translate_template( $t[ $from ] );
			if ( $unknown ) $notes[] = 'title_vars';
			if ( '' !== $translated ) $want[ $to ] = $translated;
		}
		// Sin destino propio: archivo por fecha, búsqueda y 404 (sus páginas ya salen sin indexar o con su título).
		$skip  = array( 'home-wpseo', 'author-wpseo', 'archive-wpseo', 'search-wpseo', '404-wpseo', 'post', 'page', 'attachment' );
		$types = array();
		$taxes = array();
		foreach ( $t as $key => $value ) {
			if ( ! is_scalar( $value ) || '' === trim( (string) $value ) || ! preg_match( '/^(title|metadesc)-(.+)$/', (string) $key, $m ) ) continue;
			$field = 'title' === $m[1] ? 'title' : 'description';
			if ( preg_match( '/^ptarchive-([a-z0-9_-]+)$/', $m[2], $pt ) ) {
				if ( 'attachment' === $pt[1] ) continue;
				$kind = 'type'; $name = $pt[1]; $field = 'archive_' . $field;
			} elseif ( preg_match( '/^tax-([a-z0-9_-]+)$/', $m[2], $tax ) ) {
				if ( 'category' === $tax[1] ) continue; // Ya va a la plantilla común de taxonomías.
				$kind = 'tax'; $name = $tax[1];
			} elseif ( preg_match( '/^[a-z0-9_-]+$/', $m[2] ) && ! in_array( $m[2], $skip, true ) ) {
				$kind = 'type'; $name = $m[2];
			} else {
				continue;
			}
			list( $translated, $unknown ) = self::translate_template( $value );
			if ( $unknown ) $notes[] = 'title_vars';
			if ( '' === $translated ) continue;
			if ( 'type' === $kind ) $types[ $name ][ $field ] = $translated; else $taxes[ $name ][ $field ] = $translated;
		}
		if ( $types ) $want['_type_templates'] = $types;
		if ( $taxes ) $want['_tax_templates'] = $taxes;
		foreach ( $t as $key => $value ) {
			if ( ! preg_match( '/^noindex-([a-z0-9_-]+)$/', (string) $key, $m ) || ! self::flag( $value ) ) continue;
			if ( in_array( $m[1], array( 'author-wpseo', 'author-noposts-wpseo', 'archive-wpseo', 'subpages-wpseo', 'attachment' ), true ) ) continue;
			// Por taxonomía y por archivo de tipo tampoco hay ajuste propio (sólo «Etiquetas vacías»): se informa.
			$notes[] = 0 === strpos( $m[1], 'tax-' ) || 0 === strpos( $m[1], 'ptarchive-' ) ? 'tax_noindex' : 'type_noindex';
		}
		foreach ( array( 'noindex-author-wpseo' => 'noindex_authors', 'noindex-archive-wpseo' => 'noindex_date_archives', 'disable-author' => 'seo_disable_author_archives', 'disable-date' => 'seo_disable_date_archives', 'disable-attachment' => 'seo_redirect_attachments', 'stripcategorybase' => 'seo_strip_category_base', 'breadcrumbs-display-blog-page' => 'seo_breadcrumbs_blog_page' ) as $from => $to ) {
			if ( array_key_exists( $from, $t ) ) $want[ $to ] = self::flag( $t[ $from ] ) ? 1 : 0;
		}
		// Las migas apagadas en Yoast no apagan las propias: Yoast publica el BreadcrumbList aunque no las muestre.
		$crumbs = array( 'breadcrumbs-sep' => 'seo_breadcrumbs_separator', 'breadcrumbs-home' => 'seo_breadcrumbs_home_label', 'breadcrumbs-prefix' => 'seo_breadcrumbs_prefix', 'breadcrumbs-archiveprefix' => 'seo_breadcrumbs_archive_format', 'breadcrumbs-searchprefix' => 'seo_breadcrumbs_search_format', 'breadcrumbs-404crumb' => 'seo_breadcrumbs_404_label' );
		foreach ( $crumbs as $from => $to ) {
			$value = trim( html_entity_decode( $text( $t, $from ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			if ( '' === $value || in_array( $value, self::ENGLISH_DEFAULTS, true ) ) continue;
			// Yoast guarda un prefijo («Archivo de»); los propios son formatos con %s.
			$want[ $to ] = in_array( $from, array( 'breadcrumbs-archiveprefix', 'breadcrumbs-searchprefix' ), true ) ? $value . ' %s' : $value;
		}

		foreach ( array( 'googleverify' => 'seo_verify_google', 'msverify' => 'seo_verify_bing', 'yandexverify' => 'seo_verify_yandex', 'baiduverify' => 'seo_verify_baidu' ) as $from => $to ) if ( '' !== $text( $w, $from ) ) $want[ $to ] = $text( $w, $from );
		if ( '' !== $text( $s, 'pinterestverify' ) ) $want['seo_verify_pinterest'] = $text( $s, 'pinterestverify' );
		if ( '' !== $text( $w, 'ahrefsverify' ) ) $notes[] = 'ahrefs_verify';
		if ( '' !== $text( $w, 'index_now_key' ) ) $notes[] = 'indexnow_key';

		if ( '' !== $text( $s, 'og_default_image' ) ) $want['seo_default_image'] = $text( $s, 'og_default_image' );
		$handle = ltrim( $text( $s, 'twitter_site' ), '@' );
		if ( preg_match( '#^https?://(?:www\.)?(?:twitter|x)\.com/([A-Za-z0-9_]+)#i', $handle, $m ) ) $handle = $m[1];
		$handle = preg_match( '/^[A-Za-z0-9_]{1,15}$/', $handle ) ? $handle : '';
		if ( '' !== $handle ) $want['seo_twitter_user'] = '@' . $handle;
		if ( in_array( $s['twitter_card_type'] ?? '', array( 'summary', 'summary_large_image' ), true ) ) $want['seo_twitter_card'] = $s['twitter_card_type'];
		$profiles = array();
		foreach ( array( 'facebook_site', 'instagram_url', 'linkedin_url', 'myspace_url', 'pinterest_url', 'youtube_url', 'wikipedia_url', 'mastodon_url' ) as $key ) $profiles[] = $text( $s, $key );
		foreach ( (array) ( $s['other_social_urls'] ?? array() ) as $url ) if ( is_scalar( $url ) ) $profiles[] = trim( (string) $url );
		// Yoast publica la cuenta de X entre los perfiles oficiales (sameAs).
		if ( '' !== $handle ) $profiles[] = 'https://x.com/' . $handle;
		$profiles = array_values( array_unique( array_filter( $profiles, function( $url ) { return (bool) preg_match( '#^https?://#i', $url ); } ) ) );
		if ( $profiles ) $want['_profiles'] = $profiles;
		if ( ! empty( $ctx['addons'] ) ) $notes[] = 'addons';

		// Con Yoast inactivo sus ajustes pueden ser viejos: no se importa ninguno, tampoco los que el sitio nunca guardó.
		if ( empty( $ctx['yoast_active'] ) ) {
			if ( $want ) $notes[] = 'options_stale';
			return array( 'set' => array(), 'notes' => array_values( array_unique( $notes ) ) );
		}
		// Un ajuste que el sitio no tiene se importa. Uno guardado se conserva, salvo si está en su valor por defecto: con
		// Yoast activo, lo vigente en el sitio es lo de Yoast.
		$set = array();
		foreach ( $want as $key => $value ) {
			if ( in_array( $key, array( '_profiles', '_type_templates', '_tax_templates' ), true ) ) { $set[ $key ] = $value; continue; }
			if ( ! array_key_exists( $key, $site ) ) { $set[ $key ] = $value; continue; }
			if ( (string) $site[ $key ] === (string) $value ) continue;
			$default = (string) $site[ $key ] === (string) ( $defaults[ $key ] ?? '' );
			if ( ! $default ) { $notes[] = 'option_kept'; continue; }
			$set[ $key ] = $value;
		}
		return array( 'set' => $set, 'notes' => array_values( array_unique( $notes ) ) );
	}

	/**
	 * Redirecciones de Yoast Premium como filas {origin, url, type, format}: la lista activa (`wpseo-premium-redirects-base`)
	 * o, si no existe, el formato antiguo (`wpseo-premium-redirects` y `-regex`, origen => {url, type}).
	 */
	public static function redirect_rows( array $options ) {
		$base = $options['base'] ?? null;
		if ( is_array( $base ) && $base ) return array_values( array_filter( $base, 'is_array' ) );
		$rows = array();
		foreach ( array( 'plain' => 'plain', 'regex' => 'regex' ) as $key => $format ) {
			foreach ( is_array( $options[ $key ] ?? null ) ? $options[ $key ] : array() as $origin => $redirect ) {
				if ( is_array( $redirect ) ) $rows[] = array( 'origin' => (string) $origin, 'url' => (string) ( $redirect['url'] ?? '' ), 'type' => (int) ( $redirect['type'] ?? 301 ), 'format' => $format );
			}
		}
		return $rows;
	}

	/**
	 * Traduce una regex de Yoast Premium, que se compara con la petición entera («/blog/x/»), a la tabla propia, que la
	 * compara con la ruta sin barras de los extremos («blog/x»). `^/` pasa a `^`; una `/` inicial sin ancla es un límite de
	 * segmento (`(?:^|/)`: «/blog/» no debe coincidir con «/microblog/»); `/$` final pasa a `/?$` y una `/` final sin
	 * ancla, a `(?:/|$)`; `(?i)` inicial pasa a «sin distinguir mayúsculas».
	 *
	 * @return array{0:string,1:string,2:bool} Patrón, `ignore` y si la traducción es segura. Con alternativas (`|`), otras
	 *                                         banderas, un `^` sin barra (Yoast nunca lo hacía coincidir) o más referencias en
	 *                                         el destino que grupos, no lo es: la regla entra inactiva.
	 */
	/** Si la regex tiene una alternativa de primer nivel («/a|/b»): fuera de grupos y de clases no se puede traducir. */
	private static function top_level_alternation( $pattern ) {
		$depth = 0;
		$class = false;
		for ( $i = 0, $len = strlen( $pattern ); $i < $len; $i++ ) {
			$c = $pattern[ $i ];
			if ( '\\' === $c ) { $i++; continue; }
			if ( $class ) { if ( ']' === $c ) $class = false; continue; }
			if ( '[' === $c ) $class = true;
			elseif ( '(' === $c ) $depth++;
			elseif ( ')' === $c ) $depth = max( 0, $depth - 1 );
			elseif ( '|' === $c && 0 === $depth ) return true;
		}
		return false;
	}

	public static function translate_regex( $pattern, $target = '', $home_path = '/' ) {
		$pattern = (string) $pattern;
		$ignore  = '';
		$certain = true;
		if ( preg_match( '/^\(\?([a-zA-Z]+)\)/', $pattern, $flags ) ) {
			if ( 'i' === $flags[1] ) $ignore = 'case'; else $certain = false;
			$pattern = substr( $pattern, strlen( $flags[0] ) );
		}
		if ( self::top_level_alternation( $pattern ) ) $certain = false;
		// Barra inicial, también escapada («\/»).
		$anchored = '^' === substr( $pattern, 0, 1 );
		$body     = $anchored ? substr( $pattern, 1 ) : $pattern;
		$lead     = 0 === strpos( $body, '\\/' ) ? 2 : ( 0 === strpos( $body, '/' ) ? 1 : 0 );
		if ( $lead ) $body = substr( $body, $lead );
		elseif ( $anchored ) $certain = false;
		// Una «/» o un «^/» inicial dentro de un grupo («(/blog)/…», «(?:^/a|^/b)») no se puede adaptar.
		if ( ! $lead && preg_match( '#^\((\?:)?\^?\\\\?/#', $body ) ) $certain = false;
		// En un sitio en subcarpeta no se sabe si Yoast compara con «/sub/x/» o con «/x/»: se quita la subcarpeta si el patrón
		// la trae, pero la regla entra inactiva para que el dueño la pruebe.
		$base = trim( (string) $home_path, '/' );
		if ( '' !== $base ) {
			$certain = false;
			foreach ( array( $base . '/', str_replace( '/', '\\/', $base ) . '\\/' ) as $candidate ) if ( $anchored && $lead && 0 === strpos( $body, $candidate ) ) { $body = substr( $body, strlen( $candidate ) ); break; }
		}
		// Final: la ruta propia nunca lleva barra final, así que «/blog/(.*)» debe cubrir también «blog» (el índice de la
		// sección, que en Yoast era «/blog/» con $1 vacío) y «/x/» cubre «x».
		$end = '';
		$tails = array(
			'/(.*)$' => '(?:/(.*))?$', '\\/(.*)$' => '(?:/(.*))?$', '/.*$' => '(?:/.*)?$', '\\/.*$' => '(?:/.*)?$',
			'/(.*)' => '(?:/(.*)|$)', '\\/(.*)' => '(?:/(.*)|$)', '/.*' => '(?:/.*|$)', '\\/.*' => '(?:/.*|$)',
			'\\/?$' => '/?$', '/?$' => '/?$', '\\/$' => '/?$', '/$' => '/?$', '\\/' => '(?:/|$)', '/' => '(?:/|$)',
		);
		foreach ( $tails as $tail => $replace ) {
			$len = strlen( $tail );
			if ( strlen( $body ) > $len && substr( $body, -$len ) === $tail && '\\' !== substr( $body, -$len - 1, 1 ) ) { $body = substr( $body, 0, -$len ); $end = $replace; break; }
		}
		// La query se compara como «ruta?query»: la ruta no lleva la barra que Yoast veía antes del «?».
		$body = str_replace( '/\\?', '/?\\?', $body );
		if ( '' === $body || '$' === $body ) $certain = false;
		$pattern = ( $anchored ? '^' : ( $lead ? '(?:^|/)' : '' ) ) . $body . $end;
		$groups  = preg_match_all( '/(?<!\\\\)\((?!\?)/', $pattern );
		if ( preg_match_all( '/\$(\d{1,2})/', (string) $target, $refs ) && max( array_map( 'intval', $refs[1] ) ) > $groups ) $certain = false;
		return array( $pattern, $ignore, $certain );
	}

	/**
	 * Datos de una redirección de Yoast para `Digitalisimo_Integrations_Redirections::save()`, o null.
	 *
	 * Una regex se traduce con `translate_regex()`; si no es segura entra inactiva y con `_note` (el dueño la revisa). Un
	 * destino relativo de Yoast se resuelve con la portada y sin la subcarpeta del sitio, y lleva barra final si los
	 * enlaces del sitio la llevan.
	 *
	 * @param array  $row       {origin, url, type, format}.
	 * @param string $home_path Ruta de la portada («/» o «/sub/»).
	 * @param bool   $slash     Si los enlaces permanentes terminan en barra.
	 */
	public static function map_redirection( array $row, $home_path = '/', $slash = true ) {
		$type = (int) ( $row['type'] ?? 301 );
		if ( ! in_array( $type, array( 301, 302, 307, 410, 451 ), true ) ) return null;
		$origin = trim( (string) ( $row['origin'] ?? '' ) );
		if ( '' === $origin || preg_match( '/[\x00-\x1F\x7F]/', $origin ) ) return null;
		$regex   = 'regex' === ( $row['format'] ?? 'plain' );
		$key     = 'yoast:' . md5( ( $regex ? 'regex' : 'plain' ) . '|' . $origin );
		$ignore  = '';
		$certain = true;
		$to      = trim( (string) ( $row['url'] ?? '' ) );
		if ( $regex ) list( $origin, $ignore, $certain ) = self::translate_regex( $origin, $to, $home_path );
		if ( in_array( $type, array( 410, 451 ), true ) ) {
			$to = '';
		} elseif ( '' === $to || preg_match( '/[\x00-\x1F\x7F]/', $to ) ) {
			return null;
		} elseif ( ! preg_match( '#^https?://#i', $to ) ) {
			if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $to ) || 0 === strpos( $to, '//' ) ) return null;
			$path = ltrim( $to, '/' );
			$base = trim( (string) $home_path, '/' );
			if ( '' !== $base && ( $path === $base || 0 === strpos( $path, $base . '/' ) ) ) $path = ltrim( (string) substr( $path, strlen( $base ) ), '/' );
			if ( $slash && '' !== $path && ! preg_match( '/[?#$]|\.[a-z0-9]{1,5}$/i', $path ) ) $path = rtrim( $path, '/' ) . '/';
			$to = '/' . $path;
		}
		$data = array(
			'sources'     => array( array( 'pattern' => $origin, 'comparison' => $regex ? 'regex' : 'exact', 'ignore' => $ignore ) ),
			'url_to'      => $to,
			'header_code' => $type,
			'status'      => $certain ? 'active' : 'inactive',
			'origin'      => 'yoast',
			'import_key'  => $key,
		);
		if ( ! $certain ) $data['_note'] = 'redirect_regex_review';
		return $data;
	}

	/* ------------------------------------------------------------------ */
	/* Tarea por lotes.                                                     */
	/* ------------------------------------------------------------------ */

	private static function ctx() {
		$max = class_exists( 'Digitalisimo_Integrations_SEO_Resolver' ) ? (int) Digitalisimo_Integrations_SEO_Resolver::option( 'keyword_max_count', 5 ) : 5;
		return array( 'keyword_max' => $max > 0 ? $max : 5, 'yoast_active' => self::yoast_active() );
	}

	/**
	 * Archivo activo (en el sitio o en toda la red) con ese nombre en una carpeta que empieza así: Yoast sigue siendo Yoast
	 * en `wordpress-seo-old/` (revisión crítica de la fase 2b; DIGITALÍSIMO Migración lo reconoce igual). '' si no hay.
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

	/** Si Yoast SEO (o Premium) está activo en el sitio actual: sus datos son los vigentes. Lee opciones, también en red. */
	public static function yoast_active() {
		return '' !== self::active_file( 'wp-seo.php', 'wordpress-seo' ) || '' !== self::active_file( 'wp-seo-premium.php', 'wordpress-seo-premium' );
	}

	/** Lo mismo, con el nombre que pregunta DIGITALÍSIMO Migración (si Migrar lo ve activo y aquí no, no lo retira). */
	public static function source_active() { return self::yoast_active(); }

	/**
	 * Si Yoast SEO Premium sirve sus redirecciones en el sitio actual: Premium activo y Yoast gratuito también (Premium no
	 * carga sin él). Con Premium desactivado nadie las servía: se importan inactivas y no retienen a Yoast.
	 */
	public static function premium_active() {
		$premium = self::active_file( 'wp-seo-premium.php', 'wordpress-seo-premium' );
		if ( '' === $premium ) return false;
		// Un Premium antiguo era autónomo: traía Yoast dentro (su wp-seo-main.php) y servía sus redirecciones solo.
		return '' !== self::active_file( 'wp-seo.php', 'wordpress-seo' ) || ( defined( 'WP_PLUGIN_DIR' ) && is_file( WP_PLUGIN_DIR . '/' . dirname( $premium ) . '/wp-seo-main.php' ) );
	}

	/**
	 * Lo que dejaría de publicarse igual si se retira Yoast ahora (fase 2b de docs/fusion/seo-lo-mejor.md): DIGITALÍSIMO
	 * Migración lo pregunta en cada sitio después de importar y, si algo cambiaría, deja Yoast activo y lo dice. Vacío si
	 * Yoast no está activo aquí (no publica nada) o si DIGITALÍSIMO SEO ya publica lo mismo. Compara con los valores
	 * efectivos (sitio → red → defecto): lo que el sitio hereda de la red y no coincide también cuenta.
	 *
	 * @return string[]
	 */
	public static function retire_gaps() {
		if ( ! self::yoast_active() ) return array();
		$yo   = array( 'titles' => (array) get_option( 'wpseo_titles', array() ), 'main' => (array) get_option( 'wpseo', array() ), 'social' => (array) get_option( 'wpseo_social', array() ) );
		$ours = array();
		foreach ( array( 'seo_verify_google', 'seo_verify_bing', 'seo_verify_yandex', 'seo_verify_baidu', 'seo_verify_pinterest', 'seo_strip_category_base' ) as $key ) $ours[ $key ] = Digitalisimo_Integrations_SEO_Resolver::option( $key, '' );
		foreach ( array( 'seo_redirect_enabled', 'enable_seo', 'sitemap_enabled', 'seo_breadcrumbs' ) as $key ) $ours[ $key ] = Digitalisimo_Integrations_SEO_Resolver::option( $key, 1 );
		foreach ( array( 'noindex_authors', 'noindex_date_archives', 'seo_disable_author_archives', 'seo_disable_date_archives', 'seo_redirect_attachments' ) as $key ) $ours[ $key ] = Digitalisimo_Integrations_SEO_Resolver::option( $key, 0 );
		$served  = self::premium_active() && self::redirect_rows( self::redirect_options() );
		$missing = array();
		if ( $served ) {
			$home  = self::home_path();
			$slash = '/' === substr( (string) get_option( 'permalink_structure' ), -1 );
			foreach ( self::redirect_rows( self::redirect_options() ) as $row ) {
				$data = self::map_redirection( $row, $home, $slash );
				// Una fila que no se puede traducir (sin destino, código desconocido) Premium tampoco la servía.
				if ( $data && ! Digitalisimo_Integrations_Redirections::serves( $data['import_key'], $data['sources'][0], $data['url_to'] ) ) $missing[] = self::excerpt( (string) ( $row['origin'] ?? '' ) );
			}
		}
		return self::retire_gaps_from( $yo, $ours, array( 'served' => $served, 'missing' => $missing ), array( 'breadcrumbs_used' => self::uses_content( array( '[wpseo_breadcrumb', '<!-- wp:yoast-seo/breadcrumbs' ) ) ) );
	}

	/** ¿Algún contenido publicado (o su contenido de Elementor) usa estos fragmentos? */
	private static function uses_content( array $needles ) {
		global $wpdb;
		if ( ! isset( $wpdb->posts ) ) return false;
		$like = array();
		foreach ( $needles as $needle ) $like[] = $wpdb->prepare( 'post_content LIKE %s', '%' . $wpdb->esc_like( $needle ) . '%' );
		return (bool) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status IN ('publish','private','future') AND ( " . implode( ' OR ', $like ) . ' ) LIMIT 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- partes preparadas arriba.
	}

	/**
	 * Parte pura de retire_gaps(). `$yo`: opciones de Yoast (titles, main, social); `$ours`: valores efectivos de
	 * DIGITALÍSIMO SEO; `$redirects`: `served` (Premium activo con redirecciones) y `missing` (las que no sirve).
	 * La verificación de Ahrefs, la clave IndexNow y lo demás sin destino no cambian lo que ve Google: van al informe.
	 *
	 * @return string[]
	 */
	public static function retire_gaps_from( array $yo, array $ours, array $redirects, array $ctx = array() ) {
		$main   = (array) ( $yo['main'] ?? array() );
		$social = (array) ( $yo['social'] ?? array() );
		$titles = (array) ( $yo['titles'] ?? array() );
		$code   = function( $value ) { return class_exists( 'Digitalisimo_Integrations_Verification' ) ? Digitalisimo_Integrations_Verification::sanitize_code( $value ) : trim( is_scalar( $value ) ? (string) $value : '' ); };
		$gaps   = array();
		$bad    = array();
		foreach ( array( 'Google' => array( $main['googleverify'] ?? '', 'seo_verify_google' ), 'Bing' => array( $main['msverify'] ?? '', 'seo_verify_bing' ), 'Yandex' => array( $main['yandexverify'] ?? '', 'seo_verify_yandex' ), 'Baidu' => array( $main['baiduverify'] ?? '', 'seo_verify_baidu' ), 'Pinterest' => array( $social['pinterestverify'] ?? '', 'seo_verify_pinterest' ) ) as $label => $pair ) {
			$theirs = $code( $pair[0] );
			if ( '' !== $theirs && $theirs !== $code( $ours[ $pair[1] ] ?? '' ) ) $bad[] = $label;
		}
		if ( $bad ) $gaps[] = sprintf( 'su código de verificación de %s no es el que publicaría DIGITALÍSIMO SEO (este sitio tiene otro o lo hereda de la red)', implode( ', ', $bad ) );
		$strip = self::flag( $titles['stripcategorybase'] ?? false );
		if ( $strip !== (bool) (int) ( $ours['seo_strip_category_base'] ?? 0 ) ) $gaps[] = $strip ? 'Yoast quita la base de las categorías y DIGITALÍSIMO SEO no la quitaría (este sitio o la red lo tienen así): sus URL cambiarían' : 'DIGITALÍSIMO SEO quitaría la base de las categorías y Yoast no la quita (lo hereda de la red): sus URL cambiarían';
		// Revisión crítica: DIGITALÍSIMO SEO apagado dejaría el sitio sin SEO; sin su mapa, sin mapa (Yoast lo trae encendido).
		if ( array_key_exists( 'enable_seo', $ours ) && ! (int) $ours['enable_seo'] ) $gaps[] = 'DIGITALÍSIMO SEO está apagado en este sitio (Ajustes → SEO): al retirar Yoast se quedaría sin títulos, descripciones, canonical ni robots';
		if ( array_key_exists( 'sitemap_enabled', $ours ) && ! (int) $ours['sitemap_enabled'] && ( ! array_key_exists( 'enable_xml_sitemap', $main ) || self::flag( $main['enable_xml_sitemap'] ) ) ) $gaps[] = 'el mapa del sitio de DIGITALÍSIMO SEO está apagado y Yoast publica el suyo';
		// Robots de los archivos de autores y fechas y de los adjuntos, sólo si Yoast los guardó.
		$robots = array( 'noindex-author-wpseo' => array( 'noindex_authors', 'los archivos de autores (noindex)' ), 'noindex-archive-wpseo' => array( 'noindex_date_archives', 'los archivos por fecha (noindex)' ), 'disable-author' => array( 'seo_disable_author_archives', 'los archivos de autores (desactivados)' ), 'disable-date' => array( 'seo_disable_date_archives', 'los archivos por fecha (desactivados)' ), 'disable-attachment' => array( 'seo_redirect_attachments', 'los adjuntos (redirigidos a su contenido)' ) );
		$differ = array();
		foreach ( $robots as $from => $to ) {
			if ( array_key_exists( $from, $titles ) && array_key_exists( $to[0], $ours ) && self::flag( $titles[ $from ] ) !== (bool) (int) $ours[ $to[0] ] ) $differ[] = $to[1];
		}
		if ( $differ ) $gaps[] = sprintf( 'Yoast trata distinto %s que DIGITALÍSIMO SEO (este sitio lo tiene editado o lo hereda de la red)', implode( ', ', $differ ) );
		if ( ! empty( $ctx['breadcrumbs_used'] ) && array_key_exists( 'seo_breadcrumbs', $ours ) && ! (int) $ours['seo_breadcrumbs'] ) $gaps[] = 'hay contenidos con las migas de Yoast y las migas de DIGITALÍSIMO SEO están apagadas: no se pintarían';
		if ( ! empty( $redirects['served'] ) && empty( $ours['seo_redirect_enabled'] ) ) $gaps[] = 'las redirecciones de DIGITALÍSIMO SEO están apagadas (SEO → Redirecciones): las de Yoast SEO Premium dejarían de funcionar';
		elseif ( ! empty( $redirects['served'] ) && ! empty( $redirects['missing'] ) ) {
			$n      = count( $redirects['missing'] );
			$gaps[] = sprintf( 1 === $n ? '%d redirección de Yoast SEO Premium no quedó activa en DIGITALÍSIMO SEO (%s): revísala y actívala en SEO → Redirecciones' : '%d redirecciones de Yoast SEO Premium no quedaron activas en DIGITALÍSIMO SEO (%s): revísalas y actívalas en SEO → Redirecciones', $n, implode( ', ', array_slice( array_map( 'strval', (array) $redirects['missing'] ), 0, 5 ) ) );
		}
		return $gaps;
	}

	/**
	 * Si la red debe encolar un sitio: con datos de Yoast, y Yoast activo o sin datos propios ni de otro plugin SEO. Un residuo
	 * de Yoast en un sitio que ya pasó a otro plugin pisaría el estado vigente (pura).
	 */
	public static function should_queue( $any, $yoast_active, $own_data, $rankmath_data ) {
		return (bool) $any && ( $yoast_active || ( ! $own_data && ! $rankmath_data ) );
	}

	/** Si un trabajo en curso lleva cinco minutos sin avanzar (un corte a mitad de lote): se reprograma (pura). */
	public static function stalled( array $job, $now ) {
		return 'running' === ( $job['status'] ?? '' ) && (int) $now - (int) ( $job['tick'] ?? 0 ) > 5 * 60;
	}

	/** Si el sitio ya tiene metas propias con valor, o datos de otro plugin SEO (Rank Math o SEOPress). */
	private static function site_data() {
		global $wpdb;
		$own = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key LIKE %s AND meta_value <> '' LIMIT 1", $wpdb->esc_like( 'digitalisimo_seo_' ) . '%' ) );
		$rm  = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key LIKE %s OR meta_key LIKE %s LIMIT 1", $wpdb->esc_like( 'rank_math_' ) . '%', $wpdb->esc_like( '_seopress_' ) . '%' ) ) || (bool) get_option( 'rank-math-options-general' ) || (bool) get_option( 'seopress_titles_option_name' );
		return array( 'own' => $own, 'rankmath' => $rm );
	}

	/** Metas de un objeto: las de Yoast (con su clave completa) y las propias (sin prefijo), desserializadas. */
	private static function split_meta( array $all ) {
		$y       = array();
		$current = array();
		foreach ( $all as $key => $values ) {
			$value = Digitalisimo_Integrations_RankMath_Import::value( is_array( $values ) ? ( $values[0] ?? '' ) : $values );
			if ( 0 === strpos( (string) $key, self::PREFIX ) ) $y[ $key ] = $value;
			elseif ( 0 === strpos( (string) $key, 'digitalisimo_seo_' ) ) $current[ substr( (string) $key, 17 ) ] = $value;
		}
		return array( $y, $current );
	}

	/** Valor saneado para una meta propia: el mismo saneado que el importador de Rank Math (plantillas como en el editor). */
	private static function clean( $key, $value ) { return Digitalisimo_Integrations_RankMath_Import::clean_meta( $key, $value ); }

	/** Huella de unas metas de Yoast, sin lo que Yoast recalcula solo (puntuaciones, tiempo de lectura, sello de WordProof). */
	public static function fingerprint( array $values ) {
		foreach ( array_keys( $values ) as $key ) if ( preg_match( '/(linkdex|_score|estimated-reading-time-minutes|wordproof_timestamp)$/', (string) $key ) ) unset( $values[ $key ] );
		ksort( $values );
		return md5( serialize( $values ) );
	}

	/** Tras cinco lotes seguidos sin avanzar (un fatal que se repite en el mismo elemento) el trabajo se detiene (pura). */
	public static function give_up( array $job ) { return (int) ( $job['stuck'] ?? 0 ) >= 5; }

	/** Texto corto para los ejemplos del informe, sin cortar un carácter UTF-8 a la mitad. */
	private static function excerpt( $text ) { return function_exists( 'mb_substr' ) ? mb_substr( (string) $text, 0, 80, 'UTF-8' ) : substr( (string) $text, 0, 80 ); }

	/** ¿Existe el término en este sitio? get_term() y, si su taxonomía no está registrada aquí (red), por SQL. */
	private static function term_here( $term_id ) {
		$term = get_term( $term_id );
		if ( $term && ! is_wp_error( $term ) ) return true;
		if ( ! is_wp_error( $term ) || 'invalid_taxonomy' !== $term->get_error_code() ) return false;
		global $wpdb;
		return isset( $wpdb->term_taxonomy ) && (bool) $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d LIMIT 1", (int) $term_id ) );
	}

	private static function known_keys() { $keys = get_option( self::KEYS, array() ); return is_array( $keys ) ? $keys : array(); }

	private static function home_path() { return (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ); }

	private static function import_key_exists( $key ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Digitalisimo_Integrations_Redirections::table() . ' WHERE import_key = %s', $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * 301 inactiva desde la URL de un contenido publicado a su destino de Yoast. Es una función antigua de Yoast (el campo
	 * ya no existe), así que el dato puede ser viejo: entra inactiva y el dueño la activa. true, o el código de la nota.
	 */
	private static function post_redirect( $post_id, $target ) {
		if ( 'publish' !== get_post_status( $post_id ) ) return 'redirect_unpublished';
		// Desde la red (switch_to_blog) get_permalink() puede calcular mal la dirección de tipos propios.
		if ( function_exists( 'ms_is_switched' ) && ms_is_switched() ) return 'redirect_network';
		// Yoast la seguía con wp_safe_redirect(): a otro dominio no salía.
		$host = (string) wp_parse_url( (string) $target, PHP_URL_HOST );
		if ( '' !== $host && strtolower( $host ) !== strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) ) return 'redirect_external';
		list( $path ) = Digitalisimo_Integrations_Redirections::relative( (string) get_permalink( $post_id ), self::home_path() );
		if ( '' === $path ) return 'redirect_invalid'; // La portada nunca es un origen.
		$key  = 'yoast-post:' . (int) $post_id;
		$keys = self::known_keys();
		if ( isset( $keys[ $key ] ) || self::import_key_exists( $key ) ) return 'redirect_existing';
		$source = array( 'pattern' => $path, 'comparison' => 'exact' );
		if ( Digitalisimo_Integrations_Redirections::origin_taken( $source ) ) return 'redirect_origin_taken';
		Digitalisimo_Integrations_Redirections::maybe_install();
		$saved = Digitalisimo_Integrations_Redirections::save( array( 'sources' => array( $source ), 'url_to' => (string) $target, 'header_code' => 301, 'status' => 'inactive', 'origin' => 'yoast', 'import_key' => $key ), 0, false );
		if ( is_wp_error( $saved ) ) return 'redirect_invalid';
		$keys[ $key ] = 1;
		update_option( self::KEYS, $keys, false );
		return true;
	}

	/**
	 * Importa las metas de Yoast de un contenido. Lo usa la fase de contenidos y el importador sin pantalla de
	 * `Digitalisimo_Integrations_SEO::import_legacy()` («Migrar» de DIGITALÍSIMO Migración).
	 *
	 * La meta `DONE_META` guarda la huella de las metas de Yoast importadas: mientras no cambien, volver a importar no
	 * rellena lo que el dueño vació (`skipped`); si cambiaron en Yoast, o con `force`, se importa de nuevo. Con Yoast
	 * inactivo y datos de otro plugin SEO en el contenido, sus robots y su canonical de Yoast pueden ser viejos (`stale`).
	 *
	 * @return array{written:int,redirected:bool,notes:string[]} Metas escritas, si creó la redirección y notas.
	 */
	public static function import_post( $post_id, array $ctx = array() ) {
		$all = (array) get_post_meta( $post_id );
		list( $y, $current ) = self::split_meta( $all );
		$print = self::fingerprint( $y );
		$mark  = $all[ self::DONE_META ] ?? '';
		$ctx   = $ctx ? $ctx : self::ctx();
		if ( empty( $ctx['force'] ) && $print === (string) ( is_array( $mark ) ? ( $mark[0] ?? '' ) : $mark ) ) return array( 'written' => 0, 'redirected' => false, 'notes' => array(), 'skipped' => true );
		$ctx['stale'] = empty( $ctx['yoast_active'] ) && (bool) preg_grep( '/^(rank_math_|_seopress_)/', array_map( 'strval', array_keys( $all ) ) );
		$result     = self::map_post( $y, $current, $ctx );
		$redirected = false;
		if ( isset( $result['set']['_redirect'] ) ) {
			$done = self::post_redirect( $post_id, $result['set']['_redirect'] );
			if ( true === $done ) { $redirected = true; $result['notes'][] = 'redirect_post_review'; } else $result['notes'][] = $done;
			unset( $result['set']['_redirect'] );
		}
		$written = 0;
		foreach ( $result['set'] as $key => $value ) {
			$value = self::clean( $key, $value );
			if ( '' === $value ) continue;
			update_post_meta( $post_id, 'digitalisimo_seo_' . $key, $value );
			$written++;
		}
		// Si la redirección quedó pendiente por correr desde la red, la pantalla del sitio debe poder retomarla.
		// Sin marca si algo quedó pendiente: la redirección desde la red, o robots y canonical omitidos por viejos (al activar
		// Yoast, otra importación los trae).
		if ( ! array_intersect( array( 'redirect_network', 'stale_skipped' ), $result['notes'] ) ) update_post_meta( $post_id, self::DONE_META, $print );
		return array( 'written' => $written, 'redirected' => $redirected, 'notes' => $result['notes'] );
	}

	/** Cuánto hay de Yoast en este sitio. */
	public static function detect() {
		global $wpdb;
		$terms = 0;
		foreach ( (array) get_option( 'wpseo_taxonomy_meta', array() ) as $list ) $terms += is_array( $list ) ? count( $list ) : 0;
		$out = array(
			'posts'        => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) ),
			'terms'        => $terms,
			'options'      => (bool) ( get_option( 'wpseo_titles' ) || get_option( 'wpseo' ) ),
			'redirections' => count( self::redirect_rows( self::redirect_options() ) ),
		);
		$out['any'] = $out['posts'] || $out['terms'] || $out['options'] || $out['redirections'];
		return $out;
	}

	private static function redirect_options() {
		return array( 'base' => get_option( 'wpseo-premium-redirects-base', null ), 'plain' => get_option( 'wpseo-premium-redirects', array() ), 'regex' => get_option( 'wpseo-premium-redirects-regex', array() ) );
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
		// Si la petición se corta a mitad de lote, este evento la retoma (el cerrojo caduca antes); `stuck` cuenta los
		// intentos seguidos sin avanzar.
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

	/** Ajustes del sitio. Públicas, como las demás fases, para la prueba. */
	public static function phase_options( array &$job ) {
		$yo = array( 'titles' => (array) get_option( 'wpseo_titles', array() ), 'main' => (array) get_option( 'wpseo', array() ), 'social' => (array) get_option( 'wpseo_social', array() ) );
		if ( ! array_filter( $yo ) ) return true;
		$addons = array();
		foreach ( self::ADDONS as $option => $label ) if ( get_option( $option ) ) $addons[] = $label;
		$site   = (array) get_option( Digitalisimo_Integrations_Settings::OPTION, array() );
		$result = self::map_options( $yo, $site, Digitalisimo_Integrations_Settings::defaults(), array( 'addons' => $addons ) + self::ctx() );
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
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE post_id > %d AND meta_key LIKE %s ORDER BY post_id ASC LIMIT %d", (int) $job['cursor'], $wpdb->esc_like( self::PREFIX ) . '%', self::BATCH ) ) );
		if ( ! $ids ) return true;
		update_meta_cache( 'post', $ids );
		$ctx = self::ctx() + array( 'force' => ! empty( $job['force'] ) );
		foreach ( $ids as $id ) {
			$result = self::import_post( $id, $ctx );
			if ( ! empty( $result['skipped'] ) ) { self::note( $job, array( 'already_imported' ) ); $job['cursor'] = $id; continue; }
			if ( $result['written'] ) self::count( $job, 'posts' );
			if ( $result['redirected'] ) self::count( $job, 'redirections' );
			self::note( $job, $result['notes'], (string) $id );
			$job['cursor'] = $id;
		}
		return count( $ids ) < self::BATCH;
	}

	public static function phase_terms( array &$job ) {
		$pairs = array();
		foreach ( (array) get_option( 'wpseo_taxonomy_meta', array() ) as $terms ) {
			if ( ! is_array( $terms ) ) continue;
			foreach ( $terms as $term_id => $values ) if ( is_array( $values ) && absint( $term_id ) ) $pairs[] = array( absint( $term_id ), $values );
		}
		$slice = array_slice( $pairs, (int) $job['cursor'], self::BATCH );
		$ctx   = self::ctx();
		foreach ( $slice as $pair ) {
			list( $term_id, $values ) = $pair;
			// Un término borrado deja su fila en la opción de Yoast. Desde la red, el de una taxonomía que sólo registra el
			// subsitio da invalid_taxonomy: existe en sus tablas y se importa (revisión crítica M2).
			if ( ! self::term_here( $term_id ) ) continue;
			$all   = (array) get_term_meta( $term_id );
			$print = self::fingerprint( $values );
			$mark  = $all[ self::DONE_META ] ?? '';
			// Ya importado y sin cambios en Yoast: no se rellena lo que el dueño vació.
			if ( empty( $job['force'] ) && $print === (string) ( is_array( $mark ) ? ( $mark[0] ?? '' ) : $mark ) ) { self::note( $job, array( 'already_imported' ) ); continue; }
			list( , $current ) = self::split_meta( $all );
			$result = self::map_term( $values, $current, $ctx );
			foreach ( $result['set'] as $key => $value ) update_term_meta( $term_id, 'digitalisimo_seo_' . $key, self::clean( $key, $value ) );
			update_term_meta( $term_id, self::DONE_META, $print );
			if ( $result['set'] ) self::count( $job, 'terms' );
			self::note( $job, $result['notes'], 'term:' . $term_id );
		}
		$job['cursor'] = (int) $job['cursor'] + count( $slice );
		return $job['cursor'] >= count( $pairs );
	}

	public static function phase_redirections( array &$job ) {
		$rows = self::redirect_rows( self::redirect_options() );
		if ( ! $rows ) return true; // Las redirecciones de contenidos entran inactivas: no hace falta rehacer el índice.
		Digitalisimo_Integrations_Redirections::maybe_install();
		$home  = self::home_path();
		$slash = '/' === substr( (string) get_option( 'permalink_structure' ), -1 );
		$slice  = array_slice( $rows, (int) $job['cursor'], self::BATCH );
		$keys   = self::known_keys();
		// Las sirve Premium (con Yoast gratuito): sin él activo, ninguna se servía.
		$active = self::premium_active();
		$off    = $active ? '' : ( self::yoast_active() ? 'redirect_premium_off' : 'redirect_stale' );
		foreach ( $slice as $row ) {
			$data  = self::map_redirection( $row, $home, $slash );
			$where = self::excerpt( $row['origin'] ?? '' );
			if ( ! $data ) { self::note( $job, array( 'redirect_invalid' ), $where ); continue; }
			// Ya importada, aunque el dueño la haya borrado después: no se recrea.
			if ( isset( $keys[ $data['import_key'] ] ) ) { self::note( $job, array( 'redirect_existing' ) ); continue; }
			// Guardada por una importación cortada antes de anotarla: se anota (el índice se rehace al terminar la fase).
			if ( self::import_key_exists( $data['import_key'] ) ) { $keys[ $data['import_key'] ] = 1; self::note( $job, array( 'redirect_repaired' ) ); continue; }
			if ( Digitalisimo_Integrations_Redirections::origin_taken( $data['sources'][0] ) ) { self::note( $job, array( 'redirect_origin_taken' ), $where ); continue; }
			$review = $data['_note'] ?? '';
			unset( $data['_note'] );
			// Sin Premium sirviéndolas (Yoast o Premium desactivados): entran inactivas para que el dueño decida.
			if ( ! $active ) { $data['status'] = 'inactive'; if ( ! $review ) $review = $off; }
			$saved = Digitalisimo_Integrations_Redirections::save( $data, 0, false );
			if ( is_wp_error( $saved ) ) { self::note( $job, array( 'redirect_invalid' ), $where ); continue; }
			$keys[ $data['import_key'] ] = 1;
			self::count( $job, 'redirections' );
			if ( $review ) self::note( $job, array( $review ), $where );
		}
		update_option( self::KEYS, $keys, false );
		$job['cursor'] = (int) $job['cursor'] + count( $slice );
		$finished      = $job['cursor'] >= count( $rows );
		if ( $finished ) Digitalisimo_Integrations_Redirections::refresh_index();
		return $finished;
	}

	/* ------------------------------------------------------------------ */
	/* Administración.                                                      */
	/* ------------------------------------------------------------------ */

	public static function handle_start() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'digitalisimo_seo_yoast_import' ) ) wp_die( 'No autorizado.' );
		self::start( ! empty( $_POST['digitalisimo_yoast_force'] ) ); // phpcs:ignore WordPress.Security.NonceVerification -- verificado arriba.
		self::run_batch(); // El primer lote corre ya: en sitios pequeños la importación termina aquí.
		wp_safe_redirect( admin_url( 'admin.php?page=digitalisimo-seo-import&yoast=started' ) );
		exit;
	}

	/** En una red encola cada sitio con datos de Yoast; cada uno se importa en sus propias peticiones. */
	public static function handle_network() {
		if ( ! is_multisite() || ! current_user_can( 'manage_network_options' ) || ! is_super_admin() || ! check_admin_referer( 'digitalisimo_seo_yoast_network', 'digitalisimo_yoast_nonce' ) ) wp_die( 'No autorizado.' );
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
				if ( self::should_queue( true, self::yoast_active(), $data['own'], $data['rankmath'] ) ) { self::start(); $queued++; } else $skipped++;
			}
			restore_current_blog();
		}
		wp_safe_redirect( network_admin_url( 'admin.php?page=digitalisimo-network-seo&tab=import&yoast_queued=' . $queued . '&yoast_skipped=' . $skipped ) );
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
		if ( $found['any'] && 'running' !== ( $job['status'] ?? '' ) && ! self::yoast_active() ) {
			$data = self::site_data();
			echo '<div class="notice notice-warning inline"><p>Yoast SEO está desactivado, así que lo que guardó puede ser viejo. Con Yoast desactivado el importador no trae ningún ajuste del sitio, importa inactivas todas las redirecciones (las de Premium y las de contenidos)' . ( $data['own'] || $data['rankmath'] ? ', no trae robots ni canonical de los contenidos con datos de otro plugin SEO' : '' ) . ' y nunca pisa lo editado. Si Yoast es lo vigente, actívalo antes de importar. Revisa el informe al terminar.</p></div>';
		}
		echo '<h2>Importar desde Yoast SEO</h2><p>Trae a DIGITALÍSIMO SEO los datos que Yoast SEO y Yoast SEO Premium guardaron en este sitio, aunque estén desactivados: títulos y descripciones (con sus variables traducidas), keywords, canonical, robots, datos sociales, migas, categoría principal, categorías y etiquetas, plantillas de títulos, identidad, verificación de buscadores, perfiles sociales y redirecciones. Nunca sobrescribe lo que ya editaste aquí y se puede repetir sin duplicar nada. Lo que no tiene equivalente queda en el informe.</p>';
		echo '<table class="widefat striped" style="max-width:640px"><tbody><tr><th>Contenidos con datos de Yoast</th><td>' . esc_html( number_format_i18n( $found['posts'] ) ) . '</td></tr><tr><th>Categorías y etiquetas</th><td>' . esc_html( number_format_i18n( $found['terms'] ) ) . '</td></tr><tr><th>Ajustes generales</th><td>' . ( $found['options'] ? 'Sí' : 'No' ) . '</td></tr><tr><th>Redirecciones</th><td>' . esc_html( number_format_i18n( $found['redirections'] ) ) . '</td></tr><tr><th>Estado</th><td>' . esc_html( self::status_label( $job ) ) . '</td></tr></tbody></table>';
		if ( 'running' === ( $job['status'] ?? '' ) ) echo '<p class="description">La importación sigue en segundo plano. Recarga esta pantalla para ver el avance.</p>';
		elseif ( $found['any'] ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="digitalisimo_seo_yoast_import">';
			wp_nonce_field( 'digitalisimo_seo_yoast_import' );
			if ( $job ) echo '<p><label><input type="checkbox" name="digitalisimo_yoast_force" value="1"> Importar todo de nuevo, también los contenidos y términos ya importados cuyos datos de Yoast no cambiaron (rellena lo que hayas vaciado; nunca pisa lo editado)</label></p>';
			submit_button( $job ? 'Volver a importar' : 'Importar desde Yoast SEO', 'primary', 'submit', false );
			echo '</form>';
		} else echo '<p class="description">No hay datos de Yoast SEO en este sitio.</p>';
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

	/** Pestaña de red: estado de cada sitio y un botón que encola los que tienen datos. */
	/**
	 * Pestaña de red. Cero rastro: sólo se pinta (con el nombre del plugin) si algún sitio de la red tiene datos suyos o una
	 * importación; si no, nada y devuelve false.
	 */
	public static function render_network() {
		global $wpdb;
		$shown = false;
		ob_start();
		$queued = isset( $_GET['yoast_queued'] ) ? absint( $_GET['yoast_queued'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<tr><td colspan="2"><h2>Yoast SEO</h2>';
		$skipped = isset( $_GET['yoast_skipped'] ) ? absint( $_GET['yoast_skipped'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( null !== $queued ) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( 'Importación de Yoast SEO encolada en %d sitios. Cada sitio avanza con su propio cron.', $queued ) ) . ( $skipped ? ' ' . esc_html( sprintf( 'Se omitieron %d sitios con Yoast desactivado y datos propios o de otro plugin SEO: sus datos de Yoast pueden ser viejos; impórtalos desde la pantalla de cada sitio si hace falta.', $skipped ) ) : '' ) . '</p></div>';
		echo '<p>Importa en cada sitio de la red los datos de Yoast SEO que guardó ese sitio. Cada sitio sólo modifica sus propios datos y nunca sobrescribe lo que ya personalizó.</p>';
		$url = wp_nonce_url( add_query_arg( 'action', 'digitalisimo_seo_yoast_import_network', admin_url( 'admin-post.php' ) ), 'digitalisimo_seo_yoast_network', 'digitalisimo_yoast_nonce' );
		echo '<p><button type="submit" class="button button-primary" formaction="' . esc_url( $url ) . '" formnovalidate>Importar Yoast SEO en todos los sitios</button></p>';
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
