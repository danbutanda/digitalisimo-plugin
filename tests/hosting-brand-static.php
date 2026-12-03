<?php
/**
 * DIGITALÍSIMO Hosting · cero rastro (pedido del dueño del 2026-12-03, puntos 2 y 3 del plan):
 *   Z1  ningún texto visible del PHP nombra un plugin de referencia fuera de la lista justificada (tests/lib/brand-static.php);
 *   Z2  el buscador de dominios reconoce el formulario del constructor también con el nombre de la marca propia de
 *       Elements (`.dg-form`, docs/MARCA_PROPIA.md D-2), para cuando se encienda.
 * Con el código anterior falla Z2.
 */
define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/lib/brand-static.php';
$root  = dirname( __DIR__ ) . '/digitalisimo-hosting';
$allow = array(
	array( '#^includes/class-digitalisimo-update-source\.php$#', '/X-LiteSpeed-Cache-Control/', 'Cabecera HTTP para la caché del servidor, no un texto visible (copia idéntica del actualizador privado).' ),
);
$fails = array();
foreach ( brand_static_check( $root, $allow, array( '#^vendor/#', '#/node_modules/#' ) ) as $f ) $fails[] = 'Z1 ' . $f;
$js = (string) file_get_contents( $root . '/assets/domain-form.js' );
if ( ! preg_match( "/matches\(form, '[^']*\.elementor-form, \.dg-form[^']*'\)/", $js ) ) $fails[] = 'Z2 assets/domain-form.js no reconoce .dg-form junto a .elementor-form.';
if ( $fails ) {
	foreach ( $fails as $f ) fwrite( STDERR, "FALLA: {$f}\n" );
	exit( 1 );
}
echo "DIGITALÍSIMO Hosting sin rastro de terceros en lo visible y listo para la marca propia (Z1 y Z2).\n";
