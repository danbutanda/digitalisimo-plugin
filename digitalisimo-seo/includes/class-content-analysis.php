<?php
defined( 'ABSPATH' ) || exit;

/**
 * Análisis de contenido (RM9 de docs/SEO_RANKMATH_OBJECTIVE.md).
 *
 * Sólo informa: nunca cambia el contenido ni presenta la puntuación como garantía. `analyze()` es
 * pura (recibe los datos y devuelve las comprobaciones); `data_for()` los reúne en WordPress. La
 * puntuación se guarda al publicar para pintar la columna de los listados sin recalcular.
 */
class Digitalisimo_Integrations_Content_Analysis {
	const SCORE = 'digitalisimo_seo_score';

	public static function init() {
		add_action( 'wp_after_insert_post', array( __CLASS__, 'store_score' ), 30, 4 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'metabox' ) );
		add_action( 'admin_init', array( __CLASS__, 'columns' ) );
	}

	private static function words( $text ) { return preg_match_all( '/[\p{L}\p{N}]+/u', (string) $text ); }
	private static function length( $text ) { return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text ); }
	private static function check( $id, $label, $status, $detail ) { return array( 'id' => $id, 'label' => $label, 'status' => $status, 'detail' => $detail ); }

	/**
	 * Comprobaciones de un contenido.
	 *
	 * Fase 3 (docs/fusion/seo-lo-mejor.md): con el texto en español, la keyword se encuentra también en otra forma
	 * (plural, género, sin artículos ni preposiciones); además devuelve la legibilidad en español (`readability`, con
	 * su propia puntuación) y el análisis de cada keyword secundaria (`secondary`). Ninguna de las dos entra en `score`,
	 * y un texto en otro idioma da exactamente el mismo resultado que antes.
	 *
	 * @param array $d keyword, keywords (todas, la primera es la principal), title, description, url, html, locale,
	 *                 duplicates (títulos de otros contenidos con la misma keyword principal), secondary_owners
	 *                 (keyword secundaria => títulos de contenidos que la tienen como principal), similar (páginas con
	 *                 texto casi igual según el análisis del sitio: title, similarity) y readability (false la omite).
	 * @return array{checks:array,score:int,language:string,readability:array,secondary:array}
	 */
	public static function analyze( array $d ) {
		$kw     = trim( (string) ( $d['keyword'] ?? '' ) );
		$html   = (string) ( $d['html'] ?? '' );
		$text   = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( preg_replace( '/<(script|style)\b.*?<\/\1>/is', ' ', $html ) ), ENT_QUOTES, 'UTF-8' ) ) );
		$words  = self::words( $text );
		$title  = (string) ( $d['title'] ?? '' );
		$desc   = (string) ( $d['description'] ?? '' );
		$locale = (string) ( $d['locale'] ?? '' );
		$es     = class_exists( 'Digitalisimo_Integrations_Readability' ) && Digitalisimo_Integrations_Readability::is_spanish( '' !== $text ? $text : $title . ' ' . $desc, $locale );
		$match  = function( $haystack ) use ( $kw, $es ) { return '' !== $kw && Digitalisimo_Integrations_Keyword_Match::contains( $haystack, $kw, $es ); };
		$checks = array();

		if ( '' !== $kw ) {
			$checks[] = self::check( 'keyword_title', 'Keyword en el título SEO', $match( $title ) ? 'pass' : 'fail', $match( $title ) ? 'El título incluye la keyword principal.' : 'Añade la keyword principal al título SEO.' );
			$half     = function_exists( 'mb_substr' ) ? mb_substr( $title, 0, (int) ceil( self::length( $title ) / 2 ) ) : substr( $title, 0, (int) ceil( strlen( $title ) / 2 ) );
			if ( $match( $title ) ) $checks[] = self::check( 'keyword_title_start', 'Keyword al inicio del título', $match( $half ) ? 'pass' : 'warn', $match( $half ) ? 'Aparece en la primera mitad del título.' : 'Acercarla al inicio del título la hace más visible en los resultados.' );
			$checks[] = self::check( 'keyword_description', 'Keyword en la meta descripción', $match( $desc ) ? 'pass' : 'warn', $match( $desc ) ? 'La descripción la menciona.' : 'Menciónala de forma natural en la meta descripción.' );
			$slug_ok  = Digitalisimo_Integrations_Keyword_Match::slug_matches( (string) ( $d['url'] ?? '' ), array( $kw ) );
			$checks[] = self::check( 'keyword_slug', 'Keyword en la URL', $slug_ok ? 'pass' : 'warn', $slug_ok ? 'La URL contiene sus términos.' : 'Usa los términos de la keyword en el enlace permanente.' );
			$intro    = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, max( 200, (int) ( self::length( $text ) / 10 ) ) ) : substr( $text, 0, max( 200, (int) ( strlen( $text ) / 10 ) ) );
			$checks[] = self::check( 'keyword_intro', 'Keyword al principio del contenido', $match( $intro ) ? 'pass' : 'warn', $match( $intro ) ? 'Aparece en el primer 10 % del texto.' : 'Inclúyela en el primer párrafo.' );
			preg_match_all( '/<h[2-4]\b[^>]*>(.*?)<\/h[2-4]>/is', $html, $headings );
			$in_heading = $match( implode( ' ', $headings[1] ) );
			$checks[] = self::check( 'keyword_subheadings', 'Keyword en un subtítulo', $headings[1] ? ( $in_heading ? 'pass' : 'warn' ) : 'warn', ! $headings[1] ? 'El contenido no tiene subtítulos H2–H4.' : ( $in_heading ? 'Al menos un subtítulo la incluye.' : 'Inclúyela en algún H2 o H3.' ) );
			preg_match_all( '/<img\b[^>]*>/i', $html, $images );
			if ( $images[0] ) {
				$alts = array_map( function( $tag ) { return preg_match( '/\salt\s*=\s*(["\'])(.*?)\1/is', $tag, $m ) ? $m[2] : ''; }, $images[0] );
				$checks[] = self::check( 'keyword_alt', 'Keyword en el texto alternativo de una imagen', $match( implode( ' ', $alts ) ) ? 'pass' : 'warn', $match( implode( ' ', $alts ) ) ? 'Una imagen la describe.' : 'Si una imagen trata del tema, describe en su ALT lo que muestra usando la keyword.' );
			}
			if ( $words ) {
				$count   = Digitalisimo_Integrations_Keyword_Match::count( $text, $kw, $es );
				$density = round( 100 * $count * max( 1, self::words( $kw ) ) / $words, 1 );
				$status  = $density < 0.5 ? 'warn' : ( $density > 3 ? 'warn' : 'pass' );
				$checks[] = self::check( 'keyword_density', 'Densidad de la keyword', $status, sprintf( 'Aparece %d %s (%s %%). %s', $count, 1 === $count ? 'vez' : 'veces', number_format( $density, 1 ), $density < 0.5 ? 'Es poco: el tema puede no quedar claro.' : ( $density > 3 ? 'Es mucho: escribe con naturalidad y usa sinónimos.' : 'Es un uso natural.' ) ) );
			}
			$duplicates = array_filter( (array) ( $d['duplicates'] ?? array() ) );
			$checks[] = self::check( 'keyword_unique', 'Keyword no usada en otro contenido', $duplicates ? 'warn' : 'pass', $duplicates ? 'También es la keyword principal de: ' . implode( ', ', array_slice( $duplicates, 0, 3 ) ) . '. Dos páginas compiten por la misma búsqueda.' : 'Ningún otro contenido la usa como principal.' );
		}
		// Páginas con el texto casi igual (análisis del sitio, «Páginas que compiten entre sí»): sólo si las hay.
		$similar = array_values( array_filter( (array) ( $d['similar'] ?? array() ), function( $row ) { return is_array( $row ) && '' !== (string) ( $row['title'] ?? '' ); } ) );
		// Sólo en el análisis en español (fase 3): en otro idioma el resultado es el de antes.
		if ( $similar && $es ) $checks[] = self::check( 'content_unique', 'Texto distinto al de otras páginas', 'warn', 'Tiene casi el mismo texto que: ' . implode( ', ', array_map( function( $row ) { return $row['title'] . ' (' . (int) ( $row['similarity'] ?? 0 ) . ' %)'; }, array_slice( $similar, 0, 3 ) ) ) . '. Google elige una y las demás pierden fuerza: reescribe una o únelas con una redirección (Auditoría → Análisis del sitio).' );

		$checks[] = self::check( 'content_length', 'Extensión del contenido', $words >= 300 ? 'pass' : 'fail', sprintf( '%d palabras. %s', $words, $words >= 300 ? 'Suficiente para tratar el tema.' : 'Menos de 300 palabras suele quedarse corto.' ) );
		$tl = self::length( $title );
		$checks[] = self::check( 'title_length', 'Longitud del título SEO', $tl >= 30 && $tl <= 60 ? 'pass' : 'warn', sprintf( '%d caracteres; lo ideal son 30–60.', $tl ) );
		$dl = self::length( $desc );
		$checks[] = self::check( 'description_length', 'Longitud de la meta descripción', 0 === $dl ? 'fail' : ( $dl >= 120 && $dl <= 160 ? 'pass' : 'warn' ), 0 === $dl ? 'No hay meta descripción ni extracto.' : sprintf( '%d caracteres; lo ideal son 120–160.', $dl ) );
		$slug = trim( (string) parse_url( (string) ( $d['url'] ?? '' ), PHP_URL_PATH ), '/' );
		$sl   = self::length( rawurldecode( basename( $slug ) ) );
		if ( '' !== $slug ) $checks[] = self::check( 'slug_length', 'Longitud de la URL', $sl <= 75 ? 'pass' : 'warn', $sl <= 75 ? 'El enlace permanente es breve.' : sprintf( 'El enlace tiene %d caracteres: acórtalo a lo esencial.', $sl ) );
		$links = class_exists( 'Digitalisimo_Integrations_Links' ) ? Digitalisimo_Integrations_Links::extract( $html, (string) ( $d['home'] ?? '' ) ) : array();
		$internal = count( array_filter( $links, function( $l ) { return $l['internal']; } ) );
		$checks[] = self::check( 'links_internal', 'Enlaces internos', $internal ? 'pass' : 'warn', $internal ? sprintf( 'Enlaza a %d páginas del sitio.', $internal ) : 'Enlaza al menos a un contenido relacionado del sitio.' );
		$checks[] = self::check( 'links_external', 'Enlaces externos', 'info', count( $links ) - $internal ? sprintf( '%d enlaces a otros sitios.', count( $links ) - $internal ) : 'Sin enlaces a otros sitios; cita fuentes cuando aporten.' );
		preg_match_all( '/<p\b[^>]*>(.*?)<\/p>/is', $html, $paragraphs );
		$long = count( array_filter( $paragraphs[1], function( $p ) { return preg_match_all( '/[\p{L}\p{N}]+/u', strip_tags( $p ) ) > 150; } ) );
		if ( $paragraphs[1] ) $checks[] = self::check( 'short_paragraphs', 'Párrafos breves', $long ? 'warn' : 'pass', $long ? sprintf( '%d %s más de 150 palabras: divídelos para leerlos mejor.', $long, 1 === $long ? 'párrafo tiene' : 'párrafos tienen' ) : 'Ningún párrafo supera las 150 palabras.' );
		$media = preg_match( '/<(img|video|iframe)\b/i', $html );
		$checks[] = self::check( 'media', 'Imágenes o vídeo', $media ? 'pass' : 'warn', $media ? 'El contenido incluye recursos visuales.' : 'Una imagen o un vídeo ayuda a entender el tema.' );

		$points = 0;
		$total  = 0;
		foreach ( $checks as $c ) { if ( 'info' === $c['status'] ) continue; $total++; $points += 'pass' === $c['status'] ? 1 : ( 'warn' === $c['status'] ? 0.5 : 0 ); }
		$readability = class_exists( 'Digitalisimo_Integrations_Readability' ) && false !== ( $d['readability'] ?? true ) ? Digitalisimo_Integrations_Readability::analyze( $html, $locale ) : array( 'language' => '', 'applies' => false, 'score' => null, 'checks' => array(), 'stats' => array(), 'note' => '' );
		return array(
			'checks'      => $checks,
			'score'       => $total ? (int) round( 100 * $points / $total ) : 0,
			'language'    => $es ? 'es' : '',
			'readability' => $readability,
			'secondary'   => '' === $kw ? array() : self::secondary( $d, $kw, $text, $html, $words, $es ),
		);
	}

	/**
	 * Keywords secundarias (todas menos la principal): presencia en el texto y en los subtítulos, densidad, que no
	 * compitan con la principal (ni sean la misma en otra forma, ni aparezcan más que ella) y que no sean la principal
	 * de otra página. Cada una con su puntuación; no entran en la de la página.
	 */
	private static function secondary( array $d, $kw, $text, $html, $words, $es ) {
		$all = Digitalisimo_Integrations_Keyword_Match::unique( (array) ( $d['keywords'] ?? array() ) );
		$kwn = Digitalisimo_Integrations_Keyword_Match::normalize( $kw );
		$all = array_values( array_filter( $all, function( $k ) use ( $kwn ) { return Digitalisimo_Integrations_Keyword_Match::normalize( $k ) !== $kwn; } ) );
		if ( ! $all ) return array();
		preg_match_all( '/<h[2-4]\b[^>]*>(.*?)<\/h[2-4]>/is', $html, $h );
		$headings = implode( ' ', $h[1] );
		$primary  = Digitalisimo_Integrations_Keyword_Match::count( $text, $kw, $es );
		$owners   = (array) ( $d['secondary_owners'] ?? array() );
		$out = array();
		foreach ( $all as $sk ) {
			$checks = array();
			if ( Digitalisimo_Integrations_Keyword_Match::same( $sk, $kw ) ) {
				$checks[] = self::check( 'secondary_same', 'Distinta de la principal', 'warn', 'Es la misma búsqueda que la principal con otra forma (plural, género o artículos): el análisis ya la cuenta. Cámbiala por otra variante o quítala.' );
			} else {
				$count = Digitalisimo_Integrations_Keyword_Match::count( $text, $sk, $es );
				$checks[] = self::check( 'secondary_text', 'En el texto', $count ? 'pass' : 'warn', $count ? sprintf( 'Aparece %d %s.', $count, 1 === $count ? 'vez' : 'veces' ) : 'No aparece en el texto: úsala al menos una vez de forma natural.' );
				if ( '' !== trim( strip_tags( $headings ) ) ) {
					$in = Digitalisimo_Integrations_Keyword_Match::contains( $headings, $sk, $es );
					$checks[] = self::check( 'secondary_subheadings', 'En un subtítulo', $in ? 'pass' : 'warn', $in ? 'Un subtítulo la incluye.' : 'Inclúyela en algún subtítulo H2 o H3 si encaja.' );
				}
				if ( $count && $words ) {
					$density = round( 100 * $count * max( 1, self::words( $sk ) ) / $words, 1 );
					$checks[] = self::check( 'secondary_density', 'Densidad', $density > 3 ? 'warn' : 'pass', sprintf( '%s %%. %s', number_format( $density, 1 ), $density > 3 ? 'Es mucho: escribe con naturalidad.' : 'Es un uso natural.' ) );
				}
				$checks[] = self::check( 'secondary_vs_primary', 'Sin quitarle el lugar a la principal', $count > $primary ? 'warn' : 'pass', $count > $primary ? sprintf( 'Aparece %d %s y la principal %d: el buscador puede tomarla como el tema de la página. Usa más la principal o intercámbialas.', $count, 1 === $count ? 'vez' : 'veces', $primary ) : 'La principal sigue siendo la que más aparece.' );
				$titles = array();
				foreach ( $owners as $key => $list ) if ( Digitalisimo_Integrations_Keyword_Match::same( (string) $key, $sk ) || Digitalisimo_Integrations_Keyword_Match::normalize( (string) $key ) === Digitalisimo_Integrations_Keyword_Match::normalize( $sk ) ) $titles = array_merge( $titles, array_filter( (array) $list, 'is_string' ) );
				$titles = array_values( array_unique( $titles ) );
				$checks[] = self::check( 'secondary_owner', 'No es la principal de otra página', $titles ? 'warn' : 'pass', $titles ? 'Es la keyword principal de: ' . implode( ', ', array_slice( $titles, 0, 3 ) ) . '. En vez de competir con esa página, enlázala desde aquí con este texto.' : 'Ninguna otra página la tiene como principal.' );
			}
			$points = 0;
			foreach ( $checks as $c ) $points += 'pass' === $c['status'] ? 1 : ( 'warn' === $c['status'] ? 0.5 : 0 );
			$out[] = array( 'keyword' => $sk, 'checks' => $checks, 'score' => (int) round( 100 * $points / count( $checks ) ) );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* WordPress.                                                           */
	/* ------------------------------------------------------------------ */

	public static function types() { return Digitalisimo_Integrations_Editorial::content_types(); }

	public static function keywords( $post_id ) { return array_values( array_filter( array_map( 'trim', explode( ',', (string) get_post_meta( $post_id, 'digitalisimo_seo_keywords', true ) ) ) ) ); }
	public static function primary_keyword( $post_id ) { $all = self::keywords( $post_id ); return $all ? reset( $all ) : ''; }

	/**
	 * Otros contenidos publicados que compiten: los que tienen la misma keyword principal (también en otra forma:
	 * «plomero en Monterrey» y «Plomeros de Monterrey») y, por cada secundaria, los que la tienen como principal.
	 * Una sola consulta para las dos cosas.
	 *
	 * @return array{0:string[],1:array<string,string[]>} Títulos con la misma principal; secundaria => títulos.
	 */
	private static function competitors( $post_id, array $keywords, $forms = true ) {
		global $wpdb;
		if ( ! $keywords ) return array( array(), array() );
		// Sin prefiltro LIKE: tildes y mayúsculas sólo se comparan bien normalizadas en PHP, sea cual sea la colación.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = 'digitalisimo_seo_keywords' AND m.meta_value <> '' AND p.post_status = 'publish' AND p.ID <> %d ORDER BY p.post_date DESC LIMIT 2000", (int) $post_id ), ARRAY_A );
		$norms = array_map( array( 'Digitalisimo_Integrations_Keyword_Match', 'normalize' ), $keywords );
		$hits  = array();
		foreach ( (array) $rows as $row ) {
			$theirs = trim( explode( ',', (string) $row['meta_value'] )[0] );
			$norm   = Digitalisimo_Integrations_Keyword_Match::normalize( $theirs );
			if ( '' === $norm ) continue;
			// Con otra forma sólo en español; en otro idioma, la comparación exacta de siempre.
			foreach ( $keywords as $i => $keyword ) if ( $norm === $norms[ $i ] || ( $forms && Digitalisimo_Integrations_Keyword_Match::same( $theirs, $keyword ) ) ) $hits[ $i ][] = (int) $row['post_id'];
		}
		$ids = array();
		foreach ( $hits as $list ) $ids = array_merge( $ids, $list );
		$ids = array_values( array_unique( $ids ) );
		// Una sola consulta para los títulos (antes, una por contenido repetido).
		if ( $ids && function_exists( '_prime_post_caches' ) ) _prime_post_caches( $ids, false, false );
		$owners = array();
		foreach ( $hits as $i => $list ) if ( $i > 0 ) $owners[ $keywords[ $i ] ] = array_map( 'get_the_title', array_slice( $list, 0, 5 ) );
		return array( array_map( 'get_the_title', $hits[0] ?? array() ), $owners );
	}

	/** Páginas con el texto casi igual a ésta según el último análisis del sitio (sin recalcular nada). */
	private static function similar( $post_id ) {
		if ( ! class_exists( 'Digitalisimo_Integrations_Site_Analysis' ) ) return array();
		$out = array();
		foreach ( (array) ( Digitalisimo_Integrations_Site_Analysis::results()['clusters'] ?? array() ) as $group ) {
			// Los grupos informativos (productos con texto parecido: nunca se redirigen) no compiten.
			if ( ! empty( $group['inform'] ) ) continue;
			$ids = array_map( 'intval', (array) ( $group['ids'] ?? array() ) );
			if ( ! in_array( (int) $post_id, $ids, true ) ) continue;
			foreach ( $ids as $id ) if ( $id !== (int) $post_id ) $out[] = array( 'title' => get_the_title( $id ), 'similarity' => (int) round( 100 * (float) ( $group['max'] ?? 0 ) ) );
		}
		return array_slice( $out, 0, 5 );
	}

	/**
	 * Los datos de un contenido para analyze(). Con $design (lo pide analyze-post), en una página del constructor el
	 * HTML es el del diseño actual y no `post_content`, que puede haber quedado atrás (`Digitalisimo_Integrations_Design_Text`):
	 * `source` dice de dónde salió («design» o «stored») y `stored_text` cómo está el guardado. El guardado de un
	 * contenido y la caja del editor siguen leyendo `post_content`: ahí no se pinta ningún diseño.
	 */
	public static function data_for( $post, $design = false ) {
		$snippet  = Digitalisimo_Integrations_SEO_Suite::snippet_for( $post );
		$keywords = self::keywords( $post->ID );
		$locale   = function_exists( 'get_locale' ) ? get_locale() : '';
		list( $html, $source, $stored ) = $design && class_exists( 'Digitalisimo_Integrations_Design_Text' ) ? Digitalisimo_Integrations_Design_Text::html( $post ) : array( (string) $post->post_content, 'stored', '' );
		$es       = Digitalisimo_Integrations_Readability::is_spanish( wp_strip_all_tags( $html ) ?: $snippet['title'], $locale );
		list( $duplicates, $owners ) = self::competitors( $post->ID, $keywords, $es );
		return array( 'keyword' => $keywords ? $keywords[0] : '', 'keywords' => $keywords, 'title' => $snippet['title'], 'description' => $snippet['description'], 'url' => get_permalink( $post ), 'home' => home_url( '/' ), 'html' => $html, 'source' => $source, 'stored_text' => $stored, 'locale' => $locale, 'duplicates' => $duplicates, 'secondary_owners' => $owners, 'similar' => self::similar( $post->ID ) );
	}

	/** Puntuación de legibilidad guardada (vacía si el texto no está en español o es muy corto). */
	const READABILITY = 'digitalisimo_seo_readability';

	public static function store_score( $post_id, $post, $update, $post_before ) {
		if ( ! $post || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! in_array( $post->post_type, self::types(), true ) ) return;
		if ( 'publish' !== $post->post_status ) { delete_post_meta( $post_id, self::SCORE ); delete_post_meta( $post_id, self::READABILITY ); return; }
		$result = self::analyze( self::data_for( $post ) );
		update_post_meta( $post_id, self::SCORE, $result['score'] );
		if ( null === $result['readability']['score'] ) delete_post_meta( $post_id, self::READABILITY );
		else update_post_meta( $post_id, self::READABILITY, (int) $result['readability']['score'] );
	}

	public static function metabox() { foreach ( self::types() as $type ) add_meta_box( 'digitalisimo_analysis', 'Análisis SEO', array( __CLASS__, 'metabox_html' ), $type, 'side', 'default' ); }

	public static function badge( $score ) {
		$class = $score >= 80 ? 'is-active' : 'is-inactive';
		return '<span class="digitalisimo-effective-state ' . $class . '">' . (int) $score . '/100</span>';
	}

	/**
	 * Notas informativas de otros módulos (`digitalisimo_seo_analysis_notes`): p. ej. DIGITALÍSIMO Elements avisa de una
	 * cabecera o un pie que repiten mucho texto o títulos en cada página. Sólo se muestran: no entran en la puntuación
	 * (siempre `info`) y una nota mal formada se descarta.
	 */
	public static function notes( $post ) {
		$notes = apply_filters( 'digitalisimo_seo_analysis_notes', array(), $post );
		$out   = array();
		foreach ( is_array( $notes ) ? $notes : array() as $note ) {
			if ( ! is_array( $note ) || ! isset( $note['label'], $note['detail'] ) || ! is_string( $note['label'] ) || ! is_string( $note['detail'] ) ) continue;
			$out[] = self::check( sanitize_key( (string) ( $note['id'] ?? 'note' ) ), $note['label'], 'info', $note['detail'] );
		}
		return array_slice( $out, 0, 10 );
	}

	public static function metabox_html( $post ) {
		$result = self::analyze( self::data_for( $post ) );
		$icons  = array( 'pass' => '✓', 'warn' => '!', 'fail' => '✗', 'info' => 'i' );
		echo '<p><strong>Puntuación:</strong> ' . self::badge( $result['score'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- marcado propio con un entero.
		if ( '' === self::primary_keyword( $post->ID ) ) echo '<p class="description">Añade una keyword principal en el panel Keywords para analizarla.</p>';
		echo '<ul style="margin:0">';
		foreach ( array_merge( $result['checks'], self::notes( $post ) ) as $c ) echo '<li><span aria-hidden="true">' . esc_html( $icons[ $c['status'] ] ) . '</span> <strong>' . esc_html( $c['label'] ) . '</strong><br><span class="description">' . esc_html( $c['detail'] ) . '</span></li>';
		echo '</ul>';
		self::extra_html( $result, $icons );
		echo '<p class="description">Se actualiza al guardar. Es una guía de redacción, no una garantía de posicionamiento.</p>';
	}

	/** Legibilidad en español y keywords secundarias, cada una con su puntuación (no suman a la de arriba). */
	private static function extra_html( array $result, array $icons ) {
		$list = function( array $checks ) use ( $icons ) {
			echo '<ul style="margin:0">';
			foreach ( $checks as $c ) echo '<li><span aria-hidden="true">' . esc_html( $icons[ $c['status'] ] ?? 'i' ) . '</span> <strong>' . esc_html( $c['label'] ) . '</strong><br><span class="description">' . esc_html( $c['detail'] ) . '</span></li>';
			echo '</ul>';
		};
		$r = $result['readability'] ?? array();
		echo '<hr><p><strong>Legibilidad</strong>' . ( isset( $r['score'] ) && null !== $r['score'] ? ' ' . self::badge( (int) $r['score'] ) : '' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- marcado propio con un entero.
		if ( empty( $r['applies'] ) ) echo '<p class="description">' . esc_html( (string) ( $r['note'] ?? '' ) ) . '</p>';
		else $list( $r['checks'] );
		foreach ( (array) ( $result['secondary'] ?? array() ) as $row ) {
			echo '<hr><p><strong>' . esc_html( 'Secundaria: «' . $row['keyword'] . '»' ) . '</strong> ' . self::badge( (int) $row['score'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- marcado propio con un entero.
			$list( $row['checks'] );
		}
	}

	/** Columnas SEO de los listados (Palabra clave, Análisis, Snippet, Indexación y Schema): `SEO_Columns`. */
	public static function columns() { Digitalisimo_Integrations_SEO_Columns::register( self::types() ); }
}
