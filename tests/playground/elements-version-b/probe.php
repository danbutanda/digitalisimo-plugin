<?php
/**
 * Sonda de elements-version-b.sh (mu-plugin): sin red hacia fuera ni correo, contraseñas de aplicación disponibles, los
 * errores fatales en /digi-probe/fatal.log y una API de ensayo (`digi-vb/v1`, sólo administradores) para que el conductor
 * (run.cjs) actualice e inspeccione el sitio como lo haría una persona desde el escritorio:
 *   POST actualizar {zip, version}  el actualizador de WordPress (Plugin_Upgrader::bulk_upgrade, lo que usa «Actualizar
 *                                   ahora» de Plugins) con el paquete /digi-zips/<zip>.zip como actualización disponible
 *   POST subir {zip}                «Subir plugin» → «Reemplazar el actual por el subido» (install con overwrite_package),
 *                                   la vuelta al ZIP de siempre
 *   GET  estado                     versión en el disco, carpetas del plugin, originales desplegados, «Salud del sitio»
 *   POST forzar-php / soltar        simula originales sin desplegar (P-1: salen por admin-ajax) y lo deshace
 *   POST kit                        otra página del kit de ventas con el paquete instalado
 *   GET  meta/<id>                  `_elementor_data`, estado y plantilla de página de una entrada
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
add_filter( 'wp_is_application_passwords_available', '__return_true' );
add_filter( 'pre_wp_mail', '__return_true' );
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$host = wp_parse_url( (string) $url, PHP_URL_HOST );
		if ( $host && ! in_array( $host, array( '127.0.0.1', 'localhost', wp_parse_url( home_url(), PHP_URL_HOST ) ), true ) ) {
			return new WP_Error( 'digi_vb_offline', 'Sin red en el ensayo.' );
		}
		// Con un solo proceso de PHP, una petición al propio sitio no la atiende nadie mientras éste sigue ocupado. Lo de
		// uploads se responde como lo haría el servidor web (el archivo del disco con su tipo, o 404), para que Elements
		// compruebe de verdad su copia; lo demás (admin-ajax.php, REST) queda como «sin respuesta».
		$path = rawurldecode( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) );
		if ( 0 === strpos( $path, '/wp-content/uploads/' ) && false === strpos( $path, '..' ) ) {
			$file  = WP_CONTENT_DIR . substr( $path, strlen( '/wp-content' ) );
			$types = array( 'css' => 'text/css', 'js' => 'application/javascript', 'svg' => 'image/svg+xml', 'json' => 'application/json', 'png' => 'image/png', 'woff2' => 'font/woff2' );
			$ext   = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
			$ok    = is_file( $file );
			return array(
				'headers'  => array( 'content-type' => $ok ? ( $types[ $ext ] ?? 'application/octet-stream' ) : 'text/html' ),
				'body'     => $ok ? (string) file_get_contents( $file ) : '',
				'response' => array( 'code' => $ok ? 200 : 404, 'message' => $ok ? 'OK' : 'Not Found' ),
				'cookies'  => array(),
				'filename' => null,
			);
		}
		return new WP_Error( 'digi_vb_loopback', 'El único proceso de PHP está ocupado.' );
	},
	10,
	3
);
register_shutdown_function(
	static function () {
		$e = error_get_last();
		if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			file_put_contents( '/digi-probe/fatal.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . ' ' . $e['message'] . ' en ' . $e['file'] . ':' . $e['line'] . "\n", FILE_APPEND );
		}
	}
);

/** Lo que interesa del sitio para comparar antes y después. */
function digi_vb_state(): array {
	$dir   = WP_PLUGIN_DIR . '/digitalisimo-elements';
	$head  = (string) @file_get_contents( $dir . '/pro-elements.php', false, null, 0, 8192 );
	$state = array(
		'version_disco'   => preg_match( '/^[ \t\/*#@]*Version:\s*(\S+)/mi', $head, $m ) ? $m[1] : '',
		'version_memoria' => defined( 'DIGITALISIMO_ELEMENTS_VERSION' ) ? DIGITALISIMO_ELEMENTS_VERSION : '',
		'activo'          => is_multisite() ? is_plugin_active_for_network( 'digitalisimo-elements/pro-elements.php' ) : is_plugin_active( 'digitalisimo-elements/pro-elements.php' ),
		'carpetas'        => array(
			'elementor' => is_dir( $dir . '/elementor' ),
			'motor'     => is_dir( $dir . '/motor' ),
			'indice'    => is_file( $dir . '/marca/indice.php' ),
		),
		'modo'            => class_exists( '\Digitalisimo\Elements\Marca\Package' ) ? \Digitalisimo\Elements\Marca\Package::mode() : 'sin clase',
		'despliegue'      => get_option( 'digitalisimo_elements_marca_despliegue', null ),
		'bases'           => array(),
		'css_generado'    => array_map( 'basename', glob( WP_CONTENT_DIR . '/uploads/elementor/css/*.css' ) ?: array() ),
	);
	foreach ( glob( WP_CONTENT_DIR . '/uploads/digitalisimo-elements/base-*' ) ?: array() as $base ) {
		$files = 0;
		if ( is_dir( $base ) ) {
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
				++$files;
			}
		}
		$state['bases'][ basename( $base ) ] = array(
			'carpeta'  => is_dir( $base ),
			'listo'    => is_file( $base . '/.listo' ),
			'retirar'  => is_file( $base . '/.retirar' ),
			'sin_http' => is_file( $base . '/.sin-http' ),
			'archivos' => $files,
		);
	}
	// «Salud del sitio»: todas las pruebas directas y las asíncronas que se pueden correr de una vez (como WP-CLI).
	require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
	require_once ABSPATH . 'wp-admin/includes/update.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	$health = WP_Site_Health::get_instance();
	$tests  = WP_Site_Health::get_tests();
	$out    = array();
	foreach ( array( 'direct', 'async' ) as $kind ) {
		foreach ( $tests[ $kind ] as $key => $test ) {
			$result = null;
			try {
				if ( 'async' === $kind ) {
					if ( empty( $test['async_direct_test'] ) || ! is_callable( $test['async_direct_test'] ) ) {
						continue;
					}
					$result = call_user_func( $test['async_direct_test'] );
				} elseif ( is_string( $test['test'] ) && method_exists( $health, 'get_test_' . $test['test'] ) ) {
					$result = $health->{'get_test_' . $test['test']}();
				} elseif ( is_callable( $test['test'] ) ) {
					$result = call_user_func( $test['test'] );
				}
			} catch ( Throwable $e ) {
				$result = array( 'status' => 'critical', 'label' => 'excepción: ' . $e->getMessage() );
			}
			if ( is_array( $result ) && isset( $result['status'] ) ) {
				$out[ $key ] = array( 'status' => $result['status'], 'label' => wp_strip_all_tags( (string) ( $result['label'] ?? '' ) ), 'description' => wp_strip_all_tags( (string) ( $result['description'] ?? '' ) ) );
			}
		}
	}
	$state['salud'] = $out;
	return $state;
}

/** Hace que /digi-zips/<zip>.zip sea la actualización disponible de Elements (en esta petición). */
function digi_vb_offer( string $package, string $version ): void {
	add_filter(
		'site_transient_update_plugins',
		static function ( $value ) use ( $package, $version ) {
			$value = is_object( $value ) ? $value : new stdClass();
			$value->response = isset( $value->response ) && is_array( $value->response ) ? $value->response : array();
			$value->response['digitalisimo-elements/pro-elements.php'] = (object) array(
				'slug'        => 'digitalisimo-elements',
				'plugin'      => 'digitalisimo-elements/pro-elements.php',
				'new_version' => $version,
				'package'     => $package,
				'url'         => '',
			);
			return $value;
		},
		PHP_INT_MAX
	);
}

add_action(
	'rest_api_init',
	static function () {
		$admin = static function () {
			return current_user_can( 'update_plugins' ) && current_user_can( 'manage_options' );
		};
		$zip   = static function ( $request ) {
			$name = preg_replace( '/[^a-z0-9-]/', '', (string) $request['zip'] );
			return '/digi-zips/' . $name . '.zip';
		};
		$load  = static function () {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/misc.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		};
		register_rest_route(
			'digi-vb/v1',
			'/actualizar',
			array(
				'methods'             => 'POST',
				'permission_callback' => $admin,
				'callback'            => static function ( $request ) use ( $zip, $load ) {
					$load();
					$package = $zip( $request );
					if ( ! is_file( $package ) ) {
						return new WP_Error( 'digi_vb_zip', 'No existe ' . $package );
					}
					digi_vb_offer( $package, (string) $request['version'] );
					$skin   = new WP_Ajax_Upgrader_Skin();
					$result = ( new Plugin_Upgrader( $skin ) )->bulk_upgrade( array( 'digitalisimo-elements/pro-elements.php' ) );
					return array( 'resultado' => $result, 'errores' => $skin->get_error_messages(), 'mensajes' => array_slice( $skin->get_upgrade_messages(), 0, 30 ) );
				},
			)
		);
		register_rest_route(
			'digi-vb/v1',
			'/subir',
			array(
				'methods'             => 'POST',
				'permission_callback' => $admin,
				'callback'            => static function ( $request ) use ( $zip, $load ) {
					$load();
					$package = $zip( $request );
					$skin    = new WP_Ajax_Upgrader_Skin();
					$result  = ( new Plugin_Upgrader( $skin ) )->install( $package, array( 'overwrite_package' => true ) );
					return array( 'resultado' => $result, 'errores' => $skin->get_error_messages(), 'mensajes' => array_slice( $skin->get_upgrade_messages(), 0, 30 ) );
				},
			)
		);
		register_rest_route(
			'digi-vb/v1',
			'/estado',
			array(
				'methods'             => 'GET',
				'permission_callback' => $admin,
				'callback'            => static function () {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
					return digi_vb_state();
				},
			)
		);
		register_rest_route(
			'digi-vb/v1',
			'/forzar-php',
			array(
				'methods'             => 'POST',
				'permission_callback' => $admin,
				'callback'            => static function () {
					// Originales sin desplegar (P-1): sin la carpeta y con un fallo reciente, el siguiente intento espera y
					// el front pide los originales a admin-ajax.php.
					$version = \Digitalisimo\Elements\Marca\Package::version();
					$base    = \Digitalisimo\Elements\Marca\Package::base()['dir'];
					if ( is_dir( $base ) ) {
						foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $f ) {
							$f->isDir() ? rmdir( (string) $f ) : unlink( (string) $f );
						}
						rmdir( $base );
					}
					update_option( 'digitalisimo_elements_marca_despliegue', array( 'version' => $version, 'fails' => 7, 'at' => time(), 'error' => 'ensayo: originales sin desplegar' ), false );
					return array( 'base' => $base, 'existe' => is_dir( $base ) );
				},
			)
		);
		register_rest_route(
			'digi-vb/v1',
			'/soltar',
			array(
				'methods'             => 'POST',
				'permission_callback' => $admin,
				'callback'            => static function () {
					delete_option( 'digitalisimo_elements_marca_despliegue' );
					return array( 'ok' => true );
				},
			)
		);
		register_rest_route(
			'digi-vb/v1',
			'/kit',
			array(
				'methods'             => 'POST',
				'permission_callback' => $admin,
				'callback'            => static function () {
					$ids = \Digitalisimo\Elements\Sales\Catalog::ids();
					$tpl = $ids ? \Digitalisimo\Elements\Sales\Catalog::load( (string) $ids[0], \Digitalisimo\Elements\Sales\Catalog::variant() ) : null;
					if ( ! is_array( $tpl ) ) {
						return new WP_Error( 'digi_vb_kit', 'El catálogo del kit de ventas no cargó.' );
					}
					$made = \Digitalisimo\Elements\Sales\Pages::create( 'digi-vb-venta-2', $tpl['content'] );
					return array( 'hash' => md5( wp_json_encode( $tpl['content'] ) ), 'pagina' => $made );
				},
			)
		);
		register_rest_route(
			'digi-vb/v1',
			'/meta/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => $admin,
				'callback'            => static function ( $request ) {
					$id = (int) $request['id'];
					return array( 'data' => get_post_meta( $id, '_elementor_data', true ), 'status' => get_post_status( $id ), 'template' => get_post_meta( $id, '_wp_page_template', true ) );
				},
			)
		);
	}
);
