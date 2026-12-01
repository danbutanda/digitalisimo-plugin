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
	foreach ( array( 'profile', 'texts', 'design', 'sections', 'layout', 'builder', 'wizard' ) as $part ) {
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

	$D = 'Digitalisimo_AI_Site_Design';
	$L = 'Digitalisimo_AI_Site_Layout';

	$img = function ( $name ) {
		return wp_insert_post( array( 'post_type' => 'attachment', 'post_mime_type' => 'image/png', 'post_title' => $name, 'post_status' => 'inherit' ) );
	};
	// El diseño DIGITALÍSIMO que ya tenía el sitio: su kit activo y su encabezado publicado.
	$oldkit = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Kit DIGITALÍSIMO' ) );
	$oldset = array( 'system_colors' => array( array( '_id' => 'primary', 'title' => 'Primario', 'color' => '#6C2BD9' ) ), 'system_typography' => array( array( '_id' => 'primary', 'title' => 'Primario', 'typography_font_family' => 'Raleway' ) ) );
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
	check( false !== strpos( get_post_meta( $r4['pages']['inicio'], '_elementor_data', true ), '"background_background":"gradient"' ) && count( $data( $r4['pages']['inicio'] ) ) >= 6, 'D2: sin fotos, la portada usa degradados de la marca y sigue completa' );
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
	check( $r['kit'] && $r['kit'] !== $oldkit && 'kit' === get_post_meta( $r['kit'], '_elementor_template_type', true ) && 'draft' === get_post( $r['kit'] )->post_status, 'D3: un kit NUEVO para este sitio, en borrador' );
	check( $oldkit === $GLOBALS['options']['elementor_active_kit'] && $oldset === get_post_meta( $oldkit, '_elementor_page_settings', true ), 'D3: el kit que tenía el sitio sigue activo y sin cambios mientras es borrador' );
	$ks  = get_post_meta( $r['kit'], '_elementor_page_settings', true );
	$pal = $D::palette( $P::get() );
	check( '#0F7C8C' === $ks['system_colors'][0]['color'] && in_array( 'digi_light', array_column( $ks['custom_colors'], '_id' ), true ) && '' !== $ks['system_typography'][0]['typography_font_family'], 'D3: el kit nuevo lleva los colores de la marca, los propios (fondo claro, oscuro, botón…) y su letra' );
	check( false === strpos( wp_json_encode( $ks ), 'Raleway' ) && false === strpos( wp_json_encode( $ks ), '#6C2BD9' ), 'D3: nada del diseño anterior en el kit nuevo' );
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
	Digitalisimo_AI_Site_Builder::publish();
	check( Digitalisimo_AI_Site_Builder::get()['kit'] === $GLOBALS['options']['elementor_active_kit'], 'D3: «Publicar todo» otra vez vuelve al diseño nuevo' );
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
	check( $r['kit'] && 'draft' === get_post( $r['kit'] )->post_status, 'D4: el mismo kit nuevo, puesto al día, sigue en borrador' );

	/* ---------------- D5: colores legibles y sólo de la marca ---------------- */
	$neutral = array( '#FFFFFF', '#14181F', '#1F2933', '#E3E5E8', '#FAF7F2', '#F3F6FA', '#F5F5F3' );
	foreach ( array( array( '#FFD400', '#FFE680', '#FFF3B0', '#9A9A9A' ), array( '#0A3D62', '#E63E2B', '#F2A20C', '#1F2933' ), array( '#C0392B', '#F39C12', '#FFFFFF', '#333333' ), array( '#B08D57', '#1C1C1C', '#B08D57', '#1C1C1C' ) ) as $c ) {
		$pal = $D::palette( array_merge( $P::sanitize( $base ), array( 'colors' => array( 'primary' => $c[0], 'secondary' => $c[1], 'accent' => $c[2], 'text' => $c[3] ) ) ) );
		$tag = implode( ',', $c );
		check( $P::contrast( $pal['text'], '#FFFFFF' ) >= 4.5 && $P::contrast( $pal['heading'], '#FFFFFF' ) >= 4.5, "D5 ({$tag}): texto y títulos legibles sobre blanco" );
		// Botón y fondo oscuro llevan texto normal (4,5:1); sobre los colores de la marca sólo van íconos y textos grandes (3:1).
		foreach ( array( 'button' => 4.5, 'dark' => 4.5, 'primary' => 3, 'secondary' => 3, 'accent' => 3 ) as $bg => $min ) {
			$on = $pal[ 'dark' === $bg ? 'on_dark' : 'on_' . $bg ];
			if ( 3 === $min && $P::contrast( '#FFFFFF', $pal[ $bg ] ) < 3 && $P::contrast( '#14181F', $pal[ $bg ] ) < 3 ) {
				continue; // Un color medio que no deja leer nada: nunca se usa de fondo con texto (las bandas usan el oscuro).
			}
			check( $P::contrast( $on, $pal[ $bg ] ) >= $min, "D5 ({$tag}): el texto sobre «{$bg}» se lee (" . round( $P::contrast( $on, $pal[ $bg ] ), 2 ) . ':1)' );
		}
		check( $P::contrast( $pal['button'], '#FFFFFF' ) >= 3, "D5 ({$tag}): el botón se distingue del fondo blanco" );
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

	echo "OK: {$checks} comprobaciones del diseño de «Crear mi sitio»\n";
}
