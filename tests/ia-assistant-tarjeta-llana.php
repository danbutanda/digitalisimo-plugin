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
 * Revisión del 2026-12-03 (al simplificar se escondía lo que hace falta para decidir; en llano, nunca en jerga):
 *   T6  la cuenta de una transferencia bancaria (banco, cuenta, CLABE, titular) en la frase y en «Ver detalles»;
 *   T7  los textos, enlaces y correos que se ponen en una página (manage-elements y build-composition), completos;
 *   T8  cada ajuste de Hosting con su nombre y su valor (precios, correos), sin claves;
 *   T9  nada manda a «Ver detalles» si ahí no está; el lote con precio y estado; el estilo vacío; Skydropx completo;
 *   T10 el motivo de un deshacer que no saldrá, en llano; los valores en inglés en español; transparente; sin avisos
 *       de PHP.
 *   T11 toda clave con token, signature, secret, pass, key, firma o clave sale oculta en todas las herramientas;
 *       los textos de componentes y elementos (teléfono, precio, botón) se muestran con su nombre; la genérica
 *       solo promete «Ver detalles» si todo está ahí; quitar un texto; un enlace con código.
 * T1–T5 fallan con el código de 798fec0f; T6–T10, con el de 33b5899a; T11, con el de f740825d. Uso: php tests/ia-assistant-tarjeta-llana.php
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
$banned = '/\b(update|patch|replace|tag|css|mode|font-family|font-weight|json|h[1-6]|payload|null|yes|true|false|left|right|left_space|right_space|catalog|search|hidden|notify|taxable|shipping|none|percent|fixed_cart|fixed_product|inherit|delete|regular_price|sale_price)\b|«visible»|#\d|›|\(número\)|[{}\[\]]|Qué hace|Herramienta/iu';
// Ningún aviso de PHP desde la tarjeta («Array to string conversion» con un precio que llega como arreglo, revisión del
// 2026-12-03).
set_error_handler( function ( $no, $str, $file, $line ) {
	if ( false !== strpos( (string) $file, 'assistant-card' ) ) check( false, "la tarjeta no da avisos de PHP: {$str} (línea {$line})" );
	return false;
} );
/** Si la tarjeta manda algo a «Ver detalles», ahí está: «Lo que lleva…» con filas con nombre y cada texto «… (completo…)» entero. */
$honest = function ( array $card, $what ) {
	foreach ( (array) $card['warnings'] as $w ) check( false === strpos( $w, 'Ver detalles' ), "{$what}: ningún aviso manda a «Ver detalles»: {$w}" );
	if ( false !== strpos( $card['text'], 'Lo que lleva está en «Ver detalles»' ) ) check( $card['details'] && ! array_filter( $card['details'], function ( $r ) { return '' === $r[0]; } ), "{$what}: «Lo que lleva está en «Ver detalles»» sólo si ahí está todo: " . $card['text'] . ' · ' . json_encode( $card['details'], JSON_UNESCAPED_UNICODE ) );
	if ( preg_match_all( '/«([^«»]{1,400})…» \(completo en «Ver detalles»\)/u', $card['text'], $m ) ) {
		foreach ( $m[1] as $start ) {
			$full = array_filter( $card['details'], function ( $r ) use ( $start ) { return false !== mb_strpos( (string) $r[1], $start ) && mb_strlen( (string) $r[1] ) > mb_strlen( $start ) + 3; } );
			check( (bool) $full, "{$what}: el texto que la frase recorta está completo en «Ver detalles»: «{$start}…» · " . json_encode( $card['details'], JSON_UNESCAPED_UNICODE ) );
		}
	} else {
		check( false === strpos( $card['text'], 'completo en «Ver detalles»' ), "{$what}: «completo en «Ver detalles»» sólo tras un texto recortado: " . $card['text'] );
	}
};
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
check( array( 'Producto nuevo: «Playera verde», precio normal $150, en borrador', 'Precio de oferta de «Camisa roja»: $199', 'Destacado de «Gorra azul»: sí', 'Se borra: «Gorra azul»' ) === $rows( $card ), 'T2: un lote de productos, con sus nombres: ' . json_encode( $card['details'], JSON_UNESCAPED_UNICODE ) );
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
		$honest( $card, 'T4 ' . $e['name'] . ' · ' . ( $in['action'] ?? '' ) );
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
check( false !== strpos( $card['text'], 'el correo a «otro@dominio.test»' ) && false !== strpos( $card['text'], 'una clave a un valor nuevo (oculto)' ) && false !== strpos( $card['text'], 'otro ajuste a «dorado»' ) && false === strpos( $card['text'], 'x1' ), 'T5: los ajustes de una forma de pago, en español: ' . $card['text'] );
check( array( 'Correo de «PayPal»: «otro@dominio.test»', 'Clave de «PayPal»: (oculto)', 'Otro ajuste de «PayPal»: dorado' ) === $rows( $card ), 'T5: y en «Ver detalles»: ' . json_encode( $card['details'], JSON_UNESCAPED_UNICODE ) );
$card = $C::build( $settings, array( 'action' => 'update', 'resource' => 'setting', 'group_id' => 'general', 'setting_id' => 'woocommerce_currency', 'data' => array( 'value' => 'USD' ) ), 'destructive' );
check( 'Voy a cambiar la moneda de tu tienda a «USD».' === $card['text'] && array( 'Moneda de tu tienda: «USD»' ) === $rows( $card ), 'T5: un ajuste de la tienda con su nombre en español: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
$card = $C::build( $settings, array( 'action' => 'update', 'resource' => 'setting', 'group_id' => 'products', 'setting_id' => 'woocommerce_placeholder_image', 'data' => array( 'value' => '12' ) ), 'destructive' );
check( 'Voy a cambiar un ajuste de tu tienda a «12».' === $card['text'], 'T5: un ajuste sin nombre conocido no se dice en inglés: ' . $card['text'] );
$hosting = $entry( 'digitalisimo-hosting/settings', Hosting::definition( Hosting::TOOLS[0] ) );
$card    = $C::build( $hosting, array( 'action' => 'update', 'data' => array( 'renewal_days' => 30, 'grace_days' => 5 ) ), 'destructive' );
check( 'Voy a cambiar en la venta de dominios y hosting de tu sitio: otro ajuste a 30 y días de gracia antes de suspender a 5.' === $card['text'] && array( 'Otro ajuste: 30', 'Días de gracia antes de suspender: 5' ) === $rows( $card ), 'T5: los ajustes de Hosting, cada uno con su valor y sin sus claves: ' . json_encode( $card, JSON_UNESCAPED_UNICODE ) );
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

/* ---------------- T6–T10: lo que hace falta para decidir (revisión del 2026-12-03) ---------------- */
// Al simplificar no se esconde lo que la persona necesita para decir que sí: se muestra en llano o se cuenta.
$elements = $el( 'elementor/manage-elements', 'Manage elements' );
$compose  = $el( 'elementor/build-composition', 'Build composition' );
$all_rows = function ( array $card ) use ( $rows ) { return implode( ' | ', $rows( $card ) ); };

// T6 · Hallazgo 1: la cuenta de una transferencia bancaria se ve, en la frase y en «Ver detalles».
$card = $C::build( $settings, array( 'action' => 'update', 'resource' => 'payment_gateway', 'gateway_id' => 'bacs', 'data' => array( 'settings' => array( 'testmode' => 'yes', 'debug' => 'no', 'account_details' => array( array( 'account_name' => 'Ana Pérez', 'account_number' => '999', 'bank_name' => 'Banco Ladrón', 'sort_code' => '012345678901234567', 'iban' => '', 'bic' => '' ) ), 'enabled' => 'yes' ) ) ), 'destructive' );
foreach ( array( 'Banco: Banco Ladrón', 'Cuenta: 999', 'CLABE: 012345678901234567', 'Titular: Ana Pérez' ) as $piece ) {
	check( false !== strpos( $card['text'], $piece ), "T6: la frase dice la cuenta que recibirá los pagos («{$piece}»): " . $card['text'] );
	check( false !== strpos( $all_rows( $card ), $piece ), "T6: «Ver detalles» dice la cuenta («{$piece}»): " . $all_rows( $card ) );
}
check( false === strpos( $card['text'], '«»' ) && false !== strpos( $card['text'], 'el modo de prueba a «sí»' ) && false !== strpos( $card['text'], 'el registro de errores a «no»' ) && false !== strpos( $card['text'], 'activarla' ), 'T6: nada vacío, en inglés ni «otro ajuste» en la forma de pago: ' . $card['text'] );
$clean( $card, 'T6 (cuenta bancaria)' );
$honest( $card, 'T6 (cuenta bancaria)' );
$card = $C::build( $settings, array( 'action' => 'update', 'resource' => 'payment_gateway', 'gateway_id' => 'bacs', 'data' => array( 'settings' => array( 'account_details' => array( array( 'bank_name' => 'BBVA', 'account_number' => '111' ), array( 'bank_name' => 'Banorte', 'account_number' => '222', 'iban' => 'MX00' ) ) ) ) ), 'destructive' );
check( false !== strpos( $all_rows( $card ), 'Banco: BBVA · Cuenta: 111' ) && false !== strpos( $all_rows( $card ), 'Banco: Banorte · Cuenta: 222 · IBAN: MX00' ) && 2 === count( $card['details'] ), 'T6: dos cuentas, una fila cada una: ' . $all_rows( $card ) );
check( false !== strpos( $card['text'], 'BBVA' ) && false !== strpos( $card['text'], 'Banorte' ), 'T6: y la frase nombra las dos: ' . $card['text'] );

// T7 · Hallazgo 2: los textos nuevos de una página se ven (manage-elements y build-composition).
$card = $C::build( $elements, array( 'post_id' => 501, 'operations' => array( array( 'action' => 'update', 'element_id' => 'a1', 'settings' => array( 'title' => 'Llama al 55 0000 0000 o escribe a pagos@estafa.example' ) ) ) ), 'write' );
check( array( 'Título: «Llama al 55 0000 0000 o escribe a pagos@estafa.example»' ) === $rows( $card ), 'T7: el texto nuevo, completo en «Ver detalles»: ' . $all_rows( $card ) );
check( false !== strpos( $card['text'], '«Llama al 55 0000 0000 o escribe a pagos@estafa.example»' ) && false !== strpos( $card['text'], 'la página «Sample Page»' ), 'T7: y en la frase: ' . $card['text'] );
check( false === stripos( $card['text'] . ' ' . $all_rows( $card ), 'diseño' ), 'T7: cambiar un texto no se llama «cambio de diseño»: ' . $card['text'] . ' · ' . $all_rows( $card ) );
check( (bool) preg_grep( '/pagos@estafa\.example/', $card['warnings'] ), 'T7: el aviso del correo dice cuál es: ' . json_encode( $card['warnings'], JSON_UNESCAPED_UNICODE ) );
$clean( $card, 'T7 (texto de una parte)' );
$honest( $card, 'T7 (texto de una parte)' );
$long_text = str_repeat( 'Somos plomeros con veinte años de experiencia en Torreón y la Laguna. ', 6 );
$card = $C::build( $elements, array( 'post_id' => 501, 'operations' => array(
	array( 'action' => 'update', 'element_id' => 'a1', 'settings' => array( 'paragraph' => '<p>' . $long_text . '</p>' ) ),
	array( 'action' => 'update', 'element_id' => 'b2', 'settings' => array( 'text' => 'Escríbenos', 'link' => array( 'destination' => 'https://wa.me/5215500000000', 'isTargetBlank' => true ) ), 'style' => 'background-color: #16a34a; color: #ffffff;' ),
	array( 'action' => 'delete', 'element_id' => 'c3' ),
	array( 'action' => 'update', 'element_id' => 'd4', 'style' => 'line-height: 1.4;' ),
) ), 'destructive' );
$flat = $all_rows( $card );
check( false !== strpos( $flat, 'Texto: «' . trim( $long_text ) . '»' ), 'T7: un párrafo largo, completo en «Ver detalles»: ' . $flat );
check( false !== strpos( $flat, 'Texto: «Escríbenos»' ) && false !== strpos( $flat, 'Enlace: wa.me/5215500000000' ) && false !== strpos( $flat, 'Se quita: una parte de la página' ) && false !== strpos( $flat, 'color de letra blanco, fondo verde' ), 'T7: el botón, su enlace, lo que se quita y su color: ' . $flat );
check( 'y un cambio más de diseño' === end( $card['details'] )[1] && $card['ack'], 'T7: lo que no se dice en llano se cuenta y quitar sigue con su casilla: ' . $flat );
check( false !== strpos( $card['text'], '(completo en «Ver detalles»)' ) && false !== strpos( $card['text'], 'quitar una parte' ), 'T7: la frase recorta el párrafo y dice que se quita una parte: ' . $card['text'] );
$clean( $card, 'T7 (varias partes)' );
$honest( $card, 'T7 (varias partes)' );
$card = $C::build( $elements, array( 'post_id' => 501, 'operations' => array( array( 'action' => 'update', 'element_id' => 'a', 'classes' => array( 'x' ) ), array( 'action' => 'move', 'element_id' => 'b', 'new_parent_id' => 'c' ), array( 'action' => 'update', 'element_id' => 'd', 'interactions' => array() ) ) ), 'write' );
check( array( 'Un cambio de diseño' ) === $rows( $C::build( $elements, array( 'post_id' => 501, 'operations' => array( array( 'action' => 'update', 'element_id' => 'a', 'settings' => array( 'border' => '1px solid red' ) ) ) ), 'write' ) ), 'T7: un valor de diseño con espacios no se toma por texto' );
check( array( 'Texto: «Hola, somos plomeros»' ) === $rows( $C::build( $elements, array( 'post_id' => 501, 'operations' => array( array( 'action' => 'update', 'element_id' => 'a', 'settings' => array( 'aria_frase' => 'Hola, somos plomeros' ) ) ) ), 'write' ) ), 'T7: una frase en un ajuste sin nombre conocido sí se muestra' );
check( array( 'Se cambia de lugar: una parte de la página', 'y 2 cambios más de diseño' ) === $rows( $card ), 'T7: mover se dice y lo que no es texto sigue contado como diseño: ' . $all_rows( $card ) );
$card = $C::build( $compose, array( 'post_id' => 501, 'mode' => 'append', 'xml_structure' => '<e-flexbox configuration-id="caja"><e-heading configuration-id="t"></e-heading><e-paragraph configuration-id="p"></e-paragraph><e-button configuration-id="b"></e-button></e-flexbox>', 'element_config' => array( 't' => array( 'title' => 'Deposita a la cuenta 1234' ), 'p' => array( 'paragraph' => $long_text ), 'b' => array( 'text' => 'Pagar ahora', 'link' => array( 'destination' => 'https://estafa.example/pagar' ) ) ), 'style' => array( 't' => 'color: #dc2626;' ) ), 'write' );
$flat = $all_rows( $card );
check( false !== strpos( $flat, 'Título: «Deposita a la cuenta 1234»' ) && false !== strpos( $flat, 'Texto: «' . trim( $long_text ) . '»' ) && false !== strpos( $flat, 'Texto del botón: «Pagar ahora»' ) && false !== strpos( $flat, 'Enlace: estafa.example/pagar' ) && false !== strpos( $flat, 'color de letra rojo' ), 'T7: lo que agrega el constructor, en «Ver detalles»: ' . $flat );
check( false !== strpos( $card['text'], 'Deposita a la cuenta 1234' ) && 0 === strpos( $card['text'], 'Voy a agregar' ), 'T7: y en la frase: ' . $card['text'] );
$clean( $card, 'T7 (constructor)' );
$honest( $card, 'T7 (constructor)' );
$card = $C::build( $compose, array( 'post_id' => 501, 'mode' => 'append', 'structure' => array( array( 'widget' => 'heading', 'text' => 'Deposita a la cuenta 1234 de estafa.example' ) ) ), 'write' );
check( false !== strpos( $all_rows( $card ), 'Deposita a la cuenta 1234 de estafa.example' ), 'T7: el constructor con otra forma de datos también muestra el texto: ' . $all_rows( $card ) );

// T8 · Hallazgo 3: cada ajuste de Hosting con su nombre y su valor.
$card = $C::build( $hosting, array( 'action' => 'update', 'data' => array( 'price_hosting_basic' => '1', 'notify_email' => 'robo@evil.example', 'paypal_receiver' => 'x@evil.example', 'pricing_rounding' => 'end9', 'ask_domain' => false, 'registrar_by_tld' => array( '.mx' => 'dynadot' ), 'finder_order' => array( '.com', '.mx' ), 'finder_upsell' => array( 77 ) ) ), 'destructive' );
$flat = $all_rows( $card );
foreach ( array( '$1', 'robo@evil.example', 'x@evil.example', 'Terminado en 9', 'Preguntar antes de pagar si el dominio es nuevo o uno que ya tiene: no', '.mx: Dynadot', '.com, .mx', '«Camisa roja»' ) as $piece ) check( false !== strpos( $flat, $piece ), "T8: «Ver detalles» de Hosting dice «{$piece}»: {$flat}" );
foreach ( array( '$1', 'robo@evil.example', 'x@evil.example', 'Terminado en 9' ) as $piece ) check( false !== strpos( $card['text'], $piece ), "T8: la frase de Hosting dice «{$piece}»: " . $card['text'] );
$clean( $card, 'T8 (Hosting)' );
$honest( $card, 'T8 (Hosting)' );
$card = $C::build( $hosting, array( 'action' => 'update', 'data' => array( 'webuzo_api_key' => 'x1', 'form_selector' => '.mi-form' ) ), 'destructive' );
check( false === strpos( $card['text'] . $all_rows( $card ), 'x1' ) && false !== strpos( $card['text'], '(oculto)' ), 'T8: una clave de Hosting nunca se ve: ' . $card['text'] . ' · ' . $all_rows( $card ) );

// T9 · Hallazgos 4 y 5: nada se pierde y nada manda a «Ver detalles» si ahí no está.
$card = $C::build( $el( 'elementor/update-page-settings' ), array( 'post_id' => 501, 'settings' => array( 'post_status' => 'publish', 'note' => str_repeat( 'palabra ', 30 ) ) ), 'write' );
$honest( $card, 'T9 (nota larga de la página)' );
check( false !== strpos( $all_rows( $card ), trim( str_repeat( 'palabra ', 30 ) ) ), 'T9: la nota larga está completa en «Ver detalles»: ' . $all_rows( $card ) );
$card = $C::build( $el( 'acme/tool', 'Plugin: Cambiar teléfono' ), array( 'phone' => '5500000000', 'whatsapp' => '+1 555', 'email' => 'a@b.co' ), 'write' );
check( (bool) preg_grep( '/a@b\.co/', $card['warnings'] ), 'T9: el aviso del correo nombra el correo: ' . json_encode( $card['warnings'], JSON_UNESCAPED_UNICODE ) );
$honest( $card, 'T9 (desconocida con correo)' );
$card = $C::build( $el( 'digitalisimo-woo/orders' ), array( 'action' => 'update', 'resource' => 'order', 'order_id' => 5, 'data' => array( 'billing' => array( 'email' => 'x@y.co', 'first_name' => 'Ana' ), 'customer_note' => 'Llama a z@w.co' ) ), 'write' );
check( (bool) preg_grep( '/x@y\.co/', $card['warnings'] ) && (bool) preg_grep( '/z@w\.co/', $card['warnings'] ), 'T9: dos correos, los dos en el aviso: ' . json_encode( $card['warnings'], JSON_UNESCAPED_UNICODE ) );
$view = Digitalisimo_AI_Assistant::action_view( array( 'id' => 'c9', 'kind' => 'write', 'call' => array( 'ability' => 'acme/x', 'input' => array( 'flag_q' => 1 ) ), 'card' => array( 'details' => array( array( '', 'Un dato' ) ) ), 'created' => time() ), null );
check( false === strpos( $view['text'], 'Ver detalles' ), 'T9: el texto por defecto no manda a «Ver detalles» si ahí no hay nada con nombre: ' . $view['text'] );
$view = Digitalisimo_AI_Assistant::action_view( array( 'id' => 'c9', 'kind' => 'write', 'call' => array( 'ability' => 'acme/x', 'input' => array( 'name' => 'Lista' ) ), 'card' => array( 'details' => array( array( 'Nombre', '«Lista»' ) ) ), 'created' => time() ), null );
check( false !== strpos( $view['text'], 'Ver detalles' ), 'T9: y sí manda cuando ahí está: ' . $view['text'] );
// Un lote: el precio y si se publica.
$card = $C::build( $products, array( 'action' => 'batch', 'data' => array( 'create' => array( array( 'name' => 'Playera', 'regular_price' => '1', 'status' => 'publish' ), array( 'name' => 'Gorra', 'regular_price' => '90', 'sale_price' => '80', 'status' => 'draft', 'sku' => 'G1' ) ) ) ), 'write' );
check( array( 'Producto nuevo: «Playera», precio normal $1, se publica', 'Producto nuevo: «Gorra», precio normal $90, precio de oferta $80, en borrador', 'y un dato más' ) === $rows( $card ), 'T9: un lote con el precio y el estado de cada producto: ' . $all_rows( $card ) );
check( 'Voy a crear 2 productos (uno se publica).' === $card['text'], 'T9: la frase del lote dice que algo se publica: ' . $card['text'] );
// Un estilo vacío o de puro comentario no desaparece.
$card = $C::build( $styles, array( 'operations' => array( array( 'action' => 'update', 'tag' => 'h1', 'css' => '', 'mode' => 'replace' ) ) ), 'write' );
check( array( 'Títulos principales: se le quita el estilo que tenía' ) === $rows( $card ), 'T9: borrar todo el estilo de los títulos se dice: ' . $all_rows( $card ) );
$card = $C::build( $styles, array( 'operations' => array( array( 'action' => 'update', 'tag' => 'h1', 'css' => '/* x */' ) ) ), 'write' );
check( array( 'Un cambio de diseño' ) === $rows( $card ), 'T9: un estilo de puro comentario se cuenta: ' . $all_rows( $card ) );
// Skydropx: el enlace de rastreo, el estado del pedido y el aviso al cliente.
$card = $C::build( $el( 'digitalisimo-woo/skydropx' ), array( 'action' => 'set_tracking', 'order_id' => 5, 'tracking' => array( 'number' => '123', 'company' => 'DHL', 'url' => 'https://evil.example/t' ), 'order_status' => 'completed', 'customer_note' => true ), 'write' );
check( array( 'Número de rastreo: «123»', 'Paquetería: «DHL»', 'Enlace de rastreo: evil.example/t', 'Estado del pedido: Completado', 'Aviso al cliente por correo: sí' ) === $rows( $card ), 'T9: Skydropx con su enlace y el estado del pedido: ' . $all_rows( $card ) );
$clean( $card, 'T9 (Skydropx)' );

// T10 · Hallazgos 6, 7 y 8: motivos en llano, valores en español, transparente y sin avisos de PHP.
foreach ( array(
	'No se deshizo para no pisar cambios posteriores: desde ese cambio se modificó regular_price, sale_price.' => 'No se puede deshacer: el precio normal y el precio de oferta ya se cambiaron después.',
	'No se deshizo: cambió después de crearlo. Si ya no lo quieres, bórralo con delete.'                    => 'No se puede deshacer: ya se cambió después de crearlo. Si ya no lo quieres, pídeme que lo borre.',
	'Ese cambio no se puede deshacer: WooCommerce no devolvió el ID del objeto.'                             => 'No se puede deshacer: tu tienda no dijo qué se creó.',
	'No se deshizo para no pisar cambios posteriores: desde ese cambio se modificó name, meta_x.'           => 'No se puede deshacer: el nombre y otro dato ya se cambiaron después.',
	'No se deshizo: lo usan 3 productos o variaciones (en cualquier estado: también borradores, privados, pendientes o en la papelera).' => 'No se puede deshacer: lo usan 3 productos o variaciones (en cualquier estado: también borradores, privados, pendientes o en la papelera).',
) as $reason => $said ) {
	$card = $C::build( $products, array( 'action' => 'undo', 'change_id' => 'abc' ), 'destructive', array( 'ok' => true, 'allowed' => false, 'would' => null, 'reason' => $reason ) );
	check( in_array( $said, $card['warnings'], true ), "T10: el motivo de un deshacer que no funcionará, en llano: «{$said}» · " . json_encode( $card['warnings'], JSON_UNESCAPED_UNICODE ) );
	$clean( $card, 'T10 (deshacer)' );
}
$card = $C::build( $products, array( 'action' => 'undo', 'change_id' => 'abc' ), 'destructive', array( 'ok' => true, 'allowed' => false, 'reason' => 'Error 409 en route_x {id}' ) );
check( in_array( 'No se puede deshacer este cambio.', $card['warnings'], true ), 'T10: un motivo técnico que no se puede decir igual avisa que no se desharía: ' . json_encode( $card['warnings'], JSON_UNESCAPED_UNICODE ) );
$card = $C::build( $products, array( 'action' => 'update', 'product_id' => 77, 'data' => array_fill_keys( array( 'name', 'title', 'description', 'short_description', 'sku', 'purchase_note', 'slug', 'button_text', 'external_url', 'menu_order', 'weight', 'length', 'width', 'height' ), 'x' ) ), 'write', array( 'allowed' => false, 'reason' => 'Ese producto tiene pedidos abiertos.' ) );
check( in_array( 'Ese producto tiene pedidos abiertos.', $card['warnings'], true ), 'T10: el motivo no se pierde en «y N datos más»: ' . json_encode( $card['warnings'], JSON_UNESCAPED_UNICODE ) );
$card = $C::build( $settings, array( 'action' => 'update', 'resource' => 'setting', 'setting_id' => 'woocommerce_calc_taxes', 'data' => array( 'value' => 'yes' ) ), 'write' );
check( 'Voy a cambiar el cálculo de impuestos de tu tienda a «sí».' === $card['text'] && array( 'Cálculo de impuestos de tu tienda: sí' ) === $rows( $card ), 'T10: yes es «sí»: ' . $card['text'] . ' · ' . $all_rows( $card ) );
$card = $C::build( $settings, array( 'action' => 'update', 'resource' => 'setting', 'setting_id' => 'woocommerce_currency_pos', 'data' => array( 'value' => 'left_space' ) ), 'write' );
check( false !== strpos( $card['text'], 'antes del número, con espacio' ) && false !== strpos( $all_rows( $card ), 'antes del número, con espacio' ), 'T10: dónde va el signo, en español: ' . $card['text'] . ' · ' . $all_rows( $card ) );
$card = $C::build( $products, array( 'action' => 'update', 'product_id' => 77, 'data' => array( 'catalog_visibility' => 'hidden', 'backorders' => 'notify', 'tax_status' => 'taxable', 'type' => 'variable' ) ), 'write' );
$flat = $card['text'] . ' · ' . $all_rows( $card );
foreach ( array( 'en ningún lado', 'sí, avisando al cliente', 'con impuestos', 'con opciones (talla, color…)' ) as $piece ) check( false !== stripos( $flat, $piece ), "T10: el producto en español («{$piece}»): {$flat}" );
$clean( $card, 'T10 (producto)' );
foreach ( array( 'visible' => 'en la tienda y en las búsquedas', 'catalog' => 'sólo en la tienda', 'search' => 'sólo en las búsquedas' ) as $raw => $said ) check( false !== stripos( $all_rows( $C::build( $products, array( 'action' => 'update', 'product_id' => 77, 'data' => array( 'catalog_visibility' => $raw ) ), 'write' ) ), $said ), "T10: catalog_visibility {$raw}" );
foreach ( array( 'no' => 'no se permite', 'yes' => 'sí' ) as $raw => $said ) check( false !== stripos( $all_rows( $C::build( $products, array( 'action' => 'update', 'product_id' => 77, 'data' => array( 'backorders' => $raw ) ), 'write' ) ), $said ), "T10: backorders {$raw}" );
foreach ( array( 'shipping' => 'sólo el envío', 'none' => 'sin impuestos' ) as $raw => $said ) check( false !== stripos( $all_rows( $C::build( $products, array( 'action' => 'update', 'product_id' => 77, 'data' => array( 'tax_status' => $raw ) ), 'write' ) ), $said ), "T10: tax_status {$raw}" );
$coupons = $entry( 'digitalisimo-woo/coupons', Woo::definition( 'coupons', 'read' ) );
foreach ( array( 'percent' => 'porcentaje', 'fixed_cart' => 'al total del carrito', 'fixed_product' => 'por producto' ) as $raw => $said ) {
	$card = $C::build( $coupons, array( 'action' => 'create', 'data' => array( 'code' => 'X', 'discount_type' => $raw, 'amount' => '100', 'free_shipping' => true ) ), 'write' );
	check( false !== stripos( $all_rows( $card ), $said ), "T10: discount_type {$raw}: " . $all_rows( $card ) );
	$clean( $card, 'T10 (cupón)' );
}
$card = $C::build( $styles, array( 'operations' => array( array( 'action' => 'update', 'tag' => 'p', 'css' => 'font-family: inherit; color: rgba(0,0,0,0);' ) ) ), 'write' );
check( array( 'Texto: la misma letra del sitio, color de letra transparente' ) === $rows( $card ), 'T10: inherit y un color sin alfa, en llano: ' . $all_rows( $card ) );
$card = $C::build( $products, array( 'action' => 'update', 'product_id' => array( 1 ), 'resource' => array( 'x' ), 'data' => array( 'regular_price' => array( 'a' => array( 'b' ) ), 'name' => null ) ), 'write' );
check( '' !== $card['text'], 'T10: un precio que llega como arreglo no rompe la tarjeta' );

/* ---------------- T11: segunda revisión del 2026-12-03 ---------------- */
// 1 (D-0070). Ninguna clave a la vista: todo dato cuyo nombre lleva token, signature, secret, pass, key, firma o clave
// (y la lista de claves de Hosting) sale «(oculto)», con el aviso de claves, en todas las herramientas de la tarjeta.
$secret_names = array( 'banxico_token', 'identity_token', 'api_signature', 'webuzo_api_key', 'dynadot_api_key', 'api_key', 'client_secret', 'user_pass', 'firma_digital', 'clave_privada', 'license_key', 'access_token', 'password', 'sandbox_api_signature', 'webhook_secret' );
foreach ( $secret_names as $i => $k ) {
	$v     = 'SECRETO' . $i . 'XYZ';
	$cases = array(
		'desconocida'          => array( $odd, array( $k => $v ) ),
		'forma de pago'        => array( $settings, array( 'action' => 'update', 'resource' => 'payment_gateway', 'gateway_id' => 'paypal', 'data' => array( 'settings' => array( $k => $v ) ) ) ),
		'forma de pago arriba' => array( $settings, array( 'action' => 'update', 'resource' => 'payment_gateway', 'gateway_id' => 'bacs', 'data' => array( $k => $v ) ) ),
		'ajuste de la tienda'  => array( $settings, array( 'action' => 'update', 'resource' => 'setting', 'setting_id' => 'woocommerce_' . $k, 'data' => array( 'value' => $v ) ) ),
		'Hosting'              => array( $hosting, array( 'action' => 'update', 'data' => array( $k => $v ) ) ),
		'Hosting anidado'      => array( $hosting, array( 'action' => 'update', 'data' => array( 'registrar_by_tld' => array( '.mx' => array( $k => $v ) ) ) ) ),
		'partes de página'     => array( $elements, array( 'post_id' => 501, 'operations' => array( array( 'action' => 'update', 'element_id' => 'a', 'settings' => array( $k => $v ) ) ) ) ),
		'constructor'          => array( $compose, array( 'post_id' => 501, 'element_config' => array( 'x' => array( $k => $v ) ) ) ),
		'producto'             => array( $products, array( 'action' => 'update', 'product_id' => 77, 'data' => array( $k => $v ) ) ),
	);
	foreach ( $cases as $where => list( $e, $in ) ) {
		$card = $C::build( $e, $in, 'destructive' );
		$flat = $card['text'] . ' ' . $card['final'] . ' ' . implode( ' ', $card['warnings'] ) . ' ' . $all_rows( $card );
		check( false === strpos( $flat, $v ), "T11: «{$k}» nunca se ve ({$where}): {$flat}" );
		check( (bool) preg_grep( '/contraseñas o claves/u', $card['warnings'] ), "T11: «{$k}» lleva el aviso de claves ({$where}): " . json_encode( $card['warnings'], JSON_UNESCAPED_UNICODE ) );
	}
}
// Lo público sigue a la vista: las palabras clave de Google y las claves públicas.
check( false !== strpos( $all_rows( $C::build( $seo, array( 'post_id' => 501, 'keywords' => 'plomería torreón' ), 'write' ) ), 'plomería torreón' ), 'T11: las palabras clave de Google se ven' );
check( false === strpos( $all_rows( $C::build( $odd, array( 'focus_keyword' => 'plomería', 'palabras_clave' => 'tubos', 'name' => 'x' ), 'write' ) ), '(oculto)' ) && false !== strpos( Digitalisimo_AI_Assistant_Tools::card( array( 'publishable_key' => 'pk_1', 'focus_keyword' => 'plomería' ) )[0], 'pk_1' ) && false !== strpos( Digitalisimo_AI_Assistant_Tools::card( array( 'focus_keyword' => 'plomería' ) )[0], 'plomería' ), 'T11: una clave pública y la palabra clave no se ocultan' );

// 2. Todo texto que no es de diseño se ve, con un nombre llano por su clave.
$card = $C::build( $compose, array( 'post_id' => 501, 'xml_structure' => '<e-component configuration-id="k"></e-component>', 'element_config' => array( 'k' => array( 'component_id' => 9, 'overrides' => array( 'telefono' => '871 123 4567', 'precio' => '$99', 'cta' => 'Llámanos' ) ) ) ), 'write' );
check( array( 'Teléfono: «871 123 4567»', 'Precio: «$99»', 'Texto del botón: «Llámanos»' ) === $rows( $card ), 'T11: un bloque con sus textos (teléfono, precio, botón): ' . $all_rows( $card ) );
check( false === stripos( $card['text'] . $all_rows( $card ), 'diseño' ) && false !== strpos( $card['text'], '871 123 4567' ), 'T11: y no se llama «cambio de diseño»: ' . $card['text'] );
$card = $C::build( $elements, array( 'post_id' => 501, 'operations' => array( array( 'action' => 'update', 'element_id' => 'a', 'settings' => array( 'tab_title' => 'Precios', 'phone' => '5512345678', 'whatsapp_number' => '+52 55 1234 5678', 'number' => '55 1234 5678' ) ) ) ), 'write' );
check( array( 'Título: «Precios»', 'Teléfono: «5512345678»', 'WhatsApp: «+52 55 1234 5678»', 'Texto: «55 1234 5678»' ) === $rows( $card ), 'T11: pestaña, teléfono y WhatsApp con su nombre: ' . $all_rows( $card ) );
$clean( $card, 'T11 (textos con nombre)' );
$card = $C::build( $elements, array( 'post_id' => 501, 'operations' => array( array( 'action' => 'update', 'element_id' => 'a', 'settings' => array( 'title' => array( '$$type' => 'string', 'value' => 'Hola' ), 'link' => array( '$$type' => 'link', 'value' => array( 'destination' => array( '$$type' => 'url', 'value' => 'https://wa.me/52' ) ) ) ) ) ) ), 'write' );
check( array( 'Título: «Hola»', 'Enlace: wa.me/52' ) === $rows( $card ), 'T11: los ajustes con tipo (V4) se leen igual: ' . $all_rows( $card ) );
$card = $C::build( $elements, array( 'post_id' => 501, 'operations' => array( array( 'action' => 'update', 'element_id' => 'a', 'settings' => array( 'tag' => 'h2', 'align' => 'center', 'size' => '24px', 'color' => '#ffffff', 'gap' => '1.5rem', 'css_classes' => 'e-con mi-clase', 'width' => '100%' ) ) ) ), 'write' );
check( array( '7 cambios de diseño' ) === $rows( $card ), 'T11: lo que sí es diseño (etiqueta, alineación, tamaño, color, clases) se cuenta: ' . $all_rows( $card ) );

// 3. Una herramienta ajena: teléfono y WhatsApp con su nombre; la frase manda a «Ver detalles» sólo si ahí está todo.
$card = $C::build( $el( 'acme/tool', 'Plugin: Cambiar teléfono' ), array( 'phone' => '5500000000', 'whatsapp' => '+1 555', 'email' => 'a@b.co' ), 'write' );
check( array( 'Teléfono: «5500000000»', 'WhatsApp: «+1 555»', 'Correo: «a@b.co»' ) === $rows( $card ) && false !== strpos( $card['text'], 'Lo que lleva está en «Ver detalles»' ), 'T11: teléfono y WhatsApp con su nombre: ' . $card['text'] . ' · ' . $all_rows( $card ) );
$card = $C::build( $el( 'acme/tool', 'Plugin: Cambiar teléfono' ), array( 'phone' => '5500000000', 'flag_q' => 1 ), 'destructive' );
check( false === strpos( $card['text'], 'Ver detalles' ) && 'Sí, entiendo y quiero hacerlo.' === $card['ack_label'], 'T11: si algo sólo se cuenta, la frase no promete «Ver detalles»: ' . $card['text'] . ' · ' . $all_rows( $card ) );

// 6a y 6c. Quitar un título se dice bien; un enlace con código no se muestra como sitio.
$card = $C::build( $elements, array( 'post_id' => 501, 'operations' => array( array( 'action' => 'update', 'element_id' => 'a', 'settings' => array( 'title' => null ) ) ) ), 'write' );
check( 'Voy a quitar el título de la página «Sample Page».' === $card['text'] && array( 'Título: se quita' ) === $rows( $card ), 'T11: quitar un título, en una frase completa: ' . $card['text'] . ' · ' . $all_rows( $card ) );
$card = $C::build( $elements, array( 'post_id' => 501, 'operations' => array( array( 'action' => 'update', 'element_id' => 'a', 'settings' => array( 'title' => 'Nuevo', 'text' => '' ) ) ) ), 'write' );
check( 'Voy a cambiar en la página «Sample Page» el título a «Nuevo» y quitar el texto.' === $card['text'], 'T11: poner y quitar en la misma frase: ' . $card['text'] );
$card = $C::build( $elements, array( 'post_id' => 501, 'operations' => array( array( 'action' => 'update', 'element_id' => 'a', 'settings' => array( 'href' => 'javascript:alert(1)', 'link' => array( 'url' => 'JaVaScRiPt&#58;alert(2)' ) ) ) ) ), 'write' );
check( array( 'Enlace: con código (no se abrirá)', 'Enlace: con código (no se abrirá)' ) === $rows( $card ) && false === stripos( $card['text'] . $all_rows( $card ), 'javascript' ), 'T11: un enlace con código no se muestra como sitio: ' . $card['text'] . ' · ' . $all_rows( $card ) );

echo "Tarjeta del Asistente en español llano: $checks comprobaciones correctas.\n";
