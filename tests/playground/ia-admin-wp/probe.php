<?php
/**
 * Las herramientas de administración del Asistente (digitalisimo-ia/admin-*) con WordPress de verdad: opciones,
 * usuarios, contraseñas de aplicación, complementos y temas en disco, el Personalizador, las plantillas de un tema de
 * bloques, la salud del sitio y las solicitudes de datos personales reales. Lo que tests/ia-admin-*.php comprueba con un
 * WordPress simulado. Las Abilities se llaman como un cliente de fuera del chat: lo delicado va en dos pasos, y aquí se
 * comprueba que el primero no hace nada. Escribe result.json (checks, failures, failed, info).
 */
require '/wordpress/wp-load.php';
ini_set( 'memory_limit', '1024M' );
$out    = __DIR__ . '/result.json';
$checks = 0;
$failed = array();
$w_info = array();
function w_check( $ok, $msg ) {
	global $checks, $failed;
	++$checks;
	if ( ! $ok ) {
		$failed[] = $msg;
	}
}
function w_say( $v ) {
	if ( is_wp_error( $v ) ) {
		return 'WP_Error ' . $v->get_error_code() . ': ' . $v->get_error_message();
	}
	return substr( (string) wp_json_encode( $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 0, 700 );
}
register_shutdown_function(
	function () use ( $out ) {
		global $checks, $failed, $w_info;
		$err = error_get_last();
		if ( $err && in_array( $err['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			$failed[] = 'Error fatal: ' . $err['message'] . ' en ' . $err['file'] . ':' . $err['line'];
		}
		file_put_contents( $out, wp_json_encode( array( 'wp' => get_bloginfo( 'version' ), 'checks' => $checks, 'failures' => count( $failed ), 'failed' => $failed, 'info' => $w_info ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}
);

/** Una llamada a la Ability, con su permiso; como la haría un cliente de fuera del chat. */
function w_do( $tool, array $in ) {
	$ab = wp_get_ability( 'digitalisimo-ia/admin-' . $tool );
	if ( ! $ab ) {
		return new WP_Error( 'sin_ability', 'No existe digitalisimo-ia/admin-' . $tool );
	}
	$ok = $ab->check_permissions( $in );
	if ( true !== $ok ) {
		return is_wp_error( $ok ) ? $ok : new WP_Error( 'negado', 'Permiso negado' );
	}
	return $ab->execute( $in );
}
/** ¿La respuesta es el primer paso (aviso y código, sin hacer nada)? */
function w_asks( $r ) {
	return is_array( $r ) && ! empty( $r['needs_confirmation'] ) && ! empty( $r['confirm_code'] );
}
/** Segundo paso con el código del primero. */
function w_yes( $tool, array $in, $r ) {
	return w_asks( $r ) ? w_do( $tool, $in + array( 'confirm_code' => $r['confirm_code'] ) ) : $r;
}
/** Llama y, si pide el segundo paso, lo da (para lo que no se está probando en detalle). */
function w_run( $tool, array $in ) {
	return w_yes( $tool, $in, w_do( $tool, $in ) );
}
function w_ok( $r ) {
	return is_array( $r ) && ! empty( $r['ok'] ) && empty( $r['needs_confirmation'] );
}
/** Todas las opciones del sitio menos lo temporal y los registros propios: para «deshacer deja todo idéntico». */
// Las llaves que WordPress genera solo la primera vez que firma algo (si wp-config.php no las trae) no cuentan.
function w_opts() {
	global $wpdb;
	wp_cache_flush();
	$rows = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name NOT LIKE '\\_transient%' AND option_name NOT LIKE '\\_site\\_transient%' AND option_name NOT LIKE 'digitalisimo\\_%' AND option_name NOT IN ( 'cron', 'rewrite_rules', 'auth_key', 'auth_salt', 'logged_in_key', 'logged_in_salt', 'nonce_key', 'nonce_salt', 'secure_auth_key', 'secure_auth_salt' )", ARRAY_A );
	$all  = array();
	foreach ( $rows as $row ) {
		$all[ $row['option_name'] ] = $row['option_value'];
	}
	ksort( $all );
	return $all;
}
function w_diff( array $a, array $b ) {
	$keys = array();
	foreach ( array_unique( array_merge( array_keys( $a ), array_keys( $b ) ) ) as $k ) {
		if ( ( $a[ $k ] ?? null ) !== ( $b[ $k ] ?? null ) ) {
			$keys[] = $k;
		}
	}
	return implode( ', ', $keys );
}
function w_section( $name, callable $run ) {
	try {
		$run();
	} catch ( \Throwable $e ) {
		w_check( false, $name . ': excepción ' . get_class( $e ) . ': ' . $e->getMessage() . ' en ' . basename( $e->getFile() ) . ':' . $e->getLine() );
	}
}

$admin = (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ids' ) )[0] ?? 1 );
wp_set_current_user( $admin );
$mails = array();
add_filter(
	'pre_wp_mail',
	function ( $pre, $atts ) use ( &$mails ) {
		$mails[] = array( 'to' => is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : (string) $atts['to'], 'body' => (string) $atts['message'] );
		return true;
	},
	10,
	2
);
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
foreach ( array( 'settings', 'profile', 'system', 'site-tools', 'theme' ) as $t ) {
	w_check( (bool) wp_get_ability( 'digitalisimo-ia/admin-' . $t ), 'La Ability digitalisimo-ia/admin-' . $t . ' existe en WordPress ' . get_bloginfo( 'version' ) );
}
w_check( ! wp_get_ability( 'digitalisimo-ia/admin-network' ), 'En un sitio suelto la herramienta de la red no existe' );

/* ================= Ajustes de cada pantalla ================= */
w_section(
	'Ajustes',
	function () use ( &$mails, &$w_info ) {
		$cat  = wp_insert_term( 'Noticias de prueba', 'category' );
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Aviso de privacidad de prueba' ) );
		$base = w_opts();
		$r    = w_do( 'settings', array( 'action' => 'get' ) );
		w_check( is_array( $r ) && ! is_wp_error( $r ), 'Ajustes: get lee todo: ' . w_say( $r ) );
		$ids   = array();
		$cases = array(
			'lectura'     => array( array( 'feed_items' => 7 ), array( 'posts_per_rss' => '7' ) ),
			'escritura'   => array( array( 'default_category' => 'Noticias de prueba' ), array( 'default_category' => (string) $cat['term_id'] ) ),
			'comentarios' => array( array( 'per_page' => 20, 'threaded' => false, 'moderation_add' => array( 'ruleta' ) ), array( 'comments_per_page' => '20', 'moderation_keys' => 'ruleta' ) ),
			'medios'      => array( array( 'thumb_width' => 200, 'month_folders' => false ), array( 'thumbnail_size_w' => '200' ) ),
			'privacidad'  => array( array( 'privacy_page' => 'Aviso de privacidad de prueba' ), array( 'wp_page_for_privacy_policy' => (string) $page ) ),
		);
		foreach ( $cases as $screen => $case ) {
			$in = array( 'action' => 'update', 'set' => $case[0] );
			$r  = w_run( 'settings', $in );
			$ok = w_ok( $r );
			foreach ( $case[1] as $option => $value ) {
				$ok = $ok && (string) get_option( $option ) === $value;
			}
			w_check( $ok, 'Ajustes de ' . $screen . ': se guardan por el camino de WordPress: ' . w_say( $r ) );
			$ids[] = is_array( $r ) ? (string) ( $r['change_id'] ?? '' ) : '';
		}
		w_check( '' === (string) get_option( 'thread_comments' ) || '0' === (string) get_option( 'thread_comments' ), 'Ajustes de comentarios: un «no» queda apagado' );
		// Lo delicado: la primera llamada no hace nada.
		foreach ( array( 'generales' => array( array( 'anyone_can_register' => true ), 'users_can_register', '1' ), 'enlaces' => array( array( 'tag_base' => 'temas' ), 'tag_base', 'temas' ) ) as $screen => $case ) {
			$in     = array( 'action' => 'update', 'set' => $case[0] );
			$before = get_option( $case[1] );
			$r      = w_do( 'settings', $in );
			w_check( w_asks( $r ) && get_option( $case[1] ) === $before, 'Ajustes de ' . $screen . ': lo delicado primero avisa y NO cambia nada: ' . w_say( $r ) );
			$r = w_yes( 'settings', $in, $r );
			w_check( w_ok( $r ) && (string) get_option( $case[1] ) === $case[2], 'Ajustes de ' . $screen . ': con el segundo paso, queda: ' . w_say( $r ) . ' → ' . w_say( get_option( $case[1] ) ) );
			$ids[] = is_array( $r ) ? (string) ( $r['change_id'] ?? '' ) : '';
		}
		$r = w_do( 'settings', array( 'action' => 'update', 'set' => array( 'feed_items' => 7 ) ) );
		w_check( is_wp_error( $r ) || ( is_array( $r ) && empty( $r['change_id'] ) ), 'Ajustes: un valor igual al de hoy no cambia nada: ' . w_say( $r ) );
		foreach ( array_reverse( $ids ) as $id ) {
			$r = w_run( 'settings', array( 'action' => 'undo', 'change_id' => $id ) );
			w_check( w_ok( $r ), 'Ajustes: deshacer ' . $id . ': ' . w_say( $r ) );
		}
		w_check( $base === w_opts(), 'Ajustes: tras deshacer todo, las opciones del sitio quedan idénticas (difieren: ' . w_diff( $base, w_opts() ) . ')' );

		// El correo de administración queda pendiente del mensaje de WordPress.
		$mails = array();
		$was   = get_option( 'admin_email' );
		$r     = w_run( 'settings', array( 'action' => 'update', 'set' => array( 'admin_email' => 'nueva.duena@example.test' ) ) );
		$hash  = get_option( 'adminhash' );
		w_check( w_ok( $r ) && get_option( 'admin_email' ) === $was && is_array( $hash ) && 'nueva.duena@example.test' === ( $hash['newemail'] ?? '' ) && 1 === count( $mails ) && false !== strpos( $mails[0]['to'], 'nueva.duena@example.test' ), 'Ajustes: el correo de administración queda pendiente y WordPress manda su mensaje: ' . w_say( $r ) . ' correos: ' . count( $mails ) );
		$r = w_run( 'settings', array( 'action' => 'undo' ) );
		w_check( w_ok( $r ) && false === get_option( 'adminhash' ) && $base === w_opts(), 'Ajustes: deshacerlo cancela el pedido y todo queda idéntico: ' . w_say( $r ) . ' (difieren: ' . w_diff( $base, w_opts() ) . ')' );

		// La dirección del sitio: aquí no hay red, así que la dirección nueva no responde (o está fijada): nunca se cambia.
		$home = get_option( 'home' );
		$in   = array( 'action' => 'update', 'set' => array( 'site_address' => 'https://otro-dominio.example.test' ) );
		$r    = w_do( 'settings', $in );
		$w_info['direccion_primer_paso'] = w_say( $r );
		w_check( ( w_asks( $r ) || is_wp_error( $r ) ) && get_option( 'home' ) === $home, 'Ajustes: la dirección del sitio no cambia en la primera llamada' );
		$r = w_yes( 'settings', $in, $r );
		$w_info['direccion_segundo_paso'] = w_say( $r );
		w_check( is_wp_error( $r ) && get_option( 'home' ) === $home && $base === w_opts(), 'Ajustes: una dirección que no responde como este sitio (o fijada) se niega sin cambiar nada: ' . w_say( $r ) );
		$r = w_do( 'settings', array( 'action' => 'update', 'set' => array( 'blogname' => 'X', 'mail_password' => 'x' ) ) );
		w_check( is_wp_error( $r ) && $base === w_opts(), 'Ajustes: claves desconocidas y contraseñas se rechazan: ' . w_say( $r ) );
		wp_delete_post( $page, true );
		wp_delete_term( $cat['term_id'], 'category' );
	}
);

/* ================= Perfil y contraseñas de aplicación ================= */
w_section(
	'Perfil',
	function () use ( $admin, &$mails, &$w_info ) {
		$fields = function ( $id ) {
			clean_user_cache( $id );
			$u = get_userdata( $id );
			return array( $u->first_name, $u->last_name, $u->nickname, $u->display_name, $u->user_email, $u->user_url, $u->description, get_user_meta( $id, '_new_email', true ) );
		};
		$before = $fields( $admin );
		$r      = w_run( 'profile', array( 'action' => 'update', 'set' => array( 'first_name' => 'Ana', 'last_name' => 'Prueba', 'nickname' => 'anita', 'display_name' => 'Ana Prueba', 'website' => 'https://example.test', 'bio' => 'Hola, soy de prueba.' ) ) );
		$now    = $fields( $admin );
		w_check( w_ok( $r ) && array( 'Ana', 'Prueba', 'anita', 'Ana Prueba' ) === array_slice( $now, 0, 4 ) && 'https://example.test' === $now[5] && 'Hola, soy de prueba.' === $now[6], 'Perfil: nombre, apellido, alias, nombre a mostrar, web y biografía se guardan: ' . w_say( $r ) . ' → ' . w_say( $now ) );
		$r = w_do( 'profile', array( 'action' => 'update', 'set' => array( 'display_name' => 'Otra Persona' ) ) );
		w_check( is_wp_error( $r ), 'Perfil: un nombre a mostrar que la pantalla no ofrece se rechaza: ' . w_say( $r ) );
		$r = w_run( 'profile', array( 'action' => 'undo' ) );
		w_check( w_ok( $r ) && $before === $fields( $admin ), 'Perfil: deshacer deja el perfil idéntico: ' . w_say( $r ) . ' → ' . w_say( $fields( $admin ) ) );
		$mails = array();
		$r     = w_run( 'profile', array( 'action' => 'update', 'set' => array( 'email' => 'ana.nueva@example.test' ) ) );
		$now   = $fields( $admin );
		w_check( w_ok( $r ) && $now[4] === $before[4] && is_array( $now[7] ) && 'ana.nueva@example.test' === ( $now[7]['newemail'] ?? '' ) && 1 === count( $mails ) && false !== strpos( $mails[0]['to'], 'ana.nueva@example.test' ), 'Perfil: el correo propio queda pendiente del mensaje de WordPress: ' . w_say( $r ) . ' correos: ' . count( $mails ) );
		$r = w_run( 'profile', array( 'action' => 'undo' ) );
		w_check( w_ok( $r ) && $before === $fields( $admin ), 'Perfil: deshacer cancela el correo pendiente: ' . w_say( $r ) );
		$r = w_do( 'profile', array( 'action' => 'update', 'set' => array( 'password' => 'x' ) ) );
		w_check( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'chat' ), 'Perfil: una contraseña no pasa por el chat: ' . w_say( $r ) );

		$editor = wp_insert_user( array( 'user_login' => 'edi', 'user_pass' => wp_generate_password(), 'user_email' => 'edi@example.test', 'role' => 'editor', 'display_name' => 'Edi Editora' ) );
		wp_set_current_user( (int) $editor );
		$r = w_do( 'profile', array( 'action' => 'update', 'user' => get_userdata( $admin )->user_login, 'set' => array( 'first_name' => 'Hackeada' ) ) );
		w_check( is_wp_error( $r ) && $before === $fields( $admin ), 'Perfil: una editora no cambia el perfil de otra persona: ' . w_say( $r ) );
		$r = w_run( 'profile', array( 'action' => 'update', 'set' => array( 'first_name' => 'Edi' ) ) );
		w_check( w_ok( $r ) && 'Edi' === get_userdata( $editor )->first_name, 'Perfil: sí cambia el suyo: ' . w_say( $r ) );
		wp_set_current_user( $admin );

		// Contraseñas de aplicación. Este sitio de prueba va por http: WordPress las tiene apagadas.
		$count = function () use ( $admin ) {
			return count( WP_Application_Passwords::get_user_application_passwords( $admin ) );
		};
		$in = array( 'action' => 'app_password_create', 'name' => 'Programa de prueba' );
		if ( ! wp_is_application_passwords_available() ) {
			$r = w_run( 'profile', $in );
			w_check( is_wp_error( $r ) && 0 === $count(), 'Contraseñas de aplicación apagadas en el sitio: no crea nada y lo dice: ' . w_say( $r ) );
			add_filter( 'wp_is_application_passwords_available', '__return_true' );
		}
		$r = w_do( 'profile', $in );
		w_check( w_asks( $r ) && 0 === $count(), 'Contraseña de aplicación: la primera llamada avisa y NO crea nada: ' . w_say( $r ) );
		$r    = w_yes( 'profile', $in, $r );
		$link = is_array( $r ) ? (string) ( $r['ver_en'] ?? '' ) : '';
		parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $q );
		$uuid = (string) ( $q['id'] ?? '' );
		w_check( w_ok( $r ) && 1 === $count() && '' !== $uuid && false !== strpos( $link, 'admin-post.php' ), 'Contraseña de aplicación: con el segundo paso se crea y la respuesta sólo trae el enlace: ' . w_say( $r ) );
		$get = Digitalisimo_AI_Admin_Profile::reveal_html( $uuid );
		preg_match( '/name="_wpnonce"[^>]*value="([^"]+)"|value="([^"]+)"[^>]*name="_wpnonce"/', $get, $m );
		$nonce = (string) ( $m[1] ?? '' ) . (string) ( $m[2] ?? '' );
		w_check( ! preg_match( '/(?:[A-Za-z0-9]{4} ){5}[A-Za-z0-9]{4}/', $get ) && '' !== $nonce, 'Contraseña de aplicación: abrir el enlace (GET) no la muestra: sólo el botón' );
		wp_set_current_user( (int) $editor );
		$other = Digitalisimo_AI_Admin_Profile::reveal_html( $uuid, true, wp_create_nonce( 'x' ) );
		w_check( ! preg_match( '/(?:[A-Za-z0-9]{4} ){5}[A-Za-z0-9]{4}/', $other ), 'Contraseña de aplicación: otra persona no la ve' );
		wp_set_current_user( $admin );
		$post = Digitalisimo_AI_Admin_Profile::reveal_html( $uuid, true, $nonce );
		preg_match( '/(?:[A-Za-z0-9]{4} ){5}[A-Za-z0-9]{4}/', $post, $pm );
		$pass  = str_replace( ' ', '', (string) ( $pm[0] ?? '' ) );
		$item  = WP_Application_Passwords::get_user_application_passwords( $admin )[0] ?? array();
		$valid = '' !== $pass && ( method_exists( 'WP_Application_Passwords', 'check_password' ) ? WP_Application_Passwords::check_password( $pass, (string) ( $item['password'] ?? '' ) ) : wp_check_password( $pass, (string) ( $item['password'] ?? '' ) ) );
		w_check( $valid, 'Contraseña de aplicación: con su botón (POST y nonce) quien la pidió la ve, y es la que WordPress guardó' );
		$again = Digitalisimo_AI_Admin_Profile::reveal_html( $uuid, true, $nonce );
		w_check( '' !== $pass && false === strpos( str_replace( ' ', '', $again ), $pass ), 'Contraseña de aplicación: la segunda vez ya no se muestra' );
		global $wpdb;
		$stored = (string) wp_json_encode( $wpdb->get_col( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE '%digitalisimo%'" ) );
		w_check( '' !== $pass && false === strpos( w_say( $r ), $pass ) && false === strpos( $stored, $pass ) && false === strpos( str_replace( ' ', '', $stored ), $pass ), 'Contraseña de aplicación: el valor no queda en la respuesta ni en ninguna opción del plugin' );
		$r = w_do( 'profile', array( 'action' => 'get' ) );
		w_check( is_array( $r ) && false !== strpos( w_say( $r ), 'Programa de prueba' ) && ( '' === $pass || false === strpos( (string) wp_json_encode( $r ), $pass ) ), 'Perfil: get lista la contraseña de aplicación por su nombre' );
		$in = array( 'action' => 'app_password_revoke', 'name' => 'Programa de prueba' );
		$r  = w_do( 'profile', $in );
		w_check( w_asks( $r ) && 1 === $count(), 'Contraseña de aplicación: revocar primero avisa y NO revoca: ' . w_say( $r ) );
		$r = w_yes( 'profile', $in, $r );
		w_check( w_ok( $r ) && 0 === $count(), 'Contraseña de aplicación: con el segundo paso se revoca: ' . w_say( $r ) );
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( (int) $editor );
	}
);

/* ================= Complementos, temas y actualizaciones ================= */
w_section(
	'Sistema',
	function () use ( &$w_info ) {
		$plugins = WP_PLUGIN_DIR;
		$themes  = get_theme_root();
		foreach ( array( 'prueba-borrar' => 'Prueba Borrar', 'prueba-activa' => 'Prueba Activa' ) as $slug => $name ) {
			wp_mkdir_p( "$plugins/$slug" );
			file_put_contents( "$plugins/$slug/$slug.php", "<?php\n/**\n * Plugin Name: $name\n * Version: 1.0\n */\n" );
		}
		file_put_contents( "$plugins/prueba-borrar/uninstall.php", "<?php\ndefined( 'WP_UNINSTALL_PLUGIN' ) || exit;\ndelete_option( 'prueba_borrar_dato' );\n" );
		add_option( 'prueba_borrar_dato', 'x' );
		wp_mkdir_p( "$themes/prueba-tema" );
		file_put_contents( "$themes/prueba-tema/style.css", "/*\nTheme Name: Prueba Tema\nVersion: 1.0\n*/\n" );
		file_put_contents( "$themes/prueba-tema/index.php", "<?php\n" );
		wp_cache_delete( 'plugins', 'plugins' );
		wp_clean_themes_cache();
		activate_plugin( 'prueba-activa/prueba-activa.php' );
		$w_info['sistema_de_archivos'] = get_filesystem_method();

		$r = w_do( 'system', array( 'action' => 'updates' ) );
		w_check( is_array( $r ) && ! is_wp_error( $r ), 'Sistema: updates resume lo pendiente sin red y sin fallar: ' . w_say( $r ) );
		$w_info['updates'] = w_say( $r );

		$in = array( 'action' => 'delete', 'type' => 'plugin', 'name' => 'Prueba Borrar' );
		$r  = w_do( 'system', $in );
		w_check( w_asks( $r ) && is_dir( "$plugins/prueba-borrar" ) && 'x' === get_option( 'prueba_borrar_dato' ), 'Sistema: borrar un complemento primero avisa y NO borra nada: ' . w_say( $r ) );
		w_check( w_asks( $r ) && false !== strpos( w_say( $r ), 'datos' ), 'Sistema: el aviso dice que también se van sus datos (tiene desinstalador)' );
		$r = w_yes( 'system', $in, $r );
		wp_cache_flush();
		w_check( w_ok( $r ) && ! file_exists( "$plugins/prueba-borrar" ) && false === get_option( 'prueba_borrar_dato' ), 'Sistema: con el segundo paso se borran sus archivos y corre su desinstalador: ' . w_say( $r ) );
		foreach ( array( 'Prueba Activa' => "$plugins/prueba-activa/prueba-activa.php", get_plugins()['digitalisimo.chatbot/digitalisimo-chatbot.php']['Name'] => "$plugins/digitalisimo.chatbot/digitalisimo-chatbot.php" ) as $name => $file ) {
			$r = w_run( 'system', array( 'action' => 'delete', 'type' => 'plugin', 'name' => $name ) );
			w_check( is_wp_error( $r ) && file_exists( $file ), 'Sistema: «' . $name . '» (activo o protegido) no se borra: ' . w_say( $r ) );
		}
		$in = array( 'action' => 'auto_update', 'type' => 'plugin', 'name' => 'Prueba Activa', 'enable' => true );
		$r  = w_run( 'system', $in );
		w_check( w_ok( $r ) && in_array( 'prueba-activa/prueba-activa.php', (array) get_site_option( 'auto_update_plugins', array() ), true ), 'Sistema: actualizaciones automáticas de un complemento, encendidas: ' . w_say( $r ) );
		$r = w_run( 'system', array( 'action' => 'undo' ) );
		w_check( w_ok( $r ) && ! in_array( 'prueba-activa/prueba-activa.php', (array) get_site_option( 'auto_update_plugins', array() ), true ), 'Sistema: y deshacer las deja como estaban: ' . w_say( $r ) );

		$in = array( 'action' => 'delete', 'type' => 'theme', 'name' => 'Prueba Tema' );
		$r  = w_do( 'system', $in );
		w_check( w_asks( $r ) && is_dir( "$themes/prueba-tema" ), 'Sistema: borrar un tema primero avisa y NO borra nada: ' . w_say( $r ) );
		$r = w_yes( 'system', $in, $r );
		w_check( w_ok( $r ) && ! file_exists( "$themes/prueba-tema" ), 'Sistema: con el segundo paso el tema se borra: ' . w_say( $r ) );
		$active = wp_get_theme();
		$r      = w_run( 'system', array( 'action' => 'delete', 'type' => 'theme', 'name' => $active->get( 'Name' ) ) );
		w_check( is_wp_error( $r ) && $active->exists() && is_dir( $active->get_stylesheet_directory() ), 'Sistema: el tema en uso no se borra: ' . w_say( $r ) );
		$r = w_do( 'system', array( 'action' => 'update_core' ) );
		$w_info['update_core_sin_red'] = w_say( $r );
		w_check( is_wp_error( $r ) || w_asks( $r ), 'Sistema: actualizar WordPress nunca corre en la primera llamada: ' . w_say( $r ) );
		deactivate_plugins( 'prueba-activa/prueba-activa.php' );
		$r = w_run( 'system', array( 'action' => 'delete', 'type' => 'plugin', 'name' => 'Prueba Activa' ) );
		w_check( w_ok( $r ) && ! file_exists( "$plugins/prueba-activa" ), 'Sistema: ya apagado, sí se borra (sin desinstalador): ' . w_say( $r ) );
	}
);

/* ================= Opciones del tema, CSS adicional y tema de bloques ================= */
w_section(
	'Tema',
	function () use ( &$w_info ) {
		$themes = get_theme_root();
		$was    = get_stylesheet();
		wp_mkdir_p( "$themes/prueba-clasico" );
		file_put_contents( "$themes/prueba-clasico/style.css", "/*\nTheme Name: Prueba Clasico\nVersion: 1.0\n*/\n" );
		file_put_contents( "$themes/prueba-clasico/index.php", "<?php\n" );
		file_put_contents( "$themes/prueba-clasico/functions.php", "<?php\nadd_theme_support( 'custom-background' );\nadd_action( 'customize_register', function ( \$c ) {\n\t\$c->add_section( 'prueba', array( 'title' => 'Prueba' ) );\n\t\$c->add_setting( 'prueba_color', array( 'default' => '#112233', 'sanitize_callback' => 'sanitize_hex_color' ) );\n\t\$c->add_control( new WP_Customize_Color_Control( \$c, 'prueba_color', array( 'label' => 'Color de prueba', 'section' => 'prueba' ) ) );\n\t\$c->add_setting( 'prueba_lema', array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ) );\n\t\$c->add_control( 'prueba_lema', array( 'label' => 'Lema de prueba', 'section' => 'prueba', 'type' => 'text' ) );\n\t\$c->add_setting( 'prueba_grupo[tono]', array( 'default' => 'claro', 'sanitize_callback' => 'sanitize_key' ) );\n\t\$c->add_control( 'prueba_grupo[tono]', array( 'label' => 'Tono de prueba', 'section' => 'prueba', 'type' => 'select', 'choices' => array( 'claro' => 'Claro', 'oscuro' => 'Oscuro' ) ) );\n} );\n" );
		wp_clean_themes_cache();
		switch_theme( 'prueba-clasico' );
		require "$themes/prueba-clasico/functions.php";
		$mods = get_theme_mods();
		$r    = w_do( 'theme', array( 'action' => 'get', 'part' => 'options' ) );
		$w_info['tema_clasico_opciones'] = w_say( $r );
		w_check( is_array( $r ) && false !== strpos( (string) wp_json_encode( $r ), 'prueba_color' ) && false !== strpos( (string) wp_json_encode( $r ), 'prueba_lema' ), 'Tema: get lista las opciones que el tema registra en el Personalizador real' );
		w_check( ! isset( $GLOBALS['wp_customize'] ), 'Tema: leerlas no deja el Personalizador cargado en la petición' );
		$r = w_run( 'theme', array( 'action' => 'set_options', 'set' => array( 'prueba_color' => '#aa0000', 'prueba_lema' => 'Hola de prueba', 'prueba_grupo[tono]' => 'oscuro' ) ) );
		w_check( w_ok( $r ) && '#aa0000' === get_theme_mod( 'prueba_color' ) && 'Hola de prueba' === get_theme_mod( 'prueba_lema' ) && 'oscuro' === ( get_theme_mod( 'prueba_grupo' )['tono'] ?? '' ), 'Tema: las opciones se guardan por el Personalizador (también una agrupada): ' . w_say( $r ) . ' → ' . w_say( get_theme_mods() ) );
		$r = w_do( 'theme', array( 'action' => 'set_options', 'set' => array( 'prueba_color' => 'rojo' ) ) );
		w_check( is_wp_error( $r ) && '#aa0000' === get_theme_mod( 'prueba_color' ), 'Tema: un color que no lo es se rechaza: ' . w_say( $r ) );
		$r = w_do( 'theme', array( 'action' => 'set_options', 'set' => array( 'prueba_grupo[tono]' => 'morado' ) ) );
		w_check( is_wp_error( $r ), 'Tema: un valor fuera de la lista se rechaza: ' . w_say( $r ) );
		$r = w_do( 'theme', array( 'action' => 'set_options', 'set' => array( 'blogname' => 'Otro', 'custom_logo' => 3 ) ) );
		w_check( is_wp_error( $r ), 'Tema: lo que es de otras herramientas (nombre, logo) no se cambia aquí: ' . w_say( $r ) );
		$r = w_run( 'theme', array( 'action' => 'undo' ) );
		w_check( w_ok( $r ) && $mods === get_theme_mods(), 'Tema: deshacer deja las opciones idénticas (también las que no existían): ' . w_say( $r ) . ' → ' . w_say( get_theme_mods() ) );

		$in = array( 'action' => 'set_css', 'mode' => 'append', 'css' => 'body { color: #cc0000; }' );
		$r  = w_do( 'theme', $in );
		w_check( w_asks( $r ) && '' === wp_get_custom_css(), 'Tema: el CSS adicional primero avisa y NO cambia nada: ' . w_say( $r ) );
		$r = w_yes( 'theme', $in, $r );
		w_check( w_ok( $r ) && false !== strpos( wp_get_custom_css(), '#cc0000' ), 'Tema: con el segundo paso el CSS queda guardado: ' . w_say( $r ) );
		$r = w_do( 'theme', array( 'action' => 'set_css', 'mode' => 'replace', 'css' => 'a{} </style><script>alert(1)</script>' ) );
		w_check( is_wp_error( $r ) && false === strpos( wp_get_custom_css(), 'script' ), 'Tema: CSS con marcado se rechaza: ' . w_say( $r ) );
		$r = w_run( 'theme', array( 'action' => 'undo' ) );
		w_check( w_ok( $r ) && '' === wp_get_custom_css(), 'Tema: deshacer deja el CSS como estaba: ' . w_say( $r ) );
		$r = w_do( 'theme', array( 'action' => 'set_styles', 'set' => array( 'styles.color.background' => '#fafafa' ) ) );
		w_check( is_wp_error( $r ), 'Tema: en un tema clásico, lo de temas de bloques se rechaza en llano: ' . w_say( $r ) );

		// Tema de bloques.
		switch_theme( 'twentytwentyfive' );
		WP_Theme_JSON_Resolver::clean_cached_data();
		$user = function () {
			WP_Theme_JSON_Resolver::clean_cached_data();
			wp_cache_flush();
			return WP_Theme_JSON_Resolver::get_user_data()->get_raw_data();
		};
		$tpl = function () {
			wp_cache_flush();
			$t = get_block_template( 'twentytwentyfive//index', 'wp_template' );
			return $t ? array( $t->source, $t->content ) : array( '', '' );
		};
		$r = w_do( 'theme', array( 'action' => 'get' ) );
		$w_info['tema_bloques_get'] = w_say( $r );
		w_check( is_array( $r ) && ! is_wp_error( $r ), 'Tema de bloques: get lee: ' . w_say( $r ) );
		$before = $user();
		$r      = w_run( 'theme', array( 'action' => 'set_styles', 'set' => array( 'styles.color.background' => '#fafafa' ) ) );
		w_check( w_ok( $r ) && '#fafafa' === ( $user()['styles']['color']['background'] ?? '' ), 'Tema de bloques: un estilo global se guarda: ' . w_say( $r ) );
		$r = w_run( 'theme', array( 'action' => 'undo' ) );
		w_check( w_ok( $r ) && ( $before['styles'] ?? array() ) === ( $user()['styles'] ?? array() ), 'Tema de bloques: deshacer deja los estilos como estaban: ' . w_say( $r ) . ' → ' . w_say( $user() ) );
		$orig = $tpl();
		$new  = "<!-- wp:paragraph -->\n<p>Hola plantilla de prueba</p>\n<!-- /wp:paragraph -->";
		$in   = array( 'action' => 'edit_template', 'kind' => 'template', 'name' => 'index', 'content' => $new );
		$r    = w_do( 'theme', $in );
		w_check( w_asks( $r ) && $orig === $tpl() && 'theme' === $orig[0], 'Tema de bloques: editar una plantilla primero avisa y NO cambia nada: ' . w_say( $r ) );
		$r = w_yes( 'theme', $in, $r );
		w_check( w_ok( $r ) && 'custom' === $tpl()[0] && false !== strpos( $tpl()[1], 'Hola plantilla de prueba' ), 'Tema de bloques: con el segundo paso queda la copia editada: ' . w_say( $r ) . ' → ' . w_say( $tpl() ) );
		$r = w_run( 'theme', array( 'action' => 'undo' ) );
		w_check( w_ok( $r ) && $orig === $tpl(), 'Tema de bloques: deshacer vuelve a la del tema: ' . w_say( $r ) . ' → ' . w_say( array( $tpl()[0] ) ) );
		w_run( 'theme', $in );
		$edited = $tpl();
		$in2    = array( 'action' => 'reset_template', 'kind' => 'template', 'name' => 'index' );
		$r      = w_do( 'theme', $in2 );
		w_check( w_asks( $r ) && $edited === $tpl(), 'Tema de bloques: restablecer primero avisa y NO cambia nada: ' . w_say( $r ) );
		$r = w_yes( 'theme', $in2, $r );
		w_check( w_ok( $r ) && $orig === $tpl(), 'Tema de bloques: restablecer vuelve a la plantilla del tema: ' . w_say( $r ) );
		$r = w_run( 'theme', array( 'action' => 'undo' ) );
		w_check( w_ok( $r ) && 'custom' === $tpl()[0] && $edited[1] === $tpl()[1], 'Tema de bloques: y deshacer recupera la copia editada: ' . w_say( $r ) );
		w_run( 'theme', $in2 );
		switch_theme( $was );
	}
);

/* ================= Exportar, salud del sitio y datos personales ================= */
w_section(
	'Herramientas',
	function () use ( $admin, &$mails, &$w_info ) {
		$files = function () {
			$dir = wp_upload_dir()['basedir'];
			return is_dir( $dir ) ? count( iterator_to_array( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) ) ) : 0;
		};
		$n = $files();
		$r = w_do( 'site-tools', array( 'action' => 'export', 'content' => 'posts' ) );
		$w_info['exportar'] = w_say( $r );
		w_check( is_array( $r ) && false !== strpos( (string) wp_json_encode( $r, JSON_UNESCAPED_SLASHES ), 'export.php?download=true' ) && $n === $files(), 'Herramientas: exportar da el enlace de descarga de WordPress y no guarda ningún archivo' );
		$r = w_do( 'site-tools', array( 'action' => 'export', 'content' => 'no-existe' ) );
		w_check( is_wp_error( $r ), 'Herramientas: un tipo de contenido que no existe se rechaza: ' . w_say( $r ) );
		$r = w_do( 'site-tools', array( 'action' => 'import' ) );
		$w_info['importar'] = w_say( $r );
		w_check( is_array( $r ) && false !== strpos( (string) wp_json_encode( $r ), 'wordpress-importer' ), 'Herramientas: importar dice qué complemento falta' );
		foreach ( array( 'status', 'tests', 'info' ) as $section ) {
			$r    = w_do( 'site-tools', array( 'action' => 'site_health', 'section' => $section ) );
			$json = (string) wp_json_encode( $r, JSON_UNESCAPED_SLASHES );
			$leak = ( '' !== (string) DB_PASSWORD && false !== strpos( $json, (string) DB_PASSWORD ) ) || false !== strpos( $json, rtrim( ABSPATH, '/' ) . '/wp-' ) || false !== strpos( $json, (string) get_option( 'admin_email' ) );
			w_check( is_array( $r ) && ! is_wp_error( $r ) && ! $leak, 'Herramientas: salud del sitio (' . $section . ') contesta sin claves, rutas del servidor ni correos: ' . substr( $json, 0, 300 ) );
			$w_info[ 'salud_' . $section . '_bytes' ] = strlen( $json );
		}

		$mail = 'visitante.prueba@example.test';
		$cid  = wp_insert_comment( array( 'comment_post_ID' => (int) ( get_posts( array( 'numberposts' => 1, 'fields' => 'ids' ) )[0] ?? 1 ), 'comment_author' => 'Visitante de Prueba', 'comment_author_email' => $mail, 'comment_content' => 'Un comentario de prueba.', 'comment_approved' => 1, 'comment_author_IP' => '203.0.113.9' ) );
		$find = function ( $email, $type ) {
			$ids = get_posts( array( 'post_type' => 'user_request', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'post_name__in' => array( $type ) ) );
			foreach ( $ids as $id ) {
				if ( get_post( $id )->post_title === $email ) {
					return (int) $id;
				}
			}
			return 0;
		};
		$mails = array();
		$r     = w_run( 'site-tools', array( 'action' => 'privacy_request_create', 'type' => 'erase', 'email' => $mail ) );
		$id    = $find( $mail, 'remove_personal_data' );
		w_check( w_ok( $r ) && $id > 0 && 'request-pending' === get_post_status( $id ) && 1 === count( $mails ) && false !== strpos( $mails[0]['to'], $mail ), 'Datos personales: la solicitud de borrado queda pendiente y WordPress manda el correo de confirmación: ' . w_say( $r ) . ' correos: ' . count( $mails ) );
		w_check( false === strpos( w_say( $r ), $mail ), 'Datos personales: la respuesta no repite el correo completo' );
		$r = w_do( 'site-tools', array( 'action' => 'privacy_requests' ) );
		w_check( is_array( $r ) && false === strpos( (string) wp_json_encode( $r ), $mail ) && false !== strpos( (string) wp_json_encode( $r ), '@example.test' ), 'Datos personales: la lista lleva el correo tapado: ' . w_say( $r ) );
		$r = w_run( 'site-tools', array( 'action' => 'privacy_request_complete', 'request_id' => $id ) );
		w_check( is_wp_error( $r ) && get_comment( $cid )->comment_author_email === $mail, 'Datos personales: una solicitud que la persona no ha confirmado no se termina: ' . w_say( $r ) );
		// La persona confirma desde su correo (lo que hace el núcleo al abrir el enlace).
		wp_update_post( array( 'ID' => $id, 'post_status' => 'request-confirmed' ) );
		update_post_meta( $id, '_wp_user_request_confirmed_timestamp', time() );
		$in = array( 'action' => 'privacy_request_complete', 'request_id' => $id );
		$r  = w_do( 'site-tools', $in );
		w_check( w_asks( $r ) && get_comment( $cid )->comment_author_email === $mail && 'request-confirmed' === get_post_status( $id ), 'Datos personales: terminar el borrado primero avisa y NO borra nada: ' . w_say( $r ) );
		$r = w_yes( 'site-tools', $in, $r );
		wp_cache_flush();
		$c = get_comment( $cid );
		w_check( w_ok( $r ) && $c && $c->comment_author_email !== $mail && '203.0.113.9' !== $c->comment_author_IP && 'request-completed' === get_post_status( $id ), 'Datos personales: con el segundo paso corren los borradores del núcleo y la solicitud queda completada: ' . w_say( $r ) . ' → ' . w_say( array( $c->comment_author ?? null, get_post_status( $id ) ) ) );

		$mail2 = 'otra.persona@example.test';
		wp_insert_comment( array( 'comment_post_ID' => (int) get_comment( $cid )->comment_post_ID, 'comment_author' => 'Otra Persona', 'comment_author_email' => $mail2, 'comment_content' => 'Otro comentario.', 'comment_approved' => 1 ) );
		$r   = w_run( 'site-tools', array( 'action' => 'privacy_request_create', 'type' => 'export', 'email' => $mail2, 'send_confirmation' => false ) );
		$id2 = $find( $mail2, 'export_personal_data' );
		w_check( w_ok( $r ) && $id2 > 0 && 'request-confirmed' === get_post_status( $id2 ), 'Datos personales: una exportación registrada sin correo nace confirmada: ' . w_say( $r ) );
		$mails = array();
		$in    = array( 'action' => 'privacy_request_complete', 'request_id' => $id2 );
		$r     = w_do( 'site-tools', $in );
		w_check( w_asks( $r ) && array() === $mails && 'request-confirmed' === get_post_status( $id2 ), 'Datos personales: terminar la exportación primero avisa y NO manda nada: ' . w_say( $r ) );
		$r = w_yes( 'site-tools', $in, $r );
		$w_info['exportacion_personal'] = w_say( $r );
		w_check( w_ok( $r ) && 'request-completed' === get_post_status( $id2 ) && 1 === count( $mails ) && false !== strpos( $mails[0]['to'], $mail2 ) && false !== strpos( $mails[0]['body'], 'wp-personal-data-exports' ), 'Datos personales: con el segundo paso WordPress arma el archivo y le manda el enlace a la persona: ' . w_say( $r ) . ' correos: ' . count( $mails ) );
		w_check( false === strpos( w_say( $r ), 'wp-personal-data-exports' ), 'Datos personales: el enlace del archivo no vuelve al modelo' );

		$r   = w_run( 'site-tools', array( 'action' => 'privacy_request_create', 'type' => 'export', 'email' => 'tercera@example.test' ) );
		$id3 = $find( 'tercera@example.test', 'export_personal_data' );
		$r   = w_run( 'site-tools', array( 'action' => 'undo' ) );
		w_check( w_ok( $r ) && ! get_post( $id3 ), 'Datos personales: deshacer quita la solicitud recién creada: ' . w_say( $r ) );
		$in = array( 'action' => 'privacy_request_remove', 'request_id' => $id );
		$r  = w_do( 'site-tools', $in );
		w_check( w_asks( $r ) && (bool) get_post( $id ), 'Datos personales: quitar una solicitud primero avisa y NO la quita: ' . w_say( $r ) );
		$r = w_yes( 'site-tools', $in, $r );
		w_check( w_ok( $r ) && ! get_post( $id ), 'Datos personales: con el segundo paso se quita: ' . w_say( $r ) );
	}
);

/* ================= Actualizar WordPress: sin red, la descarga falla y nada cambia ================= */
w_section(
	'Actualizar',
	function () use ( &$w_info ) {
		$version = function () {
			return (string) preg_replace( '/.*\$wp_version = \'([^\']+)\'.*/s', '$1', (string) file_get_contents( ABSPATH . WPINC . '/version.php' ) );
		};
		$was   = $version();
		$offer = (object) array( 'response' => 'upgrade', 'download' => 'https://downloads.example.test/wordpress-99.zip', 'locale' => 'en_US', 'packages' => (object) array( 'full' => 'https://downloads.example.test/wordpress-99.zip', 'no_content' => '', 'new_bundled' => '', 'partial' => '', 'rollback' => '' ), 'current' => '99.0', 'version' => '99.0', 'php_version' => '7.4', 'mysql_version' => '5.5.5', 'new_bundled' => '6.7', 'partial_version' => '' );
		set_site_transient( 'update_core', (object) array( 'updates' => array( $offer ), 'last_checked' => time(), 'version_checked' => $was, 'translations' => array() ) );
		$asked = 0;
		$net   = function ( $pre, $args, $url ) use ( &$asked ) {
			$asked += false !== strpos( $url, 'wordpress-99.zip' ) ? 1 : 0;
			return new WP_Error( 'sin_red', 'Sin red en la prueba' );
		};
		add_filter( 'pre_http_request', $net, 10, 3 );
		$r = w_do( 'system', array( 'action' => 'updates' ) );
		w_check( false !== strpos( w_say( $r ), '99.0' ), 'Actualizar: updates dice la versión nueva: ' . w_say( $r ) );
		foreach ( array( array( 'action' => 'update_core' ), array( 'action' => 'update_all', 'what' => array( 'core' ) ) ) as $in ) {
			$asked = 0;
			$r     = w_do( 'system', $in );
			w_check( w_asks( $r ) && 0 === $asked && $was === $version() && false !== strpos( w_say( $r ), 'respaldo' ), 'Actualizar (' . $in['action'] . '): la primera llamada avisa, recomienda un respaldo y NO descarga ni toca nada: ' . w_say( $r ) );
			$r = w_yes( 'system', $in, $r );
			w_check( is_wp_error( $r ) && $asked > 0 && $was === $version() && ! file_exists( ABSPATH . '.maintenance' ), 'Actualizar (' . $in['action'] . '): con el segundo paso corre el actualizador real; si la descarga falla, WordPress sigue igual y sin mantenimiento: ' . w_say( $r ) );
			$w_info[ $in['action'] ] = is_wp_error( $r ) ? $r->get_error_data() : $r;
		}
		remove_filter( 'pre_http_request', $net, 10 );
		delete_site_transient( 'update_core' );
	}
);

/* ================= Nadie puede más que en el escritorio ================= */
w_section(
	'Permisos',
	function () use ( $admin, &$mails ) {
		wp_mkdir_p( WP_PLUGIN_DIR . '/prueba-permiso' );
		file_put_contents( WP_PLUGIN_DIR . '/prueba-permiso/prueba-permiso.php', "<?php\n/**\n * Plugin Name: Prueba Permiso\n * Version: 1.0\n */\n" );
		wp_cache_delete( 'plugins', 'plugins' );
		$login = get_userdata( $admin )->user_login;
		$req   = wp_create_user_request( 'permiso@example.test', 'remove_personal_data', array(), 'confirmed' );
		foreach ( array( 'editor', 'author', 'subscriber' ) as $role ) {
			$id = (int) wp_insert_user( array( 'user_login' => 'perm-' . $role, 'user_pass' => wp_generate_password(), 'user_email' => 'perm-' . $role . '@example.test', 'role' => $role ) );
			wp_set_current_user( $id );
			$before = w_opts();
			$mails  = array();
			foreach ( array(
				array( 'settings', array( 'action' => 'get' ) ),
				array( 'settings', array( 'action' => 'update', 'set' => array( 'anyone_can_register' => true ) ) ),
				array( 'profile', array( 'action' => 'get', 'user' => $login ) ),
				array( 'profile', array( 'action' => 'update', 'user' => $login, 'set' => array( 'email' => 'robo@example.test' ) ) ),
				array( 'profile', array( 'action' => 'app_password_create', 'user' => $login, 'name' => 'Robo' ) ),
				array( 'profile', array( 'action' => 'app_password_revoke', 'user' => $login, 'all' => true ) ),
				array( 'system', array( 'action' => 'delete', 'type' => 'plugin', 'name' => 'Prueba Permiso' ) ),
				array( 'system', array( 'action' => 'delete', 'type' => 'theme', 'name' => 'Twenty Twenty-Three' ) ),
				array( 'system', array( 'action' => 'update_core', 'reinstall' => true ) ),
				array( 'system', array( 'action' => 'update_all' ) ),
				array( 'site-tools', array( 'action' => 'export', 'content' => 'all' ) ),
				array( 'site-tools', array( 'action' => 'import' ) ),
				array( 'site-tools', array( 'action' => 'site_health' ) ),
				array( 'site-tools', array( 'action' => 'privacy_requests' ) ),
				array( 'site-tools', array( 'action' => 'privacy_request_complete', 'request_id' => (int) $req ) ),
				array( 'site-tools', array( 'action' => 'privacy_request_remove', 'request_id' => (int) $req ) ),
				array( 'theme', array( 'action' => 'set_css', 'mode' => 'replace', 'css' => 'a{color:red}' ) ),
				array( 'theme', array( 'action' => 'edit_template', 'kind' => 'template', 'name' => 'index', 'content' => '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' ) ),
			) as $case ) {
				$r = w_run( $case[0], $case[1] );
				w_check( is_wp_error( $r ), 'Permisos (' . $role . '): ' . $case[0] . ' ' . $case[1]['action'] . ' se niega: ' . w_say( $r ) );
				// Saltarse la comprobación de permiso y llamar directo a ejecutar tampoco sirve.
				$r = wp_get_ability( 'digitalisimo-ia/admin-' . $case[0] )->execute( $case[1] );
				w_check( is_wp_error( $r ), 'Permisos (' . $role . '): ' . $case[0] . ' ' . $case[1]['action'] . ' ejecutado directo también se niega: ' . w_say( $r ) );
			}
			w_check( $before === w_opts() && array() === $mails && file_exists( WP_PLUGIN_DIR . '/prueba-permiso/prueba-permiso.php' ) && 'request-confirmed' === get_post_status( (int) $req ) && 0 === count( WP_Application_Passwords::get_user_application_passwords( $admin ) ), 'Permisos (' . $role . '): nada cambió, ningún correo salió (difieren: ' . w_diff( $before, w_opts() ) . ')' );
			wp_set_current_user( $admin );
		}
	}
);
