<?php
/**
 * Módulo «Códigos QR por pedido» de DIGITALÍSIMO Tienda (docs/TIENDA.md §2.1), con WordPress y WooCommerce simulados
 * (tests/fixtures/store-wp.php y store-db.php):
 * - el QR propio: corrección de errores de Reed-Solomon con el ejemplo de la norma, patrones de esquina, de tiempo,
 *   módulo oscuro, información de formato igual en sus dos copias (nivel M), versión según el largo y la de versión 7;
 *   Code 128 con su suma de control; el PNG sin GD (firma, tamaño, colores) y el SVG;
 * - un código único por pedido: se crea una vez, otra petición con el pedido ya cargado no lo cambia, con el candado
 *   tomado no se escribe nada, y el código del original (hexadecimal) se respeta;
 * - la búsqueda distingue mayúsculas, no adivina entre dos pedidos con el mismo código y va a la tabla del modo de
 *   pedidos en uso (con y sin las tablas propias de WooCommerce);
 * - el escáner: consultar, entrada una sola vez, salida, completar; nada sin pagar; candado; notas del pedido;
 * - el cliente lo ve sólo pagado (ajustable), en el correo (imagen y texto plano) y en Mi cuenta;
 * - el cambio desde el original adopta su tipo y sus colores; la API del MCP (regenerar con confirmación, simulación).
 * Falla sin el código: los archivos no existen.
 */
require __DIR__ . '/fixtures/store-wp.php';
require __DIR__ . '/fixtures/store-db.php';
define( 'DIGITALISIMO_STORE_DIR', realpath( __DIR__ . '/../digitalisimo-store' ) . '/' );
define( 'DIGITALISIMO_STORE_VERSION', '1.0.0' );
require DIGITALISIMO_STORE_DIR . 'includes/class-lock.php';
foreach ( array( 'qr', 'code128', 'image', 'codes', 'runtime', 'api' ) as $part ) require DIGITALISIMO_STORE_DIR . 'modules/codes/class-' . $part . '.php';

use Digitalisimo\Store\Codes\Api;
use Digitalisimo\Store\Codes\Code128;
use Digitalisimo\Store\Codes\Codes;
use Digitalisimo\Store\Codes\Image;
use Digitalisimo\Store\Codes\Qr;
use Digitalisimo\Store\Codes\Runtime;
use Digitalisimo\Store\Lock;

// 1. QR: Reed-Solomon con el ejemplo de la norma («HELLO WORLD», versión 1-M).
$data = array( 32, 91, 11, 120, 209, 114, 220, 77, 67, 64, 236, 17, 236, 17, 236, 17 );
store_check( array( 196, 35, 39, 119, 235, 215, 231, 226, 93, 23 ) === Qr::rs_remainder( $data, Qr::rs_divisor( 10 ) ), 'Reed-Solomon da los códigos de corrección del ejemplo de la norma.' );
$m = Qr::matrix( 'AB2CD3EF4GH5' );
store_check( 21 === count( $m ) && 21 === count( $m[0] ) && 1 === Qr::version_for( 12 ), 'Un código de 12 caracteres cabe en la versión 1 (21×21).' );
$finder = true;
foreach ( array( array( 0, 0 ), array( 0, 14 ), array( 14, 0 ) ) as $corner ) {
	for ( $i = 0; $i < 7; $i++ ) {
		$finder = $finder && $m[ $corner[0] ][ $corner[1] + $i ] && $m[ $corner[0] + 6 ][ $corner[1] + $i ] && $m[ $corner[0] + $i ][ $corner[1] ] && $m[ $corner[0] + $i ][ $corner[1] + 6 ];
	}
	$finder = $finder && ! $m[ $corner[0] + 1 ][ $corner[1] + 1 ] && $m[ $corner[0] + 3 ][ $corner[1] + 3 ];
}
store_check( $finder, 'Los tres patrones de esquina están en su lugar.' );
$timing = true;
for ( $i = 8; $i <= 12; $i++ ) {
	$timing = $timing && ( 0 === $i % 2 ) === $m[6][ $i ] && ( 0 === $i % 2 ) === $m[ $i ][6];
}
store_check( $timing && true === $m[13][8], 'Patrones de tiempo alternados y el módulo oscuro fijo.' );
$read = function ( $m, $copy ) {
	$size = count( $m );
	$bits = 0;
	for ( $i = 0; $i < 15; $i++ ) {
		if ( 1 === $copy ) {
			if ( $i <= 5 ) { $b = $m[ $i ][8]; } elseif ( 6 === $i ) { $b = $m[7][8]; } elseif ( 7 === $i ) { $b = $m[8][8]; } elseif ( 8 === $i ) { $b = $m[8][7]; } else { $b = $m[8][ 14 - $i ]; }
		} else {
			$b = $i < 8 ? $m[8][ $size - 1 - $i ] : $m[ $size - 15 + $i ][8];
		}
		$bits |= ( $b ? 1 : 0 ) << $i;
	}
	return $bits;
};
$format = $read( $m, 1 );
$plain  = $format ^ 0x5412;
$rem    = $plain >> 10;
for ( $i = 0; $i < 10; $i++ ) { $rem = ( $rem << 1 ) ^ ( ( $rem >> 9 ) * 0x537 ); }
store_check( $format === $read( $m, 2 ) && 0 === ( $plain >> 13 ) && ( $plain & 0x3FF ) === ( $rem & 0x3FF ), 'La información de formato es igual en sus dos copias, de nivel M y con su corrección BCH.' );
$long = Qr::matrix( str_repeat( 'x', 110 ) );
store_check( 45 === count( $long ) && 7 === Qr::version_for( 110 ) && 6 === Qr::version_for( 106 ) && 10 === Qr::version_for( 213 ), 'Capacidad del nivel M: 106 bytes en la versión 6, 110 en la 7 (45×45, con información de versión), 213 en la 10.' );
$version_bits = 0;
for ( $i = 0; $i < 18; $i++ ) { $version_bits |= ( $long[ intdiv( $i, 3 ) ][ 45 - 11 + $i % 3 ] ? 1 : 0 ) << $i; }
store_check( 7 === ( $version_bits >> 12 ), 'La información de versión dice 7.' );
$thrown = false;
try { Qr::matrix( str_repeat( 'x', 214 ) ); } catch ( InvalidArgumentException $e ) { $thrown = true; }
store_check( $thrown, 'Un texto que no cabe en la versión 10 se rechaza.' );

// 2. Code 128 (juego B) y los dibujos.
$sums = array_map( function ( $p ) { return array_sum( str_split( $p ) ); }, Code128::PATTERNS );
store_check( 107 === count( Code128::PATTERNS ) && 107 === count( array_unique( Code128::PATTERNS ) ) && array( 11 ) === array_values( array_unique( array_slice( $sums, 0, 106 ) ) ) && 13 === $sums[106], 'La tabla de Code 128: 107 símbolos distintos de 11 módulos (el de cierre, 13).' );
$w = Code128::widths( 'ABC' );
store_check( 68 === array_sum( $w ) && array( 2, 1, 1, 2, 1, 4 ) === array_slice( $w, 0, 6 ) && array( 2, 2, 2, 1, 2, 2 ) === array_slice( $w, 24, 6 ), 'Code 128 de «ABC»: inicio B y suma de control 1.' );
$png = Image::png( 'AB2CD3EF4GH5', 'qr', '#112233', '#ffffff', 4 );
$size = unpack( 'Nw/Nh', substr( $png, 16, 8 ) );
store_check( "\x89PNG\r\n\x1a\n" === substr( $png, 0, 8 ) && 116 === $size['w'] && 116 === $size['h'], 'PNG válido sin GD: (21 + 8) módulos × 4 píxeles.' );
$idat  = substr( $png, 33 + 8, unpack( 'N', substr( $png, 33, 4 ) )[1] );
$raw   = gzuncompress( $idat );
$pixel = function ( $x, $y ) use ( $raw ) { return bin2hex( substr( $raw, $y * ( 1 + 116 * 3 ) + 1 + $x * 3, 3 ) ); };
store_check( strlen( $raw ) === 116 * ( 1 + 116 * 3 ) && 'ffffff' === $pixel( 0, 0 ) && '112233' === $pixel( 16, 16 ), 'Zona de silencio clara y esquina con el color elegido.' );
$svg = Image::svg( 'AB2CD3EF4GH5', 'qr', '#000', 'nada', 'Código del pedido 5' );
store_check( 0 === strpos( $svg, '<svg' ) && false !== strpos( $svg, 'fill="#000000"' ) && false !== strpos( $svg, 'fill="#ffffff"' ) && false !== strpos( $svg, 'aria-label="Código del pedido 5"' ), 'SVG con colores limpios y texto alternativo.' );
store_check( 0 === strpos( Image::png( 'ABC', 'code128' ), "\x89PNG" ) && false !== strpos( Image::svg( 'ABC', 'code128' ), '<path' ), 'También el código de barras.' );

// 3. Un código por pedido, una sola vez.
foreach ( array( 'no', 'yes' ) as $hpos ) {
	update_option( 'woocommerce_custom_orders_table_enabled', $hpos );
	$GLOBALS['store_db']['orders'] = array(); $GLOBALS['store_db']['orders_meta'] = array(); $GLOBALS['store_db']['options'] = array();
	$order = store_test_order( 10, 'pending' );
	$stale = wc_get_order( 10 ); // Otra petición con el pedido ya cargado, sin código.
	$code  = Codes::ensure( $order );
	store_check( 1 === preg_match( '/^[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{12}$/', $code ) && $code === $GLOBALS['store_db']['orders_meta'][10]['_barcode_text'], "HPOS {$hpos}: código de 12 caracteres sin 0, O, 1 ni I, guardado en _barcode_text." );
	store_check( $code === Codes::ensure( wc_get_order( 10 ) ) && $code === Codes::ensure( $stale ) && 1 === $GLOBALS['store_db']['orders']['10']['saves'], "HPOS {$hpos}: guardar o reanudar el pedido (también con el pedido cargado antes) no cambia el código." );
	store_check( array() === $GLOBALS['store_db']['options'], "HPOS {$hpos}: el candado se suelta." );
	store_check( 10 === Codes::find_order( $code ) && 0 === Codes::find_order( strtolower( $code ) ) && 0 === Codes::find_order( 'nada que ver' ), "HPOS {$hpos}: la búsqueda distingue mayúsculas y rechaza lo que no es un código." );
	store_test_order( 11, 'processing' );
	$token = Lock::acquire( 'code_11' );
	store_check( '' !== $token && '' === Lock::acquire( 'code_11' ) && '' === Codes::ensure( wc_get_order( 11 ) ) && ! isset( $GLOBALS['store_db']['orders_meta'][11]['_barcode_text'] ), "HPOS {$hpos}: con el candado tomado por otra petición no se escribe nada." );
	Lock::release( 'code_11', $token );
	store_test_order( 12, 'processing', array( '_barcode_text' => '5f1a2b3c4d5e6' ) );
	store_check( '5f1a2b3c4d5e6' === Codes::ensure( wc_get_order( 12 ) ) && 12 === Codes::find_order( '5f1a2b3c4d5e6' ), "HPOS {$hpos}: el código que dejó el original se respeta y se encuentra." );
	store_test_order( 13, 'processing', array( '_barcode_text' => '5f1a2b3c4d5e6' ) );
	store_check( 0 === Codes::find_order( '5f1a2b3c4d5e6' ), "HPOS {$hpos}: con dos pedidos con el mismo código no se adivina cuál es." );
}
$GLOBALS['store_db']['options']['_digitalisimo_store_lock_code_20'] = ( time() - 5 ) . ':viejo';
store_test_order( 20, 'processing' );
store_check( '' !== Codes::ensure( wc_get_order( 20 ) ), 'Un candado vencido (su petición murió) se toma.' );

// 4. El escáner.
update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );
$pending = store_test_order( 30, 'on-hold' );
$pcode   = Codes::ensure( $pending );
$e       = Codes::scan( $pcode, 'checkin' );
store_check( is_wp_error( $e ) && 'digitalisimo_store_codes_unpaid' === $e->get_error_code() && ! isset( $GLOBALS['store_db']['orders_meta'][30]['_checked_in'] ), 'Un pedido sin pagar (en espera) no registra entrada.' );
store_check( is_wp_error( Codes::scan( $pcode, 'complete' ) ) && 'on-hold' === wc_get_order( 30 )->get_status(), 'Ni se completa.' );
$look = Codes::scan( $pcode, 'lookup' );
store_check( 'found' === $look['result'] && false === $look['order']['paid'] && 'Ana P.' === $look['order']['customer'] && ! isset( $look['order']['email'] ), 'Consultar sí: dice que no está pagado, con nombre e inicial (sin correo).' );
$paid = store_test_order( 31, 'processing' );
$code = Codes::ensure( $paid );
$in   = Codes::scan( $code, 'checkin' );
store_check( 'done' === $in['result'] && 'yes' === $GLOBALS['store_db']['orders_meta'][31]['_checked_in'] && 'dentro' === $in['order']['checked_in'] && 1 === count( $GLOBALS['store_db']['orders'][31]['notes'] ), 'Entrada registrada, con nota en el pedido.' );
$again = Codes::scan( $code, 'checkin' );
store_check( 'already' === $again['result'] && 1 === count( $GLOBALS['store_db']['orders'][31]['notes'] ), 'Escanear otra vez no registra una segunda entrada.' );
$out = Codes::scan( $code, 'checkout' );
store_check( 'done' === $out['result'] && 'no' === $GLOBALS['store_db']['orders_meta'][31]['_checked_in'] && 'already' === Codes::scan( $code, 'checkout' )['result'], 'Salida una sola vez.' );
$token = Lock::acquire( 'scan_31' );
$busy  = Codes::scan( $code, 'checkin' );
store_check( is_wp_error( $busy ) && 'digitalisimo_store_codes_busy' === $busy->get_error_code() && 'no' === $GLOBALS['store_db']['orders_meta'][31]['_checked_in'], 'Dos escaneos a la vez: el segundo espera (no registra nada).' );
Lock::release( 'scan_31', $token );
$done = Codes::scan( $code, 'complete' );
store_check( 'done' === $done['result'] && 'completed' === wc_get_order( 31 )->get_status() && 'already' === Codes::scan( $code, 'complete' )['result'], 'Completar el pedido, una sola vez.' );
store_check( is_wp_error( Codes::scan( 'NOEXISTE2345', 'lookup' ) ) && is_wp_error( Codes::scan( $code, 'borrar' ) ), 'Código desconocido o acción inválida: error.' );

// 5. Lo que ve el cliente.
store_check( ! Codes::visible( wc_get_order( 30 ) ) && Codes::visible( wc_get_order( 31 ) ), 'De fábrica sólo lo ve pagado.' );
ob_start(); Runtime::email( wc_get_order( 30 ), false, false ); $mail_unpaid = ob_get_clean();
ob_start(); Runtime::email( wc_get_order( 31 ), false, false ); $mail = ob_get_clean();
ob_start(); Runtime::email( wc_get_order( 31 ), false, true ); $plain = ob_get_clean();
store_check( '' === $mail_unpaid && false !== strpos( $mail, 'digitalisimo_codigo=' . $code ) && false !== strpos( $mail, '<img' ) && false !== strpos( $plain, $code ) && false === strpos( $plain, '<' ), 'Correo: imagen con su dirección (o el código en texto plano); nada si no está pagado.' );
$GLOBALS['store_db']['orders'][31]['customer'] = 1; // Su dueño, con sesión.
ob_start(); Runtime::account( wc_get_order( 31 ) ); Runtime::thankyou( 31 ); $page = ob_get_clean();
store_check( 1 === substr_count( $page, '<svg' ) && false !== strpos( $page, $code ), 'Mi cuenta y gracias: el SVG una sola vez por página.' );
Codes::save_settings( array( 'paid_only' => false, 'emails' => false ) );
ob_start(); Runtime::email( wc_get_order( 30 ), false, false ); $mail_off = ob_get_clean();
store_check( Codes::visible( wc_get_order( 30 ) ) && '' === $mail_off, 'Ajustes: mostrar sin pagar; sin correos.' );
store_check( is_wp_error( Codes::save_settings( array( 'type' => 'datamatrix' ) ) ) && is_wp_error( Codes::save_settings( array( 'foreground' => 'rojo' ) ) ), 'Un tipo o un color inválido no se guarda.' );

// 6. Cambio desde el original: su tipo y sus colores.
delete_option( Codes::OPTION );
update_option( 'wc_order_barcodes_type', 'datamatrix' );
update_option( 'wc_order_barcodes_colours', array( 'foreground' => '#123456', 'background' => '#fefefe' ) );
$adopted = Codes::adopt_original_settings();
$settings = Codes::settings();
store_check( 'adopted' === $adopted['settings'] && 'qr' === $settings['type'] && '#123456' === $settings['foreground'] && '#fefefe' === $settings['background'] && false === $settings['paid_only'], 'Del original: Data Matrix pasa a QR, sus colores, y se muestra como antes (también sin pagar).' );
store_check( 'kept' === Codes::adopt_original_settings()['settings'], 'Repetir el cambio no pisa los ajustes propios.' );

// 7. API del MCP.
$no = Api::run( 'regenerate', array( 'order_id' => 31 ) );
store_check( is_wp_error( $no ) && 'digitalisimo_store_codes_confirm' === $no->get_error_code() && $code === wc_get_order( 31 )->get_meta( '_barcode_text' ), 'regenerate sin confirm no cambia nada.' );
$dry = Api::run( 'regenerate', array( 'order_id' => 31, 'confirm' => true, 'dry_run' => true ) );
store_check( true === $dry['dry_run'] && $code === wc_get_order( 31 )->get_meta( '_barcode_text' ), 'regenerate con dry_run tampoco.' );
$new = Api::run( 'regenerate', array( 'code' => $code, 'confirm' => true ) );
store_check( $new['code'] !== $code && 0 === Codes::find_order( $code ) && 31 === Codes::find_order( $new['code'] ), 'regenerate: el código viejo deja de servir.' );
$dry = Api::run( 'checkin', array( 'code' => $new['code'], 'dry_run' => true ) );
store_check( true === $dry['dry_run'] && 'no' === $GLOBALS['store_db']['orders_meta'][31]['_checked_in'], 'checkin con dry_run no registra.' );
$look = Api::run( 'lookup', array( 'order_id' => 31 ) );
store_check( $new['code'] === $look['code'] && 31 === $look['order']['id'], 'lookup por pedido devuelve su código.' );
$set = Api::run( 'settings', array( 'settings' => (object) array( 'type' => 'code128' ) ) );
store_check( 'code128' === $set['settings']['type'] && 'code128' === Codes::settings()['type'], 'settings cambia el tipo.' );

// 8. Hallazgos de la revisión adversarial (fallan con el código anterior).
// R6 · Guardar el pedido sin tocar la entrada no borra la que registró el escáner mientras tanto.
require DIGITALISIMO_STORE_DIR . 'modules/codes/class-admin.php';
function wp_verify_nonce( $nonce, $action ) { return 'ok' === $nonce; }
$GLOBALS['wp']['caps'][] = 'edit_shop_orders';
store_test_order( 50, 'processing', array( '_checked_in' => 'yes' ) );
$_POST = array( \Digitalisimo\Store\Codes\Admin::NONCE => 'ok', 'digitalisimo_code_checked' => '', 'digitalisimo_code_checked_was' => '' );
\Digitalisimo\Store\Codes\Admin::save_box( 50 );
store_check( 'yes' === ( $GLOBALS['store_db']['orders_meta'][50]['_checked_in'] ?? '' ), 'R6: guardar el pedido con la entrada como se veía no borra la que llegó después.' );
$_POST['digitalisimo_code_checked'] = 'no';
\Digitalisimo\Store\Codes\Admin::save_box( 50 );
store_check( 'no' === $GLOBALS['store_db']['orders_meta'][50]['_checked_in'], 'R6: cambiarla a mano sí se guarda.' );
// R8 · Completar mira el estado guardado (dentro del candado), no el del pedido cargado antes.
foreach ( array( 'yes', 'no' ) as $hpos ) {
	update_option( 'woocommerce_custom_orders_table_enabled', $hpos );
	store_test_order( 51, 'processing' );
	$GLOBALS['store_db']['orders'][51]['status'] = 'completed';
	store_check( 'completed' === Codes::stored_status( 51 ), "R8 (HPOS {$hpos}): el estado se lee de la base." );
}
// R11 · La imagen no sirve para probar códigos uno por uno: tras varios intentos fallidos, se detiene.
$_SERVER['REMOTE_ADDR'] = '198.51.100.7';
$status = array();
for ( $i = 0; $i < Runtime::MAX_MISSES + 2; $i++ ) { $status[] = Runtime::image_status( 'NOEXISTE' . $i . 'AAA' ); }
store_check( 404 === $status[0] && 429 === end( $status ) && 200 === Runtime::image_status( $look['code'] ), 'R11: tras muchos códigos inexistentes, la imagen responde 429 a los que no existen (uno bueno sigue en 200: sólo cuentan los fallos).' );
$_SERVER['REMOTE_ADDR'] = '198.51.100.8';
store_check( 200 === Runtime::image_status( $look['code'] ), 'R11: a otro visitante, la imagen de un código bueno sí.' );
// R12 · Los códigos que el original dejaba escribir a mano (con espacios o puntos) se siguen encontrando.
update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );
store_test_order( 52, 'processing', array( '_barcode_text' => 'PED 123.45' ) );
store_check( 52 === Codes::find_order( 'PED 123.45' ) && 0 === Codes::find_order( "x\n<script>" ), 'R12: un código escrito a mano en el original se encuentra; uno con caracteres raros no.' );

// 9. Revisión crítica (REVISION-FASE-2.md; fallan con el código anterior).
// A1 · Suscripciones no copia el código ni la entrada a la suscripción ni a las renovaciones; un pedido que comparte el
// código de otro más viejo recibe uno nuevo.
Runtime::reset(); Runtime::init();
$copied = apply_filters( 'wc_subscriptions_object_data', array( '_barcode_text' => 'ABC', '_checked_in' => 'yes', '_billing_email' => 'a@b.c' ), null, null, 'renewal_order' );
store_check( array( '_billing_email' => 'a@b.c' ) === $copied, 'A1: el código y la entrada no se copian a suscripciones ni renovaciones.' );
store_test_order( 60, 'processing', array( '_barcode_text' => 'COMPARTIDO23' ) );
store_test_order( 61, 'processing', array( '_barcode_text' => 'COMPARTIDO23' ) );
$renewal = Codes::ensure( wc_get_order( 61 ) );
store_check( 'COMPARTIDO23' !== $renewal && 12 === strlen( $renewal ) && 60 === Codes::find_order( 'COMPARTIDO23' ) && 61 === Codes::find_order( $renewal ), 'A1: la renovación que heredó el código recibe uno nuevo y el del pedido original sigue sirviendo.' );
store_check( 'COMPARTIDO23' === Codes::ensure( wc_get_order( 60 ) ), 'A1: el pedido más viejo conserva su código.' );
// M1 · El código sólo lo ve su dueño con sesión o quien llega a «gracias» con la clave del pedido (no la página de rastreo).
Codes::save_settings( array( 'paid_only' => true, 'emails' => true, 'account' => true ) );
store_test_order( 62, 'processing' );
$GLOBALS['wp']['user'] = 0;
ob_start(); Runtime::account( wc_get_order( 62 ) ); $tracking = ob_get_clean();
$_GET['key'] = 'wc_order_clave62';
ob_start(); Runtime::account( wc_get_order( 62 ) ); $thanks = ob_get_clean();
unset( $_GET['key'] );
store_check( '' === $tracking && false !== strpos( $thanks, '<svg' ), 'M1: sin sesión ni clave (rastreo de pedidos) no se ve; con la clave del pedido, sí.' );
$GLOBALS['wp']['user'] = 7;
store_test_order( 63, 'processing' ); $GLOBALS['store_db']['orders'][63]['customer'] = 8;
ob_start(); Runtime::account( wc_get_order( 63 ) ); $other = ob_get_clean();
$GLOBALS['store_db']['orders'][63]['customer'] = 7;
ob_start(); Runtime::account( wc_get_order( 63 ) ); $own = ob_get_clean();
$GLOBALS['wp']['user'] = 1;
store_check( '' === $other && false !== strpos( $own, '<svg' ), 'M1: con sesión, sólo el dueño del pedido.' );
// B1 · Un código heredado raro (acentos, muy largo) no rompe el correo ni la página: se muestra sólo el texto.
Codes::save_settings( array( 'type' => 'code128' ) );
store_test_order( 64, 'processing', array( '_barcode_text' => 'Pedido ñ uno' ) );
$GLOBALS['store_db']['orders'][64]['customer'] = 1;
$html = Runtime::block( wc_get_order( 64 ), false );
store_check( false !== strpos( $html, 'Pedido ñ uno' ) && false === strpos( $html, '<svg' ), 'B1: un código que no se puede dibujar se muestra como texto.' );
Codes::save_settings( array( 'type' => 'qr' ) );
store_test_order( 65, 'processing', array( '_barcode_text' => str_repeat( 'a', 300 ) ) );
store_check( false !== strpos( Runtime::block( wc_get_order( 65 ), false ), str_repeat( 'a', 300 ) ), 'B1: también uno que no cabe en el QR.' );
// B3 · La simulación no escribe: consultar por pedido sin código no lo crea.
store_test_order( 66, 'processing' );
$dry = Api::run( 'lookup', array( 'order_id' => 66, 'dry_run' => true ) );
store_check( true === $dry['dry_run'] && ! isset( $GLOBALS['store_db']['orders_meta'][66]['_barcode_text'] ), 'B3: lookup con dry_run no crea el código.' );
// B5 · El escáner dice la forma de pago.
$GLOBALS['store_db']['orders'][60]['payment'] = 'Pago contra entrega';
store_check( 'Pago contra entrega' === Codes::scan( 'COMPARTIDO23', 'lookup' )['order']['payment'], 'B5: el resumen del escáner trae la forma de pago.' );
store_done( 'Códigos QR por pedido' );
