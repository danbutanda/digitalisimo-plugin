<?php
/**
 * Módulo «Campañas de cupones» de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.1, fila 3 del plan), con WordPress y
 * WooCommerce simulados (tests/fixtures/store-wp.php y store-db.php):
 * - la taxonomía del original (`coupon_campaign` sobre los cupones);
 * - fechas y límite: validar, y un cupón de una campaña que no empieza, que terminó o que se agotó no vale (con su
 *   motivo); el pedido por pagar del mismo cliente no cuenta contra él;
 * - la cuenta de usos sin carreras: cada pedido toma un uso una sola vez (reintentar no cuenta dos veces), el que llega
 *   tarde al último uso recibe «ya se agotó» y lo que tomó en esa llamada se devuelve, cancelar o fallar lo devuelve y
 *   volver de ahí lo toma otra vez;
 * - lo que anota el original al pagarse un pedido (una sola vez), el informe por campaña (cada pedido una vez; sólo los
 *   pagados suman) y el MCP (crear, cambiar, poner cupones, borrar con confirmación, informe).
 * Falla sin el código: los archivos no existen.
 */
require __DIR__ . '/fixtures/store-wp.php';
require __DIR__ . '/fixtures/store-db.php';
define( 'DIGITALISIMO_STORE_DIR', realpath( __DIR__ . '/../digitalisimo-store' ) . '/' );
define( 'DIGITALISIMO_STORE_VERSION', '1.0.0' );
require DIGITALISIMO_STORE_DIR . 'includes/class-lock.php';
foreach ( array( 'campaigns', 'report', 'api' ) as $part ) require DIGITALISIMO_STORE_DIR . 'modules/campaigns/class-' . $part . '.php';

use Digitalisimo\Store\Campaigns\Api;
use Digitalisimo\Store\Campaigns\Campaigns;
use Digitalisimo\Store\Campaigns\Report;

function taxonomy_exists( $taxonomy ) { return isset( $GLOBALS['wp']['taxonomies'][ $taxonomy ] ); }
function register_taxonomy( $taxonomy, $type, $args ) { $GLOBALS['wp']['taxonomies'][ $taxonomy ] = array( $type, $args ); }
function wc_get_coupon_id_by_code( $code ) { return $GLOBALS['coupons'][ strtolower( $code ) ] ?? 0; }
class Campaign_Test_Coupon { public $id, $code; public function __construct( $code ) { $this->code = $code; $this->id = wc_get_coupon_id_by_code( $code ); } public function get_id() { return $this->id; } public function get_code() { return $this->code; } }
function campaign_error( $coupon ) {
	try {
		return Campaigns::valid( true, new Campaign_Test_Coupon( $coupon ) ) ? '' : 'inválido';
	} catch ( Exception $e ) {
		return $e->getMessage();
	}
}
function campaign_order( $id, array $coupons, $status = 'pending' ) {
	$order = store_test_order( $id, $status, array() );
	$GLOBALS['store_db']['orders'][ $id ]['coupons'] = $coupons;
	$GLOBALS['store_db']['orders'][ $id ]['total']   = 900.0;
	return $order;
}
function campaign_used( $term ) { return (int) ( $GLOBALS['store_db']['termmeta'][ $term ]['_digitalisimo_campaign_used'] ?? 0 ); }

$today     = gmdate( 'Y-m-d' );
$tomorrow  = gmdate( 'Y-m-d', time() + DAY_IN_SECONDS );
$yesterday = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );

// 1. La taxonomía del original.
Campaigns::register();
store_check( isset( $GLOBALS['wp']['taxonomies']['coupon_campaign'] ) && 'shop_coupon' === $GLOBALS['wp']['taxonomies']['coupon_campaign'][0] && true === $GLOBALS['wp']['taxonomies']['coupon_campaign'][1]['hierarchical'] && 'edit_shop_coupons' === $GLOBALS['wp']['taxonomies']['coupon_campaign'][1]['capabilities']['assign_terms'], 'La taxonomía coupon_campaign sobre los cupones, como la del original.' );
$GLOBALS['wp']['taxonomies']['coupon_campaign'][2] = 'ya';
Campaigns::register();
store_check( 'ya' === $GLOBALS['wp']['taxonomies']['coupon_campaign'][2], 'Si ya existe, no se vuelve a registrar.' );

// 2. Las campañas, sus cupones, fechas y límites (por el MCP).
$GLOBALS['coupons'] = array( 'verano10' => 301, 'verano20' => 302, 'futuro' => 303, 'viejo' => 304, 'libre' => 305, 'otono' => 306 );
foreach ( $GLOBALS['coupons'] as $code => $id ) $GLOBALS['store_db']['posts'][ $id ] = (object) array( 'ID' => $id, 'post_type' => 'shop_coupon', 'post_status' => 'publish', 'post_title' => strtoupper( $code ) );
$bad = array( array( 'name' => 'X', 'start' => '2026-13-01' ), array( 'name' => 'X', 'start' => $tomorrow, 'end' => $yesterday ), array( 'name' => 'X', 'limit' => -1 ), array( 'name' => '' ) );
foreach ( $bad as $data ) store_check( is_wp_error( Api::run( 'create', array( 'campaign' => $data ) ) ), 'No se crea una campaña con ' . wp_json_encode( $data ) . '.' );
$dry = Api::run( 'create', array( 'campaign' => array( 'name' => 'Verano', 'limit' => 2 ), 'dry_run' => true ) );
store_check( true === $dry['dry_run'] && array() === get_terms( array( 'taxonomy' => 'coupon_campaign' ) ), 'create con dry_run no crea nada.' );
$verano = Api::run( 'create', array( 'campaign' => array( 'name' => 'Verano', 'start' => $today, 'end' => gmdate( 'Y-m-d', time() + 5 * DAY_IN_SECONDS ), 'limit' => 2 ) ) )['campaign']['id'];
$futuro = Api::run( 'create', array( 'campaign' => (object) array( 'name' => 'Futuro', 'start' => $tomorrow ) ) )['campaign']['id'];
$pasada = Api::run( 'create', array( 'campaign' => array( 'name' => 'Pasada', 'end' => $yesterday ) ) )['campaign']['id'];
$otono  = Api::run( 'create', array( 'campaign' => array( 'name' => 'Otoño', 'limit' => 5 ) ) )['campaign']['id'];
store_check( $verano && $futuro && $pasada && 2 === Campaigns::settings( $verano )['limit'] && 0 === Campaigns::settings( $verano )['used'], 'Se crean con sus fechas y su límite, sin usos.' );
$assign = Api::run( 'assign', array( 'campaign_id' => $verano, 'coupons' => array( 'VERANO10', 'verano20', 'NOEXISTE' ) ) );
store_check( array( 'VERANO10', 'verano20' ) === $assign['coupons'] && array( 'NOEXISTE' ) === $assign['missing'] && array( $verano ) === Campaigns::campaigns_of( 301 ), 'assign pone los cupones por su código y dice cuáles no existen.' );
Api::run( 'assign', array( 'campaign_id' => $futuro, 'coupons' => array( 'FUTURO' ) ) );
Api::run( 'assign', array( 'campaign_id' => $pasada, 'coupons' => array( 'VIEJO' ) ) );
Api::run( 'assign', array( 'campaign_id' => $otono, 'coupons' => array( 'OTONO' ) ) );
store_check( is_wp_error( Api::run( 'assign', array( 'campaign_id' => $verano, 'coupons' => array( 'NADA' ) ) ) ), 'Ningún código válido: error.' );

// 3. Fechas y límite al validar el cupón.
store_check( false !== strpos( campaign_error( 'FUTURO' ), 'empieza' ), 'Un cupón de una campaña que todavía no empieza no vale (y dice cuándo empieza).' );
store_check( false !== strpos( campaign_error( 'VIEJO' ), 'terminó' ), 'Uno de una campaña que ya terminó tampoco.' );
store_check( '' === campaign_error( 'VERANO10' ) && '' === campaign_error( 'LIBRE' ), 'Uno vigente, y uno sin campaña, sí.' );
store_check( false === Campaigns::valid( false, new Campaign_Test_Coupon( 'VERANO10' ) ), 'Un cupón que la tienda ya rechazó sigue rechazado.' );
$upd = Api::run( 'update', array( 'campaign_id' => $futuro, 'campaign' => array( 'start' => '' ) ) );
store_check( '' === $upd['campaign']['start'] && '' === campaign_error( 'FUTURO' ), 'update: sin fecha de inicio, vale desde ya.' );
store_check( is_wp_error( Api::run( 'update', array( 'campaign_id' => $futuro, 'campaign' => array( 'end' => '2020-01-01', 'start' => '2021-01-01' ) ) ) ) && '' === Campaigns::settings( $futuro )['end'], 'update con fechas al revés no cambia nada.' );

// 4. La cuenta de usos.
$o1 = campaign_order( 401, array( 'verano10' => 90 ) );
Campaigns::claim( $o1 );
$o1->save_meta_data();
store_check( 1 === campaign_used( $verano ) && array( $verano ) === $GLOBALS['store_db']['orders_meta'][401]['_digitalisimo_campaigns_claimed'], 'El pedido toma un uso de la campaña y lo recuerda.' );
Campaigns::claim( wc_get_order( 401 ) );
store_check( 1 === campaign_used( $verano ), 'Reintentar el pago del mismo pedido no cuenta dos veces.' );
// El mismo cliente vuelve al pago con su pedido por pagar: su uso no cuenta contra él.
$o2 = campaign_order( 402, array( 'verano20' => 20 ) );
Campaigns::claim( $o2 );
$o2->save_meta_data();
store_check( 2 === campaign_used( $verano ) && false !== strpos( campaign_error( 'VERANO10' ), 'agotó' ), 'Con 2 de 2, el cupón ya no vale: «ya se agotó».' );
WC()->session->set( 'order_awaiting_payment', 402 );
store_check( '' === campaign_error( 'VERANO10' ), 'Pero quien tiene el pedido por pagar que tomó el último uso sí puede terminar de pagarlo.' );
WC()->session->set( 'order_awaiting_payment', 0 );
// Dos clientes validaron con un uso libre y llegan a la vez: el UPDATE condicionado deja entrar a uno.
Api::run( 'update', array( 'campaign_id' => $verano, 'campaign' => array( 'limit' => 3 ) ) );
$a = campaign_order( 403, array( 'verano10' => 90, 'otono' => 10 ) );
$b = campaign_order( 404, array( 'otono' => 10, 'verano10' => 90 ) );
store_check( '' === campaign_error( 'VERANO10' ) && '' === campaign_error( 'VERANO10' ), 'Los dos validaron (queda un uso).' );
Campaigns::claim( $a );
$a->save_meta_data();
$late = '';
try { Campaigns::claim( $b ); } catch ( Exception $e ) { $late = $e->getMessage(); }
store_check( false !== strpos( $late, 'agotó' ) && 3 === campaign_used( $verano ), 'El que llega tarde recibe «ya se agotó»; la cuenta no pasa del límite.' );
store_check( 1 === campaign_used( $otono ) && '' === (string) wc_get_order( 404 )->get_meta( '_digitalisimo_campaigns_claimed' ), 'Y el uso que alcanzó a tomar de otra campaña en esa misma llamada se devuelve (Otoño queda en 1, el del primero).' );
// Cancelar devuelve; volver lo toma otra vez (sin límite: ya lo tenía).
$GLOBALS['store_db']['orders'][401]['status'] = 'cancelled';
Campaigns::status_changed( 401, 'pending', 'cancelled', wc_get_order( 401 ) );
store_check( 2 === campaign_used( $verano ) && ! isset( $GLOBALS['store_db']['orders_meta'][401]['_digitalisimo_campaigns_claimed'] ), 'Cancelar el pedido devuelve su uso.' );
Campaigns::status_changed( 401, 'cancelled', 'cancelled', wc_get_order( 401 ) );
store_check( 2 === campaign_used( $verano ), 'Devolver dos veces no resta dos.' );
$c = campaign_order( 405, array( 'verano10' => 90 ) );
Campaigns::claim( $c );
$c->save_meta_data();
$GLOBALS['store_db']['orders'][401]['status'] = 'processing';
Campaigns::status_changed( 401, 'cancelled', 'processing', wc_get_order( 401 ) );
store_check( 4 === campaign_used( $verano ) && array( $verano ) === $GLOBALS['store_db']['orders_meta'][401]['_digitalisimo_campaigns_claimed'], 'Un pedido que vuelve de cancelado toma su uso otra vez aunque pase del límite (ya era suyo).' );
Campaigns::status_changed( 405, 'pending', 'checkout-draft', wc_get_order( 405 ) );
store_check( 4 === campaign_used( $verano ), 'Un borrador del pago de bloques no toma nada.' );
// Un pedido hecho en el escritorio (no pasó por el pago) toma su uso al cambiar de estado; el que pierde su cupón lo devuelve.
$d = campaign_order( 406, array( 'otono' => 10 ) );
Campaigns::status_changed( 406, 'pending', 'processing', $d );
store_check( 2 === campaign_used( $otono ), 'Un pedido del escritorio con cupón de la campaña toma su uso.' );
$GLOBALS['store_db']['orders'][406]['coupons'] = array();
Campaigns::claim( wc_get_order( 406 ) );
store_check( 1 === campaign_used( $otono ), 'Si el pedido ya no trae el cupón, devuelve su uso.' );
Campaigns::release_order( wc_get_order( 405 ) );
store_check( 3 === campaign_used( $verano ), 'Un pedido que no se pudo crear devuelve sus usos.' );

// Pago de bloques: el pedido (su borrador) toma el último uso y la tienda vuelve a validar el cupón ANTES de guardarlo:
// ese uso es suyo, no lo rechaza; para otro cliente, sí está agotada.
Api::run( 'update', array( 'campaign_id' => $otono, 'campaign' => array( 'limit' => 2 ) ) );
$draft = campaign_order( 420, array( 'otono' => 10 ), 'checkout-draft' );
WC()->session->set( 'store_api_draft_order', 420 );
Campaigns::claim( $draft );
store_check( 2 === campaign_used( $otono ) && '' === campaign_error( 'OTONO' ), 'Bloques: el pedido que tomó el último uso pasa la validación que hace la tienda antes de guardarlo.' );
WC()->session->set( 'store_api_draft_order', 0 );
store_check( false !== strpos( campaign_error( 'OTONO' ), 'agotó' ), 'Para otro cliente, la campaña ya está agotada.' );

// Revisión de dinero: el pedido de bloques guarda en seguida el uso que tomó (si algo falla antes de guardarlo, su borrador
// lo conserva y el mismo cliente lo reusa); borrar un pedido (la limpieza de borradores) lo devuelve; devolver los usos
// de un pedido que nunca se guardó no escribe metas sueltas.
Api::run( 'update', array( 'campaign_id' => $otono, 'campaign' => array( 'limit' => 5 ) ) );
$draft2 = campaign_order( 421, array( 'otono' => 10 ), 'checkout-draft' );
Campaigns::blocks_claim( $draft2 );
store_check( array( $otono ) === ( $GLOBALS['store_db']['orders_meta'][421]['_digitalisimo_campaigns_claimed'] ?? null ) && 3 === campaign_used( $otono ), 'Bloques: el borrador guarda el uso que tomó en cuanto lo toma.' );
Campaigns::deleted( 421 );
store_check( 2 === campaign_used( $otono ), 'Borrar el pedido (por ejemplo, la limpieza de borradores viejos) devuelve su uso.' );
$unsaved = new Store_Test_Order( 0 );
$unsaved->update_meta_data( '_digitalisimo_campaigns_claimed', array( $otono ) );
Campaigns::release_order( $unsaved );
store_check( 1 === campaign_used( $otono ) && ! isset( $GLOBALS['store_db']['orders_meta'][0] ), 'Un pedido del pago clásico que falló antes de guardarse devuelve su uso sin escribir metas sueltas.' );

// Revisión crítica M1 · Un pedido pendiente viejo (una ficha que nadie pagó) suelta su uso: 48 horas de fábrica, o lo que
// diga su vencimiento de pago; M3 · si después se paga y la campaña ya no tiene lugar, entra (ya pagó) y queda anotado.
function get_post_type( $id ) { return isset( $GLOBALS['store_db']['orders'][ (int) $id ] ) ? 'shop_order' : 'page'; }
Api::run( 'update', array( 'campaign_id' => $otono, 'campaign' => array( 'limit' => 2 ) ) );
$GLOBALS['store_db']['termmeta'][ $otono ]['_digitalisimo_campaign_used'] = '0';
$old = campaign_order( 430, array( 'otono' => 10 ) );
Campaigns::claim( $old );
$old->save_meta_data();
$GLOBALS['store_db']['orders'][430]['created'] = time() - 4 * DAY_IN_SECONDS;
$fresh = campaign_order( 431, array( 'otono' => 10 ) );
Campaigns::claim( $fresh );
$fresh->save_meta_data();
$ficha = campaign_order( 432, array( 'otono' => 10 ), 'on-hold' );
$GLOBALS['store_db']['termmeta'][ $otono ]['_digitalisimo_campaign_limit'] = '5';
Campaigns::claim( $ficha );
$ficha->update_meta_data( '_digitalisimo_payment_expires', time() + DAY_IN_SECONDS );
$ficha->save_meta_data();
$GLOBALS['store_db']['orders'][432]['created'] = time() - 3 * DAY_IN_SECONDS;
$GLOBALS['store_db']['termmeta'][ $otono ]['_digitalisimo_campaign_limit'] = '2';
store_check( 3 === campaign_used( $otono ), 'Preparación: tres pedidos pendientes con su uso.' );
$released = Campaigns::expire_holds();
store_check( 1 === $released && 2 === campaign_used( $otono ) && ! isset( $GLOBALS['store_db']['orders_meta'][430]['_digitalisimo_campaigns_claimed'] ) && 1 === count( $GLOBALS['store_db']['orders'][430]['notes'] ), 'M1: el pendiente de hace 3 días suelta su uso (con nota); el reciente y la ficha que todavía no vence lo conservan.' );
store_check( 0 === Campaigns::expire_holds(), 'M1: repetir no suelta nada más.' );
// Revisión 2 · 3: el plazo de fábrica es de 72 horas, y la ficha de Mercado Pago (OXXO y demás efectivo) vale los días que
// diga su ajuste (de fábrica 3): mientras no venza, conserva su uso.
$GLOBALS['store_db']['orders'][431]['created'] = time() - 60 * HOUR_IN_SECONDS;
$mp = campaign_order( 435, array( 'otono' => 10 ), 'on-hold' );
$GLOBALS['store_db']['termmeta'][ $otono ]['_digitalisimo_campaign_limit'] = '9';
Campaigns::claim( $mp );
$mp->set_payment_method( 'woo-mercado-pago-ticket' );
$mp->save_meta_data();
$GLOBALS['store_db']['orders'][435]['created'] = time() - 4 * DAY_IN_SECONDS;
update_option( 'woocommerce_woo-mercado-pago-ticket_settings', array( 'date_expiration' => '5' ) );
$GLOBALS['store_db']['termmeta'][ $otono ]['_digitalisimo_campaign_limit'] = '2';
store_check( 0 === Campaigns::expire_holds() && isset( $GLOBALS['store_db']['orders_meta'][435]['_digitalisimo_campaigns_claimed'] ) && isset( $GLOBALS['store_db']['orders_meta'][431]['_digitalisimo_campaigns_claimed'] ), 'Revisión 2: con 60 horas no se suelta (72 de fábrica), ni la ficha de Mercado Pago de hace 4 días que vale 5.' );
update_option( 'woocommerce_woo-mercado-pago-ticket_settings', array( 'date_expiration' => '2' ) );
store_check( 1 === Campaigns::expire_holds() && ! isset( $GLOBALS['store_db']['orders_meta'][435]['_digitalisimo_campaigns_claimed'] ), 'Revisión 2: vencida su ficha (2 días más uno de margen), la de Mercado Pago lo suelta.' );
update_option( 'digitalisimo_store_campaigns_hold_hours', 1 );
$GLOBALS['store_db']['orders'][431]['created'] = time() - 2 * HOUR_IN_SECONDS;
store_check( 1 === Campaigns::expire_holds() && 1 === campaign_used( $otono ), 'M1: las horas son configurables (1 hora).' );
delete_option( 'digitalisimo_store_campaigns_hold_hours' );
Campaigns::claim( campaign_order( 433, array( 'otono' => 10 ) ) );
Campaigns::claim( campaign_order( 434, array( 'otono' => 10 ) ), false );
store_check( 3 === campaign_used( $otono ), 'Preparación: la campaña se llenó con otros pedidos.' );
$GLOBALS['store_db']['orders'][430]['status'] = 'processing';
Campaigns::status_changed( 430, 'pending', 'processing', wc_get_order( 430 ) );
$notes = $GLOBALS['store_db']['orders'][430]['notes'];
store_check( 4 === campaign_used( $otono ) && false !== strpos( end( $notes ), 'límite' ), 'M3: la ficha vieja que sí se pagó entra (ya pagó) y el pedido anota que la campaña pasó su límite.' );
// M2 · Sin las tablas propias de pedidos: la papelera y el borrado de WordPress también devuelven el uso.
Campaigns::reset(); Campaigns::init();
update_option( 'woocommerce_custom_orders_table_enabled', 'no' );
$legacy = campaign_order( 440, array( 'otono' => 10 ) );
Campaigns::claim( $legacy, false );
$legacy->save_meta_data();
$before = campaign_used( $otono );
do_action( 'trashed_post', 440 );
store_check( $before - 1 === campaign_used( $otono ), 'M2: mandar el pedido a la papelera (sin HPOS) devuelve su uso.' );
do_action( 'untrashed_post', 440 );
store_check( $before === campaign_used( $otono ), 'M2: sacarlo de la papelera lo vuelve a tomar.' );
do_action( 'before_delete_post', 440 );
store_check( $before - 1 === campaign_used( $otono ), 'M2: borrarlo lo devuelve.' );
do_action( 'trashed_post', 99999 );
update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );

// 5. Lo que anota el original al pagarse (una sola vez).
$p = campaign_order( 410, array( 'verano10' => 90 ), 'processing' );
Campaigns::save_usage_data( 410 );
Campaigns::save_usage_data( 410 );
store_check( '1' === $GLOBALS['store_db']['orders_meta'][410]['_coupons_processed'] && '90' === (string) get_post_meta( 301, '_total_discount' ) && '900' === (string) get_post_meta( 301, '_total_revenue' ) && array( 410 => 410 ) === get_post_meta( 301, '_coupon_orders' ), 'Pagado: _coupons_processed, y el cupón suma su descuento y el total del pedido una sola vez.' );
store_check( array( $verano ) === $GLOBALS['store_db']['object_terms'][410], 'La campaña queda en el pedido (como el original).' );
store_check( array() === array_filter( array_keys( $GLOBALS['store_db']['options'] ), function ( $k ) { return 0 === strpos( $k, '_digitalisimo_store_lock_' ); } ), 'Los candados se sueltan.' );

// 6. El informe: cada pedido una vez; sólo los pagados suman.
$fold = Report::fold(
	array(
		array( 'order_id' => 1, 'status' => 'wc-processing', 'total' => '900', 'discount' => '90' ),
		array( 'order_id' => 1, 'status' => 'wc-processing', 'total' => '900', 'discount' => '20' ),
		array( 'order_id' => 2, 'status' => 'wc-completed', 'total' => '500.50', 'discount' => '50' ),
		array( 'order_id' => 3, 'status' => 'wc-on-hold', 'total' => '700', 'discount' => '70' ),
		array( 'order_id' => 4, 'status' => 'wc-cancelled', 'total' => '100', 'discount' => '10' ),
		array( 'order_id' => 5, 'status' => 'wc-checkout-draft', 'total' => '100', 'discount' => '10' ),
	),
	array( 'processing', 'completed' )
);
store_check( array( 'orders' => 2, 'pending' => 1, 'cancelled' => 1, 'revenue' => 1400.5, 'discount' => 140.0 ) === $fold, 'Informe: 2 pagados por $1,400.50 (el pedido con dos cupones cuenta una vez), 1 pendiente (OXXO en espera), 1 cancelado; los borradores no cuentan.' );
store_check( array( 'verano10', 'verano20' ) === Report::codes( $verano ), 'Los códigos de la campaña, como los guarda el pedido.' );
$GLOBALS['store_db']['results'] = array( "i.order_item_type = 'coupon'" => array( array( 'order_id' => 410, 'status' => 'wc-processing', 'total' => '900', 'discount' => '90' ) ) );
$stats = Api::run( 'stats', array( 'campaign_id' => $verano ) );
$row   = $stats['campaigns'][0];
store_check( 1 === $row['orders'] && 900.0 === $row['revenue'] && 90.0 === $row['discount'] && 2 === $row['coupons'] && 3 === $row['used'] && 3 === $row['limit'] && 'exhausted' === $row['status'], 'stats de una campaña: pedidos, ingreso, descuento, cupones, usos, límite y estado (3 de 3: agotada).' );
update_option( 'woocommerce_custom_orders_table_enabled', 'no' );
Api::run( 'stats', array( 'campaign_id' => $verano ) );
update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );

// 7. Borrar pide confirmación.
$no = Api::run( 'delete', array( 'campaign_id' => $pasada ) );
store_check( is_wp_error( $no ) && 'digitalisimo_store_campaign_confirm' === $no->get_error_code() && null !== get_term( $pasada ), 'delete sin confirm no borra.' );
$yes = Api::run( 'delete', array( 'campaign_id' => $pasada, 'confirm' => true ) );
store_check( true === $yes['ok'] && null === get_term( $pasada ) && '' === campaign_error( 'VIEJO' ), 'Con confirm se borra; su cupón sigue (ya sin la fecha de la campaña).' );
store_check( is_wp_error( Api::run( 'get', array( 'campaign_id' => 99999 ) ) ) && is_wp_error( Api::run( 'borrar', array() ) ), 'Una campaña que no existe o una acción desconocida: error.' );
$list = Api::run( 'list', array() );
store_check( 3 === $list['total'] && in_array( 'Verano', array_column( $list['campaigns'], 'name' ), true ), 'list: las campañas con su estado.' );
store_done( 'Campañas de cupones' );
