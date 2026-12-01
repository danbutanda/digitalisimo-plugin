<?php
/**
 * PENDIENTE de la fase siguiente (revisión 2 de la fase 2): la exportación salió de esta versión y esta prueba no corre en
 * la CI. Antes de volver a activarla hay que cubrir los hallazgos anotados en docs/fusion/seo-lo-mejor.md y probar en un
 * OpenLiteSpeed real de staging.
 *
 * Fase 2 de docs/fusion/seo-lo-mejor.md: exportar las redirecciones activas como reglas de .htaccess (Apache, LiteSpeed y
 * OpenLiteSpeed), sólo como texto para copiar.
 *
 * Revisión 1 (seo-f2-reports/REVISION-1.md): sólo se exportan reglas con destino fijo (nunca capturas: una captura podía
 * llevar CR LF a la cabecera Location), nunca alcanzan lo que WordPress no redirige (escritorio, acceso, REST y la ruta
 * privada), nunca forman bucles ni cadenas, y el servidor sólo redirige una petición si WordPress la llevaría al mismo
 * destino (si no, la deja pasar y la atiende WordPress). Sólo directivas que OpenLiteSpeed entiende: RewriteEngine,
 * RewriteCond y RewriteRule con R=301/302, L, NE y NC. Se simula el servidor con las mismas peticiones.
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
require __DIR__ . '/../../digitalisimo-seo/includes/class-redirections.php';
function check( $condition, $message ) { if ( ! $condition ) throw new RuntimeException( $message ); }
$r     = Digitalisimo_Integrations_Redirections::class;
$guard = array( 'rest' => 'wp-json', 'private' => 'acceso-secreto' );

$rule = function( $id, $pattern, $cmp, $to, $code = 301, array $extra = array() ) {
	return $extra + array( 'id' => $id, 'sources' => json_encode( array( array( 'pattern' => $pattern, 'comparison' => $cmp, 'ignore' => $extra['ignore'] ?? '' ) ) ), 'url_to' => $to, 'header_code' => $code, 'origin' => 'manual', 'status' => 'active', 'starts' => null, 'ends' => null );
};
$rows = array(
	$rule( 1, 'vieja', 'exact', '/nueva/' ),
	$rule( 2, 'Promo', 'exact', 'https://sitio.test/ofertas/', 302, array( 'ignore' => 'case' ) ),
	$rule( 3, 'tienda', 'start', '/productos/', 307 ),
	$rule( 4, '^producto-viejo', 'regex', '/nuevo/' ),
	$rule( 5, '^blog/(.*)$', 'regex', '/x/$1.html' ),
	$rule( 6, '^cat/([^/]+)$', 'regex', '/c/$1' ),
	$rule( 7, '^docs/(.*)$', 'regex', '/noticias/$1/' ),
	$rule( 8, 'a', 'exact', '/b/' ),
	$rule( 9, 'b', 'exact', '/a/' ),
	$rule( 10, '^item', 'regex', '/items/' ),
	$rule( 11, 'oferta', 'exact', '/precio-$1/' ),
	$rule( 12, 'admin', 'contains', '/panel/' ),
	$rule( 13, 'borrada', 'exact', '', 410 ),
	$rule( 14, 'legal', 'exact', '', 451 ),
	$rule( 15, 'temporal', 'exact', '/x/', 301, array( 'starts' => '2030-01-01 00:00:00' ) ),
	$rule( 16, 'con?x=1', 'exact', '/y/' ),
	$rule( 17, 'renombrada', 'exact', '/nueva-direccion/', 301, array( 'origin' => 'slug' ) ),
	$rule( 18, '(*UTF8)xyz', 'regex', '/z/' ),
	$rule( 19, '^a\\\\b', 'regex', '/y/' ),
	$rule( 20, 'c', 'exact', '/d/' ),
	$rule( 21, 'd', 'exact', '/e/' ),
	$rule( 23, 'secreto', 'contains', '/publico/' ),
	$rule( 24, 'cafe', 'exact', '/caf%C3%A9/' ),
	$rule( 25, '^Seccion/[a-z]+$', 'regex', '/s/', 301, array( 'ignore' => 'catalogo' === 'x' ? '' : 'case' ) ),
	$rule( 26, '"foo', 'regex', '/q/' ),
	$rule( 27, 'catalogo.pdf', 'end', '/descargas/catalogo/' ),
	$rule( 28, 'apagada', 'exact', '/w/', 301, array( 'status' => 'inactive' ) ),
);

$out     = $r::server_rules( $rows, '/', 'sitio.test', $guard );
$why     = array(); foreach ( $out['skipped'] as $skip ) $why[ $skip['id'] ] = $skip['reason']; ksort( $why );
$want    = array( 3 => 'code', 5 => 'captures', 6 => 'captures', 7 => 'captures', 8 => 'loop', 9 => 'loop', 10 => 'loop', 11 => 'captures', 13 => 'code', 14 => 'code', 15 => 'scheduled', 16 => 'query', 17 => 'slug', 18 => 'regex', 19 => 'regex', 20 => 'loop', 26 => 'regex' );
check( $want === $why, 'Lo que se queda en WordPress, con su motivo: ' . json_encode( $why ) );
check( 9 === $out['count'], 'Reglas exportadas: ' . $out['count'] . "\n" . $out['text'] );
foreach ( $want as $reason ) check( isset( $r::server_skip_labels()[ $reason ] ), 'Cada motivo tiene su texto: ' . $reason );

// Nunca sale una captura ni un carácter de control: sin $n no hay nada de la petición en la cabecera Location.
check( ! preg_match( '/\$\d/', $out['text'] ) && ! preg_match( '/[\x00-\x08\x0B-\x1F\x7F]/', $out['text'] ), 'Ningún destino exportado usa capturas: ' . $out['text'] );
// Sólo el subconjunto de mod_rewrite que entiende OpenLiteSpeed.
$al = explode( "\n", trim( $out['text'] ) );
foreach ( $al as $line ) {
	if ( '' === $line || '#' === $line[0] ) continue;
	check( 'RewriteEngine On' === $line || 0 === strpos( $line, 'RewriteCond %{REQUEST_URI} ' ) || 0 === strpos( $line, 'RewriteRule ' ), 'Directiva fuera de RewriteEngine, RewriteCond y RewriteRule: ' . $line );
	if ( preg_match( '/\[([^\]]*)\]$/', $line, $f ) ) foreach ( explode( ',', $f[1] ) as $flag ) check( in_array( $flag, array( 'R=301', 'R=302', 'L', 'NE', 'NC', 'QSA' ), true ), 'Bandera que OpenLiteSpeed no entiende: ' . $flag );
}
check( false === strpos( $out['text'], 'IfModule' ) && 0 === strpos( $al[0], '#' ) && in_array( 'RewriteEngine On', $al, true ), 'Comentarios arriba y RewriteEngine On: ' . $out['text'] );
check( (bool) preg_grep( '#^RewriteRule \^vieja/\?\$ /nueva/ \[R=301,L,NE\]$#', $al ) && (bool) preg_grep( '#^RewriteRule \^Promo/\?\$ https://sitio\.test/ofertas/ \[R=302,L,NE,NC\]$#', $al ) && (bool) preg_grep( '#/caf\\\\%C3\\\\%A9/ \[R=301,L,NE\]$#', $al ), 'Reglas: ' . $out['text'] );
$exact_at = array_keys( preg_grep( '#vieja/#', $al ) )[0];
$regex_at = array_keys( preg_grep( '#producto-viejo#', $al ) )[0];
check( $exact_at < $regex_at, 'Las exactas van antes que los patrones, como en WordPress.' );

// Simulación: WordPress (find + destination + follow, sin lo que skip_request exime) frente a cada servidor.
$index  = $r::build_index( array_filter( $rows, function( $row ) { return 'active' === $row['status']; } ) );
$exempt = function( $path ) use ( $guard ) { return (bool) preg_match( '#(^|/)(wp-admin|wp-login\.php)(/|$)|^/(' . $guard['rest'] . '|' . $guard['private'] . '|xmlrpc\.php)(/|$)#', $path ); };
$wordpress = function( $path ) use ( $r, $index, $exempt ) {
	if ( $exempt( $path ) ) return null;
	$rel   = trim( $path, '/' );
	$match = $r::find( $index, $rel, '' );
	if ( ! $match ) return null;
	if ( 'slug' === ( $match['rule']['o'] ?? '' ) ) return null; // Sólo si la dirección vieja da 404: aquí no se sabe.
	$code = (int) $match['rule']['c'];
	if ( in_array( $code, array( 410, 451 ), true ) ) return $code . ' ';
	$to = $r::follow( $index, $r::destination( $match ), $rel, 'sitio.test', '/', null );
	return '' === $to ? 'bucle' : $code . ' ' . $to;
};
$apache_sim = function( $path ) use ( $al ) {
	$rel   = ltrim( $path, '/' );
	$conds = array();
	foreach ( $al as $line ) {
		if ( preg_match( '/^RewriteCond %\{REQUEST_URI\} (!?)(\S+)$/', $line, $c ) ) { $conds[] = $c; continue; }
		if ( ! preg_match( '/^RewriteRule (\S+) (\S+) \[([^\]]*)\]$/', $line, $p ) ) continue;
		$pass = true;
		foreach ( $conds as $c ) { $hit = 1 === preg_match( '@' . str_replace( '@', '\\@', $c[2] ) . '@', $path ); if ( $hit === ( '!' === $c[1] ) ) $pass = false; }
		$conds = array(); // Una condición sólo vale para la regla que sigue.
		if ( ! $pass ) continue;
		$flags = explode( ',', $p[3] );
		$match = @preg_match( '@' . str_replace( '@', '\\@', $p[1] ) . '@' . ( in_array( 'NC', $flags, true ) ? 'i' : '' ), $rel );
		if ( false === $match ) throw new RuntimeException( 'Regex inválida: ' . $p[1] );
		if ( 1 !== $match ) continue;
		$status = preg_grep( '/^R=/', $flags );
		return (int) substr( (string) reset( $status ), 2 ) . ' ' . str_replace( '\\%', '%', $p[2] );
	}
	return null;
};
$requests = array( '/vieja', '/vieja/', '/VIEJA', '/promo/', '/PROMO', '/tienda/abc', '/tiendas', '/producto-viejo/ficha', '/producto-viejo/ficha/', '/producto-viejo-2', '/producto-viejo-2/', '/blog/hola/', '/blog/hola', '/cat/x', "/cat/x\r\nSet-Cookie: a=b", '/docs/a/b/', '/a/', '/b', '/item', '/items/', '/oferta/', '/borrada', '/legal/', '/nada', '/c/', '/d', '/renombrada/', '/wp-admin/', '/wp-admin/admin.php', '/sub/wp-admin/x', '/wp-login.php', '/wp-json/wp/v2/posts', '/xmlrpc.php', '/acceso-secreto/', '/acceso-secreto/x', '/mi-secreto', '/cafe', '/seccion/abc', '/SECCION/abc', '/seccion/abc/', '/x/catalogo.pdf', '/"foo', '/administracion' );
$served = 0;
foreach ( $requests as $path ) {
	$want = $wordpress( $path );
	$got  = $apache_sim( $path );
	if ( null === $got ) continue; // La petición pasa y la atiende WordPress.
	$served++;
	check( $got === $want, 'El servidor lleva ' . json_encode( $path ) . ' a «' . $got . '» y WordPress a «' . var_export( $want, true ) . '».' );
	$next = explode( ' ', $got, 2 )[1];
	if ( '/' === $next[0] ) check( null === $apache_sim( strtok( $next, '?' ) ), "El servidor encadenaría $path → $next con otra regla." );
}
foreach ( array( '/vieja/', '/promo/', '/producto-viejo/ficha', '/d', '/cafe', '/seccion/abc', '/x/catalogo.pdf', '/administracion' ) as $path ) check( null !== $apache_sim( $path ), "El servidor debe atender $path." );
foreach ( array( '/wp-admin/', '/wp-admin/admin.php', '/sub/wp-admin/x', '/wp-login.php', '/wp-json/wp/v2/posts', '/xmlrpc.php', '/acceso-secreto/x', '/mi-secreto' ) as $path ) {
	if ( '/mi-secreto' === $path ) { check( null !== $apache_sim( $path ), 'Una regla que contiene la palabra de la ruta privada sigue sirviendo fuera de ella.' ); continue; }
	check( null === $apache_sim( $path ), "El servidor nunca debe tocar $path." );
}
check( null === $apache_sim( '/producto-viejo/ficha/' ) && null === $apache_sim( '/seccion/abc/' ), 'Una regex con la barra final de la petición se deja a WordPress (compara la ruta sin barras).' );

// Sitio en subcarpeta: el .htaccess está en la carpeta del sitio (rutas relativas a ella); las condiciones ven la ruta
// completa y los destinos del sitio llevan la carpeta.
$sub = $r::server_rules( array( $rows[0], $rows[3] ), '/sub/', 'sitio.test', $guard );
check( false !== strpos( $sub['text'], 'RewriteRule ^vieja/?$ /sub/nueva/ [R=301,L,NE]' ) && false !== strpos( $sub['text'], '!^/sub/(' ), 'Subcarpeta: ' . $sub['text'] );

// Una regla que se queda en WordPress también cuenta para las cadenas: con una mudanza «^(.*)$» → otro dominio, WordPress
// lleva /vieja hasta el dominio nuevo; el servidor se quedaría en /nueva/. Se queda en WordPress.
$move = $r::server_rules( array( $rows[0], $rule( 22, '^(.*)$', 'regex', 'https://nuevo.test/$1' ) ), '/', 'sitio.test', $guard );
$mw   = array(); foreach ( $move['skipped'] as $skip ) $mw[ $skip['id'] ] = $skip['reason']; ksort( $mw );
check( array( 1 => 'loop', 22 => 'captures' ) === $mw && 0 === $move['count'], 'Mudanza con capturas: nada pasa al servidor: ' . json_encode( $mw ) );

// Sólo muestra texto: el gestor no escribe archivos del servidor.
$src = file_get_contents( __DIR__ . '/../../digitalisimo-seo/includes/class-redirections.php' );
check( ! preg_match( '/\b(file_put_contents|fopen\s*\([^)]*[\'"][wa]|insert_with_markers|save_mod_rewrite_rules)\b/', substr( $src, strpos( $src, 'Reglas para .htaccess' ), strpos( $src, '/* CSV.' ) - strpos( $src, 'Reglas para .htaccess' ) ) ), 'La exportación no escribe archivos del servidor.' );

echo "Reglas de .htaccess: sin capturas, sin bucles, sin tocar el escritorio y con el mismo destino que WordPress ($served peticiones atendidas por el servidor).\n";
