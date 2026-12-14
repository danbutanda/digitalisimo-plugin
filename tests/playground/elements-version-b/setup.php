<?php
/**
 * Preparación de elements-version-b.sh (dos pasos runPHP del blueprint, DIGI_STEP=install y content): instala
 * DIGITALÍSIMO Elements desde el ZIP de siempre (/digi-zips/normal.zip, con Plugin_Upgrader, como una subida), lo activa
 * (en toda la red con MULTI=1, que además crea un segundo sitio) y, en otra petición, crea contenido real del
 * constructor en cada sitio: una página con encabezado, botón, carrusel con lightbox, lista de
 * iconos, formulario y una plantilla de la biblioteca insertada con el widget «Plantilla», un borrador para publicar
 * desde el editor, una página del kit de ventas (la primera plantilla del catálogo, publicada) y los colores globales
 * del kit del sitio. Deja /digi-probe/setup.json con los ID y la contraseña de aplicación en /digi-probe/secrets.json.
 */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/misc.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
$dir = '/digi-probe';
try {
	$admin = get_user_by( 'login', 'admin' );
	wp_set_current_user( $admin->ID );
	$multi = is_multisite();
	if ( 'install' === getenv( 'DIGI_STEP' ) ) {
		// Paso 1: el ZIP de siempre, subido e instalado con Plugin_Upgrader, y activado (en toda la red con MULTI=1).
		wp_mkdir_p( WPMU_PLUGIN_DIR );
		copy( $dir . '/probe.php', WPMU_PLUGIN_DIR . '/digi-vb-probe.php' );
		// El ZIP de partida: el de siempre de este árbol o, en el ensayo de la flota, el publicado antes de la versión B.
		$start     = is_file( $dir . '/install-zip' ) ? preg_replace( '/[^a-z0-9-]/', '', (string) file_get_contents( $dir . '/install-zip' ) ) : 'normal';
		$skin      = new WP_Ajax_Upgrader_Skin();
		$installed = ( new Plugin_Upgrader( $skin ) )->install( '/digi-zips/' . $start . '.zip' );
		if ( true !== $installed ) {
			throw new RuntimeException( 'No se instaló el ZIP de siempre: ' . wp_json_encode( array( $installed, $skin->get_error_messages() ) ) );
		}
		$activated = activate_plugin( 'digitalisimo-elements/pro-elements.php', '', $multi );
		if ( is_wp_error( $activated ) ) {
			throw new RuntimeException( 'No se activó Elements: ' . $activated->get_error_message() );
		}
		if ( $multi ) {
			$second = wp_insert_site( array( 'domain' => get_network()->domain, 'path' => get_network()->path . 'sitio2/', 'title' => 'Sitio 2', 'user_id' => $admin->ID ) );
			if ( is_wp_error( $second ) ) {
				throw new RuntimeException( 'No se creó el segundo sitio: ' . $second->get_error_message() );
			}
		}
		return;
	}
	// Paso 2 (otra petición, con Elements ya cargado): el contenido de cada sitio.
	if ( ! class_exists( '\Elementor\Plugin' ) ) {
		throw new RuntimeException( 'Elements no cargó después de instalarlo.' );
	}
	$blogs = $multi ? array_map( 'intval', get_sites( array( 'fields' => 'ids', 'number' => 10 ) ) ) : array( get_current_blog_id() );
	$sites = array();
	foreach ( $blogs as $blog ) {
		if ( $multi ) {
			switch_to_blog( $blog );
		}
		$sites[ $blog ] = digi_vb_content( $blog );
		if ( $multi ) {
			restore_current_blog();
		}
	}
	add_filter( 'wp_is_application_passwords_available', '__return_true' );
	$created = WP_Application_Passwords::create_new_application_password( $admin->ID, array( 'name' => 'digi-vb' ) );
	if ( is_wp_error( $created ) ) {
		throw new RuntimeException( 'Sin contraseña de aplicación: ' . $created->get_error_message() );
	}
	file_put_contents( $dir . '/secrets.json', wp_json_encode( array( 'password' => $created[0] ) ) );
	file_put_contents( $dir . '/setup.json', wp_json_encode( array( 'multi' => $multi, 'sites' => $sites, 'version' => get_plugin_data( WP_PLUGIN_DIR . '/digitalisimo-elements/pro-elements.php', false, false )['Version'], 'versions' => 'WordPress ' . $GLOBALS['wp_version'] . ' · PHP ' . PHP_VERSION ) ) );
} catch ( Throwable $e ) {
	file_put_contents( $dir . '/setup-error.txt', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
}

/** Contenido del constructor de un sitio. @return array ID y rutas. */
function digi_vb_content( int $blog ): array {
	update_option( 'elementor_mcp_enabled', true );
	update_option( 'permalink_structure', '' );
	$builder = static function ( int $id, array $data, string $type = 'wp-page' ) {
		update_post_meta( $id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $id, '_elementor_template_type', $type );
		update_post_meta( $id, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '4.3.5' );
		update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
	};
	// Colores globales del kit del sitio (CSS generado del kit).
	$kit = (int) get_option( 'elementor_active_kit' );
	if ( $kit ) {
		$settings                  = (array) get_post_meta( $kit, '_elementor_page_settings', true );
		$settings['system_colors'] = array(
			array( '_id' => 'primary', 'title' => 'Primario', 'color' => '#0B3D91' ),
			array( '_id' => 'secondary', 'title' => 'Secundario', 'color' => '#F2A900' ),
			array( '_id' => 'text', 'title' => 'Texto', 'color' => '#222222' ),
			array( '_id' => 'accent', 'title' => 'Acento', 'color' => '#D7263D' ),
		);
		update_post_meta( $kit, '_elementor_page_settings', $settings );
	}
	$upload = wp_upload_bits( 'banner-' . $blog . '.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' ) );
	$img    = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'banner', 'post_status' => 'inherit' ), $upload['file'] );
	$url    = wp_get_attachment_url( $img );
	// Una plantilla de la biblioteca (sección) que la página inserta con el widget «Plantilla».
	$tpl = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Bloque de oferta' ) );
	wp_set_object_terms( $tpl, 'section', 'elementor_library_type' );
	$builder(
		$tpl,
		array(
			array( 'id' => 'a1b2c3d', 'elType' => 'container', 'settings' => array( 'background_background' => 'classic', 'background_color' => '#F5F1E8' ), 'elements' => array(
				array( 'id' => 'a1b2c3e', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Oferta de la plantilla', '__globals__' => array( 'title_color' => 'globals/colors?id=primary' ) ), 'elements' => array() ),
				array( 'id' => 'a1b2c3f', 'elType' => 'widget', 'widgetType' => 'divider', 'settings' => array( 'style' => 'curly', 'look' => 'line' ), 'elements' => array() ),
			) ),
		),
		'section'
	);
	$data = array(
		array( 'id' => 'c0ffee1', 'elType' => 'container', 'settings' => array( 'shape_divider_top' => 'waves' ), 'elements' => array(
			array( 'id' => 'h0000a1', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Prueba de la versión B' ), 'elements' => array() ),
			array( 'id' => 'b0000a2', 'elType' => 'widget', 'widgetType' => 'button', 'settings' => array( 'text' => 'Comprar', 'link' => array( 'url' => '#' ), '__globals__' => array( 'background_color' => 'globals/colors?id=accent' ) ), 'elements' => array() ),
			array( 'id' => 'c0000a3', 'elType' => 'widget', 'widgetType' => 'image-carousel', 'settings' => array( 'carousel' => array( array( 'id' => $img, 'url' => $url ), array( 'id' => $img, 'url' => $url ) ), 'link_to' => 'file', 'open_lightbox' => 'yes' ), 'elements' => array() ),
			array( 'id' => 'i0000a4', 'elType' => 'widget', 'widgetType' => 'icon-list', 'settings' => array( 'icon_list' => array( array( 'text' => 'Uno', '_id' => 'aa1', 'selected_icon' => array( 'value' => 'fas fa-check', 'library' => 'fa-solid' ) ) ) ), 'elements' => array() ),
			array( 'id' => 'f0000a5', 'elType' => 'widget', 'widgetType' => 'form', 'settings' => array( 'form_name' => 'Contacto' ), 'elements' => array() ),
			array( 'id' => 't0000a6', 'elType' => 'widget', 'widgetType' => 'template', 'settings' => array( 'template_id' => (string) $tpl ), 'elements' => array() ),
		) ),
	);
	$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'digi-vb', 'post_name' => 'digi-vb' ) );
	$builder( $page, $data );
	$draft = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'digi-vb-borrador', 'post_name' => 'digi-vb-borrador' ) );
	$builder( $draft, array( $data[0] ) );
	update_post_meta( $draft, '_wp_page_template', 'elementor_canvas' );
	// Kit de ventas: la primera plantilla del catálogo, creada como lo hace la herramienta del MCP y publicada.
	$sales = 0;
	$sales_hash = '';
	if ( class_exists( '\Digitalisimo\Elements\Sales\Catalog' ) && class_exists( '\Digitalisimo\Elements\Sales\Pages' ) ) {
		$ids  = \Digitalisimo\Elements\Sales\Catalog::ids();
		$tpl0 = $ids ? \Digitalisimo\Elements\Sales\Catalog::load( (string) $ids[0], \Digitalisimo\Elements\Sales\Catalog::variant() ) : null;
		if ( is_array( $tpl0 ) ) {
			$sales_hash = md5( wp_json_encode( $tpl0['content'] ) );
			$made       = \Digitalisimo\Elements\Sales\Pages::create( 'digi-vb-venta', $tpl0['content'] );
			if ( is_array( $made ) && ! empty( $made['id'] ) ) {
				$sales = (int) $made['id'];
				wp_update_post( array( 'ID' => $sales, 'post_status' => 'publish' ) );
			}
		}
	}
	if ( ! $sales ) {
		throw new RuntimeException( 'No se creó la página del kit de ventas en el sitio ' . $blog );
	}
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $page );
	return array( 'home' => home_url( '/' ), 'page' => $page, 'draft' => $draft, 'template' => $tpl, 'sales' => $sales, 'sales_hash' => $sales_hash, 'image' => $url );
}
