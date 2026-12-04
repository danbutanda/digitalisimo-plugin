<?php
/**
 * Tema Porto → DIGITALÍSIMO Elements (`digitalisimo-migration/legacy/class-porto.php`), parte con WordPress: copias de
 * los documentos y su vuelta atrás junto a la de la migración de contenido, kit, tarjetas y estado del sitio.
 *
 * Revisión crítica del 2026-11-30 (cada caso fallaba antes de su arreglo):
 * - C1: un sitio que ya no usa Porto (sólo quedan sus opciones) no recibe kit, catálogo ni tarjetas; con Porto, el kit se
 *   pone al cambiar al tema propio y se quita al volver, fusionando colores y tipografías por `_id`.
 * - C2: Porto y PRO convierten el mismo documento en el mismo segundo y --revert vuelve al original.
 * - A1: las barras invertidas del CSS del kit (`content:"\f105"`) sobreviven a poner y quitar lo de Porto.
 * - A2: la marca F8 de la migración de contenido sigue a lo que escribe Porto (--revert no lo toma por editado).
 * - A5: --revert se niega si el tema activo ya no es Porto.
 * - M1: lo editado entre dos pasadas de Migrar no se pierde al volver atrás.
 * - M2: live() no toca nada con el estado de otra dirección.
 * - Bajo: los nombres de categoría (`&amp;`) no se escapan dos veces.
 */
namespace Digitalisimo\Elements\Legacy {
	function time() {
		return $GLOBALS['NOW'];
	}
}

namespace {
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['NOW']      = 1000;
$GLOBALS['META']     = array();
$GLOBALS['OPT']      = array();
$GLOBALS['NEXT']     = 100;
$GLOBALS['STATUS']   = array();
$GLOBALS['TEMPLATE'] = 'porto';
$GLOBALS['MODS']     = array();

function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v ); }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
// Como WordPress: update_metadata() pasa el valor por wp_unslash().
function get_post_meta( $id, $k, $single = false ) { return $GLOBALS['META'][ $id ][ $k ] ?? ''; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['META'][ $id ][ $k ] = wp_unslash( $v ); return true; }
function delete_post_meta( $id, $k ) {
	if ( ! empty( $GLOBALS['DIE_AFTER_KIT'] ) && '_elementor_css' === $k && (int) get_option( 'elementor_active_kit' ) === (int) $id ) {
		unset( $GLOBALS['DIE_AFTER_KIT'] );
		throw new RuntimeException( 'la petición murió justo después de escribir el kit' );
	}
	unset( $GLOBALS['META'][ $id ][ $k ] );
	return true;
}
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['OPT'] ) ? $GLOBALS['OPT'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['OPT'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['OPT'][ $k ] ); return true; }
function get_posts( $a ) {
	$out = array();
	foreach ( $GLOBALS['META'] as $id => $m ) {
		if ( isset( $a['meta_key'] ) && isset( $m[ $a['meta_key'] ] ) && ( ! isset( $a['meta_value'] ) || ( isset( $a['meta_compare'] ) ? (float) $m[ $a['meta_key'] ] > (float) $a['meta_value'] : $m[ $a['meta_key'] ] === $a['meta_value'] ) ) ) {
			$out[] = $id;
		}
	}
	return $out;
}
function wp_insert_post( $a, $e = false ) {
	$id                         = ++$GLOBALS['NEXT'];
	$GLOBALS['STATUS'][ $id ] = $a['post_status'];
	$GLOBALS['TITLES'][ $id ] = (string) ( $a['post_title'] ?? '' );
	foreach ( (array) ( $a['meta_input'] ?? array() ) as $k => $v ) {
		$GLOBALS['META'][ $id ][ $k ] = $v;
	}
	return $id;
}
function wp_update_post( $a ) { $GLOBALS['STATUS'][ $a['ID'] ] = $a['post_status']; return $a['ID']; }
function is_wp_error( $x ) { return false; }
function wp_set_object_terms() {}
function get_post_status( $id ) { return $GLOBALS['STATUS'][ $id ] ?? false; }
function get_post_type( $id ) { return $GLOBALS['TYPES'][ $id ] ?? 'page'; }
function wp_get_attachment_url( $id ) { return $GLOBALS['ATTACH'][ $id ] ?? ''; }
function post_type_exists( $t ) { return false; }
function wp_get_themes() { return array(); }
function wp_upload_dir() { return array( 'basedir' => '/no-existe', 'baseurl' => 'http://example.test/wp-content/uploads' ); }
// Ajustes del tema activo, como WordPress: en la opción theme_mods_<tema activo>.
function get_theme_mod( $k ) { $m = get_option( 'theme_mods_' . get_stylesheet() ); return is_array( $m ) && isset( $m[ $k ] ) ? $m[ $k ] : false; }
function set_theme_mod( $k, $v ) { $m = get_option( 'theme_mods_' . get_stylesheet() ); $m = is_array( $m ) ? $m : array(); $m[ $k ] = $v; update_option( 'theme_mods_' . get_stylesheet(), $m ); }
function remove_theme_mod( $k ) { $m = get_option( 'theme_mods_' . get_stylesheet() ); unset( $m[ $k ] ); update_option( 'theme_mods_' . get_stylesheet(), $m ); }
function get_the_terms( $id, $tax ) { return 5 === (int) $id && 'product_cat' === $tax ? array( (object) array( 'name' => 'Bombas', 'slug' => 'bombas' ) ) : false; }
function get_term_link( $t ) { return 'http://example.test/c/' . $t->slug . '/'; }
function has_action( $hook, $cb = false ) { return in_array( $hook . ':' . $cb, (array) ( $GLOBALS['ACTIONS'] ?? array() ), true ) ? 10 : false; }
function woocommerce_template_loop_product_link_open() { echo '<a href="http://example.test/p/" class="woocommerce-LoopProduct-link">'; }
function home_url( $p = '' ) { return ( $GLOBALS['HOME'] ?? 'http://example.test' ) . $p; }
function get_template() { return $GLOBALS['TEMPLATE']; }
function get_stylesheet() { return $GLOBALS['TEMPLATE']; }
function wp_get_custom_css( $s = '' ) { return ''; }
function taxonomy_exists( $t ) { return false; }
function wc_get_page_id( $p ) { return 0; }
class WPDB_Stub {
	public $postmeta = 'pm';
	public $posts    = 'p';
	public function prepare( $sql, ...$a ) { return array( $sql, $a ); }
	public function esc_like( $s ) { return $s; }
	public function get_col( $q ) {
		$out = array();
		foreach ( $GLOBALS['META'] as $id => $m ) {
			$key = $q[1][0];
			if ( isset( $m[ $key ] ) && ( false === strpos( $q[0], "meta_value = '1'" ) || '1' === (string) $m[ $key ] ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}
	public function get_var( $q ) { return null; }
}
$GLOBALS['wpdb'] = new WPDB_Stub();
require dirname( __DIR__ ) . '/digitalisimo-migration/legacy/class-porto.php';

use Digitalisimo\Elements\Legacy\Porto;

$fails = 0;
$ok    = 0;
function check( $cond, $what ) {
	global $fails, $ok;
	if ( $cond ) {
		$ok++;
		return;
	}
	$fails++;
	fwrite( STDERR, "FALLA: $what\n" );
}
$doc = static function ( $text ) {
	return json_encode( array( array( 'id' => 's', 'elType' => 'section', 'settings' => array(), 'elements' => array( array( 'id' => 'c', 'elType' => 'column', 'settings' => array(), 'elements' => array( array( 'id' => 'b', 'elType' => 'widget', 'widgetType' => 'porto_button', 'settings' => array( 'title' => $text ), 'elements' => array() ) ) ) ) ) ) );
};
// Lo que hacen Migration::revert_document() (con su marca F8) y la etapa de PRO con la copia de la migración de contenido.
$ep_revert = static function ( $id ) {
	$b    = json_decode( (string) get_post_meta( $id, '_digitalisimo_ep_backup', true ), true );
	$mark = json_decode( (string) get_post_meta( $id, '_digitalisimo_ep_f8', true ), true );
	if ( is_array( $mark ) && md5( (string) get_post_meta( $id, '_elementor_data', true ) ) !== (string) $mark['hash'] ) {
		return false; // Editado después de migrar: Runner::revert() lo omite.
	}
	if ( is_array( $b ) ) {
		update_post_meta( $id, '_elementor_data', wp_slash( $b['data'] ) );
		delete_post_meta( $id, '_digitalisimo_ep_backup' );
	}
	return true;
};
$pro = static function ( $id ) {
	$cur = (string) get_post_meta( $id, '_elementor_data', true );
	if ( '' === (string) get_post_meta( $id, '_digitalisimo_ep_backup', true ) ) {
		update_post_meta( $id, '_digitalisimo_ep_backup', wp_slash( json_encode( array( 'time' => $GLOBALS['NOW'], 'data' => $cur ) ) ) );
	}
	update_post_meta( $id, '_elementor_data', wp_slash( str_replace( '"button"', '"digitalisimo-button"', $cur ) ) );
};

/* Las metas que lee Porto son las de la migración de contenido. */
$migration = (string) file_get_contents( dirname( __DIR__ ) . '/digitalisimo-migration/legacy/class-migration.php' );
check( false !== strpos( $migration, "const BACKUP = '" . Porto::EP_BACKUP . "'" ) && false !== strpos( $migration, "const F8_MARK = '" . Porto::EP_F8 . "'" ), 'EP_BACKUP y EP_F8 son Migration::BACKUP y Migration::F8_MARK' );

/* C2: Porto y PRO en el mismo segundo. */
$orig                                  = $doc( 'ORIGINAL' );
$GLOBALS['META'][10]['_elementor_data'] = $orig;
Porto::convert_document( 10, array() );
$pro( 10 ); // Mismo segundo.
$plan = Porto::revert_plan();
$ep_revert( 10 );
$back = Porto::revert_documents( $plan, false );
check( $orig === $GLOBALS['META'][10]['_elementor_data'] && 1 === $back['documents'], 'C2: Porto y PRO en el mismo segundo: --revert vuelve al original' );
check( ! isset( $GLOBALS['META'][10]['_digitalisimo_porto_backup'] ), 'C2: devuelto, sin copia de Porto' );

/* A2: copia y marca F8 de la migración de contenido antes de Porto. */
$GLOBALS['NOW']                          = 3000;
$GLOBALS['META'][20]['_elementor_data']  = $orig;
$GLOBALS['META'][20]['_digitalisimo_ep_backup'] = json_encode( array( 'time' => 2900, 'data' => 'ORIGINAL-CON-ELEMENT-PACK' ) );
$GLOBALS['META'][20]['_digitalisimo_ep_f8']     = json_encode( array( 'v' => 1, 'hash' => md5( $orig ) ) );
Porto::convert_document( 20, array() );
$mark = json_decode( $GLOBALS['META'][20]['_digitalisimo_ep_f8'], true );
check( md5( $GLOBALS['META'][20]['_elementor_data'] ) === $mark['hash'], 'A2: la marca F8 sigue a lo que escribió Porto' );
$plan = Porto::revert_plan();
check( ! in_array( 20, $plan, true ), 'A2: con copia de contenido anterior, ese documento lo devuelve la migración de contenido' );
check( $ep_revert( 20 ), 'A2: --revert no lo toma por editado' );
Porto::revert_documents( $plan, false );
check( 'ORIGINAL-CON-ELEMENT-PACK' === $GLOBALS['META'][20]['_elementor_data'] && ! isset( $GLOBALS['META'][20]['_digitalisimo_porto_backup'] ), 'A2: vuelve al original de antes de Element Pack y sin copia de Porto' );

/* Si la migración de contenido lo omite (editado de verdad), la copia de Porto se queda. */
$GLOBALS['META'][21]['_elementor_data']  = $orig;
$GLOBALS['META'][21]['_digitalisimo_ep_backup'] = json_encode( array( 'time' => 2900, 'data' => 'X' ) );
Porto::convert_document( 21, array() );
$GLOBALS['META'][21]['_elementor_data'] = $doc( 'EDITADO POR UNA PERSONA' );
Porto::revert_documents( Porto::revert_plan(), false );
check( isset( $GLOBALS['META'][21]['_digitalisimo_porto_backup'] ), 'Lo que la migración de contenido no devolvió conserva la copia de Porto' );

/* M1: editado entre dos pasadas. */
$GLOBALS['NOW']                         = 4000;
$GLOBALS['META'][30]['_elementor_data'] = $orig;
Porto::convert_document( 30, array() );
$GLOBALS['NOW']                         = 5000;
$GLOBALS['META'][30]['_elementor_data'] = $doc( 'TEXTO NUEVO DEL CLIENTE' );
Porto::convert_document( 30, array() );
$back = Porto::revert_documents( Porto::revert_plan(), false );
check( in_array( 30, $back['skipped'], true ) && false !== strpos( $GLOBALS['META'][30]['_elementor_data'], 'TEXTO NUEVO' ), 'M1: lo editado entre dos pasadas no se pierde (se omite y se informa)' );
$back = Porto::revert_documents( array( 30 ), true );
check( $orig === $GLOBALS['META'][30]['_elementor_data'], 'Con --force, vuelve al original' );

/* C1 y A1: kit. */
$css                                         = '.a::before{content:"\\f105"}';
$kit0                                        = array( 'custom_css' => $css, 'system_colors' => array( array( '_id' => 'primary', 'title' => 'Primary', 'color' => '#AA0000' ), array( '_id' => 'secondary', 'title' => 'Secondary', 'color' => '#00AA00' ), array( '_id' => 'mio', 'title' => 'Mío', 'color' => '#123123' ) ), 'link_normal_color' => '#AA0000' );
$GLOBALS['META'][5]['_elementor_page_settings'] = $kit0;
$GLOBALS['OPT']['elementor_active_kit']      = 5;
$GLOBALS['OPT']['porto_settings']            = array( 'skin-color' => '#0088cc', 'container-width' => '1140', 'h1-font' => array( 'color' => '#222529' ) );
$ctx                                         = array( 'porto' => $GLOBALS['OPT']['porto_settings'], 'home' => 'http://example.test/', 'palette' => array(), 'terms' => array(), 'menus' => array() );
$GLOBALS['TEMPLATE']                         = 'hello-elementor';
Porto::apply_site( false, false, false, $ctx );
Porto::live( true );
check( $kit0 === $GLOBALS['META'][5]['_elementor_page_settings'] && false === get_option( Porto::FRONT ) && false === get_option( Porto::STATE ), 'C1: con otro tema activo (sólo quedan las opciones de Porto) no se toca el kit, ni tarjetas, ni estado' );

$GLOBALS['TEMPLATE'] = 'porto';
$GLOBALS['OPT']['porto_header_builder']         = array( 'selected_layout' => 'l1' );
$GLOBALS['OPT']['porto_header_builder_layouts'] = array( 'l1' => array( 'elements' => array( 'main_left' => '[{"logo":""}]' ) ) );
$GLOBALS['OPT']['porto_settings']['header-type-select'] = 'header_builder';
$ctx['porto']                                    = $GLOBALS['OPT']['porto_settings'];
$GLOBALS['OPT']['widget_text']                   = array( 3 => array( 'title' => 'Contacto', 'text' => 'Calle 1' ) );
$GLOBALS['OPT']['sidebars_widgets']              = array( 'footer-column-1' => array( 'text-3' ) );
Porto::apply_site( false, false, false, $ctx );
$state = get_option( Porto::STATE );
check( $kit0 === $GLOBALS['META'][5]['_elementor_page_settings'], 'Con Porto activo, convertir no toca el kit (lo pone el cambio de tema)' );
check( is_array( $state ) && 'porto' === $state['stylesheet'] && 'draft' === get_post_status( $state['header'] ) && 'draft' === get_post_status( $state['footer'] ) && Porto::ready(), 'cabecera y pie en borrador, con el tema del que viene; ready()' );
Porto::live( true );
$k   = $GLOBALS['META'][5]['_elementor_page_settings'];
$col = array_column( $k['system_colors'], 'color', '_id' );
check( 'publish' === get_post_status( $state['header'] ) && '#0088cc' === $k['link_normal_color'], 'al cambiar de tema se publica y el kit toma lo de Porto' );
// Cero rastro: el prefijo neutro queda anotado (los sitios convertidos antes, sin «clases», conservan el suyo), los
// títulos de lo creado no nombran el tema de origen y el bloque del CSS del kit tampoco.
check( 'digi-tema-' === ( $state['clases'] ?? '' ) && 'digi-tema-' === ( get_option( Porto::FRONT )['clases'] ?? '' ), 'cero rastro: STATE y las tarjetas guardan el prefijo neutro' );
check( array() === array_filter( (array) ( $GLOBALS['TITLES'] ?? array() ), function ( $t ) { return false !== stripos( $t, 'porto' ); } ) && in_array( 'Cabecera migrada', (array) ( $GLOBALS['TITLES'] ?? array() ), true ), 'cero rastro: los títulos de lo creado no nombran el tema de origen: ' . json_encode( $GLOBALS['TITLES'] ?? array() ) );
check( 0 === preg_match( '/porto/i', substr( $k['custom_css'], (int) strpos( $k['custom_css'], Porto::CSS_BEGIN ) ) ), 'cero rastro: el bloque del CSS del kit no nombra el tema de origen' );
check( '#00AA00' === ( $col['secondary'] ?? '' ) && '#123123' === ( $col['mio'] ?? '' ) && '#222529' === $col['primary'] && '#0088cc' === $col['accent'], 'C1: colores del sistema fusionados por _id (no se pierde ninguno del kit)' );
check( 0 === strpos( $k['custom_css'], '.a::before{content:"\\f105"}' ) && false !== strpos( $k['custom_css'], Porto::CSS_BEGIN ), 'A1: la barra de \\f105 sigue y el CSS de Porto va en su bloque' );
check( is_array( get_option( Porto::FRONT ) ), 'tarjetas encendidas con el tema propio' );
$GLOBALS['META'][5]['_elementor_page_settings']['container_width'] = array( 'unit' => 'px', 'size' => 1400, 'sizes' => array() ); // El dueño lo cambia.
Porto::live( false );
$k = $GLOBALS['META'][5]['_elementor_page_settings'];
check( 'draft' === get_post_status( $state['header'] ) && '#AA0000' === $k['link_normal_color'] && $kit0['system_colors'] === $k['system_colors'] && $css === $k['custom_css'], 'al volver a Porto, el kit vuelve a lo de antes (A1: con su barra)' );
check( 1400 === $k['container_width']['size'], 'lo que el dueño cambió después no se pisa al volver' );
check( false === get_option( Porto::FRONT ), 'tarjetas apagadas al volver a Porto' );

/* M2: estado de otra dirección. */
$GLOBALS['HOME'] = 'http://otro-sitio.example';
Porto::live( true );
check( 'draft' === get_post_status( $state['header'] ) && '#AA0000' === $GLOBALS['META'][5]['_elementor_page_settings']['link_normal_color'] && ! Porto::ready(), 'M2: con el estado de otra dirección, live() no hace nada y no está listo' );
unset( $GLOBALS['HOME'] );

/* A5: --revert con el tema propio ya activo. */
$GLOBALS['TEMPLATE'] = 'digitalisimo-theme';
check( '' !== Porto::revert_refusal() && 0 === Porto::revert( false ) && is_array( get_option( Porto::STATE ) ), 'A5: --revert se niega si el tema activo ya no es Porto' );
$GLOBALS['TEMPLATE'] = 'porto';
check( '' === Porto::revert_refusal(), 'con Porto activo, se puede volver atrás' );

/* Bajo: nombres de categoría tal como los guarda WordPress. */
check( false !== strpos( Porto::category_html( array( array( 'Baños &amp; Cocinas', 'http://example.test/c/b/' ) ) ), '>Baños &amp; Cocinas<' ), 'categorías: &amp; no se vuelve a escapar' );
check( false !== strpos( Porto::search_html( 'http://example.test/', '', array( array( 'banos', 'Baños &amp; Cocinas', 0 ) ) ), '>Baños &amp; Cocinas<' ), 'buscador: &amp; no se vuelve a escapar' );
check( false !== strpos( Porto::category_html( array( array( '<b>x</b>', 'http://example.test/' ) ) ), '&lt;b&gt;x&lt;/b&gt;' ), 'y lo que no venía escapado se escapa' );

/* M6: un id que aquí es otra imagen. */
$GLOBALS['ATTACH'] = array( 7 => 'http://example.test/wp-content/uploads/2023/otra.png' );
$att               = static function ( $id ) {
	return $GLOBALS['ATTACH'][ $id ] ?? '';
};
check( null === Porto::local_media( array( 'id' => 7, 'url' => 'https://demo.example/wp-content/uploads/2019/logo.png' ), 'http://example.test/', $att ), 'M6: el id de una demo que aquí es otra imagen no se usa' );
check( array( 'id' => 7, 'url' => 'http://example.test/wp-content/uploads/2023/otra.png' ) === Porto::local_media( array( 'id' => 7, 'url' => 'https://produccion.example/wp-content/uploads/2023/otra.png' ), 'http://example.test/', $att ), 'el mismo archivo copiado de producción sí' );

/* Segunda revisión (2026-11-30). */
// A2: en la primera conversión, la marca F8 va dentro de la copia de la migración de contenido.
$GLOBALS['META'][40]['_elementor_data']         = $orig;
$GLOBALS['META'][40]['_digitalisimo_ep_backup'] = json_encode( array( 'time' => 2900, 'data' => 'ORIGINAL-EP', 'f8' => array( 'v' => 1, 'hash' => md5( $orig ) ) ) );
Porto::convert_document( 40, array() );
$mark = json_decode( (string) ( $GLOBALS['META'][40]['_digitalisimo_ep_f8'] ?? '' ), true );
check( is_array( $mark ) && md5( $GLOBALS['META'][40]['_elementor_data'] ) === $mark['hash'], 'A2: la marca F8 de dentro de la copia pasa a su meta con lo escrito por Porto' );
check( $ep_revert( 40 ) && 'ORIGINAL-EP' === $GLOBALS['META'][40]['_elementor_data'], 'A2: --revert lo devuelve (no lo toma por editado)' );

// N1: convertido por una versión anterior (sin la marca FIRST).
$GLOBALS['META'][50]['_elementor_data']           = 'CONVERTIDO';
$GLOBALS['META'][50]['_digitalisimo_porto_backup'] = 'ORIGINAL-VIEJO';
$GLOBALS['META'][50]['_digitalisimo_porto_mark']   = md5( 'CONVERTIDO' );
$GLOBALS['META'][5]['_digitalisimo_porto_backup']  = '{"viejo":1}'; // Copia del kit de una versión anterior.
$back = Porto::revert_documents( Porto::revert_plan(), false );
check( 'ORIGINAL-VIEJO' === $GLOBALS['META'][50]['_elementor_data'], 'N1: lo convertido sin la marca nueva y sin otra copia vuelve a su original' );
check( isset( $GLOBALS['META'][5]['_digitalisimo_porto_backup'] ), 'N1: la copia vieja del kit no se toma por un documento ni se borra' );
$GLOBALS['META'][51]['_elementor_data']           = 'CONVERTIDO';
$GLOBALS['META'][51]['_digitalisimo_porto_backup'] = 'ORIGINAL-51';
$GLOBALS['META'][51]['_digitalisimo_ep_backup']    = json_encode( array( 'time' => 1, 'data' => 'X' ) );
Porto::revert_documents( Porto::revert_plan(), false );
check( isset( $GLOBALS['META'][51]['_digitalisimo_porto_backup'] ), 'N1: sin la marca y con la copia de contenido aún ahí, la de Porto no se borra' );

// N2: la petición muere justo después de escribir el kit; la vuelta siguiente y la vuelta atrás dejan el kit de antes.
$GLOBALS['META'][5]['_elementor_page_settings'] = $kit0;
$GLOBALS['DIE_AFTER_KIT']                       = true;
try {
	Porto::live( true );
} catch ( RuntimeException $e ) {
	$died = true;
}
check( ! empty( $died ) && '#0088cc' === $GLOBALS['META'][5]['_elementor_page_settings']['link_normal_color'], 'N2: murió con el kit ya escrito' );
Porto::live( true ); // La vuelta siguiente (rama «ya cambiado» de Migrar).
Porto::live( false ); // La verificación falla y vuelve a Porto.
check( '#AA0000' === $GLOBALS['META'][5]['_elementor_page_settings']['link_normal_color'] && $css === $GLOBALS['META'][5]['_elementor_page_settings']['custom_css'], 'N2: el kit vuelve al de antes aunque la petición muriera a mitad' );

// N3: el logo se quita de los ajustes del tema donde se puso, nunca de los de Porto.
$GLOBALS['TYPES'][9]                    = 'attachment';
$GLOBALS['ATTACH'][9]                   = 'http://example.test/wp-content/uploads/logo.png';
$GLOBALS['OPT']['porto_settings']['logo'] = array( 'id' => 9, 'url' => 'http://example.test/wp-content/uploads/logo.png' );
$GLOBALS['OPT']['theme_mods_porto']     = array( 'custom_logo' => 9 );
$GLOBALS['TEMPLATE']                    = 'digitalisimo-theme';
Porto::live( true );
check( 9 === ( $GLOBALS['OPT']['theme_mods_digitalisimo-theme']['custom_logo'] ?? 0 ), 'el logo de Porto pasa al tema propio' );
$GLOBALS['TEMPLATE'] = 'porto';
Porto::live( false );
check( ! isset( $GLOBALS['OPT']['theme_mods_digitalisimo-theme']['custom_logo'] ) && 9 === ( $GLOBALS['OPT']['theme_mods_porto']['custom_logo'] ?? 0 ), 'N3: al volver se quita del tema propio y Porto conserva el suyo' );

// N4: con el estado de otra dirección (un clon), revert_site() no borra lo que dice qué había antes.
$GLOBALS['HOME'] = 'http://clon.example';
Porto::revert_site();
check( is_array( get_option( Porto::STATE ) ), 'N4: el estado de otra dirección no se borra' );
unset( $GLOBALS['HOME'] );

/*
 * Segunda tanda (2026-11-30), cada una fallaba antes de su arreglo.
 * Pie hecho con el constructor de plantillas de Porto: es el que se ve (las áreas de widgets del pie no se pintan).
 */
$GLOBALS['TEMPLATE'] = 'porto';
$bf = array( array( 'id' => 'bf1', 'elType' => 'section', 'settings' => array(), 'elements' => array( array( 'id' => 'bc1', 'elType' => 'column', 'settings' => array(), 'elements' => array( array( 'id' => 'bt1', 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => array( 'editor' => '<p>Pie del constructor</p>' ), 'elements' => array() ) ) ) ) ) );
$GLOBALS['TYPES'][500]                       = 'porto_builder';
$GLOBALS['STATUS'][500]                      = 'publish';
$GLOBALS['META'][500]['_elementor_data']     = json_encode( $bf );
$GLOBALS['OPT']['theme_mods_porto']['builder_conditions'] = array( 'footer' => array( 'all' => 500 ) );
$GLOBALS['OPT']['widget_text']               = array( 3 => array( 'title' => 'Contacto', 'text' => 'Calle 1' ) );
$GLOBALS['OPT']['sidebars_widgets']          = array( 'footer-column-1' => array( 'text-3' ) );
$rep = Porto::apply_site( false, false, false, $ctx );
$st  = get_option( Porto::STATE );
$fd  = (string) get_post_meta( $st['footer'], '_elementor_data', true );
check( false !== strpos( $fd, 'Pie del constructor' ) && false === strpos( $fd, 'Calle 1' ) && Porto::ready() && false !== strpos( implode( ' ', $rep['notes'] ), 'plantilla 500' ), 'el pie del constructor de Porto pasa a la plantilla de pie, no el de las áreas de widgets: ' . $fd );
// Revisión crítica (2026-11-30): si alguien editó la plantilla de pie, el pie nuevo del constructor no se ignora en silencio.
$GLOBALS['META'][ $st['footer'] ]['_elementor_data'] = '[{"id":"ed","elType":"section","settings":{},"elements":[]}]';
$GLOBALS['META'][500]['_elementor_data']             = str_replace( 'Pie del constructor', 'Pie nuevo del constructor', json_encode( $bf ) );
$rep = Porto::apply_site( false, false, false, $ctx );
check( '[{"id":"ed","elType":"section","settings":{},"elements":[]}]' === get_post_meta( $st['footer'], '_elementor_data', true ) && false !== strpos( implode( ' ', $rep['notes'] ), 'El pie convertido de Porto ya existía' ) && false !== strpos( implode( ' ', $rep['notes'] ), 'constructor de plantillas de Porto' ), 'pie editado: se conserva y el aviso lo dice (al cambiar de tema se compara el pie): ' . implode( ' | ', $rep['notes'] ) );
$GLOBALS['META'][500]['_elementor_data']             = json_encode( $bf );
$GLOBALS['META'][ $st['footer'] ]['_elementor_data'] = $fd; // Como estaba: la conversión vuelve a poder rehacerla.
$GLOBALS['META'][900]['_porto_builder_footer'] = '501'; // Una página con otro pie.
$rep = Porto::apply_site( false, false, false, $ctx );
check( ! Porto::ready() && '[]' === (string) get_post_meta( $st['footer'], '_elementor_data', true ) && false !== strpos( implode( ' ', $rep['notes'] ), 'se queda en Porto' ), 'con un pie distinto en una página: el pie queda vacío y el tema se queda en Porto' );
unset( $GLOBALS['META'][900], $GLOBALS['OPT']['theme_mods_porto']['builder_conditions'] );
Porto::apply_site( false, false, false, $ctx );
check( false !== strpos( (string) get_post_meta( $st['footer'], '_elementor_data', true ), 'Calle 1' ) && Porto::ready(), 'sin el constructor, el pie vuelve a salir de las áreas de widgets' );

/* Categoría de la tarjeta fuera del enlace del producto (salía con el color de enlace del kit, no con el gris de Porto). */
$GLOBALS['product'] = new class() {
	public function get_id() { return 5; }
};
$GLOBALS['ACTIONS'] = array( 'woocommerce_before_shop_loop_item:woocommerce_template_loop_product_link_open', 'woocommerce_after_shop_loop_item:woocommerce_template_loop_product_link_close' );
ob_start();
Porto::card_category();
$html = (string) ob_get_clean();
check( '</a><span class="digi-tema-cat-list"><a href="http://example.test/c/bombas/">Bombas</a></span><a href="http://example.test/p/" class="woocommerce-LoopProduct-link">' === $html, 'la categoría cierra el enlace del producto y lo vuelve a abrir: ' . $html );
$GLOBALS['ACTIONS'] = array();
ob_start();
Porto::card_category();
check( '<span class="digi-tema-cat-list"><a href="http://example.test/c/bombas/">Bombas</a></span>' === (string) ob_get_clean(), 'sin el enlace de WooCommerce en el bucle, tal cual' );

echo $fails ? "FALLA: $fails de " . ( $ok + $fails ) . "\n" : "OK: $ok comprobaciones\n";
exit( $fails ? 1 : 0 );
}
