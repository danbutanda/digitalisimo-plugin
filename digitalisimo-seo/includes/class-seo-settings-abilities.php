<?php
defined( 'ABSPATH' ) || exit;

/**
 * Ajustes globales de DIGITALÍSIMO SEO por MCP (pedido del dueño del 2026-11-30): leer, cambiar y deshacer lo que vive en
 * la opción `digitalisimo_integrations_options` (Settings::OPTION) sin pasar por el panel.
 *
 * - `get-settings` sólo lee, agrupado como el panel (Identidad, Perfiles, Títulos, Migas, Monitor 404, Sitemap,
 *   robots.txt, llms.txt y la página de la tienda). Nunca claves de API, proveedores de IA, códigos de verificación, la
 *   clave de IndexNow ni la ruta privada de acceso: sólo lo de la lista blanca (`keys()`). Dos grupos más son de sólo
 *   lectura (prueba de aceptación del 8-dic): IndexNow (activo, si hay clave, cola, última entrega y errores recientes)
 *   y los rastreadores de IA (política configurada y efectiva por bot); update-settings no acepta sus claves.
 * - `update-settings` recibe sólo las claves a cambiar y las COMBINA con lo guardado: lo no enviado no se toca (lo que
 *   pasó con update-page-settings antes de Elements 4.3.0.195 aquí no puede pasar). Cada clave tiene su tipo y su
 *   validación; con un solo error no se escribe nada. Antes de escribir guarda los valores anteriores exactos en el
 *   historial y devuelve el id del cambio. Después limpia las cachés que afectan el <head>, vuelve a correr la
 *   comprobación de marca y el análisis del sitio, y responde con el antes y el después de cada clave y los avisos de
 *   marca que se fueron, siguen o aparecieron.
 * - `revert-settings` deshace un cambio por su id y deja la opción exactamente como estaba (mismo valor, mismo tipo y
 *   mismo orden de claves); si alguien cambió después esas claves, pide `force`.
 * - Multisitio: escribe sólo en la opción de ESTE sitio (nunca en la de red ni en otro sitio). Una clave que el sitio
 *   hereda de la red no se escribe: se avisa, salvo que se pida `stop_inheriting` (entonces deja de heredarla, como la
 *   casilla «Heredar de la red» del panel, y el historial guarda también la herencia anterior).
 * - Exigen `manage_options`. Cada escritura queda en la bitácora del MCP (la envoltura de Elements anota toda ability
 *   que no es de sólo lectura) y en el registro de cambios de SEO (parte «Ajustes globales»).
 */
class Digitalisimo_Integrations_SEO_Settings_Abilities {
	const HISTORY     = 'digitalisimo_seo_settings_history';
	const KEEP        = 50;
	const INHERIT     = 'digitalisimo_seo_network_inherit';
	const SHOP_KEY    = 'shop_page_id';
	const SHOP_OPTION = 'woocommerce_shop_page_id';
	const MIN_LOGO    = 112;
	/** Tipos con plantilla propia: todos los públicos menos los que tienen la suya (entradas y páginas) y los internos. */
	const SKIP_TYPES  = array( 'post', 'page', 'attachment', 'elementor_library', 'e-floating-buttons' );
	const SKIP_TAXES  = array( 'post_format', 'digitalisimo_seo_location' );
	const TYPE_FIELDS = array( 'title', 'description', 'archive_title', 'archive_description' );
	const TAX_FIELDS  = array( 'title', 'description' );
	/** Las mismas opciones que SEO_Suite::separator_choices() y entity_type_choices(). */
	const SEPARATORS  = array( '|', '-', '–', '·' );
	const ORG_TYPES   = array( 'Organization', 'LocalBusiness', 'Person' );

	/** Grupo => nombre visible, en el orden del panel. */
	public static function groups() {
		return array( 'identity' => 'Identidad', 'profiles' => 'Perfiles oficiales', 'titles' => 'Títulos y descripciones', 'breadcrumbs' => 'Migas', 'monitor_404' => 'Monitor 404', 'sitemap' => 'Sitemap', 'robots' => 'robots.txt', 'llms' => 'llms.txt', 'store' => 'Tienda' );
	}

	/**
	 * Lista blanca: clave => array( grupo, tipo, límites ). Lo que no está aquí no se lee ni se escribe por estas
	 * herramientas (las `ai_*`, claves de API, códigos de verificación, IndexNow, ruta de acceso, rendimiento…).
	 */
	public static function keys() {
		$keys = array(
			'seo_site_name'          => array( 'identity', 'text' ),
			'seo_separator'          => array( 'identity', 'enum', self::SEPARATORS ),
			'seo_organization_type'  => array( 'identity', 'enum', self::ORG_TYPES ),
			'seo_organization_name'  => array( 'identity', 'text' ),
			'seo_organization_url'   => array( 'identity', 'url' ),
			'seo_organization_email' => array( 'identity', 'email' ),
			'seo_logo'               => array( 'identity', 'media' ),
			'seo_default_image'      => array( 'identity', 'media' ),
			'seo_default_image_alt'  => array( 'identity', 'text' ),
			'seo_social_profiles'    => array( 'profiles', 'profiles' ),
			'seo_knowledge_urls'     => array( 'profiles', 'url_lines' ),
		);
		foreach ( array( 'post', 'page', 'archive', 'taxonomy', 'home', 'author' ) as $what ) {
			$keys[ 'seo_title_' . $what ]       = array( 'titles', 'template' );
			$keys[ 'seo_description_' . $what ] = array( 'titles', 'template_long' );
		}
		$keys['seo_type_templates'] = array( 'titles', 'type_templates' );
		$keys['seo_tax_templates']  = array( 'titles', 'tax_templates' );
		$keys['seo_breadcrumbs']    = array( 'breadcrumbs', 'bool' );
		foreach ( array( 'separator', 'home_label', 'prefix', 'archive_format', 'search_format', '404_label' ) as $field ) $keys[ 'seo_breadcrumbs_' . $field ] = array( 'breadcrumbs', 'text' );
		foreach ( array( 'show_home', 'hide_current', 'taxonomy', 'blog_page' ) as $field ) $keys[ 'seo_breadcrumbs_' . $field ] = array( 'breadcrumbs', 'bool' );
		$keys += array(
			'seo_404_enabled'        => array( 'monitor_404', 'bool' ),
			'seo_404_limit'          => array( 'monitor_404', 'int', array( 50, 20000 ) ),
			'seo_404_retention'      => array( 'monitor_404', 'int', array( 1, 365 ) ),
			'seo_404_exclude'        => array( 'monitor_404', 'lines' ),
			'seo_404_ignore_query'   => array( 'monitor_404', 'bool' ),
			'sitemap_enabled'        => array( 'sitemap', 'bool' ),
			'sitemap_post_types'     => array( 'sitemap', 'list' ),
			'seo_sitemap_taxonomies' => array( 'sitemap', 'list' ),
			'seo_sitemap_images'     => array( 'sitemap', 'bool' ),
			'sitemap_exclude_ids'    => array( 'sitemap', 'ids' ),
			'seo_robots_rules'       => array( 'robots', 'robots' ),
			'seo_ai_llms_enabled'    => array( 'llms', 'bool' ),
			'seo_ai_llms_mode'       => array( 'llms', 'enum', array( 'automatic', 'manual', 'hybrid' ) ),
			'seo_ai_llms_urls'       => array( 'llms', 'url_lines' ),
			'seo_ai_llms_manual'     => array( 'llms', 'textarea' ),
		);
		$keys[ self::SHOP_KEY ] = array( 'store', 'page' );
		return $keys;
	}

	/* ------------------------------------------------------------------ */
	/* Registro.                                                            */
	/* ------------------------------------------------------------------ */

	/** Nombre => array( etiqueta, descripción, entrada, ejecutor, permiso, anotaciones ), como las demás de SEO. */
	public static function definitions() {
		$props = array();
		foreach ( self::keys() as $key => $def ) $props[ $key ] = self::schema_for( $key, $def );
		$props['stop_inheriting'] = array( 'type' => 'boolean', 'description' => 'Sólo multisitio: las claves enviadas que este sitio hereda de la red se escriben en este sitio y dejan de heredarse. Sin esto, se avisa y no se escriben.' );
		$all = array( 'manage_options' );
		return array(
			'get-settings'    => array( 'Ajustes globales de SEO', 'Lee los ajustes globales de DIGITALÍSIMO SEO de este sitio, agrupados como el panel: Identidad (nombre, separador, organización, logo e imagen social con su texto alternativo), Perfiles oficiales (redes y Google Business), Títulos y descripciones (por tipo de contenido, incluidos los personalizados, y por taxonomía), Migas, Monitor 404, Sitemap, robots.txt, llms.txt y la página de la tienda; además, de sólo lectura, IndexNow (activo, envío automático, si hay clave, cola, última entrega y errores recientes) y los rastreadores de IA (política configurada y la efectiva en robots.txt por bot). Cada clave trae su valor efectivo, de dónde sale (sitio, red o predeterminado) y su tipo. También los últimos cambios hechos con update-settings y los avisos de marca. Nunca claves de API ni secretos.', array( 'type' => 'object', 'default' => array(), 'properties' => array(), 'additionalProperties' => false ), array( __CLASS__, 'get_settings' ), array( __CLASS__, 'can_manage' ), array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ),
			'update-settings' => array( 'Cambiar ajustes globales de SEO', 'Cambia sólo las claves enviadas y conserva todas las demás (combina, nunca reemplaza). Cada clave se valida por su tipo: logo e imagen social con el ID de un adjunto o una URL de la biblioteca de este mismo sitio (se rechazan otros dominios; avisa si el logo mide menos de 112×112), plantillas sólo con variables conocidas (avisa si llevan emojis o texto de relleno), perfiles con URL válida (Google Business con https), números en su rango y casillas como booleanos. seo_social_profiles, seo_type_templates y seo_tax_templates se combinan por red, tipo o taxonomía y campo; una cadena vacía quita ese valor. Con un error no se escribe nada. Guarda los valores anteriores y devuelve change_id para deshacerlo con revert-settings; limpia las cachés del <head>, vuelve a correr la comprobación de marca y el análisis del sitio, y responde con el antes y el después y los avisos de marca. Encender o apagar el monitor 404 y fijar su límite: seo_404_enabled y seo_404_limit.', array( 'type' => 'object', 'properties' => $props, 'additionalProperties' => false ), array( __CLASS__, 'update_settings' ), array( __CLASS__, 'can_manage' ), array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ) ),
			'revert-settings' => array( 'Deshacer un cambio de ajustes de SEO', 'Restaura exactamente los valores que había antes del cambio change_id (devuelto por update-settings). Si después alguien volvió a cambiar esas claves, no hace nada y lo dice, salvo que se envíe force: true.', array( 'type' => 'object', 'required' => array( 'change_id' ), 'properties' => array( 'change_id' => array( 'type' => 'string', 'maxLength' => 64, 'description' => 'Id del cambio, como «set_3f9a…».' ), 'force' => array( 'type' => 'boolean', 'description' => 'Deshacer aunque esas claves hayan cambiado después.' ) ), 'additionalProperties' => false ), array( __CLASS__, 'revert_settings' ), array( __CLASS__, 'can_manage' ), array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ) ),
		);
	}

	private static function schema_for( $key, array $def ) {
		switch ( $def[1] ) {
			case 'bool': return array( 'type' => 'boolean' );
			case 'int': return array( 'type' => 'integer', 'minimum' => $def[2][0], 'maximum' => $def[2][1] );
			case 'enum': return array( 'type' => 'string', 'enum' => $def[2] );
			case 'media': return array( 'type' => array( 'integer', 'string' ), 'description' => 'ID de un adjunto o URL de la biblioteca de medios de este sitio; cadena vacía lo quita.' );
			case 'page': return array( 'type' => 'integer', 'minimum' => 1, 'description' => 'ID de una página publicada (página de la tienda de WooCommerce).' );
			case 'profiles': return array( 'type' => 'object', 'description' => 'Red => URL (facebook, instagram, x, linkedin, youtube, tiktok, whatsapp, pinterest, threads, google_business). Sólo las redes enviadas; cadena vacía quita esa red.' );
			case 'type_templates': return array( 'type' => 'object', 'description' => 'Tipo de contenido => {title, description, archive_title, archive_description}. Sólo los campos enviados; cadena vacía vuelve a la plantilla común.' );
			case 'tax_templates': return array( 'type' => 'object', 'description' => 'Taxonomía => {title, description}. Sólo los campos enviados; cadena vacía vuelve a la plantilla común.' );
			case 'url_lines': case 'lines': case 'list': case 'ids': return array( 'type' => array( 'array', 'string' ), 'description' => 'Lista (o texto con un valor por línea o separado por comas).' );
			case 'template': case 'template_long': return array( 'type' => 'string', 'maxLength' => 'template' === $def[1] ? 300 : 1000, 'description' => 'Plantilla con variables como %title% %sep% %sitename%.' );
		}
		return array( 'type' => 'string', 'maxLength' => in_array( $def[1], array( 'robots', 'textarea' ), true ) ? 20000 : 300 );
	}

	public static function can_manage() { return current_user_can( 'manage_options' ); }

	/* ------------------------------------------------------------------ */
	/* Lectura.                                                             */
	/* ------------------------------------------------------------------ */

	private static function site() { $site = get_option( Digitalisimo_Integrations_Settings::OPTION, array() ); return is_array( $site ) ? $site : array(); }
	private static function network() { return is_multisite() ? (array) get_site_option( Digitalisimo_Integrations_Settings::OPTION, array() ) : array(); }

	/** ¿El valor que se ve de esta clave sale de la red? Entonces escribir en el sitio no cambiaría nada. */
	public static function inherited( $key, $network = null ) {
		if ( self::SHOP_KEY === $key || ! is_multisite() || ! Digitalisimo_Integrations_SEO_Resolver::inherits_network( $key ) ) return false;
		return array_key_exists( $key, is_array( $network ) ? $network : self::network() );
	}

	/** Valor efectivo (lo que publica el sitio). */
	public static function effective( $key ) {
		if ( self::SHOP_KEY === $key ) return (int) get_option( self::SHOP_OPTION, 0 );
		return Digitalisimo_Integrations_SEO_Resolver::option( $key );
	}

	private static function woo_active() { return class_exists( 'WooCommerce', false ) || function_exists( 'wc_get_page_id' ); }

	public static function get_settings() {
		$keys   = self::keys();
		$groups = array();
		foreach ( self::groups() as $group => $label ) $groups[ $group ] = array( 'label' => $label, 'settings' => array() );
		foreach ( $keys as $key => $def ) {
			if ( self::SHOP_KEY === $key ) continue;
			$origin = Digitalisimo_Integrations_SEO_Resolver::option_with_origin( $key );
			$row    = array( 'value' => $origin['value'], 'origin' => $origin['origin'], 'type' => $def[1] );
			if ( is_multisite() ) $row['inherits_network'] = Digitalisimo_Integrations_SEO_Resolver::inherits_network( $key );
			if ( 'media' === $def[1] && '' !== (string) $origin['value'] ) $row['media'] = self::media_info( (string) $origin['value'] );
			if ( 'profiles' === $def[1] && class_exists( 'Digitalisimo_Integrations_Social_Profiles' ) ) $row['published'] = array_filter( Digitalisimo_Integrations_Social_Profiles::values() );
			$groups[ $def[0] ]['settings'][ $key ] = $row;
		}
		$groups['titles']['variables']     = class_exists( 'Digitalisimo_Integrations_SEO_Variables' ) ? array_keys( Digitalisimo_Integrations_SEO_Variables::catalog() ) : array();
		$groups['titles']['per_type']      = self::per_type();
		$groups['titles']['per_taxonomy']  = self::per_taxonomy();
		$groups['profiles']['networks']    = class_exists( 'Digitalisimo_Integrations_Social_Profiles' ) ? array_keys( Digitalisimo_Integrations_Social_Profiles::networks() ) : array();
		$groups['store']['settings'][ self::SHOP_KEY ] = self::shop_info();
		// Sólo lectura (prueba de aceptación del 8-dic): lo que hace IndexNow y qué ve cada rastreador de IA en robots.txt.
		// update-settings no acepta estas claves; se cambian en SEO → Indexación y en SEO AI.
		$groups['indexnow']    = self::indexnow_group();
		$groups['ai_crawlers'] = self::ai_crawlers_group();
		$history = array();
		foreach ( array_slice( array_reverse( self::history() ), 0, 10 ) as $row ) $history[] = array( 'change_id' => $row['id'], 'date' => gmdate( 'c', (int) $row['time'] ), 'user' => (int) $row['user'], 'keys' => array_keys( (array) $row['before'] ), 'reverted' => ! empty( $row['reverted'] ) );
		return array(
			'home'           => home_url( '/' ),
			'multisite'      => is_multisite(),
			'groups'         => $groups,
			'history'        => $history,
			'brand_warnings' => self::brand_warnings(),
		);
	}

	/** Fila de sólo lectura con el mismo formato que las demás claves (valor, origen y tipo). */
	private static function readonly_row( $key, $type ) {
		$origin = Digitalisimo_Integrations_SEO_Resolver::option_with_origin( $key );
		$value  = 'bool' === $type ? ( empty( $origin['value'] ) ? 0 : 1 ) : $origin['value'];
		$row    = array( 'value' => $value, 'origin' => $origin['origin'], 'type' => $type );
		if ( is_multisite() ) $row['inherits_network'] = Digitalisimo_Integrations_SEO_Resolver::inherits_network( $key );
		return $row;
	}

	/** Errores recientes de IndexNow que se devuelven (los más nuevos). */
	const INDEXNOW_ERRORS = 5;

	/**
	 * IndexNow: activo, envío automático, si hay clave (nunca la clave ni la URL de su archivo, que la contiene), la cola,
	 * la última entrega y los errores recientes del registro (Digitalisimo_Integrations_IndexNow::LOG, 200 como mucho).
	 */
	private static function indexnow_group() {
		$group = array( 'label' => 'IndexNow', 'readonly' => true, 'settings' => array(
			'seo_ai_indexnow_enabled' => self::readonly_row( 'seo_ai_indexnow_enabled', 'bool' ),
			'seo_ai_indexnow_auto'    => self::readonly_row( 'seo_ai_indexnow_auto', 'bool' ),
		) );
		if ( ! class_exists( 'Digitalisimo_Integrations_IndexNow' ) ) return $group;
		$I     = 'Digitalisimo_Integrations_IndexNow';
		$queue = get_option( $I::QUEUE, array() );
		$log   = get_option( $I::LOG, array() );
		$log   = is_array( $log ) ? array_values( array_filter( $log, 'is_array' ) ) : array();
		$entry = function( array $row ) { return array( 'time' => gmdate( 'c', (int) ( $row['time'] ?? 0 ) ), 'status' => (int) ( $row['status'] ?? 0 ), 'result' => substr( (string) ( $row['result'] ?? '' ), 0, 60 ), 'action' => substr( (string) ( $row['action'] ?? '' ), 0, 20 ), 'url' => substr( (string) ( $row['url'] ?? '' ), 0, 255 ), 'tries' => (int) ( $row['tries'] ?? 0 ) ); };
		$last  = null;
		if ( $log ) {
			// Un envío escribe una fila por dirección con la misma hora: la entrega es ese grupo.
			$tail  = end( $log );
			$batch = array_filter( $log, function( $row ) use ( $tail ) { return (int) ( $row['time'] ?? 0 ) === (int) ( $tail['time'] ?? 0 ); } );
			$last  = array_diff_key( $entry( $tail ), array( 'url' => 1, 'action' => 1, 'tries' => 1 ) ) + array( 'urls' => count( $batch ) );
		}
		$errors = array_values( array_filter( $log, function( $row ) { return 'enviado' !== ( $row['result'] ?? '' ); } ) );
		$group['status'] = array(
			'key_present'    => '' !== trim( (string) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_ai_indexnow_key', '' ) ),
			'site_public'    => $I::site_public(),
			'queue'          => is_array( $queue ) ? count( $queue ) : 0,
			'last_delivery'  => $last,
			'errors_logged'  => count( $errors ),
			'recent_errors'  => array_map( $entry, array_slice( array_reverse( $errors ), 0, self::INDEXNOW_ERRORS ) ),
		);
		return $group;
	}

	/** Bots que se devuelven como mucho (el catálogo admite bots propios). */
	const AI_BOTS_MAX = 50;

	/**
	 * Rastreadores de IA: el interruptor general y, por bot, la política configurada (con su origen) y la efectiva que
	 * publica robots.txt: el grupo propio del bot (de SEO AI, de las reglas personalizadas o de otro filtro) o, sin él,
	 * las reglas generales.
	 */
	private static function ai_crawlers_group() {
		$group = array( 'label' => 'Rastreadores de IA', 'readonly' => true, 'settings' => array( 'seo_ai_enabled' => self::readonly_row( 'seo_ai_enabled', 'bool' ) ), 'bots' => array() );
		if ( ! class_exists( 'Digitalisimo_Integrations_SEO_AI' ) || ! class_exists( 'Digitalisimo_Integrations_Robots' ) ) return $group;
		$robots = (string) Digitalisimo_Integrations_Robots::preview();
		foreach ( array_slice( (array) Digitalisimo_Integrations_SEO_AI::crawlers(), 0, self::AI_BOTS_MAX, true ) as $id => $crawler ) {
			if ( ! is_array( $crawler ) ) continue;
			$ua     = (string) ( $crawler['ua'] ?? '' );
			$origin = '';
			$rule   = Digitalisimo_Integrations_SEO_AI::crawler_rule( $id, $crawler, $origin );
			$group['bots'][] = array(
				'id'         => (string) $id,
				'name'       => substr( (string) ( $crawler['name'] ?? $ua ), 0, 100 ),
				'ua'         => substr( $ua, 0, 100 ),
				'provider'   => substr( (string) ( $crawler['provider'] ?? '' ), 0, 100 ),
				'category'   => substr( (string) ( $crawler['category'] ?? '' ), 0, 100 ),
				'configured' => $rule,
				'origin'     => (string) $origin,
			) + self::robots_policy( $robots, $ua );
		}
		return $group;
	}

	/**
	 * Política efectiva de un agente en un robots.txt (pura): 'blocked' (Disallow: / sin Allow), 'partial' (Disallow: /
	 * con Allow) o 'allowed'; y si la da su grupo propio ('own_group') o el de «*» ('general_rules').
	 */
	public static function robots_policy( $robots, $ua ) {
		$ua     = strtolower( trim( (string) $ua ) );
		$groups = array();
		$agents = array();
		$rules  = false;
		foreach ( preg_split( '/\r?\n/', (string) $robots ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line ) continue;
			if ( preg_match( '/^User-agent\s*:\s*(\S+)$/i', $line, $m ) ) {
				if ( $rules ) { $agents = array(); $rules = false; }
				$agents[] = strtolower( $m[1] );
				continue;
			}
			if ( preg_match( '/^(Allow|Disallow)\s*:\s*(\S*)$/i', $line, $m ) && $agents ) {
				$rules = true;
				foreach ( $agents as $agent ) $groups[ $agent ][] = array( strtolower( $m[1] ), $m[2] );
			}
		}
		$own   = '' !== $ua && isset( $groups[ $ua ] );
		$list  = $own ? $groups[ $ua ] : ( $groups['*'] ?? array() );
		$all   = false;
		$allow = false;
		foreach ( $list as $rule ) {
			if ( 'disallow' === $rule[0] && '/' === $rule[1] ) $all = true;
			if ( 'allow' === $rule[0] && '' !== $rule[1] ) $allow = true;
		}
		return array( 'effective' => $all ? ( $allow ? 'partial' : 'blocked' ) : 'allowed', 'applies' => $own ? 'own_group' : 'general_rules' );
	}

	/** Cada tipo de contenido público con su plantilla propia y la que se usa de verdad (la propia o la común). */
	private static function per_type() {
		$own = Digitalisimo_Integrations_SEO_Resolver::option( 'seo_type_templates', array() );
		$own = is_array( $own ) ? $own : array();
		$out = array();
		foreach ( array( 'post', 'page' ) as $type ) $out[ $type ] = array( 'label' => 'post' === $type ? 'Entradas' : 'Páginas', 'own' => null, 'effective' => array( 'title' => (string) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_title_' . $type ), 'description' => (string) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_description_' . $type ) ) );
		foreach ( self::template_types() as $type => $info ) {
			$row = is_array( $own[ $type ] ?? null ) ? $own[ $type ] : array();
			$eff = array();
			foreach ( array( 'title', 'description' ) as $field ) $eff[ $field ] = '' !== (string) ( $row[ $field ] ?? '' ) ? (string) $row[ $field ] : (string) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_' . $field . '_post' );
			if ( $info['has_archive'] ) foreach ( array( 'title', 'description' ) as $field ) $eff[ 'archive_' . $field ] = '' !== (string) ( $row[ 'archive_' . $field ] ?? '' ) ? (string) $row[ 'archive_' . $field ] : (string) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_' . $field . '_archive' );
			$out[ $type ] = array( 'label' => $info['label'], 'own' => $row, 'effective' => $eff );
		}
		return $out;
	}

	private static function per_taxonomy() {
		$own = Digitalisimo_Integrations_SEO_Resolver::option( 'seo_tax_templates', array() );
		$own = is_array( $own ) ? $own : array();
		$out = array();
		foreach ( self::template_taxonomies() as $tax => $label ) {
			$row = is_array( $own[ $tax ] ?? null ) ? $own[ $tax ] : array();
			$eff = array();
			foreach ( self::TAX_FIELDS as $field ) $eff[ $field ] = '' !== (string) ( $row[ $field ] ?? '' ) ? (string) $row[ $field ] : (string) Digitalisimo_Integrations_SEO_Resolver::option( 'seo_' . $field . '_taxonomy' );
			$out[ $tax ] = array( 'label' => $label, 'own' => $row, 'effective' => $eff );
		}
		return $out;
	}

	/** Tipos con plantilla propia: los públicos registrados (también los de Elementor como e-landing-page) y los ya guardados. */
	public static function template_types() {
		$out = array();
		if ( function_exists( 'get_post_types' ) ) {
			foreach ( (array) get_post_types( array( 'public' => true ), 'objects' ) as $name => $object ) {
				if ( in_array( $name, self::SKIP_TYPES, true ) ) continue;
				$out[ $name ] = array( 'label' => (string) ( $object->labels->name ?? $name ), 'has_archive' => ! empty( $object->has_archive ) );
			}
		}
		$stored = Digitalisimo_Integrations_SEO_Resolver::option( 'seo_type_templates', array() );
		foreach ( is_array( $stored ) ? array_keys( $stored ) : array() as $name ) if ( ! isset( $out[ $name ] ) && ! in_array( $name, self::SKIP_TYPES, true ) ) $out[ $name ] = array( 'label' => (string) $name, 'has_archive' => true );
		return $out;
	}

	/** Taxonomías con plantilla propia: las públicas o consultables (también las de ubicaciones de otros plugins) y las ya guardadas. */
	public static function template_taxonomies() {
		$out = array();
		if ( function_exists( 'get_taxonomies' ) ) {
			foreach ( (array) get_taxonomies( array(), 'objects' ) as $name => $object ) {
				if ( in_array( $name, self::SKIP_TAXES, true ) || ( empty( $object->public ) && empty( $object->publicly_queryable ) ) ) continue;
				$out[ $name ] = (string) ( $object->labels->name ?? $name );
			}
		}
		$stored = Digitalisimo_Integrations_SEO_Resolver::option( 'seo_tax_templates', array() );
		foreach ( is_array( $stored ) ? array_keys( $stored ) : array() as $name ) if ( ! isset( $out[ $name ] ) ) $out[ $name ] = (string) $name;
		return $out;
	}

	private static function shop_info() {
		$id   = (int) get_option( self::SHOP_OPTION, 0 );
		$post = $id > 0 ? get_post( $id ) : null;
		$row  = array( 'value' => $id, 'origin' => 'site', 'type' => 'page', 'woocommerce' => self::woo_active() );
		if ( $id <= 0 ) $row['problem'] = 'Sin página de la tienda.';
		elseif ( ! $post || 'page' !== $post->post_type ) $row['problem'] = 'La página ' . $id . ' ya no existe.';
		elseif ( 'publish' !== $post->post_status ) $row['problem'] = 'La página ' . $id . ' no está publicada (' . $post->post_status . ').';
		if ( $post && 'page' === $post->post_type ) $row['page'] = array( 'title' => (string) $post->post_title, 'status' => (string) $post->post_status, 'url' => function_exists( 'get_permalink' ) ? (string) get_permalink( $post ) : '' );
		// La comprobación real tras cambiar la tienda: el archivo de productos sólo se mueve cuando las reglas guardadas
		// traen su dirección («tienda/?$»). Con las reglas vacías (se regeneran en la siguiente visita) no se avisa aún.
		if ( ! isset( $row['problem'] ) && $row['woocommerce'] && '' !== (string) get_option( 'permalink_structure', '' ) && function_exists( 'get_page_uri' ) ) {
			$expected = urldecode( (string) get_page_uri( $id ) );
			$rules    = get_option( 'rewrite_rules' );
			if ( '' !== $expected && is_array( $rules ) && $rules && ! isset( $rules[ $expected . '/?$' ] ) ) $row['problem'] = sprintf( 'Las direcciones de la tienda no están al día: las reglas guardadas no tienen /%s/, así que el archivo de productos sigue en otra dirección. Abre el sitio una vez o guarda Ajustes → Enlaces permanentes.', $expected );
		}
		return $row;
	}

	/** Adjunto de una URL de la biblioteca con su tamaño, si se encuentra. */
	private static function media_info( $url ) {
		$id   = function_exists( 'attachment_url_to_postid' ) ? (int) attachment_url_to_postid( $url ) : 0;
		$size = $id ? self::attachment_size( $id ) : array( 0, 0 );
		return array( 'url' => $url, 'attachment_id' => $id ?: null, 'width' => $size[0] ?: null, 'height' => $size[1] ?: null );
	}

	private static function attachment_size( $id ) {
		$meta = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( $id ) : array();
		return array( (int) ( $meta['width'] ?? 0 ), (int) ( $meta['height'] ?? 0 ) );
	}

	private static function brand_warnings() {
		return class_exists( 'Digitalisimo_Integrations_Brand_Check' ) ? array_values( (array) Digitalisimo_Integrations_Brand_Check::warnings() ) : array();
	}

	/* ------------------------------------------------------------------ */
	/* Validación por tipo.                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Valor listo para guardar, o un WP_Error con el motivo. `$base` es el valor que se ve ahora (para combinar) y
	 * `$warnings` recibe los avisos (no impiden escribir).
	 */
	public static function clean( $key, $value, $base, array &$warnings ) {
		$keys = self::keys();
		if ( ! isset( $keys[ $key ] ) ) return self::err( $key, 'no es un ajuste que se pueda cambiar por aquí (desconocido, secreto o fuera de la lista blanca).' );
		$def = $keys[ $key ];
		switch ( $def[1] ) {
			case 'bool':
				if ( is_bool( $value ) ) return $value ? 1 : 0;
				if ( 0 === $value || 1 === $value || '0' === $value || '1' === $value ) return (int) $value;
				if ( 'true' === $value || 'false' === $value ) return 'true' === $value ? 1 : 0;
				return self::err( $key, 'debe ser true o false.' );
			case 'int':
				if ( ! is_int( $value ) && ! ( is_string( $value ) && preg_match( '/^-?\d{1,9}$/', $value ) ) ) return self::err( $key, 'debe ser un número entero.' );
				$value = (int) $value;
				if ( $value < $def[2][0] || $value > $def[2][1] ) return self::err( $key, 'debe estar entre ' . $def[2][0] . ' y ' . $def[2][1] . '.' );
				return $value;
			case 'enum':
				if ( ! is_string( $value ) || ! in_array( $value, $def[2], true ) ) return self::err( $key, 'debe ser uno de: ' . implode( ', ', $def[2] ) . '.' );
				return $value;
			case 'text':
				if ( ! is_string( $value ) ) return self::err( $key, 'debe ser texto.' );
				$clean = sanitize_text_field( $value );
				if ( function_exists( 'mb_strlen' ) ? mb_strlen( $clean, 'UTF-8' ) > 300 : strlen( $clean ) > 300 ) return self::err( $key, 'es demasiado largo (máximo 300 caracteres).' );
				if ( in_array( $key, array( 'seo_site_name', 'seo_organization_name' ), true ) && class_exists( 'Digitalisimo_Integrations_Brand_Check' ) && Digitalisimo_Integrations_Brand_Check::has_emoji( $clean ) ) $warnings[] = array( 'key' => $key, 'code' => 'name_emoji', 'message' => 'El nombre lleva emoji: en los títulos (%sitename%) aparecerá tal cual.' );
				return $clean;
			case 'textarea':
				if ( ! is_string( $value ) ) return self::err( $key, 'debe ser texto.' );
				$clean = sanitize_textarea_field( $value );
				if ( 'seo_ai_llms_manual' === $key && '' !== $clean && class_exists( 'Digitalisimo_Integrations_LLMS' ) ) {
					$check = Digitalisimo_Integrations_LLMS::validate( $clean );
					if ( empty( $check['valid'] ) ) $warnings[] = array( 'key' => $key, 'code' => 'llms_invalid', 'message' => 'El llms.txt manual no es válido y no se publicará (se sirve el automático): ' . implode( ' ', (array) $check['errors'] ) );
				}
				return $clean;
			case 'email':
				if ( ! is_string( $value ) ) return self::err( $key, 'debe ser texto.' );
				if ( '' === trim( $value ) ) return '';
				$email = sanitize_email( $value );
				return '' !== $email && is_email( $email ) ? $email : self::err( $key, 'no es un correo válido.' );
			case 'url':
				if ( ! is_string( $value ) ) return self::err( $key, 'debe ser una URL.' );
				if ( '' === trim( $value ) ) return '';
				$url = self::valid_url( $value );
				return '' !== $url ? $url : self::err( $key, 'no es una URL http(s) válida.' );
			case 'media':
				return self::clean_media( $key, $value, $warnings );
			case 'template':
			case 'template_long':
				if ( ! is_string( $value ) ) return self::err( $key, 'debe ser texto.' );
				$clean = self::clean_template( $key, $value, 'template_long' === $def[1], $warnings );
				if ( is_wp_error( $clean ) ) return $clean;
				// Igual que el panel: vacío en las plantillas con valor de fábrica vuelve a ese valor.
				if ( '' === $clean && in_array( $key, Digitalisimo_Integrations_Settings::template_default_keys(), true ) ) $clean = Digitalisimo_Integrations_Settings::defaults()[ $key ];
				return $clean;
			case 'type_templates':
			case 'tax_templates':
				return self::clean_templates_map( $key, $value, $base, 'type_templates' === $def[1], $warnings );
			case 'profiles':
				return self::clean_profiles( $key, $value, $base, $warnings );
			case 'url_lines':
				$urls = array();
				foreach ( self::lines( $value ) as $line ) {
					$url = self::valid_url( $line );
					if ( '' === $url ) return self::err( $key, '«' . $line . '» no es una URL http(s) válida.' );
					$urls[] = $url;
				}
				if ( 'seo_knowledge_urls' === $key ) {
					$extras = Digitalisimo_Integrations_Social_Profiles::sanitize_extras( implode( "\n", $urls ) );
					$kept   = array_filter( explode( "\n", $extras ), 'strlen' );
					if ( count( $kept ) < count( array_unique( $urls ) ) ) $warnings[] = array( 'key' => $key, 'code' => 'known_network', 'message' => 'Las URL de redes con campo propio (Facebook, Instagram, Google Business…) no van aquí: envíalas en seo_social_profiles. Se quitaron: ' . implode( ', ', array_diff( $urls, $kept ) ) . '.' );
					return $extras;
				}
				return Digitalisimo_Integrations_LLMS::sanitize_urls( implode( "\n", $urls ) );
			case 'lines':
				if ( ! is_array( $value ) && ! is_string( $value ) ) return self::err( $key, 'debe ser una lista o texto.' );
				return Digitalisimo_Integrations_404_Monitor::sanitize_exclusions( implode( "\n", self::lines( $value ) ) );
			case 'list':
				if ( ! is_array( $value ) && ! is_string( $value ) ) return self::err( $key, 'debe ser una lista o texto.' );
				$list  = Digitalisimo_Integrations_SEO_Suite::sanitize_sitemap_list( implode( ',', self::lines( $value, true ) ) );
				$known = 'sitemap_post_types' === $key ? ( function_exists( 'get_post_types' ) ? array_keys( (array) get_post_types( array( 'public' => true ) ) ) : array() ) : ( function_exists( 'get_taxonomies' ) ? array_keys( (array) get_taxonomies( array( 'public' => true ) ) ) : array() );
				foreach ( array_filter( explode( ',', $list ) ) as $item ) if ( 'auto' !== $item && $known && ! in_array( $item, $known, true ) ) $warnings[] = array( 'key' => $key, 'code' => 'unknown_name', 'message' => '«' . $item . '» no está registrado en este sitio: no se incluirá mientras no exista.' );
				return $list;
			case 'ids':
				if ( ! is_array( $value ) && ! is_string( $value ) && ! is_int( $value ) ) return self::err( $key, 'debe ser una lista de IDs.' );
				// Sin el tope de 200 de Sitemap::sanitize_ids(): el panel guarda la lista completa.
				$ids = array();
				foreach ( self::lines( is_int( $value ) ? (string) $value : $value, true ) as $item ) {
					if ( ! preg_match( '/^\d{1,20}$/', $item ) || (int) $item <= 0 ) return self::err( $key, '«' . $item . '» no es un ID.' );
					$ids[ (int) $item ] = true;
				}
				return implode( ',', array_keys( $ids ) );
			case 'robots':
				if ( ! is_string( $value ) ) return self::err( $key, 'debe ser texto.' );
				return Digitalisimo_Integrations_Robots::sanitize( $value );
			case 'page':
				return self::clean_page( $key, $value );
		}
		return self::err( $key, 'tipo sin validación.' );
	}

	private static function err( $key, $message ) { return new WP_Error( 'digitalisimo_seo_setting_invalid', $key . ': ' . $message ); }

	/** Líneas no vacías de una lista o de un texto (con `$commas`, también separado por comas). */
	private static function lines( $value, $commas = false ) {
		$items = is_array( $value ) ? array_map( function( $v ) { return is_scalar( $v ) ? (string) $v : ''; }, $value ) : preg_split( $commas ? '/[\r\n,;]+/' : '/\r\n|\r|\n/', is_scalar( $value ) ? (string) $value : '' );
		return array_values( array_filter( array_map( 'trim', (array) $items ), 'strlen' ) );
	}

	/** URL http(s) con host válido, o ''. */
	private static function valid_url( $value ) {
		$url  = esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) );
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		return '' !== $url && preg_match( '#^https?://#i', $url ) && preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/i', $host ) ? $url : '';
	}

	private static function host( $url ) { return (string) preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) ) ); }

	/**
	 * Logo o imagen social: el ID de una imagen de la biblioteca, o una URL de la biblioteca de ESTE sitio (mismo dominio y
	 * dentro de sus subidas). Se guarda la URL, como el panel. Avisa si el logo mide menos de 112×112 o no se puede medir.
	 */
	private static function clean_media( $key, $value, array &$warnings ) {
		if ( '' === $value || null === $value ) return '';
		$id = 0;
		if ( is_int( $value ) || ( is_string( $value ) && preg_match( '/^\d{1,20}$/', trim( $value ) ) ) ) {
			$id   = (int) $value;
			$post = $id > 0 ? get_post( $id ) : null;
			if ( ! $post || 'attachment' !== $post->post_type || ! wp_attachment_is_image( $id ) ) return self::err( $key, 'el ID ' . $id . ' no es una imagen de la biblioteca de este sitio.' );
			$url = (string) wp_get_attachment_url( $id );
			if ( '' === $url ) return self::err( $key, 'la imagen ' . $id . ' no tiene archivo.' );
		} elseif ( is_string( $value ) ) {
			$url = self::valid_url( $value );
			if ( '' === $url ) return self::err( $key, 'no es un ID de adjunto ni una URL http(s) válida.' );
			$uploads = function_exists( 'wp_get_upload_dir' ) ? wp_get_upload_dir() : array();
			$base    = (string) ( $uploads['baseurl'] ?? '' );
			$hosts   = array_filter( array( self::host( home_url( '/' ) ), self::host( $base ) ) );
			if ( ! in_array( self::host( $url ), $hosts, true ) ) return self::err( $key, 'la imagen está en otro dominio (' . self::host( $url ) . '): súbela a la biblioteca de este sitio y envía su ID o su URL.' );
			$id = function_exists( 'attachment_url_to_postid' ) ? (int) attachment_url_to_postid( $url ) : 0;
			$strip = function( $u ) { return (string) preg_replace( '#^https?:#i', '', (string) strtok( (string) $u, '?#' ) ); };
			if ( ! $id ) {
				// Sin adjunto (una miniatura «-300x300», por ejemplo): dentro de las subidas de ESTE sitio (no las de otro
				// sitio de la red, «sites/N/»), con extensión de imagen y con el archivo en el disco.
				$prefix = rtrim( $strip( $base ), '/' ) . '/';
				$rel    = '' !== $base && 0 === strpos( $strip( $url ), $prefix ) ? rawurldecode( substr( $strip( $url ), strlen( $prefix ) ) ) : '';
				if ( '' === $rel || false !== strpos( $rel, '..' ) ) return self::err( $key, 'la URL no es de la biblioteca de medios de este sitio.' );
				if ( is_multisite() && preg_match( '#^sites/\d+/#', $rel ) ) return self::err( $key, 'la URL es de la biblioteca de otro sitio de la red.' );
				if ( ! preg_match( '/\.(?:jpe?g|png|gif|webp|avif)$/i', $rel ) ) return self::err( $key, 'la URL no es una imagen (jpg, png, gif, webp o avif).' );
				if ( empty( $uploads['basedir'] ) || ! is_file( rtrim( (string) $uploads['basedir'], '/\\' ) . '/' . $rel ) ) return self::err( $key, 'la imagen no existe en la biblioteca de este sitio.' );
			}
		} else {
			return self::err( $key, 'debe ser el ID de un adjunto o una URL.' );
		}
		if ( class_exists( 'Digitalisimo_Integrations_Brand_Check' ) && Digitalisimo_Integrations_Brand_Check::looks_demo( $url ) ) $warnings[] = array( 'key' => $key, 'code' => 'demo', 'message' => 'El archivo parece de una demo o de relleno: no se publicará.' );
		if ( 'seo_logo' === $key ) {
			$size = $id ? self::attachment_size( $id ) : array( 0, 0 );
			if ( $size[0] && $size[1] && ( $size[0] < self::MIN_LOGO || $size[1] < self::MIN_LOGO ) ) $warnings[] = array( 'key' => $key, 'code' => 'logo_small', 'message' => 'El logo mide ' . $size[0] . '×' . $size[1] . ' px; Google pide al menos ' . self::MIN_LOGO . '×' . self::MIN_LOGO . '.' );
			elseif ( ! $size[0] || ! $size[1] ) $warnings[] = array( 'key' => $key, 'code' => 'logo_unmeasured', 'message' => 'No se pudo medir el logo; Google pide al menos ' . self::MIN_LOGO . '×' . self::MIN_LOGO . ' px.' );
		}
		return esc_url_raw( $url );
	}

	/** Plantilla saneada como el panel, sólo con variables conocidas; avisa de emojis y de texto de relleno. */
	private static function clean_template( $key, $value, $long, array &$warnings ) {
		$clean   = Digitalisimo_Integrations_Settings::sanitize_template( $value, $long );
		$max     = $long ? 1000 : 300;
		if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $clean, 'UTF-8' ) : strlen( $clean ) ) > $max ) return self::err( $key, 'es demasiado larga (máximo ' . $max . ' caracteres).' );
		$catalog = Digitalisimo_Integrations_SEO_Variables::catalog();
		if ( preg_match_all( '/%([a-z_]+)(?:\(([^)%]*)\))?%/i', $clean, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $var ) {
				$name = strtolower( $var[1] );
				if ( ! isset( $catalog[ $name ] ) ) return self::err( $key, 'la variable %' . $var[1] . '% no existe. Variables: %' . implode( '%, %', array_keys( $catalog ) ) . '%.' );
				if ( isset( $var[2] ) && '' !== trim( $var[2] ) && ! in_array( $name, Digitalisimo_Integrations_SEO_Variables::WITH_ARGS, true ) ) return self::err( $key, 'la variable %' . $var[1] . '% no admite argumento.' );
			}
		}
		if ( class_exists( 'Digitalisimo_Integrations_Brand_Check' ) ) {
			if ( Digitalisimo_Integrations_Brand_Check::has_emoji( $clean ) ) $warnings[] = array( 'key' => $key, 'code' => 'template_emoji', 'message' => 'La plantilla lleva emojis: Google suele quitarlos o reescribir el título.' );
			$literal = Digitalisimo_Integrations_Brand_Check::template_literal( $clean );
			if ( '' !== $literal && ! in_array( $key, array( 'seo_title_home', 'seo_description_home' ), true ) ) $warnings[] = array( 'key' => $key, 'code' => 'template_literal', 'message' => 'La plantilla añade «' . $literal . '» a cada página: si es relleno, Google reescribe esos títulos.' );
		}
		return $clean;
	}

	/** Plantillas por tipo o por taxonomía: se combinan por nombre y campo; vacío quita ese campo. */
	private static function clean_templates_map( $key, $value, $base, $types, array &$warnings ) {
		if ( ! is_array( $value ) ) return self::err( $key, 'debe ser un objeto ' . ( $types ? 'tipo => {title, description, archive_title, archive_description}' : 'taxonomía => {title, description}' ) . '.' );
		$allowed = $types ? self::template_types() : self::template_taxonomies();
		$fields  = $types ? self::TYPE_FIELDS : self::TAX_FIELDS;
		$out     = is_array( $base ) ? $base : array();
		foreach ( $value as $name => $row ) {
			if ( ! is_string( $name ) || ! isset( $allowed[ $name ] ) ) return self::err( $key, '«' . $name . '» no es ' . ( $types ? 'un tipo de contenido público' : 'una taxonomía pública' ) . ' de este sitio. Disponibles: ' . implode( ', ', array_keys( $allowed ) ) . '.' );
			if ( ! is_array( $row ) ) return self::err( $key, $name . ' debe ser un objeto con ' . implode( ', ', $fields ) . '.' );
			$current = is_array( $out[ $name ] ?? null ) ? $out[ $name ] : array();
			foreach ( $row as $field => $text ) {
				if ( ! in_array( $field, $fields, true ) ) return self::err( $key, $name . '.' . $field . ' no es un campo válido (' . implode( ', ', $fields ) . ').' );
				if ( ! is_string( $text ) ) return self::err( $key, $name . '.' . $field . ' debe ser texto.' );
				$sub   = array();
				$clean = self::clean_template( $key . '.' . $name . '.' . $field, $text, false !== strpos( $field, 'description' ), $sub );
				if ( is_wp_error( $clean ) ) return $clean;
				foreach ( $sub as $w ) $warnings[] = $w;
				if ( '' === $clean ) unset( $current[ $field ] ); else $current[ $field ] = $clean;
			}
			if ( $current ) $out[ $name ] = $current; else unset( $out[ $name ] );
		}
		return $out;
	}

	/** Perfiles: se combinan por red; vacío quita esa red. Google Business sólo con https. */
	private static function clean_profiles( $key, $value, $base, array &$warnings ) {
		if ( ! is_array( $value ) ) return self::err( $key, 'debe ser un objeto red => URL.' );
		$networks = Digitalisimo_Integrations_Social_Profiles::networks();
		$out      = is_array( $base ) ? $base : array();
		// Sin perfiles guardados, el sitio publica los del texto antiguo (Social_Profiles::values()): se parte de ésos.
		if ( ! array_filter( $out ) ) $out = array_filter( Digitalisimo_Integrations_Social_Profiles::values() );
		foreach ( $value as $network => $url ) {
			if ( ! is_string( $network ) || ! isset( $networks[ $network ] ) ) return self::err( $key, '«' . $network . '» no es una red admitida (' . implode( ', ', array_keys( $networks ) ) . ').' );
			if ( ! is_string( $url ) ) return self::err( $key, $network . ' debe ser una URL.' );
			if ( '' === trim( $url ) ) { unset( $out[ $network ] ); continue; }
			$clean = self::valid_url( $url );
			if ( '' === $clean ) return self::err( $key, $network . ': «' . $url . '» no es una URL válida.' );
			if ( 'google_business' === $network && 0 !== stripos( $clean, 'https://' ) ) return self::err( $key, 'google_business debe empezar con https://.' );
			if ( 0 !== stripos( $clean, 'https://' ) ) $warnings[] = array( 'key' => $key, 'code' => 'profile_http', 'message' => $network . ' no usa https.' );
			$host = self::host( $clean );
			$ok   = false;
			foreach ( $networks[ $network ][2] as $domain ) if ( $host === $domain || '.' . $domain === substr( $host, - ( strlen( $domain ) + 1 ) ) ) $ok = true;
			if ( ! $ok && ! ( 'google_business' === $network && preg_match( '/(^|\.)google\.[a-z.]+$/', $host ) ) ) $warnings[] = array( 'key' => $key, 'code' => 'profile_domain', 'message' => $network . ': ' . $host . ' no es un dominio habitual de ' . $networks[ $network ][0] . '.' );
			$out[ $network ] = $clean;
		}
		return Digitalisimo_Integrations_Social_Profiles::sanitize( $out, array() );
	}

	private static function clean_page( $key, $value ) {
		if ( ! self::woo_active() ) return self::err( $key, 'WooCommerce no está activo en este sitio.' );
		if ( ! is_int( $value ) && ! ( is_string( $value ) && preg_match( '/^\d{1,20}$/', $value ) ) ) return self::err( $key, 'debe ser el ID de una página.' );
		$post = get_post( (int) $value );
		if ( ! $post || 'page' !== $post->post_type ) return self::err( $key, 'la página ' . (int) $value . ' no existe.' );
		if ( 'publish' !== $post->post_status ) return self::err( $key, 'la página ' . (int) $value . ' no está publicada.' );
		return (int) $value;
	}

	/* ------------------------------------------------------------------ */
	/* Escritura.                                                           */
	/* ------------------------------------------------------------------ */

	/** Mismo valor guardado (un «1» guardado como texto y un 1 nuevo son lo mismo: no se reescribe). */
	private static function same( $a, $b ) {
		if ( is_scalar( $a ) && is_scalar( $b ) ) return (string) $a === (string) $b;
		return $a === $b;
	}

	public static function update_settings( $input ) {
		$input = is_array( $input ) ? $input : array();
		$stop  = ! empty( $input['stop_inheriting'] );
		unset( $input['stop_inheriting'] );
		if ( ! $input ) return new WP_Error( 'digitalisimo_seo_settings_empty', 'No llegó ninguna clave que cambiar.', array( 'status' => 400 ) );
		$keys     = self::keys();
		$network  = self::network();
		$errors   = array();
		$warnings = array();
		$new      = array();
		foreach ( $input as $key => $value ) {
			if ( ! is_string( $key ) || ! isset( $keys[ $key ] ) ) { $errors[] = $key . ': no es un ajuste que se pueda cambiar por aquí (desconocido, secreto o fuera de la lista blanca).'; continue; }
			$clean = self::clean( $key, $value, self::effective( $key ), $warnings );
			if ( is_wp_error( $clean ) ) $errors[] = $clean->get_error_message(); else $new[ $key ] = $clean;
		}
		if ( $errors ) return new WP_Error( 'digitalisimo_seo_settings_rejected', 'No se cambió nada. ' . implode( ' ', $errors ), array( 'status' => 400, 'errors' => $errors ) );

		// Herencia de la red: sin `stop_inheriting` no se escribe en el sitio lo que se ve de la red.
		$skipped = array();
		$stopped = array();
		$shadow  = array();
		foreach ( array_keys( $new ) as $key ) {
			$flag = self::SHOP_KEY !== $key && is_multisite() && Digitalisimo_Integrations_SEO_Resolver::inherits_network( $key );
			if ( ! $flag ) continue;
			if ( $stop ) { $stopped[] = $key; continue; }
			// Hereda, pero la red aún no la define: el valor del sitio se usa ya; si la red la define después, lo tapará.
			if ( ! self::inherited( $key, $network ) ) { $shadow[] = $key; continue; }
			$skipped[] = $key;
			unset( $new[ $key ] );
		}
		if ( $shadow ) $warnings[] = array( 'code' => 'inherits_network_unset', 'keys' => $shadow, 'message' => 'Este sitio sigue marcado para heredar de la red ' . implode( ', ', $shadow ) . ' (la red no lo define, así que vale lo de este sitio). Si la red lo define después, tapará este valor; stop_inheriting: true lo evita.' );
		if ( $skipped ) $warnings[] = array( 'code' => 'inherits_network', 'keys' => $skipped, 'message' => 'Este sitio hereda de la red ' . implode( ', ', $skipped ) . ': no se escribió nada ahí (cambiaría el sitio equivocado o no tendría efecto). Cámbialo en la red o reenvía con stop_inheriting: true para que este sitio use su propio valor.' );

		$site   = self::site();
		$before = array();
		foreach ( $new as $key => $value ) {
			$exists = self::SHOP_KEY === $key ? false !== get_option( self::SHOP_OPTION, false ) : array_key_exists( $key, $site );
			$old    = self::SHOP_KEY === $key ? get_option( self::SHOP_OPTION, null ) : ( $site[ $key ] ?? null );
			if ( $exists && self::same( $old, $value ) && ! in_array( $key, $stopped, true ) ) { unset( $new[ $key ] ); continue; }
			$before[ $key ] = array( 'exists' => $exists, 'value' => $old );
		}
		if ( ! $new ) return array( 'change_id' => null, 'changed' => array(), 'changes' => array(), 'skipped_inherited' => $skipped, 'warnings' => $warnings, 'message' => $skipped ? 'No se escribió nada: las claves se heredan de la red.' : 'Nada que cambiar: los valores ya eran ésos.' );

		$inherit        = (array) get_option( self::INHERIT, array() );
		$inherit_before = array();
		foreach ( $stopped as $key ) if ( isset( $new[ $key ] ) ) $inherit_before[ $key ] = array( 'exists' => array_key_exists( $key, $inherit ), 'value' => $inherit[ $key ] ?? null );
		$effective_before = array();
		foreach ( array_keys( $new ) as $key ) $effective_before[ $key ] = self::effective( $key );
		$brand_before = self::brand_warnings();

		// Primero el historial (con los valores exactos de antes) y después la escritura.
		$existed = array( 'options' => false !== get_option( Digitalisimo_Integrations_Settings::OPTION, false ), 'inherit' => false !== get_option( self::INHERIT, false ) );
		$id      = self::remember( $before, $inherit_before, $new, $existed );

		// Se vuelve a leer justo antes de escribir: otra escritura (otra llamada, el panel) entre la lectura y ésta no se pierde.
		$site       = self::site();
		$inherit    = (array) get_option( self::INHERIT, array() );
		$wrote_site = false;
		foreach ( $new as $key => $value ) {
			if ( self::SHOP_KEY === $key ) { update_option( self::SHOP_OPTION, is_int( $before[ $key ]['value'] ) ? (int) $value : (string) $value ); continue; }
			$site[ $key ] = $value;
			$wrote_site   = true;
		}
		if ( $wrote_site ) update_option( Digitalisimo_Integrations_Settings::OPTION, $site, true );
		if ( $inherit_before ) { foreach ( array_keys( $inherit_before ) as $key ) $inherit[ $key ] = 0; update_option( self::INHERIT, $inherit, false ); }

		$cache    = self::after_change( array_keys( $new ) );
		$changes  = array();
		foreach ( array_keys( $new ) as $key ) $changes[ $key ] = array( 'before' => $effective_before[ $key ], 'after' => self::effective( $key ) );
		self::log( 'update-settings', $changes );
		return array(
			'change_id'          => $id,
			'changed'            => array_keys( $new ),
			'changes'            => $changes,
			'stopped_inheriting' => array_keys( $inherit_before ),
			'skipped_inherited'  => $skipped,
			'warnings'           => $warnings,
			'brand_check'        => self::brand_diff( $brand_before, self::brand_warnings() ),
			'cache'              => $cache,
			'revert'             => 'revert-settings con change_id «' . $id . '» deja todo como estaba.',
		) + ( isset( $cache['shop_archive'] ) ? array( 'shop_archive' => $cache['shop_archive'] ) : array() );
	}

	public static function revert_settings( $input ) {
		$id = is_array( $input ) ? (string) ( $input['change_id'] ?? '' ) : '';
		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $id ) ) return new WP_Error( 'digitalisimo_seo_settings_change', 'change_id no es válido.', array( 'status' => 400 ) );
		$history = self::history();
		$index   = null;
		foreach ( $history as $i => $row ) if ( ( $row['id'] ?? '' ) === $id ) $index = $i;
		if ( null === $index ) return new WP_Error( 'digitalisimo_seo_settings_change', 'No hay un cambio con ese id en el historial (se guardan los ' . self::KEEP . ' últimos).', array( 'status' => 404 ) );
		$entry = $history[ $index ];
		if ( ! empty( $entry['reverted'] ) ) return new WP_Error( 'digitalisimo_seo_settings_reverted', 'Ese cambio ya se deshizo el ' . gmdate( 'Y-m-d H:i', (int) $entry['reverted'] ) . ' UTC.', array( 'status' => 409 ) );

		$site      = self::site();
		$conflicts = array();
		foreach ( (array) $entry['after'] as $key => $value ) {
			$now = self::SHOP_KEY === $key ? get_option( self::SHOP_OPTION, null ) : ( $site[ $key ] ?? null );
			if ( ! self::same( $now, $value ) ) $conflicts[] = $key;
		}
		if ( $conflicts && empty( $input['force'] ) ) return new WP_Error( 'digitalisimo_seo_settings_conflict', 'No se deshizo nada: ' . implode( ', ', $conflicts ) . ' cambió después de ese cambio. Reenvía con force: true para volver de todos modos a los valores de antes.', array( 'status' => 409, 'conflicts' => $conflicts ) );

		$effective_before = array();
		foreach ( array_keys( (array) $entry['before'] ) as $key ) $effective_before[ $key ] = self::effective( $key );
		$brand_before = self::brand_warnings();
		$site         = self::site();
		$wrote_site   = false;
		foreach ( (array) $entry['before'] as $key => $old ) {
			if ( self::SHOP_KEY === $key ) {
				if ( ! empty( $old['exists'] ) ) update_option( self::SHOP_OPTION, $old['value'] ); else delete_option( self::SHOP_OPTION );
				continue;
			}
			// En su sitio: una clave que existía conserva su posición; una que no existía se quita.
			if ( ! empty( $old['exists'] ) ) $site[ $key ] = $old['value']; else unset( $site[ $key ] );
			$wrote_site = true;
		}
		$existed = (array) ( $entry['existed'] ?? array() );
		// Si la opción no existía antes del cambio y ahora no queda nada propio, se borra (como estaba), no se deja vacía.
		if ( $wrote_site ) { if ( ! $site && false === ( $existed['options'] ?? true ) ) delete_option( Digitalisimo_Integrations_Settings::OPTION ); else update_option( Digitalisimo_Integrations_Settings::OPTION, $site, true ); }
		if ( ! empty( $entry['inherit_before'] ) ) {
			$inherit = (array) get_option( self::INHERIT, array() );
			foreach ( (array) $entry['inherit_before'] as $key => $old ) { if ( ! empty( $old['exists'] ) ) $inherit[ $key ] = $old['value']; else unset( $inherit[ $key ] ); }
			if ( ! $inherit && false === ( $existed['inherit'] ?? true ) ) delete_option( self::INHERIT ); else update_option( self::INHERIT, $inherit, false );
		}
		$history[ $index ]['reverted']    = time();
		$history[ $index ]['reverted_by'] = (int) get_current_user_id();
		self::save_history( $history );

		$keys    = array_keys( (array) $entry['before'] );
		$cache   = self::after_change( $keys );
		$changes = array();
		foreach ( $keys as $key ) $changes[ $key ] = array( 'before' => $effective_before[ $key ], 'after' => self::effective( $key ) );
		self::log( 'revert-settings', $changes );
		return array( 'change_id' => $id, 'restored' => $keys, 'changes' => $changes, 'forced_over' => $conflicts, 'brand_check' => self::brand_diff( $brand_before, self::brand_warnings() ), 'cache' => $cache ) + ( isset( $cache['shop_archive'] ) ? array( 'shop_archive' => $cache['shop_archive'] ) : array() );
	}

	/* ------------------------------------------------------------------ */
	/* Historial, registro, cachés y análisis.                              */
	/* ------------------------------------------------------------------ */

	public static function history() { $h = get_option( self::HISTORY, array() ); return is_array( $h ) ? array_values( array_filter( $h, 'is_array' ) ) : array(); }

	private static function save_history( array $history ) {
		$history = array_slice( array_values( $history ), -self::KEEP );
		if ( false === get_option( self::HISTORY, false ) ) add_option( self::HISTORY, $history, '', false ); else update_option( self::HISTORY, $history, false );
	}

	/** Anota el cambio (valores exactos de antes, lo nuevo, quién y con qué contraseña de aplicación) y devuelve su id. */
	private static function remember( array $before, array $inherit_before, array $after, array $existed = array() ) {
		$id    = 'set_' . substr( md5( uniqid( (string) mt_rand(), true ) ), 0, 16 );
		$user  = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$token = function_exists( 'rest_get_authenticated_app_password' ) ? (string) rest_get_authenticated_app_password() : '';
		$name  = '';
		if ( '' !== $token && $user && class_exists( 'WP_Application_Passwords' ) ) { $item = WP_Application_Passwords::get_user_application_password( (int) $user->ID, $token ); $name = is_array( $item ) ? (string) ( $item['name'] ?? '' ) : ''; }
		$history   = self::history();
		$history[] = array(
			'id'             => $id,
			'time'           => time(),
			'user'           => $user && isset( $user->ID ) ? (int) $user->ID : (int) get_current_user_id(),
			'login'          => $user && isset( $user->user_login ) ? (string) $user->user_login : '',
			'token'          => $token,
			'token_name'     => $name,
			'via'            => '' !== Digitalisimo_Integrations_SEO_Abilities_Write::assistant( array( 'update-settings' ) ) ? 'assistant' : 'mcp',
			'before'         => $before,
			'inherit_before' => $inherit_before,
			'after'          => $after,
			'existed'        => $existed,
			'reverted'       => 0,
		);
		self::save_history( $history );
		return $id;
	}

	/** En el registro de cambios de SEO (parte «Ajustes globales»): antes y después, como texto. */
	private static function log( $ability, array $changes ) {
		$text = function( $v ) { return is_scalar( $v ) || null === $v ? (string) $v : (string) wp_json_encode( $v ); };
		$rows = array();
		foreach ( $changes as $key => $pair ) $rows[ $key ] = array( $text( $pair['before'] ), $text( $pair['after'] ) );
		Digitalisimo_Integrations_SEO_Abilities_Write::log( $ability, 'settings', 0, $rows );
	}

	/** Avisos de marca que se fueron, siguen o aparecieron (por código y mensaje). */
	public static function brand_diff( array $before, array $after ) {
		$sig = function( $w ) { return (string) ( $w['code'] ?? '' ) . '|' . (string) ( $w['message'] ?? '' ); };
		$a   = array(); foreach ( $before as $w ) $a[ $sig( $w ) ] = $w;
		$b   = array(); foreach ( $after as $w ) $b[ $sig( $w ) ] = $w;
		return array( 'resolved' => array_values( array_diff_key( $a, $b ) ), 'remaining' => array_values( array_intersect_key( $b, $a ) ), 'new' => array_values( array_diff_key( $b, $a ) ) );
	}

	/**
	 * Lo mismo que al guardar desde el panel y un poco más: caché propia de SEO (la que lee el <head>), llms.txt, el monitor
	 * 404 (su tarea y su tabla), la caché de página de los plugins de caché conocidos (el <head> de todas las páginas
	 * cambió), la comprobación de marca y el análisis del sitio (que vuelve a revisar plantillas y nombres).
	 */
	private static function after_change( array $keys ) {
		$out = array( 'object_cache' => false, 'page_cache' => array(), 'brand_check' => false, 'site_analysis' => '' );
		if ( class_exists( 'Digitalisimo_Integrations_Performance_Cache' ) ) { Digitalisimo_Integrations_Performance_Cache::invalidate(); $out['object_cache'] = true; }
		if ( array_intersect( $keys, array( 'seo_ai_llms_enabled', 'seo_ai_llms_mode', 'seo_ai_llms_urls', 'seo_ai_llms_manual' ) ) && class_exists( 'Digitalisimo_Integrations_LLMS' ) ) { Digitalisimo_Integrations_LLMS::forget(); update_option( 'digitalisimo_seo_ai_llms_regenerated', time(), false ); }
		if ( in_array( 'seo_404_enabled', $keys, true ) && class_exists( 'Digitalisimo_Integrations_404_Monitor' ) ) Digitalisimo_Integrations_404_Monitor::maybe_install();
		if ( in_array( self::SHOP_KEY, $keys, true ) ) $out['shop_archive'] = self::shop_rewrite();
		// El monitor 404 no cambia ninguna página: no hace falta vaciar la caché de página.
		$out['page_cache'] = array_diff( $keys, array( 'seo_404_enabled', 'seo_404_limit', 'seo_404_retention', 'seo_404_exclude', 'seo_404_ignore_query' ) ) ? self::purge_page_cache() : array();
		if ( class_exists( 'Digitalisimo_Integrations_Brand_Check' ) ) { Digitalisimo_Integrations_Brand_Check::refresh(); $out['brand_check'] = true; }
		$out['site_analysis'] = self::rerun_analysis();
		return $out;
	}

	/**
	 * La página de la tienda cambió: WooCommerce sólo mueve el archivo de productos al regenerar las reglas. En el .lat
	 * (2026-12-01) no se regeneraban: la cola se consumía en la misma petición con el tipo de producto ya registrado con el
	 * slug viejo, o la caché de objetos no veía el cambio. Se pide aquí y otra vez al final de la petición (prioridad
	 * máxima), se vacía la caché de esas opciones y se borran las reglas guardadas: WordPress las regenera en la siguiente
	 * petición, ya con el slug nuevo. Devuelve dónde queda el archivo y si en esta petición sigue en el viejo.
	 */
	private static function shop_rewrite() {
		update_option( 'woocommerce_queue_flush_rewrite_rules', 'yes' );
		add_action( 'shutdown', array( __CLASS__, 'flush_shop_rules' ), PHP_INT_MAX );
		$shop     = (int) get_option( self::SHOP_OPTION, 0 );
		$expected = $shop && function_exists( 'get_page_uri' ) ? urldecode( (string) get_page_uri( $shop ) ) : '';
		if ( '' === $expected ) $expected = 'shop'; // Sin página, WooCommerce usa «shop».
		$type    = function_exists( 'get_post_type_object' ) ? get_post_type_object( 'product' ) : null;
		$current = $type && is_string( $type->has_archive ?? null ) ? (string) $type->has_archive : '';
		$pending = '' !== $current && $current !== $expected;
		if ( '' === $current ) $message = 'No hay un archivo de productos registrado (WooCommerce inactivo o sin archivo): no hay direcciones de la tienda que mover.';
		elseif ( $pending ) $message = sprintf( 'En esta petición el archivo de productos sigue en /%1$s/: las direcciones se regeneran en la siguiente visita y pasa a /%2$s/. Para comprobarlo, vuelve a leer los ajustes (get-settings avisa si /%2$s/ aún no está en las reglas) o abre el sitio; si sigue en /%1$s/, guarda Ajustes → Enlaces permanentes.', $current, $expected );
		else $message = sprintf( 'El archivo de productos queda en /%s/.', $expected );
		return array( 'expected' => $expected, 'current' => $current, 'pending' => $pending, 'message' => $message );
	}

	/** Al final de la petición: vuelve a pedir la regeneración, vacía la caché de objetos de esas opciones y borra las reglas. */
	public static function flush_shop_rules() {
		delete_option( 'rewrite_rules' );
		update_option( 'woocommerce_queue_flush_rewrite_rules', 'yes' );
		if ( function_exists( 'wp_cache_delete' ) ) foreach ( array( 'woocommerce_queue_flush_rewrite_rules', 'rewrite_rules', 'alloptions', 'notoptions' ) as $key ) wp_cache_delete( $key, 'options' );
		// La caché de página vaciada antes (after_change) pudo llenarse en esta misma petición con el slug viejo.
		self::purge_page_cache();
	}

	/** Purga la caché de página de los plugins de caché conocidos que estén activos; devuelve cuáles. */
	public static function purge_page_cache() {
		$done = array();
		if ( function_exists( 'has_action' ) && has_action( 'litespeed_purge_all' ) ) { do_action( 'litespeed_purge_all', 'DIGITALÍSIMO SEO: ajustes' ); $done[] = 'litespeed'; }
		// Sólo la de este sitio: en una red, WP Super Cache recibe el sitio y W3 Total Cache (que vacía toda la red) no se llama.
		$multi = is_multisite();
		foreach ( array( 'rocket_clean_domain' => 'wp-rocket', 'w3tc_flush_all' => 'w3-total-cache', 'wp_cache_clear_cache' => 'wp-super-cache', 'sg_cachepress_purge_cache' => 'sg-optimizer' ) as $fn => $name ) {
			if ( ! function_exists( $fn ) || ( $multi && 'w3tc_flush_all' === $fn ) ) continue;
			try { if ( 'wp_cache_clear_cache' === $fn && $multi ) $fn( (int) get_current_blog_id() ); else $fn(); $done[] = $name; } catch ( \Throwable $e ) { continue; }
		}
		if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) { $GLOBALS['wp_fastest_cache']->deleteCache( true ); $done[] = 'wp-fastest-cache'; }
		if ( function_exists( 'do_action' ) ) do_action( 'digitalisimo_seo_settings_purged', $done );
		return $done;
	}

	/** El análisis del sitio vuelve a reunir su resultado (plantillas, nombres y migas) en segundo plano. */
	private static function rerun_analysis() {
		if ( ! class_exists( 'Digitalisimo_Integrations_Site_Analysis' ) || ! Digitalisimo_Integrations_Site_Analysis::active() ) return 'inactive';
		$state = Digitalisimo_Integrations_Site_Analysis::state();
		if ( empty( $state['version'] ) ) { Digitalisimo_Integrations_Site_Analysis::restart(); return 'started'; }
		$state['dirty'] = 1;
		$state['tries'] = 0;
		update_option( Digitalisimo_Integrations_Site_Analysis::STATE, $state, false );
		if ( ! wp_next_scheduled( Digitalisimo_Integrations_Site_Analysis::CRON ) ) wp_schedule_single_event( time() + 30, Digitalisimo_Integrations_Site_Analysis::CRON );
		return 'scheduled';
	}
}
