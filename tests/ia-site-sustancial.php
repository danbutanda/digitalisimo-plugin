<?php
/**
 * IA Tools · Los cambios SUSTANCIALES del sitio piden confirmar ANTES (reporte del dueño del 2026-12-06 en su propio
 * sitio: pidió «un diseño más moderno con colores azules y morados y verdes» y el Asistente rehízo todo sin preguntar;
 * «cambios sustanciales sí debe preguntar»; además, «al rehacer el diseño, las fotos de servicios de la portada se
 * redujeron a dos»). Sin WordPress y sin la API real (el modelo es el doble `digitalisimo_ai_assistant_pre_model`):
 *   S1  redesign, rebuild, colors, fonts, modernize, revert, restore_brand y expand piden la tarjeta aunque todo sea
 *       borrador y no escriben NADA antes de confirmar; la tarjeta no lleva casilla (por el MCP, una sola llamada);
 *   S2  lo que no es sustancial sigue «primero mostrar», sin tarjeta: un texto, una foto, una página nueva, un dato;
 *       unos datos que QUITAN servicios sí piden tarjeta y lo dicen;
 *   S3  la tarjeta del rediseño dice en llano qué cambia (colores y letra), qué se conserva y que queda en borrador;
 *       si el diseño mostrara menos fotos, lo dice ANTES;
 *   S4  un rediseño sobre una portada con 6 fotos de servicios conserva las 6 (y los testimonios y la foto de la
 *       presentación no se quedan fuera en ninguna forma);
 *   S5  la guía va en la descripción de site-edit (cabe sin cortarse), no en las instrucciones;
 *   S6  (revisión) un borrador y algo sustancial en el MISMO turno: el borrador corre y lo sustancial sale con su
 *       tarjeta (no queda «no se propuso»);
 *   S7  unos datos que quitan servicios, testimonios o equipo piden tarjeta llegue la lista como llegue (texto con
 *       saltos de línea, null, «») y por contenido: reemplazar o duplicar uno también;
 *   S8  confirmado, la portada y Servicios muestran exactamente los servicios que quedan (los textos se sincronizan);
 *   S9  colores y rediseño en el mismo turno: la tarjeta del rediseño dice los colores NUEVOS pedidos;
 *   S10 «agregar» una página que ya existe con cambios a mano pide tarjeta y dice lo que de verdad pasa.
 * Uso: php tests/ia-site-sustancial.php
 */
namespace {
	require __DIR__ . '/ia-assistant-agent/wp.php';
	define( 'ELEMENTOR_VERSION', '3.99.0' );
	define( 'MB_IN_BYTES', 1048576 );
	$GLOBALS['users'][1]['caps'] = array_merge( $GLOBALS['users'][1]['caps'], array( 'edit_pages', 'upload_files', 'unfiltered_html' ) );
	$GLOBALS['users'][2]['caps'][] = 'edit_pages';

	function get_theme_mod( $k, $d = false ) { return $GLOBALS['theme_mods'][ $k ] ?? $d; }
	function set_theme_mod( $k, $v ) { $GLOBALS['theme_mods'][ $k ] = $v; }
	function get_registered_nav_menus() { return array( 'menu-1' => 'Header', 'menu-2' => 'Footer' ); }
	function wp_update_post( $d, $err = false ) { $p = $GLOBALS['posts'][ (int) $d['ID'] ] ?? null; if ( ! $p ) return 0; foreach ( $d as $k => $v ) $p->$k = is_string( $v ) ? wp_unslash( $v ) : $v; return (int) $d['ID']; }
	function get_post_status( $id ) { $p = get_post( $id ); return $p ? $p->post_status : false; }
	function get_preview_post_link( $p ) { $p = get_post( $p ); return 'https://sitio.test/?page_id=' . $p->ID . '&preview=true'; }
	function wp_get_attachment_url( $id ) { $p = get_post( $id ); return $p && 'attachment' === $p->post_type ? 'https://sitio.test/wp-content/uploads/' . $p->post_title . '.png' : false; }
	function wp_get_attachment_image_url( $id, $size = '' ) { return wp_get_attachment_url( $id ); }
	function get_attached_file( $id ) { return $GLOBALS['files'][ $id ] ?? ''; }
	function wp_get_attachment_metadata( $id ) { return array( 'width' => 600, 'height' => 600 ); }
	function esc_url( $u ) { return (string) $u; }
	function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); return true; }
	function wp_create_nav_menu( $name ) { $id = $GLOBALS['next_id']++; $GLOBALS['navmenus'][ $id ] = (object) array( 'term_id' => $id, 'name' => $name, 'slug' => sanitize_title( $name ) ); return $id; }
	function wp_get_nav_menu_object( $m ) { foreach ( $GLOBALS['navmenus'] ?? array() as $o ) if ( $o->term_id === $m || $o->name === $m ) return $o; return false; }
	function wp_update_nav_menu_item( $menu, $item, $data ) { $id = wp_insert_post( array( 'post_type' => 'nav_menu_item', 'post_status' => 'publish', 'post_title' => $data['menu-item-title'] ) ); $GLOBALS['menu_items'][ $menu ][] = (object) array( 'ID' => $id, 'object_id' => (int) $data['menu-item-object-id'], 'title' => $data['menu-item-title'] ); return $id; }
	function menu_ids( $menu ) { return array_values( array_map( function ( $i ) { return $i->object_id; }, array_filter( $GLOBALS['menu_items'][ $menu ] ?? array(), function ( $i ) { return isset( $GLOBALS['posts'][ $i->ID ] ); } ) ) ); }
	function wp_trash_post( $id ) { $GLOBALS['posts'][ $id ]->post_status = 'trash'; return $GLOBALS['posts'][ $id ]; }
	function is_singular() { return ! empty( $GLOBALS['singular'] ); }
	function get_queried_object_id() { return (int) ( $GLOBALS['singular'] ?? 0 ); }
	function get_current_blog_id() { return 1; }
	function wp_max_upload_size() { return 8388608; }
	// DIGITALÍSIMO SEO instalado (sólo su opción).
	class Digitalisimo_Integrations_Settings { const OPTION = 'digitalisimo_integrations_options'; }

	require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
	foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', '' ) as $part ) {
		require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
	}
	require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant-learning.php';
	require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-usage-prices.php';
	foreach ( array( 'profile', 'look', 'texts', 'design', 'sections', 'layout', 'builder', 'wizard' ) as $part ) {
		$file = dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-site-' . $part . '.php';
		if ( ! is_readable( $file ) ) {
			echo "FALLA: no existe «Crear mi sitio» ({$part})\n";
			exit( 1 );
		}
		require $file;
	}
	$P = 'Digitalisimo_AI_Site_Profile';
	$B = 'Digitalisimo_AI_Site_Builder';
	$W = 'Digitalisimo_AI_Site_Wizard';

	$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
	$GLOBALS['options']['blogname']                = 'Mi sitio';
	$GLOBALS['options']['blogdescription']         = 'Otro sitio realizado con WordPress';
	$GLOBALS['options']['show_on_front']           = 'posts';
	add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => $GLOBALS['per_day'] ?? 0, 'concurrent' => 1 ); } );
	Digitalisimo_AI_Assistant::init();
	Digitalisimo_AI_Site_Wizard::init();
	do_action( 'wp_abilities_api_init' );

	// El modelo simulado: cuenta las llamadas y contesta lo que diga $GLOBALS['reply'].
	$GLOBALS['model_calls'] = array();
	add_filter(
		'digitalisimo_ai_assistant_pre_model',
		function ( $pre, $request ) {
			$GLOBALS['model_calls'][] = $request;
			if ( $GLOBALS['script'] ?? array() ) {
				return array_shift( $GLOBALS['script'] );
			}
			return array( 'text' => (string) ( $GLOBALS['reply'] ?? 'Listo.' ), 'usage' => array( 'input' => 2100, 'output' => 1800 ) );
		},
		10,
		2
	);

	// Redirecciones simuladas de Google Maps (nunca la red).
	function wp_safe_remote_head( $url, $args = array() ) { return array( 'headers' => array( 'location' => $GLOBALS['redirects'][ $url ] ?? '' ) ); }
	function wp_remote_retrieve_header( $res, $h ) { return $res['headers'][ $h ] ?? ''; }
	if ( ! function_exists( 'wp_delete_nav_menu' ) ) { function wp_delete_nav_menu( $m ) { return true; } }
	$D = 'Digitalisimo_AI_Site_Design';
	$L = 'Digitalisimo_AI_Site_Layout';

	$img = function ( $name ) {
		return wp_insert_post( array( 'post_type' => 'attachment', 'post_mime_type' => 'image/png', 'post_title' => $name, 'post_status' => 'inherit' ) );
	};
	// El diseño DIGITALÍSIMO que ya tenía el sitio (el kit inicial: colores y letra del Manual de identidad v1.0): su
	// kit activo y su encabezado publicado.
	$oldkit = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Kit DIGITALÍSIMO' ) );
	$oldset = array( 'system_colors' => array( array( '_id' => 'primary', 'title' => 'Primario', 'color' => '#1592DA' ), array( '_id' => 'secondary', 'title' => 'Secundario', 'color' => '#0B2A45' ), array( '_id' => 'text', 'title' => 'Texto', 'color' => '#4E5863' ), array( '_id' => 'accent', 'title' => 'Acento', 'color' => '#00A86B' ) ), 'system_typography' => array( array( '_id' => 'primary', 'title' => 'Primario', 'typography_font_family' => 'Geist' ), array( '_id' => 'text', 'title' => 'Texto', 'typography_font_family' => 'Geist' ) ) );
	update_post_meta( $oldkit, '_elementor_template_type', 'kit' );
	update_post_meta( $oldkit, '_elementor_page_settings', $oldset );
	$GLOBALS['options']['elementor_active_kit'] = $oldkit;
	$oldhead = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Encabezado DIGITALÍSIMO' ) );
	update_post_meta( $oldhead, '_elementor_template_type', 'header' );
	update_post_meta( $oldhead, '_elementor_data', '[{"id":"viejo","elType":"container","elements":[]}]' );

	$logo  = $img( 'logo' );
	$fotos = array();
	for ( $i = 1; $i <= 7; $i++ ) {
		$fotos[] = $img( 'foto-' . $i );
	}
	$week = array( 'state' => 'open', 'from' => '09:00', 'to' => '19:00' );
	$base = array(
		'name' => 'Clínica Santa Fe', 'giro' => 'salud', 'tone' => 'profesional', 'city' => 'Torreón', 'region' => 'Coahuila', 'country' => 'MX',
		'address' => 'Av. Morelos 820, Centro', 'postal' => '27000', 'phone' => '8711234567', 'whatsapp' => '8717654321', 'email' => 'citas@clinicasantafe.mx',
		'hours' => array( 'mon' => $week, 'tue' => $week, 'wed' => $week, 'thu' => $week, 'fri' => $week, 'sat' => array( 'state' => 'open', 'from' => '09:00', 'to' => '14:00' ) ),
		'social' => array( 'facebook' => 'https://facebook.com/clinicasantafe' ), 'about' => 'Atención médica familiar en el centro de Torreón, con cita.',
		'offers' => array( 'Consulta general', 'Control de peso', 'Chequeo preventivo', 'Atención a domicilio' ), 'logo' => $logo, 'images' => array_slice( $fotos, 0, 6 ),
		'colors' => array( 'primary' => '#0F7C8C', 'secondary' => '#12355B', 'accent' => '#E07A2E', 'text' => '#1F2933' ), 'pages' => array(), 'site_type' => '', 'fonts' => array(), 'testimonials' => array(), 'team' => array(),
	);
	$reset = function () use ( $oldkit ) {
		foreach ( array( 'digitalisimo_ai_site_build', 'digitalisimo_ai_site_profile', 'digitalisimo_ai_site_design_active' ) as $o ) {
			unset( $GLOBALS['options'][ $o ] );
		}
		$GLOBALS['options']['elementor_active_kit'] = $oldkit;
	};
	$build = function ( array $profile, $ai = false ) use ( $reset ) {
		$reset();
		Digitalisimo_AI_Site_Profile::save( $profile );
		$s = Digitalisimo_AI_Site_Builder::run_all( $ai );
		check( ! is_wp_error( $s ) && ! empty( $s['done'] ), 'el sitio se construye (' . ( is_wp_error( $s ) ? $s->get_error_message() : '' ) . ')' );
		return Digitalisimo_AI_Site_Builder::get();
	};
	$data = function ( $id ) {
		$d = json_decode( (string) get_post_meta( (int) $id, '_elementor_data', true ), true );
		return is_array( $d ) ? $d : array();
	};
	$names = function ( array $data ) {
		$out = array();
		foreach ( $data as $sec ) {
			$out[] = trim( (string) ( $sec['settings']['css_classes'] ?? '' ) );
		}
		return $out;
	};
	$photos = function ( $node, array $skip ) use ( &$photos ) {
		$out = array();
		if ( is_array( $node ) ) {
			if ( isset( $node['id'], $node['url'] ) && is_numeric( $node['id'] ) && false !== strpos( (string) $node['url'], '/uploads/' ) && ! in_array( (int) $node['id'], $skip, true ) ) {
				$out[] = (int) $node['id'];
			}
			foreach ( $node as $v ) {
				$out = array_merge( $out, $photos( $v, $skip ) );
			}
		}
		return $out;
	};
	$site_photos = function ( array $r ) use ( $data, $photos, $logo ) {
		$all = array();
		foreach ( $r['pages'] as $id ) {
			$all = array_merge( $all, $photos( $data( $id ), array( $logo ) ) );
		}
		return $all;
	};
	$widgets = function ( $node ) use ( &$widgets ) {
		$out = array();
		if ( is_array( $node ) ) {
			if ( isset( $node['widgetType'] ) ) {
				$out[] = $node;
			}
			foreach ( $node as $v ) {
				$out = array_merge( $out, $widgets( $v ) );
			}
		}
		return $out;
	};
	// La sección de una página por su nombre (css_classes «dsw-sec-servicios …»).
	$section = function ( $id, $name ) use ( $data ) {
		foreach ( $data( $id ) as $sec ) {
			if ( preg_match( '/(^|[\s-])' . preg_quote( $name, '/' ) . '(\s|$)/', (string) ( $sec['settings']['css_classes'] ?? '' ) ) ) {
				return $sec;
			}
		}
		return array();
	};
	$service_photos = function ( $id ) use ( $section, $widgets ) {
		return count( array_filter( $widgets( $section( $id, 'servicios' ) ), function ( $w ) { return 'image-box' === $w['widgetType']; } ) );
	};

	// El Asistente de verdad: el modelo pide la herramienta y se ve si sale la tarjeta o si corre sola.
	$desk  = new ReflectionProperty( 'Digitalisimo_AI_Assistant_Context', 'desk' );
	if ( PHP_VERSION_ID < 80100 ) $desk->setAccessible( true );
	$req   = function ( array $params = array() ) { return new WP_REST_Request( $params, array( 'X-Digitalisimo-Assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) ); };
	$route = function ( $callback, WP_REST_Request $request ) use ( $desk ) {
		$desk->setValue( null, 0 );
		$allowed = Digitalisimo_AI_Assistant::permission( $request );
		return true === $allowed ? call_user_func( array( 'Digitalisimo_AI_Assistant', $callback ), $request ) : $allowed;
	};
	$of    = function ( $events, $type ) { return array_values( array_filter( $events, function ( $e ) use ( $type ) { return $e['type'] === $type; } ) ); };
	$n     = 0;
	$ask   = function ( array $input, $message = 'hazlo' ) use ( $route, $req, $of, &$n ) {
		$GLOBALS['script'] = array( array( 'text' => 'Va.', 'calls' => array( array( 'id' => 'toolu_' . ( ++$n ), 'name' => Digitalisimo_AI_Assistant_Tools::tool_name( Digitalisimo_AI_Site_Wizard::EDIT ), 'input' => $input ) ) ), 'Listo.' );
		$res = $route( 'rest_message', $req( array( 'message' => $message ) ) );
		$ev  = $res instanceof WP_REST_Response ? $res->data['events'] : array();
		return array( 'conv' => $ev[0]['id'] ?? 0, 'card' => $of( $ev, 'confirm' )[0]['action'] ?? null, 'tool' => $of( $ev, 'tool' ), 'events' => $ev );
	};
	$yes   = function ( array $asked ) use ( $route, $req, $of ) {
		$GLOBALS['script'] = array( 'Listo.' );
		$res = $route( 'rest_confirm', $req( array( 'conversation' => $asked['conv'], 'action' => $asked['card']['id'] ?? '', 'decision' => 'approve' ) ) );
		return $res instanceof WP_REST_Response ? $of( $res->data['events'], 'tool' ) : array();
	};
	// Todo lo que escribe «Crear mi sitio»: las páginas, el encabezado, el pie, el kit y su estado.
	$snapshot = function () use ( $data ) {
		$r   = Digitalisimo_AI_Site_Builder::get();
		$out = array( 'build' => $GLOBALS['options']['digitalisimo_ai_site_build'] ?? null, 'profile' => $GLOBALS['options']['digitalisimo_ai_site_profile'] ?? null, 'kit_active' => $GLOBALS['options']['elementor_active_kit'] ?? 0 );
		foreach ( array_merge( array_values( (array) $r['pages'] ), array( (int) ( $r['header'] ?? 0 ), (int) ( $r['footer'] ?? 0 ), (int) ( $r['kit'] ?? 0 ) ) ) as $id ) {
			$out[ $id ] = array( get_post_meta( $id, '_elementor_data', true ), get_post_meta( $id, '_elementor_page_settings', true ), get_post( $id ) ? get_post( $id )->post_status : '' );
		}
		return $out;
	};
	$GLOBALS['user'] = 1;

	/* ---------------- S4 (primero, el caso real): otro diseño no reduce las fotos de los servicios ---------------- */
	// Un negocio cuya forma de servicios hoy lleva foto y cuyo «otro diseño», sin la regla, la cambiaría por una sin foto.
	$many = array();
	for ( $i = 1; $i <= 30; $i++ ) {
		$many[] = $img( 'foto-s' . $i );
	}
	$six  = array( 'Corte de cabello', 'Tinte', 'Manicure', 'Pedicure', 'Maquillaje', 'Peinado de novia' );
	$case = null;
	foreach ( array( 'Estética Bella', 'Salón Aurora', 'Estudio Luna', 'Belleza Total', 'Salón Diva', 'Estética Rosa', 'Estudio Glam', 'Salón Brisa', 'Estética Sol', 'Salón Perla', 'Estética Coral', 'Salón Jade' ) as $name ) {
		$p = $P::sanitize( array_merge( $base, array( 'name' => $name, 'giro' => 'belleza', 'offers' => $six, 'images' => array_slice( $many, 0, 24 ), 'pages' => array( 'contacto' ) ) ) );
		if ( 'image_cards' === $D::style( $p, 0 )['variant']['servicios'] && 'image_cards' !== $D::style( $p, 1 )['variant']['servicios'] ) {
			$case = $name;
			break;
		}
	}
	check( null !== $case, 'S4: hay un negocio donde el diseño siguiente cambiaría la forma de los servicios (el caso del dueño)' );
	$r = $build( array_merge( $base, array( 'name' => (string) $case, 'giro' => 'belleza', 'offers' => $six, 'images' => array_slice( $many, 0, 24 ), 'pages' => array( 'contacto' ), 'testimonials' => array(
		array( 'name' => 'Ana', 'text' => 'Me encantó el corte.' ), array( 'name' => 'Bety', 'text' => 'Muy buen trato.' ), array( 'name' => 'Carla', 'text' => 'El tinte quedó perfecto.' ),
		array( 'name' => 'Diana', 'text' => 'Puntuales y amables.' ), array( 'name' => 'Elena', 'text' => 'Mi peinado de novia, precioso.' ), array( 'name' => 'Fer', 'text' => 'Volveré pronto.' ),
	) ) ) );
	$home = $r['pages']['inicio'];
	check( 6 === $service_photos( $home ), 'S4: la portada arranca con las 6 fotos de servicios (' . $service_photos( $home ) . ')' );

	/* ---------------- S3: la tarjeta del rediseño, en llano y ANTES ---------------- */
	$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
	$card    = Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::EDIT ], array( 'action' => 'redesign' ), 'write' );
	$text    = (string) ( $card['text'] ?? '' );
	check( 0 === strpos( $text, 'Voy a rehacer el diseño de tu sitio' ), 'S3: la tarjeta dice que va a rehacer el diseño (' . $text . ')' );
	check( false !== strpos( $text, 'Letra ' ) || false !== strpos( $text, 'letra ' ), 'S3: y con qué letra' );
	check( false !== strpos( $text, $L_brand = Digitalisimo_AI_Site_Look::brand_words( $P::palette( $P::get() ) ) ) && '' !== $L_brand, 'S3: y con qué colores (' . $L_brand . ')' );
	check( false !== strpos( $text, 'Se conservan tus textos, tu logo, tus fotos y tus secciones' ), 'S3: qué se conserva' );
	check( false !== strpos( $text, 'Queda en borrador: nada se publica hasta que lo apruebes' ), 'S3: y que queda en borrador' );
	check( empty( $card['ack'] ), 'S3: sin casilla: basta «Sí, hazlo» (es borrador y se deshace)' );
	check( ! preg_match( '/\b(redesign|action|round|image_cards|variant)\b/i', $text ), 'S3: sin palabras técnicas' );
	// Si el diseño mostrara menos fotos en una página, la tarjeta lo dice ANTES.
	$saved = $GLOBALS['options']['digitalisimo_ai_site_build'];
	$GLOBALS['options']['digitalisimo_ai_site_build']['alloc']['slots']['inicio']['extra-1'] = $many[29];
	$warn = (string) ( Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::EDIT ], array( 'action' => 'redesign' ), 'write' )['text'] ?? '' );
	check( false !== strpos( $warn, 'Ojo: con este diseño en «Inicio» se muestran' ) && false === strpos( $warn, 'tus fotos y tus secciones' ), 'S3: si algo se reduce, la tarjeta lo avisa antes (' . $warn . ')' );
	$GLOBALS['options']['digitalisimo_ai_site_build'] = $saved;

	/* ---------------- S1: lo sustancial pide tarjeta y no escribe nada antes ---------------- */
	$draft = function ( $input ) use ( $catalog, $W ) { return Digitalisimo_AI_Assistant_Tools::draft_mode( $catalog[ $W::EDIT ], $input, array() ); };
	$substantial = array(
		'redesign'      => array( 'action' => 'redesign' ),
		'rebuild'       => array( 'action' => 'rebuild', 'page' => 'inicio' ),
		'colors'        => array( 'action' => 'colors', 'colors' => array( 'primary' => '#1D4ED8', 'secondary' => '#6D28D9', 'accent' => '#10B981' ) ),
		'fonts'         => array( 'action' => 'fonts', 'fonts' => array( 'headings' => 'Poppins', 'body' => 'Open Sans' ) ),
		'modernize'     => array( 'action' => 'modernize' ),
		'revert'        => array( 'action' => 'revert' ),
		'restore_brand' => array( 'action' => 'restore_brand' ),
		'expand'        => array( 'action' => 'expand' ),
	);
	check( array_keys( $substantial ) == $W::SUBSTANTIAL, 'S1: la lista de lo sustancial es exactamente ésta' ); // phpcs:ignore Universal.Operators.StrictComparisonOperators
	foreach ( $substantial as $action => $input ) {
		check( '' === $draft( $input ), "S1: «{$action}» sobre un borrador limpio pide tarjeta" );
		$before = $snapshot();
		$asked  = $ask( $input, 'quiero que cambies todo a un diseño más moderno con colores azules, morados y verdes' );
		check( null !== $asked['card'] && ! $asked['tool'], "S1: en el Asistente, «{$action}» sale como tarjeta y no corre (" . wp_json_encode( $asked['tool'] ) . ')' );
		check( $before === $snapshot(), "S1: «{$action}» no escribe nada antes de confirmar" );
		check( empty( $asked['card']['card']['ack'] ), "S1: «{$action}»: sin casilla" );
		if ( 'redesign' === $action ) {
			$text = (string) ( $asked['card']['card']['text'] ?? $asked['card']['text'] ?? '' );
			check( false !== strpos( wp_json_encode( $asked['card'], JSON_UNESCAPED_UNICODE ), 'Queda en borrador' ), 'S1: la tarjeta que ve la persona es la llana del rediseño (' . wp_json_encode( $asked['card'], JSON_UNESCAPED_UNICODE ) . ')' );
		}
	}
	// Por el MCP (sin la tarjeta del chat) sigue siendo una sola llamada: ninguna pide el segundo paso.
	if ( class_exists( 'Digitalisimo_AI_Confirm' ) ) {
		foreach ( $substantial as $action => $input ) {
			$sealed = Digitalisimo_AI_Confirm::seal( $W::EDIT, $input, Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::EDIT ], $input, 'write' ) );
			check( empty( $sealed['ack'] ), "S1: «{$action}» por el MCP no exige segundo paso" );
		}
	}

	/* ---------------- S4: confirmado, el rediseño conserva las 6 fotos de servicios ---------------- */
	$asked = $ask( array( 'action' => 'redesign' ) );
	$done  = $yes( $asked );
	$r     = $B::get();
	check( 1 === (int) $r['round'], 'S4: confirmado, el rediseño se hace (ronda ' . (int) $r['round'] . ')' );
	check( 6 === $service_photos( $r['pages']['inicio'] ), 'S4: y la portada sigue con las 6 fotos de servicios (' . $service_photos( $r['pages']['inicio'] ) . ')' );
	$sec = wp_json_encode( $section( $r['pages']['inicio'], 'testimonios' ), JSON_UNESCAPED_UNICODE );
	foreach ( array( 'Ana', 'Bety', 'Carla', 'Diana', 'Elena', 'Fer' ) as $who ) {
		if ( '{}' !== $sec && '[]' !== $sec ) {
			check( false !== strpos( $sec, $who ), "S4: el testimonio de {$who} sigue en la portada" );
		}
	}
	// Ninguna forma deja fuera una foto o un testimonio: la «cita» con foto cede a la de foto y muestra todos.
	foreach ( array( 'quote', 'cards' ) as $v ) {
		$out = wp_json_encode( Digitalisimo_AI_Site_Sections::page( 'inicio', $P::get(), array(), array( 'images' => array( 'presentacion' => $many[0] ), 'style' => $D::style( $P::get(), 0, array( 'about' => $v, 'testimonios' => $v ) ) ) ), JSON_UNESCAPED_UNICODE );
		$shown = array_filter( array( 'Me encantó el corte.', 'Muy buen trato.', 'El tinte quedó perfecto.', 'Puntuales y amables.', 'Mi peinado de novia, precioso.', 'Volveré pronto.' ), function ( $t ) use ( $out ) { return false !== strpos( $out, $t ); } );
		check( 6 === count( $shown ), "S4: la forma «{$v}» muestra los 6 testimonios (" . count( $shown ) . ')' );
		check( false !== strpos( $out, '"id":' . $many[0] ), "S4: la forma «{$v}» muestra la foto de la presentación" );
	}
	// Con 8 servicios, cada uno tiene su lugar con foto (antes sólo 6: la forma con foto se caía para todos).
	$eight = array_merge( $six, array( 'Uñas acrílicas', 'Depilación' ) );
	$slots = array_filter( $D::slots( array( 'inicio' ), $P::sanitize( array_merge( $base, array( 'giro' => 'belleza', 'offers' => $eight ) ) ), array( 'variant' => array( 'servicios' => 'image_cards', 'page_hero' => 'band', 'cta' => 'band' ) ) ), function ( $s ) { return 0 === strpos( $s[1], 'servicio-' ); } );
	check( 8 === count( $slots ), 'S4: 8 servicios, 8 lugares con foto (' . count( $slots ) . ')' );

	/* ---------------- S2: lo chico sigue sin tarjeta ---------------- */
	$r = $build( $base );
	check( 'edit' === $draft( array( 'action' => 'text', 'page' => 'inicio', 'field' => 'titulo', 'value' => 'Tu salud en Torreón' ) ), 'S2: un texto, sin tarjeta' );
	check( 'edit' === $draft( array( 'action' => 'image', 'page' => 'inicio', 'slot' => 'portada', 'image_id' => $fotos[6] ) ), 'S2: una foto, sin tarjeta' );
	check( 'create' === $draft( array( 'action' => 'add_page', 'page' => 'precios' ) ), 'S2: una página nueva, sin tarjeta' );
	check( 'edit' === $draft( array( 'action' => 'contact', 'profile' => array( 'phone' => '8719998877' ) ) ), 'S2: un dato de contacto, sin tarjeta' );
	check( 'edit' === $draft( array( 'action' => 'contact', 'profile' => array( 'offers' => array_merge( $base['offers'], array( 'Nutrición' ) ) ) ) ), 'S2: agregar un servicio, sin tarjeta' );
	$asked = $ask( array( 'action' => 'text', 'page' => 'inicio', 'field' => 'titulo', 'value' => 'Tu salud en Torreón' ) );
	check( null === $asked['card'] && $asked['tool'], 'S2: en el Asistente, el texto corre solo y se muestra' );
	$less = array( 'action' => 'contact', 'profile' => array( 'offers' => array( 'Consulta general', 'Control de peso' ) ) );
	check( '' === $draft( $less ), 'S2: unos datos que QUITAN servicios piden tarjeta' );
	$t = (string) ( Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::EDIT ], $less, 'write' )['text'] ?? '' );
	check( false !== strpos( $t, 'se van a quitar 2 de tus 4 servicios' ), 'S2: y la tarjeta dice cuántos se quitan (' . $t . ')' );

	/* ---------------- S6: un borrador y algo sustancial en el mismo turno ---------------- */
	$r     = $build( $base );
	$tn    = Digitalisimo_AI_Assistant_Tools::tool_name( $W::EDIT );
	$turn  = function ( array $inputs, $message ) use ( $route, $req, $tn ) {
		$calls = array();
		foreach ( $inputs as $i => $input ) {
			$calls[] = array( 'id' => 'toolu_t' . $i . wp_rand( 1, 99999 ), 'name' => $tn, 'input' => $input );
		}
		$GLOBALS['script'] = array( array( 'text' => 'Va.', 'calls' => $calls ), 'Listo.' );
		$res = $route( 'rest_message', $req( array( 'message' => $message ) ) );
		return $res instanceof WP_REST_Response ? $res->data['events'] : array();
	};
	$blue = array( 'action' => 'colors', 'colors' => array( 'primary' => '#1D4ED8', 'secondary' => '#6D28D9', 'accent' => '#10B981' ) );
	$ev   = $turn( array( array( 'action' => 'add_page', 'page' => 'precios' ), $blue ), 'agrega precios y cambia los colores a azul, morado y verde' );
	$conf = $of( $ev, 'confirm' );
	check( 1 === count( $conf ) && 'colors' === ( $conf[0]['action']['call']['input']['action'] ?? $conf[0]['action']['input']['action'] ?? '' ) || ( 1 === count( $conf ) && false !== strpos( wp_json_encode( $conf[0], JSON_UNESCAPED_UNICODE ), 'colores de tu marca' ) ), 'S6: tras un borrador en el mismo turno, los colores salen con su tarjeta (' . count( $conf ) . ' tarjetas; ' . mb_substr( wp_json_encode( $of( $ev, 'tool' ), JSON_UNESCAPED_UNICODE ), 0, 400 ) . ')' );
	check( ! empty( $B::get()['pages']['precios'] ), 'S6: y la página nueva (borrador) sí se hizo' );
	check( false === strpos( wp_json_encode( $of( $ev, 'tool' ), JSON_UNESCAPED_UNICODE ), 'No se propuso' ), 'S6: nada queda como «no se propuso»' );

	/* ---------------- S7: quitar servicios llegue como llegue ---------------- */
	$r = $build( array_merge( $base, array( 'testimonials' => array( array( 'name' => 'Ana', 'text' => 'Muy buena atención.' ) ), 'team' => array( array( 'name' => 'Dra. Ruiz', 'role' => 'Médica general' ) ) ) ) );
	foreach ( array(
		'texto con saltos'        => array( 'offers' => "Consulta general\nControl de peso" ),
		'null'                    => array( 'offers' => null ),
		'vacío'                   => array( 'offers' => '' ),
		'testimonios null'        => array( 'testimonials' => null ),
		'equipo vacío'            => array( 'team' => '' ),
		'reemplazar uno'          => array( 'offers' => array( 'Consulta general', 'Control de peso', 'Chequeo preventivo', 'Nutrición' ) ),
		'duplicar uno'            => array( 'offers' => array( 'Consulta general', 'Consulta general', 'Control de peso', 'Chequeo preventivo' ) ),
	) as $label => $prof ) {
		check( '' === $draft( array( 'action' => 'contact', 'profile' => $prof ) ), "S7: «{$label}» quita algo: pide tarjeta" );
	}
	$t = (string) ( Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::EDIT ], array( 'action' => 'contact', 'profile' => array( 'offers' => array( 'Consulta general', 'Control de peso', 'Chequeo preventivo', 'Nutrición' ) ) ), 'write' )['text'] ?? '' );
	check( false !== strpos( $t, 'Atención a domicilio' ), 'S7: la tarjeta dice cuál se quita (' . $t . ')' );
	check( 'edit' === $draft( array( 'action' => 'contact', 'profile' => array( 'offers' => array( 'consulta general', 'Control de peso', 'Chequeo preventivo', 'Atención a domicilio', 'Nutrición' ) ) ) ), 'S7: agregar uno (mismos de antes) sigue sin tarjeta' );

	/* ---------------- S8: confirmado, la portada muestra lo que quedó ---------------- */
	$listed = function ( $page ) use ( $section ) {
		$sec = wp_json_encode( $section( $B_pages = Digitalisimo_AI_Site_Builder::get()['pages'][ $page ], 'servicios' ), JSON_UNESCAPED_UNICODE );
		return array_values( array_filter( array( 'Consulta general', 'Control de peso', 'Chequeo preventivo', 'Atención a domicilio' ), function ( $n ) use ( $sec ) { return false !== strpos( $sec, $n ); } ) );
	};
	check( 4 === count( $listed( 'inicio' ) ), 'S8: la portada arranca con los 4 servicios' );
	$B::edit( array( 'action' => 'contact', 'profile' => array( 'offers' => array( 'Consulta general', 'Control de peso' ) ) ) );
	check( array( 'Consulta general', 'Control de peso' ) === $listed( 'inicio' ), 'S8: la portada muestra sólo los 2 que quedan (' . implode( ', ', $listed( 'inicio' ) ) . ')' );
	check( array( 'Consulta general', 'Control de peso' ) === $listed( 'servicios' ), 'S8: y la página Servicios también (' . implode( ', ', $listed( 'servicios' ) ) . ')' );
	check( array( 'Consulta general', 'Control de peso' ) === array_column( (array) $B::get()['texts']['servicios']['items'], 'nombre' ), 'S8: los textos de Servicios quedan con el perfil' );

	/* ---------------- S9: colores y rediseño en el mismo turno ---------------- */
	$r    = $build( $base );
	$ev   = $turn( array( array( 'action' => 'redesign' ), $blue ), 'cambia todo a un diseño moderno azul, morado y verde' );
	$conf = $of( $ev, 'confirm' );
	$all  = wp_json_encode( $conf, JSON_UNESCAPED_UNICODE );
	$want = Digitalisimo_AI_Site_Look::brand_words( array( 'primary' => '#1D4ED8', 'secondary' => '#6D28D9', 'accent' => '#10B981' ) );
	$redo = '';
	foreach ( $conf as $c ) {
		$j = wp_json_encode( $c, JSON_UNESCAPED_UNICODE );
		if ( false !== strpos( $j, 'rehacer el diseño' ) ) {
			$redo = $j;
		}
	}
	check( 2 === count( $conf ) && '' !== $redo, 'S9: salen las dos tarjetas (' . count( $conf ) . ')' );
	check( false !== strpos( $redo, $want ) && false === strpos( $redo, Digitalisimo_AI_Site_Look::brand_words( $P::palette( $P::get() ) ) ), 'S9: la del rediseño dice los colores nuevos (' . $want . '), no los de hoy (' . $redo . ')' );

	/* ---------------- S10: «agregar» una página que ya existe con cambios a mano ---------------- */
	$r = $build( $base );
	update_post_meta( $r['pages']['nosotros'], '_elementor_data', '[{"id":"mano","elType":"container","elements":[]}]' );
	$again = array( 'action' => 'add_page', 'page' => 'nosotros' );
	check( '' === $draft( $again ) && $W::substantial( $again ), 'S10: es sustancial y pide tarjeta' );
	$t = (string) ( Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::EDIT ], $again, 'write' )['text'] ?? '' );
	check( false !== strpos( $t, 'ya existe' ) && false !== strpos( $t, 'cambios tuyos hechos a mano' ) && false === strpos( $t, 'agregar una página' ), 'S10: la tarjeta dice que ya existe y qué pasa (' . $t . ')' );
	$clean = $build( $base );
	check( 'edit' === $draft( $again ) && ! $W::substantial( $again ), 'S10: la misma página limpia sigue sin tarjeta' );

	/* ---------------- S5: la guía en la descripción, no en las instrucciones ---------------- */
	$desc = (string) ( wp_get_ability( $W::EDIT ) ? wp_get_ability( $W::EDIT )->get_description() : '' );
	check( '' !== $desc && mb_strlen( $desc ) <= 2000, 'S5: la descripción de site-edit cabe sin cortarse (' . mb_strlen( $desc ) . ')' );
	check( false !== strpos( $desc, 'confirme ANTES' ) && false !== strpos( $desc, 'redesign, rebuild, colors, fonts, modernize, revert, restore_brand y expand' ), 'S5: y dice qué pide confirmar antes' );

	echo "OK: {$checks} comprobaciones de los cambios sustanciales\n";
}
