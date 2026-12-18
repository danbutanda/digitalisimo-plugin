<?php
defined( 'ABSPATH' ) || exit;

/** Sitemap del sitio actual; nunca mezcla entradas de otros blogs de la red. */
class Digitalisimo_Integrations_Sitemap {
	const BATCH = 250;
	/**
	 * URLs por archivo de un tipo en una instalación individual (como el sitemap de WordPress). El primero conserva el
	 * nombre de siempre (articulos.xml) y los demás llevan el número (articulos-2.xml…); el índice los lista. Así cada
	 * petición cuesta lo mismo aunque el sitio tenga decenas de miles de entradas. Múltiplo de BATCH.
	 */
	const PER_FILE = 2000;
	/** Tope de archivos por tipo (4 millones de URLs) por si un filtro externo deja de paginar. */
	const MAX_FILES = 2000;

	const NEWS_FILE  = 'news-sitemap.xml';
	const NEWS_HOURS = 48;
	const NEWS_LIMIT = 1000;

	const VIDEO_FILE  = 'video-sitemap.xml';
	const VIDEO_LIMIT = 1000;
	const VIDEO_BATCH = 50;

	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'maybe_serve' ), 0 );
		add_filter( 'robots_txt', array( __CLASS__, 'robots' ), 99, 2 );
		add_action( 'wp_head', array( __CLASS__, 'news_robots' ), 1 );
		add_shortcode( 'digitalisimo_sitemap', array( __CLASS__, 'html_shortcode' ) );
		// La caché de «¿hay vídeos?» se olvida al guardar o borrar contenidos y al cambiar su meta de vídeo.
		add_action( 'save_post', array( __CLASS__, 'forget_videos' ) );
		add_action( 'deleted_post', array( __CLASS__, 'forget_videos' ) );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) add_action( $hook, array( __CLASS__, 'video_meta_changed' ), 10, 3 );
	}

	public static function enabled() {
		return (bool) get_option( 'blog_public', 1 ) && (bool) Digitalisimo_Integrations_SEO_Resolver::option( 'sitemap_enabled', 1 );
	}

	public static function endpoint( $filename = 'sitemap.xml' ) {
		return home_url( '/' . $filename );
	}

	/** Nombres humanos derivados del nombre público del tipo, sin paginación técnica. */
	public static function filenames() {
		return self::names()['files'];
	}

	/**
	 * Archivos que un tipo ocupaba antes de reservar los numerados ('articulos-2.xml' => 'tipo'): su nombre de antes
	 * lleva al nuevo mientras el archivo numerado del otro tipo no exista.
	 */
	public static function moved() {
		return self::names()['moved'];
	}

	/**
	 * ¿El nombre es el de un archivo siguiente de otro tipo («articulos-2» con «articulos» en la lista)? Sólo cuenta un
	 * número que puede existir: del 2 a MAX_FILES, sin ceros a la izquierda («Productos 2025» junto a productos no
	 * choca: un tipo nunca llega a 2 025 archivos).
	 */
	private static function numbered( $name, array $names ) {
		return (bool) preg_match( '/^(.+)-([1-9][0-9]{0,5})$/', $name, $m ) && (int) $m[2] >= 2 && (int) $m[2] <= self::MAX_FILES && isset( $names[ $m[1] ] );
	}

	/** @var array Nombres ya calculados en esta petición, por sitio y tipos. */
	private static $names = array();

	private static function names() {
		$types = Digitalisimo_Integrations_SEO_Suite::sitemap_posts( get_post_types( array( 'public' => true ), 'objects' ) );
		// Reservar siempre los nombres conocidos antes de resolver posibles colisiones de CPT.
		$ordered = array();
		foreach ( array( 'page', 'post', 'product' ) as $type ) if ( isset( $types[ $type ] ) ) $ordered[ $type ] = $types[ $type ];
		$types = $ordered + $types;
		$key = array( function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0 );
		foreach ( $types as $type => $object ) $key[] = array( $type, $object->labels->name ?? null, $object->label ?? null, $object->labels->singular_name ?? null );
		$key = md5( serialize( $key ) );
		if ( isset( self::$names[ $key ] ) ) return self::$names[ $key ];
		$files = array();
		$used  = array( 'sitemap' => true );
		foreach ( $types as $type => $object ) {
			if ( 'page' === $type ) $name = 'paginas';
			elseif ( 'post' === $type ) $name = 'articulos';
			elseif ( 'product' === $type ) $name = 'productos';
			else $name = sanitize_title( $object->labels->name ?? $object->label ?? $type );
			if ( ! $name ) $name = sanitize_title( $type );
			if ( isset( $used[ $name ] ) ) {
				$singular = sanitize_title( $object->labels->singular_name ?? $type );
				$name .= '-' . $singular;
			}
			if ( isset( $used[ $name ] ) ) $name .= '-' . sanitize_title( $type );
			$used[ $name ] = true;
			$files[ $type ] = $name;
		}
		// Desde SEO 1.0.284 un tipo se parte en articulos.xml, articulos-2.xml…: un tipo cuyo nombre es el de un archivo
		// siguiente de otro («Artículos 2» → articulos-2) le ganaba ese archivo y el índice lo listaba dos veces. El
		// numerado queda para el tipo base y el otro cambia de nombre; los sitios sin choque conservan los suyos.
		// Del nombre más corto al más largo (la base de un numerado siempre es más corta): el resultado no depende del
		// orden en que se registran los tipos y sólo cambia el que choca con un nombre que se queda.
		$raw = array_flip( $files );
		$order = array_keys( $files );
		usort( $order, function( $a, $b ) use ( $files ) { return array( strlen( $files[ $a ] ), $files[ $a ], $a ) <=> array( strlen( $files[ $b ] ), $files[ $b ], $b ); } );
		$final = array();
		$moved = array();
		foreach ( $order as $type ) {
			$name = $files[ $type ];
			if ( self::numbered( $name, $final ) ) {
				// Libre: no usado, no es numerado de un nombre que se queda y no hace numerado a otro nombre del sitio.
				$taken = function( $candidate ) use ( $used, $final, $raw ) {
					if ( isset( $used[ $candidate ] ) || isset( $final[ $candidate ] ) || self::numbered( $candidate, $final ) ) return true;
					foreach ( array_keys( $raw + $final ) as $other ) if ( self::numbered( (string) $other, array( $candidate => true ) ) ) return true;
					return false;
				};
				$object = $types[ $type ];
				$new    = '';
				// Como un nombre repetido: primero el singular, luego el tipo y, en el peor caso, el tipo con un número.
				foreach ( array( sanitize_title( $object->labels->singular_name ?? '' ), sanitize_title( $type ) ) as $suffix ) {
					if ( '' !== $suffix && ! $taken( $name . '-' . $suffix ) ) { $new = $name . '-' . $suffix; break; }
				}
				for ( $i = 2; '' === $new; ++$i ) if ( ! $taken( $name . '-' . sanitize_title( $type ) . '-' . $i ) ) $new = $name . '-' . sanitize_title( $type ) . '-' . $i;
				// El nombre de antes es un archivo numerado del tipo base: requested() lo reconoce y, mientras ese archivo
				// no exista, maybe_serve() lleva al nombre nuevo.
				$moved[ $name . '.xml' ] = $type;
				$used[ $new ]   = true;
				$files[ $type ] = $name = $new;
			}
			$final[ $name ] = true;
		}
		return self::$names[ $key ] = array(
			'files' => array_map( function( $name ) { return $name . '.xml'; }, $files ),
			'moved' => $moved,
		);
	}

	/** Coincidencia exacta con la ruta del blog en curso, incluso en subdirectorios. */
	public static function requested() {
		$path = rawurldecode( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ) );
		$base = (string) wp_parse_url( self::endpoint(), PHP_URL_PATH );
		$directory = substr( $base, 0, -strlen( 'sitemap.xml' ) );
		if ( $path === $base || $path === $base . '/' ) return array( 'type' => 'main', 'slash' => $path !== $base );
		// El de WordPress y los índices de Yoast y Rank Math (sitemap_index.xml) y de SEOPress (sitemaps.xml), que Search
		// Console ya conoce: llevan al propio (fase 2b, al retirar esos plugins con DIGITALÍSIMO Migración).
		if ( in_array( $path, array( $directory . 'wp-sitemap.xml', $directory . 'sitemap_index.xml', $directory . 'sitemaps.xml' ), true ) ) return array( 'type' => 'legacy', 'slash' => false );
		// Noticias: un archivo propio por sitio, también en una red.
		if ( $path === $directory . self::NEWS_FILE || $path === $directory . self::NEWS_FILE . '/' ) return array( 'type' => 'news', 'slash' => '/' === substr( $path, -1 ) );
		if ( $path === $directory . self::VIDEO_FILE || $path === $directory . self::VIDEO_FILE . '/' ) return array( 'type' => 'video', 'slash' => '/' === substr( $path, -1 ) );
		if ( is_multisite() ) return array();
		$files = self::filenames();
		foreach ( $files as $type => $filename ) {
			if ( $path === $directory . $filename || $path === $directory . $filename . '/' ) return array( 'type' => $type, 'slash' => '/' === substr( $path, -1 ) );
		}
		// Archivos siguientes de un tipo: articulos-2.xml en adelante (el 1 es articulos.xml, sin número).
		foreach ( $files as $type => $filename ) {
			if ( preg_match( '#^' . preg_quote( $directory . substr( $filename, 0, -4 ), '#' ) . '-([1-9][0-9]{0,5})\.xml(/?)$#', $path, $m ) && (int) $m[1] >= 2 ) return array( 'type' => $type, 'slash' => '/' === $m[2], 'page' => (int) $m[1] );
		}
		return array();
	}

	/** Nombre del archivo número $page de un tipo: el primero sin número. */
	public static function page_filename( $filename, $page ) {
		return $page > 1 ? substr( $filename, 0, -4 ) . '-' . (int) $page . '.xml' : $filename;
	}

	public static function maybe_serve() {
		$route = self::requested();
		if ( ! $route || Digitalisimo_Integrations_SEO_Resolver::foreign_seo() ) return;
		if ( ! self::enabled() ) self::not_found();
		if ( 'legacy' === $route['type'] ) { wp_redirect( self::endpoint(), 301 ); exit; }
		if ( 'news' === $route['type'] ) {
			if ( ! self::news_enabled() ) self::not_found();
			if ( $route['slash'] ) { wp_redirect( self::endpoint( self::NEWS_FILE ), 301 ); exit; }
			status_header( 200 );
			nocache_headers();
			header( 'Content-Type: application/xml; charset=UTF-8' );
			self::news_xml();
			exit;
		}
		if ( 'video' === $route['type'] ) {
			if ( ! self::video_enabled() ) self::not_found();
			if ( $route['slash'] ) { wp_redirect( self::endpoint( self::VIDEO_FILE ), 301 ); exit; }
			status_header( 200 );
			nocache_headers();
			header( 'Content-Type: application/xml; charset=UTF-8' );
			self::video_xml();
			exit;
		}
		$page = (int) ( $route['page'] ?? 1 );
		// Un archivo siguiente sin contenidos no existe (el primero responde siempre, aunque esté vacío).
		if ( $page > 1 && ! self::page_exists( $route['type'], $page ) ) {
			// El nombre que tenía antes un tipo que chocaba con este archivo lleva a su nombre nuevo; temporal (302): deja
			// de valer cuando el tipo base llega a tener ese archivo.
			$moved = self::moved()[ self::page_filename( self::filenames()[ $route['type'] ], $page ) ] ?? '';
			if ( $moved ) { wp_redirect( self::endpoint( self::filenames()[ $moved ] ), 302 ); exit; }
			self::not_found();
		}
		if ( $route['slash'] ) {
			$filename = 'main' === $route['type'] ? 'sitemap.xml' : self::page_filename( self::filenames()[ $route['type'] ], $page );
			wp_redirect( self::endpoint( $filename ), 301 ); exit;
		}
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: application/xml; charset=UTF-8' );
		if ( 'main' === $route['type'] && ! is_multisite() ) self::index_xml();
		elseif ( 'main' === $route['type'] ) self::urls_xml( array_keys( self::filenames() ) );
		else self::urls_xml( array( $route['type'] ), $page );
		exit;
	}

	private static function not_found() {
		status_header( 404 );
		header( 'Content-Type: text/plain; charset=UTF-8' );
		echo "Sitemap no disponible.\n";
		exit;
	}

	public static function robots( $output, $public ) {
		if ( ! $public || ! self::enabled() || Digitalisimo_Integrations_SEO_Resolver::foreign_seo() ) return $output;
		// Un solo sitemap del sitio actual, aunque otro filtro haya añadido el índice nativo.
		$output = preg_replace( '/^[ \t]*Sitemap[ \t]*:[^\r\n]*(?:\r?\n|$)/im', '', (string) $output );
		return rtrim( $output ) . "\nSitemap: " . self::endpoint() . "\n" . ( self::news_enabled() ? 'Sitemap: ' . self::endpoint( self::NEWS_FILE ) . "\n" : '' ) . ( self::video_listed() ? 'Sitemap: ' . self::endpoint( self::VIDEO_FILE ) . "\n" : '' );
	}

	private static function args( $type, $page, $limit = self::BATCH ) {
		$args = array( 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => $limit, 'paged' => $page, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true, 'has_password' => false, 'ignore_sticky_posts' => true, 'suppress_filters' => false );
		$args = Digitalisimo_Integrations_SEO_Suite::sitemap_query( apply_filters( 'wp_sitemaps_posts_query_args', $args, $type ), $type );
		// Los filtros externos pueden añadir exclusiones, pero no alterar el alcance ni la paginación.
		$args['post_type'] = $type;
		$args['post_status'] = 'publish';
		$args['posts_per_page'] = $limit;
		$args['paged'] = $page;
		$args['fields'] = 'ids';
		$args['orderby'] = 'ID';
		$args['order'] = 'ASC';
		$args['has_password'] = false;
		$args['no_found_rows'] = true;
		$args['suppress_filters'] = false;
		return $args;
	}

	/** ¿Hay al menos un contenido en el archivo número $page del tipo? Una consulta de un solo ID. */
	private static function page_exists( $type, $page ) {
		return (bool) get_posts( self::args( $type, ( $page - 1 ) * self::PER_FILE + 1, 1 ) );
	}

	/** Archivos con contenidos de un tipo (0 si no tiene ninguno). */
	public static function pages( $type ) {
		for ( $pages = 0; $pages < self::MAX_FILES && self::page_exists( $type, $pages + 1 ); ++$pages );
		return $pages;
	}

	/**
	 * Los archivos de cada tipo, como los lista el índice: tipo => array( 'articulos.xml', 'articulos-2.xml'… ), vacío
	 * si el tipo no tiene contenidos.
	 */
	public static function files() {
		$files = array();
		foreach ( self::filenames() as $type => $filename ) {
			$pages = self::pages( $type );
			// Las páginas se listan siempre que la portada sea la de entradas: su archivo lleva la portada.
			if ( 'page' === $type && 'page' !== get_option( 'show_on_front' ) ) $pages = max( 1, $pages );
			$files[ $type ] = array();
			for ( $page = 1; $page <= $pages; ++$page ) $files[ $type ][] = self::page_filename( $filename, $page );
		}
		return $files;
	}

	/** En una instalación individual, sitemap.xml es un índice de archivos legibles. */
	public static function index_xml() {
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( self::files() as $list ) foreach ( $list as $filename ) echo '<sitemap><loc>' . esc_xml( self::endpoint( $filename ) ) . "</loc></sitemap>\n";
		if ( self::news_enabled() ) echo '<sitemap><loc>' . esc_xml( self::endpoint( self::NEWS_FILE ) ) . "</loc></sitemap>\n";
		if ( self::video_listed() ) echo '<sitemap><loc>' . esc_xml( self::endpoint( self::VIDEO_FILE ) ) . "</loc></sitemap>\n";
		echo "</sitemapindex>\n";
	}

	const MAX_IMAGES = 20;

	/** Hosts propios del sitio en curso: la portada y la biblioteca de medios (puede ser un CDN propio). */
	private static function own_hosts() {
		static $hosts = array();
		$blog = get_current_blog_id();
		if ( isset( $hosts[ $blog ] ) ) return $hosts[ $blog ];
		$uploads = wp_get_upload_dir();
		return $hosts[ $blog ] = array_values( array_unique( array_filter( array( wp_parse_url( home_url( '/' ), PHP_URL_HOST ), wp_parse_url( (string) ( $uploads['baseurl'] ?? '' ), PHP_URL_HOST ) ) ) ) );
	}

	/**
	 * URLs de imagen de un HTML que pertenecen a los hosts dados, sin repetir y en orden.
	 * Pura: la prueba la usa sin WordPress.
	 */
	public static function content_images( $html, array $hosts, $limit = self::MAX_IMAGES ) {
		$found = array();
		if ( '' === (string) $html || false === stripos( $html, '<img' ) ) return $found;
		preg_match_all( '/<img\b[^>]*?\ssrc\s*=\s*(["\'])(.*?)\1/is', (string) $html, $matches );
		foreach ( $matches[2] as $src ) {
			$src = html_entity_decode( trim( $src ), ENT_QUOTES );
			if ( 0 === strpos( $src, '//' ) ) $src = 'https:' . $src;
			if ( ! preg_match( '#^https?://#i', $src ) ) continue;
			if ( ! in_array( strtolower( (string) parse_url( $src, PHP_URL_HOST ) ), array_map( 'strtolower', $hosts ), true ) ) continue;
			$found[ $src ] = true;
			if ( count( $found ) >= $limit ) break;
		}
		return array_keys( $found );
	}

	/** Imagen destacada y del contenido de una entrada; respeta la exclusión por adjunto. */
	private static function post_images( $post_id, $thumb ) {
		$images = array();
		$thumb  = (int) $thumb;
		if ( $thumb && '1' !== get_post_meta( $thumb, 'digitalisimo_seo_sitemap_exclude', true ) ) { $src = wp_get_attachment_url( $thumb ); if ( $src ) $images[] = $src; }
		$post = get_post( $post_id );
		if ( $post && empty( $post->post_password ) ) $images = array_merge( $images, self::content_images( $post->post_content, self::own_hosts() ) );
		return array_slice( array_values( array_unique( $images ) ), 0, self::MAX_IMAGES );
	}

	/* ------------------------------------------------------------------ */
	/* Noticias (RM4 de docs/SEO_RANKMATH_OBJECTIVE.md).                    */
	/* ------------------------------------------------------------------ */

	public static function news_enabled() { return self::enabled() && (bool) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_sitemap_news_enabled', 0 ); }

	/** Tipos de noticias: los elegidos que existen y se publican en el sitemap. */
	public static function news_types() {
		$types = array_filter( explode( ',', Digitalisimo_Integrations_SEO_Suite::sanitize_sitemap_list( Digitalisimo_Integrations_SEO_Resolver::option( 'seo_sitemap_news_types', 'post' ) ) ) );
		return array_values( array_intersect( $types ?: array( 'post' ), array_keys( Digitalisimo_Integrations_SEO_Suite::sitemap_posts( get_post_types( array( 'public' => true ), 'objects' ) ) ) ) );
	}

	/** Idioma en el formato de Google News: ISO 639 en minúsculas, salvo zh-cn y zh-tw. */
	public static function news_language( $locale ) {
		$locale = strtolower( str_replace( '_', '-', (string) $locale ) );
		if ( in_array( $locale, array( 'zh-cn', 'zh-tw' ), true ) ) return $locale;
		return substr( $locale, 0, 2 ) ?: 'es';
	}

	/** IDs de términos excluidos: una lista de números. */
	public static function sanitize_ids( $value ) {
		// intval y no absint: «-1» no puede convertirse en la categoría 1.
		$ids = array_unique( array_filter( array_map( 'intval', preg_split( '/[\s,;]+/', is_scalar( $value ) ? (string) $value : '' ) ), function( $id ) { return $id > 0; } ) );
		return implode( ',', array_slice( $ids, 0, 200 ) );
	}

	/** Consulta de noticias: publicadas en las últimas 48 h, sin noindex ni exclusiones, como máximo 1 000. */
	public static function news_query( $types ) {
		$args = array( 'post_type' => $types, 'post_status' => 'publish', 'posts_per_page' => self::NEWS_LIMIT, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true, 'has_password' => false, 'ignore_sticky_posts' => true, 'suppress_filters' => false, 'date_query' => array( array( 'column' => 'post_date_gmt', 'after' => gmdate( 'Y-m-d H:i:s', time() - self::NEWS_HOURS * HOUR_IN_SECONDS ), 'inclusive' => true ) ) );
		$args = Digitalisimo_Integrations_SEO_Suite::sitemap_query( $args, 'post' );
		$args['meta_query'][] = array( 'relation' => 'OR', array( 'key' => 'digitalisimo_seo_news_exclude', 'compare' => 'NOT EXISTS' ), array( 'key' => 'digitalisimo_seo_news_exclude', 'value' => '1', 'compare' => '!=' ) );
		$terms = array_filter( array_map( 'absint', explode( ',', (string) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_sitemap_news_exclude_terms', '' ) ) ) );
		if ( $terms ) $args['tax_query'] = array( array( 'taxonomy' => 'category', 'field' => 'term_id', 'terms' => $terms, 'operator' => 'NOT IN' ) );
		return $args;
	}

	public static function news_xml() {
		$name     = (string) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_sitemap_news_name', '' ) ?: ( (string) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_site_name', '' ) ?: get_bloginfo( 'name' ) );
		$language = self::news_language( get_locale() );
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";
		$types = self::news_types();
		// Hasta 1 000 noticias: por lotes, sin metadatos y soltando cada lote de la memoria, como urls_xml().
		foreach ( array_chunk( $types ? array_map( 'intval', get_posts( self::news_query( $types ) ) ) : array(), self::BATCH ) as $chunk ) {
			if ( function_exists( '_prime_post_caches' ) ) _prime_post_caches( $chunk, true, false );
			foreach ( $chunk as $post_id ) self::news_entry( $post_id, $name, $language );
			self::release( $chunk );
		}
		echo "</urlset>\n";
	}

	private static function news_entry( $post_id, $name, $language ) {
		$url = get_permalink( $post_id );
		if ( ! $url ) return;
		echo '<url><loc>' . esc_xml( $url ) . '</loc><news:news><news:publication><news:name>' . esc_xml( html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES, 'UTF-8' ) ) . '</news:name><news:language>' . esc_xml( $language ) . '</news:language></news:publication><news:publication_date>' . esc_xml( get_post_time( DATE_W3C, true, $post_id ) ) . '</news:publication_date><news:title>' . esc_xml( html_entity_decode( wp_strip_all_tags( get_the_title( $post_id ) ), ENT_QUOTES, 'UTF-8' ) ) . "</news:title></news:news></url>\n";
	}

	/* ------------------------------------------------------------------ */
	/* Vídeo: video-sitemap.xml a partir de la meta de cada contenido.      */
	/* ------------------------------------------------------------------ */

	public static function video_enabled() { return self::enabled() && (bool) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_sitemap_video_enabled', 0 ); }

	/** @var array Por sitio: ¿hay al menos un vídeo publicable? (en memoria durante la petición). */
	private static $video_cache = array();
	/** Caché persistente de video_listed() ('1' o '0'), por sitio; se olvida con forget_videos(). */
	const VIDEO_LISTED = 'digitalisimo_seo_video_listed';
	public static function reset_video_cache() { self::$video_cache = array(); }
	public static function forget_videos( $post_id = 0 ) { self::reset_video_cache(); delete_transient( self::VIDEO_LISTED ); }
	public static function video_meta_changed( $meta_id, $post_id, $meta_key ) {
		if ( class_exists( 'Digitalisimo_Integrations_Video' ) && Digitalisimo_Integrations_Video::META === $meta_key ) self::forget_videos( $post_id );
	}

	/**
	 * Se declara en robots.txt y en el índice sólo con un vídeo publicable (prueba de aceptación del 8-dic: se anunciaba
	 * vacío). La URL sigue respondiendo, como los sitemaps por tipo sin contenidos, que el índice tampoco lista.
	 */
	public static function video_listed() {
		if ( ! self::video_enabled() ) return false;
		$blog = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		if ( isset( self::$video_cache[ $blog ] ) ) return self::$video_cache[ $blog ];
		$saved = get_transient( self::VIDEO_LISTED );
		if ( '1' === $saved || '0' === $saved ) return self::$video_cache[ $blog ] = '1' === $saved;
		$found = false;
		foreach ( self::video_types() as $type ) {
			// Pocas filas: basta una entrada completa; las incompletas son raras (la meta sólo se guarda con datos).
			foreach ( get_posts( self::video_args( $type, 20 ) ) as $post_id ) {
				if ( '' !== self::video_entry( get_post_meta( $post_id, Digitalisimo_Integrations_Video::META, true ) ) && get_permalink( $post_id ) ) { $found = true; break 2; }
			}
		}
		set_transient( self::VIDEO_LISTED, $found ? '1' : '0', 12 * 3600 ); // 12 h como red de seguridad.
		return self::$video_cache[ $blog ] = $found;
	}

	private static function video_types() { return array_keys( Digitalisimo_Integrations_SEO_Suite::sitemap_posts( get_post_types( array( 'public' => true ), 'objects' ) ) ); }

	/** Consulta de contenidos con vídeo de un tipo, con sus exclusiones (productos ocultos, páginas de WooCommerce, noindex). */
	private static function video_args( $type, $limit ) {
		$args = Digitalisimo_Integrations_SEO_Suite::sitemap_query( array( 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => $limit, 'fields' => 'ids', 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => true, 'has_password' => false, 'ignore_sticky_posts' => true, 'suppress_filters' => false ), $type );
		$args['meta_query'][] = array( 'key' => Digitalisimo_Integrations_Video::META, 'compare' => 'EXISTS' );
		return $args;
	}

	/**
	 * Un <video:video> o '' si falta algo que el formato exige: miniatura, título, descripción y URL
	 * del archivo o del reproductor. Puro: recibe el vídeo ya resuelto.
	 */
	public static function video_entry( $video ) {
		if ( ! is_array( $video ) || empty( $video['thumbnailUrl'] ) || empty( $video['name'] ) || empty( $video['description'] ) || ( empty( $video['contentUrl'] ) && empty( $video['embedUrl'] ) ) ) return '';
		$text = function( $value, $max ) { $value = html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES, 'UTF-8' ); return esc_xml( function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max ) ); };
		$xml = '<video:video><video:thumbnail_loc>' . esc_xml( $video['thumbnailUrl'] ) . '</video:thumbnail_loc><video:title>' . $text( $video['name'], 100 ) . '</video:title><video:description>' . $text( $video['description'], 2048 ) . '</video:description>';
		$xml .= ! empty( $video['contentUrl'] ) ? '<video:content_loc>' . esc_xml( $video['contentUrl'] ) . '</video:content_loc>' : '<video:player_loc>' . esc_xml( $video['embedUrl'] ) . '</video:player_loc>';
		if ( ! empty( $video['duration'] ) && preg_match( '/^PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/', $video['duration'], $d ) ) {
			$seconds = (int) ( $d[1] ?? 0 ) * 3600 + (int) ( $d[2] ?? 0 ) * 60 + (int) ( $d[3] ?? 0 );
			if ( $seconds >= 1 && $seconds <= 28800 ) $xml .= '<video:duration>' . $seconds . '</video:duration>';
		}
		if ( ! empty( $video['uploadDate'] ) ) $xml .= '<video:publication_date>' . esc_xml( $video['uploadDate'] ) . '</video:publication_date>';
		return $xml . '</video:video>';
	}

	public static function video_xml() {
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' . "\n";
		$left  = self::VIDEO_LIMIT;
		// Por tipo: cada uno conserva sus exclusiones (productos ocultos, páginas de WooCommerce, noindex).
		foreach ( self::video_types() as $type ) {
			if ( $left <= 0 ) break;
			// La meta del vídeo trae todos los metadatos de la entrada (también los de Elements): lotes pequeños que se
			// sueltan de la memoria al terminar, como en urls_xml().
			foreach ( array_chunk( array_map( 'intval', get_posts( self::video_args( $type, $left ) ) ), self::VIDEO_BATCH ) as $chunk ) {
				if ( function_exists( '_prime_post_caches' ) ) _prime_post_caches( $chunk, true, true );
				foreach ( $chunk as $post_id ) {
					$entry = self::video_entry( get_post_meta( $post_id, Digitalisimo_Integrations_Video::META, true ) );
					$url   = get_permalink( $post_id );
					if ( '' === $entry || ! $url ) continue;
					echo '<url><loc>' . esc_xml( $url ) . '</loc>' . $entry . "</url>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- video_entry() escapa cada valor.
					$left--;
				}
				self::release( $chunk );
			}
		}
		echo "</urlset>\n";
	}

	/** Un contenido excluido de Google News sigue en la búsqueda normal: sólo Googlebot-News recibe noindex. */
	public static function news_robots() {
		if ( ! Digitalisimo_Integrations_SEO_Resolver::foreign_seo() && is_singular() && '1' === get_post_meta( get_queried_object_id(), 'digitalisimo_seo_news_exclude', true ) ) echo '<meta name="Googlebot-News" content="noindex">' . "\n";
	}

	/* ------------------------------------------------------------------ */
	/* Mapa del sitio en HTML: [digitalisimo_sitemap type="post,page"].    */
	/* ------------------------------------------------------------------ */

	const HTML_LIMIT = 500;

	public static function html_shortcode( $atts = array() ) {
		$atts    = shortcode_atts( array( 'type' => '' ), $atts, 'digitalisimo_sitemap' );
		$objects = Digitalisimo_Integrations_SEO_Suite::sitemap_posts( get_post_types( array( 'public' => true ), 'objects' ) );
		$wanted  = array_filter( explode( ',', Digitalisimo_Integrations_SEO_Suite::sanitize_sitemap_list( $atts['type'] ) ) );
		if ( $wanted ) $objects = array_intersect_key( $objects, array_flip( $wanted ) );
		$html = '';
		foreach ( $objects as $type => $object ) {
			$args = self::args( $type, 1, self::HTML_LIMIT );
			$args['orderby'] = 'title';
			$args['order']   = 'ASC';
			$ids = get_posts( $args );
			if ( ! $ids ) continue;
			$html .= '<section class="digitalisimo-html-sitemap__group"><h2>' . esc_html( $object->labels->name ?? $type ) . '</h2><ul>';
			foreach ( $ids as $id ) $html .= '<li><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( wp_strip_all_tags( get_the_title( $id ) ) ) . '</a></li>';
			$html .= '</ul></section>';
		}
		return '' === $html ? '' : '<nav class="digitalisimo-html-sitemap" aria-label="Mapa del sitio">' . $html . '</nav>';
	}

	/**
	 * En Multisite se emite un solo urlset con todo; en un sitio individual, un archivo por tipo y número ($file 1, 2…;
	 * 0 = todos los contenidos del tipo en uno, como antes).
	 *
	 * Memoria acotada (producción, 14-dic: un sitio de noticias con 23 000 entradas agotaba 512 MB): por cada lote se
	 * cargan las entradas sin sus metadatos (en un sitio hecho con Elements cada una arrastra su `_elementor_data`), la
	 * imagen destacada se lee con una sola consulta y, al terminar el lote, se suelta de la memoria de la petición lo
	 * que dejó en la caché de objetos.
	 */
	public static function urls_xml( $types, $file = 0 ) {
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$images = (bool) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_sitemap_images', 1 );
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . ( $images ? ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' : '' ) . '>' . "\n";
		$home = 'page' !== get_option( 'show_on_front' );
		$file = max( 0, (int) $file );
		if ( $home && $file <= 1 && ( is_multisite() || in_array( 'page', $types, true ) ) ) echo '<url><loc>' . esc_xml( home_url( '/' ) ) . "</loc></url>\n";
		$per   = intdiv( self::PER_FILE, self::BATCH );
		$first = $file ? ( $file - 1 ) * $per + 1 : 1;
		$last  = $file ? $file * $per : PHP_INT_MAX;
		foreach ( $types as $type ) {
			for ( $page = $first; $page <= $last; ++$page ) {
				$posts = get_posts( self::args( $type, $page ) );
				$ids   = array_map( function( $post ) { return is_object( $post ) ? (int) $post->ID : (int) $post; }, $posts );
				// Un lote de consultas por página del sitemap, nunca una por URL, y sin los metadatos de las entradas.
				if ( $ids && function_exists( '_prime_post_caches' ) ) _prime_post_caches( $ids, true, false );
				$thumbs = $images ? self::thumbnail_ids( $ids ) : array();
				if ( $thumbs && function_exists( '_prime_post_caches' ) ) _prime_post_caches( array_values( array_unique( $thumbs ) ), false, true );
				foreach ( $ids as $post_id ) {
					$url = get_permalink( $post_id ); // Nunca reconstruir ni cambiar el slug del contenido.
					if ( ! $url || ( $home && untrailingslashit( $url ) === untrailingslashit( home_url( '/' ) ) ) ) continue;
					$entry = apply_filters( 'wp_sitemaps_posts_entry', array( 'loc' => $url ), get_post( $post_id ), $type );
					if ( ! is_array( $entry ) || empty( $entry['loc'] ) ) continue;
					echo '<url><loc>' . esc_xml( $url ) . '</loc>';
					if ( $images ) foreach ( self::post_images( $post_id, $thumbs[ $post_id ] ?? 0 ) as $image ) echo '<image:image><image:loc>' . esc_xml( $image ) . '</image:loc></image:image>';
					echo "</url>\n";
				}
				if ( $ids ) self::release( array_merge( $ids, array_values( $thumbs ) ) );
				if ( count( $posts ) < self::BATCH ) break;
			}
		}
		echo "</urlset>\n";
	}

	/**
	 * `_thumbnail_id` de un lote con una sola consulta, sin cargar los demás metadatos de cada entrada (get_post_meta()
	 * los trae todos). Respeta el atajo `get_post_metadata`, como get_post_meta(), y toma el primer valor, como ella.
	 *
	 * @return array<int,int> ID de la entrada => ID del adjunto (sólo las que tienen).
	 */
	private static function thumbnail_ids( array $ids ) {
		global $wpdb;
		$found = array();
		if ( ! $ids ) return $found;
		$rows = isset( $wpdb ) ? (array) $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND post_id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ') ORDER BY meta_id ASC' ) : array(); // phpcs:ignore WordPress.DB -- IDs enteros.
		$saved = array();
		foreach ( $rows as $row ) if ( ! isset( $saved[ (int) $row->post_id ] ) ) $saved[ (int) $row->post_id ] = $row->meta_value;
		foreach ( $ids as $id ) {
			$value = apply_filters( 'get_post_metadata', null, $id, '_thumbnail_id', true, 'post' );
			if ( null !== $value ) $value = is_array( $value ) ? ( $value[0] ?? '' ) : $value;
			else $value = $saved[ $id ] ?? '';
			if ( (int) $value ) $found[ $id ] = (int) $value;
		}
		return $found;
	}

	/**
	 * Suelta de la memoria de esta petición lo que un lote dejó en la caché de objetos (entradas, metadatos, términos y
	 * adjuntos); WordPress nunca lo hace solo. Con una caché persistente (Redis…) sólo se vacía su copia en memoria: lo
	 * guardado en el servidor de caché no se toca. Sin esa función (WordPress < 6.1 o una caché que no la ofrece), se
	 * quitan las entradas del lote.
	 */
	private static function release( array $ids ) {
		if ( function_exists( 'wp_cache_supports' ) && function_exists( 'wp_cache_flush_runtime' ) && wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
			return;
		}
		if ( ! function_exists( 'wp_cache_delete' ) ) return;
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			wp_cache_delete( $id, 'posts' );
			wp_cache_delete( $id, 'post_meta' );
		}
	}
}
