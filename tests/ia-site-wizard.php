<?php
/**
 * IA Tools · «Crear mi sitio»: el sitio desde cero con el asistente paso a paso (pedido del dueño del 2026-11-30:
 * «poder hacer un sitio de cero con un tipo wizard para cargar la información del negocio básica, imágenes y lo que se
 * desea hacer, súper sencillo, y lo vaya corrigiendo ya creado con el mismo asistente»). Sin WordPress y sin la API
 * real (el modelo es el doble `digitalisimo_ai_assistant_pre_model`):
 *   W1  el perfil se sanea (correo, redes sólo a su dominio, imágenes sólo de la biblioteca, horario, colores) y lo
 *       mínimo es nombre y giro; las páginas sugeridas salen del giro y del tipo de sitio;
 *   W2  los colores del logo salen del archivo (GD) y las paletas usan SÓLO esos colores (y un neutro para el texto);
 *   W3  el costo se estima antes de construir con el precio del modelo fijo, y sin IA se ofrece gratis;
 *   W4  sin IA: todas las páginas en borrador con contenido real (sin lorem), la marca y la huella del Asistente, los
 *       colores y tipografías GLOBALES del kit, el encabezado con el logo y el menú, el pie con el contacto y nada del
 *       sitio entero cambiado todavía (nombre, portada, logo, kit, SEO);
 *   W5  con IA: UNA llamada sin herramientas; lo inventado (años, porcentajes, testimonios), un subtítulo que repite al
 *       título o un botón que no es «Quiero…» se cambian por el texto de base; sin cupo, se construye igual sin IA;
 *   W6  la vista previa de los borradores lleva su encabezado, su pie y sus colores;
 *   W7  «Publicar todo»: páginas, encabezado, pie, menú en sus ubicaciones, portada, nombre, logo, kit, SEO (sin pisar
 *       lo que la persona ya tenía) y la copia de lo anterior;
 *   W8  correcciones sobre lo hecho: sin tarjeta mientras sea borrador sin cambios a mano (salvo lo sustancial:
 *       colores, letra, rediseño…, siempre con tarjeta; tests/ia-site-sustancial.php); sólo cambia la página
 *       tocada; una página nueva entra al menú; lo editado a mano no se pisa; ya publicado, con tarjeta en llano;
 *   W9  el Asistente: instrucciones, contexto con lo creado, las tres funciones en su catálogo y su clase;
 *   W10 permisos: sólo quien administra el sitio, con el nonce propio.
 * Uso: php tests/ia-site-wizard.php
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

	// Imágenes de la biblioteca (y una entrada que no es imagen, y una imagen de otra persona sin permiso no aplica aquí).
	$img = function ( $name, $mime = 'image/png' ) {
		return wp_insert_post( array( 'post_type' => 'attachment', 'post_mime_type' => $mime, 'post_title' => $name, 'post_status' => 'inherit' ) );
	};
	$logo   = $img( 'logo' );
	$fotos  = array( $img( 'fachada' ), $img( 'taller' ), $img( 'equipo' ), $img( 'trabajo' ) );
	$pdf    = $img( 'menu', 'application/pdf' );
	$page0  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Página de ejemplo' ) );

	/* ---------------- W1: el perfil ---------------- */
	check( array( 'el nombre de tu negocio', 'a qué se dedica' ) === $P::missing( $P::get() ), 'W1: lo mínimo es el nombre y el giro' );
	$saved = $P::save(
		array(
			'name'      => '  Plomería <b>Hidalgo</b> ',
			'giro'      => 'hogar',
			'city'      => 'Torreón',
			'region'    => 'Coahuila',
			'country'   => 'MX',
			'address'   => 'Av. Hidalgo 450, Centro',
			'postal'    => '27000',
			'phone'     => '(871) 123-4567',
			'whatsapp'  => '871 765 4321',
			'email'     => 'no-es-correo',
			'hours'     => array( 'mon' => array( 'state' => 'open', 'from' => '09:00', 'to' => '18:00' ), 'tue' => array( 'state' => 'open', 'from' => '09:00', 'to' => '18:00' ), 'sat' => array( 'state' => 'open', 'from' => '9:00', 'to' => '14:00' ), 'sun' => array( 'state' => 'closed' ) ),
			'social'    => array( 'facebook' => 'facebook.com/plomeriahidalgo', 'instagram' => 'https://evil.example/instagram.com', 'tiktok' => 'https://user:pass@tiktok.com/@x' ),
			'logo'      => $logo,
			'images'    => array( $fotos[0], $fotos[1], $pdf, 99999, $fotos[2], $fotos[3] ),
			'offers'    => "Reparación de fugas\nInstalaciones\n\nReparación de fugas\nCalentadores",
			'colors'    => array( 'primary' => '0a3d62', 'accent' => '#F5A', 'text' => 'rojo' ),
			'tone'      => 'nada',
			'site_type' => 'magia',
			'pages'     => array( 'precios', 'inicio', 'xyz' ),
		)
	);
	check( 'Plomería Hidalgo' === $saved['name'], 'W1: el nombre sin HTML ni espacios' );
	check( '' === $saved['email'], 'W1: un correo inválido no se guarda' );
	check( '8711234567' === $saved['phone'] && '8717654321' === $saved['whatsapp'], 'W1: los teléfonos sólo con dígitos' );
	check( array( 'facebook' => 'https://facebook.com/plomeriahidalgo' ) === $saved['social'], 'W1: redes sólo https a su propio dominio, sin usuario ni otro sitio' );
	check( array( $fotos[0], $fotos[1], $fotos[2], $fotos[3] ) === $saved['images'], 'W1: imágenes sólo adjuntos de imagen de la biblioteca (nunca un PDF ni algo inexistente)' );
	check( array( 'Reparación de fugas', 'Instalaciones', 'Calentadores' ) === $saved['offers'], 'W1: lo que ofrece, sin repetidos ni vacíos' );
	check( array( 'primary' => '#0A3D62', 'accent' => '#FF55AA' ) === $saved['colors'], 'W1: colores #RRGGBB (lo demás se descarta)' );
	check( ! isset( $saved['hours']['sat'] ) && 'closed' === $saved['hours']['sun']['state'] && '09:00' === $saved['hours']['mon']['from'], 'W1: el horario en el formato de SEO Local (una hora mal escrita no se guarda)' );
	check( 'cercano' === $saved['tone'] && '' === $saved['site_type'] && array( 'precios' ) === $saved['pages'], 'W1: tono, tipo y páginas sólo de la lista' );
	check( array( 'inicio', 'servicios', 'precios' ) === $P::pages( $saved ), 'W1: con «servicios» por el giro (citas y servicios) e Inicio primero' );
	check( array( 'inicio', 'servicios', 'nosotros', 'galeria', 'preguntas', 'contacto' ) === $P::pages( array_merge( $saved, array( 'pages' => array() ) ) ), 'W1: sin elegir, las páginas sugeridas para el giro con las del nivel «Completo» (el de fábrica)' );
	check( array( 'inicio', 'servicios', 'nosotros', 'contacto' ) === $P::pages( array_merge( $saved, array( 'pages' => array(), 'nivel' => 'esencial' ) ) ), 'W1: «Esencial», lo indispensable' );
	check( array( 'inicio', 'tienda', 'nosotros', 'contacto' ) === $P::pages( array_merge( $saved, array( 'pages' => array( 'nosotros', 'contacto' ), 'site_type' => 'store' ) ) ), 'W1: una tienda lleva la página de tienda' );
	check( array( 'inicio' ) === $P::pages( array_merge( $saved, array( 'site_type' => 'landing' ) ) ), 'W1: una página de venta es una sola página' );
	check( array( 'Lunes y martes: 9:00 a 18:00', 'Domingo: cerrado' ) === $P::hours_lines( $saved['hours'] ), 'W1: el horario en palabras llanas' );
	check( false === ( $GLOBALS['autoload'][ $P::OPTION ] ?? null ), 'W1: el perfil no se carga en cada página' );
	$P::save( array( 'email' => 'hola@plomeriahidalgo.mx', 'pages' => array( 'servicios', 'galeria', 'preguntas', 'contacto' ), 'colors' => array(), 'about' => 'Arreglamos fugas y hacemos instalaciones en casas y negocios de Torreón.' ) );

	/* ---------------- W2: los colores del logo ---------------- */
	if ( function_exists( 'imagecreatetruecolor' ) ) {
		$im = imagecreatetruecolor( 120, 60 );
		imagefill( $im, 0, 0, imagecolorallocate( $im, 255, 255, 255 ) );
		imagefilledrectangle( $im, 0, 0, 59, 59, imagecolorallocate( $im, 0x0A, 0x3D, 0x62 ) );
		imagefilledrectangle( $im, 60, 10, 100, 40, imagecolorallocate( $im, 0xE6, 0x3E, 0x2B ) );
		$file = sys_get_temp_dir() . '/digi-wiz-logo-' . getmypid() . '.png';
		imagepng( $im, $file );
		imagedestroy( $im );
		$GLOBALS['files'][ $logo ] = $file;
		$colors = $P::logo_colors( $logo );
		check( count( $colors ) >= 2, 'W2: el logo da al menos sus dos colores (' . implode( ',', $colors ) . ')' );
		check( ! in_array( '#FFFFFF', $colors, true ), 'W2: el fondo blanco no cuenta como color de la marca' );
		$near = function ( $hex, $want ) { $a = sscanf( $hex, '#%02x%02x%02x' ); $b = sscanf( $want, '#%02x%02x%02x' ); return abs( $a[0] - $b[0] ) + abs( $a[1] - $b[1] ) + abs( $a[2] - $b[2] ) < 30; };
		check( $near( $colors[0], '#0A3D62' ) && $near( $colors[1], '#E63E2B' ), 'W2: primero el más presente (azul) y luego el rojo' );
		$palettes = $P::palettes_from( $colors );
		check( count( $palettes ) >= 2, 'W2: al menos dos paletas para elegir' );
		foreach ( $palettes as $pal ) {
			foreach ( array( 'primary', 'secondary', 'accent', 'text' ) as $role ) {
				check( in_array( $pal[ $role ], array_merge( $colors, array( '#1F2933' ) ), true ), "W2: «{$pal['name']}» usa sólo colores del logo (o el neutro del texto) en {$role}" );
			}
		}
		check( '#0A3D62' !== $palettes[0]['text'] || $P::contrast( $palettes[0]['text'], '#FFFFFF' ) >= 7, 'W2: el texto es legible sobre blanco' );
		$withlogo = $P::save( array( 'colors' => array() ) );
		check( $withlogo['colors'] && $near( $withlogo['colors']['primary'], '#0A3D62' ), 'W2 (I1): con logo y sin elegir, quedan guardados los colores del logo (no los de base del tono)' );
		@unlink( $file );
	} else {
		echo "AVISO: sin GD, W2 no se prueba aquí.\n";
	}

	/* ---------------- W3: el costo antes de construir ---------------- */
	$est = $B::estimate( $P::get() );
	check( true === $est['available'] && 1 === $est['calls'], 'W3: con la IA conectada, una sola llamada' );
	check( $est['usd'] > 0 && $est['usd'] < 0.05, 'W3: el costo estimado con el precio de Haiku 5.5 es de centavos (' . $est['usd'] . ' US$)' );
	check( $est['output'] <= Digitalisimo_AI_Site_Texts::MAX_TOKENS && $est['input'] > 500, 'W3: tokens de entrada y salida estimados con el tope de salida' );
	check( false !== strpos( $est['text'], 'centavo' ) || false !== strpos( $est['text'], 'US$' ), 'W3: el costo en palabras llanas' );
	$keep = $GLOBALS['options']['digitalisimo_ai_options'];
	$GLOBALS['options']['digitalisimo_ai_options'] = array();
	check( false === $B::estimate( $P::get() )['available'], 'W3: sin IA conectada, se ofrece construir gratis' );
	$GLOBALS['options']['digitalisimo_ai_options'] = $keep;
	add_filter( 'digitalisimo_ai_assistant_model', function ( $m ) { return empty( $GLOBALS['unknown_model'] ) ? $m : array_merge( $m, array( 'model' => 'claude-haiku-9-9' ) ); } );
	$GLOBALS['unknown_model'] = true;
	$unk = $B::estimate( $P::get() );
	$GLOBALS['unknown_model'] = false;
	check( false === $unk['known'] && false === strpos( $unk['text'], 'centavo' ), 'W3 (I10): sin precio conocido no dice «menos de un centavo»: dice que no lo puede calcular (' . $unk['text'] . ')' );

	/* ---------------- W4: construir sin IA ---------------- */
	$GLOBALS['options']['elementor_active_kit'] = $kit = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Kit' ) );
	$GLOBALS['meta'][ $kit ]['_elementor_page_settings'] = array( 'system_colors' => array( array( '_id' => 'primary', 'title' => 'Primary', 'color' => '#6EC1E4' ) ) );
	$GLOBALS['options']['digitalisimo_integrations_options'] = array( 'seo_organization_email' => 'seo@otro.mx', 'seo_title_home' => '' );
	$before = array( $GLOBALS['options']['blogname'], $GLOBALS['options']['show_on_front'], $GLOBALS['theme_mods'] ?? array(), $GLOBALS['meta'][ $kit ], $GLOBALS['options']['digitalisimo_integrations_options'] );
	check( false === $W::ability_profile()['creado_con_asistente'], 'W9: antes de crearlo, site-profile dice que el sitio no se hizo con «Crear mi sitio»' );
	$s = $B::run_all( false );
	check( ! is_wp_error( $s ) && $s['done'] && 'ready' === $s['status'], 'W4: el sitio queda listo' );
	check( 0 === count( $GLOBALS['model_calls'] ), 'W4: sin IA no se llama al modelo' );
	$r = $B::get();
	check( array( 'inicio', 'servicios', 'galeria', 'preguntas', 'contacto' ) === array_keys( $r['pages'] ), 'W4: una página por cada una del plan' );
	$all = '';
	foreach ( $r['pages'] as $key => $id ) {
		$p = get_post( $id );
		check( 'draft' === $p->post_status && 'page' === $p->post_type && 1 === (int) $p->post_author, "W4: «{$key}» en borrador, de la persona" );
		check( 1 === (int) get_post_meta( $id, Digitalisimo_AI_Assistant_Tools::DRAFT_META, true ) && $key === get_post_meta( $id, $B::PAGE_META, true ), "W4: «{$key}» lleva la marca del Asistente y su clave" );
		check( 'clean' === Digitalisimo_AI_Assistant_Tools::draft_state( $id, array() ), "W4: «{$key}» queda limpia para que el Asistente la corrija" );
		$data = json_decode( (string) get_post_meta( $id, '_elementor_data', true ), true );
		check( is_array( $data ) && $data && 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) && 'elementor_header_footer' === get_post_meta( $id, '_wp_page_template', true ), "W4: «{$key}» es una página del constructor con la cabecera y el pie del sitio" );
		$all .= get_post_meta( $id, '_elementor_data', true ) . $p->post_content;
		check( '' !== trim( $p->post_content ) && '' !== $p->post_excerpt, "W4: «{$key}» tiene contenido de respaldo y descripción para Google" );
	}
	foreach ( array( 'lorem', 'ipsum', 'placeholder', 'Ejemplo', 'testimonio', 'años de experiencia', 'Starter', 'Astra', 'ZipWP', 'pexels', 'unsplash' ) as $bad ) {
		check( false === stripos( $all, $bad ), "W4: nada de «{$bad}» en el sitio" );
	}
	foreach ( array( 'Plomería Hidalgo', 'Torreón', 'Reparación de fugas', 'Quiero cotizar', 'https:\/\/wa.me\/528717654321', 'globals\/colors?id=digi_heading', 'globals\/typography?id=text', '"typography_font_family":"' . Digitalisimo_AI_Site_Design::style( $P::get() )['fonts']['headings'] . '"', '"widgetType":"icon-box"', '"widgetType":"toggle"', '"widgetType":"image-gallery"', '¿Cuál es su horario?' ) as $good ) {
		check( false !== strpos( $all, $good ), "W4: el sitio lleva «{$good}»" );
	}
	$home = json_decode( (string) get_post_meta( $r['pages']['inicio'], '_elementor_data', true ), true );
	check( 'container' === $home[0]['elType'] && false !== strpos( wp_json_encode( $home[0] ), '"id":' . $fotos[0] ), 'W4: la portada lleva la primera foto de la persona' );
	$header = (int) $r['header'];
	$footer = (int) $r['footer'];
	check( $header && 'draft' === get_post( $header )->post_status && 'header' === get_post_meta( $header, '_elementor_template_type', true ), 'W4: el encabezado es una plantilla en borrador' );
	check( array( 'include/general' ) === get_post_meta( $header, '_elementor_conditions', true ), 'W4: el encabezado es para todo el sitio' );
	$hdata = (string) get_post_meta( $header, '_elementor_data', true );
	check( false !== strpos( $hdata, '"widgetType":"image"' ) && false !== strpos( $hdata, '"id":' . $logo ) && false !== strpos( $hdata, '"widgetType":"nav-menu"' ), 'W4: el encabezado lleva el logo (siempre) y el menú' );
	$fdata = (string) get_post_meta( $footer, '_elementor_data', true );
	check( 'footer' === get_post_meta( $footer, '_elementor_template_type', true ) && false !== strpos( $fdata, 'tel:+528711234567' ) && false !== strpos( $fdata, 'mailto:hola@plomeriahidalgo.mx' ) && false !== strpos( $fdata, 'Lunes y martes' ) && false !== strpos( $fdata, 'facebook.com' ), 'W4: el pie lleva teléfono, correo, horario y redes' );
	check( array_values( $r['pages'] ) === menu_ids( $r['menu'] ), 'W4: el menú lleva las páginas en orden' );
	check( $before === array( $GLOBALS['options']['blogname'], $GLOBALS['options']['show_on_front'], $GLOBALS['theme_mods'] ?? array(), $GLOBALS['meta'][ $kit ], $GLOBALS['options']['digitalisimo_integrations_options'] ), 'W4: el nombre, la portada, el logo, el kit y SEO no cambian hasta publicar' );
	check( 'publish' === get_post( $page0 )->post_status, 'W4: lo que ya había en el sitio no se toca' );

	// I5: al volver a crear sin «Galería», su borrador limpio va a la papelera y sale del registro y del menú; una página
	// con cambios a mano se queda, fuera del menú, y se dice.
	$gal  = $r['pages']['galeria'];
	$preg = $r['pages']['preguntas'];
	$GLOBALS['posts'][ $preg ]->post_content .= ' (retocado a mano)';
	$P::save( array( 'pages' => array( 'servicios', 'contacto' ) ) );
	$s2 = $B::run_all( false );
	$r2 = $B::get();
	check( 'trash' === get_post( $gal )->post_status && ! isset( $r2['pages']['galeria'] ) && ! in_array( $gal, menu_ids( $r2['menu'] ), true ), 'W4 (I5): una página que salió del plan va a la papelera y sale del menú' );
	check( 'draft' === get_post( $preg )->post_status && ! isset( $r2['pages']['preguntas'] ) && ! in_array( $preg, menu_ids( $r2['menu'] ), true ) && false !== strpos( implode( ' ', $s2['notes'] ), 'tiene cambios tuyos' ), 'W4 (I5): la que tiene cambios a mano se queda, fuera del menú, y se dice' );
	check( $r['pages']['servicios'] === $r2['pages']['servicios'], 'W4: volver a crear reusa las páginas (sin duplicados)' );
	$P::save( array( 'pages' => array( 'servicios', 'galeria', 'preguntas', 'contacto' ) ) );

	/* ---------------- W5: con IA (modelo simulado) ---------------- */
	$GLOBALS['reply'] = wp_json_encode(
		array(
			'inicio'    => array( 'titulo' => 'Plomería en Torreón', 'subtitulo' => 'Plomería en Torreón', 'boton' => 'Contáctanos', 'intro' => 'Con 15 años de experiencia y 500 clientes felices.', 'cta_titulo' => 'Tu casa sin fugas', 'beneficios' => array( 'Llegamos el mismo día', 'Te explicamos antes de cobrar', '100% garantizado' ) ),
			'servicios' => array( 'titulo' => 'Lo que arreglamos', 'items' => array( array( 'nombre' => 'Reparación de fugas', 'texto' => 'Encontramos la fuga y la reparamos.' ), array( 'nombre' => 'Remodelación de baños', 'texto' => 'Inventado.' ) ) ),
			'preguntas' => array( 'items' => array( array( 'pregunta' => '¿Atienden en Torreón?', 'respuesta' => 'Sí, en toda la ciudad.' ), array( 'pregunta' => '¿Qué opinan?', 'respuesta' => 'Lee nuestros testimonios.' ) ) ),
			'seo'       => array( 'inicio' => array( 'titulo' => 'Plomería Hidalgo en Torreón', 'descripcion' => 'Reparación de fugas e instalaciones en Torreón. Escríbenos por WhatsApp.' ) ),
		),
		JSON_UNESCAPED_UNICODE
	);
	delete_option( $B::OPTION );
	$s     = $B::run_all( true );
	$r     = $B::get();
	$t     = $r['texts'];
	check( 1 === count( $GLOBALS['model_calls'] ) && array() === $GLOBALS['model_calls'][0]['tools'], 'W5: una sola llamada al modelo, sin herramientas' );
	check( false !== strpos( $GLOBALS['model_calls'][0]['system'], 'Nunca inventes cifras' ) && false !== strpos( $GLOBALS['model_calls'][0]['messages'][0]['text'], '"tipo":"datos_del_negocio"' ), 'W5: el perfil viaja como DATO y las reglas prohíben inventar' );
	check( $s['ai'] && 'ia' === $r['source'], 'W5: los textos son de la IA' );
	check( 'Plomería en Torreón' === $t['inicio']['titulo'] && 'Plomería en Torreón' !== $t['inicio']['subtitulo'], 'W5: el subtítulo nunca repite al título' );
	check( 0 === strpos( $t['inicio']['boton'], 'Quiero' ), 'W5: el botón en primera persona de quien visita («Quiero…»)' );
	check( false === strpos( $t['inicio']['intro'], 'años' ) && '' !== $t['inicio']['intro'], 'W5: «15 años de experiencia» inventado se cambia por el texto de base' );
	check( array( 'Llegamos el mismo día', 'Te explicamos antes de cobrar' ) === $t['inicio']['beneficios'], 'W5: «100% garantizado» se quita' );
	check( array( 'Reparación de fugas', 'Instalaciones', 'Calentadores' ) === array_column( $t['servicios']['items'], 'nombre' ) && 'Encontramos la fuga y la reparamos.' === $t['servicios']['items'][0]['texto'], 'W5: el modelo describe sólo lo que la persona ofrece (no agrega servicios)' );
	check( array( '¿Atienden en Torreón?' ) === array_column( $t['preguntas']['items'], 'pregunta' ), 'W5: una pregunta que lleva a testimonios no entra (' . wp_json_encode( $t['preguntas'], JSON_UNESCAPED_UNICODE ) . ')' );
	check( 'Plomería Hidalgo en Torreón' === $t['seo']['inicio']['titulo'], 'W5: el título para Google de la IA' );
	$GLOBALS['per_day'] = 1; // El cupo del día ya se gastó.
	$GLOBALS['transients'][ 'digitalisimo_ai_asis_day_1_' . gmdate( 'Ymd' ) ] = 1;
	delete_option( $B::OPTION );
	$s = $B::run_all( true );
	check( 1 === count( $GLOBALS['model_calls'] ) && ! $s['ai'] && $s['done'], 'W5: sin cupo no se llama al modelo y el sitio se construye igual' );
	check( false !== strpos( implode( ' ', $s['notes'] ), 'llamadas a la IA de hoy' ), 'W5: y se dice por qué en llano' );
	$GLOBALS['per_day'] = 0;
	$r = $B::get();

	/* ---------------- W6: la vista previa ---------------- */
	$GLOBALS['singular'] = $r['pages']['inicio'];
	check( array( $r['header'] => 1 ) === $B::preview_parts( array(), 'header' ) && array( $r['footer'] => 1 ) === $B::preview_parts( array(), 'footer' ), 'W6: la vista previa lleva el encabezado y el pie en borrador' );
	check( array( 7 => 1 ) === $B::preview_parts( array( 7 => 1 ), 'single' ), 'W6: otras ubicaciones no cambian' );
	ob_start();
	$B::preview_style();
	$css = ob_get_clean();
	$pal = $P::palette( $P::get() );
	check( '' === $css && $r['kit'] && $r['kit'] === $B::preview_kit( false ), 'W6: y el kit NUEVO del sitio, con sus colores y tipografías (sin estilos sueltos encima del kit anterior)' );
	$GLOBALS['singular'] = $page0;
	check( array() === $B::preview_parts( array(), 'header' ), 'W6: otra página del sitio no cambia' );
	$GLOBALS['user'] = 3;
	$GLOBALS['singular'] = $r['pages']['inicio'];
	check( array() === $B::preview_parts( array(), 'header' ), 'W6: quien no puede editar no ve los borradores' );
	$GLOBALS['user'] = 1;
	$GLOBALS['singular'] = 0;

	/* ---------------- W8 (antes de publicar): correcciones sobre lo hecho ---------------- */
	$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
	foreach ( array( $W::PROFILE, $W::EDIT, $W::PUBLISH ) as $name ) {
		check( isset( $catalog[ $name ] ), "W9: «{$name}» está en el catálogo del Asistente (y del MCP)" );
	}
	$kind  = function ( $name, $input ) use ( $catalog ) { return Digitalisimo_AI_Assistant_Tools::kind( $catalog[ $name ], $input ); };
	$draft = function ( $input ) use ( $catalog, $W ) { return Digitalisimo_AI_Assistant_Tools::draft_mode( $catalog[ $W::EDIT ], $input, array() ); };
	check( 'read' === $kind( $W::PROFILE, array() ), 'W9: leer el perfil corre solo' );
	check( 'write' === $kind( $W::EDIT, array( 'action' => 'colors' ) ) && 'write' === $kind( $W::PUBLISH, array() ), 'W9: corregir y publicar son cambios (tarjeta salvo borrador)' );
	check( '' === Digitalisimo_AI_Assistant_Tools::draft_mode( $catalog[ $W::PUBLISH ], array(), array() ), 'W8: publicar nunca es un borrador' );
	check( '' === $draft( array( 'action' => 'colors', 'colors' => array( 'primary' => '#123456' ) ) ), 'W8: «cambia el color» es sustancial: aunque sea borrador, pide tarjeta (dueño, 2026-12-06)' );
	check( 'edit' === $draft( array( 'action' => 'text', 'page' => 'inicio', 'field' => 'titulo', 'value' => 'X' ) ), 'W8: un texto de un borrador limpio, sin tarjeta' );
	check( 'create' === $draft( array( 'action' => 'add_page', 'page' => 'precios' ) ), 'W8: una página nueva es un borrador nuevo' );
	$GLOBALS['user'] = 2; // Otra persona: no son sus borradores.
	check( '' === $draft( array( 'action' => 'text', 'page' => 'inicio', 'field' => 'titulo', 'value' => 'X' ) ), 'W8: los borradores de otra persona piden tarjeta' );
	$GLOBALS['user'] = 1;

	$snap = array();
	foreach ( $r['pages'] as $key => $id ) {
		$snap[ $key ] = get_post_meta( $id, '_elementor_data', true );
	}
	$out = $W::ability_edit( array( 'action' => 'text', 'page' => 'inicio', 'field' => 'titulo', 'value' => 'Fugas resueltas en Torreón' ) );
	$r   = $B::get();
	check( ! is_wp_error( $out ) && false !== strpos( wp_json_encode( json_decode( get_post_meta( $r['pages']['inicio'], '_elementor_data', true ), true ), JSON_UNESCAPED_UNICODE ), 'Fugas resueltas en Torreón' ), 'W8: el texto nuevo queda en Inicio (' . ( is_wp_error( $out ) ? $out->get_error_message() : wp_json_encode( $out['skipped'] ?? '' ) ) . ')' );
	foreach ( $r['pages'] as $key => $id ) {
		if ( 'inicio' !== $key ) {
			check( $snap[ $key ] === get_post_meta( $id, '_elementor_data', true ), "W8: «{$key}» no se rehízo" );
		}
	}
	check( 'clean' === Digitalisimo_AI_Assistant_Tools::draft_state( $r['pages']['inicio'], array() ), 'W8: Inicio sigue limpia tras corregirla' );
	$out = $W::ability_edit( array( 'action' => 'image', 'page' => 'inicio', 'image_id' => $fotos[3] ) );
	$home = json_decode( (string) get_post_meta( $r['pages']['inicio'], '_elementor_data', true ), true );
	check( false !== strpos( wp_json_encode( $home[0] ), '"id":' . $fotos[3] ), 'W8: «otra foto en el inicio» cambia la de la portada' );
	check( is_wp_error( $W::ability_edit( array( 'action' => 'image', 'page' => 'inicio', 'image_id' => $pdf ) ) ), 'W8: sólo imágenes de su biblioteca' );
	$out = $W::ability_edit( array( 'action' => 'add_page', 'page' => 'precios', 'texts' => array( 'titulo' => 'Precios', 'items' => array( array( 'nombre' => 'Destape de drenaje', 'precio' => 'Desde $450' ), array( 'nombre' => 'Instalación de calentador', 'precio' => '$1,200' ) ) ) ) );
	$r   = $B::get();
	$pid = (int) ( $r['pages']['precios'] ?? 0 );
	check( $pid && 'draft' === get_post( $pid )->post_status && false !== strpos( get_post_meta( $pid, '_elementor_data', true ), 'Desde $450' ), 'W8: «agrega una página de precios» crea su borrador con los precios que dio la persona' );
	check( in_array( $pid, array_map( function ( $i ) { return $i->object_id; }, $GLOBALS['menu_items'][ $r['menu'] ] ), true ), 'W8: y entra al menú' );
	check( $snap['servicios'] === get_post_meta( $r['pages']['servicios'], '_elementor_data', true ), 'W8: las demás páginas siguen igual' );
	// Una página retocada a mano: el Asistente no la pisa sin preguntar.
	update_post_meta( $r['pages']['contacto'], '_elementor_data', '[{"id":"mano","elType":"container","elements":[]}]' );
	check( '' === $draft( array( 'action' => 'text', 'page' => 'contacto', 'field' => 'titulo', 'value' => 'Hablemos' ) ), 'W8: una página con cambios a mano pide tarjeta' );
	$out = $W::ability_edit( array( 'action' => 'contact', 'profile' => array( 'phone' => '8719998877' ) ) );
	check( '[{"id":"mano","elType":"container","elements":[]}]' === get_post_meta( $r['pages']['contacto'], '_elementor_data', true ), 'W8: los cambios a mano se conservan' );
	check( false !== strpos( (string) ( $out['note'] ?? '' ), 'cambios hechos a mano' ), 'W8: y se dice en llano' );
	check( false !== strpos( get_post_meta( $r['footer'], '_elementor_data', true ), 'tel:+528719998877' ), 'W8: el pie lleva el teléfono nuevo' );

	// C1: un cambio hecho a mano sólo en el editor de bloques (sin tocar los datos del constructor) también cuenta.
	$GLOBALS['posts'][ $r['pages']['galeria'] ]->post_content .= '<p>Mi texto.</p>';
	check( '' === $draft( array( 'action' => 'text', 'page' => 'galeria', 'field' => 'titulo', 'value' => 'Fotos' ) ), 'W8 (C1): un cambio a mano en el editor de bloques pide tarjeta' );
	$W::ability_edit( array( 'action' => 'text', 'page' => 'galeria', 'field' => 'titulo', 'value' => 'Fotos' ) );
	check( false !== strpos( get_post( $r['pages']['galeria'] )->post_content, 'Mi texto.' ), 'W8 (C1): y no se pisa' );
	check( '' === $draft( array( 'action' => 'text', 'page' => 'galeria', 'field' => 'titulo', 'value' => 'Fotos', 'overwrite' => true ) ), 'W8 (I7): rehacer encima de lo hecho a mano siempre va a la tarjeta' );
	$card = Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::EDIT ], array( 'action' => 'text', 'page' => 'galeria', 'overwrite' => true ), 'write' );
	check( false !== strpos( $card['text'], 'encima de los cambios que hiciste a mano' ), 'W8 (I7): y la tarjeta lo dice' );
	$W::ability_edit( array( 'action' => 'text', 'page' => 'galeria', 'field' => 'titulo', 'value' => 'Fotos', 'overwrite' => true ) );
	check( false === strpos( get_post( $r['pages']['galeria'] )->post_content, 'Mi texto.' ) && false !== strpos( get_post( $r['pages']['galeria'] )->post_content, 'Fotos' ), 'W8 (I7): confirmado, sí se rehace encima' );
	// I7: un texto que no pasa las reglas no se cuenta como cambio.
	$snapHome = get_post_meta( $r['pages']['inicio'], '_elementor_data', true );
	$out = $W::ability_edit( array( 'action' => 'text', 'page' => 'inicio', 'field' => 'boton', 'value' => 'Contáctanos' ) );
	check( array( 'boton' ) === $out['rejected'] && false !== strpos( $out['note_rejected'], 'No cambié el botón' ) && $snapHome === get_post_meta( $r['pages']['inicio'], '_elementor_data', true ), 'W8 (I7): un botón que no dice «Quiero…» no se aplica y se dice' );
	$out = $W::ability_edit( array( 'action' => 'text', 'page' => 'inicio', 'field' => 'intro', 'value' => 'Más de 10 años en Torreón.' ) );
	check( array( 'intro' ) === $out['rejected'] && ! in_array( 'Inicio', $out['changed'], true ), 'W8 (I7): una cifra que no se puede comprobar no se aplica ni se cuenta como cambio' );
	// I8: «agrega mi Instagram» no borra Facebook.
	$W::ability_edit( array( 'action' => 'contact', 'profile' => array( 'social' => array( 'instagram' => 'https://instagram.com/plomeriahidalgo' ) ) ) );
	check( array( 'facebook', 'instagram' ) === array_keys( $P::get()['social'] ), 'W8 (I8): las redes se combinan con las que ya había' );
	// C2: el encabezado retocado a mano antes de publicar sigue siendo «con cambios a mano» después.
	$hdata = get_post_meta( $r['header'], '_elementor_data', true );
	update_post_meta( $r['header'], '_elementor_data', str_replace( '"size":160', '"size":120', $hdata ) );

	/* ---------------- W9: el Asistente ---------------- */
	$sys = Digitalisimo_AI_Assistant::system_prompt();
	foreach ( array( '[Crear mi sitio paso a paso](URL)', 'digitalisimo-ia/site-edit', 'sin rehacer todo', 'action add_page con page precios', 'sólo cuando ella lo pida' ) as $piece ) {
		check( false !== strpos( $sys, $piece ), "W9: las instrucciones dicen «{$piece}»" );
	}
	$ctx = $W::context( '' );
	check( false !== strpos( $ctx, '«Inicio» (page inicio, número ' . $r['pages']['inicio'] ) && false !== strpos( $ctx, 'Todavía no está publicado' ) && false !== strpos( $ctx, 'con cambios a mano' ), 'W9: el Asistente sabe qué creó y en qué estado está' );
	$info = $W::ability_profile();
	check( $W::url() === $info['wizard_url'] && 'Plomería Hidalgo' === $info['perfil']['nombre'] && isset( $info['fotos']['inicio'] ), 'W9: el perfil, lo creado, las piezas con foto y el enlace de «Crear mi sitio»' );
	check( true === $info['creado_con_asistente'] && false !== strpos( $catalog[ $W::PROFILE ]['description'], 'creado_con_asistente' ) && false !== strpos( $catalog[ $W::EDIT ]['description'], 'creado_con_asistente es false: sólo modernize' ), 'W9: site-profile dice que el sitio se hizo con «Crear mi sitio», y la corrección sabe qué hacer si no' );
	check( false !== strpos( wp_json_encode( Digitalisimo_AI_Assistant::config() ), 'digitalisimo-site-wizard' ), 'W9: la bienvenida del Asistente ofrece «Crear mi sitio»' );

	/* ---------------- W7: publicar todo ---------------- */
	$card = Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::PUBLISH ], array(), 'write' );
	check( 0 === strpos( $card['text'], 'Voy a publicar 6 páginas de tu sitio con tu encabezado' ) && false !== strpos( $card['text'], 'el nombre del sitio, su portada, su logo' ) && false === $card['ack'], 'W7: la tarjeta de publicar dice en llano todo lo que cambia (' . $card['text'] . ')' );
	$GLOBALS['theme_mods']['nav_menu_locations'] = array( 'menu-2' => 77 ); // Un menú del pie que ya existía.
	// El kit nuevo del sitio (el anterior, $kit, no cambia nunca); la persona le cambió un tamaño en «Ajustes del sitio».
	$nk = $B::get()['kit'];
	$GLOBALS['meta'][ $nk ]['_elementor_page_settings']['system_typography'][0]['typography_font_size'] = array( 'unit' => 'px', 'size' => 44 );
	$card = Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::PUBLISH ], array( 'pages' => array( $r['pages']['servicios'] ) ), 'write' );
	check( 0 === strpos( $card['text'], 'Voy a publicar 2 páginas' ), 'W7 (I4): la tarjeta cuenta las páginas pedidas (y la portada, la primera vez)' );
	$pub = $W::ability_publish( array( 'pages' => array( $r['pages']['servicios'] ) ) );
	check( 'publish' === get_post( $r['pages']['inicio'] )->post_status && 'publish' === get_post( $r['pages']['servicios'] )->post_status && 'draft' === get_post( $r['pages']['contacto'] )->post_status, 'W7 (I4): publicar algunas páginas la primera vez publica también la portada' );
	check( ! in_array( $r['pages']['contacto'], menu_ids( $r['menu'] ), true ) && in_array( $r['pages']['servicios'], menu_ids( $r['menu'] ), true ), 'W7 (I4): en vivo, el menú no enlaza borradores' );
	check( 'edited' === ( $B::rebuildable( $r['header'] ) ? 'clean' : 'edited' ), 'W7 (C2): publicar no vuelve «del asistente» el encabezado retocado a mano' );
	// Como WordPress: los elementos de menú borrados ya no salen en wp_get_nav_menu_items().
	foreach ( $GLOBALS['menu_items'] as $m => $list ) {
		$GLOBALS['menu_items'][ $m ] = array_values( array_filter( $list, function ( $i ) { return isset( $GLOBALS['posts'][ $i->ID ] ); } ) );
	}
	$GLOBALS['meta'][ $nk ]['_elementor_page_settings']['system_colors'][0]['color'] = '#ABCDEF'; // La persona lo cambia en el kit.
	$pub = $W::ability_publish( array() );
	check( '#ABCDEF' === $GLOBALS['meta'][ $nk ]['_elementor_page_settings']['system_colors'][0]['color'], 'W7 (I2): publicar más páginas después no vuelve a escribir el kit' );
	$GLOBALS['meta'][ $nk ]['_elementor_page_settings']['system_colors'][0]['color'] = $P::palette( $P::get() )['primary'];
	check( in_array( $r['pages']['contacto'], menu_ids( $r['menu'] ), true ), 'W7 (I4): al publicarla, la página entra al menú' );
	$r   = $B::get();
	check( ! is_wp_error( $pub ) && 'published' === $r['status'] && $r['published'] > 0, 'W7: queda publicado' );
	foreach ( $r['pages'] as $key => $id ) {
		check( 'publish' === get_post( $id )->post_status, "W7: «{$key}» publicada" );
	}
	check( 'publish' === get_post( $r['header'] )->post_status && 'publish' === get_post( $r['footer'] )->post_status, 'W7: el encabezado y el pie publicados' );
	check( 'Plomería Hidalgo' === $GLOBALS['options']['blogname'] && 'Plomería y servicios del hogar en Torreón' === $GLOBALS['options']['blogdescription'], 'W7: el nombre y el lema del sitio' );
	check( 'page' === $GLOBALS['options']['show_on_front'] && $r['pages']['inicio'] === $GLOBALS['options']['page_on_front'], 'W7: Inicio es la portada' );
	check( $logo === $GLOBALS['theme_mods']['custom_logo'] && $r['menu'] === $GLOBALS['theme_mods']['nav_menu_locations']['menu-1'] && 77 === $GLOBALS['theme_mods']['nav_menu_locations']['menu-2'], 'W7 (I3): el logo del tema y el menú en la ubicación principal; el menú del pie que ya había se queda' );
	check( $logo === $GLOBALS['options']['site_icon'], 'W7: un logo cuadrado grande también es el icono del sitio' );
	$ks = $GLOBALS['meta'][ $nk ]['_elementor_page_settings'];
	check( array( 'primary', 'secondary', 'text', 'accent' ) === array_column( $ks['system_colors'], '_id' ) && $P::palette( $P::get() )['primary'] === $ks['system_colors'][0]['color'], 'W7: los colores en el kit global' );
	check( Digitalisimo_AI_Site_Design::style( $P::get() )['fonts']['headings'] === $ks['system_typography'][0]['typography_font_family'] && 44 === $ks['system_typography'][0]['typography_font_size']['size'], 'W7 (I2): las tipografías en el kit global, sin perder el tamaño que ya tenía' );
	$seo = $GLOBALS['options']['digitalisimo_integrations_options'];
	check( 'Plomería Hidalgo' === $seo['seo_organization_name'] && 'Plumber' === $seo['seo_local_type'] && 'Torreón' === $seo['seo_local_city'] && '+52' === $seo['seo_local_phone_cc'] && 1 === $seo['seo_local_enabled'], 'W7: SEO recibe el nombre y el negocio local (NAP)' );
	check( 'seo@otro.mx' === $seo['seo_organization_email'], 'W7: lo que la persona ya tenía en SEO no se pisa' );
	check( 'https://sitio.test/wp-content/uploads/logo.png' === $seo['seo_logo'] && false !== strpos( $seo['seo_default_image'], 'fachada' ), 'W7: el logo y la imagen social' );
	check( 'https://wa.me/528717654321' === $seo['seo_social_profiles']['whatsapp'] && 'https://facebook.com/plomeriahidalgo' === $seo['seo_social_profiles']['facebook'], 'W7: los perfiles y el WhatsApp' );
	check( 'Mi sitio' === $r['previous']['blogname'] && 'posts' === $r['previous']['show_on_front'], 'W7: se guarda lo que había antes' );
	// La persona cambia su nombre en SEO; el asistente vuelve a sincronizar y no lo pisa.
	$GLOBALS['options']['digitalisimo_integrations_options']['seo_local_city'] = 'Gómez Palacio';
	$P::seo_sync( $P::save( array( 'city' => 'Lerdo' ) ) );
	check( 'Gómez Palacio' === $GLOBALS['options']['digitalisimo_integrations_options']['seo_local_city'], 'W7: un cambio hecho en SEO a mano se respeta' );
	$P::save( array( 'city' => 'Torreón' ) );
	$GLOBALS['options']['digitalisimo_integrations_options']['seo_local_enabled'] = 0; // La persona apaga el negocio local.
	$P::seo_sync( $P::get() );
	check( 0 === $GLOBALS['options']['digitalisimo_integrations_options']['seo_local_enabled'], 'W7 (I12): lo que la persona apagó en SEO no se vuelve a encender' );
	$P::seo_sync( $P::save( array( 'email' => '', 'phone' => '' ) ) );
	check( '' === $GLOBALS['options']['digitalisimo_integrations_options']['seo_local_phone'], 'W7 (I12): un dato que se quitó del perfil también se quita de lo que puso el asistente' );
	$P::save( array( 'email' => 'hola@plomeriahidalgo.mx', 'phone' => '8719998877' ) );
	// C2: el encabezado retocado a mano no se pisa al cambiar el contacto ya publicado.
	$hbefore = get_post_meta( $r['header'], '_elementor_data', true );
	$W::ability_edit( array( 'action' => 'contact', 'profile' => array( 'phone' => '8710001122' ) ) );
	check( $hbefore === get_post_meta( $r['header'], '_elementor_data', true ), 'W8 (C2): el encabezado con cambios a mano sigue igual tras publicar y cambiar el contacto' );

	/* ---------------- W8 (ya publicado): con tarjeta ---------------- */
	check( '' === $draft( array( 'action' => 'colors', 'colors' => array( 'primary' => '#123456' ) ) ), 'W8: ya publicado, «cambia el color» pide tarjeta' );
	check( '' === $draft( array( 'action' => 'text', 'page' => 'inicio', 'field' => 'titulo', 'value' => 'X' ) ), 'W8: un texto de una página publicada pide tarjeta' );
	check( 'create' === $draft( array( 'action' => 'add_page', 'page' => 'citas' ) ), 'W8: una página nueva sigue siendo un borrador nuevo' );
	$card = Digitalisimo_AI_Assistant_Card::build( $catalog[ $W::EDIT ], array( 'action' => 'colors', 'colors' => array( 'primary' => '#123456' ) ), 'write' );
	check( 0 === strpos( $card['text'], 'Voy a cambiar los colores de tu marca de ' ) && false !== strpos( $card['text'], ' a azul oscuro (#123456)' ) && false !== strpos( $card['text'], 'Ya está publicado: el cambio se verá enseguida.' ), 'W8: la tarjeta en llano dice de qué colores a cuáles (' . $card['text'] . ')' );
	$W::ability_edit( array( 'action' => 'colors', 'colors' => array( 'primary' => '#123456' ) ) );
	check( '#123456' === $GLOBALS['meta'][ $nk ]['_elementor_page_settings']['system_colors'][0]['color'], 'W8: confirmado, el color cambia en el kit' );
	$contactBefore = get_post_meta( $r['pages']['contacto'], '_elementor_data', true );
	check( '' === $draft( array( 'action' => 'fonts', 'fonts' => array( 'headings' => 'Montserrat' ) ) ), 'W8: ya publicado, cambiar la letra pide tarjeta' );
	$W::ability_edit( array( 'action' => 'fonts', 'fonts' => array( 'headings' => 'Montserrat' ) ) );
	check( false !== strpos( get_post_meta( $r['pages']['servicios'], '_elementor_data', true ), '"typography_font_family":"Montserrat"' ) && 'Montserrat' === $GLOBALS['meta'][ $nk ]['_elementor_page_settings']['system_typography'][0]['typography_font_family'], 'W8: confirmada, la letra de los títulos cambia en las páginas y en el kit' );
	check( $contactBefore === get_post_meta( $r['pages']['contacto'], '_elementor_data', true ), 'W8: la página con cambios a mano no se rehace por la letra' );
	check( is_wp_error( $B::start( false ) ), 'W8: un sitio publicado no se vuelve a construir encima (se corrige con el Asistente)' );

	/* ---------------- W10: permisos ---------------- */
	$GLOBALS['user'] = 2;
	check( false === $W::ability_permission() && is_wp_error( $W::permission( new WP_REST_Request( array(), array( 'X-Digitalisimo-Wizard' => wp_create_nonce( $W::NONCE ) ) ) ) ), 'W10: quien no administra el sitio no puede' );
	$GLOBALS['user'] = 1;
	check( is_wp_error( $W::permission( new WP_REST_Request() ) ), 'W10: sin el nonce propio, no' );
	check( true === $W::permission( new WP_REST_Request( array(), array( 'X-Digitalisimo-Wizard' => wp_create_nonce( $W::NONCE ) ) ) ), 'W10: con sesión, permiso y nonce, sí' );

	/* ---------------- Sin Elementor: bloques del editor ---------------- */
	$html = Digitalisimo_AI_Site_Layout::html( Digitalisimo_AI_Site_Layout::spec( 'contacto', $P::get(), array( 'titulo' => 'Contacto', 'intro' => 'Escríbenos.' ) ) );
	check( false !== strpos( $html, '<!-- wp:heading {"level":1} -->' ) && false !== strpos( $html, 'href="https://wa.me/528717654321"' ) && false === strpos( $html, '<script' ), 'Sin Elementor, la página sale con bloques del editor' );

	echo "OK: {$checks} comprobaciones de «Crear mi sitio».\n";
}
