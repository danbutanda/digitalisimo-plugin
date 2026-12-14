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

	moved_rmdir( dirname( $root ) );
	$code = (string) file_get_contents( __DIR__ . '/../digitalisimo-elements/digitalisimo-core.php' );
	check_moved( 1 === preg_match( "/add_filter\\(\\s*'upgrader_pre_install',\\s*array\\(\\s*__CLASS__,\\s*'guard_moved_core'\\s*\\)/", $code ) && 1 === preg_match( "/add_action\\(\\s*'upgrader_process_complete',\\s*array\\(\\s*__CLASS__,\\s*'guard_moved_core'\\s*\\),\\s*1\\s*\\)/", $code ), 'La reserva se registra al empezar a instalar un paquete y antes de los avisos de fin de actualización del núcleo (prioridad 1 < 10).' );
	echo "DIGITALÍSIMO Elements: el núcleo sigue cargando clases tras cambiar de carpeta a mitad de una actualización.\n";
}
