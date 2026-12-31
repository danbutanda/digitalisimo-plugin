<?php
/**
 * Sonda del diseño general (se suma a la de ia-page-widgets): ruta POST /digi-pw/v1/diseno con `paso`.
 *   preparar   páginas, colores que se usan, una plantilla para el mantenimiento, fuentes y un .zip de íconos en la biblioteca
 *   estado     lo que hay en la base (kit, código, fuentes, íconos, mantenimiento), para comparar antes y después
 *   actualizar guarda una página como el botón «Actualizar» del editor (otra persona, con el árbol que se le diga)
 *   sin_html   de ahí en adelante nadie tiene `unfiltered_html` (como en una red o con DISALLOW_UNFILTERED_HTML), o ya otra vez
 *   siembra    el CSS del sitio y el de una página, y un código encendido, puestos por quien sí podía
 *   pagina, iconos, sobras, errores   los ajustes de una página, los archivos de íconos, carpetas temporales y el registro de PHP
 *   php        corre un archivo suelto de /digi-pw (sólo para desarrollar)
 */
defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', function () {
	register_rest_route( 'digi-pw/v1', '/diseno', array(
		'methods'             => 'POST',
		'permission_callback' => function ( WP_REST_Request $r ) {
			$token = trim( (string) @file_get_contents( '/digi-pw/token.txt' ) );
			if ( '' === $token || ! hash_equals( $token, (string) $r->get_header( 'x-digi-pw' ) ) ) {
				return false;
			}
			wp_set_current_user( 1 );
			return true;
		},
		'callback'            => 'digi_pw_design',
	) );
} );

add_filter( 'map_meta_cap', function ( $caps, $cap ) {
	return 'unfiltered_html' === $cap && get_option( 'digi_pw_sin_html' ) ? array( 'do_not_allow' ) : $caps;
}, 10, 2 );

/** Una fuente .ttf mínima y de verdad (tablas cmap, head, hhea, maxp), y su .woff. */
function digi_pw_font( $ext ) {
	$tables = array( 'cmap' => str_repeat( "\0", 40 ), 'head' => str_repeat( "\1", 54 ) . "\0\0", 'hhea' => str_repeat( "\0", 36 ), 'maxp' => str_repeat( "\0", 32 ) );
	$n      = count( $tables );
	if ( 'ttf' === $ext ) {
		$at  = 12 + 16 * $n;
		$dir = '';
		foreach ( $tables as $tag => $body ) {
			$dir .= $tag . pack( 'NNN', 0, $at, strlen( $body ) );
			$at  += strlen( $body );
		}
		return "\x00\x01\x00\x00" . pack( 'nnnn', $n, 64, 2, 0 ) . $dir . implode( '', $tables );
	}
	$at  = 44 + 20 * $n;
	$dir = '';
	foreach ( $tables as $tag => $body ) {
		$dir .= $tag . pack( 'NNNN', $at, strlen( $body ), strlen( $body ), 0 );
		$at  += strlen( $body );
	}
	return 'wOFF' . "\x00\x01\x00\x00" . pack( 'Nnn', $at, $n, 0 ) . pack( 'N', 400 ) . pack( 'nn', 1, 0 ) . str_repeat( "\0", 20 ) . $dir . implode( '', $tables );
}

/** Un archivo en la biblioteca, sin pasar por los tipos que WordPress admite (como si ya estuviera ahí). */
function digi_pw_attach( $name, $body ) {
	$up = wp_upload_dir();
	file_put_contents( $up['path'] . '/' . $name, $body );
	$id = wp_insert_attachment( array( 'post_title' => pathinfo( $name, PATHINFO_FILENAME ), 'post_mime_type' => 'application/octet-stream', 'guid' => $up['url'] . '/' . $name ), $up['path'] . '/' . $name );
	return (int) $id;
}

/** Un conjunto de Fontello de mentira, con sus íconos; `$more` agrega o cambia archivos. */
function digi_pw_icons( array $more = array(), $name = 'ferreteria', $prefix = 'ferre-' ) {
	$glyphs = array();
	foreach ( array( 'martillo', 'taladro', 'llave' ) as $i => $css ) {
		$glyphs[] = array( 'uid' => 'u' . $i, 'css' => $css, 'code' => 59392 + $i );
	}
	$files = $more + array(
		'config.json'                   => wp_json_encode( array( 'name' => $name, 'css_prefix_text' => $prefix, 'glyphs' => $glyphs ) ),
		'css/' . $name . '.css'         => "@font-face { font-family: '$name'; src: url('../font/$name.woff') format('woff'); }\n[class^=\"$prefix\"]:before { font-family: '$name'; margin-left: .2em; }\n.{$prefix}martillo:before { content: '\\e800'; }",
		'font/' . $name . '.woff'       => digi_pw_font( 'woff' ),
		'demo.html'                     => '<script>alert(1)</script>',
		'README.txt'                    => 'x',
		'LICENSE.txt'                   => 'x',
	);
	$path  = wp_tempnam( 'iconos.zip' );
	$zip   = new ZipArchive();
	$zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE );
	foreach ( $files as $file => $body ) {
		if ( null !== $body ) {
			$zip->addFromString( 'fontello-abc/' . $file, $body );
		}
	}
	$zip->close();
	$body = file_get_contents( $path );
	unlink( $path );
	return $body;
}

function digi_pw_design_state() {
	wp_cache_flush();
	$kit  = (int) get_option( 'elementor_active_kit' );
	$rows = array();
	foreach ( get_posts( array( 'post_type' => array( 'elementor_snippet', 'elementor_font', 'elementor_icons' ), 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $p ) {
		$metas = array_filter( get_post_meta( $p->ID ), function ( $k ) { return preg_match( '/^(_elementor_(location|priority|code|extra_options|conditions)|elementor_)/', $k ) && ! in_array( $k, array( '_elementor_css' ), true ); }, ARRAY_FILTER_USE_KEY );
		ksort( $metas );
		$rows[] = array( $p->ID, $p->post_type, $p->post_status, $p->post_title, $metas );
	}
	$opts = array();
	foreach ( array( 'mode', 'exclude_mode', 'exclude_roles', 'template_id' ) as $o ) {
		$opts[ $o ] = get_option( 'elementor_maintenance_mode_' . $o, null );
	}
	global $wpdb;
	return array( 'kit' => $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_elementor_page_settings'", $kit ) ), 'piezas' => $rows, 'mantenimiento' => $opts, 'variables' => get_post_meta( $kit, '_elementor_global_variables', true ) );
}

function digi_pw_design( WP_REST_Request $r ) {
	$step = (string) $r->get_param( 'paso' );
	$kit  = (int) get_option( 'elementor_active_kit' );
	if ( 'php' === $step ) {
		// Sólo para desarrollar con el sitio encendido.
		ob_start();
		$out = include '/digi-pw/' . basename( (string) $r->get_param( 'archivo' ) );
		return array( 'texto' => ob_get_clean(), 'da' => $out );
	}
	if ( 'sin_html' === $step ) {
		update_option( 'digi_pw_sin_html', $r->get_param( 'si' ) ? 1 : 0 );
		return array( 'puede' => current_user_can( 'unfiltered_html' ) );
	}
	if ( 'siembra' === $step ) {
		$css  = (string) $r->get_param( 'css' );
		$page = (int) $r->get_param( 'post' );
		foreach ( array( $kit, $page ) as $id ) {
			$set = (array) get_post_meta( $id, '_elementor_page_settings', true );
			unset( $set['custom_css'], $set[0] );
			update_post_meta( $id, '_elementor_page_settings', wp_slash( $set + ( '' !== $css ? array( 'custom_css' => $css ) : array() ) ) );
		}
		$code = wp_insert_post( array( 'post_type' => 'elementor_snippet', 'post_status' => 'publish', 'post_title' => 'Etiquetas', 'meta_input' => wp_slash( array( '_elementor_code' => '<script>window.digiEtiqueta=1;</script><noscript><iframe src="https://medidor.test/ns.html"></iframe></noscript>', '_elementor_location' => 'elementor_head', '_elementor_priority' => '1', '_elementor_conditions' => array( 'include/general' ) ) ) ) );
		\ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager()->get_cache()->regenerate(); // Como al guardarlo en su pantalla.
		return array( 'codigo' => $code );
	}
	if ( 'pagina' === $step ) {
		wp_cache_flush();
		global $wpdb;
		return array( 'da' => $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key IN ( '_elementor_page_settings', '_wp_page_template', '_elementor_data' ) ORDER BY meta_key", (int) $r->get_param( 'post' ) ), ARRAY_N ) );
	}
	if ( 'iconos' === $step ) {
		$dir = wp_upload_dir()['basedir'] . '/elementor/custom-icons';
		$out = array();
		foreach ( is_dir( $dir ) ? new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) : array() as $file ) {
			$out[] = substr( (string) $file, strlen( $dir ) );
		}
		return array( 'da' => $out );
	}
	if ( 'sobras' === $step ) {
		return array( 'da' => array_map( 'basename', (array) glob( trailingslashit( get_temp_dir() ) . 'digi-iconos-*' ) ) );
	}
	if ( 'errores' === $step ) {
		$log = is_readable( '/digi-pw/debug.log' ) ? file( '/digi-pw/debug.log', FILE_IGNORE_NEW_LINES ) : array();
		return array( 'da' => array_values( array_unique( array_map( function ( $l ) { return preg_replace( '/^\[[^\]]+\] /', '', $l ); }, preg_grep( '/PHP (Warning|Notice|Deprecated|Fatal).*(digitalisimo\.chatbot|modules\/theme-elements)/', $log ) ) ) ) );
	}
	if ( 'preparar' === $step ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		// Con el sitio encendido se puede correr varias veces: fuera lo de la vez anterior.
		foreach ( get_posts( array( 'post_type' => array( 'attachment', 'elementor_snippet', 'elementor_font', 'elementor_icons' ), 'post_status' => array( 'any', 'trash', 'inherit' ), 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $old ) {
			wp_delete_post( $old, true );
		}
		foreach ( get_posts( array( 'post_type' => array( 'page', 'elementor_library' ), 'post_status' => array( 'any', 'trash' ), 'posts_per_page' => -1 ) ) as $old ) {
			if ( in_array( $old->post_title, array( 'Página del diseño', 'Otra página', 'Volvemos pronto', 'Sin constructor' ), true ) ) {
				wp_delete_post( $old->ID, true );
			}
		}
		// El permiso de las clases lo reparte una migración del constructor al entrar al escritorio, y aquí nadie entra.
		if ( class_exists( '\Elementor\Modules\GlobalClasses\Database\Migrations\Add_Capabilities' ) ) {
			get_role( 'administrator' )->add_cap( \Elementor\Modules\GlobalClasses\Database\Migrations\Add_Capabilities::UPDATE_CLASS );
		}
		update_option( 'digi_pw_sin_html', 0 );
		$doc = \Elementor\Plugin::$instance->documents->get( $kit, false );
		$doc->save( array( 'settings' => array( 'custom_colors' => array( array( '_id' => 'verde01', 'title' => 'Verde marca', 'color' => '#0A7A3B' ) ), 'button_background_color' => '#112233' ) ) );
		$tree = array( array( 'id' => 'dic0001', 'elType' => 'container', 'settings' => array(), 'isInner' => false, 'elements' => array( array( 'id' => 'dih0001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Diseño', '__globals__' => array( 'title_color' => 'globals/colors?id=verde01' ) ), 'elements' => array() ), array( 'id' => 'dih0002', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Segundo' ), 'elements' => array() ) ) ) );
		$make = function ( $title, $type, $status = 'publish' ) use ( $tree ) {
			$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => $status, 'post_title' => $title, 'post_author' => 1 ) );
			update_post_meta( $id, '_elementor_edit_mode', 'builder' );
			update_post_meta( $id, '_elementor_template_type', 'page' === $type ? 'wp-page' : 'page' );
			\Elementor\Plugin::$instance->documents->get( $id, false )->save( array( 'elements' => $tree ) );
			return $id;
		};
		$page = $make( 'Página del diseño', 'page' );
		$two  = $make( 'Otra página', 'page' );
		$tpl  = $make( 'Volvemos pronto', 'elementor_library' );
		if ( ! get_option( 'page_on_front' ) ) { update_option( 'digi_pw_x', 1 ); }
		$files = array( 'woff' => digi_pw_attach( 'Marca-Regular.woff', digi_pw_font( 'woff' ) ), 'ttf' => digi_pw_attach( 'Marca-Regular.ttf', digi_pw_font( 'ttf' ) ), 'negrita' => digi_pw_attach( 'Marca-Bold.woff', digi_pw_font( 'woff' ) ), 'falsa' => digi_pw_attach( 'Falsa.woff', '<?php echo 1; ?>' . str_repeat( 'x', 80 ) ), 'cortada' => digi_pw_attach( 'Cortada.woff', substr( digi_pw_font( 'woff' ), 0, -9 ) ), 'iconos' => digi_pw_attach( 'fontello.zip', digi_pw_icons( array( 'font/ferreteria.svg' => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:x="http://www.w3.org/2000/svg"><x:script>alert(1)</x:script></svg>', 'font/ferreteria.eot' => 'x', 'css/animation.css' => 'body{display:none}' ) ) ) );
		foreach ( array( 'programa' => array( 'css/x.php' => '<?php' ), 'escapa' => array( '../fuera.css' => 'a{}' ), 'importa' => array( 'css/ferreteria.css' => "@\\69mport '//malo.test/x.css';" ), 'todo el sitio' => array( 'css/ferreteria.css' => 'body{display:none}' ), 'otro sitio' => array( 'css/ferreteria.css' => '.ferre-a{background:u\\72l(https://malo.test/a.png)}' ), 'nombre' => array( 'config.json' => wp_json_encode( array( 'name' => '../../x', 'css_prefix_text' => 'a-', 'glyphs' => array( array( 'css' => 'b' ) ) ) ) ), 'disfraz' => array( 'font/ferreteria.woff' => 'GIF89a' . str_repeat( 'x', 90 ) ) ) as $what => $more ) {
			$files[ 'zip_' . $what ] = digi_pw_attach( 'malo-' . $what . '.zip', digi_pw_icons( $more ) );
		}
		$front = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Sin constructor' ) );
		return array( 'kit' => $kit, 'pagina' => $page, 'otra' => $two, 'plantilla' => $tpl, 'suelta' => $front, 'archivos' => $files, 'url' => get_permalink( $page ), 'url_otra' => get_permalink( $two ) );
	}
	if ( 'actualizar' === $step ) {
		// Otra persona (o la misma) pulsa «Actualizar»: el editor manda el árbol y los ajustes, y publica.
		$post = (int) $r->get_param( 'post' );
		$who  = get_user_by( 'login', 'otra_admin' );
		$who  = $who ? $who->ID : wp_insert_user( array( 'user_login' => 'otra_admin', 'user_pass' => wp_generate_password(), 'role' => 'administrator', 'display_name' => 'Otra Admin' ) );
		if ( $r->get_param( 'otra' ) ) {
			wp_set_current_user( $who );
		}
		$tree = json_decode( (string) get_post_meta( $post, '_elementor_data', true ), true );
		foreach ( (array) $r->get_param( 'cambia' ) as $from => $to ) {
			$tree = json_decode( str_replace( wp_json_encode( (string) $from ), wp_json_encode( (string) $to ), wp_json_encode( $tree ) ), true );
		}
		if ( $r->get_param( 'pendiente' ) ) {
			$tree = \Elementor\Plugin::$instance->documents->get_doc_or_auto_save( $post, 1 )->get_elements_data();
		}
		$ok = \Elementor\Plugin::$instance->documents->get( $post, false )->save( array( 'elements' => $tree, 'settings' => array( 'post_status' => 'publish' ) + (array) $r->get_param( 'ajustes' ) ) );
		wp_set_current_user( 1 );
		wp_cache_flush();
		$autos = get_posts( array( 'post_type' => 'revision', 'post_parent' => $post, 'post_status' => 'inherit', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'DESC' ) );
		$told  = Digitalisimo_AI_Pending_Guard::told( $post );
		ob_start();
		Digitalisimo_AI_Pending_Guard::notice();
		return array( 'ok' => $ok, 'aviso' => $told, 'escritorio' => ob_get_clean(), 'publica' => get_post_meta( $post, '_elementor_data', true ), 'revisiones' => array_map( function ( $p ) { return array( $p->ID, $p->post_name, (int) $p->post_author, strlen( (string) get_metadata( 'post', $p->ID, '_elementor_data', true ) ), substr_count( (string) get_metadata( 'post', $p->ID, '_elementor_data', true ), 'CONFIRMADO' ) ); }, $autos ) );
	}
	if ( 'descarta' === $step ) {
		// La dueña abre el editor, que le muestra lo confirmado; lo regresa a como estaba y pulsa «Actualizar».
		$post = (int) $r->get_param( 'post' );
		$docs = \Elementor\Plugin::$instance->documents;
		$seen = wp_json_encode( $docs->get_doc_or_auto_save( $post, 1 )->get_elements_data() );
		$ok   = $docs->get( $post, false )->save( array( 'elements' => json_decode( str_replace( 'POR DESCARTAR', (string) $r->get_param( 'antes' ), $seen ), true ), 'settings' => array( 'post_status' => 'publish' ) ) );
		return array( 'veia' => false !== strpos( $seen, 'POR DESCARTAR' ), 'ok' => $ok, 'aviso' => Digitalisimo_AI_Pending_Guard::told( $post ) );
	}
	if ( 'editor_ajeno' === $step ) {
		// Otra persona dejó cambios en su editor (su autoguardado, sin huella nuestra) y ésta guarda la página con otro diseño.
		$post  = (int) $r->get_param( 'post' );
		$who   = get_user_by( 'login', 'otra_admin' )->ID;
		$docs  = \Elementor\Plugin::$instance->documents;
		$swap  = function ( $to ) use ( $post ) { return json_decode( str_replace( 'CONFIRMADO', $to, (string) get_post_meta( $post, '_elementor_data', true ) ), true ); };
		$count = function ( $like ) use ( $post, $who ) { wp_cache_flush(); return count( array_filter( get_posts( array( 'post_type' => 'revision', 'post_parent' => $post, 'post_status' => 'inherit', 'posts_per_page' => -1, 'author' => $who ) ), function ( $p ) use ( $like ) { return false !== strpos( $p->post_name, $like ) && false !== strpos( (string) get_metadata( 'post', $p->ID, '_elementor_data', true ), 'DE SU EDITOR' ); } ) ); };
		wp_set_current_user( $who );
		$docs->get( $post, false )->get_autosave( 0, true )->save( array( 'elements' => $swap( 'DE SU EDITOR' ), 'settings' => array( 'post_status' => 'autosave' ) ) );
		$had = $count( '-autosave' );
		wp_set_current_user( 1 );
		$ok = $docs->get( $post, false )->save( array( 'elements' => $swap( 'DE QUIEN PUBLICA' ), 'settings' => array( 'post_status' => 'publish' ) ) );
		wp_set_current_user( $who );
		$told = Digitalisimo_AI_Pending_Guard::told( $post );
		wp_set_current_user( 1 );
		return array( 'antes' => $had, 'ok' => $ok, 'guardado' => $count( '-revision-v1' ), 'aviso' => $told );
	}
	return digi_pw_design_state();
}
