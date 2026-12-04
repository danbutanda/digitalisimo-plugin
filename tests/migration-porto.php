<?php
/**
 * Tema Porto → DIGITALÍSIMO Elements (`digitalisimo-migration/legacy/class-porto.php`), parte pura.
 *
 * Caso real (staging de un cliente con Porto, 2026-11-27): Migrar deja Porto como tema porque sólo sabe reemplazar a
 * Hello, y sus widgets `porto_*`, la cabecera de su constructor y el pie de sus áreas de widgets desaparecen si se
 * quita Porto. Cubre, con datos sintéticos:
 * - botón (piel con la paleta de Porto, tamaño, bloque → justificado, enlace, clases de Avanzado),
 * - caja de información con imagen (`image-box`) y con icono (`icon-box`), tipografía con prefijo traducido,
 * - título con subtítulo → `heading` + `text-editor` (color, margen),
 * - productos (categoría por slug → id, slug inexistente y carrusel informados, orden, filas), categorías por padre,
 * - un widget de Porto sin conversión se queda y se informa; la estructura anidada se conserva,
 * - kit (colores, fuentes, ancho), cabecera (escritorio y móvil, menús por ubicación, buscador de productos, carrito,
 *   favoritos informado) y pie (texto, imagen, copyright con entidades).
 *
 * Con el código anterior falla: la clase no existe.
 */
define( 'ABSPATH', __DIR__ . '/' );
$file = dirname( __DIR__ ) . '/digitalisimo-migration/legacy/class-porto.php';
if ( ! is_file( $file ) ) {
	fwrite( STDERR, "FALLA: no existe legacy/class-porto.php\n" );
	exit( 1 );
}
require $file;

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
function wp_json_encode_test( $v ) {
	return json_encode( $v );
}
function w( $id, $type, array $s ) {
	return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $s, 'elements' => array() );
}

$ctx = array(
	'palette' => array( 'skin-color' => '#123456', 'skin-color-inverse' => '#fefefe', 'secondary-color' => '#aa0000' ),
	'terms'   => array( 'bombas' => 41 ),
);

/* Árbol: sección → columna → widgets. */
$tree = array(
	array(
		'id' => 's1', 'elType' => 'section', 'settings' => array( 'gap' => 'no' ), 'elements' => array(
			array(
				'id' => 'c1', 'elType' => 'column', 'settings' => array(), 'elements' => array(
					w( 'b1', 'porto_button', array( 'title' => 'COMPRAR', 'link' => array( 'url' => 'http://example.test/x/' ), 'size' => 'xl', 'skin' => 'primary', 'is_block' => 'yes', '_css_classes' => 'mb-0' ) ),
					w( 'i1', 'porto_info_box', array( 'icon_type' => 'custom', 'icon_img' => array( 'url' => 'http://example.test/a.png', 'id' => 7 ), 'img_width' => array( 'unit' => 'px', 'size' => 60, 'sizes' => array() ), 'title' => 'Envío', 'subtitle' => 'Rápido', 'content' => 'A todo el país', 'title_google_font_style_typography' => 'custom', 'title_google_font_style_font_weight' => '700', 'title_font_color1' => '#222222', 'heading_tag' => 'h4', 'pos' => 'top' ) ),
					w( 'i2', 'porto_info_box', array( 'icon_type' => 'icon', 'icon_cl' => array( 'value' => 'fas fa-truck', 'library' => 'fa-solid' ), 'icon_color' => '#0088cc', 'title' => 'Pagos' ) ),
					w( 'h1', 'porto_ultimate_heading', array( 'main_heading' => 'Preguntas', 'content' => '<p>01 800</p>', 'heading_tag' => 'h5', 'alignment' => 'center', 'main_heading_color1' => '#FFFFFF', 'sub_heading_color1' => '#4DB7B3', 'main_heading_margin_bottom' => '.25rem', 'main_heading_typography_typography' => 'custom', 'main_heading_typography_text_transform' => 'uppercase' ) ),
					w( 'p1', 'porto_products', array( 'title' => 'Destacados', 'category' => 'bombas,inexistente', 'count' => array( 'unit' => 'px', 'size' => 8 ), 'columns' => '5', 'orderby' => 'popularity', 'order' => 'DESC', 'view' => 'products-slider' ) ),
					w( 'k1', 'porto_product_categories', array( 'parent' => '15', 'orderby' => 'name', 'order' => 'ASC' ) ),
					w( 'm1', 'porto_modal', array( 'x' => 1 ) ),
					w( 't1', 'heading', array( 'title' => 'Igual' ) ),
				),
			),
		),
	),
);
list( $out, $rep ) = Porto::convert_elements( $tree, $ctx );
$ws = $out[0]['elements'][0]['elements'];
check( 's1' === $out[0]['id'] && 'section' === $out[0]['elType'] && 'no' === $out[0]['settings']['gap'], 'la sección se conserva' );
check( 10 === count( $ws ), 'diez elementos (título con subtítulo y productos con título se vuelven dos): ' . count( $ws ) );

$b = $ws[0];
check( 'button' === $b['widgetType'] && 'b1' === $b['id'], 'porto_button → button con el mismo id' );
check( 'COMPRAR' === $b['settings']['text'] && 'xl' === $b['settings']['size'] && 'justify' === $b['settings']['align'], 'texto, tamaño y bloque' );
check( '#123456' === $b['settings']['background_color'] && '#fefefe' === $b['settings']['button_text_color'], 'piel primaria con la paleta de Porto' );
check( 'http://example.test/x/' === $b['settings']['link']['url'] && 'mb-0' === $b['settings']['_css_classes'], 'enlace y clases de Avanzado' );

$ib = $ws[1];
check( 'image-box' === $ib['widgetType'] && 7 === $ib['settings']['image']['id'], 'caja con imagen → image-box' );
check( 'Envío' === $ib['settings']['title_text'] && "Rápido\nA todo el país" === $ib['settings']['description_text'], 'título y descripción (subtítulo + contenido)' );
check( 'custom' === $ib['settings']['title_typography_typography'] && '700' === $ib['settings']['title_typography_font_weight'], 'tipografía del título con prefijo de Elementor' );
check( '#222222' === $ib['settings']['title_color'] && 'h4' === $ib['settings']['title_size'] && 'top' === $ib['settings']['position'], 'color, etiqueta y posición' );
check( 'px' === $ib['settings']['image_size']['unit'] && 60 === $ib['settings']['image_size']['size'], 'ancho de la imagen en px' );

$ic = $ws[2];
check( 'icon-box' === $ic['widgetType'] && 'fas fa-truck' === $ic['settings']['selected_icon']['value'] && '#0088cc' === $ic['settings']['primary_color'], 'caja con icono → icon-box' );

$h = $ws[3];
$t = $ws[4];
check( 'heading' === $h['widgetType'] && 'Preguntas' === $h['settings']['title'] && 'h5' === $h['settings']['header_size'] && 'center' === $h['settings']['align'], 'título principal' );
check( '#FFFFFF' === $h['settings']['title_color'] && '.25' === $h['settings']['_margin']['bottom'] && 'rem' === $h['settings']['_margin']['unit'], 'color y margen inferior en rem' );
check( 'uppercase' === $h['settings']['typography_text_transform'], 'tipografía del título' );
check( 'text-editor' === $t['widgetType'] && '<p>01 800</p>' === $t['settings']['editor'] && '#4DB7B3' === $t['settings']['text_color'], 'subtítulo → text-editor' );

check( 'heading' === $ws[5]['widgetType'] && 'Destacados' === $ws[5]['settings']['title'], 'el título de los productos de Porto pasa como heading' );
$p = $ws[6];
check( 'woocommerce-products' === $p['widgetType'] && 'p1' === $p['id'], 'porto_products → woocommerce-products' );
check( '5' === $p['settings']['columns'] && '2' === $p['settings']['rows'], '8 productos en 5 columnas → 2 filas' );
check( array( 'terms' ) === $p['settings']['query_include'] && array( '41' ) === $p['settings']['query_include_term_ids'], 'categoría por slug → id' );
check( 'popularity' === $p['settings']['query_orderby'] && 'desc' === $p['settings']['query_order'], 'orden' );
$notes = implode( ' | ', $rep['notes'] );
check( false !== strpos( $notes, 'inexistente' ) && false !== strpos( $notes, 'carrusel' ), 'slug inexistente y carrusel informados: ' . $notes );

$k = $ws[7];
check( 'wc-categories' === $k['widgetType'] && 'by_parent' === $k['settings']['source'] && '15' === $k['settings']['parent'], 'categorías por padre' );
check( '100' === $k['settings']['number'], 'sin número en Porto = todas las categorías' );
check( 'digi-tema-cats' === $k['settings']['_css_classes'], 'categorías con la clase del mosaico de Porto' );
check( false === strpos( Porto::PORTO_CSS, '>' ) && false !== strpos( Porto::PORTO_CSS, '.mb-lg-5' ), 'CSS de utilidades sin >' );

check( 'porto_modal' === $ws[8]['widgetType'] && 1 === ( $rep['kept']['porto_modal'] ?? 0 ), 'sin conversión: se queda y se informa' );
check( 'heading' === $ws[9]['widgetType'] && 'Igual' === $ws[9]['settings']['title'], 'lo que no es de Porto no cambia' );
check( 2 === $rep['converted']['porto_info_box'] && 1 === $rep['converted']['porto_button'], 'recuentos de convertidos' );

/* Sólo categorías inexistentes: Porto no pintaba productos → sólo el título. */
list( $o2, $r2 ) = Porto::convert_elements( array( w( 'p2', 'porto_products', array( 'title' => 'Bicis', 'category' => 'bikes' ) ) ), $ctx );
check( 1 === count( $o2 ) && 'heading' === $o2[0]['widgetType'] && 'Bicis' === $o2[0]['settings']['title'], 'categoría inexistente: sólo el título' );
check( false !== strpos( implode( ' ', $r2['notes'] ), 'no mostraba ningún producto' ), 'y se informa' );
list( $o3 ) = Porto::convert_elements( array( w( 'p3', 'porto_products', array( 'category' => 'nada' ) ) ), $ctx );
check( 1 === count( $o3 ) && 'spacer' === $o3[0]['widgetType'], 'sin título ni categorías válidas: un espaciador vacío (nunca todos los productos)' );

/* Sección en carrusel de Porto. */
$sec = array( array( 'id' => 'hs', 'elType' => 'section', 'settings' => array( 'as_param' => 'carousel', 'items' => array( 'unit' => 'px', 'size' => 1 ), 'show_nav' => 'yes', 'css_classes' => 'home-slider', 'gap' => 'no' ), 'elements' => array(
	array( 'id' => 'c1', 'elType' => 'column', 'settings' => array( '_column_size' => 50 ), 'elements' => array( w( 'b9', 'porto_button', array( 'title' => 'Ir' ) ) ) ),
	array( 'id' => 'c2', 'elType' => 'column', 'settings' => array( '_column_size' => 50 ), 'elements' => array() ),
) ) );
list( $o4, $r4 ) = Porto::convert_elements( $sec, $ctx );
check( 0 === strpos( $o4[0]['settings']['css_classes'], 'home-slider digi-tema-carousel digi-tema-carousel--1 ' ) && ! isset( $o4[0]['settings']['as_param'] ) && ! isset( $o4[0]['settings']['show_nav'] ), 'carrusel de sección → clases propias, sin ajustes de Porto' );
check( 'no' === $o4[0]['settings']['gap'] && 2 === count( $o4[0]['elements'] ) && 'button' === $o4[0]['elements'][0]['elements'][0]['widgetType'], 'conserva sus ajustes, columnas y convierte lo de dentro' );
check( ! empty( $r4['carousel'] ) && false !== strpos( implode( ' ', $r4['notes'] ), 'carrusel' ), 'carrusel informado' );
check( false !== strpos( $o4[0]['settings']['css_classes'], 'digi-tema-autoplay-5000' ) && false === strpos( $o4[0]['settings']['css_classes'], 'digi-tema-nonav' ), 'paso automático (5 s por defecto) y flechas' );
check( false !== strpos( Porto::PORTO_JS, 'digi-tema-nav' ) && false !== strpos( Porto::PORTO_JS, 'setInterval' ) && false !== strpos( Porto::PORTO_JS, 'is-open' ), 'JS: flechas, paso automático y buscador como icono' );
check( false === strpos( Porto::PORTO_JS, "'" ), 'JS sin comillas simples (va en una constante PHP y en un atributo)' );
check( false !== strpos( Porto::CAROUSEL_CSS, 'scroll-snap-type' ) && false === strpos( Porto::CAROUSEL_CSS, '>' ), 'CSS del carrusel sin el combinador > (el kit lo guarda escapado)' );

/* Kit. */
$porto = array(
	'skin-color' => '#4db7b3', 'skin-color-inverse' => '#ffffff', 'secondary-color' => '#e36159', 'tertiary-color' => '#2baab1',
	'body-font' => array( 'font-family' => 'Noto Sans', 'font-weight' => '400', 'font-size' => '14px', 'color' => '#777777' ),
	'h1-font' => array( 'font-family' => 'Montserrat', 'font-weight' => '700', 'font-size' => '32px', 'color' => '#222529' ),
	'h4-font' => array( 'font-family' => 'Noto Sans', 'font-size' => '14px', 'line-height' => '27px' ),
	'menu-font' => array( 'font-family' => 'Noto Sans', 'font-weight' => '700' ),
	'container-width' => '1260', 'logo-width' => 170, 'logo-width-wide' => 250,
);
$kit = Porto::kit_settings( $porto );
$sys = array_column( $kit['system_colors'], 'color', '_id' );
check( '#222529' === $sys['primary'] && '#e36159' === $sys['secondary'] && '#4db7b3' === $sys['accent'] && '#777777' === $sys['text'], 'colores del sistema (títulos = color de h1 de Porto; acento = piel)' );
check( '#222529' === $kit['h4_color'], 'los títulos sin color propio toman el de h1 de Porto' );
check( 'em' === $kit['h4_typography_line_height']['unit'] && 1.929 === $kit['h4_typography_line_height']['size'], 'interlineado en px de Porto → em respecto de su tamaño' );
check( 'Noto Sans' === $kit['body_typography_font_family'] && 14.0 === $kit['body_typography_font_size']['size'] && '#777777' === $kit['body_color'], 'fuente del cuerpo' );
check( 'Montserrat' === $kit['h1_typography_font_family'] && '#222529' === $kit['h1_color'], 'fuente de h1' );
check( 1260 === $kit['container_width']['size'] && '#4db7b3' === $kit['link_normal_color'], 'ancho y enlaces' );

/* Cabecera. */
$layout = array(
	'top_right'         => '[{"nav-top":""}]',
	'main_left'         => '[{"menu-icon":""},{"logo":""}]',
	'main_right'        => '[{"main-menu":""},{"search-form":""},{"wishlist":""},{"mini-cart":""}]',
	'mobile_main_left'  => '[{"logo":""}]',
	'mobile_main_right' => '[{"search-form":""},{"mini-cart":""},{"menu-icon":""}]',
);
list( $hdr, $hn ) = Porto::header_document( $layout, array( 'home' => 'http://example.test', 'menus' => array( 'main_menu' => 12, 'top_nav' => 13 ), 'account_url' => 'http://example.test/mi-cuenta/', 'porto' => array( 'menu-login-pos' => 'top_nav', 'search-type' => 'product', 'logo' => array( 'url' => 'http://example.test/logo.png', 'id' => '5' ), 'logo-width' => 170, 'logo-width-mobile' => 135, 'header-top-bg-color' => '#f4f4f4' ) ) );
check( 3 === count( $hdr ), 'tres filas: superior, principal y principal móvil: ' . count( $hdr ) );
$types = array();
array_walk_recursive( $hdr, static function ( $v, $k ) use ( &$types ) {
	if ( 'widgetType' === $k ) {
		$types[] = $v;
	}
} );
check( in_array( 'theme-site-logo', $types, true ) && in_array( 'woocommerce-menu-cart', $types, true ) && in_array( 'wp-widget-woocommerce_product_search', $types, true ), 'logo, carrito y buscador de productos' );
check( 3 === count( array_keys( $types, 'nav-menu', true ) ) + 0 || 4 === count( array_keys( $types, 'nav-menu', true ) ), 'menús (superior, principal y desplegables)' );
check( 'hidden-mobile' === $hdr[1]['settings']['hide_mobile'] && 'hidden-desktop' === $hdr[2]['settings']['hide_desktop'], 'visibilidad escritorio/móvil' );
check( 'section' === $hdr[0]['elType'] && 'column' === $hdr[0]['elements'][0]['elType'] && 40 === $hdr[0]['elements'][0]['settings']['_column_size'], 'secciones y columnas (se pintan sin la función de contenedores)' );
check( 'flex-end' === $hdr[1]['elements'][2]['settings']['align'] && 'auto' === $hdr[1]['elements'][2]['elements'][0]['settings']['_element_width'], 'columna derecha alineada a la derecha con widgets en línea' );
check( '#f4f4f4' === $hdr[0]['settings']['background_color'], 'fondo de la barra superior' );
$top = $hdr[0]['elements'][2]['elements'];
check( 2 === count( $top ) && 'heading' === $top[1]['widgetType'] && 'Entrar' === $top[1]['settings']['title'] && 'http://example.test/mi-cuenta/' === $top[1]['settings']['link']['url'], '«Entrar» de Porto en la barra superior' );
check( 'uppercase' === $top[0]['settings']['menu_typography_text_transform'] && false !== strpos( $hdr[0]['settings']['css_classes'], 'digi-tema-top' ), 'barra superior en mayúsculas y con su clase' );
check( false !== strpos( implode( ' ', $hn ), 'favoritos' ), 'favoritos informado' );
$logo = $hdr[1]['elements'][0]['elements'][1];
check( 'theme-site-logo' === $logo['widgetType'] && 170 === $logo['settings']['width']['size'] && 135 === $logo['settings']['width_mobile']['size'], 'ancho del logo por dispositivo' );
check( 5 === $logo['settings']['image']['id'] && 'http://example.test/logo.png' === $logo['settings']['image']['url'], 'logo de Porto explícito en el widget' );
$cart = null;
array_walk_recursive( $hdr, static function () {} );
foreach ( $hdr[1]['elements'][2]['elements'] as $wd ) {
	if ( 'woocommerce-menu-cart' === $wd['widgetType'] ) {
		$cart = $wd;
	}
}
check( $cart && '' === $cart['settings']['show_subtotal'], 'carrito sin subtotal, como el icono de Porto' );

/* Pie. */
$sidebars = array( 'footer-column-1' => array( 'text-16' ), 'footer-column-4' => array( 'media_image-2', 'text-21' ), 'footer-top' => array() );
$widgets  = array(
	'text'        => array( 16 => array( 'title' => 'Contacto', 'text' => 'Calle 1', 'filter' => true, 'visual' => true ), 21 => array( 'title' => '', 'text' => '[porto_block name="x"]' ) ),
	'media_image' => array( 2 => array( 'attachment_id' => 99, 'url' => 'http://example.test/logo.png', 'size' => 'medium', 'link_type' => 'custom', 'link_url' => '' ) ),
);
list( $ftr, $fn ) = Porto::footer_document( $sidebars, $widgets, array( 'footer-copyright' => '&copy; Copyright 2021.', 'footer-copyright-pos' => 'center', 'footer-bg' => array( 'background-color' => '#f6f6f6' ) ) );
check( 2 === count( $ftr ) && 2 === count( $ftr[0]['elements'] ), 'pie: fila principal con 2 columnas y fila inferior' );
check( 'heading' === $ftr[0]['elements'][0]['elements'][0]['widgetType'] && 'Contacto' === $ftr[0]['elements'][0]['elements'][0]['settings']['title'], 'título del widget de texto' );
check( 'image' === $ftr[0]['elements'][1]['elements'][0]['widgetType'] && 99 === $ftr[0]['elements'][1]['elements'][0]['settings']['image']['id'], 'imagen del pie' );
check( '<p>© Copyright 2021.</p>' === $ftr[1]['elements'][0]['elements'][0]['settings']['editor'], 'copyright con entidad decodificada' );
check( '#f6f6f6' === $ftr[0]['settings']['background_color'], 'fondo del pie' );
check( '<p>Calle 1</p>' === trim( $ftr[0]['elements'][0]['elements'][1]['settings']['editor'] ), 'widget de texto con filtro → párrafos (wpautop), como lo pinta WordPress' );
check( 'section' === $ftr[0]['elType'] && 50 === $ftr[0]['elements'][0]['settings']['_column_size'], 'pie: dos columnas en secciones, repartidas al 50 %' );
$all = wp_json_encode_test( array( $hdr, $ftr ) );
check( false === strpos( $all, '"container"' ), 'ni la cabecera ni el pie usan contenedores' );

/* Tienda con barra lateral y ficha de producto. */
$sb  = array( 'woo-category-sidebar' => array( 'woocommerce_product_categories-2', 'woocommerce_layered_nav-2', 'nada-9' ) );
$wid = array( 'woocommerce_product_categories' => array( 2 => array( 'title' => 'Categorías' ) ), 'woocommerce_layered_nav' => array( 2 => array( 'title' => 'Color', 'attribute' => 'color' ) ) );
list( $shop ) = Porto::shop_document( $sb, $wid, array( 'product-archive-layout' => 'left-sidebar', 'shop-product-cols' => 4, 'shop-product-cols-mobile' => 2 ) );
$body = $shop[0]['elements'];
check( 2 === count( $body ) && 25 === $body[0]['settings']['_column_size'] && 75 === $body[1]['settings']['_column_size'], 'tienda: barra a la izquierda (25 %) y productos (75 %)' );
check( 'wp-widget-woocommerce_product_categories' === $body[0]['elements'][0]['widgetType'] && 'color' === $body[0]['elements'][1]['settings']['wp']['attribute'] && 2 === count( $body[0]['elements'] ), 'barra con los widgets de Porto (los inexistentes se saltan)' );
$list = $body[1]['elements'][0];
check( 'woocommerce-products' === $list['widgetType'] && 'current_query' === $list['settings']['query_post_type'] && 'yes' === $list['settings']['allow_order'] && 'yes' === $list['settings']['paginate'] && 'yes' === $list['settings']['show_result_count'] && '4' === $list['settings']['columns'], 'productos del archivo (consulta actual) con orden, recuento, paginación y las columnas de Porto' );
check( 'yes' === $list['settings']['digitalisimo_wc_custom'] && in_array( 'quickview', $list['settings']['digitalisimo_wc_parts'], true ) && array( 'image', 'title', 'rating', 'price', 'cart', 'badge' ) === array_slice( $list['settings']['digitalisimo_wc_parts'], 0, 6 ), 'tienda: «Vista rápida» de Porto con la parte de los Productos de Elements, y las demás partes de siempre' );
list( $shop_nq ) = Porto::shop_document( $sb, $wid, array( 'product-archive-layout' => 'left-sidebar', 'product-quickview' => '' ) );
check( ! isset( $shop_nq[0]['elements'][1]['elements'][0]['settings']['digitalisimo_wc_parts'] ), 'sin la vista rápida en Porto, sin la parte' );
list( $shop2 ) = Porto::shop_document( $sb, $wid, array( 'product-archive-layout' => 'right-sidebar' ) );
check( 75 === $shop2[0]['elements'][0]['settings']['_column_size'], 'barra a la derecha' );
check( 1 === count( $shop ) && false === strpos( json_encode( $shop ), 'archive-title' ) && false === strpos( json_encode( $shop ), 'breadcrumb' ), 'tienda sin migas ni título (Porto no los pinta)' );
check( null === Porto::shop_document( $sb, $wid, array( 'product-archive-layout' => 'fullwidth' ) ), 'sin barra en Porto: sin plantilla' );
list( $prod ) = Porto::product_document( array( 'product-share' => '1', 'product-related-cols' => 5, 'product-upsells' => '1' ) );
$pt = array();
array_walk_recursive( $prod, static function ( $v, $k ) use ( &$pt ) {
	if ( 'widgetType' === $k ) {
		$pt[] = $v;
	}
} );
check( array( 'woocommerce-product-images', 'post-navigation', 'woocommerce-product-title', 'woocommerce-product-rating', 'woocommerce-product-price', 'woocommerce-product-short-description', 'woocommerce-product-add-to-cart', 'woocommerce-product-meta', 'share-buttons', 'woocommerce-product-data-tabs', 'woocommerce-product-upsell', 'woocommerce-product-related' ) === $pt, 'ficha de producto en el orden de Porto: ' . implode( ',', $pt ) );
check( 50 === $prod[0]['elements'][0]['settings']['_column_size'] && '5' === $prod[2]['elements'][0]['elements'][1]['settings']['columns'], 'galería y resumen 50/50; relacionados en 5 columnas' );
check( false !== strpos( $prod[0]['elements'][1]['elements'][1]['settings']['__dynamic__']['title'], 'name="woocommerce-product-title-tag"' ), 'título del producto con su etiqueta dinámica explícita' );

/*
 * Pendientes del staging (2026-11-30): puntos del carrusel, anterior/siguiente en la ficha, subcategorías plegables y
 * botón «Filtrar» en móvil, estrellas y categoría en cada tarjeta. Cada uno fallaba antes de su arreglo.
 */
$dots = array( array( 'id' => 'hd', 'elType' => 'section', 'settings' => array( 'as_param' => 'carousel', 'items' => 1 ), 'elements' => array() ) );
list( $o5 ) = Porto::convert_elements( $dots, $ctx );
check( false !== strpos( $o5[0]['settings']['css_classes'], 'digi-tema-dots' ), 'carrusel sin show_dots guardado (Porto los pinta por defecto) → con puntos' );
$nodots = array( array( 'id' => 'hn', 'elType' => 'section', 'settings' => array( 'as_param' => 'carousel', 'show_dots' => '' ), 'elements' => array() ) );
list( $o6 ) = Porto::convert_elements( $nodots, $ctx );
check( false === strpos( $o6[0]['settings']['css_classes'], 'digi-tema-dots' ), 'carrusel con los puntos apagados → sin puntos' );
check( false !== strpos( Porto::PORTO_JS, 'digi-tema-dots-nav' ) && false !== strpos( Porto::CAROUSEL_CSS, '.digi-tema-dots-nav' ), 'JS y CSS de los puntos' );

list( $prod2 ) = Porto::product_document( array() );
$summary = $prod2[0]['elements'][1]['elements'];
check( 'post-navigation' === $summary[0]['widgetType'] && false !== strpos( (string) $summary[0]['settings']['_css_classes'], 'digi-tema-product-nav' ), 'ficha: anterior/siguiente de Porto arriba del resumen (product-nav activo por defecto)' );
check( '' === $summary[0]['settings']['show_title'] && '' === $summary[0]['settings']['show_label'], 'anterior/siguiente sólo con flechas, como Porto' );
list( $prod3 ) = Porto::product_document( array( 'product-nav' => '' ) );
check( 'post-navigation' !== $prod3[0]['elements'][1]['elements'][0]['widgetType'], 'sin product-nav en Porto, sin navegación' );

check( false !== strpos( Porto::PORTO_JS, 'cat-parent' ) && false !== strpos( Porto::PORTO_JS, 'digi-closed' ) && false !== strpos( Porto::PORTO_CSS, '.digi-closed ul.children' ), 'subcategorías plegables en la barra (JS y CSS)' );
check( false !== strpos( Porto::PORTO_JS, 'digi-tema-filter' ) && false !== strpos( Porto::PORTO_CSS, '.digi-tema-filter' ) && false !== strpos( Porto::PORTO_CSS, 'digi-tema-filter-open' ), 'botón «Filtrar» que abre la barra en móvil' );
check( false === strpos( Porto::PORTO_JS, "'" ) && false === strpos( Porto::PORTO_CSS, '>' ) && false === strpos( Porto::CAROUSEL_CSS, '>' ), 'JS y CSS siguen sin comillas simples ni >' );

check( method_exists( Porto::class, 'rating_html' ) && false !== strpos( (string) Porto::rating_html( '', 0.0, 0 ), 'star-rating' ) && false !== strpos( (string) Porto::rating_html( '', 0.0, 0 ), 'width:0%' ), 'tarjetas: estrellas vacías aunque no haya valoraciones (woo-show-rating)' );
check( method_exists( Porto::class, 'rating_html' ) && '<b>x</b>' === Porto::rating_html( '<b>x</b>', 4.0, 2 ), 'con valoraciones, las estrellas de WooCommerce' );
check( method_exists( Porto::class, 'category_html' ) && '<span class="digi-tema-cat-list"><a href="http://example.test/c/bombas/">Bombas</a>, <a href="http://example.test/c/x/">X &amp; Y</a></span>' === Porto::category_html( array( array( 'Bombas', 'http://example.test/c/bombas/' ), array( 'X & Y', 'http://example.test/c/x/' ) ) ), 'tarjetas: categorías arriba del título, escapadas' );
check( method_exists( Porto::class, 'front_settings' ) && array( 'rating' => true, 'category' => true ) === Porto::front_settings( array( 'woo-show-rating' => '1' ) ) && array( 'rating' => false, 'category' => true ) === Porto::front_settings( array( 'woo-show-rating' => '' ) ), 'ajustes de las tarjetas desde las opciones de Porto' );

/*
 * Segunda tanda (2026-11-30). Cada una fallaba antes de su arreglo:
 * - la categoría de la tarjeta, dentro del enlace del producto: un enlace dentro de otro y el navegador la sacaba de su
 *   etiqueta (salía con el color de enlace del kit, no con el gris de Porto);
 * - la «Vista rápida» de Porto en los Productos convertidos;
 * - el pie hecho con el constructor de plantillas de Porto (Porto Builder).
 */
check( method_exists( Porto::class, 'card_category_html' ) && '</a><span class="digi-tema-cat-list">x</span><a href="http://example.test/p/">' === Porto::card_category_html( '<span class="digi-tema-cat-list">x</span>', '<a href="http://example.test/p/">' ), 'tarjetas: la categoría cierra el enlace del producto y lo vuelve a abrir' );
check( method_exists( Porto::class, 'card_category_html' ) && 'x' === Porto::card_category_html( 'x' ) && '' === Porto::card_category_html( '', '<a>' ), 'sin enlace abierto, tal cual; sin categorías, nada' );
check( false !== strpos( Porto::PORTO_CSS, '.digi-tema-cat-list{' ) && false !== strpos( Porto::PORTO_CSS, 'opacity:.8' ) && false !== strpos( Porto::PORTO_CSS, '.digi-tema-cat-list a,.digi-tema-cat-list a:visited{display:inline;margin:0;font-size:inherit!important;color:inherit!important}' ), 'la categoría hereda el gris de Porto (#777 con opacidad, como su .category-list)' );
check( false === strpos( Porto::PORTO_CSS, '.product_list_widget li{text-transform:none;display:flex' ) && false !== strpos( Porto::PORTO_CSS, '.digi-tema-sidebar .product_list_widget img{float:left!important' ), 'destacados de la barra: imagen a la izquierda y el nombre en el resto del ancho (sin columnas flexibles que lo parten)' );
check( false !== strpos( Porto::PORTO_CSS, '.digi-qv__open' ) && false !== strpos( Porto::PORTO_CSS, 'margin-top:calc(100% - 30px)' ), 'vista rápida como la barra de Porto al pie de la imagen' );
$pq = array( w( 'pq', 'porto_products', array( 'columns' => 4, 'count' => array( 'size' => 4 ) ) ) );
list( $opq ) = Porto::convert_elements( $pq, $ctx + array( 'porto' => array() ) );
check( 'woocommerce-products' === $opq[0]['widgetType'] && 'yes' === ( $opq[0]['settings']['digitalisimo_wc_custom'] ?? '' ) && in_array( 'quickview', (array) ( $opq[0]['settings']['digitalisimo_wc_parts'] ?? array() ), true ), 'productos de Porto: con su «Vista rápida» (encendida por defecto en Porto)' );
list( $opq2 ) = Porto::convert_elements( $pq, $ctx + array( 'porto' => array( 'product-quickview' => '0' ) ) );
check( ! isset( $opq2[0]['settings']['digitalisimo_wc_parts'] ), 'apagada en Porto: sin la parte' );

check( method_exists( Porto::class, 'builder_footer' ), 'existe builder_footer()' );
if ( method_exists( Porto::class, 'builder_footer' ) ) {
	check( null === Porto::builder_footer( array(), false, null, '' ) && null === Porto::builder_footer( array( 'all' => '' ), false, null, '' ), 'sin pie del constructor: null (se usan las áreas de widgets)' );
	$bdata = array( array( 'id' => 'bf', 'elType' => 'section', 'settings' => array(), 'elements' => array( array( 'id' => 'bc', 'elType' => 'column', 'settings' => array(), 'elements' => array( w( 'bt', 'text-editor', array( 'editor' => '<p>Ferretería</p>' ) ), w( 'bb', 'porto_button', array( 'title' => 'CONTACTO' ) ) ) ) ) ) );
	list( $bdoc, $bnotes ) = Porto::builder_footer( array( 'all' => 77 ), false, $bdata, 'publish', $ctx );
	check( 'bf' === $bdoc[0]['id'] && 'text-editor' === $bdoc[0]['elements'][0]['elements'][0]['widgetType'] && 'button' === $bdoc[0]['elements'][0]['elements'][1]['widgetType'] && false !== strpos( implode( ' ', $bnotes ), 'plantilla 77' ), 'pie del constructor para todo el sitio: pasa tal cual, con los widgets de Porto convertidos' );
	list( $bdoc2, $bn2 ) = Porto::builder_footer( array( 'all' => 77, 'single/page' => 78 ), false, $bdata, 'publish', $ctx );
	list( $bdoc3 ) = Porto::builder_footer( array( 'all' => 77 ), true, $bdata, 'publish', $ctx );
	check( array() === $bdoc2 && array() === $bdoc3 && false !== strpos( implode( ' ', $bn2 ), 'se queda en Porto' ), 'con un pie distinto por página o categoría: vacío (el tema se queda en Porto) y lo dice' );
	list( $bdoc4, $bn4 ) = Porto::builder_footer( array( 'all' => 77 ), false, array( w( 'u', 'porto_hb_logo', array() ) ), 'publish', $ctx );
	list( $bdoc5 ) = Porto::builder_footer( array( 'all' => 77 ), false, $bdata, 'draft', $ctx );
	list( $bdoc6 ) = Porto::builder_footer( array( 'all' => 77 ), false, null, 'publish', $ctx );
	check( array() === $bdoc4 && false !== strpos( implode( ' ', $bn4 ), 'porto_hb_logo' ) && array() === $bdoc5 && array() === $bdoc6, 'con widgets de Porto sin equivalente, sin publicar o sin contenido del editor: vacío' );
}

/* Nunca mezclar sitios: una imagen de las opciones de Porto sólo se usa si es de este sitio. */
check( method_exists( Porto::class, 'local_media' ), 'existe local_media()' );
if ( method_exists( Porto::class, 'local_media' ) ) {
	$att = static function ( $id ) {
		return 5 === $id ? 'http://example.test/wp-content/uploads/logo.png' : '';
	};
	check( array( 'id' => 5, 'url' => 'http://example.test/wp-content/uploads/logo.png' ) === Porto::local_media( array( 'id' => '5', 'url' => 'https://otro-sitio.example/logo.png' ), 'http://example.test', $att ), 'con adjunto en este sitio, su dirección de aquí (nunca la de otro sitio)' );
	check( array( 'id' => 0, 'url' => 'http://example.test/wp-content/uploads/x.png' ) === Porto::local_media( array( 'id' => '9', 'url' => 'http://example.test/wp-content/uploads/x.png' ), 'http://example.test', $att ), 'sin adjunto pero en este dominio, se usa' );
	check( null === Porto::local_media( array( 'id' => '9', 'url' => 'https://otro-sitio.example/x.png' ), 'http://example.test', $att ), 'de otro dominio y sin adjunto aquí: no se copia' );
	list( $hdr2, $hn2 ) = Porto::header_document( array( 'main_left' => '[{"logo":""}]' ), array( 'home' => 'http://example.test', 'attachment_url' => $att, 'porto' => array( 'logo' => array( 'url' => 'https://otro-sitio.example/logo.png', 'id' => '77' ) ) ) );
	check( ! isset( $hdr2[0]['elements'][0]['elements'][0]['settings']['image'] ) && false !== strpos( implode( ' ', $hn2 ), 'otro sitio' ), 'logo de otro sitio: no se copia y se informa' );
	list( $ftr2, $fn2 ) = Porto::footer_document( array(), array(), array( 'footer-payments' => '1', 'footer-payments-image' => array( 'url' => 'https://otro-sitio.example/pagos.png', 'id' => 0 ) ), array( 'home' => 'http://example.test', 'attachment_url' => $att ) );
	check( false === strpos( json_encode( $ftr2 ), 'otro-sitio' ) && false !== strpos( implode( ' ', $fn2 ), 'otro sitio' ), 'logos de pago de otro sitio: no se copian y se informa' );
}

/* Staging (2026-11-30): ajustes que el widget de PRO no declara no pasan al propio; se informaban como perdidos. */
list( $shop3 ) = Porto::shop_document( $sb, $wid, array( 'product-archive-layout' => 'left-sidebar', 'shop-product-cols' => 4 ) );
$arch = $shop3[0]['elements'][1]['elements'][0]['settings'];
// Segunda tanda: la lista es «Productos» con la consulta actual, que sí declara columnas y filas (las del catálogo).
check( '4' === $arch['columns'] && '3' === $arch['rows'] && ! isset( $arch['columns_mobile'] ), 'Productos con la consulta actual: columnas y filas del catálogo de Porto (las que el widget declara), móvil por CSS' );
check( method_exists( Porto::class, 'catalog_settings' ) && array( 'woocommerce_catalog_columns' => 4, 'woocommerce_catalog_rows' => 5 ) === Porto::catalog_settings( array( 'shop-product-cols' => '4', 'category-item' => '20,40,80' ) ), 'columnas y filas de la tienda de Porto → ajustes del catálogo de WooCommerce (20 por página en 4 columnas)' );
check( method_exists( Porto::class, 'catalog_settings' ) && array( 'woocommerce_catalog_columns' => 3, 'woocommerce_catalog_rows' => 4 ) === Porto::catalog_settings( array( 'shop-product-cols' => '3', 'category-item' => '12' ) ), '12 por página en 3 columnas' );
check( false !== strpos( Porto::PORTO_CSS, '.digi-tema-shop ul.products' ) && false !== strpos( Porto::PORTO_CSS, 'repeat(2,' ), 'tienda: dos columnas en móvil, como Porto' );
$nav = $summary[0]['settings'];
check( ! isset( $nav['arrow'] ) && 'fas fa-angle-left' === ( $nav['arrow_previous_icon']['value'] ?? '' ) && 'fas fa-angle-right' === ( $nav['arrow_next_icon']['value'] ?? '' ), 'anterior/siguiente con los iconos que declara PRO (arrow_previous_icon y arrow_next_icon)' );

/* Staging (2026-11-30): el buscador de Porto con categorías y los relacionados de Porto (cuántos, no sólo columnas). */
list( $hdr3 ) = Porto::header_document( array( 'main_right' => '[{"search-form":""}]' ), array( 'porto' => array( 'search-type' => 'product', 'search-cats' => '1', 'search-sub-cats' => '1', 'search-placeholder' => 'BUSCAR PRODUCTO...' ) ) );
$sw = $hdr3[0]['elements'][2]['elements'][0];
check( 'shortcode' === $sw['widgetType'] && false !== strpos( (string) $sw['settings']['shortcode'], '[digitalisimo_porto_search' ) && false !== strpos( (string) $sw['settings']['shortcode'], 'sub="1"' ), 'buscador de Porto con categorías → su shortcode (las categorías se leen al pintar, nunca copiadas)' );
check( method_exists( Porto::class, 'search_html' ), 'existe search_html()' );
if ( method_exists( Porto::class, 'search_html' ) ) {
	$html = Porto::search_html( 'http://example.test/', 'BUSCAR <PRODUCTO>', array( array( 'bombas', 'Bombas', 0 ), array( 'bombas-x', 'Bombas & más', 1 ) ) );
	check( false !== strpos( $html, 'class="widget_product_search digi-tema-search"' ) && false !== strpos( $html, 'name="post_type" value="product"' ) && false !== strpos( $html, 'class="search-field"' ), 'formulario de productos con las clases que usa el JS del icono' );
	check( false !== strpos( $html, '<option value="bombas">Bombas</option>' ) && false !== strpos( $html, '<option value="bombas-x">&nbsp;&nbsp;&nbsp;Bombas &amp; más</option>' ) && false !== strpos( $html, 'placeholder="BUSCAR &lt;PRODUCTO&gt;"' ), 'categorías y subcategorías escapadas' );
	check( false === strpos( Porto::search_html( 'http://example.test/', '', array() ), '<select' ), 'sin categorías, sin desplegable' );
}
list( $prod4 ) = Porto::product_document( array( 'product-related-cols' => 5, 'product-related-count' => '10', 'product-upsells' => '1', 'product-upsells-cols' => 5, 'product-upsells-count' => '10' ) );
$more = $prod4[2]['elements'][0]['elements'];
check( '10' === $more[1]['settings']['posts_per_page'] && '5' === $more[1]['settings']['columns'], 'relacionados: los 10 de Porto en 5 columnas' );
check( 'woocommerce-product-upsell' === $more[0]['widgetType'] && ! isset( $more[0]['settings']['limit'] ) && ! isset( $more[0]['settings']['posts_per_page'] ), 'ventas dirigidas: sin límite (el widget de PRO las muestra todas y no declara límite)' );

/* Fuentes propias de Porto (Redux): su fonts.css apunta al dominio de producción; sólo se traen con archivos de aquí. */
check( method_exists( Porto::class, 'redux_fonts_css' ), 'existe redux_fonts_css()' );
if ( method_exists( Porto::class, 'redux_fonts_css' ) ) {
	$fonts = "@font-face {font-family:'Noto-semibold';src:url('//produccion.example/wp-content/uploads/redux/custom-fonts/custom/Noto-semibold/Noto-semibold.ttf') format('truetype');font-weight: normal;}@font-face {font-family:'Falta';src:url('https://otro.example/wp-content/uploads/redux/custom-fonts/custom/Falta/Falta.ttf') format('truetype');}";
	$have  = static function ( $rel ) {
		return 'redux/custom-fonts/custom/Noto-semibold/Noto-semibold.ttf' === $rel;
	};
	$out = Porto::redux_fonts_css( $fonts, 'http://example.test/wp-content/uploads', $have );
	check( false !== strpos( $out, "url('http://example.test/wp-content/uploads/redux/custom-fonts/custom/Noto-semibold/Noto-semibold.ttf')" ) && false !== strpos( $out, 'Noto-semibold' ), 'la fuente que existe aquí, con la dirección de este sitio' );
	check( false === strpos( $out, 'produccion.example' ) && false === strpos( $out, 'otro.example' ) && false === strpos( $out, 'Falta' ), 'nunca una dirección de otro sitio ni una fuente que aquí no está' );
}

/* Cero rastro (pedido del dueño del 2026-12-03): lo que la conversión imprime en el front (clases, CSS, JS y sus
   comentarios, títulos de las plantillas) no nombra el tema de origen; un sitio convertido antes conserva sus clases. */
foreach ( array( 'PORTO_JS', 'PORTO_CSS', 'CAROUSEL_CSS', 'CSS_BEGIN', 'CSS_END' ) as $const ) {
	check( 0 === preg_match( '/porto/i', constant( Porto::class . '::' . $const ) ), "cero rastro: {$const} no nombra el tema de origen" );
}
$src = (string) file_get_contents( $file );
check( false === strpos( $src, '(desde Porto)' ), 'cero rastro: las plantillas y el fragmento no se titulan «(desde Porto)»' );
check( false === strpos( $src, '(hijo de Porto)' ) && false === strpos( $src, "' (Porto), copiado" ) && false === strpos( $src, 'Fuentes propias de Porto (Redux), con' ), 'cero rastro: los comentarios del CSS del kit no nombran el tema de origen' );
check( defined( Porto::class . '::CLS' ) && 'digi-tema-' === Porto::CLS && 'digi-porto-' === Porto::LEGACY_CLS, 'prefijo neutro de clases y el de antes' );
if ( method_exists( Porto::class, 'prefix_for' ) ) {
	check( 'digi-tema-' === Porto::prefix_for( array() ), 'sin nada guardado, el prefijo neutro' );
	check( 'digi-porto-' === Porto::prefix_for( array( 'home' => 'http://example.test/', 'header' => 5 ) ), 'un sitio convertido antes (STATE sin «clases») conserva sus clases' );
	check( 'digi-tema-' === Porto::prefix_for( array( 'clases' => 'digi-tema-' ) ) && 'digi-porto-' === Porto::prefix_for( array( 'clases' => 'digi-porto-' ) ), 'lo guardado manda' );
	Porto::use_prefix( 'digi-porto-' );
	check( '<span class="digi-porto-cat-list">x</span>' === Porto::cls( '<span class="digi-tema-cat-list">x</span>' ) && false !== strpos( Porto::cls( Porto::PORTO_CSS ), '.digi-porto-shop ul.products' ) && false === strpos( Porto::cls( Porto::PORTO_JS ), 'digi-tema-' ), 'con el prefijo de antes, el HTML, el CSS y el JS salen con sus clases de siempre' );
	Porto::use_prefix( 'digi-tema-' );
	check( Porto::PORTO_CSS === Porto::cls( Porto::PORTO_CSS ), 'con el neutro, sin cambios' );
	Porto::use_prefix( null );
} else {
	check( false, 'existe prefix_for()' );
}
if ( method_exists( Porto::class, 'kit_block' ) ) {
	$old = "a{}\n" . Porto::LEGACY_CSS_BEGIN . "\n.x{}\n" . Porto::LEGACY_CSS_END . "\nb{}";
	$at  = Porto::kit_block( $old );
	check( is_array( $at ) && "a{}\n\nb{}" === substr( $old, 0, $at[0] ) . substr( $old, $at[1] ), 'el bloque del kit con las marcas de antes se reconoce y se quita' );
	$new = Porto::CSS_BEGIN . "\n.x{}\n" . Porto::CSS_END;
	check( array( 0, strlen( $new ) ) === Porto::kit_block( $new ) && null === Porto::kit_block( 'a{}' ), 'el de ahora también; sin bloque, null' );
} else {
	check( false, 'existe kit_block()' );
}

echo $fails ? "FALLA: $fails de " . ( $ok + $fails ) . "\n" : "OK: $ok comprobaciones\n";
exit( $fails ? 1 : 0 );
