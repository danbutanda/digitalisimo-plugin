<?php
/**
 * IA Tools · el Asistente crea y edita páginas, entradas y otros contenidos sin el constructor
 * (`digitalisimo-ia/content-edit`; mandato del dueño del 2026-12-27, D-0072). Sin WordPress y con el modelo simulado:
 *   E1  viaja a pedido (grupo `contenido`), no en cada petición; el MCP del sitio la ofrece; sus errores son «no se hizo»;
 *   E2  get y options sólo leen;
 *   E3  update: la tarjeta sale de la diferencia real, nada antes del «Sí», y deshacer deja todo idéntico;
 *   E4  lo igual a lo de hoy no cambia nada (sin tarjeta); con algo igual y algo distinto, la tarjeta nombra sólo lo distinto;
 *   E5  claves y valores que no se conocen se rechazan diciendo lo que vale, sin escribir;
 *   E6  contenido: antes y después resumidos alrededor de lo que cambia; una página del constructor no se toca; una de
 *       bloques no se pasa a texto suelto; el marcado de bloques incompleto se rechaza;
 *   E7  lo que WordPress le quitaría al guardar (código que el usuario no puede publicar) aborta sin escribir, también
 *       cuando ya estaba en el contenido y sólo se cambia el título;
 *   E8  la tarjeta va sellada: si el contenido cambió entre la tarjeta y el «Sí», no se escribe; deshacer se niega si
 *       alguien cambió después;
 *   E9  dirección ocupada, fecha a futuro de algo publicado y fijar en portada sin permiso: no;
 *   E10 create: borrador con tarjeta; un título que ya existe no se duplica; deshacer lo borra si nadie lo tocó;
 *   E11 duplicate: copia en borrador con sus datos (sin candados ni lo que el constructor recalcula); productos no;
 *   E12 campos personalizados: leer (sin internos ni claves), crear, cambiar, borrar y deshacer; internos y claves, nunca;
 *   E13 sin permiso: ni tarjeta ni cambio.
 * Falla con el código de 91306381 (la herramienta no existe). Uso: php tests/ia-assistant-contenido-editar.php
 */
$tool = 'content-tool';
require __DIR__ . '/ia-assistant-agent/cambios.php';
require __DIR__ . '/ia-assistant-agent/bloques.php';
if ( file_exists( $root . 'class-digitalisimo-ai-content-edit.php' ) ) require_once $root . 'class-digitalisimo-ai-content-edit.php';

function wp_update_post( $data, $err = false ) {
	$id = (int) $data['ID'];
	if ( ! isset( $GLOBALS['posts'][ $id ] ) || ! empty( $GLOBALS['fail_save'] ) ) return $err ? new WP_Error( 'db', 'No.' ) : 0;
	$p = $GLOBALS['posts'][ $id ];
	foreach ( $data as $k => $v ) if ( ! in_array( $k, array( 'ID', 'edit_date' ), true ) ) $p->$k = is_string( $v ) ? wp_unslash( $v ) : $v;
	// Como el núcleo: al guardar, todo el contenido vuelve a pasar por los filtros del usuario de ahora.
	foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $col ) $p->$col = wp_unslash( sanitize_post_field( $col, wp_slash( (string) $p->$col ), $id, 'db' ) );
	$GLOBALS['updated_posts'][] = $data;
	return $id;
}
function sanitize_post_field( $field, $value, $id, $context ) { return current_user_can( 'unfiltered_html' ) ? $value : preg_replace( array( '#<script\b.*?</script>#is', '#<[a-z0-9]+[.@][^>]*>#i' ), '', (string) $value ); }
function wp_unique_post_slug( $slug, $id, $status, $type, $parent ) { foreach ( $GLOBALS['posts'] as $p ) if ( (int) $p->ID !== (int) $id && $p->post_type === $type && ( $p->post_name ?? '' ) === $slug ) return $slug . '-2'; return $slug; }
function add_post_meta( $id, $k, $v ) { $GLOBALS['meta'][ $id ][ $k ] = wp_unslash( $v ); return true; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; }
function is_protected_meta( $k, $type = '' ) { return '_' === substr( (string) $k, 0, 1 ); }
function maybe_unserialize( $v ) { return $v; }
function post_type_supports( $type, $what ) { return 'post' === $type || ( 'page' === $type && 'revisions' === $what ); }
function get_theme_support( $what ) { return 'post-formats' === $what ? array( array( 'gallery', 'video' ) ) : false; }
function get_post_format_slugs() { return array( 'standard' => 'standard', 'aside' => 'aside', 'gallery' => 'gallery', 'video' => 'video' ); }
function get_post_format_string( $slug ) { return array( 'standard' => 'Estándar', 'gallery' => 'Galería', 'video' => 'Video' )[ $slug ] ?? ''; }
function get_post_format( $id ) { return $GLOBALS['formats'][ $id ] ?? false; }
function set_post_format( $id, $format ) { if ( '' === $format ) unset( $GLOBALS['formats'][ $id ] ); else $GLOBALS['formats'][ $id ] = $format; }
function is_sticky( $id ) { return in_array( (int) $id, $GLOBALS['sticky'] ?? array(), true ); }
function stick_post( $id ) { $GLOBALS['sticky'][] = (int) $id; }
function unstick_post( $id ) { $GLOBALS['sticky'] = array_values( array_diff( $GLOBALS['sticky'] ?? array(), array( (int) $id ) ) ); }
function get_gmt_from_date( $date ) { return $date; }
function wp_save_post_revision( $id ) { $GLOBALS['revisions'][] = array( (int) $id, $GLOBALS['posts'][ $id ]->post_content ); return 900 + count( $GLOBALS['revisions'] ); }
function get_object_taxonomies( $type ) { return 'post' === $type ? array( 'category' ) : array(); }
function wp_get_object_terms( $id, $tax, $args = array() ) { return $GLOBALS['rel'][ (int) $id ][ $tax ] ?? array(); }
function wp_set_object_terms( $id, $terms, $tax ) { $GLOBALS['rel'][ (int) $id ][ $tax ] = $terms; return $terms; }
function shortcode_exists( $tag ) { return in_array( $tag, $GLOBALS['shortcodes'] ?? array(), true ); }
function wp_trash_post( $id ) { $GLOBALS['posts'][ $id ]->post_status = 'trash'; return $GLOBALS['posts'][ $id ]; }
function get_edit_post_link( $id, $context = '' ) { return 'https://sitio.test/wp-admin/post.php?post=' . (int) $id . '&action=edit'; }

$GLOBALS['users'][1]['caps'] = array_merge( $GLOBALS['users'][1]['caps'], array( 'edit_pages', 'publish_posts', 'edit_others_posts', 'unfiltered_html', 'edit_post_meta', 'add_post_meta', 'delete_post_meta' ) );
$GLOBALS['users'][2]['caps'] = array_merge( $GLOBALS['users'][2]['caps'], array( 'edit_post_meta', 'add_post_meta', 'delete_post_meta' ) );
$mk = function ( array $d ) { return wp_insert_post( array_merge( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '', 'post_name' => '', 'post_date' => '2026-03-05 10:30:45', 'comment_status' => 'closed', 'ping_status' => 'closed', 'menu_order' => 0, 'post_parent' => 0, 'post_author' => 1 ), $d ) ); };
$nos   = $mk( array( 'post_title' => 'Nosotros', 'post_name' => 'nosotros', 'post_content' => '<p>Somos una ferretería de barrio. Abrimos de lunes a viernes. Te esperamos.</p>', 'post_excerpt' => 'Quiénes somos.' ) );
$cont  = $mk( array( 'post_title' => 'Contacto', 'post_name' => 'contacto', 'post_content' => '<p>Escríbenos.</p>' ) );
$serv  = $mk( array( 'post_title' => 'Servicios', 'post_name' => 'servicios', 'post_content' => "<!-- wp:paragraph -->\n<p>Afilamos cuchillos.</p>\n<!-- /wp:paragraph -->" ) );
$land  = $mk( array( 'post_title' => 'Promoción', 'post_name' => 'promocion', 'post_content' => '<p>Vieja.</p>' ) );
$nota  = $mk( array( 'post_type' => 'post', 'post_title' => 'Cómo elegir un taladro', 'post_name' => 'como-elegir-un-taladro', 'post_content' => '<p>Mira la potencia.</p>', 'comment_status' => 'open' ) );
$prod  = $mk( array( 'post_type' => 'product', 'post_title' => 'Martillo', 'post_name' => 'martillo' ) );
$GLOBALS['meta'][ $land ]['_elementor_edit_mode'] = 'builder';
$GLOBALS['meta'][ $nos ] = array( 'color_de_fondo' => 'azul', '_edit_lock' => '123:1', '_wp_page_template' => 'default', 'api_token' => 'no-debe-verse', 'horario' => array( 'lunes' => 'nueve' ), 'clave_api_pagos' => 'no-debe-verse-dos', 'ContraseñaDelPortal' => 'no-debe-verse-tres', 'mapa' => 'Zx9' . str_repeat( 'k4Tq', 9 ) );
Digitalisimo_AI_Assistant_Ability::register();
$NAME = 'digitalisimo-ia-content-edit';
$AB   = 'digitalisimo-ia/content-edit';
$T    = 'Digitalisimo_AI_Assistant_Tools';
$P    = function ( $id ) { return $GLOBALS['posts'][ $id ]; };
$fail = function ( array $ev ) { return ! t_card( $ev ) && 'ok' !== ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ); };
$said = function () { return t_json( t_sent() ); };
$go   = function ( array $input ) use ( $NAME ) { $ev = t_ask( $NAME, $input ); return t_card( $ev ) ? t_yes( $ev ) : array(); };

/* ---------------- E1 ---------------- */
$catalog = $T::catalog();
check( isset( $catalog[ $AB ] ) && ! isset( $T::offered( $catalog )[ $AB ] ) && isset( $T::offered( $catalog, array( 'contenido' ) )[ $AB ] ), 'E1: existe y viaja sólo a pedido, en el grupo «contenido»' );
check( 'contenido' === $T::group_of( $AB ) && '' === $T::group_of( 'digitalisimo-ia/classic-content' ) && '' === $T::group_of( 'digitalisimo-ia/post-manage' ), 'E1: el grupo es sólo de las herramientas de contenido nuevas' );
check( in_array( $AB, Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'E1: el MCP del sitio la ofrece' );
$def = $T::more_tool_definition( $T::catalog_groups( $catalog ) );
check( false !== strpos( $def['description'], 'contenido: páginas y entradas sin el constructor' ) && in_array( 'contenido', $def['schema']['properties']['grupos']['items']['enum'], true ), 'E1: el catálogo fijo dice en una línea qué hay en «contenido»' );
foreach ( array( 'duplica la página de servicios' => true, 'agrega un campo personalizado' => true, '¿qué imágenes de la biblioteca están sin usar?' => true, 'quita el segundo bloque' => true, 'cambia el título de la página de inicio' => false, 'hola' => false ) as $text => $want ) {
	check( $want === in_array( 'contenido', $T::asked_groups( $text ), true ), 'E1: «' . $text . '» ' . ( $want ? 'trae' : 'no trae' ) . ' el grupo' );
}
$err = Digitalisimo_AI_Content_Edit::plan( array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'color' => 'rojo' ) ) );
check( is_wp_error( $err ) && $T::not_applied( $err ), 'E1: un rechazo es un «no se hizo» para el Asistente (' . ( is_wp_error( $err ) ? $err->get_error_code() : '' ) . ')' );

/* ---------------- E2 ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'get', 'post' => 'nosotros', 'include' => array( 'content', 'fields' ) ), '¿cómo está la página Nosotros?' );
$data = t_sent()['datos'] ?? array();
check( ! t_card( $ev ) && $nos === ( $data['post_id'] ?? 0 ) && 'publicada' === ( $data['estado'] ?? '' ) && 'clásico' === ( $data['editor'] ?? '' ) && 'cerrados' === ( $data['comentarios'] ?? '' ) && false !== strpos( $data['contenido'] ?? '', 'ferretería' ), 'E2: get sin tarjeta, con sus datos y su contenido: ' . t_json( $data ) );
check( array( array( 'campo' => 'color_de_fondo', 'valor' => 'azul' ), array( 'campo' => 'horario', 'valor' => '(dato con varias partes, de otro complemento)' ) ) === ( $data['campos'] ?? null ) && false === strpos( $said(), 'no-debe-verse' ) && false === strpos( $said(), '_edit_lock' ) && 0 === strpos( $data['campos_internos'] ?? '', '6 más' ), 'E2: los campos personalizados, sin los internos ni los que guardan claves: ' . t_json( $data['campos'] ?? null ) );
$ev   = t_ask( $NAME, array( 'action' => 'options' ), '¿qué puedes cambiar?' );
$data = t_sent()['datos'] ?? array();
check( ! t_card( $ev ) && isset( $data['set']['slug'], $data['en_otra'] ) && false !== strpos( $data['set']['format'], 'gallery' ) && false === strpos( $data['set']['format'], 'aside' ), 'E2: options dice qué vale en este sitio' );
$ev = t_ask( $NAME, array( 'action' => 'get', 'post' => 'no existe' ) );
check( $fail( $ev ) && false !== strpos( $said(), 'No encontré' ), 'E2: lo que no existe se dice' );

/* ---------------- E3: cambiar título y resumen ---------------- */
$before = clone $P( $nos );
$ev     = t_ask( $NAME, array( 'action' => 'update', 'post' => 'Nosotros', 'set' => array( 'title' => 'Quiénes somos', 'excerpt' => 'La ferretería del barrio.' ) ), 'cámbiale el título' );
$card   = t_card( $ev );
check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'E3: va a la tarjeta, sin casilla y con deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Voy a cambiar la página «Nosotros»: su título será «Quiénes somos» y su resumen será «La ferretería del barrio.». Está publicada: el cambio se verá enseguida. Se guarda cómo estaba.' === $card['text'] && t_plain( $card['text'] ), 'E3: la tarjeta en llano: ' . ( $card['text'] ?? '' ) );
check( $before == $P( $nos ), 'E3: antes de «Sí» no cambia nada' );
$done = t_yes( $ev );
check( 'ok' === ( $done['status'] ?? '' ) && 'Quiénes somos' === $P( $nos )->post_title && 'La ferretería del barrio.' === $P( $nos )->post_excerpt && $before->post_content === $P( $nos )->post_content && 'nosotros' === $P( $nos )->post_name, 'E3: con «Sí» cambia sólo eso: ' . t_json( $done ) );
$sent = t_sent()['datos'] ?? array();
check( ! empty( $sent['change_id'] ) && array( 'title', 'excerpt' ) === ( $sent['cambiado'] ?? null ) && false !== strpos( $sent['nota'] ?? '', 'historial de WordPress' ) && array( array( $nos, $before->post_content ) ) === $GLOBALS['revisions'], 'E3: devuelve el cambio y guarda una versión de WordPress de cómo estaba' );
$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $sent['change_id'] ), 'deshazlo' );
$card = t_card( $ev );
check( $card && 'Voy a dejar la página «Quiénes somos» como estaba antes de mi cambio. Se verá enseguida en tu sitio.' === $card['text'], 'E3: la tarjeta de deshacer: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
$after = clone $P( $nos );
unset( $before->post_modified_gmt, $after->post_modified_gmt );
check( $before == $after, 'E3: deshacer deja todo idéntico' );
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $sent['change_id'] ) );
check( $fail( $ev ) && false !== strpos( $said(), 'ya se deshizo' ), 'E3: no se deshace dos veces' );

/* ---------------- E4: lo igual no cambia nada ---------------- */
$writes = count( $GLOBALS['updated_posts'] );
$ev     = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'title' => 'Nosotros', 'comments' => false, 'date' => '2026-03-05 10:30', 'order' => 0 ) ) );
$tool   = t_of( $ev, 'tool' )[0]['message'] ?? array();
check( ! t_card( $ev ) && 'ok' === ( $tool['status'] ?? '' ) && 'read' === ( $tool['kind'] ?? '' ) && true === ( t_sent()['datos']['sin_cambios'] ?? null ) && $writes === count( $GLOBALS['updated_posts'] ), 'E4: lo igual a lo de hoy responde «sin cambios», sin tarjeta y sin escribir: ' . $said() );
$ev   = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'title' => 'Nosotros', 'comments' => true, 'order' => 0 ) ) );
$card = t_card( $ev );
check( $card && 'Voy a cambiar la página «Nosotros»: se abren sus comentarios. Está publicada: el cambio se verá enseguida. Se guarda cómo estaba.' === $card['text'], 'E4: la tarjeta nombra sólo lo que de verdad cambia: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( 'open' === $P( $nos )->comment_status && 'Nosotros' === $P( $nos )->post_title, 'E4: y sólo eso se escribe' );
check( array( 'comment_status' ) === array_values( array_diff( array_keys( end( $GLOBALS['updated_posts'] ) ), array( 'ID' ) ) ), 'E4: a WordPress sólo se le manda lo que cambia: ' . t_json( array_keys( end( $GLOBALS['updated_posts'] ) ) ) );

/* ---------------- E5: lo que no se conoce ---------------- */
$writes = count( $GLOBALS['updated_posts'] );
foreach ( array(
	'una clave de set que no existe'  => array( array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'title' => 'Otra', 'author' => 'Ana' ) ), 'Vale: title, content, excerpt, slug, date, comments, pings, format, sticky y order' ),
	'una clave de la llamada'         => array( array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'title' => 'Otra' ), 'status' => 'draft' ), 'Vale: post, post_id, post_type y set' ),
	'un valor que no es sí o no'      => array( array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'comments' => 'tal vez' ) ), 'vale true o false' ),
	'un formato que el tema no tiene' => array( array( 'action' => 'update', 'post_id' => $nota, 'set' => array( 'format' => 'aside' ) ), 'Vale: standard, gallery o video' ),
	'un formato en una página'        => array( array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'format' => 'gallery' ) ), 'no tiene formatos' ),
	'una fecha mal escrita'           => array( array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'date' => 'mañana' ) ), 'AAAA-MM-DD HH:MM' ),
	'un orden que no es número'       => array( array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'order' => 'primero' ) ), 'número entero' ),
	'un título vacío'                 => array( array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'title' => '  ' ) ), 'no puede quedar vacío' ),
	'set vacío'                       => array( array( 'action' => 'update', 'post_id' => $nos, 'set' => array() ), 'Falta qué se pone o se cambia' ),
	'include desconocido'             => array( array( 'action' => 'get', 'post_id' => $nos, 'include' => array( 'todo' ) ), 'vale content o fields' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( $fail( $ev ) && false !== strpos( $said(), $case[1] ), 'E5: ' . $what . ' se rechaza diciendo lo que vale: ' . $said() );
}
check( $writes === count( $GLOBALS['updated_posts'] ) && 'Nosotros' === $P( $nos )->post_title, 'E5: y nada se escribió' );

/* ---------------- E6: el contenido ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'content' => '<p>Somos una ferretería de barrio. Abrimos todos los días. Te esperamos.</p>' ) ), 'ahora abrimos diario' );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'en su contenido, donde hoy dice «de lunes a viernes.» dirá «todos los días.»' ), 'E6: la tarjeta resume el antes y el después alrededor de lo que cambia: ' . ( $card['text'] ?? '' ) );
t_yes( $ev );
check( false !== strpos( $P( $nos )->post_content, 'todos los días' ), 'E6: y se guarda' );
$ev   = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'content' => '<p>Somos una <strong>ferretería</strong> de barrio. Abrimos todos los días. Te esperamos.</p>' ) ) );
check( t_card( $ev ) && false !== strpos( t_card( $ev )['text'], 'cambia el formato de su contenido' ), 'E6: si sólo cambian las marcas, lo dice: ' . ( t_card( $ev )['text'] ?? '' ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $land, 'set' => array( 'content' => '<p>Nueva.</p>' ) ) );
check( $fail( $ev ) && false !== strpos( $said(), 'constructor de páginas' ) && '<p>Vieja.</p>' === $P( $land )->post_content, 'E6: el contenido de una página del constructor no se toca por aquí: ' . $said() );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $land, 'set' => array( 'title' => 'Promoción de verano' ) ) );
check( t_card( $ev ) && false !== strpos( t_card( $ev )['text'], 'su título será «Promoción de verano»' ), 'E6: pero su título sí' );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $serv, 'set' => array( 'content' => '<p>Afilamos cuchillos y tijeras.</p>' ) ) );
check( $fail( $ev ) && false !== strpos( $said(), 'usa el editor de bloques' ), 'E6: una página de bloques no se pasa a texto suelto: ' . $said() );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $serv, 'set' => array( 'content' => "<!-- wp:paragraph -->\n<p>Afilamos cuchillos y tijeras.</p>" ) ) );
check( $fail( $ev ) && false !== strpos( $said(), 'sin abrir o sin cerrar' ), 'E6: un bloque sin cerrar se rechaza: ' . $said() );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $serv, 'set' => array( 'content' => "<!-- wp:paragraph -->\n<p>Afilamos cuchillos y tijeras.</p>\n<!-- /wp:paragraph -->" ) ) );
check( t_card( $ev ) && false !== strpos( t_card( $ev )['text'], 'se le agrega «y tijeras.»' ) || false !== strpos( t_card( $ev )['text'] ?? '', 'donde hoy dice «cuchillos.» dirá «cuchillos y tijeras.»' ), 'E6: con su marcado de bloques completo, sí: ' . ( t_card( $ev )['text'] ?? $said() ) );
t_yes( $ev );
check( "<!-- wp:paragraph -->\n<p>Afilamos cuchillos y tijeras.</p>\n<!-- /wp:paragraph -->" === $P( $serv )->post_content, 'E6: y queda tal cual' );

/* ---------------- E7: lo que WordPress quitaría ---------------- */
$GLOBALS['user'] = 2;
$writes = count( $GLOBALS['updated_posts'] );
$ev     = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $cont, 'set' => array( 'content' => '<p>Escríbenos.</p><script>alert(1)</script>' ) ) );
check( $fail( $ev ) && false !== strpos( $said(), 'código que tu usuario no puede publicar' ), 'E7: lo que WordPress quitaría al guardar no se escribe a medias: ' . $said() );
$GLOBALS['posts'][ $cont ]->post_content = '<p>Escríbenos.</p><script>var mapa = 1;</script>';
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $cont, 'set' => array( 'title' => 'Escríbenos' ) ) );
check( $fail( $ev ) && false !== strpos( $said(), 'lo puso alguien con más permisos' ) && $writes === count( $GLOBALS['updated_posts'] ) && false !== strpos( $P( $cont )->post_content, '<script>' ), 'E7: cambiar sólo el título no le quita al contenido lo que ya tenía: ' . $said() );
$GLOBALS['user'] = 1;
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $cont, 'set' => array( 'title' => 'Escríbenos' ) ) );
check( t_card( $ev ) && null !== t_yes( $ev ) && 'Escríbenos' === $P( $cont )->post_title && false !== strpos( $P( $cont )->post_content, '<script>' ), 'E7: quien sí puede, lo cambia sin perder nada' );

/* ---------------- E8: el sello y el deshacer ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $cont, 'set' => array( 'excerpt' => 'Estamos para ayudarte.' ) ) );
check( null !== t_card( $ev ), 'E8: hay tarjeta' );
$GLOBALS['posts'][ $cont ]->post_title = 'Contacto directo';
$done = t_yes( $ev );
check( 'ok' !== ( $done['status'] ?? '' ) && '' === $P( $cont )->post_excerpt && false !== strpos( $said(), 'cambió en tu sitio' ), 'E8: si el contenido cambió entre la tarjeta y el «Sí», no se escribe: ' . $said() );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $cont, 'set' => array( 'excerpt' => 'Estamos para ayudarte.' ) ) );
t_yes( $ev );
$cid = t_sent()['datos']['change_id'] ?? '';
check( 'Estamos para ayudarte.' === $P( $cont )->post_excerpt && '' !== $cid, 'E8: pedido de nuevo, sí' );
$GLOBALS['posts'][ $cont ]->post_excerpt = 'Otra persona lo cambió.';
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $cid ) );
check( $fail( $ev ) && false !== strpos( $said(), 'alguien volvió a cambiar' ) && 'Otra persona lo cambió.' === $P( $cont )->post_excerpt, 'E8: deshacer se niega si alguien cambió después: ' . $said() );
$GLOBALS['fail_save'] = true;
$ev   = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $cont, 'set' => array( 'order' => 4 ) ) );
$done = t_yes( $ev );
$GLOBALS['fail_save'] = false;
check( 'ok' !== ( $done['status'] ?? '' ) && false !== strpos( $said(), 'No pude guardar' ) && null === Digitalisimo_AI_Content_Edit::last_change( 1 ) || $cid === ( Digitalisimo_AI_Content_Edit::last_change( 1 )['id'] ?? '' ), 'E8: si WordPress no guarda, se dice y no queda un cambio fantasma para deshacer' );

/* ---------------- E9 ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'slug' => 'Servicios' ) ) );
check( $fail( $ev ) && false !== strpos( $said(), 'ya la usa otro contenido' ), 'E9: una dirección ocupada no se cambia a otra parecida por su cuenta: ' . $said() );
$ev   = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'slug' => 'Quiénes Somos' ) ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'su dirección pasa de «nosotros» a «qui-nes-somos»' ) && false !== strpos( $card['text'], 'pueden dejar de funcionar' ), 'E9: cambiar la dirección de algo publicado avisa de los enlaces: ' . ( $card['text'] ?? $said() ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'date' => gmdate( 'Y-m-d H:i', time() + 5 * 86400 ) ) ) );
check( $fail( $ev ) && false !== strpos( $said(), 'post-manage' ), 'E9: una fecha a futuro de algo publicado es programar: va en su herramienta' );
$ev   = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'date' => '2026-02-01 09:00' ) ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'su fecha pasa del 5 de marzo de 2026 a las 10:30 al 1 de febrero de 2026 a las 09:00' ), 'E9: la fecha, en palabras: ' . ( $card['text'] ?? $said() ) );
t_yes( $ev );
$dcid = t_sent()['datos']['change_id'] ?? '';
check( '2026-02-01 09:00:00' === $P( $nos )->post_date, 'E9: y se guarda' );
t_yes( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $dcid ) ) );
check( '2026-03-05 10:30:45' === $P( $nos )->post_date, 'E9: deshacer regresa la fecha con sus segundos' );
$ev   = t_ask( $NAME, array( 'action' => 'update', 'post' => 'taladro', 'set' => array( 'sticky' => true, 'format' => 'galeria' ) ) );
$card = t_card( $ev );
check( $card && 'Voy a cambiar la entrada «Cómo elegir un taladro»: su formato será «Galería» y queda fija al principio del blog. Está publicada: el cambio se verá enseguida. Se guarda cómo estaba.' === $card['text'], 'E9: formato y fijar en portada: ' . ( $card['text'] ?? $said() ) );
t_yes( $ev );
$scid = t_sent()['datos']['change_id'] ?? '';
check( is_sticky( $nota ) && 'gallery' === get_post_format( $nota ), 'E9: se guardan' );
t_yes( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $scid ) ) );
check( ! is_sticky( $nota ) && false === get_post_format( $nota ), 'E9: y se deshacen' );
$GLOBALS['user'] = 2;
$ev = t_ask( $NAME, array( 'action' => 'update', 'post' => 'taladro', 'set' => array( 'sticky' => true ) ) );
check( $fail( $ev ) && ! is_sticky( $nota ) && false !== strpos( $said(), 'no puede fijar' ), 'E9: fijar en portada pide el permiso que pide WordPress' );
$GLOBALS['user'] = 1;
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'sticky' => true ) ) );
check( $fail( $ev ) && false !== strpos( $said(), 'sólo existe para las entradas' ), 'E9: una página no se fija en el blog' );

/* ---------------- E10: crear ---------------- */
$ev    = t_ask( $NAME, array( 'action' => 'create', 'set' => array( 'title' => 'Preguntas frecuentes', 'content' => '<p>Resolvemos tus dudas sobre envíos.</p>' ) ), 'hazme una página de preguntas' );
$card  = t_card( $ev );
check( $card && 'Voy a crear la página «Preguntas frecuentes» en borrador, con un texto que empieza: «Resolvemos tus dudas sobre envíos.». No se ve en tu sitio hasta que se publique.' === $card['text'] && true === $card['undo'] && t_plain( $card['text'] ), 'E10: la tarjeta de crear: ' . ( $card['text'] ?? $said() ) );
check( ! array_filter( $GLOBALS['posts'], function ( $p ) { return 'Preguntas frecuentes' === $p->post_title; } ), 'E10: antes de «Sí» no crea nada' );
t_yes( $ev );
$sent = t_sent()['datos'] ?? array();
$new  = (int) ( $sent['post_id'] ?? 0 );
check( $new && 'page' === $P( $new )->post_type && 'draft' === $P( $new )->post_status && 'Preguntas frecuentes' === $P( $new )->post_title && 1 === (int) $P( $new )->post_author && false !== strpos( $sent['editar'] ?? '', 'post=' . $new ), 'E10: queda en borrador, a nombre de quien lo pidió: ' . t_json( $sent ) );
$ev = t_ask( $NAME, array( 'action' => 'create', 'set' => array( 'title' => 'preguntas frecuentes' ) ) );
check( $fail( $ev ) && false !== strpos( $said(), 'Ya existe la página «Preguntas frecuentes»' ), 'E10: un título que ya existe no se duplica sin querer: ' . $said() );
foreach ( array( array( array( 'action' => 'create', 'set' => array( 'title' => 'Otra', 'order' => 3 ) ), 'Vale: title, content, excerpt y slug' ), array( array( 'action' => 'create', 'set' => array( 'content' => 'x' ) ), 'Falta el título' ), array( array( 'action' => 'create', 'post_type' => 'attachment', 'set' => array( 'title' => 'Otra' ) ), 'no tiene un tipo de contenido' ) ) as $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( $fail( $ev ) && false !== strpos( $said(), $case[1] ), 'E10: crear rechaza lo que no vale (' . $case[1] . '): ' . $said() );
}
$ev   = t_ask( $NAME, array( 'action' => 'create', 'post_type' => 'entrada', 'status' => 'pending', 'set' => array( 'title' => 'Abrimos los domingos' ) ) );
$card = t_card( $ev );
check( $card && 'Voy a crear la entrada «Abrimos los domingos», pendiente de revisión, sin contenido todavía. No se ve en tu sitio hasta que se publique.' === $card['text'], 'E10: otro tipo, pendiente de revisión: ' . ( $card['text'] ?? $said() ) );
$err = Digitalisimo_AI_Content_Edit::plan( array( 'action' => 'create', 'status' => 'publish', 'set' => array( 'title' => 'Publicada de una' ) ) );
check( is_wp_error( $err ) && false !== strpos( $err->get_error_message(), 'vale draft o pending' ), 'E10: lo nuevo nace sin publicar; publicar es otro paso' );
$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $sent['change_id'] ) );
$card = t_card( $ev );
check( $card && 'Voy a mandar a la papelera la página «Preguntas frecuentes», que creé en ese cambio. Nadie la cambió después. De ahí todavía se puede sacar.' === $card['text'], 'E10: deshacer un crear dice que va a la papelera: ' . ( $card['text'] ?? $said() ) );
$GLOBALS['posts'][ $new ]->post_content = '<p>La persona ya escribió aquí.</p>';
$done = t_yes( $ev );
check( 'ok' !== ( $done['status'] ?? '' ) && isset( $GLOBALS['posts'][ $new ] ), 'E10: si alguien la cambió entre la tarjeta y el «Sí», no se borra' );
$GLOBALS['posts'][ $new ]->post_content = '<p>Resolvemos tus dudas sobre envíos.</p>';
t_yes( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $sent['change_id'] ) ) );
check( 'trash' === ( $GLOBALS['posts'][ $new ]->post_status ?? '' ), 'E10: intacta, deshacer la manda a la papelera (de ahí se recupera)' );

/* ---------------- E11: duplicar ---------------- */
$GLOBALS['meta'][ $nota ] = array( '_thumbnail_id' => 77, '_edit_lock' => '1:1', '_elementor_css' => 'x', 'fuente' => 'Catálogo' );
$GLOBALS['rel'][ $nota ]['category'] = array( 5 );
$ev   = t_ask( $NAME, array( 'action' => 'duplicate', 'post' => 'taladro' ), 'duplica la nota' );
$card = t_card( $ev );
check( $card && 'Voy a hacer una copia de la entrada «Cómo elegir un taladro» con el título «Cómo elegir un taladro (copia)», en borrador. La copia no se ve en tu sitio hasta que la publiques; la original no cambia.' === $card['text'] && t_plain( $card['text'] ), 'E11: la tarjeta de duplicar: ' . ( $card['text'] ?? $said() ) );
t_yes( $ev );
$sent = t_sent()['datos'] ?? array();
$copy = (int) ( $sent['post_id'] ?? 0 );
check( $copy && $copy !== $nota && 'draft' === $P( $copy )->post_status && 'post' === $P( $copy )->post_type && $P( $nota )->post_content === $P( $copy )->post_content && 'publish' === $P( $nota )->post_status, 'E11: la copia queda en borrador y la original no cambia' );
check( array( '_thumbnail_id' => 77, 'fuente' => 'Catálogo' ) === $GLOBALS['meta'][ $copy ] && array( 5 ) === $GLOBALS['rel'][ $copy ]['category'], 'E11: lleva sus datos, su imagen y sus categorías, sin candados ni lo que se recalcula: ' . t_json( $GLOBALS['meta'][ $copy ] ?? null ) );
$ev = t_ask( $NAME, array( 'action' => 'duplicate', 'post' => 'Martillo' ) );
check( $fail( $ev ) && false !== strpos( $said(), 'funciones de la tienda' ), 'E11: un producto se duplica con las funciones de la tienda' );
t_yes( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $sent['change_id'] ) ) );
check( 'trash' === ( $GLOBALS['posts'][ $copy ]->post_status ?? '' ) && 'publish' === $GLOBALS['posts'][ $nota ]->post_status, 'E11: deshacer manda la copia a la papelera' );

/* ---------------- E12: campos personalizados ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'set_field', 'post_id' => $nos, 'field' => 'color_de_fondo', 'value' => 'verde' ) );
$card = t_card( $ev );
check( $card && 'Voy a cambiar el campo personalizado «color_de_fondo» de la página «Nosotros»: hoy dice «azul» y dirá «verde». Si tu tema o un complemento usan ese campo, el cambio se verá enseguida.' === $card['text'], 'E12: cambiar un campo, con el antes y el después: ' . ( $card['text'] ?? $said() ) );
check( 'azul' === $GLOBALS['meta'][ $nos ]['color_de_fondo'], 'E12: nada antes del «Sí»' );
t_yes( $ev );
$fcid = t_sent()['datos']['change_id'] ?? '';
check( 'verde' === $GLOBALS['meta'][ $nos ]['color_de_fondo'], 'E12: se guarda' );
$ev = t_ask( $NAME, array( 'action' => 'set_field', 'post_id' => $nos, 'field' => 'color_de_fondo', 'value' => 'verde' ) );
check( ! t_card( $ev ) && true === ( t_sent()['datos']['sin_cambios'] ?? null ), 'E12: el mismo valor no cambia nada' );
t_yes( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $fcid ) ) );
check( 'azul' === $GLOBALS['meta'][ $nos ]['color_de_fondo'], 'E12: deshacer lo regresa' );
$ev   = t_ask( $NAME, array( 'action' => 'set_field', 'post_id' => $nos, 'field' => 'telefono_de_ventas', 'value' => 'cinco cinco' ) );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a crear el campo personalizado «telefono_de_ventas» en la página «Nosotros» con el valor «cinco cinco».' ), 'E12: crear un campo: ' . ( $card['text'] ?? $said() ) );
t_yes( $ev );
$ncid = t_sent()['datos']['change_id'] ?? '';
check( 'cinco cinco' === ( $GLOBALS['meta'][ $nos ]['telefono_de_ventas'] ?? '' ), 'E12: se crea' );
t_yes( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $ncid ) ) );
check( ! isset( $GLOBALS['meta'][ $nos ]['telefono_de_ventas'] ), 'E12: deshacer un campo creado lo quita' );
foreach ( array(
	'uno que guarda una clave'       => array( array( 'action' => 'set_field', 'post_id' => $nos, 'field' => 'api_token', 'value' => 'x' ), 'guarda una clave' ),
	'uno con nombre de clave en español' => array( array( 'action' => 'set_field', 'post_id' => $nos, 'field' => 'clave_api_pagos', 'value' => 'x' ), 'guarda una clave' ),
	'una contraseña'                 => array( array( 'action' => 'delete_field', 'post_id' => $nos, 'field' => 'ContraseñaDelPortal' ), 'guarda una clave' ),
	'un campo nuevo llamado llave'   => array( array( 'action' => 'set_field', 'post_id' => $nos, 'field' => 'llave-del-mapa', 'value' => 'x' ), 'guarda una clave' ),
	'uno cuyo valor parece clave'    => array( array( 'action' => 'set_field', 'post_id' => $nos, 'field' => 'mapa', 'value' => 'x' ), 'forma de clave' ),
	'escribir algo que parece clave' => array( array( 'action' => 'set_field', 'post_id' => $nos, 'field' => 'color_de_fondo', 'value' => 'Qw7' . str_repeat( 'm2Lp', 9 ) ), 'forma de clave' ),
	'uno interno'                    => array( array( 'action' => 'set_field', 'post_id' => $nos, 'field' => '_wp_page_template', 'value' => 'x' ), 'es interno' ),
	'borrar uno interno'             => array( array( 'action' => 'delete_field', 'post_id' => $nos, 'field' => '_edit_lock' ), 'es interno' ),
	'uno con varias partes'          => array( array( 'action' => 'set_field', 'post_id' => $nos, 'field' => 'horario', 'value' => 'x' ), 'varias partes' ),
	'un valor que no es texto'       => array( array( 'action' => 'set_field', 'post_id' => $nos, 'field' => 'color_de_fondo', 'value' => array( 'a' ) ), 'un texto o un número' ),
	'sin nombre'                     => array( array( 'action' => 'set_field', 'post_id' => $nos, 'value' => 'x' ), 'Falta el nombre' ),
	'una clave que la acción no usa' => array( array( 'action' => 'delete_field', 'post_id' => $nos, 'field' => 'color_de_fondo', 'value' => 'x' ), 'Vale: post, post_id, post_type y field' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( $fail( $ev ) && false !== strpos( $said(), $case[1] ) && false === strpos( $said(), 'no-debe-verse' ), 'E12: ' . $what . ' se rechaza: ' . $said() );
}
check( 'no-debe-verse' === $GLOBALS['meta'][ $nos ]['api_token'] && 'default' === $GLOBALS['meta'][ $nos ]['_wp_page_template'] && 'no-debe-verse-dos' === $GLOBALS['meta'][ $nos ]['clave_api_pagos'] && isset( $GLOBALS['meta'][ $nos ]['ContraseñaDelPortal'] ) && ! isset( $GLOBALS['meta'][ $nos ]['llave-del-mapa'] ) && 0 === strpos( $GLOBALS['meta'][ $nos ]['mapa'], 'Zx9' ) && 'azul' === $GLOBALS['meta'][ $nos ]['color_de_fondo'], 'E12: y nada de eso se tocó' );
$ev = t_ask( $NAME, array( 'action' => 'get', 'post_id' => $nos, 'include' => array( 'fields' ) ) );
check( false === strpos( $said(), 'no-debe-verse' ) && false === strpos( $said(), 'k4Tq' ) && false === strpos( $said(), 'clave_api_pagos' ), 'E12: ni los nombres en español ni los valores con forma de clave salen al leer: ' . $said() );
$r = $go( array( 'action' => 'set_field', 'post_id' => $nos, 'field' => 'palabra_clave', 'value' => 'ferretería en el centro' ) );
check( 'ferretería en el centro' === ( $GLOBALS['meta'][ $nos ]['palabra_clave'] ?? '' ), 'E12: «palabra_clave» no es un secreto: se guarda' );
$go( array( 'action' => 'undo' ) );
check( ! isset( $GLOBALS['meta'][ $nos ]['palabra_clave'] ), 'E12: y se deshace' );
$ev   = t_ask( $NAME, array( 'action' => 'delete_field', 'post_id' => $nos, 'field' => 'color_de_fondo' ) );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a borrar el campo personalizado «color_de_fondo» (hoy dice «azul») de la página «Nosotros».' ), 'E12: borrar un campo dice lo que tiene: ' . ( $card['text'] ?? $said() ) );
t_yes( $ev );
$dcid = t_sent()['datos']['change_id'] ?? '';
check( ! isset( $GLOBALS['meta'][ $nos ]['color_de_fondo'] ), 'E12: se borra' );
$ev = t_ask( $NAME, array( 'action' => 'delete_field', 'post_id' => $nos, 'field' => 'color_de_fondo' ) );
check( ! t_card( $ev ) && true === ( t_sent()['datos']['sin_cambios'] ?? null ), 'E12: borrar el que no está no hace nada' );
$GLOBALS['meta'][ $nos ]['color_de_fondo'] = 'rojo';
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $dcid ) );
check( $fail( $ev ) && 'rojo' === $GLOBALS['meta'][ $nos ]['color_de_fondo'], 'E12: deshacer se niega si alguien volvió a poner el campo' );
unset( $GLOBALS['meta'][ $nos ]['color_de_fondo'] );
t_yes( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $dcid ) ) );
check( 'azul' === ( $GLOBALS['meta'][ $nos ]['color_de_fondo'] ?? '' ), 'E12: si no, lo regresa' );

/* ---------------- E13: sin permiso ---------------- */
$GLOBALS['user'] = 3;
$title = $P( $nos )->post_title;
$r     = Digitalisimo_AI_Content_Edit::permission( array( 'action' => 'update', 'post_id' => $nos, 'set' => array( 'title' => 'Otra' ) ) );
check( true !== $r && $title === $P( $nos )->post_title, 'E13: quien no edita contenidos no pasa el permiso' );
check( true !== Digitalisimo_AI_Content_Edit::permission( array( 'action' => 'get', 'post_id' => $nos ) ), 'E13: ni lee' );
$GLOBALS['user'] = 1;

/* ---------------- E14: la revisión del 2026-12-29 ---------------- */
// Lo creado sólo se deshace si nadie trabajó encima, en nada: imagen destacada, campos, diseño, categorías.
foreach ( array(
	'la imagen destacada'       => function ( $id ) { $GLOBALS['meta'][ $id ]['_thumbnail_id'] = '78'; },
	'un campo'                  => function ( $id ) { $GLOBALS['meta'][ $id ]['precio'] = '100'; },
	'el diseño del constructor' => function ( $id ) { $GLOBALS['meta'][ $id ]['_elementor_data'] = '[{"id":"trabajo de tres horas"}]'; },
	'su categoría'              => function ( $id ) { $GLOBALS['rel'][ $id ]['category'] = array( 9 ); },
) as $que => $trabajo ) {
	foreach ( array( array( 'action' => 'create', 'post_type' => 'post', 'set' => array( 'title' => 'Con trabajo encima' ) ), array( 'action' => 'duplicate', 'post_id' => $nota ) ) as $in ) {
		$go( $in );
		$sent = t_sent()['datos'] ?? array();
		$id   = (int) ( $sent['post_id'] ?? 0 );
		$trabajo( $id );
		$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $sent['change_id'] ?? 'x' ) );
		check( $fail( $ev ) && false !== strpos( $said(), 'alguien volvió a cambiar' ) && 'draft' === ( $GLOBALS['posts'][ $id ]->post_status ?? '' ), 'E14: si alguien ya le puso ' . $que . ', deshacer ' . $in['action'] . ' se niega: ' . $said() );
		unset( $GLOBALS['posts'][ $id ], $GLOBALS['meta'][ $id ], $GLOBALS['rel'][ $id ] );
	}
}
$go( array( 'action' => 'create', 'set' => array( 'title' => 'Sólo abierta' ) ) );
$sent = t_sent()['datos'];
$GLOBALS['meta'][ $sent['post_id'] ]['_edit_lock'] = '1:1';
t_yes( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $sent['change_id'] ) ) );
check( 'trash' === ( $GLOBALS['posts'][ $sent['post_id'] ]->post_status ?? '' ), 'E14: abrirla en el editor sin cambiarla no estorba' );

// La tarjeta nombra lo que el texto no deja ver.
$GLOBALS['shortcodes'] = array( 'contacto' );
$html  = '<p>Somos una ferretería de barrio.</p><p><a href="https://ejemplo.test/contacto">Contacto</a></p><img src="https://ejemplo.test/taller.jpg"><iframe src="https://mapas.ejemplo.test/x"></iframe><form action="/enviar"><input name="correo"><textarea name="m"></textarea></form>[contacto tema="1"]';
$parte = $mk( array( 'post_title' => 'Partes', 'post_name' => 'partes', 'post_content' => $html ) );
foreach ( array( 'con otra palabra' => '<p>Somos una ferretería de confianza.</p><p>Contacto</p>', 'con las mismas palabras' => '<p>Somos una ferretería de barrio.</p><p>Contacto</p>' ) as $como => $nuevo ) {
	$card = t_card( t_ask( $NAME, array( 'action' => 'update', 'post_id' => $parte, 'set' => array( 'content' => $nuevo ) ) ) );
	$text = $card['text'] ?? '';
	check( false !== strpos( $text, 'Se quita: la imagen «taller.jpg», el recuadro de mapas.ejemplo.test, el formulario de 2 datos, el enlace «Contacto» a ejemplo.test/contacto y el código corto «contacto»' ) && empty( $card['ack'] ), 'E14: ' . $como . ', la tarjeta nombra la imagen, el mapa, el formulario, el enlace y el código corto que se quitan: ' . $text );
}
$card = t_card( t_ask( $NAME, array( 'action' => 'update', 'post_id' => $parte, 'set' => array( 'content' => str_replace( 'ejemplo.test/contacto', 'otro.test/pago', $html ) ) ) ) );
check( false !== strpos( $card['text'] ?? '', 'Se quita: el enlace «Contacto» a ejemplo.test/contacto. Se agrega: el enlace «Contacto» a otro.test/pago.' ), 'E14: un enlace que cambia de destino se dice: ' . ( $card['text'] ?? $said() ) );

// Código que correría en el navegador: casilla en el chat y segundo paso por el MCP.
foreach ( array(
	'un script'           => array( 'action' => 'update', 'post_id' => $parte, 'set' => array( 'content' => $html . '<script src="https://codigo.ejemplo.test/x.js"></script>' ) ),
	'un atributo onclick' => array( 'action' => 'update', 'post_id' => $parte, 'set' => array( 'content' => $html . '<p onclick="enviar()">Hola</p>' ) ),
	'un enlace con código' => array( 'action' => 'update', 'post_id' => $parte, 'set' => array( 'content' => $html . '<a href="java&#115;cript:enviar()">Hola</a>' ) ),
	'un script en un campo' => array( 'action' => 'set_field', 'post_id' => $parte, 'field' => 'nota_pie', 'value' => 'Hola<script>enviar()</script>' ),
	'una página nueva con script' => array( 'action' => 'create', 'set' => array( 'title' => 'Con código', 'content' => '<p>Hola</p><script>enviar()</script>' ) ),
) as $que => $in ) {
	$card = t_card( t_ask( $NAME, $in ) );
	check( ! empty( $card['ack'] ) && false !== strpos( $card['text'], 'código' ), 'E14: ' . $que . ' pide casilla: ' . t_json( $card['text'] ?? $said() ) );
	$r = wp_get_ability( $AB )->execute( $in );
	check( is_array( $r ) && true === ( $r['needs_confirmation'] ?? null ) && $html === $P( $parte )->post_content && ! isset( $GLOBALS['meta'][ $parte ]['nota_pie'] ), 'E14: por el MCP, ' . $que . ' no se publica a la primera: ' . t_json( is_wp_error( $r ) ? $r->get_error_message() : $r ) );
}
$GLOBALS['posts'][ $parte ]->post_content = $html . '<script>uno()</script>';
$card = t_card( t_ask( $NAME, array( 'action' => 'update', 'post_id' => $parte, 'set' => array( 'content' => str_replace( 'barrio', 'confianza', $html ) . '<script>uno()</script>' ) ) ) );
check( $card && ! empty( $card['ack'] ) && false === strpos( $card['text'], 'Se agrega' ), 'E14: si lo que se guarda lleva código, aunque ya estuviera, la tarjeta lo avisa y pide casilla (el mismo detector): ' . t_json( $card ?: $said() ) );

// Las claves no salen: ni en el contenido ni en los campos; y lo tapado no se guarda encima.
$GLOBALS['posts'][ $parte ]->post_content = '<p>Usa la clave sk-ant-abcdefghijklmnopqrstuv para entrar.</p>';
$GLOBALS['meta'][ $parte ] = array( 'nip' => '4821', 'ClaveWifi' => 'casa2020', 'aws' => 'AKIAIOSFODNN7EXAMPLE', 'acceso' => 'usuario: admin / contra: 1234', 'color' => 'azul', 'ficha' => '550e8400-e29b-41d4-a716-446655440000', 'tema' => 'casa-en-venta-3-recamaras-monterrey' );
t_ask( $NAME, array( 'action' => 'get', 'post_id' => $parte, 'include' => array( 'content', 'fields' ) ) );
$d = t_sent()['datos'] ?? array();
check( array( 'color', 'ficha', 'tema' ) === array_column( $d['campos'] ?? array(), 'campo' ) && false !== strpos( $d['contenido'] ?? '', '[clave oculta]' ) && ! preg_match( '/4821|casa2020|AKIA|1234|abcdefghij/', $said() ), 'E14: las claves no salen, y un identificador o un nombre con guiones sí: ' . $said() );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $parte, 'set' => array( 'content' => $d['contenido'] . '<p>Más.</p>' ) ) );
check( $fail( $ev ) && false !== strpos( $said(), 'la clave de verdad se pierde' ) && false !== strpos( $P( $parte )->post_content, 'sk-ant-' ), 'E14: guardar el texto con la clave tapada se rechaza: la de verdad no se pierde' );

// Duplicar no copia claves, y lo dice.
$GLOBALS['meta'][ $parte ] = array( 'llave_del_mapa' => 'zz-991-aa', '_token_interno' => 'tok_123', 'color' => 'azul', 'usar_clave' => '1', 'ajustes' => array( 'ancho' => 3, 'api_key' => 'abc123def' ) );
$ev   = t_ask( $NAME, array( 'action' => 'duplicate', 'post_id' => $parte ) );
$card = t_card( $ev );
check( false !== strpos( $card['text'] ?? '', 'No copio lo que guarda una clave: «llave_del_mapa», «_token_interno» y «ajustes»' ) && false !== strpos( $card['text'], 'parece una clave' ), 'E14: la tarjeta de duplicar dice qué claves no copia y que el texto lleva una: ' . ( $card['text'] ?? $said() ) );
t_yes( $ev );
$copy = (int) ( t_sent()['datos']['post_id'] ?? 0 );
check( array( 'color' => 'azul', 'usar_clave' => '1', 'ajustes' => array( 'ancho' => 3, 'api_key' => '' ) ) === $GLOBALS['meta'][ $copy ], 'E14: la copia lleva lo demás, sin las claves: ' . t_json( $GLOBALS['meta'][ $copy ] ?? null ) );

// La fecha en ceros de un borrador vuelve igual.
$borr = $mk( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Sin fecha', 'post_date' => '2026-01-02 03:04:05', 'post_date_gmt' => '0000-00-00 00:00:00' ) );
$go( array( 'action' => 'update', 'post_id' => $borr, 'set' => array( 'date' => '2026-02-02 10:00' ) ) );
check( '2026-02-02 10:00:00' === $P( $borr )->post_date_gmt, 'E14: poner la fecha la fija' );
$go( array( 'action' => 'undo' ) );
check( '2026-01-02 03:04:05' === $P( $borr )->post_date && '0000-00-00 00:00:00' === $P( $borr )->post_date_gmt, 'E14: deshacer la deja sin fijar, como estaba: ' . $P( $borr )->post_date_gmt );

// Dos cambios a la vez al mismo contenido, y deshacer que no pudo.
$llave = Digitalisimo_AI_Assistant_Guard::lock( 'obj_' . substr( md5( 'post|' . $cont ), 0, 16 ) );
$r     = $go( array( 'action' => 'update', 'post_id' => $cont, 'set' => array( 'title' => 'Otro' ) ) );
check( 'ok' !== ( $r['status'] ?? '' ) && 'Otro' !== $P( $cont )->post_title && false !== strpos( t_json( $r ) . $said(), 'otro cambio en eso mismo' ), 'E14: mientras otro lo cambia, no se escribe y se dice: ' . t_json( $r ) );
Digitalisimo_AI_Assistant_Guard::unlock( $llave );
$go( array( 'action' => 'update', 'post_id' => $cont, 'set' => array( 'title' => 'Otro' ) ) );
$cid = t_sent()['datos']['change_id'] ?? '';
$ev  = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $cid ) );
$GLOBALS['fail_save'] = true;
t_yes( $ev );
$GLOBALS['fail_save'] = false;
check( 'Otro' === $P( $cont )->post_title && empty( Digitalisimo_AI_Content_Edit::get( $cid )['undone'] ), 'E14: si deshacer no pudo, no queda marcado como deshecho' );
$go( array( 'action' => 'undo', 'change_id' => $cid ) );
check( 'Otro' !== $P( $cont )->post_title && ! empty( Digitalisimo_AI_Content_Edit::get( $cid )['undone'] ), 'E14: y se puede volver a pedir' );

// E15: pendientes menores. Sin texto no es sin contenido; deshacer que regresa código lo dice; un correo entre «<» y «>» no es código.
$vid  = $mk( array( 'post_title' => 'Video', 'post_name' => 'video', 'post_content' => '<p>Mira cómo afilamos.</p>' ) );
foreach ( array( '<video src="/a/taller.mp4"></video>' => array( 'sólo con el video o audio «taller.mp4»', false ), '<svg viewBox="0 0 9 9"><path d="M0 0"/></svg>' => array( 'sólo con un dibujo', false ), '<img src="/a/foto.jpg" alt="">' => array( 'sólo con la imagen «foto.jpg»', false ), '<p> </p><!-- nada <svg> -->' => array( 'SIN contenido', true ) ) as $html => $want ) {
	$c = t_card( t_ask( $NAME, array( 'action' => 'update', 'post_id' => $vid, 'set' => array( 'content' => $html ) ) ) );
	check( $c && false !== strpos( $c['text'], $want[0] ) && $want[1] === ( false !== strpos( $c['text'], 'SIN contenido' ) ), 'E15: lo que de verdad queda: ' . t_json( $c['text'] ?? null ) );
}
$GLOBALS['posts'][ $vid ]->post_content = '<video src="/a/taller.mp4"></video>';
$c = t_card( t_ask( $NAME, array( 'action' => 'update', 'post_id' => $vid, 'set' => array( 'content' => '<p>Texto nuevo.</p>' ) ) ) );
check( false !== strpos( $c['text'], 'hoy sin texto' ) && false === strpos( $c['text'], 'hoy vacío' ), 'E15: uno con sólo un video no está vacío: ' . $c['text'] );
$GLOBALS['posts'][ $vid ]->post_content = '<p>Hola</p><script>contador()</script>';
$go( array( 'action' => 'update', 'post_id' => $vid, 'set' => array( 'content' => '<p>Hola a todos</p>' ) ) );
$cid = t_sent()['datos']['change_id'] ?? '';
$ev  = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $cid ) );
$c   = t_card( $ev );
check( ! empty( $c['ack'] ) && false !== strpos( $c['text'], 'vuelve el código' ) && false !== strpos( $c['text'], 'contador()' ), 'E15: deshacer que regresa un programa lo dice y pide casilla: ' . t_json( $c ) );
$r   = wp_get_ability( $AB )->execute( array( 'action' => 'undo', 'change_id' => $cid ) );
check( is_array( $r ) && ! empty( $r['needs_confirmation'] ) && false === strpos( $P( $vid )->post_content, 'script' ), 'E15: y por el MCP, el segundo paso: ' . t_json( $r ) );
t_yes( $ev );
check( '<p>Hola</p><script>contador()</script>' === $P( $vid )->post_content, 'E15: con la casilla queda idéntico' );
$go( array( 'action' => 'update', 'post_id' => $vid, 'set' => array( 'title' => 'Otro título' ) ) );
$c = t_card( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => t_sent()['datos']['change_id'] ?? '' ) ) );
check( $c && empty( $c['ack'] ), 'E15: si el código no se fue, deshacer el título no pide nada: ' . t_json( $c ) );
$GLOBALS['posts'][ $vid ]->post_content = '<p>Hola.</p>';
$T2 = 'Digitalisimo_AI_Assistant_Tools';
foreach ( array( 'Escribe a <ana@tienda.test>' => false, 'Escribe a <ana.r+x@tienda.com.mx>.' => false, '<ana@tienda.test onclick=x()>' => true, '<script>x()</script> <ana@tienda.test>' => true, '<a@b.c/onload=x()>' => true ) as $text => $yes ) check( $yes === $T2::string_needs_review( $text ), 'E15: ' . $text . ( $yes ? ' se revisa' : ' no es código' ) );
$c = t_card( t_ask( $NAME, array( 'action' => 'update', 'post_id' => $vid, 'set' => array( 'excerpt' => 'Escribe a <ana@tienda.test>' ) ) ) );
check( $c && empty( $c['ack'] ) && false === stripos( t_json( $c ), 'código' ), 'E15: la tarjeta no habla de código por un correo: ' . t_json( $c ) );
check( false !== strpos( implode( ' ', $c['warnings'] ), 'Este correo no se verá en la página: ana@tienda.test. Va entre los signos de menor y mayor que' ), 'E15: y dice que así no se verá: ' . t_json( $c['warnings'] ) );
foreach ( array( array( 'Escribe a ana@tienda.test', 'excerpt' ), array( 'Ventas <ana@tienda.test>', 'email_to' ), array( 'Ventas <ana@tienda.test>', 'find' ) ) as $caso ) check( array() === $T2::card_stats( array( $caso[1] => $caso[0] ) )['tagged'], 'E15: donde sí va así, sin aviso: ' . $caso[1] );
$caps = $GLOBALS['users'][1]['caps'];
$GLOBALS['users'][1]['caps'] = array_values( array_diff( $caps, array( 'unfiltered_html' ) ) );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $vid, 'set' => array( 'excerpt' => 'Escribe a <ana@tienda.test>' ) ) );
$r  = t_json( t_sent() );
check( ! t_card( $ev ) && false === strpos( $r, 'código' ) && false !== strpos( $r, 'signos de menor y mayor que' ), 'E15: a quien no tiene HTML libre tampoco se le habla de código: ' . $r );
$ev = t_ask( $NAME, array( 'action' => 'update', 'post_id' => $vid, 'set' => array( 'excerpt' => '<ana@tienda.test><script>x()</script>' ) ) );
$r  = t_json( t_sent() );
check( ! t_card( $ev ) && false !== strpos( $r, 'código' ), 'E15: si además lleva código, sí: ' . $r );
$GLOBALS['users'][1]['caps'] = $caps;
// E16: con el registro ocupado se espera una vez por petición, no en cada escritura.
$reg  = Digitalisimo_AI_Assistant_Guard::lock( 'reg_' . substr( md5( Digitalisimo_AI_Content_Edit::CHANGES ), 0, 12 ), 60 );
$wait = function () { return 1; };
add_filter( 'digitalisimo_ai_registry_wait', $wait );
$add  = new ReflectionMethod( 'Digitalisimo_AI_Content_Edit', 'add' );
$upd  = new ReflectionMethod( 'Digitalisimo_AI_Content_Edit', 'update_entry' );
if ( PHP_VERSION_ID < 80100 ) { $add->setAccessible( true ); $upd->setAccessible( true ); }
$t0   = microtime( true );
$cid  = $add->invoke( null, array( 'action' => 'update', 'post' => $vid, 'before' => array(), 'after' => 'x' ) );
for ( $i = 0; $i < 3; $i++ ) $upd->invoke( null, $cid, array( 'after' => 'y' . $i ) );
$took = microtime( true ) - $t0;
check( false !== $reg && $took > 0.8 && $took < 1.8 && 'y2' === Digitalisimo_AI_Content_Edit::get( $cid )['after'], 'E16: cuatro escrituras con el registro ocupado esperan una sola vez: ' . round( $took, 2 ) . ' s' );
Digitalisimo_AI_Assistant_Guard::unlock( $reg );

echo "OK ia-assistant-contenido-editar: {$GLOBALS['checks']} comprobaciones\n";
