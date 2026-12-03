<?php
/**
 * DIGITALÍSIMO Elements · cero rastro (pedido del dueño del 2026-12-03, punto 1 del plan), sin tocar elementor/:
 *   Z1  la cabecera `Plugin URI` de Elements y la del instalador apuntan a https://digitalisimo.mx/ (no al repositorio);
 *   Z2  los webhooks de los formularios atómicos salen con un agente propio, sin el nombre del constructor;
 *   Z3  `http_request_args` cambia el agente de las peticiones del núcleo que lo nombran (el exportador de plantillas
 *       descarga los medios con «Elementor Template Exporter») y deja los demás como están, también uno que sólo
 *       contiene la palabra (la dirección de un sitio en el agente de WordPress);
 *   Z4  la pantalla «Elements» remite a la licencia que de verdad trae el paquete (license.txt.php en el ZIP).
 * Con el código anterior fallan Z1 a Z4.
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'DIGITALISIMO_ELEMENTS_VERSION', '9.9.9.9' );
$fails = array();
function zcheck( $ok, $what ) { if ( ! $ok ) $GLOBALS['fails'][] = $what; }
$root = dirname( __DIR__ );

foreach ( array( 'digitalisimo-elements/pro-elements.php', 'digitalisimo-elements-installer/digitalisimo-elements-installer.php' ) as $file ) {
	$head = substr( (string) file_get_contents( $root . '/' . $file ), 0, 1200 );
	zcheck( (bool) preg_match( '#^ \* Plugin URI: https://digitalisimo\.mx/\s*$#m', $head ), "Z1 {$file}: Plugin URI no es https://digitalisimo.mx/." );
}

$webhook = (string) file_get_contents( $root . '/digitalisimo-elements/modules/atomic-form/actions/webhook-action.php' );
zcheck( (bool) preg_match( "/'User-Agent' => 'DIGITALISIMO Elements Formularios\/'/", $webhook ) && false === stripos( $webhook, "'Elementor Pro Atomic Forms/'" ), 'Z2 el webhook de los formularios atómicos no lleva el agente propio.' );

require $root . '/digitalisimo-elements/digitalisimo-vendor-free.php';
$source = (string) file_get_contents( $root . '/digitalisimo-elements/digitalisimo-vendor-free.php' );
zcheck( false !== strpos( $source, "add_filter( 'http_request_args', array( __CLASS__, 'user_agent' ), 99, 2 );" ), 'Z3 vendor-free no filtra http_request_args.' );
if ( method_exists( 'Digitalisimo_Elements_Vendor_Free', 'user_agent' ) ) {
	$out = Digitalisimo_Elements_Vendor_Free::user_agent( array( 'timeout' => 30, 'user-agent' => 'Elementor Template Exporter' ), 'https://otro.test/a.jpg' );
	zcheck( 'DIGITALISIMO Elements/9.9.9.9' === $out['user-agent'] && 30 === $out['timeout'], 'Z3 el exportador de plantillas sigue con su agente: ' . json_encode( $out ) );
	$out = Digitalisimo_Elements_Vendor_Free::user_agent( array( 'headers' => array( 'User-Agent' => 'Elementor/3.0', 'Accept' => 'x' ) ) );
	zcheck( 'DIGITALISIMO Elements/9.9.9.9' === $out['headers']['User-Agent'] && 'x' === $out['headers']['Accept'], 'Z3 un User-Agent del núcleo en las cabeceras sigue igual.' );
	$wp = array( 'user-agent' => 'WordPress/6.9; https://sitio.test' );
	zcheck( $wp === Digitalisimo_Elements_Vendor_Free::user_agent( $wp ), 'Z3 se cambió el agente de WordPress.' );
	// Sólo el agente del motor: el de WordPress lleva la dirección del sitio, que puede contener la palabra.
	$wp = array( 'user-agent' => 'WordPress/6.9; https://elementor-fans.test', 'headers' => array( 'User-Agent' => 'MiPlugin/1.0 (compatible con Elementor)' ) );
	zcheck( $wp === Digitalisimo_Elements_Vendor_Free::user_agent( $wp ), 'Z3 se cambió un agente que no es del motor por contener la palabra: ' . json_encode( Digitalisimo_Elements_Vendor_Free::user_agent( $wp ) ) );
	zcheck( 'x' === Digitalisimo_Elements_Vendor_Free::user_agent( 'x' ), 'Z3 un valor que no es array no pasa tal cual.' );
} else {
	zcheck( false, 'Z3 falta Digitalisimo_Elements_Vendor_Free::user_agent().' );
}

$brand = (string) file_get_contents( $root . '/digitalisimo-elements/digitalisimo-brand.php' );
zcheck( false !== strpos( $brand, "'license.txt' : 'license.txt.php'" ), 'Z4 la pantalla «Elements» remite a license.txt aunque el paquete traiga license.txt.php.' );

if ( $fails ) {
	foreach ( $fails as $f ) fwrite( STDERR, "FALLA: {$f}\n" );
	exit( 1 );
}
echo "DIGITALÍSIMO Elements: cabeceras, agentes HTTP y licencia sin rastro (Z1 a Z4).\n";
