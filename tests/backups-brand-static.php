<?php
/**
 * DIGITALÍSIMO Backups · cero rastro (pedido del dueño del 2026-12-03, puntos 1 y 2 del plan):
 *   Z1  ningún texto visible del PHP nombra un sistema de respaldos ajeno fuera de la lista justificada
 *       (tests/lib/brand-static.php): sus nombres sólo salen en pantallas y mensajes que existen con un respaldo suyo;
 *   Z2  las rutas REST de los importadores (`/backuply`, `/updraft`, `/webuzo` y las que cuelgan de ellas) no salen en
 *       el índice público /wp-json/ (`show_in_index` en false);
 *   Z3  «Herramientas» arma el título de «Importar» sólo con los sistemas detectados, y «Subir un respaldo» no nombra
 *       ninguno (lo comprueba pintando la pantalla tests/backups-simple-screen.php, T15).
 * Con el código anterior fallan Z1 a Z3.
 */
define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/lib/brand-static.php';
$fails = array();
function zcheck( $ok, $what ) { if ( ! $ok ) $GLOBALS['fails'][] = $what; }
$root = dirname( __DIR__ ) . '/digitalisimo-backups';

// Z1 · textos visibles.
$allow = array(
	array( '#^includes/import/#', null, 'Importadores con datos: sus tarjetas, avisos y errores sólo existen con un respaldo de ese sistema en el sitio, en el almacén o subido.' ),
	array( '#^includes/class-backups-cli\.php$#', null, 'Ayuda de WP-CLI (sólo por SSH, para el administrador del servidor): los subcomandos de cada importador.' ),
	array( '#^includes/class-backups-rest\.php$#', null, 'Descripciones de los parámetros de las rutas de los importadores, que ya no salen en el índice /wp-json/ (Z2).' ),
	array( '#^includes/class-backups-notify\.php$#', "/^' \(UpdraftPlus\)'$/", 'Aviso por correo de una importación de UpdraftPlus: sólo existe con un conjunto suyo.' ),
	array( '#^includes/class-backups\.php$#', '/Los conjuntos de UpdraftPlus ya no se restauran directamente/', 'Sólo al intentar restaurar directamente un conjunto de UpdraftPlus del sitio.' ),
	array( '#^includes/restore/class-restore-parts\.php$#', '/un respaldo de UpdraftPlus se restaura entero/', 'Sólo al pedir por partes un respaldo importado de UpdraftPlus o de Backuply.' ),
	array( '#^includes/trait-backups-upload-service\.php$#', '/(pieza de UpdraftPlus|respaldo de Backuply|\.tar\.gz de Backuply)/', 'Mensajes de una subida que ya se reconoció como respaldo de ese sistema.' ),
	array( '#^includes/trait-backups-screen\.php$#', "/^'(Backuply|UpdraftPlus|Webuzo)'$/", 'Nombres para el título de «Importar»: sólo entran los sistemas con respaldos detectados (tests/backups-simple-screen.php, T15).' ),
	array( '#^includes/trait-backups-uploaded-list\.php$#', "/^'UpdraftPlus'$/", 'Origen de un respaldo importado de UpdraftPlus en la lista (sólo existe con uno).' ),
	array( '#^includes/restore/class-restore-compat\.php$#', '/Si es Apache o LiteSpeed/', 'Nombra el servidor web del hosting (Apache o LiteSpeed), no un plugin de referencia.' ),
);
foreach ( brand_static_check( $root, $allow, array( '#^includes/lib/#', '#^vendor/#' ) ) as $f ) $fails[] = 'Z1 ' . $f;

// Z2 · rutas de los importadores fuera del índice.
$rest  = (string) file_get_contents( $root . '/includes/class-backups-rest.php' );
$lines = preg_grep( "#register_rest_route\( self::NAMESPACE_V1, '/(backuply|updraft|webuzo)#", explode( "\n", $rest ) );
zcheck( count( $lines ) >= 12, 'Z2 faltan rutas de los importadores (' . count( $lines ) . ').' );
// WordPress decide show_in_index por endpoint (tests/lib/rest-index.php): cada endpoint del importador va con $hidden().
foreach ( $lines as $line ) zcheck( false !== strpos( $line, 'array( $hidden(' ) && false === strpos( $line, '$route(' ), 'Z2 una ruta del importador sale en el índice /wp-json/: ' . trim( substr( $line, 0, 110 ) ) );
zcheck( false !== strpos( $rest, 'return array( \'show_in_index\' => false ) + $route( $methods, $callback, $args );' ), 'Z2 $hidden() no pone show_in_index en el endpoint.' );

// Z3 · «Importar» y «Subir un respaldo».
$screen = (string) file_get_contents( $root . '/includes/trait-backups-screen.php' );
zcheck( false === strpos( $screen, "'Importar de Backuply, UpdraftPlus o Webuzo'" ) && false !== strpos( $screen, "'Importar de otro sistema de respaldos'" ), 'Z3 «Importar» nombra los tres sistemas aunque no haya respaldos suyos.' );
zcheck( false === strpos( $screen, '.tar.gz de Backuply o de una cuenta de Webuzo, o las piezas de UpdraftPlus' ), 'Z3 «Subir un respaldo» nombra los tres sistemas.' );

if ( $fails ) {
	foreach ( $fails as $f ) fwrite( STDERR, "FALLA: {$f}\n" );
	exit( 1 );
}
echo "DIGITALÍSIMO Backups sin rastro de terceros en lo visible (Z1 a Z3).\n";
