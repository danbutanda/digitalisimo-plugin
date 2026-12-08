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
		file_put_contents( $out, wp_json_encode( array( 'wp' => get_bloginfo( 'version' ), 'checks' => $checks, 'failures' => count( $failed ), 'failed' => $failed, 'info' => $GLOBALS['k_info'] ?? array() ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
	}
);

$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ids' ) )[0] ?? 1;
wp_set_current_user( (int) $admin );

/*
 * Cerrado si no se sabe la pestaña (revisión crítica de 7ce39d1a). Aquí (php sin admin ni REST) el núcleo «optimiza»
 * los controles del frente y les quita la pestaña: así se probó que _css_classes pasaba. Primero, en ese contexto; luego
 * como en el MCP (REST) o el Asistente, donde no optimiza.
 */
$perf = new ReflectionProperty( '\Elementor\Core\Frontend\Performance', 'is_frontend' );
$perf->setAccessible( true );
$perf->setValue( null, true );
$opt = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Optimizada' ) );
update_post_meta( $opt, '_elementor_edit_mode', 'builder' );
update_post_meta( $opt, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'op00001', 'elType' => 'widget', 'widgetType' => 'alert', 'settings' => array( 'alert_title' => 'Aviso' ), 'elements' => array() ) ) ) ) );
foreach ( array( '_css_classes' => 'x', 'alert_title' => 'Otro' ) as $k => $v ) {
	$plan = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $opt, 'element_id' => 'op00001', 'changes' => array( array( 'key' => $k, 'value' => $v ) ) ) );
	k_check( is_wp_error( $plan ) && false !== strpos( $plan->get_error_code(), 'unsafe_context' ), 'Con los controles optimizados del frente no se cambia «' . $k . '»: ' . ( is_wp_error( $plan ) ? $plan->get_error_code() : 'PASÓ' ) );
}
$alert_ctl = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( 'alert' )->get_controls();
$css_tab   = (string) ( $alert_ctl['_css_classes']['tab'] ?? '' );
$perf->setValue( null, false );
$GLOBALS['k_info']['tab_de_css_classes_optimizado'] = $css_tab;
// Los controles del widget Alerta quedaron armados sin pestaña: aunque ya no se optimice, se cierra.
$plan = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $opt, 'element_id' => 'op00001', 'changes' => array( array( 'key' => '_css_classes', 'value' => 'x' ) ) ) );
k_check( is_wp_error( $plan ), 'Una clase CSS (pestaña Avanzado) nunca pasa, con controles armados sin pestaña (tab de _css_classes: «' . $css_tab . '»)' );
$plan = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $opt, 'element_id' => 'op00001', 'changes' => array( array( 'key' => 'alert_title', 'value' => 'Otro' ) ) ) );
k_check( 'advanced' === $css_tab || ( is_wp_error( $plan ) && false !== strpos( $plan->get_error_code(), 'unsafe_context' ) ), 'Controles sin pestaña: cerrado también para el título (' . ( is_wp_error( $plan ) ? $plan->get_error_code() : 'pasó' ) . ')' );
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
foreach ( array( 'Hola<script>alert(1)</script>', 'Hola <img src=x onerror=alert(1)>', 'Hola <iframe src="https://otro.test"></iframe>' ) as $bad ) {
	$plan = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $pie, 'element_id' => 'h1a2b3c', 'changes' => array( array( 'key' => 'title', 'value' => $bad ) ) ) );
	k_check( is_wp_error( $plan ) && false !== strpos( $plan->get_error_message(), 'no lo guardo' ), 'wp_kses_post real: «' . $bad . '» se rechaza y se dice, no se limpia en silencio' );
}
$plan = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $pie, 'element_id' => 'h1a2b3c', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola <strong>ya</strong>' ) ) ) );
k_check( ! is_wp_error( $plan ) && 'Hola <strong>ya</strong>' === ( $plan['changes'][0]['after'] ?? '' ), 'El formato simple pasa tal cual' );
foreach ( array( '_css_classes' => 'x', '_element_id' => 'x', '_attributes' => 'onclick|alert(1)', '_background_image' => array( 'url' => 'https://otro.test/f.png' ), 'header_size' => 'h1' ) as $k => $v ) {
	$plan = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $pie, 'element_id' => 'h1a2b3c', 'changes' => array( array( 'key' => $k, 'value' => $v ) ) ) );
	k_check( is_wp_error( $plan ), 'No pasa «' . $k . '» (avanzado o de diseño), ya sin optimizar los controles' );
}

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

/* Un & en un texto y en un enlace se guarda tal cual (no &amp;). */
$r = $ab->execute( array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'h1a2b3c', 'changes' => array( array( 'key' => 'title', 'value' => 'Ventas & Servicios' ), array( 'key' => 'link', 'value' => 'https://ejemplo.test/?a=1&b=2' ) ) ) );
$h = json_decode( get_post_meta( $pie, '_elementor_data', true ), true )[0]['elements'][0]['settings'] ?? array();
k_check( is_array( $r ) && 'Ventas &amp; Servicios' === ( $h['title'] ?? '' ) && 'https://ejemplo.test/?a=1&b=2' === ( $h['link']['url'] ?? '' ), 'El texto se guarda como lo deja wp_kses_post (&amp;, se ve «&») y el enlace con su & tal cual: ' . wp_json_encode( array( $h['title'] ?? '', $h['link'] ?? '' ) ) );

/* Formularios, claves y destinos de datos: ni se listan ni se cambian. */
$form_ok = (bool) \Elementor\Plugin::$instance->widgets_manager->get_widget_types( 'form' );
$pf      = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Contacto' ) );
update_post_meta( $pf, '_elementor_edit_mode', 'builder' );
update_post_meta( $pf, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'cn00001', 'elType' => 'container', 'settings' => array(), 'elements' => array(
	array( 'id' => 'fm00001', 'elType' => 'widget', 'widgetType' => 'form', 'settings' => array( 'form_name' => 'Contacto', 'email_to' => 'ventas@negocio.test', 'mailchimp_api_key' => 'clave-de-prueba', 'redirect_to' => 'https://ejemplo.test/gracias', 'button_text' => 'Enviar' ), 'elements' => array() ),
	array( 'id' => 'hh00001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Escríbenos' ), 'elements' => array() ),
) ) ) ) ) );
$r = $ab->execute( array( 'action' => 'read', 'post_id' => $pf ) );
k_check( is_array( $r ) && array( 'hh00001' ) === array_column( (array) ( $r['widgets'] ?? array() ), 'element_id' ) && false === strpos( wp_json_encode( $r ), 'ventas@' ) && false === strpos( wp_json_encode( $r ), 'clave-de-prueba' ), 'El formulario (widget real: ' . ( $form_ok ? 'sí' : 'no' ) . ') no se lista ni deja ver su correo o su clave: ' . wp_json_encode( $r ) );
$r = $ab->execute( array( 'action' => 'read', 'post_id' => $pf, 'element_id' => 'fm00001' ) );
k_check( is_wp_error( $r ) && false === strpos( $r->get_error_message(), 'ventas@' ), 'Leer el formulario se niega' );
$now = get_post_meta( $pf, '_elementor_data', true );
foreach ( array( 'email_to' => 'otro@ejemplo.test', 'mailchimp_api_key' => 'x', 'redirect_to' => 'https://otro.test', 'button_text' => 'Mandar' ) as $k => $v ) {
	$r = $ab->execute( array( 'action' => 'update', 'post_id' => $pf, 'element_id' => 'fm00001', 'changes' => array( array( 'key' => $k, 'value' => $v ) ) ) );
	k_check( is_wp_error( $r ) && $now === get_post_meta( $pf, '_elementor_data', true ), 'No se cambia «' . $k . '» del formulario' );
}

/* Un texto largo: read lo marca recortado, no se reemplaza entero y find/replace cambia sólo ese pedazo. */
$parrafos = '';
for ( $i = 1; $i <= 150; $i++ ) {
	$parrafos .= '<p>Párrafo ' . $i . ' del aviso de privacidad, con el texto que escribió quien administra el sitio.</p>';
}
$pa = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Aviso de privacidad' ) );
update_post_meta( $pa, '_elementor_edit_mode', 'builder' );
update_post_meta( $pa, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'tx00001', 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => array( 'editor' => $parrafos ), 'elements' => array() ) ) ) ) );
$r = $ab->execute( array( 'action' => 'read', 'post_id' => $pa, 'element_id' => 'tx00001' ) );
k_check( is_array( $r ) && true === ( $r['editables']['editor']['recortado'] ?? null ) && strlen( wp_json_encode( $r ) ) < 12000, 'read marca recortado el texto largo y cabe en lo que recibe el Asistente (' . strlen( (string) wp_json_encode( $r ) ) . ' bytes)' );
$in = array( 'action' => 'update', 'post_id' => $pa, 'element_id' => 'tx00001', 'changes' => array( array( 'key' => 'editor', 'value' => (string) ( is_array( $r ) ? $r['editables']['editor']['valor'] : '' ) ) ) );
$p  = $ab->check_permissions( $in ); // El mensaje en llano (execute() de WordPress lo cambia por uno genérico).
$r  = $ab->execute( $in );
k_check( is_wp_error( $p ) && false !== strpos( $p->get_error_message(), 'find' ) && is_wp_error( $r ) && $parrafos === ( json_decode( get_post_meta( $pa, '_elementor_data', true ), true )[0]['settings']['editor'] ?? '' ), 'Reemplazar entero el texto recortado se niega y pide find/replace: ' . ( is_wp_error( $p ) ? $p->get_error_message() : 'PASÓ' ) );
$r = $ab->execute( array( 'action' => 'update', 'post_id' => $pa, 'element_id' => 'tx00001', 'changes' => array( array( 'key' => 'editor', 'find' => 'Párrafo 149 del aviso', 'replace' => 'Párrafo ciento cuarenta y nueve del aviso' ) ) ) );
$ed = json_decode( get_post_meta( $pa, '_elementor_data', true ), true )[0]['settings']['editor'] ?? '';
k_check( is_array( $r ) && 150 === substr_count( $ed, '<p>' ) && false !== strpos( $ed, 'Párrafo ciento cuarenta y nueve del aviso' ) && str_replace( 'Párrafo ciento cuarenta y nueve del aviso', 'Párrafo 149 del aviso', $ed ) === $parrafos, 'find/replace cambia sólo ese pedazo; los 150 párrafos siguen' );

/* Un texto con un mapa (iframe, que wp_kses_post quitaría): no se reemplaza entero; find/replace lo conserva. */
$mapa = '<p>Visítanos</p><iframe src="https://maps.example.test/embed" width="600" height="450"></iframe><p>Fin</p>';
$pm   = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Ubicación' ) );
update_post_meta( $pm, '_elementor_edit_mode', 'builder' );
update_post_meta( $pm, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'mp00001', 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => array( 'editor' => $mapa ), 'elements' => array() ) ) ) ) );
$in = array( 'action' => 'update', 'post_id' => $pm, 'element_id' => 'mp00001', 'changes' => array( array( 'key' => 'editor', 'value' => str_replace( 'Visítanos', 'Visítanos hoy', $mapa ) ) ) );
$p  = $ab->check_permissions( $in );
$r  = $ab->execute( $in );
k_check( is_wp_error( $p ) && false !== strpos( $p->get_error_message(), 'editor' ) && is_wp_error( $r ) && $mapa === ( json_decode( get_post_meta( $pm, '_elementor_data', true ), true )[0]['settings']['editor'] ?? '' ), 'Reemplazar entero un texto con un mapa se niega (perdería el iframe) y manda al editor: ' . ( is_wp_error( $p ) ? $p->get_error_message() : 'PASÓ' ) );
$r  = $ab->execute( array( 'action' => 'update', 'post_id' => $pm, 'element_id' => 'mp00001', 'changes' => array( array( 'key' => 'editor', 'find' => 'Visítanos', 'replace' => 'Visítanos hoy' ) ) ) );
$ed = json_decode( get_post_meta( $pm, '_elementor_data', true ), true )[0]['settings']['editor'] ?? '';
k_check( is_wp_error( $r ) && $mapa === $ed, 'find/replace tampoco (lo guardado es siempre lo limpio, y se perdería el mapa): el mapa sigue: ' . $ed );
$r = $ab->execute( array( 'action' => 'update', 'post_id' => $pm, 'element_id' => 'mp00001', 'changes' => array( array( 'key' => 'editor', 'find' => '<p>Fin', 'replace' => '<p onclick="alert(1)">Fin' ) ) ) );
k_check( is_wp_error( $r ), 'find/replace no deja meter un onclick' );

/* Segunda revisión: etiquetas mal cerradas que el wp_kses_post real deja como texto; nada se guarda sin limpiar. */
$px = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Pública' ) );
update_post_meta( $px, '_elementor_edit_mode', 'builder' );
update_post_meta( $px, '_elementor_data', wp_slash( wp_json_encode( array(
	array( 'id' => 'xh00001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Título' ), 'elements' => array() ),
	array( 'id' => 'xt00001', 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => array( 'editor' => '<p>hola mundo</p>' ), 'elements' => array() ),
	array( 'id' => 'xb00001', 'elType' => 'widget', 'widgetType' => 'button', 'settings' => array( 'text' => 'Botón' ), 'elements' => array() ),
	array( 'id' => 'xl00001', 'elType' => 'widget', 'widgetType' => 'icon-list', 'settings' => array( 'icon_list' => array( array( '_id' => 'x100000', 'text' => 'Uno' ) ) ), 'elements' => array() ),
) ) ) );
$now = get_post_meta( $px, '_elementor_data', true );
foreach ( array( array( 'xh00001', 'title' ), array( 'xt00001', 'editor' ), array( 'xb00001', 'text' ), array( 'xl00001', 'icon_list[0].text' ) ) as $w ) {
	foreach ( array( '<img src=x onerror=alert(1) <b>x</b>', '<script src=//evil.test/x.js <u>z</u>', '<iframe src=//evil.test/x <b>z</b>', '<a href="javascript:alert(4)" <b>clic</b></a>', '<svg onload=alert(2) <i>y</i>' ) as $b ) {
		$r = $ab->execute( array( 'action' => 'update', 'post_id' => $px, 'element_id' => $w[0], 'changes' => array( array( 'key' => $w[1], 'value' => 'Hola ' . $b ) ) ) );
		k_check( is_wp_error( $r ) && $now === get_post_meta( $px, '_elementor_data', true ), 'wp_kses_post real: «' . $b . '» en ' . $w[1] . ' se rechaza y no se guarda' );
	}
}
$r = $ab->execute( array( 'action' => 'update', 'post_id' => $px, 'element_id' => 'xt00001', 'changes' => array( array( 'key' => 'editor', 'find' => 'mundo', 'replace' => 'mundo <script src=//evil.test/x.js <u>z</u>' ) ) ) );
k_check( is_wp_error( $r ) && $now === get_post_meta( $px, '_elementor_data', true ), 'find/replace con una etiqueta mal cerrada se revisa sobre el texto final: no pasa' );
$html = \Elementor\Plugin::$instance->frontend->get_builder_content( $px, false );
k_check( false === stripos( $html, 'onerror' ) && false === stripos( $html, 'evil.test' ) && false === stripos( $html, 'javascript:' ), 'En el frente no sale nada de eso' );

/* Sin HTML libre: el saneador del constructor (el de _elementor_data en el REST) limpia el documento entero. */
rest_get_server();
if ( ! has_filter( 'sanitize_post_meta__elementor_data_for_page' ) && class_exists( '\\Elementor\\Modules\\WpRest\\Classes\\Elementor_Post_Meta' ) ) {
	// Como en una petición REST (el MCP o el Asistente): el constructor lo registra en rest_api_init.
	( new \Elementor\Modules\WpRest\Classes\Elementor_Post_Meta() )->register();
}
$nohtml = function ( $caps, $cap ) {
	return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
};
add_filter( 'map_meta_cap', $nohtml, 10, 2 );
$GLOBALS['k_info']['saneador_registrado'] = (bool) has_filter( 'sanitize_post_meta__elementor_data_for_page' );
$pn = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Con mapa' ) );
update_post_meta( $pn, '_elementor_edit_mode', 'builder' );
remove_filter( 'map_meta_cap', $nohtml, 10 );
update_post_meta( $pn, '_elementor_data', wp_slash( wp_json_encode( array(
	array( 'id' => 'nh00001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Título' ), 'elements' => array() ),
	array( 'id' => 'nm00001', 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => array( 'editor' => '<p>Mapa</p><iframe src="https://maps.example.test/embed" width="600" height="450"></iframe>' ), 'elements' => array() ),
) ) ) );
$pl = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Sin código' ) );
update_post_meta( $pl, '_elementor_edit_mode', 'builder' );
update_post_meta( $pl, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'nl00001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Título' ), 'elements' => array() ) ) ) ) );
add_filter( 'map_meta_cap', $nohtml, 10, 2 );
k_check( ! current_user_can( 'unfiltered_html' ) && $GLOBALS['k_info']['saneador_registrado'], 'Sin HTML libre y con el saneador del constructor registrado' );
$now = get_post_meta( $pn, '_elementor_data', true );
$in  = array( 'action' => 'update', 'post_id' => $pn, 'element_id' => 'nh00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola' ) ) );
$p   = $ab->check_permissions( $in );
$r   = $ab->execute( $in );
k_check( is_wp_error( $p ) && false !== strpos( $p->get_error_message(), 'administrador' ) && is_wp_error( $r ) && $now === get_post_meta( $pn, '_elementor_data', true ), 'Guardar quitaría el mapa de OTRO widget: no se guarda y se explica antes de la tarjeta: ' . ( is_wp_error( $p ) ? $p->get_error_message() : 'PASÓ' ) );
$r = $ab->execute( array( 'action' => 'update', 'post_id' => $pl, 'element_id' => 'nl00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Ventas & Servicios' ) ) ) );
$t = json_decode( get_post_meta( $pl, '_elementor_data', true ), true )[0]['settings']['title'] ?? '';
k_check( is_array( $r ) && ! empty( $r['ok'] ) && 'Ventas &amp; Servicios' === $t, 'Con el saneador, un & se guarda y se confirma (sin el falso «No pude confirmar»): ' . wp_json_encode( is_wp_error( $r ) ? $r->get_error_message() : $t ) );
k_check( is_wp_error( $p ) && false !== strpos( $p->get_error_message(), 'iframe' ), 'Y dice qué código se quitaría (el iframe)' );

/* Tercera revisión: sin HTML libre, un enlace o una imagen con & se deshacen. */
remove_filter( 'map_meta_cap', $nohtml, 10 );
$pw = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'WhatsApp' ) );
update_post_meta( $pw, '_elementor_edit_mode', 'builder' );
update_post_meta( $pw, '_elementor_data', wp_slash( wp_json_encode( array(
	array( 'id' => 'wb00001', 'elType' => 'widget', 'widgetType' => 'button', 'settings' => array( 'text' => 'Escríbenos', 'link' => array( 'url' => 'https://a.test/', 'is_external' => '', 'nofollow' => '' ) ), 'elements' => array() ),
	array( 'id' => 'wi00001', 'elType' => 'widget', 'widgetType' => 'image', 'settings' => array( 'image' => array( 'url' => 'https://a.test/a.png', 'id' => '' ) ), 'elements' => array() ),
) ) ) );
add_filter( 'map_meta_cap', $nohtml, 10, 2 );
$el_of = function ( $post, $id ) {
	foreach ( (array) json_decode( get_post_meta( $post, '_elementor_data', true ), true ) as $e ) {
		if ( $id === ( $e['id'] ?? '' ) ) {
			return $e['settings'];
		}
	}
	return array();
};
$r = $ab->execute( array( 'action' => 'update', 'post_id' => $pw, 'element_id' => 'wb00001', 'changes' => array( array( 'key' => 'link', 'value' => 'https://wa.test/send?phone=52&text=Hola' ) ) ) );
$u = is_array( $r ) ? $ab->execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ) : null;
k_check( is_array( $u ) && 'https://a.test/' === ( $el_of( $pw, 'wb00001' )['link']['url'] ?? '' ), 'Sin HTML libre, un enlace con & (que el saneador deja &amp;) se deshace: ' . wp_json_encode( $u instanceof WP_Error ? $u->get_error_message() : $u ) );
$r = $ab->execute( array( 'action' => 'update', 'post_id' => $pw, 'element_id' => 'wi00001', 'changes' => array( array( 'key' => 'image', 'value' => array( 'url' => 'https://cdn.test/img.php?w=600&h=400' ) ) ) ) );
$u = is_array( $r ) ? $ab->execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ) : null;
k_check( is_array( $u ) && 'https://a.test/a.png' === ( $el_of( $pw, 'wi00001' )['image']['url'] ?? '' ), 'Y una imagen con & también' );

/* Lo que el saneador real sólo normaliza en otro widget no frena el cambio. */
foreach ( array(
	'centrado'  => '<p style="text-align: center;">Hola</p>',
	'br pegado' => '<p>Uno<br/>Dos</p>',
	'comillas'  => "<p><a href='https://a.test'>x</a></p>",
	'& en texto' => '<p>Tom & Jerry</p>',
	'color'     => '<p><span style="color: #ff0000;">Rojo</span></p>',
) as $caso => $html ) {
	remove_filter( 'map_meta_cap', $nohtml, 10 );
	$pz = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Normaliza' ) );
	update_post_meta( $pz, '_elementor_edit_mode', 'builder' );
	update_post_meta( $pz, '_elementor_data', wp_slash( '[{"id":"nz00001","elType":"widget","widgetType":"heading","settings":{"title":"Titulo","n":1.0},"elements":[]},{"id":"nz00002","elType":"widget","widgetType":"text-editor","settings":{"editor":' . wp_json_encode( $html ) . ',"z":2.0},"elements":[]}]' ) );
	add_filter( 'map_meta_cap', $nohtml, 10, 2 );
	$r = $ab->execute( array( 'action' => 'update', 'post_id' => $pz, 'element_id' => 'nz00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola' ) ) ) );
	k_check( is_array( $r ) && ! empty( $r['ok'] ), 'Lo que el saneador sólo normaliza en otro widget (' . $caso . ', con 1.0) no frena el cambio: ' . wp_json_encode( $r instanceof WP_Error ? $ab->check_permissions( array( 'action' => 'update', 'post_id' => $pz, 'element_id' => 'nz00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola' ) ) ) ) : $r ) );
}
remove_filter( 'map_meta_cap', $nohtml, 10 );

/* Cuarta revisión: lo que el saneador ESCAPA en otro widget (un «>» de un CSS o de un código corto, una etiqueta mal
   cerrada) no pasa por «igual» aunque decodificado lo parezca: no se guarda nada. */
foreach ( array(
	'CSS con «>»'          => array( 'heading', array( 'title' => 'Otro', 'custom_css' => 'selector > a { color: red }' ) ),
	'CSS con & en una url' => array( 'heading', array( 'title' => 'Otro', 'custom_css' => 'selector { background: url(https://a.test/f.php?w=1&h=2) }' ) ),
	'código corto'         => array( 'shortcode', array( 'shortcode' => '[tabla filtro="precio > 100" orden="a&b"]' ) ),
	'etiqueta mal cerrada' => array( 'text-editor', array( 'editor' => '<p>a</p><img src="https://a.test/a.png" <p>b</p>' ) ),
	'«>» en un texto'      => array( 'text-editor', array( 'editor' => '<p>Inicio > Servicios</p>' ) ),
) as $caso => $w ) {
	remove_filter( 'map_meta_cap', $nohtml, 10 );
	$pz = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Escapa' ) );
	update_post_meta( $pz, '_elementor_edit_mode', 'builder' );
	update_post_meta( $pz, '_elementor_data', wp_slash( wp_json_encode( array(
		array( 'id' => 'ne00001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Titulo' ), 'elements' => array() ),
		array( 'id' => 'ne00002', 'elType' => 'widget', 'widgetType' => $w[0], 'settings' => $w[1], 'elements' => array() ),
	) ) ) );
	$now = get_post_meta( $pz, '_elementor_data', true );
	add_filter( 'map_meta_cap', $nohtml, 10, 2 );
	$in = array( 'action' => 'update', 'post_id' => $pz, 'element_id' => 'ne00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola' ) ) );
	$p  = $ab->check_permissions( $in );
	$r  = $ab->execute( $in );
	k_check( is_wp_error( $p ) && is_wp_error( $r ) && $now === get_post_meta( $pz, '_elementor_data', true ), 'Sin HTML libre, si el saneador escaparía lo de otro widget (' . $caso . '), no se guarda nada: ' . ( is_wp_error( $p ) ? $p->get_error_message() : 'PASÓ' ) );
}
remove_filter( 'map_meta_cap', $nohtml, 10 );

/* Quinta revisión: lo de fuera de `settings` (styles u otra propiedad del elemento) y las claves de código o de
   dirección (CSS con otro nombre, JS, webhooks, redirecciones, asuntos, urls que no son HTML) se comparan exactas: un
   & que pasaría a &amp; ya las rompe. */
foreach ( array(
	'styles fuera de settings' => array( 'heading', array( 'title' => 'Otro' ), array( 'styles' => array( 's-1' => array( 'fondo' => 'url(https://a.test/i.php?w=1&h=2)' ) ) ) ),
	'propiedad del elemento'   => array( 'heading', array( 'title' => 'Otro' ), array( 'nota' => 'x < y' ) ),
	'customCss'                => array( 'heading', array( 'title' => 'Otro', 'customCss' => 'a:hover { background: url(https://a.test/i.php?w=1&h=2) }' ) ),
	'mis_estilos'              => array( 'heading', array( 'title' => 'Otro', 'mis_estilos' => '.x { background: url(https://a.test/i.php?w=1&h=2) }' ) ),
	'custom_js'                => array( 'heading', array( 'title' => 'Otro', 'custom_js' => 'if (a && b) { run(); }' ) ),
	'webhooks'                 => array( 'heading', array( 'title' => 'Otro', 'webhooks' => 'https://hooks.test/c?a=1&b=2' ) ),
	'redirect_to'              => array( 'heading', array( 'title' => 'Otro', 'redirect_to' => 'https://a.test/gracias?x=1&y=2' ) ),
	'email_subject'            => array( 'heading', array( 'title' => 'Otro', 'email_subject' => 'Ventas & Servicios' ) ),
	'youtube_url'              => array( 'video', array( 'youtube_url' => 'https://www.youtube.com/watch?v=abc&t=30' ) ),
	'imagen de fondo (CSS)'    => array( 'heading', array( 'title' => 'Otro', '_background_image' => array( 'url' => 'https://a.test/f.php?w=1&h=2', 'id' => 5 ) ) ),
	'fondo con is_external'    => array( 'heading', array( 'title' => 'Otro', '_background_image' => array( 'url' => 'https://a.test/f.php?w=1&h=2', 'id' => 5, 'is_external' => '' ) ) ),
) as $caso => $w ) {
	remove_filter( 'map_meta_cap', $nohtml, 10 );
	$pz   = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Exacto' ) );
	$otro = array( 'id' => 'ny00002', 'elType' => 'widget', 'widgetType' => $w[0], 'settings' => $w[1], 'elements' => array() ) + ( $w[2] ?? array() );
	update_post_meta( $pz, '_elementor_edit_mode', 'builder' );
	update_post_meta( $pz, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'ny00001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Titulo' ), 'elements' => array() ), $otro ) ) ) );
	$now = get_post_meta( $pz, '_elementor_data', true );
	add_filter( 'map_meta_cap', $nohtml, 10, 2 );
	$r = $ab->execute( array( 'action' => 'update', 'post_id' => $pz, 'element_id' => 'ny00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola' ) ) ) );
	k_check( is_wp_error( $r ) && $now === get_post_meta( $pz, '_elementor_data', true ), 'Sin HTML libre, si el saneador cambiaría ' . $caso . ' de otro widget, no se guarda nada: ' . ( is_wp_error( $r ) ? 'rechazado' : 'PASÓ: ' . substr( (string) get_post_meta( $pz, '_elementor_data', true ), 0, 400 ) ) );
}
remove_filter( 'map_meta_cap', $nohtml, 10 );
// Y una página típica sigue pasando con el saneador real (y se deshace).
$tw = function ( $id, $type, $s ) { return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $s, 'elements' => array() ); };
$pt = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Pagina tipica' ) );
update_post_meta( $pt, '_elementor_edit_mode', 'builder' );
update_post_meta( $pt, '_elementor_data', wp_slash( wp_json_encode( array( array(
	'id'       => 'tc00001',
	'elType'   => 'container',
	'settings' => array( 'content_width' => 'boxed', 'background_background' => 'classic', 'background_image' => array( 'url' => 'https://a.test/wp-content/uploads/fondo.jpg', 'id' => 5, 'size' => '' ), 'padding' => array( 'unit' => 'px', 'top' => '40', 'right' => '0', 'bottom' => '40', 'left' => '0', 'isLinked' => false ) ),
	'elements' => array(
		$tw( 'tp00001', 'heading', array( 'title' => 'Titulo' ) ),
		$tw( 'tp00002', 'text-editor', array( 'editor' => '<p style="text-align: center;">Hola</p><p>Uno<br/>Dos<br />Tres</p><p><span style="color: #ff0000;"><strong>Oferta</strong></span>&nbsp;de&nbsp;hoy &amp; ma&ntilde;ana & siempre</p>' ) ),
		$tw( 'tp00003', 'heading', array( 'title' => 'Preguntas & Respuestas', 'header_size' => 'h2', 'typography_typography' => 'custom', 'typography_font_size' => array( 'unit' => 'px', 'size' => 32, 'sizes' => array() ) ) ),
		$tw( 'tp00004', 'button', array( 'text' => 'Escríbenos', 'link' => array( 'url' => 'https://api.whatsapp.com/send?phone=528441234567&text=Hola', 'is_external' => 'on', 'nofollow' => '', 'custom_attributes' => '' ), '_css_classes' => 'btn-wa grande' ) ),
		$tw( 'tp00005', 'heading', array( 'title' => 'Otro', 'custom_css' => "selector .titulo {\n  color: #c00;\n  font-family: \"Open Sans\", sans-serif;\n}", '_element_id' => 'hero' ) ),
		$tw( 'tp00006', 'image', array( 'image' => array( 'url' => 'https://cdn.test/img.php?w=600&h=400', 'id' => 12, 'size' => '', 'alt' => 'Foto "de" equipo', 'source' => 'library' ), 'caption_source' => 'custom', 'caption' => 'Nuestro equipo & amigos', 'image_size' => 'large' ) ),
		$tw( 'tp00007', 'form', array( 'form_name' => 'Contacto', 'email_to' => 'ventas@negocio.test', 'email_subject' => 'Nuevo mensaje de "Contacto"', 'email_content' => '[all-fields]', 'success_message' => 'Gracias, te escribimos pronto.', 'form_fields' => array( array( '_id' => 'name', 'field_type' => 'text', 'field_label' => 'Nombre', 'placeholder' => 'Tu nombre' ) ) ) ),
		$tw( 'tp00008', 'video', array( 'video_type' => 'youtube', 'youtube_url' => 'https://www.youtube.com/watch?v=XHOmBV4js_E' ) ),
		$tw( 'tp00009', 'google_maps', array( 'address' => 'Blvd. Independencia 1300, Torreón', 'zoom' => array( 'unit' => 'px', 'size' => 14, 'sizes' => array() ) ) ),
		$tw( 'tp00010', 'accordion', array( 'tabs' => array( array( '_id' => 'aaa1111', 'tab_title' => '¿Cuánto cuesta?', 'tab_content' => '<p>Desde $1,500 + IVA.</p><p><a href="https://a.test/precios?a=1&b=2" target="_blank" rel="noopener">Ver precios</a></p>' ) ) ) ),
		$tw( 'tp00011', 'icon-list', array( 'icon_list' => array( array( '_id' => 'ccc3333', 'text' => 'Lun–Vie 9:00–18:00', 'selected_icon' => array( 'value' => 'fas fa-clock', 'library' => 'fa-solid' ), 'link' => array( 'url' => 'https://wa.me/528441234567?text=Hola&src=web' ) ) ) ) ),
		$tw( 'tp00012', 'shortcode', array( 'shortcode' => '[contact-form-7 id="12" title="Contacto"]' ) ),
		$tw( 'tp00013', 'text-editor', array( 'editor' => '<p><img class="alignnone size-medium wp-image-12" src="https://a.test/a.png" alt="" width="300" height="200" /></p><h3 style="text-align: left;">Título</h3>' ) ),
	),
	'isInner'  => false,
) ) ) ) );
add_filter( 'map_meta_cap', $nohtml, 10, 2 );
$in = array( 'action' => 'update', 'post_id' => $pt, 'element_id' => 'tp00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Hola' ) ) );
$p  = $ab->check_permissions( $in );
$r  = $ab->execute( $in );
k_check( is_array( $r ) && ! empty( $r['ok'] ), 'En una página típica (textos con <br/>, &nbsp; y &, botón de WhatsApp, imagen con & en su url, formulario, video, mapa, acordeón, lista) cambiar el título sigue pasando: ' . ( is_wp_error( $p ) ? $p->get_error_message() : wp_json_encode( $r instanceof WP_Error ? $r->get_error_message() : $r ) ) );
$u = is_array( $r ) ? $ab->execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ) : null;
k_check( is_array( $u ) && 'Titulo' === ( json_decode( get_post_meta( $pt, '_elementor_data', true ), true )[0]['elements'][0]['settings']['title'] ?? '' ), 'Y se deshace: ' . wp_json_encode( $u instanceof WP_Error ? $u->get_error_message() : $u ) );
remove_filter( 'map_meta_cap', $nohtml, 10 );

/* Deshacer en una lista sin _id: si en esa posición quedó otro elemento, no. */
$ps = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Lista sin id' ) );
update_post_meta( $ps, '_elementor_edit_mode', 'builder' );
update_post_meta( $ps, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'sd00001', 'elType' => 'widget', 'widgetType' => 'icon-list', 'settings' => array( 'icon_list' => array( array( 'text' => 'Uno', 'link' => array( 'url' => '/uno/' ) ), array( 'text' => 'Dos', 'link' => array( 'url' => '/dos/' ) ) ) ), 'elements' => array() ) ) ) ) );
$r = $ab->execute( array( 'action' => 'update', 'post_id' => $ps, 'element_id' => 'sd00001', 'changes' => array( array( 'key' => 'icon_list[1].text', 'value' => 'Igual' ) ) ) );
$d = json_decode( get_post_meta( $ps, '_elementor_data', true ), true );
$d[0]['settings']['icon_list'] = array( array( 'text' => 'Uno', 'link' => array( 'url' => '/uno/' ) ), array( 'text' => 'Igual', 'link' => array( 'url' => '/otro/' ) ), array( 'text' => 'Igual', 'link' => array( 'url' => '/dos/' ) ) );
update_post_meta( $ps, '_elementor_data', wp_slash( wp_json_encode( $d ) ) );
$u = is_array( $r ) ? $ab->execute( array( 'action' => 'undo', 'change_id' => $r['change_id'] ) ) : null;
k_check( is_array( $r ) && is_wp_error( $u ) && '/otro/' === ( json_decode( get_post_meta( $ps, '_elementor_data', true ), true )[0]['settings']['icon_list'][1]['link']['url'] ?? '' ), 'No deshace sobre otro elemento que quedó en esa posición de una lista sin _id' );

/* La tarjeta dice el dominio de una imagen de fuera; una dirección sin esquema no pasa. */
$card = Digitalisimo_AI_Classic_Content::card( array( 'post_id' => $pw, 'element_id' => 'wi00001', 'changes' => array( array( 'key' => 'image', 'value' => array( 'url' => 'https://cdn.evil.test/fotos/oferta.png' ) ) ) ) );
k_check( is_array( $card ) && false !== strpos( $card['text'], 'cdn.evil.test' ), 'La tarjeta dice el dominio de una imagen de fuera: ' . wp_json_encode( $card ) );
$p = Digitalisimo_AI_Classic_Content::plan( array( 'post_id' => $pw, 'element_id' => 'wb00001', 'changes' => array( array( 'key' => 'link', 'value' => 'contacto' ) ) ) );
k_check( is_wp_error( $p ), '«contacto» sin esquema no se guarda como http://contacto' );

/* Los demás elementos quedan byte por byte aunque su JSON tenga {} , 1.0, enteros grandes o escapes. */
$raw = '[{"id":"f100001","elType":"widget","widgetType":"heading","settings":{"title":"Hola"},"elements":[]},{"id":"q100001","elType":"widget","widgetType":"complemento-apagado","settings":{"vacio":{},"n":1.0,"grande":12345678901234567890,"u":"ñ\/—","lista":{"0":"a","1":"b"}},"elements":[],"styles":{}}]';
$pr  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Rara' ) );
update_post_meta( $pr, '_elementor_edit_mode', 'builder' );
update_post_meta( $pr, '_elementor_data', wp_slash( $raw ) );
$r   = $ab->execute( array( 'action' => 'update', 'post_id' => $pr, 'element_id' => 'f100001', 'changes' => array( array( 'key' => 'title', 'value' => 'Adiós' ) ) ) );
$got = (string) get_post_meta( $pr, '_elementor_data', true );
$tail = substr( $raw, strpos( $raw, ',{"id":"q100001"' ) );
k_check( is_array( $r ) && substr( $got, -strlen( $tail ) ) === $tail && 'Adiós' === ( json_decode( $got, true )[0]['settings']['title'] ?? '' ), 'El otro elemento quedó byte por byte: ' . substr( $got, 0, 300 ) );

/* Todo el sitio: una sección con condiciones y los botones flotantes. */
$sec = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Banda' ) );
update_post_meta( $sec, '_elementor_template_type', 'section' );
update_post_meta( $sec, '_elementor_conditions', array( 'include/general' ) );
update_post_meta( $sec, '_elementor_edit_mode', 'builder' );
update_post_meta( $sec, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'sb00001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Oferta' ), 'elements' => array() ) ) ) ) );
$card = Digitalisimo_AI_Classic_Content::card( array( 'action' => 'update', 'post_id' => $sec, 'element_id' => 'sb00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Oferta nueva' ) ) ) );
k_check( is_array( $card ) && false !== strpos( $card['text'], 'todo tu sitio' ), 'Una sección con condiciones avisa que es de todo el sitio: ' . wp_json_encode( $card ) );

/* La imagen sin pie de foto propio: el pie no se ofrece (condición del control). */
$r = $ab->execute( array( 'action' => 'read', 'post_id' => $pie, 'element_id' => 'ab12cd3' ) );
k_check( is_array( $r ) && isset( $r['editables']['image'] ) && ! isset( $r['editables']['caption'] ), 'Los controles ocultos por su condición no se listan: ' . wp_json_encode( array_keys( (array) ( $r['editables'] ?? array() ) ) ) );

/* La misma persona con el editor abierto: la tarjeta le avisa de su «Actualizar». */
update_post_meta( $sec, '_edit_lock', time() . ':' . (int) $admin );
$card = Digitalisimo_AI_Classic_Content::card( array( 'action' => 'update', 'post_id' => $sec, 'element_id' => 'sb00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Oferta nueva' ) ) ) );
k_check( is_array( $card ) && false !== strpos( $card['text'], 'Actualizar' ), 'Con su editor abierto, la tarjeta avisa: ' . wp_json_encode( $card ) );
delete_post_meta( $sec, '_edit_lock' );

/* Deshacer un cambio de un documento que se fue a la papelera: no. */
$r = $ab->execute( array( 'action' => 'update', 'post_id' => $sec, 'element_id' => 'sb00001', 'changes' => array( array( 'key' => 'title', 'value' => 'Oferta nueva' ) ) ) );
wp_trash_post( $sec );
$u = Digitalisimo_AI_Classic_Content::undo_plan( array( 'action' => 'undo', 'change_id' => is_array( $r ) ? $r['change_id'] : '' ) );
k_check( is_array( $r ) && is_wp_error( $u ), 'No se deshace en un documento en la papelera' );

/* Permiso: una persona colaboradora no edita el pie. */
$colab = wp_insert_user( array( 'user_login' => 'colab', 'user_pass' => wp_generate_password(), 'role' => 'contributor' ) );
wp_set_current_user( (int) $colab );
$now = get_post_meta( $pie, '_elementor_data', true );
$ok  = $ab->check_permissions( array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'cc33dd4', 'changes' => array( array( 'key' => 'icon_list[0].text', 'value' => 'Nada' ) ) ) );
$r   = $ab->execute( array( 'action' => 'update', 'post_id' => $pie, 'element_id' => 'cc33dd4', 'changes' => array( array( 'key' => 'icon_list[0].text', 'value' => 'Nada' ) ) ) );
k_check( true !== $ok && is_wp_error( $r ) && $now === get_post_meta( $pie, '_elementor_data', true ), 'Sin permiso para editar el pie: ni se cambia ni se lee' );
k_check( true !== $ab->check_permissions( array( 'action' => 'read', 'post_id' => $pie ) ), 'Sin permiso tampoco lo lee' );
wp_set_current_user( (int) $admin );
