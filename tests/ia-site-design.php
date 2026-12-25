<?php
/**
 * IA Tools · «Crear mi sitio»: el DISEÑO del sitio desde cero (queja del dueño del 2026-12-01: «en lugar de hacerme las
 * páginas para armar el sitio web completo me hizo home con una sola imagen, y así con todas las demás, y usó el diseño
 * de digitalisimo […] no me creó nada nuevo»; quiere «sitios web modernos, nuevos, diferentes y completamente adaptados
 * al giro»). Sin WordPress y sin la API real (el modelo es el doble `digitalisimo_ai_assistant_pre_model`):
 *   D1  cada página es completa: varias secciones (Inicio al menos 6, las demás al menos 3) de la receta de su giro,
 *       sin repetir la misma sección, y nunca «una sola imagen»;
 *   D2  ninguna foto se repite en el sitio y se usan TODAS las que subió la persona (con y sin página Galería; sin fotos,
 *       paneles de la marca y ninguna foto ajena); cambiar una foto no la repite;
 *   D3  un kit global NUEVO para el sitio (en borrador; el que tenía el sitio no cambia); la vista previa lo usa; al
 *       publicar queda activo con el encabezado y el pie nuevos por delante, lo anterior se guarda sin tocar y se puede
 *       volver a él;
 *   D4  variedad: dos negocios del mismo giro no salen iguales; el mismo negocio sale igual al rehacerse; «otro diseño»
 *       cambia el diseño sin volver a pedir los textos (no gasta IA);
 *   D5  colores sólo de la marca más neutros, y legibles (contraste WCAG);
 *   D6  el modelo puede elegir variantes (salida estructurada: lo que no existe se ignora) y escribe los textos nuevos
 *       con las mismas reglas (nada inventado);
 *   D7  el logo siempre en el encabezado, también en el teléfono; testimonios y equipo sólo con lo que escribió la persona;
 *   D8  recetas por giro: cada familia arma su portada distinta y todos los giros construyen sin errores.
 * Uso: php tests/ia-site-design.php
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
			return array( 'text' => (string) $GLOBALS['reply'], 'usage' => array( 'input' => 2100, 'output' => 1800 ) );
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

	/* ---------------- D1: páginas completas ---------------- */
	$r = $build( $base );
	check( array( 'inicio', 'servicios', 'nosotros', 'citas', 'preguntas', 'contacto' ) === array_keys( $r['pages'] ), 'D1: las páginas del giro (' . implode( ',', array_keys( $r['pages'] ) ) . ')' );
	foreach ( $r['pages'] as $key => $id ) {
		$d   = $data( $id );
		$min = $D::min_sections( $key );
		check( count( $d ) >= $min, "D1: «{$key}» tiene al menos {$min} secciones (" . count( $d ) . ': ' . implode( ' | ', $names( $d ) ) . ')' );
		$kinds = array_map( function ( $n ) { return preg_replace( '/\s.*$/', '', $n ); }, $names( $d ) );
		check( count( $kinds ) === count( array_unique( $kinds ) ), "D1: «{$key}» no repite la misma sección (" . implode( ',', $kinds ) . ')' );
		$types = array_unique( array_column( $widgets( $d ), 'widgetType' ) );
		check( count( array_diff( $types, array( 'image' ) ) ) >= 3, "D1: «{$key}» no es «una sola imagen»: lleva títulos, textos, botones o tarjetas (" . implode( ',', $types ) . ')' );
	}
	$home = $names( $data( $r['pages']['inicio'] ) );
	check( 0 === strpos( $home[0], 'dsw-hero' ) && 0 === strpos( end( $home ), 'dsw-cta' ), 'D1: la portada empieza con su portada y cierra con la llamada a la acción (' . implode( ' | ', $home ) . ')' );
	foreach ( array( 'dsw-beneficios', 'dsw-servicios', 'dsw-proceso', 'dsw-horario' ) as $want ) {
		check( (bool) array_filter( $home, function ( $n ) use ( $want ) { return 0 === strpos( $n, $want . ' ' ); } ), "D1: la portada de un consultorio lleva «{$want}»" );
	}
	$all_text = '';
	foreach ( $r['pages'] as $id ) {
		$all_text .= get_post_meta( $id, '_elementor_data', true );
	}
	check( false !== strpos( $all_text, '"widgetType":"google_maps"' ) && false !== strpos( $all_text, 'Av. Morelos 820' ), 'D1: contacto con mapa de su dirección (sin clave)' );
	check( false !== strpos( $all_text, '"widgetType":"counter"' ), 'D1: cifras sólo con números de sus datos (servicios, días de atención, formas de contacto)' );
	foreach ( array( 'lorem', 'ipsum', 'testimonio', 'años de experiencia' ) as $bad ) {
		check( false === stripos( $all_text, $bad ), "D1: nada de «{$bad}» en el sitio" );
	}
	// Lo que se lee (títulos, textos, cajas): ninguna cifra en porcentaje.
	$read = '';
	foreach ( $r['pages'] as $id ) {
		foreach ( $widgets( $data( $id ) ) as $w ) {
			foreach ( array( 'title', 'editor', 'text', 'title_text', 'description_text' ) as $k ) {
				$read .= ' ' . ( is_string( $w['settings'][ $k ] ?? null ) ? $w['settings'][ $k ] : '' );
			}
		}
	}
	check( ! preg_match( '/\d\s*%/', $read ), 'D1: ningún porcentaje en lo que se lee' );

	/* ---------------- D2: fotos sin repetir y todas usadas ---------------- */
	$used = $site_photos( $r );
	check( count( $used ) === count( array_unique( $used ) ), 'D2: ninguna foto se repite en el sitio (' . implode( ',', $used ) . ')' );
	check( array() === array_values( array_diff( $base['images'], $used ) ), 'D2: se usan las seis fotos que subió la persona (sin usar: ' . implode( ',', array_diff( $base['images'], $used ) ) . ')' );
	check( in_array( $base['images'][0], $photos( $data( $r['pages']['inicio'] )[0], array() ), true ), 'D2: la primera foto va en la portada' );
	// Con página Galería: la galería se lleva lo que sobra y se le guardan al menos tres.
	$r2   = $build( array_merge( $base, array( 'pages' => array( 'nosotros', 'galeria', 'contacto' ), 'images' => $fotos ) ) );
	$used = $site_photos( $r2 );
	$gal  = $photos( $data( $r2['pages']['galeria'] ), array() );
	check( count( $used ) === count( array_unique( $used ) ) && array() === array_values( array_diff( $fotos, $used ) ), 'D2: con Galería, las siete fotos se usan una vez (' . implode( ',', $used ) . ')' );
	check( count( $gal ) >= 3, 'D2: la galería lleva al menos tres fotos (' . count( $gal ) . ')' );
	// Con dos fotos: también se usan las dos, sin repetir.
	$r3   = $build( array_merge( $base, array( 'images' => array_slice( $fotos, 0, 2 ) ) ) );
	$used = $site_photos( $r3 );
	check( 2 === count( $used ) && 2 === count( array_unique( $used ) ), 'D2: con dos fotos, cada una una vez (' . implode( ',', $used ) . ')' );
	// Sin fotos: ni una imagen que no sea el logo; paneles con la paleta.
	$r4 = $build( array_merge( $base, array( 'images' => array() ) ) );
	check( array() === $site_photos( $r4 ), 'D2: sin fotos, ninguna imagen ajena ni de bancos externos' );
	check( false !== strpos( get_post_meta( $r4['pages']['inicio'], '_elementor_data', true ), '"background_overlay_background":"gradient"' ) && count( $data( $r4['pages']['inicio'] ) ) >= 6, 'D2: sin fotos, la portada usa degradados de la marca (sobre su fondo oscuro) y sigue completa' );
	// Cambiar la foto de la portada por una que ya estaba en otra página: esa página se queda con la de antes.
	$r       = $build( $base );
	$taken   = (int) ( $r['alloc']['slots']['nosotros']['principal'] ?? 0 );
	$portada = (int) $r['alloc']['slots']['inicio']['portada'];
	check( $taken > 0 && $taken !== $portada, 'D2: Conócenos tiene su propia foto' );
	$out = Digitalisimo_AI_Site_Wizard::ability_edit( array( 'action' => 'image', 'page' => 'inicio', 'slot' => 'portada', 'image_id' => $taken ) );
	$r   = Digitalisimo_AI_Site_Builder::get();
	$used = $site_photos( $r );
	check( ! is_wp_error( $out ) && in_array( $taken, $photos( $data( $r['pages']['inicio'] )[0], array() ), true ) && in_array( $portada, $photos( $data( $r['pages']['nosotros'] ), array() ), true ), 'D2: «otra foto en el inicio» con una foto de Conócenos las intercambia' );
	check( count( $used ) === count( array_unique( $used ) ), 'D2: y ninguna se repite (' . implode( ',', $used ) . ')' );

	/* ---------------- D3: kit, encabezado y pie NUEVOS ---------------- */
	$r = $build( $base );
	check( $r['kit'] && $r['kit'] !== $oldkit && 'kit' === get_post_meta( $r['kit'], '_elementor_template_type', true ) && $r['kit'] !== $GLOBALS['options']['elementor_active_kit'], 'D3: un kit NUEVO para este sitio, sin activar (Elementor sólo pinta kits publicados: existe publicado pero no es el activo)' );
	check( $oldkit === $GLOBALS['options']['elementor_active_kit'] && $oldset === get_post_meta( $oldkit, '_elementor_page_settings', true ), 'D3: el kit que tenía el sitio sigue activo y sin cambios mientras es borrador' );
	$ks  = get_post_meta( $r['kit'], '_elementor_page_settings', true );
	$pal = $D::palette( $P::get() );
	check( '#0F7C8C' === $ks['system_colors'][0]['color'] && in_array( 'digi_light', array_column( $ks['custom_colors'], '_id' ), true ) && '' !== $ks['system_typography'][0]['typography_font_family'], 'D3: el kit nuevo lleva los colores de la marca, los propios (fondo claro, oscuro, botón…) y su letra' );
	// El kit inicial de DIGITALÍSIMO no es la marca del cliente (queja del 2026-12-01: «usó el diseño de digitalisimo»):
	// sin cambios, el sitio cuenta como «sin diseño propio» y del kit inicial no se conserva nada.
	check( array() === Digitalisimo_AI_Site_Look::brand_colors() && array() === Digitalisimo_AI_Site_Look::fonts(), 'D3: el kit inicial de DIGITALÍSIMO sin cambios no cuenta como colores ni letra del sitio' );
	$starter = '/#1592DA|#0B2A45|#4E5863|#00A86B|Geist/';
	check( ! preg_match( $starter, wp_json_encode( array( $ks['system_colors'], $ks['system_typography'], $ks['body_typography_font_family'] ?? '', $ks['h1_typography_font_family'] ?? '' ) ) ), 'D3: nada del kit inicial de DIGITALÍSIMO en los colores ni la letra del kit nuevo' );
	$st_free = $D::style( array_merge( $P::get(), array( 'colors' => array(), 'logo' => 0 ) ) );
	check( ! preg_match( $starter, wp_json_encode( array( $st_free['palette'], $st_free['fonts'] ) ) ) && $D::fonts( array_merge( $P::get(), array( 'fonts' => array() ) ), $st_free['seed'] ) === $st_free['fonts'], 'D3: sin colores elegidos, la paleta sale del giro y la letra del tono, no del kit inicial' );
	check( $r['header'] !== $oldhead && 'draft' === get_post( $r['header'] )->post_status && '[{"id":"viejo","elType":"container","elements":[]}]' === get_post_meta( $oldhead, '_elementor_data', true ), 'D3: encabezado nuevo en borrador; el anterior no se toca' );
	$GLOBALS['singular'] = $r['pages']['inicio'];
	check( $r['kit'] === Digitalisimo_AI_Site_Builder::preview_kit( false ), 'D3: la vista previa usa el kit nuevo' );
	check( array( $r['header'] => 1 ) === Digitalisimo_AI_Site_Builder::preview_parts( array( $oldhead => 1 ), 'header' ), 'D3: y el encabezado nuevo' );
	$GLOBALS['singular'] = $page0 ?? 0;
	$GLOBALS['singular'] = 0;
	check( false === Digitalisimo_AI_Site_Builder::preview_kit( false ) && array( $oldhead => 1 ) === Digitalisimo_AI_Site_Builder::preview_parts( array( $oldhead => 1 ), 'header' ), 'D3: fuera de la vista previa, todo sigue con lo de antes' );
	$data_pages = wp_json_encode( array_map( $data, $r['pages'] ) );
	check( false === strpos( $data_pages, '#F6F7F9' ) && false !== strpos( $data_pages, 'globals\/colors?id=digi_' ), 'D3: las páginas usan los colores globales del kit nuevo (nada fijo)' );
	$pub = Digitalisimo_AI_Site_Builder::publish();
	$r   = Digitalisimo_AI_Site_Builder::get();
	check( ! is_wp_error( $pub ) && $r['kit'] === $GLOBALS['options']['elementor_active_kit'] && 'publish' === get_post( $r['kit'] )->post_status, 'D3: al publicar, el kit nuevo queda activo' );
	check( $oldset === get_post_meta( $oldkit, '_elementor_page_settings', true ) && $oldkit === $r['previous_design']['kit'], 'D3: el kit anterior se guarda sin cambios para poder volver' );
	check( 1 === (int) ( get_post_meta( $r['header'], '_elementor_page_settings', true )['digitalisimo_tb_priority'] ?? 0 ), 'D3: el encabezado nuevo con prioridad manual (gana al que ya había)' );
	$pp = Digitalisimo_AI_Site_Builder::preview_parts( array( $oldhead => 1 ), 'header' );
	check( $r['header'] === array_key_first( $pp ), 'D3: publicado, el encabezado nuevo va primero para todos los visitantes' );
	check( 'publish' === get_post( $oldhead )->post_status, 'D3: el encabezado anterior sigue publicado (guardado, no se borra)' );
	$sum = Digitalisimo_AI_Site_Builder::summary();
	check( ! empty( $sum['can_revert'] ), 'D3: se ofrece volver al diseño anterior' );
	$back = Digitalisimo_AI_Site_Wizard::ability_edit( array( 'action' => 'revert' ) );
	$r    = Digitalisimo_AI_Site_Builder::get();
	check( ! is_wp_error( $back ) && $oldkit === $GLOBALS['options']['elementor_active_kit'] && 'draft' === get_post( $r['header'] )->post_status && array( $oldhead => 1 ) === Digitalisimo_AI_Site_Builder::preview_parts( array( $oldhead => 1 ), 'header' ), 'D3: «volver al diseño anterior» deja el kit y el encabezado de antes' );
	check( 'publish' === get_post( $r['pages']['inicio'] )->post_status, 'D3: y las páginas siguen publicadas' );
	check( '' === Digitalisimo_AI_Site_Wizard::draft_mode( 'edit', array( 'name' => Digitalisimo_AI_Site_Wizard::EDIT ), array( 'action' => 'revert' ), array() ), 'D3: volver atrás siempre pide confirmar (tarjeta)' );
	Digitalisimo_AI_Site_Builder::publish( array(), true );
	check( Digitalisimo_AI_Site_Builder::get()['kit'] === $GLOBALS['options']['elementor_active_kit'], 'D3: «Volver al diseño nuevo» (publicar pidiéndolo) lo recupera' );
	// Cambiar el color ya publicado cambia el kit NUEVO, nunca el anterior.
	Digitalisimo_AI_Site_Wizard::ability_edit( array( 'action' => 'colors', 'colors' => array( 'primary' => '#2A9D8F' ) ) );
	check( '#2A9D8F' === get_post_meta( Digitalisimo_AI_Site_Builder::get()['kit'], '_elementor_page_settings', true )['system_colors'][0]['color'] && $oldset === get_post_meta( $oldkit, '_elementor_page_settings', true ), 'D3: «cambia el color» va al kit nuevo y el anterior sigue igual' );

	/* ---------------- D4: variedad ---------------- */
	$sig = function ( array $r ) use ( $data, $names ) {
		return array( 'home' => $names( $data( $r['pages']['inicio'] ) ), 'design' => array_intersect_key( $r['design'], array_flip( array( 'variant', 'fonts', 'radius', 'cards' ) ) ) );
	};
	$a     = $sig( $build( $base ) );
	$again = $sig( $build( $base ) );
	check( $a === $again, 'D4: el mismo negocio sale igual cada vez (semilla estable)' );
	$b = $sig( $build( array_merge( $base, array( 'name' => 'Consultorio Dra. Medina', 'city' => 'Gómez Palacio' ) ) ) );
	check( $a['design'] !== $b['design'], 'D4: otro consultorio (mismo giro, mismos colores y tono) sale con otro diseño' );
	$diff = 0;
	foreach ( array( 'variant', 'fonts', 'radius', 'cards' ) as $k ) {
		$diff += (int) ( $a['design'][ $k ] !== $b['design'][ $k ] );
	}
	check( $diff >= 2 || $a['home'] !== $b['home'], 'D4: y no sólo en un detalle (' . wp_json_encode( array( $a, $b ) ) . ')' );
	$styles = array();
	foreach ( array( 'Clínica Norte', 'Clínica Sur', 'Clínica Centro', 'Clínica Oriente', 'Clínica Poniente', 'Consultorio Ruiz' ) as $n ) {
		$styles[] = wp_json_encode( $D::style( array_merge( $P::sanitize( $base ), array( 'name' => $n ) ) )['variant'] );
	}
	check( count( array_unique( $styles ) ) >= 5, 'D4: seis consultorios dan al menos cinco combinaciones de secciones distintas (' . count( array_unique( $styles ) ) . ')' );
	// «Otro diseño»: otra ronda, sin volver a pedir los textos.
	$GLOBALS['reply'] = wp_json_encode( array( 'inicio' => array( 'titulo' => 'Tu salud en Torreón', 'subtitulo' => 'Consulta general y control de peso con cita por WhatsApp.' ) ) );
	$r     = $build( $base, true );
	$calls = count( $GLOBALS['model_calls'] );
	$first = $sig( $r );
	$texts = $r['texts'];
	$s     = Digitalisimo_AI_Site_Builder::redesign();
	for ( $i = 0; $i < 40 && ! is_wp_error( $s ) && empty( $s['done'] ); $i++ ) {
		$s = Digitalisimo_AI_Site_Builder::step();
	}
	$r = Digitalisimo_AI_Site_Builder::get();
	check( ! is_wp_error( $s ) && 1 === $r['round'] && $sig( $r )['design'] !== $first['design'], 'D4: «otro diseño» cambia el diseño' );
	check( $calls === count( $GLOBALS['model_calls'] ) && $texts === $r['texts'], 'D4: sin volver a llamar a la IA y con los mismos textos' );
	check( $r['kit'] && $r['kit'] !== $GLOBALS['options']['elementor_active_kit'], 'D4: el mismo kit nuevo, puesto al día, sigue sin activar' );

	/* ---------------- D5: colores legibles y sólo de la marca ---------------- */
	$neutral = array( '#FFFFFF', '#000000', '#14181F', '#1F2933', '#E3E5E8', '#FAF7F2', '#F3F6FA', '#F5F5F3' );
	foreach ( array( array( '#FFD400', '#FFE680', '#FFF3B0', '#9A9A9A' ), array( '#0A3D62', '#E63E2B', '#F2A20C', '#1F2933' ), array( '#C0392B', '#F39C12', '#FFFFFF', '#333333' ), array( '#B08D57', '#1C1C1C', '#B08D57', '#1C1C1C' ) ) as $c ) {
		$pal = $D::palette( array_merge( $P::sanitize( $base ), array( 'colors' => array( 'primary' => $c[0], 'secondary' => $c[1], 'accent' => $c[2], 'text' => $c[3] ) ) ) );
		$tag = implode( ',', $c );
		// «ink» es el texto que pintan las páginas nuevas; «text» es el global de la marca y se queda como es (2026-12-04).
		check( $P::contrast( $pal['ink'], '#FFFFFF' ) >= 4.5 && $P::contrast( $pal['heading'], '#FFFFFF' ) >= 4.5 && $c[3] === $pal['text'], "D5 ({$tag}): texto y títulos legibles sobre blanco, y el texto de la marca intacto" );
		// Botón y fondo oscuro llevan texto normal (4,5:1); sobre los colores de la marca sólo van íconos y textos grandes (3:1).
		foreach ( array( 'button' => 4.5, 'dark' => 4.5, 'primary' => 3, 'secondary' => 3, 'accent' => 3 ) as $bg => $min ) {
			$on = $pal[ 'dark' === $bg ? 'on_dark' : 'on_' . $bg ];
			if ( 3 === $min && $P::contrast( '#FFFFFF', $pal[ $bg ] ) < 3 && $P::contrast( '#14181F', $pal[ $bg ] ) < 3 ) {
				continue; // Un color medio que no deja leer nada: nunca se usa de fondo con texto (las bandas usan el oscuro).
			}
			check( $P::contrast( $on, $pal[ $bg ] ) >= $min, "D5 ({$tag}): el texto sobre «{$bg}» se lee (" . round( $P::contrast( $on, $pal[ $bg ] ), 2 ) . ':1)' );
		}
		// El acento de la marca va en el botón aunque sea un amarillo o un naranja (su texto sí llega a 4,5:1); un crema no.
		check( $P::contrast( $pal['button'], '#FFFFFF' ) >= 1.25, "D5 ({$tag}): el botón se distingue del fondo blanco" );
		foreach ( array( 'band' => 'on_band', 'band_button' => 'on_band_button', 'dark_button' => 'on_dark_button' ) as $bg => $on ) {
			check( $P::contrast( $pal[ $on ], $pal[ $bg ] ) >= 4.5, "D5 ({$tag}): el texto sobre «{$bg}» se lee" );
		}
		check( $P::contrast( $pal['mark'], '#FFFFFF' ) >= 4.5 && $P::contrast( $pal['dark_button'], $pal['dark'] ) >= 3 && $P::contrast( $pal['band_button'], $pal['band'] ) >= 1.25, "D5 ({$tag}): el acento como texto se lee y los botones se distinguen sobre lo oscuro y sobre la llamada" );
		foreach ( $pal as $role => $hex ) {
			check( in_array( strtoupper( $hex ), array_map( 'strtoupper', array_merge( $c, $neutral ) ), true ), "D5 ({$tag}): «{$role}» es un color de la marca o un neutro ({$hex})" );
		}
	}

	/* ---------------- D6: lo que elige y escribe el modelo ---------------- */
	$GLOBALS['model_calls'] = array();
	$GLOBALS['reply']       = wp_json_encode(
		array(
			'inicio' => array( 'titulo' => 'Tu clínica en Torreón', 'subtitulo' => 'Consulta general, control de peso y chequeos con cita.', 'boton' => 'Quiero mi cita', 'eyebrow' => 'Clínica familiar', 'proceso' => array( array( 'titulo' => 'Escríbenos', 'texto' => 'Por WhatsApp.' ), array( 'titulo' => 'Agenda', 'texto' => 'Con 15 años de experiencia.' ), array( 'titulo' => 'Te atendemos', 'texto' => 'En el centro.' ) ), 'beneficios' => array( array( 'titulo' => 'Con cita', 'texto' => 'Sin esperas largas.' ), array( 'titulo' => 'En el centro', 'texto' => 'Av. Morelos 820.' ), array( 'titulo' => '100% garantizado', 'texto' => 'x' ) ) ),
			'testimonios' => array( array( 'text' => 'Excelente', 'name' => 'Inventado' ) ),
			'diseno' => array( 'hero' => 'overlay', 'servicios' => 'inventada', 'zzz' => 'cards', 'footer' => 'minimo' ),
		)
	);
	$r = $build( $base, true );
	check( 1 === count( $GLOBALS['model_calls'] ) && array() === $GLOBALS['model_calls'][0]['tools'], 'D6: una sola llamada al modelo, sin herramientas' );
	check( false !== strpos( $GLOBALS['model_calls'][0]['messages'][0]['text'], '"variantes"' ) && false !== strpos( $GLOBALS['model_calls'][0]['system'], '"diseno"' ), 'D6: el modelo recibe las variantes que puede elegir' );
	check( array( 'hero' => 'overlay', 'footer' => 'minimo' ) === $r['choices'], 'D6: sólo las variantes que existen (' . wp_json_encode( $r['choices'] ) . ')' );
	check( 0 === strpos( $names( $data( $r['pages']['inicio'] ) )[0], 'dsw-hero dsw-v-overlay' ), 'D6: la portada usa la variante que eligió el modelo' );
	check( 'Clínica familiar' === $r['texts']['inicio']['eyebrow'] && array( array( 'titulo' => 'Con cita', 'texto' => 'Sin esperas largas.' ), array( 'titulo' => 'En el centro', 'texto' => 'Av. Morelos 820.' ) ) === $r['texts']['inicio']['beneficios'], 'D6: los textos nuevos del modelo, sin lo que no se puede comprobar («100% garantizado»)' );
	check( 'Escríbenos' === $r['texts']['inicio']['proceso'][0]['titulo'] && false === strpos( wp_json_encode( $r['texts']['inicio']['proceso'], JSON_UNESCAPED_UNICODE ), 'años' ), 'D6: un paso con una cifra inventada deja los pasos de base' );
	$all = '';
	foreach ( $r['pages'] as $id ) {
		$all .= get_post_meta( $id, '_elementor_data', true );
	}
	check( false === strpos( $all, 'Inventado' ) && false === strpos( $all, '"widgetType":"testimonial"' ), 'D6: el modelo no puede poner testimonios' );
	$est = Digitalisimo_AI_Site_Builder::estimate( $P::get() );
	check( 1 === $est['calls'] && $est['usd'] > 0 && $est['usd'] < 0.05 && $est['output'] <= Digitalisimo_AI_Site_Texts::MAX_TOKENS, 'D6: el costo antes de crear sigue siendo una consulta de centavos (' . $est['usd'] . ' US$, ' . $est['output'] . ' tokens de salida)' );

	/* ---------------- D7: logo, testimonios y equipo de la persona ---------------- */
	$r    = $build( array_merge( $base, array( 'testimonials' => "Me atendieron muy bien y a tiempo — Ana López\nSin texto\nMuy amables | Jorge", 'team' => array( array( 'name' => 'Dra. Laura Fe', 'role' => 'Medicina general' ) ) ) ) );
	$head = $widgets( $data( $r['header'] ) );
	$logo_w = array_values( array_filter( $head, function ( $w ) use ( $logo ) { return 'image' === $w['widgetType'] && (int) ( $w['settings']['image']['id'] ?? 0 ) === $logo; } ) );
	check( $logo_w && empty( $logo_w[0]['settings']['hide_mobile'] ) && ! empty( $logo_w[0]['settings']['width_mobile']['size'] ), 'D7: el logo va en el encabezado y también se ve en el teléfono' );
	foreach ( $data( $r['header'] ) as $sec ) {
		if ( false !== strpos( wp_json_encode( $sec ), '"id":' . $logo ) ) {
			check( empty( $sec['settings']['hide_mobile'] ), 'D7: la fila del logo no se oculta en el teléfono' );
		}
	}
	$P2 = $P::get();
	check( array( array( 'text' => 'Me atendieron muy bien y a tiempo', 'name' => 'Ana López' ), array( 'text' => 'Muy amables', 'name' => 'Jorge' ) ) === $P2['testimonials'] && 'Dra. Laura Fe' === $P2['team'][0]['name'], 'D7: testimonios y equipo sólo con lo que escribió la persona (una línea sin nombre no entra)' );
	$all = '';
	foreach ( $r['pages'] as $id ) {
		$all .= get_post_meta( $id, '_elementor_data', true );
	}
	check( false !== strpos( $all, '"widgetType":"testimonial"' ) && false !== strpos( $all, 'Ana L' ) && false !== strpos( $all, 'Dra. Laura Fe' ), 'D7: con testimonios y equipo, el sitio los muestra (' . implode( ' | ', $names( $data( $r['pages']['inicio'] ) ) ) . ' · ' . wp_json_encode( $P::get()['testimonials'] ) . ')' );

	/* ---------------- D8: recetas por giro ---------------- */
	$homes = array();
	foreach ( array_keys( $P::giros() ) as $giro ) {
		$r = $build( array_merge( $base, array( 'giro' => $giro, 'name' => 'Negocio ' . $giro, 'offers' => array( 'Uno', 'Dos', 'Tres' ), 'pages' => array() ) ) );
		foreach ( $r['pages'] as $key => $id ) {
			$n = count( $data( $id ) );
			check( $n >= $D::min_sections( $key ), "D8: «{$giro}» · «{$key}» completa ({$n} secciones)" );
		}
		$used = $site_photos( $r );
		check( count( $used ) === count( array_unique( $used ) ), "D8: «{$giro}» sin fotos repetidas" );
		$homes[ $D::family( $P::get() ) ] = implode( ',', array_map( function ( $n ) { return preg_replace( '/\s.*$/', '', $n ); }, $names( $data( $r['pages']['inicio'] ) ) ) );
	}
	check( count( $homes ) >= 10 && count( array_unique( $homes ) ) >= 8, 'D8: cada familia de giros arma su portada con otras secciones (' . count( array_unique( $homes ) ) . ' de ' . count( $homes ) . ')' );
	$tienda = $build( array_merge( $base, array( 'giro' => 'ropa', 'name' => 'Moda Luna', 'offers' => array( 'Blusas', 'Vestidos' ), 'pages' => array() ) ) );
	check( isset( $tienda['pages']['tienda'] ) && false !== strpos( get_post_meta( $tienda['pages']['tienda'], '_elementor_data', true ), 'Blusas' ), 'D8: una tienda sin WooCommerce muestra lo que vende (sin productos de muestra)' );


	/* ---------------- D9: tipos de sitio, subtipos y su tipo para Google ---------------- */
	$cases = array(
		'restaurante'   => array( 'empresa', 'Organization', 'Restaurant' ),
		'independiente' => array( 'personal', 'Person', null ),
		'blog'          => array( 'personal', 'Person', null ),
		'portafolio'    => array( 'personal', 'Person', null ),
		'conferencista' => array( 'personal', 'Person', null ),
		'ong'           => array( 'institucion', 'NGO', null ),
		'escuela'       => array( 'institucion', 'EducationalOrganization', null ),
		'entidad'       => array( 'institucion', 'GovernmentOrganization', null ),
	);
	foreach ( $cases as $giro => $want ) {
		$GLOBALS['options']['digitalisimo_integrations_options'] = array();
		unset( $GLOBALS['options']['digitalisimo_ai_site_profile_seo'] );
		$r = $build( array_merge( $base, array( 'giro' => $giro, 'name' => 'Caso ' . $giro, 'offers' => array( 'Uno', 'Dos', 'Tres' ), 'impact' => "120 — familias apoyadas\n8 — programas", 'donate_url' => 'https://pagos.example.org/donar', 'achievements' => "Conferencia en Monterrey 2025\nLibro publicado" ) ) );
		check( $want[0] === $P::clase( $P::get() ), "D9: «{$giro}» es de tipo {$want[0]}" );
		foreach ( $r['pages'] as $key => $id ) {
			list( $min, $max ) = $D::size( $key, $P::get() );
			$n = count( $data( $id ) );
			check( $n >= $min && $n <= $max, "D9: «{$giro}» · «{$key}» con {$n} secciones (de {$min} a {$max})" );
		}
		Digitalisimo_AI_Site_Builder::publish();
		$seo = $GLOBALS['options']['digitalisimo_integrations_options'];
		check( $want[1] === ( $seo['seo_organization_type'] ?? '' ), "D9: «{$giro}» se declara ante Google como {$want[1]} (" . ( $seo['seo_organization_type'] ?? '' ) . ')' );
		if ( $want[2] ) {
			check( $want[2] === $seo['seo_local_type'], "D9: «{$giro}» como negocio local {$want[2]}" );
		}
		$home = implode( ',', $names( $data( $r['pages']['inicio'] ) ) );
		if ( 'personal' === $want[0] && 'blog' !== $giro ) {
			check( false !== strpos( $home, 'dsw-trayectoria' ), "D9: «{$giro}» lleva su trayectoria" );
		}
		if ( 'ong' === $giro ) {
			check( false !== strpos( $home, 'dsw-impacto' ) && false !== strpos( $home, 'dsw-donar' ) && false === strpos( $home, 'dsw-oferta' ), 'D9: la ONG lleva su impacto y cómo donar, sin oferta de venta' );
		}
		if ( 'entidad' === $giro ) {
			check( isset( $r['pages']['tramites'], $r['pages']['transparencia'], $r['pages']['noticias'], $r['pages']['convocatorias'] ) && false !== strpos( $home, 'dsw-accesos' ), 'D9: la entidad pública lleva trámites, transparencia, noticias, convocatorias y accesos rápidos' );
			$all = '';
			foreach ( $r['pages'] as $id ) {
				$all .= get_post_meta( $id, '_elementor_data', true );
			}
			check( false === strpos( $all, 'dsw-oferta' ) && false === strpos( $all, 'dsw-garantia' ) && false === strpos( $all, '"autoplay":"yes"' ) && 'grande' === $D::style( $P::get() )['scale'], 'D9: entidad pública sin venta ni carruseles automáticos y con letra grande' );
		}
	}
	$shop = $build( array_merge( $base, array( 'giro' => 'tienda', 'clase' => 'empresa', 'sells_online' => 1, 'name' => 'Abarrotes Luz', 'offers' => array( 'Despensa', 'Limpieza' ), 'pages' => array() ) ) );
	check( 'store' === $P::site_type( $P::get() ) && isset( $shop['pages']['tienda'] ), 'D9: «Empresa» que vende en línea sale con tienda' );

	/* ---------------- D10: qué tan completo (nivel) y «Ampliar sitio web» ---------------- */
	$counts = array();
	foreach ( array( 'esencial', 'completo', 'detallado' ) as $lvl ) {
		$r = $build( array_merge( $base, array( 'nivel' => $lvl, 'pages' => array() ) ) );
		$counts[ $lvl ] = count( $r['pages'] );
		foreach ( $r['pages'] as $key => $id ) {
			list( $min, $max ) = $D::size( $key, $P::get() );
			$n = count( $data( $id ) );
			check( $n >= $min && $n <= $max, "D10: «{$lvl}» · «{$key}»: {$n} secciones (de {$min} a {$max})" );
		}
		if ( 'detallado' === $lvl ) {
			check( isset( $r['pages']['servicio-1'], $r['pages']['politicas'] ) && 3 === count( $r['posts'] ?? array() ) && 'draft' === get_post( $r['posts'][0] )->post_status, 'D10: «Detallado» lleva una página por servicio, el aviso de privacidad y 3 artículos del blog en borrador' );
		}
	}
	check( $counts['esencial'] >= 4 && $counts['esencial'] <= 5 && $counts['completo'] >= 6 && $counts['completo'] <= 9 && $counts['detallado'] >= 10 && $counts['detallado'] <= 14, 'D10: páginas por nivel (' . wp_json_encode( $counts ) . ')' );
	$r       = $build( array_merge( $base, array( 'nivel' => 'esencial', 'pages' => array() ) ) );
	$GLOBALS['meta'][ $r['pages']['nosotros'] ]['_elementor_data'] = '[{"id":"mano","elType":"container","elements":[]}]';
	$before  = count( $data( $r['pages']['servicios'] ) );
	$est     = Digitalisimo_AI_Site_Builder::summary()['expand'];
	check( 'completo' === $est['level'] && isset( $est['text'] ), 'D10: «Ampliar sitio web» dice a qué nivel sube y su costo antes' );
	$out = Digitalisimo_AI_Site_Wizard::ability_edit( array( 'action' => 'expand' ) );
	$r   = Digitalisimo_AI_Site_Builder::get();
	check( ! is_wp_error( $out ) && 'completo' === $P::level( $P::get() ) && isset( $r['pages']['preguntas'] ) && count( $data( $r['pages']['servicios'] ) ) > $before, 'D10: «Ampliar sitio web» agrega páginas y secciones' );
	check( '[{"id":"mano","elType":"container","elements":[]}]' === get_post_meta( $r['pages']['nosotros'], '_elementor_data', true ), 'D10: sin pisar lo editado a mano' );
	Digitalisimo_AI_Site_Wizard::ability_edit( array( 'action' => 'expand', 'page' => 'servicios' ) );
	check( 'detallado' === $P::level( $P::get(), 'servicios' ) && 'completo' === $P::level( $P::get() ), 'D10: «haz Servicios más detallada» sube sólo esa página' );

	/* ---------------- D11: checklist de página de venta (lección 11 y el orden del cerebro) ---------------- */
	$r     = $build( array_merge( $base, array( 'pages' => array(), 'guarantee' => 'Si algo no te queda claro, te lo explicamos otra vez sin costo.', 'testimonials' => 'Me atendieron muy bien — Ana López' ) ) );
	$cta   = Digitalisimo_AI_Site_Layout::cta( $P::get(), '', array() )['url'];
	foreach ( array( 'inicio', 'servicios' ) as $key ) {
		$d    = $data( $r['pages'][ $key ] );
		$kind = array_map( function ( $n ) { return preg_replace( '/^dsw-(\S+).*$/', '$1', $n ); }, $names( $d ) );
		foreach ( array( 'servicios', 'proceso', 'oferta', 'garantia', 'faq', 'testimonios' ) as $need ) {
			check( in_array( $need, $kind, true ), "D11: «{$key}» como página de venta lleva «{$need}» (" . implode( ',', $kind ) . ')' );
		}
		$rank = array_flip( $D::ORDER );
		$pos  = array_map( function ( $k ) use ( $rank ) { return $rank[ $k ] ?? 90; }, $kind );
		$sorted = $pos;
		sort( $sorted );
		check( $pos === $sorted, "D11: «{$key}» respeta el orden de una página de venta" );
		$buttons = array_values( array_filter( $widgets( $d ), function ( $w ) { return 'button' === $w['widgetType']; } ) );
		$main    = array_filter( $buttons, function ( $w ) use ( $cta ) { return $cta === ( $w['settings']['link']['url'] ?? '' ); } );
		check( count( $main ) >= 3, "D11: «{$key}» repite el llamado a la acción (" . count( $main ) . ')' );
		foreach ( $buttons as $b ) {
			$url  = (string) ( $b['settings']['link']['url'] ?? '' );
			$text = (string) $b['settings']['text'];
			check( '' !== $url && '#' !== $url, "D11: el botón «{$text}» lleva a algún lado" );
			check( 0 !== strpos( $url, 'http' ) || 0 === strpos( $url, home_url( '/' ) ) || 'on' === $b['settings']['link']['is_external'], "D11: «{$text}» abre aparte cuando sale del sitio" );
			check( ! preg_match( '/^quiero\b.*\btus?\b/iu', $text ), "D11: «{$text}» en una sola persona" );
		}
		$heads = $widgets( $d );
		for ( $i = 0; $i + 1 < count( $heads ); $i++ ) {
			if ( 'heading' === $heads[ $i ]['widgetType'] && 'text-editor' === $heads[ $i + 1 ]['widgetType'] ) {
				check( ! Digitalisimo_AI_Site_Texts::repeats( $heads[ $i ]['settings']['title'], wp_strip_all_tags( $heads[ $i + 1 ]['settings']['editor'] ) ), "D11: el texto bajo «{$heads[ $i ]['settings']['title']}» no lo repite" );
			}
		}
	}
	// El orden es el de la plantilla «venta completa» del kit de ventas de Elements (se reutiliza, no se duplica).
	$manifest = dirname( __DIR__ ) . '/digitalisimo-elements/modules/digitalisimo-sales/templates/manifest.json';
	if ( is_readable( $manifest ) ) {
		$blocks = array_map( function ( $b ) { return (string) ( $b['title'] ?? $b['name'] ?? '' ); }, json_decode( (string) file_get_contents( $manifest ), true )['templates'][0]['blocks'] );
		$map    = array( 'La portada: la promesa' => 'hero', 'Quién está detrás, corto' => 'about', '¿Te imaginas…?' => 'beneficios', 'Funciona para gente como tú' => 'testimonios', 'Qué es' => 'servicios', 'Temario' => 'proceso', 'La oferta' => 'oferta', 'Garantía y actualización' => 'garantia', 'Preguntas frecuentes' => 'faq', 'WhatsApp con una cara' => 'contacto', 'Cierre' => 'cta' );
		$seq    = array();
		foreach ( $blocks as $title ) {
			if ( isset( $map[ $title ] ) ) {
				$seq[] = array_search( $map[ $title ], $D::ORDER, true );
			}
		}
		$sorted = $seq;
		sort( $sorted );
		check( count( $seq ) >= 10 && $seq === $sorted, 'D11: el orden de las secciones es el de la plantilla «venta completa» del kit de ventas' );
	}

	/* ---------------- D12: logos nunca como fotos ---------------- */
	$lg1 = $img( 'daniel-butanda-logo-horizontal-light' );
	$lg2 = $img( 'daniel-butanda-logo-horizontal-dark' );
	$ic1 = $img( 'daniel-butanda-icono-wordpress-dark-512' );
	$r   = $build( array_merge( $base, array( 'logo' => $lg2, 'images' => array( $lg1, $lg2, $ic1 ), 'logos' => array() ) ) );
	$pp  = $P::get();
	check( array() === $pp['images'] && in_array( $lg1, $pp['found_logos'], true ) && in_array( $ic1, $pp['found_logos'], true ), 'D12: logos e íconos subidos como fotos se apartan (caso de danielbutanda.com)' );
	check( array() === $site_photos( $r ), 'D12: con sólo logos, ninguna sección lleva un logo ni un ícono' );
	$r = $build( array_merge( $base, array( 'logo' => $lg2, 'images' => array_merge( array( $lg1 ), array_slice( $fotos, 0, 3 ) ) ) ) );
	$used = $site_photos( $r );
	check( ! in_array( $lg1, $used, true ) && 3 === count( $used ) && 3 === count( array_unique( $used ) ), 'D12: con logos y fotos, sólo las fotos van en secciones y ninguna se repite' );

	/* ---------------- D13: Google Maps ---------------- */
	$GLOBALS['redirects'] = array( 'https://maps.app.goo.gl/AbC123' => 'https://www.google.com/maps/place/Cl%C3%ADnica+Santa+Fe/@25.5428,-103.4068,17z/data=!3d25.5428!4d-103.4068' );
	check( '' === $P::maps_url( 'http://maps.app.goo.gl/x' ) && '' === $P::maps_url( 'https://evil.example/maps' ) && '' === $P::maps_url( 'https://www.google.com/search?q=x' ) && '' !== $P::maps_url( 'https://share.google/abc' ), 'D13: sólo https y de Google Maps' );
	$r = $build( array_merge( $base, array( 'maps_url' => 'https://maps.app.goo.gl/AbC123' ) ) );
	check( '25.5428,-103.4068' === $P::get()['maps_place'], 'D13: el enlace corto se resuelve una vez (redirecciones simuladas) a sus coordenadas (' . $P::get()['maps_place'] . ')' );
	$all = '';
	foreach ( $r['pages'] as $id ) {
		$all .= get_post_meta( $id, '_elementor_data', true );
	}
	check( false !== strpos( $all, '"address":"25.5428,-103.4068"' ) && false !== strpos( $all, 'mo llegar' ) && false !== strpos( get_post_meta( $r['footer'], '_elementor_data', true ), 'fa-map-marker-alt' ), 'D13: el mapa muestra su ficha, con «Cómo llegar» y el ícono de Maps en el pie' );
	$GLOBALS['options']['digitalisimo_integrations_options'] = array();
	unset( $GLOBALS['options']['digitalisimo_ai_site_profile_seo'] );
	Digitalisimo_AI_Site_Builder::publish();
	check( 'https://maps.app.goo.gl/AbC123' === ( $GLOBALS['options']['digitalisimo_integrations_options']['seo_social_profiles']['google_business'] ?? '' ), 'D13: en SEO, como perfil de Google Business' );

	/* ---------------- D14: nombre, descripción y sin logo ---------------- */
	$GLOBALS['options']['site_icon'] = 0;
	$r = $build( array_merge( $base, array( 'logo' => 0, 'logos' => array(), 'site_name' => 'Santa Fe Salud', 'tagline' => 'Consulta médica familiar en Torreón' ) ) );
	$hd = get_post_meta( $r['header'], '_elementor_data', true );
	check( false !== strpos( $hd, 'Santa Fe Salud' ) && false !== strpos( $hd, 'dsw-wordmark' ) && false === strpos( $hd, '"hide_mobile"' . ':"hidden-mobile","title":"Santa' ), 'D14: sin logo, el encabezado lleva el nombre del sitio como logotipo (también en el teléfono)' );
	Digitalisimo_AI_Site_Builder::publish();
	check( 'Santa Fe Salud' === $GLOBALS['options']['blogname'] && 'Consulta médica familiar en Torreón' === $GLOBALS['options']['blogdescription'], 'D14: el nombre y la descripción del sitio quedan en Ajustes generales' );


	/* ---------------- D15: revisión W2-1 (H1–H9) ---------------- */
	if ( ! class_exists( 'Digi_Req', false ) ) {
		eval( 'class Digi_Req extends WP_REST_Request { private $json; public function __construct( array $json ) { parent::__construct( $json ); $this->json = $json; } public function get_json_params() { return $this->json; } }' ); // phpcs:ignore
	}
	// H1: publicar una página después de «Volver al diseño anterior» no vuelve a poner el diseño nuevo.
	$r = $build( $base );
	Digitalisimo_AI_Site_Builder::publish();
	Digitalisimo_AI_Site_Wizard::ability_edit( array( 'action' => 'revert' ) );
	Digitalisimo_AI_Site_Wizard::ability_edit( array( 'action' => 'add_page', 'page' => 'precios', 'texts' => array( 'titulo' => 'Precios' ) ) );
	$r   = Digitalisimo_AI_Site_Builder::get();
	Digitalisimo_AI_Site_Wizard::ability_publish( array( 'pages' => array( $r['pages']['precios'] ) ) );
	$r   = Digitalisimo_AI_Site_Builder::get();
	check( $oldkit === $GLOBALS['options']['elementor_active_kit'] && 'draft' === get_post( $r['header'] )->post_status && 'publish' === get_post( $r['pages']['precios'] )->post_status, 'D15 (H1): publicar una página tras volver al diseño anterior no reactiva el kit, el encabezado ni el pie nuevos' );
	$card = Digitalisimo_AI_Site_Wizard::card( array(), Digitalisimo_AI_Site_Wizard::PUBLISH, array( 'design' => true ) );
	check( false !== strpos( $card['text'], 'diseño nuevo' ), 'D15 (H1): volver al diseño nuevo es explícito y la tarjeta lo dice (' . $card['text'] . ')' );
	Digitalisimo_AI_Site_Wizard::ability_publish( array( 'design' => true ) );
	check( Digitalisimo_AI_Site_Builder::get()['kit'] === $GLOBALS['options']['elementor_active_kit'], 'D15 (H1): con la petición explícita, el diseño nuevo vuelve' );

	// H2: ampliar un sitio publicado no mete borradores al menú en vivo ni cambia lo publicado hasta publicar.
	$r = $build( array_merge( $base, array( 'giro' => 'restaurante', 'nivel' => 'esencial', 'pages' => array(), 'images' => $fotos ) ) );
	Digitalisimo_AI_Site_Builder::publish();
	$r       = Digitalisimo_AI_Site_Builder::get();
	$home0   = get_post_meta( $r['pages']['inicio'], '_elementor_data', true );
	$head0   = get_post_meta( $r['header'], '_elementor_data', true );
	$alloc0  = $r['alloc'];
	$out     = Digitalisimo_AI_Site_Wizard::ability_edit( array( 'action' => 'expand' ) );
	$r       = Digitalisimo_AI_Site_Builder::get();
	$alloc1  = $r['alloc'];
	$drafts  = array_filter( menu_ids( $r['menu'] ), function ( $id ) { return 'publish' !== get_post_status( $id ); } );
	check( ! is_wp_error( $out ) && isset( $r['pages']['galeria'] ) && 'draft' === get_post_status( $r['pages']['galeria'] ) && ! $drafts, 'D15 (H2): ampliar un sitio publicado deja lo nuevo en borrador y fuera del menú en vivo (' . count( $drafts ) . ' borradores en el menú)' );
	check( $home0 === get_post_meta( $r['pages']['inicio'], '_elementor_data', true ) && $head0 === get_post_meta( $r['header'], '_elementor_data', true ), 'D15 (H2): Inicio y el encabezado publicados no cambian hasta publicar' );
	$gal = $photos( $data( $r['pages']['galeria'] ), array() );
	check( count( $gal ) >= 2, 'D15 (H5): la galería nueva recibe las fotos libres al ampliar (' . count( $gal ) . ')' );
	Digitalisimo_AI_Site_Builder::publish();
	$r = Digitalisimo_AI_Site_Builder::get();
	check( 'publish' === get_post_status( $r['pages']['galeria'] ) && in_array( $r['pages']['galeria'], menu_ids( $r['menu'] ), true ) && $home0 !== get_post_meta( $r['pages']['inicio'], '_elementor_data', true ), 'D15 (H2): al publicar, lo nuevo entra al menú e Inicio se pone al día' );
	$used = $site_photos( $r );
	$per = array();
	foreach ( $r['pages'] as $k => $id ) {
		$per[ $k ] = $photos( $data( $id ), array( $logo ) );
	}
	check( count( $used ) === count( array_unique( $used ) ), 'D15 (H5): tras ampliar y publicar, ninguna foto se repite (' . wp_json_encode( $per ) . ' · antes ' . wp_json_encode( $alloc0 ) . ' · al ampliar ' . wp_json_encode( $alloc1 ) . ' · al publicar ' . wp_json_encode( $r['alloc'] ) . ')' );

	// H3: sólo dominios de Google de verdad.
	foreach ( array( 'https://google.evil.com/maps/x', 'https://www.google.com.attacker.io/maps/x', 'https://maps.google.phish.net/x', 'https://google.co.evil.io/maps' ) as $bad ) {
		check( '' === $P::maps_url( $bad ), "D15 (H3): «{$bad}» no se acepta" );
	}
	check( '' !== $P::maps_url( 'https://www.google.com.mx/maps/place/x' ) && '' !== $P::maps_url( 'https://maps.google.com/?q=x' ) && '' !== $P::maps_url( 'https://goo.gl/maps/abc' ), 'D15 (H3): los de Google sí' );
	$sv = $P::sanitize( array( 'social' => array( 'google_business' => 'https://google.evil.com/x' ) ) );
	check( empty( $sv['social']['google_business'] ), 'D15 (H3): tampoco como perfil de Google Business' );

	// H4: el kit nuevo conserva lo que no es del diseño (colores y letras propios, cortes del teléfono).
	$GLOBALS['meta'][ $oldkit ]['_elementor_page_settings'] = array_merge( $oldset, array( 'custom_colors' => array( array( '_id' => 'abc123', 'title' => 'Mío', 'color' => '#123456' ) ), 'custom_typography' => array( array( '_id' => 't1', 'title' => 'Mía', 'typography_font_family' => 'Lora' ) ), 'viewport_md' => 800 ) );
	$keep_old = $GLOBALS['meta'][ $oldkit ]['_elementor_page_settings'];
	$r  = $build( $base );
	$ks = get_post_meta( $r['kit'], '_elementor_page_settings', true );
	check( in_array( 'abc123', array_column( $ks['custom_colors'], '_id' ), true ) && in_array( 't1', array_column( $ks['custom_typography'], '_id' ), true ) && 800 === (int) $ks['viewport_md'] && '#0F7C8C' === $ks['system_colors'][0]['color'], 'D15 (H4): el kit nuevo parte del anterior y sólo cambia lo del diseño' );
	check( $keep_old === get_post_meta( $oldkit, '_elementor_page_settings', true ), 'D15 (H4): y el anterior sigue igual' );
	$GLOBALS['meta'][ $oldkit ]['_elementor_page_settings'] = $oldset;

	// H6: una foto con «logo» en el nombre no se vuelve el logo; sin logo, nada detectado se promueve.
	$jpg = wp_insert_post( array( 'post_type' => 'attachment', 'post_mime_type' => 'image/jpeg', 'post_title' => 'fachada-con-logo', 'post_status' => 'inherit' ) );
	$ico = wp_insert_post( array( 'post_type' => 'attachment', 'post_mime_type' => 'image/png', 'post_title' => 'edificio-iconico', 'post_status' => 'inherit' ) );
	$pl  = wp_insert_post( array( 'post_type' => 'attachment', 'post_mime_type' => 'image/png', 'post_title' => 'logo-blanco', 'post_status' => 'inherit' ) );
	$sv  = $P::sanitize( array( 'logo' => 0, 'images' => array( $jpg, $ico, $pl ) ) );
	check( in_array( $jpg, $sv['images'], true ) && in_array( $ico, $sv['images'], true ) && in_array( $pl, $sv['found_logos'], true ) && 0 === $sv['logo'], 'D15 (H6): una foto JPG o «icónica» sigue siendo foto; un PNG «logo-…» pasa a logos sin volverse el logo del sitio' );

	// H7: volver atrás sin kit anterior lo dice.
	unset( $GLOBALS['options']['elementor_active_kit'] );
	foreach ( array( 'digitalisimo_ai_site_build', 'digitalisimo_ai_site_profile', 'digitalisimo_ai_site_design_active' ) as $o ) {
		unset( $GLOBALS['options'][ $o ] );
	}
	$P::save( $base );
	Digitalisimo_AI_Site_Builder::run_all( false );
	Digitalisimo_AI_Site_Builder::publish();
	$back = Digitalisimo_AI_Site_Builder::revert_design();
	check( ! is_wp_error( $back ) && false !== strpos( $back['note'], 'no tenía' ), 'D15 (H7): sin kit anterior, dice que los colores y la letra se quedan (' . ( is_wp_error( $back ) ? $back->get_error_message() : $back['note'] ) . ')' );
	$GLOBALS['options']['elementor_active_kit'] = $oldkit;

	// H8: «Ver otro diseño» conserva las fotos elegidas a mano.
	$r = $build( $base );
	Digitalisimo_AI_Site_Wizard::ability_edit( array( 'action' => 'image', 'page' => 'inicio', 'slot' => 'portada', 'image_id' => $base['images'][5] ) );
	Digitalisimo_AI_Site_Wizard::ability_edit( array( 'action' => 'redesign' ) );
	$r = Digitalisimo_AI_Site_Builder::get();
	check( $base['images'][5] === (int) ( $r['images']['inicio']['portada'] ?? 0 ), 'D15 (H8): «Ver otro diseño» conserva la foto que la persona eligió' );

	// H9: «Sobre mí» en un sitio personal; el nivel no cambia sin ampliar ya publicado; el aviso de Maps no se pierde.
	$r = $build( array_merge( $base, array( 'clase' => 'personal', 'giro' => 'independiente', 'name' => 'Laura Fe', 'pages' => array() ) ) );
	check( 'Sobre mí' === get_post( $r['pages']['nosotros'] )->post_title, 'D15 (H9): en un sitio personal la página se llama «Sobre mí»' );
	Digitalisimo_AI_Site_Builder::publish();
	$st = Digitalisimo_AI_Site_Wizard::rest_profile( new Digi_Req( array( 'profile' => array( 'nivel' => 'detallado', 'maps_url' => 'https://google.evil.com/maps' ) ) ) );
	$st = is_object( $st ) && method_exists( $st, 'get_data' ) ? $st->get_data() : (array) $st;
	check( 'completo' === $P::level( $P::get() ) && false !== strpos( (string) ( $st['notice'] ?? '' ), 'Ampliar sitio web' ) && false !== strpos( (string) ( $st['notice'] ?? '' ), 'Google Maps' ), 'D15 (H9): ya publicado, cambiar el nivel ofrece «Ampliar sitio web» y el aviso de Maps se conserva (' . ( $st['notice'] ?? '' ) . ')' );


	/* ---------------- D16: revisión 2 (N1–N6) ---------------- */
	// N1: ampliar un sitio publicado con las páginas marcadas a mano (sin páginas nuevas) deja algo que publicar.
	$r = $build( array_merge( $base, array( 'nivel' => 'esencial', 'pages' => array( 'servicios', 'contacto' ) ) ) );
	Digitalisimo_AI_Site_Builder::publish();
	$before = count( $data( $r['pages']['inicio'] ) );
	Digitalisimo_AI_Site_Wizard::ability_edit( array( 'action' => 'expand' ) );
	$sum = Digitalisimo_AI_Site_Builder::summary();
	check( $sum['pending'] > 0 && ! empty( $sum['can_publish'] ), 'D16 (N1): ampliar sin páginas nuevas deja «Publicar» a la vista (pendientes ' . $sum['pending'] . ')' );
	Digitalisimo_AI_Site_Wizard::ability_publish( array( 'pages' => array( $r['pages']['servicios'] ) ) );
	$r = Digitalisimo_AI_Site_Builder::get();
	check( empty( $r['pending'] ) && count( $data( $r['pages']['inicio'] ) ) > $before, 'D16 (N1): publicar (también sólo algunas páginas) aplica lo pendiente' );
	// N2: el kit nuevo no hereda globales, nombre, logo ni CSS del anterior que pisen el diseño.
	$GLOBALS['meta'][ $oldkit ]['_elementor_page_settings'] = array_merge( $oldset, array( '__globals__' => array( 'body_color' => 'globals/colors?id=viejo', 'button_background_color' => 'globals/colors?id=viejo', 'mi_control' => 'globals/colors?id=mio' ), 'site_name' => 'Sitio viejo', 'site_logo' => array( 'id' => 9 ), 'custom_css' => 'body{color:red}' ) );
	$r  = $build( $base );
	$ks = get_post_meta( $r['kit'], '_elementor_page_settings', true );
	check( empty( $ks['__globals__']['body_color'] ) && empty( $ks['__globals__']['button_background_color'] ) && 'globals/colors?id=mio' === ( $ks['__globals__']['mi_control'] ?? '' ) && ! isset( $ks['site_name'] ) && ! isset( $ks['site_logo'] ) && ! isset( $ks['custom_css'] ), 'D16 (N2): el kit nuevo no hereda globales que pisen el diseño, ni nombre, logo ni CSS del anterior' );
	$GLOBALS['meta'][ $oldkit ]['_elementor_page_settings'] = $oldset;
	// N4: volver a crear respeta la foto elegida a mano sin repetirla.
	$r = $build( $base );
	Digitalisimo_AI_Site_Wizard::ability_edit( array( 'action' => 'image', 'page' => 'inicio', 'slot' => 'portada', 'image_id' => $base['images'][4] ) );
	Digitalisimo_AI_Site_Builder::run_all( false );
	$used = $site_photos( Digitalisimo_AI_Site_Builder::get() );
	check( count( $used ) === count( array_unique( $used ) ), 'D16 (N4): volver a crear con una foto elegida a mano no la repite (' . implode( ',', $used ) . ')' );
	// N5: un logo detectado entre las fotos nunca se usa como logo.
	$found = wp_insert_post( array( 'post_type' => 'attachment', 'post_mime_type' => 'image/png', 'post_title' => 'logo-detectado', 'post_status' => 'inherit' ) );
	$sv    = $P::sanitize( array_merge( $base, array( 'logo' => $logo, 'images' => array( $found ) ) ) );
	check( ! in_array( $found, $sv['images'], true ) && ! in_array( $found, $sv['logos'], true ) && $logo === $P::logo_for( $sv, '#14181F' )['id'], 'D16 (N5): lo detectado entre las fotos no va en secciones ni se elige como logo' );
	// N6: «Sobre mí» también en el pie y en los botones de Inicio.
	$r = $build( array_merge( $base, array( 'clase' => 'personal', 'giro' => 'independiente', 'name' => 'Laura Fe', 'pages' => array() ) ) );
	$all = get_post_meta( $r['footer'], '_elementor_data', true ) . get_post_meta( $r['pages']['inicio'], '_elementor_data', true );
	check( false === strpos( $all, 'Conócenos' ) && false === strpos( $all, 'Conócenos' ), 'D16 (N6): un sitio personal no dice «Conócenos» en el pie ni en los botones' );
	$card = Digitalisimo_AI_Site_Wizard::card( array(), Digitalisimo_AI_Site_Wizard::EDIT, array( 'action' => 'text', 'page' => 'nosotros', 'field' => 'titulo', 'value' => 'x' ) );
	check( false !== strpos( $card['text'], 'Sobre mí' ), 'D16 (N6): la tarjeta del Asistente también dice «Sobre mí» (' . $card['text'] . ')' );

	// Esencial con muchas fotos: ninguna se queda fuera (la galería de Inicio entra aunque sea la quinta sección).
	$r    = $build( array_merge( $base, array( 'nivel' => 'esencial', 'pages' => array(), 'images' => $fotos ) ) );
	$used = $site_photos( $r );
	check( array() === array_values( array_diff( $fotos, $used ) ) && count( $used ) === count( array_unique( $used ) ), 'D16: «Esencial» con 7 fotos las usa todas sin repetir (sin usar: ' . implode( ',', array_diff( $fotos, $used ) ) . ')' );

	// Lo que sólo se vio en las capturas: el degradado no toma colores globales y el contador arrancaba en 0.
	$r    = $build( array_merge( $base, array( 'images' => array() ) ) );
	$secs = $data( $r['pages']['inicio'] );
	// El degradado: Elementor sólo escribe su CSS con «gradient_type» y sus paradas; además, debajo, el fondo oscuro liso
	// de la paleta (si el degradado no se pinta, el texto claro se sigue leyendo). Visto en Chrome: banda blanca a 1:1.
	$grad = array_values( array_filter( $secs, function ( $s ) { return 'gradient' === ( $s['settings']['background_overlay_background'] ?? '' ); } ) );
	$g    = $grad ? $grad[0]['settings'] : array();
	check( $grad && 'classic' === ( $g['background_background'] ?? '' ) && 'globals/colors?id=digi_dark' === ( $g['__globals__']['background_color'] ?? '' ) && 'linear' === ( $g['background_overlay_gradient_type'] ?? '' ) && isset( $g['background_overlay_color_stop']['size'], $g['background_overlay_color_b_stop']['size'] ) && preg_match( '/^#[0-9A-F]{6}$/i', (string) ( $g['background_overlay_color'] ?? '' ) ), 'D16: las bandas de marca llevan el fondo oscuro liso y el degradado encima, con su tipo y sus paradas' );
	$all_gradients = array();
	array_walk_recursive( $secs, function ( $v, $k ) use ( &$all_gradients ) { if ( 'background_background' === $k && 'gradient' === $v ) { $all_gradients[] = $v; } } );
	check( ! $all_gradients, 'D16: ningún fondo depende sólo de un degradado' );
	$cnt = array_values( array_filter( $widgets( $secs ), function ( $w ) { return 'counter' === $w['widgetType']; } ) );
	check( $cnt && $cnt[0]['settings']['starting_number'] === $cnt[0]['settings']['ending_number'], 'D16: las cifras se ven con su valor (sin arrancar en 0)' );

	echo "OK: {$checks} comprobaciones del diseño de «Crear mi sitio»\n";
}
