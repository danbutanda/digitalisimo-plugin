<?php
namespace {
	require_once __DIR__ . '/fixtures/php74.php'; // PHP 7.4: polyfills de WordPress y reflexión abierta.
}
namespace {
	define( 'ABSPATH', __DIR__ );
	function wp_json_encode( $v ) { return json_encode( $v ); }
	function get_term( $id ) { return (object) array( 'term_id' => $id, 'term_taxonomy_id' => $id * 11 ); }
	function absint( $v ) { return abs( (int) $v ); }
	function wp_strip_all_tags( $text ) { return strip_tags( (string) $text ); }
	function get_bloginfo( $what ) { return 'Mi sitio'; }
	function esc_html( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8', false ); }
	function esc_attr( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8', false ); }
	function esc_url( $v ) { return (string) $v; }
	function wp_kses_post( $v ) { return strip_tags( (string) $v, '<p><a><strong><em>' ); }
	function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $v ) ); }
	function get_option( $k, $d = false ) { return 'element_pack_api_settings' === $k ? array( 'contact_form_email' => 'ventas@example.com', 'mailchimp_api_key' => 'abc-us1', 'mailchimp_list_id' => 'L1' ) : $d; }
	function is_email( $v ) { return false !== strpos( (string) $v, '@' ); }
	function check_adapter( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( $message ); } }

	$base = __DIR__ . '/../digitalisimo-migration/legacy/';
	require $base . 'class-translator.php';
	require $base . 'class-migration.php';
	use Digitalisimo\Elements\Legacy\Translator;
	use Digitalisimo\Elements\Legacy\Migration;

	// Todos los mapas cargan, apuntan a un widget propio o de Elementor Pro y sus estilos ya no nombran clases de Element Pack.
	$ids = Translator::ids();
	check_adapter( in_array( 'bdt-accordion', $ids, true ) && ! preg_grep( '/\.styles$/', $ids ), 'Los mapas deben listarse sin los archivos de estilos.' );
	foreach ( $ids as $id ) {
		$map = Translator::map( $id );
		check_adapter( is_array( $map ) && preg_match( '/^[a-z][a-z0-9_-]*$/', (string) $map['target'] ) && 0 !== strpos( (string) $map['target'], 'bdt-' ), 'Mapa inválido: ' . $id );
		foreach ( Translator::styles( $id ) as $control ) {
			$css = wp_json_encode_stub( $control );
			check_adapter( ! empty( $control['name'] ) && false === strpos( $css, '.bdt-' ), 'Estilo con clase de Element Pack en ' . $id . ': ' . $control['name'] );
			check_adapter( isset( $control['group'] ) ? 0 === strpos( $control['selector'], '{{WRAPPER}}' ) : ! empty( $control['selectors'] ), 'Estilo sin selector en ' . $id );
		}
	}
	function wp_json_encode_stub( $value ) { return json_encode( $value ); }
	// Cada mapa tiene su clase adaptadora en Adapters::CLASSES y cada clase su mapa.
	$adapters = file_get_contents( $base . 'class-adapters.php' );
	preg_match_all( "/^\t\t'([a-z0-9-]+)' => (\w+)::class,$/m", $adapters, $registered );
	check_adapter( array() === array_diff( $ids, $registered[1] ) && array() === array_diff( $registered[1], $ids ), 'Mapas y clases adaptadoras deben coincidir: ' . implode( ', ', array_merge( array_diff( $ids, $registered[1] ), array_diff( $registered[1], $ids ) ) ) );
	foreach ( $registered[2] as $class ) {
		check_adapter( 1 === preg_match( '/final class ' . $class . ' extends /', $adapters ), 'Falta declarar ' . $class );
	}
	check_adapter( null === Translator::map( '../class-translator' ) && null === Translator::map( 'bdt-no-existe' ), 'Sólo se cargan mapas por ID válido.' );

	// Defaults de Element Pack: Elementor no guarda lo que coincide con ellos.
	$empty = Translator::translate( 'bdt-accordion', array() );
	check_adapter( 3 === count( $empty['tabs'] ) && 'Accordion #1' === $empty['tabs'][0]['tab_title'] && 'custom' === $empty['tabs'][0]['source'], 'Sin filas guardadas deben usarse las tres de Element Pack.' );
	check_adapter( 0 === $empty['active_item'] && 'span' === $empty['title_html_tag'] && 'fas fa-plus' === $empty['accordion_icon']['value'], 'Los defaults de Element Pack deben traducirse a valores propios.' );
	check_adapter( 'bdt-accordion' === $empty[ Translator::MARKER ] && ! isset( $empty['collapsible'], $empty['view'] ), 'Se marca la traducción y se descartan opciones sin equivalente.' );

	$custom = Translator::translate( 'bdt-accordion', array(
		'tabs'                    => array( array( '_id' => 'x', 'tab_title' => 'Uno' ) ),
		'active_item'             => '2',
		'always_active_all_items' => 'yes',
		'title_html_tag'          => 'h1',
		'_margin'                 => array( 'top' => '10' ),
		'title_color'             => '#123456',
	) );
	check_adapter( 2 === $custom['active_item'] && 'yes' === $custom['open_all_initially'] && ! isset( $custom['always_active_all_items'] ) && 'h2' === $custom['title_html_tag'], 'Renombres y valores deben aplicarse.' );
	check_adapter( 'Accordion Content' === $custom['tabs'][0]['tab_content'] && 'x' === $custom['tabs'][0]['_id'], 'Las filas completan defaults y conservan su ID.' );
	check_adapter( array( 'top' => '10' ) === $custom['_margin'] && '#123456' === $custom['title_color'], 'Ajustes comunes y de estilo pasan sin cambios.' );
	check_adapter( $custom === Translator::translate( 'bdt-accordion', $custom ), 'Un documento ya traducido no se vuelve a traducir.' );

	// Variantes responsivas, dinámicas y limpieza de HTML.
	$heading = Translator::translate( 'bdt-animated-heading', array(
		'pre_heading'        => 'Hola <b>soy</b>',
		'pre_heading_mobile' => 'x',
		'animated_heading'   => 'uno, dos ,tres,',
		'__dynamic__'        => array( 'post_heading' => '[elementor-tag id="1"]' ),
	) );
	check_adapter( 'Hola soy' === $heading['before_text'] && 'x' === $heading['before_text_mobile'] && ! isset( $heading['pre_heading'] ), 'Renombrar debe incluir variantes responsivas y quitar HTML.' );
	check_adapter( "uno\ndos\ntres" === $heading['animated_text'] && 'yes' === $heading['rotate'] && 2500 === $heading['interval'], 'Las palabras separadas por coma deben alternarse.' );
	check_adapter( isset( $heading['__dynamic__']['after_text'] ) && ! isset( $heading['__dynamic__']['post_heading'] ), 'Las etiquetas dinámicas siguen al ajuste renombrado.' );
	$split = Translator::translate( 'bdt-animated-heading', array( 'heading_layout' => 'split_text', 'animated_heading' => 'una, frase' ) );
	check_adapter( 'una, frase' === $split['animated_text'] && '' === $split['rotate'], 'El texto partido es una sola frase.' );

	$divider = Translator::translate( 'bdt-advanced-divider', array( 'advanced_divider_select' => 'line-star', 'divider_line_align' => 'left', 'max_width' => array( 'size' => 200 ) ) );
	check_adapter( 'star' === $divider['divider_type'] && 'left' === $divider['divider_align'] && 200 === $divider['divider_width']['size'], 'El separador usa la forma propia equivalente.' );
	$asset = Translator::translate( 'bdt-advanced-divider', array( 'advanced_divider_type' => 'choose', 'advanced_divider_choose' => array( 'url' => 'https://s.test/wp-content/plugins/bdthemes-element-pack/assets/images/divider/heart.svg' ) ) );
	$media = Translator::translate( 'bdt-advanced-divider', array( 'advanced_divider_type' => 'choose', 'advanced_divider_choose' => array( 'id' => 9, 'url' => 'https://s.test/wp-content/uploads/linea.svg' ) ) );
	check_adapter( 'line' === $asset['divider_type'] && 'image' === $media['divider_type'] && 9 === $media['divider_image']['id'], 'Sólo se conservan imágenes propias del sitio, no recursos de Element Pack.' );

	// Defaults de valor múltiple: las partes no guardadas toman el default, como en Elementor.
	$grid = Translator::translate( 'bdt-brand-grid', array( 'show_website_link' => 'yes', 'brand_items' => array( array( 'link' => array( 'url' => 'https://a.test/' ) ) ) ) );
	check_adapter( 'https://a.test/' === $grid['brand_items'][0]['link']['url'] && true === $grid['brand_items'][0]['link']['is_external'] && 'hover-item' === $grid['brand_event'] && 'medium' === $grid['image_size'], 'Los enlaces conservan externo y nofollow de Element Pack.' );
	$hidden = Translator::translate( 'bdt-brand-carousel', array( 'show_website_link' => '', 'navigation' => 'dots', 'brand_items' => array( array( 'link' => array( 'url' => 'https://a.test/' ) ) ) ) );
	check_adapter( ! isset( $hidden['brand_items'][0]['link'] ) && 'arrows' === $hidden['navigation'], 'Sin enlace visible en Element Pack, la marca no se enlaza; la navegación pasa a flechas.' );
	$crumbs = Translator::translate( 'bdt-breadcrumbs', array( 'breadcrumbs_separator' => '»' ) );
	check_adapter( 'custom' === $crumbs['separator'] && '»' === $crumbs['separator_custom'] && 'Mi sitio' === $crumbs['home_text'] && false !== strpos( $crumbs['__dynamic__']['home_text'], 'site-title' ) && 'yes' === $crumbs['show_home_only'], 'Breadcrumbs conserva separador libre y nombre dinámico del sitio.' );
	$dual = Translator::translate( 'bdt-dual-button', array( 'dual_button_size' => 'xl', 'button_a_onclick' => 'yes', 'button_a_onclick_event' => 'alert(1)', 'button_b_select_icon' => array( 'value' => 'fas fa-x' ) ) );
	check_adapter( 'large' === $dual['size'] && ! isset( $dual['button_a_onclick_event'] ) && 'fas fa-x' === $dual['button_b_icon']['value'] && 'Click Me' === $dual['button_a_text'], 'Dual Button traduce tamaño e iconos y descarta JavaScript libre.' );
	$button = Translator::translate( 'bdt-advanced-button', array() );
	check_adapter( 'solid' === $button['button_border_style'] && '#666' === $button['button_border_color'] && 'left' === $button['align'], 'Advanced Button repite el borde por defecto de Element Pack.' );

	$switch = Translator::translate( 'bdt-content-switcher', array( 'switcher_items' => array(
		array( 'title' => 'Mes', 'content_type' => 'price_card', 'price' => '99', 'period' => 'al mes', 'button_text' => 'Comprar', 'link' => array( 'url' => 'https://a.test/' ) ),
		array( 'title' => 'Año', 'content_type' => 'template', 'saved_templates' => '42' ),
		array( 'title' => 'Otro', 'content_type' => 'content' ),
	) ) );
	check_adapter( 2 === count( $switch['switcher_items'] ) && false !== strpos( $switch['switcher_items'][0]['content'], '<strong>$99</strong>' ) && false !== strpos( $switch['switcher_items'][0]['content'], 'href="https://a.test/"' ) && '42' === $switch['switcher_items'][1]['template_id'], 'Content Switcher traduce precio y plantilla y respeta las dos opciones del interruptor.' );
	$gallery = Translator::translate( 'bdt-custom-gallery', array( 'gallery' => array( array( 'gallery_image' => array( 'url' => 'https://a.test/f.jpg' ), 'image_link_type' => 'youtube', 'image_link_youtube' => array( 'url' => 'https://youtu.be/x' ) ) ) ) );
	check_adapter( isset( $gallery['gallery_items'][0] ) && ! isset( $gallery['gallery'] ) && 'https://youtu.be/x' === $gallery['gallery_items'][0]['image_link']['url'] && ! isset( $gallery['gallery_items'][0]['image_link_type'] ), 'La galería usa el repetidor propio y el destino elegido como enlace.' );
	$creative = Translator::translate( 'bdt-creative-button', array( 'button_style' => 'aura', 'alignment' => 'right' ) );
	check_adapter( 'glow' === $creative['effect'] && 'right' === $creative['align'] && 'Read More' === $creative['text'], 'Creative Button usa el efecto propio más parecido.' );
	$device = Translator::translate( 'bdt-device-slider', array( 'device_type' => 'macbookpro', 'slides' => array( array( 'title' => 'A', 'background' => 'image', 'image' => array( 'url' => 'x.png' ), 'title_link' => array( 'url' => 'https://a.test/' ) ), array( 'title' => 'B' ) ) ) );
	check_adapter( 'laptop' === $device['device_type'] && 'https://a.test/' === $device['slides'][0]['link']['url'] && ! isset( $device['slides'][1]['image'] ), 'Device Slider traduce marco y enlace; la imagen sólo queda en diapositivas de imagen.' );
	check_adapter( 'color' === $device['slides'][1]['background'] && '#14ABF4' === $device['slides'][1]['color'] && ! isset( $device['slides'][0]['color'] ), 'Device Slider conserva las diapositivas de color con el color por defecto de Element Pack.' );
	$media = Translator::translate( 'bdt-device-slider', array( 'slides' => array( array( 'background' => 'video', 'video_link' => 'https://v.test/a.mp4' ), array( 'background' => 'youtube', 'youtube_link' => 'https://youtu.be/abcdefghijk' ), array( 'background' => 'youtube' ) ) ) );
	check_adapter( 'https://v.test/a.mp4' === $media['slides'][0]['video']['url'] && 'https://youtu.be/abcdefghijk' === $media['slides'][1]['youtube_url'] && ! isset( $media['slides'][0]['video_link'], $media['slides'][1]['youtube_link'] ), 'Device Slider conserva vídeos MP4 y de YouTube.' );
	// Rotación, color del aparato y navegación de Element Pack pasan a los ajustes propios; sin ellos no se escribe nada.
	$turned = Translator::translate( 'bdt-device-slider', array( 'device_type' => 'iphonex', 'rotation_state' => 'yes', 'device_color_1' => '#C0C0C0', 'navigation' => 'arrows_dots' ) );
	check_adapter( 'mobile' === $turned['device_type'] && 'landscape' === $turned['orientation'] && '#C0C0C0' === $turned['frame_color'] && 'arrows_dots' === $turned['navigation'], 'Device Slider conserva la rotación horizontal, el color del aparato y flechas con puntos.' );
	$plain = Translator::translate( 'bdt-device-slider', array( 'device_type' => 'imac', 'rotation_state' => 'yes', 'navigation' => 'dots' ) );
	check_adapter( 'portrait' === Translator::translate( 'bdt-device-slider', array( 'device_type' => 'tablet' ) )['orientation'] && ! isset( Translator::translate( 'bdt-device-slider', array( 'device_type' => 'iphonex' ) )['orientation'] ), 'La tableta de Element Pack sin rotación se ve vertical, como allí; el celular usa la orientación automática.' );
	check_adapter( 'desktop' === $plain['device_type'] && ! isset( $plain['orientation'], $plain['frame_color'] ) && 'dots' === $plain['navigation'] && 'arrows' === Translator::translate( 'bdt-device-slider', array( 'navigation' => 'otro' ) )['navigation'], 'El iMac es el monitor (sin rotación), los puntos se conservan y un valor desconocido usa flechas.' );
	// El vídeo de ejemplo del plugin anterior no se escribe: sin enlace guardado, la diapositiva queda sin vídeo.
	check_adapter( '' === $media['slides'][2]['youtube_url'], 'Device Slider no escribe el vídeo de ejemplo del plugin anterior.' );
	$comparison = Translator::translate( 'bdt-comparison-list', array() );
	check_adapter( 'Feature list' === $comparison['comparison_list_title'] && 'Pro' === $comparison['comparison_header_list'][1]['header_title'] && '1|1' === $comparison['comparison_list'][2]['feature_ability'], 'Comparison List usa las filas por defecto de Element Pack.' );

	$card = Translator::translate( 'bdt-fancy-card', array( 'readmore' => '', 'global_link' => 'yes', 'global_link_url' => array( 'url' => 'https://a.test/' ), 'badge_text' => 'X' ) );
	check_adapter( '' === $card['button_text'] && 'https://a.test/' === $card['link']['url'] && '' === $card['badge_text'] && 'Laugh' === $card['title_text'] && ! isset( $card['readmore_link'] ), 'Fancy Card usa el enlace global sin botón y oculta el distintivo apagado.' );
	$icons = Translator::translate( 'bdt-fancy-icons', array() );
	$own   = Translator::translate( 'bdt-fancy-icons', array( 'background_image' => array( 'url' => 'https://a.test/fondo.jpg' ), 'background_attachment' => 'inherit' ) );
	check_adapter( ! isset( $icons['background_image'] ) && 'https://a.test/fondo.jpg' === $own['background_image']['url'] && '' === $own['background_attachment'], 'Fancy Icons conserva sólo un fondo elegido por el usuario.' );
	$slider = Translator::translate( 'bdt-fancy-slider', array( 'show_description' => '', 'slides' => array( array( 'title' => 'A', 'description' => 'B' ) ) ) );
	check_adapter( ! isset( $slider['slides'][0]['description'] ) && 'A' === $slider['slides'][0]['title'] && 'full' === $slider['image_size'], 'Fancy Slider respeta los interruptores de cada parte.' );
	$tabs = Translator::translate( 'bdt-fancy-tabs', array( 'show_button' => '' ) );
	check_adapter( '' === $tabs['tabs'][0]['tabs_button'] && 'Fancy Tabs Item One' === $tabs['tabs'][0]['tab_title'] && ! isset( $tabs['show_button'] ), 'Fancy Tabs usa sus filas por defecto y oculta botones apagados.' );
	$box = Translator::translate( 'bdt-featured-box', array( '_skin' => 'split' ) );
	check_adapter( 'split' === $box['layout'] && 'Featured Box Title' === $box['title_text'] && 'overlay' === Translator::translate( 'bdt-featured-box', array() )['layout'], 'Featured Box traduce su diseño.' );

	$notice = Translator::translate( 'bdt-notification', array( 'notification_timeout' => array( 'size' => 8000 ), 'notification_position' => 'top-center', 'ex_system' => 'yes' ) );
	check_adapter( 8000 === $notice['notification_timeout'] && 'top-right' === $notice['notification_position'] && ! isset( $notice['ex_system'] ), 'Notification convierte tiempos y posiciones.' );
	$qr = Translator::translate( 'bdt-qrcode', array( 'text' => 'https://ana.test/', 'label_type' => 'none', 'size' => array( 'size' => 320 ), 'fill' => '#123456' ) );
	check_adapter( 'https://ana.test/' === $qr['text'] && '' === $qr['site_link'] && '' === $qr['label'] && 320 === $qr['size'] && '#123456' === $qr['foreground'], 'QR Code conserva el texto codificado, tamaño y color.' );
	// La dirección y la etiqueta de ejemplo eran del proveedor del plugin anterior: sin texto guardado no se codifica nada.
	$qr = Translator::translate( 'bdt-qrcode', array() );
	check_adapter( '' === $qr['text'] && '' === $qr['label'], 'QR Code no codifica la dirección de ejemplo del plugin anterior.' );
	$grid = Translator::translate( 'bdt-product-grid', array( 'show_price' => '', 'readmore_text' => 'Comprar' ) );
	check_adapter( ! isset( $grid['product_items'][0]['price'] ) && 'Comprar' === $grid['product_items'][0]['button_text'] && 10678 === $grid['product_items'][0]['rating_count'] && 'Pizza' === $grid['product_items'][0]['title'], 'Product Grid aplica los interruptores y la valoración.' );
	$logos = Translator::translate( 'bdt-logo-grid', array() );
	check_adapter( 8 === count( $logos['logo_list'] ) && 'Brand Name' === $logos['logo_list'][0]['name'], 'Logo Grid repite sus ocho logotipos de ejemplo.' );
	check_adapter( '' === Translator::translate( 'bdt-google-reviews', array() )['heading'], 'Google Reviews no añade un encabezado que Element Pack no mostraba.' );

	$html = Translator::translate( 'bdt-table', array() );
	check_adapter( 'manual' === $html['source'] && 0 === strpos( $html['content'], "Name,Age,Phone\nTom,5,010281065" ) && 'comma' === $html['delimiter'], 'La tabla HTML por defecto pasa a CSV.' );
	check_adapter( 'yes' === $html['table_search'] && 'yes' === $html['table_sort'] && 'yes' === $html['table_paginate'] && 'yes' === $html['table_info'] && 10 === $html['table_page_size'] && ! isset( $html['use_data_table'], $html['show_searching'] ), 'DataTables pasa a la interacción propia con 10 filas por página.' );
	$plain = Translator::translate( 'bdt-table', array( 'use_data_table' => '', 'show_info' => 'yes' ) );
	check_adapter( '' === $plain['table_search'] && '' === $plain['table_info'], 'Sin DataTables la tabla no tiene interacción.' );
	check_adapter( '' === Translator::translate( 'bdt-table', array( 'show_pagination' => '' ) )['table_paginate'], 'Cada opción de DataTables se respeta por separado.' );
	$static = Translator::translate( 'bdt-table', array( 'source' => 'static', 'static_columns_data' => array( array( 'static_column_name' => 'Plan' ), array( 'static_column_name' => 'Precio, IVA' ) ), 'static_rows_data' => array( array( 'static_row_column_type' => 'row' ), array( 'static_row_column_type' => 'column', 'static_cell_name' => 'Pro' ), array( 'static_row_column_type' => 'column', 'static_cell_name' => '99' ) ) ) );
	check_adapter( "Plan,\"Precio, IVA\"\nPro,99" === $static['content'] && ! isset( $static['static_rows_data'] ), 'Las filas escritas en Element Pack pasan a CSV con comillas cuando hace falta.' );
	$cloud = Translator::translate( 'bdt-tags-cloud', array( 'data_source' => 'static', 'static_open_new_window' => 'yes' ) );
	check_adapter( 'static' === $cloud['source'] && 'Design' === $cloud['static_tags'][0]['tag_text'] && 8 === $cloud['static_tags'][0]['tag_weight'] && 'on' === $cloud['static_tags'][0]['tag_link']['is_external'], 'Tags Cloud conserva sus etiquetas escritas, pesos y ventana nueva.' );
	check_adapter( 'post_tag' === Translator::translate( 'bdt-tags-cloud', array() )['taxonomy'], 'Las etiquetas dinámicas usan la taxonomía de etiquetas.' );
	$count = Translator::translate( 'bdt-total-count', array( 'fake_count' => 50, 'custom_post_type' => 'page' ) );
	check_adapter( 'comment' === $count['source'] && 'page' === $count['post_type'] && 50 === $count['extra_count'] && 'Total Count' === $count['label'], 'Total Count conserva tipo, etiqueta y cantidad añadida.' );
	$video = Translator::translate( 'bdt-video-player', array( 'source' => 'https://a.test/v.mp4', 'title_hide' => 'yes' ) );
	check_adapter( 'url' === $video['source'] && 'https://a.test/v.mp4' === $video['video_url'] && '' === $video['title'], 'Video Player usa la dirección guardada como URL externa.' );

	$switcher = Translator::translate( 'bdt-switcher', array( 'source_b' => 'elementor', 'template_id_b' => '12', 'default_active' => 'b' ) );
	check_adapter( 'Switch A' === $switcher['switcher_items'][0]['title'] && 'Switch Content A' === $switcher['switcher_items'][0]['content'] && 'template' === $switcher['switcher_items'][1]['content_type'] && '12' === $switcher['switcher_items'][1]['template_id'] && 'yes' === $switcher['switcher_items'][1]['switcher_active'], 'Switcher pasa sus dos opciones al alternador.' );
	$tabs2 = Translator::translate( 'bdt-tabs', array( 'active_item' => 2, 'tabs' => array( array( 'tab_title' => 'A' ), array( 'tab_title' => 'B', 'source' => 'link_section', 'source_link_section' => 'precios' ) ) ) );
	check_adapter( 'link_section' === $tabs2['switcher_items'][1]['content_type'] && 'precios' === $tabs2['switcher_items'][1]['link_target'] && 'yes' === $tabs2['switcher_items'][1]['switcher_active'] && 'Tab Content' === $tabs2['switcher_items'][0]['content'], 'Tabs conserva secciones enlazadas y pestaña activa.' );
	$lottie = Translator::translate( 'bdt-lottie-image', array( 'lottie_json_path' => 'https://a.test/a.json', 'play_action' => 'click', 'caption_source' => 'custom_caption', 'caption' => 'C' ) );
	check_adapter( 'external_url' === $lottie['source'] && 'https://a.test/a.json' === $lottie['source_external_url']['url'] && 'on_click' === $lottie['trigger'] && 'custom' === $lottie['caption_source'], 'Lottie Image usa el widget Lottie con la misma animación.' );
	$share = Translator::translate( 'bdt-social-share', array() );
	check_adapter( 'x-twitter' === $share['share_buttons'][2]['button'] && 'flat' === $share['skin'] && 'official' === $share['color_source'], 'Social Share conserva redes, estilo y colores.' );
	$table = Translator::translate( 'bdt-price-table', array() );
	check_adapter( 'fas fa-check' === $table['features_list'][0]['selected_item_icon']['value'] && 'Service Name' === $table['heading'] && ! isset( $table['layout'] ), 'Price Table traduce sus características.' );
	$toc = Translator::translate( 'bdt-table-of-content', array( 'selectors' => array( 'h2', 'h3', 'div' ) ) );
	check_adapter( array( 'h2', 'h3' ) === $toc['headings_by_tags'] && ! isset( $toc['layout'] ), 'La tabla de contenidos conserva los niveles de encabezado.' );
	$card = Translator::translate( 'bdt-profile-card', array( 'profile_name' => 'Ana' ) );
	check_adapter( 'custom' === $card['source'] && 'Ana' === $card['author_name'] && 'Follow' === $card['link_text'] && ! isset( $card['profile_posts'] ), 'Profile Card pasa a un cuadro de autor propio.' );
	check_adapter( '@adamsmith' === $card['digitalisimo_author_username'] && 'yes' === $card['digitalisimo_author_show_username'] && 'Pro' === $card['digitalisimo_author_badge'] && 3 === count( $card['digitalisimo_author_stats'] ) && '423' === $card['digitalisimo_author_stats'][1]['stat_value'] && 'Followers' === $card['digitalisimo_author_stats'][1]['stat_label'], 'Profile Card conserva usuario, distintivo y cifras.' );
	// Los perfiles de ejemplo enlazaban las redes del proveedor del plugin anterior: no se trasladan.
	check_adapter( array() === $card['digitalisimo_author_social'] && 3 === count( $card['digitalisimo_author_menu'] ) && 'Billing' === $card['digitalisimo_author_menu'][0]['menu_label'] && ! isset( $card['custom_navs'], $card['social_link_list'] ), 'Profile Card conserva su menú y no traslada las redes de ejemplo.' );
	$blog = Translator::translate( 'bdt-profile-card', array( 'profile' => 'blog', 'blog_user_id' => '7', 'show_badge' => '', 'show_user_menu' => '' ) );
	check_adapter( 'custom' === $blog['source'] && '7' === $blog['digitalisimo_author_user'] && '' === $blog['digitalisimo_author_username'] && 'posts' === $blog['digitalisimo_author_stats'][0]['stat_source'] && 'comments' === $blog['digitalisimo_author_stats'][1]['stat_source'] && '' === $blog['digitalisimo_author_badge'] && array() === $blog['digitalisimo_author_menu'], 'El perfil «blog» muestra al usuario elegido con sus cifras al día.' );

	// Menús: «child_start/child_end» pasan a niveles y Navbar conserva alineación y colores por posición.
	$vm = Translator::translate( 'bdt-vertical-menu', array() );
	check_adapter( 'static' === $vm['source'] && 'yes' === $vm['parent_toggles'] && 'collapse' === $vm['mode'] && array( '0', '0', '1', '1', '2', '2', '2', '1', '0' ) === array_column( $vm['items'], 'item_level' ) && array( 'url' => '#' ) === $vm['items'][0]['item_link'], 'Las filas de ejemplo de Vertical Menu deben anidarse por nivel con su enlace «#».' );
	$vm = Translator::translate( 'bdt-vertical-menu', array( 'dynamic_menu' => 'yes', 'navbar' => 'principal', 'submenu_type' => 'inner' ) );
	check_adapter( 'menu' === $vm['source'] && 'principal' === $vm['menu'] && '' === $vm['parent_toggles'] && ! isset( $vm['navbar'], $vm['menus'] ), 'El menú de WordPress y el padre con enlace deben conservarse.' );
	$slinky = Translator::translate( 'bdt-slinky-vertical-menu', array() );
	check_adapter( 'drill' === $slinky['mode'] && '' === $slinky['parent_toggles'], 'Slinky abre cada submenú en su panel y conserva el enlace del padre.' );
	$nav = Translator::translate( 'bdt-navbar', array( 'navbar' => 'principal', 'align' => 'center', 'align_mobile' => 'flex-end', 'individuL_menu_style' => 'yes', 'custom_css' => 'selector{gap:0}', 'repeater_field' => array( array( 'menu_number' => 2, 'menu_color' => '#ff0000', 'menu_hover_background' => 'red;}body{x' ) ) ) );
	check_adapter( 'principal' === $nav['menu'] && 'center' === $nav['align_items'] && 'end' === $nav['align_items_mobile'] && 'none' === $nav['dropdown'] && 'none' === $nav['pointer'] && '' === $nav['submenu_icon']['value'], 'Navbar debe pasar a un menú horizontal sin hamburguesa ni flecha.' );
	check_adapter( "selector{gap:0}\nselector .elementor-nav-menu--main > .elementor-nav-menu > li:nth-child(2) > .elementor-item{color:#ff0000;}" === $nav['custom_css'] && ! isset( $nav['repeater_field'] ), 'Los colores por posición pasan al CSS del elemento y sólo con valores de color válidos.' );
	$plain = Translator::translate( 'bdt-navbar', array( 'menu_parent_arrow' => 'yes' ) );
	check_adapter( '' === $plain['menu'] && ! isset( $plain['custom_css'], $plain['submenu_icon'] ), 'Sin estilo individual no se añade CSS y la flecha queda la del menú.' );

	// Slider: filas a diapositivas de PRO Elements; una plantilla obliga a seguir en el adaptador.
	$slider = Translator::translate( 'bdt-slider', array( 'origin' => 'bottom-left', 'align' => 'right', 'navigation' => 'arrows-fraction', 'show_button' => 'yes', 'button_text' => 'Ver <b>más</b>', 'tabs' => array(
		array( '_id' => 'a', 'tab_title' => 'Uno', 'tab_link' => array( 'url' => 'https://s.test/uno' ) ),
		array( '_id' => 'b', 'source' => 'elementor', 'template_id' => '12' ),
	) ) );
	check_adapter( 'bottom' === $slider['slides_vertical_position'] && 'left' === $slider['slides_horizontal_position'] && 'end' === $slider['slides_text_align'] && 'arrows' === $slider['navigation'] && 'yes' === $slider['infinite'], 'Posición, alineación, navegación y bucle deben traducirse.' );
	check_adapter( 'Uno' === $slider['slides'][0]['heading'] && 'Ver &lt;b&gt;más&lt;/b&gt;' === $slider['slides'][0]['button_text'] && 'button' === $slider['slides'][0]['link_click'] && 'Slide Content' === $slider['slides'][0]['description'], 'Cada fila conserva título, contenido y botón global con su enlace.' );
	check_adapter( 12 === $slider['slides'][1]['digitalisimo_template_id'] && 'yes' === $slider['digitalisimo_legacy_templates'] && ! isset( $slider['tabs'] ), 'Una diapositiva de plantilla queda marcada para el render del adaptador.' );
	$plain = Translator::translate( 'bdt-slider', array( 'show_button' => '' ) );
	check_adapter( 4 === count( $plain['slides'] ) && '' === $plain['slides'][0]['button_text'] && ! isset( $plain['digitalisimo_legacy_templates'] ) && 600 === $plain['slides_height']['size'], 'Sin botón no hay enlace visible y la altura de Element Pack se conserva.' );

	// Entradas: la consulta de Element Pack pasa a los campos `posts_*` y la presentación a la piel «classic».
	$query = Translator::posts_query( array( 'posts_source' => 'manual_selection', 'posts_selected_ids' => array( '7' ), 'posts_include_by' => array( 'terms' ), 'posts_include_term_ids' => array( '5' ), 'posts_orderby' => 'title', 'posts_order' => 'ASC', 'query_id' => 'q', 'posts_only_with_featured_image' => 'yes' ) );
	check_adapter( 'by_id' === $query['posts_post_type'] && array( '7' ) === $query['posts_posts_ids'] && array( 'terms' ) === $query['posts_include'] && array( '55' ) === $query['posts_include_term_ids'] && 'post_title' === $query['posts_orderby'] && 'asc' === $query['posts_order'] && 'q' === $query['posts_query_id'] && ! isset( $query['posts_source'], $query['posts_only_with_featured_image'] ), 'La consulta debe usar los nombres y valores de PRO Elements, con términos por term_taxonomy_id.' );
	$grid = Translator::translate( 'bdt-post-grid', array( '_skin' => 'bdt-carmie', 'carmie_item_limit' => array( 'size' => 3 ), 'show_comments' => '', 'show_tags' => 'yes', 'show_pagination' => 'yes', 'columns_mobile' => '2' ) );
	check_adapter( 'classic' === $grid['_skin'] && 3 === $grid['classic_posts_per_page'] && array( 'author', 'date' ) === $grid['classic_meta_data'] && array( 'category', 'post_tag' ) === $grid['digitalisimo_post_terms'] && 'Tags:' === $grid['digitalisimo_tags_label'] && 'numbers' === $grid['pagination_type'] && '2' === $grid['classic_columns_mobile'] && 'post' === $grid['posts_post_type'], 'Post Grid debe pasar límite de su piel, metadatos, términos, paginación y columnas.' );
	check_adapter( ! isset( $grid['carmie_item_limit'], $grid['show_tags'], $grid['columns'] ) && array( 'category' ) === Translator::translate( 'bdt-post-grid', array() )['digitalisimo_post_terms'], 'Las etiquetas sólo se muestran si se activaron: su default estaba comentado en Element Pack.' );
	$list = Translator::translate( 'bdt-post-list', array() );
	check_adapter( '1' === $list['classic_columns'] && 'left' === $list['classic_thumbnail'] && array( 'date' ) === $list['classic_meta_data'] && 6 === $list['classic_posts_per_page'], 'Post List vertical pone la miniatura a un lado en una columna.' );
	$single = Translator::translate( 'bdt-single-post', array( 'post_list' => '42' ) );
	check_adapter( 'by_id' === $single['posts_post_type'] && array( '42' ) === $single['posts_posts_ids'] && 1 === $single['classic_posts_per_page'] && array( '0' ) === Translator::translate( 'bdt-single-post', array() )['posts_posts_ids'], 'Single Post consulta sólo la entrada elegida, o ninguna.' );

	// Offcanvas: botón o selector externo, plantilla o barra lateral y comportamiento del panel.
	$oc = Translator::translate( 'bdt-offcanvas', array( 'layout' => 'custom', 'offcanvas_custom_id' => '.abrir', 'source' => 'elementor', 'template_id' => '8', 'offcanvas_flip' => 'right', 'offcanvas_bg_close' => '', 'offcanvas_width' => array( 'unit' => 'px', 'size' => 400 ), 'button_align' => 'center' ) );
	check_adapter( 'selector' === $oc['trigger'] && '.abrir' === $oc['trigger_selector'] && 'template' === $oc['source'] && '8' === $oc['template_id'] && 'right' === $oc['side'] && '' === $oc['close_on_overlay'] && 'yes' === $oc['close_on_escape'] && 400 === $oc['panel_width']['size'] && 'center' === $oc['button_align'] && ! isset( $oc['offcanvas_width'], $oc['layout'] ), 'Offcanvas debe traducir apertura, contenido, lado, cierre y ancho.' );
	$oc = Translator::translate( 'bdt-offcanvas', array() );
	check_adapter( 'button' === $oc['trigger'] && 'sidebar' === $oc['source'] && '' === $oc['sidebar'] && '' === $oc['overlay'] && '' === $oc['content_before'] && 'Offcanvas' === $oc['button_text'] && 'fas fa-bars' === $oc['button_icon']['value'] && 'flex-start' === $oc['button_align'], 'Los defaults de Offcanvas muestran su botón sin oscurecer el fondo.' );

	// Widgets de integración: el mismo shortcode que armaba Element Pack, en el widget Shortcode de Elementor.
	$sc = static function ( $id, $settings ) { return Translator::translate( $id, $settings )['shortcode']; };
	check_adapter( '[contact-form-7 id="12"]' === $sc( 'bdt-contact-form-7', array( 'contact_form' => '12' ) ) && '' === $sc( 'bdt-contact-form-7', array() ), 'Contact Form 7 usa su id y sin formulario no muestra nada.' );
	check_adapter( '[wpforms id="3"]' === $sc( 'bdt-wp-forms', array( 'contact_form' => '3' ) ) && '[fluentform id="4"]' === $sc( 'bdt-fluent-forms', array( 'fluent_form' => '4' ) ) && '[ninja_form id="5"]' === $sc( 'bdt-ninja-form', array( 'ninja_form' => '5' ) ), 'Los formularios de terceros usan su etiqueta.' );
	check_adapter( '[give_totals ids="1 2" total_goal="100" message="Meta &amp; más" link="https://s.test/d" link_text="Donar" progress_bar="yes"]' === $sc( 'bdt-give-totals', array( 'forms' => array( '1', '2' ), 'total_goal' => '100', 'message' => 'Meta & más', 'link' => array( 'url' => 'https://s.test/d' ), 'link_text' => 'Donar', 'show_progress' => 'yes' ) ), 'Las listas se separan con espacios y los textos se escapan como en Element Pack.' );
	check_adapter( 0 === strpos( $sc( 'bdt-give-donor-wall', array( 'all_forms' => 'yes', 'show_comments' => 'yes' ) ), '[give_donor_wall form_id=""' ) && false !== strpos( $sc( 'bdt-give-donor-wall', array( 'all_forms' => 'yes', 'show_comments' => 'yes' ) ), 'show_comments="1" only_comments=""' ), 'Los lógicos pasan como «1» o vacío.' );
	check_adapter( '[campaigns orderby="post_date" order="DESC" number="10" button="donate"]' === $sc( 'bdt-charitable-campaigns', array( 'campaigns' => array( 'all' ), 'orderby' => 'post_date', 'order' => 'DESC', 'number' => '10', 'button' => 'donate' ) ) && false !== strpos( $sc( 'bdt-charitable-campaigns', array( 'campaigns' => array( '7', '9' ) ) ), 'id="7,9"' ), 'Charitable sólo filtra campañas si no se eligieron todas.' );
	check_adapter( '[download_history]' === $sc( 'bdt-easy-digital-download-history', array() ) && '[edd_register redirect="https://s.test/ok"]' === $sc( 'bdt-edd-register', array( 'form_register_redirect_url' => array( 'url' => 'https://s.test/ok' ) ) ), 'EDD usa sus shortcodes fijos o con redirección.' );
	check_adapter( '[weforms id="2" data-x="1"]' === $sc( 'bdt-we-form', array( 'we_form' => '2', 'custom_attributes' => "data-x|1\nonclick|x\nstyle|y\n9bad|z" ) ), 'weForms descarta atributos de evento, estilo y clase.' );
	check_adapter( '[gravityform id="8" title="true" description="false" ajax="true" tabindex="0"]' === $sc( 'bdt-gravity-form', array( 'gravity_form' => '8', 'title_hide' => 'yes', 'description_hide' => '', 'form_ajax' => 'yes' ) ), 'Gravity Forms usa los mismos argumentos que gravity_form().' );
	// Element Pack sólo registraba estos widgets con su plugin activo; sin él no se veía nada. El shortcode armado lleva
	// el ajuste opt-in del widget Shortcode que no pinta una etiqueta sin registrar (nunca como texto).
	$guard = static function ( $id, $settings ) { return Translator::translate( $id, $settings )[ Translator::SHORTCODE_GUARD ] ?? null; };
	foreach ( array( 'bdt-contact-form-7' => 'contact_form', 'bdt-fluent-forms' => 'fluent_form', 'bdt-formidable-forms' => 'formidable_form', 'bdt-forminator-forms' => 'forminator_form', 'bdt-ninja-form' => 'ninja_form', 'bdt-we-form' => 'we_form' ) as $form_id => $form_key ) {
		check_adapter( 'digitalisimo_shortcode_if_registered' === Translator::SHORTCODE_GUARD && 'yes' === $guard( $form_id, array( $form_key => '12' ) ) && '' !== $sc( $form_id, array( $form_key => '12' ) ), $form_id . ': con formulario elegido, el shortcode sólo se pinta si su plugin lo registra.' );
	}
	check_adapter( '' === $sc( 'bdt-contact-form-7', array() ) && null === $guard( 'bdt-contact-form-7', array() ), 'Sin shortcode no hay nada que vigilar.' );
	$shortcode_maps = 0;
	foreach ( Translator::ids() as $legacy_id ) {
		if ( 'shortcode' !== Translator::target( $legacy_id ) ) {
			continue;
		}
		++$shortcode_maps;
		$out = Translator::translate( $legacy_id, array() );
		check_adapter( ( '' !== trim( (string) ( $out['shortcode'] ?? '' ) ) ) === ( 'yes' === ( $out[ Translator::SHORTCODE_GUARD ] ?? '' ) ), $legacy_id . ': el ajuste acompaña a todo shortcode armado, y sólo a él.' );
	}
	check_adapter( $shortcode_maps >= 50, 'Todos los widgets de integración van al widget Shortcode con el ajuste: ' . $shortcode_maps );
	$foo = Translator::translate( 'fooevents-calendar', array( 'fooevents_calendar_list' => 'month', 'fooevents_calendar_startday' => '1', 'fooevents_calendar_num' => '5' ) );
	check_adapter( Translator::is_legacy_id( 'fooevents-calendar' ) && ! Translator::is_legacy_id( 'shortcode' ) && 0 === strpos( $foo['shortcode'], '[fooevents_calendar defaultView="month" firstDay="1" num="5"' ) && ! isset( $foo['fooevents_calendar_list'] ), 'El calendario de FooEvents también se traduce aunque su ID no lleve prefijo.' );

	check_adapter( '[bbp-single-topic id="15"]' === $sc( 'bdt-bbpress-single-topic', array( 'bbpress_topic_id' => '15' ) ) && '[bbp-topic-form forum_id="4"]' === $sc( 'bdt-bbpress-topic-form', array( 'bbpress_forum_id' => '4' ) ) && '[bbp-topic-form ]' === $sc( 'bdt-bbpress-topic-form', array() ) && '[bbp-stats]' === $sc( 'bdt-bbpress-stats', array() ), 'bbPress usa sus propios shortcodes.' );

	check_adapter( '[download id="5"]' === $sc( 'bdt-download-monitor', array( 'file_id' => '5' ) ) && '[download_cart]' === $sc( 'bdt-edd-cart', array() ) && '[woocommerce_cart ]' === $sc( 'bdt-wc-elements', array( 'element' => 'woocommerce_cart' ) ) && '[product_page id="9"]' === $sc( 'bdt-wc-elements', array( 'element' => 'product_page', 'product_id' => '9' ) ) && '' === $sc( 'bdt-wc-elements', array( 'element' => 'product_page' ) ), 'Descargas, EDD y páginas de WooCommerce usan sus shortcodes.' );
	$cal = Translator::translate( 'bdt-calendly', array( 'calendly_username' => 'https://calendly.com/equipo/', 'calendly_time' => '30min', 'text_color' => '#AbC', 'event_type_details' => 'yes' ) );
	check_adapter( false !== strpos( $cal['html'], 'data-url="https://calendly.com/equipo/30min?hide_event_type_details=1&#038;text_color=aabbcc"' ) || false !== strpos( $cal['html'], 'https://calendly.com/equipo/30min?hide_event_type_details=1' ), 'Calendly arma la misma URL que Element Pack.' );
	$ifr = Translator::translate( 'bdt-iframe', array( 'source' => array( 'url' => 'https://s.test/x' ), 'show_responsive_ratio' => 'yes', 'responsive_ratio_size' => array( 'width' => 4, 'height' => 3 ) ) );
	check_adapter( false !== strpos( $ifr['html'], 'src="https://s.test/x"' ) && false !== strpos( $ifr['html'], 'aspect-ratio:4/3' ) && false !== strpos( $ifr['html'], 'loading="lazy"' ) && ! isset( $ifr['source'] ), 'El iframe conserva URL, proporción y carga diferida.' );

	// Condiciones como Elementor: comparación estricta, listas, negación y subclaves.
	$act = Translator::active( array( 'a' => 'x', 'b' => '1', 'c' => '2', 'd' => array( 'url' => '' ), 'e' => '3' ), array( 'b' => array( 'a' => 'x' ), 'c' => array( 'a!' => 'x' ), 'd' => array( 'a' => array( 'y', 'x' ) ), 'e' => array( 'd[url]!' => '' ) ) );
	check_adapter( '1' === $act['b'] && null === $act['c'] && array( 'url' => '' ) === $act['d'] && null === $act['e'], 'Las condiciones deben evaluarse como en Elementor.' );
	check_adapter( false !== strpos( $sc( 'bdt-charitable-stat', array( 'campaign' => array( '3' ), 'display' => 'donors' ) ), 'goal=""' ) && false !== strpos( $sc( 'bdt-charitable-stat', array( 'campaign' => array( '3' ), 'display' => 'progress' ) ), 'goal="1000"' ), 'Un ajuste oculto por su condición llega vacío al shortcode, como en Element Pack.' );

	// Equivalentes de PRO Elements y Elementor.
	$cd = Translator::translate( 'bdt-countdown', array( 'loop_time' => 'yes', 'loop_hours' => '5', 'end_action_type' => 'url', 'end_redirect_link' => array( 'url' => 'https://s.test/fin' ) ) );
	check_adapter( 'evergreen' === $cd['countdown_type'] && 5 === $cd['evergreen_counter_hours'] && array( 'redirect' ) === $cd['expire_actions'] && 'https://s.test/fin' === $cd['expire_redirect_url']['url'] && ! isset( $cd['loop_time'] ), 'Countdown traduce bucle y acción final.' );
	$fb = Translator::translate( 'bdt-flip-box', array( 'front_title_text' => 'A', 'back_title_text' => 'B', 'flip_effect' => 'zoom-up' ) );
	check_adapter( 'A' === $fb['title_text_a'] && 'B' === $fb['title_text_b'] && 'zoom-in' === $fb['flip_effect'] && 'yes' === $fb['flip_3d'] && 'fas fa-star' !== '' , 'Flip Box renombra caras y efectos.' );
	$ct = Translator::translate( 'bdt-advanced-counter', array( 'content_number' => '5000', 'duration' => '1.5', 'use_grouping' => 'yes', 'counter_separator' => '.' ) );
	check_adapter( 5000.0 === $ct['ending_number'] && 1500 === $ct['duration'] && 'yes' === $ct['thousand_separator'] && '.' === $ct['thousand_separator_char'] && 'Cool Number' === $ct['title'], 'El contador usa milisegundos y el separador de miles.' );
	$pt = Translator::translate( 'bdt-post-title', array( 'bdt_post_link' => 'yes' ) );
	check_adapter( false !== strpos( $pt['__dynamic__']['title'], 'name="post-title"' ) && false !== strpos( $pt['__dynamic__']['link'], 'name="post-url"' ) && 'h2' === $pt['header_size'], 'El título de entrada fija sus etiquetas dinámicas.' );
	check_adapter( false !== strpos( Translator::translate( 'bdt-post-content', array( 'limit' => array( 'size' => 25 ) ) )['__dynamic__']['excerpt'], rawurlencode( '{"max_length":25}' ) ), 'El extracto conserva su número de palabras.' );

	$pf = Translator::translate( 'bdt-portfolio-gallery', array( 'columns' => '4', 'show_excerpt' => 'yes' ) );
	check_adapter( 'portfolio' === $pf['posts_post_type'] && 9 === $pf['classic_posts_per_page'] && '4' === $pf['classic_columns'] && 'yes' === $pf['classic_show_excerpt'] && 10 === $pf['classic_excerpt_length'] && ! isset( $pf['columns'] ), 'Portfolio consulta su tipo de contenido con la piel clásica.' );
	$pb = Translator::translate( 'bdt-post-block', array() );
	check_adapter( 5 === $pb['classic_posts_per_page'] && array( 'date' ) === $pb['classic_meta_data'] && array( 'category', 'post_tag' ) === $pb['digitalisimo_post_terms'], 'Post Block usa los campos de su entrada destacada.' );

	$md = Translator::translate( 'bdt-modal', array( 'layout' => 'splash', 'splash_after' => array( 'size' => 8 ), 'display_times' => '2', 'header' => 'Hola', 'content' => '<p>Texto</p>' ) );
	check_adapter( 'selector' === $md['trigger'] && '8' === $md['auto_open'] && 2 === $md['auto_open_limit'] && 'center' === $md['side'] && false !== strpos( $md['content_before'], 'Hola' ) && false !== strpos( $md['content_before'], '<p>Texto</p>' ) && ! isset( $md['layout'] ), 'El modal de bienvenida se abre solo, centrado, con encabezado y contenido.' );
	$lb = Translator::translate( 'lightbox', array( 'lightbox_content' => 'vimeo', 'content_vimeo' => array( 'url' => 'https://vimeo.com/123' ), 'lightbox_toggler' => 'button', 'button_text' => 'Ver' ) );
	check_adapter( 'media' === $lb['source'] && 'embed' === $lb['media_type'] && 'https://vimeo.com/123' === $lb['media_url']['url'] && 'Ver' === $lb['button_text'] && Translator::is_legacy_id( 'lightbox' ), 'Lightbox abre el vídeo en una ventana centrada.' );

	$code = Translator::translate( 'bdt-source-code', array( 'source_code_content' => 'a &lt; b', 'source_code_language_selector' => 'language-php', 'line_numbers' => 'yes' ) );
	check_adapter( 'a &lt; b' === $code['code'] && 'php' === $code['language'] && 'line-numbers' === $code['line_numbers'] && 'yes' === $code['copy_to_clipboard'], 'Source Code conserva el código guardado y su lenguaje.' );
	$si = Translator::translate( 'bdt-scroll-image', array( 'link_to' => 'external', 'external_link' => array( 'url' => 'https://s.test/x' ) ) );
	check_adapter( 'custom' === $si['link_to'] && 'on' === $si['link']['is_external'] && 'no' === $si['open_lightbox'], 'Scroll Image abre su enlace externo en otra pestaña.' );
	$hv = Translator::translate( 'bdt-hover-video', array( 'hover_video_list' => array( array( 'source_type' => 'remote_url', 'remote_url' => array( 'url' => 'https://s.test/v.mp4' ), 'hover_video_title' => 'Uno' ) ) ) );
	check_adapter( 'url' === $hv['source'] && 'https://s.test/v.mp4' === $hv['video_url']['url'] && 'Uno' === $hv['title'], 'Hover Video muestra su primer vídeo.' );
	$hv = Translator::translate( 'bdt-hover-video', array( 'hover_video_list' => array( array( 'source_type' => 'remote_url', 'remote_url' => array( 'url' => 'https://s.test/1.mp4' ), 'hover_video_title' => 'Uno' ), array( 'source_type' => 'hosted_url', 'hosted_url' => array( 'id' => 7, 'url' => 'https://s.test/2.mp4' ), 'hover_video_title' => 'Dos <b>' ) ) ) );
	check_adapter( 2 === count( $hv['playlist'] ) && 'url' === $hv['playlist'][0]['source'] && 'https://s.test/1.mp4' === $hv['playlist'][0]['video_url']['url'] && 'media' === $hv['playlist'][1]['source'] && 7 === $hv['playlist'][1]['video']['id'] && 'Dos' === $hv['playlist'][1]['title'] && 'hover' === $hv['playlist_trigger'], 'Hover Video pasa toda su lista a la lista de vídeos, que cambia al pasar el cursor.' );

	$sf = Translator::translate( 'bdt-step-flow', array() );
	check_adapter( 'yes' === $sf['step_arrow'] && 'curve' === $sf['step_arrow_style'] && array() === $sf['step_arrow_hide_on'] && ! isset( $sf['direction_style'], $sf['show_indicator'] ), 'Step Flow muestra su flecha como la flecha propia de la caja.' );
	$sf = Translator::translate( 'bdt-step-flow', array( 'show_indicator' => 'yes', 'direction_style' => '4', 'direction_hide_on' => array( 'mobile' ), 'direction_color' => '#ff0000', 'direction_width' => array( 'unit' => 'px', 'size' => 140 ), 'direction_offset_x' => array( 'unit' => 'px', 'size' => -30 ) ) );
	check_adapter( 'straight-dashed' === $sf['step_arrow_style'] && array( 'mobile' ) === $sf['step_arrow_hide_on'] && '#ff0000' === $sf['step_arrow_color'] && 140 === $sf['step_arrow_width']['size'] && ! isset( $sf['step_arrow_offset_x'] ), 'Step Flow conserva trazo, dispositivos, color y ancho; el desplazamiento sólo con su interruptor.' );
	check_adapter( -30 === Translator::translate( 'bdt-step-flow', array( 'direction_offset_toggle' => 'yes', 'direction_offset_x' => array( 'unit' => 'px', 'size' => -30 ) ) )['step_arrow_offset_x']['size'] && '' === Translator::translate( 'bdt-step-flow', array( 'show_indicator' => '' ) )['step_arrow'], 'El desplazamiento activado se traslada y la flecha apagada sigue apagada.' );
	$lib = Translator::translate( 'bdt-lottie-icon-box', array( 'title_text' => 'Animado' ) );
	check_adapter( 0 === strpos( $lib['digitalisimo_lottie_description'], 'Click edit button' ) && 'Read More' === $lib['digitalisimo_lottie_button_text'] && '#' === $lib['digitalisimo_lottie_button_link']['url'] && 'Animado' === $lib['caption'], 'Lottie Icon Box conserva descripción, botón «Leer más» y título como leyenda.' );
	check_adapter( '' === Translator::translate( 'bdt-lottie-icon-box', array( 'readmore' => '' ) )['digitalisimo_lottie_button_text'], 'Sin «Leer más» no hay botón.' );
	check_adapter( 'Plano' === Translator::translate( 'bdt-marker', array( 'caption' => 'Plano' ) )['digitalisimo_hotspot_caption'], 'Marker conserva la leyenda de la imagen.' );
	$vg = Translator::translate( 'bdt-video-gallery', array() );
	// Las filas de ejemplo eran vídeos de terceros: una galería que nunca se editó no escribe ninguno.
	check_adapter( array() === $vg['playlist'] && '' === $vg['video_url']['url'] && 'yes' === $vg['playlist_caption'] && 'click' === $vg['playlist_trigger'] && ! isset( $vg['video_gallery'] ), 'Video Gallery sin lista guardada no escribe los vídeos de ejemplo.' );
	$vg = Translator::translate( 'bdt-video-gallery', array( 'video_gallery' => array( array( 'title' => 'Youtube Video', 'desc' => 'Women typing keyboard', 'remote_url' => array( 'url' => 'https://www.youtube.com/watch?v=abcdefghijk' ) ), array( 'remote_url' => array( 'url' => '//v.test/b.mp4' ) ) ) ) );
	check_adapter( 2 === count( $vg['playlist'] ) && 'Youtube Video' === $vg['playlist'][0]['title'] && 'Women typing keyboard' === $vg['playlist'][0]['description'] && 'url' === $vg['playlist'][0]['source'] && 'https://v.test/b.mp4' === $vg['playlist'][1]['video_url']['url'] && 'Video Title' === $vg['playlist'][1]['title'], 'Video Gallery pasa su lista con títulos y descripciones al reproductor.' );
	$vg = Translator::translate( 'bdt-video-gallery', array( 'show_video_title' => '', 'show_video_desc' => '', 'video_gallery' => array( array( 'source_type' => 'hosted_url', 'hosted_url' => array( 'id' => 9, 'url' => 'https://s.test/v.mp4' ), 'title' => 'Uno' ), array( 'source_type' => 'remote_url', 'remote_url' => array( 'url' => 'https://s.test/wp-content/plugins/bdthemes-element-pack/assets/v.mp4' ) ) ) ) );
	check_adapter( 1 === count( $vg['playlist'] ) && 'media' === $vg['playlist'][0]['source'] && 9 === $vg['playlist'][0]['video']['id'] && 'media' === $vg['source'] && '' === $vg['playlist_caption'], 'Video Gallery omite los vídeos del plugin heredado y respeta título y descripción ocultos.' );
	$mb = Translator::translate( 'bdt-member', array( 'name' => 'Ana', 'role' => 'Directora' ) );
	check_adapter( 'Ana' === $mb['title_text'] && 'Directora' === $mb['badge_text'] && 'image' === $mb['icon_type'] && ! isset( $mb['social_link_list'] ), 'Member pasa nombre y cargo a la tarjeta.' );
	// Los perfiles de ejemplo enlazaban las redes del proveedor del plugin anterior: no se trasladan.
	check_adapter( array() === $mb['social_links'], 'Member no traslada los perfiles sociales de ejemplo del plugin anterior.' );
	$mb = Translator::translate( 'bdt-member', array( 'social_link_list' => array( array( 'social_link_title' => 'Web', 'social_link' => 'https://ana.test/', 'social_icon' => 'fa fa-globe' ), array( 'social_link_title' => 'Vacío' ) ) ) );
	check_adapter( 1 === count( $mb['social_links'] ) && 'https://ana.test/' === $mb['social_links'][0]['social_link']['url'] && 'fa fa-globe' === $mb['social_links'][0]['social_icon']['value'], 'Member usa el enlace y el icono antiguos y omite perfiles sin enlace.' );
	check_adapter( array() === Translator::translate( 'bdt-member', array( 'member_social_icon' => '' ) )['social_links'], 'Member sin redes visibles no las traslada.' );
	check_adapter( '' === Translator::translate( 'bdt-trailer-box', array() )['button_text'] && 'Ver' === Translator::translate( 'bdt-trailer-box', array( 'link_type' => 'button', 'button_text' => 'Ver' ) )['button_text'], 'Trailer Box sólo muestra botón si lo tenía.' );

	$et = Translator::translate( 'bdt-edd-tabs', array( 'tabs' => array( array( 'tab_title' => 'Compras', 'tab_content' => 'purchase_history' ) ) ) );
	check_adapter( '[purchase_history]' === $et['tabs'][0]['tab_content'] && 'custom' === $et['tabs'][0]['source'], 'EDD Tabs muestra el shortcode de cada pestaña en el acordeón.' );
	$tg = Translator::translate( 'bdt-toggle', array( 'toggle_title' => 'Más', 'toggle_content' => 'Oculto', 'toggle_initially_open' => 'yes' ) );
	check_adapter( 1 === count( $tg['tabs'] ) && 'Más' === $tg['tabs'][0]['tab_title'] && 'Oculto' === $tg['tabs'][0]['tab_content'] && 1 === $tg['active_item'] && ! isset( $tg['toggle_title'] ), 'Toggle es un acordeón de un elemento abierto si lo estaba.' );
	check_adapter( 'Collapse' === $tg['tabs'][0]['tab_title_open'] && 'Menos' === Translator::translate( 'bdt-toggle', array( 'toggle_open_title' => 'Menos' ) )['tabs'][0]['tab_title_open'], 'Toggle conserva el título que muestra al abrirse.' );
	$hb = Translator::translate( 'bdt-hover-box', array( 'hover_box' => array( array( 'hover_box_title' => 'A', 'hover_box_content' => 'B', 'selected_icon' => array( 'value' => 'fas fa-star' ) ) ) ) );
	check_adapter( 'A' === $hb['tabs'][0]['tab_title'] && 'B' === $hb['tabs'][0]['tab_content'] && 'icon' === $hb['tabs'][0]['icon_type'] && ! isset( $hb['hover_box'] ), 'Hover Box pasa sus cajas a pestañas.' );

	$apb = Translator::translate( 'bdt-advanced-progress-bar', array() );
	check_adapter( 5 === count( $apb['items'] ) && 'Design' === $apb['items'][0]['label'] && 97.0 === $apb['items'][0]['value'] && ' %' === $apb['suffix'] && 'bar' === $apb['layout'], 'Advanced Progress Bar conserva sus barras y valores.' );
	$pie = Translator::translate( 'bdt-progress-pie', array( 'percent' => '60', 'title' => 'Avance' ) );
	check_adapter( 'circle' === $pie['layout'] && 60.0 === $pie['items'][0]['value'] && 'Avance' === $pie['items'][0]['label'], 'Progress Pie pasa a un círculo.' );

	$bh = Translator::translate( 'bdt-business-hours', array( 'business_hour_style' => 'dynamic' ) );
	check_adapter( 7 === count( $bh['rows'] ) && '09:00 AM - 05:00 PM' === $bh['rows'][0]['hours'] && 'Closed' === $bh['rows'][6]['hours'], 'Business Hours une apertura y cierre o muestra el cierre.' );
	check_adapter( 'yes' === $bh['live_status'] && '' === $bh['timezone'] && '1' === $bh['rows'][0]['weekday'] && '09:00' === $bh['rows'][0]['opens'] && '17:00' === $bh['rows'][0]['closes'] && '' === $bh['rows'][6]['opens'] && '0' === $bh['rows'][6]['weekday'] && str_starts_with( $bh['open_text'], 'Office Open' ) && str_starts_with( $bh['closed_text'], 'Office Closed' ), 'Business Hours dinámico pasa al estado en vivo con horas de 24 horas.' );
	$bh = Translator::translate( 'bdt-business-hours', array( 'business_hour_style' => 'dynamic', 'dynamic_timezone' => 'custom', 'custom_timezone_input' => '+5.5', 'show_header' => 'yes', 'dynamic_days_times' => array( array( 'dynamic_enter_day' => 'Friday', 'dynamic_enter_day_level' => 'Vie', 'dynamic_start_time' => '10:30 PM', 'dynamic_end_time' => '02:00 AM' ) ) ) );
	check_adapter( '5.5' === $bh['timezone'] && 'Vie' === $bh['rows'][0]['day'] && '5' === $bh['rows'][0]['weekday'] && '22:30' === $bh['rows'][0]['opens'] && '02:00' === $bh['rows'][0]['closes'] && 'yes' === $bh['show_clock'] && 'yes' === $bh['show_date'], 'Business Hours conserva zona, etiqueta del día, cierre de madrugada y cabecera.' );
	check_adapter( '0' === Translator::translate( 'bdt-business-hours', array( 'business_hour_style' => 'dynamic', 'dynamic_timezone' => '-0' ) )['timezone'] && ! isset( Translator::translate( 'bdt-business-hours', array() )['live_status'] ), 'La zona «-0» es UTC y el horario fijo no tiene estado en vivo.' );
	$ap = Translator::translate( 'bdt-audio-player', array( 'source_type' => 'remote_url', 'remote_url' => array( 'url' => 'https://s.test/a.mp3' ), 'title' => 'Uno' ) );
	check_adapter( 'https://s.test/a.mp3' === $ap['tracks'][0]['audio_url']['url'] && 'Uno' === $ap['tracks'][0]['title'], 'Audio Player conserva su pista.' );

	$mq = Translator::translate( 'bdt-marquee', array( 'marquee_speed' => '100', 'marquee_direction' => 'right', 'marquee_type_text' => array( array( 'marquee_content' => 'Uno' ) ) ) );
	check_adapter( 15 === $mq['duration'] && 'right' === $mq['direction'] && 'Uno' === $mq['items'][0]['text'], 'Marquee convierte velocidad en duración.' );
	check_adapter( 'posts' === Translator::translate( 'bdt-news-ticker', array() )['source'] && 'LATEST NEWS' === Translator::translate( 'bdt-news-ticker', array() )['label'], 'News Ticker muestra las últimas entradas con su rótulo.' );

	$ss = Translator::translate( 'bdt-slideshow', array() );
	check_adapter( 'Slide Pre Title' === $ss['slides'][0]['sub_title'] && 'Slide Item 1' === $ss['slides'][0]['title'] && 'Read More' === $ss['slides'][0]['slide_button'], 'Slideshow pasa sus diapositivas al deslizador propio.' );
	$cc = Translator::translate( 'bdt-custom-carousel', array( 'slides' => array( array( 'type' => 'image', 'image' => array( 'url' => 'https://s.test/a.jpg' ) ) ) ) );
	check_adapter( 'carousel' === $cc['skin'] && 'image' === $cc['slides'][0]['type'], 'Custom Carousel conserva sus diapositivas en el carrusel de medios.' );
	$tg2 = Translator::translate( 'bdt-thumb-gallery', array() );
	check_adapter( 5 === $tg2['classic_posts_per_page'] && 25 === $tg2['classic_excerpt_length'], 'Thumb Gallery consulta entradas con su extracto.' );

	$rc = Translator::translate( 'bdt-review-card', array() );
	check_adapter( 1 === count( $rc['slides'] ) && 'Adam Smith' === $rc['slides'][0]['name'] && '1' === $rc['slides_per_view'], 'Review Card es una reseña de PRO Elements.' );
	$tc = Translator::translate( 'bdt-testimonial-carousel', array() );
	check_adapter( 'bdthemes-testimonial' === $tc['posts_post_type'] && 4 === $tc['classic_posts_per_page'], 'Los testimonios consultan el tipo de contenido de BdThemes Testimonials.' );
	$sn = Translator::translate( 'bdt-scrollnav', array() );
	check_adapter( 'static' === $sn['source'] && '#section-1' === $sn['items'][0]['item_link']['url'] && 5 === count( $sn['items'] ) && '4' === $sn['columns'], 'Scrollnav es un menú de secciones en columnas.' );

	$pc = Translator::translate( 'bdt-product-carousel', array() );
	check_adapter( 6 === count( $pc['slides'] ) && false !== strpos( $pc['slides'][0]['description'], '$204' ) && 'Read More' === $pc['slides'][0]['slide_button'] && 'top' === $pc['image_position'], 'Product Carousel es un deslizador propio con precio y botón.' );
	$wp = Translator::translate( 'bdt-wc-products', array() );
	check_adapter( 'product' === $wp['query_post_type'] && 8 === $wp['posts_per_page'] && 2 === $wp['rows'] && 'image,title,rating,price,cart,badge' === $wp['digitalisimo_wc_parts'] && ! isset( $wp['_skin'] ), 'WC Products es la rejilla de productos con su número exacto.' );
	$wt = Translator::translate( 'bdt-wc-products', array( '_skin' => 'bdt-table', 'product_show_product_type' => 'featured', 'posts_orderby' => 'sales' ) );
	check_adapter( 'featured' === $wt['query_post_type'] && 'popularity' === $wt['query_orderby'] && 'image,title,excerpt,rating,price,cart,sku' === $wt['digitalisimo_wc_parts'], 'La tabla muestra el extracto, el SKU bajo el título y no la insignia.' );
	check_adapter( 'table' === $wt['digitalisimo_wc_layout'] && 'Description' === $wt['digitalisimo_wc_th_excerpt'] && 'Cart' === $wt['digitalisimo_wc_th_cart'] && 'yes' === $wt['digitalisimo_wc_table_search'] && 'yes' === $wt['digitalisimo_wc_table_sort'] && '' === $wt['digitalisimo_wc_table_paginate'] && 8 === $wt['digitalisimo_products_limit'] && ! isset( $wt['show_searching'] ), 'La piel de tabla pasa a la tabla propia con sus encabezados y su interacción.' );
	$wq = Translator::translate( 'bdt-wc-products', array( '_skin' => 'bdt-table', 'show_quantity' => 'yes', 'show_tags' => 'yes', 'show_pagination' => 'yes', 'show_info' => 'yes', 'show_per_page' => '5' ) );
	check_adapter( false !== strpos( $wq['digitalisimo_wc_parts'], 'quantity' ) && false !== strpos( $wq['digitalisimo_wc_parts'], 'tags' ) && 'yes' === $wq['digitalisimo_wc_table_paginate'] && 'yes' === $wq['digitalisimo_wc_table_info'] && 5 === $wq['digitalisimo_wc_table_page_size'], 'Cantidad, etiquetas y paginación de DataTables se conservan.' );
	$wcc = Translator::translate( 'bdt-wc-carousel', array( 'columns' => '4', 'columns_tablet' => '3' ) );
	check_adapter( 'carousel' === $wcc['digitalisimo_wc_layout'] && 'yes' === $wcc['digitalisimo_wc_navigation'] && 8 === $wcc['digitalisimo_products_limit'] && '4' === $wcc['columns'] && '3' === $wcc['columns_tablet'] && '1' === $wcc['columns_mobile'], 'WC Carousel pasa al carrusel propio con todos sus productos y las columnas de cada dispositivo.' );
	check_adapter( '' === Translator::translate( 'bdt-wc-carousel', array( 'navigation' => 'dots' ) )['digitalisimo_wc_navigation'] && 'carousel' === Translator::translate( 'bdt-wc-slider', array() )['digitalisimo_wc_layout'] && ! isset( Translator::translate( 'bdt-wc-products', array() )['digitalisimo_wc_layout'] ), 'Sin flechas en Element Pack no hay flechas; WC Slider también es carrusel y WC Products sigue en rejilla.' );
	check_adapter( 'Shopping Cart' === Translator::translate( 'bdt-wc-mini-cart', array() )['digitalisimo_cart_title'] && 'Tu carrito' === Translator::translate( 'bdt-wc-mini-cart', array( 'custom_widget_cart_title' => 'Tu carrito' ) )['digitalisimo_cart_title'], 'WC Mini Cart conserva el título de su panel.' );
	$ws = Translator::translate( 'bdt-wc-slider', array( 'show_text' => 'yes' ) );
	check_adapter( '1' === $ws['columns'] && 3 === $ws['posts_per_page'] && false !== strpos( $ws['digitalisimo_wc_parts'], 'summary' ) && false !== strpos( $ws['digitalisimo_wc_parts'], 'readmore' ), 'WC Slider muestra un producto por fila con resumen y «Read More».' );
	$wa = Translator::translate( 'bdt-wc-add-to-cart', array( 'product_id' => array( '20' ) ) );
	check_adapter( '20' === $wa['product_id'] && 'row-reverse' === $wa['icon_align'], 'Add to Cart recibe el ID del producto.' );
	$wm = Translator::translate( 'bdt-wc-mini-cart', array( 'offcanvas_flip' => 'yes', 'show_cart_badge' => '' ) );
	check_adapter( 'side-cart' === $wm['cart_type'] && 'end' === $wm['side_cart_alignment'] && 'none' === $wm['items_indicator'] && 'yes' === $wm['show_subtotal'], 'Mini Cart es el carrito lateral de PRO Elements.' );

	$dg = Translator::translate( 'bdt-dynamic-grid', array( 'template_id' => '7', 'posts_source' => 'page' ) );
	check_adapter( 'post' === $dg['_skin'] && 'page' === $dg['post_query_post_type'] && 6 === $dg['posts_per_page'] && '7' === $dg['template_id'] && ! isset( $dg['posts_source'] ), 'Dynamic Grid consulta como el Loop Grid.' );
	$dc = Translator::translate( 'bdt-dynamic-carousel', array( 'template_id' => '7', 'navigation' => 'both' ) );
	check_adapter( '3' === $dc['slides_to_show'] && 'yes' === $dc['arrows'] && 'bullets' === $dc['pagination'] && 'yes' === $dc['autoplay'] && 'yes' === $dc['infinite'] && ! isset( $dc['navigation'] ), 'Dynamic Carousel usa el carrusel del Loop.' );

	$gm = Translator::translate( 'bdt-advanced-gmap', array( 'avd_google_map_height' => array( 'size' => 300, 'unit' => 'px' ) ) );
	check_adapter( '24.8248746,89.3826299' === $gm['address'] && 15 === $gm['zoom']['size'] && 300 === $gm['height']['size'] && ! isset( $gm['marker'] ), 'Advanced GMap es el mapa de Elementor en el primer marcador.' );

	require_once $base . 'class-acf.php';
	$aa = Translator::translate( 'bdt-acf-accordion', array( 'field' => 'field_faq', 'title' => 'question', 'content' => 'answer' ) );
	check_adapter( 'field_faq' === $aa['digitalisimo_acf_field'] && 'question' === $aa['digitalisimo_acf_title'] && 'answer' === $aa['digitalisimo_acf_content'] && ! isset( $aa['field'] ), 'ACF Accordion conserva las claves de sus campos.' );
	$ag = Translator::translate( 'bdt-acf-gallery', array( 'field' => 'field_gallery', 'show_lightbox' => '' ) );
	check_adapter( 'field_gallery' === $ag['digitalisimo_acf_field'] && 'none' === $ag['gallery_link'] && '4' === $ag['gallery_columns'], 'ACF Gallery es la galería de Elementor.' );
	check_adapter( array( 'id' => 5, 'url' => 'a.png', 'alt' => 'A' ) === \Digitalisimo\Elements\Legacy\Acf_Source::image( array( 'ID' => 5, 'url' => 'a.png', 'alt' => 'A' ) ) && 'https://x.test' === \Digitalisimo\Elements\Legacy\Acf_Source::link( array( 'url' => 'https://x.test', 'target' => '_blank' ) )['url'] && '' === \Digitalisimo\Elements\Legacy\Acf_Source::text( array( 'a' => array( 1 ) ), 'a' ) && null === \Digitalisimo\Elements\Legacy\Acf_Source::value( 'field_x' ), 'ACF: imagen, enlace y texto se normalizan; sin ACF no hay valor.' );


	$cf = Translator::translate( 'bdt-contact-form', array( 'contact_number' => 'yes', 'custom_text' => 'yes', 'user_name_label' => 'Nombre', 'redirect_after_submit' => 'yes', 'redirect_url' => array( 'url' => 'https://x.test/gracias' ), 'custom_success_message' => 'yes', 'success_message' => 'Gracias [name], te respondemos pronto.' ) );
	$cf_ids = array_column( $cf['form_fields'], 'custom_id' );
	check_adapter( array( 'name', 'email', 'contact', 'subject', 'message' ) === $cf_ids && 'Nombre' === $cf['form_fields'][0]['field_label'] && 'tel' === $cf['form_fields'][2]['field_type'] && array( 'email', 'redirect' ) === $cf['submit_actions'] && 'ventas@example.com' === $cf['email_to'] && '[field id="subject"]' === $cf['email_subject'] && 'email' === $cf['email_reply_to'] && 'https://x.test/gracias' === $cf['redirect_to'] && 'Gracias , te respondemos pronto.' === $cf['success_message'] && ! isset( $cf['user_name_label'] ), 'Contact Form es el formulario de PRO Elements con correo y redirección.' );
	$wf = Translator::translate( 'bdt-webhook-form', array( 'webhook_url' => 'https://example.com/hook', 'send_as_json' => 'yes' ) );
	$wids = array_column( $wf['form_fields'], 'custom_id' );
	check_adapter( array( 'full_name', 'email' ) === $wids && 'true' === $wf['form_fields'][0]['required'] && array( 'webhook' ) === $wf['submit_actions'] && 'https://example.com/hook' === $wf['webhooks'] && 'yes' === $wf['webhooks_advanced_data'] && 'yes' === $wf['mark_required'] && ! isset( $wf['secuirty_fields'] ), 'Webhook Form es el formulario de PRO Elements con la acción webhook.' );
	$ws = Translator::translate( 'bdt-webhook-form', array( 'webhook_url' => 'https://example.com/hook', 'secuirty_fields' => array( array( 'security_field_name' => 'token', 'security_field_value' => 'abc', 'security_data_position' => 'body' ), array( 'security_field_name' => 'X-Auth', 'security_field_value' => '1', 'security_data_position' => 'header' ) ) ) );
	check_adapter( 'hidden' === end( $ws['form_fields'] )['field_type'] && 'token' === end( $ws['form_fields'] )['custom_id'] && 3 === count( $ws['form_fields'] ), 'Los campos de seguridad del cuerpo viajan como campos ocultos; las cabeceras no.' );

	$mc = Translator::translate( 'bdt-mailchimp', array( 'show_fname' => 'yes', 'flex_direction' => 'row', 'before_text' => 'Boletín' ) );
	$mc_ids = array_column( $mc['form_fields'], 'custom_id' );
	check_adapter( array( 'before', 'fname', 'email' ) === $mc_ids && 'html' === $mc['form_fields'][0]['field_type'] && '50' === $mc['form_fields'][2]['width'] && array( 'mailchimp' ) === $mc['submit_actions'] && 'custom' === $mc['mailchimp_api_key_source'] && 'abc-us1' === $mc['mailchimp_api_key'] && 'L1' === $mc['mailchimp_list'] && array( 'email', 'FNAME' ) === array_column( $mc['mailchimp_fields_map'], 'remote_id' ) && ! isset( $mc['show_fname'] ), 'Mailchimp es el formulario de PRO Elements con su acción Mailchimp.' );
	$mk = Translator::translate( 'bdt-marker', array( 'marker_always_visible_tooltip' => 'yes', 'markers' => array( array( '_id' => 'm1', 'select_type' => 'text', 'text' => 'Uno', 'marker_x_position' => array( 'size' => 20 ), 'marker_y_position' => array( 'size' => 70 ), 'link_to' => 'custom', 'marker_link' => array( 'url' => 'https://x.test' ), 'marker_tooltip_placement' => 'bottom-start', 'marker_title' => '<p>Hola</p>' ) ) ) );
	$h = $mk['hotspot'][0];
	check_adapter( 'Uno' === $h['hotspot_label'] && 20.0 === $h['hotspot_offset_x']['size'] && '%' === $h['hotspot_offset_x']['unit'] && 70.0 === $h['hotspot_offset_y']['size'] && 'https://x.test' === $h['hotspot_link']['url'] && 'bottom' === $h['hotspot_position'] && '<p>Hola</p>' === $h['hotspot_tooltip_content'] && 'bottom' === $mk['tooltip_position'] && 'none' === $mk['tooltip_trigger'] && ! isset( $mk['markers'] ) && ! isset( $mk['caption'] ), 'Marker es el Hotspot de PRO Elements en la misma posición.' );

	// Conversión completa: widgets y ajustes de elemento pasan a los propios, sin identificadores heredados.
	require_once $base . 'class-native.php';
	$Native  = '\Digitalisimo\Elements\Legacy\Native';
	$section = array(
		'id'       => 's1',
		'elType'   => 'section',
		'settings' => array(
			'ep_display_conditions_enable'   => 'yes',
			'ep_display_conditions_to'       => 'hide',
			'ep_display_conditions'          => array( array( '_id' => 'r1', 'ep_condition_key' => 'country', 'ep_condition_operator' => 'is', 'ep_condition_country_value' => array( 'spain', 'MX' ) ) ),
			'bdt_shape_builder_enable'       => 'yes',
			'bdt_shape_builder_list'         => array( array( '_id' => 'f1', 'shape_type' => 'epblob' ) ),
			'element_pack_wrapper_link'      => array( 'url' => 'https://x.test/' ),
			'ep_notation_active'             => 'yes',
			'ep_notation_type'               => 'box',
			'ep_parallax_effects_show'       => 'yes',
		),
		'elements' => array(
			array( 'id' => 'w1', 'elType' => 'widget', 'widgetType' => 'bdt-accordion', 'settings' => array( 'tabs' => array( array( 'tab_title' => 'A' ) ), 'ep_display_conditions_enable' => 'yes', 'ep_display_conditions' => array() ), 'elements' => array() ),
			array( 'id' => 'w2', 'elType' => 'widget', 'widgetType' => 'bdt-wc-products', 'settings' => array( 'posts_per_page' => 5, 'show_rating' => '' ), 'elements' => array() ),
			array( 'id' => 'w3', 'elType' => 'widget', 'widgetType' => 'bdt-sin-mapa', 'settings' => array(), 'elements' => array() ),
		),
	);
	list( $converted, $changes ) = $Native::element( $section, 1 );
	$cs = $converted['settings'];
	check_adapter( 3 === $changes && 'yes' === $cs['digitalisimo_visibility_enable'] && 'hide' === $cs['digitalisimo_visibility_to'] && 'country' === $cs['digitalisimo_visibility_rules'][0]['rule_key'] && array( 'es', 'mx' ) === $cs['digitalisimo_visibility_rules'][0]['rule_country_value'], 'La visibilidad pasa a los ajustes propios y los países a su código ISO.' );
	check_adapter( 'yes' === $cs['digitalisimo_figures_enable'] && 'blob' === $cs['digitalisimo_figures'][0]['shape_type'] && 'https://x.test/' === $cs['digitalisimo_element_link']['url'] && false !== strpos( $cs['custom_css'], 'selector :is(' ) && false !== strpos( $cs['custom_css'], 'box-shadow' ), 'Figuras, enlace y anotación pasan a los rasgos propios y al CSS del elemento.' );
	$accordion = $converted['elements'][0];
	$products  = $converted['elements'][1];
	check_adapter( 'digitalisimo-accordion' === $accordion['widgetType'] && ! isset( $accordion['settings'][ Translator::MARKER ] ) && 'yes' === $accordion['settings']['digitalisimo_visibility_enable'] && array() === $accordion['settings']['digitalisimo_visibility_rules'], 'El widget pasa a su destino y conserva sus reglas (activas sin condiciones ocultan el elemento).' );
	check_adapter( 'woocommerce-products' === $products['widgetType'] && 'yes' === $products['settings']['digitalisimo_wc_custom'] && ! in_array( 'rating', $products['settings']['digitalisimo_wc_parts'], true ) && 5 === $products['settings']['digitalisimo_products_limit'] && ! isset( $products['settings']['posts_per_page'] ), 'Los productos usan las partes y el límite propios.' );
	check_adapter( 'bdt-sin-mapa' === $converted['elements'][2]['widgetType'], 'Un widget sin mapa no se toca.' );
	$json = wp_json_encode( array( $converted['settings'], $accordion, $products ) );
	check_adapter( ! preg_match( '/"(ep_|element_pack_|bdt_|_digitalisimo_legacy)|"widgetType":"bdt-(accordion|wc)/', $json ) && ! $Native::is_legacy( $accordion ) && $Native::is_legacy( $converted['elements'][2] ), 'Tras convertir no queda ningún identificador heredado salvo el widget sin mapa.' );

	// Los estilos heredados de cada adaptador se registran una sola vez: un nombre repetido (en su mapa, o porque un grupo ya
	// lo creó) dejaba un aviso de PHP por página en el registro de errores (barrido de widgets del 2026-12-29).
	if ( ! class_exists( '\Elementor\Controls_Manager' ) ) {
		eval( 'namespace Elementor; class Controls_Manager { const TAB_STYLE = "style"; }' ); // phpcs:ignore
	}
	function digi_group_parts( $group ) {
		$parts = array( 'typography' => array( 'typography', 'font_family', 'font_size', 'font_weight' ), 'border' => array( 'border', 'width', 'color' ), 'background' => array( 'background', 'color', 'image' ) );
		return $parts[ $group ] ?? array( str_replace( '-', '_', $group ) );
	}
	if ( ! class_exists( '\Elementor\Plugin' ) ) {
		eval( 'namespace Elementor; class Plugin { public static $instance; public $controls_manager; }' ); // phpcs:ignore
	}
	class Digi_Groups {
		public function get_control_groups( $group ) { return new Digi_Group( $group ); }
	}
	class Digi_Group {
		private $group;
		public function __construct( $group ) { $this->group = $group; }
		public function get_fields() { return array_fill_keys( digi_group_parts( $this->group ), array() ); }
	}
	if ( ! class_exists( '\Elementor\Core\Frontend\Performance' ) ) {
		eval( 'namespace Elementor\\Core\\Frontend; class Performance { private static $use = false; public static function set_use_style_controls( $v ) { self::$use = $v; } public static function is_use_style_controls() { return self::$use; } }' ); // phpcs:ignore
	}
	\Elementor\Plugin::$instance = (object) array( 'controls_manager' => new Digi_Groups() );
	class Digi_Stack_Base {
		public $keys = array();
		public $twice = array();
		// En la página pública el núcleo guarda aparte los controles de estilo, y get_controls() no los da salvo que se pida
		// (Performance::set_use_style_controls()).
		public function get_controls() { return ! empty( $GLOBALS['digi_front'] ) && ! \Elementor\Core\Frontend\Performance::is_use_style_controls() ? array() : $this->keys; }
		private function put( $key ) { if ( isset( $this->keys[ $key ] ) ) { $this->twice[] = $key; } $this->keys[ $key ] = array(); }
		public function start_controls_section( $name, $args ) {}
		public function end_controls_section() {}
		public function add_control( $name, $args ) { $this->put( $name ); }
		public function add_responsive_control( $name, $args ) { foreach ( array( '', '_tablet', '_mobile' ) as $screen ) { $this->put( $name . $screen ); } }
		public function add_group_control( $group, $args ) {
			foreach ( array_diff( digi_group_parts( $group ), (array) ( $args['exclude'] ?? array() ) ) as $part ) { $this->put( $args['name'] . '_' . $part ); }
		}
		protected function register_controls(): void {}
	}
	require_once __DIR__ . '/../digitalisimo-migration/legacy/class-adapters.php';
	foreach ( $ids as $n => $id ) {
		if ( ! Translator::styles( $id ) ) { continue; }
		eval( 'class Digi_Stack_' . $n . ' extends Digi_Stack_Base { use \\Digitalisimo\\Elements\\Legacy\\Legacy_Adapter; const LEGACY_ID = "' . $id . '"; public function run() { $this->register_controls(); return $this->twice; } }' ); // phpcs:ignore
		$class = 'Digi_Stack_' . $n;
		$twice = ( new $class() )->run();
		$GLOBALS['digi_front'] = true;
		$front = ( new $class() )->run();
		$GLOBALS['digi_front'] = false;
		check_adapter( ! $front && ! \Elementor\Core\Frontend\Performance::is_use_style_controls(), 'En la página pública, estilos registrados dos veces en ' . $id . ': ' . implode( ', ', array_slice( $front, 0, 5 ) ) );
		check_adapter( ! $twice, 'Estilos registrados dos veces en ' . $id . ': ' . implode( ', ', array_slice( $twice, 0, 5 ) ) );
		// Y ninguno se pierde por parecerse a otro: cada estilo del mapa quedó, entero.
		$keys = ( function ( $class ) { $one = new $class(); $one->run(); return $one->keys; } )( $class );
		foreach ( Translator::styles( $id ) as $control ) {
			foreach ( isset( $control['group'] ) ? array_diff( digi_group_parts( $control['group'] ), (array) ( $control['exclude'] ?? array() ) ) : array( '' ) as $part ) {
				$key = $control['name'] . ( '' !== $part ? '_' . $part : '' );
				check_adapter( isset( $keys[ $key ] ), 'Falta el estilo ' . $key . ' en ' . $id . '.' );
			}
		}
	}

	echo 'DIGITALÍSIMO Elements: adaptadores de Element Pack (' . count( $ids ) . ") validados.\n";
}
