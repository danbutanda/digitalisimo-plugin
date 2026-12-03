<?php
/**
 * Renombrar lo que dejó una conversión de Porto anterior (`digitalisimo-migration/legacy/class-porto-rename.php`;
 * cero rastro, decisión del dueño del 2026-12-03), con un WordPress de mentira:
 *   R1  scan() encuentra las plantillas «(desde Porto)», el fragmento, el contenido con `digi-porto-*`, el CSS del kit,
 *       el CSS adicional y las dos opciones, y nada más; apply( true ) no cambia nada;
 *   R2  apply() deja títulos, contenido, código, CSS del kit (con sus marcas de ahora), CSS adicional y opciones sin el
 *       nombre del tema de origen; el texto del cliente no cambia; una plantilla sin editar sigue reconociéndose y una
 *       editada sigue como editada;
 *   R3  con un renombrado hecho no se renombra otra vez;
 *   R4  undo() lo deja todo exactamente como estaba y borra el respaldo;
 *   R5  WP-CLI (--porto --rename, --rename-undo), el escritorio (admin-post con nonce) y el MCP
 *       (`digitalisimo-migration/porto-rename`, sólo `manage_options`, sin el nombre del tema en su descripción).
 * Con el código anterior falla: la clase no existe.
 */
namespace {
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['META']   = array();
$GLOBALS['OPT']    = array();
$GLOBALS['TITLES'] = array();
$GLOBALS['CSS']    = (object) array( 'ID' => 900, 'post_content' => '' );

function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v ); }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function get_post_meta( $id, $k, $single = false ) { return $GLOBALS['META'][ $id ][ $k ] ?? ''; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['META'][ $id ][ $k ] = wp_unslash( $v ); return true; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['META'][ $id ][ $k ] ); return true; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['OPT'] ) ? $GLOBALS['OPT'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['OPT'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['OPT'][ $k ] ); return true; }
function get_posts( $a ) { $out = array(); foreach ( $GLOBALS['META'] as $id => $m ) if ( isset( $m[ $a['meta_key'] ] ) ) $out[] = $id; return $out; }
function get_post_field( $field, $id ) { return 'post_title' === $field ? ( $GLOBALS['TITLES'][ $id ] ?? '' ) : ''; }
function wp_update_post( $a ) { if ( isset( $a['post_title'] ) ) $GLOBALS['TITLES'][ $a['ID'] ] = $a['post_title']; return $a['ID']; }
function wp_get_custom_css_post() { return $GLOBALS['CSS']; }
function wp_update_custom_css_post( $css ) { $GLOBALS['CSS']->post_content = $css; return $GLOBALS['CSS']; }
function get_current_user_id() { return 1; }
class R_Wpdb {
	public $postmeta = 'wp_postmeta', $posts = 'wp_posts';
	public function esc_like( $s ) { return $s; }
	public function prepare( $q, $like ) { return array( $q, trim( $like, '%' ) ); }
	public function get_col( $q ) {
		$out = array();
		foreach ( $GLOBALS['META'] as $id => $m ) foreach ( array( '_elementor_data', '_elementor_code' ) as $k ) if ( isset( $m[ $k ] ) && false !== strpos( $m[ $k ], $q[1] ) ) $out[] = $id;
		return array_values( array_unique( $out ) );
	}
}
$GLOBALS['wpdb'] = new R_Wpdb();

$file = dirname( __DIR__ ) . '/digitalisimo-migration/legacy/class-porto-rename.php';
if ( ! is_file( $file ) ) {
	fwrite( STDERR, "FALLA: no existe legacy/class-porto-rename.php\n" );
	exit( 1 );
}
require $file;
$P = '\\Digitalisimo\\Elements\\Legacy\\Porto';
$R = '\\Digitalisimo\\Elements\\Legacy\\Porto_Rename';
$fails = 0;
function check( $ok, $what ) { if ( ! $ok ) { $GLOBALS['fails']++; fwrite( STDERR, "FALLA: {$what}\n" ); } }

// Un sitio convertido con Migración 1.0.48: lo que escribía entonces.
$P::use_prefix( $P::LEGACY_CLS );
$old_js  = str_replace( '/* DIGITALÍSIMO Migración: carruseles, buscador como icono, barra de la tienda */', '/* DIGITALÍSIMO Migración: carruseles de Porto, buscador como icono, barra de la tienda */', $P::cls( $P::PORTO_JS ) );
$P::use_prefix( null );
$header  = '[{"id":"a1","elType":"section","settings":{"css_classes":"digi-porto-header digi-porto-top"},"elements":[{"id":"b1","widgetType":"heading","settings":{"title":"Visítanos en Porto Alegre"}}]}]';
$footer  = '[{"id":"a2","elType":"section","settings":{"css_classes":"digi-porto-footer"},"elements":[]},{"editado":1}]';
$page    = '[{"id":"a3","elType":"section","settings":{"css_classes":"home-slider digi-porto-carousel digi-porto-carousel--3"},"elements":[{"id":"b3","widgetType":"text-editor","settings":{"editor":"<p>Texto del cliente: digi-tema no es esto</p>"}}]}]';
$kit_css = "a{content:\"\\f105\"}\n" . $P::LEGACY_CSS_BEGIN . "\n/* Utilidades de Porto y mosaico de categorías (DIGITALÍSIMO Migración) */\n.digi-porto-shop ul.products{gap:1px}\n/* Carruseles de sección de Porto (DIGITALÍSIMO Migración). Sin el combinador. */\n.digi-porto-carousel{--digi-porto-slide:100%}\n/* style.css de porto-child (hijo de Porto) */\n.x{}\n" . $P::LEGACY_CSS_END;
$GLOBALS['META'] = array(
	5  => array( '_elementor_page_settings' => array( 'custom_css' => $kit_css, 'container_width' => 1140 ) ),
	10 => array( $P::MADE => 'header', '_elementor_data' => $header, $P::MADE . '_hash' => md5( $header ) ),
	11 => array( $P::MADE => 'footer', '_elementor_data' => $footer, $P::MADE . '_hash' => md5( '[]' ) ),
	12 => array( $P::MADE => 'script', '_elementor_code' => $old_js, '_elementor_location' => 'elementor_body_end' ),
	20 => array( '_elementor_data' => $page ),
	21 => array( '_elementor_data' => '[{"id":"c1","settings":{"css_classes":"otra"}}]' ),
);
$GLOBALS['TITLES'] = array( 10 => 'Cabecera (desde Porto)', 11 => 'Pie (desde Porto)', 12 => 'Carruseles y buscador (desde Porto)', 20 => 'Inicio', 21 => 'Contacto' );
$GLOBALS['OPT']    = array( 'elementor_active_kit' => 5, $P::STATE => array( 'home' => 'http://example.test/', 'header' => 10, 'footer' => 11, 'script' => 12 ), $P::FRONT => array( 'rating' => true, 'category' => true ) );
$GLOBALS['CSS']->post_content = "b{}\n/* CSS adicional de porto-child (Porto), copiado por DIGITALÍSIMO Migración */\n.c{}";
$before = array( $GLOBALS['META'], $GLOBALS['TITLES'], $GLOBALS['OPT'], $GLOBALS['CSS']->post_content );
check( $P::LEGACY_CLS === $P::class_prefix(), 'antes: el sitio convertido antes escribe con su prefijo de siempre' );

// R1
$scan = $R::scan();
check( array( 10, 11, 12, 20 ) === $scan['documents'] && 5 === $scan['kit'] && 900 === $scan['custom_css'] && array( $P::STATE, $P::FRONT ) === $scan['options'] && 8 === $scan['total'] && ! $scan['backup'], 'R1 scan() encuentra lo de antes y nada más: ' . json_encode( $scan ) );
$dry = $R::apply( true );
check( $dry['ok'] && array( $GLOBALS['META'], $GLOBALS['TITLES'], $GLOBALS['OPT'], $GLOBALS['CSS']->post_content ) === $before, 'R1 apply( true ) no cambia nada' );

// R2
$done = $R::apply();
check( ! empty( $done['ok'] ), 'R2 apply() responde ok: ' . json_encode( $done ) );
foreach ( array( 10, 11, 12 ) as $id ) check( 0 === preg_match( '/porto/i', $GLOBALS['TITLES'][ $id ] ), "R2 el título de {$id} no nombra el tema de origen: " . $GLOBALS['TITLES'][ $id ] );
check( 'Cabecera migrada' === $GLOBALS['TITLES'][10] && 'Pie migrado' === $GLOBALS['TITLES'][11] && 'Carruseles y buscador migrados' === $GLOBALS['TITLES'][12] && 'Inicio' === $GLOBALS['TITLES'][20], 'R2 títulos de ahora, y los del cliente sin tocar' );
foreach ( array( 10, 11, 20 ) as $id ) check( false === strpos( $GLOBALS['META'][ $id ]['_elementor_data'], 'digi-porto-' ), "R2 el contenido de {$id} sigue con digi-porto-" );
check( false !== strpos( $GLOBALS['META'][10]['_elementor_data'], '"digi-tema-header digi-tema-top"' ) && false !== strpos( $GLOBALS['META'][10]['_elementor_data'], 'Visítanos en Porto Alegre' ) && false !== strpos( $GLOBALS['META'][20]['_elementor_data'], 'digi-tema-carousel digi-tema-carousel--3' ) && false !== strpos( $GLOBALS['META'][20]['_elementor_data'], 'Texto del cliente: digi-tema no es esto' ), 'R2 clases nuevas y el texto del cliente igual' );
check( 0 === preg_match( '/porto/i', $GLOBALS['META'][12]['_elementor_code'] ) && false !== strpos( $GLOBALS['META'][12]['_elementor_code'], 'digi-tema-carousel' ), 'R2 el fragmento de JS sin el nombre del tema de origen' );
$css = $GLOBALS['META'][5]['_elementor_page_settings']['custom_css'];
check( 0 === preg_match( '/porto/i', $css ) && null !== $P::kit_block( $css ) && 0 === strpos( $css, "a{content:\"\\f105\"}\n" . $P::CSS_BEGIN ) && false !== strpos( $css, '--digi-tema-slide' ) && 1140 === $GLOBALS['META'][5]['_elementor_page_settings']['container_width'], 'R2 el CSS del kit (con sus barras invertidas) sin el nombre del tema de origen: ' . $css );
check( "b{}\n/* CSS adicional del tema anterior, copiado por DIGITALÍSIMO Migración */\n.c{}" === $GLOBALS['CSS']->post_content, 'R2 el CSS adicional sin la nota del tema de origen' );
check( $P::CLS === $GLOBALS['OPT'][ $P::STATE ]['clases'] && $P::CLS === $GLOBALS['OPT'][ $P::FRONT ]['clases'] && 10 === $GLOBALS['OPT'][ $P::STATE ]['header'] && $P::CLS === $P::class_prefix(), 'R2 STATE y las tarjetas pasan al prefijo neutro y lo que se escriba sale con él' );
check( md5( $GLOBALS['META'][10]['_elementor_data'] ) === $GLOBALS['META'][10][ $P::MADE . '_hash' ] && md5( '[]' ) === $GLOBALS['META'][11][ $P::MADE . '_hash' ], 'R2 la plantilla sin editar sigue siendo de la conversión y la editada sigue editada' );
check( array( '_elementor_data' => '[{"id":"c1","settings":{"css_classes":"otra"}}]' ) === $GLOBALS['META'][21], 'R2 un documento sin nada de antes no se toca' );
check( is_array( get_option( $R::LOG ) ) && '' !== $GLOBALS['META'][10][ $R::BACKUP_META ], 'R2 queda el respaldo' );

// R3
$again = $R::apply();
check( empty( $again['ok'] ) && 0 === $R::scan()['total'], 'R3 con un renombrado hecho no se renombra otra vez y no queda nada de antes' );

// R4
$undo = $R::undo();
check( ! empty( $undo['ok'] ) && array( $GLOBALS['META'], $GLOBALS['TITLES'], $GLOBALS['OPT'], $GLOBALS['CSS']->post_content ) === $before, 'R4 undo() lo deja exactamente como estaba' );
check( empty( $R::undo()['ok'] ) && 8 === $R::scan()['total'], 'R4 sin renombrado no hay nada que deshacer y se puede volver a renombrar' );
check( $P::LEGACY_CLS === $P::class_prefix(), 'R4 el sitio vuelve a escribir con su prefijo de siempre' );

// R5
$root = dirname( __DIR__ ) . '/digitalisimo-migration';
$cli  = (string) file_get_contents( $root . '/legacy/class-cli.php' );
check( false !== strpos( $cli, '[--rename]' ) && false !== strpos( $cli, '[--rename-undo]' ) && false !== strpos( $cli, 'Porto_Rename::undo() : Porto_Rename::apply(' ), 'R5 WP-CLI: --porto --rename y --rename-undo' );
$boot = (string) file_get_contents( $root . '/includes/class-plugin.php' );
check( false !== strpos( $boot, "add_action( 'admin_post_digitalisimo_porto_rename', \$rename( 'handle' ) );" ) && false !== strpos( $boot, "add_action( 'wp_abilities_api_init', \$rename( 'register_ability' ) );" ), 'R5 el escritorio y el MCP se enganchan al arrancar (sin cargar el código hasta pedirlo)' );
check( false !== strpos( (string) file_get_contents( $root . '/legacy/class-migration.php' ), 'echo Porto_Rename::panel();' ), 'R5 la sección sale en «Migrar a DIGITALÍSIMO»' );
$src = (string) file_get_contents( $file );
check( false !== strpos( $src, 'check_admin_referer( self::ACTION );' ) && false !== strpos( $src, "if ( ! current_user_can( 'manage_options' ) ) {\n\t\t\twp_die(" ), 'R5 admin-post exige nonce y manage_options' );
$def = $R::definition();
check( 'digitalisimo-migration/porto-rename' === $R::ABILITY && 0 === preg_match( '/porto/i', $def['label'] . ' ' . $def['description'] ) && array( 'scan', 'apply', 'undo' ) === $def['input_schema']['properties']['action']['enum'] && true === $def['meta']['annotations']['destructive'] && true === $def['meta']['mcp']['public'], 'R5 la herramienta MCP: acciones, destructiva y sin el nombre del tema de origen' );
function is_user_logged_in() { return true; }
function current_user_can( $cap ) { return 'manage_options' === $cap && ! empty( $GLOBALS['CAN'] ); }
$GLOBALS['CAN'] = false;
check( false === $R::permission(), 'R5 sin manage_options el MCP no la deja usar' );
$GLOBALS['CAN'] = true;
check( true === $R::permission() && 8 === $R::execute( array( 'action' => 'scan' ) )['scan']['total'], 'R5 con manage_options, scan por MCP' );

echo $fails ? "FALLA: {$fails}\n" : "Migración: renombrar lo de Porto con respaldo y deshacer (R1 a R5).\n";
exit( $fails ? 1 : 0 );
}
