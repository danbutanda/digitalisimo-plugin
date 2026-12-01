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

	/** Los textos que se pueden cambiar en cada página (corrección «cambia el título del inicio»). */
	const FIELDS = array(
		'inicio'    => array( 'titulo', 'subtitulo', 'boton', 'intro_titulo', 'intro', 'beneficios_titulo', 'cta_titulo', 'cta_texto' ),
		'nosotros'  => array( 'titulo', 'texto' ),
		'servicios' => array( 'titulo', 'intro' ),
		'tienda'    => array( 'titulo', 'intro' ),
		'precios'   => array( 'titulo', 'intro' ),
		'galeria'   => array( 'titulo', 'intro' ),
		'citas'     => array( 'titulo', 'intro' ),
		'preguntas' => array( 'titulo' ),
		'contacto'  => array( 'titulo', 'intro' ),
	);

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
	 * en «Uso de IA». `available` dice si hay IA y cupo; sin IA el sitio se construye igual con los textos de base.
	 */
	public static function estimate( array $profile ) {
		$tokens    = Digitalisimo_AI_Site_Texts::estimate_tokens( $profile );
		$fixed     = class_exists( 'Digitalisimo_AI_Assistant_Model' ) ? Digitalisimo_AI_Assistant_Model::fixed() : array( 'model' => '' );
		$available = class_exists( 'Digitalisimo_AI_Assistant_Model' ) && (bool) Digitalisimo_AI_Assistant_Model::targets();
		$usd       = 0.0;
		$known     = false;
		if ( class_exists( 'Digitalisimo_AI_Usage_Prices' ) ) {
			$price = Digitalisimo_AI_Usage_Prices::find( (string) $fixed['model'] );
			if ( is_array( $price ) ) {
				$usd   = (float) Digitalisimo_AI_Usage_Prices::cost( $price, array( 'input' => $tokens['input'], 'output' => $tokens['output'], 'cache_read' => 0, 'cache_write' => 0 ) );
				$known = $usd > 0;
			}
		}
		// Margen: se muestra hacia arriba (50 % más que lo estimado) para no quedarse corto.
		$usd  = round( $usd * 1.5, 4 );
		$rate = class_exists( 'Digitalisimo_AI_Usage' ) ? (float) Digitalisimo_AI_Usage::mxn_rate() : 0.0;
		return array(
			'available' => $available,
			'calls'     => 1,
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

	/** Empieza (o rehace mientras siga en borrador) la construcción. */
	public static function start( $ai ) {
		$profile = Digitalisimo_AI_Site_Profile::get();
		$missing = Digitalisimo_AI_Site_Profile::missing( $profile );
		if ( $missing ) {
			return new WP_Error( 'digitalisimo_site_missing', 'Falta ' . implode( ' y ', $missing ) . '.', array( 'status' => 400 ) );
		}
		$old = self::get();
		if ( ! empty( $old['published'] ) ) {
			return new WP_Error( 'digitalisimo_site_published', 'Tu sitio ya está publicado: pídele al Asistente IA los cambios que quieras y los hace sobre lo que ya tienes.', array( 'status' => 409 ) );
		}
		$steps = array( 'texts', 'header', 'footer' );
		foreach ( Digitalisimo_AI_Site_Profile::pages( $profile ) as $key ) {
			$steps[] = 'page:' . $key;
		}
		$steps[] = 'menu';
		$old     = self::drop_unplanned( $old, Digitalisimo_AI_Site_Profile::pages( $profile ) );
		$r       = array_merge(
			array( 'pages' => array(), 'images' => array(), 'header' => 0, 'footer' => 0, 'menu' => 0, 'menu_slug' => '' ),
			$old,
			array(
				'version'   => 1,
				'user'      => (int) get_current_user_id(),
				'started'   => time(),
				'finished'  => 0,
				'status'    => 'building',
				'ai'        => (bool) $ai,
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

	/** Las etiquetas llanas de cada paso. */
	public static function step_label( $step ) {
		if ( 0 === strpos( $step, 'page:' ) ) {
			$key = substr( $step, 5 );
			return 'Creando la página «' . ( Digitalisimo_AI_Site_Profile::PAGES[ $key ] ?? $key ) . '»';
		}
		$labels = array( 'texts' => 'Escribiendo los textos de tu sitio', 'header' => 'Armando el encabezado con tu logo y tu menú', 'footer' => 'Armando el pie con tus datos de contacto', 'menu' => 'Ordenando el menú' );
		return $labels[ $step ] ?? $step;
	}

	/** Un paso. Devuelve el resumen (con `done` al terminar). */
	public static function step() {
		$r = self::get();
		if ( 'building' !== ( $r['status'] ?? '' ) ) {
			return self::summary( $r );
		}
		$lock = class_exists( 'Digitalisimo_AI_Assistant_Guard' ) ? Digitalisimo_AI_Assistant_Guard::lock( self::LOCK, 300 ) : true;
		if ( ! $lock ) {
			return new WP_Error( 'digitalisimo_site_busy', 'Tu sitio se está construyendo en otra pestaña; espera un momento.', array( 'status' => 409 ) );
		}
		try {
			$r       = self::get( true );
			$profile = Digitalisimo_AI_Site_Profile::get();
			$step    = (string) ( $r['steps'][ (int) $r['cursor'] ] ?? '' );
			if ( 'texts' === $step ) {
				$t                = Digitalisimo_AI_Site_Texts::generate( $profile, ! empty( $r['ai'] ) );
				$r['texts']       = $t['texts'];
				$r['source']      = $t['source'];
				if ( '' !== $t['note'] ) {
					$r['notes'][] = $t['note'];
				}
				$r['usage'] = $t['usage'];
			} elseif ( 'header' === $step || 'footer' === $step ) {
				$r = self::ensure_menu( $r, $profile );
				$r = self::save_part( $r, $profile, $step );
			} elseif ( 0 === strpos( $step, 'page:' ) ) {
				$r = self::save_page( $r, $profile, substr( $step, 5 ) );
			} elseif ( 'menu' === $step ) {
				$r = self::ensure_menu( $r, $profile );
				$r = self::sync_menu( $r );
				// El encabezado vuelve a pintarse con las direcciones reales de Contacto y Tienda.
				$r = self::save_part( $r, $profile, 'header' );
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
			if ( is_string( $lock ) && class_exists( 'Digitalisimo_AI_Assistant_Guard' ) ) {
				Digitalisimo_AI_Assistant_Guard::unlock( $lock );
			}
		}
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
		foreach ( (array) $r['pages'] as $key => $id ) {
			if ( get_post( (int) $id ) ) {
				$out[ $key ] = get_permalink( (int) $id );
			}
		}
		return $out;
	}

	private static function ctx( array $r, $key ) {
		return array( 'images' => (array) ( $r['images'][ $key ] ?? array() ), 'urls' => self::urls( $r ), 'store' => self::woo() );
	}

	/**
	 * Crea o rehace una página. Rehacer sólo si sigue siendo un borrador del asistente sin cambios a mano (o si `$force`:
	 * la persona lo confirmó en la tarjeta); si no, queda como está y se anota.
	 */
	public static function save_page( array $r, array $profile, $key, $force = false ) {
		$texts = (array) ( $r['texts'][ $key ] ?? array() );
		if ( ! $texts ) {
			$base  = Digitalisimo_AI_Site_Texts::fallback( $profile, array( $key ) );
			$texts = (array) ( $base[ $key ] ?? array() );
			$r['texts'][ $key ] = $texts;
			if ( isset( $base['seo'][ $key ] ) ) {
				$r['texts']['seo'][ $key ] = $base['seo'][ $key ];
			}
		}
		$spec  = Digitalisimo_AI_Site_Layout::spec( $key, $profile, $texts, self::ctx( $r, $key ) );
		$title = 'inicio' === $key ? 'Inicio' : ( Digitalisimo_AI_Site_Profile::PAGES[ $key ] ?? ucfirst( $key ) );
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
		$excerpt = (string) ( $r['texts']['seo'][ $key ]['descripcion'] ?? '' );
		$data    = array(
			'post_type'    => 'page',
			'post_title'   => $title,
			'post_content' => wp_kses_post( Digitalisimo_AI_Site_Layout::html( $spec ) ),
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
			self::save_elementor( $id, ( new Digitalisimo_AI_Site_Layout( Digitalisimo_AI_Site_Layout::variant(), Digitalisimo_AI_Site_Profile::fonts( $profile ) ) )->elementor( $spec ), array( 'template' => 'elementor_header_footer', 'hide_title' => 'yes' ) );
		}
		self::stamp( $id );
		$r['pages'][ $key ] = $id;
		unset( $r['skipped'][ $key ] );
		return $r;
	}

	const STAMP_META = '_digitalisimo_ai_site_stamp';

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
			update_post_meta( $id, '_elementor_page_settings', $settings );
		}
	}

	/** La cabecera o el pie: plantilla del constructor de temas en borrador, para todo el sitio. */
	public static function save_part( array $r, array $profile, $part, $force = false ) {
		if ( ! self::elementor() ) {
			return $r; // Sin Elementor, el tema pinta su cabecera (logo y menú) y su pie (menú) al publicar.
		}
		$spec = 'header' === $part ? Digitalisimo_AI_Site_Layout::header_spec( $profile, (string) $r['menu_slug'], array( 'urls' => self::urls( $r ) ) ) : Digitalisimo_AI_Site_Layout::footer_spec( $profile, (array) ( $r['texts'] ?? array() ) );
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
		self::save_elementor( $id, ( new Digitalisimo_AI_Site_Layout( Digitalisimo_AI_Site_Layout::variant(), Digitalisimo_AI_Site_Profile::fonts( $profile ) ) )->elementor( $spec ), array() );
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
			$have[ (int) $item->object_id ] = true;
		}
		$order = 1;
		foreach ( array_keys( Digitalisimo_AI_Site_Profile::PAGES ) as $key ) {
			$id = (int) ( $r['pages'][ $key ] ?? 0 );
			if ( ! $id || ! get_post( $id ) || 'trash' === get_post( $id )->post_status || ( $live && 'publish' !== get_post( $id )->post_status ) ) {
				continue;
			}
			if ( empty( $have[ $id ] ) ) {
				wp_update_nav_menu_item(
					$menu,
					0,
					array(
						'menu-item-title'     => 'inicio' === $key ? 'Inicio' : Digitalisimo_AI_Site_Profile::PAGES[ $key ],
						'menu-item-object'    => 'page',
						'menu-item-object-id' => $id,
						'menu-item-type'      => 'post_type',
						'menu-item-status'    => 'publish',
						'menu-item-position'  => $order,
					)
				);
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
			'notes'     => array_values( array_unique( (array) ( $r['notes'] ?? array() ) ) ),
			'skipped'   => (array) ( $r['skipped'] ?? array() ),
			'published' => (int) ( $r['published'] ?? 0 ),
			'home'      => isset( $r['pages']['inicio'] ) ? self::preview_url( (int) $r['pages']['inicio'] ) : '',
		);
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
		if ( ! in_array( $location, array( 'header', 'footer' ), true ) || ! self::previewing() ) {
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
		if ( ! empty( $r['published'] ) ) {
			return;
		}
		echo "<style id=\"digitalisimo-site-preview\">\n" . self::kit_css( Digitalisimo_AI_Site_Profile::get() ) . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- colores validados #RRGGBB y fuentes [A-Za-z0-9 ].
	}

	public static function kit_css( array $profile ) {
		$c   = Digitalisimo_AI_Site_Profile::palette( $profile );
		$f   = Digitalisimo_AI_Site_Profile::fonts( $profile );
		$css = 'body[class*="elementor-kit-"],body{';
		foreach ( $c as $role => $hex ) {
			$css .= '--e-global-color-' . $role . ':' . $hex . ' !important;';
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
	public static function publish( array $only = array() ) {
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
			$r = self::sync_menu( $r, true );
			// En vivo, el menú sólo lleva páginas publicadas: las que siguen en borrador salen y vuelven al publicarlas.
			foreach ( (array) $r['pages'] as $key => $id ) {
				if ( 'publish' !== get_post_status( (int) $id ) ) {
					self::remove_from_menu( $r, (int) $id );
				}
			}
			if ( $first ) {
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
				self::apply_site( $r, $profile );
				Digitalisimo_AI_Site_Profile::seo_sync( $profile, (array) ( $r['texts'] ?? array() ) );
				if ( 'store' === Digitalisimo_AI_Site_Profile::site_type( $profile ) ) {
					self::woo_basics( $profile );
				}
				// El kit sólo la primera vez (después, sólo cuando se piden otros colores o tipografías).
				self::apply_kit( $profile );
				$r['published'] = time();
			}
			$r['status'] = 'published';
			self::put( $r );
			if ( class_exists( '\Elementor\Plugin', false ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
				try {
					\Elementor\Plugin::$instance->files_manager->clear_cache();
				} catch ( \Throwable $e ) {
					unset( $e );
				}
			}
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
			'seo'                => get_option( 'digitalisimo_integrations_options', array() ),
		);
	}

	/** Nombre, lema, logo, portada y ubicaciones del menú. */
	private static function apply_site( array $r, array $profile ) {
		update_option( 'blogname', $profile['name'] );
		$tag     = (string) get_option( 'blogdescription' );
		$default = array( '', 'Just another WordPress site', 'Otro sitio realizado con WordPress', 'Un sitio WordPress más', 'Otro sitio más de WordPress' );
		if ( in_array( $tag, $default, true ) ) {
			$giro = Digitalisimo_AI_Site_Profile::giro_label( $profile );
			update_option( 'blogdescription', trim( $giro . ( '' !== $profile['city'] ? ' en ' . $profile['city'] : '' ) ) );
		}
		if ( $profile['logo'] && function_exists( 'set_theme_mod' ) ) {
			set_theme_mod( 'custom_logo', (int) $profile['logo'] );
			$meta = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( (int) $profile['logo'] ) : array();
			if ( ! get_option( 'site_icon' ) && is_array( $meta ) && ! empty( $meta['width'] ) && (int) $meta['width'] === (int) ( $meta['height'] ?? 0 ) && (int) $meta['width'] >= 512 ) {
				update_option( 'site_icon', (int) $profile['logo'] );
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

	/** Los colores y las tipografías en el kit activo de Elementor (system_colors y system_typography). */
	public static function apply_kit( array $profile, array $what = array( 'colors', 'fonts' ) ) {
		$colors = Digitalisimo_AI_Site_Profile::palette( $profile );
		$fonts  = Digitalisimo_AI_Site_Profile::fonts( $profile );
		$names  = array( 'primary' => 'Primario', 'secondary' => 'Secundario', 'text' => 'Texto', 'accent' => 'Acento' );
		$typo   = array( 'primary' => array( $fonts['headings'], '700' ), 'secondary' => array( $fonts['headings'], '600' ), 'text' => array( $fonts['body'], '400' ), 'accent' => array( $fonts['body'], '600' ) );
		// Sólo el color (o la familia) de cada global del sistema; lo demás que tenga (tamaños, interlineado, títulos,
		// globales propios) se conserva.
		$patch = function ( array $settings ) use ( $colors, $names, $typo, $what ) {
			$merge = function ( $list, array $want ) {
				$list = is_array( $list ) ? array_values( $list ) : array();
				foreach ( $want as $id => $fields ) {
					$found = false;
					foreach ( $list as $i => $row ) {
						if ( is_array( $row ) && $id === ( $row['_id'] ?? '' ) ) {
							$list[ $i ] = array_merge( $row, $fields );
							$found      = true;
						}
					}
					if ( ! $found ) {
						$list[] = array_merge( array( '_id' => $id ), $fields );
					}
				}
				return $list;
			};
			if ( in_array( 'colors', $what, true ) ) {
				$want = array();
				foreach ( $names as $id => $title ) {
					$want[ $id ] = array( 'title' => $title, 'color' => $colors[ $id ] );
				}
				$settings['system_colors'] = $merge( $settings['system_colors'] ?? array(), $want );
			}
			if ( in_array( 'fonts', $what, true ) ) {
				$want = array();
				foreach ( $typo as $id => $t ) {
					$want[ $id ] = array( 'title' => $names[ $id ], 'typography_typography' => 'custom', 'typography_font_family' => $t[0], 'typography_font_weight' => $t[1] );
				}
				$settings['system_typography'] = $merge( $settings['system_typography'] ?? array(), $want );
			}
			return $settings;
		};
		if ( class_exists( '\Elementor\Plugin', false ) && isset( \Elementor\Plugin::$instance->kits_manager ) ) {
			try {
				$kit = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
				if ( $kit && $kit->get_main_id() ) {
					$kit->save( array( 'settings' => $patch( (array) $kit->get_settings() ) ) );
					return true;
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		$kit = (int) get_option( 'elementor_active_kit', 0 );
		if ( ! $kit || ! get_post( $kit ) ) {
			return false;
		}
		$settings = get_post_meta( $kit, '_elementor_page_settings', true );
		update_post_meta( $kit, '_elementor_page_settings', $patch( is_array( $settings ) ? $settings : array() ) );
		return true;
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
			case 'contact':
				foreach ( array( 'contacto', 'citas', 'inicio', 'preguntas' ) as $k ) {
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
					if ( ! empty( $r['published'] ) ) {
						self::apply_kit( $profile, array( $field ) );
						if ( class_exists( '\Elementor\Plugin', false ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
							\Elementor\Plugin::$instance->files_manager->clear_cache();
						}
					}
					$done[] = 'colors' === $action ? 'los colores' : 'las tipografías';
					if ( 'fonts' === $action ) {
						$redo = array_merge( array_keys( (array) $r['pages'] ), array( 'header', 'footer' ) );
					}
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
					if ( ! isset( $r['pages'][ $page ] ) || ! in_array( $field, self::FIELDS[ $page ] ?? array(), true ) ) {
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
					$slots = Digitalisimo_AI_Site_Layout::SLOTS[ $page ] ?? array();
					if ( '' === $slot && $slots ) {
						$slot = (string) array_key_first( $slots );
					}
					if ( ! isset( $r['pages'][ $page ] ) || ! isset( $slots[ $slot ] ) ) {
						return new WP_Error( 'digitalisimo_site_slot', 'Esa página no tiene una foto que se pueda cambiar ahí.', array( 'status' => 400 ) );
					}
					if ( ! $img ) {
						return new WP_Error( 'digitalisimo_site_image', 'No encontré esa imagen en tu biblioteca.', array( 'status' => 400 ) );
					}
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
					$fields = array_intersect_key( (array) ( $input['profile'] ?? array() ), array_flip( array( 'phone', 'whatsapp', 'email', 'address', 'city', 'region', 'postal', 'hours', 'social', 'about', 'offers' ) ) );
					// Redes y horario se combinan con lo guardado («agrega mi Instagram» no borra Facebook); un valor
					// vacío explícito sí quita esa red o ese día.
					foreach ( array( 'social', 'hours' ) as $merge ) {
						if ( isset( $fields[ $merge ] ) && is_array( $fields[ $merge ] ) ) {
							$fields[ $merge ] = array_filter( array_merge( (array) $profile[ $merge ], $fields[ $merge ] ), function ( $v ) { return '' !== $v && null !== $v && array() !== $v; } );
						}
					}
					$profile = Digitalisimo_AI_Site_Profile::save( $fields );
					foreach ( array( 'contacto', 'citas', 'inicio', 'preguntas' ) as $k ) {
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

	private static function label( $key ) {
		if ( 'header' === $key ) {
			return 'el encabezado';
		}
		if ( 'footer' === $key ) {
			return 'el pie';
		}
		return 'inicio' === $key ? 'Inicio' : ( Digitalisimo_AI_Site_Profile::PAGES[ $key ] ?? $key );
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
		foreach ( $texts as $field => $value ) {
			if ( in_array( $field, self::FIELDS[ $page ] ?? array(), true ) ) {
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
		return $r;
	}
}
