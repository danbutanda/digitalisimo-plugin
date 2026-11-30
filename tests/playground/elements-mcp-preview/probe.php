<?php
/**
 * Sonda del ensayo del enlace de vista previa de `create-preview-link` (mu-plugin que copia setup.php).
 *
 * - Sin red hacia fuera: toda petición HTTP a otro host devuelve un error y el correo no sale.
 * - `?digi_pv=<paso>&token=<token>&value=<valor>` (el token de /digi-probe/token.txt):
 *   `ping`; `users` (administradora y una autora, cada una con contraseña de aplicación en /digi-probe/secrets.json);
 *   `login` (cookies de la administradora); `page` (`estado|texto[|sin]`: página clásica con un título con ese texto,
 *   una cuenta regresiva —con `sin`, ninguna— y un botón); `autosave` (`id|texto|vieja`: autoguardado de la administradora como lo guarda el
 *   editor, con otro texto; con `vieja`, una hora anterior a la página); `save` (`id|texto[|sin]`: la página se guarda como en el editor);
 *   `live` (`id|texto`: la página cambia su texto sin borrar el autoguardado, como al guardarla otra persona); `revision` (`id`: una revisión forzada de la página tal
 *   cual, más nueva que su autoguardado), `set` (límite de revisiones general y de páginas, fallo al guardar revisiones,
 *   vencimiento de las instantáneas, estado, CSS con barra invertida, guardado normal)
 *   y `state` (`id`: estado, autoguardados, revisiones y texto de cada uno).
 * Los avisos de PHP del módulo propio (modules/digitalisimo-mcp/) van a /digi-probe/php-errors.log.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const DIGI_PV_DIR = '/digi-probe';

register_shutdown_function(
	static function () {
		$e = error_get_last();
		if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			file_put_contents( DIGI_PV_DIR . '/fatal.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . ' ' . $e['message'] . ' en ' . $e['file'] . ':' . $e['line'] . "\n", FILE_APPEND );
		}
	}
);
set_error_handler(
	static function ( $severity, $message, $file, $line ) {
		if ( 1 === preg_match( '#modules/digitalisimo-mcp/#', (string) $file ) ) {
			file_put_contents( DIGI_PV_DIR . '/php-errors.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . " · PHP $severity: $message en $file:$line\n", FILE_APPEND );
		}
		return false;
	}
);
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$host = wp_parse_url( (string) $url, PHP_URL_HOST );
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		return $host && $host !== $home && '127.0.0.1' !== $host && 'localhost' !== $host ? new WP_Error( 'digi_pv_offline', 'Sin red en el ensayo.' ) : $pre;
	},
	10,
	3
);
add_filter( 'pre_wp_mail', '__return_true' );
// Límite de revisiones del ensayo (opción `digi_pv_keep`; vacía: el de WordPress), como `WP_POST_REVISIONS` de un hospedaje.
add_filter(
	'wp_revisions_to_keep',
	static function ( $num ) {
		$keep = get_option( 'digi_pv_keep', '' );
		return '' === $keep ? $num : (int) $keep;
	},
	10
);
// Límite por tipo de entrada (opción `digi_pv_typekeep`; vacía: ninguno), como el de un tema o plugin: va después del general.
add_filter(
	'wp_page_revisions_to_keep',
	static function ( $num ) {
		$keep = get_option( 'digi_pv_typekeep', '' );
		return '' === $keep ? $num : (int) $keep;
	}
);
// Con la opción `digi_pv_putfail`, guardar una revisión falla (como un error de la base de datos; los autoguardados no) y
// la página no cuenta como cambiada: la herramienta del núcleo toma «la última revisión por número».
add_filter(
	'wp_insert_post_empty_content',
	static function ( $empty, $postarr ) {
		return get_option( 'digi_pv_putfail' ) && 'revision' === ( $postarr['post_type'] ?? '' ) && false === strpos( (string) ( $postarr['post_name'] ?? '' ), 'autosave' ) ? true : $empty;
	},
	10,
	2
);
add_filter(
	'wp_save_post_revision_post_has_changed',
	static function ( $changed ) {
		return get_option( 'digi_pv_putfail' ) ? false : $changed;
	},
	99
);
// Cuántas revisiones se escribieron por página (opción `digi_pv_puts_<id>`): una revisión creada y podada en el mismo
// guardado no queda en `state`, pero sí aquí.
add_action(
	'_wp_put_post_revision',
	static function ( $revision_id, $post_id = 0 ) {
		update_option( 'digi_pv_puts_' . (int) $post_id, 1 + (int) get_option( 'digi_pv_puts_' . (int) $post_id, 0 ), false );
	},
	10,
	2
);
add_filter( 'wp_is_application_passwords_available', '__return_true' );

function digi_pv_out( array $data, int $status = 200 ) {
	status_header( $status );
	header( 'Content-Type: application/json; charset=utf-8' );
	echo wp_json_encode( $data );
	exit;
}

function digi_pv_secret( string $key, $value ) {
	$file = DIGI_PV_DIR . '/secrets.json';
	$all  = is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : array();
	$all  = is_array( $all ) ? $all : array();
	$all[ $key ] = $value;
	file_put_contents( $file, wp_json_encode( $all ) );
}

/** Los elementos de la página clásica con el texto del título (con `$countdown` falso, sin la cuenta regresiva). */
function digi_pv_elements( string $text, bool $countdown = true ): array {
	$widgets = array(
		array(
			'id'       => 'c0a1b2c',
			'elType'   => 'container',
			'settings' => array( 'background_background' => 'classic', 'background_color' => '#1E90FF' ),
			'elements' => array(
				array(
					'id'         => 'h0e4f5a',
					'elType'     => 'widget',
					'widgetType' => 'heading',
					'settings'   => array( 'title' => $text, 'title_color' => '#FF6600' ),
					'elements'   => array(),
				),
				array(
					'id'         => 'd0e4f5b',
					'elType'     => 'widget',
					'widgetType' => 'countdown',
					'settings'   => array( 'due_date' => '2031-01-01 00:00' ),
					'elements'   => array(),
				),
				array(
					'id'         => 'b0e4f5c',
					'elType'     => 'widget',
					'widgetType' => 'button',
					'settings'   => array( 'text' => 'Botón de prueba' ),
					'elements'   => array(),
				),
			),
		),
	);
	if ( ! $countdown ) {
		array_splice( $widgets[0]['elements'], 1, 1 );
	}
	return $widgets;
}

/** El texto del título guardado en `_elementor_data` de una entrada (página, autoguardado o revisión). */
function digi_pv_text( int $id ): string {
	$data = json_decode( (string) get_metadata( 'post', $id, '_elementor_data', true ), true );
	return (string) ( $data[0]['elements'][0]['settings']['title'] ?? '' );
}

add_action(
	'init',
	static function () {
		if ( ! isset( $_GET['digi_pv'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$token = trim( (string) @file_get_contents( DIGI_PV_DIR . '/token.txt' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( '' === $token || ! isset( $_GET['token'] ) || ! hash_equals( $token, (string) $_GET['token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput
			digi_pv_out( array( 'error' => 'token' ), 403 );
		}
		$step  = sanitize_key( wp_unslash( $_GET['digi_pv'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$arg   = isset( $_GET['value'] ) ? sanitize_text_field( wp_unslash( $_GET['value'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$parts = explode( '|', $arg );
		$admin = get_user_by( 'login', 'admin' );
		switch ( $step ) {
			case 'ping':
				digi_pv_out(
					array(
						'ready'     => true,
						'wp'        => $GLOBALS['wp_version'],
						'php'       => PHP_VERSION,
						'theme'     => get_stylesheet(),
						'abilities' => function_exists( 'wp_register_ability' ),
						'fix'       => class_exists( '\Digitalisimo\Elements\Mcp\Preview_Link' ) && defined( '\Digitalisimo\Elements\Mcp\Preview_Link::TTL_DEFAULT' ),
					)
				);
				break;
			case 'users':
				require_once ABSPATH . 'wp-admin/includes/user.php';
				$author = get_user_by( 'login', 'autora' );
				if ( ! $author ) {
					$author = get_user_by( 'id', wp_insert_user( array( 'user_login' => 'autora', 'user_pass' => wp_generate_password( 24 ), 'user_email' => 'autora@example.test', 'role' => 'author' ) ) );
				}
				foreach ( array( 'admin' => $admin, 'autora' => $author ) as $key => $user ) {
					$created = WP_Application_Passwords::create_new_application_password( $user->ID, array( 'name' => 'digi-pv' ) );
					if ( is_wp_error( $created ) ) {
						digi_pv_out( array( 'error' => $created->get_error_message() ), 500 );
					}
					digi_pv_secret( 'password:' . $key, $created[0] );
				}
				digi_pv_out( array( 'users' => array( 'admin' => $admin->ID, 'autora' => $author->ID ) ) );
				break;
			case 'login':
				wp_set_auth_cookie( $admin->ID, false, false );
				digi_pv_out( array( 'login' => true ) );
				break;
			case 'page':
				wp_set_current_user( $admin->ID );
				$status   = 'draft' === $parts[0] ? 'draft' : 'publish';
				$id       = wp_insert_post( array( 'post_title' => 'Prueba ' . ( $parts[1] ?? '' ), 'post_status' => $status, 'post_type' => 'page' ) );
				$document = \Elementor\Plugin::$instance->documents->get( $id );
				$document->set_is_built_with_elementor( true );
				$document->save( array( 'settings' => array( 'post_status' => $status ), 'elements' => digi_pv_elements( (string) ( $parts[1] ?? '' ), 'sin' !== ( $parts[2] ?? '' ) ) ) );
				digi_pv_out( array( 'id' => (int) $id, 'text' => digi_pv_text( (int) $id ) ) );
				break;
			case 'autosave':
				$who = ! empty( $parts[3] ) ? get_user_by( 'login', $parts[3] ) : $admin;
				if ( ! $who ) {
					require_once ABSPATH . 'wp-admin/includes/user.php';
					$who = get_user_by( 'id', wp_insert_user( array( 'user_login' => $parts[3], 'user_pass' => wp_generate_password( 24 ), 'user_email' => $parts[3] . '@example.test', 'role' => 'editor' ) ) );
				}
				wp_set_current_user( $who->ID );
				$id       = absint( $parts[0] ?? 0 );
				$document = \Elementor\Plugin::$instance->documents->get( $id );
				$auto     = $document->get_autosave( $who->ID, true );
				$auto->save( array( 'settings' => array( 'post_status' => 'autosave' ), 'elements' => digi_pv_elements( (string) ( $parts[1] ?? '' ) ) ) );
				global $wpdb;
				$page = get_post( $id );
				$when = 'vieja' === ( $parts[2] ?? '' ) ? strtotime( $page->post_modified_gmt . ' UTC' ) - HOUR_IN_SECONDS : strtotime( $page->post_modified_gmt . ' UTC' ) + ( array( 'mas' => 60, 'mas2' => 120 )[ $parts[2] ?? '' ] ?? 5 );
				$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', $when ), 'post_modified' => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $when ) ) ), array( 'ID' => $auto->get_post()->ID ) );
				clean_post_cache( $auto->get_post()->ID );
				digi_pv_out( array( 'autosave' => (int) $auto->get_post()->ID, 'text' => digi_pv_text( (int) $auto->get_post()->ID ) ) );
				break;
			// La página se guarda como en el editor (Document::save(): recalcula su lista de recursos).
			case 'save':
				wp_set_current_user( $admin->ID );
				$id       = absint( $parts[0] ?? 0 );
				$document = \Elementor\Plugin::$instance->documents->get( $id );
				$document->save( array( 'settings' => array( 'post_status' => get_post_status( $id ) ), 'elements' => digi_pv_elements( (string) ( $parts[1] ?? '' ), 'sin' !== ( $parts[2] ?? '' ) ) ) );
				digi_pv_out( array( 'id' => $id, 'text' => digi_pv_text( $id ), 'assets' => get_post_meta( $id, '_elementor_page_assets', true ) ) );
				break;
			case 'live':
				$id = absint( $parts[0] ?? 0 );
				update_metadata( 'post', $id, '_elementor_data', wp_slash( wp_json_encode( digi_pv_elements( (string) ( $parts[1] ?? '' ) ) ) ) );
				global $wpdb;
				$when = time() + 10;
				$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', $when ), 'post_modified' => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $when ) ) ), array( 'ID' => $id ) );
				clean_post_cache( $id );
				\Elementor\Plugin::$instance->files_manager->clear_cache();
				digi_pv_out( array( 'id' => $id, 'text' => digi_pv_text( $id ) ) );
				break;
			case 'revision':
				wp_set_current_user( $admin->ID );
				add_filter( 'wp_save_post_revision_check_for_changes', '__return_false' );
				$rev = wp_save_post_revision( absint( $arg ) );
				digi_pv_out( array( 'revision' => (int) $rev, 'text' => $rev ? digi_pv_text( (int) $rev ) : '' ) );
				break;
			// Como el sitio del incidente: enlaces permanentes bonitos, portada estática y una cabecera del tema para todo el sitio.
			case 'site':
				wp_set_current_user( $admin->ID );
				update_option( 'permalink_structure', '/%postname%/' );
				flush_rewrite_rules( false );
				$front = wp_insert_post( array( 'post_title' => 'Portada', 'post_status' => 'publish', 'post_type' => 'page', 'post_content' => 'Portada del sitio' ) );
				update_option( 'show_on_front', 'page' );
				update_option( 'page_on_front', $front );
				$header = wp_insert_post( array( 'post_title' => 'Cabecera', 'post_status' => 'publish', 'post_type' => 'elementor_library' ) );
				update_post_meta( $header, '_elementor_template_type', 'header' );
				wp_set_object_terms( $header, 'header', 'elementor_library_type' );
				$document = \Elementor\Plugin::$instance->documents->get( $header );
				$document->save(
					array(
						'elements' => array(
							array(
								'id'       => 'a0a1b2c',
								'elType'   => 'container',
								'settings' => array(),
								'elements' => array(
									array( 'id' => 'a0e4f5a', 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Cabecera del sitio' ), 'elements' => array() ),
									array( 'id' => 'a0e4f5b', 'elType' => 'widget', 'widgetType' => 'icon-list', 'settings' => array(), 'elements' => array() ),
								),
							),
						),
					)
				);
				update_post_meta( $header, '_elementor_conditions', array( 'include/general' ) );
				if ( class_exists( '\\ElementorPro\\Modules\\ThemeBuilder\\Module' ) ) {
					\ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager()->get_cache()->regenerate();
				}
				digi_pv_out( array( 'front' => (int) $front, 'header' => (int) $header, 'permalink' => get_permalink( $front ) ) );
				break;
			// `keep|<n>` (límite de revisiones; vacío lo quita), `typekeep|<n>` (límite de las páginas), `putfail|1` (guardar
			// una revisión falla; vacío lo quita), `expire|<id>` (las instantáneas de la página vencen, como pasadas 24 h),
			// `touch|<id>` (la página pasa a ser más nueva que todo: su próxima revisión es la más reciente),
			// `status|<id>|<estado>`, `css|<id>` (ajustes de página con una barra invertida: `content:"\f101"`),
			// `realsave|<id>|<texto>` (un guardado normal de la página por el editor).
			case 'set':
				wp_set_current_user( $admin->ID );
				if ( 'keep' === $parts[0] ) {
					'' === ( $parts[1] ?? '' ) ? delete_option( 'digi_pv_keep' ) : update_option( 'digi_pv_keep', (int) $parts[1] );
				} elseif ( 'typekeep' === $parts[0] ) {
					'' === ( $parts[1] ?? '' ) ? delete_option( 'digi_pv_typekeep' ) : update_option( 'digi_pv_typekeep', (int) $parts[1] );
				} elseif ( 'putfail' === $parts[0] ) {
					'' === ( $parts[1] ?? '' ) ? delete_option( 'digi_pv_putfail' ) : update_option( 'digi_pv_putfail', 1 );
				} elseif ( 'touch' === $parts[0] ) {
					global $wpdb;
					$when = time() + 60;
					$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', $when ), 'post_modified' => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $when ) ) ), array( 'ID' => absint( $parts[1] ) ) );
					clean_post_cache( absint( $parts[1] ) );
				} elseif ( 'expire' === $parts[0] ) {
					foreach ( get_children( array( 'post_parent' => absint( $parts[1] ), 'post_type' => 'revision', 'post_status' => 'inherit' ) ) as $child ) {
						if ( metadata_exists( 'post', $child->ID, '_digitalisimo_preview_until' ) ) {
							update_metadata( 'post', $child->ID, '_digitalisimo_preview_until', time() - 10 );
						}
					}
				} elseif ( 'status' === $parts[0] ) {
					wp_update_post( array( 'ID' => absint( $parts[1] ), 'post_status' => sanitize_key( $parts[2] ) ) );
				} elseif ( 'css' === $parts[0] ) {
					$document = \Elementor\Plugin::$instance->documents->get( absint( $parts[1] ) );
					$document->save( array( 'settings' => array( 'post_status' => get_post_status( absint( $parts[1] ) ), 'custom_css' => 'selector h2:before{content:"\\f101"}' ) ) );
				} elseif ( 'realsave' === $parts[0] ) {
					$document = \Elementor\Plugin::$instance->documents->get( absint( $parts[1] ) );
					$document->save( array( 'settings' => array( 'post_status' => get_post_status( absint( $parts[1] ) ) ), 'elements' => digi_pv_elements( (string) ( $parts[2] ?? '' ) ) ) );
				}
				digi_pv_out( array( 'ok' => true, 'css' => isset( $parts[1] ) ? get_post_meta( absint( $parts[1] ), '_elementor_page_settings', true ) : null ) );
				break;
			case 'state':
				$id    = absint( $arg );
				$autos = array();
				$revs  = array();
				foreach ( get_children( array( 'post_parent' => $id, 'post_type' => 'revision', 'post_status' => 'inherit', 'orderby' => 'ID', 'order' => 'ASC' ) ) as $child ) {
					$row = array( 'id' => (int) $child->ID, 'modified' => $child->post_modified_gmt, 'text' => digi_pv_text( (int) $child->ID ), 'author' => (int) $child->post_author, 'snapshot' => (int) get_metadata( 'post', $child->ID, '_digitalisimo_preview_until', true ), 'sealed' => count( (array) get_metadata( 'post', $child->ID, '_digitalisimo_preview_site', false ) ), 'css' => get_metadata( 'post', $child->ID, '_elementor_page_settings', true ) );
					if ( wp_is_post_autosave( $child ) ) {
						$autos[] = $row;
					} else {
						$revs[] = $row;
					}
				}
				digi_pv_out( array( 'status' => get_post_status( $id ), 'permalink' => get_permalink( $id ), 'modified' => get_post( $id )->post_modified_gmt, 'text' => digi_pv_text( $id ), 'assets' => get_post_meta( $id, '_elementor_page_assets', true ), 'autosaves' => $autos, 'revisions' => $revs, 'puts' => (int) get_option( 'digi_pv_puts_' . $id, 0 ) ) );
				break;
		}
		digi_pv_out( array( 'error' => 'paso desconocido' ), 400 );
	},
	99
);
