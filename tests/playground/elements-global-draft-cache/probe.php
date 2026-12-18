<?php
/**
 * Sonda del ensayo del widget global con la caché de elementos (mu-plugin; sólo con el token de /digi-probe/token.txt):
 * - `?digi_gdc=seed`: dos plantillas de widget (un titular verde y un vídeo 16:9), un pie de página para todo el sitio
 *   cuyas instancias (la de PRO, `global`, y la propia, `digitalisimo-global`) llevan `draft`, como las deja un
 *   autoguardado del editor promovido al documento publicado, y una página con las mismas instancias sin `draft`;
 * - `?digi_gdc=state&id=N`: la opción de la pasada, la versión de Elements que corre, si tiene el arreglo y lo pintado
 *   en caché del documento N (su caducidad y los datos de cada código corto, ya decodificados);
 * - `?digi_gdc=ttl&v=disable|del`: apagar la caché de elementos o volver al valor por defecto;
 * - `?digi_gdc=uncache`: vaciar lo pintado en caché y el CSS de todos los documentos.
 */
defined( 'ABSPATH' ) || exit;
add_action( 'init', static function () {
	$step = isset( $_GET['digi_gdc'] ) ? sanitize_key( wp_unslash( $_GET['digi_gdc'] ) ) : '';
	if ( '' === $step ) {
		return;
	}
	$token = trim( (string) @file_get_contents( '/digi-probe/token.txt' ) );
	if ( '' === $token || ! hash_equals( $token, (string) ( $_GET['token'] ?? '' ) ) ) {
		wp_send_json( array( 'error' => 'token' ), 403 );
	}
	wp_set_current_user( 1 );
	if ( 'seed' === $step ) {
		$doc = static function ( $type, $title, $template_type, array $elements ) {
			$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $title ) );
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
		$heading_settings = array( 'title' => 'Titular de la plantilla', 'title_color' => '#00FF00' );
		$video_settings   = array( 'video_type' => 'hosted', 'hosted_url' => array( 'url' => home_url( '/ensayo.mp4' ), 'id' => '' ), 'aspect_ratio' => '169', 'show_image_overlay' => 'yes', 'image_overlay' => array( 'url' => home_url( '/ensayo.webp' ), 'id' => '' ) );
		$templates        = array();
		foreach ( array( 'heading' => $heading_settings, 'video' => $video_settings ) as $type => $settings ) {
			$templates[ $type ] = $doc( 'elementor_library', 'Global ' . $type, 'widget', array( $widget( 'a1b2c3d', $type, $settings ) ) );
			update_post_meta( $templates[ $type ], '_elementor_template_widget_type', $type );
		}
		// Las instancias de un documento: la copia que guarda cada una es la de su plantilla con otro titular.
		$instances = static function ( $prefix, $draft ) use ( $widget, $templates, $heading_settings, $video_settings ) {
			$extra = $draft ? array( 'draft' => true ) : array();
			$copy  = array_merge( $heading_settings, array( 'title' => 'Copia de ' . $prefix ) );
			return array(
				array(
					'id' => $prefix . 'c0ffee', 'elType' => 'container', 'settings' => array(), 'isInner' => false,
					'elements' => array(
						$widget( $prefix . '1pro01', 'global', $copy, array( 'templateID' => $templates['heading'] ) + $extra ),
						$widget( $prefix . '2own02', 'digitalisimo-global', $copy, array( 'templateID' => $templates['heading'], 'originalWidgetType' => 'heading' ) + $extra ),
						$widget( $prefix . '3vid03', 'global', $video_settings, array( 'templateID' => $templates['video'], 'originalWidgetType' => 'video' ) + $extra ),
						$widget( $prefix . '4vid04', 'digitalisimo-global', $video_settings, array( 'templateID' => $templates['video'] ) + $extra ),
						$widget( $prefix . '5nor05', 'heading', array( 'title' => 'Normal de ' . $prefix ) ),
					),
				),
			);
		};
		$footer = $doc( 'elementor_library', 'Pie con globales', 'footer', $instances( 'f', true ) );
		update_post_meta( $footer, '_elementor_conditions', array( 'include/general' ) );
		\ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager()->get_cache()->regenerate();
		$page = $doc( 'page', 'Pagina con globales', 'wp-page', $instances( 'p', false ) );
		wp_send_json( array( 'heading' => $templates['heading'], 'video' => $templates['video'], 'footer' => $footer, 'page' => $page ) );
	}
	if ( 'state' === $step ) {
		$id    = absint( $_GET['id'] ?? 0 );
		$cache = get_post_meta( $id, '_elementor_element_cache', true );
		$cache = is_string( $cache ) ? json_decode( $cache, true ) : $cache;
		$codes = array();
		if ( is_array( $cache ) && preg_match_all( '/\[elementor-element k="[^"]*" data="([^"]+)"\]/', (string) ( $cache['value']['content'] ?? '' ), $m ) ) {
			foreach ( $m[1] as $data ) {
				$element = json_decode( base64_decode( $data ), true );
				$codes[] = array( 'id' => $element['id'] ?? '', 'widgetType' => $element['widgetType'] ?? '', 'templateID' => $element['templateID'] ?? 0, 'draft' => ! empty( $element['draft'] ) );
			}
		}
		$module = 'ElementorPro\\Modules\\GlobalWidget\\Module';
		wp_send_json( array(
			'version' => defined( 'DIGITALISIMO_ELEMENTS_VERSION' ) ? DIGITALISIMO_ELEMENTS_VERSION : '',
			'fixed'   => method_exists( $module, 'forget_stale_draft_cache' ),
			'option'  => get_option( 'digitalisimo_elements_global_draft_cache', null ),
			'ttl'     => get_option( 'elementor_element_cache_ttl', null ),
			'cached'  => is_array( $cache ),
			'timeout' => is_array( $cache ) ? (int) ( $cache['timeout'] ?? 0 ) : 0,
			'codes'   => $codes,
		) );
	}
	if ( 'ttl' === $step ) {
		$value = sanitize_key( wp_unslash( $_GET['v'] ?? '' ) );
		if ( 'del' === $value ) {
			delete_option( 'elementor_element_cache_ttl' );
		} else {
			update_option( 'elementor_element_cache_ttl', $value );
		}
		wp_send_json( array( 'ttl' => get_option( 'elementor_element_cache_ttl', null ) ) );
	}
	if ( 'uncache' === $step ) {
		delete_post_meta_by_key( '_elementor_element_cache' );
		delete_post_meta_by_key( '_elementor_css' );
		wp_send_json( array( 'ok' => true ) );
	}
	wp_send_json( array( 'error' => 'paso' ), 400 );
}, 99 );
