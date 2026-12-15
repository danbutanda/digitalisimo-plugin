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
 *   POST programar                  la actualización automática de WordPress vence ya (la corre wp-cron.php)
 * El índice de la Release y sus ZIP se sirven desde /digi-zips (el actualizador real de Elements decide qué instalar).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
add_filter( 'wp_is_application_passwords_available', '__return_true' );
add_filter( 'pre_wp_mail', '__return_true' );
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		@file_put_contents( '/digi-probe/http.log', gmdate( 'H:i:s' ) . ' ' . ( $args['method'] ?? 'GET' ) . ' ' . substr( (string) $url, 0, 200 ) . "\n", FILE_APPEND ); // phpcs:ignore
		// La Release de GitHub, servida desde /digi-zips: el índice (digitalisimo-plugins.json, con la entrada principal y la
		// versión B) y los ZIP por su nombre de asset, para que el actualizador real de Elements decida qué instalar.
		if ( preg_match( '#^https://github\.com/danbutanda/digitalisimo-plugin/releases/(?:latest/download|download/[A-Za-z0-9._-]+)/([a-z0-9.-]+\.(?:json|zip))$#', (string) $url, $m ) && is_file( '/digi-zips/' . $m[1] ) ) {
			$file = '/digi-zips/' . $m[1];
			$GLOBALS['digi_vb_github'][] = $m[1];
			@file_put_contents( '/digi-probe/github.log', gmdate( 'H:i:s' ) . ' ' . $m[1] . "\n", FILE_APPEND ); // phpcs:ignore
			if ( ! empty( $args['stream'] ) && ! empty( $args['filename'] ) ) {
				copy( $file, $args['filename'] );
			}
			return array(
				'headers'  => array( 'content-type' => 'json' === pathinfo( $file, PATHINFO_EXTENSION ) ? 'application/json' : 'application/zip' ),
				'body'     => ! empty( $args['stream'] ) ? '' : (string) file_get_contents( $file ),
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'cookies'  => array(),
				'filename' => ! empty( $args['stream'] ) ? $args['filename'] : null,
			);
		}
		// La consulta de actualizaciones de wordpress.org, con nada que actualizar: sin respuesta, WordPress no guarda la
		// lista de plugins comprobados (`checked`) en update_plugins y ningún actualizador propio puede anotar la suya, que
		// es lo que leen la actualización automática y `wp plugin update`.
		if ( preg_match( '#^https?://api\.wordpress\.org/plugins/update-check/#', (string) $url ) ) {
			return array(
				'headers'  => array( 'content-type' => 'application/json' ),
				'body'     => '{"plugins":[],"translations":[],"no_update":[]}',
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'cookies'  => array(),
				'filename' => null,
			);
		}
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
		// La comprobación de errores fatales tras una actualización automática (WP_Automatic_Updater::has_fatal_error(), una
		// petición al propio sitio con wp_scrape_key): sin respuesta, WordPress da la actualización por fallida y vuelve a
		// la versión anterior. Se responde «sin error» (sin el resultado del raspado) y la prueba comprueba aparte, en las
		// peticiones siguientes, que el sitio carga y que fatal.log sigue vacío.
		// Con /digi-probe/scrape-falla la comprobación falla como con un cortafuegos, Cloudflare o una contraseña del
		// servidor delante del sitio: WordPress vuelve a la versión anterior (restore_temp_backup()).
		if ( false !== strpos( (string) $url, 'wp_scrape_key=' ) && is_file( '/digi-probe/scrape-falla' ) ) {
			@file_put_contents( '/digi-probe/scrape.log', gmdate( 'H:i:s' ) . " falla a propósito\n", FILE_APPEND ); // phpcs:ignore
			return new WP_Error( 'digi_vb_scrape', 'Ensayo: la petición al propio sitio falla.' );
		}
		if ( false !== strpos( (string) $url, 'wp_scrape_key=' ) ) {
			return array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
		}
		return new WP_Error( 'digi_vb_loopback', 'El único proceso de PHP está ocupado.' );
	},
	10,
	3
);
// Ensayo de lo que el núcleo incluye por ruta tras el cambio de carpeta (bridge_moved_core()): con /digi-probe/stress-widgets,
// al terminar una actualización se preparan los widgets y los elementos del núcleo (include/require de ELEMENTOR_PATH),
// como haría otro plugin. «sin-puente» quita antes el enlace, para ver qué pasaba sin él. Lo anota en stress.log.
add_action(
	'upgrader_process_complete',
	static function ( $upgrader = null, $extra = array() ) {
		$mode = is_file( '/digi-probe/stress-widgets' ) ? trim( (string) file_get_contents( '/digi-probe/stress-widgets' ) ) : '';
		if ( '' === $mode || ! class_exists( '\Elementor\Plugin', false ) || ! isset( \Elementor\Plugin::$instance->widgets_manager ) ) {
			return;
		}
		$log = static function ( $line ) {
			@file_put_contents( '/digi-probe/stress.log', gmdate( 'H:i:s' ) . ' ' . ( defined( 'WP_CLI' ) && WP_CLI ? 'cli' : ( wp_doing_cron() ? 'cron' : 'web' ) ) . ' ' . $line . "\n", FILE_APPEND ); // phpcs:ignore
		};
		if ( 'sin-puente' === $mode && method_exists( 'Digitalisimo_Elements_Core', 'unbridge_moved_core' ) ) {
			Digitalisimo_Elements_Core::unbridge_moved_core();
		}
		$log( 'empieza ' . $mode . ' · ELEMENTOR_PATH ' . ( is_readable( ELEMENTOR_PATH . 'elementor.php' ) ? 'existe' : 'no existe' ) . ( is_file( ELEMENTOR_PATH . '.digitalisimo-puente' ) ? ' (puente)' : '' ) . ( is_link( rtrim( ELEMENTOR_PATH, '/' ) ) ? ' (enlace)' : '' ) );
		$widgets  = count( (array) \Elementor\Plugin::$instance->widgets_manager->get_widget_types() );
		$elements = count( (array) \Elementor\Plugin::$instance->elements_manager->get_element_types() );
		$log( "ok $widgets widgets, $elements elementos" );
	},
	50,
	2
);
// Lo que hizo la actualización automática (wp-cron.php → wp_maybe_auto_update), en auto.log.
add_action(
	'automatic_updates_complete',
	static function ( $results ) {
		@file_put_contents( '/digi-probe/auto.log', gmdate( 'H:i:s' ) . ' ' . wp_json_encode( $results ) . "\n", FILE_APPEND ); // phpcs:ignore
	}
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
			// Un puente de bridge_moved_core() o un enlace que quedó: nunca después de la petición de actualización.
			'puente'    => is_file( $dir . '/elementor/.digitalisimo-puente' ) || is_file( $dir . '/motor/.digitalisimo-puente' ) || is_link( $dir . '/elementor' ) || is_link( $dir . '/motor' ),
			'principal' => is_file( $dir . '/pro-elements.php' ),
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
	$state['stress'] = is_file( '/digi-probe/stress.log' ) ? (string) file_get_contents( '/digi-probe/stress.log' ) : '';
	$state['github'] = is_file( '/digi-probe/github.log' ) ? (string) file_get_contents( '/digi-probe/github.log' ) : '';
	$state['fatal']  = is_file( '/digi-probe/fatal.log' ) ? (string) file_get_contents( '/digi-probe/fatal.log' ) : '';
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
			'/programar',
			array(
				'methods'             => 'POST',
				'permission_callback' => $admin,
				// La actualización automática de WordPress (wp_maybe_auto_update) vence ya: la corre la próxima visita a
				// wp-cron.php, con el actualizador real de Elements y el índice de /digi-zips. Sin cachés de actualizaciones.
				'callback'            => static function () {
					wp_clear_scheduled_hook( 'wp_maybe_auto_update' );
					foreach ( array( 'digitalisimo_elements_release', 'digitalisimo_plugins_manifest', 'digitalisimo_plugins_manifest_retry', 'digitalisimo_github_api_retry', 'digitalisimo_plugins_manifest_fresh', 'update_plugins' ) as $key ) {
						delete_site_transient( $key );
					}
					delete_option( 'auto_updater.lock' );
					$scheduled = wp_schedule_single_event( time() - 1, 'wp_maybe_auto_update' );
					// El cerrojo de wp-cron.php, como lo pone spawn_cron(): cada petición intenta lanzar el cron y deja el suyo,
					// así que wp-cron.php se llama con este valor (?doing_wp_cron=) para que no se salte la tanda.
					$lock = sprintf( '%.22F', microtime( true ) );
					set_transient( 'doing_cron', $lock );
					return array( 'programado' => $scheduled, 'cerrojo' => $lock );
				},
			)
		);
		register_rest_route(
			'digi-vb/v1',
			'/auto',
			array(
				'methods'             => 'GET',
				'permission_callback' => $admin,
				// Por qué la actualización automática haría (o no) lo que se espera: lo que mira WP_Automatic_Updater.
				'callback'            => static function () use ( $load ) {
					$load();
					require_once ABSPATH . 'wp-admin/includes/update.php';
					require_once ABSPATH . 'wp-admin/includes/class-wp-automatic-updater.php';
					$u    = new WP_Automatic_Updater();
					if ( ! empty( $_GET['refrescar'] ) ) {
						wp_update_plugins();
					}
					$t    = get_site_transient( 'update_plugins' );
					$item = is_object( $t ) && isset( $t->response['digitalisimo-elements/pro-elements.php'] ) ? $t->response['digitalisimo-elements/pro-elements.php'] : null;
					return array(
						'desactivada' => $u->is_disabled(),
						'vcs'         => $u->is_vcs_checkout( WP_PLUGIN_DIR ),
						'archivos'    => wp_is_file_mod_allowed( 'automatic_updater' ),
						'tipo'        => wp_is_auto_update_enabled_for_type( 'plugin' ),
						'checked'     => is_object( $t ) && isset( $t->checked ),
						'oferta'      => $item,
						'deberia'     => $item ? $u->should_update( 'plugin', $item, WP_PLUGIN_DIR ) : null,
						'cerrojo'     => get_option( 'auto_updater.lock' ),
						'registro'    => is_file( '/digi-probe/auto.log' ) ? (string) file_get_contents( '/digi-probe/auto.log' ) : '',
						'http'        => is_file( '/digi-probe/http.log' ) ? substr( (string) file_get_contents( '/digi-probe/http.log' ), -3000 ) : '',
						'cron'        => array_values( array_filter( array_map( static function ( $e ) { return implode( ',', array_keys( (array) $e ) ); }, (array) _get_cron_array() ) ) ),
					);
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
