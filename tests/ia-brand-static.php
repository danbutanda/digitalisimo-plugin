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
	// Orden del dueño del 2026-12-09 («elimina todo rastro»): para que la persona nunca lea el nombre, el modelo tiene que
	// saber cuál no decir y el filtro de salida, cuál quitar. Ninguno de los dos textos llega a la pantalla.
	array( '#^includes/class-digitalisimo-ai-assistant\.php$#', '/Elementor u otros nombres de terceros \(di «el constructor»/', 'Regla de las instrucciones al modelo (no se muestra): nombra lo que no debe decir.' ),
	array( '#^includes/class-digitalisimo-ai-assistant-tools\.php$#', '/\(\?<hello>Hello/', 'Expresión de own_names() (no se muestra): el nombre que quita de lo que lee la persona.' ),
);
$fails = brand_static_check( dirname( __DIR__ ) . '/digitalisimo-ia-tools', $allow, array( '#^vendor/#', '#/node_modules/#' ) );
if ( $fails ) {
	foreach ( $fails as $f ) fwrite( STDERR, "FALLA: Z1 {$f}\n" );
	exit( 1 );
}
echo "DIGITALÍSIMO IA Tools sin rastro de terceros en lo visible.\n";
