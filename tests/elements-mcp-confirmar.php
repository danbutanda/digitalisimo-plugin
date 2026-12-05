<?php
/**
 * Elements · por el MCP, lo delicado de la tienda, de Hosting y de Tienda pide un segundo paso (decisiones del dueño
 * del 2026-12-04: «las acciones delicadas por el MCP sí se pueden hacer, pero confirmando» y «todo lo que afecte las
 * finanzas se pregunta y se dice claro»). El mismo contrato que `tests/ia-mcp-confirmar.php`, en DIGITALÍSIMO Elements
 * (`Digitalisimo\Elements\Mcp\Confirm`) y sin depender de IA Tools. Sin WordPress ni WooCommerce (la REST de la tienda
 * es un despachador que anota cada petición) y con el modelo simulado.
 *
 * Primera parte, SIN IA Tools cargado:
 *   E1  las herramientas que cambian algo anuncian `confirm_code` (esquema, descripción y marca para el chat); informes
 *       y Skydropx (que tiene su propio código) no; las abilities entran por `Executor::call()`;
 *   E2  borrar un cliente, reembolsar, marcar reembolsado, cambiar la cuenta de banco de la tienda, borrar productos
 *       (uno o en lote) y deshacer: la primera llamada no llama a WooCommerce y devuelve el aviso en llano y un código;
 *       con él se hace; usado, de otros datos, de otra persona, vencido o inventado no sirve; a lo más 20 vivos;
 *   E3  lo que en el chat no lleva casilla sigue en una llamada; leer, simular, una entrada que no vale y una sin
 *       permiso responden lo de siempre, sin código;
 *   E4  clientes: nunca se cambia una contraseña, no se borra una cuenta que no es de un cliente (un administrador, una
 *       editora, la gerente de la tienda) ni la propia, y a esas cuentas no se les cambia el correo; tampoco por
 *       `Executor::run()` (el chat) ni en una simulación;
 *   E5  Hosting: registrar un pago manual, en dos pasos; cambiar ajustes y marcar un producto, en una llamada;
 *   E6  Tienda: todo lo que cambia algo, en dos pasos; leer y simular, en una llamada;
 *   E7  el código se gasta con una operación atómica: aunque una caché lo siga devolviendo y delete_transient() diga
 *       siempre que sí, no sirve dos veces; nunca queda guardado en claro;
 *   E8  la bitácora del MCP anota la primera llamada como pendiente de confirmar y la confirmada como hecha.
 * Segunda parte, CON IA Tools cargado:
 *   E9  la regla de cada módulo y la tarjeta del Asistente dicen lo mismo, llamada por llamada (la tarjeta es la
 *       fuente; la regla del módulo es su copia para los sitios sin IA Tools);
 *   E10 la primera respuesta lleva el texto y el aviso de la tarjeta;
 *   E11 en el chat nada cambia para la persona: tarjeta con casilla, sin casilla no se hace, con ella sí; el modelo no
 *       ve `confirm_code`; si algo cambió desde la tarjeta, no se hace; con un IA Tools anterior a este acuerdo, la
 *       tarjeta confirmada sigue valiendo;
 *   E12 simular no escribe: con `dry_run` ninguna escritura de la tienda le pide nada a WooCommerce ni guarda nada, y
 *       Hosting (que no simula) lo rechaza sin hacer nada.
 * Borrar sin llamarse «borrar» también va en dos pasos (E2 y E9): un lote que borra en cualquier herramienta,
 * `status: trash` en productos, cupones y reseñas, y cambiarle el tipo a un producto que tiene variaciones.
 * Falla con el código de 086d9bca (Elements 4.3.0.219): `Mcp\Confirm` no existe. Uso: php tests/elements-mcp-confirmar.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
function rest_get_authenticated_app_password() { return null; }
function wp_salt( $scheme = 'auth' ) { return 'sal-de-prueba'; }
function get_current_blog_id() { return 1; }
function user_can( $user, $cap ) { $id = is_object( $user ) ? (int) $user->ID : (int) $user; return in_array( $cap, $GLOBALS['users'][ $id ]['caps'] ?? array(), true ); }
function is_super_admin( $id = null ) { return in_array( (int) $id, $GLOBALS['supers'] ?? array(), true ); }
function add_option( $k, $v, $d = '', $autoload = null ) { if ( array_key_exists( $k, $GLOBALS['options'] ) ) return false; $GLOBALS['options'][ $k ] = $v; return true; }
$GLOBALS['transients'] = array();

$modules = dirname( __DIR__ ) . '/digitalisimo-elements/modules/';
require $modules . 'digitalisimo-mcp/class-confirm.php';
require $modules . 'digitalisimo-mcp/class-write-log.php';
require $modules . 'digitalisimo-woo/class-module.php';
\Digitalisimo\Elements\Woo\Module::register_autoloader();
foreach ( array( 'hosting', 'store' ) as $m ) {
	require $modules . 'digitalisimo-' . $m . '/mcp/class-tools.php';
	require $modules . 'digitalisimo-' . $m . '/mcp/class-executor.php';
}
use Digitalisimo\Elements\Mcp\Confirm;
use Digitalisimo\Elements\Mcp\Write_Log;
use Digitalisimo\Elements\Woo\Mcp\Tools as Woo_Tools;
use Digitalisimo\Elements\Woo\Mcp\Executor as Woo;
use Digitalisimo\Elements\Woo\Mcp\Delicate;
use Digitalisimo\Elements\Hosting\Mcp\Tools as Hosting_Tools;
use Digitalisimo\Elements\Hosting\Mcp\Executor as Hosting;
use Digitalisimo\Elements\Store\Mcp\Tools as Store_Tools;
use Digitalisimo\Elements\Store\Mcp\Executor as Store;

/* ---------------- El sitio: personas, la tienda (un despachador), Hosting y Tienda ---------------- */
$admin_caps = array( 'read', 'edit_posts', 'manage_options', 'manage_woocommerce', 'activate_plugins', 'list_users', 'edit_users', 'delete_users', 'create_users', 'create_customers', 'promote_users', 'edit_products', 'delete_products', 'publish_products', 'edit_others_products', 'edit_shop_orders', 'delete_shop_orders', 'publish_shop_orders', 'edit_others_shop_orders', 'edit_shop_coupons', 'delete_shop_coupons', 'publish_shop_coupons', 'edit_others_shop_coupons', 'manage_product_terms', 'edit_product_terms', 'delete_product_terms', 'moderate_comments', 'view_woocommerce_reports' );
$GLOBALS['users'] = array(
	1 => array( 'name' => 'Ana Admin', 'login' => 'ana', 'email' => 'ana@sitio.test', 'caps' => $admin_caps, 'roles' => array( 1 => array( 'administrator' ) ) ),
	2 => array( 'name' => 'Eli Editora', 'login' => 'eli', 'email' => 'eli@sitio.test', 'caps' => array( 'read', 'edit_posts' ), 'roles' => array( 1 => array( 'editor' ) ) ),
	3 => array( 'name' => 'Carla Cliente', 'login' => 'carla', 'email' => 'carla@correo.test', 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'customer' ) ) ),
	4 => array( 'name' => 'Beto Socio', 'login' => 'beto', 'email' => 'beto@sitio.test', 'caps' => $admin_caps, 'roles' => array( 1 => array( 'administrator' ) ) ),
	5 => array( 'name' => 'Saúl Suscrito', 'login' => 'saul', 'email' => 'saul@correo.test', 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'subscriber' ) ) ),
	6 => array( 'name' => 'Gema Gerente', 'login' => 'gema', 'email' => 'gema@sitio.test', 'caps' => array( 'read', 'manage_woocommerce', 'edit_shop_orders' ), 'roles' => array( 1 => array( 'shop_manager' ) ) ),
	7 => array( 'name' => 'Ciro Cliente', 'login' => 'ciro', 'email' => 'ciro@correo.test', 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'customer' ) ) ),
	8 => array( 'name' => 'Dora Dual', 'login' => 'dora', 'email' => 'dora@sitio.test', 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'customer', 'editor' ) ) ),
);
$GLOBALS['rest'] = array();
// Productos: el 40 y el 60 tienen variaciones (al cambiarles el tipo, WooCommerce las borra para siempre); el 50, no.
class Fake_Product {
	public $id, $type, $children;
	public function __construct( $id, $type, array $children = array() ) { $this->id = $id; $this->type = $type; $this->children = $children; }
	public function get_name() { return 'Producto ' . $this->id; }
	public function is_type( $type ) { return $type === $this->type; }
	public function get_children() { return $this->children; }
}
$GLOBALS['products'] = array( 40 => new Fake_Product( 40, 'variable', array( 41, 42, 43 ) ), 50 => new Fake_Product( 50, 'simple' ), 60 => new Fake_Product( 60, 'variable', array( 61 ) ) );
function wc_get_product( $id ) { return $GLOBALS['products'][ (int) $id ] ?? false; }
/** La REST de WooCommerce: anota la petición y responde bien. */
function shop( $method, $route, $query, $body ) {
	$GLOBALS['rest'][] = array( $method, $route, $query, $body );
	return array( 'POST' === $method ? 201 : 200, array( 'id' => 77, 'name' => 'Algo', 'code' => 'promo', 'settings' => array() ), array() );
}
/** Lo que se le pidió a WooCommerce que cambiara (todo menos leer). */
function wrote() { return array_values( array_filter( $GLOBALS['rest'], function ( $r ) { return 'GET' !== $r[0]; } ) ); }
function last_write() { $w = wrote(); return $w ? end( $w ) : null; }
/** Una llamada por el MCP a una herramienta de la tienda: por donde entra su ability. */
function woo( $tool, array $input ) { return Woo::call( $tool, $input, 'shop' ); }
function asks( $r ) { return is_array( $r ) && true === ( $r['needs_confirmation'] ?? null ) && false === ( $r['done'] ?? null ) && false === ( $r['success'] ?? null ) && 'needs_confirmation' === ( $r['code'] ?? '' ) && 1 === preg_match( '/^[a-f0-9]{16}$/', (string) ( $r['confirm_code'] ?? '' ) ); }
function code_of( $r ) { return is_array( $r ) ? (string) ( $r['confirm_code'] ?? '' ) : ''; }
function tj( $v ) { return is_wp_error( $v ) ? 'WP_Error ' . $v->get_error_code() . ': ' . $v->get_error_message() : json_encode( $v, JSON_UNESCAPED_UNICODE ); }
function rejected( $r ) { return is_wp_error( $r ) && 0 === strpos( $r->get_error_code(), 'digitalisimo_mcp_confirm_' ) && false !== strpos( $r->get_error_message(), 'No hice nada' ) && false !== strpos( $r->get_error_message(), 'confirm_code' ); }
function done( $r ) { return is_array( $r ) && empty( $r['needs_confirmation'] ) && ! isset( $r['confirm_code'] ); }
function stored() { return json_encode( array( $GLOBALS['options'], $GLOBALS['transients'], $GLOBALS['wpdb']->rows, $GLOBALS['rest'], $GLOBALS['model_calls'] ?? array() ), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR ); }

// DIGITALÍSIMO Hosting y DIGITALÍSIMO Tienda: lo justo para que sus herramientas existan.
class Digitalisimo_Hosting {
	public static function mcp_settings() { return array( 'ok' => true, 'settings' => array() ); }
	public static function mcp_update( $data ) { $GLOBALS['hosting'][] = array( 'update', $data ); return array( 'ok' => true, 'changed' => array_keys( (array) $data ) ); }
}
class Digitalisimo_Hosting_Provisioning {
	const SERVICES = array( 31 => array( 'domain' => 'cliente.mx', 'status' => 'active' ), 33 => array( 'domain' => 'baja.mx', 'status' => 'cancelled' ), 34 => array( 'domain' => 'otro.mx', 'status' => 'active' ) );
	public static function is_service( $id ) { return isset( self::SERVICES[ (int) $id ] ); }
	public static function svc( $id, $key ) { return self::SERVICES[ (int) $id ][ $key ] ?? ''; }
	public static function manual_payment( $service, $args ) {
		if ( ! self::is_service( $service ) ) return new WP_Error( 'digitalisimo_hosting_service', 'No existe ese servicio.', array( 'status' => 404 ) );
		if ( 'cancelled' === self::svc( $service, 'status' ) ) return new WP_Error( 'digitalisimo_hosting_service', 'El servicio está dado de baja: no se registra un pago.', array( 'status' => 400 ) );
		$GLOBALS['hosting'][] = array( 'manual-payment', $service, $args );
		return array( 'ok' => true, 'method' => $args['method'], 'months' => $args['months'], 'amount' => $args['amount'], 'domain_renewal' => 'none' );
	}
}
class Digitalisimo_Hosting_Products {
	public static function mark( $product, $tld, $kind ) { $GLOBALS['hosting'][] = array( 'mark', $product, $tld, $kind ); return array( 'ok' => true ); }
	public static function state() { return array( 'domains' => array() ); }
}
class Fake_Store_Modules {
	public static function overview() { return array(); }
	public static function can_toggle( $m ) { return true; }
	public static function is_loaded( $m ) { return true; }
	public static function enable( $m, $dry = false ) { if ( ! $dry ) $GLOBALS['store'][] = array( 'enable', $m ); return array( 'ok' => true, 'dry_run' => $dry ); }
	public static function disable( $m, $confirm = false, $dry = false ) { if ( ! $dry ) $GLOBALS['store'][] = array( 'disable', $m ); return array( 'ok' => true ); }
}
class Fake_Store_Api {
	public static function run( $action, $input ) { if ( empty( $input['dry_run'] ) && ! in_array( $action, array( 'list', 'get', 'changes', 'simulate', 'stats', 'lookup' ), true ) && ! ( 'settings' === $action && ! isset( $input['settings'] ) && ! array_key_exists( 'debug', $input ) ) ) $GLOBALS['store'][] = array( $action, $input ); return array( 'ok' => true, 'action' => $action ); }
}
class_alias( 'Fake_Store_Modules', 'Digitalisimo\\Store\\Modules' );
foreach ( Store_Tools::APIS as $api ) class_alias( 'Fake_Store_Api', $api );
$GLOBALS['hosting'] = array();
$GLOBALS['store']   = array();
check( Hosting_Tools::hosting_ready() && Store_Tools::store_ready() && array( 'modules', 'rules', 'addons', 'codes', 'offers', 'campaigns' ) === Store_Tools::available(), 'Hosting y Tienda están listos para la prueba' );
check( ! class_exists( 'Digitalisimo_AI_Confirm', false ) && ! class_exists( 'Digitalisimo_AI_Assistant_Card', false ), 'La primera parte corre sin IA Tools cargado' );

/* ---------------- E1: se anuncia en las que cambian algo ---------------- */
$defs = array();
foreach ( array( 'products', 'catalog', 'orders', 'customers', 'coupons', 'store-settings', 'reports' ) as $t ) $defs[ Woo_Tools::id( $t ) ] = Woo_Tools::definition( $t );
foreach ( Hosting_Tools::TOOLS as $t ) $defs[ Hosting_Tools::id( $t ) ] = Hosting_Tools::definition( $t );
foreach ( Store_Tools::TOOLS as $t ) $defs[ Store_Tools::id( $t ) ] = Store_Tools::definition( $t );
foreach ( $defs as $name => $def ) {
	$has = 'string' === ( $def['input_schema']['properties']['confirm_code']['type'] ?? '' );
	if ( 'digitalisimo-woo/reports' === $name ) {
		check( ! $has && false === strpos( $def['description'], 'confirm_code' ) && ! isset( $def['meta']['digitalisimo']['confirm'] ), 'E1: los informes, que sólo leen, no lo llevan' );
		continue;
	}
	check( $has && false !== strpos( $def['description'], 'dos pasos' ) && false !== strpos( $def['description'], 'confirm_code' ), 'E1: ' . $name . ' anuncia confirm_code en su esquema y su descripción' );
	check( ! in_array( 'confirm_code', (array) ( $def['input_schema']['required'] ?? array() ), true ) && false === ( $def['input_schema']['additionalProperties'] ?? null ), 'E1: sin hacerlo obligatorio y con el esquema cerrado en ' . $name );
	check( 'confirm_code' === ( $def['meta']['digitalisimo']['confirm']['field'] ?? '' ) && Confirm::NOTE === ( $def['meta']['digitalisimo']['confirm']['note'] ?? '' ) && true === Confirm::covers( $name ), 'E1: ' . $name . ' lleva la marca con la que el chat no se lo enseña a su modelo' );
}
check( true === ( $defs['digitalisimo-woo/products']['meta']['digitalisimo']['dry_run'] ?? null ) && true === ( $defs['digitalisimo-store/rules']['meta']['digitalisimo']['dry_run'] ?? null ), 'E1: la marca no pisa lo que ya anunciaban (dry_run)' );
check( ! isset( Woo_Tools::input_schema( 'customers' )['properties']['confirm_code'] ), 'E1: el esquema que lee el enrutador no lo lleva: el código se quita antes' );
foreach ( array( 'woo', 'hosting', 'store' ) as $m ) {
	$src = (string) file_get_contents( $modules . 'digitalisimo-' . $m . '/mcp/class-ability.php' );
	check( false !== strpos( $src, 'Executor::call( $this->tool, $input )' ) && false === strpos( $src, 'Executor::run(' ), 'E1: la ability de ' . $m . ' entra por Executor::call()' );
}
$skydropx = (string) file_get_contents( $modules . 'digitalisimo-woo/mcp/class-skydropx-labels.php' );
check( false !== strpos( $skydropx, 'private static function take_code' ) && false === strpos( $skydropx, 'Mcp\\Confirm' ) && null === Woo::confirm_spec( 'skydropx', array( 'action' => 'create_label', 'order_id' => 5 ) ), 'E1: las guías de Skydropx siguen con su propio código, sin pasar por aquí' );

/* ---------------- E2: lo delicado de la tienda, en dos pasos ---------------- */
// Borrar la cuenta de un cliente.
$in = array( 'action' => 'delete', 'customer_id' => 3, 'force' => true );
$r1 = woo( 'customers', $in );
check( array() === wrote(), 'E2: la primera llamada no le pide nada a WooCommerce' );
check( asks( $r1 ) && false !== strpos( (string) $r1['text'], 'Voy a borrar la cuenta del cliente «Carla Cliente»' ) && false !== strpos( (string) $r1['final'], 'para siempre' ) && false === $r1['can_undo'] && 15 === $r1['expires_in_minutes'] && false !== strpos( (string) $r1['notice'], 'No hice nada' ), 'E2: dice en llano a quién borra, que es para siempre y cómo seguir: ' . tj( $r1 ) );
check( false === strpos( stored(), code_of( $r1 ) ), 'E2: el código no queda guardado en claro' );
$r2 = woo( 'customers', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( done( $r2 ) && array( 'DELETE', '/wc/v3/customers/3', array( 'force' => true ), null ) === last_write(), 'E2: con el código se borra: ' . tj( $r2 ) );
$GLOBALS['rest'] = array();
$r3 = woo( 'customers', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( rejected( $r3 ) && array() === wrote(), 'E2: el mismo código no sirve otra vez: ' . tj( $r3 ) );
// Otros datos: otra cuenta.
$r1  = woo( 'customers', $in );
$bad = woo( 'customers', array( 'customer_id' => 7, 'confirm_code' => code_of( $r1 ) ) + $in );
check( rejected( $bad ) && array() === wrote(), 'E2: un código pedido para un cliente no sirve para otro: ' . tj( $bad ) );
$bad = woo( 'customers', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( rejected( $bad ) && array() === wrote(), 'E2: y se gasta al fallar' );
// A dónde pasa su contenido es parte de lo confirmado.
$r1  = woo( 'customers', $in + array( 'reassign' => 1 ) );
$bad = woo( 'customers', $in + array( 'reassign' => 4, 'confirm_code' => code_of( $r1 ) ) );
check( asks( $r1 ) && rejected( $bad ) && array() === wrote(), 'E2: ni con otro destino para su contenido' );
// De otra persona.
$r1 = woo( 'customers', $in );
$GLOBALS['user'] = 4;
$bad = woo( 'customers', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( rejected( $bad ) && false !== strpos( $bad->get_error_message(), 'otra persona' ) && array() === wrote(), 'E2: el código de otra persona no sirve: ' . tj( $bad ) );
$GLOBALS['user'] = 1;
$r2 = woo( 'customers', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( done( $r2 ) && 1 === count( wrote() ), 'E2: y no se gastó: quien lo pidió todavía lo puede usar' );
$GLOBALS['rest'] = array();
// Algo cambió en el sitio: la cuenta ya no es la que se mostró.
$r1 = woo( 'customers', $in );
$GLOBALS['users'][3]['name'] = 'Carla Cambiada';
$bad = woo( 'customers', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( rejected( $bad ) && array() === wrote(), 'E2: si lo que se mostró ya no es lo que pasaría, el código no sirve: ' . tj( $bad ) );
$GLOBALS['users'][3]['name'] = 'Carla Cliente';
// Vencido.
$r1 = woo( 'customers', $in );
foreach ( $GLOBALS['transients'] as $k => $v ) if ( is_array( $v ) && isset( $v['expires'] ) ) $GLOBALS['transients'][ $k ]['expires'] = time() - 1;
$bad = woo( 'customers', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( rejected( $bad ) && array() === wrote(), 'E2: un código vencido no sirve: ' . tj( $bad ) );
foreach ( array( 'abc', '0123456789abcdef', 'SI', 12345 ) as $fake ) {
	$bad = woo( 'customers', $in + array( 'confirm_code' => $fake ) );
	check( rejected( $bad ) && array() === wrote(), 'E2: un código inventado («' . $fake . '») no sirve: ' . tj( $bad ) );
}
// Tope de códigos vivos por persona.
$first = woo( 'customers', $in );
$codes = array();
for ( $i = 0; $i < 30; $i++ ) $codes[] = code_of( woo( 'customers', $in ) );
$alive = count( array_filter( $GLOBALS['transients'], function ( $v ) { return is_array( $v ) && isset( $v['bind'] ); } ) );
check( 30 === count( array_unique( $codes ) ) && $alive > 0 && $alive <= 20, 'E2: cada llamada da un código distinto y quedan vivos a lo más 20 (' . $alive . ')' );
check( rejected( woo( 'customers', $in + array( 'confirm_code' => code_of( $first ) ) ) ) && array() === wrote(), 'E2: el más viejo ya no sirve' );

// Dinero: un reembolso que devuelve el dinero, uno que sólo se anota y marcar un pedido como reembolsado.
$in = array( 'action' => 'create', 'resource' => 'refund', 'order_id' => 12, 'api_refund' => true, 'data' => array( 'amount' => '500.00', 'reason' => 'No llegó' ) );
$r1 = woo( 'orders', $in );
check( asks( $r1 ) && array() === wrote() && false !== strpos( (string) $r1['text'], 'reembolso de $500.00 en el pedido 12' ) && false !== strpos( (string) $r1['final'], 'Se le devuelve el dinero al cliente' ) && false !== strpos( (string) $r1['confirm_label'], 'devuelve el dinero' ), 'E2: un reembolso dice cuánto, de qué pedido y que el dinero se devuelve: ' . tj( $r1 ) );
$bad = woo( 'orders', array( 'data' => array( 'amount' => '5000.00', 'reason' => 'No llegó' ), 'confirm_code' => code_of( $r1 ) ) + $in );
check( rejected( $bad ) && array() === wrote(), 'E2: el código de $500 no sirve para $5,000: ' . tj( $bad ) );
$r1 = woo( 'orders', $in );
$r2 = woo( 'orders', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( done( $r2 ) && 'POST' === last_write()[0] && '/wc/v3/orders/12/refunds' === last_write()[1] && true === last_write()[3]['api_refund'] && '500.00' === last_write()[3]['amount'], 'E2: con el código se registra y se devuelve: ' . tj( last_write() ) );
$GLOBALS['rest'] = array();
$r1 = woo( 'orders', array( 'action' => 'create', 'resource' => 'refund', 'order_id' => 12, 'data' => array( 'amount' => '80' ) ) );
check( asks( $r1 ) && array() === wrote() && false !== strpos( (string) $r1['final'], 'no se le devuelve dinero' ), 'E2: uno que sólo se anota también pregunta, y dice que no mueve dinero: ' . tj( $r1 ) );
$in = array( 'action' => 'update', 'order_id' => 12, 'data' => array( 'status' => 'wc-refunded' ) );
$r1 = woo( 'orders', $in );
$r2 = woo( 'orders', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( asks( $r1 ) && false !== strpos( (string) $r1['text'], 'el pedido 12 como «Reembolsado»' ) && done( $r2 ) && 'PUT' === last_write()[0], 'E2: marcar un pedido como reembolsado, en dos pasos: ' . tj( $r1 ) );
$GLOBALS['rest'] = array();

// La cuenta de banco y los datos de pago de la tienda.
$in = array( 'action' => 'update', 'resource' => 'payment_gateway', 'gateway_id' => 'bacs', 'data' => array( 'settings' => array( 'account_details' => array( array( 'account_name' => 'Otro Titular', 'bank_name' => 'Banco X', 'account_number' => '111222333' ) ) ) ) );
$r1 = woo( 'store-settings', $in );
check( asks( $r1 ) && array() === wrote() && false !== strpos( (string) $r1['text'], 'forma de pago «bacs»' ) && false !== strpos( (string) $r1['text'], 'cuenta de banco' ) && false !== strpos( (string) $r1['final'], 'revisa que la cuenta sea la tuya' ), 'E2: cambiar la cuenta de banco de la tienda pregunta y lo dice claro: ' . tj( $r1 ) );
$bad = woo( 'store-settings', array( 'data' => array( 'settings' => array( 'account_details' => array( array( 'account_name' => 'Un Tercero', 'bank_name' => 'Banco X', 'account_number' => '999' ) ) ) ), 'confirm_code' => code_of( $r1 ) ) + $in );
check( rejected( $bad ) && array() === wrote(), 'E2: el código de una cuenta no sirve para poner otra: ' . tj( $bad ) );
$r1 = woo( 'store-settings', $in );
$r2 = woo( 'store-settings', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( done( $r2 ) && 'PUT' === last_write()[0] && '/wc/v3/payment_gateways/bacs' === last_write()[1] && '111222333' === last_write()[3]['settings']['account_details'][0]['account_number'], 'E2: con el código se cambia: ' . tj( last_write() ) );
$GLOBALS['rest'] = array();
$r1 = woo( 'store-settings', array( 'action' => 'update', 'resource' => 'payment_gateway', 'gateway_id' => 'mercadopago', 'data' => array( 'settings' => array( 'access_token' => 'APP_USR-SECRETO-123' ) ) ) );
check( asks( $r1 ) && false === strpos( tj( $r1 ), 'SECRETO' ) && false !== strpos( (string) $r1['text'], 'access_token' ), 'E2: una clave de una forma de pago pregunta, sin repetir su valor: ' . tj( $r1 ) );

// Borrar productos (a la papelera, para siempre y en lote) y deshacer un cambio.
$in = array( 'action' => 'delete', 'product_id' => 40 );
$r1 = woo( 'products', $in );
check( asks( $r1 ) && array() === wrote() && false !== strpos( (string) $r1['text'], 'el producto 40' ) && false !== strpos( (string) $r1['final'], 'papelera' ), 'E2: mandar un producto a la papelera pregunta: ' . tj( $r1 ) );
$bad = woo( 'products', $in + array( 'force' => true, 'confirm_code' => code_of( $r1 ) ) );
check( rejected( $bad ) && array() === wrote(), 'E2: el código de la papelera no sirve para borrarlo para siempre: ' . tj( $bad ) );
$r1 = woo( 'products', $in + array( 'force' => true ) );
$r2 = woo( 'products', $in + array( 'force' => true, 'confirm_code' => code_of( $r1 ) ) );
check( asks( $r1 ) && false !== strpos( (string) $r1['final'], 'para siempre' ) && done( $r2 ) && array( 'DELETE', '/wc/v3/products/40', array( 'force' => true ), null ) === last_write(), 'E2: borrarlo para siempre, en dos pasos: ' . tj( $r2 ) );
$GLOBALS['rest'] = array();
$in = array( 'action' => 'batch', 'force' => true, 'data' => array( 'delete' => array( 41, 42, 43 ) ) );
$r1 = woo( 'products', $in );
$r2 = woo( 'products', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( asks( $r1 ) && false !== strpos( (string) $r1['text'], '3 productos' ) && done( $r2 ) && '/wc/v3/products/batch' === last_write()[1] && array( 41, 42, 43 ) === last_write()[3]['delete'], 'E2: un lote que borra, en dos pasos: ' . tj( $r1 ) );
$GLOBALS['rest'] = array();
$made = woo( 'coupons', array( 'action' => 'create', 'data' => array( 'code' => 'promo', 'amount' => '10' ) ) );
$in   = array( 'action' => 'undo', 'change_id' => (string) ( $made['change']['id'] ?? '' ) );
$GLOBALS['rest'] = array();
$r1   = woo( 'coupons', $in );
check( done( $made ) && asks( $r1 ) && array() === $GLOBALS['rest'] && false !== strpos( (string) $r1['final'], 'se borra' ), 'E2: deshacer un cambio (si fue crear algo, lo borra) pregunta: ' . tj( $r1 ) );
$r2   = woo( 'coupons', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( ! Confirm::is_pending( $r2 ) && ! ( is_wp_error( $r2 ) && 0 === strpos( $r2->get_error_code(), 'digitalisimo_mcp_confirm_' ) ) && array() !== $GLOBALS['rest'], 'E2: con el código, deshacer sigue su camino: ' . tj( $r2 ) );
$GLOBALS['rest'] = array();
foreach ( array(
	array( 'catalog', array( 'action' => 'delete', 'resource' => 'category', 'term_id' => 9, 'force' => true ) ),
	array( 'catalog', array( 'action' => 'delete', 'resource' => 'review', 'review_id' => 9 ) ),
	array( 'orders', array( 'action' => 'delete', 'order_id' => 12 ) ),
	array( 'orders', array( 'action' => 'delete', 'resource' => 'refund', 'order_id' => 12, 'refund_id' => 3, 'force' => true ) ),
	array( 'orders', array( 'action' => 'delete', 'resource' => 'note', 'order_id' => 12, 'note_id' => 3, 'force' => true ) ),
	array( 'coupons', array( 'action' => 'delete', 'coupon_id' => 8 ) ),
	array( 'coupons', array( 'action' => 'batch', 'force' => true, 'data' => array( 'delete' => array( 8 ) ) ) ),
	array( 'store-settings', array( 'action' => 'delete', 'resource' => 'shipping_zone', 'zone_id' => 2, 'force' => true ) ),
	array( 'store-settings', array( 'action' => 'delete', 'resource' => 'tax_rate', 'rate_id' => 2, 'force' => true ) ),
	array( 'store-settings', array( 'action' => 'update', 'resource' => 'payment_gateway', 'gateway_id' => 'cod', 'data' => array( 'title' => 'Paga al recibir' ) ) ),
) as $case ) {
	$r1 = woo( $case[0], $case[1] );
	check( asks( $r1 ) && '' !== trim( (string) $r1['text'] ) && array() === wrote(), 'E2: ' . $case[0] . ' ' . json_encode( $case[1] ) . ' pregunta antes: ' . tj( $r1 ) );
	$r2 = woo( $case[0], $case[1] + array( 'confirm_code' => code_of( $r1 ) ) );
	check( done( $r2 ) && 1 === count( wrote() ), 'E2: y con su código se hace: ' . tj( $r2 ) );
	$GLOBALS['rest'] = array();
}

// Borrar sin llamarse «borrar» (revisión crítica del 2026-12-04): un lote que borra en cualquier herramienta, mandar a
// la papelera con `status: trash` y cambiarle el tipo a un producto que tiene variaciones.
foreach ( array(
	array( 'store-settings', array( 'action' => 'batch', 'resource' => 'tax_rate', 'force' => true, 'data' => array( 'delete' => array( 1, 2, 3 ) ) ), '3 tasas de impuesto', 'para siempre' ),
	array( 'products', array( 'action' => 'batch', 'resource' => 'variation', 'product_id' => 40, 'force' => true, 'data' => array( 'delete' => array( 41, 42 ) ) ), '2 variaciones', 'para siempre' ),
	array( 'products', array( 'action' => 'update', 'product_id' => 50, 'data' => array( 'status' => 'trash' ) ), 'papelera el producto 50', 'se puede recuperar' ),
	array( 'products', array( 'action' => 'batch', 'data' => array( 'update' => array( array( 'id' => 50, 'status' => 'trash' ), array( 'id' => 51, 'status' => 'trash' ) ) ) ), 'papelera 2 productos', 'se puede recuperar' ),
	array( 'coupons', array( 'action' => 'update', 'coupon_id' => 8, 'data' => array( 'status' => 'trash' ) ), 'papelera el cupón 8', 'se puede recuperar' ),
	array( 'coupons', array( 'action' => 'batch', 'data' => array( 'update' => array( array( 'id' => 8, 'status' => 'trash' ) ) ) ), 'papelera un cupón', 'se puede recuperar' ),
	array( 'catalog', array( 'action' => 'update', 'resource' => 'review', 'review_id' => 6, 'data' => array( 'status' => 'trash' ) ), 'papelera la reseña 6', 'se puede recuperar' ),
	array( 'products', array( 'action' => 'update', 'product_id' => 40, 'data' => array( 'type' => 'simple' ) ), 'tipo de el producto 40 a «simple»', 'sus 3 variaciones se borran para siempre' ),
	array( 'products', array( 'action' => 'batch', 'data' => array( 'update' => array( array( 'id' => 40, 'type' => 'simple' ), array( 'id' => 50, 'type' => 'simple' ), array( 'id' => 60, 'type' => 'external' ) ) ) ), 'cambiar el tipo de productos que tienen variaciones', 'sus 4 variaciones se borran para siempre' ),
	array( 'products', array( 'action' => 'update', 'product_id' => 60, 'data' => array( 'type' => 'simple', 'status' => 'trash' ) ), 'papelera el producto 60', 'su variación se borra para siempre' ),
) as $case ) {
	$GLOBALS['rest'] = array();
	$r1 = woo( $case[0], $case[1] );
	check( asks( $r1 ) && array() === wrote() && false !== strpos( (string) $r1['text'], $case[2] ) && false !== strpos( (string) $r1['final'], $case[3] ), 'E2: ' . $case[0] . ' ' . json_encode( $case[1], JSON_UNESCAPED_UNICODE ) . ' pregunta antes y lo dice en llano: ' . tj( $r1 ) );
	$r2 = woo( $case[0], $case[1] + array( 'confirm_code' => code_of( $r1 ) ) );
	check( done( $r2 ) && 1 === count( wrote() ), 'E2: y con su código se hace: ' . tj( $r2 ) );
}
$GLOBALS['rest'] = array();
// Cuántas variaciones se pierden es parte de lo confirmado: si el producto gana una, el código ya no vale.
$in = array( 'action' => 'update', 'product_id' => 40, 'data' => array( 'type' => 'simple' ) );
$r1 = woo( 'products', $in );
$GLOBALS['products'][40]->children[] = 44;
$bad = woo( 'products', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( asks( $r1 ) && rejected( $bad ) && array() === wrote(), 'E2: si el producto ya no tiene las mismas variaciones, el código no sirve: ' . tj( $bad ) );
array_pop( $GLOBALS['products'][40]->children );

/* ---------------- E3: lo que no lleva casilla sigue en una llamada ---------------- */
foreach ( array(
	array( 'products', array( 'action' => 'update', 'product_id' => 40, 'data' => array( 'regular_price' => '99' ) ) ),
	array( 'products', array( 'action' => 'create', 'data' => array( 'name' => 'Lámpara' ) ) ),
	array( 'products', array( 'action' => 'update', 'product_id' => 50, 'data' => array( 'type' => 'external' ) ) ),
	array( 'products', array( 'action' => 'update', 'product_id' => 40, 'data' => array( 'type' => 'variable', 'status' => 'draft' ) ) ),
	array( 'products', array( 'action' => 'batch', 'data' => array( 'update' => array( array( 'id' => 50, 'type' => 'grouped' ), array( 'id' => 40, 'status' => 'private' ) ) ) ) ),
	array( 'catalog', array( 'action' => 'update', 'resource' => 'review', 'review_id' => 6, 'data' => array( 'status' => 'hold' ) ) ),
	array( 'products', array( 'action' => 'batch', 'data' => array( 'update' => array( array( 'id' => 40, 'regular_price' => '90' ) ) ) ) ),
	array( 'catalog', array( 'action' => 'create', 'data' => array( 'name' => 'Ofertas' ) ) ),
	array( 'orders', array( 'action' => 'update', 'order_id' => 12, 'data' => array( 'status' => 'completed' ) ) ),
	array( 'orders', array( 'action' => 'create', 'resource' => 'note', 'order_id' => 12, 'data' => array( 'note' => 'Ya salió' ) ) ),
	array( 'customers', array( 'action' => 'update', 'customer_id' => 3, 'data' => array( 'billing' => array( 'city' => 'Saltillo' ) ) ) ),
	array( 'customers', array( 'action' => 'create', 'data' => array( 'email' => 'nuevo@correo.test' ) ) ),
	array( 'coupons', array( 'action' => 'create', 'data' => array( 'code' => 'verano', 'amount' => '5' ) ) ),
	array( 'store-settings', array( 'action' => 'update', 'resource' => 'payment_gateway', 'gateway_id' => 'bacs', 'data' => array( 'enabled' => true ) ) ),
	array( 'store-settings', array( 'action' => 'update', 'resource' => 'setting', 'group_id' => 'general', 'setting_id' => 'woocommerce_currency', 'data' => array( 'value' => 'MXN' ) ) ),
) as $case ) {
	$GLOBALS['rest'] = array();
	$r = woo( $case[0], $case[1] );
	check( done( $r ) && 1 === count( wrote() ), 'E3: ' . $case[0] . ' ' . json_encode( $case[1] ) . ' se hace en una llamada: ' . tj( $r ) );
}
$GLOBALS['rest'] = array();
$r = woo( 'customers', array( 'action' => 'update', 'customer_id' => 3, 'data' => array( 'first_name' => 'Carla' ), 'confirm_code' => '0123456789abcdef' ) );
check( done( $r ) && 1 === count( wrote() ) && ! isset( last_write()[3]['confirm_code'] ), 'E3: un código de más en lo que no lo pide no estorba ni llega a WooCommerce: ' . tj( $r ) );
$GLOBALS['rest'] = array();
$r = woo( 'customers', array( 'action' => 'list' ) );
check( done( $r ) && array() === wrote() && 1 === count( $GLOBALS['rest'] ), 'E3: leer sigue igual' );
$before = count( $GLOBALS['transients'] );
$r      = woo( 'customers', array( 'action' => 'delete', 'customer_id' => 3, 'force' => true, 'dry_run' => true ) );
check( is_array( $r ) && true === ( $r['dry_run'] ?? null ) && array() === wrote() && $before === count( $GLOBALS['transients'] ), 'E3: una simulación responde lo que haría, sin código: ' . tj( $r ) );
$r = woo( 'customers', array( 'action' => 'delete', 'customer_id' => 3 ) );
check( is_wp_error( $r ) && 'digitalisimo_woo_mcp_no_trash' === $r->get_error_code() && $before === count( $GLOBALS['transients'] ), 'E3: una entrada que no vale responde su error de siempre, sin código: ' . tj( $r ) );
$GLOBALS['user'] = 2;
$r = woo( 'customers', array( 'action' => 'delete', 'customer_id' => 3, 'force' => true ) );
check( is_wp_error( $r ) && 'digitalisimo_woo_mcp_forbidden' === $r->get_error_code() && $before === count( $GLOBALS['transients'] ) && array() === wrote(), 'E3: sin permiso no hay aviso ni código: se niega como siempre: ' . tj( $r ) );
$GLOBALS['user'] = 1;

/* ---------------- E4: clientes: lo que esa herramienta nunca hace ---------------- */
$run = function ( array $input ) { return Woo::run( 'customers', $input, 'shop' ); };
foreach ( array( 4 => 'otro administrador', 2 => 'una editora', 6 => 'la gerente de la tienda', 8 => 'una cuenta que además es editora' ) as $id => $who ) {
	$GLOBALS['rest'] = array();
	$in = array( 'action' => 'delete', 'customer_id' => $id, 'force' => true, 'reassign' => 1 );
	$r  = woo( 'customers', $in );
	check( is_wp_error( $r ) && 'digitalisimo_woo_mcp_customer_role' === $r->get_error_code() && false !== strpos( $r->get_error_message(), 'No se borró nada' ) && array() === $GLOBALS['rest'], 'E4: no se borra la cuenta de ' . $who . ' (ni se ofrece un código): ' . tj( $r ) );
	$r  = $run( $in );
	check( is_wp_error( $r ) && 'digitalisimo_woo_mcp_customer_role' === $r->get_error_code() && array() === $GLOBALS['rest'], 'E4: tampoco por el camino del chat' );
	$r  = $run( $in + array( 'dry_run' => true ) );
	check( is_wp_error( $r ) && 'digitalisimo_woo_mcp_customer_role' === $r->get_error_code(), 'E4: y una simulación lo dice igual' );
}
$GLOBALS['users'][4]['roles'][1] = array( 'editor' ); // Ana queda como la única administradora.
$r = woo( 'customers', array( 'action' => 'delete', 'customer_id' => 1, 'force' => true ) );
check( is_wp_error( $r ) && 'digitalisimo_woo_mcp_customer_self' === $r->get_error_code() && array() === $GLOBALS['rest'], 'E4: la cuenta propia (y la del único administrador) no se borra: ' . tj( $r ) );
$GLOBALS['user'] = 4;
$GLOBALS['users'][4]['caps'] = $admin_caps;
$r = woo( 'customers', array( 'action' => 'delete', 'customer_id' => 1, 'force' => true ) );
check( is_wp_error( $r ) && 'digitalisimo_woo_mcp_customer_role' === $r->get_error_code() && array() === $GLOBALS['rest'], 'E4: ni otra persona con permiso de borrar usuarios quita al único administrador: ' . tj( $r ) );
$GLOBALS['user'] = 1;
$GLOBALS['users'][4]['roles'][1] = array( 'administrator' );
$GLOBALS['users'][9] = array( 'name' => 'Rita Sin Rol', 'login' => 'rita', 'email' => 'rita@correo.test', 'caps' => array(), 'roles' => array() );
$r = woo( 'customers', array( 'action' => 'delete', 'customer_id' => 9, 'force' => true ) );
check( is_wp_error( $r ) && 'digitalisimo_woo_mcp_customer_role' === $r->get_error_code(), 'E4: una cuenta sin rol en este sitio no es de un cliente' );
$r1 = woo( 'customers', array( 'action' => 'delete', 'customer_id' => 5, 'force' => true ) );
check( asks( $r1 ), 'E4: la cuenta de un suscriptor sí se puede borrar (con su segundo paso)' );
// No basta el nombre del rol: cuenta lo que la cuenta puede hacer (un permiso dado a mano, o quien administra la red).
$GLOBALS['users'][10] = array( 'name' => 'Cora Con Poder', 'login' => 'cora', 'email' => 'cora@correo.test', 'caps' => array( 'read', 'manage_woocommerce' ), 'roles' => array( 1 => array( 'customer' ) ) );
$GLOBALS['users'][11] = array( 'name' => 'Edu Escribe', 'login' => 'edu', 'email' => 'edu@correo.test', 'caps' => array( 'read', 'edit_posts' ), 'roles' => array( 1 => array( 'subscriber' ) ) );
$GLOBALS['users'][12] = array( 'name' => 'Rex de la Red', 'login' => 'rex', 'email' => 'rex@correo.test', 'caps' => array( 'read' ), 'roles' => array( 1 => array( 'customer' ) ) );
foreach ( array( 10 => 'un «cliente» que puede administrar la tienda', 11 => 'un «suscriptor» que puede escribir entradas' ) as $id => $who ) {
	$GLOBALS['rest'] = array();
	$r = woo( 'customers', array( 'action' => 'delete', 'customer_id' => $id, 'force' => true ) );
	check( is_wp_error( $r ) && 'digitalisimo_woo_mcp_customer_role' === $r->get_error_code() && array() === $GLOBALS['rest'], 'E4: no se borra la cuenta de ' . $who . ': ' . tj( $r ) );
	$r = woo( 'customers', array( 'action' => 'update', 'customer_id' => $id, 'data' => array( 'email' => 'ajeno@otro.test' ) ) );
	check( is_wp_error( $r ) && 'digitalisimo_woo_mcp_customer_role' === $r->get_error_code() && array() === $GLOBALS['rest'], 'E4: ni se le cambia el correo' );
}
check( asks( woo( 'customers', array( 'action' => 'delete', 'customer_id' => 12, 'force' => true ) ) ), 'E4: un cliente sin más permisos sí se puede borrar' );
$GLOBALS['multisite'] = true;
$GLOBALS['supers']    = array( 12 );
$r = woo( 'customers', array( 'action' => 'delete', 'customer_id' => 12, 'force' => true ) );
check( is_wp_error( $r ) && 'digitalisimo_woo_mcp_customer_role' === $r->get_error_code() && array() === $GLOBALS['rest'], 'E4: quien administra la red no es un cliente, tenga el rol que tenga: ' . tj( $r ) );
$GLOBALS['multisite'] = false;
$GLOBALS['supers']    = array();
// La contraseña, nunca.
foreach ( array( 3 => 'un cliente', 4 => 'un administrador', 1 => 'la propia' ) as $id => $who ) {
	$GLOBALS['rest'] = array();
	$in = array( 'action' => 'update', 'customer_id' => $id, 'data' => array( 'password' => 'Nueva-Clave-123', 'first_name' => 'X' ) );
	$r  = woo( 'customers', $in );
	check( is_wp_error( $r ) && 'digitalisimo_woo_mcp_customer_password' === $r->get_error_code() && false !== strpos( $r->get_error_message(), 'restablecer' ) && false === strpos( $r->get_error_message(), 'Nueva-Clave' ) && array() === $GLOBALS['rest'], 'E4: la contraseña de ' . $who . ' no se cambia por aquí: ' . tj( $r ) );
	$r  = $run( $in );
	check( is_wp_error( $r ) && 'digitalisimo_woo_mcp_customer_password' === $r->get_error_code() && array() === $GLOBALS['rest'], 'E4: tampoco por el camino del chat' );
}
check( false === strpos( json_encode( get_option( \Digitalisimo\Elements\Woo\Mcp\Log::OPTION ) ), 'Nueva-Clave' ) && 'denied' === ( get_option( \Digitalisimo\Elements\Woo\Mcp\Log::OPTION )[0]['result'] ?? '' ), 'E4: queda en la bitácora de la tienda como negado, sin la contraseña' );
// El correo de quien entra al escritorio tampoco (con él se restablece su contraseña); el de un cliente, sí.
$GLOBALS['rest'] = array();
$r = woo( 'customers', array( 'action' => 'update', 'customer_id' => 4, 'data' => array( 'email' => 'ajeno@otro.test' ) ) );
check( is_wp_error( $r ) && 'digitalisimo_woo_mcp_customer_role' === $r->get_error_code() && array() === $GLOBALS['rest'], 'E4: el correo de un administrador no se cambia desde la tienda: ' . tj( $r ) );
$r = woo( 'customers', array( 'action' => 'update', 'customer_id' => 4, 'data' => array( 'billing' => array( 'city' => 'Torreón' ) ) ) );
check( done( $r ) && 1 === count( wrote() ), 'E4: sus datos de facturación sí' );
$GLOBALS['rest'] = array();
$r = woo( 'customers', array( 'action' => 'update', 'customer_id' => 3, 'data' => array( 'email' => 'carla.nueva@correo.test' ) ) );
check( done( $r ) && 1 === count( wrote() ), 'E4: el correo de un cliente sí se cambia' );
$r = woo( 'customers', array( 'action' => 'update', 'customer_id' => 999, 'data' => array( 'first_name' => 'Nadie' ) ) );
check( done( $r ), 'E4: una cuenta que no existe la contesta WooCommerce' );
$GLOBALS['rest'] = array();

/* ---------------- E5: Hosting ---------------- */
$in = array( 'action' => 'manual-payment', 'service' => 31, 'months' => 12, 'method' => 'transfer', 'amount' => '1800', 'request_id' => 'pago-31-a' );
$r1 = Hosting::call( 'settings', $in );
check( asks( $r1 ) && array() === $GLOBALS['hosting'] && false !== strpos( (string) $r1['text'], 'registrar un pago que recibiste por otro lado de $1800' ) && false !== strpos( (string) $r1['text'], 'un año' ) && false !== strpos( (string) $r1['text'], '«cliente.mx» (servicio 31)' ) && 'Sí, ya recibí ese pago.' === $r1['confirm_label'], 'E5: registrar un pago manual no se hace a la primera y dice cuánto, de qué servicio y por cuánto tiempo: ' . tj( $r1 ) );
// Un servicio que no existe (o dado de baja) no se confirma: responde el error de Hosting, sin código.
$codes_before = count( $GLOBALS['transients'] );
foreach ( array( 32 => 'No existe ese servicio', 33 => 'dado de baja' ) as $missing => $says ) {
	$r = Hosting::call( 'settings', array( 'service' => $missing ) + $in );
	check( is_wp_error( $r ) && 'digitalisimo_hosting_service' === $r->get_error_code() && false !== strpos( $r->get_error_message(), $says ) && array() === $GLOBALS['hosting'] && $codes_before === count( $GLOBALS['transients'] ), 'E5: el servicio ' . $missing . ' no se confirma: ' . tj( $r ) );
}
$bad = Hosting::call( 'settings', array( 'service' => 34, 'confirm_code' => code_of( $r1 ) ) + $in );
check( rejected( $bad ) && array() === $GLOBALS['hosting'], 'E5: el código de un servicio no sirve para otro: ' . tj( $bad ) );
$r1 = Hosting::call( 'settings', $in );
$r2 = Hosting::call( 'settings', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( done( $r2 ) && array( 'manual-payment', 31 ) === array_slice( $GLOBALS['hosting'][0] ?? array(), 0, 2 ) && 'pago-31-a' === $GLOBALS['hosting'][0][2]['key'], 'E5: con el código se registra: ' . tj( $r2 ) );
check( rejected( Hosting::call( 'settings', $in + array( 'confirm_code' => code_of( $r1 ) ) ) ) && 1 === count( $GLOBALS['hosting'] ), 'E5: y no dos veces con el mismo código' );
$r = Hosting::call( 'settings', array( 'action' => 'update', 'data' => array( 'simplify_checkout' => true ) ) );
check( done( $r ) && 'update' === $GLOBALS['hosting'][1][0], 'E5: cambiar ajustes (en el chat va sin casilla) sigue en una llamada' );
$r = Hosting::call( 'domain-product', array( 'action' => 'mark', 'product_id' => 14, 'tld' => '.mx' ) );
check( done( $r ) && 'mark' === $GLOBALS['hosting'][2][0], 'E5: marcar un producto de dominio, también' );
check( done( Hosting::call( 'settings', array( 'action' => 'get' ) ) ), 'E5: leer sigue igual' );
$GLOBALS['user'] = 2;
$r = Hosting::call( 'settings', $in );
check( is_wp_error( $r ) && 'digitalisimo_hosting_mcp_forbidden' === $r->get_error_code(), 'E5: sin permiso se niega como siempre, sin código' );
$GLOBALS['user'] = 1;

/* ---------------- E6: Tienda ---------------- */
$store_writes = array(
	array( 'modules', array( 'action' => 'enable', 'module' => 'rules' ) ),
	array( 'modules', array( 'action' => 'disable', 'module' => 'rules', 'confirm' => true ) ),
	array( 'rules', array( 'action' => 'create', 'rule' => array( 'name' => 'Sin efectivo', 'target' => 'payment' ) ) ),
	array( 'rules', array( 'action' => 'delete', 'rule_id' => 'r1' ) ),
	array( 'rules', array( 'action' => 'settings', 'debug' => true ) ),
	array( 'addons', array( 'action' => 'assign', 'product_id' => 4, 'addons' => array() ) ),
	array( 'codes', array( 'action' => 'checkin', 'code' => 'ABC-123' ) ),
	array( 'codes', array( 'action' => 'regenerate', 'order_id' => 12, 'confirm' => true ) ),
	array( 'codes', array( 'action' => 'settings', 'settings' => array( 'paid_only' => true ) ) ),
	array( 'offers', array( 'action' => 'update', 'offer_id' => 'o1', 'offer' => array( 'name' => 'Otra' ) ) ),
	array( 'campaigns', array( 'action' => 'delete', 'campaign_id' => 3, 'confirm' => true ) ),
);
foreach ( $store_writes as $case ) {
	$GLOBALS['store'] = array();
	$r1 = Store::call( $case[0], $case[1] );
	check( asks( $r1 ) && array() === $GLOBALS['store'] && 0 === strpos( (string) $r1['text'], 'Voy a ' ), 'E6: ' . $case[0] . ' ' . $case[1]['action'] . ' no se hace a la primera: ' . tj( $r1 ) );
	$r2 = Store::call( $case[0], $case[1] + array( 'confirm_code' => code_of( $r1 ) ) );
	check( done( $r2 ) && 1 === count( $GLOBALS['store'] ), 'E6: y con su código, sí: ' . tj( $r2 ) );
}
$GLOBALS['store'] = array();
foreach ( array(
	array( 'modules', array( 'action' => 'list' ) ),
	array( 'modules', array( 'action' => 'enable', 'module' => 'rules', 'dry_run' => true ) ),
	array( 'rules', array( 'action' => 'simulate', 'cart' => array( 'total' => 500 ) ) ),
	array( 'rules', array( 'action' => 'settings' ) ),
	array( 'rules', array( 'action' => 'delete', 'rule_id' => 'r1', 'dry_run' => true ) ),
	array( 'codes', array( 'action' => 'lookup', 'code' => 'ABC-123' ) ),
	array( 'codes', array( 'action' => 'settings' ) ),
	array( 'offers', array( 'action' => 'stats' ) ),
) as $case ) {
	$r = Store::call( $case[0], $case[1] );
	check( done( $r ) && array() === $GLOBALS['store'], 'E6: ' . $case[0] . ' ' . json_encode( $case[1] ) . ' (leer o simular) va en una llamada: ' . tj( $r ) );
}

/* ---------------- E7: el código se gasta con una operación atómica ---------------- */
check( true === delete_transient( 'no-existe-' . wp_rand() ), 'E7: el doble de delete_transient() devuelve true aunque no borre nada' );
$GLOBALS['rest'] = array();
$in    = array( 'action' => 'delete', 'customer_id' => 7, 'force' => true );
$r1    = woo( 'customers', $in );
$viejo = $GLOBALS['transients'];
$r2    = woo( 'customers', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( done( $r2 ) && 1 === count( wrote() ), 'E7: la primera vez el código sirve' );
$GLOBALS['transients'] = $viejo; // La caché sigue devolviendo el código ya usado (o una segunda petición ya lo había leído).
$r3    = woo( 'customers', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( rejected( $r3 ) && 1 === count( wrote() ), 'E7: aunque la caché lo siga devolviendo, el código usado no sirve otra vez: ' . tj( $r3 ) );
check( false === strpos( stored(), code_of( $r1 ) ), 'E7: ni el código ni su marca de «usado» quedan en claro' );
$GLOBALS['rest'] = array();

/* ---------------- E8: la bitácora del MCP ---------------- */
$args = Write_Log::wrap( array( 'execute_callback' => function ( $input ) { return woo( 'customers', $input ); }, 'input_schema' => $defs['digitalisimo-woo/customers']['input_schema'], 'meta' => $defs['digitalisimo-woo/customers']['meta'] ), 'digitalisimo-woo/customers' );
$in   = array( 'action' => 'delete', 'customer_id' => 5, 'force' => true );
$r1   = call_user_func( $args['execute_callback'], $in );
$r2   = call_user_func( $args['execute_callback'], $in + array( 'confirm_code' => code_of( $r1 ) ) );
$log  = array_values( (array) get_option( Write_Log::OPTION, array() ) );
check( asks( $r1 ) && done( $r2 ) && 2 === count( $log ) && 'needs_confirmation' === $log[0]['result'] && 'ok' === $log[1]['result'] && 'delete' === $log[1]['action'] && 5 === ( $log[1]['object']['customer_id'] ?? 0 ), 'E8: la primera queda como pendiente de confirmar y la confirmada como hecha: ' . tj( $log ) );
check( false === strpos( tj( $log ), code_of( $r1 ) ), 'E8: el código no queda en la bitácora' );
$GLOBALS['rest'] = array();
$solo = $GLOBALS['checks'];

/* ================================================================================================================== */
/* Segunda parte: con IA Tools cargado.                                                                               */
/* ================================================================================================================== */
if ( ! defined( 'DAY_IN_SECONDS' ) ) define( 'DAY_IN_SECONDS', 86400 );
function get_post_types( $args = array(), $output = 'names' ) { return array( 'post' => 'post', 'page' => 'page', 'product' => 'product' ); }
function is_post_type_hierarchical( $t ) { return 'page' === $t; }
function post_type_supports( $t, $f ) { return false; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; }
function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); return true; }
function has_filter( $hook, $cb = false ) { return false; }
function remove_filter( $hook, $cb, $prio = 10 ) { return true; }
function get_term( $id, $tax = '' ) { return null; }
function get_terms( $args = array() ) { return array(); }
function get_edit_post_link( $id, $ctx = 'display' ) { return 'https://sitio.test/wp-admin/post.php?post=' . (int) $id; }
$root = dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/';
require $root . 'class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '' ) as $part ) {
	require_once $root . 'class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
}
Confirm::init();
$GLOBALS['options'] += array( 'blogname' => 'Sitio de prueba', 'admin_email' => 'admin@negocio.test', 'timezone_string' => 'America/Mexico_City' );
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
// Las herramientas de Elements, registradas como lo hace su módulo (la definición real y `Executor::call()`).
$names = array();
foreach ( $defs as $name => $def ) {
	list( $space, $tool ) = explode( '/', $name );
	$exec = array( 'digitalisimo-woo' => 'Digitalisimo\\Elements\\Woo\\Mcp\\Executor', 'digitalisimo-hosting' => 'Digitalisimo\\Elements\\Hosting\\Mcp\\Executor', 'digitalisimo-store' => 'Digitalisimo\\Elements\\Store\\Mcp\\Executor' )[ $space ];
	wp_register_ability(
		$name,
		array(
			'label'               => $def['label'],
			'description'         => $def['description'],
			'category'            => $def['category'],
			'input_schema'        => $def['input_schema'],
			'meta'                => $def['meta'],
			'permission_callback' => function ( $input = null ) use ( $exec, $tool ) { return call_user_func( array( $exec, 'permission' ), $tool, $input ); },
			'execute_callback'    => function ( $input = null ) use ( $exec, $tool, $space ) { return 'digitalisimo-woo' === $space ? $exec::call( $tool, $input, 'shop' ) : $exec::call( $tool, $input ); },
		)
	);
	$names[] = $name;
}
add_filter( 'digitalisimo_ai_assistant_tool_names', function ( $list ) use ( $names ) { return array_merge( (array) $list, $names ); } );
Digitalisimo_AI_Assistant_Ability::register();
do_action( 'wp_abilities_api_init' );
$GLOBALS['script'] = array();
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['model_calls'][] = $request; return $GLOBALS['script'] ? array_shift( $GLOBALS['script'] ) : 'Listo.'; } );
function mcp( $name, array $input ) { return wp_get_ability( $name )->execute( $input ); }

/* ---------------- E9: la regla de cada módulo y la tarjeta dicen lo mismo ---------------- */
/** ¿Lo pide la regla del módulo? null si la llamada no es un cambio que se vaya a hacer. */
function own_rule( $name, array $input ) {
	list( $space, $tool ) = explode( '/', $name );
	$exec = array( 'digitalisimo-woo' => 'Digitalisimo\\Elements\\Woo\\Mcp\\Executor', 'digitalisimo-hosting' => 'Digitalisimo\\Elements\\Hosting\\Mcp\\Executor', 'digitalisimo-store' => 'Digitalisimo\\Elements\\Store\\Mcp\\Executor' )[ $space ];
	$spec = $exec::confirm_spec( $tool, $input );
	return is_array( $spec ) ? ! empty( $spec['needs'] ) : null;
}
/** ¿Lo pide la tarjeta del Asistente (la casilla)? */
function card_rule( $name, array $input ) {
	$card = Digitalisimo_AI_Confirm::shared_card( null, $name, $input );
	return is_array( $card ) ? ! empty( $card['ack'] ) : null;
}
// Una entrada válida por cada recurso y acción que escribe de la tienda, más las variantes que cambian la respuesta.
$ids    = array( 'product_id' => 40, 'variation_id' => 41, 'term_id' => 9, 'attribute_id' => 2, 'review_id' => 6, 'order_id' => 12, 'note_id' => 3, 'refund_id' => 4, 'customer_id' => 3, 'coupon_id' => 8, 'group_id' => 'general', 'setting_id' => 'woocommerce_currency', 'zone_id' => 2, 'instance_id' => 5, 'method_id' => 'flat_rate', 'tax_class' => 'reduced-rate', 'rate_id' => 2, 'gateway_id' => 'bacs' );
$matrix = array();
foreach ( Woo_Tools::RESOURCES as $resource => $def ) {
	foreach ( $def['actions'] as $action ) {
		if ( in_array( $action, array( 'list', 'get' ), true ) ) continue;
		$input = array( 'action' => $action );
		if ( count( Woo_Tools::TOOLS[ $def['tool'] ]['resources'] ) > 1 ) $input['resource'] = $resource;
		foreach ( $def['parents'] as $key ) $input[ $key ] = $ids[ $key ];
		if ( in_array( $action, array( 'update', 'delete' ), true ) && $def['item'] && ! in_array( $action, $def['collection'] ?? array(), true ) ) $input[ $def['item'][1] ] = $ids[ $def['item'][1] ];
		$variants = array( $input );
		if ( 'delete' === $action ) {
			$variants = array( $input + array( 'force' => true ) );
			if ( $def['trash'] ) $variants[] = $input;
		} elseif ( 'batch' === $action ) {
			$variants = 'setting' === $resource ? array( $input + array( 'data' => array( 'update' => array( array( 'id' => 'woocommerce_currency', 'value' => 'MXN' ) ) ) ) ) : array( $input + array( 'data' => array( 'update' => array( array( 'id' => 5, 'name' => 'x' ) ) ) ), $input + array( 'data' => array( 'create' => array( array( 'name' => 'x' ) ) ) ), $input + array( 'force' => true, 'data' => array( 'delete' => array( 5, 6 ) ) ), $input + array( 'force' => true, 'data' => array( 'update' => array( array( 'id' => 5, 'name' => 'x' ) ), 'delete' => array( 6 ) ) ), $input + array( 'data' => array( 'update' => array( array( 'id' => 5, 'status' => 'trash' ), array( 'id' => 6, 'name' => 'x' ) ) ) ), $input + array( 'data' => array( 'update' => array( array( 'id' => 40, 'type' => 'simple' ), array( 'id' => 50, 'type' => 'simple' ) ) ) ), $input + array( 'data' => array( 'update' => array( array( 'id' => 50, 'type' => 'simple' ), array( 'id' => 40, 'type' => 'variable' ) ) ) ) );
		} elseif ( 'shipping_zone_location' === $resource ) {
			$variants = array( $input + array( 'data' => array( 'locations' => array( array( 'code' => 'MX', 'type' => 'country' ) ) ) ) );
		} else {
			$variants = array( $input + array( 'data' => array( 'name' => 'Algo', 'value' => 'x' ) ) );
			if ( 'order' === $resource && 'update' === $action ) {
				foreach ( array( 'refunded', 'wc-refunded', 'Refunded', 'completed', 'cancelled', 'processing' ) as $status ) $variants[] = $input + array( 'data' => array( 'status' => $status ) );
				$variants[] = $input + array( 'data' => array( 'status' => 'refunded', 'customer_note' => 'x' ) );
			}
			if ( 'refund' === $resource ) {
				$variants = array( $input + array( 'data' => array( 'amount' => '10' ) ), $input + array( 'api_refund' => true, 'data' => array( 'amount' => '10' ) ) );
			}
			if ( 'note' === $resource ) {
				$variants = array( $input + array( 'data' => array( 'note' => 'x' ) ), $input + array( 'data' => array( 'note' => 'x', 'customer_note' => true ) ) );
			}
			if ( 'payment_gateway' === $resource ) {
				$variants = array( $input + array( 'data' => array( 'enabled' => true ) ), $input + array( 'data' => array( 'enabled' => false ) ), $input + array( 'data' => array( 'enabled' => true, 'title' => 'Transferencia' ) ), $input + array( 'data' => array( 'title' => 'Transferencia' ) ), $input + array( 'data' => array( 'settings' => array( 'enabled' => 'yes' ) ) ), $input + array( 'data' => array( 'settings' => array( 'account_details' => array( array( 'account_number' => '1' ) ) ) ) ), $input + array( 'data' => array( 'settings' => array( 'access_token' => 'x' ) ) ) );
			}
			if ( in_array( $resource, array( 'product', 'variation' ), true ) ) {
				$variants[] = $input + array( 'data' => array( 'status' => 'publish', 'meta_data' => array( array( 'key' => 'a', 'value' => 'b' ) ) ) );
			}
			if ( 'update' === $action && in_array( $resource, array( 'product', 'variation', 'coupon', 'review', 'category' ), true ) ) {
				// Borrar sin llamarse «borrar»: a la papelera por su estado y el cambio de tipo con variaciones.
				foreach ( array( array( 'status' => 'trash' ), array( 'status' => 'Trash', 'name' => 'x' ), array( 'status' => 'draft' ), array( 'type' => 'simple' ), array( 'type' => 'variable' ), array( 'type' => 'simple', 'status' => 'trash' ) ) as $data ) $variants[] = $input + array( 'data' => $data );
				if ( 'product' === $resource ) {
					foreach ( array( 50, 60 ) as $other ) $variants[] = array( 'product_id' => $other, 'data' => array( 'type' => 'external' ) ) + $input;
				}
			}
			if ( 'customer' === $resource ) {
				$variants = array( $input + array( 'data' => array( 'email' => 'x@correo.test', 'first_name' => 'X' ) ) );
			}
		}
		foreach ( $variants as $variant ) $matrix[] = array( Woo_Tools::id( $def['tool'] ), $variant );
	}
}
// Deshacer: un cambio de verdad de cada herramienta que lo admite (el de cupones es el de E2).
$changes = array( 'coupons' => (string) $made['change']['id'] );
foreach ( array( 'products' => array( 'action' => 'create', 'data' => array( 'name' => 'Para deshacer' ) ), 'catalog' => array( 'action' => 'create', 'data' => array( 'name' => 'Para deshacer' ) ) ) as $t => $create ) {
	$changes[ $t ] = (string) ( woo( $t, $create )['change']['id'] ?? '' );
}
foreach ( $changes as $t => $change ) $matrix[] = array( Woo_Tools::id( $t ), array( 'action' => 'undo', 'change_id' => $change ) );
$matrix[] = array( 'digitalisimo-hosting/settings', array( 'action' => 'manual-payment', 'service' => 31, 'months' => 12, 'method' => 'cash' ) );
$matrix[] = array( 'digitalisimo-hosting/settings', array( 'action' => 'manual-payment', 'service' => 31, 'renewed_elsewhere' => true ) );
$matrix[] = array( 'digitalisimo-hosting/settings', array( 'action' => 'update', 'data' => array( 'simplify_checkout' => true, 'payment_emails' => 'a@b.test' ) ) );
$matrix[] = array( 'digitalisimo-hosting/domain-product', array( 'action' => 'mark', 'product_id' => 14, 'tld' => '.mx' ) );
$matrix[] = array( 'digitalisimo-hosting/domain-product', array( 'action' => 'unmark', 'product_id' => 14 ) );
foreach ( Store_Tools::ACTIONS as $tool => $actions ) {
	foreach ( $actions as $action ) {
		$input = array( 'action' => $action );
		if ( 'settings' === $action ) $input += 'codes' === $tool ? array( 'settings' => array( 'paid_only' => true ) ) : array( 'debug' => true );
		if ( Store_Tools::is_write( $tool, $action, $input ) ) $matrix[] = array( Store_Tools::id( $tool ), $input + ( 'modules' === $tool ? array( 'module' => 'rules' ) : array() ) );
	}
}
$compared = 0;
$delicate = array();
foreach ( $matrix as $case ) {
	$own  = own_rule( $case[0], $case[1] );
	$card = card_rule( $case[0], $case[1] );
	check( null !== $own, 'E9: la matriz sólo lleva cambios que se harían: ' . $case[0] . ' ' . json_encode( $case[1] ) );
	check( $own === $card, 'E9: ' . $case[0] . ' ' . json_encode( $case[1], JSON_UNESCAPED_UNICODE ) . ': la regla del módulo dice ' . var_export( $own, true ) . ' y la tarjeta del Asistente ' . var_export( $card, true ) );
	$compared++;
	if ( $own ) $delicate[ $case[0] . ' ' . $case[1]['action'] . ( isset( $case[1]['resource'] ) ? ' ' . $case[1]['resource'] : '' ) ] = true;
}
check( $compared >= 90 && count( $delicate ) >= 40, 'E9: se compararon ' . $compared . ' llamadas; ' . count( $delicate ) . ' combinaciones piden el segundo paso' );
if ( getenv( 'DIGI_LISTA' ) ) echo implode( "\n", array_keys( $delicate ) ) . "\n";
// Cada acción que escribe de cada herramienta de la tienda está en la matriz (una nueva no se queda sin comparar).
foreach ( Woo_Tools::TOOLS as $tool => $config ) {
	foreach ( $config['actions'] as $action ) {
		if ( 'reports' === $tool || in_array( $action, array( 'list', 'get' ), true ) ) continue;
		check( (bool) array_filter( $matrix, function ( $c ) use ( $tool, $action ) { return Woo_Tools::id( $tool ) === $c[0] && $action === $c[1]['action']; } ), 'E9: ' . $tool . ' ' . $action . ' está en la matriz' );
	}
}

/* ---------------- E12: simular no escribe ---------------- */
// `dry_run: true` pasa sin código (y el chat lo manda antes de enseñar la tarjeta): con él ninguna escritura de la
// tienda le pide a WooCommerce que cambie algo ni deja nada guardado. Hosting no simula: lo rechaza sin hacer nada.
// (Las de Tienda, con el plugin real, están en tests/store-dry-run.php.)
$simulated = 0;
foreach ( $matrix as $case ) {
	if ( 0 !== strpos( $case[0], 'digitalisimo-woo/' ) ) continue;
	$GLOBALS['rest'] = array();
	$before          = serialize( array( $GLOBALS['options'], $GLOBALS['transients'], $GLOBALS['wpdb']->rows ) );
	$r               = woo( substr( $case[0], strlen( 'digitalisimo-woo/' ) ), $case[1] + array( 'dry_run' => true ) );
	check( is_array( $r ) && true === ( $r['dry_run'] ?? null ) && empty( $r['needs_confirmation'] ), 'E12: ' . $case[0] . ' ' . json_encode( $case[1], JSON_UNESCAPED_UNICODE ) . ' con dry_run responde la simulación, sin pedir código: ' . tj( $r ) );
	check( array() === wrote() && serialize( array( $GLOBALS['options'], $GLOBALS['transients'], $GLOBALS['wpdb']->rows ) ) === $before, 'E12: y no cambia nada (ni en WooCommerce ni guardado): ' . $case[0] . ' ' . json_encode( $case[1], JSON_UNESCAPED_UNICODE ) );
	$simulated++;
}
check( $simulated >= 80, 'E12: se simularon ' . $simulated . ' escrituras de la tienda' );
$GLOBALS['hosting'] = array();
foreach ( $matrix as $case ) {
	if ( 0 !== strpos( $case[0], 'digitalisimo-hosting/' ) ) continue;
	$r = Hosting::call( substr( $case[0], strlen( 'digitalisimo-hosting/' ) ), $case[1] + array( 'dry_run' => true ) );
	check( is_wp_error( $r ) && 'digitalisimo_hosting_mcp_input' === $r->get_error_code() && array() === $GLOBALS['hosting'], 'E12: Hosting no simula: ' . json_encode( $case[1] ) . ' con dry_run se rechaza sin hacer nada: ' . tj( $r ) );
}
$GLOBALS['rest'] = array();

/* ---------------- E10: con IA Tools, la primera respuesta es la tarjeta ---------------- */
$GLOBALS['rest'] = array();
$in = array( 'action' => 'create', 'resource' => 'refund', 'order_id' => 12, 'api_refund' => true, 'data' => array( 'amount' => '500.00' ) );
$r1 = mcp( 'digitalisimo-woo/orders', $in );
check( asks( $r1 ) && array() === wrote() && 'Voy a registrar un reembolso de $500 en el pedido 12.' === $r1['text'] && 'Se le devuelve el dinero al cliente por su forma de pago: eso no tiene vuelta atrás.' === $r1['final'] && 'Sí, entiendo que se le devuelve el dinero.' === $r1['confirm_label'], 'E10: el texto, el aviso y la casilla son los de la tarjeta: ' . tj( $r1 ) );
$r2 = mcp( 'digitalisimo-woo/orders', $in + array( 'confirm_code' => code_of( $r1 ) ) );
check( done( $r2 ) && '/wc/v3/orders/12/refunds' === last_write()[1], 'E10: y con el código se hace: ' . tj( $r2 ) );
$GLOBALS['rest'] = array();
$in = array( 'action' => 'update', 'resource' => 'payment_gateway', 'gateway_id' => 'bacs', 'data' => array( 'settings' => array( 'account_details' => array( array( 'account_name' => 'Otro Titular', 'bank_name' => 'Banco X', 'account_number' => '111222333' ) ) ) ) );
$r1 = mcp( 'digitalisimo-woo/store-settings', $in );
check( asks( $r1 ) && false !== strpos( (string) $r1['text'], 'la cuenta para recibir pagos a' ) && false !== strpos( (string) $r1['text'], '111222333' ) && 'Sí, revisé que la cuenta es la mía.' === $r1['confirm_label'], 'E10: la cuenta de banco nueva se dice completa, como en la tarjeta: ' . tj( $r1 ) );
$r1 = mcp( 'digitalisimo-hosting/settings', array( 'action' => 'manual-payment', 'service' => 31, 'months' => 12, 'method' => 'cash' ) );
check( asks( $r1 ) && 'Sí, ya recibí ese pago.' === $r1['confirm_label'] && false !== strpos( (string) $r1['text'], 'un año' ), 'E10: el pago manual de Hosting, con la tarjeta: ' . tj( $r1 ) );
$r1 = mcp( 'digitalisimo-store/rules', array( 'action' => 'delete', 'rule_id' => 'r1' ) );
check( asks( $r1 ) && '' !== trim( (string) $r1['text'] ), 'E10: Tienda, también: ' . tj( $r1 ) );
$r  = mcp( 'digitalisimo-woo/products', array( 'action' => 'update', 'product_id' => 40, 'data' => array( 'regular_price' => '95' ) ) );
check( done( $r ), 'E10: lo que no lleva casilla sigue en una llamada: ' . tj( $r ) );
$GLOBALS['rest'] = array();

/* ---------------- E11: en el chat nada cambia para la persona ---------------- */
$catalog = Digitalisimo_AI_Assistant_Tools::catalog();
foreach ( $names as $name ) {
	$entry = $catalog[ $name ] ?? array();
	check( $entry && ! isset( $entry['schema']['properties']['confirm_code'] ) && false === strpos( (string) $entry['description'], 'confirm_code' ) && false === strpos( (string) $entry['description'], 'dos pasos' ), 'E11: al modelo del chat no se le enseña confirm_code (' . $name . ')' );
}
// También si la herramienta no trae la marca (otro registro, otra versión): la nota del segundo paso es la misma frase
// en los dos plugins y con ella basta. Una con su propio confirm_code y sin esa nota (Skydropx) queda como está.
check( Confirm::NOTE === Digitalisimo_AI_Confirm::NOTE, 'E11: la nota del segundo paso es la misma frase en Elements y en IA Tools' );
$bare = $defs['digitalisimo-woo/coupons'];
unset( $bare['meta']['digitalisimo']['confirm'] );
list( $seen_schema, $seen_text ) = Digitalisimo_AI_Confirm::for_chat( 'digitalisimo-woo/coupons', $bare['input_schema'], $bare['description'], $bare['meta'] );
check( ! isset( $seen_schema['properties']['confirm_code'] ) && false === strpos( $seen_text, 'confirm_code' ) && isset( $seen_schema['properties']['coupon_id'] ), 'E11: sin la marca también se quitan el campo y la nota' );
list( $seen_schema, $seen_text ) = Digitalisimo_AI_Confirm::for_chat( 'digitalisimo-woo/skydropx', array( 'type' => 'object', 'properties' => array( 'confirm_code' => array( 'type' => 'string' ) ) ), 'Guías: el confirm_code de la tarjeta.', array( 'digitalisimo' => array( 'dry_run' => false ) ) );
check( isset( $seen_schema['properties']['confirm_code'] ) && false !== strpos( $seen_text, 'confirm_code' ), 'E11: las guías de Skydropx, con su propio código, quedan como están' );
$desk  = new ReflectionProperty( 'Digitalisimo_AI_Assistant_Context', 'desk' );
if ( PHP_VERSION_ID < 80100 ) $desk->setAccessible( true );
$req   = function ( array $params = array() ) { return new WP_REST_Request( $params, array( 'X-Digitalisimo-Assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) ); };
$route = function ( $callback, WP_REST_Request $request ) use ( $desk ) {
	$desk->setValue( null, 0 );
	$allowed = Digitalisimo_AI_Assistant::permission( $request );
	return true === $allowed ? call_user_func( array( 'Digitalisimo_AI_Assistant', $callback ), $request ) : $allowed;
};
$of      = function ( $events, $type ) { return array_values( array_filter( $events, function ( $e ) use ( $type ) { return $e['type'] === $type; } ) ); };
$n       = 0;
$propose = function ( $tool, array $input, $message = 'hazlo' ) use ( $route, $req, $of, &$n ) {
	$GLOBALS['script'] = array( array( 'text' => 'Va.', 'calls' => array( array( 'id' => 'toolu_e' . ( ++$n ), 'name' => $tool, 'input' => $input ) ) ), 'Listo.' );
	$res               = $route( 'rest_message', $req( array( 'message' => $message ) ) );
	check( $res instanceof WP_REST_Response, 'La ruta responde con eventos' );
	$ev = $res->data['events'];
	return array( $ev[0]['id'] ?? 0, $of( $ev, 'confirm' )[0]['action'] ?? null, $of( $ev, 'tool' )[0]['message'] ?? array() );
};
$approve = function ( $conv, $card, $explicit = false ) use ( $route, $req, $of ) {
	$GLOBALS['script'] = array( 'Listo.' );
	$r = $route( 'rest_confirm', $req( array( 'conversation' => $conv, 'action' => $card['id'] ?? '', 'decision' => 'approve', 'explicit' => $explicit ) ) );
	return $r instanceof WP_REST_Response ? ( $of( $r->data['events'], 'tool' )[0]['message'] ?? array() ) : $r;
};
$del = array( 'action' => 'delete', 'customer_id' => 3, 'force' => true );
list( $cid, $card ) = $propose( 'digitalisimo-woo-customers', $del, 'borra la cuenta de Carla' );
check( $card && true === $card['ack'] && false !== strpos( (string) $card['text'], 'Carla Cliente' ) && array() === wrote(), 'E11: en el chat sigue la tarjeta con su casilla y nada se hace antes: ' . tj( $card ) );
check( ! array_key_exists( 'server_input', (array) $card ) && false === strpos( tj( $card ), 'confirm' ), 'E11: la tarjeta que va al navegador no lleva códigos' );
check( false === strpos( json_encode( $GLOBALS['model_calls'] ), 'confirm_code' ), 'E11: con la tarjeta pendiente, el modelo no vio ningún código' );
$res = $approve( $cid, $card, false );
check( is_wp_error( $res ) && array() === wrote(), 'E11: sin marcar la casilla el servidor no lo hace' );
$res = $approve( $cid, $card, true );
check( 'ok' === ( $res['status'] ?? '' ) && array( 'DELETE', '/wc/v3/customers/3', array( 'force' => true ), null ) === last_write(), 'E11: con la casilla, sí: ' . tj( $res ) );
check( false === strpos( json_encode( $GLOBALS['model_calls'] ), 'confirm_code' ) && false === strpos( json_encode( get_option( Digitalisimo_AI_Assistant_Tools::LOG ) ), 'confirm_code' ), 'E11: el modelo y la bitácora del Asistente nunca ven el código' );
$GLOBALS['rest'] = array();
// El modelo no puede saltarse la tarjeta escribiendo él un código.
list( $cid, $card, $tool ) = $propose( 'digitalisimo-woo-customers', $del + array( 'confirm_code' => '0123456789abcdef' ), 'hazlo ya' );
check( array() === wrote() && ( $card ? true === $card['ack'] : 'ok' !== ( $tool['status'] ?? '' ) ), 'E11: un código escrito por el modelo no hace nada: ' . tj( $card ?: $tool ) );
// Si algo cambió desde que se mostró la tarjeta, no se hace.
list( $cid, $card ) = $propose( 'digitalisimo-woo-customers', $del, 'borra la cuenta de Carla' );
$GLOBALS['users'][3]['name'] = 'Carla Cambiada';
$res = $approve( $cid, $card, true );
check( array() === wrote() && is_array( $res ) && 'ok' !== ( $res['status'] ?? '' ), 'E11: si cambió lo que decía la tarjeta, al confirmar no se hace: ' . tj( $res ) );
$GLOBALS['users'][3]['name'] = 'Carla Cliente';
// Lo que la herramienta de clientes nunca hace, tampoco desde el chat.
list( $cid, $card, $tool ) = $propose( 'digitalisimo-woo-customers', array( 'action' => 'update', 'customer_id' => 4, 'data' => array( 'password' => 'Nueva-Clave-123' ) ), 'cámbiale la contraseña a Beto' );
$res = $card ? $approve( $cid, $card, true ) : $tool;
check( array() === wrote() && is_array( $res ) && 'ok' !== ( $res['status'] ?? '' ), 'E11: la contraseña de una cuenta tampoco se cambia desde el chat: ' . tj( $res ) );
// Un pago manual de Hosting desde el chat.
$GLOBALS['hosting'] = array();
list( $cid, $card ) = $propose( 'digitalisimo-hosting-settings', array( 'action' => 'manual-payment', 'service' => 31, 'months' => 12, 'method' => 'cash' ), 'registra el pago' );
$res = $approve( $cid, $card, true );
check( $card && true === $card['ack'] && 'ok' === ( $res['status'] ?? '' ) && 1 === count( $GLOBALS['hosting'] ), 'E11: el pago manual de Hosting, con su casilla: ' . tj( $res ) );
// Lo que no lleva casilla se confirma como siempre.
list( $cid, $card ) = $propose( 'digitalisimo-woo-customers', array( 'action' => 'update', 'customer_id' => 3, 'data' => array( 'first_name' => 'Carla' ) ), 'corrige su nombre' );
$res = $approve( $cid, $card, false );
check( $card && empty( $card['ack'] ) && 'ok' === ( $res['status'] ?? '' ) && 1 === count( wrote() ), 'E11: un cambio sin casilla sigue confirmándose con un clic: ' . tj( $res ) );
$GLOBALS['rest'] = array();
// Con un IA Tools anterior a este acuerdo (no guarda la huella ni pide el código), la tarjeta confirmada sigue valiendo.
$kept = array( $GLOBALS['hooks']['digitalisimo_mcp_confirm_seals'] ?? array(), $GLOBALS['hooks']['digitalisimo_mcp_confirm_bind'] ?? array() );
unset( $GLOBALS['hooks']['digitalisimo_mcp_confirm_seals'], $GLOBALS['hooks']['digitalisimo_mcp_confirm_bind'] );
list( $cid, $card ) = $propose( 'digitalisimo-woo-customers', array( 'action' => 'delete', 'customer_id' => 7, 'force' => true ), 'borra la cuenta de Ciro' );
$res = $approve( $cid, $card, true );
check( $card && true === $card['ack'] && 'ok' === ( $res['status'] ?? '' ) && array( 'DELETE', '/wc/v3/customers/7', array( 'force' => true ), null ) === last_write(), 'E11: con un IA Tools anterior, la casilla confirmada sigue ejecutando: ' . tj( $res ) );
$GLOBALS['rest'] = array();
$r1 = mcp( 'digitalisimo-woo/customers', array( 'action' => 'delete', 'customer_id' => 7, 'force' => true ) );
check( asks( $r1 ) && array() === wrote(), 'E11: y por el MCP, fuera del chat, se sigue pidiendo el segundo paso' );
list( $GLOBALS['hooks']['digitalisimo_mcp_confirm_seals'], $GLOBALS['hooks']['digitalisimo_mcp_confirm_bind'] ) = $kept;

echo 'Elements, segundo paso por el MCP: ' . $solo . ' comprobaciones sin IA Tools y ' . ( $GLOBALS['checks'] - $solo ) . " con IA Tools, todas correctas.\n";
