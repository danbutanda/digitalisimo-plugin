<?php
/**
 * RM9: comprobaciones del análisis de contenido, sin WordPress. Fase 3 de docs/fusion/seo-lo-mejor.md: legibilidad en
 * español (silabeo, índice Szigriszt-Pazos/INFLESZ, oraciones y párrafos largos, pasiva, transiciones, comienzos
 * repetidos, subtítulos), formas de palabra de la keyword, keywords secundarias, canibalización y que el resultado en
 * inglés no cambia.
 */
require_once __DIR__ . '/fixtures/php74.php';
define( 'ABSPATH', __DIR__ );
function add_action() {}
function wp_strip_all_tags( $text ) { return trim( strip_tags( (string) $text ) ); }
function remove_accents( $text ) { return strtr( (string) $text, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N' ) ); }
function sanitize_text_field( $text ) { return trim( strip_tags( (string) $text ) ); }
function sanitize_title( $text ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( (string) $text ) ) ), '-' ); }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
require __DIR__ . '/../digitalisimo-seo/includes/class-keyword-match.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-links.php';
require __DIR__ . '/../digitalisimo-seo/includes/class-content-analysis.php';
// Fase 3 (análisis en español): legibilidad propia. Sin la clase, la prueba falla aquí con un mensaje claro.
if ( is_file( __DIR__ . '/../digitalisimo-seo/includes/class-readability.php' ) ) require __DIR__ . '/../digitalisimo-seo/includes/class-readability.php';
function check( $condition, $message ) { if ( ! $condition ) throw new RuntimeException( $message ); }
$a = Digitalisimo_Integrations_Content_Analysis::class;
$status = function( $result ) { return array_column( $result['checks'], 'status', 'id' ); };
$body = '<p>El diseño web profesional ayuda a vender.</p>' . str_repeat( '<p>' . str_repeat( 'Texto útil sobre la empresa y sus servicios. ', 10 ) . '</p>', 5 ) . '<h2>Diseño web a medida</h2><p>' . str_repeat( 'Más contenido valioso para el lector. ', 20 ) . ' diseño web.</p><img src="/x.jpg" alt="Ejemplo de diseño web"><a href="/contacto/">contacto</a>';
$good = $a::analyze( array( 'keyword' => 'Diseño web', 'title' => 'Diseño web para empresas en Monterrey', 'description' => str_repeat( 'Creamos diseño web rápido, claro y a medida para tu negocio. ', 2 ) . 'Pide tu cotización.', 'url' => 'https://s.test/diseno-web/', 'home' => 'https://s.test/', 'html' => $body ) );
$s = $status( $good );
foreach ( array( 'keyword_title', 'keyword_title_start', 'keyword_description', 'keyword_slug', 'keyword_intro', 'keyword_subheadings', 'keyword_alt', 'keyword_unique', 'content_length', 'title_length', 'description_length', 'links_internal', 'short_paragraphs', 'media' ) as $id ) check( 'pass' === ( $s[ $id ] ?? '' ), "Contenido bien hecho: $id debe pasar (" . ( $s[ $id ] ?? 'falta' ) . ')' );
check( 'info' === $s['links_external'], 'Los enlaces externos sólo informan.' );
check( $good['score'] >= 90, 'Puntuación alta: ' . $good['score'] );

$bad = $a::analyze( array( 'keyword' => 'seo local', 'title' => 'Inicio', 'description' => '', 'url' => 'https://s.test/' . str_repeat( 'pagina-larga-', 8 ) . '/', 'home' => 'https://s.test/', 'html' => '<p>' . str_repeat( 'palabra ', 160 ) . '</p>', 'duplicates' => array( 'Otra página' ) ) );
$s = $status( $bad );
check( 'fail' === $s['keyword_title'] && 'fail' === $s['content_length'] && 'fail' === $s['description_length'], 'Lo esencial que falta suspende.' );
check( 'warn' === $s['keyword_unique'] && false !== strpos( $bad['checks'][ array_search( 'keyword_unique', array_column( $bad['checks'], 'id' ), true ) ]['detail'], 'Otra página' ), 'La canibalización nombra el otro contenido.' );
check( 'warn' === $s['short_paragraphs'] && 'warn' === $s['slug_length'] && 'warn' === $s['media'] && 'warn' === $s['links_internal'], 'Párrafo largo, URL larga, sin medios ni enlaces internos.' );
check( ! isset( $s['keyword_title_start'] ) && ! isset( $s['keyword_alt'] ), 'No se evalúa lo que no aplica.' );
check( $bad['score'] < 40, 'Puntuación baja: ' . $bad['score'] );

$stuffed = $a::analyze( array( 'keyword' => 'zapatos', 'title' => 'Zapatos', 'description' => 'x', 'url' => '', 'home' => 'https://s.test/', 'html' => '<p>' . str_repeat( 'zapatos baratos ', 40 ) . '</p>' ) );
check( 'warn' === $status( $stuffed )['keyword_density'] && false !== strpos( $stuffed['checks'][ array_search( 'keyword_density', array_column( $stuffed['checks'], 'id' ), true ) ]['detail'], 'Es mucho' ), 'La sobreoptimización se avisa.' );
$none = $a::analyze( array( 'keyword' => '', 'title' => 'Título de prueba suficientemente largo', 'description' => '', 'url' => '', 'home' => 'https://s.test/', 'html' => '' ) );
check( ! array_filter( array_column( $none['checks'], 'id' ), function( $id ) { return 0 === strpos( $id, 'keyword_' ); } ), 'Sin keyword no hay comprobaciones de keyword.' );

/* ---------------------------------------------------------------------------------------------------------------- */
/* Fase 3 de «lo mejor de cada plugin SEO»: análisis en español (legibilidad, formas de palabra y secundarias).      */
/* Textos de referencia inventados; ninguno sale de otro plugin.                                                      */
/* ---------------------------------------------------------------------------------------------------------------- */
check( class_exists( 'Digitalisimo_Integrations_Readability' ), 'Falta la legibilidad en español (Digitalisimo_Integrations_Readability).' );
$R = 'Digitalisimo_Integrations_Readability';
$K = 'Digitalisimo_Integrations_Keyword_Match';
$by_id = function( $checks ) { $out = array(); foreach ( $checks as $c ) $out[ $c['id'] ] = $c; return $out; };

// 1. Silabeo en español: diptongos, hiatos (también por tilde), triptongos, u muda (que, gui) y ü, y final.
$syllables = array(
	'camión' => 2, 'país' => 2, 'ciudad' => 2, 'guitarra' => 3, 'queso' => 2, 'guerra' => 2, 'pingüino' => 3, 'aéreo' => 4,
	'oído' => 3, 'buey' => 1, 'Uruguay' => 3, 'ahora' => 3, 'murciélago' => 4, 'leer' => 2, 'reír' => 2, 'construí' => 2,
	'hielo' => 2, 'huevo' => 2, 'baúl' => 2, 'cuidado' => 3, 'biología' => 4, 'poesía' => 4, 'teatro' => 3,
	'averigüéis' => 4, 'Monterrey' => 3, 'electricidad' => 5, 'y' => 1, 'rey' => 1, 'que' => 1, 'plomería' => 4,
	'fontanero' => 4, 'búho' => 2, 'día' => 2, 'dio' => 1, 'río' => 2, 'CAMIÓN' => 2, 'tubería' => 4, 'agua' => 2,
);
foreach ( $syllables as $word => $n ) check( $n === $R::syllables( $word ), "Silabeo: «{$word}» tiene {$n} sílabas, no " . $R::syllables( $word ) . '.' );

// 2. Índice de lectura: Szigriszt-Pazos con la escala INFLESZ.
check( 72.2 === round( $R::szigriszt( 100, 200, 10 ), 1 ), 'Szigriszt-Pazos: 206,835 − 62,3 × 2 − 10 = 72,2 (' . $R::szigriszt( 100, 200, 10 ) . ').' );
check( null === $R::szigriszt( 0, 0, 0 ), 'Sin palabras no hay índice.' );
foreach ( array( '39.9' => 'muy difícil', '40' => 'algo difícil', '54.9' => 'algo difícil', '55' => 'normal', '64.9' => 'normal', '65' => 'bastante fácil', '80' => 'muy fácil' ) as $value => $label ) check( $label === $R::level( (float) $value )['label'], "INFLESZ: {$value} es «{$label}», no «" . $R::level( (float) $value )['label'] . '».' );

// 3. Idioma: las reglas del español sólo se aplican a textos en español.
$en_html = '<p>Web design shoes help small business owners sell online. Our team builds fast websites.</p>' . str_repeat( '<p>We design clean pages, write clear copy and test every form before launch so customers can buy without friction. </p>', 6 ) . '<h2>Web design shoe stores</h2><p>' . str_repeat( 'Good design makes the store easy to use. ', 15 ) . '</p><img src="/a.jpg" alt="Shoe store website"><a href="/contact/">contact</a><a href="https://example.org/">source</a>';
check( ! $R::is_spanish( wp_strip_all_tags( $en_html ) ), 'Un texto en inglés no es español.' );
check( $R::is_spanish( 'Reparamos fugas de agua en casas y negocios de la ciudad, con garantía para que no te preocupes por nada.' ), 'Un texto en español se reconoce.' );
check( $R::is_spanish( 'Plomería 24 horas', 'es_MX' ) && ! $R::is_spanish( 'Plomería 24 horas', 'en_US' ), 'Un texto muy corto usa el idioma del sitio.' );

// 4. Formas de palabra: plural (-s, -es, -ces/-z), género (-o/-a, -or/-ora), invariables, tildes y mayúsculas, y
//    artículos y preposiciones que no cuentan. Sólo con $forms (texto en español).
$pairs = array(
	array( 'zapato', 'Zapatos rojos' ), array( 'zapatos', 'un zapato rojo' ), array( 'luz', 'luces led' ), array( 'luces', 'una luz' ),
	array( 'lápiz', 'lapices de color' ), array( 'doctora', 'los doctores' ), array( 'vendedor', 'vendedoras' ), array( 'país', 'otros paises' ),
	array( 'pais', 'todo el país' ), array( 'camión', 'camiones de carga' ), array( 'ciudad', 'Ciudades' ), array( 'inglés', 'clases de inglesa' ),
	array( 'clase', 'clases' ), array( 'crisis', 'la crisis' ), array( 'lunes', 'los lunes' ), array( 'actriz', 'actrices' ),
	array( 'PLOMERÍA', 'plomeria' ), array( 'plomero en Monterrey', 'Somos plomeros de Monterrey.' ), array( 'plomero en Monterrey', 'una Plomera en MONTERREY' ),
	array( 'reparación de calentadores', 'reparaciones del calentador' ), array( 'el mejor taller', 'mejores talleres' ),
);
foreach ( $pairs as $p ) check( $K::contains( $p[1], $p[0], true ), "Formas: «{$p[0]}» debe encontrarse en «{$p[1]}»." );
foreach ( array( array( 'plomero en Monterrey', 'plomero en Saltillo' ), array( 'carro', 'carrito' ), array( 'plomero en Monterrey', 'Monterrey tiene un plomero' ), array( 'casa', 'casino' ),
	// Revisión: el género sólo une oficios y personas; «casa» no es «caso», ni «pena» es «pene», ni «puerta» es «puerto».
	array( 'casa', 'un caso' ), array( 'casas', 'los casos' ), array( 'pena', 'pene' ), array( 'puerta', 'puerto' ), array( 'modo', 'la moda' ),
	// Revisión: una coincidencia no cruza el fin de una oración.
	array( 'plomero en Monterrey', 'Llama al plomero. En Monterrey atendemos todo el día.' ), array( 'fuga de gas', '¿Tienes una fuga? De gas, de agua o de luz.' ),
) as $p ) check( ! $K::contains( $p[1], $p[0], true ), "Formas: «{$p[0]}» no debe encontrarse en «{$p[1]}»." );
check( ! $K::contains( 'Somos plomeros de Monterrey.', 'plomero en Monterrey' ), 'Sin $forms la comparación sigue siendo la de antes (literal).' );
check( 3 === $K::count( 'Plomeros de Monterrey. Un plomero en Monterrey. La plomera de Monterrey.', 'plomero en Monterrey', true ), 'Cuenta las tres formas.' );
foreach ( array( array( 'médico', 'una médica' ), array( 'psicólogo', 'psicólogas' ), array( 'veterinario', 'veterinarias' ), array( 'patrón', 'la patrona' ), array( 'mexicano', 'mexicanas' ) ) as $p ) check( $K::contains( $p[1], $p[0], true ), "Género de oficios y personas: «{$p[0]}» en «{$p[1]}»." );
check( $K::same( 'plomero en Monterrey', 'Plomeros de Monterrey' ) && ! $K::same( 'plomero en Monterrey', 'plomero Saltillo' ) && ! $K::same( 'plomero en Monterrey', 'plomero' ), 'Misma búsqueda con otra forma, no otra búsqueda.' );

// 5. Textos de referencia.
$facil = '<p>Reparamos fugas de agua en casas y negocios de Monterrey. Llegamos en menos de una hora. Además, te damos el precio antes de empezar.</p>'
	. '<h2>Cómo trabajamos</h2><p>Primero revisamos la tubería. Luego te explicamos qué falla y cuánto cuesta. Si estás de acuerdo, la arreglamos en el momento. Por eso nuestros clientes nos vuelven a llamar.</p>'
	. '<h2>Qué incluye el servicio</h2><p>Todas las piezas tienen garantía de un año. También limpiamos el área al terminar. Así tu casa queda lista para usar.</p>'
	. '<h2>Pide tu visita</h2><p>Escríbenos por WhatsApp o llámanos. Te contestamos rápido, de día y de noche. Nuestro equipo está listo para ayudarte hoy mismo. Mientras tanto, cierra la llave de paso para evitar más daños.</p>';
$r = $R::analyze( $facil );
$c = $by_id( $r['checks'] );
check( 'es' === $r['language'] && $r['applies'], 'Texto fácil: se analiza en español.' );
foreach ( array( 'sentence_length', 'paragraph_length', 'passive_voice', 'transition_words', 'repeated_starts', 'subheading_distribution', 'reading_ease' ) as $id ) check( 'pass' === ( $c[ $id ]['status'] ?? '' ), "Texto fácil: {$id} debe pasar (" . ( $c[ $id ]['status'] ?? 'falta' ) . ': ' . ( $c[ $id ]['detail'] ?? '' ) . ')' );
check( $r['stats']['index'] >= 65 && in_array( $r['stats']['level'], array( 'bastante fácil', 'muy fácil' ), true ), 'Texto fácil: índice ≥ 65 (' . $r['stats']['index'] . ', ' . $r['stats']['level'] . ').' );
check( $r['score'] >= 90, 'Texto fácil: legibilidad alta (' . $r['score'] . ').' );

$dificil = '<p>' . str_repeat( 'La implementación sistemática de metodologías administrativas interdisciplinarias en organizaciones gubernamentales latinoamericanas requiere consideraciones epistemológicas, presupuestales y jurisdiccionales extraordinariamente complejas, cuya articulación institucional depende de la disponibilidad de infraestructura tecnológica, de la profesionalización burocrática y de la consolidación normativa de procedimientos interinstitucionales verificables. ', 4 ) . '</p>';
$r = $R::analyze( $dificil );
$c = $by_id( $r['checks'] );
check( 'fail' === $c['reading_ease']['status'] && $r['stats']['index'] < 40 && 'muy difícil' === $r['stats']['level'], 'Texto difícil: índice < 40 (' . $r['stats']['index'] . ').' );
check( 'fail' === $c['sentence_length']['status'] && false !== strpos( $c['sentence_length']['detail'], '25 palabras' ), 'Texto difícil: oraciones largas (' . $c['sentence_length']['detail'] . ').' );
check( 'fail' === $c['transition_words']['status'], 'Texto difícil: sin palabras de transición.' );
check( 'warn' === $c['repeated_starts']['status'] && false !== stripos( $c['repeated_starts']['detail'], 'La implementación' ), 'Texto difícil: tres oraciones seguidas empiezan igual (' . $c['repeated_starts']['detail'] . ').' );
check( $r['score'] < 50, 'Texto difícil: legibilidad baja (' . $r['score'] . ').' );

$pasiva = '<p>La tubería fue reparada por el técnico. Las fugas fueron detectadas a tiempo. El presupuesto será aprobado mañana. Los equipos son revisados cada año por nuestro personal. El servicio es rápido y el precio es justo. Mi casa es un lugar tranquilo. El resultado es bueno. Aquí se reparan calentadores y se instalan tinacos. Llámanos hoy.</p>';
$r = $R::analyze( $pasiva );
$c = $by_id( $r['checks'] );
check( 4 === $r['stats']['passive'] && 'warn' === $c['passive_voice']['status'], 'Pasiva: cuatro oraciones con ser + participio, ni «es rápido» ni «es bueno» (' . $r['stats']['passive'] . ').' );
check( false !== strpos( $c['passive_voice']['detail'], 'fue reparada' ), 'Pasiva: el detalle da un ejemplo (' . $c['passive_voice']['detail'] . ').' );
check( isset( $c['se_passive'] ) && 'info' === $c['se_passive']['status'] && 1 === $r['stats']['se_passive'], 'Pasiva con «se»: aviso suave que no puntúa.' );
check( ! isset( $R::analyze( $facil )['stats']['se_passive'] ) || 0 === $R::analyze( $facil )['stats']['se_passive'], 'Sin «se» pasivo no hay aviso.' );

// Revisión: los shortcodes no cuentan como texto; «no» y «etc.» al final cierran la oración.
$b = $R::blocks( '<p>[gallery ids="1,2,3"] Hola mundo. [boton url="/x/"]Pide tu cita[/boton]</p>' );
check( 'Hola mundo. Pide tu cita' === $b[0]['text'], 'Sin shortcodes: «' . $b[0]['text'] . '».' );
check( 2 === count( $R::sentences( 'Le dije que no. Luego llamé al técnico.' ) ) && 2 === count( $R::sentences( 'Traemos pinzas, llaves, etc. Todo listo para trabajar.' ) ), '«no.» y «etc.» al final cierran la oración.' );
check( 1 === count( $R::sentences( 'El Dr. Pérez y la Lic. Ruiz atienden en la Av. Juárez.' ) ), 'Dr., Lic. y Av. no cortan la oración.' );
// Revisión: participios que funcionan como adjetivo no son pasiva.
$adj = '<p>Mi hermano es educado. Juan es casado y su papá ya es jubilado. El cupo es limitado. Ella es muy ocupada. El técnico es capacitado y es certificado por la norma. Llámanos hoy para agendar una visita a tu casa o negocio con el equipo de siempre, sin costo de revisión y con precio cerrado antes de empezar.</p>';
$r = $R::analyze( $adj );
check( 1 === $r['stats']['passive'], 'Participios adjetivales (educado, casado, jubilado, limitado, capacitado) no cuentan; «es certificado por» sí: ' . $r['stats']['passive'] );

// Párrafos largos y subtítulos cada ~300 palabras.
$frase = 'Texto claro y corto para el lector. ';
$r = $by_id( $R::analyze( str_repeat( '<p>' . str_repeat( $frase, 5 ) . '</p>', 10 ) )['checks'] );
check( 'fail' === $r['subheading_distribution']['status'], 'Más de 300 palabras sin subtítulos: falla.' );
$r = $by_id( $R::analyze( '<h2>Uno</h2>' . str_repeat( '<p>' . str_repeat( $frase, 5 ) . '</p>', 12 ) . '<h2>Dos</h2><p>' . $frase . '</p>' )['checks'] );
check( 'warn' === $r['subheading_distribution']['status'] && false !== strpos( $r['subheading_distribution']['detail'], '420' ), 'Una sección de 420 palabras: aviso (' . $r['subheading_distribution']['detail'] . ').' );
$r = $by_id( $R::analyze( str_repeat( '<h2>Parte</h2>' . str_repeat( '<p>' . str_repeat( $frase, 5 ) . '</p>', 6 ), 3 ) )['checks'] );
check( 'pass' === $r['subheading_distribution']['status'], 'Un subtítulo cada 210 palabras: pasa.' );
$r = $by_id( $R::analyze( '<p>' . str_repeat( $frase, 30 ) . '</p>' )['checks'] );
check( 'fail' === $r['paragraph_length']['status'], 'Un párrafo de 210 palabras: falla.' );
$r = $by_id( $R::analyze( '<p>' . str_repeat( $frase, 23 ) . '</p>' )['checks'] );
check( 'warn' === $r['paragraph_length']['status'], 'Un párrafo de 161 palabras: aviso.' );
$r = $by_id( $R::analyze( '<p>Reparamos fugas de agua. Reparamos boilers de gas. Reparamos tinacos y cisternas. Instalamos medidores nuevos. El equipo llega en una hora a tu casa. Te damos garantía de un año en todo lo que hacemos para ti. Además, limpiamos al terminar.</p><p>Llámanos o escríbenos hoy y con gusto te atendemos en Monterrey y su zona.</p>' )['checks'] );
check( 'warn' === $r['repeated_starts']['status'] && false !== strpos( $r['repeated_starts']['detail'], 'Reparamos' ), 'Comienzos repetidos: tres «Reparamos» seguidos.' );
$corto = $R::analyze( '<p>Plomería en Monterrey.</p>' );
check( ! $corto['checks'] && null === $corto['score'] && false !== strpos( $corto['note'], '50 palabras' ), 'Un texto corto no se califica: lo dice.' );
check( ! $R::analyze( $en_html )['applies'], 'Un texto en inglés no recibe reglas del español.' );

// 6. Análisis completo: keyword principal con formas, secundarias y páginas que compiten.
$plom = '<p>Somos plomeros de Monterrey con más de diez años de experiencia. Si buscas un plomero en Monterrey que llegue rápido, estás en el lugar correcto.</p>'
	. '<h2>Destapar drenajes sin romper el piso</h2><p>Para destapar drenajes usamos equipo de presión. Además, revisamos la tubería con cámara. Una plomera de Monterrey de nuestro equipo te explica todo antes de empezar. También sabemos destapar drenajes de cocina y destapar drenajes de baño.</p>'
	. '<h2>Otros servicios</h2><p>Revisamos instalaciones de gas y reparamos cualquier fuga de gas con material certificado. Te damos garantía por escrito.</p><img src="/p.jpg" alt="Plomeros de Monterrey trabajando"><a href="/contacto/">contacto</a>';
$full = $a::analyze( array(
	'keyword' => 'plomero en Monterrey', 'keywords' => array( 'plomero en Monterrey', 'destapar drenaje', 'calentador de agua', 'Plomeros de Monterrey', 'fuga de gas' ),
	'title' => 'Plomeros de Monterrey: servicio las 24 horas', 'description' => 'Plomero en Monterrey las 24 horas: fugas, drenajes y gas con garantía por escrito. Llegamos en menos de una hora a tu casa o negocio.',
	'url' => 'https://s.test/plomero-monterrey/', 'home' => 'https://s.test/', 'html' => $plom,
	'secondary_owners' => array( 'fuga de gas' => array( 'Fugas de gas en San Nicolás' ) ),
	'similar' => array( array( 'title' => 'Plomería en Monterrey (copia)', 'similarity' => 82 ) ),
) );
$s = $status( $full );
foreach ( array( 'keyword_title', 'keyword_title_start', 'keyword_description', 'keyword_intro', 'keyword_alt' ) as $id ) check( 'pass' === $s[ $id ], "Principal con formas: {$id} debe pasar ({$s[ $id ]})." );
check( 'warn' === $s['content_unique'] && false !== strpos( $by_id( $full['checks'] )['content_unique']['detail'], 'Plomería en Monterrey (copia)' ) && false !== strpos( $by_id( $full['checks'] )['content_unique']['detail'], '82 %' ), 'Canibalización por texto casi igual (análisis del sitio): nombra la otra página.' );
check( 'es' === $full['language'] && $full['readability']['applies'], 'El análisis completo trae la legibilidad en español.' );
$sec = array(); foreach ( $full['secondary'] as $row ) $sec[ $row['keyword'] ] = $by_id( $row['checks'] );
check( 4 === count( $sec ) && ! isset( $sec['plomero en Monterrey'] ), 'Cuatro secundarias analizadas, sin repetir la principal.' );
check( 'pass' === $sec['destapar drenaje']['secondary_text']['status'] && 'pass' === $sec['destapar drenaje']['secondary_subheadings']['status'], 'Secundaria en el texto y en un subtítulo.' );
check( 'warn' === $sec['destapar drenaje']['secondary_vs_primary']['status'] && false !== strpos( $sec['destapar drenaje']['secondary_vs_primary']['detail'], '4' ), 'Secundaria que aparece más que la principal: compite con ella (' . $sec['destapar drenaje']['secondary_vs_primary']['detail'] . ').' );
check( 'warn' === $sec['calentador de agua']['secondary_text']['status'], 'Secundaria ausente del texto: aviso.' );
check( array( 'secondary_same' ) === array_keys( $sec['Plomeros de Monterrey'] ) && 'warn' === $sec['Plomeros de Monterrey']['secondary_same']['status'], 'Secundaria que es la principal en otra forma: un solo aviso.' );
check( 'warn' === $sec['fuga de gas']['secondary_owner']['status'] && false !== strpos( $sec['fuga de gas']['secondary_owner']['detail'], 'Fugas de gas en San Nicolás' ), 'Secundaria que es la principal de otra página: aviso con su nombre.' );
foreach ( $full['secondary'] as $row ) check( is_int( $row['score'] ) && $row['score'] >= 0 && $row['score'] <= 100, 'Cada secundaria lleva su puntuación.' );

// 7. Lo existente en inglés no cambia: mismos estados, puntuación y detalle que antes de la fase 3.
$en_cases = array(
	array( array( 'keyword' => 'web design shoe', 'title' => 'Web design shoe stores for small business', 'description' => str_repeat( 'Web design for shoe stores that sell online. ', 3 ), 'url' => 'https://s.test/web-design-shoes/', 'home' => 'https://s.test/', 'html' => $en_html ), 88, '{"keyword_title":"pass","keyword_title_start":"pass","keyword_description":"warn","keyword_slug":"pass","keyword_intro":"pass","keyword_subheadings":"pass","keyword_alt":"warn","keyword_density":"pass","keyword_unique":"pass","content_length":"fail","title_length":"pass","description_length":"pass","slug_length":"pass","links_internal":"pass","links_external":"info","short_paragraphs":"pass","media":"pass"}', 'Aparece 2 veces (2.4 %). Es un uso natural.' ),
	array( array( 'keyword' => 'web designs', 'title' => 'Web design for stores', 'description' => 'Short.', 'url' => 'https://s.test/design/', 'home' => 'https://s.test/', 'html' => $en_html ), 60, '{"keyword_title":"fail","keyword_description":"warn","keyword_slug":"warn","keyword_intro":"warn","keyword_subheadings":"warn","keyword_alt":"warn","keyword_density":"warn","keyword_unique":"pass","content_length":"fail","title_length":"warn","description_length":"warn","slug_length":"pass","links_internal":"pass","links_external":"info","short_paragraphs":"pass","media":"pass"}', 'Aparece 0 veces (0.0 %). Es poco: el tema puede no quedar claro.' ),
	array( array( 'keyword' => 'shoes', 'title' => 'Shoe store pages', 'description' => '', 'url' => 'https://s.test/shoe/', 'home' => 'https://s.test/', 'html' => $en_html ), 60, '{"keyword_title":"fail","keyword_description":"warn","keyword_slug":"warn","keyword_intro":"pass","keyword_subheadings":"warn","keyword_alt":"warn","keyword_density":"warn","keyword_unique":"pass","content_length":"fail","title_length":"warn","description_length":"fail","slug_length":"pass","links_internal":"pass","links_external":"info","short_paragraphs":"pass","media":"pass"}', 'Aparece 1 vez (0.4 %). Es poco: el tema puede no quedar claro.' ),
);
foreach ( $en_cases as $i => $case ) {
	// Revisión: en otro idioma tampoco cambia con páginas de texto casi igual (eso es del análisis en español).
	$r = $a::analyze( $case[0] + array( 'similar' => array( array( 'title' => 'Copy of the page', 'similarity' => 90 ) ) ) );
	check( $case[1] === $r['score'] && $case[2] === json_encode( $status( $r ) ) && $case[3] === $by_id( $r['checks'] )['keyword_density']['detail'], "Inglés {$i}: el resultado cambió: " . $r['score'] . ' ' . json_encode( $status( $r ) ) );
	check( ! $r['readability']['applies'] && array() === $r['secondary'], "Inglés {$i}: sin legibilidad en español ni secundarias." );
}
// Revisión: las páginas «casi iguales» salen del análisis del sitio sin sus grupos informativos (productos parecidos,
// que nunca se redirigen).
class Digitalisimo_Integrations_Site_Analysis { public static function results() { return array( 'clusters' => array( array( 'inform' => false, 'ids' => array( 7, 8 ), 'max' => 0.82 ), array( 'inform' => true, 'ids' => array( 7, 9 ), 'max' => 0.95 ) ) ); } }
function get_the_title( $id ) { return 'Página ' . (int) $id; }
$similar = digi_test_accessible( new ReflectionMethod( $a, 'similar' ) )->invoke( null, 7 );
check( array( array( 'title' => 'Página 8', 'similarity' => 82 ) ) === $similar, 'Sólo el grupo que no es informativo: ' . json_encode( $similar ) );
echo "Análisis de contenido: comprobaciones, estados y puntuación correctos; legibilidad, formas de palabra y secundarias en español.\n";
