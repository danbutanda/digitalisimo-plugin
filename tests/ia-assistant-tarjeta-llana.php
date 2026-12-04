<?php
/**
 * IA Tools · la tarjeta del Asistente en español llano, también en «Ver detalles» (queja del dueño del 2026-12-03, con la
 * captura de una tarjeta de estilos: «la gente no necesita estas respuestas, no saben ni qué onda; puro idioma nivel
 * primaria». «Ver detalles» mostraba «Partes › #1 › Qué hace: update», «Partes › #1 › Tag: h1», «Partes › #1 › Css:
 * font-family: 'Lato', sans-serif; font-weight: 300;», «Partes › #1 › Mode: patch»… y el aviso amarillo decía «Esto lo
 * propuse después de leer textos de tu sitio: mira «Ver detalles» antes de decir que sí.»). Sin WordPress:
 *   T1  el caso de la captura, literal: los estilos generales de h1, h2, h3 y h4 con su letra y su grosor y el modo
 *       «patch» salen como «Títulos principales: letra Lato, delgada»…; lo que no se puede decir en llano se cuenta
 *       («y 2 cambios más de diseño»); colores con su nombre y su muestrita; borrar un estilo, en llano;
 *   T2  un producto de la tienda: «Precio normal de «Camisa roja»: de $299 a $249», sin el número interno del producto
 *       ni «(número)»; un lote de productos con sus nombres;
 *   T3  una página: lo que Google muestra de «Sample Page» y el estado de la página, sin su número;
 *   T4  ninguna tarjeta muestra filas crudas: una matriz con cada acción de las herramientas de tienda, Skydropx y
 *       Hosting de Elements, SEO, redirecciones, el kit de ventas, el constructor y una herramienta desconocida pasa por
 *       la lista de palabras prohibidas (update, patch, replace, Tag, Css, Mode, h1…h6, «#1», «Partes ›»,
 *       «font-family», «(número)», JSON, llaves) en la frase, los avisos, la casilla y cada fila de «Ver detalles»;
 *   T5  la pantalla recibe las filas llanas (también una acción guardada con las filas de antes) y las frases ya no
 *       mandan a «Ver detalles» lo que ahí no se muestra; las formas de pago y los ajustes de la tienda en español.
 * Falla con el código de 798fec0f. Uso: php tests/ia-assistant-tarjeta-llana.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '' ) as $part ) require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
$els = dirname( __DIR__ ) . '/digitalisimo-elements/modules';
foreach ( array( 'digitalisimo-woo/mcp/class-module.php', 'digitalisimo-woo/mcp/class-tools.php', 'digitalisimo-woo/mcp/class-skydropx-tool.php', 'digitalisimo-hosting/mcp/class-tools.php', 'digitalisimo-sales/class-catalog.php', 'digitalisimo-sales/mcp/class-tools.php' ) as $file ) require_once $els . '/' . $file;
use Digitalisimo\Elements\Woo\Mcp\Tools as Woo;
use Digitalisimo\Elements\Hosting\Mcp\Tools as Hosting;

$C     = 'Digitalisimo_AI_Assistant_Card';
$entry = function ( $name, array $def ) {
	$schema = $def['input_schema'] ?? array();
	return array( 'name' => $name, 'tool' => Digitalisimo_AI_Assistant_Tools::tool_name( $name ), 'label' => (string) ( $def['label'] ?? $name ), 'description' => '', 'category' => '', 'schema' => $schema, 'wrapped' => false, 'annotations' => (array) ( $def['meta']['annotations'] ?? array() ), 'dry_run' => false );
};
$el = function ( $n, $label = 'Manage default styles' ) { return array( 'name' => $n, 'label' => $label, 'description' => '', 'schema' => array(), 'annotations' => array( 'readonly' => false, 'destructive' => false ) ); };

/** Lo que ve la persona en la tarjeta: la frase, los avisos, la casilla y cada fila de «Ver detalles». */
$visible = function ( array $card ) {
	$out = array( (string) $card['text'], (string) $card['final'], (string) $card['ack_label'] );
	foreach ( (array) $card['warnings'] as $w ) $out[] = (string) $w;
	foreach ( (array) $card['details'] as $row ) {
		$out[] = (string) ( $row[0] ?? '' );
		$out[] = (string) ( $row[1] ?? '' );
	}
	return $out;
};
/** Las filas como las lee la persona: «Etiqueta: valor» (o sólo el valor). */
$rows = function ( array $card ) {
	return array_map( function ( $row ) { return '' !== (string) $row[0] ? $row[0] . ': ' . $row[1] : (string) $row[1]; }, (array) $card['details'] );
};
$banned = '/\b(update|patch|replace|tag|css|mode|font-family|font-weight|json|h[1-6]|payload|null)\b|#\d|›|\(número\)|[{}\[\]]|Qué hace|Herramienta/iu';
$clean  = function ( array $card, $what ) use ( $visible, $banned ) {
	foreach ( $visible( $card ) as $s ) {
		check( ! preg_match( $banned, $s, $m ), "{$what}: lo visible no dice «" . ( $m[0] ?? '' ) . '»: ' . $s );
	}
};

/* ---------------- T1: el caso de la captura ---------------- */
$styles = $el( 'elementor/manage-default-styles' );
$input  = array(
	'operations' => array(
		array( 'action' => 'update', 'tag' => 'h1', 'css' => "font-family: 'Lato', sans-serif; font-weight: 300;", 'mode' => 'patch' ),
		array( 'action' => 'update', 'tag' => 'h2', 'css' => "font-family: 'Lato', sans-serif; font-weight: 300;", 'mode' => 'patch' ),
		array( 'action' => 'update', 'tag' => 'h3', 'css' => "font-family: 'Lato', sans-serif; font-weight: 400;", 'mode' => 'patch' ),
		array( 'action' => 'update', 'tag' => 'h4', 'css' => "font-family: 'Lato', sans-serif; font-weight: 400;", 'mode' => 'patch' ),
	),
);
$card = $C::build( $styles, $input, 'write' );
check( 'Voy a cambiar los estilos generales de tu sitio: se nota en todas las páginas que los usan.' === $card['text'], 'T1: la frase de la captura sigue igual: ' . $card['text'] );
check( array( 'Títulos principales: letra Lato, delgada', 'Subtítulos: letra Lato, delgada', 'Títulos pequeños: letra Lato, normal', 'Títulos más pequeños: letra Lato, normal' ) === $rows( $card ), 'T1: «Ver detalles» es la lista corta de lo que cambia, como lo diría una persona: ' . json_encode( $card['details'], JSON_UNESCAPED_UNICODE ) );
$clean( $card, 'T1 (captura)' );
$flat = implode( ' | ', $visible( $card ) );
foreach ( array( 'Partes', 'Qué hace', 'Tag', 'Css', 'Mode', 'update', 'patch', '#1', "'Lato'", 'sans-serif', '300', '400' ) as $gone ) check( false === stripos( $flat, $gone ), "T1: la tarjeta de la captura ya no muestra «{$gone}»: {$flat}" );
// Lo mismo por la pantalla, propuesta tras leer textos del sitio.
$view = Digitalisimo_AI_Assistant::action_view( array( 'id' => 'c1', 'kind' => 'write', 'after_read' => true, 'call' => array( 'ability' => 'elementor/manage-default-styles', 'input' => $input ), 'card' => $card, 'created' => time() ), $styles );
check( $view['after_read'] && $card['details'] === $view['details'], 'T1: la pantalla recibe esas mismas filas: ' . json_encode( $view['details'], JSON_UNESCAPED_UNICODE ) );
// Lo que no se puede decir en llano se cuenta, en una sola línea al final.
$card = $C::build( $styles, array( 'operations' => array( array( 'action' => 'update', 'tag' => 'h1', 'css' => "font-family: 'Lato', sans-serif; font-weight: 700; line-height: 1.2; letter-spacing: -0.02em; &:hover { color: red; }", 'mode' => 'replace' ) ) ), 'write' );
check( array( 'Títulos principales: letra Lato, gruesa', 'y 3 cambios más de diseño' ) === $rows( $card ), 'T1: lo que no se dice en llano queda en «y 3 cambios más de diseño»: ' . json_encode( $card['details'], JSON_UNESCAPED_UNICODE ) );
$clean( $card, 'T1 (cambios de más)' );
// Tamaño, colores con su nombre y su muestrita, botones, enlaces y texto.
$card = $C::build( $styles, array( 'operations' => array(
	array( 'action' => 'update', 'tag' => 'button', 'css' => 'background-color: #16a34a; color: #ffffff;' ),
	array( 'action' => 'update', 'tag' => 'a', 'css' => 'color: rgb(30, 64, 175); text-decoration: underline;' ),
	array( 'action' => 'update', 'tag' => 'p', 'css' => 'font-size: 18px;' ),
	array( 'action' => 'update', 'tag' => 'h2', 'css' => 'font-size: 1.25rem; font-style: italic;' ),
) ), 'write' );
check( array( 'Botones: color de letra blanco, fondo verde', 'Enlaces: color de letra azul, subrayado', 'Texto: letra más grande', 'Subtítulos: letra más chica, cursiva' ) === $rows( $card ), 'T1: tamaño y colores en llano: ' . json_encode( $card['details'], JSON_UNESCAPED_UNICODE ) );
check( '#ffffff' === ( $card['details'][0][2] ?? '' ) && '#1e40af' === ( $card['details'][1][2] ?? '' ) && ! isset( $card['details'][2][2] ), 'T1: cada color lleva su muestrita (el primero de la fila): ' . json_encode( $card['details'], JSON_UNESCAPED_UNICODE ) );
$clean( $card, 'T1 (colores)' );
// Borrar el estilo de una etiqueta, los estilos guardados y los colores del sitio.
$card = $C::build( $styles, array( 'operations' => array( array( 'action' => 'delete', 'tag' => 'h1' ) ) ), 'destructive' );
check( array( 'Títulos principales: se le quita el estilo que tenía' ) === $rows( $card ) && $card['ack'], 'T1: quitar el estilo de los títulos, en llano y con su casilla: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$card = $C::build( $el( 'elementor/manage-classes' ), array( 'operations' => array( array( 'action' => 'update', 'id' => 'g-1a2b', 'label' => 'btn-primary', 'css' => 'background: #dc2626;', 'mode' => 'patch' ) ) ), 'write' );
check( array( 'Un estilo de tu sitio: fondo rojo' ) === $rows( $card ), 'T1: un estilo guardado, sin su clave ni su nombre interno: ' . json_encode( $card['details'], JSON_UNESCAPED_UNICODE ) );
$clean( $card, 'T1 (estilo guardado)' );
$card = $C::build( $el( 'elementor/manage-global-variable' ), array( 'operations' => array( array( 'action' => 'update', 'id' => 'e-gv-1', 'type' => 'global-color-variable', 'label' => 'primary', 'value' => '#7c3aed' ), array( 'action' => 'create', 'type' => 'global-font-variable', 'label' => 'heading', 'value' => 'Montserrat' ) ) ), 'write' );
check( array( 'Un color de tu sitio: morado', 'Una letra de tu sitio: letra Montserrat' ) === $rows( $card ) && '#7c3aed' === ( $card['details'][0][2] ?? '' ), 'T1: los colores y las letras del sitio: ' . json_encode( $card['details'], JSON_UNESCAPED_UNICODE ) );
$clean( $card, 'T1 (colores del sitio)' );
check( array( '3 cambios de diseño' ) === $rows( $C::build( $el( 'elementor/manage-elements' ), array( 'post_id' => 501, 'operations' => array( array( 'action' => 'update', 'element_id' => 'a1b2' ), array( 'action' => 'update', 'element_id' => 'c3' ), array( 'action' => 'update', 'element_id' => 'd4' ) ) ), 'write' ) ), 'T1: partes de una página que no se pueden decir en llano: sólo cuántas' );

/* ---------------- T2: un producto de la tienda ---------------- */
$GLOBALS['posts'][77]  = new WP_Post( array( 'ID' => 77, 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => 'Camisa roja' ) );
$GLOBALS['posts'][78]  = new WP_Post( array( 'ID' => 78, 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => 'Gorra azul' ) );
$GLOBALS['posts'][501] = new WP_Post( array( 'ID' => 501, 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Sample Page' ) );
$products = $entry( 'digitalisimo-woo/products', Woo::definition( 'products', 'read' ) );
$sim      = array( 'ok' => true, 'dry_run' => true, 'would' => array( 'changes' => array( array( 'field' => 'regular_price', 'from' => '299', 'to' => '249' ) ) ) );
$card     = $C::build( $products, array( 'action' => 'update', 'product_id' => 77, 'data' => array( 'regular_price' => '249', 'stock_status' => 'outofstock', 'external_ref' => 'A1' ) ), 'write', $sim );
check( 'Voy a cambiar en el producto «Camisa roja» el precio normal de $299 a $249, la disponibilidad a «agotado» y otro dato.' === $card['text'], 'T2: la frase ya no manda a «Ver detalles» lo que ahí no está: ' . $card['text'] );
check( array( 'Precio normal de «Camisa roja»: de $299 a $249', 'Disponibilidad de «Camisa roja»: «agotado»', 'y un dato más' ) === $rows( $card ), 'T2: «Ver detalles» del producto, con su nombre y sin su número: ' . json_encode( $card['details'], JSON_UNESCAPED_UNICODE ) );
check( false === strpos( implode( ' ', $visible( $card ) ), '77' ), 'T2: el número interno del producto no se ve' );
$clean( $card, 'T2 (producto)' );
$card = $C::build( $products, array( 'action' => 'batch', 'data' => array( 'update' => array( array( 'id' => 77, 'sale_price' => '199' ), array( 'id' => 78, 'featured' => true ) ), 'create' => array( array( 'name' => 'Playera verde', 'regular_price' => '150' ) ), 'delete' => array( 78 ) ) ), 'destructive' );
check( array( 'Producto nuevo: «Playera verde»', 'Precio de oferta de «Camisa roja»: $199', 'Destacado de «Gorra azul»: sí', 'Se borra: «Gorra azul»' ) === $rows( $card ), 'T2: un lote de productos, con sus nombres: ' . json_encode( $card['details'], JSON_UNESCAPED_UNICODE ) );
$clean( $card, 'T2 (lote)' );
$card = $C::build( $products, array( 'action' => 'undo', 'change_id' => 'abcdef0123456789' ), 'destructive' );
check( false === strpos( $card['text'], 'Ver detalles' ) && array() === $card['details'], 'T2: deshacer no manda a buscar en «Ver detalles» una clave interna: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );

/* ---------------- T3: una página ---------------- */
$seo  = array( 'name' => 'digitalisimo-seo/update-post-seo', 'label' => 'Cambiar los metadatos SEO de un contenido', 'schema' => array(), 'annotations' => array( 'readonly' => false, 'destructive' => false ) );
$card = $C::build( $seo, array( 'post_id' => 501, 'title' => 'Plomería en Torreón', 'noindex' => false, 'schema_type' => 'FAQPage' ), 'write' );
check( array( 'Página: «Sample Page»', 'Título que muestra Google: «Plomería en Torreón»', 'Oculta en Google: no', 'Tipo de contenido para Google: preguntas frecuentes' ) === $rows( $card ), 'T3: lo que Google muestra de una página, con su nombre: ' . json_encode( $card['details'], JSON_UNESCAPED_UNICODE ) );
check( false === strpos( implode( ' ', $visible( $card ) ), '501' ), 'T3: el número de la página no se ve' );
$clean( $card, 'T3 (SEO de página)' );
$card = $C::build( $el( 'elementor/update-page-settings' ), array( 'post_id' => 501, 'settings' => array( 'post_status' => 'draft', 'post_title' => 'Inicio', 'template' => 'elementor_canvas' ) ), 'write' );
check( array( 'Página: «Sample Page»', 'Estado: borrador', 'Título: «Inicio»', 'y un dato más' ) === $rows( $card ), 'T3: el estado y el título de la página: ' . json_encode( $card['details'], JSON_UNESCAPED_UNICODE ) );
$clean( $card, 'T3 (ajustes de página)' );

/* ---------------- T4: ninguna tarjeta con filas crudas ---------------- */
$with_actions = array();
foreach ( array_merge( array_keys( Woo::TOOLS ), array( Woo::SKYDROPX ) ) as $tool ) $with_actions[] = $entry( Woo::id( $tool ), Woo::definition( $tool, 'read' ) );
foreach ( Hosting::TOOLS as $tool ) $with_actions[] = $entry( Hosting::id( $tool ), Hosting::definition( $tool ) );
$matrix = array();
foreach ( $with_actions as $e ) {
	foreach ( $e['schema']['properties']['action']['enum'] as $action ) {
		$matrix[] = array( $e, array( 'action' => $action, 'product_id' => 77, 'order_id' => 9, 'customer_id' => 1, 'coupon_id' => 77, 'term_id' => 4, 'change_id' => 'abc123', 'resource' => $e['schema']['properties']['resource']['default'] ?? '', 'gateway_id' => 'bacs', 'setting_id' => 'woocommerce_currency', 'service' => 3, 'months' => 12, 'method' => 'transfer', 'tld' => '.mx',
			'data' => array( 'name' => 'Bomba', 'regular_price' => '100', 'weight' => '2', 'status' => 'completed', 'code' => 'BF10', 'amount' => '10', 'enabled' => true, 'note' => 'Gracias', 'value' => 'MXN', 'billing' => array( 'city' => 'Torreón', 'address_1' => 'Morelos 10' ), 'meta_data' => array( array( 'key' => '_x', 'value' => 1 ) ), 'settings' => array( 'title' => 'Transferencia', 'account_details' => 'BBVA 0123', 'api_key' => 'x1' ), 'update' => array( array( 'id' => 77, 'regular_price' => '9' ) ), 'renewal_days' => 30 ),
			'items' => array( array( 'product_id' => 77, 'weight' => 1, 'length' => 10 ) ), 'tracking' => array( 'number' => 'X1', 'company' => 'DHL' ) ) );
	}
}
foreach ( array( 'update-post-seo' => array( 'post_id' => 501, 'noindex' => true, 'canonical' => 'https://sitio.test/x', 'schema_type' => 'FAQPage', 'title' => 'T', 'pillar' => true, 'related_pillar' => 501, 'focus_keyword' => 'x' ), 'revert-post-seo' => array( 'post_id' => 501 ), 'create-redirection' => array( 'source' => '/vieja/', 'target' => '/nueva/', 'comparison' => 'start', 'code' => 301 ) ) as $n => $in ) $matrix[] = array( array( 'name' => 'digitalisimo-seo/' . $n, 'label' => $n, 'schema' => array(), 'annotations' => array() ), $in );
foreach ( array( 'elementor/publish-document', 'elementor/update-page-settings', 'elementor/build-composition', 'elementor/manage-elements', 'elementor/create-preview-link', 'elementor/manage-classes', 'elementor/manage-default-styles', 'elementor/manage-global-variable', 'elementor/reorder-classes', 'elementor/manage-component', 'elementor/manage-site-parts', 'elementor/create-page', 'digitalisimo-sales/create-page', 'acme/raro' ) as $n ) {
	$matrix[] = array( array( 'name' => $n, 'label' => 'Acme: limpiar registros', 'schema' => array(), 'annotations' => array() ), array( 'post_id' => 501, 'title' => 'Oferta', 'mode' => 'patch', 'operations' => array( array( 'action' => 'delete', 'tag' => 'h2' ), array( 'action' => 'update', 'tag' => 'h6', 'css' => 'font-family: var(--e-global-typography-primary-font-family); color: #ff0000;', 'mode' => 'patch', 'type' => 'global-size-variable', 'value' => '24px', 'label' => 'x' ) ), 'settings' => array( 'post_status' => 'publish' ), 'order' => array( 'g-1', 'g-2' ), 'email' => 'ana@sitio.test' ) );
}
$seen = 0;
foreach ( $matrix as list( $e, $in ) ) {
	foreach ( array( 'write', 'destructive' ) as $kind ) {
		$card = $C::build( $e, $in, $kind );
		$clean( $card, 'T4 ' . $e['name'] . ' · ' . ( $in['action'] ?? '' ) );
		check( count( $card['details'] ) <= 13, 'T4: «Ver detalles» es una lista corta en ' . $e['name'] . ' (' . count( $card['details'] ) . ' filas)' );
		foreach ( $card['details'] as $row ) {
			check( is_array( $row ) && is_string( $row[0] ?? null ) && is_string( $row[1] ?? null ) && '' !== $row[1] && ( ! isset( $row[2] ) || preg_match( '/^#[0-9a-f]{6}$/', $row[2] ) ), 'T4: cada fila es «etiqueta, valor» (y una muestrita de color, si la hay): ' . json_encode( $row, JSON_UNESCAPED_UNICODE ) );
			check( ! preg_match( '/\b(77|501|abc123)\b/', $row[0] . ' ' . $row[1] ), 'T4: sin números internos en ' . $e['name'] . ': ' . json_encode( $row, JSON_UNESCAPED_UNICODE ) );
			check( false === strpos( $row[1], 'x1' ), 'T4: una clave nunca se ve: ' . json_encode( $row, JSON_UNESCAPED_UNICODE ) );
		}
		if ( preg_match( '/Ver detalles/u', $card['text'] ) ) check( (bool) array_filter( $card['details'], function ( $r ) { return '' !== $r[0]; } ), 'T4: si la frase manda a «Ver detalles», ahí hay algo que ver: ' . $card['text'] );
		++$seen;
	}
}
check( $seen >= 140, "T4: se revisaron {$seen} tarjetas" );

/* ---------------- T5: la pantalla, lo guardado y los textos ---------------- */
// Una acción guardada con las filas de antes («Herramienta», «Partes › #1 › …») sale llana.
$old = array( 'id' => 'o1', 'kind' => 'write', 'call' => array( 'ability' => 'elementor/manage-default-styles', 'input' => $input ), 'created' => time(), 'card' => array( 'text' => 'Voy a cambiar los estilos generales de tu sitio: se nota en todas las páginas que los usan.', 'undo' => false, 'final' => '', 'ack' => false, 'ack_label' => '', 'warnings' => array(), 'details' => array( array( 'Herramienta', 'Manage default styles' ), array( 'Partes › #1 › Qué hace', 'cambiar (update)' ), array( 'Partes › #1 › Tag', 'h1' ) ) ) );
$view = Digitalisimo_AI_Assistant::action_view( $old, $styles );
check( 'Títulos principales: letra Lato, delgada' === ( $view['details'][0][0] ?? '' ) . ': ' . ( $view['details'][0][1] ?? '' ) && 4 === count( $view['details'] ), 'T5: una acción guardada con las filas de antes se muestra llana: ' . json_encode( $view['details'], JSON_UNESCAPED_UNICODE ) );
// Formas de pago y ajustes de la tienda, en español.
$settings = $entry( 'digitalisimo-woo/store-settings', Woo::definition( 'store-settings', 'read' ) );
$card     = $C::build( $settings, array( 'action' => 'update', 'resource' => 'payment_gateway', 'gateway_id' => 'paypal', 'data' => array( 'settings' => array( 'email' => 'otro@dominio.test', 'api_password' => 'x1', 'brand_style' => 'gold' ) ) ), 'destructive' );
check( false !== strpos( $card['text'], 'el correo a «otro@dominio.test»' ) && false !== strpos( $card['text'], 'una clave a un valor nuevo (oculto)' ) && false !== strpos( $card['text'], 'otro ajuste a «gold»' ) && false === strpos( $card['text'], 'x1' ), 'T5: los ajustes de una forma de pago, en español: ' . $card['text'] );
check( array( 'Correo de «PayPal»: «otro@dominio.test»', 'Clave de «PayPal»: (oculto)', 'Otro ajuste de «PayPal»: «gold»' ) === $rows( $card ), 'T5: y en «Ver detalles»: ' . json_encode( $card['details'], JSON_UNESCAPED_UNICODE ) );
$card = $C::build( $settings, array( 'action' => 'update', 'resource' => 'setting', 'group_id' => 'general', 'setting_id' => 'woocommerce_currency', 'data' => array( 'value' => 'USD' ) ), 'destructive' );
check( 'Voy a cambiar la moneda de tu tienda a «USD».' === $card['text'] && array( 'Moneda de tu tienda: «USD»' ) === $rows( $card ), 'T5: un ajuste de la tienda con su nombre en español: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$card = $C::build( $settings, array( 'action' => 'update', 'resource' => 'setting', 'group_id' => 'products', 'setting_id' => 'woocommerce_placeholder_image', 'data' => array( 'value' => '12' ) ), 'destructive' );
check( 'Voy a cambiar un ajuste de tu tienda a «12».' === $card['text'], 'T5: un ajuste sin nombre conocido no se dice en inglés: ' . $card['text'] );
$hosting = $entry( 'digitalisimo-hosting/settings', Hosting::definition( Hosting::TOOLS[0] ) );
$card    = $C::build( $hosting, array( 'action' => 'update', 'data' => array( 'renewal_days' => 30, 'grace_days' => 5 ) ), 'destructive' );
check( 'Voy a cambiar 2 ajustes de la venta de dominios y hosting de tu sitio.' === $card['text'] && array( '2 ajustes' ) === $rows( $card ), 'T5: los ajustes de Hosting sin sus claves: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
// La frase no manda a «Ver detalles» lo que ahí no se muestra; un texto largo sí se ve completo ahí.
$card = $C::build( $products, array( 'action' => 'create', 'data' => array( 'name' => 'Bomba', 'regular_price' => '100', 'meta_data' => array(), 'type' => 'simple' ) ), 'write' );
check( false === strpos( $card['text'], 'Ver detalles' ) && false !== strpos( $card['text'], '(con 2 datos más)' ), 'T5: lo que la frase no nombra se cuenta sin mandar a «Ver detalles»: ' . $card['text'] );
$long = str_repeat( 'Bomba sumergible de acero para pozo profundo. ', 8 );
$card = $C::build( $products, array( 'action' => 'update', 'product_id' => 77, 'data' => array( 'description' => '<p>' . $long . '</p>' ) ), 'write' );
check( false !== strpos( $card['text'], '(completo en «Ver detalles»)' ) && false !== strpos( implode( ' ', $rows( $card ) ), trim( $long ) ), 'T5: un texto largo se ve completo en «Ver detalles», sin etiquetas: ' . json_encode( $card['details'], JSON_UNESCAPED_UNICODE ) );
$odd  = array( 'name' => 'acme/cosas', 'label' => 'Acme: limpiar registros', 'schema' => array(), 'annotations' => array() );
$card = $C::build( $odd, array( 'mode' => 'x', 'flag_q' => 1 ), 'destructive' );
check( false === strpos( $card['text'], 'Ver detalles' ) && array( '2 datos' ) === $rows( $card ) && $card['ack'] && 'Sí, entiendo y quiero hacerlo.' === $card['ack_label'], 'T5: lo desconocido que no se puede mostrar no manda a «Ver detalles» ni dice que se revisó: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$card = $C::build( $odd, array( 'name' => 'Lista', 'email' => 'ana@sitio.test' ), 'destructive' );
check( false !== strpos( $card['text'], 'Ver detalles' ) && array( 'Nombre: «Lista»', 'Correo: «ana@sitio.test»' ) === $rows( $card ) && 'Sí, revisé los detalles y quiero hacerlo.' === $card['ack_label'], 'T5: lo desconocido que sí se puede mostrar: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$card = $C::build( $products, array( 'action' => 'update', 'product_id' => 77, 'data' => array( 'name' => "Bomba\u{202E}gnalaB" ) ), 'write' );
check( preg_grep( '/letras invisibles/u', $card['warnings'] ) && ! preg_grep( '/Ver detalles/u', $card['warnings'] ) && false !== strpos( implode( ' ', $rows( $card ) ), '⟨U+202E⟩' ), 'T5: las letras invisibles se avisan y se ven marcadas: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
// Los textos fijos de la pantalla.
$ui = (string) file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/assets/assistant/assistant.js' );
check( false === strpos( $ui, 'Esto lo propuse después de leer textos de tu sitio' ) && false !== strpos( $ui, 'Revisa abajo qué voy a cambiar antes de decir que sí.' ), 'T5: el aviso amarillo, más llano' );
$card_src = preg_replace( array( '#/\*.*?\*/#s', '#^\s*//.*$#m' ), '', (string) file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant-card.php' ) );
check( ! preg_match( "/'Partes'|'Qué hace'|'Herramienta'|DETAIL_NAMES|ACTION_NAMES|'#' \\./u", $card_src ), 'T5: la clase de la tarjeta ya no arma las filas de antes' );

echo "Tarjeta del Asistente en español llano: $checks comprobaciones correctas.\n";
