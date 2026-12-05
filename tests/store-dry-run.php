<?php
/**
 * DIGITALÍSIMO Tienda · simular no escribe (revisión crítica del 2026-12-04). `dry_run: true` es lo que el Asistente
 * manda ANTES de enseñar la tarjeta y lo que deja pasar sin código al segundo paso del MCP, así que una acción que
 * escribe con `dry_run` haría el cambio antes de que la persona confirme. Con el DIGITALÍSIMO Tienda real detrás de las
 * herramientas `digitalisimo-store/*` de Elements (`Store\Mcp\Executor`) y WordPress simulado:
 *   D1  cada acción que escribe de cada herramienta (módulos, reglas, complementos, códigos, ofertas y campañas) está en
 *       la tabla de esta prueba: una nueva no se queda sin probar;
 *   D2  con `dry_run: true` cada una responde bien y NO cambia nada: ni opciones, ni entradas, ni metas, ni términos, ni
 *       pedidos, ni productos (se compara el sitio entero antes y después), también por la entrada del MCP
 *       (`Executor::call()`), que la deja pasar sin código;
 *   D3  la bitácora de Tienda la anota como simulación, y lo que anota como simulación no escribió;
 *   D4  sin `dry_run` las mismas llamadas sí cambian algo (la tabla prueba llamadas de verdad);
 *   D5  con un DIGITALÍSIMO Tienda anterior (sin `Rules\Api::SIMULATES`: `restore` y `undo` de las reglas se ejecutaban
 *       aunque llegara `dry_run`), Elements no le manda esa simulación: responde que hay que actualizar, sin hacer nada.
 *   D6  sin IA Tools, la primera respuesta del segundo paso dice de qué regla, grupo, oferta, campaña o pedido se trata,
 *       por su nombre (nunca el código de un pedido), y ese nombre es parte de lo confirmado.
 * Falla con el código de 3d40f348 (Tienda 1.0.5): `rules restore` y `rules undo` con `dry_run` restauraban y deshacían.
 * Uso: php tests/store-dry-run.php
 */
require __DIR__ . '/fixtures/store-wp.php';
require __DIR__ . '/fixtures/store-db.php';
define( 'DIGITALISIMO_STORE_DIR', realpath( __DIR__ . '/../digitalisimo-store' ) . '/' );
define( 'DIGITALISIMO_STORE_FILE', WP_PLUGIN_DIR . '/digitalisimo-store/digitalisimo-store.php' );
define( 'DIGITALISIMO_STORE_VERSION', '9.9.9' );
function taxonomy_exists( $taxonomy ) { return isset( $GLOBALS['wp']['taxonomies'][ $taxonomy ] ); }
function register_taxonomy( $taxonomy, $type, $args ) { $GLOBALS['wp']['taxonomies'][ $taxonomy ] = array( $type, $args ); }
function wc_get_coupon_id_by_code( $code ) { return $GLOBALS['coupons'][ strtolower( $code ) ] ?? 0; }
function wp_create_nonce( $action ) { return 'n-' . md5( $action ); }
function wp_verify_nonce( $nonce, $action ) { return 'n-' . md5( $action ) === $nonce; }
function wp_kses_post( $html ) { return $html; }
function is_product() { return false; }
function get_current_blog_id() { return 1; }
function wp_salt( $scheme = 'auth' ) { return 'sal-de-prueba'; }
foreach ( array( 'conditions', 'originals', 'modules', 'lock' ) as $part ) require DIGITALISIMO_STORE_DIR . 'includes/class-' . $part . '.php';
$elements = __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-store/mcp/';
require $elements . 'class-tools.php';
require $elements . 'class-executor.php';
use Digitalisimo\Elements\Store\Mcp\Executor;
use Digitalisimo\Elements\Store\Mcp\Tools;
use Digitalisimo\Store\Modules;

/* ---------------- La tienda: todos los módulos encendidos y algo en cada uno ---------------- */
$GLOBALS['wp']['caps'] = array( 'manage_woocommerce', 'manage_options', 'activate_plugins', 'edit_products', 'edit_shop_orders', 'view_woocommerce_reports' );
$GLOBALS['wp']['user'] = 1;
foreach ( array( 'rules', 'addons', 'codes', 'offers', 'campaigns' ) as $module ) {
	$on = Modules::enable( $module );
	store_check( is_array( $on ) && ! empty( $on['changed'] ), 'Se enciende el módulo ' . $module . ': ' . ( is_wp_error( $on ) ? $on->get_error_message() : '' ) );
}
Modules::load();
store_check( array( 'modules', 'rules', 'addons', 'codes', 'offers', 'campaigns' ) === Tools::available(), 'Las seis herramientas de Tienda están: ' . implode( ', ', Tools::available() ) );

/** El sitio entero, para comparar antes y después (sin la bitácora de las herramientas ni la lista de consultas). */
function site() {
	$wp = $GLOBALS['wp'];
	unset( $wp['options'][ Executor::LOG ], $wp['actions_done'], $wp['filters'] );
	// Los códigos del segundo paso (y su índice) no son la tienda.
	foreach ( array_keys( $wp['options'] ) as $key ) if ( 0 === strpos( (string) $key, '_transient_digitalisimo_mcp_confirm_' ) ) unset( $wp['options'][ $key ] );
	$db = $GLOBALS['store_db'];
	unset( $db['queries'] );
	return md5( serialize( array( $wp, $db, $GLOBALS['store_products'] ?? array(), $GLOBALS['coupons'] ?? array() ) ) );
}
function run( $tool, array $input ) { return Executor::run( $tool, $input ); }
function ok( $r, $what ) { store_check( is_array( $r ) && ! is_wp_error( $r ), $what . ': ' . ( is_wp_error( $r ) ? $r->get_error_code() . ' ' . $r->get_error_message() : json_encode( $r ) ) ); return is_array( $r ) ? $r : array(); }
function last_log() { $log = get_option( Executor::LOG, array() ); return $log[0] ?? array(); }

$GLOBALS['store_products'][7] = new Store_Test_Meta_Product( 7, '1000', array( 30 ) );
$GLOBALS['store_products'][8] = new Store_Test_Meta_Product( 8, '200', array( 30 ) );
store_test_term( 30, 'Muebles' );
$GLOBALS['coupons'] = array( 'verano' => 501, 'otono' => 502 );
store_test_order( 900, 'processing', array() );
store_test_order( 901, 'processing', array() );

// Reglas: una viva, una en la papelera y un cambio que se puede deshacer.
$rule_data = array( 'name' => 'Sin contra entrega lejos', 'target' => 'payment', 'action' => 'hide', 'items' => array( 'cod' ), 'conditions' => array( array( 'type' => 'postcode', 'op' => 'in', 'value' => '64000' ) ) );
$rule      = ok( run( 'rules', array( 'action' => 'create', 'rule' => $rule_data ) ), 'Se crea una regla' )['rule']['id'] ?? '';
$rule_bin  = ok( run( 'rules', array( 'action' => 'create', 'rule' => array( 'name' => 'Vieja' ) + $rule_data ) ), 'Se crea otra regla' )['rule']['id'] ?? '';
ok( run( 'rules', array( 'action' => 'delete', 'rule_id' => $rule_bin ) ), 'Va a la papelera' );
$rule_undo = ok( run( 'rules', array( 'action' => 'create', 'rule' => array( 'name' => 'Para deshacer' ) + $rule_data ) ), 'Se crea una tercera regla' )['rule']['id'] ?? '';
ok( run( 'rules', array( 'action' => 'update', 'rule_id' => $rule_undo, 'rule' => array( 'name' => 'Para deshacer, cambiada' ) ) ), 'Se cambia' );
$rule_change = ok( run( 'rules', array( 'action' => 'changes' ) ), 'Hay cambios de reglas' )['changes'][0]['change_id'] ?? '';

// Complementos: un grupo vivo, uno en la papelera y un cambio.
$group_data = array( 'name' => 'Grabado', 'all_products' => true, 'addons' => array( array( 'name' => 'Texto', 'type' => 'custom_text', 'price' => 50 ) ) );
$group      = ok( run( 'addons', array( 'action' => 'create', 'group' => $group_data ) ), 'Se crea un grupo de complementos' )['group']['id'] ?? 0;
$group_bin  = ok( run( 'addons', array( 'action' => 'create', 'group' => array( 'name' => 'Viejo' ) + $group_data ) ), 'Se crea otro grupo' )['group']['id'] ?? 0;
ok( run( 'addons', array( 'action' => 'delete', 'group_id' => $group_bin ) ), 'Va a la papelera' );
$group_change = ok( run( 'addons', array( 'action' => 'changes' ) ), 'Hay cambios de complementos' )['changes'][0]['id'] ?? ( run( 'addons', array( 'action' => 'changes' ) )['changes'][0]['change_id'] ?? '' );

// Códigos: un pedido con su código.
$code = ok( run( 'codes', array( 'action' => 'lookup', 'order_id' => 900 ) ), 'El pedido tiene su código' )['code'] ?? '';

// Ofertas: una viva y una en la papelera.
$offer_data = array( 'name' => 'Lleva el cojín', 'type' => 'cart', 'product_id' => 8, 'discount_type' => 'amount', 'discount_value' => 20 );
$offer      = ok( run( 'offers', array( 'action' => 'create', 'offer' => $offer_data ) ), 'Se crea una oferta' )['offer']['id'] ?? '';
$offer_bin  = ok( run( 'offers', array( 'action' => 'create', 'offer' => array( 'name' => 'Vieja' ) + $offer_data ) ), 'Se crea otra oferta' )['offer']['id'] ?? '';
ok( run( 'offers', array( 'action' => 'delete', 'offer_id' => $offer_bin ) ), 'Va a la papelera' );

// Campañas: una con fechas.
$campaign = ok( run( 'campaigns', array( 'action' => 'create', 'campaign' => array( 'name' => 'Buen Fin', 'start' => '2026-11-13', 'end' => '2026-11-17', 'limit' => 100 ) ) ), 'Se crea una campaña' )['campaign']['id'] ?? 0;
store_check( '' !== $rule && '' !== $rule_bin && '' !== $rule_change && $group && $group_bin && '' !== (string) $group_change && '' !== $code && '' !== $offer && '' !== $offer_bin && $campaign, 'La tienda de prueba tiene de todo: ' . json_encode( array( $rule, $rule_bin, $rule_change, $group, $group_bin, $group_change, $code, $offer, $offer_bin, $campaign ) ) );

/* ---------------- D1: cada acción que escribe está en la tabla ---------------- */
// Herramienta => acción => la llamada (sin dry_run). `changes`: false si, hecha de verdad, puede no cambiar nada aquí.
$table = array(
	'modules'   => array(
		'enable'  => array( 'module' => 'codes' ),
		'disable' => array( 'module' => 'codes', 'confirm' => true ),
	),
	'rules'     => array(
		'create'   => array( 'rule' => array( 'name' => 'Nueva' ) + $rule_data ),
		'update'   => array( 'rule_id' => $rule, 'rule' => array( 'enabled' => false ) ),
		'delete'   => array( 'rule_id' => $rule ),
		'restore'  => array( 'rule_id' => $rule_bin ),
		'undo'     => array( 'change_id' => $rule_change ),
		'import'   => array(),
		'settings' => array( 'debug' => true ),
	),
	'addons'    => array(
		'create'  => array( 'group' => array( 'name' => 'Nuevo' ) + $group_data ),
		'update'  => array( 'group_id' => $group, 'group' => array( 'name' => 'Grabado láser' ) ),
		'delete'  => array( 'group_id' => $group ),
		'restore' => array( 'group_id' => $group_bin ),
		'assign'  => array( 'product_id' => 7, 'addons' => array( array( 'name' => 'Moño', 'type' => 'checkbox', 'options' => array( array( 'label' => 'Sí', 'price' => 30 ) ) ) ) ),
		'undo'    => array( 'change_id' => (string) $group_change ),
	),
	'codes'     => array(
		'checkin'    => array( 'code' => $code ),
		'checkout'   => array( 'code' => $code ),
		'complete'   => array( 'code' => $code ),
		'regenerate' => array( 'order_id' => 900, 'confirm' => true ),
		'settings'   => array( 'settings' => array( 'paid_only' => false, 'type' => 'code128' ) ),
	),
	'offers'    => array(
		'create'  => array( 'offer' => array( 'name' => 'Nueva' ) + $offer_data ),
		'update'  => array( 'offer_id' => $offer, 'offer' => array( 'name' => 'Lleva dos cojines' ) ),
		'delete'  => array( 'offer_id' => $offer ),
		'restore' => array( 'offer_id' => $offer_bin ),
	),
	'campaigns' => array(
		'create' => array( 'campaign' => array( 'name' => 'Navidad', 'limit' => 5 ) ),
		'update' => array( 'campaign_id' => $campaign, 'campaign' => array( 'name' => 'El Buen Fin', 'limit' => 50 ) ),
		'assign' => array( 'campaign_id' => $campaign, 'coupons' => array( 'verano', 'otono' ) ),
		'delete' => array( 'campaign_id' => $campaign, 'confirm' => true ),
	),
);
// Lo que, hecho de verdad en esta tienda de prueba, puede no dejar huella (no hay nada que importar; un pedido ya entregado).
$quiet = array( 'rules import', 'codes checkout', 'codes complete' );
$writes = 0;
foreach ( Tools::ACTIONS as $tool => $actions ) {
	foreach ( $actions as $action ) {
		$input = array( 'action' => $action ) + ( $table[ $tool ][ $action ] ?? array() );
		if ( ! Tools::is_write( $tool, $action, $input ) && ! isset( $table[ $tool ][ $action ] ) ) {
			// Lee: también con dry_run deja el sitio igual (y no debe estar en la tabla).
			continue;
		}
		$writes++;
		store_check( isset( $table[ $tool ][ $action ] ), 'D1: ' . $tool . ' ' . $action . ' escribe y está en la tabla de esta prueba' );
		store_check( Tools::is_write( $tool, $action, $input ), 'D1: ' . $tool . ' ' . $action . ' se toma como escritura con esa entrada' );
	}
}
foreach ( $table as $tool => $actions ) {
	foreach ( array_keys( $actions ) as $action ) store_check( in_array( $action, Tools::ACTIONS[ $tool ], true ), 'D1: ' . $tool . ' ' . $action . ' existe en la herramienta' );
}
store_check( $writes >= 28, 'D1: se prueban las ' . $writes . ' acciones que escriben' );

/* ---------------- D2 y D3: con dry_run ninguna cambia nada, y la bitácora dice que fue simulación ---------------- */
foreach ( $table as $tool => $actions ) {
	foreach ( $actions as $action => $args ) {
		$input  = array( 'action' => $action, 'dry_run' => true ) + $args;
		$before = site();
		$r      = run( $tool, $input );
		store_check( is_array( $r ) && ! is_wp_error( $r ), 'D2: ' . $tool . ' ' . $action . ' con dry_run responde: ' . ( is_wp_error( $r ) ? $r->get_error_code() . ' ' . $r->get_error_message() : '' ) );
		store_check( $before === site(), 'D2: ' . $tool . ' ' . $action . ' con dry_run NO cambia nada en el sitio' );
		$log = last_log();
		store_check( $tool === ( $log['tool'] ?? '' ) && $action === ( $log['action'] ?? '' ) && true === ( $log['dry_run'] ?? null ) && 'ok' === ( $log['result'] ?? '' ), 'D3: la bitácora anota ' . $tool . ' ' . $action . ' como simulación: ' . json_encode( $log ) );
		// Por la entrada del MCP: una simulación no pide código, y tampoco escribe.
		$before = site();
		$r      = Executor::call( $tool, $input );
		store_check( is_array( $r ) && empty( $r['needs_confirmation'] ) && $before === site(), 'D2: por el MCP, ' . $tool . ' ' . $action . ' con dry_run pasa sin código y sin cambiar nada' );
		// Sin dry_run sí pide el segundo paso, y pedirlo tampoco cambia nada de la tienda.
		$r = Executor::call( $tool, array( 'action' => $action ) + $args );
		store_check( is_array( $r ) && true === ( $r['needs_confirmation'] ?? null ), 'D2: sin dry_run, ' . $tool . ' ' . $action . ' pide el segundo paso' );
	}
}

/* ---------------- D5: con un Tienda anterior, Elements no manda la simulación que ese Tienda ejecutaría ---------------- */
store_check( defined( 'Digitalisimo\\Store\\Rules\\Api::SIMULATES' ) && in_array( 'restore', \Digitalisimo\Store\Rules\Api::SIMULATES, true ) && in_array( 'undo', \Digitalisimo\Store\Rules\Api::SIMULATES, true ), 'D5: este Tienda dice que restore y undo de las reglas respetan dry_run' );
final class Old_Rules_Api {
	public static $ran = array();
	public static function run( $action, array $input ) { self::$ran[] = array( $action, $input ); return array( 'ok' => true ); }
}
store_check( Executor::simulates( 'rules', 'restore', 'Old_Rules_Api' ) === false && Executor::simulates( 'rules', 'undo', 'Old_Rules_Api' ) === false && Executor::simulates( 'rules', 'delete', 'Old_Rules_Api' ) === true && Executor::simulates( 'rules', 'restore', Tools::APIS['rules'] ) === true && Executor::simulates( 'offers', 'restore', 'Old_Rules_Api' ) === true, 'D5: sólo restore y undo de las reglas de un Tienda sin SIMULATES quedan sin simular' );

/* ---------------- D6: sin IA Tools, la primera respuesta dice de qué se trata, por su nombre ---------------- */
foreach ( array(
	array( 'rules', array( 'action' => 'delete', 'rule_id' => $rule ), 'mandar a la papelera la regla de pago y envío «Sin contra entrega lejos»' ),
	array( 'rules', array( 'action' => 'restore', 'rule_id' => $rule_bin ), 'sacar de la papelera la regla de pago y envío «Vieja»' ),
	array( 'rules', array( 'action' => 'create', 'rule' => array( 'name' => 'Nueva' ) + $rule_data ), 'crear la regla de pago y envío «Nueva»' ),
	array( 'addons', array( 'action' => 'update', 'group_id' => $group, 'group' => array( 'name' => 'Grabado láser' ) ), 'cambiar el grupo de complementos de producto «Grabado»' ),
	array( 'addons', array( 'action' => 'assign', 'product_id' => 7, 'addons' => array() ), 'los complementos propios del producto 7' ),
	array( 'offers', array( 'action' => 'delete', 'offer_id' => $offer ), 'mandar a la papelera la oferta «Lleva el cojín»' ),
	array( 'campaigns', array( 'action' => 'delete', 'campaign_id' => $campaign, 'confirm' => true ), 'borrar la campaña de cupones «Buen Fin»' ),
	array( 'campaigns', array( 'action' => 'assign', 'campaign_id' => $campaign, 'coupons' => array( 'verano', 'otono' ) ), 'los cupones (pongo 2) de la campaña de cupones «Buen Fin»' ),
	array( 'codes', array( 'action' => 'checkin', 'code' => $code ), 'registrar la entrada del pedido 900' ),
	array( 'codes', array( 'action' => 'regenerate', 'order_id' => 900, 'confirm' => true ), 'cambiar el código del pedido 900' ),
	array( 'modules', array( 'action' => 'disable', 'module' => 'codes', 'confirm' => true ), 'apagar el módulo «codes» de tu tienda' ),
) as $case ) {
	$before = site();
	$r      = Executor::call( $case[0], $case[1] );
	store_check( is_array( $r ) && true === ( $r['needs_confirmation'] ?? null ) && false !== strpos( (string) $r['text'], $case[2] ) && $before === site(), 'D6: ' . $case[0] . ' ' . $case[1]['action'] . ' dice «' . $case[2] . '»: ' . json_encode( is_array( $r ) ? $r['text'] : null, JSON_UNESCAPED_UNICODE ) );
	store_check( is_array( $r ) && false === strpos( json_encode( $r ), $code ), 'D6: sin repetir el código del pedido (es lo que abre la puerta)' );
}
// Lo que se mostró es parte de lo confirmado: si la regla ya es otra, el código no vale.
$r1 = Executor::call( 'rules', array( 'action' => 'delete', 'rule_id' => $rule ) );
run( 'rules', array( 'action' => 'update', 'rule_id' => $rule, 'rule' => array( 'name' => 'Otra cosa' ) ) );
$bad = Executor::call( 'rules', array( 'action' => 'delete', 'rule_id' => $rule, 'confirm_code' => (string) ( $r1['confirm_code'] ?? '' ) ) );
store_check( is_wp_error( $bad ) && 'digitalisimo_mcp_confirm_changed' === $bad->get_error_code() && empty( \Digitalisimo\Store\Rules\Rules::all()[ $rule ]['deleted'] ), 'D6: si la regla cambió de nombre desde el aviso, el código no sirve y no se borra: ' . ( is_wp_error( $bad ) ? $bad->get_error_code() : json_encode( $bad ) ) );
run( 'rules', array( 'action' => 'update', 'rule_id' => $rule, 'rule' => array( 'name' => 'Sin contra entrega lejos' ) ) );

/* ---------------- D4: sin dry_run, las mismas llamadas sí cambian la tienda ---------------- */
foreach ( $table as $tool => $actions ) {
	foreach ( $actions as $action => $args ) {
		if ( 'modules' === $tool ) continue; // Apagar y encender se prueban al final, de una vez.
		$before = site();
		$r      = run( $tool, array( 'action' => $action ) + $args );
		if ( in_array( $tool . ' ' . $action, $quiet, true ) ) continue;
		store_check( is_array( $r ) && ! is_wp_error( $r ) && $before !== site(), 'D4: sin dry_run, ' . $tool . ' ' . $action . ' sí cambia la tienda: ' . ( is_wp_error( $r ) ? $r->get_error_code() . ' ' . $r->get_error_message() : '' ) );
		store_check( false === ( last_log()['dry_run'] ?? null ) && $action === ( last_log()['action'] ?? '' ), 'D4: y la bitácora no lo anota como simulación' );
	}
}
$before = site();
ok( run( 'modules', array( 'action' => 'disable', 'module' => 'codes', 'confirm' => true ) ), 'Se apaga un módulo' );
store_check( $before !== site() && ! Modules::is_enabled( 'codes' ), 'D4: sin dry_run, apagar un módulo lo apaga' );
$before = site();
ok( run( 'modules', array( 'action' => 'enable', 'module' => 'codes' ) ), 'Se enciende de nuevo' );
store_check( $before !== site() && Modules::is_enabled( 'codes' ), 'D4: y encenderlo lo enciende' );

store_done( 'Tienda, simular no escribe (' . $writes . ' acciones)' );
