<?php
/**
 * Sonda de tests/playground/security-comments-load.sh (sólo existe en el Playground de la prueba): siembra comentarios
 * directo en la base SQLite, conduce la limpieza tramo a tramo (una petición por tramo, como la barra de progreso) con
 * los límites de un hosting modesto y cuenta lo que queda. Responde JSON.
 */
defined( 'ABSPATH' ) || exit;

add_action( 'init', static function () {
	if ( empty( $_GET['digi_probe'] ) ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$op = sanitize_key( $_GET['digi_probe'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	@ini_set( 'memory_limit', '128M' );
	@ini_set( 'max_execution_time', '30' );
	$t0 = microtime( true );
	wp_set_current_user( 1 );
	$out = array( 'op' => $op );
	$C   = 'Digitalisimo\\Security\\Comments\\Cleaner';
	global $wpdb;
	if ( 'ping' === $op ) {
		$out['ready'] = class_exists( $C );
	} elseif ( 'seed' === $op ) {
		$out += digi_probe_seed( absint( $_GET['from'] ?? 1 ), absint( $_GET['n'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	} elseif ( 'start' === $op ) {
		$job = $C::start( sanitize_key( $_GET['kind'] ?? '' ), array( 'filter' => sanitize_key( $_GET['filter'] ?? '' ), 'run' => sanitize_text_field( wp_unslash( $_GET['run'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$out['error'] = is_wp_error( $job ) ? $job->get_error_message() : '';
		$out['id']    = is_array( $job ) ? $job['id'] : '';
	} elseif ( 'step' === $op ) {
		$job             = $C::step( 8 );
		$out['progress'] = $C::progress( $job );
		$out['lock']     = (string) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'digitalisimo_security_comments_lock'" );
	} elseif ( 'forget' === $op ) {
		// Al final: borra el respaldo de la prueba (vive en la memoria de Playground).
		$out['forgot'] = $C::forget( sanitize_text_field( wp_unslash( $_GET['run'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	} elseif ( 'verify' === $op ) {
		$c = $wpdb->comments;
		$out['total']    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c}" );
		$out['spam']     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c} WHERE comment_author_email LIKE '%@spam.example'" );
		$out['notes']    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c} WHERE comment_type = 'order_note'" );
		$out['reviews']  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c} WHERE comment_type = 'review' AND comment_author_email LIKE '%@cliente.example'" );
		$out['legit']    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c} WHERE comment_author_email LIKE '%@persona.example'" );
		$out['metas']    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->commentmeta}" );
		$out['id_sum']   = (string) $wpdb->get_var( "SELECT SUM(comment_ID) FROM {$c}" );
		$out['counts']   = array_map( 'intval', (array) $wpdb->get_col( "SELECT comment_count FROM {$wpdb->posts} WHERE post_title IN ('Entrada atacada', 'Producto') ORDER BY ID" ) );
		$out['real']     = array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c} c JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE p.post_title = 'Entrada atacada' AND c.comment_approved = '1'" ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c} c JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE p.post_title = 'Producto' AND c.comment_approved = '1'" ) );
		$out['post']     = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_title = 'Entrada atacada'" );
		$out['runs']     = $C::runs();
		$out['bots']     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c} WHERE comment_author LIKE 'Robot%'" );
		$out['bot_spam'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c} WHERE comment_author LIKE 'Robot%' AND comment_approved = 'spam'" );
		$out['human']    = (string) $wpdb->get_var( "SELECT comment_approved FROM {$c} WHERE comment_author = 'Lectora real'" );
	}
	$out['peak'] = memory_get_peak_usage( true );
	$out['secs'] = round( microtime( true ) - $t0, 2 );
	wp_send_json( $out );
}, 1 );

/** Siembra $n comentarios de spam (desde el número $from) directo en SQLite; la primera vez, también el resto. */
function digi_probe_seed( $from, $n ) {
	global $wpdb;
	$file = defined( 'FQDB' ) ? FQDB : WP_CONTENT_DIR . '/database/.ht.sqlite';
	$pdo  = new PDO( 'sqlite:' . $file );
	$pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
	$pdo->exec( 'PRAGMA synchronous = OFF' );
	$out = array();
	if ( 1 === $from ) {
		$post    = wp_insert_post( array( 'post_title' => 'Entrada atacada', 'post_status' => 'publish', 'post_content' => 'Texto.', 'comment_status' => 'open' ) );
		$product = wp_insert_post( array( 'post_title' => 'Producto', 'post_status' => 'publish', 'post_type' => 'post', 'comment_status' => 'open' ) );
		$wpdb->update( $wpdb->posts, array( 'post_type' => 'product' ), array( 'ID' => $product ) );
		$order   = wp_insert_post( array( 'post_title' => 'Pedido', 'post_status' => 'publish', 'post_type' => 'post' ) );
		$wpdb->update( $wpdb->posts, array( 'post_type' => 'shop_order' ), array( 'ID' => $order ) );
		$clean   = wp_insert_post( array( 'post_title' => 'Entrada limpia', 'post_status' => 'publish', 'post_content' => 'Para comentar.', 'comment_status' => 'open' ) );
		update_option( 'digitalisimo_probe_posts', array( $post, $product, $order, $clean ) );
		// La protección ya pasó su gracia (para probar el rechazo del envío directo) y la moderación está apagada, como en producción.
		update_option( 'digitalisimo_security_comments_since', time() - 4 * DAY_IN_SECONDS );
		update_option( 'comment_moderation', '0' );
		update_option( 'comment_previously_approved', '0' );
		clean_post_cache( $product );
		clean_post_cache( $order );
	}
	list( $post, $product, $order, $clean ) = get_option( 'digitalisimo_probe_posts' );
	$pdo->beginTransaction();
	$ins  = $pdo->prepare( "INSERT INTO {$wpdb->comments} (comment_post_ID, comment_author, comment_author_email, comment_author_url, comment_author_IP, comment_date, comment_date_gmt, comment_content, comment_karma, comment_approved, comment_agent, comment_type, comment_parent, user_id) VALUES (?, ?, ?, '', '203.0.113.9', ?, ?, ?, 0, ?, 'bot', ?, 0, 0)" );
	$meta = $pdo->prepare( "INSERT INTO {$wpdb->commentmeta} (comment_id, meta_key, meta_value) VALUES (?, ?, ?)" );
	for ( $i = $from; $i < $from + $n; $i++ ) {
		$ins->execute( array( $post, 'Бот ' . $i, "bot$i@spam.example", '2026-12-01 10:00:00', '2026-12-01 16:00:00', "Лучшее онлайн казино номер $i с бонусами https://k$i.example/bonus и https://b$i.example", '1', 'comment' ) );
		if ( 0 === $i % 10 ) $meta->execute( array( (int) $pdo->lastInsertId(), 'origen', 'bot' ) );
	}
	if ( 1 === $from ) {
		for ( $i = 1; $i <= 30; $i++ ) $ins->execute( array( $post, "Persona $i", "p$i@persona.example", '2026-12-02 10:00:00', '2026-12-02 16:00:00', "Gracias por la información, me sirvió mucho ($i).", '1', 'comment' ) );
		for ( $i = 1; $i <= 20; $i++ ) { $ins->execute( array( $product, "Cliente $i", "c$i@cliente.example", '2026-12-02 10:00:00', '2026-12-02 16:00:00', 'Llegó rápido y en buen estado.', '1', 'review' ) ); $meta->execute( array( (int) $pdo->lastInsertId(), 'rating', '5' ) ); }
		for ( $i = 1; $i <= 50; $i++ ) { $ins->execute( array( $order, 'Tienda', '', '2026-12-02 10:00:00', '2026-12-02 16:00:00', "Estado cambiado a completado. casino https://n$i.example https://m$i.example", '1', 'order_note' ) ); $meta->execute( array( (int) $pdo->lastInsertId(), 'is_customer_note', '0' ) ); }
	}
	$pdo->commit();
	$pdo = null;
	foreach ( array( $post, $product ) as $id ) wp_update_comment_count_now( $id );
	$out['seeded'] = $n;
	$out['post']   = $post;
	$out['clean']  = $clean;
	return $out;
}
