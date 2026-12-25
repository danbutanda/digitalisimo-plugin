<?php
/**
 * Sonda del ensayo de diseño de «Crear mi sitio» (mu-plugin, sólo en Playground). Nada sale a internet; sin IA (los
 * textos gratis, con los datos reales). Todo con `?digi_sd=<qué>&token=…`:
 * - `login` inicia la sesión de admin; `prepare` guarda cómo está el sitio y, con el escenario `con-kit`, le pone antes
 *   un diseño DIGITALÍSIMO publicado (kit con sus colores y letra, encabezado y pie para todo el sitio);
 * - `build&biz=<negocio>` guarda el perfil del negocio y construye el sitio gratis (como «Crear mi sitio» sin IA);
 * - `publish` es «Publicar todo»; `revert` vuelve al diseño anterior (si el plugin lo sabe hacer);
 * - `stats` cuenta secciones por página, las fotos que usa cada una (y las repetidas), el kit, el encabezado y el pie;
 * - `reset` deja el sitio como estaba en `prepare` para el siguiente negocio.
 * Un aviso de PHP de IA Tools queda en /digi-sd/php-errors.log.
 */
defined( 'ABSPATH' ) || exit;
const DIGI_SD_DIR = '/digi-sd';
require_once '/digi-sd-src/fixtures.php';

add_filter( 'pre_wp_mail', '__return_true' );
add_filter( 'intermediate_image_sizes_advanced', function ( $s ) { return array_intersect_key( $s, array_flip( array( 'medium', 'medium_large' ) ) ); } );
set_error_handler(
	static function ( $no, $message, $file ) {
		if ( false !== strpos( (string) $file, 'digitalisimo.chatbot' ) ) {
			file_put_contents( DIGI_SD_DIR . '/php-errors.log', $no . ' ' . $message . ' @ ' . $file . "\n", FILE_APPEND );
		}
		return false;
	}
);
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$host = (string) wp_parse_url( (string) $url, PHP_URL_HOST );
		return in_array( $host, array( (string) wp_parse_url( home_url(), PHP_URL_HOST ), '127.0.0.1', 'localhost' ), true ) ? $pre : new WP_Error( 'digi_sd_offline', 'Sin red en el ensayo.' );
	},
	10,
	3
);

/** Los adjuntos que usa un árbol de Elementor (imágenes, galerías, fondos), sin contar el logo. */
function digi_sd_images( $data, array &$out ) {
	if ( ! is_array( $data ) ) {
		return;
	}
	if ( isset( $data['id'], $data['url'] ) && is_numeric( $data['id'] ) && false !== strpos( (string) $data['url'], '/uploads/' ) ) {
		$out[] = (int) $data['id'];
	}
	foreach ( $data as $v ) {
		digi_sd_images( $v, $out );
	}
}

function digi_sd_kit_id() {
	return (int) get_option( 'elementor_active_kit' );
}

function digi_sd_el( $type, array $settings ) {
	return array( 'id' => substr( md5( wp_rand() . microtime() ), 0, 7 ), 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => array() );
}

function digi_sd_box( array $elements, array $settings = array() ) {
	return array( 'id' => substr( md5( wp_rand() . microtime() ), 0, 7 ), 'elType' => 'container', 'settings' => $settings + array( 'content_width' => 'boxed', 'flex_direction' => 'row', 'flex_justify_content' => 'space-between', 'flex_align_items' => 'center' ), 'elements' => $elements, 'isInner' => false );
}

/** El diseño DIGITALÍSIMO que ya tenía el sitio (escenario con-kit). */
function digi_sd_old_design() {
	$kit = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
	$settings = (array) $kit->get_settings();
	$settings['system_colors'] = array(
		array( '_id' => 'primary', 'title' => 'Primario', 'color' => '#6C2BD9' ),
		array( '_id' => 'secondary', 'title' => 'Secundario', 'color' => '#1B0B3A' ),
		array( '_id' => 'text', 'title' => 'Texto', 'color' => '#2B2B2B' ),
		array( '_id' => 'accent', 'title' => 'Acento', 'color' => '#FF2E88' ),
	);
	$settings['system_typography'] = array(
		array( '_id' => 'primary', 'title' => 'Primario', 'typography_typography' => 'custom', 'typography_font_family' => 'Raleway', 'typography_font_weight' => '800' ),
		array( '_id' => 'secondary', 'title' => 'Secundario', 'typography_typography' => 'custom', 'typography_font_family' => 'Raleway', 'typography_font_weight' => '600' ),
		array( '_id' => 'text', 'title' => 'Texto', 'typography_typography' => 'custom', 'typography_font_family' => 'Raleway', 'typography_font_weight' => '400' ),
		array( '_id' => 'accent', 'title' => 'Acento', 'typography_typography' => 'custom', 'typography_font_family' => 'Raleway', 'typography_font_weight' => '700' ),
	);
	$settings['body_background_background'] = 'classic';
	$settings['body_background_color']       = '#F3EEFF';
	$kit->save( array( 'settings' => $settings ) );
	$menu = wp_create_nav_menu( 'Menú DIGITALÍSIMO' );
	$ids  = array();
	foreach ( array( 'header' => 'Encabezado DIGITALÍSIMO', 'footer' => 'Pie DIGITALÍSIMO' ) as $part => $title ) {
		$doc  = \Elementor\Plugin::$instance->documents->create( $part, array( 'post_title' => $title, 'post_status' => 'publish' ) );
		$bg   = array( 'background_background' => 'classic', 'background_color' => '#1B0B3A', 'padding' => array( 'unit' => 'px', 'top' => '18', 'right' => '20', 'bottom' => '18', 'left' => '20', 'isLinked' => false ) );
		$tree = 'header' === $part
			? array( digi_sd_box( array( digi_sd_el( 'heading', array( 'title' => 'DIGITALÍSIMO', 'header_size' => 'p', 'title_color' => '#FF2E88' ) ), digi_sd_el( 'nav-menu', array( 'menu' => 'menu-digitalisimo', 'color_menu_item' => '#FFFFFF' ) ), digi_sd_el( 'button', array( 'text' => 'Cotiza tu web', 'background_color' => '#FF2E88' ) ) ), $bg ) )
			: array( digi_sd_box( array( digi_sd_el( 'heading', array( 'title' => 'DIGITALÍSIMO · Diseño web', 'header_size' => 'p', 'title_color' => '#FFFFFF' ) ), digi_sd_el( 'text-editor', array( 'editor' => '<p>© DIGITALÍSIMO</p>', 'text_color' => '#FFFFFF' ) ) ), $bg ) );
		$doc->save( array( 'elements' => $tree ) );
		\ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager()->save_conditions( $doc->get_main_id(), array( array( 'type' => 'include', 'name' => 'general' ) ) );
		$ids[ $part ] = (int) $doc->get_main_id();
	}
	$loc = get_theme_mod( 'nav_menu_locations', array() );
	foreach ( array_keys( get_registered_nav_menus() ) as $l ) {
		$loc[ $l ] = (int) $menu;
	}
	set_theme_mod( 'nav_menu_locations', $loc );
	return $ids;
}

function digi_sd_base() {
	$kit = digi_sd_kit_id();
	return array(
		'kit'          => $kit,
		'kit_settings' => get_post_meta( $kit, '_elementor_page_settings', true ),
		'options'      => array( 'blogname' => get_option( 'blogname' ), 'blogdescription' => get_option( 'blogdescription' ), 'show_on_front' => get_option( 'show_on_front' ), 'page_on_front' => get_option( 'page_on_front' ), 'site_icon' => get_option( 'site_icon' ), 'digitalisimo_integrations_options' => get_option( 'digitalisimo_integrations_options', array() ) ),
		'mods'         => array( 'custom_logo' => get_theme_mod( 'custom_logo' ), 'nav_menu_locations' => get_theme_mod( 'nav_menu_locations', array() ) ),
		'old'          => get_option( 'digi_sd_old', array() ),
	);
}

function digi_sd_stats() {
	$build  = get_option( 'digitalisimo_ai_site_build', array() );
	$ready  = json_decode( (string) file_get_contents( DIGI_SD_DIR . '/ready.json' ), true );
	$biz    = (string) get_option( 'digi_sd_biz', '' );
	$photos = (array) ( $ready['biz'][ $biz ]['photos'] ?? array() );
	$pages  = array();
	$all    = array();
	foreach ( (array) ( $build['pages'] ?? array() ) as $key => $id ) {
		$data = json_decode( (string) get_post_meta( (int) $id, '_elementor_data', true ), true );
		$imgs = array();
		digi_sd_images( $data, $imgs );
		$imgs = array_values( array_intersect( $imgs, $photos ) );
		$all  = array_merge( $all, $imgs );
		$sig  = array();
		foreach ( (array) $data as $sec ) {
			$types = array();
			array_walk_recursive( $sec, function ( $v, $k ) use ( &$types ) { if ( 'widgetType' === $k ) { $types[] = $v; } } );
			$sig[] = implode( '+', array_unique( $types ) );
		}
		$pages[ $key ] = array( 'id' => (int) $id, 'status' => get_post_status( (int) $id ), 'sections' => is_array( $data ) ? count( $data ) : 0, 'images' => $imgs, 'signature' => $sig, 'preview' => get_preview_post_link( (int) $id ), 'url' => get_permalink( (int) $id ) );
	}
	$counts = array_count_values( $all );
	$kit    = (int) ( $build['kit'] ?? 0 );
	$base   = get_option( 'digi_sd_base', array() );
	return array(
		'biz'      => $biz,
		'pages'    => $pages,
		'photos'   => $photos,
		'repeated' => array_keys( array_filter( $counts, function ( $n ) { return $n > 1; } ) ),
		'unused'   => array_values( array_diff( $photos, $all ) ),
		'header'   => (int) ( $build['header'] ?? 0 ),
		'footer'   => (int) ( $build['footer'] ?? 0 ),
		'kit'      => $kit,
		'kit_status' => $kit ? get_post_status( $kit ) : '',
		'active_kit' => digi_sd_kit_id(),
		'base'     => array( 'kit' => (int) ( $base['kit'] ?? 0 ), 'old' => $base['old'] ?? array() ),
		'old_kit_same' => ! empty( $base['kit'] ) && get_post_meta( (int) $base['kit'], '_elementor_page_settings', true ) == $base['kit_settings'], // phpcs:ignore Universal.Operators.StrictComparisonOperators
		'old_parts' => array_map( function ( $id ) { return array( 'id' => (int) $id, 'status' => get_post_status( (int) $id ) ); }, (array) ( $base['old'] ?? array() ) ),
		'design'   => array( 'kit_settings' => $kit ? get_post_meta( $kit, '_elementor_page_settings', true ) : get_post_meta( digi_sd_kit_id(), '_elementor_page_settings', true ), 'style' => $build['design'] ?? null ),
		'home'     => home_url( '/' ),
		'palette'  => Digitalisimo_AI_Site_Builder::style( $build, Digitalisimo_AI_Site_Profile::get() )['palette'],
		// El color de la marca que debe llegar a los botones: el de la persona o el principal de su logo si no da para títulos.
		'accent'   => (string) ( digi_sd_fixtures()[ $biz ]['accent'] ?? ( digi_sd_fixtures()[ $biz ]['profile']['colors']['accent'] ?? '' ) ),
		'status'   => $build['status'] ?? '',
		'notes'    => $build['notes'] ?? array(),
		'logos_as_photos' => ! empty( $ready['biz'][ $biz ]['logos_as_photos'] ),
		'level'    => class_exists( 'Digitalisimo_AI_Site_Profile' ) && method_exists( 'Digitalisimo_AI_Site_Profile', 'level' ) ? Digitalisimo_AI_Site_Profile::level( Digitalisimo_AI_Site_Profile::get() ) : '',
	);
}

function digi_sd_reset() {
	global $wpdb;
	$build = get_option( 'digitalisimo_ai_site_build', array() );
	// Elementor pide confirmar antes de borrar cualquier kit (wp_die) salvo con force_delete_kit; y primero el de antes
	// vuelve a ser el activo.
	$_GET['force_delete_kit'] = 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$base0 = get_option( 'digi_sd_base', array() );
	if ( ! empty( $base0['kit'] ) ) {
		update_option( 'elementor_active_kit', (int) $base0['kit'] );
	}
	$ids   = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('_digitalisimo_ai_site','digi_sd_other')" );
	foreach ( $ids as $id ) {
		wp_delete_post( (int) $id, true );
	}
	if ( ! empty( $build['menu'] ) ) {
		wp_delete_nav_menu( (int) $build['menu'] );
	}
	foreach ( array( 'digitalisimo_ai_site_build', 'digitalisimo_ai_site_profile', 'digitalisimo_ai_site_profile_seo' ) as $o ) {
		delete_option( $o );
	}
	$base = get_option( 'digi_sd_base', array() );
	foreach ( (array) ( $base['options'] ?? array() ) as $k => $v ) {
		update_option( $k, $v );
	}
	foreach ( (array) ( $base['mods'] ?? array() ) as $k => $v ) {
		set_theme_mod( $k, $v );
	}
	if ( ! empty( $base['kit'] ) ) {
		update_option( 'elementor_active_kit', (int) $base['kit'] );
		update_post_meta( (int) $base['kit'], '_elementor_page_settings', $base['kit_settings'] );
	}
	foreach ( (array) ( $base['old'] ?? array() ) as $id ) {
		wp_update_post( array( 'ID' => (int) $id, 'post_status' => 'publish' ) );
	}
	if ( class_exists( '\Elementor\Plugin', false ) ) {
		\Elementor\Plugin::$instance->files_manager->clear_cache();
	}
	if ( class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
		\ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager()->get_cache()->regenerate();
	}
}

add_action(
	'wp_loaded',
	static function () {
		if ( ! isset( $_GET['digi_sd'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$token = trim( (string) @file_get_contents( DIGI_SD_DIR . '/token.txt' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( '' === $token || ! hash_equals( $token, (string) ( $_GET['token'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput
			wp_send_json( array( 'error' => 'token' ), 403 );
		}
		$what  = sanitize_key( (string) $_GET['digi_sd'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ready = json_decode( (string) file_get_contents( DIGI_SD_DIR . '/ready.json' ), true );
		wp_set_current_user( (int) $ready['admin'] );
		try {
			if ( 'login' === $what ) {
				wp_set_auth_cookie( (int) $ready['admin'], false );
				wp_send_json( array( 'ok' => true ) );
			}
			if ( 'prepare' === $what ) {
				// En un sitio real, entrar al escritorio ya hizo la transición única de Elements, que vacía el CSS. El ensayo no
				// lo abre: sin esto, su evento de cron cae a mitad de las capturas y una sale sin estilos.
				if ( class_exists( '\\Digitalisimo\\Elements\\Front\\Transition' ) ) {
					\Digitalisimo\Elements\Front\Transition::maybe_run();
				}
				$scenario = trim( (string) @file_get_contents( DIGI_SD_DIR . '/scenario.txt' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( 'con-kit' === $scenario && ! get_option( 'digi_sd_old' ) ) {
					update_option( 'digi_sd_old', digi_sd_old_design(), false );
				}
				update_option( 'digi_sd_base', digi_sd_base(), false );
				wp_send_json( array( 'ok' => true, 'scenario' => $scenario, 'base' => array( 'kit' => digi_sd_kit_id(), 'old' => get_option( 'digi_sd_old', array() ) ) ) );
			}
			if ( 'build' === $what ) {
				$biz = sanitize_key( (string) ( $_GET['biz'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$fx  = digi_sd_fixtures()[ $biz ];
				$p   = $fx['profile'];
				$p['logo']   = (int) $ready['biz'][ $biz ]['logo'];
				$p['images'] = $ready['biz'][ $biz ]['photos'];
				$p['portrait'] = (int) ( $ready['biz'][ $biz ]['portrait'] ?? 0 );
				update_option( 'digi_sd_biz', $biz, false );
				Digitalisimo_AI_Site_Profile::save( $p );
				$t0 = microtime( true );
				$s  = Digitalisimo_AI_Site_Builder::run_all( false );
				wp_send_json( array( 'summary' => is_wp_error( $s ) ? $s->get_error_message() : $s, 'seconds' => round( microtime( true ) - $t0, 1 ), 'stats' => digi_sd_stats() ) );
			}
			if ( 'publish' === $what ) {
				$s = Digitalisimo_AI_Site_Builder::publish();
				wp_send_json( array( 'summary' => is_wp_error( $s ) ? $s->get_error_message() : $s, 'stats' => digi_sd_stats() ) );
			}
			if ( 'expand' === $what ) {
				// «Ampliar sitio web» (como lo hace el Asistente: todos los pasos seguidos, sin IA).
				$s = Digitalisimo_AI_Site_Wizard::ability_edit( array( 'action' => 'expand' ) );
				wp_send_json( array( 'ok' => ! is_wp_error( $s ), 'summary' => is_wp_error( $s ) ? $s->get_error_message() : $s, 'stats' => digi_sd_stats() ) );
			}
			if ( 'revert' === $what ) {
				$s = method_exists( 'Digitalisimo_AI_Site_Builder', 'revert_design' ) ? Digitalisimo_AI_Site_Builder::revert_design() : new WP_Error( 'no', 'El plugin no sabe volver al diseño anterior.' );
				wp_send_json( array( 'ok' => ! is_wp_error( $s ), 'summary' => is_wp_error( $s ) ? $s->get_error_message() : $s, 'stats' => digi_sd_stats() ) );
			}
			if ( 'other' === $what ) {
				// Una página que no hizo el asistente: su título lo pone el tema.
				$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Página de la persona', 'post_content' => '<!-- wp:paragraph --><p>Texto de la persona.</p><!-- /wp:paragraph -->' ) );
				update_post_meta( $id, 'digi_sd_other', 1 );
				wp_send_json( array( 'url' => get_permalink( $id ), 'lang' => str_replace( '_', '-', get_option( 'WPLANG' ) ? get_option( 'WPLANG' ) : 'en_US' ) ) );
			}
			if ( 'stats' === $what ) {
				wp_send_json( digi_sd_stats() );
			}
			if ( 'reset' === $what ) {
				digi_sd_reset();
				wp_send_json( array( 'ok' => true, 'active_kit' => digi_sd_kit_id() ) );
			}
		} catch ( Throwable $e ) {
			wp_send_json( array( 'error' => $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() ), 500 );
		}
	}
);
