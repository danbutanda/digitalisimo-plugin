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
	function moved_copy( $from, $to ) {
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $from, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $f ) {
			$dest = $to . substr( (string) $f, strlen( $from ) );
			if ( is_link( (string) $f ) ) {
				symlink( readlink( (string) $f ), $dest );
			} elseif ( $f->isDir() ) {
				@mkdir( $dest, 0777, true );
			} else {
				@mkdir( dirname( $dest ), 0777, true );
				@link( (string) $f, $dest ) || copy( (string) $f, $dest );
			}
		}
	}
	$GLOBALS['fs_method'] = 'direct';
	$GLOBALS['site_t']    = array();
	$GLOBALS['admin']     = true;
	function get_filesystem_method( $args = array(), $context = '' ) { return $GLOBALS['fs_method']; }
	function get_site_transient( $k ) { return $GLOBALS['site_t'][ $k ] ?? false; }
	function set_site_transient( $k, $v, $t = 0 ) { $GLOBALS['site_t'][ $k ] = $v; return true; }
	function is_admin() { return $GLOBALS['admin']; }
	function posix_geteuid_safe() { return function_exists( 'posix_geteuid' ) ? posix_geteuid() : -1; }
	/** WP_Filesystem_Direct::dirlist() y delete() de WordPress 7.2 (wp-admin/includes/class-wp-filesystem-direct.php), lo que usan. */
	function wp_fs_dirlist( $path ) {
		$path = rtrim( $path, '/' ) . '/';
		$dir  = @dir( $path );
		if ( ! $dir ) {
			return false;
		}
		$ret = array();
		while ( false !== ( $entry = $dir->read() ) ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			$ret[ $entry ] = array( 'type' => is_dir( $path . $entry ) ? 'd' : ( is_file( $path . $entry ) ? 'f' : 'l' ) );
		}
		$dir->close();
		return $ret;
	}
	function wp_fs_delete( $file, $recursive = false, $type = false ) {
		if ( empty( $file ) ) {
			return false;
		}
		if ( 'f' === $type || is_file( $file ) ) {
			return @unlink( $file );
		}
		if ( ! $recursive && is_dir( $file ) ) {
			return @rmdir( $file );
		}
		$file     = rtrim( $file, '/' ) . '/';
		$filelist = wp_fs_dirlist( $file );
		$retval   = true;
		if ( is_array( $filelist ) ) {
			foreach ( $filelist as $filename => $fileinfo ) {
				if ( ! wp_fs_delete( $file . $filename, $recursive, $fileinfo['type'] ) ) {
					$retval = false;
				}
			}
		}
		if ( file_exists( $file ) && ! @rmdir( $file ) ) {
			$retval = false;
		}
		return $retval;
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
	// (upgrader_post_install), la carpeta anterior vuelve como puente (carpeta real de enlaces duros) hasta el final de la
	// petición. Nunca un enlace simbólico: WordPress puede borrar la carpeta del plugin en esta misma petición.
	$old = rtrim( ELEMENTOR_PATH, '/' );
	check_moved( true === $core::guard_moved_core( true ) && is_dir( $old ) && ! is_link( $old ) && is_file( $old . '/.digitalisimo-puente' ), 'En upgrader_post_install, la carpeta anterior del núcleo vuelve como carpeta real marcada como puente (no un enlace simbólico).' );
	check_moved( 'motor' === ( require ELEMENTOR_PATH . 'includes/base/widget-base.php' ) && 'motor' === ( require ELEMENTOR_PATH . 'vendor/jetpack-autoloader/class-x.php' ), 'Con el puente, lo que el núcleo y vendor/ incluyen por su ruta antigua sale de la carpeta nueva.' );
	check_moved( $root . 'motor/' === $core::core_folder( rtrim( $root, '/' ) ), 'Con el puente puesto, la carpeta del núcleo sigue siendo la real (motor/), no el puente.' );

	// La vuelta atrás de WordPress con el puente puesto (actualización automática y la petición al propio sitio fallando:
	// WP_Automatic_Updater → restore_temp_backup() → $wp_filesystem->delete( carpeta del plugin, true )): tiene que poder
	// borrar la carpeta entera, sin vaciar la nueva por un enlace y quedarse a medias.
	$copy = dirname( $root ) . '/copia-plugin/';
	moved_copy( $root, $copy );
	check_moved( wp_fs_delete( rtrim( $copy, '/' ), true ) && ! file_exists( $copy ), 'WP_Filesystem_Direct::delete() (WordPress 7.2) borra la carpeta del plugin con el puente puesto, de una vez y sin errores: la vuelta atrás puede reponer la versión anterior.' );
	check_moved( is_file( $root . 'motor/elementor.php' ) && 'motor' === ( require $root . 'motor/includes/base/widget-base.php' ), 'Borrar el puente no toca los archivos de la carpeta nueva (enlaces duros).' );
	// Lo que pasaba con el enlace simbólico de antes (la revisión lo encontró): la misma vuelta atrás entra por el enlace,
	// vacía la carpeta nueva, no puede quitar el enlace y devuelve false (WordPress no repone la versión anterior).
	$sym = dirname( $root ) . '/con-enlace/';
	moved_write( $sym . 'pro-elements.php', "<?php\n" );
	moved_write( $sym . 'motor/elementor.php', "<?php\n" );
	symlink( 'motor', $sym . 'elementor' );
	check_moved( false === wp_fs_delete( rtrim( $sym, '/' ), true ) && ! file_exists( $sym . 'motor/elementor.php' ), 'Con un enlace simbólico en su lugar, esa vuelta atrás falla y deja la carpeta nueva vacía (por eso el puente es de enlaces duros).' );
	@unlink( $sym . 'elementor' );
	moved_rmdir( rtrim( $sym, '/' ) );
	$core::unbridge_moved_core();
	check_moved( ! file_exists( $old ) && is_file( $root . 'motor/elementor.php' ) && is_file( $root . 'motor/includes/base/widget-base.php' ), 'Al terminar la petición el puente se quita y la carpeta nueva queda intacta.' );
	// Si la vuelta atrás repuso la versión anterior (con su elementor/ real), al terminar no se toca: no tiene la marca.
	moved_write( $root . 'elementor/elementor.php', "<?php\n" );
	check_moved( false === $core::remove_bridge( $root . 'elementor' ) && is_file( $root . 'elementor/elementor.php' ), 'Una carpeta del núcleo de verdad (sin la marca del puente) nunca se borra como puente.' );
	moved_rmdir( $root . 'elementor' );

	// Un puente que quedó de una actualización cortada: uno reciente puede ser de otra petición en curso y se deja (seis
	// horas); uno viejo se quita al cargar; la carpeta real nunca se toca.
	moved_write( $root . 'elementor/.digitalisimo-puente', (string) time() );
	moved_write( $root . 'elementor/elementor.php', "<?php\n" );
	check_moved( array() === $core::stale_bridge( rtrim( $root, '/' ) ) && is_dir( $root . 'elementor' ) && $core::BRIDGE_STALE >= 3 * 3600, 'Un puente reciente (una actualización en curso, aunque sea larga) no se quita.' );
	check_moved( array( 'elementor' ) === $core::stale_bridge( rtrim( $root, '/' ), 0 ) && ! file_exists( $root . 'elementor' ) && is_dir( $root . 'motor' ), 'Un puente viejo se quita; la carpeta real queda.' );

	// Tercera revisión. Un puente sobrado y luego el ZIP de siempre por FTP encima: la carpeta con la marca es ahora la del
	// núcleo en uso (marca/paquete.php «normal»). Nunca se borra: sólo se quita la marca.
	moved_write( $root . 'motor/elementor.php', "<?php // B\n" );
	moved_write( $root . 'marca/paquete.php', "<?php return 'normal';\n" );
	moved_write( $root . 'elementor/.digitalisimo-puente', (string) ( time() - 86400 ) );
	moved_write( $root . 'elementor/elementor.php', "<?php // el de siempre, subido por FTP\n" );
	moved_write( $root . 'elementor/includes/plugin.php', "<?php\n" );
	check_moved( array( 'elementor' ) === $core::stale_bridge( rtrim( $root, '/' ), 0 ) && is_file( $root . 'elementor/elementor.php' ) && is_file( $root . 'elementor/includes/plugin.php' ) && ! is_file( $root . 'elementor/.digitalisimo-puente' ), 'Un puente viejo en la carpeta que marca/paquete.php señala como activa (FTP encima) no se borra: sólo se quita la marca.' );
	// Con «b» manda motor/; elementor/ con la marca pero que no es espejo de motor/ (otro elementor.php): tampoco se borra.
	moved_write( $root . 'marca/paquete.php', "<?php return 'b';\n" );
	moved_write( $root . 'elementor/.digitalisimo-puente', (string) ( time() - 86400 ) );
	check_moved( array( 'elementor' ) === $core::stale_bridge( rtrim( $root, '/' ), 0 ) && is_file( $root . 'elementor/includes/plugin.php' ) && ! is_file( $root . 'elementor/.digitalisimo-puente' ), 'Un puente que no es espejo de la otra carpeta (otro elementor.php) no se borra: sólo se quita la marca.' );
	moved_rmdir( $root . 'elementor' );
	moved_write( $root . 'motor/elementor.php', "<?php\n" );
	// Marca vacía (escrita a medias): cuenta su fecha de archivo, no «hace siglos».
	moved_write( $root . 'elementor/elementor.php', "<?php\n" );
	moved_write( $root . 'elementor/.digitalisimo-puente', '' );
	check_moved( array() === $core::stale_bridge( rtrim( $root, '/' ) ) && is_dir( $root . 'elementor' ), 'Una marca vacía o ilegible cuenta como reciente (su fecha de archivo).' );
	// Desde el front no se borra; un borrado que falló no se reintenta hasta pasada una hora.
	file_put_contents( $root . 'elementor/.digitalisimo-puente', (string) ( time() - 86400 ) );
	$GLOBALS['admin'] = false;
	check_moved( array() === $core::stale_bridge( rtrim( $root, '/' ) ) && is_dir( $root . 'elementor' ), 'Desde el front un puente sobrado no se borra (se deja para el escritorio o el cron).' );
	$GLOBALS['admin'] = true;
	$GLOBALS['site_t'][ $core::BRIDGE_FAILED ] = time();
	check_moved( array() === $core::stale_bridge( rtrim( $root, '/' ) ) && is_dir( $root . 'elementor' ), 'Si el último borrado falló hace menos de una hora, no se reintenta en cada visita.' );
	unset( $GLOBALS['site_t'][ $core::BRIDGE_FAILED ] );
	chmod( $root . 'elementor', 0555 );
	$failed = array() === $core::stale_bridge( rtrim( $root, '/' ) ) && false !== get_site_transient( $core::BRIDGE_FAILED );
	chmod( $root . 'elementor', 0755 );
	check_moved( $failed || 0 === posix_geteuid_safe() || is_writable( $root . 'elementor/elementor.php' ) && ! is_dir( $root . 'elementor' ), 'Un borrado que no se puede hacer (otro dueño) queda anotado para no reintentarlo enseguida.' );
	unset( $GLOBALS['site_t'][ $core::BRIDGE_FAILED ] );
	// Si el borrado se corta, la marca es lo último que se va: lo que quede se sigue reconociendo como puente.
	check_moved( is_file( $root . 'elementor/.digitalisimo-puente' ) || ! is_dir( $root . 'elementor' ), 'La marca del puente se borra al final.' );
	$code = (string) file_get_contents( __DIR__ . '/../digitalisimo-elements/digitalisimo-core.php' );
	check_moved( 1 === preg_match( '/if \( \$path === \$mark \) \{\s*continue;/', $code ) && 1 === preg_match( '/@unlink\( \$mark \);[^\n]*\n\s*return @rmdir\( \$tree \);/', $code ), 'remove_bridge() deja la marca para el final.' );
	if ( is_dir( $root . 'elementor' ) ) {
		$core::remove_bridge( $root . 'elementor' ) || moved_rmdir( $root . 'elementor' );
	}
	moved_write( $root . 'marca/paquete.php', "<?php return 'b';\n" );

	// Sólo con escritura directa (get_filesystem_method() 'direct'): con ftpext o ssh2 la vuelta atrás de WordPress no
	// puede borrar el puente.
	$GLOBALS['fs_method'] = 'ftpext';
	check_moved( false === $core::bridge_available( rtrim( $root, '/' ), false ), 'Con FS_METHOD ftpext (o ssh2) no se arma el puente: el actualizador no ofrece la versión B.' );
	$GLOBALS['fs_method'] = 'direct';

	// Sin poder armar el puente (carpeta del plugin sin escritura para PHP, como con FS_METHOD ftp), bridge_available() lo
	// dice y el actualizador no ofrece la versión B.
	check_moved( true === $core::bridge_available( rtrim( $root, '/' ), false ) && array() === glob( $root . '.digitalisimo-puente-prueba-*' ), 'bridge_available() prueba de verdad crear y quitar un puente en la carpeta del plugin.' );
	chmod( rtrim( $root, '/' ), 0555 );
	$no_write = ! @mkdir( $root . 'x-prueba' ) && false === $core::bridge_available( rtrim( $root, '/' ), false );
	chmod( rtrim( $root, '/' ), 0755 );
	@rmdir( $root . 'x-prueba' );
	check_moved( $no_write || 0 === posix_geteuid_safe(), 'Sin escritura en la carpeta del plugin, bridge_available() dice que no.' );

	// El ZIP de siempre extraído por FTP encima de la B: quedan motor/ y marca/indice.php, pero manda marca/paquete.php.
	moved_write( $root . 'elementor/elementor.php', "<?php\n" );
	moved_write( $root . 'marca/indice.php', "<?php return array();\n" );
	moved_write( $root . 'marca/paquete.php', "<?php return 'normal';\n" );
	check_moved( $root . 'elementor/' === $core::core_folder( rtrim( $root, '/' ) ) && 'normal' === $core::package_kind( rtrim( $root, '/' ) ), 'Con marca/paquete.php en «normal» manda elementor/ aunque queden motor/ y marca/indice.php de la B.' );
	$broot = dirname( $root ) . '/b/digitalisimo-elements';
	moved_write( $broot . '/pro-elements.php', "<?php\n" );
	moved_write( $broot . '/motor/elementor.php', "<?php\n" );
	moved_write( $broot . '/marca/paquete.php', "<?php return 'b';\n" );
	check_moved( $broot . '/motor/' === $core::core_folder( $broot ), 'Con marca/paquete.php en «b» manda motor/.' );
	check_moved( "<?php\n/**" === substr( (string) file_get_contents( __DIR__ . '/../digitalisimo-elements/marca/paquete.php' ), 0, 9 ) && 'normal' === $core::package_kind( __DIR__ . '/../digitalisimo-elements' ), 'El ZIP de siempre lleva marca/paquete.php con «normal».' );

	moved_rmdir( dirname( $root ) );
	$code = (string) file_get_contents( __DIR__ . '/../digitalisimo-elements/digitalisimo-core.php' );
	check_moved( 1 === preg_match( "/add_filter\\(\\s*'upgrader_pre_install',\\s*array\\(\\s*__CLASS__,\\s*'guard_moved_core'\\s*\\)/", $code ) && 1 === preg_match( "/add_filter\\(\\s*'upgrader_post_install',\\s*array\\(\\s*__CLASS__,\\s*'guard_moved_core'\\s*\\),\\s*1\\s*\\)/", $code ) && 1 === preg_match( "/add_action\\(\\s*'upgrader_process_complete',\\s*array\\(\\s*__CLASS__,\\s*'guard_moved_core'\\s*\\),\\s*1\\s*\\)/", $code ), 'La reserva se registra al empezar a instalar un paquete y antes de los avisos de fin de actualización del núcleo (prioridad 1 < 10).' );
	echo "DIGITALÍSIMO Elements: el núcleo sigue cargando clases tras cambiar de carpeta a mitad de una actualización.\n";
}
