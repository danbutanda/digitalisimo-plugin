<?php
/**
 * La opción privada para vincular el MCP (D-0070: los secretos nunca a la vista; D-0071: una clave por uso):
 *   P1  el botón crea una contraseña de aplicación «mcp-vscode» del usuario actual y borra sólo SUS «mcp-vscode»
 *       anteriores (ni las otras del usuario ni las de otro usuario); cada pulsación crea una nueva;
 *   P2  sin nonce, con el nonce de otro sitio, sin POST, sin permiso (manage_options y el permiso sobre su propio
 *       usuario) o con las contraseñas de aplicación apagadas → error y nada creado ni borrado;
 *   P3  la respuesta lleva `Cache-Control: no-store` (también la de error) y la clave sólo viaja en ella: nunca en el
 *       HTML de la pantalla ni en una opción;
 *   P4  la pantalla trae «Crear clave privada para VS Code», «Copiar clave» (oculto hasta tener clave), el comando
 *       `wp-clave-guardar <dominio> <usuario>` con el dominio del sitio (sin esquema, sin barra final, sin «www.», sin
 *       alias) y el usuario actual con su escape de shell, el usuario que se usará y la explicación en llano; el prompt
 *       de siempre sigue igual; con el prompt oculto, la opción privada sigue;
 *   P5  primero crea y luego borra por uuid, nunca la nueva; en una red, la clave es de cada sitio: crearla en un sitio
 *       no borra la «mcp-vscode» de otro sitio del mismo usuario.
 * Falla con el código anterior (no existía la opción privada). Uso: php tests/elements-mcp-clave-privada.php
 */
namespace Digitalisimo\Elements\Mcp {
	// Las cabeceras que manda el módulo (en la CLI `header()` no deja rastro): se capturan aquí.
	function header( $line, $replace = true, $code = 0 ) {
		$GLOBALS['t']['headers'][] = $line;
	}
}

namespace {
	define( 'ABSPATH', __DIR__ . '/' );
	$checks = 0;
	function check( $ok, $message ) {
		global $checks;
		if ( ! $ok ) {
			fwrite( STDERR, "FALLA: $message\n" );
			exit( 1 );
		}
		++$checks;
	}
	$GLOBALS['t'] = array();
	function t_reset( array $over = array() ) {
		$GLOBALS['t'] = array_merge(
			array(
				'options'   => array(),
				'caps'      => array( 'manage_options', 'edit_user:7' ),
				'user'      => 7,
				'login'     => 'ana',
				'blog'      => 1,
				'home'      => 'https://tienda.test',
				'app_on'    => true,
				'multisite' => false,
				'ops'       => array(),
				'filters'   => array(),
				'actions'   => array(),
				'headers'   => array(),
				'sent'      => array(),
			),
			$over
		);
	}
	t_reset();
	function add_filter( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['t']['filters'][ $hook ][] = $cb; return true; }
	function add_action( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['t']['actions'][ $hook ][] = $cb; return true; }
	function apply_filters( $hook, $value, ...$args ) { return $value; }
	function get_option( $name, $default = false ) { return array_key_exists( $name, $GLOBALS['t']['options'] ) ? $GLOBALS['t']['options'][ $name ] : $default; }
	function update_option( $name, $value, $autoload = null ) { $GLOBALS['t']['options'][ $name ] = $value; return true; }
	function delete_option( $name ) { unset( $GLOBALS['t']['options'][ $name ] ); return true; }
	function is_multisite() { return $GLOBALS['t']['multisite']; }
	function get_current_network_id() { return 1; }
	function get_current_blog_id() { return $GLOBALS['t']['blog']; }
	// Las metacapacidades de las contraseñas de aplicación de WordPress se resuelven en edit_user del usuario dado.
	function current_user_can( $cap, ...$args ) {
		if ( in_array( $cap, array( 'create_app_password', 'delete_app_passwords', 'delete_app_password', 'edit_user' ), true ) ) {
			return in_array( 'edit_user:' . (int) ( $args[0] ?? 0 ), $GLOBALS['t']['caps'], true );
		}
		return in_array( $cap, $GLOBALS['t']['caps'], true );
	}
	function get_current_user_id() { return $GLOBALS['t']['user']; }
	function wp_get_current_user() { return (object) array( 'ID' => $GLOBALS['t']['user'], 'user_login' => $GLOBALS['t']['login'] ); }
	function wp_is_application_passwords_available_for_user( $user ) { return $GLOBALS['t']['app_on']; }
	function is_wp_error( $v ) { return $v instanceof WP_Error; }
	class WP_Error { public $code; public $message; public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; } public function get_error_code() { return $this->code; } }
	class WP_REST_Response { public $data; public $status; public function __construct( $d = null, $s = 200 ) { $this->data = $d; $this->status = $s; } }
	// Las contraseñas de aplicación de WordPress, en memoria (por usuario: uuid, nombre y la clave en claro para comprobar).
	class WP_Application_Passwords {
		public static $store = array();
		public static $n     = 0;
		public static $fail  = false;
		public static function create_new_application_password( $user_id, $args = array() ) {
			if ( self::$fail ) {
				return new WP_Error( 'db_error', 'x' );
			}
			++self::$n;
			$password = 'Clave' . self::$n . 'xYz' . str_repeat( (string) self::$n, 14 );
			$item     = array( 'uuid' => 'uuid-' . self::$n, 'app_id' => $args['app_id'] ?? '', 'name' => $args['name'], 'password' => $password );
			$GLOBALS['t']['ops'][] = 'create:' . $item['uuid'];
			self::$store[ $user_id ][] = $item;
			return array( $password, $item );
		}
		public static function get_user_application_passwords( $user_id ) {
			return self::$store[ $user_id ] ?? array();
		}
		public static function delete_application_password( $user_id, $uuid ) {
			foreach ( self::$store[ $user_id ] ?? array() as $i => $item ) {
				if ( $item['uuid'] === $uuid ) {
					$GLOBALS['t']['ops'][] = 'delete:' . $uuid;
					unset( self::$store[ $user_id ][ $i ] );
					self::$store[ $user_id ] = array_values( self::$store[ $user_id ] );
					return true;
				}
			}
			return new WP_Error( 'application_password_not_found', 'x' );
		}
		public static function names( $user_id ) {
			return array_map( function ( $i ) { return $i['name']; }, self::get_user_application_passwords( $user_id ) );
		}
		public static function all_passwords() {
			$out = array();
			foreach ( self::$store as $items ) {
				foreach ( $items as $i ) {
					$out[] = $i['password'];
				}
			}
			return $out;
		}
	}
	function rest_url( $path = '' ) { return $GLOBALS['t']['home'] . '/wp-json/' . $path; }
	function home_url( $path = '' ) { return $GLOBALS['t']['home'] . $path; }
	function admin_url( $path = '' ) { return 'https://tienda.test/wp-admin/' . $path; }
	function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
	function sanitize_title( $t ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $t ) ), '-' ); }
	function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
	function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
	function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
	function esc_textarea( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
	function esc_url( $u ) { return (string) $u; }
	function add_query_arg( array $args, $url ) { return $url . '?' . http_build_query( $args ); }
	function wp_nonce_field( $action ) { echo '<input type="hidden" name="_wpnonce" value="nonce:' . esc_attr( $action ) . '">'; }
	function wp_create_nonce( $action ) { return 'nonce:' . $action; }
	function wp_verify_nonce( $nonce, $action ) { return 'nonce:' . $action === $nonce; }
	function sanitize_text_field( $v ) { return trim( (string) $v ); }
	function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $v ) ); }
	function wp_unslash( $v ) { return $v; }
	function nocache_headers() { $GLOBALS['t']['headers'][] = 'nocache_headers()'; }
	class T_Sent extends Exception {}
	function wp_send_json( $body, $status = null ) {
		$GLOBALS['t']['sent'][] = array( 'body' => $body, 'status' => $status );
		throw new T_Sent( 'sent' );
	}

	require __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-mcp/class-access.php';
	$A = 'Digitalisimo\\Elements\\Mcp\\Access';
	$P = 'WP_Application_Passwords';

	/** Pulsa el botón: el manejador AJAX completo (cabeceras y JSON). Devuelve lo enviado. */
	function press( $A ) {
		$GLOBALS['t']['headers'] = array();
		$GLOBALS['t']['sent']    = array();
		try {
			$A::handle_private_key();
			check( false, 'El manejador debía terminar con wp_send_json.' );
		} catch ( T_Sent $e ) { /* fin de la respuesta */ }
		check( 1 === count( $GLOBALS['t']['sent'] ), 'Una sola respuesta JSON.' );
		return $GLOBALS['t']['sent'][0];
	}
	function no_store() {
		foreach ( $GLOBALS['t']['headers'] as $h ) {
			if ( preg_match( '/^Cache-Control:.*\bno-store\b/i', $h ) ) {
				return true;
			}
		}
		return false;
	}
	function render_html( $A ) {
		ob_start();
		$A::render( false );
		return (string) ob_get_clean();
	}

	// ------------------------------------------------------------------------------------------------- P1
	$A::reset();
	$A::init();
	check( 'mcp-vscode' === $A::APP_NAME, 'P1: la contraseña se llama exactamente «mcp-vscode».' );
	check( isset( $GLOBALS['t']['actions'][ 'wp_ajax_' . $A::ACTION_KEY ] ) && ! isset( $GLOBALS['t']['actions'][ 'wp_ajax_nopriv_' . $A::ACTION_KEY ] ), 'P1: el botón va por admin-ajax sólo con sesión iniciada.' );
	$P::$store = array(
		7 => array(
			array( 'uuid' => 'old-1', 'name' => 'mcp-vscode', 'password' => 'ViejaUno' ),
			array( 'uuid' => 'old-2', 'name' => 'mcp-vscode', 'password' => 'ViejaDos' ),
			array( 'uuid' => 'keep-a', 'name' => 'mcp-claude-desktop', 'password' => 'OtraDeAna' ),
			array( 'uuid' => 'keep-b', 'name' => 'MCP-VSCODE copia', 'password' => 'Parecida' ),
		),
		9 => array( array( 'uuid' => 'other-1', 'name' => 'mcp-vscode', 'password' => 'DeOtroUsuario' ) ),
	);
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST                     = array( '_wpnonce' => 'nonce:' . $A::private_key_nonce_action() );
	$sent                      = press( $A );
	check( 200 === $sent['status'] && true === $sent['body']['success'], 'P1: responde con éxito: ' . json_encode( $sent ) );
	$first = $sent['body']['data']['password'];
	check( is_string( $first ) && '' !== $first && in_array( $first, $P::all_passwords(), true ), 'P1: la respuesta trae la clave recién creada.' );
	check( array( 'mcp-claude-desktop', 'MCP-VSCODE copia', 'mcp-vscode' ) === $P::names( 7 ), 'P1: borra las «mcp-vscode» anteriores del usuario y deja las otras: ' . json_encode( $P::names( 7 ) ) );
	check( 1 === count( $P::$store[7] ) - 2 && 'uuid-1' === $P::$store[7][2]['uuid'], 'P1: queda una sola «mcp-vscode», la nueva.' );
	check( array( 'create:uuid-1', 'delete:old-1', 'delete:old-2' ) === $GLOBALS['t']['ops'], 'P5: primero crea la nueva y luego borra las viejas por uuid: ' . json_encode( $GLOBALS['t']['ops'] ) );
	check( array( array( 'uuid' => 'other-1', 'name' => 'mcp-vscode', 'password' => 'DeOtroUsuario' ) ) === $P::$store[9], 'P1: la «mcp-vscode» de otro usuario no se toca.' );
	$sent   = press( $A );
	$second = $sent['body']['data']['password'];
	check( $second !== $first && ! in_array( $first, $P::all_passwords(), true ) && in_array( $second, $P::all_passwords(), true ), 'P1: cada pulsación crea una nueva y borra la anterior.' );
	check( 1 === count( array_keys( $P::names( 7 ), 'mcp-vscode', true ) ) && 4 === count( $P::all_passwords() ), 'P1: sigue habiendo una sola «mcp-vscode» del usuario; las demás intactas.' );

	// ------------------------------------------------------------------------------------------------- P2
	$before = $P::$store;
	$n      = $P::$n;
	$cases  = array(
		'sin nonce'                => array( array(), 'POST', array( 'manage_options', 'edit_user:7' ) ),
		'nonce vacío'              => array( array( '_wpnonce' => '' ), 'POST', array( 'manage_options', 'edit_user:7' ) ),
		'nonce de otro sitio'      => array( array( '_wpnonce' => 'nonce:' . $A::ACTION_KEY . '|2' ), 'POST', array( 'manage_options', 'edit_user:7' ) ),
		'nonce del otro formulario' => array( array( '_wpnonce' => 'nonce:' . $A::nonce_action() ), 'POST', array( 'manage_options', 'edit_user:7' ) ),
		'por GET'                  => array( array( '_wpnonce' => 'nonce:' . $A::private_key_nonce_action() ), 'GET', array( 'manage_options', 'edit_user:7' ) ),
		'sin manage_options'       => array( array( '_wpnonce' => 'nonce:' . $A::private_key_nonce_action() ), 'POST', array( 'edit_user:7' ) ),
		'sin permiso sobre su usuario' => array( array( '_wpnonce' => 'nonce:' . $A::private_key_nonce_action() ), 'POST', array( 'manage_options', 'edit_user:9' ) ),
	);
	foreach ( $cases as $label => $case ) {
		$_POST                     = $case[0];
		$_SERVER['REQUEST_METHOD'] = $case[1];
		$GLOBALS['t']['caps']      = $case[2];
		$sent                      = press( $A );
		check( false === $sent['body']['success'] && $sent['status'] >= 400 && ! isset( $sent['body']['data']['password'] ), "P2: $label → error: " . json_encode( $sent ) );
		check( '' !== (string) ( $sent['body']['data']['message'] ?? '' ), "P2: $label → con un mensaje en llano." );
		check( $before === $P::$store && $n === $P::$n, "P2: $label → nada creado ni borrado." );
		check( no_store(), "P2: $label → la respuesta de error también lleva no-store." );
	}
	$_POST                     = array( '_wpnonce' => 'nonce:' . $A::private_key_nonce_action() );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$GLOBALS['t']['caps']      = array( 'manage_options', 'edit_user:7' );
	$GLOBALS['t']['app_on']    = false;
	$sent                      = press( $A );
	check( false === $sent['body']['success'] && $before === $P::$store && $n === $P::$n, 'P2: con las contraseñas de aplicación apagadas para el usuario → error y nada creado.' );
	$GLOBALS['t']['app_on'] = true;
	$P::$fail               = true;
	$sent                   = press( $A );
	check( false === $sent['body']['success'] && $before === $P::$store, 'P2: si WordPress no la crea → error y las anteriores siguen (primero se crea, luego se borra).' );
	$P::$fail = false;

	// ------------------------------------------------------------------------------------------------- P3
	$sent = press( $A );
	$key  = $sent['body']['data']['password'];
	check( no_store(), 'P3: la respuesta con la clave lleva Cache-Control: no-store: ' . json_encode( $GLOBALS['t']['headers'] ) );
	$html = render_html( $A );
	foreach ( $P::all_passwords() as $pw ) {
		check( false === strpos( $html, $pw ), 'P3: el HTML de la pantalla nunca contiene una clave.' );
	}
	check( false === strpos( $html, $key ) && false === strpos( json_encode( $GLOBALS['t']['options'] ), $key ), 'P3: la clave no queda en la pantalla ni en una opción.' );
	check( false === strpos( $html, 'console.log' ), 'P3: sin console.log en la pantalla.' );

	// ------------------------------------------------------------------------------------------------- P4
	check( false !== strpos( $html, 'digitalisimo-mcp-private' ) && false !== strpos( $html, 'data-nonce="nonce:' . esc_attr( $A::private_key_nonce_action() ) . '"' ) && false !== strpos( $html, 'admin-ajax.php' ), 'P4: el botón con su nonce y su dirección.' );
	check( false !== strpos( $html, 'navigator.clipboard.writeText' ), 'P4: el script de la opción privada va en la pantalla.' );
	check( false !== strpos( $html, 'wp-clave-guardar tienda.test ana<' ), 'P4: el comando con el dominio del sitio y el usuario actual.' );
	check( false !== strpos( $html, 'En la terminal del servidor de la oficina corre este comando y pega la clave cuando te la pida (no se ve al escribir):' ), 'P4: la explicación en llano.' );
	check( false !== strpos( $html, '>Crear clave privada para VS Code</button>' ) && 1 === preg_match( '/<button[^>]*digitalisimo-mcp-private-copy[^>]*hidden>Copiar clave<\/button>/', $html ), 'P4: «Crear clave privada para VS Code» y «Copiar clave», oculto hasta tener clave.' );
	check( false !== strpos( $html, 'Usuario de WordPress que se usará: <code>ana</code>' ), 'P4: dice qué usuario de WordPress se usará.' );
	check( false === strpos( $html, '<textarea readonly rows="10" class="large-text code digitalisimo-mcp-private' ) && 0 === preg_match( '/digitalisimo-mcp-private[^"]*"[^>]*value=/', $html ), 'P4: la opción privada no trae textarea ni value.' );
	check( false !== strpos( $html, 'USUARIO_Y_CONTRASEÑA_EN_BASE64' ) && false !== strpos( $html, 'O pídeselo a tu agente con este prompt' ), 'P4: el prompt de siempre sigue en la pantalla.' );
	foreach ( array(
		'https://digitalisimo.lat'        => 'digitalisimo.lat',
		'https://digitalisimo.mx/'        => 'digitalisimo.mx',
		'http://www.ejemplo.com'          => 'ejemplo.com',
		'https://WWW.Ejemplo.org/'        => 'ejemplo.org',
		'https://wwwx.ejemplo.net'        => 'wwwx.ejemplo.net',
		'https://Ejemplo.com.mx/tienda/'  => 'ejemplo.com.mx',
	) as $home => $domain ) {
		$GLOBALS['t']['home'] = $home;
		check( 'wp-clave-guardar ' . $domain . ' ana' === $A::key_command(), "P4: $home → wp-clave-guardar $domain ana (sin esquema, sin barra, sin alias): " . $A::key_command() );
	}
	// El usuario, con el escape de shell correcto: sin comillas si es sencillo; entre comillas simples si no.
	$GLOBALS['t']['home'] = 'https://digitalisimo.lat';
	foreach ( array(
		'hola'               => 'hola',
		'ana.perez@correo.mx' => 'ana.perez@correo.mx',
		'Ana María'          => "'Ana María'",
		"o'neil"             => "'o'\\''neil'",
		'a$(rm -rf ~);`x`'   => "'a$(rm -rf ~);`x`'",
		'-n'                 => "'-n'",
	) as $login => $quoted ) {
		$GLOBALS['t']['login'] = $login;
		check( 'wp-clave-guardar digitalisimo.lat ' . $quoted === $A::key_command(), "P4: el usuario «{$login}» va como {$quoted}: " . $A::key_command() );
		$html = render_html( $A );
		check( false !== strpos( $html, '>' . esc_html( 'wp-clave-guardar digitalisimo.lat ' . $quoted ) . '<' ), "P4: y así, escapado para HTML, en la pantalla ({$login})." );
	}
	$GLOBALS['t']['login'] = "a'b<script>";
	$html                  = render_html( $A );
	check( false === strpos( $html, "<script>'" ) && false === strpos( $html, "b<script>" ), 'P4: un usuario con marcado no rompe la pantalla.' );
	$GLOBALS['t']['login'] = 'hola';
	$html                  = render_html( $A );
	check( false !== strpos( $html, 'wp-clave-guardar digitalisimo.lat hola<' ) && ! preg_match( '/wp-clave-guardar (lat|mx|daniel|fotovoltaicos|plomerito)\b/', $html ), 'P4: siempre el dominio completo, nunca el alias corto.' );
	check( "'admin
'" === $A::shell_arg( "admin\n" ) && "'x\$(id).com'" === $A::shell_arg( 'x$(id).com' ), 'P4: un salto de línea al final o un $( ) van entre comillas simples.' );
	$GLOBALS['t']['login'] = 'ana';
	// Con el prompt oculto, la opción privada sigue (es otra forma de vincular).
	$GLOBALS['t']['options'][ $A::PROMPT_OPTION ] = 'hidden';
	$html = render_html( $A );
	check( false === strpos( $html, 'mcpServers' ) && false !== strpos( $html, 'digitalisimo-mcp-private' ), 'P4: con el prompt oculto, la opción privada sigue.' );
	unset( $GLOBALS['t']['options'][ $A::PROMPT_OPTION ] );
	// Sin contraseñas de aplicación para el usuario, no hay botón: se explica por qué.
	$GLOBALS['t']['app_on'] = false;
	$html                   = render_html( $A );
	check( false === strpos( $html, 'digitalisimo-mcp-private-copy' ) && false !== strpos( $html, 'contraseñas de aplicación' ), 'P4: sin contraseñas de aplicación, sin botón y con el motivo.' );
	$GLOBALS['t']['app_on'] = true;
	// En la red, sólo la nota.
	ob_start();
	$A::render( true );
	$net = (string) ob_get_clean();
	check( false === strpos( $net, 'digitalisimo-mcp-private' ), 'P4: en la red no hay botón.' );

	// ------------------------------------------------------------------------------------------------- P5
	// En una red, cada sitio con su marca: crear la clave en el sitio 2 no borra la del sitio 1 (ni la de otro sitio sin
	// marca); volver a crearla en el sitio 2 sí borra la anterior del sitio 2.
	t_reset( array( 'multisite' => true, 'blog' => 1 ) );
	$A::reset();
	$A::init();
	$P::$store                 = array( 7 => array( array( 'uuid' => 'manual', 'app_id' => '', 'name' => 'mcp-vscode', 'password' => 'HechaAMano' ), array( 'uuid' => 'otra', 'app_id' => '', 'name' => 'mis-scripts', 'password' => 'OtraClave' ) ) );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST                     = array( '_wpnonce' => 'nonce:' . $A::private_key_nonce_action() );
	$site1                     = $A::site_app_id();
	check( 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $site1 ) && $site1 === $A::site_app_id(), 'P5: la marca del sitio es un UUID fijo: ' . $site1 );
	$k1 = press( $A )['body']['data']['password'];
	$GLOBALS['t']['blog'] = 2;
	$site2                = $A::site_app_id();
	check( $site1 !== $site2, 'P5: cada sitio tiene su propia marca.' );
	$_POST = array( '_wpnonce' => 'nonce:' . $A::private_key_nonce_action() );
	$k2    = press( $A )['body']['data']['password'];
	$all   = $P::all_passwords();
	check( in_array( $k1, $all, true ) && in_array( $k2, $all, true ) && in_array( 'HechaAMano', $all, true ) && in_array( 'OtraClave', $all, true ), 'P5: crear la clave del sitio 2 no borra la del sitio 1, ni otra «mcp-vscode» sin marca, ni las demás.' );
	$k2b = press( $A )['body']['data']['password'];
	$all = $P::all_passwords();
	check( ! in_array( $k2, $all, true ) && in_array( $k2b, $all, true ) && in_array( $k1, $all, true ) && 4 === count( $all ), 'P5: volver a crearla en el sitio 2 borra sólo la anterior del sitio 2: ' . json_encode( $P::$store[7] ) );
	$marks = array();
	foreach ( $P::$store[7] as $item ) {
		$marks[ $item['password'] ] = $item['app_id'];
	}
	check( $site1 === $marks[ $k1 ] && $site2 === $marks[ $k2b ], 'P5: cada clave lleva la marca de su sitio.' );
	// En un sitio solo, una «mcp-vscode» hecha a mano también se reemplaza (es la del usuario en ese sitio).
	t_reset();
	$P::$store = array( 7 => array( array( 'uuid' => 'manual', 'app_id' => '', 'name' => 'mcp-vscode', 'password' => 'HechaAMano' ) ) );
	$_POST     = array( '_wpnonce' => 'nonce:' . $A::private_key_nonce_action() );
	press( $A );
	check( array( 'mcp-vscode' ) === $P::names( 7 ) && ! in_array( 'HechaAMano', $P::all_passwords(), true ), 'P5: en un sitio solo se reemplaza cualquier «mcp-vscode» del usuario.' );

	echo "MCP, clave privada: $checks comprobaciones.\n";
}
