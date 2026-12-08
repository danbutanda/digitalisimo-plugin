<?php
/**
 * Prueba de aceptación del 8-dic: el registro de 404 tenía «/-/-/-/-/-/-/-/-/-/-/» con miles de visitas y procedencia
 * wp-login.php. Es nuestro: el acceso oculto (SEO y Tools) cambia la petición a wp-login.php por esa ruta para que
 * WordPress responda un 404 real, y el monitor anotaba la ruta cambiada en lugar de descartarla, como ya descarta
 * wp-login.php. Son intentos de bots contra el acceso original; no son enlaces rotos.
 */
define( 'ABSPATH', __DIR__ );
$GLOBALS['options'] = array( 'seo_404_retention' => 30, 'seo_404_limit' => 1000 );
function add_action() {}
function get_option( $key, $default = false ) { return 'digitalisimo_seo_404_db' === $key ? 1 : $default; }
function absint( $value ) { return abs( (int) $value ); }
if ( ! defined( 'DAY_IN_SECONDS' ) ) define( 'DAY_IN_SECONDS', 86400 );
class Digitalisimo_Integrations_SEO_Resolver { public static function option( $key, $default = null ) { return $GLOBALS['options'][ $key ] ?? $default; } }
class Fake_DB { public $prefix = 'wp_'; public $queries = array(); public function prepare( $sql, ...$args ) { foreach ( $args as $a ) $sql = preg_replace( '/%[sd]/', is_int( $a ) ? (string) $a : "'" . $a . "'", $sql, 1 ); return $sql; } public function query( $sql ) { $this->queries[] = $sql; return 0; } public function get_var( $sql ) { return null; } public function get_col( $sql ) { return array(); } }
$GLOBALS['wpdb'] = new Fake_DB();
require __DIR__ . '/../digitalisimo-seo/includes/class-404-monitor.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-hide-login.php';
require __DIR__ . '/../digitalisimo-tools/modules/site-options/class-hide-login.php';
$m = 'Digitalisimo_Integrations_404_Monitor';
$fails = 0;
function check( $ok, $message ) { global $fails; if ( $ok ) { echo "OK: {$message}\n"; return; } $fails++; echo "FALLA: {$message}\n"; }

$placeholder = '/' . str_repeat( '-/', 10 );
check( '' === $m::loggable( $placeholder, '', 0 ), 'la ruta interna del acceso oculto no se anota como 404' );
check( '' === $m::loggable( $placeholder . '?x=1', '', 0 ), 'ni con parámetros' );
check( '' === $m::loggable( '/wp-login.php?redirect_to=x', '', 0 ), 'wp-login.php sigue sin anotarse' );
check( '/-/-/otra/' === $m::loggable( '/-/-/otra/', '', 0 ), 'una URL real con guiones sí se anota' );
check( defined( 'Digitalisimo_Integrations_Hide_Login::BLOCKED_URI' ) && $placeholder === Digitalisimo_Integrations_Hide_Login::BLOCKED_URI, 'el acceso oculto de SEO usa la ruta que el monitor descarta' );
check( defined( 'Digitalisimo\\Tools\\Hide_Login::BLOCKED_URI' ) && $placeholder === constant( 'Digitalisimo\\Tools\\Hide_Login::BLOCKED_URI' ), 'el de Tools usa la misma ruta' );
$source = file_get_contents( __DIR__ . '/../digitalisimo-seo/includes/class-hide-login.php' ) . file_get_contents( __DIR__ . '/../digitalisimo-tools/modules/site-options/class-hide-login.php' );
check( 2 === substr_count( $source, "\$_SERVER['REQUEST_URI'] = self::BLOCKED_URI;" ), 'los dos accesos ocultos cambian la petición por esa constante' );

// Revisión: lo que una versión anterior dejó en el búfer tampoco entra al volcarlo.
$buffer = json_encode( array( 'u' => $placeholder, 'r' => 'http://cliente.test/wp-login.php', 'a' => 'bot', 't' => 1765000000 ) ) . "\n" . json_encode( array( 'u' => '/pagina-rota/', 'r' => '', 'a' => '', 't' => 1765000001 ) ) . "\n" . json_encode( array( 'u' => '/wp-login.php?x=1', 't' => 1765000002 ) ) . "\n";
$rows   = $m::aggregate( $buffer );
check( array( '/pagina-rota/' ) === array_values( array_column( $rows, 'uri' ) ), 'el volcado del búfer descarta la ruta del acceso oculto y wp-login.php: ' . json_encode( array_column( $rows, 'uri' ) ) );

// La fila que ya está en el registro se quita en la limpieza diaria.
$m::cleanup();
check( (bool) preg_grep( '#DELETE FROM wp_digitalisimo_404_log WHERE uri = \'/-/-/-/-/-/-/-/-/-/-/\'#', $GLOBALS['wpdb']->queries ), 'la limpieza quita la fila heredada: ' . implode( ' | ', $GLOBALS['wpdb']->queries ) );

echo $fails ? "FALLA: {$fails} comprobación(es)\n" : "404 del acceso oculto: OK\n";
exit( $fails ? 1 : 0 );
