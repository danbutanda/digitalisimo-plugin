<?php
/**
 * IA Tools · releer un ajuste no toca los demás (Digitalisimo_AI_Change_Tool::reread(); revisión del 2026-12-29). Con una
 * caché compartida (Redis, Memcached) WordPress guarda juntos los ajustes de carga automática: volver a guardar la copia
 * de esta petición regresaba a su valor de antes lo que otra acababa de cambiar. Sin WordPress, con una caché de mentira
 * que separa lo compartido de lo que esta petición ya leyó, y get_option()/update_option() como los del núcleo:
 *   K1  otra petición cambia un ajuste; ésta relee el suyo y escribe: el otro se queda como lo dejaron;
 *   K2  lo releído sale de la base aunque la caché tenga otra cosa;
 *   K3  un ajuste que se creía inexistente y otra petición creó, se ve;
 *   K4  igual con una caché que no hace caso de `$force`.
 * Uso: php tests/ia-assistant-ajustes-cache.php
 */
define( 'ABSPATH', __DIR__ . '/' );
$checks = 0;
function check( $ok, $message ) { global $checks; if ( ! $ok ) { echo "FALLA: $message\n"; if ( ! getenv( 'DIGI_SEGUIR' ) ) exit( 1 ); return; } $checks++; }
$DB = $SHARED = $LOCAL = array();
$OBEYS = true;
function wp_cache_get( $k, $g = '', $force = false ) { global $SHARED, $LOCAL, $OBEYS; $c = "$g|$k"; if ( ! ( $force && $OBEYS ) && array_key_exists( $c, $LOCAL ) ) return $LOCAL[ $c ]; if ( ! array_key_exists( $c, $SHARED ) ) return false; return $LOCAL[ $c ] = unserialize( $SHARED[ $c ] ); }
function wp_cache_set( $k, $v, $g = '', $t = 0 ) { global $SHARED, $LOCAL; $LOCAL[ "$g|$k" ] = $v; $SHARED[ "$g|$k" ] = serialize( $v ); return true; }
function wp_cache_delete( $k, $g = '' ) { global $SHARED, $LOCAL; unset( $SHARED[ "$g|$k" ], $LOCAL[ "$g|$k" ] ); return true; }
function wp_load_alloptions( $force = false ) { global $DB; $all = wp_cache_get( 'alloptions', 'options', $force ); if ( ! is_array( $all ) ) { $all = array(); foreach ( $DB as $k => $row ) if ( $row[1] ) $all[ $k ] = $row[0]; wp_cache_set( 'alloptions', $all, 'options' ); } return $all; }
function get_option( $o, $default = false ) {
	global $DB;
	$all = wp_load_alloptions();
	if ( isset( $all[ $o ] ) ) return unserialize( $all[ $o ] );
	$v = wp_cache_get( $o, 'options' );
	if ( false !== $v ) return unserialize( $v );
	$not = wp_cache_get( 'notoptions', 'options' ); $not = is_array( $not ) ? $not : array();
	if ( isset( $not[ $o ] ) ) return $default;
	if ( isset( $DB[ $o ] ) ) { wp_cache_set( $o, $DB[ $o ][0], 'options' ); return unserialize( $DB[ $o ][0] ); }
	$not[ $o ] = true; wp_cache_set( 'notoptions', $not, 'options' );
	return $default;
}
function update_option( $o, $v, $autoload = null ) {
	global $DB;
	$auto = isset( $DB[ $o ] ) ? $DB[ $o ][1] : false !== $autoload;
	$DB[ $o ] = array( serialize( $v ), $auto );
	if ( $auto ) { $all = wp_load_alloptions( true ); $all[ $o ] = serialize( $v ); wp_cache_set( 'alloptions', $all, 'options' ); } else wp_cache_set( $o, serialize( $v ), 'options' );
	$not = wp_cache_get( 'notoptions', 'options', true );
	if ( isset( $not[ $o ] ) ) { unset( $not[ $o ] ); wp_cache_set( 'notoptions', $not, 'options' ); }
	return true;
}
/** Lo que hace otra petición, con su propia copia de la caché. */
function otra( callable $f ) { global $LOCAL; $mine = $LOCAL; $LOCAL = array(); $f(); $LOCAL = $mine; }
/** Lo que ve una petición nueva. */
function nueva( $o ) { $v = null; otra( function () use ( $o, &$v ) { $v = get_option( $o ); } ); return $v; }

require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-change-tool.php';
$T = 'Digitalisimo_AI_Change_Tool';
foreach ( array( true, false ) as $OBEYS ) {
	$como   = $OBEYS ? '' : ' (caché que no relee aunque se le pida)';
	$LOCAL  = $SHARED = array();
	$DB     = array( 'lema' => array( serialize( 'Lema de antes' ), true ), 'bloques' => array( serialize( array( 'a' ) ), true ) );
	get_option( 'lema' );
	get_option( 'recien_creado' );
	otra( function () { update_option( 'lema', 'Lema nuevo' ); update_option( 'bloques', array( 'a', 'b' ) ); update_option( 'recien_creado', 'sí', false ); } );
	$T::reread( 'bloques' );
	check( 'Lema nuevo' === nueva( 'lema' ), 'K1: releer un ajuste no regresa otro a su valor de antes' . $como . ': ' . nueva( 'lema' ) );
	check( array( 'a', 'b' ) === get_option( 'bloques' ), 'K2: lo releído es lo que hay en la base' . $como );
	if ( $OBEYS ) { update_option( 'bloques', array( 'a', 'b', 'c' ) ); check( 'Lema nuevo' === nueva( 'lema' ) && array( 'a', 'b', 'c' ) === nueva( 'bloques' ), 'K1: ni al escribir después' . $como ); }
	$T::reread( 'recien_creado' );
	check( 'sí' === get_option( 'recien_creado' ), 'K3: lo que se creía inexistente se vuelve a buscar' . $como );
	check( 'Lema nuevo' === nueva( 'lema' ), 'K4: al final, el otro ajuste sigue bien' . $como );
}
echo "OK ia-assistant-ajustes-cache: {$checks} comprobaciones\n";
