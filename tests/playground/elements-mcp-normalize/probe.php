<?php
/**
 * Sonda del ensayo de la normalización de entradas del MCP de DIGITALÍSIMO Elements (mu-plugin que copia setup.php).
 *
 * - Sin red hacia fuera y sin correo.
 * - `?digi_nz=<paso>&token=<token>` (el token de /digi-probe/token.txt): `ping`; `users` (contraseña de aplicación de
 *   la administradora en /digi-probe/secrets.json); `attachment` (un adjunto de imagen de la biblioteca, sin archivo);
 *   `tree&id=<id>` (la `_elementor_data` de la entrada, leída de la base, sin caché).
 * Los avisos de PHP de los módulos propios (modules/digitalisimo-*) van a /digi-probe/php-errors.log.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const DIGI_NZ_DIR = '/digi-probe';

register_shutdown_function(
	static function () {
		$e = error_get_last();
		if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			file_put_contents( DIGI_NZ_DIR . '/fatal.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . ' ' . $e['message'] . ' en ' . $e['file'] . ':' . $e['line'] . "\n", FILE_APPEND );
		}
	}
);
set_error_handler(
	static function ( $severity, $message, $file, $line ) {
		if ( false !== strpos( (string) $file, 'modules/digitalisimo-' ) ) {
			file_put_contents( DIGI_NZ_DIR . '/php-errors.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . " · PHP $severity: $message en $file:$line\n", FILE_APPEND );
		}
		return false;
	}
);
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$host = wp_parse_url( (string) $url, PHP_URL_HOST );
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		return $host && $host !== $home && '127.0.0.1' !== $host && 'localhost' !== $host ? new WP_Error( 'digi_nz_offline', 'Sin red en el ensayo.' ) : $pre;
	},
	10,
	3
);
add_filter( 'pre_wp_mail', '__return_true' );
add_filter( 'wp_is_application_passwords_available', '__return_true' );

function digi_nz_out( array $data, int $status = 200 ) {
	status_header( $status );
	header( 'Content-Type: application/json; charset=utf-8' );
	echo wp_json_encode( $data );
	exit;
}

add_action(
	'wp_loaded',
	static function () {
		if ( ! isset( $_GET['digi_nz'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$token = trim( (string) @file_get_contents( DIGI_NZ_DIR . '/token.txt' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( '' === $token || ! isset( $_GET['token'] ) || ! hash_equals( $token, (string) $_GET['token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput
			digi_nz_out( array( 'error' => 'token' ), 403 );
		}
		$step  = sanitize_key( wp_unslash( $_GET['digi_nz'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$admin = get_user_by( 'login', 'admin' );
		switch ( $step ) {
			case 'ping':
				digi_nz_out( array( 'ready' => true, 'wp' => $GLOBALS['wp_version'], 'php' => PHP_VERSION, 'fix' => class_exists( '\Digitalisimo\Elements\Mcp\Input_Normalize', false ) ) );
				break;
			case 'users':
				require_once ABSPATH . 'wp-admin/includes/user.php';
				$created = WP_Application_Passwords::create_new_application_password( $admin->ID, array( 'name' => 'digi-nz' ) );
				if ( is_wp_error( $created ) ) {
					digi_nz_out( array( 'error' => $created->get_error_message() ), 500 );
				}
				file_put_contents( DIGI_NZ_DIR . '/secrets.json', wp_json_encode( array( 'password:admin' => $created[0] ) ) );
				digi_nz_out( array( 'users' => array( 'admin' => $admin->ID ) ) );
				break;
			case 'attachment':
				$id = wp_insert_attachment(
					array(
						'post_title'     => 'Foto de ensayo',
						'post_mime_type' => 'image/jpeg',
						'post_status'    => 'inherit',
						'guid'           => home_url( '/wp-content/uploads/ensayo.jpg' ),
					),
					'ensayo.jpg'
				);
				digi_nz_out( array( 'id' => (int) $id ) );
				break;
			case 'tree':
				global $wpdb;
				$id  = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$raw = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_elementor_data' LIMIT 1", $id ) );
				digi_nz_out( array( 'tree' => json_decode( (string) $raw, true ) ) );
				break;
		}
		digi_nz_out( array( 'error' => 'paso desconocido' ), 400 );
	}
);
