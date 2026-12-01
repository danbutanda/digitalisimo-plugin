<?php
/**
 * Reglas de pago y envío de DIGITALÍSIMO Tienda con WordPress y WooCommerce simulados (tests/fixtures/store-wp.php):
 * guardar, combinar, papelera de 30 días, restaurar, deshacer, simulación sin guardar (dry_run), la simulación de una
 * compra (también con una regla sin guardar), y los ganchos de la tienda: formas de pago (sólo fuera del escritorio),
 * envíos, la huella de los paquetes (cambia con cada guardado y con la forma de pago), el destino bloqueado en el pago
 * clásico (con lo enviado en el formulario) y en el de bloques (error del carrito de la Store API), el depurador sólo
 * para quien administra la tienda y la importación desde el plugin de pagos y envíos condicionales (idempotente,
 * cortada a la mitad y con lo que no tiene equivalente apagado). Falla sin el código: los archivos no existen.
 */
require __DIR__ . '/fixtures/store-wp.php';
define( 'DIGITALISIMO_STORE_DIR', realpath( __DIR__ . '/../digitalisimo-store' ) . '/' );
require DIGITALISIMO_STORE_DIR . 'includes/class-conditions.php';
foreach ( array( 'engine', 'rules', 'context', 'runtime', 'csp-import', 'api' ) as $part ) require DIGITALISIMO_STORE_DIR . 'modules/rules/class-' . $part . '.php';

use Digitalisimo\Store\Rules\Api;
use Digitalisimo\Store\Rules\Csp_Import;
use Digitalisimo\Store\Rules\Rules;
use Digitalisimo\Store\Rules\Runtime;

$wc = WC();

// 1. Crear, leer, combinar.
$cod = Rules::create( array( 'name' => 'Contra entrega local', 'target' => 'payment', 'action' => 'show', 'items' => array( 'cod' ), 'conditions' => array( array( 'type' => 'postcode', 'op' => 'in', 'value' => '64000-64999' ) ) ) );
store_check( is_array( $cod ) && preg_match( '/^r[a-z0-9]{6,20}$/', $cod['id'] ) && $cod['created'] > 0 && 1 === Rules::version(), 'create guarda la regla con su id y sube la versión.' );
$stored = get_option( Rules::OPTION );
store_check( isset( $stored[ $cod['id'] ] ) && 'show' === $stored[ $cod['id'] ]['action'], 'La regla queda en la opción del sitio.' );
$updated = Rules::update( $cod['id'], array( 'name' => 'Contra entrega en Monterrey' ) );
store_check( 'Contra entrega en Monterrey' === $updated['name'] && array( 'cod' ) === $updated['items'] && 1 === count( $updated['conditions'] ) && 2 === Rules::version(), 'update combina: cambia el nombre y conserva lo demás.' );
$invalid = Rules::update( $cod['id'], array( 'conditions' => array( array( 'type' => 'cart_total', 'op' => 'in', 'value' => 1 ) ) ) );
store_check( is_wp_error( $invalid ) && 'Contra entrega en Monterrey' === Rules::all()[ $cod['id'] ]['name'] && 2 === Rules::version(), 'Un update inválido no guarda nada.' );

// 2. Simulación sin guardar (dry_run).
$version = Rules::version(); $before = get_option( Rules::OPTION );
$dry = Rules::create( array( 'target' => 'payment', 'items' => array( 'bacs' ) ), true );
store_check( is_array( $dry ) && $before === get_option( Rules::OPTION ) && $version === Rules::version(), 'create con dry_run valida y no guarda.' );
$dry = Rules::delete( $cod['id'], true );
store_check( is_array( $dry ) && $dry['deleted'] > 0 && empty( Rules::all()[ $cod['id'] ]['deleted'] ), 'delete con dry_run no manda nada a la papelera.' );

// 3. Simular una compra (con las formas de pago y envíos dados).
$spei = Rules::create( array( 'target' => 'payment', 'action' => 'show', 'items' => array( 'spei' ), 'conditions' => array( array( 'type' => 'cart_total', 'op' => 'gte', 'value' => 5000 ) ) ) );
$sim = Api::simulate( array( 'total' => 1200, 'postcode' => '01000', 'gateways' => 'bacs,cod,spei,card', 'rates' => array() ) );
store_check( array( 'bacs', 'card' ) === $sim['payment']['visible'] && isset( $sim['payment']['hidden']['cod'], $sim['payment']['hidden']['spei'] ), 'Simulación: en la CDMX con $1,200 se ocultan contra entrega y SPEI.' );
$sim = Api::simulate( array( 'total' => 8000, 'postcode' => '64000', 'gateways' => 'bacs,cod,spei,card' ) );
store_check( array( 'bacs', 'cod', 'spei', 'card' ) === $sim['payment']['visible'], 'Simulación: en Monterrey con $8,000 se ve todo.' );
$sim = Api::simulate( array( 'total' => 8000, 'postcode' => '64000', 'gateways' => 'bacs,cod,spei,card' ), array( 'target' => 'payment', 'items' => array( 'card' ), 'conditions' => array( array( 'type' => 'cart_total', 'op' => 'gt', 'value' => 7000 ) ) ) );
store_check( ! in_array( 'card', $sim['payment']['visible'], true ) && false === strpos( wp_json_encode( Rules::all() ), 'card' ), 'Simulación con una regla sin guardar: la aplica y no la guarda.' );
$sim = Api::run( 'simulate', array( 'cart' => (object) array( 'total' => 100, 'postcode' => '64000', 'gateways' => array( 'cod' ) ) ) );
store_check( array( 'cod' ) === $sim['payment']['visible'], 'simulate por la API acepta el carrito como objeto.' );

// 4. Papelera, restaurar, deshacer y purga a los 30 días.
$deleted = Rules::delete( $cod['id'] );
store_check( $deleted['deleted'] > 0 && 1 === count( Rules::active() ), 'delete: a la papelera, ya no cuenta.' );
$list = Api::run( 'list', array() );
store_check( 1 === $list['total'] && 2 === Api::run( 'list', array( 'include_trash' => true ) )['total'] && isset( $list['catalog']['gateways']['cod'] ), 'list sin papelera por defecto, con catálogo de formas de pago.' );
$restored = Rules::restore( $cod['id'] );
store_check( 0 === $restored['deleted'] && 2 === count( Rules::active() ), 'restore la regresa.' );
$changes = Rules::changes();
store_check( 'restore' === $changes[0]['action'] && 'delete' === $changes[1]['action'], 'El registro de cambios guarda cada paso, del más nuevo al más viejo.' );
$undo = Rules::undo( $changes[ count( $changes ) - 2 ]['id'] ); // el update del nombre
store_check( is_array( $undo ) && 'Contra entrega local' === Rules::all()[ $cod['id'] ]['name'], 'undo de un update regresa la versión anterior.' );
store_check( is_wp_error( Rules::undo( $changes[ count( $changes ) - 2 ]['id'] ) ), 'Un cambio no se deshace dos veces.' );
store_check( 'undo' === Rules::changes()[0]['action'], 'El propio deshacer queda en el registro.' );
$undo_create = Rules::undo( Rules::changes()[ count( Rules::changes() ) - 1 ]['id'] ); // el create de contra entrega
store_check( is_array( $undo_create ) && Rules::all()[ $cod['id'] ]['deleted'] > 0 && 1 === count( Rules::active() ), 'undo de un create manda la regla a la papelera (no la borra).' );
$spei_change = null; foreach ( Rules::changes() as $change ) if ( 'create' === $change['action'] && $change['rule'] === $spei['id'] ) $spei_change = $change['id'];
Rules::update( $spei['id'], array( 'name' => 'SPEI editado después' ) );
$late = Rules::undo( $spei_change );
store_check( is_wp_error( $late ) && 'digitalisimo_store_rule_changed' === $late->get_error_code() && 'SPEI editado después' === Rules::all()[ $spei['id'] ]['name'], 'Deshacer no pisa una edición posterior.' );
$sourced = Rules::create( array( 'target' => 'payment', 'items' => array( 'bacs' ), 'source' => 'csp:pay:0' ) );
store_check( '' === $sourced['source'], 'Una regla creada a mano no puede hacerse pasar por importada.' );
Rules::delete( $sourced['id'] );
$old = Rules::create( array( 'target' => 'payment', 'items' => array( 'bacs' ) ) );
Rules::delete( $old['id'] );
$opt = get_option( Rules::OPTION ); $opt[ $old['id'] ]['deleted'] = time() - 31 * DAY_IN_SECONDS; update_option( Rules::OPTION, $opt ); Rules::reset();
store_check( ! isset( Rules::all()[ $old['id'] ] ) && isset( get_option( Rules::OPTION )[ $old['id'] ] ), 'A los 30 días la regla de la papelera ya no cuenta; en la tienda no se escribe nada.' );

// 5. Ganchos de la tienda con el WooCommerce simulado.
$cod = Rules::create( array( 'target' => 'payment', 'action' => 'show', 'items' => array( 'cod' ), 'conditions' => array( array( 'type' => 'postcode', 'op' => 'in', 'value' => '64000-64999' ) ) ) );
$wc->customer->billing = array( 'country' => 'MX', 'state' => 'CMX', 'postcode' => '06600' );
$wc->cart->total = 1500.0; $wc->cart->tax = 206.9;
$wc->cart->items = array( array( 'product_id' => 5, 'data' => new Store_Test_Product( 5, array( 10 ) ) ) );
$list = Runtime::gateways( $wc->gateways->list );
store_check( array( 'bacs', 'card' ) === array_keys( $list ), 'Pago (CDMX, $1,500): sólo transferencia y tarjeta.' );
$wc->customer->billing['postcode'] = '64010';
store_check( array( 'bacs', 'cod', 'card' ) === array_keys( Runtime::gateways( $wc->gateways->list ) ), 'Pago (Monterrey, $1,500): contra entrega visible; SPEI no.' );
// (La regla vencida de antes ya salió de la opción con el primer guardado: cualquier escritura la deja fuera.)
store_check( ! isset( get_option( Rules::OPTION )[ $old['id'] ] ), 'Una regla vencida de la papelera sale de la opción con el siguiente guardado.' );
$old = Rules::create( array( 'target' => 'payment', 'items' => array( 'bacs' ) ) ); Rules::delete( $old['id'] );
$opt = get_option( Rules::OPTION ); $opt[ $old['id'] ]['deleted'] = time() - 31 * DAY_IN_SECONDS; update_option( Rules::OPTION, $opt ); Rules::reset();
$GLOBALS['wp']['admin'] = true;
store_check( 4 === count( Runtime::gateways( $wc->gateways->list ) ), 'En el escritorio (ajustes de pagos) no se oculta nada.' );
Rules::reset(); Rules::all();
store_check( ! isset( get_option( Rules::OPTION )[ $old['id'] ] ), 'En el escritorio, la regla vencida de la papelera se borra de verdad.' );
$GLOBALS['wp']['ajax'] = true;
store_check( 3 === count( Runtime::gateways( $wc->gateways->list ) ), 'En AJAX del pago clásico sí se filtra.' );
$GLOBALS['wp']['admin'] = false; $GLOBALS['wp']['ajax'] = false;

$ship = Rules::create( array( 'target' => 'shipping', 'items' => array( 'flat_rate' ), 'conditions' => array( array( 'type' => 'state', 'op' => 'not-in', 'value' => 'MX:NL' ) ) ) );
$rate = function ( $id ) { return new class( $id ) { private $id; public function __construct( $id ) { $this->id = $id; } public function get_id() { return $this->id; } }; };
$rates = array( 'flat_rate:3' => $rate( 'flat_rate:3' ), 'local_pickup:4' => $rate( 'local_pickup:4' ) );
$kept = Runtime::rates( $rates, array( 'destination' => array( 'country' => 'MX', 'state' => 'JAL', 'postcode' => '44100' ) ) );
store_check( array( 'local_pickup:4' ) === array_keys( $kept ), 'Envío a Jalisco: tarifa fija oculta.' );
$kept = Runtime::rates( $rates, array( 'destination' => array( 'country' => 'MX', 'state' => 'NL', 'postcode' => '64000' ) ) );
store_check( 2 === count( $kept ), 'Envío a Nuevo León: las dos tarifas.' );
// Mientras WooCommerce cotiza el envío, el total del carrito todavía vale 0: la regla de envío mira los productos.
$wc->cart->total = 0.0; $wc->cart->tax = 0.0; $wc->cart->contents_total = 1034.48; $wc->cart->contents_tax = 165.52;
$free = Rules::create( array( 'target' => 'shipping', 'action' => 'show', 'items' => array( 'free_shipping' ), 'conditions' => array( array( 'type' => 'cart_total', 'op' => 'gte', 'value' => 999 ) ) ) );
$kept = Runtime::rates( array( 'free_shipping:1' => $rate( 'free_shipping:1' ) ), array( 'destination' => array( 'country' => 'MX', 'state' => 'NL', 'postcode' => '64000' ) ) );
store_check( isset( $kept['free_shipping:1'] ), 'Envío gratis desde $999: con $1,200 en productos se ve, aunque el total aún sea 0.' );
$wc->cart->contents_total = 431.03; $wc->cart->contents_tax = 68.97;
$kept = Runtime::rates( array( 'free_shipping:1' => $rate( 'free_shipping:1' ) ), array( 'destination' => array( 'country' => 'MX', 'state' => 'NL', 'postcode' => '64000' ) ) );
store_check( ! isset( $kept['free_shipping:1'] ), 'Con $500 en productos, el envío gratis no se ve.' );
Rules::delete( $free['id'] );
$wc->cart->total = 1500.0; $wc->cart->tax = 206.9;
$skx = Rules::create( array( 'target' => 'shipping', 'items' => array( 'skydropx:5' ), 'conditions' => array( array( 'type' => 'state', 'op' => 'in', 'value' => 'MX:NL' ) ) ) );
$kept = Runtime::rates( array( 'skydropx:5_fedex_express' => $rate( 'skydropx:5_fedex_express' ), 'local_pickup:4' => $rate( 'local_pickup:4' ) ), array( 'destination' => array( 'country' => 'MX', 'state' => 'NL', 'postcode' => '64000' ) ) );
store_check( array( 'local_pickup:4' ) === array_keys( $kept ), 'Una regla sobre la instancia skydropx:5 oculta sus tarifas con sufijo.' );
Rules::delete( $skx['id'] );

$stamp = Runtime::packages( array( array( 'contents' => array() ) ) )[0]['digitalisimo_store_rules'];
$wc->session->set( 'chosen_payment_method', 'cod' );
$stamp_cod = Runtime::packages( array( array( 'contents' => array() ) ) )[0]['digitalisimo_store_rules'];
Rules::update( $ship['id'], array( 'name' => 'otra' ) );
$stamp_new = Runtime::packages( array( array( 'contents' => array() ) ) )[0]['digitalisimo_store_rules'];
store_check( $stamp !== $stamp_cod && $stamp_cod !== $stamp_new && 32 === strlen( $stamp ), 'La huella del paquete cambia con la forma de pago y con cada guardado (WooCommerce recalcula las tarifas).' );
$wc->customer->billing['postcode'] = '64020';
store_check( $stamp_new !== Runtime::packages( array( array( 'contents' => array() ) ) )[0]['digitalisimo_store_rules'], 'La huella cambia con la dirección de facturación (que las reglas de envío pueden mirar).' );
$wc->customer->billing['postcode'] = '64010';
$wc->session->set( 'chosen_payment_method', '' );

$block = Rules::create( array( 'target' => 'destination', 'conditions' => array( array( 'type' => 'postcode', 'op' => 'in', 'value' => '22*' ) ), 'message' => 'No enviamos a Tijuana.' ) );
$errors = new WP_Error();
Runtime::classic_validation( array( 'billing_country' => 'MX', 'billing_postcode' => '22010', 'payment_method' => 'bacs' ), $errors );
store_check( array( 'No enviamos a Tijuana.' ) === $errors->get_error_messages(), 'Pago clásico: el CP enviado en el formulario (22010) bloquea con el mensaje.' );
$errors = new WP_Error();
Runtime::classic_validation( array( 'billing_country' => 'MX', 'billing_postcode' => '22010', 'ship_to_different_address' => 1, 'shipping_country' => 'MX', 'shipping_postcode' => '64000' ), $errors );
store_check( ! $errors->has_errors(), 'Pago clásico: con dirección de envío distinta (64000) no se bloquea.' );
$wc->customer->billing['postcode'] = '22500';
$errors = new WP_Error();
Runtime::store_api_errors( $errors, null );
store_check( 'digitalisimo_store_destination' === $errors->get_error_code(), 'Pago de bloques: error del carrito de la Store API con el destino bloqueado.' );
$wc->cart->shipping = false;
$errors = new WP_Error();
Runtime::store_api_errors( $errors, null );
Runtime::classic_validation( array( 'billing_country' => 'MX', 'billing_postcode' => '22010' ), $errors );
store_check( ! $errors->has_errors(), 'Un pedido sin envío (productos digitales) no se bloquea por el destino.' );
$wc->cart->shipping = true;
$wc->customer->billing['postcode'] = '64010';

// 6. Depurador: sólo con el ajuste y sólo para quien administra la tienda.
store_check( array( 'rules_debug' => null ) === Runtime::store_api_payload(), 'Sin depurador, la Store API no dice nada.' );
Rules::save_settings( array( 'debug' => true ) );
Runtime::gateways( $wc->gateways->list );
$payload = Runtime::store_api_payload();
store_check( is_array( $payload['rules_debug'] ) && ! empty( $payload['rules_debug']['payment'] ) && false === strpos( wp_json_encode( $payload ), '64010' ), 'Con depurador, quien administra ve qué reglas aplicaron (sin datos del cliente).' );
$GLOBALS['wp']['caps'] = array();
store_check( array( 'rules_debug' => null ) === Runtime::store_api_payload(), 'Un cliente no ve el depurador.' );
$GLOBALS['wp']['caps'] = array( 'manage_woocommerce', 'activate_plugins', 'manage_options' );

// 7. Importación desde el plugin de pagos y envíos condicionales: sus datos, intactos; repetir no duplica.
$csp = array(
	'payment_gateways'   => array(
		array( 'index' => 0, 'enabled' => 'yes', 'gateways' => array( 'cod' ), 'conditions' => array( array( 'condition_id' => 'zip_code', 'modifier' => 'not-in', 'value' => array( '64000...64999' ) ) ) ),
		array( 'index' => 1, 'gateways' => array( 'spei' ), 'conditions' => array( array( 'condition_id' => 'cart_total', 'modifier' => 'max', 'value' => '5000' ), array( 'condition_id' => 'coupon_code_used', 'modifier' => 'used', 'value' => array( 'X' ) ) ) ),
	),
	'shipping_methods'   => array( array( 'enabled' => 'no', 'methods' => array( 'flat_rate:3' ), 'conditions' => array( array( 'condition_id' => 'billing_country', 'modifier' => 'in', 'value' => array( 'MX' ), 'states' => array( 'MX' => array( 'NL' ) ) ) ) ) ),
	'shipping_countries' => array( array( 'countries' => array( 'US', 'MX' ), 'states' => array( 'MX' => array( 'BC' ) ), 'message' => 'No enviamos a {excluded_destination}.' ) ),
	'otra_cosa'          => array( array( 'x' => 1 ) ),
);
update_option( 'wccsp_restrictions_global_settings', $csp );
$GLOBALS['wp']['posts_meta'][ 42 ] = array( '_wccsp_restrictions' => array( array( 'restriction_id' => 'payment_gateways', 'gateways' => array( 'card' ) ) ) );
$before = count( Rules::all() );
$dry = Csp_Import::run( true );
store_check( 5 === $dry['created'] && $before === count( Rules::all() ), 'Importación simulada: cinco reglas, nada guardado.' );
$run = Csp_Import::run();
$imported = array_values( array_filter( Rules::all(), function ( $rule ) { return 0 === strpos( $rule['source'], 'csp:' ); } ) );
store_check( 5 === $run['created'] && 5 === count( $imported ) && 0 === $run['skipped'], 'Importación: cinco reglas nuevas.' );
store_check( $csp === get_option( 'wccsp_restrictions_global_settings' ), 'Los datos del original quedan intactos.' );
$by = array(); foreach ( $imported as $rule ) $by[ $rule['source'] ] = $rule;
store_check( $by['csp:pay:0']['enabled'] && 'hide' === $by['csp:pay:0']['action'] && 'not-in' === $by['csp:pay:0']['conditions'][0]['op'] && array( '64000-64999' ) === $by['csp:pay:0']['conditions'][0]['value'], 'Ocultar contra entrega fuera de 64000…64999: importada tal cual y encendida.' );
store_check( ! $by['csp:pay:1']['enabled'] && 1 === count( $by['csp:pay:1']['conditions'] ) && 'lt' === $by['csp:pay:1']['conditions'][0]['op'], 'La regla con una condición sin equivalente (cupón) entra apagada, con lo que sí se pudo traer.' );
store_check( 1 === count( $run['review'] ) && 'csp:pay:1' === $run['review'][0]['source'], 'La respuesta lista lo que hay que revisar.' );
store_check( 1 === count( $run['lost'] ) && 'csp:x:0' === $run['lost'][0]['source'] && false !== strpos( $run['lost'][0]['reason'], 'otra_cosa' ) && 0 === $run['not_created'] && false === $run['truncated'], 'Lo que no se puede traer en absoluto sale en «lost» con su motivo (nada se pierde en silencio).' );
store_check( ! $by['csp:ship:0']['enabled'] && array( 'MX:NL' ) === $by['csp:ship:0']['conditions'][0]['value'], 'Una regla apagada en el original llega apagada; país y estado como MX:NL.' );
store_check( 'destination' === $by['csp:dest:0']['target'] && array( 'US:*', 'MX:BC' ) === $by['csp:dest:0']['conditions'][0]['value'] && 'No enviamos a .' === $by['csp:dest:0']['message'], 'Destinos: todo EE. UU. y Baja California, sin las etiquetas del original en el mensaje.' );
store_check( isset( $by['csp:p42:pay:0'] ) && 'product' === $by['csp:p42:pay:0']['conditions'][0]['type'] && array( 42 ) === $by['csp:p42:pay:0']['conditions'][0]['value'], 'La regla de un producto lleva la condición «producto en el carrito».' );
$again = Csp_Import::run();
store_check( 0 === $again['created'] && 5 === $again['skipped'] && 5 === count( array_filter( Rules::all(), function ( $rule ) { return 0 === strpos( $rule['source'], 'csp:' ); } ) ), 'Repetir la importación no duplica nada.' );
// Cortada a la mitad: si la escritura no llega, no queda nada a medias y la siguiente corrida completa todo.
foreach ( $imported as $rule ) { $opt = get_option( Rules::OPTION ); unset( $opt[ $rule['id'] ] ); update_option( Rules::OPTION, $opt ); }
Rules::reset();
$opt = get_option( Rules::OPTION ); $keep = $by['csp:pay:0']; $opt[ $keep['id'] ] = $keep; update_option( Rules::OPTION, $opt ); Rules::reset();
$resume = Csp_Import::run();
store_check( 4 === $resume['created'] && 1 === $resume['skipped'] && 5 === count( array_filter( Rules::all(), function ( $rule ) { return 0 === strpos( $rule['source'], 'csp:' ); } ) ), 'Tras una corrida a medias, la siguiente trae sólo lo que faltaba.' );
// «Pagar pedido»: las reglas miran el pedido sólo si la petición es de verdad el pago de ESE pedido (su clave, o su dueño).
if ( ! function_exists( 'wc_get_order' ) ) {
	function wc_get_order( $id ) { return in_array( (int) $id, array( 55, 321 ), true ) ? new class( (int) $id ) { private $id; public function __construct( $id ) { $this->id = $id; } public function get_order_key() { return 'wc_order_' . $this->id; } public function get_customer_id() { return 55 === $this->id ? 7 : 0; } } : false; }
}
store_check( 321 === Runtime::paying_order_id( '/wc/store/v1/checkout/321', 'wc_order_321' ), 'Store API checkout/{id} con la clave del pedido: las reglas miran ese pedido.' );
store_check( 0 === Runtime::paying_order_id( '/wc/store/v1/checkout/321', 'otra' ) && 0 === Runtime::paying_order_id( '/wc/store/v1/checkout/321', '' ), 'Con otra clave o sin clave (y sin ser su dueño), no: un ID en la URL no cambia las reglas del carrito.' );
store_check( 0 === Runtime::paying_order_id( '/wc/store/v1/checkout', 'wc_order_321' ) && 0 === Runtime::paying_order_id( '/x/wc/store/v1/checkout/321', 'wc_order_321' ), 'La ruta debe ser exactamente la de pagar un pedido.' );
$user_before = $GLOBALS['wp']['user'];
$GLOBALS['wp']['user'] = 7;
store_check( 55 === Runtime::paying_order_id( '/wc/store/v1/checkout/55', '' ), 'Sin clave, sólo su dueño con la sesión iniciada.' );
$GLOBALS['wp']['user'] = $user_before;
$_SERVER['REQUEST_URI'] = '/?x=/wc/store/v1/checkout/321';
store_check( 0 === Runtime::paying_order_id( null, 'wc_order_321' ), 'La URL de la petición no cuenta (sólo la ruta REST que resolvió WordPress).' );
unset( $_SERVER['REQUEST_URI'] );
store_done( 'Reglas de pago y envío (guardado, ganchos de la tienda e importación)' );
