<?php
/**
 * Producción, 24-dic: en un sitio con unas 23 000 entradas, guardar la cabecera (update-page-settings del MCP, o publicar
 * desde el editor) moría con «Maximum execution time of 30 seconds exceeded» en is_serialized() o en WP_Hook, y guardar
 * una página no. El núcleo apunta la cabecera como «incrustada» en cada página visitada y, al guardarla, invalida los
 * estilos de cada una por separado: varias lecturas y escrituras de opciones enteras que crecen con el sitio.
 *
 * Con el código REAL del núcleo (`Atomic_Global_Styles`, `Cache_Validity`) y opciones que se serializan y deserializan en
 * cada lectura, como en WordPress:
 *   1. guardar la cabecera cuesta en el núcleo operaciones por página; con nuestro reemplazo, un número fijo;
 *   2. las opciones quedan exactamente como las deja el núcleo (cabecera, página, plantilla anidada, ciclo, vista previa);
 *   3. lo mismo al cambiar una clase global; si cambió el orden, lo sigue haciendo el núcleo;
 *   4. con 23 000 páginas visitadas el guardado tarda segundos contados;
 *   5. sin el gancho del núcleo no se sustituye nada.
 * Uso: php tests/elements-style-relations.php
 */
namespace {
	ini_set( 'memory_limit', '1024M' );
	define( 'ABSPATH', __DIR__ );
	$GLOBALS['sr']        = array( 'options' => array(), 'reads' => 0, 'writes' => 0, 'users' => array(), 'preview' => false );
	$GLOBALS['wp_filter'] = array();
	$GLOBALS['sr_hook']   = array();
	class WP_Hook { public $callbacks = array(); }
	function add_action( $hook, $cb, $priority = 10, $args = 1 ) {
		if ( ! isset( $GLOBALS['wp_filter'][ $hook ] ) ) $GLOBALS['wp_filter'][ $hook ] = new WP_Hook();
		$id = is_array( $cb ) ? ( is_object( $cb[0] ) ? spl_object_hash( $cb[0] ) : $cb[0] ) . '::' . $cb[1] : ( is_object( $cb ) ? spl_object_hash( $cb ) : $cb );
		$GLOBALS['wp_filter'][ $hook ]->callbacks[ $priority ][ $id ] = array( 'function' => $cb, 'accepted_args' => $args );
	}
	function add_filter( $hook, $cb, $priority = 10, $args = 1 ) { add_action( $hook, $cb, $priority, $args ); }
	function remove_action( $hook, $cb, $priority = 10 ) { unset( $GLOBALS['wp_filter'][ $hook ]->callbacks[ $priority ][ spl_object_hash( $cb ) ] ); return true; }
	function current_filter() { return end( $GLOBALS['sr_hook'] ); }
	function do_action( $hook, ...$args ) { // Como WP_Hook: las prioridades siguientes ven los cambios de las anteriores.
		if ( ! isset( $GLOBALS['wp_filter'][ $hook ] ) ) return;
		$GLOBALS['sr_hook'][] = $hook;
		$done = array();
		while ( true ) {
			$left = array_diff( array_keys( $GLOBALS['wp_filter'][ $hook ]->callbacks ), $done );
			if ( ! $left ) break;
			$done[] = $priority = min( $left );
			foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks[ $priority ] as $item ) call_user_func_array( $item['function'], array_slice( $args, 0, $item['accepted_args'] ) );
		}
		array_pop( $GLOBALS['sr_hook'] );
	}
	function get_option( $k, $d = false ) { $GLOBALS['sr']['reads']++; return isset( $GLOBALS['sr']['options'][ $k ] ) ? unserialize( $GLOBALS['sr']['options'][ $k ] ) : $d; }
	function update_option( $k, $v, $a = null ) { $old = get_option( $k ); if ( $old === $v ) return false; $GLOBALS['sr']['writes']++; $GLOBALS['sr']['options'][ $k ] = serialize( $v ); return true; }
	function delete_option( $k ) { unset( $GLOBALS['sr']['options'][ $k ] ); return true; }
}
namespace Elementor {
	class Plugin { public static $instance; public $preview; public $kits_manager; }
	Plugin::$instance          = new Plugin();
	Plugin::$instance->preview = new class { public function is_editor_or_preview() { return $GLOBALS['sr']['preview']; } };
	Plugin::$instance->kits_manager = new class { public function is_kit( $id ) { return false; } };
	class Utils {}
}
namespace Elementor\Modules\AtomicWidgets\Styles { class Atomic_Styles_Manager {} }
namespace Elementor\Modules\GlobalClasses {
	class Global_Classes_Repository { const CONTEXT_FRONTEND = 'frontend'; const CONTEXT_PREVIEW = 'preview'; }
	class Global_Classes_Relations { public function set_preview( bool $p = true ): self { return $this; } public function get_posts_by_style( string $id ): array { return $GLOBALS['sr']['users'][ $id ] ?? array(); } }
	$core = __DIR__ . '/../digitalisimo-elements/elementor/modules/';
	require $core . 'atomic-widgets/styles/cache-validity/cache-validity-item.php';
	require $core . 'atomic-widgets/styles/cache-validity/cache-validity.php';
	require $core . 'global-classes/atomic-global-styles.php';
}
namespace {
	use Elementor\Modules\AtomicWidgets\Styles\CacheValidity\Cache_Validity;
	use Elementor\Modules\GlobalClasses\Atomic_Global_Styles;
	use Elementor\Modules\GlobalClasses\Global_Classes_Relations;

	$fails = 0;
	function check( $ok, $m ) { global $fails; echo ( $ok ? 'OK: ' : 'FALLA: ' ) . $m . "\n"; if ( ! $ok ) $fails++; }
	class SR_Doc { private $id; public function __construct( $id ) { $this->id = $id; } public function get_main_id() { return $this->id; } }
	const SR_P = 'elementor_atomic_cache_validity__';

	/** El sitio: páginas 1…$n visitadas, todas con la cabecera 900001 y el pie 900002; la cabecera incrusta 900003. */
	function sr_site( $n ) {
		$local = $rel = $rev = array();
		$leaf  = function( $v ) { return array( 'state' => true, 'children' => array( 'desktop' => array( 'state' => true, 'meta' => array( 'should_exist' => true ) ), 'mobile' => array( 'state' => true, 'meta' => array( 'should_exist' => false ) ) ), 'meta' => $v ); };
		foreach ( range( 1, $n ) as $i ) {
			$local[ $i ] = array( 'state' => false, 'children' => array( 'frontend' => $leaf( "v$i" ) ) );
			if ( 0 === $i % 7 ) $local[ $i ]['children']['preview'] = $leaf( "p$i" );
			$rel[ $i ] = array( 'state' => false, 'children' => array( 'frontend' => array( 'state' => true, 'meta' => array( 900001, 900003, 900002 ) ) ) );
		}
		foreach ( array( 900001, 900002, 900003 ) as $t ) $rel[ $t ] = array( 'state' => false, 'children' => array( 'frontend' => array( 'state' => true, 'meta' => 900001 === $t ? array( 900003 ) : array() ) ) );
		$node = function( $list ) { return array( 'state' => false, 'children' => array( 'frontend' => array( 'state' => true, 'meta' => $list ) ) ); };
		$rev  = array( 900001 => $node( range( 1, $n ) ), 900002 => $node( range( 1, $n ) ), 900003 => $node( array_merge( range( 1, $n ), array( 900001 ) ) ), 5 => $node( array( 6 ) ), 6 => $node( array( 5 ) ) ); // 5 y 6: un ciclo.
		$GLOBALS['sr']['options'] = array( SR_P . 'global' => serialize( array( 'state' => false, 'children' => $local ) ), SR_P . 'global_related' => serialize( array( 'state' => false, 'children' => $rel ) ), SR_P . 'global_related-reverse' => serialize( array( 'state' => false, 'children' => $rev ) ) );
	}
	function sr_hooks( $ours ) {
		$GLOBALS['wp_filter'] = array();
		( new Atomic_Global_Styles( new Global_Classes_Relations() ) )->register_hooks();
		add_action( 'elementor/atomic-widgets/styles/clear', function( $path ) { ( new Cache_Validity() )->invalidate( $path ); } ); // Atomic_Styles_Manager, sin borrar archivos.
		if ( $ours ) {
			$r = new ReflectionClass( 'Digitalisimo\Elements\Front\Style_Relations' );
			foreach ( array( 'initialized' => false, 'core' => array() ) as $k => $v ) $r->setStaticPropertyValue( $k, $v );
			\Digitalisimo\Elements\Front\Style_Relations::init();
		}
	}
	/** Corre un disparo y devuelve [opciones al final (sin orden), lecturas, escrituras, segundos]. */
	function sr_run( $ours, $n, $hook, ...$args ) {
		sr_site( $n );
		sr_hooks( $ours );
		$GLOBALS['sr']['reads'] = $GLOBALS['sr']['writes'] = 0;
		$t = microtime( true );
		do_action( $hook, ...$args );
		$s   = microtime( true ) - $t;
		$out = array_map( 'unserialize', $GLOBALS['sr']['options'] );
		$norm = function( &$x ) use ( &$norm ) { if ( ! is_array( $x ) ) return; foreach ( $x as &$v ) $norm( $v ); unset( $v ); if ( isset( $x['children'] ) && ! $x['children'] ) unset( $x['children'] ); ksort( $x ); };
		$norm( $out );
		return array( $out, $GLOBALS['sr']['reads'], $GLOBALS['sr']['writes'], $s );
	}
	$save = 'elementor/document/after_save';
	list( , $r1, $w1, $s1 ) = sr_run( false, 200, $save, new SR_Doc( 900001 ), array() );
	list( , $r2, $w2, $s2 ) = sr_run( false, 800, $save, new SR_Doc( 900001 ), array() );
	list( , $rp, $wp ) = sr_run( false, 800, $save, new SR_Doc( 10 ), array() );
	printf( "   Núcleo, guardar la cabecera: 200 páginas, %d lecturas, %d escrituras, %.2f s; 800 páginas, %d lecturas, %d escrituras, %.2f s. Guardar una página: %d y %d\n", $r1, $w1, $s1, $r2, $w2, $s2, $rp, $wp );
	check( $r2 > 3.5 * $r1 && $wp < 5, 'En el núcleo el costo de guardar la cabecera crece con las páginas visitadas, y el de una página no: es la causa' );

	$file = __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-front/class-style-relations.php';
	if ( ! is_file( $file ) ) { check( false, "Guardar la cabecera cuesta un número fijo de operaciones (hoy {$r2} lecturas y {$w2} escrituras con 800 páginas)" ); exit( 1 ); }
	require $file;

	list( , $r, $w ) = sr_run( true, 800, $save, new SR_Doc( 900001 ), array() );
	check( $r <= 8 && $w <= 3, "Guardar la cabecera cuesta un número fijo de operaciones ({$r} lecturas y {$w} escrituras; antes {$r2} y {$w2})" );
	foreach ( array( 900001 => 'la cabecera', 900002 => 'el pie', 900003 => 'una plantilla dentro de la cabecera', 10 => 'una página', 5 => 'un ciclo', 123456 => 'un documento nuevo' ) as $id => $what ) {
		foreach ( array( false, true ) as $preview ) {
			$GLOBALS['sr']['preview'] = $preview;
			$a = sr_run( false, 60, $save, new SR_Doc( $id ), array() );
			$b = sr_run( true, 60, $save, new SR_Doc( $id ), array() );
			check( $a[0] === $b[0], "Al guardar {$what}" . ( $preview ? ' (vista previa)' : '' ) . ' las opciones quedan como las deja el núcleo' );
		}
	}
	$GLOBALS['sr']['preview'] = false;
	$GLOBALS['sr']['users']   = array( 'g-a' => array( 900001, 12 ), 'g-b' => array( 13 ) );
	$upd = 'elementor/global_classes/update';
	foreach ( array( 'una clase de la cabecera' => array( 'modified' => array( 'g-a' ) ), 'una clase de una página' => array( 'modified' => array( 'g-b' ) ), 'una clase borrada' => array( 'deleted' => array( 'g-x' ), 'affected_post_ids' => array( 7, 14 ) ), 'nada' => array(), 'el orden' => array( 'modified' => array( 'g-a' ), 'order' => true ) ) as $what => $changes ) {
		foreach ( array( 'frontend', 'preview' ) as $context ) {
			$a = sr_run( false, 60, $upd, $context, $changes );
			$b = sr_run( true, 60, $upd, $context, $changes );
			check( $a[0] === $b[0] && $b[1] <= 12, "Al cambiar {$what} ({$context}) las opciones quedan como las deja el núcleo ({$b[1]} lecturas; el núcleo, {$a[1]})" );
		}
	}
	list( , $r, $w, $s ) = sr_run( true, 23000, $save, new SR_Doc( 900001 ), array() );
	printf( "   Nuestro reemplazo, guardar la cabecera con 23 000 páginas: %d lecturas, %d escrituras, %.2f s\n", $r, $w, $s );
	check( $s < 10 && $r <= 8, 'Con 23 000 páginas visitadas el guardado de la cabecera cabe de sobra en el tiempo de una petición' );
	// Dos guardados en la misma petición no lo sustituyen dos veces; sin el gancho del núcleo no se toca nada.
	sr_site( 60 ); sr_hooks( true );
	do_action( $save, new SR_Doc( 900001 ), array() ); do_action( $save, new SR_Doc( 900002 ), array() );
	check( 1 === count( $GLOBALS['wp_filter'][ $save ]->callbacks[10] ), 'Dos guardados en una petición: un solo gancho' );
	$GLOBALS['wp_filter'] = array(); $seen = 0;
	add_action( $save, function() use ( &$seen ) { $seen++; } );
	$c = new ReflectionClass( 'Digitalisimo\Elements\Front\Style_Relations' );
	$c->setStaticPropertyValue( 'initialized', false ); $c->setStaticPropertyValue( 'core', array() );
	\Digitalisimo\Elements\Front\Style_Relations::init();
	do_action( $save, new SR_Doc( 900001 ), array() );
	check( 1 === $seen && 1 === count( $GLOBALS['wp_filter'][ $save ]->callbacks[10] ), 'Sin el gancho del núcleo, los de otros siguen y no se añade nada' );
	if ( $fails ) { echo "Guardar una parte del sitio: {$fails} fallas.\n"; exit( 1 ); }
	echo "Guardar una parte del sitio: un solo paso, con el resultado del núcleo.\n";
}
