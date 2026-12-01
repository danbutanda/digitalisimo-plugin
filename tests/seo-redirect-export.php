<?php
/**
 * Fase 2 de docs/fusion/seo-lo-mejor.md: exportar las redirecciones activas como reglas de Apache (.htaccess) y nginx,
 * sólo como texto para copiar. Las reglas exportadas llevan cada petición al mismo destino que WordPress (se simula
 * cada servidor con las mismas peticiones) y lo que no se puede pasar con certeza se queda en WordPress con su motivo.
 */
define( 'ABSPATH', __DIR__ );
function wp_strip_all_tags( $text ) { return trim( strip_tags( (string) $text ) ); }
function esc_url_raw( $url, $protocols = null ) { return preg_match( '#^https?://#i', (string) $url ) ? (string) $url : ''; }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function absint( $value ) { return abs( (int) $value ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function add_action() {}
class Digitalisimo_Integrations_SEO_Resolver { public static function option( $key, $default = null ) { return $default; } }
require __DIR__ . '/../digitalisimo-seo/includes/class-redirections.php';
function check( $condition, $message ) { if ( ! $condition ) throw new RuntimeException( $message ); }
$r = Digitalisimo_Integrations_Redirections::class;

$rule = function( $id, $pattern, $cmp, $to, $code = 301, array $extra = array() ) {
	return $extra + array( 'id' => $id, 'sources' => json_encode( array( array( 'pattern' => $pattern, 'comparison' => $cmp, 'ignore' => $extra['ignore'] ?? '' ) ) ), 'url_to' => $to, 'header_code' => $code, 'origin' => 'manual', 'status' => 'active', 'starts' => null, 'ends' => null );
};
$rows = array(
	$rule( 1, 'vieja', 'exact', '/nueva/' ),
	$rule( 2, 'Promo', 'exact', 'https://sitio.test/ofertas/', 302, array( 'ignore' => 'case' ) ),
	$rule( 3, 'tienda', 'start', '/productos/', 307 ),
	$rule( 4, '^blog/(\d+)/(.*)$', 'regex', '/articulos/$2' ),
	$rule( 5, 'producto-(\d+)', 'regex', '/p/$1' ),
	$rule( 6, '^old(?:/(.*))?$', 'regex', '/new/$1', 301, array( 'origin' => 'yoast' ) ),
	$rule( 7, 'borrada', 'exact', '', 410 ),
	$rule( 8, 'legal', 'exact', '', 451 ),
	$rule( 9, 'temporal', 'exact', '/x/', 301, array( 'starts' => '2030-01-01 00:00:00' ) ),
	$rule( 10, 'con?x=1', 'exact', '/y/' ),
	$rule( 11, '^go/(.*)$', 'regex', 'https://$1/' ),
	$rule( 12, '^(a)(b)(c)(d)(e)(f)(g)(h)(i)(j)$', 'regex', '/x/$10' ),
	$rule( 13, 'bucle', 'start', '/bucle-nuevo/' ),
	$rule( 14, 'cupon', 'contains', '/ofertas/?ref=cupon' ),
	$rule( 15, '^a1|^b1', 'regex', '/z/' ),
	$rule( 16, 'catalogo.pdf', 'end', '/descargas/catalogo/' ),
	$rule( 17, 'apagada', 'exact', '/w/', 301, array( 'status' => 'inactive' ) ),
	$rule( 18, 'cafe', 'exact', '/caf%C3%A9/' ),
	$rule( 19, '^Seccion/([a-z]+)$', 'regex', '/s/$1', 301, array( 'ignore' => 'case' ) ),
);

// Apache: el texto y su orden (exactas primero, como en WordPress).
$apache = $r::server_rules( $rows, 'apache', '/', 'sitio.test' );
$lines  = explode( "\n", trim( $apache['text'] ) );
foreach ( array(
	'RewriteRule ^vieja/?$ /nueva/ [R=301,L,NE]',
	'RewriteRule ^Promo/?$ https://sitio.test/ofertas/ [R=302,L,NE,NC]',
	'RewriteRule ^borrada/?$ - [G]',
	'RewriteRule ^legal/?$ - [R=451,L]',
	'RewriteRule ^cafe/?$ /caf\%C3\%A9/ [R=301,L,NE]',
	'RewriteRule ^tienda /productos/ [R=307,L,NE]',
	'RewriteRule ^blog/(\d+)/(.*)/?$ /articulos/$2 [R=301,L,NE]',
	'RewriteRule (?:producto-(\d+))(.*?)/?$ /p/$1$2 [R=301,L,NE]',
	'RewriteRule ^old(?:/(.*))?/?$ /new/$1 [R=301,L,NE]',
	'RewriteRule cupon /ofertas/?ref=cupon [R=301,L,NE]',
	'RewriteRule catalogo\.pdf/?$ /descargas/catalogo/ [R=301,L,NE]',
) as $line ) check( in_array( $line, $lines, true ), 'Falta la regla de Apache «' . $line . '» en: ' . $apache['text'] );
check( array_search( 'RewriteRule ^cafe/?$ /caf\%C3\%A9/ [R=301,L,NE]', $lines, true ) < array_search( 'RewriteRule ^tienda /productos/ [R=307,L,NE]', $lines, true ), 'Las exactas van antes que los patrones.' );
check( '<IfModule mod_rewrite.c>' === $lines[2] && 'RewriteEngine On' === $lines[3] && '</IfModule>' === end( $lines ) && 0 === strpos( $lines[0], '#' ), 'Bloque de Apache con comentarios arriba: ' . $apache['text'] );
check( false === strpos( $apache['text'], 'apagada' ) && false === strpos( $apache['text'], 'temporal' ), 'Ni inactivas ni programadas.' );
$reasons = array();
foreach ( $apache['skipped'] as $skip ) $reasons[ $skip['id'] ] = $skip['reason'];
check( array( 9 => 'scheduled', 10 => 'query', 11 => 'host', 12 => 'regex', 13 => 'loop', 15 => 'regex' ) == $reasons, 'Lo que se queda en WordPress, con su motivo: ' . json_encode( $reasons ) );
check( 12 === $apache['count'], 'Reglas exportadas: ' . $apache['count'] );
check( 6 === count( $r::server_skip_labels() ), 'Cada motivo tiene su texto.' );

// nginx.
$nginx = $r::server_rules( $rows, 'nginx', '/', 'sitio.test' );
$nl    = explode( "\n", trim( $nginx['text'] ) );
foreach ( array(
	'location ~ "^/vieja/?$" { return 301 "/nueva/$is_args$args"; }',
	'location ~* "^/Promo/?$" { return 302 "https://sitio.test/ofertas/$is_args$args"; }',
	'location ~ "^/borrada/?$" { return 410; }',
	'location ~ "^/legal/?$" { return 451; }',
	'location ~ "^/tienda" { return 307 "/productos/$is_args$args"; }',
	'location ~ "^/.*cupon" { return 301 "/ofertas/?ref=cupon"; }',
	'location ~ "^/cafe/?$" { return 301 "/caf%C3%A9/$is_args$args"; }',
) as $line ) check( in_array( $line, $nl, true ), 'Falta la regla de nginx «' . $line . '» en: ' . $nginx['text'] );
check( 12 === $nginx['count'] && false === strpos( $nginx['text'], 'IfModule' ), 'nginx sin bloque de Apache.' );

// Sitio en subcarpeta: Apache es relativo a la carpeta del sitio; nginx ve la ruta completa; los destinos llevan la carpeta.
$sub = $r::server_rules( array( $rows[0], $rows[3] ), 'apache', '/sub/', 'sitio.test' );
check( false !== strpos( $sub['text'], 'RewriteRule ^vieja/?$ /sub/nueva/ [R=301,L,NE]' ) && false !== strpos( $sub['text'], 'RewriteRule ^blog/(\d+)/(.*)/?$ /sub/articulos/$2 [R=301,L,NE]' ), 'Apache en subcarpeta: ' . $sub['text'] );
$subn = $r::server_rules( array( $rows[0], $rows[3] ), 'nginx', '/sub/', 'sitio.test' );
check( false !== strpos( $subn['text'], 'location ~ "^/sub/vieja/?$" { return 301 "/sub/nueva/$is_args$args"; }' ), 'nginx en subcarpeta: ' . $subn['text'] );
check( preg_match( '/location ~ "([^"]+)"/', explode( "\n", trim( $subn['text'] ) )[3], $m ) && 1 === preg_match( '@' . $m[1] . '@', '/sub/blog/1/hola', $c ) && 'hola' === $c[2] && 0 === preg_match( '@' . $m[1] . '@', '/sub/otra/blog/1/hola' ) && 0 === preg_match( '@' . $m[1] . '@', '/blog/1/hola' ), 'Un «^» de la regla es el inicio de la ruta del sitio, no de la URL: ' . $m[1] );

// Lo que la configuración no admite.
$bad = $r::server_rules( array( $rule( 30, 'con espacio', 'exact', '/x/' ), $rule( 31, 'a', 'exact', '/x"y/' ), $rule( 32, '^r/(.*)$', 'regex', '/s/$1/$sid' ), $rule( 33, '^q\\\\d$', 'regex', '/t/' ) ), 'nginx', '/', 'sitio.test' );
$why = array();
foreach ( $bad['skipped'] as $skip ) $why[ $skip['id'] ] = $skip['reason'];
check( array( 30 => 'chars', 31 => 'chars', 32 => 'chars', 33 => 'regex' ) == $why && 0 === $bad['count'], 'Espacios, comillas, «$nombre» en el destino y «\\\\» en nginx se quedan en WordPress: ' . json_encode( $why ) );

/* ---------------------------------------------------------------------- */
/* Simulación: cada servidor lleva cada petición al mismo destino que WP.  */
/* ---------------------------------------------------------------------- */

$index = $r::build_index( array_filter( $rows, function( $row ) { return 'active' === $row['status']; } ) );
$skipped_ids = array_keys( $reasons );
$wordpress = function( $path ) use ( $r, $index, $skipped_ids ) {
	$match = $r::find( $index, trim( $path, '/' ), '' );
	if ( ! $match || in_array( (int) $match['rule']['i'], $skipped_ids, true ) ) return null;
	$code = (int) $match['rule']['c'];
	return $code . ' ' . ( in_array( $code, array( 410, 451 ), true ) ? '' : rtrim( $r::destination( $match ), '/' ) );
};
$apache_sim = function( $path ) use ( $lines ) {
	$rel = ltrim( $path, '/' );
	foreach ( $lines as $line ) {
		if ( ! preg_match( '/^RewriteRule (\S+) (\S+) \[([^\]]*)\]$/', $line, $p ) ) continue;
		$flags = explode( ',', $p[3] );
		if ( 1 !== preg_match( '@' . str_replace( '@', '\\@', $p[1] ) . '@' . ( in_array( 'NC', $flags, true ) ? 'i' : '' ), $rel, $m ) ) continue;
		$status = preg_grep( '/^R=/', $flags );
		$status = $status ? (int) substr( (string) reset( $status ), 2 ) : 0;
		if ( '-' === $p[2] ) return ( in_array( 'G', $flags, true ) ? 410 : $status ) . ' ';
		$dest = preg_replace_callback( '/\$(\d)/', function( $d ) use ( $m ) { return $m[ (int) $d[1] ] ?? ''; }, $p[2] );
		return $status . ' ' . rtrim( str_replace( '\\%', '%', $dest ), '/' );
	}
	return null;
};
$nginx_sim = function( $path ) use ( $nl ) {
	foreach ( $nl as $line ) {
		if ( ! preg_match( '/^location (~\*?) "(.*)" \{ return (\d+)(?: "(.*)")?; \}$/', $line, $p ) ) continue;
		if ( 1 !== preg_match( '@' . str_replace( '@', '\\@', $p[2] ) . '@' . ( '~*' === $p[1] ? 'i' : '' ), $path, $m ) ) continue;
		$dest = preg_replace_callback( '/\$(\d)/', function( $d ) use ( $m ) { return $m[ (int) $d[1] ] ?? ''; }, str_replace( '$is_args$args', '', $p[4] ?? '' ) );
		return $p[3] . ' ' . rtrim( $dest, '/' );
	}
	return null;
};
$requests = array( '/vieja', '/vieja/', '/VIEJA', '/promo/', '/PROMO', '/tienda/abc', '/tiendas', '/blog/12/hola', '/blog/12/hola/', '/blog/x/hola', '/producto-12/ficha', '/x/producto-5', '/producto-7', '/old', '/old/a/b', '/older', '/borrada', '/legal/', '/nada', '/micupon/x', '/x/catalogo.pdf', '/cafe', '/seccion/Abc', '/SECCION/abc', '/seccion/a1', '/a1', '/go/otro.test' );
foreach ( $requests as $path ) {
	$want = $wordpress( $path );
	check( $want === $apache_sim( $path ), "Apache lleva $path a «" . var_export( $apache_sim( $path ), true ) . '» y WordPress a «' . var_export( $want, true ) . '».' );
	check( $want === $nginx_sim( $path ), "nginx lleva $path a «" . var_export( $nginx_sim( $path ), true ) . '» y WordPress a «' . var_export( $want, true ) . '».' );
}

// Sólo muestra texto: el gestor no escribe archivos del servidor.
$src = file_get_contents( __DIR__ . '/../digitalisimo-seo/includes/class-redirections.php' );
check( ! preg_match( '/\b(file_put_contents|fopen\s*\([^)]*[\'"][wa]|insert_with_markers|save_mod_rewrite_rules)\b/', substr( $src, strpos( $src, 'Reglas del servidor' ), strpos( $src, '/* CSV.' ) - strpos( $src, 'Reglas del servidor' ) ) ), 'La exportación no escribe archivos del servidor.' );

echo "Reglas del servidor: Apache y nginx llevan cada petición al mismo destino que WordPress.\n";
