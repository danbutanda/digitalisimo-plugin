<?php
/**
 * Preparación de ia-classic-style.sh (paso runPHP del blueprint, dos veces: activar y crear): Elements, IA Tools y el tema de DIGITALÍSIMO; un menú de
 * nueve enlaces y una cabecera de piezas clásicas (contenedor, nombre, `digitalisimo-nav-menu` y buscador) en todo el
 * sitio, con letra de 20 px heredada de la tipografía del sitio: el menú sale en varias filas. Deja ready.json.
 */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_set_current_user( 1 );
$dir = '/digi-estilo';
try {
	switch_theme( 'digitalisimo-theme' );
	foreach ( array( 'digitalisimo-elements/pro-elements.php', 'digitalisimo.chatbot/digitalisimo-chatbot.php' ) as $plugin ) {
		$done = activate_plugin( $plugin );
		if ( is_wp_error( $done ) ) {
			throw new RuntimeException( $plugin . ': ' . $done->get_error_message() );
		}
	}
	if ( ! class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
		return; // Primera vuelta: recién activados; el contenido, en la segunda, con todo cargado.
	}
	update_option( 'elementor_onboarded', true );
	update_option( 'elementor_mcp_enabled', true );
	update_option( 'permalink_structure', '' );
	update_option( 'digitalisimo_ai_options', array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => 'sk-ant-FALSA-0123456789abcdefABCDEF', 'url' => '' ) ) ), false );
	$menu = wp_create_nav_menu( 'Principal' );
	foreach ( array( 'Inicio', 'Servicios', 'Productos', 'Promociones', 'Sucursales', 'Preguntas', 'Noticias', 'Nosotros', 'Contacto' ) as $i => $title ) {
		wp_update_nav_menu_item( $menu, 0, array( 'menu-item-title' => $title, 'menu-item-url' => 'http://ejemplo.test/' . $i, 'menu-item-status' => 'publish' ) );
	}
	$home = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inicio', 'post_content' => 'Hola' ) );
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $home );
	$head = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Cabecera principal' ) );
	wp_set_object_terms( $head, 'header', 'elementor_library_type' );
	$row = array( 'elType' => 'widget', 'elements' => array() );
	foreach ( array(
		'_elementor_edit_mode'     => 'builder',
		'_elementor_template_type' => 'header',
		'_elementor_version'       => '3.30.0',
		'_elementor_data'          => wp_slash( wp_json_encode( array(
			array(
				'id' => 'caja001', 'elType' => 'container', 'isInner' => false,
				'settings' => array( 'flex_direction' => 'row', 'flex_direction_mobile' => 'row', 'flex_align_items' => 'center', 'flex_wrap' => 'nowrap' ),
				'elements' => array(
					array( 'id' => 'logo001', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Mi negocio', '_element_width' => 'auto' ) ) + $row,
					array( 'id' => 'menu001', 'widgetType' => 'digitalisimo-nav-menu', 'settings' => array( 'menu' => 'principal' ) ) + $row,
					array( 'id' => 'busc001', 'widgetType' => 'digitalisimo-search-form', 'settings' => array( '_element_width' => 'initial', '_element_custom_width' => array( 'unit' => 'px', 'size' => 140, 'sizes' => array() ) ) ) + $row,
				),
			),
		) ) ),
	) as $key => $value ) {
		update_post_meta( $head, $key, $value );
	}
	// La tipografía principal del sitio, a 20 px.
	$kit   = (int) get_option( 'elementor_active_kit' );
	$fonts = get_post_meta( $kit, '_elementor_page_settings', true );
	$fonts = is_array( $fonts ) ? $fonts : array();
	$fonts['system_typography'] = array( array( '_id' => 'primary', 'title' => 'Primary', 'typography_typography' => 'custom', 'typography_font_family' => 'Verdana', 'typography_font_weight' => '600', 'typography_font_size' => array( 'unit' => 'px', 'size' => 20, 'sizes' => array() ) ) );
	update_post_meta( $kit, '_elementor_page_settings', $fonts );
	\ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager()->save_conditions( $head, array( array( 'include', 'general' ) ) );
	file_put_contents( $dir . '/ready.json', wp_json_encode( array( 'cabecera' => $head, 'kit' => $kit, 'wp' => $GLOBALS['wp_version'], 'php' => PHP_VERSION ) ) );
} catch ( Throwable $e ) {
	file_put_contents( $dir . '/setup-error.txt', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
}
