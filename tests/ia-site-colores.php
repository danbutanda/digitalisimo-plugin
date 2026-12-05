<?php
/**
 * IA Tools · respetar el diseño del sitio que ya existe (queja del dueño del 2026-12-04: «está metiendo los mismos colores
 * a todos los sitios web; debe respetar si ya existe un sitio, sus colores, y sólo modernizarlo sin cambiarlo tanto»;
 * «rascar el sitio web a fondo para detectar lo que tiene: sus colores, fuentes, todo»). Sin WordPress ni la API real:
 *   K1  se lee el diseño real del sitio: colores y letras del kit, variables V4, colores y letras que usan sus páginas,
 *       secciones de la portada en orden, botones; lo de fábrica de Elementor no cuenta; se vuelve a leer si cambia;
 *   K2  «moderniza mi sitio» (site-edit modernize) conserva colores, letras, secciones y su orden, encabezado y pie; la
 *       tarjeta dice qué conserva; sólo afina legibilidad; deshacer deja el kit EXACTO;
 *   K3  «Crear mi sitio» en un sitio con colores propios (rojo #C8102E y verde #006847) los conserva en todo lo que
 *       escribe; lo nuevo hereda colores, letra y botones del sitio; la tarjeta de publicar dice qué conserva;
 *   K4  dos sitios con colores distintos terminan con colores distintos;
 *   K5  cambiar los colores sólo cuando se pide: la tarjeta dice de cuáles a cuáles y sí se cambian;
 *   K6  volver al diseño anterior restaura la paleta exacta del kit de antes;
 *   K7  un sitio nuevo sin logo ni colores recibe una paleta de su giro (nunca la misma para todos);
 *   K8  el kit inicial de DIGITALÍSIMO (Manual de identidad: sus colores y Geist) sin tocar y sin contenido no es la
 *       marca del cliente; lo que el cliente le cambió, sí;
 *   K10 un borrador viejo (paleta fija) se rehace al publicar; K11 sitio ya dañado: su marca es la del kit de antes y
 *       restore_brand la repone; K12 publicar conserva fondo, texto, títulos, enlaces y ancho y la tarjeta lo dice todo;
 *       K13 colores en rgb/rgba/hsl/hex largos; K14 papeles faltantes desde el primario; K15 lo nuestro no es contenido;
 *   K9  un sitio con contenido real que usa esos colores y letras (los de DIGITALÍSIMO o un cliente armado con ellos)
 *       los conserva en «Crear mi sitio», redesign, publicar y modernize; modernize nunca cambia colores ni letras.
 * Uso: php tests/ia-site-colores.php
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
	$GLOBALS['options']['digitalisimo_ai_site_build_ai'] = 0;
	$GLOBALS['model_calls'] = array();
	$GLOBALS['reply']       = '';
	add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['model_calls'][] = $request; return array( 'text' => (string) $GLOBALS['reply'], 'usage' => array( 'input' => 10, 'output' => 10 ) ); }, 10, 2 );
	function wp_safe_remote_head( $url, $args = array() ) { return array( 'headers' => array( 'location' => '' ) ); }
	function wp_remote_retrieve_header( $res, $h ) { return $res['headers'][ $h ] ?? ''; }
	if ( ! function_exists( 'wp_delete_nav_menu' ) ) { function wp_delete_nav_menu( $m ) { return true; } }
	$L  = 'Digitalisimo_AI_Site_Look';
	$D  = 'Digitalisimo_AI_Site_Design';
	$catalog = Digitalisimo_AI_Assistant_Tools::catalog();

	/** Un sitio que ya existe: su kit (colores, letra, botones), su portada con secciones y su encabezado. */
	$site = function ( array $colors, $font, array $sections, $radius = 4 ) {
		$kit = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Kit del sitio' ) );
		$sys = array();
		foreach ( $colors as $id => $c ) {
			$sys[] = array( '_id' => $id, 'title' => ucfirst( $id ), 'color' => $c );
		}
		$set = array(
			'system_colors'        => $sys,
			'custom_colors'        => array( array( '_id' => 'a1b2c3', 'title' => 'Fondo crema', 'color' => '#FFF8E7' ) ),
			'system_typography'    => array( array( '_id' => 'primary', 'title' => 'Primario', 'typography_typography' => 'custom', 'typography_font_family' => $font ), array( '_id' => 'text', 'title' => 'Texto', 'typography_typography' => 'custom', 'typography_font_family' => $font ) ),
			'button_border_radius' => array( 'unit' => 'px', 'top' => (string) $radius, 'right' => (string) $radius, 'bottom' => (string) $radius, 'left' => (string) $radius, 'isLinked' => true ),
			'body_color'           => '#9A9A9A',
			'body_typography_typography'  => 'custom',
			'body_typography_font_size'   => array( 'unit' => 'px', 'size' => 14, 'sizes' => array() ),
			'body_typography_line_height' => array( 'unit' => 'em', 'size' => 1.2, 'sizes' => array() ),
			'button_padding'       => array( 'unit' => 'px', 'top' => '6', 'right' => '12', 'bottom' => '6', 'left' => '12', 'isLinked' => false ),
			// CSS propio con barras (íconos de fuente): debe sobrevivir byte por byte a todo lo que se guarde.
			'custom_css'           => '.x:before{content:"\f101"} .y:after{content:"\201C"}',
			'viewport_md'          => 768,
		);
		update_post_meta( $kit, '_elementor_template_type', 'kit' );
		$GLOBALS['meta'][ $kit ]['_elementor_page_settings'] = $set; // Tal cual en la base (con sus barras).
		$GLOBALS['options']['elementor_active_kit'] = $kit;
		$data = array();
		foreach ( $sections as $i => $title ) {
			$data[] = array( 'id' => 's' . $i, 'elType' => 'container', 'settings' => array( 'background_color' => array_values( $colors )[ $i % 2 ] ), 'elements' => array(
				array( 'id' => 'h' . $i, 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => $title, 'typography_typography' => 'custom', 'typography_font_family' => $font, 'title_color' => array_values( $colors )[0] ) ),
				array( 'id' => 'b' . $i, 'elType' => 'widget', 'widgetType' => 'button', 'settings' => array( 'text' => 'Contáctanos', 'border_radius' => array( 'unit' => 'px', 'top' => (string) $radius ) ) ),
			) );
		}
		$front = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inicio' ) );
		update_post_meta( $front, '_elementor_data', wp_slash( wp_json_encode( $data ) ) ); // Como Elementor: con barras (update_post_meta las quita).
		$GLOBALS['options']['page_on_front'] = $front;
		$GLOBALS['options']['show_on_front'] = 'page';
		$head = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Encabezado' ) );
		update_post_meta( $head, '_elementor_template_type', 'header' );
		update_post_meta( $head, '_elementor_data', '[{"id":"hd","elType":"container","elements":[]}]' );
		return array( 'kit' => $kit, 'settings' => $set, 'front' => $front, 'data' => get_post_meta( $front, '_elementor_data', true ), 'head' => $head );
	};
	/** Otro sitio desde cero: nada de lo anterior. */
	$wipe = function () {
		foreach ( $GLOBALS['posts'] as $id => $p ) {
			if ( in_array( $p->post_type, array( 'page', 'elementor_library', 'attachment' ), true ) ) {
				unset( $GLOBALS['posts'][ $id ], $GLOBALS['meta'][ $id ] );
			}
		}
		foreach ( array( 'digitalisimo_ai_site_build', 'digitalisimo_ai_site_profile', 'digitalisimo_ai_site_design_active', 'digitalisimo_ai_site_look', 'digitalisimo_ai_site_modernize', 'page_on_front', 'elementor_active_kit' ) as $o ) {
			unset( $GLOBALS['options'][ $o ] );
		}
		$GLOBALS['options']['show_on_front'] = 'posts';
		$GLOBALS['theme_mods'] = array();
	};
	$profile = array( 'name' => 'Ferretería La Patria', 'giro' => 'industria', 'tone' => 'cercano', 'city' => 'Torreón', 'country' => 'MX', 'phone' => '8711234567', 'about' => 'Ferretería de barrio.', 'offers' => array( 'Herramienta', 'Pintura' ), 'images' => array(), 'colors' => array(), 'fonts' => array(), 'nivel' => 'esencial' );
	$build = function ( array $p ) {
		Digitalisimo_AI_Site_Profile::save( $p );
		$s = Digitalisimo_AI_Site_Builder::run_all( false );
		check( ! is_wp_error( $s ) && ! empty( $s['done'] ), 'el sitio se construye (' . ( is_wp_error( $s ) ? $s->get_error_message() : '' ) . ')' );
		return Digitalisimo_AI_Site_Builder::get();
	};
	$red_green = array( 'primary' => '#C8102E', 'secondary' => '#006847', 'text' => '#222222', 'accent' => '#C8102E' );
	$secciones = array( 'Bienvenidos a La Patria', 'Nuestros productos', 'Visítanos' );

	/* ---------------- K1: se lee el diseño real del sitio ---------------- */
	$s    = $site( $red_green, 'Montserrat', $secciones );
	$look = $L::read();
	check( array( 'primary' => '#C8102E', 'secondary' => '#006847', 'text' => '#222222', 'accent' => '#C8102E' ) == $L::brand_colors( $look ), 'K1: los colores del kit son los de la marca (' . wp_json_encode( $L::brand_colors( $look ) ) . ')' );
	check( array( 'headings' => 'Montserrat', 'body' => 'Montserrat' ) === $L::fonts( $look ), 'K1: la letra del sitio (' . wp_json_encode( $L::fonts( $look ) ) . ')' );
	check( $secciones === $look['sections'] && array( $s['head'] ) === $look['header'] && 4 === $look['button_radius'], 'K1: las secciones de la portada en orden, el encabezado y las esquinas de los botones (' . wp_json_encode( array( $look['sections'], $look['header'], $look['button_radius'] ) ) . ')' );
	check( in_array( '#C8102E', $look['used_colors'], true ) && in_array( '#006847', $look['used_colors'], true ), 'K1: los colores que usan sus páginas' );
	$set = $s['settings'];
	$set['system_colors'][0]['color'] = '#B00020';
	update_post_meta( $s['kit'], '_elementor_page_settings', $set );
	check( '#B00020' === $L::brand_colors()['primary'], 'K1: si el sitio cambia, se vuelve a leer (nada viejo guardado)' );
	update_post_meta( $s['kit'], '_elementor_page_settings', $s['settings'] );
	// Lo de fábrica del constructor no es de la marca; las variables V4 y los colores de las páginas sí.
	$wipe();
	$k = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Default Kit' ) );
	update_post_meta( $k, '_elementor_page_settings', array( 'system_colors' => array( array( '_id' => 'primary', 'color' => '#6EC1E4' ), array( '_id' => 'secondary', 'color' => '#54595F' ), array( '_id' => 'text', 'color' => '#7A7A7A' ), array( '_id' => 'accent', 'color' => '#61CE70' ) ), 'system_typography' => array( array( '_id' => 'primary', 'typography_font_family' => 'Roboto' ), array( '_id' => 'text', 'typography_font_family' => 'Roboto' ) ) ) );
	$GLOBALS['options']['elementor_active_kit'] = $k;
	check( array() === $L::brand_colors() && array() === $L::fonts(), 'K1: el kit de fábrica de Elementor no cuenta como colores ni letra de la marca' );
	update_post_meta( $k, '_elementor_global_variables', wp_json_encode( array( 'data' => array( 'e-gv-1' => array( 'type' => 'global-color-variable', 'label' => 'marca', 'value' => '#7B2D8E' ), 'e-gv-2' => array( 'type' => 'global-font-variable', 'label' => 'titulos', 'value' => 'Lora' ) ) ) ) );
	check( '#7B2D8E' === ( $L::brand_colors()['primary'] ?? '' ) && 'Lora' === ( $L::fonts()['headings'] ?? '' ), 'K1: las variables globales V4 cuentan (' . wp_json_encode( $L::brand_colors() ) . ')' );

	/* ---------------- K2: «moderniza mi sitio» ---------------- */
	$wipe();
	$s    = $site( $red_green, 'Montserrat', $secciones );
	$card = Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::EDIT ], array( 'action' => 'modernize' ), 'write' );
	check( false !== strpos( $card['text'], 'Mantengo tus colores (rojo y verde oscuro), tu letra (Montserrat) y tus secciones' ) && false !== strpos( $card['text'], 'solo mejoro' ), 'K2: la tarjeta dice en llano qué conserva (' . $card['text'] . ')' );
	check( '' === Digitalisimo_AI_Assistant_Tools::draft_mode( $catalog[ $W::EDIT ], array( 'action' => 'modernize' ), array() ), 'K2: modernizar siempre pide confirmar (tarjeta)' );
	$out = $W::ability_edit( array( 'action' => 'modernize' ) );
	$now = get_post_meta( $s['kit'], '_elementor_page_settings', true );
	check( ! is_wp_error( $out ) && ! empty( $out['changed'] ), 'K2: modernizar cambia algo (' . ( is_wp_error( $out ) ? $out->get_error_message() : wp_json_encode( $out['changed'] ?? array() ) ) . ')' );
	check( $s['settings']['system_colors'] === $now['system_colors'] && $s['settings']['custom_colors'] === $now['custom_colors'] && $s['settings']['system_typography'] === $now['system_typography'] && $s['settings']['button_border_radius'] === $now['button_border_radius'], 'K2: conserva los colores de marca, los propios, la letra y las esquinas de los botones' );
	check( $s['data'] === get_post_meta( $s['front'], '_elementor_data', true ) && '[{"id":"hd","elType":"container","elements":[]}]' === get_post_meta( $s['head'], '_elementor_data', true ) && $s['kit'] === $GLOBALS['options']['elementor_active_kit'], 'K2: conserva las secciones de la portada, su orden y su encabezado (no rehace nada)' );
	check( 17 === $now['body_typography_font_size']['size'] && '#9A9A9A' === $now['body_color'], 'K2: afina la letra chica y nunca cambia un color (ni el del texto)' );
	$card = Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::EDIT ], array( 'action' => 'revert' ), 'write' );
	check( false !== strpos( $card['text'], 'exactamente' ), 'K2: deshacer lo dice (' . $card['text'] . ')' );
	$back = $W::ability_edit( array( 'action' => 'revert' ) );
	$after = get_post_meta( $s['kit'], '_elementor_page_settings', true );
	check( ! is_wp_error( $back ) && $s['settings'] === $after, 'K2: deshacer deja el kit EXACTO como estaba' );
	check( '.x:before{content:"\f101"} .y:after{content:"\201C"}' === $after['custom_css'], 'K2: el CSS propio con barras queda idéntico byte por byte (' . $after['custom_css'] . ')' );
	// Después de modernizar, la persona cambia su kit a mano: deshacer sólo repone lo que tocó la modernización.
	$W::ability_edit( array( 'action' => 'modernize' ) );
	$later = get_post_meta( $s['kit'], '_elementor_page_settings', true );
	$later['system_colors'][0]['color'] = '#7B2D8E';
	$later['custom_colors'][]           = array( '_id' => 'nuevo1', 'title' => 'Dorado', 'color' => '#D4AF37' );
	$later['button_padding']            = array( 'unit' => 'px', 'top' => '20', 'right' => '40', 'bottom' => '20', 'left' => '40', 'isLinked' => false );
	$GLOBALS['meta'][ $s['kit'] ]['_elementor_page_settings'] = $later;
	$card = Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::EDIT ], array( 'action' => 'revert' ), 'write' );
	check( false !== strpos( $card['text'], 'Lo que cambiaste tú después se queda' ), 'K2: con cambios posteriores, la tarjeta de deshacer lo dice (' . $card['text'] . ')' );
	$back = $W::ability_edit( array( 'action' => 'revert' ) );
	$now  = get_post_meta( $s['kit'], '_elementor_page_settings', true );
	check( ! is_wp_error( $back ) && '#7B2D8E' === $now['system_colors'][0]['color'] && 2 === count( $now['custom_colors'] ) && '20' === $now['button_padding']['top'], 'K2: deshacer no pisa lo que la persona cambió después' );
	check( 14 === $now['body_typography_font_size']['size'] && 1.2 === $now['body_typography_line_height']['size'], 'K2: y sí repone lo que la modernización había cambiado y nadie tocó' );
	$GLOBALS['meta'][ $s['kit'] ]['_elementor_page_settings'] = $s['settings'];
	// Los globales del Theme Style (__globals__) nunca se borran, y un tamaño en rem no es «letra chica».
	$glob = $s['settings'];
	$glob['__globals__'] = array( 'body_color' => 'globals/colors?id=text', 'button_background_color' => 'globals/colors?id=primary', 'h1_color' => 'globals/colors?id=secondary', 'link_normal_color' => 'globals/colors?id=accent', 'h2_typography_typography' => 'globals/typography?id=primary' );
	$GLOBALS['meta'][ $s['kit'] ]['_elementor_page_settings'] = $glob;
	$out = $W::ability_edit( array( 'action' => 'modernize' ) );
	$now = get_post_meta( $s['kit'], '_elementor_page_settings', true );
	check( ! is_wp_error( $out ) && $glob['__globals__'] === $now['__globals__'] && ! empty( $out['changed'] ), 'K2: modernizar conserva todos los __globals__ del kit (' . wp_json_encode( $now['__globals__'] ?? null ) . ')' );
	$W::ability_edit( array( 'action' => 'revert' ) );
	$rem = $s['settings'];
	$rem['body_typography_font_size'] = array( 'unit' => 'rem', 'size' => 0.9, 'sizes' => array() );
	unset( $rem['body_typography_line_height'], $rem['button_padding'] );
	$GLOBALS['meta'][ $s['kit'] ]['_elementor_page_settings'] = $rem;
	check( array() === $L::modern_patch( $rem ), 'K2: un tamaño en rem o lo que no está definido no se toca' );
	$GLOBALS['meta'][ $s['kit'] ]['_elementor_page_settings'] = $s['settings'];
	delete_option( 'digitalisimo_ai_site_modernize' );

	/* ---------------- K3: «Crear mi sitio» en un sitio con colores propios ---------------- */
	$r   = $build( $profile );
	$ks  = get_post_meta( $r['kit'], '_elementor_page_settings', true );
	$sys = array_column( $ks['system_colors'], 'color', '_id' );
	check( '#C8102E' === $sys['primary'] && '#006847' === $sys['secondary'], 'K3: el kit que escribe conserva rojo y verde (' . wp_json_encode( $sys ) . ')' );
	$hex = array();
	preg_match_all( '/#[0-9A-F]{6}/i', wp_json_encode( array( $ks['system_colors'], $ks['custom_colors'] ) ), $m );
	foreach ( array_unique( array_map( 'strtoupper', $m[0] ) ) as $c ) {
		if ( ! in_array( $c, array( '#C8102E', '#006847', '#222222', '#FFFFFF', '#FFF8E7', '#14181F', '#1F2933', '#E3E5E8', '#FAF7F2', '#F3F6FA', '#F5F5F3' ), true ) ) {
			$hex[] = $c;
		}
	}
	check( ! $hex, 'K3: ningún color de marca ajeno en lo que escribe (' . implode( ',', $hex ) . ')' );
	check( 'Montserrat' === $ks['system_typography'][0]['typography_font_family'] && 'Montserrat' === $ks['body_typography_font_family'], 'K3: conserva su letra' );
	check( 4 === (int) $ks['button_border_radius']['top'], 'K3: lo nuevo hereda las esquinas de sus botones' );
	$st = $D::style( Digitalisimo_AI_Site_Profile::get() );
	check( '#C8102E' === $st['palette']['primary'] && 'Montserrat' === $st['fonts']['headings'] && 4 === $st['button_radius'], 'K3: una sección o página nueva se arma con el perfil del sitio' );
	$card = Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::PUBLISH ], array(), 'write' );
	check( false !== strpos( $card['text'], 'Tus colores quedan rojo y verde oscuro' ) && false !== strpos( $card['text'], 'Montserrat' ) && false === strpos( $card['text'], 'sus colores y letras' ), 'K3: la tarjeta de publicar dice qué conserva (' . $card['text'] . ')' );

	/* ---------------- K6: volver al diseño anterior restaura la paleta exacta ---------------- */
	$pub = Digitalisimo_AI_Site_Builder::publish();
	check( ! is_wp_error( $pub ) && Digitalisimo_AI_Site_Builder::get()['kit'] === $GLOBALS['options']['elementor_active_kit'], 'K6: publicado, el kit nuevo queda activo' );
	$back = $W::ability_edit( array( 'action' => 'revert' ) );
	$prev = get_post_meta( $s['kit'], '_elementor_page_settings', true );
	check( ! is_wp_error( $back ) && $s['kit'] === $GLOBALS['options']['elementor_active_kit'] && $s['settings'] === $prev, 'K6: volver al diseño anterior deja el kit de antes exacto (paleta y CSS con barras)' );
	// La persona cambia a mano su kit de antes, vuelve al diseño nuevo y otra vez al anterior: sus cambios se quedan.
	$mine = $prev;
	$mine['system_colors'][0]['color'] = '#7B2D8E';
	$mine['custom_colors'][]           = array( '_id' => 'nuevo1', 'title' => 'Dorado', 'color' => '#D4AF37' );
	$GLOBALS['meta'][ $s['kit'] ]['_elementor_page_settings'] = $mine;
	Digitalisimo_AI_Site_Builder::publish( array(), true );
	$back = $W::ability_edit( array( 'action' => 'revert' ) );
	check( ! is_wp_error( $back ) && $mine === get_post_meta( $s['kit'], '_elementor_page_settings', true ) && false !== strpos( (string) ( $back['note'] ?? '' ), 'se queda con esos cambios' ), 'K6: volver otra vez no pisa lo que la persona cambió en su kit de antes, y lo avisa (' . ( $back['note'] ?? '' ) . ')' );
	$GLOBALS['meta'][ $s['kit'] ]['_elementor_page_settings'] = $s['settings'];
	Digitalisimo_AI_Site_Builder::publish( array(), true );

	/* ---------------- K5: cambiar colores sólo cuando se pide ---------------- */
	$card = Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::EDIT ], array( 'action' => 'colors', 'colors' => array( 'primary' => '#1E40AF', 'secondary' => '#F97316' ) ), 'write' );
	check( 0 === strpos( $card['text'], 'Voy a cambiar los colores de tu marca de rojo (#C8102E) y verde oscuro (#006847) a azul (#1E40AF), naranja (#F97316) y rojo (#C8102E)' ), 'K5: la tarjeta dice de qué colores a cuáles (' . $card['text'] . ')' );
	$W::ability_edit( array( 'action' => 'colors', 'colors' => array( 'primary' => '#1E40AF', 'secondary' => '#F97316' ) ) );
	$sys = array_column( get_post_meta( Digitalisimo_AI_Site_Builder::get()['kit'], '_elementor_page_settings', true )['system_colors'], 'color', '_id' );
	check( '#1E40AF' === $sys['primary'] && '#F97316' === $sys['secondary'], 'K5: pedido explícito, sí se cambian (' . wp_json_encode( $sys ) . ')' );

	// También con las herramientas del constructor: cambiar los colores globales del kit activo se dice de cuáles a cuáles.
	$kit  = (int) $GLOBALS['options']['elementor_active_kit'];
	$card = Digitalisimo_AI_Assistant_Card::build( array( 'name' => 'elementor/update-page-settings', 'label' => 'Ajustes de página' ), array( 'post_id' => $kit, 'settings' => array( 'system_colors' => array( array( '_id' => 'primary', 'color' => '#16A34A' ) ) ) ), 'write' );
	check( false !== strpos( (string) ( $card['text'] ?? '' ), 'los colores de tu marca de azul (#1E40AF)' ) && false !== strpos( $card['text'], 'a verde (#16A34A)' ) && false !== strpos( $card['text'], 'todo tu sitio' ), 'K5: el kit por el constructor también lo dice (' . ( $card['text'] ?? '' ) . ')' );

	/* ---------------- K4: dos sitios con colores distintos ---------------- */
	$wipe();
	$site( array( 'primary' => '#1D4ED8', 'secondary' => '#F59E0B', 'text' => '#111827', 'accent' => '#F59E0B' ), 'Lato', $secciones );
	$r2   = $build( $profile );
	$sys2 = array_column( get_post_meta( $r2['kit'], '_elementor_page_settings', true )['system_colors'], 'color', '_id' );
	check( '#1D4ED8' === $sys2['primary'] && '#F59E0B' === $sys2['secondary'], 'K4: el otro sitio conserva SUS colores (' . wp_json_encode( $sys2 ) . ')' );
	check( '#C8102E' !== $sys2['primary'], 'K4: dos sitios con colores distintos terminan distintos' );

	/* ---------------- K8: el kit inicial de DIGITALÍSIMO no es la marca; lo que el cliente cambió sí ---------------- */
	$wipe();
	$starter = array( 'primary' => '#1592DA', 'secondary' => '#0B2A45', 'text' => '#4E5863', 'accent' => '#00A86B' );
	$s8 = $site( $starter, 'Geist', array() );
	check( array() === $L::brand_colors() && array() === $L::fonts(), 'K8: el kit inicial de DIGITALÍSIMO sin cambios cuenta como «sin diseño propio» (' . wp_json_encode( array( $L::brand_colors(), $L::fonts() ) ) . ')' );
	$giro_pal = Digitalisimo_AI_Site_Profile::palette( Digitalisimo_AI_Site_Profile::sanitize( array_merge( Digitalisimo_AI_Site_Profile::defaults(), $profile ) ) );
	check( ! array_intersect( array_values( $giro_pal ), array_values( $starter ) ), 'K8: la paleta sale del giro, nada del kit inicial (' . wp_json_encode( $giro_pal ) . ')' );
	// El cliente cambió un color y la letra del kit inicial: eso se conserva; lo demás del kit inicial, no.
	$mod = $s8['settings'];
	$mod['system_colors'][0]['color']                    = '#C8102E';
	$mod['system_typography'][0]['typography_font_family'] = 'Montserrat';
	update_post_meta( $s8['kit'], '_elementor_page_settings', $mod );
	$b8 = $L::brand_colors();
	check( array( 'primary' => '#C8102E' ) === $L::own_brand() && '#C8102E' === $b8['primary'] && ! array_intersect( array_values( $b8 ), array_values( $starter ) ) && 'Montserrat' === ( $L::fonts()['headings'] ?? '' ), 'K8: lo que el cliente modificó del kit inicial sí cuenta (' . wp_json_encode( array( $L::brand_colors(), $L::fonts() ) ) . ')' );
	$r8  = $build( $profile );
	$ks8 = get_post_meta( $r8['kit'], '_elementor_page_settings', true );
	$sys8 = array_column( $ks8['system_colors'], 'color', '_id' );
	check( '#C8102E' === $sys8['primary'] && ! array_intersect( array_values( $sys8 ), array( '#1592DA', '#0B2A45', '#4E5863', '#00A86B' ) ) && 'Montserrat' === $ks8['system_typography'][0]['typography_font_family'], 'K8: el kit que escribe conserva lo modificado y nada más del kit inicial (' . wp_json_encode( $sys8 ) . ')' );

	/* ---------------- K9: un sitio REAL con los colores y la letra del manual de DIGITALÍSIMO los conserva ---------------- */
	// Los sitios de DIGITALÍSIMO (o un cliente armado con esos valores) los usan como su marca real: con contenido propio
	// cuentan, en redesign, al publicar y al modernizar (ante la duda, se conserva lo que el sitio tiene).
	$wipe();
	$manual = array( 'primary' => '#1592DA', 'secondary' => '#0B2A45', 'text' => '#4E5863', 'accent' => '#00A86B' );
	$s9     = $site( $manual, 'Geist', array( 'Tu sitio listo en enero', 'Planes', 'Agendar asesoría' ) );
	check( $manual == $L::brand_colors() && array( 'headings' => 'Geist', 'body' => 'Geist' ) === $L::fonts(), 'K9: con contenido real, los colores y la letra del manual son la marca del sitio (' . wp_json_encode( array( $L::brand_colors(), $L::fonts() ) ) . ')' );
	$kitsys = function ( $id ) {
		$k = get_post_meta( (int) $id, '_elementor_page_settings', true );
		return array( array_column( $k['system_colors'], 'color', '_id' ), $k['system_typography'][0]['typography_font_family'] ?? '' );
	};
	$r9 = $build( $profile );
	list( $c9, $f9 ) = $kitsys( $r9['kit'] );
	check( array_intersect_key( $c9, $manual ) == $manual && 'Geist' === $f9, 'K9: «Crear mi sitio» los conserva (' . wp_json_encode( $c9 ) . ' ' . $f9 . ')' );
	$red = $W::ability_edit( array( 'action' => 'redesign' ) );
	list( $c9, $f9 ) = $kitsys( Digitalisimo_AI_Site_Builder::get()['kit'] );
	check( ! is_wp_error( $red ) && array_intersect_key( $c9, $manual ) == $manual && 'Geist' === $f9, 'K9: «otro diseño» (redesign) los conserva (' . wp_json_encode( $c9 ) . ' ' . $f9 . ')' );
	$pub = Digitalisimo_AI_Site_Builder::publish();
	list( $c9, $f9 ) = $kitsys( $GLOBALS['options']['elementor_active_kit'] );
	check( ! is_wp_error( $pub ) && Digitalisimo_AI_Site_Builder::get()['kit'] === $GLOBALS['options']['elementor_active_kit'] && array_intersect_key( $c9, $manual ) == $manual && 'Geist' === $f9, 'K9: al publicar, el kit activo los conserva' );
	// modernize nunca cambia colores ni letras: todo control de color o de letra del kit queda igual.
	$styles = function ( $id ) {
		$out = array();
		foreach ( (array) get_post_meta( (int) $id, '_elementor_page_settings', true ) as $k => $v ) {
			if ( preg_match( '/color|_colors$|system_typography|custom_typography|font_family|font_weight|font_style|__globals__/', (string) $k ) ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	};
	$active = (int) $GLOBALS['options']['elementor_active_kit'];
	$before = $styles( $active );
	$out    = $W::ability_edit( array( 'action' => 'modernize' ) );
	check( ! is_wp_error( $out ) && $before === $styles( $active ), 'K9: modernize no cambia ningún color ni letra del kit (' . wp_json_encode( is_wp_error( $out ) ? $out->get_error_message() : ( $out['changed'] ?? array() ) ) . ')' );
	$W::ability_edit( array( 'action' => 'revert' ) );
	// Sin publicar Crear mi sitio: modernize directo sobre el kit del manual tampoco toca colores ni letras.
	$wipe();
	$s9b    = $site( $manual, 'Geist', array( 'Inicio', 'Servicios' ) );
	$before = $styles( $s9b['kit'] );
	$out    = $W::ability_edit( array( 'action' => 'modernize' ) );
	check( ! is_wp_error( $out ) && ! empty( $out['changed'] ) && $before === $styles( $s9b['kit'] ), 'K9: modernize sobre el kit del manual: cambia espacios o tamaños, nunca colores ni letras (' . wp_json_encode( is_wp_error( $out ) ? $out->get_error_message() : $out ) . ')' );

	/* ---------------- K10: borrador de «Crear mi sitio» hecho ANTES con la paleta vieja ---------------- */
	$wipe();
	$s10  = $site( $red_green, 'Montserrat', $secciones );
	$r10  = $build( $profile );
	$old  = array( 'primary' => '#1E6FD9', 'secondary' => '#0F2D52', 'accent' => '#F2A20C', 'text' => '#1F2933' );
	$ks10 = get_post_meta( $r10['kit'], '_elementor_page_settings', true );
	foreach ( $ks10['system_colors'] as $i => $row ) {
		$ks10['system_colors'][ $i ]['color'] = $old[ $row['_id'] ];
	}
	$GLOBALS['meta'][ $r10['kit'] ]['_elementor_page_settings'] = $ks10;
	unset( $GLOBALS['meta'][ $r10['kit'] ]['_digitalisimo_palette_version'] ); // Hecho por la versión anterior: sin marca.
	// Y su borrador lleva escritos los colores de la paleta vieja (el degradado de Inicio).
	$docs10 = array_merge( array_values( $r10['pages'] ), array( (int) $r10['header'], (int) $r10['footer'] ) );
	$L::repaint( $docs10, $red_green, $old, $P::get() );
	foreach ( $docs10 as $id ) {
		Digitalisimo_AI_Site_Builder::stamp( $id );
	}
	$front10 = (int) $r10['pages']['inicio'];
	check( false !== stripos( (string) get_post_meta( $front10, '_elementor_data', true ), '#1E6FD9' ), 'K10: (preparación) el degradado del borrador está en el azul viejo' );
	$card = Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::PUBLISH ], array(), 'write' );
	Digitalisimo_AI_Site_Builder::publish();
	$sys10 = array_column( get_post_meta( (int) $GLOBALS['options']['elementor_active_kit'], '_elementor_page_settings', true )['system_colors'], 'color', '_id' );
	check( '#C8102E' === $sys10['primary'] && '#006847' === $sys10['secondary'] && false !== strpos( $card['text'], 'Tus colores quedan rojo y verde oscuro' ), 'K10: al publicar un borrador viejo, el kit se rehace con la regla de hoy y queda lo que dijo la tarjeta (' . wp_json_encode( $sys10 ) . ')' );
	$d10 = strtoupper( (string) get_post_meta( $front10, '_elementor_data', true ) );
	check( false === strpos( $d10, '#1E6FD9' ) && false === strpos( $d10, '#0F2D52' ) && false !== strpos( $d10, '#C8102E' ) && Digitalisimo_AI_Site_Builder::rebuildable( $front10 ), 'K10: y lo que el borrador lleva escrito (el degradado de Inicio) se repinta con esos colores' );

	/* ---------------- K11: sitio YA dañado por la versión anterior ---------------- */
	// La versión anterior publicó el kit nuevo con la paleta fija; el kit de antes (rojo y verde) sigue guardado.
	$active = (int) $GLOBALS['options']['elementor_active_kit'];
	$bad    = get_post_meta( $active, '_elementor_page_settings', true );
	foreach ( $bad['system_colors'] as $i => $row ) {
		$bad['system_colors'][ $i ]['color'] = $old[ $row['_id'] ];
	}
	$GLOBALS['meta'][ $active ]['_elementor_page_settings'] = $bad;
	unset( $GLOBALS['meta'][ $active ]['_digitalisimo_palette_version'] ); // Lo publicó la versión anterior: sin marca.
	// Y sus páginas llevan escritos los colores de la paleta vieja (como las dejó la versión anterior).
	$r11  = Digitalisimo_AI_Site_Builder::get();
	$docs = array_merge( array_values( $r11['pages'] ), array( (int) $r11['header'], (int) $r11['footer'] ) );
	$L::repaint( $docs, $red_green, $old, $P::get() );
	foreach ( $docs as $id ) {
		Digitalisimo_AI_Site_Builder::stamp( $id );
	}
	$hex11 = function () use ( $docs ) {
		$all = '';
		foreach ( $docs as $id ) {
			$all .= (string) get_post_meta( $id, '_elementor_data', true );
		}
		return strtoupper( $all );
	};
	$data_before = array_map( function ( $id ) { return get_post_meta( $id, '_elementor_data', true ); }, $docs );
	check( false === strpos( $hex11(), '#C8102E' ) && false !== strpos( $hex11(), '#1E6FD9' ), 'K11: (preparación) las páginas dañadas llevan la paleta vieja' );
	$data11 = $L::as_data( $L::read( true ) );
	check( $old == $L::brand_colors() && $old == $data11['colores'] && 'rojo y verde oscuro' === $data11['colores_de_antes'], 'K11: mientras no acepte, la paleta efectiva es la que el sitio muestra; los colores de antes sólo se ofrecen (' . wp_json_encode( $L::brand_colors() ) . ')' );
	// G1: un cambio pequeño sin aceptar no mezcla los colores de antes en las páginas.
	foreach ( array( array( 'action' => 'text', 'page' => 'inicio', 'field' => 'titulo', 'value' => 'Bienvenidos a la ferretería de siempre' ), array( 'action' => 'contact', 'profile' => array( 'phone' => '8719998877' ) ), array( 'action' => 'fonts', 'fonts' => array( 'headings' => 'Lora', 'body' => 'Lato' ) ) ) as $in ) {
		$o = $W::ability_edit( $in );
		check( ! is_wp_error( $o ) && false === strpos( $hex11(), '#C8102E' ) && false === strpos( $hex11(), '#006847' ), 'K11: tras «' . $in['action'] . '» las páginas no mezclan los colores de antes con los del kit' );
	}
	$W::ability_edit( array( 'action' => 'fonts', 'fonts' => array( 'headings' => 'Montserrat', 'body' => 'Montserrat' ) ) );
	$data_before = array_map( function ( $id ) { return get_post_meta( $id, '_elementor_data', true ); }, $docs );
	$bad         = get_post_meta( $active, '_elementor_page_settings', true );
	check( false === strpos( $L::keeps(), 'azul' ), 'K11: nunca dice «mantengo tus colores» de la paleta vieja (' . $L::keeps() . ')' );
	$card = Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::EDIT ], array( 'action' => 'modernize' ), 'write' );
	check( false !== strpos( $card['text'], 'no encontré nada que afinar: tu sitio ya se lee bien. Ojo: tus colores de hoy' ) && false === strpos( $card['text'], '..' ), 'K11: la tarjeta de modernizar sin nada que afinar se lee bien (' . $card['text'] . ')' );
	check( false !== strpos( $W::context( '' ), 'restore_brand' ), 'K11: el Asistente sabe que debe ofrecer volver a los colores de antes' );
	$card = Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::EDIT ], array( 'action' => 'restore_brand' ), 'write' );
	check( 0 === strpos( $card['text'], 'Voy a volver a los colores que tenía tu sitio: de azul (#1E6FD9)' ) && false !== strpos( $card['text'], 'a rojo (#C8102E) y verde oscuro (#006847)' ), 'K11: la tarjeta lo dice en llano (' . $card['text'] . ')' );
	// Una página editada a mano con colores de la persona: sus neutros nunca se repintan.
	$mine11 = (int) $r11['pages'][ array_keys( $r11['pages'] )[1] ];
	$tree   = json_decode( (string) get_post_meta( $mine11, '_elementor_data', true ), true );
	$tree[] = array( 'id' => 'mano01', 'elType' => 'container', 'settings' => array( 'background_color' => '#1F2933', 'border_color' => '#14181F', 'box_shadow_color' => '#FFFFFF' ), 'elements' => array() );
	update_post_meta( $mine11, '_elementor_data', wp_slash( wp_json_encode( $tree ) ) );
	$data_before = array_map( function ( $id ) { return get_post_meta( $id, '_elementor_data', true ); }, $docs );
	$back  = $W::ability_edit( array( 'action' => 'restore_brand' ) );
	$t11   = json_decode( (string) get_post_meta( $mine11, '_elementor_data', true ), true );
	$m11   = end( $t11 );
	check( '#1F2933' === $m11['settings']['background_color'] && '#14181F' === $m11['settings']['border_color'] && '#FFFFFF' === $m11['settings']['box_shadow_color'], 'K11: los neutros que puso la persona en una página editada a mano no se repintan (' . wp_json_encode( $m11['settings'] ) . ')' );
	$sys11 = array_column( get_post_meta( $active, '_elementor_page_settings', true )['system_colors'], 'color', '_id' );
	check( ! is_wp_error( $back ) && '#C8102E' === $sys11['primary'] && '#006847' === $sys11['secondary'] && '' === $L::as_data( $L::read( true ) )['colores_de_antes'], 'K11: restore_brand repone sus colores (' . wp_json_encode( $sys11 ) . ')' );
	check( false === strpos( $hex11(), '#0F2D52' ) && false === strpos( $hex11(), '#1E6FD9' ) && false !== strpos( $hex11(), '#C8102E' ), 'K11: al reponer, lo que las páginas llevan escrito queda con los colores repuestos (kit y páginas coherentes)' );
	// Su propio deshacer: la paleta exacta de antes de reponer, sin «volver al diseño anterior» completo.
	$card = Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::EDIT ], array( 'action' => 'revert' ), 'write' );
	check( false !== strpos( $card['text'], 'exactamente como estaban antes de reponerlos' ), 'K11: deshacer la reposición lo dice en llano (' . $card['text'] . ')' );
	$undo = $W::ability_edit( array( 'action' => 'revert' ) );
	check( $data_before === array_map( function ( $id ) { return get_post_meta( $id, '_elementor_data', true ); }, $docs ) && 'rojo y verde oscuro' === $L::as_data( $L::read( true ) )['colores_de_antes'], 'K11: deshacer devuelve las páginas a lo que tenían y la oferta vuelve a aparecer' );
	// Reponer, la persona edita Inicio, deshacer: Inicio se queda como la dejó y el aviso lo dice (no «exactamente»).
	$W::ability_edit( array( 'action' => 'restore_brand' ) );
	$front11 = (int) $r11['pages']['inicio'];
	$t       = json_decode( (string) get_post_meta( $front11, '_elementor_data', true ), true );
	$t[]     = array( 'id' => 'nuevo9', 'elType' => 'container', 'settings' => array(), 'elements' => array() );
	update_post_meta( $front11, '_elementor_data', wp_slash( wp_json_encode( $t ) ) );
	$mine = (string) get_post_meta( $front11, '_elementor_data', true );
	$u2   = $W::ability_edit( array( 'action' => 'revert' ) );
	$n2   = is_wp_error( $u2 ) ? '' : (string) $u2['note'];
	check( $mine === (string) get_post_meta( $front11, '_elementor_data', true ) && false === strpos( $n2, 'exactamente' ) && false !== strpos( $n2, '«' . get_the_title( $front11 ) . '»' ), 'K11: si editó una página después de reponer, deshacer no la toca y lo dice (' . $n2 . ')' );
	$GLOBALS['meta'][ $front11 ]['_elementor_data'] = $data_before[ array_search( $front11, $docs, true ) ];
	check( ! is_wp_error( $undo ) && $bad === get_post_meta( $active, '_elementor_page_settings', true ) && $active === (int) $GLOBALS['options']['elementor_active_kit'] && ! empty( Digitalisimo_AI_Site_Builder::get()['design_active'] ) && array() === $P::get()['colors'], 'K11: deshacer repone la paleta exacta de antes y nada más (el diseño nuevo sigue activo)' );
	// G2: «volver al diseño anterior» y luego al nuevo no recalcula los colores de un diseño ya publicado (aunque su kit
	// sea de la versión anterior: sin marca).
	unset( $GLOBALS['meta'][ $active ]['_digitalisimo_palette_version'] );
	$W::ability_edit( array( 'action' => 'revert' ) );
	Digitalisimo_AI_Site_Builder::publish( array(), true );
	check( $bad == get_post_meta( $active, '_elementor_page_settings', true ) && $active === (int) $GLOBALS['options']['elementor_active_kit'], 'K11: volver al diseño nuevo pone el mismo kit, sin recalcular sus colores' );
	// G3: un borrador DESDE CERO de la versión anterior se publica con la paleta de su vista previa.
	$wipe();
	$k3 = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Default Kit' ) );
	$GLOBALS['options']['elementor_active_kit'] = $k3;
	$r3  = $build( $profile );
	$ks3 = get_post_meta( $r3['kit'], '_elementor_page_settings', true );
	foreach ( $ks3['system_colors'] as $i => $row ) {
		$ks3['system_colors'][ $i ]['color'] = $old[ $row['_id'] ];
	}
	$GLOBALS['meta'][ $r3['kit'] ]['_elementor_page_settings'] = $ks3;
	unset( $GLOBALS['meta'][ $r3['kit'] ]['_digitalisimo_palette_version'] );
	$GLOBALS['options']['digitalisimo_ai_site_build']['keep_style'] = false;
	Digitalisimo_AI_Site_Builder::publish();
	check( $ks3['system_colors'] == get_post_meta( (int) $GLOBALS['options']['elementor_active_kit'], '_elementor_page_settings', true )['system_colors'], 'K11: un sitio desde cero se publica con la paleta que vio en su vista previa' );
	$d3 = $L::as_data( $L::read( true ) );
	check( $old == $d3['colores'] && '' === $d3['colores_de_antes'], 'K11: sin marca previa, site-profile dice los colores que el sitio muestra de verdad (' . wp_json_encode( $d3['colores'] ) . ')' );
	// B1: si el kit de antes era nuestro kit inicial sin contenido del cliente, no hay «colores de antes» que ofrecer.
	$wipe();
	$s17 = $site( array( 'primary' => '#1592DA', 'secondary' => '#0B2A45', 'text' => '#4E5863', 'accent' => '#00A86B' ), 'Geist', array() );
	$build( $profile );
	Digitalisimo_AI_Site_Builder::publish();
	$act17 = (int) $GLOBALS['options']['elementor_active_kit'];
	$bad17 = get_post_meta( $act17, '_elementor_page_settings', true );
	foreach ( $bad17['system_colors'] as $i => $row ) {
		$bad17['system_colors'][ $i ]['color'] = $old[ $row['_id'] ];
	}
	$GLOBALS['meta'][ $act17 ]['_elementor_page_settings'] = $bad17;
	unset( $GLOBALS['meta'][ $act17 ]['_digitalisimo_palette_version'] );
	check( '' === $L::as_data( $L::read( true ) )['colores_de_antes'] && false === strpos( $W::context( '' ), 'restore_brand' ), 'K11: un kit de antes con sólo nuestro kit inicial no ofrece «volver a tus colores» (los de DIGITALÍSIMO)' );
	$o17 = $W::ability_edit( array( 'action' => 'restore_brand' ) );
	check( is_wp_error( $o17 ) && false !== strpos( $o17->get_error_message(), 'no hay nada que reponer' ) && array() === $P::get()['colors'], 'K11: y restore_brand responde que no hay nada que reponer, sin cambiar nada' );
	// B2: un kit que hizo la regla de hoy nunca es «dañado», aunque su paleta coincida con una vieja (aquí, con un kit
	// de antes con colores propios que sí se ofrecerían).
	$wipe();
	$s20 = $site( $red_green, 'Montserrat', $secciones );
	$build( $profile );
	Digitalisimo_AI_Site_Builder::publish();
	$act20 = (int) $GLOBALS['options']['elementor_active_kit'];
	$bad20 = get_post_meta( $act20, '_elementor_page_settings', true );
	foreach ( $bad20['system_colors'] as $i => $row ) {
		$bad20['system_colors'][ $i ]['color'] = $old[ $row['_id'] ];
	}
	$GLOBALS['meta'][ $act20 ]['_elementor_page_settings'] = $bad20;
	check( array() === $L::read( true )['legacy'] && false === strpos( $W::context( '' ), 'colores que no eran' ), 'K11: un kit con la marca de la regla de hoy no se toma como dañado' );
	unset( $GLOBALS['meta'][ $act20 ]['_digitalisimo_palette_version'] );
	check( array() !== $L::read( true )['legacy'], 'K11: el mismo kit sin la marca (lo hizo la versión anterior) sí' );

	/* ---------------- K12: publicar en un sitio oscuro con estilos propios ---------------- */
	$wipe();
	$s12 = $site( array( 'primary' => '#C8102E', 'secondary' => '#006847', 'text' => '#EEEEEE', 'accent' => '#FFD100' ), 'Montserrat', $secciones );
	$set = $s12['settings'];
	$set['body_background_background'] = 'classic';
	$set['body_background_color']      = '#111111';
	$set['body_color']                 = '#EEEEEE';
	$set['h1_color']                   = '#FFFFFF';
	$set['link_normal_color']          = '#FFD100';
	$set['container_width']            = array( 'unit' => 'px', 'size' => 1400, 'sizes' => array() );
	$GLOBALS['meta'][ $s12['kit'] ]['_elementor_page_settings'] = $set;
	$r12  = $build( $profile );
	$ks12 = get_post_meta( $r12['kit'], '_elementor_page_settings', true );
	$keep = array( 'body_background_color', 'body_color', 'h1_color', 'link_normal_color', 'container_width' );
	check( array_intersect_key( $set, array_flip( $keep ) ) === array_intersect_key( $ks12, array_flip( $keep ) ), 'K12: conserva su fondo, el color de su texto, títulos y enlaces y su ancho (' . wp_json_encode( array_intersect_key( $ks12, array_flip( $keep ) ) ) . ')' );
	check( '#EEEEEE' === array_column( $ks12['system_colors'], 'color', '_id' )['text'], 'K12: el color de texto de su marca (un global que usan otras páginas) no cambia' );
	$card = Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::PUBLISH ], array(), 'write' );
	check( false !== strpos( $card['text'], 'cambian los botones' ) && false !== strpos( $card['text'], 'se conservan tus colores de marca, tu letra, el fondo, el color del texto y el ancho' ), 'K12: la tarjeta dice todo lo que cambia y lo que se conserva (' . $card['text'] . ')' );

	/* ---------------- K13 y K14: formatos de color y papeles que faltan ---------------- */
	foreach ( array( 'rgba(200,16,46,1)', '#C8102EFF', 'rgb(200, 16, 46)', 'hsl(350, 85%, 42%)', '#C12' ) as $fmt ) {
		$wipe();
		$s13 = $site( array( 'primary' => $fmt, 'secondary' => '#54595F', 'text' => '#7A7A7A', 'accent' => '#61CE70' ), 'Roboto', array() );
		$b13 = $L::brand_colors( $L::read( true ) );
		check( in_array( $b13['primary'] ?? '', array( '#C8102E', '#C6102E', '#CC1122' ), true ), 'K13: el color del kit en ' . $fmt . ' se lee como marca (' . wp_json_encode( $b13 ) . ')' );
	}
	$giro13 = Digitalisimo_AI_Site_Design::FAMILY_PALETTES['industrial'];
	$flat   = array_merge( ...array_map( 'array_values', $giro13 ) );
	check( array( 'primary' => '#CC1122', 'secondary' => '#CC1122', 'accent' => '#CC1122', 'text' => '#1F2933' ) == $b13 && ! array_intersect( array_values( $b13 ), $flat ), 'K14: con sólo el primario propio, los demás papeles lo repiten y el texto es un neutro: ni tonos inventados ni la paleta del giro (' . wp_json_encode( $b13 ) . ')' );

	/* ---------------- K15: lo que hicimos nosotros no es «contenido real» ---------------- */
	$starter15 = array( 'primary' => '#1592DA', 'secondary' => '#0B2A45', 'text' => '#4E5863', 'accent' => '#00A86B' );
	$widgets   = wp_slash( '[{"id":"hd","elType":"container","elements":[{"id":"lg","elType":"widget","widgetType":"theme-site-logo","settings":{}},{"id":"mn","elType":"widget","widgetType":"nav-menu","settings":{}}]}]' );
	$cases = array(
		'encabezado importado con el kit inicial' => function ( $s ) use ( $widgets ) { update_post_meta( $s['head'], '_elementor_data', $widgets ); update_post_meta( $s['head'], '_elementor_import_session_id', 'abc' ); $GLOBALS['posts'][ $s['head'] ]->post_date_gmt = '2026-12-01 10:00:00'; $GLOBALS['posts'][ $s['head'] ]->post_modified_gmt = '2026-12-01 10:00:05'; },
		'encabezado generado al cambiar de tema'  => function ( $s ) use ( $widgets ) { update_post_meta( $s['head'], '_elementor_data', $widgets ); update_post_meta( $s['head'], '_digitalisimo_generated', '1' ); $GLOBALS['posts'][ $s['head'] ]->post_date_gmt = '2026-12-01 10:00:00'; $GLOBALS['posts'][ $s['head'] ]->post_modified_gmt = '2026-12-01 10:02:00'; },
		'landing del kit de ventas'               => function ( $s ) use ( $widgets ) { update_post_meta( $s['front'], '_elementor_data', $widgets ); update_post_meta( $s['front'], '_digitalisimo_sales_kit', '1' ); },
		'encabezado de «Crear mi sitio» sin tocar' => function ( $s ) use ( $widgets ) { update_post_meta( $s['head'], '_elementor_data', $widgets ); update_post_meta( $s['head'], '_digitalisimo_ai_site', 'header' ); Digitalisimo_AI_Site_Builder::stamp( $s['head'] ); },
		'landing del Asistente sin tocar'         => function ( $s ) use ( $widgets ) { update_post_meta( $s['front'], '_elementor_data', $widgets ); update_post_meta( $s['front'], '_digitalisimo_ai_assistant_draft', 1 ); Digitalisimo_AI_Assistant_Tools::stamp( $s['front'] ); },
	);
	foreach ( $cases as $name => $make ) {
		$wipe();
		$s15 = $site( $starter15, 'Geist', array() );
		$make( $s15 );
		check( array() === $L::brand_colors( $L::read( true ) ), 'K15: ' . $name . ' no cuenta como contenido del cliente (' . wp_json_encode( $L::brand_colors() ) . ')' );
	}
	// Con cambios a mano, o hecho por el cliente, sí cuenta.
	$wipe();
	$s15 = $site( $starter15, 'Geist', array() );
	update_post_meta( $s15['head'], '_elementor_data', $widgets );
	update_post_meta( $s15['head'], '_digitalisimo_ai_site', 'header' );
	check( '#1592DA' === ( $L::brand_colors( $L::read( true ) )['primary'] ?? '' ), 'K15: lo de «Crear mi sitio» editado a mano ya es del cliente' );
	// El encabezado generado al cambiar de tema y re-guardado 20 minutos después (o sin fechas): ante la duda, es del cliente.
	foreach ( array( '2026-12-01 10:20:00', '' ) as $mod ) {
		$wipe();
		$s15 = $site( $starter15, 'Geist', array() );
		update_post_meta( $s15['head'], '_elementor_data', $widgets );
		update_post_meta( $s15['head'], '_digitalisimo_generated', '1' );
		$GLOBALS['posts'][ $s15['head'] ]->post_date_gmt     = '' === $mod ? '' : '2026-12-01 10:00:00';
		$GLOBALS['posts'][ $s15['head'] ]->post_modified_gmt = $mod;
		check( '#1592DA' === ( $L::brand_colors( $L::read( true ) )['primary'] ?? '' ), 'K15: encabezado generado y tocado después (' . ( '' === $mod ? 'sin fechas' : $mod ) . '): ante la duda, se conserva' );
	}
	// Un cliente real con trece páginas sin constructor más nuevas que las suyas: se encuentra su contenido.
	$wipe();
	$s15 = $site( $starter15, 'Geist', array( 'Bienvenidos', 'Servicios' ) );
	unset( $GLOBALS['options']['page_on_front'], $GLOBALS['posts'][ $s15['head'] ] );
	update_post_meta( $s15['front'], '_elementor_edit_mode', 'builder' );
	for ( $i = 0; $i < 13; $i++ ) {
		wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Legal ' . $i, 'post_content' => 'Texto' ) );
	}
	check( '#1592DA' === ( $L::brand_colors( $L::read( true ) )['primary'] ?? '' ), 'K15: las páginas sin constructor más nuevas no tapan su contenido real' );

	/* ---------------- K18 (M1): rehacer un borrador con otros colores elegidos ---------------- */
	$wipe();
	$s18 = $site( $red_green, 'Montserrat', $secciones );
	$set = $s18['settings'];
	$set['h1_color']          = '#C8102E';
	$set['link_normal_color'] = '#006847';
	$set['container_width']   = array( 'unit' => 'px', 'size' => 1300, 'sizes' => array() );
	$GLOBALS['meta'][ $s18['kit'] ]['_elementor_page_settings'] = $set;
	$r18  = $build( $profile );
	$ks18 = get_post_meta( $r18['kit'], '_elementor_page_settings', true );
	check( '#C8102E' === $ks18['h1_color'] && '#006847' === $ks18['link_normal_color'], 'K18: sin elegir colores, conserva sus títulos y enlaces' );
	$r18  = $build( array_merge( $profile, array( 'colors' => array( 'primary' => '#1E40AF', 'secondary' => '#0B1F4D', 'accent' => '#F97316', 'text' => '#111827' ) ) ) );
	$ks18 = get_post_meta( $r18['kit'], '_elementor_page_settings', true );
	check( '#1E40AF' === $ks18['h1_color'] && '#1E40AF' === $ks18['link_normal_color'] && 1300 === $ks18['container_width']['size'] && '#9A9A9A' === $ks18['body_color'], 'K18: con otros colores elegidos, títulos y enlaces siguen lo elegido; ancho y texto se conservan (' . wp_json_encode( array( $ks18['h1_color'], $ks18['link_normal_color'] ) ) . ')' );

	/* ---------------- K19 (M2): «Texto legible» en un kit publicado antes ---------------- */
	Digitalisimo_AI_Site_Builder::publish();
	$act19 = (int) $GLOBALS['options']['elementor_active_kit'];
	$ks19  = get_post_meta( $act19, '_elementor_page_settings', true );
	$ks19['custom_colors'] = array_values( array_filter( $ks19['custom_colors'], function ( $row ) { return 'digi_ink' !== $row['_id']; } ) );
	$GLOBALS['meta'][ $act19 ]['_elementor_page_settings'] = $ks19;
	$W::ability_edit( array( 'action' => 'text', 'page' => 'inicio', 'field' => 'titulo', 'value' => 'Bienvenidos a la ferretería de siempre' ) );
	$after19 = get_post_meta( $act19, '_elementor_page_settings', true );
	$rest19  = array_values( array_filter( $after19['custom_colors'], function ( $row ) { return 'digi_ink' !== $row['_id']; } ) );
	check( in_array( 'digi_ink', array_column( $after19['custom_colors'], '_id' ), true ) && $ks19['custom_colors'] === $rest19 && $ks19['system_colors'] === $after19['system_colors'], 'K19: la página usa «Texto legible» y el kit lo recibe sin tocar lo demás' );

	/* ---------------- K7: sitio nuevo sin logo ni colores ---------------- */
	$primaries = array();
	foreach ( array( 'salud', 'restaurante', 'belleza', 'abogado', 'construccion', 'industria' ) as $giro ) {
		$wipe();
		$primaries[ $giro ] = Digitalisimo_AI_Site_Profile::palette( Digitalisimo_AI_Site_Profile::sanitize( array_merge( Digitalisimo_AI_Site_Profile::defaults(), array( 'name' => 'Negocio ' . $giro, 'giro' => $giro ) ) ) )['primary'];
	}
	check( count( array_unique( $primaries ) ) >= 4, 'K7: sin logo ni colores, la paleta sale del giro (nunca la misma para todos: ' . wp_json_encode( $primaries ) . ')' );
	$old_tones = array_map( function ( $p ) { return array( $p[0], $p[1], $p[2] ); }, array_values( Digitalisimo_AI_Site_Profile::PALETTES ) );
	$hits      = array();
	foreach ( array_keys( Digitalisimo_AI_Site_Profile::giros() ) as $giro ) {
		foreach ( array( 'Negocio A', 'Otro Nombre B', 'Tercero C' ) as $name ) {
			$pal = Digitalisimo_AI_Site_Profile::palette( Digitalisimo_AI_Site_Profile::sanitize( array_merge( Digitalisimo_AI_Site_Profile::defaults(), array( 'name' => $name, 'giro' => $giro ) ) ) );
			if ( in_array( array( $pal['primary'], $pal['secondary'], $pal['accent'] ), $old_tones, true ) ) {
				$hits[] = $giro . '/' . $name;
			}
		}
	}
	check( ! $hits && count( Digitalisimo_AI_Site_Profile::giros() ) > 20, 'K7: ningún giro (también otro, independiente, blog, portafolio, conferencista) da una paleta vieja por tono (' . implode( ', ', $hits ) . ')' );
	$wipe();
	$one = Digitalisimo_AI_Site_Profile::palette( Digitalisimo_AI_Site_Profile::sanitize( array_merge( Digitalisimo_AI_Site_Profile::defaults(), array( 'name' => 'Taller Uno', 'giro' => 'taller' ) ) ) );
	check( $one === Digitalisimo_AI_Site_Profile::palette( Digitalisimo_AI_Site_Profile::sanitize( array_merge( Digitalisimo_AI_Site_Profile::defaults(), array( 'name' => 'Taller Uno', 'giro' => 'taller' ) ) ) ), 'K7: el mismo negocio sale con la misma paleta cada vez' );

	echo "OK: {$checks} comprobaciones de respetar el diseño del sitio\n";
}
