<?php
/**
 * Sonda del ensayo de fuentes locales y widgets globales con `draft` (mu-plugin; sólo con el token de
 * /digi-probe/token.txt). Corre en `wp_loaded`, con las herramientas del MCP ya registrables:
 * - `?digi_fyg=seed`: una plantilla de widget (un titular); las fuentes locales de una familia como las deja el núcleo,
 *   pero con las direcciones de OTRO dominio en la hoja (un sitio que cambió de dominio) y una página que usa esa
 *   familia; y cinco páginas con tres instancias globales (A, la de PRO, y B, la propia, guardan lo mismo que la
 *   plantilla; C guarda un cambio pendiente): G y R publicadas con un autoguardado marcado `draft` (como el del editor),
 *   J en borrador con las marcas, H publicada con las marcas (un sitio de antes) y L, un bucle de colección V4 cuya
 *   plantilla de elemento lleva una instancia con `draft`;
 * - `?digi_fyg=act`: lo que publica sin el editor: `publish-document` del MCP sobre G, restaurar el autoguardado de R,
 *   publicar J desde WordPress y un guardado del MCP (`Document_Mutator::save_as_draft()`) sobre H;
 * - `?digi_fyg=state`: las instancias guardadas de cada página (y del autoguardado de H) y el estado de las fuentes.
 */
defined( 'ABSPATH' ) || exit;
add_action( 'wp_loaded', static function () {
	$step = isset( $_GET['digi_fyg'] ) ? sanitize_key( wp_unslash( $_GET['digi_fyg'] ) ) : '';
	if ( '' === $step ) {
		return;
	}
	$token = trim( (string) @file_get_contents( '/digi-probe/token.txt' ) );
	if ( '' === $token || ! hash_equals( $token, (string) ( $_GET['token'] ?? '' ) ) ) {
		wp_send_json( array( 'error' => 'token' ), 403 );
	}
	wp_set_current_user( 1 );
	$uploads   = wp_get_upload_dir();
	$fonts_dir = $uploads['basedir'] . '/elementor/google-fonts';
	$fonts_url = $uploads['baseurl'] . '/elementor/google-fonts';
	$old_url   = 'https://dominio-viejo.example/wp-content/uploads/elementor/google-fonts';
	$files     = array( 'roboto-1a2b3c4d.woff2', 'roboto-5e6f7a8b.woff2' );
	$instances = static function ( $post_id ) {
		$out  = array();
		$tree = json_decode( (string) get_post_meta( $post_id, '_elementor_data', true ), true );
		$walk = static function ( $elements ) use ( &$walk, &$out ) {
			foreach ( (array) $elements as $element ) {
				if ( isset( $element['templateID'] ) ) {
					$out[ $element['id'] ] = array( 'widgetType' => $element['widgetType'] ?? '', 'draft' => ! empty( $element['draft'] ), 'templateID' => (int) $element['templateID'], 'title' => $element['settings']['title'] ?? '' );
				}
				$walk( $element['elements'] ?? array() );
			}
		};
		$walk( $tree );
		return $out;
	};

	if ( 'seed' === $step ) {
		$doc = static function ( $type, $title, $template_type, array $elements, $status = 'publish' ) {
			$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => $status, 'post_title' => $title ) );
			update_post_meta( $id, '_elementor_edit_mode', 'builder' );
			update_post_meta( $id, '_elementor_template_type', $template_type );
			update_post_meta( $id, '_elementor_version', ELEMENTOR_VERSION );
			update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $elements ) ) );
			if ( 'elementor_library' === $type ) {
				wp_set_object_terms( $id, $template_type, 'elementor_library_type' );
			}
			return $id;
		};
		$widget = static function ( $id, $type, array $settings, array $extra = array() ) {
			return array_merge( array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => array() ), $extra );
		};
		$settings = array( 'title' => 'Titular de la plantilla', 'title_color' => '#00FF00' );
		$pending  = array( 'title' => 'Cambio pendiente', 'title_color' => '#00FF00' );
		$template = $doc( 'elementor_library', 'Global titular', 'widget', array( $widget( 'a1b2c3d', 'heading', $settings ) ) );
		update_post_meta( $template, '_elementor_template_widget_type', 'heading' );
		// Las tres instancias de una página, como las guarda «Publicar» del editor (sin marca) o su autoguardado (con ella).
		$tree = static function ( $prefix, $draft ) use ( $widget, $template, $settings, $pending ) {
			$extra = array( 'templateID' => $template, 'originalWidgetType' => 'heading' ) + ( $draft ? array( 'draft' => true ) : array() );
			return array(
				array(
					'id' => $prefix . 'c0ffee', 'elType' => 'container', 'settings' => array(), 'isInner' => false,
					'elements' => array(
						$widget( $prefix . 'aaaaa1', 'global', $settings, $extra ),
						$widget( $prefix . 'bbbbb2', 'digitalisimo-global', $settings, $extra ),
						$widget( $prefix . 'ccccc3', 'global', $draft ? $pending : $settings, $extra ),
					),
				),
			);
		};
		$with_autosave = static function ( $prefix, $title ) use ( $doc, $tree ) {
			$id       = $doc( 'page', $title, 'wp-page', $tree( $prefix, false ) );
			$autosave = \Elementor\Plugin::$instance->documents->get( $id )->get_autosave( 1, true );
			update_metadata( 'post', $autosave->get_post()->ID, '_elementor_data', wp_slash( wp_json_encode( $tree( $prefix, true ) ) ) );
			return array( $id, $autosave->get_post()->ID );
		};
		list( $g, $g_auto ) = $with_autosave( 'g', 'Publicada con autoguardado (MCP)' );
		list( $r, $r_auto ) = $with_autosave( 'r', 'Publicada con autoguardado (revision)' );
		$j = $doc( 'page', 'Borrador del editor', 'wp-page', $tree( 'j', true ), 'draft' );
		$h = $doc( 'page', 'Publicada con marcas', 'wp-page', $tree( 'h', true ) );
		// El bucle de colección V4 con sus ajustes por defecto (entradas): su plantilla de elemento lleva una instancia
		// con la marca (con un cambio pendiente, para distinguir lo que pinta) y un titular normal.
		foreach ( array( 'Entrada uno', 'Entrada dos' ) as $title ) {
			wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $title ) );
		}
		$loop = array(
			array(
				'id' => 'l0loop1', 'elType' => 'e-collection-loop', 'settings' => array(), 'elements' => array(
					array(
						'id' => 'l0layo1', 'elType' => 'e-collection-loop-layout', 'settings' => array(), 'elements' => array(
							array(
								'id' => 'l0item1', 'elType' => 'e-collection-loop-item', 'settings' => array(), 'elements' => array(
									$widget( 'lddddd4', 'global', $pending, array( 'templateID' => $template, 'originalWidgetType' => 'heading', 'draft' => true ) ),
									$widget( 'leeeee5', 'heading', array( 'title' => 'Normal del bucle' ) ),
								),
							),
						),
					),
				),
			),
		);
		$l = $doc( 'page', 'Bucle con global', 'wp-page', $loop );

		// Las fuentes locales, como las deja el núcleo (`Google_Font::fetch_font_data()`), con otro dominio en la hoja.
		wp_mkdir_p( $fonts_dir . '/css' );
		wp_mkdir_p( $fonts_dir . '/fonts' );
		$css = '';
		foreach ( $files as $file ) {
			file_put_contents( $fonts_dir . '/fonts/' . $file, 'wOF2' );
			$css .= "/* latin */\n@font-face {\n  font-family: 'Roboto';\n  font-style: normal;\n  font-weight: 400;\n  font-display: swap;\n  src: url({$old_url}/fonts/{$file}) format('woff2');\n}\n";
		}
		file_put_contents( $fonts_dir . '/css/roboto.css', $css );
		update_option( '_elementor_local_google_fonts', array( 'roboto' => array( 'url' => $fonts_url . '/css/roboto.css', 'version' => 100 ) ) );
		update_option( 'elementor_local_google_fonts', '1' );
		$f = $doc( 'page', 'Pagina con Roboto', 'wp-page', array( array( 'id' => 'f0c0ffe', 'elType' => 'container', 'settings' => array(), 'isInner' => false, 'elements' => array( $widget( 'f0head1', 'heading', array( 'title' => 'Con Roboto', 'typography_typography' => 'custom', 'typography_font_family' => 'Roboto' ) ) ) ) ) );

		wp_send_json( array( 'template' => $template, 'g' => $g, 'g_auto' => $g_auto, 'r' => $r, 'r_auto' => $r_auto, 'j' => $j, 'h' => $h, 'l' => $l, 'f' => $f, 'fonts_url' => $fonts_url, 'sheet' => (string) file_get_contents( $fonts_dir . '/css/roboto.css' ), 'auto_g' => $instances( $g_auto ) ) );
	}

	$seed = json_decode( (string) @file_get_contents( '/digi-probe/seed.json' ), true );
	if ( 'act' === $step ) {
		$out     = array();
		$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( 'elementor/publish-document' ) : null;
		$result  = $ability ? $ability->execute( array( 'post_id' => (int) $seed['g'] ) ) : new WP_Error( 'sin_abilities', 'Este WordPress no tiene la Abilities API.' );
		$out['publish']    = is_wp_error( $result ) ? array( 'error' => $result->get_error_message() ) : $result;
		$out['restore']    = (int) wp_restore_post_revision( (int) $seed['r_auto'] );
		wp_publish_post( (int) $seed['j'] );
		$out['transition'] = get_post_status( (int) $seed['j'] );
		$document          = \Elementor\Plugin::$instance->documents->get( (int) $seed['h'] );
		$target            = \Elementor\Core\Utils\Document\Document_Mutator::instance()->save_as_draft( $document, $document->get_elements_data(), true );
		$out['mcp_save']   = is_object( $target ) && method_exists( $target, 'get_post' ) ? (int) $target->get_post()->ID : 0;
		file_put_contents( '/digi-probe/act.json', wp_json_encode( $out ) );
		wp_send_json( $out );
	}
	if ( 'state' === $step ) {
		$act = json_decode( (string) @file_get_contents( '/digi-probe/act.json' ), true );
		wp_send_json( array(
			'version'  => defined( 'DIGITALISIMO_ELEMENTS_VERSION' ) ? DIGITALISIMO_ELEMENTS_VERSION : '',
			'g'        => $instances( (int) $seed['g'] ),
			'g_auto'   => (bool) get_post( (int) $seed['g_auto'] ),
			'r'        => $instances( (int) $seed['r'] ),
			'j'        => $instances( (int) $seed['j'] ),
			'h'        => $instances( (int) $seed['h'] ),
			'h_auto'   => ! empty( $act['mcp_save'] ) ? $instances( (int) $act['mcp_save'] ) : array(),
			'sheet'    => (string) @file_get_contents( $fonts_dir . '/css/roboto.css' ),
			'registry' => get_option( '_elementor_local_google_fonts', null ),
			'mark'     => get_option( 'digitalisimo_elements_local_fonts_checked', null ),
			'loop_on'  => class_exists( '\ElementorPro\Modules\CollectionLoop\Elements\Collection_Loop\Collection_Loop' ) && (bool) \Elementor\Plugin::$instance->elements_manager->get_element_types( 'e-collection-loop' ),
		) );
	}
	wp_send_json( array( 'error' => 'paso' ), 400 );
}, 99 );
