<?php
/**
 * `digitalisimo-ia/classic-content` con el constructor real (núcleo incluido en DIGITALÍSIMO Elements) y el
 * wp_kses_post(), las revisiones y la API de Abilities reales. Lo que tests/ia-assistant-contenido-clasico.php comprueba
 * con un constructor simulado, aquí con los controles de verdad de la lista de íconos, el título y la imagen. Escribe
 * result.json (checks, failures, failed).
 */
require '/wordpress/wp-load.php';
ini_set( 'memory_limit', '1024M' );
$out    = __DIR__ . '/result.json';
$checks = 0;
$failed = array();
function k_check( $ok, $msg ) {
	global $checks, $failed;
	++$checks;
	if ( ! $ok ) {
		$failed[] = $msg;
	}
}
register_shutdown_function(
	function () use ( $out ) {
		global $checks, $failed;
		$err = error_get_last();
		if ( $err && in_array( $err['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			$failed[] = 'Error fatal: ' . $err['message'] . ' en ' . $err['file'] . ':' . $err['line'];
		}
		file_put_contents( $out, wp_json_encode( array( 'wp' => get_bloginfo( 'version' ), 'checks' => $checks, 'failures' => count( $failed ), 'failed' => $failed ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
	}
);

$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ids' ) )[0] ?? 1;
wp_set_current_user( (int) $admin );
k_check( class_exists( '\Elementor\Plugin' ) && class_exists( 'Digitalisimo_AI_Classic_Content' ), 'El constructor e IA Tools cargados' );
k_check( function_exists( 'wp_get_ability' ), 'La API de Abilities de WordPress existe (WordPress ' . get_bloginfo( 'version' ) . ')' );
$ab = function_exists( 'wp_get_ability' ) ? wp_get_ability( 'digitalisimo-ia/classic-content' ) : null;
k_check( (bool) $ab, 'La Ability digitalisimo-ia/classic-content está registrada' );
if ( ! $ab ) {
	exit;
}
k_check( in_array( 'digitalisimo-ia/classic-content', (array) apply_filters( 'elementor/mcp/server/tools', array() ), true ), 'El servidor MCP de Elements la ofrece' );

/* Una imagen de la biblioteca para cambiar la del widget Imagen. */
$upload = wp_upload_dir();
wp_mkdir_p( $upload['path'] );
$file = $upload['path'] . '/logo-nuevo.png';
file_put_contents( $file, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' ) );
$att = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'Logo nuevo', 'post_status' => 'inherit' ), $file );
update_post_meta( $att, '_wp_attachment_image_alt', 'Logo del negocio' );

/* El pie: título, lista de íconos con dos enlaces, otra lista hermana, una imagen y un título atómico. */
$tree = array(
	array(
		'id'       => 'c0ffee1',
		'elType'   => 'container',
		'settings' => array( 'content_width' => 'full', 'background_background' => 'classic', 'background_color' => '#123456' ),
		'elements' => array(
			array( 'id' => 'h1a2b3c', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Síguenos', 'title_color' => '#ffffff' ), 'elements' => array() ),
			array(
				'id'         => 'aa11bb2',
				'elType'     => 'widget',
				'widgetType' => 'icon-list',
				'settings'   => array(
					'view'       => 'inline',
					'icon_color' => '#ff0000',
					'icon_list'  => array(
						array( '_id' => 'it00000', 'text' => 'Facebook', 'selected_icon' => array( 'value' => 'fab fa-facebook', 'library' => 'fa-brands' ), 'link' => array( 'url' => 'https://facebook.com/negocio', 'is_external' => 'on', 'nofollow' => '' ) ),
						array( '_id' => 'it11111', 'text' => 'Correo', 'selected_icon' => array( 'value' => 'fas fa-envelope', 'library' => 'fa-solid' ), 'link' => array( 'url' => 'mailto:hola@negocio.test', 'is_external' => '', 'nofollow' => '' ) ),
					),
				),
				'elements'   => array(),
			),
			array( 'id' => 'cc33dd4', 'elType' => 'widget', 'widgetType' => 'icon-list', 'settings' => array( 'icon_list' => array( array( '_id' => 'pv00000', 'text' => 'Aviso de privacidad', 'link' => array( 'url' => '/privacidad/', 'is_external' => '', 'nofollow' => '' ) ) ) ), 'elements' => array() ),
			array( 'id' => 'ab12cd3', 'elType' => 'widget', 'widgetType' => 'image', 'settings' => array( 'image' => array( 'url' => 'https://ejemplo.test/viejo.png', 'id' => '' ) ), 'elements' => array() ),
			array( 'id' => 'ee55ff6', 'elType' => 'widget', 'widgetType' => 'complemento-apagado', 'settings' => array( 'algo' => 'que no se toca' ), 'elements' => array() ),
		),
	),
);
$pie = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Pie de prueba' ) );
update_post_meta( $pie, '_elementor_template_type', 'footer' );
update_post_meta( $pie, '_elementor_edit_mode', 'builder' );
update_post_meta( $pie, '_elementor_data', wp_slash( wp_json_encode( $tree ) ) );
$orig = get_post_meta( $pie, '_elementor_data', true );
// El CSS del documento y la caché de sus elementos, como en un sitio en uso.
\Elementor\Core\Files\CSS\Post::create( $pie )->update();
k_check( '' !== (string) get_post_meta( $pie, '_elementor_css', true ), 'Antes: el pie tiene su CSS generado' );
update_post_meta( $pie, '_elementor_element_cache', wp_slash( wp_json_encode( array( 'timeout' => time() + 3600, 'value' => array( 'content' => 'html viejo' ) ) ) ) );
$revs_before = count( wp_get_post_revisions( $pie ) );

/* Leer con los controles reales. */
$r = $ab->execute( array( 'action' => 'read', 'post_id' => $pie ) );
$ids = is_array( $r ) ? array_column( (array) ( $r['widgets'] ?? array() ), 'element_id' ) : array();
k_check( array( 'h1a2b3c', 'aa11bb2', 'cc33dd4', 'ab12cd3' ) === $ids, 'read lista los widgets clásicos (sin el del complemento apagado): ' . wp_json_encode( is_wp_error( $r ) ? $r->get_error_message() : $ids ) );
$r  = $ab->execute( array( 'action' => 'read', 'post_id' => $pie, 'element_id' => 'aa11bb2' ) );
$ed = is_array( $r ) ? (array) ( $r['editables'] ?? array() ) : array();
k_check( 'Facebook' === ( $ed['icon_list[0].text']['valor'] ?? '' ) && 'enlace' === ( $ed['icon_list[0].link']['tipo'] ?? '' ) && ! isset( $ed['icon_color'] ) && ! isset( $ed['icon_list[0].selected_icon'] ), 'read del widget: las claves de contenido de cada elemento, ninguna de diseño: ' . wp_json_encode( array_keys( $ed ) ) );

/* Texto y enlace de un elemento de la lista. */
$in = array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'aa11bb2', 'changes' => array( array( 'key' => 'icon_list[0].text', 'value' => 'Instagram' ), array( 'key' => 'icon_list[0].link', 'value' => 'https://instagram.com/negocio' ) ) );
$card = Digitalisimo_AI_Classic_Content::card( $in );
k_check( is_array( $card ) && false !== strpos( $card['text'], 'todo tu sitio' ) && false !== strpos( $card['text'], 'https://instagram.com/negocio' ), 'La tarjeta dice a dónde lleva el enlace y que se ve en todo el sitio: ' . wp_json_encode( $card ) );
$r = $ab->execute( $in );
k_check( is_array( $r ) && ! empty( $r['change_id'] ), 'update corre: ' . wp_json_encode( is_wp_error( $r ) ? $r->get_error_message() : $r ) );
$cid    = is_array( $r ) ? (string) ( $r['change_id'] ?? '' ) : '';
$data   = json_decode( get_post_meta( $pie, '_elementor_data', true ), true );
$item   = $data[0]['elements'][1]['settings']['icon_list'][0] ?? array();
k_check( 'Instagram' === ( $item['text'] ?? '' ) && 'https://instagram.com/negocio' === ( $item['link']['url'] ?? '' ) && 'on' === ( $item['link']['is_external'] ?? '' ), 'Cambiaron el texto y el enlace (conserva abrir en otra pestaña): ' . wp_json_encode( $item ) );
$expect = json_decode( $orig, true );
$expect[0]['elements'][1]['settings']['icon_list'][0]['text']        = 'Instagram';
$expect[0]['elements'][1]['settings']['icon_list'][0]['link']['url'] = 'https://instagram.com/negocio';
k_check( wp_json_encode( $expect ) === get_post_meta( $pie, '_elementor_data', true ), 'Nada más cambió: hermanos, contenedor y el widget del complemento apagado quedan byte por byte' );
k_check( '' === (string) get_post_meta( $pie, '_elementor_element_cache', true ), 'Se borró la caché de elementos del pie' );
$css = get_post_meta( $pie, '_elementor_css', true );
k_check( '' === (string) $css || ( is_array( $css ) && 'empty' === ( $css['status'] ?? '' ) ) || ( is_array( $css ) && empty( $css['time'] ) ), 'Se borró el CSS del pie: ' . wp_json_encode( $css ) );
$revs = wp_get_post_revisions( $pie );
$last = $revs ? reset( $revs ) : null;
k_check( count( $revs ) > $revs_before && $last && false !== strpos( (string) get_post_meta( $last->ID, '_elementor_data', true ), 'instagram.com' ), 'Quedó una revisión con el diseño nuevo (' . $revs_before . ' → ' . count( $revs ) . ')' );
k_check( false !== strpos( (string) get_post_field( 'post_content', $pie ), 'Instagram' ), 'El texto plano del pie (búsquedas) dice Instagram' );
$html = \Elementor\Plugin::$instance->frontend->get_builder_content( $pie, false );
k_check( false !== strpos( $html, 'https://instagram.com/negocio' ) && false !== strpos( $html, 'Instagram' ) && false === strpos( $html, 'facebook.com' ), 'El pie se pinta con el enlace y el texto nuevos' );

/* Lo que no pasa. */
$now = get_post_meta( $pie, '_elementor_data', true );
foreach ( array( 'javascript:alert(1)', ' JaVaScRiPt:alert(1)', "java\tscript:alert(1)", '&#106;avascript:alert(1)', 'data:text/html;base64,PHNjcmlwdD4=' ) as $url ) {
	$r = $ab->execute( array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'aa11bb2', 'changes' => array( array( 'key' => 'icon_list[1].link', 'value' => $url ) ) ) );
	k_check( is_wp_error( $r ) && $now === get_post_meta( $pie, '_elementor_data', true ), 'No pasa el enlace «' . $url . '»' );
}
foreach ( array( 'inventada', 'icon_color', 'icon_list[0].selected_icon', 'icon_list[7].text', 'view' ) as $key ) {
	$r = $ab->execute( array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'aa11bb2', 'changes' => array( array( 'key' => $key, 'value' => 'x' ) ) ) );
	k_check( is_wp_error( $r ) && $now === get_post_meta( $pie, '_elementor_data', true ), 'No pasa la clave «' . $key . '»' );
}
$plan = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $pie, 'element_id' => 'h1a2b3c', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola<script>alert(1)</script> <strong>ya</strong><img src=x onerror=alert(1)>' ) ) ) );
$title = is_wp_error( $plan ) ? '' : (string) $plan['after']['title'];
k_check( '' !== $title && false === stripos( $title, '<script' ) && false === stripos( $title, 'onerror' ) && false !== strpos( $title, '<strong>ya</strong>' ), 'wp_kses_post real quita el script y el onerror: ' . $title );

/* La imagen de la biblioteca. */
$r   = $ab->execute( array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'ab12cd3', 'changes' => array( array( 'key' => 'image', 'value' => array( 'id' => $att ) ) ) ) );
$img = json_decode( get_post_meta( $pie, '_elementor_data', true ), true )[0]['elements'][3]['settings']['image'] ?? array();
k_check( is_array( $r ) && (int) $att === (int) ( $img['id'] ?? 0 ) && false !== strpos( (string) ( $img['url'] ?? '' ), 'logo-nuevo.png' ) && 'Logo del negocio' === ( $img['alt'] ?? '' ), 'La imagen cambia por la de la biblioteca: ' . wp_json_encode( $img ) );

/* Deshacer el primer cambio (la imagen que se cambió después es otro widget: no lo impide). */
$r = $ab->execute( array( 'action' => 'undo', 'change_id' => $cid ) );
$d = json_decode( get_post_meta( $pie, '_elementor_data', true ), true );
k_check( is_array( $r ) && ! empty( $r['ok'] ) && 'Facebook' === ( $d[0]['elements'][1]['settings']['icon_list'][0]['text'] ?? '' ) && 'https://facebook.com/negocio' === ( $d[0]['elements'][1]['settings']['icon_list'][0]['link']['url'] ?? '' ), 'Deshacer deja la lista como estaba: ' . wp_json_encode( is_wp_error( $r ) ? $r->get_error_message() : $r ) );
k_check( wp_json_encode( $tree[0]['elements'][1] ) === wp_json_encode( $d[0]['elements'][1] ), 'La lista quedó byte por byte como antes' );

/* Un ajuste de la pestaña de estilo no es contenido. */
$plan = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $pie, 'element_id' => 'h1a2b3c', 'changes' => array( array( 'key' => 'title_color', 'value' => '#000000' ) ) ) );
k_check( is_wp_error( $plan ), 'Un color (pestaña de estilo) no se cambia aquí' );

/* Permiso: una persona colaboradora no edita el pie. */
$colab = wp_insert_user( array( 'user_login' => 'colab', 'user_pass' => wp_generate_password(), 'role' => 'contributor' ) );
wp_set_current_user( (int) $colab );
$now = get_post_meta( $pie, '_elementor_data', true );
$ok  = $ab->check_permissions( array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'cc33dd4', 'changes' => array( array( 'key' => 'icon_list[0].text', 'value' => 'Nada' ) ) ) );
$r   = $ab->execute( array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'cc33dd4', 'changes' => array( array( 'key' => 'icon_list[0].text', 'value' => 'Nada' ) ) ) );
k_check( true !== $ok && is_wp_error( $r ) && $now === get_post_meta( $pie, '_elementor_data', true ), 'Sin permiso para editar el pie: ni se cambia ni se lee' );
k_check( true !== $ab->check_permissions( array( 'action' => 'read', 'post_id' => $pie ) ), 'Sin permiso tampoco lo lee' );
wp_set_current_user( (int) $admin );
