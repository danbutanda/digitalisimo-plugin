<?php
/**
 * Pasos de class-usage.sh (Playground con run-blueprint, un proceso PHP por paso, sin Chrome): la ruta
 * `GET /elementor/v1/global-classes/usage` con WordPress, el núcleo y la base de datos de verdad.
 *   setup    activa DIGITALÍSIMO Elements y los elementos atómicos
 *   seed     crea las clases globales (repositorio del núcleo) y DIGI_DOCS entradas hechas con el constructor, más una
 *            página anidada, un borrador, una entrada sin constructor y una entrada de widgets clásicos
 *   ask-*    una petición REST a la ruta, como administrador; después, en el mismo proceso, lo que contesta el núcleo
 *            (`Applied_Global_Classes_Usage::get_detailed_usage()`), y se comparan (clases y documentos, por ID)
 *   edit     guarda un documento con `Document::save()`, manda otro a la papelera y escribe el metadato de un tercero
 *   clase    se registra una clase que varias entradas ya nombraban: sale con su uso sin recontar el sitio
 *   tramos   sin resultado y con tiempo 0: 503, y el evento de WP-Cron termina el recuento por tramos
 *   tope     con 20 pares clase-documento: una fila de resumen por clase y los totales del núcleo
 *   tools    el registro de errores de Tools atribuye por la ruta REST y por la acción del guardado del constructor
 * Cada paso deja en result.json lo que observó y sus problemas. Nada de esto se publica.
 */
$digi_step = (string) getenv( 'DIGI_STEP' );
$_SERVER['HTTP_HOST']      = 'playground.test';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = 0 === strpos( $digi_step, 'ask' ) || in_array( $digi_step, array( 'clase', 'tramos', 'tope', 'tools' ), true ) ? '/wp-json/elementor/v1/global-classes/usage' : '/wp-admin/index.php';
register_shutdown_function(
	static function () use ( $digi_step ) {
		$error = error_get_last();
		if ( $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			file_put_contents( '/wordpress/wp-content/probe/fatal.log', $digi_step . ' ' . $error['message'] . ' en ' . $error['file'] . ':' . $error['line'] . "\n", FILE_APPEND );
		}
	}
);
if ( in_array( $digi_step, array( 'tramos', 'tope' ), true ) ) {
	// Antes de cargar WordPress: los topes de la prueba.
	$GLOBALS['digi_limits'] = 'tramos' === $digi_step ? array( 'time' => 0, 'refresh' => 0, 'window' => 40, 'bytes' => 200000 ) : array( 'pairs' => 20 );
}
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

const DIGI_DIR = '/wordpress/wp-content/probe';
$digi_docs     = max( 20, (int) ( getenv( 'DIGI_DOCS' ) ?: 300 ) );
$digi_result   = is_file( DIGI_DIR . '/result.json' ) ? (array) json_decode( (string) file_get_contents( DIGI_DIR . '/result.json' ), true ) : array();
$digi_problems = array();
function digi_cu_check( $ok, $message ) {
	global $digi_problems;
	if ( ! $ok ) {
		$digi_problems[] = $message;
	}
}
function digi_cu_el( $id, $classes, $children = array(), $type = 'e-div-block' ) {
	$settings = null === $classes ? array() : array( 'classes' => array( '$$type' => 'classes', 'value' => $classes ) );
	return array( 'id' => $id, 'elType' => $type, 'settings' => $settings, 'elements' => $children, 'styles' => array() );
}
function digi_cu_text( $id ) {
	return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => 'e-paragraph', 'settings' => array( 'paragraph' => array( '$$type' => 'html', 'value' => str_repeat( 'Texto de la nota. ', 1500 ) ) ), 'elements' => array(), 'styles' => array() );
}
/** Clases por ID (ordenadas) y, de cada una, sus documentos por ID: el orden no cuenta al comparar con el núcleo. */
function digi_cu_norm( $usage ) {
	$usage = json_decode( (string) wp_json_encode( $usage ), true );
	$usage = is_array( $usage ) ? $usage : array();
	ksort( $usage );
	foreach ( $usage as $class => $pages ) {
		usort( $pages, static function ( $a, $b ) { return $a['pageId'] <=> $b['pageId']; } );
		$usage[ $class ] = $pages;
	}
	return $usage;
}
function digi_cu_totals( $usage ) {
	$out = array();
	foreach ( digi_cu_norm( $usage ) as $class => $pages ) {
		$out[ $class ] = array_sum( array_column( $pages, 'total' ) );
	}
	return $out;
}
/** Una fila propia del recuento (resultado, recuento en curso…), leída de la base de datos; `$delete` la borra. */
function digi_cu_row( $name, $delete = false ) {
	global $wpdb;
	return $delete ? $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", $name ) ) : $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
}
function digi_cu_marks() {
	global $wpdb;
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'digitalisimo\\_elements\\_class\\_usage\\_doc\\_%'" );
}
/** Una petición a la ruta: [estado, cabecera, datos, MB que subió la memoria, consultas]. */
function digi_cu_ask() {
	global $wpdb;
	wp_set_current_user( 1 );
	gc_collect_cycles();
	if ( function_exists( 'memory_reset_peak_usage' ) ) {
		memory_reset_peak_usage();
	}
	$base     = memory_get_usage();
	$queries  = $wpdb->num_queries;
	$start    = microtime( true );
	$response = rest_do_request( new WP_REST_Request( 'GET', '/elementor/v1/global-classes/usage' ) );
	$data     = $response->get_data();
	return array(
		'status'  => $response->get_status(),
		'source'  => $response->get_headers()['X-Digitalisimo-Class-Usage'] ?? '',
		'data'    => $response->is_error() ? null : ( $data['data'] ?? null ),
		'meta'    => $response->is_error() ? null : ( $data['meta'] ?? null ),
		'mb'      => round( ( memory_get_peak_usage() - $base ) / 1048576, 1 ),
		'queries' => $wpdb->num_queries - $queries,
		'seconds' => round( microtime( true ) - $start, 2 ),
	);
}
/** Lo que contesta el núcleo en este mismo proceso: [datos, MB que subió la memoria]. */
function digi_cu_core() {
	gc_collect_cycles();
	if ( function_exists( 'memory_reset_peak_usage' ) ) {
		memory_reset_peak_usage();
	}
	$base = memory_get_usage();
	$data = ( new \Elementor\Modules\GlobalClasses\Usage\Applied_Global_Classes_Usage() )->get_detailed_usage();
	return array( $data, round( ( memory_get_peak_usage() - $base ) / 1048576, 1 ) );
}

switch ( $digi_step ) {
	case 'setup':
		$r = activate_plugin( 'digitalisimo-elements/pro-elements.php' );
		digi_cu_check( ! is_wp_error( $r ), 'No se pudo activar Elements: ' . ( is_wp_error( $r ) ? $r->get_error_message() : '' ) );
		update_option( 'elementor_experiment-e_atomic_elements', 'active' );
		break;

	case 'seed':
		wp_set_current_user( 1 );
		digi_cu_check( class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->experiments->is_feature_active( 'e_atomic_elements' ), 'Los elementos atómicos no están activos.' );
		if ( ! \Elementor\Plugin::$instance->kits_manager->get_active_id() ) {
			\Elementor\Plugin::$instance->kits_manager->create_default();
		}
		$items = array();
		foreach ( array( 'g-aaa1111' => 'tarjeta', 'g-bbb2222' => 'titular', 'g-ccc3333' => 'nota', 'g-ddd4444' => 'sin-uso' ) as $id => $label ) {
			$items[ $id ] = array( 'id' => $id, 'type' => 'class', 'label' => $label, 'variants' => array() );
		}
		\Elementor\Modules\GlobalClasses\Global_Classes_Repository::make()->put( $items, array_keys( $items ) );
		$labels = \Elementor\Modules\GlobalClasses\Global_Classes_Repository::make()->all_labels();
		digi_cu_check( 4 === count( $labels ), 'No se crearon las 4 clases globales: ' . wp_json_encode( $labels ) );
		$ids = array();
		for ( $i = 1; $i <= $digi_docs; $i++ ) {
			$id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Nota ' . $i, 'post_content' => '' ) );
			if ( 0 === $i % 10 ) {
				$tree = array( digi_cu_el( 'c' . $i, array( 'g-aaa1111', 'e-' . $i . '-loc' ), array( digi_cu_el( 'h' . $i, array( 'g-bbb2222', 'g-aaa1111' ) ), digi_cu_text( 't' . $i ), digi_cu_el( 'd' . $i, array( 'g-aaa1111' ), array( digi_cu_el( 'q' . $i, array( 'g-zzz9999' ) ) ) ) ) ) );
			} elseif ( 3 === $i % 10 ) {
				$tree = array( array( 'id' => 'c' . $i, 'elType' => 'container', 'settings' => array(), 'elements' => array( array( 'id' => 'w' . $i, 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Clásico ' . $i ), 'elements' => array() ) ) ) );
			} else {
				$tree = array( digi_cu_el( 'c' . $i, array( 'e-' . $i . '-loc' ), array( digi_cu_text( 't' . $i ) ) ) );
			}
			update_post_meta( $id, '_elementor_edit_mode', 'builder' );
			update_post_meta( $id, '_elementor_template_type', 'wp-post' );
			update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $tree ) ) );
			$ids[] = $id;
		}
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inicio «anidada»' ) );
		update_post_meta( $page, '_elementor_edit_mode', 'builder' );
		update_post_meta( $page, '_elementor_data', wp_slash( wp_json_encode( array( digi_cu_el( 'p1', array( 'g-bbb2222' ), array( digi_cu_el( 'p2', array( 'g-bbb2222', 'g-ccc3333' ) ), digi_cu_el( 'p3', null, array( digi_cu_el( 'p4', array( 'g-ccc3333' ) ) ) ) ) ) ) ) ) );
		$draft = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Borrador' ) );
		update_post_meta( $draft, '_elementor_edit_mode', 'builder' );
		update_post_meta( $draft, '_elementor_data', wp_slash( wp_json_encode( array( digi_cu_el( 'b1', array( 'g-aaa1111' ) ) ) ) ) );
		$plain = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Sin constructor' ) );
		update_post_meta( $plain, '_elementor_data', wp_slash( wp_json_encode( array( digi_cu_el( 's1', array( 'g-aaa1111' ) ) ) ) ) );
		$digi_result['ids']  = array( 'first' => $ids[0], 'last' => end( $ids ), 'page' => $page, 'draft' => $draft, 'plain' => $plain, 'tenth' => $ids[9], 'twentieth' => $ids[19], 'fifth' => $ids[4] );
		$digi_result['docs'] = $digi_docs;
		digi_cu_check( 0 === digi_cu_marks(), 'Sin resultado vigente se anotaron ' . digi_cu_marks() . ' documentos al crearlos.' );
		break;

	case 'ask-1':
	case 'ask-2':
	case 'ask-3':
		$ours = digi_cu_ask();
		// Nuestra ruta sólo lee: no deja ningún documento anotado como cambiado.
		\Digitalisimo\Elements\Front\Class_Usage::flush_marks();
		$own_marks = digi_cu_marks();
		if ( 'ask-2' === $digi_step ) {
			// El paso anterior corrió también el núcleo, que al leer puede reescribir documentos (migraciones): la
			// primera petición los pone al día y la segunda sale tal cual del resultado guardado.
			$first = $ours;
			$ours  = digi_cu_ask();
			digi_cu_check( in_array( $first['source'], array( 'guardado', 'actualizado' ), true ), "ask-2: la primera petición fue «{$first['source']}»." );
		}
		list( $core, $core_mb ) = digi_cu_core();
		\Digitalisimo\Elements\Front\Class_Usage::flush_marks();
		$same                      = digi_cu_norm( $ours['data'] ) === digi_cu_norm( $core );
		$digi_result[ $digi_step ] = array( 'status' => $ours['status'], 'source' => $ours['source'], 'mb' => $ours['mb'], 'queries' => $ours['queries'], 'seconds' => $ours['seconds'], 'core_mb' => $core_mb, 'same' => $same, 'classes' => array_keys( digi_cu_norm( $ours['data'] ) ), 'totals' => digi_cu_totals( $ours['data'] ), 'core_totals' => digi_cu_totals( $core ), 'marks' => $own_marks, 'marks_after_core' => digi_cu_marks() );
		digi_cu_check( 'ask-3' === $digi_step || 0 === $own_marks || 'ask-2' === $digi_step, "{$digi_step}: nuestra ruta dejó {$own_marks} documentos anotados sin que nada cambiara." );
		digi_cu_check( 200 === $ours['status'] && array() === $ours['meta'] && is_object( $ours['data'] ), "{$digi_step}: la respuesta no tiene la forma del núcleo: " . wp_json_encode( array( $ours['status'], $ours['meta'], gettype( $ours['data'] ) ) ) );
		digi_cu_check( $same, "{$digi_step}: la respuesta no es la del núcleo: " . substr( (string) wp_json_encode( array( 'nuestra' => digi_cu_totals( $ours['data'] ), 'nucleo' => digi_cu_totals( $core ) ) ), 0, 600 ) );
		if ( 'ask-1' === $digi_step ) {
			digi_cu_check( 'recuento' === $ours['source'] && array( 'g-aaa1111', 'g-bbb2222', 'g-ccc3333' ) === array_keys( digi_cu_norm( $ours['data'] ) ), 'ask-1: no es un recuento nuevo o no salen las tres clases usadas: ' . wp_json_encode( array( $ours['source'], array_keys( digi_cu_norm( $ours['data'] ) ) ) ) );
			$page = null;
			foreach ( digi_cu_norm( $ours['data'] )['g-bbb2222'] ?? array() as $row ) {
				if ( (int) $digi_result['ids']['page'] === $row['pageId'] ) {
					$page = $row;
				}
			}
			digi_cu_check( is_array( $page ) && 'wp-page' === $page['type'] && array( 'p2', 'p1' ) === $page['elements'] && 'Inicio «anidada»' === $page['title'], 'ask-1: la página anidada: ' . wp_json_encode( $page, JSON_UNESCAPED_UNICODE ) );
			digi_cu_check( $ours['mb'] * 3 < $core_mb, "ask-1: nuestra ruta subió {$ours['mb']} MB y el núcleo {$core_mb} MB." );
		}
		if ( 'ask-2' === $digi_step ) {
			digi_cu_check( 'guardado' === $ours['source'] && $ours['queries'] <= 12, "ask-2: la segunda petición no sale del resultado guardado ({$ours['source']}, {$ours['queries']} consultas)." );
		}
		if ( 'ask-3' === $digi_step ) {
			digi_cu_check( 'actualizado' === $ours['source'] && 0 === $own_marks && $ours['queries'] <= 40, "ask-3: tras los cambios no se actualizó sólo lo cambiado ({$ours['source']}, {$ours['queries']} consultas, {$own_marks} marcas)." );
			$titles = array_column( digi_cu_norm( $ours['data'] )['g-ccc3333'] ?? array(), 'title', 'pageId' );
			digi_cu_check( 'Nota 5 editada' === ( $titles[ (int) $digi_result['ids']['fifth'] ] ?? '' ), 'ask-3: el documento guardado con Document::save() no sale con su clase nueva: ' . wp_json_encode( $titles, JSON_UNESCAPED_UNICODE ) );
			$a = array_column( digi_cu_norm( $ours['data'] )['g-aaa1111'] ?? array(), 'pageId' );
			digi_cu_check( ! in_array( (int) $digi_result['ids']['tenth'], $a, true ) && ! in_array( (int) $digi_result['ids']['twentieth'], $a, true ), 'ask-3: el documento en la papelera o el reescrito siguen saliendo.' );
		}
		break;

	case 'edit':
		wp_set_current_user( 1 );
		// 1) Guardado del constructor (como el editor): la entrada 5 pasa a usar g-ccc3333 y cambia de título.
		$fifth = (int) $digi_result['ids']['fifth'];
		wp_update_post( array( 'ID' => $fifth, 'post_title' => 'Nota 5 editada' ) );
		$saved = \Elementor\Plugin::$instance->documents->get( $fifth, false )->save( array( 'elements' => array( digi_cu_el( 'n5', array( 'g-ccc3333' ) ) ) ) );
		digi_cu_check( false !== $saved, 'edit: Document::save() no guardó.' );
		// 2) Papelera. 3) El metadato escrito sin el editor (un importador, el MCP).
		wp_trash_post( (int) $digi_result['ids']['tenth'] );
		update_post_meta( (int) $digi_result['ids']['twentieth'], '_elementor_data', wp_slash( wp_json_encode( array( digi_cu_el( 'x20', array( 'e-20-loc' ) ) ) ) ) );
		do_action( 'shutdown' );
		$digi_result['edit'] = array( 'marks' => digi_cu_marks() );
		digi_cu_check( digi_cu_marks() >= 3, 'edit: se anotaron ' . digi_cu_marks() . ' documentos, no los 3 cambiados.' );
		break;

	case 'clase':
		// Una clase nueva que 30 entradas ya nombraban (g-zzz9999): se busca sola en todo el sitio, sin recontarlo.
		wp_set_current_user( 1 );
		$items = array();
		foreach ( array( 'g-aaa1111' => 'tarjeta', 'g-bbb2222' => 'titular', 'g-ccc3333' => 'nota', 'g-ddd4444' => 'sin-uso', 'g-zzz9999' => 'tardia' ) as $id => $label ) {
			$items[ $id ] = array( 'id' => $id, 'type' => 'class', 'label' => $label, 'variants' => array() );
		}
		\Elementor\Modules\GlobalClasses\Global_Classes_Repository::make()->put( $items, array_keys( $items ) );
		do_action( 'shutdown' );
		$ours                 = digi_cu_ask();
		list( $core )         = digi_cu_core();
		$mine                 = digi_cu_norm( $ours['data'] );
		$digi_result['clase'] = array( 'status' => $ours['status'], 'source' => $ours['source'], 'queries' => $ours['queries'], 'docs' => count( $mine['g-zzz9999'] ?? array() ), 'same' => $mine === digi_cu_norm( $core ), 'scanning' => digi_cu_row( 'digitalisimo_elements_class_usage_scanning' ) );
		digi_cu_check( 200 === $ours['status'] && count( $mine['g-zzz9999'] ?? array() ) >= 25 && $mine === digi_cu_norm( $core ) && null === digi_cu_row( 'digitalisimo_elements_class_usage_scanning' ), 'clase: la clase nueva no sale con los documentos que ya la nombraban, o se recontó el sitio: ' . wp_json_encode( $digi_result['clase'] ) );
		break;

	case 'tramos':
		digi_cu_row( 'digitalisimo_elements_class_usage', true );
		digi_cu_row( 'digitalisimo_elements_class_usage_scan', true );
		digi_cu_row( 'digitalisimo_elements_class_usage_until', true );
		digi_cu_row( 'digitalisimo_elements_class_usage_scanning', true );
		add_filter( 'digitalisimo_elements_class_usage_limits', static function ( $limits ) { return array_merge( $limits, $GLOBALS['digi_limits'] ); } );
		$first = digi_cu_ask();
		digi_cu_check( 503 === $first['status'] && false !== wp_next_scheduled( 'digitalisimo_elements_class_usage_scan' ) && null !== digi_cu_row( 'digitalisimo_elements_class_usage_scan' ), 'tramos: sin tiempo no se respondió 503 con el recuento guardado y el evento programado: ' . wp_json_encode( array( $first['status'], wp_next_scheduled( 'digitalisimo_elements_class_usage_scan' ) ) ) );
		$runs = 0;
		while ( null === digi_cu_row( 'digitalisimo_elements_class_usage' ) && $runs < 500 ) {
			wp_clear_scheduled_hook( 'digitalisimo_elements_class_usage_scan' );
			do_action( 'digitalisimo_elements_class_usage_scan' );
			++$runs;
		}
		remove_all_filters( 'digitalisimo_elements_class_usage_limits' );
		$ours                   = digi_cu_ask();
		list( $core )           = digi_cu_core();
		$digi_result['tramos']  = array( 'first' => $first['status'], 'runs' => $runs, 'status' => $ours['status'], 'source' => $ours['source'], 'same' => digi_cu_norm( $ours['data'] ) === digi_cu_norm( $core ) );
		digi_cu_check( $runs > 3 && 200 === $ours['status'] && digi_cu_norm( $ours['data'] ) === digi_cu_norm( $core ) && false === wp_next_scheduled( 'digitalisimo_elements_class_usage_scan' ), "tramos: el recuento por tramos ({$runs}) no terminó igual que el núcleo." );
		break;

	case 'tope':
		digi_cu_row( 'digitalisimo_elements_class_usage', true );
		add_filter( 'digitalisimo_elements_class_usage_limits', static function ( $limits ) { return array_merge( $limits, $GLOBALS['digi_limits'] ); } );
		$ours          = digi_cu_ask();
		list( $core )  = digi_cu_core();
		$rows          = 0;
		foreach ( digi_cu_norm( $ours['data'] ) as $pages ) {
			$rows += count( $pages );
		}
		$digi_result['tope'] = array( 'rows' => $rows, 'totals' => digi_cu_totals( $ours['data'] ), 'core_totals' => digi_cu_totals( $core ) );
		digi_cu_check( 200 === $ours['status'] && digi_cu_totals( $ours['data'] ) === digi_cu_totals( $core ) && $rows < 40, "tope: con el resultado topado ({$rows} filas) los totales no son los del núcleo: " . wp_json_encode( $digi_result['tope'] ) );
		digi_cu_row( 'digitalisimo_elements_class_usage', true );
		break;

	case 'tools':
		wp_set_current_user( 1 );
		rest_do_request( new WP_REST_Request( 'GET', '/elementor/v1/global-classes' ) ); // Arranca REST, como en una petición del MCP.
		require '/wordpress/wp-content/plugins/digitalisimo-tools/includes/class-plugin-health.php';
		require '/wordpress/wp-content/plugins/digitalisimo-tools/includes/class-php-errors.php';
		$p    = '\Digitalisimo\Tools\Php_Errors';
		$rest = $p::culprit( '', 'wp-includes/class-wpdb.php', true, '/wp-json/elementor/v1/global-classes/usage', '' );
		$ajax = $p::culprit( '', 'wp-includes/class-wp-hook.php', true, '/wp-admin/admin-ajax.php', 'elementor_ajax:save_builder' );
		$core = $p::culprit( '', 'wp-includes/class-wpdb.php', true, '/wp-json/wp/v2/posts', '' );
		$digi_result['tools'] = array( 'rest' => $rest, 'ajax' => $ajax, 'core' => $core );
		digi_cu_check( 'digitalisimo-elements' === ( $rest['folder'] ?? '' ) && 'route' === ( $rest['via'] ?? '' ), 'tools: la ruta de uso no se atribuye a Elements: ' . wp_json_encode( $rest, JSON_UNESCAPED_UNICODE ) );
		digi_cu_check( 'digitalisimo-elements' === ( $ajax['folder'] ?? '' ) && 'route' === ( $ajax['via'] ?? '' ), 'tools: el guardado del constructor no se atribuye a Elements: ' . wp_json_encode( $ajax, JSON_UNESCAPED_UNICODE ) );
		digi_cu_check( 'core' === ( $core['kind'] ?? '' ), 'tools: una ruta del propio WordPress se atribuye a un plugin: ' . wp_json_encode( $core, JSON_UNESCAPED_UNICODE ) );
		break;
}

$digi_result['problems'] = array_merge( (array) ( $digi_result['problems'] ?? array() ), $digi_problems );
$digi_result['steps'][]  = $digi_step;
file_put_contents( DIGI_DIR . '/result.json', wp_json_encode( $digi_result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
