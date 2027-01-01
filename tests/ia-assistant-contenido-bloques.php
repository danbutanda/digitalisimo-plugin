<?php
/**
 * IA Tools · el Asistente cambia el contenido por bloques y maneja patrones (`digitalisimo-ia/content-blocks`; mandato
 * del dueño del 2026-12-27, D-0072). Sin WordPress (con un parse_blocks()/serialize_blocks() como los del núcleo) y con
 * el modelo simulado:
 *   B1  viaja a pedido; list numera los bloques (también los de adentro) y get da el marcado exacto;
 *   B2  insert de un párrafo al final: tarjeta en llano, nada antes del «Sí», el resto queda byte a byte igual y
 *       deshacer deja el contenido idéntico;
 *   B3  insert antes, después y dentro de un bloque con bloques; dentro de uno vacío, no;
 *   B4  replace: tarjeta con lo de antes y lo nuevo; igual a lo de hoy no cambia nada; sólo formato, lo dice;
 *   B5  remove de un bloque suelto y de uno de adentro (con sus separadores), y de un contenedor entero;
 *   B6  move: después, antes y dentro; junto a sí mismo o a donde ya está, no;
 *   B7  lo que no vale se rechaza diciendo por qué, sin escribir: marcado sin cerrar, marcado que WordPress escribiría
 *       distinto, texto fuera de bloques, un bloque del núcleo que no existe, claves y números desconocidos; un bloque
 *       de otro complemento se inserta con aviso en la tarjeta;
 *   B8  una página clásica o del constructor no se cambia por bloques; un contenido que WordPress reescribiría lo avisa;
 *       la tarjeta va sellada; deshacer se niega si alguien cambió después; lo que WordPress quitaría aborta;
 *   B17 sin HTML libre, mandar un patrón a la papelera sólo se niega si se pierde algo de verdad, y por el MCP se dice por qué;
 *       el CSS de un bloque, una foto que sólo viene en srcset y los datos para buscadores cuentan;
 *   B18 buscar el código que regresa tarda según el tamaño del texto, también con miles de estilos;
 *   B9  patrones: crear (sincronizado o suelto), listar, insertar (referencia o copia), editar (dice dónde se verá),
 *       borrar (a la papelera, con casilla si se usa) y sus deshacer.
 * Falla con el código de 91306381 (la herramienta no existe). Uso: php tests/ia-assistant-contenido-bloques.php
 */
$tool = 'content-tool';
require __DIR__ . '/ia-assistant-agent/cambios.php';
require __DIR__ . '/ia-assistant-agent/bloques.php';
if ( file_exists( $root . 'class-digitalisimo-ai-content-blocks.php' ) ) require_once $root . 'class-digitalisimo-ai-content-blocks.php';

function wp_update_post( $data, $err = false ) {
	$id = (int) $data['ID'];
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) return $err ? new WP_Error( 'db', 'No.' ) : 0;
	$p = $GLOBALS['posts'][ $id ];
	foreach ( $data as $k => $v ) if ( 'ID' !== $k ) $p->$k = is_string( $v ) ? wp_unslash( $v ) : $v;
	foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $col ) $p->$col = wp_unslash( sanitize_post_field( $col, wp_slash( (string) ( $p->$col ?? '' ) ), $id, 'db' ) );
	$GLOBALS['updated_posts'][] = $data;
	return $id;
}
function sanitize_post_field( $field, $value, $id, $context ) {
	// `como_wp`: además, como wp_kses_post() de WordPress 7.2: quita el <iframe> y los atributos que no conoce, los ordena, cierra a
	// su modo y escapa los «&»; y en los datos de un bloque, también los «>» (filter_block_kses()).
	if ( ! empty( $GLOBALS['como_wp'] ) && ! current_user_can( 'unfiltered_html' ) ) {
		$value = preg_replace( array( '#</?(?:iframe|form|input)\b[^>]*>#i', '#&(?!\#?\w+;)#' ), array( '', '&amp;' ), wp_unslash( (string) $value ) );
		$value = preg_replace( '#\s(?:srcset|sizes|fetchpriority|itemtype|itemprop)="[^"]*"|\sitemscope\b#', '', $value );
		$value = preg_replace_callback( '#(<!-- wp:[a-z/-]+ )(\{.*?\})(?= /?-->)#s', function ( $m ) {
			$data = json_decode( $m[2], true );
			array_walk_recursive( $data, function ( &$one ) { $one = is_string( $one ) ? str_replace( array( '&', '>' ), array( '&amp;', '&gt;' ), html_entity_decode( $one ) ) : $one; } );
			return $m[1] . json_encode( $data, JSON_HEX_AMP | JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}, $value );
		$value = wp_slash( preg_replace_callback( '#<([a-z0-9]+)((?:\s+[a-z-]+="[^"]*")+)\s*/?>#i', function ( $m ) { preg_match_all( '#[a-z-]+="[^"]*"#', $m[2], $own ); sort( $own[0] ); return '<' . $m[1] . ' ' . implode( ' ', $own[0] ) . '>'; }, $value ) );
	}
	return current_user_can( 'unfiltered_html' ) ? $value : preg_replace( array( '#<script\b.*?</script>#is', '#<[a-z0-9]+[.@][^>]*>#i' ), '', (string) $value );
}
function post_type_supports( $type, $what ) { return true; }
function post_type_exists( $type ) { return true; }
function wp_save_post_revision( $id ) { $GLOBALS['revisions'][] = (int) $id; return 900; }
function wp_trash_post( $id ) { $GLOBALS['meta'][ $id ]['_wp_trash_meta_status'] = $GLOBALS['posts'][ $id ]->post_status; $GLOBALS['posts'][ $id ]->post_status = 'trash'; return $GLOBALS['posts'][ $id ]; }
function wp_untrash_post( $id ) { $GLOBALS['posts'][ $id ]->post_status = 'draft'; return $GLOBALS['posts'][ $id ]; }
class WP_Block_Type_Registry {
	public static function get_instance() { return new self(); }
	public function is_registered( $name ) { return in_array( $name, array( 'core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'core/group', 'core/image', 'core/block', 'core/separator', 'core/buttons', 'core/button', 'core/html' ), true ); }
}
class WP_Block_Patterns_Registry {
	public static function get_instance() { return new self(); }
	public function get_all_registered() { return array( array( 'name' => 'tema/llamado', 'title' => 'Llamado a la acción', 'content' => "<!-- wp:paragraph -->\n<p>Pide tu cotización hoy.</p>\n<!-- /wp:paragraph -->" ) ); }
}

$GLOBALS['users'][1]['caps'] = array_merge( $GLOBALS['users'][1]['caps'], array( 'edit_pages', 'publish_posts', 'unfiltered_html' ) );
$mk  = function ( array $d ) { return wp_insert_post( array_merge( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '', 'post_name' => '', 'post_date' => '2026-03-05 10:30:00', 'post_parent' => 0, 'post_author' => 1 ), $d ) ); };
$par = function ( $text ) { return "<!-- wp:paragraph -->\n<p>" . $text . "</p>\n<!-- /wp:paragraph -->"; };
$h   = "<!-- wp:heading {\"level\":3,\"className\":\"título-ñ\"} -->\n<h3 class=\"wp-block-heading título-ñ\">Horario</h3>\n<!-- /wp:heading -->";
$grp = "<!-- wp:group {\"layout\":{\"type\":\"constrained\"}} -->\n<div class=\"wp-block-group\">" . $par( 'Lunes a viernes.' ) . "\n\n" . $par( 'Sábados medio día.' ) . "</div>\n<!-- /wp:group -->";
$DOC = $par( 'Somos una ferretería de barrio.' ) . "\n\n" . $h . "\n\n" . $grp;
$doc = $mk( array( 'post_title' => 'Nosotros', 'post_content' => $DOC ) );
$old = $mk( array( 'post_title' => 'Aviso legal', 'post_content' => '<p>Texto clásico.</p>' ) );
$bld = $mk( array( 'post_title' => 'Promoción', 'post_content' => $par( 'x' ) ) );
$emp = $mk( array( 'post_title' => 'Nueva', 'post_status' => 'draft', 'post_content' => '' ) );
$raw = $mk( array( 'post_title' => 'A mano', 'post_content' => "<!-- wp:heading {\"level\": 2} -->\n<h2 class=\"wp-block-heading\">Hola</h2>\n<!-- /wp:heading -->" ) );
$GLOBALS['meta'][ $bld ]['_elementor_edit_mode'] = 'builder';
Digitalisimo_AI_Assistant_Ability::register();
$NAME = 'digitalisimo-ia-content-blocks';
$AB   = 'digitalisimo-ia/content-blocks';
$T    = 'Digitalisimo_AI_Assistant_Tools';
$C    = function ( $id ) { return $GLOBALS['posts'][ $id ]->post_content; };
$fail = function ( array $ev ) { return ! t_card( $ev ) && 'ok' !== ( t_of( $ev, 'tool' )[0]['message']['status'] ?? '' ); };
$said = function () { return t_json( t_sent() ); };
$set  = function ( $id, $content ) { $GLOBALS['posts'][ $id ]->post_content = $content; };
$go   = function ( array $input ) use ( $NAME ) { $ev = t_ask( $NAME, $input ); if ( t_card( $ev ) ) t_yes( $ev ); return $ev; };

/* ---------------- B1 ---------------- */
$catalog = $T::catalog();
check( isset( $catalog[ $AB ] ) && ! isset( $T::offered( $catalog )[ $AB ] ) && isset( $T::offered( $catalog, array( 'contenido' ) )[ $AB ] ) && in_array( $AB, Digitalisimo_AI_Assistant_Ability::server_tools( array() ), true ), 'B1: existe, viaja sólo a pedido y el MCP la ofrece' );
$ev   = t_ask( $NAME, array( 'action' => 'list', 'post' => 'nosotros' ), '¿qué bloques tiene?' );
$rows = t_sent()['datos']['bloques'] ?? array();
check( ! t_card( $ev ) && array( '1', '2', '3', '3.1', '3.2' ) === array_column( $rows, 'block' ) && array( 'paragraph', 'heading', 'group', 'paragraph', 'paragraph' ) === array_column( $rows, 'tipo' ) && 'Horario' === $rows[1]['texto'] && 2 === $rows[2]['adentro'] && 'Sábados medio día.' === $rows[4]['texto'], 'B1: list numera los bloques, también los de adentro: ' . t_json( $rows ) );
$ev = t_ask( $NAME, array( 'action' => 'get', 'post_id' => $doc, 'block' => '2' ) );
check( ! t_card( $ev ) && $h === ( t_sent()['datos']['marcado'] ?? '' ), 'B1: get da el marcado exacto de un bloque' );
$ev = t_ask( $NAME, array( 'action' => 'options' ) );
check( ! t_card( $ev ) && false !== strpos( t_sent()['datos']['no_se_puede_garantizar'] ?? '', 'no válido' ), 'B1: options dice lo que no se puede garantizar' );
$err = Digitalisimo_AI_Content_Blocks::plan( array( 'action' => 'remove', 'post_id' => $doc, 'block' => '9' ) );
check( is_wp_error( $err ) && $T::not_applied( $err ), 'B1: un rechazo es un «no se hizo» para el Asistente' );

/* ---------------- B2: insertar un párrafo al final ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'insert', 'post_id' => $doc, 'text' => 'Aceptamos tarjeta & efectivo.' ), 'agrega que aceptamos tarjeta' );
$card = t_card( $ev );
check( $card && 'write' === $card['kind'] && false === $card['ack'] && true === $card['undo'], 'B2: va a la tarjeta, sin casilla y con deshacer: ' . t_json( $card ?: t_of( $ev, 'tool' ) ) );
check( $card && 'Voy a agregar a la página «Nosotros», al final, un párrafo: «Aceptamos tarjeta & efectivo.». Está publicada: el cambio se verá enseguida. Se guarda cómo estaba.' === $card['text'] && t_plain( $card['text'] ), 'B2: la tarjeta en llano: ' . ( $card['text'] ?? '' ) );
check( $DOC === $C( $doc ), 'B2: antes de «Sí» no cambia nada' );
t_yes( $ev );
$sent = t_sent()['datos'] ?? array();
check( $DOC . "\n\n" . $par( 'Aceptamos tarjeta &amp; efectivo.' ) === $C( $doc ), 'B2: lo nuevo va al final y lo demás queda byte a byte igual: ' . t_json( $C( $doc ) ) );
check( ! empty( $sent['change_id'] ) && '4' === ( $sent['bloques'][5]['block'] ?? '' ) && array( $doc ) === $GLOBALS['revisions'], 'B2: devuelve el cambio, los bloques como quedaron y guarda una versión de WordPress' );
$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $sent['change_id'] ) );
$card = t_card( $ev );
check( $card && 'Voy a dejar la página «Nosotros» como estaba antes de mi cambio. Se verá enseguida en tu sitio.' === $card['text'], 'B2: la tarjeta de deshacer: ' . ( $card['text'] ?? $said() ) );
t_yes( $ev );
check( $DOC === $C( $doc ), 'B2: deshacer deja el contenido idéntico' );
$go( array( 'action' => 'insert', 'post_id' => $emp, 'text' => 'Primer párrafo.' ) );
check( $par( 'Primer párrafo.' ) === $C( $emp ), 'B2: en un contenido vacío, es su primer bloque' );

/* ---------------- B3: antes, después, dentro ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'insert', 'post_id' => $doc, 'after' => '1', 'content' => $par( 'Desde hace veinte años.' ) . "\n\n" . $par( 'Atención personal.' ) ) );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a agregar a la página «Nosotros», después del párrafo «Somos una ferretería de barrio.», dos bloques que empiezan: «Desde hace veinte años.».' ), 'B3: después de un bloque: ' . ( $card['text'] ?? $said() ) );
t_yes( $ev );
check( $par( 'Somos una ferretería de barrio.' ) . "\n\n" . $par( 'Desde hace veinte años.' ) . "\n\n" . $par( 'Atención personal.' ) . "\n\n" . $h . "\n\n" . $grp === $C( $doc ), 'B3: quedan en su lugar, separados como los separa el editor' );
$set( $doc, $DOC );
$ev   = t_ask( $NAME, array( 'action' => 'insert', 'post_id' => $doc, 'before' => '2', 'text' => 'Antes del horario.' ) );
check( t_card( $ev ) && false !== strpos( t_card( $ev )['text'], ', antes del título «Horario», un párrafo: «Antes del horario.»' ), 'B3: antes de un bloque: ' . ( t_card( $ev )['text'] ?? $said() ) );
t_yes( $ev );
check( $par( 'Somos una ferretería de barrio.' ) . "\n\n" . $par( 'Antes del horario.' ) . "\n\n" . $h . "\n\n" . $grp === $C( $doc ), 'B3: queda antes' );
$set( $doc, $DOC );
$ev = t_ask( $NAME, array( 'action' => 'insert', 'post_id' => $doc, 'inside' => '3', 'text' => 'Domingos cerrado.' ) );
check( t_card( $ev ) && false !== strpos( t_card( $ev )['text'], ', dentro del grupo «Lunes a viernes. Sábados medio día.», al final, un párrafo: «Domingos cerrado.»' ), 'B3: dentro de un bloque con bloques: ' . ( t_card( $ev )['text'] ?? $said() ) );
t_yes( $ev );
$grp3 = str_replace( $par( 'Sábados medio día.' ) . '</div>', $par( 'Sábados medio día.' ) . "\n\n" . $par( 'Domingos cerrado.' ) . '</div>', $grp );
check( $par( 'Somos una ferretería de barrio.' ) . "\n\n" . $h . "\n\n" . $grp3 === $C( $doc ), 'B3: va al final de los de adentro, sin tocar el marcado del grupo: ' . t_json( $C( $doc ) ) );
$set( $doc, $DOC );
$ev = t_ask( $NAME, array( 'action' => 'insert', 'post_id' => $doc, 'inside' => '1', 'text' => 'Adentro de un párrafo.' ) );
check( $fail( $ev ) && false !== strpos( $said(), 'no tiene bloques adentro' ) && $DOC === $C( $doc ), 'B3: dentro de un bloque sin bloques, no: ' . $said() );
$ev = t_ask( $NAME, array( 'action' => 'insert', 'post_id' => $doc, 'after' => '1', 'before' => '2', 'text' => 'x' ) );
check( $fail( $ev ) && false !== strpos( $said(), 'uno solo de after, before o inside' ), 'B3: un solo lugar' );

/* ---------------- B4: reemplazar ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'replace', 'post_id' => $doc, 'block' => '3.2', 'text' => 'Sábados todo el día.' ) );
$card = t_card( $ev );
check( $card && 'Voy a cambiar en la página «Nosotros» el párrafo «Sábados medio día.» por un párrafo: «Sábados todo el día.». Está publicada: el cambio se verá enseguida. Se guarda cómo estaba.' === $card['text'], 'B4: la tarjeta dice lo de antes y lo nuevo: ' . ( $card['text'] ?? $said() ) );
t_yes( $ev );
check( str_replace( 'Sábados medio día.', 'Sábados todo el día.', $DOC ) === $C( $doc ), 'B4: cambia sólo ese bloque' );
$set( $doc, $DOC );
$ev = t_ask( $NAME, array( 'action' => 'replace', 'post_id' => $doc, 'block' => '2', 'content' => $h ) );
check( ! t_card( $ev ) && true === ( t_sent()['datos']['sin_cambios'] ?? null ), 'B4: el mismo marcado no cambia nada' );
$ev = t_ask( $NAME, array( 'action' => 'replace', 'post_id' => $doc, 'block' => '2', 'content' => str_replace( array( '"level":3', '<h3', '</h3>' ), array( '"level":2', '<h2', '</h2>' ), $h ) ) );
check( t_card( $ev ) && false !== strpos( t_card( $ev )['text'], 'el formato del título «Horario» (no sus palabras)' ), 'B4: si sólo cambia el formato, lo dice: ' . ( t_card( $ev )['text'] ?? $said() ) );
$ev = t_ask( $NAME, array( 'action' => 'replace', 'post_id' => $doc, 'block' => '2', 'pattern' => 'Llamado' ) );
check( $fail( $ev ) && false !== strpos( $said(), 'Vale: post, post_id, post_type, block, content y text' ), 'B4: replace no admite lo que no es suyo: ' . $said() );

/* ---------------- B5: quitar ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'remove', 'post_id' => $doc, 'block' => '2' ) );
$card = t_card( $ev );
check( $card && 'Voy a quitar de la página «Nosotros» el título «Horario». Está publicada: el cambio se verá enseguida. Se guarda cómo estaba.' === $card['text'], 'B5: la tarjeta de quitar: ' . ( $card['text'] ?? $said() ) );
t_yes( $ev );
check( $par( 'Somos una ferretería de barrio.' ) . "\n\n" . $grp === $C( $doc ), 'B5: sale el bloque con uno de sus separadores' );
$set( $doc, $DOC );
$go( array( 'action' => 'remove', 'post_id' => $doc, 'block' => '3.1' ) );
check( $par( 'Somos una ferretería de barrio.' ) . "\n\n" . $h . "\n\n" . str_replace( $par( 'Lunes a viernes.' ) . "\n\n", '', $grp ) === $C( $doc ), 'B5: uno de adentro, sin tocar el marcado de su grupo: ' . t_json( $C( $doc ) ) );
$set( $doc, $DOC );
$go( array( 'action' => 'remove', 'post_id' => $doc, 'block' => '3.2' ) );
check( false !== strpos( $C( $doc ), $par( 'Lunes a viernes.' ) . '</div>' ), 'B5: el último de adentro se lleva el separador de antes' );
$set( $doc, $DOC );
$ev = t_ask( $NAME, array( 'action' => 'remove', 'post_id' => $doc, 'block' => '3' ) );
check( t_card( $ev ) && false !== strpos( t_card( $ev )['text'], 'el grupo «Lunes a viernes. Sábados medio día.», con todo lo que lleva adentro.' ), 'B5: quitar un grupo dice que se va con lo de adentro: ' . ( t_card( $ev )['text'] ?? $said() ) );
t_yes( $ev );
check( $par( 'Somos una ferretería de barrio.' ) . "\n\n" . $h === $C( $doc ), 'B5: y se va entero' );
$set( $doc, $DOC );

/* ---------------- B6: mover ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'move', 'post_id' => $doc, 'block' => '1', 'after' => '2' ) );
$card = t_card( $ev );
check( $card && 0 === strpos( $card['text'], 'Voy a mover en la página «Nosotros» el párrafo «Somos una ferretería de barrio.»: quedará después del título «Horario».' ), 'B6: la tarjeta de mover: ' . ( $card['text'] ?? $said() ) );
t_yes( $ev );
check( $h . "\n\n" . $par( 'Somos una ferretería de barrio.' ) . "\n\n" . $grp === $C( $doc ), 'B6: queda después' );
$set( $doc, $DOC );
$go( array( 'action' => 'move', 'post_id' => $doc, 'block' => '3.2', 'before' => '1' ) );
check( $par( 'Sábados medio día.' ) . "\n\n" . $par( 'Somos una ferretería de barrio.' ) . "\n\n" . $h . "\n\n" . str_replace( "\n\n" . $par( 'Sábados medio día.' ), '', $grp ) === $C( $doc ), 'B6: de adentro de un grupo hacia afuera: ' . t_json( $C( $doc ) ) );
$set( $doc, $DOC );
$go( array( 'action' => 'move', 'post_id' => $doc, 'block' => '1', 'inside' => '3' ) );
check( $h . "\n\n" . str_replace( '</div>', "\n\n" . $par( 'Somos una ferretería de barrio.' ) . '</div>', $grp ) === $C( $doc ), 'B6: de afuera hacia adentro de un grupo: ' . t_json( $C( $doc ) ) );
$set( $doc, $DOC );
foreach ( array( array( array( 'block' => '3', 'inside' => '3' ), 'junto a sí mismo' ), array( array( 'block' => '3', 'after' => '3.1' ), 'junto a sí mismo' ), array( array( 'block' => '2' ), 'Falta a dónde' ) ) as $case ) {
	$ev = t_ask( $NAME, array( 'action' => 'move', 'post_id' => $doc ) + $case[0] );
	check( $fail( $ev ) && false !== strpos( $said(), $case[1] ), 'B6: mover rechaza lo imposible (' . $case[1] . '): ' . $said() );
}
$ev = t_ask( $NAME, array( 'action' => 'move', 'post_id' => $doc, 'block' => '2', 'after' => '1' ) );
check( ! t_card( $ev ) && true === ( t_sent()['datos']['sin_cambios'] ?? null ) && $DOC === $C( $doc ), 'B6: a donde ya está no cambia nada' );

/* ---------------- B7: lo que no vale ---------------- */
$writes = count( $GLOBALS['updated_posts'] );
foreach ( array(
	'un bloque sin cerrar'                 => array( array( 'action' => 'insert', 'post_id' => $doc, 'content' => "<!-- wp:paragraph -->\n<p>Sin cierre.</p>" ), 'sin abrir o sin cerrar' ),
	'un cierre de más'                     => array( array( 'action' => 'insert', 'post_id' => $doc, 'content' => $par( 'x' ) . '<!-- /wp:group -->' ), 'sin abrir o sin cerrar' ),
	'texto fuera de los bloques'           => array( array( 'action' => 'insert', 'post_id' => $doc, 'content' => $par( 'x' ) . "\n\nSuelto." ), 'texto fuera de los bloques' ),
	'texto sin bloques en content'         => array( array( 'action' => 'insert', 'post_id' => $doc, 'content' => '<p>Sólo HTML.</p>' ), 'marcado de bloques completo' ),
	'un bloque del núcleo que no existe'   => array( array( 'action' => 'insert', 'post_id' => $doc, 'content' => "<!-- wp:parrafo -->\n<p>x</p>\n<!-- /wp:parrafo -->" ), 'no tiene el bloque «parrafo»' ),
	'content y text a la vez'              => array( array( 'action' => 'insert', 'post_id' => $doc, 'content' => $par( 'x' ), 'text' => 'y' ), 'una sola de estas' ),
	'nada que insertar'                    => array( array( 'action' => 'insert', 'post_id' => $doc ), 'una sola de estas' ),
	'una clave desconocida'                => array( array( 'action' => 'remove', 'post_id' => $doc, 'block' => '1', 'position' => 2 ), 'Vale: post, post_id, post_type y block' ),
	'un número mal escrito'                => array( array( 'action' => 'remove', 'post_id' => $doc, 'block' => 'el segundo' ), 'como lo da list' ),
	'un bloque que no está'                => array( array( 'action' => 'remove', 'post_id' => $doc, 'block' => '3.7' ), 'no tiene el bloque 3.7' ),
	'un lugar que no está'                 => array( array( 'action' => 'insert', 'post_id' => $doc, 'after' => '8', 'text' => 'x' ), 'no tiene el bloque 8' ),
) as $what => $case ) {
	$ev = t_ask( $NAME, $case[0] );
	check( $fail( $ev ) && false !== strpos( t_sent()['error'] ?? '', stripslashes( $case[1] ) ), 'B7: ' . $what . ' se rechaza diciendo por qué: ' . $said() );
}
check( $writes === count( $GLOBALS['updated_posts'] ) && $DOC === $C( $doc ), 'B7: y nada se escribió' );
$ev   = t_ask( $NAME, array( 'action' => 'insert', 'post_id' => $doc, 'content' => '<!-- wp:acme/mapa {"zoom":12} /-->' ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], 'un bloque «acme/mapa»' ) && false !== strpos( $card['text'], 'Ojo: no puedo comprobar el bloque «acme/mapa» (de otro complemento)' ), 'B7: un bloque de otro complemento se inserta con aviso: ' . ( $card['text'] ?? $said() ) );

$go( array( 'action' => 'insert', 'post_id' => $emp, 'content' => "<!-- wp:heading {\"level\": 3} -->\n<h3 class=\"wp-block-heading\">Hola</h3>\n<!-- /wp:heading -->" ) );
check( false !== strpos( $C( $emp ), "\n\n<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">Hola</h3>" ), 'B7: los mismos bloques escritos de otra forma entran como los escribe WordPress: ' . t_json( $C( $emp ) ) );

/* ---------------- B8 ---------------- */
$ev = t_ask( $NAME, array( 'action' => 'insert', 'post_id' => $old, 'text' => 'x' ) );
check( $fail( $ev ) && false !== strpos( $said(), 'editor clásico' ) && false !== strpos( $said(), 'content-edit' ), 'B8: una página clásica no se cambia por bloques: ' . $said() );
$ev = t_ask( $NAME, array( 'action' => 'list', 'post_id' => $bld ) );
check( $fail( $ev ) && false !== strpos( $said(), 'constructor de páginas' ), 'B8: una del constructor, tampoco (ni se lista)' );
$ev = t_ask( $NAME, array( 'action' => 'list', 'post_id' => $raw ) );
check( false !== strpos( t_sent()['datos']['aviso'] ?? '', 'volverá a escribir el marcado' ), 'B8: un contenido que WordPress escribiría distinto lo avisa' );
$ev = t_ask( $NAME, array( 'action' => 'insert', 'post_id' => $doc, 'text' => 'Con sello.' ) );
check( null !== t_card( $ev ), 'B8: hay tarjeta' );
$set( $doc, $DOC . "\n\n" . $par( 'Alguien agregó esto.' ) );
$done = t_yes( $ev );
check( 'ok' !== ( $done['status'] ?? '' ) && false === strpos( $C( $doc ), 'Con sello.' ) && false !== strpos( $said(), 'cambió en tu sitio' ), 'B8: si el contenido cambió entre la tarjeta y el «Sí», no se escribe: ' . $said() );
$set( $doc, $DOC );
$go( array( 'action' => 'insert', 'post_id' => $doc, 'text' => 'Con sello.' ) );
$cid = t_sent()['datos']['change_id'] ?? '';
$set( $doc, $C( $doc ) . "\n\n" . $par( 'Después.' ) );
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $cid ) );
check( $fail( $ev ) && false !== strpos( $said(), 'alguien volvió a cambiar' ) && false !== strpos( $C( $doc ), 'Después.' ), 'B8: deshacer se niega si alguien cambió después' );
$set( $doc, $DOC );
$GLOBALS['user'] = 2;
$ev = t_ask( $NAME, array( 'action' => 'insert', 'post_id' => $doc, 'content' => "<!-- wp:html -->\n<script>alert(1)</script>\n<!-- /wp:html -->" ) );
check( $fail( $ev ) && false !== strpos( $said(), 'no puede publicar' ) && $DOC === $C( $doc ), 'B8: lo que WordPress quitaría al guardar aborta sin escribir: ' . $said() );
$set( $doc, $DOC . "\n\n<!-- wp:html -->\n<script>var mapa = 1;</script>\n<!-- /wp:html -->" );
$ev = t_ask( $NAME, array( 'action' => 'remove', 'post_id' => $doc, 'block' => '1' ) );
check( $fail( $ev ) && false !== strpos( $C( $doc ), '<script>' ) && false !== strpos( $C( $doc ), 'Somos' ), 'B8: tampoco se guarda si eso le quitaría al contenido lo que ya tenía' );
$GLOBALS['user'] = 3;
check( true !== Digitalisimo_AI_Content_Blocks::permission( array( 'action' => 'remove', 'post_id' => $doc, 'block' => '1' ) ) && true !== Digitalisimo_AI_Content_Blocks::permission( array( 'action' => 'list', 'post_id' => $doc ) ), 'B8: sin permiso, ni lee ni cambia' );
$GLOBALS['user'] = 1;
$set( $doc, $DOC );

/* ---------------- B9: patrones ---------------- */
$ev   = t_ask( $NAME, array( 'action' => 'pattern_create', 'title' => 'Aviso de envíos', 'text' => 'Enviamos a todo el país.' ), 'crea un patrón' );
$card = t_card( $ev );
check( $card && 'Voy a crear el patrón «Aviso de envíos» con un párrafo: «Enviamos a todo el país.». Es sincronizado: lo que se cambie en él cambiará en todos los lugares donde se ponga.' === $card['text'] && true === $card['undo'], 'B9: la tarjeta de crear un patrón: ' . ( $card['text'] ?? $said() ) );
t_yes( $ev );
$sent = t_sent()['datos'] ?? array();
$pid  = (int) ( $sent['pattern_id'] ?? 0 );
check( $pid && 'wp_block' === $GLOBALS['posts'][ $pid ]->post_type && 'publish' === $GLOBALS['posts'][ $pid ]->post_status && $par( 'Enviamos a todo el país.' ) === $C( $pid ) && ! isset( $GLOBALS['meta'][ $pid ]['wp_pattern_sync_status'] ), 'B9: queda creado y sincronizado' );
$ev = t_ask( $NAME, array( 'action' => 'pattern_create', 'title' => 'aviso de envios', 'text' => 'x' ) );
check( $fail( $ev ) && false !== strpos( $said(), 'Ya hay un patrón' ), 'B9: un nombre que ya existe no se duplica' );
$go( array( 'action' => 'pattern_create', 'title' => 'Firma', 'text' => 'El equipo de la ferretería.', 'synced' => false ) );
$fid = (int) ( t_sent()['datos']['pattern_id'] ?? 0 );
check( $fid && 'unsynced' === ( $GLOBALS['meta'][ $fid ]['wp_pattern_sync_status'] ?? '' ), 'B9: uno suelto queda marcado como suelto' );
$ev   = t_ask( $NAME, array( 'action' => 'patterns' ) );
$data = t_sent()['datos'] ?? array();
check( ! t_card( $ev ) && array( 'Aviso de envíos', 'Firma' ) === array_column( $data['propios'] ?? array(), 'titulo' ) && array( true, false ) === array_column( $data['propios'], 'sincronizado' ) && 'tema/llamado' === ( $data['del_tema'][0]['nombre'] ?? '' ), 'B9: patterns lista los propios y los del tema: ' . t_json( $data ) );
$ev   = t_ask( $NAME, array( 'action' => 'insert', 'post_id' => $doc, 'after' => '1', 'pattern' => 'aviso de envíos' ) );
$card = t_card( $ev );
check( $card && false !== strpos( $card['text'], ', después del párrafo «Somos una ferretería de barrio.», el patrón «Aviso de envíos».' ), 'B9: insertar un patrón: ' . ( $card['text'] ?? $said() ) );
t_yes( $ev );
check( $par( 'Somos una ferretería de barrio.' ) . "\n\n" . '<!-- wp:block {"ref":' . $pid . '} /-->' . "\n\n" . $h . "\n\n" . $grp === $C( $doc ), 'B9: el sincronizado entra como referencia: ' . t_json( $C( $doc ) ) );
$go( array( 'action' => 'insert', 'post_id' => $doc, 'pattern' => 'Firma' ) );
check( $par( 'El equipo de la ferretería.' ) === substr( $C( $doc ), - strlen( $par( 'El equipo de la ferretería.' ) ) ), 'B9: el suelto entra como copia' );
$go( array( 'action' => 'insert', 'post_id' => $emp, 'pattern' => 'tema/llamado' ) );
check( false !== strpos( $C( $emp ), 'Pide tu cotización hoy.' ), 'B9: uno del tema también se inserta' );
$rows = array();
t_ask( $NAME, array( 'action' => 'list', 'post_id' => $doc ) );
check( 'Aviso de envíos' === ( t_sent()['datos']['bloques'][1]['texto'] ?? '' ) && 'block' === t_sent()['datos']['bloques'][1]['tipo'], 'B9: list nombra el patrón por su título' );
$ev   = t_ask( $NAME, array( 'action' => 'pattern_edit', 'pattern' => 'Aviso de envíos', 'text' => 'Enviamos gratis a todo el país.' ) );
$card = t_card( $ev );
check( $card && 'Voy a cambiar el patrón «Aviso de envíos»: su contenido será: «Enviamos gratis a todo el país.» (hoy: «Enviamos a todo el país.»). Es sincronizado: el cambio se verá en la página «Nosotros». Se guarda cómo estaba.' === $card['text'], 'B9: editar un patrón sincronizado dice dónde se verá: ' . ( $card['text'] ?? $said() ) );
t_yes( $ev );
$ecid = t_sent()['datos']['change_id'] ?? '';
check( $par( 'Enviamos gratis a todo el país.' ) === $C( $pid ), 'B9: se guarda' );
$ev = t_ask( $NAME, array( 'action' => 'pattern_edit', 'pattern' => 'Aviso de envíos', 'text' => 'Enviamos gratis a todo el país.' ) );
check( ! t_card( $ev ) && true === ( t_sent()['datos']['sin_cambios'] ?? null ), 'B9: igual a lo de hoy no cambia nada' );
t_yes( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $ecid ) ) );
check( $par( 'Enviamos a todo el país.' ) === $C( $pid ), 'B9: deshacer regresa el patrón' );
$ev = t_ask( $NAME, array( 'action' => 'pattern_edit', 'pattern' => 'tema/llamado', 'text' => 'x' ) );
check( $fail( $ev ) && false !== strpos( $said(), 'No encontré ningún patrón' ), 'B9: los del tema no se cambian' );
$ev   = t_ask( $NAME, array( 'action' => 'pattern_delete', 'pattern' => 'Aviso de envíos' ) );
$card = t_card( $ev );
check( $card && 'destructive' === $card['kind'] && true === $card['ack'] && true === $card['undo'] && 'Voy a mandar a la papelera el patrón «Aviso de envíos». Hoy se ve en la página «Nosotros»: ahí dejará de verse.' === $card['text'], 'B9: borrar un patrón que se usa dice dónde y pide casilla: ' . t_json( $card ?: $said() ) );
t_yes( $ev );
$dcid = t_sent()['datos']['change_id'] ?? '';
check( 'trash' === $GLOBALS['posts'][ $pid ]->post_status, 'B9: va a la papelera' );
$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $dcid ) );
check( t_card( $ev ) && 'Voy a sacar de la papelera el patrón «Aviso de envíos»: volverá a verse donde estaba puesto.' === t_card( $ev )['text'], 'B9: deshacer el borrado: ' . ( t_card( $ev )['text'] ?? $said() ) );
t_yes( $ev );
check( 'publish' === $GLOBALS['posts'][ $pid ]->post_status, 'B9: vuelve publicado, como estaba' );
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $sent['change_id'] ) );
check( $fail( $ev ) && false !== strpos( $said(), 'ya se usa en algún contenido' ) && isset( $GLOBALS['posts'][ $pid ] ), 'B9: deshacer el crear no borra un patrón que ya se usa: ' . $said() );
$ev   = t_ask( $NAME, array( 'action' => 'pattern_delete', 'pattern' => 'Firma' ) );
$card = t_card( $ev );
check( $card && false === $card['ack'] && 'Voy a mandar a la papelera el patrón «Firma». Las copias que ya se pusieron en tus contenidos no cambian.' === $card['text'], 'B9: borrar uno suelto no pide casilla y dice que las copias quedan: ' . t_json( $card ?: $said() ) );
$go( array( 'action' => 'insert', 'post_id' => $doc, 'after' => '1', 'pattern' => 'Aviso de envíos' ) );
$r = wp_get_ability( $AB )->execute( array( 'action' => 'pattern_delete', 'pattern' => 'Aviso de envíos' ) );
check( Digitalisimo_AI_Confirm::is_pending( $r ) && 'publish' === $GLOBALS['posts'][ $pid ]->post_status && false !== strpos( t_json( $r ), 'ahí dejará de verse' ), 'B9: por el MCP, lo que pide casilla va en dos pasos: la primera llamada no hace nada y devuelve el aviso: ' . t_json( $r ) );
$r2 = wp_get_ability( $AB )->execute( array( 'action' => 'pattern_delete', 'pattern' => 'Firma' ) );
check( is_array( $r2 ) && ! Digitalisimo_AI_Confirm::is_pending( $r2 ) && 'trash' === $GLOBALS['posts'][ $fid ]->post_status, 'B9: lo que no pide casilla sigue en una sola llamada' );
$ev = t_ask( $NAME, array( 'action' => 'pattern_delete', 'pattern' => 'Aviso de envíos' ) );
$set( $doc, $DOC );
$done = t_yes( $ev );
check( 'ok' !== ( $done['status'] ?? '' ) && 'publish' === $GLOBALS['posts'][ $pid ]->post_status, 'B9: si dónde se usa cambió entre la tarjeta y el «Sí», no se borra: ' . $said() );

/* ---------------- B12: la revisión del 2026-12-29 ---------------- */
$grupo = "<!-- wp:group -->\n<div class=\"wp-block-group\"><!-- wp:paragraph -->\n<p>Hola</p>\n<!-- /wp:paragraph -->%s</div>\n<!-- /wp:group -->";
$foto  = "\n\n<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"https://ejemplo.test/taller.jpg\" alt=\"\"/></figure>\n<!-- /wp:image -->";
$caja  = $mk( array( 'post_title' => 'Caja', 'post_content' => sprintf( $grupo, $foto ) ) );
$card  = t_card( t_ask( $NAME, array( 'action' => 'replace', 'post_id' => $caja, 'block' => '1', 'content' => sprintf( $grupo, '' ) ) ) );
check( false !== strpos( $card['text'] ?? '', 'Se quita: la imagen «taller.jpg».' ), 'B12: reemplazar un grupo nombra la imagen que se pierde adentro: ' . ( $card['text'] ?? $said() ) );
$card = t_card( t_ask( $NAME, array( 'action' => 'remove', 'post_id' => $caja, 'block' => '1' ) ) );
check( false !== strpos( $card['text'] ?? '', 'Se quita: la imagen «taller.jpg».' ), 'B12: quitar un grupo también: ' . ( $card['text'] ?? $said() ) );
$codigo = "<!-- wp:html -->\n<script>enviar()</script>\n<!-- /wp:html -->";
foreach ( array(
	'insertarlo'          => array( 'action' => 'insert', 'post_id' => $caja, 'content' => $codigo ),
	'ponerlo en un patrón' => array( 'action' => 'pattern_create', 'title' => 'Con código', 'content' => $codigo ),
) as $que => $in ) {
	$card = t_card( t_ask( $NAME, $in ) );
	$r    = wp_get_ability( $AB )->execute( $in );
	check( ! empty( $card['ack'] ) && false !== strpos( $card['text'], 'código' ) && true === ( $r['needs_confirmation'] ?? null ) && false === strpos( $C( $caja ), 'enviar' ), 'B12: código que se ejecuta: ' . $que . ' pide casilla y, por el MCP, segundo paso: ' . t_json( $card['text'] ?? $said() ) );
}
$ev = t_ask( $NAME, array( 'action' => 'insert', 'post_id' => $caja, 'content' => "<!-- wp:paragraph -->\n<p>[clave oculta]</p>\n<!-- /wp:paragraph -->" ) );
check( $fail( $ev ) && false !== strpos( $said(), 'la clave de verdad se pierde' ), 'B12: un marcado con la clave tapada no se guarda: ' . $said() );
// Un patrón que sólo se ve en un bloque lateral también está en uso.
t_yes( t_ask( $NAME, array( 'action' => 'pattern_create', 'title' => 'Aviso del pie', 'text' => 'Abrimos los sábados.' ) ) );
$hecho = t_sent()['datos'];
$GLOBALS['options']['widget_block'] = array( 9 => array( 'content' => '<!-- wp:block {"ref":' . $hecho['pattern_id'] . '} /-->' ), '_multiwidget' => 1 );
$card = t_card( t_ask( $NAME, array( 'action' => 'pattern_delete', 'pattern' => 'Aviso del pie' ) ) );
check( false !== strpos( $card['text'] ?? '', 'Hoy se ve en un bloque lateral' ) && ! empty( $card['ack'] ), 'B12: borrar un patrón dice que se ve en un bloque lateral: ' . ( $card['text'] ?? $said() ) );
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $hecho['change_id'] ) );
check( $fail( $ev ) && false !== strpos( $said(), 'ya se usa' ), 'B12: y deshacer su creación no lo borra: ' . $said() );
unset( $GLOBALS['options']['widget_block'] );
$card = t_card( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $hecho['change_id'] ) ) );
check( 0 === strpos( $card['text'] ?? '', 'Voy a mandar a la papelera el patrón «Aviso del pie»' ), 'B12: sin uso, deshacer lo manda a la papelera: ' . ( $card['text'] ?? $said() ) );
// Los títulos que esta persona no puede leer, sólo contados.
$secreta = $mk( array( 'post_title' => 'Lanzamiento secreto', 'post_status' => 'private', 'post_content' => '<!-- wp:block {"ref":' . $hecho['pattern_id'] . '} /-->' ) );
$GLOBALS['no_read'] = array( $secreta );
t_ask( $NAME, array( 'action' => 'patterns', 'pattern' => 'Aviso del pie' ) );
check( false === strpos( $said(), 'Lanzamiento' ) && array( 'un contenido que tu usuario no puede ver' ) === ( t_sent()['datos']['se_usa_en'] ?? null ), 'B12: no se dice el título de lo que no puede leer: ' . $said() );
$GLOBALS['no_read'] = array();

// B13: deshacer que regresa un programa lo dice y pide casilla.
$caja2 = $mk( array( 'post_title' => 'Con contador', 'post_content' => "<!-- wp:html -->\n<script>contador()</script>\n<!-- /wp:html -->\n\n<!-- wp:paragraph -->\n<p>Hola.</p>\n<!-- /wp:paragraph -->" ) );
$go( array( 'action' => 'remove', 'post_id' => $caja2, 'block' => '1' ) );
$ev = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => t_sent()['datos']['change_id'] ?? '' ) );
$c  = t_card( $ev );
check( false === strpos( $C( $caja2 ), 'contador' ) && ! empty( $c['ack'] ) && false !== strpos( $c['text'], 'vuelve el código' ), 'B13: ' . t_json( $c ) );
t_yes( $ev );
check( false !== strpos( $C( $caja2 ), '<script>contador()</script>' ), 'B13: y con la casilla vuelve' );

// B14: cuál regresa: también una hoja de estilos de otro sitio, en una página y en un patrón, aunque hoy haya otro código.
$import = '<style>@import "https://uno.test/a.css";</style>';
$caja3  = $mk( array( 'post_title' => 'Con estilos', 'post_content' => "<!-- wp:html -->\n$import\n<!-- /wp:html -->\n\n<!-- wp:html -->\n<script>queda()</script>\n<!-- /wp:html -->" ) );
$go( array( 'action' => 'remove', 'post_id' => $caja3, 'block' => '1' ) );
$c = t_card( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => t_sent()['datos']['change_id'] ?? '' ) ) );
check( false === strpos( $C( $caja3 ), 'uno.test' ) && ! empty( $c['ack'] ) && false !== strpos( $c['text'], 'uno.test' ), 'B14: ' . t_json( $c ) );
$go( array( 'action' => 'remove', 'post_id' => $caja3, 'block' => '1' ) );
$pat = $mk( array( 'post_type' => 'wp_block', 'post_title' => 'Estilos de fuera', 'post_content' => "<!-- wp:html -->\n$import\n<!-- /wp:html -->" ) );
t_yes( t_ask( $NAME, array( 'action' => 'pattern_delete', 'pattern' => 'Estilos de fuera' ) ) );
check( 'trash' === $GLOBALS['posts'][ $pat ]->post_status, 'B14: el patrón se fue a la papelera: ' . $said() );
$c = t_card( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => t_sent()['datos']['change_id'] ?? '' ) ) );
check( ! empty( $c['ack'] ) && false !== strpos( $c['text'], 'uno.test' ), 'B14: y sacar de la papelera un patrón que la lleva: ' . t_json( $c ) );

// B15: un correo entre «<» y «>» no es código.
$caps = $GLOBALS['users'][1]['caps'];
$GLOBALS['users'][1]['caps'] = array_values( array_diff( $caps, array( 'unfiltered_html' ) ) );
$sin = $mk( array( 'post_title' => 'Con correo', 'post_content' => "<!-- wp:paragraph -->\n<p>Hola.</p>\n<!-- /wp:paragraph -->" ) );
$ev  = t_ask( $NAME, array( 'action' => 'replace', 'post_id' => $sin, 'block' => '1', 'content' => "<!-- wp:paragraph -->\n<p>Escribe a <ana@tienda.test></p>\n<!-- /wp:paragraph -->" ) );
check( ! t_card( $ev ) && false === strpos( $said(), 'código' ) && false !== strpos( $said(), 'sin esos signos' ), 'B15: ' . $said() );
// B16: mandar a la papelera (o sacar de ella) un patrón guarda su contenido otra vez: si a esta persona se lo cambiaría, no.
$raro = "<!-- wp:html -->\n<iframe src=\"https://mapa.test/\"></iframe><script>uno()</script>\n<!-- /wp:html -->";
$pc   = $mk( array( 'post_type' => 'wp_block', 'post_title' => 'Con mapa', 'post_content' => $raro ) );
$sano = $mk( array( 'post_type' => 'wp_block', 'post_title' => 'Sin código', 'post_content' => "<!-- wp:paragraph -->\n<p>Hola.</p>\n<!-- /wp:paragraph -->" ) );
$ev   = t_ask( $NAME, array( 'action' => 'pattern_delete', 'pattern' => 'Con mapa' ) );
check( ! t_card( $ev ) && false !== strpos( $said(), 'tiene código que tu usuario no puede guardar' ) && 'publish' === $GLOBALS['posts'][ $pc ]->post_status && $raro === $C( $pc ), 'B16: sin HTML libre, borrar uno con código no se propone: ' . $said() );
t_yes( t_ask( $NAME, array( 'action' => 'pattern_delete', 'pattern' => 'Sin código' ) ) );
check( 'trash' === $GLOBALS['posts'][ $sano ]->post_status, 'B16: uno sin código, sí: ' . $said() );
$GLOBALS['users'][1]['caps'] = $caps;
t_yes( t_ask( $NAME, array( 'action' => 'pattern_delete', 'pattern' => 'Con mapa' ) ) );
$hecho = t_sent()['datos']['change_id'] ?? '';
check( 'trash' === $GLOBALS['posts'][ $pc ]->post_status, 'B16: quien sí puede ponerlo, sí lo borra: ' . $said() );
$GLOBALS['users'][1]['caps'] = array_values( array_diff( $caps, array( 'unfiltered_html' ) ) );
$ev   = t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $hecho ) );
check( ! t_card( $ev ) && false !== strpos( $said(), 'al sacarlo de la papelera' ) && 'trash' === $GLOBALS['posts'][ $pc ]->post_status && $raro === $C( $pc ), 'B16: ni sacarlo de la papelera sin ese permiso: ' . $said() );
$GLOBALS['users'][1]['caps'] = $caps;
// B17: que WordPress lo escriba de otra forma no es perderlo; y por el MCP, el motivo (falla con 554b343e).
$GLOBALS['como_wp'] = true;
$GLOBALS['users'][1]['caps'] = array_values( array_diff( $caps, array( 'unfiltered_html' ) ) );
$sobre = "<!-- wp:html -->\n%s\n<!-- /wp:html -->";
foreach ( array(
	'una foto'                 => array( "<!-- wp:image {\"id\":1} -->\n<figure class=\"wp-block-image\"><img src=\"https://x.test/a.jpg\" alt=\"\" class=\"wp-image-1\"/></figure>\n<!-- /wp:image -->", '' ),
	'un separador'             => array( "<!-- wp:separator -->\n<hr class=\"wp-block-separator\"/>\n<!-- /wp:separator -->", '' ),
	'un «&»'                   => array( $par( 'Pan & café, <a href="https://x.test/?a=1&b=2">ver</a>' ), '' ),
	'una foto con más medidas' => array( sprintf( $sobre, '<img src="https://x.test/a.jpg" srcset="https://x.test/a-2.jpg 2x" sizes="100vw" alt="Foto" fetchpriority="high"/>' ), '' ),
	'un «&» en los datos'      => array( "<!-- wp:group {\"metadata\":{\"name\":\"Pan & café\"}} -->\n<div class=\"wp-block-group\"></div>\n<!-- /wp:group -->", '' ),
	'CSS en un bloque'         => array( "<!-- wp:paragraph {\"style\":{\"css\":\"color:red;color:blue\"}} -->\n<p class=\"has-custom-css\">Hola</p>\n<!-- /wp:paragraph -->", '' ),
	// De aquí en adelante, lo que se pierde de verdad. Los tres primeros fallan con a897257a: los daba por iguales.
	'CSS que se rompería'      => array( "<!-- wp:paragraph {\"style\":{\"css\":\"color:red; & > a{color:blue}\"}} -->\n<p class=\"has-custom-css\">Hola</p>\n<!-- /wp:paragraph -->", 'tiene código que tu usuario no puede guardar' ),
	'una foto sólo en srcset'  => array( sprintf( $sobre, '<p>Hola</p><img srcset="https://x.test/a.jpg 1x" alt="Foto">' ), 'tiene contenido' ),
	'datos para buscadores'    => array( sprintf( $sobre, '<div itemscope itemtype="https://schema.org/Product"><span itemprop="name">Uno</span></div>' ), 'tiene contenido' ),
	'un programa'              => array( sprintf( $sobre, '<p>Hola</p><script>uno()</script>' ), 'tiene código que tu usuario no puede guardar' ),
	'un mapa, que se ve'       => array( sprintf( $sobre, '<p>Hola</p><iframe src="https://mapa.test/x"></iframe>' ), 'tiene contenido (' ),
	'un formulario, que se ve' => array( sprintf( $sobre, '<form action="/x"><input name="a"></form>' ), 'tiene contenido' ),
) as $what => $case ) {
	$p17 = $mk( array( 'post_type' => 'wp_block', 'post_title' => 'Con ' . $what, 'post_content' => $case[0] ) );
	$ev  = t_ask( $NAME, array( 'action' => 'pattern_delete', 'pattern' => (string) $p17 ) );
	$mcp = wp_get_ability( $AB );
	if ( '' === $case[1] ) {
		check( (bool) t_card( $ev ), "B17: con $what, se propone: " . $said() );
		t_yes( $ev );
		check( 'trash' === $GLOBALS['posts'][ $p17 ]->post_status, "B17: con $what, se borra: " . $said() );
		$hecho = t_sent()['datos']['change_id'] ?? '';
		t_yes( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => $hecho ) ) );
		check( 'trash' !== $GLOBALS['posts'][ $p17 ]->post_status, "B17: con $what, y se saca de la papelera: " . $said() );
		// Y dice cómo volvió (falla con 1a6bfea3: siempre decía «como estaba»).
		$same = $case[0] === $C( $p17 );
		check( $same === ( false !== strpos( $said(), 'papelera, como estaba' ) ) && $same === ( false === strpos( $said(), 'se ve igual, aunque WordPress lo escribió de otra forma' ) ), "B17: con $what, dice si volvió " . ( $same ? 'como estaba' : 'escrito de otra forma' ) . ': ' . $said() );
		check( ( 'una foto con más medidas' === $what ) === ( false !== strpos( $said(), 'Una foto perdió sus tamaños alternos' ) ), "B17: con $what, y si una foto perdió sus tamaños: " . $said() );
		$notas[ (int) $same ] = true;
		continue;
	}
	check( ! t_card( $ev ) && false !== strpos( $said(), $case[1] ) && 'publish' === $GLOBALS['posts'][ $p17 ]->post_status, "B17: con $what, no, y se dice por qué: " . $said() );
	$r = $mcp->execute( array( 'action' => 'pattern_delete', 'pattern' => (string) $p17 ) );
	check( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), $case[1] ) && 'publish' === $GLOBALS['posts'][ $p17 ]->post_status && $case[0] === $C( $p17 ), "B17: con $what, por el MCP llega el motivo, no «sin permiso»: " . ( is_wp_error( $r ) ? $r->get_error_message() : t_json( $r ) ) );
}
check( isset( $notas[0] ), 'B17: el ensayo sí reescribe alguno' );
$GLOBALS['users'][1]['caps'] = $caps;
$p17b = $mk( array( 'post_type' => 'wp_block', 'post_title' => 'De quien administra', 'post_content' => $par( 'Pan & café' ) ) );
t_yes( t_ask( $NAME, array( 'action' => 'pattern_delete', 'pattern' => (string) $p17b ) ) );
t_yes( t_ask( $NAME, array( 'action' => 'undo', 'change_id' => t_sent()['datos']['change_id'] ?? '' ) ) );
check( $par( 'Pan & café' ) === $C( $p17b ) && false !== strpos( $said(), 'papelera, como estaba' ), 'B17: con HTML libre vuelve como estaba, y eso dice: ' . $said() );
$GLOBALS['users'][1]['caps'] = array( 'read' );
$r = wp_get_ability( $AB )->execute( array( 'action' => 'pattern_delete', 'pattern' => (string) $p17 ) );
check( is_wp_error( $r ) && 'publish' === $GLOBALS['posts'][ $p17 ]->post_status, 'B17: a quien no edita contenido se le sigue negando' );
$GLOBALS['users'][1]['caps'] = $caps;
unset( $GLOBALS['como_wp'] );
// B18: buscar el código que regresa tarda según el tamaño del texto, no su cuadrado (con a897257a, 3000 estilos eran 13 segundos), y
// un dibujo escrito en un trozo dormido, o ya cerrado, no confunde qué queda dormido.
$CP   = 'Digitalisimo_AI_Content_Parts';
$lap  = function ( $n ) use ( $CP ) {
	$text = str_repeat( '<p>texto</p><style>.a{color:red}</style>', $n );
	$from = microtime( true );
	$got  = $CP::comes_back( $text, $text . '<script>uno()</script>' );
	check( 1 === count( $got ), "B18: con $n estilos, encuentra el único que regresa: " . t_json( $got ) );
	return microtime( true ) - $from;
};
$lap( 20 );
$few  = max( 0.02, $lap( 500 ) );
$many = $lap( 3000 );
check( $many < 15 * $few, sprintf( 'B18: seis veces más estilos no tardan el cuadrado: %.2f s y %.2f s', $few, $many ) );
$bad  = '<title><script>uno()</script></title>';
check( array() === $CP::comes_back( $bad, '<p>Hola</p>' . $bad ), 'B18: dormido antes y después: no regresa nada' );
check( array() !== $CP::comes_back( $bad, '<svg>' . $bad . '</svg>' ), 'B18: dentro de un dibujo sí corre' );
check( array() !== $CP::comes_back( '<textarea><svg></textarea>' . $bad, '<svg>' . $bad . '</svg>' ), 'B18: un dibujo escrito en un <textarea> no abre ninguno' );
check( array() !== $CP::comes_back( $bad, '<svg><svg></svg>' . $bad . '</svg>' ), 'B18: cerrar el dibujo de adentro no cierra el de afuera' );
echo "OK ia-assistant-contenido-bloques: {$GLOBALS['checks']} comprobaciones\n";
