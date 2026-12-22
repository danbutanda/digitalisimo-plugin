<?php
/**
 * Schema: una página de servicio con preguntas frecuentes declara `Service` y `FAQPage` en el mismo @graph (encargo de
 * la agencia del 2026-12-04: con el tipo «Servicio» elegido, las preguntas del acordeón se retiraban porque la página
 * «ya tenía una entidad principal»; pasarla a automático le quitaba el Service).
 *
 * Qué se comprueba, sin WordPress (merge(), unify() y sanitize_own_faq() son puras):
 *   F1  HTML como el publicado: grafo propio con Service + el FAQPage que imprime el acordeón → un solo bloque con los
 *       dos, el WebPage también FAQPage con sus preguntas y el Service unido a la página por mainEntityOfPage.
 *   F2  El resultado cumple los campos obligatorios de Google para FAQPage (mainEntity con Question; cada una con name
 *       y acceptedAnswer; cada Answer con text; todo visible en la página; una sola FAQPage) y lo que el auditor propio
 *       exige de Service (Google no publica campos obligatorios de Service: no tiene resultado enriquecido propio), con
 *       un validador escrito aquí, independiente de las reglas del plugin, y con el auditor del plugin.
 *   F3  Sin datos inventados: sólo salen las preguntas que el visitante puede leer, con su texto tal cual, y el Service
 *       no gana ninguna propiedad.
 *   F4  Sin nodos duplicados: un @id por nodo, una sola página para la URL, un solo Service, cada pregunta una vez
 *       aunque llegue por dos caminos (el widget y el JSON-LD adicional del editor, o dos acordeones).
 *   F5  Si ninguna pregunta se ve en la página, el FAQPage se retira y la página vuelve a señalar al Service.
 *   F6  Lo mismo con la unificación apagada (JSON-LD adicional del editor + sanitize_own_faq()).
 *   F7  Un FAQPage sin preguntas no desplaza al Service; el Service que llega después de las preguntas queda unido.
 *   F8  Alcance: convivir con otra entidad principal vale sólo para Service. Un artículo con preguntas se queda como
 *       estaba (su BlogPosting es la entidad principal). Sumar un segundo bloque de preguntas (F4) vale para toda página
 *       que ya es FAQPage.
 */
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../digitalisimo-seo/includes/schema/class-schema-vocabulary.php';
require __DIR__ . '/../digitalisimo-seo/includes/schema/class-schema-rules.php';
require __DIR__ . '/../digitalisimo-seo/includes/schema/class-schema-graph.php';
$V = 'Digitalisimo_Integrations_Schema_Vocabulary';
$R = 'Digitalisimo_Integrations_Schema_Rules';
$G = 'Digitalisimo_Integrations_Schema_Graph';
$checks = 0;
function check( $ok, $message ) { global $checks; $checks++; if ( ! $ok ) { fwrite( STDERR, "FALLO: $message\n" ); exit( 1 ); } }
function types_of( $node ) { return array_values( (array) ( $node['@type'] ?? array() ) ); }
function nodes_of( array $graph, $type ) { return array_values( array_filter( $graph, function( $n ) use ( $type ) { return in_array( $type, types_of( $n ), true ); } ) ); }
function graph_in( $html ) {
	preg_match_all( '#<script\b[^>]*application/ld\+json[^>]*>(.*?)</script>#is', $html, $m );
	check( 1 === count( $m[1] ), 'la página publica un solo bloque JSON-LD (hay ' . count( $m[1] ) . ')' );
	$data = json_decode( $m[1][0], true );
	check( is_array( $data ) && 'https://schema.org' === ( $data['@context'] ?? '' ) && isset( $data['@graph'] ) && array_keys( $data['@graph'] ) === range( 0, count( $data['@graph'] ) - 1 ), 'el bloque es un @graph con @context https://schema.org' );
	return $data['@graph'];
}
function plain( $text ) { return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ); }

/**
 * Google · FAQPage (Search Central, «FAQ (FAQPage, Question, Answer) structured data»). Obligatorio: FAQPage.mainEntity
 * con elementos Question; Question.name y Question.acceptedAnswer; Answer.text. Directrices: todo el contenido de las
 * preguntas debe verse en la página y cada pregunta se marca una sola vez. Devuelve los incumplimientos.
 */
function google_faq_errors( array $graph, $html ) {
	$errors = array();
	$pages  = nodes_of( $graph, 'FAQPage' );
	if ( 1 !== count( $pages ) ) return array( 'debe haber exactamente un nodo FAQPage, hay ' . count( $pages ) );
	$main = $pages[0]['mainEntity'] ?? null;
	if ( ! is_array( $main ) || ! $main || array_keys( $main ) !== range( 0, count( $main ) - 1 ) ) return array( 'FAQPage.mainEntity debe ser una lista de Question no vacía' );
	$body = plain( preg_replace( '#<(script|style)\b.*?</\1>#is', ' ', preg_replace( '#^.*?<body\b[^>]*>#is', '', $html ) ) );
	$seen = array();
	foreach ( $main as $i => $q ) {
		$n = $i + 1;
		if ( ! is_array( $q ) || array( 'Question' ) !== types_of( $q ) ) { $errors[] = "mainEntity[$n] no es un Question"; continue; }
		$name = $q['name'] ?? null;
		if ( ! is_string( $name ) || '' === trim( $name ) ) $errors[] = "Question $n sin name";
		$answer = $q['acceptedAnswer'] ?? null;
		if ( ! is_array( $answer ) || array( 'Answer' ) !== types_of( $answer ) ) { $errors[] = "Question $n sin acceptedAnswer de tipo Answer"; continue; }
		$text = $answer['text'] ?? null;
		if ( ! is_string( $text ) || '' === trim( $text ) ) { $errors[] = "Answer $n sin text"; continue; }
		if ( is_string( $name ) && false === strpos( $body, plain( $name ) ) ) $errors[] = "la pregunta $n no se ve en la página";
		if ( false === strpos( $body, plain( $text ) ) ) $errors[] = "la respuesta $n no se ve en la página";
		if ( is_string( $name ) && isset( $seen[ plain( $name ) ] ) ) $errors[] = "la pregunta $n está repetida";
		if ( is_string( $name ) ) $seen[ plain( $name ) ] = true;
	}
	return $errors;
}

/**
 * Service. Google no documenta un resultado enriquecido de Service ni sus campos obligatorios; se exige lo que hace
 * utilizable el nodo en sus directrices generales (un tipo de Schema.org, propiedades con valor real y entidades
 * relacionadas que existen): name, url absoluta de la página, provider que resuelve a la organización del grafo (con
 * name y url) y mainEntityOfPage que resuelve a la página; una oferta, si la hay, con price y priceCurrency.
 */
function service_errors( array $graph, $url ) {
	$errors   = array();
	$by_id    = array();
	foreach ( $graph as $n ) if ( isset( $n['@id'] ) ) $by_id[ $n['@id'] ] = $n;
	$services = nodes_of( $graph, 'Service' );
	if ( 1 !== count( $services ) ) return array( 'debe haber exactamente un nodo Service, hay ' . count( $services ) );
	$s = $services[0];
	if ( ! is_string( $s['name'] ?? null ) || '' === trim( $s['name'] ) ) $errors[] = 'Service sin name';
	if ( ( $s['url'] ?? '' ) !== $url || ! preg_match( '#^https?://[^/\s]+/#', $url ) ) $errors[] = 'Service.url no es la URL absoluta de la página';
	$provider = $by_id[ $s['provider']['@id'] ?? '' ] ?? null;
	if ( ! $provider || ! array_intersect( array( 'Organization', 'LocalBusiness', 'Person' ), types_of( $provider ) ) || empty( $provider['name'] ) || empty( $provider['url'] ) ) $errors[] = 'Service.provider no resuelve a la organización del sitio con name y url';
	$page = $by_id[ $s['mainEntityOfPage']['@id'] ?? '' ] ?? null;
	if ( ! $page || ! in_array( 'WebPage', types_of( $page ), true ) || ( $page['url'] ?? '' ) !== $url ) $errors[] = 'Service.mainEntityOfPage no resuelve al WebPage de la URL';
	if ( isset( $s['offers'] ) && ( ! is_numeric( $s['offers']['price'] ?? null ) || ! preg_match( '/^[A-Z]{3}$/', (string) ( $s['offers']['priceCurrency'] ?? '' ) ) ) ) $errors[] = 'Service.offers sin price numérico y priceCurrency ISO';
	return $errors;
}

/** Toda referencia {"@id": …} del grafo apunta a un nodo definido en él, y ningún @id se define dos veces. */
function reference_errors( array $graph ) {
	$errors = array();
	$ids    = array();
	foreach ( $graph as $n ) { if ( ! isset( $n['@id'] ) ) continue; if ( isset( $ids[ $n['@id'] ] ) ) $errors[] = '@id repetido: ' . $n['@id']; $ids[ $n['@id'] ] = true; }
	$walk = function( $value, $depth ) use ( &$walk, &$errors, $ids ) {
		if ( ! is_array( $value ) ) return;
		if ( $depth > 0 && 1 === count( $value ) && isset( $value['@id'] ) ) { if ( ! isset( $ids[ $value['@id'] ] ) ) $errors[] = 'referencia sin definir: ' . $value['@id']; return; }
		foreach ( $value as $key => $child ) if ( '@id' !== $key ) $walk( $child, $depth + 1 );
	};
	foreach ( $graph as $n ) $walk( $n, 0 );
	return $errors;
}

// --- La página: un servicio con un acordeón de preguntas frecuentes ---
$home = 'https://servicios.test/';
$url  = $home . 'diseno-web/';
$site = array( 'home' => $home, 'name' => 'Estudio', 'org_name' => 'Estudio', 'org_type' => 'Organization', 'org_url' => '', 'logo' => $home . 'logo.png', 'image' => '', 'same_as' => array(), 'email' => '', 'language' => 'es-MX', 'local' => null );
$page = array( 'kind' => 'singular', 'home' => false, 'url' => $url, 'title' => 'Diseño web | Estudio', 'headline' => 'Diseño web', 'description' => 'Sitios rápidos y claros para tu negocio.', 'published' => '2026-01-02T10:00:00-06:00', 'modified' => '2026-02-03T10:00:00-06:00', 'image' => $home . 'diseno.jpg',
	'breadcrumbs' => array( array( 'name' => 'Inicio', 'url' => $home ), array( 'name' => 'Diseño web', 'url' => $url ) ), 'entity' => array( 'type' => 'Service' ), 'profile' => array(), 'author' => array(), 'chosen' => 'Service', 'spatial' => array( '@type' => 'City', 'name' => 'Ciudad Ejemplo' ) );
$visible  = array( '¿Cuánto tarda un sitio web?' => 'Entre cuatro y seis semanas, según el contenido.', '¿Incluye el dominio & el hosting?' => 'Sí, el primer año.' );
$hidden   = array( '¿Pregunta que no se ve en la página?' => 'Respuesta que tampoco se ve.' );
$question = function( $q, $a ) { return array( '@type' => 'Question', 'name' => $q, 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $a ) ); };
$faq_node = function( array $pairs ) use ( $question ) { $node = array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array() ); foreach ( $pairs as $q => $a ) $node['mainEntity'][] = $question( $q, $a ); return $node; };
$script   = function( $data ) { return '<script type="application/ld+json">' . json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>'; };
$accordion = function( array $pairs ) { $html = ''; foreach ( $pairs as $q => $a ) $html .= '<div class="e-n-accordion-item"><summary>' . htmlspecialchars( $q ) . '</summary><div><p>' . htmlspecialchars( $a ) . '</p></div></div>'; return $html; };
$own      = $G::build( $site, $page );
$service_before = nodes_of( $own, 'Service' )[0];
check( array( 'Organization', 'WebSite', 'WebPage', 'BreadcrumbList', 'Service' ) === array_map( function( $n ) { return implode( '+', types_of( $n ) ); }, $own ) && array( '@id' => $url . '#service' ) === $own[2]['mainEntity'], 'grafo propio de una página de servicio: el Service es la entidad principal' );
$html = '<html><head><title>Diseño web</title>' . $G::script( $own ) . '</head><body><h1>Diseño web</h1><p>Sitios rápidos y claros para tu negocio.</p>' . $accordion( $visible ) . $script( $faq_node( $visible + $hidden ) ) . '</body></html>';

// --- F1: los dos en el mismo @graph ---
list( $after, $log ) = $G::unify( $html, $page );
$graph   = graph_in( $after );
$kinds   = array_map( function( $n ) { return implode( '+', types_of( $n ) ); }, $graph );
check( array( 'Organization', 'WebSite', 'WebPage+FAQPage', 'BreadcrumbList', 'Service' ) === $kinds, 'F1: Service y FAQPage en el mismo @graph (hoy el FAQPage se retira): ' . implode( ', ', $kinds ) . ' · ' . implode( ' | ', $log ) );
$webpage = nodes_of( $graph, 'FAQPage' )[0];
$service = nodes_of( $graph, 'Service' )[0];
check( $url . '#webpage' === $webpage['@id'] && $url === $webpage['url'], 'F1: el FAQPage es el propio WebPage de la URL, no una página aparte' );
check( array( '@id' => $url . '#webpage' ) === $service['mainEntityOfPage'], 'F1: el Service sigue unido a la página por mainEntityOfPage' );
check( (bool) preg_grep( '/junto al Service/', $log ), 'F1: el registro de la unificación lo dice: ' . implode( ' | ', $log ) );

// --- F2: campos obligatorios de Google y auditor propio ---
check( array() === google_faq_errors( $graph, $after ), 'F2: FAQPage cumple lo obligatorio de Google: ' . implode( '; ', google_faq_errors( $graph, $after ) ) );
check( array() === service_errors( $graph, $url ), 'F2: Service completo y enlazado: ' . implode( '; ', service_errors( $graph, $url ) ) );
check( array() === reference_errors( $graph ), 'F2: referencias por @id resueltas: ' . implode( '; ', reference_errors( $graph ) ) );
$ctx    = array( 'url' => $url, 'home' => false, 'expected' => $G::expected( $site, $page ) );
$report = $R::analyze( $after, $ctx );
$bad    = array_values( array_filter( $report['issues'], function( $i ) { return 'ERROR' === $i['status']; } ) );
check( 1 === $report['blocks'] && ! $bad && ! $report['missing'], 'F2: el auditor del plugin no encuentra errores ni faltantes: ' . json_encode( $bad ?: $report['missing'], JSON_UNESCAPED_UNICODE ) );
$warned = array_values( array_filter( $report['issues'], function( $i ) { return in_array( $i['where'], array( 'WebPage', 'FAQPage', 'Organization', 'WebSite', 'BreadcrumbList' ), true ) || false !== strpos( $i['message'], 'no se define' ) || false !== strpos( $i['message'], 'no corresponde a' ) || false !== strpos( $i['message'], 'no es una propiedad' ); } ) );
check( ! $warned, 'F2: sin avisos de duplicados, referencias sueltas ni propiedades fuera de lugar: ' . json_encode( $warned, JSON_UNESCAPED_UNICODE ) );
$rich = array();
foreach ( $report['rich'] as $row ) $rich[ $row['type'] ] = $row;
check( 'Preguntas frecuentes' === ( $rich['WebPage + FAQPage']['feature'] ?? '' ) && 'ERROR' !== $rich['WebPage + FAQPage']['status'] && 'Servicio' === ( $rich['Service']['feature'] ?? '' ) && 'ERROR' !== $rich['Service']['status'], 'F2: el auditor reconoce las dos entidades sin errores' );

// --- F3: sin datos inventados ---
$names = array_column( $webpage['mainEntity'], 'name' );
check( array_keys( $visible ) === $names, 'F3: sólo las preguntas visibles, en su orden: ' . implode( ' | ', $names ) );
foreach ( $webpage['mainEntity'] as $q ) check( $visible[ $q['name'] ] === $q['acceptedAnswer']['text'] && array( '@type', 'name', 'acceptedAnswer' ) === array_keys( $q ), 'F3: la respuesta es el texto del sitio, sin propiedades añadidas' );
check( false === strpos( $after, 'no se ve en la página' ) && (bool) preg_grep( '/1 pregunta\(s\) de FAQPage retiradas/', $log ), 'F3: la pregunta que no se ve se retira y queda en el registro' );
check( $service_before === $service, 'F3: el Service es exactamente el de antes (ninguna propiedad nueva ni cambiada)' );
$page_before = $own[2];
check( array_diff_key( $webpage, array( '@type' => 1, 'mainEntity' => 1 ) ) === array_diff_key( $page_before, array( '@type' => 1, 'mainEntity' => 1 ) ), 'F3: del WebPage sólo cambian @type y mainEntity' );
check( array( $graph[0], $graph[1], $graph[3] ) === array( $own[0], $own[1], $own[3] ), 'F3: organización, sitio y migas no cambian' );

// --- F4: sin duplicados ---
check( 1 === count( nodes_of( $graph, 'WebPage' ) ) && 1 === count( nodes_of( $graph, 'FAQPage' ) ) && 1 === count( nodes_of( $graph, 'Service' ) ) && count( $graph ) === count( array_unique( array_column( $graph, '@id' ) ) ), 'F4: un nodo por @id, una página y un Service' );
check( 1 === substr_count( $after, 'application/ld+json' ) && false === strpos( $after, '"@type":"FAQPage"' ), 'F4: el bloque suelto del acordeón desaparece del HTML' );
// El mismo acordeón marcado dos veces (el widget y el JSON-LD adicional del editor) y un segundo acordeón con otra pregunta.
$second = array( '¿Dan mantenimiento?' => 'Sí, con un plan mensual.' );
$editor = $faq_node( array( '¿Cuánto tarda un sitio web?' => 'Entre cuatro y seis semanas, según el contenido.' ) ); unset( $editor['@context'] );
list( $head_graph, $head_log ) = $G::merge( $own, array( $editor ), $page, null );
check( array( 'WebPage', 'FAQPage' ) === types_of( $head_graph[2] ) && 1 === count( $head_graph[2]['mainEntity'] ) && 1 === count( nodes_of( $head_graph, 'Service' ) ), 'F4: el JSON-LD adicional del editor también convive con el Service: ' . implode( ' | ', $head_log ) );
$twice = '<html><head>' . $G::script( $head_graph ) . '</head><body><h1>Diseño web</h1>' . $accordion( $visible ) . $script( $faq_node( $visible ) ) . $accordion( $second ) . $script( $faq_node( $second ) ) . '</body></html>';
list( $after_twice, $log_twice ) = $G::unify( $twice, $page );
$graph_twice = graph_in( $after_twice );
$names_twice = array_column( nodes_of( $graph_twice, 'FAQPage' )[0]['mainEntity'], 'name' );
check( array( '¿Cuánto tarda un sitio web?', '¿Incluye el dominio & el hosting?', '¿Dan mantenimiento?' ) === $names_twice, 'F4: cada pregunta una sola vez aunque llegue por dos caminos, y las de otro acordeón se suman: ' . implode( ' | ', $names_twice ) . ' · ' . implode( ' | ', $log_twice ) );
check( array() === google_faq_errors( $graph_twice, $after_twice ) && array() === service_errors( $graph_twice, $url ) && array() === reference_errors( $graph_twice ), 'F4: el grafo con tres fuentes de preguntas sigue cumpliendo: ' . implode( '; ', array_merge( google_faq_errors( $graph_twice, $after_twice ), service_errors( $graph_twice, $url ), reference_errors( $graph_twice ) ) ) );
check( 1 === count( nodes_of( $graph_twice, 'FAQPage' ) ) && $service_before === nodes_of( $graph_twice, 'Service' )[0], 'F4: una sola FAQPage y el mismo Service' );
// La misma pregunta con una respuesta vieja en el JSON-LD del editor y la actual en el acordeón: queda la que se lee en la página.
$stale_editor = $faq_node( array( '¿Cuánto tarda un sitio web?' => 'Dos semanas.' ) ); unset( $stale_editor['@context'] );
list( $stale_head ) = $G::merge( $own, array( $stale_editor ), $page, null );
list( $after_stale, $log_stale ) = $G::unify( '<html><head>' . $G::script( $stale_head ) . '</head><body><h1>Diseño web</h1>' . $accordion( $visible ) . $script( $faq_node( $visible ) ) . '</body></html>', $page );
$stale_questions = nodes_of( graph_in( $after_stale ), 'FAQPage' )[0]['mainEntity'] ?? array();
check( array_keys( $visible ) === array_column( $stale_questions, 'name' ) && $visible['¿Cuánto tarda un sitio web?'] === $stale_questions[0]['acceptedAnswer']['text'] && false === strpos( $after_stale, 'Dos semanas.' ), 'F4: de una pregunta repetida con dos respuestas queda la que el visitante lee: ' . implode( ' | ', $log_stale ) );
check( array() === google_faq_errors( graph_in( $after_stale ), $after_stale ), 'F4: y el resultado cumple' );
// Repetir la unificación sobre su propio resultado no cambia nada (idempotente).
list( $again ) = $G::unify( $after_twice, $page );
check( $again === $after_twice, 'F4: unificar dos veces da el mismo HTML' );

// --- F5: ninguna pregunta visible → sin FAQPage y el Service vuelve a ser la entidad principal ---
$none = '<html><head>' . $G::script( $own ) . '</head><body><h1>Diseño web</h1>' . $script( $faq_node( $hidden ) ) . '</body></html>';
list( $after_none, $log_none ) = $G::unify( $none, $page );
$graph_none = graph_in( $after_none );
check( ! nodes_of( $graph_none, 'FAQPage' ) && 'WebPage' === $graph_none[2]['@type'] && array( '@id' => $url . '#service' ) === $graph_none[2]['mainEntity'] && $graph_none == $own, 'F5: sin preguntas visibles el grafo queda como el propio, con el Service de entidad principal: ' . implode( ' | ', $log_none ) );
check( array() === service_errors( $graph_none, $url ) && array() === reference_errors( $graph_none ), 'F5: el Service sigue completo' );

// --- F6: con la unificación apagada, el JSON-LD adicional del editor pasa por sanitize_own_faq() ---
$editor_all = $faq_node( $visible + $hidden ); unset( $editor_all['@context'] );
list( $head_all ) = $G::merge( $own, array( $editor_all ), $page, null );
$off   = '<html><head>' . $G::script( $head_all ) . '</head><body><h1>Diseño web</h1>' . $accordion( $visible ) . '</body></html>';
$clean = $G::sanitize_own_faq( $off, $page );
$graph_off = graph_in( $clean );
check( array_keys( $visible ) === array_column( nodes_of( $graph_off, 'FAQPage' )[0]['mainEntity'], 'name' ) && array() === google_faq_errors( $graph_off, $clean ) && array() === service_errors( $graph_off, $url ), 'F6: unificación apagada: Service + FAQPage sólo con lo visible' );
$off_none   = '<html><head>' . $G::script( $head_all ) . '</head><body><h1>Diseño web</h1></body></html>';
$graph_off0 = graph_in( $G::sanitize_own_faq( $off_none, $page ) );
check( ! nodes_of( $graph_off0, 'FAQPage' ) && array( '@id' => $url . '#service' ) === $graph_off0[2]['mainEntity'], 'F6: unificación apagada y nada visible: vuelve el Service como entidad principal' );

// --- F7: bordes ---
list( $empty_graph, $empty_log ) = $G::merge( $own, array( array( '@type' => 'FAQPage', 'mainEntity' => array() ), array( '@type' => 'FAQPage' ) ), $page, '' );
check( $empty_graph == $own && 2 === count( preg_grep( '/entidad principal distinta de FAQ/', $empty_log ) ), 'F7: un FAQPage sin preguntas no desplaza al Service' );
// El Service llega después de las preguntas (JSON-LD adicional en una página sin tipo elegido).
$plain_page = array( 'entity' => null, 'chosen' => '' ) + $page;
$later      = array( '@type' => 'Service', 'name' => 'Diseño web', 'provider' => array( '@id' => $home . '#organization' ) );
list( $late_graph ) = $G::merge( $G::build( $site, $plain_page ), array( $faq_node( $visible ), $later ), $plain_page, null );
$late_service = nodes_of( $late_graph, 'Service' )[0];
check( 1 === count( nodes_of( $late_graph, 'FAQPage' ) ) && array( '@id' => $url . '#webpage' ) === $late_service['mainEntityOfPage'] && $url . '#service' === $late_service['@id'], 'F7: el Service que llega después de las preguntas queda unido a la página' );
check( array() === reference_errors( $late_graph ), 'F7: sin referencias sueltas' );
// Un FAQPage de otra URL no se toca (sigue siendo un nodo aparte, como antes).
list( $other_graph ) = $G::merge( $own, array( array( '@type' => 'FAQPage', 'url' => $home . 'preguntas/', 'mainEntity' => array( $question( '¿Otra página?', 'Sí.' ) ) ) ), $page, null );
check( array( '@id' => $url . '#service' ) === $other_graph[2]['mainEntity'] && 'WebPage' === $other_graph[2]['@type'], 'F7: las preguntas de otra URL no entran en esta página' );

// --- F8: alcance. Sólo Service; un artículo conserva su entidad principal y el FAQPage se retira como antes ---
$post_page = array( 'entity' => array( 'type' => 'BlogPosting' ), 'chosen' => '', 'author' => array( 'name' => 'Ana', 'slug' => 'ana', 'url' => $home . 'autor/ana/' ) ) + $page;
$post_own  = $G::build( $site, $post_page );
list( $post_graph, $post_log ) = $G::merge( $post_own, array( $faq_node( $visible ) ), $post_page, null );
check( $post_graph == $post_own && 1 === count( preg_grep( '/entidad principal distinta de FAQ/', $post_log ) ), 'F8: un artículo con preguntas no cambia (alcance: sólo Service)' );

echo "Service + FAQPage en un mismo @graph: OK ($checks comprobaciones)\n";
