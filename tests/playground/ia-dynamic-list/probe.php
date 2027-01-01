<?php
/**
 * Sonda del ensayo de la sección que se actualiza sola (mu-plugin que instala ia-dynamic-list/setup.php). Sólo responde
 * con el token del ensayo (`/digi-probe/token.txt`): `POST /?digi_dl=1` con un JSON `{token, do, …}` corre un paso como
 * la administradora del sitio y contesta JSON. Además:
 * - el sitio no se actualiza solo (ni núcleo, ni plugins, ni temas);
 * - el modelo del Asistente va SIMULADO (`digitalisimo_ai_assistant_pre_model`) y toda petición a un proveedor de IA se
 *   corta y se anota (`llamadas-reales.log`): el ensayo nunca usa una API de pago;
 * - una visita pública con `?digi_perf=<token>&label=…` deja en `/digi-probe/perf-<label>.json` las consultas de esa
 *   página (con `sin_tope=1`, sin la consulta acotada de IA Tools, para comparar).
 */
defined( 'ABSPATH' ) || exit;

const DIGI_DL_DIR = '/digi-probe';

function digi_dl_token() {
	static $token = null;
	if ( null === $token ) {
		$token = is_readable( DIGI_DL_DIR . '/token.txt' ) ? trim( (string) file_get_contents( DIGI_DL_DIR . '/token.txt' ) ) : '';
	}
	return $token;
}

// El sitio de prueba nunca se actualiza solo (los plugins que prueba son los del ensayo, no los de la última publicación).
add_filter( 'automatic_updater_disabled', '__return_true' );
add_filter( 'auto_update_plugin', '__return_false', PHP_INT_MAX );
add_filter( 'auto_update_theme', '__return_false', PHP_INT_MAX );
add_filter( 'auto_update_core', '__return_false', PHP_INT_MAX );
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		if ( preg_match( '#^https?://(api\.anthropic\.com|api\.openai\.com|generativelanguage\.googleapis\.com|api\.deepseek\.com|api\.x\.ai)#i', (string) $url ) ) {
			file_put_contents( DIGI_DL_DIR . '/llamadas-reales.log', $url . "\n", FILE_APPEND );
			return new WP_Error( 'digi_dl_blocked', 'El ensayo no llama a proveedores de IA.' );
		}
		return $pre;
	},
	1,
	3
);
add_filter(
	'digitalisimo_ai_assistant_pre_model',
	function ( $pre, $request ) {
		$GLOBALS['digi_dl_model'][] = $request;
		return ! empty( $GLOBALS['digi_dl_script'] ) ? array_shift( $GLOBALS['digi_dl_script'] ) : 'Listo.';
	},
	10,
	2
);
add_filter(
	'digitalisimo_ai_assistant_limits',
	function () {
		return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 );
	}
);

/* ------------------------------------------------------------------ Medición de una visita pública */
if ( isset( $_GET['digi_perf'] ) && '' !== digi_dl_token() && hash_equals( digi_dl_token(), (string) $_GET['digi_perf'] ) ) {
	if ( ! defined( 'SAVEQUERIES' ) ) {
		define( 'SAVEQUERIES', true );
	}
	$GLOBALS['digi_dl_perf'] = array( 't0' => microtime( true ), 'listados' => array(), 'label' => preg_replace( '/[^a-z0-9-]/', '', (string) ( $_GET['label'] ?? 'x' ) ) );
	if ( ! empty( $_GET['sin_tope'] ) ) {
		add_action(
			'plugins_loaded',
			function () {
				remove_action( 'elementor/query/digitalisimo_ia_lista', array( 'Digitalisimo_AI_Dynamic_List', 'bound_query' ), 10 );
				remove_action( 'elementor/query/query_results', array( 'Digitalisimo_AI_Dynamic_List', 'bound_results' ), 10 );
			},
			99
		);
	}
	// Cada listado: su SQL, lo que pidió y cuánto tardó la consulta y la carga de metadatos y términos de sus entradas.
	add_filter(
		'posts_request',
		function ( $sql, $query ) {
			$query->digi_dl_t = microtime( true );
			return $sql;
		},
		9999,
		2
	);
	add_filter(
		'posts_results',
		function ( $posts, $query ) {
			$query->digi_dl_q = microtime( true );
			return $posts;
		},
		9999,
		2
	);
	add_action(
		'elementor/query/query_results',
		function ( $query, $widget = null ) {
			$GLOBALS['digi_dl_perf']['listados'][] = array(
				'sql'            => (string) $query->request,
				'posts_per_page' => (int) $query->get( 'posts_per_page' ),
				'no_found_rows'  => (bool) $query->get( 'no_found_rows' ),
				'post_count'     => (int) $query->post_count,
				'found_posts'    => (int) $query->found_posts,
				'query_id'       => is_object( $widget ) ? (string) $widget->get_settings( 'posts_query_id' ) : '',
				'ms_consulta'    => isset( $query->digi_dl_t, $query->digi_dl_q ) ? round( 1000 * ( $query->digi_dl_q - $query->digi_dl_t ), 2 ) : null,
				'ms_total'       => isset( $query->digi_dl_t ) ? round( 1000 * ( microtime( true ) - $query->digi_dl_t ), 2 ) : null,
			);
		},
		9999,
		2
	);
	add_action(
		'shutdown',
		function () {
			global $wpdb;
			$perf    = $GLOBALS['digi_dl_perf'];
			$queries = array();
			foreach ( (array) ( $wpdb->queries ?? array() ) as $q ) {
				$queries[] = array( 'sql' => substr( (string) $q[0], 0, 1200 ), 'ms' => round( 1000 * (float) $q[1], 2 ), 'de' => substr( (string) ( $q[2] ?? '' ), -260 ) );
			}
			file_put_contents(
				DIGI_DL_DIR . '/perf-' . $perf['label'] . '.json',
				wp_json_encode(
					array(
						'ms_pagina' => round( 1000 * ( microtime( true ) - $perf['t0'] ), 1 ),
						'memoria_mb' => round( memory_get_peak_usage( true ) / 1048576, 1 ),
						'consultas' => count( $queries ),
						'listados'  => $perf['listados'],
						'todas'     => $queries,
					)
				)
			);
		},
		9999
	);
}

/* ------------------------------------------------------------------ Pasos del ensayo */
add_filter(
	'map_meta_cap',
	function ( $caps, $cap, $who ) {
		$user = 'unfiltered_html' === $cap ? get_userdata( (int) $who ) : null;
		return $user && 'sin_html' === $user->user_login ? array( 'do_not_allow' ) : $caps;
	},
	99,
	3
);

/** Un paso del ensayo, con la persona que se pide. */
function digi_dl_serve() {
	$body = json_decode( (string) file_get_contents( 'php://input' ), true );
	$body = is_array( $body ) ? $body : array();
	if ( '' === digi_dl_token() || ! hash_equals( digi_dl_token(), (string) ( $body['token'] ?? '' ) ) ) {
		status_header( 403 );
		exit;
	}
	@set_time_limit( 0 );
	ignore_user_abort( true );
	if ( ! empty( $body['blog'] ) && is_multisite() ) {
		switch_to_blog( (int) $body['blog'] );
	}
	$as    = (string) ( $body['as'] ?? 'admin' );
	$admin = get_user_by( 'login', $as );
	wp_set_current_user( $admin ? (int) $admin->ID : 0 );
	try {
		$out = digi_dl_step( (string) ( $body['do'] ?? '' ), $body );
	} catch ( Throwable $e ) {
		$out = array( 'fatal' => $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
		file_put_contents( DIGI_DL_DIR . '/fatal.log', $out['fatal'] . "\n", FILE_APPEND );
	}
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	echo wp_json_encode( $out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	exit;
}

add_action(
	'wp_loaded',
	function () {
		if ( ! empty( $_GET['digi_dl'] ) ) {
			digi_dl_serve();
		}
	},
	20
);

// El mismo paso por la REST, como llegan el chat y el MCP de verdad: el constructor carga ahí los controles enteros; por una
// dirección del frente los carga recortados, y lo que revienta al guardar no se ve.
add_action(
	'rest_api_init',
	function () {
		register_rest_route( 'digi-dl/v1', '/paso', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'digi_dl_serve' ) );
	}
);

/** Un error como dato. */
function digi_dl_error( $error ) {
	return array( 'error' => $error->get_error_code(), 'message' => $error->get_error_message(), 'data' => $error->get_error_data() );
}

function digi_dl_ability( $name, array $input ) {
	$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( $name ) : null;
	if ( ! $ability ) {
		return array( 'error' => 'sin_ability', 'message' => 'No existe la herramienta ' . $name );
	}
	// El permiso primero: ahí sale en llano el motivo de lo que no se puede (el núcleo lo tapa al ejecutar).
	$allowed = $ability->check_permissions( $input );
	if ( true !== $allowed ) {
		return is_wp_error( $allowed ) ? digi_dl_error( $allowed ) : array( 'error' => 'sin_permiso', 'message' => 'Sin permiso.' );
	}
	$result = $ability->execute( $input );
	return is_wp_error( $result ) ? digi_dl_error( $result ) : $result;
}

/** El árbol de un documento, resumido: tipo de cada elemento de primer nivel, su texto y cuántos hijos tiene. */
function digi_dl_summary( array $tree ) {
	$out = array();
	foreach ( $tree as $el ) {
		$kids = 0;
		$walk = function ( array $node ) use ( &$walk, &$kids ) {
			foreach ( (array) ( $node['elements'] ?? array() ) as $child ) {
				$kids++;
				$walk( $child );
			}
		};
		$walk( $el );
		$out[] = array( 'id' => (string) ( $el['id'] ?? '' ), 'tipo' => (string) ( $el['elType'] ?? '' ), 'hijos' => $kids, 'clases' => (string) ( $el['settings']['css_classes'] ?? '' ), 'texto' => class_exists( 'Digitalisimo_AI_Dynamic_List' ) ? Digitalisimo_AI_Dynamic_List::first_text( $el ) : '' );
	}
	return $out;
}

function digi_dl_step( $do, array $body ) {
	global $wpdb;
	switch ( $do ) {
		case 'seed':
			return digi_dl_seed( $body );
		case 'tool':
			return digi_dl_ability( 'digitalisimo-ia/dynamic-list', (array) ( $body['input'] ?? array() ) );
		case 'ability':
			return digi_dl_ability( (string) $body['name'], (array) ( $body['input'] ?? array() ) );
		case 'abilities':
			$names = array();
			foreach ( (array) wp_get_abilities() as $ability ) {
				$names[] = $ability->get_name();
			}
			return array( 'names' => $names, 'mcp' => (array) apply_filters( 'elementor/mcp/server/tools', array() ) );
		case 'state':
			// Lo publicado y lo que tiene pendiente la persona (su autoguardado), y la fecha de modificación de la página.
			$id     = (int) $body['post_id'];
			$live   = json_decode( (string) get_post_meta( $id, '_elementor_data', true ), true );
			$auto   = wp_get_post_autosave( $id, get_current_user_id() );
			$staged = $auto ? json_decode( (string) get_post_meta( $auto->ID, '_elementor_data', true ), true ) : null;
			$post   = get_post( $id );
			return array(
				'status'   => $post->post_status,
				'modified' => $post->post_modified_gmt,
				'hash'     => md5( (string) get_post_meta( $id, '_elementor_data', true ) ),
				'live'     => digi_dl_summary( is_array( $live ) ? $live : array() ),
				'staged'   => is_array( $staged ) ? digi_dl_summary( $staged ) : null,
				'changes'  => count( (array) get_option( 'digitalisimo_ai_dynamic_list_changes', array() ) ),
			);
		case 'raw':
			// Una sección tal como quedó guardada (para ver qué conservó el constructor).
			$id   = (int) $body['post_id'];
			$auto = ! empty( $body['staged'] ) ? wp_get_post_autosave( $id, get_current_user_id() ) : null;
			$tree = json_decode( (string) get_post_meta( $auto ? $auto->ID : $id, '_elementor_data', true ), true );
			foreach ( (array) $tree as $el ) {
				if ( (string) ( $el['id'] ?? '' ) === (string) $body['section'] ) {
					return array( 'section' => $el );
				}
			}
			return array( 'section' => null );
		case 'manual':
			return digi_dl_manual( (string) $body['site'], (array) $body['cats'] );
		case 'nested':
			return digi_dl_nested();
		case 'sin_html':
			// Quien administra el sitio sin permiso de HTML libre (`as` => `sin_html`), y una página publicada o en borrador con su CSS ya hecho.
			if ( ! get_user_by( 'login', 'sin_html' ) ) {
				wp_insert_user( array( 'user_login' => 'sin_html', 'user_pass' => wp_generate_password(), 'role' => 'administrator', 'display_name' => 'Sin HTML' ) );
			}
			$id = (int) digi_dl_manual( (string) $body['site'], (array) $body['cats'] )['id'];
			wp_update_post( array( 'ID' => $id, 'post_status' => (string) $body['estado'] ) );
			\Elementor\Core\Files\CSS\Post::create( $id )->update();
			return array( 'id' => $id, 'estado' => get_post_status( $id ), 'css' => '' !== (string) \Elementor\Core\Files\CSS\Post::create( $id )->get_meta( 'status' ) );
		case 'inject':
			// Lo que una persona agrega a mano en el editor: un botón al final de una sección, en lo pendiente.
			$id       = (int) $body['post_id'];
			$document = \Elementor\Plugin::$instance->documents->get_doc_or_auto_save( $id, get_current_user_id() );
			$tree     = $document->get_elements_data();
			$done     = false;
			foreach ( $tree as $i => $el ) {
				if ( (string) ( $el['id'] ?? '' ) === (string) $body['section'] ) {
					$tree[ $i ]['elements'][] = array( 'id' => 'b' . substr( md5( (string) $body['text'] ), 0, 6 ), 'elType' => 'widget', 'widgetType' => 'button', 'settings' => array( 'text' => (string) $body['text'], 'link' => array( 'url' => home_url( '/' ) ) ), 'elements' => array() );
					$done                     = true;
				}
			}
			if ( $done ) {
				\Elementor\Core\Utils\Document\Document_Mutator::instance()->save_as_draft( $document, $tree, true );
			}
			return array( 'ok' => $done );
		case 'tree':
			// El documento publicado, entero (para ver cómo guarda el constructor lo que hicieron sus herramientas).
			return array( 'tree' => json_decode( (string) get_post_meta( (int) $body['post_id'], '_elementor_data', true ), true ) );
		case 'latest':
			// Lo que debería salir: los títulos más recientes publicados (de una clasificación o de todo el sitio).
			$args = array( 'post_type' => (string) ( $body['type'] ?? 'post' ), 'post_status' => 'publish', 'posts_per_page' => (int) ( $body['count'] ?? 4 ), 'orderby' => 'date', 'order' => 'DESC', 'ignore_sticky_posts' => true, 'no_found_rows' => true );
			if ( ! empty( $body['term'] ) ) {
				$term              = get_term_by( 'name', (string) $body['term'], (string) ( $body['taxonomy'] ?? 'category' ) );
				$args['tax_query'] = array( array( 'taxonomy' => (string) ( $body['taxonomy'] ?? 'category' ), 'field' => 'term_id', 'terms' => array( $term ? (int) $term->term_id : 0 ) ) );
			}
			$query = new WP_Query( $args );
			return array( 'titles' => array_map( 'get_the_title', $query->posts ), 'ids' => wp_list_pluck( $query->posts, 'ID' ) );
		case 'new_post':
			// Una entrada nueva, publicada ahora, como la haría quien escribe en el sitio.
			$id = wp_insert_post(
				array(
					'post_type'    => (string) ( $body['type'] ?? 'post' ),
					'post_status'  => 'publish',
					'post_title'   => (string) $body['title'],
					'post_content' => '<p>Texto de la nota de prueba, con lo que pasó y un par de datos para el resumen del listado.</p>',
					'post_excerpt' => (string) ( $body['excerpt'] ?? 'Resumen de la nota nueva de prueba.' ),
					'post_date'    => gmdate( 'Y-m-d H:i:s', time() + (int) ( $body['offset'] ?? 0 ) + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ),
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				return digi_dl_error( $id );
			}
			if ( ! empty( $body['term'] ) ) {
				$term = get_term_by( 'name', (string) $body['term'], (string) ( $body['taxonomy'] ?? 'category' ) );
				wp_set_object_terms( $id, $term ? array( (int) $term->term_id ) : array(), (string) ( $body['taxonomy'] ?? 'category' ) );
			}
			$images = (array) get_option( 'digi_dl_images', array() );
			if ( $images && empty( $body['sin_foto'] ) ) {
				set_post_thumbnail( $id, (int) $images[ $id % count( $images ) ] );
			}
			return array( 'id' => (int) $id, 'status' => get_post_status( $id ) );
		case 'chat':
			return digi_dl_chat( $body );
		case 'context':
			// Lo que el Asistente le manda al modelo: las instrucciones y si la herramienta está en su catálogo.
			$parts   = Digitalisimo_AI_Assistant::system_parts();
			$catalog = Digitalisimo_AI_Assistant_Tools::offered( Digitalisimo_AI_Assistant_Tools::catalog() );
			return array( 'variable' => (string) $parts['variable'], 'fixed_has' => false !== strpos( (string) $parts['fixed'], 'dynamic-list' ), 'offered' => isset( $catalog['digitalisimo-ia/dynamic-list'] ), 'tools' => count( $catalog ) );
		case 'look':
			return array( 'palette' => Digitalisimo_AI_Dynamic_List::palette( false ), 'cards' => Digitalisimo_AI_Dynamic_List::palette( true ), 'brand' => class_exists( 'Digitalisimo_AI_Site_Look' ) ? Digitalisimo_AI_Site_Look::brand_colors() : null, 'kit' => (int) get_option( 'elementor_active_kit' ) );
		case 'option':
			// Dónde quedó el registro de cambios (en una red: en las opciones de ese sitio, no en las de otro).
			return array( 'blog' => get_current_blog_id(), 'changes' => count( (array) get_option( 'digitalisimo_ai_dynamic_list_changes', array() ) ), 'posts' => (int) wp_count_posts( 'post' )->publish );
	}
	return array( 'error' => 'paso', 'message' => 'Paso desconocido: ' . $do );
}

/**
 * Una vuelta del chat por la REST del Asistente, con el modelo simulado: `message` con el guion de lo que el modelo
 * llama (`calls`), o `confirm` de una tarjeta. Devuelve los eventos y lo que el modelo recibió.
 */
function digi_dl_chat( array $body ) {
	$GLOBALS['digi_dl_model'] = array();
	$server                   = rest_get_server();
	if ( 'confirm' === ( $body['kind'] ?? 'message' ) ) {
		$GLOBALS['digi_dl_script'] = array( 'Listo.' );
		$request                   = new WP_REST_Request( 'POST', '/digitalisimo-ai/v1/assistant/confirm' );
		$request->set_body_params( array( 'conversation' => (int) $body['conversation'], 'action' => (string) $body['action'], 'decision' => (string) ( $body['decision'] ?? 'approve' ) ) );
	} else {
		$calls = array();
		foreach ( (array) ( $body['calls'] ?? array() ) as $i => $call ) {
			$calls[] = array( 'id' => 'toolu_dl' . wp_rand( 1000, 9999 ) . $i, 'name' => (string) $call['name'], 'input' => (array) $call['input'] );
		}
		$GLOBALS['digi_dl_script'] = $calls ? array( array( 'text' => 'Va.', 'calls' => $calls ), 'Listo.' ) : array( 'Listo.' );
		$request                   = new WP_REST_Request( 'POST', '/digitalisimo-ai/v1/assistant/message' );
		$params                    = array( 'message' => (string) $body['message'] );
		if ( ! empty( $body['conversation'] ) ) {
			$params['conversation'] = (int) $body['conversation'];
		}
		$request->set_body_params( $params );
	}
	$request->set_header( 'X-Digitalisimo-Assistant', wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) );
	$response = $server->dispatch( $request );
	$data     = $response->get_data();
	$model    = $GLOBALS['digi_dl_model'];
	$first    = $model[0] ?? array();
	$last     = $model ? end( $model ) : array();
	$results  = array();
	foreach ( (array) ( $last['messages'] ?? array() ) as $m ) {
		if ( 'tool' === ( $m['role'] ?? '' ) ) {
			$results[] = json_decode( (string) $m['content'], true );
		}
	}
	return array(
		'status'     => $response->get_status(),
		'events'     => is_array( $data ) ? ( $data['events'] ?? $data ) : $data,
		'model_calls' => count( $model ),
		'tool_names' => array_values( array_filter( array_map( function ( $t ) { return (string) ( $t['name'] ?? '' ); }, (array) ( $first['tools'] ?? array() ) ) ) ),
		'system_has_rule' => false !== strpos( (string) ( $first['system'] ?? '' ), 'digitalisimo-ia/dynamic-list' ),
		'results'    => $results,
	);
}

/* ------------------------------------------------------------------ El contenido de los dos sitios de prueba */

/** Una imagen de prueba (JPEG de 1200×800 con un color y bandas), como adjunto de la biblioteca. */
function digi_dl_image( $n, array $rgb ) {
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$upload = wp_upload_dir();
	$file   = trailingslashit( $upload['path'] ) . 'foto-de-prueba-' . $n . '.jpg';
	$im     = imagecreatetruecolor( 1200, 800 );
	imagefill( $im, 0, 0, imagecolorallocate( $im, $rgb[0], $rgb[1], $rgb[2] ) );
	for ( $i = 0; $i < 6; $i++ ) {
		$shade = imagecolorallocatealpha( $im, 255, 255, 255, 96 + 4 * $i );
		imagefilledpolygon( $im, array( 200 * $i + 40 * $n, 0, 200 * $i + 140 + 40 * $n, 0, 200 * $i - 260 + 40 * $n, 800, 200 * $i - 400 + 40 * $n, 800 ), $shade );
	}
	imagefilledellipse( $im, 900 - 37 * ( $n % 9 ), 280 + 23 * ( $n % 7 ), 360, 360, imagecolorallocatealpha( $im, 0, 0, 0, 100 ) );
	// El número, en grande (la letra de GD es mínima: se pinta chica y se amplía).
	$small = imagecreatetruecolor( 60, 20 );
	imagefill( $small, 0, 0, imagecolorallocate( $small, 0, 0, 0 ) );
	imagestring( $small, 5, 4, 2, 'Foto ' . $n, imagecolorallocate( $small, 255, 255, 255 ) );
	imagecolortransparent( $small, imagecolorallocate( $small, 0, 0, 0 ) );
	imagecopyresized( $im, $small, 60, 620, 0, 0, 420, 140, 60, 20 );
	imagejpeg( $im, $file, 82 );
	$id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'Foto de prueba ' . $n, 'post_status' => 'inherit' ), $file );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	update_post_meta( $id, '_wp_attachment_image_alt', 'Foto de prueba ' . $n );
	return (int) $id;
}

function digi_dl_terms( $taxonomy, array $names ) {
	$out = array();
	foreach ( $names as $name ) {
		$term         = wp_insert_term( $name, $taxonomy );
		$out[ $name ] = is_wp_error( $term ) ? (int) get_term_by( 'name', $name, $taxonomy )->term_id : (int) $term['term_id'];
	}
	return $out;
}

/** Una página clásica del constructor (contenedores y widgets de siempre), publicada. */
function digi_dl_classic_page( $title, array $tree ) {
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title ) );
	update_post_meta( $id, '_elementor_edit_mode', 'builder' );
	update_post_meta( $id, '_elementor_template_type', 'wp-page' );
	$document = \Elementor\Plugin::$instance->documents->get( $id, false );
	$document->save( array( 'elements' => $tree, 'settings' => array( 'post_status' => 'publish' ) ) );
	return (int) $id;
}

/**
 * Una página publicada con secciones de tarjetas escritas a mano (foto, título y enlace de notas que ya no son las
 * últimas), cada una con el nombre de su categoría; una de servicios que no son notas (enlazan fuera del sitio); y una
 * («Boletín») con un aviso entre sus tarjetas, que convert no debe tocar. En el sitio grande, atómica
 * (build-composition); en el chico, clásica, con un ancla en la rejilla de la primera sección.
 */
function digi_dl_manual( $site, array $cats ) {
	$images   = (array) get_option( 'digi_dl_images', array() );
	$sections = array();
	foreach ( $cats as $n => $cat ) {
		$term  = get_term_by( 'name', $cat, 'category' );
		$old   = get_posts( array( 'posts_per_page' => 4, 'offset' => 1, 'category' => (int) $term->term_id ) );
		$cards = array();
		foreach ( $old as $k => $post ) {
			$cards[] = array( 'A mano: ' . $post->post_title, get_permalink( $post ), (int) $images[ ( $k + 4 * $n ) % count( $images ) ] );
		}
		$sections[] = array( $cat, $cards );
	}
	$sections[] = array( 'Servicios', array( array( 'Entregas a domicilio', 'https://otro.invalid/a', (int) $images[0] ), array( 'Pedidos para eventos', 'https://otro.invalid/b', (int) $images[1] ) ) );
	$fixed      = array();
	// Dos entradas cualesquiera del sitio (también el blog chico las tiene): lo que impide convertirla es el aviso.
	foreach ( get_posts( array( 'posts_per_page' => 2, 'offset' => 2 ) ) as $k => $post ) {
		$fixed[] = array( 'Fija: ' . $post->post_title, get_permalink( $post ), (int) $images[ $k + 2 ] );
	}
	$sections[] = array( 'Boletín', $fixed, true );
	if ( 'grande' !== $site ) {
		$tree = array();
		foreach ( $sections as $n => $section ) {
			$cards = array();
			foreach ( $section[1] as $k => $card ) {
				$id      = 'd' . $n . $k;
				$cards[] = array( 'id' => $id . '0001', 'elType' => 'container', 'isInner' => true, 'settings' => array( 'content_width' => 'full', 'width' => array( 'unit' => '%', 'size' => 25 ) ), 'elements' => array(
					array( 'id' => $id . '0002', 'elType' => 'widget', 'widgetType' => 'image', 'settings' => array( 'image' => array( 'id' => $card[2], 'url' => wp_get_attachment_url( $card[2] ) ), 'link_to' => 'custom', 'link' => array( 'url' => $card[1] ) ), 'elements' => array() ),
					array( 'id' => $id . '0003', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => $card[0], 'header_size' => 'h3', 'link' => array( 'url' => $card[1] ) ), 'elements' => array() ),
				) );
			}
			if ( ! empty( $section[2] ) ) {
				// Un aviso (un widget de código) en la misma fila que las tarjetas: no es una tarjeta, y no debe perderse.
				$cards[] = array( 'id' => 'd' . $n . 'h0001', 'elType' => 'widget', 'widgetType' => 'html', 'settings' => array( 'html' => '<p class="digi-dl-aviso">Suscríbete a los avisos</p>' ), 'elements' => array() );
			}
			$tree[] = array( 'id' => 'd' . $n . 'a0001', 'elType' => 'container', 'settings' => array( 'content_width' => 'boxed' ), 'elements' => array(
				array( 'id' => 'd' . $n . 'a0002', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => $section[0] ), 'elements' => array() ),
				array( 'id' => 'd' . $n . 'a0003', 'elType' => 'container', 'isInner' => true, 'settings' => array( 'content_width' => 'full', 'flex_direction' => 'row', 'flex_wrap' => 'nowrap' ) + ( 0 === $n ? array( '_element_id' => 'seccion-uno' ) : array() ), 'elements' => $cards ),
			) );
		}
		return array( 'id' => digi_dl_classic_page( 'Portada a mano', $tree ) );
	}
	$page   = digi_dl_ability( 'elementor/create-page', array( 'title' => 'Portada a mano' ) );
	$xml    = '';
	$config = array();
	$style  = array();
	foreach ( $sections as $n => $section ) {
		$xml .= "<e-flexbox configuration-id=\"s$n\"><e-heading configuration-id=\"h$n\"></e-heading><e-flexbox configuration-id=\"g$n\">";
		$config[ "h$n" ] = array( 'title' => $section[0] );
		$style[ "s$n" ]  = 'display:flex; flex-direction:column; gap:16px; padding:24px 16px;';
		$style[ "h$n" ]  = 'color:#0B3D91; font-family:Georgia; font-size:30px; margin:0;';
		$style[ "g$n" ]  = 'display:flex; flex-direction:row; gap:16px;';
		foreach ( $section[1] as $k => $card ) {
			$id = $n . 'x' . $k;
			$xml .= "<e-flexbox configuration-id=\"c$id\"><e-image configuration-id=\"i$id\"></e-image><e-heading configuration-id=\"t$id\"></e-heading></e-flexbox>";
			$config[ "i$id" ] = array( 'image' => array( 'src' => array( 'id' => $card[2] ) ) );
			$config[ "t$id" ] = array( 'title' => $card[0], 'link' => array( 'destination' => $card[1] ) );
			$style[ "c$id" ]  = 'display:flex; flex-direction:column; width:25%; gap:8px;';
			$style[ "t$id" ]  = 'color:#0B3D91; font-family:Georgia; font-size:17px; margin:0;';
			$style[ "i$id" ]  = 'width:100%; height:auto;';
		}
		if ( ! empty( $section[2] ) ) {
			// Un aviso en la misma fila que las tarjetas: no es una tarjeta, y no debe perderse.
			$xml            .= "<e-paragraph configuration-id=\"p$n\"></e-paragraph>";
			$config[ "p$n" ] = array( 'paragraph' => 'Suscríbete a los avisos' );
			$style[ "p$n" ]  = 'color:#2B2B2B; font-family:Verdana; font-size:16px; margin:0; width:25%;';
		}
		$xml .= '</e-flexbox></e-flexbox>';
	}
	// La forma de la imagen que admite build-composition cambia entre versiones del núcleo: se prueban las tres.
	$built = array();
	foreach ( array( 'id', 'both', 'url' ) as $shape ) {
		foreach ( $config as $key => $value ) {
			if ( isset( $value['image']['src'] ) ) {
				$id                             = (int) ( $value['image']['src']['id'] ?? $value['image']['_id'] );
				$src                            = 'id' === $shape ? array( 'id' => $id ) : ( 'both' === $shape ? array( 'id' => $id, 'url' => wp_get_attachment_url( $id ) ) : array( 'url' => wp_get_attachment_url( $id ) ) );
				$config[ $key ]['image']        = array( 'src' => $src, '_id' => $id );
			}
		}
		$send = $config;
		foreach ( $send as $key => $value ) {
			unset( $send[ $key ]['image']['_id'] );
		}
		$built = digi_dl_ability( 'elementor/build-composition', array( 'post_id' => (int) $page['id'], 'xml_structure' => $xml, 'element_config' => $send, 'style' => $style ) );
		if ( ! empty( $built['success'] ) ) {
			break;
		}
	}
	if ( empty( $built['success'] ) ) {
		throw new RuntimeException( 'build-composition: ' . wp_json_encode( $built ) );
	}
	digi_dl_ability( 'elementor/publish-document', array( 'post_id' => (int) $page['id'] ) );
	return array( 'id' => (int) $page['id'], 'avisos' => $built['warnings'] ?? array() );
}

/**
 * Una página clásica publicada con los widgets REALES que llevan hijos (pestañas, acordeón y carrusel anidados), cada
 * uno con tarjetas de notas escritas a mano dentro, y una sección normal de tarjetas al final. `convert` no cruza la
 * frontera de un widget: sólo la última sección se puede cambiar; las otras tres quedan como están y se nombran.
 */
function digi_dl_nested() {
	$images = (array) get_option( 'digi_dl_images', array() );
	$n      = 0;
	$card   = function ( $post ) use ( $images, &$n ) {
		$id  = 'n' . str_pad( (string) ++$n, 3, '0', STR_PAD_LEFT );
		$img = (int) $images[ $n % count( $images ) ];
		$url = get_permalink( $post );
		return array( 'id' => $id . '001', 'elType' => 'container', 'isInner' => true, 'settings' => array( 'content_width' => 'full', 'width' => array( 'unit' => '%', 'size' => 33 ) ), 'elements' => array(
			array( 'id' => $id . '002', 'elType' => 'widget', 'widgetType' => 'image', 'settings' => array( 'image' => array( 'id' => $img, 'url' => wp_get_attachment_url( $img ) ), 'link_to' => 'custom', 'link' => array( 'url' => $url ) ), 'elements' => array() ),
			array( 'id' => $id . '003', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'A mano: ' . $post->post_title, 'header_size' => 'h3', 'link' => array( 'url' => $url ) ), 'elements' => array() ),
		) );
	};
	$of     = function ( $cat, $count, $offset = 0 ) {
		return get_posts( array( 'posts_per_page' => $count, 'offset' => $offset, 'category' => (int) get_term_by( 'name', $cat, 'category' )->term_id ) );
	};
	$row    = function ( $id, array $posts ) use ( $card ) {
		return array( 'id' => $id, 'elType' => 'container', 'isInner' => true, 'settings' => array( 'content_width' => 'full', 'flex_direction' => 'row', 'flex_wrap' => 'nowrap' ), 'elements' => array_map( $card, $posts ) );
	};
	$panel  = function ( $id, array $children ) {
		return array( 'id' => $id, 'elType' => 'container', 'isInner' => true, 'settings' => array( 'content_width' => 'full' ), 'elements' => $children );
	};
	$head   = function ( $id, $title ) {
		return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => $title ), 'elements' => array() );
	};
	$box    = function ( $id, array $children ) {
		return array( 'id' => $id, 'elType' => 'container', 'settings' => array( 'content_width' => 'boxed' ), 'elements' => $children );
	};
	$slides = array_map( $card, $of( 'Consejos', 3, 1 ) );
	$tree   = array(
		$box( 'w1a0001', array(
			$head( 'w1a0002', 'Lo nuevo' ),
			array( 'id' => 'w1a0003', 'elType' => 'widget', 'widgetType' => 'nested-tabs', 'settings' => array( 'tabs' => array( array( '_id' => 'tab0001', 'tab_title' => 'Novedades' ), array( '_id' => 'tab0002', 'tab_title' => 'Recetas' ) ) ), 'elements' => array(
				$panel( 'w1b0001', array( $row( 'w1b0002', $of( 'Novedades', 3 ) ) ) ),
				$panel( 'w1c0001', array( $row( 'w1c0002', $of( 'Recetas', 3 ) ) ) ),
			) ),
		) ),
		$box( 'w2a0001', array(
			$head( 'w2a0002', 'Para leer con calma' ),
			array( 'id' => 'w2a0003', 'elType' => 'widget', 'widgetType' => 'nested-accordion', 'settings' => array( 'items' => array( array( '_id' => 'acc0001', 'item_title' => 'Recetas de la semana' ), array( '_id' => 'acc0002', 'item_title' => 'Novedades de la semana' ) ) ), 'elements' => array(
				$panel( 'w2b0001', array( $row( 'w2b0002', $of( 'Recetas', 2, 1 ) ) ) ),
				$panel( 'w2c0001', array( $row( 'w2c0002', $of( 'Novedades', 2, 1 ) ) ) ),
			) ),
		) ),
		$box( 'w3a0001', array(
			$head( 'w3a0002', 'Para no perderse' ),
			array( 'id' => 'w3a0003', 'elType' => 'widget', 'widgetType' => 'nested-carousel', 'settings' => array( 'carousel_items' => array( array( '_id' => 'sld0001', 'slide_title' => 'Uno' ), array( '_id' => 'sld0002', 'slide_title' => 'Dos' ), array( '_id' => 'sld0003', 'slide_title' => 'Tres' ) ), 'slides_to_show' => '1' ), 'elements' => $slides ),
		) ),
		$box( 'w4a0001', array( $head( 'w4a0002', 'Consejos' ), $row( 'w4a0003', $of( 'Consejos', 3, 1 ) ) ) ),
	);
	$types = array();
	foreach ( array( 'nested-tabs', 'nested-accordion', 'nested-carousel' ) as $type ) {
		$types[ $type ] = null !== \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $type );
	}
	return array( 'id' => digi_dl_classic_page( 'Portada con pestañas', $tree ), 'widgets' => $types, 'cards' => $n );
}

/** Una página con contenedores atómicos (V4), hecha con las herramientas reales del constructor, como la hace el Asistente. */
function digi_dl_atomic_page( $title, array $sections, array $colors ) {
	$page = digi_dl_ability( 'elementor/create-page', array( 'title' => $title ) );
	if ( empty( $page['id'] ) ) {
		throw new RuntimeException( 'create-page: ' . wp_json_encode( $page ) );
	}
	$xml    = '';
	$config = array();
	$style  = array();
	foreach ( $sections as $i => $section ) {
		$xml .= '<e-flexbox configuration-id="s' . $i . '"><e-heading configuration-id="h' . $i . '"></e-heading><e-paragraph configuration-id="p' . $i . '"></e-paragraph></e-flexbox>';
		$config[ 'h' . $i ] = array( 'title' => $section[0] );
		$config[ 'p' . $i ] = array( 'paragraph' => $section[1] );
		$style[ 's' . $i ]  = 'display:flex; flex-direction:column; gap:12px; padding:36px 24px; max-width:1140px; margin:0 auto;' . ( 0 === $i ? ' background-color:' . $colors[0] . ';' : '' );
		$style[ 'h' . $i ]  = 'color:' . ( 0 === $i ? '#FFFFFF' : $colors[0] ) . '; font-family:Georgia; font-size:' . ( 0 === $i ? 44 : 30 ) . 'px; margin:0;';
		$style[ 'p' . $i ]  = 'color:' . ( 0 === $i ? '#FFFFFF' : '#2B2B2B' ) . '; font-family:Verdana; font-size:17px; margin:0;';
	}
	$built = digi_dl_ability( 'elementor/build-composition', array( 'post_id' => (int) $page['id'], 'xml_structure' => $xml, 'element_config' => $config, 'style' => $style ) );
	if ( empty( $built['success'] ) ) {
		throw new RuntimeException( 'build-composition: ' . wp_json_encode( $built ) );
	}
	$published = digi_dl_ability( 'elementor/publish-document', array( 'post_id' => (int) $page['id'] ) );
	if ( isset( $published['error'] ) ) {
		throw new RuntimeException( 'publish-document: ' . wp_json_encode( $published ) );
	}
	return (int) $page['id'];
}

function digi_dl_seed( array $body ) {
	global $wpdb;
	$site = (string) ( $body['site'] ?? 'chico' );
	$big  = 'grande' === $site;
	if ( get_option( 'digi_dl_seeded' ) ) {
		return (array) get_option( 'digi_dl_seeded' );
	}
	update_option( 'blogname', $big ? 'Recetario de Prueba' : 'Panadería de Prueba' );
	update_option( 'blogdescription', $big ? 'Recetas de un sitio de ensayo' : 'El blog de un negocio de ensayo' );
	wp_delete_post( 1, true );
	$palette = array( array( 196, 85, 26 ), array( 122, 75, 30 ), array( 61, 122, 82 ), array( 30, 90, 150 ), array( 150, 40, 60 ), array( 90, 60, 140 ), array( 20, 120, 130 ), array( 180, 140, 30 ), array( 70, 70, 80 ), array( 200, 60, 110 ), array( 40, 140, 60 ), array( 110, 110, 30 ), array( 30, 60, 110 ), array( 160, 90, 50 ) );
	$images  = array();
	for ( $i = 1; $i <= ( $big ? 12 : 14 ); $i++ ) {
		$images[] = digi_dl_image( $i, $palette[ ( $i - 1 ) % count( $palette ) ] );
	}
	update_option( 'digi_dl_images', $images, false );
	if ( $big ) {
		$cats  = digi_dl_terms( 'category', array( 'Panes', 'Bollería', 'Galletas', 'Bebidas', 'Pasteles', 'Salados', 'Temporada', 'Técnicas', 'Catering' ) );
		$tags  = digi_dl_terms( 'post_tag', array( 'Destacado', 'Paso a paso', 'Temporada' ) );
		$total = max( 200, (int) ( $body['posts'] ?? 20000 ) );
		$names = array( 'Panes', 'Bollería', 'Galletas', 'Bebidas', 'Pasteles', 'Salados', 'Temporada', 'Técnicas' );
		$now   = time();
		$cols  = "(post_author, post_date, post_date_gmt, post_content, post_title, post_excerpt, post_status, comment_status, ping_status, post_password, post_name, to_ping, pinged, post_modified, post_modified_gmt, post_content_filtered, post_parent, guid, menu_order, post_type, post_mime_type, comment_count)";
		$rows  = array();
		// La 1 es la más nueva: una cada 37 minutos hacia atrás (unos 17 meses en 20 000).
		for ( $i = 1; $i <= $total; $i++ ) {
			$cat    = $names[ $i % count( $names ) ];
			$date   = gmdate( 'Y-m-d H:i:s', $now - 37 * 60 * $i );
			$title  = esc_sql( $cat . ': nota ' . $i . ' de prueba' );
			$rows[] = "(1, '$date', '$date', '<p>Texto de la nota $i de prueba.</p>', '$title', 'Resumen de la nota $i: lo que pasó, dicho en una línea para el listado.', 'publish', 'closed', 'closed', '', 'nota-de-prueba-$i', '', '', '$date', '$date', '', 0, '', 0, 'post', '', 0)";
			if ( 400 === count( $rows ) || $i === $total ) {
				$wpdb->query( "INSERT INTO {$wpdb->posts} $cols VALUES " . implode( ',', $rows ) );
				$rows = array();
			}
		}
		$ids = array();
		foreach ( $wpdb->get_results( "SELECT ID, post_name FROM {$wpdb->posts} WHERE post_type = 'post' AND post_name LIKE 'nota-de-prueba-%'" ) as $row ) {
			$ids[ (int) substr( $row->post_name, 15 ) ] = (int) $row->ID;
		}
		$tt = array();
		foreach ( array( 'category' => $cats, 'post_tag' => $tags ) as $tax => $list ) {
			foreach ( $list as $name => $term_id ) {
				$tt[ $tax ][ $name ] = (int) get_term( $term_id, $tax )->term_taxonomy_id;
			}
		}
		$rel  = array();
		$meta = array();
		for ( $i = 1; $i <= $total; $i++ ) {
			$id    = $ids[ $i ];
			$rel[] = '(' . $id . ', ' . $tt['category'][ $names[ $i % count( $names ) ] ] . ', 0)';
			if ( 0 === $i % 5 ) {
				$rel[] = '(' . $id . ', ' . $tt['post_tag']['Destacado'] . ', 0)';
			}
			if ( 0 === $i % 97 ) {
				$rel[] = '(' . $id . ', ' . $tt['post_tag']['Temporada'] . ', 0)';
			}
			// Una de cada 53 no tiene imagen destacada.
			if ( 0 !== $i % 53 ) {
				$meta[] = '(' . $id . ", '_thumbnail_id', '" . $images[ $i % count( $images ) ] . "')";
			}
			if ( count( $rel ) >= 400 || $i === $total ) {
				$wpdb->query( "INSERT INTO {$wpdb->term_relationships} (object_id, term_taxonomy_id, term_order) VALUES " . implode( ',', $rel ) );
				$rel = array();
			}
			if ( count( $meta ) >= 400 || ( $i === $total && $meta ) ) {
				$wpdb->query( "INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES " . implode( ',', $meta ) );
				$meta = array();
			}
		}
		foreach ( $tt as $tax => $list ) {
			foreach ( $list as $tt_id ) {
				$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", $tt_id ) );
				$wpdb->update( $wpdb->term_taxonomy, array( 'count' => $count ), array( 'term_taxonomy_id' => $tt_id ) );
			}
			clean_taxonomy_cache( $tax );
		}
		wp_cache_flush_group( 'counts' );
		// El kit queda de fábrica: los colores del sitio están en sus páginas (azul y rojo), hechas con contenedores atómicos.
		$home = digi_dl_atomic_page(
			'Portada',
			array(
				array( 'Recetario de Prueba', 'Las recetas de un sitio de ensayo, todos los días.' ),
				array( 'Lo de esta semana', 'Un resumen de lo nuevo de la semana, escrito a mano.' ),
				array( 'Suscríbete al boletín', 'Recibe las recetas cada semana en tu correo.' ),
			),
			array( '#0B3D91', '#E63946' )
		);
		$variants = digi_dl_atomic_page( 'Variantes', array( array( 'Diseños de las secciones', 'Cada sección de esta página se actualiza sola.' ) ), array( '#0B3D91', '#E63946' ) );
	} else {
		$cats  = digi_dl_terms( 'category', array( 'Recetas', 'Consejos', 'Novedades', 'Eventos' ) );
		$tags  = digi_dl_terms( 'post_tag', array( 'Pan dulce', 'Temporada' ) );
		$names = array( 'Recetas', 'Consejos', 'Novedades' );
		$what  = array( 'Recetas' => 'Receta', 'Consejos' => 'Consejo', 'Novedades' => 'Novedad' );
		for ( $i = 14; $i >= 1; $i-- ) {
			$cat = $names[ $i % 3 ];
			$id  = wp_insert_post(
				array(
					'post_type'     => 'post',
					'post_status'   => 'publish',
					'post_title'    => $what[ $cat ] . ' ' . $i . ' de la panadería de prueba',
					'post_content'  => '<p>Texto de la entrada ' . $i . ' del blog de prueba, con sus pasos y sus consejos.</p>',
					'post_excerpt'  => 'Resumen de la entrada ' . $i . ': qué es y por qué vale la pena leerla hoy.',
					'post_date'     => gmdate( 'Y-m-d H:i:s', time() - $i * DAY_IN_SECONDS ),
					'post_category' => array( $cats[ $cat ] ),
				)
			);
			if ( 0 === $i % 2 ) {
				wp_set_object_terms( $id, array( $tags['Pan dulce'] ), 'post_tag' );
			}
			// La 4 y la 9 no tienen imagen destacada.
			if ( ! in_array( $i, array( 4, 9 ), true ) ) {
				set_post_thumbnail( $id, $images[ $i - 1 ] );
			}
		}
		// El kit con los colores y las letras del negocio (café y naranja; Georgia y Verdana).
		$kit      = (int) \Elementor\Plugin::$instance->kits_manager->get_active_id();
		$settings = get_post_meta( $kit, '_elementor_page_settings', true );
		$settings = is_array( $settings ) ? $settings : array();
		$settings['system_colors']     = array(
			array( '_id' => 'primary', 'title' => 'Primario', 'color' => '#7A4B1E' ),
			array( '_id' => 'secondary', 'title' => 'Secundario', 'color' => '#2F2A25' ),
			array( '_id' => 'text', 'title' => 'Texto', 'color' => '#3D3A36' ),
			array( '_id' => 'accent', 'title' => 'Énfasis', 'color' => '#C4551A' ),
		);
		$settings['system_typography'] = array(
			array( '_id' => 'primary', 'title' => 'Primario', 'typography_typography' => 'custom', 'typography_font_family' => 'Georgia', 'typography_font_weight' => '700' ),
			array( '_id' => 'secondary', 'title' => 'Secundario', 'typography_typography' => 'custom', 'typography_font_family' => 'Verdana', 'typography_font_weight' => '400' ),
			array( '_id' => 'text', 'title' => 'Texto', 'typography_typography' => 'custom', 'typography_font_family' => 'Verdana', 'typography_font_weight' => '400' ),
			array( '_id' => 'accent', 'title' => 'Énfasis', 'typography_typography' => 'custom', 'typography_font_family' => 'Verdana', 'typography_font_weight' => '600' ),
		);
		update_post_meta( $kit, '_elementor_page_settings', $settings );
		\Elementor\Plugin::$instance->files_manager->clear_cache();
		$heading = function ( $id, $title, $size = 'h2' ) {
			return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => $title, 'header_size' => $size ), 'elements' => array() );
		};
		$text    = function ( $id, $html ) {
			return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => array( 'editor' => $html ), 'elements' => array() );
		};
		$box     = function ( $id, array $children ) {
			return array( 'id' => $id, 'elType' => 'container', 'settings' => array( 'content_width' => 'boxed' ), 'elements' => $children );
		};
		$home     = digi_dl_classic_page(
			'Inicio',
			array(
				$box( 'c100001', array( $heading( 'c100002', 'Panadería de Prueba', 'h1' ), $text( 'c100003', '<p>Pan recién hecho todos los días, y un blog con recetas y consejos.</p>' ) ) ),
				$box( 'c200001', array( $heading( 'c200002', 'Visítanos' ), $text( 'c200003', '<p>Abrimos de lunes a sábado, de 7 a 20 horas.</p>' ) ) ),
			)
		);
		$variants = digi_dl_classic_page( 'Variantes', array( $box( 'c300001', array( $heading( 'c300002', 'Diseños de las secciones', 'h1' ), $text( 'c300003', '<p>Cada sección de esta página se actualiza sola.</p>' ) ) ) ) );
	}
	$plain = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Aviso de privacidad', 'post_content' => '<p>Una página hecha con el editor de WordPress, sin el constructor.</p>' ) );
	// Una autora (no edita páginas) y una página privada de la administradora: lo que no puede editar no se le nombra.
	if ( ! get_user_by( 'login', 'autora' ) ) {
		wp_insert_user( array( 'user_login' => 'autora', 'user_pass' => wp_generate_password( 24 ), 'user_email' => 'autora@ensayo.invalid', 'role' => 'author' ) );
	}
	$private = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'private', 'post_title' => 'Plan confidencial de precios' ) );
	update_post_meta( $private, '_elementor_edit_mode', 'builder' );
	update_post_meta( $private, '_elementor_data', '[]' );
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $home );
	$out = array(
		'site'       => $site,
		'home'       => (int) $home,
		'variants'   => (int) $variants,
		'plain'      => (int) $plain,
		'private'    => (int) $private,
		'posts'      => (int) wp_count_posts( 'post' )->publish,
		'images'     => count( $images ),
		'kit'        => (int) get_option( 'elementor_active_kit' ),
		'containers' => (bool) \Elementor\Plugin::$instance->experiments->is_feature_active( 'container' ),
		'atomic'     => (bool) \Elementor\Plugin::$instance->experiments->is_feature_active( 'e_atomic_elements' ),
		'theme'      => get_stylesheet(),
	);
	update_option( 'digi_dl_seeded', $out, false );
	return $out;
}
