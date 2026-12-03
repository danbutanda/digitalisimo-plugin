<?php
/**
 * DIGITALÍSIMO IA Tools · cero rastro (pedido del dueño del 2026-12-03, punto 2 del plan): ningún texto visible del PHP
 * (pantallas, avisos, descripciones de las herramientas MCP) nombra un plugin de referencia fuera de la lista
 * justificada (tests/lib/brand-static.php). Con el código anterior falla: la descripción de «Leer el texto de una
 * página» nombraba los widgets del constructor por su marca.
 */
define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/lib/brand-static.php';
$allow = array(
	array( '#^includes/class-digitalisimo-update-source\.php$#', '/X-LiteSpeed-Cache-Control/', 'Cabecera HTTP para la caché del servidor, no un texto visible (copia idéntica del actualizador privado).' ),
);
$fails = brand_static_check( dirname( __DIR__ ) . '/digitalisimo-ia-tools', $allow, array( '#^vendor/#', '#/node_modules/#' ) );
if ( $fails ) {
	foreach ( $fails as $f ) fwrite( STDERR, "FALLA: Z1 {$f}\n" );
	exit( 1 );
}
echo "DIGITALÍSIMO IA Tools sin rastro de terceros en lo visible.\n";
