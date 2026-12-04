<?php
/**
 * IA Tools · las sugerencias de la bienvenida del Asistente según el sitio (pedido del dueño del 2026-12-03: «en sitios
 * web ya creados no hay que poner al inicio la opción Crear sitio de cero; las opciones deben ser dinámicas según el
 * tipo de sitio, el uso que le dan y su status»). Sin WordPress:
 *   S1  la configuración de la pantalla trae `suggestions`: como mucho 4, sin repetir, cada una con su texto y su pedido
 *       en lenguaje llano (o un enlace del propio sitio), sin jerga;
 *   S2  un sitio vacío (sólo páginas de ejemplo, de la tienda o de privacidad) ofrece primero «Crear mi sitio desde cero»
 *       con el enlace a «Crear mi sitio»; un sitio ya hecho nunca, y en su lugar «Ampliar mi sitio web», nunca arriba;
 *       si lo hizo «Crear mi sitio», «Ampliar» lleva a su pantalla (la de «Ampliar sitio web»);
 *   S3  tienda con productos: ventas y pedidos, oferta de un producto, productos sin foto o sin descripción (con su
 *       número); tienda sin productos: «Subir mis primeros productos»;
 *   S4  sitio de servicios: landing de un servicio y página de contacto o cotización (si aún no la tiene);
 *   S5  blog: escribir una entrada nueva y mejorar las viejas; el perfil de «Crear mi sitio» manda sobre las señales;
 *   S6  con SEO activo y contenido con puntuación baja o sin palabra clave: «Mejorar cómo me encuentran en Google» con el
 *       número; sin SEO o sin pendientes, no;
 *   S7  lo que más pide la persona en su historial sube de prioridad;
 *   S8  cálculo barato: las consultas sólo al vencer el transitorio, que se borra al publicar o cambiar contenido o
 *       productos (no con una conversación del Asistente ni una revisión);
 *   S9  quien no administra el sitio no recibe el enlace a «Crear mi sitio».
 * Falla con el código de main d8ada7a9 (sugerencias fijas en assistant.js). Uso: php tests/ia-assistant-sugerencias.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); return true; }
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', '' ) as $part ) {
	require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
}
foreach ( array( 'profile', 'texts', 'design', 'sections', 'layout', 'builder', 'wizard' ) as $part ) {
	require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-site-' . $part . '.php';
}
check( class_exists( 'Digitalisimo_AI_Assistant_Suggestions' ), 'S0: existe la clase de las sugerencias del Asistente' );
if ( ! class_exists( 'Digitalisimo_AI_Assistant_Suggestions' ) ) {
	exit( 1 );
}
$S = 'Digitalisimo_AI_Assistant_Suggestions';
$GLOBALS['users'][1]['caps'][] = 'edit_pages';

/**
 * La base de datos: cada consulta de las señales devuelve lo que pone la prueba y se cuenta (para S8). La de conteos
 * (páginas, entradas y productos propios), la de productos (sin foto, sin descripción) y la del SEO.
 */
class Suggest_DB extends Fake_DB {
	public $postmeta = 'wp_postmeta';
	public $queries  = array();
	public $counts   = array( 'pages' => 0, 'posts' => 0, 'products' => 0, 'contact' => 0 );
	public $products = array( 'no_image' => 0, 'no_text' => 0 );
	public $seo      = array( 'todo' => 0 );
	public function get_row( $q, $output = 'OBJECT', $y = 0 ) {
		$sql             = is_array( $q ) ? $q[0] : (string) $q;
		$this->queries[] = $sql;
		if ( false !== strpos( $sql, 'digitalisimo_seo_score' ) ) {
			return (object) $this->seo;
		}
		if ( false !== strpos( $sql, '_thumbnail_id' ) ) {
			return (object) $this->products;
		}
		return (object) $this->counts;
	}
}
$db = new Suggest_DB();
$GLOBALS['wpdb'] = $db;
Digitalisimo_AI_Assistant::init();

$site = function ( array $counts, array $o = array() ) use ( $db, $S ) {
	$db->counts   = array_merge( array( 'pages' => 0, 'posts' => 0, 'products' => 0, 'contact' => 0 ), $counts );
	$db->products = array_merge( array( 'no_image' => 0, 'no_text' => 0 ), $o['products'] ?? array() );
	$db->seo      = array( 'todo' => (int) ( $o['seo'] ?? 0 ) );
	$GLOBALS['woo']  = ! empty( $o['woo'] );
	$GLOBALS['options']['digitalisimo_ai_site_profile'] = $o['profile'] ?? array();
	$GLOBALS['options']['digitalisimo_ai_site_build']   = $o['build'] ?? array();
	$GLOBALS['transients'] = array();
	$GLOBALS['seo_active'] = ! empty( $o['seo_active'] );
	$db->queries = array();
};
// WooCommerce y SEO activos o no, sin cargarlos: los filtros de la clase.
add_filter( 'digitalisimo_ai_assistant_suggest_store', function () { return ! empty( $GLOBALS['woo'] ); } );
add_filter( 'digitalisimo_ai_assistant_suggest_seo', function () { return ! empty( $GLOBALS['seo_active'] ); } );
$ids    = function ( array $list ) { return array_column( $list, 'id' ); };
$by     = function ( array $list, $id ) { foreach ( $list as $s ) { if ( $id === $s['id'] ) return $s; } return null; };
$jargon = '/\b(SEO|WooCommerce|MCP|keyword|post|posts|plugin|widget|Elementor|CPT|meta)\b/i';
$shape  = function ( array $list, $case ) use ( $jargon ) {
	check( count( $list ) >= 1 && count( $list ) <= 4, "$case: entre 1 y 4 sugerencias (" . count( $list ) . ')' );
	check( count( array_unique( array_column( $list, 'id' ) ) ) === count( $list ) && count( array_unique( array_column( $list, 'label' ) ) ) === count( $list ), "$case: sin repetir" );
	foreach ( $list as $s ) {
		$prompt = (string) ( $s['prompt'] ?? '' );
		$url    = (string) ( $s['url'] ?? '' );
		check( '' !== (string) $s['label'] && ( '' !== $prompt xor '' !== $url ), "$case: «{$s['label']}» trae su texto y su pedido o su enlace" );
		check( '' === $url || 0 === strpos( $url, 'https://sitio.test/wp-admin/' ), "$case: el enlace de «{$s['label']}» es del propio sitio" );
		check( ! preg_match( $jargon, $s['label'] . ' ' . $prompt ), "$case: «{$s['label']}» sin jerga · $prompt" );
	}
};

/* ---------------- S1 + S2: sitio vacío ---------------- */
$site( array() );
$config = Digitalisimo_AI_Assistant::config();
check( isset( $config['suggestions'] ) && is_array( $config['suggestions'] ), 'S1: la configuración de la pantalla trae las sugerencias' );
$empty = $config['suggestions'];
$shape( $empty, 'S2 vacío' );
check( 'create-site' === ( $empty[0]['id'] ?? '' ) && 'Crear mi sitio desde cero' === $empty[0]['label'] && Digitalisimo_AI_Site_Wizard::url() === ( $empty[0]['url'] ?? '' ), 'S2: un sitio vacío ofrece primero «Crear mi sitio desde cero» con el enlace a «Crear mi sitio» · ' . implode( ',', $ids( $empty ) ) );
check( ! in_array( 'expand', $ids( $empty ), true ), 'S2: un sitio vacío no ofrece «Ampliar mi sitio web»' );
// Con «Crear mi sitio» a medias (borrador sin publicar), el primer paso es terminarlo.
$site( array(), array( 'build' => array( 'status' => 'ready' ) ) );
$half = $S::for_user( 1 );
check( 'create-site' === $half[0]['id'] && 'Terminar mi sitio' === $half[0]['label'] && Digitalisimo_AI_Site_Wizard::url() === $half[0]['url'], 'S2: con el sitio en borrador de «Crear mi sitio», «Terminar mi sitio» va primero' );

/* ---------------- S2 + S4: sitio de servicios ya hecho ---------------- */
$site( array( 'pages' => 5 ) );
$services = $S::for_user( 1 );
$shape( $services, 'S4 servicios' );
check( ! in_array( 'create-site', $ids( $services ), true ) && ! preg_match( '/desde cero/i', wp_json_encode( $services, JSON_UNESCAPED_UNICODE ) ), 'S2: un sitio ya hecho nunca ofrece «Crear mi sitio desde cero» · ' . implode( ',', $ids( $services ) ) );
check( in_array( 'expand', $ids( $services ), true ) && 'expand' !== $services[0]['id'] && 'Ampliar mi sitio web' === $by( $services, 'expand' )['label'], 'S2: en su lugar «Ampliar mi sitio web», nunca arriba · ' . implode( ',', $ids( $services ) ) );
check( '' !== (string) ( $by( $services, 'expand' )['prompt'] ?? '' ), 'S2: sin «Crear mi sitio» detrás, «Ampliar» se lo pide al Asistente' );
check( null !== $by( $services, 'service-landing' ) && null !== $by( $services, 'contact' ), 'S4: servicios ofrece la landing de un servicio y la página de contacto o cotización · ' . implode( ',', $ids( $services ) ) );
check( null === $by( $services, 'sales' ) && null === $by( $services, 'new-post' ) && null === $by( $services, 'seo' ), 'S4: ni ventas, ni entradas, ni Google sin SEO activo' );
$site( array( 'pages' => 5, 'contact' => 1 ) );
check( null === $by( $S::for_user( 1 ), 'contact' ), 'S4: con su página de contacto o cotización ya hecha, no se ofrece otra' );
// Hecho con «Crear mi sitio» y publicado: «Ampliar» lleva a su pantalla.
$site( array( 'pages' => 5 ), array( 'build' => array( 'status' => 'published' ), 'profile' => array( 'giro' => 'hogar', 'nivel' => 'esencial' ) ) );
$wizard = $S::for_user( 1 );
check( Digitalisimo_AI_Site_Wizard::url() === ( $by( $wizard, 'expand' )['url'] ?? '' ) && 'expand' !== $wizard[0]['id'], 'S2: un sitio de «Crear mi sitio» amplía desde su pantalla («Ampliar sitio web»), nunca arriba' );

/* ---------------- S3: tienda ---------------- */
$site( array( 'pages' => 4, 'products' => 30 ), array( 'woo' => true, 'products' => array( 'no_image' => 3, 'no_text' => 7 ) ) );
$store = $S::for_user( 1 );
$shape( $store, 'S3 tienda' );
check( array( 'sales', 'offer', 'product-photos', 'expand' ) === $ids( $store ), 'S3: tienda: ventas, oferta, fotos y, al final, «Ampliar» (como mucho 4) · ' . implode( ',', $ids( $store ) ) );
check( false !== strpos( $by( $store, 'product-photos' )['label'], '3 productos' ), 'S3: con el número de productos sin foto · ' . $by( $store, 'product-photos' )['label'] );
$site( array( 'pages' => 4, 'products' => 30 ), array( 'woo' => true, 'products' => array( 'no_text' => 1 ) ) );
$texts = $S::for_user( 1 );
check( 'Escribir la descripción de 1 producto' === ( $by( $texts, 'product-texts' )['label'] ?? '' ) && null === $by( $texts, 'product-photos' ), 'S3: productos sin descripción, con su número (en singular) · ' . implode( ',', $ids( $texts ) ) );
$site( array( 'pages' => 4, 'products' => 30 ), array( 'woo' => true ) );
$tidy = $S::for_user( 1 );
check( array( 'sales', 'offer', 'expand' ) === $ids( $tidy ), 'S3: sin pendientes en productos, no se ofrecen · ' . implode( ',', $ids( $tidy ) ) );
$site( array( 'pages' => 3 ), array( 'woo' => true, 'profile' => array( 'giro' => 'ropa' ) ) );
$bare = $S::for_user( 1 );
check( 'first-products' === $bare[0]['id'] && 'Subir mis primeros productos' === $bare[0]['label'] && null === $by( $bare, 'sales' ), 'S3: tienda sin productos: «Subir mis primeros productos» primero y sin ventas · ' . implode( ',', $ids( $bare ) ) );
check( 1 === count( $db->queries ), 'S8: sin productos no se consulta el detalle de productos (' . count( $db->queries ) . ' consultas)' );

/* ---------------- S5: blog ---------------- */
$site( array( 'pages' => 2, 'posts' => 25 ) );
$blog = $S::for_user( 1 );
$shape( $blog, 'S5 blog' );
check( 'new-post' === $blog[0]['id'] && null !== $by( $blog, 'old-posts' ) && null === $by( $blog, 'service-landing' ), 'S5: un sitio de contenido: entrada nueva primero y mejorar las viejas · ' . implode( ',', $ids( $blog ) ) );
$site( array( 'pages' => 6, 'posts' => 1 ), array( 'profile' => array( 'giro' => 'blog' ) ) );
check( 'new-post' === $S::for_user( 1 )[0]['id'], 'S5: el perfil de «Crear mi sitio» (giro Blog) manda sobre las señales del sitio' );
$site( array( 'pages' => 6, 'posts' => 40 ), array( 'profile' => array( 'giro' => 'hogar' ) ) );
check( 'service-landing' === $S::for_user( 1 )[0]['id'], 'S5: un negocio de servicios con muchas entradas sigue siendo de servicios por su perfil' );

/* ---------------- S6: Google ---------------- */
$site( array( 'pages' => 5 ), array( 'seo_active' => true, 'seo' => 12 ) );
$seo = $S::for_user( 1 );
$google = $by( $seo, 'seo' );
check( null !== $google && false !== strpos( $google['label'], 'Mejorar cómo me encuentran en Google' ) && false !== strpos( $google['label'], '12' ) && false !== strpos( $google['prompt'], '12' ), 'S6: SEO activo con 12 pendientes: «Mejorar cómo me encuentran en Google» con el número · ' . wp_json_encode( $google, JSON_UNESCAPED_UNICODE ) );
$site( array( 'pages' => 5 ), array( 'seo_active' => true, 'seo' => 1 ) );
check( false !== strpos( $by( $S::for_user( 1 ), 'seo' )['label'], '1 página)' ), 'S6: en singular con una sola' );
$site( array( 'pages' => 5 ), array( 'seo_active' => true, 'seo' => 0 ) );
check( null === $by( $S::for_user( 1 ), 'seo' ), 'S6: sin pendientes de SEO, no se ofrece' );

/* ---------------- S7: lo que más pide ---------------- */
$site( array( 'pages' => 4, 'products' => 30 ), array( 'woo' => true, 'products' => array( 'no_image' => 3, 'no_text' => 7 ) ) );
foreach ( array( 'Crea una landing de mi oferta de verano', 'Otra landing con descuento del 20 %', 'Haz una promoción para el buen fin' ) as $i => $title ) {
	$GLOBALS['posts'][ 500 + $i ] = new WP_Post( array( 'ID' => 500 + $i, 'post_type' => Digitalisimo_AI_Assistant_History::TYPE, 'post_status' => 'private', 'post_author' => 1, 'post_title' => $title, 'post_modified_gmt' => '2026-12-0' . ( $i + 1 ) . ' 10:00:00' ) );
}
$asked = $S::for_user( 1 );
check( 'offer' === $asked[0]['id'], 'S7: quien más pide ofertas las ve primero · ' . implode( ',', $ids( $asked ) ) );
check( 'sales' === $S::for_user( 2 )[0]['id'], 'S7: el historial es de cada persona: a otra no le cambia el orden' );

/* ---------------- S8: cálculo barato ---------------- */
$site( array( 'pages' => 5 ), array( 'seo_active' => true, 'seo' => 4 ) );
$S::for_user( 1 );
$first = count( $db->queries );
$S::for_user( 1 );
$S::for_user( 2 );
check( $first >= 1 && count( $db->queries ) === $first, "S8: la segunda carga no consulta la base ($first y " . count( $db->queries ) . ')' );
$GLOBALS['posts'][900] = new WP_Post( array( 'ID' => 900, 'post_type' => Digitalisimo_AI_Assistant_History::TYPE, 'post_status' => 'private', 'post_author' => 1, 'post_title' => 'x', 'post_modified_gmt' => '2026-12-03 10:00:00' ) );
do_action( 'save_post', 900, $GLOBALS['posts'][900], true );
$GLOBALS['posts'][901] = new WP_Post( array( 'ID' => 901, 'post_type' => 'revision', 'post_status' => 'inherit', 'post_author' => 1, 'post_title' => 'x', 'post_modified_gmt' => '2026-12-03 10:00:00' ) );
do_action( 'save_post', 901, $GLOBALS['posts'][901], true );
$S::for_user( 1 );
check( count( $db->queries ) === $first, 'S8: una conversación del Asistente o una revisión no borran lo guardado' );
foreach ( array( 'page', 'post', 'product' ) as $n => $type ) {
	$GLOBALS['posts'][ 910 + $n ] = new WP_Post( array( 'ID' => 910 + $n, 'post_type' => $type, 'post_status' => 'publish', 'post_author' => 1, 'post_title' => 'x', 'post_modified_gmt' => '2026-12-03 10:00:00' ) );
	$before = count( $db->queries );
	do_action( 'save_post', 910 + $n, $GLOBALS['posts'][ 910 + $n ], true );
	$S::for_user( 1 );
	check( count( $db->queries ) > $before, "S8: guardar o publicar contenido ($type) vuelve a calcular" );
}
$before = count( $db->queries );
do_action( 'deleted_post', 910 );
$S::for_user( 1 );
check( count( $db->queries ) > $before, 'S8: borrar contenido vuelve a calcular' );
$before = count( $db->queries );
do_action( 'activated_plugin', 'woocommerce/woocommerce.php' );
$S::for_user( 1 );
check( count( $db->queries ) > $before, 'S8: activar o desactivar un plugin (la tienda, el SEO) vuelve a calcular' );
$ttl = null;
foreach ( $GLOBALS['transients'] as $k => $v ) {
	if ( Digitalisimo_AI_Assistant_Suggestions::TRANSIENT === $k ) {
		$ttl = true;
	}
}
check( true === $ttl && $S::TTL >= 2 * HOUR_IN_SECONDS && $S::TTL <= 12 * HOUR_IN_SECONDS, 'S8: lo guardado dura unas horas en un transitorio del sitio' );

/* ---------------- S9: quien no administra ---------------- */
$site( array() );
$GLOBALS['user'] = 2;
$editor = Digitalisimo_AI_Assistant::config()['suggestions'];
$GLOBALS['user'] = 1;
check( ! preg_match( '/site-wizard/', wp_json_encode( $editor ) ), 'S9: quien no administra el sitio no recibe el enlace a «Crear mi sitio»' );
check( count( $editor ) >= 1 && count( $editor ) <= 4, 'S9: y aun así tiene sugerencias' );

// Ninguna se repite con la que dice «Crear mi sitio» en la pantalla (sigue en el submenú y en la bienvenida sólo si aplica).
check( ! preg_match( '/«Crear mi sitio desde cero»/', file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/assets/assistant/assistant.js' ) ) && false === strpos( file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/assets/assistant/assistant.js' ), "'Crear mi sitio desde cero'" ), 'S2: assistant.js ya no pone «Crear mi sitio desde cero» fijo' );

echo "Asistente IA, sugerencias según el sitio: {$checks} comprobaciones correctas.\n";
