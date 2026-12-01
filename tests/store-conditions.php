<?php
/**
 * Motor de condiciones y cálculo de las reglas de pago y envío de DIGITALÍSIMO Tienda (docs/TIENDA.md, fase 1), sin
 * WordPress: los casos del diseño (contra entrega oculto fuera del CP 64000–64999 y visible dentro; SPEI sólo desde
 * $5,000), códigos postales por rangos, prefijos y listas pegadas, estado o país, montos con o sin IVA, categorías,
 * tipo de cliente, «sólo hay de», métodos por familia («flat_rate» abarca «flat_rate:3»), reglas apagadas o en la
 * papelera, destinos bloqueados y la limpieza de entradas malas. Falla sin el código: los archivos no existen.
 */
require __DIR__ . '/fixtures/store-wp.php';
require __DIR__ . '/../digitalisimo-store/includes/class-conditions.php';
require __DIR__ . '/../digitalisimo-store/modules/rules/class-engine.php';
require __DIR__ . '/../digitalisimo-store/modules/rules/class-rules.php';

use Digitalisimo\Store\Conditions as C;
use Digitalisimo\Store\Rules\Engine;
use Digitalisimo\Store\Rules\Rules;

function rule( array $data ) {
	list( $rule, $error ) = Rules::normalize( $data + array( 'id' => 'r' . substr( md5( json_encode( $data ) ), 0, 8 ) ) );
	store_check( null !== $rule, 'La regla de prueba debe ser válida: ' . $error );
	return $rule;
}
function ctx( array $extra = array() ) {
	return array_replace_recursive( array( 'total' => 1000.0, 'total_excl' => 862.07, 'subtotal' => 1000.0, 'subtotal_excl' => 862.07, 'shipping' => array( 'country' => 'MX', 'state' => 'NL', 'postcode' => '64000' ), 'billing' => array( 'country' => 'MX', 'state' => 'NL', 'postcode' => '64000' ), 'categories' => array( 10 ), 'products' => array( 5 ), 'customer' => array( 'guest' ), 'payment' => '', 'shipping_methods' => array() ), $extra );
}
$gateways = array( 'bacs', 'cod', 'spei', 'card' );

// 1. Contra entrega sólo dentro del CP 64000–64999.
$cod = rule( array( 'name' => 'Contra entrega sólo en Monterrey', 'target' => 'payment', 'action' => 'show', 'items' => array( 'cod' ), 'conditions' => array( array( 'type' => 'postcode', 'op' => 'in', 'value' => '64000 - 64999' ) ) ) );
$r = Engine::filter( 'payment', $gateways, array( $cod ), ctx() );
store_check( in_array( 'cod', $r['visible'], true ) && 4 === count( $r['visible'] ), 'CP 64000: contra entrega visible.' );
$r = Engine::filter( 'payment', $gateways, array( $cod ), ctx( array( 'shipping' => array( 'postcode' => '64999' ) ) ) );
store_check( in_array( 'cod', $r['visible'], true ), 'CP 64999 (borde): contra entrega visible.' );
foreach ( array( '63999', '65000', '01000', '' ) as $cp ) {
	$r = Engine::filter( 'payment', $gateways, array( $cod ), ctx( array( 'shipping' => array( 'postcode' => $cp ), 'billing' => array( 'postcode' => $cp ) ) ) );
	store_check( ! in_array( 'cod', $r['visible'], true ) && array( $cod['id'] ) === $r['hidden']['cod'] && 3 === count( $r['visible'] ), "CP «{$cp}»: contra entrega oculto y nada más." );
}
// Sin dirección de envío distinta, cuenta la de facturación.
$r = Engine::filter( 'payment', $gateways, array( $cod ), ctx( array( 'shipping' => array( 'postcode' => '' ), 'billing' => array( 'postcode' => '64100' ) ) ) );
store_check( in_array( 'cod', $r['visible'], true ), 'Sin CP de envío, se usa el de facturación (64100: visible).' );
// El rastro explica por qué.
$r = Engine::filter( 'payment', $gateways, array( $cod ), ctx( array( 'shipping' => array( 'postcode' => '01000' ) ) ) );
store_check( $r['trace'][0]['applies'] && array( 'cod' ) === $r['trace'][0]['hides'] && false !== strpos( $r['trace'][0]['details'][0]['why'], '01000' ), 'El rastro dice qué regla ocultó qué y por qué.' );

// 2. SPEI sólo desde $5,000 (con IVA por defecto; sin IVA si se pide).
$spei = rule( array( 'target' => 'payment', 'action' => 'show', 'items' => array( 'spei' ), 'conditions' => array( array( 'type' => 'cart_total', 'op' => 'gte', 'value' => '$5,000' ) ) ) );
foreach ( array( array( 4999.99, false ), array( 5000.0, true ), array( 12000.0, true ), array( 0.0, false ) ) as $case ) {
	$r = Engine::filter( 'payment', $gateways, array( $spei ), ctx( array( 'total' => $case[0] ) ) );
	store_check( $case[1] === in_array( 'spei', $r['visible'], true ), sprintf( 'Total %.2f: SPEI %s.', $case[0], $case[1] ? 'visible' : 'oculto' ) );
}
$spei_excl = rule( array( 'target' => 'payment', 'action' => 'show', 'items' => array( 'spei' ), 'conditions' => array( array( 'type' => 'cart_total', 'op' => 'gte', 'value' => 5000, 'tax' => 'excl' ) ) ) );
$r = Engine::filter( 'payment', $gateways, array( $spei_excl ), ctx( array( 'total' => 5500.0, 'total_excl' => 4741.38 ) ) );
store_check( ! in_array( 'spei', $r['visible'], true ), 'Con «sin IVA», $5,500 con IVA ($4,741.38 sin IVA) no alcanza.' );

// 3. Las dos reglas juntas: cada una oculta lo suyo.
$r = Engine::filter( 'payment', $gateways, array( $cod, $spei ), ctx( array( 'total' => 100.0, 'shipping' => array( 'postcode' => '06600' ) ) ) );
store_check( array( 'bacs', 'card' ) === $r['visible'], 'Fuera de Monterrey y con $100: sólo transferencia y tarjeta.' );

// 4. Apagada o en la papelera no cuenta.
$off = $cod; $off['enabled'] = false;
$trash = $cod; $trash['deleted'] = time();
foreach ( array( 'apagada' => $off, 'en la papelera' => $trash ) as $label => $rule ) {
	$r = Engine::filter( 'payment', $gateways, array( $rule ), ctx( array( 'shipping' => array( 'postcode' => '01000' ) ) ) );
	store_check( 4 === count( $r['visible'] ) && ! $r['trace'], "Una regla {$label} no oculta nada." );
}

// 5. Envíos: «flat_rate» abarca sus tarifas; «local_pickup:4» sólo ésa; estado y país.
$ship = rule( array( 'target' => 'shipping', 'action' => 'hide', 'items' => array( 'flat_rate', 'local_pickup:4' ), 'conditions' => array( array( 'type' => 'state', 'op' => 'not-in', 'value' => 'MX:NL, MX:COA' ) ) ) );
$rates = array( 'flat_rate:3', 'flat_rate:9', 'local_pickup:4', 'local_pickup:5', 'free_shipping:1' );
$r = Engine::filter( 'shipping', $rates, array( $ship ), ctx( array( 'shipping' => array( 'state' => 'JAL' ) ) ) );
store_check( array( 'local_pickup:5', 'free_shipping:1' ) === $r['visible'], 'Jalisco: se ocultan flat_rate:3, flat_rate:9 y local_pickup:4.' );
$r = Engine::filter( 'shipping', $rates, array( $ship ), ctx( array( 'shipping' => array( 'state' => 'COA' ) ) ) );
store_check( $rates === $r['visible'], 'Coahuila (en la lista): no se oculta nada.' );
$country = rule( array( 'target' => 'shipping', 'action' => 'hide', 'items' => array( 'free_shipping' ), 'conditions' => array( array( 'type' => 'state', 'op' => 'not-in', 'value' => 'MX' ) ) ) );
$r = Engine::filter( 'shipping', $rates, array( $country ), ctx( array( 'shipping' => array( 'country' => 'US', 'state' => 'TX' ) ) ) );
store_check( ! in_array( 'free_shipping:1', $r['visible'], true ), '«MX» abarca todo el país: a Texas no hay envío gratis.' );

// 6. «Alguna» (any) contra «todas» (all); categorías, producto, «sólo hay de» y tipo de cliente.
$any = rule( array( 'target' => 'payment', 'action' => 'hide', 'items' => array( 'card' ), 'match' => 'any', 'conditions' => array( array( 'type' => 'category', 'op' => 'in', 'value' => array( 99 ) ), array( 'type' => 'customer', 'op' => 'in', 'value' => 'role:wholesale' ) ) ) );
$r = Engine::filter( 'payment', $gateways, array( $any ), ctx( array( 'customer' => array( 'registered', 'role:wholesale' ) ) ) );
store_check( ! in_array( 'card', $r['visible'], true ), 'any: basta el rol de mayorista para ocultar tarjeta.' );
$all = $any; $all['match'] = 'all';
$r = Engine::filter( 'payment', $gateways, array( $all ), ctx( array( 'customer' => array( 'registered', 'role:wholesale' ) ) ) );
store_check( in_array( 'card', $r['visible'], true ), 'all: el rol solo no basta (falta la categoría 99).' );
$only = rule( array( 'target' => 'shipping', 'action' => 'show', 'items' => array( 'local_pickup' ), 'conditions' => array( array( 'type' => 'product', 'op' => 'only', 'value' => '5, 6' ) ) ) );
$r = Engine::filter( 'shipping', $rates, array( $only ), ctx( array( 'products' => array( 5, 6 ) ) ) );
store_check( in_array( 'local_pickup:5', $r['visible'], true ), '«sólo hay de» 5 y 6 con 5 y 6: recoger en tienda visible.' );
$r = Engine::filter( 'shipping', $rates, array( $only ), ctx( array( 'products' => array( 5, 8 ) ) ) );
store_check( ! in_array( 'local_pickup:5', $r['visible'], true ), '«sólo hay de» 5 y 6 con el 8 en el carrito: recoger en tienda oculto.' );
$guest = rule( array( 'target' => 'payment', 'action' => 'hide', 'items' => array( 'bacs' ), 'conditions' => array( array( 'type' => 'customer', 'op' => 'in', 'value' => 'guest' ) ) ) );
$r = Engine::filter( 'payment', $gateways, array( $guest ), ctx() );
store_check( ! in_array( 'bacs', $r['visible'], true ), 'Sin cuenta: transferencia oculta.' );
$r = Engine::filter( 'payment', $gateways, array( $guest ), ctx( array( 'customer' => array( 'registered', 'role:customer' ) ) ) );
store_check( in_array( 'bacs', $r['visible'], true ), 'Con cuenta: transferencia visible.' );

// 7. Forma de pago y envío elegidos (en reglas de envío y de pago).
$by_payment = rule( array( 'target' => 'shipping', 'action' => 'hide', 'items' => array( 'free_shipping' ), 'conditions' => array( array( 'type' => 'payment', 'op' => 'in', 'value' => 'cod' ) ) ) );
$r = Engine::filter( 'shipping', $rates, array( $by_payment ), ctx( array( 'payment' => 'cod' ) ) );
store_check( ! in_array( 'free_shipping:1', $r['visible'], true ), 'Pagando contra entrega no hay envío gratis.' );
$by_shipping = rule( array( 'target' => 'payment', 'action' => 'hide', 'items' => array( 'cod' ), 'conditions' => array( array( 'type' => 'shipping', 'op' => 'in', 'value' => 'local_pickup' ) ) ) );
$r = Engine::filter( 'payment', $gateways, array( $by_shipping ), ctx( array( 'shipping_methods' => array( 'local_pickup:5' ) ) ) );
store_check( ! in_array( 'cod', $r['visible'], true ), 'Recogiendo en tienda (cualquier instancia) se oculta contra entrega.' );

// 8. Destinos bloqueados, con su mensaje.
$block = rule( array( 'target' => 'destination', 'conditions' => array( array( 'type' => 'postcode', 'op' => 'in', 'value' => "22000-22999\n23*" ) ), 'message' => 'No enviamos a Baja California.' ) );
store_check( 'block' === $block['action'] && array() === $block['items'], 'Un destino bloqueado no lleva items y su acción es block.' );
$b = Engine::blocked( array( $block ), ctx( array( 'shipping' => array( 'postcode' => '23400' ) ) ) );
store_check( 1 === count( $b ) && 'No enviamos a Baja California.' === $b[0]['message'], 'CP 23400 (prefijo 23*): bloqueado con el mensaje.' );
store_check( array() === Engine::blocked( array( $block ), ctx() ), 'CP 64000: no se bloquea.' );

// 8b. Tarifas con sufijo (Skydropx, tablas de tarifas) y comodines, como las admitía el original.
store_check( C::item_matches( 'skydropx:5_fedex_express', array( 'skydropx:5' ) ) && C::item_matches( 'table_rate:3:1', array( 'table_rate:3' ) ) && C::item_matches( 'legacy_flat_rate:express', array( 'legacy_flat_rate' ) ), 'Una instancia abarca las tarifas que genera (skydropx:5 → skydropx:5_fedex_express; table_rate:3 → table_rate:3:1).' );
store_check( C::item_matches( 'skydropx:5_fedex_express', array( '*fedex*' ) ) && ! C::item_matches( 'skydropx:5_dhl', array( '*fedex*' ) ), 'Comodín «*fedex*».' );
store_check( ! C::item_matches( 'flat_rate_custom:1', array( 'flat_rate' ) ) && ! C::item_matches( 'skydropx:50_x', array( 'skydropx:5' ) ) && ! C::item_matches( 'cod', array( 'co' ) ), 'Sin falsos parecidos (flat_rate no abarca flat_rate_custom; skydropx:5 no abarca skydropx:50).' );
$wild = rule( array( 'target' => 'shipping', 'items' => array( '*fedex*', 'table_rate:3:1' ), 'conditions' => array( array( 'type' => 'state', 'op' => 'in', 'value' => 'MX:BC' ) ) ) );
store_check( array( '*fedex*', 'table_rate:3:1' ) === $wild['items'], 'Una regla acepta comodines e IDs de tres partes.' );
list( $star ) = Rules::normalize( array( 'target' => 'payment', 'items' => array( '*' ) ) );
store_check( null === $star, 'Un «*» solo (todas las formas de pago) no se acepta.' );

// 9. Entradas malas: errores claros y nada a medias.
$bad = array(
	'tipo desconocido'       => array( 'target' => 'payment', 'items' => array( 'cod' ), 'conditions' => array( array( 'type' => 'luna', 'op' => 'in', 'value' => 'x' ) ) ),
	'operador malo'          => array( 'target' => 'payment', 'items' => array( 'cod' ), 'conditions' => array( array( 'type' => 'cart_total', 'op' => 'in', 'value' => 5 ) ) ),
	'monto negativo'         => array( 'target' => 'payment', 'items' => array( 'cod' ), 'conditions' => array( array( 'type' => 'cart_total', 'op' => 'gte', 'value' => -1 ) ) ),
	'rango al revés'         => array( 'target' => 'payment', 'items' => array( 'cod' ), 'conditions' => array( array( 'type' => 'postcode', 'op' => 'in', 'value' => '64999-64000' ) ) ),
	'CP basura'              => array( 'target' => 'payment', 'items' => array( 'cod' ), 'conditions' => array( array( 'type' => 'postcode', 'op' => 'in', 'value' => '<script>' ) ) ),
	'estado sin país'        => array( 'target' => 'payment', 'items' => array( 'cod' ), 'conditions' => array( array( 'type' => 'state', 'op' => 'in', 'value' => 'Nuevo León' ) ) ),
	'sin items'              => array( 'target' => 'payment', 'items' => array() ),
	'show sin condiciones'   => array( 'target' => 'payment', 'action' => 'show', 'items' => array( 'cod' ) ),
	'destino sin condiciones' => array( 'target' => 'destination' ),
	'target desconocido'     => array( 'target' => 'todo', 'items' => array( 'cod' ) ),
	'acción ajena'           => array( 'target' => 'destination', 'action' => 'hide', 'conditions' => array( array( 'type' => 'state', 'op' => 'in', 'value' => 'MX:NL' ) ) ),
	'cliente raro'           => array( 'target' => 'payment', 'items' => array( 'cod' ), 'conditions' => array( array( 'type' => 'customer', 'op' => 'in', 'value' => 'vip' ) ) ),
);
foreach ( $bad as $label => $data ) {
	list( $rule, $error ) = Rules::normalize( $data );
	store_check( null === $rule && '' !== $error, "Regla mala ({$label}) rechazada con motivo." );
}
list( $patterns, $wrong ) = C::parse_postcodes( "64000\n64100-64199, 66*;  67000 … 67999" );
store_check( array( '64000', '64100-64199', '66*', '67000-67999' ) === $patterns && array() === $wrong, 'Lista pegada con renglones, comas, punto y coma y «…».' );
store_check( ! C::postcode_matches( '6410', array( '64100-64199' ) ) && C::postcode_matches( ' 64 150 ', array( '64100-64199' ) ), 'Un rango sólo acepta códigos del mismo largo; los espacios se ignoran.' );
store_done( 'Motor de condiciones y reglas de pago y envío' );
