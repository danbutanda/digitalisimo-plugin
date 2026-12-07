<?php
/**
 * Sonda del ensayo del widget global en el editor (mu-plugin; sólo con el token de /digi-probe/token.txt):
 * - `?digi_gw=seed`: una plantilla de widget (encabezado) y una página con cuatro instancias: la de PRO (`global`), la
 *   propia que deja «Migrar» (`digitalisimo-global`), una propia ya guardada por el editor (`originalWidgetType`) y una
 *   propia cuya plantilla no existe en el sitio sin saber qué widget era y otra que sí lo guarda (`originalWidgetType`);
 * - `?digi_gw=data&id=N`: el `_elementor_data` guardado (y, con `&editor=1`, lo que el editor recibe del documento).
 */
defined( 'ABSPATH' ) || exit;
define( 'DIGI_GW_DIR', '/digi-probe' );
add_action( 'init', static function () {
	$step = isset( $_GET['digi_gw'] ) ? sanitize_key( wp_unslash( $_GET['digi_gw'] ) ) : '';
	if ( '' === $step ) {
		return;
	}
	$token = trim( (string) @file_get_contents( DIGI_GW_DIR . '/token.txt' ) );
	if ( '' === $token || ! hash_equals( $token, (string) ( $_GET['token'] ?? '' ) ) ) {
		wp_send_json( array( 'error' => 'token' ), 403 );
	}
	wp_set_current_user( 1 );
	if ( 'seed' === $step ) {
		$template = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Titular global' ) );
		$content  = array( array( 'id' => 'a1b2c3d', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Titular desde la plantilla' ), 'elements' => array() ) );
		update_post_meta( $template, '_elementor_edit_mode', 'builder' );
		update_post_meta( $template, '_elementor_template_type', 'widget' );
		update_post_meta( $template, '_elementor_template_widget_type', 'heading' );
		update_post_meta( $template, '_elementor_version', ELEMENTOR_VERSION );
		update_post_meta( $template, '_elementor_data', wp_slash( wp_json_encode( $content ) ) );
		wp_set_object_terms( $template, 'widget', 'elementor_library_type' );
		$missing = 987654;
		$inst = static function ( $id, $type, $tpl, $extra = array() ) {
			return array_merge( array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'templateID' => $tpl, 'settings' => array( 'title' => 'Copia guardada ' . $id ), 'elements' => array() ), $extra );
		};
		$tree = array(
			array(
				'id' => 'c0ffee1', 'elType' => 'container', 'settings' => array(), 'isInner' => false,
				'elements' => array(
					$inst( 'e1pro01', 'global', $template ),
					$inst( 'e2own02', 'digitalisimo-global', $template ),
					$inst( 'e3sav03', 'digitalisimo-global', $template, array( 'originalWidgetType' => 'heading' ) ),
					$inst( 'e4orf04', 'digitalisimo-global', $missing, array( 'settings' => array( 'title' => 'Titular huérfano sin tipo', 'header_size' => 'h3' ) ) ),
					$inst( 'e5orf05', 'digitalisimo-global', $missing, array( 'originalWidgetType' => 'heading', 'settings' => array( 'title' => 'Titular huérfano', 'header_size' => 'h3' ) ) ),
				),
			),
		);
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Portada con widgets globales' ) );
		update_post_meta( $page, '_elementor_edit_mode', 'builder' );
		update_post_meta( $page, '_elementor_template_type', 'wp-page' );
		update_post_meta( $page, '_elementor_version', ELEMENTOR_VERSION );
		update_post_meta( $page, '_elementor_data', wp_slash( wp_json_encode( $tree ) ) );
		wp_send_json( array( 'template' => $template, 'missing' => $missing, 'page' => $page ) );
	}
	if ( 'data' === $step ) {
		$id  = (int) ( $_GET['id'] ?? 0 );
		$editor = null;
		if ( ! empty( $_GET['editor'] ) ) {
			try {
				$doc    = \Elementor\Plugin::$instance->documents->get( $id, false );
				$editor = $doc ? $doc->get_elements_raw_data( null, true ) : null;
			} catch ( Throwable $e ) {
				$editor = 'error: ' . $e->getMessage();
			}
		}
		wp_send_json( array(
			'saved'  => json_decode( (string) get_post_meta( $id, '_elementor_data', true ), true ),
			'editor' => $editor,
		) );
	}
	wp_send_json( array( 'error' => 'paso' ), 400 );
} );
