<?php
/** Lo común de las sondas probe.php (un sitio) y red.php (una red): contar, llamar a las Abilities y comparar opciones. */
ini_set( 'memory_limit', '1024M' );
$out    = __DIR__ . '/result.json'; // En la carpeta montada.
$checks = 0;
$failed = array();
$w_info = array();
function w_check( $ok, $msg ) {
	global $checks, $failed;
	++$checks;
	if ( ! $ok ) {
		$failed[] = $msg;
	}
}
function w_say( $v ) {
	if ( is_wp_error( $v ) ) {
		return 'WP_Error ' . $v->get_error_code() . ': ' . $v->get_error_message();
	}
	return substr( (string) wp_json_encode( $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 0, 700 );
}
register_shutdown_function(
	function () use ( $out ) {
		global $checks, $failed, $w_info;
		$err = error_get_last();
		if ( $err && in_array( $err['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			$failed[] = 'Error fatal: ' . $err['message'] . ' en ' . $err['file'] . ':' . $err['line'];
		}
		file_put_contents( $out, wp_json_encode( array( 'wp' => get_bloginfo( 'version' ), 'checks' => $checks, 'failures' => count( $failed ), 'failed' => $failed, 'info' => $w_info ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}
);

/** Una llamada a la Ability, con su permiso; como la haría un cliente de fuera del chat. */
function w_do( $tool, array $in ) {
	$ab = wp_get_ability( 'digitalisimo-ia/admin-' . $tool );
	if ( ! $ab ) {
		return new WP_Error( 'sin_ability', 'No existe digitalisimo-ia/admin-' . $tool );
	}
	$ok = $ab->check_permissions( $in );
	if ( true !== $ok ) {
		return is_wp_error( $ok ) ? $ok : new WP_Error( 'negado', 'Permiso negado' );
	}
	return $ab->execute( $in );
}
/** ¿La respuesta es el primer paso (aviso y código, sin hacer nada)? */
function w_asks( $r ) {
	return is_array( $r ) && ! empty( $r['needs_confirmation'] ) && ! empty( $r['confirm_code'] );
}
/** Segundo paso con el código del primero. */
function w_yes( $tool, array $in, $r ) {
	return w_asks( $r ) ? w_do( $tool, $in + array( 'confirm_code' => $r['confirm_code'] ) ) : $r;
}
/** Llama y, si pide el segundo paso, lo da (para lo que no se está probando en detalle). */
function w_run( $tool, array $in ) {
	return w_yes( $tool, $in, w_do( $tool, $in ) );
}
function w_ok( $r ) {
	return is_array( $r ) && ! empty( $r['ok'] ) && empty( $r['needs_confirmation'] );
}
/** Todas las opciones del sitio menos lo temporal y los registros propios: para «deshacer deja todo idéntico». */
// Las llaves que WordPress genera solo la primera vez que firma algo (si wp-config.php no las trae) no cuentan.
function w_opts() {
	global $wpdb;
	wp_cache_flush();
	$rows = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name NOT LIKE '\\_transient%' AND option_name NOT LIKE '\\_site\\_transient%' AND option_name NOT LIKE 'digitalisimo\\_%' AND option_name NOT IN ( 'cron', 'rewrite_rules', 'auth_key', 'auth_salt', 'logged_in_key', 'logged_in_salt', 'nonce_key', 'nonce_salt', 'secure_auth_key', 'secure_auth_salt' )", ARRAY_A );
	$all  = array();
	foreach ( $rows as $row ) {
		$all[ $row['option_name'] ] = $row['option_value'];
	}
	ksort( $all );
	return $all;
}
function w_diff( array $a, array $b ) {
	$keys = array();
	foreach ( array_unique( array_merge( array_keys( $a ), array_keys( $b ) ) ) as $k ) {
		if ( ( $a[ $k ] ?? null ) !== ( $b[ $k ] ?? null ) ) {
			$keys[] = $k;
		}
	}
	return implode( ', ', $keys );
}
function w_section( $name, callable $run ) {
	try {
		$run();
	} catch ( \Throwable $e ) {
		w_check( false, $name . ': excepción ' . get_class( $e ) . ': ' . $e->getMessage() . ' en ' . basename( $e->getFile() ) . ':' . $e->getLine() );
	}
}
