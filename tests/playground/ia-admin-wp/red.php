<?php
/**
 * `digitalisimo-ia/admin-network` en una red de sitios de verdad (tablas y funciones de multisitio del núcleo): lo que
 * tests/ia-admin-red.php comprueba simulado. Escribe result.json.
 */
$_SERVER['HTTP_HOST'] = 'playground.test';
require '/wordpress/wp-load.php';
require __DIR__ . '/lib.php';

w_check( is_multisite(), 'El sitio es una red' );
$boss = get_user_by( 'login', get_super_admins()[0] );
wp_set_current_user( (int) $boss->ID );
$mails = array();
add_filter( 'pre_wp_mail', function ( $pre, $atts ) use ( &$mails ) { $mails[] = array( 'to' => is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : (string) $atts['to'], 'body' => (string) $atts['message'] ); return true; }, 10, 2 );
require_once ABSPATH . 'wp-admin/includes/plugin.php';
w_check( (bool) wp_get_ability( 'digitalisimo-ia/admin-network' ), 'En una red, la herramienta existe (' . @file_get_contents( __DIR__ . '/red-activar.txt' ) . ')' );

w_section( 'Lecturas', function () {
	foreach ( array( 'sites', 'users', 'plugins', 'themes', 'settings', 'options' ) as $read ) {
		$r = w_do( 'network', array( 'action' => $read ) );
		w_check( is_array( $r ) && ! w_asks( $r ), 'Red: leer ' . $read . ': ' . w_say( $r ) );
	}
} );

w_section( 'Sitios', function () use ( &$mails ) {
	$in    = array( 'action' => 'site_create', 'address' => 'flores', 'title' => 'Flores de prueba', 'admin' => 'florista@example.test' );
	$count = (int) get_sites( array( 'count' => true ) );
	$mails = array();
	$r     = w_do( 'network', $in );
	w_check( w_asks( $r ) && $count === (int) get_sites( array( 'count' => true ) ) && ! email_exists( 'florista@example.test' ) && array() === $mails, 'Red: crear un sitio primero avisa y NO crea sitio, cuenta ni correo: ' . w_say( $r ) );
	$r  = w_yes( 'network', $in, $r );
	$id = (int) get_blog_id_from_url( 'playground.test', '/flores/' );
	w_check( w_ok( $r ) && $id > 1 && 'Flores de prueba' === get_blog_option( $id, 'blogname' ) && email_exists( 'florista@example.test' ), 'Red: con el segundo paso el sitio existe con su administradora: ' . w_say( $r ) );
	w_check( user_can_for_site_safe( email_exists( 'florista@example.test' ), $id ), 'Red: la cuenta nueva administra ese sitio' );
	w_check( ! preg_match( '/(?:contrase[ñn]a|password)[^.:]{0,20}:\s*(?!N\/A)\S+/iu', w_say( $r ) . implode( "\n", array_column( $mails, 'body' ) ) ), 'Red: ninguna contraseña en la respuesta ni en los correos (' . count( $mails ) . '): ' . substr( w_say( $mails ), 0, 400 ) );

	$r = w_run( 'network', array( 'action' => 'site_status', 'site' => 'Flores de prueba', 'set' => array( 'archived' => true ) ) );
	w_check( w_ok( $r ) && '1' === (string) get_site( $id )->archived, 'Red: archivar: ' . w_say( $r ) );
	$r = w_run( 'network', array( 'action' => 'undo' ) );
	w_check( w_ok( $r ) && '0' === (string) get_site( $id )->archived, 'Red: deshacer lo regresa: ' . w_say( $r ) );
	foreach ( array( array( 'action' => 'site_status', 'site' => '1', 'set' => array( 'archived' => true ) ), array( 'action' => 'site_delete', 'site' => '1' ) ) as $bad ) {
		$r = w_run( 'network', $bad );
		w_check( is_wp_error( $r ) && get_site( 1 ) && '0' === (string) get_site( 1 )->archived, 'Red: el sitio principal no se esconde ni se borra: ' . w_say( $r ) );
	}
	$in = array( 'action' => 'site_delete', 'site' => 'Flores de prueba' );
	$r  = w_do( 'network', $in );
	w_check( w_asks( $r ) && get_site( $id ), 'Red: borrar un sitio primero avisa y NO borra nada: ' . w_say( $r ) );
	global $wpdb;
	$r = w_yes( 'network', $in, $r );
	w_check( w_ok( $r ) && ! get_site( $id ) && ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->base_prefix . $id . '_posts' ) ) && email_exists( 'florista@example.test' ), 'Red: con el segundo paso se borra el sitio con sus tablas y la cuenta sigue: ' . w_say( $r ) );
} );

w_section( 'Cuentas', function () use ( $boss ) {
	$ana = (int) wp_insert_user( array( 'user_login' => 'anared', 'user_pass' => wp_generate_password(), 'user_email' => 'anared@example.test', 'display_name' => 'Ana Red' ) );
	$leo = (int) wp_insert_user( array( 'user_login' => 'leored', 'user_pass' => wp_generate_password(), 'user_email' => 'leored@example.test', 'display_name' => 'Leo Red' ) );
	add_user_to_blog( 1, $ana, 'editor' );
	add_user_to_blog( 1, $leo, 'editor' );
	$post = wp_insert_post( array( 'post_title' => 'De Ana', 'post_status' => 'publish', 'post_author' => $ana ) );
	$in   = array( 'action' => 'user_super', 'user' => 'anared', 'grant' => true );
	$r    = w_do( 'network', $in );
	w_check( w_asks( $r ) && ! is_super_admin( $ana ), 'Red: dar la administración de la red primero avisa y NO la da: ' . w_say( $r ) );
	$r = w_yes( 'network', $in, $r );
	w_check( w_ok( $r ) && is_super_admin( $ana ), 'Red: con el segundo paso, la da: ' . w_say( $r ) );
	$r = w_run( 'network', array( 'action' => 'user_delete', 'user' => 'anared', 'content' => 'delete' ) );
	w_check( is_wp_error( $r ) && get_userdata( $ana ), 'Red: a quien administra la red no se le borra la cuenta: ' . w_say( $r ) );
	$r = w_run( 'network', array( 'action' => 'undo' ) );
	w_check( w_ok( $r ) && ! is_super_admin( $ana ), 'Red: deshacer se la quita: ' . w_say( $r ) );
	$r = w_run( 'network', array( 'action' => 'user_super', 'user' => $boss->user_login, 'grant' => false ) );
	w_check( is_wp_error( $r ) && is_super_admin( $boss->ID ), 'Red: a quien chatea (y última) no se le quita: ' . w_say( $r ) );
	$in = array( 'action' => 'user_delete', 'user' => 'anared', 'content' => 'reassign', 'to' => 'leored' );
	$r  = w_do( 'network', $in );
	w_check( w_asks( $r ) && get_userdata( $ana ) && $ana === (int) get_post( $post )->post_author, 'Red: borrar una cuenta primero avisa y NO borra nada: ' . w_say( $r ) );
	$r = w_yes( 'network', $in, $r );
	clean_post_cache( $post );
	w_check( w_ok( $r ) && ! get_userdata( $ana ) && $leo === (int) get_post( $post )->post_author, 'Red: con el segundo paso se borra y su contenido pasa a la otra persona: ' . w_say( $r ) );
} );

foreach ( array( 'delete', 'reassign' ) as $mode ) {
	w_section( 'Sitios archivados (' . $mode . ')', function () use ( $boss, $mode ) {
		$new = function ( $login ) { return (int) wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => $login . '@example.test', 'display_name' => 'Persona ' . $login ) ); };
		$eva = $new( 'eva' . $mode );
		$teo = $new( 'teo' . $mode );
		$posts = array();
		foreach ( array( 'vivo', 'guardado' ) as $path ) {
			$id = (int) wpmu_create_blog( 'playground.test', '/' . $path . $mode . '/', ucfirst( $path ), $boss->ID, array( 'public' => 1 ), 1 );
			add_user_to_blog( $id, $eva, 'editor' );
			add_user_to_blog( $id, $teo, 'editor' );
			switch_to_blog( $id );
			$posts[ $id ] = (int) wp_insert_post( array( 'post_title' => 'De Eva', 'post_status' => 'publish', 'post_author' => $eva ) );
			restore_current_blog();
		}
		update_blog_status( $id, 'archived', 1 );
		$in = array( 'action' => 'user_delete', 'user' => 'eva' . $mode, 'content' => $mode ) + ( 'reassign' === $mode ? array( 'to' => '@teo' . $mode ) : array() );
		$r  = w_do( 'network', $in );
		w_check( w_asks( $r ) && false !== strpos( $r['text'], '«Vivo»' ) && false !== strpos( $r['text'], '«Guardado», archivado)' ) && false !== strpos( $r['text'], '2 contenidos' ) && false === strpos( w_say( $r ), 'eva' . $mode . '@example.test' ), 'Red: borrar una cuenta (' . $mode . ') cuenta también lo del sitio archivado: ' . w_say( $r ) );
		$r  = w_yes( 'network', $in, $r );
		w_check( w_ok( $r ) && ! get_userdata( $eva ), 'Red: y la borra: ' . w_say( $r ) );
		foreach ( $posts as $id => $post ) {
			switch_to_blog( $id );
			wp_cache_flush();
			$now = get_post( $post );
			restore_current_blog();
			w_check( 'delete' === $mode ? ( ! $now || 'trash' === $now->post_status ) : ( $now && $teo === (int) $now->post_author && 'publish' === $now->post_status ), 'Red: su contenido en el sitio ' . $id . ' se trata igual (' . $mode . '): ' . w_say( $now ? array( $now->post_status, (int) $now->post_author ) : 'borrado' ) );
		}
	} );
}

w_section( 'Complementos que se necesitan', function () {
	foreach ( array( 'prueba-base' => '', 'prueba-extra' => " * Requires Plugins: prueba-base\n" ) as $slug => $needs ) {
		wp_mkdir_p( WP_PLUGIN_DIR . '/' . $slug );
		file_put_contents( WP_PLUGIN_DIR . "/$slug/$slug.php", "<?php\n/**\n * Plugin Name: $slug\n * Version: 1.0\n$needs */\n" );
	}
	wp_cache_delete( 'plugins', 'plugins' );
	$on = function () { return array( is_plugin_active_for_network( 'prueba-base/prueba-base.php' ), is_plugin_active_for_network( 'prueba-extra/prueba-extra.php' ) ); };
	$r  = w_do( 'network', array( 'action' => 'plugin_network', 'names' => array( 'prueba-extra' ), 'activate' => true ) );
	w_check( is_wp_error( $r ), 'Red: sin el que necesita, no se activa: ' . w_say( $r ) );
	$r = w_run( 'network', array( 'action' => 'plugin_network', 'names' => array( 'prueba-extra', 'prueba-base' ), 'activate' => true ) );
	w_check( w_ok( $r ) && array( true, true ) === $on(), 'Red: los dos juntos sí, en su orden: ' . w_say( $r ) );
	$r = w_do( 'network', array( 'action' => 'plugin_network', 'names' => array( 'prueba-base' ), 'activate' => false ) );
	w_check( is_wp_error( $r ) && array( true, true ) === $on(), 'Red: no se apaga lo que otro activo necesita: ' . w_say( $r ) );
	$r = w_run( 'network', array( 'action' => 'undo' ) );
	w_check( w_ok( $r ) && array( false, false ) === $on(), 'Red: deshacer apaga los dos: ' . w_say( $r ) );
} );

w_section( 'Complementos, temas y ajustes', function () {
	wp_mkdir_p( WP_PLUGIN_DIR . '/prueba-red' );
	file_put_contents( WP_PLUGIN_DIR . '/prueba-red/prueba-red.php', "<?php\n/**\n * Plugin Name: Prueba Red\n * Version: 1.0\n */\n" );
	wp_cache_delete( 'plugins', 'plugins' );
	$r = w_run( 'network', array( 'action' => 'plugin_network', 'names' => array( 'Prueba Red' ), 'activate' => true ) );
	w_check( w_ok( $r ) && is_plugin_active_for_network( 'prueba-red/prueba-red.php' ), 'Red: activar un complemento para toda la red: ' . w_say( $r ) );
	$r = w_run( 'system', array( 'action' => 'delete', 'type' => 'plugin', 'name' => 'Prueba Red' ) );
	w_check( is_wp_error( $r ) && file_exists( WP_PLUGIN_DIR . '/prueba-red/prueba-red.php' ), 'Red: activo para la red, no se borra: ' . w_say( $r ) );
	$r = w_run( 'network', array( 'action' => 'undo' ) );
	w_check( w_ok( $r ) && ! is_plugin_active_for_network( 'prueba-red/prueba-red.php' ), 'Red: deshacer lo desactiva: ' . w_say( $r ) );
	$ours = get_plugins()['digitalisimo.chatbot/digitalisimo-chatbot.php']['Name'];
	$r    = w_run( 'network', array( 'action' => 'plugin_network', 'names' => array( $ours ), 'activate' => false ) );
	w_check( is_wp_error( $r ) && is_plugin_active_for_network( 'digitalisimo.chatbot/digitalisimo-chatbot.php' ), 'Red: IA Tools no se desactiva: ' . w_say( $r ) );
	$was = get_site_option( 'allowedthemes' );
	$r   = w_run( 'network', array( 'action' => 'theme_network', 'names' => array( 'Twenty Twenty-Three' ), 'enable' => ! isset( $was['twentytwentythree'] ) ) );
	w_check( w_ok( $r ) && $was !== get_site_option( 'allowedthemes' ), 'Red: habilitar o no un tema: ' . w_say( $r ) );
	$r = w_run( 'network', array( 'action' => 'undo' ) );
	w_check( w_ok( $r ) && $was == get_site_option( 'allowedthemes' ), 'Red: deshacer deja los temas como estaban: ' . w_say( $r ) ); // phpcs:ignore
	$name = get_site_option( 'site_name' );
	$r    = w_run( 'network', array( 'action' => 'settings_update', 'set' => array( 'network_name' => 'Otra red', 'max_upload_kb' => 2000 ) ) );
	w_check( w_ok( $r ) && 'Otra red' === get_site_option( 'site_name' ) && 2000 === (int) get_site_option( 'fileupload_maxk' ), 'Red: ajustes de la red: ' . w_say( $r ) );
	$r = w_run( 'network', array( 'action' => 'undo' ) );
	w_check( w_ok( $r ) && $name === get_site_option( 'site_name' ), 'Red: deshacer los regresa: ' . w_say( $r ) );
	$in = array( 'action' => 'settings_update', 'set' => array( 'registration' => 'all' ) );
	$r  = w_do( 'network', $in );
	w_check( ( w_asks( $r ) || is_wp_error( $r ) ) && 'all' !== get_site_option( 'registration' ), 'Red: abrir el registro primero avisa y NO lo abre: ' . w_say( $r ) );
} );

w_section( 'Permisos', function () use ( $boss ) {
	$jefa = (int) wp_insert_user( array( 'user_login' => 'jefasitio', 'user_pass' => wp_generate_password(), 'user_email' => 'jefasitio@example.test' ) );
	add_user_to_blog( 1, $jefa, 'administrator' );
	$login = $boss->user_login;
	wp_set_current_user( $jefa );
	$sites = (int) get_sites( array( 'count' => true ) );
	foreach ( array(
		array( 'network', array( 'action' => 'sites' ) ),
		array( 'network', array( 'action' => 'users' ) ),
		array( 'network', array( 'action' => 'user_super', 'user' => 'jefasitio', 'grant' => true ) ),
		array( 'network', array( 'action' => 'site_create', 'address' => 'robo', 'title' => 'Robo', 'admin' => 'jefasitio' ) ),
		array( 'network', array( 'action' => 'settings_update', 'set' => array( 'network_name' => 'Robo' ) ) ),
		array( 'system', array( 'action' => 'delete', 'type' => 'plugin', 'name' => 'Prueba Red' ) ),
		array( 'system', array( 'action' => 'delete', 'type' => 'theme', 'name' => 'Twenty Twenty-Three' ) ),
		array( 'system', array( 'action' => 'update_core', 'reinstall' => true ) ),
		array( 'profile', array( 'action' => 'update', 'user' => $login, 'set' => array( 'email' => 'robo@example.test' ) ) ),
		array( 'profile', array( 'action' => 'app_password_create', 'user' => $login, 'name' => 'Robo' ) ),
		array( 'settings', array( 'action' => 'update', 'set' => array( 'anyone_can_register' => true ) ) ),
		array( 'settings', array( 'action' => 'update', 'set' => array( 'site_address' => 'https://otro.example.test' ) ) ),
	) as $case ) {
		$r = w_run( $case[0], $case[1] );
		w_check( is_wp_error( $r ), 'Red, permisos: quien sólo administra un sitio no puede ' . $case[0] . ' ' . $case[1]['action'] . ': ' . w_say( $r ) );
		$r = wp_get_ability( 'digitalisimo-ia/admin-' . $case[0] )->execute( $case[1] );
		w_check( is_wp_error( $r ), 'Red, permisos: ni ejecutándolo directo ' . $case[0] . ' ' . $case[1]['action'] . ': ' . w_say( $r ) );
	}
	w_check( ! is_super_admin( $jefa ) && $sites === (int) get_sites( array( 'count' => true ) ) && file_exists( WP_PLUGIN_DIR . '/prueba-red/prueba-red.php' ), 'Red, permisos: nada cambió' );
} );

function user_can_for_site_safe( $user, $site ) {
	switch_to_blog( $site );
	$ok = user_can( (int) $user, 'manage_options' );
	restore_current_blog();
	return $ok;
}
