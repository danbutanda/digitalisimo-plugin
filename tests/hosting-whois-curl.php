<?php
// Consulta WHOIS: el corte de TLS de Verisign con cURL de verdad (hallazgo del 2026-12-29). Verisign contesta «no existe» con
// un 404 vacío, sin Content-Length, y cierra sin el aviso de TLS; cURL con OpenSSL 3 lo da por error 56 y WordPress descarta
// la respuesta: un .com libre salía como «no pudimos consultar» y a los tres se dejaba de preguntar por todo .com.
// Un servidor local (tests/fixtures/hosting-whois-tls.py) corta igual; el transporte de aquí repite el orden de
// WpOrg\Requests\Transport\Curl (http_api_curl → curl_exec → requests-curl.after_send → error). No sale a la red.
// Necesita PHP con cURL, python3 y openssl: en la CI es obligatorio; en el PHP de wasm se salta con un aviso.
// REAL=1 agrega dos consultas reales a Verisign (un .com libre y uno registrado), sin el respaldo del puerto 43.
// Uso: php tests/hosting-whois-curl.php
require __DIR__ . '/fixtures/hosting-wp.php';
$GLOBALS['real_transients'] = 1; $GLOBALS['transients'] = array();
function get_temp_dir() { return rtrim( sys_get_temp_dir(), '/' ) . '/'; }
function wp_nonce_tick( $a = -1 ) { return 1; }
function wp_remote_retrieve_header( $r, $h ) { return is_array( $r ) ? ( $r['headers'][ strtolower( $h ) ] ?? '' ) : ''; }
$L = 'Digitalisimo_Hosting_Whois_Lookup';

/** cURL como lo usa WordPress. */
function wp_safe_remote_get( $url, $args = array() ) {
	$h = curl_init( $url ); $headers = array(); $body = '';
	curl_setopt_array( $h, array( CURLOPT_TIMEOUT => $args['timeout'], CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1, CURLOPT_USERAGENT => $args['user-agent'],
		CURLOPT_HTTPHEADER => array( 'Accept: ' . $args['headers']['Accept'], 'Connection: close' ),
		CURLOPT_HEADERFUNCTION => function ( $h, $line ) use ( &$headers ) { $p = explode( ':', $line, 2 ); if ( 2 === count( $p ) ) $headers[ strtolower( trim( $p[0] ) ) ] = trim( $p[1] ); return strlen( $line ); },
		CURLOPT_WRITEFUNCTION => function ( $h, $x ) use ( &$body ) { $body .= $x; return strlen( $x ); } ) );
	do_action( 'http_api_curl', $h, $args, $url );
	if ( ! empty( $GLOBALS['tls'] ) ) curl_setopt_array( $h, array( CURLOPT_CAINFO => $GLOBALS['tls']['cert'], CURLOPT_CONNECT_TO => array( '::127.0.0.1:' . $GLOBALS['tls']['port'] ) ) );
	curl_exec( $h );
	do_action( 'requests-curl.after_send' );
	$n = curl_errno( $h ); $GLOBALS['errno'] = $n; $GLOBALS['gets']++;
	return $n ? new WP_Error( 'http_request_failed', 'cURL error ' . $n . ': ' . curl_error( $h ) ) : array( 'response' => array( 'code' => (int) curl_getinfo( $h, CURLINFO_HTTP_CODE ) ), 'headers' => $headers, 'body' => $body );
}
$need = array_filter( array( 'la extensión cURL de PHP' => function_exists( 'curl_init' ) && defined( 'CURLOPT_CONNECT_TO' ), 'proc_open' => function_exists( 'proc_open' ) && false === stripos( PHP_OS_FAMILY . php_uname(), 'wasm' ) && false === stripos( php_uname(), 'emscripten' ), 'python3' => is_file( '/usr/bin/python3' ), 'openssl' => is_file( '/usr/bin/openssl' ) ), function ( $x ) { return ! $x; } );
if ( $need && getenv( 'CI' ) ) check( false, 'La CI necesita ' . implode( ', ', array_keys( $need ) ) . ' para esta prueba' );
if ( $need ) { echo 'AVISO: se salta la prueba del corte de TLS (falta ' . implode( ', ', array_keys( $need ) ) . ").\n"; exit( 0 ); }

$dir = rtrim( sys_get_temp_dir(), '/' ) . '/digi-whois-tls-' . getmypid();
mkdir( $dir, 0700 );
exec( 'openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj /CN=rdap.verisign.com -addext subjectAltName=DNS:rdap.verisign.com -keyout ' . escapeshellarg( "$dir/k.pem" ) . ' -out ' . escapeshellarg( "$dir/c.pem" ) . ' 2>&1', $out, $rc );
$proc = proc_open( array( '/usr/bin/python3', __DIR__ . '/fixtures/hosting-whois-tls.py', "$dir/c.pem", "$dir/k.pem" ), array( 1 => array( 'pipe', 'w' ) ), $pipes );
register_shutdown_function( function () use ( $proc, $dir ) { proc_terminate( $proc, 9 ); foreach ( glob( "$dir/*" ) as $f ) unlink( $f ); rmdir( $dir ); } );
$port = (int) fgets( $pipes[1] );
check( 0 === $rc && $port > 0, 'El servidor de la prueba arrancó' );
$GLOBALS['tls'] = array( 'cert' => "$dir/c.pem", 'port' => $port );

$map = array( 'com' => 'https://rdap.verisign.com/com/v1/' ); for ( $i = 0; $i < 400; $i++ ) $map[ 'relleno' . $i ] = 'https://rdap.relleno.test/';
update_site_option( $L::DIRECTORY, array( 'at' => time(), 'map' => $map ) );
add_filter( 'digitalisimo_hosting_whois_ips', $ips = function () { return array( '93.184.216.34' ); } );
// Sin respaldo ni DNS: aquí se mira sólo lo que se entiende de cURL.
$GLOBALS['w43'] = 0;
add_filter( 'digitalisimo_hosting_whois_pre', function () { $GLOBALS['w43']++; return array( 'error' => 'big' ); } );
add_filter( 'digitalisimo_hosting_whois_pre_dns', function () { return array(); } );
function look( $d ) { $GLOBALS['errno'] = -1; return Digitalisimo_Hosting_Whois_Lookup::lookup( $d )['status']; }

$GLOBALS['gets'] = 0;
// El corte sin aviso da 56 según la versión de cURL (la 8.5 de Ubuntu 24.04 lo perdona; la de Verisign lo dio con OpenSSL
// 3.5.5): el reinicio de la conexión lo da siempre.
for ( $i = 1; $i <= 4; $i++ ) check( 'available' === look( "libre$i.com" ) && in_array( $GLOBALS['errno'], array( 0, 56 ), true ), "404 vacío de RDAP cortado sin aviso: libre$i.com está libre (cURL {$GLOBALS['errno']})" );
for ( $i = 1; $i <= 4; $i++ ) {
	$got = look( "reinicio$i.com" );
	check( 56 === $GLOBALS['errno'], 'El servidor reproduce el error 56 de cURL · ' . $GLOBALS['errno'] );
	check( 'available' === $got, "404 vacío de RDAP con error 56: reinicio$i.com está libre · $got" );
}
check( 0 === $GLOBALS['w43'], 'Y no hace falta el respaldo' );
check( 'registered' === look( 'registrado.com' ), 'Después de varios cortes, .com no está en pausa y uno registrado sale bien' );
foreach ( array( 'cortado' => '200 a medias', 'vacio200' => '200 vacío', 'pagina' => '404 que no es de RDAP', 'sintipo' => '404 sin tipo', 'amedias' => '404 con el cuerpo a medias', 'prometido' => '404 que anunció un cuerpo y no lo mandó', 'averia' => '503' ) as $d => $what ) {
	check( 'error' === look( $d . '.com' ), "$what y cortado: no se da por libre (cURL {$GLOBALS['errno']})" );
}
$n = $GLOBALS['gets']; check( 'registered' === look( 'registrado.com' ) && $n + 1 === $GLOBALS['gets'], 'Un registro que contesta cortado no se da por caído' );
check( $GLOBALS['w43'] >= 7, 'Lo que no se entiende de un .com sí se intenta por el respaldo' );
$GLOBALS['tls']['cert'] = '/etc/ssl/certs/ca-certificates.crt'; check( 'error' === look( 'libre9.com' ), 'Con un certificado que no es de confianza no se cree nada, tampoco un 404 vacío' );

if ( getenv( 'REAL' ) ) {
	$GLOBALS['tls'] = null; $GLOBALS['transients'] = array(); $GLOBALS['hooks']['digitalisimo_hosting_whois_ips'] = array();
	foreach ( array( 'zzqx-no-existe-7781.com' => 'available', 'example.com' => 'registered' ) as $d => $want ) { $got = look( $d ); echo "REAL · $d: $got (cURL {$GLOBALS['errno']}, " . curl_version()['ssl_version'] . ")\n"; check( $want === $got, "Verisign de verdad: $d" ); sleep( 4 ); }
}
echo "Consulta WHOIS con cURL real: {$GLOBALS['checks']} comprobaciones correctas.\n";
