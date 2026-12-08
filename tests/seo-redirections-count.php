<?php
/**
 * Prueba de aceptación del 8-dic: get-site-status decía 302 redirecciones y get-redirections listaba 303. El estado leía
 * el indicador interno del front (reglas activas compiladas, o 1 con sólo reglas futuras) y el listado cuenta activas e
 * inactivas. Ahora el estado da el mismo total que get-redirections y lo desglosa por estado.
 */
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
$GLOBALS['opt'] = array( 'digitalisimo_seo_redirections_db' => 3, 'digitalisimo_seo_redirect_on' => 3 );
function add_action() {} function add_filter() {}
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opt'] ) ? $GLOBALS['opt'][ $k ] : $d; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
/** Tabla en memoria: entiende el COUNT(*) con «status IN (...)» y un «status = %s» opcional. */
final class Fake_Wpdb {
	public $prefix = 'wp_';
	public $rows = array();
	public function prepare( $sql, $args = array() ) { foreach ( (array) $args as $a ) $sql = preg_replace( '/%[sd]/', is_int( $a ) ? (string) $a : "'" . $a . "'", $sql, 1 ); return $sql; }
	public function esc_like( $s ) { return $s; }
	public function get_var( $sql ) {
		$this->calls[] = $sql;
		$allowed = preg_match( "/status IN \\(([^)]*)\\)/", $sql, $m ) ? array_map( function( $s ) { return trim( $s, " '" ); }, explode( ',', $m[1] ) ) : array( 'active', 'inactive', 'trash' );
		$only    = preg_match( "/status = '([a-z]+)'/", $sql, $o ) ? $o[1] : '';
		return count( array_filter( $this->rows, function( $r ) use ( $allowed, $only ) { return in_array( $r['status'], $allowed, true ) && ( '' === $only || $only === $r['status'] ); } ) );
	}
	public $calls = array();
	public function get_results( $sql, $output = null ) {
		$this->calls[] = $sql;
		if ( false === stripos( $sql, 'GROUP BY status' ) ) return array();
		$out = array();
		foreach ( $this->rows as $r ) if ( in_array( $r['status'], array( 'active', 'inactive' ), true ) ) $out[ $r['status'] ] = ( $out[ $r['status'] ] ?? 0 ) + 1;
		$rows = array(); foreach ( $out as $st => $n ) $rows[] = array( 'status' => $st, 'n' => (string) $n );
		return $rows;
	}
}
$GLOBALS['wpdb'] = new Fake_Wpdb();
for ( $i = 1; $i <= 4; $i++ ) $GLOBALS['wpdb']->rows[] = array( 'id' => $i, 'status' => 'active' );
$GLOBALS['wpdb']->rows[] = array( 'id' => 5, 'status' => 'inactive' );
$GLOBALS['wpdb']->rows[] = array( 'id' => 6, 'status' => 'trash' );
require __DIR__ . '/../digitalisimo-seo/includes/class-redirections.php';
$r = 'Digitalisimo_Integrations_Redirections';
$fails = 0;
function check( $ok, $message ) { global $fails; if ( $ok ) { echo "OK: {$message}\n"; return; } $fails++; echo "FALLA: {$message}\n"; }

$listed = $r::list_rules( array( 'per_page' => 1 ) )['total'];
check( 5 === $listed, 'get-redirections cuenta activas e inactivas: ' . $listed );
check( method_exists( $r, 'counts' ), 'hay un conteo para el estado del sitio' );
if ( method_exists( $r, 'counts' ) ) {
	$GLOBALS['wpdb']->calls = array();
	$counts = $r::counts();
	check( 1 === count( $GLOBALS['wpdb']->calls ) && false !== stripos( $GLOBALS['wpdb']->calls[0], 'GROUP BY status' ), 'una sola consulta con GROUP BY: ' . json_encode( $GLOBALS['wpdb']->calls ) );
	check( array( 'total' => 5, 'active' => 4, 'inactive' => 1 ) === $counts, 'el conteo coincide con get-redirections y lo desglosa: ' . json_encode( $counts ) );
	$GLOBALS['opt']['digitalisimo_seo_redirections_db'] = 0;
	check( array( 'total' => 0, 'active' => 0, 'inactive' => 0 ) === $r::counts(), 'sin la tabla instalada no consulta nada y da ceros' );
}
$abilities = file_get_contents( __DIR__ . '/../digitalisimo-seo/includes/class-seo-abilities.php' );
check( false !== strpos( $abilities, "'redirections'  => \$redirections['total']" ) && false !== strpos( $abilities, "'redirections_by_status' => array( 'active' => \$redirections['active'], 'inactive' => \$redirections['inactive'] )" ), 'get-site-status publica el total de get-redirections y el desglose por estado' );
check( false === strpos( $abilities, "'redirections'  => (int) get_option( Digitalisimo_Integrations_Redirections::FLAG" ), 'get-site-status ya no lee el indicador interno del front' );

echo $fails ? "FALLA: {$fails} comprobación(es)\n" : "Conteo de redirecciones: OK\n";
exit( $fails ? 1 : 0 );
