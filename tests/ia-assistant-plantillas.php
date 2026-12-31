<?php
/**
 * IA Tools · plantillas, condiciones y ventanas emergentes del constructor (`digitalisimo-ia/site-templates`; mandato del
 * dueño: el Asistente usa el 100 % de DIGITALÍSIMO Elements). Sin WordPress, con el constructor y el modelo simulados; con
 * los de verdad, el chat completo y la página pública, tests/playground/ia-site-templates.sh.
 *   T1  viaja a pedido (grupo `plantillas`), sustituye en el chat a las dos del constructor y sus errores son «no se hizo»;
 *   T2  esquema cerrado: declara las huellas y el modelo no las ve; una clave que no va se rechaza en el código;
 *   T3  condiciones: por nombre o número, comprobadas contra las del sitio y el tipo de plantilla; vacía es en ningún lado;
 *   T4  quién gana en cada lugar: la más concreta, la más nueva a igual número, la prioridad manual, y excluir manda;
 *   T5  la tarjeta: nada antes del sí, qué deja de verse y dónde, todo el sitio, cuál sigue tapando;
 *   T6  cabecera y pie: quedarse sin uno pide casilla (y segundo paso por el MCP); perder el logo no se hace;
 *   T7  código que empieza o deja de correr: casilla, también al deshacer;
 *   T8  la tarjeta va sellada con lo de las DEMÁS plantillas: si otra cambió, no se escribe; candado compartido;
 *   T9  si algo falla al escribir se regresa, el error nunca es 4xx y la copia no se pierde; deshacer deja idéntico o se niega;
 *   T10 la fecha de modificación no se mueve;
 *   T11 ventanas: disparadores y reglas por partes, lo que no vale se dice, y en llano;
 *   T12 crear corre como borrador; duplicar, guardar y traer nacen sin lugar; papelera, nunca para siempre;
 *   T13 manage-site-parts no borra para siempre ni guarda condiciones que no existen; publish-document, en el chat, manda aquí;
 *   T14 permisos: sin diseño, sin publicar, plantilla ajena.
 * Falla con el código de 5c80765a: la herramienta no existe. Uso: php tests/ia-assistant-plantillas.php
 */
$tool = 'content-tool';
require __DIR__ . '/ia-assistant-agent/cambios.php';
require __DIR__ . '/ia-assistant-agent/elementor-clasico.php';
require __DIR__ . '/ia-assistant-agent/elementor-widgets.php';
require __DIR__ . '/ia-assistant-agent/elementor-plantillas.php';
foreach ( array( 'classic-content', 'page-widgets', 'users', 'site-templates' ) as $part ) {
	if ( file_exists( $root . 'class-digitalisimo-ai-' . $part . '.php' ) ) require_once $root . 'class-digitalisimo-ai-' . $part . '.php';
}
function metadata_exists( $type, $id, $k ) { return isset( $GLOBALS['meta'][ (int) $id ][ $k ] ); }
function get_metadata( $type, $id, $k = '', $s = false ) { return get_post_meta( $id, $k, $s ); }
if ( ! function_exists( 'delete_post_meta' ) ) { function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ (int) $id ][ $k ] ); return true; } }
function get_post_type( $id ) { return get_post( $id )->post_type ?? false; }
function get_post_status( $id ) { return get_post( $id )->post_status ?? false; }
function wp_update_post( $data, $err = false ) {
	$data = wp_unslash( $data );
	$id   = (int) $data['ID'];
	if ( ! empty( $GLOBALS['fail_save'] ) ) { --$GLOBALS['fail_save']; return $err ? new WP_Error( 'db', 'La base no contestó.' ) : 0; }
	$post = $GLOBALS['posts'][ $id ];
	$row  = array_merge( get_object_vars( $post ), $data );
	if ( 'publish' === $row['post_status'] && '0000-00-00 00:00:00' === $row['post_date_gmt'] ) $row['post_date'] = $row['post_date_gmt'] = '2026-12-30 12:00:00';
	$row['post_modified'] = $row['post_modified_gmt'] = '2026-12-31 23:59:59';
	$row = apply_filters( 'wp_insert_post_data', $row, $data );
	if ( isset( $GLOBALS['tb_twist'] ) ) $row = call_user_func( $GLOBALS['tb_twist'], $row );
	foreach ( $row as $k => $v ) $post->$k = $v;
	return $id;
}
function wp_trash_post( $id ) { $GLOBALS['meta'][ $id ]['_wp_trash_meta_status'] = $GLOBALS['posts'][ $id ]->post_status; $GLOBALS['meta'][ $id ]['_wp_trash_meta_time'] = 1; $GLOBALS['posts'][ $id ]->post_status = 'trash'; $GLOBALS['posts'][ $id ]->post_name .= '__trashed'; return $GLOBALS['posts'][ $id ]; }
function wp_untrash_post( $id ) { unset( $GLOBALS['meta'][ $id ]['_wp_trash_meta_status'], $GLOBALS['meta'][ $id ]['_wp_trash_meta_time'] ); $GLOBALS['posts'][ $id ]->post_status = 'draft'; return $GLOBALS['posts'][ $id ]; }
$GLOBALS['terms'] = array( 5 => (object) array( 'term_id' => 5, 'name' => 'Noticias', 'taxonomy' => 'category' ), 6 => (object) array( 'term_id' => 6, 'name' => 'Repetida', 'taxonomy' => 'category' ), 7 => (object) array( 'term_id' => 7, 'name' => 'Repetida', 'taxonomy' => 'category' ) );
function get_terms( $a ) { return array_values( array_filter( $GLOBALS['terms'], function ( $t ) use ( $a ) { return $t->name === $a['name']; } ) ); }
function get_term( $id, $tax = '' ) { return $GLOBALS['terms'][ (int) $id ] ?? null; }
function get_users( $a ) { $o = array(); foreach ( $GLOBALS['users'] as $id => $u ) $o[] = (object) array( 'ID' => $id, 'display_name' => $u['name'], 'user_login' => $u['login'] ?? 'u' . $id ); return $o; }
function get_term_children( $id, $tax ) { return array(); }
function has_term( $t, $tax, $post ) { return in_array( (int) $t, $GLOBALS['in_term'][ $post->ID ] ?? array(), true ); }
function get_post_ancestors( $p ) { return $p->post_parent ? array( (int) $p->post_parent ) : array(); }

const TPL = 'digitalisimo-ia-site-templates';
$T  = 'Digitalisimo_AI_Site_Templates';
$P  = 'Digitalisimo_AI_Template_Places';
$TL = 'Digitalisimo_AI_Assistant_Tools';
check( class_exists( $T ), 'T1: la herramienta existe' );
$GLOBALS['users'][1]['caps'] = array_merge( $GLOBALS['users'][1]['caps'], array( 'publish_posts', 'unfiltered_html' ) );
Digitalisimo_AI_Page_Widgets::hooks(); Digitalisimo_AI_Page_Widgets::register();
Digitalisimo_AI_Assistant_Ability::register_category();
$T::hooks(); $T::register();

foreach ( array( 'heading' => array( 'title' => 'textarea' ), 'image' => array( 'image' => 'media' ), 'html' => array( 'html' => 'code' ) ) as $name => $fields ) digi_pw_widget( $name, ucfirst( $name ), array_map( function ( $type ) { return array( 'type' => $type, 'tab' => 'content' ); }, $fields ) );
$w   = function ( $type, array $set, $id = null ) { static $n = 0; return array( 'id' => $id ?? 'w' . ( ++$n ), 'elType' => 'widget', 'widgetType' => $type, 'settings' => $set, 'elements' => array() ); };
$box = function ( $id, array $kids ) { return array( 'id' => $id, 'elType' => 'container', 'settings' => array(), 'elements' => $kids, 'isInner' => false ); };
$make = function ( $kind, $title, array $kids, $status = 'draft', $list = null, $date = '2026-01-01 00:00:00' ) use ( $box ) {
	$id = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => $status, 'post_title' => $title, 'post_name' => 'p' . $title, 'post_date' => $date, 'post_date_gmt' => $date, 'post_modified' => $date, 'post_author' => 1, 'post_parent' => 0, 'post_content' => '' ) );
	$GLOBALS['posts'][ $id ]->post_modified_gmt = $date;
	$GLOBALS['meta'][ $id ] = array( '_elementor_edit_mode' => 'builder', '_elementor_template_type' => $kind, '_elementor_data' => json_encode( $kids ? array( $box( 'c' . $id, $kids ) ) : array() ) );
	if ( null !== $list ) $GLOBALS['meta'][ $id ]['_elementor_conditions'] = $list;
	\ElementorPro\Modules\ThemeBuilder\Module::instance()->conditions->cache->regenerate();
	return $id;
};
$logo  = $w( 'image', array( 'image' => array( 'url' => 'https://sitio.test/logo.png' ) ) );
$page  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Contacto', 'post_parent' => 0, 'post_author' => 2, 'post_name' => 'contacto', 'post_content' => '' ) );
$home  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inicio', 'post_parent' => 0, 'post_author' => 1, 'post_name' => 'inicio', 'post_content' => '' ) );
$GLOBALS['options'] += array( 'show_on_front' => 'page', 'page_on_front' => $home );
$main  = $make( 'header', 'Principal', array( $logo, $w( 'heading', array( 'title' => 'Hola' ) ) ), 'publish', array( 'include/general' ) );
$new   = $make( 'header', 'Campaña', array( $logo ), 'draft', array( 'include/singular/page/' . $page ), '2026-02-01 00:00:00' );
$bald  = $make( 'header', 'Sin logo', array( $w( 'heading', array( 'title' => 'x' ) ) ), 'draft', array( 'include/general' ), '2026-03-01 00:00:00' );
$foot  = $make( 'footer', 'Pie', array( $w( 'heading', array( 'title' => 'x' ) ) ), 'publish', array( 'include/general' ) );
$code  = $make( 'footer', 'Pie con código', array( $w( 'html', array( 'html' => '<script>x()</script>' ) ) ), 'draft', array( 'include/singular/page' ) );
$state = function () { return json_encode( array( array_map( 'get_object_vars', array_filter( $GLOBALS['posts'], function ( $p ) { return ! in_array( $p->post_type, array( 'digitalisimo_ai_chat' ), true ); } ) ), array_intersect_key( $GLOBALS['meta'], array_filter( $GLOBALS['posts'], function ( $p ) { return 'digitalisimo_ai_chat' !== $p->post_type; } ) ), $GLOBALS['options']['elementor_pro_theme_builder_conditions'] ) ); };
$mcp   = function ( array $in ) { return wp_get_ability( 'digitalisimo-ia/site-templates' )->execute( $in ); };
$code_of = function ( $r ) { return is_wp_error( $r ) ? str_replace( 'digitalisimo_ia_site_templates_', '', $r->get_error_code() ) : ''; };
$undo  = function ( $id = '' ) { return t_ask( TPL, array( 'action' => 'undo' ) + ( $id ? array( 'change_id' => $id ) : array() ), 'mejor deshazlo' ); };

/* ---------------- T1, T2 ---------------- */
$catalog = $TL::catalog();
check( 'plantillas' === $TL::group_of( 'digitalisimo-ia/site-templates' ) && ! isset( $TL::offered( $catalog )['digitalisimo-ia/site-templates'] ) && isset( $TL::offered( $catalog, array( 'plantillas' ) )['digitalisimo-ia/site-templates'] ), 'T1: a pedido, en su grupo' );
$fake = $catalog + array( 'elementor/manage-site-parts' => $catalog['digitalisimo-ia/site-templates'], 'elementor/list-site-parts' => $catalog['digitalisimo-ia/site-templates'] );
check( ! array_intersect( array( 'elementor/manage-site-parts', 'elementor/list-site-parts' ), array_keys( $TL::offered( $fake, true ) ) ), 'T1: en el chat, en lugar de las dos del constructor' );
unset( $fake['digitalisimo-ia/site-templates'] );
check( isset( $TL::offered( $fake, true )['elementor/manage-site-parts'] ), 'T1: sin ella, las del constructor siguen' );
foreach ( array( 'cambia la cabecera' => 1, 'hazme una ventana emergente' => 1, 'pon un popup' => 1, 'la página 404' => 1, 'una plantilla para mis entradas' => 1, 'plantillas del tema' => 0, 'cambia el precio' => 0 ) as $say => $want ) check( (bool) $want === in_array( 'plantillas', $TL::asked_groups( $say ), true ), "T1: «{$say}»" );
check( $TL::not_applied( new WP_Error( 'digitalisimo_ia_site_templates_conditions', 'x', array( 'status' => 400 ) ) ), 'T1: sus 4xx dicen que no se hizo nada' );
$schema = wp_get_ability( 'digitalisimo-ia/site-templates' )->get_input_schema();
check( false === $schema['additionalProperties'] && isset( $schema['properties']['seal'], $schema['properties']['plan_seal'], $schema['properties']['confirm_code'] ), 'T2: esquema cerrado que declara lo que agrega el servidor' );
$seen = Digitalisimo_AI_Confirm::for_chat( 'digitalisimo-ia/site-templates', $schema, 'x' )[0]['properties'];
check( ! array_intersect( array( 'seal', 'plan_seal', 'confirm_code' ), array_keys( $seen ) ), 'T2: el modelo no ve las huellas' );
foreach ( $T::KEYS as $action => $keys ) check( in_array( $action, $schema['properties']['action']['enum'], true ) && ! array_diff( $keys, array_keys( $schema['properties'] ) ), "T2: $action y sus claves están en el esquema" );
$GLOBALS['digi_sin_esquema'] = 1;
check( 'unknown_key' === $code_of( $mcp( array( 'action' => 'turn_on', 'template_id' => $new, 'fuerza' => true ) ) ) && 'unknown_key' === $code_of( $mcp( array( 'action' => 'turn_on', 'template_id' => $new, 'conditions' => array( 'include/general' ) ) ) ), 'T2: una clave inventada o de otra acción se rechaza en el código' );
unset( $GLOBALS['digi_sin_esquema'] );

/* ---------------- T3 ---------------- */
foreach ( array(
	array( array( 'include/general' ), array( 'include/general' ) ),
	array( array( 'include/singular/page/Contacto' ), array( "include/singular/page/$page" ) ),
	array( array( "/include/singular/page/$page/" ), array( "include/singular/page/$page" ) ),
	array( array( 'include/front_page' ), array( 'include/singular/front_page' ) ),
	array( array( 'include/category/Noticias' ), array( 'include/archive/category/5' ) ),
	array( array( 'include/general', 'exclude/singular/in_category/5' ), array( 'include/general', 'exclude/singular/in_category/5' ) ),
	array( array( 'include/singular/by_author/Eli Editora' ), array( 'include/singular/by_author/2' ) ),
	array( array(), array() ),
) as $case ) check( $case[1] === $P::check( $case[0], 'general' ), 'T3: ' . json_encode( $case[0] ) . ' → ' . json_encode( $P::check( $case[0], 'general' ), JSON_UNESCAPED_UNICODE ) );
foreach ( array( array( 'general', 'empieza con include' ), array( 'include/marte', 'no vale' ), array( 'include/singular/marte', 'no hay «marte»' ), array( 'include/general/post', 'no lleva nada' ), array( 'include/singular/page/Nada', 'No encontré' ), array( 'include/category/Repetida', 'Hay 2' ), array( 'include/singular/by_author', 'falta de cuál' ), array( 'include/singular/front_page/3', 'sobra' ), array( 'include/singular/post/' . $page, 'No encontré' ), array( 'exclude/singular/post', 'al menos un include' ) ) as $case ) {
	$got = $P::check( array( $case[0] ), 'general' );
	check( is_string( $got ) && false !== strpos( $got, $case[1] ), "T3: {$case[0]} se rechaza: " . t_json( $got ) );
}
check( is_string( $P::check( array( 'include/general' ), 'singular' ) ), 'T3: una plantilla de entradas no puede ir en todo el sitio' );
check( is_string( $P::check( 'include/general', 'general' ) ) && is_string( $P::check( array( 'x' => 'include/general' ), 'general' ) ), 'T3: va como lista' );
check( 'en todo el sitio, menos en la página «Contacto»' === $P::say( array( 'include/general', "exclude/singular/page/$page" ) ) && 'en ningún lado' === $P::say( array() ), 'T3: en llano: ' . $P::say( array( 'include/general', "exclude/singular/page/$page" ) ) );
foreach ( $P::catalog( 'general' ) as $row ) check( ! preg_match( '/^«|include|_/', $row['donde'] ), 'T3: en llano: ' . $row['condicion'] . ' → ' . $row['donde'] );
check( false !== strpos( $P::words( 'include/singular/page/9999' ), 'ya no existe' ), 'T3: lo que ya no existe se dice' );

/* ---------------- T4 ---------------- */
$post = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Nota', 'post_parent' => 0, 'post_author' => 2, 'post_name' => 'nota', 'post_content' => '' ) );
$GLOBALS['in_term'][ $post ] = array( 5 );
$row  = function ( array $list, $priority = 0 ) { return array( 'list' => $list, 'date' => '', 'priority' => $priority ); };
$win  = function ( array $rows, $spot ) use ( $P ) { return $P::winner( $rows, $spot ); };
$rows = array( 1 => $row( array( 'include/general' ) ), 2 => $row( array( 'include/singular/post' ) ), 3 => $row( array( "include/singular/page/$home" ) ), 4 => $row( array( 'include/singular/in_category/5' ) ), 5 => $row( array( 'include/singular/not_found404' ) ) );
foreach ( array( 'include/general' => 1, 'include/singular/post' => 2, "include/singular/post/$post" => 4, 'include/singular/front_page' => 3, "include/singular/page/$page" => 1, 'include/singular/not_found404' => 5, 'include/archive/category/5' => 1, 'include/singular/in_category/5' => 4 ) as $spot => $want ) check( $want === $win( $rows, $spot ), "T4: en $spot gana $want, no " . $win( $rows, $spot ) );
$tie = array( 7 => $row( array( 'include/general' ) ), 1 => $row( array( 'include/general' ) ) );
check( 7 === $win( $tie, 'include/general' ) && 1 === $win( array_reverse( $tie, true ), 'include/general' ), 'T4: a igual número, la primera del registro' );
check( 1 === $win( array( 7 => $row( array( 'include/general' ) ), 1 => $row( array( 'include/general' ), 90 ) ), 'include/general' ) && 7 === $win( array( 7 => $row( array( "include/singular/page/$page" ) ), 1 => $row( array( 'include/general' ), 90 ) ), "include/singular/page/$page" ), 'T4: la prioridad manual' );
check( 0 === $win( array( 1 => $row( array( 'exclude/singular', 'include/general' ) ) ), "include/singular/page/$page" ) && 1 === $win( array( 1 => $row( array( 'include/general', 'exclude/singular' ) ) ), 'include/archive/search' ), 'T4: excluir manda, venga antes o después' );
check( 0 === $win( array( 1 => $row( array( 'include/archive/post_archive' ) ) ), 'include/archive/category/5' ), 'T4: el blog no es el listado de una categoría' );

/* ---------------- T5 ---------------- */
$was  = $state();
$ev   = t_ask( TPL, array( 'action' => 'turn_on', 'template' => 'campaña' ) );
$card = t_card( $ev );
check( $card && $state() === $was, 'T5: nada antes del sí: ' . t_json( t_sent() ) );
check( empty( $card['ack'] ) && false !== strpos( $card['text'], 'En la página «Contacto» deja de verse la cabecera «Principal»' ) && ! preg_match( '/include|template|turn_on|\d/', $card['text'] ), 'T5: dice cuál deja de verse y dónde: ' . $card['text'] );
$step = t_yes( $ev );
check( 'ok' === $step['status'] && 'publish' === get_post_status( $new ), 'T5: el sí la enciende: ' . t_json( $step ) );
check( 'ok' === t_yes( $undo() )['status'] && $state() === $was, 'T5: deshacer deja todo idéntico' );
$ev = t_ask( TPL, array( 'action' => 'conditions', 'template_id' => $main, 'conditions' => array( 'include/general', 'exclude/singular/page/Contacto' ) ) );
check( false !== strpos( t_card( $ev )['text'], 'todo tu sitio' ) && ! empty( t_card( $ev )['ack'] ), 'T5: afecta a todo el sitio, y esa página se queda sin cabecera: ' . t_card( $ev )['text'] );
$old = $make( 'header', 'Vieja', array( $logo ), 'draft', array( 'include/general' ), '2025-01-01 00:00:00' );
$ev  = t_ask( TPL, array( 'action' => 'turn_on', 'template_id' => $old ) );
check( false !== strpos( t_card( $ev )['text'], 'seguirá viéndose la cabecera «Principal»' ), 'T5: si otra la tapa, se dice: ' . ( t_card( $ev )['text'] ?? '' ) );
$ev  = t_ask( TPL, array( 'action' => 'settings', 'template_id' => $old, 'settings' => array( 'digitalisimo_tb_priority' => 3 ) ) );
t_yes( $ev );
$GLOBALS['options'][ $P::PRIORITY ] = array( $old => 3 );
check( false !== strpos( t_card( t_ask( TPL, array( 'action' => 'turn_on', 'template_id' => $old ) ) )['text'], 'deja de verse la cabecera «Principal»' ), 'T5: con prioridad manual, gana' );
unset( $GLOBALS['options'][ $P::PRIORITY ] );
check( ! t_card( t_ask( TPL, array( 'action' => 'turn_off', 'template_id' => $new ) ) ) && ! empty( t_sent()['datos']['sin_cambios'] ), 'T5: lo que ya está así no es un cambio' );
wp_trash_post( $old );
\ElementorPro\Modules\ThemeBuilder\Module::instance()->conditions->cache->regenerate();

/* ---------------- T6, T7 ---------------- */
$ev = t_ask( TPL, array( 'action' => 'turn_on', 'template_id' => $bald ) );
check( ! t_card( $ev ) && false !== strpos( t_json( t_sent() ), 'perdería el logo' ), 'T6: una cabecera sin logo no quita la que lo lleva' );
$was = $state();
$ev  = t_ask( TPL, array( 'action' => 'turn_off', 'template_id' => $main ) );
check( ! empty( t_card( $ev )['ack'] ) && false !== strpos( t_card( $ev )['text'], 'ninguna cabecera' ), 'T6: quedarse sin cabecera pide casilla: ' . t_card( $ev )['text'] );
$ask = $mcp( array( 'action' => 'trash', 'template_id' => $foot ) );
check( ! empty( $ask['needs_confirmation'] ) && $state() === $was, 'T6: por el MCP, segundo paso y nada hecho' );
$did = $mcp( array( 'action' => 'trash', 'template_id' => $foot, 'confirm_code' => $ask['confirm_code'] ) );
check( ! empty( $did['ok'] ) && 'trash' === get_post_status( $foot ), 'T6: con su código se hace, y va a la papelera' );
$back = $mcp( array( 'action' => 'undo', 'change_id' => $did['change_id'] ) );
check( ! empty( $back['ok'] ) && $state() === $was, 'T6: deshacer la saca idéntica: ' . t_json( $back ) );
$ev = t_ask( TPL, array( 'action' => 'turn_on', 'template_id' => $code ) );
check( ! empty( t_card( $ev )['ack'] ) && false !== strpos( t_card( $ev )['text'], 'código' ), 'T7: el código que empieza a correr pide casilla' );
t_yes( $ev );
$ev = $undo();
check( ! empty( t_card( $ev )['ack'] ) && false !== strpos( t_card( $ev )['text'], 'código' ), 'T7: y el que deja de correr al deshacer, también' );
t_yes( $ev );
check( $state() === $was, 'T7: y queda idéntico' );

/* ---------------- T8, T9, T10 ---------------- */
$ev = t_ask( TPL, array( 'action' => 'turn_on', 'template_id' => $new ) );
$GLOBALS['meta'][ $main ]['_elementor_conditions'] = array( 'include/singular' );
\ElementorPro\Modules\ThemeBuilder\Module::instance()->conditions->cache->regenerate();
check( 'ok' !== t_yes( $ev )['status'] && 'draft' === get_post_status( $new ), 'T8: cambió OTRA plantilla después de la tarjeta: no se escribe' );
$GLOBALS['meta'][ $main ]['_elementor_conditions'] = array( 'include/general' );
\ElementorPro\Modules\ThemeBuilder\Module::instance()->conditions->cache->regenerate();
$key = Digitalisimo_AI_Assistant_Guard::lock( 'cc_' . $new, 60 );
check( 'busy' === $code_of( $mcp( array( 'action' => 'rename', 'template_id' => $new, 'title' => 'Otra' ) ) ), 'T8: el candado es el de page-widgets (cc_)' );
Digitalisimo_AI_Assistant_Guard::unlock( $key );
$was  = $state();
$regs = count( $T::entries() );
$GLOBALS['tb_twist'] = function ( $row ) { $row['post_title'] = 'Lo que otro complemento quiso'; return $row; };
$r = $mcp( array( 'action' => 'rename', 'template_id' => $new, 'title' => 'Otra' ) );
check( 'write' === $code_of( $r ) && 500 === $r->get_error_data()['status'] && count( $T::entries() ) === $regs + 1 && false !== strpos( $r->get_error_message(), 'sigue guardada' ), 'T9: si no se puede regresar, la copia no se borra y el error es 500: ' . t_json( is_wp_error( $r ) ? $r->get_error_message() : $r ) );
unset( $GLOBALS['tb_twist'] );
check( ! empty( $mcp( array( 'action' => 'undo' ) )['ok'] ) && $state() === $was, 'T9: y con ella se regresa después' );
$GLOBALS['fail_save'] = 1;
$r = $mcp( array( 'action' => 'turn_on', 'template_id' => $new ) );
check( is_wp_error( $r ) && 500 === $r->get_error_data()['status'] && $state() === $was && false !== strpos( $r->get_error_message(), 'La dejé como estaba' ), 'T9: si la base falla, queda como estaba y lo dice: ' . t_json( is_wp_error( $r ) ? $r->get_error_message() : $r ) );
$GLOBALS['fail_save'] = 0;
$did = $mcp( array( 'action' => 'rename', 'template_id' => $new, 'title' => 'Verano' ) );
check( 'Verano' === get_the_title( $new ) && '2026-02-01 00:00:00' === $GLOBALS['posts'][ $new ]->post_modified && '2026-02-01 00:00:00' === $GLOBALS['posts'][ $new ]->post_modified_gmt, 'T10: renombrar no mueve la fecha' );
$GLOBALS['posts'][ $new ]->post_title = 'De otra persona';
check( 'changed_since' === $code_of( $mcp( array( 'action' => 'undo', 'change_id' => $did['change_id'] ) ) ), 'T9: no deshace encima de lo de otra persona' );
$GLOBALS['posts'][ $new ]->post_title = 'Campaña';

/* ---------------- T11 ---------------- */
$R   = 'Digitalisimo_AI_Popup_Rules';
$one = $R::merge( array(), array( 'triggers' => array( 'page_load' => array( 'delay' => 3 ), 'scrolling_to' => array( 'selector' => '#oferta' ) ), 'rules' => array( 'times' => array( 'times' => 1, 'period' => 'day' ) ) ) );
check( array( 'triggers' => array( 'page_load' => 'yes', 'page_load_delay' => 3, 'scrolling_to' => 'yes', 'scrolling_to_selector' => '#oferta' ), 'timing' => array( 'times' => 'yes', 'times_times' => 1, 'times_period' => 'day' ) ) === $one, 'T11: como lo guarda el constructor: ' . t_json( $one ) );
$two = $R::merge( $one, array( 'triggers' => array( 'page_load' => false, 'exit_intent' => true ) ) );
check( array( 'scrolling_to' => 'yes', 'scrolling_to_selector' => '#oferta', 'exit_intent' => 'yes' ) === $two['triggers'] && $two['timing'] === $one['timing'], 'T11: por partes: lo que no se nombra queda' );
foreach ( array( array( 'triggers' => array( 'volar' => true ) ), array( 'triggers' => array( 'page_load' => array( 'delay' => -1 ) ) ), array( 'triggers' => array( 'page_load' => 'pronto' ) ), array( 'triggers' => array( 'scrolling_to' => true ) ), array( 'triggers' => array( 'exit_intent' => array( 'x' => 1 ) ) ), array( 'triggers' => array( 'page_load' ) ), array( 'rules' => array( 'devices' => array( 'devices' => array() ) ) ), array( 'rules' => array( 'url' => array( 'action' => 'regex', 'url' => '(' ) ) ), array( 'rules' => array( 'schedule' => true ) ), array( 'rules' => array( 'schedule' => array( 'end_date' => '2020-01-01 10:00' ) ) ), array( 'rules' => array( 'schedule' => array( 'start_date' => '2040-02-31 10:00' ) ) ), array( 'rules' => array( 'schedule' => array( 'start_date' => '2041-01-01 10:00', 'end_date' => '2040-01-01 10:00' ) ) ) ) as $bad ) check( is_string( $R::merge( array(), $bad ) ), 'T11: se rechaza ' . t_json( $bad ) );
check( '2040-01-01 00:00' === $R::merge( array(), array( 'rules' => array( 'schedule' => array( 'end_date' => '2040-01-01' ) ) ) )['timing']['schedule_end_date'], 'T11: una fecha sola vale' );
$say = $R::say( $one );
check( 'a los 3 segundos de abrir la página' === $say['triggers']['page_load'] && 'como máximo 1 vez al día a cada visitante' === $say['rules']['times'], 'T11: en llano: ' . t_json( $say ) );
foreach ( $R::catalog() as $part => $groups ) foreach ( $groups as $group => $info ) check( isset( $R::WHAT[ $group ] ), "T11: $group tiene su explicación" );

/* ---------------- T12 ---------------- */
$ev  = t_ask( TPL, array( 'action' => 'create', 'type' => 'popup', 'title' => 'Aviso', 'conditions' => array( 'include/general' ), 'triggers' => array( 'exit_intent' => true ) ), 'hazme una ventana emergente' );
$pop = t_sent()['datos']['post_id'] ?? 0;
check( ! t_card( $ev ) && $pop && 'draft' === get_post_status( $pop ) && array( 'include/general' ) === get_post_meta( $pop, '_elementor_conditions', true ), 'T12: crear corre sin tarjeta y nace apagada: ' . t_json( t_sent() ) );
check( ! t_card( t_ask( TPL, array( 'action' => 'turn_on', 'template_id' => $pop ) ) ) && false !== strpos( t_json( t_sent() ), 'vacía' ), 'T12: vacía no se enciende' );
$ev = t_ask( TPL, array( 'action' => 'settings', 'template_id' => $pop, 'settings' => array( 'width' => 400 ), 'rules' => array( 'times' => array( 'times' => 2 ) ) ) );
check( ! t_card( $ev ) && 'ok' === t_sent()['estado'] && 400 === $GLOBALS['meta'][ $pop ]['_elementor_page_settings']['width']['size'], 'T12: y mientras es suya y está apagada, se ajusta sin tarjeta: ' . t_json( t_sent() ) );
foreach ( array( array( 'post_status' => 'publish' ), array( 'anchura' => 1 ), array( 'width' => 'x' ) ) as $bad ) check( 'settings' === $code_of( $mcp( array( 'action' => 'settings', 'template_id' => $pop, 'settings' => $bad ) ) ), 'T12: el ajuste ' . t_json( $bad ) . ' se rechaza' );
$ask = $mcp( array( 'action' => 'settings', 'template_id' => $pop, 'settings' => array( 'custom_css' => '@import url(https://x.test/a.css);' ) ) );
check( ! empty( $ask['needs_confirmation'] ), 'T12: un ajuste con código pide el segundo paso' );
check( 'type' === $code_of( $mcp( array( 'action' => 'create', 'type' => 'product', 'title' => 'x' ) ) ), 'T12: un tipo que el sitio no tiene se dice' );
$GLOBALS['meta'][ $page ] = array( '_elementor_edit_mode' => 'builder', '_elementor_data' => json_encode( array( $box( 'p1', array( $w( 'heading', array( 'title' => 'Uno' ), 'h1' ) ) ), $box( 'p2', array( $w( 'heading', array( 'title' => 'Dos' ), 'h2' ) ) ) ) ) );
$was   = $GLOBALS['meta'][ $page ]['_elementor_data'];
$saved = $mcp( array( 'action' => 'save_section', 'post_id' => $page, 'element_id' => 'p1', 'title' => 'Bloque' ) );
$tree  = json_decode( $GLOBALS['meta'][ $saved['post_id'] ]['_elementor_data'], true );
check( 1 === count( $tree ) && 'p1' !== $tree[0]['id'] && 'h1' !== $tree[0]['elements'][0]['id'] && 'Uno' === $tree[0]['elements'][0]['settings']['title'] && $was === $GLOBALS['meta'][ $page ]['_elementor_data'], 'T12: guarda sólo esa sección, con ids propios, y la página no cambia' );
check( 'not_section' === $code_of( $mcp( array( 'action' => 'save_section', 'post_id' => $page, 'element_id' => 'h1', 'title' => 'x' ) ) ), 'T12: un widget suelto no es una sección' );
$did  = $mcp( array( 'action' => 'insert', 'template' => 'Bloque', 'post_id' => $page, 'place' => array( 'after' => 'p1' ) ) );
$tree = json_decode( $GLOBALS['meta'][ $page ]['_elementor_data'], true );
check( 3 === count( $tree ) && 'p1' === $tree[0]['id'] && 'p2' === $tree[2]['id'] && $did['element_ids'] === array( $tree[1]['id'] ), 'T12: insertar pone la copia en su lugar: ' . t_json( is_wp_error( $did ) ? $did->get_error_message() : $did ) );
check( ! empty( $mcp( array( 'action' => 'undo', 'change_id' => $did['change_id'] ) )['ok'] ) && json_decode( $was, true ) == json_decode( $GLOBALS['meta'][ $page ]['_elementor_data'], true ), 'T12: deshacer quita justo la copia' );
$GLOBALS['tb_save'] = function ( $tree ) { return array(); };
$n = count( $GLOBALS['posts'] );
$r = $mcp( array( 'action' => 'save_section', 'post_id' => $page, 'element_id' => 'p1', 'title' => 'Otro' ) );
check( 'write' === $code_of( $r ) && 500 === $r->get_error_data()['status'] && count( $GLOBALS['posts'] ) === $n, 'T12: si el constructor tira algo, no queda una plantilla a medias' );
unset( $GLOBALS['tb_save'] );

/* ---------------- T13 ---------------- */
$ran  = 0;
$args = array( 'permission_callback' => function () { return true; }, 'execute_callback' => function () use ( &$ran ) { ++$ran; return array( 'ok' => true ); } );
$part = $T::builder_args( $args, 'elementor/manage-site-parts' );
foreach ( array( array( 'action' => 'delete', 'post_id' => $main ), array( 'action' => 'update', 'post_id' => $main, 'conditions' => array() ), array( 'action' => 'update', 'post_id' => $main, 'conditions' => array( 'include/marte' ) ) ) as $op ) check( is_wp_error( call_user_func( $part['execute_callback'], array( 'operations' => array( array( 'action' => 'create', 'type' => 'header' ), $op ) ) ) ) && 0 === $ran, 'T13: por el MCP no se hace ' . t_json( $op ) );
call_user_func( $part['execute_callback'], array( 'operations' => array( array( 'action' => 'update', 'post_id' => $main, 'conditions' => array( 'include/general' ) ) ) ) );
check( 1 === $ran, 'T13: lo que vale sigue igual' );
check( $args === $T::builder_args( $args, 'elementor/list-posts' ), 'T13: las demás no se tocan' );
wp_register_ability( 'elementor/publish-document', array( 'label' => 'Publicar', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'post_id' => array( 'type' => 'integer' ) ) ), 'meta' => array( 'annotations' => array( 'readonly' => false, 'destructive' => true ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) ) ) + $T::builder_args( $args, 'elementor/publish-document' ) );
check( ! t_card( t_ask( 'digitalisimo-publish-document', array( 'post_id' => $new ) ) ) && false !== strpos( t_json( t_sent() ), 'turn_on' ), 'T13: en el chat, encender una plantilla va por aquí' );
check( (bool) t_card( t_ask( 'digitalisimo-publish-document', array( 'post_id' => $main ) ) ), 'T13: publicar los cambios de una encendida sigue' );

/* ---------------- T14 ---------------- */
$GLOBALS['pw_content_only'] = 1;
check( is_wp_error( $T::permission( array( 'action' => 'rename', 'template_id' => $main, 'title' => 'x' ) ) ) && true === $T::permission( array( 'action' => 'list' ) ), 'T14: sin permiso de diseño sólo lee' );
unset( $GLOBALS['pw_content_only'] );
$GLOBALS['user'] = 2;
check( is_wp_error( $T::permission( array( 'action' => 'turn_on', 'template_id' => $new ) ) ), 'T14: quien no puede publicar no enciende' );
$GLOBALS['user'] = 1;
$off = $mcp( array( 'action' => 'turn_off', 'template_id' => $main ) );
$off = $mcp( array( 'action' => 'turn_off', 'template_id' => $main, 'confirm_code' => $off['confirm_code'] ) );
$GLOBALS['user'] = 2;
check( 'forbidden' === $code_of( $T::undo_plan( array( 'action' => 'undo', 'change_id' => $off['change_id'] ) ) ), 'T14: ni la enciende deshaciendo el apagado de otra persona' );
$GLOBALS['user'] = 1;
$on = $mcp( array( 'action' => 'undo', 'change_id' => $off['change_id'] ) );
check( ! empty( $on['ok'] ) && 'publish' === get_post_status( $main ), 'T14: quien puede, sí' );
$GLOBALS['user'] = 3;
check( is_wp_error( $T::permission( array( 'action' => 'list' ) ) ), 'T14: una suscriptora, nada' );
$GLOBALS['user'] = 1;

echo "OK: $checks comprobaciones\n";
