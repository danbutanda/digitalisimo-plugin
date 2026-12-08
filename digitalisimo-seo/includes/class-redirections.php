<?php
defined( 'ABSPATH' ) || exit;

/**
 * Redirecciones del sitio en curso (RM2 de docs/SEO_RANKMATH_OBJECTIVE.md).
 *
 * Las reglas viven en una tabla por sitio. El front sólo mira el indicador con autoload
 * `digitalisimo_seo_redirect_on`: sin reglas activas no hace ninguna consulta, y con reglas lee
 * un índice precalculado (una opción sin autoload) en lugar de recorrer la tabla.
 *
 * Una regla puede llevar categoría y programación (desde/hasta, en GMT). El índice sólo contiene
 * las reglas vigentes y anota la próxima fecha en que eso cambia: un evento de WP-cron lo
 * reconstruye entonces y, si el cron se retrasa, lo hace la primera visita que lo note.
 */
class Digitalisimo_Integrations_Redirections {
	const DB_VERSION = 3;
	/** Hasta cuántos saltos se sigue una cadena de reglas del propio sitio (A→B→C) para mandar directo al final. */
	const MAX_HOPS   = 5;
	/** Subpáginas que se cubren cuando cambia la dirección de una página padre. */
	const MAX_DESCENDANTS = 300;
	/** Marca de que la migración volvió a encender el vigilante que la importación de Rank Math había apagado. */
	const RESTORED   = 'digitalisimo_seo_slug_watch_restored';
	/** Quién apagó el vigilante y cuándo: {by: owner, user, time}. Lo que el dueño apagó nunca se vuelve a encender. */
	const WATCH_OFF  = 'digitalisimo_seo_slug_watch_off';
	const DB_OPTION  = 'digitalisimo_seo_redirections_db';
	const FLAG       = 'digitalisimo_seo_redirect_on';
	const INDEX      = 'digitalisimo_seo_redirect_index';
	const CODES      = array( 301, 302, 307, 410, 451 );
	const PER_PAGE   = 50;
	const TICK       = 'digitalisimo_seo_redirect_tick';
	/** Columnas del CSV: las de Rank Math más la programación. */
	const CSV_COLUMNS = array( 'id', 'source', 'matching', 'destination', 'type', 'category', 'status', 'ignore', 'starts', 'ends' );
	const CSV_MAX_ROWS = 5000;

	/** @var array<int,string> Enlaces anteriores de los contenidos que se están guardando. */
	private static $before = array();

	public static function comparisons() { return array( 'exact' => 'Exacta', 'start' => 'Empieza por', 'end' => 'Termina en', 'contains' => 'Contiene', 'regex' => 'Expresión regular' ); }
	public static function code_labels() { return array( 301 => '301 · permanente', 302 => '302 · temporal', 307 => '307 · temporal (conserva el método)', 410 => '410 · contenido eliminado', 451 => '451 · no disponible por motivos legales' ); }

	public static function table() { global $wpdb; return $wpdb->prefix . 'digitalisimo_redirections'; }

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_install' ) );
		add_action( 'admin_post_digitalisimo_seo_redirect_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_digitalisimo_seo_redirect_action', array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_post_digitalisimo_seo_redirect_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_digitalisimo_seo_redirect_import', array( __CLASS__, 'handle_import' ) );
		add_action( self::TICK, array( __CLASS__, 'refresh_index' ) );
		add_action( 'pre_post_update', array( __CLASS__, 'remember_post' ), 10, 1 );
		add_action( 'post_updated', array( __CLASS__, 'watch_post' ), 10, 3 );
		add_action( 'edit_terms', array( __CLASS__, 'remember_term' ), 10, 2 );
		add_action( 'edited_term', array( __CLASS__, 'watch_term' ), 10, 3 );
		add_action( 'update_option_digitalisimo_integrations_options', array( __CLASS__, 'watch_toggle' ), 10, 2 );
		if ( ! is_admin() ) add_action( 'wp', array( __CLASS__, 'maybe_redirect' ), 11 );
	}

	private static function o( $key, $default = '' ) { return Digitalisimo_Integrations_SEO_Resolver::option( $key, $default ); }

	/** Crea o actualiza la tabla del sitio en curso. */
	public static function maybe_install() {
		if ( (int) get_option( self::DB_OPTION ) >= self::DB_VERSION ) return;
		self::install();
	}
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL auto_increment,
			sources longtext NOT NULL,
			url_to text NOT NULL,
			header_code smallint(4) unsigned NOT NULL default 301,
			hits bigint(20) unsigned NOT NULL default 0,
			status varchar(20) NOT NULL default 'active',
			origin varchar(20) NOT NULL default 'manual',
			import_key varchar(64) NOT NULL default '',
			category varchar(100) NOT NULL default '',
			starts datetime NULL default NULL,
			ends datetime NULL default NULL,
			created datetime NOT NULL default '0000-00-00 00:00:00',
			updated datetime NOT NULL default '0000-00-00 00:00:00',
			last_accessed datetime NULL default NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY import_key (import_key),
			KEY category (category)
		) $charset;" );
		self::restore_slug_watch();
		update_option( self::DB_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Una sola vez por sitio (DB_VERSION 3): la importación de Rank Math copiaba su «Auto Post Redirect», que Rank Math
	 * trae apagado de fábrica, y dejaba sin 301 los cambios de enlace (una página renombrada respondía 404). Si el
	 * vigilante quedó apagado en un sitio que importó de Rank Math sin tener ese ajuste encendido, se vuelve a encender.
	 * Un sitio que nunca importó, o que lo apagó con Rank Math encendido, no cambia.
	 */
	public static function restore_slug_watch() {
		$off = get_option( self::WATCH_OFF, array() );
		if ( is_array( $off ) && 'owner' === ( $off['by'] ?? '' ) ) return false; // Lo apagó el dueño a propósito.
		$site = get_option( Digitalisimo_Integrations_Settings::OPTION, array() );
		if ( ! is_array( $site ) || ! array_key_exists( 'seo_redirect_slug_watch', $site ) || (int) $site['seo_redirect_slug_watch'] ) return false;
		if ( ! get_option( 'digitalisimo_seo_rankmath_job' ) ) return false;
		$rank_math = get_option( 'rank-math-options-general', array() );
		if ( is_array( $rank_math ) && in_array( strtolower( (string) ( $rank_math['redirections_post_redirect'] ?? '' ) ), array( 'on', '1', 'yes', 'true' ), true ) ) return false;
		$site['seo_redirect_slug_watch'] = 1;
		update_option( Digitalisimo_Integrations_Settings::OPTION, $site );
		update_option( self::RESTORED, time(), false );
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Reglas puras: normalización, validación y coincidencia (sin BD).     */
	/* ------------------------------------------------------------------ */

	/**
	 * Separa una URI en ruta relativa a la portada (sin barras de los extremos) y query string.
	 * Admite URLs completas: el dominio se descarta porque cada sitio sólo redirige sus rutas.
	 */
	public static function relative( $uri, $home_path = '/' ) {
		$uri   = trim( (string) $uri );
		$uri   = (string) preg_replace( '~^[a-z][a-z0-9+.-]*://[^/?#]*~i', '', $uri );
		$uri   = explode( '#', $uri )[0];
		$query = '';
		if ( false !== ( $q = strpos( $uri, '?' ) ) ) { $query = substr( $uri, $q + 1 ); $uri = substr( $uri, 0, $q ); }
		$path = '/' . ltrim( rawurldecode( $uri ), '/' );
		$base = '/' . trim( (string) $home_path, '/' );
		if ( '/' !== $base && ( $path === $base || 0 === strpos( $path, $base . '/' ) ) ) $path = substr( $path, strlen( $base ) );
		return array( trim( $path, '/' ), $query );
	}

	/** Patrón regex listo para preg_*: delimitador escapado y bandera de mayúsculas. */
	public static function regex( $pattern, $ignore_case = false ) {
		return '@' . str_replace( '@', '\\@', (string) $pattern ) . '@' . ( $ignore_case ? 'i' : '' );
	}

	public static function valid_regex( $pattern ) {
		if ( '' === (string) $pattern || strlen( $pattern ) > 500 ) return false;
		return false !== @preg_match( self::regex( $pattern ), '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	/**
	 * Limpia un origen. Devuelve null si no es válido: una regla inválida nunca se activa.
	 *
	 * @return array{pattern:string,comparison:string,ignore:string}|null
	 */
	public static function sanitize_source( $source, $home_path = '/' ) {
		if ( ! is_array( $source ) ) return null;
		$comparison = (string) ( $source['comparison'] ?? 'exact' );
		if ( ! array_key_exists( $comparison, self::comparisons() ) ) return null;
		$pattern = trim( wp_strip_all_tags( (string) ( $source['pattern'] ?? '' ) ) );
		if ( 'regex' === $comparison ) {
			if ( ! self::valid_regex( $pattern ) ) return null;
		} else {
			list( $path, $query ) = self::relative( $pattern, $home_path );
			$pattern = '' !== $query ? $path . '?' . $query : $path;
		}
		if ( '' === $pattern ) return null; // La portada nunca es un origen: dejaría el sitio sin inicio.
		$ignore = in_array( $source['ignore'] ?? '', array( 'case', '1', 1, true ), true ) ? 'case' : '';
		return array( 'pattern' => $pattern, 'comparison' => $comparison, 'ignore' => $ignore );
	}

	/** Destino: ruta del sitio, URL http(s) o vacío para 410/451. Cualquier otro esquema se rechaza. */
	public static function sanitize_target( $target ) {
		$target = trim( (string) $target );
		if ( '' === $target ) return '';
		if ( preg_match( '#^https?://#i', $target ) ) return esc_url_raw( $target, array( 'http', 'https' ) );
		if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $target ) || 0 === strpos( $target, '//' ) ) return '';
		return '/' . ltrim( preg_replace( '/[\s<>"]/', '', $target ), '/' );
	}

	public static function compare( $source, $uri ) {
		$pattern = (string) $source['pattern'];
		$ci      = 'case' === ( $source['ignore'] ?? '' );
		switch ( $source['comparison'] ) {
			case 'regex':
				return 1 === @preg_match( self::regex( $pattern, $ci ), $uri ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			case 'exact':
				return $ci ? strtolower( trim( $pattern, '/' ) ) === strtolower( $uri ) : trim( $pattern, '/' ) === $uri;
		}
		$pattern = trim( $pattern, '/' );
		if ( '' === $pattern ) return false;
		$haystack = $ci ? strtolower( $uri ) : $uri;
		$needle   = $ci ? strtolower( $pattern ) : $pattern;
		if ( 'start' === $source['comparison'] ) return 0 === strpos( $haystack, $needle );
		if ( 'end' === $source['comparison'] ) return substr( $haystack, -strlen( $needle ) ) === $needle;
		return false !== strpos( $haystack, $needle );
	}

	/**
	 * Busca la primera regla del índice que coincide: primero los orígenes exactos (por clave), luego
	 * el resto en el orden del índice (las más recientes primero). Prueba la ruta sin query y, si no
	 * coincide, con la query, como hacía el origen de las reglas importadas.
	 *
	 * @return array{rule:array,source:array,uri:string}|null
	 */
	public static function find( array $index, $path, $query = '' ) {
		$candidates = array( $path );
		if ( '' !== $query ) $candidates[] = $path . '?' . $query;
		foreach ( $candidates as $uri ) {
			foreach ( array( 'exact' => $uri, 'exact_ci' => strtolower( $uri ) ) as $map => $key ) {
				if ( isset( $index[ $map ][ $key ], $index['rules'][ $index[ $map ][ $key ] ] ) ) {
					$rule = $index['rules'][ $index[ $map ][ $key ] ];
					foreach ( $rule['s'] as $source ) if ( 'exact' === $source['comparison'] && self::compare( $source, $uri ) ) return array( 'rule' => $rule, 'source' => $source, 'uri' => $uri );
				}
			}
			foreach ( $index['scan'] ?? array() as $id ) {
				$rule = $index['rules'][ $id ] ?? null;
				if ( ! $rule ) continue;
				foreach ( $rule['s'] as $source ) {
					if ( 'exact' !== $source['comparison'] && self::compare( $source, $uri ) ) return array( 'rule' => $rule, 'source' => $source, 'uri' => $uri );
				}
			}
		}
		return null;
	}

	/**
	 * Destino final de una coincidencia; con regex admite referencias $1…$99 al origen. El destino se arma con las capturas
	 * y, como en Rank Math, conserva lo que sigue a la coincidencia («producto-(\d+)» → /p/$1 lleva /producto-12/ficha a
	 * /p/12/ficha); lo que la precede ya no (preg_replace sobre la URI lo arrastraba: con «blog/(.*)», GET
	 * /https://otro.test/blog/x terminaba en https://otro.test//noticias/x). Las importadas de Yoast y de SEOPress sólo
	 * sustituyen capturas, como ellos. El dominio lo fija la regla: una captura sólo puede poner un subdominio de ese dominio
	 * («https://$1.sitio.test/»). '' si no se puede armar (no se redirige).
	 */
	public static function destination( array $match ) {
		$to = (string) $match['rule']['u'];
		if ( 'regex' !== $match['source']['comparison'] || ! preg_match( '/\$\d/', $to ) ) return $to;
		$uri = (string) $match['uri'];
		if ( 1 !== @preg_match( self::regex( $match['source']['pattern'], 'case' === ( $match['source']['ignore'] ?? '' ) ), $uri, $groups, PREG_OFFSET_CAPTURE ) ) return ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$out = (string) preg_replace_callback( '/\$(\d{1,2})/', function( $m ) use ( $groups ) { return isset( $groups[ (int) $m[1] ] ) && $groups[ (int) $m[1] ][1] >= 0 ? (string) $groups[ (int) $m[1] ][0] : ''; }, $to );
		if ( ! in_array( $match['rule']['o'] ?? '', array( 'yoast', 'seopress' ), true ) ) $out .= (string) substr( $uri, $groups[0][1] + strlen( $groups[0][0] ) );
		if ( preg_match( '#^https?://#i', $to ) ) {
			// La autoridad se lee a mano: parse_url() y el navegador no la leen igual con «\» o «@» (el navegador toma «\»
			// por «/»: «https://otro.test\.sitio.test/» iba a otro.test). Sólo letras, dígitos, «.», «-», UTF-8 y un puerto.
			$authority = self::authority( $out );
			if ( ! preg_match( '/^[A-Za-z0-9.\-\x80-\xff]+(:\d{1,5})?$/', $authority ) ) return '';
			$got = strtolower( (string) preg_replace( '/:\d+$/', '', $authority ) );
			if ( in_array( '', explode( '.', $got ), true ) || preg_match( '/(^|\.)-|-(\.|$)/', $got ) ) return ''; // Etiqueta vacía (captura vacía) o mal formada.
			$template = strtolower( (string) preg_replace( '/:\d+$/', '', self::authority( $to ) ) );
			if ( $got === (string) preg_replace( '/\$\d{1,2}/', '', $template ) ) return $out;
			$own = self::own_domain( $template );
			return '' !== $own && substr( $got, -strlen( $own ) ) === $own ? $out : '';
		}
		// Ruta del sitio: «//otro.test» o «/\otro.test» los navegadores los abren como otro dominio, también con un tabulador
		// o un salto de línea en medio (los quitan antes de leer la URL).
		return '/' . ltrim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', '', $out ), '/\\' );
	}

	/** Autoridad de una URL http(s): hasta la primera «/», «?» o «#». Una «\\» queda dentro, y el host la rechaza. */
	private static function authority( $url ) {
		return preg_match( '#^https?://([^/?\#]*)#i', (string) $url, $m ) ? $m[1] : '';
	}

	/**
	 * Dominio propio de una plantilla con capturas en el host: lo que sigue a la última referencia, desde su primer punto
	 * («$1-cdn.sitio.test» → «.sitio.test»), con al menos dos etiquetas. '' si la captura pondría el dominio.
	 */
	private static function own_domain( $host ) {
		if ( ! preg_match_all( '/\$\d{1,2}/', (string) $host, $refs, PREG_OFFSET_CAPTURE ) ) return '';
		$last = end( $refs[0] );
		$tail = (string) substr( (string) $host, $last[1] + strlen( $last[0] ) );
		$dot  = strpos( $tail, '.' );
		if ( false === $dot ) return '';
		$own = substr( $tail, $dot );
		return preg_match( '/^\.[a-z0-9\x80-\xff-]+\.[a-z0-9\x80-\xff.-]+$/', $own ) ? $own : '';
	}

	/**
	 * Si un destino con capturas ya no redirige desde la revisión de seguridad: el host lo pondría una captura
	 * («https://$1», «https://digitalisimo.$1/»). Se marca en la lista de reglas para que el dueño la corrija.
	 */
	public static function template_risky( $to ) {
		$to = (string) $to;
		if ( ! preg_match( '#^https?://#i', $to ) || ! preg_match( '/\$\d/', self::authority( $to ) ) ) return false;
		$host = strtolower( (string) preg_replace( '/:\d+$/', '', self::authority( $to ) ) );
		if ( '' !== self::own_domain( $host ) ) return false;
		// «https://shop.test$1»: la captura empieza la ruta; vale si sin ella queda un dominio completo.
		$fixed = (string) preg_replace( '/\$\d{1,2}/', '', $host );
		return ! ( preg_match( '/\$\d{1,2}$/', $host ) && preg_match( '/^[a-z0-9\x80-\xff-]+(\.[a-z0-9\x80-\xff-]+)+$/', $fixed ) );
	}

	/**
	 * Si otra regla (activa o inactiva) ya tiene este origen: un importador no crea una segunda que le gane por ser más
	 * reciente. Las exactas se comparan sin distinguir mayúsculas; las demás, con su comparación.
	 */
	public static function origin_taken( array $source ) {
		global $wpdb;
		$clean = self::sanitize_source( $source, (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		if ( ! $clean ) return false;
		$like = '%' . $wpdb->esc_like( '"pattern":' . wp_json_encode( $clean['pattern'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '%';
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT sources FROM ' . self::table() . " WHERE status IN ('active','inactive') AND sources LIKE %s", $like ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( (array) json_decode( (string) $row['sources'], true ) as $other ) {
				if ( ! is_array( $other ) || ( $other['comparison'] ?? '' ) !== $clean['comparison'] ) continue;
				$a = (string) ( $other['pattern'] ?? '' );
				if ( 'exact' === $clean['comparison'] ? strtolower( trim( $a, '/' ) ) === strtolower( $clean['pattern'] ) : $a === $clean['pattern'] ) return true;
			}
		}
		return false;
	}

	/**
	 * Anota quién apaga «Redirigir al cambiar un enlace» al guardar los ajustes del sitio (la importación de Rank Math
	 * ya no lo apaga): así la migración nunca vuelve a encender lo que el dueño apagó. Encenderlo borra la marca.
	 */
	public static function watch_toggle( $old, $new ) {
		$was = (int) ( is_array( $old ) && array_key_exists( 'seo_redirect_slug_watch', $old ) ? $old['seo_redirect_slug_watch'] : 1 );
		$now = (int) ( is_array( $new ) && array_key_exists( 'seo_redirect_slug_watch', $new ) ? $new['seo_redirect_slug_watch'] : 1 );
		if ( $was && ! $now ) update_option( self::WATCH_OFF, array( 'by' => 'owner', 'user' => (int) get_current_user_id(), 'time' => time() ), false );
		elseif ( ! $was && $now ) delete_option( self::WATCH_OFF );
	}

	/**
	 * Ruta relativa de un destino si es del propio sitio (ruta que empieza por una sola barra, o URL con el mismo
	 * host); null si es externo. Un destino con referencias ($1) no se puede comparar y cuenta como externo.
	 */
	public static function own_path( $to, $home_host, $home_path = '/' ) {
		$to = trim( (string) $to );
		if ( '' === $to || preg_match( '/\$\d/', $to ) || 0 === strpos( $to, '//' ) ) return null;
		if ( preg_match( '#^https?://#i', $to ) && strtolower( (string) parse_url( $to, PHP_URL_HOST ) ) !== strtolower( (string) $home_host ) ) return null;
		if ( ! preg_match( '#^(https?://|/)#i', $to ) ) return null;
		list( $path ) = self::relative( $to, $home_path );
		return $path;
	}

	/**
	 * Sigue la cadena de reglas del propio sitio desde un destino: con A→B y B→C, A va directo a C (un solo salto
	 * para buscadores y visitantes). Devuelve el destino final, o '' si la cadena vuelve a una ruta ya vista (A→B→A):
	 * un bucle nunca se sirve. Una regla automática de cambio de enlace sólo cuenta si su ruta ya no existe ($alive).
	 * La query y el ancla de un destino intermedio se conservan si el siguiente salto no trae las suyas.
	 *
	 * @param callable|null $alive Recibe una ruta relativa y dice si hoy responde con un contenido.
	 */
	public static function follow( array $index, $to, $from_path, $home_host, $home_path = '/', $alive = null ) {
		$seen = array( (string) $from_path => true );
		for ( $hop = 0; $hop < self::MAX_HOPS; $hop++ ) {
			$path = self::own_path( $to, $home_host, $home_path );
			if ( null === $path ) return $to;
			if ( isset( $seen[ $path ] ) ) return '';
			$seen[ $path ] = true;
			$next = '' === $path ? null : self::find( $index, $path );
			if ( ! $next || ! in_array( (int) $next['rule']['c'], array( 301, 302, 307 ), true ) ) return $to;
			if ( 'slug' === ( $next['rule']['o'] ?? '' ) && $alive && call_user_func( $alive, $path ) ) return $to;
			$dest = self::destination( $next );
			if ( '' === $dest ) return $to;
			$to = self::carry( $to, $dest );
		}
		return $to;
	}

	/**
	 * Destino del siguiente salto con la query y el ancla del intermedio cuando el siguiente no trae las suyas
	 * (pura): m → /b/?ref=promo y b → /c/ sirven /c/?ref=promo.
	 */
	public static function carry( $from, $dest ) {
		$query  = (string) parse_url( (string) $from, PHP_URL_QUERY );
		$anchor = (string) parse_url( (string) $from, PHP_URL_FRAGMENT );
		$parts  = explode( '#', (string) $dest, 2 );
		$base   = $parts[0];
		$own    = $parts[1] ?? '';
		if ( '' !== $query && false === strpos( $base, '?' ) ) $base .= '?' . $query;
		if ( '' === $own && '' !== $anchor ) $own = $anchor;
		return $base . ( '' !== $own ? '#' . $own : '' );
	}

	/**
	 * Al mover un contenido de $from a $to, qué reglas activas que llevaban a $from hay que tocar. Sólo las que creó el
	 * vigilante (origen «slug»): van ahora a $new_url conservando su query y su ancla (A→B y luego B→C deja A→C), salvo
	 * las que salen de $to, que harían un bucle y se desactivan. Las manuales, de CSV, importadas o de un agente nunca
	 * se modifican: sólo se avisa (`notice`); al servirlas, follow() ya evita la cadena.
	 *
	 * @param array $rows Filas con id, sources (JSON), url_to y origin.
	 * @return array{update:array<int,string>,deactivate:int[],notice:int[]}
	 */
	public static function retarget( array $rows, $from, $to, $new_url, $home_host, $home_path = '/' ) {
		$out = array( 'update' => array(), 'deactivate' => array(), 'notice' => array() );
		foreach ( $rows as $row ) {
			if ( self::own_path( $row['url_to'] ?? '', $home_host, $home_path ) !== (string) $from ) continue;
			if ( 'slug' !== ( $row['origin'] ?? '' ) ) { $out['notice'][] = (int) $row['id']; continue; }
			$query  = (string) parse_url( (string) $row['url_to'], PHP_URL_QUERY );
			$anchor = (string) parse_url( (string) $row['url_to'], PHP_URL_FRAGMENT );
			$loops  = false;
			foreach ( (array) json_decode( (string) ( $row['sources'] ?? '' ), true ) as $source ) if ( is_array( $source ) && 'exact' === ( $source['comparison'] ?? '' ) && strtolower( trim( (string) $source['pattern'], '/' ) ) === strtolower( (string) $to ) ) $loops = true;
			if ( $loops ) $out['deactivate'][] = (int) $row['id'];
			else $out['update'][ (int) $row['id'] ] = (string) $new_url . ( '' !== $query ? '?' . $query : '' ) . ( '' !== $anchor ? '#' . $anchor : '' );
		}
		return $out;
	}

	/**
	 * Índice compacto de las reglas activas y vigentes, de la más reciente a la más antigua. `next` es el
	 * próximo instante (timestamp) en que una regla programada entra o sale; 0 si ninguna cambiará.
	 */
	public static function build_index( array $rows, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		// Los orígenes exactos se encuentran por clave; sólo las reglas con patrones se recorren (`scan`).
		$index = array( 'exact' => array(), 'exact_ci' => array(), 'rules' => array(), 'scan' => array(), 'next' => 0 );
		foreach ( $rows as $row ) {
			$starts = self::timestamp( $row['starts'] ?? null );
			$ends   = self::timestamp( $row['ends'] ?? null );
			foreach ( array( $starts, $ends ) as $edge ) if ( $edge > $now && ( ! $index['next'] || $edge < $index['next'] ) ) $index['next'] = $edge;
			if ( ( $starts && $starts > $now ) || ( $ends && $ends <= $now ) ) continue;
			$sources = json_decode( (string) $row['sources'], true );
			if ( ! is_array( $sources ) || ! $sources ) continue;
			$id      = (int) $row['id'];
			$pattern = false;
			$index['rules'][ $id ] = array( 'i' => $id, 's' => $sources, 'u' => (string) $row['url_to'], 'c' => (int) $row['header_code'], 'o' => (string) ( $row['origin'] ?? '' ) );
			foreach ( $sources as $source ) {
				if ( 'exact' !== $source['comparison'] ) { $pattern = true; continue; }
				$key = trim( (string) $source['pattern'], '/' );
				if ( 'case' === $source['ignore'] ) { if ( ! isset( $index['exact_ci'][ strtolower( $key ) ] ) ) $index['exact_ci'][ strtolower( $key ) ] = $id; }
				elseif ( ! isset( $index['exact'][ $key ] ) ) $index['exact'][ $key ] = $id;
			}
			if ( $pattern ) $index['scan'][] = $id;
		}
		return $index;
	}

	/** Fecha GMT de la tabla ('Y-m-d H:i:s') a timestamp; 0 si no hay. */
	public static function timestamp( $value ) {
		$value = (string) $value;
		if ( '' === $value || 0 === strpos( $value, '0000' ) ) return 0;
		$time = strtotime( $value . ' UTC' );
		return false === $time ? 0 : $time;
	}

	/** Fecha libre (CSV, formulario ya en GMT) a 'Y-m-d H:i:s' GMT, o null. */
	public static function sanitize_datetime( $value ) {
		$value = trim( str_replace( 'T', ' ', (string) $value ) );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?: (\d{2}):(\d{2})(?::(\d{2}))?)?$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) return null;
		$h = (int) ( $m[4] ?? 0 ); $i = (int) ( $m[5] ?? 0 ); $sec = (int) ( $m[6] ?? 0 );
		if ( $h > 23 || $i > 59 || $sec > 59 ) return null;
		return sprintf( '%04d-%02d-%02d %02d:%02d:%02d', $m[1], $m[2], $m[3], $h, $i, $sec );
	}

	public static function sanitize_category( $value ) {
		$value = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $value ) ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 100 ) : substr( $value, 0, 100 );
	}

	/* ------------------------------------------------------------------ */
	/* Front.                                                               */
	/* ------------------------------------------------------------------ */

	private static function skip_request() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) return true;
		if ( is_customize_preview() || is_preview() || isset( $_GET['elementor-preview'] ) || isset( $_GET['preview_id'] ) ) return true; // phpcs:ignore WordPress.Security.NonceVerification
		$uri = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		if ( '' === $uri || false !== strpos( $uri, 'wp-login.php' ) || false !== strpos( $uri, '/wp-admin' ) ) return true;
		return false;
	}

	/** Ruta privada de acceso (SEO o Tools): nunca se redirige. */
	private static function private_login_path() {
		if ( class_exists( 'Digitalisimo\\Tools\\Hide_Login' ) && is_callable( array( 'Digitalisimo\\Tools\\Hide_Login', 'slug' ) ) ) return (string) call_user_func( array( 'Digitalisimo\\Tools\\Hide_Login', 'slug' ) );
		if ( class_exists( 'Digitalisimo_Integrations_Hide_Login' ) ) return (string) Digitalisimo_Integrations_Hide_Login::slug();
		return '';
	}

	public static function maybe_redirect() {
		if ( ! self::o( 'seo_redirect_enabled', 1 ) || self::skip_request() || Digitalisimo_Integrations_SEO_Resolver::foreign_seo() ) return;
		$active = self::active_count();
		$fallback = $active ? '' : (string) self::o( 'seo_redirect_fallback_url', '' );
		if ( ! $active && ( '' === $fallback || ! is_404() ) ) return;
		list( $path, $query ) = self::relative( (string) $_SERVER['REQUEST_URI'], (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		$private = trim( self::private_login_path(), '/' );
		if ( '' !== $private && ( $path === $private || 0 === strpos( $path, $private . '/' ) ) ) return;
		$match = null;
		if ( $active ) {
			$index = get_option( self::INDEX, array() );
			// Una regla programada entró o salió y el cron aún no pasó: el índice se rehace ahora.
			if ( is_array( $index ) && ! empty( $index['next'] ) && time() >= (int) $index['next'] ) $index = self::refresh_index();
			$match = is_array( $index ) ? self::find( $index, $path, $query ) : null;
			// Una 301 creada por un cambio de enlace sólo vale mientras la dirección anterior no exista: si un contenido
			// nuevo ocupa esa dirección, se sirve el contenido (como hace WordPress con _wp_old_slug).
			if ( $match && 'slug' === ( $match['rule']['o'] ?? '' ) && ! is_404() ) $match = null;
		}
		if ( ! $match ) {
			$fallback = $fallback ?: (string) self::o( 'seo_redirect_fallback_url', '' );
			if ( '' === $fallback || ! is_404() || '' === $path ) return;
			self::send( self::sanitize_target( $fallback ), self::fallback_code(), $path, '' );
			return;
		}
		$code = (int) $match['rule']['c'];
		if ( in_array( $code, array( 410, 451 ), true ) ) {
			self::hit( $match );
			global $wp_query;
			if ( $wp_query ) $wp_query->set_404();
			status_header( $code );
			nocache_headers();
			return;
		}
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$to = self::follow( $index, self::destination( $match ), $path, (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ), $home_path, function( $p ) { return (bool) url_to_postid( home_url( '/' . $p . '/' ) ); } );
		if ( '' === $to ) return; // Bucle entre reglas: mejor un 404 que una redirección infinita.
		// La visita cuenta sólo si la regla redirige: un destino que no se pudo armar no la hace parecer activa.
		self::hit( $match );
		self::send( $to, $code, $path, $query );
	}

	private static function hit( array $match ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET hits = hits + 1, last_accessed = %s WHERE id = %d', current_time( 'mysql', true ), (int) $match['rule']['i'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Reglas activas según el indicador con autoload. Se lee de las opciones ya cargadas: un get_option()
	 * de una opción que aún no existe consultaría la base de datos en cada visita de un sitio sin reglas.
	 */
	private static function active_count() {
		$all = wp_load_alloptions();
		return (int) ( $all[ self::FLAG ] ?? 0 );
	}

	private static function fallback_code() { $code = (int) self::o( 'seo_redirect_default_code', 301 ); return in_array( $code, array( 301, 302, 307 ), true ) ? $code : 301; }

	private static function send( $to, $code, $path, $query ) {
		if ( '' === (string) $to ) return;
		$absolute = preg_match( '#^https?://#i', $to ) ? $to : home_url( '/' . ltrim( $to, '/' ) );
		// Nunca hacia sí misma: un bucle dejaría la URL inaccesible.
		if ( wp_parse_url( $absolute, PHP_URL_HOST ) === wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) {
			list( $target_path ) = self::relative( $absolute, (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
			if ( $target_path === $path ) return;
		}
		if ( '' !== $query && false === strpos( $absolute, '?' ) ) $absolute .= '?' . $query;
		if ( wp_redirect( esc_url_raw( $absolute ), $code, 'DIGITALISIMO' ) ) exit;
	}

	/* ------------------------------------------------------------------ */
	/* Escritura.                                                           */
	/* ------------------------------------------------------------------ */

	/** Reconstruye el índice y el indicador del front tras cualquier cambio. */
	public static function refresh_index() {
		global $wpdb;
		self::maybe_install();
		$rows  = $wpdb->get_results( 'SELECT id, sources, url_to, header_code, origin, starts, ends FROM ' . self::table() . " WHERE status = 'active' ORDER BY updated DESC, id DESC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$index = self::build_index( (array) $rows );
		update_option( self::INDEX, $index, false );
		// Con sólo reglas futuras el front también debe leer el índice para notar cuándo empiezan.
		update_option( self::FLAG, count( $index['rules'] ) ?: ( $index['next'] ? 1 : 0 ), true );
		wp_clear_scheduled_hook( self::TICK );
		if ( $index['next'] ) wp_schedule_single_event( (int) $index['next'], self::TICK );
		return $index;
	}

	/**
	 * Guarda una regla. Devuelve el ID o un WP_Error con el motivo; la regla inválida no se escribe.
	 *
	 * @param array $data sources (lista de orígenes), url_to, header_code, status, origin, import_key, hits, created, updated, last_accessed.
	 */
	public static function save( array $data, $id = 0, $refresh = true ) {
		global $wpdb;
		self::maybe_install();
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$sources   = array();
		foreach ( (array) ( $data['sources'] ?? array() ) as $source ) { $clean = self::sanitize_source( $source, $home_path ); if ( $clean ) $sources[] = $clean; }
		if ( ! $sources ) return new WP_Error( 'source', 'El origen está vacío o no es válido.' );
		$code = (int) ( $data['header_code'] ?? 301 );
		if ( ! in_array( $code, self::CODES, true ) ) return new WP_Error( 'code', 'Código de respuesta no admitido.' );
		$to = in_array( $code, array( 410, 451 ), true ) ? '' : self::sanitize_target( $data['url_to'] ?? '' );
		if ( '' === $to && ! in_array( $code, array( 410, 451 ), true ) ) return new WP_Error( 'target', 'El destino debe ser una ruta del sitio o una URL http(s).' );
		if ( '' !== $to ) {
			list( $target_path ) = self::relative( $to, $home_path );
			$own = 0 === strpos( $to, '/' ) || wp_parse_url( $to, PHP_URL_HOST ) === wp_parse_url( home_url( '/' ), PHP_URL_HOST );
			foreach ( $sources as $source ) if ( $own && 'exact' === $source['comparison'] && trim( $source['pattern'], '/' ) === $target_path ) return new WP_Error( 'loop', 'El destino es el mismo que el origen.' );
		}
		$starts = self::sanitize_datetime( $data['starts'] ?? '' );
		$ends   = self::sanitize_datetime( $data['ends'] ?? '' );
		if ( $starts && $ends && $ends <= $starts ) return new WP_Error( 'window', 'La fecha de fin debe ser posterior a la de inicio.' );
		$now  = current_time( 'mysql', true );
		$row  = array(
			'category'    => self::sanitize_category( $data['category'] ?? '' ),
			'starts'      => $starts,
			'ends'        => $ends,
			'sources'     => wp_json_encode( $sources, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'url_to'      => $to,
			'header_code' => $code,
			'status'      => 'inactive' === ( $data['status'] ?? 'active' ) ? 'inactive' : 'active',
			'updated'     => $data['updated'] ?? $now,
		);
		if ( $id ) {
			$wpdb->update( self::table(), $row, array( 'id' => (int) $id ) );
		} else {
			$row += array(
				'origin'        => sanitize_key( $data['origin'] ?? 'manual' ),
				'import_key'    => substr( sanitize_text_field( $data['import_key'] ?? '' ), 0, 64 ),
				'hits'          => absint( $data['hits'] ?? 0 ),
				'created'       => $data['created'] ?? $now,
				'last_accessed' => $data['last_accessed'] ?? null,
			);
			$wpdb->insert( self::table(), $row );
			$id = (int) $wpdb->insert_id;
		}
		if ( $refresh ) self::refresh_index();
		return (int) $id;
	}

	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $row ) $row['sources'] = json_decode( (string) $row['sources'], true ) ?: array();
		return $row ?: null;
	}

	/* ------------------------------------------------------------------ */
	/* Para las abilities (MCP): listar, validar, cambiar y restaurar.      */
	/* ------------------------------------------------------------------ */

	/** Columnas que cambian update-redirection y su deshacer (las visitas y la última visita siguen su curso). */
	const EDITABLE = array( 'sources', 'url_to', 'header_code', 'status', 'category', 'starts', 'ends' );
	/** Segundos que una ability espera el candado de escritura de redirecciones. */
	const LOCK_WAIT = 10;

	/**
	 * Corre $fn con el candado de escritura de redirecciones (GET_LOCK de MySQL o MariaDB, por sitio): dos abilities a la
	 * vez nunca se pisan el respaldo, la regla ni el índice. Ocupado más de LOCK_WAIT segundos (GET_LOCK responde 0): error
	 * y nada escrito. Cualquier otra respuesta (null por un error, o «1=1» del SQLite de Playground) corre sin candado.
	 *
	 * @return mixed Lo que devuelve $fn, o WP_Error si el candado está ocupado.
	 */
	public static function locked( callable $fn ) {
		global $wpdb;
		// GET_LOCK es de todo el servidor MySQL: el nombre lleva la base, el prefijo y el sitio (en Webuzo muchos comparten wp_).
		$name = 'digi_redir_' . md5( ( isset( $wpdb->dbname ) ? (string) $wpdb->dbname : ( defined( 'DB_NAME' ) ? DB_NAME : '' ) ) . '|' . $wpdb->prefix . '|' . ( function_exists( 'get_current_blog_id' ) ? get_current_blog_id() : 1 ) );
		$got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $name, self::LOCK_WAIT ) );
		if ( null !== $got && '0' === (string) $got ) return new WP_Error( 'digitalisimo_seo_redirect_busy', 'Otra escritura de redirecciones está en curso: vuelve a intentarlo en unos segundos. No se cambió nada.', array( 'status' => 409 ) );
		try {
			return $fn();
		} finally {
			if ( '1' === (string) $got ) $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $name ) );
		}
	}

	/** Fila tal cual está en la tabla (sources en JSON), para guardarla y restaurarla exacta; null si no existe. */
	public static function raw( $id ) {
		global $wpdb;
		if ( (int) $id < 1 ) return null;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Cuántas reglas hay, contadas igual que get-redirections (activas e inactivas), y por estado. Para get-site-status:
	 * el indicador del front (FLAG) cuenta sólo las activas compiladas, o 1 con sólo reglas futuras, y no es un conteo.
	 *
	 * @return array{total:int,active:int,inactive:int}
	 */
	public static function counts() {
		if ( (int) get_option( self::DB_OPTION ) < 1 ) return array( 'total' => 0, 'active' => 0, 'inactive' => 0 );
		global $wpdb;
		// Una sola consulta, con el mismo filtro de estados que list_rules().
		$rows = (array) $wpdb->get_results( 'SELECT status, COUNT(*) AS n FROM ' . self::table() . " WHERE status IN ('active','inactive') GROUP BY status", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$by   = array( 'active' => 0, 'inactive' => 0 );
		foreach ( $rows as $row ) if ( isset( $by[ $row['status'] ?? '' ] ) ) $by[ $row['status'] ] = (int) $row['n'];
		return array( 'total' => $by['active'] + $by['inactive'] ) + $by;
	}

	/**
	 * Una página de reglas para get-redirections, de la más nueva a la más antigua (por id: el orden no cambia al editar
	 * una, así recorrer las páginas no salta ni repite reglas). Sólo lee.
	 *
	 * @param array $args id, search (en el origen y en el destino), status, code, page y per_page (1–100).
	 * @return array{total:int,rows:array}
	 */
	public static function list_rules( array $args ) {
		global $wpdb;
		$where = array( "status IN ('active','inactive')" );
		$vals  = array();
		if ( ! empty( $args['id'] ) ) { $where[] = 'id = %d'; $vals[] = (int) $args['id']; }
		if ( in_array( $args['status'] ?? '', array( 'active', 'inactive' ), true ) ) { $where[] = 'status = %s'; $vals[] = (string) $args['status']; }
		if ( ! empty( $args['code'] ) ) { $where[] = 'header_code = %d'; $vals[] = (int) $args['code']; }
		$search = (string) ( $args['search'] ?? '' );
		if ( '' !== $search ) {
			// El origen se guarda sin barras en los extremos y dentro de un JSON: se busca igual que está escrito ahí.
			$in_sources = trim( (string) wp_json_encode( '' !== trim( $search, '/' ) ? trim( $search, '/' ) : $search, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), '"' );
			$where[] = '( sources LIKE %s OR url_to LIKE %s )';
			$vals[]  = '%' . $wpdb->esc_like( $in_sources ) . '%';
			$vals[]  = '%' . $wpdb->esc_like( $search ) . '%';
		}
		$per   = min( 100, max( 1, (int) ( $args['per_page'] ?? 50 ) ) );
		$page  = max( 1, (int) ( $args['page'] ?? 1 ) );
		$sql   = ' FROM ' . self::table() . ' WHERE ' . implode( ' AND ', $where );
		$count = 'SELECT COUNT(*)' . $sql;
		// Un solo prepare con todos los valores: un «%» de la búsqueda nunca se lee como marcador.
		$total = (int) $wpdb->get_var( $vals ? $wpdb->prepare( $count, $vals ) : $count ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows  = $total ? (array) $wpdb->get_results( $wpdb->prepare( 'SELECT *' . $sql . ' ORDER BY id DESC LIMIT %d OFFSET %d', array_merge( $vals, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return array( 'total' => $total, 'rows' => $rows );
	}

	/** Un origen como lo escribe una persona: la regex tal cual, las rutas con «/» delante. */
	public static function label( array $source ) {
		$pattern = (string) ( $source['pattern'] ?? '' );
		return 'regex' === ( $source['comparison'] ?? '' ) ? $pattern : '/' . ltrim( $pattern, '/' );
	}

	/**
	 * Una regla como la devuelven las abilities, con los nombres de la entrada de create-redirection y las fechas en UTC
	 * (ISO 8601). Lo opcional (otros orígenes, sin distinguir mayúsculas, categoría y programación) sólo si existe.
	 */
	public static function view( array $row ) {
		$sources = is_array( $row['sources'] ?? null ) ? $row['sources'] : (array) json_decode( (string) ( $row['sources'] ?? '' ), true );
		$sources = array_values( array_filter( $sources, 'is_array' ) );
		$date    = function( $value ) { $value = (string) $value; return '' === $value || 0 === strpos( $value, '0000' ) ? null : str_replace( ' ', 'T', $value ) . 'Z'; };
		$out     = array(
			'id'            => (int) ( $row['id'] ?? 0 ),
			'source'        => $sources ? self::label( $sources[0] ) : '',
			'comparison'    => (string) ( $sources[0]['comparison'] ?? 'exact' ),
			'target'        => (string) ( $row['url_to'] ?? '' ),
			'code'          => (int) ( $row['header_code'] ?? 301 ),
			'status'        => (string) ( $row['status'] ?? '' ),
			'hits'          => (int) ( $row['hits'] ?? 0 ),
			'last_accessed' => $date( $row['last_accessed'] ?? '' ),
			'created'       => $date( $row['created'] ?? '' ),
			'updated'       => $date( $row['updated'] ?? '' ),
			'origin'        => (string) ( $row['origin'] ?? '' ),
		);
		if ( 'case' === ( $sources[0]['ignore'] ?? '' ) ) $out['ignore_case'] = true;
		if ( count( $sources ) > 1 ) $out['sources'] = array_map( function( $s ) { return array( 'source' => self::label( $s ), 'comparison' => (string) ( $s['comparison'] ?? 'exact' ) ) + ( 'case' === ( $s['ignore'] ?? '' ) ? array( 'ignore_case' => true ) : array() ); }, $sources );
		if ( '' !== (string) ( $row['category'] ?? '' ) ) $out['category'] = (string) $row['category'];
		if ( $date( $row['starts'] ?? '' ) ) $out['starts'] = $date( $row['starts'] );
		if ( $date( $row['ends'] ?? '' ) ) $out['ends'] = $date( $row['ends'] );
		return $out;
	}

	/** Orígenes de todas las reglas activas o inactivas: id => lista de orígenes. */
	private static function all_sources() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT id, sources FROM ' . self::table() . " WHERE status IN ('active','inactive') ORDER BY id ASC", ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$out[ (int) $row['id'] ] = array_values( array_filter( (array) json_decode( (string) $row['sources'], true ), 'is_array' ) );
		}
		return $out;
	}

	/**
	 * ¿Sirve DIGITALÍSIMO SEO esta redirección importada? Una regla activa con su clave de importación o, si el origen ya
	 * tenía otra regla (la importación la conservó), una regla activa con el mismo origen. Fase 2b: DIGITALÍSIMO Migración
	 * lo pregunta antes de retirar el plugin que la servía (Yoast SEO Premium o SEOPress).
	 */
	public static function serves( $import_key, array $source, $to = null ) {
		global $wpdb;
		// Con $to, además al mismo destino (saneado como al guardar): una regla del dueño hacia otro sitio no es la misma.
		$want = null === $to ? null : self::sanitize_target( (string) $to );
		$same = static function ( $have ) use ( $want ) { return null === $want || (string) $have === $want; };
		if ( '' !== (string) $import_key ) {
			$have = $wpdb->get_var( $wpdb->prepare( 'SELECT url_to FROM ' . self::table() . " WHERE import_key = %s AND status = 'active' LIMIT 1", (string) $import_key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( null !== $have && $same( $have ) ) return true;
		}
		$clean = self::sanitize_source( $source, (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		$ids   = $clean ? array_map( 'intval', self::rules_with_source( $clean ) ) : array();
		if ( ! $ids ) return false;
		foreach ( (array) $wpdb->get_col( 'SELECT url_to FROM ' . self::table() . " WHERE status = 'active' AND id IN (" . implode( ',', $ids ) . ')' ) as $have ) if ( $same( $have ) ) return true; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- enteros.
		return false;
	}

	/**
	 * Una redirección importada de esos orígenes (yoast, seopress…), activa, exacta y con destino, para comprobarla de
	 * verdad: DIGITALÍSIMO Migración la pide tras retirar el plugin que la servía y mira que siga redirigiendo. null si no
	 * hay ninguna. `from` y `to` son direcciones completas del sitio.
	 *
	 * @return array{from:string,to:string,code:int}|null
	 */
	public static function sample_imported( array $origins ) {
		global $wpdb;
		$origins = array_values( array_filter( array_map( 'sanitize_key', $origins ) ) );
		if ( ! $origins || ! get_option( self::DB_OPTION ) ) return null;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT sources, url_to, header_code FROM ' . self::table() . " WHERE status = 'active' AND url_to <> '' AND header_code IN (301, 302, 307) AND origin IN (" . implode( ',', array_fill( 0, count( $origins ), '%s' ) ) . ') ORDER BY id ASC LIMIT 20', $origins ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
		foreach ( $rows as $row ) {
			$source = ( (array) json_decode( (string) $row['sources'], true ) )[0] ?? array();
			if ( 'exact' !== ( $source['comparison'] ?? '' ) || '' === (string) ( $source['pattern'] ?? '' ) || false !== strpos( (string) $source['pattern'], '?' ) ) continue;
			$to = (string) $row['url_to'];
			return array( 'from' => home_url( '/' . ltrim( (string) $source['pattern'], '/' ) ), 'to' => 0 === strpos( $to, '/' ) ? home_url( $to ) : $to, 'code' => (int) $row['header_code'] );
		}
		return null;
	}

	/** IDs de las reglas (activas o inactivas), salvo $exclude, que ya tienen este origen (misma firma que signature()). */
	public static function rules_with_source( array $source, $exclude = 0 ) {
		if ( ! isset( $source['pattern'], $source['comparison'] ) ) return array();
		$sig = self::signature( $source );
		$ids = array();
		foreach ( self::all_sources() as $id => $sources ) {
			if ( $id === (int) $exclude ) continue;
			foreach ( $sources as $other ) if ( isset( $other['pattern'], $other['comparison'] ) && self::signature( $other ) === $sig ) { $ids[] = $id; break; }
		}
		return $ids;
	}

	/**
	 * Reglas que tienen este origen, escrito como lo devuelve get-redirections (con o sin «/» y con o sin el dominio):
	 * id => posición del origen en la regla. Las regex se comparan tal cual; las rutas exactas, sin distinguir mayúsculas.
	 */
	public static function rules_by_source( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text ) return array();
		list( $path, $query ) = self::relative( $text, (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		$norm = '' !== $query ? $path . '?' . $query : $path;
		$out  = array();
		foreach ( self::all_sources() as $id => $sources ) {
			foreach ( $sources as $i => $source ) {
				$pattern = (string) ( $source['pattern'] ?? '' );
				$cmp     = (string) ( $source['comparison'] ?? 'exact' );
				$hit     = 'regex' === $cmp ? $pattern === $text : ( '' !== $norm && ( trim( $pattern, '/' ) === $norm || ( 'exact' === $cmp && strtolower( trim( $pattern, '/' ) ) === strtolower( $norm ) ) ) );
				if ( $hit ) { $out[ $id ] = $i; break; }
			}
		}
		return $out;
	}

	/** Reglas activas para el índice, sin la que se está cambiando. */
	private static function active_rows( $exclude = 0 ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results( 'SELECT id, sources, url_to, header_code, origin, starts, ends FROM ' . self::table() . " WHERE status = 'active' ORDER BY updated DESC, id DESC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return array_values( array_filter( $rows, function( $row ) use ( $exclude ) { return (int) $row['id'] !== (int) $exclude; } ) );
	}

	/**
	 * Lo que valida una regla que llega por una ability (create-redirection y update-redirection), además de save():
	 * código admitido; 410/451 sin destino y los demás con uno; ningún dominio puesto por una captura; ningún origen que
	 * ya tenga otra regla; y, si queda activa y redirige, ni bucles ni cadenas: su destino no puede cumplir su propio
	 * origen ni volver a redirigirse (A→B con B→C se rechaza y sugiere C). Las reglas que llegan a su origen (X→A con
	 * A→B) no se rechazan, porque el sitio las sirve en un salto: se avisa para apuntarlas al destino final.
	 *
	 * @param array  $sources      Orígenes ya limpios (sanitize_source).
	 * @param string $to           Destino ya limpio (sanitize_target).
	 * @param int    $exclude      La regla que se está cambiando (0 al crear).
	 * @param bool   $check_origin Si se comprueba que ninguna otra regla tenga esos orígenes.
	 * @param bool   $check_chain  Si se comprueban bucles y cadenas.
	 * @return array|WP_Error Los avisos, o el motivo del rechazo.
	 */
	public static function check_rule( array $sources, $to, $code, $status = 'active', $exclude = 0, $check_origin = true, $check_chain = true ) {
		$code  = (int) $code;
		$to    = (string) $to;
		$notes = array();
		// Las rutas se comparan sin la barra inicial: «^/blog» nunca coincide.
		foreach ( $sources as $source ) if ( 'regex' === ( $source['comparison'] ?? '' ) && preg_match( '#^\^?/#', (string) ( $source['pattern'] ?? '' ) ) ) $notes[] = array( 'code' => 'regex_slash', 'message' => 'La expresión ' . $source['pattern'] . ' empieza con «/», pero las rutas se comparan sin la barra inicial: nunca coincidirá. Quita la barra (por ejemplo ^blog/(.*)$).' );
		if ( ! in_array( $code, self::CODES, true ) ) return new WP_Error( 'digitalisimo_seo_redirect_code', 'Código no admitido: usa 301, 302, 307, 410 o 451.', array( 'status' => 400 ) );
		$gone = in_array( $code, array( 410, 451 ), true );
		if ( $gone && '' !== $to ) return new WP_Error( 'digitalisimo_seo_redirect_target', 'Con 410 o 451 la regla no lleva destino: envía target vacío o no lo envíes.', array( 'status' => 400 ) );
		if ( ! $gone && '' === $to ) return new WP_Error( 'digitalisimo_seo_redirect_target', 'Falta el destino: una ruta del sitio (/pagina/) o una URL http(s).', array( 'status' => 400 ) );
		if ( self::template_risky( $to ) ) return new WP_Error( 'digitalisimo_seo_redirect_domain', 'El destino deja que una captura ($1…) ponga el dominio. Escribe el dominio completo, por ejemplo https://$1.tusitio.com/ o https://tusitio.com/$1.', array( 'status' => 400 ) );
		if ( $check_origin ) {
			foreach ( $sources as $source ) {
				$taken = self::rules_with_source( $source, $exclude );
				if ( $taken ) return new WP_Error( 'digitalisimo_seo_redirect_exists', 'El origen ' . self::label( $source ) . ' ya lo tiene la regla #' . implode( ', #', $taken ) . '. Cambia esa regla o bórrala antes.', array( 'status' => 409, 'ids' => $taken, 'id' => (int) $taken[0] ) );
			}
		}
		if ( $gone || 'active' !== $status || ! $check_chain ) return $notes;
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$host      = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$path      = self::own_path( $to, $host, $home_path );
		if ( null === $path ) return $notes; // Otro dominio o un destino con capturas: no se puede seguir.
		$mine = function( $uri ) use ( $sources ) { foreach ( $sources as $source ) if ( self::compare( $source, (string) $uri ) ) return true; return false; };
		if ( '' !== $path && $mine( $path ) ) return new WP_Error( 'digitalisimo_seo_redirect_loop', 'El destino cumple el propio origen de la regla: se redirigiría a sí misma (bucle).', array( 'status' => 400 ) );
		$index = self::build_index( self::active_rows( $exclude ) );
		$alive = function( $p ) { return function_exists( 'url_to_postid' ) && (bool) url_to_postid( home_url( '/' . $p . '/' ) ); };
		if ( '' !== $path ) {
			list( , $query ) = self::relative( $to, $home_path );
			$next = self::find( $index, $path, $query );
			// Una regla de cambio de enlace sólo vale mientras la dirección vieja no exista (como en el front).
			if ( $next && 'slug' === ( $next['rule']['o'] ?? '' ) && $alive( $path ) ) $next = null;
			if ( $next ) {
				$rule = $next['rule'];
				if ( ! in_array( (int) $rule['c'], array( 301, 302, 307 ), true ) ) return new WP_Error( 'digitalisimo_seo_redirect_chain', 'El destino /' . $path . ' responde ' . (int) $rule['c'] . ' por la regla #' . (int) $rule['i'] . ': elige otro destino.', array( 'status' => 409, 'id' => (int) $rule['i'] ) );
				$then = self::destination( $next );
				if ( '' !== $then ) {
					$back = self::own_path( $then, $host, $home_path );
					if ( null !== $back && '' !== $back && $mine( $back ) ) return new WP_Error( 'digitalisimo_seo_redirect_loop', 'El destino /' . $path . ' vuelve a este origen por la regla #' . (int) $rule['i'] . ' (bucle).', array( 'status' => 409, 'id' => (int) $rule['i'] ) );
					$final = self::follow( $index, $then, $path, $host, $home_path, $alive );
					$final = '' !== $final ? $final : $then;
					return new WP_Error( 'digitalisimo_seo_redirect_chain', 'El destino /' . $path . ' ya redirige a ' . $final . ' (regla #' . (int) $rule['i'] . '): usa ' . $final . ' como destino para que sea un solo salto.', array( 'status' => 409, 'id' => (int) $rule['i'], 'suggested_target' => $final ) );
				}
			}
		}
		$in = array();
		foreach ( $index['rules'] as $rule ) {
			if ( ! in_array( (int) $rule['c'], array( 301, 302, 307 ), true ) ) continue;
			$p = self::own_path( $rule['u'], $host, $home_path );
			if ( null !== $p && '' !== $p && $mine( $p ) ) $in[] = (int) $rule['i'];
		}
		if ( $in ) $notes[] = array( 'code' => 'chain_in', 'ids' => $in, 'message' => 'La regla #' . implode( ', #', $in ) . ' lleva al origen de ésta: el sitio la sirve en un solo salto, pero conviene cambiar su destino a ' . $to . '.' );
		return $notes;
	}

	/** Cambia sólo las columnas dadas de una regla (update-redirection) y rehace el índice. false si no se pudo escribir. */
	public static function change( $id, array $fields ) {
		global $wpdb;
		$fields = array_intersect_key( $fields, array_flip( array_merge( self::EDITABLE, array( 'updated' ) ) ) );
		$fields['updated'] = $fields['updated'] ?? current_time( 'mysql', true );
		if ( false === $wpdb->update( self::table(), $fields, array( 'id' => (int) $id ) ) ) return false;
		self::refresh_index();
		self::review( array(), array( (int) $id ) ); // Revisada: ya no se lista como «por revisar».
		return true;
	}

	/** Borra una regla (delete-redirection) y rehace el índice. false si no se pudo borrar. */
	public static function remove( $id ) {
		global $wpdb;
		if ( ! $wpdb->delete( self::table(), array( 'id' => (int) $id ) ) ) return false;
		self::refresh_index();
		self::review( array(), array( (int) $id ) );
		return true;
	}

	/**
	 * Deja una regla exactamente como estaba (revert-redirection): con $insert la vuelve a poner entera, con sus visitas y
	 * sus fechas, y con su id salvo que $new_id (el suyo lo tiene ya otra regla); si no, restaura sus columnas editables y
	 * su fecha de cambio (las visitas de después se quedan). Devuelve el id de la regla, o 0 si no se pudo escribir.
	 */
	public static function put_back( array $row, $insert, $new_id = false ) {
		global $wpdb;
		if ( $insert ) {
			if ( $new_id ) unset( $row['id'] );
			if ( ! $wpdb->insert( self::table(), $row ) ) return 0;
			$id = $new_id ? (int) $wpdb->insert_id : (int) $row['id'];
		} else {
			if ( false === $wpdb->update( self::table(), array_intersect_key( $row, array_flip( array_merge( self::EDITABLE, array( 'updated' ) ) ) ), array( 'id' => (int) $row['id'] ) ) ) return 0;
			$id = (int) $row['id'];
		}
		self::refresh_index();
		return $id;
	}

	/** Origen o destino para un registro: sin usuario:contraseña de la URL ni el valor de los parámetros que parecen secretos. */
	public static function redact( $value ) {
		$value = (string) preg_replace( '#^(https?://)[^/?\#@]*@#i', '$1***@', (string) $value );
		return (string) preg_replace( '/([?&;])([^=&#;]*(?:token|key|secret|pass|pwd|auth|sig|session|nonce|code|hash)[^=&#;]*)=([^&#;]*)/i', '$1$2=***', $value );
	}

	/* ------------------------------------------------------------------ */
	/* Vigilante de enlaces permanentes.                                   */
	/* ------------------------------------------------------------------ */

	public static function remember_post( $post_id ) {
		$post = get_post( $post_id );
		if ( $post && 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ) self::$before[ 'p' . $post_id ] = get_permalink( $post );
	}

	public static function watch_post( $post_id, $after, $before ) {
		$old = self::$before[ 'p' . $post_id ] ?? '';
		unset( self::$before[ 'p' . $post_id ] );
		if ( ! $old || ! $after || 'publish' !== $after->post_status || 'publish' !== $before->post_status || wp_is_post_revision( $post_id ) ) return;
		$new = get_permalink( $after );
		if ( ! self::watch( $old, $new, false ) ) return;
		// Una página padre que cambia de slug o de padre cambia también la dirección de todas sus subpáginas.
		if ( is_post_type_hierarchical( $after->post_type ) ) self::watch_descendants( $post_id, $after->post_type, $old, $new );
		self::refresh_index();
	}

	/** 301 de cada subpágina publicada: su dirección anterior es la nueva con el prefijo del padre de antes. */
	private static function watch_descendants( $post_id, $post_type, $old, $new ) {
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		list( $from ) = self::relative( $old, $home_path );
		list( $to )   = self::relative( $new, $home_path );
		if ( '' === $from || '' === $to ) return;
		$children = get_pages( array( 'child_of' => (int) $post_id, 'post_type' => $post_type, 'post_status' => 'publish', 'hierarchical' => 0 ) );
		foreach ( array_slice( (array) $children, 0, self::MAX_DESCENDANTS ) as $child ) {
			$link = get_permalink( $child );
			list( $path ) = self::relative( $link, $home_path );
			if ( 0 !== strpos( $path, $to . '/' ) ) continue;
			self::watch( home_url( '/' . $from . substr( $path, strlen( $to ) ) . '/' ), $link, false );
		}
	}

	public static function remember_term( $term_id, $taxonomy ) {
		$link = get_term_link( (int) $term_id, $taxonomy );
		if ( ! is_wp_error( $link ) ) self::$before[ 't' . $term_id ] = $link;
	}

	public static function watch_term( $term_id, $tt_id, $taxonomy ) {
		$old = self::$before[ 't' . $term_id ] ?? '';
		unset( self::$before[ 't' . $term_id ] );
		$new = get_term_link( (int) $term_id, $taxonomy );
		if ( $old && ! is_wp_error( $new ) && self::watch( $old, $new, false ) ) self::refresh_index();
	}

	/**
	 * Un cambio de enlace crea una 301 del anterior al nuevo, salvo que ya haya una regla para ese origen. Sin cadenas
	 * ni bucles: la regla que redirigía la dirección nueva se desactiva (vuelve a estar viva) y las que llevaban a la
	 * anterior pasan a llevar a la nueva (A→B y luego B→C deja A→C y B→C). Devuelve si cambió alguna regla.
	 */
	private static function watch( $old, $new, $refresh = true ) {
		if ( ! self::o( 'seo_redirect_enabled', 1 ) || ! self::o( 'seo_redirect_slug_watch', 1 ) ) return false;
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		list( $from ) = self::relative( $old, $home_path );
		list( $to )   = self::relative( $new, $home_path );
		if ( '' === $from || $from === $to ) return false;
		self::maybe_install();
		global $wpdb;
		$slash = '' !== $to && '/' === substr( (string) $new, -1 ) ? '/' : '';
		// La ruta nueva vuelve a estar viva: una regla que la redirigía crearía un bucle con la nueva.
		foreach ( self::exact_rules( $to ) as $stale ) self::set_status( (int) $stale, 'inactive', false );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, sources, url_to, origin FROM ' . self::table() . " WHERE status = 'active' AND url_to LIKE %s", '%' . $wpdb->esc_like( $from ) . '%' ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$plan = self::retarget( $rows, $from, $to, '/' . $to . $slash, (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ), $home_path );
		foreach ( $plan['update'] as $id => $url ) $wpdb->update( self::table(), array( 'url_to' => $url, 'updated' => current_time( 'mysql', true ) ), array( 'id' => (int) $id ) );
		foreach ( $plan['deactivate'] as $id ) self::set_status( (int) $id, 'inactive', false );
		if ( $plan['notice'] ) self::review( $plan['notice'] );
		if ( ! self::exact_rules( $from ) ) self::save( array( 'sources' => array( array( 'pattern' => $from, 'comparison' => 'exact' ) ), 'url_to' => '/' . $to . $slash, 'header_code' => 301, 'origin' => 'slug' ), 0, false );
		if ( $refresh ) self::refresh_index();
		return true;
	}

	/** Reglas que no son del vigilante y llevan a una dirección que cambió: se listan en Redirecciones para revisarlas. */
	const REVIEW = 'digitalisimo_seo_redirect_review';
	private static function review( array $add, array $remove = array() ) {
		$ids = get_option( self::REVIEW, array() );
		$ids = array_values( array_diff( array_unique( array_merge( is_array( $ids ) ? array_map( 'intval', $ids ) : array(), array_map( 'intval', $add ) ) ), array_map( 'intval', $remove ) ) );
		update_option( self::REVIEW, array_slice( $ids, -200 ), false );
	}

	/** IDs de las reglas activas con este origen exacto. Lee la tabla: el índice puede no estar reconstruido aún. */
	private static function exact_rules( $path ) {
		global $wpdb;
		$ids  = array();
		$like = '%' . $wpdb->esc_like( '"pattern":' . wp_json_encode( (string) $path, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '%';
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, sources FROM ' . self::table() . " WHERE status = 'active' AND sources LIKE %s", $like ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( (array) json_decode( (string) $row['sources'], true ) as $source ) if ( is_array( $source ) && 'exact' === ( $source['comparison'] ?? '' ) && strtolower( trim( (string) $source['pattern'], '/' ) ) === strtolower( (string) $path ) ) $ids[] = (int) $row['id'];
		}
		return array_values( array_unique( $ids ) );
	}

	private static function set_status( $id, $status, $refresh = true ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'status' => $status, 'updated' => current_time( 'mysql', true ) ), array( 'id' => (int) $id ) );
		if ( $refresh ) self::refresh_index();
	}

	/* ------------------------------------------------------------------ */
	/* Administración.                                                      */
	/* ------------------------------------------------------------------ */

	private static function page_url( $args = array() ) { return add_query_arg( $args, admin_url( 'admin.php?page=digitalisimo-seo-redirections' ) ); }

	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'digitalisimo_seo_redirect_save' ) ) wp_die( 'No autorizado.' );
		$id         = absint( $_POST['redirect_id'] ?? 0 );
		$comparison = sanitize_key( wp_unslash( $_POST['comparison'] ?? 'exact' ) );
		$ignore     = empty( $_POST['ignore_case'] ) ? '' : 'case';
		$sources    = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) wp_unslash( $_POST['sources'] ?? '' ) ) as $line ) if ( '' !== trim( $line ) ) $sources[] = array( 'pattern' => trim( $line ), 'comparison' => $comparison, 'ignore' => $ignore );
		// Las fechas del formulario están en la zona horaria del sitio; la tabla guarda GMT.
		$when = array();
		foreach ( array( 'starts', 'ends' ) as $key ) { $local = self::sanitize_datetime( wp_unslash( $_POST[ $key ] ?? '' ) ); $when[ $key ] = $local ? get_gmt_from_date( $local ) : ''; }
		$result = self::save( array( 'sources' => $sources, 'url_to' => wp_unslash( $_POST['url_to'] ?? '' ), 'header_code' => absint( $_POST['header_code'] ?? 301 ), 'status' => sanitize_key( wp_unslash( $_POST['status'] ?? 'active' ) ), 'category' => wp_unslash( $_POST['category'] ?? '' ), 'starts' => $when['starts'], 'ends' => $when['ends'] ), $id );
		if ( is_wp_error( $result ) ) { wp_safe_redirect( self::page_url( array( 'redirect_error' => $result->get_error_code(), 'edit' => $id ?: 'new' ) ) ); exit; }
		if ( $id ) self::review( array(), array( $id ) );
		wp_safe_redirect( self::page_url( array( 'redirect_saved' => 1 ) ) );
		exit;
	}

	public static function handle_action() {
		$id   = absint( $_GET['id'] ?? 0 );
		$task = sanitize_key( $_GET['task'] ?? '' );
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'digitalisimo_seo_redirect_' . $task . '_' . $id ) ) wp_die( 'No autorizado.' );
		global $wpdb;
		if ( 'delete' === $task ) { $wpdb->delete( self::table(), array( 'id' => $id ) ); self::refresh_index(); self::review( array(), array( $id ) ); }
		elseif ( in_array( $task, array( 'activate', 'deactivate' ), true ) ) self::set_status( $id, 'activate' === $task ? 'active' : 'inactive' );
		wp_safe_redirect( self::page_url( array( 'redirect_done' => $task ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Reglas para .htaccess (fase 2 de docs/fusion/seo-lo-mejor.md).      */
	/* ------------------------------------------------------------------ */

	/*
	 * PENDIENTE (revisión 2 de la fase 2): sin pantalla, botón ni texto en esta versión. Se retoma cuando se pueda probar
	 * en un OpenLiteSpeed real de staging; los hallazgos que faltan (segunda pasada tras index.php, archivos reales, red,
	 * reglas que tapan a otras que se quedan en WordPress, escape «\%») están en docs/fusion/seo-lo-mejor.md. Nada llama a
	 * estas funciones fuera de tests/pendientes/seo-redirect-export.php.
	 */

	/**
	 * Por qué una regla activa no pasa al .htaccess (sigue sirviéndola WordPress). Revisión 1 de la fase 2: sólo pasan las
	 * que el servidor lleva al mismo destino que WordPress, sin capturas ni bucles y fuera del escritorio.
	 */
	public static function server_skip_labels() {
		return array(
			'scheduled' => 'Programadas (con fecha de inicio o de fin): el servidor no sabe de fechas.',
			'query'     => 'Con parámetros en el origen («?…»): el servidor no los compara igual.',
			'code'      => 'Respuestas 307, 410 y 451: el .htaccess sólo lleva 301 y 302, que todos estos servidores entienden igual.',
			'captures'  => 'Usan «$» en el destino ($1, $2…): sólo WordPress arma ese destino con seguridad.',
			'regex'     => 'Expresiones regulares que no se pueden pasar con certeza (miran los parámetros o llevan comillas, «\\\\», espacios o verbos de PCRE).',
			'loop'      => 'Llevan a una dirección que otra regla (o ella misma) vuelve a redirigir: WordPress lo resuelve en un salto o corta el bucle; el servidor no.',
			'slug'      => 'Creadas al cambiar un enlace: WordPress sólo las aplica mientras la dirección vieja no exista; el servidor las aplicaría siempre.',
			'chars'     => 'Orígenes o destinos con espacios, comillas, «\\» u otros caracteres que el .htaccess no admite.',
		);
	}

	/**
	 * Una regla como línea de .htaccess (patrón relativo a la carpeta del sitio, destino y banderas), o el motivo por el que
	 * se queda en WordPress (pura). El destino es siempre fijo: ninguna parte de la petición llega a la cabecera Location.
	 *
	 * Las rutas propias no llevan barras en los extremos y el .htaccess ve la petición tal cual: una ruta exacta o «termina
	 * en» admite la barra final («/?$»); una regex sólo se aplica a peticiones sin barra final (con ella, la atiende
	 * WordPress), así el servidor nunca redirige algo que WordPress no redirigiría o llevaría a otro sitio.
	 *
	 * @return array{pattern?:string,to?:string,flags?:string[],regex?:bool,skip?:string}
	 */
	public static function server_line( array $source, array $rule, $home_path = '/', $home_host = '' ) {
		$code    = (int) ( $rule['header_code'] ?? 301 );
		$to      = (string) ( $rule['url_to'] ?? '' );
		$pattern = (string) ( $source['pattern'] ?? '' );
		$cmp     = (string) ( $source['comparison'] ?? 'exact' );
		if ( 'slug' === ( $rule['origin'] ?? '' ) ) return array( 'skip' => 'slug' );
		if ( 'regex' !== $cmp && false !== strpos( trim( $pattern, '/' ), '?' ) ) return array( 'skip' => 'query' );
		if ( ! in_array( $code, array( 301, 302 ), true ) ) return array( 'skip' => 'code' );
		if ( '' === $to || preg_match( '/[\s"\'\\\\\x00-\x1F\x7F]/', $to ) ) return array( 'skip' => 'chars' );
		if ( false !== strpos( $to, '$' ) ) return array( 'skip' => 'captures' );
		if ( 'regex' === $cmp ) {
			if ( preg_match( '/[\s"\'\x00-\x1F\x7F]/', $pattern ) || false !== strpos( $pattern, '\\\\' ) || false !== strpos( $pattern, '\\?' ) || false !== strpos( $pattern, '\\Q' ) || 0 === strpos( $pattern, '(*' ) || in_array( substr( $pattern, 0, 1 ), array( '!', '' ), true ) ) return array( 'skip' => 'regex' );
			$out = $pattern;
		} else {
			$literal = trim( $pattern, '/' );
			if ( '' === $literal || preg_match( '/[\s"\'\\\\\x00-\x1F\x7F]/', $literal ) ) return array( 'skip' => 'chars' );
			$q   = preg_quote( $literal, '#' );
			$map = array( 'exact' => '^' . $q . '/?$', 'start' => '^' . $q, 'end' => $q . '/?$', 'contains' => $q );
			if ( ! isset( $map[ $cmp ] ) ) return array( 'skip' => 'chars' );
			$out = $map[ $cmp ];
		}
		if ( false === @preg_match( self::regex( $out ), '' ) ) return array( 'skip' => 'regex' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		// Un destino del sitio es relativo a la portada: el servidor necesita la ruta completa.
		$base = trim( (string) $home_path, '/' );
		if ( '/' === substr( $to, 0, 1 ) && '' !== $base ) $to = '/' . $base . $to;
		$flags = array( 'R=' . $code, 'L', 'NE' );
		if ( 'case' === ( $source['ignore'] ?? '' ) ) $flags[] = 'NC';
		return array( 'pattern' => $out, 'to' => $to, 'flags' => $flags, 'regex' => 'regex' === $cmp );
	}

	/**
	 * Reglas activas como texto para el .htaccess de la carpeta del sitio (pura). Sólo usa RewriteEngine, RewriteCond y
	 * RewriteRule con R=301/302, L, NE y NC, que entienden Apache, LiteSpeed y OpenLiteSpeed. Mismo orden que `find()`:
	 * primero los orígenes exactos y después los patrones, en el orden del índice. Cada regla lleva antes sus condiciones:
	 * nunca toca el escritorio, el acceso, la REST, XML-RPC ni la ruta privada (lo que WordPress tampoco redirige). Una regla
	 * cuyo destino vuelve a cumplir alguna regla exportada (cadena o bucle) se queda en WordPress. Nunca escribe archivos.
	 *
	 * @param array $rows  Filas de la tabla (id, sources, url_to, header_code, origin, status, starts, ends).
	 * @param array $guard `rest` (prefijo de la REST) y `private` (ruta privada de acceso, o vacío).
	 * @return array{text:string,count:int,skipped:array<int,array{id:int,reason:string}>}
	 */
	public static function server_rules( array $rows, $home_path = '/', $home_host = '', array $guard = array() ) {
		$candidates = array();
		$skipped    = array();
		$seen       = array();
		$skip       = function( $id, $reason ) use ( &$skipped, &$seen ) { if ( ! isset( $seen[ $id . ':' . $reason ] ) ) $skipped[] = array( 'id' => $id, 'reason' => $reason ); $seen[ $id . ':' . $reason ] = true; };
		foreach ( array( true, false ) as $exact ) {
			foreach ( $rows as $row ) {
				if ( 'active' !== ( $row['status'] ?? 'active' ) ) continue;
				$id      = (int) ( $row['id'] ?? 0 );
				$sources = is_array( $row['sources'] ?? null ) ? $row['sources'] : (array) json_decode( (string) ( $row['sources'] ?? '' ), true );
				if ( ! empty( $row['starts'] ) || ! empty( $row['ends'] ) ) { if ( $exact ) $skip( $id, 'scheduled' ); continue; }
				foreach ( $sources as $source ) {
					if ( ! is_array( $source ) || ( 'exact' === ( $source['comparison'] ?? '' ) ) !== $exact ) continue;
					$line = self::server_line( $source, $row, $home_path, $home_host );
					if ( isset( $line['skip'] ) ) { $skip( $id, $line['skip'] ); continue; }
					$candidates[] = $line + array( 'id' => $id, 'dest' => (string) ( $row['url_to'] ?? '' ) );
				}
			}
		}
		// Cadenas y bucles: el destino de este sitio no puede cumplir ninguna regla activa (tampoco las que se quedan en
		// WordPress: WordPress seguiría la cadena hasta el final y el servidor se quedaría en el primer salto) ni, con la barra
		// final que ve el servidor, ninguna regla exportada.
		$index = self::build_index( array_values( array_filter( $rows, function( $row ) { return 'active' === ( $row['status'] ?? 'active' ) && is_string( $row['sources'] ?? null ); } ) ) );
		$lines = array();
		foreach ( $candidates as $line ) {
			$host = (string) parse_url( $line['dest'], PHP_URL_HOST );
			if ( '' === $host || strtolower( $host ) === strtolower( (string) $home_host ) ) {
				list( $path, $query ) = self::relative( $line['dest'], $home_path );
				if ( '' !== $path && self::find( $index, $path, $query ) ) { $skip( $line['id'], 'loop' ); continue; }
				foreach ( $candidates as $other ) {
					$regex = self::regex( $other['pattern'], in_array( 'NC', $other['flags'], true ) );
					if ( 1 === @preg_match( $regex, $path ) || 1 === @preg_match( $regex, $path . '/' ) ) { $skip( $line['id'], 'loop' ); continue 2; } // phpcs:ignore WordPress.PHP.NoSilencedErrors
				}
			}
			$lines[] = $line;
		}
		$base    = trim( (string) $home_path, '/' );
		$prefix  = '' === $base ? '' : preg_quote( $base, '#' ) . '/';
		$private = trim( (string) ( $guard['private'] ?? '' ), '/' );
		$own     = array( preg_quote( trim( (string) ( $guard['rest'] ?? 'wp-json' ), '/' ) ?: 'wp-json', '#' ), 'xmlrpc\.php' );
		if ( '' !== $private && preg_match( '#^[A-Za-z0-9._/-]+$#', $private ) ) $own[] = preg_quote( $private, '#' );
		$conds = array( 'RewriteCond %{REQUEST_URI} !(^|/)(wp-admin|wp-login\.php)(/|$)', 'RewriteCond %{REQUEST_URI} !^/' . $prefix . '(' . implode( '|', $own ) . ')(/|$)' );
		$text  = array( '# Redirecciones exportadas el ' . gmdate( 'Y-m-d' ) . ' (' . count( $lines ) . ' reglas).', '# Pégalas en el .htaccess de la carpeta del sitio, antes del bloque de WordPress.' );
		if ( $lines ) $text[] = 'RewriteEngine On';
		foreach ( $lines as $line ) {
			foreach ( $conds as $cond ) $text[] = $cond;
			// Una regex compara la ruta sin barras: con la barra final de la petición, la atiende WordPress.
			if ( $line['regex'] ) $text[] = 'RewriteCond %{REQUEST_URI} !/$';
			// «%N» en la sustitución es una referencia de RewriteCond: un «%» del destino (p. ej. %C3%B1) se escapa; NE evita
			// que el servidor lo vuelva a codificar.
			$text[] = 'RewriteRule ' . $line['pattern'] . ' ' . str_replace( '%', '\\%', $line['to'] ) . ' [' . implode( ',', $line['flags'] ) . ']';
		}
		return array( 'text' => implode( "\n", $text ) . "\n", 'count' => count( $lines ), 'skipped' => $skipped );
	}

	/* ------------------------------------------------------------------ */
	/* CSV.                                                                 */
	/* ------------------------------------------------------------------ */

	/** Filas CSV de una regla: una por origen, todas con su ID para volver a unirlas al importar. */
	public static function csv_rows( array $rule ) {
		$rows = array();
		foreach ( (array) $rule['sources'] as $source ) {
			$cells = array( $rule['id'], 'regex' === $source['comparison'] ? $source['pattern'] : '/' . $source['pattern'], $source['comparison'], $rule['url_to'], $rule['header_code'], $rule['category'] ?? '', $rule['status'], $source['ignore'], (string) ( $rule['starts'] ?? '' ), (string) ( $rule['ends'] ?? '' ) );
			$rows[] = array_map( array( 'Digitalisimo_Integrations_SEO_Bulk', 'csv_cell' ), $cells );
		}
		return $rows;
	}

	/**
	 * Reglas a partir de las filas de un CSV (cabecera => celda). Las filas seguidas con el mismo id
	 * no vacío son orígenes de una misma regla. Una fila sin origen se descarta.
	 *
	 * @return array<int,array> Datos para save().
	 */
	public static function csv_rules( array $rows ) {
		$rules = array();
		$last  = null;
		$v     = function( $row, $key ) { return trim( Digitalisimo_Integrations_SEO_Bulk::csv_value( (string) ( $row[ $key ] ?? '' ) ) ); };
		foreach ( $rows as $row ) {
			$pattern = $v( $row, 'source' );
			if ( '' === $pattern ) { $last = null; continue; }
			$matching = strtolower( $v( $row, 'matching' ) ) ?: 'exact';
			$source   = array( 'pattern' => $pattern, 'comparison' => $matching, 'ignore' => 'case' === strtolower( $v( $row, 'ignore' ) ) ? 'case' : '' );
			$id       = $v( $row, 'id' );
			if ( null !== $last && '' !== $id && $id === $rules[ $last ]['_id'] ) { $rules[ $last ]['sources'][] = $source; continue; }
			$category = $v( $row, 'category' );
			$rules[]  = array(
				'_id'         => $id,
				'sources'     => array( $source ),
				'url_to'      => $v( $row, 'destination' ),
				'header_code' => (int) ( $v( $row, 'type' ) ?: 301 ),
				'status'      => 'inactive' === strtolower( $v( $row, 'status' ) ) ? 'inactive' : 'active',
				// Rank Math separa varias categorías con comas: aquí cada regla tiene una.
				'category'    => trim( explode( ',', $category )[0] ),
				'starts'      => $v( $row, 'starts' ),
				'ends'        => $v( $row, 'ends' ),
				'origin'      => 'csv',
			);
			$last = count( $rules ) - 1;
		}
		return array_map( function( $rule ) { unset( $rule['_id'] ); return $rule; }, $rules );
	}

	public static function write_csv( $out ) {
		global $wpdb;
		fwrite( $out, "\xEF\xBB\xBF" ); // BOM: las hojas de cálculo leen bien las tildes.
		fputcsv( $out, self::CSV_COLUMNS );
		for ( $after = 0; ; ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE id > %d AND status IN ('active','inactive') ORDER BY id ASC LIMIT 500", $after ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $rows ) break;
			foreach ( $rows as $row ) {
				$after = (int) $row['id'];
				$row['sources'] = json_decode( (string) $row['sources'], true ) ?: array();
				foreach ( self::csv_rows( $row ) as $cells ) fputcsv( $out, $cells );
			}
		}
	}

	public static function handle_export() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'digitalisimo_seo_redirect_export' ) ) wp_die( 'No autorizado.' );
		self::maybe_install();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="redirecciones-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		self::write_csv( $out );
		fclose( $out );
		exit;
	}

	/**
	 * Importa reglas de un CSV ya abierto. Nunca duplica una regla: la que sólo trae orígenes que ya
	 * existen (activos o no, con la misma comparación) se omite.
	 *
	 * @return array{added:int,skipped:int,invalid:int}
	 */
	public static function import_csv( $handle ) {
		global $wpdb;
		self::maybe_install();
		$header = fgetcsv( $handle );
		$header = is_array( $header ) ? array_map( function( $h ) { return strtolower( trim( preg_replace( '/^\xEF\xBB\xBF/', '', (string) $h ) ) ); }, $header ) : array();
		$result = array( 'added' => 0, 'skipped' => 0, 'invalid' => 0 );
		if ( ! in_array( 'source', $header, true ) ) { $result['invalid'] = 1; return $result; }
		$rows = array();
		while ( count( $rows ) < self::CSV_MAX_ROWS && false !== ( $cells = fgetcsv( $handle ) ) ) {
			if ( array( null ) === $cells ) continue;
			$rows[] = array_combine( $header, array_slice( array_pad( $cells, count( $header ), '' ), 0, count( $header ) ) );
		}
		$known = array();
		foreach ( (array) $wpdb->get_col( 'SELECT sources FROM ' . self::table() . " WHERE status IN ('active','inactive')" ) as $json ) foreach ( (array) json_decode( (string) $json, true ) as $source ) if ( is_array( $source ) && isset( $source['pattern'], $source['comparison'] ) ) $known[ self::signature( $source ) ] = true; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		foreach ( self::csv_rules( $rows ) as $rule ) {
			$keys = array();
			foreach ( $rule['sources'] as $source ) { $clean = self::sanitize_source( $source, $home_path ); if ( $clean ) $keys[] = self::signature( $clean ); }
			if ( $keys && count( $keys ) === count( $rule['sources'] ) && ! array_diff( $keys, array_keys( $known ) ) ) { $result['skipped']++; continue; }
			$saved = self::save( $rule, 0, false );
			if ( is_wp_error( $saved ) ) { $result['invalid']++; continue; }
			$result['added']++;
			foreach ( $keys as $key ) $known[ $key ] = true;
		}
		self::refresh_index();
		return $result;
	}

	/** Identidad de un origen para no duplicarlo: las rutas sin distinguir mayúsculas, las regex tal cual. */
	public static function signature( array $source ) {
		$pattern = (string) $source['pattern'];
		return $source['comparison'] . ':' . ( 'regex' === $source['comparison'] ? $pattern : strtolower( trim( $pattern, '/' ) ) );
	}

	public static function handle_import() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'digitalisimo_seo_redirect_import' ) ) wp_die( 'No autorizado.' );
		$file = $_FILES['digitalisimo_redirect_csv'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! $file || UPLOAD_ERR_OK !== ( $file['error'] ?? 1 ) || (int) $file['size'] > 2 * MB_IN_BYTES || ! preg_match( '/\.csv$/i', (string) $file['name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) { wp_safe_redirect( self::page_url( array( 'redirect_csv' => 'invalid' ) ) ); exit; }
		$handle = fopen( $file['tmp_name'], 'r' );
		$result = $handle ? self::import_csv( $handle ) : array( 'added' => 0, 'skipped' => 0, 'invalid' => 1 );
		if ( $handle ) fclose( $handle );
		wp_safe_redirect( self::page_url( array( 'redirect_csv' => 'done', 'added' => $result['added'], 'skipped' => $result['skipped'], 'invalid' => $result['invalid'] ) ) );
		exit;
	}

	private static function action_url( $id, $task ) {
		return wp_nonce_url( add_query_arg( array( 'action' => 'digitalisimo_seo_redirect_action', 'id' => $id, 'task' => $task ), admin_url( 'admin-post.php' ) ), 'digitalisimo_seo_redirect_' . $task . '_' . $id );
	}

	/** Categorías en uso, para sugerirlas y filtrar. */
	public static function categories() {
		global $wpdb;
		return array_values( array_filter( array_map( 'strval', (array) $wpdb->get_col( 'SELECT DISTINCT category FROM ' . self::table() . " WHERE category <> '' AND status IN ('active','inactive') ORDER BY category ASC LIMIT 200" ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	private static function describe_sources( array $sources ) {
		$labels = self::comparisons();
		return implode( '<br>', array_map( function( $s ) use ( $labels ) { return '<code>' . esc_html( 'regex' === $s['comparison'] ? $s['pattern'] : '/' . $s['pattern'] ) . '</code> <span class="description">' . esc_html( $labels[ $s['comparison'] ] ?? '' ) . ( 'case' === $s['ignore'] ? ' · sin distinguir mayúsculas' : '' ) . '</span>'; }, $sources ) );
	}

	/** Gestor bajo los ajustes de la pestaña Redirecciones (fuera de su formulario). */
	public static function render_manager() {
		if ( ! current_user_can( 'manage_options' ) ) return;
		self::maybe_install();
		global $wpdb;
		$errors = array( 'source' => 'El origen está vacío o no es válido (revisa la expresión regular).', 'code' => 'Código de respuesta no admitido.', 'target' => 'El destino debe ser una ruta del sitio o una URL http(s).', 'loop' => 'El destino es el mismo que el origen.', 'window' => 'La fecha de fin debe ser posterior a la de inicio.' );
		$error  = sanitize_key( $_GET['redirect_error'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $errors[ $error ] ) ) echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $errors[ $error ] ) . '</p></div>';
		$csv = sanitize_key( $_GET['redirect_csv'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'invalid' === $csv ) echo '<div class="notice notice-error is-dismissible"><p>El archivo debe ser un CSV de hasta 2 MB.</p></div>';
		if ( 'done' === $csv ) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( 'CSV importado: %1$d añadidas, %2$d ya existían, %3$d no válidas.', absint( $_GET['added'] ?? 0 ), absint( $_GET['skipped'] ?? 0 ), absint( $_GET['invalid'] ?? 0 ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
		$review = get_option( self::REVIEW, array() );
		if ( is_array( $review ) && $review ) {
			$links = array();
			foreach ( array_slice( $review, 0, 20 ) as $rid ) $links[] = '<a href="' . esc_url( self::page_url( array( 'edit' => (int) $rid ) ) ) . '">#' . (int) $rid . '</a>';
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( '%d reglas escritas a mano, de CSV o importadas llevan a una dirección que después cambió de enlace. Ya se sirven directo a la nueva, sin cadena, pero conviene actualizar su destino:', count( $review ) ) ) . ' ' . implode( ' ', $links ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		$restored = (int) get_option( self::RESTORED, 0 );
		if ( $restored > time() - 30 * DAY_IN_SECONDS ) echo '<div class="notice notice-info inline"><p>' . esc_html( sprintf( '«Redirigir al cambiar un enlace» se volvió a encender el %s: la importación de Rank Math lo había apagado porque Rank Math trae ese ajuste apagado de fábrica, y sin él una página renombrada responde 404. Puedes apagarlo arriba si de verdad no lo quieres.', get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $restored ), 'Y-m-d' ) ) ) . '</p></div>';
		if ( isset( $_GET['redirect_saved'] ) ) echo '<div class="notice notice-success is-dismissible"><p>Redirección guardada.</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
		$edit = sanitize_key( $_GET['edit'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		$rule = ctype_digit( $edit ) ? self::get( (int) $edit ) : null;
		$prefill = sanitize_text_field( wp_unslash( $_GET['source'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$prefill_to = self::sanitize_target( sanitize_text_field( wp_unslash( $_GET['target'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		echo '<h2>' . ( $rule ? 'Editar redirección' : 'Nueva redirección' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="digitalisimo-redirect-form"><input type="hidden" name="action" value="digitalisimo_seo_redirect_save"><input type="hidden" name="redirect_id" value="' . esc_attr( $rule['id'] ?? 0 ) . '">';
		wp_nonce_field( 'digitalisimo_seo_redirect_save' );
		$first   = $rule['sources'][0] ?? array( 'comparison' => 'exact', 'ignore' => '' );
		$sources = $rule ? implode( "\n", array_map( function( $s ) { return 'regex' === $s['comparison'] ? $s['pattern'] : '/' . $s['pattern']; }, $rule['sources'] ) ) : ( $prefill ? '/' . ltrim( $prefill, '/' ) : '' );
		echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="digitalisimo_redirect_sources">Origen</label></th><td><textarea class="large-text" rows="3" id="digitalisimo_redirect_sources" name="sources" required placeholder="/pagina-anterior/">' . esc_textarea( $sources ) . '</textarea><p class="description">Una ruta por línea, relativa a este sitio. Puedes pegar la URL completa: el dominio se descarta.</p></td></tr>';
		echo '<tr><th scope="row"><label for="digitalisimo_redirect_comparison">Coincidencia</label></th><td><select id="digitalisimo_redirect_comparison" name="comparison">';
		foreach ( self::comparisons() as $value => $label ) echo '<option value="' . esc_attr( $value ) . '" ' . selected( $first['comparison'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		echo '</select> <label><input type="checkbox" name="ignore_case" value="1" ' . checked( 'case', $first['ignore'], false ) . '> Sin distinguir mayúsculas</label><p class="description">Con expresión regular, ancla el patrón con ^ y $ y usa $1, $2… en el destino para reutilizar lo capturado.</p></td></tr>';
		echo '<tr><th scope="row"><label for="digitalisimo_redirect_to">Destino</label></th><td><input class="regular-text" id="digitalisimo_redirect_to" name="url_to" value="' . esc_attr( $rule['url_to'] ?? $prefill_to ) . '" placeholder="/pagina-nueva/"><p class="description">Ruta de este sitio o URL completa. Vacío sólo con 410 o 451.</p></td></tr>';
		echo '<tr><th scope="row"><label for="digitalisimo_redirect_code">Respuesta</label></th><td><select id="digitalisimo_redirect_code" name="header_code">';
		foreach ( self::code_labels() as $value => $label ) echo '<option value="' . esc_attr( $value ) . '" ' . selected( (int) ( $rule['header_code'] ?? self::o( 'seo_redirect_default_code', 301 ) ), $value, false ) . '>' . esc_html( $label ) . '</option>';
		echo '</select> <select name="status" aria-label="Estado"><option value="active" ' . selected( $rule['status'] ?? 'active', 'active', false ) . '>Activa</option><option value="inactive" ' . selected( $rule['status'] ?? 'active', 'inactive', false ) . '>Inactiva</option></select></td></tr>';
		$categories = self::categories();
		echo '<tr><th scope="row"><label for="digitalisimo_redirect_category">Categoría</label></th><td><input class="regular-text" id="digitalisimo_redirect_category" name="category" maxlength="100" list="digitalisimo_redirect_categories" value="' . esc_attr( $rule['category'] ?? '' ) . '"><datalist id="digitalisimo_redirect_categories">';
		foreach ( $categories as $category ) echo '<option value="' . esc_attr( $category ) . '">';
		echo '</datalist><p class="description">Opcional, para ordenar y filtrar las reglas.</p></td></tr>';
		$local = function( $gmt ) { return $gmt ? get_date_from_gmt( $gmt, 'Y-m-d\\TH:i' ) : ''; };
		echo '<tr><th scope="row">Programación</th><td><label>Desde <input type="datetime-local" name="starts" value="' . esc_attr( $local( $rule['starts'] ?? '' ) ) . '"></label> <label>Hasta <input type="datetime-local" name="ends" value="' . esc_attr( $local( $rule['ends'] ?? '' ) ) . '"></label><p class="description">Opcional, en la hora del sitio. Fuera de ese periodo la regla no se aplica aunque esté activa.</p></td></tr></table>';
		submit_button( $rule ? 'Guardar redirección' : 'Añadir redirección', 'primary', 'submit', false );
		if ( $rule ) echo ' <a class="button" href="' . esc_url( self::page_url() ) . '">Cancelar</a>';
		echo '</form>';

		$search = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$paged  = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$where  = "status IN ('active','inactive')";
		$args   = array();
		if ( '' !== $search ) { $like = '%' . $wpdb->esc_like( $search ) . '%'; $where .= ' AND ( sources LIKE %s OR url_to LIKE %s )'; $args = array( $like, $like ); }
		$filter = self::sanitize_category( wp_unslash( $_GET['category'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' !== $filter ) { $where .= ' AND category = %s'; $args[] = $filter; }
		$count_sql = 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE ' . $where;
		$total = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $count_sql, $args ) ) : $wpdb->get_var( $count_sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$list_sql = 'SELECT * FROM ' . self::table() . ' WHERE ' . $where . ' ORDER BY updated DESC, id DESC LIMIT %d OFFSET %d';
		$rows = $wpdb->get_results( $wpdb->prepare( $list_sql, array_merge( $args, array( self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		echo '<h2>Redirecciones del sitio <span class="count">(' . esc_html( number_format_i18n( $total ) ) . ')</span></h2>';
		echo '<form method="get" class="search-box"><input type="hidden" name="page" value="digitalisimo-seo-redirections"><input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="Buscar origen o destino"> ';
		if ( $categories ) { echo '<select name="category" aria-label="Categoría"><option value="">Todas las categorías</option>'; foreach ( $categories as $category ) echo '<option value="' . esc_attr( $category ) . '" ' . selected( $filter, $category, false ) . '>' . esc_html( $category ) . '</option>'; echo '</select> '; }
		echo '<button class="button">Buscar</button></form>';
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=digitalisimo_seo_redirect_export' ), 'digitalisimo_seo_redirect_export' ) ) . '">Exportar CSV</a></p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="digitalisimo_seo_redirect_import">';
		wp_nonce_field( 'digitalisimo_seo_redirect_import' );
		echo '<label>Importar CSV <input type="file" name="digitalisimo_redirect_csv" accept=".csv,text/csv" required></label> <button class="button">Importar</button><p class="description">Columnas: id, source, matching, destination, type, category, status, ignore, starts, ends (fechas en GMT). Acepta el CSV exportado por Rank Math. Un origen exacto que ya existe no se duplica.</p></form>';
		if ( ! $rows ) { echo '<p class="description">' . ( '' !== $search ? 'Ninguna redirección coincide con la búsqueda.' : 'Aún no hay redirecciones en este sitio.' ) . '</p>'; return; }
		$origins = array( 'manual' => 'Manual', 'slug' => 'Cambio de enlace', 'rankmath' => 'Importada', 'yoast' => 'Importada', 'seopress' => 'Importada', '404' => 'Desde 404', 'csv' => 'Desde CSV', 'ability' => 'Agente de IA' );
		echo '<table class="widefat striped"><thead><tr><th>Origen</th><th>Destino</th><th>Respuesta</th><th>Estado</th><th>Visitas</th><th>Último acceso</th><th>Acciones</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$sources = json_decode( (string) $row['sources'], true ) ?: array();
			$active  = 'active' === $row['status'];
			$label   = $active ? 'Activa' : 'Inactiva';
			$starts  = self::timestamp( $row['starts'] ); $ends = self::timestamp( $row['ends'] );
			if ( $active && $starts > time() ) $label = 'Programada';
			elseif ( $active && $ends && $ends <= time() ) $label = 'Vencida';
			$when = ( $starts ? 'desde ' . get_date_from_gmt( $row['starts'], 'Y-m-d H:i' ) . ' ' : '' ) . ( $ends ? 'hasta ' . get_date_from_gmt( $row['ends'], 'Y-m-d H:i' ) : '' );
			echo '<tr><td>' . self::describe_sources( $sources ) . '<br><span class="description">' . esc_html( $origins[ $row['origin'] ] ?? $row['origin'] ) . ( '' !== $row['category'] ? ' · ' . esc_html( $row['category'] ) : '' ) . '</span></td><td>' . ( '' !== $row['url_to'] ? '<code>' . esc_html( $row['url_to'] ) . '</code>' . ( self::template_risky( $row['url_to'] ) ? '<br><span class="description" style="color:#b32d2e">No redirige: una captura pondría el dominio del destino. Escribe el dominio completo (por ejemplo https://$1.tusitio.com/).</span>' : '' ) : '—' ) . '</td><td>' . esc_html( $row['header_code'] ) . '</td><td><span class="digitalisimo-effective-state ' . ( 'Activa' === $label ? 'is-active' : 'is-inactive' ) . '">' . esc_html( $label ) . '</span>' . ( '' !== $when ? '<br><span class="description">' . esc_html( trim( $when ) ) . '</span>' : '' ) . '</td><td>' . esc_html( number_format_i18n( (int) $row['hits'] ) ) . '</td><td>' . esc_html( $row['last_accessed'] ? get_date_from_gmt( $row['last_accessed'], 'Y-m-d H:i' ) : '—' ) . '</td><td>';
			echo '<a href="' . esc_url( self::page_url( array( 'edit' => $row['id'] ) ) ) . '">Editar</a> · <a href="' . esc_url( self::action_url( (int) $row['id'], $active ? 'deactivate' : 'activate' ) ) . '">' . ( $active ? 'Desactivar' : 'Activar' ) . '</a> · <a href="' . esc_url( self::action_url( (int) $row['id'], 'delete' ) ) . '" onclick="return confirm(\'¿Borrar esta redirección?\')">Borrar</a></td></tr>';
		}
		echo '</tbody></table>';
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages > 1 ) echo '<p class="tablenav-pages">' . paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $pages ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	public static function sanitize_code( $value ) { $value = (int) $value; return in_array( $value, array( 301, 302, 307 ), true ) ? $value : 301; }
}
