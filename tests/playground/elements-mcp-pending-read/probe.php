<?php
/**
 * Sonda del ensayo de la lectura de cambios pendientes de DIGITALÍSIMO Elements (mu-plugin que copia setup.php).
 *
 * - Sin red hacia fuera y sin correo.
 * - `?digi_pr=<paso>&token=<token>` (el token de /digi-probe/token.txt): `ping`; `users` (contraseña de aplicación de
 *   la administradora en /digi-probe/secrets.json); `state&id=<id>` (el estado, `post_modified_gmt` y los ids de la
 *   `_elementor_data` de la entrada y del autoguardado de la administradora, leídos de la base, sin caché).
 * Los avisos de PHP de los módulos propios (modules/digitalisimo-*) van a /digi-probe/php-errors.log.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const DIGI_PR_DIR = '/digi-probe';

register_shutdown_function(
	static function () {
		$e = error_get_last();
		if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			file_put_contents( DIGI_PR_DIR . '/fatal.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . ' ' . $e['message'] . ' en ' . $e['file'] . ':' . $e['line'] . "\n", FILE_APPEND );
		}
	}
);
set_error_handler(
	static function ( $severity, $message, $file, $line ) {
		if ( false !== strpos( (string) $file, 'modules/digitalisimo-' ) ) {
			file_put_contents( DIGI_PR_DIR . '/php-errors.log', ( $_SERVER['REQUEST_URI'] ?? '' ) . " · PHP $severity: $message en $file:$line\n", FILE_APPEND );
		}
		return false;
	}
);
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$host = wp_parse_url( (string) $url, PHP_URL_HOST );
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		return $host && $host !== $home && '127.0.0.1' !== $host && 'localhost' !== $host ? new WP_Error( 'digi_pr_offline', 'Sin red en el ensayo.' ) : $pre;
	},
	10,
	3
);
add_filter( 'pre_wp_mail', '__return_true' );
add_filter( 'wp_is_application_passwords_available', '__return_true' );

function digi_pr_out( array $data, int $status = 200 ) {
	status_header( $status );
	header( 'Content-Type: application/json; charset=utf-8' );
	echo wp_json_encode( $data );
	exit;
}

/** Los ids de la `_elementor_data` de una entrada, leída directo de la base (sin caché de objetos). */
function digi_pr_ids( int $id ): array {
	global $wpdb;
	$raw  = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_elementor_data' LIMIT 1", $id ) );
	$tree = json_decode( (string) $raw, true );
	$ids  = array();
	$walk = static function ( $nodes ) use ( &$walk, &$ids ) {
		foreach ( (array) $nodes as $node ) {
			if ( isset( $node['id'] ) ) {
				$ids[] = (string) $node['id'];
			}
			$walk( $node['elements'] ?? array() );
		}
	};
	$walk( is_array( $tree ) ? $tree : array() );
	return $ids;
}

function digi_pr_state( int $id ): array {
	global $wpdb;
	$row      = $wpdb->get_row( $wpdb->prepare( "SELECT post_status, post_modified_gmt FROM {$wpdb->posts} WHERE ID = %d", $id ), ARRAY_A );
	$admin    = get_user_by( 'login', 'admin' );
	$autosave = wp_get_post_autosave( $id, $admin->ID );
	$auto_gmt = $autosave ? $wpdb->get_var( $wpdb->prepare( "SELECT post_modified_gmt FROM {$wpdb->posts} WHERE ID = %d", $autosave->ID ) ) : null;
	return array(
		'id'         => $id,
		'status'     => $row['post_status'] ?? null,
		'modified'   => $row['post_modified_gmt'] ?? null,
		'ids'        => digi_pr_ids( $id ),
		'autosave'   => $autosave ? (int) $autosave->ID : 0,
		'auto_gmt'   => $auto_gmt,
		'auto_ids'   => $autosave ? digi_pr_ids( (int) $autosave->ID ) : array(),
		'fix_loaded' => class_exists( '\Digitalisimo\Elements\Mcp\Pending_Read', false ),
	);
}

add_action(
	'wp_loaded',
	static function () {
		if ( ! isset( $_GET['digi_pr'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$token = trim( (string) @file_get_contents( DIGI_PR_DIR . '/token.txt' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( '' === $token || ! isset( $_GET['token'] ) || ! hash_equals( $token, (string) $_GET['token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput
			digi_pr_out( array( 'error' => 'token' ), 403 );
		}
		$step  = sanitize_key( wp_unslash( $_GET['digi_pr'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$admin = get_user_by( 'login', 'admin' );
		switch ( $step ) {
			case 'ping':
				digi_pr_out( array( 'ready' => true, 'wp' => $GLOBALS['wp_version'], 'php' => PHP_VERSION, 'abilities' => function_exists( 'wp_register_ability' ) ) );
				break;
			case 'users':
				require_once ABSPATH . 'wp-admin/includes/user.php';
				$created = WP_Application_Passwords::create_new_application_password( $admin->ID, array( 'name' => 'digi-pr' ) );
				if ( is_wp_error( $created ) ) {
					digi_pr_out( array( 'error' => $created->get_error_message() ), 500 );
				}
				file_put_contents( DIGI_PR_DIR . '/secrets.json', wp_json_encode( array( 'password:admin' => $created[0] ) ) );
				digi_pr_out( array( 'users' => array( 'admin' => $admin->ID ) ) );
				break;
			case 'state':
				digi_pr_out( digi_pr_state( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				break;
		}
		digi_pr_out( array( 'error' => 'paso desconocido' ), 400 );
	}
);
