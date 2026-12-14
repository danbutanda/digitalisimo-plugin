<?php
/**
 * Pasos de brand-exports.sh (un runPHP por paso, con `$GLOBALS['digi_step']`). Cada uno anota en
 * /digi-probe/result.txt «OK …» o «FALLA …».
 *
 * - preparar: Elements activo, la marca propia en vigor (forzada), una plantilla de sección con categoría y plantilla
 *   de página `elementor_canvas`, y una página del constructor con la misma plantilla de página;
 * - kits: el kit por la App (REST `import-export-customization/export`, el filtro `export-result`) y por WP-CLI
 *   (`Session::export_file()`), con la marca en vigor;
 * - importar: con la marca apagada, el kit de WP-CLI entra con los nombres del motor;
 * - plantillas (el último: termina con `die`): la acción en lote «Exportar» de Plantillas con la marca en vigor; al
 *   cerrar, la salida se guarda y el ZIP se importa como «Importar plantillas» de la biblioteca.
 */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
$dir  = '/digi-probe';
$step = (string) ( $GLOBALS['digi_step'] ?? '' );
$log  = static function ( string $line ) use ( $dir ) {
	file_put_contents( $dir . '/result.txt', $line . "\n", FILE_APPEND );
};
wp_set_current_user( 1 );

try {
	if ( 'preparar' === $step ) {
		$on = activate_plugin( 'digitalisimo-elements/pro-elements.php' );
		if ( is_wp_error( $on ) ) {
			throw new RuntimeException( 'No se activó Elements: ' . $on->get_error_message() );
		}
		update_option( 'digitalisimo_elements_marca', array( 'mode' => 'on', 'force' => true ) );
		$data = wp_slash( wp_json_encode( array( array( 'id' => 'c0ffee1', 'elType' => 'container', 'settings' => array( 'css_classes' => 'mi-clase' ), 'elements' => array( array( 'id' => 'h0000a1', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Guía de Elementor (texto del cliente)' ), 'elements' => array() ) ) ) ) ) );
		$tpl  = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Plantilla de prueba' ) );
		update_post_meta( $tpl, '_elementor_edit_mode', 'builder' );
		update_post_meta( $tpl, '_elementor_template_type', 'page' );
		update_post_meta( $tpl, '_elementor_version', ELEMENTOR_VERSION );
		update_post_meta( $tpl, '_elementor_data', $data );
		update_post_meta( $tpl, '_wp_page_template', 'elementor_canvas' );
		wp_set_object_terms( $tpl, 'page', 'elementor_library_type' );
		wp_set_object_terms( $tpl, 'Landing', 'elementor_library_category' );
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inicio de prueba' ) );
		update_post_meta( $page, '_elementor_edit_mode', 'builder' );
		update_post_meta( $page, '_elementor_template_type', 'wp-page' );
		update_post_meta( $page, '_elementor_version', ELEMENTOR_VERSION );
		update_post_meta( $page, '_elementor_data', $data );
		update_post_meta( $page, '_wp_page_template', 'elementor_canvas' );
		file_put_contents( $dir . '/ids.json', wp_json_encode( array( 'template' => $tpl, 'page' => $page ) ) );
		$log( 'OK preparado: plantilla ' . $tpl . ', página ' . $page );
	}

	if ( 'kits' === $step ) {
		$active = \Digitalisimo\Elements\Marca\Toggle::active();
		$log( ( $active ? 'OK' : 'FALLA' ) . ' marca en vigor: ' . ( $active ? 'sí' : 'no' ) );
		// La App: la ruta REST del 3.0 (con el contexto de Elements, que añade su carpeta `digitalisimo/`).
		$request = new WP_REST_Request( 'POST', '/elementor/v1/import-export-customization/export' );
		$request->set_body_params(
			array(
				'include'       => array( 'templates', 'content', 'settings' ),
				'kitInfo'       => array( 'title' => 'Kit de prueba', 'description' => '', 'source' => 'file' ),
				'customization' => array( 'settings' => null, 'templates' => null, 'content' => null, 'plugins' => null ),
			)
		);
		$response = rest_do_request( $request );
		$body     = $response->get_data();
		$file     = is_array( $body ) ? ( $body['data']['file'] ?? $body['file'] ?? null ) : null;
		if ( is_string( $file ) ) {
			file_put_contents( $dir . '/kit-app.zip', base64_decode( $file ) );
			$log( 'OK kit de la App: ' . strlen( $file ) . ' bytes en base64' );
		} else {
			$log( 'FALLA kit de la App: ' . $response->get_status() . ' ' . substr( wp_json_encode( $body ), 0, 400 ) );
		}
		$cli = \Digitalisimo\Elements\Import\Kits\Session::export_file( $dir . '/kit-cli.zip', array( 'title' => 'Kit de prueba' ) );
		$log( ( is_file( $dir . '/kit-cli.zip' ) ? 'OK' : 'FALLA' ) . ' kit de WP-CLI: ' . ( is_file( $dir . '/kit-cli.zip' ) ? filesize( $dir . '/kit-cli.zip' ) . ' bytes' : wp_json_encode( $cli ) ) );
	}

	if ( 'plantillas' === $step ) {
		$ids = json_decode( (string) file_get_contents( $dir . '/ids.json' ), true );
		update_option( 'digitalisimo_elements_marca', array( 'mode' => 'on', 'force' => true ) );
		ob_start();
		register_shutdown_function(
			static function () use ( $dir, $log ) {
				$out = '';
				while ( ob_get_level() > 0 ) {
					$out = ob_get_clean() . $out;
				}
				file_put_contents( $dir . '/plantillas.zip', $out );
				$log( ( 'PK' === substr( $out, 0, 2 ) ? 'OK' : 'FALLA' ) . ' ZIP de varias plantillas: ' . strlen( $out ) . ' bytes' );
				try {
				// El ZIP de varias plantillas, como «Importar plantillas» de la biblioteca.
				copy( $dir . '/plantillas.zip', $dir . '/plantillas-subida.zip' );
				$source = \Elementor\Plugin::$instance->templates_manager->get_source( 'local' );
				$items  = $source->import_template( 'dg-templates.zip', $dir . '/plantillas-subida.zip' );
				if ( is_wp_error( $items ) || ! $items ) {
					$log( 'FALLA el ZIP de plantillas no se importó: ' . ( is_wp_error( $items ) ? $items->get_error_message() : 'vacío' ) );
				} else {
					foreach ( $items as $item ) {
						$id  = (int) ( $item['template_id'] ?? 0 );
						$tpl = get_post_meta( $id, '_wp_page_template', true );
						$log( ( 'elementor_canvas' === $tpl ? 'OK' : 'FALLA' ) . " plantilla importada del ZIP {$id}: _wp_page_template={$tpl}" );
					}
				}
				} catch ( \Throwable $e ) {
					$log( 'FALLA importar el ZIP de plantillas: ' . $e->getMessage() );
				}
			}
		);
		// Como edit.php con la acción en lote: el núcleo (10) o Elements (5) responden con el ZIP y `die`.
		apply_filters( 'handle_bulk_actions-edit-elementor_library', admin_url( 'edit.php?post_type=elementor_library' ), 'elementor_export_multiple_templates', array( (int) $ids['template'] ) );
		$log( 'FALLA la acción en lote no respondió con un ZIP' );
	}

	if ( 'importar' === $step ) {
		update_option( 'digitalisimo_elements_marca', array( 'mode' => 'off', 'force' => false ) );
		$active = \Digitalisimo\Elements\Marca\Toggle::active();
		$log( ( $active ? 'FALLA' : 'OK' ) . ' marca apagada para importar' );
		$before = get_posts( array( 'post_type' => 'elementor_library', 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any' ) );
		$result = \Digitalisimo\Elements\Import\Kits\Session::import_file( $dir . '/kit-cli.zip', array( 'mode' => 'add' ) );
		$after  = get_posts( array( 'post_type' => 'elementor_library', 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any' ) );
		$new    = array_values( array_diff( $after, $before ) );
		$log( ( $new ? 'OK' : 'FALLA' ) . ' el kit con nombres propios se importó con la marca apagada: plantillas nuevas ' . wp_json_encode( $new ) . ', sesión ' . ( $result['session'] ?? '' ) );
		foreach ( $new as $id ) {
			$tpl = get_post_meta( $id, '_wp_page_template', true );
			$log( ( 'elementor_canvas' === $tpl ? 'OK' : 'FALLA' ) . " plantilla {$id}: _wp_page_template={$tpl}, tipo=" . get_post_meta( $id, '_elementor_template_type', true ) . ', datos=' . strlen( (string) get_post_meta( $id, '_elementor_data', true ) ) . ' bytes, categorías=' . wp_json_encode( wp_get_object_terms( $id, 'elementor_library_category', array( 'fields' => 'names' ) ) ) );
		}
		$errors = 0;
		foreach ( (array) ( $result['report']['items'] ?? array() ) as $item ) {
			if ( is_array( $item ) && in_array( $item['level'] ?? '', array( 'error' ), true ) ) {
				++$errors;
				$log( 'AVISO del informe: ' . wp_json_encode( $item ) );
			}
		}
		$log( ( 0 === $errors ? 'OK' : 'FALLA' ) . " errores en el informe del kit: {$errors}" );
	}
} catch ( \Throwable $e ) {
	$log( 'FALLA ' . $step . ': ' . get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
}
