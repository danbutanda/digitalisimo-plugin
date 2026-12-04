<?php
defined( 'ABSPATH' ) || exit;

/**
 * Las sugerencias de la bienvenida del Asistente IA según el sitio (pedido del dueño del 2026-12-03: «en sitios web ya
 * creados no hay que poner al inicio la opción Crear sitio de cero; las opciones deben ser dinámicas según el tipo de
 * sitio, el uso que le dan y su status»).
 *
 * - Estado: «Crear mi sitio desde cero» (o «Terminar mi sitio» si «Crear mi sitio» lo dejó en borrador) sólo en un
 *   sitio prácticamente vacío: sin páginas, entradas ni productos publicados propios (las de ejemplo, las de la tienda y
 *   la de privacidad no cuentan). En un sitio ya hecho, «Ampliar mi sitio web», nunca arriba del todo: a la pantalla de
 *   «Crear mi sitio» (su «Ampliar sitio web») si ella hizo el sitio; si no, pedido al Asistente.
 * - Tipo: las señales se combinan. El perfil de «Crear mi sitio» (su giro y su tipo de sitio) dice cuál va primero; la
 *   tienda cuenta si WooCommerce tiene productos publicados aunque el perfil diga otra cosa, y un blog grande conserva
 *   sus entradas. Tienda: ventas y pedidos, una página de oferta, productos sin foto o sin descripción; sin productos,
 *   «Subir mis primeros productos». Servicios o empresa: la página de un servicio y la de contacto o cotización (si no
 *   la tiene). Blog o contenido: una entrada nueva y mejorar las viejas.
 * - Uso: con DIGITALÍSIMO SEO activo y contenido con puntuación baja o sin palabra clave, «Mejorar cómo me encuentran en
 *   Google» con el número; lo que más pide la persona en su historial sube de prioridad.
 * - Permisos: cada sugerencia exige el suyo (CATALOG), revisado por persona sobre las señales guardadas.
 * - Como mucho MAX, sin repetir, cada una con su texto y su pedido en lenguaje llano.
 * - Barato: las señales del sitio (como mucho tres consultas, cada conteo con tope de LIMIT + 1) se guardan TTL segundos
 *   en un transitorio del sitio con la versión de la última invalidación (GEN, y NETWORK en una red). Se invalida al
 *   publicar, editar lo publicado, mandarlo a la papelera o borrarlo; al cambiar la foto o el SEO de algo publicado
 *   (META, también sin save_post); tras una herramienta del Asistente que escribe; al cambiar los plugins activos (del
 *   sitio o de la red), el tema, el perfil o lo hecho por «Crear mi sitio». Un cálculo que empezó antes de la última
 *   invalidación no se guarda ni se usa. Borradores automáticos, autoguardados, revisiones y borradores que siguen en
 *   borrador no invalidan nada. Los temas que pide cada persona van en otro transitorio suyo.
 */
final class Digitalisimo_AI_Assistant_Suggestions {
	const TRANSIENT = 'digitalisimo_ai_assistant_suggest';
	const TOPICS    = 'digitalisimo_ai_assistant_suggest_u';
	/** La versión de la última invalidación en este sitio. */
	const GEN = 'digitalisimo_ai_assistant_suggest_gen';
	/** La de toda la red (plugins activados para la red). */
	const NETWORK = 'digitalisimo_ai_assistant_suggest_net';
	const TTL     = 21600;
	const MAX     = 4;
	/** Tope de cada conteo: de ahí para arriba se dice «más de 50». */
	const LIMIT = 50;
	/** Conversaciones recientes que se miran para saber qué pide más la persona (sólo sus títulos). */
	const HISTORY = 30;
	/** Los tipos de contenido que cuentan. */
	const TYPES = array( 'page', 'post', 'product' );
	/** Los metadatos que cuentan (la foto y el SEO). */
	const META = array( '_thumbnail_id', 'digitalisimo_seo_score', 'digitalisimo_seo_keywords' );
	/** Las páginas y entradas de ejemplo de WordPress (inglés y español). */
	const SAMPLES = array( 'sample-page', 'pagina-ejemplo', 'pagina-de-ejemplo', 'hello-world', 'hola-mundo' );
	/** Las páginas que crea la tienda o WordPress solos. */
	const SPECIAL_PAGES = array( 'wp_page_for_privacy_policy', 'woocommerce_shop_page_id', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id', 'woocommerce_terms_page_id', 'woocommerce_refund_returns_page_id' );

	/**
	 * Lo que se puede sugerir: [ texto, pedido, prioridad, palabras de los pedidos de la persona que lo suben (sobre el
	 * título en minúsculas y sin acentos), permiso ]. El pedido llena el cuadro (la persona lo revisa y lo envía); nada
	 * se hace solo. «Crear mi sitio» exige el permiso de esa pantalla (manage_options y edit_pages).
	 */
	const CATALOG = array(
		'create-site'     => array( 'Crear mi sitio desde cero', '', 1000, '/(?!)/', 'wizard' ),
		'first-products'  => array( 'Subir mis primeros productos', 'Quiero subir mis primeros productos a mi tienda. Dime qué necesitas de cada uno y prepáralos en borrador.', 90, '/\b(sub|carg)\w*\b.*\bproductos?\b|\bproductos? nuevos?\b/u', 'edit_products' ),
		'sales'           => array( 'Ver mis ventas y pedidos', '¿Cómo van mis ventas y pedidos de esta semana?', 70, '/\b(ventas?|pedidos?|vend\w*|ingresos?)\b/u', 'view_woocommerce_reports' ),
		'offer'           => array( 'Crear una oferta de un producto', 'Créame una página de oferta para uno de mis productos.', 65, '/\b(ofertas?|promocion\w*|descuentos?|landing|rebajas?|buen fin)\b/u', 'edit_products' ),
		'product-photos'  => array( 'Poner foto a %s', 'Dime cuáles de mis productos no tienen foto y ayúdame a ponérsela.', 55, '/\b(fotos?|imagen|imagenes)\b/u', 'edit_products' ),
		'product-texts'   => array( 'Escribir la descripción de %s', 'Escribe en borrador la descripción de mis productos que no la tienen, con lo que ya sabes de cada uno.', 50, '/\bdescripcion\w*\b/u', 'edit_products' ),
		'service-landing' => array( 'Crear una página de un servicio', 'Créame una página para uno de mis servicios, con lo que ofrezco y cómo contratarlo.', 70, '/\bservicios?\b|\blanding\b/u', 'edit_pages' ),
		'contact'         => array( 'Agregar una página de contacto o cotización', 'Créame una página para que mis clientes me contacten o me pidan una cotización.', 60, '/\b(contacto|cotiza\w*|formulario|whatsapp)\b/u', 'edit_pages' ),
		'new-post'        => array( 'Escribir una entrada nueva', 'Escríbeme en borrador una entrada nueva para mi blog sobre un tema que les interese a mis lectores.', 70, '/\b(escrib\w*|redact\w*|crea\w*|haz|hazme|nuev[oa]s?)\b.*\b(entradas?|articulos?|blog|notas?)\b/u', 'edit_posts' ),
		'old-posts'       => array( 'Mejorar mis entradas viejas', 'Revisa mis entradas más viejas y dime cuáles conviene actualizar y qué les cambiarías.', 60, '/\b(actualiz\w*|mejor\w*|renuev\w*|revis\w*)\b.*\b(entradas?|articulos?|notas?|blog)\b|\b(entradas?|articulos?|notas?)\b.*\b(viej[oa]s?|antigu[oa]s?|anteriores)\b/u', 'edit_posts' ),
		'seo'             => array( 'Mejorar cómo me encuentran en Google (%s)', 'Tengo %s que Google puede encontrar mejor. Dime cuáles son y qué les mejoro, empezando por los más importantes.', 62, '/\b(google|buscador\w*|posicion\w*|seo)\b/u', 'edit_posts' ),
		'expand'          => array( 'Ampliar mi sitio web', 'Quiero ampliar mi sitio web. Revisa qué páginas o secciones le faltan y proponme cuáles agregar.', 30, '/\bampli\w*\b.*\b(sitio|pagina|web)\b|\b(nueva|otra)s? paginas?\b|\b(agrega|agregar|agregale|anade|anadir|suma)\b (una |otra |mas )?(paginas?|seccion\w*)\b/u', 'edit_pages' ),
	);
	/** Lo de cada tipo de sitio, en su orden. */
	const KINDS = array(
		'store'    => array( 'first-products', 'sales', 'offer', 'product-photos', 'product-texts' ),
		'services' => array( 'service-landing', 'contact' ),
		'content'  => array( 'new-post', 'old-posts' ),
	);
	/** Lo del tipo que va primero sube un poco. */
	const PRIMARY_BONUS = 10;

	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 10, 3 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ), 10, 2 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_meta' ), 10, 3 );
		}
		add_action( 'activated_plugin', array( __CLASS__, 'on_plugin' ), 10, 2 );
		add_action( 'deactivated_plugin', array( __CLASS__, 'on_plugin' ), 10, 2 );
		add_action( 'update_option_active_plugins', array( __CLASS__, 'flush' ), 10, 0 );
		add_action( 'update_site_option_active_sitewide_plugins', array( __CLASS__, 'flush_network' ), 10, 0 );
		add_action( 'switch_theme', array( __CLASS__, 'flush' ), 10, 0 );
		add_action( 'updated_option', array( __CLASS__, 'on_option' ), 10, 1 );
		add_action( 'added_option', array( __CLASS__, 'on_option' ), 10, 1 );
	}

	/** Invalida lo guardado en este sitio: borra el transitorio y cambia la versión (un cálculo en curso ya no vale). */
	public static function flush() {
		delete_transient( self::TRANSIENT );
		update_option( self::GEN, self::stamp(), false );
	}

	/** En toda la red (un plugin activado o desactivado para la red): cada sitio lo nota por la versión de la red. */
	public static function flush_network() {
		if ( function_exists( 'update_site_option' ) ) {
			update_site_option( self::NETWORK, self::stamp() );
		}
		self::flush();
	}

	private static function stamp() {
		return sprintf( '%.6F', microtime( true ) ) . '-' . ( function_exists( 'wp_rand' ) ? wp_rand() : mt_rand() );
	}

	/** La versión vigente (la del sitio y la de la red). $fresh: sin la caché de opciones de esta petición. */
	public static function generation( $fresh = false ) {
		if ( $fresh && function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::GEN, 'options' );
		}
		$network = function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) ? (string) get_site_option( self::NETWORK, '' ) : '';
		return (string) get_option( self::GEN, '' ) . '|' . $network;
	}

	private static function counts( $post ) {
		return is_object( $post ) && in_array( (string) ( $post->post_type ?? '' ), self::TYPES, true );
	}

	/** Publicar, editar lo publicado, despublicarlo o mandarlo a la papelera. Un borrador que sigue en borrador, no. */
	public static function on_transition( $new_status, $old_status, $post = null ) {
		if ( self::counts( $post ) && ( 'publish' === $new_status || 'publish' === $old_status ) ) {
			self::flush();
		}
	}

	public static function on_delete( $id = 0, $post = null ) {
		$post = is_object( $post ) ? $post : ( function_exists( 'get_post' ) ? get_post( (int) $id ) : null );
		if ( self::counts( $post ) && 'publish' === ( $post->post_status ?? '' ) ) {
			self::flush();
		}
	}

	/** La foto o el SEO de algo publicado (WooCommerce guarda la imagen del producto sin save_post). */
	public static function on_meta( $meta_id = 0, $object_id = 0, $key = '' ) {
		if ( ! in_array( (string) $key, self::META, true ) || ! function_exists( 'get_post' ) ) {
			return;
		}
		$post = get_post( (int) $object_id );
		if ( self::counts( $post ) && 'publish' === ( $post->post_status ?? '' ) ) {
			self::flush();
		}
	}

	public static function on_plugin( $plugin = '', $network = false ) {
		if ( $network ) {
			self::flush_network();
		} else {
			self::flush();
		}
	}

	/** El perfil y lo hecho por «Crear mi sitio», y las páginas especiales de la tienda. */
	public static function on_option( $option ) {
		$option = (string) $option;
		if ( in_array( $option, array_merge( array( 'digitalisimo_ai_site_profile', 'digitalisimo_ai_site_build', 'show_on_front' ), self::SPECIAL_PAGES ), true ) ) {
			self::flush();
		}
	}

	/**
	 * Las sugerencias de esta persona en este sitio (lo que va en la configuración de la pantalla): las señales son del
	 * sitio (guardadas); los permisos y el historial, de la persona.
	 */
	public static function for_user( $user_id ) {
		$user_id = (int) $user_id;
		$current = $user_id === (int) get_current_user_id();
		$can     = function ( $cap ) use ( $user_id, $current ) {
			return $current ? current_user_can( $cap ) : ( function_exists( 'user_can' ) && user_can( $user_id, $cap ) );
		};
		$wizard = class_exists( 'Digitalisimo_AI_Site_Wizard' ) && $can( Digitalisimo_AI_Site_Wizard::CAP ) && $can( 'edit_pages' ) ? Digitalisimo_AI_Site_Wizard::url() : '';
		$list   = self::build( self::signals(), self::topics( $user_id ), array( 'wizard' => $wizard, 'can' => $can ) );
		return (array) apply_filters( 'digitalisimo_ai_assistant_suggestions', $list, $user_id );
	}

	/* ------------------------------------------------------------------ */
	/* Señales del sitio.                                                   */
	/* ------------------------------------------------------------------ */

	/** Las señales del sitio, del transitorio si es de la versión vigente. */
	public static function signals() {
		$gen    = self::generation();
		$cached = get_transient( self::TRANSIENT );
		if ( is_array( $cached ) && isset( $cached['pages'] ) && $gen === ( $cached['gen'] ?? null ) ) {
			return $cached;
		}
		$signals        = self::collect();
		$signals['gen'] = $gen;
		// Si algo invalidó mientras se contaba, este cálculo ya es viejo: se usa en esta carga, pero no se guarda.
		if ( self::generation( true ) === $gen ) {
			set_transient( self::TRANSIENT, $signals, self::TTL );
		}
		return $signals;
	}

	/** Cuenta lo del sitio: una consulta de conteos y, si aplica, una de productos y una del SEO; cada conteo con tope. */
	public static function collect() {
		global $wpdb;
		$s = array( 'pages' => 0, 'posts' => 0, 'products' => 0, 'contact' => false, 'no_image' => 0, 'no_text' => 0, 'store' => false, 'seo' => false, 'seo_todo' => 0, 'profile' => '', 'build' => '', 'expand' => false );

		$s['store'] = (bool) apply_filters( 'digitalisimo_ai_assistant_suggest_store', class_exists( 'WooCommerce', false ) || function_exists( 'WC' ) );
		$s['seo']   = (bool) apply_filters( 'digitalisimo_ai_assistant_suggest_seo', defined( 'DIGITALISIMO_INTEGRATIONS_VERSION' ) );

		// «Crear mi sitio»: su perfil (el tipo de sitio) y lo que hizo (en borrador o publicado).
		if ( class_exists( 'Digitalisimo_AI_Site_Profile' ) ) {
			$profile = Digitalisimo_AI_Site_Profile::get();
			if ( '' !== (string) ( $profile['giro'] ?? '' ) || '' !== (string) ( $profile['site_type'] ?? '' ) ) {
				$type         = Digitalisimo_AI_Site_Profile::site_type( $profile );
				$s['profile'] = 'store' === $type ? 'store' : ( 'blog' === (string) ( $profile['giro'] ?? '' ) ? 'content' : 'services' );
			}
			$build       = get_option( 'digitalisimo_ai_site_build', array() );
			$s['build']  = is_array( $build ) ? (string) ( $build['status'] ?? '' ) : '';
			$s['expand'] = 'published' === $s['build'] && '' !== Digitalisimo_AI_Site_Profile::next_level( Digitalisimo_AI_Site_Profile::level( $profile ) );
		}

		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_row' ) ) {
			return $s;
		}
		$special = array( 0 );
		foreach ( self::SPECIAL_PAGES as $option ) {
			$special[] = (int) get_option( $option, 0 );
		}
		$special = implode( ',', array_unique( array_map( 'intval', $special ) ) );
		$samples = "'" . implode( "','", self::SAMPLES ) . "'";
		$types   = "'" . implode( "','", self::TYPES ) . "'";
		$top     = (int) self::LIMIT + 1;
		$own     = "p.post_status = 'publish' AND p.ID NOT IN ({$special}) AND p.post_name NOT IN ({$samples})";
		// Cada conteo se detiene en LIMIT + 1: un sitio con miles de productos cuesta lo mismo que uno con cincuenta.
		$capped = function ( $from_where, $limit = 0 ) use ( $top ) {
			return "(SELECT COUNT(*) FROM (SELECT 1 FROM {$from_where} LIMIT " . ( $limit ? (int) $limit : $top ) . ') AS c)';
		};
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- sólo constantes y enteros.
		$row = $wpdb->get_row(
			'SELECT ' . $capped( "{$wpdb->posts} p WHERE p.post_type = 'page' AND {$own}" ) . ' AS pages, '
			. $capped( "{$wpdb->posts} p WHERE p.post_type = 'post' AND {$own}" ) . ' AS posts, '
			. $capped( "{$wpdb->posts} p WHERE p.post_type = 'product' AND {$own}" ) . ' AS products, '
			. $capped( "{$wpdb->posts} p WHERE p.post_type = 'page' AND {$own} AND (p.post_name LIKE 'contact%' OR p.post_name LIKE 'cotiza%' OR p.post_name LIKE 'presupuesto%')", 1 ) . ' AS contact'
		);
		if ( is_object( $row ) ) {
			$s['pages']    = (int) ( $row->pages ?? 0 );
			$s['posts']    = (int) ( $row->posts ?? 0 );
			$s['products'] = (int) ( $row->products ?? 0 );
			$s['contact']  = (int) ( $row->contact ?? 0 ) > 0;
		}
		if ( $s['store'] && $s['products'] > 0 ) {
			$row = $wpdb->get_row(
				'SELECT ' . $capped( "{$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} t ON (t.post_id = p.ID AND t.meta_key = '_thumbnail_id') WHERE p.post_type = 'product' AND p.post_status = 'publish' AND (t.meta_value IS NULL OR t.meta_value IN ('', '0'))" ) . ' AS no_image, '
				. $capped( "{$wpdb->posts} p WHERE p.post_type = 'product' AND p.post_status = 'publish' AND p.post_content = '' AND p.post_excerpt = ''" ) . ' AS no_text'
			);
			if ( is_object( $row ) ) {
				$s['no_image'] = (int) ( $row->no_image ?? 0 );
				$s['no_text']  = (int) ( $row->no_text ?? 0 );
			}
		}
		// Lo que DIGITALÍSIMO SEO marca: puntuación por debajo de 50 o sin palabra clave (sus filtros «low_score» y «no_keyword»).
		if ( $s['seo'] && $s['pages'] + $s['posts'] + $s['products'] > 0 ) {
			$row = $wpdb->get_row(
				'SELECT ' . $capped( "{$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} sc ON (sc.post_id = p.ID AND sc.meta_key = 'digitalisimo_seo_score') LEFT JOIN {$wpdb->postmeta} kw ON (kw.post_id = p.ID AND kw.meta_key = 'digitalisimo_seo_keywords') WHERE p.post_type IN ({$types}) AND {$own} AND ((sc.meta_value IS NOT NULL AND sc.meta_value <> '' AND CAST(sc.meta_value AS DECIMAL(6,2)) < 50) OR kw.meta_value IS NULL OR kw.meta_value = '') GROUP BY p.ID" ) . ' AS todo'
			);
			$s['seo_todo'] = is_object( $row ) ? (int) ( $row->todo ?? 0 ) : 0;
		}
		// phpcs:enable
		return $s;
	}

	/** El título como se compara con las palabras de CATALOG: minúsculas y sin acentos («posición» = «posicion»). */
	public static function plain( $text ) {
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
		return function_exists( 'remove_accents' ) ? remove_accents( $text ) : strtr( $text, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n' ) );
	}

	/**
	 * Cuántas de las conversaciones recientes de la persona tocan cada sugerencia (por su título, la primera frase que
	 * escribió). En su propio transitorio: cambia despacio.
	 */
	public static function topics( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || ! class_exists( 'Digitalisimo_AI_Assistant_History' ) || ! function_exists( 'get_posts' ) ) {
			return array();
		}
		$key    = self::TOPICS . $user_id;
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$posts  = get_posts( array( 'post_type' => Digitalisimo_AI_Assistant_History::TYPE, 'post_status' => 'private', 'author' => $user_id, 'orderby' => 'modified', 'order' => 'DESC', 'posts_per_page' => self::HISTORY, 'no_found_rows' => true, 'update_post_term_cache' => false, 'update_post_meta_cache' => false, 'suppress_filters' => true ) );
		$topics = array();
		foreach ( (array) $posts as $post ) {
			if ( (int) ( $post->post_author ?? 0 ) !== $user_id ) {
				continue;
			}
			$title = self::plain( $post->post_title ?? '' );
			foreach ( self::CATALOG as $id => $item ) {
				if ( preg_match( $item[3], $title ) ) {
					$topics[ $id ] = ( $topics[ $id ] ?? 0 ) + 1;
				}
			}
		}
		set_transient( $key, $topics, self::TTL );
		return $topics;
	}

	/* ------------------------------------------------------------------ */
	/* La lista.                                                            */
	/* ------------------------------------------------------------------ */

	/** Prácticamente vacío: nada publicado propio (las páginas de ejemplo, de la tienda y de privacidad no cuentan). */
	public static function empty_site( array $s ) {
		return 0 === (int) $s['pages'] + (int) $s['posts'] + (int) $s['products'];
	}

	/**
	 * Los tipos del sitio, el que va primero al principio. Se combinan: una tienda con productos es tienda aunque el
	 * perfil diga otra cosa; un sitio con muchas entradas es también de contenido; servicios si el perfil lo dice o si
	 * no es otra cosa.
	 */
	public static function kinds( array $s ) {
		$profile  = (string) ( $s['profile'] ?? '' );
		$posts    = (int) $s['posts'];
		$products = (int) $s['products'];
		$woo      = ! empty( $s['store'] );
		$store    = ( $woo && $products > 0 ) || ( 'store' === $profile && ( $woo || $products > 0 ) ) || ( $woo && '' === $profile && self::empty_site( $s ) );
		$content  = 'content' === $profile || $posts >= 10 || ( $posts >= 3 && $posts > (int) $s['pages'] );
		$services = 'services' === $profile || ( ! $store && ! $content );
		$all      = array_keys( array_filter( array( 'store' => $store, 'services' => $services, 'content' => $content ) ) );
		if ( in_array( $profile, $all, true ) ) {
			$first = $profile;
		} elseif ( $store && $content ) {
			$first = $posts >= $products ? 'content' : 'store';
		} else {
			$first = $all ? $all[0] : 'services';
		}
		return array_values( array_unique( array_merge( array( $first ), $all ) ) );
	}

	/** «3 productos», «1 producto», «más de 50 productos». */
	private static function amount( $n, $one, $many ) {
		$n = (int) $n;
		if ( $n > self::LIMIT ) {
			return 'más de ' . self::LIMIT . ' ' . $many;
		}
		return 1 === $n ? '1 ' . $one : $n . ' ' . $many;
	}

	/**
	 * La lista (pura): las que aplican y la persona puede usar, ordenadas por prioridad más lo que pide la persona, con
	 * «Ampliar» en un sitio ya hecho (nunca arriba del todo) y como mucho MAX. $topics: id => conversaciones que lo
	 * pidieron. $ctx['wizard']: la dirección de «Crear mi sitio» si la persona puede usarla; $ctx['can']: el permiso.
	 */
	public static function build( array $s, array $topics = array(), array $ctx = array() ) {
		$wizard = (string) ( $ctx['wizard'] ?? '' );
		$can    = isset( $ctx['can'] ) && is_callable( $ctx['can'] ) ? $ctx['can'] : function () {
			return true;
		};
		$kinds  = self::kinds( $s );
		$pick   = array();
		if ( self::empty_site( $s ) ) {
			// Sólo quien puede usar «Crear mi sitio»; para los demás, lo del tipo de sitio.
			if ( '' !== $wizard ) {
				$half                = in_array( $s['build'] ?? '', array( 'building', 'ready' ), true );
				$pick['create-site'] = array( 'label' => $half ? 'Terminar mi sitio' : self::CATALOG['create-site'][0], 'url' => $wizard );
			}
		} else {
			$pick['expand'] = ! empty( $s['expand'] ) && '' !== $wizard ? array( 'url' => $wizard ) : array(); // Su «Ampliar sitio web».
		}
		foreach ( $kinds as $i => $kind ) {
			foreach ( self::KINDS[ $kind ] as $id ) {
				$item = array( 'bonus' => 0 === $i ? self::PRIMARY_BONUS : 0 );
				if ( 'first-products' === $id && (int) $s['products'] > 0 ) {
					continue;
				}
				if ( in_array( $id, array( 'sales', 'offer', 'product-photos', 'product-texts' ), true ) && (int) $s['products'] <= 0 ) {
					continue;
				}
				if ( 'product-photos' === $id || 'product-texts' === $id ) {
					$n = (int) $s[ 'product-photos' === $id ? 'no_image' : 'no_text' ];
					if ( $n <= 0 ) {
						continue;
					}
					$item['label'] = sprintf( self::CATALOG[ $id ][0], self::amount( $n, 'producto', 'productos' ) );
				}
				if ( 'contact' === $id && ! empty( $s['contact'] ) ) {
					continue;
				}
				if ( 'old-posts' === $id && (int) $s['posts'] < 3 ) {
					continue;
				}
				$pick[ $id ] = $item;
			}
		}
		if ( ! empty( $s['seo'] ) && (int) $s['seo_todo'] > 0 ) {
			// «páginas», «entradas» o «productos» si es un solo tipo; «contenidos» si se mezclan.
			$present = array_keys( array_filter( array( 'page' => (int) $s['pages'] > 0, 'post' => (int) $s['posts'] > 0, 'product' => (int) $s['products'] > 0 ) ) );
			$words   = 1 === count( $present ) ? array( 'page' => array( 'página', 'páginas' ), 'post' => array( 'entrada', 'entradas' ), 'product' => array( 'producto', 'productos' ) )[ $present[0] ] : array( 'contenido', 'contenidos' );
			$amount  = self::amount( $s['seo_todo'], $words[0], $words[1] );
			$pick['seo'] = array( 'label' => sprintf( self::CATALOG['seo'][0], $amount ), 'prompt' => sprintf( self::CATALOG['seo'][1], $amount ) );
		}

		$list = array();
		foreach ( $pick as $id => $item ) {
			$base = self::CATALOG[ $id ];
			// Un enlace sólo llega si la persona puede usar «Crear mi sitio» ($ctx['wizard']); lo demás, con su permiso.
			if ( empty( $item['url'] ) && ! $can( $base[4] ) ) {
				continue;
			}
			$entry = array( 'id' => $id, 'label' => (string) ( $item['label'] ?? $base[0] ) );
			if ( ! empty( $item['url'] ) ) {
				$entry['url'] = (string) $item['url'];
			} else {
				$entry['prompt'] = (string) ( $item['prompt'] ?? $base[1] );
			}
			$score  = (int) $base[2] + (int) ( $item['bonus'] ?? 0 ) + min( 3, (int) ( $topics[ $id ] ?? 0 ) ) * 15;
			$list[] = array( 'entry' => $entry, 'score' => $score, 'order' => count( $list ) );
		}
		usort(
			$list,
			function ( $a, $b ) {
				return $b['score'] - $a['score'] ?: $a['order'] - $b['order'];
			}
		);
		// En un sitio ya hecho «Ampliar» siempre tiene su lugar (en vez de «Crear mi sitio desde cero»), pero nunca arriba
		// del todo: al final, o segundo si la persona lo pide mucho.
		$expand = null;
		$others = array();
		foreach ( $list as $row ) {
			if ( 'expand' === $row['entry']['id'] ) {
				$expand = $row;
			} else {
				$others[] = $row['entry'];
			}
		}
		if ( null === $expand ) {
			return array_slice( $others, 0, self::MAX );
		}
		$others = array_slice( $others, 0, self::MAX - 1 );
		$at     = $others && ! empty( $topics['expand'] ) ? 1 : count( $others );
		array_splice( $others, $at, 0, array( $expand['entry'] ) );
		return $others;
	}
}
