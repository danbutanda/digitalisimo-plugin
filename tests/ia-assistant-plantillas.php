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
 * De la revisión adversarial (fallan con 3593e124):
 *   T15 (B1, I1) quien no tiene HTML libre: el saneado se simula antes; nada de lo ajeno se daña, deshacer es idéntico o se niega,
 *       y «sí quedó» sólo si quedó lo pedido;
 *   T16 (B2) la copia se compara con el original;                T17 (B3) código al encender aunque no tenga dónde verse;
 *   T18 (B4) la tienda, el blog y la portada son listados;       T19 (B5) una ventana se tiene que poder cerrar;
 *   T20 (B6, I6) cambios sin publicar, también de los ajustes y de otra persona;
 *   T21 (B7, I3) dónde se usa, por cada vía, y dónde sigue saliendo apagada;
 *   T22 (B8) sin la pieza del contenido, también al poner condiciones; T23 (B9, I5) las puertas de atrás del constructor;
 *   T24 (I2, I7) lo que trae un archivo: todos sus servidores, y sin HTML libre; T25 (I4) vacío no es contenido ni logo;
 *   T26 los menores.
 * De los pendientes menores (2026-12-31): T27 ventanas que sí se pueden cerrar o que no tapan; T28 selectores válidos;
 *   T29 lo que la tarjeta callaba; T30 insertar sin HTML libre donde hay enlaces con «&». De su revisión: T31 una barra sin
 *   cierre es sólo lo conocido y bajo; T32 nada deja sin cierre una ventana encendida; T33 qué la hace más insistente.
 * De la segunda tanda de menores (2027-01-01, fallan con 554b343e): T39 quitar un ajuste con null por el MCP; T40 esa pregunta
 *   cuenta sólo lo que cambia; T41 con su alto o angosta y CSS propio, casilla; T42 la duda nombra la pantalla.
 * De su revisión (fallan con a897257a): T43 una encendida que ya estaba en la duda y ocupa más en alguna pantalla, pregunta otra
 *   vez; T44 si el celular del sitio termina antes, lo de en medio también se mide; T45 lo que sólo pinta no es una duda; T46
 *   deshacer para volver a como ya estaba encendida no pide casilla.
 * De la segunda vuelta (fallan con ebf46820): T47 cambiar lo que no se sabe medir (un HTML, el CSS) de una que ya estaba en la duda
 *   pregunta; un color, un enlace, unas palabras o un margen chico, no; T48 cada tamaño se mide desde donde empieza en el sitio,
 *   también si empieza más tarde; T49 los rellenos de los lados también ocupan.
 * Falla con el código de 5c80765a: la herramienta no existe. Uso: php tests/ia-assistant-plantillas.php
 */
$tool = 'content-tool';
require __DIR__ . '/ia-assistant-agent/cambios.php';
require __DIR__ . '/ia-assistant-agent/elementor-clasico.php';
require __DIR__ . '/ia-assistant-agent/elementor-widgets.php';
require __DIR__ . '/ia-assistant-agent/elementor-plantillas.php';
foreach ( array( 'classic-content', 'page-widgets', 'users', 'pending-guard', 'site-templates' ) as $part ) {
	if ( file_exists( $root . 'class-digitalisimo-ai-' . $part . '.php' ) ) require_once $root . 'class-digitalisimo-ai-' . $part . '.php';
}
// Elements contesta la lectura de los ajustes aunque no existan, y con eso WordPress dice que sí están.
function metadata_exists( $type, $id, $k ) { return '_elementor_page_settings' === $k || isset( $GLOBALS['meta'][ (int) $id ][ $k ] ); }
function get_metadata( $type, $id, $k = '', $s = false ) { return get_post_meta( $id, $k, $s ); }
if ( ! function_exists( 'update_metadata' ) ) { function update_metadata( $type, $id, $k, $v ) { return update_post_meta( $id, $k, $v ); } }
if ( ! function_exists( 'delete_post_meta' ) ) { function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ (int) $id ][ $k ] ); return true; } }
function get_post_type( $id ) { return get_post( $id )->post_type ?? false; }
function get_post_status( $id ) { return get_post( $id )->post_status ?? false; }
function wp_update_post( $data, $err = false ) {
	$data = wp_unslash( $data );
	$id   = (int) $data['ID'];
	if ( ! empty( $GLOBALS['fail_save'] ) ) { --$GLOBALS['fail_save']; return $err ? new WP_Error( 'db', 'La base no contestó.' ) : 0; }
	$post = $GLOBALS['posts'][ $id ];
	$row  = array_merge( get_object_vars( $post ), $data );
	// Como WordPress: cualquier cambio vuelve a limpiar el texto entero con los permisos de quien guarda.
	if ( ! current_user_can( 'unfiltered_html' ) ) foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $c ) if ( isset( $row[ $c ] ) ) $row[ $c ] = wp_kses_post( $row[ $c ] );
	if ( 'publish' === $row['post_status'] && '0000-00-00 00:00:00' === $row['post_date_gmt'] ) $row['post_date'] = $row['post_date_gmt'] = '2026-12-30 12:00:00';
	$row['post_modified'] = $row['post_modified_gmt'] = '2099-12-31 23:59:58'; // Después de cualquier reloj: con una fecha cercana la prueba caducaba.
	$row = wp_unslash( apply_filters( 'wp_insert_post_data', wp_slash( $row ), $data ) );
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
check( '2040-01-01 23:59' === $R::merge( array(), array( 'rules' => array( 'schedule' => array( 'end_date' => '2040-01-01' ) ) ) )['timing']['schedule_end_date'], 'T11: una fecha sola vale, y como fin es hasta que termina el día' );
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

/* ================ De la revisión ================ */
$caps    = $GLOBALS['users'][1]['caps'];
$no_html = function ( $on = true ) use ( $caps ) { $GLOBALS['users'][1]['caps'] = $on ? array_values( array_diff( $caps, array( 'unfiltered_html' ) ) ) : $caps; };
$msg     = function ( $r ) { return is_wp_error( $r ) ? $r->get_error_message() : t_json( $r ); };
$go      = function ( array $in ) use ( $mcp ) { $r = $mcp( $in ); return is_array( $r ) && ! empty( $r['needs_confirmation'] ) ? $mcp( $in + array( 'confirm_code' => $r['confirm_code'] ) ) : $r; };
$row_of  = function ( $id ) { return json_encode( array( get_object_vars( $GLOBALS['posts'][ $id ] ), $GLOBALS['meta'][ $id ] ) ); };
$card_of = function ( array $in ) use ( $T ) { $p = 'undo' === $in['action'] ? $T::undo_plan( $in ) : $T::plan( $in ); return is_wp_error( $p ) ? array( 'text' => 'NO: ' . $p->get_error_message(), 'ack' => '' ) : array( 'text' => $p['text'] ?? t_json( $p ), 'ack' => (string) ( $p['ack'] ?? '' ) ); };
$has     = function ( $text, $what ) { return false !== strpos( (string) $text, $what ); };
$text    = $w( 'heading', array( 'title' => 'Hola' ) );

/* ---------------- T15 (B1, I1) ---------------- */
$raw = '<iframe src="https://mapa.test"></iframe><script>medir()</script>TEXTO';
$css = $make( 'footer', 'Con CSS', array( $text ), 'draft', array( 'include/singular/page' ) );
$GLOBALS['posts'][ $css ]->post_content = $GLOBALS['posts'][ $css ]->post_excerpt = $raw;
$GLOBALS['meta'][ $css ]['_elementor_page_settings'] = array( 'custom_css' => '.menu > li{color:red}' );
$no_html();
$was = $row_of( $css );
foreach ( array( array( 'rename', 'title' => 'Otro nombre' ), array( 'conditions', 'conditions' => array( 'include/singular/post' ) ), array( 'turn_on' ), array( 'turn_off' ), array( 'trash' ), array( 'restore' ) ) as $in ) {
	if ( 'turn_off' === $in[0] ) $go( array( 'action' => 'turn_on', 'template_id' => $css ) );
	if ( 'restore' === $in[0] ) { $GLOBALS['posts'][ $css ]->post_status = 'trash'; }
	$then = $row_of( $css );
	$did  = $go( array( 'action' => $in[0], 'template_id' => $css ) + array_slice( $in, 1 ) );
	check( ! empty( $did['ok'] ) && $raw === $GLOBALS['posts'][ $css ]->post_content && $raw === $GLOBALS['posts'][ $css ]->post_excerpt && '.menu > li{color:red}' === $GLOBALS['meta'][ $css ]['_elementor_page_settings']['custom_css'], "T15: {$in[0]} sin HTML libre no toca lo que no se pidió: " . $msg( $did ) );
	$back = $go( array( 'action' => 'undo', 'change_id' => $did['change_id'] ?? '' ) );
	check( ! empty( $back['ok'] ) && $then === $row_of( $css ), "T15: y deshacer {$in[0]} deja todo idéntico: " . $msg( $back ) );
}
if ( 'draft' !== get_post_status( $css ) ) { $GLOBALS['posts'][ $css ]->post_status = 'draft'; }
$was = $row_of( $css );
$r   = $mcp( array( 'action' => 'settings', 'template_id' => $css, 'settings' => array( 'digitalisimo_tb_priority' => 5 ) ) );
check( 'sanitized' === $code_of( $r ) && 409 === $r->get_error_data()['status'] && $has( $msg( $r ), 'CSS propio' ) && $was === $row_of( $css ), 'T15: si guardar dañaría el CSS que ya estaba, se niega antes de escribir: ' . $msg( $r ) );
$ev = t_ask( TPL, array( 'action' => 'settings', 'template_id' => $css, 'settings' => array( 'width' => 300 ) ) );
check( ! t_card( $ev ) && $was === $row_of( $css ), 'T15: y en el chat ni siquiera hay tarjeta' );
unset( $GLOBALS['meta'][ $css ]['_elementor_page_settings'] );
$r = $mcp( array( 'action' => 'settings', 'template_id' => $css, 'settings' => array( 'custom_css' => 'a > b{}' ) ) );
check( 'sanitized' === $code_of( $r ) && $has( $msg( $r ), 'lo que va en esos ajustes' ), 'T15: lo que pide y no puede guardar se dice como suyo: ' . $msg( $r ) );
check( ! empty( $go( array( 'action' => 'settings', 'template_id' => $css, 'settings' => array( 'width' => 300 ) ) )['ok'] ), 'T15: un ajuste sin HTML sí lo guarda' );
$no_html( false );
$GLOBALS['meta'][ $css ]['_elementor_page_settings'] = array( 'custom_css' => 'a > b{}' );
$did = $go( array( 'action' => 'settings', 'template_id' => $css, 'settings' => array( 'custom_css' => 'p{}' ) ) );
check( ! empty( $did['ok'] ), 'T15: con HTML libre, sí: ' . $msg( $did ) );
$no_html();
check( 'sanitized' === $code_of( $mcp( array( 'action' => 'undo', 'change_id' => $did['change_id'] ) ) ), 'T15: deshacer lo que no podría guardar igual se niega' );
$no_html( false );
check( ! empty( $go( array( 'action' => 'undo', 'change_id' => $did['change_id'] ) )['ok'] ) && 'a > b{}' === $GLOBALS['meta'][ $css ]['_elementor_page_settings']['custom_css'], 'T15: quien puede, lo deja idéntico' );
$bare = $make( 'footer', 'Sin ajustes', array( $text ) );
$was  = $row_of( $bare );
$did  = $go( array( 'action' => 'settings', 'template_id' => $bare, 'settings' => array( 'width' => 300 ) ) );
check( ! empty( $did['ok'] ) && ! empty( $go( array( 'action' => 'undo', 'change_id' => $did['change_id'] ) )['ok'] ) && $was === $row_of( $bare ), 'T15: unos ajustes que no existían vuelven a no existir: ' . t_json( $GLOBALS['meta'][ $bare ] ) );
// Un saneador que cambia lo que se escribe después de la tarjeta: se regresa tal cual y el chat no dice «listo».
$bad = function ( $v ) { return is_array( $v ) ? array_merge( $v, array( 'custom_css' => 'estropeado' ) ) : $v; };
$GLOBALS['meta'][ $css ]['_elementor_page_settings'] = array( 'custom_css' => 'a > b{}' );
$was = $row_of( $css );
$in  = array( 'action' => 'settings', 'template_id' => $css, 'settings' => array( 'width' => 500 ) );
add_filter( 'sanitize_post_meta__elementor_page_settings', $bad );
$step = t_yes( t_ask( TPL, $in ) );
check( 'ok' !== $step['status'] && $was === $row_of( $css ), 'T15: si el sitio guarda otra cosa, se regresa sin volver a limpiarla y no se dice que quedó: ' . t_json( $step ) );
remove_filter( 'sanitize_post_meta__elementor_page_settings', $bad );
$make_row = function ( array $more ) use ( $in, $css ) { return $more + array( 'pending' => 1, 'print' => md5( (string) wp_json_encode( ( function ( $i ) { ksort( $i ); return $i; } )( $in ) ) ), 'user' => 1, 'time' => time(), 'action' => 'settings', 'post' => $css, 'before' => array( 'settings' => array( 'custom_css' => 'a > b{}' ), 'popup' => null ) ); };
$want     = function ( array $write ) use ( $T ) { $m = new ReflectionMethod( $T, 'want' ); if ( PHP_VERSION_ID < 80100 ) $m->setAccessible( true ); return $m->invoke( null, $write ); };
if ( method_exists( $T, 'want' ) ) {
	$add = new ReflectionMethod( $T, 'add' ); if ( PHP_VERSION_ID < 80100 ) $add->setAccessible( true );
	$add->invoke( null, $make_row( array( 'want' => $want( array( 'settings' => array( 'custom_css' => 'a > b{}', 'width' => 500 ) ) ) ) ) );
	$GLOBALS['meta'][ $css ]['_elementor_page_settings'] = array( 'custom_css' => 'a &gt; b{}', 'width' => 500 );
	check( null === $T::verify( null, 'digitalisimo-ia/site-templates', $in ), 'T15: distinto de antes no es «quedó»' );
	$GLOBALS['meta'][ $css ]['_elementor_page_settings'] = array( 'custom_css' => 'a > b{}', 'width' => 500 );
	check( 'yes' === $T::verify( null, 'digitalisimo-ia/site-templates', $in ), 'T15: lo pedido, sí' );
	$GLOBALS['meta'][ $css ]['_elementor_page_settings'] = array( 'custom_css' => 'a > b{}' );
	check( 'no' === $T::verify( null, 'digitalisimo-ia/site-templates', $in ), 'T15: como antes, no' );
} else check( false, 'T15: verify() compara con lo pedido' );

/* ---------------- T16 (B2) ---------------- */
$map  = $make( 'footer', 'Con mapa', array( $w( 'html', array( 'html' => '<iframe src="https://mapa.test"></iframe><p>Mapa</p>' ) ) ) );
$no_html();
$n = count( $GLOBALS['posts'] );
$r = $mcp( array( 'action' => 'duplicate', 'template_id' => $map ) );
check( is_wp_error( $r ) && 409 === $r->get_error_data()['status'] && $n === count( $GLOBALS['posts'] ), 'T16: sin HTML libre, una copia que perdería el mapa no se hace: ' . $msg( $r ) );
check( 'sanitized' === $code_of( $mcp( array( 'action' => 'duplicate', 'template_id' => $css ) ) ), 'T16: ni una que perdería su CSS' );
$no_html( false );
$did = $mcp( array( 'action' => 'duplicate', 'template_id' => $map ) );
check( ! empty( $did['ok'] ) && $GLOBALS['meta'][ $map ]['_elementor_data'] === $GLOBALS['meta'][ $did['post_id'] ]['_elementor_data'], 'T16: con HTML libre, idéntica: ' . $msg( $did ) );
$GLOBALS['tb_copy'] = function ( $k, $v ) { return '_elementor_data' === $k ? str_replace( 'Mapa', '', $v ) : $v; };
$n = count( $GLOBALS['posts'] );
$r = $mcp( array( 'action' => 'duplicate', 'template_id' => $map ) );
check( 'write' === $code_of( $r ) && 500 === $r->get_error_data()['status'] && $n === count( $GLOBALS['posts'] ), 'T16: si la copia sale distinta, no se queda: ' . $msg( $r ) );
unset( $GLOBALS['tb_copy'] );

/* ---------------- T17 (B3) ---------------- */
$bang = $w( 'html', array( 'html' => '<script>x()</script>' ) );
foreach ( array( 'popup', 'container' ) as $kind ) {
	$one = $make( $kind, 'Código ' . $kind, array( $bang ), 'draft', 'popup' === $kind ? array() : null );
	$ask = $mcp( array( 'action' => 'turn_on', 'template_id' => $one ) );
	check( ! empty( $ask['needs_confirmation'] ) && $has( $ask['text'] ?? '', 'código' ) && 'draft' === get_post_status( $one ), "T17: encender código sin condiciones ($kind) lleva casilla y segundo paso: " . $msg( $ask ) );
	$did = $go( array( 'action' => 'turn_on', 'template_id' => $one ) );
	foreach ( array( array( 'action' => 'undo', 'change_id' => $did['change_id'] ?? '' ), array( 'action' => 'turn_off', 'template_id' => $one ), array( 'action' => 'trash', 'template_id' => $one ) ) as $in ) check( '' !== $card_of( $in )['ack'] && $has( $card_of( $in )['text'], 'código' ), "T17: también {$in['action']} ($kind): " . $card_of( $in )['text'] );
}
check( '' === $card_of( array( 'action' => 'turn_on', 'template_id' => $make( 'container', 'Sin código', array( $text ) ) ) )['ack'], 'T17: sin código no se pide' );

/* ---------------- T18 (B4) ---------------- */
if ( ! function_exists( 'wc_get_page_id' ) ) { function wc_get_page_id( $n ) { return 'shop' === $n ? (int) ( $GLOBALS['shop'] ?? -1 ) : -1; } }
$shop = $GLOBALS['shop'] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Tienda', 'post_parent' => 0, 'post_author' => 1, 'post_name' => 'tienda', 'post_content' => '' ) );
$blog = $GLOBALS['options']['page_for_posts'] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Noticias del sitio', 'post_parent' => 0, 'post_author' => 1, 'post_name' => 'noticias', 'post_content' => '' ) );
check( array( 'include/woocommerce/shop_page' ) === $P::check( array( 'include/singular/page/Tienda' ), 'general' ) && array( 'include/general', 'exclude/woocommerce/shop_page' ) === $P::check( array( 'include/general', "exclude/singular/page/$shop" ), 'general' ), 'T18: la página de la tienda es su condición de verdad: ' . t_json( $P::check( array( 'include/singular/page/Tienda' ), 'general' ) ) );
check( array( 'include/archive/post_archive' ) === $P::check( array( 'include/singular/page/Noticias del sitio' ), 'general' ), 'T18: y la del blog' );
foreach ( array( 'Tienda' => 'product-archive', 'Noticias del sitio' => 'archive' ) as $name => $kind ) check( is_string( $P::check( array( "include/singular/page/$name" ), 'singular' ) ) && $has( $P::check( array( "include/singular/page/$name" ), 'singular' ), $kind ), "T18: una plantilla de páginas no puede ir en «{$name}», y dice cuál sí" );
check( $has( $P::words( "include/singular/page/$shop" ), 'no se cumple' ), 'T18: una puesta así desde el editor no se da por buena: ' . $P::words( "include/singular/page/$shop" ) );
$rows = array( 1 => $row( array( 'include/general' ) ), 2 => $row( array( 'include/singular/page' ) ), 3 => $row( array( 'include/woocommerce/product_archive' ) ) );
check( 3 === $win( $rows, 'include/woocommerce/shop_page' ) && 3 === $win( $rows, "include/singular/page/$shop" ) && 1 === $win( $rows, "include/singular/page/$blog" ) && 3 === $win( $rows, 'include/product_archive/product_search' ), 'T18: product_archive cubre la tienda, y «todas las páginas» ni la tienda ni el blog' );
check( $has( $card_of( array( 'action' => 'conditions', 'template_id' => $new, 'conditions' => array( 'include/singular/page' ) ) )['text'], '«Noticias del sitio» y «Tienda» no cuentan' ), 'T18: y la tarjeta lo dice: ' . $card_of( array( 'action' => 'conditions', 'template_id' => $new, 'conditions' => array( 'include/singular/page' ) ) )['text'] );
$GLOBALS['options']['show_on_front'] = 'posts';
check( array( 'include/archive/post_archive' ) === $P::check( array( 'include/front_page' ), 'general' ) && is_string( $P::check( array( 'include/front_page' ), 'singular' ) ), 'T18: con las últimas entradas de portada, «inicio» es el blog' );
check( 'la portada, con tus últimas entradas' === $P::words( 'include/archive/post_archive' ), 'T18: y se dice como lo que ve la persona' );
$GLOBALS['options']['show_on_front'] = 'page';
check( array( 'include/singular/front_page' ) === $P::check( array( 'include/front_page' ), 'general' ), 'T18: con una página de portada, sigue igual' );
$GLOBALS['shop'] = -1;

/* ---------------- T19 (B5) ---------------- */
$win1 = $make( 'popup', 'Encierro', array( $text ), 'draft', array( 'include/general' ) );
$shut = array( 'close_button' => '', 'prevent_close_on_background_click' => 'yes' );
$GLOBALS['meta'][ $win1 ]['_elementor_page_settings'] = $shut;
check( 'no_way_out' === $code_of( $r = $mcp( array( 'action' => 'turn_on', 'template_id' => $win1 ) ) ) && $has( $msg( $r ), 'cómo cerrarla' ), 'T19: sin forma de cerrarla no se enciende: ' . $msg( $r ) );
$GLOBALS['meta'][ $win1 ]['_elementor_page_settings'] = array();
$GLOBALS['posts'][ $win1 ]->post_status = 'publish';
check( 'no_way_out' === $code_of( $mcp( array( 'action' => 'settings', 'template_id' => $win1, 'settings' => $shut ) ) ), 'T19: ni se le quita estando encendida' );
check( 'no_way_out' !== $code_of( $mcp( array( 'action' => 'settings', 'template_id' => $win1, 'settings' => array( 'close_button' => '' ) ) ) ), 'T19: si se cierra al pulsar afuera, sí' );
foreach ( array( array( $shut, true ), array( $shut + array( 'close_automatically' => 5 ), false ), array( $shut + array( 'close_automatically' => 9000 ), true ), array( array( 'close_button' => 'yes', 'close_button_delay' => 600 ) + $shut, true ), array( array( 'close_button' => 'yes', 'close_button_delay' => 5 ) + $shut, false ), array( array( 'close_button' => '', 'overlay' => '' ), true ), array( array( 'close_button' => '', 'height_type' => 'fit_to_screen' ), true ), array( array(), false ) ) as $case ) check( $case[1] === ( '' === Digitalisimo_AI_Popup_Rules::way_out( $case[0], array() ) ), 'T19: ' . t_json( $case[0] ) );
check( '' !== Digitalisimo_AI_Popup_Rules::way_out( $shut, array( $w( 'button', array( '__dynamic__' => array( 'link' => '[elementor-tag id="a" name="popup" settings="' . rawurlencode( '{"action":"close"}' ) . '"]' ) ) ) ) ), 'T19: un botón que la cierra vale' );
foreach ( array( array( array( 'popup_action' => 'close', 'submit_actions' => array( 'popup' ) ), true ), array( array( 'popup_action' => 'close', 'submit_actions' => array( 'email' ) ), false ) ) as $case ) check( $case[1] === ( '' !== Digitalisimo_AI_Popup_Rules::way_out( $shut, array( $box( 'k', array( $w( 'form', $case[0] ) ) ) ) ) ), 'T19: un formulario, sólo si de verdad la cierra' );
$GLOBALS['meta'][ $win1 ]['_elementor_page_settings'] = $shut;
check( $has( $card_of( array( 'action' => 'turn_off', 'template_id' => $win1 ) )['text'], 'Voy a apagar' ), 'T19: apagar una así siempre se puede' );

$GLOBALS['posts'][ $win1 ]->post_status = 'publish';
$GLOBALS['meta'][ $win1 ]['_elementor_popup_display_settings'] = array( 'triggers' => array( 'click' => 'yes', 'click_times' => 1 ), 'timing' => array( 'times' => 'yes', 'times_times' => 1 ) );
foreach ( array( array( 'triggers' => array( 'page_load' => true ) ), array( 'rules' => array( 'times' => false ) ) ) as $more ) check( 'no_way_out' === $code_of( $mcp( array( 'action' => 'settings', 'template_id' => $win1 ) + $more ) ), 'T19: encendida y sin cierre, no se le pone cuándo salir ni se le quita un límite: ' . t_json( $more ) );
check( ! is_wp_error( $mcp( array( 'action' => 'settings', 'template_id' => $win1, 'triggers' => array( 'click' => false ) ) ) ), 'T19: quitarle un disparador sí' );
$GLOBALS['posts'][ $win1 ]->post_status = 'draft';

/* ---------------- T20 (B6, I6) ---------------- */
$vent = $make( 'popup', 'Con pendientes', array( $text ), 'publish', array( 'include/general' ) );
$GLOBALS['meta'][ $vent ]['_elementor_page_settings'] = array( 'width' => array( 'unit' => 'px', 'size' => 500 ) );
$auto = function ( $of, $who, array $set ) { $id = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_title' => 'x', 'post_name' => $of . '-autosave-v1', 'post_parent' => $of, 'post_author' => $who, 'post_content' => '' ) ); $GLOBALS['posts'][ $id ]->post_modified_gmt = '2099-12-31 23:59:59'; $GLOBALS['meta'][ $id ] = array( '_elementor_data' => $GLOBALS['meta'][ $of ]['_elementor_data'] ?? '[]', '_elementor_page_settings' => $set ); return $id; };
if ( ! function_exists( 'wp_get_post_autosave' ) ) { function wp_get_post_autosave( $id, $user = 0 ) { foreach ( $GLOBALS['posts'] as $p ) if ( 'revision' === $p->post_type && (int) $p->post_parent === (int) $id && ( ! $user || (int) $p->post_author === (int) $user ) ) return $p; return false; } }
$a1 = $auto( $vent, 1, array( 'width' => array( 'unit' => 'px', 'size' => 700 ) ) );
check( 'pending' === $code_of( $mcp( array( 'action' => 'settings', 'template_id' => $vent, 'settings' => array( 'width' => 900 ) ) ) ), 'T20: cambios míos sin publicar que sólo son de ajustes también cuentan' );
$GLOBALS['meta'][ $a1 ]['_elementor_page_settings'] = array( 'width' => array( 'size' => 500, 'unit' => 'px' ) );
$did = $go( array( 'action' => 'settings', 'template_id' => $vent, 'settings' => array( 'width' => 900 ) ) );
check( ! empty( $did['ok'] ) && 900 === ( $GLOBALS['meta'][ $a1 ]['_elementor_page_settings']['width']['size'] ?? 0 ), 'T20: lo mío sin publicar recibe el ajuste: al publicarlo no lo regresa: ' . $msg( $did ) );
$go( array( 'action' => 'undo', 'change_id' => $did['change_id'] ) );
check( 500 === $GLOBALS['meta'][ $a1 ]['_elementor_page_settings']['width']['size'] && 500 === $GLOBALS['meta'][ $vent ]['_elementor_page_settings']['width']['size'], 'T20: y al deshacer, también' );
$a2  = $auto( $vent, 2, array( 'width' => array( 'unit' => 'px', 'size' => 100 ) ) );
$say = $card_of( array( 'action' => 'settings', 'template_id' => $vent, 'settings' => array( 'width' => 800 ) ) )['text'];
check( $has( $say, 'Eli Editora también tiene cambios sin publicar' ), 'T20: los de otra persona se dicen: ' . $say );
check( $has( $card_of( array( 'action' => 'trash', 'template_id' => $vent ) )['text'], 'Eli Editora' ) && '' !== $card_of( array( 'action' => 'trash', 'template_id' => $vent ) )['ack'], 'T20: y a la papelera, con casilla' );
$mine = $mcp( array( 'action' => 'create', 'type' => 'footer', 'title' => 'Recién creado' ) );
$auto( $mine['post_id'], 2, array() );
check( 'changed_since' === $code_of( $mcp( array( 'action' => 'undo', 'change_id' => $mine['change_id'] ) ) ), 'T20: deshacer lo creado no se lleva el trabajo de otra persona' );
check( isset( $GLOBALS['posts'][ $a2 ] ), 'T20: el autoguardado ajeno no se toca' );

/* ---------------- T21 (B7, I3) ---------------- */
foreach ( array( 'template', 'button', 'loop-grid', 'shortcode', 'woocommerce-cart', 'text-editor', 'form' ) as $name ) digi_pw_widget( $name, $name, array( 'x' => array( 'type' => 'text', 'tab' => 'content' ) ) );
$sec  = $make( 'container', 'Franja', array( $text ), 'publish' );
$loop = $make( 'loop-item', 'Tarjeta', array( $text ), 'publish' );
$pop  = $make( 'popup', 'Llamada', array( $text ), 'publish', array() );
$link = function ( $id ) { return '#elementor-action%3Aaction%3Dpopup%3Aopen%26settings%3D' . rawurlencode( base64_encode( json_encode( array( 'id' => (string) $id, 'toggle' => false ) ) ) ); };
$put  = function ( array $el, $name = 'Usa' ) use ( $box ) { $id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $name, 'post_name' => 'usa', 'post_parent' => 0, 'post_author' => 1, 'post_content' => '' ) ); $GLOBALS['meta'][ $id ] = array( '_elementor_edit_mode' => 'builder', '_elementor_data' => json_encode( array( $box( 'u' . $id, array( $el ) ) ) ), '_elementor_element_cache' => 'dibujo' ); return $id; };
foreach ( array(
	array( $sec, $w( 'template', array( 'template_id' => (string) $sec ) ), 'dejaría de salir' ),
	array( $sec, $w( 'shortcode', array( 'shortcode' => "[elementor-template css=\"true\" id='$sec']" ) ), 'SIGUE saliendo' ),
	array( $loop, $w( 'loop-grid', array( 'template_id' => '1', 'alternate_templates' => array( array( '_id' => 'a', 'template_id' => (string) $loop ) ) ) ), 'SIGUE saliendo' ),
	array( $sec, $w( 'woocommerce-cart', array( 'additional_template_select' => (string) $sec ) ), 'SIGUE saliendo' ),
	array( $pop, $w( 'button', array( 'link' => array( 'url' => $link( $pop ) ) ) ), 'dejaría de abrirse' ),
	array( $pop, $w( 'text-editor', array( 'editor' => '<a href="' . $link( $pop ) . '">abre</a>' ) ), 'dejaría de abrirse' ),
	array( $pop, $w( 'form', array( 'popup_action' => 'open', 'popup_action_popup_id' => (string) $pop ) ), 'dejaría de abrirse' ),
) as $case ) {
	$id = $put( $case[1] );
	$say = $card_of( array( 'action' => 'turn_off', 'template_id' => $case[0] ) )['text'];
	check( $has( $say, 'la página «Usa»' ) && $has( $say, $case[2] ) && ! $has( $say, 'deja de verse en tu sitio' ), "T21: {$case[1]['widgetType']} → {$case[2]}: $say" );
	wp_delete_post( $id, true );
}
$id = $put( $w( 'template', array( 'template_id' => '1' . $sec ) ) );
check( ! $has( $card_of( array( 'action' => 'turn_off', 'template_id' => $sec ) )['text'], 'Usa' ), 'T21: un número que sólo empieza igual no es ése' );
wp_delete_post( $id, true );
$item = wp_insert_post( array( 'post_type' => 'nav_menu_item', 'post_status' => 'publish', 'post_title' => 'Abrir', 'post_parent' => 0, 'post_author' => 1, 'post_content' => '' ) );
$GLOBALS['meta'][ $item ] = array( '_menu_item_url' => $link( $pop ) );
check( $has( $card_of( array( 'action' => 'turn_off', 'template_id' => $pop ) )['text'], 'un menú' ), 'T21: desde el menú' );
if ( ! function_exists( 'wp_get_sidebars_widgets' ) ) { function wp_get_sidebars_widgets() { return $GLOBALS['bars'] ?? array(); } }
$GLOBALS['bars'] = array( 'sidebar-1' => array( 'elementor-library-2' ), 'wp_inactive_widgets' => array( 'text-9' ) );
$GLOBALS['options']['widget_elementor-library'] = array( 2 => array( 'template_id' => (string) $sec ) );
check( $has( $say = $card_of( array( 'action' => 'trash', 'template_id' => $sec ) )['text'], 'una barra lateral' ) && $has( $say, 'SIGUE saliendo' ), 'T21: en la barra lateral sigue, aun en la papelera: ' . $say );
// La cuenta de usos es una sola: los menús y las barras laterales valen también para lo demás que se puede quitar.
$GLOBALS['bars'] = array( 'sidebar-1' => array( 'custom_html-3' ), 'wp_inactive_widgets' => array( 'custom_html-4' ) );
$GLOBALS['options']['widget_custom_html'] = array( 3 => array( 'content' => '<p style="color:var(--e-global-color-oro1)">x</p>' ), 4 => array( 'content' => 'var(--e-global-color-oro2)' ) );
foreach ( array( 'oro1' => array( 'una barra lateral o el pie del tema' ), 'oro2' => array() ) as $color => $by ) check( $by === Digitalisimo_AI_Design_Uses::one( 'color', $color )['by'], "T21: un color en un widget de la barra lateral ($color)" );
$GLOBALS['bars'] = array();
$plain = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Nota con código corto', 'post_name' => 'nc', 'post_parent' => 0, 'post_author' => 1, 'post_content' => '[elementor-template id="' . $sec . '"]' ) );
check( $has( $card_of( array( 'action' => 'turn_off', 'template_id' => $sec ) )['text'], 'Nota con código corto' ), 'T21: en una entrada sin el constructor' );
wp_delete_post( $plain, true );
$host = $put( $text, 'Anfitriona' );
$au   = $auto( $host, 2, array() );
$GLOBALS['meta'][ $au ]['_elementor_data'] = json_encode( array( $box( 'z', array( $w( 'template', array( 'template_id' => (string) $sec ) ) ) ) ) );
check( $has( $say = $card_of( array( 'action' => 'turn_off', 'template_id' => $sec ) )['text'], 'en cambios sin publicar de Eli Editora' ), 'T21: en lo que alguien tiene sin publicar: ' . $say );
$used = $put( $w( 'template', array( 'template_id' => (string) $sec ) ), 'Con dibujo' );
$go( array( 'action' => 'turn_off', 'template_id' => $sec ) );
check( ! isset( $GLOBALS['meta'][ $used ]['_elementor_element_cache'] ), 'T21: al apagarla se quita el dibujo guardado de la página que la lleva' );

/* ---------------- T22 (B8) ---------------- */
$bare = $make( 'single-post', 'Sin cuerpo', array( $text ), 'publish', array() );
$c    = $card_of( array( 'action' => 'conditions', 'template_id' => $bare, 'conditions' => array( 'include/singular/post' ) ) );
check( '' !== $c['ack'] && $has( $c['text'], 'la pieza que muestra el contenido' ), 'T22: ya encendida, al ponerle dónde verse: ' . $c['text'] );
$GLOBALS['posts'][ $bare ]->post_status = 'draft'; $GLOBALS['meta'][ $bare ]['_elementor_conditions'] = array( 'include/singular/post' );
\ElementorPro\Modules\ThemeBuilder\Module::instance()->conditions->cache->regenerate();
check( $has( $card_of( array( 'action' => 'turn_on', 'template_id' => $bare ) )['ack'], 'no se verá lo escrito' ), 'T22: y al encenderla' );
$err = $make( 'error-404', 'No existe', array( $text ), 'draft', array( 'include/singular/not_found404' ) );
check( '' === $card_of( array( 'action' => 'turn_on', 'template_id' => $err ) )['ack'], 'T22: la página de error no la necesita' );

/* ---------------- T23 (B9, I5) ---------------- */
$got  = array();
$part = $T::builder_args( array( 'permission_callback' => function () { return true; }, 'execute_callback' => function ( $in ) use ( &$got ) { $got = $in; return array( 'ok' => true ); } ), 'elementor/manage-site-parts' );
call_user_func( $part['execute_callback'], array( 'operations' => array( array( 'action' => 'update', 'post_id' => $foot, 'conditions' => array( 'include/general', 'exclude/singular/page/Contacto', 'exclude/front_page' ) ) ) ) );
check( array( 'include/general', "exclude/singular/page/$page", 'exclude/singular/front_page' ) === ( $got['operations'][0]['conditions'] ?? null ) && $foot === $got['operations'][0]['post_id'], 'T23: el constructor guarda la lista resuelta, no los nombres: ' . t_json( $got ) );
wp_register_ability( 'elementor/update-page-settings', array( 'label' => 'Ajustes', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'settings' => array( 'type' => 'object' ) ) ), 'meta' => array( 'annotations' => array( 'readonly' => false ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) ) ) + $T::builder_args( $args, 'elementor/update-page-settings' ) );
foreach ( array( array( array( 'post_status' => 'publish' ), 'turn_on' ), array( array( 'digitalisimo_tb_priority' => 1 ), 'settings' ) ) as $case ) check( ! t_card( t_ask( 'digitalisimo-update-page-settings', array( 'post_id' => $new, 'settings' => $case[0] ) ) ) && $has( t_json( t_sent() ), $case[1] ), 'T23: una plantilla no se enciende ni gana prioridad por los ajustes de página: ' . t_json( t_sent() ) );
check( (bool) t_card( t_ask( 'digitalisimo-update-page-settings', array( 'post_id' => $page, 'settings' => array( 'post_status' => 'publish' ) ) ) ), 'T23: una página, igual que siempre' );

/* ---------------- T24 (I2, I7) ---------------- */
$file = function ( array $kids, array $set = array() ) use ( $box ) { return json_encode( array( 'version' => '0.4', 'type' => 'footer', 'title' => 'Traída', 'content' => array( $box( 'i1', $kids ) ), 'page_settings' => $set ) ); };
digi_pw_widget( 'gallery', 'Galería', array( 'g' => array( 'type' => 'gallery', 'tab' => 'content' ), 'lista' => array( 'type' => 'repeater', 'tab' => 'content', 'fields' => array( 'foto' => array( 'type' => 'media' ) ) ) ) );
$c = $card_of( array( 'action' => 'import', 'json' => $file( array( $w( 'image', array( 'image' => array( 'url' => 'https://uno.test/pixel?id=1' ) ) ), $w( 'gallery', array( 'g' => array( array( 'id' => 1, 'url' => 'https://dos.test/x' ) ), 'lista' => array( array( 'foto' => array( 'url' => 'https://user:pw@tres.test:8443/f' ) ) ) ) ), $w( 'image', array( 'image' => array( 'url' => 'http://169.254.169.254/latest', 'id' => '' ) ) ) ), array( 'background_image' => array( 'url' => '//cuatro.test/a.png', 'id' => '' ), 'custom_css' => 'a{background:url(https://cinco.test/b.png)}' ) ) ) );
foreach ( array( 'uno.test', 'dos.test', 'tres.test', '169.254.169.254', 'cuatro.test', 'cinco.test' ) as $one ) check( $has( $c['text'], $one ), "T24: nombra $one: " . $c['text'] );
check( ! $has( $c['text'], 'user' ) && ! $has( $c['text'], 'sitio.test' ), 'T24: sólo el nombre del servidor' );
$no_html();
$r = $mcp( array( 'action' => 'import', 'json' => $file( array( $text ), array( 'custom_css' => 'a > b{}' ) ) ) );
check( 'sanitized' === $code_of( $r ), 'T24: sin HTML libre, unos ajustes que se dañarían no se traen: ' . $msg( $r ) );
check( is_wp_error( $mcp( array( 'action' => 'import', 'json' => $file( array( $bang ) ) ) ) ), 'T24: ni un código' );
$no_html( false );
foreach ( array( array( array( 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => 'x', 'elements' => array() ) ), array( array( 'elType' => 'widget', 'settings' => array() ) ), array( array( 'elType' => 'container', 'elements' => 'no' ) ) ) as $kids ) check( 'json' === $code_of( $mcp( array( 'action' => 'import', 'json' => $file( $kids ) ) ) ), 'T24: una pieza mal hecha se rechaza antes: ' . t_json( $kids ) );

/* ---------------- T25 (I4) ---------------- */
$hole = $make( 'footer', 'Hueco', array(), 'draft', array( 'include/general' ), '2026-05-01 00:00:00' );
$GLOBALS['meta'][ $hole ]['_elementor_data'] = json_encode( array( $box( 'h', array( $box( 'h2', array() ) ) ) ) );
check( 'empty' === $code_of( $mcp( array( 'action' => 'turn_on', 'template_id' => $hole ) ) ), 'T25: un contenedor vacío no es contenido' );
check( $has( $msg( $mcp( array( 'action' => 'turn_on', 'template_id' => $hole ) ) ), 'El pie de página «Hueco» está vacío: si lo enciendo' ), 'T25: con su concordancia' );
$GLOBALS['posts'][ $hole ]->post_status = 'publish'; $GLOBALS['meta'][ $hole ]['_elementor_conditions'] = array();
\ElementorPro\Modules\ThemeBuilder\Module::instance()->conditions->cache->regenerate();
check( 'empty' === $code_of( $mcp( array( 'action' => 'conditions', 'template_id' => $hole, 'conditions' => array( 'include/general' ) ) ) ), 'T25: ni al ponerla en un lugar' );
foreach ( array( array( 'image' => array( 'url' => '', 'id' => '' ) ), array(), array( 'link' => array( 'url' => 'https://sitio.test' ) ) ) as $set ) check( 'logo' === $code_of( $mcp( array( 'action' => 'turn_on', 'template_id' => $make( 'header', 'Foto vacía', array( $w( 'image', $set ) ), 'draft', array( 'include/general' ), '2026-05-01 00:00:00' ) ) ) ), 'T25: una imagen sin foto no es un logo: ' . t_json( $set ) );

/* ---------------- T26 ---------------- */
$c = $card_of( array( 'action' => 'settings', 'template_id' => $win1, 'settings' => array( 'close_button' => 'yes' ) ) );
check( $has( $c['text'], 'Botón para cerrar' ) && ! $has( $c['text'], 'Close' ), 'T26: los ajustes se dicen en español: ' . $c['text'] );
foreach ( array( 'a[', 'body', '.', '#', '.a,', '*' ) as $sel ) check( 'settings' === $code_of( $mcp( array( 'action' => 'settings', 'template_id' => $win1, 'settings' => array( 'open_selector' => $sel ) ) ) ), "T26: open_selector «{$sel}» se rechaza" );
foreach ( array( '#oferta', '.abre, .abre-2', 'a[href="#x"]' ) as $sel ) check( $R::is_selector( $sel ), "T26: «{$sel}» sí" );
check( is_string( $R::merge( array(), array( 'triggers' => array( 'exit_intent' => true ), 'rules' => array( 'devices' => array( 'devices' => array( 'mobile' ) ) ) ) ) ), 'T26: «cuando va a salir» sólo en celular no saldría nunca' );
check( is_string( $R::merge( array(), array( 'rules' => array( 'browsers' => array( 'browsers' => 'custom' ) ) ) ) ), 'T26: elegir sin decir cuáles' );
$same = $R::merge( array(), array( 'rules' => array( 'schedule' => array( 'start_date' => '2040-01-01', 'end_date' => '2040-01-01' ) ) ) );
check( is_array( $same ) && '2040-01-01 00:00' === $same['timing']['schedule_start_date'] && '2040-01-01 23:59' === $same['timing']['schedule_end_date'], 'T26: un solo día es el día entero: ' . t_json( $same ) );
check( ! $has( t_json( $mcp( array( 'action' => 'get', 'template_id' => $loop ) ) ), 'encendida' ), 'T26: lo de la biblioteca no está «encendido»' );
$GLOBALS['meta'][ $page ]['_elementor_page_settings'] = array();
$ap = $auto( $page, 1, array( 'custom_css' => 'p{}' ) );
check( $has( $card_of( array( 'action' => 'save_section', 'post_id' => $page, 'title' => 'Con lo mío' ) )['text'], 'que aún no publicas' ), 'T26: guardar una página con cambios míos sin publicar lo dice' );

/* ---------------- T27: de la revisión de la unión ---------------- */
$whole = $make( 'widget', 'Botón de todo el sitio', array(), 'publish' );
$GLOBALS['meta'][ $whole ]['_elementor_data'] = json_encode( array( $w( 'html', array( 'html' => '<script>x()</script>' ), 'gw1' ) ) );
$was = $row_of( $whole );
foreach ( array( array( 'action' => 'insert', 'template_id' => $sec, 'post_id' => $whole ), array( 'action' => 'save_section', 'post_id' => $whole, 'title' => 'De un global' ) ) as $in ) {
	$n = count( $GLOBALS['posts'] );
	$r = $mcp( $in );
	check( is_wp_error( $r ) && 409 === $r->get_error_data()['status'] && $has( $msg( $r ), 'es un widget global: es una sola pieza' ) && $was === $row_of( $whole ) && $n === count( $GLOBALS['posts'] ), "T27: {$in['action']} con la plantilla de un widget global se niega: " . $msg( $r ) );
}
$carry = $make( 'footer', 'Con global', array( array( 'id' => 'gg', 'elType' => 'widget', 'widgetType' => 'global', 'templateID' => $whole, 'settings' => array(), 'elements' => array() ) ), 'draft', array( 'include/singular/page/' . $page ) );
$c     = $card_of( array( 'action' => 'turn_on', 'template_id' => $carry ) );
check( '' !== $c['ack'] && $has( $c['text'], 'código' ), 'T27: el código de un widget global que lleva adentro también pide casilla: ' . $c['text'] );
$old = $put( $text, 'Página al día' );
$aut = $auto( $old, 2, array() );
$GLOBALS['meta'][ $aut ]['_elementor_data'] = json_encode( array( $box( 'zz', array( $w( 'template', array( 'template_id' => (string) $loop ) ) ) ) ) );
$GLOBALS['posts'][ $aut ]->post_modified_gmt = '2020-01-01 00:00:00';
check( ! $has( $card_of( array( 'action' => 'turn_off', 'template_id' => $loop ) )['text'], 'Página al día' ), 'T27: un autoguardado más viejo que la página no es trabajo sin publicar' );
$GLOBALS['posts'][ $aut ]->post_modified_gmt = '2097-06-01 00:00:00';
check( $has( $card_of( array( 'action' => 'turn_off', 'template_id' => $loop ) )['text'], 'Página al día' ), 'T27: uno más nuevo, sí' );

/* ---------------- T27: ventanas que sí se pueden cerrar, o que no tapan ---------------- */
$R    = 'Digitalisimo_AI_Popup_Rules';
$bar  = array( 'close_button' => '', 'overlay' => '', 'vertical_position' => 'top' );
$note = array( $box( 'bb', array( $w( 'heading', array( 'title' => 'Envío gratis esta semana' ) ), $w( 'button', array( 'text' => 'Ver más' ) ) ) ) );
foreach ( array(
	'arriba, sin fondo y corta'            => array( $bar, $note, true ),
	'abajo'                                => array( array( 'vertical_position' => 'bottom' ) + $bar, $note, true ),
	'con un alto fijo bajo'                => array( $bar + array( 'height_type' => 'custom', 'height' => array( 'unit' => 'px', 'size' => 80 ) ), $note, true ),
	'en medio'                             => array( array( 'vertical_position' => 'center' ) + $bar, $note, false ),
	'en medio sólo en celular'             => array( $bar + array( 'vertical_position_mobile' => 'center' ), $note, false ),
	'con fondo oscuro que no la cierra'    => array( array( 'overlay' => 'yes', 'prevent_close_on_background_click' => 'yes' ) + $bar, $note, false ),
	'que no deja bajar por la página'      => array( $bar + array( 'prevent_scroll' => 'yes' ), $note, false ),
	'de toda la pantalla'                  => array( $bar + array( 'height_type' => 'fit_to_screen' ), $note, false ),
	'alta en celular'                      => array( $bar + array( 'height_type' => 'custom', 'height' => array( 'unit' => 'px', 'size' => 80 ), 'height_mobile' => array( 'unit' => 'vh', 'size' => 90 ) ), $note, false ),
	'con CSS propio, que no se sabe'       => array( $bar + array( 'custom_css' => 'selector{height:100vh}' ), $note, false ),
	'con una foto'                         => array( $bar, array( $w( 'image', array() ) ), false ),
	'con un texto muy largo'               => array( $bar, array( $w( 'text-editor', array( 'editor' => str_repeat( 'Mucho texto. ', 60 ) ) ) ), false ),
	'con la letra muy grande'              => array( $bar, array( $w( 'heading', array( 'title' => 'Envío gratis en toda la tienda esta semana', 'typography_font_size' => array( 'unit' => 'px', 'size' => 48 ) ) ) ), false ),
	'con muchos botones'                   => array( $bar, array_fill( 0, 9, $w( 'button', array( 'text' => 'Ver' ) ) ), false ),
	'con una caja alta'                    => array( $bar, array( array( 'settings' => array( 'min_height' => array( 'unit' => 'vh', 'size' => 100 ) ) ) + $note[0] ), false ),
) as $what => $case ) check( $case[2] === ( '' !== $R::way_out( $case[0], $case[1] ) ), "T27: una barra $what: " . ( $case[2] ? 'se puede' : 'no' ) );
$quit = $w( 'button', array( '__dynamic__' => array( 'link' => '[elementor-tag id="a" name="popup" settings="' . rawurlencode( '{"action":"close"}' ) . '"]' ) ) );
$tpl  = $make( 'section', 'Con cierre', array( $quit ), 'publish' );
check( '' !== $R::way_out( $shut, array( $w( 'template', array( 'template_id' => (string) $tpl ) ) ) ), 'T27: el cierre dentro de una plantilla enlazada vale' );
check( '' !== $R::way_out( $shut, array( array( 'widgetType' => 'global', 'templateID' => $tpl ) + $w( 'button', array() ) ) ), 'T27: y dentro de un widget global' );
$GLOBALS['posts'][ $tpl ]->post_status = 'draft';
check( '' === $R::way_out( $shut, array( $w( 'template', array( 'template_id' => (string) $tpl ) ) ) ), 'T27: si esa plantilla está apagada no se pinta: no cuenta' );
// Encendida y sin cierre: menos lugares sí; más, no.
$win7 = $make( 'popup', 'Sin cierre', array( $text ), 'publish', array( 'include/general' ) );
$GLOBALS['meta'][ $win7 ]['_elementor_page_settings'] = $shut;
$GLOBALS['meta'][ $win7 ]['_elementor_popup_display_settings'] = array( 'triggers' => array( 'click' => 'yes', 'click_times' => 1 ), 'timing' => array( 'times' => 'yes', 'times_times' => 3 ) );
foreach ( array( 'con una excepción más' => array( 'include/general', 'exclude/singular/page' ), 'sólo en las entradas, con la misma excepción' => array( 'include/singular/post', 'exclude/singular/page' ) ) as $what => $list ) check( ! is_wp_error( $r = $mcp( array( 'action' => 'conditions', 'template_id' => $win7, 'conditions' => $list ) ) ), "T27: dejarla en menos lugares ($what) sí: " . $msg( $r ) );
check( 'no_way_out' === $code_of( $mcp( array( 'action' => 'conditions', 'template_id' => $win7, 'conditions' => array( 'include/general' ) ) ) ), 'T27: quitarle la excepción, no' );
foreach ( array( array( array( 'include/singular/page/5' ), array( 'include/singular/page' ), true ), array( array( 'include/singular/page' ), array( 'include/singular/page/5' ), false ), array( array( 'include/singular/post' ), array( 'include/general', 'exclude/singular/page' ), false ), array( array( 'include/singular/pagex' ), array( 'include/singular/page' ), false ), array( array(), array( 'include/general', 'exclude/singular/page' ), true ) ) as $case ) check( $case[2] === $P::within( $case[0], $case[1] ), 'T27: ' . t_json( $case ) );
foreach ( array( array( array( 'times' => 50 ), false ), array( array( 'times' => 2 ), true ), array( array( 'times' => 2, 'period' => 'day' ), false ) ) as $case ) check( $case[1] === ! is_wp_error( $r = $mcp( array( 'action' => 'settings', 'template_id' => $win7, 'rules' => array( 'times' => $case[0] ) ) ) ), 'T27: ' . ( $case[1] ? 'bajarle' : 'subirle' ) . ' las veces: ' . t_json( $case[0] ) . $msg( $r ) );
foreach ( array(
	array( array( 'schedule' => array( 'start_date' => '', 'end_date' => '2097-02-01 10:00', 'timezone' => 'site' ) ), array( 'schedule' => array( 'start_date' => '', 'end_date' => '2097-03-01 10:00', 'timezone' => 'site' ) ), true ),
	array( array( 'schedule' => array( 'start_date' => '', 'end_date' => '2097-02-01 10:00', 'timezone' => 'site' ) ), array( 'schedule' => array( 'start_date' => '', 'end_date' => '2097-01-15 10:00', 'timezone' => 'site' ) ), false ),
	array( array( 'devices' => array( 'devices' => array( 'desktop' ) ) ), array( 'devices' => array( 'devices' => array( 'desktop', 'mobile' ) ) ), true ),
	array( array( 'page_views' => array( 'views' => 5 ) ), array( 'page_views' => array( 'views' => 2 ) ), true ),
	array( array(), array( 'times' => array( 'times' => 1 ) ), false ),
) as $case ) check( $case[2] === $R::is_looser( $case[0], $case[1] ), 'T27: ¿saldría más? ' . t_json( $case ) );

/* ---------------- T28: selectores válidos ---------------- */
foreach ( array( 'a[href="/oferta"]', "a[href='/a.5?x=1&y=2']", '.md\\:x', '.w-1\\/2 > a', '[data-x="a:b" i]', '#\\31 23' ) as $sel ) check( $R::is_selector( $sel ), "T28: «{$sel}» sí" );
foreach ( array( 'a[href=/oferta]', 'a[href="/x]', '.a\\', 'a[href="</script>"]', 'a["/x"]', '.md:x\\ ', '/x/', 'body\\', 'a[href="x"]"', '.a{color:red}' ) as $sel ) check( ! $R::is_selector( $sel ), "T28: «{$sel}» no" );
$r = $mcp( array( 'action' => 'settings', 'template_id' => $vent = $make( 'popup', 'Con selector', array( $text ), 'draft' ), 'settings' => array( 'open_selector' => '.md\\:x, a[href="/oferta"]' ) ) );
check( ! is_wp_error( $r ) && '.md\\:x, a[href="/oferta"]' === $GLOBALS['meta'][ $vent ]['_elementor_page_settings']['open_selector'], 'T28: y se guarda tal cual, con su barra: ' . $msg( $r ) . t_json( $GLOBALS['meta'][ $vent ]['_elementor_page_settings'] ?? null ) );

/* ---------------- T29: lo que la tarjeta calla ---------------- */
$GLOBALS['shop'] = 77;
$sea = $make( 'archive', 'Buscador', array( $text ), 'draft' );
$c   = $card_of( array( 'action' => 'conditions', 'template_id' => $sea, 'conditions' => array( 'include/archive/search' ) ) );
check( $has( $c['text'], 'la búsqueda de productos no entra ahí' ), 'T29: los resultados de búsqueda no incluyen la de productos: ' . $c['text'] );
$GLOBALS['shop'] = -1;
$c   = $card_of( array( 'action' => 'conditions', 'template_id' => $sea, 'conditions' => array( 'include/archive/search' ) ) );
check( ! $has( $c['text'], 'productos' ), 'T29: sin tienda no se habla de productos: ' . $c['text'] );
$code = $make( 'loop-item', 'Tarjeta alterna', array( $w( 'html', array( 'html' => '<script>x()</script>' ) ) ), 'publish' );
$loop = function ( $on ) use ( $w, $code, $text ) { return array( $text, $w( 'loop-grid', array( 'template_id' => '', 'alternate_template' => $on, 'alternate_templates' => array( array( '_id' => 'a', 'template_id' => (string) $code ) ) ) ) ); };
foreach ( array( 'yes' => true, '' => false ) as $on => $says ) {
	$one = $make( 'archive', 'Listado ' . $on, $loop( $on ), 'draft', array( 'include/archive' ) );
	$c   = $card_of( array( 'action' => 'turn_on', 'template_id' => $one ) );
	check( $says === $has( $c['text'], 'Lleva código' ) && $says === ! empty( $c['ack'] ), 'T29: el código de una plantilla alterna ' . ( $says ? 'se dice y pide casilla' : 'apagada en ese listado no cuenta' ) . ': ' . $c['text'] );
}
$c = $card_of( array( 'action' => 'import', 'json' => t_json( array( 'type' => 'popup', 'title' => 'Traída', 'version' => '0.4', 'content' => array( $text ), 'page_settings' => array(), 'display_settings' => array( 'triggers' => array( 'page_load' => 'yes' ) ) ) ) ) );
check( $has( $c['text'], 'Cuándo sale, cuántas veces' ), 'T29: al importar una ventana se dice que sus reglas no vienen: ' . $c['text'] );
$pie = $make( 'footer', 'Pie', array( $text ), 'publish', array( 'include/general' ) );
$c   = $card_of( array( 'action' => 'rename', 'template_id' => $pie, 'title' => 'Otro' ) );
check( $has( $c['text'], 'al pie de página «Pie»' ) && ! preg_match( '/\b(de|a) el pie/', $c['text'] ), 'T29: «al pie», no «a el pie»: ' . $c['text'] );
$c   = $card_of( array( 'action' => 'settings', 'template_id' => $pie, 'settings' => array( 'custom_css' => 'x' ) ) );
$r   = $mcp( array( 'action' => 'insert', 'template_id' => $pie, 'post_id' => $page = $make( 'page', 'Hoja', array( $text ), 'draft' ), 'place' => array( 'at' => 'end' ) ) );
$c   = $card_of( array( 'action' => 'insert', 'template_id' => $pie, 'post_id' => $page, 'place' => array( 'at' => 'end' ) ) );
check( $has( $c['text'], 'una copia del pie de página' ), 'T29: «una copia del pie»: ' . $c['text'] );

/* ---------------- T30: insertar sin HTML libre ---------------- */
$had = $GLOBALS['users'][1]['caps'];
$url = array( 'url' => 'https://wa.me/52?text=hola&x=1' );
$pag = $make( 'page', 'Con enlace', array( $box( 'cc', array( array( 'id' => 'wa00001' ) + $w( 'heading', array( 'title' => 'Hola', 'link' => $url ) ), array( 'id' => 'ht00001' ) + $w( 'html', array( 'html' => '<iframe src="https://m.test/?a=1&b=2"></iframe>' ) ) ) ) ), 'draft' );
$GLOBALS['posts'][ $pag ]->post_type = 'page';
$old = json_decode( $GLOBALS['meta'][ $pag ]['_elementor_data'], true );
$GLOBALS['users'][1]['caps'] = array_values( array_diff( $had, array( 'unfiltered_html' ) ) );
$sec = $make( 'section', 'Aviso', array( $text ), 'publish' );
$r   = $mcp( array( 'action' => 'insert', 'template_id' => $sec, 'post_id' => $pag, 'place' => array( 'at' => 'end' ) ) );
$now = json_decode( $GLOBALS['meta'][ $pag ]['_elementor_data'], true );
check( ! is_wp_error( $r ) && 2 === count( $now ) && $old[0] === $now[0], 'T30: se pone la copia y lo que ya estaba queda idéntico: ' . $msg( $r ) . t_json( $now ) );
$r   = $mcp( array( 'action' => 'undo', 'change_id' => is_array( $r ) ? $r['change_id'] : '' ) );
check( ! is_wp_error( $r ) && $old === json_decode( $GLOBALS['meta'][ $pag ]['_elementor_data'], true ), 'T30: y deshacer también: ' . $msg( $r ) );
$bad = $make( 'section', 'Con mapa', array( $w( 'html', array( 'html' => '<iframe src="https://m.test/"></iframe>' ) ) ), 'publish' );
$r   = $mcp( array( 'action' => 'insert', 'template_id' => $bad, 'post_id' => $pag, 'place' => array( 'at' => 'end' ) ) );
check( 'sanitized' === $code_of( $r ) && $old === json_decode( $GLOBALS['meta'][ $pag ]['_elementor_data'], true ), 'T30: una con código sigue sin poder: ' . $msg( $r ) );
$GLOBALS['users'][1]['caps'] = $had;

/* ---------------- T31: una barra sin cierre, sólo con lo que se conoce y se puede medir ---------------- */
$px    = function ( $n, $u = 'px' ) { return array( 'unit' => $u, 'size' => $n, 'sizes' => array() ); };
$cont  = function ( array $kids, array $set = array() ) use ( $box ) { return array( 'settings' => $set ) + $box( 'bx', $kids ); };
$h     = function ( $t, array $more = array() ) use ( $w ) { return $w( 'heading', array( 'title' => $t ) + $more ); };
$ed    = function ( $t, array $more = array() ) use ( $w ) { return $w( 'text-editor', array( 'editor' => $t ) + $more ); };
$btn   = $w( 'button', array( 'text' => 'Ver más' ) );
$count_down = $w( 'countdown', array( 'due_date' => '2097-06-01 10:00' ) );
$inner = $make( 'section', 'Dentro', array( $h( 'Envío gratis' ) ), 'publish' );
$atom  = array( 'id' => 'v4', 'elType' => 'e-flexbox', 'settings' => array(), 'elements' => array( $h( 'Hola' ) ), 'styles' => array( 'e-1' => array( 'variants' => array( array( 'props' => array( 'min-height' => array( 'value' => $px( 100, 'vh' ) ) ) ) ) ) ) );
foreach ( array(
	'la normal: título y botón'                 => array( array( $cont( array( $h( 'Envío gratis' ), $btn ) ) ), true ),
	'un texto con negritas, enlace y color'     => array( array( $cont( array( $ed( '<p style="text-align: center;">Envío <strong>gratis</strong> esta semana, <a href="/oferta" target="_blank">mira cuáles</a></p>' ) ), array( 'background_background' => 'classic', 'background_color' => '#111', 'padding' => array( 'unit' => 'px', 'top' => '8', 'right' => '10', 'bottom' => '8', 'left' => '10', 'isLinked' => false ) ) ) ), true ),
	'en fila, con dos cajas de su ancho'        => array( array( $cont( array( $cont( array( $h( 'Envío gratis', array( 'typography_typography' => 'custom', 'typography_font_size' => $px( 18 ) ) ) ), array( 'width' => $px( 70, '%' ) ) ), $cont( array( $btn ), array( 'width' => $px( 30, '%' ) ) ) ), array( 'flex_direction' => 'row', 'padding' => array( 'unit' => 'px', 'top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0' ) ) ) ), true ),
	'sección y columna de las de antes'         => array( array( array( 'id' => 's', 'elType' => 'section', 'settings' => array( 'structure' => '10' ), 'elements' => array( array( 'id' => 'c', 'elType' => 'column', 'settings' => array( '_column_size' => 100 ), 'elements' => array( $h( 'Envío gratis' ), $btn ) ) ) ) ), true ),
	'una plantilla enlazada y baja'             => array( array( $w( 'template', array( 'template_id' => (string) $inner ) ) ), true ),
	'del editor nuevo, con su alto en styles'   => array( array( $atom ), false ),
	'del editor nuevo, con clases del sitio'    => array( array( array( 'styles' => array(), 'settings' => array( 'classes' => array( '$$type' => 'classes', 'value' => array( 'g-1' ) ) ) ) + $atom ), false ),
	'con una clase de CSS'                      => array( array( $cont( array( $h( 'Hola', array( '_css_classes' => 'alta' ) ) ) ) ), false ),
	'con una plantilla en un código corto'      => array( array( $ed( '[elementor-template id="9"]' ) ), false ),
	'con otro código corto'                     => array( array( $ed( '<p>[contact-form-7 id="1"]</p>' ) ), false ),
	'con style= de alto en el texto'            => array( array( $ed( '<div style="min-height:900px">Hola</div>' ) ), false ),
	'con style= de letra en un renglón'         => array( array( $h( '<span style="font-size:300px">Hola</span>' ) ), false ),
	'con un renglón de alto en un color'        => array( array( $ed( '<p style="color:red;line-height:900px">Hola</p>' ) ), false ),
	'con un video por su dirección'             => array( array( $ed( "<p>https://www.youtube.com/watch?v=abc</p>" ) ), false ),
	'con una imagen en el texto'                => array( array( $ed( '<img src="/a.jpg">' ) ), false ),
	'con las figuras que Elements guarda solas' => array( array( $cont( array( $h( 'Hola', array( 'digitalisimo_figures' => array( array( 'shape_type' => 'circle', '_id' => '85a37a6' ) ) ) ) ) ) ), true ),
	'con esas figuras encendidas'               => array( array( $cont( array( $h( 'Hola', array( 'digitalisimo_figures_enable' => 'yes', 'digitalisimo_figures' => array( array( 'shape_type' => 'circle', '_id' => '85a37a6' ) ) ) ) ) ) ), false ),
	'con cuatro cuentas atrás'                  => array( array( $cont( array_fill( 0, 4, $count_down ) ) ), false ),
	'título, cuenta atrás y botón'              => array( array( $cont( array( $h( 'Envío gratis hasta el domingo' ), $count_down, $btn ) ) ), false ),
	'con texto automático'                      => array( array( $ed( 'x', array( '__dynamic__' => array( 'editor' => '[elementor-tag id="a" name="site-tagline" settings="%7B%7D"]' ) ) ) ), false ),
	'con la letra del sitio'                    => array( array( $h( 'Hola', array( '__globals__' => array( 'typography_typography' => 'globals/typography?id=grande' ) ) ) ), false ),
	'con un color del sitio'                    => array( array( $h( 'Hola', array( '__globals__' => array( 'title_color' => 'globals/colors?id=primary', 'typography_typography' => '' ) ) ) ), true ),
	'con la letra enorme'                       => array( array( $h( 'Hola', array( 'typography_typography' => 'custom', 'typography_font_size' => $px( 300 ) ) ) ), false ),
	'con la letra en vw'                        => array( array( $h( 'Hola', array( 'typography_typography' => 'custom', 'typography_font_size' => $px( 40, 'vw' ) ) ) ), false ),
	'con la letra enorme sólo en celular'       => array( array( $h( 'Hola', array( 'typography_typography' => 'custom', 'typography_font_size' => $px( 18 ), 'typography_font_size_mobile' => $px( 200 ) ) ) ), false ),
	'con el renglón enorme'                     => array( array( $h( 'Hola', array( 'typography_line_height' => $px( 30, 'em' ) ) ) ), false ),
	'con las letras muy separadas'              => array( array( $h( 'Envío gratis hoy', array( 'typography_letter_spacing' => $px( 90 ) ) ) ), false ),
	'un h1 de 70 letras sin tamaño'             => array( array( $h( 'Envío gratis en toda la tienda esta semana, solo por hoy y mañana tambi', array( 'header_size' => 'h1' ) ) ), false ),
	'con relleno a los lados que la angosta'    => array( array( $cont( array( $h( 'Envío gratis' ) ), array( 'padding' => array( 'unit' => 'px', 'top' => '0', 'right' => '140', 'bottom' => '0', 'left' => '140' ) ) ) ), false ),
	'con figuras del constructor'               => array( array( $h( 'Hola', array( 'digitalisimo_shape_enable' => 'yes', 'digitalisimo_shape_size' => 900 ) ) ), false ),
	'con una sombra que tapa todo'              => array( array( $cont( array( $h( 'Hola' ) ), array( 'box_shadow_box_shadow_type' => 'yes', 'box_shadow_box_shadow' => array( 'horizontal' => 0, 'vertical' => 0, 'blur' => 0, 'spread' => 9999, 'color' => '#000' ) ) ) ), false ),
	'con un fondo de video'                     => array( array( $cont( array( $h( 'Hola' ) ), array( 'background_background' => 'video' ) ) ), false ),
	'con renglones vacíos'                      => array( array( $ed( str_repeat( '<p>&nbsp;</p>', 12 ) . '<p>Hola</p>' ) ), false ),
	'con un separador muy alto'                 => array( array( $w( 'divider', array( 'gap' => $px( 200 ) ) ) ), false ),
	'con un ícono enorme'                       => array( array( $w( 'icon', array( 'size' => $px( 300 ), 'selected_icon' => array( 'value' => 'fas fa-star', 'library' => 'fa-solid' ) ) ) ), false ),
	'con un ajuste que no se conoce'            => array( array( $h( 'Hola', array( 'otro_ajuste' => 'yes' ) ) ), false ),
	'con una pieza que no se conoce'            => array( array( $w( 'spacer', array( 'space' => $px( 10 ) ) ) ), false ),
) as $what => $case ) check( $case[1] === ( '' !== $R::way_out( $bar, $case[0] ) ), "T31: una barra $what: " . ( $case[1] ? 'se puede' : 'no' ) );
foreach ( array( 'de 90 px de ancho' => array( 'width' => $px( 90 ) ), 'angosta sólo en celular' => array( 'width_mobile' => $px( 25, 'vw' ) ), 'con una clase de CSS' => array( 'classes' => 'alta' ), 'con mucho relleno' => array( 'padding' => array( 'unit' => 'vh', 'top' => '40', 'bottom' => '40' ) ) ) as $what => $set ) check( '' === $R::way_out( $bar + $set, $note ), "T31: la ventana $what: no" );
$kit = $make( 'kit', 'Kit', array(), 'publish' );
$GLOBALS['options']['elementor_active_kit'] = $kit;
$GLOBALS['meta'][ $kit ]['_elementor_page_settings'] = array( 'h2_typography_font_size' => $px( 150 ) );
check( '' === $R::way_out( $bar, $note ), 'T31: si el diseño general pone los títulos enormes, tampoco' );
$GLOBALS['meta'][ $kit ]['_elementor_page_settings'] = array( 'h2_typography_font_size' => $px( 'clamp(1rem, 2vw, 1.8rem)', 'custom' ) );
check( '' !== $R::way_out( $bar, $note ), 'T31: con una medida que cambia sola cuenta la mayor' );
unset( $GLOBALS['options']['elementor_active_kit'] );
$low = $make( 'popup', 'Aviso bajo', $note, 'draft', array( 'include/general' ) );
$GLOBALS['meta'][ $low ]['_elementor_page_settings'] = $bar;
$GLOBALS['meta'][ $low ]['_elementor_data'] = json_encode( $note );
$c   = $card_of( array( 'action' => 'turn_on', 'template_id' => $low ) );
check( $has( $c['text'], 'No tendrá botón para cerrarla' ), 'T31: la tarjeta dice que no habrá botón para cerrarla: ' . $c['text'] );

/* ---------------- T32: nada deja sin cierre una ventana encendida ---------------- */
$GLOBALS['posts'][ $low ]->post_status = 'publish';
$ran  = 0;
$pub  = Digitalisimo_AI_Page_Widgets::publish_args( array( 'execute_callback' => function ( $in ) use ( &$ran ) { ++$ran; return array( 'ok' => true ); } ), 'elementor/publish-document' )['execute_callback'];
$page_set = Digitalisimo_AI_Page_Widgets::publish_args( array( 'execute_callback' => function ( $in ) use ( &$ran ) { ++$ran; return array( 'ok' => true ); } ), 'elementor/update-page-settings' )['execute_callback'];
$aut  = $auto( $low, 1, $bar );
$tall = array( $w( 'spacer', array( 'space' => $px( 600 ) ), 'sp1' ) );
$GLOBALS['meta'][ $aut ]['_elementor_data'] = json_encode( array_merge( $note, $tall ) );
$r = $pub( array( 'post_id' => $low ) );
check( 'digitalisimo_ia_page_widgets_no_way_out' === ( is_wp_error( $r ) ? $r->get_error_code() : '' ) && 0 === $ran && $has( $msg( $r ), 'No lo publiqué. Así la ventana «Aviso bajo» quedaría encendida sin cómo cerrarla' ), 'T32: publicar en una barra encendida un espacio de 600 px se niega y no publica: ' . $msg( $r ) );
// En el escritorio ni se propone: el motivo sale al preguntar por el permiso. Por MCP lo dice quien ejecuta.
$asks = function ( $name, array $in, $desk = true ) {
	$may = Digitalisimo_AI_Page_Widgets::publish_args( array( 'permission_callback' => function () { return true; }, 'execute_callback' => function () { return true; } ), $name )['permission_callback'];
	Digitalisimo_AI_Assistant_Context::arm( $desk ? new class() { public function get_header() { return wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ); } } : null );
	return Digitalisimo_AI_Assistant_Context::with( $name, 'write', function () use ( $may, $in ) { return $may( $in ); } );
};
$r = $asks( 'elementor/publish-document', array( 'post_id' => $low ) );
check( is_wp_error( $r ) && $has( $msg( $r ), 'No lo publiqué. Así la ventana «Aviso bajo»' ) && true === $asks( 'elementor/publish-document', array( 'post_id' => $low ), false ), 'T32: en el escritorio ni sale la tarjeta de publicar: ' . $msg( $r ) );
$r = $asks( 'elementor/update-page-settings', array( 'post_id' => $low, 'settings' => array( 'overlay' => 'yes', 'prevent_close_on_background_click' => 'yes' ) ) );
check( is_wp_error( $r ) && true === $asks( 'elementor/update-page-settings', array( 'post_id' => $low, 'settings' => array( 'close_button' => 'yes' ) ) ), 'T32: ni la de unos ajustes que la dejan sin cierre; la que le pone botón, sí: ' . $msg( $r ) );
$GLOBALS['meta'][ $aut ]['_elementor_page_settings'] = array( 'close_button' => 'yes' ) + $bar;
check( ! is_wp_error( $pub( array( 'post_id' => $low ) ) ) && 1 === $ran, 'T32: si lo pendiente trae también su botón para cerrar, se publica' );
$GLOBALS['meta'][ $aut ] = array( '_elementor_page_settings' => $bar, '_elementor_data' => json_encode( $note ) ) + $GLOBALS['meta'][ $aut ];
$GLOBALS['meta'][ $aut ]['_elementor_page_settings']['vertical_position'] = 'bottom';
check( ! is_wp_error( $pub( array( 'post_id' => $low ) ) ) && 2 === $ran, 'T32: un cambio que la deja baja, también' );
unset( $GLOBALS['posts'][ $aut ], $GLOBALS['meta'][ $aut ] );
$r = $page_set( array( 'post_id' => $low, 'settings' => array( 'overlay' => 'yes', 'prevent_close_on_background_click' => 'yes' ) ) );
check( is_wp_error( $r ) && 2 === $ran, 'T32: ponerle fondo que no la cierra con update-page-settings, no: ' . $msg( $r ) );
check( ! is_wp_error( $page_set( array( 'post_id' => $low, 'settings' => array( 'close_button' => 'yes' ) ) ) ) && 3 === $ran, 'T32: ponerle el botón, sí' );
$off = $make( 'popup', 'Apagada', $tall, 'draft' );
$GLOBALS['meta'][ $off ]['_elementor_page_settings'] = $shut;
check( is_wp_error( $pub( array( 'post_id' => $off ) ) ) && is_wp_error( $page_set( array( 'post_id' => $off, 'settings' => array( 'post_status' => 'publish' ) ) ) ) && 3 === $ran, 'T32: encender una sin cierre con publish-document o con post_status, no' );
$sin = $make( 'popup', 'Ya estaba así', $tall, 'publish' );
$GLOBALS['meta'][ $sin ]['_elementor_page_settings'] = $shut;
check( ! is_wp_error( $pub( array( 'post_id' => $sin ) ) ) && 4 === $ran, 'T32: a una que ya estaba así no se le estorba' );
// Lo que la hace cerrable vive en una plantilla enlazada: apagarla o cambiarla también cuenta.
$xit = $make( 'section', 'Con su cierre', array( $quit ), 'publish' );
$win = $make( 'popup', 'Con enlace', array( $w( 'template', array( 'template_id' => (string) $xit ) ) ), 'publish', array( 'include/general' ) );
$GLOBALS['meta'][ $win ]['_elementor_page_settings'] = $shut;
$r = $T::plan( array( 'action' => 'turn_off', 'template_id' => $xit ) );
check( 'no_way_out' === $code_of( $r ) && 'publish' === $GLOBALS['posts'][ $xit ]->post_status && $has( $msg( $r ), 'la ventana «Con enlace», que lleva esa plantilla' ), 'T32: apagar la plantilla que trae su cierre, no: ' . $msg( $r ) );
$aut = $auto( $xit, 1, array() );
$GLOBALS['meta'][ $aut ]['_elementor_data'] = json_encode( array( $text ) );
check( is_wp_error( $r = $pub( array( 'post_id' => $xit ) ) ) && 4 === $ran, 'T32: publicarla sin él, tampoco: ' . $msg( $r ) );
unset( $GLOBALS['posts'][ $aut ], $GLOBALS['meta'][ $aut ] );
$GLOBALS['posts'][ $win ]->post_status = 'draft';
check( ! is_wp_error( $r = $mcp( array( 'action' => 'turn_off', 'template_id' => $xit ) ) ), 'T32: con esa ventana apagada, sí: ' . $msg( $r ) );
$c = $card_of( array( 'action' => 'insert', 'template_id' => $make( 'section', 'Larga', array( $ed( str_repeat( 'Mucho texto. ', 60 ) ) ), 'publish' ), 'post_id' => $low, 'place' => array( 'at' => 'end' ) ) );
check( $has( $c['text'], 'así no se podrá publicar' ), 'T32: insertar algo alto en ella lo avisa: ' . $c['text'] );

/* ---------------- T33: más insistente, aunque los límites no cambien ---------------- */
$GLOBALS['meta'][ $sin ]['_elementor_page_settings'] = $shut + array( 'height_type' => 'custom', 'height' => $px( 300 ) );
$pusher = function ( array $trig, array $wants ) use ( $sin, $mcp ) { $GLOBALS['meta'][ $sin ]['_elementor_popup_display_settings'] = array( 'triggers' => $trig, 'timing' => array() ); return $mcp( array( 'action' => 'settings', 'template_id' => $sin ) + $wants ); };
foreach ( array(
	'de 9 clics a 1'                      => array( array( 'click' => 'yes', 'click_times' => 9 ), array( 'triggers' => array( 'click' => array( 'times' => 1 ) ) ), false ),
	'de 9 clics a 12'                     => array( array( 'click' => 'yes', 'click_times' => 9 ), array( 'triggers' => array( 'click' => array( 'times' => 12 ) ) ), true ),
	'de 3600 segundos a 0'                => array( array( 'page_load' => 'yes', 'page_load_delay' => 3600 ), array( 'triggers' => array( 'page_load' => array( 'delay' => 0 ) ) ), false ),
	'de 5 segundos a 60'                  => array( array( 'page_load' => 'yes', 'page_load_delay' => 5 ), array( 'triggers' => array( 'page_load' => array( 'delay' => 60 ) ) ), true ),
	'a toda la pantalla'                  => array( array( 'click' => 'yes', 'click_times' => 9 ), array( 'settings' => array( 'height_type' => 'fit_to_screen' ) ), false ),
	'más alta'                            => array( array( 'click' => 'yes', 'click_times' => 9 ), array( 'settings' => array( 'height' => $px( 900 ) ) ), false ),
	'más baja'                            => array( array( 'click' => 'yes', 'click_times' => 9 ), array( 'settings' => array( 'height' => $px( 200 ) ) ), true ),
) as $what => $case ) check( $case[2] === ! is_wp_error( $r = $pusher( $case[0], $case[1] ) ) && ( $case[2] || 'no_way_out' === $code_of( $r ) ), "T33: una sin cierre, $what: " . ( $case[2] ? 'sí' : 'no' ) . ': ' . $msg( $r ) );

/* ---------------- T34: tocando fuera, sólo si en la pantalla queda dónde ---------------- */
$dark = array( 'close_button' => '', 'overlay' => 'yes' );
$sp   = function ( $n ) use ( $w, $px ) { return $w( 'spacer', array( 'space' => $px( $n ) ) ); };
$pic  = $w( 'image', array( 'image' => array( 'url' => 'https://x.test/a.jpg', 'id' => 5 ) ) );
foreach ( array(
	'baja'                                       => array( array(), array( $h( 'Promo' ), $btn ), 'fuera' ),
	'de 640 px con 900 de contenido'             => array( array(), array( $h( 'Promo' ), $sp( 900 ) ), '' ),
	'de todo el ancho con 3000 de contenido'     => array( array( 'width' => $px( 100, 'vw' ) ), array( $h( 'Promo' ), $sp( 3000 ) ), '' ),
	'con alto a la medida de 900'                => array( array( 'height_type' => 'custom', 'height' => $px( 900 ) ), array( $h( 'Promo' ) ), '' ),
	'100vh sólo en celular'                      => array( array( 'width' => $px( 100, 'vw' ), 'height_type' => 'custom', 'height' => $px( 300 ), 'height_mobile' => $px( 100, 'vh' ) ), array( $h( 'Promo' ) ), '' ),
	'toda la pantalla sólo en celular'           => array( array( 'height_type_mobile' => 'fit_to_screen' ), array( $h( 'Promo' ) ), '' ),
	'con alto a la medida de 300 y mucho dentro' => array( array( 'height_type' => 'custom', 'height' => $px( 300 ) ), array( $sp( 2000 ), $pic ), 'fuera' ),
	'alta pero angosta en todas las pantallas'   => array( array( 'width' => $px( 260 ) ), array( $sp( 2000 ) ), 'fuera' ),
	'con una foto'                               => array( array(), array( $h( 'Promo' ), $pic ), 'quizá' ),
	'con una foto y 900 de contenido'            => array( array(), array( $pic, $sp( 900 ) ), '' ),
	'que cabe en un celular grande y en uno chico no' => array( array(), array( $sp( 500 ) ), 'quizá' ),
	'con CSS propio'                             => array( array( 'custom_css' => 'selector{height:100vh}' ), array( $h( 'Promo' ) ), 'quizá' ),
	'con una foto, sin fondo'                    => array( array( 'overlay' => '' ), array( $pic ), '' ),
	'con una foto, y el fondo no la cierra'      => array( array( 'prevent_close_on_background_click' => 'yes' ), array( $pic ), '' ),
) as $what => $case ) check( $case[2] === ( $got = $R::way_out( $case[0] + $dark, $case[1] ) ), "T34: con fondo, $what: «{$case[2]}», salió «{$got}»" );

/* ---------------- T35: un cierre escondido donde sale no cuenta ahí ---------------- */
$hid  = function ( array $el, ...$on ) { foreach ( $on as $one ) $el['settings'][ 'hide_' . $one ] = 'hidden-' . $one; return $el; };
$only = function ( ...$on ) { return array( 'triggers' => array(), 'timing' => array( 'devices' => 'yes', 'devices_devices' => $on ) ); };
$link = $make( 'section', 'Con su cierre', array( $quit ), 'publish' );
$tpl  = $w( 'template', array( 'template_id' => (string) $link ) );
$deep = array( 'sizes' => $sp( 900 ) );
foreach ( array(
	'a la vista'                                         => array( array( $quit ), null, true ),
	'escondido en celular'                               => array( array( $hid( $quit, 'mobile' ) ), null, false ),
	'escondido en tableta'                               => array( array( $hid( $quit, 'tablet' ) ), null, false ),
	'escondido en computadora'                           => array( array( $hid( $quit, 'desktop' ) ), null, false ),
	'dentro de una caja escondida en celular'            => array( array( $hid( $cont( array( $cont( array( $quit ) ) ) ), 'mobile' ) ), null, false ),
	'en una plantilla enlazada escondida en celular'     => array( array( $hid( $tpl, 'mobile' ) ), null, false ),
	'uno para celular y otro para lo demás'              => array( array( $hid( $quit, 'mobile' ), $cont( array( $hid( $quit, 'desktop', 'tablet' ) ) ) ), null, true ),
	'escondido en celular, pero sólo sale en computadora' => array( array( $hid( $quit, 'mobile' ) ), $only( 'desktop' ), true ),
	'escondido en celular y sale en celular'             => array( array( $hid( $quit, 'mobile' ) ), $only( 'desktop', 'mobile' ), false ),
	'escondido en un tamaño que el sitio no usa'         => array( array( $hid( $quit, 'widescreen' ) ), null, true ),
) as $what => $case ) check( $case[2] === ( 'pieza' === ( $got = $R::way_out( $shut, array_merge( $case[0], array( $sp( 900 ) ) ), $case[1] ) ) ) && ( $case[2] || '' === $got ), "T35: un cierre $what: " . ( $case[2] ? 'vale' : 'no vale' ) . ", salió «{$got}»" );
check( '' === $R::way_out( $shut + array( 'open_selector' => '.abrir' ), array( $hid( $quit, 'mobile' ) ), $only( 'desktop' ) ), 'T35: si además se abre con un clic en la página, la regla de dispositivos no la frena: cuenta el celular' );
check( 'barra' === $R::way_out( $bar, array_merge( $note, array( $hid( $quit, 'mobile' ) ) ) ), 'T35: una barra baja con su cierre escondido en celular sigue siendo una barra baja' );
$win5 = $make( 'popup', 'Sólo en computadora', array( $hid( $quit, 'mobile' ), $sp( 900 ) ), 'publish', array( 'include/general' ) );
$GLOBALS['meta'][ $win5 ]['_elementor_page_settings'] = $shut;
$GLOBALS['meta'][ $win5 ]['_elementor_popup_display_settings'] = $only( 'desktop' );
$r = $mcp( array( 'action' => 'settings', 'template_id' => $win5, 'rules' => array( 'devices' => array( 'devices' => array( 'desktop', 'mobile' ) ) ) ) );
check( 'no_way_out' === $code_of( $r ) && $only( 'desktop' ) === $GLOBALS['meta'][ $win5 ]['_elementor_popup_display_settings'], 'T35: y dejar que salga también en celular, donde su cierre no se ve, no: ' . $msg( $r ) );

/* ---------------- T36: si no se puede saber, se pregunta (casilla; por MCP, segundo paso) ---------------- */
$ctl  = function ( $type, array $more = array() ) { return $more + array( 'type' => $type, 'tab' => 'settings', 'section' => 'section_x', 'label' => 'Ajuste', 'responsive' => array(), 'is_responsive' => true ); };
$GLOBALS['tb_more'] = array( 'padding' => $ctl( 'dimensions', array( 'size_units' => array( 'px', 'vh' ) ) ), 'vertical_position' => $ctl( 'choose', array( 'default' => 'center', 'options' => array( 'top' => 'x', 'center' => 'x', 'bottom' => 'x' ) ) ), 'horizontal_position' => $ctl( 'choose', array( 'default' => 'center', 'options' => array( 'left' => 'x', 'center' => 'x', 'right' => 'x' ) ) ), 'background_background' => $ctl( 'choose', array( 'options' => array( 'classic' => 'x' ) ) ), 'background_color' => $ctl( 'color' ), 'horizontal_position_mobile' => $ctl( 'choose', array( 'options' => array( 'left' => 'x' ) ) ), 'height_mobile' => $ctl( 'slider', array( 'size_units' => array( 'px', 'vh' ) ) ) );
$may  = $make( 'popup', 'Con foto', array( $h( 'Promo' ), $pic ), 'draft', array( 'include/general' ) );
$GLOBALS['meta'][ $may ]['_elementor_page_settings'] = $dark;
$on   = array( 'action' => 'turn_on', 'template_id' => $may );
$c    = $card_of( $on );
check( $R::UNSURE_ACK === $c['ack'] && $has( $c['text'], 'No pude saber cuánto ocupa la ventana emergente «Con foto» en un celular' ), 'T36: encenderla lleva casilla y dice por qué: ' . t_json( $c ) );
$r    = $mcp( $on );
check( true === ( $r['needs_confirmation'] ?? null ) && 'draft' === $GLOBALS['posts'][ $may ]->post_status, 'T36: por el MCP, segundo paso y nada hecho: ' . t_json( $r ) );
$r    = $mcp( $on + array( 'confirm_code' => $r['confirm_code'] ?? '' ) );
check( ! is_wp_error( $r ) && 'publish' === $GLOBALS['posts'][ $may ]->post_status, 'T36: con el código se enciende: ' . $msg( $r ) );
foreach ( array( 'un color' => array( 'background_background' => 'classic', 'background_color' => '#ffffff' ), 'más angosta' => array( 'width' => $px( 500 ) ), 'su botón' => array( 'close_button' => true ) ) as $what => $set ) {
	$c = $card_of( array( 'action' => 'settings', 'template_id' => $may, 'settings' => $set ) );
	check( '' === $c['ack'] && ! $has( $c['text'], 'No pude' ), "T36: ya encendida y contestada, $what no vuelve a preguntar: " . t_json( $c ) );
}
$c = $card_of( array( 'action' => 'settings', 'template_id' => $may, 'settings' => array( 'padding' => array( 'unit' => 'px', 'top' => '90', 'right' => '0', 'bottom' => '90', 'left' => '0', 'isLinked' => false ) ) ) );
check( '' !== $c['ack'], 'T36: hacerla más alta, sí: ' . t_json( $c ) );
$low2 = $make( 'popup', 'Baja', array( $h( 'Promo' ), $btn ), 'draft', array( 'include/general' ) );
$GLOBALS['meta'][ $low2 ]['_elementor_page_settings'] = $dark;
$c    = $card_of( array( 'action' => 'turn_on', 'template_id' => $low2 ) );
check( '' === $c['ack'] && ! $has( $c['text'], 'No pude' ), 'T36: una baja con fondo, sin preguntas: ' . t_json( $c ) );
$GLOBALS['posts'][ $low2 ]->post_status = 'publish';
// Publicar los cambios de una ya encendida, y sus ajustes a la vista con las herramientas del constructor.
$aut  = $auto( $low2, 1, $dark );
$GLOBALS['meta'][ $aut ]['_elementor_data'] = json_encode( array( $h( 'Promo' ), $pic ) );
$had  = $ran;
$card = Digitalisimo_AI_Assistant_Card::build( array( 'name' => 'elementor/publish-document', 'schema' => array(), 'annotations' => array( 'destructive' => true ) ), array( 'post_id' => $low2 ), 'destructive' );
check( ! empty( $card['ack'] ) && $R::UNSURE_ACK === $card['ack_label'] && $has( $card['text'], 'No pude saber cuánto ocupa la ventana «Baja»' ), 'T36: la tarjeta de publicar una foto en una encendida lleva la casilla: ' . t_json( $card ) );
$sealed = Digitalisimo_AI_Confirm::seal( 'elementor/publish-document', array( 'post_id' => $low2 ), $card );
check( '' !== (string) ( $sealed['server_input']['confirm_bind'] ?? '' ), 'T36: y su huella' );
$r    = $pub( array( 'post_id' => $low2 ) );
check( true === ( $r['needs_confirmation'] ?? null ) && $had === $ran, 'T36: por el MCP, segundo paso sin publicar: ' . t_json( $r ) );
$code = (string) ( $r['confirm_code'] ?? '' );
$GLOBALS['meta'][ $aut ]['_elementor_data'] = json_encode( array( $h( 'Promo' ), $pic, $pic ) );
$r    = $pub( array( 'post_id' => $low2, 'confirm_code' => $code ) );
check( is_wp_error( $r ) && $had === $ran, 'T36: si lo pendiente cambió, ese código ya no vale: ' . $msg( $r ) );
$r    = $pub( array( 'post_id' => $low2 ) );
$r    = $pub( array( 'post_id' => $low2, 'confirm_code' => $r['confirm_code'] ?? '' ) );
check( ! is_wp_error( $r ) && $had + 1 === $ran, 'T36: con el suyo se publica: ' . $msg( $r ) );
$GLOBALS['meta'][ $aut ]['_elementor_data'] = json_encode( array( $h( 'Promo de hoy' ), $btn ) );
$card = Digitalisimo_AI_Assistant_Card::build( array( 'name' => 'elementor/publish-document', 'schema' => array(), 'annotations' => array( 'destructive' => true ) ), array( 'post_id' => $low2 ), 'destructive' );
check( empty( $card['ack'] ) && ! is_wp_error( $pub( array( 'post_id' => $low2 ) ) ) && $had + 2 === $ran, 'T36: un cambio corto se publica sin preguntar: ' . t_json( $card ) );
$GLOBALS['meta'][ $aut ]['_elementor_data'] = json_encode( array( $h( 'Promo' ), $sp( 900 ) ) );
$r    = $pub( array( 'post_id' => $low2 ) );
check( is_wp_error( $r ) && $had + 2 === $ran && $has( $msg( $r ), 'No lo publiqué. Así la ventana «Baja»' ), 'T36: y uno que llena el celular, no: ' . $msg( $r ) );
unset( $GLOBALS['posts'][ $aut ], $GLOBALS['meta'][ $aut ] );
$r    = $page_set( array( 'post_id' => $low2, 'settings' => array( 'custom_css' => 'selector{height:100vh}' ) ) );
check( true === ( $r['needs_confirmation'] ?? null ) && $had + 2 === $ran, 'T36: unos ajustes que no se saben medir, por el MCP: segundo paso: ' . t_json( $r ) );
check( ! is_wp_error( $r = $page_set( array( 'post_id' => $page, 'settings' => array( 'hide_title' => 'yes' ) ) ) ) && empty( $r['needs_confirmation'] ) && $had + 3 === $ran, 'T36: los de una página normal, como siempre: ' . $msg( $r ) );

/* ---------------- T37: a una encendida sin cierre se le puede mover y achicar ---------------- */
$sized = function ( array $was, array $set ) use ( $sin, $shut, $mcp ) {
	$GLOBALS['meta'][ $sin ]['_elementor_page_settings']          = $shut + $was;
	$GLOBALS['meta'][ $sin ]['_elementor_popup_display_settings'] = array( 'triggers' => array( 'click' => 'yes', 'click_times' => 9 ), 'timing' => array() );
	return $mcp( array( 'action' => 'settings', 'template_id' => $sin, 'settings' => $set ) );
};
$side = function ( $n ) { return array( 'unit' => 'px', 'top' => (string) $n, 'right' => (string) $n, 'bottom' => (string) $n, 'left' => (string) $n, 'isLinked' => true ); };
foreach ( array(
	'ponerla abajo'                              => array( array(), array( 'vertical_position' => 'bottom' ), true ),
	'ponerla a un lado en celular'               => array( array(), array( 'horizontal_position_mobile' => 'left' ), true ),
	'hacerla más angosta que la de fábrica'      => array( array(), array( 'width' => $px( 400 ) ), true ),
	'más ancha que la de fábrica'                => array( array(), array( 'width' => $px( 900 ) ), false ),
	'de 100vw a 400 px'                          => array( array( 'width' => $px( 100, 'vw' ) ), array( 'width' => $px( 400 ) ), true ),
	'de 400 px a 100vw'                          => array( array( 'width' => $px( 400 ) ), array( 'width' => $px( 100, 'vw' ) ), false ),
	'de toda la pantalla a su contenido'         => array( array( 'height_type' => 'fit_to_screen' ), array( 'height_type' => 'auto' ), true ),
	'de toda la pantalla a 300 px'               => array( array( 'height_type' => 'fit_to_screen' ), array( 'height_type' => 'custom', 'height' => $px( 300 ) ), true ),
	'de su contenido a 300 px, que no se compara' => array( array(), array( 'height_type' => 'custom', 'height' => $px( 300 ) ), false ),
	'con menos relleno'                          => array( array( 'padding' => $side( 60 ) ), array( 'padding' => $side( 10 ) ), true ),
	'con más relleno'                            => array( array( 'padding' => $side( 10 ) ), array( 'padding' => $side( 60 ) ), false ),
	'más baja, pero más alta en celular'         => array( array( 'height_type' => 'custom', 'height' => $px( 300 ) ), array( 'height' => $px( 200 ), 'height_mobile' => $px( 500 ) ), false ),
) as $what => $case ) {
	$r = $sized( $case[0], $case[1] );
	check( $case[2] === ! is_wp_error( $r ), "T37: una encendida sin cierre, $what: " . ( $case[2] ? 'sí' : 'no' ) . ': ' . $msg( $r ) );
	check( $case[2] || ( $has( $msg( $r ), 'a está encendida sin un cierre que yo reconozca' ) && ! $has( $msg( $r ), 'sí no habría' ) ), "T37: $what: no dice «así no habría» de una que ya estaba así: " . $msg( $r ) );
}

/* ---------------- T38: lo técnico, sólo para el modelo ---------------- */
check( ! preg_match( '/digitalisimo-ia|settings|[{}_]/', $R::SHUT . $R::UNSURE_ACK . $R::unsure( 'la ventana «X»' ) ), 'T38: lo que lee la persona va en llano: ' . $R::SHUT );
$aut = $auto( $low2, 1, $dark );
$GLOBALS['meta'][ $aut ]['_elementor_data'] = json_encode( array( $h( 'Promo' ), $sp( 900 ) ) );
check( $has( $msg( $pub( array( 'post_id' => $low2 ) ) ), 'settings {"close_button": "yes"}' ), 'T38: y al modelo se le dice con qué se arregla' );
check( false !== strpos( mb_substr( $msg( $pub( array( 'post_id' => $low2 ) ) ), 0, 390 ), 'settings {"close_button": "yes"}' ), 'T38: y eso cabe en lo que el chat le pasa (recorta a 400 letras)' );
$c = $card_of( array( 'action' => 'insert', 'template_id' => $make( 'section', 'Muy alta', array( $ed( str_repeat( 'Mucho texto. ', 250 ) ) ), 'publish' ), 'post_id' => $low2, 'place' => array( 'at' => 'end' ) ) );
check( $has( $c['text'], 'así no se podrá publicar' ) && ! preg_match( '/digitalisimo-ia|[{}]/', $c['text'] ), 'T38: la tarjeta de insertar, en llano: ' . $c['text'] );

/* ---------------- T39: por el MCP, quitar un ajuste (null) cuenta como lo que es ---------------- */
// Elements combina lo pedido con lo guardado, le quita los null y lo manda completo: su envoltorio es siempre el de afuera.
$merge_src = (string) file_get_contents( dirname( __DIR__ ) . '/digitalisimo-elements/modules/digitalisimo-mcp/class-settings-merge.php' );
check( false !== strpos( $merge_src, "add_filter( 'wp_register_ability_args', array( __CLASS__, 'wrap_ability' ), PHP_INT_MAX" ) && false !== strpos( $merge_src, 'const POST_FIELDS' ) && false !== strpos( $merge_src, 'const SIDE_KEYS' ), 'T39: lo que se sabe de Elements sigue siendo así' );
class Digi_Merge {
	const POST_FIELDS = array( 'post_title', 'post_status', 'template' );
	const SIDE_KEYS   = array( 'variants' );
	public static function wrap_ability( $args ) {
		$inner = $args['execute_callback'];
		$args['execute_callback'] = function ( $in ) use ( $inner ) {
			$in['settings'] = array_filter( array_merge( (array) get_post_meta( $in['post_id'], '_elementor_page_settings', true ), $in['settings'] ), function ( $one ) { return null !== $one; } );
			return $inner( $in );
		};
		return $args;
	}
}
class_alias( 'Digi_Merge', 'Digitalisimo\\Elements\\Mcp\\Settings_Merge' );
if ( ! function_exists( 'has_filter' ) ) { function has_filter( $hook, $cb = false ) { return in_array( $cb, $GLOBALS['hooks'][ $hook ] ?? array(), true ); } }
add_filter( 'wp_register_ability_args', array( 'Digitalisimo\\Elements\\Mcp\\Settings_Merge', 'wrap_ability' ), PHP_INT_MAX, 2 );
$core_set = function ( $in ) { $GLOBALS['meta'][ $in['post_id'] ]['_elementor_page_settings'] = $in['settings']; return array( 'ok' => true ); };
$merged   = Digi_Merge::wrap_ability( Digitalisimo_AI_Page_Widgets::publish_args( array( 'execute_callback' => $core_set ), 'elementor/update-page-settings' ) )['execute_callback'];
$of       = function ( $id ) { return $GLOBALS['meta'][ $id ]['_elementor_page_settings']; };
$alone    = $make( 'popup', 'Se cierra sola', array( $h( 'Promo' ) ), 'publish', array( 'include/general' ) );
$set39    = array( 'close_button' => '', 'overlay' => 'yes', 'prevent_close_on_background_click' => 'yes', 'prevent_close_on_esc_key' => 'yes', 'height_type' => 'fit_to_screen', 'close_automatically' => 5, 'post_status' => 'publish' );
foreach ( array( 'null' => null, 'vacío' => '', 'cero' => 0 ) as $what => $value ) {
	$GLOBALS['meta'][ $alone ]['_elementor_page_settings'] = $set39;
	$r = $merged( array( 'post_id' => $alone, 'settings' => array( 'close_automatically' => $value ) ) );
	check( is_wp_error( $r ) && $has( $msg( $r ), 'quedaría encendida sin cómo cerrarla' ) && $set39 === $of( $alone ), "T39: quitarle con $what lo único que la cierra, no: " . $msg( $r ) . t_json( $of( $alone ) ) );
}
$r = $merged( array( 'post_id' => $alone, 'settings' => array( 'close_automatically' => null, 'close_button' => 'yes' ) ) );
check( ! is_wp_error( $r ) && array_diff_key( array_merge( $set39, array( 'close_button' => 'yes' ) ), array( 'close_automatically' => 1 ) ) === $of( $alone ), 'T39: con su botón sí, y se guarda todo lo demás: ' . $msg( $r ) . t_json( $of( $alone ) ) );

/* ---------------- T40: esa pregunta cuenta sólo lo que cambia ---------------- */
$five = $make( 'popup', 'Con cinco ajustes', array( $pic ), 'publish', array( 'include/general' ) );
$set40 = array( 'close_button' => '', 'overlay' => 'yes', 'width' => $px( 250 ), 'entrance_animation' => 'fadeIn', 'horizontal_position' => 'center' );
$GLOBALS['meta'][ $five ]['_elementor_page_settings'] = $set40;
$r = $merged( array( 'post_id' => $five, 'settings' => array( 'width' => $px( 700 ) ) ) );
check( true === ( $r['needs_confirmation'] ?? null ) && $set40 === $of( $five ), 'T40: se pregunta y no se hace nada: ' . t_json( $r ) );
check( $has( $r['text'], 'el ancho' ) && ! preg_match( '/otros? \d* ?datos?|\d+ datos/u', $r['text'] ), 'T40: pidiendo un dato, dice uno: ' . $r['text'] );
$r = $merged( array( 'post_id' => $five, 'settings' => array( 'width' => $px( 700 ) ), 'confirm_code' => $r['confirm_code'] ) );
check( ! is_wp_error( $r ) && array_merge( $set40, array( 'width' => $px( 700 ) ) ) === $of( $five ), 'T40: con el código se guarda, con los demás ajustes como estaban: ' . $msg( $r ) . t_json( $of( $five ) ) );

/* ---------------- T41: con su alto o angosta, tampoco se sabe si trae CSS propio o algo que no se conoce ---------------- */
$css  = array( 'custom_css' => 'selector .dialog-message{height:100vh !important;width:100vw !important}' );
$side = $w( 'html', array( 'html' => '<style>.dialog-message{height:100vh !important}</style>' ) );
$wrap = $make( 'section', 'Con estilos', array( $side ), 'publish' );
$own  = array( 'height_type' => 'custom', 'height' => $px( 300 ) );
$thin = array( 'width' => $px( 250 ) );
foreach ( array(
	'con su alto'                                    => array( $own, array( $h( 'Promo' ) ), 'fuera' ),
	'angosta y alta'                                 => array( $thin, array( $sp( 900 ) ), 'fuera' ),
	'con su alto y CSS propio'                       => array( $own + $css, array( $h( 'Promo' ) ), 'quizá' ),
	'angosta y con CSS propio'                       => array( $thin + $css, array( $sp( 900 ) ), 'quizá' ),
	'con su alto y un ajuste que no se conoce'       => array( $own + array( 'algo_de_otro' => 'alto' ), array( $h( 'Promo' ) ), 'quizá' ),
	'angosta y con un ajuste que no se conoce'       => array( $thin + array( 'algo_de_otro' => 'ancho' ), array( $h( 'Promo' ) ), 'quizá' ),
	'con su alto y una pieza que trae estilos'       => array( $own, array( $cont( array( $side ) ) ), 'quizá' ),
	'angosta y una pieza con su CSS'                 => array( $thin, array( $h( 'Promo', $css ) ), 'quizá' ),
	'con su alto y una plantilla que trae estilos'   => array( $own, array( $w( 'template', array( 'template_id' => (string) $wrap ) ) ), 'quizá' ),
	'con su alto y una foto, que se recorre adentro' => array( $own, array( $pic ), 'fuera' ),
) as $what => $case ) check( $case[2] === ( $got = $R::way_out( $case[0] + $dark, $case[1] ) ), "T41: con fondo, $what: «{$case[2]}», salió «{$got}»" );
$own_css = $make( 'popup', 'Con su CSS', array( $h( 'Promo' ) ), 'draft', array( 'include/general' ) );
$GLOBALS['meta'][ $own_css ]['_elementor_page_settings'] = $own + $css + $dark;
$c = $card_of( array( 'action' => 'turn_on', 'template_id' => $own_css ) );
check( $R::UNSURE_ACK === $c['ack'], 'T41: y encenderla pide la casilla: ' . t_json( $c ) );

/* ---------------- T42: la duda nombra la pantalla, y sólo las que el sitio usa ---------------- */
$where = null;
foreach ( array(
	'una foto en todas'          => array( array( 'width' => $px( 100, 'vw' ) ), array( $pic ), null, array( 'mobile', 'tablet', '' ) ),
	'escondida en celular'       => array( array( 'width' => $px( 100, 'vw' ) ), array( $h( 'Promo' ), $hid( $pic, 'mobile' ) ), null, array( 'tablet', '' ) ),
	'que sólo sale en tableta'   => array( array( 'width' => $px( 100, 'vw' ) ), array( $pic ), $only( 'tablet' ), array( 'tablet' ) ),
	'con su botón a la vista'    => array( array( 'width' => $px( 100, 'vw' ) ), array( $pic, $quit ), null, array() ),
) as $what => $case ) {
	$got = $R::way_out( $case[0] + $dark, $case[1], $case[2], $where );
	$where = (array) $where;
	sort( $where );
	sort( $case[3] );
	check( $case[3] === $where && ( $case[3] ? 'quizá' : 'pieza' ) === $got, "T42: $what: " . t_json( array( $got, $where ) ) );
}
check( 'fuera' === ( $got = $R::way_out( array( 'width' => $px( 100, 'vw' ) ) + $dark, array( $h( 'Promo' ), $hid( $pic, 'mobile', 'tablet', 'desktop' ) ), null, $where ) ) && array() === $where, 'T42: un tamaño de pantalla que el sitio no usa no cuenta: ' . t_json( array( $got, $where ) ) );
foreach ( array( array( array( 'tablet' ), 'en una tableta. No tiene' ), array( array( '', 'mobile' ), 'en un celular y en una computadora. No tiene' ), array( array( '', 'tablet', 'mobile' ), 'en un celular, en una tableta y en una computadora. No tiene' ) ) as $case ) check( $has( $R::unsure( 'la ventana «X»', $case[0] ), $case[1] ), 'T42: ' . $R::unsure( 'la ventana «X»', $case[0] ) );
$big = $make( 'popup', 'Sólo en tableta', array( $pic ), 'draft', array( 'include/general' ) );
$GLOBALS['meta'][ $big ]['_elementor_page_settings']          = array( 'width' => $px( 100, 'vw' ) ) + $dark;
$GLOBALS['meta'][ $big ]['_elementor_popup_display_settings'] = $only( 'tablet' );
$c = $card_of( array( 'action' => 'turn_on', 'template_id' => $big ) );
check( '' !== $c['ack'] && $has( $c['text'], 'en una tableta. No tiene' ) && ! $has( $c['text'], 'celular' ) && ! $has( $c['ack'], 'celular' ), 'T42: la tarjeta no habla de un celular donde no sale: ' . t_json( $c ) );
$GLOBALS['posts'][ $big ]->post_status = 'publish';
$r = $merged( array( 'post_id' => $big, 'settings' => array( 'custom_css' => 'selector{color:red}' ) ) );
check( $has( $r['text'] ?? '', 'en una tableta. No tiene' ), 'T42: ni la pregunta al cambiar sus ajustes: ' . t_json( $r ) );

/* ---------------- T43: una encendida que ya estaba en la duda y ocupa más en alguna pantalla ---------------- */
$tall = $w( 'html', array( 'html' => '<div style="height:1500px">Catálogo</div>' ) );
$on43 = function ( array $kids, array $set ) use ( $make, $dark ) {
	$id = $make( 'popup', 'Encendida ' . uniqid(), $kids, 'publish', array( 'include/general' ) );
	$GLOBALS['meta'][ $id ]['_elementor_page_settings'] = $set + $dark;
	return $id;
};
$full = array( 'width' => $px( 100, 'vw' ) );
foreach ( array(
	'con una clase propia, de angosta a todo el ancho' => array( array( $tall ), $thin + array( 'css_classes' => 'aviso' ), $full ),
	'con su propio CSS, de angosta a todo el ancho'    => array( array( $tall ), $thin + array( 'custom_css' => 'selector{border-top:3px solid red}' ), $full ),
	'de 640 a 1600 px, que sólo cambia en computadora' => array( array( $pic ), array( 'width' => $px( 640 ) ), array( 'width' => $px( 1600 ) ) ),
	'más ancha sólo en tableta'                        => array( array( $pic ), array( 'width' => $px( 640 ), 'width_mobile' => $px( 100, 'vw' ) ), array( 'width_tablet' => $px( 100, 'vw' ) ) ),
) as $what => $case ) {
	$id  = $on43( $case[0], $case[1] );
	$was = $of( $id );
	$c   = $card_of( array( 'action' => 'settings', 'template_id' => $id, 'settings' => $case[2] ) );
	check( isset( $case[2]['width_tablet'] ) || $R::UNSURE_ACK === $c['ack'], "T43: $what, por el chat, casilla: " . t_json( $c ) );
	$r = $merged( array( 'post_id' => $id, 'settings' => $case[2] ) );
	check( true === ( $r['needs_confirmation'] ?? null ) && $was === $of( $id ), "T43: $what, por el MCP, pregunta sin escribir: " . t_json( $r ) );
	$GLOBALS['posts'][ $id ]->post_status = 'draft';
}
// Lo que se agrega sólo en tableta y en computadora también es crecer (se mide el árbol, no los ajustes).
$id   = $on43( array( $pic ), $full );
$tree = function ( $n ) use ( $hid, $sp, $pic ) { return array( $pic, $hid( $sp( $n ), 'mobile' ) ); };
check( '' !== $R::doubt( $id, array( 'tree' => $tree( 700 ) ) ), 'T43: 700 px más en tableta y computadora preguntan' );
check( '' === $R::doubt( $id, array( 'tree' => $tree( 20 ) ) ), 'T43: unos renglones más, no' );
check( '' === $R::doubt( $id, array( 'settings' => $thin + $dark ) ), 'T43: más angosta, no' );
$GLOBALS['posts'][ $id ]->post_status = 'draft';
// Si antes sólo había duda en una pantalla y ahora en otra, se pregunta.
$id = $on43( array( $hid( $pic, 'mobile', 'desktop' ), $h( 'Promo' ) ), $full );
check( '' !== $R::doubt( $id, array( 'tree' => array( $hid( $pic, 'mobile' ), $h( 'Promo' ) ) ) ), 'T43: una pantalla nueva en la duda pregunta' );
$GLOBALS['posts'][ $id ]->post_status = 'draft';

/* ---------------- T44: el celular del sitio termina antes: lo de en medio también se mide ---------------- */
$points = function ( $mobile ) { return new class( $mobile ) { private $m; public function __construct( $m ) { $this->m = $m; } public function get_device_min_breakpoint( $on ) { return array( 'mobile' => 320, 'tablet' => $this->m + 1, 'desktop' => 1025 )[ $on ]; } }; };
$mid44  = array( 'width_mobile' => $px( 280 ) ) + $dark;
$had44  = \Elementor\Plugin::$instance->breakpoints ?? null;
foreach ( array( 767 => array( 'fuera', array() ), 480 => array( 'quizá', array( 'tablet' ) ) ) as $point => $want ) {
	\Elementor\Plugin::$instance->breakpoints = $points( $point );
	$got = $R::way_out( $mid44, array( $h( 'Promo' ), $sp( 900 ) ), null, $where );
	check( $want === array( $got, $where ), "T44: con el celular hasta $point px, 640 px de ancho y alta: " . t_json( array( $got, $where ) ) );
	foreach ( array( 'un título' => array( $h( 'Promo' ) ), 'un título y 300 px' => array( $h( 'Promo' ), $sp( 300 ) ) ) as $what => $kids ) check( 'fuera' === $R::way_out( $mid44, $kids ), "T44: con el celular hasta $point px y $what, no pregunta de más" );
}
\Elementor\Plugin::$instance->breakpoints = $points( 480 );
$id = $on43( array( $pic ), array( 'width' => $px( 300 ), 'width_mobile' => $px( 100, 'vw' ) ) );
check( '' !== $R::doubt( $id, array( 'settings' => array( 'width' => $px( 640 ), 'width_mobile' => $px( 100, 'vw' ) ) + $dark ) ), 'T44: de 300 a 640 px, que ahí tapa todo el ancho, pregunta' );
\Elementor\Plugin::$instance->breakpoints = $points( 767 );
check( '' === $R::doubt( $id, array( 'settings' => array( 'width' => $px( 640 ), 'width_mobile' => $px( 100, 'vw' ) ) + $dark ) ), 'T44: con los puntos de fábrica, ese mismo cambio no' );
\Elementor\Plugin::$instance->breakpoints = $had44;
$GLOBALS['posts'][ $id ]->post_status = 'draft';

/* ---------------- T45: lo que sólo pinta la ventana no es una duda ---------------- */
foreach ( array(
	'una foto atrás, oscurecida'      => array( 'overlay_background_background' => 'classic', 'overlay_background_image' => array( 'url' => 'https://x.test/a.jpg' ), 'overlay_background_size' => 'cover', 'overlay_background_opacity' => $px( 0.5 ) ),
	'el color del botón para cerrar'  => array( 'close_button_background_color' => '#000000', 'close_button_hover_background_color' => '#111111' ),
	'un video de fondo'               => array( 'background_background' => 'video', 'background_video_link' => 'https://x.test/a.mp4', 'background_play_on_mobile' => 'yes' ),
	'diapositivas de fondo'           => array( 'background_background' => 'slideshow', 'background_slideshow_gallery' => array( array( 'id' => 5 ) ), 'background_slideshow_loop' => 'yes', 'background_slideshow_slide_duration' => 5000 ),
	'un color de atrás de la paleta'  => array( '__globals__' => array( 'overlay_background_color' => 'globals/colors?id=primary' ) ),
) as $what => $set ) check( 'fuera' === ( $got = $R::way_out( $thin + $set + $dark, array( $h( 'Promo' ) ) ) ), "T45: angosta y con $what, se sabe: «{$got}»" );
check( 'quizá' === $R::way_out( $thin + array( 'padding_de_otro' => 1 ) + $dark, array( $h( 'Promo' ) ) ), 'T45: un ajuste que no se conoce sigue siendo una duda' );

/* ---------------- T46: deshacer para volver a como ya estaba encendida no pide casilla ---------------- */
$id  = $on43( array( $pic ), array( 'height_type' => 'custom', 'height' => $px( 300 ), 'custom_css' => 'selector > p{color:red}' ) );
$was = $of( $id );
$r   = $T::execute( array( 'action' => 'settings', 'template_id' => $id, 'settings' => array( 'height' => $px( 200 ) ) ) );
check( ! is_wp_error( $r ) && $was !== $of( $id ), 'T46: más baja se guarda: ' . $msg( $r ) );
$undo = array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' );
$c    = $card_of( $undo );
check( '' === $c['ack'] && ! $has( $c['text'], 'Ojo' ) && ! $has( $c['text'], 'NO:' ), 'T46: volver a como estaba, sin casilla: ' . t_json( $c ) );
// Si entre tanto cambió lo de adentro, ya no es lo mismo.
$keep = $GLOBALS['meta'][ $id ]['_elementor_data'];
$GLOBALS['meta'][ $id ]['_elementor_data'] = wp_json_encode( array( $h( 'Promo', array( '_css_classes' => 'otra' ) ), $tall, $sp( 900 ) ) );
check( method_exists( $R, 'held' ) && '' !== $R::doubt( $id, array( 'settings' => array( 'width' => $px( 100, 'vw' ) ) + $was ), $R::held( $id ) ), 'T46: lo anotado de una ventana no sirve para otra más grande' );
$GLOBALS['meta'][ $id ]['_elementor_data'] = $keep;
$r = $T::execute( $undo );
check( ! is_wp_error( $r ) && $was === $of( $id ), 'T46: y queda idéntica: ' . $msg( $r ) );
$GLOBALS['posts'][ $id ]->post_status = 'draft';
// Apagarla y volver a encenderla al deshacer: es como estaba. Encenderla de cero, no.
$id = $on43( array( $pic ), $full );
$r  = $T::execute( array( 'action' => 'turn_off', 'template_id' => $id ) );
$c  = $card_of( array( 'action' => 'undo', 'change_id' => $r['change_id'] ?? '' ) );
check( '' === $c['ack'] && ! $has( $c['text'], 'NO:' ), 'T46: deshacer que se apagó la deja como ya estaba, sin casilla: ' . $msg( $r ) . t_json( $c ) );
check( $R::UNSURE_ACK === $card_of( array( 'action' => 'turn_on', 'template_id' => $id ) )['ack'], 'T46: encenderla aparte sí la pide' );

/* ---------------- T47: en una que ya estaba en la duda, cambiar lo que no se sabe medir ---------------- */
$html = function ( $code ) use ( $w ) { return $w( 'html', array( 'html' => $code ) ); };
$foto = function ( array $more = array(), $url = 'https://x.test/a.jpg' ) use ( $w ) { return $w( 'image', array( 'image' => array( 'url' => $url, 'id' => 5 ) ) + $more ); };
$form = function ( array $more, array $labels = array( 'Correo' ), $must = '' ) use ( $w ) {
	return $w( 'form', $more + array( 'form_fields' => array_map( function ( $label, $i ) use ( $must ) { return array( '_id' => 'f' . $i, 'field_type' => 'text', 'field_label' => $label, 'required' => $must ); }, $labels, array_keys( $labels ) ) ) );
};
$rich = function ( $text, $more = '' ) use ( $w ) { return $w( 'text-editor', array( 'editor' => '<p>' . $text . '</p><img src="https://x.test/b.jpg" alt="b">' . $more ) ); };
$atom = function ( $color, $tall, $pad, $text = 'Hola' ) use ( $w ) {
	$size = function ( $n ) { return array( '$$type' => 'size', 'value' => array( 'size' => $n, 'unit' => 'px' ) ); };
	return array( 'styles' => array( 's1' => array( 'id' => 's1', 'label' => 'local', 'type' => 'class', 'variants' => array( array( 'meta' => array( 'breakpoint' => 'desktop' ), 'props' => array( 'color' => array( '$$type' => 'color', 'value' => $color ), 'min-height' => $size( $tall ), 'padding' => array( '$$type' => 'dimensions', 'value' => array( 'block-start' => $size( $pad ) ) ) ) ) ) ) ) ) + $w( 'e-heading', array( 'title' => array( '$$type' => 'html-v3', 'value' => array( 'content' => array( '$$type' => 'string', 'value' => $text ) ) ) ) );
};
foreach ( array(
	// qué cambia => [ piezas y ajustes de antes, de después, ¿pregunta? ]
	'un HTML de 50 a 1500 px'                 => array( array( $html( '<div style="height:50px">Hola</div>' ) ), array(), array( $html( '<div style="height:1500px">Hola</div>' ) ), array(), true ),
	'un <style> que la agranda'               => array( array( $html( '<style>.a{color:red}</style><div class="a">Hola</div>' ) ), array(), array( $html( '<style>.a{color:red;min-height:100vh}</style><div class="a">Hola</div>' ) ), array(), true ),
	'otra foto'                               => array( array( $foto() ), array(), array( $foto( array(), 'https://x.test/alta.jpg' ) ), array(), true ),
	'la foto más ancha'                       => array( array( $foto( array( 'width' => $px( 20, '%' ) ) ) ), array(), array( $foto( array( 'width' => $px( 100, '%' ) ) ) ), array(), true ),
	'su CSS, a 100vh'                         => array( array( $foto() ), array( 'custom_css' => 'selector{color:red}' ), array( $foto() ), array( 'custom_css' => 'selector .dialog-message{height:100vh}' ), true ),
	'con su alto, su CSS a 100vh'             => array( array( $foto() ), $own + array( 'custom_css' => 'selector{color:red}' ), array( $foto() ), $own + array( 'custom_css' => 'selector .dialog-message{height:100vh}' ), true ),
	'con su alto, el CSS de una pieza'        => array( array( $h( 'Promo', array( 'custom_css' => 'selector{color:red}' ) ) ), $own, array( $h( 'Promo', array( 'custom_css' => 'body .dialog-message{height:100vh}' ) ) ), $own, true ),
	'un margen grande en su CSS'              => array( array( $foto() ), array( 'custom_css' => 'selector p{margin:10px}' ), array( $foto() ), array( 'custom_css' => 'selector p{margin:600px 0}' ), true ),
	'mucho más texto en uno con foto'         => array( array( $rich( 'Hola' ) ), array(), array( $rich( str_repeat( 'Mucho texto ', 40 ) ) ), array(), true ),
	'la misma foto otra vez'                  => array( array( $foto() ), array(), array( $foto(), $foto() ), array(), true ),
	'una foto con un margen de 500 px'        => array( array( $foto() ), array(), array( $foto( array( '_margin' => array( 'unit' => 'px', 'top' => '500' ) ) ) ), array(), true ),
	'una pieza del editor nuevo, más alta'    => array( array( $atom( '#111111', 50, 10 ) ), array(), array( $atom( '#111111', 1500, 10 ) ), array(), true ),
	// Una medida no es un texto, aunque lleve espacios (estos fallan con 1a6bfea3).
	'las clases de la ventana'                => array( array( $h( 'x' ) ), array( 'classes' => 'a chica' ), array( $h( 'x' ) ), array( 'classes' => 'a grande' ), true ),
	'las clases de una pieza'                 => array( array( $foto( array( '_css_classes' => 'a chica' ) ) ), array(), array( $foto( array( '_css_classes' => 'a grande' ) ) ), array(), true ),
	'las clases de un contenedor'             => array( array( $w( 'html', array( 'html' => '<b>x</b>', 'css_classes' => 'a chica' ) ) ), array(), array( $w( 'html', array( 'html' => '<b>x</b>', 'css_classes' => 'a grande' ) ) ), array(), true ),
	'una medida con var()'                    => array( array( $foto( array( 'alto_raro' => 'var(--a, 10px)' ) ) ), array(), array( $foto( array( 'alto_raro' => 'var(--a, 900px)' ) ) ), array(), true ),
	'una medida con !important'               => array( array( $foto( array( 'alto_raro' => '10px !important' ) ) ), array(), array( $foto( array( 'alto_raro' => '900px !important' ) ) ), array(), true ),
	'las columnas de una cuadrícula'          => array( array( $foto( array( 'columnas' => '1fr 1fr' ) ) ), array(), array( $foto( array( 'columnas' => 'repeat(2, 900px)' ) ) ), array(), true ),
	'y con nombres'                           => array( array( $foto( array( 'columnas' => '[uno] 10px [dos]' ) ) ), array(), array( $foto( array( 'columnas' => '[uno] 900px [dos]' ) ) ), array(), true ),
	'el tamaño de algo que se llama como un texto' => array( array( $foto( array( 'placeholder' => array( 'unit' => 'custom', 'size' => 'var(--a, 10px)' ) ) ) ), array(), array( $foto( array( 'placeholder' => array( 'unit' => 'custom', 'size' => 'var(--a, 900px)' ) ) ) ), array(), true ),
	'otro campo en el formulario'             => array( array( $form( array() ) ), array(), array( $form( array(), array( 'Correo', 'Mensaje' ) ) ), array(), true ),
	// Lo que hace un formulario o un enlace, y cómo se llaman sus campos, no lo agranda.
	'a dónde llega el formulario'             => array( array( $form( array( 'email_to' => 'a@x.test', 'submit_actions' => array( 'email' ), 'form_name' => 'Uno' ) ) ), array(), array( $form( array( 'email_to' => 'b@x.test', 'email_subject' => 'Te escribieron hoy', 'submit_actions' => array( 'email', 'redirect' ), 'redirect_to' => 'https://x.test/gracias', 'form_name' => 'Dos' ) ) ), array(), false ),
	'el nombre de un campo, y que sea obligatorio' => array( array( $form( array() ) ), array(), array( $form( array(), array( 'Teléfono' ), 'true' ) ), array(), false ),
	'a dónde lleva la foto'                   => array( array( $foto( array( 'link_to' => 'none' ) ) ), array(), array( $foto( array( 'link_to' => 'custom', 'link' => array( 'url' => 'https://x.test/c' ) ) ) ), array(), false ),
	'las mismas clases con otro espacio'      => array( array( $h( 'x' ) ), array( 'classes' => 'a  chica' ), array( $h( 'x' ) ), array( 'classes' => 'a chica ' ), false ),
	// Lo que no cambia si cabe.
	'un color en el HTML'                     => array( array( $html( '<div style="height:50px;color:red">Hola</div>' ) ), array(), array( $html( '<div style="height:50px;color:#00f;background:#fff">Hola</div>' ) ), array(), false ),
	'unas palabras del HTML'                  => array( array( $html( '<div style="height:50px">Hola <b>a todos</b></div>' ) ), array(), array( $html( '<div style="height:50px">Hola a todos, <a href="https://x.test/c">entren aquí</a></div>' ) ), array(), false ),
	'un color en su CSS'                      => array( array( $foto() ), array( 'custom_css' => 'selector{color:red}' ), array( $foto() ), array( 'custom_css' => "selector{color:#0000ff}\n/* azul */ selector a{text-decoration:none}" ), false ),
	'un margen chico en su CSS'               => array( array( $foto() ), array( 'custom_css' => 'selector p{margin:10px 0}' ), array( $foto() ), array( 'custom_css' => 'selector p{margin:12px 4px}' ), false ),
	'un margen chico de la foto'              => array( array( $foto() ), array(), array( $foto( array( '_margin' => array( 'unit' => 'px', 'top' => '12', 'bottom' => '12' ) ) ) ), array(), false ),
	'el enlace y el texto de la foto'         => array( array( $foto( array( 'caption' => 'Uno' ) ) ), array(), array( $foto( array( 'caption' => 'Dos de hoy', 'link' => array( 'url' => 'https://x.test/c' ), 'align' => 'center' ) ) ), array(), false ),
	'unas palabras en uno con foto'           => array( array( $rich( 'Hola' ) ), array(), array( $rich( 'Hola a todos', '<p>Hoy</p>' ) ), array(), false ),
	'el color y el texto de una pieza del editor nuevo' => array( array( $atom( '#111111', 50, 10 ) ), array(), array( $atom( '#222222', 50, 14, 'Hola a todos' ) ), array(), false ),
	'otra pieza que sí se sabe medir'         => array( array( $foto(), $h( 'Uno' ) ), array(), array( $foto(), $h( 'Dos' ) ), array(), false ),
) as $what => $case ) {
	$id = $on43( $case[0], $full + $case[1] );
	check( 'quizá' === $R::way_out( $full + $case[1] + $dark, $case[0] ) || isset( $case[1]['height'] ), "T47: $what: ya estaba en la duda" );
	$got = $R::doubt( $id, array( 'tree' => $case[2], 'settings' => $full + $case[3] + $dark ) );
	check( $case[4] === ( '' !== $got ), "T47: $what: " . ( $case[4] ? 'pregunta' : 'no pregunta' ) . ": «{$got}»" );
	$GLOBALS['posts'][ $id ]->post_status = 'draft';
}
// Por el MCP y al publicar lo pendiente.
$id  = $on43( array( $foto() ), $full + array( 'custom_css' => 'selector{color:red}' ) );
$was = $of( $id );
$r   = $merged( array( 'post_id' => $id, 'settings' => array( 'custom_css' => 'selector .dialog-message{height:100vh}' ) ) );
check( true === ( $r['needs_confirmation'] ?? null ) && $was === $of( $id ), 'T47: por el MCP, su CSS a 100vh pregunta sin escribir: ' . t_json( $r ) );
$r   = $merged( array( 'post_id' => $id, 'settings' => array( 'custom_css' => 'selector{color:blue}' ) ) );
check( empty( $r['needs_confirmation'] ) && 'selector{color:blue}' === ( $of( $id )['custom_css'] ?? '' ), 'T47: otro color se guarda en una llamada: ' . $msg( $r ) . t_json( $r ) );
$GLOBALS['posts'][ $id ]->post_status = 'draft';

/* ---------------- T48: cada tamaño se mide desde donde empieza en este sitio ---------------- */
$from  = function ( array $mins ) { return new class( $mins ) { private $m; public function __construct( $m ) { $this->m = $m; } public function get_device_min_breakpoint( $on ) { return $this->m[ $on ] ?? 0; } public function get_active_breakpoints() { return array_diff_key( $this->m, array( 'desktop' => 1 ) ); } }; };
$views = new ReflectionMethod( 'Digitalisimo_AI_Popup_Bar', 'views' );
$views->setAccessible( true );
$only48 = function ( $on ) use ( $views ) { return array_column( $views->invoke( null, $on ), 0 ); };
foreach ( array(
	'de fábrica'                              => array( array( 'mobile' => 320, 'tablet' => 768, 'desktop' => 1025 ), array( 'mobile' => array( 360, 430 ), 'tablet' => array( 768, 1024 ), '' => array( 1025, 1920 ) ) ),
	'celular hasta 480'                       => array( array( 'mobile' => 320, 'tablet' => 481, 'desktop' => 1025 ), array( 'tablet' => array( 481, 768, 1024 ) ) ),
	'tableta desde 901 y computadora desde 1201' => array( array( 'mobile' => 320, 'tablet' => 901, 'desktop' => 1201 ), array( 'tablet' => array( 901, 1024 ), '' => array( 1201, 1920 ) ) ),
) as $what => $case ) {
	\Elementor\Plugin::$instance->breakpoints = $from( $case[0] );
	foreach ( $case[1] as $on => $want ) check( $want === $only48( $on ), "T48: $what, «{$on}» se mide en " . t_json( $want ) . ': ' . t_json( $only48( $on ) ) );
}
// Con pantallas adicionales: la «celular grande» empieza donde termina el celular del sitio, y la muy ancha donde él diga.
$known48 = property_exists( 'Digitalisimo_AI_Widget_Schema', 'screens' ) ? new ReflectionProperty( 'Digitalisimo_AI_Widget_Schema', 'screens' ) : null;
if ( $known48 ) {
	$known48->setAccessible( true );
	$known48->setValue( null, null );
}
\Elementor\Plugin::$instance->breakpoints = $from( array( 'mobile' => 320, 'mobile_extra' => 768, 'tablet' => 881, 'desktop' => 1025, 'widescreen' => 2400 ) );
check( array( 768, 880 ) === $only48( 'mobile_extra' ) && array( 2400 ) === $only48( 'widescreen' ), 'T48: celular grande desde 768 y muy ancha desde 2400: ' . t_json( array( $only48( 'mobile_extra' ), $only48( 'widescreen' ) ) ) );
$wide48 = array( 'width' => $px( 2000 ), 'width_laptop' => $px( 300 ), 'width_tablet' => $px( 680 ), 'width_mobile_extra' => $px( 680 ), 'width_mobile' => $px( 250 ) ) + $dark;
foreach ( array( 'mobile_extra', 'widescreen' ) as $on ) check( 'fuera' === ( $got = $R::way_out( $wide48, array( $foto() ), $only( $on ) ) ), "T48: con esas pantallas, una que deja lugar a los lados no es una duda ({$on}): «{$got}»" );
if ( $known48 ) {
	$known48->setValue( null, null );
	\Elementor\Plugin::$instance->breakpoints = $had44;
	Digitalisimo_AI_Widget_Schema::has_screen( 'mobile' );
}
// 800 px de ancho con la computadora desde 1201: sobra lugar a los lados, aunque en 1025 px también.
\Elementor\Plugin::$instance->breakpoints = $from( array( 'mobile' => 320, 'tablet' => 901, 'desktop' => 1201 ) );
check( 'fuera' === ( $got = $R::way_out( array( 'width' => $px( 800 ), 'width_mobile' => $px( 250 ) ) + $dark, array( $h( 'Promo' ), $sp( 900 ) ), $only( 'tablet' ) ) ), "T48: 800 px en una tableta que empieza en 901 no es una duda: «{$got}»" );
\Elementor\Plugin::$instance->breakpoints = $had44;

/* ---------------- T49: los rellenos de los lados también ocupan ---------------- */
$sides = function ( $n, $unit = 'px' ) { return array( 'unit' => $unit, 'top' => '0', 'right' => (string) $n, 'bottom' => '0', 'left' => (string) $n ); };
foreach ( array(
	'250 px con 170 de relleno'      => array( array( 'padding' => $sides( 170 ) ), false ),
	'250 px con 20 de relleno'       => array( array( 'padding' => $sides( 20 ) ), true ),
	'250 px con 170 sólo en celular' => array( array( 'padding_mobile' => $sides( 170 ) ), false ),
	'250 px con 45vw de relleno'     => array( array( 'padding' => $sides( 45, 'vw' ) ), false ),
	'250 px y un relleno a la medida' => array( array( 'padding' => $sides( 'calc(50vw - 9px)', 'custom' ) ), false ),
	'250 px con 170 de margen'       => array( array( 'margin' => $sides( 170 ) ), true ),
) as $what => $case ) {
	$got = $R::way_out( $thin + $case[0] + $dark, array( $h( 'Promo' ), $sp( 900 ) ) );
	check( $case[1] === ( 'fuera' === $got ), "T49: $what y alta: " . ( $case[1] ? 'queda dónde tocar' : 'no se da por hecho' ) . ": «{$got}»" );
}
$id = $on43( array( $foto() ), $thin );
check( '' !== $R::doubt( $id, array( 'settings' => $thin + array( 'padding' => $sides( 170 ) ) + $dark ) ), 'T49: ponerle 170 px de relleno a una angosta con foto pregunta' );
check( '' === $R::doubt( $id, array( 'settings' => $thin + array( 'padding' => $sides( 15 ) ) + $dark ) ), 'T49: y 15 px, no' );
$GLOBALS['posts'][ $id ]->post_status = 'draft';

echo "OK: $checks comprobaciones\n";
