<?php
defined( 'ABSPATH' ) || exit;

/**
 * Construye el sitio desde cero con el perfil del negocio (docs/ASSISTANT.md, «Sitio desde cero») y guarda el
 * registro de lo creado para que el Asistente lo corrija sin rehacer todo.
 *
 * - Todo nace en borrador: las páginas (Elementor con los widgets de DIGITALÍSIMO Elements, o bloques sin él), la
 *   cabecera y el pie (plantillas del constructor de temas, en borrador con la condición «todo el sitio») y el menú
 *   (sin ubicación). Lo que es del sitio entero (nombre, logo, colores y tipografías del kit, portada, ubicaciones del
 *   menú, DIGITALÍSIMO SEO, lo básico de WooCommerce) queda anotado y se aplica al «Publicar todo» (publish()), con una
 *   copia de lo anterior en el registro. Mientras tanto la vista previa de esos borradores ya se ve con su cabecera, su
 *   pie y sus colores (preview_*()).
 * - Por pasos (como un importador por lotes): textos, cabecera, pie, una página por paso y el menú; cada paso es una
 *   petición corta y el avance se ve en la pantalla.
 * - Registro: opción del sitio `digitalisimo_ai_site_build` (sin carga automática): páginas por clave con su número,
 *   cabecera, pie, menú, imágenes elegidas por pieza, textos, si se usó la IA, estado y la copia de lo anterior.
 * - Cada página lleva la marca del Asistente (Tools::DRAFT_META con la persona) y su huella (Tools::stamp()): el
 *   Asistente la puede corregir sin tarjeta mientras siga en borrador y sin cambios a mano.
 */
final class Digitalisimo_AI_Site_Builder {
	const OPTION    = 'digitalisimo_ai_site_build';
	const PAGE_META = '_digitalisimo_ai_site';
	const LOCK      = 'site-build';

	/** Las consultas a la IA de una creación o ampliación: lo más que se paga, y lo que se dice antes de empezar. */
	const MAX_CALLS = 2;

	/** Los textos que se pueden cambiar en cada página (corrección «cambia el título del inicio»). */
	const FIELDS = array(
		'inicio'    => array( 'titulo', 'subtitulo', 'boton', 'eyebrow', 'intro_titulo', 'intro', 'beneficios_titulo', 'servicios_titulo', 'servicios_intro', 'proceso_titulo', 'galeria_titulo', 'cta_titulo', 'cta_texto' ),
		'nosotros'  => array( 'titulo', 'texto', 'valores_titulo' ),
		'servicios' => array( 'titulo', 'intro' ),
		'tienda'    => array( 'titulo', 'intro' ),
		'precios'   => array( 'titulo', 'intro' ),
		'galeria'   => array( 'titulo', 'intro' ),
		'citas'     => array( 'titulo', 'intro' ),
		'preguntas' => array( 'titulo' ),
		'contacto'  => array( 'titulo', 'intro' ),
	);

	/** Los textos que se pueden cambiar en una página (las de cada servicio: título e introducción). */
	public static function fields( $page ) {
		return self::FIELDS[ $page ] ?? ( 0 === strpos( (string) $page, 'servicio-' ) ? array( 'titulo', 'intro' ) : array() );
	}

	public static function get( $fresh = false ) {
		if ( $fresh && function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::OPTION, 'options' ); // Bajo el candado: lo que otra petición acaba de guardar.
		}
		$r = get_option( self::OPTION, array() );
		return is_array( $r ) ? $r : array();
	}

	private static function put( array $r ) {
		update_option( self::OPTION, $r, false );
	}

	public static function elementor() {
		return defined( 'ELEMENTOR_VERSION' ) || class_exists( '\Elementor\Plugin', false );
	}

	public static function woo() {
		return class_exists( 'WooCommerce', false ) || function_exists( 'WC' );
	}

	/* ------------------------------------------------------------------ */
	/* Costo.                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Lo que costaría escribir los textos con la IA (una llamada al modelo fijo): tokens estimados × precio del modelo
	 * en «Uso de IA». `max_usd` es lo más que puede costar (si la respuesta llega cortada, una segunda llamada pide lo que
	 * falta). `available` dice si hay IA y cupo; sin IA el sitio se construye igual con los textos de base.
	 */
	public static function estimate( array $profile ) {
		$tokens    = Digitalisimo_AI_Site_Texts::estimate_tokens( $profile );
		$fixed     = class_exists( 'Digitalisimo_AI_Assistant_Model' ) ? Digitalisimo_AI_Assistant_Model::fixed() : array( 'model' => '' );
		$available = class_exists( 'Digitalisimo_AI_Assistant_Model' ) && (bool) Digitalisimo_AI_Assistant_Model::targets();
		$usd       = 0.0;
		$top       = 0.0;
		$known     = false;
		if ( class_exists( 'Digitalisimo_AI_Usage_Prices' ) ) {
			$price = Digitalisimo_AI_Usage_Prices::find( (string) $fixed['model'] );
			if ( is_array( $price ) ) {
				$usd   = (float) Digitalisimo_AI_Usage_Prices::cost( $price, array( 'input' => $tokens['input'], 'output' => $tokens['output'], 'cache_read' => 0, 'cache_write' => 0 ) );
				$known = $usd > 0;
				// Lo más que puede costar: la consulta y la que pide lo que faltó, las dos hasta su tope de salida.
				$top   = (float) Digitalisimo_AI_Usage_Prices::cost( $price, array( 'input' => 2 * $tokens['input'], 'output' => $tokens['max_output'], 'cache_read' => 0, 'cache_write' => 0 ) );
			}
		}
		// Margen: se muestra hacia arriba (50 % más que lo estimado) para no quedarse corto.
		$usd  = round( $usd * 1.5, 4 );
		$top  = round( max( $usd, $top ), 4 );
		$rate = class_exists( 'Digitalisimo_AI_Usage' ) ? (float) Digitalisimo_AI_Usage::mxn_rate() : 0.0;
		return array(
			'available' => $available,
			'calls'     => 1,
			'max_calls' => self::MAX_CALLS,
			'max_usd'   => $top,
			'max_text'  => $known ? self::cost_text( $top, $rate ) : '',
			'input'     => $tokens['input'],
			'output'    => $tokens['output'],
			'usd'       => $usd,
			'known'     => $known,
			'mxn'       => $rate > 0 ? round( $usd * $rate, 2 ) : 0,
			// Sin precio conocido no se adivina (regla D-0060: si no se sabe el costo, se dice).
			'text'      => $known ? self::cost_text( $usd, $rate ) : 'un costo que no puedo calcular ahora (el precio de la IA de este sitio no está registrado)',
		);
	}

	public static function cost_text( $usd, $rate ) {
		$usd = (float) $usd;
		if ( $usd <= 0 ) {
			return 'menos de un centavo de dólar';
		}
		$text = $usd < 0.01 ? 'menos de un centavo de dólar' : 'unos ' . number_format( $usd, 2 ) . ' US$';
		if ( $rate > 0 ) {
			$mxn   = $usd * $rate;
			$text .= $mxn < 0.1 ? ' (menos de 10 centavos de peso)' : ' (unos $' . number_format( $mxn, 2 ) . ' MXN)';
		}
		return $text;
	}

	/* ------------------------------------------------------------------ */
	/* Construir por pasos.                                                 */
	/* ------------------------------------------------------------------ */

	/** Lo que tarda como mucho un paso: la espera del modelo y lo que se guarda después. */
	private static function step_time() {
		return ( class_exists( 'Digitalisimo_AI_Assistant_Model' ) ? Digitalisimo_AI_Assistant_Model::TIMEOUT : 300 ) + 120;
	}

	private static function lock( $ttl ) {
		return class_exists( 'Digitalisimo_AI_Assistant_Guard' ) ? Digitalisimo_AI_Assistant_Guard::lock( self::LOCK, $ttl ) : true;
	}

	private static function unlock( $lock ) {
		if ( is_string( $lock ) && class_exists( 'Digitalisimo_AI_Assistant_Guard' ) ) {
			Digitalisimo_AI_Assistant_Guard::unlock( $lock );
		}
	}

	/**
	 * Empieza (o rehace mientras siga en borrador) la construcción. Un segundo «Crear» nunca paga otra creación: con un
	 * paso en curso (la IA escribiendo, aunque el hosting ya haya cortado la espera del navegador) contesta que está
	 * ocupado, y si la creación quedó a medias con los mismos datos, sigue donde iba.
	 */
	public static function start( $ai ) {
		$lock = self::lock( 60 );
		if ( ! $lock ) {
			return new WP_Error( 'digitalisimo_site_busy', 'Tu sitio ya se está creando: espera un momento, sigue solo.', array( 'status' => 409 ) );
		}
		try {
			return self::begin( $ai );
		} finally {
			self::unlock( $lock );
		}
	}

	/**
	 * Guarda los datos de la pantalla. Con una creación en curso (o publicando) no: las páginas ya escritas saldrían con unos
	 * datos y las demás con otros. El candado evita además que un paso empiece mientras se guardan.
	 */
	public static function save_profile( array $input ) {
		$lock = self::lock( 60 );
		try {
			if ( ! $lock || 'building' === ( self::get( true )['status'] ?? '' ) ) {
				return new WP_Error( 'digitalisimo_site_busy', 'Tu sitio se está creando o publicando en este momento, así que estos cambios no se guardaron. Podrás hacerlos cuando termine.', array( 'status' => 409 ) );
			}
			return Digitalisimo_AI_Site_Profile::save( $input );
		} finally {
			self::unlock( $lock );
		}
	}

	private static function begin( $ai ) {
		$profile = Digitalisimo_AI_Site_Profile::get();
		$missing = Digitalisimo_AI_Site_Profile::missing( $profile );
		if ( $missing ) {
			return new WP_Error( 'digitalisimo_site_missing', 'Falta ' . implode( ' y ', $missing ) . '.', array( 'status' => 400 ) );
		}
		$inputs = md5( (string) wp_json_encode( array( (bool) $ai, array_diff_key( $profile, array( 'updated' => 0 ) ) ) ) );
		$old = self::get( true );
		if ( ! empty( $old['published'] ) ) {
			return new WP_Error( 'digitalisimo_site_published', 'Tu sitio ya está publicado: pídele al Asistente IA los cambios que quieras y los hace sobre lo que ya tienes.', array( 'status' => 409 ) );
		}
		if ( 'building' === ( $old['status'] ?? '' ) && $inputs === ( $old['inputs'] ?? '' ) ) {
			return self::summary( $old );
		}
		$steps = array_merge( array( 'texts' ), self::design_steps( $profile ) );
		$old     = self::drop_unplanned( $old, Digitalisimo_AI_Site_Profile::pages( $profile ) );
		$r       = array_merge(
			array( 'pages' => array(), 'images' => array(), 'header' => 0, 'footer' => 0, 'menu' => 0, 'menu_slug' => '' ),
			$old,
			array(
				'version'   => 2,
				'lively'    => 1, // El acento de la marca en botones y llamada final (Site_Design::lively()).
				'round'     => (int) ( $old['round'] ?? 0 ),
				'choices'   => (array) ( $old['choices'] ?? array() ),
				'user'      => (int) get_current_user_id(),
				'started'   => time(),
				'finished'  => 0,
				'status'    => 'building',
				'ai'        => (bool) $ai,
				'inputs'    => $inputs,
				'calls'     => 0,
				'steps'     => $steps,
				'cursor'    => 0,
				'published' => 0,
				'notes'     => (array) ( $old['drop_notes'] ?? array() ),
				'skipped'   => array(),
			)
		);
		unset( $r['drop_notes'] );
		self::put( $r );
		return self::summary( $r );
	}

	/**
	 * Al volver a crear: las páginas que ya no están en el plan salen del registro y del menú; si siguen como las dejó
	 * el asistente (borrador sin cambios a mano) van a la papelera, y si tienen cambios a mano se quedan y se dice.
	 */
	private static function drop_unplanned( array $r, array $plan ) {
		foreach ( (array) ( $r['pages'] ?? array() ) as $key => $id ) {
			if ( in_array( $key, $plan, true ) ) {
				continue;
			}
			$post = get_post( (int) $id );
			if ( $post && 'draft' === $post->post_status && self::rebuildable( (int) $id ) ) {
				wp_trash_post( (int) $id );
			} elseif ( $post && 'trash' !== $post->post_status ) {
				$r['drop_notes'][] = 'La página «' . $post->post_title . '» ya no está en tu plan; como tiene cambios tuyos, la dejé como está y fuera del menú.';
			}
			self::remove_from_menu( $r, (int) $id );
			unset( $r['pages'][ $key ], $r['images'][ $key ], $r['texts'][ $key ] );
		}
		return $r;
	}

	private static function remove_from_menu( array $r, $id ) {
		$menu = (int) ( $r['menu'] ?? 0 );
		if ( ! $menu || ! function_exists( 'wp_get_nav_menu_items' ) ) {
			return;
		}
		foreach ( (array) wp_get_nav_menu_items( $menu, array( 'post_status' => 'any' ) ) as $item ) {
			if ( (int) $item->object_id === (int) $id && isset( $item->ID ) ) {
				wp_delete_post( (int) $item->ID, true );
			}
		}
	}

	/** Los pasos del diseño (también para «otro diseño»): reparto de fotos, kit, encabezado, pie, páginas y menú. */
	private static function design_steps( array $profile ) {
		$steps = array( 'design', 'kit', 'header', 'footer' );
		foreach ( Digitalisimo_AI_Site_Profile::pages( $profile ) as $key ) {
			$steps[] = 'page:' . $key;
		}
		$steps[] = 'menu';
		if ( 'detallado' === Digitalisimo_AI_Site_Profile::level( $profile ) ) {
			$steps[] = 'blog';
		}
		return $steps;
	}

	/**
	 * «Otro diseño»: mientras el sitio sea borrador, rehace el diseño con otra semilla (otras variantes, letra, forma y
	 * reparto de fotos) SIN volver a pedir los textos (no gasta IA). Lo que tiene cambios a mano no se pisa.
	 */
	public static function redesign() {
		$r = self::get();
		if ( empty( $r['pages'] ) ) {
			return new WP_Error( 'digitalisimo_site_none', 'Todavía no se ha creado un sitio con «Crear mi sitio».', array( 'status' => 404 ) );
		}
		if ( ! empty( $r['published'] ) ) {
			return new WP_Error( 'digitalisimo_site_published', 'Tu sitio ya está publicado: pídele al Asistente IA los cambios que quieras.', array( 'status' => 409 ) );
		}
		if ( 'building' === ( $r['status'] ?? '' ) ) {
			return new WP_Error( 'digitalisimo_site_busy', 'Tu sitio todavía se está construyendo.', array( 'status' => 409 ) );
		}
		$profile         = Digitalisimo_AI_Site_Profile::get();
		$r['round']      = (int) ( $r['round'] ?? 0 ) + 1;
		// Lo que ya lleva fotos conserva su forma con foto: otro diseño nunca deja fotos fuera (redesign_keep()).
		$r['choices']    = self::redesign_keep( $r );
		// Las fotos que la persona eligió a mano se quedan; lo demás se vuelve a repartir con el diseño nuevo.
		$r['steps']      = self::design_steps( $profile );
		$r['lively']     = 1;
		$r['inputs']     = '';
		$r['cursor']     = 0;
		$r['status']     = 'building';
		$r['skipped']    = array();
		self::put( $r );
		return self::summary( $r );
	}

	/**
	 * Secciones cuya forma lleva fotos (sección => [variante con foto, lugar de la foto]). Al pedir «otro diseño», la que
	 * ya muestra fotos se queda con esa forma: las fotos de los servicios no se van a la galería en silencio (caso del
	 * dueño, 2026-12-06: «las fotos de servicios de la portada se redujeron a dos»).
	 */
	const PHOTO_VARIANTS = array( 'servicios' => array( 'image_cards', 'servicio-' ), 'cta' => array( 'photo', 'llamada' ), 'page_hero' => array( 'photo', 'banda' ) );

	/** Las variantes que «otro diseño» conserva porque hoy llevan fotos (sección => variante). */
	public static function redesign_keep( array $r ) {
		$used = array();
		foreach ( array( (array) ( $r['alloc']['slots'] ?? array() ), (array) ( $r['images'] ?? array() ) ) as $map ) {
			foreach ( $map as $list ) {
				foreach ( (array) $list as $slot => $id ) {
					if ( (int) $id ) {
						$used[] = (string) $slot;
					}
				}
			}
		}
		$keep = array();
		foreach ( self::PHOTO_VARIANTS as $section => $v ) {
			if ( $v[0] !== ( $r['design']['variant'][ $section ] ?? '' ) ) {
				continue;
			}
			foreach ( $used as $slot ) {
				if ( 0 === strpos( $slot, $v[1] ) ) {
					$keep[ $section ] = $v[0];
					break;
				}
			}
		}
		return $keep;
	}

	/**
	 * Lo que haría «otro diseño», sin tocar nada (para la tarjeta): sus palabras («letra Manrope…»), los colores que
	 * quedan y lo que se reduce (fotos que dejarían su lugar en una página: pasan a la galería).
	 *
	 * @return array{words:string,colors:string,lost:string[]}
	 */
	public static function redesign_preview() {
		$r       = self::get();
		$profile = Digitalisimo_AI_Site_Profile::get();
		$out     = array( 'words' => '', 'colors' => '', 'lost' => array() );
		if ( empty( $r['pages'] ) ) {
			return $out;
		}
		$next            = $r;
		$next['round']   = (int) ( $r['round'] ?? 0 ) + 1;
		$next['choices'] = self::redesign_keep( $r );
		$next['lively']  = 1;
		$style           = self::style( $next, $profile );
		$words           = self::design_words( array( 'design' => array( 'fonts' => $style['fonts'], 'radius' => $style['radius'], 'cards' => $style['cards'] ) ) );
		$out['words']    = '' !== $words ? strtolower( substr( $words, 0, 1 ) ) . substr( $words, 1 ) : '';
		$out['colors']   = class_exists( 'Digitalisimo_AI_Site_Look' ) ? Digitalisimo_AI_Site_Look::brand_words( Digitalisimo_AI_Site_Profile::palette( $profile ) ) : '';
		$plan  = Digitalisimo_AI_Site_Profile::pages( $profile );
		$alloc = Digitalisimo_AI_Site_Design::allocate( $plan, $profile, $style, array( 'slots' => (array) ( $r['images'] ?? array() ) ) );
		foreach ( (array) ( $r['alloc']['slots'] ?? array() ) as $page => $list ) {
			$before = count( array_filter( (array) $list ) );
			$after  = count( array_filter( (array) ( $alloc['slots'][ $page ] ?? array() ) ) );
			if ( $after < $before ) {
				$out['lost'][] = 'en «' . Digitalisimo_AI_Site_Profile::page_label( $page, $profile ) . '» se muestran ' . $after . ' de ' . $before . ' fotos en sus secciones (las demás pasan a la galería)';
			}
		}
		return $out;
	}

	/** El estilo del sitio (Site_Design::style()) con su ronda y lo que eligió el modelo. */
	public static function style( array $r, array $profile ) {
		$keep = null;
		if ( empty( $r['lively'] ) && ! empty( $r['pages'] ) ) {
			$keep = true; // Un sitio hecho antes de esa regla sigue igual: lo nuevo no desentona con lo que ya tiene.
		} elseif ( array_key_exists( 'keep_style', $r ) ) {
			$keep = ! empty( $r['keep_style'] ) && empty( $profile['colors'] );
		}
		return Digitalisimo_AI_Site_Design::style( $profile, (int) ( $r['round'] ?? 0 ), (array) ( $r['choices'] ?? array() ), $keep );
	}

	private static function layout( array $r, array $profile ) {
		$style = self::style( $r, $profile );
		return new Digitalisimo_AI_Site_Layout( Digitalisimo_AI_Site_Layout::variant(), $style['fonts'], $style );
	}

	/** Los artículos del blog (nivel Detallado): tres entradas en borrador con los textos (de la IA o de base). */
	private static function save_posts( array $r, array $profile ) {
		$posts = (array) ( $r['texts']['blog'] ?? array() );
		if ( ! isset( $posts[0]['texto'] ) ) {
			$base  = Digitalisimo_AI_Site_Texts::fallback( array_merge( $profile, array( 'nivel' => 'detallado' ) ) );
			$posts = (array) ( $base['blog'] ?? array() );
			$r['texts']['blog'] = $posts;
		}
		foreach ( array_slice( $posts, 0, 3 ) as $i => $post ) {
			$id = (int) ( $r['posts'][ $i ] ?? 0 );
			if ( $id && get_post( $id ) && 'trash' !== get_post( $id )->post_status ) {
				continue; // Un artículo ya creado no se pisa.
			}
			$body = Digitalisimo_AI_Site_Layout::html( array( array( 'items' => array( array( 'type' => 'text', 'text' => (string) $post['texto'] ) ) ) ) );
			$id   = (int) wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => (string) $post['titulo'], 'post_content' => wp_kses_post( $body ), 'post_author' => (int) get_current_user_id() ) ), false );
			if ( $id ) {
				update_post_meta( $id, self::PAGE_META, 'blog-' . ( $i + 1 ) );
				update_post_meta( $id, Digitalisimo_AI_Assistant_Tools::DRAFT_META, (int) get_current_user_id() );
				$r['posts'][ $i ] = $id;
			}
		}
		return $r;
	}

	/**
	 * «Ampliar sitio web»: sube el sitio al siguiente nivel (Esencial → Completo → Detallado) o sólo una página
	 * («haz Servicios más detallada»). Agrega las páginas y secciones que faltan SIN rehacer lo que ya existe: una página
	 * del asistente sin cambios a mano se vuelve a armar con más secciones (con sus mismos textos y fotos); una con
	 * cambios a mano no se toca. Si se pide con IA, una sola consulta para los textos de lo nuevo.
	 */
	public static function expand( $page = '', $ai = false ) {
		$r = self::get();
		if ( empty( $r['pages'] ) ) {
			return new WP_Error( 'digitalisimo_site_none', 'Todavía no se ha creado un sitio con «Crear mi sitio».', array( 'status' => 404 ) );
		}
		if ( 'building' === ( $r['status'] ?? '' ) ) {
			return new WP_Error( 'digitalisimo_site_busy', 'Tu sitio todavía se está construyendo.', array( 'status' => 409 ) );
		}
		$profile = Digitalisimo_AI_Site_Profile::get();
		$page    = (string) $page;
		$now     = Digitalisimo_AI_Site_Profile::level( $profile, $page );
		$next    = Digitalisimo_AI_Site_Profile::next_level( $now );
		if ( '' === $next ) {
			return new WP_Error( 'digitalisimo_site_max', '' !== $page ? 'Esa página ya es de las más completas.' : 'Tu sitio ya es «Detallado», el más completo.', array( 'status' => 409 ) );
		}
		if ( '' !== $page ) {
			if ( ! isset( $r['pages'][ $page ] ) ) {
				return new WP_Error( 'digitalisimo_site_page', 'No encontré esa página entre las que creó el asistente.', array( 'status' => 400 ) );
			}
			$levels          = (array) $profile['page_levels'];
			$levels[ $page ] = $next;
			$profile         = Digitalisimo_AI_Site_Profile::save( array( 'page_levels' => $levels ) );
			$steps           = array( 'page:' . $page );
		} else {
			$profile = Digitalisimo_AI_Site_Profile::save( array( 'nivel' => $next ) );
			$steps   = array( 'regrid', 'more' );
			$pending = array();
			foreach ( Digitalisimo_AI_Site_Profile::pages( $profile ) as $key ) {
				$id = (int) ( $r['pages'][ $key ] ?? 0 );
				// Ya publicado: lo nuevo se arma en borrador y lo publicado (Inicio, las páginas en vivo, el encabezado, el
				// pie y el menú) no cambia hasta «Publicar»: así nadie ve enlaces a borradores.
				if ( ! empty( $r['published'] ) && $id && 'publish' === get_post_status( $id ) ) {
					$pending[] = $key;
					continue;
				}
				$steps[] = 'page:' . $key;
				if ( ! empty( $r['published'] ) ) {
					$pending[] = $key;
				}
			}
			if ( ! empty( $r['published'] ) ) {
				$r['pending'] = array_values( array_unique( array_merge( (array) ( $r['pending'] ?? array() ), $pending, array( 'header', 'footer' ) ) ) );
			} else {
				$steps = array_merge( $steps, array( 'menu', 'header', 'footer' ) );
			}
			if ( 'detallado' === $next ) {
				$steps[] = 'blog';
			}
		}
		$r['ai']      = (bool) $ai;
		$r['calls']   = 0;
		$r['inputs']  = '';
		$r['steps']   = $steps;
		$r['cursor']  = 0;
		$r['status']  = 'building';
		$r['skipped'] = array();
		$r['expanded'] = $next;
		self::put( $r );
		return self::summary( $r );
	}

	/** Lo que costaría «Ampliar sitio web» con IA (sólo los textos de lo nuevo, una consulta). */
	public static function expand_estimate( array $profile ) {
		$next = Digitalisimo_AI_Site_Profile::next_level( Digitalisimo_AI_Site_Profile::level( $profile ) );
		return '' === $next ? array() : array( 'level' => $next, 'label' => Digitalisimo_AI_Site_Profile::LEVELS[ $next ][0] ) + self::estimate( array_merge( $profile, array( 'nivel' => $next ) ) );
	}

	/** Las etiquetas llanas de cada paso. */
	public static function step_label( $step ) {
		if ( 0 === strpos( $step, 'page:' ) ) {
			$key = substr( $step, 5 );
			return 'Creando la página «' . Digitalisimo_AI_Site_Profile::page_label( $key, Digitalisimo_AI_Site_Profile::get() ) . '»';
		}
		$labels = array( 'regrid' => 'Repartiendo tus fotos en lo nuevo', 'blog' => 'Escribiendo los artículos de tu blog', 'more' => 'Escribiendo los textos de lo nuevo', 'texts' => 'Escribiendo los textos de tu sitio', 'texts_rest' => 'Completando los textos que faltaron', 'design' => 'Eligiendo el diseño y repartiendo tus fotos', 'kit' => 'Preparando tus colores y tu letra', 'header' => 'Armando el encabezado con tu logo y tu menú', 'footer' => 'Armando el pie con tus datos de contacto', 'menu' => 'Ordenando el menú' );
		return $labels[ $step ] ?? $step;
	}

	/** Un paso. Devuelve el resumen (con `done` al terminar). */
	public static function step() {
		$r = self::get();
		if ( 'building' !== ( $r['status'] ?? '' ) ) {
			return self::summary( $r );
		}
		$lock = self::lock( self::step_time() );
		if ( ! $lock ) {
			return new WP_Error( 'digitalisimo_site_busy', 'Tu sitio ya se está creando: espera un momento, sigue solo.', array( 'status' => 409 ) );
		}
		// Los textos pueden tardar minutos y el servidor web suele cortar antes: que el paso termine y se guarde igual (ya
		// se pagó); la pantalla vuelve a preguntar y sigue.
		ignore_user_abort( true );
		$limit = (int) ini_get( 'max_execution_time' );
		if ( $limit > 0 && function_exists( 'set_time_limit' ) ) {
			@set_time_limit( max( $limit, self::step_time() ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		try {
			$r       = self::get( true );
			if ( 'building' !== ( $r['status'] ?? '' ) ) {
				return self::summary( $r ); // Terminó mientras se esperaba el candado.
			}
			$profile = Digitalisimo_AI_Site_Profile::get();
			$step    = (string) ( $r['steps'][ (int) $r['cursor'] ] ?? '' );
			if ( 'texts' === $step ) {
				$t                = self::write( $r, $profile, ! empty( $r['ai'] ) );
				$r['texts']       = $t['texts'];
				$r['source']      = $t['source'];
				$r['usage']   = $t['usage'];
				$r['choices'] = (array) ( $t['choices'] ?? array() );
				unset( $r['base_texts'], $r['base_why'] ); // Textos nuevos: lo que quedó de base la vez anterior ya no cuenta.
				$r            = self::texts_left( $r, $t, $profile );
			} elseif ( 'texts_rest' === $step ) {
				// La respuesta llegó cortada: se piden una sola vez las partes que faltaron; lo ya escrito se queda.
				$left = (array) ( $r['texts_left'] ?? array() );
				$t    = self::write( $r, $profile, true, $left );
				$got  = array_diff( $left, $t['missing'] );
				foreach ( $got as $part ) {
					$new = $t['texts'][ $part ] ?? array();
					if ( 'seo' === $part && isset( $r['texts_new'] ) ) { // Al ampliar, sólo el de las páginas nuevas.
						$new = array_merge( (array) ( $r['texts']['seo'] ?? array() ), array_intersect_key( $new, array_flip( (array) $r['texts_new'] ) ) );
					}
					$r['texts'][ $part ] = $new;
				}
				$r['source'] = $got ? 'ia' : ( $r['source'] ?? 'plantilla' );
				$r['usage']  = self::add_usage( (array) ( $r['usage'] ?? array() ), $t['usage'] );
				unset( $r['texts_left'] );
				$r = self::texts_left( $r, array( 'cut' => false ) + $t, $profile );
			} elseif ( 'design' === $step ) {
				$style       = self::style( $r, $profile );
				// Las fotos que la persona eligió a mano quedan fijas: el reparto no las repite en otro lugar.
				$r['alloc']  = Digitalisimo_AI_Site_Design::allocate( Digitalisimo_AI_Site_Profile::pages( $profile ), $profile, $style, array( 'slots' => (array) ( $r['images'] ?? array() ) ) );
				$r['design'] = array( 'family' => $style['family'], 'variant' => $style['variant'], 'fonts' => $style['fonts'], 'radius' => $style['radius'], 'cards' => $style['cards'], 'seed' => $style['seed'], 'round' => $style['round'] );
			} elseif ( 'regrid' === $step ) {
				// Al ampliar: las fotos libres van a los lugares nuevos; lo que ya tienen las páginas que existen se queda
				// (la galería de Inicio cede sus fotos a una página Galería nueva). Ninguna se repite.
				$plan  = Digitalisimo_AI_Site_Profile::pages( $profile );
				$fixed = array( 'slots' => array(), 'gallery' => array() );
				foreach ( (array) ( $r['alloc']['slots'] ?? array() ) as $page => $list ) {
					if ( isset( $r['pages'][ $page ] ) ) {
						$fixed['slots'][ $page ] = $list;
					}
				}
				foreach ( (array) ( $r['alloc']['gallery'] ?? array() ) as $page => $list ) {
					if ( isset( $r['pages'][ $page ] ) && ! ( 'inicio' === $page && in_array( 'galeria', $plan, true ) && ! isset( $r['pages']['galeria'] ) ) ) {
						$fixed['gallery'][ $page ] = $list;
					}
				}
				foreach ( (array) ( $r['images'] ?? array() ) as $page => $list ) {
					foreach ( (array) $list as $slot => $id ) {
						$fixed['slots'][ $page ][ $slot ] = (int) $id;
					}
				}
				$r['alloc'] = Digitalisimo_AI_Site_Design::allocate( $plan, $profile, self::style( $r, $profile ), $fixed );
			} elseif ( 'more' === $step ) {
				// «Ampliar sitio web»: sólo los textos de lo nuevo; lo que ya había se queda como está.
				if ( ! isset( $r['texts']['blog'][0] ) ) {
					unset( $r['texts']['blog'] ); // El texto de la página Blog, no los artículos que pide el nivel Detallado.
				}
				$had  = array_keys( (array) ( $r['texts'] ?? array() ) );
				$only = array_diff( Digitalisimo_AI_Site_Texts::parts( $profile ), array_diff( $had, array( 'seo' ) ) );
				// Sin páginas nuevas que escribir no hay nada que pedir (ni que pagar).
				$t    = self::write( $r, $profile, ! empty( $r['ai'] ) && array( 'seo' ) !== array_values( $only ), $only );
				$r['texts_new'] = array_values( array_diff( array_keys( (array) $t['texts']['seo'] ), array_keys( (array) ( $r['texts']['seo'] ?? array() ) ) ) );
				foreach ( $t['texts'] as $key => $value ) {
					if ( 'seo' === $key ) {
						foreach ( (array) $value as $page => $seo ) {
							$r['texts']['seo'][ $page ] = $r['texts']['seo'][ $page ] ?? $seo;
						}
						continue;
					}
					$r['texts'][ $key ] = is_array( $value ) && is_array( $r['texts'][ $key ] ?? null ) ? $r['texts'][ $key ] + $value : ( $r['texts'][ $key ] ?? $value );
				}
				$r['usage'] = self::add_usage( (array) ( $r['usage'] ?? array() ), $t['usage'] );
				$r          = self::texts_left( $r, $t, $profile );
			} elseif ( 'blog' === $step ) {
				$r = self::save_posts( $r, $profile );
			} elseif ( 'kit' === $step ) {
				$r = self::ensure_kit( $r, $profile );
			} elseif ( 'header' === $step || 'footer' === $step ) {
				$r = self::ensure_menu( $r, $profile );
				$r = self::save_part( $r, $profile, $step );
			} elseif ( 0 === strpos( $step, 'page:' ) ) {
				$r = self::save_page( $r, $profile, substr( $step, 5 ) );
			} elseif ( 'menu' === $step ) {
				$r = self::ensure_menu( $r, $profile );
				$r = self::sync_menu( $r );
				// El encabezado, el pie y la portada vuelven a pintarse con las direcciones reales de las demás páginas
				// (botones a Servicios, accesos rápidos, enlaces del pie); lo editado a mano no se toca.
				$r = self::save_part( $r, $profile, 'header' );
				$r = self::save_part( $r, $profile, 'footer' );
				if ( ! empty( $r['pages']['inicio'] ) && self::rebuildable( (int) $r['pages']['inicio'] ) ) {
					$r = self::save_page( $r, $profile, 'inicio' );
				}
			}
			$r['cursor'] = (int) $r['cursor'] + 1;
			if ( $r['cursor'] >= count( $r['steps'] ) ) {
				$r['status']   = 'ready';
				$r['finished'] = time();
			}
			self::put( $r );
			if ( class_exists( 'Digitalisimo_AI_Assistant_Cache' ) && method_exists( 'Digitalisimo_AI_Assistant_Cache', 'bump' ) ) {
				Digitalisimo_AI_Assistant_Cache::bump();
			}
			return self::summary( $r );
		} finally {
			self::unlock( $lock );
		}
	}

	/**
	 * Pide los textos y cuenta la llamada ANTES de hacerla: si el hosting mata el proceso con la IA escribiendo, esa
	 * consulta se pagó y se perdió; al seguir queda la otra, y nunca se hacen más que las que se dijeron al empezar.
	 */
	private static function write( array &$r, array $profile, $ai, array $only = array() ) {
		if ( $ai && (int) ( $r['calls'] ?? 0 ) >= self::MAX_CALLS ) {
			return Digitalisimo_AI_Site_Texts::unanswered( $profile, $only, 'La conexión con la IA se cortó antes de recibir los textos' );
		}
		if ( $ai ) {
			$r['calls'] = (int) ( $r['calls'] ?? 0 ) + 1;
			self::put( $r );
		}
		return Digitalisimo_AI_Site_Texts::generate( $profile, $ai, $only );
	}

	/**
	 * Lo que la IA no entregó: si la respuesta llegó cortada, el paso que sigue pide sólo esas partes; si no (o ya se
	 * pidieron), quedan con los textos de base y se anota cuáles y por qué (summary() lo dice en la pantalla).
	 */
	private static function texts_left( array $r, array $t, array $profile ) {
		$missing = (array) $t['missing'];
		$base    = (array) $t['partial'];
		// Al ampliar, los textos para Google sólo se piden para las páginas nuevas: las demás conservan los suyos.
		if ( isset( $r['texts_new'] ) && ! array_intersect( (array) $t['seo_left'], (array) $r['texts_new'] ) ) {
			$missing = array_values( array_diff( $missing, array( 'seo' ) ) );
			$base    = array_values( array_diff( $base, array( 'seo' ) ) );
		}
		$again = ! empty( $t['cut'] ) && $missing;
		if ( ! $again ) {
			$base = array_merge( $missing, $base );
		}
		// En el orden de la respuesta, para que el aviso se lea como el menú.
		$base            = array_merge( (array) ( $r['base_texts'] ?? array() ), $base );
		$r['base_texts'] = array_values( array_unique( array_merge( array_intersect( Digitalisimo_AI_Site_Texts::parts( $profile ), $base ), $base ) ) );
		if ( $again ) {
			$r['texts_left'] = $missing;
			array_splice( $r['steps'], (int) $r['cursor'] + 1, 0, array( 'texts_rest' ) );
			return $r;
		}
		unset( $r['texts_new'] );
		if ( $missing ) {
			$r['base_why'] = (string) $t['why'];
		}
		return $r;
	}

	/** Los tokens de dos llamadas, sumados. */
	private static function add_usage( array $a, array $b ) {
		foreach ( $b as $key => $n ) {
			$a[ $key ] = is_numeric( $n ) ? (int) ( $a[ $key ] ?? 0 ) + (int) $n : $n;
		}
		return $a;
	}

	/** Construye todo de una vez (pruebas y WP-CLI): los mismos pasos seguidos. */
	public static function run_all( $ai ) {
		$s = self::start( $ai );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		for ( $i = 0; $i < 40; $i++ ) {
			$s = self::step();
			if ( is_wp_error( $s ) || ! empty( $s['done'] ) ) {
				return $s;
			}
		}
		return $s;
	}

	/** Las direcciones de las páginas creadas (para botones y menú). */
	private static function urls( array $r ) {
		$out = array();
		// Ya publicado, sólo enlaces a páginas publicadas (un borrador daría 404 a quien visita).
		$live = ! empty( $r['published'] );
		foreach ( (array) $r['pages'] as $key => $id ) {
			if ( get_post( (int) $id ) && ( ! $live || 'publish' === get_post_status( (int) $id ) ) ) {
				$out[ $key ] = get_permalink( (int) $id );
			}
		}
		return $out;
	}

	/**
	 * Lo que necesita una página para pintarse: el estilo, sus fotos (el reparto, con lo que la persona eligió encima),
	 * las de su galería, las direcciones de las demás páginas y todos los textos.
	 */
	private static function ctx( array $r, $key, ?array $profile = null ) {
		$profile = $profile ?? Digitalisimo_AI_Site_Profile::get();
		if ( empty( $r['alloc'] ) ) {
			$r['alloc'] = Digitalisimo_AI_Site_Design::allocate( Digitalisimo_AI_Site_Profile::pages( $profile ), $profile, self::style( $r, $profile ) );
		}
		$images = array_merge( (array) ( $r['alloc']['slots'][ $key ] ?? array() ), array_filter( (array) ( $r['images'][ $key ] ?? array() ) ) );
		return array(
			'style'   => self::style( $r, $profile ),
			'images'  => $images,
			'gallery' => (array) ( $r['alloc']['gallery'][ $key ] ?? array() ),
			'urls'    => self::urls( $r ),
			'store'   => self::woo(),
			'all'     => (array) ( $r['texts'] ?? array() ),
		);
	}

	/**
	 * Crea o rehace una página. Rehacer sólo si sigue siendo un borrador del asistente sin cambios a mano (o si `$force`:
	 * la persona lo confirmó en la tarjeta); si no, queda como está y se anota.
	 */
	public static function save_page( array $r, array $profile, $key, $force = false ) {
		self::ensure_ink( $r, $profile ); // La página nueva pinta su texto con «Texto legible»: el kit debe tenerlo.
		$texts = (array) ( $r['texts'][ $key ] ?? array() );
		if ( ! $texts ) {
			$base  = Digitalisimo_AI_Site_Texts::fallback( $profile, array( $key ) );
			$texts = (array) ( $base[ $key ] ?? array() );
			$r['texts'][ $key ] = $texts;
			if ( isset( $base['seo'][ $key ] ) ) {
				$r['texts']['seo'][ $key ] = $base['seo'][ $key ];
			}
		}
		$spec  = Digitalisimo_AI_Site_Layout::spec( $key, $profile, $texts, self::ctx( $r, $key, $profile ) );
		self::fill_alts( Digitalisimo_AI_Site_Layout::alts( $spec, $profile['name'] ) );
		$title = Digitalisimo_AI_Site_Profile::page_label( $key, $profile );
		$id    = (int) ( $r['pages'][ $key ] ?? 0 );
		$post  = $id ? get_post( $id ) : null;
		if ( $post && 'trash' === $post->post_status ) {
			$post = null;
			$id   = 0;
		}
		if ( $post && ! $force && ! self::rebuildable( $id ) ) {
			$r['skipped'][ $key ] = 'edited';
			return $r;
		}
		if ( 'politicas' === $key && ! $post ) {
			$r['notes'][] = 'El aviso de privacidad es una base con tus datos: revísalo (o pídele a quien te asesora que lo revise) antes de publicar.';
		}
		$excerpt = (string) ( $r['texts']['seo'][ $key ]['descripcion'] ?? '' );
		$data    = array(
			'post_type'    => 'page',
			'post_title'   => $title,
			'post_content' => wp_kses_post( Digitalisimo_AI_Site_Layout::html( $spec, self::elementor() ? array() : self::style( $r, $profile )['palette'] ) ),
			'post_excerpt' => $excerpt,
		);
		if ( $post ) {
			$data['ID'] = $id;
			$result     = wp_update_post( wp_slash( $data ), true );
		} else {
			$data['post_status'] = 'draft';
			$data['post_author'] = (int) get_current_user_id();
			$result              = wp_insert_post( wp_slash( $data ), true );
		}
		if ( is_wp_error( $result ) || ! $result ) {
			$r['notes'][] = 'No pude crear la página «' . $title . '».';
			return $r;
		}
		$id = (int) $result;
		update_post_meta( $id, self::PAGE_META, $key );
		update_post_meta( $id, Digitalisimo_AI_Assistant_Tools::DRAFT_META, (int) get_current_user_id() );
		if ( self::elementor() ) {
			self::save_elementor( $id, self::layout( $r, $profile )->elementor( $spec ), array( 'template' => 'elementor_header_footer', 'hide_title' => 'yes' ) );
		}
		self::stamp( $id );
		$r['pages'][ $key ] = $id;
		unset( $r['skipped'][ $key ] );
		return $r;
	}

	/**
	 * El texto alternativo de las fotos que no traen uno: sin él, el constructor y el editor ponen el nombre del archivo
	 * («IMG_4821») o nada. El que escribió la persona nunca se cambia.
	 */
	private static function fill_alts( array $alts ) {
		foreach ( $alts as $id => $alt ) {
			if ( '' === trim( (string) get_post_meta( (int) $id, '_wp_attachment_image_alt', true ) ) ) {
				update_post_meta( (int) $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* El HTML que recibe quien visita.                                     */
	/* ------------------------------------------------------------------ */

	/** ¿Esta vista es una página o un artículo del asistente? Su clave («inicio», «blog-1»…) o ''. */
	private static function viewed() {
		if ( is_admin() || ! function_exists( 'is_singular' ) || ! is_singular() ) {
			return '';
		}
		return (string) get_post_meta( (int) get_queried_object_id(), self::PAGE_META, true );
	}

	/** El idioma de sus páginas: español del país del negocio, aunque WordPress esté en inglés o en español de España. */
	public static function language( $output ) {
		if ( '' === self::viewed() ) {
			return $output;
		}
		$lang  = 'lang="' . self::seo_language( '' ) . '"';
		$count = 0;
		$out   = preg_replace( '/(?<![\w:-])lang="[^"]*"/', $lang, (string) $output, 1, $count );
		return $count ? $out : trim( $output . ' ' . $lang );
	}

	/** Ese mismo idioma para lo que lee Google y las redes (og:locale e inLanguage de DIGITALÍSIMO SEO). */
	public static function seo_language( $lang ) {
		return '' === self::viewed() ? $lang : 'es-' . Digitalisimo_AI_Site_Profile::get()['country'];
	}

	/**
	 * El H1 propio de la página que se ve ('' si no tiene): sin el constructor, el contenido son bloques y el tema pondría
	 * encima el título de la página («Inicio» y luego la promesa). Sólo páginas del asistente. Si la persona quitó ese H1, o
	 * la página pide contraseña (quien visita ve el formulario, no el contenido), manda el título del tema.
	 */
	private static function own_title() {
		$key = self::viewed();
		if ( '' === $key || 0 === strpos( $key, 'blog-' ) ) {
			return '';
		}
		$post = get_post( (int) get_queried_object_id() );
		return ! $post || post_password_required( $post ) ? '' : (string) ( self::titles( $post->post_content )[0] ?? '' );
	}

	/** Los H1 de un contenido, para comparar (letters()). */
	private static function titles( $content ) {
		preg_match_all( self::H1, self::readable( (string) $content ), $m );
		return array_map( array( __CLASS__, 'letters' ), $m[1] ?? array() );
	}

	/** Para el tema DIGITALÍSIMO y los de su familia, que preguntan si muestran el título. */
	public static function theme_title( $show ) {
		return $show && '' === self::own_title();
	}

	/** Un H1 y su contenido, sobre lo que devuelve readable(). */
	const H1 = '#<h1\b[^>]*>(.*?)</h1>#is';

	/**
	 * El mismo HTML, con las mismas posiciones, sin lo que no se lee (scripts, estilos, plantillas y comentarios): queda en
	 * espacios. Bloque por bloque y no con una sola expresión: un script de más de un mega agota el límite de PCRE.
	 */
	private static function readable( $html ) {
		$out = '';
		$at  = 0;
		while ( preg_match( '/<(script|style|template|textarea)\b|<!--/i', $html, $m, PREG_OFFSET_CAPTURE, $at ) ) {
			$from  = $m[0][1];
			$close = isset( $m[1] ) ? '#</' . $m[1][0] . '\s*>#i' : '/-->/';
			if ( ! preg_match( $close, $html, $end, PREG_OFFSET_CAPTURE, $from + 4 ) ) {
				break;
			}
			$to   = $end[0][1] + strlen( $end[0][0] );
			$out .= substr( $html, $at, $from - $at ) . str_repeat( ' ', $to - $from );
			$at   = $to;
		}
		return $out . substr( $html, $at );
	}

	/** Un título para comparar: sólo sus letras y números (el tema cambia comillas, mayúsculas y entidades). */
	private static function letters( $html ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		return (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', $text );
	}

	/**
	 * Para cualquier otro tema, clásico o de bloques: un solo H1, sobre la página ya impresa. No se toca `the_title` ni el
	 * bloque del título: el mismo título lo usan menús, migas y widgets, y WordPress llega a guardar el menú que pinta.
	 */
	public static function one_title() {
		$own = self::own_title();
		if ( '' === $own || is_feed() || is_embed() ) {
			return;
		}
		$post  = get_post( (int) get_queried_object_id() );
		$name  = self::letters( $post->post_title );
		$wrote = self::titles( $post->post_content );
		ob_start(
			function ( $html ) use ( $own, $name, $wrote ) {
				return self::one_h1( (string) $html, $own, $name, $wrote );
			}
		);
	}

	/** Topes de one_h1(): una página más grande se entrega como está (mejor dos H1 que quedarse sin memoria o sin tiempo). */
	const MAX_HTML = 3145728;
	const MAX_TAGS = 50000;

	/**
	 * ¿Cada posición está en el encabezado o en el pie DEL SITIO? «header», «footer» o '' (el contenido); null si hay
	 * demasiadas etiquetas. Las recorre de una en una, sin guardarlas.
	 */
	private static function regions( $html, array $offsets ) {
		$found = array();
		$open  = array();
		$from  = 0;
		$count = 0;
		$tag   = null;
		foreach ( $offsets as $at ) {
			while ( $tag || preg_match( '#<(/?)(header|footer|main|article|div)\b([^>]*)>#i', $html, $tag, PREG_OFFSET_CAPTURE, $from ) ) {
				if ( $tag[0][1] >= $at ) {
					break; // Queda para la posición que sigue.
				}
				if ( ++$count > self::MAX_TAGS ) {
					return null;
				}
				$from = $tag[0][1] + strlen( $tag[0][0] );
				$name = strtolower( $tag[2][0] );
				$end  = '' !== $tag[1][0];
				$attr = $tag[3][0];
				$tag  = null;
				if ( ! $end ) {
					$open[] = array( $name, self::region( $name, $attr ) );
					continue;
				}
				for ( $i = count( $open ) - 1; $i >= 0; $i-- ) {
					if ( $name === $open[ $i ][0] ) {
						array_splice( $open, $i ); // Lo que quedó sin cerrar dentro se cierra con él.
						break;
					}
				}
			}
			$where = '';
			foreach ( $open as $box ) { // De fuera hacia dentro: lo que va dentro del contenido es contenido.
				if ( '' !== $box[1] ) {
					$where = 'content' === $box[1] ? '' : $box[1];
					break;
				}
			}
			$found[] = $where;
		}
		return $found;
	}

	private static function region( $tag, $attributes ) {
		if ( 'main' === $tag || 'article' === $tag ) {
			return 'content';
		}
		if ( 'div' !== $tag ) { // El <header> del título de una página («entry-header») no es el del sitio.
			return preg_match( '/\b(?:entry|page|post|article|title)-' . $tag . '\b/i', $attributes ) ? '' : $tag;
		}
		// Los temas viejos usan <div id="header"> y <div id="footer">.
		if ( ! preg_match( '/\b(?:id|class)\s*=\s*["\'](?:[^"\']*\s)?(?:(?:site-|main-)?(header|footer)|(masthead)|(colophon))(?:\s[^"\']*)?["\']/i', $attributes, $m ) ) {
			return '';
		}
		return ! empty( $m[1] ) ? strtolower( $m[1] ) : ( ! empty( $m[2] ) ? 'header' : 'footer' );
	}

	/**
	 * Deja un solo H1 cambiando etiquetas; el contenido nunca se borra (ahí van el logo, el nombre y el enlace a Inicio).
	 * Si el tema trae uno en el encabezado, o con un enlace o una imagen, ése queda y el de la portada baja a H2; los del pie
	 * y los demás pasan a <div>. El título suelto que imprime el tema con el nombre de la página («Inicio») queda además
	 * oculto: sólo los que sobran respecto a los que la persona tiene escritos (`$wrote`) y van antes de la portada.
	 */
	private static function one_h1( $html, $own, $name, array $wrote ) {
		if ( strlen( $html ) > self::MAX_HTML ) {
			return $html;
		}
		$read = self::readable( $html );
		if ( ! preg_match_all( self::H1, $read, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) || count( $all ) < 2 ) {
			return $html;
		}
		$where = self::regions( $read, array_map( function ( $h1 ) { return $h1[0][1]; }, $all ) );
		if ( null === $where ) {
			return $html;
		}
		$alike = array( $own => array(), $name => array() );
		foreach ( $all as $i => $h1 ) {
			$text = self::letters( $h1[1][0] );
			if ( '' === $where[ $i ] && isset( $alike[ $text ] ) ) {
				$alike[ $text ][] = $i;
			}
		}
		if ( ! $alike[ $own ] ) {
			return $html;
		}
		// Los que imprime el tema van primero; el que sigue es el de la portada.
		$extra = function ( $text ) use ( $alike, $wrote ) { return max( 0, count( $alike[ $text ] ) - count( array_keys( $wrote, $text, true ) ) ); };
		$mine  = $alike[ $own ][ min( $extra( $own ), count( $alike[ $own ] ) - 1 ) ];
		$spare = array_slice( $alike[ $name ], 0, $extra( $name ) );
		$keep = null;
		$hide = array();
		foreach ( $all as $i => $h1 ) {
			if ( $i === $mine || 'footer' === $where[ $i ] ) {
				continue;
			}
			$text  = self::letters( $h1[1][0] );
			$media = (bool) preg_match( '/<(?:img|svg|picture)\b/i', $h1[1][0] );
			if ( '' === $text && ! $media ) {
				continue;
			}
			if ( 'header' === $where[ $i ] || $media || preg_match( '/<a\b/i', $h1[1][0] ) || ( $text !== $name && $text !== $own ) ) {
				$keep = $keep ?? $i;
			} elseif ( $i < $mine && in_array( $i, $spare, true ) ) {
				$hide[] = $i;
			}
		}
		// De atrás hacia adelante, para que las posiciones sigan valiendo.
		foreach ( array_reverse( array_keys( $all ) ) as $i ) {
			if ( $i === ( $keep ?? $mine ) ) {
				continue;
			}
			$at    = $all[ $i ][0][1];
			$size  = strlen( $all[ $i ][0][0] );
			$to    = $i === $mine ? 'h2' : 'div';
			$inner = substr( $html, $at + 3, $size - 8 ); // Del HTML de verdad, con sus estilos y comentarios.
			if ( in_array( $i, $hide, true ) ) {
				$inner = preg_replace( '/>/', ' hidden>', $inner, 1 );
			}
			$html = substr_replace( $html, '<' . $to . $inner . '</' . $to . '>', $at, $size );
		}
		return $html;
	}

	const STAMP_META = '_digitalisimo_ai_site_stamp';

	/** El encabezado y el pie nuevos ya publicados y activos (opción con carga automática: el front no consulta más). */
	const ACTIVE_OPTION = 'digitalisimo_ai_site_design_active';

	/**
	 * La huella de lo que dejó el asistente: el contenido del constructor Y el del editor, el título y el extracto (sin
	 * Elementor, o si sólo se cambió el título, la huella del Asistente —sólo `_elementor_data`— no vería el cambio).
	 */
	public static function fingerprint( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post ) {
			return '';
		}
		return md5( (string) get_post_meta( (int) $id, '_elementor_data', true ) . "\0" . (string) ( $post->post_content ?? '' ) . "\0" . (string) ( $post->post_title ?? '' ) . "\0" . (string) ( $post->post_excerpt ?? '' ) );
	}

	/** Anota las dos huellas: la del asistente de sitio y la del Asistente (para sus reglas de borrador). */
	public static function stamp( $id ) {
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( (int) $id );
		}
		update_post_meta( (int) $id, self::STAMP_META, self::fingerprint( $id ) );
		Digitalisimo_AI_Assistant_Tools::stamp( $id );
	}

	/** ¿Se puede rehacer sin preguntar? (borrador o publicada, pero sin cambios a mano desde la última vez). */
	public static function rebuildable( $id ) {
		$id = (int) $id;
		if ( ! $id || ! get_post( $id ) ) {
			return true;
		}
		$stamp = (string) get_post_meta( $id, self::STAMP_META, true );
		return '' !== $stamp && self::fingerprint( $id ) === $stamp;
	}

	/** ¿Es un borrador del asistente de esta persona, sin cambios a mano? (se corrige sin tarjeta). */
	public static function own_clean_draft( $id ) {
		$id   = (int) $id;
		$post = $id ? get_post( $id ) : null;
		return $post && 'draft' === $post->post_status && current_user_can( 'edit_post', $id ) && (int) get_current_user_id() === (int) get_post_meta( $id, Digitalisimo_AI_Assistant_Tools::DRAFT_META, true ) && self::rebuildable( $id );
	}

	/** Guarda el contenido de Elementor por su documento (CSS y validación del núcleo) o, sin él cargado, en sus metas. */
	private static function save_elementor( $id, array $elements, array $settings ) {
		if ( class_exists( '\Elementor\Plugin', false ) && isset( \Elementor\Plugin::$instance->documents ) ) {
			try {
				$doc = \Elementor\Plugin::$instance->documents->get( $id, false );
				if ( $doc ) {
					// Como el kit de ventas (Pages::create()): marcada como hecha con el constructor (si no, el sitio pinta
					// el contenido de respaldo) y la plantilla por los ajustes del documento, aparte de los elementos.
					if ( method_exists( $doc, 'set_is_built_with_elementor' ) ) {
						$doc->set_is_built_with_elementor( true );
					}
					$data = array( 'elements' => $elements );
					if ( $settings && method_exists( $doc, 'update_settings' ) ) {
						$doc->update_settings( $settings );
					} elseif ( $settings ) {
						$data['settings'] = $settings;
					}
					if ( false !== $doc->save( $data ) ) {
						return;
					}
				}
			} catch ( \Throwable $e ) {
				unset( $e ); // Sigue con las metas.
			}
		}
		update_post_meta( $id, '_elementor_edit_mode', 'builder' );
		if ( ! get_post_meta( $id, '_elementor_template_type', true ) ) {
			update_post_meta( $id, '_elementor_template_type', 'wp-page' );
		}
		update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $elements ) ) );
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			update_post_meta( $id, '_elementor_version', ELEMENTOR_VERSION );
		}
		if ( ! empty( $settings['template'] ) ) {
			update_post_meta( $id, '_wp_page_template', $settings['template'] );
			unset( $settings['template'] );
		}
		if ( $settings ) {
			update_post_meta( $id, '_elementor_page_settings', wp_slash( $settings ) ); // Con barras: update_post_meta las quita.
		}
	}

	/** La cabecera o el pie: plantilla del constructor de temas en borrador, para todo el sitio. */
	public static function save_part( array $r, array $profile, $part, $force = false ) {
		if ( ! self::elementor() ) {
			return $r; // Sin Elementor, el tema pinta su cabecera (logo y menú) y su pie (menú) al publicar.
		}
		self::ensure_ink( $r, $profile );
		$ctx  = array( 'urls' => self::urls( $r ), 'style' => self::style( $r, $profile ), 'all' => (array) ( $r['texts'] ?? array() ) );
		$spec = 'header' === $part ? Digitalisimo_AI_Site_Layout::header_spec( $profile, (string) $r['menu_slug'], $ctx ) : Digitalisimo_AI_Site_Layout::footer_spec( $profile, (array) ( $r['texts'] ?? array() ), $ctx );
		$id   = (int) ( $r[ $part ] ?? 0 );
		if ( $id && get_post( $id ) && 'trash' !== get_post( $id )->post_status && ! $force && ! self::rebuildable( $id ) ) {
			$r['skipped'][ $part ] = 'edited';
			return $r;
		}
		if ( ! $id || ! get_post( $id ) || 'trash' === get_post( $id )->post_status ) {
			$id    = 0;
			$title = ( 'header' === $part ? 'Encabezado de ' : 'Pie de ' ) . $profile['name'];
			if ( class_exists( '\Elementor\Plugin', false ) && isset( \Elementor\Plugin::$instance->documents ) ) {
				try {
					$doc = \Elementor\Plugin::$instance->documents->create( $part, array( 'post_title' => $title, 'post_status' => 'draft' ) );
					$id  = is_object( $doc ) && ! is_wp_error( $doc ) ? (int) $doc->get_main_id() : 0;
				} catch ( \Throwable $e ) {
					$id = 0;
				}
			}
			if ( ! $id ) {
				$id = (int) wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'draft', 'post_title' => $title, 'post_author' => (int) get_current_user_id() ) );
				if ( ! $id ) {
					return $r;
				}
				update_post_meta( $id, '_elementor_template_type', $part );
				if ( function_exists( 'wp_set_object_terms' ) ) {
					wp_set_object_terms( $id, $part, 'elementor_library_type' );
				}
			}
		}
		self::save_elementor( $id, self::layout( $r, $profile )->elementor( $spec ), array() );
		update_post_meta( $id, self::PAGE_META, $part );
		update_post_meta( $id, Digitalisimo_AI_Assistant_Tools::DRAFT_META, (int) get_current_user_id() );
		self::conditions( $id );
		self::stamp( $id );
		$r[ $part ] = $id;
		unset( $r['skipped'][ $part ] );
		return $r;
	}

	/** «Todo el sitio»: por el gestor de condiciones del constructor de temas si está, o en su meta. */
	private static function conditions( $id ) {
		$module = '\ElementorPro\Modules\ThemeBuilder\Module';
		if ( class_exists( $module, false ) ) {
			try {
				$module::instance()->get_conditions_manager()->save_conditions( $id, array( array( 'type' => 'include', 'name' => 'general' ) ) );
				return;
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		update_post_meta( $id, '_elementor_conditions', array( 'include/general' ) );
	}

	/* ------------------------------------------------------------------ */
	/* El kit global NUEVO del sitio.                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Crea (o pone al día, mientras sea borrador) el kit global NUEVO de este sitio: colores, letras, botones y títulos
	 * del diseño. Nunca toca el kit que ya tenía el sitio: el nuevo queda en borrador y sólo se activa al «Publicar
	 * todo»; antes, la vista previa lo usa (preview_kit()).
	 */
	public static function ensure_kit( array $r, array $profile ) {
		if ( ! self::elementor() ) {
			return $r;
		}
		$settings = Digitalisimo_AI_Site_Design::kit_settings( self::style( $r, $profile ) );
		$id       = (int) ( $r['kit'] ?? 0 );
		$post     = $id ? get_post( $id ) : null;
		if ( $post && 'trash' !== $post->post_status && 'kit' === get_post_meta( $id, self::PAGE_META, true ) ) {
			// Al rehacer: sólo lo del diseño; lo demás que tenga el kit nuevo (lo cambiado a mano) se queda.
			$now = get_post_meta( $id, '_elementor_page_settings', true );
			self::kit_save( $id, Digitalisimo_AI_Site_Design::merge_kit( is_array( $now ) ? $now : array(), $settings, self::kept_style( $r, $profile ) ), true );
			Digitalisimo_AI_Site_Look::mark( $id );
			return $r;
		}
		// Nuevo: parte de los ajustes del kit que ya tenía el sitio (sus colores y letras propios, sus cortes) y cambia
		// sólo lo del diseño; el kit anterior no se toca.
		$active = (int) get_option( 'elementor_active_kit', 0 );
		$old    = $active ? get_post_meta( $active, '_elementor_page_settings', true ) : array();
		// De qué kit sale lo que se conserva, y si el sitio tenía diseño propio: se decide una vez, antes de publicar.
		$r['site_kit']   = $active;
		$r['keep_style'] = Digitalisimo_AI_Site_Look::own_design();
		$settings = Digitalisimo_AI_Site_Design::merge_kit( is_array( $old ) ? $old : array(), $settings, self::kept_style( $r, $profile ) );
		$title = 'Diseño de ' . $profile['name'];
		$id    = 0;
		if ( class_exists( '\Elementor\Plugin', false ) && isset( \Elementor\Plugin::$instance->kits_manager ) && method_exists( \Elementor\Plugin::$instance->kits_manager, 'create' ) ) {
			try {
				// Publicado pero NO activo: Elementor sólo pinta en el frente un kit publicado (también en la vista
				// previa); mientras no sea el activo, no cambia nada del sitio. Se activa al «Publicar todo».
				$id = (int) \Elementor\Plugin::$instance->kits_manager->create( array( 'post_title' => $title, 'post_status' => 'publish', 'settings' => $settings ) );
			} catch ( \Throwable $e ) {
				$id = 0;
			}
		}
		if ( ! $id ) {
			$id = (int) wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => $title, 'post_author' => (int) get_current_user_id() ) );
			if ( ! $id ) {
				$r['notes'][] = 'No pude preparar los colores y la letra de tu sitio.';
				return $r;
			}
			update_post_meta( $id, '_elementor_template_type', 'kit' );
			update_post_meta( $id, '_elementor_edit_mode', 'builder' );
			if ( function_exists( 'wp_set_object_terms' ) ) {
				wp_set_object_terms( $id, 'kit', 'elementor_library_type' );
			}
			update_post_meta( $id, '_elementor_page_settings', wp_slash( $settings ) );
		}
		update_post_meta( $id, self::PAGE_META, 'kit' );
		update_post_meta( $id, Digitalisimo_AI_Assistant_Tools::DRAFT_META, (int) get_current_user_id() );
		Digitalisimo_AI_Site_Look::mark( $id );
		$r['kit'] = $id;
		return $r;
	}

	/**
	 * Lo que el kit nuevo conserva del kit ORIGINAL del sitio (Site_Design::merge_kit()): sólo en un sitio con diseño
	 * propio, lo que tenía definido de fondo, texto y ancho y, si la persona no eligió otros colores, de títulos y
	 * enlaces, con sus globales. Sale siempre del kit original (no del kit del asistente): al rehacer con otros colores
	 * elegidos, títulos y enlaces siguen a lo elegido (revisión del 2026-12-04).
	 */
	public static function kept_style( array $r, array $profile ) {
		$site = (int) ( $r['site_kit'] ?? ( $r['previous_design']['kit'] ?? 0 ) );
		if ( ! $site ) {
			$active = (int) get_option( 'elementor_active_kit', 0 );
			$site   = $active !== (int) ( $r['kit'] ?? 0 ) ? $active : 0;
		}
		$own = array_key_exists( 'keep_style', $r ) ? ! empty( $r['keep_style'] ) : Digitalisimo_AI_Site_Look::own_design();
		if ( ! $site || ! $own || $site === (int) ( $r['kit'] ?? 0 ) ) {
			return array();
		}
		$set = get_post_meta( $site, '_elementor_page_settings', true );
		$set = is_array( $set ) ? $set : array();
		$re  = empty( $profile['colors'] ) ? Digitalisimo_AI_Site_Design::KEEP_STYLE : Digitalisimo_AI_Site_Design::KEEP_STYLE_CHOSEN;
		$out = array( 'values' => array(), 'globals' => array() );
		foreach ( $set as $key => $value ) {
			if ( preg_match( $re, (string) $key ) && '' !== $value && array() !== $value && null !== $value ) {
				$out['values'][ $key ] = $value;
			}
		}
		foreach ( (array) ( $set['__globals__'] ?? array() ) as $key => $link ) {
			if ( preg_match( $re, (string) $key ) && ! empty( $link ) ) {
				$out['globals'][ $key ] = $link;
			}
		}
		return $out;
	}

	/**
	 * Guarda los ajustes del kit (todos, o combinados con lo que ya tiene si $replace es falso). Devuelve si quedaron
	 * guardados de verdad (se vuelve a leer la meta). Sin Elementor, con `wp_slash`: update_post_meta quita las barras
	 * (un `content:"\f101"` del CSS propio perdía la suya; revisión del 2026-12-04).
	 */
	public static function kit_save( $id, array $settings, $replace ) {
		$old = get_post_meta( (int) $id, '_elementor_page_settings', true );
		$new = $replace || ! is_array( $old ) ? $settings : array_merge( $old, $settings );
		if ( class_exists( '\Elementor\Plugin', false ) && isset( \Elementor\Plugin::$instance->documents ) ) {
			try {
				$doc = \Elementor\Plugin::$instance->documents->get( (int) $id, false );
				if ( $doc && method_exists( $doc, 'save' ) ) {
					// El núcleo guarda con wp_slash y puede sanear valores: basta con que lo haya guardado.
					return false !== $doc->save( array( 'settings' => $new ) );
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		update_post_meta( (int) $id, '_elementor_page_settings', wp_slash( $new ) );
		return get_post_meta( (int) $id, '_elementor_page_settings', true ) == $new; // phpcs:ignore Universal.Operators.StrictComparisonOperators -- la meta puede volver con números como texto.
	}

	/** En la vista previa de las páginas del asistente, el kit activo es el nuevo (sin cambiar el del sitio). */
	public static function preview_kit( $pre ) {
		static $busy = false;
		if ( $busy || false !== $pre ) {
			return $pre;
		}
		$busy = true;
		try {
			$r = self::get();
			if ( empty( $r['kit'] ) || ! empty( $r['design_active'] ) || ! self::previewing() ) {
				return $pre;
			}
			$status = get_post_status( (int) $r['kit'] );
			return $status && 'trash' !== $status ? (int) $r['kit'] : $pre;
		} finally {
			$busy = false;
		}
	}

	/**
	 * Al publicar: el kit nuevo pasa a ser el activo y el encabezado y el pie nuevos ganan a los que ya había (prioridad
	 * manual del constructor de temas y el filtro de prioridades). Lo anterior se guarda (`previous_design`) y no se
	 * borra ni se cambia, para poder volver (revert_design()).
	 */
	private static function apply_design( array $r ) {
		if ( empty( $r['previous_design'] ) ) {
			// Con la copia exacta de sus colores globales: «Volver al diseño anterior» los deja tal cual estaban.
			$prev_kit = (int) get_option( 'elementor_active_kit', 0 );
			$prev_set = $prev_kit ? get_post_meta( $prev_kit, '_elementor_page_settings', true ) : array();
			$r['previous_design'] = array( 'kit' => $prev_kit, 'parts' => self::live_parts(), 'colors' => is_array( $prev_set ) ? array_intersect_key( $prev_set, array_flip( array( 'system_colors', 'custom_colors' ) ) ) : array(), 'fp' => Digitalisimo_AI_Site_Look::fingerprint( $prev_set ) );
		}
		$kit = (int) ( $r['kit'] ?? 0 );
		if ( $kit && get_post( $kit ) ) {
			if ( 'publish' !== get_post_status( $kit ) ) {
				wp_update_post( array( 'ID' => $kit, 'post_status' => 'publish' ) );
			}
			update_option( 'elementor_active_kit', $kit );
		}
		foreach ( array( 'header', 'footer' ) as $part ) {
			$id = (int) ( $r[ $part ] ?? 0 );
			if ( $id && get_post( $id ) ) {
				self::priority( $id, true );
			}
		}
		$r['design_active'] = time();
		unset( $r['reverted'] );
		return $r;
	}

	/**
	 * ¿Se rehacen hoy los colores del kit nuevo al publicarlo? Sólo un borrador NUNCA publicado, con la paleta fija vieja
	 * sin que la persona la eligiera, en un sitio que ya tenía diseño propio (el bug original). Un sitio desde cero se
	 * publica con la paleta de su vista previa (lo que vio es lo que aprobó) y un diseño ya publicado no se recalcula al
	 * volver a ponerlo (revisión del 2026-12-04).
	 */
	public static function legacy_kit( array $r, array $profile ) {
		$id = (int) ( $r['kit'] ?? 0 );
		if ( ! $id || ! empty( $profile['colors'] ) || ! empty( $r['published'] ) || ! empty( $r['previous_design'] ) ) {
			return false;
		}
		$own = array_key_exists( 'keep_style', $r ) ? ! empty( $r['keep_style'] ) : Digitalisimo_AI_Site_Look::own_design();
		if ( ! $own ) {
			return false;
		}
		$set = get_post_meta( $id, '_elementor_page_settings', true );
		return is_array( $set ) && ! Digitalisimo_AI_Site_Look::marked( $id ) && '' !== Digitalisimo_AI_Site_Look::legacy( $set );
	}

	private static function refresh_legacy_kit( array $r, array $profile ) {
		if ( ! self::legacy_kit( $r, $profile ) ) {
			return;
		}
		$before = get_post_meta( (int) $r['kit'], '_elementor_page_settings', true );
		self::apply_kit( $profile, array( 'colors' ) );
		$after = get_post_meta( (int) $r['kit'], '_elementor_page_settings', true );
		$color = function ( $set ) {
			return array_intersect_key( array_column( (array) ( is_array( $set ) ? $set['system_colors'] ?? array() : array() ), 'color', '_id' ), array_flip( array( 'primary', 'secondary', 'accent', 'text' ) ) );
		};
		// Lo que el borrador lleva escrito tal cual (degradados de Inicio…) pasa también a los colores rehechos: lo
		// publicado es coherente con la tarjeta (revisión del 2026-12-04).
		$docs = array();
		foreach ( array_merge( array_values( (array) ( $r['pages'] ?? array() ) ), array( (int) ( $r['header'] ?? 0 ), (int) ( $r['footer'] ?? 0 ) ) ) as $id ) {
			if ( (int) $id && get_post( (int) $id ) ) {
				$docs[ (int) $id ] = self::rebuildable( (int) $id );
			}
		}
		Digitalisimo_AI_Site_Look::repaint( array_keys( $docs ), $color( $before ), $color( $after ), $profile );
		foreach ( $docs as $id => $clean ) {
			if ( $clean && ! self::rebuildable( $id ) ) {
				self::stamp( $id );
			}
		}
	}

	/**
	 * Los ajustes que tendrá el kit nuevo al publicarlo (con los colores rehechos si traía la paleta vieja): lo que la
	 * tarjeta compara con el kit activo para decir qué cambia.
	 */
	public static function kit_to_publish() {
		$r       = self::get();
		$profile = Digitalisimo_AI_Site_Profile::get();
		$set     = (int) ( $r['kit'] ?? 0 ) ? get_post_meta( (int) $r['kit'], '_elementor_page_settings', true ) : array();
		$set     = is_array( $set ) ? $set : array();
		if ( self::legacy_kit( $r, $profile ) ) {
			$all = Digitalisimo_AI_Site_Design::kit_settings( self::style( $r, $profile ) );
			foreach ( array( 'system_colors', 'custom_colors' ) as $list ) {
				$want = array_column( (array) $all[ $list ], 'color', '_id' );
				foreach ( (array) ( $set[ $list ] ?? array() ) as $i => $row ) {
					if ( is_array( $row ) && isset( $want[ $row['_id'] ?? '' ] ) ) {
						$set[ $list ][ $i ]['color'] = $want[ $row['_id'] ];
					}
				}
			}
		}
		return $set;
	}

	/** Grupos del diseño del kit, en llano, y sus claves. */
	const KIT_GROUPS = array(
		'tus colores de marca' => '/^system_colors$/',
		'tu letra'             => '/^(system_typography|body_typography_font_family|h[1-6]_typography_font_family)$/',
		'los botones'          => '/^button_/',
		'los títulos'          => '/^h[1-6]_(color|typography_(?!font_family).+)$/',
		'el fondo'             => '/^body_background_(color|image|color_b|gradient_[a-z_]+)$/',
		'el color del texto'   => '/^body_color$/',
		'los enlaces'          => '/^link_/',
		'el ancho'             => '/^container_width$/',
	);

	/** Qué grupos del diseño cambian y cuáles se conservan entre dos ajustes del kit: [ cambian, se conservan ]. */
	public static function kit_changes( array $from, array $to ) {
		$change = array();
		$keep   = array();
		foreach ( self::KIT_GROUPS as $label => $re ) {
			if ( 'tu letra' === $label ) {
				// La letra que se ve: la de títulos y la del texto, antes y después.
				$same = self::families( $from ) === self::families( $to ) || ( ! array_filter( self::families( $from ) ) && class_exists( 'Digitalisimo_AI_Site_Look' ) && array_values( Digitalisimo_AI_Site_Look::fonts() ) === array_values( self::families( $to ) ) );
				if ( $same ) {
					$keep[] = $label;
				} else {
					$change[] = $label;
				}
				continue;
			}
			$a = array();
			$b = array();
			foreach ( $from as $k => $v ) {
				if ( preg_match( $re, (string) $k ) ) {
					$a[ $k ] = self::comparable( $k, $v );
				}
			}
			foreach ( $to as $k => $v ) {
				if ( preg_match( $re, (string) $k ) ) {
					$b[ $k ] = self::comparable( $k, $v );
				}
			}
			foreach ( array( 'from', 'to' ) as $side ) {
				$g = (array) ( ${$side}['__globals__'] ?? array() );
				foreach ( $g as $k => $v ) {
					if ( preg_match( $re, (string) $k ) ) {
						if ( 'from' === $side ) {
							$a[ 'g:' . $k ] = $v;
						} else {
							$b[ 'g:' . $k ] = $v;
						}
					}
				}
			}
			// En las listas globales sólo cuentan las filas que ya existían: agregar una nueva no cambia lo que se ve.
			foreach ( array( 'system_colors', 'system_typography' ) as $list ) {
				if ( isset( $a[ $list ], $b[ $list ] ) && is_array( $a[ $list ] ) && is_array( $b[ $list ] ) && $a[ $list ] ) {
					$b[ $list ] = array_intersect_key( $b[ $list ], $a[ $list ] );
				}
			}
			ksort( $a );
			ksort( $b );
			if ( $a == $b ) { // phpcs:ignore Universal.Operators.StrictComparisonOperators -- números como texto.
				$keep[] = $label;
			} else {
				$change[] = $label;
			}
		}
		return array( $change, $keep );
	}

	/** La letra de títulos y la del texto que pinta un kit (lo propio del cuerpo y los títulos gana a la global). */
	private static function families( array $set ) {
		$sys = array_column( (array) ( $set['system_typography'] ?? array() ), 'typography_font_family', '_id' );
		$h   = (string) ( $set['h1_typography_font_family'] ?? ( $sys['primary'] ?? '' ) );
		$b   = (string) ( $set['body_typography_font_family'] ?? ( $sys['text'] ?? '' ) );
		return array( 'headings' => '' !== $h ? $h : ( $sys['primary'] ?? '' ), 'body' => '' !== $b ? $b : ( $sys['text'] ?? '' ) );
	}

	/** Lo que se compara de una clave: en las listas globales, sólo el color o la familia de cada fila por su _id. */
	private static function comparable( $key, $value ) {
		if ( in_array( $key, array( 'system_colors', 'system_typography' ), true ) && is_array( $value ) ) {
			$out = array();
			foreach ( $value as $row ) {
				if ( is_array( $row ) && isset( $row['_id'] ) ) {
					$out[ $row['_id'] ] = strtoupper( (string) ( $row['color'] ?? ( $row['typography_font_family'] ?? '' ) ) );
				}
			}
			ksort( $out );
			return $out;
		}
		return $value;
	}

	/** Los encabezados y pies publicados que ya tenía el sitio (para el registro de lo anterior). */
	private static function live_parts() {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_col' ) ) {
			return array();
		}
		$out = array();
		foreach ( array( 'header', 'footer' ) as $part ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- una vez al publicar.
			$out[ $part ] = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_template_type' WHERE p.post_type = 'elementor_library' AND p.post_status = 'publish' AND m.meta_value = %s", $part ) ) );
		}
		return $out;
	}

	/** Prioridad manual 1 (gana a las demás) en el encabezado o el pie nuevos, o se quita al volver al diseño anterior. */
	private static function priority( $id, $on ) {
		$settings = get_post_meta( (int) $id, '_elementor_page_settings', true );
		$settings = is_array( $settings ) ? $settings : array();
		if ( $on ) {
			$settings['digitalisimo_tb_priority'] = 1;
		} else {
			unset( $settings['digitalisimo_tb_priority'] );
		}
		update_post_meta( (int) $id, '_elementor_page_settings', wp_slash( $settings ) );
	}

	/**
	 * «Volver al diseño anterior» (ya publicado): el kit que tenía el sitio vuelve a ser el activo y el encabezado y el
	 * pie nuevos pasan a borrador, así vuelven a verse los de antes (que nunca se tocaron). Las páginas siguen igual.
	 * Se puede volver al nuevo con «Publicar todo».
	 */
	public static function revert_design() {
		$r = self::get();
		if ( empty( $r['published'] ) || empty( $r['design_active'] ) ) {
			return new WP_Error( 'digitalisimo_site_no_design', 'Tu sitio no tiene un diseño nuevo publicado que se pueda quitar.', array( 'status' => 409 ) );
		}
		$lock = class_exists( 'Digitalisimo_AI_Assistant_Guard' ) ? Digitalisimo_AI_Assistant_Guard::lock( self::LOCK, 300 ) : true;
		if ( ! $lock ) {
			return new WP_Error( 'digitalisimo_site_busy', 'Tu sitio se está publicando en este momento; inténtalo en un minuto.', array( 'status' => 409 ) );
		}
		try {
			$r    = self::get( true );
			$prev = (int) ( $r['previous_design']['kit'] ?? 0 );
			$kept = ! ( $prev && get_post( $prev ) && 'trash' !== get_post_status( $prev ) );
			$changed = false;
			if ( ! $kept ) {
				update_option( 'elementor_active_kit', $prev );
				// El kit de antes nunca se tocó: vuelve tal cual, con su paleta exacta. Si alguien lo cambió después de
				// publicar el diseño nuevo, esos cambios se quedan (no se repone una copia vieja encima) y se avisa.
				$fp      = (string) ( $r['previous_design']['fp'] ?? '' );
				$changed = '' !== $fp && Digitalisimo_AI_Site_Look::fingerprint( get_post_meta( $prev, '_elementor_page_settings', true ) ) !== $fp;
			}
			foreach ( array( 'header', 'footer' ) as $part ) {
				$id = (int) ( $r[ $part ] ?? 0 );
				if ( $id && get_post( $id ) ) {
					$clean = self::rebuildable( $id );
					self::priority( $id, false );
					wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
					if ( $clean ) {
						self::stamp( $id );
					}
				}
			}
			unset( $r['design_active'] );
			$r['reverted'] = time();
			delete_option( self::ACTIVE_OPTION );
			self::put( $r );
			self::flush_css();
			$out         = self::summary( $r );
			$out['note'] = ( $kept
				? 'Listo: tu sitio volvió a su encabezado y su pie de antes. Los colores y la letra se quedan como están porque tu sitio no tenía un diseño propio guardado antes. Tus páginas nuevas siguen ahí; con «Volver al diseño nuevo» lo recuperas.'
				: 'Listo: tu sitio volvió a su diseño anterior (colores, letra, encabezado y pie). Tus páginas nuevas siguen ahí; con «Volver al diseño nuevo» lo recuperas.' ) . ( ! empty( $changed ) ? ' Tu diseño de antes tuvo cambios después de publicar el nuevo; se queda con esos cambios.' : '' );
			return $out;
		} finally {
			if ( is_string( $lock ) && class_exists( 'Digitalisimo_AI_Assistant_Guard' ) ) {
				Digitalisimo_AI_Assistant_Guard::unlock( $lock );
			}
		}
	}

	public static function flush_css() {
		if ( class_exists( '\Elementor\Plugin', false ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			try {
				\Elementor\Plugin::$instance->files_manager->clear_cache();
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		$module = '\ElementorPro\Modules\ThemeBuilder\Module';
		if ( class_exists( $module, false ) ) {
			try {
				$module::instance()->get_conditions_manager()->get_cache()->regenerate();
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
	}

	/** El menú principal (sin ubicación hasta publicar). */
	private static function ensure_menu( array $r, array $profile ) {
		$menu = (int) ( $r['menu'] ?? 0 );
		if ( $menu && function_exists( 'wp_get_nav_menu_object' ) && wp_get_nav_menu_object( $menu ) ) {
			return $r;
		}
		if ( ! function_exists( 'wp_create_nav_menu' ) ) {
			return $r;
		}
		$name = 'Menú de ' . $profile['name'];
		$try  = $name;
		for ( $i = 2; $i < 20 && wp_get_nav_menu_object( $try ); $i++ ) {
			$try = $name . ' ' . $i;
		}
		$id = wp_create_nav_menu( $try );
		if ( is_wp_error( $id ) ) {
			return $r;
		}
		$obj            = wp_get_nav_menu_object( $id );
		$r['menu']      = (int) $id;
		$r['menu_slug'] = $obj ? (string) $obj->slug : '';
		return $r;
	}

	/** Un elemento del menú por página, en orden, sin duplicar. */
	public static function sync_menu( array $r, $live = false ) {
		$menu = (int) ( $r['menu'] ?? 0 );
		if ( ! $menu || ! function_exists( 'wp_update_nav_menu_item' ) ) {
			return $r;
		}
		$have = array();
		foreach ( (array) wp_get_nav_menu_items( $menu, array( 'post_status' => 'any' ) ) as $item ) {
			$have[ (int) $item->object_id ] = (int) $item->ID;
		}
		$order  = 1;
		$parent = 0;
		$keys   = array_values( array_unique( array_merge( Digitalisimo_AI_Site_Profile::pages( Digitalisimo_AI_Site_Profile::get() ), array_keys( (array) $r['pages'] ) ) ) );
		foreach ( $keys as $key ) {
			$id = (int) ( $r['pages'][ $key ] ?? 0 );
			if ( ! $id || ! get_post( $id ) || 'trash' === get_post( $id )->post_status || ( $live && 'publish' !== get_post( $id )->post_status ) ) {
				continue;
			}
			// Las páginas de cada servicio van dentro de «Servicios» en el menú.
			$child = 0 === strpos( $key, 'servicio-' );
			if ( empty( $have[ $id ] ) ) {
				$item = wp_update_nav_menu_item(
					$menu,
					0,
					array(
						'menu-item-title'     => Digitalisimo_AI_Site_Profile::page_label( $key, Digitalisimo_AI_Site_Profile::get() ),
						'menu-item-object'    => 'page',
						'menu-item-object-id' => $id,
						'menu-item-type'      => 'post_type',
						'menu-item-status'    => 'publish',
						'menu-item-position'  => $order,
						'menu-item-parent-id' => $child ? $parent : 0,
					)
				);
				$have[ $id ] = is_wp_error( $item ) ? 0 : (int) $item;
			}
			if ( 'servicios' === $key ) {
				$parent = (int) $have[ $id ];
			}
			$order++;
		}
		return $r;
	}

	/* ------------------------------------------------------------------ */
	/* Lo que se ve.                                                        */
	/* ------------------------------------------------------------------ */

	/** El resumen para la pantalla y para el Asistente (sin nada técnico a la vista: `id` sólo para el modelo). */
	public static function summary( ?array $r = null ) {
		$r     = null === $r ? self::get() : $r;
		$pages = array();
		foreach ( (array) ( $r['pages'] ?? array() ) as $key => $id ) {
			$post = get_post( (int) $id );
			if ( ! $post || 'trash' === $post->post_status ) {
				continue;
			}
			$pages[] = array(
				'key'     => $key,
				'title'   => (string) $post->post_title,
				'id'      => (int) $id,
				'status'  => 'publish' === $post->post_status ? 'publicada' : 'borrador',
				'preview' => self::preview_url( (int) $id ),
				'edit'    => self::edit_url( (int) $id ),
				'edited'  => ! self::rebuildable( (int) $id ),
			);
		}
		$steps  = (array) ( $r['steps'] ?? array() );
		$cursor = (int) ( $r['cursor'] ?? 0 );
		return array(
			'status'    => (string) ( $r['status'] ?? 'none' ),
			'done'      => in_array( $r['status'] ?? '', array( 'ready', 'published' ), true ),
			'progress'  => $steps ? (int) round( 100 * min( $cursor, count( $steps ) ) / count( $steps ) ) : 0,
			'next'      => isset( $steps[ $cursor ] ) ? self::step_label( $steps[ $cursor ] ) : '',
			'pages'     => $pages,
			'header'    => (int) ( $r['header'] ?? 0 ),
			'footer'    => (int) ( $r['footer'] ?? 0 ),
			'ai'        => 'ia' === ( $r['source'] ?? '' ),
			// Lo que se pidió a la IA y quedó con los textos de base (en palabras; '' si nada).
			'base_texts' => empty( $r['base_texts'] ) ? '' : Digitalisimo_AI_Site_Texts::part_names( (array) $r['base_texts'], Digitalisimo_AI_Site_Profile::get() ),
			'notes'     => array_values( array_unique( array_filter( array_merge( array( self::base_note( $r ) ), (array) ( $r['notes'] ?? array() ) ) ) ) ),
			'skipped'   => (array) ( $r['skipped'] ?? array() ),
			'published' => (int) ( $r['published'] ?? 0 ),
			'home'      => isset( $r['pages']['inicio'] ) ? self::preview_url( (int) $r['pages']['inicio'] ) : '',
			'kit'       => (int) ( $r['kit'] ?? 0 ),
			'has_logo'  => (bool) Digitalisimo_AI_Site_Profile::get()['logo'],
			'reverted'  => ! empty( $r['reverted'] ),
			'pending'   => count( (array) ( $r['pending'] ?? array() ) ),
			'level'     => Digitalisimo_AI_Site_Profile::level( Digitalisimo_AI_Site_Profile::get() ),
			'expand'    => in_array( $r['status'] ?? '', array( 'ready', 'published' ), true ) ? self::expand_estimate( Digitalisimo_AI_Site_Profile::get() ) : array(),
			'posts'     => count( (array) ( $r['posts'] ?? array() ) ),
			'design'    => self::design_words( $r ),
			'round'     => (int) ( $r['round'] ?? 0 ),
			'active'    => ! empty( $r['design_active'] ),
			'can_revert' => ! empty( $r['published'] ) && ! empty( $r['design_active'] ) && ! empty( $r['previous_design'] ),
			// Hay algo que publicar: páginas en borrador o lo que «Ampliar sitio web» dejó pendiente en un sitio publicado.
			'can_publish' => empty( $r['published'] ) || ! empty( $r['pending'] ) || (bool) array_filter( array_map( 'intval', (array) ( $r['pages'] ?? array() ) ), function ( $id ) { return 'draft' === get_post_status( $id ); } ),
		);
	}

	/** El aviso de los textos de base, con lo que falta HOY (corregir una página la quita del aviso). */
	private static function base_note( array $r ) {
		return Digitalisimo_AI_Site_Texts::missing_note( (array) ( $r['base_texts'] ?? array() ), Digitalisimo_AI_Site_Profile::get(), (string) ( $r['base_why'] ?? '' ), 'ia' === ( $r['source'] ?? '' ), ! empty( $r['published'] ) );
	}

	/** El diseño en palabras llanas para la pantalla («letra Montserrat y Roboto, esquinas suaves…»). */
	private static function design_words( array $r ) {
		if ( empty( $r['design'] ) ) {
			return '';
		}
		$d      = (array) $r['design'];
		$corner = (int) ( $d['radius'] ?? 0 );
		$corner = $corner <= 2 ? 'esquinas rectas' : ( $corner <= 10 ? 'esquinas apenas redondeadas' : 'esquinas redondeadas' );
		$cards  = array( 'soft' => 'tarjetas con sombra suave', 'lifted' => 'tarjetas con sombra marcada', 'outline' => 'tarjetas con borde fino', 'none' => 'tarjetas planas' );
		return 'Letra ' . ( $d['fonts']['headings'] ?? '' ) . ( ( $d['fonts']['body'] ?? '' ) !== ( $d['fonts']['headings'] ?? '' ) ? ' para títulos y ' . ( $d['fonts']['body'] ?? '' ) . ' para el texto' : '' ) . ', ' . $corner . ' y ' . ( $cards[ $d['cards'] ?? '' ] ?? 'tarjetas' ) . '.';
	}

	public static function preview_url( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post ) {
			return '';
		}
		if ( 'publish' === $post->post_status ) {
			return get_permalink( $post );
		}
		return function_exists( 'get_preview_post_link' ) ? (string) get_preview_post_link( $post ) : add_query_arg( array( 'page_id' => (int) $id, 'preview' => 'true' ), home_url( '/' ) );
	}

	public static function edit_url( $id ) {
		$id = (int) $id;
		return self::elementor() ? admin_url( 'post.php?post=' . $id . '&action=elementor' ) : admin_url( 'post.php?post=' . $id . '&action=edit' );
	}

	/* ------------------------------------------------------------------ */
	/* Vista previa con la cabecera, el pie y los colores aún sin publicar. */
	/* ------------------------------------------------------------------ */

	/** ¿Esta vista es una página del asistente que la persona puede editar (vista previa)? */
	public static function previewing() {
		if ( is_admin() || ! function_exists( 'is_singular' ) || ! is_singular() ) {
			return false;
		}
		$id = (int) get_queried_object_id();
		if ( ! $id || '' === (string) get_post_meta( $id, self::PAGE_META, true ) || ! current_user_can( 'edit_post', $id ) ) {
			return false;
		}
		$r = self::get();
		return empty( $r['published'] ) || 'publish' !== get_post_status( $id );
	}

	/** El constructor de temas sólo usa plantillas publicadas: en la vista previa, la cabecera y el pie en borrador. */
	public static function preview_parts( $priorities, $location ) {
		if ( ! in_array( $location, array( 'header', 'footer' ), true ) ) {
			return $priorities;
		}
		// Publicado: el encabezado y el pie nuevos van primero (ganan a los que ya tenía el sitio, que no se tocan).
		$active = get_option( self::ACTIVE_OPTION, array() );
		$live   = is_array( $active ) ? (int) ( $active[ $location ] ?? 0 ) : 0;
		if ( $live && 'publish' === get_post_status( $live ) ) {
			return array( $live => 0 ) + (array) $priorities;
		}
		if ( ! self::previewing() ) {
			return $priorities;
		}
		$r  = self::get();
		$id = (int) ( $r[ $location ] ?? 0 );
		if ( $id && 'draft' === get_post_status( $id ) ) {
			return array( $id => 1 );
		}
		return $priorities;
	}

	/** Los colores y tipografías anotados, sobre los del kit, sólo en la vista previa (el kit cambia al publicar). */
	public static function preview_style() {
		if ( ! self::previewing() ) {
			return;
		}
		$r = self::get();
		// Con kit nuevo, la vista previa ya usa ese kit (preview_kit()); esto sólo queda para un sitio sin kit propio.
		if ( ! empty( $r['published'] ) || ! empty( $r['kit'] ) ) {
			return;
		}
		echo "<style id=\"digitalisimo-site-preview\">\n" . self::kit_css( Digitalisimo_AI_Site_Profile::get() ) . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- colores validados #RRGGBB y fuentes [A-Za-z0-9 ].
	}

	public static function kit_css( array $profile ) {
		$style = self::style( array( 'choices' => array() ) + self::get(), $profile );
		$c     = $style['palette'];
		$f     = $style['fonts'];
		$css   = 'body[class*="elementor-kit-"],body{';
		foreach ( $c as $role => $hex ) {
			$css .= '--e-global-color-' . Digitalisimo_AI_Site_Design::color_id( $role ) . ':' . $hex . ' !important;';
		}
		foreach ( array( 'primary' => $f['headings'], 'secondary' => $f['headings'], 'text' => $f['body'], 'accent' => $f['body'] ) as $role => $font ) {
			$css .= '--e-global-typography-' . $role . '-font-family:"' . $font . '" !important;';
		}
		return $css . "}\n";
	}

	/* ------------------------------------------------------------------ */
	/* Publicar todo.                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Publica el sitio de una vez: las páginas en borrador del asistente, la cabecera y el pie, el menú en sus
	 * ubicaciones, la portada, el nombre y el logo, los colores y tipografías del kit, DIGITALÍSIMO SEO y lo básico de
	 * WooCommerce (sin productos de muestra). Guarda antes lo que había (`previous`).
	 *
	 * @param int[] $only Sólo estas páginas (vacío: todas).
	 */
	public static function publish( array $only = array(), $design = false ) {
		$r = self::get();
		if ( empty( $r['pages'] ) || 'building' === ( $r['status'] ?? '' ) ) {
			return new WP_Error( 'digitalisimo_site_not_ready', 'Todavía no hay un sitio listo para publicar.', array( 'status' => 409 ) );
		}
		$lock = class_exists( 'Digitalisimo_AI_Assistant_Guard' ) ? Digitalisimo_AI_Assistant_Guard::lock( self::LOCK, 300 ) : true;
		if ( ! $lock ) {
			return new WP_Error( 'digitalisimo_site_busy', 'Tu sitio se está construyendo o publicando en otra pestaña; espera un momento.', array( 'status' => 409 ) );
		}
		try {
			$r       = self::get( true );
			$profile = Digitalisimo_AI_Site_Profile::get();
			$first   = empty( $r['published'] );
			if ( $first && empty( $r['previous'] ) ) {
				$r['previous'] = self::snapshot(); // Una sola vez: un reintento tras un corte no copia lo ya cambiado.
				self::put( $r );
			}
			// La primera vez, Inicio va siempre (es la portada) aunque se pidan sólo algunas páginas.
			if ( $first && $only && ! empty( $r['pages']['inicio'] ) ) {
				$only[] = (int) $r['pages']['inicio'];
			}
			$done = array();
			foreach ( (array) $r['pages'] as $key => $id ) {
				$post = get_post( (int) $id );
				if ( ! $post || 'draft' !== $post->post_status || ( $only && ! in_array( (int) $id, array_map( 'intval', $only ), true ) ) ) {
					continue;
				}
				$clean = self::rebuildable( (int) $id );
				wp_update_post( array( 'ID' => (int) $id, 'post_status' => 'publish' ) );
				if ( $clean ) {
					self::stamp( (int) $id ); // Publicar no es un cambio a mano (lo editado a mano sigue siéndolo).
				}
				$done[] = $key;
			}
			foreach ( (array) ( $r['posts'] ?? array() ) as $pid ) {
				if ( 'draft' === get_post_status( (int) $pid ) && ! $only ) {
					wp_update_post( array( 'ID' => (int) $pid, 'post_status' => 'publish' ) );
				}
			}
			$r = self::sync_menu( $r, true );
			// En vivo, el menú sólo lleva páginas publicadas: las que siguen en borrador salen y vuelven al publicarlas.
			foreach ( (array) $r['pages'] as $key => $id ) {
				if ( 'publish' !== get_post_status( (int) $id ) ) {
					self::remove_from_menu( $r, (int) $id );
				}
			}
			// El diseño nuevo (kit, encabezado y pie) queda activo; el anterior se guarda sin tocarlo. También al volver a
			// publicar después de «volver al diseño anterior».
			// Después de «Volver al diseño anterior», el diseño nuevo sólo vuelve si se pide explícitamente ($design).
			if ( $first || ( ! empty( $r['reverted'] ) && $design ) ) {
				foreach ( array( 'header', 'footer' ) as $part ) {
					$id = (int) ( $r[ $part ] ?? 0 );
					if ( $id && 'draft' === get_post_status( $id ) ) {
						$clean = self::rebuildable( $id );
						wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
						self::conditions( $id );
						if ( $clean ) {
							self::stamp( $id );
						}
					}
				}
				// Un borrador hecho antes del 2026-12-04 trae en su kit la paleta fija vieja: se rehace con la regla de hoy
				// (la misma que dice la tarjeta) antes de activarlo.
				self::refresh_legacy_kit( $r, $profile );
				$r = self::apply_design( $r );
				update_option( self::ACTIVE_OPTION, array( 'header' => (int) ( $r['header'] ?? 0 ), 'footer' => (int) ( $r['footer'] ?? 0 ) ), true );
			}
			// Lo que «Ampliar sitio web» dejó pendiente en un sitio publicado (Inicio, encabezado, pie y las páginas con más
			// secciones) se pone al día al publicarlo todo, ya con los enlaces a las páginas nuevas publicadas.
			if ( ! empty( $r['pending'] ) ) {
				foreach ( (array) $r['pending'] as $key ) {
					if ( in_array( $key, array( 'header', 'footer' ), true ) ) {
						$r = self::save_part( $r, $profile, $key );
					} elseif ( ! empty( $r['pages'][ $key ] ) && self::rebuildable( (int) $r['pages'][ $key ] ) ) {
						$r = self::save_page( $r, $profile, $key );
					}
				}
				unset( $r['pending'] );
			}
			if ( $first ) {
				self::apply_site( $r, $profile );
				Digitalisimo_AI_Site_Profile::seo_sync( $profile, (array) ( $r['texts'] ?? array() ) );
				if ( 'store' === Digitalisimo_AI_Site_Profile::site_type( $profile ) ) {
					self::woo_basics( $profile );
				}
				$r['published'] = time();
			}
			$r['status'] = 'published';
			self::put( $r );
			self::flush_css();
			$summary          = self::summary( $r );
			$summary['pages_published'] = $done;
			$summary['url']   = home_url( '/' );
			return $summary;
		} finally {
			if ( is_string( $lock ) && class_exists( 'Digitalisimo_AI_Assistant_Guard' ) ) {
				Digitalisimo_AI_Assistant_Guard::unlock( $lock );
			}
		}
	}

	/** Lo que había antes de publicar (para poder volver atrás a mano). */
	private static function snapshot() {
		$kit = (int) get_option( 'elementor_active_kit', 0 );
		return array(
			'blogname'           => (string) get_option( 'blogname' ),
			'blogdescription'    => (string) get_option( 'blogdescription' ),
			'show_on_front'      => (string) get_option( 'show_on_front' ),
			'page_on_front'      => (int) get_option( 'page_on_front' ),
			'custom_logo'        => function_exists( 'get_theme_mod' ) ? (int) get_theme_mod( 'custom_logo' ) : 0,
			'site_icon'          => (int) get_option( 'site_icon' ),
			'nav_menu_locations' => function_exists( 'get_theme_mod' ) ? (array) get_theme_mod( 'nav_menu_locations', array() ) : array(),
			'kit'                => $kit ? get_post_meta( $kit, '_elementor_page_settings', true ) : array(),
			'kit_id'             => $kit,
			'seo'                => get_option( 'digitalisimo_integrations_options', array() ),
		);
	}

	/** Nombre, lema, logo, portada y ubicaciones del menú. */
	private static function apply_site( array $r, array $profile ) {
		// El nombre y la descripción que la persona confirmó en «Crear mi sitio» (la pantalla le muestra los que ya tenía
		// el sitio para que los cambie o los deje).
		update_option( 'blogname', Digitalisimo_AI_Site_Profile::site_name( $profile ) );
		$tag     = (string) get_option( 'blogdescription' );
		$default = array( '', 'Just another WordPress site', 'Otro sitio realizado con WordPress', 'Un sitio WordPress más', 'Otro sitio más de WordPress' );
		if ( '' !== trim( (string) $profile['tagline'] ) || in_array( $tag, $default, true ) ) {
			update_option( 'blogdescription', Digitalisimo_AI_Site_Profile::tagline( $profile ) );
		}
		if ( $profile['logo'] && function_exists( 'set_theme_mod' ) ) {
			// El logo del tema: la versión que contrasta con el encabezado (blanco).
			$main = Digitalisimo_AI_Site_Profile::logo_for( $profile, '#FFFFFF' );
			set_theme_mod( 'custom_logo', (int) ( $main['id'] ? $main['id'] : $profile['logo'] ) );
			// El icono del sitio: el primer logo o icono cuadrado de 512 px o más (si no había uno).
			foreach ( array_merge( (array) ( $profile['logos'] ?? array() ), array( (int) $profile['logo'] ) ) as $cand ) {
				$meta = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( (int) $cand ) : array();
				if ( ! get_option( 'site_icon' ) && is_array( $meta ) && ! empty( $meta['width'] ) && (int) $meta['width'] === (int) ( $meta['height'] ?? 0 ) && (int) $meta['width'] >= 512 ) {
					update_option( 'site_icon', (int) $cand );
				}
			}
		}
		// Sin logo ni icono cuadrado: el icono del sitio con la inicial sobre su color (si no había uno).
		if ( ! get_option( 'site_icon' ) ) {
			$icon = self::initial_icon( $profile );
			if ( $icon ) {
				update_option( 'site_icon', $icon );
			}
		}
		if ( ! empty( $r['pages']['inicio'] ) ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', (int) $r['pages']['inicio'] );
		}
		if ( ! empty( $r['menu'] ) && function_exists( 'set_theme_mod' ) ) {
			$locations  = (array) get_theme_mod( 'nav_menu_locations', array() );
			$registered = function_exists( 'get_registered_nav_menus' ) ? array_keys( (array) get_registered_nav_menus() ) : array( 'menu-1', 'menu-2' );
			// La principal (la del encabezado: la primera que registra el tema) lleva el menú del sitio; las demás, sólo si
			// estaban vacías (un menú del pie, legal o de redes que ya existía se queda).
			foreach ( $registered as $i => $loc ) {
				if ( 0 === $i || empty( $locations[ $loc ] ) ) {
					$locations[ $loc ] = (int) $r['menu'];
				}
			}
			set_theme_mod( 'nav_menu_locations', $locations );
		}
	}

	/** Un icono de 512 px con la inicial del sitio sobre su color de botón (GD; se guarda en la biblioteca). */
	public static function initial_icon( array $profile ) {
		if ( ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'wp_upload_dir' ) || ! function_exists( 'wp_insert_attachment' ) ) {
			return 0;
		}
		$pal    = self::style( self::get(), $profile )['palette'];
		$name   = trim( Digitalisimo_AI_Site_Profile::site_name( $profile ) );
		$letter = strtoupper( remove_accents( function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 1 ) : substr( $name, 0, 1 ) ) );
		$letter = preg_match( '/^[A-Z0-9]$/', $letter ) ? $letter : 'S';
		$small  = imagecreatetruecolor( 16, 16 );
		list( $r, $g, $b ) = sscanf( $pal['button'], '#%02x%02x%02x' );
		imagefill( $small, 0, 0, imagecolorallocate( $small, $r, $g, $b ) );
		list( $r, $g, $b ) = sscanf( $pal['on_button'], '#%02x%02x%02x' );
		imagestring( $small, 5, 4, 0, $letter, imagecolorallocate( $small, $r, $g, $b ) );
		$im = imagecreatetruecolor( 512, 512 );
		imagecopyresampled( $im, $small, 0, 0, 0, 0, 512, 512, 16, 16 );
		$dir  = wp_upload_dir();
		$base = 'icono-' . sanitize_title( $name ) . '.png';
		$file = trailingslashit( $dir['path'] ) . ( function_exists( 'wp_unique_filename' ) ? wp_unique_filename( $dir['path'], $base ) : $base );
		imagepng( $im, $file );
		Digitalisimo_AI_Site_Profile::free( $im );
		Digitalisimo_AI_Site_Profile::free( $small );
		$id = (int) wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'Icono de ' . $name, 'post_status' => 'inherit' ), $file );
		if ( $id ) {
			if ( ! function_exists( 'wp_generate_attachment_metadata' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/image.php' ) ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}
			if ( function_exists( 'wp_generate_attachment_metadata' ) ) {
				wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
			}
		}
		return $id;
	}

	/**
	 * Los colores (y los que dependen de ellos: fondo oscuro, botón, texto sobre cada color) o las tipografías en el kit
	 * NUEVO de este sitio, nunca en el que ya tenía. Sólo esas claves: lo demás del kit (lo que la persona haya cambiado
	 * en «Ajustes del sitio») se conserva.
	 */
	public static function apply_kit( array $profile, array $what = array( 'colors', 'fonts' ) ) {
		$r  = self::get();
		$id = (int) ( $r['kit'] ?? 0 );
		if ( ! $id || ! get_post( $id ) ) {
			return false;
		}
		$all  = Digitalisimo_AI_Site_Design::kit_settings( self::style( $r, $profile ) );
		$keys = array();
		if ( in_array( 'colors', $what, true ) ) {
			$keys = array_merge( $keys, array( 'system_colors', 'custom_colors', 'body_color', 'link_normal_color', 'link_hover_color', 'button_text_color', 'button_background_color', 'button_hover_text_color', 'button_hover_background_color', 'h1_color', 'h2_color', 'h3_color' ) );
		}
		if ( in_array( 'fonts', $what, true ) ) {
			$keys = array_merge( $keys, array( 'system_typography', 'body_typography_font_family', 'button_typography_font_family', 'h1_typography_font_family', 'h2_typography_font_family', 'h3_typography_font_family' ) );
		}
		$patch = array_intersect_key( $all, array_flip( $keys ) );
		$old   = get_post_meta( $id, '_elementor_page_settings', true );
		$old   = Digitalisimo_AI_Site_Design::strip_globals( is_array( $old ) ? $old : array(), array_keys( $patch ) );
		// Colores y tipografías del sistema: sólo el color (o la familia) de cada uno; lo demás que tengan se queda.
		foreach ( array( 'system_colors', 'custom_colors', 'system_typography' ) as $list ) {
			if ( isset( $patch[ $list ] ) && is_array( $old[ $list ] ?? null ) ) {
				$merged = array_values( $old[ $list ] );
				foreach ( $patch[ $list ] as $want ) {
					$found = false;
					foreach ( $merged as $i => $row ) {
						if ( is_array( $row ) && ( $row['_id'] ?? '' ) === $want['_id'] ) {
							$merged[ $i ] = array_merge( $row, array_intersect_key( $want, array_flip( array( 'color', 'typography_font_family', 'typography_typography', 'typography_font_weight' ) ) ) );
							$found        = true;
						}
					}
					if ( ! $found ) {
						$merged[] = $want;
					}
				}
				$patch[ $list ] = $merged;
			}
		}
		self::kit_save( $id, array_merge( $old, $patch ), true );
		if ( in_array( 'colors', $what, true ) ) {
			Digitalisimo_AI_Site_Look::mark( $id );
		}
		return true;
	}

	/**
	 * Las páginas nuevas pintan con los colores propios del kit (`digi_*`): un kit publicado antes de que existiera alguno
	 * («Texto legible», «Llamada final»…) no lo trae. Se agregan las filas que falten, sin tocar nada más del kit.
	 */
	public static function ensure_ink( array $r, array $profile ) {
		$id = (int) ( $r['kit'] ?? 0 );
		if ( ! $id || ! get_post( $id ) ) {
			return;
		}
		$set = get_post_meta( $id, '_elementor_page_settings', true );
		$set = is_array( $set ) ? $set : array();
		$has = array_column( (array) ( $set['custom_colors'] ?? array() ), '_id' );
		$add = array();
		foreach ( Digitalisimo_AI_Site_Design::KIT_COLORS as $role => $title ) {
			if ( ! in_array( Digitalisimo_AI_Site_Design::color_id( $role ), $has, true ) ) {
				$add[ $role ] = $title;
			}
		}
		if ( ! $add ) {
			return;
		}
		$pal                  = self::style( $r, $profile )['palette'];
		$set['custom_colors'] = array_values( (array) ( $set['custom_colors'] ?? array() ) );
		foreach ( $add as $role => $title ) {
			$set['custom_colors'][] = array( '_id' => Digitalisimo_AI_Site_Design::color_id( $role ), 'title' => $title, 'color' => $pal[ $role ] );
		}
		self::kit_save( $id, $set, true );
	}

	/** Lo básico de la tienda sin inventar nada: país, moneda y dirección si siguen de fábrica, y sus páginas. */
	private static function woo_basics( array $profile ) {
		if ( ! self::woo() ) {
			return;
		}
		$country = (string) get_option( 'woocommerce_default_country', '' );
		if ( '' === $country || 'US:CA' === $country ) {
			update_option( 'woocommerce_default_country', $profile['country'] );
		}
		$currency = (string) ( Digitalisimo_AI_Site_Profile::COUNTRIES[ $profile['country'] ][2] ?? '' );
		$orders   = function_exists( 'wc_get_orders' ) ? wc_get_orders( array( 'limit' => 1, 'return' => 'ids' ) ) : array();
		if ( '' !== $currency && ! $orders && in_array( (string) get_option( 'woocommerce_currency', '' ), array( '', 'USD', 'GBP' ), true ) ) {
			update_option( 'woocommerce_currency', $currency );
		}
		foreach ( array( 'woocommerce_store_address' => $profile['address'], 'woocommerce_store_city' => $profile['city'], 'woocommerce_store_postcode' => $profile['postal'] ) as $key => $value ) {
			if ( '' !== $value && '' === (string) get_option( $key, '' ) ) {
				update_option( $key, $value );
			}
		}
		if ( function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'shop' ) <= 0 && class_exists( 'WC_Install' ) && method_exists( 'WC_Install', 'create_pages' ) ) {
			WC_Install::create_pages();
		}
	}

	/* ------------------------------------------------------------------ */
	/* Correcciones (el Asistente).                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Lo que tocaría una corrección: los documentos (páginas, cabecera, pie) y si cambia algo del sitio entero (`site`:
	 * colores o tipografías ya publicados). `create` si sólo crea una página nueva en borrador.
	 */
	public static function affected( array $input ) {
		$r       = self::get();
		$action  = (string) ( $input['action'] ?? '' );
		$page    = (string) ( $input['page'] ?? '' );
		$ids     = array();
		$site    = false;
		$create  = false;
		switch ( $action ) {
			case 'colors':
				$site = ! empty( $r['published'] );
				$ids  = array_merge( array_values( array_map( 'intval', (array) $r['pages'] ) ), array( (int) ( $r['header'] ?? 0 ), (int) ( $r['footer'] ?? 0 ) ) );
				break;
			case 'fonts':
				// Los títulos llevan la letra en cada página: se rehacen todas (y el kit, si ya está publicado).
				$site = ! empty( $r['published'] );
				$ids  = array_merge( array_values( array_map( 'intval', (array) $r['pages'] ) ), array( (int) ( $r['header'] ?? 0 ), (int) ( $r['footer'] ?? 0 ) ) );
				break;
			case 'add_page':
				$create = empty( $r['pages'][ $page ] ) || ! get_post( (int) $r['pages'][ $page ] );
				if ( ! $create ) {
					$ids[] = (int) $r['pages'][ $page ];
				}
				if ( ! empty( $r['header'] ) ) {
					$ids[] = (int) $r['header']; // El encabezado se rehace para el menú nuevo… sólo si es borrador.
				}
				break;
			case 'redesign':
				// Otro diseño rehace todo lo del asistente (lo editado a mano se queda); publicado, no se puede.
				$site = ! empty( $r['published'] );
				$ids  = array_merge( array_values( array_map( 'intval', (array) $r['pages'] ) ), array( (int) ( $r['header'] ?? 0 ), (int) ( $r['footer'] ?? 0 ) ) );
				break;
			case 'revert':
			case 'modernize':
			case 'restore_brand':
				$site = true;
				break;
			case 'expand':
				// «Ampliar sitio web» rehace lo del asistente sin cambios a mano (lo editado se queda) y agrega páginas.
				$site = ! empty( $r['published'] ) && '' === $page;
				$ids  = '' !== $page ? array( (int) ( $r['pages'][ $page ] ?? 0 ) ) : array_merge( array_values( array_map( 'intval', (array) $r['pages'] ) ), array( (int) ( $r['header'] ?? 0 ), (int) ( $r['footer'] ?? 0 ) ) );
				break;
			case 'contact':
				foreach ( array( 'contacto', 'citas', 'inicio', 'preguntas', 'nosotros' ) as $k ) {
					if ( ! empty( $r['pages'][ $k ] ) ) {
						$ids[] = (int) $r['pages'][ $k ];
					}
				}
				foreach ( array( 'header', 'footer' ) as $part ) {
					if ( ! empty( $r[ $part ] ) ) {
						$ids[] = (int) $r[ $part ];
					}
				}
				break;
			default:
				if ( isset( $r['pages'][ $page ] ) ) {
					$ids[] = (int) $r['pages'][ $page ];
				}
		}
		$ids  = array_values( array_unique( array_filter( $ids ) ) );
		$live = $site;
		foreach ( $ids as $id ) {
			$live = $live || ( get_post( $id ) && 'draft' !== get_post_status( $id ) );
		}
		return array( 'ids' => $ids, 'site' => $site, 'create' => $create, 'live' => $live );
	}

	/** Los textos de Servicios al día con lo que ofrece el perfil (mismo orden; el texto de cada uno que sigue, intacto). */
	public static function sync_offers( array $r, array $profile ) {
		$norm  = function ( $v ) {
			$v = trim( (string) $v );
			return strtolower( function_exists( 'remove_accents' ) ? remove_accents( $v ) : $v );
		};
		$known = array();
		foreach ( (array) ( $r['texts']['servicios']['items'] ?? array() ) as $item ) {
			if ( is_array( $item ) ) {
				$known[ $norm( $item['nombre'] ?? $item['titulo'] ?? '' ) ] = $item;
			}
		}
		$items = array();
		foreach ( (array) $profile['offers'] as $offer ) {
			$items[] = array_merge( array( 'nombre' => $offer, 'texto' => '' ), array_intersect_key( (array) ( $known[ $norm( $offer ) ] ?? array() ), array_flip( array( 'texto', 'precio' ) ) ), array( 'nombre' => $offer ) );
		}
		$r['texts']['servicios']['items'] = $items;
		return $r;
	}

	/**
	 * Aplica una corrección sobre lo ya creado (sin rehacer lo demás). Acciones: colors, fonts, add_page, text, image,
	 * rebuild, contact. Una página con cambios a mano no se pisa: queda como está y se dice.
	 */
	public static function edit( array $input ) {
		$r = self::get();
		if ( empty( $r['pages'] ) ) {
			return new WP_Error( 'digitalisimo_site_none', 'Todavía no se ha creado un sitio con «Crear mi sitio».', array( 'status' => 404 ) );
		}
		$lock = class_exists( 'Digitalisimo_AI_Assistant_Guard' ) ? Digitalisimo_AI_Assistant_Guard::lock( self::LOCK, 300 ) : true;
		if ( ! $lock ) {
			return new WP_Error( 'digitalisimo_site_busy', 'Tu sitio se está construyendo o publicando en este momento; inténtalo en un minuto.', array( 'status' => 409 ) );
		}
		try {
			$r = self::get( true );
			if ( 'building' === ( $r['status'] ?? '' ) ) {
				return new WP_Error( 'digitalisimo_site_busy', 'Tu sitio todavía se está construyendo; en cuanto termine lo corrijo.', array( 'status' => 409 ) );
			}
			$profile  = Digitalisimo_AI_Site_Profile::get();
			$action   = (string) ( $input['action'] ?? '' );
			$page     = (string) ( $input['page'] ?? '' );
			$force    = ! empty( $input['overwrite'] ); // La persona confirmó en la tarjeta rehacer lo que tiene cambios a mano.
			$done     = array();
			$kept     = array();
			$redo     = array();
			$rejected = array();
			switch ( $action ) {
				case 'colors':
				case 'fonts':
					$field   = 'colors' === $action ? 'colors' : 'fonts';
					$value   = is_array( $input[ $field ] ?? null ) ? $input[ $field ] : array();
					$profile = Digitalisimo_AI_Site_Profile::save( array( $field => array_merge( (array) $profile[ $field ], $value ) ) );
					// En el kit NUEVO del sitio (en borrador lo ve la vista previa; publicado, todo el sitio).
					self::apply_kit( $profile, array( $field ) );
					if ( ! empty( $r['published'] ) ) {
						self::flush_css();
					}
					$done[] = 'colors' === $action ? 'los colores' : 'las tipografías';
					// La letra de los títulos y los degradados van en cada página: se rehacen las que no tienen cambios a mano.
					$redo = array_merge( array_keys( (array) $r['pages'] ), array( 'header', 'footer' ) );
					break;
				case 'add_page':
					if ( ! isset( Digitalisimo_AI_Site_Profile::PAGES[ $page ] ) || 'inicio' === $page ) {
						return new WP_Error( 'digitalisimo_site_page', 'Esa página no se puede agregar así; prueba con otra.', array( 'status' => 400 ) );
					}
					$profile = Digitalisimo_AI_Site_Profile::save( array( 'pages' => array_values( array_unique( array_merge( $profile['pages'] ? $profile['pages'] : array_slice( Digitalisimo_AI_Site_Profile::pages( $profile ), 1 ), array( $page ) ) ) ) ) );
					$r        = self::set_texts( $r, $page, (array) ( $input['texts'] ?? array() ), $rejected );
					$redo[]   = $page;
					break;
				case 'text':
					$field = (string) ( $input['field'] ?? '' );
					if ( ! isset( $r['pages'][ $page ] ) || ! in_array( $field, self::fields( $page ), true ) ) {
						return new WP_Error( 'digitalisimo_site_field', 'No encontré ese texto en esa página.', array( 'status' => 400 ) );
					}
					$r = self::set_texts( $r, $page, array( $field => $input['value'] ?? '' ), $rejected );
					if ( ! $rejected ) {
						$redo[] = $page;
					}
					break;
				case 'image':
					$slot = (string) ( $input['slot'] ?? '' );
					$img  = Digitalisimo_AI_Site_Profile::image_id( $input['image_id'] ?? 0 );
					$slots = self::photo_slots( $r, $profile, $page );
					if ( '' === $slot && $slots ) {
						$slot = (string) array_key_first( $slots );
					}
					if ( ! isset( $r['pages'][ $page ] ) || ! isset( $slots[ $slot ] ) ) {
						return new WP_Error( 'digitalisimo_site_slot', 'Esa página no tiene una foto que se pueda cambiar ahí.', array( 'status' => 400 ) );
					}
					if ( ! $img ) {
						return new WP_Error( 'digitalisimo_site_image', 'No encontré esa imagen en tu biblioteca.', array( 'status' => 400 ) );
					}
					// Ninguna foto se repite: si la nueva ya estaba en otro lugar, ese lugar se queda con la de antes.
					$before_img = (int) ( $r['images'][ $page ][ $slot ] ?? $r['alloc']['slots'][ $page ][ $slot ] ?? 0 );
					$r          = self::swap_photo( $r, $img, $before_img, $page, $slot, $redo );
					$r['images'][ $page ][ $slot ] = $img;
					if ( ! in_array( $img, $profile['images'], true ) ) {
						$profile = Digitalisimo_AI_Site_Profile::save( array( 'images' => array_merge( $profile['images'], array( $img ) ) ) );
					}
					$redo[] = $page;
					break;
				case 'rebuild':
					if ( ! isset( $r['pages'][ $page ] ) ) {
						return new WP_Error( 'digitalisimo_site_page', 'No encontré esa página entre las que creó el asistente.', array( 'status' => 400 ) );
					}
					$redo[] = $page;
					break;
				case 'contact':
					$fields = array_intersect_key( (array) ( $input['profile'] ?? array() ), array_flip( array( 'phone', 'whatsapp', 'email', 'address', 'city', 'region', 'postal', 'hours', 'social', 'about', 'offers', 'testimonials', 'team' ) ) );
					// Redes y horario se combinan con lo guardado («agrega mi Instagram» no borra Facebook); un valor
					// vacío explícito sí quita esa red o ese día.
					foreach ( array( 'social', 'hours' ) as $merge ) {
						if ( isset( $fields[ $merge ] ) && is_array( $fields[ $merge ] ) ) {
							$fields[ $merge ] = array_filter( array_merge( (array) $profile[ $merge ], $fields[ $merge ] ), function ( $v ) { return '' !== $v && null !== $v && array() !== $v; } );
						}
					}
					$profile = Digitalisimo_AI_Site_Profile::save( $fields );
					if ( array_key_exists( 'offers', $fields ) ) {
						// Lo que ofrece manda en Servicios y en la portada: los textos de cada servicio que sigue se
						// conservan, los nuevos entran sin texto inventado y los que se quitaron dejan de verse.
						$r = self::sync_offers( $r, $profile );
						if ( isset( $r['pages']['servicios'] ) ) {
							$redo[] = 'servicios';
						}
					}
					foreach ( array( 'contacto', 'citas', 'inicio', 'preguntas', 'nosotros' ) as $k ) {
						if ( isset( $r['pages'][ $k ] ) ) {
							if ( 'preguntas' === $k ) {
								$base = Digitalisimo_AI_Site_Texts::fallback( $profile );
								if ( isset( $base['preguntas'] ) ) {
									$r['texts']['preguntas']['items'] = $base['preguntas']['items'];
								}
							}
							$redo[] = $k;
						}
					}
					$redo[] = 'header';
					$redo[] = 'footer';
					if ( ! empty( $r['published'] ) ) {
						Digitalisimo_AI_Site_Profile::seo_sync( $profile, (array) ( $r['texts'] ?? array() ) );
					}
					break;
				default:
					return new WP_Error( 'digitalisimo_site_action', 'No sé hacer ese cambio.', array( 'status' => 400 ) );
			}
			foreach ( $redo as $key ) {
				$before = (int) ( in_array( $key, array( 'header', 'footer' ), true ) ? ( $r[ $key ] ?? 0 ) : ( $r['pages'][ $key ] ?? 0 ) );
				$r      = in_array( $key, array( 'header', 'footer' ), true ) ? self::save_part( $r, $profile, $key, $force ) : self::save_page( $r, $profile, $key, $force );
				if ( isset( $r['skipped'][ $key ] ) ) {
					$kept[] = self::label( $key );
				} else {
					$done[] = $before ? self::label( $key ) : 'la página nueva «' . self::label( $key ) . '»';
				}
			}
			// Una página nueva entra al menú y al encabezado sólo mientras el encabezado siga en borrador; si ya se ve en
			// el sitio, entra al publicarla (publish()).
			if ( 'add_page' === $action && ( empty( $r['header'] ) || 'draft' === get_post_status( (int) $r['header'] ) ) && empty( $r['published'] ) ) {
				$r = self::sync_menu( $r );
				$r = self::save_part( $r, $profile, 'header' );
			}
			self::put( $r );
			$out = self::summary( $r );
			$out['changed']  = $done;
			$out['kept']     = $kept;
			$out['rejected'] = $rejected;
			if ( $rejected ) {
				$names = array( 'titulo' => 'el título', 'subtitulo' => 'el subtítulo', 'boton' => 'el botón', 'intro_titulo' => 'el título de la presentación', 'intro' => 'la presentación', 'beneficios_titulo' => 'el título de «por qué elegirnos»', 'cta_titulo' => 'el título final', 'cta_texto' => 'el texto final', 'texto' => 'el texto' );
				$out['note_rejected'] = 'No cambié ' . implode( ', ', array_map( function ( $f ) use ( $names ) { return $names[ $f ] ?? 'ese texto'; }, $rejected ) ) . ': el texto traía cifras, testimonios o promesas que no se pueden comprobar, un botón que no dice «Quiero…» o un subtítulo que repite al título. Dime el texto de otra forma.';
			}
			if ( $kept ) {
				$out['note'] = 'No toqué ' . implode( ', ', $kept ) . ' porque tiene cambios hechos a mano; si quieres que lo rehaga encima, pídelo.';
			}
			if ( 'add_page' === $action && ! empty( $r['published'] ) ) {
				$out['note'] = trim( ( $out['note'] ?? '' ) . ' La página nueva quedó en borrador; al publicarla se agrega al menú.' );
			}
			return $out;
		} finally {
			if ( is_string( $lock ) && class_exists( 'Digitalisimo_AI_Assistant_Guard' ) ) {
				Digitalisimo_AI_Assistant_Guard::unlock( $lock );
			}
		}
	}

	/**
	 * Ya publicado, los datos guardados desde «Crear mi sitio» se aplican al sitio: colores y letras al kit, el nombre y
	 * el logo al sitio, y el contacto a las páginas que lo muestran, al encabezado y al pie (lo que tiene cambios a mano
	 * no se toca) y a SEO. Devuelve lo que pasó en una frase llana.
	 */
	public static function after_profile_change( array $old, array $new ) {
		$r = self::get();
		if ( empty( $r['published'] ) ) {
			return '';
		}
		$what = array();
		if ( Digitalisimo_AI_Site_Profile::palette( $old ) !== Digitalisimo_AI_Site_Profile::palette( $new ) ) {
			$what[] = 'colors';
		}
		if ( Digitalisimo_AI_Site_Profile::fonts( $old ) !== Digitalisimo_AI_Site_Profile::fonts( $new ) ) {
			$what[] = 'fonts';
		}
		if ( $what ) {
			self::apply_kit( $new, $what );
		}
		if ( $old['name'] !== $new['name'] && '' !== $new['name'] ) {
			update_option( 'blogname', $new['name'] );
		}
		if ( $new['logo'] && (int) $old['logo'] !== (int) $new['logo'] && function_exists( 'set_theme_mod' ) ) {
			set_theme_mod( 'custom_logo', (int) $new['logo'] );
		}
		$keys    = array( 'name', 'logo', 'phone', 'whatsapp', 'email', 'address', 'city', 'region', 'postal', 'country', 'hours', 'social', 'about', 'offers' );
		$changed = false;
		foreach ( $keys as $k ) {
			$changed = $changed || $old[ $k ] !== $new[ $k ];
		}
		$note = '';
		if ( $changed ) {
			$out  = self::edit( array( 'action' => 'contact', 'profile' => array() ) );
			$note = is_wp_error( $out ) ? $out->get_error_message() : (string) ( $out['note'] ?? '' );
		} else {
			Digitalisimo_AI_Site_Profile::seo_sync( $new, (array) ( $r['texts'] ?? array() ) );
		}
		if ( $what && class_exists( '\Elementor\Plugin', false ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		return trim( 'Listo: tus datos quedaron al día en tu sitio y en lo que ve Google. ' . $note );
	}

	/** Los lugares con foto de una página (portada y presentación en Inicio, principal en las demás…). */
	public static function photo_slots( array $r, array $profile, $page ) {
		$out = array();
		foreach ( Digitalisimo_AI_Site_Design::slots( Digitalisimo_AI_Site_Profile::pages( $profile ), $profile, self::style( $r, $profile ) ) as $s ) {
			if ( $s[0] === $page ) {
				$out[ $s[1] ] = true;
			}
		}
		return $out;
	}

	/** Cambia de lugar una foto para que no se repita: donde estaba $img queda $old (o nada). */
	private static function swap_photo( array $r, $img, $old, $page, $slot, array &$redo ) {
		foreach ( array( 'images', 'alloc' ) as $where ) {
			$map = 'alloc' === $where ? (array) ( $r['alloc']['slots'] ?? array() ) : (array) ( $r['images'] ?? array() );
			foreach ( $map as $p => $list ) {
				foreach ( (array) $list as $sl => $id ) {
					if ( (int) $id === (int) $img && ! ( $p === $page && $sl === $slot ) ) {
						if ( 'alloc' === $where ) {
							$r['alloc']['slots'][ $p ][ $sl ] = (int) $old;
						} else {
							$r['images'][ $p ][ $sl ] = (int) $old;
						}
						if ( $p !== $page ) {
							$redo[] = $p;
						}
					}
				}
			}
		}
		foreach ( (array) ( $r['alloc']['gallery'] ?? array() ) as $p => $ids ) {
			$i = array_search( (int) $img, array_map( 'intval', (array) $ids ), true );
			if ( false !== $i ) {
				if ( $old ) {
					$r['alloc']['gallery'][ $p ][ $i ] = (int) $old;
				} else {
					unset( $r['alloc']['gallery'][ $p ][ $i ] );
					$r['alloc']['gallery'][ $p ] = array_values( $r['alloc']['gallery'][ $p ] );
				}
				if ( $p !== $page ) {
					$redo[] = $p;
				}
			}
		}
		$redo = array_values( array_unique( $redo ) );
		return $r;
	}

	private static function label( $key ) {
		if ( 'header' === $key ) {
			return 'el encabezado';
		}
		if ( 'footer' === $key ) {
			return 'el pie';
		}
		return Digitalisimo_AI_Site_Profile::page_label( $key, Digitalisimo_AI_Site_Profile::get() );
	}

	/** Textos nuevos de una página, limpios (sin cifras ni testimonios inventados); lo vacío deja el de antes. */
	private static function set_texts( array $r, $page, array $texts, array &$rejected = array() ) {
		$profile = Digitalisimo_AI_Site_Profile::get();
		if ( empty( $r['texts'][ $page ] ) ) {
			$base = Digitalisimo_AI_Site_Texts::fallback( $profile, array( $page ) );
			$r['texts'][ $page ] = (array) ( $base[ $page ] ?? array() );
			if ( isset( $base['seo'][ $page ] ) ) {
				$r['texts']['seo'][ $page ] = $base['seo'][ $page ];
			}
		}
		$before = $r['texts'][ $page ];
		foreach ( $texts as $field => $value ) {
			if ( in_array( $field, self::fields( $page ), true ) ) {
				$text = 'texto' === $field ? Digitalisimo_AI_Site_Texts::clean( str_replace( "\n\n", ' ¶ ', (string) $value ), 700 ) : Digitalisimo_AI_Site_Texts::clean( $value, 'intro' === $field ? 400 : 160 );
				$text = str_replace( ' ¶ ', "\n\n", $text );
				// Las reglas de redacción también al corregir: el botón en primera persona y el subtítulo sin repetir.
				if ( 'boton' === $field && ! preg_match( '/^quiero\b/iu', $text ) ) {
					$text = '';
				}
				if ( 'subtitulo' === $field && Digitalisimo_AI_Site_Texts::repeats( (string) ( $r['texts'][ $page ]['titulo'] ?? '' ), $text ) ) {
					$text = '';
				}
				if ( '' !== $text ) {
					$r['texts'][ $page ][ $field ] = $text;
				} elseif ( '' !== trim( (string) $value ) ) {
					$rejected[] = $field;
				}
			}
		}
		// Precios u otras cajas que la persona dictó (nombre, texto y precio): sólo lo que ella dio.
		if ( isset( $texts['items'] ) && is_array( $texts['items'] ) && in_array( $page, array( 'precios', 'servicios' ), true ) ) {
			$items = array();
			foreach ( array_slice( $texts['items'], 0, 12 ) as $item ) {
				$name  = is_array( $item ) ? Digitalisimo_AI_Site_Texts::clean( $item['nombre'] ?? $item['title'] ?? '', 60 ) : '';
				$text  = is_array( $item ) ? Digitalisimo_AI_Site_Texts::clean( $item['texto'] ?? $item['text'] ?? '', 160 ) : '';
				$price = is_array( $item ) ? trim( sanitize_text_field( (string) ( $item['precio'] ?? $item['price'] ?? '' ) ) ) : '';
				if ( '' !== $name ) {
					$items[] = array( 'nombre' => $name, 'texto' => $text, 'precio' => substr( $price, 0, 30 ) );
				}
			}
			if ( $items ) {
				$r['texts'][ $page ]['items'] = $items;
			}
		}
		if ( ! empty( $r['base_texts'] ) && $before !== $r['texts'][ $page ] ) {
			$r['base_texts'] = array_values( array_diff( (array) $r['base_texts'], array( $page ) ) ); // Ya no son los de base.
		}
		return $r;
	}
}
