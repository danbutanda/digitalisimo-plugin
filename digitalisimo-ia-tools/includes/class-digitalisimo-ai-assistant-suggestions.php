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
 * - Tipo: el perfil de «Crear mi sitio» si existe (su giro y su tipo de sitio); si no, señales de WordPress. Tienda
 *   (WooCommerce con productos): ventas y pedidos, oferta de un producto, productos sin foto o sin descripción; sin
 *   productos, «Subir mis primeros productos». Servicios o empresa: landing de un servicio y página de contacto o
 *   cotización (si no la tiene). Blog o contenido: una entrada nueva y mejorar las viejas.
 * - Uso: con DIGITALÍSIMO SEO activo y contenido con puntuación baja o sin palabra clave, «Mejorar cómo me encuentran en
 *   Google» con el número; lo que más pide la persona en su historial sube de prioridad.
 * - Como mucho MAX, sin repetir, cada una con su texto y su pedido en lenguaje llano.
 * - Barato: las señales del sitio (como mucho tres consultas) se guardan TTL segundos en un transitorio del sitio que se
 *   borra al guardar, publicar o borrar contenido o productos, al activar o desactivar un plugin y al cambiar el perfil o
 *   lo hecho por «Crear mi sitio»; los temas que pide cada persona, en otro transitorio suyo.
 */
final class Digitalisimo_AI_Assistant_Suggestions {
	const TRANSIENT = 'digitalisimo_ai_assistant_suggest';
	const TOPICS    = 'digitalisimo_ai_assistant_suggest_u';
	const TTL       = 21600;
	const MAX       = 4;
	/** Conversaciones recientes que se miran para saber qué pide más la persona (sólo sus títulos). */
	const HISTORY = 30;
	/** Los tipos de contenido que cuentan. */
	const TYPES = array( 'page', 'post', 'product' );
	/** Las páginas y entradas de ejemplo de WordPress (inglés y español). */
	const SAMPLES = array( 'sample-page', 'pagina-ejemplo', 'pagina-de-ejemplo', 'hello-world', 'hola-mundo' );
	/** Las páginas que crea la tienda o WordPress solos. */
	const SPECIAL_PAGES = array( 'wp_page_for_privacy_policy', 'woocommerce_shop_page_id', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id', 'woocommerce_terms_page_id', 'woocommerce_refund_returns_page_id' );

	/**
	 * Lo que se puede sugerir: [ texto, pedido, prioridad, palabras de los pedidos de la persona que lo suben ]. El
	 * pedido llena el cuadro (la persona lo revisa y lo envía); nada se hace solo.
	 */
	const CATALOG = array(
		'first-products'  => array( 'Subir mis primeros productos', 'Quiero subir mis primeros productos a mi tienda. Dime qué necesitas de cada uno y prepáralos en borrador.', 90, '/producto|cat[aá]logo|tienda/' ),
		'sales'           => array( 'Ver mis ventas y pedidos', '¿Cómo van mis ventas y pedidos de esta semana?', 70, '/venta|pedido|vend[ií]|ingreso/' ),
		'offer'           => array( 'Crear una oferta de un producto', 'Créame una landing con una oferta de uno de mis productos.', 65, '/oferta|promoci|descuento|landing|rebaja/' ),
		'product-photos'  => array( 'Poner foto a %s', 'Dime cuáles de mis productos no tienen foto y ayúdame a ponérsela.', 55, '/foto|imagen/' ),
		'product-texts'   => array( 'Escribir la descripción de %s', 'Escribe en borrador la descripción de mis productos que no la tienen, con lo que ya sabes de cada uno.', 50, '/descripci/' ),
		'service-landing' => array( 'Crear una página de un servicio', 'Créame una landing para uno de mis servicios.', 70, '/servicio|landing|oferta|promoci/' ),
		'contact'         => array( 'Agregar una página de contacto o cotización', 'Créame una página para que mis clientes me contacten o me pidan una cotización.', 60, '/contacto|cotiza|formulario|whatsapp/' ),
		'new-post'        => array( 'Escribir una entrada nueva', 'Escríbeme en borrador una entrada nueva para mi blog sobre un tema que les interese a mis lectores.', 70, '/entrada|art[ií]culo|blog|nota|escrib/' ),
		'old-posts'       => array( 'Mejorar mis entradas viejas', 'Revisa mis entradas más viejas y dime cuáles conviene actualizar y qué les cambiarías.', 60, '/actualiz|viej|antigu|mejora/' ),
		'seo'             => array( 'Mejorar cómo me encuentran en Google (%s)', 'Tengo %s que Google puede encontrar mejor. Dime cuáles son y qué les mejoro, empezando por las más importantes.', 62, '/google|buscador|posicion|seo/' ),
		'expand'          => array( 'Ampliar mi sitio web', 'Quiero ampliar mi sitio web. Revisa qué páginas o secciones le faltan y proponme cuáles agregar.', 30, '/ampli|agrega|nueva p[aá]gina|secci[oó]n/' ),
	);

	public static function init() {
		foreach ( array( 'save_post', 'deleted_post', 'trashed_post', 'untrashed_post' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_post' ), 10, 1 );
		}
		foreach ( array( 'activated_plugin', 'deactivated_plugin', 'switch_theme' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush' ), 10, 0 );
		}
		add_action( 'updated_option', array( __CLASS__, 'on_option' ), 10, 1 );
		add_action( 'added_option', array( __CLASS__, 'on_option' ), 10, 1 );
	}

	public static function flush() {
		delete_transient( self::TRANSIENT );
	}

	/** Contenido, productos o su papelera: sí. Revisiones, conversaciones del Asistente y demás tipos internos: no. */
	public static function on_post( $id = 0 ) {
		$post = is_numeric( $id ) && (int) $id > 0 && function_exists( 'get_post' ) ? get_post( (int) $id ) : null;
		if ( $post && in_array( (string) ( $post->post_type ?? '' ), self::TYPES, true ) ) {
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

	/** Las sugerencias de esta persona en este sitio (lo que va en la configuración de la pantalla). */
	public static function for_user( $user_id ) {
		$user_id = (int) $user_id;
		$admin   = class_exists( 'Digitalisimo_AI_Site_Wizard' ) && Digitalisimo_AI_Site_Wizard::can();
		$list    = self::build( self::signals(), self::topics( $user_id ), array( 'wizard' => $admin ? Digitalisimo_AI_Site_Wizard::url() : '' ) );
		return (array) apply_filters( 'digitalisimo_ai_assistant_suggestions', $list, $user_id );
	}

	/* ------------------------------------------------------------------ */
	/* Señales del sitio.                                                   */
	/* ------------------------------------------------------------------ */

	/** Las señales del sitio, del transitorio si está (se borra al cambiar contenido o productos). */
	public static function signals() {
		$cached = get_transient( self::TRANSIENT );
		if ( is_array( $cached ) && isset( $cached['pages'] ) ) {
			return $cached;
		}
		$signals = self::collect();
		set_transient( self::TRANSIENT, $signals, self::TTL );
		return $signals;
	}

	/** Cuenta lo del sitio: una consulta de conteos y, si aplica, una de productos y una del SEO. */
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
			$build      = get_option( 'digitalisimo_ai_site_build', array() );
			$s['build'] = is_array( $build ) ? (string) ( $build['status'] ?? '' ) : '';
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
		$own     = "p.post_status = 'publish' AND p.ID NOT IN ({$special}) AND p.post_name NOT IN ({$samples})";
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- sólo constantes y enteros.
		$row = $wpdb->get_row( "SELECT SUM(p.post_type = 'page') AS pages, SUM(p.post_type = 'post') AS posts, SUM(p.post_type = 'product') AS products, SUM(p.post_type = 'page' AND (p.post_name LIKE 'contact%' OR p.post_name LIKE 'cotiza%' OR p.post_name LIKE 'presupuesto%')) AS contact FROM {$wpdb->posts} p WHERE p.post_type IN ({$types}) AND {$own}" );
		if ( is_object( $row ) ) {
			$s['pages']    = (int) ( $row->pages ?? 0 );
			$s['posts']    = (int) ( $row->posts ?? 0 );
			$s['products'] = $s['store'] ? (int) ( $row->products ?? 0 ) : 0;
			$s['contact']  = (int) ( $row->contact ?? 0 ) > 0;
		}
		if ( $s['store'] && $s['products'] > 0 ) {
			$row = $wpdb->get_row( "SELECT SUM(t.meta_value IS NULL OR t.meta_value IN ('', '0')) AS no_image, SUM(TRIM(p.post_content) = '' AND TRIM(p.post_excerpt) = '') AS no_text FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} t ON (t.post_id = p.ID AND t.meta_key = '_thumbnail_id') WHERE p.post_type = 'product' AND p.post_status = 'publish'" );
			if ( is_object( $row ) ) {
				$s['no_image'] = (int) ( $row->no_image ?? 0 );
				$s['no_text']  = (int) ( $row->no_text ?? 0 );
			}
		}
		// Lo que DIGITALÍSIMO SEO marca: puntuación por debajo de 50 o sin palabra clave (sus filtros «low_score» y «no_keyword»).
		if ( $s['seo'] && $s['pages'] + $s['posts'] + $s['products'] > 0 ) {
			$row = $wpdb->get_row( "SELECT COUNT(DISTINCT p.ID) AS todo FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} sc ON (sc.post_id = p.ID AND sc.meta_key = 'digitalisimo_seo_score') LEFT JOIN {$wpdb->postmeta} kw ON (kw.post_id = p.ID AND kw.meta_key = 'digitalisimo_seo_keywords') WHERE p.post_type IN ({$types}) AND {$own} AND ((sc.meta_value IS NOT NULL AND sc.meta_value <> '' AND CAST(sc.meta_value AS DECIMAL(6,2)) < 50) OR kw.meta_value IS NULL OR kw.meta_value = '')" );
			$s['seo_todo'] = is_object( $row ) ? (int) ( $row->todo ?? 0 ) : 0;
		}
		// phpcs:enable
		return $s;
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
			$title = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $post->post_title, 'UTF-8' ) : strtolower( (string) $post->post_title );
			foreach ( self::CATALOG as $id => $item ) {
				if ( preg_match( $item[3] . 'u', $title ) ) {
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

	/** El tipo de sitio: el del perfil de «Crear mi sitio» o, sin él, el que dicen sus contenidos. */
	public static function kind( array $s ) {
		if ( 'store' === ( $s['profile'] ?? '' ) ) {
			return ! empty( $s['store'] ) || (int) ( $s['products'] ?? 0 ) > 0 ? 'store' : 'services';
		}
		if ( in_array( $s['profile'] ?? '', array( 'content', 'services' ), true ) ) {
			return $s['profile'];
		}
		if ( ! empty( $s['store'] ) && ( (int) $s['products'] > 0 || self::empty_site( $s ) ) ) {
			return 'store';
		}
		return (int) $s['posts'] >= 3 && (int) $s['posts'] > (int) $s['pages'] ? 'content' : 'services';
	}

	/** Prácticamente vacío: nada publicado propio (las páginas de ejemplo, de la tienda y de privacidad no cuentan). */
	public static function empty_site( array $s ) {
		return 0 === (int) $s['pages'] + (int) $s['posts'] + (int) $s['products'];
	}

	/**
	 * La lista (pura): las que aplican, ordenadas por prioridad más lo que pide la persona, con «Ampliar» en un sitio ya
	 * hecho (nunca arriba del todo) y como mucho MAX. $topics: id => conversaciones que lo pidieron. $ctx['wizard']: la dirección de «Crear mi
	 * sitio» si la persona puede usarla.
	 */
	public static function build( array $s, array $topics = array(), array $ctx = array() ) {
		$wizard = (string) ( $ctx['wizard'] ?? '' );
		$kind   = self::kind( $s );
		$pick   = array();
		$count  = function ( $n, $one, $many ) {
			return 1 === (int) $n ? '1 ' . $one : (int) $n . ' ' . $many;
		};
		if ( self::empty_site( $s ) ) {
			// Sólo quien administra el sitio usa «Crear mi sitio»; para los demás, lo del tipo de sitio.
			if ( '' !== $wizard ) {
				$half          = in_array( $s['build'] ?? '', array( 'building', 'ready' ), true );
				$pick['create-site'] = array( 'label' => $half ? 'Terminar mi sitio' : 'Crear mi sitio desde cero', 'url' => $wizard, 'score' => 1000 );
			}
		} else {
			$pick['expand'] = array();
			if ( ! empty( $s['expand'] ) && '' !== $wizard ) {
				$pick['expand']['url'] = $wizard; // La pantalla de «Crear mi sitio» con su «Ampliar sitio web».
			}
		}
		if ( 'store' === $kind ) {
			if ( (int) $s['products'] > 0 ) {
				$pick['sales'] = array();
				$pick['offer'] = array();
				if ( (int) $s['no_image'] > 0 ) {
					$pick['product-photos'] = array( 'label' => sprintf( self::CATALOG['product-photos'][0], $count( $s['no_image'], 'producto', 'productos' ) ) );
				}
				if ( (int) $s['no_text'] > 0 ) {
					$pick['product-texts'] = array( 'label' => sprintf( self::CATALOG['product-texts'][0], $count( $s['no_text'], 'producto', 'productos' ) ) );
				}
			} else {
				$pick['first-products'] = array();
			}
		} elseif ( 'content' === $kind ) {
			$pick['new-post'] = array();
			if ( (int) $s['posts'] >= 3 ) {
				$pick['old-posts'] = array();
			}
		} else {
			$pick['service-landing'] = array();
			if ( empty( $s['contact'] ) ) {
				$pick['contact'] = array();
			}
		}
		if ( ! empty( $s['seo'] ) && (int) $s['seo_todo'] > 0 ) {
			$pages       = $count( $s['seo_todo'], 'página', 'páginas' );
			$pick['seo'] = array( 'label' => sprintf( self::CATALOG['seo'][0], $pages ), 'prompt' => sprintf( self::CATALOG['seo'][1], 1 === (int) $s['seo_todo'] ? '1 página' : $pages ) );
		}

		$list = array();
		foreach ( $pick as $id => $item ) {
			$base  = self::CATALOG[ $id ] ?? array( '', '', 0, '' );
			$boost = min( 3, (int) ( $topics[ $id ] ?? 0 ) ) * 15;
			$entry = array( 'id' => $id, 'label' => (string) ( $item['label'] ?? $base[0] ) );
			if ( ! empty( $item['url'] ) ) {
				$entry['url'] = (string) $item['url'];
			} else {
				$entry['prompt'] = (string) ( $item['prompt'] ?? $base[1] );
			}
			$list[] = array( 'entry' => $entry, 'score' => (int) ( $item['score'] ?? $base[2] ) + $boost, 'order' => count( $list ) );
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
