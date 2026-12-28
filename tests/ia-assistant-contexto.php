<?php
/**
 * IA Tools · el contexto que el Asistente le manda a la IA (docs/ASSISTANT.md, «Contexto»), sin WordPress y con el
 * modelo simulado. Medido con el caso plomerito (2026-11-27): de unos 46 000 tokens del primer paso, 40 000 eran las
 * definiciones de 61 herramientas. Comprueba:
 *   C1  no se le ofrecen las que no necesita (abrir el propio Asistente, la información técnica de WordPress) ni las de
 *       WooCommerce cuando están las de la tienda de Elements; sin ésas, las de WooCommerce sí;
 *   C2  del constructor, sólo lo básico (crear, leer y editar una página, sus ajustes, publicar, listar, vista previa);
 *       las funciones de diseño se piden con una herramienta propia, llegan en el paso siguiente y siguen en la
 *       conversación (también en el turno siguiente); el catálogo completo sigue valiendo para ejecutar;
 *   G   los grupos a pedido (Tools::GROUPS: diseño, tienda, hosting, seguridad, mantenimiento, migración): no viajan en
 *       cada petición; el modelo los pide por su nombre (uno o varios) y el catálogo fijo dice en una línea qué hay en
 *       cada uno; entran solos cuando la persona habla del tema, o cuando el modelo usa una de sus funciones sin pedirla;
 *       siguen en la conversación y se guardan con ella;
 *   C3  las herramientas van en orden fijo y no cambian entre pasos ni turnos mientras no se pidan las de diseño;
 *   C4  los resultados de turnos anteriores van recortados y sin sus bloques thinking (ver también ia-assistant-agent K2).
 * Uso: php tests/ia-assistant-contexto.php
 */
require __DIR__ . '/ia-assistant-agent/wp.php';
require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai.php';
foreach ( array( 'model', 'tools', 'history', 'guard', 'ability', 'uploads', '' ) as $part ) require dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-assistant' . ( $part ? '-' . $part : '' ) . '.php';

$T = 'Digitalisimo_AI_Assistant_Tools';
$GLOBALS['options']['digitalisimo_ai_options'] = array( 'providers' => array( 'anthropic' => array( 'enabled' => 1, 'key' => KEY_ANTHROPIC, 'url' => '' ) ) );
add_filter( 'digitalisimo_ai_assistant_limits', function () { return array( 'per_minute' => 0, 'per_day' => 0, 'concurrent' => 1 ); } );
$ab_meta = function ( $readonly ) { return array( 'annotations' => array( 'readonly' => $readonly, 'destructive' => false ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) ); };
$reg  = function ( $name, $readonly = true ) use ( $ab_meta ) {
	wp_register_ability( $name, array( 'label' => $name, 'description' => 'Hace ' . $name . '.', 'category' => strtok( $name, '/' ), 'input_schema' => array( 'type' => 'object', 'properties' => array( 'n' => array( 'type' => 'integer' ) ) ), 'permission_callback' => function () { return current_user_can( 'edit_posts' ); }, 'execute_callback' => function ( $in ) use ( $name ) { $GLOBALS['ran'][] = $name; return array( 'ok' => true, 'de' => $name, 'relleno' => str_repeat( 'dato del sitio ', 400 ) ); }, 'meta' => $ab_meta( $readonly ) ) );
};
$skip    = array( 'digitalisimo-ia/open-assistant', 'core/get-user-info', 'core/get-environment-info', 'core/get-site-info' );
$base    = array( 'elementor/create-page', 'elementor/build-composition', 'elementor/get-widget-schema', 'elementor/get-page-structure', 'elementor/manage-elements', 'elementor/update-page-settings', 'elementor/publish-document', 'elementor/list-posts', 'elementor/create-preview-link' );
$design  = array( 'elementor/manage-classes', 'elementor/manage-global-variable', 'elementor/list-components', 'elementor/manage-site-parts' );
$woo     = array( 'woocommerce/products-query', 'woocommerce/product-update' );
$store   = array( 'digitalisimo-sales/create-page', 'digitalisimo-seo/get-site-status', 'digitalisimo-ia/read-page-text' );
$shop    = array( 'digitalisimo-woo/products', 'digitalisimo-woo/prueba' );
$rare    = array( 'digitalisimo-hosting/settings', 'digitalisimo-security/comments-report', 'digitalisimo-tools/php-errors', 'digitalisimo-migration/porto-rename' );
foreach ( array_merge( $skip, $woo, $base, $design ) as $name ) $reg( $name );
// Sin la tienda de Elements, las de WooCommerce sí se ofrecen.
$catalog = $T::catalog();
$names   = array_keys( $T::offered( $catalog ) );
check( array() === array_intersect( $skip, $names ), 'C1: no se ofrecen abrir el Asistente ni la información técnica de WordPress: ' . json_encode( array_values( array_intersect( $skip, $names ) ) ) );
check( array() === array_intersect( $woo, $names ) && $woo === array_values( array_intersect( $woo, array_keys( $T::offered( $catalog, array( 'tienda' ) ) ) ) ), 'C1: sin la tienda de Elements, las de WooCommerce son el grupo de la tienda (a pedido)' );
foreach ( array_merge( $store, $shop, $rare ) as $name ) $reg( $name );
$catalog = $T::catalog();
$names   = array_keys( $T::offered( $catalog ) );
check( array() === array_intersect( $woo, $names ) && array() === array_intersect( $woo, array_keys( $T::offered( $catalog, true ) ) ), 'C1: con la tienda de Elements, las de WooCommerce (que hacen lo mismo) nunca' );
check( $store === array_values( array_intersect( $store, $names ) ), 'C1: las del kit, SEO y la lectura de páginas sí' );
check( array() === array_intersect( array_merge( $shop, $rare ), $names ), 'G1: la tienda, el hosting, la seguridad, la salud del sitio y la migración no viajan en cada petición' );
check( $shop === array_values( array_intersect( $shop, array_keys( $T::offered( $catalog, array( 'tienda' ) ) ) ) ) && array() === array_intersect( $rare, array_keys( $T::offered( $catalog, array( 'tienda' ) ) ) ), 'G1: pedido un grupo, entran sólo sus funciones' );
check( array( 'diseno', 'tienda', 'hosting', 'seguridad', 'mantenimiento', 'migracion' ) === array_keys( $T::catalog_groups( $catalog ) ) && $shop === $T::catalog_groups( $catalog )['tienda'], 'G1: los grupos de este catálogo, con sus funciones' );
check( 'tienda' === $T::group_of( 'digitalisimo-woo/products' ) && 'diseno' === $T::group_of( 'elementor/manage-classes' ) && '' === $T::group_of( 'elementor/manage-elements' ) && '' === $T::group_of( 'digitalisimo-ia/post-manage' ) && '' === $T::group_of( 'digitalisimo-sales/create-page' ), 'G1: cada función sabe su grupo; lo de siempre no tiene' );
$def = $T::more_tool_definition( $T::catalog_groups( $catalog ) );
check( array( 'diseno', 'tienda', 'hosting', 'seguridad', 'mantenimiento', 'migracion' ) === $def['schema']['properties']['grupos']['items']['enum'], 'G2: el modelo pide un grupo por su nombre' );
foreach ( array( 'diseno: ', 'tienda: productos', 'hosting: ', 'seguridad: spam', 'mantenimiento: errores del sitio', 'migracion: ' ) as $line ) {
	check( false !== strpos( $def['description'], $line ), 'G2: el catálogo fijo dice en una línea qué hay en «' . trim( $line, ': ' ) . '»' );
}
check( strlen( $def['description'] ) < 1100, 'G2: y es corto (' . strlen( $def['description'] ) . ' caracteres)' );
check( array( 'diseno' ) === $T::more_tool_definition()['schema']['properties']['grupos']['items']['enum'] && array( 'diseno' ) === $T::more_tool_groups( array() ) && array( 'tienda', 'hosting' ) === $T::more_tool_groups( array( 'grupos' => array( 'hosting', 'tienda', 'no-existe' ) ) ), 'G2: sin datos pide el de diseño, como antes; un grupo que no existe se ignora' );
foreach ( array( 'ponle precio de oferta a la bomba' => array( 'tienda' ), '¿cuántos pedidos tuve ayer?' => array( 'tienda' ), 'me sale error 500 al entrar' => array( 'mantenimiento' ), 'la página quedó en blanco' => array( 'mantenimiento' ), 'tengo mucho spam en los comentarios' => array( 'seguridad' ), 'quiero vender dominios' => array( 'tienda', 'hosting' ), 'cambia el título de la página de inicio' => array(), 'ordena las fotos de la galería' => array(), 'hola' => array() ) as $text => $want ) {
	check( $want === $T::asked_groups( $text ), 'G3: «' . $text . '» → ' . json_encode( $T::asked_groups( $text ) ) );
}
check( $base === array_values( array_intersect( $base, $names ) ) && array() === array_intersect( $design, $names ), 'C2: del constructor, sólo lo básico; las funciones de diseño, no (todavía)' );
$more = array_keys( $T::offered( $catalog, true ) );
check( $design === array_values( array_intersect( $design, $more ) ) && array() === array_intersect( $skip, $more ), 'C2: pedidas, las funciones de diseño sí (lo que no sirve, nunca)' );
check( $design === $T::builder_extras( $catalog ), 'C2: las funciones de diseño son las del constructor fuera de lo básico' );

/* ---------------- C2/C3 en una conversación ---------------- */
$GLOBALS['script'] = array(); $GLOBALS['model_calls'] = array(); $GLOBALS['ran'] = array();
add_filter( 'digitalisimo_ai_assistant_pre_model', function ( $pre, $request ) { $GLOBALS['model_calls'][] = $request; $next = $GLOBALS['script'] ? array_shift( $GLOBALS['script'] ) : 'Listo.'; return $next instanceof Closure ? $next( $request ) : $next; } );
$req   = function ( array $params = array() ) { return new WP_REST_Request( $params, array( 'X-Digitalisimo-Assistant' => wp_create_nonce( Digitalisimo_AI_Assistant::NONCE ) ) ); };
$tools = function ( $request ) { return array_column( $request['tools'], 'name' ); };
$call  = function ( $name, array $input = array() ) { static $n = 0; return array( 'id' => 'toolu_c' . ( ++$n ), 'name' => $name, 'input' => $input ); };
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-seo-get-site-status' ) ) ), 'Tu sitio está bien.' );
$r   = Digitalisimo_AI_Assistant::rest_message( $req( array( 'message' => 'revisa mi sitio' ) ) );
$cid = (int) $r->data['conversation']['id'];
list( $s1, $s2 ) = array_slice( $GLOBALS['model_calls'], -2 );
check( $tools( $s1 ) === $tools( $s2 ), 'C3: las mismas herramientas en todos los pasos de un turno' );
check( in_array( $T::MORE_TOOL, $tools( $s1 ), true ) && ! in_array( 'digitalisimo-manage-classes', $tools( $s1 ), true ) && ! in_array( 'core-get-site-info', $tools( $s1 ), true ), 'C2: el modelo ve la herramienta para pedir las de diseño, no las de diseño' );
$sorted = array_values( array_filter( $tools( $s1 ), function ( $n ) use ( $T ) { return $T::MORE_TOOL !== $n && 'digitalisimo-ia-remember' !== $n; } ) );
$copy   = $sorted; sort( $copy, SORT_STRING );
check( $copy === $sorted && $T::MORE_TOOL === end( $s1['tools'] )['name'], 'C3: en orden fijo por nombre, y la de pedir las de diseño al final' );
// Pide las funciones de diseño y usa una en el paso siguiente.
$GLOBALS['script'] = array( array( 'text' => 'Busco las funciones de diseño.', 'calls' => array( $call( $T::MORE_TOOL ) ) ), array( 'calls' => array( $call( 'elementor-list-components' ) ) ), 'Tus componentes: ninguno.' );
$before = count( $GLOBALS['model_calls'] );
$ev     = Digitalisimo_AI_Assistant::rest_message( $req( array( 'message' => 'cambia el color principal de mi sitio', 'conversation' => $cid ) ) )->data['events'];
list( $a, $b, $c ) = array_slice( $GLOBALS['model_calls'], $before, 3 );
check( ! in_array( 'digitalisimo-list-components', $tools( $a ), true ) && in_array( 'digitalisimo-list-components', $tools( $b ), true ) && in_array( 'digitalisimo-manage-classes', $tools( $c ), true ), 'C2: pedidas, las funciones de diseño llegan en el paso siguiente' );
check( in_array( 'elementor/list-components', $GLOBALS['ran'], true ), 'C2: y se usan como cualquier otra (lectura sin tarjeta)' );
$step = array_values( array_filter( $ev, function ( $e ) use ( $T ) { return 'tool' === $e['type'] && $T::MORE_ABILITY === $e['message']['ability']; } ) );
check( $step && 'ok' === $step[0]['message']['status'] && 'read' === $step[0]['message']['kind'] && ! preg_match( '/elementor|MCP|herramienta|tool/i', $step[0]['message']['label'] ), 'C2: el paso se ve en llano («' . ( $step[0]['message']['label'] ?? '' ) . '»)' );
$conv = Digitalisimo_AI_Assistant_History::get( $cid, get_current_user_id() );
check( true === $conv['more_tools'], 'C2: queda anotado en la conversación' );
$GLOBALS['script'] = array( 'Claro.' );
Digitalisimo_AI_Assistant::rest_message( $req( array( 'message' => 'gracias', 'conversation' => $cid ) ) );
$d = end( $GLOBALS['model_calls'] );
check( in_array( 'digitalisimo-manage-classes', $tools( $d ), true ) && in_array( $T::MORE_TOOL, $tools( $d ), true ), 'C2: en el turno siguiente siguen (y la de pedirlas, porque el historial la usa)' );
/* ---------------- G: los demás grupos en una conversación ---------------- */
$steps = function ( array $ev, $ability ) { return array_values( array_filter( $ev, function ( $e ) use ( $ability ) { return 'tool' === $e['type'] && $ability === $e['message']['ability']; } ) ); };
// El modelo pide dos grupos por su nombre: llegan en el paso siguiente y siguen en el turno siguiente.
$GLOBALS['script'] = array( array( 'calls' => array( $call( $T::MORE_TOOL, array( 'grupos' => array( 'hosting', 'seguridad' ) ) ) ) ), array( 'calls' => array( $call( 'digitalisimo-hosting-settings' ) ) ), 'Listo.' );
$before = count( $GLOBALS['model_calls'] );
$ev     = Digitalisimo_AI_Assistant::rest_message( $req( array( 'message' => 'revisa lo que ofrezco' ) ) );
$gid    = (int) $ev->data['conversation']['id'];
list( $a, $b ) = array_slice( $GLOBALS['model_calls'], $before, 2 );
check( ! in_array( 'digitalisimo-hosting-settings', $tools( $a ), true ) && in_array( 'digitalisimo-hosting-settings', $tools( $b ), true ) && in_array( 'digitalisimo-security-comments-report', $tools( $b ), true ) && ! in_array( 'digitalisimo-woo-products', $tools( $b ), true ) && ! in_array( 'digitalisimo-manage-classes', $tools( $b ), true ), 'G4: los grupos pedidos llegan en el paso siguiente, y sólo ésos' );
$step = $steps( $ev->data['events'], $T::MORE_ABILITY );
check( $step && 'ok' === $step[0]['message']['status'] && 'más funciones para la venta de hosting y dominios y la seguridad de tu sitio' === $step[0]['message']['label'], 'G4: el paso se ve en llano («' . ( $step[0]['message']['label'] ?? '' ) . '»)' );
$conv = Digitalisimo_AI_Assistant_History::get( $gid, get_current_user_id() );
check( array( 'hosting', 'seguridad' ) === $conv['tool_groups'] && false === $conv['more_tools'] && array( 'hosting', 'seguridad' ) === $T::conv_groups( $conv ), 'G4: queda guardado en la conversación: ' . json_encode( $conv['tool_groups'] ) );
// La persona habla de la tienda: el grupo entra desde el primer paso, sin que el modelo lo pida.
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-woo-prueba' ) ) ), 'Tienes 3 pedidos de esos productos.' );
$before = count( $GLOBALS['model_calls'] );
Digitalisimo_AI_Assistant::rest_message( $req( array( 'message' => '¿cuántos productos tengo?', 'conversation' => $gid ) ) );
$a = $GLOBALS['model_calls'][ $before ];
check( in_array( 'digitalisimo-woo-products', $tools( $a ), true ) && in_array( 'digitalisimo-hosting-settings', $tools( $a ), true ) && in_array( 'digitalisimo-woo/prueba', $GLOBALS['ran'], true ), 'G5: si la persona habla del tema, el grupo entra desde el primer paso (y los de antes siguen)' );
// Una función de un grupo que el modelo usa sin pedirla se ejecuta y su grupo queda en la conversación.
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-tools-php-errors' ) ) ), 'Sin novedades.', 'Claro.' );
$r   = Digitalisimo_AI_Assistant::rest_message( $req( array( 'message' => 'revisa mi sitio' ) ) );
$xid = (int) $r->data['conversation']['id'];
check( in_array( 'digitalisimo-tools/php-errors', $GLOBALS['ran'], true ) && array( 'mantenimiento' ) === Digitalisimo_AI_Assistant_History::get( $xid, get_current_user_id() )['tool_groups'], 'G6: una función de un grupo usada sin pedirlo se ejecuta y su grupo queda' );
Digitalisimo_AI_Assistant::rest_message( $req( array( 'message' => 'gracias', 'conversation' => $xid ) ) );
check( in_array( 'digitalisimo-tools-php-errors', $tools( end( $GLOBALS['model_calls'] ) ), true ) && ! in_array( 'digitalisimo-woo-products', $tools( end( $GLOBALS['model_calls'] ) ), true ), 'G6: y el modelo la sigue viendo' );
// Un grupo que este sitio no tiene: nada entra y se dice cuáles hay.
$GLOBALS['script'] = array( array( 'calls' => array( $call( $T::MORE_TOOL, array( 'grupos' => array( 'no-existe' ) ) ) ) ), 'Listo.' );
$ev   = Digitalisimo_AI_Assistant::rest_message( $req( array( 'message' => 'hola de nuevo' ) ) )->data['events'];
$step = $steps( $ev, $T::MORE_ABILITY );
check( $step && 'ok' === $step[0]['message']['status'], 'G7: un grupo que no existe no rompe nada (sin grupo válido, el de diseño)' );
// Una conversación nueva empieza sin ellas.
$GLOBALS['script'] = array( 'Hola.' );
Digitalisimo_AI_Assistant::rest_message( $req( array( 'message' => 'hola' ) ) );
check( ! in_array( 'digitalisimo-manage-classes', $tools( end( $GLOBALS['model_calls'] ) ), true ), 'C2: una conversación nueva empieza sin las funciones de diseño' );

/* ---------------- C5: una herramienta que no existe ---------------- */
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'digitalisimo-site-contact-placeholder' ) ) ), 'No pude.' );
$ev   = Digitalisimo_AI_Assistant::rest_message( $req( array( 'message' => 'dame el contacto' ) ) )->data['events'];
$miss = array_values( array_filter( $ev, function ( $e ) { return 'tool' === $e['type']; } ) );
check( $miss && 'error' === $miss[0]['message']['status'] && Digitalisimo_AI_Assistant::UNKNOWN_STEP === $miss[0]['message']['label'] && false === strpos( json_encode( $miss[0]['message']['label'] ), 'placeholder' ), 'C5: si el modelo pide una herramienta que no existe, el paso se ve en llano, sin el nombre inventado («' . ( $miss[0]['message']['label'] ?? '' ) . '»)' );

/* ---------------- C4: resultados de turnos anteriores ---------------- */
$old = array_values( array_filter( $d['messages'], function ( $m ) { return 'tool' === $m['role']; } ) );
check( count( $old ) >= 3 && max( array_map( function ( $m ) { return strlen( $m['content'] ); }, $old ) ) <= Digitalisimo_AI_Assistant_History::OLD_RESULT_BYTES, 'C4: los resultados de los turnos anteriores van recortados (' . implode( ', ', array_map( function ( $m ) { return strlen( $m['content'] ); }, $old ) ) . ' bytes)' );
check( false !== strpos( $old[0]['content'], '[resultado anterior recortado:' ) && false !== strpos( $old[0]['content'], Digitalisimo_AI_Assistant_Tools::DATA_NOTICE ), 'C4: con su marca y su aviso de dato' );

/* ---------------- C6: Haiku 5.5 no pasa a la tarifa cara ---------------- */
check( Digitalisimo_AI_Assistant_History::context_chars( 'anthropic', 'claude-opus-5-5' ) > 1000000, 'C6: Opus y Sonnet conservan su ventana de 1M' );
// La petición ENTERA (herramientas + instrucciones + mensajes), en un turno largo de lecturas grandes, con unas
// herramientas tan pesadas como las reales (unos 70 000 caracteres) y las funciones de diseño pedidas: cada petición
// queda por debajo de 100 000 tokens a 2,5 caracteres por token (lo medido en los cuerpos reales), con margen.
// Con la sección que se actualiza sola (digitalisimo-ia/dynamic-list) y su regla para los sitios que publican: su
// descripción, su esquema y su regla cuentan en cada petición, así que van recortados a lo que cabe bajo este tope.
require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-change-tool.php';
require_once dirname( __DIR__ ) . '/digitalisimo-ia-tools/includes/class-digitalisimo-ai-dynamic-list.php';
Digitalisimo_AI_Dynamic_List::init();
Digitalisimo_AI_Dynamic_List::register();
add_filter( 'digitalisimo_ai_assistant_context', function ( $text ) { return rtrim( (string) $text ) . "\n" . Digitalisimo_AI_Dynamic_List::RULE; } );
for ( $i = 0; $i < 34; $i++ ) {
	wp_register_ability( sprintf( 'digitalisimo-woo/peso-%02d', $i ), array( 'label' => 'Peso ' . $i, 'description' => str_repeat( 'Descripción larga de una herramienta real de la tienda, con sus acciones y sus reglas. ', 22 ), 'category' => 'digitalisimo-woo', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'action' => array( 'type' => 'string', 'enum' => array( 'list', 'get' ) ) ) ), 'permission_callback' => function () { return true; }, 'execute_callback' => function () { return array( 'ok' => true ); }, 'meta' => $ab_meta( true ) ) );
}
wp_register_ability( 'digitalisimo-seo/big', array( 'label' => 'Lectura grande', 'description' => 'Lee mucho.', 'category' => 'digitalisimo-seo', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'n' => array( 'type' => 'integer' ) ) ), 'permission_callback' => function () { return true; }, 'execute_callback' => function ( $in ) { return array( 'n' => $in['n'] ?? 0, 'texto' => str_repeat( 'Texto "con comillas" y acentos: página, envío, señal. ', 400 ) ); }, 'meta' => $ab_meta( true ) ) );
$long = array();
for ( $i = 0; $i < 14; $i++ ) {
	$long[] = array( 'calls' => array( $call( 'digitalisimo-seo-big', array( 'n' => $i ) ), $call( 'digitalisimo-seo-big', array( 'n' => 100 + $i ) ), $call( 'digitalisimo-seo-big', array( 'n' => 200 + $i ) ) ) );
}
$long[]            = 'Listo.';
$GLOBALS['script'] = array_merge( array( array( 'calls' => array( $call( $T::MORE_TOOL ) ) ) ), $long );
$before            = count( $GLOBALS['model_calls'] );
Digitalisimo_AI_Assistant::rest_message( $req( array( 'message' => 'revisa todo mi sitio a fondo' ) ) );
$worst = 0;
foreach ( array_slice( $GLOBALS['model_calls'], $before ) as $request ) {
	$chars = strlen( (string) wp_json_encode( $request['tools'] ) ) + strlen( (string) wp_json_encode( $request['system'] ) ) + strlen( (string) wp_json_encode( $request['messages'] ) );
	$worst = max( $worst, $chars );
}
$steps = count( $GLOBALS['model_calls'] ) - $before;
$with_list = false !== strpos( (string) wp_json_encode( end( $GLOBALS['model_calls'] )['tools'] ), 'dynamic-list' ) && false !== strpos( (string) wp_json_encode( end( $GLOBALS['model_calls'] )['system'] ), 'SIEMPRE digitalisimo-ia' );
check( $with_list, 'C6: la medida incluye la sección que se actualiza sola (su herramienta y su regla)' );
check( $steps >= 15 && $worst / 2.5 <= 90000, sprintf( 'C6: con Haiku 5.5, la petición más grande de un turno de %d pasos queda en unos %d tokens (herramientas, instrucciones y mensajes; tope de precio: 100 000)', $steps, (int) ( $worst / 2.5 ) ) );
$last = end( $GLOBALS['model_calls'] );
$tool_msgs = array_values( array_filter( $last['messages'], function ( $m ) { return 'tool' === $m['role']; } ) );
check( false !== strpos( $tool_msgs[1]['content'], '[resultado anterior recortado:' ) && false === strpos( end( $tool_msgs )['content'], '[resultado anterior recortado:' ), 'C6: si el turno en curso no cabe, se recortan sus resultados más viejos; los del último paso van enteros' );

/* ---------------- C7: una página que no es del kit recibe su contenido ---------------- */
wp_register_ability( 'elementor/create-page', array( 'label' => 'Crear página', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'title' => array( 'type' => 'string' ) ) ), 'permission_callback' => function () { return current_user_can( 'edit_posts' ); }, 'execute_callback' => function ( $in ) { $id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => $in['title'] ?? 'Sin título', 'post_name' => 'nosotros-' . count( $GLOBALS['posts'] ) ) ); $GLOBALS['ran'][] = 'create:' . $id; return array( 'id' => $id, 'status' => 'draft' ); }, 'meta' => array( 'annotations' => array( 'readonly' => false, 'destructive' => false ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) ) ) );
wp_register_ability( 'elementor/build-composition', array( 'label' => 'Construir composición', 'category' => 'elementor', 'input_schema' => array( 'type' => 'object', 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'xml' => array( 'type' => 'string' ) ) ), 'permission_callback' => function () { return current_user_can( 'edit_posts' ); }, 'execute_callback' => function ( $in ) { if ( false !== strpos( (string) ( $in['xml'] ?? '' ), 'link=' ) ) { $GLOBALS['ran'][] = 'build-rechazado'; return new WP_Error( 'elementor_invalid_settings', '[boton] Property "link" on "e-button" could not be resolved.', array( 'status' => 400 ) ); } $GLOBALS['ran'][] = 'build:' . ( $in['post_id'] ?? 0 ) . ':' . strlen( (string) ( $in['xml'] ?? '' ) ); return array( 'post_id' => $in['post_id'] ?? 0, 'ok' => true ); }, 'meta' => array( 'annotations' => array( 'readonly' => false, 'destructive' => true ), 'mcp' => array( 'public' => true, 'type' => 'tool' ) ) ) );
$GLOBALS['ran']    = array();
// El segundo paso usa el id del borrador recién creado (lo lee del resultado, como el modelo).
$build_bad         = function ( $request ) {
	$id = preg_match( '/"id"\s*:\s*(\d+)/', stripslashes( (string) end( $request['messages'] )['content'] ), $m ) ? (int) $m[1] : 0;
	$GLOBALS['nosotros'] = $id;
	return array( 'calls' => array( array( 'id' => 'toolu_bad', 'name' => 'elementor-build-composition', 'input' => array( 'post_id' => $id, 'xml' => '<e-button link="x">Ver</e-button>' ) ) ) );
};
$build_step        = function ( $request ) {
	$id = ! empty( $GLOBALS['nosotros'] ) ? (int) $GLOBALS['nosotros'] : 0;
	return array( 'calls' => array( array( 'id' => 'toolu_build', 'name' => 'elementor-build-composition', 'input' => array( 'post_id' => $id, 'xml' => '<e-section><e-heading>Quiénes somos</e-heading></e-section>' ) ) ) );
};
$GLOBALS['script'] = array( array( 'calls' => array( $call( 'elementor-create-page', array( 'title' => 'Nosotros' ) ) ) ), $build_bad, $build_step, 'Listo: tu página Nosotros quedó en borrador.' );
$before            = count( $GLOBALS['model_calls'] );
$ev = Digitalisimo_AI_Assistant::rest_message( $req( array( 'message' => 'hazme una página de Nosotros' ) ) )->data['events'];
$first = $GLOBALS['model_calls'][ $before ];
check( in_array( 'digitalisimo-build-composition', $tools( $first ), true ), 'C7: el modelo tiene desde el primer paso con qué darle contenido a una página (build-composition)' );
check( false !== strpos( $first['system'], 'digitalisimo-build-composition' ), 'C7: y las instrucciones le dicen que una página que no es del kit se llena en el mismo turno' );
$built = preg_grep( '/^build:\d+:\d+$/', $GLOBALS['ran'] );
$bad = array_values( array_filter( $ev, function ( $e ) { return 'tool' === $e['type'] && 'elementor/build-composition' === $e['message']['ability'] && 'ok' !== $e['message']['status']; } ) );
check( $bad && 'error' === $bad[0]['message']['status'], 'C7: si la composición no pasa la validación del constructor, queda «no se hizo» (no «desconocido») y se puede corregir en el mismo turno · ' . ( $bad[0]['message']['status'] ?? '' ) );
check( preg_grep( '/^create:\d+$/', $GLOBALS['ran'] ) && $built && ! array_filter( $ev, function ( $e ) { return 'confirm' === $e['type']; } ), 'C7: la página en blanco se crea y recibe su contenido en el mismo turno, sin tarjeta (es su borrador) · ' . json_encode( $GLOBALS['ran'] ) );

/* ---------------- C8: el recorte respeta su tope ya codificado ---------------- */
$quoted = Digitalisimo_AI_Assistant_Tools::as_data( 'demo/x', array( 'status' => 'ok', 'data' => array( 'html' => str_repeat( '<a href="https://x.test/">"hola" \\ página</a> ', 300 ) ) ) );
$small  = Digitalisimo_AI_Assistant_History::compact( $quoted, 1500 );
check( strlen( $small ) <= 1500 && is_array( json_decode( $small, true ) ), 'C8: un resultado lleno de comillas recortado a 1 500 bytes mide ' . strlen( $small ) . ' (JSON válido)' );

/* ---------------- C9: «plugin» no llega a la persona ---------------- */
$T = 'Digitalisimo_AI_Assistant_Tools';
check( 'Skydropx: el complemento está instalado. Complementos al día.' === $T::plain_words( 'Skydropx: el plugin está instalado. Plugins al día.' ), 'C9: «plugin» se dice «complemento» (corrida real de Haiku 5.5 con «el plugin está instalado»)' );
$keep = array(
	'una dirección'                     => '[Ver](http://x.test/wp-admin/plugins.php) y wp-content/plugins/skydropx',
	'parámetros de una dirección'       => 'Abre http://x.test/wp-admin/admin.php?page=plugin&plugin=akismet o busca ?s=plugin y &plugin=skydropx',
	'comillas angulares'                => 'Dijiste «el plugin de Skydropx» y lo revisé.',
	'comillas'                          => 'El campo se llama "plugin" y otro “plugin activo”.',
	'código entre comillas invertidas'  => 'Corre `wp plugin list` para verlo.',
	'un bloque de código'               => "Así:\n```\nplugin: activo\nplugins: 3\n```\nListo.",
	'una clave JSON'                    => 'Llegó {"plugin": "skydropx", "plugins": 2}.',
	'una orden'                         => 'Desde la consola: wp plugin update --all.',
	'un nombre propio'                  => 'Instalé el Plugin Elementor Pro en tu sitio.',
);
foreach ( $keep as $what => $text ) {
	check( $text === $T::plain_words( $text ), "C9: no toca {$what}: " . $T::plain_words( $text ) );
}
check( 'Complementos al día y el complemento listo. **Complemento** nuevo.' === $T::plain_words( 'Plugins al día y el plugin listo. **Plugin** nuevo.' ), 'C9: al empezar la frase o en negritas, sí: ' . $T::plain_words( 'Plugins al día y el plugin listo. **Plugin** nuevo.' ) );
check( "mal \xff plugin" === $T::plain_words( "mal \xff plugin" ), 'C9: si la expresión falla (texto que no es UTF-8), el texto queda como estaba' );
check( false === stripos( Digitalisimo_AI_Assistant_Tools::UNKNOWN_DENIAL, 'plugin' ), 'C9: el aviso de una negativa sin motivo tampoco dice «plugin»' );
$GLOBALS['script'] = array( 'Revisé Skydropx: el plugin está instalado pero no vinculado.' );
$ev = Digitalisimo_AI_Assistant::rest_message( $req( array( 'message' => 'revisa si el plugin skydropx funciona' ) ) )->data['events'];
$said = implode( ' ', array_map( function ( $e ) { return $e['message']['text'] ?? ''; }, array_filter( $ev, function ( $e ) { return 'message' === $e['type']; } ) ) );
check( false === stripos( $said, 'plugin' ) && false !== strpos( $said, 'el complemento está instalado' ), 'C9: la respuesta que ve la persona ya no dice «plugin»: ' . $said );

echo "Asistente IA, contexto: $checks comprobaciones correctas.\n";
