<?php
/**
 * Tema DIGITALÍSIMO · cero rastro (pedido del dueño del 2026-12-03, puntos 2 y 3 del plan):
 *   Z1  ningún texto visible del PHP nombra un tema o plugin de referencia fuera de la lista justificada
 *       (tests/lib/brand-static.php);
 *   Z2  base.css acepta el nombre de la marca propia de Elements (`dg-page-N` en el body, docs/MARCA_PROPIA.md D-2):
 *       con la marca encendida, una página del constructor no se trata como una sin constructor;
 *   Z3  con la marca propia en vigor, las hojas de paridad que nombran al constructor se imprimen en línea (la capa del
 *       front renombra los bloques <style>; sus archivos siguen siendo los originales) y la regla en línea de la
 *       cabecera generada lleva también su nombre propio. El comportamiento lo cubre tests/theme-structure.php.
 * Con el código anterior fallan Z2 y Z3.
 */
define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/lib/brand-static.php';
$root  = dirname( __DIR__ ) . '/digitalisimo-theme';
$fails = array();
$allow = array(
	array( '#^inc/child\.php$#', '/de Hello/', 'Diagnóstico de un tema hijo del tema de referencia que usa sus constantes o funciones: sólo existe con ese hijo en el sitio.' ),
	array( '#^inc/switch\.php$#', '/(variante de Hello|Hello\+ está activo)/', 'Notas del cambio de tema cuando el tema anterior era el de referencia o su plugin está activo: sólo existen con ellos en el sitio.' ),
);
foreach ( brand_static_check( $root, $allow ) as $f ) $fails[] = 'Z1 ' . $f;
$base = (string) file_get_contents( $root . '/assets/css/base.css' );
if ( false === strpos( $base, 'body:not([class*="elementor-page-"]):not([class*="dg-page-"]) .site-main' ) || false === strpos( $base, 'body:is([class*="elementor-page-"],[class*="dg-page-"]) .page-header .entry-title' ) ) $fails[] = 'Z2 base.css no acepta dg-page-N junto a elementor-page-N.';
$assets = (string) file_get_contents( $root . '/inc/assets.php' );
if ( false === strpos( $assets, 'function digitalisimo_theme_marca()' ) || false === strpos( $assets, 'function digitalisimo_theme_sheet(' ) ) $fails[] = 'Z3 inc/assets.php no sabe si la marca propia está en vigor ni imprime en línea las hojas de paridad.';
if ( false === strpos( $assets, '.dg-location-header:has(>.dynamic-header)+.dg{' ) ) $fails[] = 'Z3 la regla en línea de la cabecera generada no lleva el nombre propio.';
if ( $fails ) {
	foreach ( $fails as $f ) fwrite( STDERR, "FALLA: {$f}\n" );
	exit( 1 );
}
echo "Tema DIGITALÍSIMO sin rastro de terceros en lo visible y listo para la marca propia (Z1 a Z3).\n";
