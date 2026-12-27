<?php
/**
 * Pasos de save-site-part.sh (Playground con run-blueprint, un proceso PHP por paso, sin Chrome): guardar una cabecera
 * en un sitio con miles de entradas visitadas, con WordPress, el núcleo y todos nuestros plugins.
 *   setup    activa los plugins y los elementos atómicos
 *   seed     una cabecera para todo el sitio, una página y DIGI_DOCS entradas con sus metadatos
 *   visit    una visita de verdad a una entrada: el núcleo apunta la cabecera como incrustada en ella
 *   relate   esa relación (la que dejó la visita), copiada a todas las entradas, como si ya las hubieran visitado
 *   <quien>-<qué>  `quien`: antes (el gancho del núcleo) o ahora (el nuestro); `qué`: page, header (update-page-settings
 *            del MCP) o publish (Document::save() de la cabecera con sus elementos, lo que hace «Publicar»). Cada entrada
 *            tiene sus archivos CSS (copias de los que dejó la visita): se cuenta cuántos quedan tras el guardado
 *   promote-stage  como una herramienta del MCP sobre la cabecera publicada: una clase global nueva en su elemento, que
 *            queda en el autoguardado (`Document_Mutation_Save`); invalida las entradas, como cualquier guardado
 *   promote-visit  una visita a una entrada entre el cambio y la publicación: vuelve a dejar válidos sus estilos, con
 *            las clases de la cabecera publicada
 *   promote-publish  `publish-document` del MCP: promueve el autoguardado sin `Document::save()`
 *   promote-check  otra visita: ¿trae la entrada los estilos de la clase nueva de la cabecera? Con
 *            DIGI_PROMOTE_ANTES=1 la publicación corre sin el aviso de `Css_Sync` a `Style_Relations`, como antes
 * Sin salida a internet, sin WP-Cron y sin actualizaciones automáticas: los plugins montados son copias, pero nada
 * debe poder reescribirlos. Nada de esto se publica.
 */
$digi_step = (string) getenv( 'DIGI_STEP' );
$digi_dir  = '/wordpress/wp-content/probe';
$digi_file = $digi_dir . '/result.json';
$digi_out  = is_file( $digi_file ) ? (array) json_decode( (string) file_get_contents( $digi_file ), true ) : array();
$digi_docs = max( 50, (int) getenv( 'DIGI_DOCS' ) );
$_SERVER['HTTP_HOST']      = 'playground.test';
$_SERVER['REQUEST_METHOD'] = 'GET';
$digi_visit                = in_array( $digi_step, array( 'visit', 'promote-visit', 'promote-check' ), true );
$_SERVER['REQUEST_URI']    = $digi_visit ? '/?p=' . (int) $digi_out['ids']['post'] : '/wp-admin/admin-ajax.php';
if ( $digi_visit ) {
	$_GET['p'] = (string) $digi_out['ids']['post'];
}
register_shutdown_function(
	static function () use ( $digi_step, $digi_dir ) {
		$e = error_get_last();
		if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			file_put_contents( $digi_dir . '/fatal.log', $digi_step . ' ' . $e['message'] . ' en ' . $e['file'] . ':' . $e['line'] . "\n", FILE_APPEND );
		}
	}
);
foreach ( array( 'DISABLE_WP_CRON', 'AUTOMATIC_UPDATER_DISABLED', 'WP_HTTP_BLOCK_EXTERNAL' ) as $digi_constant ) {
	defined( $digi_constant ) || define( $digi_constant, true );
}
require '/wordpress/wp-load.php';
add_filter( 'pre_http_request', static function () { return new WP_Error( 'sin_red', 'La prueba no sale a internet.' ); }, 1 );
require_once ABSPATH . 'wp-admin/includes/plugin.php';
function digi_sp_tree( $text, array $classes = array( 'g-aaa1111' ) ) {
	return array( array( 'id' => 'c1', 'elType' => 'e-div-block', 'settings' => array( 'classes' => array( '$$type' => 'classes', 'value' => $classes ) ), 'styles' => array(), 'elements' => array( array( 'id' => 'w1', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => $text ), 'elements' => array() ) ) ) );
}
/** Una clase global con un estilo de verdad: la visita deja su archivo CSS (sin estilos, el núcleo no escribe ninguno). */
function digi_sp_class( $id, $label, $color ) {
	return array( 'id' => $id, 'type' => 'class', 'label' => $label, 'variants' => array( array( 'meta' => array( 'breakpoint' => 'desktop', 'state' => null ), 'props' => array( 'color' => array( '$$type' => 'color', 'value' => $color ) ), 'custom_css' => null ) ) );
}
/** Una visita de verdad a la entrada: devuelve el HTML. */
function digi_sp_visit() {
	define( 'WP_USE_THEMES', true );
	remove_action( 'template_redirect', 'redirect_canonical' );
	wp();
	ob_start();
	require ABSPATH . WPINC . '/template-loader.php';
	return (string) ob_get_clean();
}
/** Los archivos CSS de clases globales de una entrada (o de todas, con 0). */
function digi_sp_files( $id = 0 ) {
	return (array) glob( \Elementor\Core\Files\Base::get_base_uploads_dir() . 'css/global-' . ( $id ? (int) $id : '*' ) . '-*.css' );
}
/** ¿Siguen válidos los estilos de clases globales de la entrada? Y lo que sirve su archivo de escritorio. */
function digi_sp_state( $id ) {
	$tree = get_option( DIGI_ROOT . 'global', array() );
	$file = \Elementor\Core\Files\Base::get_base_uploads_dir() . 'css/global-' . (int) $id . '-frontend-desktop.css';
	return array( 'valid' => ! empty( $tree['children'][ $id ]['children']['frontend']['state'] ), 'css' => is_file( $file ) ? substr( (string) file_get_contents( $file ), 0, 300 ) : null );
}
const DIGI_ROOT = 'elementor_atomic_cache_validity__';

if ( 'setup' === $digi_step ) {
	foreach ( array( 'digitalisimo-elements/pro-elements.php', 'digitalisimo-seo/digitalisimo-integrations.php', 'digitalisimo.chatbot/digitalisimo-chatbot.php', 'digitalisimo-tools/digitalisimo-tools.php' ) as $p ) {
		$r = activate_plugin( $p );
		if ( is_wp_error( $r ) ) {
			$digi_out['problems'][] = $p . ': ' . $r->get_error_message();
		}
	}
	update_option( 'elementor_experiment-e_atomic_elements', 'active' );
} elseif ( 'seed' === $digi_step ) {
	global $wpdb;
	wp_set_current_user( 1 );
	if ( ! \Elementor\Plugin::$instance->kits_manager->get_active_id() ) {
		\Elementor\Plugin::$instance->kits_manager->create_default();
	}
	\Elementor\Modules\GlobalClasses\Global_Classes_Repository::make()->put( array( 'g-aaa1111' => digi_sp_class( 'g-aaa1111', 'tarjeta', '#111111' ) ), array( 'g-aaa1111' ) );
	$header = \Elementor\Plugin::$instance->documents->create( 'header', array( 'post_title' => 'Cabecera', 'post_status' => 'publish' ) );
	$header->save( array( 'elements' => digi_sp_tree( 'Menú' ), 'settings' => array( 'post_status' => 'publish' ) ) );
	\ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager()->save_conditions( $header->get_main_id(), array( array( 'include', 'general' ) ) );
	$page = \Elementor\Plugin::$instance->documents->create( 'wp-page', array( 'post_title' => 'Página', 'post_status' => 'publish', 'post_type' => 'page' ) );
	$page->save( array( 'elements' => digi_sp_tree( 'Página' ), 'settings' => array( 'post_status' => 'publish' ) ) );
	$post = \Elementor\Plugin::$instance->documents->create( 'wp-post', array( 'post_title' => 'Nota 1', 'post_status' => 'publish', 'post_type' => 'post' ) );
	$post->save( array( 'elements' => digi_sp_tree( 'Nota' ), 'settings' => array( 'post_status' => 'publish' ) ) );
	$first = $post->get_main_id();
	$metas = (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d", $first ) );
	$wpdb->query( 'START TRANSACTION' );
	for ( $i = 1; $i < $digi_docs; $i++ ) {
		$wpdb->insert( $wpdb->posts, array( 'post_title' => "Nota $i", 'post_name' => "nota-$i", 'post_status' => 'publish', 'post_type' => 'post', 'post_author' => 1, 'post_content' => '<p>Texto</p>', 'post_date' => '2026-01-01 00:00:00', 'post_date_gmt' => '2026-01-01 00:00:00', 'post_excerpt' => '', 'to_ping' => '', 'pinged' => '', 'post_content_filtered' => '' ) );
		$id = $wpdb->insert_id;
		foreach ( $metas as $m ) {
			$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $id, 'meta_key' => $m->meta_key, 'meta_value' => $m->meta_value ) );
		}
	}
	$wpdb->query( 'COMMIT' );
	$digi_out['ids'] = array( 'header' => $header->get_main_id(), 'page' => $page->get_main_id(), 'post' => $first );
} elseif ( 'visit' === $digi_step ) {
	$html = digi_sp_visit();
	$tree = get_option( DIGI_ROOT . 'global_related-reverse', array() );
	$list = $tree['children'][ $digi_out['ids']['header'] ]['children']['frontend']['meta'] ?? null;
	$digi_out['visit'] = array( 'header_painted' => false !== strpos( $html, 'Menú' ), 'pages_of_header' => $list ) + digi_sp_state( (int) $digi_out['ids']['post'] );
	if ( ! is_array( $list ) || ! in_array( (int) $digi_out['ids']['post'], $list, true ) ) {
		$digi_out['problems'][] = 'visit: la visita a una entrada no apuntó la cabecera como incrustada: ' . wp_json_encode( $digi_out['visit'] );
	}
	if ( false === strpos( (string) $digi_out['visit']['css'], '111111' ) ) {
		$digi_out['problems'][] = 'visit: la visita no dejó el archivo CSS de las clases globales de la entrada: ' . wp_json_encode( $digi_out['visit'] );
	}
} elseif ( 'promote-stage' === $digi_step ) {
	// Una clase global con estilo propio, y la cabecera publicada que pasa a usarla: como `manage-elements` sobre un
	// documento publicado, el cambio queda en el autoguardado (y, como todo guardado, invalida las entradas).
	wp_set_current_user( 1 );
	$repo  = \Elementor\Modules\GlobalClasses\Global_Classes_Repository::make();
	$items = array( 'g-aaa1111' => digi_sp_class( 'g-aaa1111', 'tarjeta', '#111111' ), 'g-bbb2222' => digi_sp_class( 'g-bbb2222', 'destacado', '#ff0000' ) );
	$repo->put( $items, array( 'g-aaa1111', 'g-bbb2222' ) );
	$header = \Elementor\Plugin::$instance->documents->get( (int) $digi_out['ids']['header'], false );
	$saved  = \Elementor\Modules\Mcp\Abilities\Utils\Document_Mutation_Save::elements_preserving_live_status( \Elementor\Core\Utils\Document\Document_Mutator::instance(), $header, digi_sp_tree( 'Menú destacado', array( 'g-aaa1111', 'g-bbb2222' ) ) );
	do_action( 'shutdown' );
	$digi_out['promote']['stage'] = array( 'staged' => $saved instanceof \Elementor\Core\Base\Document, 'autosave' => (bool) wp_get_post_autosave( (int) $digi_out['ids']['header'], 1 ), 'status' => get_post_status( (int) $digi_out['ids']['header'] ) ) + digi_sp_state( (int) $digi_out['ids']['post'] );
	if ( ! $digi_out['promote']['stage']['staged'] || ! $digi_out['promote']['stage']['autosave'] ) {
		$digi_out['problems'][] = 'promote-stage: el cambio no quedó en el autoguardado: ' . wp_json_encode( is_wp_error( $saved ) ? $saved->get_error_message() : $digi_out['promote']['stage'] );
	}
} elseif ( 'promote-visit' === $digi_step || 'promote-check' === $digi_step ) {
	// Con el tema por defecto la cabecera no sale en el HTML, pero sus clases sí van en los estilos de la entrada.
	digi_sp_visit();
	$digi_out['promote'][ substr( $digi_step, 8 ) ] = digi_sp_state( (int) $digi_out['ids']['post'] );
} elseif ( 'promote-publish' === $digi_step ) {
	wp_set_current_user( 1 );
	do_action( 'rest_api_init' );
	if ( '1' === getenv( 'DIGI_PROMOTE_ANTES' ) ) {
		// Como antes del arreglo: `Css_Sync` no avisa a las páginas que pintan el documento.
		$digi_known = new ReflectionProperty( '\Digitalisimo\Elements\Front\Style_Relations', 'known' );
		$digi_known->setValue( null, false );
	}
	$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( 'elementor/publish-document' ) : null;
	$result  = $ability ? $ability->execute( array( 'post_id' => (int) $digi_out['ids']['header'] ) ) : new WP_Error( 'sin', 'La herramienta no está registrada.' );
	do_action( 'shutdown' );
	$digi_out['promote']['publish'] = array( 'ok' => is_array( $result ) && 'publish' === ( $result['status'] ?? '' ), 'autosave_left' => (bool) wp_get_post_autosave( (int) $digi_out['ids']['header'], 1 ), 'header_uses' => get_post_meta( (int) $digi_out['ids']['header'], '_elementor_data', true ) && false !== strpos( (string) get_post_meta( (int) $digi_out['ids']['header'], '_elementor_data', true ), 'g-bbb2222' ) ) + digi_sp_state( (int) $digi_out['ids']['post'] );
	if ( ! $digi_out['promote']['publish']['ok'] ) {
		$digi_out['problems'][] = 'promote-publish: ' . ( is_wp_error( $result ) ? $result->get_error_message() : wp_json_encode( $result ) );
	}
} else {
	global $wpdb;
	// El estado de un sitio visitado: la relación que dejó la visita, en todas las entradas.
	$ids  = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish'" ) );
	$seen = (int) $digi_out['ids']['post'];
	foreach ( array( 'global', 'global_related' ) as $root ) {
		$tree = $digi_out['trees'][ $root ] ?? get_option( DIGI_ROOT . $root );
		$digi_out['trees'][ $root ] = $tree;
		$node = $tree['children'][ $seen ];
		foreach ( $ids as $id ) {
			$tree['children'][ $id ] = $node;
		}
		update_option( DIGI_ROOT . $root, $tree, false );
	}
	$tree = $digi_out['trees']['reverse'] ?? get_option( DIGI_ROOT . 'global_related-reverse' );
	$digi_out['trees']['reverse'] = $tree;
	$tree['children'][ $digi_out['ids']['header'] ]['children']['frontend']['meta'] = $ids;
	update_option( DIGI_ROOT . 'global_related-reverse', $tree, false );
	// …y sus archivos CSS: los de la entrada visitada (los que el núcleo apuntó como existentes), copiados a cada una.
	$css_dir = \Elementor\Core\Files\Base::get_base_uploads_dir() . 'css/';
	wp_mkdir_p( $css_dir );
	if ( ! isset( $digi_out['css'] ) ) {
		$digi_out['css'] = array();
		foreach ( digi_sp_files( $seen ) as $file ) {
			$digi_out['css'][ str_replace( "global-{$seen}-", '', basename( $file ) ) ] = (string) file_get_contents( $file );
		}
	}
	foreach ( $ids as $id ) {
		foreach ( $digi_out['css'] as $name => $css ) {
			file_put_contents( $css_dir . "global-{$id}-{$name}", $css );
		}
	}
	$files_before = count( digi_sp_files() );

	list( $who, $what ) = explode( '-', $digi_step );
	$class = '\Digitalisimo\Elements\Front\Style_Relations';
	if ( 'antes' === $who && class_exists( $class ) ) {
		foreach ( array( 'elementor/document/after_save', 'elementor/global_classes/update' ) as $hook ) {
			remove_action( $hook, array( ltrim( $class, '\\' ), 'take_over' ), PHP_INT_MIN );
		}
	}
	wp_set_current_user( 1 );
	do_action( 'rest_api_init' );
	$reads = 0;
	foreach ( array( 'global', 'global_related', 'global_related-reverse' ) as $root ) {
		add_filter( 'option_' . DIGI_ROOT . $root, static function ( $v ) use ( &$reads ) { ++$reads; return $v; } );
	}
	$id      = (int) $digi_out['ids'][ 'page' === $what ? 'page' : 'header' ];
	$queries = $wpdb->num_queries;
	$start   = microtime( true );
	if ( 'publish' === $what ) {
		$ok = false !== \Elementor\Plugin::$instance->documents->get( $id, false )->save( array( 'elements' => digi_sp_tree( 'Menú nuevo' ), 'settings' => array( 'post_status' => 'publish' ) ) );
	} else {
		$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( 'elementor/update-page-settings' ) : null;
		$result  = $ability ? $ability->execute( array( 'post_id' => $id, 'settings' => array( 'custom_css' => '/* ' . $digi_step . ' */' ) ) ) : new WP_Error( 'sin', 'La herramienta no está registrada.' );
		$ok      = is_array( $result ) && ! empty( $result['success'] );
		if ( ! $ok ) {
			$digi_out['problems'][] = $digi_step . ': ' . ( is_wp_error( $result ) ? $result->get_error_message() : wp_json_encode( $result ) );
		}
	}
	do_action( 'shutdown' );
	$digi_out['runs'][ $digi_step ] = array( 'ok' => $ok, 'seconds' => round( microtime( true ) - $start, 2 ), 'queries' => $wpdb->num_queries - $queries, 'option_reads' => $reads, 'css_files_before' => $files_before, 'css_files_left' => count( digi_sp_files() ) );
	$left = get_option( DIGI_ROOT . 'global', array() );
	$digi_out['runs'][ $digi_step ]['posts_with_valid_styles'] = count( array_intersect_key( $left['children'] ?? array(), array_flip( $ids ) ) );
}
$digi_out['steps'][] = $digi_step;
file_put_contents( $digi_file, wp_json_encode( $digi_out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
