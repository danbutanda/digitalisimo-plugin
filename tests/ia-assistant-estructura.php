<?php
/**
 * IA Tools · la estructura de una página con su contenido, las lecturas que llegan sin tiempo y las entradas de una
 * categoría o etiqueta (conversación real del 2026-12-07, con IA Tools 1.0.103: 49 de 51 lecturas de estructura con
 * include_content llegaron sin contenido; el modelo pidió rama por rama, 56 lecturas en un turno, hasta agotar el
 * tiempo, y las que llegaron tarde salieron como error; y no había forma de ver las entradas de una etiqueta). Sin
 * WordPress y con el modelo simulado (`digitalisimo_ai_assistant_pre_model`):
 *   E1  una rama pequeña con include_content llega completa, con sus settings; sólo sin `default_styles` (lo pesado
 *       que no es contenido), dicho en `campos_omitidos`;
 *   E2  una rama cuyo contenido no cabe: todos sus ids, el contenido de los primeros elementos y `contenido_omitido`
 *       con los ids a pedir (vistos); cada uno de ésos, pedido, llega completo;
 *   E3  una página sin contenido que no cabe completa se recorta desde su profundidad real (tres niveles de ids), no
 *       desde dos; una grande conserva las secciones de primer nivel con sus ids (y la última);
 *   R1  las lecturas que llegan sin tiempo en el tramo quedan «para después» (no son error) y, al continuar, corren
 *       ANTES de volver a llamar al modelo, en su mismo lugar: el modelo ve el resultado de verdad;
 *   R2  si la persona escribe otra cosa en lugar de continuar, quedan como «no se consultó» (no es una falla);
 *   R3  la misma lectura de estructura (página, rama e include_content) en un turno no se repite: el mismo resultado,
 *       con una nota; con otro include_content, o después de un cambio, sí se consulta;
 *   E5  una estructura recortada conserva `pending_changes` y `pending_note` de DIGITALÍSIMO Elements (`Pending_Read`);
 *   E4  una sola raíz cuyo contenido no cabe: si es una hoja, no se manda a pedirla otra vez (contenido_no_cabe, con
 *       su tamaño); si tiene hijos, se dice que su contenido propio no llegó (contenido_propio_omitido); un elemento
 *       que no cabe se salta y se sigue llenando con los siguientes;
 *   R4  tras una lectura que corre al continuar o que se repite, lo que se proponga después va «tras leer», también
 *       en la continuación siguiente del turno;
 *   R5  la lectura repetida sólo se reusa si el sitio no cambió (generación de la caché) y conserva la nota original;
 *   B1  post-terms search con term o term_id trae las últimas entradas de esa categoría o etiqueta (id, título, fecha,
 *       estado, imagen y enlace), por páginas;
 *   B3  la lista de esas entradas es compacta (id, título, fecha, dirección corta; el estado sólo si no está publicada):
 *       20 por página sin pedirlo y 50 caben enteras en un resultado, sin recorte (conversación real del 2026-12-08:
 *       llegaban recortadas y el modelo terminó pidiéndolas de 1 o 2); la imagen y el extracto, sólo si se piden; con
 *       títulos más largos, menos y enteras, y `siguiente` (offset y limit) no se salta ninguna; el extracto de una
 *       entrada con contraseña, sólo para quien puede editarla (estas dos fallan con 240f96bf; el offset, con afc6f89a);
 *   B2  read-page-text con la dirección de una categoría, una etiqueta o un autor trae sus entradas; /wp-json da un
 *       error claro que dice qué usar.
 * Falla con el código de main 7149b21b (IA Tools 1.0.104). Uso: php tests/ia-assistant-estructura.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', 'card', '' ) as $part ) require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-post-terms.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-site-reader.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant-cache.php';
function rest_get_authenticated_app_password() { return null; }

$T = 'Digitalisimo_AI_Assistant_Tools';
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
$ab_meta = function ( $readonly, $destructive ) { return array( 'annotations' => array( 'readonly' => $readonly, 'destructive' => $destructive ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) ); };
$can     = function () { return current_user_can( 'edit_posts' ); };

/* ---------------- Páginas: nodos con su contenido, como get-page-structure con include_content ---------------- */
$widget = function ( $id, $text ) {
	return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => 'e-paragraph', 'version' => 4, 'title' => 'Párrafo', 'settings' => array( 'paragraph' => $text, 'tag' => 'p' ), 'styles' => array( '__style_id' => 's-' . $id, 'css' => str_repeat( 'color: #222; margin: 0 0 12px; ', 20 ) ), 'interactions' => array(), 'tag' => 'p', 'default_styles' => str_repeat( '.e-paragraph-base { margin-block: 0; font-size: var(--text-md); } ', 40 ) );
};
$box = function ( $id, array $kids ) { return array( 'id' => $id, 'elType' => 'e-div-block', 'version' => 4, 'title' => 'Bloque', 'settings' => array( 'tag' => 'div' ), 'styles' => array(), 'interactions' => array(), 'elements' => $kids ); };
// 20: una rama «hero» con 6 párrafos (cabe sin el CSS de base) y una «catalogo» con 8 grupos × 5 párrafos largos.
$hero = array();
for ( $i = 1; $i <= 6; $i++ ) $hero[] = $widget( 'hp' . $i, 'Texto real del párrafo ' . $i . ' del héroe: reparamos fugas el mismo día en Monterrey.' );
$groups = array();
for ( $g = 1; $g <= 8; $g++ ) {
	$kids = array();
	for ( $k = 1; $k <= 5; $k++ ) $kids[] = $widget( sprintf( 'g%dp%d', $g, $k ), 'Grupo ' . $g . ', párrafo ' . $k . ': ' . str_repeat( 'descripción larga del servicio con sus detalles y condiciones. ', 7 ) );
	$groups[] = $box( 'grp' . $g, $kids );
}
// 30: sin contenido, 4 secciones × 3 columnas × 3 widgets con títulos largos (completa no cabe; tres niveles de ids sí).
$deep = array();
for ( $s = 1; $s <= 4; $s++ ) {
	$cols = array();
	for ( $c = 1; $c <= 3; $c++ ) {
		$ws = array();
		for ( $w = 1; $w <= 3; $w++ ) $ws[] = array( 'id' => sprintf( 'w%02d%02d%02d', $s, $c, $w ), 'elType' => 'widget', 'widgetType' => 'heading', 'version' => 4, 'title' => str_repeat( 'Encabezado largo de la seccion ' . $s . ' ', 8 ) );
		$cols[] = array( 'id' => sprintf( 'c%02d%02d', $s, $c ), 'elType' => 'container', 'version' => 4, 'title' => str_repeat( 'Columna larga ' . $c . ' ', 12 ), 'elements' => $ws );
	}
	$deep[] = array( 'id' => sprintf( 's%02d', $s ), 'elType' => 'container', 'version' => 4, 'title' => str_repeat( 'Seccion larga ' . $s . ' ', 12 ), 'elements' => $cols );
}
$GLOBALS['pages'] = array( 20 => array( $box( 'hero', $hero ), $box( 'catalogo', $groups ) ), 30 => $deep );
$lean = function ( array $nodes ) use ( &$lean ) { $out = array(); foreach ( $nodes as $n ) { $o = array_intersect_key( $n, array_flip( array( 'id', 'elType', 'widgetType', 'version', 'title' ) ) ); if ( ! empty( $n['elements'] ) ) $o['elements'] = $lean( $n['elements'] ); $out[] = $o; } return $out; };
$find = function ( array $nodes, $id ) use ( &$find ) { foreach ( $nodes as $n ) { if ( $n['id'] === $id ) return $n; $in = $find( $n['elements'] ?? array(), $id ); if ( $in ) return $in; } return null; };
wp_register_ability( 'elementor/get-page-structure', array( 'label' => 'Estructura de página', 'description' => 'Returns a lean Elementor element tree skeleton. Optionally scope to a subtree via element_id. Set include_content=true (requires element_id).', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'element_id' => array( 'type' => 'string' ), 'include_content' => array( 'type' => 'boolean' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) use ( $find, $lean ) {
	$GLOBALS['structure_calls'][] = $in;
	$page = $GLOBALS['pages'][ (int) $in['post_id'] ] ?? null;
	if ( ! $page ) return new WP_Error( 'not_found', 'Post not found.', array( 'status' => 404 ) );
	if ( ! empty( $in['include_content'] ) && empty( $in['element_id'] ) ) return new WP_Error( 'invalid', 'include_content requires element_id.', array( 'status' => 400 ) );
	if ( ! empty( $in['element_id'] ) ) { $node = $find( $page, (string) $in['element_id'] ); if ( ! $node ) return new WP_Error( 'element_not_found', 'Element not found.', array( 'status' => 404 ) ); return array( 'elements' => ! empty( $in['include_content'] ) ? array( $node ) : $lean( array( $node ) ) ); }
	return array( 'elements' => $lean( $page ) );
}, 'meta' => $ab_meta( true, false ) ) );
wp_register_ability( 'elementor/create-page', array( 'label' => 'Crear página', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'title' => array( 'type' => 'string' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) { $id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => $in['title'] ?? 'Sin título', 'post_name' => 'borrador-' . count( $GLOBALS['posts'] ) ) ); return array( 'id' => $id, 'status' => 'draft' ); }, 'meta' => $ab_meta( false, false ) ) );
Digitalisimo_AI_Assistant_Ability::register();
$catalog = $T::catalog();
$read    = function ( array $in ) use ( $T, $catalog ) { $raw = $T::as_data( 'elementor/get-page-structure', $T::run( $catalog['elementor/get-page-structure'], $in ) ); return array( $raw, json_decode( $raw, true ) ); };
$walk    = function ( array $nodes, callable $fn, $parents = array() ) use ( &$walk ) { foreach ( $nodes as $n ) { $fn( $n, $parents ); $walk( $n['elements'] ?? array(), $fn, array_merge( $parents, array( $n['id'] ) ) ); } };

/* ---------------- E1: rama pequeña con include_content ---------------- */
list( $raw, $got ) = $read( array( 'post_id' => 20, 'element_id' => 'hero', 'include_content' => true ) );
$kids = $got['datos']['elements'][0]['elements'] ?? array();
check( strlen( $raw ) <= $T::DATA_MAX && 6 === count( $kids ), 'E1: cabe y trae los 6 párrafos (' . strlen( $raw ) . ' bytes)' );
check( 'Texto real del párrafo 6 del héroe: reparamos fugas el mismo día en Monterrey.' === ( $kids[5]['settings']['paragraph'] ?? '' ) && 'p' === ( $kids[0]['settings']['tag'] ?? '' ), 'E1: con su contenido (settings) completo: ' . json_encode( $kids[5] ?? null, JSON_UNESCAPED_UNICODE ) );
check( ! isset( $kids[0]['default_styles'] ) && isset( $kids[0]['styles']['css'] ) && array( 'default_styles' ) === ( $got['campos_omitidos'] ?? null ), 'E1: sólo sin default_styles, y lo dice: ' . json_encode( $got['campos_omitidos'] ?? null ) );
check( ! isset( $got['contenido_omitido'] ) && ! isset( $got['faltan_nodos'] ), 'E1: nada de contenido ni de nodos omitido' );

/* ---------------- E2: rama cuyo contenido no cabe ---------------- */
list( $raw, $got ) = $read( array( 'post_id' => 20, 'element_id' => 'catalogo', 'include_content' => true ) );
$ids = array(); $with = array(); $without = array();
$walk( $got['datos']['elements'] ?? array(), function ( $n, $parents ) use ( &$ids, &$with, &$without ) { $ids[] = $n['id']; if ( 'widget' === $n['elType'] ) { if ( isset( $n['settings']['paragraph'] ) ) $with[] = $n['id']; else $without[ $n['id'] ] = $parents; } } );
check( strlen( $raw ) <= $T::DATA_MAX && 49 === count( $ids ) && in_array( 'g8p5', $ids, true ), 'E2: cabe y están los 49 elementos con su id, también el último (' . count( $ids ) . ', ' . strlen( $raw ) . ' bytes)' );
check( count( $with ) >= 5 && in_array( 'g1p1', $with, true ), 'E2: los primeros llegan con su contenido (' . count( $with ) . ')' );
$pending = (array) ( $got['contenido_omitido'] ?? array() );
check( $pending && ! array_diff( $pending, $ids ) && 'element_id' === ( $got['pide_con'] ?? '' ), 'E2: contenido_omitido dice qué ids pedir (todos vistos): ' . json_encode( $pending ) );
$covered = true;
foreach ( $without as $id => $parents ) if ( ! in_array( $id, $pending, true ) && ! array_intersect( $parents, $pending ) ) $covered = false;
check( $covered && ! in_array( 'catalogo', $pending, true ), 'E2: todo párrafo sin contenido está en contenido_omitido (él o su bloque), sin repetir la rama pedida' );
$all = true;
foreach ( $pending as $id ) {
	list( $r2, $g2 ) = $read( array( 'post_id' => 20, 'element_id' => $id, 'include_content' => true ) );
	$walk( $g2['datos']['elements'] ?? array(), function ( $n ) use ( &$all ) { if ( 'widget' === $n['elType'] && ! isset( $n['settings']['paragraph'] ) ) $all = false; } );
	if ( isset( $g2['contenido_omitido'] ) || strlen( $r2 ) > $T::DATA_MAX ) $all = false;
}
check( $all, 'E2: cada id de contenido_omitido, pedido, llega con todo su contenido' );

/* ---------------- E3: desde la profundidad real; las secciones de primer nivel siempre ---------------- */
list( $raw, $got ) = $read( array( 'post_id' => 30 ) );
$ids3 = array();
$walk( $got['datos']['elements'] ?? array(), function ( $n ) use ( &$ids3 ) { $ids3[] = $n['id']; } );
check( strlen( $raw ) <= $T::DATA_MAX && 52 === count( $ids3 ) && in_array( 'w040303', $ids3, true ), 'E3: la página sin contenido llega con sus tres niveles de ids (' . count( $ids3 ) . '; antes se cortaba en dos)' );
check( ! isset( $got['faltan_nodos'] ) && ! isset( $got['contenido_omitido'] ), 'E3: no falta ningún nodo' );
// Una más grande: las secciones de primer nivel con sus ids, aunque se recorte por niveles.
$big = array();
for ( $s = 1; $s <= 14; $s++ ) { $cols = array(); for ( $c = 1; $c <= 10; $c++ ) { $ws = array(); for ( $w = 1; $w <= 3; $w++ ) $ws[] = array( 'id' => sprintf( 'b%02d%02d%d', $s, $c, $w ), 'elType' => 'widget', 'widgetType' => 'heading', 'title' => 'Título ' . $w ); $cols[] = array( 'id' => sprintf( 'bc%02d%02d', $s, $c ), 'elType' => 'container', 'elements' => $ws ); } $big[] = array( 'id' => sprintf( 'bs%02d', $s ), 'elType' => 'container', 'elements' => $cols ); }
$GLOBALS['pages'][40] = $big;
list( $raw, $got ) = $read( array( 'post_id' => 40 ) );
check( strlen( $raw ) <= $T::DATA_MAX && 14 === count( $got['datos']['elements'] ?? array() ) && 'bs14' === ( $got['datos']['elements'][13]['id'] ?? '' ) && ( $got['faltan_nodos'] ?? 0 ) > 0 && 'element_id' === ( $got['pide_con'] ?? '' ), 'E3: la grande conserva sus 14 secciones con su id, y dice cuántos nodos faltan' );
// Compactada en un turno posterior, también.
$small = json_decode( Digitalisimo_AI_Assistant_History::compact( $T::as_data( 'elementor/get-page-structure', $T::run( $catalog['elementor/get-page-structure'], array( 'post_id' => 20, 'element_id' => 'catalogo', 'include_content' => true ) ) ), Digitalisimo_AI_Assistant_History::COMPACT_BYTES ), true );
$seen5 = array();
$walk( $small['datos']['elements'] ?? array(), function ( $n ) use ( &$seen5 ) { $seen5[] = $n['id']; } );
check( 'catalogo' === ( $small['datos']['elements'][0]['id'] ?? '' ) && 'element_id' === ( $small['pide_con'] ?? '' ) && ! array_diff( (array) ( $small['contenido_omitido'] ?? array() ), $seen5 ), 'E3: compactada, la rama conserva su id, dice cómo pedir lo demás y no nombra ids que ya no se ven: ' . json_encode( $small, JSON_UNESCAPED_UNICODE ) );

/* ---------------- E4: una sola raíz que no cabe; saltar lo que no cabe ---------------- */
$GLOBALS['pages'][50] = array(
	$widget( 'enorme', str_repeat( 'Texto muy largo de un solo párrafo. ', 600 ) ),
	$box( 'pesado', array( $widget( 'pp1', 'Primer párrafo corto.' ), $widget( 'pp2', 'Segundo párrafo corto.' ), $widget( 'pp3', 'Tercer párrafo corto.' ) ) ),
	$box( 'mezcla', array( $widget( 'mx1', str_repeat( 'Párrafo gigante que no cabe solo. ', 500 ) ), $widget( 'mx2', 'Corto dos.' ), $widget( 'mx3', 'Corto tres.' ), $widget( 'mx4', 'Corto cuatro.' ) ) ),
);
$GLOBALS['pages'][50][1]['settings']['html'] = str_repeat( 'Ajuste propio enorme del bloque. ', 500 );
list( $raw, $got ) = $read( array( 'post_id' => 50, 'element_id' => 'enorme', 'include_content' => true ) );
check( strlen( $raw ) <= $T::DATA_MAX && 'enorme' === ( $got['datos']['elements'][0]['id'] ?? '' ) && ! isset( $got['contenido_omitido'] ) && false !== strpos( (string) ( $got['contenido_no_cabe'] ?? '' ), 'enorme' ) && preg_match( '/mide \d+ bytes/', (string) ( $got['contenido_no_cabe'] ?? '' ) ), 'E4: una hoja sola que no cabe no se manda a pedir otra vez; se dice cuánto mide: ' . json_encode( array_diff_key( (array) $got, array( 'datos' => 1, 'aviso' => 1 ) ), JSON_UNESCAPED_UNICODE ) );
list( $raw, $got ) = $read( array( 'post_id' => 50, 'element_id' => 'pesado', 'include_content' => true ) );
$kids = $got['datos']['elements'][0]['elements'] ?? array();
check( strlen( $raw ) <= $T::DATA_MAX && 3 === count( array_filter( $kids, function ( $k ) { return isset( $k['settings']['paragraph'] ); } ) ) && ! isset( $got['datos']['elements'][0]['settings'] ) && false !== strpos( (string) ( $got['contenido_propio_omitido'] ?? '' ), 'pesado' ) && ! in_array( 'pesado', (array) ( $got['contenido_omitido'] ?? array() ), true ), 'E4: con hijos, ellos llegan y se dice que el contenido propio de la raíz no llegó: ' . json_encode( array_diff_key( (array) $got, array( 'datos' => 1, 'aviso' => 1 ) ), JSON_UNESCAPED_UNICODE ) );
list( $raw, $got ) = $read( array( 'post_id' => 50, 'element_id' => 'mezcla', 'include_content' => true ) );
$kids = $got['datos']['elements'][0]['elements'] ?? array();
$have = array_values( array_map( function ( $k ) { return $k['id']; }, array_filter( $kids, function ( $k ) { return isset( $k['settings']['paragraph'] ); } ) ) );
check( strlen( $raw ) <= $T::DATA_MAX && array( 'mx2', 'mx3', 'mx4' ) === $have && array( 'mx1' ) === ( $got['contenido_omitido'] ?? null ), 'E4: el que no cabe se salta y los siguientes sí llegan: ' . json_encode( array( $have, $got['contenido_omitido'] ?? null ) ) );

/* ---------------- E5: los cambios pendientes de una publicada sobreviven al recorte ---------------- */
// DIGITALÍSIMO Elements (`Pending_Read`) añade `pending_changes` y `pending_note` a get-page-structure cuando lee el
// autoguardado de una publicada; el recorte por niveles (tree_data()) conserva lo que no es el árbol si cabe en 600 bytes.
require_once dirname( __DIR__ ) . '/digitalisimo-elements/modules/digitalisimo-mcp/class-pending-read.php';
$pr_note = \Digitalisimo\Elements\Mcp\Pending_Read::NOTE_LIVE;
$raw     = $T::as_data( 'elementor/get-page-structure', array( 'status' => 'ok', 'data' => array( 'elements' => $big, 'pending_changes' => true, 'pending_note' => $pr_note ) ) );
$got     = json_decode( $raw, true );
check( strlen( $raw ) <= $T::DATA_MAX && ( $got['faltan_nodos'] ?? 0 ) > 0 && true === ( $got['datos']['pending_changes'] ?? null ) && $pr_note === ( $got['datos']['pending_note'] ?? null ), 'E5: recortada por niveles, la estructura conserva pending_changes y pending_note: ' . json_encode( array_diff_key( (array) ( $got['datos'] ?? array() ), array( 'elements' => 1 ) ), JSON_UNESCAPED_UNICODE ) );

/* ---------------- R: lecturas sin tiempo y lecturas repetidas, en una conversación ---------------- */
$GLOBALS['script'] = array(); $GLOBALS['model_calls'] = array();
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['model_calls'][] = $request; $next = $GLOBALS['script'] ? array_shift( $GLOBALS['script'] ) : 'Listo.'; return $next instanceof Closure ? $next( $request ) : $next; } );
$req      = function ( array $params = array() ) { return new WP_REST_Request( $params, array( 'X-Digitalisimo-Assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) ); };
$events   = function ( $response ) { check( $response instanceof WP_REST_Response, 'La ruta responde con eventos: ' . ( is_wp_error( $response ) ? $response->get_error_message() : gettype( $response ) ) ); return $response instanceof WP_REST_Response ? $response->data['events'] : array(); };
$of       = function ( $events, $type ) { return array_values( array_filter( $events, function ( $e ) use ( $type ) { return $e['type'] === $type; } ) ); };
$call     = function ( $name, array $input = array() ) { static $n = 0; return array( 'id' => 'toolu_e' . ( ++$n ), 'name' => $name, 'input' => $input ); };
$say      = function ( $text, $conversation = 0 ) use ( $events, $req ) { return $events( Digitalisimo_AI_Assistant::rest_message( $req( array_filter( array( 'message' => $text, 'conversation' => $conversation ) ) ) ) ); };
$toolmsgs = function ( array $request ) { return array_values( array_filter( $request['messages'], function ( $m ) { return 'tool' === $m['role']; } ) ); };
$content  = function ( array $m ) { return json_decode( is_string( $m['content'] ?? null ) ? $m['content'] : json_encode( $m['content'] ?? null ), true ); };

// R1: sin tiempo en el tramo, dos lecturas quedan para después; al continuar corren primero.
add_filter( 'digitalisimo_ai_assistant_turn_budget', function () { return 0; } );
$GLOBALS['structure_calls'] = array();
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-get-page-structure', array( 'post_id' => 20, 'element_id' => 'hero', 'include_content' => true ) ), $call( 'digitalisimo-get-page-structure', array( 'post_id' => 30 ) ) ) ), 'Listo: ya vi la página.' );
$ev    = $say( 'revisa el héroe de la página' );
$cid   = $ev[0]['id'];
$tools = $of( $ev, 'tool' );
check( 2 === count( $tools ) && array( 'skipped', 'skipped' ) === array_map( function ( $e ) { return $e['message']['status']; }, $tools ) && 1 === count( $of( $ev, 'continue' ) ) && array() === $GLOBALS['structure_calls'], 'R1: sin tiempo, las lecturas quedan para después (no son error) y el turno sigue solo: ' . json_encode( array_map( function ( $e ) { return $e['message']['status']; }, $tools ) ) );
check( false !== strpos( $tools[0]['message']['detail'], 'al continuar' ), 'R1: y se dice que se hacen al continuar: ' . $tools[0]['message']['detail'] );
remove_all_filters( 'digitalisimo_ai_assistant_turn_budget' );
$before = count( $GLOBALS['model_calls'] );
$ev2    = $events( Digitalisimo_AI_Assistant::rest_continue( $req( array( 'conversation' => $cid ) ) ) );
$after  = array_slice( $GLOBALS['model_calls'], $before );
check( 2 === count( $GLOBALS['structure_calls'] ) && 1 === count( $after ), 'R1: al continuar, las dos lecturas corren antes de llamar al modelo (' . count( $GLOBALS['structure_calls'] ) . ' lecturas, ' . count( $after ) . ' llamadas)' );
$seen = $after ? $toolmsgs( $after[0] ) : array();
$c0   = $seen ? $content( $seen[0] ) : array();
$c1   = $seen ? $content( end( $seen ) ) : array();
check( 2 === count( $seen ) && 'ok' === ( $c0['estado'] ?? '' ) && 'hero' === ( $c0['datos']['elements'][0]['id'] ?? '' ) && 'ok' === ( $c1['estado'] ?? '' ) && false === strpos( json_encode( $seen, JSON_UNESCAPED_UNICODE ), 'al continuar' ), 'R1: el modelo ve los resultados de verdad, en su lugar: ' . substr( json_encode( $seen, JSON_UNESCAPED_UNICODE ), 0, 300 ) );
$t2 = $of( $ev2, 'tool' );
check( 2 === count( $t2 ) && $t2[0]['message']['id'] === $tools[0]['message']['id'] && 'ok' === $t2[0]['message']['status'], 'R1: la pantalla cambia el mismo paso (mismo id) a «ok»' );
$conv = Digitalisimo_AI_Assistant_History::get( $cid, 1 );
check( ! array_filter( $conv['messages'], function ( $m ) { return isset( $m['later'] ) || ( 'tool' === $m['role'] && 'ok' !== $m['status'] ); } ) && 2 === count( array_filter( $conv['messages'], function ( $m ) { return 'tool' === $m['role']; } ) ), 'R1: guardado: dos resultados, ninguno pendiente ni con falla' );
$ui = file_get_contents( dirname( __DIR__ ) . '/digitalisimo-ia-tools/assets/assistant/assistant.js' );
check( false !== strpos( $ui, 'list.some( ( m ) => m.id === event.message.id )' ), 'R1: la pantalla reemplaza un paso con el mismo id en lugar de repetirlo' );

// R2: si la persona escribe otra cosa en lugar de continuar.
add_filter( 'digitalisimo_ai_assistant_turn_budget', function () { return 0; } );
$GLOBALS['structure_calls'] = array();
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-get-page-structure', array( 'post_id' => 30 ) ) ) ) );
$ev  = $say( 'mira la página 30' );
$cid = $ev[0]['id'];
remove_all_filters( 'digitalisimo_ai_assistant_turn_budget' );
$GLOBALS['script'] = array( 'De acuerdo.' );
$before = count( $GLOBALS['model_calls'] );
$say( 'mejor otra cosa', $cid );
$last = $toolmsgs( end( $GLOBALS['model_calls'] ) );
$lc   = $last ? $content( end( $last ) ) : array();
check( array() === $GLOBALS['structure_calls'] && 'skipped' === ( $lc['estado'] ?? '' ) && false !== strpos( (string) ( $lc['error'] ?? '' ), 'No se consultó' ) && false === strpos( (string) ( $lc['error'] ?? '' ), 'al continuar' ), 'R2: queda como «no se consultó», sin prometer que se hará: ' . json_encode( $lc, JSON_UNESCAPED_UNICODE ) );

// R3: la misma lectura de estructura en un turno no se repite.
$GLOBALS['structure_calls'] = array();
$same = array( 'post_id' => 20, 'element_id' => 'hero', 'include_content' => true );
$GLOBALS['script'] = array(
	array( 'calls' => array( $call( 'digitalisimo-get-page-structure', $same ) ) ),
	array( 'calls' => array( $call( 'digitalisimo-get-page-structure', $same ) ) ),
	array( 'calls' => array( $call( 'digitalisimo-get-page-structure', array( 'post_id' => 20, 'element_id' => 'hero' ) ) ) ),
	'Listo.',
);
$ev    = $say( 'revisa el héroe dos veces' );
$msgs  = $toolmsgs( end( $GLOBALS['model_calls'] ) );
$first = $content( $msgs[0] );
$again = $content( $msgs[1] );
check( 2 === count( $GLOBALS['structure_calls'] ) && empty( $GLOBALS['structure_calls'][1]['include_content'] ), 'R3: la repetida no se vuelve a consultar; con otro include_content sí (' . count( $GLOBALS['structure_calls'] ) . ')' );
check( 'ok' === ( $again['estado'] ?? '' ) && ( $first['datos'] ?? 1 ) === ( $again['datos'] ?? 2 ) && false !== strpos( (string) ( $again['nota'] ?? '' ), 'mismo resultado' ), 'R3: la repetida trae el mismo resultado, con su nota' );
// Después de un cambio (un borrador nuevo), sí se vuelve a consultar.
$GLOBALS['structure_calls'] = array();
$GLOBALS['script'] = array(
	array( 'calls' => array( $call( 'digitalisimo-get-page-structure', $same ) ) ),
	array( 'calls' => array( $call( 'digitalisimo-create-page', array( 'title' => 'Borrador' ) ) ) ),
	array( 'calls' => array( $call( 'digitalisimo-get-page-structure', $same ) ) ),
	'Listo.',
);
$say( 'revisa, crea y vuelve a revisar' );
check( 2 === count( $GLOBALS['structure_calls'] ), 'R3: tras un cambio en el turno, la misma lectura sí se consulta (' . count( $GLOBALS['structure_calls'] ) . ')' );

// R5: la repetida sólo si el sitio no cambió por fuera (generación de la caché), y con la nota original.
$GLOBALS['structure_calls'] = array();
$GLOBALS['script'] = array(
	array( 'calls' => array( $call( 'digitalisimo-get-page-structure', $same ) ) ),
	function () use ( $call, $same ) { Digitalisimo_AI_Assistant_Cache::bump(); return array( 'calls' => array( $call( 'digitalisimo-get-page-structure', $same ) ) ); },
	'Listo.',
);
$say( 'revisa, alguien cambia la página por fuera, y revisa otra vez' );
check( 2 === count( $GLOBALS['structure_calls'] ), 'R5: si el sitio cambió por fuera (otra generación), se vuelve a consultar (' . count( $GLOBALS['structure_calls'] ) . ')' );
$same_read = new ReflectionMethod( 'Digitalisimo_AI_Assistant', 'same_read' );
if ( PHP_VERSION_ID < 80100 ) $same_read->setAccessible( true );
$gen   = Digitalisimo_AI_Assistant_Cache::generation();
$noted = json_encode( array( 'tipo' => 'resultado_de_herramienta', 'estado' => 'ok', 'nota' => 'Nota original de la herramienta.', 'datos' => array( 'elements' => array( array( 'id' => 'x1', 'elType' => 'widget' ) ) ) ) );
$fake  = array( 'messages' => array( array( 'role' => 'user', 'text' => 'mira' ), array( 'role' => 'assistant', 'text' => '', 'calls' => array( array( 'id' => 'c1', 'ability' => 'elementor/get-page-structure', 'input' => array( 'post_id' => 70 ) ) ) ), array( 'role' => 'tool', 'call' => 'c1', 'ability' => 'elementor/get-page-structure', 'kind' => 'read', 'status' => 'ok', 'content' => $noted, 'gen' => $gen ) ) );
$again = json_decode( (string) $same_read->invoke( null, $fake, array( 'id' => 'c2', 'ability' => 'elementor/get-page-structure', 'input' => array( 'post_id' => 70 ) ) ), true );
check( false !== strpos( (string) ( $again['nota'] ?? '' ), 'Nota original de la herramienta.' ) && false !== strpos( (string) ( $again['nota'] ?? '' ), 'mismo resultado' ), 'R5: la nota original se conserva junto a la de «mismo resultado»: ' . ( $again['nota'] ?? '' ) );
$fake['messages'][2]['gen'] = 'otra';
check( '' === $same_read->invoke( null, $fake, array( 'id' => 'c2', 'ability' => 'elementor/get-page-structure', 'input' => array( 'post_id' => 70 ) ) ), 'R5: con otra generación guardada, no se reusa' );

// R4: tras leer por esas vías, lo que se proponga va «tras leer» (la tarjeta lo avisa y un «sí» escrito no basta).
$deadline = new ReflectionProperty( 'Digitalisimo_AI_Assistant', 'deadline' );
if ( PHP_VERSION_ID < 80100 ) $deadline->setAccessible( true );
$noop = function () {};
add_filter( 'digitalisimo_ai_assistant_turn_budget', function () { return 0; } );
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-get-page-structure', array( 'post_id' => 30 ) ) ) ) );
$ev4  = $say( 'lee la página 30' );
remove_all_filters( 'digitalisimo_ai_assistant_turn_budget' );
$conv4 = Digitalisimo_AI_Assistant_History::get( $ev4[0]['id'], 1, true );
$deadline->setValue( null, 0 );
$run_later = new ReflectionMethod( 'Digitalisimo_AI_Assistant', 'run_later' );
if ( PHP_VERSION_ID < 80100 ) $run_later->setAccessible( true );
$read4 = false;
$args  = array( &$conv4, $T::catalog(), $noop, &$read4 );
$run_later->invokeArgs( null, $args );
check( true === $read4, 'R4: run_later avisa que leyó algo del sitio' );
$handle = new ReflectionMethod( 'Digitalisimo_AI_Assistant', 'handle_calls' );
if ( PHP_VERSION_ID < 80100 ) $handle->setAccessible( true );
$GLOBALS['structure_calls'] = array();
$read5 = false;
$args  = array( &$conv4, array( array( 'id' => 'toolu_r4', 'ability' => 'elementor/get-page-structure', 'input' => array( 'post_id' => 30 ) ) ), $T::catalog(), $noop, false, &$read5 );
$handle->invokeArgs( null, $args );
check( array() === $GLOBALS['structure_calls'] && true === $read5, 'R4: la lectura repetida (sin consultar) también cuenta como leída' );
// Entre continuaciones del mismo turno: lo leído en un tramo sigue contando en el siguiente.
add_filter( 'digitalisimo_ai_assistant_trusted_prefixes', function ( $p ) { $p[] = 'demo/'; return $p; } );
wp_register_ability( 'demo/set-title', array( 'label' => 'Cambiar el título', 'category' => 'demo', 'input_schema' => array( 'type' => 'object', 'required' => array( 'post_id', 'title' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'title' => array( 'type' => 'string' ) ) ), 'permission_callback' => $can, 'execute_callback' => function ( $in ) { return array( 'ok' => true ); }, 'meta' => $ab_meta( false, false ) ) );
$GLOBALS['script'] = array( 'Te respondo.' );
$ev6  = $say( 'hola' );
$c6   = Digitalisimo_AI_Assistant_History::get( $ev6[0]['id'], 1, true );
$c6['messages'] = array_values( array_filter( $c6['messages'], function ( $m ) { return 'user' === $m['role']; } ) );
$c6['resume']   = array( 'steps' => 1, 'calls' => 0, 'count' => 1, 'time' => time(), 'read' => true );
Digitalisimo_AI_Assistant_History::save( $c6 );
$page6 = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inicio', 'post_name' => 'inicio-6' ) );
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'demo-set-title', array( 'post_id' => $page6, 'title' => 'Nuevo' ) ) ) ) );
$events( Digitalisimo_AI_Assistant::rest_continue( $req( array( 'conversation' => $c6['id'] ) ) ) );
$p6 = Digitalisimo_AI_Assistant_History::get( $c6['id'], 1 )['pending'];
check( 1 === count( $p6 ) && true === $p6[0]['after_read'], 'R4: en la continuación, lo propuesto va «tras leer» si el tramo anterior leyó' );
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-get-page-structure', array( 'post_id' => 30 ) ) ) ) );
add_filter( 'digitalisimo_ai_assistant_turn_budget', function () { return 0; } );
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-get-page-structure', array( 'post_id' => 30 ) ) ) ), 'x' );
$ev7 = $say( 'lee otra vez' );
remove_all_filters( 'digitalisimo_ai_assistant_turn_budget' );
check( array_key_exists( 'read', (array) Digitalisimo_AI_Assistant_History::get( $ev7[0]['id'], 1 )['resume'] ), 'R4: la pausa guarda si el turno ya leyó' );

/* ---------------- B: las entradas de una categoría, etiqueta o autor ---------------- */
$cap = (object) array( 'assign_terms' => 'edit_posts', 'edit_terms' => 'manage_categories', 'manage_terms' => 'manage_categories', 'delete_terms' => 'manage_categories' );
$GLOBALS['taxonomies'] = array(
	'category' => (object) array( 'name' => 'category', 'public' => true, 'show_ui' => true, 'hierarchical' => true, 'object_type' => array( 'post' ), 'query_var' => 'category_name', 'rewrite' => array( 'slug' => 'category' ), 'labels' => (object) array( 'name' => 'Categorías', 'singular_name' => 'Categoría' ), 'cap' => $cap ),
	'post_tag' => (object) array( 'name' => 'post_tag', 'public' => true, 'show_ui' => true, 'hierarchical' => false, 'object_type' => array( 'post' ), 'query_var' => 'tag', 'rewrite' => array( 'slug' => 'tag' ), 'labels' => (object) array( 'name' => 'Etiquetas', 'singular_name' => 'Etiqueta' ), 'cap' => $cap ),
);
$GLOBALS['terms'] = array(); $GLOBALS['rel'] = array();
function get_taxonomy( $t ) { return $GLOBALS['taxonomies'][ $t ] ?? false; }
function get_taxonomies( $args = array(), $output = 'names' ) { return 'objects' === $output ? $GLOBALS['taxonomies'] : array_keys( $GLOBALS['taxonomies'] ); }
function taxonomy_exists( $t ) { return isset( $GLOBALS['taxonomies'][ $t ] ); }
function get_object_taxonomies( $type, $output = 'names' ) { $out = array(); foreach ( $GLOBALS['taxonomies'] as $name => $tax ) if ( in_array( is_object( $type ) ? $type->post_type : $type, $tax->object_type, true ) ) $out[ $name ] = 'objects' === $output ? $tax : $name; return 'objects' === $output ? $out : array_values( $out ); }
function get_post_types( $args = array(), $output = 'names' ) { return array( 'post' => 'post', 'page' => 'page' ); }
function get_term( $id, $tax = '' ) { $t = $GLOBALS['terms'][ (int) ( is_object( $id ) ? $id->term_id : $id ) ] ?? null; if ( ! $t || ( '' !== $tax && $t->taxonomy !== $tax ) ) return null; $t = clone $t; $t->count = count( get_objects_in_term( $t->term_id, $t->taxonomy ) ); return $t; }
function get_term_by( $field, $value, $tax ) { foreach ( $GLOBALS['terms'] as $t ) if ( $t->taxonomy === $tax && ( 'slug' === $field ? $t->slug === $value : (int) $t->term_id === (int) $value ) ) return get_term( $t->term_id ); return false; }
function get_terms( $args = array() ) { $out = array(); foreach ( $GLOBALS['terms'] as $t ) { if ( isset( $args['taxonomy'] ) && ! in_array( $t->taxonomy, (array) $args['taxonomy'], true ) ) continue; if ( isset( $args['slug'] ) && ! in_array( $t->slug, (array) $args['slug'], true ) ) continue; if ( isset( $args['search'] ) && false === mb_stripos( remove_accents( $t->name ), remove_accents( (string) $args['search'] ) ) && false === stripos( $t->slug, (string) $args['search'] ) ) continue; $out[] = get_term( $t->term_id ); } return $out; }
function get_objects_in_term( $id, $tax ) { $out = array(); foreach ( $GLOBALS['rel'] as $p => $by ) if ( in_array( (int) $id, $by[ $tax ] ?? array(), true ) ) $out[] = (string) $p; return $out; }
function wp_get_object_terms( $id, $tax, $args = array() ) { return $GLOBALS['rel'][ (int) $id ][ $tax ] ?? array(); }
function get_post_thumbnail_id( $post = null ) { $id = is_object( $post ) ? $post->ID : (int) $post; return isset( $GLOBALS['thumbs'][ $id ] ) ? 9000 + $id : 0; }
function get_the_post_thumbnail_url( $post, $size = 'post-thumbnail' ) { $id = is_object( $post ) ? $post->ID : (int) $post; return isset( $GLOBALS['thumbs'][ $id ] ) ? 'https://sitio.test/wp-content/uploads/' . $GLOBALS['thumbs'][ $id ] : false; }
function get_user_by( $field, $value ) { foreach ( $GLOBALS['users'] as $id => $u ) if ( ( 'id' === $field && (int) $value === $id ) || ( 'slug' === $field && ( $u['slug'] ?? '' ) === $value ) ) return (object) array( 'ID' => $id, 'display_name' => $u['name'], 'user_nicename' => $u['slug'] ?? '' ); return false; }
$GLOBALS['users'][4] = array( 'name' => 'Redacción Deportiva', 'slug' => 'redaccion', 'caps' => array( 'edit_posts', 'read' ) );
$GLOBALS['terms'][501] = (object) array( 'term_id' => 501, 'name' => 'Deporte Local', 'slug' => 'deporte-local', 'taxonomy' => 'category', 'parent' => 0, 'description' => '', 'count' => 0 );
$GLOBALS['terms'][502] = (object) array( 'term_id' => 502, 'name' => 'Liga Municipal', 'slug' => 'liga-municipal', 'taxonomy' => 'post_tag', 'parent' => 0, 'description' => '', 'count' => 0 );
$GLOBALS['terms'][503] = (object) array( 'term_id' => 503, 'name' => 'Liga Infantil', 'slug' => 'liga-infantil', 'taxonomy' => 'post_tag', 'parent' => 0, 'description' => '', 'count' => 0 );
$news = array();
for ( $i = 1; $i <= 14; $i++ ) {
	$id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 13 === $i ? 'draft' : 'publish', 'post_title' => 'Nota ' . $i, 'post_name' => 'nota-' . $i, 'post_author' => 4, 'post_date' => sprintf( '2026-11-%02d 10:00:00', $i ) ) );
	$GLOBALS['rel'][ $id ]['category'] = array( 501 );
	if ( $i <= 3 ) $GLOBALS['rel'][ $id ]['post_tag'] = array( 502 );
	$GLOBALS['thumbs'][ $id ] = 'nota-' . $i . '.jpg';
	$news[ $i ] = $id;
}
$pt = function ( array $in ) { return Digitalisimo_AI_Post_Terms::execute( $in ); };

// B1: post-terms search con term.
$r = $pt( array( 'action' => 'search', 'term' => 'Deporte Local', 'taxonomy' => 'categoría', 'limit' => 10 ) );
$e = $r['entradas_del_termino'] ?? array();
check( 501 === ( $e['term_id'] ?? 0 ) && 10 === count( $e['entradas'] ?? array() ) && true === ( $e['hay_mas'] ?? null ) && 2 === ( $e['siguiente']['page'] ?? 0 ), 'B1: con term, la categoría y sus 10 últimas entradas, con página siguiente: ' . json_encode( array_diff_key( $e, array( 'entradas' => 1 ) ), JSON_UNESCAPED_UNICODE ) );
$first = $e['entradas'][0] ?? array();
check( $news[14] === ( $first['post_id'] ?? 0 ) && 'Nota 14' === ( $first['titulo'] ?? '' ) && '14/11/2026' === ( $first['fecha'] ?? '' ) && '/nota-14/' === ( $first['enlace'] ?? '' ), 'B1: cada entrada con id, título, fecha y enlace, la más nueva primero: ' . json_encode( $first, JSON_UNESCAPED_UNICODE ) );
check( 'borrador' === ( $e['entradas'][1]['estado'] ?? '' ), 'B1: quien edita ve también los borradores, con su estado' );
$r2 = $pt( array( 'action' => 'search', 'term_id' => 501, 'page' => 2, 'limit' => 10 ) );
$e2 = $r2['entradas_del_termino'] ?? array();
check( 4 === count( $e2['entradas'] ?? array() ) && false === ( $e2['hay_mas'] ?? null ) && $news[1] === ( end( $e2['entradas'] )['post_id'] ?? 0 ), 'B1: con term_id y page 2, las que siguen (' . count( $e2['entradas'] ?? array() ) . ')' );
$r3 = $pt( array( 'action' => 'search', 'term' => 'Liga Municipal', 'limit' => 2 ) );
check( 2 === count( $r3['entradas_del_termino']['entradas'] ?? array() ) && 'etiqueta' === ( $r3['entradas_del_termino']['clasificacion'] ?? '' ) && true === ( $r3['entradas_del_termino']['hay_mas'] ?? null ), 'B1: una etiqueta, con limit' );
$r4 = $pt( array( 'action' => 'search', 'term' => 'Liga' ) );
check( ! isset( $r4['entradas_del_termino'] ) && false !== strpos( (string) ( $r4['nota_entradas'] ?? '' ), 'term_id' ) && 2 === count( $r4['terminos'] ?? array() ), 'B1: si el nombre no dice cuál es, pide el term_id (y da la lista): ' . ( $r4['nota_entradas'] ?? '' ) );
$r5 = $pt( array( 'action' => 'search', 'post' => 'Nota 2', 'term' => 'Deporte Local' ) );
check( ! isset( $r5['entradas_del_termino'] ), 'B1: con una entrada pedida, search sigue como antes' );
$def = Digitalisimo_AI_Post_Terms::definition();
check( strlen( $def['description'] ) <= 2000 && false !== strpos( $def['description'], 'últimas entradas' ) && isset( $def['input_schema']['properties']['page'], $def['input_schema']['properties']['limit'] ), 'B1: la descripción lo dice y cabe (' . strlen( $def['description'] ) . ')' );

// B3: la lista compacta.
$r6 = $pt( array( 'action' => 'search', 'term_id' => 501 ) );
$e6 = $r6['entradas_del_termino'] ?? array();
check( 20 === ( $e6['por_pagina'] ?? 0 ) && 14 === count( $e6['entradas'] ?? array() ) && false === ( $e6['hay_mas'] ?? null ), 'B3: sin limit, hasta 20 por página: ' . json_encode( array_diff_key( $e6, array( 'entradas' => 1 ) ), JSON_UNESCAPED_UNICODE ) );
check( array( 'post_id', 'titulo', 'fecha', 'enlace' ) === array_keys( $e6['entradas'][0] ?? array() ) && 'borrador' === ( $e6['entradas'][1]['estado'] ?? '' ), 'B3: cada una compacta (sin imagen, el estado sólo si no está publicada): ' . json_encode( array_slice( $e6['entradas'] ?? array(), 0, 2 ), JSON_UNESCAPED_UNICODE ) );
check( 'https://sitio.test' === ( $e6['direccion_del_sitio'] ?? '' ), 'B3: la dirección del sitio va una vez, para armar los enlaces completos' );
$GLOBALS['posts'][ $news[14] ]->post_excerpt = 'Resumen de la nota catorce.';
$r7 = $pt( array( 'action' => 'search', 'term_id' => 501, 'include' => array( 'imagen', 'extracto' ) ) );
// Con la imagen va su id en la biblioteca (conversación real: sin él, el modelo buscó cada imagen por su título).
$with_id = array_values( array_filter( (array) ( $r7['entradas_del_termino']['entradas'] ?? array() ), function ( $row ) { return isset( $row['imagen_id'] ); } ) );
check( $with_id && 9000 + (int) $with_id[0]['post_id'] === $with_id[0]['imagen_id'] && '' !== (string) $with_id[0]['imagen'], 'B3: la imagen trae también su id (imagen_id): ' . json_encode( $with_id[0] ?? ( $r7['entradas_del_termino']['entradas'][0] ?? null ), JSON_UNESCAPED_UNICODE ) );
$no_img = array_values( array_filter( (array) ( $r7['entradas_del_termino']['entradas'] ?? array() ), function ( $row ) { return '' === (string) ( $row['imagen'] ?? '' ); } ) );
check( ! $no_img || ! isset( $no_img[0]['imagen_id'] ), 'B3: una entrada sin imagen no trae imagen_id' );
$f7 = $r7['entradas_del_termino']['entradas'][0] ?? array();
check( 'https://sitio.test/wp-content/uploads/nota-14.jpg' === ( $f7['imagen'] ?? '' ) && 'Resumen de la nota catorce.' === ( $f7['extracto'] ?? '' ), 'B3: la imagen y el extracto, sólo si se piden: ' . json_encode( $f7, JSON_UNESCAPED_UNICODE ) );
// Una etiqueta con muchas notas de títulos largos, como las de un diario: 50 caben enteras en un resultado.
$GLOBALS['terms'][504] = (object) array( 'term_id' => 504, 'name' => 'Destacadas', 'slug' => 'destacadas', 'taxonomy' => 'post_tag', 'parent' => 0, 'description' => '', 'count' => 0 );
for ( $i = 1; $i <= 60; $i++ ) {
	$title = sprintf( 'Nota %02d: el equipo local remonta en casa y se mete a la liguilla del torneo', $i ); // Como las de un diario: unos 75 caracteres.
	$id    = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $title, 'post_name' => sanitize_title( $title ), 'post_author' => 4, 'post_date' => sprintf( '2026-12-%02d %02d:%02d:00', 1 + intdiv( $i, 24 ), $i % 24, $i ) ) );
	$GLOBALS['rel'][ $id ]['post_tag'] = array( 504 );
	$GLOBALS['thumbs'][ $id ]          = sanitize_title( $title ) . '.jpg';
}
$sizes = array();
foreach ( array( array( 'limit' => 50 ), array(), array( 'limit' => 50, 'include' => array( 'imagen' ) ) ) as $extra ) {
	$res  = $pt( array( 'action' => 'search', 'term_id' => 504 ) + $extra );
	$json = $T::as_data( 'digitalisimo-ia/post-terms', array( 'status' => 'ok', 'data' => $res ) );
	$back = json_decode( $json, true );
	$got  = count( $back['datos']['entradas_del_termino']['entradas'] ?? array() );
	$sizes[] = $got . ' entradas: ' . strlen( $json ) . ' bytes';
	check( ! isset( $back['recortado'] ) && $got === ( isset( $extra['include'] ) ? 20 : ( $extra['limit'] ?? 20 ) ) && strlen( $json ) <= $T::DATA_MAX, 'B3: la lista llega entera, sin recorte (' . end( $sizes ) . ', tope ' . $T::DATA_MAX . ')' );
}
echo 'B3: ' . implode( '; ', $sizes ) . "\n";
check( false !== strpos( Digitalisimo_AI_Post_Terms::definition()['description'], 'include' ) && strlen( Digitalisimo_AI_Post_Terms::definition()['description'] ) <= 2000, 'B3: la descripción lo dice y cabe' );
// Títulos más largos (~108 caracteres): si 50 no caben enteras, van menos, enteras, con hay_mas y la página que sigue.
$GLOBALS['terms'][505] = (object) array( 'term_id' => 505, 'name' => 'Obras viales', 'slug' => 'obras-viales', 'taxonomy' => 'post_tag', 'parent' => 0, 'description' => '', 'count' => 0 );
$long = array();
for ( $i = 1; $i <= 110; $i++ ) {
	$title  = sprintf( 'Nota %03d: el ayuntamiento anuncia el cierre de avenidas por las obras del nuevo distribuidor vial del oriente', $i );
	$long[] = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $title, 'post_name' => sanitize_title( $title ), 'post_author' => 4, 'post_date' => sprintf( '2026-11-%02d %02d:%02d:00', 1 + intdiv( $i, 24 ), $i % 24, $i % 60 ) ) );
	$GLOBALS['rel'][ end( $long ) ]['post_tag'] = array( 505 );
}
$long = array_reverse( $long ); // De la más nueva a la más vieja, como la lista.
$fit  = function ( array $extra ) use ( $pt, $T ) {
	$res  = $pt( array( 'action' => 'search', 'term_id' => 505 ) + $extra );
	$json = $T::as_data( 'digitalisimo-ia/post-terms', array( 'status' => 'ok', 'data' => $res ) );
	$back = json_decode( $json, true );
	return array( $back['datos']['entradas_del_termino'] ?? array(), $back, strlen( $json ) );
};
list( $l1, $b1, $n1 ) = $fit( array( 'limit' => 50 ) );
$got = count( $l1['entradas'] ?? array() );
check( ! isset( $b1['recortado'] ) && $n1 <= $T::DATA_MAX && $got >= 30 && $got < 50 && true === ( $l1['hay_mas'] ?? null ) && array( 'offset' => $got, 'limit' => 50 ) === ( $l1['siguiente'] ?? null ), "B3: 50 de ~108 caracteres no caben: van {$got}, enteras ({$n1} bytes), con hay_mas y desde dónde sigue: " . json_encode( array_diff_key( $l1, array( 'entradas' => 1 ) ), JSON_UNESCAPED_UNICODE ) );
check( array_slice( $long, 0, $got ) === array_column( $l1['entradas'] ?? array(), 'post_id' ), 'B3: son las más nuevas, en orden' );
list( $l2 ) = $fit( (array) ( $l1['siguiente'] ?? array() ) );
check( array_slice( $long, $got, count( $l2['entradas'] ?? array() ) ) === array_column( $l2['entradas'] ?? array(), 'post_id' ) && count( $l2['entradas'] ?? array() ) >= 30, 'B3: y lo que sigue empieza justo donde se quedó, otra vez casi 40' );
// Recorrer todo con lo que dice `siguiente`, desde cualquier página: ninguna se salta ni se repite, y cada llamada trae
// casi lo que cabe (con un divisor, limit 47 desde la página 3 bajaba a 2 por llamada).
foreach ( array( array( 50, 2 ), array( 47, 3 ), array( 43, 1 ) ) as $from ) {
	list( $limit, $page ) = $from;
	$next  = array( 'limit' => $limit, 'page' => $page );
	$seen  = array();
	$calls = 0;
	$least = PHP_INT_MAX;
	while ( $calls++ < 40 ) {
		list( $lx, $bx ) = $fit( $next );
		$seen  = array_merge( $seen, array_column( $lx['entradas'] ?? array(), 'post_id' ) );
		if ( empty( $lx['hay_mas'] ) || isset( $bx['recortado'] ) ) break;
		$least = min( $least, count( $lx['entradas'] ?? array() ) );
		$next  = (array) ( $lx['siguiente'] ?? array() );
	}
	check( array_slice( $long, ( $page - 1 ) * $limit ) === $seen && $least >= 30, "B3: limit {$limit} desde la página {$page}: todas, en orden, en {$calls} llamadas (la más chica con hay_mas: {$least})" );
}
// El extracto de una entrada con contraseña sólo para quien puede editarla (como read-page-text).
$GLOBALS['terms'][506] = (object) array( 'term_id' => 506, 'name' => 'Distribuidores', 'slug' => 'distribuidores', 'taxonomy' => 'post_tag', 'parent' => 0, 'description' => '', 'count' => 0 );
$locked = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Lista de precios', 'post_name' => 'lista-de-precios', 'post_content' => 'CONTENIDO-PROTEGIDO: el descuento es de 42 %.', 'post_password' => 'clave', 'post_author' => 1, 'post_date' => '2026-12-05 10:00:00' ) );
$open   = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Cómo ser distribuidor', 'post_name' => 'como-ser-distribuidor', 'post_content' => 'Requisitos para ser distribuidor.', 'post_password' => '', 'post_author' => 1, 'post_date' => '2026-12-04 10:00:00' ) );
$GLOBALS['rel'][ $locked ]['post_tag'] = array( 506 );
$GLOBALS['rel'][ $open ]['post_tag']   = array( 506 );
$GLOBALS['users'][5] = array( 'name' => 'Lectora', 'slug' => 'lectora', 'caps' => array( 'read' ) );
$prev = $GLOBALS['user'];
$GLOBALS['user'] = 5;
$rows = array_column( (array) ( $pt( array( 'action' => 'search', 'term_id' => 506, 'include' => array( 'extracto' ) ) )['entradas_del_termino']['entradas'] ?? array() ), null, 'post_id' );
$GLOBALS['user'] = $prev;
check( isset( $rows[ $locked ] ) && false === strpos( json_encode( $rows[ $locked ], JSON_UNESCAPED_UNICODE ), 'PROTEGIDO' ) && 'Requisitos para ser distribuidor.' === ( $rows[ $open ]['extracto'] ?? '' ), 'B3: con contraseña, quien no puede editarla no lee su extracto: ' . json_encode( array_values( $rows ), JSON_UNESCAPED_UNICODE ) );
$rows = array_column( (array) ( $pt( array( 'action' => 'search', 'term_id' => 506, 'include' => array( 'extracto' ) ) )['entradas_del_termino']['entradas'] ?? array() ), null, 'post_id' );
check( false !== strpos( (string) ( $rows[ $locked ]['extracto'] ?? '' ), 'PROTEGIDO' ), 'B3: quien sí puede editarla, sí' );

// B2: read-page-text con la dirección de un archivo, o de la API.
$GLOBALS['user'] = 1;
$rt = function ( $url ) { return Digitalisimo_AI_Site_Reader::read_text( array( 'url' => $url ) ); };
$a  = $rt( 'https://sitio.test/category/deporte-local/' );
check( is_array( $a ) && 'categoría' === ( $a['archivo'] ?? '' ) && 'Deporte Local' === ( $a['nombre'] ?? '' ) && 501 === ( $a['term_id'] ?? 0 ) && 10 === count( $a['entradas'] ?? array() ) && ! in_array( 'borrador', array_column( $a['entradas'], 'estado' ), true ), 'B2: la dirección de una categoría trae sus entradas publicadas: ' . json_encode( is_wp_error( $a ) ? $a->get_error_message() : array_diff_key( (array) $a, array( 'entradas' => 1 ) ), JSON_UNESCAPED_UNICODE ) );
$a2 = $rt( 'https://sitio.test/category/deporte-local/page/2/' );
check( is_array( $a2 ) && 2 === ( $a2['pagina'] ?? 0 ) && 3 === count( $a2['entradas'] ?? array() ), 'B2: y su página 2' );
$t = $rt( 'https://sitio.test/tag/liga-municipal/' );
check( is_array( $t ) && 'etiqueta' === ( $t['archivo'] ?? '' ) && 3 === count( $t['entradas'] ?? array() ) && false === ( $t['hay_mas'] ?? null ), 'B2: la de una etiqueta' );
$q = $rt( 'https://sitio.test/?tag=liga-municipal' );
check( is_array( $q ) && 502 === ( $q['term_id'] ?? 0 ), 'B2: también con ?tag=' );
$au = $rt( 'https://sitio.test/author/redaccion/' );
check( is_array( $au ) && 'autor' === ( $au['archivo'] ?? '' ) && 'Redacción Deportiva' === ( $au['nombre'] ?? '' ) && 10 === count( $au['entradas'] ?? array() ), 'B2: la de un autor' );
$api = $rt( 'https://sitio.test/wp-json/wp/v2/posts?tags=502' );
check( is_wp_error( $api ) && 400 === ( $api->data['status'] ?? 0 ) && false !== strpos( $api->get_error_message(), 'post-terms' ) && false !== strpos( $api->get_error_message(), '/wp-json' ), 'B2: /wp-json da un error claro que dice qué usar: ' . ( is_wp_error( $api ) ? $api->get_error_message() : json_encode( $api ) ) );
$api2 = $rt( 'https://sitio.test/?rest_route=/wp/v2/posts' );
check( is_wp_error( $api2 ) && 'digitalisimo_reader_rest' === $api2->get_error_code(), 'B2: también con ?rest_route=' );
$page = $rt( 'https://sitio.test/nota-3/' );
check( is_array( $page ) && $news[3] === ( $page['id'] ?? 0 ), 'B2: una entrada se sigue leyendo como antes' );
$none = $rt( 'https://sitio.test/category/no-existe/' );
check( is_wp_error( $none ) && 'digitalisimo_reader_missing' === $none->get_error_code(), 'B2: una categoría que no existe: «no encontré»' );
$rdef = Digitalisimo_AI_Site_Reader::definitions()['digitalisimo-ia/read-page-text']['description'];
check( strlen( $rdef ) <= 2000 && false !== strpos( $rdef, 'categoría, etiqueta o autor' ), 'B2: la descripción de read-page-text lo dice (' . strlen( $rdef ) . ')' );

echo "OK ia-assistant-estructura: {$checks} comprobaciones\n";
