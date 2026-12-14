<?php
/**
 * Pasar de un paquete de Elements al otro (núcleo en `elementor/` ↔ versión B con el núcleo en `motor/`) cambia la carpeta
 * del plugin a mitad de la petición de actualización. El código ya cargado busca sus clases en la carpeta anterior y el
 * núcleo pide una al terminar (`Files\Manager::clear_cache()` → `Assets`): sin la reserva de
 * Digitalisimo_Elements_Core::guard_moved_core(), «Class … not found» y error crítico. Aquí se arma un plugin de juguete
 * con el cargador real del núcleo, se cambia la carpeta y se piden clases del mapa y de la regla de nombres.
 */
namespace {
	define( 'ABSPATH', __DIR__ );
	define( 'DIGITALISIMO_ELEMENTS_CORE', 'prueba' );
	function check_moved( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( $message ); } }
	function add_filter() {}
	function add_action() {}
	function moved_write( $file, $code ) {
		if ( ! is_dir( dirname( $file ) ) ) {
			mkdir( dirname( $file ), 0777, true );
		}
		file_put_contents( $file, $code );
	}
	function moved_rmdir( $dir ) {
		foreach ( array_diff( scandir( $dir ), array( '.', '..' ) ) as $item ) {
			is_dir( "$dir/$item" ) ? moved_rmdir( "$dir/$item" ) : unlink( "$dir/$item" );
		}
		rmdir( $dir );
	}
	require __DIR__ . '/../digitalisimo-elements/digitalisimo-core.php';
	$core = 'Digitalisimo_Elements_Core';

	$root = sys_get_temp_dir() . '/digi-moved-' . getmypid() . '/digitalisimo-elements/';
	moved_write( $root . 'pro-elements.php', "<?php\n" );
	foreach ( array( 'elementor', 'motor' ) as $folder ) {
		moved_write( $root . $folder . '/elementor.php', "<?php\n" );
		// Una clase por la regla de nombres (la que falló de verdad) y otra por el mapa del cargador del núcleo.
		moved_write( $root . $folder . '/core/base/elements-iteration-actions/assets.php', "<?php\nnamespace Elementor\\Core\\Base\\Elements_Iteration_Actions;\nclass Assets { const ASSETS_META_KEY = '_elementor_page_assets'; const FOLDER = '$folder'; }\n" );
		// El cargador del núcleo arma su mapa con Controls_Manager (ya cargado en una petición real).
		moved_write( $root . $folder . '/includes/managers/controls.php', "<?php\nnamespace Elementor;\nclass Controls_Manager { const FOLDER = '$folder'; static function get_controls_names() { return array(); } static function get_groups_names() { return array(); } }\n" );
		moved_write( $root . $folder . '/includes/controls/base-units.php', "<?php\nnamespace Elementor;\nclass Control_Base_Units { const FOLDER = '$folder'; }\n" );
		moved_write( $root . $folder . '/includes/fonts.php', "<?php\nnamespace Elementor;\nclass Fonts { const FOLDER = '$folder'; }\n" );
		// Lo que el núcleo incluye por su ruta (widgets_manager, elements_manager) y lo que el cargador de Jetpack de vendor/
		// requiere sin comprobar.
		moved_write( $root . $folder . '/includes/base/widget-base.php', "<?php\nreturn '$folder';\n" );
		moved_write( $root . $folder . '/vendor/jetpack-autoloader/class-x.php', "<?php\nreturn '$folder';\n" );
	}
	define( 'ELEMENTOR_PATH', $root . 'elementor/' );
	require __DIR__ . '/../digitalisimo-elements/elementor/includes/autoloader.php';
	\Elementor\Autoloader::run();
	require ELEMENTOR_PATH . 'includes/managers/controls.php'; // En una petición real ya está cargada antes que el mapa.

	check_moved( $root . 'motor/' === $core::sibling_core_dir( $root . 'elementor/' ) && $root . 'elementor/' === $core::sibling_core_dir( $root . 'motor/' ), 'La otra carpeta del núcleo es motor/ ↔ elementor/ dentro de Elements.' );
	check_moved( '' === $core::sibling_core_dir( dirname( $root ) . '/elementor/' ) && '' === $core::sibling_core_dir( $root . 'otra/' ), 'Fuera de Elements (el plugin Elementor) u otra carpeta no hay otra carpeta del núcleo.' );

	check_moved( method_exists( $core, 'guard_moved_core' ) && true === $core::guard_moved_core( true ), 'guard_moved_core() existe y, como filtro de upgrader_pre_install, devuelve lo que recibe.' );

	// Antes del cambio de carpeta manda el cargador del núcleo, con su carpeta.
	check_moved( 'elementor' === \Elementor\Controls_Manager::FOLDER && 'elementor' === \Elementor\Fonts::FOLDER, 'Con el núcleo en su carpeta, las clases salen de ella (la reserva no se mete).' );

	// WordPress cambia el paquete: la carpeta que conoce el código cargado desaparece y aparece la otra.
	moved_rmdir( $root . 'elementor' );
	check_moved( class_exists( '\\Elementor\\Core\\Base\\Elements_Iteration_Actions\\Assets' ) && 'motor' === \Elementor\Core\Base\Elements_Iteration_Actions\Assets::FOLDER, 'Tras cambiar la carpeta, la clase que pide clear_cache() (regla de nombres) sale de la otra.' );
	check_moved( class_exists( '\\Elementor\\Control_Base_Units' ) && 'motor' === \Elementor\Control_Base_Units::FOLDER, 'Tras cambiar la carpeta, una clase del mapa del núcleo (otro nombre de archivo) sale de la otra.' );
	check_moved( ! class_exists( '\\Elementor\\No_Existe' ) && ! class_exists( '\\Otro\\Assets' ), 'Una clase que no está en ninguna carpeta, o de otro espacio de nombres, no se inventa.' );

	// Las inclusiones por ruta (ELEMENTOR_PATH . '…') y el vendor/ no pasan por el cargador: cuando el paquete nuevo ya está
	// (upgrader_post_install), la carpeta anterior vuelve como enlace a la nueva hasta el final de la petición.
	check_moved( true === $core::guard_moved_core( true ) && is_link( rtrim( ELEMENTOR_PATH, '/' ) ) && 'motor' === readlink( rtrim( ELEMENTOR_PATH, '/' ) ), 'En upgrader_post_install, la carpeta anterior del núcleo vuelve como enlace relativo a la nueva.' );
	check_moved( 'motor' === ( require ELEMENTOR_PATH . 'includes/base/widget-base.php' ) && 'motor' === ( require ELEMENTOR_PATH . 'vendor/jetpack-autoloader/class-x.php' ), 'Con el enlace, lo que el núcleo y vendor/ incluyen por su ruta antigua sale de la carpeta nueva.' );
	$core::unbridge_moved_core();
	check_moved( ! file_exists( rtrim( ELEMENTOR_PATH, '/' ) ) && ! is_link( rtrim( ELEMENTOR_PATH, '/' ) ) && is_file( $root . 'motor/elementor.php' ), 'Al terminar la petición el enlace se quita y la carpeta nueva queda intacta.' );
	// Un enlace que quedó de una actualización cortada: uno reciente es de otra petición en curso y se deja; uno viejo se
	// quita al cargar; la carpeta real nunca se toca.
	symlink( 'motor', $root . 'elementor' );
	check_moved( array() === $core::stale_bridge( rtrim( $root, '/' ) ) && is_link( $root . 'elementor' ), 'Un enlace reciente (una actualización en curso en otra petición) no se quita.' );
	check_moved( array( 'elementor' ) === $core::stale_bridge( rtrim( $root, '/' ), 0 ) && ! is_link( $root . 'elementor' ) && is_dir( $root . 'motor' ), 'Un enlace viejo se quita; la carpeta real queda.' );

	moved_rmdir( dirname( $root ) );
	$code = (string) file_get_contents( __DIR__ . '/../digitalisimo-elements/digitalisimo-core.php' );
	check_moved( 1 === preg_match( "/add_filter\\(\\s*'upgrader_pre_install',\\s*array\\(\\s*__CLASS__,\\s*'guard_moved_core'\\s*\\)/", $code ) && 1 === preg_match( "/add_filter\\(\\s*'upgrader_post_install',\\s*array\\(\\s*__CLASS__,\\s*'guard_moved_core'\\s*\\),\\s*1\\s*\\)/", $code ) && 1 === preg_match( "/add_action\\(\\s*'upgrader_process_complete',\\s*array\\(\\s*__CLASS__,\\s*'guard_moved_core'\\s*\\),\\s*1\\s*\\)/", $code ), 'La reserva se registra al empezar a instalar un paquete y antes de los avisos de fin de actualización del núcleo (prioridad 1 < 10).' );
	echo "DIGITALÍSIMO Elements: el núcleo sigue cargando clases tras cambiar de carpeta a mitad de una actualización.\n";
}
