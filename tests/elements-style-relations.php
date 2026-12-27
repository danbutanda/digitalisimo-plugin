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
 *   5. sin el gancho del núcleo no se sustituye nada;
 *   6. los archivos CSS de las páginas invalidadas se borran, como en el núcleo (su `Atomic_Styles_Manager` y su
 *      `CSS_Files_Manager` reales, sobre un disco en memoria): una visita que estaba regenerando sus estilos mientras se
 *      guarda la cabecera (o se cambia una clase global) vuelve a escribir la opción que leyó antes, y aun así las demás
 *      páginas salen con la cabecera nueva; también al publicar dos veces seguidas;
 *   7. con el plugin Elementor original activo en 4.0.x o 4.1.x (sin relaciones entre documentos) o en 4.2.x (no
 *      regenera un archivo borrado de una página válida), con un núcleo al que le falta algo de lo que se usa, o de una
 *      línea sin comprobar, no se sustituye nada y no hay error fatal (un
 *      proceso PHP por caso, con `SR_NUCLEO`); la línea del núcleo incluido está entre las comprobadas;
 *   8. cien clases usadas en los mismos 23 000 documentos no apilan esos documentos cien veces;
 *  10. al disco no se le pregunta por archivos que nunca existieron; el archivo que una visita regeneró a medio borrado
 *      no se borra; con un núcleo sin comprobar queda una línea en el registro, una vez por versión;
 *  11. `Mcp\Css_Sync::refresh()` (el de verdad) borra los archivos del documento que el MCP cambió, después de
 *      invalidarlo: una página promovida con otra visita en curso sale con su CSS nuevo;
 *   9. un documento que cambió sin `Document::save()` (la promoción del autoguardado de `publish-document`) invalida las
 *      páginas que lo pintan en los dos contextos.
 * Uso: php tests/elements-style-relations.php
 */
namespace {
	ini_set( 'memory_limit', '1024M' );
	define( 'ABSPATH', __DIR__ );
	$GLOBALS['sr']        = array( 'options' => array(), 'reads' => 0, 'writes' => 0, 'users' => array(), 'preview' => false, 'cache' => array(), 'proc' => 'a', 'files' => array(), 'unlinks' => 0, 'header' => 'v1', 'core_ran' => 0, 'asks' => 0, 'mtimes' => array(), 'later' => 0, 'on_delete' => null, 'log' => array() );
	$sr_mode              = (string) getenv( 'SR_NUCLEO' ); // Proceso hijo: el caso de un núcleo que no es el comprobado.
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
	// Como WordPress: cada petición (`proc`) se queda en su caché de objetos con la opción que leyó, aunque otra la cambie.
	function get_option( $k, $d = false ) {
		$GLOBALS['sr']['reads']++;
		$p = $GLOBALS['sr']['proc'];
		if ( ! isset( $GLOBALS['sr']['cache'][ $p ][ $k ] ) ) {
			if ( ! isset( $GLOBALS['sr']['options'][ $k ] ) ) return $d;
			$GLOBALS['sr']['cache'][ $p ][ $k ] = $GLOBALS['sr']['options'][ $k ];
		}
		return unserialize( $GLOBALS['sr']['cache'][ $p ][ $k ] );
	}
	function update_option( $k, $v, $a = null ) { $old = get_option( $k ); if ( $old === $v ) return false; $GLOBALS['sr']['writes']++; $GLOBALS['sr']['options'][ $k ] = $GLOBALS['sr']['cache'][ $GLOBALS['sr']['proc'] ][ $k ] = serialize( $v ); return true; }
	function delete_option( $k ) { unset( $GLOBALS['sr']['options'][ $k ] ); foreach ( $GLOBALS['sr']['cache'] as &$c ) unset( $c[ $k ] ); return true; }
	/** Otra petición: empieza sin nada leído. */
	function sr_proc( $name ) { $GLOBALS['sr']['proc'] = $name; unset( $GLOBALS['sr']['cache'][ $name ] ); }
	function delete_post_meta( $id, $key ) { return true; }
	function get_post_status( $id ) { return 'draft'; }
	function wp_generate_password() { return bin2hex( random_bytes( 4 ) ); }
	function wp_mkdir_p( $dir ) { return true; }
	// El disco, en memoria (no es WP_Filesystem_Direct: el núcleo mueve el temporal con move()).
	class WP_Filesystem_Base {}
	class SR_Disk extends WP_Filesystem_Base {
		public function abspath() { return ABSPATH; }
		public function exists( $p ) { $GLOBALS['sr']['asks']++; return isset( $GLOBALS['sr']['files'][ $p ] ); }
		public function mtime( $p ) { return isset( $GLOBALS['sr']['files'][ $p ] ) ? ( $GLOBALS['sr']['mtimes'][ $p ] ?? time() - 100 ) : false; }
		public function size( $p ) { return strlen( $GLOBALS['sr']['files'][ $p ] ); }
		public function delete( $p ) {
			$GLOBALS['sr']['unlinks']++;
			if ( ! empty( $GLOBALS['sr']['on_delete'] ) ) { $cb = $GLOBALS['sr']['on_delete']; $GLOBALS['sr']['on_delete'] = null; $cb(); } // Otra petición, a medio borrado.
			unset( $GLOBALS['sr']['files'][ $p ], $GLOBALS['sr']['mtimes'][ $p ] );
			return true;
		}
		public function is_dir( $p ) { return true; }
		public function put_contents( $p, $c ) { $GLOBALS['sr']['files'][ $p ] = $c; $GLOBALS['sr']['mtimes'][ $p ] = time() + $GLOBALS['sr']['later']; return true; }
		public function move( $from, $to ) { $GLOBALS['sr']['files'][ $to ] = $GLOBALS['sr']['files'][ $from ]; $GLOBALS['sr']['mtimes'][ $to ] = $GLOBALS['sr']['mtimes'][ $from ]; unset( $GLOBALS['sr']['files'][ $from ], $GLOBALS['sr']['mtimes'][ $from ] ); return true; }
	}
	$GLOBALS['wp_filesystem'] = new SR_Disk();
}
namespace Digitalisimo\Elements\Front {
	/** El registro de errores de PHP, para la clase que se prueba. */
	function error_log( $message ) { $GLOBALS['sr']['log'][] = $message; return true; }
}
namespace Elementor {
	class Plugin { public static $instance; public $preview; public $kits_manager; }
	Plugin::$instance          = new Plugin();
	Plugin::$instance->preview = new class { public function is_editor_or_preview() { return $GLOBALS['sr']['preview']; } };
	Plugin::$instance->kits_manager = new class { public function is_kit( $id ) { return false; } };
	class Utils {}
}
namespace Elementor\Core\Files {
	class Base { public static function get_base_uploads_dir() { return '/up/'; } public static function get_base_uploads_url() { return 'http://sitio.test/up/'; } }
}
namespace Elementor\Modules\GlobalClasses {
	class Global_Classes_Repository { const CONTEXT_FRONTEND = 'frontend'; const CONTEXT_PREVIEW = 'preview'; }
	$real = preg_match( "/define\( 'ELEMENTOR_VERSION', '([^']+)' \)/", (string) file_get_contents( __DIR__ . '/../digitalisimo-elements/elementor/elementor.php' ), $m ) ? $m[1] : '';
	if ( in_array( $sr_mode, array( '4.0', '4.1', 'incompleto' ), true ) ) {
		// El plugin Elementor original, activo en una versión antigua (se le cede el paso): la forma de su código, no él.
		define( 'ELEMENTOR_VERSION', array( '4.0' => '4.0.9', '4.1' => '4.1.5', 'incompleto' => $real )[ $sr_mode ] );
		if ( '4.0' === $sr_mode ) {
			// 4.0.x: sin `Global_Classes_Relations`, sin relaciones entre documentos, y el gancho recibe un argumento.
			class Atomic_Global_Styles {
				const STYLES_KEY = 'global';
				public function register_hooks() { add_action( 'elementor/global_classes/update', fn( string $context ) => $this->invalidate_cache( $context ), 10, 1 ); }
				private function invalidate_cache( string $context ) { $GLOBALS['sr']['core_ran']++; }
			}
		} else {
			// 4.1.x: con `Global_Classes_Relations`, sin `RELATED_KEY` ni `RELATED_REVERSE_KEY` ni gancho al guardar.
			class Global_Classes_Relations { public function set_preview( bool $p = true ): self { return $this; } public function get_posts_by_style( string $id ): array { return $GLOBALS['sr']['users'][ $id ] ?? array(); } }
			class Atomic_Global_Styles {
				const STYLES_KEY = 'global';
				public function __construct( Global_Classes_Relations $relations ) {}
				public function register_hooks() { add_action( 'elementor/global_classes/update', fn( string $context, array $changes ) => $this->invalidate_cache_for_updated_classes( $context, $changes ), 10, 2 ); }
				private function invalidate_cache_for_updated_classes( string $context, array $changes ) { $GLOBALS['sr']['core_ran']++; }
			}
		}
	} else {
		// «4.2» y «sin-comprobar»: un núcleo con todo en su sitio (el incluido), pero de una línea que no está en VERIFIED.
		define( 'ELEMENTOR_VERSION', array( '4.2' => '4.2.4', 'sin-comprobar' => '9.9.0' )[ $sr_mode ] ?? $real );
		class Global_Classes_Relations { public function set_preview( bool $p = true ): self { return $this; } public function get_posts_by_style( string $id ): array { return $GLOBALS['sr']['users'][ $id ] ?? array(); } }
		$core = __DIR__ . '/../digitalisimo-elements/elementor/modules/';
		require $core . 'atomic-widgets/styles/cache-validity/cache-validity-item.php';
		require $core . 'atomic-widgets/styles/cache-validity/cache-validity.php';
		require $core . 'atomic-widgets/styles/style-file.php';
		require $core . 'atomic-widgets/styles/css-files-manager.php';
		require $core . 'atomic-widgets/styles/atomic-styles-manager.php';
		require $core . 'global-classes/atomic-global-styles.php';
	}
}
namespace {
	// 7. Un proceso por núcleo que no es el comprobado: no se sustituye nada, el núcleo hace lo suyo y no hay error fatal.
	if ( '' !== $sr_mode ) {
		$class = 'Elementor\\Modules\\GlobalClasses\\Atomic_Global_Styles';
		$ref   = new ReflectionClass( $class );
		$core  = $ref->getConstructor() ? new $class( new Elementor\Modules\GlobalClasses\Global_Classes_Relations() ) : new $class();
		$core->register_hooks();
		if ( in_array( $sr_mode, array( '4.2', 'sin-comprobar' ), true ) ) add_action( 'elementor/atomic-widgets/styles/clear', function() { $GLOBALS['sr']['core_ran']++; } );
		require __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-front/class-style-relations.php';
		\Digitalisimo\Elements\Front\Style_Relations::init();
		$GLOBALS['sr']['users']   = array( 'g-a' => array( 7 ) );
		$GLOBALS['sr']['options'] = array( 'elementor_atomic_cache_validity__global' => serialize( array( 'state' => false, 'children' => array( 7 => array( 'state' => false, 'children' => array( 'frontend' => array( 'state' => true ) ) ) ) ) ) );
		$error = '';
		try {
			do_action( 'elementor/global_classes/update', 'frontend', array( 'added' => array(), 'deleted' => array(), 'modified' => array( 'g-a' ), 'order' => false ) );
			do_action( 'elementor/document/after_save', new class { public function get_main_id() { return 7; } }, array() );
			\Digitalisimo\Elements\Front\Style_Relations::document_changed( 7 );
		} catch ( \Throwable $e ) {
			$error = get_class( $e ) . ': ' . $e->getMessage();
		}
		// Otra petición con la misma versión: no se vuelve a avisar.
		$again = new ReflectionProperty( 'Digitalisimo\\Elements\\Front\\Style_Relations', 'known' );
		if ( PHP_VERSION_ID < 80100 ) $again->setAccessible( true );
		$again->setValue( null, null );
		\Digitalisimo\Elements\Front\Style_Relations::document_changed( 7 );
		if ( \Digitalisimo\Elements\Front\Style_Relations::own_files( 7, array( 'global' ) ) ) $error .= 'archivos propios con un núcleo sin comprobar';
		$noted = ELEMENTOR_VERSION === get_option( 'digitalisimo_elements_style_relations_unverified' ) && false !== strpos( (string) ( $GLOBALS['sr']['log'][0] ?? '' ), 'Elementor ' . ELEMENTOR_VERSION ) ? count( $GLOBALS['sr']['log'] ) : 'no';
		$ours = 0;
		foreach ( $GLOBALS['wp_filter'] as $hook ) foreach ( $hook->callbacks[10] ?? array() as $item ) if ( is_array( $item['function'] ) && 'Digitalisimo\\Elements\\Front\\Style_Relations' === $item['function'][0] ) $ours++;
		echo "NUCLEO {$sr_mode}: sustituidos={$ours} nucleo=" . ( $GLOBALS['sr']['core_ran'] > 0 ? 'si' : 'no' ) . " error={$error} avisos={$noted}\n";
		exit( 0 );
	}
}
namespace {
	use Elementor\Modules\AtomicWidgets\Styles\Atomic_Styles_Manager;
	use Elementor\Modules\AtomicWidgets\Styles\CSS_Files_Manager;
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
		// Los archivos de cada hoja que «debe existir» (el punto de escritorio), y una petición nueva.
		$GLOBALS['sr']['files'] = array();
		foreach ( $local as $i => $node ) foreach ( array_keys( $node['children'] ) as $context ) $GLOBALS['sr']['files'][ "/up/css/global-{$i}-{$context}-desktop.css" ] = ".c{/* v1 */}";
		$GLOBALS['sr']['cache']   = array();
		$GLOBALS['sr']['unlinks'] = 0;
		$GLOBALS['sr']['mtimes']  = array();
	}
	function sr_hooks( $ours ) {
		$GLOBALS['wp_filter'] = array();
		( new Atomic_Styles_Manager() )->register_hooks(); // El de verdad: invalida y borra los archivos.
		( new Atomic_Global_Styles( new Global_Classes_Relations() ) )->register_hooks();
		if ( $ours ) {
			$r = new ReflectionClass( 'Digitalisimo\Elements\Front\Style_Relations' );
			foreach ( array( 'initialized' => false, 'core' => array(), 'known' => null ) as $k => $v ) $r->setStaticPropertyValue( $k, $v );
			\Digitalisimo\Elements\Front\Style_Relations::init();
		}
	}
	/** Corre un disparo y devuelve [opciones al final (sin orden), lecturas, escrituras, segundos, archivos que quedan, borrados]. */
	function sr_run( $ours, $n, $hook, ...$args ) {
		sr_site( $n );
		sr_hooks( $ours );
		$GLOBALS['sr']['reads'] = $GLOBALS['sr']['writes'] = $GLOBALS['sr']['asks'] = 0;
		$t = microtime( true );
		if ( is_callable( $hook ) ) $hook(); else do_action( $hook, ...$args );
		$s   = microtime( true ) - $t;
		$out = array_map( 'unserialize', $GLOBALS['sr']['options'] );
		$norm = function( &$x ) use ( &$norm ) { if ( ! is_array( $x ) ) return; foreach ( $x as &$v ) $norm( $v ); unset( $v ); if ( isset( $x['children'] ) && ! $x['children'] ) unset( $x['children'] ); ksort( $x ); };
		$norm( $out );
		$files = array_keys( $GLOBALS['sr']['files'] );
		sort( $files );
		return array( $out, $GLOBALS['sr']['reads'], $GLOBALS['sr']['writes'], $s, $files, $GLOBALS['sr']['unlinks'], $GLOBALS['sr']['asks'] );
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

	check( in_array( (string) preg_replace( '/^(\d+\.\d+)\..*$/', '$1', ELEMENTOR_VERSION ), \Digitalisimo\Elements\Front\Style_Relations::VERIFIED, true ), 'El núcleo incluido (' . ELEMENTOR_VERSION . ') es de una línea comprobada: al subirlo de línea hay que volver a comprobar y añadirla a VERIFIED' );
	check( ! in_array( '4.2', \Digitalisimo\Elements\Front\Style_Relations::VERIFIED, true ), 'La línea 4.2 no está entre las comprobadas: su núcleo no regenera el archivo borrado de una página válida' );
	$core = sr_run( false, 800, $save, new SR_Doc( 900001 ), array() );
	list( , $r, $w, , $left, $gone, $asks ) = sr_run( true, 800, $save, new SR_Doc( 900001 ), array() );
	check( $r <= 8 && $w <= 3, "Guardar la cabecera cuesta un número fijo de operaciones ({$r} lecturas y {$w} escrituras; antes {$r2} y {$w2})" );
	check( $left === $core[4] && 800 === $gone && ! in_array( '/up/css/global-10-frontend-desktop.css', $left, true ) && in_array( '/up/css/global-7-preview-desktop.css', $left, true ), "Los archivos CSS de las páginas invalidadas se borran, los mismos que borra el núcleo y uno por archivo ({$gone} borrados; quedan " . count( $left ) . ', los de la vista previa)' );
	check( 800 === $asks, "Al disco sólo se le pregunta por los archivos que existen: ni el nodo del contexto ni los puntos sin archivo ({$asks} consultas con 800 páginas; el núcleo, {$core[6]})" );
	foreach ( array( 900001 => 'la cabecera', 900002 => 'el pie', 900003 => 'una plantilla dentro de la cabecera', 10 => 'una página', 5 => 'un ciclo', 123456 => 'un documento nuevo' ) as $id => $what ) {
		foreach ( array( false, true ) as $preview ) {
			$GLOBALS['sr']['preview'] = $preview;
			$a = sr_run( false, 60, $save, new SR_Doc( $id ), array() );
			$b = sr_run( true, 60, $save, new SR_Doc( $id ), array() );
			check( $a[0] === $b[0] && $a[4] === $b[4], "Al guardar {$what}" . ( $preview ? ' (vista previa)' : '' ) . ' las opciones y los archivos quedan como los deja el núcleo' );
		}
	}
	$GLOBALS['sr']['preview'] = false;
	$GLOBALS['sr']['users']   = array( 'g-a' => array( 900001, 12 ), 'g-b' => array( 13 ) );
	$upd = 'elementor/global_classes/update';
	foreach ( array( 'una clase de la cabecera' => array( 'modified' => array( 'g-a' ) ), 'una clase de una página' => array( 'modified' => array( 'g-b' ) ), 'una clase borrada' => array( 'deleted' => array( 'g-x' ), 'affected_post_ids' => array( 7, 14 ) ), 'nada' => array(), 'el orden' => array( 'modified' => array( 'g-a' ), 'order' => true ) ) as $what => $changes ) {
		foreach ( array( 'frontend', 'preview' ) as $context ) {
			$a = sr_run( false, 60, $upd, $context, $changes );
			$b = sr_run( true, 60, $upd, $context, $changes );
			check( $a[0] === $b[0] && $a[4] === $b[4] && $b[1] <= 12, "Al cambiar {$what} ({$context}) las opciones y los archivos quedan como los deja el núcleo ({$b[1]} lecturas; el núcleo, {$a[1]})" );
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

	// 6. El cruce: una visita que estaba regenerando sus estilos vuelve a escribir la opción que leyó antes del guardado.
	$styles  = new Atomic_Global_Styles( new Global_Classes_Relations() );
	$persist = new ReflectionMethod( $styles, 'persist_relation_maps' );
	if ( PHP_VERSION_ID < 80100 ) $persist->setAccessible( true ); // Desde 8.1 no hace falta, y en 8.5 avisa.
	// Lo que hace `Atomic_Styles_Manager::enqueue_styles()` con una página, en dos tiempos: apuntar la cabecera y validar
	// la hoja; y escribir el archivo del punto de escritorio (devuelve lo que la página sirve).
	$begin = function( $id ) use ( $styles, $persist ) { $persist->invoke( $styles, array( 900 => array(), $id => array( 900 ) ), 'frontend' ); $v = new Cache_Validity(); if ( ! $v->is_valid( array( 'global', $id, 'frontend' ) ) ) $v->validate( array( 'global', $id, 'frontend' ), uniqid() ); };
	$end   = function( $id ) { $path = array( 'global', $id, 'frontend', 'desktop' ); $file = ( new CSS_Files_Manager( new Cache_Validity() ) )->get( implode( '-', $path ), 'all', function() { return ".menu{/* cabecera {$GLOBALS['sr']['header']} */}"; }, $path ); return $file ? $GLOBALS['sr']['files'][ $file->get_path() ] : '(nada)'; };
	$visit = function( $id, $times = 1 ) use ( $begin, $end ) { static $n = 0; $css = ''; for ( $i = 0; $i < $times; $i++ ) { sr_proc( 'visita' . ( ++$n ) ); $begin( $id ); $css = $end( $id ); } return $css; };
	$cross = function( $ours, callable $change, $twice = false ) use ( $begin, $end, $visit ) {
		$GLOBALS['sr']['options'] = $GLOBALS['sr']['files'] = $GLOBALS['sr']['cache'] = array();
		$GLOBALS['sr']['header']  = 'v1';
		$GLOBALS['sr']['users']   = array( 'g-menu' => array( 900 ) );
		sr_hooks( $ours );
		$visit( 1 ); $visit( 2 );
		if ( $twice ) { $GLOBALS['sr']['header'] = 'v2'; sr_proc( 'guardado1' ); $change(); $visit( 1 ); }
		sr_proc( 'lenta' ); $begin( 3 );                 // Una visita (o un robot) empieza a pintar la entrada 3…
		$GLOBALS['sr']['header'] = $twice ? 'v3' : 'v2';
		sr_proc( 'guardado' ); $change();                // …se publica la cabecera…
		$GLOBALS['sr']['proc'] = 'lenta'; $end( 3 );     // …y esa visita termina: escribe la opción que leyó antes.
		return array( $visit( 1, 3 ), $visit( 2, 3 ) );
	};
	$saved   = function() use ( $save ) { do_action( $save, new SR_Doc( 900 ), array() ); };
	$changed = function() use ( $upd ) { do_action( $upd, 'frontend', array( 'modified' => array( 'g-menu' ), 'order' => false ) ); };
	foreach ( array( 'se guarda la cabecera' => array( $saved, false, 'v2' ), 'se publica la cabecera dos veces seguidas' => array( $saved, true, 'v3' ), 'se cambia una clase global de la cabecera' => array( $changed, false, 'v2' ) ) as $what => $case ) {
		$want = array_fill( 0, 2, ".menu{/* cabecera {$case[2]} */}" );
		$a    = $cross( false, $case[0], $case[1] );
		$b    = $cross( true, $case[0], $case[1] );
		check( $want === $a && $want === $b, "Si una visita estaba regenerando sus estilos cuando {$what}, las demás páginas salen con la cabecera nueva, como en el núcleo: " . json_encode( $b ) );
	}
	// 6b. Una visita a medio borrado (borrar miles de archivos tarda): la página ya está inválida, así que regenera su
	// archivo y lo enlaza; el borrado no se lo lleva.
	$GLOBALS['sr']['options'] = $GLOBALS['sr']['files'] = $GLOBALS['sr']['cache'] = $GLOBALS['sr']['mtimes'] = array();
	$GLOBALS['sr']['header']  = 'v1';
	sr_hooks( true );
	$visit( 1 ); $visit( 2 ); $visit( 3 );
	foreach ( array_keys( $GLOBALS['sr']['files'] ) as $path ) $GLOBALS['sr']['mtimes'][ $path ] = time() - 100;
	$GLOBALS['sr']['header']    = 'v2';
	$GLOBALS['sr']['on_delete'] = function() use ( $visit ) { $GLOBALS['sr']['later'] = 2; $seen = $visit( 3 ); $GLOBALS['sr']['later'] = 0; $GLOBALS['sr']['seen'] = $seen; $GLOBALS['sr']['proc'] = 'guardado'; };
	sr_proc( 'guardado' );
	$saved();
	$after = $GLOBALS['sr']['files'];
	check( '.menu{/* cabecera v2 */}' === ( $GLOBALS['sr']['seen'] ?? '' ) && '.menu{/* cabecera v2 */}' === ( $after['/up/css/global-3-frontend-desktop.css'] ?? '(borrado)' ) && ! isset( $after['/up/css/global-1-frontend-desktop.css'], $after['/up/css/global-2-frontend-desktop.css'] ), 'El archivo que una visita regeneró a medio borrado no se borra (lo acaba de enlazar); los demás sí · ' . json_encode( array_keys( $after ) ) );
	check( '.menu{/* cabecera v2 */}' === $visit( 3 ) && '.menu{/* cabecera v2 */}' === $visit( 1 ), 'y las visitas siguientes salen con la cabecera nueva' );
	// 11. `Mcp\Css_Sync` real: una página que el MCP promueve con otra visita en curso. Sólo invalidada, la visita lenta
	// la dejaba otra vez «válida» con su archivo viejo; ahora sus archivos se borran después de invalidarla.
	require __DIR__ . '/../digitalisimo-elements/modules/digitalisimo-mcp/class-css-sync.php';
	$GLOBALS['sr']['options'] = $GLOBALS['sr']['files'] = $GLOBALS['sr']['cache'] = $GLOBALS['sr']['mtimes'] = array();
	$GLOBALS['sr']['header']  = 'v1';
	sr_hooks( true );
	$visit( 1 ); $visit( 2 );
	sr_proc( 'lenta' ); $begin( 3 );
	$GLOBALS['sr']['header'] = 'v2';
	sr_proc( 'mcp' ); \Digitalisimo\Elements\Mcp\Css_Sync::refresh( 1 );
	$gone = ! isset( $GLOBALS['sr']['files']['/up/css/global-1-frontend-desktop.css'] ) && isset( $GLOBALS['sr']['files']['/up/css/global-2-frontend-desktop.css'] );
	$GLOBALS['sr']['proc'] = 'lenta'; $end( 3 );
	$got = $visit( 1 );
	check( $gone && '.menu{/* cabecera v2 */}' === $got && '.menu{/* cabecera v1 */}' === $visit( 2 ), "Una página promovida por el MCP con otra visita en curso sale con su CSS nuevo (se borran sus archivos, sólo los suyos): {$got}" );
	check( array() === \Digitalisimo\Elements\Front\Style_Relations::own_files( 0, array( 'global' ) ) && array() === \Digitalisimo\Elements\Front\Style_Relations::own_files( 77, array( 'global', 'local' ) ), 'Un documento sin estilos generados no tiene archivos que borrar' );
	check( array() === $GLOBALS['sr']['log'] && false === get_option( 'digitalisimo_elements_style_relations_unverified' ), 'Con el núcleo comprobado no se avisa de nada en el registro' );
	sr_proc( 'a' );

	// 9. Un documento que cambió sin Document::save() (publish-document promueve el autoguardado): las páginas que lo
	// pintan quedan invalidadas en los dos contextos, como si el núcleo lo hubiera guardado en cada uno.
	// La vista previa de las páginas 7 y 14 también pinta la cabecera (el sitio de prueba sólo trae la relación pública).
	$seen  = function() { $k = SR_P . 'global_related-reverse'; $t = unserialize( $GLOBALS['sr']['options'][ $k ] ); $t['children'][900001]['children']['preview'] = array( 'state' => true, 'meta' => array( 7, 14 ) ); $GLOBALS['sr']['options'][ $k ] = serialize( $t ); };
	$twice = function() use ( $save, $seen ) { $seen(); foreach ( array( false, true ) as $preview ) { $GLOBALS['sr']['preview'] = $preview; do_action( $save, new SR_Doc( 900001 ), array() ); } $GLOBALS['sr']['preview'] = false; };
	$a     = sr_run( false, 60, $twice );
	$b     = sr_run( true, 60, function() use ( $seen ) { $seen(); \Digitalisimo\Elements\Front\Style_Relations::document_changed( 900001 ); } );
	check( $a[0] === $b[0] && $a[4] === $b[4] && ! in_array( '/up/css/global-7-preview-desktop.css', $b[4], true ) && ! in_array( '/up/css/global-10-frontend-desktop.css', $b[4], true ) && in_array( '/up/css/global-21-preview-desktop.css', $b[4], true ) && $b[1] <= 16, "Un documento cambiado sin guardado (la promoción del autoguardado) invalida las páginas que lo pintan en los dos contextos, como dos guardados del núcleo ({$b[1]} lecturas)" );
	$b = sr_run( true, 60, function() { \Digitalisimo\Elements\Front\Style_Relations::document_changed( 0 ); } );
	check( 0 === $b[2] && 0 === $b[5], 'Sin documento no se toca nada' );

	// 8. Cien clases usadas en los mismos 23 000 documentos: el conjunto va por clave, no apila 2,3 millones de ID.
	$GLOBALS['sr']['users'] = array();
	for ( $i = 0, $many = array(); $i < 100; $i++ ) { $many[] = "g-$i"; $GLOBALS['sr']['users'][ "g-$i" ] = range( 1, 23000 ); }
	sr_site( 60 ); sr_hooks( true );
	gc_collect_cycles();
	if ( function_exists( 'memory_reset_peak_usage' ) ) memory_reset_peak_usage();
	$base = memory_get_usage();
	do_action( $upd, 'frontend', array( 'modified' => $many, 'order' => false ) );
	$mb = round( ( memory_get_peak_usage() - $base ) / 1048576, 1 );
	check( ! function_exists( 'memory_reset_peak_usage' ) || $mb < 16, "Cambiar 100 clases usadas en los mismos 23 000 documentos sube la memoria {$mb} MB (apilándolos, más de 200)" );
	$GLOBALS['sr']['users'] = array();

	// 7. Con otro núcleo (el plugin Elementor original en 4.0.x o 4.1.x, uno incompleto o de una línea sin comprobar).
	// Cada caso en su proceso (las clases del núcleo no se pueden definir dos veces). Con php-wasm, `PHP_BINARY` es un
	// envoltorio de shell que no pasa los argumentos: se llama a lo que envuelve.
	$php  = escapeshellarg( PHP_BINARY );
	$wrap = (string) @file_get_contents( PHP_BINARY, false, null, 0, 600 );
	if ( 0 === strpos( $wrap, "#!/bin/sh\n" ) && false !== strpos( $wrap, 'php-wasm' ) ) $php = trim( substr( $wrap, 10 ) );
	foreach ( array( '4.0' => 'Elementor 4.0.x (sin Global_Classes_Relations)', '4.1' => 'Elementor 4.1.x (sin relaciones entre documentos)', '4.2' => 'Elementor 4.2.x (con todo en su sitio, pero un archivo borrado no se regenera: se queda con su núcleo)', 'incompleto' => 'un núcleo de esta versión al que le faltan las constantes', 'sin-comprobar' => 'un núcleo de una línea sin comprobar' ) as $mode => $what ) {
		$out = (string) shell_exec( 'SR_NUCLEO=' . escapeshellarg( $mode ) . ' ' . $php . ' ' . escapeshellarg( __FILE__ ) . ' 2>&1' );
		$out = preg_match( '/^NUCLEO .*$/m', $out, $m ) ? trim( $m[0] ) : trim( substr( $out, 0, 300 ) ); // Sin los avisos de PHP.
		check( "NUCLEO {$mode}: sustituidos=0 nucleo=si error= avisos=1" === $out, "Con {$what} no se sustituye nada, el núcleo hace lo suyo, no hay error fatal y queda dicho en el registro una sola vez por versión · {$out}" );
	}
	if ( $fails ) { echo "Guardar una parte del sitio: {$fails} fallas.\n"; exit( 1 ); }
	echo "Guardar una parte del sitio: un solo paso, con el resultado del núcleo.\n";
}
