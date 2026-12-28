<?php
/**
 * IA Tools · el Asistente maneja complementos y temas (pedido del dueño del 2026-12-04: «el Asistente debe poder hacer
 * todo, preguntando antes en lenguaje claro, sobre todo en lo sensible»). Sin WordPress y con el modelo simulado:
 *   P1  se ofrece al modelo, se anota destructiva entera, el Asistente decide acción por acción (listar y buscar en el
 *       directorio sin tarjeta) y el servidor MCP del sitio la ofrece; la descripción apunta a la de sistema para borrar;
 *   P2  activar y desactivar: tarjeta en llano, nada antes de «Sí», se deshacen; no deshace si alguien lo cambió;
 *   P3  IA Tools y Elements (por su archivo real o por su nombre en otra carpeta) nunca se desactivan desde aquí;
 *   P4  actualizar con la API del núcleo (bulk_upgrade sin pantalla): la tarjeta avisa del respaldo y que no se deshace;
 *       «todos»; sin actualización pendiente no hay tarjeta;
 *   P5  instalar sólo del directorio oficial (downloads.wordpress.org), queda apagado; un paquete de otro lado, no;
 *   P6  activar un tema: avisa que cambia cómo se ve el sitio; se deshace; un tema roto no se activa;
 *   P7  permisos negados (activate_plugins, update_plugins, install_plugins, switch_themes);
 *   P8  multisitio: lo activado para toda la red no se desactiva desde un sitio; lo «sólo de red» no se activa;
 *   P9  DISALLOW_FILE_MODS: no instala ni actualiza y lo dice en llano (motivo «ajuste»); activar sí sigue.
 * Falla con el código de main 7e858ea4 (IA Tools 1.0.92). Uso: php tests/ia-assistant-plugins.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '' ) as $part ) {
	require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
}
$plugins_file = dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-plugins.php';
if ( file_exists( $plugins_file ) ) {
	require $plugins_file;
}
function rest_get_authenticated_app_password() { return null; }
define( 'DIGITALISIMO_CHATBOT_FILE', '/srv/sitio/wp-content/plugins/digitalisimo.chatbot/digitalisimo-chatbot.php' );

/* ---------------- Complementos, temas, directorio y actualizador mínimos ---------------- */
$GLOBALS['plugins'] = array(
	'digitalisimo.chatbot/digitalisimo-chatbot.php' => array( 'Name' => 'DIGITALÍSIMO IA Tools', 'Version' => '1.0.92' ),
	'constructor-propio/principal.php'               => array( 'Name' => 'DIGITALÍSIMO Elements', 'Version' => '4.3.0.216' ),
	'tienda-facil/tienda-facil.php'                  => array( 'Name' => 'Tienda Fácil', 'Version' => '9.1.0' ),
	'formularios/formularios.php'                    => array( 'Name' => 'Formularios de Contacto', 'Version' => '5.9' ),
	'galeria/galeria.php'                            => array( 'Name' => 'Galería Bonita', 'Version' => '2.0' ),
	'solo-red/solo-red.php'                          => array( 'Name' => 'Mapa de la Red', 'Version' => '1.0' ),
	'roto/roto.php'                                  => array( 'Name' => 'Complemento Roto', 'Version' => '0.1' ),
);
$GLOBALS['active']         = array( 'digitalisimo.chatbot/digitalisimo-chatbot.php', 'constructor-propio/principal.php', 'tienda-facil/tienda-facil.php' );
$GLOBALS['network_active'] = array();
function get_plugins() { return $GLOBALS['plugins']; }
function plugin_basename( $file ) { return implode( '/', array_slice( explode( '/', $file ), -2 ) ); }
function is_plugin_active( $f ) { return in_array( $f, $GLOBALS['active'], true ) || in_array( $f, $GLOBALS['network_active'], true ); }
function is_plugin_active_for_network( $f ) { return in_array( $f, $GLOBALS['network_active'], true ); }
function is_network_only_plugin( $f ) { return 'solo-red/solo-red.php' === $f; }
function validate_plugin( $f ) { return isset( $GLOBALS['plugins'][ $f ] ) ? 0 : new WP_Error( 'plugin_not_found', 'No.' ); }
function activate_plugin( $f ) { $GLOBALS['plugin_calls'][] = array( 'activate', $f ); if ( 'roto/roto.php' === $f ) return new WP_Error( 'plugin_activation_error', 'Fatal.' ); $GLOBALS['active'][] = $f; return null; }
function deactivate_plugins( $f ) { $GLOBALS['plugin_calls'][] = array( 'deactivate', $f ); $GLOBALS['active'] = array_values( array_diff( $GLOBALS['active'], (array) $f ) ); }
$GLOBALS['site_transients'] = array();
function get_site_transient( $k ) { return $GLOBALS['site_transients'][ $k ] ?? false; }
$GLOBALS['site_transients']['update_plugins'] = (object) array( 'response' => array(
	'tienda-facil/tienda-facil.php' => (object) array( 'new_version' => '9.3.0', 'package' => 'https://downloads.wordpress.org/plugin/tienda-facil.9.3.0.zip' ),
	'formularios/formularios.php'   => (object) array( 'new_version' => '6.0', 'package' => 'https://downloads.wordpress.org/plugin/formularios.6.0.zip' ),
) );
$GLOBALS['site_transients']['update_themes'] = (object) array( 'response' => array( 'clasico' => array( 'new_version' => '1.2', 'package' => 'https://downloads.wordpress.org/theme/clasico.1.2.zip' ) ) );
class WP_Theme {
	public $slug; public $data; public $broken;
	public function __construct( $slug, $data, $broken = false ) { $this->slug = $slug; $this->data = $data; $this->broken = $broken; }
	public function get( $k ) { return $this->data[ $k ] ?? ''; }
	public function exists() { return null !== $this->data; }
	public function errors() { return $this->broken ? new WP_Error( 'theme_no_parent', 'Falta el tema padre.' ) : false; }
	public function is_allowed() { return ! in_array( $this->slug, $GLOBALS['not_allowed'] ?? array(), true ); }
}
$GLOBALS['themes'] = array(
	'clasico' => new WP_Theme( 'clasico', array( 'Name' => 'Clásico', 'Version' => '1.0' ) ),
	'moderno' => new WP_Theme( 'moderno', array( 'Name' => 'Moderno', 'Version' => '3.1' ) ),
	'hijo'    => new WP_Theme( 'hijo', array( 'Name' => 'Hijo Sin Padre', 'Version' => '1.0' ), true ),
);
$GLOBALS['stylesheet'] = 'clasico';
function wp_get_themes() { return $GLOBALS['themes']; }
function wp_get_theme( $s = null ) { $s = null === $s ? $GLOBALS['stylesheet'] : $s; return $GLOBALS['themes'][ $s ] ?? new WP_Theme( $s, null ); }
function get_stylesheet() { return $GLOBALS['stylesheet']; }
function switch_theme( $s ) { $GLOBALS['theme_calls'][] = $s; $GLOBALS['stylesheet'] = $s; }
$GLOBALS['directory'] = array(
	'reservas-simples' => array( 'name' => 'Reservas Simples', 'slug' => 'reservas-simples', 'version' => '2.4', 'download_link' => 'https://downloads.wordpress.org/plugin/reservas-simples.2.4.zip', 'rating' => 94, 'active_installs' => 30000, 'short_description' => 'Citas y reservas.' ),
	'reservas-pro'     => array( 'name' => 'Reservas Pro', 'slug' => 'reservas-pro', 'version' => '1.0', 'download_link' => 'https://otro-sitio.test/reservas-pro.zip' ),
	'galeria'          => array( 'name' => 'Galería Bonita', 'slug' => 'galeria', 'version' => '2.0', 'download_link' => 'https://downloads.wordpress.org/plugin/galeria.zip' ),
);
function plugins_api( $action, $args ) {
	$GLOBALS['api_calls'][] = array( $action, $args );
	if ( 'query_plugins' === $action ) {
		$out = array();
		foreach ( $GLOBALS['directory'] as $p ) if ( false !== stripos( $p['name'], $args['search'] ) ) $out[] = $p;
		return (object) array( 'plugins' => $out );
	}
	return isset( $GLOBALS['directory'][ $args['slug'] ] ) ? (object) $GLOBALS['directory'][ $args['slug'] ] : new WP_Error( 'plugins_api_failed', 'No.' );
}
function themes_api( $action, $args ) {
	$themes = array( 'aurora' => array( 'name' => 'Aurora', 'slug' => 'aurora', 'version' => '1.4', 'download_link' => 'https://downloads.wordpress.org/theme/aurora.1.4.zip' ) );
	if ( 'query_themes' === $action ) return (object) array( 'themes' => array_values( $themes ) );
	return isset( $themes[ $args['slug'] ] ) ? (object) $themes[ $args['slug'] ] : new WP_Error( 'themes_api_failed', 'No.' );
}
class WP_Ajax_Upgrader_Skin { public function get_errors() { return new WP_Error(); } }
class Plugin_Upgrader {
	public function __construct( $skin ) {}
	public function bulk_upgrade( $files ) { $GLOBALS['upgrades'][] = array( 'plugin', $files ); $out = array(); foreach ( $files as $f ) { $out[ $f ] = array( 'destination' => $f ); $GLOBALS['plugins'][ $f ]['Version'] = $GLOBALS['site_transients']['update_plugins']->response[ $f ]->new_version; } return $out; }
	public function install( $link ) { $GLOBALS['installs'][] = array( 'plugin', $link ); $slug = basename( dirname( parse_url( $link, PHP_URL_PATH ) ) ); $name = preg_replace( '/\..*$/', '', basename( $link ) ); $GLOBALS['plugins'][ $name . '/' . $name . '.php' ] = array( 'Name' => 'Reservas Simples', 'Version' => '2.4' ); return true; }
}
class Theme_Upgrader {
	public function __construct( $skin ) {}
	public function bulk_upgrade( $themes ) { $GLOBALS['upgrades'][] = array( 'theme', $themes ); return array_fill_keys( $themes, array( 'ok' => 1 ) ); }
	public function install( $link ) { $GLOBALS['installs'][] = array( 'theme', $link ); $GLOBALS['themes']['aurora'] = new WP_Theme( 'aurora', array( 'Name' => 'Aurora', 'Version' => '1.4' ) ); return true; }
}
$GLOBALS['file_mods'] = true;
function wp_is_file_mod_allowed( $context ) { return $GLOBALS['file_mods']; }
final class Digitalisimo_Elements_Core { const EXTERNAL_PLUGINS = array( 'constructor-externo/principal.php' ); public static function bundled() { return true; } }

$admin = array( 'read', 'edit_posts', 'manage_options', 'activate_plugins', 'activate_plugin', 'deactivate_plugin', 'update_plugins', 'install_plugins', 'switch_themes', 'update_themes', 'install_themes' );
$GLOBALS['users'] = array(
	1 => array( 'name' => 'Ana Admin', 'caps' => $admin ),
	2 => array( 'name' => 'Eli Editora', 'caps' => array( 'read', 'edit_posts' ) ),
	3 => array( 'name' => 'Toño Temas', 'caps' => array( 'read', 'edit_posts', 'switch_themes', 'activate_plugins', 'activate_plugin', 'deactivate_plugin' ) ),
);
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ), 'inherit_network' => 0 );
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
$call   = function ( array $input ) use ( &$n ) { return array( 'id' => 'toolu_' . ( ++$n ), 'name' => 'digitalisimo-ia-plugins', 'input' => $input ); };
$say    = function ( array $calls, $text = 'Va.' ) { $GLOBALS['script'] = array( array( 'text' => $text, 'calls' => $calls ), 'Listo.' ); };
$sent   = function () { $last = end( $GLOBALS['model_calls'] )['messages']; foreach ( array_reverse( $last ) as $m ) if ( 'tool' === $m['role'] ) return json_decode( $m['content'], true ); return null; };
$propose = function ( array $input, $message = 'hazlo', $conv = 0 ) use ( $say, $call, $events, $route, $req, $of ) {
	$GLOBALS['executed'] = array();
	$say( array( $call( $input ) ) );
	$ev = $events( $route( 'rest_message', $req( array_filter( array( 'message' => $message, 'conversation' => $conv ) ) ) ) );
	return array( $ev[0]['id'] ?? 0, $of( $ev, 'confirm' )[0]['action'] ?? null, $of( $ev, 'tool' )[0]['message'] ?? array() );
};
$approve = function ( $conv, $card, $explicit = false ) use ( $events, $route, $req, $of ) {
	$GLOBALS['script'] = array( 'Listo.' );
	$r = $route( 'rest_confirm', $req( array( 'conversation' => $conv, 'action' => $card['id'] ?? '', 'decision' => 'approve', 'explicit' => $explicit ) ) );
	return $r instanceof WP_REST_Response ? ( $of( $events( $r ), 'tool' )[0]['message'] ?? array() ) : $r;
};
// Lo que la tarjeta no puede decir: rutas, carpetas, nombres internos ni palabras en inglés.
$plain   = function ( $text ) { return ! preg_match( '/\.php|\/|\b(plugin|plugins|slug|activate|deactivate|update|install|undo|theme|stylesheet)\b/i', (string) $text ); };
$ability = function () { return wp_get_ability( 'digitalisimo-ia/plugins' ); };

/* ---------------- P1: se ofrece; destructiva entera; leer sin tarjeta; MCP ---------------- */
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
check( isset( $catalog['digitalisimo-ia/plugins'] ) && isset( Digitalisimo_AI_Assistant_Tools::offered( $catalog )['digitalisimo-ia/plugins'] ), 'P1: la herramienta de complementos y temas está en el catálogo y se le ofrece al modelo' );
$meta = $ability() ? $ability()->get_meta() : array();
check( true === ( $meta['annotations']['destructive'] ?? null ), 'P1: anotada como destructiva entera' );
$entry = $catalog['digitalisimo-ia/plugins'] ?? array( 'name' => '', 'annotations' => array(), 'schema' => array() );
check( 'read' === Digitalisimo_AI_Assistant_Tools::kind( $entry, array( 'action' => 'list' ) ) && 'read' === Digitalisimo_AI_Assistant_Tools::kind( $entry, array( 'action' => 'search_directory' ) ) && 'destructive' === Digitalisimo_AI_Assistant_Tools::kind( $entry, array( 'action' => 'activate' ) ), 'P1: listar y buscar son lecturas; lo demás pasa por la tarjeta' );
check( in_array( 'digitalisimo-ia/plugins', Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'P1: el servidor MCP del sitio la ofrece' );
check( false === strpos( (string) $ability()->get_description(), 'No desinstala ni borra' ) && false !== strpos( (string) $ability()->get_description(), 'Borrar complementos o temas, actualizar WordPress o todo lo pendiente junto: herramienta admin-system (grupo sistema).' ), 'P1: la descripción ya no dice que no borra: apunta a la herramienta de sistema, que sí' );
list( , $card ) = $propose( array( 'action' => 'list' ), '¿qué tengo instalado?' );
$data = $sent()['datos'] ?? array();
$rows = array_column( $data['complementos'] ?? array(), null, 'nombre' );
check( null === $card && '9.3.0' === ( $rows['Tienda Fácil']['actualizacion'] ?? '' ) && 'sí' === ( $rows['Tienda Fácil']['activo'] ?? '' ) && true === ( $rows['DIGITALÍSIMO IA Tools']['lo_necesita_el_asistente'] ?? null ), 'P1: listar corre sin tarjeta, con versión, estado y actualización: ' . json_encode( $data, JSON_UNESCAPED_UNICODE ) );
check( 2 === count( $data['temas'] ?? array() ) - 1 && 'sí' === array_column( $data['temas'], null, 'nombre' )['Clásico']['activo'], 'P1: y los temas, con el activo' );
list( , $card ) = $propose( array( 'action' => 'search_directory', 'name' => 'reservas' ), 'busca algo para reservas' );
check( null === $card && 'reservas-simples' === ( $sent()['datos']['resultados'][0]['slug'] ?? '' ), 'P1: buscar en el directorio corre sin tarjeta: ' . json_encode( $sent(), JSON_UNESCAPED_UNICODE ) );

/* ---------------- P2: activar, desactivar y deshacer ---------------- */
list( $cid, $card ) = $propose( array( 'action' => 'activate', 'name' => 'galería bonita' ), 'activa la galería' );
check( $card && 'destructive' === $card['kind'] && 'Voy a activar «Galería Bonita» en tu sitio. Empieza a funcionar enseguida.' === $card['text'] && true === $card['undo'] && false === $card['ack'] && $plain( $card['text'] ), 'P2: la tarjeta de activar, en llano: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
check( ! is_plugin_active( 'galeria/galeria.php' ) && empty( $GLOBALS['plugin_calls'] ), 'P2: antes de «Sí» no cambia nada' );
$res = $approve( $cid, $card );
check( 'ok' === ( $res['status'] ?? '' ) && is_plugin_active( 'galeria/galeria.php' ), 'P2: al confirmar queda activo: ' . json_encode( $res, JSON_UNESCAPED_UNICODE ) );
$change = (string) ( $sent()['datos']['change_id'] ?? '' );
list( , $card ) = $propose( array( 'action' => 'undo', 'change_id' => $change ), 'mejor no', $cid );
check( $card && false !== strpos( (string) $card['text'], 'desactivar otra vez «Galería Bonita»' ), 'P2: deshacer lo dice en llano: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$approve( $cid, $card );
check( ! is_plugin_active( 'galeria/galeria.php' ), 'P2: deshecho: apagado otra vez' );
list( $cid, $card ) = $propose( array( 'action' => 'deactivate', 'name' => 'Tienda Fácil' ), 'apaga la tienda' );
check( $card && 'Voy a desactivar «Tienda Fácil». Lo que hace en tu sitio deja de funcionar hasta que lo actives otra vez.' === $card['text'] && true === $card['undo'], 'P2: la tarjeta de desactivar: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$approve( $cid, $card );
$change = (string) ( $sent()['datos']['change_id'] ?? '' );
check( ! is_plugin_active( 'tienda-facil/tienda-facil.php' ), 'P2: desactivado' );
$GLOBALS['active'][] = 'tienda-facil/tienda-facil.php'; // Alguien lo volvió a activar a mano.
list( , $card, $tool ) = $propose( array( 'action' => 'undo', 'change_id' => $change ), 'deshaz' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'alguien' ), 'P2: si alguien lo cambió después, no se pisa: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
list( $cid, $card ) = $propose( array( 'action' => 'activate', 'name' => 'Complemento Roto' ), 'activa el roto' );
$res = $approve( $cid, $card );
check( 'ok' !== ( $res['status'] ?? '' ) && ! is_plugin_active( 'roto/roto.php' ) && false !== strpos( json_encode( $res, JSON_UNESCAPED_UNICODE ), 'lo dejé apagado' ), 'P2: si falla al activarse, lo dice y queda apagado: ' . json_encode( $res, JSON_UNESCAPED_UNICODE ) );

list( , $card, $tool ) = $propose( array( 'action' => 'undo' ), 'deshaz lo último' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'change_id' ), 'P2: deshacer siempre pide cuál cambio: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
// El constructor que ya viene dentro de Elements no se activa aparte.
$GLOBALS['plugins']['constructor-externo/principal.php'] = array( 'Name' => 'Constructor Externo', 'Version' => '3.0' );
list( , $card, $tool ) = $propose( array( 'action' => 'activate', 'name' => 'Constructor Externo' ), 'activa el constructor externo' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'ya viene incluido' ), 'P2: lo que Elements ya trae incluido no se activa aparte: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
unset( $GLOBALS['plugins']['constructor-externo/principal.php'] );

/* ---------------- P3: IA Tools y Elements no se desactivan ---------------- */
foreach ( array( 'IA Tools' => 'digitalisimo.chatbot/digitalisimo-chatbot.php', 'Elements' => 'constructor-propio/principal.php' ) as $name => $file ) {
	list( , $card, $tool ) = $propose( array( 'action' => 'deactivate', 'name' => 'DIGITALÍSIMO ' . $name ), 'apaga ' . $name );
	check( null === $card && is_plugin_active( $file ) && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'Asistente deja de funcionar' ), 'P3: ' . $name . ' no se desactiva desde el Asistente y explica por qué: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
}
check( in_array( 'constructor-propio/principal.php', Digitalisimo_AI_Plugins::protected_files( get_plugins() ), true ), 'P3: Elements se protege por su nombre aunque esté en otra carpeta' );

/* ---------------- P4: actualizar ---------------- */
list( $cid, $card ) = $propose( array( 'action' => 'update', 'name' => 'Tienda Fácil' ), 'actualiza la tienda' );
check( $card && 0 === strpos( (string) $card['text'], 'Voy a actualizar «Tienda Fácil» de la versión 9.1.0 a la 9.3.0.' ) && false !== strpos( (string) $card['text'], 'respaldo' ), 'P4: la tarjeta de actualizar avisa del respaldo: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
check( false === $card['undo'] && false !== strpos( (string) $card['final'], 'no se puede deshacer' ), 'P4: y que no se puede deshacer' );
check( empty( $GLOBALS['upgrades'] ), 'P4: antes de «Sí» no se actualiza' );
$res = $approve( $cid, $card );
check( 'ok' === ( $res['status'] ?? '' ) && array( array( 'plugin', array( 'tienda-facil/tienda-facil.php' ) ) ) === $GLOBALS['upgrades'], 'P4: actualiza con bulk_upgrade del núcleo: ' . json_encode( $res, JSON_UNESCAPED_UNICODE ) );
unset( $GLOBALS['site_transients']['update_plugins']->response['tienda-facil/tienda-facil.php'] );
list( , $card, $tool ) = $propose( array( 'action' => 'update', 'name' => 'Galería Bonita' ), 'actualiza la galería' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'versión más reciente' ), 'P4: sin actualización pendiente no hay tarjeta' );
list( $cid, $card ) = $propose( array( 'action' => 'update', 'names' => array( 'Formularios de Contacto' ) ), 'actualiza todo' );
check( $card && 0 === strpos( (string) $card['text'], 'Voy a actualizar «Formularios de Contacto»' ), 'P4: varios por nombre (la lista queda fija en la tarjeta): ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
// Al confirmar aparece otra actualización: no entra, porque la tarjeta no la nombró.
$GLOBALS['site_transients']['update_plugins']->response['galeria/galeria.php'] = (object) array( 'new_version' => '2.1', 'package' => 'https://downloads.wordpress.org/plugin/galeria.2.1.zip' );
$approve( $cid, $card );
check( array( 'plugin', array( 'formularios/formularios.php' ) ) === end( $GLOBALS['upgrades'] ), 'P4: se actualiza sólo lo que dijo la tarjeta' );
unset( $GLOBALS['site_transients']['update_plugins']->response['galeria/galeria.php'] );
$GLOBALS['site_transients']['update_plugins']->response['formularios/formularios.php'] = (object) array( 'new_version' => '6.0', 'package' => 'https://downloads.wordpress.org/plugin/formularios.6.0.zip' );
$GLOBALS['plugins']['formularios/formularios.php']['Version'] = '5.9';
list( $cid, $card ) = $propose( array( 'action' => 'update', 'type' => 'theme', 'name' => 'Clásico' ), 'actualiza el tema' );
$approve( $cid, $card );
check( array( 'theme', array( 'clasico' ) ) === end( $GLOBALS['upgrades'] ), 'P4: los temas se actualizan con su actualizador' );

/* ---------------- P5: instalar sólo del directorio oficial ---------------- */
list( $cid, $card ) = $propose( array( 'action' => 'install', 'slug' => 'reservas-simples' ), 'instala Reservas Simples' );
check( $card && false !== strpos( (string) $card['text'], 'Voy a instalar el complemento «Reservas Simples» del directorio oficial de WordPress.' ) && false !== strpos( (string) $card['text'], 'apagado' ) && $plain( $card['text'] ), 'P5: la tarjeta de instalar: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
check( empty( $GLOBALS['installs'] ), 'P5: antes de «Sí» no se instala' );
$approve( $cid, $card );
check( array( 'plugin', 'https://downloads.wordpress.org/plugin/reservas-simples.2.4.zip' ) === end( $GLOBALS['installs'] ) && ! is_plugin_active( 'reservas-simples/reservas-simples.php' ), 'P5: se instaló del directorio oficial y quedó apagado' );
list( , $card, $tool ) = $propose( array( 'action' => 'install', 'slug' => 'reservas-pro' ), 'instala Reservas Pro' );
check( null === $card && 1 === count( $GLOBALS['installs'] ) && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'directorio oficial' ), 'P5: un paquete de otro lado no se instala: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
list( , $card, $tool ) = $propose( array( 'action' => 'install', 'name' => 'Galería Bonita' ), 'instala la galería' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'ya está instalado' ), 'P5: lo ya instalado no se reinstala' );
list( $cid, $card ) = $propose( array( 'action' => 'install', 'type' => 'theme', 'name' => 'Aurora' ), 'instala el tema Aurora' );
$approve( $cid, $card );
check( array( 'theme', 'https://downloads.wordpress.org/theme/aurora.1.4.zip' ) === end( $GLOBALS['installs'] ) && 'clasico' === get_stylesheet(), 'P5: un tema se instala por su nombre exacto y no se activa solo' );

/* ---------------- P6: activar un tema ---------------- */
list( $cid, $card ) = $propose( array( 'action' => 'switch_theme', 'name' => 'Moderno' ), 'pon el tema Moderno' );
check( $card && 0 === strpos( (string) $card['text'], 'Voy a cambiar el tema de tu sitio: de «Clásico» a «Moderno».' ) && false !== strpos( (string) $card['text'], 'cómo se ve todo tu sitio' ) && true === $card['undo'], 'P6: la tarjeta avisa que cambia cómo se ve el sitio: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
check( 'clasico' === get_stylesheet(), 'P6: antes de «Sí» no cambia' );
$approve( $cid, $card );
check( 'moderno' === get_stylesheet(), 'P6: al confirmar cambia' );
$change = (string) ( $sent()['datos']['change_id'] ?? '' );
list( , $card ) = $propose( array( 'action' => 'undo', 'change_id' => $change ), 'regresa el tema', $cid );
check( $card && false !== strpos( (string) $card['text'], 'su tema de antes, «Clásico»' ), 'P6: deshacer: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$approve( $cid, $card );
check( 'clasico' === get_stylesheet(), 'P6: deshecho' );
list( , $card, $tool ) = $propose( array( 'action' => 'switch_theme', 'name' => 'Hijo Sin Padre' ), 'pon el hijo' );
check( null === $card && 'clasico' === get_stylesheet() && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'incompleto' ), 'P6: un tema roto no se activa' );

/* ---------------- P7: permisos negados ---------------- */
$GLOBALS['user'] = 2; // Edita entradas, nada de complementos ni temas.
check( ! $ability()->check_permissions( array( 'action' => 'list' ) ), 'P7: quien no maneja complementos ni temas no puede ni listar' );
$GLOBALS['user'] = 3; // Activa complementos y cambia el tema, pero no instala ni actualiza.
list( , $card, $tool ) = $propose( array( 'action' => 'update', 'name' => 'Formularios de Contacto' ), 'actualiza formularios' );
check( null === $card && 'permiso' === ( $sent()['motivo'] ?? '' ), 'P7: sin update_plugins no hay tarjeta: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
list( , $card ) = $propose( array( 'action' => 'install', 'slug' => 'reservas-simples' ), 'instala' );
check( null === $card && 'permiso' === ( $sent()['motivo'] ?? '' ), 'P7: sin install_plugins tampoco' );
list( , $card ) = $propose( array( 'action' => 'activate', 'name' => 'Galería Bonita' ), 'activa la galería' );
check( null !== $card, 'P7: con activate_plugins sí activa' );
$GLOBALS['users'][3]['caps'] = array( 'read', 'edit_posts', 'activate_plugins', 'activate_plugin' );
list( , $card ) = $propose( array( 'action' => 'switch_theme', 'name' => 'Moderno' ), 'cambia el tema' );
check( null === $card && 'permiso' === ( $sent()['motivo'] ?? '' ), 'P7: sin switch_themes no cambia el tema' );
$GLOBALS['user'] = 1;

/* ---------------- P8: multisitio ---------------- */
$GLOBALS['multisite']      = true;
$GLOBALS['network_active'] = array( 'formularios/formularios.php' );
list( , $card, $tool ) = $propose( array( 'action' => 'deactivate', 'name' => 'Formularios de Contacto' ), 'apaga formularios' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'toda la red' ), 'P8: lo activado para toda la red no se desactiva desde un sitio: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
list( , $card, $tool ) = $propose( array( 'action' => 'activate', 'name' => 'Mapa de la Red' ), 'activa el mapa' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'toda la red' ), 'P8: lo que sólo es de red no se activa en un sitio' );
$GLOBALS['not_allowed'] = array( 'moderno' );
list( , $card, $tool ) = $propose( array( 'action' => 'switch_theme', 'name' => 'Moderno' ), 'pon Moderno' );
check( null === $card && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'no está habilitado' ), 'P8: un tema no habilitado en la red no se activa' );
$GLOBALS['multisite'] = false; $GLOBALS['network_active'] = array(); $GLOBALS['not_allowed'] = array();

/* ---------------- P9: DISALLOW_FILE_MODS ---------------- */
$GLOBALS['file_mods'] = false; // Como el núcleo con DISALLOW_FILE_MODS (wp_is_file_mod_allowed()).
list( , $card, $tool ) = $propose( array( 'action' => 'update', 'name' => 'Formularios de Contacto' ), 'actualiza formularios' );
check( null === $card && 'blocked' === ( $tool['status'] ?? '' ) && 'ajuste' === ( $sent()['motivo'] ?? '' ) && false !== strpos( (string) ( $tool['detail'] ?? '' ), 'nadie pueda instalar ni actualizar' ), 'P9: con los cambios de archivos prohibidos no actualiza y lo dice en llano: ' . json_encode( $tool, JSON_UNESCAPED_UNICODE ) );
list( , $card ) = $propose( array( 'action' => 'install', 'slug' => 'reservas-simples' ), 'instala' );
check( null === $card && 'ajuste' === ( $sent()['motivo'] ?? '' ), 'P9: ni instala' );
list( , $card ) = $propose( array( 'action' => 'activate', 'name' => 'Galería Bonita' ), 'activa la galería' );
check( null !== $card, 'P9: activar sí sigue' );
$GLOBALS['file_mods'] = true;
define( 'DISALLOW_FILE_MODS', true );
list( , $card ) = $propose( array( 'action' => 'update', 'name' => 'Formularios de Contacto' ), 'actualiza formularios' );
check( null === $card && 'ajuste' === ( $sent()['motivo'] ?? '' ), 'P9: también con la constante DISALLOW_FILE_MODS' );

echo "OK ia-assistant-plugins: {$checks} comprobaciones\n";
