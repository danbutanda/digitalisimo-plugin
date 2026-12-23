<?php
/**
 * Sonda de seo-faq-service.sh: corre dentro de WordPress con DIGITALÍSIMO Elements y DIGITALÍSIMO SEO activos.
 * Crea las páginas con el constructor de verdad, reproduce el camino que deja atrás el texto guardado (publicar por el
 * MCP los cambios de una página ya publicada) y comprueba analyze-post y refresh-content-text. Deja result.json con las
 * comprobaciones y los IDs de las páginas que el arnés pide después por HTTP. Textos y nombres inventados.
 */
$dir = '/wordpress/wp-content/probe';
$checks = array(); $failed = array();
function digi_check( $ok, $what ) { global $checks, $failed; $checks[] = $what; if ( ! $ok ) $failed[] = $what; }
set_error_handler( function( $no, $str, $file, $line ) use ( $dir ) {
	if ( ! ( error_reporting() & $no ) ) return false;
	if ( false !== strpos( $file, 'digitalisimo-seo' ) && ! ( $no & ( E_DEPRECATED | E_USER_DEPRECATED ) ) ) file_put_contents( $dir . '/fatal.log', "[$no] $str en $file:$line\n", FILE_APPEND );
	return false;
} );
register_shutdown_function( function() use ( $dir ) {
	$e = error_get_last();
	if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) file_put_contents( $dir . '/fatal.log', "{$e['message']} en {$e['file']}:{$e['line']}\n", FILE_APPEND );
} );
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/post.php';
wp_set_current_user( 1 );
$T = 'Digitalisimo_Integrations_Design_Text';
$plugin = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance : null;
if ( ! $plugin || ! class_exists( 'Digitalisimo_Integrations_Schema_Graph' ) ) { file_put_contents( $dir . '/result.json', json_encode( array( 'checks' => 1, 'failures' => 1, 'failed' => array( 'El constructor o DIGITALÍSIMO SEO no están cargados' ) ) ) ); return; }
$has_text = class_exists( $T );

// SEO propio encendido, con su schema y la unificación.
$options = (array) get_option( 'digitalisimo_integrations_options', array() );
update_option( 'digitalisimo_integrations_options', array_merge( $options, array( 'enable_seo' => 1, 'seo_schema_enabled' => 1, 'seo_schema_unify' => 1, 'seo_organization_name' => 'Estudio Ejemplo' ) ) );
update_option( 'blogname', 'Estudio Ejemplo' );

$faq = array(
	'¿Cuánto tarda un sitio web?'        => '<p>Entre cuatro y seis semanas, según el contenido.</p><p>Te damos un calendario desde el primer día.</p>',
	'¿Incluye el dominio & el hosting?'  => '<p>Sí, el <strong>primer año</strong> va incluido.</p>',
	'¿Puedo cambiar los textos después?' => '<p>Sí: tu sitio se edita sin programar.</p>',
);
$widget = function( $id, $type, array $settings, array $children = array() ) { return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => $children ); };
$box    = function( $id, array $children ) { return array( 'id' => $id, 'elType' => 'container', 'settings' => array(), 'elements' => $children ); };
$accordion = function( $id, array $pairs, $schema ) use ( $widget ) {
	$tabs = array(); $n = 0;
	foreach ( $pairs as $q => $a ) $tabs[] = array( '_id' => 'q' . $id . ( ++$n ), 'tab_title' => $q, 'tab_content' => $a );
	return $widget( $id, 'accordion', array( 'tabs' => $tabs ) + ( $schema ? array( 'faq_schema' => 'yes' ) : array() ) );
};
$nested = function( $id, array $pairs ) use ( $widget, $box ) {
	$items = array(); $children = array(); $n = 0;
	foreach ( $pairs as $q => $a ) { $n++; $items[] = array( '_id' => 'i' . $id . $n, 'item_title' => $q ); $children[] = $box( 'k' . $id . $n, array( $widget( 't' . $id . $n, 'text-editor', array( 'editor' => $a ) ) ) ); }
	return $widget( $id, 'nested-accordion', array( 'items' => $items, 'faq_schema' => 'yes' ), $children );
};
$design = function( $title, $intro, array $extra ) use ( $widget, $box ) {
	return array( $box( 'c' . substr( md5( $title ), 0, 6 ), array_merge( array( $widget( 'h' . substr( md5( $title ), 0, 6 ), 'heading', array( 'title' => $title, 'header_size' => 'h2' ) ), $widget( 'p' . substr( md5( $title ), 0, 6 ), 'text-editor', array( 'editor' => $intro ) ) ), $extra ) ) );
};
/** Página del constructor guardada como la guarda su editor (Document::save()). */
$create = function( $title, array $elements, $schema_type = '', $status = 'publish' ) use ( $plugin ) {
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => $status, 'post_title' => $title, 'post_content' => '' ) );
	$document = $plugin->documents->get( $id, false );
	$document->set_is_built_with_elementor( true );
	$document->save( array( 'elements' => $elements, 'settings' => array( 'post_status' => $status ) ) );
	if ( '' !== $schema_type ) {
		$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( 'digitalisimo-seo/update-post-seo' ) : null;
		$result  = $ability ? $ability->execute( array( 'post_id' => $id, 'schema_type' => $schema_type ) ) : null;
		digi_check( is_array( $result ) && ! is_wp_error( $result ), "update-post-seo deja «{$schema_type}» en «{$title}»: " . wp_json_encode( is_wp_error( $result ) ? $result->get_error_message() : $result ) );
	}
	clean_post_cache( $id );
	return $id;
};
$run = function( $name, array $input ) {
	$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( 'digitalisimo-seo/' . $name ) : null;
	if ( ! $ability ) return new WP_Error( 'sin_ability', 'No existe digitalisimo-seo/' . $name );
	return $ability->execute( $input );
};

// --- Las páginas del front ---
$service_page = $create( 'Diseño web', $design( 'Diseño web a medida', '<p>Hacemos sitios rápidos y claros para tu negocio.</p>', array( $accordion( 'acc1', $faq, true ) ) ), 'Service' );
$nested_page  = $create( 'Tiendas en línea', $design( 'Tiendas en línea', '<p>Vende por internet con una tienda a tu medida.</p>', array( $nested( 'nac1', array_slice( $faq, 0, 2, true ) ) ) ), 'Service' );
$silent_page  = $create( 'Mantenimiento', $design( 'Mantenimiento web', '<p>Cuidamos tu sitio cada mes.</p>', array( $accordion( 'acc2', $faq, false ) ) ), 'Service' );
$auto_page    = $create( 'Preguntas frecuentes', $design( 'Preguntas frecuentes', '<p>Lo que más nos preguntan.</p>', array( $accordion( 'acc3', $faq, true ) ) ) );
$post_page    = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Guía de precios', 'post_content' => '' ) );
$document     = $plugin->documents->get( $post_page, false ); $document->set_is_built_with_elementor( true );
$document->save( array( 'elements' => $design( 'Guía de precios', '<p>Cómo se cotiza un sitio.</p>', array( $accordion( 'acc4', $faq, true ) ) ), 'settings' => array( 'post_status' => 'publish' ) ) );
digi_check( 'Service' === Digitalisimo_Integrations_Schema_Graph::entity_type( get_post( $service_page ) ), 'La página de servicio declara Service' );
digi_check( false !== strpos( (string) get_post( $service_page )->post_content, 'Cuánto tarda un sitio web' ), 'El constructor registró el acordeón (su texto está en el guardado)' );

$pages = array( 'service' => $service_page, 'nested' => $nested_page, 'silent' => $silent_page, 'auto' => $auto_page, 'post' => $post_page );
$out   = array( 'wp' => get_bloginfo( 'version' ), 'pages' => $pages, 'faq' => array_map( 'wp_strip_all_tags', $faq ), 'has_text' => $has_text );

// --- El texto guardado ---
if ( $has_text ) {
	update_post_meta( $service_page, '_wp_page_template', 'elementor_canvas' );
	digi_check( 'current' === $T::state( get_post( $service_page ) )['state'], 'T1: recién guardada desde el editor, el texto guardado está al día: ' . $T::state( get_post( $service_page ) )['state'] );
	// El camino del encargo: un cambio pendiente (autoguardado, como lo dejan las escrituras del MCP en una página publicada) y publish-document.
	$new      = $design( 'Diseño web a medida', '<p>Frase nueva del refuerzo: sitios que cargan en un segundo.</p>', array( $accordion( 'acc1', $faq, true ) ) );
	$document = $plugin->documents->get( $service_page, false );
	$autosave = $document->get_autosave( get_current_user_id(), true );
	$autosave->save( array( 'elements' => $new ) );
	$publish  = function_exists( 'wp_get_ability' ) ? wp_get_ability( 'elementor/publish-document' ) : null;
	$result   = $publish ? $publish->execute( array( 'post_id' => $service_page ) ) : null;
	$via      = 'publish-document';
	if ( ! is_array( $result ) || is_wp_error( $result ) ) { \Elementor\Modules\History\Revisions_Manager::restore_revision( $service_page, $autosave->get_post()->ID ); wp_delete_post_revision( $autosave->get_post()->ID ); $via = 'restore_revision'; }
	$out['published_via'] = $via;
	clean_post_cache( $service_page );
	$before = get_post( $service_page );
	$data_before = get_post_meta( $service_page, '_elementor_data', true );
	digi_check( false !== strpos( (string) $data_before, 'cargan en un segundo' ) && false === strpos( $before->post_content, 'cargan en un segundo' ) && false !== strpos( $before->post_content, 'rápidos y claros' ), "T2: tras publicar por el MCP ($via) el diseño es el nuevo y el texto guardado sigue con el de antes" );
	digi_check( 'stale' === $T::state( $before )['state'], 'T2: el texto guardado quedó atrás: ' . $T::state( $before )['state'] );
	$mode = $plugin->dynamic_tags->get_parsing_mode();
	$started  = microtime( true );
	$analysis = $run( 'analyze-post', array( 'post_id' => $service_page ) );
	$out['analyze_ms'] = round( 1000 * ( microtime( true ) - $started ) );
	$words    = $T::words( (string) $T::render( $service_page ) );
	$length   = is_array( $analysis ) ? ( array_column( $analysis['checks'], 'detail', 'id' )['content_length'] ?? '' ) : '';
	digi_check( is_array( $analysis ) && 'design' === $analysis['content_source'] && 'stale' === $analysis['stored_text'] && $words > 20 && 0 === strpos( $length, $words . ' palabras' ), "T3: analyze-post analiza el diseño actual ($words palabras): $length" );
	digi_check( $mode === $plugin->dynamic_tags->get_parsing_mode(), 'T3: el constructor queda como estaba tras leer el diseño' );

	// Otras páginas: una del editor, una que dejó de ser del constructor y una del constructor sin texto.
	$classic = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Aviso', 'post_content' => '<p>Texto escrito en el editor de WordPress.</p>' ) );
	$former  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Antes del constructor', 'post_content' => '<p>Texto vigente escrito en el editor.</p>' ) );
	update_post_meta( $former, '_elementor_data', wp_slash( wp_json_encode( $design( 'Diseño viejo', '<p>Diseño que ya no se usa.</p>', array() ) ) ) );
	$image   = $create( 'Sin texto', array( $box( 'cimg01', array( $widget( 'img001', 'spacer', array() ) ) ) ) );
	global $wpdb;
	$wpdb->update( $wpdb->posts, array( 'post_content' => '<p>Texto que no debe perderse.</p>' ), array( 'ID' => $image ) ); clean_post_cache( $image );
	// Una administradora sin HTML sin filtrar (como en una red): WordPress filtra lo que guarda.
	$html_page = $create( 'Con mapa', $design( 'Dónde estamos', '<p style="color:#c00">Ven a vernos & tómate un café.</p>', array( $widget( 'map001', 'html', array( 'html' => '<iframe src="https://mapa.invalid/"></iframe><p>Ruta C:\\sitio</p>' ) ) ) ) );
	$wpdb->update( $wpdb->posts, array( 'post_content' => '<p>Dirección anterior.</p>' ), array( 'ID' => $html_page ) ); clean_post_cache( $html_page );
	update_post_meta( $html_page, '_wp_page_template', 'plantilla-de-otro-tema.php' ); // WordPress la daría por inválida y pondría «default».
	// Una entrada programada cuya hora ya pasó sin publicarse: guardarla la publicaría.
	$missed = $create( 'Programada', $design( 'Lanzamiento', '<p>Texto nuevo del lanzamiento.</p>', array() ), '', 'draft' );
	$wpdb->update( $wpdb->posts, array( 'post_content' => '<p>Texto viejo del lanzamiento.</p>', 'post_status' => 'future', 'post_date' => '2020-01-01 10:00:00', 'post_date_gmt' => '2020-01-01 16:00:00' ), array( 'ID' => $missed ) ); clean_post_cache( $missed );
	// Sólo cambió a dónde va un enlace: el texto que se lee es el mismo.
	$link_page = $create( 'Contacto', $design( 'Contacto', '<p>Escríbenos <a href="https://ejemplo.invalid/contacto/">aquí</a>.</p>', array() ) );
	$wpdb->update( $wpdb->posts, array( 'post_content' => str_replace( '/contacto/', '/contacto-viejo/', get_post( $link_page )->post_content ) ), array( 'ID' => $link_page ) ); clean_post_cache( $link_page );

	$snapshot = function( $id ) { $p = get_post( $id ); return array( $p->post_content, $p->post_modified, $p->post_status, $p->post_name, get_post_meta( $id, '_elementor_data', true ), get_post_meta( $id, '_wp_page_template', true ), count( wp_get_post_revisions( $id ) ) ); };
	$ids  = array( $service_page, $classic, $former, $image, $html_page, $missed, $link_page );
	$snap = array(); foreach ( $ids as $id ) $snap[ $id ] = $snapshot( $id );
	$dry  = $run( 'refresh-content-text', array( 'limit' => 50 ) );
	$rows = is_array( $dry ) ? array_column( $dry['pages'], 'result', 'post_id' ) : array();
	digi_check( is_array( $dry ) && false === $dry['applied'] && 'stale' === ( $rows[ $service_page ] ?? '' ) && 'stale' === ( $rows[ $html_page ] ?? '' ) && ! isset( $rows[ $missed ] ) && 'stale' === ( $rows[ $link_page ] ?? '' ) && 'empty' === ( $rows[ $image ] ?? '' ) && ! isset( $rows[ $classic ] ) && ! isset( $rows[ $former ] ) && true === $dry['done'], 'T4: sin apply dice cuáles quedaron atrás: ' . wp_json_encode( $rows ) );
	$same = true; foreach ( $ids as $id ) { clean_post_cache( $id ); if ( $snap[ $id ] !== $snapshot( $id ) ) $same = false; }
	digi_check( $same, 'T4: sin apply no cambia nada (texto, fecha, estado, diseño, plantilla ni revisiones)' );

	sleep( 1 );
	$filter = function( $caps, $cap ) { return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps; };
	add_filter( 'map_meta_cap', $filter, 10, 2 );
	wp_set_current_user( 1 ); kses_init();
	$post_before = $GLOBALS['post'] ?? null;
	// La entrada completa (todas sus columnas menos post_content) de lo que se va a rehacer, y otro plugin que al guardar
	// quiere poner un extracto y cambiar el título (como el extracto automático de IA Tools en una petición REST).
	$row = function( $id ) { clean_post_cache( $id ); $p = get_post( $id )->to_array(); unset( $p['post_content'] ); return $p; };
	$rewritten = array( $service_page, $html_page, $link_page );
	$entries   = array(); foreach ( $rewritten as $id ) $entries[ $id ] = $row( $id );
	$meddle    = function( $data ) { $data['post_excerpt'] = 'Extracto puesto por otro plugin'; $data['post_title'] .= ' (cambiado)'; return $data; };
	add_filter( 'wp_insert_post_data', $meddle, 20 );
	$done = $run( 'refresh-content-text', array( 'limit' => 50, 'apply' => true ) );
	remove_filter( 'wp_insert_post_data', $meddle, 20 );
	foreach ( $rewritten as $id ) { $now = $row( $id ); digi_check( $entries[ $id ] === $now, "T5: de la entrada $id sólo cambia post_content (estado, enlace, título, extracto y fechas iguales): " . wp_json_encode( array_diff_assoc( array_map( 'wp_json_encode', $now ), array_map( 'wp_json_encode', $entries[ $id ] ) ) ) ); }
	digi_check( '' === get_post( $service_page )->post_excerpt && 'Diseño web' === get_post( $service_page )->post_title && 'publish' === get_post( $service_page )->post_status, 'T5: ni el extracto ni el título que quería poner otro plugin: ' . get_post( $service_page )->post_title );
	digi_check( false === has_filter( 'wp_insert_post_data', $meddle ) && empty( $GLOBALS['wp_filter']['wp_insert_post_data']->callbacks[ PHP_INT_MAX ] ), 'T5: el filtro que conserva la entrada se retira al terminar' );
	$rows = is_array( $done ) ? array_column( $done['pages'], 'result', 'post_id' ) : array();
	digi_check( is_array( $done ) && true === $done['applied'] && 'updated' === ( $rows[ $service_page ] ?? '' ) && 'updated' === ( $rows[ $html_page ] ?? '' ) && ! isset( $rows[ $missed ] ) && 'updated' === ( $rows[ $link_page ] ?? '' ) && 'empty' === ( $rows[ $image ] ?? '' ) && 0 === $done['failed'], 'T5: con apply rehace las atrasadas: ' . wp_json_encode( $rows ) );
	foreach ( $ids as $id ) clean_post_cache( $id );
	$after = $snapshot( $service_page );
	digi_check( false !== strpos( $after[0], 'cargan en un segundo' ) && false === strpos( $after[0], 'rápidos y claros' ) && false !== strpos( $after[0], 'Cuánto tarda un sitio web' ), 'T5: el texto guardado dice lo que dice el diseño' );
	digi_check( $after[4] === $snap[ $service_page ][4] && $after[2] === $snap[ $service_page ][2] && $after[3] === $snap[ $service_page ][3] && $after[1] === $snap[ $service_page ][1], 'T5: el diseño, el estado, el enlace y la fecha de modificación no cambian: ' . $after[1] . ' / ' . $snap[ $service_page ][1] );
	digi_check( $snap[ $missed ] === $snapshot( $missed ) && 'future' === get_post( $missed )->post_status && false === wp_next_scheduled( 'publish_future_post', array( $missed ) ), 'T5: una entrada programada cuya hora ya pasó no se revisa, no se guarda y no queda programada su publicación' );
	$asked = $run( 'refresh-content-text', array( 'post_id' => $missed, 'apply' => true ) );
	digi_check( is_wp_error( $asked ) && $snap[ $missed ] === $snapshot( $missed ), 'T5: tampoco pidiéndola por su ID' );
	digi_check( 'plantilla-de-otro-tema.php' === get_post_meta( $html_page, '_wp_page_template', true ), 'T5: una plantilla de página que WordPress daría por inválida se queda como estaba: ' . get_post_meta( $html_page, '_wp_page_template', true ) );
	digi_check( false !== strpos( get_post( $link_page )->post_content, '/contacto/' ) && false === strpos( get_post( $link_page )->post_content, 'contacto-viejo' ), 'T5: la página en la que sólo cambió un enlace también se rehace' );
	digi_check( 'elementor_canvas' === $after[5], 'T5: la plantilla de página se conserva: ' . wp_json_encode( $after[5] ) );
	digi_check( $after[6] > $snap[ $service_page ][6] || ! wp_revisions_enabled( get_post( $service_page ) ), 'T5: WordPress guarda su revisión del guardado (el texto anterior lo guarda aparte la herramienta: T9)' );
	digi_check( $snap[ $classic ] === $snapshot( $classic ) && $snap[ $former ] === $snapshot( $former ) && $snap[ $image ] === $snapshot( $image ), 'T5: la página del editor, la que dejó de ser del constructor y el diseño sin texto no se tocan' );
	$stored_html = get_post( $html_page )->post_content;
	digi_check( false === strpos( $stored_html, '<iframe' ) && false === strpos( $stored_html, 'Dirección anterior' ) && false !== strpos( $stored_html, 'tómate un café' ), 'T5: WordPress filtró lo guardado (sin iframe) y el texto es el nuevo: ' . $stored_html );
	digi_check( $mode === $plugin->dynamic_tags->get_parsing_mode() && ( $GLOBALS['post'] ?? null ) === $post_before, 'T5: el constructor y la petición quedan como estaban' );
	$again = $run( 'refresh-content-text', array( 'limit' => 50, 'apply' => true ) );
	digi_check( is_array( $again ) && 0 === $again['updated'] && 0 === $again['stale'], 'T6: repetirlo no vuelve a guardar nada, aunque lo guardado pasó por los filtros de WordPress: ' . wp_json_encode( is_array( $again ) ? array_column( $again['pages'], 'result', 'post_id' ) : $again ) );
	remove_filter( 'map_meta_cap', $filter, 10 );
	wp_set_current_user( 1 ); kses_init();
	$current = $run( 'analyze-post', array( 'post_id' => $service_page ) );
	digi_check( is_array( $current ) && 'current' === $current['stored_text'], 'T6: analyze-post ya la ve al día' );
	$plain = $run( 'analyze-post', array( 'post_id' => $classic ) );
	digi_check( is_array( $plain ) && 'stored' === $plain['content_source'] && 'not_built' === $plain['stored_text'], 'T6: una página del editor se analiza con su texto' );
	// Por lotes de una página hasta terminar.
	$cursor = 0; $turns = 0; $seen = 0;
	do { $batch = $run( 'refresh-content-text', array( 'limit' => 1, 'after_id' => $cursor ) ); $turns++; $seen += is_array( $batch ) ? $batch['checked'] : 0; $cursor = is_array( $batch ) ? $batch['next_after_id'] : null; } while ( null !== $cursor && $turns < 40 );
	digi_check( is_array( $batch ) && true === $batch['done'] && $seen === $batch['total'] && $seen >= 7, "T7: los lotes recorren las $seen páginas del constructor y terminan en $turns llamadas" );
	// Sin poder administrar el sitio.
	$editor = wp_insert_user( array( 'user_login' => 'editora', 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
	wp_set_current_user( $editor );
	$denied = $run( 'refresh-content-text', array( 'apply' => true ) );
	digi_check( is_wp_error( $denied ), 'T8: una editora no puede rehacer el texto guardado del sitio' );
	wp_set_current_user( 1 );
	$log = array_values( array_filter( (array) get_option( 'digitalisimo_seo_ability_log', array() ), function( $row ) { return 'content' === ( $row['part'] ?? '' ); } ) );
	digi_check( 3 === count( $log ), 'T8: el registro de cambios anota las tres páginas rehechas: ' . count( $log ) );

	// --- Lo que pidió la revisión crítica, en WordPress de verdad ---
	$stale = function( $title, $stored, array $elements ) use ( $create, $wpdb ) { $id = $create( $title, $elements ); $wpdb->update( $wpdb->posts, array( 'post_content' => $stored ), array( 'ID' => $id ) ); clean_post_cache( $id ); return $id; };
	$one   = function( array $input ) use ( $run ) { $r = $run( 'refresh-content-text', $input ); return is_array( $r ) && isset( $r['pages'][0] ) ? $r['pages'][0] : array( 'result' => is_wp_error( $r ) ? $r->get_error_code() : 'sin respuesta' ); };
	$only  = function( $html ) use ( $widget, $box ) { return array( $box( 'c' . substr( md5( $html ), 0, 6 ), array( $widget( 't' . substr( md5( $html ), 0, 6 ), 'text-editor', array( 'editor' => $html ) ) ) ) ); };

	// T9: freno al encogimiento y deshacer propio.
	$long_text = str_repeat( "<p>Texto largo de otra página, con C:\\ruta y «comillas», que aquí ya no va.</p>\n", 60 );
	$shrinks   = $stale( 'Guarda el texto de otra página', $long_text, $only( '<p>Diseño con poco texto.</p>' ) );
	$entry     = $row( $shrinks );
	$r         = $one( array( 'post_id' => $shrinks, 'apply' => true ) );
	clean_post_cache( $shrinks );
	digi_check( 'shrunk' === $r['result'] && $long_text === get_post( $shrinks )->post_content, 'T9: un texto que se encoge a menos de la mitad no se aplica sin force: ' . wp_json_encode( $r ) );
	$r = $one( array( 'post_id' => $shrinks, 'apply' => true, 'force' => true ) );
	clean_post_cache( $shrinks );
	$rewritten_text = get_post( $shrinks )->post_content;
	digi_check( 'updated' === $r['result'] && true === ( $r['can_undo'] ?? null ) && false !== strpos( $rewritten_text, 'Diseño con poco texto' ) && $entry === $row( $shrinks ), 'T9: con force sí, y se puede deshacer: ' . wp_json_encode( $r ) );
	$saved = get_option( 'digitalisimo_seo_text_undo_' . $shrinks );
	$auto  = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'digitalisimo_seo_text_undo_' . $shrinks ) );
	digi_check( is_array( $saved ) && $long_text === $saved['content'] && sha1( $rewritten_text ) === $saved['written'] && in_array( $auto, array( 'no', 'off', 'auto-off' ), true ), 'T9: el texto anterior queda guardado aparte, sin autoload: ' . $auto );
	$undone = $run( 'revert-post-seo', array( 'post_id' => $shrinks ) );
	clean_post_cache( $shrinks );
	digi_check( is_array( $undone ) && in_array( 'content_text', (array) $undone['restored'], true ) && empty( $undone['warnings'] ) && $long_text === get_post( $shrinks )->post_content && $entry === $row( $shrinks ) && false === get_option( 'digitalisimo_seo_text_undo_' . $shrinks ), 'T9: revert-post-seo devuelve el texto anterior letra por letra y nada más cambia: ' . wp_json_encode( is_wp_error( $undone ) ? $undone->get_error_message() : array_diff_key( $undone, array( 'seo' => 1 ) ) ) );
	// Deshacer no pisa un texto que cambió después.
	$one( array( 'post_id' => $shrinks, 'apply' => true, 'force' => true ) );
	$wpdb->update( $wpdb->posts, array( 'post_content' => '<p>Texto que alguien guardó después.</p>' ), array( 'ID' => $shrinks ) ); clean_post_cache( $shrinks );
	$kept = $run( 'revert-post-seo', array( 'post_id' => $shrinks ) );
	clean_post_cache( $shrinks );
	digi_check( is_array( $kept ) && 'content_text_not_restored' === ( $kept['warnings'][0]['code'] ?? '' ) && '<p>Texto que alguien guardó después.</p>' === get_post( $shrinks )->post_content, 'T9: si el texto cambió después de rehacerlo, deshacer no lo pisa y lo avisa' );

	// Un título pasa por el pintado normal del widget (el editor de texto imprime su ajuste tal cual): ahí se engancha «la otra petición».
	$title_only = function( $text ) use ( $widget, $box ) { return array( $box( 'c' . substr( md5( $text ), 0, 6 ), array( $widget( 'h' . substr( md5( $text ), 0, 6 ), 'heading', array( 'title' => $text, 'header_size' => 'h2' ) ) ) ) ); };
	// T10: la entrada de AHORA. Otra petición cambia la página en la base (sin tocar la caché de ésta) mientras se pinta el diseño.
	$meanwhile = function( $target, array $change ) use ( $wpdb ) { $hits = 0; $hook = function() use ( &$hits, $target, $change, $wpdb ) { if ( get_the_ID() !== $target || $hits++ ) return; $wpdb->update( $wpdb->posts, $change, array( 'ID' => $target ) ); }; add_action( 'elementor/widget/before_render_content', $hook ); return function() use ( $hook, &$hits ) { remove_action( 'elementor/widget/before_render_content', $hook ); return $hits; }; };
	$trashed = $stale( 'Se va a la papelera', '<p>Texto viejo de la página.</p>', $title_only( 'Texto nuevo de la página.' ) );
	$stop    = $meanwhile( $trashed, array( 'post_status' => 'trash' ) );
	$r       = $one( array( 'post_id' => $trashed, 'apply' => true ) );
	$hits    = $stop();
	clean_post_cache( $trashed );
	digi_check( $hits > 0 && 'changed' === $r['result'] && 'trash' === get_post( $trashed )->post_status && '<p>Texto viejo de la página.</p>' === get_post( $trashed )->post_content, 'T10: una página que otra petición mandó a la papelera mientras se revisaba no se guarda ni vuelve a publicarse: ' . wp_json_encode( array( $r['result'], get_post( $trashed )->post_status, $hits ) ) );
	$retitled = $stale( 'Título con errata', '<p>Texto viejo de la página.</p>', $title_only( 'Texto nuevo de la página.' ) );
	$stop     = $meanwhile( $retitled, array( 'post_title' => 'Título corregido', 'post_status' => 'draft', 'post_password' => '' ) );
	$r        = $one( array( 'post_id' => $retitled, 'apply' => true ) );
	$hits     = $stop();
	clean_post_cache( $retitled );
	$now = get_post( $retitled );
	digi_check( $hits > 0 && 'updated' === $r['result'] && 'Título corregido' === $now->post_title && 'draft' === $now->post_status && false !== strpos( $now->post_content, 'Texto nuevo' ), 'T10: lo que otra petición cambió mientras tanto (título, estado) no se revierte al guardar el texto: ' . wp_json_encode( array( $r['result'], $now->post_title, $now->post_status ) ) );
	$resaved = $stale( 'La guarda el editor', '<p>Texto viejo de la página.</p>', $title_only( 'Texto nuevo de la página.' ) );
	$stop    = $meanwhile( $resaved, array( 'post_content' => '<p>Texto que acaba de guardar el editor.</p>' ) );
	$r       = $one( array( 'post_id' => $resaved, 'apply' => true ) );
	$stop();
	clean_post_cache( $resaved );
	digi_check( 'changed' === $r['result'] && '<p>Texto que acaba de guardar el editor.</p>' === get_post( $resaved )->post_content, 'T10: un texto guardado por otra petición mientras se revisaba no se pisa: ' . $r['result'] );

	// T11: lo guardado es lo verificado. El constructor vuelve a pintar al guardar: si esa vez dice otra cosa, vuelve el texto anterior.
	$flaky  = $stale( 'El tercer pintado dice otra cosa', "<p>Texto anterior con C:\\ruta.</p>", $title_only( 'Texto estable del diseño.' ) );
	$passes = 0;
	$third  = function( $content ) use ( &$passes, $flaky ) { return get_the_ID() === $flaky && ++$passes >= 3 ? '<p>Otra cosa que nadie verificó.</p>' : $content; };
	add_filter( 'elementor/widget/render_content', $third );
	$r = $one( array( 'post_id' => $flaky, 'apply' => true ) );
	remove_filter( 'elementor/widget/render_content', $third );
	clean_post_cache( $flaky );
	digi_check( 3 === $passes && 'failed' === $r['result'] && 'mismatch' === ( $r['detail'] ?? '' ) && true === ( $r['restored'] ?? null ) && "<p>Texto anterior con C:\\ruta.</p>" === get_post( $flaky )->post_content && false === get_option( 'digitalisimo_seo_text_undo_' . $flaky ), "T11: si lo guardado no dice lo verificado se devuelve el texto anterior letra por letra ($passes pintados): " . wp_json_encode( $r ) );

	// T12: un gancho save_post de otro plugin falla después de escribir.
	$hooked = $stale( 'Con un gancho que falla', '<p>Texto viejo de la página.</p>', $only( '<p>Texto nuevo de la página.</p>' ) );
	$boom   = function( $id ) use ( $hooked ) { if ( (int) $id === $hooked ) throw new RuntimeException( 'Un gancho save_post de otro plugin falla.' ); };
	add_action( 'save_post', $boom, 99 );
	$r = $one( array( 'post_id' => $hooked, 'apply' => true ) );
	remove_action( 'save_post', $boom, 99 );
	clean_post_cache( $hooked );
	digi_check( 'updated' === $r['result'] && true === ( $r['hook_error'] ?? null ) && true === ( $r['can_undo'] ?? null ) && false !== strpos( get_post( $hooked )->post_content, 'Texto nuevo' ), 'T12: si un gancho de guardado falla después de escribir se informa lo que quedó (guardado, con hook_error), no «failed»: ' . wp_json_encode( $r ) );
	digi_check( $mode === $plugin->dynamic_tags->get_parsing_mode() && ( $GLOBALS['post'] ?? null ) === $post_before && empty( $GLOBALS['wp_filter']['wp_insert_post_data']->callbacks[ PHP_INT_MAX ] ), 'T12: y el constructor, la petición y los filtros quedan como estaban' );
}
$out += array( 'checks' => count( $checks ), 'failures' => count( $failed ), 'failed' => $failed );
file_put_contents( $dir . '/result.json', wp_json_encode( $out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
