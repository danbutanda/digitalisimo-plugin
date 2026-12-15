<?php
/**
 * Marca propia, fase 2, opción A (docs/MARCA_PROPIA.md): el paquete transformado al empaquetar y sus originales.
 * Arma un plugin mínimo en una carpeta temporal, lo empaqueta con scripts/marca-empaquetar.mjs (Node) y comprueba, con
 * las clases reales copiadas a esa carpeta:
 * - K1 el paquete: `elementor/` → `motor/`, copias transformadas y renombradas, documentación fuera, originales en
 *   `marca/originales.php` (empieza con `<?php exit;`), `marca/indice.php`, `marca/reglas.php` y `marca/arbol.php`;
 *   ningún archivo no PHP con «elementor» en la ruta o el contenido;
 * - K2 los originales se leen del archivo con su sha256;
 * - K3 marca apagada: se despliegan en `uploads/digitalisimo-elements/base-<versión>/` (el árbol del núcleo sin PHP con
 *   los originales, y `p/` con los de PRO y módulos, con sus url() relativos apuntando al plugin) y las URL del núcleo y
 *   de cada archivo cambiado apuntan ahí;
 * - K4 marca encendida: las URL registradas con el nombre original salen con el publicado;
 * - K5 la huella del árbol: igual tras empaquetar, distinta si alguien cambia un archivo; borrar los originales.
 * El despliegue nunca copia a uploads algo que un servidor pueda ejecutar (`.PHP`, `.phtml`, `.php7`, `.phar`…).
 * Falla con el código anterior: no existen scripts/marca-empaquetar.mjs ni class-package.php.
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'DIGITALISIMO_ELEMENTS_VERSION', '9.9.9' );
define( 'HOUR_IN_SECONDS', 3600 );
$GLOBALS['fails']  = 0;
$GLOBALS['checks'] = 0;
function check( $ok, $what, $detail = '' ) {
	$GLOBALS['checks']++;
	if ( $ok ) {
		echo "ok · $what\n";
	} else {
		$GLOBALS['fails']++;
		echo "FALLA · $what" . ( '' !== $detail ? ' · ' . substr( is_string( $detail ) ? $detail : json_encode( $detail, JSON_UNESCAPED_SLASHES ), 0, 900 ) : '' ) . "\n";
	}
}
$repo = dirname( __DIR__ );
if ( ! is_file( $repo . '/scripts/marca-empaquetar.mjs' ) || ! is_file( $repo . '/digitalisimo-elements/modules/digitalisimo-marca/class-package.php' ) ) {
	echo "FALLA no existe el empaquetado de la marca propia (código anterior)\n";
	exit( 1 );
}
$tmp = sys_get_temp_dir() . '/digi-mp-pkg-' . getmypid();
define( 'WP_CONTENT_DIR', $tmp . '/wp-content' );
$pl  = WP_CONTENT_DIR . '/plugins/digitalisimo-elements';
$put = static function ( $rel, $data ) use ( $pl ) {
	@mkdir( dirname( $pl . '/' . $rel ), 0777, true );
	file_put_contents( $pl . '/' . $rel, $data );
};
$put( 'pro-elements.php', "<?php\n// stub\n" );
$put( 'marca/reglas.json', file_get_contents( $repo . '/digitalisimo-elements/marca/reglas.json' ) );
$put( 'elementor/elementor.php', "<?php\n// núcleo\n" );
$put( 'elementor/digitalisimo-core.json', '{"version":"4.3.5","source":"elementor.4.3.5.zip"}' );
$put( 'elementor/readme.txt', "=== Elementor ===\n" );
$put( 'elementor/assets/css/frontend.min.css', '.elementor-widget{color:red}.elementor-kit-1 a{background:url(../images/x.png)}' );
$put( 'elementor/assets/lib/eicons/css/elementor-icons.min.css', '.eicon-elementor:before{content:"x";font-family:eicons;src:url(../fonts/eicons.woff2)}' );
$put( 'elementor/assets/lib/eicons/fonts/eicons.woff2', "binario" );
$put( 'elementor/assets/js/frontend.min.js', 'window.elementorFrontend={};document.querySelector(".elementor-element");' );
$put( 'elementor/assets/images/x.png', 'png' );
$put( 'elementor/assets/js/frontend.js.map', '{"sources":["elementor"]}' );
$put( 'elementor/assets/js/frontend.js', "window.elementorFrontend = {};\n" );
$put( 'elementor/assets/js/solo.js', 'console.log("sin min");' );
$put( 'assets/css/widget-x.min.css', '.elementor-x{background:url(../images/y.png)}' );
$put( 'assets/images/y.png', 'png' );
$put( 'assets/js/ok.js', 'console.log(1);' );
// Lo que el servidor lee para pintar, la licencia y una fuente con «elementor» en los nombres de glifos.
$put( 'elementor/assets/shapes/wave.svg', '<svg><path class="elementor-shape-fill" d="M0"/></svg>' );
$put( 'elementor/modules/atomic-widgets/elements/x/x.html.twig', "{% import 'elementor/macros' as m %}{# elementor #}<div class=\"elementor-x {{ m.c('elementor-element') }}\"></div>" );
$put( 'elementor/modules/mcp/static-resources/abilities/a.md', "Usa elementor-create-page con Elementor.\n" );
$put( 'modules/digitalisimo-sales/data/k.json', '{"template":"elementor_canvas"}' );
$put( 'elementor/license.txt', "Elementor es GPL.\n" );
$put( 'elementor/assets/lib/eicons/fonts/eicons.ttf', file_get_contents( $repo . '/digitalisimo-elements/elementor/assets/lib/eicons/fonts/eicons.ttf' ) );
foreach ( glob( $repo . '/digitalisimo-elements/modules/digitalisimo-marca/*.php' ) as $f ) {
	$put( 'modules/digitalisimo-marca/' . basename( $f ), file_get_contents( $f ) );
}
$out = shell_exec( 'node ' . escapeshellarg( $repo . '/scripts/marca-empaquetar.mjs' ) . ' ' . escapeshellarg( $pl ) . ' --json 2>&1' );
$rep = json_decode( (string) $out, true );
check( is_array( $rep ), 'K1 el empaquetado corre', $out );

// K1 -------------------------------------------------------------------------------------------------------------------
check( ! is_dir( $pl . '/elementor' ) && is_file( $pl . '/motor/elementor.php' ) && is_file( $pl . '/motor/digitalisimo-core.php' ) && ! is_file( $pl . '/motor/digitalisimo-core.json' ), 'K1 elementor/ → motor/ y el manifiesto como PHP' );
check( is_file( $pl . '/motor/assets/lib/eicons/css/dg-icons.min.css' ) && ! is_file( $pl . '/motor/assets/lib/eicons/css/elementor-icons.min.css' ), 'K1 el archivo con «elementor» en el nombre se publica renombrado' );
check( '.dg-widget{color:red}.dg-kit-1 a{background:url(../images/x.png)}' === file_get_contents( $pl . '/motor/assets/css/frontend.min.css' ), 'K1 el CSS transformado en su lugar, con su url() intacto', file_get_contents( $pl . '/motor/assets/css/frontend.min.css' ) );
check( ! is_file( $pl . '/motor/readme.txt' ) && ! is_file( $pl . '/motor/assets/js/frontend.js.map' ), 'K1 readme y mapas no se publican' );
check( 0 === strpos( (string) file_get_contents( $pl . '/marca/originales.php' ), '<?php exit;' ) && is_file( $pl . '/marca/indice.php' ) && is_file( $pl . '/marca/reglas.php' ) && ! is_file( $pl . '/marca/reglas.json' ) && is_file( $pl . '/marca/arbol.php' ), 'K1 originales, índice, reglas y huella como PHP' );
$trace = array();
$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $pl, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	$rel = substr( (string) $f, strlen( $pl ) + 1 );
	if ( ! preg_match( '/\.php$/', $rel ) && ( preg_match( '/elementor/i', $rel ) || preg_match( '/elementor/i', (string) file_get_contents( (string) $f ) ) ) ) {
		$trace[] = $rel;
	}
}
check( array() === $trace, 'K1 ningún archivo que se pueda pedir por URL lleva «elementor»', $trace );

// Clases reales desde la copia empaquetada.
function apply_filters( $t, $v ) {
	// Las pruebas corren en la línea de órdenes: `cli()` responde lo que diga $GLOBALS['cli'] (sin él, lo real).
	if ( 'digitalisimo_elements_marca_cli' === $t ) {
		return array_key_exists( 'cli', $GLOBALS ) ? $GLOBALS['cli'] : $v;
	}
	return isset( $GLOBALS['filters'][ $t ] ) ? $GLOBALS['filters'][ $t ] : $v;
}
$GLOBALS['cli'] = false;
$GLOBALS['transient_writes'] = 0;
function get_transient( $k ) {
	return $GLOBALS['transients'][ $GLOBALS['blog'] ?? 1 ][ $k ] ?? false;
}
function set_transient( $k, $v = null, $t = 0 ) {
	if ( ! empty( $GLOBALS['multisite'] ) ) {
		$GLOBALS['transient_writes']++;
		$GLOBALS['transients'][ $GLOBALS['blog'] ?? 1 ][ $k ] = $v;
	}
	return true;
}
function get_file_data() {
	return array();
}
function get_template() {
	return 'digitalisimo-theme';
}
function get_stylesheet() {
	return 'digitalisimo-theme';
}
function add_filter() {}
function add_action() {}
function did_action( $t ) {
	return 1;
}
function get_option( $k, $d = false ) {
	if ( ! empty( $GLOBALS['multisite'] ) ) {
		return $GLOBALS['blogs'][ $GLOBALS['blog'] ?? 1 ][ $k ] ?? $d;
	}
	return $GLOBALS['options'][ $k ] ?? $d;
}
function is_multisite() {
	return ! empty( $GLOBALS['multisite'] );
}
function get_site_option( $k, $d = false ) {
	return $d;
}
function get_sites( $a = array() ) {
	return array_keys( $GLOBALS['blogs'] );
}
function switch_to_blog( $id ) {
	$GLOBALS['blog'] = $id;
}
function restore_current_blog() {
	$GLOBALS['blog'] = 1;
}
function update_option( $k, $v, $a = null ) {
	$GLOBALS['options'][ $k ] = $v;
	return true;
}
function delete_option( $k ) {
	unset( $GLOBALS['options'][ $k ] );
	return true;
}
$GLOBALS['scheduled'] = array();
function wp_next_scheduled( $h ) {
	return $GLOBALS['scheduled'][ $h ] ?? false;
}
function wp_schedule_single_event( $t, $h ) {
	$GLOBALS['scheduled'][ $h ] = $t;
	return true;
}
function wp_clear_scheduled_hook( $h ) {
	unset( $GLOBALS['scheduled'][ $h ] );
	return 1;
}
function content_url( $p = '' ) {
	return 'https://ensayo.test/wp-content/' . $p;
}
function plugins_url( $p = '', $f = '' ) {
	return 'https://ensayo.test/wp-content/plugins/digitalisimo-elements' . ( '' !== $p ? '/' . ltrim( $p, '/' ) : '' );
}
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['http_log'][] = $url;
	$r = isset( $GLOBALS['http'] ) ? call_user_func( $GLOBALS['http'], $url ) : 200;
	return is_array( $r ) ? $r : array( 'code' => (int) $r );
}
function wp_remote_retrieve_header( $r, $h ) {
	return $r['type'] ?? '';
}
function wp_remote_retrieve_response_code( $r ) {
	return $r['code'] ?? 0;
}
function is_wp_error( $r ) {
	return false;
}
function admin_url( $p = '' ) {
	return 'https://ensayo.test/wp-admin/' . ltrim( $p, '/' );
}
function home_url( $p = '' ) {
	return 'https://ensayo.test/' . ltrim( $p, '/' );
}
function current_user_can( $c ) {
	$GLOBALS['caps_asked'][] = $c;
	return true;
}
function rest_url( $p = '' ) {
	return 'https://ensayo.test/wp-json/' . ltrim( $p, '/' );
}
function register_rest_route( $ns, $route, $args = array() ) {
	$GLOBALS['rest_routes'][ $ns . $route ] = $args;
	return true;
}
function esc_html( $s ) {
	return $s;
}
function is_admin() {
	return ! empty( $GLOBALS['is_admin'] );
}
function wp_doing_ajax() {
	return false;
}
function trailingslashit( $s ) {
	return rtrim( $s, '/' ) . '/';
}
final class Digitalisimo_Elements_Core {
	public static function bundled() {
		return true;
	}
}
foreach ( array( 'class-map.php', 'class-addons.php', 'class-toggle.php', 'class-transform.php', 'class-package.php', 'class-front-layer.php' ) as $f ) {
	require $pl . '/modules/digitalisimo-marca/' . $f;
}
use Digitalisimo\Elements\Marca\Package;

// K2 -------------------------------------------------------------------------------------------------------------------
check( Package::transformed() && 'motor/assets/lib/eicons/css/dg-icons.min.css' === ( Package::index()['motor/assets/lib/eicons/css/elementor-icons.min.css'] ?? '' ) && null === Package::index()['motor/readme.txt'], 'K2 el índice dice qué se publicó y con qué nombre' );
check( '.elementor-widget{color:red}.elementor-kit-1 a{background:url(../images/x.png)}' === Package::original( 'motor/assets/css/frontend.min.css' ), 'K2 el original se lee del archivo de datos' );
check( "=== Elementor ===\n" === Package::original( 'motor/readme.txt' ) && null === Package::original( 'no/existe.css' ), 'K2 también lo que no se publica; lo que no está, null' );

// K3 -------------------------------------------------------------------------------------------------------------------
Package::reset( null, 'off' );
// Lo que un servidor podría ejecutar no se despliega en uploads, se llame como se llame (filtro sin distinguir mayúsculas).
$exec = array( 'motor/assets/a.PHP', 'motor/assets/b.phtml', 'motor/assets/c.php7', 'motor/assets/d.phar', 'motor/assets/e.Php5' );
foreach ( $exec as $rel ) {
	file_put_contents( $pl . '/' . $rel, '<?php echo 1;' );
}
check( Package::deploy() && Package::deployed(), 'K3 con la marca apagada, los originales se despliegan' );
$deployed_exec = array_values( array_filter( $exec, static function ( $rel ) { return is_file( Package::base()['dir'] . '/' . $rel ); } ) );
check( array() === $deployed_exec, 'K3 nada ejecutable (.PHP, .phtml, .php7, .phar…) se despliega en uploads', $deployed_exec );
$u0 = 'https://ensayo.test/wp-content/plugins/digitalisimo-elements/motor/assets/b.PHTML';
check( $u0 === Package::map_url( $u0 ), 'K3 y su URL nunca apunta a uploads' );
foreach ( $exec as $rel ) {
	unlink( $pl . '/' . $rel );
}
$cfg = 'var c = {"urls":{"assets":"https:\\/\\/ensayo.test\\/wp-content\\/plugins\\/digitalisimo-elements\\/motor\\/assets\\/"}};<script src="https://ensayo.test/wp-content/plugins/digitalisimo-elements/motor/assets/js/frontend.min.js"><img src="https://ensayo.test/wp-content/plugins/digitalisimo-elements/motor/assets/images/x.png">';
$off = Package::off_urls( $cfg );
check( false !== strpos( $off, 'uploads\\/digitalisimo-elements\\/base-9.9.9\\/motor\\/assets\\/' ) && false !== strpos( $off, 'uploads/digitalisimo-elements/base-9.9.9/motor/assets/js/frontend.min.js' ), 'K3 con la marca apagada, la configuración (urls.assets, también con \\/) y lo que cambió apuntan a los originales', $off );
check( false !== strpos( $off, 'src="https://ensayo.test/wp-content/plugins/digitalisimo-elements/motor/assets/images/x.png"' ), 'K3 lo que no cambió (igual en el plugin) sale del plugin: nada que reescribir en el contenido', $off );
// P-3 (revisión F3): la API REST no pasa por el búfer; lo que arma con ELEMENTOR_ASSETS_URL también va a los originales.
$u = 'https://ensayo.test/wp-content/plugins/digitalisimo-elements/';
$view = new class() {
	public function get_param( $k ) {
		return 'view';
	}
};
$edit = new class() {
	public function get_param( $k ) {
		return 'edit';
	}
};
$rest = array(
	'icono'  => $u . 'motor/assets/css/frontend.min.css',
	'obj'    => (object) array( 'js' => array( $u . 'motor/assets/js/frontend.min.js' ) ),
	'igual'  => $u . 'motor/assets/images/x.png',
	'n'      => 5,
	'cliente' => '<svg class="&#101;lementor-x">',
);
$r3 = method_exists( Package::class, 'off_rest' ) ? Package::off_rest( $rest, null, $view ) : $rest;
$b3 = Package::base()['url'];
check( $b3 . '/motor/assets/css/frontend.min.css' === $r3['icono'] && array( $b3 . '/motor/assets/js/frontend.min.js' ) === $r3['obj']->js && $u . 'motor/assets/images/x.png' === $r3['igual'] && 5 === $r3['n'] && '<svg class="&#101;lementor-x">' === $r3['cliente'], 'K3 (P-3) REST con la marca apagada: las URL de lo que cambió, a los originales (también en objetos); lo demás y el contenido, igual', $r3 );
$e3 = method_exists( Package::class, 'off_rest' ) ? Package::off_rest( array( 'icono' => $u . 'motor/assets/css/frontend.min.css' ), null, $edit ) : null;
check( is_array( $e3 ) && $u . 'motor/assets/css/frontend.min.css' === $e3['icono'], 'K3 (P-3) con context=edit (datos que se vuelven a guardar) no se toca nada' );
$base = Package::base()['dir'];
check( false !== strpos( $base, '/uploads/digitalisimo-elements/base-9.9.9' ) && '.elementor-widget{color:red}.elementor-kit-1 a{background:url(../images/x.png)}' === @file_get_contents( $base . '/motor/assets/css/frontend.min.css' ) && is_file( $base . '/motor/assets/lib/eicons/css/elementor-icons.min.css' ) && is_file( $base . '/motor/assets/images/x.png' ) && is_file( $base . '/motor/assets/lib/eicons/fonts/eicons.woff2' ) && ! is_file( $base . '/motor/elementor.php' ), 'K3 el árbol del núcleo sin PHP, con los originales y lo que no cambió' );
check( '.elementor-x{background:url(/wp-content/plugins/digitalisimo-elements/assets/images/y.png)}' === @file_get_contents( $base . '/p/assets/css/widget-x.min.css' ), 'K3 (P-4) los originales de PRO con sus url() hacia el plugin, sin el dominio del sitio que desplegó (en una red cada sitio los pide al suyo)', @file_get_contents( $base . '/p/assets/css/widget-x.min.css' ) );
check( method_exists( Package::class, 'site_relative' ) && 'https://cdn.otro.test/wp-content/plugins/x/y.png' === Package::site_relative( 'https://cdn.otro.test/wp-content/plugins/x/y.png', 'https://ensayo.test/wp-content/uploads' ) && '/a/y.png' === Package::site_relative( 'http://Ensayo.test/a/y.png', 'https://ensayo.test/wp-content/uploads' ), 'K3 (P-4) con el plugin en otro dominio (CDN) la URL va entera; del mismo dominio, sin él (también http/https)' );
$u = 'https://ensayo.test/wp-content/plugins/digitalisimo-elements/';
check( 'https://ensayo.test/wp-content/uploads/digitalisimo-elements/base-9.9.9/motor/assets/lib/eicons/css/elementor-icons.min.css?ver=5' === Package::map_url( $u . 'motor/assets/lib/eicons/css/elementor-icons.min.css?ver=5' ), 'K3 una URL del núcleo apunta a los originales desplegados' );
check( $u . 'motor/' === Package::map_url( $u . 'motor/' ) && $u . 'motor/assets/' === Package::map_url( $u . 'motor/assets/' ) && $u . 'motor' === Package::map_url( $u . 'motor' ), 'K3 (F3-3, N-2) una carpeta (la de asset_paths(), que se guarda en _elementor_data y en el 301) nunca va a la copia versionada', Package::map_url( $u . 'motor/' ) );
check( 'https://ensayo.test/wp-content/uploads/digitalisimo-elements/base-9.9.9/p/assets/css/widget-x.min.css' === Package::map_url( $u . 'assets/css/widget-x.min.css' ) && $u . 'assets/js/ok.js' === Package::map_url( $u . 'assets/js/ok.js' ) && $u . 'motor/includes/x.php' === Package::map_url( $u . 'motor/includes/x.php' ), 'K3 lo cambiado de PRO también; lo que no cambió y el PHP, igual' );

check( '<svg><path class="elementor-shape-fill"/></svg>' === Package::off_urls( '<svg><path class="&#101;lementor-shape-fill"/></svg>' ), 'K3 (M-6) con la marca apagada, el HTML sale sin la palabra enmascarada (como el paquete de siempre)' );
// I-7 de la revisión: el búfer de la marca apagada no envuelve descargas, subidas ni admin-post.
$level = ob_get_level();
foreach ( array( 'admin-post.php', 'async-upload.php', 'export.php' ) as $screen ) {
	$GLOBALS['pagenow'] = $screen;
	Package::start_off_buffer();
}
check( $level === ob_get_level(), 'K3 (I-7) sin búfer en admin-post, async-upload ni export' );
$GLOBALS['pagenow'] = 'index.php';
Package::start_off_buffer();
check( $level + 1 === ob_get_level(), 'K3 (I-7) en las demás pantallas, sí' );
ob_end_clean();
// Revisión F3-2 (hallazgo 1, sondas del revisor): el búfer nunca desordena ni pierde bytes.
$page = '<html><head>INICIO</head><body><link href="' . $u . 'motor/assets/css/frontend.min.css?ver=1">';
for ( $i = 0; strlen( $page ) < 200000; $i++ ) {
	$page .= '<p>parrafo ' . $i . '</p>' . "\n";
}
$page .= 'FINAL</body></html>';
$want = Package::off_text( $page );
$run1 = static function ( $start ) use ( $page ) {
	ob_start();
	$base = ob_get_level();
	ob_start(); // el fragmento «final_output» de un tema o plugin: ob_start() al cargar…
	$start();
	foreach ( str_split( $page, 777 ) as $p ) {
		echo $p; // phpcs:ignore
	}
	$final  = ''; // …y en shutdown, prioridad 0, junta los niveles con ob_get_clean().
	$levels = ob_get_level() - $base;
	for ( $i = 0; $i < $levels; $i++ ) {
		$final .= ob_get_clean();
	}
	echo $final; // phpcs:ignore
	return (string) ob_get_clean();
};
$GLOBALS['pagenow'] = 'index.php';
Package::reset( null, 'off' );
$out1 = $run1( static function () { Package::start_off_buffer(); } );
// ob_get_clean() devuelve el búfer sin pasar por su manejador (así es PHP): la página sale entera y en orden, tal cual;
// lo que importa (`urls.assets`, los scripts y hojas encolados) ya se corrigió en su origen.
check( $page === $out1 || $want === $out1, 'K3 (F3-2) con el fragmento «final_output» (ob_get_clean por niveles en shutdown), la página sale entera y en orden', strlen( $page ) . ' / ' . strlen( $out1 ) . ' · ' . substr( $out1, 0, 40 ) );
ob_start();
Package::reset( null, 'off' );
Package::start_off_buffer();
echo $page; // phpcs:ignore
ob_end_flush();
$out2 = (string) ob_get_clean();
check( $want === $out2, 'K3 (F3-2) sin nadie arriba, la página entera pasa por el búfer y sale reescrita' );
// template_redirect y admin_init en la misma petición (o el gancho disparado dos veces): un solo búfer.
Package::reset( null, 'off' );
$lv = ob_get_level();
Package::start_off_buffer();
Package::start_off_buffer();
$nested = ob_get_level() - $lv;
while ( ob_get_level() > $lv ) {
	ob_end_clean();
}
check( 1 === $nested, 'K3 (F3-2) guarda de reentrada: nunca dos búferes de la marca anidados', $nested );
// ob_end_clean de quien está arriba descarta todo, como con cualquier búfer entero (nada de restos sueltos).
Package::reset( null, 'off' );
ob_start();
Package::start_off_buffer();
echo str_repeat( 'a ', 40000 ) . str_repeat( 'X', 20 ); // phpcs:ignore
ob_end_clean();
echo 'FIN'; // phpcs:ignore
$c = (string) ob_get_clean();
check( 'FIN' === $c, 'K3 (F3-2) ob_end_clean tras escribir más de 64 KB: no quedan bytes sueltos', strlen( $c ) );
// El escritorio y admin-ajax no llevan búfer (lo que el editor vuelve a guardar no se reescribe): `urls.assets` se
// corrige en la configuración del núcleo.
Package::reset( null, 'off' );
$GLOBALS['is_admin'] = true;
$lv = ob_get_level();
Package::start_off_buffer();
$adm = ob_get_level() - $lv;
while ( ob_get_level() > $lv ) {
	ob_end_clean();
}
$GLOBALS['is_admin'] = false;
$cfg5 = method_exists( Package::class, 'off_settings' ) ? Package::off_settings( array( 'urls' => array( 'assets' => $u . 'motor/assets/', 'ajaxurl' => 'https://ensayo.test/wp-admin/admin-ajax.php' ), 'document' => array( 'img' => $u . 'motor/assets/css/frontend.min.css' ) ) ) : array();
check( 0 === $adm && ( $cfg5['urls']['assets'] ?? '' ) === Package::base()['url'] . '/motor/assets/' && $u . 'motor/assets/css/frontend.min.css' === ( $cfg5['document']['img'] ?? '' ), 'K3 (F3-2, punto 5) sin búfer en el escritorio ni en admin-ajax; `urls` de la configuración a los originales, y nada más de la configuración', array( $adm, $cfg5 ) );
check( method_exists( Package::class, 'off_assets_url' ) && Package::base()['url'] . '/motor/assets/' === Package::off_assets_url( $u . 'motor/assets/' ), 'K3 (F3-2) `elementor/frontend/assets_url`: la carpeta de los originales' );
// URL guardadas con la carpeta del repositorio (`…/elementor/assets/` en `_elementor_data`): en el paquete es `motor/`.
$leg = Package::off_text( '<img src="' . $u . 'elementor/assets/images/x.png"><link href="' . $u . 'elementor/assets/css/frontend.min.css">' );
check( false !== strpos( $leg, 'src="' . $u . 'motor/assets/images/x.png"' ) && false !== strpos( $leg, Package::base()['url'] . '/motor/assets/css/frontend.min.css' ), 'K3 (F3-2) una URL guardada con `elementor/assets/` sale con `motor/` (o a los originales si cambió), nunca 404', $leg );
check( ! Package::textual_response( array( 'Content-Type: application/octet-stream' ) ) && ! Package::textual_response( array( 'Content-Type: application/json', 'Content-Disposition: attachment; filename=dg-1.json' ) ) && Package::textual_response( array( 'Content-Type: application/json; charset=UTF-8' ) ) && Package::textual_response( array( 'Content-Type: text/html; charset=UTF-8' ) ) && Package::textual_response( array() ), 'K3 (I-7) sólo se reescriben respuestas de texto (HTML, JSON, JS, XML), nunca un adjunto ni un binario' );

// K4 -------------------------------------------------------------------------------------------------------------------
Package::reset( null, 'on' );
check( $u . 'motor/assets/lib/eicons/css/dg-icons.min.css?ver=5' === Package::map_url( $u . 'motor/assets/lib/eicons/css/elementor-icons.min.css?ver=5' ) && $u . 'motor/assets/css/frontend.min.css' === Package::map_url( $u . 'elementor/assets/css/frontend.min.css' ), 'K4 con la marca encendida, el nombre publicado' );
check( ! is_file( $pl . '/motor/assets/js/frontend.js' ) && is_file( $pl . '/motor/assets/js/solo.js' ) && $u . 'motor/assets/js/frontend.min.js?ver=1' === Package::map_url( $u . 'elementor/assets/js/frontend.js?ver=1' ), 'K4 el JS sin minificar que tiene su .min no se publica y su URL sirve el .min (SCRIPT_DEBUG)' );
check( '<link href="https://ensayo.test/wp-content/plugins/digitalisimo-elements/motor/assets/lib/eicons/css/dg-icons.min.css">' === \Digitalisimo\Elements\Marca\Transform::html( '<link href="https://ensayo.test/wp-content/plugins/digitalisimo-elements/motor/assets/lib/eicons/css/elementor-icons.min.css">' ), 'K4 la capa del front usa los nombres del paquete' );

// K6: con el paquete transformado, la marca no se enciende sin la constante de wp-config.php (o el filtro de pruebas).
$GLOBALS['options']['digitalisimo_elements_marca'] = array( 'mode' => 'on', 'force' => true );
Package::reset();
\Digitalisimo\Elements\Marca\Toggle::reset();
check( 'unavailable' === \Digitalisimo\Elements\Marca\Toggle::status()['state'] && ! \Digitalisimo\Elements\Marca\Toggle::active(), 'K6 encendida pero sin la capa del editor validada: no disponible (los originales siguen)' );
$GLOBALS['filters']['digitalisimo_elements_marca_editor_ready'] = true;
$GLOBALS['filters']['digitalisimo_elements_marca_active']       = null;
\Digitalisimo\Elements\Marca\Toggle::reset();
check( 'on' === \Digitalisimo\Elements\Marca\Toggle::status()['state'], 'K6 con el filtro (Playground), se enciende' );

// K5 -------------------------------------------------------------------------------------------------------------------
check( true === Package::tree_ok(), 'K5 la huella del árbol coincide tras empaquetar' );
$tree = include $pl . '/marca/arbol.php';
@mkdir( $pl . '/cache', 0777, true );
file_put_contents( $pl . '/cache/de-otro-plugin.html', 'x' );
file_put_contents( $pl . '/.htaccess', 'Deny from all' );
check( is_array( $tree['paths'] ?? null ) && count( $tree['paths'] ) === $tree['files'] && true === Package::tree_ok(), 'K5 (P-5) lo que otros plugins escriben en la carpeta no cuenta: sólo los archivos que el paquete publicó (marca/arbol.php los lista)' );
unlink( $pl . '/cache/de-otro-plugin.html' );
rmdir( $pl . '/cache' );
unlink( $pl . '/.htaccess' );
file_put_contents( $pl . '/assets/js/ok.js', 'console.log(2);' );
check( false === Package::tree_ok(), 'K5 un archivo cambiado después se detecta' );
Package::remove_originals();
check( is_dir( $base ) && is_file( $base . '/.retirar' ) && ! empty( $GLOBALS['scheduled'][ Package::CLEANUP_HOOK ] ), 'K5 (I-6) al encender la marca, los originales no se borran enseguida: quedan para retirar (páginas en caché)' );
Package::cleanup( time() + 3600 );
check( is_dir( $base ), 'K5 (I-6) antes de un día siguen' );
Package::cleanup( time() + Package::RETIRE_AFTER );
check( ! is_dir( $base ), 'K5 al día siguiente se borran' );

// K7: en una red la carpeta de originales es una para todos los sitios: se borra sólo si todos quedan encendidos.
$GLOBALS['multisite'] = true;
$GLOBALS['blogs']     = array(
	1 => array( \Digitalisimo\Elements\Marca\Toggle::OPTION => array( 'mode' => 'on' ) ),
	2 => array( \Digitalisimo\Elements\Marca\Toggle::OPTION => array( 'mode' => 'off' ) ),
);
check( Package::deploy() && false === Package::remove_originals() && ! is_file( $base . '/.retirar' ), 'K7 en una red con un sitio apagado, los originales se quedan' );
$GLOBALS['blogs'][2][ \Digitalisimo\Elements\Marca\Toggle::OPTION ] = array( 'mode' => 'on' );
// Recorrer la red sólo lee la lista de complementos en caché de cada sitio (revisión F3): nunca la calcula ni la escribe.
$GLOBALS['transients']       = array();
$GLOBALS['transient_writes'] = 0;
$GLOBALS['filters']['digitalisimo_elements_marca_editor_ready'] = true;
check( false === Package::remove_originals() && 0 === $GLOBALS['transient_writes'] && ! is_file( $base . '/.retirar' ), 'K7 (F3) recorrer la red no escribe el transitorio de complementos en cada sitio; sin la lista en caché, el sitio cuenta como apagado', $GLOBALS['transient_writes'] );
$key7 = md5( '#digitalisimo-theme|digitalisimo-theme' );
foreach ( array( 1, 2 ) as $b7 ) {
	$GLOBALS['transients'][ $b7 ][ \Digitalisimo\Elements\Marca\Addons::CACHE ] = array( 'key' => $key7, 'list' => array() );
}
$GLOBALS['filters']['digitalisimo_elements_marca_editor_ready'] = false;
check( false === Package::remove_originals() && ! is_file( $base . '/.retirar' ), 'K7 (I-5) con todos en «on» pero la marca no disponible (paquete sin el editor validado), se quedan' );
$GLOBALS['filters']['digitalisimo_elements_marca_editor_ready'] = true;
check( true === Package::remove_originals() && is_file( $base . '/.retirar' ), 'K7 con todos los sitios en vigor, quedan para retirar' );
Package::cleanup( time() + Package::RETIRE_AFTER );
check( ! is_dir( $base ), 'K7 y se borran al día siguiente' );
$GLOBALS['multisite'] = false;

// K8: lo que el servidor lee, publicado original y enmascarado; la licencia entera en .php; la fuente corregida.
$svg = (string) file_get_contents( $pl . '/motor/assets/shapes/wave.svg' );
check( '<svg><path class="&#101;lementor-shape-fill" d="M0"/></svg>' === $svg, 'K8 el separador SVG con la clase original enmascarada (entidad)', $svg );
$twig = (string) file_get_contents( $pl . '/motor/modules/atomic-widgets/elements/x/x.html.twig' );
check( "{% import ('elemen' ~ 'tor/macros') as m %}<div class=\"&#101;lementor-x {{ m.c(('elemen' ~ 'tor-element')) }}\"></div>" === $twig, 'K8 el twig con las cadenas partidas, sin el comentario y la clase con entidad', $twig );
$md = (string) file_get_contents( $pl . '/motor/modules/mcp/static-resources/abilities/a.md' );
check( "Usa elemen\u{200D}tor-create-page con Elemen\u{200D}tor.\n" === $md && "Usa elementor-create-page con Elementor.\n" === \Digitalisimo\Elements\Marca\Map::unmask( $md ), 'K8 la guía del MCP con el separador invisible, que el mapa quita', $md );
$kit = (string) file_get_contents( $pl . '/modules/digitalisimo-sales/data/k.json' );
check( false === stripos( $kit, 'elementor' ) && array( 'template' => 'elementor_canvas' ) === json_decode( $kit, true ), 'K8 el JSON del kit enmascarado y json_decode da lo de siempre', $kit );
check( ! is_file( $pl . '/motor/license.txt' ) && "<?php __halt_compiler();\nElementor es GPL.\n" === (string) @file_get_contents( $pl . '/motor/license.txt.php' ), 'K8 la licencia entera, en un .php que pedido por URL no devuelve nada' );
$ttf = (string) file_get_contents( $pl . '/motor/assets/lib/eicons/fonts/eicons.ttf' );
check( false === stripos( $ttf, 'elementor' ) && strlen( $ttf ) === filesize( $repo . '/digitalisimo-elements/elementor/assets/lib/eicons/fonts/eicons.ttf' ), 'K8 la fuente sin la palabra en los nombres de glifos y del mismo tamaño' );

// K9: revisión F2 (B-1, B-2, B-3). Marca apagada, sin originales desplegados.
$GLOBALS['options'] = array();
$GLOBALS['filters'] = array();
\Digitalisimo\Elements\Marca\Toggle::reset();
$up = dirname( $base );
// B-1 y P-1 (revisión F3): otra petición tiene el cerrojo (está desplegando). Ésta NO espera ni sirve el HTML original
// con los assets transformados, y tampoco enciende la marca sin sus guardas (complementos, editor sin validar): sigue
// APAGADA y los originales que cambiaron salen del paquete por PHP; lo que no cambió, del plugin como siempre.
Package::reset( null, 'off' );
@mkdir( $up, 0755, true );
$held = fopen( $base . '.lock', 'c' );
flock( $held, LOCK_EX );
$t0 = microtime( true );
Package::resolve();
$waited = microtime( true ) - $t0;
$st     = 'https://ensayo.test/wp-admin/admin-ajax.php?digitalisimo_elements_original=9.9.9/';
$css    = Package::map_url( $u . 'motor/assets/lib/eicons/css/elementor-icons.min.css?ver=5' );
check( Package::fallback() && 'off' === Package::mode() && $st . 'motor/assets/lib/eicons/css/elementor-icons.min.css&ver=5' === $css, 'K9 (P-1) sin originales desplegados: la marca sigue apagada y el original que cambió sale por PHP', $css );
check( ! \Digitalisimo\Elements\Marca\Front_Layer::on() && ! \Digitalisimo\Elements\Marca\Toggle::active(), 'K9 (P-1) en ese respaldo no corre la capa del front (ni la del editor): nada de marca sin guardas' );
check( $u . 'motor/assets/images/x.png' === Package::map_url( $u . 'motor/assets/images/x.png' ) && $u . 'motor/assets/images/x.png?v=2' === Package::map_url( $u . 'elementor/assets/images/x.png?v=2' ) && $st . 'p/assets/css/widget-x.min.css' === Package::map_url( $u . 'assets/css/widget-x.min.css' ) && $u . 'assets/js/ok.js' === Package::map_url( $u . 'assets/js/ok.js' ), 'K9 (P-1) lo que no cambió sale del plugin; lo cambiado de PRO, por PHP' );
check( $waited < 1, 'K9 (P-1) no espera a la otra petición (antes, 3 s en cada petición)', round( $waited, 2 ) );
$GLOBALS['pagenow'] = 'index.php';
$lv = ob_get_level();
Package::start_off_buffer();
$started9 = ob_get_level() === $lv + 1;
while ( ob_get_level() > $lv ) {
	ob_end_clean();
}
check( $started9, 'K9 (P-1) el búfer de la marca apagada corre también sin la copia desplegada (antes no, y el HTML pedía los assets transformados)' );
$cfg = 'var c = {"urls":{"assets":"https:\\/\\/ensayo.test\\/wp-content\\/plugins\\/digitalisimo-elements\\/motor\\/assets\\/"}};<link href="https://ensayo.test/wp-content/plugins/digitalisimo-elements/motor/assets/css/frontend.min.css?ver=1"><img src="https://ensayo.test/wp-content/plugins/digitalisimo-elements/motor/assets/images/x.png">';
$off = Package::off_urls( $cfg );
check( false !== strpos( $off, '"assets":"https:\\/\\/ensayo.test\\/wp-admin\\/admin-ajax.php?digitalisimo_elements_original=9.9.9\\/motor\\/assets\\/"' ) && false !== strpos( $off, 'href="' . $st . 'motor/assets/css/frontend.min.css?ver=1"' ) && false !== strpos( $off, 'src="' . $u . 'motor/assets/images/x.png"' ), 'K9 (P-1) la configuración (urls.assets, de donde webpack arma sus trozos) y lo que cambió, por PHP; lo demás igual', $off );
// Lo que sirve por PHP: los originales, con los url() relativos resueltos, y sólo la lista cerrada.
$r = Package::original_response( '9.9.9/motor/assets/css/frontend.min.css' );
check( is_array( $r ) && 0 === strpos( $r[0], 'text/css' ) && '.elementor-widget{color:red}.elementor-kit-1 a{background:url(' . $u . 'motor/assets/images/x.png)}' === $r[1], 'K9 (P-1) sirve el original del núcleo con su url() relativo al plugin', $r );
$r = Package::original_response( '9.9.9/motor/assets/lib/eicons/css/elementor-icons.min.css?ver=5' );
check( is_array( $r ) && false !== strpos( $r[1], '.eicon-elementor:before' ) && false !== strpos( $r[1], 'url(' . $u . 'motor/assets/lib/eicons/fonts/eicons.woff2)' ), 'K9 (P-1) el original de un archivo renombrado, por su nombre original', $r );
$r = Package::original_response( '9.9.9/p/assets/css/widget-x.min.css' );
check( is_array( $r ) && '.elementor-x{background:url(' . $u . 'assets/images/y.png)}' === $r[1], 'K9 (P-1) el original de PRO, con sus url() al plugin', $r );
$r = Package::original_response( '9.9.9/motor/assets/images/x.png' );
check( is_array( $r ) && 'image/png' === $r[0] && 'png' === $r[1], 'K9 (P-1) lo que no cambió, del árbol del plugin', $r );
$deny = array();
foreach ( array( '9.9.9/motor/elementor.php', '9.9.9/motor/assets/lib/eicons/css/dg-icons.min.css', '9.9.9/motor/../marca/originales.php', '9.9.9/motor/assets/../../pro-elements.php', '9.9.9/p/modules/digitalisimo-marca/class-package.php', '9.9.9/motor/readme.txt', '9.9.9/marca/indice.php', 'x/../../wp-config.php', '9.9.9/p/motor/assets/css/frontend.min.css', '9.9.9/motor/assets/css/frontend.min.css%00.png', '9.9.9//etc/passwd' ) as $bad ) {
	if ( null !== Package::original_response( $bad ) ) {
		$deny[] = $bad;
	}
}
check( array() === $deny, 'K9 (P-1) nunca PHP, nombres publicados, rutas con .., otras carpetas ni tipos que no son assets', $deny );
// Revisión F3-2 (hallazgo 3): un enlace simbólico dentro de motor/ no saca nada de fuera, y las exclusiones no
// distinguen mayúsculas (Windows, macOS).
file_put_contents( $tmp . '/secreto.css', 'SECRETO' );
@symlink( $tmp . '/secreto.css', $pl . '/motor/assets/enlace.css' );
@mkdir( $pl . '/motor/assets/dir-enlace-padre', 0777, true );
@symlink( $tmp, $pl . '/motor/assets/dir-enlace' );
$sym = array( Package::original_response( '9.9.9/motor/assets/enlace.css' ), Package::original_response( '9.9.9/motor/assets/dir-enlace/secreto.css' ) );
check( array( null, null ) === $sym, 'K9 (F3-2) nunca sigue un enlace simbólico hacia fuera de motor/', $sym );
@unlink( $pl . '/motor/assets/enlace.css' );
@unlink( $pl . '/motor/assets/dir-enlace' );
$blk = new ReflectionMethod( Package::class, method_exists( Package::class, 'blocked' ) ? 'blocked' : 'index' );
$blk->setAccessible( true );
$cases3 = method_exists( Package::class, 'blocked' ) ? array( $blk->invoke( null, 'motor/Languages/elementor-es_MX.json' ), $blk->invoke( null, 'motor/Assets/lib/eicons/css/DG-icons.min.css' ), $blk->invoke( null, 'motor/assets/CSS/frontend.min.css' ), $blk->invoke( null, 'motor/assets/images/x.png' ) ) : array();
check( array( true, true, true, false ) === $cases3, 'K9 (F3-2) idiomas, nombres publicados y variantes en mayúsculas de un original quedan fuera; lo demás no', $cases3 );
// Revisión F3-2 (hallazgo 2): en admin-ajax, nunca en una página; sin cookies; un año en caché sólo con la versión instalada.
$_GET['digitalisimo_elements_original'] = '9.9.9/motor/assets/css/frontend.min.css';
$h_ok  = method_exists( Package::class, 'response_headers' ) ? Package::response_headers( '9.9.9/motor/assets/css/frontend.min.css', array( 'text/css', 'x' ) ) : array();
$h_old = method_exists( Package::class, 'response_headers' ) ? Package::response_headers( 'zzz/motor/assets/css/frontend.min.css', array( 'text/css', 'x' ) ) : array();
check( 0 === strpos( Package::stream_url( 'motor/assets/a.css' ), 'https://ensayo.test/wp-admin/admin-ajax.php?' ) && ( ! method_exists( Package::class, 'stream_request' ) ? false : ! Package::stream_request() ), 'K9 (F3-2) los originales por PHP van por admin-ajax.php; en una página (sin DOING_AJAX) el parámetro se ignora', Package::stream_url( 'motor/assets/a.css' ) );
check( in_array( 'Cache-Control: private, max-age=31536000, immutable', $h_ok, true ) && ! preg_grep( '/immutable/', $h_old ) && in_array( 'Cache-Control: private, max-age=300', $h_old, true ), 'K9 (F3-2, F3-3 N-5) `immutable` sólo si la versión de la URL es la instalada, y `private` (admin-ajax nunca en una caché compartida)', array( $h_ok, $h_old ) );
$h_gz = Package::response_headers( '9.9.9/motor/assets/css/frontend.min.css', array( 'text/css', 'x' ), true );
check( ! preg_grep( '/^Content-Length/', $h_gz ) && preg_grep( '/^Content-Length: 1$/', Package::response_headers( '9.9.9/motor/assets/css/frontend.min.css', array( 'text/css', 'x' ), false ) ), 'K9 (F3-3, N-5) Content-Length sólo si nadie comprime la salida', $h_gz );
$r6 = Package::original_response( '9.9.9/motor/assets//shapes/wave.svg' );
check( is_array( $r6 ) && 'image/svg+xml' === $r6[0], 'K9 (F3-3, N-6) la doble barra que arma el JS del núcleo (urls.assets + \'/shapes/…\') se colapsa', $r6 );
unset( $_GET['digitalisimo_elements_original'] );
$serve_src = (string) file_get_contents( $pl . '/modules/digitalisimo-marca/class-package.php' );
check( false !== strpos( $serve_src, "header_remove( 'Set-Cookie' )" ), 'K9 (F3-2) `serve()` quita las cookies que otro plugin haya puesto antes' );
// El despliegue se hace después de responder, y una vez listo las URL vuelven a la copia desplegada.
flock( $held, LOCK_UN );
fclose( $held );
Package::deploy_later();
Package::reset( null, 'off' );
Package::resolve();
check( Package::deployed() && ! Package::fallback() && Package::base()['url'] . '/motor/assets/images/x.png' === Package::map_url( $u . 'motor/assets/images/x.png' ), 'K9 (P-1) al terminar la petición se despliega, y la siguiente usa la copia desplegada' );
Package::rmdir( $base );
// El aviso dice lo que pasa de verdad (antes: «funciona con su versión con marca propia»); un intento en curso no avisa.
update_option( Package::FAIL_OPTION, array( 'version' => '9.9.9', 'fails' => 1, 'at' => time(), 'error' => 'no se puede escribir en /x' ) );
ob_start();
Package::notice();
$note = (string) ob_get_clean();
update_option( Package::FAIL_OPTION, array( 'version' => '9.9.9', 'fails' => 1, 'at' => time(), 'error' => 'el despliegue no terminó (la petición se cortó por tiempo o por memoria)' ) );
ob_start();
Package::notice();
$note2 = (string) ob_get_clean();
check( false !== strpos( $note, 'salen por PHP' ) && false === strpos( $note, 'marca propia' ) && '' === $note2, 'K9 (P-1) el aviso no dice que el sitio va con marca propia, y un intento recién empezado no avisa', array( $note, $note2 ) );
file_put_contents( $pl . '/assets/js/ok.js', 'console.log(1);' ); // K5 lo cambió: la huella vuelve a coincidir.
Package::reset( null, 'off' );
Package::resolve();
$h = Package::health();
check( 'recommended' === $h['status'] && false !== strpos( $h['description'], 'salen por PHP' ), 'K9 (P-1) «Salud del sitio»: se ve igual pero más lento (recomendado, no crítico)', $h );
$GLOBALS['http'] = static function ( $url ) {
	return false !== strpos( $url, 'admin-ajax.php' ) ? 403 : 200;
};
$h5 = Package::health();
unset( $GLOBALS['http'] );
check( 'critical' === $h5['status'] && false !== strpos( $h5['description'], 'admin-ajax.php' ) && false !== strpos( $h5['description'], 'robots.txt' ), 'K9 (F3-3, N-5) «Salud del sitio» avisa si /wp-admin/ restringido deja los originales por PHP en 403', $h5 );
delete_option( Package::FAIL_OPTION );
// B-2: cerrojo abandonado (> 10 min): se toma y se despliega; los temporales huérfanos se borran.
@mkdir( $base . '.lock', 0755, true );
touch( $base . '.lock', time() - 700 );
@mkdir( $up . '/base-9.9.9.tmp-99999/motor', 0755, true );
Package::reset( null, 'off' );
check( Package::deploy() && Package::deployed() && ! is_dir( $base . '.lock' ) && ! is_dir( $up . '/base-9.9.9.tmp-99999' ), 'K9 (B-2) un cerrojo abandonado (carpeta de la versión anterior) se toma y el temporal huérfano se borra' );
Package::rmdir( $base );
// B-2: original dañado: falla en el primer error, sin restos, anotado con espera creciente y sin reintentar enseguida.
$orig  = $pl . '/marca/originales.php';
$bak   = file_get_contents( $orig );
$lines = explode( "\n", $bak, 3 );
$entries = json_decode( $lines[1], true );
foreach ( $entries as $i => $e ) {
	$entries[ $i ][4] = str_repeat( '0', 64 );
}
file_put_contents( $orig, $lines[0] . "\n" . json_encode( $entries ) . "\n" . $lines[2] );
Package::reset( null, 'off' );
$ok = Package::deploy();
$f  = Package::failure();
check( ! $ok && 1 === $f['fails'] && false !== strpos( $f['error'], 'original dañado' ) && array() === glob( $up . '/base-*.tmp-*' ) && ! is_dir( $base ), 'K9 (B-2) un original dañado: falla, queda anotado con el motivo y sin restos', $f );
Package::reset( null, 'off' );
Package::resolve();
check( Package::fallback() && 'off' === Package::mode() && 1 === Package::failure()['fails'] && Package::in_backoff(), 'K9 (B-2) la petición siguiente no reintenta (espera) y sirve los originales por PHP' );
check( 300 === Package::backoff( 1 ) && 600 === Package::backoff( 2 ) && 21600 === Package::backoff( 12 ) && ! Package::in_backoff( time() + 301 ), 'K9 (B-2) espera creciente de 5 min hasta 6 h' );
file_put_contents( $orig, $bak );
// B-2: sin permiso de escritura en uploads: anotado, sin tormenta de reintentos.
delete_option( Package::FAIL_OPTION );
@mkdir( $up, 0755, true );
chmod( $up, 0555 );
Package::reset( null, 'off' );
$ok = Package::deploy();
check( ! $ok && false !== strpos( Package::failure()['error'], 'escribir' ), 'K9 (B-2) sin permiso de escritura queda anotado', Package::failure() );
chmod( $up, 0755 );
delete_option( Package::FAIL_OPTION );
// B-3: al actualizar corre el código viejo; se despliega la versión NUEVA del disco y la vieja queda para retirar.
Package::reset( null, 'off' );
check( Package::deploy() && is_dir( $up . '/base-9.9.9' ), 'K9 (B-3) la versión en uso desplegada' );
file_put_contents( $pl . '/pro-elements.php', "<?php\n/**\n * Plugin Name: DIGITALÍSIMO Elements\n * Version: 9.9.10\n */\n" );
Package::after_update( null, array( 'type' => 'plugin', 'action' => 'update', 'plugins' => array( 'otro/otro.php' ) ) );
check( ! is_dir( $up . '/base-9.9.10' ), 'K9 (B-3) la actualización de otro plugin no despliega nada' );
Package::after_update( null, array( 'type' => 'plugin', 'action' => 'update', 'plugins' => array( 'digitalisimo-elements/pro-elements.php' ) ) );
check( is_file( $up . '/base-9.9.10/.listo' ) && '9.9.10' === ( json_decode( (string) file_get_contents( $up . '/base-9.9.10/.listo' ), true )['version'] ?? '' ) && is_file( $up . '/base-9.9.9/.retirar' ), 'K9 (B-3) se despliega la versión nueva (leída del disco) y la anterior queda para retirar' );
Package::cleanup( time() + Package::RETIRE_AFTER );
check( ! is_dir( $up . '/base-9.9.9' ) && is_dir( $up . '/base-9.9.10' ), 'K9 (B-3) un día después la anterior se borra; la nueva queda' );

// K10: revisión F3, P-2 (cerrojos colgados y doble toma). -------------------------------------------------------------
delete_option( Package::FAIL_OPTION );
foreach ( (array) glob( $up . '/base-*' ) as $d ) {
	is_dir( $d ) ? Package::rmdir( $d ) : unlink( $d );
}
$m10 = static function ( $name, $args = array() ) {
	if ( ! method_exists( Package::class, $name ) ) {
		return 'sin ' . $name;
	}
	$r = new ReflectionMethod( Package::class, $name );
	$r->setAccessible( true );
	return $r->invokeArgs( null, $args );
};
// (a) Una petición que muere a medio despliegue (tiempo o memoria: nada lo atrapa). Se simula en otro proceso PHP que
// termina en seco en cuanto el despliegue escribe su primera opción.
$child = $tmp . '/muere.php';
$state = $tmp . '/opciones.json';
file_put_contents( $child, '<?php
define( "ABSPATH", __DIR__ . "/" ); define( "DIGITALISIMO_ELEMENTS_VERSION", "9.9.9" ); define( "HOUR_IN_SECONDS", 3600 );
define( "WP_CONTENT_DIR", ' . var_export( WP_CONTENT_DIR, true ) . ' );
$GLOBALS["o"] = is_file( ' . var_export( $state, true ) . ' ) ? json_decode( file_get_contents( ' . var_export( $state, true ) . ' ), true ) : array();
function apply_filters( $t, $v ) { return $v; } function add_filter() {} function add_action() {} function did_action( $t ) { return 1; }
function get_transient( $k ) { return false; } function set_transient() { return true; } function is_multisite() { return false; }
function get_option( $k, $d = false ) { return $GLOBALS["o"][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS["o"][ $k ] = $v; file_put_contents( ' . var_export( $state, true ) . ', json_encode( $GLOBALS["o"] ) ); echo "muere"; exit( 9 ); }
function delete_option( $k ) { unset( $GLOBALS["o"][ $k ] ); return true; }
function wp_next_scheduled( $h ) { return false; } function wp_schedule_single_event() { return true; }
function content_url( $p = "" ) { return "https://ensayo.test/wp-content/" . $p; }
function plugins_url( $p = "", $f = "" ) { return "https://ensayo.test/wp-content/plugins/digitalisimo-elements"; }
function trailingslashit( $s ) { return rtrim( $s, "/" ) . "/"; }
final class Digitalisimo_Elements_Core { public static function bundled() { return true; } }
foreach ( array( "class-map.php", "class-addons.php", "class-toggle.php", "class-transform.php", "class-package.php" ) as $f ) { require ' . var_export( $pl, true ) . ' . "/modules/digitalisimo-marca/" . $f; }
\Digitalisimo\Elements\Marca\Package::reset( null, "off" );
$ok = \Digitalisimo\Elements\Marca\Package::deploy();
echo $ok ? "terminó" : "falló";
' );
$said = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $child ) . ' 2>&1' );
$GLOBALS['options'] = is_file( $state ) ? (array) json_decode( (string) file_get_contents( $state ), true ) : array();
$f10 = Package::failure();
check( 'muere' === trim( $said ) && 1 === $f10['fails'] && false !== strpos( $f10['error'], 'no terminó' ) && ! Package::deployed(), 'K10 (P-2a) un despliegue que muere a medias queda anotado como fallo («no terminó»)', array( $said, $f10 ) );
Package::reset( null, 'off' );
check( Package::in_backoff() && false === Package::ensure(), 'K10 (P-2a) y las peticiones siguientes no reintentan ni esperan: espera creciente' );
$h10 = @fopen( $base . '.lock', 'c' );
check( $h10 && flock( $h10, LOCK_EX | LOCK_NB ), 'K10 (P-2a) el cerrojo del proceso que murió quedó libre (lo suelta el sistema, no hay que esperar 10 minutos)' );
// (b) Con el cerrojo en manos de otra petición viva, ésta no lo toma ni toca su temporal.
@mkdir( $base . '.tmp-1-vivo/motor', 0755, true );
delete_option( Package::FAIL_OPTION );
Package::reset( null, 'off' );
check( false === Package::deploy() && 'cerrojo' === Package::$error && is_dir( $base . '.tmp-1-vivo' ), 'K10 (P-2b) con el cerrojo de otra petición viva: no lo toma ni borra su temporal', Package::$error );
if ( $h10 ) {
	flock( $h10, LOCK_UN );
	fclose( $h10 );
}
// Un temporal reciente de OTRA versión (otra petición la despliega ahora) no se borra; uno viejo, sí; los de esta versión
// (con el cerrojo en mano), sí.
@mkdir( $up . '/base-9.9.8.tmp-2-vivo/motor', 0755, true );
@mkdir( $up . '/base-9.9.7.tmp-3-muerto/motor', 0755, true );
touch( $up . '/base-9.9.7.tmp-3-muerto', time() - 7200 );
check( Package::deploy() && is_dir( $up . '/base-9.9.8.tmp-2-vivo' ) && ! is_dir( $up . '/base-9.9.7.tmp-3-muerto' ) && ! is_dir( $base . '.tmp-1-vivo' ), 'K10 (P-2b) sólo se borran los temporales muertos: los de esta versión y los viejos; nunca uno reciente de otra versión' );
Package::rmdir( $up . '/base-9.9.8.tmp-2-vivo' );
$stamp = json_decode( (string) @file_get_contents( $base . '/.listo' ), true );
check( is_array( $stamp ) && $stamp['files'] > 5 && $stamp['bytes'] > 0 && true === $m10( 'deployed_ok' ), 'K10 (P-2b) `.listo` lleva el recuento de lo desplegado y la copia lo cumple', $stamp );
// Validación antes de `.listo`: una copia a la que le falta un archivo del índice no se da por lista.
$expected10 = array( 'motor/assets/css/frontend.min.css' => 10 );
@mkdir( $tmp . '/val/motor/assets/css', 0755, true );
file_put_contents( $tmp . '/val/motor/assets/css/frontend.min.css', '0123456789' );
$v10 = $m10( 'verify', array( $tmp . '/val', $expected10 ) );
check( is_string( $v10 ) && false !== strpos( $v10, 'no se copió' ), 'K10 (P-2b) validar contra el índice: lo que falta se detecta antes de escribir `.listo`', $v10 );
$all10 = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
	$rel = substr( (string) $f, strlen( $base ) + 1 );
	if ( '.listo' !== $rel ) {
		$all10[ $rel ] = $f->getSize();
	}
}
$v10b = $m10( 'verify', array( $base, $all10 ) );
unlink( $base . '/motor/assets/images/x.png' );
$v10c = $m10( 'verify', array( $base, $all10 ) );
check( '' === $v10b && is_string( $v10c ) && false !== strpos( $v10c, 'faltan 1' ), 'K10 (P-2b) una copia entera pasa; con un archivo menos, no', array( $v10b, $v10c ) );
// Una copia ya desplegada a la que alguien le borró un archivo: «Salud del sitio» lo ve y se vuelve a desplegar.
check( false === $m10( 'deployed_ok' ) && ! Package::deployed(), 'K10 (P-2b) la copia desplegada incompleta se detecta y se quita `.listo` (nada de 404 permanentes)' );
check( Package::deploy() && is_file( $base . '/motor/assets/images/x.png' ) && true === $m10( 'deployed_ok' ), 'K10 (P-2b) y la petición siguiente la vuelve a desplegar entera' );
// P-5: `cleanup()` no borra una carpeta que una petición está desmarcando (las dos con el cerrojo de la versión).
file_put_contents( $base . '/.retirar', (string) ( time() - Package::RETIRE_AFTER - 10 ) );
$h10 = fopen( $base . '.lock', 'c' );
flock( $h10, LOCK_EX );
Package::cleanup();
$kept = is_dir( $base );
flock( $h10, LOCK_UN );
fclose( $h10 );
check( $kept, 'K10 (P-5) con el cerrojo de la versión en otra petición (que la desmarca), la limpieza no la borra' );
Package::reset( null, 'off' );
check( Package::deploy() && ! is_file( $base . '/.retirar' ) && Package::deployed(), 'K10 (P-5) la petición la desmarca y vuelve a estar en uso' );
file_put_contents( $base . '/.retirar', (string) ( time() - Package::RETIRE_AFTER - 10 ) );
Package::cleanup();
check( ! is_dir( $base ) && array() === glob( $up . '/base-*.borrar-*' ), 'K10 (P-5) sin nadie que la use, la limpieza la borra' );

// K12: revisión F3-2, hallazgo 4. ---------------------------------------------------------------------------------------
delete_option( Package::FAIL_OPTION );
Package::remove_all();
// php wp-cron.php desde el cron del sistema (PHP_SAPI cli, sin WP_CLI) no copia: puede correr como root.
unset( $GLOBALS['cli'] );
Package::reset( null, 'off' );
$e12 = Package::ensure();
Package::deploy_later();
$GLOBALS['cli'] = false;
check( false === $e12 && ! Package::deployed(), 'K12 (F3-2) desde la línea de órdenes sin WP-CLI (cron del sistema) tampoco se copia', $e12 );
// Playground (php-wasm) dice PHP_SAPI cli pero atiende peticiones web: ahí sí se copia.
unset( $GLOBALS['cli'] );
$_SERVER['REQUEST_METHOD'] = 'GET';
Package::reset( null, 'off' );
$e12b = Package::ensure();
unset( $_SERVER['REQUEST_METHOD'] );
$GLOBALS['cli'] = false;
check( true === $e12b && Package::deployed(), 'K12 (F3-2) con una petición web (Playground dice PHP_SAPI cli) sí se copia', $e12b );
Package::remove_all();
// El cerrojo ocupado sin un despliegue anotado cuenta como fallo tras 3 veces (antes: por PHP para siempre, sin aviso).
@mkdir( $up, 0755, true );
$h12 = fopen( $base . '.lock', 'c' );
flock( $h12, LOCK_EX );
for ( $i = 0; $i < 3; $i++ ) {
	Package::reset( null, 'off' );
	Package::deploy();
}
$f12 = Package::failure();
check( 1 === $f12['fails'] && false !== strpos( $f12['error'], 'cerrojo' ) && Package::in_backoff(), 'K12 (F3-2) el cerrojo ocupado tres veces sin nadie copiando cuenta como fallo (espera y aviso)', $f12 );
flock( $h12, LOCK_UN );
fclose( $h12 );
delete_option( Package::FAIL_OPTION );
// Con un despliegue anotado y reciente, el cerrojo ocupado es lo normal y no cuenta.
update_option( Package::FAIL_OPTION, array( 'version' => '9.9.9', 'fails' => 1, 'at' => time(), 'error' => Package::RUNNING ) );
$h12 = fopen( $base . '.lock', 'c' );
flock( $h12, LOCK_EX );
for ( $i = 0; $i < 4; $i++ ) {
	Package::reset( null, 'off' );
	Package::deploy();
}
flock( $h12, LOCK_UN );
fclose( $h12 );
check( 1 === Package::failure()['fails'] && Package::RUNNING === Package::failure()['error'], 'K12 (F3-2) con otra petición copiando (intento anotado) el cerrojo ocupado no cuenta', Package::failure() );
delete_option( Package::FAIL_OPTION );
// retire_others() también borra con el cerrojo de la versión (como cleanup()).
Package::reset( null, 'off' );
Package::deploy();
file_put_contents( $base . '/.retirar', (string) ( time() - Package::RETIRE_AFTER - 10 ) );
$h12 = fopen( $base . '.lock', 'c' );
flock( $h12, LOCK_EX );
Package::retire_others( $up . '/base-otra' );
$kept12 = is_dir( $base );
flock( $h12, LOCK_UN );
fclose( $h12 );
check( $kept12, 'K12 (F3-2) retire_others() no borra una carpeta cuyo cerrojo tiene otra petición (que la está desmarcando)' );
@unlink( $base . '/.retirar' );
// «Salud del sitio» no vuelve a copiar por un archivo ajeno (un index.html de una herramienta de seguridad).
file_put_contents( $base . '/motor/index.html', '' );
$ok12 = Package::deployed_ok();
check( true === $ok12 && Package::deployed(), 'K12 (F3-2) un archivo ajeno en la copia no la da por incompleta', $ok12 );
// remove_all(): como uninstall.php, sólo base-<número>…, sin seguir enlaces simbólicos.
@mkdir( $tmp . '/fuera', 0777, true );
file_put_contents( $tmp . '/fuera/no-borrar.txt', 'x' );
@symlink( $tmp . '/fuera', $up . '/base-9.9.1' );
@mkdir( $up . '/base-otro', 0777, true );
Package::remove_all();
check( is_file( $tmp . '/fuera/no-borrar.txt' ) && is_dir( $up . '/base-otro' ) && ! is_dir( $base ) && ! is_file( $base . '.lock' ), 'K12 (F3-2) al desactivar no se sigue un enlace simbólico ni se toca lo que no es base-<número>', glob( $up . '/*' ) );
@unlink( $up . '/base-9.9.1' );
@rmdir( $up . '/base-otro' );

// K13: revisión F3-2 y F3-3 (N-1, N-3, N-4): la copia se comprueba por HTTP antes de darla por lista, también al
// actualizar, con archivos que el front carga y su tipo.
delete_option( Package::FAIL_OPTION );
Package::remove_all();
$GLOBALS['http_log'] = array();
$GLOBALS['http']     = static function ( $url ) {
	return preg_match( '/\.js$/', $url ) ? 403 : 200;
};
Package::reset( null, 'off' );
Package::deploy();
$f13   = Package::failure();
$tmp13 = array_values( preg_grep( '#/base-9\.9\.9\.tmp-[^/]+/motor/assets/js/frontend\.min\.js$#', $GLOBALS['http_log'] ) );
Package::reset( null, 'off' );
Package::resolve();
check( is_file( $base . '/.listo' ) && is_file( $base . '/.sin-http' ) && ! Package::deployed() && Package::fallback() && false !== strpos( $f13['error'], 'HTTP 403' ) && 0 === strpos( Package::map_url( $u . 'motor/assets/css/frontend.min.css' ), 'https://ensayo.test/wp-admin/admin-ajax.php?' ), 'K13 (N-4) deploy() comprueba la copia por HTTP antes de darla por lista: con 403 a los .js nunca se usa y queda anotado', array( $f13, $GLOBALS['http_log'] ) );
check( 1 === count( $tmp13 ), 'K13 (N-3, N-4) pidió motor/assets/js/frontend.min.js de la carpeta temporal (antes de `.listo`)', $GLOBALS['http_log'] );
// Al actualizar también (N-1): after_update() despliega la versión nueva y la comprueba igual.
Package::remove_all();
delete_option( Package::FAIL_OPTION );
Package::reset( null, 'off' );
Package::after_update( null, array( 'type' => 'plugin', 'action' => 'update', 'plugins' => array( 'digitalisimo-elements/pro-elements.php' ) ) );
$nv = Package::disk_version();
check( is_file( $up . '/base-' . $nv . '/.listo' ) && is_file( $up . '/base-' . $nv . '/.sin-http' ), 'K13 (N-1) al actualizar, la copia nueva también se comprueba por HTTP y no se usa si el servidor no la sirve', $nv );
// Un 200 con otro tipo (text/plain con nosniff: el navegador no ejecuta el JS) tampoco sirve.
Package::remove_all();
delete_option( Package::FAIL_OPTION );
$GLOBALS['http'] = static function ( $url ) {
	return array( 'code' => 200, 'type' => preg_match( '/\.js$/', $url ) ? 'text/plain' : ( preg_match( '/\.css$/', $url ) ? 'text/css' : 'image/svg+xml' ) );
};
Package::reset( null, 'off' );
Package::deploy();
check( ! Package::deployed() && false !== strpos( Package::failure()['error'], 'text/plain' ), 'K13 (N-3) un 200 con text/plain para el JS no cuenta como servido', Package::failure() );
// Sólo archivos de motor/assets/ que el front carga: un vendor/ negado no cuenta; un 5xx no se sabe (no manda a todos por PHP).
$GLOBALS['http'] = static function ( $url ) {
	return false !== strpos( $url, '/vendor/' ) ? 403 : ( false !== strpos( $url, '.css' ) ? 503 : 200 );
};
$c13 = Package::http_check( array( 'motor/vendor/composer/installed.json', 'motor/turbo.json', 'motor/assets/js/frontend.min.js', 'motor/assets/css/frontend.min.css' ), 'https://ensayo.test/x' );
check( '' === $c13, 'K13 (N-3) no se piden archivos fuera de motor/assets/ ni cuenta un 503', array( $c13, $GLOBALS['http_log'] ) );
// Cuando el servidor ya los sirve, tras la espera se usa la copia.
$GLOBALS['http'] = static function ( $url ) {
	return 200;
};
delete_option( Package::FAIL_OPTION ); // pasó la espera
Package::reset( null, 'off' );
Package::deploy_later();
check( Package::deployed() && ! is_file( $base . '/.sin-http' ) && 0 === Package::failure()['fails'], 'K13 cuando el servidor ya los sirve, se usa la copia' );
unset( $GLOBALS['http'] );

// K14: revisión F3-3, N-7. ----------------------------------------------------------------------------------------------
delete_option( Package::FAIL_OPTION );
Package::remove_all();
// Una subcarpeta ilegible en la copia no da un error fatal al desactivar.
@mkdir( $up . '/base-9.9.5/a/b', 0777, true );
chmod( $up . '/base-9.9.5/a', 0000 );
try {
	Package::remove_all();
	$ok14 = true;
} catch ( \Throwable $e ) {
	$ok14 = get_class( $e ) . ': ' . $e->getMessage();
}
chmod( $up . '/base-9.9.5/a', 0755 );
Package::rmdir( $up . '/base-9.9.5' );
check( true === $ok14, 'K14 (N-7) una subcarpeta ilegible en la copia no da un error fatal al desactivar', $ok14 );
// Sólo base-<número>…: la limpieza y el retiro no tocan otras carpetas con ese prefijo.
@mkdir( $up . '/base-otro.tmp-1-x', 0777, true );
touch( $up . '/base-otro.tmp-1-x', time() - 7200 );
@mkdir( $up . '/base-otra', 0777, true );
Package::cleanup();
Package::retire_others( '' );
check( is_dir( $up . '/base-otro.tmp-1-x' ) && ! is_file( $up . '/base-otra/.retirar' ), 'K14 (N-7) cleanup() y retire_others() sólo tocan base-<número>…', glob( $up . '/base-otr*/*' ) );
Package::rmdir( $up . '/base-otro.tmp-1-x' );
@unlink( $up . '/base-otra/.retirar' );
@rmdir( $up . '/base-otra' );
// El contenido del constructor se corrige al pintarse (si otro búfer junta la página con ob_get_clean, el nuestro no corre).
Package::reset( null, 'off' );
$c14 = method_exists( Package::class, 'off_content' ) ? Package::off_content( '<img src="' . $u . 'elementor/assets/images/x.png">' ) : '';
check( '<img src="' . $u . 'motor/assets/images/x.png">' === $c14, 'K14 (N-7) elementor/frontend/the_content: una URL guardada con elementor/assets/ sale con motor/', $c14 );


// K15: pendientes menores tras la revisión breve de la ronda 3. ---------------------------------------------------------
delete_option( Package::FAIL_OPTION );
Package::remove_all();
unset( $GLOBALS['http'] );
Package::reset( null, 'off' );
Package::deploy();
// Un JSON servido como text/plain (Apache sin el tipo de .json): el front lo pide con fetch y lo lee igual, así que la
// copia sí sirve; un JSON servido como HTML (una página de error con 200), no.
$list15 = array( 'motor/assets/js/frontend.min.js', 'motor/assets/css/frontend.min.css', 'motor/assets/shapes/wave.svg', 'motor/assets/data/x.json' );
$type15 = static function ( $json ) {
	return static function ( $url ) use ( $json ) {
		return array( 'code' => 200, 'type' => preg_match( '/\.json$/', $url ) ? $json : ( preg_match( '/\.js$/', $url ) ? 'application/javascript' : ( preg_match( '/\.css$/', $url ) ? 'text/css' : 'image/svg+xml' ) ) );
	};
};
$GLOBALS['http'] = $type15( 'text/plain; charset=UTF-8' );
$j15 = Package::http_check( $list15, 'https://ensayo.test/x' );
$GLOBALS['http'] = $type15( 'text/html; charset=UTF-8' );
$h15 = Package::http_check( $list15, 'https://ensayo.test/x' );
check( '' === $j15 && false !== strpos( $h15, 'text/html' ), 'K15 un JSON servido como text/plain no deja la copia sin usar (.sin-http); como text/html, sí', array( $j15, $h15 ) );
// `wp_remote_retrieve_header()` devuelve una lista si la cabecera viene repetida: cuenta la última (la que usa el
// navegador), sin avisos de PHP.
$list_check = static function ( array $types ) use ( $list15 ) {
	$GLOBALS['http'] = static function ( $url ) use ( $types ) {
		return array( 'code' => 200, 'type' => preg_match( '/\.js$/', $url ) ? $types : ( preg_match( '/\.css$/', $url ) ? 'text/css' : ( preg_match( '/\.json$/', $url ) ? 'application/json' : 'image/svg+xml' ) ) );
	};
	set_error_handler( static function ( $no, $msg ) {
		throw new \ErrorException( $msg );
	} );
	try {
		return Package::http_check( $list15, 'https://ensayo.test/x' );
	} catch ( \Throwable $e ) {
		return 'aviso: ' . $e->getMessage();
	} finally {
		restore_error_handler();
	}
};
$l15a = $list_check( array( 'text/plain', 'application/javascript' ) );
$l15b = $list_check( array( 'application/javascript', 'text/plain' ) );
check( '' === $l15a && false !== strpos( $l15b, 'tipo text/plain' ), 'K15 con la cabecera Content-Type repetida (una lista), cuenta la última y sin avisos de PHP', array( $l15a, $l15b ) );
unset( $GLOBALS['http'] );
// 301 de las URL del plugin Elementor (`redirect_old_asset()`): con la marca apagada, un archivo que el paquete cambió
// va con 302 a su original (map_url), nunca con 301 a la copia transformada; lo que no cambió sigue con el 301 de siempre.
$p15  = '/wp-content/plugins/digitalisimo-elements/motor/';
$b15  = Package::base()['url'];
$o15  = static function ( $path ) {
	return method_exists( Package::class, 'old_asset_url' ) ? Package::old_asset_url( $path ) : 'sin old_asset_url()';
};
Package::reset( null, 'off' );
$r15 = array(
	'css'    => $o15( $p15 . 'assets/css/frontend.min.css' ),
	'nombre' => $o15( $p15 . 'assets/lib/eicons/css/elementor-icons.min.css' ),
	'igual'  => $o15( $p15 . 'assets/images/x.png' ),
	'nada'   => $o15( $p15 . 'assets/js/frontend.js' ),
);
check( Package::deployed() && $b15 . '/motor/assets/css/frontend.min.css' === $r15['css'] && $b15 . '/motor/assets/lib/eicons/css/elementor-icons.min.css' === $r15['nombre'] && '' === $r15['igual'] && '' === $r15['nada'], 'K15 (N-2) con la marca apagada, lo que el paquete cambió (también renombrado) va a su original; lo que no cambió, al 301 de siempre', $r15 );
Package::reset( null, 'off', true );
$s15 = $o15( $p15 . 'assets/css/frontend.min.css' );
Package::reset( null, 'on' );
$n15 = $o15( $p15 . 'assets/lib/eicons/css/elementor-icons.min.css' );
Package::reset( null, '' );
$z15 = $o15( $p15 . 'assets/css/frontend.min.css' );
check( 0 === strpos( $s15, 'https://ensayo.test/wp-admin/admin-ajax.php?' ) && $p15 . 'assets/lib/eicons/css/dg-icons.min.css' === $n15 && '' === $z15, 'K15 (N-2) sin la copia, por PHP; con la marca encendida, el nombre publicado; con el paquete de siempre, nada cambia', array( $s15, $n15, $z15 ) );
$core15 = (string) file_get_contents( $repo . '/digitalisimo-elements/digitalisimo-core.php' );
check( false !== strpos( $core15, 'Package::old_asset_url(' ) && 1 === preg_match( '/wp_redirect\(\s*\$changed,\s*302\s*\)/', $core15 ), 'K15 (N-2) redirect_old_asset() manda con 302 lo que el paquete cambió' );
// «Salud del sitio»: la prueba pide un archivo por HTTP (hasta 5 s): va como prueba asíncrona, por REST.
Package::reset( null, 'off' );
$t15 = Package::health_tests( array( 'direct' => array(), 'async' => array() ) );
$a15 = $t15['async']['digitalisimo_elements_marca_paquete'] ?? array();
check( ! isset( $t15['direct']['digitalisimo_elements_marca_paquete'] ) && ! empty( $a15['has_rest'] ) && 'https://ensayo.test/wp-json/digitalisimo-elements/v1/salud-archivos' === ( $a15['test'] ?? '' ) && is_callable( $a15['async_direct_test'] ?? null ), 'K15 «Salud del sitio» corre la prueba de los archivos como asíncrona (REST), no en la carga de la pantalla', $t15 );
$GLOBALS['rest_routes'] = array();
$GLOBALS['caps_asked']  = array();
if ( method_exists( Package::class, 'rest_routes' ) ) {
	Package::rest_routes();
}
$route15 = $GLOBALS['rest_routes']['digitalisimo-elements/v1/salud-archivos'] ?? array();
$perm15  = isset( $route15['permission_callback'] ) && is_callable( $route15['permission_callback'] ) ? call_user_func( $route15['permission_callback'] ) : null;
$res15   = isset( $route15['callback'] ) && is_callable( $route15['callback'] ) ? call_user_func( $route15['callback'] ) : null;
check( true === $perm15 && array( 'view_site_health_checks' ) === $GLOBALS['caps_asked'] && 'GET' === ( $route15['methods'] ?? '' ) && is_array( $res15 ) && 'digitalisimo_elements_marca_paquete' === ( $res15['test'] ?? '' ), 'K15 la ruta REST de la prueba: sólo para quien ve «Salud del sitio», y devuelve su resultado', array( $route15, $GLOBALS['caps_asked'] ) );
// `off_content` dentro del transformador de componentes: lo que pinta va a la caché de elementos (24 h) y la carpeta
// `base-<versión>` se borra al actualizar. Ahí no se toca (el filtro del documento entero corre después, sin caché).
$cls15 = $tmp . '/componente.php';
file_put_contents( $cls15, '<?php namespace Elementor\Modules\Components\Transformers; final class Component_Instance_Transformer { public function render( $c ) { return \Digitalisimo\Elements\Marca\Package::off_content( $c ); } }' );
require $cls15;
$html15 = '<link href="' . $u . 'motor/assets/css/frontend.min.css">';
Package::reset( null, 'off' );
$in15  = ( new \Elementor\Modules\Components\Transformers\Component_Instance_Transformer() )->render( $html15 );
$out15 = Package::off_content( $html15 );
check( $html15 === $in15 && false !== strpos( $out15, '/base-9.9.9/motor/assets/css/frontend.min.css' ), 'K15 off_content no escribe la URL de base-<versión> en lo que pinta un componente (va a la caché de elementos); fuera de él, sí', array( $in15, $out15 ) );


// K11: revisión F3, P-5. ------------------------------------------------------------------------------------------------
delete_option( Package::FAIL_OPTION );
Package::remove_all();
// Desactivar: en un sitio suelto se borran los originales; en una red, sólo al desactivar en toda la red.
Package::reset( null, 'off' );
Package::deploy();
$GLOBALS['multisite'] = true;
if ( method_exists( Package::class, 'deactivate' ) ) {
	Package::deactivate( false );
}
$kept11 = Package::deployed();
$GLOBALS['multisite'] = false;
if ( method_exists( Package::class, 'deactivate' ) ) {
	Package::deactivate( false );
}
check( $kept11 && ! is_dir( $base ) && array() === glob( $up . '/base-*' ), 'K11 (P-5) al desactivar se borran los originales desplegados y su cerrojo (en una red, no al desactivarlo en un solo sitio)' );
// Del paquete transformado al de siempre: las carpetas quedan para retirar y la limpieza corre también con el de siempre.
Package::reset( null, 'off' );
Package::deploy();
$GLOBALS['scheduled'] = array();
$idx = $pl . '/marca/indice.php';
rename( $idx, $idx . '.bak' );
Package::after_update( null, array( 'type' => 'plugin', 'action' => 'update', 'plugins' => array( 'digitalisimo-elements/pro-elements.php' ) ) );
check( is_file( $base . '/.retirar' ) && ! empty( $GLOBALS['scheduled'][ Package::CLEANUP_HOOK ] ), 'K11 (P-5) al pasar al paquete de siempre, los originales quedan para retirar (se borran un día después)' );
rename( $idx . '.bak', $idx );
Package::reset( null, 'off' );
Package::remove_all();
// WP-CLI nunca despliega (como root dejaría carpetas que el servidor web no puede borrar): los originales salen por PHP.
define( 'WP_CLI', true );
unset( $GLOBALS['cli'] );
Package::reset( null, 'off' );
Package::resolve();
Package::deploy_later();
Package::after_update( null, array( 'type' => 'plugin', 'action' => 'update', 'plugins' => array( 'digitalisimo-elements/pro-elements.php' ) ) );
check( Package::fallback() && ! Package::deployed() && array() === glob( $up . '/base-*', GLOB_ONLYDIR ), 'K11 (P-5) desde WP-CLI no se despliega (ni al actualizar); los originales salen por PHP hasta la primera petición web' );

// K17: revisión de la versión B (2026-12-14). -----------------------------------------------------------------------
// La carpeta de originales respeta wp_upload_dir() (UPLOADS, upload_path); el cerrojo se borra al terminar; las cachés se
// purgan una vez por versión aunque el despliegue falle; las carpetas viejas se retiran a la semana.
if ( ! function_exists( 'wp_upload_dir' ) ) {
	function wp_upload_dir( $time = null, $create = true ) {
		return $GLOBALS['upload_dir'] ?? array( 'error' => 'sin carpeta' );
	}
}
if ( ! function_exists( 'do_action' ) ) {
	function do_action( $hook ) {
		$GLOBALS['actions'][] = $hook;
	}
}
$GLOBALS['upload_dir'] = array( 'basedir' => $tmp . '/medios', 'baseurl' => 'https://medios.ensayo.test/archivos', 'error' => false );
Package::reset( null, 'off' );
$b17 = Package::base();
check( $tmp . '/medios/digitalisimo-elements/base-9.9.9' === $b17['dir'] && 'https://medios.ensayo.test/archivos/digitalisimo-elements/base-9.9.9' === $b17['url'], 'K17 la carpeta de originales es la de wp_upload_dir() (UPLOADS o upload_path fuera de wp-content), con su URL', $b17 );
$GLOBALS['upload_dir'] = array( 'basedir' => WP_CONTENT_DIR . '/subidas', 'baseurl' => 'https://otro.test/wp-content/subidas', 'error' => false );
Package::reset( null, 'off' );
$b17 = Package::base();
check( WP_CONTENT_DIR . '/subidas/digitalisimo-elements/base-9.9.9' === $b17['dir'] && 'https://ensayo.test/wp-content/subidas/digitalisimo-elements/base-9.9.9' === $b17['url'], 'K17 dentro de wp-content, la URL sale de content_url() del sitio (cada sitio a su dominio)', $b17 );
$ok17 = Package::deploy();
check( $ok17 && Package::deployed() && is_file( WP_CONTENT_DIR . '/subidas/digitalisimo-elements/base-9.9.9/.listo' ), 'K17 el despliegue va a esa carpeta', get_option( Package::FAIL_OPTION ) );
check( ! file_exists( $b17['dir'] . '.lock' ), 'K17 al terminar bien, el cerrojo base-<versión>.lock se borra', glob( dirname( $b17['dir'] ) . '/*' ) );
Package::remove_all();
unset( $GLOBALS['upload_dir'] );
Package::reset( null, 'off' );
check( Package::RETIRE_AFTER >= 7 * 86400, 'K17 las carpetas de versiones anteriores se retiran a la semana (cachés que no se purgan solas)' );
$GLOBALS['actions'] = array();
$GLOBALS['options'][ 'digitalisimo_elements_marca_purga' ] = '9.9.8';
$GLOBALS['options'][ Package::FAIL_OPTION ] = array( 'version' => '9.9.9', 'fails' => 3, 'at' => time(), 'error' => 'disco lleno' );
if ( method_exists( Package::class, 'purge_once' ) ) {
	Package::purge_once();
	Package::purge_once();
}
check( array( 'litespeed_purge_all' ) === ( $GLOBALS['actions'] ?? array() ) && '9.9.9' === ( $GLOBALS['options']['digitalisimo_elements_marca_purga'] ?? '' ), 'K17 al cambiar de versión se purgan las cachés una sola vez, aunque el despliegue haya fallado', $GLOBALS['actions'] ?? array() );
delete_option( Package::FAIL_OPTION );
check( 1 === preg_match( "/add_action\(\s*'shutdown',\s*array\(\s*__CLASS__,\s*'purge_once'\s*\)/", (string) file_get_contents( $repo . '/digitalisimo-elements/modules/digitalisimo-marca/class-package.php' ) ), 'K17 el paquete transformado programa la purga al responder cuando cambia la versión' );

// K18: segunda revisión de la versión B. -------------------------------------------------------------------------------
// El ZIP de siempre extraído por FTP encima de la B: su marca/paquete.php («normal») manda aunque quede marca/indice.php.
check( is_file( $pl . '/marca/paquete.php' ) && 1 === preg_match( "/return 'b';/", (string) file_get_contents( $pl . '/marca/paquete.php' ) ), 'K18 el empaquetado de la versión B escribe marca/paquete.php con «b»' );
$pk = (string) file_get_contents( $pl . '/marca/paquete.php' );
file_put_contents( $pl . '/marca/paquete.php', "<?php return 'normal';\n" );
Package::reset();
check( ! Package::transformed() && '' === Package::mode(), 'K18 con marca/paquete.php en «normal» no es el paquete transformado aunque quede marca/indice.php (el ZIP de siempre por FTP encima de la B)' );
file_put_contents( $pl . '/marca/paquete.php', $pk );
Package::reset();
check( Package::transformed(), 'K18 con «b» vuelve a serlo' );
// transformed() lee marca/paquete.php una vez por petición (se llama muchas veces).
file_put_contents( $pl . '/marca/paquete.php', "<?php return 'normal';\n" );
$cached18 = Package::transformed();
file_put_contents( $pl . '/marca/paquete.php', $pk );
check( true === $cached18, 'K18 transformed() guarda lo que leyó de marca/paquete.php durante la petición' );
// Subidas en un servicio remoto (s3://…): no se intenta copiar; los originales salen por PHP.
$GLOBALS['upload_dir'] = array( 'basedir' => 's3://cubeta/uploads', 'baseurl' => 'https://cubeta.s3.test/uploads', 'error' => false );
Package::reset( null, 'off' );
delete_option( Package::FAIL_OPTION );
check( false === Package::deploy() && ! Package::deployed() && false === get_option( Package::FAIL_OPTION ), 'K18 con las subidas en un servicio remoto (s3://) no se intenta la copia (ni queda anotado un fallo con su espera)', get_option( Package::FAIL_OPTION ) );
unset( $GLOBALS['upload_dir'] );
Package::reset( null, 'off' );
// El cerrojo se borra al terminar: quien lo esperaba sobre el archivo borrado no lo da por suyo.
$lf = $tmp . '/cerrojo.lock';
file_put_contents( $lf, '' );
$h18 = fopen( $lf, 'c' );
flock( $h18, LOCK_EX );
check( method_exists( Package::class, 'same_lock_file' ) && Package::same_lock_file( $h18, $lf ), 'K18 un cerrojo tomado sobre el archivo vigente es válido' );
unlink( $lf );
check( method_exists( Package::class, 'same_lock_file' ) && ! Package::same_lock_file( $h18, $lf ), 'K18 si el archivo del cerrojo se borró mientras se esperaba, el cerrojo tomado no vale (se vuelve a pedir)' );
file_put_contents( $lf, '' );
check( method_exists( Package::class, 'same_lock_file' ) && ! Package::same_lock_file( $h18, $lf ), 'K18 ni aunque haya otro archivo nuevo con el mismo nombre' );
flock( $h18, LOCK_UN );
fclose( $h18 );

// K16 (fase 3): validada la capa del editor, en la versión B la marca se enciende sólo con la constante de wp-config.php
// en 'on' (sitio por sitio); la opción guardada sola sigue sin encenderla.
unset( $GLOBALS['filters']['digitalisimo_elements_marca_editor_ready'] );
$GLOBALS['options']['digitalisimo_elements_marca'] = array( 'mode' => 'on', 'force' => true );
Package::reset();
\Digitalisimo\Elements\Marca\Toggle::reset();
check( 'unavailable' === \Digitalisimo\Elements\Marca\Toggle::status()['state'], 'K16 con el paquete transformado, la opción en «on» sin la constante: no disponible', \Digitalisimo\Elements\Marca\Toggle::status() );
define( 'DIGITALISIMO_ELEMENTS_MARCA', 'on' );
\Digitalisimo\Elements\Marca\Toggle::reset();
check( 'on' === \Digitalisimo\Elements\Marca\Toggle::status()['state'], 'K16 con DIGITALISIMO_ELEMENTS_MARCA en «on», se enciende', \Digitalisimo\Elements\Marca\Toggle::status() );

exec( 'chmod -R u+w ' . escapeshellarg( $tmp ) . '; rm -rf ' . escapeshellarg( $tmp ) );
echo "\n$GLOBALS[fails] fallos de $GLOBALS[checks] comprobaciones\n";
exit( $GLOBALS['fails'] ? 1 : 0 );
