<?php
/**
 * El contenido del sitio desde el Asistente, con WordPress de verdad (mandato del dueño del 2026-12-27, D-0072): lo que
 * tests/ia-assistant-contenido-*.php, -menus, -widgets, -terminos y -comentarios comprueban con un WordPress simulado,
 * aquí con el wp_update_post(), las revisiones, el filtro de HTML, parse_blocks()/serialize_blocks(), el registro de
 * bloques, WP_Query, los archivos y el editor de imágenes reales. Cada herramienta se llama por la API de Abilities
 * (como el MCP): lo que pide casilla va en dos llamadas (confirm_code). Escribe result.json (checks, failures, failed).
 */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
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
function k_json( $v ) {
	return substr( (string) wp_json_encode( is_wp_error( $v ) ? array( 'error' => $v->get_error_code(), 'mensaje' => $v->get_error_message() ) : $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 0, 700 );
}
register_shutdown_function(
	function () use ( $out ) {
		global $checks, $failed;
		$err = error_get_last();
		if ( $err && in_array( $err['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			$failed[] = 'Error fatal: ' . $err['message'] . ' en ' . $err['file'] . ':' . $err['line'];
		}
		file_put_contents( $out, wp_json_encode( array( 'wp' => get_bloginfo( 'version' ), 'php' => PHP_VERSION, 'checks' => $checks, 'failures' => count( $failed ), 'failed' => $failed, 'info' => $GLOBALS['k_info'] ?? array() ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}
);

/* El tema clásico mínimo (dos áreas de widgets y dos lugares de menú) lo deja activo setup.php en un paso anterior. */
k_check( 'clasico-de-prueba' === get_stylesheet() && is_registered_sidebar( 'lateral' ) && isset( get_registered_nav_menus()['pie'] ), 'Preparación: el tema clásico de prueba está activo con sus áreas y sus lugares de menú' );
register_post_type( 'evento', array( 'label' => 'Eventos', 'labels' => array( 'singular_name' => 'Evento' ), 'public' => true, 'show_ui' => true, 'supports' => array( 'title', 'editor', 'excerpt', 'custom-fields', 'revisions' ) ) );
register_block_pattern( 'prueba/llamado', array( 'title' => 'Llamado de prueba', 'content' => "<!-- wp:paragraph -->\n<p>Pide tu cotización hoy.</p>\n<!-- /wp:paragraph -->" ) );

$admin = (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ids' ) )[0] ?? 1 );
$autor = username_exists( 'autora' ) ?: wp_insert_user( array( 'user_login' => 'autora', 'user_pass' => wp_generate_password( 24 ), 'role' => 'author', 'display_name' => 'Aurora Autora' ) );
wp_set_current_user( $admin );
k_check( current_user_can( 'unfiltered_html' ) && ! user_can( $autor, 'unfiltered_html' ), 'Preparación: la administradora publica cualquier HTML y la autora no' );

/** Llama a una herramienta como el MCP: si pide el segundo paso, lo da con su código. */
function k_run( $name, array $in, $second = true ) {
	$ab = wp_get_ability( $name );
	if ( ! $ab ) {
		return new WP_Error( 'sin_herramienta', 'No existe ' . $name );
	}
	// Como el MCP y el Asistente: primero el permiso (execute() esconde su motivo), luego ejecutar.
	$can = $ab->check_permissions( $in );
	if ( is_wp_error( $can ) ) {
		return $can;
	}
	$r = $ab->execute( $in );
	if ( is_array( $r ) && ! empty( $r['needs_confirmation'] ) ) {
		$GLOBALS['k_asked'] = (string) ( $r['text'] ?? '' );
		if ( $second ) {
			$r = $ab->execute( $in + array( 'confirm_code' => (string) $r['confirm_code'] ) );
		}
	} else {
		$GLOBALS['k_asked'] = '';
	}
	return $r;
}
$ok  = function ( $r ) { return is_array( $r ) && ! empty( $r['ok'] ); };
$no  = function ( $r, $part = '' ) { return is_wp_error( $r ) && ( '' === $part || false !== strpos( $r->get_error_message(), $part ) ); };
$E   = 'digitalisimo-ia/content-edit';
$B   = 'digitalisimo-ia/content-blocks';
$M   = 'digitalisimo-ia/content-media';
$par = function ( $t ) { return "<!-- wp:paragraph -->\n<p>" . $t . "</p>\n<!-- /wp:paragraph -->"; };
foreach ( array( $E, $B, $M, 'digitalisimo-ia/menus', 'digitalisimo-ia/widgets', 'digitalisimo-ia/post-terms', 'digitalisimo-ia/comments' ) as $name ) {
	k_check( null !== wp_get_ability( $name ), 'La herramienta ' . $name . ' está registrada' );
}

/* ================= 1. Páginas y entradas sin el constructor ================= */
$doc = $par( 'Somos una ferretería de barrio.' ) . "\n\n<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">Horario</h3>\n<!-- /wp:heading -->\n\n<!-- wp:group {\"layout\":{\"type\":\"constrained\"}} -->\n<div class=\"wp-block-group\">" . $par( 'Lunes a viernes.' ) . "\n\n" . $par( 'Sábados medio día.' ) . "</div>\n<!-- /wp:group -->";
$r   = k_run( $E, array( 'action' => 'create', 'post_type' => 'page', 'set' => array( 'title' => 'Nosotros', 'content' => $doc, 'excerpt' => 'Quiénes somos.' ) ) );
$nos = (int) ( $r['post_id'] ?? 0 );
$p   = get_post( $nos );
k_check( $ok( $r ) && $p && 'draft' === $p->post_status && 'page' === $p->post_type && $doc === $p->post_content && 'Quiénes somos.' === $p->post_excerpt, 'E: crear una página la deja en borrador con su contenido exacto: ' . k_json( $r ) );
$r = k_run( $E, array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' ) );
k_check( $ok( $r ) && 'trash' === get_post_status( $nos ), 'E: deshacer lo creado lo manda a la papelera: ' . k_json( $r ) );
$r   = k_run( $E, array( 'action' => 'create', 'post_type' => 'page', 'set' => array( 'title' => 'Nosotros', 'content' => $doc ) ) );
$nos = (int) ( $r['post_id'] ?? 0 );
wp_update_post( array( 'ID' => $nos, 'post_status' => 'publish' ) );
k_check( 'closed' === get_post( $nos )->comment_status, 'Preparación: una página nace con los comentarios cerrados' );
$revs = count( wp_get_post_revisions( $nos ) );
$new  = str_replace( 'ferretería de barrio', 'ferretería de confianza', $doc );
$r    = k_run( $E, array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'title' => 'Sobre nosotros', 'content' => $new, 'excerpt' => 'Quiénes somos y cuándo abrimos.', 'slug' => 'sobre-nosotros', 'date' => '2026-03-05 10:30', 'comments' => true, 'order' => 4 ) ) );
$p    = get_post( $nos );
k_check( $ok( $r ) && 'Sobre nosotros' === $p->post_title && $new === $p->post_content && 'sobre-nosotros' === $p->post_name && '2026-03-05 10:30:00' === $p->post_date && 'open' === $p->comment_status && 4 === (int) $p->menu_order && 'publish' === $p->post_status, 'E: editar una página publicada cambia sólo lo pedido: ' . k_json( array( $r, $p->post_name, $p->post_date, $p->comment_status, $p->menu_order, $p->post_status ) ) );
k_check( count( wp_get_post_revisions( $nos ) ) > $revs, 'E: y deja una revisión de WordPress (' . $revs . ' → ' . count( wp_get_post_revisions( $nos ) ) . ')' );
$r = k_run( $E, array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'title' => 'Sobre nosotros' ) ) );
k_check( is_array( $r ) && ! empty( $r['sin_cambios'] ), 'E: lo que ya está así no cambia nada: ' . k_json( $r ) );
$r = k_run( $E, array( 'action' => 'undo' ) );
$p = get_post( $nos );
k_check( $ok( $r ) && 'Nosotros' === $p->post_title && $doc === $p->post_content && 'closed' === $p->comment_status && 0 === (int) $p->menu_order && 'publish' === $p->post_status && 'sobre-nosotros' !== $p->post_name, 'E: deshacer deja título, contenido, dirección y datos como estaban: ' . k_json( array( $r, $p->post_title, $p->post_name, $p->comment_status ) ) );
$r = k_run( $E, array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'color' => 'azul' ) ) );
k_check( $no( $r ) && $doc === get_post( $nos )->post_content, 'E: una clave que no existe se rechaza sin escribir: ' . k_json( $r ) );
$r = k_run( $E, array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'content' => "<!-- wp:paragraph -->\n<p>Sin cerrar." ) ) );
k_check( $no( $r ) && $doc === get_post( $nos )->post_content, 'E: un marcado de bloques sin cerrar se rechaza: ' . k_json( $r ) );
// Lo que el filtro de HTML de verdad le quitaría a una autora no se guarda a medias.
$mia = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Nota de la autora', 'post_content' => '<p>Hola.</p>', 'post_author' => $autor ) );
wp_set_current_user( $autor );
$r = k_run( $E, array( 'action' => 'update', 'post_id' => $mia, 'set' => array( 'content' => '<p>Hola.</p><script>alert(1)</script><iframe src="https://ejemplo.test/"></iframe>' ) ) );
k_check( $no( $r ) && '<p>Hola.</p>' === get_post( $mia )->post_content, 'E: lo que WordPress le quitaría a una autora se rechaza entero: ' . k_json( $r ) );
$r = k_run( $E, array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'title' => 'Otra cosa' ) ) );
k_check( ( $no( $r ) || ( is_wp_error( $r ) ) ) && 'Nosotros' === get_post( $nos )->post_title, 'E: una autora no cambia una página ajena: ' . k_json( $r ) );
wp_set_current_user( $admin );
// Duplicar.
add_post_meta( $nos, 'color_de_fondo', 'azul' );
set_post_thumbnail( $nos, 0 );
$r   = k_run( $E, array( 'action' => 'duplicate', 'post' => 'Nosotros', 'post_type' => 'page' ) );
$dup = (int) ( $r['post_id'] ?? 0 );
$d   = get_post( $dup );
k_check( $ok( $r ) && $d && $dup !== $nos && 'draft' === $d->post_status && $doc === $d->post_content && 'azul' === get_post_meta( $dup, 'color_de_fondo', true ) && false !== strpos( $d->post_title, 'Nosotros' ), 'E: duplicar deja una copia en borrador con su contenido y sus campos: ' . k_json( array( $r, $d ? $d->post_title : null ) ) );
$r = k_run( $E, array( 'action' => 'undo' ) );
k_check( $ok( $r ) && 'trash' === get_post_status( $dup ), 'E: deshacer la copia la manda a la papelera: ' . k_json( $r ) );
// Campos personalizados.
$r = k_run( $E, array( 'action' => 'get', 'post_id' => $nos, 'include' => array( 'fields' ) ) );
k_check( is_array( $r ) && array( array( 'campo' => 'color_de_fondo', 'valor' => 'azul' ) ) === ( $r['campos'] ?? null ) && false === strpos( k_json( $r ), '_edit_lock' ), 'E: get enseña los campos personalizados y no los internos: ' . k_json( $r['campos'] ?? $r ) );
$r = k_run( $E, array( 'action' => 'set_field', 'post_id' => $nos, 'field' => 'color_de_fondo', 'value' => 'verde' ) );
k_check( $ok( $r ) && 'verde' === get_post_meta( $nos, 'color_de_fondo', true ), 'E: cambiar un campo: ' . k_json( $r ) );
$r = k_run( $E, array( 'action' => 'undo' ) );
k_check( $ok( $r ) && array( 'azul' ) === get_post_meta( $nos, 'color_de_fondo' ), 'E: deshacer lo regresa: ' . k_json( $r ) );
$r = k_run( $E, array( 'action' => 'set_field', 'post_id' => $nos, 'field' => 'telefono_de_ventas', 'value' => '55 0000 0000' ) );
$u = k_run( $E, array( 'action' => 'undo' ) );
k_check( $ok( $r ) && $ok( $u ) && ! metadata_exists( 'post', $nos, 'telefono_de_ventas' ), 'E: un campo creado se quita al deshacer: ' . k_json( array( $r, $u ) ) );
$r = k_run( $E, array( 'action' => 'delete_field', 'post_id' => $nos, 'field' => 'color_de_fondo' ) );
$u = k_run( $E, array( 'action' => 'undo' ) );
k_check( $ok( $r ) && $ok( $u ) && array( 'azul' ) === get_post_meta( $nos, 'color_de_fondo' ), 'E: borrar un campo y deshacerlo lo deja igual: ' . k_json( array( $r, $u ) ) );
add_post_meta( $nos, 'varios', 'uno' );
add_post_meta( $nos, 'varios', 'dos' );
update_post_meta( $nos, 'clave_api_pagos', 'no-debe-verse' );
update_post_meta( $nos, 'mapa', 'Zx9' . str_repeat( 'k4Tq', 9 ) );
foreach ( array( 'un campo con varios valores' => 'varios', 'un campo interno' => '_edit_lock', 'la plantilla (interno)' => '_wp_page_template', 'un campo con nombre de clave' => 'clave_api_pagos', 'un campo cuyo valor parece clave' => 'mapa' ) as $what => $field ) {
	$before = get_post_meta( $nos, $field );
	$r      = k_run( $E, array( 'action' => 'set_field', 'post_id' => $nos, 'field' => $field, 'value' => 'x' ) );
	k_check( $no( $r ) && $before === get_post_meta( $nos, $field ) && false === strpos( k_json( $r ), 'no-debe-verse' ), 'E: ' . $what . ' no se cambia: ' . k_json( $r ) );
}
$r = k_run( $E, array( 'action' => 'get', 'post_id' => $nos, 'include' => array( 'fields' ) ) );
k_check( false === strpos( wp_json_encode( $r ), 'no-debe-verse' ) && false === strpos( wp_json_encode( $r ), 'k4Tq' ), 'E: el valor de un campo con nombre o forma de clave nunca sale' );
// Un tipo de contenido propio.
$r  = k_run( $E, array( 'action' => 'create', 'post_type' => 'evento', 'set' => array( 'title' => 'Taller de pintura', 'content' => $par( 'El sábado a las diez.' ) ) ) );
$ev = (int) ( $r['post_id'] ?? 0 );
k_check( $ok( $r ) && 'evento' === get_post_type( $ev ) && 'draft' === get_post_status( $ev ), 'E: crear en un tipo de contenido propio: ' . k_json( $r ) );
$r = k_run( $E, array( 'action' => 'update', 'post' => 'Taller de pintura', 'post_type' => 'evento', 'set' => array( 'excerpt' => 'Cupo limitado.' ) ) );
k_check( $ok( $r ) && 'Cupo limitado.' === get_post( $ev )->post_excerpt, 'E: y editarlo por su título: ' . k_json( $r ) );
$r = k_run( $E, array( 'action' => 'update', 'post_id' => $mia, 'set' => array( 'format' => 'gallery', 'sticky' => true ) ) );
k_check( $ok( $r ) && 'gallery' === get_post_format( $mia ) && is_sticky( $mia ), 'E: formato y fijar en portada de una entrada: ' . k_json( $r ) );
$u = k_run( $E, array( 'action' => 'undo' ) );
k_check( $ok( $u ) && false === get_post_format( $mia ) && ! is_sticky( $mia ), 'E: y su deshacer: ' . k_json( $u ) );
// Una página del constructor no se toca aquí.
$bld = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Promoción', 'post_content' => '<p>Texto que pinta el constructor.</p>' ) );
update_post_meta( $bld, '_elementor_edit_mode', 'builder' );
$r = k_run( $E, array( 'action' => 'update', 'post_id' => $bld, 'set' => array( 'content' => '<p>Otro.</p>' ) ) );
k_check( $no( $r, 'constructor' ) && '<p>Texto que pinta el constructor.</p>' === get_post( $bld )->post_content, 'E: el contenido de una página del constructor no se cambia aquí: ' . k_json( $r ) );

/* ================= 2. Bloques y patrones ================= */
$r    = k_run( $B, array( 'action' => 'list', 'post_id' => $nos ) );
$rows = is_array( $r ) ? ( $r['bloques'] ?? array() ) : array();
k_check( array( '1', '2', '3', '3.1', '3.2' ) === array_column( $rows, 'block' ) && array( 'paragraph', 'heading', 'group', 'paragraph', 'paragraph' ) === array_column( $rows, 'tipo' ), 'B: list numera los bloques con el parse_blocks() real: ' . k_json( $rows ) );
$r = k_run( $B, array( 'action' => 'insert', 'post_id' => $nos, 'text' => 'Aceptamos tarjeta.', 'after' => '2' ) );
$c = get_post( $nos )->post_content;
k_check( $ok( $r ) && false !== strpos( $c, "<!-- /wp:heading -->\n\n" . $par( 'Aceptamos tarjeta.' ) . "\n\n<!-- wp:group" ) && str_replace( $par( 'Aceptamos tarjeta.' ) . "\n\n", '', $c ) === $doc, 'B: insertar un párrafo deja el resto byte a byte igual: ' . k_json( $r ) );
$u = k_run( $B, array( 'action' => 'undo' ) );
k_check( $ok( $u ) && $doc === get_post( $nos )->post_content, 'B: deshacer deja el contenido idéntico' );
$r = k_run( $B, array( 'action' => 'insert', 'post_id' => $nos, 'content' => $par( 'Domingos cerrado.' ), 'inside' => '3' ) );
k_check( $ok( $r ) && false !== strpos( get_post( $nos )->post_content, $par( 'Sábados medio día.' ) . "\n\n" . $par( 'Domingos cerrado.' ) . "</div>\n<!-- /wp:group -->" ), 'B: insertar dentro de un grupo lo pone antes de su cierre: ' . k_json( $r ) );
k_run( $B, array( 'action' => 'undo' ) );
$r = k_run( $B, array( 'action' => 'replace', 'post_id' => $nos, 'block' => '3.1', 'text' => 'Lunes a sábado.' ) );
k_check( $ok( $r ) && str_replace( 'Lunes a viernes.', 'Lunes a sábado.', $doc ) === get_post( $nos )->post_content, 'B: reemplazar un bloque de adentro cambia sólo ese: ' . k_json( $r ) );
k_run( $B, array( 'action' => 'undo' ) );
$r = k_run( $B, array( 'action' => 'move', 'post_id' => $nos, 'block' => '1', 'after' => '3' ) );
$c = get_post( $nos )->post_content;
k_check( $ok( $r ) && 0 === strpos( $c, '<!-- wp:heading' ) && substr( $c, -strlen( $par( 'Somos una ferretería de barrio.' ) ) ) === $par( 'Somos una ferretería de barrio.' ) && array( 'heading', 'group', 'paragraph', 'paragraph', 'paragraph' ) === array_column( k_run( $B, array( 'action' => 'list', 'post_id' => $nos ) )['bloques'] ?? array(), 'tipo' ), 'B: mover un bloque al final: ' . k_json( $r ) );
k_run( $B, array( 'action' => 'undo' ) );
$r = k_run( $B, array( 'action' => 'remove', 'post_id' => $nos, 'block' => '2' ) );
k_check( $ok( $r ) && false === strpos( get_post( $nos )->post_content, 'Horario' ) && false !== strpos( get_post( $nos )->post_content, 'Lunes a viernes.' ), 'B: quitar un bloque: ' . k_json( $r ) );
$u = k_run( $B, array( 'action' => 'undo' ) );
k_check( $ok( $u ) && $doc === get_post( $nos )->post_content, 'B: tras cada deshacer el contenido sigue byte a byte igual' );
foreach ( array(
	'un bloque del núcleo que no existe' => array( 'action' => 'insert', 'post_id' => $nos, 'content' => "<!-- wp:parrafo-inventado -->\n<p>x</p>\n<!-- /wp:parrafo-inventado -->" ),
	'un marcado sin cerrar'              => array( 'action' => 'insert', 'post_id' => $nos, 'content' => "<!-- wp:paragraph -->\n<p>x</p>" ),
	'texto fuera de bloques'             => array( 'action' => 'insert', 'post_id' => $nos, 'content' => '<p>suelto</p>' ),
	'un número de bloque que no existe'  => array( 'action' => 'remove', 'post_id' => $nos, 'block' => '9' ),
	'una página del constructor'         => array( 'action' => 'insert', 'post_id' => $bld, 'text' => 'x' ),
) as $what => $in ) {
	$r = k_run( $B, $in );
	k_check( $no( $r ) && $doc === get_post( $nos )->post_content, 'B: ' . $what . ' se rechaza sin escribir: ' . k_json( $r ) );
}
$r = k_run( $B, array( 'action' => 'insert', 'post_id' => $nos, 'content' => "<!-- wp:otro-complemento/caja {\"tono\":\"claro\"} -->\n<div class=\"caja\">Aviso</div>\n<!-- /wp:otro-complemento/caja -->" ) );
k_check( $ok( $r ) && false !== strpos( get_post( $nos )->post_content, 'wp:otro-complemento/caja {"tono":"claro"}' ), 'B: un bloque de otro complemento se inserta tal cual: ' . k_json( $r ) );
k_run( $B, array( 'action' => 'undo' ) );
wp_set_current_user( $autor );
$r = k_run( $B, array( 'action' => 'insert', 'post_id' => $mia, 'content' => "<!-- wp:html -->\n<script>alert(1)</script>\n<!-- /wp:html -->" ) );
k_check( $no( $r ) && '<p>Hola.</p>' === get_post( $mia )->post_content, 'B: lo que el filtro real le quitaría a una autora no se inserta: ' . k_json( $r ) );
wp_set_current_user( $admin );
// Patrones.
$r   = k_run( $B, array( 'action' => 'pattern_create', 'title' => 'Aviso de horario', 'content' => $par( 'Abrimos de nueve a seis.' ), 'synced' => true ) );
$pat = (int) ( $r['pattern_id'] ?? 0 );
k_check( $ok( $r ) && 'wp_block' === get_post_type( $pat ) && 'publish' === get_post_status( $pat ) && $par( 'Abrimos de nueve a seis.' ) === get_post( $pat )->post_content && '' === (string) get_post_meta( $pat, 'wp_pattern_sync_status', true ), 'B: crear un patrón sincronizado: ' . k_json( $r ) );
$r = k_run( $B, array( 'action' => 'patterns' ) );
k_check( false !== strpos( k_json( $r ), 'Aviso de horario' ) && false !== strpos( wp_json_encode( $r, JSON_UNESCAPED_UNICODE ), 'Llamado de prueba' ), 'B: patterns lista los propios y los del tema: ' . k_json( $r ) );
$r = k_run( $B, array( 'action' => 'insert', 'post_id' => $nos, 'pattern' => 'Aviso de horario' ) );
k_check( $ok( $r ) && $doc . "\n\n" . '<!-- wp:block {"ref":' . $pat . '} /-->' === get_post( $nos )->post_content, 'B: insertar un patrón sincronizado pone su referencia: ' . k_json( array( $r, substr( get_post( $nos )->post_content, -60 ) ) ) );
$r = k_run( $B, array( 'action' => 'insert', 'post_id' => $ev, 'pattern' => 'Llamado de prueba' ) );
k_check( $ok( $r ) && false !== strpos( get_post( $ev )->post_content, 'Pide tu cotización hoy.' ), 'B: insertar un patrón del tema pone su copia: ' . k_json( $r ) );
$r = k_run( $B, array( 'action' => 'pattern_edit', 'pattern' => 'Aviso de horario', 'content' => $par( 'Abrimos de ocho a seis.' ) ) );
k_check( $ok( $r ) && $par( 'Abrimos de ocho a seis.' ) === get_post( $pat )->post_content, 'B: editar un patrón: ' . k_json( $r ) );
$r = k_run( $B, array( 'action' => 'pattern_delete', 'pattern' => 'Aviso de horario' ), false );
k_check( is_array( $r ) && ! empty( $r['needs_confirmation'] ) && false !== strpos( (string) $r['text'], 'Nosotros' ) && 'publish' === get_post_status( $pat ), 'B: borrar un patrón en uso pide el segundo paso y dice dónde se ve: ' . k_json( $r ) );
$r = k_run( $B, array( 'action' => 'pattern_delete', 'pattern' => 'Aviso de horario' ) );
k_check( $ok( $r ) && 'trash' === get_post_status( $pat ), 'B: con el segundo paso va a la papelera: ' . k_json( $r ) );
$u = k_run( $B, array( 'action' => 'undo' ) );
k_check( $ok( $u ) && 'publish' === get_post_status( $pat ), 'B: y deshacer lo regresa publicado: ' . k_json( $u ) );

/* ================= 3. Biblioteca de medios ================= */
$up = wp_upload_dir();
/** Una imagen de verdad con una esquina marcada (arriba a la izquierda, en rojo) y su adjunto con sus tamaños. */
function k_image( $file, $title, $w, $h, $date = null ) {
	$up  = wp_upload_dir();
	$ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
	$img = imagecreatetruecolor( $w, $h );
	imagefill( $img, 0, 0, imagecolorallocate( $img, 20, 60, 200 ) );
	imagefilledrectangle( $img, 0, 0, (int) ( $w / 4 ), (int) ( $h / 4 ), imagecolorallocate( $img, 255, 0, 0 ) );
	for ( $i = 0; $w >= 300 && $i < 40; $i++ ) {
		imagefilledellipse( $img, ( $i * 97 + strlen( $title ) * 13 ) % $w, (int) ( $h / 2 ) + ( $i * 53 ) % (int) ( $h / 2 ), 30, 30, imagecolorallocate( $img, ( $i * 40 ) % 255, 200, ( $i * 17 + strlen( $title ) ) % 255 ) );
	}
	$path = $up['path'] . '/' . $file;
	'png' === $ext ? imagepng( $img, $path ) : imagejpeg( $img, $path, 88 );
	$args = array( 'post_title' => $title, 'post_mime_type' => 'png' === $ext ? 'image/png' : 'image/jpeg', 'post_status' => 'inherit' );
	if ( $date ) {
		$args['post_date'] = $date;
	}
	$id = wp_insert_attachment( $args, $path );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $path ) );
	return (int) $id;
}
function k_red( $file, $x, $y ) {
	$img = imagecreatefromstring( file_get_contents( $file ) );
	$c   = imagecolorsforindex( $img, imagecolorat( $img, $x, $y ) );
	return $c['red'] > 180 && $c['green'] < 90 && $c['blue'] < 90;
}
/** Todos los archivos de la carpeta de subidas del mes con su huella, y los datos del adjunto. */
function k_snap( $id ) {
	$up  = wp_upload_dir();
	$out = array();
	foreach ( glob( $up['path'] . '/*' ) as $f ) {
		if ( is_file( $f ) ) {
			$out[ basename( $f ) ] = md5_file( $f );
		}
	}
	ksort( $out );
	clean_post_cache( $id );
	return array( $out, get_post_meta( $id, '_wp_attached_file', true ), get_post_meta( $id, '_wp_attachment_metadata', true ), get_post_meta( $id, '_wp_attachment_backup_sizes', true ) );
}
$fachada   = k_image( 'fachada.jpg', 'Fachada', 1400, 900, '2026-01-10 09:00:00' );
$mostrador = k_image( 'mostrador.jpg', 'Mostrador', 800, 600, '2026-02-10 09:00:00' );
$nueva     = k_image( 'fachada-nueva.jpg', 'Fachada de este año', 900, 700 );
$bodega    = k_image( 'bodega.jpg', 'Bodega', 2700, 1200 );
$marca     = k_image( 'marca.png', 'Marca', 200, 120 );
$viejo     = k_image( 'cartel-viejo.jpg', 'Cartel viejo', 500, 400 );
file_put_contents( $up['path'] . '/lista-de-precios.pdf', '%PDF-1.4 ' . str_repeat( 'precios ', 300 ) );
$pdf = wp_insert_attachment( array( 'post_title' => 'Lista de precios', 'post_mime_type' => 'application/pdf', 'post_status' => 'inherit' ), $up['path'] . '/lista-de-precios.pdf' );
wp_update_attachment_metadata( $pdf, wp_generate_attachment_metadata( $pdf, $up['path'] . '/lista-de-precios.pdf' ) );
$fm  = wp_get_attachment_metadata( $fachada );
$bm  = wp_get_attachment_metadata( $bodega );
$GLOBALS['k_info']['fachada'] = array( get_post_meta( $fachada, '_wp_attached_file', true ), array_keys( $fm['sizes'] ?? array() ) );
$GLOBALS['k_info']['bodega']  = array( get_post_meta( $bodega, '_wp_attached_file', true ), $bm['original_image'] ?? null );
k_check( ! empty( $fm['sizes']['medium']['file'] ) && ! empty( $bm['original_image'] ) && false !== strpos( (string) get_post_meta( $bodega, '_wp_attached_file', true ), '-scaled' ), 'Preparación: WordPress generó los tamaños y escaló la imagen grande' );
$med_url = $up['url'] . '/' . $fm['sizes']['medium']['file'];
$usa     = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Visítanos', 'post_content' => "<!-- wp:image {\"id\":$fachada,\"sizeSlug\":\"medium\"} -->\n<figure class=\"wp-block-image size-medium\"><img src=\"$med_url\" alt=\"\" class=\"wp-image-$fachada\"/></figure>\n<!-- /wp:image -->" ) );
$nota    = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Abrimos sucursal', 'post_content' => $par( 'Te esperamos.' ) ) );
set_post_thumbnail( $nota, $fachada );
$serv    = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Servicios', 'post_content' => '<img src="' . wp_get_attachment_url( $bodega ) . '">' ) );

$ids = function ( $r ) { $x = array_map( 'intval', array_column( is_array( $r ) ? ( $r['archivos'] ?? array() ) : array(), 'media_id' ) ); sort( $x ); return $x; };
$r   = k_run( $M, array( 'action' => 'list', 'type' => 'image' ) );
k_check( array( $fachada, $mostrador, $nueva, $bodega, $marca, $viejo ) === $ids( $r ), 'M: list por tipo, con el WP_Query real, trae sólo imágenes: ' . k_json( $ids( $r ) ) );
$r = k_run( $M, array( 'action' => 'list', 'type' => 'document' ) );
k_check( array( (int) $pdf ) === $ids( $r ), 'M: y sólo documentos: ' . k_json( $ids( $r ) ) );
$r = k_run( $M, array( 'action' => 'list', 'search' => 'fachada' ) );
k_check( array( $fachada, $nueva ) === $ids( $r ), 'M: list por nombre: ' . k_json( $ids( $r ) ) );
$r = k_run( $M, array( 'action' => 'list', 'after' => '2026-01-01', 'before' => '2026-01-31' ) );
k_check( array( $fachada ) === $ids( $r ), 'M: list por fechas: ' . k_json( $ids( $r ) ) );
$r = k_run( $M, array( 'action' => 'list', 'unused' => true ) );
$x = array( $mostrador, $nueva, $marca, $viejo, (int) $pdf );
sort( $x );
k_check( $x === $ids( $r ) && false !== strpos( (string) ( $r['nota'] ?? '' ), 'lugares que no puedo ver' ), 'M: sin usar deja fuera lo usado en un bloque, como imagen destacada o por su dirección: ' . k_json( array( $ids( $r ), $x ) ) );
$r = k_run( $M, array( 'action' => 'list', 'order' => 'size', 'limit' => 1 ) );
$big = (int) ( $r['archivos'][0]['kb'] ?? 0 );
$r2  = k_run( $M, array( 'action' => 'list', 'min_kb' => max( 1, $big ) ) );
k_check( $big > 0 && 1 === count( $r['archivos'] ) && in_array( (int) $r['archivos'][0]['media_id'], $ids( $r2 ), true ) && count( $ids( $r2 ) ) <= 2, 'M: lo más pesado primero y el peso mínimo: ' . k_json( array( $r['archivos'][0] ?? null, $ids( $r2 ) ) ) );
$r = k_run( $M, array( 'action' => 'get', 'media' => 'fachada.jpg' ) );
k_check( is_array( $r ) && $fachada === (int) ( $r['media_id'] ?? 0 ) && '1400 × 900' === ( $r['medidas'] ?? '' ) && in_array( 'la página «Visítanos»', (array) ( $r['se_usa_en'] ?? array() ), true ) && in_array( 'la entrada «Abrimos sucursal»', (array) $r['se_usa_en'], true ) && 2 === count( $r['se_usa_en'] ), 'M: get da los detalles y dónde se usa: ' . k_json( $r ) );
$r = k_run( $M, array( 'action' => 'get', 'media' => 'fachada' ) );
k_check( is_array( $r ) && $fachada === (int) ( $r['media_id'] ?? 0 ), 'M: el nombre exacto gana a los parecidos: ' . k_json( $r ) );
// Leyenda y descripción.
$r = k_run( $M, array( 'action' => 'update', 'media' => 'Mostrador', 'set' => array( 'caption' => 'El mostrador de la tienda.', 'description' => 'Foto de la mañana.' ) ) );
$p = get_post( $mostrador );
k_check( $ok( $r ) && 'El mostrador de la tienda.' === $p->post_excerpt && 'Foto de la mañana.' === $p->post_content && 'Mostrador' === $p->post_title && 'inherit' === $p->post_status, 'M: leyenda y descripción: ' . k_json( $r ) );
$u = k_run( $M, array( 'action' => 'undo' ) );
$p = get_post( $mostrador );
k_check( $ok( $u ) && '' === $p->post_excerpt && '' === $p->post_content, 'M: y su deshacer: ' . k_json( $u ) );
$r = k_run( $M, array( 'action' => 'update', 'media' => 'Mostrador', 'set' => array( 'alt' => 'x' ) ) );
k_check( $no( $r, 'image_text' ), 'M: el texto alternativo se manda a su herramienta: ' . k_json( $r ) );
// Reemplazar el archivo conservando el adjunto y sus usos.
$antes = k_snap( $fachada );
$r     = k_run( $M, array( 'action' => 'replace', 'media' => 'fachada.jpg', 'with' => 'Fachada de este año' ) );
$now   = k_snap( $fachada );
$m     = wp_get_attachment_metadata( $fachada );
$size  = getimagesize( $up['path'] . '/fachada.jpg' );
$msize = is_file( $up['path'] . '/' . $fm['sizes']['medium']['file'] ) ? getimagesize( $up['path'] . '/' . $fm['sizes']['medium']['file'] ) : array( 0, 0 );
k_check( $ok( $r ) && $antes[1] === $now[1] && 900 === $size[0] && 700 === $size[1] && 900 === (int) $m['width'] && md5_file( $up['path'] . '/fachada.jpg' ) === md5_file( $up['path'] . '/fachada-nueva.jpg' ), 'M: reemplazar deja el mismo adjunto y la misma dirección con el archivo nuevo: ' . k_json( array( $r, $size, $m['width'] ?? null ) ) );
k_check( $msize[0] === (int) $fm['sizes']['medium']['width'] && $msize[1] === (int) $fm['sizes']['medium']['height'] && $now[0][ $fm['sizes']['medium']['file'] ] !== $antes[0][ $fm['sizes']['medium']['file'] ], 'M: la dirección del tamaño que usa la página sigue sirviendo, con su medida y la imagen nueva: ' . k_json( array( $fm['sizes']['medium'], $msize, array_keys( $now[0] ) ) ) );
k_check( array() === array_diff( array_keys( $antes[0] ), array_keys( $now[0] ) ), 'M: ninguna dirección de antes quedó rota: ' . k_json( array_values( array_diff( array_keys( $antes[0] ), array_keys( $now[0] ) ) ) ) );
k_check( null !== get_post( $nueva ) && (int) get_post_thumbnail_id( $nota ) === $fachada && false !== strpos( get_post( $usa )->post_content, $med_url ) && 'Fachada' === get_post( $fachada )->post_title, 'M: el archivo nuevo sigue en la biblioteca y los usos no se tocaron' );
$u = k_run( $M, array( 'action' => 'undo' ) );
$d = k_snap( $fachada );
k_check( $ok( $u ) && $antes === $d, 'M: deshacer el reemplazo deja cada archivo y cada dato byte a byte como estaba: ' . k_json( array( $u, array_keys( array_diff_assoc( $d[0], $antes[0] ) ), array_keys( array_diff_key( $antes[0], $d[0] ) ), $antes[2] === $d[2] ) ) );
k_check( array() === glob( $up['basedir'] . '/digitalisimo-ai-undo/*', GLOB_ONLYDIR ), 'M: y borra su copia' );
// La imagen escalada por WordPress («-scaled») por una chica: su dirección de antes sigue.
$antes = k_snap( $bodega );
$r     = k_run( $M, array( 'action' => 'replace', 'media' => 'Bodega', 'with_id' => $mostrador ) );
$now   = k_snap( $bodega );
k_check( $ok( $r ) && is_file( $up['path'] . '/bodega-scaled.jpg' ) && is_file( $up['path'] . '/bodega.jpg' ) && array() === array_diff( array_keys( $antes[0] ), array_keys( $now[0] ) ) && md5_file( $up['path'] . '/bodega.jpg' ) === md5_file( $up['path'] . '/mostrador.jpg' ), 'M: reemplazar una imagen que WordPress había escalado conserva sus direcciones: ' . k_json( array( $r, $now[1], array_values( array_diff( array_keys( $antes[0] ), array_keys( $now[0] ) ) ) ) ) );
$u = k_run( $M, array( 'action' => 'undo' ) );
k_check( $ok( $u ) && $antes === k_snap( $bodega ), 'M: y su deshacer la deja idéntica: ' . k_json( $u ) );
$r = k_run( $M, array( 'action' => 'replace', 'media' => 'Bodega', 'with' => 'Lista de precios' ) );
k_check( $no( $r, 'otro tipo' ) && $antes === k_snap( $bodega ), 'M: reemplazar con otro tipo de archivo se rechaza: ' . k_json( $r ) );
// Girar, voltear y recortar con el editor de imágenes real.
$antes = k_snap( $marca );
k_check( k_red( $up['path'] . '/marca.png', 5, 5 ) && ! k_red( $up['path'] . '/marca.png', 190, 110 ), 'Preparación: la imagen de prueba lleva su marca arriba a la izquierda' );
$r   = k_run( $M, array( 'action' => 'edit_image', 'media' => 'Marca', 'rotate' => 'left' ) );
$now = get_attached_file( $marca );
$s   = is_file( $now ) ? getimagesize( $now ) : array( 0, 0 );
k_check( $ok( $r ) && basename( $now ) !== 'marca.png' && 120 === $s[0] && 200 === $s[1] && k_red( $now, 5, 194 ) && ! k_red( $now, 5, 5 ) && is_file( $up['path'] . '/marca.png' ), 'M: girar a la izquierda con el editor real (la esquina marcada baja a la izquierda) guarda un archivo nuevo y conserva el original: ' . k_json( array( $r, basename( $now ), $s ) ) );
$u = k_run( $M, array( 'action' => 'undo' ) );
k_check( $ok( $u ) && $antes === k_snap( $marca ), 'M: deshacer deja archivos y datos idénticos: ' . k_json( array( $u, array_keys( array_diff_key( k_snap( $marca )[0], $antes[0] ) ) ) ) );
$r   = k_run( $M, array( 'action' => 'edit_image', 'media' => 'Marca', 'rotate' => 'right' ) );
$now = get_attached_file( $marca );
k_check( $ok( $r ) && k_red( $now, 114, 5 ), 'M: a la derecha, la esquina marcada queda arriba a la derecha: ' . k_json( $r ) );
k_run( $M, array( 'action' => 'undo' ) );
$r   = k_run( $M, array( 'action' => 'edit_image', 'media' => 'Marca', 'flip' => 'horizontal' ) );
$now = get_attached_file( $marca );
k_check( $ok( $r ) && k_red( $now, 194, 5 ) && ! k_red( $now, 5, 5 ), 'M: voltear como espejo: ' . k_json( $r ) );
k_run( $M, array( 'action' => 'undo' ) );
$r   = k_run( $M, array( 'action' => 'edit_image', 'media' => 'Marca', 'flip' => 'vertical' ) );
$now = get_attached_file( $marca );
k_check( $ok( $r ) && k_red( $now, 5, 114 ) && ! k_red( $now, 5, 5 ), 'M: voltear de cabeza: ' . k_json( $r ) );
k_run( $M, array( 'action' => 'undo' ) );
$r   = k_run( $M, array( 'action' => 'edit_image', 'media' => 'Marca', 'crop' => array( 'x' => 100, 'y' => 20, 'width' => 80, 'height' => 60 ) ) );
$now = get_attached_file( $marca );
$s   = is_file( $now ) ? getimagesize( $now ) : array( 0, 0 );
k_check( $ok( $r ) && 80 === $s[0] && 60 === $s[1] && ! k_red( $now, 2, 2 ), 'M: recortar en píxeles reales: ' . k_json( array( $r, $s ) ) );
$u = k_run( $M, array( 'action' => 'undo' ) );
k_check( $ok( $u ) && $antes === k_snap( $marca ), 'M: tras cada deshacer la imagen sigue idéntica' );
$r = k_run( $M, array( 'action' => 'edit_image', 'media' => 'Marca', 'crop' => array( 'x' => 150, 'y' => 0, 'width' => 80, 'height' => 60 ) ) );
k_check( $no( $r, 'se sale' ) && $antes === k_snap( $marca ), 'M: un recorte que se sale se rechaza: ' . k_json( $r ) );
// Una imagen grande, con sus tamaños: girarla y deshacer.
$antes = k_snap( $mostrador );
$r     = k_run( $M, array( 'action' => 'edit_image', 'media_id' => $mostrador, 'rotate' => 'half' ) );
$m     = wp_get_attachment_metadata( $mostrador );
k_check( $ok( $r ) && 800 === (int) $m['width'] && ! empty( $m['sizes']['thumbnail']['file'] ) && is_file( $up['path'] . '/' . $m['sizes']['thumbnail']['file'] ) && is_file( $up['path'] . '/mostrador.jpg' ) && k_red( get_attached_file( $mostrador ), 795, 595 ), 'M: media vuelta a una imagen con tamaños: ' . k_json( array( $r, array_keys( $m['sizes'] ) ) ) );
$u = k_run( $M, array( 'action' => 'undo' ) );
k_check( $ok( $u ) && $antes === k_snap( $mostrador ), 'M: y deshacer borra lo nuevo y deja lo de antes: ' . k_json( array( $u, array_keys( array_diff_key( k_snap( $mostrador )[0], $antes[0] ) ) ) ) );
// Borrar para siempre: dos pasos, dice dónde se usa.
$r = k_run( $M, array( 'action' => 'delete', 'media' => 'fachada.jpg' ), false );
k_check( is_array( $r ) && ! empty( $r['needs_confirmation'] ) && false === ( $r['can_undo'] ?? null ) && false !== strpos( (string) $r['text'], 'la página «Visítanos»' ) && false !== strpos( (string) $r['text'], 'la entrada «Abrimos sucursal»' ) && false !== strpos( (string) $r['text'], 'No se puede deshacer' ) && null !== get_post( $fachada ) && is_file( $up['path'] . '/fachada.jpg' ), 'M: borrar pide el segundo paso, dice dónde se usa y que no se puede deshacer: ' . k_json( $r ) );
$files = array_merge( array( 'cartel-viejo.jpg' ), array_column( wp_get_attachment_metadata( $viejo )['sizes'] ?? array(), 'file' ) );
$r     = k_run( $M, array( 'action' => 'delete', 'ids' => array( $viejo, (int) $pdf ) ) );
$left  = array_filter( $files, function ( $f ) use ( $up ) { return is_file( $up['path'] . '/' . $f ); } );
k_check( $ok( $r ) && 2 === (int) ( $r['borrados'] ?? 0 ) && null === get_post( $viejo ) && null === get_post( $pdf ) && count( $files ) > 1 && array() === $left && ! is_file( $up['path'] . '/lista-de-precios.pdf' ), 'M: con el segundo paso se borran los adjuntos, sus archivos y sus tamaños: ' . k_json( array( $r, $files, $left ) ) );
$u = k_run( $M, array( 'action' => 'undo' ) );
k_check( $no( $u, 'para siempre' ), 'M: y no ofrece deshacerlo: ' . k_json( $u ) );
wp_set_current_user( $autor );
$r = k_run( $M, array( 'action' => 'delete', 'media_id' => $mostrador ) );
k_check( is_wp_error( $r ) && null !== get_post( $mostrador ), 'M: una autora no borra el archivo de otra persona: ' . k_json( $r ) );
$r = k_run( $M, array( 'action' => 'replace', 'media_id' => $mostrador, 'with_id' => $nueva ) );
k_check( is_wp_error( $r ), 'M: ni lo reemplaza: ' . k_json( $r ) );
wp_set_current_user( $admin );

/* ================= 4. Menús ================= */
$N       = 'digitalisimo-ia/menus';
$contact = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Contacto', 'post_content' => $par( 'Escríbenos.' ) ) );
$tag     = wp_insert_term( 'Ofertas', 'post_tag' );
$r       = k_run( $N, array( 'action' => 'create', 'name' => 'Pie', 'location' => 'Menú del pie' ) );
$menu    = wp_get_nav_menu_object( 'Pie' );
k_check( $ok( $r ) && $menu && (int) ( get_nav_menu_locations()['pie'] ?? 0 ) === (int) $menu->term_id, 'N: crear un menú y ponerlo en su lugar: ' . k_json( $r ) );
$r     = k_run( $N, array( 'action' => 'add', 'menu' => 'Pie', 'type' => 'page', 'title' => 'Contacto', 'settings' => array( 'new_tab' => true, 'classes' => 'destacado' ) ) );
$items = wp_get_nav_menu_items( $menu->term_id );
k_check( $ok( $r ) && 1 === count( $items ) && (int) $items[0]->object_id === $contact && '_blank' === $items[0]->target && in_array( 'destacado', (array) $items[0]->classes, true ), 'N: agregar una página con sus opciones (pestaña nueva y clase): ' . k_json( array( $r, $items[0]->target ?? null, $items[0]->classes ?? null ) ) );
$r     = k_run( $N, array( 'action' => 'add', 'menu' => 'Pie', 'type' => 'link', 'title' => 'Mapa', 'url' => 'https://ejemplo.test/mapa' ) );
$r2    = k_run( $N, array( 'action' => 'edit', 'menu' => 'Pie', 'item' => 'Mapa', 'url' => 'https://ejemplo.test/como-llegar', 'settings' => array( 'title_attr' => 'Cómo llegar', 'description' => 'Abre el mapa', 'rel' => 'nofollow' ) ) );
$items = wp_get_nav_menu_items( $menu->term_id );
$mapa  = array_values( array_filter( $items, function ( $i ) { return 'Mapa' === $i->title; } ) )[0] ?? null;
k_check( $ok( $r ) && $ok( $r2 ) && $mapa && 'Cómo llegar' === $mapa->attr_title && 'Abre el mapa' === $mapa->description && 'nofollow' === $mapa->xfn && 'https://ejemplo.test/como-llegar' === $mapa->url, 'N: editar las opciones de un enlace: ' . k_json( array( $r2, $mapa ? array( $mapa->attr_title, $mapa->description, $mapa->xfn, $mapa->url ) : null ) ) );
$u     = k_run( $N, array( 'action' => 'undo' ) );
$items = wp_get_nav_menu_items( $menu->term_id );
$mapa  = array_values( array_filter( $items, function ( $i ) { return 'Mapa' === $i->title; } ) )[0] ?? null;
k_check( $ok( $u ) && $mapa && '' === $mapa->attr_title && '' === $mapa->description && '' === $mapa->xfn && 'https://ejemplo.test/mapa' === $mapa->url, 'N: y deshacerlo las deja como estaban: ' . k_json( array( $u, $mapa ? array( $mapa->attr_title, $mapa->xfn, $mapa->url ) : null ) ) );
$r     = k_run( $N, array( 'action' => 'add', 'menu' => 'Pie', 'type' => 'post_tag', 'title' => 'Ofertas' ) );
$items = wp_get_nav_menu_items( $menu->term_id );
k_check( $ok( $r ) && 3 === count( $items ) && 'post_tag' === end( $items )->object, 'N: agregar una etiqueta (un tipo que antes no se podía): ' . k_json( $r ) );
$r = k_run( $N, array( 'action' => 'edit', 'menu' => 'Pie', 'settings' => array( 'auto_add' => true ) ) );
k_check( $ok( $r ) && in_array( (int) $menu->term_id, array_map( 'intval', (array) ( get_option( 'nav_menu_options' )['auto_add'] ?? array() ) ), true ), 'N: agregar solas las páginas nuevas: ' . k_json( $r ) );
$r = k_run( $N, array( 'action' => 'options' ) );
k_check( is_array( $r ) && false !== strpos( k_json( $r ), 'new_tab' ), 'N: options dice qué opciones valen: ' . k_json( $r ) );

/* ================= 5. Widgets de barras laterales y pie ================= */
// Las áreas se leen de su opción: wp_get_sidebars_widgets() guarda en memoria lo que leyó al principio de la petición.
$W = 'digitalisimo-ia/widgets';
$r = k_run( $W, array( 'action' => 'list' ) );
k_check( false !== strpos( k_json( $r ), 'Barra lateral' ), 'W: list ve las áreas del tema: ' . k_json( $r ) );
$r    = k_run( $W, array( 'action' => 'add', 'area' => 'Barra lateral', 'kind' => 'recent-posts', 'title' => 'Lo último', 'settings' => array( 'number' => 3, 'show_date' => true ) ) );
$inst = array_values( array_filter( (array) get_option( 'widget_recent-posts', array() ), 'is_array' ) );
$side = (array) ( get_option( 'sidebars_widgets', array() )['lateral'] ?? array() );
k_check( $ok( $r ) && $inst && 'Lo último' === ( end( $inst )['title'] ?? '' ) && 3 === (int) ( end( $inst )['number'] ?? 0 ) && ! empty( end( $inst )['show_date'] ) && (bool) preg_grep( '/^recent-posts-\d+$/', $side ), 'W: agregar un widget heredado con sus ajustes: ' . k_json( array( $r, end( $inst ), $side ) ) );
$r    = k_run( $W, array( 'action' => 'edit', 'widget' => 'Lo último', 'settings' => array( 'number' => 5 ) ) );
$inst = array_values( array_filter( (array) get_option( 'widget_recent-posts', array() ), 'is_array' ) );
k_check( $ok( $r ) && 5 === (int) ( end( $inst )['number'] ?? 0 ) && 'Lo último' === ( end( $inst )['title'] ?? '' ), 'W: editar sus ajustes con su update() real: ' . k_json( array( $r, end( $inst ) ) ) );
$u    = k_run( $W, array( 'action' => 'undo' ) );
$inst = array_values( array_filter( (array) get_option( 'widget_recent-posts', array() ), 'is_array' ) );
k_check( $ok( $u ) && 3 === (int) ( end( $inst )['number'] ?? 0 ), 'W: y deshacerlo: ' . k_json( array( $u, end( $inst ) ) ) );
$blk  = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Horario</h2>\n<!-- /wp:heading -->\n\n" . $par( 'Lunes a sábado.' );
$r    = k_run( $W, array( 'action' => 'add', 'area' => 'Pie', 'kind' => 'block', 'content' => $blk ) );
$inst = array_values( array_filter( (array) get_option( 'widget_block', array() ), 'is_array' ) );
k_check( $ok( $r ) && $inst && $blk === ( end( $inst )['content'] ?? '' ) && (bool) preg_grep( '/^block-\d+$/', (array) ( get_option( 'sidebars_widgets', array() )['pie'] ?? array() ) ), 'W: agregar un bloque al pie con su marcado exacto: ' . k_json( array( $r, end( $inst ) ) ) );
$r    = k_run( $W, array( 'action' => 'move', 'widget' => 'Lo último', 'area' => 'inactivos' ) );
k_check( $ok( $r ) && (bool) preg_grep( '/^recent-posts-\d+$/', (array) ( get_option( 'sidebars_widgets', array() )['wp_inactive_widgets'] ?? array() ) ) && ! preg_grep( '/^recent-posts-\d+$/', (array) ( get_option( 'sidebars_widgets', array() )['lateral'] ?? array() ) ), 'W: mandar un widget a inactivos: ' . k_json( $r ) );
$u = k_run( $W, array( 'action' => 'undo' ) );
k_check( $ok( $u ) && (bool) preg_grep( '/^recent-posts-\d+$/', (array) ( get_option( 'sidebars_widgets', array() )['lateral'] ?? array() ) ), 'W: y regresarlo: ' . k_json( $u ) );

/* ================= 6. Categorías y etiquetas ================= */
$TT = 'digitalisimo-ia/post-terms';
$r  = k_run( $TT, array( 'action' => 'create_term', 'taxonomy' => 'categoría', 'term' => 'Guías de compra', 'description' => 'Consejos para elegir bien.' ) );
$t  = get_term_by( 'name', 'Guías de compra', 'category' );
k_check( $ok( $r ) && $t && 'Consejos para elegir bien.' === $t->description && 0 === (int) $t->count, 'T: crear una categoría sin ponerla en nada: ' . k_json( $r ) );
$u = k_run( $TT, array( 'action' => 'undo' ) );
k_check( $ok( $u ) && ! get_term_by( 'name', 'Guías de compra', 'category' ), 'T: y deshacerlo la quita: ' . k_json( $u ) );

/* ================= 7. Comentarios ================= */
$K   = 'digitalisimo-ia/comments';
$c1  = wp_insert_comment( array( 'comment_post_ID' => $nota, 'comment_author' => 'Robot Cinco', 'comment_author_email' => 'robot@ejemplo.test', 'comment_content' => 'Compra seguidores ahora', 'comment_approved' => 'trash' ) );
$c2  = wp_insert_comment( array( 'comment_post_ID' => $nota, 'comment_author' => 'Sara Luz', 'comment_author_email' => 'sara@ejemplo.test', 'comment_content' => '¿Abren los domingos?', 'comment_approved' => 1, 'comment_date' => '2026-03-05 10:30:00', 'comment_date_gmt' => get_gmt_from_date( '2026-03-05 10:30:00' ) ) );
$r   = k_run( $K, array( 'action' => 'search', 'status' => 'trash' ) );
k_check( false !== strpos( k_json( $r ), 'Robot Cinco' ) && false === strpos( wp_json_encode( $r ), 'ejemplo.test' ), 'K: buscar en la papelera, sin correos: ' . k_json( $r ) );
$r = k_run( $K, array( 'action' => 'delete', 'comment_ids' => array( $c1 ) ), false );
k_check( is_array( $r ) && ! empty( $r['needs_confirmation'] ) && null !== get_comment( $c1 ), 'K: borrar para siempre pide el segundo paso: ' . k_json( $r ) );
$r = k_run( $K, array( 'action' => 'delete', 'comment_ids' => array( $c1 ) ) );
k_check( $ok( $r ) && null === get_comment( $c1 ), 'K: con el segundo paso se borra: ' . k_json( $r ) );
$gmt = get_comment( $c2 )->comment_date_gmt;
$r   = k_run( $K, array( 'action' => 'edit', 'comment_ids' => array( $c2 ), 'new_author' => 'Sara L.', 'new_date' => '2026-04-01 08:00' ) );
$c   = get_comment( $c2 );
k_check( $ok( $r ) && 'Sara L.' === $c->comment_author && '2026-04-01 08:00:00' === $c->comment_date && get_gmt_from_date( '2026-04-01 08:00:00' ) === $c->comment_date_gmt, 'K: cambiar el nombre y la fecha de un comentario (con su hora universal): ' . k_json( array( $r, $c->comment_date, $c->comment_date_gmt ) ) );
$u = k_run( $K, array( 'action' => 'undo' ) );
$c = get_comment( $c2 );
k_check( $ok( $u ) && 'Sara Luz' === $c->comment_author && '2026-03-05 10:30:00' === $c->comment_date && $gmt === $c->comment_date_gmt, 'K: y deshacerlo regresa la fecha y su hora universal: ' . k_json( array( $u, $c->comment_date, $c->comment_date_gmt, $gmt ) ) );
wp_set_comment_status( $c2, 'spam' );
$r = k_run( $K, array( 'action' => 'empty', 'status' => 'spam' ) );
k_check( $ok( $r ) && null === get_comment( $c2 ), 'K: vaciar el spam (en dos pasos): ' . k_json( $r ) );

/* ================= 8. Otro proceso cambia lo mismo entre la tarjeta y el «Sí» ================= */
// Se escribe directo en la base, sin tocar lo que esta petición ya tiene leído: como si lo hiciera otra petición. Al
// confirmar, con el candado puesto, la herramienta lo vuelve a leer y se niega.
global $wpdb;
$sealed = function ( $name, array $in ) {
	$card = apply_filters( 'digitalisimo_ai_assistant_card', null, $name, $in );
	$card = is_array( $card ) ? $card : ( 'digitalisimo-ia/post-terms' === $name ? Digitalisimo_AI_Post_Terms::card( $in ) : array() );
	return $in + (array) ( $card['server_input'] ?? array() );
};
$menu = wp_create_nav_menu( 'Menú del sello' );
$link = wp_update_nav_menu_item( $menu, 0, array( 'menu-item-title' => 'Mapa', 'menu-item-url' => 'https://ejemplo.test/mapa', 'menu-item-type' => 'custom', 'menu-item-status' => 'publish' ) );
$cat  = wp_insert_term( 'Avisos del sello', 'category' )['term_id'];
$cases = array(
	'widgets'     => array( $W, array( 'action' => 'move', 'widget' => 'Lo último', 'area' => 'inactivos' ), function () use ( $wpdb ) {
		$all              = get_option( 'sidebars_widgets' );
		$all['lateral'][] = 'search-77';
		$wpdb->update( $wpdb->options, array( 'option_value' => serialize( $all ) ), array( 'option_name' => 'sidebars_widgets' ) );
	} ),
	'menús'       => array( 'digitalisimo-ia/menus', array( 'action' => 'rename', 'menu' => 'Menú del sello', 'item' => 'Mapa', 'name' => 'Cómo llegar' ), function () use ( $wpdb, $link ) {
		$wpdb->update( $wpdb->posts, array( 'post_excerpt' => 'Lo que alguien puso' ), array( 'ID' => $link ) );
	} ),
	'categorías'  => array( $TT, array( 'action' => 'edit_term', 'taxonomy' => 'categoría', 'term_id' => $cat, 'new_name' => 'Otro nombre' ), function () use ( $wpdb, $cat ) {
		$wpdb->update( $wpdb->term_taxonomy, array( 'description' => 'Lo que alguien puso' ), array( 'term_id' => $cat ) );
	} ),
);
foreach ( $cases as $what => $case ) {
	$in = $sealed( $case[0], $case[1] );
	$case[2]();
	$r = wp_get_ability( $case[0] )->execute( $in );
	k_check( isset( $in['seal'] ) && $no( $r, 'algo de lo que decía la tarjeta cambió' ), 'S: ' . $what . ': si otro proceso lo cambió, no se escribe: ' . k_json( array( isset( $in['seal'] ), $r ) ) );
	$r = wp_get_ability( $case[0] )->execute( $sealed( $case[0], $case[1] ) );
	k_check( $ok( $r ), 'S: ' . $what . ': con la tarjeta de nuevo, sí: ' . k_json( $r ) );
}

/* ------------------------------------------------------------------ */
/* 9. La segunda revisión (2026-12-29): enlaces sueltos y usos que no se veían. */
/* ------------------------------------------------------------------ */
// WordPress guarda en un enlace suelto su propio número: vuelto a crear es otro, y recuperar el menú fallaba.
$suelto = wp_create_nav_menu( 'Con WhatsApp' );
wp_update_nav_menu_item( $suelto, 0, array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $nos, 'menu-item-position' => 1, 'menu-item-status' => 'publish' ) );
wp_update_nav_menu_item( $suelto, 0, array( 'menu-item-type' => 'custom', 'menu-item-title' => 'WhatsApp', 'menu-item-url' => 'https://wa.me/5210000000', 'menu-item-position' => 2, 'menu-item-status' => 'publish' ) );
$menu9 = function () { return array_map( function ( $i ) { return $i->type . '|' . $i->title . '|' . $i->url; }, (array) wp_get_nav_menu_items( 'Con WhatsApp' ) ); };
$was   = $menu9();
$r     = k_run( $N, array( 'action' => 'remove', 'menu' => 'Con WhatsApp', 'item' => 'WhatsApp' ) );
$u     = k_run( $N, array( 'action' => 'undo' ) );
k_check( $ok( $r ) && $ok( $u ) && $was === $menu9(), 'R: quitar un enlace suelto y deshacerlo deja el menú igual: ' . k_json( array( $r, $u, $menu9() ) ) );
$r = k_run( $N, array( 'action' => 'delete', 'menu' => 'Con WhatsApp' ) );
$u = k_run( $N, array( 'action' => 'undo' ) );
k_check( $ok( $r ) && $ok( $u ) && 2 === count( $was ) && $was === $menu9(), 'R: borrar un menú con un enlace suelto y recuperarlo lo deja igual: ' . k_json( array( $r, $u, $menu9() ) ) );
// Los usos, uno por uno y todos a la vez, tienen que decir lo mismo.
$foto9 = function ( $name ) use ( $up ) {
	$im = imagecreatetruecolor( 60, 50 );
	imagejpeg( $im, $up['path'] . "/$name.jpg" );
	$id = wp_insert_attachment( array( 'post_title' => $name, 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ), $up['path'] . "/$name.jpg" );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $up['path'] . "/$name.jpg" ) );
	return $id;
};
$page9 = function ( $content = 'x' ) { return wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Uso', 'post_content' => $content ) ) ); };
$use9  = array(
	'campo de ACF'       => function ( $id ) use ( $page9 ) { $p = $page9(); update_post_meta( $p, 'imagen_propiedad', (string) $id ); update_post_meta( $p, '_imagen_propiedad', 'field_1' ); },
	'galería de ACF'     => function ( $id ) use ( $page9 ) { $p = $page9(); update_post_meta( $p, 'galeria_propiedad', array( (string) $id ) ); update_post_meta( $p, '_galeria_propiedad', 'field_2' ); },
	'bloque de ACF'      => function ( $id ) use ( $page9 ) { $page9( '<!-- wp:acf/ficha {"data":{"imagen_venta":' . $id . ',"_imagen_venta":"field_3"}} /-->' ); },
	'código corto'       => function ( $id ) use ( $page9 ) { $page9( '[vc_single_image image="' . $id . '" css=".a{b:c}[x]"]' ); },
	'página del archivo' => function ( $id ) use ( $page9 ) { $page9( '<a href="' . home_url( '/?attachment_id=' . $id ) . '">ver</a>' ); },
	'respaldo dinámico'  => function ( $id ) use ( $page9 ) { $p = $page9(); update_post_meta( $p, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'aa', 'elType' => 'widget', 'settings' => array( '__dynamic__' => array( 'image' => '[elementor-tag id="1" name="x" settings="' . rawurlencode( wp_json_encode( array( 'fallback' => array( 'url' => wp_get_attachment_url( $id ), 'id' => $id ) ) ) ) . '"]' ) ) ) ) ) ) ); },
	'perfil'             => function ( $id ) { update_user_meta( get_current_user_id(), 'firma', (string) $id ); update_user_meta( get_current_user_id(), '_firma', 'field_4' ); },
	'opciones de ACF'    => function ( $id ) { update_option( 'options_firma', (string) $id ); update_option( '_options_firma', 'field_5' ); },
	'categoría'          => function ( $id ) use ( $cat ) { update_term_meta( $cat, 'thumbnail_id', (string) $id ); },
	'elemento de menú'   => function ( $id ) use ( $suelto ) { $m = wp_get_nav_menu_object( 'Con WhatsApp' ); wp_update_nav_menu_item( $m->term_id, 0, array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'attachment', 'menu-item-object-id' => $id, 'menu-item-status' => 'publish' ) ); },
	'nada'               => function () {},
);
$made = array();
foreach ( $use9 as $how => $put ) {
	$made[ $how ] = $foto9( 'uso-' . sanitize_title( $how ) );
	$put( $made[ $how ] );
}
Digitalisimo_AI_Content_Uses::forget();
$q0   = $wpdb->num_queries;
$r    = k_run( $M, array( 'action' => 'list', 'unused' => true, 'limit' => 50 ) );
$q0   = $wpdb->num_queries - $q0;
$free = $ids( $r );
foreach ( $made as $how => $id ) {
	$g = k_run( $M, array( 'action' => 'get', 'media_id' => $id ) );
	k_check( isset( $g['se_usa_en'] ) && ( 'nada' === $how ) === ( array() === $g['se_usa_en'] ) && ( 'nada' === $how ) === in_array( $id, $free, true ), 'R: ' . $how . ': buscado solo y en la lista de «sin usar» sale lo mismo: ' . k_json( array( $g['se_usa_en'] ?? $g, in_array( $id, $free, true ) ) ) );
}
foreach ( $free as $id ) {
	$g = k_run( $M, array( 'action' => 'get', 'media_id' => $id ) );
	k_check( array() === ( $g['se_usa_en'] ?? null ), 'R: ninguno de los «sin usar» se encuentra al buscarlo solo: ' . k_json( $g ) );
}
k_check( $q0 < 120, 'R: la lista recorre el contenido una vez (' . $q0 . ' consultas)' );
$r = k_run( $N, array( 'action' => 'edit', 'menu' => 'Con WhatsApp', 'item' => 'WhatsApp', 'settings' => array( 'description' => 'password: [clave oculta]' ) ) );
k_check( $no( $r, 'la clave de verdad se pierde' ), 'R: lo tapado no se guarda: ' . k_json( $r ) );

/* ================= Pendientes menores (2026-12-31) ================= */
// «Sin usar», página siguiente: lo que se empezó a usar después no se nombra.
$few = array( 'action' => 'list', 'unused' => true, 'limit' => 2 );
k_run( $M, $few );
$two = $ids( k_run( $M, $few + array( 'page' => 2 ) ) );
if ( count( $two ) ) {
	$late = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Tarde', 'post_content' => '<img src="' . wp_get_attachment_url( $two[0] ) . '" alt="">' ) );
	Digitalisimo_AI_Content_Uses::forget();
	$r = k_run( $M, $few + array( 'page' => 2 ) );
	k_check( ! in_array( $two[0], $ids( $r ), true ) && false !== strpos( (string) ( $r['nota'] ?? '' ), 'Dejé fuera uno' ), 'P: lo que se empezó a usar después de la primera página no se da por «sin usar»: ' . k_json( $r ) );
	wp_delete_post( $late, true );
}
k_check( count( $two ) > 0, 'P: hay una segunda página que comprobar' );
// Lo que queda sin texto, y deshacer algo que regresa código, por la tarjeta de verdad.
$vid  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Video', 'post_content' => '<p>Mira cómo afilamos.</p>' ) );
$card = Digitalisimo_AI_Content_Edit::card( array( 'action' => 'update', 'post_id' => $vid, 'set' => array( 'content' => '<!-- wp:video --><figure class="wp-block-video"><video controls src="https://playground.test/taller.mp4"></video></figure><!-- /wp:video -->' ) ) );
k_check( false !== strpos( (string) ( $card['text'] ?? '' ), 'sólo con el video o audio «taller.mp4»' ) && false === strpos( $card['text'], 'SIN contenido' ), 'P: una página que se queda con un video no está sin contenido: ' . k_json( $card ) );
$js = "<p>Hola</p>\n<script>window.contador=1;</script>";
wp_update_post( wp_slash( array( 'ID' => $vid, 'post_content' => $js ) ) );
$r  = k_run( $E, array( 'action' => 'update', 'post_id' => $vid, 'set' => array( 'content' => '<p>Hola a todos</p>' ) ) );
$u  = k_run( $E, array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' ), false );
k_check( ! empty( $u['needs_confirmation'] ) && false !== strpos( (string) $u['text'], 'vuelve el código' ) && false === strpos( get_post( $vid )->post_content, 'script' ), 'P: deshacer que regresa un programa pide el segundo paso y lo dice: ' . k_json( $u ) );
$u  = k_run( $E, array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' ) );
k_check( $ok( $u ) && $js === get_post( $vid )->post_content, 'P: y con él queda idéntico: ' . k_json( $u ) );
// Un correo entre «<» y «>» no es código, con las dos personas.
foreach ( array( $admin, $autor ) as $who ) {
	wp_set_current_user( $who );
	k_check( ! Digitalisimo_AI_Assistant_Tools::string_needs_review( 'Escribe a <ana@tienda.test>' ) && Digitalisimo_AI_Assistant_Tools::string_needs_review( 'Escribe a <ana@tienda.test onclick=x()>' ), 'P: un correo entre signos no es código; con un onclick, sí (' . $who . ')' );
}
wp_set_current_user( $admin );
