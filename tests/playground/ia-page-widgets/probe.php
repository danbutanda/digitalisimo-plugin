<?php
/**
 * Sonda del barrido de «cualquier widget» (mu-plugin que instala setup.php). Rutas REST con el token del arnés
 * (cabecera X-Digi-PW), como la administradora del sitio:
 *   GET  /digi-pw/v1/tools     lo que pesa la definición de cada herramienta que ve el Asistente, con su grupo
 *   GET  /digi-pw/v1/widgets   todos los widgets registrados (nombre, título, categorías, si es atómico, sus tipos de control)
 *   POST /digi-pw/v1/sweep     un lote de widgets por la herramienta real (esquema, crear, configurar, publicar)
 *   GET  /digi-pw/v1/log       lo nuevo del registro de errores de PHP desde una posición
 * Nada sale a internet y no se llama a ningún modelo de IA.
 */
defined( 'ABSPATH' ) || exit;

// Varios widgets por petición no caben en la memoria de una sola página de verdad: aquí se le da más.
@ini_set( 'memory_limit', '1024M' ); // phpcs:ignore

add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$host = (string) wp_parse_url( (string) $url, PHP_URL_HOST );
	if ( 'https://example.com/feed' === (string) $url ) {
		return array( 'headers' => array( 'content-type' => 'application/rss+xml' ), 'body' => '<?xml version="1.0"?><rss version="2.0"><channel><title>Avisos</title><link>https://example.com</link><description>x</description><item><title>Aviso de prueba</title><link>https://example.com/1</link><description>Texto</description></item></channel></rss>', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
	}
	if ( in_array( $host, array( '127.0.0.1', 'localhost', 'playground.test' ), true ) ) {
		return $pre;
	}
	@file_put_contents( '/digi-pw/llamadas-fuera.log', $host . "\n", FILE_APPEND );
	return new WP_Error( 'digi_pw_offline', 'El ensayo no sale a internet.' );
}, 1, 3 );

// Lo que respondería YouTube, SoundCloud… al insertar un enlace suyo, y una barra lateral con algo dentro (el tema de este
// sitio es de bloques y no registra ninguna).
add_filter( 'pre_oembed_result', function ( $pre, $url ) { return '<iframe src="' . esc_url( $url ) . '" title="Ensayo"></iframe>'; }, 10, 2 );
add_action( 'widgets_init', function () { register_sidebar( array( 'id' => 'digi-pw-barra', 'name' => 'Barra de prueba' ) ); } );

add_action( 'rest_api_init', function () {
	$auth = function ( WP_REST_Request $r ) {
		$token = trim( (string) @file_get_contents( '/digi-pw/token.txt' ) );
		if ( '' === $token || ! hash_equals( $token, (string) $r->get_header( 'x-digi-pw' ) ) ) {
			return false;
		}
		wp_set_current_user( 1 );
		return true;
	};
	register_rest_route( 'digi-pw/v1', '/tools', array( 'methods' => 'GET', 'permission_callback' => $auth, 'callback' => 'digi_pw_tools' ) );
	register_rest_route( 'digi-pw/v1', '/widgets', array( 'methods' => 'GET', 'permission_callback' => $auth, 'callback' => 'digi_pw_widgets' ) );
	register_rest_route( 'digi-pw/v1', '/sweep', array( 'methods' => 'POST', 'permission_callback' => $auth, 'callback' => 'digi_pw_sweep' ) );
	register_rest_route( 'digi-pw/v1', '/lugar', array( 'methods' => 'POST', 'permission_callback' => $auth, 'callback' => 'digi_pw_in_place' ) );
	register_rest_route( 'digi-pw/v1', '/call', array( 'methods' => 'POST', 'permission_callback' => $auth, 'callback' => 'digi_pw_one_call' ) );
	register_rest_route( 'digi-pw/v1', '/encabezado', array( 'methods' => 'POST', 'permission_callback' => $auth, 'callback' => 'digi_pw_header' ) );
	register_rest_route( 'digi-pw/v1', '/claves', array( 'methods' => 'GET', 'permission_callback' => $auth, 'callback' => 'digi_pw_secrets' ) );
	register_rest_route( 'digi-pw/v1', '/pinta', array( 'methods' => 'GET', 'permission_callback' => $auth, 'callback' => 'digi_pw_painted' ) );
	register_rest_route( 'digi-pw/v1', '/chat', array( 'methods' => 'POST', 'permission_callback' => $auth, 'callback' => 'digi_pw_chat' ) );
	register_rest_route( 'digi-pw/v1', '/log', array( 'methods' => 'GET', 'permission_callback' => $auth, 'callback' => 'digi_pw_log' ) );
} );

/** Una llamada suelta a una herramienta del sitio, como un cliente MCP (`ability`, `input`); `tree` devuelve además el árbol. */
function digi_pw_one_call( WP_REST_Request $r ) {
	$name    = (string) ( $r->get_param( 'ability' ) ?: 'digitalisimo-ia/page-widgets' );
	$ability = wp_get_ability( $name );
	$input   = (array) $r->get_param( 'input' );
	$res     = $ability ? $ability->execute( $input ) : new WP_Error( 'no_ability', 'No existe ' . $name );
	if ( is_array( $res ) && ! empty( $res['needs_confirmation'] ) && $r->get_param( 'confirm' ) ) {
		$res = array( 'first' => $res, 'second' => $ability->execute( $input + array( 'confirm_code' => (string) $res['confirm_code'] ) ) );
		$res['second'] = is_wp_error( $res['second'] ) ? array( 'error' => $res['second']->get_error_code(), 'message' => $res['second']->get_error_message() ) : $res['second'];
	}
	$out = is_wp_error( $res ) ? array( 'error' => $res->get_error_code(), 'message' => $res->get_error_message(), 'status' => $res->get_error_data()['status'] ?? null ) : array( 'result' => $res );
	if ( $r->get_param( 'tree' ) ) {
		$out['tree'] = digi_pw_tree( (int) $r->get_param( 'tree' ) );
	}
	return $out + array( 'php' => array_values( array_unique( $GLOBALS['digi_pw_errors'] ) ) );
}

/** Lo nuevo de debug.log desde `since` (bytes). */
function digi_pw_log( WP_REST_Request $r ) {
	$file  = '/digi-pw/debug.log';
	$size  = file_exists( $file ) ? (int) filesize( $file ) : 0;
	$since = max( 0, (int) $r->get_param( 'since' ) );
	$text  = $size > $since ? (string) file_get_contents( $file, false, null, $since, min( 200000, $size - $since ) ) : '';
	return array( 'size' => $size, 'text' => $text );
}

/** Lo que pesa cada definición de herramienta (caracteres del JSON que viaja), con su categoría y su grupo a pedido. */
function digi_pw_tools() {
	$T       = 'Digitalisimo_AI_Assistant_Tools';
	$catalog = $T::catalog();
	$all     = $T::offered( $catalog, true );
	$by_tool = array();
	foreach ( $all as $name => $entry ) {
		$by_tool[ $entry['tool'] ] = (string) $name;
	}
	$rows = array();
	foreach ( $T::definitions( $all ) as $def ) {
		$name   = $by_tool[ $def['name'] ] ?? $def['name'];
		$rows[] = array( 'ability' => $name, 'category' => (string) ( $all[ $name ]['category'] ?? '' ), 'group' => $T::group_of( $name ), 'chars' => strlen( (string) wp_json_encode( $def ) ) );
	}
	$groups = $T::catalog_groups( $catalog );
	$more   = $T::more_tool_definition( $groups );
	$system = Digitalisimo_AI_Assistant::system_parts();
	return array(
		'tools'       => $rows,
		'more_tool'   => strlen( (string) wp_json_encode( $more ) ),
		'more_text'   => $more['description'],
		'groups'      => array_map( 'count', $groups ),
		'base_chars'  => strlen( (string) wp_json_encode( $T::definitions( $T::offered( $catalog, false ) ) ) ),
		'all_chars'   => strlen( (string) wp_json_encode( $T::definitions( $all ) ) ),
		'system'      => array_map( 'strlen', array_map( 'strval', $system ) ),
		'ratio'       => Digitalisimo_AI_Assistant_History::CHARS_PER_TOKEN,
	);
}

/** Un wp_die() de un widget no tumba la petición: se vuelve una excepción con su texto. */
function digi_pw_no_die() {
	return function ( $message ) {
		throw new RuntimeException( 'wp_die: ' . ( is_wp_error( $message ) ? $message->get_error_message() : wp_strip_all_tags( (string) $message ) ) );
	};
}

/** Todos los widgets registrados, con los tipos de control que usa cada uno. */
function digi_pw_widgets( WP_REST_Request $r ) {
	add_filter( 'wp_die_handler', 'digi_pw_no_die', 99 );
	add_filter( 'wp_die_json_handler', 'digi_pw_no_die', 99 );
	$out   = array();
	$all   = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
	$from  = max( 0, (int) $r->get_param( 'desde' ) );
	$limit = max( 1, (int) ( $r->get_param( 'cuantos' ) ?: 40 ) );
	foreach ( array_slice( $all, $from, $limit, true ) as $name => $widget ) {
		// Si un widget tumba PHP al dar sus controles, aquí queda cuál fue.
		file_put_contents( '/digi-pw/ultimo-widget.txt', (string) $name );
		$types  = array();
		$count  = 0;
		$error  = '';
		$row    = array( 'name' => (string) $name );
		$atomic = is_a( $widget, 'Elementor\Modules\AtomicWidgets\Elements\Base\Atomic_Widget_Base' ) || is_a( $widget, 'Elementor\Modules\AtomicWidgets\Elements\Base\Atomic_Element_Base' );
		ob_start();
		try {
			$row += array( 'title' => (string) $widget->get_title(), 'categories' => array_values( (array) $widget->get_categories() ), 'class' => get_class( $widget ), 'show' => method_exists( $widget, 'show_in_panel' ) ? (bool) $widget->show_in_panel() : true );
			if ( ! $atomic && ! $r->get_param( 'ligero' ) ) {
				foreach ( (array) $widget->get_controls() as $control ) {
					$type           = (string) ( $control['type'] ?? '' );
					$types[ $type ] = ( $types[ $type ] ?? 0 ) + 1;
					++$count;
				}
			}
		} catch ( \Throwable $e ) {
			$error = get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine();
		}
		ob_end_clean();
		$out[] = $row + array( 'atomic' => $atomic, 'controls' => $count, 'types' => $types, 'error' => $error );
	}
	return array( 'total' => count( $all ), 'widgets' => $out, 'woocommerce' => class_exists( 'WooCommerce' ), 'container' => (bool) \Elementor\Plugin::$instance->experiments->is_feature_active( 'container' ), 'atomic' => (bool) \Elementor\Plugin::$instance->experiments->is_feature_active( 'e_atomic_elements' ) );
}

/* ------------------------------------------------------------------ */
/* Los errores de PHP, con la petición y el widget al que tocan.        */
/* ------------------------------------------------------------------ */

$GLOBALS['digi_pw_errors'] = array();
$GLOBALS['digi_pw_now']    = '';
set_error_handler(
	function ( $no, $text, $file = '', $line = 0 ) {
		$kinds = array( E_WARNING => 'Warning', E_NOTICE => 'Notice', E_DEPRECATED => 'Deprecated', E_USER_WARNING => 'Warning', E_USER_NOTICE => 'Notice', E_USER_DEPRECATED => 'Deprecated', E_USER_ERROR => 'Error', E_RECOVERABLE_ERROR => 'Error' );
		$row   = ( $kinds[ $no ] ?? ( 'E' . $no ) ) . ': ' . $text . ' @ ' . preg_replace( '#^.*/(wp-content|wp-includes|wp-admin)/#', '$1/', (string) $file ) . ':' . $line;
		$GLOBALS['digi_pw_errors'][] = $row;
		if ( ! empty( $GLOBALS['digi_pw_front'] ) ) {
			@file_put_contents( '/digi-pw/front-errors.log', 'page:' . (int) $GLOBALS['digi_pw_front'] . "\t" . $row . "\n", FILE_APPEND );
		} elseif ( ! defined( 'REST_REQUEST' ) && isset( $_GET['digi_pw'] ) ) { // phpcs:ignore
			@file_put_contents( '/digi-pw/front-errors.log', preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $_GET['digi_pw'] ) . "\t" . $row . "\n", FILE_APPEND ); // phpcs:ignore
		}
		return false;
	}
);
register_shutdown_function(
	function () {
		$last = error_get_last();
		if ( $last && in_array( $last['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			$who = isset( $_GET['digi_pw'] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $_GET['digi_pw'] ) : (string) $GLOBALS['digi_pw_now']; // phpcs:ignore
			@file_put_contents( '/digi-pw/front-errors.log', $who . "\tFatal: " . $last['message'] . ' @ ' . $last['file'] . ':' . $last['line'] . "\n", FILE_APPEND );
		}
	}
);

/**
 * Varias páginas de prueba pintadas en UNA petición del frente (cada arranque de WordPress en el Playground cuesta
 * segundos): `/?digi_pw_pages=1,2,3&t=token`. Cada una sale con el mismo método con que el constructor pinta el
 * contenido de una página pública, entre marcas, y sus errores de PHP se anotan con su número.
 */
add_action(
	'template_redirect',
	function () {
		if ( empty( $_GET['digi_pw_pages'] ) ) { // phpcs:ignore
			return;
		}
		$token = trim( (string) @file_get_contents( '/digi-pw/token.txt' ) );
		if ( '' === $token || ! hash_equals( $token, (string) ( $_GET['t'] ?? '' ) ) ) { // phpcs:ignore
			return;
		}
		status_header( 200 );
		echo '<!doctype html><html><head>';
		wp_head();
		echo '</head><body>';
		foreach ( array_filter( array_map( 'intval', explode( ',', (string) $_GET['digi_pw_pages'] ) ) ) as $id ) { // phpcs:ignore
			$GLOBALS['digi_pw_front'] = $id;
			// `ctx=,producto,tienda`: la misma página pintada en cada uno de esos lugares, en una sola petición.
			foreach ( explode( ',', (string) ( $_GET['ctx'] ?? '' ) ) as $ctx ) { // phpcs:ignore
				echo "\n<!--digi-pw:" . $id . ( isset( $_GET['ctx'] ) ? ':' . esc_html( $ctx ) : '' ) . "-->\n"; // phpcs:ignore
				$level = ob_get_level();
				try {
					digi_pw_context( $ctx );
					echo \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $id ); // phpcs:ignore
				} catch ( \Throwable $e ) {
					while ( ob_get_level() > $level ) {
						ob_end_clean();
					}
					echo '<!--digi-pw-error:' . esc_html( get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() ) . '-->';
				}
			}
		}
		$GLOBALS['digi_pw_front'] = 0;
		echo "\n<!--digi-pw:end-->\n";
		wp_footer();
		echo '</body></html>';
		exit;
	},
	0
);

/** Una imagen de la biblioteca para los ajustes de imagen y galería. */
function digi_pw_image() {
	$id = (int) get_option( 'digi_pw_image', 0 );
	if ( $id && get_post( $id ) ) {
		return $id;
	}
	$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAAFklEQVQI12P8z8DAwMDAxMDAwMDAAAANHQEDasKb6QAAAABJRU5ErkJggg==' );
	$up  = wp_upload_bits( 'prueba-ferreteria.png', null, $png );
	$id  = (int) wp_insert_attachment( array( 'post_title' => 'Foto de prueba', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), $up['file'] );
	update_option( 'digi_pw_image', $id, false );
	return $id;
}

/**
 * Un valor válido y DISTINTO del de fábrica para un control, según su tipo; null si aquí no se sabe dar uno (se anota).
 */
function digi_pw_value( array $c, $image ) {
	$S       = 'Digitalisimo_AI_Widget_Schema';
	$type    = (string) $c['type'];
	$default = $c['default'] ?? '';
	$options = array_map( 'strval', array_keys( $S::options( $c ) ) );
	$other   = function () use ( $options, $default ) {
		foreach ( $options as $o ) {
			if ( '' !== $o && (string) ( is_scalar( $default ) ? $default : '' ) !== $o ) {
				return $o;
			}
		}
		return null;
	};
	$units = array_values( array_diff( $S::units( $c ), array( 'custom' ) ) );
	$unit  = $units[0] ?? 'px';
	switch ( $type ) {
		case 'text':
		case 'textarea':
		case 'wysiwyg':
			return 'Texto de prueba';
		case 'code':
			return 'css' === ( $c['language'] ?? '' ) ? 'selector { outline: 0; }' : '<p>prueba</p>';
		case 'number':
			$n = is_numeric( $default ) ? $default + 1 : 3;
			$n = isset( $c['max'] ) && is_numeric( $c['max'] ) && $n > $c['max'] ? $c['max'] - ( is_numeric( $default ) && $default == $c['max'] ? 1 : 0 ) : $n; // phpcs:ignore
			return isset( $c['min'] ) && is_numeric( $c['min'] ) && $n < $c['min'] ? $c['min'] : $n;
		case 'select':
		case 'choose':
		case 'visual_choice':
			return $other();
		case 'select2':
			$o = $other();
			return null === $o ? null : ( ! empty( $c['multiple'] ) ? array( $o ) : $o );
		case 'switcher':
		case 'popover_toggle':
			return '' === (string) ( is_scalar( $default ) ? $default : '' );
		case 'color':
			return '#336699';
		case 'slider':
			$range = is_array( $c['range'][ $unit ] ?? null ) ? $c['range'][ $unit ] : array();
			$size  = 12;
			$size  = isset( $range['max'] ) && is_numeric( $range['max'] ) && $size > $range['max'] ? $range['max'] : $size;
			$size  = isset( $range['min'] ) && is_numeric( $range['min'] ) && $size < $range['min'] ? $range['min'] : $size;
			return array( 'unit' => $unit, 'size' => $size );
		case 'dimensions':
			return array( 'unit' => $unit, 'top' => 5, 'right' => 5, 'bottom' => 5, 'left' => 5, 'isLinked' => true );
		case 'gaps':
			return array( 'unit' => $unit, 'column' => 11, 'row' => 11, 'isLinked' => true );
		case 'url':
			return array( 'url' => 'https://example.com/prueba' );
		case 'media':
			return array( 'id' => $image );
		case 'gallery':
			return array( array( 'id' => $image ) );
		case 'icons':
			return array( 'value' => 'fas fa-star', 'library' => 'fa-solid' );
		case 'date_time':
			return '2027-01-15 10:00';
		case 'font':
			return 'Roboto';
		case 'animation':
			return 'fadeIn';
		case 'hover_animation':
			return 'grow';
		case 'exit_animation':
			return 'fadeOut';
		case 'box_shadow':
			return array( 'horizontal' => 2, 'vertical' => 2, 'blur' => 4, 'spread' => 0, 'color' => 'rgba(0,0,0,0.4)' );
		case 'text_shadow':
			return array( 'horizontal' => 1, 'vertical' => 1, 'blur' => 2, 'color' => 'rgba(0,0,0,0.4)' );
		case 'image_dimensions':
			return array( 'width' => 300, 'height' => 200 );
		case 'repeater':
			$fields = $S::fields( $c );
			$list   = is_array( $default ) ? array_values( array_filter( $default, 'is_array' ) ) : array();
			$text   = '';
			foreach ( $fields as $key => $f ) {
				if ( in_array( $f['type'], array( 'text', 'textarea' ), true ) ) {
					$text = (string) $key;
					break;
				}
			}
			if ( '' === $text ) {
				return null;
			}
			foreach ( $list as $i => $item ) {
				$list[ $i ] = array_intersect_key( $item, array_filter( $fields, function ( $f ) use ( $S ) { return ! $S::is_ui( $f ); } ) );
			}
			$list[0]          = isset( $list[0] ) ? $list[0] : array();
			$list[0][ $text ] = 'Elemento de prueba';
			return $list;
	}
	return null;
}

/** Los ajustes de prueba de un widget: uno por cada tipo de control que tiene (el primero visible de fábrica). */
function digi_pw_settings( array $controls, $image ) {
	$S       = 'Digitalisimo_AI_Widget_Schema';
	$by      = array();
	$skipped = array();
	$base    = array();
	foreach ( $controls as $key => $c ) {
		if ( array_key_exists( 'default', $c ) ) {
			$base[ $key ] = $c['default'];
		}
	}
	foreach ( $S::rows( $controls ) as $key => $c ) {
		$type = (string) $c['type'];
		if ( isset( $by[ $type ] ) && $by[ $type ]['visible'] ) {
			continue;
		}
		$visible = Digitalisimo_AI_Classic_Content::visible( $c, $base, $controls );
		if ( isset( $by[ $type ] ) && ! $visible ) {
			continue;
		}
		$value = digi_pw_value( $c, $image );
		if ( null === $value ) {
			$skipped[ $type ] = true;
			continue;
		}
		$by[ $type ] = array( 'key' => (string) $key, 'value' => $value, 'visible' => $visible );
	}
	// Y uno sólo para celular (o la pantalla más chica que tenga): el primero que lo admite.
	foreach ( $S::rows( $controls ) as $key => $c ) {
		$screens = $S::devices( (string) $key, $controls );
		$value   = $screens && Digitalisimo_AI_Classic_Content::visible( $c, $base, $controls ) ? digi_pw_value( $c, $image ) : null;
		if ( null !== $value ) {
			$by['por pantalla'] = array( 'key' => $key . '_' . end( $screens ), 'value' => $value, 'visible' => true );
			break;
		}
	}
	return array( $by, array_keys( array_diff_key( $skipped, $by ) ) );
}

/** La herramienta real, como un cliente MCP; lo delicado, con su segundo paso. */
function digi_pw_call( array $in, &$two = false ) {
	$ability = wp_get_ability( 'digitalisimo-ia/page-widgets' );
	$t0      = microtime( true );
	$res     = $ability->execute( $in );
	$GLOBALS['digi_pw_times'][ (string) $in['action'] ] = round( ( $GLOBALS['digi_pw_times'][ (string) $in['action'] ] ?? 0 ) + microtime( true ) - $t0, 2 );
	if ( is_array( $res ) && ! empty( $res['needs_confirmation'] ) ) {
		$two = true;
		$res = $ability->execute( $in + array( 'confirm_code' => (string) $res['confirm_code'] ) );
	}
	return $res;
}

function digi_pw_err( $res ) {
	return is_wp_error( $res ) ? preg_replace( '/^digitalisimo_ia_page_widgets_/', '', (string) $res->get_error_code() ) . ': ' . $res->get_error_message() : '';
}

function digi_pw_tree( $post_id ) {
	wp_cache_delete( $post_id, 'post_meta' );
	$doc = \Elementor\Plugin::$instance->documents->get( $post_id, false );
	return $doc ? (array) $doc->get_elements_data() : array();
}

function digi_pw_find( array $els, $id ) {
	foreach ( $els as $el ) {
		if ( (string) ( $el['id'] ?? '' ) === (string) $id ) {
			return $el;
		}
		$hit = digi_pw_find( (array) ( $el['elements'] ?? array() ), $id );
		if ( $hit ) {
			return $hit;
		}
	}
	return null;
}

/**
 * Un árbol, para saber si dos son el mismo: el orden de las claves de un objeto no cuenta (los widgets de versiones
 * anteriores traducen sus ajustes en cada guardado y los dejan en otro orden); el de las listas, sí.
 */
function digi_pw_canon( $value ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	$value = array_map( 'digi_pw_canon', $value );
	if ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
		ksort( $value );
	}
	return $value;
}
function digi_pw_json( $post_id ) {
	return wp_json_encode( digi_pw_canon( digi_pw_tree( $post_id ) ) );
}

/** La página donde se prueba un widget, con la estructura pedida: contenedores, secciones clásicas o atómica. */
function digi_pw_page( $name, $kind ) {
	$trees = array(
		'container' => array( array( 'id' => 'pwc0001', 'elType' => 'container', 'settings' => array(), 'elements' => array( array( 'id' => 'pwh0001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Ferretería La Esquina' ), 'elements' => array(), 'isInner' => false ) ), 'isInner' => false ) ),
		'section'   => array( array( 'id' => 'pws0001', 'elType' => 'section', 'settings' => array(), 'elements' => array( array( 'id' => 'pwk0001', 'elType' => 'column', 'settings' => array( '_column_size' => 100 ), 'elements' => array( array( 'id' => 'pwh0001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Ferretería La Esquina' ), 'elements' => array(), 'isInner' => false ) ), 'isInner' => false ) ), 'isInner' => false ) ),
		'empty'     => array(),
	);
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Prueba de ' . $name, 'post_author' => 1 ) );
	update_post_meta( $id, '_elementor_edit_mode', 'builder' );
	update_post_meta( $id, '_elementor_template_type', 'wp-page' );
	update_post_meta( $id, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '4.0.0' );
	update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $trees[ $kind ] ?? $trees['container'] ) ) );
	// Guardada una vez por el constructor, como cualquier página hecha en el editor: queda en su forma canónica (el
	// orden de las claves de cada elemento), que es contra la que se compara «deshacer deja la página idéntica».
	$doc = \Elementor\Plugin::$instance->documents->get( $id, false );
	if ( $doc && ( $trees[ $kind ] ?? $trees['container'] ) ) {
		$doc->save( array( 'elements' => $trees[ $kind ] ?? $trees['container'] ) );
	}
	return (int) $id;
}

/**
 * Lo que un sitio cualquiera ya tiene y varios widgets muestran: un menú, entradas con categoría e imagen y, con
 * tienda, unos productos. Una sola vez.
 */
function digi_pw_fixtures() {
	if ( get_option( 'digi_pw_fixtures' ) >= 3 ) {
		return;
	}
	update_option( 'digi_pw_fixtures', 3, false );
	update_option( 'widget_text', array( 2 => array( 'title' => 'Horario', 'text' => 'Lunes a sábado' ), '_multiwidget' => 1 ) );
	update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'digi-pw-barra' => array( 'text-2' ), 'array_version' => 3 ) );
	$image = digi_pw_image();
	$menu  = wp_create_nav_menu( 'Principal' );
	if ( ! is_wp_error( $menu ) ) {
		foreach ( array( 'Inicio' => '/', 'Contacto' => '/contacto/' ) as $title => $url ) {
			wp_update_nav_menu_item( $menu, 0, array( 'menu-item-title' => $title, 'menu-item-url' => home_url( $url ), 'menu-item-status' => 'publish', 'menu-item-type' => 'custom' ) );
		}
		$places = array_keys( (array) get_registered_nav_menus() );
		if ( $places ) {
			set_theme_mod( 'nav_menu_locations', array( $places[0] => (int) $menu ) );
		}
	}
	$cat = wp_insert_term( 'Consejos', 'category' );
	foreach ( array( 'Cómo elegir un taladro', 'Pinturas para exterior', 'Cuida tus herramientas' ) as $title ) {
		$post = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => 'Texto de ejemplo de la Ferretería La Esquina.', 'post_author' => 1, 'post_category' => is_wp_error( $cat ) ? array() : array( (int) $cat['term_id'] ) ) );
		set_post_thumbnail( $post, $image );
		wp_set_post_tags( $post, array( 'taladros', 'pintura' ) );
		update_post_meta( $post, 'dificultad', 'facil' );
	}
	// Una plantilla guardada (la piden las ventanas, los paneles y las listas), y comentarios en una entrada.
	$tpl = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Bloque de prueba', 'post_author' => 1 ) );
	update_post_meta( $tpl, '_elementor_edit_mode', 'builder' );
	update_post_meta( $tpl, '_elementor_template_type', 'container' );
	wp_set_object_terms( $tpl, 'container', 'elementor_library_type' );
	update_post_meta( $tpl, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'tpl0001', 'elType' => 'container', 'settings' => array(), 'elements' => array( array( 'id' => 'tpl0002', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Bloque de la Ferretería' ), 'elements' => array() ) ) ) ) ) ) );
	update_option( 'digi_pw_template', $tpl, false );
	// La de los listados tiene que ser de su tipo (loop-item): con otra, la página revienta y la herramienta se niega.
	$loop = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Tarjeta de entrada', 'post_author' => 1 ) );
	update_post_meta( $loop, '_elementor_edit_mode', 'builder' );
	update_post_meta( $loop, '_elementor_template_type', 'loop-item' );
	wp_set_object_terms( $loop, 'loop-item', 'elementor_library_type' );
	update_post_meta( $loop, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'tpl0003', 'elType' => 'container', 'settings' => array(), 'elements' => array( array( 'id' => 'tpl0004', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Tarjeta de la Ferretería' ), 'elements' => array() ) ) ) ) ) ) );
	update_option( 'digi_pw_loop', $loop, false );
	foreach ( array( 'mp4' => 'video/mp4', 'mp3' => 'audio/mpeg' ) as $ext => $mime ) {
		$up = wp_upload_bits( 'prueba.' . $ext, null, 'archivo de prueba' );
		update_option( 'digi_pw_' . $ext, empty( $up['error'] ) ? (int) wp_insert_attachment( array( 'post_mime_type' => $mime, 'post_title' => 'Prueba ' . $ext, 'post_status' => 'inherit' ), $up['file'] ) : 0, false );
	}
	wp_insert_comment( array( 'comment_post_ID' => $post, 'comment_author' => 'Ana', 'comment_content' => 'Muy útil.', 'comment_approved' => 1 ) );
	update_option( 'users_can_register', 1 );
	if ( ! class_exists( 'WC_Product_Simple' ) ) {
		return;
	}
	// Una tienda con lo que tienen las de verdad: categoría y marca con descripción, reseñas, sugeridos, un producto con
	// variantes de color y un pedido.
	$color = wc_create_attribute( array( 'name' => 'Color', 'slug' => 'color', 'type' => 'select' ) );
	if ( ! is_wp_error( $color ) ) {
		register_taxonomy( 'pa_color', array( 'product' ) );
	}
	$tones = array();
	foreach ( array( 'Rojo', 'Azul' ) as $tone ) {
		$term    = wp_insert_term( $tone, 'pa_color' );
		$tones[] = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
	}
	$group = wp_insert_term( 'Herramienta manual', 'product_cat', array( 'description' => 'Todo para el taller.' ) );
	$group = is_wp_error( $group ) ? 0 : (int) $group['term_id'];
	$brand = taxonomy_exists( 'product_brand' ) ? wp_insert_term( 'Marca de prueba', 'product_brand', array( 'description' => 'Una marca del ensayo.' ) ) : null;
	$brand = is_array( $brand ) ? (int) $brand['term_id'] : 0;
	if ( $brand ) {
		update_term_meta( $brand, 'thumbnail_id', $image );
	}
	$ids = array();
	foreach ( array( 'Martillo' => '120', 'Desarmador' => '45', 'Cinta métrica' => '80', 'Pintura' => '200' ) as $name => $price ) {
		$varies  = 'Pintura' === $name;
		$product = $varies ? new WC_Product_Variable() : new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( 'publish' );
		$product->set_image_id( $image );
		$product->set_gallery_image_ids( array( $image ) );
		$product->set_short_description( 'Descripción corta de prueba.' );
		$product->set_description( 'Descripción larga de prueba.' );
		$product->set_sku( 'FER-' . $price );
		$product->set_category_ids( array_filter( array( $group ) ) );
		$product->set_weight( '1' );
		$attribute = new WC_Product_Attribute();
		$attribute->set_id( is_wp_error( $color ) ? 0 : (int) $color );
		$attribute->set_name( 'pa_color' );
		$attribute->set_options( $tones );
		$attribute->set_visible( true );
		$attribute->set_variation( $varies );
		$product->set_attributes( array( $attribute ) );
		if ( ! $varies ) {
			$product->set_regular_price( $price );
			$product->set_manage_stock( true );
			$product->set_stock_quantity( 7 );
		}
		$ids[] = $id = $product->save();
		wp_set_object_terms( $id, array( 'oferta' ), 'product_tag' );
		if ( $brand ) {
			wp_set_object_terms( $id, array( $brand ), 'product_brand' );
		}
		if ( $varies ) {
			foreach ( array( 'rojo', 'azul' ) as $tone ) {
				$one = new WC_Product_Variation();
				$one->set_parent_id( $id );
				$one->set_attributes( array( 'pa_color' => $tone ) );
				$one->set_regular_price( $price );
				$one->save();
			}
			WC_Product_Variable::sync( $id );
		}
	}
	$first = wc_get_product( $ids[0] );
	$first->set_upsell_ids( array( $ids[1], $ids[2] ) );
	$first->set_cross_sell_ids( array( $ids[1] ) );
	$first->save();
	$comment = wp_insert_comment( array( 'comment_post_ID' => $ids[0], 'comment_author' => 'Ana', 'comment_author_email' => 'ana@example.com', 'comment_content' => 'Muy bueno.', 'comment_approved' => 1, 'comment_type' => 'review' ) );
	update_comment_meta( $comment, 'rating', 5 );
	update_comment_meta( $comment, 'verified', 1 );
	WC_Comments::clear_transients( $ids[0] );
	$order = wc_create_order( array( 'customer_id' => 0 ) );
	$order->add_product( wc_get_product( $ids[0] ), 1 );
	$order->set_address( array( 'first_name' => 'Ana', 'email' => 'ana@example.com', 'address_1' => 'Calle 1', 'city' => 'Saltillo', 'country' => 'MX' ), 'billing' );
	$order->calculate_totals();
	$order->set_status( 'processing' );
	$order->save();
	update_option( 'digi_pw_order', $order->get_id(), false );
	update_option( 'digi_pw_product', $ids[0], false );
}

/** Cómo sale una pieza al pintar su página aquí mismo: `visible`, `vacia` (sale su caja, sin nada) o `no_sale`. */
function digi_pw_shows( $post, $el ) {
	try {
		$html = (string) \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $post );
	} catch ( \Throwable $e ) {
		return 'error: ' . $e->getMessage();
	}
	$at = strpos( $html, 'data-id="' . $el . '"' );
	if ( false === $at ) {
		return 'no_sale';
	}
	$inner = preg_replace( '#<(script|style)\b.*?</\1>#is', '', substr( $html, (int) strpos( $html, '>', $at ) + 1, 20000 ) );
	$inner = (string) preg_replace( '#data-id="pw[a-z]\d{4}".*$#s', '', $inner );
	return '' !== trim( wp_strip_all_tags( $inner ) ) || preg_match( '#<(img|svg|iframe|video|audio|form|input|canvas|button|select|textarea|picture|hr)\b#i', $inner ) ? 'visible' : 'vacia';
}

function digi_pw_sweep( WP_REST_Request $r ) {
	digi_pw_fixtures();
	add_filter( 'wp_die_handler', 'digi_pw_no_die', 99 );
	add_filter( 'wp_die_json_handler', 'digi_pw_no_die', 99 );
	$kind = (string) ( $r->get_param( 'estructura' ) ?: 'container' );
	$rows = array();
	foreach ( (array) $r->get_param( 'widgets' ) as $name ) {
		file_put_contents( '/digi-pw/ultimo-widget.txt', (string) $name );
		$GLOBALS['digi_pw_now']    = (string) $name;
		$GLOBALS['digi_pw_errors'] = array();
		$GLOBALS['digi_pw_times']  = array();
		$level                     = ob_get_level();
		ob_start();
		try {
			$row = digi_pw_sweep_one( (string) $name, $kind );
		} catch ( \Throwable $e ) {
			$row = array( 'name' => (string) $name, 'fail' => 'excepción: ' . get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
		}
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
		$row['php']   = array_values( array_unique( $GLOBALS['digi_pw_errors'] ) );
		$row['times'] = $GLOBALS['digi_pw_times'];
		$rows[]     = $row;
	}
	return array( 'rows' => $rows );
}

/**
 * Un widget, de punta a punta por la herramienta: esquema completo por partes, crearlo de fábrica, deshacer y
 * comparar, crearlo otra vez, cambiar un ajuste de cada tipo de control, comprobar lo guardado, deshacer y comparar,
 * volver a ponerlo y publicar. El conductor pide después la página pública.
 */
function digi_pw_sweep_one( $name, $kind ) {
	$S      = 'Digitalisimo_AI_Widget_Schema';
	$row    = array( 'name' => $name, 'fail' => '', 'notes' => array() );
	$widget = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $name );
	if ( ! $widget ) {
		return array( 'fail' => 'no está registrado' ) + $row;
	}
	$row['title']  = (string) $widget->get_title();
	$row['hidden'] = method_exists( $widget, 'show_in_panel' ) && ! $widget->show_in_panel();
	// 1. El esquema, entero y por partes.
	$max   = 0;
	$seen  = 0;
	$pages = 0;
	$first = digi_pw_call( array( 'action' => 'get', 'widget_type' => $name ) );
	if ( is_wp_error( $first ) ) {
		return array( 'fail' => 'esquema: ' . digi_pw_err( $first ) ) + $row;
	}
	foreach ( array_keys( (array) ( $first['secciones'] ?? array() ) ) as $tab ) {
		for ( $from = 0; null !== $from && $pages < 400; ) {
			$part = digi_pw_call( array( 'action' => 'get', 'widget_type' => $name, 'tab' => (string) $tab ) + ( $from ? array( 'desde' => $from ) : array() ) );
			if ( is_wp_error( $part ) ) {
				return array( 'fail' => 'esquema (' . $tab . '): ' . digi_pw_err( $part ) ) + $row;
			}
			++$pages;
			$max   = max( $max, strlen( (string) wp_json_encode( $part ) ) );
			$seen += count( (array) ( $part['controles'] ?? array() ) );
			$from  = isset( $part['sigue_desde'] ) && (int) $part['sigue_desde'] > $from ? (int) $part['sigue_desde'] : null;
		}
	}
	$controls         = $S::controls( $widget );
	$rows_n           = count( $S::rows( $controls ) );
	$row['schema']    = array( 'controles' => $seen, 'reales' => $rows_n, 'partes' => $pages, 'max_bytes' => max( $max, strlen( (string) wp_json_encode( $first ) ) ) );
	$row['necesita']  = array_values( (array) ( $first['necesita'] ?? array() ) );
	if ( $seen !== $rows_n ) {
		return array( 'fail' => 'esquema: da ' . $seen . ' ajustes y el widget tiene ' . $rows_n ) + $row;
	}
	if ( $row['schema']['max_bytes'] > 12000 ) {
		return array( 'fail' => 'esquema: una parte pesa ' . $row['schema']['max_bytes'] . ' bytes (tope 12 000)' ) + $row;
	}
	// 2. Crearlo con sus valores de fábrica; deshacer deja la página idéntica.
	$post  = digi_pw_page( $name, $kind );
	$zero  = digi_pw_json( $post );
	$place = 'empty' === $kind ? array() : array( 'after' => 'pwh0001' );
	$add   = digi_pw_call( array( 'action' => 'add', 'post_id' => $post, 'widget_type' => $name ) + ( $place ? array( 'place' => $place ) : array() ) );
	if ( is_wp_error( $add ) ) {
		wp_delete_post( $post, true );
		return array( 'fail' => 'crear: ' . digi_pw_err( $add ), 'needs' => 0 === strpos( digi_pw_err( $add ), 'needs:' ) ) + $row;
	}
	$undo = digi_pw_call( array( 'action' => 'undo', 'change_id' => (string) $add['change_id'] ) );
	if ( is_wp_error( $undo ) || digi_pw_json( $post ) !== $zero ) {
		return array( 'fail' => 'deshacer el alta: ' . ( is_wp_error( $undo ) ? digi_pw_err( $undo ) : 'la página no quedó idéntica' ), 'post' => $post, 'antes' => $zero, 'despues' => digi_pw_json( $post ) ) + $row;
	}
	$add = digi_pw_call( array( 'action' => 'add', 'post_id' => $post, 'widget_type' => $name ) + ( $place ? array( 'place' => $place ) : array() ) );
	if ( is_wp_error( $add ) ) {
		return array( 'fail' => 'crear (segunda vez): ' . digi_pw_err( $add ), 'post' => $post ) + $row;
	}
	$el           = (string) $add['element_id'];
	$row['post']  = $post;
	$row['el']    = $el;
	$row['avisos'] = array_values( (array) ( $add['avisos'] ?? array() ) );
	$one          = digi_pw_json( $post );
	$node         = digi_pw_find( digi_pw_tree( $post ), $el );
	$row['dentro'] = count( (array) ( $node['elements'] ?? array() ) );
	$row['de_fabrica'] = digi_pw_shows( $post, $el );
	$row['avisos_alta'] = $row['avisos'];
	// 3. Un ajuste de cada tipo de control que tiene.
	list( $by, $skipped ) = digi_pw_settings( $controls, digi_pw_image() );
	$row['tipos']     = array_keys( $by );
	$row['sin_valor'] = $skipped;
	$wanted           = array();
	if ( isset( $by['repeater'] ) ) {
		// Como lo hace el modelo: lee la lista que hay (get con control), cambia el primer elemento y de los demás manda su _id.
		$key  = $by['repeater']['key'];
		$read = digi_pw_call( array( 'action' => 'get', 'post_id' => $post, 'element_id' => $el, 'control' => $key ) );
		$ids  = array();
		foreach ( is_array( $read ) ? (array) ( $read['elementos'] ?? array() ) : array() as $line ) {
			$ids[] = array( '_id' => (string) strtok( $line, ' ' ) );
		}
		if ( ! $ids && is_array( $read ) && is_array( $read['controles'][0]['value'] ?? null ) ) {
			foreach ( $read['controles'][0]['value'] as $item ) {
				$ids[] = array( '_id' => (string) ( $item['_id'] ?? '' ) );
			}
		}
		if ( $ids ) {
			$ids[0]                 += array_diff_key( $by['repeater']['value'][0], array( '_id' => 1 ) );
			$by['repeater']['value'] = $ids;
			$row['lista_leida']      = count( $ids );
		}
	}
	foreach ( $by as $type => $pick ) {
		$wanted[ $pick['key'] ] = $pick['value'];
	}
	$row['two_step'] = false;
	$bad             = array();
	if ( $wanted ) {
		$done = digi_pw_call( array( 'action' => 'configure', 'post_id' => $post, 'element_id' => $el, 'settings' => $wanted ), $row['two_step'] );
		if ( is_wp_error( $done ) && 0 === strpos( digi_pw_err( $done ), 'not_kept:' ) ) {
			// Una versión anterior que traduce ese ajuste: la herramienta se niega y dice cuál. Se anota y se sigue con los demás.
			foreach ( $by as $type => $pick ) {
				$try = digi_pw_call( array( 'action' => 'configure', 'post_id' => $post, 'element_id' => $el, 'settings' => array( $pick['key'] => $pick['value'] ) ), $row['two_step'] );
				if ( ! is_wp_error( $try ) ) {
					digi_pw_call( array( 'action' => 'undo', 'change_id' => (string) $try['change_id'] ) );
				} elseif ( 0 === strpos( digi_pw_err( $try ), 'not_kept:' ) ) {
					$row['no_conserva'][] = $pick['key'];
					unset( $by[ $type ], $wanted[ $pick['key'] ] );
				}
			}
			$done = $wanted ? digi_pw_call( array( 'action' => 'configure', 'post_id' => $post, 'element_id' => $el, 'settings' => $wanted ), $row['two_step'] ) : $done;
		}
		if ( is_wp_error( $done ) ) {
			// Uno por uno, para saber qué tipo no pasa.
			foreach ( $by as $type => $pick ) {
				$try = digi_pw_call( array( 'action' => 'configure', 'post_id' => $post, 'element_id' => $el, 'settings' => array( $pick['key'] => $pick['value'] ) ), $row['two_step'] );
				if ( is_wp_error( $try ) ) {
					$bad[] = $type . ' (' . $pick['key'] . '): ' . digi_pw_err( $try );
				} else {
					digi_pw_call( array( 'action' => 'undo', 'change_id' => (string) $try['change_id'] ) );
				}
			}
			return array( 'fail' => 'configurar: ' . ( $bad ? implode( ' | ', array_slice( $bad, 0, 3 ) ) : digi_pw_err( $done ) ) ) + $row;
		}
		$saved = digi_pw_find( digi_pw_tree( $post ), $el );
		$lost  = array();
		foreach ( $by as $type => $pick ) {
			if ( ! is_array( $saved ) || ! array_key_exists( $pick['key'], (array) $saved['settings'] ) ) {
				$lost[] = $type . ' (' . $pick['key'] . ')';
			}
		}
		if ( $lost ) {
			return array( 'fail' => 'configurar: no quedó guardado ' . implode( ', ', $lost ) ) + $row;
		}
		$row['avisos'] = array_values( array_unique( array_merge( $row['avisos'], (array) ( $done['avisos'] ?? array() ) ) ) );
		$two           = digi_pw_json( $post );
		$undo          = digi_pw_call( array( 'action' => 'undo', 'change_id' => (string) $done['change_id'] ) );
		if ( is_wp_error( $undo ) || digi_pw_json( $post ) !== $one ) {
			$was = (array) ( digi_pw_find( (array) json_decode( $one, true ), $el )['settings'] ?? array() );
			$now = (array) ( digi_pw_find( digi_pw_tree( $post ), $el )['settings'] ?? array() );
			$dif = array();
			foreach ( array_unique( array_merge( array_keys( $was ), array_keys( $now ) ) ) as $k ) {
				if ( wp_json_encode( $was[ $k ] ?? null ) !== wp_json_encode( $now[ $k ] ?? null ) ) {
					$dif[ $k ] = array( substr( (string) wp_json_encode( $was[ $k ] ?? null ), 0, 300 ), substr( (string) wp_json_encode( $now[ $k ] ?? null ), 0, 300 ) );
				}
			}
			return array( 'fail' => 'deshacer los ajustes: ' . ( is_wp_error( $undo ) ? digi_pw_err( $undo ) : 'la página no quedó idéntica (' . ( $dif ? implode( ', ', array_keys( $dif ) ) : 'los mismos ajustes, en otro orden' ) . ')' ), 'dif' => $dif, 'resultado' => is_wp_error( $undo ) ? null : $undo ) + $row;
		}
		$again = digi_pw_call( array( 'action' => 'configure', 'post_id' => $post, 'element_id' => $el, 'settings' => $wanted ) );
		if ( is_wp_error( $again ) || digi_pw_json( $post ) !== $two ) {
			return array( 'fail' => 'configurar otra vez: ' . ( is_wp_error( $again ) ? digi_pw_err( $again ) : 'no quedó igual que la primera' ) ) + $row;
		}
	}
	// 4. Duplicar, mover y quitar la copia (con lo que tenga dentro).
	$dup = digi_pw_call( array( 'action' => 'duplicate', 'post_id' => $post, 'element_id' => $el ) );
	if ( is_wp_error( $dup ) ) {
		return array( 'fail' => 'duplicar: ' . digi_pw_err( $dup ) ) + $row;
	}
	$mov = digi_pw_call( array( 'action' => 'move', 'post_id' => $post, 'element_id' => (string) $dup['element_id'], 'place' => array( 'before' => 'empty' === $kind ? $el : 'pwh0001' ) ) );
	if ( is_wp_error( $mov ) ) {
		return array( 'fail' => 'mover: ' . digi_pw_err( $mov ) ) + $row;
	}
	$rem = digi_pw_call( array( 'action' => 'remove', 'post_id' => $post, 'element_id' => (string) $dup['element_id'] ), $row['two_step'] );
	if ( is_wp_error( $rem ) || ( $wanted ? $two : $one ) !== digi_pw_json( $post ) ) {
		return array( 'fail' => 'quitar la copia: ' . ( is_wp_error( $rem ) ? digi_pw_err( $rem ) : 'la página no quedó como antes de duplicar' ) ) + $row;
	}
	// 5. Publicar: la página pública la pide el conductor.
	wp_update_post( array( 'ID' => $post, 'post_status' => 'publish' ) );
	$row['url'] = get_permalink( $post );
	return $row;
}


/* ------------------------------------------------------------------ */
/* Segunda vuelta: los que en una página corriente no pintan nada.      */
/* ------------------------------------------------------------------ */

/**
 * Deja la petición como si se estuviera viendo la ficha de un producto, el archivo de la tienda, una entrada o el blog:
 * hay widgets que sólo sirven ahí. '' no cambia nada (una página corriente).
 */
function digi_pw_context( $ctx ) {
	global $wp_query, $wp_the_query, $post, $product, $wp;
	$shop = (int) get_option( 'digi_pw_product' );
	$_COOKIE['woocommerce_recently_viewed'] = (string) $shop;
	unset( $wp->query_vars['order-received'], $_GET['key'], $_GET['min_price'] );
	$product = null; // phpcs:ignore
	$args = array(
		// La de ejemplo de WordPress, no la propia: el constructor no pinta una página dentro de sí misma.
		''          => array( 'page_id' => 2 ),
		'producto'  => array( 'p' => $shop, 'post_type' => 'product' ),
		'variantes' => array( 'name' => 'pintura', 'post_type' => 'product' ),
		'tienda'    => array( 'post_type' => 'product', 'posts_per_page' => 12 ),
		'categoria' => array( 'post_type' => 'product', 'product_cat' => 'herramienta-manual', 'posts_per_page' => 12 ),
		'marca'     => array( 'post_type' => 'product', 'product_brand' => 'marca-de-prueba', 'posts_per_page' => 12 ),
		'entrada'   => array( 'p' => (int) ( get_posts( array( 'post_type' => 'post', 'posts_per_page' => 1, 'orderby' => 'comment_count', 'order' => 'DESC', 'fields' => 'ids' ) )[0] ?? 0 ) ),
		'blog'      => array( 'post_type' => 'post', 'category_name' => 'consejos', 'posts_per_page' => 10 ),
	);
	if ( 'pedido' === $ctx && function_exists( 'wc_get_order' ) && wc_get_order( (int) get_option( 'digi_pw_order' ) ) ) {
		$order                            = wc_get_order( (int) get_option( 'digi_pw_order' ) );
		$wp->query_vars['order-received'] = $order->get_id();
		$_GET['key']                      = $order->get_order_key();
		return;
	}
	if ( ! isset( $args[ $ctx ] ) ) {
		return;
	}
	if ( 'categoria' === $ctx ) {
		// Con un filtro puesto: hay widgets que sólo sirven para quitarlo.
		$_GET['min_price'] = '1';
	}
	// La consulta principal de la página, como la hace WordPress (WooCommerce sólo atiende la principal).
	$wp_query     = new WP_Query(); // phpcs:ignore
	$wp_the_query = $wp_query; // phpcs:ignore
	$wp_query->query( $args[ $ctx ] );
	if ( $wp_query->have_posts() ) {
		$post = $wp_query->posts[0]; // phpcs:ignore
		setup_postdata( $post );
		$product = 'product' === $post->post_type && function_exists( 'wc_get_product' ) ? wc_get_product( $post->ID ) : null; // phpcs:ignore
	}
}

/**
 * El contenido que una persona pondría en un widget que sin él está vacío: archivos, fotos, enlaces, y lo que se elige de
 * una lista del sitio (plantilla, categoría…). No toca interruptores ni estilos: los demás ajustes, de fábrica.
 */
function digi_pw_content( $name, array $controls, $image ) {
	$S     = 'Digitalisimo_AI_Widget_Schema';
	$media = wp_get_attachment_url( $image );
	$known = array(
		'video' => array( 'youtube_url' => 'https://www.youtube.com/watch?v=XHOmBV4js_E' ),
		'audio' => array( 'link' => array( 'url' => 'https://soundcloud.com/ejemplo/prueba' ) ),
		'bdt-qrcode'        => array( 'text' => 'https://example.com' ),
		'bdt-video-player'  => array( 'source' => 'media', 'video' => array( 'id' => (int) get_option( 'digi_pw_mp4' ) ) ),
		'bdt-video-gallery' => array( 'source' => 'media', 'video' => array( 'id' => (int) get_option( 'digi_pw_mp4' ) ) ),
		'taxonomy-filter'               => array( 'selected_element' => 'pwl0001', 'taxonomy' => 'category' ),
		'digitalisimo-taxonomy-filter'  => array( 'selected_element' => 'pwl0001', 'taxonomy' => 'category' ),
		'digitalisimo-loop-meta-filter' => array( 'selected_element' => 'pwl0001', 'meta_key' => '__custom', 'meta_key_custom' => 'dificultad', 'options' => array( array( 'value' => 'facil', 'label' => 'Fácil' ) ) ),
		'digitalisimo-store-onepage'    => array( 'products' => array( (string) get_option( 'digi_pw_product' ) ) ),
		'wp-widget-media_image'         => array( 'wp' => array( 'attachment_id' => $image, 'url' => $media, 'size' => 'full' ) ),
		'wp-widget-media_gallery'       => array( 'wp' => array( 'ids' => array( $image ) ) ),
		'wp-widget-media_video'         => array( 'wp' => array( 'url' => 'https://www.youtube.com/watch?v=XHOmBV4js_E' ) ),
		'wp-widget-media_audio'         => array( 'wp' => array( 'attachment_id' => (int) get_option( 'digi_pw_mp3' ) ) ),
		'wp-widget-rss'                 => array( 'wp' => array( 'url' => 'https://example.com/feed', 'items' => 3 ) ),
		'wp-widget-nav_menu'            => array( 'wp' => array( 'nav_menu' => (int) ( wp_get_nav_menu_object( 'Principal' )->term_id ?? 0 ) ) ),
		'wp-widget-block'               => array( 'wp' => array( 'content' => '<p>Texto de prueba</p>' ) ),
		'wp-widget-woocommerce_layered_nav' => array( 'wp' => array( 'title' => 'Color', 'attribute' => 'color', 'display_type' => 'list', 'query_type' => 'and' ) ),
	);
	if ( isset( $known[ $name ] ) ) {
		return $known[ $name ];
	}
	$base = array();
	foreach ( $controls as $key => $c ) {
		if ( array_key_exists( 'default', $c ) ) {
			$base[ $key ] = $c['default'];
		}
	}
	$fill = function ( $key, array $c ) use ( $S, $image, $media ) {
		$type  = (string) $c['type'];
		$value = $c['default'] ?? '';
		$void  = '' === $value || array() === $value || null === $value || ( is_array( $value ) && isset( $value['url'] ) && '' === $value['url'] );
		if ( ! $void ) {
			return null;
		}
		$file = preg_match( '/video|hosted/', $key ) ? 'https://example.com/prueba.mp4' : ( preg_match( '/audio|mp3|source_link/', $key ) ? 'https://example.com/prueba.mp3' : $media );
		if ( 'media' === $type ) {
			$own = (int) get_option( preg_match( '/video|hosted/', $key ) ? 'digi_pw_mp4' : ( preg_match( '/audio|mp3|track/', $key ) ? 'digi_pw_mp3' : 'digi_pw_none' ), 0 );
			return array( 'id' => $own ? $own : $image );
		}
		if ( 'gallery' === $type ) {
			return array( array( 'id' => $image ), array( 'id' => $image ) );
		}
		if ( 'url' === $type ) {
			return array( 'url' => $file );
		}
		if ( 'icons' === $type ) {
			return array( 'value' => 'fas fa-star', 'library' => 'fa-solid' );
		}
		if ( in_array( $type, array( 'text', 'textarea', 'wysiwyg' ), true ) && preg_match( '/(video|audio|link|url|title|name|content|text)$/', $key ) ) {
			return preg_match( '/(video|audio|link|url)$/', $key ) ? $file : 'Texto de prueba';
		}
		if ( in_array( $type, array( 'select', 'select2' ), true ) ) {
			$options = array_values( array_filter( array_map( 'strval', array_keys( $S::options( $c ) ) ), function ( $o ) { return '' !== $o && '0' !== $o; } ) );
			return $options ? ( ! empty( $c['multiple'] ) ? array( $options[0] ) : $options[0] ) : null;
		}
		return null;
	};
	$out = array();
	foreach ( $S::rows( $controls ) as $key => $c ) {
		if ( 'content' !== (string) ( $c['tab'] ?? 'content' ) || preg_match( '/^(_|digitalisimo_|element_pack_|css|custom)/', (string) $key ) || ! Digitalisimo_AI_Classic_Content::visible( $c, $base, $controls ) ) {
			continue;
		}
		$options = array_map( 'strval', array_keys( $S::options( $c ) ) );
		if ( 'selected_element' === $key ) {
			$out[ $key ] = 'pwl0001';
			continue;
		}
		if ( 'taxonomy' === $key && ! array_filter( $options, 'strlen' ) ) {
			$out[ $key ] = 'category';
			continue;
		}
		if ( preg_match( '/place_id$/', (string) $key ) ) {
			$out[ $key ] = 'ChIJN1t_tDeuEmsRUsoyG83frY4';
			continue;
		}
		if ( preg_match( '/post_type$/', (string) $key ) && in_array( 'post', $options, true ) ) {
			$out[ $key ] = 'post';
			continue;
		}
		if ( 'attribute' === $key && in_array( 'pa_color', $options, true ) ) {
			$out[ $key ] = 'pa_color';
			continue;
		}
		if ( preg_match( '/include|exclude|order|pagination/', (string) $key ) ) {
			continue;
		}
		if ( preg_match( '/template(_id)?$/', (string) $key ) ) {
			$out[ $key ] = (string) get_option( preg_match( '/loop/', $name ) ? 'digi_pw_loop' : 'digi_pw_template' );
			continue;
		}
		if ( 'repeater' === $c['type'] ) {
			$fields = $S::fields( $c );
			$list   = array_values( array_filter( is_array( $c['default'] ?? null ) ? $c['default'] : array(), 'is_array' ) );
			$list   = $list ? array_slice( $list, 0, 2 ) : array( array() );
			foreach ( $list as $i => $item ) {
				$list[ $i ] = array_intersect_key( $item, array_filter( $fields, function ( $f ) use ( $S ) { return ! $S::is_ui( $f ); } ) );
				foreach ( $fields as $fk => $f ) {
					$old = $item[ $fk ] ?? '';
					$val = '' === $old || array() === $old || ( is_array( $old ) && '' === ( $old['url'] ?? 'x' ) ) ? $fill( (string) $fk, array( 'default' => '' ) + $f ) : null;
					if ( null !== $val ) {
						$list[ $i ][ $fk ] = $val;
					}
				}
			}
			$out[ $key ] = $list;
			continue;
		}
		$val = $fill( (string) $key, $c );
		if ( null !== $val ) {
			$out[ $key ] = $val;
		}
	}
	return $out;
}

/** Pone cada widget en una página nueva por la herramienta, con su contenido (o de fábrica si ese contenido no pasa). */
function digi_pw_in_place( WP_REST_Request $r ) {
	digi_pw_fixtures();
	add_filter( 'wp_die_handler', 'digi_pw_no_die', 99 );
	$S    = 'Digitalisimo_AI_Widget_Schema';
	$rows = array();
	foreach ( (array) $r->get_param( 'widgets' ) as $name ) {
		$row    = array( 'name' => (string) $name );
		$level  = ob_get_level();
		ob_start();
		try {
			$widget   = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $name );
			$settings = $r->get_param( 'fabrica' ) ? array() : digi_pw_content( (string) $name, $S::controls( $widget ), digi_pw_image() );
			$post     = digi_pw_page( $name, 'container' );
			if ( preg_match( '/filter|per-page|loop-search/', (string) $name ) ) {
				// Los que filtran un listado lo necesitan en la misma página.
				$doc = \Elementor\Plugin::$instance->documents->get( $post, false );
				$all = $doc->get_elements_data();
				$all[0]['elements'][] = array( 'id' => 'pwl0001', 'elType' => 'widget', 'widgetType' => 'loop-grid', 'settings' => array( 'template_id' => (string) get_option( 'digi_pw_loop' ) ), 'elements' => array(), 'isInner' => false );
				$doc->save( array( 'elements' => $all ) );
			}
			$in       = array( 'action' => 'add', 'post_id' => $post, 'widget_type' => $name, 'place' => array( 'after' => 'pwh0001' ) );
			$add      = digi_pw_call( $in + ( $settings ? array( 'settings' => $settings ) : array() ) );
			if ( is_wp_error( $add ) ) {
				$row['error'] = digi_pw_err( $add );
			} else {
				wp_update_post( array( 'ID' => $post, 'post_status' => 'publish' ) );
				$row += array( 'post' => $post, 'el' => (string) $add['element_id'], 'puse' => array_keys( $settings ), 'avisos' => (array) ( $add['avisos'] ?? array() ) );
			}
		} catch ( \Throwable $e ) {
			$row['error'] = 'excepción: ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine();
		}
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
		$rows[] = $row;
	}
	return array( 'rows' => $rows );
}

/**
 * Un encabezado de todo el sitio (plantilla del constructor con condiciones) con el nombre y un menú de 11 enlaces, y una
 * página donde verlo. Lo usa el modo `menu`: «el menú en una sola línea» con los ajustes del widget, medido en Chrome.
 */
function digi_pw_header() {
	$menu = wp_create_nav_menu( 'Encabezado de once' );
	foreach ( array( 'Inicio', 'Tornillería', 'Pinturas', 'Herramientas', 'Plomería', 'Electricidad', 'Jardín', 'Ofertas', 'Sucursales', 'Nosotros', 'Contacto' ) as $title ) {
		wp_update_nav_menu_item( $menu, 0, array( 'menu-item-title' => $title, 'menu-item-url' => home_url( '/#' . sanitize_title( $title ) ), 'menu-item-status' => 'publish', 'menu-item-type' => 'custom' ) );
	}
	$box = function ( $id, array $settings, array $kids ) { return array( 'id' => $id, 'elType' => 'container', 'settings' => $settings, 'elements' => $kids, 'isInner' => 'pwe0001' !== $id ); };
	$one = function ( $id, $type, array $settings ) { return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => array(), 'isInner' => false ); };
	$tree = array( $box( 'pwe0001', array( 'flex_direction' => 'column' ), array( $one( 'pwe0002', 'heading', array( 'title' => 'Ferretería La Esquina' ) ), $one( 'pwe0003', 'digitalisimo-nav-menu', array( 'menu' => wp_get_nav_menu_object( $menu )->slug, 'layout' => 'horizontal' ) ) ) ) );
	$id   = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Encabezado', 'post_author' => 1 ) );
	update_post_meta( $id, '_elementor_edit_mode', 'builder' );
	update_post_meta( $id, '_elementor_template_type', 'header' );
	wp_set_object_terms( $id, 'header', 'elementor_library_type' );
	\Elementor\Plugin::$instance->documents->get( $id, false )->save( array( 'elements' => $tree ) );
	\ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager()->save_conditions( $id, array( array( 'type' => 'include', 'name' => 'general', 'sub_name' => '', 'sub_id' => '' ) ) );
	$page = digi_pw_page( 'encabezado', 'container' );
	wp_update_post( array( 'ID' => $page, 'post_status' => 'publish' ) );
	// Un tema de bloques no llama a get_header(): con esta plantilla del constructor, su encabezado sale en cualquier tema.
	update_post_meta( $page, '_wp_page_template', 'elementor_header_footer' );
	return array( 'post' => (int) $id, 'el' => 'pwe0003', 'page' => $page );
}

/**
 * Dos personas en la misma página: A tiene un cambio confirmado sin publicar, B rediseña y publica en el editor (con su
 * propio autoguardado) y A abre la página después y pulsa «Actualizar». Lo de B no se puede perder. `mismo`: la página de B
 * queda con la fecha del autoguardado de A; `cruce`: entre que B guarda la entrada y guarda el diseño cambia el segundo.
 */
function digi_pw_race( $mode ) {
	$b = get_user_by( 'login', 'otra_admin' );
	$b = $b ? $b->ID : wp_insert_user( array( 'user_login' => 'otra_admin', 'user_pass' => wp_generate_password(), 'role' => 'administrator', 'display_name' => 'Otra' ) );
	$docs = \Elementor\Plugin::$instance->documents;
	$say  = function ( $tree ) { return digi_pw_find( $tree, 'pwh0001' )['settings']['title'] . ' | ' . digi_pw_find( $tree, 'pwh0002' )['settings']['title']; };
	$p    = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Cruce', 'post_author' => 1 ) );
	update_post_meta( $p, '_elementor_edit_mode', 'builder' );
	update_post_meta( $p, '_elementor_template_type', 'wp-page' );
	$one = function ( $id, $title ) { return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => $title ), 'elements' => array() ); };
	$docs->get( $p, false )->save( array( 'elements' => array( array( 'id' => 'pwc0001', 'elType' => 'container', 'settings' => array(), 'isInner' => false, 'elements' => array( $one( 'pwh0001', 'Uno' ), $one( 'pwh0002', 'Dos' ) ) ) ) ) );
	sleep( 1 );
	$a = wp_get_ability( 'digitalisimo-ia/page-widgets' )->execute( array( 'action' => 'configure', 'post_id' => $p, 'element_id' => 'pwh0001', 'settings' => array( 'title' => 'PENDIENTE DE A' ) ) );
	$auto = wp_get_post_autosave( $p, 1 );
	wp_set_current_user( $b );
	$tree = $docs->get( $p, false )->get_elements_data();
	$tree[0]['elements'][1]['settings']['title'] = 'DISEÑO DE B';
	$docs->get( $p, false )->get_autosave( 0, true )->save( array( 'elements' => $tree ) );
	$date = function ( $data, $post ) use ( $p, $auto ) {
		return (int) ( $post['ID'] ?? 0 ) === (int) $p && $auto ? array( 'post_modified' => $auto->post_modified, 'post_modified_gmt' => $auto->post_modified_gmt ) + $data : $data;
	};
	$slow = function ( $id ) use ( $p ) {
		if ( (int) $id === (int) $p ) {
			$now = time();
			while ( time() === $now ) {
				usleep( 20000 );
			}
			usleep( 50000 );
		}
	};
	'mismo' === $mode ? add_filter( 'wp_insert_post_data', $date, 99, 2 ) : add_action( 'post_updated', $slow, 100 );
	$docs->get( $p, false )->save( array( 'elements' => $tree, 'settings' => array( 'post_title' => 'Cruce', 'post_status' => 'publish' ) ) );
	remove_filter( 'wp_insert_post_data', $date, 99 );
	remove_action( 'post_updated', $slow, 100 );
	wp_set_current_user( 1 );
	Digitalisimo_AI_Change_Tool::reread_post( $p );
	$page = get_post( $p )->post_modified_gmt;
	$auto = wp_get_post_autosave( $p, 1 );
	$tree = $docs->get_doc_or_auto_save( $p, 1 )->get_elements_data();
	$docs->get( $p, false )->save( array( 'elements' => $tree, 'settings' => array( 'post_title' => 'Cruce', 'post_status' => 'publish' ) ) );
	return array( 'puso' => ! is_wp_error( $a ), 'fechas' => array( 'pagina' => $page, 'auto' => $auto ? $auto->post_modified_gmt : '' ), 've' => $say( $tree ), 'final' => $say( json_decode( (string) get_post_meta( $p, '_elementor_data', true ), true ) ) );
}

/** Con ?digi_pw_medir=1, la página se mide sola: en cuántas filas quedan los enlaces del menú y con qué letra. */
add_action(
	'wp_footer',
	function () {
		if ( isset( $_GET['digi_pw_medir'] ) ) {
			echo '<script>addEventListener("load",function(){setTimeout(function(){var l=[].slice.call(document.querySelectorAll(".digi-nav__main .digi-nav__list>li")),t={},a=l[0]&&l[0].querySelector("a"),u=l[0]&&l[0].parentNode;l.forEach(function(e){t[Math.round(e.getBoundingClientRect().top)]=1});document.documentElement.setAttribute("data-digi-pw",JSON.stringify({enlaces:l.length,filas:Object.keys(t).length,letra:a?getComputedStyle(a).fontSize:"",familia:a?getComputedStyle(a).fontFamily:"",se_sale:u?u.scrollWidth>u.clientWidth+1:null,visible:u?u.offsetWidth>0:null,clase_menu:document.querySelectorAll("header .menu, header ul.menu").length}))},300)})</script>';
		}
	},
	99
);

/* ------------------------------------------------------------------ */
/* El chat completo: proponer, tarjeta, sí, deshacer.                   */
/* ------------------------------------------------------------------ */

/** Un código corto que deja rastro cada vez que corre: antes del sí no debe correr nunca. */
add_shortcode( 'digi_pw_rastro', function () { update_option( 'digi_pw_rastro', 1 + (int) get_option( 'digi_pw_rastro', 0 ), false ); return 'corrió'; } );
// Otro complemento que falla después de guardar, sólo mientras se pida.
add_action( 'elementor/document/after_save', function () { if ( ! empty( $GLOBALS['digi_pw_falla'] ) ) { throw new RuntimeException( 'otro complemento falló' ); } }, 99 );

/**
 * Un paso de una conversación por las rutas REST del Asistente (con su permiso, sus nonces y la validación de WordPress) y
 * el modelo simulado por su filtro. `paso`: `pagina` (una página publicada de prueba), `mensaje` (el modelo pide `llamada`;
 * devuelve la tarjeta), `respuesta` (la persona dice sí o no), `mcp` (una herramienta suelta) o `ver`.
 */
function digi_pw_chat( WP_REST_Request $r ) {
	$step = (string) $r->get_param( 'paso' );
	$post = (int) $r->get_param( 'post' );
	if ( $r->get_param( 'como' ) ) {
		$user = get_user_by( 'login', 'sin_html' );
		$id   = $user ? $user->ID : wp_insert_user( array( 'user_login' => 'sin_html', 'user_pass' => wp_generate_password(), 'role' => 'editor', 'display_name' => 'Sin HTML' ) );
		add_filter( 'map_meta_cap', function ( $caps, $cap, $who ) use ( $id ) { return 'unfiltered_html' === $cap && (int) $who === (int) $id ? array( 'do_not_allow' ) : $caps; }, 99, 3 );
		wp_set_current_user( $id );
	}
	$GLOBALS['digi_pw_falla'] = (bool) $r->get_param( 'falla' );
	$out = array();
	if ( 'pagina' === $step ) {
		$w    = function ( $id, $type, $set, $kids = array() ) { return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $set, 'elements' => $kids ); };
		$box  = function ( $id, $kids, $inner = false ) { return array( 'id' => $id, 'elType' => 'container', 'settings' => array(), 'elements' => $kids, 'isInner' => $inner ); };
		$tree = array(
			$box( 'chc0001', array( $w( 'cha0001', 'heading', array( 'title' => 'Uno' ) ), $w( 'chb0001', 'heading', array( 'title' => 'Dos' ) ), $w( 'chl0001', 'icon-list', array( 'icon_list' => array( array( '_id' => 'l1', 'text' => 'Tornillos' ), array( '_id' => 'l2', 'text' => 'Pinturas' ) ) ) ) ) ),
			$box( 'chc0002', array( $w( 'cht0001', 'nested-tabs', array( 'tabs' => array( array( '_id' => 't1', 'tab_title' => 'A' ), array( '_id' => 't2', 'tab_title' => 'B' ) ) ), array( $box( 'chk0001', array( $w( 'chx0001', 'heading', array( 'title' => 'contenido A' ) ) ), true ), $box( 'chk0002', array( $w( 'chy0001', 'heading', array( 'title' => 'contenido B' ) ) ), true ) ) ), $w( 'chh0001', 'html', array( 'html' => '<script>medir()</script>' ) ) ) ),
		);
		$post = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Página del chat', 'post_author' => 1 ) );
		update_post_meta( $post, '_elementor_edit_mode', 'builder' );
		update_post_meta( $post, '_elementor_template_type', 'wp-page' );
		\Elementor\Plugin::$instance->documents->get( $post, false )->save( array( 'elements' => $tree ) );
		delete_option( 'digi_pw_rastro' );
	} elseif ( 'pieles' === $step ) {
		// De cada widget del sitio: leer sus controles de la instancia del tipo, que no tiene datos, y después lo que el constructor le
		// pide a uno de verdad al guardar la página. Ninguno puede reventar.
		$plugin = \Elementor\Plugin::$instance;
		$out    = array( 'mirados' => 0, 'mal' => array() );
		foreach ( $plugin->widgets_manager->get_widget_types() as $name => $type ) {
			try {
				$type->get_controls();
				$one = $plugin->elements_manager->create_element_instance( array( 'id' => 'chz0001', 'elType' => 'widget', 'widgetType' => $name, 'settings' => array(), 'elements' => array() ) );
				if ( $one ) {
					$one->get_style_depends();
					$one->get_script_depends();
					$one->get_settings_for_display();
					++$out['mirados'];
				}
			} catch ( \Throwable $e ) {
				$out['mal'][ $name ] = $e->getMessage();
			}
		}
	} elseif ( 'entradas' === $step ) {
		// Una página con un listado de entradas, con su CSS ya hecho; la deja quien administra.
		$who  = get_current_user_id();
		wp_set_current_user( 1 );
		$post = wp_insert_post( array( 'post_type' => 'page', 'post_status' => (string) $r->get_param( 'estado' ), 'post_title' => 'Con entradas', 'post_author' => 1 ) );
		update_post_meta( $post, '_elementor_edit_mode', 'builder' );
		update_post_meta( $post, '_elementor_template_type', 'wp-page' );
		$w = function ( $id, $type, $own ) { return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $own, 'elements' => array() ); };
		\Elementor\Plugin::$instance->documents->get( $post, false )->save( array( 'elements' => array( array( 'id' => 'chc0001', 'elType' => 'container', 'settings' => array(), 'isInner' => false, 'elements' => array( $w( 'cha0001', 'heading', array( 'title' => 'Uno' ) ), $w( 'chp0001', (string) $r->get_param( 'tipo' ), array( 'classic_posts_per_page' => 2, 'classic_masonry' => 'yes' ) ) ) ) ) ) );
		\Elementor\Core\Files\CSS\Post::create( $post )->update();
		wp_set_current_user( $who );
		sleep( 1 );
	} elseif ( 'mcp' === $step ) {
		$res = wp_get_ability( (string) $r->get_param( 'herramienta' ) )->execute( (array) $r->get_param( 'entrada' ) );
		$out = is_wp_error( $res ) ? array( 'error' => $res->get_error_message() ) : array( 'ok' => $res );
	} elseif ( 'socios' === $step ) {
		// Una pieza sólo para quien inició sesión: ¿la ve un visitante?
		$doc = \Elementor\Plugin::$instance->documents->get_doc_or_auto_save( $post, get_current_user_id() );
		$el  = digi_pw_find( $doc->get_elements_data(), 'cha0001' );
		$me  = get_current_user_id();
		foreach ( array( 'visitante' => 0, 'socio' => 1 ) as $who => $id ) {
			wp_set_current_user( $id );
			ob_start();
			\Elementor\Plugin::$instance->elements_manager->create_element_instance( $el )->print_element();
			$out[ $who ] = false !== strpos( (string) ob_get_clean(), (string) $el['settings']['title'] );
		}
		wp_set_current_user( $me );
	} elseif ( 'editar' === $step ) {
		// Algo que cambia la página sin tocar su diseño, o el diseño por la vía del constructor (otra herramienta).
		if ( $r->get_param( 'titulo' ) ) {
			wp_update_post( array( 'ID' => $post, 'post_title' => (string) $r->get_param( 'titulo' ) ) );
		} else {
			$doc  = \Elementor\Plugin::$instance->documents->get_doc_or_auto_save( $post, get_current_user_id() );
			$tree = json_decode( str_replace( '"Dos"', '"Del constructor"', wp_json_encode( $doc->get_elements_data() ) ), true );
			\Elementor\Core\Utils\Document\Document_Mutator::instance()->save_as_draft( $doc, $tree, true );
		}
	} elseif ( 'cruce' === $step ) {
		$out = digi_pw_race( (string) $r->get_param( 'modo' ) );
	} elseif ( 'vecina' === $step ) {
		// Una pieza de quien administra, junto a la que cambia alguien sin HTML libre.
		$who = get_current_user_id();
		wp_set_current_user( 1 );
		$post = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Con vecina', 'post_author' => 1 ) );
		update_post_meta( $post, '_elementor_edit_mode', 'builder' );
		update_post_meta( $post, '_elementor_template_type', 'wp-page' );
		$pieza = array( 'id' => 'chv0001', 'elType' => 'widget', 'widgetType' => (string) $r->get_param( 'tipo' ), 'settings' => (array) $r->get_param( 'ajustes' ), 'elements' => array() );
		\Elementor\Plugin::$instance->documents->get( $post, false )->save( array( 'elements' => array( array( 'id' => 'chc0001', 'elType' => 'container', 'settings' => array(), 'isInner' => false, 'elements' => array( array( 'id' => 'cha0001', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Uno' ), 'elements' => array() ), $pieza ) ) ) ) );
		$was = digi_pw_find( json_decode( (string) get_post_meta( $post, '_elementor_data', true ), true ), 'chv0001' )['settings'];
		wp_set_current_user( $who );
		sleep( 1 );
		$res = wp_get_ability( 'digitalisimo-ia/page-widgets' )->execute( array( 'action' => 'configure', 'post_id' => $post, 'element_id' => 'cha0001', 'settings' => array( 'title' => 'Otro' ) ) );
		$doc = \Elementor\Plugin::$instance->documents->get_doc_or_auto_save( $post, $who );
		$out = array( 'hecho' => ! is_wp_error( $res ), 'dice' => is_wp_error( $res ) ? $res->get_error_message() : implode( ' ', (array) ( $res['avisos'] ?? array() ) ), 'identica' => digi_pw_find( $doc->get_elements_data(), 'chv0001' )['settings'] === $was );
		$pub = wp_get_ability( 'elementor/publish-document' )->execute( array( 'post_id' => $post ) );
		$now = json_decode( (string) get_post_meta( $post, '_elementor_data', true ), true );
		$out['publicada'] = ! is_wp_error( $pub ) && 'Otro' === ( digi_pw_find( $now, 'cha0001' )['settings']['title'] ?? '' ) && digi_pw_find( $now, 'chv0001' )['settings'] === $was;
	} elseif ( 'mensaje' === $step || 'respuesta' === $step ) {
		$call = (array) $r->get_param( 'llamada' );
		$GLOBALS['digi_pw_guion'] = 'mensaje' === $step ? array( array( 'text' => 'Va.', 'calls' => array( array( 'id' => 'toolu_' . wp_generate_password( 8, false ), 'name' => (string) $call['name'], 'input' => (array) $call['input'] ) ) ), 'Listo.' ) : array( 'Listo.' );
		add_filter( 'digitalisimo_ai_assistant_pre_model', function () { return $GLOBALS['digi_pw_guion'] ? array_shift( $GLOBALS['digi_pw_guion'] ) : 'Listo.'; }, 10, 0 );
		add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
		$route = '';
		foreach ( array_keys( rest_get_server()->get_routes() ) as $path ) {
			if ( preg_match( 'mensaje' === $step ? '#/assistant/message$#' : '#/assistant/confirm$#', $path ) ) {
				$route = $path;
			}
		}
		$req = new WP_REST_Request( 'POST', $route );
		$req->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$req->set_header( 'X-Digitalisimo-Assistant', wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) );
		$req->set_body_params( 'mensaje' === $step ? array( 'message' => 'Hazlo, por favor' ) : array( 'conversation' => (int) $r->get_param( 'conversacion' ), 'action' => (string) $r->get_param( 'accion' ), 'decision' => (string) $r->get_param( 'decision' ), 'explicit' => (string) $r->get_param( 'casilla' ) ) );
		$res  = rest_do_request( $req );
		$data = $res->get_data();
		$out  = array( 'ruta' => $route, 'http' => $res->get_status(), 'crudo' => isset( $data['events'] ) ? null : $data );
		foreach ( (array) ( $data['events'] ?? array() ) as $e ) {
			if ( 'conversation' === ( $e['type'] ?? '' ) ) {
				$out['conversacion'] = $e['id'];
			} elseif ( 'confirm' === ( $e['type'] ?? '' ) ) {
				$out['tarjeta'] = array_intersect_key( $e['action'], array_flip( array( 'id', 'text', 'ack', 'final', 'details' ) ) );
			} elseif ( 'tool' === ( $e['type'] ?? '' ) ) {
				$out['resultado'] = array( 'estado' => $e['message']['status'], 'detalle' => $e['message']['detail'], 'datos' => json_decode( (string) $e['message']['detail'], true ) );
			}
		}
	}
	$GLOBALS['digi_pw_falla'] = false;
	Digitalisimo_AI_Change_Tool::reread_post( $post );
	$draft = \Elementor\Plugin::$instance->documents->get_doc_or_auto_save( $post, get_current_user_id() );
	return $out + array( 'post' => $post, 'arbol' => digi_pw_canon( $draft ? $draft->get_elements_data() : array() ), 'publica' => digi_pw_canon( json_decode( (string) get_post_meta( $post, '_elementor_data', true ), true ) ), 'rastro' => (int) get_option( 'digi_pw_rastro', 0 ), 'editor' => \Closure::bind( function () { return $this->is_edit_mode; }, \Elementor\Plugin::$instance->editor, 'Elementor\Core\Editor\Editor' )(), 'php' => array_values( array_unique( $GLOBALS['digi_pw_errors'] ) ) );
}

/** Todos los ajustes que la herramienta toma por la clave de un servicio, con su control y en cuántos widgets: para verlos a ojo. */
function digi_pw_secrets() {
	$S    = 'Digitalisimo_AI_Widget_Schema';
	$out  = array( 'claves' => array(), 'opciones_tapadas' => array() );
	$look = function ( array $controls, $type ) use ( &$look, &$out, $S ) {
		foreach ( $controls as $key => $c ) {
			$kind = (string) ( $c['type'] ?? '' );
			if ( 'repeater' === $kind ) {
				$look( $S::fields( $c ), $type );
				continue;
			}
			if ( $S::is_secret( $key, $c ) || $S::live_secret( $key, 'https://otro.test/' . str_repeat( 'a1', 20 ), $c ) ) {
				$out['claves'][ $key . ' (' . $kind . ')' ][ $type ] = 1;
			}
			// Nada que se elija de una lista, ni un valor de fábrica, puede contar como clave.
			foreach ( array_merge( array_keys( $S::options( $c ) ), array( $c['default'] ?? '' ) ) as $value ) {
				if ( $S::live_secret( $key, is_scalar( $value ) ? (string) $value : '', $c ) ) {
					$out['opciones_tapadas'][ $key . '=' . $value ] = 1;
				}
			}
		}
	};
	$n = 0;
	foreach ( \Elementor\Plugin::$instance->widgets_manager->get_widget_types() as $type => $widget ) {
		try {
			$look( $S::controls( $widget ), (string) $type );
			++$n;
		} catch ( \Throwable $e ) {
			continue;
		}
	}
	return array( 'widgets' => $n, 'claves' => array_map( 'count', $out['claves'] ), 'opciones_tapadas' => array_keys( $out['opciones_tapadas'] ) );
}

/**
 * Cada texto que Widget_Schema::painted() da por «pinta HTML», pintado con «<» y «&» tal cual y como los deja la limpieza de
 * WordPress: tiene que salir lo mismo. Si un widget lo usa como dato (un código QR), aquí se nota.
 */
function digi_pw_painted( WP_REST_Request $r ) {
	$S    = 'Digitalisimo_AI_Widget_Schema';
	$raw  = 'Zqx <b>uno</b> & dos < tres';
	$out  = array( 'casos' => 0, 'claves' => array(), 'distintos' => array(), 'no_salen' => array() );
	$draw = function ( $type, $settings ) {
		ob_start();
		try {
			\Elementor\Plugin::$instance->elements_manager->create_element_instance( array( 'id' => 'pwp0001', 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => array() ) )->print_element();
		} catch ( \Throwable $e ) {
			echo 'reventó';
		}
		$html = html_entity_decode( html_entity_decode( (string) ob_get_clean(), ENT_QUOTES | ENT_HTML5 ), ENT_QUOTES | ENT_HTML5 );
		return preg_replace( '/[a-f0-9]{7,}|\d{3,}/', '#', $html );
	};
	add_filter( 'pre_http_request', function () { return new WP_Error( 'x', 'sin red' ); } );
	$types = array_slice( \Elementor\Plugin::$instance->widgets_manager->get_widget_types(), (int) $r->get_param( 'desde' ), (int) $r->get_param( 'cuantos' ), true );
	foreach ( $types as $type => $widget ) {
		if ( method_exists( $widget, 'get_atomic_controls' ) || in_array( $type, array( 'shortcode', 'wp-widget-rss' ), true ) ) {
			continue;
		}
		try {
			$controls = $S::controls( $widget );
		} catch ( \Throwable $e ) {
			continue;
		}
		$cases = array();
		foreach ( $S::painted( $controls, $type ) as $key => $what ) {
			foreach ( true === $what ? array( '' => true ) : $what as $field => $x ) {
				$cases[ $key . ( '' === $field ? '' : '.' . $field ) ] = function ( $value ) use ( $key, $field, $controls ) {
					if ( '' === $field ) {
						return array( $key => $value );
					}
					$items = is_array( $controls[ $key ]['default'] ?? null ) && $controls[ $key ]['default'] ? array_values( $controls[ $key ]['default'] ) : array( array() );
					$items[0] = array( '_id' => 'pwi0001', $field => $value ) + $items[0];
					return array( $key => $items );
				};
			}
		}
		foreach ( $cases as $name => $make ) {
			$one  = $draw( $type, $make( $raw ) );
			$name = preg_replace( '/^.*\./', '', $name );
			++$out['casos'];
			$out['claves'][ $name ] = ( $out['claves'][ $name ] ?? 0 ) + 1;
			if ( false === strpos( $one, 'Zqx' ) ) {
				$out['no_salen'][ $name ][] = $type;
			} elseif ( $one !== $draw( $type, $make( wp_kses_post( $raw ) ) ) && $one === $draw( $type, $make( $raw ) ) ) {
				$out['distintos'][] = $type . ': ' . $name;
			}
		}
	}
	return $out + array( 'vistos' => count( $types ) );
}

// Otro ensayo sobre el mismo sitio (MAS en ia-page-widgets.sh).
if ( is_readable( '/digi-pw/mas.php' ) ) {
	require '/digi-pw/mas.php';
}
