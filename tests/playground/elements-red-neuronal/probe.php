<?php
/**
 * Sonda del ensayo de la Red neuronal (mu-plugin que copia setup.php). Sin red hacia fuera y sin correo.
 * `?digi_rn=<paso>&token=<token>`:
 * - `ping`; `users` (contraseña de aplicación de la administradora en /digi-probe/secrets.json);
 * - `seed`: una cabecera del Theme Builder (sólo en la página «Inicio») con la Red neuronal de fondo, enlaces de menú,
 *   un H1, un párrafo y un botón; una página con la Red neuronal como bloque (420 px; 260 px en el celular); una con
 *   «Partículas en el fondo» en su contenedor; una sin nada de esto; y un borrador vacío para el MCP;
 * - `publish&id=<id>`: publica la página del MCP.
 * Los avisos de PHP de los módulos propios van a /digi-probe/php-errors.log.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const DIGI_RN_DIR = '/digi-probe';

register_shutdown_function(
	static function () {
		$e = error_get_last();
		if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			file_put_contents( DIGI_RN_DIR . '/fatal.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . ' ' . $e['message'] . ' en ' . $e['file'] . ':' . $e['line'] . "\n", FILE_APPEND );
		}
	}
);
set_error_handler(
	static function ( $severity, $message, $file, $line ) {
		if ( false !== strpos( (string) $file, 'modules/digitalisimo-' ) ) {
			file_put_contents( DIGI_RN_DIR . '/php-errors.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . " · PHP $severity: $message en $file:$line\n", FILE_APPEND );
		}
		return false;
	}
);
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$host = wp_parse_url( (string) $url, PHP_URL_HOST );
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		return $host && $host !== $home && '127.0.0.1' !== $host && 'localhost' !== $host ? new WP_Error( 'digi_rn_offline', 'Sin red en el ensayo.' ) : $pre;
	},
	10,
	3
);
add_filter( 'pre_wp_mail', '__return_true' );
add_filter( 'wp_is_application_passwords_available', '__return_true' );

function digi_rn_out( array $data, int $status = 200 ) {
	status_header( $status );
	header( 'Content-Type: application/json; charset=utf-8' );
	echo wp_json_encode( $data );
	exit;
}

function digi_rn_widget( string $id, string $type, array $settings ): array {
	return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => array() );
}

function digi_rn_container( string $id, array $settings, array $children ): array {
	return array( 'id' => $id, 'elType' => 'container', 'settings' => $settings, 'elements' => $children, 'isInner' => false );
}

/** Un menú cuyo submenú (absoluto, alto) se sale del contenedor hacia abajo, sobre la sección siguiente. */
function digi_rn_submenu( string $id, string $sub ): array {
	return digi_rn_widget( $id, 'html', array( 'html' => '<div style="position:relative;width:240px"><a href="#m">Servicios</a><ul id="' . $sub . '" style="position:absolute;top:24px;left:-560px;margin:0;padding:8px;list-style:none;width:220px;height:900px;background:#F5F8FB;z-index:20"><li><a id="' . $sub . '-enlace" href="#sub">Hosting</a></li></ul></div>' ) );
}

function digi_rn_page( string $title, array $elements, string $status = 'publish', string $template = 'elementor_canvas' ): int {
	$document = \Elementor\Plugin::$instance->documents->create( 'wp-page', array( 'post_title' => $title, 'post_status' => $status ) );
	$document->save( array( 'elements' => $elements, 'settings' => array( 'post_status' => $status, 'template' => $template ) ) );
	return (int) $document->get_main_id();
}

add_action(
	'wp_loaded',
	static function () {
		if ( ! isset( $_GET['digi_rn'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$token = trim( (string) @file_get_contents( DIGI_RN_DIR . '/token.txt' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( '' === $token || ! isset( $_GET['token'] ) || ! hash_equals( $token, (string) $_GET['token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput
			digi_rn_out( array( 'error' => 'token' ), 403 );
		}
		$step  = sanitize_key( wp_unslash( $_GET['digi_rn'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$admin = get_user_by( 'login', 'admin' );
		try {
			switch ( $step ) {
				case 'ping':
					digi_rn_out( array( 'ready' => true, 'wp' => $GLOBALS['wp_version'], 'php' => PHP_VERSION, 'elements' => defined( 'DIGITALISIMO_ELEMENTS_VERSION' ) ? DIGITALISIMO_ELEMENTS_VERSION : '' ) );
					break;
				case 'users':
					require_once ABSPATH . 'wp-admin/includes/user.php';
					$created = WP_Application_Passwords::create_new_application_password( $admin->ID, array( 'name' => 'digi-rn' ) );
					if ( is_wp_error( $created ) ) {
						digi_rn_out( array( 'error' => $created->get_error_message() ), 500 );
					}
					file_put_contents( DIGI_RN_DIR . '/secrets.json', wp_json_encode( array( 'password:admin' => $created[0] ) ) );
					digi_rn_out( array( 'users' => array( 'admin' => $admin->ID ) ) );
					break;
				case 'seed':
					wp_set_current_user( $admin->ID );
					$dark  = array( 'background_background' => 'classic', 'background_color' => '#0F141A', 'min_height' => array( 'unit' => 'px', 'size' => 520, 'sizes' => array() ), 'flex_justify_content' => 'center', 'flex_align_items' => 'center' );
					$title = array( 'header_size' => 'h1', 'title_color' => '#F5F8FB', 'align' => 'center' );
					$home  = digi_rn_page( 'Inicio del ensayo', array( digi_rn_container( 'b0ffee1', array( 'background_background' => 'classic', 'background_color' => '#CC0000', 'min_height' => array( 'unit' => 'px', 'size' => 900, 'sizes' => array() ) ), array( digi_rn_widget( 'b0ffee2', 'heading', array( 'title' => 'Contenido de la página', 'header_size' => 'h2' ) ) ) ) ), 'publish', 'default' );
					$header_doc = \Elementor\Plugin::$instance->documents->create( 'header', array( 'post_title' => 'Cabecera con red neuronal', 'post_status' => 'publish' ) );
					$header_doc->save(
						array(
							'elements' => array(
								digi_rn_container(
									'h0ffee1',
									$dark,
									array(
										digi_rn_widget( 'h0ffee2', 'digitalisimo-red-neuronal', array( 'modo' => 'fondo', 'zona' => 'auto' ) ),
										digi_rn_widget( 'h0ffee3', 'text-editor', array( 'editor' => '<p><a id="menu-hosting" href="#hosting">Hosting</a> · <a href="#codigo">Código</a> · <a href="#marketing">Marketing</a></p>', 'text_color' => '#F5F8FB' ) ),
										digi_rn_widget( 'h0ffee4', 'heading', array( 'title' => 'Hosting, código y marketing' ) + $title ),
										digi_rn_widget( 'h0ffee5', 'text-editor', array( 'editor' => '<p>Tu negocio digital, listo para crecer.</p>', 'text_color' => '#F5F8FB', 'align' => 'center' ) ),
										digi_rn_widget( 'h0ffee6', 'button', array( 'text' => 'Contratar', 'link' => array( 'url' => '#clic', 'is_external' => '', 'nofollow' => '' ), '_element_id' => 'boton-cabecera', 'align' => 'center' ) ),
										digi_rn_submenu( 'h0ffee7', 'submenu-cabecera' ),
									)
								),
							),
							'settings' => array( 'post_status' => 'publish' ),
						)
					);
					$header  = (int) $header_doc->get_main_id();
					$manager = \ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager();
					$manager->save_conditions( $header, array( array( 'type' => 'include', 'name' => 'singular', 'sub_name' => 'page', 'sub_id' => (string) $home ) ) );
					$manager->get_cache()->regenerate();
					$block = digi_rn_page(
						'Bloque',
						array(
							digi_rn_container(
								'k0ffee1',
								array( 'background_background' => 'classic', 'background_color' => '#0F141A' ),
								array(
									digi_rn_widget( 'k0ffee2', 'digitalisimo-red-neuronal', array( 'modo' => 'bloque', 'alto' => array( 'unit' => 'px', 'size' => 420 ), 'alto_mobile' => array( 'unit' => 'px', 'size' => 260 ), 'zona' => 'no' ) ),
									digi_rn_widget( 'k0ffee3', 'heading', array( 'title' => 'Debajo del bloque' ) + $title ),
								)
							),
							digi_rn_container( 'k0ffee4', array( 'min_height' => array( 'unit' => 'px', 'size' => 2400, 'sizes' => array() ) ), array( digi_rn_widget( 'k0ffee5', 'heading', array( 'title' => 'Más abajo' ) ) ) ),
						)
					);
					$particles = digi_rn_page(
						'Partículas',
						array(
							digi_rn_container(
								'p0ffee1',
								$dark + array( 'digitalisimo_particulas' => 'yes', 'digitalisimo_particulas_puntos' => 90 ),
								array(
									digi_rn_widget( 'p0ffee2', 'heading', array( 'title' => 'Partículas en el fondo' ) + $title ),
									digi_rn_widget( 'p0ffee3', 'button', array( 'text' => 'Ver planes', 'link' => array( 'url' => '#planes', 'is_external' => '', 'nofollow' => '' ), '_element_id' => 'boton-particulas', 'align' => 'center' ) ),
									digi_rn_submenu( 'p0ffee4', 'submenu-particulas' ),
								)
							),
							digi_rn_container( 'p0ffee5', array( 'background_background' => 'classic', 'background_color' => '#CC0000', 'min_height' => array( 'unit' => 'px', 'size' => 900, 'sizes' => array() ) ), array( digi_rn_widget( 'p0ffee6', 'heading', array( 'title' => 'Sección siguiente' ) ) ) ),
						)
					);
					$plain = digi_rn_page( 'Sin red', array( digi_rn_container( 'n0ffee1', array(), array( digi_rn_widget( 'n0ffee2', 'heading', array( 'title' => 'Página sin animación' ) ) ) ) ) );
					$mcp   = digi_rn_page( 'Cabecera por MCP', array(), 'draft' );
					$ids   = compact( 'home', 'header', 'block', 'particles', 'plain', 'mcp' );
					update_option( 'digi_rn_ids', $ids );
					$urls = array();
					foreach ( $ids as $key => $id ) {
						$urls[ $key ] = get_permalink( $id );
					}
					digi_rn_out( array( 'ids' => $ids, 'urls' => $urls ) );
					break;
				case 'publish':
					$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
					update_post_meta( $id, '_wp_page_template', 'elementor_canvas' );
					digi_rn_out( array( 'url' => get_permalink( $id ), 'data' => (string) get_post_meta( $id, '_elementor_data', true ) ) );
					break;
			}
		} catch ( Throwable $e ) {
			digi_rn_out( array( 'error' => $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() ), 500 );
		}
		digi_rn_out( array( 'error' => 'paso desconocido' ), 400 );
	}
);
