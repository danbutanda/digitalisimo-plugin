<?php
// Consulta WHOIS pública (pedido del propietario del 2026-12-29: «quiero que en .lat me pongas una landing page para hacer
// búsquedas whois»), sin WordPress ni salir a la red: el directorio de IANA y los RDAP se simulan por pre_http_request, el
// puerto 43 y el DNS por los filtros de la consulta; las respuestas son las de tests/fixtures/whois/.
//   W1  lo escrito: dominio completo, IDN, subdominios, extensiones sueltas y textos imposibles;
//   W2  RDAP registrado: registrador, fechas con días, DNS, DNSSEC y estados explicados, sin datos del titular;
//   W3  sin registrar: sólo con una respuesta inequívoca del registro (404 de RDAP);
//   W4  un fallo NUNCA es «disponible»: red, 5xx, 403, HTML, vacío, truncado, otro dominio, límite del registro;
//   W5  sin fechas (.br), IDN y respuesta maliciosa;  W6  .mx y .com.mx por el puerto 43, y los demás de la tabla;
//   W7  puerto 43 bloqueado: el DNS sólo puede decir «registrado», nunca «disponible»;
//   W8  extensión sin consulta pública frente a directorio que no cargó; W9 directorio: caché, vieja y entradas malas;
//   W10 a quién se consulta: sólo https a servidores permitidos, sin redirecciones a otros ni a redes internas;
//   W11 límites, pausa de un registro caído y caché sin el nombre consultado; W12 permiso; W13 ofertas reales;
//   W14 marcado, shortcode, elemento atómico y noindex;  W15 lectura del puerto 43 (lenta y gigante);
//   W16 la revisión del 2026-12-29: .com y .net con respaldo por el puerto 43, 404 dudosos, cupo por registro y por red
//       IPv6, visitantes tras un proxy, transferencias imposibles, sufijos de país, sesión iniciada y estados contradictorios.
// El corte de TLS de Verisign (error 56 de cURL) se prueba con cURL real en tests/hosting-whois-curl.php.
// Uso: php tests/hosting-whois.php
require __DIR__ . '/fixtures/hosting-wp.php';
$GLOBALS['real_transients'] = 1; $GLOBALS['transients'] = array();
function wp_verify_nonce( $n, $a ) { return 'n:' . $a === $n ? 1 : false; }
function wp_nonce_tick( $a = -1 ) { return (int) ( $GLOBALS['tick'] ?? 100 ); }
function get_temp_dir() { return rtrim( sys_get_temp_dir(), '/' ) . '/'; }
function home_url( $p = '' ) { return 'https://tienda.test' . $p; }
function rest_url( $p = '' ) { return 'https://tienda.test/wp-json/' . $p; }
function get_permalink( $id ) { return 'https://tienda.test/?product=' . (int) $id; }
function get_woocommerce_currency_symbol() { return '&#36;'; }
function wc_get_price_to_display( $p, $args = array() ) { return (float) ( $args['price'] ?? $p->get_price() ); }
function wp_safe_remote_get( $url, $args = array() ) { return wp_remote_get( $url, $args + array( 'reject_unsafe_urls' => true ) ); }
function wp_remote_retrieve_header( $r, $h ) { return is_array( $r ) ? ( $r['headers'][ strtolower( $h ) ] ?? '' ) : ''; }
function drop_filter( $hook, $cb ) { foreach ( $GLOBALS['hooks'][ $hook ][10] ?? array() as $i => $x ) if ( $x[0] === $cb ) unset( $GLOBALS['hooks'][ $hook ][10][ $i ] ); }
$GLOBALS['assets'] = array();
function wp_enqueue_style( $h ) { $GLOBALS['assets']['style'][ $h ] = 1; } function wp_enqueue_script( $h ) { $GLOBALS['assets']['script'][ $h ] = 1; }
function wp_register_style( $h, $src = '' ) { $GLOBALS['assets']['reg'][ $h ] = $src; } function wp_register_script( $h, $src = '' ) { $GLOBALS['assets']['reg'][ $h ] = $src; }
function wp_script_is( $h, $what = 'enqueued' ) { return 'registered' === $what ? isset( $GLOBALS['assets']['reg'][ $h ] ) : isset( $GLOBALS['assets']['script'][ $h ] ); }
function wp_style_is( $h, $what = 'enqueued' ) { return isset( $GLOBALS['assets']['style'][ $h ] ); }
function wp_add_inline_script( $h, $js, $pos = 'after' ) { $GLOBALS['assets']['inline'][ $h ][] = $js; }
class Digi_Test_Request {
	public $p; public $h;
	public function __construct( $p, $h = array() ) { $this->p = $p; $this->h = $h; }
	public function get_param( $k ) { return $this->p[ $k ] ?? null; }
	public function get_header( $k ) { return $this->h[ strtolower( $k ) ] ?? null; }
}
check( is_file( __DIR__ . '/../digitalisimo-hosting/includes/class-hosting-whois.php' ) && class_exists( 'Digitalisimo_Hosting_Whois' ), 'Existe la consulta WHOIS (includes/class-hosting-whois.php) y el plugin la carga' );
$W = 'Digitalisimo_Hosting_Whois'; $L = 'Digitalisimo_Hosting_Whois_Lookup';
function sample( $f ) { return file_get_contents( __DIR__ . '/fixtures/whois/' . $f ); }

// ── La red simulada ───────────────────────────────────────────────────────────────────────────────────────────
$GLOBALS['net'] = array(); $GLOBALS['w43'] = array(); $GLOBALS['ns'] = array(); $GLOBALS['asked'] = array();
/** El directorio de IANA con las formas que trae (y unas malas); se rellena porque uno corto se rechaza. */
function directory_json() {
	$s = array(
		array( array( 'com' ), array( 'https://rdap.verisign.com/com/v1/' ) ),
		array( array( 'lat' ), array( 'https://rdap.centralnic.com/lat/' ) ),
		array( array( 'store', 'online' ), array( 'https://rdap.radix.host/rdap/' ) ),
		array( array( 'br' ), array( 'https://rdap.registro.br/' ) ),
		array( array( 'kg' ), array( 'http://rdap.cctld.kg/' ) ),
		array( array( 'dos' ), array( 'http://rdap.dos.test/', 'https://rdap.dos.test/' ) ),
		array( array( 'interna' ), array( 'https://127.0.0.1/' ) ), array( array( 'puerto' ), array( 'https://rdap.puerto.test:8443/' ) ),
		array( array( 'clave' ), array( 'https://u:p@rdap.clave.test/' ) ), array( array( 'archivo' ), array( 'file:///etc/passwd' ) ),
		array( array( '../x', 'MAL O' ), array( 'https://rdap.mal.test/' ) ), array( array( 'privada' ), array( 'https://rdap.privada.test/' ) ),
	);
	for ( $i = 0; $i < 400; $i++ ) $s[] = array( array( 'relleno' . $i ), array( 'https://rdap.relleno.test/' ) );
	return json_encode( array( 'version' => '1.0', 'services' => $s ) );
}
function answer( $code, $body = '', $type = 'application/rdap+json', $headers = array() ) { return array( 'response' => array( 'code' => $code ), 'body' => $body, 'headers' => array( 'content-type' => $type ) + $headers ); }
const IANA = 'https://data.iana.org/rdap/dns.json';
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$GLOBALS['asked'][] = $url; $GLOBALS['last_args'] = $args;
	return $GLOBALS['net'][ $url ] ?? new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
}, 10, 3 );
add_filter( 'digitalisimo_hosting_whois_ips', function ( $ips, $host ) { return $GLOBALS['ips'][ $host ] ?? array( '93.184.216.34' ); }, 10, 2 );
add_filter( 'digitalisimo_hosting_whois_pre', function ( $pre, $host, $query ) { $GLOBALS['asked'][] = "whois://$host/$query"; return $GLOBALS['w43'][ $query ] ?? array( 'error' => 'network' ); }, 10, 3 );
add_filter( 'digitalisimo_hosting_whois_pre_dns', function ( $pre, $domain ) { $GLOBALS['asked'][] = "dns://$domain"; return $GLOBALS['ns'][ $domain ] ?? array(); }, 10, 2 );
function fresh() { $GLOBALS['transients'] = array(); $GLOBALS['asked'] = array(); }
function ask( $q ) { return Digitalisimo_Hosting_Whois::search( $q ); }
function status( $q ) { $r = ask( $q ); return is_wp_error( $r ) ? $r->code : $r['status']; }
function rdap( $domain, $answer ) {
	$b = array( 'com' => 'https://rdap.verisign.com/com/v1/', 'lat' => 'https://rdap.centralnic.com/lat/', 'store' => 'https://rdap.radix.host/rdap/', 'br' => 'https://rdap.registro.br/', 'io' => 'https://rdap.identitydigital.services/rdap/' );
	$GLOBALS['net'][ $b[ substr( strrchr( $domain, '.' ), 1 ) ] . 'domain/' . $domain ] = $answer;
}
/** Nada del titular, en ninguna parte de la respuesta. */
function no_owner( $r, $what ) {
	$j = json_encode( $r, JSON_UNESCAPED_UNICODE ); $found = array();
	foreach ( array( 'Titular', 'titular@', 'Calle Privada', '5500001234', 'correo-titular', '01234', 'abuse@', '5550001111', 'CON000031823' ) as $x ) if ( false !== strpos( $j, $x ) ) $found[] = $x;
	check( ! $found, "$what: la respuesta no lleva datos del titular ni de contactos · " . implode( ', ', $found ) );
}
$GLOBALS['net'][ IANA ] = answer( 200, directory_json(), 'application/json' );
// Fecha fija para los días que faltan.
add_filter( 'digitalisimo_hosting_whois_now', function () { return $GLOBALS['now'] ?? gmmktime( 12, 0, 0, 12, 29, 2026 ); } );

// ── W1. Lo escrito ────────────────────────────────────────────────────────────────────────────────────────────
foreach ( array( '', '   ', 'ejemplo', '-malo.com', 'malo-.com', 'mal_nombre.com', 'www.sub.ejemplo.com', 'com.mx', 'gob.ar', '127.0.0.1', 'localhost', 'ejemplo.com:43', 'ejemplo.123', str_repeat( 'a', 64 ) . '.com', str_repeat( 'a', 400 ) ) as $bad ) {
	$r = ask( $bad );
	check( is_wp_error( $r ) && 'digitalisimo_whois_invalid' === $r->code && '' !== $r->message, 'W1 no se consulta «' . substr( $bad, 0, 30 ) . '»' );
}
check( false !== strpos( ask( 'ejemplo' )->message, 'extensión' ), 'W1 sin extensión se pide el dominio completo' );
foreach ( array( "ejemplo.com\r\nHELP", '<script>.com', "ejemplo.com%0d%0aHELP", "ejemplo.com\0.mx" ) as $bad ) ask( $bad );
check( array() === preg_grep( '#[\s%<>]|HELP#', $GLOBALS['asked'] ), 'W1 nada con saltos de línea, etiquetas o códigos llega a la red · ' . json_encode( $GLOBALS['asked'] ) );
fresh(); rdap( 'ejemplo.com', answer( 200, sample( 'rdap-com.json' ) ) );
$r = ask( '  https://WWW.Ejemplo.COM/ruta?x=1 ' );
check( ! is_wp_error( $r ) && 'ejemplo.com' === $r['domain'], 'W1 una dirección completa se limpia hasta el dominio' );

// ── W2. Registrado por RDAP ───────────────────────────────────────────────────────────────────────────────────
check( 'registered' === $r['status'] && 'Registrador Ejemplo, Inc.' === $r['registrar'], 'W2 registrado, con su registrador' );
check( '29 de julio de 1996' === $r['created']['text'] && '19 de octubre de 2027' === $r['expires']['text'] && '14 de diciembre de 2026' === $r['updated']['text'], 'W2 las tres fechas en español · ' . json_encode( array( $r['created'], $r['expires'], $r['updated'] ), JSON_UNESCAPED_UNICODE ) );
check( 294 === $r['expires']['days'] && 'Faltan 294 días' === $r['expires']['days_text'], 'W2 días que faltan · ' . json_encode( $r['expires'] ) );
check( array( 'a.dns-ejemplo.net', 'b.dns-ejemplo.net', 'ns1.ejemplo.com' ) === $r['nameservers'], 'W2 servidores DNS' );
check( 'on' === $r['dnssec']['state'] && '' !== $r['dnssec']['text'], 'W2 DNSSEC activo' );
$titles = array_column( $r['states'], 'title' );
check( 3 === count( $titles ) && $titles === array_unique( $titles ), 'W2 los estados se explican una vez, aunque los pongan el registrador y el registro · ' . json_encode( $titles, JSON_UNESCAPED_UNICODE ) );
foreach ( $r['states'] as $s ) check( strlen( $s['text'] ) > 20 && ! preg_match( '/prohibited|client|server/i', $s['title'] . $s['text'] ), 'W2 estado en palabras sencillas: ' . $s['title'] );
$tech = json_encode( $r['technical'], JSON_UNESCAPED_UNICODE );
check( false !== strpos( $tech, 'clientTransferProhibited' ) && false !== strpos( $tech, 'rdap.verisign.com' ) && false !== strpos( $tech, '4802' ), 'W2 el detalle técnico lleva servidor, estados y DS · ' . $tech );
no_owner( $r, 'W2 .com' );
$a = $GLOBALS['last_args'];
check( 0 === $a['redirection'] && true === $a['sslverify'] && $a['timeout'] <= 8 && $a['limit_response_size'] <= 524288 && ! empty( $a['reject_unsafe_urls'] ) && false === strpos( $a['user-agent'], 'tienda.test' ), 'W2 https verificado, sin redirecciones solas, con tope de tiempo y tamaño, sin decir de qué sitio viene' );
check( array() === preg_grep( '#registrador\.test#', $GLOBALS['asked'] ), 'W2 el enlace del registrador que manda el registro no se sigue' );
fresh(); rdap( 'negocio.lat', answer( 200, sample( 'rdap-lat-titular.json' ) ) );
$r = ask( 'negocio.lat' );
check( 'registered' === $r['status'] && 'Otro Registrador S.A. de C.V.' === $r['registrar'] && 'off' === $r['dnssec']['state'] && 'Faltan 7 días' === $r['expires']['days_text'] && 'soon' === $r['expires']['state'], 'W2 .lat: vence pronto · ' . json_encode( $r['expires'] ) );
no_owner( $r, 'W2 .lat con titular publicado' );
$GLOBALS['now'] = gmmktime( 12, 0, 0, 1, 5, 2027 ); check( 'Vence hoy' === ask( 'negocio.lat' )['expires']['days_text'], 'W2 los días se calculan al responder, no se guardan (vence hoy)' );
$GLOBALS['now'] = gmmktime( 12, 0, 0, 1, 4, 2027 ); check( 'Falta 1 día' === ask( 'negocio.lat' )['expires']['days_text'], 'W2 falta 1 día' );
$GLOBALS['now'] = gmmktime( 12, 0, 0, 1, 8, 2027 ); $x = ask( 'negocio.lat' )['expires']; check( 'Venció hace 3 días' === $x['days_text'] && 'past' === $x['state'], 'W2 vencido' );
unset( $GLOBALS['now'] );

// ── W3. Sin registrar ─────────────────────────────────────────────────────────────────────────────────────────
fresh(); rdap( 'libre.com', answer( 404, '' ) ); rdap( 'libre.lat', answer( 404, sample( 'rdap-404.json' ) ) ); rdap( 'libre.com.br', answer( 404, '', '' ) );
$r = ask( 'libre.com' );
check( 'available' === $r['status'] && null === $r['expires'] && array() === $r['states'], 'W3 404 vacío de Verisign: no está registrado' );
check( 'available' === status( 'libre.lat' ) && 'available' === status( 'libre.com.br' ), 'W3 404 con cuerpo RDAP (.lat) y vacío (.com.br)' );
check( false !== strpos( $r['message'], 'se confirma' ), 'W3 se avisa que la disponibilidad se confirma al registrarlo' );

// ── W4. Un fallo nunca es «disponible» ────────────────────────────────────────────────────────────────────────
$fails = array(
	'sin red (lento)' => new WP_Error( 'http_request_failed', 'cURL error 28' ), '500' => answer( 500, '' ), '502 con HTML' => answer( 502, '<html></html>', 'text/html' ), '403' => answer( 403, '' ), '400' => answer( 400, '{}' ), '429' => answer( 429, '' ),
	'404 con HTML' => answer( 404, '<html>No encontrado</html>', 'text/html' ), '404 con HTML sin tipo' => answer( 404, '<html>No encontrado</html>', '' ), '404 vacío de una página web' => answer( 404, '', 'text/html' ), '404 con JSON ajeno' => answer( 404, '{"error":"ruta"}', 'application/json' ),
	'200 vacío' => answer( 200, '' ), '200 con HTML' => answer( 200, '<html>', 'text/html' ), '200 truncado' => answer( 200, substr( sample( 'rdap-com.json' ), 0, 900 ) ), '200 de otro dominio' => answer( 200, str_replace( 'EJEMPLO.COM', 'OTRO.COM', sample( 'rdap-com.json' ) ) ),
	'200 que no es un dominio' => answer( 200, sample( 'rdap-404.json' ) ), '204' => answer( 204, '' ), 'JSON muy anidado' => answer( 200, str_repeat( '[', 5000 ) ), 'gigante' => answer( 200, '{"objectClassName":"domain","x":"' . str_repeat( 'a', 262144 ) ),
);
foreach ( $fails as $what => $ans ) {
	fresh(); rdap( 'fallo.com', $ans ); $r = ask( 'fallo.com' );
	check( ! is_wp_error( $r ) && 'error' === $r['status'] && $r['retry'], "W4 $what: «no se pudo consultar»" );
	check( ! preg_match( '/está disponible|está libre/iu', $r['headline'] . $r['message'] ) && false !== strpos( $r['message'], 'no quiere decir' ) && empty( $r['offers'] ), "W4 $what: dice que eso no significa que esté libre y no ofrece registrarlo" );
	check( ! preg_match( '/cURL|http|RDAP/i', $r['headline'] . $r['message'] ), "W4 $what: sin detalles internos" );
}

// ── W5. Sin fechas, IDN y respuesta maliciosa ─────────────────────────────────────────────────────────────────
fresh(); rdap( 'ejemplo.com.br', answer( 200, sample( 'rdap-br-sin-fechas.json' ) ) );
$r = ask( 'ejemplo.com.br' );
check( 'registered' === $r['status'] && null === $r['created'] && null === $r['expires'] && '' === $r['registrar'] && 'unknown' === $r['dnssec']['state'], 'W5 sin fechas ni registrador: registrado, y lo que falta queda sin dato (nada inventado)' );
no_owner( $r, 'W5 .br' );
fresh(); rdap( 'xn--piata-pta.com', answer( 200, sample( 'rdap-idn.json' ) ) );
check( 'registered' === status( 'xn--piata-pta.com' ), 'W5 IDN escrito como xn--' );
if ( function_exists( 'idn_to_ascii' ) ) {
	$r = ask( 'Piñata.com' );
	check( ! is_wp_error( $r ) && 'xn--piata-pta.com' === $r['domain'] && 'piñata.com' === $r['display'] && 'registered' === $r['status'], 'W5 IDN: se consulta como xn-- y se muestra con ñ' );
} else check( is_wp_error( ask( 'piñata.com' ) ), 'W5 IDN sin la extensión intl: se pide sin acentos' );
fresh(); rdap( 'malo.store', answer( 200, sample( 'rdap-malicioso.json' ) ) );
$r = ask( 'malo.store' ); $j = json_encode( $r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
check( 'registered' === $r['status'] && ! preg_match( '/<|>|javascript:|onerror=/', $j ), 'W5 maliciosa: nada de etiquetas ni javascript:' );
check( ! preg_match( '/[\x{202A}-\x{202E}\x{2066}-\x{2069}\x{0000}-\x{001F}]/u', $r['registrar'] ) && mb_strlen( $r['registrar'] ) <= 120, 'W5 maliciosa: sin controles ni texto invertido, y recortado' );
check( count( $r['nameservers'] ) <= 13 && 'ns1.valido.net' === $r['nameservers'][0] && count( $r['states'] ) <= 12 && strlen( $j ) < 12000, 'W5 maliciosa: topes de servidores, estados y tamaño · ' . strlen( $j ) );
check( null === $r['created'] && null === $r['expires'] && null === $r['updated'] && 'unknown' === $r['dnssec']['state'], 'W5 maliciosa: fechas y DNSSEC inválidos quedan sin dato' );

// ── W6. Puerto 43 ─────────────────────────────────────────────────────────────────────────────────────────────
fresh(); $GLOBALS['w43'] = array( 'ejemplo.mx' => sample( 'whois-mx.txt' ), 'negocio.com.mx' => sample( 'whois-com-mx.txt' ), 'libre.com.mx' => sample( 'whois-mx-404.txt' ), 'libre.mx' => sample( 'whois-mx-404.txt' ) );
$r = ask( 'ejemplo.mx' );
check( 'registered' === $r['status'] && 'Registry .MX' === $r['registrar'] && '15 de enero de 1997' === $r['created']['text'] && '14 de enero de 2028' === $r['expires']['text'] && '16 de diciembre de 2026' === $r['updated']['text'], 'W6 .mx: registrador y fechas de NIC México' );
check( array( 'ns1.dns-ejemplo.net', 'ns2.ejemplo.mx', 'ns5.dns-ejemplo.net' ) === $r['nameservers'] && 'off' === $r['dnssec']['state'], 'W6 .mx: DNS y sin DNSSEC · ' . json_encode( $r['nameservers'] ) );
no_owner( $r, 'W6 .mx' );
$r = ask( 'negocio.com.mx' );
check( 'registered' === $r['status'] && 'REGISTRADOR EN LINEA, S.A. DE C.V.' === $r['registrar'] && 'on' === $r['dnssec']['state'] && 'Faltan 22 días' === $r['expires']['days_text'], 'W6 .com.mx: con DNSSEC y vence pronto' );
no_owner( $r, 'W6 .com.mx' );
check( 'available' === status( 'libre.com.mx' ) && 'available' === status( 'libre.mx' ), 'W6 .mx y .com.mx sin registrar (Object_Not_Found)' );
check( in_array( 'whois://whois.mx/negocio.com.mx', $GLOBALS['asked'], true ) && ! preg_grep( '#registrador\.test#', $GLOBALS['asked'] ), 'W6 se pregunta a whois.mx y no se sigue el «Whois TCP URI» de la respuesta' );
foreach ( array( 'vacía' => '', 'límite' => "Query rate limit exceeded\r\n", 'cadena inválida' => "\r\nCadena_Invalida/Invalid_String\r\n", 'otro dominio' => str_replace( 'ejemplo.mx', 'otro.mx', sample( 'whois-mx.txt' ) ), 'cortada' => "\r\nDomain Na", 'ambas cosas' => sample( 'whois-mx.txt' ) . sample( 'whois-mx-404.txt' ), 'gigante' => array( 'error' => 'big' ) ) as $what => $body ) {
	fresh(); $GLOBALS['w43']['ejemplo.mx'] = $body; $x = status( 'ejemplo.mx' );
	check( 'ambas cosas' === $what ? 'available' !== $x : 'error' === $x, "W6 .mx, respuesta $what: nunca «disponible» · $x" );
}
fresh(); $GLOBALS['w43'] = array(
	'ejemplo.cl' => sample( 'whois-cl.txt' ), 'libre.cl' => sample( 'whois-cl-404.txt' ), 'ejemplo.pe' => sample( 'whois-pe.txt' ), 'libre.pe' => sample( 'whois-pe-404.txt' ),
	'ejemplo.do' => sample( 'whois-do.txt' ), 'libre.do' => "Domain Name: libre.do\nThe queried object does not exist: No Object Found\n",
	'ejemplo.com.ve' => sample( 'whois-ve.txt' ), 'libre.com.ve' => "%  Servidor whois\n\n%ERROR:101: no entries found\n%\n",
	'-T dn ejemplo.de' => "Domain: ejemplo.de\nNserver: ns1.dns-ejemplo.net\nNserver: ns2.dns-ejemplo.net\nStatus: connect\n", '-T dn libre.de' => "Domain: libre.de\nStatus: free\n",
	'ejemplo.it' => "\nDomain:             ejemplo.it\nStatus:             ok\nSigned:             yes\nCreated:            1997-08-27 00:00:00\nLast Update:        2026-01-16 00:46:30\nExpire Date:        2027-12-31\n\nRegistrant\n  Organization:     Persona Titular Ejemplo\n  Created:          2001-01-01 00:00:00\n\nRegistrar\n  Organization:     Registrador IT\n  Name:             REG-IT\n\nNameservers\n  ns1.dns-ejemplo.net\n  ns2.dns-ejemplo.net\n", 'libre.it' => "Domain:             libre.it\nStatus:             AVAILABLE\n",
	'ejemplo.eu' => "Domain: ejemplo.eu\nScript: LATIN\n\nRegistrant:\n        NOT DISCLOSED!\n\nTechnical:\n        Organisation: Persona Titular Ejemplo\n        Email: titular@correo-titular.test\n\nRegistrar:\n        Name: Registrador EU\n        Website: https://x.test\n\nName servers:\n        ns1.dns-ejemplo.net (192.0.2.1)\n        ns2.dns-ejemplo.net\n\nPlease visit www.eurid.eu for more info.\n", 'libre.eu' => "Domain: libre.eu\nScript: LATIN\nStatus: AVAILABLE\n",
);
$got = array();
foreach ( array( 'cl', 'pe', 'do', 'com.ve', 'de', 'it', 'eu' ) as $e ) {
	$got[ $e ] = $r = ask( 'ejemplo.' . $e );
	check( 'registered' === $r['status'] && count( $r['nameservers'] ) >= 2, "W6 .$e registrado, con sus DNS · " . json_encode( $r ) );
	no_owner( $r, "W6 .$e" );
	check( 'available' === status( 'libre.' . $e ), "W6 .$e sin registrar" );
}
check( 'Registrador Ejemplo Chile' === $got['cl']['registrar'] && 'Registrador Ejemplo Peru' === $got['pe']['registrar'] && 'Registrador Ejemplo RD' === $got['do']['registrar'] && 'NIC-VE' === $got['com.ve']['registrar'] && 'Registrador IT' === $got['it']['registrar'] && 'Registrador EU' === $got['eu']['registrar'] && '' === $got['de']['registrar'], 'W6 registrador de cada formato' );
check( '8 de febrero de 2030' === $got['cl']['expires']['text'] && null === $got['pe']['expires'] && '27 de julio de 2027' === $got['do']['expires']['text'] && '31 de diciembre de 2034' === $got['com.ve']['expires']['text'] && '7 de julio de 2026' === $got['com.ve']['updated']['text'] && '27 de agosto de 1997' === $got['it']['created']['text'], 'W6 fechas de cada formato' );

// ── W7. Puerto 43 bloqueado ───────────────────────────────────────────────────────────────────────────────────
fresh(); $GLOBALS['w43'] = array(); $GLOBALS['ns'] = array( 'activo.mx' => array( 'ns1.dns-ejemplo.net', 'ns2.dns-ejemplo.net' ) );
$r = ask( 'activo.mx' );
check( 'registered' === $r['status'] && $r['partial'] && null === $r['expires'] && 2 === count( $r['nameservers'] ) && false !== strpos( $r['message'], 'DNS' ), 'W7 el registro no contesta pero hay DNS activo: registrado, con aviso de que faltan datos' );
$r = ask( 'sin-dns.mx' );
check( 'error' === $r['status'] && 0 === strpos( $r['registry_url'], 'https://www.registry.mx/' ), 'W7 sin DNS no se deduce nada: «no se pudo consultar», con el sitio del registro' );

// ── W8. Sin consulta pública ──────────────────────────────────────────────────────────────────────────────────
fresh(); $r = ask( 'ejemplo.es' );
check( 'unsupported' === $r['status'] && false !== strpos( $r['headline'] . $r['message'], '.es' ) && empty( $r['retry'] ) && ! preg_grep( '#^whois:#', $GLOBALS['asked'] ), 'W8 .es: la extensión no tiene consulta pública' );
check( 'unsupported' === status( 'ejemplo.inventada' ) && 'unsupported' === status( 'ejemplo.kg' ), 'W8 una extensión que no está en el directorio, o sólo por http sin cifrar' );
fresh(); delete_site_option( $L::DIRECTORY ); $ok = $GLOBALS['net'][ IANA ]; unset( $GLOBALS['net'][ IANA ] );
check( 'error' === status( 'ejemplo.inventada' ), 'W8 si el directorio no cargó, no se afirma que «no tiene consulta»: no se pudo consultar' );
rdap( 'ejemplo.com', answer( 200, sample( 'rdap-com.json' ) ) );
check( 'registered' === status( 'ejemplo.com' ), 'W8 sin directorio, las extensiones comunes siguen funcionando' );
check( 1 === count( array_keys( $GLOBALS['asked'], IANA, true ) ), 'W8 el directorio que falló no se vuelve a pedir en cada consulta' );

// ── W9. El directorio ─────────────────────────────────────────────────────────────────────────────────────────
fresh(); $GLOBALS['net'][ IANA ] = $ok; status( 'ejemplo.com' ); status( 'ejemplo.lat' );
check( 1 === count( array_keys( $GLOBALS['asked'], IANA, true ) ), 'W9 el directorio se guarda' );
$map = get_site_option( $L::DIRECTORY )['map'];
check( 'https://rdap.dos.test/' === $map['dos'] && ! array_intersect( array( 'interna', 'puerto', 'clave', 'archivo', 'kg', '../x', 'mal o' ), array_keys( $map ) ), 'W9 sólo entran direcciones https con nombre de host, sin puerto ni usuario' );
$d = get_site_option( $L::DIRECTORY ); $d['at'] = time() - 40 * DAY_IN_SECONDS; update_site_option( $L::DIRECTORY, $d );
foreach ( array( answer( 500 ), answer( 200, '{}' ), answer( 200, json_encode( array( 'services' => array( array( array( 'com' ), array( 'https://rdap.falso.test/' ) ) ) ) ) ), answer( 200, 'x' ) ) as $badd ) {
	fresh(); $GLOBALS['net'][ IANA ] = $badd;
	check( 'registered' === status( 'ejemplo.com' ) && 'https://rdap.verisign.com/com/v1/' === get_site_option( $L::DIRECTORY )['map']['com'], 'W9 una copia nueva que no sirve no reemplaza a la guardada' );
}
fresh(); $GLOBALS['net'][ IANA ] = $ok; status( 'ejemplo.com' ); check( get_site_option( $L::DIRECTORY )['at'] > time() - 60, 'W9 la vieja se renueva cuando IANA contesta' );

// ── W10. A quién se consulta ──────────────────────────────────────────────────────────────────────────────────
foreach ( array( 'http://rdap.verisign.com/com/v1/domain/salta.com', 'https://169.254.169.254/latest/meta-data/', 'https://malo.test/domain/salta.com', 'https://rdap.verisign.com:8443/x', '//malo.test/x', 'file:///etc/passwd', 'https://rdap.verisign.com@malo.test/', '' ) as $to ) {
	fresh(); rdap( 'salta.com', answer( 302, '', '', array( 'location' => $to ) ) );
	check( 'error' === status( 'salta.com' ) && array( 'https://rdap.verisign.com/com/v1/domain/salta.com' ) === array_values( preg_grep( '#^(whois|dns)://#', $GLOBALS['asked'], PREG_GREP_INVERT ) ), 'W10 no se sigue la redirección a «' . $to . '» · ' . json_encode( $GLOBALS['asked'] ) );
}
fresh(); rdap( 'salta.com', answer( 301, '', '', array( 'location' => 'https://rdap.centralnic.com/lat/domain/salta.com' ) ) ); $GLOBALS['net']['https://rdap.centralnic.com/lat/domain/salta.com'] = answer( 200, str_replace( 'EJEMPLO.COM', 'SALTA.COM', sample( 'rdap-com.json' ) ) );
check( 'registered' === status( 'salta.com' ), 'W10 sí se sigue a otro servidor del directorio, por https' );
fresh(); rdap( 'salta.com', answer( 302, '', '', array( 'location' => 'https://rdap.verisign.com/com/v1/domain/salta.com' ) ) );
check( 'error' === status( 'salta.com' ) && count( preg_grep( '#^https#', $GLOBALS['asked'] ) ) <= 4, 'W10 un círculo de redirecciones se corta' );
foreach ( array( '10.0.0.5', '127.0.0.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '172.16.0.1', '0.0.0.0', '224.0.0.1' ) as $ip ) {
	fresh(); $GLOBALS['ips'] = array( 'rdap.privada.test' => array( '93.184.216.34', $ip ) );
	check( 'error' === status( 'x.privada' ) && array( 'dns://x.privada' ) === $GLOBALS['asked'], "W10 un servidor que resuelve a $ip no se consulta" );
}
$GLOBALS['ips'] = array();
fresh(); rdap( 'nuevo.io', answer( 200, str_replace( 'EJEMPLO.COM', 'nuevo.io', sample( 'rdap-com.json' ) ) ) ); rdap( 'libre.io', answer( 404, '' ) ); rdap( 'libre2.io', answer( 404, sample( 'rdap-404.json' ) ) );
check( 'registered' === status( 'nuevo.io' ) && 'available' === status( 'libre2.io' ) && 'error' === status( 'libre.io' ), 'W10 .io por el RDAP de su operador; fuera del directorio de IANA, un 404 vacío no basta para decir «libre»' );

// ── W11. Límites, pausa y caché ───────────────────────────────────────────────────────────────────────────────
$_SERVER['REMOTE_ADDR'] = '198.51.100.7'; fresh();
$req = function ( $q, $nonce = true, $h = array() ) { return new Digi_Test_Request( array( 'q' => $q ) + ( $nonce ? array( 'nonce' => Digitalisimo_Hosting_Whois::token() ) : array() ), $h ); };
for ( $i = 0; $i < 3; $i++ ) $W::rest( $req( 'ejemplo.com' ) );
check( 1 === count( preg_grep( '#domain/ejemplo\.com#', $GLOBALS['asked'] ) ), 'W11 el mismo dominio se consulta una vez y sale de la caché' );
fresh(); $GLOBALS['net'] = array( IANA => $ok ); for ( $i = 0; $i < 6; $i++ ) status( "caido$i.com" );
check( 3 === count( preg_grep( '#^https:.*caido#', $GLOBALS['asked'] ) ) && 3 === count( preg_grep( '#^whois:.*caido#', $GLOBALS['asked'] ) ), 'W11 tras tres fallos seguidos un registro descansa un minuto (nadie espera de más)' );
$GLOBALS['now_offset'] = 61; rdap( 'caido9.com', answer( 404, '' ) ); check( 'available' === status( 'caido9.com' ), 'W11 después se vuelve a intentar' ); unset( $GLOBALS['now_offset'] );
fresh(); rdap( 'ejemplo.com', answer( 200, sample( 'rdap-com.json' ) ) ); rdap( 'libre.com', answer( 404, '' ) ); $GLOBALS['w43'] = array( 'negocio.com.mx' => sample( 'whois-com-mx.txt' ) ); status( 'ejemplo.com' ); status( 'libre.com' ); status( 'negocio.com.mx' );
$stored = json_encode( array( $GLOBALS['transients'], array_diff_key( $GLOBALS['options'], array( $L::DIRECTORY => 1 ) ) ) );
check( ! preg_match( '/ejemplo\.com|libre\.com|negocio\.com|198\.51\.100/i', $stored ), 'W11 lo guardado no dice qué dominios se buscaron ni quién' );
check( in_array( 'ns1.ejemplo.com', ask( 'ejemplo.com' )['nameservers'], true ), 'W11 y de la caché sale completo (DNS con el propio dominio)' );
no_owner( json_decode( $stored, true ), 'W11 caché' );
$GLOBALS['w43'] = array( 'ejemplo.mx' => '' ); status( 'ejemplo.mx' ); $GLOBALS['w43'] = array( 'ejemplo.mx' => sample( 'whois-mx.txt' ) );
check( 'registered' === status( 'ejemplo.mx' ), 'W11 un fallo no se guarda: el reintento consulta de nuevo' );

// ── W12. Permiso ──────────────────────────────────────────────────────────────────────────────────────────────
$h = array( 'x-digitalisimo-whois' => '1', 'origin' => 'https://tienda.test' );
check( true === $W::permission( $req( 'x' ) ) && true === $W::permission( $req( 'x', false, $h ) ), 'W12 nonce, o la cabecera propia desde el mismo sitio (página en caché)' );
check( is_wp_error( $W::permission( $req( 'x', false ) ) ) && is_wp_error( $W::permission( $req( 'x', false, array( 'origin' => 'https://otro.test' ) + $h ) ) ), 'W12 desde otro sitio o sin nada, no' );
$_SERVER['REMOTE_ADDR'] = '198.51.100.8'; check( is_wp_error( $W::rest( new Digi_Test_Request( array( 'q' => array( 'x' ), 'nonce' => $W::token() ) ) ) ), 'W12 algo que no es texto se rechaza' );
update_option( 'digitalisimo_hosting_options', array( 'enabled' => 0 ) );
check( is_wp_error( $W::rest( $req( 'ejemplo.com' ) ) ) && '' === $W::shortcode(), 'W12 con Hosting apagado no hay consulta ni cuadro' );
delete_option( 'digitalisimo_hosting_options' );

// ── W13. Ofertas ──────────────────────────────────────────────────────────────────────────────────────────────
fresh(); rdap( 'ejemplo.com', answer( 200, sample( 'rdap-com.json' ) ) ); rdap( 'libre.com', answer( 404, '' ) ); rdap( 'libre.lat', answer( 404, '' ) );
check( empty( ask( 'libre.com' )['offers'] ) && empty( ask( 'ejemplo.com' )['offers'] ), 'W13 sin productos ni registrador configurados no hay botones' );
digi_servers_reset(); digi_store_settings(); digi_product( 50, 'Transferencia de dominio', 250 ); digi_domain( 50, '*', 'transfer' );
$o = ask( 'libre.com' )['offers']; check( ! empty( $o['register'] ) && empty( $o['transfer'] ) && empty( $o['others'] ), 'W13 libre y a la venta: registrarlo · ' . json_encode( $o ) );
$o = ask( 'libre.lat' )['offers']; check( empty( $o['register'] ) && ! empty( $o['others'] ), 'W13 libre pero sin venderla: ver otras extensiones, nunca «registrar»' );
$o = ask( 'ejemplo.com' )['offers']; check( 'https://tienda.test/?product=50' === $o['transfer']['url'] && '$250' === $o['transfer']['price_text'] && ! empty( $o['others'] ) && empty( $o['register'] ), 'W13 registrado: transferirlo (producto y precio reales) u otras extensiones · ' . json_encode( $o ) );
$GLOBALS['product_status'][50] = 'draft'; check( empty( ask( 'ejemplo.com' )['offers']['transfer'] ), 'W13 un producto en borrador no se ofrece' ); unset( $GLOBALS['product_status'][50] );
check( 0 === digi_nc_count( 'namecheap.domains.check' ), 'W13 la consulta WHOIS nunca llama al registrador' );

// ── W14. Marcado ──────────────────────────────────────────────────────────────────────────────────────────────
$_GET['dominio'] = '"><script>alert(1)</script>ejemplo.mx';
$html = $W::shortcode( array( 'titulo' => '<b>¿De quién es?</b>', 'boton' => 'Consultar ya' ) );
check( false === strpos( $html, '<script' ) && false === strpos( $html, '<b>' ) && false !== strpos( $html, 'name="dominio"' ) && false !== strpos( $html, 'Consultar ya' ), 'W14 [digitalisimo_whois] con ?dominio= y textos escapados' );
check( isset( $GLOBALS['assets']['script'][ $W::HANDLE ], $GLOBALS['assets']['style'][ $W::HANDLE ] ) && false !== strpos( $html, 'role="status" aria-live="polite"' ) && false !== strpos( $html, 'data-digitalisimo-whois' ), 'W14 con su hoja, su script y el aviso accesible' );
$robots = $W::robots( array( 'index' => true, 'follow' => true, 'max-image-preview' => 'large' ) );
check( ! empty( $robots['noindex'] ) && empty( $robots['index'] ), 'W14 una dirección con ?dominio= no se indexa' );
unset( $_GET['dominio'] ); check( array( 'index' => true ) === $W::robots( array( 'index' => true ) ), 'W14 la página sin ?dominio= no cambia' );
ob_start(); $W::footer(); $foot = ob_get_clean();
check( false !== strpos( $GLOBALS['assets']['inline'][ $W::HANDLE ][0], 'window.digitalisimoWhois=' ) && false !== strpos( $foot, '<template id="digitalisimo-whois-finder">' ) && false !== strpos( $foot, 'data-digitalisimo-finder' ) && isset( $GLOBALS['assets']['script'][ Digitalisimo_Hosting_Finder::HANDLE ] ), 'W14 el buscador existente queda listo dentro de una plantilla inerte' );
check( false === strpos( $GLOBALS['assets']['inline'][ $W::HANDLE ][0], 'CLAVE' ), 'W14 la configuración no lleva claves' );
$js = file_get_contents( __DIR__ . '/../digitalisimo-hosting/assets/whois.js' );
check( ! preg_match( '/innerHTML|insertAdjacentHTML|outerHTML|document\.write|eval\(/', $js ), 'W14 el script pinta sólo texto' );
check( false === $W::atomic_widget( new stdClass() ), 'W14 sin el núcleo atómico no se registra nada' );
$core = __DIR__ . '/../digitalisimo-elements/elementor';
if ( is_dir( $core . '/vendor_prefixed/twig/twig/twig/src' ) ) {
	foreach ( array( 'polyfill-ctype/bootstrap.php', 'polyfill-mbstring/bootstrap.php', 'polyfill-php80/bootstrap.php', 'polyfill-php81/bootstrap.php', 'deprecation-contracts/function.php' ) as $file ) if ( is_file( $core . '/vendor_prefixed/twig/symfony/' . $file ) ) require_once $core . '/vendor_prefixed/twig/symfony/' . $file;
	spl_autoload_register( static function ( $class ) use ( $core ) {
		foreach ( array( 'ElementorDeps\\Twig\\' => '/vendor_prefixed/twig/twig/twig/src/', 'ElementorDeps\\Symfony\\Polyfill\\Ctype\\' => '/vendor_prefixed/twig/symfony/polyfill-ctype/', 'ElementorDeps\\Symfony\\Polyfill\\Mbstring\\' => '/vendor_prefixed/twig/symfony/polyfill-mbstring/', 'ElementorDeps\\Symfony\\Polyfill\\Php80\\' => '/vendor_prefixed/twig/symfony/polyfill-php80/', 'ElementorDeps\\Symfony\\Polyfill\\Php81\\' => '/vendor_prefixed/twig/symfony/polyfill-php81/' ) as $prefix => $dir ) {
			if ( 0 === strpos( $class, $prefix ) ) { $f = $core . $dir . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php'; if ( is_file( $f ) ) require_once $f; return; }
		}
	} );
	$twig = new \ElementorDeps\Twig\Environment( new \ElementorDeps\Twig\Loader\ArrayLoader( array( 'elementor/macros' => file_get_contents( $core . '/modules/atomic-widgets/elements/base/_macros.html.twig' ), 'digitalisimo/hosting/whois' => file_get_contents( __DIR__ . '/../digitalisimo-hosting/includes/atomic/atomic-whois.html.twig' ) ) ), array( 'autoescape' => 'name', 'strict_variables' => false ) );
	$tw = $twig->render( 'digitalisimo/hosting/whois', array( 'id' => 'abc1234', 'interaction_id' => 'abc1234', 'type' => 'e-digitalisimo-whois', 'settings' => array( 'classes' => array( 'e-abc1234-local' ), 'title' => '<i>x</i>', 'placeholder' => '', 'button' => '' ), 'tag' => 'div', 'base_styles' => array() ) );
	check( false !== strpos( $tw, 'class="e-abc1234-local digitalisimo-whois"' ) && false !== strpos( $tw, '&lt;i&gt;x&lt;/i&gt;' ), 'W14 el elemento atómico escapa sus textos' );
	$norm = function ( $h ) { $h = preg_replace( '/dhw-[a-z0-9]+/', 'ID', $h ); $h = preg_replace( '/<div class="[^"]*digitalisimo-whois"[^>]*>/', '<div ROOT>', $h ); $h = preg_replace( '/(<label[^>]*>)[^<]*/', '$1', $h ); return preg_replace( '/\s*\n\s*/', '', trim( $h ) ); };
	check( $norm( $tw ) === $norm( $W::html() ), "W14 el elemento atómico y el shortcode pintan el mismo marcado\n" . $norm( $tw ) . "\n" . $norm( $W::html() ) );
} else echo "AVISO: sin el Twig del núcleo, se salta el render de la plantilla atómica.\n";

// ── W16. La revisión del 2026-12-29 ───────────────────────────────────────────────────────────────────────────
// 1. Un .com o .net que Verisign no contesta bien por RDAP se pregunta por su puerto 43.
$cut = new WP_Error( 'http_request_failed', 'cURL error 56: OpenSSL SSL_read: unexpected eof while reading, errno 0' );
fresh(); $GLOBALS['ns'] = array(); $GLOBALS['net'] = array( IANA => $ok ); $GLOBALS['w43'] = array( 'domain ejemplo.com' => sample( 'whois-com.txt' ) );
foreach ( array( 'libre-a.com', 'libre-b.com', 'libre-c.com', 'libre-d.com' ) as $d ) { rdap( $d, $cut ); $GLOBALS['w43'][ 'domain ' . $d ] = str_replace( 'LIBRE.COM', strtoupper( $d ), sample( 'whois-com-404.txt' ) ); check( 'available' === status( $d ), "W16.1 $d libre aunque el RDAP se corte" ); }
$r = ask( 'ejemplo.com' );
check( 'registered' === $r['status'] && ! $r['partial'] && 'Registrador Ejemplo, Inc.' === $r['registrar'] && '29 de julio de 1996' === $r['created']['text'] && '19 de octubre de 2027' === $r['expires']['text'] && '14 de diciembre de 2026' === $r['updated']['text'] && array( 'a.dns-ejemplo.net', 'ns1.ejemplo.com' ) === $r['nameservers'] && 'on' === $r['dnssec']['state'] && 3 === count( $r['states'] ), 'W16.1 y uno registrado sale completo por el puerto 43 · ' . json_encode( $r, JSON_UNESCAPED_UNICODE ) );
no_owner( $r, 'W16.1 .com por el puerto 43' );
foreach ( array( 'vacía' => '', 'límite' => 'Query rate limit exceeded', 'de otro dominio' => sample( 'whois-com-404.txt' ), 'sin red' => array( 'error' => 'network' ) ) as $what => $body ) { fresh(); $GLOBALS['w43'] = array( 'domain duda.com' => $body ); check( 'error' === status( 'duda.com' ), "W16.1 respaldo con respuesta $what: «no pudimos consultar»" ); }

// 2. Un 404 que no es la respuesta del registro sobre ese dominio nunca es «libre».
$html = array(
	'vacío sin tipo' => answer( 404, '', '' ), 'vacío text/plain' => answer( 404, '', 'text/plain' ), 'JSON genérico de un equilibrador' => answer( 404, '{"errorCode":404,"title":"No route"}', 'application/json' ),
	'JSON genérico con tipo RDAP' => answer( 404, '{"errorCode":404,"title":"No route"}' ), 'conformidad que no es una lista' => answer( 404, '{"rdapConformance":"x","errorCode":404}' ), 'RDAP con otro código' => answer( 404, '{"rdapConformance":["rdap_level_0"],"errorCode":429}' ), 'conformidad en JSON sin tipo RDAP' => answer( 404, sample( 'rdap-404.json' ), 'application/json' ),
);
$GLOBALS['w43'] = array();
foreach ( $html as $what => $a ) { fresh(); rdap( 'dudoso.lat', $a ); check( 'error' === status( 'dudoso.lat' ), "W16.2 404 $what: no se da por libre" ); }
foreach ( array( '/mantenimiento', 'https://rdap.registro.br/mantenimiento', 'https://rdap.centralnic.com/lat/domain/otro.lat', 'https://rdap.centralnic.com/lat/nameserver/salto.lat', 'https://rdap.centralnic.com/lat/xdomain/salto.lat' ) as $to ) {
	fresh(); rdap( 'salto.lat', answer( 302, '', '', array( 'location' => $to ) ) ); $GLOBALS['net'][ '/' === $to[0] ? 'https://rdap.centralnic.com' . $to : $to ] = answer( 404, '' );
	check( 'error' === status( 'salto.lat' ) && 1 === count( preg_grep( '#^https://rdap#', $GLOBALS['asked'] ) ), "W16.2 una redirección a $to no se sigue ni da «libre»" );
}
// Los dos registros comprobados que no cumplen la norma: contestan con el nombre del dominio.
fresh(); $d = get_site_option( $L::DIRECTORY ); $d['map']['uk'] = 'https://rdap.nominet.uk/uk/'; $d['map']['shop'] = 'https://rdap.gmoregistry.net/rdap/'; update_site_option( $L::DIRECTORY, $d );
$GLOBALS['net']['https://rdap.nominet.uk/uk/domain/libre.co.uk'] = answer( 404, '{"errorCode":404,"title":"Domain libre.co.uk not found"}', 'application/json;charset=utf-8' );
$GLOBALS['net']['https://rdap.nominet.uk/uk/domain/otro.co.uk'] = answer( 404, '{"errorCode":404,"title":"No route"}', 'application/json;charset=utf-8' );
$GLOBALS['net']['https://rdap.gmoregistry.net/rdap/domain/libre.shop'] = answer( 404, '{"errorCode":404,"title":"Error in processing request","description":["libre.shop not found"]}' );
check( 'available' === status( 'libre.co.uk' ) && 'available' === status( 'libre.shop' ) && 'error' === status( 'otro.co.uk' ), 'W16.2 .uk y .shop: libre sólo si nombran el dominio' );

// 3. Nadie apaga la consulta para los demás: cupo por minuto y por registro, y las redes IPv6 cuentan juntas.
$many = function ( $n, $ip, $tld = 'com', $from = 0 ) use ( $W, $req ) { $ok = 0; for ( $i = $from; $i < $from + $n; $i++ ) { $_SERVER['REMOTE_ADDR'] = is_callable( $ip ) ? $ip( $i ) : $ip; if ( 'com' === $tld ) rdap( "m$i.com", answer( 404, '' ) ); $GLOBALS['w43'][ "m$i.$tld" ] = sample( 'whois-mx-404.txt' ); $x = $W::rest( $req( "m$i.$tld" ) ); if ( ! is_wp_error( $x ) ) $ok++; else $GLOBALS['last_error'] = $x; } return $ok; };
fresh(); $n = $many( 200, '198.51.100.50' );
check( $n < 60 && $n >= 10, "W16.3 una sola dirección no pasa de la mitad del cupo del registro · $n" );
check( 1 === $many( 1, '203.0.113.99', 'com', 900 ), 'W16.3 y otro visitante sigue consultando .com en ese mismo minuto' );
fresh(); $n = $many( 300, function ( $i ) { return '198.51.100.' . ( 1 + $i % 30 ); } );
check( $n <= $W::REGISTRY_RATE, "W16.3 el registro nunca recibe más de su cupo por minuto · $n" );
check( false !== strpos( $GLOBALS['last_error']->message, '.com' ) && false !== strpos( $GLOBALS['last_error']->message, 'un minuto' ), 'W16.3 el aviso dice qué extensión y que es un minuto · ' . $GLOBALS['last_error']->message );
check( 1 === $many( 1, '203.0.113.99', 'mx', 900 ), 'W16.3 con .com ocupado, .mx se sigue consultando' );
$GLOBALS['now_offset'] = 61; check( 1 === $many( 1, '203.0.113.99', 'com', 901 ), 'W16.3 y .com vuelve al minuto, no a la hora' ); unset( $GLOBALS['now_offset'] );
fresh(); $n = $many( 200, function ( $i ) { return sprintf( '2001:db8:0:%x::1', $i % 256 ); } );
check( $n <= $W::REGISTRY_RATE / 2 && 1 === $many( 1, '203.0.113.99', 'com', 900 ), "W16.3 256 redes de un mismo /56 no pasan de la mitad · $n" );
fresh(); $n = $many( 200, function ( $i ) { return sprintf( '2001:db8:0:%x00::1', $i % 200 ); } );
check( $n <= 40 && 1 === $many( 1, '203.0.113.99', 'com', 900 ), "W16.3 200 redes /56 de un mismo /48 tampoco dejan a otro sin consulta · $n" );
fresh(); $GLOBALS['w43'] = array(); $x = 0; for ( $i = 0; $i < 60; $i++ ) { rdap( "s$i.com", answer( 404, '' ) ); if ( ! is_wp_error( $W::search( "s$i.com", false ) ) ) $x++; }
check( $x === (int) ( $W::REGISTRY_RATE / 2 ), "W16.3 sin la ficha de la página sólo se usa la mitad del cupo · $x" );

// 4. Visitantes que llegan con la misma dirección (un proxy sin configurar).
fresh(); $_SERVER['REMOTE_ADDR'] = '10.0.0.1'; $n = 0; rdap( 'libre.com', answer( 404, '' ) ); for ( $i = 0; $i < 40; $i++ ) if ( ! is_wp_error( $W::rest( $req( 'libre.com' ) ) ) ) $n++;
check( 40 === $n, "W16.4 lo que sale de la caché no gasta cupo · $n de 40" );
fresh(); $n = $many( 25, '10.0.0.1' ); check( 25 === $n, "W16.4 25 consultas distintas en un minuto tras el mismo proxy se atienden · $n" );
$_SERVER['REMOTE_ADDR'] = '10.0.0.1'; $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.8'; check( '10.0.0.1' === Digitalisimo_Hosting::visitor_ip(), 'W16.4 una cabecera que puede escribir el visitante no cambia con quién se cuenta' );
add_filter( 'digitalisimo_hosting_visitor_ip', $f = function ( $ip ) { return '10.0.0.1' === $ip ? $_SERVER['HTTP_X_FORWARDED_FOR'] : $ip; } );
check( '203.0.113.8' === Digitalisimo_Hosting::visitor_ip(), 'W16.4 el sitio puede decir la dirección real con el filtro' );
$_SERVER['HTTP_X_FORWARDED_FOR'] = 'no-es-una-ip'; check( '10.0.0.1' === Digitalisimo_Hosting::visitor_ip(), 'W16.4 y si el filtro da algo que no es una IP, vale la de la conexión' );
drop_filter( 'digitalisimo_hosting_visitor_ip', $f ); unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
$_SERVER['REMOTE_ADDR'] = '::ffff:198.51.100.9'; check( '198.51.100.9' === Digitalisimo_Hosting::visitor_ip(), 'W16.4 una IPv4 escrita como IPv6 cuenta por su IPv4, no junto con todas las demás' );
$_SERVER['REMOTE_ADDR'] = '198.51.100.8';

// 5. Transferir sólo lo que se atiende. El producto 50 («*») sigue de W13; el sitio vende .com y .mx.
fresh(); $GLOBALS['w43'] = array( 'ejemplo.cl' => sample( 'whois-cl.txt' ), 'ejemplo.com.ve' => sample( 'whois-ve.txt' ), 'ejemplo.mx' => sample( 'whois-mx.txt' ) );
foreach ( array( 'gob.mx', 'edu.mx' ) as $e ) $GLOBALS['w43'][ 'salud.' . $e ] = str_replace( 'ejemplo.mx', 'salud.' . $e, sample( 'whois-mx.txt' ) );
foreach ( array( 'ejemplo.cl', 'ejemplo.com.ve', 'salud.gob.mx', 'salud.edu.mx' ) as $d ) { $r = ask( $d ); check( 'registered' === $r['status'] && empty( $r['offers']['transfer'] ), "W16.5 no se ofrece transferir $d" ); }
check( ! empty( ask( 'ejemplo.mx' )['offers']['transfer'] ), 'W16.5 una extensión que sí se vende se puede transferir' );
digi_product( 51, 'Transferencia .gob.mx', 250 ); digi_domain( 51, '.gob.mx', 'transfer' ); Digitalisimo_Hosting_Products::flush(); fresh();
check( empty( ask( 'salud.gob.mx' )['offers']['transfer'] ), 'W16.5 .gob.mx nunca, ni con un producto propio' );

// 6. Consultas al mismo tiempo.
fresh(); $slot = new ReflectionMethod( $W, 'slot' ); if ( PHP_VERSION_ID < 80100 ) $slot->setAccessible( true );
$held = array(); for ( $i = 0; $i < $W::SLOTS; $i++ ) $held[] = $slot->invoke( null );
$locks = false === $slot->invoke( null );
if ( $locks ) {
	rdap( 'ocupado.com', answer( 404, '' ) ); $x = $W::search( 'ocupado.com' );
	check( is_wp_error( $x ) && 'digitalisimo_whois_busy' === $x->code && false !== strpos( $x->message, 'segundos' ) && ! preg_grep( '#ocupado#', $GLOBALS['asked'] ), 'W16.6 con ' . $W::SLOTS . ' consultas en curso, la siguiente dice «ocupado» y no sale a la red' );
	fclose( array_pop( $held ) ); check( 'available' === status( 'ocupado.com' ), 'W16.6 al terminar una, se atiende' );
	foreach ( $held as $h ) fclose( $h );
	$held = array( $slot->invoke( null ), $slot->invoke( null ) ); fresh(); rdap( 'normal.com', answer( 404, '' ) ); rdap( 'insistente.com', answer( 404, '' ) );
	$x = $W::search( 'insistente.com', false );
	check( is_wp_error( $x ) && 'digitalisimo_whois_busy' === $x->code && 'available' === status( 'normal.com' ), 'W16.6 quien insiste (o no trae ficha) sólo ocupa la mitad de los lugares' );
	for ( $i = 0; $i < 6; $i++ ) { rdap( "seguida$i.com", answer( 404, '' ) ); check( 'available' === status( "seguida$i.com" ), 'W16.6 cada consulta suelta su lugar' ); }
} else echo "AVISO: este PHP no bloquea archivos dentro del mismo proceso, se salta el tope de consultas simultáneas.\n";
foreach ( $held as $h ) if ( is_resource( $h ) ) fclose( $h );
check( $W::SLOTS >= 3 && $W::SLOTS <= 4, 'W16.6 tope de 3 o 4 a la vez' );

// 7 y 8. Lo que no está comprobado no se promete.
fresh(); foreach ( array( 'ejemplo.co', 'ejemplo.us', 'ejemplo.uy', 'ejemplo.com.uy' ) as $d ) {
	$r = ask( $d ); $e = strrchr( $d, '.' );
	check( 'unsupported' === $r['status'] && "Todavía no podemos consultar la extensión $e" === $r['headline'] && ! preg_match( '/no tiene consulta|no existe/', $r['message'] ) && ! preg_grep( '#ejemplo#', $GLOBALS['asked'] ), "W16.8 $d: «{$r['headline']}»" );
}

// 9. Sufijos de país.
foreach ( array( 'sunat.gob.pe', 'ejemplo.com.tr', 'ejemplo.net.do', 'ejemplo.org.do', 'ejemplo.co.cr', 'ejemplo.com.pr', 'ejemplo.gub.uy', 'ejemplo.gob.cl' ) as $d ) { $p = $W::parse( $d ); check( $d === $p['domain'], "W16.9 $d es un dominio · {$p['error']}" ); }
foreach ( array( 'gob.pe', 'com.tr', 'org.do', 'co.cr', 'tienda.ejemplo.gob.pe', 'tienda.ejemplo.com' ) as $d ) check( '' !== $W::parse( $d )['error'], "W16.9 $d no es un dominio registrable" );
check( 'com.de' === $W::parse( 'com.de' )['domain'] && 'co.it' === $W::parse( 'co.it' )['domain'], 'W16.9 com.de y co.it son dominios normales: esos países no usan ese nivel' );

// 12. Con la sesión iniciada la ficha de la página vale igual (no depende del usuario) y vence sola.
$GLOBALS['user_id'] = 7; $t = $W::token(); $GLOBALS['user_id'] = 0; check( true === $W::permission( new Digi_Test_Request( array( 'q' => 'x', 'nonce' => $t ) ) ), 'W16.12 la ficha que recibió alguien con sesión vale en la petición, que llega sin usuario' );
$GLOBALS['tick'] = 101; check( true === $W::permission( new Digi_Test_Request( array( 'q' => 'x', 'nonce' => $t ) ) ), 'W16.12 vale también el medio día siguiente' );
$GLOBALS['tick'] = 102; check( is_wp_error( $W::permission( new Digi_Test_Request( array( 'q' => 'x', 'nonce' => $t ) ) ) ), 'W16.12 y después vence' ); unset( $GLOBALS['tick'], $GLOBALS['user_id'] );

// 14. Estados que se contradicen.
$with = function ( array $status, $ns = true ) { fresh(); $j = json_decode( sample( 'rdap-com.json' ), true ); $j['status'] = $status; if ( ! $ns ) unset( $j['nameservers'] ); rdap( 'ejemplo.com', answer( 200, json_encode( $j ) ) ); return array_column( ask( 'ejemplo.com' )['states'], 'title' ); };
check( array( 'Protegido contra transferencias' ) === $with( array( 'active', 'client transfer prohibited' ) ), 'W16.14 «Activo, sin bloqueos» no sale junto a un candado' );
check( array( 'Suspendido' ) === $with( array( 'ok', 'client hold' ) ) && array( 'Activo' ) === $with( array( 'active' ) ), 'W16.14 ni junto a «Suspendido»; solo, sí' );
check( array( 'Vencido, en rescate' ) === $with( array( 'pending delete', 'redemption period' ) ) && array( 'Por liberarse' ) === $with( array( 'pending delete' ) ), 'W16.14 en rescate todavía no está «Por liberarse»' );
check( array( 'Sin servidores DNS' ) !== $with( array( 'inactive' ) ) && array( 'Sin servidores DNS' ) === $with( array( 'inactive' ), false ), 'W16.14 «Sin servidores DNS» no sale si el registro los lista' );

// ── W15. La lectura del puerto 43 ─────────────────────────────────────────────────────────────────────────────
$big = fopen( 'php://temp', 'r+' ); fwrite( $big, str_repeat( 'a', $L::MAX_WHOIS + 10 ) ); rewind( $big );
check( array( 'error' => 'big' ) === $L::read( $big, microtime( true ) + 2 ), 'W15 una respuesta gigante se corta y no se usa' );
/** Un servidor que nunca cierra: manda una letra cada 50 ms ('gota') o nada ('mudo'); 'corta' cierra bien. */
class Digi_Slow_Stream {
	public $context; private $how; private $n = 0;
	public function stream_open( $path ) { $this->how = substr( $path, 8 ); return true; }
	public function stream_read( $count ) { $this->n++; if ( 'corta' === $this->how ) return 1 === $this->n ? 'hola' : ''; usleep( 50000 ); return 'gota' === $this->how ? 'a' : ''; }
	public function stream_eof() { return 'corta' === $this->how && $this->n > 1; }
	public function stream_set_option( $o, $a, $b ) { return false; }
	public function stream_stat() { return array(); }
}
stream_wrapper_register( 'lento', 'Digi_Slow_Stream' );
foreach ( array( 'gota' => 'contesta gota a gota', 'mudo' => 'no contesta' ) as $how => $say ) {
	$t = microtime( true ); $x = $L::read( fopen( 'lento://' . $how, 'r' ), $t + 1 );
	check( array( 'error' => 'network' ) === $x && microtime( true ) - $t < 2.5, "W15 un servidor que $say se suelta al llegar al tope de tiempo y no se usa a medias" );
}
check( 'hola' === $L::read( fopen( 'lento://corta', 'r' ), microtime( true ) + 2 ), 'W15 una respuesta normal se lee hasta que el servidor cierra' );
// Con un socket de verdad donde lo haya (el PHP de la CI; el de wasm no abre puertos locales).
$srv = function_exists( 'stream_socket_server' ) ? @stream_socket_server( 'tcp://127.0.0.1:0', $en, $es ) : false;
$at = $srv ? (string) stream_socket_get_name( $srv, false ) : '';
$slow = $srv && ':0' !== substr( $at, -2 ) ? @stream_socket_client( 'tcp://' . $at, $en, $es, 2 ) : false;
if ( $slow ) { $t = microtime( true ); $x = $L::read( $slow, $t + 1 ); check( array( 'error' => 'network' ) === $x && microtime( true ) - $t < 2.5, 'W15 un socket mudo se suelta al llegar al tope de tiempo' ); }
else echo "AVISO: sin sockets locales en este PHP, se salta el socket mudo real.\n";

// 15. Un registro puede decir «no existe» de un nombre que no administra (Nominet, de ox.ac.uk).
$uk = 'https://rdap.nominet.uk/uk/domain/'; $none = function ( $d ) { return answer( 404, '{"errorCode":404,"title":"Domain ' . $d . ' not found"}', 'application/json;charset=utf-8' ); };
$GLOBALS['ns'] = array(); $GLOBALS['w43'] = array();
fresh(); $d = get_site_option( $L::DIRECTORY ); $d['map']['uk'] = 'https://rdap.nominet.uk/uk/'; update_site_option( $L::DIRECTORY, $d );
foreach ( array( 'ox.ac.uk', 'service.gov.uk', 'england.nhs.uk' ) as $q ) { $GLOBALS['net'][ $uk . $q ] = $none( $q ); $r = ask( $q ); $e = strstr( $q, '.' ); check( is_wp_error( $r ) && false !== strpos( $r->message, "consultar dominios $e" ), "W16.15 $q: Nominet no administra $e, no se consulta y se dice · " . json_encode( $r, JSON_UNESCAPED_UNICODE ) ); }
check( is_wp_error( ask( 'ac.uk' ) ) && false !== strpos( ask( 'ac.uk' )->message, 'es una extensión' ), 'W16.15 ac.uk solo es una extensión' );
$GLOBALS['net'][ $uk . 'escuela.sch.uk' ] = $none( 'escuela.sch.uk' ); $GLOBALS['net'][ $uk . 'libre.co.uk' ] = $none( 'libre.co.uk' );
check( 'error' === status( 'escuela.sch.uk' ) && 'available' === status( 'libre.co.uk' ), 'W16.15 un «libre» en una extensión institucional es «no pudimos consultar»; en .co.uk vale' );
$GLOBALS['w43'] = array( 'libre.gob.pe' => "Domain Name: libre.gob.pe\nDomain Status: No Object Found\n", 'libre.gob.mx' => sample( 'whois-mx-404.txt' ), 'libre.edu.mx' => sample( 'whois-mx-404.txt' ) );
check( 'error' === status( 'libre.gob.pe' ) && 'available' === status( 'libre.gob.mx' ) && 'available' === status( 'libre.edu.mx' ), 'W16.15 salvo .gob.mx y .edu.mx, comprobados: NIC México contesta por ellos' );
// En cualquier extensión, un nombre con servidores DNS no está libre.
fresh(); rdap( 'delegado.com', answer( 404, '' ) ); $GLOBALS['w43']['delegado.com.mx'] = sample( 'whois-mx-404.txt' ); $GLOBALS['ns'] = array( 'delegado.com' => array( 'ns1.dns-ejemplo.net', 'ns2.dns-ejemplo.net' ), 'delegado.com.mx' => array( 'ns1.dns-ejemplo.net' ), 'escuela.sch.uk' => array( 'ns1.dns-ejemplo.net' ) );
foreach ( array( 'delegado.com', 'delegado.com.mx', 'escuela.sch.uk' ) as $q ) { $r = ask( $q ); check( 'registered' === $r['status'] && $r['partial'] && $r['nameservers'] && empty( $r['offers']['register'] ) && false === strpos( json_encode( $r, JSON_UNESCAPED_UNICODE ), 'no contestó' ), "W16.15 $q tiene DNS: no es libre, y no se dice que el registro no contestó · " . json_encode( $r, JSON_UNESCAPED_UNICODE ) ); }
fresh(); rdap( 'libre-dns.com', answer( 404, '' ) ); $GLOBALS['ns'] = array( 'libre-dns.com' => array( null, false, '' ) );
check( 'available' === status( 'libre-dns.com' ) && in_array( 'dns://libre-dns.com', $GLOBALS['asked'], true ), 'W16.15 si el DNS falla o no trae nada, sigue libre: lo dijo el registro' );
// La consulta de DNS ocupa el mismo lugar que la del registro.
if ( $locks ) {
	fresh(); rdap( 'con-lugar.com', answer( 404, '' ) ); $one = function () { return 1; }; $during = null;
	$spy = function ( $pre, $domain ) use ( &$during, $slot ) { if ( 'con-lugar.com' === $domain ) $during = $slot->invoke( null, true ); return $pre; };
	add_filter( 'digitalisimo_hosting_whois_slots', $one ); add_filter( 'digitalisimo_hosting_whois_pre_dns', $spy, 10, 2 );
	check( 'available' === status( 'con-lugar.com' ) && false === $during, 'W16.15 la consulta de DNS queda dentro del tope de simultáneas' );
	drop_filter( 'digitalisimo_hosting_whois_slots', $one ); drop_filter( 'digitalisimo_hosting_whois_pre_dns', $spy );
}

foreach ( array( 'whois', 'finder' ) as $sheet ) {
	$css_kit = file_get_contents( __DIR__ . '/../digitalisimo-hosting/assets/' . $sheet . '.css' );
	check( 0 < preg_match_all( '/var\(--e-global-typography-[a-z]+-font-family,inherit\)/', $css_kit ) && ! preg_match( '/var\(--e-global-typography-[a-z]+-font-family,inherit\)(?!,sans-serif)/', $css_kit ), $sheet . '.css: la letra del kit lleva un último recurso sin serifas' );
}
echo "Consulta WHOIS: {$GLOBALS['checks']} comprobaciones correctas.\n";
