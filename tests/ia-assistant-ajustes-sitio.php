<?php
/**
 * IA Tools · el Asistente cambia los ajustes generales del sitio (pedido del dueño del 2026-12-04). En un sitio de noticias el
 * Asistente creó y publicó una «Portada nueva» y contestó «No puedo cambiar desde aquí cuál página abre el sitio… entra
 * a Ajustes > Lectura, elige Una página estática…»: no había herramienta para eso y las instrucciones decían «sólo si de
 * verdad no tienes una herramienta, dile dónde hacerlo». Sin WordPress y con el modelo simulado:
 *   A1  la herramienta se ofrece al modelo, el MCP del sitio la ofrece y las instrucciones la nombran (sin mandar a Ajustes);
 *   A2  el caso real: la portada pasa a una página por su título; la tarjeta lo dice en llano («La página principal de
 *       noticias-ejemplo.com va a ser «Portada nueva» (antes: «Inicio»).»), sin nombres internos; nada cambia antes de «Sí»;
 *   A3  volver a las últimas entradas;
 *   A4  deshacer: devuelve el valor exacto de antes (también el tipo), no repite un deshacer y no pisa un cambio posterior;
 *   A5  sin permiso (quien no administra el sitio): sin tarjeta, motivo «permiso», nada cambia;
 *   A6  un ajuste fuera de la lista cerrada se rechaza sin tocar nada;
 *   A7  un título que coincide con varias páginas pregunta cuál; con la que elige (get + page_id), sí;
 *   A8  una página en borrador: la tarjeta dice que la publica y la pone; al confirmar se publica; deshacer la regresa a
 *       borrador con la portada de antes; una privada se hace pública con aviso y vuelve a privada al deshacer; en la
 *       papelera no se acepta; si la portada de antes ya está en la papelera, deshacer no la vuelve a poner; «home page»
 *       sin decir cuál revisa la portada guardada igual (borrador: la publica; papelera: no; ya no existe: pregunta);
 *       con título de la página de entradas, gana el título aunque llegue posts_page_id 0; el resultado dice qué página
 *       publicó (título y estado de antes) o que ya estaba publicada y deshacer no la regresa a borrador (caso real de
 *       IA Tools 1.0.105), y el de deshacer cuál regresó; si WordPress no la deja regresar, deshacer no dice «ok», no
 *       cambia nada y se puede repetir;
 *   A9  el nombre del sitio y la descripción corta;
 *   A10 una zona horaria que no existe se rechaza; una ciudad válida, en llano;
 *   A11 ocultar el sitio a los buscadores lleva aviso fuerte y casilla (el servidor la exige);
 *   A12 la forma de las direcciones, con casilla; las reglas NO se regeneran en la misma petición (por REST faltan las de
 *       categorías y tipos propios): queda la marca y la siguiente petición las regenera con .htaccess; sin reescritura en
 *       el servidor va con /index.php; .htaccess que no se puede escribir se dice en llano; una forma a medida válida
 *       (/%category%/%postname%/) sí, una inválida o que empieza con una carpeta de WordPress (wp-json…) no; en un
 *       subsitio de una red no se avisa de .htaccess; deshacer la regresa;
 *   A13 get sólo lee, sin tarjeta.
 * Falla con el código de main 7e858ea4 (IA Tools 1.0.92). Uso: php tests/ia-assistant-ajustes-sitio.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '' ) as $part ) {
	require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
}
// Con el código anterior la clase no existe: la prueba sigue hasta sus comprobaciones, que fallan.
$settings_file = dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-site-settings.php';
if ( file_exists( $settings_file ) ) {
	require $settings_file;
}
function rest_get_authenticated_app_password() { return null; }
function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); return true; }
function flush_rewrite_rules( $hard = true ) { $GLOBALS['flushed'][] = $hard; }
function got_url_rewrite() { return $GLOBALS['url_rewrite'] ?? true; }
function got_mod_rewrite() { return ! empty( $GLOBALS['mod_rewrite'] ); }
function get_home_path() { return $GLOBALS['home_path'] ?? __DIR__ . '/'; }
// Como el núcleo: una programada cuya fecha ya llegó (o falta menos de un minuto) queda publicada. Para las fallas:
// fail_update_post (true o [id]) no guarda; fail_publish [id] no deja publicarla; fail_after_write [id => estado] guarda
// ese estado y falla después (como una plantilla inválida); keep_status [id] guarda sin cambiarle el estado (un filtro).
function wp_update_post( $data, $err = false ) {
	$id   = (int) $data['ID'];
	$fail = $GLOBALS['fail_update_post'] ?? false;
	if ( true === $fail || ( is_array( $fail ) && in_array( $id, $fail, true ) ) || ( 'publish' === ( $data['post_status'] ?? '' ) && in_array( $id, $GLOBALS['fail_publish'] ?? array(), true ) ) ) {
		return $err ? new WP_Error( 'db_update_error', 'No se pudo.' ) : 0;
	}
	if ( in_array( $id, $GLOBALS['keep_status'] ?? array(), true ) ) {
		unset( $data['post_status'] );
	}
	if ( 'future' === ( $data['post_status'] ?? '' ) ) {
		$post = $GLOBALS['posts'][ $id ];
		$gmt  = (string) ( $data['post_date_gmt'] ?? ( $post->post_date_gmt ?? $post->post_date ) );
		if ( strtotime( $gmt . ' UTC' ) - time() < MINUTE_IN_SECONDS ) {
			$data['post_status'] = 'publish';
		}
	}
	foreach ( $data as $k => $v ) if ( 'ID' !== $k ) $GLOBALS['posts'][ $id ]->$k = $v;
	$GLOBALS['updated_posts'][] = $data;
	$later = $GLOBALS['fail_after_write'][ $id ] ?? null;
	if ( null !== $later && $later === ( $data['post_status'] ?? null ) ) {
		return $err ? new WP_Error( 'invalid_page_template', 'Plantilla inválida.' ) : 0;
	}
	return $id;
}
function is_main_site() { return $GLOBALS['main_site'] ?? true; }
function is_subdomain_install() { return true; }
function wp_publish_post( $id ) { $GLOBALS['posts'][ (int) $id ]->post_status = 'publish'; }
// Como el núcleo: el nombre y la descripción se guardan con esc_html (sin volver a codificar «&amp;»); los números, absint.
function sanitize_option( $o, $v ) { if ( in_array( $o, array( 'blogname', 'blogdescription' ), true ) ) return htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8', false ); if ( in_array( $o, array( 'page_on_front', 'page_for_posts', 'posts_per_page', 'start_of_week' ), true ) ) return abs( (int) $v ); return $v; }
function get_edit_post_link( $id, $ctx = 'display' ) { return 'https://noticias-ejemplo.com/wp-admin/post.php?post=' . (int) $id . '&action=edit'; }

$GLOBALS['home_url'] = 'https://www.noticias-ejemplo.com';
$GLOBALS['users']    = array(
	1 => array( 'name' => 'Ana Admin', 'login' => 'ana', 'caps' => array( 'edit_posts', 'edit_others_posts', 'manage_options', 'publish_pages', 'read' ) ),
	2 => array( 'name' => 'Eli Editora', 'login' => 'eli', 'caps' => array( 'edit_posts', 'edit_others_posts', 'read' ) ),
);
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
Digitalisimo_AI_Assistant_Ability::register();
$GLOBALS['script'] = array();
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['model_calls'][] = $request; return $GLOBALS['script'] ? array_shift( $GLOBALS['script'] ) : 'Listo.'; } );

$desk   = new ReflectionProperty( 'Digitalisimo_AI_Assistant_Context', 'desk' );
if ( PHP_VERSION_ID < 80100 ) $desk->setAccessible( true );
$req    = function ( array $params = array() ) { return new WP_REST_Request( $params, array( 'X-Digitalisimo-Assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) ); };
$route  = function ( $callback, WP_REST_Request $request ) use ( $desk ) {
	$desk->setValue( null, 0 );
	$allowed = Digitalisimo_AI_Assistant::permission( $request );
	return true === $allowed ? call_user_func( array( 'Digitalisimo_AI_Assistant', $callback ), $request ) : $allowed;
};
$events = function ( $response ) { check( $response instanceof WP_REST_Response, 'La ruta responde con eventos: ' . ( is_wp_error( $response ) ? $response->get_error_message() : gettype( $response ) ) ); return $response->data['events']; };
$of     = function ( $events, $type ) { return array_values( array_filter( $events, function ( $e ) use ( $type ) { return $e['type'] === $type; } ) ); };
$n      = 0;
$call   = function ( array $input ) use ( &$n ) { return array( 'id' => 'toolu_' . ( ++$n ), 'name' => 'digitalisimo-ia-site-settings', 'input' => $input ); };
$say    = function ( array $calls, $text = 'Va.' ) { $GLOBALS['script'] = array( array( 'text' => $text, 'calls' => $calls ), 'Listo.' ); };
$sent   = function () { $last = end( $GLOBALS['model_calls'] )['messages']; foreach ( array_reverse( $last ) as $m ) if ( 'tool' === $m['role'] ) return json_decode( $m['content'], true ); return null; };
$opt    = function ( $k ) { return $GLOBALS['options'][ $k ] ?? null; };
// Una tarjeta y su confirmación, en un mensaje nuevo.
$propose = function ( array $input, $message ) use ( $say, $call, $events, $route, $req, $of ) {
	$GLOBALS['executed'] = array();
	$say( array( $call( $input ) ) );
	$ev = $events( $route( 'rest_message', $req( array( 'message' => $message ) ) ) );
	return array( 'ev' => $ev, 'conv' => $ev[0]['id'] ?? 0, 'card' => $of( $ev, 'confirm' ), 'tool' => $of( $ev, 'tool' ) );
};
$approve = function ( array $p, $explicit = false ) use ( $events, $route, $req, $of ) {
	$GLOBALS['script'] = array( 'Listo.' );
	$params = array( 'conversation' => $p['conv'], 'action' => $p['card'][0]['action']['id'] ?? '', 'decision' => 'approve' );
	if ( $explicit ) $params['explicit'] = true;
	$res = $route( 'rest_confirm', $req( $params ) );
	return $res instanceof WP_REST_Response ? $of( $res->data['events'], 'tool' ) : $res;
};
// Lo que la tarjeta no puede decir: nombres internos ni palabras en inglés.
$plain  = function ( $text ) { return ! preg_match( '/\b(show_on_front|page_on_front|page_for_posts|blogname|blogdescription|blog_public|timezone|permalink|option|update|undo|posts|page|ID|front)\b/i', (string) $text ); };

/* ---------------- El sitio: páginas y ajustes de antes ---------------- */
$inicio  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inicio', 'post_date' => '2026-01-10 10:00:00', 'post_author' => 1 ) );
$portada = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Portada nueva', 'post_date' => '2026-12-04 09:00:00', 'post_author' => 1 ) );
$prueba  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Portada de prueba', 'post_date' => '2026-12-04 09:30:00', 'post_author' => 1 ) );
$noticias = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Noticias', 'post_date' => '2026-02-01 10:00:00', 'post_author' => 1 ) );
$contacto1 = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Contacto', 'post_date' => '2026-03-01 10:00:00', 'post_author' => 1 ) );
$contacto2 = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Contacto', 'post_date' => '2026-11-20 10:00:00', 'post_author' => 1 ) );
wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Portada nueva del torneo', 'post_author' => 1 ) );
$GLOBALS['options'] += array(
	'show_on_front'       => 'page',
	'page_on_front'       => (string) $inicio, // Como lo guarda WordPress: texto.
	'page_for_posts'      => '0',
	'posts_per_page'      => '10',
	'blogname'            => 'Diario Ejemplo',
	'blogdescription'     => 'Noticias del deporte',
	'timezone_string'     => 'America/Monterrey',
	'date_format'         => 'd/m/Y',
	'time_format'         => 'H:i',
	'start_of_week'       => '1',
	'blog_public'         => '1',
	'permalink_structure' => '/%postname%/',
	'siteurl'             => 'https://www.noticias-ejemplo.com',
	'users_can_register'  => '0',
);
$GLOBALS['user'] = 1;

/* ---------------- A1: se ofrece, el MCP la ofrece y las instrucciones la nombran ---------------- */
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
check( isset( $catalog['digitalisimo-ia/site-settings'] ) && isset( Digitalisimo_AI_Assistant_Tools::offered( $catalog )['digitalisimo-ia/site-settings'] ), 'A1: la herramienta de los ajustes del sitio está en el catálogo y se le ofrece al modelo' );
check( in_array( 'digitalisimo-ia/site-settings', Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'A1: el servidor MCP del sitio la ofrece' );
$sys = Digitalisimo_AI_Assistant::system_prompt();
check( false !== strpos( $sys, 'digitalisimo-ia/site-settings' ) && false !== strpos( $sys, 'portada' ) && false !== strpos( $sys, 'Nunca digas «no puedo cambiar desde aquí»' ), 'A1: las instrucciones dicen que sí puede cambiar la página principal y que no diga «no puedo»' );
check( false !== strpos( $sys, 'ofrece otra forma' ), 'A1: sin herramienta, lo dice y ofrece hacerlo de otra forma' );

/* ---------------- A2: el caso real ---------------- */
$p    = $propose( array( 'action' => 'update', 'front_page' => 'Portada nueva' ), 'pon la Portada nueva como página principal' );
check( 1 === count( $p['card'] ) && 'write' === ( $p['card'][0]['action']['kind'] ?? '' ) && 'digitalisimo-ia/site-settings' === ( $p['card'][0]['action']['ability'] ?? '' ), 'A2: el cambio va a la tarjeta: ' . json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) );
$text = $p['card'][0]['action']['text'] ?? '';
check( 'La página principal de noticias-ejemplo.com va a ser «Portada nueva» (antes: «Inicio»).' === $text, 'A2: la tarjeta lo dice en llano: ' . $text );
check( $plain( $text ) && true === ( $p['card'][0]['action']['undo'] ?? null ) && false === ( $p['card'][0]['action']['ack'] ?? null ), 'A2: sin nombres internos, «puedes deshacerlo» y sin casilla: ' . $text );
check( (string) $inicio === $opt( 'page_on_front' ) && array() === $GLOBALS['executed'], 'A2: antes de «Sí» no cambia nada' );
$tool = $approve( $p );
check( 'ok' === ( $tool[0]['message']['status'] ?? '' ), 'A2: al confirmar se aplica: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
check( 'page' === $opt( 'show_on_front' ) && (string) $portada === (string) $opt( 'page_on_front' ), 'A2: la página principal es «Portada nueva»' );
$first = $sent()['datos']['change_id'] ?? '';
// Caso real (IA Tools 1.0.105): la página ya estaba publicada; el resultado lo dice, y que deshacer no la regresa a borrador.
$pages = $sent()['datos']['paginas'] ?? array();
check( 1 === count( $pages ) && $portada === ( $pages[0]['page_id'] ?? 0 ) && 'Portada nueva' === ( $pages[0]['titulo'] ?? '' ) && 'publicada' === ( $pages[0]['estado'] ?? '' ) && false === ( $pages[0]['publicada_por_este_cambio'] ?? null ) && false !== strpos( (string) ( $pages[0]['nota'] ?? '' ), 'ya estaba publicada' ) && false !== strpos( (string) ( $pages[0]['nota'] ?? '' ), 'deshacer no la regresa a borrador' ), 'A2: el resultado dice que la página ya estaba publicada y que deshacer no la regresa a borrador: ' . json_encode( $sent(), JSON_UNESCAPED_UNICODE ) );
check( '' !== $first, 'A2: el resultado trae con qué deshacerlo: ' . json_encode( $sent(), JSON_UNESCAPED_UNICODE ) );
$log = get_option( Digitalisimo_AI_Assistant_Tools::LOG );
check( is_array( $log ) && 'digitalisimo-ia/site-settings' === end( $log )['ability'] && 'ok' === end( $log )['result'], 'A2: queda en la bitácora del Asistente' );

/* ---------------- A3: volver a las últimas entradas ---------------- */
$p    = $propose( array( 'action' => 'update', 'home' => 'posts' ), 'que el inicio muestre las últimas noticias' );
$text = $p['card'][0]['action']['text'] ?? '';
check( 'La página principal de noticias-ejemplo.com va a mostrar tus últimas entradas (antes: «Portada nueva»).' === $text, 'A3: la tarjeta: ' . $text . json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) );
$approve( $p );
check( 'posts' === $opt( 'show_on_front' ) && (string) $portada === (string) $opt( 'page_on_front' ), 'A3: muestra las últimas entradas (la página elegida queda guardada, como en el escritorio)' );

/* ---------------- A4: deshacer ---------------- */
$p    = $propose( array( 'action' => 'undo' ), 'mejor como estaba' );
$text = $p['card'][0]['action']['text'] ?? '';
check( 1 === count( $p['card'] ) && false !== strpos( $text, 'como estaban' ) && false !== strpos( $text, 'va a ser «Portada nueva» (antes: tus últimas entradas)' ) && $plain( $text ), 'A4: deshacer pide confirmación y lo dice en llano: ' . $text . json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) );
check( 'posts' === $opt( 'show_on_front' ), 'A4: antes de «Sí» no se deshace' );
$approve( $p );
check( 'page' === $opt( 'show_on_front' ) && (string) $portada === (string) $opt( 'page_on_front' ), 'A4: deshecho el último cambio, vuelve «Portada nueva»' );
$p = $propose( array( 'action' => 'undo', 'change_id' => $first ), 'deja la portada de antes' );
check( false !== strpos( $p['card'][0]['action']['text'] ?? '', '«Inicio» (antes: «Portada nueva»)' ), 'A4: deshacer el primero: ' . ( $p['card'][0]['action']['text'] ?? json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) ) );
$approve( $p );
check( (string) $inicio === $opt( 'page_on_front' ) && 'page' === $opt( 'show_on_front' ), 'A4: el valor exacto de antes, también su tipo (texto): ' . var_export( $opt( 'page_on_front' ), true ) );
$p = $propose( array( 'action' => 'undo', 'change_id' => $first ), 'deshazlo otra vez' );
check( ! $p['card'] && array() === $GLOBALS['executed'] && false !== strpos( (string) ( $p['tool'][0]['message']['detail'] ?? '' ), 'ya se deshizo' ), 'A4: un cambio ya deshecho no se vuelve a deshacer: ' . json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) );
// Si alguien lo cambió después, no se pisa.
$p = $propose( array( 'action' => 'update', 'posts_per_page' => 12 ), 'que salgan 12 noticias por página' );
check( 'En cada página de entradas se van a ver 12 (antes: 10).' === ( $p['card'][0]['action']['text'] ?? '' ), 'A4: entradas por página: ' . ( $p['card'][0]['action']['text'] ?? '' ) );
$approve( $p );
check( '12' === $opt( 'posts_per_page' ), 'A4: quedan 12 por página' );
$GLOBALS['options']['posts_per_page'] = '15'; // Alguien lo cambió en el escritorio.
$p = $propose( array( 'action' => 'undo' ), 'deshaz lo último' );
check( ! $p['card'] && array() === $GLOBALS['executed'] && false !== strpos( (string) ( $p['tool'][0]['message']['detail'] ?? '' ), 'cambió' ) && '15' === $opt( 'posts_per_page' ), 'A4: si alguien lo cambió después, no se deshace y lo dice: ' . json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) );
$GLOBALS['options']['posts_per_page'] = '10';

/* ---------------- A5: sin permiso ---------------- */
$GLOBALS['user'] = 2; // Eli Editora: edita entradas, no administra el sitio.
$p = $propose( array( 'action' => 'update', 'front_page' => 'Portada nueva' ), 'pon la Portada nueva como principal' );
check( ! $p['card'] && array() === $GLOBALS['executed'] && 'denied' === ( $p['tool'][0]['message']['status'] ?? '' ) && 'permiso' === ( $sent()['motivo'] ?? '' ), 'A5: sin administrar el sitio, ni tarjeta ni ejecución (motivo «permiso»): ' . json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) );
check( (string) $inicio === $opt( 'page_on_front' ), 'A5: la página principal sigue igual' );
$ab = wp_get_ability( 'digitalisimo-ia/site-settings' );
$r  = $ab ? $ab->execute( array( 'action' => 'get' ) ) : null;
check( is_wp_error( $r ), 'A5: tampoco puede leerlos por el MCP' );
$GLOBALS['user'] = 1;

/* ---------------- A6: un ajuste fuera de la lista ---------------- */
foreach ( array( array( 'siteurl' => 'https://malo.test' ), array( 'users_can_register' => '1' ), array( 'option' => 'siteurl', 'value' => 'https://malo.test' ) ) as $odd ) {
	$p = $propose( array( 'action' => 'update' ) + $odd, 'cambia eso' );
	check( ! $p['card'] && array() === $GLOBALS['executed'] && 'error' === ( $p['tool'][0]['message']['status'] ?? '' ), 'A6: fuera de la lista, sin tarjeta: ' . json_encode( $odd ) . json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) );
	$r = $ab ? $ab->execute( array( 'action' => 'update' ) + $odd ) : null;
	check( is_wp_error( $r ), 'A6: y tampoco por el MCP: ' . json_encode( $odd ) );
}
check( 'https://www.noticias-ejemplo.com' === $opt( 'siteurl' ) && '0' === $opt( 'users_can_register' ), 'A6: nada fuera de la lista cambió' );
// Aunque la mezcle con uno válido, no se aplica nada.
$r = $ab ? $ab->execute( array( 'action' => 'update', 'site_title' => 'Otro', 'siteurl' => 'https://malo.test' ) ) : null;
check( is_wp_error( $r ) && 'Diario Ejemplo' === $opt( 'blogname' ), 'A6: mezclado con uno válido, tampoco se aplica nada' );

/* ---------------- A7: un título con varias páginas ---------------- */
$p      = $propose( array( 'action' => 'update', 'front_page' => 'contacto' ), 'pon contacto de inicio' );
$detail = (string) ( $p['tool'][0]['message']['detail'] ?? '' );
check( ! $p['card'] && array() === $GLOBALS['executed'] && 'error' === ( $p['tool'][0]['message']['status'] ?? '' ), 'A7: con dos «Contacto» no hay tarjeta ni cambio: ' . json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) );
check( false !== strpos( $detail, 'publicada' ) && false !== strpos( $detail, 'en borrador' ) && false !== strpos( $detail, 'cuál' ) && ! preg_match( '/\b' . $contacto1 . '\b/', $detail ), 'A7: dice cuáles coinciden, en llano y sin números de página, para preguntar cuál: ' . $detail );
$r = $ab ? $ab->execute( array( 'action' => 'get', 'page' => 'Contacto' ) ) : null;
check( is_array( $r ) && 2 === count( $r['paginas'] ?? array() ) && in_array( $contacto1, array_column( $r['paginas'], 'page_id' ), true ), 'A7: get con el título trae las dos con su número, para el modelo: ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );
$p = $propose( array( 'action' => 'update', 'front_page_id' => $contacto1 ), 'la publicada' );
check( 'La página principal de noticias-ejemplo.com va a ser «Contacto» (antes: «Inicio»).' === ( $p['card'][0]['action']['text'] ?? '' ), 'A7: con la que eligió, la tarjeta: ' . ( $p['card'][0]['action']['text'] ?? json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) ) );
// La misma página para la portada y para las entradas, no.
$p = $propose( array( 'action' => 'update', 'posts_page' => 'Inicio' ), 'las noticias en Inicio' );
check( ! $p['card'] && false !== strpos( (string) ( $p['tool'][0]['message']['detail'] ?? '' ), 'no pueden ser la misma' ), 'A7: la principal y la de entradas no pueden ser la misma: ' . json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) );

/* ---------------- A8: una página en borrador, privada o en la papelera ---------------- */
$p    = $propose( array( 'action' => 'update', 'front_page' => 'Portada de prueba' ), 'pon la portada de prueba' );
$text = $p['card'][0]['action']['text'] ?? '';
check( '«Portada de prueba» está en borrador: la voy a publicar y poner como página principal de noticias-ejemplo.com (antes: «Inicio»).' === $text && $plain( $text ) && false === ( $p['card'][0]['action']['ack'] ?? null ), 'A8: la tarjeta dice que la publica y la pone: ' . ( '' !== $text ? $text : json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) ) );
check( 'draft' === $GLOBALS['posts'][ $prueba ]->post_status && (string) $inicio === $opt( 'page_on_front' ), 'A8: antes de «Sí» sigue en borrador y la portada igual' );
$approve( $p );
check( 'publish' === $GLOBALS['posts'][ $prueba ]->post_status && (string) $prueba === (string) $opt( 'page_on_front' ), 'A8: al confirmar se publica y queda como página principal' );
$pages = $sent()['datos']['paginas'] ?? array();
check( 1 === count( $pages ) && $prueba === ( $pages[0]['page_id'] ?? 0 ) && 'Portada de prueba' === ( $pages[0]['titulo'] ?? '' ) && 'publicada' === ( $pages[0]['estado'] ?? '' ) && 'en borrador' === ( $pages[0]['antes'] ?? '' ) && true === ( $pages[0]['publicada_por_este_cambio'] ?? null ) && false !== strpos( (string) ( $pages[0]['nota'] ?? '' ), 'vuelve a borrador' ), 'A8: el resultado dice qué página publicó, su título y cómo estaba: ' . json_encode( $sent(), JSON_UNESCAPED_UNICODE ) );
$p    = $propose( array( 'action' => 'undo' ), 'mejor no' );
$text = $p['card'][0]['action']['text'] ?? '';
check( false !== strpos( $text, '«Portada de prueba» va a volver a borrador.' ) && false !== strpos( $text, '«Inicio» (antes: «Portada de prueba»)' ), 'A8: deshacer lo dice: ' . ( '' !== $text ? $text : json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) ) );
$approve( $p );
check( 'draft' === $GLOBALS['posts'][ $prueba ]->post_status && (string) $inicio === $opt( 'page_on_front' ), 'A8: deshacer la regresa a borrador y restaura la portada de antes' );
$pages = $sent()['datos']['paginas'] ?? array();
check( 1 === count( $pages ) && $prueba === ( $pages[0]['page_id'] ?? 0 ) && 'en borrador' === ( $pages[0]['estado'] ?? '' ) && 'publicada' === ( $pages[0]['antes'] ?? '' ), 'A8: el resultado de deshacer dice qué página regresó y cómo quedó: ' . json_encode( $sent(), JSON_UNESCAPED_UNICODE ) );
// Si WordPress no la deja regresar a borrador, deshacer no se da por hecho: lo dice, no cambia nada y se puede repetir.
$p = $propose( array( 'action' => 'update', 'front_page_id' => $contacto2 ), 'pon el contacto nuevo de portada' );
$approve( $p );
check( 'publish' === $GLOBALS['posts'][ $contacto2 ]->post_status && (string) $contacto2 === (string) $opt( 'page_on_front' ), 'A8: el «Contacto» en borrador se publica como principal' );
$p = $propose( array( 'action' => 'undo' ), 'mejor no' );
$GLOBALS['fail_update_post'] = true;
$tool = $approve( $p );
$GLOBALS['fail_update_post'] = false;
$detail = (string) ( $tool[0]['message']['detail'] ?? '' );
check( 'ok' !== ( $tool[0]['message']['status'] ?? '' ) && false !== strpos( $detail, 'No pude regresar «Contacto» a borrador' ) && false !== strpos( $detail, 'No cambié nada' ), 'A8: si no la puede regresar a borrador, lo dice claro (no «ok»): ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
check( 'publish' === $GLOBALS['posts'][ $contacto2 ]->post_status && (string) $contacto2 === (string) $opt( 'page_on_front' ), 'A8: y no cambia nada a medias (la portada sigue siendo esa página)' );
$approve( $propose( array( 'action' => 'undo' ), 'inténtalo otra vez' ) );
check( 'draft' === $GLOBALS['posts'][ $contacto2 ]->post_status && (string) $inicio === $opt( 'page_on_front' ), 'A8: el cambio no quedó como deshecho: al repetir, se deshace' );
// Revisión de 4c5b7339. Una falla que se revirtió entera es «no se hizo» (estado error, no «desconocido»).
$st     = function ( $id ) { return $GLOBALS['posts'][ $id ]->post_status; };
$page   = function ( $title, $status = 'draft', $date = '2026-12-01 10:00:00', $gmt = null ) { return wp_insert_post( array( 'post_type' => 'page', 'post_status' => $status, 'post_title' => $title, 'post_date' => $date, 'post_date_gmt' => $gmt ?? ( 'draft' === $status ? '0000-00-00 00:00:00' : $date ), 'post_author' => 1 ) ); };
$result = function ( $tool ) { return array( (string) ( $tool[0]['message']['status'] ?? '' ), (string) ( $tool[0]['message']['detail'] ?? '' ) ); };
// Un filtro la mantiene publicada aunque WordPress diga que guardó: deshacer no da «ok» y deja todo como estaba.
$filt = $page( 'Portada filtrada con un título muy largo que no cabe completo en lo que el Asistente le dice a la persona en el chat' );
$approve( $propose( array( 'action' => 'update', 'front_page_id' => $filt ), 'ponla de portada' ) );
$pages = $sent()['datos']['paginas'] ?? array();
check( 'publish' === $st( $filt ) && isset( $pages[0]['titulo'] ) && mb_strlen( $pages[0]['titulo'] ) <= 81 && 0 === strpos( $pages[0]['titulo'], 'Portada filtrada' ), 'A8: un título largo va recortado en paginas: ' . json_encode( $pages, JSON_UNESCAPED_UNICODE ) );
$p = $propose( array( 'action' => 'undo' ), 'mejor no' );
$GLOBALS['keep_status'] = array( $filt );
list( $status, $detail ) = $result( $approve( $p ) );
$GLOBALS['keep_status'] = array();
check( 'error' === $status && false !== strpos( $detail, 'No pude regresar «Portada filtrada' ) && false !== strpos( $detail, 'No cambié nada' ) && false !== strpos( $detail, 'la página principal es «Portada filtrada' ), 'A8: un filtro la deja publicada: deshacer no da «ok», lo dice y queda «no se hizo»: ' . $status . ' ' . $detail );
check( 'publish' === $st( $filt ) && (string) $filt === (string) $opt( 'page_on_front' ), 'A8: y la portada vuelve a ser esa página publicada (nunca apunta a un borrador)' );
$approve( $propose( array( 'action' => 'undo' ), 'otra vez' ) );
check( 'draft' === $st( $filt ) && (string) $inicio === $opt( 'page_on_front' ), 'A8: sin el filtro, se deshace' );
// Guardó el borrador y falló después (como una plantilla inválida): se regresa también esa página.
$saved = $page( 'Portada guardada' );
$approve( $propose( array( 'action' => 'update', 'front_page_id' => $saved ), 'ponla de portada' ) );
$p = $propose( array( 'action' => 'undo' ), 'mejor no' );
$GLOBALS['fail_after_write'] = array( $saved => 'draft' );
list( $status, $detail ) = $result( $approve( $p ) );
$GLOBALS['fail_after_write'] = array();
check( 'error' === $status && false !== strpos( $detail, 'No cambié nada' ) && 'publish' === $st( $saved ) && (string) $saved === (string) $opt( 'page_on_front' ), 'A8: guardó en borrador y falló después: vuelve a publicada con la portada nueva, «no se hizo»: ' . $status . ' ' . $detail . ' ' . $st( $saved ) );
$approve( $propose( array( 'action' => 'undo' ), 'otra vez' ) );
check( 'draft' === $st( $saved ) && (string) $inicio === $opt( 'page_on_front' ), 'A8: al repetir, se deshace' );
// Dos páginas; falla la segunda: la primera vuelve a publicada y los ajustes a los nuevos.
$verano = $page( 'Inicio de verano' );
$notas  = $page( 'Noticias de verano' );
$both   = array( 'action' => 'update', 'front_page_id' => $verano, 'posts_page_id' => $notas );
$approve( $propose( $both, 'pon las dos de verano' ) );
check( 'publish' === $st( $verano ) && 'publish' === $st( $notas ) && (string) $verano === (string) $opt( 'page_on_front' ) && (string) $notas === (string) $opt( 'page_for_posts' ), 'A8: las dos de verano publicadas, principal y de entradas' );
$p = $propose( array( 'action' => 'undo' ), 'mejor no' );
$GLOBALS['fail_update_post'] = array( $notas );
list( $status, $detail ) = $result( $approve( $p ) );
$GLOBALS['fail_update_post'] = false;
check( 'error' === $status && false !== strpos( $detail, 'No pude regresar «Noticias de verano» a borrador' ) && false !== strpos( $detail, 'No cambié nada' ), 'A8: falla la segunda página: lo dice, «no se hizo»: ' . $status . ' ' . $detail );
check( 'publish' === $st( $verano ) && 'publish' === $st( $notas ) && (string) $verano === (string) $opt( 'page_on_front' ) && (string) $notas === (string) $opt( 'page_for_posts' ), 'A8: la primera vuelve a publicada y los ajustes a los nuevos: ' . $st( $verano ) . ' ' . $opt( 'page_on_front' ) . ' ' . $opt( 'page_for_posts' ) );
$approve( $propose( array( 'action' => 'undo' ), 'otra vez' ) );
check( 'draft' === $st( $verano ) && 'draft' === $st( $notas ) && (string) $inicio === $opt( 'page_on_front' ) && '0' === (string) $opt( 'page_for_posts' ), 'A8: al repetir, se deshacen las dos' );
// Y si la reversión también falla: no dice «no cambié nada», dice qué quedó en qué estado y a qué apunta la portada.
$approve( $propose( $both, 'pon las dos de verano otra vez' ) );
$p = $propose( array( 'action' => 'undo' ), 'mejor no' );
$GLOBALS['fail_update_post'] = array( $notas );
$GLOBALS['fail_publish']     = array( $verano );
list( $status, $detail ) = $result( $approve( $p ) );
$GLOBALS['fail_update_post'] = false;
$GLOBALS['fail_publish']     = array();
check( 'ok' !== $status && 'error' !== $status && false === strpos( $detail, 'No cambié nada' ) && false !== strpos( $detail, 'tampoco pude dejar todo como estaba' ) && false !== strpos( $detail, '«Inicio de verano» está en borrador' ) && false !== strpos( $detail, '«Noticias de verano» está publicada' ) && false !== strpos( $detail, 'la página principal es «Inicio de verano»' ), 'A8: la reversión falla: dice la verdad exacta, sin «no cambié nada»: ' . $status . ' ' . $detail );
// El sitio de la prueba vuelve a como estaba (a mano, como lo haría la persona).
$GLOBALS['options']['page_on_front']  = (string) $inicio;
$GLOBALS['options']['page_for_posts'] = '0';
$GLOBALS['posts'][ $verano ]->post_status = 'draft';
$GLOBALS['posts'][ $notas ]->post_status  = 'draft';
// Un ajuste que no se deja regresar: los ya regresados vuelven a su valor nuevo y las páginas no se tocan.
$approve( $propose( $both, 'pon las dos de verano otra vez' ) );
$p = $propose( array( 'action' => 'undo' ), 'mejor no' );
$GLOBALS['fail_option'] = array( 'page_on_front' => true );
list( $status, $detail ) = $result( $approve( $p ) );
$GLOBALS['fail_option'] = array();
check( 'error' === $status && false !== strpos( $detail, 'No pude regresar la página principal' ) && 'publish' === $st( $verano ) && 'publish' === $st( $notas ) && (string) $verano === (string) $opt( 'page_on_front' ) && (string) $notas === (string) $opt( 'page_for_posts' ), 'A8: un ajuste que no vuelve: el otro vuelve a su valor nuevo y las páginas siguen publicadas: ' . $status . ' ' . $detail . ' ' . $opt( 'page_for_posts' ) );
$approve( $propose( array( 'action' => 'undo' ), 'otra vez' ) );
check( 'draft' === $st( $verano ) && 'draft' === $st( $notas ) && (string) $inicio === $opt( 'page_on_front' ), 'A8: al repetir, se deshace' );
// Publicar falla al poner la portada: «no se hizo» (no «puede haberse aplicado»), sin nada a medias.
$GLOBALS['fail_publish'] = array( $verano );
list( $status, $detail ) = $result( $approve( $propose( array( 'action' => 'update', 'front_page_id' => $verano ), 'ponla' ) ) );
$GLOBALS['fail_publish'] = array();
check( 'error' === $status && false !== strpos( $detail, 'No pude publicar «Inicio de verano»' ) && 'draft' === $st( $verano ) && (string) $inicio === $opt( 'page_on_front' ), 'A8: si no la puede publicar, «no se hizo» y nada cambia: ' . $status . ' ' . $detail );
// Programada cuya fecha pasó antes de deshacer: la tarjeta no promete «vuelve a programada»; se queda publicada y lo dice.
$future = gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS );
$dic    = $page( 'Portada de diciembre', 'future', $future, $future );
$approve( $propose( array( 'action' => 'update', 'posts_page_id' => $dic ), 'las noticias en la de diciembre' ) );
$pages = $sent()['datos']['paginas'] ?? array();
check( 'publish' === $st( $dic ) && false !== strpos( (string) ( $pages[0]['nota'] ?? '' ), 'si para entonces esa fecha ya pasó, se queda publicada' ), 'A8: la nota de una programada no promete más de la cuenta: ' . json_encode( $pages, JSON_UNESCAPED_UNICODE ) );
$past = gmdate( 'Y-m-d H:i:s', time() - 3600 );
$GLOBALS['posts'][ $dic ]->post_date     = $past;
$GLOBALS['posts'][ $dic ]->post_date_gmt = $past;
$p    = $propose( array( 'action' => 'undo' ), 'mejor no' );
$text = $p['card'][0]['action']['text'] ?? '';
check( false !== strpos( $text, '«Portada de diciembre» se queda publicada: ya le tocaba publicarse' ) && false === strpos( $text, 'volver a programada' ), 'A8: la tarjeta de deshacer no promete regresarla a programada: ' . ( '' !== $text ? $text : json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) ) );
list( $status ) = $result( $approve( $p ) );
$pages = $sent()['datos']['paginas'] ?? array();
check( 'ok' === $status && 'publish' === $st( $dic ) && '0' === (string) $opt( 'page_for_posts' ) && false !== strpos( (string) ( $pages[0]['nota'] ?? '' ), 'Ya le tocaba publicarse' ), 'A8: deshacer no se bloquea: se queda publicada y lo dice: ' . $status . ' ' . json_encode( $sent(), JSON_UNESCAPED_UNICODE ) );
// Y si la fecha pasa entre la tarjeta y el «Sí», igual.
$ene = $page( 'Portada de enero 2', 'future', $future, $future );
$approve( $propose( array( 'action' => 'update', 'posts_page_id' => $ene ), 'las noticias en la de enero 2' ) );
$p = $propose( array( 'action' => 'undo' ), 'mejor no' );
check( false !== strpos( $p['card'][0]['action']['text'] ?? '', '«Portada de enero 2» va a volver a programada.' ), 'A8: con la fecha por llegar, la tarjeta dice que vuelve a programada' );
$GLOBALS['posts'][ $ene ]->post_date     = $past;
$GLOBALS['posts'][ $ene ]->post_date_gmt = $past;
list( $status ) = $result( $approve( $p ) );
$pages = $sent()['datos']['paginas'] ?? array();
check( 'ok' === $status && 'publish' === $st( $ene ) && '0' === (string) $opt( 'page_for_posts' ) && false !== strpos( (string) ( $pages[0]['nota'] ?? '' ), 'Ya le tocaba publicarse' ), 'A8: la fecha pasó antes del «Sí»: se deshace y lo dice: ' . $status . ' ' . json_encode( $sent(), JSON_UNESCAPED_UNICODE ) );
// Una página programada se publica ya (con wp_publish_post, que no la deja programada).
$prog = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'future', 'post_title' => 'Portada de enero', 'post_date' => '2027-01-01 10:00:00', 'post_author' => 1 ) );
$p    = $propose( array( 'action' => 'update', 'posts_page' => 'Portada de enero' ), 'las noticias en Portada de enero' );
check( '«Portada de enero» está programada para más adelante: la voy a publicar y poner como la página donde se ven tus entradas (antes: no tenían una página propia).' === ( $p['card'][0]['action']['text'] ?? '' ), 'A8: programada, para las entradas: ' . ( $p['card'][0]['action']['text'] ?? json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) ) );
$approve( $p );
check( 'publish' === $GLOBALS['posts'][ $prog ]->post_status && (string) $prog === (string) $opt( 'page_for_posts' ), 'A8: la programada quedó publicada y de entradas' );
$approve( $propose( array( 'action' => 'undo' ), 'regrésalo' ) );
check( 'future' === $GLOBALS['posts'][ $prog ]->post_status && '0' === (string) $opt( 'page_for_posts' ), 'A8: deshacer la deja programada otra vez' );
// Privada o en la papelera: no, y lo explica.
$priv  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'private', 'post_title' => 'Portada privada', 'post_author' => 1 ) );
$trash = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'trash', 'post_title' => 'Portada vieja', 'post_author' => 1 ) );
$p     = $propose( array( 'action' => 'update', 'front_page' => 'Portada privada' ), 'pon la portada privada' );
$text  = $p['card'][0]['action']['text'] ?? '';
check( '«Portada privada» es privada (sólo la ve quien entra al escritorio): la voy a hacer pública, así que cualquiera la va a poder ver, y poner como página principal de noticias-ejemplo.com (antes: «Inicio»).' === $text, 'A8: una página privada se hace pública con aviso claro: ' . ( '' !== $text ? $text : json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) ) );
$approve( $p );
check( 'publish' === $GLOBALS['posts'][ $priv ]->post_status && (string) $priv === (string) $opt( 'page_on_front' ), 'A8: al confirmar queda pública y como principal' );
$approve( $propose( array( 'action' => 'undo' ), 'regrésala' ) );
check( 'private' === $GLOBALS['posts'][ $priv ]->post_status && (string) $inicio === $opt( 'page_on_front' ), 'A8: deshacer la vuelve privada y restaura la portada' );
$p     = $propose( array( 'action' => 'update', 'front_page' => 'Portada vieja' ), 'pon la portada vieja' );
check( ! $p['card'] && array() === $GLOBALS['executed'] && false !== strpos( (string) ( $p['tool'][0]['message']['detail'] ?? '' ), 'está en la papelera' ), 'A8: una página en la papelera no se acepta: ' . json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) );
$p     = $propose( array( 'action' => 'update', 'front_page_id' => $trash ), 'esa' );
check( ! $p['card'] && false !== strpos( (string) ( $p['tool'][0]['message']['detail'] ?? '' ), 'está en la papelera' ), 'A8: tampoco por su número' );
check( (string) $inicio === $opt( 'page_on_front' ), 'A8: la portada sigue igual' );
// Si la portada de antes se fue a la papelera, deshacer no la vuelve a poner.
$approve( $propose( array( 'action' => 'update', 'front_page' => 'Portada nueva' ), 'pon la Portada nueva' ) );
$GLOBALS['posts'][ $inicio ]->post_status = 'trash';
$p = $propose( array( 'action' => 'undo' ), 'regresa la de antes' );
check( ! $p['card'] && array() === $GLOBALS['executed'] && false !== strpos( (string) ( $p['tool'][0]['message']['detail'] ?? '' ), 'papelera' ) && (string) $portada === (string) $opt( 'page_on_front' ), 'A8: deshacer hacia una página en la papelera no se hace: ' . json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) );
$GLOBALS['posts'][ $inicio ]->post_status = 'publish';
$approve( $propose( array( 'action' => 'undo' ), 'ahora sí' ) );
check( (string) $inicio === $opt( 'page_on_front' ), 'A8: fuera de la papelera, sí' );
$p    = $propose( array( 'action' => 'update', 'posts_page' => 'Noticias' ), 'las noticias en la página Noticias' );
check( 'Tus entradas se van a ver en la página «Noticias» (antes: no tenían una página propia).' === ( $p['card'][0]['action']['text'] ?? '' ), 'A8: la página de entradas publicada, sin aviso: ' . ( $p['card'][0]['action']['text'] ?? '' ) );
// Con título, gana el título aunque el modelo mande también posts_page_id 0.
$p    = $propose( array( 'action' => 'update', 'posts_page' => 'Noticias', 'posts_page_id' => 0 ), 'las noticias en Noticias' );
check( 'Tus entradas se van a ver en la página «Noticias» (antes: no tenían una página propia).' === ( $p['card'][0]['action']['text'] ?? '' ), 'A8: posts_page con título y posts_page_id 0 pone la página, no la quita: ' . ( $p['card'][0]['action']['text'] ?? json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) ) );
// «home: page» sin decir cuál: la portada guardada se revisa igual que una elegida.
$approve( $propose( array( 'action' => 'update', 'home' => 'posts' ), 'el inicio con las entradas' ) );
check( 'posts' === $opt( 'show_on_front' ) && (string) $inicio === $opt( 'page_on_front' ), 'A8: muestra las entradas, con «Inicio» guardada' );
$GLOBALS['posts'][ $inicio ]->post_status = 'draft'; // Alguien la pasó a borrador.
$p    = $propose( array( 'action' => 'update', 'home' => 'page' ), 'vuelve a poner la página de inicio' );
$text = $p['card'][0]['action']['text'] ?? '';
check( '«Inicio» está en borrador: la voy a publicar y poner como página principal de noticias-ejemplo.com (antes: tus últimas entradas).' === $text, 'A8: home page con la portada guardada en borrador: la tarjeta dice que la publica: ' . ( '' !== $text ? $text : json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) ) );
$approve( $p );
check( 'publish' === $GLOBALS['posts'][ $inicio ]->post_status && 'page' === $opt( 'show_on_front' ), 'A8: y al confirmar se publica en la misma acción (el inicio no da 404)' );
$approve( $propose( array( 'action' => 'undo' ), 'regrésalo' ) );
check( 'draft' === $GLOBALS['posts'][ $inicio ]->post_status && 'posts' === $opt( 'show_on_front' ), 'A8: deshacer la regresa a borrador y a las entradas' );
$GLOBALS['posts'][ $inicio ]->post_status = 'trash';
$p = $propose( array( 'action' => 'update', 'home' => 'page' ), 'pon otra vez la página' );
check( ! $p['card'] && array() === $GLOBALS['executed'] && false !== strpos( (string) ( $p['tool'][0]['message']['detail'] ?? '' ), 'está en la papelera' ), 'A8: home page con la portada guardada en la papelera, no: ' . json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) );
$GLOBALS['options']['page_on_front'] = '99999';
$p = $propose( array( 'action' => 'update', 'home' => 'page' ), 'pon otra vez la página' );
check( ! $p['card'] && array() === $GLOBALS['executed'] && false !== strpos( (string) ( $p['tool'][0]['message']['detail'] ?? '' ), 'ya no existe' ), 'A8: home page con una portada guardada que ya no existe pregunta cuál: ' . json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) );
$GLOBALS['posts'][ $inicio ]->post_status = 'publish';
$GLOBALS['options']['page_on_front']      = (string) $inicio;
$approve( $propose( array( 'action' => 'update', 'home' => 'page' ), 'pon la página de inicio' ) );
check( 'page' === $opt( 'show_on_front' ) && (string) $inicio === (string) $opt( 'page_on_front' ), 'A8: home page con la portada guardada publicada, sin más' );

/* ---------------- A9: nombre y descripción ---------------- */
$p    = $propose( array( 'action' => 'update', 'site_title' => 'Redacción Deportiva', 'tagline' => 'El deporte de tu ciudad' ), 'el sitio se llama Redacción Deportiva, con «El deporte de tu ciudad»' );
$text = $p['card'][0]['action']['text'] ?? '';
check( 'El nombre de tu sitio va a ser «Redacción Deportiva» (antes: «Diario Ejemplo»). La descripción corta de tu sitio va a ser «El deporte de tu ciudad» (antes: «Noticias del deporte»).' === $text, 'A9: la tarjeta: ' . $text );
$approve( $p );
check( 'Redacción Deportiva' === $opt( 'blogname' ) && 'El deporte de tu ciudad' === $opt( 'blogdescription' ), 'A9: quedaron el nombre y la descripción' );
$approve( $propose( array( 'action' => 'undo' ), 'regrésalo' ) );
check( 'Diario Ejemplo' === $opt( 'blogname' ) && 'Noticias del deporte' === $opt( 'blogdescription' ), 'A9: deshacer devuelve los dos' );
// Con «&», WordPress lo guarda como «&amp;»: la tarjeta lo dice como lo escribió la persona y se aplica sin error.
$p = $propose( array( 'action' => 'update', 'site_title' => 'Deportes & Más' ), 'ponle Deportes & Más' );
check( 'El nombre de tu sitio va a ser «Deportes & Más» (antes: «Diario Ejemplo»).' === ( $p['card'][0]['action']['text'] ?? '' ), 'A9: con «&», la tarjeta en llano: ' . ( $p['card'][0]['action']['text'] ?? json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) ) );
$tool = $approve( $p );
check( 'ok' === ( $tool[0]['message']['status'] ?? '' ) && 'Deportes &amp; Más' === $opt( 'blogname' ), 'A9: se guarda como lo guarda WordPress, sin error: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
$p = $propose( array( 'action' => 'update', 'site_title' => 'Deportes & Más' ), 'otra vez' );
check( ! $p['card'] && false !== strpos( (string) ( $p['tool'][0]['message']['detail'] ?? '' ), 'ya está así' ), 'A9: pedir el mismo nombre otra vez no es un cambio: ' . json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) );
// «Ya está así» no es una falla (13b, 2026-12-07): responde bien, «sin cambios».
$got = $sent();
check( 'ok' === ( $p['tool'][0]['message']['status'] ?? '' ) && 'ok' === ( $got['estado'] ?? '' ) && true === ( $got['datos']['sin_cambios'] ?? null ) && ! isset( $got['motivo'] ), 'A9: y responde bien, «sin cambios»: ' . json_encode( $got, JSON_UNESCAPED_UNICODE ) );
$direct = wp_get_ability( 'digitalisimo-ia/site-settings' )->execute( array( 'action' => 'update', 'site_title' => 'Deportes & Más' ) );
check( is_array( $direct ) && true === ( $direct['sin_cambios'] ?? null ), 'A9: por el MCP, también «sin cambios»: ' . json_encode( $direct, JSON_UNESCAPED_UNICODE ) );
check( is_wp_error( Digitalisimo_AI_Site_Settings::permission( array( 'action' => 'update' ) ) ), 'A9: sin decir qué cambiar sigue siendo un error' );
$approve( $propose( array( 'action' => 'undo' ), 'regrésalo' ) );
check( 'Diario Ejemplo' === $opt( 'blogname' ), 'A9: y se deshace' );
$p = $propose( array( 'action' => 'update', 'site_title' => '<script>x</script>' ), 'ponle eso' );
check( ! $p['card'] && 'Diario Ejemplo' === $opt( 'blogname' ), 'A9: un nombre que queda vacío al limpiarlo no se pone' );

/* ---------------- A10: zona horaria ---------------- */
foreach ( array( 'America/Torreon_Falsa', 'UTC-6', 'Hora del centro' ) as $bad ) {
	$p = $propose( array( 'action' => 'update', 'timezone' => $bad ), 'cambia la hora' );
	check( ! $p['card'] && array() === $GLOBALS['executed'] && false !== strpos( (string) ( $p['tool'][0]['message']['detail'] ?? '' ), 'No conozco la zona horaria' ), 'A10: «' . $bad . '» no existe: ' . json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) );
}
check( 'America/Monterrey' === $opt( 'timezone_string' ), 'A10: la zona horaria sigue igual' );
$p = $propose( array( 'action' => 'update', 'timezone' => 'America/Mexico_City' ), 'pon la hora de la Ciudad de México' );
check( 'Tu sitio va a usar la hora de Ciudad de México (antes: la hora de Monterrey).' === ( $p['card'][0]['action']['text'] ?? '' ), 'A10: una ciudad válida, en llano: ' . ( $p['card'][0]['action']['text'] ?? '' ) );
$approve( $p );
check( 'America/Mexico_City' === $opt( 'timezone_string' ), 'A10: quedó la zona de Ciudad de México' );

/* ---------------- A11: ocultar a los buscadores ---------------- */
$p    = $propose( array( 'action' => 'update', 'search_engines' => 'hide' ), 'que Google no vea el sitio' );
$view = $p['card'][0]['action'] ?? array();
check( false !== strpos( $view['text'] ?? '', 'Voy a ocultar noticias-ejemplo.com de Google' ) && false !== strpos( $view['text'] ?? '', '¡Ojo!' ) && true === ( $view['ack'] ?? null ) && false !== strpos( (string) ( $view['ack_label'] ?? '' ), 'Google' ), 'A11: aviso fuerte y casilla: ' . json_encode( $view, JSON_UNESCAPED_UNICODE ) );
$no = $route( 'rest_confirm', $req( array( 'conversation' => $p['conv'], 'action' => $view['id'] ?? '', 'decision' => 'approve' ) ) );
check( is_wp_error( $no ) && '1' === $opt( 'blog_public' ), 'A11: sin la casilla, el servidor no lo hace' );
$approve( $p, true );
check( '0' === $opt( 'blog_public' ), 'A11: con la casilla, el sitio queda oculto' );
$p = $propose( array( 'action' => 'update', 'search_engines' => 'show' ), 'que Google lo vea otra vez' );
check( false !== strpos( $p['card'][0]['action']['text'] ?? '', 'van a poder ver noticias-ejemplo.com otra vez' ) && false === ( $p['card'][0]['action']['ack'] ?? null ), 'A11: mostrarlo otra vez, sin casilla: ' . ( $p['card'][0]['action']['text'] ?? '' ) );
$approve( $p );
check( '1' === $opt( 'blog_public' ), 'A11: visible otra vez' );

/* ---------------- A12: la forma de las direcciones ---------------- */
$F = 'digitalisimo_ai_site_settings_flush';
$GLOBALS['flushed'] = array();
$GLOBALS['hooks']['shutdown'] = array();
$GLOBALS['options']['rewrite_rules'] = array( 'viejas' => 'index.php' );
$p    = $propose( array( 'action' => 'update', 'permalinks' => 'day_name' ), 'que las direcciones lleven la fecha' );
$view = $p['card'][0]['action'] ?? array();
check( false !== strpos( $view['text'] ?? '', 'noticias-ejemplo.com/' . gmdate( 'Y' ) ) && false !== strpos( $view['text'] ?? '', '(antes: noticias-ejemplo.com/nombre-de-la-entrada/)' ) && true === ( $view['ack'] ?? null ) && false === strpos( $view['text'] ?? '', 'reglas' ), 'A12: con ejemplo y casilla: ' . json_encode( $view, JSON_UNESCAPED_UNICODE ) );
$approve( $p, true );
check( '/%year%/%monthnum%/%day%/%postname%/' === $opt( 'permalink_structure' ), 'A12: la forma nueva quedó guardada' );
check( array() === $GLOBALS['flushed'] && array( 'viejas' => 'index.php' ) === $opt( 'rewrite_rules' ), 'A12: las reglas NO se regeneran ni se tocan en la misma petición (por REST faltan las de categorías): ' . json_encode( $GLOBALS['flushed'] ) );
check( ! empty( $opt( $F ) ) && in_array( array( 'Digitalisimo_AI_Site_Settings', 'drop_rules' ), $GLOBALS['hooks']['shutdown'] ?? array(), true ), 'A12: queda la marca y, al terminar la petición, se sueltan las reglas guardadas' );
do_action( 'shutdown' );
check( null === $opt( 'rewrite_rules' ) && array() === $GLOBALS['flushed'], 'A12: al terminar la petición se borran las reglas guardadas, sin regenerarlas' );
do_action( 'wp_loaded' ); // La siguiente petición, ya con todo registrado.
check( array( true ) === $GLOBALS['flushed'] && null === $opt( $F ), 'A12: la siguiente petición las regenera con .htaccess y quita la marca: ' . json_encode( $GLOBALS['flushed'] ) );
do_action( 'wp_loaded' );
check( 1 === count( $GLOBALS['flushed'] ), 'A12: y sólo una vez' );
$tool = $approve( $propose( array( 'action' => 'undo' ), 'regresa las direcciones' ), true );
check( '/%postname%/' === $opt( 'permalink_structure' ) && 1 === count( $GLOBALS['flushed'] ) && ! empty( $opt( $F ) ), 'A12: deshacer la regresa, tampoco regenera en la misma petición y deja la marca: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
do_action( 'wp_loaded' );
check( 2 === count( $GLOBALS['flushed'] ) && null === $opt( $F ), 'A12: la siguiente petición regenera las reglas del deshacer' );
// Sin reescritura de direcciones en el servidor: con /index.php, como la pantalla de Enlaces permanentes.
$GLOBALS['url_rewrite'] = false;
$p = $propose( array( 'action' => 'update', 'permalinks' => 'numeric' ), 'direcciones con número' );
check( false !== strpos( $p['card'][0]['action']['text'] ?? '', 'noticias-ejemplo.com/index.php/archives/123/' ), 'A12: sin reescritura, la tarjeta enseña /index.php: ' . ( $p['card'][0]['action']['text'] ?? json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) ) );
$approve( $p, true );
check( '/index.php/archives/%post_id%/' === $opt( 'permalink_structure' ), 'A12: y se guarda con /index.php' );
$approve( $propose( array( 'action' => 'undo' ), 'regrésalo' ), true );
$GLOBALS['url_rewrite'] = true;
check( '/%postname%/' === $opt( 'permalink_structure' ), 'A12: deshecho' );
// .htaccess que no se puede escribir y sin las reglas de WordPress: se dice en llano.
$GLOBALS['mod_rewrite'] = true;
$GLOBALS['home_path']   = '/no-existe-' . mt_rand() . '/';
$p = $propose( array( 'action' => 'update', 'permalinks' => 'month_name' ), 'direcciones con mes' );
check( false !== strpos( $p['card'][0]['action']['text'] ?? '', 'tu servidor no deja que el sitio guarde sus reglas de direcciones' ) && $plain( $p['card'][0]['action']['text'] ?? '' ), 'A12: sin poder escribir .htaccess, lo dice en llano: ' . ( $p['card'][0]['action']['text'] ?? '' ) );
// En un subsitio de una red, el .htaccess es el de la red: no se avisa.
$GLOBALS['multisite'] = true;
$GLOBALS['main_site'] = false;
$sub = class_exists( 'Digitalisimo_AI_Site_Settings' ) ? Digitalisimo_AI_Site_Settings::card( array( 'action' => 'update', 'permalinks' => 'month_name' ) ) : null;
check( is_array( $sub ) && false !== strpos( $sub['text'], 'Las direcciones de tus entradas' ) && false === strpos( $sub['text'], 'tu servidor no deja' ), 'A12: en un subsitio no se avisa de .htaccess: ' . json_encode( $sub, JSON_UNESCAPED_UNICODE ) );
$GLOBALS['multisite'] = false;
$GLOBALS['main_site'] = true;
$GLOBALS['mod_rewrite'] = false;
// A medida: válida sí (con casilla), inválida no.
$p = $propose( array( 'action' => 'update', 'permalinks' => '/%category%/%postname%/' ), 'con la categoría' );
check( false !== strpos( $p['card'][0]['action']['text'] ?? '', 'noticias-ejemplo.com/categoria/nombre-de-la-entrada/' ) && false !== strpos( $p['card'][0]['action']['text'] ?? '', '¡Ojo!' ) && true === ( $p['card'][0]['action']['ack'] ?? null ), 'A12: una forma a medida válida, con aviso y casilla: ' . ( $p['card'][0]['action']['text'] ?? json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) ) );
$approve( $p, true );
check( '/%category%/%postname%/' === $opt( 'permalink_structure' ), 'A12: la forma a medida quedó guardada' );
$approve( $propose( array( 'action' => 'undo' ), 'regrésalo' ), true );
foreach ( array( '/%year%/%monthnum%/', '/%postname%/%cosa%/', '/<script>/%postname%/', '/%postname%/100%', '/wp-json/%postname%/', 'wp-admin/%postname%/', '/WP-Content/%post_id%/', '/wp-includes/%postname%/' ) as $bad ) {
	$p = $propose( array( 'action' => 'update', 'permalinks' => $bad ), 'otra forma' );
	check( ! $p['card'] && '/%postname%/' === $opt( 'permalink_structure' ), 'A12: una forma inválida no se pone: ' . $bad . ' ' . json_encode( $p['tool'], JSON_UNESCAPED_UNICODE ) );
}

/* ---------------- A13: leer ---------------- */
$p    = $propose( array( 'action' => 'get' ), '¿qué página abre mi sitio?' );
$data = $sent();
check( ! $p['card'] && 'ok' === ( $data['estado'] ?? '' ) && 'Inicio' === ( $data['datos']['ajustes']['pagina_principal'] ?? '' ) && 'Ciudad de México' === preg_replace( '/^la hora de /', '', (string) ( $data['datos']['ajustes']['zona_horaria']['nombre'] ?? '' ) ), 'A13: leer corre sin tarjeta y dice cómo está: ' . json_encode( $data, JSON_UNESCAPED_UNICODE ) );

echo "OK ia-assistant-ajustes-sitio: {$checks} comprobaciones\n";
