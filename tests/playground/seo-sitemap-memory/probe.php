<?php
/**
 * Pasos de seo-sitemap-memory.sh. Cada paso es una petición PHP propia en un WordPress individual real (SQLite).
 *   setup   activa SEO;
 *   small   un sitio chico (páginas, entradas con categorías, imagen destacada, adjunto excluido, contraseña, noindex,
 *           noticias y vídeo): la salida de cada mapa es idéntica a la del código anterior (old-sitemap.php, la clase de
 *           origin/main con otro nombre);
 *   seed    DIGI_SEED entradas más, cada una con 100 KB de `_elementor_data`, su imagen destacada y una imagen propia
 *           en el contenido;
 *   old     el código anterior genera /articulos.xml completo y anota su pico de memoria;
 *   new     el código nuevo genera /articulos.xml (las 2 000 primeras) y el archivo entero (todas, como antes), anota su
 *           pico y compara las URL con las del código anterior.
 * Escribe sus comprobaciones en result.jsonl, las cifras en memory.jsonl y los avisos de PHP de SEO en fatal.log.
 */
$step = getenv( 'DIGI_STEP' );
$dir  = '/wordpress/wp-content/probe';
ini_set( 'memory_limit', '2048M' );
set_error_handler( function( $no, $str, $file, $line ) use ( $dir ) {
	if ( ! ( error_reporting() & $no ) ) return false;
	if ( ( false !== strpos( $file, 'digitalisimo-seo' ) || false !== strpos( $file, 'old-sitemap' ) ) && ! ( $no & ( E_DEPRECATED | E_USER_DEPRECATED ) ) ) file_put_contents( $dir . '/fatal.log', "[$no] $str en $file:$line\n", FILE_APPEND );
	return false;
} );
register_shutdown_function( function() use ( $dir, $step ) {
	$e = error_get_last();
	if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) file_put_contents( $dir . '/fatal.log', "[$step] {$e['message']} en {$e['file']}:{$e['line']}\n", FILE_APPEND );
} );
function digi_check( $ok, $what ) {
	file_put_contents( '/wordpress/wp-content/probe/result.jsonl', json_encode( array( 'step' => getenv( 'DIGI_STEP' ), 'ok' => (bool) $ok, 'what' => $what ) ) . "\n", FILE_APPEND );
}
function digi_memory( $what, $mb, $urls ) {
	file_put_contents( '/wordpress/wp-content/probe/memory.jsonl', json_encode( array( 'what' => $what, 'peak_mb' => $mb, 'urls' => $urls ) ) . "\n", FILE_APPEND );
}
if ( 'setup' === $step ) {
	require '/wordpress/wp-load.php';
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	$result = activate_plugin( 'digitalisimo-seo/digitalisimo-integrations.php' );
	digi_check( ! is_wp_error( $result ), 'El plugin se activa' );
	$GLOBALS['wp_rewrite']->set_permalink_structure( '/%category%/%postname%/' );
	flush_rewrite_rules( false );
	$options = (array) get_option( 'digitalisimo_integrations_options', array() );
	$options['seo_sitemap_news_enabled']  = 1;
	$options['seo_sitemap_video_enabled'] = 1;
	update_option( 'digitalisimo_integrations_options', $options );
	return;
}
require '/wordpress/wp-load.php';
require_once $dir . '/old-sitemap.php';
wp_set_current_user( 0 );
global $wpdb;
$new = 'Digitalisimo_Integrations_Sitemap';
$old = 'Digitalisimo_Integrations_Sitemap_Old';
function digi_out( callable $fn ) { ob_start(); $fn(); return ob_get_clean(); }
function digi_locs( $xml ) { preg_match_all( '#<loc>([^<]+)</loc>#', $xml, $m ); return $m[1]; }

if ( 'small' === $step ) {
	$uploads = wp_get_upload_dir();
	$cat     = wp_insert_term( 'Deportes', 'category' );
	$photo   = function( $name, $exclude = false ) use ( $uploads ) {
		$id = wp_insert_attachment( array( 'post_title' => $name, 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ), '2026/12/' . $name . '.jpg' );
		update_post_meta( $id, '_wp_attached_file', '2026/12/' . $name . '.jpg' );
		if ( $exclude ) update_post_meta( $id, 'digitalisimo_seo_sitemap_exclude', '1' );
		return $id;
	};
	$front = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inicio', 'post_name' => 'inicio' ) );
	$about = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Nosotros', 'post_name' => 'nosotros', 'post_content' => '<img src="' . $uploads['baseurl'] . '/2026/12/equipo.jpg"><img src="https://otro.test/x.jpg">' ) );
	wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Historia', 'post_name' => 'historia', 'post_parent' => $about ) );
	wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Privada', 'post_name' => 'privada', 'post_password' => 'x' ) );
	for ( $i = 1; $i <= 12; $i++ ) {
		$id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Nota chica ' . $i, 'post_name' => 'nota-chica-' . $i, 'post_category' => $i % 2 ? array( $cat['term_id'] ) : array(), 'post_content' => '<p>Texto</p><img src="' . $uploads['baseurl'] . '/2026/12/cuerpo-' . $i . '.jpg">' ) );
		if ( $i % 3 ) update_post_meta( $id, '_thumbnail_id', $photo( 'destacada-' . $i, 4 === $i ) );
		if ( 5 === $i ) update_post_meta( $id, '_elementor_data', str_repeat( '[]', 1000 ) );
		if ( 7 === $i ) update_post_meta( $id, 'digitalisimo_seo_robots', 'noindex' );
		if ( 8 === $i ) update_post_meta( $id, Digitalisimo_Integrations_Video::META, array( 'name' => 'Vídeo', 'description' => 'Un vídeo.', 'thumbnailUrl' => $uploads['baseurl'] . '/v.jpg', 'contentUrl' => $uploads['baseurl'] . '/v.mp4', 'uploadDate' => '2026-12-01' ) );
	}
	wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Con clave', 'post_name' => 'con-clave', 'post_password' => 'x' ) );
	wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Borrador', 'post_name' => 'borrador' ) );
	foreach ( array( 'posts' => 0, 'page' => $front ) as $show => $page ) {
		update_option( 'show_on_front', $show );
		update_option( 'page_on_front', $page );
		foreach ( array( 'page', 'post' ) as $type ) {
			$a = digi_out( function() use ( $old, $type ) { $old::urls_xml( array( $type ) ); } );
			$b = digi_out( function() use ( $new, $type ) { $new::urls_xml( array( $type ) ); } );
			$c = digi_out( function() use ( $new, $type ) { $new::urls_xml( array( $type ), 1 ); } );
			digi_check( $a === $b && $a === $c && substr_count( $a, '<url>' ) >= 2, "Portada {$show}: el archivo de {$type} es idéntico al anterior (" . substr_count( $a, '<url>' ) . ' URL, ' . substr_count( $a, '<image:image>' ) . ' imágenes)' );
		}
		$a = digi_out( function() use ( $old ) { $old::urls_xml( array_keys( $old::filenames() ) ); } );
		$b = digi_out( function() use ( $new ) { $new::urls_xml( array_keys( $new::filenames() ) ); } );
		digi_check( $a === $b, "Portada {$show}: el urlset único de una red es idéntico al anterior" );
		$a = digi_out( function() use ( $old ) { $old::index_xml(); } );
		$b = digi_out( function() use ( $new ) { $new::index_xml(); } );
		digi_check( $a === $b, "Portada {$show}: el índice es idéntico al anterior" );
	}
	$xml = digi_out( function() use ( $new ) { $new::urls_xml( array( 'post' ) ); } );
	digi_check( false !== strpos( $xml, '/deportes/nota-chica-1/' ) && false === strpos( $xml, 'nota-chica-7' ) && false === strpos( $xml, 'con-clave' ) && false === strpos( $xml, 'destacada-4' ) && false !== strpos( $xml, 'destacada-5' ), 'Categoría en el permalink, noindex, contraseña y adjunto excluido como siempre' );
	$a = digi_out( function() use ( $old ) { $old::news_xml(); } );
	$b = digi_out( function() use ( $new ) { $new::news_xml(); } );
	// Once entradas chicas indexables y la de ejemplo de WordPress, todas de las últimas 48 h.
	digi_check( $a === $b && 12 === substr_count( $a, '<news:news>' ), 'El sitemap de noticias es idéntico al anterior (' . substr_count( $a, '<news:news>' ) . ' noticias, ' . ( $a === $b ? 'idénticos' : 'distintos' ) . ')' );
	$a = digi_out( function() use ( $old ) { $old::video_xml(); } );
	$b = digi_out( function() use ( $new ) { $new::video_xml(); } );
	digi_check( $a === $b && 1 === substr_count( $a, '<video:video>' ), 'El sitemap de vídeo es idéntico al anterior' );
	update_option( 'show_on_front', 'posts' );
	return;
}

if ( 'seed' === $step ) {
	$count = (int) ( getenv( 'DIGI_SEED' ) ?: 2500 );
	$big   = str_repeat( '{"id":"a1b2c3","elType":"widget","settings":{"title":"Texto de ejemplo"}},', 1400 ); // ~100 KB
	$base  = wp_get_upload_dir()['baseurl'];
	$now   = time();
	$wpdb->query( 'BEGIN' );
	for ( $i = 1; $i <= $count; $i++ ) {
		$date = gmdate( 'Y-m-d H:i:s', $now - 86400 * 3 - $i * 60 );
		$wpdb->insert( $wpdb->posts, array( 'post_author' => 1, 'post_date' => $date, 'post_date_gmt' => $date, 'post_content' => '', 'post_title' => 'Foto ' . $i, 'post_excerpt' => '', 'post_status' => 'inherit', 'post_name' => 'foto-g' . $i, 'post_type' => 'attachment', 'post_mime_type' => 'image/jpeg', 'post_modified' => $date, 'post_modified_gmt' => $date, 'to_ping' => '', 'pinged' => '', 'post_content_filtered' => '', 'guid' => $base . '/2026/12/foto-g' . $i . '.jpg' ) );
		$attachment = (int) $wpdb->insert_id;
		$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $attachment, 'meta_key' => '_wp_attached_file', 'meta_value' => '2026/12/foto-g' . $i . '.jpg' ) );
		$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $attachment, 'meta_key' => '_wp_attachment_metadata', 'meta_value' => serialize( array( 'width' => 1200, 'height' => 800, 'file' => '2026/12/foto-g' . $i . '.jpg', 'sizes' => array() ) ) ) );
		$wpdb->insert( $wpdb->posts, array( 'post_author' => 1, 'post_date' => $date, 'post_date_gmt' => $date, 'post_content' => str_repeat( '<p>Párrafo de la nota.</p>', 80 ) . '<img src="' . $base . '/2026/12/cuerpo-g' . $i . '.jpg">', 'post_title' => 'Nota ' . $i, 'post_excerpt' => '', 'post_status' => 'publish', 'post_name' => 'nota-g' . $i, 'post_type' => 'post', 'post_modified' => $date, 'post_modified_gmt' => $date, 'to_ping' => '', 'pinged' => '', 'post_content_filtered' => '', 'guid' => home_url( '/?p=' . $i ) ) );
		$post = (int) $wpdb->insert_id;
		$wpdb->insert( $wpdb->term_relationships, array( 'object_id' => $post, 'term_taxonomy_id' => 1 ) );
		$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $post, 'meta_key' => '_thumbnail_id', 'meta_value' => (string) $attachment ) );
		$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $post, 'meta_key' => '_elementor_data', 'meta_value' => $big . $i ) );
		$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $post, 'meta_key' => '_elementor_edit_mode', 'meta_value' => 'builder' ) );
	}
	$wpdb->query( 'COMMIT' );
	wp_cache_flush();
	$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish'" );
	digi_check( $total >= $count, "Sitio grande sembrado: {$total} entradas publicadas con ~100 KB de _elementor_data cada una" );
	return;
}

if ( 'old' === $step || 'new' === $step ) {
	$class = 'old' === $step ? $old : $new;
	if ( function_exists( 'memory_reset_peak_usage' ) ) memory_reset_peak_usage();
	$base = memory_get_usage();
	$t    = microtime( true );
	$xml  = digi_out( function() use ( $class ) { $class::urls_xml( array( 'post' ) ); } );
	$mb   = round( ( memory_get_peak_usage() - $base - strlen( $xml ) ) / 1048576, 1 );
	$urls = substr_count( $xml, '<url>' );
	digi_memory( $step . ': archivo de artículos completo (' . round( microtime( true ) - $t, 1 ) . ' s)', $mb, $urls );
	file_put_contents( $dir . '/locs-' . $step . '.txt', implode( "\n", digi_locs( $xml ) ) );
	file_put_contents( $dir . '/images-' . $step . '.txt', (string) substr_count( $xml, '<image:image>' ) );
	if ( 'old' === $step ) return;
	wp_cache_flush();
	if ( function_exists( 'memory_reset_peak_usage' ) ) memory_reset_peak_usage();
	$base  = memory_get_usage();
	$t     = microtime( true );
	$first = digi_out( function() use ( $new ) { $new::urls_xml( array( 'post' ), 1 ); } );
	$mb2   = round( ( memory_get_peak_usage() - $base - strlen( $first ) ) / 1048576, 1 );
	digi_memory( 'new: articulos.xml, primer archivo (' . round( microtime( true ) - $t, 1 ) . ' s)', $mb2, substr_count( $first, '<url>' ) );
	digi_check( $mb < 48, "El archivo completo de {$urls} entradas sube la memoria {$mb} MB (menos de 48)" );
	digi_check( 2000 === substr_count( $first, '<url>' ), 'articulos.xml lleva las 2 000 primeras' );
	$pages = $new::pages( 'post' );
	$all   = array();
	for ( $page = 1; $page <= $pages; $page++ ) $all = array_merge( $all, digi_locs( digi_out( function() use ( $new, $page ) { $new::urls_xml( array( 'post' ), $page ); } ) ) );
	$old_locs = file_exists( $dir . '/locs-old.txt' ) ? explode( "\n", file_get_contents( $dir . '/locs-old.txt' ) ) : null;
	digi_check( null === $old_locs || $old_locs === digi_locs( $xml ), 'El archivo completo tiene las mismas URL e imágenes que el del código anterior, en el mismo orden' );
	digi_check( null === $old_locs || file_get_contents( $dir . '/images-old.txt' ) === file_get_contents( $dir . '/images-new.txt' ), 'El mismo número de imágenes que el código anterior' );
	digi_check( digi_locs( $xml ) === $all, "Los {$pages} archivos numerados juntos dan exactamente el archivo completo" );
	$index = digi_out( function() use ( $new ) { $new::index_xml(); } );
	digi_check( false !== strpos( $index, home_url( '/articulos.xml' ) ) && false !== strpos( $index, home_url( '/articulos-' . $pages . '.xml' ) ) && false === strpos( $index, home_url( '/articulos-' . ( $pages + 1 ) . '.xml' ) ), "El índice lista articulos.xml … articulos-{$pages}.xml" );
	return;
}
