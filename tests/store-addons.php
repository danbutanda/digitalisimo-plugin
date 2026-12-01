<?php
/**
 * Módulo «Complementos de producto» de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.1), con WordPress y WooCommerce simulados
 * (tests/fixtures/store-wp.php y store-db.php):
 * - el formato guardado del original se lee igual (también sus tipos viejos «radiobutton» y «select»);
 * - lo que elige el cliente se valida: obligatorios, opción por número, nombre o clave del original, opciones ocultas,
 *   casillas, texto con límites y «sólo números», cantidad, monto libre sin negativos ni montos absurdos, fecha;
 * - el precio: por pieza, una vez por renglón (repartido entre las piezas) y porcentaje; nunca negativo;
 * - qué ve cada producto: los suyos, los grupos para toda la tienda y por categoría en su orden, los field_name del
 *   original, «no usar los grupos» y las variaciones con los de su producto;
 * - grupos: crear (categorías por nombre), combinar, papelera, restaurar, deshacer, simulación; los del producto, con
 *   deshacer;
 * - carrito: lo obligatorio que falta detiene el agregado; el precio con complementos; al cambiar la cantidad; al cargar la
 *   sesión con el precio de HOY (un precio viejo no llega al pago); datos del renglón; el pedido con `_pao_ids` y
 *   `_pao_total`; «Pedir de nuevo»; la Store API con `addons_configuration`; el botón de la lista lleva a la ficha;
 * - la simulación del MCP y los complementos en uso (apagar pide confirmar).
 * Falla sin el código: los archivos no existen.
 */
require __DIR__ . '/fixtures/store-wp.php';
require __DIR__ . '/fixtures/store-db.php';
define( 'DIGITALISIMO_STORE_DIR', realpath( __DIR__ . '/../digitalisimo-store' ) . '/' );
define( 'DIGITALISIMO_STORE_FILE', WP_PLUGIN_DIR . '/digitalisimo-store/digitalisimo-store.php' );
foreach ( array( 'fields', 'groups', 'uploads', 'cart', 'api' ) as $part ) require DIGITALISIMO_STORE_DIR . 'modules/addons/class-' . $part . '.php';
foreach ( array( 'conditions', 'originals', 'modules' ) as $part ) require DIGITALISIMO_STORE_DIR . 'includes/class-' . $part . '.php';

use Digitalisimo\Store\Addons\Api;
use Digitalisimo\Store\Addons\Cart;
use Digitalisimo\Store\Addons\Fields;
use Digitalisimo\Store\Addons\Groups;

function store_throws( $fn ) { try { $fn(); } catch ( Exception $e ) { return $e->getMessage(); } return ''; }
function is_product() { return false; }

// 1. El formato del original.
$legacy = array( 'name' => 'Color', 'type' => 'radiobutton', 'options' => array( array( 'label' => 'Rojo', 'price' => '10' ), array( 'label' => '', 'price' => '' ) ), 'required' => 1, 'id' => 123 );
list( $addon ) = Fields::normalize( $legacy );
store_check( 'multiple_choice' === $addon['type'] && 'radiobutton' === $addon['display'] && 1 === count( $addon['options'] ) && 10.0 === $addon['options'][0]['price'] && 123 === $addon['id'] && 1 === $addon['required'], 'El tipo viejo «radiobutton» del original se lee como opción única; las opciones sin nombre se descartan.' );
store_check( null === Fields::normalize( array( 'name' => 'X', 'type' => 'script' ) )[0] && null === Fields::normalize( array( 'type' => 'checkbox' ) )[0] && null === Fields::normalize( array( 'name' => 'X', 'type' => 'checkbox', 'options' => array() ) )[0], 'Tipo desconocido, sin nombre o lista sin opciones: no se aceptan.' );
store_check( null === Fields::normalize( array( 'name' => 'X', 'type' => 'custom_text', 'price' => 'mucho' ) )[0] && 1500.5 === Fields::money( '1,500.50' ) && 1500.0 === Fields::money( '1,500' ) && 12.5 === Fields::money( '12,5' ) && null === Fields::money( '-3' ) && -3.0 === Fields::money( '-3', true ) && null === Fields::money( 1e12, true ), 'Montos: con coma de miles o decimal; sin negativos salvo los del dueño; sin montos absurdos.' );

// 2. Lo que elige el cliente.
$wrap = array( 'id' => 1, 'name' => 'Envoltura', 'type' => 'checkbox', 'field_name' => '7-1', 'options' => array( array( 'label' => 'Papel de regalo', 'price' => 50, 'price_type' => 'flat_fee' ), array( 'label' => 'Moño', 'price' => 20 ), array( 'label' => 'Agotado', 'price' => 5, 'visibility' => 0 ) ) );
list( $wrap ) = Fields::normalize( $wrap ); $wrap['field_name'] = '7-1';
$e = Fields::entries( $wrap, array( '0', 'mono' ) );
store_check( 2 === count( $e ) && 'Papel de regalo' === $e[0]['value'] && 'flat_fee' === $e[0]['price_type'] && 'Moño' === $e[1]['value'] && 'quantity_based' === $e[1]['price_type'] && '7-1' === $e[0]['field_name'], 'Casillas por número y por la clave del original.' );
store_check( is_wp_error( Fields::entries( $wrap, array( '2' ) ) ) && is_wp_error( Fields::entries( $wrap, array( '9' ) ) ) && is_wp_error( Fields::entries( $wrap, array( array( 'x' ) ) ) ), 'Una opción oculta, inexistente o con forma rara: error.' );
store_check( array() === Fields::entries( $wrap, '' ), 'Sin elegir nada en lo opcional: nada.' );
list( $size ) = Fields::normalize( array( 'id' => 2, 'name' => 'Tamaño', 'type' => 'multiple_choice', 'required' => true, 'options' => array( array( 'label' => 'Chico', 'price' => 0 ), array( 'label' => 'Grande', 'price' => 10, 'price_type' => 'percentage_based' ) ) ) );
store_check( is_wp_error( Fields::entries( $size, '' ) ) && false !== strpos( Fields::entries( $size, '' )->get_error_message(), 'obligatorio' ), 'Lo obligatorio que falta: error con su nombre.' );
store_check( 'Grande' === Fields::entries( $size, 'grande-2' )[0]['value'] && 'Grande' === Fields::entries( $size, 'Grande' )[0]['value'] && is_wp_error( Fields::entries( $size, array( '0', '1' ) ) ), 'Opción única por la clave con número del original o por su nombre; dos a la vez no.' );
list( $text ) = Fields::normalize( array( 'id' => 3, 'name' => 'Grabado', 'type' => 'custom_text', 'price' => 100, 'max' => 10, 'restrictions_type' => 'only_letters' ) );
store_check( 100.0 === Fields::entries( $text, ' Ana ' )[0]['price'] && 'Ana' === Fields::entries( $text, ' Ana ' )[0]['value'] && is_wp_error( Fields::entries( $text, 'Ana María Pérez' ) ) && is_wp_error( Fields::entries( $text, 'Ana2' ) ), 'Texto: precio, límite de letras y «sólo letras».' );
list( $qty ) = Fields::normalize( array( 'id' => 4, 'name' => 'Velas', 'type' => 'input_multiplier', 'price' => 15, 'max' => 20 ) );
store_check( 45.0 === Fields::entries( $qty, '3' )[0]['price'] && is_wp_error( Fields::entries( $qty, '21' ) ) && is_wp_error( Fields::entries( $qty, '1.5' ) ) && array() === Fields::entries( $qty, '0' ), 'Cantidad: multiplica, respeta el máximo y sólo enteros.' );
list( $tip ) = Fields::normalize( array( 'id' => 5, 'name' => 'Propina', 'type' => 'custom_price', 'max' => 1000 ) );
store_check( 80.0 === Fields::entries( $tip, '80' )[0]['price'] && is_wp_error( Fields::entries( $tip, '-80' ) ) && is_wp_error( Fields::entries( $tip, '5000' ) ) && is_wp_error( Fields::entries( $tip, 'NAN' ) ), 'Monto libre: sin negativos, con máximo y sólo números.' );
list( $date ) = Fields::normalize( array( 'id' => 6, 'name' => 'Fecha de entrega', 'type' => 'datepicker' ) );
store_check( 1 === count( Fields::entries( $date, '2026-12-24' ) ) && is_wp_error( Fields::entries( $date, '2026-02-30' ) ), 'Fecha válida sí; 30 de febrero no.' );

// 3. El precio.
$entries = array( array( 'price' => 50, 'price_type' => 'flat_fee' ), array( 'price' => 100, 'price_type' => 'quantity_based' ), array( 'price' => 10, 'price_type' => 'percentage_based' ) );
store_check( 1225.0 === Fields::unit_price( 1000, $entries, 2 ) && 1250.0 === Fields::unit_price( 1000, $entries, 1 ), 'Precio por pieza: +$25 (los $50 una vez entre 2), +$100 y +10 %.' );
store_check( 0.0 === Fields::unit_price( 100, array( array( 'price' => -500, 'price_type' => 'quantity_based' ) ), 1 ), 'Nunca negativo.' );
store_check( 50.0 === Fields::line_amount( $entries[0], 1000, 2 ) && 200.0 === Fields::line_amount( $entries[1], 1000, 2 ) && 200.0 === Fields::line_amount( $entries[2], 1000, 2 ), 'Lo que suma cada uno al renglón de 2 piezas.' );

// 4. Qué ve cada producto.
$GLOBALS['store_products_only'] = true;
store_test_term( 30, 'Pasteles' ); store_test_term( 31, 'Velas' );
$GLOBALS['store_products'][7] = new Store_Test_Meta_Product( 7, '1000', array( 30 ), array( '_product_addons' => array( array( 'id' => 101, 'name' => 'Grabado', 'type' => 'custom_text', 'price' => 100, 'required' => 1, 'adjust_price' => 1 ), array( 'id' => 102, 'name' => 'Tamaño', 'type' => 'multiple_choice', 'display' => 'select', 'options' => array( array( 'label' => 'Normal', 'price' => 0 ), array( 'label' => 'Doble', 'price' => 10, 'price_type' => 'percentage_based' ) ) ) ) ) );
$GLOBALS['store_products'][8] = new Store_Test_Meta_Product( 8, '200', array( 31 ) );
$variation = new Store_Test_Meta_Product( 9, '1100', array() ); $variation->type = 'variation'; $variation->parent = 7;
$GLOBALS['store_products'][9] = $variation;
$all = Groups::save_group( array( 'name' => 'Para todos', 'all_products' => true, 'addons' => array( array( 'name' => 'Envoltura', 'type' => 'checkbox', 'options' => array( array( 'label' => 'Papel de regalo', 'price' => 50, 'price_type' => 'flat_fee' ) ) ) ) ) );
store_check( is_array( $all ) && $all['id'] > 0 && true === $all['all_products'] && 10 === $all['priority'], 'Grupo para todos los productos creado.' );
$cakes = Groups::save_group( array( 'name' => 'Pasteles', 'categories' => array( 'Pasteles' ), 'priority' => 5, 'addons' => array( array( 'name' => 'Mensaje', 'type' => 'custom_text' ) ) ) );
store_check( is_array( $cakes ) && array( 30 ) === $cakes['categories'], 'Grupo por categoría elegida por su nombre (sin saber el ID).' );
store_check( is_wp_error( Groups::save_group( array( 'name' => 'Nada', 'addons' => array() ) ) ) && is_wp_error( Groups::save_group( array( 'name' => 'X', 'categories' => 'No existe' ) ) ), 'Sin a quién aplica o con una categoría que no existe: no se guarda.' );
$seen = Groups::for_product( 7 );
store_check( array( 'Mensaje', 'Grabado', 'Tamaño', 'Envoltura' ) === array_column( $seen, 'name' ), 'Orden: grupo con prioridad 5, los del producto (10) y el grupo de toda la tienda (10, después).' );
store_check( '7-' . $seen[0]['id'] === $seen[0]['field_name'] && '7-0' === $seen[1]['field_name'] && '7-1' === $seen[2]['field_name'], 'field_name como el original: los del grupo con su ID, los del producto numerados.' );
store_check( array( 'Envoltura' ) === array_column( Groups::for_product( 8 ), 'name' ), 'Otra categoría: sólo el grupo de toda la tienda.' );
store_check( array_column( Groups::for_product( 9 ), 'name' ) === array_column( $seen, 'name' ), 'Una variación usa los de su producto.' );

// 5. Grupos: cambiar, papelera, deshacer, simulación; los del producto.
$version = count( get_option( Groups::CHANGES, array() ) );
$dry = Groups::save_group( array( 'name' => 'Otro' ), $all['id'], true );
store_check( 'Otro' === $dry['name'] && 'Para todos' === Groups::group( $all['id'] )['name'] && $version === count( get_option( Groups::CHANGES, array() ) ), 'update con dry_run no guarda.' );
$up = Groups::save_group( array( 'priority' => 20 ), $all['id'] );
store_check( 20 === $up['priority'] && 'Envoltura' === $up['addons'][0]['name'], 'update combina: cambia el orden y conserva los campos.' );
$del = Groups::delete_group( $cakes['id'] );
Groups::reset();
store_check( 'trash' === $del['status'] && ! in_array( 'Mensaje', array_column( Groups::for_product( 7 ), 'name' ), true ), 'A la papelera: deja de verse.' );
$changes = Groups::changes();
store_check( 'delete' === $changes[0]['action'] && 'update' === $changes[1]['action'], 'Registro de cambios, del más nuevo al más viejo.' );
$undo = Groups::undo( $changes[0]['change_id'] );
Groups::reset();
store_check( is_array( $undo ) && 'publish' === Groups::group( $cakes['id'] )['status'] && 'Mensaje' === Groups::for_product( 7 )[0]['name'], 'Deshacer la papelera lo regresa.' );
store_check( is_wp_error( Groups::undo( $changes[0]['change_id'] ) ), 'Un cambio no se deshace dos veces.' );
$own = Groups::set_product( 8, array( array( 'name' => 'Aroma', 'type' => 'multiple_choice', 'options' => array( 'Vainilla', 'Canela' ) ) ), true );
store_check( 'Aroma' === $own['addons'][0]['name'] && 'Vainilla' === $own['addons'][0]['options'][0]['label'] && '1' === $GLOBALS['store_products'][8]->meta['_product_addons_exclude_global'] && array( 'Aroma' ) === array_column( Groups::for_product( 8 ), 'name' ), 'Producto con sus complementos y sin los grupos de toda la tienda.' );
$undo = Groups::undo( Groups::changes()[0]['change_id'] );
Groups::reset();
store_check( ! isset( $GLOBALS['store_products'][8]->meta['_product_addons'] ) && ! isset( $GLOBALS['store_products'][8]->meta['_product_addons_exclude_global'] ), 'Deshacer lo deja como estaba.' );
store_check( is_wp_error( Groups::set_product( 9, array() ) ), 'Los complementos van en el producto, no en la variación.' );
store_check( 3 === \Digitalisimo\Store\Modules::live_addons(), 'En uso: 2 grupos publicados y 1 producto con complementos propios.' );

// 6. Carrito.
Groups::reset();
$_POST = array( 'add-to-cart' => 7, 'addon-7-1' => '1' );
$error = store_throws( function () { Cart::add_cart_item_data( array(), 7 ); } );
store_check( false !== strpos( $error, 'Grabado' ) && false !== strpos( $error, 'obligatorio' ), 'Formulario clásico sin lo obligatorio: no se agrega y dice qué falta.' );
$envoltura = Groups::for_product( 7 )[3];
$_POST = array( 'add-to-cart' => 7, 'addon-7-0' => 'Feliz cumple', 'addon-7-1' => '1', 'addon-' . $envoltura['field_name'] => array( '0' ) );
$data = Cart::add_cart_item_data( array(), 7 );
store_check( 3 === count( $data['addons'] ) && 'Feliz cumple' === $data['addons'][0]['value'] && 'Doble' === $data['addons'][1]['value'] && 'Papel de regalo' === $data['addons'][2]['value'], 'Formulario clásico válido: los tres complementos en el renglón.' );
$item = Cart::add_cart_item( $data + array( 'data' => store_test_fresh( 7 ), 'quantity' => 2, 'product_id' => 7 ) );
store_check( 1225.0 === $item['data']->get_price() && 1000.0 === $item['addons_price_before_calc'], 'Precio por pieza: $1,000 + $100 + 10 % + $25 (los $50 de una vez entre 2).' );
$item['quantity'] = 5;
$cart = new class( $item ) { public $items; public function __construct( $i ) { $this->items = array( 'k' => $i ); } public function get_cart() { return $this->items; } };
Cart::before_totals( $cart );
store_check( 1210.0 === $item['data']->get_price(), 'Al cambiar a 5 piezas, los $50 de una vez se reparten entre 5.' );
// El dueño sube la opción «Doble» a 20 % y el grabado a $150: al cargar la sesión cuenta el precio de hoy.
$GLOBALS['store_products'][7]->meta['_product_addons'][1]['options'][1]['price'] = 20;
$GLOBALS['store_products'][7]->meta['_product_addons'][0]['price']                = 150;
Groups::reset();
$session = array( 'addons' => array_map( function ( $e ) { $e['price'] = 0; return $e; }, $data['addons'] ) ); // Precios manipulados en la sesión.
$loaded  = Cart::from_session( array( 'data' => store_test_fresh( 7 ), 'quantity' => 1, 'product_id' => 7 ), $session );
store_check( 1400.0 === $loaded['data']->get_price(), 'Al cargar la sesión: $1,000 + $150 + 20 % + $50 con los precios de hoy (no los guardados).' );
$shown = Cart::item_data( array(), $loaded );
store_check( 'Grabado' === $shown[0]['name'] && false !== strpos( $shown[0]['value'], 'Feliz cumple' ) && false !== strpos( $shown[0]['value'], '+$150.00' ) && false !== strpos( $shown[1]['value'], '+$200.00' ) && false !== strpos( $shown[2]['value'], 'por renglón' ), 'En el carrito: cada complemento con su precio.' );
$line = new Store_Test_Item( 'Pastel', 2, 7 );
Cart::order_line_item( $line, 'k', $loaded );
$ids = $line->get_meta( '_pao_ids' );
store_check( 3 === count( $ids ) && 101 === (int) $ids[0]['id'] && 'Feliz cumple' === $ids[0]['raw_value'] && 150.0 === $ids[0]['raw_price'] && 750.0 === $line->get_meta( '_pao_total' ) && false !== strpos( $line->get_meta( 'Grabado' ), 'Feliz cumple' ), 'En el pedido: un dato visible por complemento, _pao_ids y _pao_total ($300 + $400 + $50) como el original.' );
$again = Cart::order_again( array(), $line );
$_POST = array();
$redo  = Cart::add_cart_item_data( $again, 7 );
store_check( array( 'Feliz cumple', 'Doble', 'Papel de regalo' ) === array_column( $redo['addons'], 'value' ) && ! isset( $redo[ Cart::INPUT ] ), '«Pedir de nuevo» vuelve a poner lo elegido (validado otra vez).' );

// 7. Store API.
$request = new class() { public $params = array(); public function get_param( $k ) { return $this->params[ $k ] ?? null; } };
$request->params['addons_configuration'] = array( '101' => 'Hola', '102' => 1, (string) $envoltura['id'] => array( 0 ) );
$mapped = Cart::store_api_data( array( 'id' => 7, 'cart_item_data' => array() ), $request );
$data   = Cart::add_cart_item_data( $mapped['cart_item_data'], 7 );
store_check( array( 'Hola', 'Doble', 'Papel de regalo' ) === array_column( $data['addons'], 'value' ), 'Store API: addons_configuration {ID: valor}, con las opciones por su número.' );
$request->params['addons_configuration'] = array( '999' => 'x' );
store_check( false !== strpos( store_throws( function () use ( $request ) { Cart::store_api_data( array( 'id' => 7 ), $request ); } ), '999' ), 'Store API: un complemento que no es del producto se rechaza.' );
$request->params['addons_configuration'] = array( '102' => 'Doble' );
store_check( '' !== store_throws( function () use ( $request ) { Cart::store_api_data( array( 'id' => 7 ), $request ); } ), 'Store API: la opción va por su número.' );
$request->params['addons_configuration'] = array( '102' => 1 );
$mapped = Cart::store_api_data( array( 'id' => 7, 'cart_item_data' => array() ), $request );
store_check( false !== strpos( store_throws( function () use ( $mapped ) { Cart::add_cart_item_data( $mapped['cart_item_data'], 7 ); } ), 'Grabado' ), 'Store API sin lo obligatorio: no se agrega.' );

// 8. Lista de productos, simulación y lo que está en uso.
store_check( 'Elegir opciones' === Cart::loop_text( 'Añadir al carrito', $GLOBALS['store_products'][7] ) && 'https://tienda.test/producto/7/' === Cart::loop_url( '?add-to-cart=7', $GLOBALS['store_products'][7] ) && false === Cart::loop_ajax( true, 'ajax_add_to_cart', $GLOBALS['store_products'][7] ), 'En la lista, un producto con complementos lleva a su ficha.' );
$sim = Api::run( 'simulate', array( 'product_id' => 7, 'quantity' => 2, 'selections' => (object) array( '101' => 'Ana', '102' => 'Doble' ) ) );
store_check( 1350.0 === $sim['unit_price'] && 2700.0 === $sim['line_total'] && 2 === count( $sim['addons'] ), 'simulate: $1,000 + $150 + 20 % por pieza, sin tocar ningún carrito.' );
$sim = Api::run( 'simulate', array( 'product_id' => 7, 'selections' => array() ) );
store_check( is_wp_error( $sim ), 'simulate sin lo obligatorio: dice qué falta.' );
$list = Api::run( 'list', array() );
store_check( 2 === $list['total'] && isset( $list['types']['checkbox'] ), 'list: los grupos y los tipos en español.' );
$created = Api::run( 'create', array( 'group' => (object) array( 'name' => 'Velas', 'categories' => 'velas', 'addons' => array( (object) array( 'name' => 'Mecha', 'type' => 'checkbox', 'options' => array( 'Larga' ) ) ) ), 'dry_run' => true ) );
store_check( true === $created['dry_run'] && array( 31 ) === $created['group']['categories'] && 2 === count( Groups::groups() ), 'create con dry_run (categoría por su clave) no guarda.' );

// 9. Hallazgos de la revisión adversarial (fallan con el código anterior).
// R1 · Opciones que se llaman con números: lo guardado es el nombre; al recargar el carrito no se lee como posición.
$GLOBALS['store_products'][60] = new Store_Test_Meta_Product( 60, '1000', array( 99 ), array( '_product_addons' => array( array( 'id' => 601, 'name' => 'Años de garantía', 'type' => 'multiple_choice', 'options' => array( array( 'label' => '3', 'price' => 300 ), array( 'label' => '2', 'price' => 200 ), array( 'label' => '1', 'price' => 100 ) ) ) ), '_product_addons_exclude_global' => '1' ) );
Groups::reset();
$repriced = Cart::reprice( array( array( 'id' => 601, 'name' => 'Años de garantía', 'value' => '2', 'price' => 999, 'price_type' => 'quantity_based' ) ), 60 );
store_check( 200.0 === $repriced[0]['price'], 'R1: la opción «2» guardada vale $200 al recargar el carrito (no la posición 2).' );
$line = new Store_Test_Item( 'Garantía', 1, 60 );
$line->add_meta_data( '_pao_ids', array( array( 'key' => 'Años de garantía', 'value' => '2', 'id' => 601, 'raw_value' => '2', 'raw_price' => 200, 'price_type' => 'quantity_based' ) ) );
$_POST = array();
$redo = Cart::add_cart_item_data( Cart::order_again( array(), $line ), 60 );
store_check( '2' === $redo['addons'][0]['value'] && 200.0 === $redo['addons'][0]['price'], 'R1: «Pedir de nuevo» trae la opción «2», no la de la posición 2.' );
// R2 · Renovaciones de suscripciones: los complementos ya vienen en el precio y en los datos del renglón.
$renewal = array( 'subscription_renewal' => array( 'renewal_order_id' => 5, 'custom_line_item_meta' => array( '_pao_ids' => array() ) ) );
store_check( $renewal === Cart::order_again( $renewal, $line ), 'R2: «Pedir de nuevo» de una renovación no vuelve a poner los complementos.' );
$kept = Cart::add_cart_item_data( $renewal, 7 );
store_check( ! isset( $kept['addons'] ) && isset( $kept['subscription_renewal'] ), 'R2: el carrito de una renovación no exige ni cobra otra vez los complementos.' );
// R3 · Complementos del original sin ID: el mismo field_name en cada petición.
$GLOBALS['wp']['posts_meta'][ $all['id'] ]['_product_addons'][] = array( 'name' => 'Sin ID', 'type' => 'custom_text' );
Groups::reset(); $first = array_column( Groups::for_product( 8 ), 'field_name', 'name' );
Groups::reset(); $second = array_column( Groups::for_product( 8 ), 'field_name', 'name' );
store_check( isset( $first['Sin ID'] ) && $first['Sin ID'] === $second['Sin ID'], 'R3: un complemento sin ID conserva su field_name entre peticiones.' );
// R4 · El editor no pierde las opciones ocultas ni lo que no muestra (texto de ayuda y valor inicial).
require DIGITALISIMO_STORE_DIR . 'modules/addons/class-admin.php';
function wp_enqueue_script( $h ) {}
function esc_attr__( $t, $d = '' ) { return esc_attr( $t ); }
function checked( $a, $b = true, $echo = true ) { return (string) $a === (string) $b ? ' checked' : ''; }
function selected( $a, $b = true, $echo = true ) { return (string) $a === (string) $b ? ' selected' : ''; }
list( $hidden ) = Fields::normalize( array( 'id' => 77, 'name' => 'Color', 'type' => 'multiple_choice', 'placeholder' => 'Elige', 'default' => '1', 'options' => array( array( 'label' => 'Rojo', 'price' => 0, 'visibility' => 0 ), array( 'label' => 'Azul', 'price' => 0 ) ) ) );
ob_start(); \Digitalisimo\Store\Addons\Admin::editor( array( $hidden ) ); $html = ob_get_clean();
preg_match_all( '/name="digitalisimo_addons\[0\](?:\[options\]\[(\d+)\]\[([a-z_]+)\]|\[([a-z_]+)\])" value="([^"]*)"/', $html, $m, PREG_SET_ORDER );
$posted = array();
foreach ( $m as $field ) { if ( '' !== $field[1] ) { $posted[0]['options'][ $field[1] ][ $field[2] ] = $field[4]; } else { $posted[0][ $field[3] ] = $field[4]; } }
$posted[0]['name'] = 'Color'; $posted[0]['type'] = 'multiple_choice';
list( $saved ) = Fields::normalize_list( \Digitalisimo\Store\Addons\Admin::from_post( $posted ) );
store_check( is_array( $saved ) && 0 === $saved[0]['options'][0]['visibility'] && 1 === $saved[0]['options'][1]['visibility'] && 'Elige' === $saved[0]['placeholder'] && '1' === $saved[0]['default'], 'R4: guardar el producto conserva la opción oculta, el texto de ayuda y el valor inicial.' );
// R5 · «Pedir de nuevo» con una fecha (también la que guardó el original, ya con formato).
list( $date ) = Fields::normalize( array( 'id' => 6, 'name' => 'Entrega', 'type' => 'datepicker' ) );
$date['field_name'] = '61-0';
$GLOBALS['store_products'][61] = new Store_Test_Meta_Product( 61, '100', array( 99 ), array( '_product_addons' => array( $date ), '_product_addons_exclude_global' => '1' ) );
Groups::reset();
$entry = Fields::entries( $date, '2026-12-24' );
$dline = new Store_Test_Item( 'Pastel', 1, 61 );
Cart::order_line_item( $dline, 'k', array( 'addons' => $entry, 'addons_price_before_calc' => 100.0 ) );
store_check( '2026-12-24' === $dline->get_meta( '_pao_ids' )[0]['raw_value'], 'R5: la fecha se guarda en el pedido como AAAA-MM-DD.' );
$old = new Store_Test_Item( 'Pastel', 1, 61 );
$old->add_meta_data( '_pao_ids', array( array( 'key' => 'Entrega', 'value' => 'December 24, 2026', 'id' => 6, 'raw_value' => 'December 24, 2026' ) ) );
$redo = Cart::add_cart_item_data( Cart::order_again( array(), $old ), 61 );
store_check( 1 === count( $redo['addons'] ), 'R5: «Pedir de nuevo» acepta la fecha con formato de un pedido viejo.' );
// R10 · El precio de un campo no puede ser negativo (sólo el de una opción: un descuento).
store_check( null === Fields::normalize( array( 'name' => 'Velas', 'type' => 'input_multiplier', 'price' => -10 ) )[0] && is_array( Fields::normalize( array( 'name' => 'Talla', 'type' => 'multiple_choice', 'options' => array( array( 'label' => 'Chica', 'price' => -10 ) ) ) )[0] ), 'R10: precio negativo sólo en opciones.' );
// R7 · Archivos: tope de subidas por visitante.
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$allowed = 0;
for ( $i = 0; $i < 25; $i++ ) { if ( \Digitalisimo\Store\Addons\Uploads::allow() ) $allowed++; }
store_check( \Digitalisimo\Store\Addons\Uploads::MAX_PER_HOUR === $allowed, 'R7: cada visitante sube hasta el tope por hora.' );
store_done( 'Complementos de producto' );
