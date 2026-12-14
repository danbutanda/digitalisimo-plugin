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
 * - plantillas (termina con `die`): la acción en lote «Exportar» de Plantillas con la marca en vigor; la descarga se
 *   guarda en plantillas.zip;
 * - importar-plantillas: con la marca apagada, ese ZIP entra como «Importar plantillas» de la biblioteca.
 * - sesion: cookie y nonce `bulk-posts` para los pasos de edit.php (brand-exports/edit-php.php).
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
		// El núcleo sólo arma el importador de kits si el usuario ya puede `manage_options` en `init`: los pasos
		// siguientes entran como el administrador desde `plugins_loaded`.
		wp_mkdir_p( WPMU_PLUGIN_DIR );
		file_put_contents( WPMU_PLUGIN_DIR . '/digi-probe-user.php', "<?php\nadd_action( 'plugins_loaded', static function () { wp_set_current_user( 1 ); }, 0 );\n" );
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

	if ( 'sesion' === $step ) {
		// Una sesión de verdad para edit.php (cookie y nonce `bulk-posts` de esa sesión), sólo en este Playground.
		$ids     = json_decode( (string) file_get_contents( $dir . '/ids.json' ), true );
		$expires = time() + DAY_IN_SECONDS;
		$token   = WP_Session_Tokens::get_instance( 1 )->create( $expires );
		$cookies = array(
			AUTH_COOKIE      => wp_generate_auth_cookie( 1, $expires, 'auth', $token ),
			LOGGED_IN_COOKIE => wp_generate_auth_cookie( 1, $expires, 'logged_in', $token ),
		);
		$_COOKIE[ LOGGED_IN_COOKIE ] = $cookies[ LOGGED_IN_COOKIE ];
		file_put_contents( $dir . '/sesion.json', wp_json_encode( array( 'cookies' => $cookies, 'nonce' => wp_create_nonce( 'bulk-posts' ), 'template' => (int) $ids['template'], 'bulk_action' => 'elementor_export_multiple_templates' ) ) );
		update_option( 'digitalisimo_elements_marca', array( 'mode' => 'on', 'force' => true ) );
		$log( 'OK sesión para edit.php' );
	}

	if ( 'plantillas' === $step ) {
		$ids = json_decode( (string) file_get_contents( $dir . '/ids.json' ), true );
		update_option( 'digitalisimo_elements_marca', array( 'mode' => 'on', 'force' => true ) );
		@unlink( $dir . '/plantillas.zip' );
		// La descarga vacía un búfer (`ob_end_flush()`, como el núcleo); el de fuera escribe en el archivo todo lo que le llega.
		ob_start(
			static function ( $chunk ) use ( $dir ) {
				file_put_contents( $dir . '/plantillas.zip', $chunk, FILE_APPEND );
				return '';
			},
			1
		);
		ob_start();
		// Como edit.php con la acción en lote: el núcleo (10) o Elements (5) responden con el ZIP y `die`.
		apply_filters( 'handle_bulk_actions-edit-elementor_library', admin_url( 'edit.php?post_type=elementor_library' ), 'elementor_export_multiple_templates', array( (int) $ids['template'] ) );
		$log( 'FALLA la acción en lote no respondió con un ZIP' );
	}

	if ( 'importar-plantillas' === $step ) {
		$out = (string) @file_get_contents( $dir . '/plantillas.zip' );
		$log( ( 'PK' === substr( $out, 0, 2 ) ? 'OK' : 'FALLA' ) . ' ZIP de varias plantillas: ' . strlen( $out ) . ' bytes' );
		// Con la marca apagada, como «Importar plantillas» de la biblioteca.
		update_option( 'digitalisimo_elements_marca', array( 'mode' => 'off', 'force' => false ) );
		copy( $dir . '/plantillas.zip', $dir . '/plantillas-subida.zip' );
		$source = \Elementor\Plugin::$instance->templates_manager->get_source( 'local' );
		$items  = $source->import_template( 'dg-templates.zip', $dir . '/plantillas-subida.zip' );
		if ( ! is_wp_error( $items ) && ! $items ) {
			// En Playground la extracción del núcleo (`extract_and_validate_zip`) no da archivos ni con los nombres del
			// núcleo (comprobado: el mismo ZIP como elementor-templates.zip da 0): cada entrada se importa como el núcleo
			// lo hace con cada archivo del ZIP (`import_single_template`), como JSON.
			$zip = new ZipArchive();
			$zip->open( $dir . '/plantillas.zip' );
			for ( $i = 0; $i < $zip->numFiles; $i++ ) {
				$name = $zip->getNameIndex( $i );
				file_put_contents( $dir . '/' . basename( $name ), $zip->getFromIndex( $i ) );
				$one = $source->import_template( basename( $name ), $dir . '/' . basename( $name ) );
				$items = is_wp_error( $one ) ? $one : array_merge( (array) $items, $one );
			}
			$log( 'INFO el ZIP entra entrada por entrada (Playground no extrae ZIP en la biblioteca)' );
		}
		if ( is_wp_error( $items ) || ! $items ) {
			$log( 'FALLA el ZIP de plantillas no se importó: ' . ( is_wp_error( $items ) ? $items->get_error_message() : 'vacío' ) );
		} else {
			foreach ( $items as $item ) {
				$id   = (int) ( $item['template_id'] ?? 0 );
				$data = (string) get_post_meta( $id, '_elementor_data', true );
				$ok   = 'page' === get_post_meta( $id, '_elementor_template_type', true ) && false !== strpos( $data, 'de Elementor (texto del cliente)' );
				$log( ( $ok ? 'OK' : 'FALLA' ) . " plantilla importada del ZIP {$id}: tipo " . get_post_meta( $id, '_elementor_template_type', true ) . ', datos ' . strlen( $data ) . ' bytes' );
			}
		}
	}

	if ( 'importar' === $step ) {
		update_option( 'digitalisimo_elements_marca', array( 'mode' => 'off', 'force' => false ) );
		$active = \Digitalisimo\Elements\Marca\Toggle::active();
		$log( ( $active ? 'FALLA' : 'OK' ) . ' marca apagada para importar' );
		$before = get_posts( array( 'post_type' => 'elementor_library', 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any' ) );
		$pages  = get_posts( array( 'post_type' => 'page', 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any' ) );
		$result = \Digitalisimo\Elements\Import\Kits\Session::import_file( $dir . '/kit-cli.zip', array( 'mode' => 'add' ) );
		$after  = get_posts( array( 'post_type' => 'elementor_library', 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any' ) );
		$new    = array_values( array_diff( $after, $before ) );
		$log( ( $new ? 'OK' : 'FALLA' ) . ' el kit con nombres propios se importó con la marca apagada: plantillas nuevas ' . wp_json_encode( $new ) . ', sesión ' . ( $result['session'] ?? '' ) );
		$new_pages = array_values( array_diff( get_posts( array( 'post_type' => 'page', 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any' ) ), $pages ) );
		$log( ( $new_pages ? 'OK' : 'FALLA' ) . ' páginas nuevas del kit: ' . wp_json_encode( $new_pages ) );
		foreach ( $new_pages as $id ) {
			if ( ! get_post_meta( $id, '_elementor_data', true ) ) {
				continue; // Las páginas de WordPress sin el constructor (la de ejemplo) no llevan plantilla de página.
			}
			$tpl = get_post_meta( $id, '_wp_page_template', true );
			$log( ( 'elementor_canvas' === $tpl ? 'OK' : 'FALLA' ) . " página {$id}: _wp_page_template={$tpl}, datos=" . strlen( (string) get_post_meta( $id, '_elementor_data', true ) ) . ' bytes' );
		}
		foreach ( $new as $id ) {
			// La plantilla de página y la categoría de una plantilla de la biblioteca no viajan en el kit del núcleo (igual con
			// Elements de main y la marca apagada): sólo se anotan.
			$tpl = get_post_meta( $id, '_wp_page_template', true );
			$log( ( 'page' === get_post_meta( $id, '_elementor_template_type', true ) ? 'OK' : 'FALLA' ) . " plantilla {$id}: _wp_page_template={$tpl}, tipo=" . get_post_meta( $id, '_elementor_template_type', true ) . ', datos=' . strlen( (string) get_post_meta( $id, '_elementor_data', true ) ) . ' bytes, categorías=' . wp_json_encode( wp_get_object_terms( $id, 'elementor_library_category', array( 'fields' => 'names' ) ) ) );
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
