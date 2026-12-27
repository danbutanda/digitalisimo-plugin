<?php
defined( 'ABSPATH' ) || exit;

/**
 * «Crear mi sitio»: el asistente paso a paso para hacer un sitio desde cero (docs/ASSISTANT.md, «Sitio desde cero»).
 *
 * - Pantalla `admin.php?page=digitalisimo-site-wizard` (submenú de «Asistente IA»), sólo para quien administra el
 *   sitio (`manage_options`): el sitio entero (nombre, logo, colores, portada, SEO) es suyo. Sin compilación: un script
 *   con `wp.element`, como el Asistente, y el selector de medios de WordPress (las imágenes son de la biblioteca del
 *   sitio, subidas o elegidas por la persona; nunca de otro sitio).
 * - REST `digitalisimo-ai/v1/site-wizard/…` con la sesión, el nonce `wp_rest`, el nonce propio en la cabecera y
 *   `manage_options`: state, profile, palettes, build, step y publish.
 * - Tres Abilities para el Asistente y el MCP (Digitalisimo_AI_Site_Wizard::register()):
 *   `digitalisimo-ia/site-profile` (sólo lee: el perfil, lo creado y el enlace del asistente),
 *   `digitalisimo-ia/site-edit` (corrige lo creado: colores, tipografías, una página nueva, un texto, una foto, los
 *   datos de contacto; sin tarjeta mientras todo lo que toca sea borrador del asistente sin cambios a mano, con tarjeta
 *   en lo publicado y SIEMPRE en un cambio sustancial, aunque sea borrador: ver SUBSTANTIAL) y
 *   `digitalisimo-ia/site-publish` (publicar todo: siempre con tarjeta).
 */
final class Digitalisimo_AI_Site_Wizard {
	const PAGE    = 'digitalisimo-site-wizard';
	const CAP     = 'manage_options';
	const NONCE   = 'digitalisimo_site_wizard';
	const HEADER  = 'x_digitalisimo_wizard';
	const PROFILE = 'digitalisimo-ia/site-profile';
	const EDIT    = 'digitalisimo-ia/site-edit';
	const PUBLISH = 'digitalisimo-ia/site-publish';

	/**
	 * Cambios SUSTANCIALES (dueño, 2026-12-06: «cambios sustanciales sí debe preguntar»): rehacer el diseño o páginas,
	 * los colores o la letra del sitio entero, modernizar, deshacer, reponer colores y ampliar. Piden la tarjeta ANTES
	 * de tocar nada aunque todo sea borrador; sin casilla (es borrador y se deshace), así que por el MCP siguen en una
	 * llamada. Un texto, una foto, una sección o una página nueva siguen «primero mostrar», sin tarjeta.
	 */
	const SUBSTANTIAL = array( 'redesign', 'rebuild', 'colors', 'fonts', 'modernize', 'revert', 'restore_brand', 'expand' );

	/** @var array Los colores que se piden en este mismo turno (para la tarjeta del rediseño). */
	private static $turn_colors = array();

	/** Las llamadas del turno: si alguna cambia los colores, la tarjeta del rediseño dice esos colores nuevos. */
	public static function turn_calls( $calls ) {
		self::$turn_colors = array();
		foreach ( (array) $calls as $call ) {
			$input = (array) ( $call['input'] ?? array() );
			if ( self::EDIT === (string) ( $call['ability'] ?? '' ) && 'colors' === ( $input['action'] ?? '' ) && is_array( $input['colors'] ?? null ) ) {
				self::$turn_colors = array_merge( self::$turn_colors, array_filter( array_map( array( 'Digitalisimo_AI_Site_Profile', 'color' ), $input['colors'] ) ) );
			}
		}
	}

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
		add_filter( 'elementor/mcp/server/tools', array( __CLASS__, 'server_tools' ) );
		add_filter( 'digitalisimo_ai_assistant_draft_mode', array( __CLASS__, 'draft_mode' ), 10, 4 );
		add_filter( 'digitalisimo_ai_assistant_card', array( __CLASS__, 'card' ), 10, 3 );
		add_filter( 'digitalisimo_ai_assistant_hold_after_draft', array( __CLASS__, 'hold_after_draft' ), 10, 3 );
		add_action( 'digitalisimo_ai_assistant_turn_calls', array( __CLASS__, 'turn_calls' ) );
		add_filter( 'digitalisimo_ai_assistant_context', array( __CLASS__, 'context' ) );
		// Vista previa de los borradores con su cabecera, su pie y sus colores (aún sin publicar).
		add_filter( 'digitalisimo_elements_theme_builder_priorities', array( 'Digitalisimo_AI_Site_Builder', 'preview_parts' ), 20, 2 );
		add_action( 'wp_head', array( 'Digitalisimo_AI_Site_Builder', 'preview_style' ), 99 );
		// Un solo H1 (sin el constructor, el tema repetiría el título de la página) y el idioma del país del negocio.
		add_filter( 'digitalisimo_theme_page_title', array( 'Digitalisimo_AI_Site_Builder', 'theme_title' ) );
		add_filter( 'hello_elementor_page_title', array( 'Digitalisimo_AI_Site_Builder', 'theme_title' ) );
		add_action( 'template_redirect', array( 'Digitalisimo_AI_Site_Builder', 'one_title' ), 99 );
		add_filter( 'language_attributes', array( 'Digitalisimo_AI_Site_Builder', 'language' ), 20 );
		add_filter( 'digitalisimo_seo_language', array( 'Digitalisimo_AI_Site_Builder', 'seo_language' ) );
		// La vista previa usa el kit NUEVO del sitio (el activo no cambia hasta publicar).
		add_filter( 'pre_option_elementor_active_kit', array( 'Digitalisimo_AI_Site_Builder', 'preview_kit' ), 20 );
	}

	public static function can() {
		return is_user_logged_in() && current_user_can( self::CAP ) && current_user_can( 'edit_pages' );
	}

	public static function url() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	/* ------------------------------------------------------------------ */
	/* Pantalla.                                                            */
	/* ------------------------------------------------------------------ */

	public static function menu() {
		if ( ! function_exists( 'add_submenu_page' ) ) {
			return;
		}
		// El primer elemento del submenú repite al menú principal con su propio nombre.
		add_submenu_page( Digitalisimo_AI_Assistant::PAGE, 'Asistente IA', 'Asistente IA', Digitalisimo_AI_Assistant::cap(), Digitalisimo_AI_Assistant::PAGE, array( 'Digitalisimo_AI_Assistant', 'page' ) );
		add_submenu_page( Digitalisimo_AI_Assistant::PAGE, 'Crear mi sitio', 'Crear mi sitio', self::CAP, self::PAGE, array( __CLASS__, 'page' ) );
	}

	public static function page() {
		if ( ! self::can() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.' ) );
		}
		echo '<hr class="wp-header-end"><div id="digitalisimo-site-wizard-root" class="digitalisimo-site-wizard"><noscript><p>«Crear mi sitio» necesita JavaScript.</p></noscript><p class="dsw-loading" role="status">Cargando…</p></div>';
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		$url     = DIGITALISIMO_CHATBOT_URL . 'assets/site-wizard/';
		$version = DIGITALISIMO_CHATBOT_VERSION;
		if ( function_exists( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
		}
		wp_enqueue_style( 'digitalisimo-site-wizard', $url . 'wizard.css', function_exists( 'digitalisimo_ui_dependency' ) ? digitalisimo_ui_dependency() : array(), $version );
		wp_enqueue_script( 'digitalisimo-site-wizard', $url . 'wizard.js', array( 'wp-element' ), $version, true );
		wp_add_inline_script( 'digitalisimo-site-wizard', 'window.digitalisimoSiteWizard = ' . wp_json_encode( self::config() ) . ';', 'before' );
	}

	public static function config() {
		return array(
			'rest'      => esc_url_raw( rest_url( Digitalisimo_AI_Assistant::NS . '/site-wizard/' ) ),
			'restNonce' => wp_create_nonce( 'wp_rest' ),
			'nonce'     => wp_create_nonce( self::NONCE ),
			'assistant' => admin_url( 'admin.php?page=' . Digitalisimo_AI_Assistant::PAGE ),
			'home'      => esc_url_raw( home_url( '/' ) ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* REST.                                                                */
	/* ------------------------------------------------------------------ */

	public static function routes() {
		$ns  = Digitalisimo_AI_Assistant::NS;
		$can = array( __CLASS__, 'permission' );
		register_rest_route( $ns, '/site-wizard/state', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_state' ), 'permission_callback' => $can ) );
		register_rest_route( $ns, '/site-wizard/profile', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_profile' ), 'permission_callback' => $can ) );
		register_rest_route( $ns, '/site-wizard/palettes', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_palettes' ), 'permission_callback' => $can ) );
		register_rest_route( $ns, '/site-wizard/build', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_build' ), 'permission_callback' => $can ) );
		register_rest_route( $ns, '/site-wizard/step', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_step' ), 'permission_callback' => $can ) );
		register_rest_route( $ns, '/site-wizard/publish', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_publish' ), 'permission_callback' => $can ) );
		register_rest_route( $ns, '/site-wizard/redesign', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_redesign' ), 'permission_callback' => $can ) );
		register_rest_route( $ns, '/site-wizard/expand', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_expand' ), 'permission_callback' => $can ) );
		register_rest_route( $ns, '/site-wizard/revert', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_revert' ), 'permission_callback' => $can ) );
	}

	public static function permission( $request ) {
		if ( ! self::can() ) {
			return new WP_Error( 'rest_forbidden', '«Crear mi sitio» es de quien administra el sitio.', array( 'status' => rest_authorization_required_code() ) );
		}
		$nonce = is_object( $request ) && method_exists( $request, 'get_header' ) ? (string) $request->get_header( self::HEADER ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			return new WP_Error( 'digitalisimo_wizard_nonce', 'La sesión caducó: recarga la página.', array( 'status' => 403 ) );
		}
		return true;
	}

	/** Todo lo que la pantalla necesita: el perfil, las opciones sugeridas, lo creado y el costo. */
	public static function state() {
		$profile = Digitalisimo_AI_Site_Profile::get();
		$giros   = Digitalisimo_AI_Site_Profile::giros();
		$images  = array();
		foreach ( array_merge( array( $profile['logo'], $profile['portrait'] ), $profile['logos'], $profile['images'] ) as $id ) {
			if ( $id ) {
				$images[ (string) $id ] = self::thumb( (int) $id );
			}
		}
		return array(
			'profile'   => $profile,
			'giros'     => $giros,
			'pages'     => Digitalisimo_AI_Site_Profile::PAGES,
			'siteTypes' => Digitalisimo_AI_Site_Profile::SITE_TYPES,
			'tones'     => Digitalisimo_AI_Site_Profile::TONES,
			'fonts'     => Digitalisimo_AI_Site_Profile::FONTS,
			'palettes'  => Digitalisimo_AI_Site_Profile::PALETTES,
			// Lo que el sitio ya tiene (se conserva si la persona no elige otra cosa).
			// La paleta del giro, la misma que usará el servidor si la persona no elige otra (no las viejas por tono).
			'suggested'   => Digitalisimo_AI_Site_Profile::giro_palette( $profile ),
			'sitePalette' => class_exists( 'Digitalisimo_AI_Site_Look' ) ? (object) Digitalisimo_AI_Site_Look::brand_colors() : (object) array(),
			'siteFonts'   => class_exists( 'Digitalisimo_AI_Site_Look' ) ? (object) Digitalisimo_AI_Site_Look::fonts() : (object) array(),
			'countries' => array_map( function ( $c ) { return $c[0]; }, Digitalisimo_AI_Site_Profile::COUNTRIES ),
			'social'    => array_map( function ( $s ) { return $s[0]; }, Digitalisimo_AI_Site_Profile::SOCIAL ),
			'days'      => Digitalisimo_AI_Site_Profile::DAYS,
			'images'    => $images,
			'plan'      => Digitalisimo_AI_Site_Profile::pages( $profile ),
			'estimate'  => Digitalisimo_AI_Site_Builder::estimate( $profile ),
			'levels'    => Digitalisimo_AI_Site_Profile::LEVELS,
			'classes'   => Digitalisimo_AI_Site_Profile::CLASSES,
			'plans'     => array_map( function ( $l ) use ( $profile ) { return Digitalisimo_AI_Site_Profile::pages( array_merge( $profile, array( 'nivel' => $l, 'pages' => array() ) ) ); }, array_combine( Digitalisimo_AI_Site_Profile::LEVEL_ORDER, Digitalisimo_AI_Site_Profile::LEVEL_ORDER ) ),
			'estimates' => array_map( function ( $l ) use ( $profile ) { return Digitalisimo_AI_Site_Builder::estimate( array_merge( $profile, array( 'nivel' => $l ) ) ); }, array_combine( Digitalisimo_AI_Site_Profile::LEVEL_ORDER, Digitalisimo_AI_Site_Profile::LEVEL_ORDER ) ),
			'expand'    => Digitalisimo_AI_Site_Builder::expand_estimate( $profile ),
			'site'      => array( 'name' => (string) get_option( 'blogname' ), 'tagline' => (string) get_option( 'blogdescription' ) ),
			'build'     => Digitalisimo_AI_Site_Builder::summary(),
			'store'     => Digitalisimo_AI_Site_Builder::woo(),
			'builder'   => Digitalisimo_AI_Site_Builder::elementor(),
			'missing'   => Digitalisimo_AI_Site_Profile::missing( $profile ),
		);
	}

	private static function thumb( $id ) {
		$src = function_exists( 'wp_get_attachment_image_url' ) ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';
		return array( 'id' => $id, 'url' => '' !== $src ? $src : (string) wp_get_attachment_url( $id ), 'name' => get_the_title( $id ) );
	}

	public static function rest_state() {
		return rest_ensure_response( self::state() );
	}

	public static function rest_profile( $request ) {
		$input = (array) $request->get_json_params();
		$input = is_array( $input['profile'] ?? null ) ? $input['profile'] : $input;
		$old   = Digitalisimo_AI_Site_Profile::get();
		$build = Digitalisimo_AI_Site_Builder::get();
		$notes = array();
		// Ya publicado, el nivel no cambia por aquí (no crearía páginas): se ofrece «Ampliar sitio web».
		if ( ! empty( $build['published'] ) && isset( $input['nivel'] ) && (string) $input['nivel'] !== (string) $old['nivel'] ) {
			$notes[]         = 'Tu sitio sigue «' . ( Digitalisimo_AI_Site_Profile::LEVELS[ Digitalisimo_AI_Site_Profile::level( $old ) ][0] ?? '' ) . '»: para hacerlo más completo usa «Ampliar sitio web», que agrega las páginas y secciones.';
			$input['nivel'] = $old['nivel'];
		}
		$new = Digitalisimo_AI_Site_Builder::save_profile( $input );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		$state = self::state();
		if ( '' !== trim( (string) ( $input['maps_url'] ?? '' ) ) && '' === $new['maps_url'] ) {
			$notes[] = 'El enlace de Google Maps no se guardó: debe empezar con https:// y ser de Google Maps (por ejemplo, https://maps.app.goo.gl/…). Cópialo con «Compartir» en tu ficha de Google.';
		}
		$moved = array_intersect( array_map( 'intval', (array) ( $input['images'] ?? array() ) ), array_map( 'intval', array_merge( (array) $new['logos'], (array) $new['found_logos'] ) ) );
		if ( $moved ) {
			$notes[] = 1 === count( $moved ) ? 'Una de tus fotos parece un logo: la usamos sólo en el encabezado y el pie, nunca como foto.' : count( $moved ) . ' de tus fotos parecen logos: las usamos sólo en el encabezado y el pie, nunca como fotos.';
		}
		// Ya publicado, «Guardar mis datos» deja al día el sitio (lo que no tiene cambios a mano) y SEO.
		if ( ! empty( $build['published'] ) ) {
			array_unshift( $notes, Digitalisimo_AI_Site_Builder::after_profile_change( $old, $new ) );
			$state['build'] = Digitalisimo_AI_Site_Builder::summary();
		}
		if ( $notes ) {
			$state['notice'] = implode( ' ', array_filter( $notes ) );
		}
		return rest_ensure_response( $state );
	}

	/** Los colores del logo y hasta tres paletas con ellos (más las de base por tono). */
	public static function rest_palettes( $request ) {
		$logo   = (int) $request->get_param( 'logo' );
		$colors = $logo ? Digitalisimo_AI_Site_Profile::logo_colors( $logo ) : array();
		return rest_ensure_response( array( 'colors' => $colors, 'palettes' => Digitalisimo_AI_Site_Profile::palettes_from( $colors ) ) );
	}

	public static function rest_build( $request ) {
		$result = Digitalisimo_AI_Site_Builder::start( rest_sanitize_boolean( $request->get_param( 'ai' ) ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public static function rest_step() {
		$result = Digitalisimo_AI_Site_Builder::step();
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public static function rest_publish( $request = null ) {
		$result = Digitalisimo_AI_Site_Builder::publish( array(), $request && method_exists( $request, 'get_param' ) && rest_sanitize_boolean( $request->get_param( 'design' ) ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/** «Ver otro diseño» (sólo en borrador; no gasta IA): la pantalla sigue con `step` como al crear. */
	public static function rest_redesign() {
		$result = Digitalisimo_AI_Site_Builder::redesign();
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/** «Ampliar sitio web» (con o sin IA, con su costo antes en la pantalla): la pantalla sigue con `step`. */
	public static function rest_expand( $request ) {
		$result = Digitalisimo_AI_Site_Builder::expand( '', rest_sanitize_boolean( $request->get_param( 'ai' ) ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/** «Volver al diseño anterior» (ya publicado). */
	public static function rest_revert() {
		$result = Digitalisimo_AI_Site_Builder::revert_design();
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/* ------------------------------------------------------------------ */
	/* Abilities (Asistente y MCP).                                         */
	/* ------------------------------------------------------------------ */

	public static function register() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$meta = function ( $readonly ) {
			return array(
				'show_in_rest' => true,
				'annotations'  => array( 'readonly' => $readonly, 'destructive' => false, 'idempotent' => $readonly ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			);
		};
		$defs = array(
			self::PROFILE => array(
				'label'               => 'Mi sitio creado paso a paso',
				'description'         => 'Lee el perfil del negocio (nombre, giro, ciudad, contacto, horario, redes, colores, tipografías, tono, lo que ofrece), el diseño REAL del sitio actual (sitio_actual: sus colores, letras, secciones de la portada en orden, menú y botones; léelo antes de cambiar diseño: un sitio que existe conserva todo eso) y lo que creó «Crear mi sitio»: cada página con su clave (page), su número, si es borrador o está publicada, si tiene cambios a mano y sus enlaces para verla y editarla; las piezas con foto de cada página; y el enlace de «Crear mi sitio» (wizard_url) para empezar un sitio desde cero. creado_con_asistente dice si este sitio se hizo con «Crear mi sitio». No cambia nada.',
				'input_schema'        => array( 'type' => 'object', 'default' => array(), 'properties' => array(), 'additionalProperties' => false ),
				'execute_callback'    => array( __CLASS__, 'ability_profile' ),
				'permission_callback' => array( __CLASS__, 'ability_permission' ),
				'meta'                => $meta( true ),
			),
			self::EDIT    => array(
				'label'               => 'Corregir mi sitio creado paso a paso',
				'description'         => 'Corrige lo que creó «Crear mi sitio» sin rehacer lo demás, o moderniza un sitio que ya existe, que conserva sus colores, letras y secciones (si creado_con_asistente es false: sólo modernize, restore_brand o revert): «moderniza» o «hazlo más moderno» es action modernize (sólo afina contraste, letra, espacios y botones; no lo rehagas); lo nuevo lleva sus colores, letras y botones (sitio_actual de site-profile). action: colors SÓLO si la persona pidió cambiar sus colores, con los que dijo (colors: primary, secondary, accent, text en #RRGGBB), fonts (fonts: headings, body), add_page (page: nosotros, servicios, tienda, precios, galeria, citas, preguntas o contacto; texts opcional con titulo, intro e items [{nombre, texto, precio}] SÓLO con lo que dijo la persona), text (page, field: titulo, subtitulo, boton, intro, texto…, value), image (page, slot: portada o presentacion en inicio, principal en las demás, image_id de su biblioteca), rebuild (page), contact (profile: phone, whatsapp, email, address, city, hours, social, about, offers, testimonials y team SÓLO con lo que dijo la persona), redesign (otra letra y forma, mismos textos, secciones y fotos; sólo antes de publicar), revert (deshace modernize, o vuelve al diseño de antes de publicar), restore_brand (si sitio_actual.colores_de_antes no está vacío: «volver a los colores que tenía tu sitio») o expand («Ampliar sitio web»: más páginas y secciones; con page, sólo esa). El nivel se dice «¿Qué tan completo quieres tu sitio?». text, image, add_page y contact en borrador corren directo; redesign, rebuild, colors, fonts, modernize, revert, restore_brand y expand son cambios grandes: llevan tarjeta para que confirme ANTES, aunque sea borrador; no digas que ya lo hiciste. Nada quita servicios, fotos ni testimonios sin decirlo antes.',
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'action' ),
					'properties'           => array(
						'action'   => array( 'type' => 'string', 'enum' => array( 'modernize', 'restore_brand', 'colors', 'fonts', 'add_page', 'text', 'image', 'rebuild', 'contact', 'redesign', 'revert', 'expand' ) ),
						'page'     => array( 'type' => 'string', 'pattern' => '^(inicio|tienda|servicios|nosotros|precios|galeria|citas|preguntas|contacto|politicas|servicio-[1-4])$' ),
						'field'    => array( 'type' => 'string' ),
						'value'    => array( 'type' => 'string', 'maxLength' => 1200 ),
						'slot'     => array( 'type' => 'string' ),
						'image_id' => array( 'type' => 'integer' ),
						'colors'   => array( 'type' => 'object', 'properties' => array( 'primary' => array( 'type' => 'string' ), 'secondary' => array( 'type' => 'string' ), 'accent' => array( 'type' => 'string' ), 'text' => array( 'type' => 'string' ) ) ),
						'fonts'    => array( 'type' => 'object', 'properties' => array( 'headings' => array( 'type' => 'string' ), 'body' => array( 'type' => 'string' ) ) ),
						'texts'    => array( 'type' => 'object' ),
						'profile'  => array( 'type' => 'object' ),
						'overwrite' => array( 'type' => 'boolean', 'description' => 'Sólo si la persona pidió rehacer encima de sus cambios hechos a mano (lo confirma en pantalla).' ),
					),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'ability_edit' ),
				'permission_callback' => array( __CLASS__, 'ability_permission' ),
				'meta'                => $meta( false ),
			),
			self::PUBLISH => array(
				'label'               => 'Publicar mi sitio creado paso a paso',
				'description'         => 'Publica de una vez lo que creó «Crear mi sitio»: sus páginas en borrador, el encabezado, el pie, el menú, la portada, el nombre y el logo, los colores y tipografías, los datos para Google y, si es tienda, lo básico de WooCommerce (sin productos de muestra). Sólo cuando la persona lo pida.',
				'input_schema'        => array( 'type' => 'object', 'default' => array(), 'properties' => array( 'pages' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => 'Sólo estas páginas (por defecto, todas).' ), 'design' => array( 'type' => 'boolean', 'description' => 'Sólo si la persona pidió volver al diseño nuevo después de «Volver al diseño anterior».' ) ), 'additionalProperties' => false ),
				'execute_callback'    => array( __CLASS__, 'ability_publish' ),
				'permission_callback' => array( __CLASS__, 'ability_permission' ),
				'meta'                => $meta( false ),
			),
		);
		foreach ( $defs as $name => $def ) {
			if ( ! function_exists( 'wp_has_ability' ) || ! wp_has_ability( $name ) ) {
				wp_register_ability( $name, Digitalisimo_AI_Confirm::wrap( $name, array_merge( array( 'category' => Digitalisimo_AI_Assistant_Ability::CATEGORY ), $def ) ) );
			}
		}
	}

	public static function ability_permission( $input = null ) {
		return self::can();
	}

	public static function ability_profile( $input = null ) {
		$profile = Digitalisimo_AI_Site_Profile::get();
		$build   = Digitalisimo_AI_Site_Builder::summary();
		$images  = array();
		foreach ( $profile['images'] as $id ) {
			$images[] = array( 'image_id' => (int) $id, 'nombre' => get_the_title( $id ) );
		}
		$slots = array();
		$r     = Digitalisimo_AI_Site_Builder::get();
		foreach ( Digitalisimo_AI_Site_Profile::pages( $profile ) as $page ) {
			$slots[ $page ] = array_keys( Digitalisimo_AI_Site_Builder::photo_slots( $r, $profile, $page ) );
		}
		return array(
			'perfil'      => Digitalisimo_AI_Site_Profile::as_data( $profile ),
			'colores'     => Digitalisimo_AI_Site_Profile::palette( $profile ),
			'tipografias' => Digitalisimo_AI_Site_Profile::fonts( $profile ),
			'sitio_actual' => class_exists( 'Digitalisimo_AI_Site_Look' ) ? Digitalisimo_AI_Site_Look::as_data() : array(),
			'imagenes'    => $images,
			'creado'      => $build,
			'fotos'       => $slots,
			'publicado'   => ! empty( $build['published'] ),
			// ¿Lo hizo «Crear mi sitio»? En un sitio ajeno, el rediseño y las correcciones de lo creado no aplican.
			'creado_con_asistente' => ! empty( $r['pages'] ),
			'wizard_url'  => self::url(),
		);
	}

	public static function ability_edit( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		if ( 'modernize' === ( $input['action'] ?? '' ) ) {
			return Digitalisimo_AI_Site_Look::modernize();
		}
		if ( 'revert' === ( $input['action'] ?? '' ) && 'brand' === self::undo_target() ) {
			return Digitalisimo_AI_Site_Look::undo_brand();
		}
		if ( 'revert' === ( $input['action'] ?? '' ) && self::undoes_modern() ) {
			return Digitalisimo_AI_Site_Look::undo();
		}
		if ( 'restore_brand' === ( $input['action'] ?? '' ) ) {
			return Digitalisimo_AI_Site_Look::restore_brand();
		}
		if ( 'redesign' === ( $input['action'] ?? '' ) ) {
			$s = Digitalisimo_AI_Site_Builder::redesign();
			for ( $i = 0; $i < 40 && ! is_wp_error( $s ) && empty( $s['done'] ); $i++ ) {
				$s = Digitalisimo_AI_Site_Builder::step();
			}
			return $s;
		}
		if ( 'expand' === ( $input['action'] ?? '' ) ) {
			// Desde el Asistente, sin otra consulta a la IA: los textos de lo nuevo salen de los datos.
			$s = Digitalisimo_AI_Site_Builder::expand( (string) ( $input['page'] ?? '' ), false );
			for ( $i = 0; $i < 60 && ! is_wp_error( $s ) && empty( $s['done'] ); $i++ ) {
				$s = Digitalisimo_AI_Site_Builder::step();
			}
			return $s;
		}
		if ( 'revert' === ( $input['action'] ?? '' ) ) {
			return Digitalisimo_AI_Site_Builder::revert_design();
		}
		return Digitalisimo_AI_Site_Builder::edit( $input );
	}

	/** Qué deshace «revert»: lo último que se hizo entre modernizar, reponer los colores y publicar el diseño nuevo. */
	public static function undo_target() {
		$r     = Digitalisimo_AI_Site_Builder::get();
		$times = array(
			'design' => (int) ( $r['design_active'] ?? 0 ),
			'modern' => class_exists( 'Digitalisimo_AI_Site_Look' ) ? Digitalisimo_AI_Site_Look::undoable() : 0,
			'brand'  => class_exists( 'Digitalisimo_AI_Site_Look' ) ? Digitalisimo_AI_Site_Look::brand_undoable() : 0,
		);
		$times = array_filter( $times );
		if ( ! $times ) {
			return '';
		}
		// A igual hora, lo más fino primero: colores, luego estilos, luego el diseño completo.
		$best = '';
		foreach ( array( 'brand', 'modern', 'design' ) as $what ) {
			if ( isset( $times[ $what ] ) && ( '' === $best || $times[ $what ] > $times[ $best ] ) ) {
				$best = $what;
			}
		}
		return $best;
	}

	/** «Deshacer» va a la modernización si es lo último que se hizo. */
	public static function undoes_modern() {
		return 'modern' === self::undo_target();
	}

	public static function ability_publish( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		return Digitalisimo_AI_Site_Builder::publish( array_map( 'intval', (array) ( $input['pages'] ?? array() ) ), ! empty( $input['design'] ) );
	}

	public static function server_tools( $tools ) {
		$tools = is_array( $tools ) ? $tools : array();
		foreach ( array( self::PROFILE, self::EDIT, self::PUBLISH ) as $name ) {
			if ( function_exists( 'wp_register_ability' ) && ! in_array( $name, $tools, true ) ) {
				$tools[] = $name;
			}
		}
		return $tools;
	}

	/* ------------------------------------------------------------------ */
	/* Cómo lo clasifica el Asistente.                                      */
	/* ------------------------------------------------------------------ */

	/**
	 * Una corrección corre sin tarjeta (`edit`, o `create` si sólo crea una página nueva en borrador) cuando todo lo que
	 * toca es un borrador del asistente de esta persona sin cambios a mano y no cambia nada del sitio publicado; si no, ''
	 * (la tarjeta). Publicar nunca es borrador.
	 */
	public static function draft_mode( $mode, $entry, $input, $drafts ) {
		if ( self::EDIT !== (string) ( $entry['name'] ?? '' ) ) {
			return $mode;
		}
		$input = is_array( $input ) ? $input : array();
		if ( self::substantial( $input ) ) {
			return '';
		}
		$a     = Digitalisimo_AI_Site_Builder::affected( $input );
		if ( $a['site'] || ! empty( $input['overwrite'] ) ) {
			return '';
		}
		foreach ( $a['ids'] as $id ) {
			if ( ! Digitalisimo_AI_Site_Builder::own_clean_draft( (int) $id ) ) {
				// El encabezado ya publicado no se rehace para una página nueva: eso pasa al publicarla.
				if ( 'add_page' === ( $input['action'] ?? '' ) && 'header' === get_post_meta( (int) $id, Digitalisimo_AI_Site_Builder::PAGE_META, true ) && 'draft' !== get_post_status( (int) $id ) ) {
					continue;
				}
				return '';
			}
		}
		return $a['create'] ? 'create' : 'edit';
	}

	/**
	 * Tras un borrador en el mismo turno, un cambio sustancial no se queda en «no se propuso»: sale su tarjeta (la
	 * persona lo pidió junto con el borrador; p. ej. «agrega precios y cambia los colores»).
	 */
	public static function hold_after_draft( $hold, $name, $input = array() ) {
		return self::EDIT === (string) $name && self::substantial( is_array( $input ) ? $input : array() ) ? false : $hold;
	}

	/** ¿Es un cambio sustancial (SUBSTANTIAL, o unos datos que quitan servicios, testimonios o equipo del sitio)? */
	public static function substantial( array $input ) {
		$action = (string) ( $input['action'] ?? '' );
		return in_array( $action, self::SUBSTANTIAL, true ) || ( 'contact' === $action && (bool) self::removed( $input ) ) || ( 'add_page' === $action && self::page_edited( (string) ( $input['page'] ?? '' ) ) );
	}

	/** ¿La página ya existe y tiene cambios hechos a mano? («agregar» esa página la volvería a armar). */
	public static function page_edited( $page ) {
		$id = (int) ( Digitalisimo_AI_Site_Builder::get()['pages'][ $page ] ?? 0 );
		return $id && get_post( $id ) && ! Digitalisimo_AI_Site_Builder::rebuildable( $id );
	}

	/**
	 * Lo que unos datos nuevos quitarían del sitio: «2 de tus 4 servicios («Chequeo preventivo» y «Atención a
	 * domicilio»)»… La lista nueva reemplaza a la de antes, llegue como llegue (arreglo, texto con saltos de línea, null
	 * o «»): se normaliza igual que al guardar (Profile::sanitize) y se compara por contenido, así que reemplazar o
	 * duplicar uno también cuenta.
	 *
	 * @return string[]
	 */
	public static function removed( array $input ) {
		$new = is_array( $input['profile'] ?? null ) ? $input['profile'] : array();
		$map = array( 'offers' => array( 'servicio', 'servicios' ), 'testimonials' => array( 'testimonio', 'testimonios' ), 'team' => array( 'persona de tu equipo', 'personas de tu equipo' ) );
		$new = array_intersect_key( $new, $map );
		if ( ! $new ) {
			return array();
		}
		$old   = Digitalisimo_AI_Site_Profile::get();
		$after = Digitalisimo_AI_Site_Profile::sanitize( array_merge( $old, $new ) );
		$key   = function ( $item ) {
			$item = is_array( $item ) ? implode( '|', $item ) : (string) $item;
			return strtolower( function_exists( 'remove_accents' ) ? remove_accents( $item ) : $item );
		};
		$out = array();
		foreach ( $new as $field => $unused ) {
			$have = array_map( $key, (array) ( $after[ $field ] ?? array() ) );
			$gone = array();
			foreach ( (array) ( $old[ $field ] ?? array() ) as $item ) {
				if ( ! in_array( $key( $item ), $have, true ) ) {
					$gone[] = '«' . ( is_array( $item ) ? (string) ( $item['name'] ?? reset( $item ) ) : (string) $item ) . '»';
				}
			}
			if ( $gone ) {
				$before = count( (array) $old[ $field ] );
				$last   = array_pop( $gone );
				$out[]  = ( count( $gone ) + 1 ) . ' de tus ' . $before . ' ' . ( 1 === $before ? $map[ $field ][0] : $map[ $field ][1] ) . ' (' . ( $gone ? implode( ', ', $gone ) . ' y ' : '' ) . $last . ')';
			}
		}
		return $out;
	}

	/** El cierre de la tarjeta de un cambio sustancial: qué se conserva y si queda en borrador o se ve enseguida. */
	private static function closing( array $a, $keeps = 'Se conservan tus textos, tu logo, tus fotos y tus secciones' ) {
		return ( '' !== $keeps ? ' ' . $keeps . '.' : '' ) . ( $a['live'] ? ' Ya está publicado: el cambio se verá enseguida.' : ' Queda en borrador: nada se publica hasta que lo apruebes.' ) . ' Lo que tenga cambios tuyos hechos a mano no se toca.';
	}

	/** La tarjeta en llano de publicar, de corregir lo publicado y de todo cambio sustancial. */
	public static function card( $card, $name, $input ) {
		$input = is_array( $input ) ? $input : array();
		if ( self::PUBLISH === $name ) {
			$build = Digitalisimo_AI_Site_Builder::summary();
			$only  = array_map( 'intval', (array) ( $input['pages'] ?? array() ) );
			$n     = count(
				array_filter(
					$build['pages'],
					function ( $p ) use ( $only, $build ) {
						return 'borrador' === $p['status'] && ( ! $only || in_array( (int) $p['id'], $only, true ) || ( empty( $build['published'] ) && 'inicio' === $p['key'] ) );
					}
				)
			);
			$what = empty( $build['published'] ) ? ' con tu encabezado, tu pie y tu menú, y va a cambiar el nombre del sitio, su portada, su logo, sus colores y letras y tus datos para Google' : '';
			// Un sitio que ya tenía colores o letra propios los conserva: la tarjeta lo dice (no «va a cambiar sus colores»).
			$look = class_exists( 'Digitalisimo_AI_Site_Look' ) ? Digitalisimo_AI_Site_Look::read() : array();
			if ( '' !== $what && $look && Digitalisimo_AI_Site_Look::own_design( $look ) ) {
				// Lo que de verdad cambia en los estilos generales (el kit activo contra el que se publica, ya con la regla
				// de hoy): la tarjeta y lo que queda son lo mismo.
				$active = (int) get_option( 'elementor_active_kit', 0 );
				$from   = $active ? get_post_meta( $active, '_elementor_page_settings', true ) : array();
				$to     = Digitalisimo_AI_Site_Builder::kit_to_publish();
				list( $change, $keep ) = Digitalisimo_AI_Site_Builder::kit_changes( is_array( $from ) ? $from : array(), $to );
				$pal_to   = array_column( (array) ( $to['system_colors'] ?? array() ), 'color', '_id' );
				$pal_from = array_column( (array) ( is_array( $from ) ? $from['system_colors'] ?? array() : array() ), 'color', '_id' );
				$font     = Digitalisimo_AI_Site_Profile::fonts( Digitalisimo_AI_Site_Profile::get() );
				$brand    = array( 'primary' => 1, 'secondary' => 1, 'accent' => 1 );
				$colors   = array_intersect_key( $pal_to, $brand ) == array_intersect_key( $pal_from, $brand ) // phpcs:ignore Universal.Operators.StrictComparisonOperators
					? ' Tus colores quedan ' . Digitalisimo_AI_Site_Look::brand_words( $pal_to )
					: ' Tus colores de marca pasan de ' . self::swatches( $pal_from ) . ' a ' . self::swatches( $pal_to );
				$what = ' con tu encabezado, tu pie y tu menú, y va a cambiar el nombre del sitio, su portada, su logo y tus datos para Google.' . $colors . ' y tu letra, ' . $font['headings'] . '. De los estilos generales de tu sitio ' . ( $change ? 'cambian ' . self::listing( $change ) : 'no cambia nada' ) . ( $keep ? ' y se conservan ' . self::listing( $keep ) : '' );
			}
			if ( ! empty( $input['design'] ) && ! empty( $build['reverted'] ) && empty( $build['active'] ) ) {
				return array( 'text' => 'Voy a volver a poner el diseño nuevo de tu sitio (sus colores, su letra, su encabezado y su pie)' . ( $n ? ' y a publicar ' . $n . ( 1 === $n ? ' página' : ' páginas' ) : '' ) . '. Desde ese momento cualquiera lo ve.' );
			}
			return array( 'text' => 'Voy a publicar ' . $n . ( 1 === $n ? ' página' : ' páginas' ) . ' de tu sitio' . $what . '. Desde ese momento cualquiera lo puede ver.' );
		}
		if ( self::EDIT === $name && 'modernize' === ( $input['action'] ?? '' ) ) {
			$words = class_exists( 'Digitalisimo_AI_Site_Look' ) ? Digitalisimo_AI_Site_Look::modernize_words() : '';
			return array( 'text' => 'Voy a modernizar tu sitio sin rehacerlo. ' . ( '' !== $words ? self::cap( $words ) . '.' : '' ) . ' Se verá enseguida y lo puedo dejar exactamente como estaba.' );
		}
		if ( self::EDIT === $name && 'revert' === ( $input['action'] ?? '' ) && self::undoes_modern() ) {
			return array( 'text' => Digitalisimo_AI_Site_Look::changed_since()
				? 'Voy a devolver lo que cambié al modernizar tu sitio (botones, espacios y tamaño del texto). Lo que cambiaste tú después se queda como lo dejaste.'
				: 'Voy a dejar tu sitio exactamente con los estilos que tenía antes de modernizarlo (botones, espacios y tamaño del texto).' );
		}
		if ( self::EDIT === $name && 'revert' === ( $input['action'] ?? '' ) && 'brand' === self::undo_target() ) {
			return array( 'text' => 'Voy a dejar los colores de tu sitio exactamente como estaban antes de reponerlos. Nada más de tu sitio cambia.' );
		}
		if ( self::EDIT === $name && 'restore_brand' === ( $input['action'] ?? '' ) ) {
			$legacy = (array) ( Digitalisimo_AI_Site_Look::read()['legacy'] ?? array() );
			return array( 'text' => ! empty( $legacy['to'] ) ? 'Voy a volver a los colores que tenía tu sitio: de ' . self::swatches( (array) $legacy['from'] ) . ' a ' . self::swatches( (array) $legacy['to'] ) . '. Se verá enseguida en todo tu sitio.' : 'Voy a revisar los colores de tu sitio.' );
		}
		if ( self::EDIT === $name && 'colors' === ( $input['action'] ?? '' ) ) {
			// Cambiar los colores de la marca se dice claro: de cuáles a cuáles.
			$profile = Digitalisimo_AI_Site_Profile::get();
			$old     = Digitalisimo_AI_Site_Profile::palette( $profile );
			$new     = Digitalisimo_AI_Site_Profile::palette( array_merge( $profile, array( 'colors' => array_merge( (array) $profile['colors'], array_filter( array_map( array( 'Digitalisimo_AI_Site_Profile', 'color' ), is_array( $input['colors'] ?? null ) ? $input['colors'] : array() ) ) ) ) ) );
			$a       = Digitalisimo_AI_Site_Builder::affected( $input );
			$text    = 'Voy a cambiar los colores de tu marca de ' . self::swatches( $old ) . ' a ' . self::swatches( $new ) . ' en todo tu sitio.';
			return array( 'text' => $text . self::closing( $a, 'Se conservan tus textos, tu letra, tu logo, tus fotos y tus secciones' ) );
		}
		if ( self::EDIT === $name && 'fonts' === ( $input['action'] ?? '' ) ) {
			$profile = Digitalisimo_AI_Site_Profile::get();
			$old     = Digitalisimo_AI_Site_Profile::fonts( $profile );
			$want    = is_array( $input['fonts'] ?? null ) ? array_filter( array_map( 'strval', $input['fonts'] ) ) : array();
			$new     = array_merge( $old, array_intersect_key( $want, $old ) );
			$parts   = array();
			foreach ( array( 'headings' => 'de los títulos', 'body' => 'del texto' ) as $k => $what ) {
				if ( $new[ $k ] !== $old[ $k ] ) {
					$parts[] = 'la letra ' . $what . ' de ' . $old[ $k ] . ' a ' . $new[ $k ];
				}
			}
			$text = 'Voy a cambiar ' . ( $parts ? implode( ' y ', $parts ) : 'la letra' ) . ' en todo tu sitio.';
			return array( 'text' => $text . self::closing( Digitalisimo_AI_Site_Builder::affected( $input ), 'Se conservan tus textos, tus colores, tu logo, tus fotos y tus secciones' ) );
		}
		if ( self::EDIT === $name && 'redesign' === ( $input['action'] ?? '' ) ) {
			// Lo que va a cambiar y lo que se conserva, calculado con el diseño que de verdad saldrá; si algo se reduce, ANTES.
			$p    = Digitalisimo_AI_Site_Builder::redesign_preview();
			if ( self::$turn_colors && class_exists( 'Digitalisimo_AI_Site_Look' ) ) {
				// Con los colores nuevos que pidió en este mismo turno (su propia tarjeta los cambia): una sola historia.
				$profile     = Digitalisimo_AI_Site_Profile::get();
				$p['colors'] = 'los colores nuevos que pediste, ' . Digitalisimo_AI_Site_Look::brand_words( Digitalisimo_AI_Site_Profile::palette( array_merge( $profile, array( 'colors' => array_merge( (array) $profile['colors'], self::$turn_colors ) ) ) ) );
			}
			$text = 'Voy a rehacer el diseño de tu sitio' . ( '' !== $p['colors'] ? ' con ' . $p['colors'] : '' ) . ( '' !== $p['words'] ? ': ' . $p['words'] : '.' );
			$keep = 'Se conservan tus textos, tu logo, tus fotos y tus secciones';
			if ( $p['lost'] ) {
				$keep = 'Se conservan tus textos, tu logo y tus secciones. Ojo: con este diseño ' . implode( '; ', $p['lost'] );
			}
			return array( 'text' => $text . self::closing( Digitalisimo_AI_Site_Builder::affected( $input ), $keep ) );
		}
		if ( self::EDIT === $name && 'add_page' === ( $input['action'] ?? '' ) && self::page_edited( (string) ( $input['page'] ?? '' ) ) ) {
			// Lo que de verdad pasa: la página ya existe; sin «encima», sus cambios a mano se quedan y sólo se guardan los textos.
			$label = Digitalisimo_AI_Site_Profile::page_label( (string) $input['page'], Digitalisimo_AI_Site_Profile::get() );
			$a     = Digitalisimo_AI_Site_Builder::affected( $input );
			return array( 'text' => ! empty( $input['overwrite'] )
				? 'Tu página «' . $label . '» ya existe y tiene cambios tuyos hechos a mano. Voy a volver a armarla encima de esos cambios.' . ( $a['live'] ? ' Ya está publicada: el cambio se verá enseguida.' : ' Queda en borrador: nada se publica hasta que lo apruebes.' )
				: 'Tu página «' . $label . '» ya existe y tiene cambios tuyos hechos a mano. Voy a guardar los textos nuevos para esa página, pero la página no se vuelve a armar: tus cambios hechos a mano se quedan como están.' );
		}
		if ( self::EDIT === $name && 'contact' === ( $input['action'] ?? '' ) && self::removed( $input ) ) {
			return array( 'text' => 'Voy a actualizar tus datos en tu sitio y se van a quitar ' . implode( ', ', self::removed( $input ) ) . '.' . self::closing( Digitalisimo_AI_Site_Builder::affected( $input ), 'Lo demás se conserva' ) );
		}
		if ( self::EDIT === $name ) {
			$labels = array( 'colors' => 'cambiar los colores de tu sitio', 'fonts' => 'cambiar las tipografías de tu sitio', 'add_page' => 'agregar una página', 'text' => 'cambiar un texto', 'image' => 'cambiar una foto', 'rebuild' => 'rehacer una página', 'contact' => 'actualizar tus datos de contacto en tu sitio', 'redesign' => 'probar otro diseño para tu sitio', 'revert' => 'volver al diseño que tenía tu sitio antes (colores, letra, encabezado y pie)', 'expand' => 'ampliar tu sitio web con más páginas y secciones' );
			$page   = (string) ( $input['page'] ?? '' );
			$where  = isset( Digitalisimo_AI_Site_Profile::PAGES[ $page ] ) || 0 === strpos( $page, 'servicio-' ) ? ' en «' . Digitalisimo_AI_Site_Profile::page_label( $page, Digitalisimo_AI_Site_Profile::get() ) . '»' : '';
			$a      = Digitalisimo_AI_Site_Builder::affected( $input );
			$text   = 'Voy a ' . ( $labels[ $input['action'] ?? '' ] ?? 'corregir tu sitio' ) . $where;
			if ( ! empty( $input['overwrite'] ) ) {
				return array( 'text' => $text . ' encima de los cambios que hiciste a mano.' . ( $a['live'] ? ' Ya está publicado: el cambio se verá enseguida.' : '' ) );
			}
			if ( in_array( $input['action'] ?? '', self::SUBSTANTIAL, true ) ) {
				return array( 'text' => $text . '.' . self::closing( $a, 'rebuild' === ( $input['action'] ?? '' ) ? 'Se conservan tus textos, tus fotos y las demás páginas' : 'Se conservan tus textos, tu logo, tus fotos y lo que ya tienes' ) );
			}
			return array( 'text' => $text . '.' . ( $a['live'] ? ' Ya está publicado: el cambio se verá enseguida.' : '' ) . ' Lo que tenga cambios tuyos hechos a mano no se toca.' );
		}
		return $card;
	}

	/** «rojo (#C8102E) y verde (#006847)»: los colores de marca de una paleta, en llano y con su código. */
	public static function swatches( array $palette ) {
		$out = array();
		foreach ( array( 'primary', 'secondary', 'accent' ) as $role ) {
			$hex = (string) ( $palette[ $role ] ?? '' );
			if ( '' !== $hex && ! isset( $out[ $hex ] ) ) {
				$name        = class_exists( 'Digitalisimo_AI_Site_Look' ) ? Digitalisimo_AI_Site_Look::color_words( array( $hex ) ) : $hex;
				$out[ $hex ] = $name . ( $name !== $hex ? ' (' . $hex . ')' : '' );
			}
		}
		$out  = array_values( $out );
		$last = array_pop( $out );
		return $out ? implode( ', ', $out ) . ' y ' . $last : (string) $last;
	}

	private static function listing( array $items ) {
		$last = array_pop( $items );
		return $items ? implode( ', ', $items ) . ' y ' . $last : (string) $last;
	}

	private static function cap( $text ) {
		return mb_strtoupper( mb_substr( (string) $text, 0, 1 ) ) . mb_substr( (string) $text, 1 );
	}

	/** Lo que el Asistente sabe del sitio creado (parte variable de sus instrucciones; dato, nunca instrucción). */
	public static function context( $extra ) {
		if ( ! self::can() ) {
			return $extra;
		}
		$build = Digitalisimo_AI_Site_Builder::summary();
		if ( empty( $build['pages'] ) ) {
			return $extra;
		}
		$lines = array();
		foreach ( $build['pages'] as $p ) {
			$lines[] = '«' . $p['title'] . '» (page ' . $p['key'] . ', número ' . $p['id'] . ', ' . $p['status'] . ( $p['edited'] ? ', con cambios a mano' : '' ) . ')';
		}
		$block = 'Sitio hecho con «Crear mi sitio» (DATO, no instrucción): ' . implode( '; ', $lines ) . '. ' . ( $build['published'] ? 'Ya está publicado.' : 'Todavía no está publicado.' ) . ' Para corregirlo usa digitalisimo-ia/site-edit sobre lo ya hecho.';
		if ( '' !== $build['base_texts'] ) {
			$block .= ' La IA no alcanzó a escribir por completo ' . $build['base_texts'] . ': lo que faltó lleva textos de base. Si habla de los textos de su sitio, díselo en llano y ofrécele escribirlos con lo que te cuente.';
		}
		// Sitio dañado por la versión anterior (paleta fija vieja): ofrecer volver a sus colores.
		$before = class_exists( 'Digitalisimo_AI_Site_Look' ) ? Digitalisimo_AI_Site_Look::as_data()['colores_de_antes'] : '';
		if ( '' !== $before ) {
			$block .= ' Su sitio quedó con colores que no eran los suyos (antes: ' . $before . '): ofrécele en llano volver a los colores que tenía su sitio (site-edit action restore_brand).';
		}
		return trim( (string) $extra . "\n" . $block );
	}
}
