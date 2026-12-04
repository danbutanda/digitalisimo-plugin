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
 * Revisión de 1305dc7c (2026-12-03), falla con ese código:
 *   R1  la caché también se borra al cambiar la foto o el SEO de un contenido publicado (metadatos, también sin
 *       save_post, como guarda WooCommerce la imagen) y tras cada herramienta del Asistente que escribe;
 *   R2  cada sugerencia exige su permiso (ventas: ver informes de la tienda; ofertas y productos: editar productos;
 *       páginas, contacto, ampliar y crear el sitio: editar páginas o «Crear mi sitio»; entradas: editar entradas),
 *       filtrado por persona fuera de la caché compartida;
 *   R4  conteos con tope (más de 50), sin TRIM; nada de borrar la caché por borradores automáticos, autoguardados,
 *       revisiones ni borradores que siguen en borrador; un cálculo que empezó antes de la última invalidación no vale;
 *   R5  las señales se combinan: tienda con productos aunque el perfil diga servicios; un blog grande conserva sus
 *       entradas aunque tenga un producto;
 *   R6  el historial con palabras precisas y con o sin acento;
 *   R7  sin «landing» en los textos; Google cuenta «contenidos» cuando se mezclan tipos;
 *   R8  activar o desactivar un plugin (también en toda la red) o cambiar la lista de plugins activos borra la caché.
 * Uso: php tests/ia-assistant-sugerencias.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); return true; }
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', '' ) as $part ) {
	require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
}
foreach ( array( 'profile', 'look', 'texts', 'design', 'sections', 'layout', 'builder', 'wizard' ) as $part ) {
	require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-site-' . $part . '.php';
}
check( class_exists( 'Digitalisimo_AI_Assistant_Suggestions' ), 'S0: existe la clase de las sugerencias del Asistente' );
if ( ! class_exists( 'Digitalisimo_AI_Assistant_Suggestions' ) ) {
	exit( 1 );
}
$S = 'Digitalisimo_AI_Assistant_Suggestions';
// Administradora con todo; editora (páginas y entradas); autor (sólo entradas); encargada de la tienda sin informes.
$GLOBALS['users'][1]['caps'] = array_merge( $GLOBALS['users'][1]['caps'], array( 'edit_pages', 'edit_products', 'view_woocommerce_reports' ) );
$GLOBALS['users'][2]['caps'][] = 'edit_pages';
$GLOBALS['users'][4] = array( 'name' => 'Aldo Autor', 'caps' => array( 'edit_posts', 'read' ) );
$GLOBALS['users'][6] = array( 'name' => 'Gabo Gerente', 'caps' => $GLOBALS['users'][1]['caps'] );
$GLOBALS['users'][5] = array( 'name' => 'Tere Tienda', 'caps' => array( 'edit_posts', 'edit_products', 'read' ) );
function update_site_option( $k, $v ) { $GLOBALS['site_options'][ $k ] = $v; return true; }
function user_can( $user, $cap ) { return isset( $GLOBALS['users'][ (int) $user ] ) && in_array( $cap, $GLOBALS['users'][ (int) $user ]['caps'], true ); }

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
	/** Algo que pasa mientras se calcula (R4: la carrera con una invalidación). */
	public $during   = null;
	public function get_row( $q, $output = 'OBJECT', $y = 0 ) {
		$sql             = is_array( $q ) ? $q[0] : (string) $q;
		$this->queries[] = $sql;
		if ( $this->during ) {
			$during       = $this->during;
			$this->during = null;
			$during();
		}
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
$jargon = '/\b(SEO|WooCommerce|MCP|keyword|post|posts|plugin|widget|Elementor|CPT|meta|landing)\b/i';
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
$site( array( 'pages' => 4, 'products' => 51 ), array( 'woo' => true, 'products' => array( 'no_image' => 51 ) ) );
check( 'Poner foto a más de 50 productos' === ( $by( $S::for_user( 1 ), 'product-photos' )['label'] ?? '' ), 'R4: con el tope, «más de 50 productos»' );
$sql = implode( "\n", $db->queries );
check( substr_count( $sql, 'LIMIT 51' ) >= 4 && false === stripos( $sql, 'TRIM(' ) && false !== strpos( $sql, "p.post_content = ''" ), 'R4: los conteos llevan tope (LIMIT 51) y sin TRIM · ' . substr_count( $sql, 'LIMIT 51' ) );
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
check( 'sales' === $S::for_user( 6 )[0]['id'], 'S7: el historial es de cada persona: a otra no le cambia el orden' );

/* ---------------- S8 + R1 + R4 + R8: cálculo barato y siempre al día ---------------- */
$site( array( 'pages' => 5 ), array( 'seo_active' => true, 'seo' => 4 ) );
$S::for_user( 1 );
$first = count( $db->queries );
$S::for_user( 1 );
$S::for_user( 2 );
check( $first >= 1 && count( $db->queries ) === $first, "S8: la segunda carga no consulta la base ($first y " . count( $db->queries ) . ')' );
$post = function ( $id, $type, $status ) {
	$GLOBALS['posts'][ $id ] = new WP_Post( array( 'ID' => $id, 'post_type' => $type, 'post_status' => $status, 'post_author' => 1, 'post_title' => 'x', 'post_modified_gmt' => '2026-12-03 10:00:00' ) );
	return $GLOBALS['posts'][ $id ];
};
$fresh = function ( $what ) use ( $db, $S ) {
	$before = count( $db->queries );
	$what();
	$S::for_user( 1 );
	return count( $db->queries ) > $before;
};
// Lo que no cambia lo publicado no borra nada.
check( ! $fresh( function () use ( $post ) { do_action( 'transition_post_status', 'private', 'new', $post( 900, Digitalisimo_AI_Assistant_History::TYPE, 'private' ) ); } ), 'S8: una conversación del Asistente no borra lo guardado' );
check( ! $fresh( function () use ( $post ) { do_action( 'transition_post_status', 'inherit', 'new', $post( 901, 'revision', 'inherit' ) ); } ), 'R4: una revisión o un autoguardado no borran lo guardado' );
check( ! $fresh( function () use ( $post ) { do_action( 'transition_post_status', 'auto-draft', 'new', $post( 902, 'page', 'auto-draft' ) ); } ), 'R4: un borrador automático no borra lo guardado' );
check( ! $fresh( function () use ( $post ) { do_action( 'transition_post_status', 'draft', 'auto-draft', $post( 902, 'page', 'draft' ) ); do_action( 'transition_post_status', 'draft', 'draft', $post( 902, 'page', 'draft' ) ); } ), 'R4: guardar un borrador que sigue en borrador no borra lo guardado' );
check( ! $fresh( function () use ( $post ) { $post( 903, 'product', 'draft' ); do_action( 'updated_post_meta', 1, 903, '_thumbnail_id', 7 ); } ), 'R1: la foto de un producto en borrador no borra lo guardado' );
check( ! $fresh( function () use ( $post ) { $post( 904, 'page', 'publish' ); do_action( 'updated_post_meta', 1, 904, '_edit_lock', 'x' ); } ), 'R1: otros metadatos (el candado del editor) no borran lo guardado' );
// Lo que cambia lo publicado, sí.
foreach ( array( 'page', 'post', 'product' ) as $n => $type ) {
	check( $fresh( function () use ( $post, $n, $type ) { do_action( 'transition_post_status', 'publish', 'draft', $post( 910 + $n, $type, 'publish' ) ); } ), "S8: publicar contenido ($type) vuelve a calcular" );
	check( $fresh( function () use ( $post, $n, $type ) { do_action( 'transition_post_status', 'publish', 'publish', $post( 910 + $n, $type, 'publish' ) ); } ), "S8: editar contenido publicado ($type) vuelve a calcular" );
}
check( $fresh( function () use ( $post ) { do_action( 'transition_post_status', 'trash', 'publish', $post( 910, 'page', 'trash' ) ); } ), 'S8: mandar a la papelera lo publicado vuelve a calcular' );
check( $fresh( function () use ( $post ) { do_action( 'before_delete_post', 911, $post( 911, 'post', 'publish' ) ); } ), 'S8: borrar lo publicado vuelve a calcular' );
foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
	foreach ( array( '_thumbnail_id', 'digitalisimo_seo_score', 'digitalisimo_seo_keywords' ) as $key ) {
		check( $fresh( function () use ( $post, $hook, $key ) { $post( 912, 'product', 'publish' ); do_action( $hook, 1, 912, $key, '5' ); } ), "R1: $hook de «{$key}» en un contenido publicado vuelve a calcular (WooCommerce guarda la foto sin save_post)" );
	}
}
// Tras una herramienta del Asistente que escribe (no tras una lectura).
$conv  = Digitalisimo_AI_Assistant_History::create( 1, 'Pon foto a mis productos' );
$tool  = new ReflectionMethod( 'Digitalisimo_AI_Assistant', 'tool_result' );
$tool->setAccessible( true );
$emit  = function () {};
$write = function ( $kind ) use ( $tool, &$conv, $emit ) { $tool->invokeArgs( null, array( &$conv, array( 'id' => 'c1', 'ability' => 'demo/x', 'input' => array() ), array( 'status' => 'ok', 'data' => array() ), $kind, $emit ) ); };
check( ! $fresh( function () use ( $write ) { $write( 'read' ); } ), 'R1: una lectura del Asistente no borra lo guardado' );
check( $fresh( function () use ( $write ) { $write( 'write' ); } ), 'R1: una herramienta del Asistente que escribe vuelve a calcular' );
check( $fresh( function () use ( $write ) { $write( 'draft' ); } ), 'R1: también un borrador nuevo del Asistente' );
// Plugins (R8).
check( $fresh( function () { do_action( 'activated_plugin', 'woocommerce/woocommerce.php', false ); } ), 'S8: activar un plugin (la tienda, el SEO) vuelve a calcular' );
check( $fresh( function () { do_action( 'deactivated_plugin', 'digitalisimo-seo/digitalisimo-integrations.php', false ); } ), 'R8: desactivar un plugin vuelve a calcular' );
check( $fresh( function () { do_action( 'update_option_active_plugins', array(), array( 'x/x.php' ), 'active_plugins' ); } ), 'R8: cambiar la lista de plugins activos vuelve a calcular' );
$GLOBALS['site_options'] = array();
check( $fresh( function () { do_action( 'activated_plugin', 'woocommerce/woocommerce.php', true ); } ) && ! empty( $GLOBALS['site_options'][ Digitalisimo_AI_Assistant_Suggestions::NETWORK ] ), 'R8: activar un plugin para toda la red vuelve a calcular aquí y avisa a los demás sitios' );
$GLOBALS['site_options'] = array();
do_action( 'update_site_option_active_sitewide_plugins', 'active_sitewide_plugins', array(), array() );
check( ! empty( $GLOBALS['site_options'][ Digitalisimo_AI_Assistant_Suggestions::NETWORK ] ), 'R8: cambiar los plugins de toda la red avisa a todos los sitios' );
// R4: la carrera. Mientras se calcula, alguien cambia la foto de un producto publicado: ese cálculo no se guarda.
$S::flush();
$db->during = function () use ( $post ) { $post( 913, 'product', 'publish' ); do_action( 'updated_post_meta', 1, 913, '_thumbnail_id', 9 ); };
$S::for_user( 1 );
check( $fresh( function () {} ), 'R4: un cálculo que empezó antes de la última invalidación no se usa después' );
check( ! $fresh( function () {} ), 'R4: el siguiente cálculo sí se guarda' );
$saved = get_transient( Digitalisimo_AI_Assistant_Suggestions::TRANSIENT );
check( is_array( $saved ) && isset( $saved['gen'] ), 'R4: lo guardado lleva la versión de la invalidación' );
check( $S::TTL >= 2 * HOUR_IN_SECONDS && $S::TTL <= 12 * HOUR_IN_SECONDS, 'S8: lo guardado dura unas horas en un transitorio del sitio' );

/* ---------------- R2: permisos ---------------- */
$site( array( 'pages' => 4, 'products' => 30 ), array( 'woo' => true, 'products' => array( 'no_image' => 3 ), 'seo_active' => true, 'seo' => 4 ) );
$author = $S::for_user( 4 );
check( ! array_intersect( array( 'sales', 'offer', 'product-photos', 'product-texts', 'expand', 'service-landing', 'contact', 'create-site' ), $ids( $author ) ), 'R2: quien sólo edita entradas no recibe ventas, productos, ofertas ni páginas · ' . implode( ',', $ids( $author ) ) );
$shop = $S::for_user( 5 );
check( in_array( 'offer', $ids( $shop ), true ) && in_array( 'product-photos', $ids( $shop ), true ) && ! in_array( 'sales', $ids( $shop ), true ) && ! in_array( 'expand', $ids( $shop ), true ), 'R2: quien edita productos sin ver informes: ofertas y fotos sí, ventas y ampliar páginas no · ' . implode( ',', $ids( $shop ) ) );
$queries = count( $db->queries );
$S::for_user( 1 );
check( count( $db->queries ) === $queries && in_array( 'sales', $ids( $S::for_user( 1 ) ), true ), 'R2: el permiso se revisa por persona sobre las mismas señales guardadas' );
$GLOBALS['user'] = 4;
check( ! in_array( 'sales', $ids( Digitalisimo_AI_Assistant::config()['suggestions'] ), true ), 'R2: también en la configuración de la pantalla (persona actual)' );
$GLOBALS['user'] = 1;
$site( array( 'pages' => 2, 'posts' => 30 ) );
check( in_array( 'new-post', $ids( $S::for_user( 4 ) ), true ), 'R2: quien edita entradas sí recibe «Escribir una entrada nueva»' );

/* ---------------- R5: señales combinadas ---------------- */
// Sin el historial de ofertas de S7 (sólo las señales del sitio).
foreach ( array_keys( $GLOBALS['posts'] ) as $id ) {
	if ( Digitalisimo_AI_Assistant_History::TYPE === $GLOBALS['posts'][ $id ]->post_type ) {
		unset( $GLOBALS['posts'][ $id ] );
	}
}
$site( array( 'pages' => 6, 'products' => 300 ), array( 'woo' => true, 'products' => array( 'no_image' => 51 ), 'profile' => array( 'giro' => 'hogar' ) ) );
$mixed = $S::for_user( 1 );
check( 'service-landing' === $mixed[0]['id'] && in_array( 'sales', $ids( $mixed ), true ), 'R5: perfil de servicios con 300 productos: sigue siendo de servicios y también tienda · ' . implode( ',', $ids( $mixed ) ) );
$site( array( 'pages' => 2, 'posts' => 100, 'products' => 1 ), array( 'woo' => true ) );
$big = $S::for_user( 1 );
check( 'new-post' === $big[0]['id'] && in_array( 'sales', $ids( $big ), true ), 'R5: un blog grande con un producto conserva sus entradas y suma la tienda · ' . implode( ',', $ids( $big ) ) );
$site( array( 'pages' => 3, 'products' => 2000 ), array( 'woo' => true, 'seo_active' => true, 'seo' => 51 ) );
$google = $by( $S::for_user( 1 ), 'seo' );
check( null !== $google && false !== strpos( $google['label'], '(más de 50 contenidos)' ) && false === strpos( $google['prompt'], 'páginas' ), 'R7: con páginas y productos mezclados, Google cuenta «contenidos» (y el tope) · ' . wp_json_encode( $google, JSON_UNESCAPED_UNICODE ) );

/* ---------------- R6: historial preciso ---------------- */
$topics = function ( array $titles ) {
	foreach ( array_keys( $GLOBALS['posts'] ) as $id ) {
		if ( Digitalisimo_AI_Assistant_History::TYPE === $GLOBALS['posts'][ $id ]->post_type ) {
			unset( $GLOBALS['posts'][ $id ] );
		}
	}
	foreach ( $titles as $i => $t ) {
		$GLOBALS['posts'][ 700 + $i ] = new WP_Post( array( 'ID' => 700 + $i, 'post_type' => Digitalisimo_AI_Assistant_History::TYPE, 'post_status' => 'private', 'post_author' => 1, 'post_title' => $t, 'post_modified_gmt' => '2026-12-01 10:00:00' ) );
	}
	$GLOBALS['transients'] = array();
	return Digitalisimo_AI_Assistant_Suggestions::topics( 1 );
};
$t = $topics( array( 'Agrega el teléfono al pie', 'Agrega precios', 'Mejora el texto de inicio', 'Mejora la foto del producto azul' ) );
check( empty( $t['expand'] ) && empty( $t['old-posts'] ), 'R6: «agrega» o «mejora» sueltos no cuentan como ampliar ni como entradas viejas · ' . wp_json_encode( $t ) );
$t = $topics( array( 'Quiero ampliar mi sitio web', 'Agrega una nueva pagina de precios', 'Actualiza mis articulos viejos', 'Mejora mis entradas antiguas', 'Quiero mejorar mi posicion en buscadores', 'Revisa mi posición en Google' ) );
check( 2 === ( $t['expand'] ?? 0 ) && 2 === ( $t['old-posts'] ?? 0 ) && 2 === ( $t['seo'] ?? 0 ), 'R6: ampliar, entradas viejas y Google con o sin acento · ' . wp_json_encode( $t ) );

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
