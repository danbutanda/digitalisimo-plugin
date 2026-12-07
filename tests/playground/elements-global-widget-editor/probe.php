<?php
/**
 * Sonda del ensayo del widget global en el editor (mu-plugin; sólo con el token de /digi-probe/token.txt):
 * - `?digi_gw=seed`: una plantilla de widget (encabezado) y una página con cuatro instancias: la de PRO (`global`), la
 *   propia que deja «Migrar» (`digitalisimo-global`), una propia ya guardada por el editor (`originalWidgetType`) y una
 *   propia cuya plantilla no existe en el sitio sin saber qué widget era y dos que sí lo guardan (`originalWidgetType`);
 *   además una plantilla verde con dos páginas (B y C) que guardan una copia vieja, una página con una instancia cuya
 *   plantilla está en la papelera y otra cuyo widget no está registrado, y una página con huérfanas para el MCP;
 *   y tres plantillas que no son públicas (borrador, privada, con contraseña) usadas en la página F; y la página Q con
 *   una plantilla restaurada que quedó en borrador y otra con contraseña, para el editor;
 * - `?digi_gw=mcpsave&id=N`: `Document::save()` fuera del editor, como el MCP;
 * - `?digi_gw=uncache&id=N` y `?digi_gw=cached&id=N`: vaciar o consultar la caché de elementos de una página;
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
					$inst( 'e6orf06', 'digitalisimo-global', $missing, array( 'originalWidgetType' => 'heading', 'settings' => array( 'title' => 'Huérfano que no se toca', 'header_size' => 'h4' ) ) ),
				),
			),
		);
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Portada con widgets globales' ) );
		update_post_meta( $page, '_elementor_edit_mode', 'builder' );
		update_post_meta( $page, '_elementor_template_type', 'wp-page' );
		update_post_meta( $page, '_elementor_version', ELEMENTOR_VERSION );
		update_post_meta( $page, '_elementor_data', wp_slash( wp_json_encode( $tree ) ) );
		// Estilo del global en páginas que no se abren (H3): plantilla verde y dos páginas (B y C) con una copia vieja.
		$mk_tpl = static function ( $title, $type, $settings ) {
			$id = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => $title ) );
			update_post_meta( $id, '_elementor_edit_mode', 'builder' );
			update_post_meta( $id, '_elementor_template_type', 'widget' );
			update_post_meta( $id, '_elementor_template_widget_type', $type );
			update_post_meta( $id, '_elementor_version', ELEMENTOR_VERSION );
			update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'a1b2c3d', 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => array() ) ) ) ) );
			wp_set_object_terms( $id, 'widget', 'elementor_library_type' );
			return $id;
		};
		$mk_page = static function ( $title, $cid, $children ) {
			$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title ) );
			update_post_meta( $id, '_elementor_edit_mode', 'builder' );
			update_post_meta( $id, '_elementor_template_type', 'wp-page' );
			update_post_meta( $id, '_elementor_version', ELEMENTOR_VERSION );
			update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => $cid, 'elType' => 'container', 'settings' => array(), 'isInner' => false, 'elements' => $children ) ) ) ) );
			return $id;
		};
		$green = $mk_tpl( 'Titular global verde', 'heading', array( 'title' => 'Plantilla actual', 'title_color' => '#00FF00', 'align' => 'center' ) );
		$old   = array( 'title' => 'Copia vieja', 'title_color' => '#FF0000', 'align' => 'right', '_css_classes' => 'clase-vieja' );
		$b     = $mk_page( 'Pagina B', 'bc0ffee', array( $inst( 'b1glob1', 'global', $green, array( 'settings' => $old ) ), $inst( 'b2own02', 'digitalisimo-global', $green, array( 'settings' => $old ) ) ) );
		$c     = $mk_page( 'Pagina C', 'cc0ffee', array( $inst( 'c1glob1', 'global', $green, array( 'settings' => $old ) ), $inst( 'c2own02', 'digitalisimo-global', $green, array( 'settings' => $old ) ) ) );
		// Plantilla en la papelera y plantilla cuyo widget no está registrado (H2); huérfanas guardadas por el MCP (H5).
		$trashed = $mk_tpl( 'Titular a la papelera', 'heading', array( 'title' => 'Plantilla en papelera' ) );
		$unreg   = $mk_tpl( 'Widget apagado', 'widget-de-plugin-apagado', array( 'title' => 'Contenido de la plantilla que sí existe' ) );
		$states  = $mk_page( 'Pagina estados', 'sc0ffee', array(
			$inst( 's1tra01', 'digitalisimo-global', $trashed, array( 'originalWidgetType' => 'heading', 'settings' => array( 'title' => 'Copia en papelera', 'header_size' => 'h3' ) ) ),
			$inst( 's2unr02', 'digitalisimo-global', $unreg, array( 'settings' => array( 'title' => 'Copia de widget apagado' ) ) ),
			array( 'id' => 's3norm3', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Normal' ), 'elements' => array() ),
		) );
		wp_trash_post( $trashed );
		$mcp = $mk_page( 'Pagina MCP', 'mc0ffee', array(
			$inst( 'm1orf01', 'digitalisimo-global', $missing, array( 'originalWidgetType' => 'heading', 'settings' => array( 'title' => 'Huérfana del MCP' ) ) ),
			$inst( 'm2tra02', 'global', $trashed, array( 'settings' => array( 'title' => 'En papelera, del MCP' ) ) ),
		) );
		// Plantillas que no son públicas (N1): borrador, privada y con contraseña, con una página que las usa.
		$hidden = array();
		foreach ( array( 'draft' => 'Plantilla draft', 'private' => 'Plantilla privada', 'password' => 'Plantilla con clave' ) as $kind => $title ) {
			$id = $mk_tpl( $title, 'heading', array( 'title' => $title, 'title_color' => '#00FF00' ) );
			wp_update_post( 'password' === $kind ? array( 'ID' => $id, 'post_password' => 'secreto' ) : array( 'ID' => $id, 'post_status' => $kind ) );
			$hidden[ $kind ] = $id;
		}
		$f = $mk_page( 'Pagina F', 'fc0ffee', array(
			$inst( 'h1dra01', 'digitalisimo-global', $hidden['draft'], array( 'settings' => array( 'title' => 'Copia vieja F1' ) ) ),
			$inst( 'h2dra02', 'digitalisimo-global', $hidden['draft'], array( 'originalWidgetType' => 'heading', 'settings' => array( 'title' => 'Copia vieja F2' ) ) ),
			$inst( 'h3pri03', 'global', $hidden['private'], array( 'originalWidgetType' => 'heading', 'settings' => array( 'title' => 'Copia vieja F3' ) ) ),
			$inst( 'h4pas04', 'digitalisimo-global', $hidden['password'], array( 'originalWidgetType' => 'heading', 'settings' => array( 'title' => 'Copia vieja F4' ) ) ),
			array( 'id' => 'h5norm5', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Normal F' ), 'elements' => array() ),
		) );
		// En el editor (GNOPUB): una plantilla restaurada que quedó en borrador (como la deja WordPress al sacarla de la
		// papelera) y otra con contraseña; la página guarda una instancia migrada sin tipo, otra con tipo y la de la clave.
		$restored = $mk_tpl( 'Plantilla restaurada', 'heading', array( 'title' => 'Plantilla restaurada' ) );
		wp_trash_post( $restored );
		wp_untrash_post( $restored );
		wp_update_post( array( 'ID' => $restored, 'post_status' => 'draft' ) );
		$locked = $mk_tpl( 'Plantilla con clave Q', 'heading', array( 'title' => 'Plantilla con clave Q' ) );
		wp_update_post( array( 'ID' => $locked, 'post_password' => 'secreto' ) );
		// Y el panel nunca sin salida: una instancia cuyo templateID apunta a otra entrada (una página en borrador, choque
		// de IDs de un sitio migrado) y una plantilla vacía, con y sin tipo guardado.
		$alien = $mk_page( 'Pagina ajena', 'ac0ffee', array( array( 'id' => 'al1head', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Pagina ajena' ), 'elements' => array() ) ) );
		wp_update_post( array( 'ID' => $alien, 'post_status' => 'draft' ) );
		$empty = $mk_tpl( 'Plantilla vacia', 'heading', array( 'title' => 'x' ) );
		update_post_meta( $empty, '_elementor_data', '[]' );
		$q = $mk_page( 'Pagina Q', 'qc0ffee', array(
			$inst( 'q1mig01', 'digitalisimo-global', $restored, array( 'settings' => array( 'title' => 'Copia vieja Q1' ) ) ),
			$inst( 'q2sav02', 'digitalisimo-global', $restored, array( 'originalWidgetType' => 'heading', 'settings' => array( 'title' => 'Copia vieja Q2' ) ) ),
			$inst( 'q3pas03', 'digitalisimo-global', $locked, array( 'originalWidgetType' => 'heading', 'settings' => array( 'title' => 'Copia vieja Q3' ) ) ),
			$inst( 'x1ali01', 'digitalisimo-global', $alien, array( 'originalWidgetType' => 'heading', 'settings' => array( 'title' => 'Copia ajena X1' ) ) ),
			$inst( 'x2bro02', 'digitalisimo-global', $empty, array( 'settings' => array( 'title' => 'Copia rota X2' ) ) ),
			$inst( 'x3bro03', 'digitalisimo-global', $empty, array( 'originalWidgetType' => 'heading', 'settings' => array( 'title' => 'Copia rota X3' ) ) ),
			array( 'id' => 'q4norm4', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Normal Q' ), 'elements' => array() ),
		) );
		wp_send_json( array( 'template' => $template, 'missing' => $missing, 'page' => $page, 'green' => $green, 'b' => $b, 'c' => $c, 'trashed' => $trashed, 'unreg' => $unreg, 'states' => $states, 'mcp' => $mcp, 'hidden' => $hidden, 'f' => $f, 'statuses' => array_map( 'get_post_status', $hidden ), 'restored' => $restored, 'restoredStatus' => get_post_status( $restored ), 'locked' => $locked, 'q' => $q, 'alien' => $alien, 'empty' => $empty ) );
	}
	if ( 'uncache' === $step ) {
		// Vacía la caché de elementos de una página (lo pintado que guarda para todos).
		$id = (int) ( $_GET['id'] ?? 0 );
		delete_post_meta( $id, '_elementor_element_cache' );
		wp_send_json( array( 'ok' => true, 'ttl' => get_option( 'elementor_element_cache_ttl', '' ) ) );
	}
	if ( 'cached' === $step ) {
		$id = (int) ( $_GET['id'] ?? 0 );
		wp_send_json( array( 'cached' => '' !== (string) get_post_meta( $id, '_elementor_element_cache', true ) ) );
	}
	if ( 'mcpsave' === $step ) {
		// Lo que hace el MCP: leer lo guardado y `Document::save()` fuera del editor.
		$id  = (int) ( $_GET['id'] ?? 0 );
		$doc = \Elementor\Plugin::$instance->documents->get( $id, false );
		$ok  = $doc ? $doc->save( array( 'elements' => $doc->get_elements_data() ) ) : false;
		wp_send_json( array( 'ok' => $ok, 'saved' => json_decode( (string) get_post_meta( $id, '_elementor_data', true ), true ) ) );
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
			'status' => get_post_status( $id ),
		) );
	}
	wp_send_json( array( 'error' => 'paso' ), 400 );
} );
